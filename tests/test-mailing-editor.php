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

require_once ABSPATH . 'wp-admin/includes/user.php';
// 8. Brevo draft, against a mocked Brevo API (no real requests).
$GLOBALS['etcf_calls'] = [];
$GLOBALS['etcf_brevo'] = ['status' => 'draft', 'get' => 200, 'post' => 201, 'put' => 204, 'next_id' => 101];
$mock = function ($pre, $args, $url) {
    if (strpos($url, 'https://api.brevo.com/v3/') !== 0) {
        return $pre;
    }
    $b = &$GLOBALS['etcf_brevo'];
    $GLOBALS['etcf_calls'][] = ['method' => $args['method'], 'url' => $url, 'body' => isset($args['body']) ? json_decode($args['body'], true) : null, 'key' => $args['headers']['api-key'] ?? ''];
    $resp = function ($code, $body) { return ['headers' => [], 'body' => wp_json_encode($body), 'response' => ['code' => $code, 'message' => ''], 'cookies' => [], 'filename' => null]; };
    if ($args['method'] === 'GET') {
        return $b['get'] === 200 ? $resp(200, ['id' => 1, 'status' => $b['status']]) : $resp($b['get'], ['code' => 'document_not_found', 'message' => 'Campaign not found']);
    }
    if ($args['method'] === 'POST') {
        return $b['post'] === 201 ? $resp(201, ['id' => $b['next_id']++]) : $resp($b['post'], ['code' => 'unauthorized', 'message' => 'Key not found']);
    }
    if ($args['method'] === 'PUT') {
        return $b['put'] === 204 ? $resp(204, null) : $resp($b['put'], ['message' => 'bad']);
    }
    return $resp(500, []);
};
add_filter('pre_http_request', $mock, 10, 3);
$nl_old = get_option(ETCF_Newsletter::OPTION);
$html   = '<!DOCTYPE html><html><body>Hallo <a href="{{ unsubscribe }}">ab</a></body></html>';

update_option(ETCF_Newsletter::OPTION, array_merge(ETCF_Newsletter::all(), ['api_key' => '', 'from_email' => '']));
$r = ETCF_Mailing_Editor::to_brevo($post_id, 'N', 'S', '', $html);
etcf_check(is_wp_error($r) && $r->get_error_code() === 'etcf_mailing_brevo_setup' && !$GLOBALS['etcf_calls'], 'no key: refused, no request');

update_option(ETCF_Newsletter::OPTION, array_merge(ETCF_Newsletter::all(), ['api_key' => 'xkeysib-test', 'from_email' => '', 'provider' => '']));
$r = ETCF_Mailing_Editor::to_brevo($post_id, 'N', 'S', '', $html);
etcf_check(is_wp_error($r) && strpos($r->get_error_message(), 'Sender') !== false || (is_wp_error($r) && $r->get_error_code() === 'etcf_mailing_brevo_setup'), 'no sender: refused');

update_option(ETCF_Newsletter::OPTION, array_merge(ETCF_Newsletter::all(), ['from_email' => 'news@example.org', 'from_name' => 'Verein', 'list_id' => '7']));
$r = ETCF_Mailing_Editor::to_brevo($post_id, 'N', '  ', '', $html);
etcf_check(is_wp_error($r) && $r->get_error_code() === 'etcf_mailing_brevo_subject', 'empty subject: refused');
$r = ETCF_Mailing_Editor::to_brevo($post_id, 'N', 'S', '', str_repeat('x', ETCF_Mailing_Editor::MAX_HTML + 1));
etcf_check(is_wp_error($r) && !$GLOBALS['etcf_calls'], 'too large: refused, no request');

