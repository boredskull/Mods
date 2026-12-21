<?php
/** Federation 1.1.0: incoming signed activities and their review. Copyright (c) 2026 BoredSkull. ISC licence. */
if (!defined('SMF')) die('No direct access');
require_once(__DIR__ . '/Federation-Protocol.php');

/** Protect the signing endpoint before performing remote discovery work. */
function federation_check_inbox_rate()
{
    global $smcFunc;
    $ip = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    if (!filter_var($ip, FILTER_VALIDATE_IP)) federation_error(429, federation_message('federation_error_unknown_request_origin', 'Unknown request origin'));
    $key = hash('sha256', $ip);
    $q = $smcFunc['db_query']('', 'SELECT window_start, hits FROM {db_prefix}federation_rate WHERE ip_hash = {string:hash} LIMIT 1', array('hash' => $key));
    $row = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    $now = time();
    if (!$row) {
        $smcFunc['db_insert']('ignore', '{db_prefix}federation_rate', array('ip_hash' => 'string-64', 'window_start' => 'int', 'hits' => 'int'),
            array($key, $now, 1), array('ip_hash'));
    } elseif ((int)$row['window_start'] <= $now - 60) {
        $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_rate SET window_start = {int:now}, hits = {int:hits} WHERE ip_hash = {string:hash}',
            array('now' => $now, 'hits' => 1, 'hash' => $key));
    } elseif ((int)$row['hits'] >= 30) {
        header('Retry-After: 60');
        federation_error(429, federation_message('federation_error_rate_limit_exceeded', 'Rate limit exceeded'));
    } else {
        $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_rate SET hits = hits + 1 WHERE ip_hash = {string:hash}', array('hash' => $key));
    }
}
/** SMF stores emoji as HTML codes, which would change the JSON: write them as JSON's own \\u codes. */
function federation_json_safe($json)
{
    return preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', function ($m) { return trim(json_encode($m[0]), '"'); }, $json) ?? $json;
}
function federation_verify_inbox($raw, $activity, $local = null)
{
    if (strlen($raw) > 262144 || !is_array($activity) || empty($activity['actor']) || !is_string($activity['actor'])) return false;
    $date = isset($_SERVER['HTTP_DATE']) ? $_SERVER['HTTP_DATE'] : '';
    $stamp = strtotime($date);
    if (!$stamp || abs(time() - $stamp) > 300) return false;
    $digest = isset($_SERVER['HTTP_DIGEST']) ? $_SERVER['HTTP_DIGEST'] : '';
    if (!hash_equals('SHA-256=' . base64_encode(hash('sha256', $raw, true)), $digest)) return false;
    $signature = isset($_SERVER['HTTP_SIGNATURE']) ? $_SERVER['HTTP_SIGNATURE'] : '';
    if (strlen($signature) > 8192) return false;
    $pieces = array();
    foreach (explode(',', $signature) as $part) if (preg_match('/^\s*([a-zA-Z]+)="([^"]*)"\s*$/D', $part, $m)) $pieces[$m[1]] = $m[2];
    if (!isset($pieces['keyId'], $pieces['headers'], $pieces['signature'])) return false;
    if (!empty($pieces['algorithm']) && !in_array(strtolower($pieces['algorithm']), array('rsa-sha256','hs2019'), true)) return false;
    $path = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    if ($path === '' || strlen($path) > 4096) return false;
    $host = strtolower(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '');
    if ($host !== strtolower(parse_url(federation_site(), PHP_URL_HOST))) return false;
    $message = federation_signed_request_string($pieces['headers'], $_SERVER);
    if ($message === false) return false;
    $binary = base64_decode($pieces['signature'], true);
    if ($binary === false) return false;
    $host = federation_safe_target($activity['actor']);
    if (!$host || federation_domain_denied($host)) return false;
    // With SMF's cache on, the sender's public key is kept for an hour, so a busy server isn't asked for it with
    // every activity. If the signature doesn't match it, the key may have changed: ask again.
    $key = 'federation_key_' . hash('sha256', $activity['actor']);
    foreach (array(true, false) as $cached) {
        $actor = $cached ? cache_get_data($key, 3600) : federation_remote_actor($activity['actor'], $local);
        if (!is_array($actor)) continue;
        if (isset($actor['publicKey']['id']) && $actor['publicKey']['id'] === $pieces['keyId'] && openssl_verify($message, $binary, $actor['publicKey']['publicKeyPem'], OPENSSL_ALGO_SHA256) === 1) {
            if (!$cached) cache_put_data($key, array('id' => $actor['id'], 'inbox' => $actor['inbox'], 'publicKey' => $actor['publicKey']), 3600);
            return $actor;
        }
    }
    return false;
}
function federation_signed_request_string($names, $server)
{
    $names = preg_split('/\s+/', strtolower(trim($names)));
    if (count($names) > 20 || count(array_unique($names)) !== count($names) || array_diff(array('(request-target)','host','date','digest'), $names)) return false;
    $lines = array();
    foreach ($names as $name) {
        if ($name === '(request-target)') $value = strtolower($server['REQUEST_METHOD'] ?? 'post') . ' ' . ($server['REQUEST_URI'] ?? '');
        else {
            if (!preg_match('/^[a-z0-9-]+$/D', $name)) return false;
            $key = strtoupper(str_replace('-', '_', $name));
            if (!in_array($key, array('CONTENT_TYPE','CONTENT_LENGTH'), true)) $key = 'HTTP_' . $key;
            if (!isset($server[$key]) || !is_string($server[$key])) return false;
            $value = trim($server[$key]);
        }
        if ($value === '' || preg_match('/[\r\n]/', $value)) return false;
        $lines[] = $name . ': ' . $value;
    }
    return implode("\n", $lines);
}
function federation_inbox_endpoint()
{
    global $modSettings, $smcFunc;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') federation_error(405, federation_message('federation_error_post_required', 'POST required'));
    if (empty($modSettings['federation_inbound'])) federation_error(404, federation_message('federation_error_inbound_federation_disabled', 'Inbound federation disabled'));
    federation_check_inbox_rate();
    $local = federation_endpoint_actor();
    $length = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
    if ($length > 262144) federation_error(413, federation_message('federation_error_activity_too_large', 'Activity too large'));
    $raw = file_get_contents('php://input', false, null, 0, 262145);
    if (!is_string($raw) || strlen($raw) > 262144) federation_error(413, federation_message('federation_error_activity_too_large', 'Activity too large'));
    $activity = json_decode($raw, true);
    if (!is_array($activity) || empty($activity['id']) || !is_string($activity['id']) || strlen($activity['id']) > 2048
        || empty($activity['type']) || !is_string($activity['type'])) federation_error(400, federation_message('federation_error_invalid_activity', 'Invalid activity'));
    federation_net();
    $remote = federation_verify_inbox($raw, $activity, $local);
    if (!$remote) federation_error(401, federation_message('federation_error_invalid_http_signature', 'Invalid HTTP signature'));
    $type = $activity['type'];
    if (!in_array($type, array('Follow', 'Undo', 'Accept', 'Reject', 'Create', 'Update', 'Delete', 'Like', 'Announce'), true)) federation_error(422, federation_message('federation_error_unsupported_activity', 'Unsupported activity'));
    // Duplicate activity IDs are ignored. The unique database key enforces this concurrently.
    $q = $smcFunc['db_query']('', 'SELECT id_inbox FROM {db_prefix}federation_inbox WHERE id_actor = {int:local} AND activity_hash = {string:id} LIMIT 1', array('local' => (int) $local['id_actor'], 'id' => hash('sha256', $activity['id'])));
    $duplicate = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    if ($duplicate) federation_json(array('accepted' => true), 'application/json', 202);
    $target = federation_actor_url($local['actor_type'], (int) $local['id_local']);
    if ($type === 'Follow' && (!isset($activity['object']) || $activity['object'] !== $target)) federation_error(422, federation_message('federation_error_wrong_followed_actor', 'Wrong followed actor'));
    // Except follow-related replies, all remote activities are quarantined for manual moderation.
    $status = 'pending';
    if ($type === 'Undo' && federation_undo_follow($local, $activity)) $status = 'handled';
    if (in_array($type, array('Accept', 'Reject'), true)) {
        $object = isset($activity['object']) && is_array($activity['object']) ? $activity['object'] : array();
        if (federation_matches_follow_reply($local, $activity)) {
            $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_following SET status = {string:status} WHERE id_actor = {int:id} AND remote_actor = {string:actor} AND status = {string:requested}',
                array('requested'=>'requested','status' => $type === 'Accept' ? 'active' : 'rejected', 'id' => (int) $local['id_actor'], 'actor' => $activity['actor']));
            $status = 'handled';
        }
    }
    if ($status === 'pending') federation_domain_quota(parse_url($activity['actor'], PHP_URL_HOST));
    $smcFunc['db_insert']('ignore', '{db_prefix}federation_inbox',
        array('id_actor' => 'int', 'activity_hash' => 'string-64', 'activity_id' => 'string', 'remote_actor' => 'string', 'activity_type' => 'string-32', 'payload' => 'string', 'status' => 'string-16', 'received' => 'int'),
        array((int) $local['id_actor'], hash('sha256', $activity['id']), $activity['id'], $activity['actor'], $type, federation_json_safe($raw), $status, time()), array('id_actor', 'activity_hash'));
    federation_event('inbound_' . strtolower($type), 'Received signed ' . $type . ', status ' . $status);
    federation_json(array('accepted' => true), 'application/json', 202);
}
function federation_domain_quota($host)
{
    global $smcFunc;
    $key = hash('sha256', 'domain:' . strtolower((string)$host));
    $now = time(); $window = $now - ($now % 86400);
    $smcFunc['db_insert']('ignore', '{db_prefix}federation_rate', array('ip_hash'=>'string-64','window_start'=>'int','hits'=>'int'), array($key,$window,0), array('ip_hash'));
    $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_rate SET hits = 0, window_start = {int:window} WHERE ip_hash = {string:key} AND window_start < {int:window}', array('key'=>$key,'window'=>$window));
    $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_rate SET hits = hits + 1 WHERE ip_hash = {string:key} AND window_start = {int:window} AND hits < 200', array('key'=>$key,'window'=>$window));
    if ((int)$smcFunc['db_affected_rows']() !== 1) federation_error(429, federation_message('federation_error_daily_domain_review_quota_reached', 'Daily domain review quota reached'));
}
function federation_matches_follow_reply($local, $activity)
{
    $expected = federation_follow_activity($local, $activity['actor']);
    $object = $activity['object'] ?? null;
    if (is_string($object)) return $object === $expected['id'];
    return is_array($object) && ($object['type'] ?? '') === 'Follow' && ($object['actor'] ?? '') === $expected['actor'] && ($object['object'] ?? '') === $expected['object'] && (!isset($object['id']) || $object['id'] === $expected['id']);
}
function federation_undo_follow($local, $activity)
{
    global $smcFunc;
    $object = $activity['object'] ?? null;
    $target = federation_actor_url($local['actor_type'], (int)$local['id_local']);
    if (is_array($object)) {
        if (($object['type'] ?? '') !== 'Follow' || ($object['actor'] ?? '') !== $activity['actor'] || ($object['object'] ?? '') !== $target) return false;
        $id = $object['id'] ?? '';
    } else $id = $object;
    if (!is_string($id) || $id === '') return false;
    $args = array('id'=>(int)$local['id_actor'], 'actor'=>$activity['actor'], 'follow'=>$id);
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}federation_followers WHERE id_actor = {int:id} AND remote_actor = {string:actor} AND (follow_id = {string:follow} OR (follow_id = {string:empty} AND {int:embedded} = 1))', $args + array('empty'=>'','embedded'=>is_array($object)?1:0));
    $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_inbox SET status = {string:handled} WHERE id_actor = {int:id} AND remote_actor = {string:actor} AND activity_id = {string:follow} AND activity_type = {string:type} AND status = {string:pending}', $args + array('handled'=>'handled','type'=>'Follow','pending'=>'pending'));
    return true;
}
function federation_review_inbox($id, $approve)
{
    global $smcFunc;
    $q = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}federation_inbox WHERE id_inbox = {int:id} AND status = {string:pending} LIMIT 1', array('id' => (int) $id, 'pending' => 'pending'));
    $row = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    if (!$row) throw new RuntimeException(federation_message('federation_error_activity_no_longer_pending', 'Activity no longer pending'));
    $actor = federation_actor_by_id((int) $row['id_actor']);
    if (!$actor) throw new RuntimeException(federation_message('federation_error_local_actor_unavailable', 'Local actor unavailable'));
    $payload = json_decode($row['payload'], true);
    if (!is_array($payload) || empty($payload['actor']) || $payload['actor'] !== $row['remote_actor']) throw new RuntimeException(federation_message('federation_error_invalid_activity_state', 'Invalid activity state'));
    if ($approve && $row['activity_type'] === 'Follow') {
        federation_net();
        $remote = federation_remote_actor($row['remote_actor'], $actor);
        if (!$remote) throw new RuntimeException(federation_message('federation_error_follower_is_no_longer_discoverable', 'Follower is no longer discoverable'));
        $q = $smcFunc['db_query']('', 'SELECT id_inbox FROM {db_prefix}federation_inbox WHERE id_inbox = {int:id} AND status = {string:pending}', array('id'=>(int)$id,'pending'=>'pending'));
        $pending = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
        if (!$pending) throw new RuntimeException(federation_message('federation_error_follow_no_longer_pending', 'Follow no longer pending'));
        $smcFunc['db_insert']('replace', '{db_prefix}federation_followers',
            array('id_actor' => 'int', 'remote_hash' => 'string-64', 'remote_actor' => 'string', 'inbox' => 'string', 'status' => 'string-16', 'follow_id'=>'string', 'shared_inbox'=>'string'),
            array((int) $actor['id_actor'], hash('sha256', $row['remote_actor']), $row['remote_actor'], $remote['inbox'], 'active', $row['activity_id'], federation_shared_inbox($row['remote_actor'], $remote['inbox'], $remote['endpoints']['sharedInbox'] ?? '')), array('id_actor', 'remote_hash'));
        $local_url = federation_actor_url($actor['actor_type'], (int) $actor['id_local']);
        $accept = array('@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $local_url . '#accept-' . $id,
            'type' => 'Accept', 'actor' => $local_url, 'object' => $payload);
        federation_enqueue($actor, $remote['inbox'], $accept);
    } elseif ($approve && $row['activity_type'] === 'Undo') {
        federation_undo_follow($actor, $payload);
    }
    // Deliberately no insertion of remote Create/Update/Delete into native SMF messages.
    // A third-party mod can opt into this reviewed activity via this extension hook.
    if ($approve && function_exists('call_integration_hook')) {
        $safe_event = array('id' => $row['activity_id'], 'type' => $row['activity_type'],
            'actor' => $row['remote_actor'], 'received' => (int) $row['received']);
        call_integration_hook('integrate_federation_approved_activity', array(&$safe_event));
    }
    $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_inbox SET status = {string:status} WHERE id_inbox = {int:id} AND status = {string:pending}',
        array('status' => $approve ? 'approved' : 'rejected', 'id' => (int) $id, 'pending' => 'pending'));
    federation_event('review', 'Activity #' . $id . ' ' . ($approve ? 'approved' : 'rejected'));
}
