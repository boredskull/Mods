<?php
/** Federation 1.1.0: the public documents and the member feed. Copyright (c) 2026 BoredSkull. ISC licence. */
if (!defined('SMF')) die('No direct access');
require_once(__DIR__ . '/Federation-Lib.php');

function federation_dispatch()
{
    global $sourcedir, $modSettings;
    $sa = isset($_GET['sa']) && is_string($_GET['sa']) ? $_GET['sa'] : '';
    if (empty($modSettings['federation_enabled'])) federation_error(404, federation_message('federation_error_federation_disabled', 'Federation disabled'));
    if ($sa === 'webfinger') return federation_webfinger();
    if ($sa === 'nodeinfo') return federation_nodeinfo(false);
    if ($sa === 'nodeinfo_document') return federation_nodeinfo(true);
    if ($sa === 'actor') return federation_actor_endpoint();
    if ($sa === 'outbox') return federation_outbox_endpoint();
    if ($sa === 'followers') return federation_followers_endpoint();
    if ($sa === 'object') return federation_object_endpoint();
    if ($sa === 'feed') return federation_feed_endpoint();
    if ($sa === 'inbox') {
        require_once($sourcedir . '/Federation-Inbox.php');
        return federation_inbox_endpoint();
    }
    federation_error(404, federation_message('federation_error_unknown_endpoint', 'Unknown endpoint'));
}
/** Drop SMF's output buffers so ob_sessrewrite cannot add PHPSESSID to JSON URLs. */
function federation_clean_output()
{
    while (ob_get_level() > 0) @ob_end_clean();
}
function federation_error($status, $reason)
{
    federation_clean_output();
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(array('error' => $reason));
    exit;
}
function federation_json($data, $type = 'application/activity+json', $status = 200)
{
    federation_clean_output();
    http_response_code($status);
    header('Content-Type: ' . $type . '; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    exit;
}
function federation_actor_name($row)
{
    global $smcFunc;
    $id = (int) $row['id_local'];
    if ($row['actor_type'] === 'board') {
        $q = $smcFunc['db_query']('', 'SELECT name FROM {db_prefix}boards WHERE id_board = {int:id}', array('id' => $id));
    } else {
        $q = $smcFunc['db_query']('', 'SELECT real_name AS name FROM {db_prefix}members WHERE id_member = {int:id}', array('id' => $id));
    }
    $item = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    return $item ? federation_decode($item['name']) : ('Actor ' . $id);
}
function federation_actor_document($row)
{
    $kind = $row['actor_type']; $id = (int) $row['id_local'];
    $url = federation_actor_url($kind, $id);
    $handle = ($kind === 'board' ? 'board-' : 'member-') . $id;
    return array(
        '@context' => array('https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1', array('manuallyApprovesFollowers'=>'https://www.w3.org/ns/activitystreams#manuallyApprovesFollowers')),
        'id' => $url, 'type' => $kind === 'board' ? 'Group' : 'Person',
        'manuallyApprovesFollowers' => true, 'preferredUsername' => $handle, 'name' => federation_actor_name($row),
        'inbox' => federation_url('inbox', ';kind=' . $kind . ';id=' . $id),
        'outbox' => federation_url('outbox', ';kind=' . $kind . ';id=' . $id),
        'followers' => federation_url('followers', ';kind=' . $kind . ';id=' . $id),
        'url' => $kind === 'board' ? federation_site() . '/index.php?board=' . $id . '.0' : federation_site() . '/index.php?action=profile;u=' . $id,
        'publicKey' => array('id' => $url . '#main-key', 'owner' => $url, 'publicKeyPem' => $row['public_key']),
    );
}
function federation_endpoint_actor()
{
    $kind = isset($_GET['kind']) && is_string($_GET['kind']) ? $_GET['kind'] : '';
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    $row = federation_actor_row($kind, $id);
    if (!$row) federation_error(404, federation_message('federation_error_unknown_actor', 'Unknown actor'));
    return $row;
}
function federation_actor_endpoint() { federation_json(federation_actor_document(federation_endpoint_actor())); }
function federation_webfinger()
{
    $resource = isset($_GET['resource']) && is_string($_GET['resource']) ? $_GET['resource'] : '';
    $domain = preg_quote(federation_origin(), '~');
    if (!preg_match('~^acct:(board|member)-([1-9][0-9]*)@' . $domain . '$~iD', $resource, $m)) federation_error(404, federation_message('federation_error_unknown_account', 'Unknown account'));
    $row = federation_actor_row(strtolower($m[1]), (int) $m[2]);
    if (!$row) federation_error(404, federation_message('federation_error_unknown_account', 'Unknown account'));
    federation_json(array('subject' => 'acct:' . strtolower($m[1]) . '-' . (int) $m[2] . '@' . federation_origin(),
        'links' => array(array('rel' => 'self', 'type' => 'application/activity+json', 'href' => federation_actor_url(strtolower($m[1]), (int) $m[2])))), 'application/jrd+json');
}
function federation_nodeinfo($document)
{
    global $smcFunc;
    if (!$document) federation_json(array('links' => array(array('rel' => 'http://nodeinfo.diaspora.software/ns/schema/2.1', 'href' => federation_url('nodeinfo_document')))), 'application/json');
    $q = $smcFunc['db_query']('', 'SELECT COUNT(*) AS c FROM {db_prefix}federation_actors WHERE enabled = {int:yes} AND actor_type = {string:kind}', array('yes' => 1, 'kind' => 'member'));
    $row = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    federation_json(array('version' => '2.1', 'software' => array('name' => 'federation', 'version' => FEDERATION_VERSION),
        'protocols' => array('activitypub'), 'services' => array('inbound' => array(), 'outbound' => array()),
        'openRegistrations' => false, 'usage' => array('users' => array('total' => (int) $row['c'])),
        'metadata' => array('smf' => '2.1')), 'application/json; profile="http://nodeinfo.diaspora.software/ns/schema/2.1#"');
}
function federation_outbox_endpoint()
{
    global $smcFunc;
    $row = federation_endpoint_actor();
    $q = $smcFunc['db_query']('', 'SELECT o.activity_json, m.body, m.subject, t.id_board, t.approved AS topic_approved FROM {db_prefix}federation_objects AS o JOIN {db_prefix}messages AS m ON (m.id_msg = o.id_message) JOIN {db_prefix}topics AS t ON (t.id_topic = o.id_topic) WHERE o.id_actor = {int:id} AND o.visible = {int:visible} AND m.approved = {int:visible} ORDER BY o.id_object DESC LIMIT 20',
        array('id' => (int) $row['id_actor'], 'visible' => 1));
    $items = array();
    while ($x = $smcFunc['db_fetch_assoc']($q)) {
        if (!federation_row_is_public($x + array('actor_type' => $row['actor_type'], 'id_local' => $row['id_local'], 'actor_enabled' => $row['enabled']))) continue;
        $a = json_decode($x['activity_json'], true);
        if (is_array($a) && isset($a['object']['content']) && $a['object']['content'] === federation_content($x['subject'], $x['body'])) $items[] = $a;
    }
    $smcFunc['db_free_result']($q);
    federation_json(array('@context' => 'https://www.w3.org/ns/activitystreams', 'id' => federation_url('outbox', ';kind=' . $row['actor_type'] . ';id=' . $row['id_local']), 'type' => 'OrderedCollection', 'totalItems' => count($items), 'orderedItems' => $items));
}
function federation_followers_endpoint()
{
    global $smcFunc;
    $row = federation_endpoint_actor();
    $q = $smcFunc['db_query']('', 'SELECT COUNT(*) AS c FROM {db_prefix}federation_followers WHERE id_actor = {int:id} AND status = {string:status}', array('id' => (int) $row['id_actor'], 'status' => 'active'));
    $x = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    federation_json(array('@context' => 'https://www.w3.org/ns/activitystreams', 'id' => federation_url('followers', ';kind=' . $row['actor_type'] . ';id=' . $row['id_local']), 'type' => 'Collection', 'totalItems' => (int) $x['c']));
}
function federation_object_endpoint()
{
    global $smcFunc;
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if ($id < 1) federation_error(404, federation_message('federation_error_unknown_object', 'Unknown object'));
    $q = $smcFunc['db_query']('', 'SELECT o.object_json, m.body, m.subject, m.approved, t.id_board, t.approved AS topic_approved, a.actor_type, a.id_local, a.enabled AS actor_enabled FROM {db_prefix}federation_objects AS o JOIN {db_prefix}messages AS m ON (m.id_msg = o.id_message) JOIN {db_prefix}topics AS t ON (t.id_topic = o.id_topic) JOIN {db_prefix}federation_actors AS a ON (a.id_actor = o.id_actor) WHERE o.id_object = {int:id} AND o.visible = {int:visible} LIMIT 1', array('id' => $id, 'visible' => 1));
    $row = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    if (!$row || !federation_row_is_public($row)) federation_error(404, federation_message('federation_error_unknown_object', 'Unknown object'));
    $obj = json_decode($row['object_json'], true);
    if (!is_array($obj) || empty($row['approved']) || ($obj['content'] ?? null) !== federation_content($row['subject'], $row['body'])) federation_error(404, federation_message('federation_error_invalid_or_outdated_object', 'Invalid or outdated object'));
    federation_json($obj);
}
/** Remote posts are HTML: keep the line breaks, drop the tags and turn &amp; and friends back into characters. */
function federation_plain_text($html)
{
    $html = preg_replace(array('~<br\s*/?>~i', '~</(?:p|div|li|blockquote|h[1-6])>~i'), array("\n", "\n\n"), (string) $html);
    return trim(preg_replace('~\n{3,}~', "\n\n", federation_decode(strip_tags($html))));
}
/** A private, read-only view of reviewed remote activity delivered to this member. */
function federation_feed_endpoint()
{
    global $user_info, $modSettings, $context, $smcFunc, $txt;
    if (empty($user_info['id']) || empty($modSettings['federation_allow_members'])) fatal_lang_error('no_access', false);
    $actor = federation_actor_row('member', (int) $user_info['id']);
    if (!$actor) fatal_lang_error('no_access', false);
    loadLanguage('Federation'); loadTemplate('Federation');
    loadCSSFile('federation.css', array('default_theme' => true, 'minimize' => false, 'seed' => FEDERATION_VERSION), 'federation_css');
    $q = $smcFunc['db_query']('', 'SELECT activity_type, remote_actor, payload, received FROM {db_prefix}federation_inbox WHERE id_actor = {int:id} AND status = {string:status} ORDER BY id_inbox DESC LIMIT 50',
        array('id' => (int) $actor['id_actor'], 'status' => 'approved'));
    $context['federation_feed'] = array();
    while ($row = $smcFunc['db_fetch_assoc']($q)) {
        $activity = json_decode($row['payload'], true);
        $object = is_array($activity) && isset($activity['object']) && is_array($activity['object']) ? $activity['object'] : array();
        $content = isset($object['content']) && is_string($object['content']) ? $object['content'] : '';
        $context['federation_feed'][] = array('type' => $row['activity_type'], 'actor' => $row['remote_actor'],
            'received' => (int) $row['received'], 'content' => federation_truncate_text(federation_plain_text($content), 2000));
    }
    $smcFunc['db_free_result']($q);
    $context['page_title'] = $txt['federation_feed'];
    $context['sub_template'] = 'federation_feed';
}
