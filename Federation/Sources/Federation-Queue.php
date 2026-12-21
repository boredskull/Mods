<?php
/** Federation 1.1.0: sending the delivery queue, and the checks and tidying the worker does. Copyright (c) 2026 BoredSkull. ISC licence. */
if (!defined('SMF')) die('No direct access');
require_once(__DIR__ . '/Federation-Protocol.php');

/**
 * Return the local object ID for content that must remain public until delivery.
 * A false return rejects malformed/non-local outgoing Create/Update activities.
 * Delete is intentionally permitted after removal (and returns null).
 */
function federation_outbound_object_id($payload)
{
    if (!is_array($payload) || !isset($payload['type']) || !in_array($payload['type'], array('Create', 'Update'), true)) return null;
    if (empty($payload['object']['id']) || !is_string($payload['object']['id'])) return false;
    $object_url = $payload['object']['id'];
    $prefix = federation_url('object', ';id=');
    if (strpos($object_url, $prefix) !== 0) return false;
    $id = substr($object_url, strlen($prefix));
    if (!preg_match('/^[1-9][0-9]*$/D', $id)) return false;
    return (int) $id;
}
/** Refuse queued publication if content has since become private or withdrawn. */
function federation_delivery_content_public($actor_id, $payload)
{
    global $smcFunc;
    $object_id = federation_outbound_object_id($payload);
    if ($object_id === null) return true;
    if ($object_id === false) return false;
    $q = $smcFunc['db_query']('', 'SELECT o.visible, o.object_json, m.body, m.subject, m.approved, t.id_board, t.approved AS topic_approved, a.actor_type, a.id_local, a.enabled AS actor_enabled FROM {db_prefix}federation_objects AS o JOIN {db_prefix}messages AS m ON (m.id_msg = o.id_message) JOIN {db_prefix}topics AS t ON (t.id_topic = o.id_topic) JOIN {db_prefix}federation_actors AS a ON (a.id_actor = o.id_actor) WHERE o.id_object = {int:object} AND o.id_actor = {int:actor} LIMIT 1',
        array('object' => $object_id, 'actor' => (int) $actor_id));
    $row = $smcFunc['db_fetch_assoc']($q);
    $smcFunc['db_free_result']($q);
    if (!$row || empty($row['visible']) || empty($row['approved']) || !federation_row_is_public($row)) return false;
    $current=json_decode($row['object_json'],true);
    return is_array($current) && ($current['content'] ?? null) === federation_content($row['subject'], $row['body']) && ($current['content'] ?? null) === ($payload['object']['content'] ?? null) && ($current['name'] ?? null) === ($payload['object']['name'] ?? null);
}
function federation_delivery_recipient_active($job, $payload, $actor)
{
    global $smcFunc;
    if (!in_array($payload['type'] ?? '', array('Create','Update'),true)) return true;
    federation_net();
    if (!$actor) return false;
    $q=$smcFunc['db_query']('', 'SELECT remote_actor, inbox, shared_inbox FROM {db_prefix}federation_followers WHERE id_actor = {int:id} AND (inbox = {string:inbox} OR shared_inbox = {string:inbox}) AND status = {string:active}', array('id'=>(int)$job['id_actor'],'inbox'=>$job['inbox'],'active'=>'active'));
    $active = false;
    while ($r=$smcFunc['db_fetch_assoc']($q)) {
        if ($r['inbox'] === $job['inbox'] || (federation_public_fanout($actor, $payload) && federation_shared_inbox($r['remote_actor'], $r['inbox'], $r['shared_inbox']) === $job['inbox'])) { $active = true; break; }
    }
    $smcFunc['db_free_result']($q); return $active;
}
/** Run from administrator queue screen or SMF scheduled background job. */
function federation_run_queue($limit = 10, $budget = 0)
{
    global $smcFunc, $modSettings;
    if (empty($modSettings['federation_enabled'])) return 0;
    federation_net();
    $started = microtime(true);
    if (PHP_SAPI === 'cli') { federation_reconcile(); federation_prune(); }
    // Nothing is due most of the time.
    $limit = max(1, min(25, (int) $limit));
    // Recover deliveries left claimed by a crashed worker (the HTTP timeout is 15 seconds).
    $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_delivery SET status = {string:queued} WHERE status = {string:working} AND next_try <= {int:now}',
        array('queued' => 'queued', 'working' => 'working', 'now' => time()));
    $q = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}federation_delivery WHERE status = {string:queued} AND next_try <= {int:now} ORDER BY next_try, id_delivery LIMIT {int:limit}',
        array('queued' => 'queued', 'now' => time(), 'limit' => $limit));
    $jobs = array(); while ($row = $smcFunc['db_fetch_assoc']($q)) $jobs[] = $row;
    $smcFunc['db_free_result']($q);
    $handled = 0;
    foreach ($jobs as $job) {
        // Sending can take minutes, so look at the boards' permissions again for each one.
        federation_public_boards(true);
        if ($budget && microtime(true) - $started >= $budget - 5) break;
        $id = (int) $job['id_delivery']; $attempt = (int) $job['attempts'] + 1;
        // Claim by ID and status so parallel runners cannot send the same delivery.
        $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_delivery SET status = {string:working}, next_try = {int:recover_at} WHERE id_delivery = {int:id} AND status = {string:queued}',
            array('working' => 'working', 'queued' => 'queued', 'id' => $id, 'recover_at' => time() + 300));
        if ((int) $smcFunc['db_affected_rows']() !== 1) continue;
        $payload = json_decode($job['payload'], true);
        if (is_array($payload) && ($payload['type'] ?? '') === 'Create') {
            $object_id = federation_outbound_object_id($payload);
            if ($object_id) {
                $q = $smcFunc['db_query']('', 'SELECT object_json FROM {db_prefix}federation_objects WHERE id_object = {int:id} AND id_actor = {int:actor} AND visible = 1', array('id'=>$object_id,'actor'=>(int)$job['id_actor']));
                $r = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
                if ($r && ($current = json_decode($r['object_json'], true))) { $payload['object'] = $current; $job['payload'] = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); }
            }
        }
        $actor = federation_actor_by_id((int) $job['id_actor'], ($payload['type'] ?? '') === 'Delete');
        // Fail closed if a scheduled Create/Update is no longer public.
        if (!$actor || !is_array($payload) || !federation_delivery_content_public((int) $job['id_actor'], $payload) || !federation_delivery_recipient_active($job, $payload, $actor)) {
            $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_delivery SET status = {string:failed}, attempts = {int:attempts}, last_error = {string:error} WHERE id_delivery = {int:id}',
                array('failed' => 'failed', 'attempts' => $attempt, 'error' => federation_message('federation_error_delivery_unavailable', 'Local actor, public object or active recipient no longer available'), 'id' => $id));
            $handled++;
            continue;
        }
        $headers = federation_signature_headers($actor, $job['inbox'], $job['payload']);
        $status = 0; $error = federation_message('federation_error_actor_no_longer_available', 'Actor no longer available');
        if ($headers) list($status, $unused, $error) = federation_http($job['inbox'], 'POST', $job['payload'], $headers, 262144, $budget ? max(1, min(5, (int)($budget - (microtime(true)-$started)))) : 15);
        if ($status >= 200 && $status < 300) {
            $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_delivery SET status = {string:done}, attempts = {int:attempts}, last_error = {string:empty}, payload = {string:empty}, next_try = {int:now} WHERE id_delivery = {int:id}',
                array('done' => 'done', 'attempts' => $attempt, 'empty' => '', 'now'=>time(), 'id' => $id));
        } else {
            $retry = $attempt < 6 && ($status === 0 || $status === 408 || $status === 429 || $status >= 500);
            $state = $retry ? 'queued' : 'failed';
            $delay = min(86400, (int) pow(2, min($attempt, 10)) * 60);
            $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_delivery SET status = {string:state}, attempts = {int:attempts}, next_try = {int:next}, last_error = {string:error} WHERE id_delivery = {int:id}',
                array('state' => $state, 'attempts' => $attempt, 'next' => time() + $delay, 'error' => federation_truncate_text('HTTP ' . $status . ': ' . $error, 255), 'id' => $id));
            federation_event('delivery_failed', 'Delivery ' . $id . ': HTTP ' . $status . ' (' . $state . ')');
        }
        $handled++;
    }
    return $handled;
}
/**
 * Bring what is published into line with the forum: withdraw topics that are no longer public, put back ones
 * that are again, and send edits that were missed. The worker checks who can see every topic on each run, five
 * hundred at a time. Text is only compared for recent edits, and for everything once a day or when the censored
 * words change, because edits are normally sent as they're saved.
 */
