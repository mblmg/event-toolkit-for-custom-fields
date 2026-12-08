<?php
/**
 * Signup mails in the look of the weekly preview: the double opt-in mail (DOI) and the welcome
 * mail, as complete HTML documents for transactional templates of Brevo (`htmlContent` of
 * POST /v3/smtp/templates). Same header (logo or site name), colours, fonts and footer as the
 * Brevo template of the RSS campaign (ETCF_Brevo_Template).
 *
 * Brevo placeholders:
 * - DOI link: {{ params.DOIurl }} when the signup goes through the API
 *   (POST /v3/contacts/doubleOptinConfirmation), {{ doubleoptin }} with a Brevo signup form.
 * - Welcome mail: {{ unsubscribe }} in the footer.
 *
 * Mail rules: table layout 600 px wide, all styles inline, hidden preheader first in the body,
 * images only as JPG/PNG/GIF, web font with fallback stack, fixed colour values.
 */

defined('ABSPATH') || exit;

class ETCF_Optin_Mails
{
    const TYPES = ['doi', 'welcome'];

    /** Placeholders for the confirmation link. */
    const DOI_LINKS = [
        'api'  => '{{ params.DOIurl }}',
        'form' => '{{ doubleoptin }}',
    ];

    /** Key in ETCF_Newsletter::state() with the IDs of the templates created in Brevo. */
    const STATE_KEY = 'optin_templates';

    /**
     * All texts of one mail (plain text, escaped on output).
     *
     * @return array{subject: string, preheader: string, heading: string, paragraphs: string[], button: string, note: string}
     */
    public static function texts(string $type): array
    {
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        if ($type === 'welcome') {
            $weekday = wp_date('l', ETCF_Digest::next_issue()->getTimestamp());
            $texts   = [
                /* translators: %s: site name */
                'subject'    => sprintf(__('Welcome to the newsletter of %s', 'event-toolkit-for-custom-fields'), $site),
                'preheader'  => __('Your subscription is confirmed. Here is what comes next.', 'event-toolkit-for-custom-fields'),
                'heading'    => __('Welcome!', 'event-toolkit-for-custom-fields'),
                'paragraphs' => [
                    __('Thank you for confirming. You are now on the list.', 'event-toolkit-for-custom-fields'),
                    /* translators: %s: weekday, e.g. "Monday" */
                    sprintf(__('Every %s we send you the events of the coming days and what is new in the programme.', 'event-toolkit-for-custom-fields'), $weekday),
                ],
                'button'     => __('To the programme', 'event-toolkit-for-custom-fields'),
                'note'       => '',
            ];
        } else {
            $texts = [
                'subject'    => __('Please confirm your subscription', 'event-toolkit-for-custom-fields'),
                /* translators: %s: site name */
                'preheader'  => sprintf(__('One click, and you get the newsletter of %s.', 'event-toolkit-for-custom-fields'), $site),
                'heading'    => __('Almost done', 'event-toolkit-for-custom-fields'),
                'paragraphs' => [
                    /* translators: %s: site name */
                    sprintf(__('You signed up for the newsletter of %s. Please confirm that this address is yours.', 'event-toolkit-for-custom-fields'), $site),
                ],
                'button'     => __('Confirm subscription', 'event-toolkit-for-custom-fields'),
                'note'       => __('If you did not sign up, just ignore this e-mail.', 'event-toolkit-for-custom-fields'),
            ];
        }
        $texts = (array) apply_filters('etcf_optin_mail_texts', $texts, $type);
        $texts['paragraphs'] = array_values(array_filter(array_map('strval', (array) ($texts['paragraphs'] ?? []))));
        foreach (['subject', 'preheader', 'heading', 'button', 'note'] as $key) {
            $texts[$key] = (string) ($texts[$key] ?? '');
        }
        return $texts;
    }

    public static function subject(string $type): string
    {
        return self::texts($type)['subject'];
    }

    public static function preheader(string $type): string
    {
        return self::texts($type)['preheader'];
    }

    /** 'api' or 'form'; anything else counts as 'api'. */
    public static function doi_link(string $variant = 'api'): string
    {
        return self::DOI_LINKS[$variant] ?? self::DOI_LINKS['api'];
    }

