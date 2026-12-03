<?php
/**
 * Reads an event from the configured fields and calculates start and end.
 *
 * Rules:
 * - Start time: the first non-empty field of "Start time fields" (order = priority).
 * - No start time found: all-day event.
 * - End: "End time" field; if it is earlier than the start, the event ends on the next day.
 * - No end: start + default duration.
 */

defined('ABSPATH') || exit;

class ETCF_Event
{
    /** @var int */
    public $id;
    /** @var string */
    public $title;
    /** @var DateTimeImmutable */
    public $start;
    /** @var DateTimeImmutable */
    public $end;
    /** @var bool */
    public $all_day = false;
    /**
     * Start of the actual programme. Equals $start unless the doors field is one of the
     * start time fields; then this is the first start time field after the doors.
     *
     * @var DateTimeImmutable
     */
    public $main_start;
    /** @var DateTimeImmutable|null Doors time, if a doors field is configured and filled. */
    public $doors;
    /** @var string */
    public $location = '';
    /** @var string[] Non-empty values of the location fields, in the configured order. */
    public $location_parts = [];
    /** @var string Calendar description: summary plus link to the post. */
    public $description = '';
    /** @var string Plain description without the link. */
    public $summary = '';
    /** @var string */
    public $url = '';
    /** @var string */
    public $uid = '';
    /** @var DateTimeImmutable */
    public $modified;
    /** @var string 'scheduled', 'cancelled' or 'postponed' (setting "Status field"). */
    public $status = 'scheduled';

    /**
     * Key of this event among the dates of its post: the post ID for posts with one date
     * (exactly as before 2.13), "ID-YmdHi" for one date of a post with several dates.
     *
     * @var int|string
     */
    public $ref = 0;
    /** @var int Position among the dates of the post (0 for posts with one date). */
    public $occurrence = 0;
    /** @var int Number of dates of the post (1 for posts with one date). */
    public $occurrences = 1;

    /**
     * Loads the event of a post. Returns null if the post has no valid date.
     * For a post with several dates (setting "Dates field"): the next date that is not over,
     * or the last date once all are over.
     */
    public static function from_post($post): ?self
    {
        $all = self::all_from_post($post);
        if (!$all) {
            return null;
        }
        if (count($all) === 1) {
            return $all[0];
        }
        $now = new DateTimeImmutable('now', wp_timezone());
        foreach ($all as $event) {
            if ($event->end > $now) {
                return $event;
            }
        }
        return $all[count($all) - 1];
    }

    /**
     * All dates of a post, sorted by start. One element for posts with one date.
     *
     * @return self[]
     */
    public static function all_from_post($post): array
    {
        $post = get_post($post);
        if (!$post || !ETCF_Settings::is_configured()) {
            return [];
        }
        if ($post->post_type !== ETCF_Settings::get('post_type') || $post->post_status !== 'publish') {
            return [];
        }

        $rows = self::occurrence_rows($post->ID);
        if (!$rows) {
            $event = self::build($post, function (array $keys) use ($post) {
                return self::first_meta($post->ID, $keys);
            });
            return $event ? [$event] : [];
        }

        $events = [];
        foreach ($rows as $row) {
            $event = self::build($post, function (array $keys) use ($post, $row) {
                foreach ($keys as $key) {
                    if (array_key_exists($key, $row)) {
                        $value = $row[$key];
                        if ($value !== '' && $value !== null && $value !== false) {
                            return $value;
                        }
                        continue;
                    }
                    $value = get_post_meta($post->ID, $key, true);
                    if ($value !== '' && $value !== null && $value !== false) {
                        return $value;
                    }
                }
                return '';
            });
            if ($event) {
                $events[] = $event;
            }
        }
        usort($events, function (self $a, self $b) {
            return $a->start <=> $b->start;
        });
        $count = count($events);
        $host  = wp_parse_url(home_url(), PHP_URL_HOST);
        foreach ($events as $i => $event) {
            $suffix             = $event->start->format('YmdHi');
            $event->ref         = $post->ID . '-' . $suffix;
            $event->uid         = 'etcf-' . $post->ID . '-' . $suffix . '@' . $host;
            $event->occurrence  = $i;
            $event->occurrences = $count;
        }
        return $events;
    }

    /**
     * Event by its key (see $ref): "123" or 123 = the event of post 123 (its next date),
     * "123-202701201800" = that date of post 123. Null if there is no such event.
     */
    public static function from_ref($ref): ?self
    {
        $ref = (string) $ref;
        if (!preg_match('/^(\d+)(?:-(\d{12}))?$/', $ref, $m)) {
            return null;
        }
        if (empty($m[2])) {
            return self::from_post((int) $m[1]);
        }
        foreach (self::all_from_post((int) $m[1]) as $event) {
            if ((string) $event->ref === $ref) {
                return $event;
            }
        }
        return null;
    }

    /** Post ID of an event key (see $ref). */
    public static function ref_post_id($ref): int
    {
        return (int) strtok((string) $ref, '-');
    }

