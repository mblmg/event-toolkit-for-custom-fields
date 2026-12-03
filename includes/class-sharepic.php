<?php
/**
 * Story images (1080 × 1920 JPEG) for Instagram, WhatsApp status, Signal stories and the like.
 *
 * A frame is described by a spec:
 * - ['type' => 'event', 'variant' => 'today'|'tomorrow'|'date', 'id' => 123]
 *   ('date' shows the date instead of "Today" / "Tomorrow": for sharing on any day)
 * - ['type' => 'list',  'variant' => 'week'|'new'|'today'|'tomorrow', 'ids' => [..], 'page' => 1, 'pages' => 2]
 *
 * Images are rendered with GD and cached in uploads/event-toolkit/stories. The file name contains
 * a hash of the spec, the event data and the design settings, so a changed event gets a new file.
 */

defined('ABSPATH') || exit;

class ETCF_Sharepic
{
    const W      = 1080;
    const H      = 1920;
    const MARGIN = 96;
    /** Top of the content. Instagram shows the progress bar and the account name above it. */
    const TOP = 236;
    /** Lowest baseline. Instagram shows the reply bar below it. */
    const BOTTOM = 1640;
    /** Rows per list frame. */
    const ROWS = 4;
    /** More events than this on one day are shown as one list instead of single frames. */
    const MAX_SINGLE = 3;
    const DIR = 'event-toolkit/stories';
    /** Raise when the layout changes, so cached images are rendered again. */
    const DESIGN = 9;
    /** Letter spacing of headings in em, added to the website's spacing ("tight", "wide"). */
    const TRACKING = ['tight' => -0.015, 'wide' => 0.04];

    /** Rendering needs GD with FreeType and JPEG support. */
    public static function available(): bool
    {
        if (!function_exists('imagettftext') || !function_exists('imagejpeg') || !function_exists('imagerotate')) {
            return false;
        }
        foreach (self::fonts() as $file) {
            if ($file === '' || !is_readable($file)) {
                return false;
            }
        }
        return true;
    }

    /** Why story images cannot be rendered, or '' if they can. */
    public static function problem(): string
    {
        if (!function_exists('imagettftext') || !function_exists('imagejpeg') || !function_exists('imagerotate')) {
            return __('Story images need the PHP extension GD with FreeType and JPEG support. Ask your host to enable it.', 'event-toolkit-for-custom-fields');
        }
        if (!self::available()) {
            return __('Story images need a font file (.ttf or .otf), and none was found: neither the fonts of the website nor a standard font of the server. Enter a Google font under Story images.', 'event-toolkit-for-custom-fields');
        }
        return '';
    }

    /** Font files: the website's fonts or a standard font of the server (see ETCF_Fonts). */
    public static function fonts(): array
    {
        static $fonts = null;
        if ($fonts === null) {
            $fonts = ETCF_Fonts::files();
        }
        return $fonts;
    }

    /* ------------------------------------------------------------ frames */

    /**
     * Frames of a weekly preview: the coming days (with pictures), then the new events.
     *
     * @return array[] specs
     */
    public static function week_frames(array $selection): array
    {
        $frames = [];
        foreach (['week', 'new'] as $part) {
            $ids    = array_map(function (ETCF_Event $e) {
                return $e->ref;
            }, $selection[$part]);
            $chunks = array_chunk($ids, self::ROWS);
            foreach ($chunks as $i => $chunk) {
                $frames[] = ['type' => 'list', 'variant' => $part, 'ids' => $chunk, 'page' => $i + 1, 'pages' => count($chunks)];
            }
        }
        return $frames;
    }

    /**
     * Frames announcing the events of one day: one frame per event, or a list if there are many.
     *
     * @param ETCF_Event[] $events
     * @param string         $variant 'today' or 'tomorrow'
     * @return array[] specs
     */
    public static function day_frames(array $events, string $variant): array
    {
        if (!$events) {
            return [];
        }
        if (count($events) > self::MAX_SINGLE) {
            $ids    = array_map(function (ETCF_Event $e) {
                return $e->ref;
            }, $events);
            $chunks = array_chunk($ids, self::ROWS);
            $frames = [];
            foreach ($chunks as $i => $chunk) {
                $frames[] = ['type' => 'list', 'variant' => $variant, 'ids' => $chunk, 'page' => $i + 1, 'pages' => count($chunks)];
            }
            return $frames;
        }
        return array_map(function (ETCF_Event $e) use ($variant) {
            return ['type' => 'event', 'variant' => $variant, 'id' => $e->ref];
        }, $events);
    }

    /** Normalises a spec from untrusted input. Returns null if it is not valid. */
    public static function clean_spec($spec): ?array
    {
        if (!is_array($spec) || !isset($spec['type'], $spec['variant'])) {
            return null;
        }
        if ($spec['type'] === 'event' && in_array($spec['variant'], ['today', 'tomorrow', 'date'], true) && !empty($spec['id'])) {
            $id = self::clean_ref($spec['id']);
            return $id ? ['type' => 'event', 'variant' => $spec['variant'], 'id' => $id] : null;
        }
        if ($spec['type'] === 'list' && in_array($spec['variant'], ['week', 'new', 'today', 'tomorrow'], true) && !empty($spec['ids']) && is_array($spec['ids'])) {
            $ids   = array_slice(array_values(array_filter(array_map([self::class, 'clean_ref'], $spec['ids']))), 0, self::ROWS);
            $pages = max(1, absint($spec['pages'] ?? 1));
            return $ids ? ['type' => 'list', 'variant' => $spec['variant'], 'ids' => $ids, 'page' => min($pages, max(1, absint($spec['page'] ?? 1))), 'pages' => $pages] : null;
        }
        return null;
    }

    /**
     * Event key from untrusted input: a post ID (int, as before 2.13) or "ID-YmdHi" for one
     * date of a post with several dates. 0 if it is not valid.
     *
     * @return int|string
     */
    public static function clean_ref($ref)
    {
        if (is_string($ref) && preg_match('/^[1-9]\d*-\d{12}$/', $ref)) {
            return $ref;
        }
        return absint($ref);
    }

    /* ------------------------------------------------------------ files */

