<?php
/**
 * Newsletter editor: put together a newsletter from blocks (header, topic with picture, text,
 * events, lists, notice …) in the colours, fonts and logo of the website, then copy the finished
 * HTML into Brevo, Mailchimp, MailerLite or any other newsletter service.
 *
 * - One post of the type etcf_mailing per newsletter; the content is JSON in the meta field
 *   _etcf_mailing (blocks plus subject, preheader, footer, unsubscribe placeholder).
 * - The mail is built in the browser (assets/mailing-render.js) from that JSON and the style of
 *   the site (style()): the same palette, fonts and logo as the weekly preview, the Brevo template
 *   and the signup mails.
 * - Menu: below "Share" (regular editorial work, for everyone who can write posts).
 */

defined('ABSPATH') || exit;

class ETCF_Mailing_Editor
{
    const TYPE = 'etcf_mailing';
    const META = '_etcf_mailing';
    const NONCE = 'etcf_mailing_save';
    /** Post meta with the Brevo campaign of a newsletter: ['id' => int, 'time' => int]. */
    const BREVO_META = '_etcf_mailing_brevo';
    /** Largest HTML accepted for Brevo (bytes). */
    const MAX_HTML = 1048576;

    /** Placeholders for the unsubscribe link of common services. */
    const UNSUBSCRIBE = [
        'brevo'       => '{{ unsubscribe }}',
        'mailchimp'   => '*|UNSUB|*',
        'mailerlite'  => '{$unsubscribe}',
        'cleverreach' => '{UNSUBSCRIBE}',
        'emailit'     => '{{unsubscribe_url}}',
    ];

    /** Keys whose value is a link. */
    const URL_KEYS = ['url', 'button_url', 'image_link'];
    /** Keys with formatted text (bold, italic, links, line breaks). */
    const RICH_KEYS = ['text', 'items'];

    /** @var bool guard against recursion in the gettext filter */
    private static $renaming = false;

    public static function init(): void
    {
        add_action('init', [self::class, 'register']);
        add_action('admin_menu', [self::class, 'menu'], 20);
        add_filter('parent_file', [self::class, 'parent_file']);
        add_filter('submenu_file', [self::class, 'submenu_file']);
        add_filter('enter_title_here', [self::class, 'title_placeholder'], 10, 2);
        add_filter('gettext', [self::class, 'rename_publish'], 10, 2);
        add_action('add_meta_boxes_' . self::TYPE, [self::class, 'meta_box']);
        add_action('save_post_' . self::TYPE, [self::class, 'save']);
        add_filter('post_row_actions', [self::class, 'row_actions'], 10, 2);
        add_action('admin_post_etcf_mailing_duplicate', [self::class, 'handle_duplicate']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_action('wp_ajax_etcf_mailing_brevo', [self::class, 'handle_brevo']);
    }

    public static function register(): void
    {
        register_post_type(self::TYPE, [
            'labels'              => [
                'name'               => __('Newsletters', 'event-toolkit-for-custom-fields'),
                'singular_name'      => __('Newsletter', 'event-toolkit-for-custom-fields'),
                'menu_name'          => __('Newsletters', 'event-toolkit-for-custom-fields'),
                'add_new'            => __('New newsletter', 'event-toolkit-for-custom-fields'),
                'add_new_item'       => __('New newsletter', 'event-toolkit-for-custom-fields'),
                'edit_item'          => __('Edit newsletter', 'event-toolkit-for-custom-fields'),
                'new_item'           => __('New newsletter', 'event-toolkit-for-custom-fields'),
                'all_items'          => __('Newsletters', 'event-toolkit-for-custom-fields'),
                'search_items'       => __('Search newsletters', 'event-toolkit-for-custom-fields'),
                'not_found'          => __('No newsletters yet.', 'event-toolkit-for-custom-fields'),
                'not_found_in_trash' => __('No newsletters in the trash.', 'event-toolkit-for-custom-fields'),
            ],
            'public'              => false,
            'show_ui'             => true,
            'show_in_menu'        => false, // added below "Share" in menu()
            'show_in_rest'        => false, // classic edit screen with the block editor of the newsletter
            'exclude_from_search' => true,
            'publicly_queryable'  => false,
            'has_archive'         => false,
            'rewrite'             => false,
            'query_var'           => false,
            'supports'            => ['title', 'revisions'],
            'capability_type'     => 'post',
        ]);
    }

    /** Below "Share": the list of newsletters (editing is regular work, like sharing). */
    public static function menu(): void
    {
        add_submenu_page(
            ETCF_Admin::share_slug(),
            __('Newsletters', 'event-toolkit-for-custom-fields'),
            __('Newsletters', 'event-toolkit-for-custom-fields'),
            'edit_posts',
            'edit.php?post_type=' . self::TYPE
        );
    }

    private static function is_screen(): bool
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        return $screen && $screen->post_type === self::TYPE;
    }

