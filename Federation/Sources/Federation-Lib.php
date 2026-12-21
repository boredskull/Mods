<?php
/** Federation 1.1.0: shared helpers, identities and the rules on what is public. Copyright (c) 2026 BoredSkull. ISC licence. */
if (!defined('SMF')) die('No direct access');
// The CLI worker can load this file before Federation.php.
if (!defined('FEDERATION_VERSION')) define('FEDERATION_VERSION', '1.1.0');

/** Avoid fatal errors on servers without mbstring; the deployment guide still recommends it. */
function federation_truncate_text($text, $length)
{
    return function_exists('mb_substr') ? mb_substr($text, 0, $length, 'UTF-8') : substr($text, 0, $length);
}
function federation_site()
{
    global $boardurl;
    return rtrim($boardurl, '/');
}
function federation_origin()
{
    $u = parse_url(federation_site());
    return isset($u['scheme'], $u['host']) ? strtolower($u['host']) : '';
}
function federation_url($sa, $extra = '')
{
    global $scripturl;
    return $scripturl . '?action=federation;sa=' . rawurlencode($sa) . $extra;
}
function federation_message($key, $fallback)
{
    global $txt;
    if (function_exists('loadLanguage')) loadLanguage('Federation');
    return isset($txt[$key]) ? $txt[$key] : $fallback;
}
function federation_https_ready()
{
    $u = parse_url(federation_site());
    return !empty($u['scheme']) && strtolower($u['scheme']) === 'https';
}
/**
 * Which boards a guest can really read, worked out from one query. A parent hidden from guests makes
 * a child unsuitable for publication. Kept for this request; pass true to look again.
 */
