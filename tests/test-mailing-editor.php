<?php
/**
 * Tests of the newsletter editor (server side). Run in a test WordPress:
 * wp eval-file tests/test-mailing-editor.php
 */
$GLOBALS['etcf_t'] = 0;
$GLOBALS['etcf_fail'] = 0;
function etcf_check($ok, $name) {
    $GLOBALS['etcf_t']++;
    if (!$ok) { $GLOBALS['etcf_fail']++; }
    echo ($ok ? 'ok ' : 'FAIL ') . $GLOBALS['etcf_t'] . ' ' . $name . "\n";
}

// 1. Sanitizing.
$dirty = [
    'subject' => '<b>Hallo</b> Welt',
    'unsubscribe' => 'Brevo"><x',
    'unsubscribe_custom' => '<i>{$unsubscribe}</i>',
    '_secret' => 'x',
    'blocks' => [
        ['type' => 'topic', '_id' => 'abc', '_closed' => true, 'title' => '<script>alert(1)</script>T', 'text' => 'ok <strong>f</strong> <a href="javascript:alert(1)">x</a> <a href="https://e.org" onclick="x">y</a><img src=x onerror=1>', 'button_url' => 'javascript:alert(1)', 'image' => ['id' => '5', 'url' => 'https://e.org/a.jpg', 'alt' => '<b>a</b>', 'evil' => 1]],
        ['type' => 'checklist', 'items' => ['<em>a</em><div>b</div>', '<script>c</script>']],
        ['type' => 'links', 'items' => [['label' => 'L<script>', 'url' => 'https://e.org/x?a=1&b=2', 'meta' => 'm']]],
        ['type' => 'topic', 'image' => ['url' => '']],
        'not a block',
    ],
];
$clean = ETCF_Mailing_Editor::sanitize($dirty);
etcf_check($clean['subject'] === 'Hallo Welt', 'subject plain');
etcf_check($clean['unsubscribe'] === 'brevox', 'service key');
etcf_check($clean['unsubscribe_custom'] === '{$unsubscribe}', 'custom placeholder kept');
etcf_check(!isset($clean['_secret']) && !isset($clean['blocks'][0]['_id']) && !isset($clean['blocks'][0]['_closed']), 'helper fields dropped');
etcf_check(strpos($clean['blocks'][0]['title'], '<') === false, 'title without tags');
$text = $clean['blocks'][0]['text'];
etcf_check(strpos($text, 'javascript') === false && strpos($text, 'onclick') === false && strpos($text, '<img') === false && strpos($text, '<strong>f</strong>') !== false && strpos($text, 'href="https://e.org"') !== false, 'rich text cleaned');
etcf_check($clean['blocks'][0]['button_url'] === '', 'javascript url removed');
etcf_check($clean['blocks'][0]['image'] === ['id' => 5, 'url' => 'https://e.org/a.jpg', 'alt' => 'a'], 'image cleaned');
etcf_check($clean['blocks'][1]['items'][0] === '<em>a</em>b' && $clean['blocks'][1]['items'][1] === '', 'list rows cleaned');
etcf_check($clean['blocks'][2]['items'][0]['label'] === 'L' && $clean['blocks'][2]['items'][0]['url'] === 'https://e.org/x?a=1&b=2', 'link rows');
etcf_check(!isset($clean['blocks'][3]['image']), 'empty image removed');
etcf_check(count($clean['blocks']) === 4, 'non-blocks dropped');

