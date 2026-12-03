<?php
/**
 * Breakdance dynamic data: the dates of an event (next date as text, list of dates as HTML).
 * Lives in its own file because the parent class only exists while Breakdance is active.
 */

defined('ABSPATH') || exit;

class ETCF_Breakdance_Dates_Field extends \Breakdance\DynamicData\StringField
{
    /** @var string 'next' or 'list' */
    private $mode;

    public function __construct(string $mode)
    {
        $this->mode = $mode;
    }

    public function label()
    {
        return $this->mode === 'next'
            ? __('Next date', 'event-toolkit-for-custom-fields')
            : __('Upcoming dates (list)', 'event-toolkit-for-custom-fields');
    }

    public function category()
    {
        return __('Event dates', 'event-toolkit-for-custom-fields');
    }

    public function slug()
    {
        return 'etcf_dates_' . $this->mode;
    }

    public function returnTypes()
    {
        return ['string'];
    }

    public function proOnly()
    {
        return false;
    }

    public function handler($attributes): \Breakdance\DynamicData\StringData
    {
        $post = ETCF_Links::current_post_id();
        $text = $this->mode === 'next' ? esc_html(ETCF_Dates::next($post)) : ETCF_Dates::list_html($post);
        return \Breakdance\DynamicData\StringData::fromString($text);
    }
}