    /**
     * Path and URL of the image for a spec, rendered if needed.
     *
     * @return array{path: string, url: string}|WP_Error
     */
    public static function file(array $spec)
    {
        $spec = self::clean_spec($spec);
        if (!$spec) {
            return new WP_Error('etcf_sharepic_spec', __('Unknown image.', 'event-toolkit-for-custom-fields'));
        }
        if (!self::available()) {
            return new WP_Error('etcf_sharepic_gd', self::problem());
        }
        $events = self::events($spec);
        if (!$events) {
            return new WP_Error('etcf_sharepic_event', __('The event was not found or has no valid date.', 'event-toolkit-for-custom-fields'));
        }

        $uploads = wp_upload_dir();
        $dir     = trailingslashit($uploads['basedir']) . self::DIR;
        $name    = $spec['variant'] . '-' . $events[0]->start->format('Ymd') . '-' . substr(md5(self::fingerprint($spec, $events)), 0, 12) . '.jpg';
        $path    = $dir . '/' . $name;
        $url     = trailingslashit($uploads['baseurl']) . self::DIR . '/' . $name;

        if (!file_exists($path)) {
            if (!wp_mkdir_p($dir)) {
                return new WP_Error('etcf_sharepic_dir', __('The uploads folder is not writable.', 'event-toolkit-for-custom-fields'));
            }
            $image = $spec['type'] === 'event' ? self::render_event($events[0], $spec['variant']) : self::render_list($events, $spec);
            $ok    = imagejpeg($image, $path, 88);
            imagedestroy($image);
            if (!$ok) {
                return new WP_Error('etcf_sharepic_write', __('The image could not be saved.', 'event-toolkit-for-custom-fields'));
            }
            self::cleanup($dir);
        }
        return ['path' => $path, 'url' => $url];
    }

    /** @return ETCF_Event[] */
    private static function events(array $spec): array
    {
        $ids    = $spec['type'] === 'event' ? [$spec['id']] : $spec['ids'];
        $events = [];
        foreach ($ids as $id) {
            $event = ETCF_Event::from_ref($id);
            if ($event) {
                $events[] = $event;
            }
        }
        return $events;
    }

    /** Everything the image depends on. */
    private static function fingerprint(array $spec, array $events): string
    {
        $data = [$spec, ETCF_VERSION, self::DESIGN, self::style(), array_map('basename', self::fonts()), get_locale(), get_option('time_format')];
        foreach ($events as $e) {
            $data[] = [$e->id, $e->title, $e->status, $e->start->format('c'), $e->main_start->format('c'), $e->doors ? $e->doors->format('c') : '', $e->location, get_post_thumbnail_id($e->id), $e->modified->format('c')];
        }
        return (string) wp_json_encode($data);
    }

    /** Deletes images older than three weeks. Runs at most once a day. */
    private static function cleanup(string $dir): void
    {
        if (get_transient('etcf_sharepic_cleanup')) {
            return;
        }
        set_transient('etcf_sharepic_cleanup', 1, DAY_IN_SECONDS);
        // Images of days that are over, and anything older than three weeks (e.g. rendered by an
        // earlier version or with other settings: the name holds a fingerprint of both).
        $yesterday = (new DateTimeImmutable('yesterday', wp_timezone()))->format('Ymd');
        foreach ((array) glob($dir . '/*.jpg') as $file) {
            if (!$file) {
                continue;
            }
            $past = preg_match('/-(\d{8})-[0-9a-f]{12}\.jpg$/', $file, $m) && $m[1] < $yesterday;
            if ($past || filemtime($file) < time() - 21 * DAY_IN_SECONDS) {
                wp_delete_file($file);
            }
        }
    }

    /* ------------------------------------------------------------ style */

    /** Colours and footer text from the settings. */
    public static function style(): array
    {
        $footer = trim((string) ETCF_Settings::get('sharepic_footer'));
        if ($footer === '') {
            $footer = preg_replace('#^https?://(www\.)?#', '', untrailingslashit(ETCF_Digest::program_url()));
        }
        $bg    = (string) ETCF_Settings::get('sharepic_bg');
        $image = (int) ETCF_Settings::get('sharepic_bg_image');
        if ($bg === 'image' && self::image_file($image) === '') {
            $bg = 'solid'; // The picture was deleted: fall back to the colour.
        }
        return [
            'paper'  => (string) ETCF_Settings::get('sharepic_paper'),
            'ink'    => (string) ETCF_Settings::get('sharepic_ink'),
            'accent' => (string) ETCF_Settings::get('sharepic_accent'),
            'footer' => $footer,
            'bg'     => in_array($bg, ['solid', 'gradient', 'image'], true) ? $bg : 'solid',
            'paper2' => (string) ETCF_Settings::get('sharepic_paper2'),
            'image'  => $bg === 'image' ? $image : 0,
            'veil'   => (int) ETCF_Settings::get('sharepic_veil'),
            'caps'   => self::heading_caps(),
            'track'  => self::heading_tracking(),
        ];
    }

    /**
     * Style of the website's headings with defaults: capitals false, letter spacing 0 if unknown.
     *
     * @return array{caps: bool, tracking: float}
     */
    public static function site_heading(): array
    {
        $site = ETCF_Fonts::heading_style();
        return ['caps' => (bool) ($site['caps'] ?? false), 'tracking' => (float) ($site['tracking'] ?? 0.0)];
    }

    /** Headings in capitals: as chosen, or as on the website. */
    private static function heading_caps(): bool
    {
        $caps = (string) ETCF_Settings::get('sharepic_heading_caps');
        return $caps === 'site' ? self::site_heading()['caps'] : (bool) (int) $caps;
    }

    /** Letter spacing of headings in em: the website's, tighter or wider than it, or none. */
    private static function heading_tracking(): float
    {
        $choice = (string) ETCF_Settings::get('sharepic_heading_tracking');
        if ($choice === 'none') {
            return 0.0;
        }
        return self::site_heading()['tracking'] + (self::TRACKING[$choice] ?? 0.0);
    }

    /**
     * Ready looks for the settings page. Each sets the colours, the background and the case of the
     * headings; the picture, fonts and bottom line stay as they are. "Website" uses the colours
     * of the theme or Breakdance, if they can be found. Filter: etcf_sharepic_presets.
     *
     * @return array<string, array{label: string, values: array}>
     */
    public static function presets(): array
    {
        $look = function (string $label, string $bg, string $paper, string $paper2, string $ink, string $accent, $caps): array {
            return ['label' => $label, 'values' => [
                'sharepic_bg' => $bg, 'sharepic_paper' => $paper, 'sharepic_paper2' => $paper2,
                'sharepic_ink' => $ink, 'sharepic_accent' => $accent, 'sharepic_heading_caps' => $caps,
            ]];
        };
        $presets = [];
        $site    = self::site_colours();
        if ($site) {
            $presets['website'] = $look(__('Website', 'event-toolkit-for-custom-fields'), 'solid', $site['paper'], $site['paper2'], $site['ink'], $site['accent'], 'site');
        }
        $presets += [
            'classic' => $look(__('Classic', 'event-toolkit-for-custom-fields'), 'solid', '#ffffff', '#e9e4dc', '#1e1e1e', '#3858e9', 0),
            'paper'   => $look(__('Paper', 'event-toolkit-for-custom-fields'), 'solid', '#f4efe6', '#e6dccb', '#2b2622', '#b4441a', 0),
            'night'   => $look(__('Night', 'event-toolkit-for-custom-fields'), 'gradient', '#15171f', '#2b3150', '#f3efe6', '#f5b942', 1),
            'sunset'  => $look(__('Sunset', 'event-toolkit-for-custom-fields'), 'gradient', '#ffe3c4', '#ff9a8b', '#2d1b2e', '#a4137f', 0),
            'mint'    => $look(__('Mint', 'event-toolkit-for-custom-fields'), 'gradient', '#eaf6f1', '#b5ddd0', '#0f3d3e', '#0f766e', 0),
            'poster'  => $look(__('Poster', 'event-toolkit-for-custom-fields'), 'solid', '#ffde59', '#ffc93c', '#111111', '#111111', 1),
        ];
        return (array) apply_filters('etcf_sharepic_presets', $presets);
    }