// 2. Saving: nonce and capability.
$admin  = get_users(['role' => 'administrator', 'number' => 1])[0];
$sub_id = wp_insert_user(['user_login' => 'etcf_ml_sub_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
wp_set_current_user($admin->ID);
$post_id = wp_insert_post(['post_type' => ETCF_Mailing_Editor::TYPE, 'post_status' => 'draft', 'post_title' => 'Test ML']);
$json = wp_json_encode(['subject' => 'S1', 'blocks' => [['type' => 'text', 'text' => 'Hi']]]);

$_POST = ['etcf_mailing_data' => wp_slash($json)];
ETCF_Mailing_Editor::save($post_id);
etcf_check(get_post_meta($post_id, ETCF_Mailing_Editor::META, true) === '', 'no nonce: not saved');

$_POST = ['etcf_mailing_data' => wp_slash($json), 'etcf_mailing_nonce' => 'wrong'];
ETCF_Mailing_Editor::save($post_id);
etcf_check(get_post_meta($post_id, ETCF_Mailing_Editor::META, true) === '', 'wrong nonce: not saved');

wp_set_current_user($sub_id);
$_POST = ['etcf_mailing_data' => wp_slash($json), 'etcf_mailing_nonce' => wp_create_nonce(ETCF_Mailing_Editor::NONCE)];
ETCF_Mailing_Editor::save($post_id);
etcf_check(get_post_meta($post_id, ETCF_Mailing_Editor::META, true) === '', 'subscriber: not saved');

wp_set_current_user($admin->ID);
$_POST = ['etcf_mailing_data' => wp_slash($json), 'etcf_mailing_nonce' => wp_create_nonce(ETCF_Mailing_Editor::NONCE)];
ETCF_Mailing_Editor::save($post_id);
$data = ETCF_Mailing_Editor::get($post_id);
etcf_check(($data['subject'] ?? '') === 'S1' && ($data['blocks'][0]['text'] ?? '') === 'Hi', 'admin with nonce: saved');

// Unicode and quotes survive the slashing round trip.
$_POST = ['etcf_mailing_data' => wp_slash(wp_json_encode(['subject' => 'Grüße „Ü“ \\ "q"', 'blocks' => []])), 'etcf_mailing_nonce' => wp_create_nonce(ETCF_Mailing_Editor::NONCE)];
ETCF_Mailing_Editor::save($post_id);
etcf_check(ETCF_Mailing_Editor::get($post_id)['subject'] === 'Grüße „Ü“ \\ "q"', 'unicode, backslash and quotes kept');
$_POST = [];

// 3. Defaults for a new newsletter.
$def = ETCF_Mailing_Editor::get(0);
etcf_check($def['blocks'][0]['type'] === 'header' && in_array($def['unsubscribe'], ['brevo', 'emailit'], true), 'defaults');

// 4. Style: complete, readable footer, filter.
$style = ETCF_Mailing_Editor::style();
foreach (['outer', 'card', 'ink', 'muted', 'line', 'link', 'button', 'button_text', 'soft', 'accent', 'footer'] as $k) {
    etcf_check(isset($style['colors'][$k]) && preg_match('/^#[0-9a-f]{6}$/', $style['colors'][$k]), 'colour ' . $k);
}
etcf_check(ETCF_Newsletter::contrast($style['colors']['outer'], $style['colors']['footer']) >= 4.5, 'footer readable on outer');
etcf_check(ETCF_Newsletter::contrast($style['colors']['soft'], $style['colors']['ink']) >= 4.5, 'text readable on soft boxes');
etcf_check(!$style['logo'] || preg_match('/\.(jpe?g|png|gif)$/i', $style['logo']['url']), 'logo format for mail');
$f = function ($p) { $p['card'] = '#ffffff'; $p['ink'] = '#222222'; $p['outer'] = '#eeeeee'; $p['muted'] = '#999999'; return $p; };
add_filter('etcf_newsletter_palette', $f);
$light = ETCF_Mailing_Editor::style();
remove_filter('etcf_newsletter_palette', $f);
etcf_check($light['colors']['card'] === '#ffffff' && ETCF_Newsletter::contrast('#eeeeee', $light['colors']['footer']) >= 4.5, 'light look: footer darkened to stay readable');

// 5. Events for the event blocks.
$events = ETCF_Mailing_Editor::events();
etcf_check(is_array($events), 'events list');
if ($events) {
    $e = $events[0];
    etcf_check($e['title'] !== '' && $e['details'] !== '' && strpos($e['url'], 'http') === 0, 'event fields');
}

// 6. Post type is not public.
$pt = get_post_type_object(ETCF_Mailing_Editor::TYPE);
etcf_check($pt && !$pt->public && !$pt->publicly_queryable && $pt->show_ui, 'post type private with UI');

// 7. Duplicate: row action only with nonce link.
$actions = ETCF_Mailing_Editor::row_actions([], get_post($post_id));
etcf_check(isset($actions['etcf_duplicate']) && strpos($actions['etcf_duplicate'], '_wpnonce=') !== false, 'duplicate link has nonce');

wp_delete_post($post_id, true);
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user($sub_id);
echo $GLOBALS['etcf_fail'] ? 'FAILED: ' . $GLOBALS['etcf_fail'] . ' of ' . $GLOBALS['etcf_t'] . "\n" : 'all ' . $GLOBALS['etcf_t'] . " tests passed\n";