    /**
     * Rows of the dates field (setting "Dates field", a repeater), each as [sub field => value].
     * Empty if the setting is empty or the post has no rows, so the post is read as one date.
     * Reads ACPT repeaters, ACF Pro repeaters and plain arrays of rows.
     */
    public static function occurrence_rows(int $post_id): array
    {
        $key = ETCF_Settings::key_list('occurrences_key')[0] ?? '';
        if ($key === '') {
            return [];
        }
        $raw = get_post_meta($post_id, $key, true);
        $rows = [];

        if (is_array($raw) && $raw) {
            $first = reset($raw);
            if (is_array($first) && array_keys($raw) !== range(0, count($raw) - 1)) {
                // ACPT: [sub field => [index => ['value' => …], …], …]
                foreach ($raw as $sub => $values) {
                    if (!is_array($values)) {
                        continue;
                    }
                    foreach ($values as $i => $value) {
                        $rows[(int) $i][(string) $sub] = self::unwrap($value);
                    }
                }
                ksort($rows);
            } else {
                // A list of rows: [['date' => …, 'start' => …], …]
                foreach ($raw as $row) {
                    if (is_array($row)) {
                        $rows[] = array_map([self::class, 'unwrap'], $row);
                    }
                }
            }
        } elseif (is_numeric($raw) && (int) $raw > 0) {
            // ACF Pro: number of rows in the field, values in "{field}_{row}_{sub field}".
            $subs = [];
            foreach (['date_key', 'end_date_key', 'start_keys', 'end_time_key', 'doors_key'] as $setting) {
                $subs = array_merge($subs, ETCF_Settings::key_list($setting));
            }
            for ($i = 0, $n = min(200, (int) $raw); $i < $n; $i++) {
                $row = [];
                foreach (array_unique($subs) as $sub) {
                    $row[$sub] = get_post_meta($post_id, $key . '_' . $i . '_' . $sub, true);
                }
                $rows[] = $row;
            }
        }

        return array_values($rows);
    }

    /** Value of a repeater cell: ACPT wraps values as ['value' => …]. */
    private static function unwrap($value)
    {
        if (is_array($value) && array_key_exists('value', $value)) {
            return $value['value'];
        }
        return $value;
    }

    /**
     * Builds the event of a post from a value reader: $get(keys) returns the first non-empty
     * value of these fields (from the post, or from one row of the dates field).
     */
    private static function build(WP_Post $post, callable $get): ?self
    {
        $tz   = wp_timezone();
        $date = self::parse_date($get(ETCF_Settings::key_list('date_key')), $tz);
        if (!$date) {
            return null;
        }
        $end_date = self::parse_date($get(ETCF_Settings::key_list('end_date_key')), $tz);

        $event        = new self();
        $event->id    = $post->ID;
        $event->ref   = $post->ID;
        // Soft hyphens help line breaks on the website, but are noise in calendars, feeds and search results.
        $event->title = str_replace("\u{00AD}", '', html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES, 'UTF-8'));
        $event->url   = get_permalink($post);
        $event->uid   = 'etcf-' . $post->ID . '@' . wp_parse_url(home_url(), PHP_URL_HOST);
        $event->modified = new DateTimeImmutable($post->post_modified_gmt ?: 'now', new DateTimeZone('UTC'));

        $doors_keys = ETCF_Settings::key_list('doors_key');
        $doors_time = self::parse_time($get($doors_keys));
        $start_time = null;
        $main_time  = null;
        foreach (ETCF_Settings::key_list('start_keys') as $key) {
            $time = self::parse_time($get([$key]));
            if (!$time) {
                continue;
            }
            if ($start_time === null) {
                $start_time = $time;
            }
            if (!in_array($key, $doors_keys, true)) {
                $main_time = $time;
                break;
            }
        }

        if ($start_time === null) {
            // All-day. DTEND is exclusive for all-day events, hence +1 day.
            $event->all_day = true;
            $event->start   = $date;
            $last_day       = ($end_date && $end_date >= $date) ? $end_date : $date;
            $event->end     = $last_day->modify('+1 day');
            $event->main_start = $event->start;
        } else {
            $event->start      = $date->setTime($start_time[0], $start_time[1]);
            $event->main_start = $main_time ? $date->setTime($main_time[0], $main_time[1]) : $event->start;
            if ($event->main_start < $event->start) {
                // Programme start after midnight, doors before.
                $event->main_start = $event->main_start->modify('+1 day');
            }
            if ($doors_time) {
                $event->doors = $date->setTime($doors_time[0], $doors_time[1]);
            }
            $end_time     = self::parse_time($get(ETCF_Settings::key_list('end_time_key')));
            if ($end_time) {
                $end_base   = ($end_date && $end_date >= $date) ? $end_date : $date;
                $event->end = $end_base->setTime($end_time[0], $end_time[1]);
                if ($event->end <= $event->start) {
                    $event->end = $event->end->modify('+1 day');
                }
            } else {
                $minutes    = (int) ETCF_Settings::get('default_duration');
                $event->end = $event->start->modify('+' . $minutes . ' minutes');
            }
        }