$r = ETCF_Mailing_Editor::to_brevo($post_id, 'Dezember-Newsletter', 'Betreff', 'Vorschau', $html);
$c = end($GLOBALS['etcf_calls']);
etcf_check(!is_wp_error($r) && $r['id'] === 101 && $r['created'] && !$r['replaced'], 'first time: draft created');
etcf_check($c['method'] === 'POST' && substr($c['url'], -15) === '/emailCampaigns' && $c['key'] === 'xkeysib-test', 'POST /emailCampaigns with key');
etcf_check($c['body']['name'] === 'Dezember-Newsletter' && $c['body']['subject'] === 'Betreff' && $c['body']['previewText'] === 'Vorschau' && $c['body']['htmlContent'] === $html, 'campaign fields');
etcf_check($c['body']['sender'] === ['name' => 'Verein', 'email' => 'news@example.org'] && $c['body']['recipients'] === ['listIds' => [7]], 'sender and list');
etcf_check(!isset($c['body']['scheduledAt']) && !array_filter($GLOBALS['etcf_calls'], function ($x) { return strpos($x['url'], 'sendNow') !== false; }), 'nothing sent or scheduled');
etcf_check(ETCF_Mailing_Editor::brevo_campaign($post_id)['id'] === 101, 'campaign ID stored');

$GLOBALS['etcf_calls'] = [];
$r = ETCF_Mailing_Editor::to_brevo($post_id, '', 'Betreff 2', '', $html);
$m = array_column($GLOBALS['etcf_calls'], 'method');
etcf_check(!is_wp_error($r) && $r['id'] === 101 && !$r['created'] && $m === ['GET', 'PUT'], 'second time: same draft updated');
etcf_check(end($GLOBALS['etcf_calls'])['body']['name'] === 'Betreff 2' && !isset(end($GLOBALS['etcf_calls'])['body']['previewText']), 'name falls back to subject, no empty preview text');
etcf_check(substr(end($GLOBALS['etcf_calls'])['url'], -19) === '/emailCampaigns/101', 'PUT to the stored campaign');

$GLOBALS['etcf_brevo']['status'] = 'sent';
$GLOBALS['etcf_calls'] = [];
$r = ETCF_Mailing_Editor::to_brevo($post_id, 'N', 'S', '', $html);
etcf_check(!is_wp_error($r) && $r['id'] === 102 && $r['replaced'] && array_column($GLOBALS['etcf_calls'], 'method') === ['GET', 'POST'], 'sent campaign untouched, new draft');

$GLOBALS['etcf_brevo']['get'] = 404;
$GLOBALS['etcf_calls'] = [];
$r = ETCF_Mailing_Editor::to_brevo($post_id, 'N', 'S', '', $html);
etcf_check(!is_wp_error($r) && $r['id'] === 103 && $r['replaced'], 'deleted in Brevo: new draft');

$GLOBALS['etcf_brevo']['get'] = 500;
$r = ETCF_Mailing_Editor::to_brevo($post_id, 'N', 'S', '', $html);
etcf_check(is_wp_error($r) && ETCF_Mailing_Editor::brevo_campaign($post_id)['id'] === 103, 'Brevo error: reported, nothing replaced');

$GLOBALS['etcf_brevo']['get'] = 200;
$GLOBALS['etcf_brevo']['status'] = 'draft';
$GLOBALS['etcf_brevo']['put'] = 400;
$r = ETCF_Mailing_Editor::to_brevo($post_id, 'N', 'S', '', $html);
etcf_check(is_wp_error($r) && strpos($r->get_error_message(), 'HTTP 400') === 0, 'update error reported');
$GLOBALS['etcf_brevo']['put'] = 204;

delete_post_meta($post_id, ETCF_Mailing_Editor::BREVO_META);
$GLOBALS['etcf_brevo']['post'] = 401;
$r = ETCF_Mailing_Editor::to_brevo($post_id, 'N', 'S', '', $html);
etcf_check(is_wp_error($r) && strpos($r->get_error_message(), 'Key not found') !== false && !ETCF_Mailing_Editor::brevo_campaign($post_id), 'create error reported, nothing stored');
$GLOBALS['etcf_brevo']['post'] = 201;