function federation_public_boards($refresh = false)
{
    global $smcFunc, $modSettings;
    static $public = null;
    if ($public !== null && !$refresh) return $public;
    $public = array();
    // With guest access switched off, no board is publicly readable.
    if (isset($modSettings['allow_guestAccess']) && empty($modSettings['allow_guestAccess'])) return $public;
    $q = $smcFunc['db_query']('', 'SELECT id_board, member_groups, deny_member_groups, redirect, id_parent FROM {db_prefix}boards', array());
    $open = array();
    while ($b = $smcFunc['db_fetch_assoc']($q))
        if (empty($b['redirect']) && in_array('-1', explode(',', (string) $b['member_groups']), true) && !in_array('-1', explode(',', (string) $b['deny_member_groups']), true))
            $open[(int) $b['id_board']] = (int) $b['id_parent'];
    $smcFunc['db_free_result']($q);
    foreach ($open as $id => $parent) {
        for ($steps = 0; $parent && isset($open[$parent]) && $steps < 100; $steps++) $parent = $open[$parent];
        if (!$parent) $public[$id] = true;
    }
    return $public;
}
function federation_guest_public_board($id)
{
    $public = federation_public_boards();
    return isset($public[(int) $id]);
}
/** The whole rule for whether a topic may be shown, for rows that carry the topic and identity columns. */
function federation_row_is_public($row)
{
    global $modSettings;
    return !empty($row['topic_approved']) && !empty($row['actor_enabled'])
        && ($row['actor_type'] !== 'board' || (int) $row['id_local'] === (int) $row['id_board'])
        && (empty($modSettings['recycle_enable']) || (int) $row['id_board'] !== (int) $modSettings['recycle_board'])
        && federation_guest_public_board((int) $row['id_board']);
}
/** Re-evaluate each published object's topic access on every read. */
function federation_topic_is_public($topic, $actor_id = 0)
{
    global $smcFunc;
    if ((int) $topic < 1) return false;
    $q = $smcFunc['db_query']('', 'SELECT t.id_board, t.approved AS topic_approved' . ($actor_id ? ', a.actor_type, a.id_local, a.enabled AS actor_enabled' : '') . ' FROM {db_prefix}topics AS t' . ($actor_id ? ' JOIN {db_prefix}federation_actors AS a ON (a.id_actor = {int:actor})' : '') . ' WHERE t.id_topic = {int:id} LIMIT 1', array('id' => (int) $topic, 'actor' => (int) $actor_id));
    $row = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    if (!$row) return false;
    return federation_row_is_public($row + array('actor_type' => '', 'actor_enabled' => 1));
}
function federation_actor_url($kind, $id)
{
    return federation_url('actor', ';kind=' . rawurlencode($kind) . ';id=' . (int) $id);
}
function federation_actor_row($kind, $id)
{
    global $smcFunc;
    if (!in_array($kind, array('board', 'member'), true) || $id < 1) return null;
    $q = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}federation_actors WHERE actor_type = {string:kind} AND id_local = {int:id} AND enabled = {int:yes} LIMIT 1', array('kind' => $kind, 'id' => $id, 'yes' => 1));
    $row = $smcFunc['db_fetch_assoc']($q);
    $smcFunc['db_free_result']($q);
    if (!$row) return null;
    if ($kind === 'board' && !federation_guest_public_board($id)) return null;
    return $row;
}
function federation_actor_by_id($actor_id, $withdrawal = false)
{
    global $smcFunc;
    $q = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}federation_actors WHERE id_actor = {int:id}' . ($withdrawal ? '' : ' AND enabled = 1') . ' LIMIT 1', array('id' => (int) $actor_id));
    $row = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    return $row && ($withdrawal || ($row['actor_type'] !== 'board' || federation_guest_public_board((int) $row['id_local']))) ? $row : null;
}
function federation_enable_actor($kind, $id)
{
    global $smcFunc, $modSettings;
    if (!federation_https_ready()) throw new RuntimeException(federation_message('federation_error_a_https_forum_url_is_required', 'A HTTPS forum URL is required'));
    if ($kind === 'board' && !federation_guest_public_board($id)) throw new RuntimeException(federation_message('federation_error_board_is_not_guest_public', 'Board is not guest-public'));
    if ($kind === 'member' && empty($modSettings['federation_allow_members'])) throw new RuntimeException(federation_message('federation_error_member_actors_disabled', 'Member actors disabled'));
    $existing = federation_actor_row($kind, $id);
    if ($existing) return $existing;
    // Re-enabling must retain actor ID and signing key, preserving remote followers.
    $q = $smcFunc['db_query']('', 'SELECT id_actor FROM {db_prefix}federation_actors WHERE actor_type = {string:kind} AND id_local = {int:id} LIMIT 1',
        array('kind' => $kind, 'id' => $id));
    $disabled = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    if ($disabled) {
        $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_actors SET enabled = {int:enabled} WHERE id_actor = {int:id}',
            array('enabled' => 1, 'id' => (int) $disabled['id_actor']));
        return federation_actor_row($kind, $id);
    }
    $key = openssl_pkey_new(array('private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 3072));
    if (!$key || !openssl_pkey_export($key, $private)) throw new RuntimeException(federation_message('federation_error_unable_to_generate_actor_key', 'Unable to generate actor key'));
    $public = openssl_pkey_get_details($key);
    $smcFunc['db_insert']('replace', '{db_prefix}federation_actors',
        array('actor_type' => 'string-12','id_local' => 'int','enabled' => 'int','public_key' => 'string','private_key' => 'string'),
        array($kind, $id, 1, $public['key'], federation_encrypt_key($private)), array('actor_type', 'id_local'));
    return federation_actor_row($kind, $id);
}
function federation_encrypt_key($pem)
{
    global $auth_secret;
    if (empty($auth_secret) || !function_exists('openssl_encrypt')) throw new RuntimeException(federation_message('federation_error_smf_auth_secret_and_openssl_are_required', 'SMF auth_secret and OpenSSL are required'));
    $nonce = random_bytes(12); $tag = '';
    $value = openssl_encrypt($pem, 'aes-256-gcm', hash('sha256', $auth_secret, true), OPENSSL_RAW_DATA, $nonce, $tag);
    if ($value === false) throw new RuntimeException(federation_message('federation_error_could_not_encrypt_actor_key', 'Could not encrypt actor key'));
    return base64_encode($nonce . $tag . $value);
}
function federation_decode($text)
{
    return html_entity_decode((string)$text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
function federation_content($subject, $body)
{
    $body = federation_decode(preg_replace('~<br\s*/?>~i', "\n", (string)$body));
    $body = preg_replace_callback('~\[(url|iurl)=([^\]\r\n]+)\](.*?)\[/\1\]~is', function($m) {
        return $m[3] . ' (' . trim($m[2], "\"'") . ')';
    }, $body);
    $body = preg_replace('~\[/?(?:b|i|u|s|url|iurl|img|quote|code|list|li|size|color|font|center|left|right|justify|pre|nobbc|spoiler|table|tr|td|sup|sub|tt|member|email|youtube|attach|hr|me|float|abbr|acronym|ftp|move|php|anchor|ltr|rtl|bdo|glow|shadow)(?:[=\s][^\]\r\n]*)?\]~i', '', $body);
    $subject = federation_decode($subject);
    if (function_exists('censorText')) { censorText($subject, true); censorText($body, true); }
    $body = federation_truncate_text($body, 10000);
    return '<p><strong>' . htmlspecialchars($subject, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong></p><p>' . nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>';
}