    /**
     * Colours of the website (theme.json palette, Breakdance global colours): the lightest as
     * background, the darkest as text, the most colourful readable one as accent.
     *
     * @return array{paper: string, paper2: string, ink: string, accent: string}|null
     */
    public static function site_colours(): ?array
    {
        $hexes = [];
        if (function_exists('wp_get_global_settings')) {
            // The theme's and the user's colours; WordPress' default palette says nothing about the site.
            $palette = (array) wp_get_global_settings(['color', 'palette']);
            foreach (['custom', 'theme'] as $origin) {
                foreach ((array) ($palette[$origin] ?? []) as $entry) {
                    $hexes[] = is_array($entry) ? (string) ($entry['color'] ?? '') : '';
                }
            }
        }
        $css = trailingslashit(wp_upload_dir()['basedir']) . 'breakdance/css/global-settings.css';
        if (is_readable($css) && preg_match_all('/--bde-[a-z0-9-]*colou?r[a-z0-9-]*\s*:\s*(#[0-9a-f]{3,6})\b/i', (string) file_get_contents($css), $m)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
            $hexes = array_merge($hexes, $m[1]);
        }
        $colours = [];
        foreach ($hexes as $hex) {
            $hex = sanitize_hex_color(strtolower(trim($hex)));
            if ($hex && strlen($hex) === 4) {
                $hex = '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
            }
            if ($hex) {
                $colours[$hex] = self::rgb($hex);
            }
        }
        if (count($colours) < 2) {
            return null;
        }
        $white = [255, 255, 255];
        uasort($colours, function ($a, $b) use ($white) {
            return self::ratio($a, $white) <=> self::ratio($b, $white); // Lightest first.
        });
        $hex   = array_keys($colours);
        $paper = $hex[0];
        $ink   = end($hex);
        if (self::ratio($colours[$paper], $colours[$ink]) < 4.5) {
            return null; // No light and dark pair: not usable as a look.
        }
        $accent = $ink;
        $best   = -1.0;
        foreach ($colours as $h => $c) {
            $sat = (max($c) - min($c)) / 255;
            if ($sat > $best && self::ratio($c, $colours[$paper]) >= 3) {
                $best   = $sat;
                $accent = $h;
            }
        }
        $paper2 = $hex[1] !== $ink && self::ratio($colours[$hex[1]], $colours[$ink]) >= 4.5 ? $hex[1] : $paper;
        return ['paper' => $paper, 'paper2' => $paper2, 'ink' => $ink, 'accent' => $accent];
    }

    /**
     * Renders a frame without saving it, for the preview of unsaved settings.
     *
     * @return resource|GdImage|WP_Error
     */
    public static function render(array $spec)
    {
        $spec = self::clean_spec($spec);
        if (!$spec || !self::available()) {
            return new WP_Error('etcf_sharepic', $spec ? self::problem() : __('Unknown image.', 'event-toolkit-for-custom-fields'));
        }
        $events = self::events($spec);
        if (!$events) {
            return new WP_Error('etcf_sharepic_event', __('The event was not found or has no valid date.', 'event-toolkit-for-custom-fields'));
        }
        return $spec['type'] === 'event' ? self::render_event($events[0], $spec['variant']) : self::render_list($events, $spec);
    }

    /** File of the background picture, '' if there is none. */
    private static function image_file(int $id): string
    {
        $file = $id && wp_attachment_is_image($id) ? get_attached_file($id) : '';
        return $file && is_readable($file) ? $file : '';
    }

    /** Headings in capitals? */
    private static function caps(): bool
    {
        return self::style()['caps'];
    }

    /** A heading as it is set: in capitals if chosen. */
    private static function heading(string $text): string
    {
        return self::caps() ? mb_strtoupper($text, 'UTF-8') : $text;
    }

    /** Letter spacing of headings in em: negative is tighter, positive wider. */
    private static function track(): float
    {
        return (float) self::style()['track'];
    }

    /** Colours of a frame. "today" is dark, everything else light, so the two reminders look different. */
    private static function palette(bool $dark): array
    {
        $s        = self::style();
        $backdrop = self::backdrop($dark);
        // On a gradient or picture, colours derived from the background use its average.
        $bg       = $backdrop['average'];
        $fg       = self::rgb($dark ? $s['paper'] : $s['ink']);
        $white    = [255, 255, 255];
        $paper_ink = self::ratio(self::rgb($s['ink']), $white) >= self::ratio(self::rgb($s['paper']), $white) ? self::rgb($s['ink']) : self::rgb($s['paper']);
        return [
            'backdrop' => $backdrop['image'],
            'bg'     => $bg,
            'fg'     => $fg,
            // Grey lines and the web address stay readable: pushed towards the text colour
            // until they reach 3.5 : 1 on the lightest and the darkest spot of the background.
            'muted'  => self::readable(self::mix($bg, $fg, $dark ? 0.68 : 0.64), $backdrop['extremes'], $fg),
            'accent' => self::readable($dark ? self::mix(self::rgb($s['accent']), [255, 255, 255], 0.18) : self::rgb($s['accent']), $backdrop['extremes'], $fg),
            // Multiplied onto the background (see place()), so it works on gradients and pictures too.
            'shadow' => self::mix([255, 255, 255], [0, 0, 0], $dark ? 0.55 : 0.22),
            'white'  => [255, 255, 255],
            // Captions on the white polaroid strip: the darker of text and background colour,
            // so dark looks (light text on a dark background) stay readable there too.
            'ink'    => $paper_ink,
            'blank'  => self::mix([255, 255, 255], $paper_ink, 0.07),
        ];
    }