// Emailit audience ID as list: no recipients.
update_option(ETCF_Newsletter::OPTION, array_merge(ETCF_Newsletter::all(), ['list_id' => 'aud_123']));
$GLOBALS['etcf_calls'] = [];
ETCF_Mailing_Editor::to_brevo($post_id, 'N', 'S', '', $html);
etcf_check(!isset(end($GLOBALS['etcf_calls'])['body']['recipients']), 'no numeric list: no recipients');

// Rights: authors may not, editors may.
$author = wp_insert_user(['user_login' => 'etcf_ml_au_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'author']);
$editor = wp_insert_user(['user_login' => 'etcf_ml_ed_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'editor']);
etcf_check(!user_can($author, ETCF_Mailing_Editor::brevo_cap()) && user_can($editor, ETCF_Mailing_Editor::brevo_cap()), 'right: editors yes, authors no');

// AJAX handler.
add_filter('wp_doing_ajax', '__return_true');
add_filter('wp_die_ajax_handler', function () { return function ($message) { throw new Exception((string) $message); }; });
$ajax = function (array $post) {
    $_POST = $_REQUEST = $post;
    ob_start();
    try { ETCF_Mailing_Editor::handle_brevo(); } catch (Exception $e) { /* wp_die */ }
    $out = ob_get_clean();
    $_POST = $_REQUEST = [];
    return json_decode($out, true);
};
$auto = wp_insert_post(['post_type' => ETCF_Mailing_Editor::TYPE, 'post_status' => 'auto-draft', 'post_title' => '']);
wp_set_current_user($editor);
$req = ['nonce' => wp_create_nonce('etcf_mailing_brevo'), 'post_id' => $auto, 'name' => 'Neu', 'subject' => 'Hallo', 'preheader' => 'P', 'html' => wp_slash($html), 'data' => wp_slash(wp_json_encode(['subject' => 'Hallo', 'blocks' => [['type' => 'text', 'text' => 'x<script>y</script>']]]))];
$res = $ajax($req);
etcf_check(!empty($res['success']) && !empty($res['data']['id']), 'ajax: editor creates draft');
etcf_check(get_post_status($auto) === 'draft' && get_the_title($auto) === 'Neu', 'ajax: auto-draft saved as draft with title');
etcf_check(ETCF_Mailing_Editor::get($auto)['blocks'][0]['text'] === 'x', 'ajax: newsletter saved and cleaned');
$GLOBALS['etcf_calls'] = [];
$res = $ajax(['nonce' => 'bad'] + $req);
etcf_check(empty($res['success']) && !$GLOBALS['etcf_calls'], 'ajax: wrong nonce refused');
wp_set_current_user($author);
$res = $ajax(['nonce' => wp_create_nonce('etcf_mailing_brevo')] + $req);
etcf_check(empty($res['success']) && !$GLOBALS['etcf_calls'], 'ajax: author refused');
wp_set_current_user($editor);
$other = wp_insert_post(['post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'x']);
$res = $ajax(['post_id' => $other, 'nonce' => wp_create_nonce('etcf_mailing_brevo')] + $req);
etcf_check(empty($res['success']) && !$GLOBALS['etcf_calls'], 'ajax: other post type refused');

wp_set_current_user($admin->ID);
remove_filter('pre_http_request', $mock, 10);
update_option(ETCF_Newsletter::OPTION, $nl_old);
wp_delete_post($auto, true);
wp_delete_post($other, true);
wp_delete_user($author);
wp_delete_user($editor);

wp_delete_post($post_id, true);
wp_delete_user($sub_id);
echo $GLOBALS['etcf_fail'] ? 'FAILED: ' . $GLOBALS['etcf_fail'] . ' of ' . $GLOBALS['etcf_t'] . "\n" : 'all ' . $GLOBALS['etcf_t'] . " tests passed\n";