    /** Keeps the menu "Share" open on the list and the edit screen. */
    public static function parent_file($file)
    {
        return self::is_screen() ? ETCF_Admin::share_slug() : $file;
    }

    public static function submenu_file($file)
    {
        return self::is_screen() ? 'edit.php?post_type=' . self::TYPE : $file;
    }

    public static function title_placeholder($text, $post)
    {
        return $post instanceof WP_Post && $post->post_type === self::TYPE
            ? __('Internal name, e.g. "Newsletter January"', 'event-toolkit-for-custom-fields')
            : $text;
    }

    /** "Publish" only means "done" here: no page on the website. */
    public static function rename_publish($translation, $text)
    {
        if (self::$renaming || !is_admin() || !in_array($text, ['Publish', 'Update', 'Published'], true)) {
            return $translation;
        }
        global $post_type;
        if ($post_type !== self::TYPE) {
            return $translation;
        }
        self::$renaming = true;
        $map = [
            'Publish'   => __('Mark as done', 'event-toolkit-for-custom-fields'),
            'Update'    => __('Save', 'event-toolkit-for-custom-fields'),
            'Published' => __('Done', 'event-toolkit-for-custom-fields'),
        ];
        self::$renaming = false;
        return $map[$text];
    }

    /* ------------------------------------------------------------ data */

    /** Content of a new newsletter: header, one topic and the next events. */
    public static function defaults(): array
    {
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        return [
            'subject'            => '',
            'preheader'          => '',
            'unsubscribe'        => self::default_unsubscribe(),
            'unsubscribe_custom' => '',
            /* translators: %s: site name */
            'footer'             => sprintf(__('You receive this e-mail because you subscribed to the newsletter of %s.', 'event-toolkit-for-custom-fields'), $site),
            'blocks'             => [
                /* translators: %s: month and year, e.g. "January 2027" */
                ['type' => 'header', 'kicker' => sprintf(__('Newsletter · %s', 'event-toolkit-for-custom-fields'), wp_date('F Y')), 'title' => '', 'text' => ''],
                ['type' => 'topic', 'kicker' => '', 'title' => '', 'text' => '', 'button_text' => '', 'button_url' => ''],
            ],
        ];
    }

    /** Unsubscribe placeholder of the service set up on the page "Newsletter", else Brevo. */
    private static function default_unsubscribe(): string
    {
        return ETCF_Newsletter::get('provider') === 'emailit' ? 'emailit' : 'brevo';
    }

    public static function get(int $post_id): array
    {
        $raw  = (string) get_post_meta($post_id, self::META, true);
        $data = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($data) ? $data : self::defaults();
    }

    /** Allowed markup in formatted text. */
    public static function allowed_html(): array
    {
        return [
            'strong' => [],
            'em'     => [],
            'br'     => [],
            'a'      => ['href' => true],
        ];
    }