    /**
     * The mail as complete HTML document.
     *
     * @param string $type    'doi' or 'welcome'.
     * @param string $variant DOI link: 'api' ({{ params.DOIurl }}) or 'form' ({{ doubleoptin }}).
     */
    public static function html(string $type, string $variant = 'api'): string
    {
        $type  = in_array($type, self::TYPES, true) ? $type : 'doi';
        $t     = self::texts($type);
        $p     = ETCF_Newsletter::palette();
        $font  = ETCF_Newsletter::type();
        $body  = esc_attr($font['text']);
        $href  = $type === 'doi' ? self::doi_link($variant) : esc_url(ETCF_Digest::program_url());
        $fonts = ETCF_Fonts::google_css_url([$font['heading_family'], $font['text_family']], $font['weight']);
        // A mail is no WordPress page: the font stylesheet has to be part of the document.
        $fonts = $fonts !== '' ? '<link rel="stylesheet" href="' . esc_url($fonts) . '">' : ''; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- e-mail document, not a page.

        // Footer on the outer colour, readable there (as in the Brevo template).
        $muted = ETCF_Newsletter::contrast($p['outer'], $p['muted']) >= 4.5 ? $p['muted'] : $p['ink'];
        if (ETCF_Newsletter::contrast($p['outer'], $muted) < 4.5) {
            $muted = ETCF_Newsletter::contrast($p['outer'], '#111111') >= ETCF_Newsletter::contrast($p['outer'], '#ffffff') ? '#111111' : '#ffffff';
        }
        $notice = trim((string) ETCF_Newsletter::get('footer'));
        $notice = $notice !== '' ? $notice : get_bloginfo('name');
        $lines  = implode('<br>', array_map('esc_html', array_filter(array_map('trim', explode("\n", $notice)))));
        $links  = $type === 'welcome'
            ? '<p style="margin:12px 0 0;"><a href="{{ unsubscribe }}" style="color:' . esc_attr($muted) . ';text-decoration:underline;">' . esc_html__('Unsubscribe', 'event-toolkit-for-custom-fields') . '</a></p>'
            : '';

        $text = 'margin:0 0 16px;font-family:' . $body . ';font-size:16px;line-height:1.55;color:' . esc_attr($p['ink']) . ';';
        $copy = '';
        foreach ($t['paragraphs'] as $paragraph) {
            $copy .= '<p style="' . $text . '">' . esc_html($paragraph) . '</p>';
        }
        // Button as table cell with background, so Outlook shows it too.
        $button = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 ' . ($t['note'] !== '' ? '24px' : '0') . ';border-collapse:separate;"><tr>'
            . '<td align="center" bgcolor="' . esc_attr($p['button']) . '" style="background:' . esc_attr($p['button']) . ';border-radius:4px;">'
            . '<a href="' . $href . '" target="_blank" style="display:inline-block;padding:12px 24px;font-family:' . $body . ';font-size:16px;font-weight:bold;line-height:1.2;color:' . esc_attr($p['button_text']) . ';text-decoration:none;border-radius:4px;">' . esc_html($t['button']) . '</a>'
            . '</td></tr></table>';
        $note = $t['note'] !== '' ? '<p style="margin:0;font-family:' . $body . ';font-size:14px;line-height:1.5;color:' . esc_attr($p['muted']) . ';">' . esc_html($t['note']) . '</p>' : '';

        $html = '<!DOCTYPE html><html lang="' . esc_attr(get_bloginfo('language')) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="x-apple-disable-message-reformatting"><title>' . esc_html($t['subject']) . '</title>' . $fonts . '</head>'
            . '<body style="margin:0;padding:0;background:' . esc_attr($p['outer']) . ';">'
            . '<div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;color:' . esc_attr($p['outer']) . ';">' . esc_html($t['preheader']) . str_repeat('&#8199;&#847; ', 30) . '</div>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="' . esc_attr($p['outer']) . '" style="width:100%;background:' . esc_attr($p['outer']) . ';"><tr><td align="center" style="padding:24px 12px;">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;">'
            . '<tr><td bgcolor="' . esc_attr($p['card']) . '" style="padding:28px 32px 4px;background:' . esc_attr($p['card']) . ';">' . self::header() . '</td></tr>'
            . '<tr><td bgcolor="' . esc_attr($p['card']) . '" style="padding:16px 32px 32px;background:' . esc_attr($p['card']) . ';">'
            . '<h1 style="margin:0 0 16px;' . esc_attr(ETCF_Newsletter::heading_css('28px')) . 'line-height:1.2;">' . esc_html($t['heading']) . '</h1>'
            . $copy . $button . $note
            . '</td></tr>'
            . '<tr><td align="center" style="padding:20px 32px 24px;font-family:' . $body . ';font-size:13px;line-height:1.5;color:' . esc_attr($muted) . ';text-align:center;">'
            . '<p style="margin:0;">' . $lines . '</p>' . $links
            . '</td></tr></table></td></tr></table></body></html>';

        return (string) apply_filters('etcf_optin_mail_html', $html, $type, $variant);
    }