        $parts = [];
        foreach (ETCF_Settings::key_list('location_keys') as $key) {
            $value = trim(wp_strip_all_tags((string) $get([$key])));
            if ($value !== '' && !in_array($value, $parts, true)) {
                $parts[] = $value;
            }
        }
        $event->location_parts = $parts;
        $event->location       = implode(', ', $parts);

        $description = '';
        foreach (ETCF_Settings::key_list('description_key') as $key) {
            $description = trim(wp_strip_all_tags((string) $get([$key])));
            if ($description !== '') {
                break;
            }
        }
        if ($description === '' && has_excerpt($post)) {
            $description = trim(wp_strip_all_tags(get_the_excerpt($post)));
        }
        if ($description === '' && trim($post->post_content) !== '') {
            // No field, no excerpt: the beginning of the post content.
            $content     = wp_strip_all_tags(strip_shortcodes(excerpt_remove_blocks($post->post_content)));
            $description = wp_trim_words($content, 55, '…');
        }
        $event->status      = self::read_status($post->ID);
        $event->summary     = html_entity_decode($description, ENT_QUOTES, 'UTF-8');
        $event->description = trim($event->summary . "\n\n" . $event->url);

        return apply_filters('etcf_event', $event, $post);
    }

    /** Status from the status field: values are compared case-insensitively with the configured lists. */
    public static function read_status(int $post_id): string
    {
        $keys = ETCF_Settings::key_list('status_key');
        if (!$keys) {
            return 'scheduled';
        }
        $value = self::first_meta($post_id, $keys);
        if (is_array($value)) {
            $value = reset($value);
        }
        $value = strtolower(trim(wp_strip_all_tags((string) $value)));
        if ($value === '') {
            return 'scheduled';
        }
        foreach (['cancelled' => 'status_cancelled', 'postponed' => 'status_postponed'] as $status => $setting) {
            $list = array_map('strtolower', array_map('trim', explode(',', (string) ETCF_Settings::get($setting))));
            if (in_array($value, array_filter($list, 'strlen'), true)) {
                return $status;
            }
        }
        return 'scheduled';
    }

    /** True if the event is cancelled or postponed, i.e. should not be promoted. */
    public function is_off(): bool
    {
        return $this->status !== 'scheduled';
    }

    /** "Cancelled" / "Postponed", or '' for scheduled events. */
    public function status_label(): string
    {
        if ($this->status === 'cancelled') {
            return __('Cancelled', 'event-toolkit-for-custom-fields');
        }
        if ($this->status === 'postponed') {
            return __('Postponed', 'event-toolkit-for-custom-fields');
        }
        return '';
    }

    /** @return mixed */
    public static function first_meta(int $post_id, array $keys)
    {
        foreach ($keys as $key) {
            $value = get_post_meta($post_id, $key, true);
            if ($value !== '' && $value !== null && $value !== false) {
                return $value;
            }
        }
        return '';
    }

    /**
     * Reads a date in common storage formats:
     * ACPT "Y-m-d", ACF "Ymd", "d.m.Y", "d/m/Y", "Y-m-d H:i:s" or a Unix timestamp.
     */
    public static function parse_date($value, DateTimeZone $tz): ?DateTimeImmutable
    {
        if (is_array($value)) {
            $value = reset($value);
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (ctype_digit($value) && strlen($value) >= 9) {
            return (new DateTimeImmutable('@' . $value))->setTimezone($tz)->setTime(0, 0);
        }
        foreach (['!Y-m-d', '!Ymd', '!d.m.Y', '!d/m/Y', '!Y-m-d H:i:s', '!Y-m-d H:i'] as $format) {
            $date   = DateTimeImmutable::createFromFormat($format, $value, $tz);
            $errors = DateTimeImmutable::getLastErrors();
            $clean  = $errors === false || (empty($errors['warning_count']) && empty($errors['error_count']));
            if ($date && $clean) {
                return $date->setTime(0, 0);
            }
        }
        return null;
    }

    /** Reads a time ("19:00:00", "19:00", "7:00 pm"). Returns [hour, minute] or null. */
    public static function parse_time($value): ?array
    {
        if (is_array($value)) {
            $value = reset($value);
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?\s*([ap]\.?m\.?)?$/i', $value, $m)) {
            $hour   = (int) $m[1];
            $minute = (int) $m[2];
            if (!empty($m[3])) {
                $pm = stripos($m[3], 'p') === 0;
                if ($hour === 12) {
                    $hour = $pm ? 12 : 0;
                } elseif ($pm) {
                    $hour += 12;
                }
            }
            if ($hour < 24 && $minute < 60) {
                return [$hour, $minute];
            }
        }
        return null;
    }
}