function federation_reconcile($topics = array())
{
    global $smcFunc, $modSettings;
    federation_public_boards(true);
    $outbound = !empty($modSettings['federation_outbound']);
    $members = !empty($modSettings['federation_allow_members']) && !empty($modSettings['federation_member_outbound']);
    $mark = '';
    if (!$topics) {
        $mark = gmdate('Ymd') . '-' . md5(FEDERATION_VERSION . '|' . ($modSettings['censor_vulgar'] ?? '') . '|' . ($modSettings['censor_proper'] ?? '') . '|' . ($modSettings['censorWholeWord'] ?? '') . '|' . ($modSettings['censorIgnoreCase'] ?? ''));
        if (($modSettings['federation_checked'] ?? '') === $mark) $mark = '';
    }
    $everything = $topics || $mark !== '';
    // Include previously withdrawn objects. Only restore the original opted-in identity.
    $qmax=$smcFunc['db_query']('', 'SELECT MAX(id_object) AS max_id FROM {db_prefix}federation_objects', array());
    $maxrow=$smcFunc['db_fetch_assoc']($qmax); $smcFunc['db_free_result']($qmax);
    $args = array('after'=>0, 'max'=>(int)($maxrow['max_id'] ?? 0), 'limit'=>500);
    if ($topics) $args['ids'] = $topics;
    do {
        $q=$smcFunc['db_query']('', 'SELECT o.id_object, o.id_message, o.id_topic, o.id_actor, o.visible, t.id_board, t.id_first_msg, t.approved AS topic_approved, m.approved AS message_approved, m.modified_time, a.actor_type, a.id_local, a.enabled AS actor_enabled
            FROM {db_prefix}federation_objects AS o LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = o.id_topic) LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = o.id_message) LEFT JOIN {db_prefix}federation_actors AS a ON (a.id_actor = o.id_actor)
            WHERE o.id_object > {int:after} AND o.id_object <= {int:max}' . ($topics?' AND o.id_topic IN ({array_int:ids})':'') . ' ORDER BY o.id_object LIMIT {int:limit}', $args);
        $rows=array(); while($r=$smcFunc['db_fetch_assoc']($q)) $rows[]=$r; $smcFunc['db_free_result']($q);
        $compare = array();
        foreach ($rows as $r) {
            $args['after'] = (int)$r['id_object'];
            $public = !empty($r['message_approved']) && (int)$r['id_first_msg'] === (int)$r['id_message'] && federation_row_is_public($r);
            if (!$public) {
                if (!empty($r['visible'])) federation_delete_message((int)$r['id_message'], (int)$r['id_actor']);
            } elseif ($outbound && empty($r['visible'])) {
                if ($members || $r['actor_type'] === 'board') federation_publish_topic((int)$r['id_board'], (int)$r['id_topic'], (int)$r['id_message'], (int)$r['id_actor']);
            } elseif ($outbound && ($everything || (int)$r['modified_time'] > time() - 3600)) $compare[] = (int)$r['id_object'];
        }
        foreach (array_chunk($compare, 100) as $ids) {
            $q=$smcFunc['db_query']('', 'SELECT o.id_message, o.object_json, m.subject, m.body FROM {db_prefix}federation_objects AS o JOIN {db_prefix}messages AS m ON (m.id_msg = o.id_message) WHERE o.id_object IN ({array_int:ids})', array('ids'=>$ids));
            $changed = array();
            while ($r=$smcFunc['db_fetch_assoc']($q)) {
                $object = json_decode($r['object_json'], true);
                if (is_array($object) && (($object['content'] ?? '') !== federation_content($r['subject'], $r['body']) || ($object['name'] ?? '') !== federation_decode($r['subject']) || empty($object['published']))) $changed[(int)$r['id_message']] = true;
            }
            $smcFunc['db_free_result']($q);
            foreach ($changed as $id => $unused) federation_update_message($id);
        }
    } while (PHP_SAPI === 'cli' && count($rows) === $args['limit']);
    if ($mark !== '') updateSettings(array('federation_checked' => $mark));
}
function federation_prune()
{
    global $smcFunc;
    $now=time();
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}federation_inbox WHERE received < {int:cutoff} AND status = {string:pending}',array('cutoff'=>$now-7*86400,'pending'=>'pending'));
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}federation_inbox WHERE received < {int:cutoff} AND status IN ({array_string:states})',array('cutoff'=>$now-30*86400,'states'=>array('handled','approved','rejected')));
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}federation_delivery WHERE next_try < {int:cutoff} AND status IN ({array_string:states})',array('cutoff'=>$now-30*86400,'states'=>array('done','failed')));
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}federation_log WHERE logged < {int:cutoff}',array('cutoff'=>$now-30*86400));
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}federation_rate WHERE window_start < {int:cutoff}',array('cutoff'=>$now-86400));
}