    /** Cleans the JSON from the editor, key by key. */
    public static function clean($value, string $key = '')
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                if (is_string($k) && $k !== '' && $k[0] === '_') {
                    continue; // helper fields of the editor
                }
                $out[is_string($k) ? sanitize_key($k) : (int) $k] = self::clean($v, is_string($k) ? $k : $key);
            }
            return $out;
        }
        if (is_bool($value) || is_int($value)) {
            return $value;
        }
        $value = (string) $value;
        if (in_array($key, self::URL_KEYS, true)) {
            return esc_url_raw($value);
        }
        if (in_array($key, ['type', 'unsubscribe', 'ref'], true)) {
            return sanitize_key($value);
        }
        if (in_array($key, self::RICH_KEYS, true)) {
            return wp_kses($value, self::allowed_html());
        }
        // Unsubscribe placeholders of other services contain characters like { $ } | *.
        if ($key === 'unsubscribe_custom') {
            return trim(wp_strip_all_tags($value));
        }
        return sanitize_text_field($value);
    }

    /** Sanitizes a whole newsletter (also used by the tests). */
    public static function sanitize(array $data): array
    {
        $data['blocks'] = isset($data['blocks']) && is_array($data['blocks']) ? array_values(array_filter($data['blocks'], 'is_array')) : [];
        $clean          = self::clean($data);
        foreach ($clean['blocks'] as &$block) {
            if (!isset($block['image'])) {
                continue;
            }
            $image          = is_array($block['image']) ? $block['image'] : [];
            $block['image'] = ['id' => (int) ($image['id'] ?? 0), 'url' => (string) ($image['url'] ?? ''), 'alt' => (string) ($image['alt'] ?? '')];
            if ($block['image']['url'] === '') {
                unset($block['image']);
            }
        }
        unset($block);
        return $clean;
    }

    public static function save(int $post_id): void
    {
        if (!isset($_POST['etcf_mailing_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['etcf_mailing_nonce'])), self::NONCE)) {
            return;
        }
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id)) {
            return;
        }
        if (!current_user_can('edit_post', $post_id) || !isset($_POST['etcf_mailing_data'])) {
            return;
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, cleaned key by key in sanitize().
        $data = json_decode(wp_unslash($_POST['etcf_mailing_data']), true);
        if (!is_array($data)) {
            return;
        }
        update_post_meta($post_id, self::META, wp_slash((string) wp_json_encode(self::sanitize($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
    }

    /* ------------------------------------------------------------ edit screen */

    public static function meta_box(): void
    {
        add_meta_box('etcf-mailing-editor', __('Content', 'event-toolkit-for-custom-fields'), [self::class, 'render_box'], self::TYPE, 'normal', 'high');
        remove_meta_box('slugdiv', self::TYPE, 'normal');
    }

    public static function render_box(WP_Post $post): void
    {
        wp_nonce_field(self::NONCE, 'etcf_mailing_nonce');
        echo '<input type="hidden" id="etcf-mailing-data" name="etcf_mailing_data" value="' . esc_attr((string) wp_json_encode(self::get($post->ID))) . '">';
        echo '<div id="etcf-mailing-app"><p>' . esc_html__('Loading the editor …', 'event-toolkit-for-custom-fields') . '</p></div>';
        echo '<noscript><p>' . esc_html__('The newsletter editor needs JavaScript.', 'event-toolkit-for-custom-fields') . '</p></noscript>';
    }

    public static function row_actions($actions, $post)
    {
        if ($post instanceof WP_Post && $post->post_type === self::TYPE && current_user_can('edit_posts')) {
            $url = wp_nonce_url(admin_url('admin-post.php?action=etcf_mailing_duplicate&post=' . $post->ID), 'etcf_mailing_duplicate_' . $post->ID);
            $actions['etcf_duplicate'] = '<a href="' . esc_url($url) . '">' . esc_html__('Use as template for a new newsletter', 'event-toolkit-for-custom-fields') . '</a>';
        }
        return $actions;
    }

    public static function handle_duplicate(): void
    {
        $id = isset($_GET['post']) ? absint($_GET['post']) : 0;
        check_admin_referer('etcf_mailing_duplicate_' . $id);
        $source = get_post($id);
        if (!$source || $source->post_type !== self::TYPE || !current_user_can('edit_posts') || !current_user_can('read_post', $id)) {
            wp_die(esc_html__('Newsletter not found.', 'event-toolkit-for-custom-fields'));
        }
        $new = wp_insert_post([
            'post_type'   => self::TYPE,
            'post_status' => 'draft',
            /* translators: %s: name of the copied newsletter */
            'post_title'  => sprintf(__('%s (copy)', 'event-toolkit-for-custom-fields'), $source->post_title),
        ], true);
        if (is_wp_error($new)) {
            wp_die(esc_html($new->get_error_message()));
        }
        update_post_meta($new, self::META, wp_slash((string) get_post_meta($id, self::META, true)));
        wp_safe_redirect(admin_url('post.php?action=edit&post=' . $new));
        exit;
    }

    /* ------------------------------------------------------------ Brevo draft */

    /**
     * Who may create Brevo drafts: by default editors and administrators (the draft lands in
     * the organisation's Brevo account, even if nothing is sent). Filter etcf_mailing_brevo_cap.
     */
    public static function brevo_cap(): string
    {
        return (string) apply_filters('etcf_mailing_brevo_cap', 'edit_others_posts');
    }

    /** Why no Brevo draft can be made, or '' when it can. */
    public static function brevo_problem(): string
    {
        if (etcf_brevo_api_key() === '') {
            return __('Save a Brevo API key on the page "Newsletter" first.', 'event-toolkit-for-custom-fields');
        }
        if (!is_email((string) ETCF_Newsletter::get('from_email'))) {
            return __('Enter a sender address that is verified in Brevo on the page "Newsletter" first (field "Sender address").', 'event-toolkit-for-custom-fields');
        }
        return '';
    }

    /** @return array{id: int, time: int}|null The Brevo campaign of a newsletter. */
    public static function brevo_campaign(int $post_id): ?array
    {
        $meta = get_post_meta($post_id, self::BREVO_META, true);
        return is_array($meta) && !empty($meta['id']) ? ['id' => (int) $meta['id'], 'time' => (int) ($meta['time'] ?? 0)] : null;
    }

    /**
     * Creates the newsletter as campaign draft in Brevo, or updates the draft made before.
     * A campaign that is no draft any more (sent, scheduled) or was deleted in Brevo is left
     * alone, and a new draft is made. Nothing is ever sent.
     *
     * @return array{id: int, created: bool, replaced: bool}|WP_Error
     */
    public static function to_brevo(int $post_id, string $name, string $subject, string $preheader, string $html)
    {
        $problem = self::brevo_problem();
        if ($problem !== '') {
            return new WP_Error('etcf_mailing_brevo_setup', $problem);
        }
        $subject = trim($subject);
        if ($subject === '') {
            return new WP_Error('etcf_mailing_brevo_subject', __('Enter a subject first.', 'event-toolkit-for-custom-fields'));
        }
        if (trim($html) === '' || strlen($html) > self::MAX_HTML) {
            return new WP_Error('etcf_mailing_brevo_html', __('The newsletter could not be built.', 'event-toolkit-for-custom-fields'));
        }
        $headers = ['api-key' => etcf_brevo_api_key()];
        $data    = [
            'name'        => trim($name) !== '' ? trim($name) : $subject,
            'subject'     => $subject,
            'sender'      => ['name' => (string) ETCF_Newsletter::get('from_name'), 'email' => (string) ETCF_Newsletter::get('from_email')],
            'htmlContent' => $html,
        ];
        if (trim($preheader) !== '') {
            $data['previewText'] = trim($preheader);
        }
        // The list of the weekly newsletter, if one is set (a Brevo list ID is a number).
        $list = (string) ETCF_Newsletter::get('list_id');
        if (ctype_digit($list) && (int) $list > 0) {
            $data['recipients'] = ['listIds' => [(int) $list]];
        }
        $data = (array) apply_filters('etcf_mailing_brevo_campaign', $data, $post_id);

        $old      = self::brevo_campaign($post_id);
        $replaced = false;
        if ($old) {
            $current = ETCF_Newsletter::request('GET', ETCF_Newsletter::BREVO . '/emailCampaigns/' . $old['id'], $headers);
            if (!is_wp_error($current) && ($current['status'] ?? '') === 'draft') {
                $result = ETCF_Newsletter::request('PUT', ETCF_Newsletter::BREVO . '/emailCampaigns/' . $old['id'], $headers, $data);
                if (is_wp_error($result)) {
                    return $result;
                }
                update_post_meta($post_id, self::BREVO_META, ['id' => $old['id'], 'time' => time()]);
                return ['id' => $old['id'], 'created' => false, 'replaced' => false];
            }
            // Deleted, sent or scheduled: keep it as it is and make a new draft.
            if (is_wp_error($current) && strpos($current->get_error_message(), 'HTTP 404') !== 0) {
                return $current;
            }
            $replaced = true;
        }
        $result = ETCF_Newsletter::request('POST', ETCF_Newsletter::BREVO . '/emailCampaigns', $headers, $data);
        if (is_wp_error($result)) {
            return $result;
        }
        if (empty($result['id'])) {
            return new WP_Error('etcf_mailing_brevo', __('Brevo did not create the campaign.', 'event-toolkit-for-custom-fields'));
        }
        update_post_meta($post_id, self::BREVO_META, ['id' => (int) $result['id'], 'time' => time()]);
        return ['id' => (int) $result['id'], 'created' => true, 'replaced' => $replaced];
    }

    /** AJAX: save the newsletter and create / update its Brevo draft. */
    public static function handle_brevo(): void
    {
        check_ajax_referer('etcf_mailing_brevo', 'nonce');
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $post    = get_post($post_id);
        if (!$post || $post->post_type !== self::TYPE || !current_user_can('edit_post', $post_id) || !current_user_can(self::brevo_cap())) {
            wp_send_json_error(['message' => __('Not allowed.', 'event-toolkit-for-custom-fields')], 403);
        }
        // Save the current state first, so the newsletter and the draft in Brevo match.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, cleaned key by key in sanitize().
        $data = isset($_POST['data']) ? json_decode(wp_unslash($_POST['data']), true) : null;
        if (is_array($data)) {
            update_post_meta($post_id, self::META, wp_slash((string) wp_json_encode(self::sanitize($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
        }
        $name   = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        $update = [];
        if ($name !== '' && $name !== $post->post_title) {
            $update['post_title'] = $name;
        }
        // A new newsletter is still an auto-draft, which WordPress deletes after a week.
        if ($post->post_status === 'auto-draft') {
            $update['post_status'] = 'draft';
        }
        if ($update) {
            wp_update_post(['ID' => $post_id] + $update);
        }
        $result = self::to_brevo(
            $post_id,
            $name,
            isset($_POST['subject']) ? sanitize_text_field(wp_unslash($_POST['subject'])) : '',
            isset($_POST['preheader']) ? sanitize_text_field(wp_unslash($_POST['preheader'])) : '',
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- complete mail document for Brevo; only users with brevo_cap() get here, nothing is shown on the site.
            isset($_POST['html']) ? (string) wp_unslash($_POST['html']) : ''
        );
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }
        if ($result['replaced']) {
            /* translators: %d: campaign ID in Brevo */
            $message = sprintf(__('The earlier campaign is no draft any more (sent, scheduled or deleted). New draft created in Brevo (campaign %d).', 'event-toolkit-for-custom-fields'), $result['id']);
        } elseif ($result['created']) {
            /* translators: %d: campaign ID in Brevo */
            $message = sprintf(__('Draft created in Brevo (campaign %d). Check it there, choose the recipients and send it.', 'event-toolkit-for-custom-fields'), $result['id']);
        } else {
            /* translators: %d: campaign ID in Brevo */
            $message = sprintf(__('Draft updated in Brevo (campaign %d).', 'event-toolkit-for-custom-fields'), $result['id']);
        }
        wp_send_json_success(['id' => $result['id'], 'message' => $message, 'label' => __('Update draft in Brevo', 'event-toolkit-for-custom-fields')]);
    }

    /* ------------------------------------------------------------ style */

    /**
     * Everything the renderer needs to build the mail in the look of the website.
     * Filter etcf_mailing_style changes single values.
     */
    public static function style(): array
    {
        $p    = ETCF_Newsletter::palette();
        $type = ETCF_Newsletter::type();
        $logo = ETCF_Brevo_Template::logo();
        $path = $logo ? strtolower((string) wp_parse_url($logo['url'], PHP_URL_PATH)) : '';
        if (!$logo || !preg_match('/\.(jpe?g|png|gif)$/', $path)) {
            $logo = null; // WebP / SVG: many mail programs do not show them; the site name instead.
        }
        // Tinted boxes (notice, highlight, check marks): a light shade of the button colour on the card.
        $soft = ETCF_Newsletter::mix($p['card'], $p['button'], 0.14);
        if (ETCF_Newsletter::contrast($soft, $p['ink']) < 4.5) {
            $soft = ETCF_Newsletter::mix($p['card'], $p['ink'], 0.07);
        }
        $privacy = get_privacy_policy_url();
        $style   = [
            'colors'   => $p + [
                'soft'   => $soft,
                'accent' => ETCF_Newsletter::contrast($soft, $p['link']) >= 3 ? $p['link'] : $p['ink'],
                'footer' => ETCF_Newsletter::readable($p['outer'], $p['muted']),
            ],
            'fonts'    => [
                'heading'  => $type['heading'],
                'text'     => $type['text'],
                'weight'   => $type['weight'],
                'caps'     => $type['caps'],
                'tracking' => $type['tracking'],
                'css'      => ETCF_Fonts::google_css_url([$type['heading_family'], $type['text_family']], $type['weight']),
            ],
            'logo'     => $logo,
            'site'     => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            'home'     => home_url('/'),
            'lang'     => get_bloginfo('language'),
            'notice'   => trim((string) ETCF_Newsletter::get('footer')),
            'privacy'  => $privacy ? $privacy : '',
        ];
        return (array) apply_filters('etcf_mailing_style', $style);
    }

    /**
     * Upcoming events for the blocks "Event" and "Events" (copied into the newsletter, so it stays
     * as it was written even after an event is over).
     */
    public static function events(int $limit = 60): array
    {
        $now = new DateTimeImmutable('now', wp_timezone());
        $out = [];
        foreach (ETCF_Endpoints::feed_events() as $event) {
            if ($event->end < $now) {
                continue;
            }
            $image = (string) get_the_post_thumbnail_url($event->id, 'large');
            $out[] = [
                'ref'     => (string) $event->ref,
                'title'   => ETCF_Digest::title($event),
                'date'    => ETCF_Digest::date($event),
                'details' => implode(', ', array_filter([ETCF_Digest::date($event), ETCF_Digest::time($event), ETCF_Digest::venue($event)])),
                'summary' => wp_html_excerpt(wp_strip_all_tags($event->summary), 280, ' …'),
                'url'     => $event->url,
                'image'   => $image !== '' ? ['id' => (int) get_post_thumbnail_id($event->id), 'url' => $image, 'alt' => ''] : null,
            ];
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    public static function enqueue($hook): void
    {
        if (!self::is_screen() || !in_array($hook, ['post.php', 'post-new.php'], true)) {
            return;
        }
        $version = function (string $file): string {
            $time = filemtime(ETCF_DIR . $file);
            return ETCF_VERSION . ($time ? '.' . $time : '');
        };
        wp_enqueue_media();
        wp_enqueue_style('etcf-mailing-editor', plugins_url('assets/mailing-editor.css', ETCF_FILE), [], $version('assets/mailing-editor.css'));
        wp_enqueue_script('etcf-mailing-render', plugins_url('assets/mailing-render.js', ETCF_FILE), [], $version('assets/mailing-render.js'), true);
        wp_enqueue_script('etcf-mailing-editor', plugins_url('assets/mailing-editor.js', ETCF_FILE), ['etcf-mailing-render'], $version('assets/mailing-editor.js'), true);
        wp_localize_script('etcf-mailing-editor', 'etcfMailing', [
            'style'       => self::style(),
            'events'      => self::events(),
            'unsubscribe' => self::UNSUBSCRIBE,
            'programUrl'  => ETCF_Digest::program_url(),
            'brevo'       => self::brevo_config(),
            'i18n'        => self::strings(),
        ]);
    }

    /** Settings of the Brevo button; null hides it (no right to use it). */
    private static function brevo_config(): ?array
    {
        $post = get_post();
        if (!$post || !current_user_can(self::brevo_cap())) {
            return null;
        }
        $campaign = self::brevo_campaign($post->ID);
        $problem  = self::brevo_problem();
        return [
            'postId'   => $post->ID,
            'ajax'     => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('etcf_mailing_brevo'),
            'problem'  => $problem,
            'settings' => $problem !== '' && current_user_can('manage_options') ? ETCF_Admin::url('newsletter') : '',
            'campaign' => $campaign ? $campaign['id'] : 0,
            'label'    => $campaign ? __('Update draft in Brevo', 'event-toolkit-for-custom-fields') : __('Create draft in Brevo', 'event-toolkit-for-custom-fields'),
            'working'  => __('Sending to Brevo …', 'event-toolkit-for-custom-fields'),
            'failed'   => __('Brevo could not be reached.', 'event-toolkit-for-custom-fields'),
            'toSettings' => __('To the newsletter settings', 'event-toolkit-for-custom-fields'),
            'hint'     => __('Creates a campaign draft in Brevo with subject, preview text and this newsletter (unsubscribe link of Brevo). Nothing is sent: check the draft in Brevo, choose the recipients and send it there.', 'event-toolkit-for-custom-fields'),
            'last'     => $campaign && $campaign['time']
                /* translators: 1: campaign ID, 2: date and time */
                ? sprintf(__('In Brevo as campaign %1$d, last transferred %2$s.', 'event-toolkit-for-custom-fields'), $campaign['id'], wp_date(get_option('date_format') . ' ' . get_option('time_format'), $campaign['time']))
                : '',
        ];
    }

    /** All texts of the editor and the mail, translated here (the scripts have no text domain). */
    private static function strings(): array
    {
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        return [
            // Blocks.
            'header'            => __('Header', 'event-toolkit-for-custom-fields'),
            'headerHint'        => __('Issue line and headline at the top', 'event-toolkit-for-custom-fields'),
            'topic'             => __('Topic with picture', 'event-toolkit-for-custom-fields'),
            'topicHint'         => __('Picture, title, text and button', 'event-toolkit-for-custom-fields'),
            'event'             => __('Event', 'event-toolkit-for-custom-fields'),
            'eventHint'         => __('One event from the programme, with picture and date', 'event-toolkit-for-custom-fields'),
            'events'            => __('Event list', 'event-toolkit-for-custom-fields'),
            'eventsHint'        => __('Several dates, each with a link', 'event-toolkit-for-custom-fields'),
            'text'              => __('Text', 'event-toolkit-for-custom-fields'),
            'textHint'          => __('Free text, optionally with a button', 'event-toolkit-for-custom-fields'),
            'highlight'         => __('Highlight', 'event-toolkit-for-custom-fields'),
            'highlightHint'     => __('A word, number or quote large in the middle', 'event-toolkit-for-custom-fields'),
            'checklist'         => __('Check list', 'event-toolkit-for-custom-fields'),
            'checklistHint'     => __('Short points with check marks', 'event-toolkit-for-custom-fields'),
            'steps'             => __('Steps', 'event-toolkit-for-custom-fields'),
            'stepsHint'         => __('Numbered instructions', 'event-toolkit-for-custom-fields'),
            'links'             => __('Link list', 'event-toolkit-for-custom-fields'),
            'linksHint'         => __('Rows with an arrow', 'event-toolkit-for-custom-fields'),
            'notice'            => __('Notice', 'event-toolkit-for-custom-fields'),
            'noticeHint'        => __('Tinted box with a side line', 'event-toolkit-for-custom-fields'),
            // Fields.
            'kicker'            => __('Line above the headline', 'event-toolkit-for-custom-fields'),
            'kickerOpt'         => __('Small line above the title (optional)', 'event-toolkit-for-custom-fields'),
            'kickerPh'          => __('e.g. New in the programme', 'event-toolkit-for-custom-fields'),
            'headline'          => __('Headline', 'event-toolkit-for-custom-fields'),
            'headlineOpt'       => __('Headline (optional)', 'event-toolkit-for-custom-fields'),
            'intro'             => __('Introduction (optional)', 'event-toolkit-for-custom-fields'),
            'title'             => __('Title', 'event-toolkit-for-custom-fields'),
            'textOpt'           => __('Text (optional)', 'event-toolkit-for-custom-fields'),
            'picture'           => __('Picture (optional)', 'event-toolkit-for-custom-fields'),
            'buttonText'        => __('Button text (optional)', 'event-toolkit-for-custom-fields'),
            'buttonTextPh'      => __('e.g. Read more', 'event-toolkit-for-custom-fields'),
            'buttonUrl'         => __('Button link', 'event-toolkit-for-custom-fields'),
            'details'           => __('Date, time, place', 'event-toolkit-for-custom-fields'),
            'fromProgramme'     => __('Take from the programme', 'event-toolkit-for-custom-fields'),
            'moreInfo'          => __('More information', 'event-toolkit-for-custom-fields'),
            'chooseEvent'       => __('— choose an event —', 'event-toolkit-for-custom-fields'),
            'noEvents'          => __('No upcoming events found.', 'event-toolkit-for-custom-fields'),
            'addNext'           => __('Add the next events', 'event-toolkit-for-custom-fields'),
            'big'               => __('Large text', 'event-toolkit-for-custom-fields'),
            'small'             => __('Small line above (optional)', 'event-toolkit-for-custom-fields'),
            'below'             => __('Line below (optional)', 'event-toolkit-for-custom-fields'),
            'points'            => __('Points', 'event-toolkit-for-custom-fields'),
            'stepList'          => __('Steps', 'event-toolkit-for-custom-fields'),
            'linkList'          => __('Links', 'event-toolkit-for-custom-fields'),
            'dateList'          => __('Dates', 'event-toolkit-for-custom-fields'),
            'noticeText'        => __('Notice', 'event-toolkit-for-custom-fields'),
            'linkText'          => __('Link text', 'event-toolkit-for-custom-fields'),
            'linkMeta'          => __('Date line (optional)', 'event-toolkit-for-custom-fields'),
            'address'           => __('Address', 'event-toolkit-for-custom-fields'),
            'row'               => __('Row', 'event-toolkit-for-custom-fields'),
            'addRow'            => __('+ Row', 'event-toolkit-for-custom-fields'),
            'addLink'           => __('+ Link', 'event-toolkit-for-custom-fields'),
            'removeRow'         => __('Remove row', 'event-toolkit-for-custom-fields'),
            // Settings.
            'subject'           => __('Subject', 'event-toolkit-for-custom-fields'),
            'subjectPh'         => __('Subject line of the e-mail', 'event-toolkit-for-custom-fields'),
            'preheader'         => __('Preview text', 'event-toolkit-for-custom-fields'),
            'preheaderPh'       => __('Short sentence that mail programs show next to the subject', 'event-toolkit-for-custom-fields'),
            /* translators: %d: number of characters */
            'chars'             => __('%d characters', 'event-toolkit-for-custom-fields'),
            'charsLong'         => __('often cut off', 'event-toolkit-for-custom-fields'),
            'copy'              => __('Copy', 'event-toolkit-for-custom-fields'),
            'copied'            => __('Copied ✓', 'event-toolkit-for-custom-fields'),
            'copyManually'      => __('Please copy:', 'event-toolkit-for-custom-fields'),
            'footerAndUnsub'    => __('Footer and unsubscribe link', 'event-toolkit-for-custom-fields'),
            'footerNote'        => __('Note in the footer', 'event-toolkit-for-custom-fields'),
            'unsubFor'          => __('Unsubscribe link for', 'event-toolkit-for-custom-fields'),
            'unsubOwn'          => __('Other service: enter its placeholder', 'event-toolkit-for-custom-fields'),
            'unsubOwnLabel'     => __('Unsubscribe placeholder of the service', 'event-toolkit-for-custom-fields'),
            'unsubOwnPh'        => __('e.g. {unsubscribe_link}', 'event-toolkit-for-custom-fields'),
            // Rich text.
            'bold'              => __('Bold (Ctrl+B)', 'event-toolkit-for-custom-fields'),
            'boldKey'           => _x('B', 'button for bold text', 'event-toolkit-for-custom-fields'),
            'italic'            => __('Italic (Ctrl+I)', 'event-toolkit-for-custom-fields'),
            'italicKey'         => _x('I', 'button for italic text', 'event-toolkit-for-custom-fields'),
            'link'              => __('Link', 'event-toolkit-for-custom-fields'),
            'linkTitle'         => __('Link the selected text (Ctrl+K)', 'event-toolkit-for-custom-fields'),
            'unlink'            => __('Remove link', 'event-toolkit-for-custom-fields'),
            'unlinkTitle'       => __('Remove link (Ctrl+Shift+K)', 'event-toolkit-for-custom-fields'),
            'selectFirst'       => __('Please select the text to be linked first.', 'event-toolkit-for-custom-fields'),
            'linkAddress'       => __('Link address:', 'event-toolkit-for-custom-fields'),
            // Picture.
            'choosePicture'     => __('Choose picture', 'event-toolkit-for-custom-fields'),
            'changePicture'     => __('Change picture', 'event-toolkit-for-custom-fields'),
            'removePicture'     => __('Remove picture', 'event-toolkit-for-custom-fields'),
            'pictureFor'        => __('Picture for the newsletter', 'event-toolkit-for-custom-fields'),
            'use'               => __('Use', 'event-toolkit-for-custom-fields'),
            'alt'               => __('Alternative text', 'event-toolkit-for-custom-fields'),
            'altPh'             => __('What does the picture show?', 'event-toolkit-for-custom-fields'),
            'webp'              => __('Many mail programs do not show WebP or AVIF. Please choose a JPG or PNG.', 'event-toolkit-for-custom-fields'),
            // Blocks: actions.
            'moveUp'            => __('Move up (Alt+↑)', 'event-toolkit-for-custom-fields'),
            'moveDown'          => __('Move down (Alt+↓)', 'event-toolkit-for-custom-fields'),
            'duplicate'         => __('Copy', 'event-toolkit-for-custom-fields'),
            'duplicateLabel'    => __('Duplicate block', 'event-toolkit-for-custom-fields'),
            'delete'            => __('Delete', 'event-toolkit-for-custom-fields'),
            /* translators: %s: name of the block */
            'deleteConfirm'     => __('Delete the block "%s"?', 'event-toolkit-for-custom-fields'),
            /* translators: 1: number, 2: name of the block */
            'blockN'            => __('Block %1$d: %2$s', 'event-toolkit-for-custom-fields'),
            'addBlock'          => __('Add block', 'event-toolkit-for-custom-fields'),
            'keys'              => __('Keyboard: Ctrl+B bold · Ctrl+I italic · Ctrl+K link · Alt+↑/↓ moves a block or list row', 'event-toolkit-for-custom-fields'),
            // Preview and export.
            'preview'           => __('Preview', 'event-toolkit-for-custom-fields'),
            'previewTitle'      => __('Preview of the newsletter', 'event-toolkit-for-custom-fields'),
            'mobile'            => __('Phone', 'event-toolkit-for-custom-fields'),
            'desktop'           => __('Desktop', 'event-toolkit-for-custom-fields'),
            'stillEmpty'        => __('Still empty:', 'event-toolkit-for-custom-fields'),
            'copyHtml'          => __('Copy HTML', 'event-toolkit-for-custom-fields'),
            'download'          => __('As file', 'event-toolkit-for-custom-fields'),
            'howTo'             => __('In Brevo: create a campaign → design → "Paste your code" (or the HTML editor of a template) → select everything (Ctrl+A) and paste the copied HTML (Ctrl+V). Enter subject and preview text in the campaign. Other services work the same way with their HTML or code editor.', 'event-toolkit-for-custom-fields'),
            'settings'          => __('Settings', 'event-toolkit-for-custom-fields'),
            // Mail.
            'unsubscribeAsk'    => __('No more e-mails?', 'event-toolkit-for-custom-fields'),
            'unsubscribeLink'   => __('Unsubscribe here', 'event-toolkit-for-custom-fields'),
            'privacy'           => __('Privacy policy', 'event-toolkit-for-custom-fields'),
            'site'              => $site,
            // Missing fields.
            'missingSubject'    => __('Settings: subject', 'event-toolkit-for-custom-fields'),
            'missingUnsub'      => __('Settings: unsubscribe placeholder', 'event-toolkit-for-custom-fields'),
            'missingButtonText' => __('button text', 'event-toolkit-for-custom-fields'),
            'missingButtonUrl'  => __('button link', 'event-toolkit-for-custom-fields'),
            'missingItems'      => __('list rows', 'event-toolkit-for-custom-fields'),
            /* translators: %d: number of the row */
            'missingLinkText'   => __('link text %d', 'event-toolkit-for-custom-fields'),
            /* translators: %d: number of the row */
            'missingLinkUrl'    => __('address of link %d', 'event-toolkit-for-custom-fields'),
        ];
    }
}