    /**
     * The background of a frame, rendered once per request: one colour, a gradient or a picture
     * under a veil of the background colour. "Today" frames use the text colour instead
     * of the background colour, so they stay dark.
     *
     * @return array{image: resource|GdImage|null, average: int[]}
     */
    private static function backdrop(bool $dark): array
    {
        static $cache = [];
        $s   = self::style();
        $key = md5((string) wp_json_encode([$s, $dark]));
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $base = self::rgb($dark ? $s['ink'] : $s['paper']);
        $out  = ['image' => null, 'average' => $base, 'extremes' => [$base]];

        if ($s['bg'] === 'gradient') {
            // Light frames: background colour → second colour. Dark frames: the text colour
            // with a tint of the second colour. Drawn small and scaled up: smooth and fast.
            $to   = $dark ? self::mix($base, self::rgb($s['paper2']), 0.3) : self::rgb($s['paper2']);
            $sw   = 36;
            $sh   = 64;
            $tiny = imagecreatetruecolor($sw, $sh);
            for ($y = 0; $y < $sh; $y++) {
                for ($x = 0; $x < $sw; $x++) {
                    // Diagonal, mostly from top to bottom.
                    $t = min(1, max(0, 0.25 * $x / ($sw - 1) + 0.75 * $y / ($sh - 1)));
                    $t = $t * $t * (3 - 2 * $t); // Ease in and out.
                    imagesetpixel($tiny, $x, $y, self::color($tiny, self::mix($base, $to, $t)));
                }
            }
            $im = imagecreatetruecolor(self::W, self::H);
            imagecopyresampled($im, $tiny, 0, 0, 0, 0, self::W, self::H, $sw, $sh);
            imagedestroy($tiny);
            $out['image'] = $im;
        } elseif ($s['bg'] === 'image') {
            $src = @imagecreatefromstring((string) file_get_contents(self::image_file($s['image']))); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
            if ($src) {
                // Cover: fill the frame, cut off what sticks out (centred).
                $w     = imagesx($src);
                $h     = imagesy($src);
                $scale = max(self::W / $w, self::H / $h);
                $cw    = (int) round(self::W / $scale);
                $ch    = (int) round(self::H / $scale);
                $im    = imagecreatetruecolor(self::W, self::H);
                imagecopyresampled($im, $src, 0, 0, (int) (($w - $cw) / 2), (int) (($h - $ch) / 2), self::W, self::H, $cw, $ch);
                imagedestroy($src);
                // The veil: the background colour over the picture, so the text stays readable.
                $alpha = (int) round(127 * (1 - max(0, min(95, $s['veil'])) / 100));
                imagealphablending($im, true);
                imagefilledrectangle($im, 0, 0, self::W, self::H, imagecolorallocatealpha($im, $base[0], $base[1], $base[2], $alpha));
                $out['image'] = $im;
            }
        }
        if ($out['image']) {
            $one = imagecreatetruecolor(1, 1);
            imagecopyresampled($one, $out['image'], 0, 0, 0, 0, 1, 1, self::W, self::H);
            $c = imagecolorat($one, 0, 0);
            imagedestroy($one);
            $out['average'] = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
            $out['extremes'] = self::extremes($out['image']);
        }
        return $cache[$key] = $out;
    }

    /**
     * Lightest and darkest spot of a background, in cells of 40 × 40 px.
     *
     * @param resource|GdImage $im
     * @return int[][]
     */
    private static function extremes($im): array
    {
        $cells = self::cells($im);
        $white = [255, 255, 255];
        usort($cells, function ($a, $b) use ($white) {
            return self::ratio($a, $white) <=> self::ratio($b, $white);
        });
        return [$cells[0], end($cells)];
    }

    /**
     * The background in cells of 40 × 40 px.
     *
     * @param resource|GdImage $im
     * @return int[][]
     */
    private static function cells($im): array
    {
        $gw    = (int) (self::W / 40);
        $gh    = (int) (self::H / 40);
        $grid  = imagecreatetruecolor($gw, $gh);
        imagecopyresampled($grid, $im, 0, 0, 0, 0, $gw, $gh, self::W, self::H);
        $cells = [];
        for ($y = 0; $y < $gh; $y++) {
            for ($x = 0; $x < $gw; $x++) {
                $c       = imagecolorat($grid, $x, $y);
                $cells[] = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
            }
        }
        imagedestroy($grid);
        return $cells;
    }

    /**
     * How readable the text is on the background, as WCAG contrast ratios (1–21), for light
     * and dark ("Today") frames. On gradients and pictures the weakest spot counts.
     * Text should reach 4.5, the grey info lines and the web address 3.
     *
     * @return array{light: array{text: float, muted: float, accent: float}, dark: array{text: float, muted: float, accent: float}}
     */
    public static function contrast(): array
    {
        $out = [];
        foreach (['light' => false, 'dark' => true] as $name => $dark) {
            $p     = self::palette($dark);
            // The weakest cell decides.
            $cells = $p['backdrop'] ? self::cells($p['backdrop']) : [$p['bg']];
            $worst = function (array $fg) use ($cells): float {
                $min = 21.0;
                foreach ($cells as $cell) {
                    $min = min($min, self::ratio($fg, $cell));
                }
                return round($min, 1);
            };
            $out[$name] = ['text' => $worst($p['fg']), 'muted' => $worst($p['muted']), 'accent' => $worst($p['accent'])];
        }
        return $out;
    }

    /** $c, mixed towards $fg in small steps until it reaches 3.5 : 1 on every colour of $bgs. */
    private static function readable(array $c, array $bgs, array $fg): array
    {
        $weakest = function (array $c) use ($bgs): float {
            return min(array_map(function ($bg) use ($c) {
                return self::ratio($c, $bg);
            }, $bgs));
        };
        for ($t = 0.1; $t <= 1 && $weakest($c) < 3.5; $t += 0.1) {
            $c = self::mix($c, $fg, $t);
        }
        return $c;
    }

    /** WCAG contrast ratio of two colours. */
    private static function ratio(array $a, array $b): float
    {
        $lum = function (array $c): float {
            $l = array_map(function ($v) {
                $v /= 255;
                return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, $c);
            return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
        };
        $x = $lum($a);
        $y = $lum($b);
        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            return [0, 0, 0];
        }
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    private static function mix(array $a, array $b, float $t): array
    {
        return [
            (int) round($a[0] + ($b[0] - $a[0]) * $t),
            (int) round($a[1] + ($b[1] - $a[1]) * $t),
            (int) round($a[2] + ($b[2] - $a[2]) * $t),
        ];
    }

    /** @param resource|GdImage $im */
    private static function color($im, array $rgb): int
    {
        return imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);
    }

    /* ------------------------------------------------------------ text helpers */

    /** GD sizes are points at 96 dpi; we think in pixels. */
    private static function pt(float $px): float
    {
        return $px * 0.75;
    }

    /** Width of a text; with letter spacing ($track in em) the sum of the advances. */
    private static function width(string $font, float $px, string $text, float $track = 0.0): int
    {
        if ($track != 0.0) {
            $w     = 0.0;
            $chars = self::chars($text);
            foreach ($chars as $c) {
                $w += self::advance($font, $px, $c);
            }
            return (int) round($w + $track * $px * max(0, count($chars) - 1));
        }
        $box = imagettfbbox(self::pt($px), 0, $font, $text);
        return $box ? (int) ($box[2] - $box[0]) : 0;
    }

