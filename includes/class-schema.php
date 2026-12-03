<?php
/**
 * Structured data for search engines: a schema.org Event as JSON-LD on each event page.
 *
 * Google and other search engines use it to show the event with date and place in
 * their event listings. All values come from the same fields as the calendar files.
 */

defined('ABSPATH') || exit;

class ETCF_Schema
{
    public static function init(): void
    {
        add_action('wp_head', [self::class, 'output'], 20);
    }

    public static function output(): void
    {
        if (!ETCF_Settings::get('schema_enabled') || !ETCF_Settings::is_configured()) {
            return;
        }
        if (!is_singular(ETCF_Settings::get('post_type'))) {
            return;
        }
        $post  = get_queried_object();
        $event = ETCF_Event::from_post($post);
        if (!$event) {
            return;
        }
        if ($event->occurrences > 1) {
            $data = self::build_dates($post);
        } else {
            $data = self::build($event);
        }
        if (!$data) {
            return;
        }
        echo "\n" . '<script type="application/ld+json">'
            . wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)
            . '</script>' . "\n";
    }

    /**
     * A post with several dates: one schema.org Event per date that is not over (at most 20),
     * or the last date once all are over. Search engines list every date on its own.
     */
    public static function build_dates($post): array
    {
        $now   = new DateTimeImmutable('now', wp_timezone());
        $all   = ETCF_Event::all_from_post($post);
        $dates = array_values(array_filter($all, function (ETCF_Event $e) use ($now) {
            return $e->end > $now;
        }));
        if (!$dates && $all) {
            $dates = [end($all)];
        }
        $data = [];
        foreach (array_slice($dates, 0, 20) as $event) {
            $item = self::build($event);
            if ($item) {
                $data[] = $item;
            }
        }
        return $data;
    }

    /**
     * Builds the schema.org Event for an event. Returns an empty array if the event
     * should not be marked up (filter "etcf_schema" returned something empty).
     */
    public static function build(ETCF_Event $event): array
    {
        $post = get_post($event->id);

        $data = [
            '@context'            => 'https://schema.org',
            '@type'               => 'Event',
            'name'                => $event->title,
            'url'                 => $event->url,
            'startDate'           => self::date($event->main_start, $event->all_day),
            'eventStatus'         => 'https://schema.org/' . (['cancelled' => 'EventCancelled', 'postponed' => 'EventPostponed'][$event->status] ?? 'EventScheduled'),
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
        ];

        // DTEND of all-day events is exclusive; schema.org wants the last day.
        $end = $event->all_day ? $event->end->modify('-1 day') : $event->end;
        if ($end > $event->main_start || ($event->all_day && $end > $event->start)) {
            $data['endDate'] = self::date($end, $event->all_day);
        }
        if ($event->doors && !$event->all_day && $event->doors <= $event->main_start) {
            $data['doorTime'] = self::date($event->doors, false);
        }

        if ($event->summary !== '') {
            $data['description'] = wp_html_excerpt($event->summary, 1000, '…');
        }

        $image = get_the_post_thumbnail_url($post, 'full');
        if ($image) {
            $data['image'] = [$image];
        }

        $location = self::location($event);
        if ($location) {
            $data['location'] = $location;
        }

        $offers = self::offers($event);
        if ($offers) {
            $data['offers'] = $offers;
        }

        $organizer_name = (string) ETCF_Settings::get('organizer_name');
        if ($organizer_name !== '') {
            $data['organizer'] = array_filter([
                '@type' => 'Organization',
                'name'  => $organizer_name,
                'url'   => (string) ETCF_Settings::get('organizer_url'),
            ]);
        }

        /**
         * Filters the schema.org Event before output. Return an empty array to output nothing.
         *
         * @param array        $data  JSON-LD data.
         * @param ETCF_Event $event Event with calculated start and end.
         * @param WP_Post      $post  Event post.
         */
        $data = apply_filters('etcf_schema', $data, $event, $post);

        return is_array($data) ? $data : [];
    }

    private static function date(DateTimeImmutable $date, bool $all_day): string
    {
        return $all_day ? $date->format('Y-m-d') : $date->format('Y-m-d\TH:i:sP');
    }

    /**
     * Place: the first location field is the venue name, the others form the address.
     * With only one filled field it serves as both. Without any, the default venue is used.
     */
    private static function location(ETCF_Event $event): array
    {
        $parts = $event->location_parts;
        if ($parts) {
            $name    = $parts[0];
            $address = count($parts) > 1 ? implode(', ', array_slice($parts, 1)) : $parts[0];
        } else {
            $name    = (string) ETCF_Settings::get('venue_name');
            $address = (string) ETCF_Settings::get('venue_address');
            if ($name === '' && $address === '') {
                return [];
            }
            if ($name === '') {
                $name = $address;
            }
            if ($address === '') {
                $address = $name;
            }
        }

        return [
            '@type'   => 'Place',
            'name'    => $name,
            'address' => self::postal_address($address),
        ];
    }

    /**
     * Turns "Street 1, 12345 City" into a PostalAddress. Other formats are kept
     * as street address, which search engines still accept.
     */
    public static function postal_address(string $text): array
    {
        $country = (string) ETCF_Settings::get('country');
        $address = ['@type' => 'PostalAddress'];

        if (preg_match('/^(.+?),\s*(\d{4,5})\s+([^,]+?)(?:,\s*(.+))?$/u', $text, $m)) {
            $address['streetAddress']   = trim($m[1]);
            $address['postalCode']      = $m[2];
            $address['addressLocality'] = trim($m[3]);
        } else {
            $address['streetAddress'] = $text;
        }
        if ($country !== '') {
            $address['addressCountry'] = $country;
        }
        return $address;
    }

    /** Offer from the ticket link and price fields. Empty if neither is filled. */
    private static function offers(ETCF_Event $event): array
    {
        $url   = trim((string) ETCF_Event::first_meta($event->id, ETCF_Settings::key_list('ticket_url_key')));
        $price = self::price(ETCF_Event::first_meta($event->id, ETCF_Settings::key_list('price_key')));

        if ($url === '' && $price === null) {
            return [];
        }
        $offer = [
            '@type' => 'Offer',
            'url'   => $url !== '' ? esc_url_raw($url) : $event->url,
        ];
        if ($price !== null) {
            $offer['price']         = $price;
            $offer['priceCurrency'] = (string) ETCF_Settings::get('currency');
        }
        return $offer;
    }

    /**
     * Reads a price from text like "12", "12,50 €", "EUR 8.00" or "free".
     * Returns the price as a string ("12.50") or null if none is recognisable.
     *
     * @param mixed $value
     */
    public static function price($value): ?string
    {
        if (is_array($value)) {
            $value = reset($value);
        }
        $value = trim(wp_strip_all_tags((string) $value));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(free|frei|kostenlos|gratis|eintritt frei)$/iu', $value)) {
            return '0';
        }
        if (preg_match('/(\d+)(?:[.,](\d{1,2}))?/', $value, $m)) {
            return isset($m[2]) ? $m[1] . '.' . str_pad($m[2], 2, '0') : $m[1];
        }
        return null;
    }
}
