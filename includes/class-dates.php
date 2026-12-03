<?php
/**
 * The dates of an event as text, for posts with one or several dates:
 *
 *   [etcf_dates]               List of the dates that are not over (HTML list).
 *   [etcf_dates show="next"]   Only the next date, as text.
 *   [etcf_dates show="all"]    All dates, including those that are over.
 *
 * Breakdance gets the same as dynamic data (category "Event dates").
 */

defined('ABSPATH') || exit;

class ETCF_Dates
{
    const SHORTCODE = 'etcf_dates';

    public static function init(): void
    {
        add_shortcode(self::SHORTCODE, [self::class, 'shortcode']);
    }

    public static function shortcode($atts): string
    {
        $atts = shortcode_atts([
            'id'    => 0,
            'show'  => 'upcoming',
            'limit' => 0,
            'class' => 'etcf-dates',
        ], $atts, self::SHORTCODE);
        $post = absint($atts['id']) ?: ETCF_Links::current_post_id();
        if ($atts['show'] === 'next') {
            return esc_html(self::next($post));
        }
        return self::list_html($post, $atts['show'] === 'all', absint($atts['limit']), (string) $atts['class']);
    }

    /**
     * Dates of a post, sorted by start.
     *
     * @return ETCF_Event[]
     */
    public static function dates($post, bool $include_past = false): array
    {
        $all = ETCF_Event::all_from_post($post);
        if ($include_past) {
            return $all;
        }
        $now = new DateTimeImmutable('now', wp_timezone());
        return array_values(array_filter($all, function (ETCF_Event $e) use ($now) {
            return $e->end > $now;
        }));
    }

    /** The next date as text, e.g. "Wednesday, January 20, 2027, 6:00 pm – 9:00 pm". Empty once all dates are over. */
    public static function next($post): string
    {
        $dates = self::dates($post);
        return $dates ? self::text($dates[0]) : '';
    }

    /** List of dates as HTML. Empty if there is none. */
    public static function list_html($post, bool $include_past = false, int $limit = 0, string $class = 'etcf-dates'): string
    {
        $dates = self::dates($post, $include_past);
        if ($limit > 0) {
            $dates = array_slice($dates, 0, $limit);
        }
        if (!$dates) {
            return '';
        }
        $items = '';
        foreach ($dates as $event) {
            $label  = $event->status_label();
            $items .= '<li><time datetime="' . esc_attr($event->all_day ? $event->start->format('Y-m-d') : $event->start->format('c')) . '">'
                . esc_html(self::text($event)) . '</time>'
                . ($label !== '' ? ' <strong>' . esc_html($label) . '</strong>' : '')
                . '</li>';
        }
        return '<ul class="' . esc_attr($class) . '">' . $items . '</ul>';
    }

    /** One date as text: weekday, date and time span. */
    public static function text(ETCF_Event $event): string
    {
        $tz = $event->start->getTimezone();
        /* translators: date in the list of dates, see https://www.php.net/manual/datetime.format.php */
        $date = wp_date(__('l, F j, Y', 'event-toolkit-for-custom-fields'), $event->start->getTimestamp(), $tz);
        if ($event->all_day) {
            return $date;
        }
        $format = get_option('time_format') ?: 'H:i';
        $start  = wp_date($format, $event->start->getTimestamp(), $tz);
        $end    = wp_date($format, $event->end->getTimestamp(), $tz);
        /* translators: 1: date, 2: start time, 3: end time */
        return sprintf(__('%1$s, %2$s – %3$s', 'event-toolkit-for-custom-fields'), $date, $start, $end);
    }
}