    /** @return string[] */
    private static function chars(string $text): array
    {
        return preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** Advance width of one character: "HcH" minus "HH" cancels the side bearings of the H. */
    private static function advance(string $font, float $px, string $c): float
    {
        static $cache = [];
        $key = $font . '|' . $px . '|' . $c;
        if (!isset($cache[$key])) {
            $hh  = imagettfbbox(self::pt($px), 0, $font, 'HH');
            $hch = imagettfbbox(self::pt($px), 0, $font, 'H' . $c . 'H');
            $cache[$key] = ($hch && $hh) ? (float) (($hch[2] - $hch[0]) - ($hh[2] - $hh[0])) : 0.0;
        }
        return $cache[$key];
    }

    /** Splits text into lines that fit $max pixels. Words longer than a line are kept whole. */
    private static function wrap(string $font, float $px, string $text, int $max, float $track = 0.0): array
    {
        $lines = [];
        $line  = '';
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && self::width($font, $px, $try, $track) > $max) {
                $lines[] = $line;
                $line    = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines;
    }

    /**
     * Largest size between $max_px and $min_px at which the text fits in $max_lines lines
     * (and no single word is wider than the line). A word that is too wide may go down to
     * 80 % of the minimum, then it is hyphenated; only if the lines are still too many the text is shortened.
     *
     * @return array{0: float, 1: string[]}
     */
    private static function fit(string $font, string $text, int $width, float $max_px, float $min_px, int $max_lines, float $track = 0.0): array
    {
        for ($px = $max_px; $px >= $min_px; $px -= 2) {
            $lines = self::wrap($font, $px, $text, $width, $track);
            $wide  = false;
            foreach ($lines as $line) {
                if (self::width($font, $px, $line, $track) > $width) {
                    $wide = true;
                    break;
                }
            }
            if (!$wide && count($lines) <= $max_lines) {
                return [$px, $lines];
            }
        }
        // A single word wider than the line (a long German compound) may go a little smaller
        // than the minimum; if it still does not fit, it is broken with a hyphen.
        // Only if the lines are still too many, the text is cut off.
        $lines = self::wrap($font, $min_px, $text, $width, $track);
        if (count($lines) <= $max_lines) {
            for ($px = $min_px - 2; $px >= $min_px * 0.8; $px -= 2) {
                $fits = true;
                foreach ($lines as $line) {
                    if (self::width($font, $px, $line, $track) > $width) {
                        $fits = false;
                        break;
                    }
                }
                if ($fits) {
                    return [$px, $lines];
                }
            }
        }
        $broken = self::wrap($font, $min_px, self::hyphenate($font, $min_px, $text, $width, $track), $width, $track);
        if (count($broken) <= $max_lines) {
            return [$min_px, $broken];
        }
        $lines = array_slice($broken, 0, $max_lines);
        $last  = (string) end($lines);
        while ($last !== '' && self::width($font, $min_px, $last . '…', $track) > $width) {
            $last = mb_substr($last, 0, -1);
        }
        $lines[count($lines) - 1] = rtrim($last) . '…';
        return [$min_px, $lines];
    }

    /**
     * Breaks every word that is wider than the line into parts that fit, each but the last
     * ending in a hyphen. The parts are separated by spaces, so that wrap() puts them on lines.
     */
    private static function hyphenate(string $font, float $px, string $text, int $width, float $track = 0.0): string
    {
        $words = [];
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            while (self::width($font, $px, $word, $track) > $width) {
                $chars = self::chars($word);
                $cut   = count($chars) - 3; // At least three letters move on.
                while ($cut > 2 && self::width($font, $px, implode('', array_slice($chars, 0, $cut)) . '-', $track) > $width) {
                    $cut--;
                }
                if ($cut <= 2) {
                    break;
                }
                // Rather before "sch" after a consonant (mostly a new part of a compound:
                // Ratten-schweinefest), else at a syllable.
                $at = 0;
                for ($i = $cut; $i > 2 && !$at; $i--) {
                    if (mb_strtolower(implode('', array_slice($chars, $i, 3))) === 'sch' && !self::is_vowel($chars[$i - 1]) && preg_match('/\p{L}/u', $chars[$i - 1])) {
                        $at = $i;
                    }
                }
                for ($i = $cut; $i > 2 && !$at; $i--) {
                    if (self::syllable_break($chars, $i)) {
                        $at = $i;
                    }
                }
                $cut = $at ?: $cut;
                $words[] = implode('', array_slice($chars, 0, $cut)) . '-';
                $word    = implode('', array_slice($chars, $cut));
            }
            $words[] = $word;
        }
        return implode(' ', $words);
    }

    private static function is_vowel(string $c): bool
    {
        return $c !== '' && mb_stripos('aeiouyäöü', $c) !== false;
    }

    /**
     * Rough German syllable rule: a break before $chars[$i] is fine if it is a consonant followed
     * by a vowel and it does not split ch, ck or sch ("Rat-ten-schwei-ne-fest").
     */
    private static function syllable_break(array $chars, int $i): bool
    {
        $vowel = [self::class, 'is_vowel'];
        $lower = function (int $k) use ($chars): string {
            return mb_strtolower($chars[$k] ?? '');
        };
        if (!isset($chars[$i + 1]) || $vowel($chars[$i]) || !$vowel($chars[$i + 1]) || !preg_match('/\p{L}/u', $chars[$i])) {
            return false;
        }
        $c = $lower($i);
        $b = $lower($i - 1);
        if (($c === 'h' || $c === 'k') && $b === 'c') {
            return false;
        }
        return !($c === 'c' && $b === 's' && $lower($i + 1) === 'h');
    }

    /** Largest size between $max_px and $min_px at which the text fits on one line; 0 if none. */
    private static function largest(string $font, string $text, int $width, float $max_px, float $min_px, float $track = 0.0): float
    {
        for ($px = $max_px; $px >= $min_px; $px -= 2) {
            if (self::width($font, $px, $text, $track) <= $width) {
                return $px;
            }
        }
        return 0.0;
    }

    /**
     * Short info line: one line if it fits at $min_one or larger, else up to two lines,
     * so that no single word ends up alone on a second line.
     *
     * @return array{0: float, 1: string[]}
     */
    private static function fit_short(string $font, string $text, int $width, float $max_px, float $min_one, float $min_two): array
    {
        for ($px = $max_px; $px >= $min_one; $px -= 2) {
            if (self::width($font, $px, $text) <= $width) {
                return [$px, [$text]];
            }
        }
        // Two lines, broken at the comma closest to the middle if there is one.
        $parts = preg_split('/(?<=,)\s+/', $text);
        if (count($parts) > 1) {
            $best = null;
            for ($i = 1; $i < count($parts); $i++) {
                $a    = implode(' ', array_slice($parts, 0, $i));
                $b    = implode(' ', array_slice($parts, $i));
                $diff = abs(mb_strlen($a) - mb_strlen($b));
                if ($best === null || $diff < $best[0]) {
                    $best = [$diff, [$a, $b]];
                }
            }
            for ($px = $max_px; $px >= $min_two; $px -= 2) {
                if (self::width($font, $px, $best[1][0]) <= $width && self::width($font, $px, $best[1][1]) <= $width) {
                    return [$px, $best[1]];
                }
            }
        }
        return self::fit($font, $text, $width, $max_px, $min_two, 2);
    }