    /** Logo as in the Brevo template; only formats every mail program shows, else the site name. */
    private static function header(): string
    {
        $logo = ETCF_Brevo_Template::logo();
        $path = $logo ? strtolower((string) wp_parse_url($logo['url'], PHP_URL_PATH)) : '';
        if ($logo && preg_match('/\.(jpe?g|png|gif)$/', $path)) {
            return '<img src="' . esc_url($logo['url']) . '" width="' . (int) $logo['width'] . '" height="' . (int) $logo['height'] . '" alt="' . esc_attr(get_bloginfo('name')) . '" style="display:block;border:0;width:' . (int) $logo['width'] . 'px;height:auto;max-width:100%;">';
        }
        return '<span style="' . esc_attr(ETCF_Newsletter::heading_css('20px')) . 'line-height:1.3;">' . esc_html(get_bloginfo('name')) . '</span>';
    }

    /** File name for the download, e.g. "brevo-doi-mail.html". */
    public static function filename(string $type): string
    {
        return $type === 'welcome' ? 'brevo-welcome-mail.html' : 'brevo-doi-mail.html';
    }

    /**
     * Both mails, for the ability and for Claude.
     *
     * @return array{doi: array{subject: string, preheader: string, html: string}, welcome: array{subject: string, preheader: string, html: string}}
     */
    public static function all(string $variant = 'api'): array
    {
        $out = [];
        foreach (self::TYPES as $type) {
            $out[$type] = ['subject' => self::subject($type), 'preheader' => self::preheader($type), 'html' => self::html($type, $variant)];
        }
        return $out;
    }

    /* ------------------------------------------------------------ Brevo */

    /** @return array{doi?: int, welcome?: int} IDs of the templates created in Brevo. */
    public static function brevo_ids(): array
    {
        $ids = ETCF_Newsletter::state()[self::STATE_KEY] ?? [];
        return is_array($ids) ? array_map('intval', array_intersect_key($ids, array_flip(self::TYPES))) : [];
    }

    /**
     * Creates both mails as transactional templates in Brevo, or updates them if they exist.
     * Uses the shared Brevo key (etcf_brevo_api_key()) and the sender of the newsletter settings.
     *
     * @return array{doi: int, welcome: int}|WP_Error IDs of the templates.
     */
    public static function upload_to_brevo(string $variant = 'api')
    {
        $key = etcf_brevo_api_key();
        if ($key === '') {
            return new WP_Error('etcf_optin_key', __('Save a Brevo API key first.', 'event-toolkit-for-custom-fields'));
        }
        $from = (string) ETCF_Newsletter::get('from_email');
        if (!is_email($from)) {
            return new WP_Error('etcf_optin_sender', __('Enter a sender address that is verified in Brevo first (field "Sender address").', 'event-toolkit-for-custom-fields'));
        }
        $headers = ['api-key' => $key];
        $ids     = self::brevo_ids();
        $names   = [
            /* translators: %s: site name */
            'doi'     => __('Newsletter: confirm subscription (%s)', 'event-toolkit-for-custom-fields'),
            /* translators: %s: site name */
            'welcome' => __('Newsletter: welcome (%s)', 'event-toolkit-for-custom-fields'),
        ];
        foreach (self::TYPES as $type) {
            $data = [
                'templateName' => sprintf($names[$type], wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)),
                'subject'      => self::subject($type),
                'sender'       => ['name' => (string) ETCF_Newsletter::get('from_name'), 'email' => $from],
                'htmlContent'  => self::html($type, $variant),
                'isActive'     => true,
            ];
            if ($type === 'doi') {
                $data['tag'] = 'optin'; // Brevo marks double opt-in templates with this tag.
            }
            $result = null;
            if (!empty($ids[$type])) {
                $result = ETCF_Newsletter::request('PUT', ETCF_Newsletter::BREVO . '/smtp/templates/' . (int) $ids[$type], $headers, $data);
                // Deleted in Brevo: create it again.
                if (is_wp_error($result) && strpos($result->get_error_message(), 'HTTP 404') === 0) {
                    unset($ids[$type]);
                    $result = null;
                }
            }
            if (empty($ids[$type])) {
                $result = ETCF_Newsletter::request('POST', ETCF_Newsletter::BREVO . '/smtp/templates', $headers, $data);
                if (!is_wp_error($result)) {
                    if (empty($result['id'])) {
                        return new WP_Error('etcf_optin_brevo', __('Brevo did not create the template.', 'event-toolkit-for-custom-fields'));
                    }
                    $ids[$type] = (int) $result['id'];
                }
            }
            ETCF_Newsletter::update_state([self::STATE_KEY => $ids]);
            if (is_wp_error($result)) {
                return $result;
            }
        }
        return $ids;
    }
}