    /**
     * Draws lines of text, $y is the top of the first line. Returns the y below the last line.
     *
     * @param resource|GdImage $im
     */
    private static function lines($im, string $font, float $px, float $leading, int $x, int $y, array $rgb, array $lines, string $align = 'left', int $width = 0, float $track = 0.0): int
    {
        $color = self::color($im, $rgb);
        $step  = (int) round($px * $leading);
        $base  = $y + (int) round($px * 0.8);
        foreach ($lines as $line) {
            $lx = $x;
            if ($align !== 'left') {
                $w  = self::width($font, $px, $line, $track);
                $lx = $align === 'center' ? $x + (int) (($width - $w) / 2) : $x + $width - $w;
            }
            if ($track != 0.0) {
                // Letter by letter, with the spacing added to (or taken from) each advance.
                $cx = (float) $lx;
                foreach (self::chars($line) as $c) {
                    imagettftext($im, self::pt($px), 0, (int) round($cx), $base, $color, $font, $c);
                    $cx += self::advance($font, $px, $c) + $track * $px;
                }
            } else {
                imagettftext($im, self::pt($px), 0, $lx, $base, $color, $font, $line);
            }
            $base += $step;
        }
        return $y + $step * count($lines);
    }

    /* ------------------------------------------------------------ texts */

    private static function word(string $variant): string
    {
        return $variant === 'today' ? __('Today', 'event-toolkit-for-custom-fields') : __('Tomorrow', 'event-toolkit-for-custom-fields');
    }

    /**
     * "Today" / "Tomorrow" as large as fits. Returns the y below it.
     *
     * @param resource|GdImage $im
     */
    private static function big_word($im, string $variant, array $p, string $word = ''): int
    {
        $font  = self::fonts()['display'];
        $track = self::track();
        $text  = self::heading($word !== '' ? $word : self::word($variant));
        $width = self::W - 2 * self::MARGIN;
        // Wide fonts (Syne, Unbounded …) in capitals do not fit "TOMORROW" at 200 px:
        // the word gets smaller rather than cut. Several words (a status) may take two lines.
        $px = self::largest($font, $text, $width, 200, 72, $track);
        if ($px > 0) {
            $lines = [$text];
        } else {
            [$px, $lines] = self::fit($font, $text, $width, 120, 56, 2, $track);
        }
        if (count($lines) > 1) {
            return self::lines($im, $font, $px, 0.98, self::MARGIN - 6, self::TOP, $p['fg'], $lines, 'left', 0, $track);
        }
        return self::lines($im, $font, $px, 0.98, self::MARGIN - 6, self::TOP + (int) ((200 - $px) * 0.8), $p['fg'], $lines, 'left', 0, $track);
    }

    /** "Wednesday, October 29" */
    public static function long_date(ETCF_Event $e): string
    {
        /* translators: long date on story images, see https://www.php.net/manual/datetime.format.php */
        return wp_date(__('l, F j', 'event-toolkit-for-custom-fields'), $e->start->getTimestamp(), $e->start->getTimezone());
    }

    /** "Wed, 10/29" */
    public static function short_date(ETCF_Event $e): string
    {
        /* translators: short date on story images, see https://www.php.net/manual/datetime.format.php */
        return wp_date(__('D, n/j', 'event-toolkit-for-custom-fields'), $e->start->getTimestamp(), $e->start->getTimezone());
    }

    /** Start of the programme only, e.g. "7:30 pm". */
    public static function start_time(ETCF_Event $e): string
    {
        if ($e->all_day) {
            return __('all day', 'event-toolkit-for-custom-fields');
        }
        $start = wp_date(get_option('time_format') ?: 'H:i', $e->main_start->getTimestamp(), $e->main_start->getTimezone());
        /* translators: %s: start time */
        return sprintf(__('at %s', 'event-toolkit-for-custom-fields'), $start);
    }

    /** Venue name, including the default venue (a single event should say where it is). */
    public static function venue_name(ETCF_Event $e): string
    {
        return (string) ($e->location_parts[0] ?? ETCF_Settings::get('venue_name'));
    }

    /* ------------------------------------------------------------ images */

    /** @return resource|GdImage */
    private static function canvas(array $p)
    {
        $im = imagecreatetruecolor(self::W, self::H);
        imagealphablending($im, true);
        if ($p['backdrop']) {
            imagecopy($im, $p['backdrop'], 0, 0, 0, 0, self::W, self::H);
        } else {
            imagefilledrectangle($im, 0, 0, self::W, self::H, self::color($im, $p['bg']));
        }
        return $im;
    }

    /** Most extreme landscape format shown uncut: wider pictures lose a little at the sides. */
    const MAX_ASPECT = 3.0;

    /**
     * Width : height of the photo on a polaroid: landscape pictures keep their format (so nothing
     * is cut off at the sides), square and portrait pictures and events without one are square.
     */
    private static function aspect(int $post_id): float
    {
        $thumb = (int) get_post_thumbnail_id($post_id);
        if (!$thumb) {
            return 1.0;
        }
        $meta = wp_get_attachment_metadata($thumb);
        $w    = (int) ($meta['width'] ?? 0);
        $h    = (int) ($meta['height'] ?? 0);
        if ($w <= 0 || $h <= 0) {
            $file = get_attached_file($thumb);
            $size = $file && is_readable($file) ? @getimagesize($file) : false;
            if (!$size) {
                return 1.0;
            }
            [$w, $h] = $size;
        }
        return max(1.0, min(self::MAX_ASPECT, $w / $h));
    }

    /**
     * Featured image of a post, cropped to $width × $height pixels. Pictures of another format
     * lose the sides (wider) or the bottom (taller). Null without image.
     *
     * @return resource|GdImage|null
     */
    private static function photo(int $post_id, int $width, int $height)
    {
        $thumb = get_post_thumbnail_id($post_id);
        $file  = $thumb ? get_attached_file($thumb) : '';
        if (!$file || !is_readable($file)) {
            return null;
        }
        $src = @imagecreatefromstring((string) file_get_contents($file)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
        if (!$src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        if ($w / $h > $width / $height) {
            $cw = (int) round($h * $width / $height);
            $ch = $h;
        } else {
            $cw = $w;
            $ch = (int) round($w * $height / $width);
        }
        $sx  = (int) (($w - $cw) / 2);
        $sy  = (int) (($h - $ch) * 0.3); // Portraits: keep the upper part, where faces usually are.
        $out = imagecreatetruecolor($width, $height);
        imagecopyresampled($out, $src, 0, 0, $sx, $sy, $width, $height, $cw, $ch);
        imagedestroy($src);
        return $out;
    }

    /**
     * A polaroid: white frame, the photo ($photo wide, in the format of the picture, see aspect()),
     * a strip below for the caption. Rendered at double size, rotated, then scaled down for
     * smooth edges. Returns an image with alpha.
     *
     * @param callable $caption function ($im, int $scale, int $x, int $y, int $width, array $palette) draws into the strip.
     * @return resource|GdImage
     */
    private static function polaroid(ETCF_Event $event, int $photo, int $frame, int $strip, float $angle, array $p, callable $caption)
    {
        $s  = 2;
        $ph = (int) round($photo / self::aspect($event->id)); // Height of the photo.
        $w  = ($photo + 2 * $frame) * $s;
        $h  = ($frame + $ph + $strip) * $s;
        $im = imagecreatetruecolor($w, $h);
        imagealphablending($im, true);
        imagefilledrectangle($im, 0, 0, $w, $h, self::color($im, $p['white']));

        $pic = self::photo($event->id, $photo * $s, $ph * $s);
        if ($pic) {
            if ($event->is_off()) {
                imagefilter($pic, IMG_FILTER_GRAYSCALE); // Cancelled or postponed: the picture fades to grey.
            }
            imagecopy($im, $pic, $frame * $s, $frame * $s, 0, 0, $photo * $s, $ph * $s);
            imagedestroy($pic);
        } else {
            // No picture: a blank print with the date.
            imagefilledrectangle($im, $frame * $s, $frame * $s, ($frame + $photo) * $s - 1, ($frame + $ph) * $s - 1, self::color($im, $p['blank']));
            $font = self::fonts()['display'];
            $text = wp_date('j.n.', $event->start->getTimestamp(), $event->start->getTimezone());
            [$px, $lines] = self::fit($font, $text, (int) ($photo * $s * 0.8), $photo * $s * 0.34, 40, 1);
            self::lines($im, $font, $px, 1, $frame * $s, (int) (($frame + $ph / 2) * $s - $px * 0.45), self::mix($p['blank'], $p['ink'], 0.35), $lines, 'center', $photo * $s);
        }
        $caption($im, $s, $frame * $s, ($frame + $ph) * $s, $photo * $s, $p);

        $transparent = imagecolorallocatealpha($im, 0, 0, 0, 127);
        $rot         = imagerotate($im, $angle, $transparent);
        imagedestroy($im);
        $rw  = (int) (imagesx($rot) / $s);
        $rh  = (int) (imagesy($rot) / $s);
        $out = imagecreatetruecolor($rw, $rh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefilledrectangle($out, 0, 0, $rw, $rh, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $rot, 0, 0, 0, 0, $rw, $rh, imagesx($rot), imagesy($rot));
        imagedestroy($rot);
        return $out;
    }

    /**
     * Places a polaroid with a soft shadow on the canvas. ($x, $y) is the top left of the rotated image.
     *
     * @param resource|GdImage $canvas
     * @param resource|GdImage $pol
     */
    private static function place($canvas, $pol, int $x, int $y, array $p, int $blur = 22, int $drop = 18): void
    {
        $w   = imagesx($pol);
        $h   = imagesy($pol);
        $pad = $blur * 3;

        // Shadow: the silhouette in grey on white, blurred at low resolution, then multiplied
        // onto the canvas. White leaves the background as it is, so this works on any background.
        $patch = imagecreatetruecolor($w + 2 * $pad, $h + 2 * $pad);
        imagefilledrectangle($patch, 0, 0, imagesx($patch), imagesy($patch), self::color($patch, [255, 255, 255]));
        $sil = imagecreatetruecolor($w, $h);
        imagealphablending($sil, false);
        imagesavealpha($sil, true);
        imagecopy($sil, $pol, 0, 0, 0, 0, $w, $h);
        imagefilter($sil, IMG_FILTER_BRIGHTNESS, -255);
        imagefilter($sil, IMG_FILTER_COLORIZE, $p['shadow'][0], $p['shadow'][1], $p['shadow'][2]);
        imagealphablending($patch, true);
        imagecopy($patch, $sil, $pad, $pad, 0, 0, $w, $h);
        imagedestroy($sil);

        // Blurred at a lower resolution (fast) in many small passes for an even falloff, then
        // scaled up step by step, each step doubled and softened again: smooth, without the
        // blocks a single big enlargement leaves on light backgrounds.
        $f      = $blur >= 16 ? 4 : 2;
        $sigma  = 1.4 * max(4, (int) ($blur / 3)) / $f; // In pixels of the small image.
        $passes = max(4, (int) round(($sigma / 0.7) ** 2));
        $small  = imagecreatetruecolor((int) ceil(imagesx($patch) / $f), (int) ceil(imagesy($patch) / $f));
        imagecopyresampled($small, $patch, 0, 0, 0, 0, imagesx($small), imagesy($small), imagesx($patch), imagesy($patch));
        for ($i = 0; $i < $passes; $i++) {
            imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);
        }
        for ($step = $f / 2; $step >= 1; $step /= 2) {
            $next = $step > 1 ? imagecreatetruecolor((int) ceil(imagesx($patch) / $step), (int) ceil(imagesy($patch) / $step)) : $patch;
            imagecopyresampled($next, $small, 0, 0, 0, 0, imagesx($next), imagesy($next), imagesx($small), imagesy($small));
            imagedestroy($small);
            imagefilter($next, IMG_FILTER_GAUSSIAN_BLUR);
            imagefilter($next, IMG_FILTER_GAUSSIAN_BLUR);
            $small = $next;
        }

        if (defined('IMG_EFFECT_MULTIPLY')) {
            imagelayereffect($canvas, IMG_EFFECT_MULTIPLY);
            imagecopy($canvas, $patch, $x - $pad, $y - $pad + $drop, 0, 0, imagesx($patch), imagesy($patch));
            imagelayereffect($canvas, IMG_EFFECT_ALPHABLEND);
        } // Very old GD without multiply: no shadow rather than a light patch.
        imagedestroy($patch);

        imagealphablending($canvas, true);
        imagecopy($canvas, $pol, $x, $y, 0, 0, $w, $h);
    }

    /**
     * Footer line (website) in the accent colour, like a link.
     *
     * @param resource|GdImage $im
     */
    private static function footer($im, array $p, string $right = ''): void
    {
        $f = self::fonts();
        self::lines($im, $f['bold'], 36, 1, self::MARGIN, self::BOTTOM - 29, $p['accent'], [self::style()['footer']]);
        if ($right !== '') {
            self::lines($im, $f['text'], 32, 1, self::MARGIN, self::BOTTOM - 26, $p['muted'], [$right], 'right', self::W - 2 * self::MARGIN);
        }
    }

    /**
     * One event: "Today" (dark) or "Tomorrow" (light), with the picture as polaroid.
     *
     * @return resource|GdImage
     */
    public static function render_event(ETCF_Event $e, string $variant)
    {
        $today = $variant === 'today';
        $p     = self::palette($today);
        $f     = self::fonts();
        $im    = self::canvas($p);
        $width = self::W - 2 * self::MARGIN;

        // "Today" / "Tomorrow", big.
        // A cancelled or postponed event says so instead of "Today" / "Tomorrow";
        // the variant "date" shows the short date.
        $dated = $variant === 'date';
        $word  = $e->status_label();
        if ($word === '' && $dated) {
            $word = self::short_date($e);
        }
        $y = self::big_word($im, $variant, $p, $word);

        // When: today and with the date as big word only the time, tomorrow day and time.
        if ($e->is_off()) {
            $when = self::long_date($e) . ', ' . ETCF_Digest::time($e);
        } elseif ($today) {
            $when = ETCF_Digest::time($e);
        } elseif ($dated) {
            // The big word already shows weekday and date.
            $when = ETCF_Digest::time($e);
        } else {
            $when = self::long_date($e) . ', ' . ETCF_Digest::time($e);
        }
        [$px, $lines] = self::fit_short($f['text'], $when, $width, 42, 34, 30);
        $y = self::lines($im, $f['text'], $px, 1.3, self::MARGIN, $y + 18, $p['fg'], $lines);

        // Caption on the polaroid strip: the title.
        $frame = 30;
        // The big word already says "Cancelled", so the caption keeps the plain title.
        $title = $e->is_off() ? str_replace("\u{00AD}", '', $e->title) : ETCF_Digest::title($e);
        $venue = self::venue_name($e);

        // Space left for the polaroid: down to the venue line above the footer.
        $venue_y = self::BOTTOM - 29 - 72;
        $bottom  = ($venue !== '' ? $venue_y : self::BOTTOM - 29) - 44;
        $top     = $y + 56;
        // Landscape pictures keep their format: a wider, flatter polaroid.
        $aspect  = self::aspect($e->id);
        $max     = $aspect > 1.0 ? 800 : 720;
        $track   = self::track();
        $title   = self::heading($title);
        [$tpx, $tlines] = self::fit($f['display'], $title, $max - 2 * 28, 60, 40, 3, $track);
        $strip  = 34 + (int) round($tpx * 1.08) * count($tlines) + 40;
        // Rotation by ~2.4° makes the image about 4 % of its width taller.
        $avail  = (int) floor(($bottom - $top - 6 - $frame - $strip - 0.084 * $frame) / (1 / $aspect + 0.042));
        $photo  = max(380, min($max, $avail));
        if ($photo < $max) {
            [$tpx, $tlines] = self::fit($f['display'], $title, $photo - 56, $tpx, 34, 3, $track);
        }

        $caption = function ($pim, int $s, int $x, int $sy, int $w, array $pp) use ($f, $tpx, $tlines, $track) {
            self::lines($pim, $f['display'], $tpx * $s, 1.08, $x + 28 * $s, $sy + 30 * $s, $pp['ink'], $tlines, 'left', 0, $track);
        };
        $angle = $today ? 2.2 : -2.4;
        $pol   = self::polaroid($e, $photo, $frame, $strip, $angle, $p, $caption);
        $px_x  = (int) ((self::W - imagesx($pol)) / 2) + ($today ? 18 : -18);
        // A flat polaroid sits a little above the middle of the free space.
        if ($aspect > 1.0) {
            $top += (int) max(0, ($bottom - $top - imagesy($pol)) * 0.4);
        }
        self::place($im, $pol, $px_x, $top, $p);
        $y = $top + imagesy($pol);
        imagedestroy($pol);

        if ($venue !== '') {
            [$vpx, $vlines] = self::fit($f['text'], $venue, $width, 38, 30, 1);
            self::lines($im, $f['text'], $vpx, 1.2, self::MARGIN, max($y + 28, $venue_y), $p['muted'], $vlines);
        }
        self::footer($im, $p);
        return $im;
    }

    /**
     * A list of events: the week, the new events, or many events on one day.
     *
     * @param ETCF_Event[] $events
     * @return resource|GdImage
     */
    public static function render_list(array $events, array $spec)
    {
        $variant = $spec['variant'];
        $p       = self::palette($variant === 'today');
        $f       = self::fonts();
        $im      = self::canvas($p);
        $width   = self::W - 2 * self::MARGIN;
        $day     = in_array($variant, ['today', 'tomorrow'], true);

        if ($day) {
            $y = self::big_word($im, $variant, $p);
            [$dpx, $dlines] = self::fit_short($f['text'], self::long_date($events[0]), $width, 42, 34, 30);
            $y = self::lines($im, $f['text'], $dpx, 1.3, self::MARGIN, $y + 18, $p['fg'], $dlines);
        } else {
            $heading = self::heading($variant === 'week' ? ETCF_Digest::heading_week() : ETCF_Digest::heading_new());
            [$hpx, $hlines] = self::fit($f['display'], $heading, $width, 104, 64, 3, self::track());
            $y = self::lines($im, $f['display'], $hpx, 1.02, self::MARGIN - 4, self::TOP, $p['fg'], $hlines, 'left', 0, self::track());
        }

        // Rows: small polaroid, date and time, title.
        // Few events get bigger rows.
        $y     += 72;
        $space  = self::BOTTOM - 100 - $y;
        $row    = min(400, (int) floor($space / max(1, count($events))));
        $photo  = max(120, min(300, $row - 80));
        $grow   = min(1, ($photo - 170) / 80); // 0 at the normal size, 1 from 250 px on.
        $text_x = self::MARGIN + $photo + 2 * 12 + 52;
        $text_w = self::W - self::MARGIN - $text_x;
        $none   = function () {
        };

        foreach (array_values($events) as $i => $e) {
            $angle = $i % 2 ? 2.6 : -2.6;
            $pol   = self::polaroid($e, $photo, 12, 40, $angle, $p, $none);
            // Landscape pictures make a flatter polaroid: centred in the height of a square one.
            $ry    = $y + (int) round(($photo - $photo / self::aspect($e->id)) / 2);
            self::place($im, $pol, self::MARGIN - 8, $ry, $p, 12, 8);
            $ph = imagesy($pol);
            imagedestroy($pol);

            $when  = $day ? ETCF_Digest::time($e) : self::short_date($e) . ', ' . self::start_time($e);
            [$wpx, $wlines] = self::fit($f['text'], $when, $text_w, 32 + 4 * $grow, 24, 2);
            [$tpx, $tlines] = self::fit($f['display'], self::heading(ETCF_Digest::title($e)), $text_w, 50 + 10 * $grow, 36, 3, self::track());
            $block = (int) round($wpx * 1.4) * count($wlines) + (int) round($tpx * 1.08) * count($tlines);
            $ty    = $ry + (int) max(0, ($ph - $block) / 2) - 6;
            $ty    = self::lines($im, $f['text'], $wpx, 1.4, $text_x, $ty, $p['muted'], $wlines);
            self::lines($im, $f['display'], $tpx, 1.08, $text_x, $ty, $p['fg'], $tlines, 'left', 0, self::track());
            $y += $row;
        }

        $pages = (int) $spec['pages'];
        self::footer($im, $p, $pages > 1 ? $spec['page'] . '/' . $pages : '');
        return $im;
    }
}
