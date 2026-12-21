<?php
/** Federation 1.1.0: publishing, editing and withdrawing topics, and follows. Copyright (c) 2026 BoredSkull. ISC licence. */
if (!defined('SMF')) die('No direct access');
require_once(__DIR__ . '/Federation-Lib.php');

function federation_net()
{
    global $sourcedir;
    require_once($sourcedir . '/Federation-Net.php');
}
function federation_event($kind, $details)
{
    global $smcFunc;
    $smcFunc['db_insert']('insert', '{db_prefix}federation_log',
        array('logged' => 'int', 'event_type' => 'string-32', 'details' => 'string-255'),
        array(time(), substr($kind, 0, 32), federation_truncate_text(strip_tags((string) $details), 255)), array('id_log'));
}
/** Queue one activity for one or more inboxes. */
function federation_enqueue($actor, $inboxes, $payload)
{
    global $smcFunc;
    federation_net();
    $inboxes = array_filter((array) $inboxes, 'federation_safe_target');
    if (!$inboxes || !is_array($payload)) return false;
    // ASCII only: SMF stores emoji as HTML codes, and the text would no longer match the published post.
    $serialized = json_encode($payload, JSON_UNESCAPED_SLASHES);
    if (!$serialized || strlen($serialized) > 262144) return false;
    $rows = array();
    foreach ($inboxes as $inbox) $rows[] = array((int) $actor['id_actor'], $inbox, $serialized, 0, time(), 'queued', '');
    foreach (array_chunk($rows, max(1, min(200, (int) (524288 / strlen($serialized))))) as $chunk)
        $smcFunc['db_insert']('insert', '{db_prefix}federation_delivery',
            array('id_actor' => 'int', 'inbox' => 'string-2048', 'payload' => 'string', 'attempts' => 'int', 'next_try' => 'int', 'status' => 'string-16', 'last_error' => 'string-255'),
            $chunk, array('id_delivery'));
    return true;
}
function federation_public_fanout($actor, $activity)
{
    $followers = federation_url('followers', ';kind=' . $actor['actor_type'] . ';id=' . (int)$actor['id_local']);
    $public = 'https://www.w3.org/ns/activitystreams#Public';
    $type = $activity['type'] ?? '';
    if (!in_array($type, array('Create','Update','Delete'), true) || !in_array($public, (array)($activity['to'] ?? array()), true) || !in_array($followers, (array)($activity['cc'] ?? array()), true)) return false;
    return $type === 'Delete' || (in_array($public, (array)($activity['object']['to'] ?? array()), true) && in_array($followers, (array)($activity['object']['cc'] ?? array()), true));
}
function federation_follower_destinations($rows, $shared_allowed)
{
    $destinations = array();
    foreach ($rows as $row) {
        $personal = $row['inbox'];
        if (!federation_safe_target($personal)) continue;
        $shared = $shared_allowed ? federation_shared_inbox($row['remote_actor'], $personal, $row['shared_inbox'] ?? '') : '';
        $destinations[$shared ?: $personal] = true;
    }
    return array_keys($destinations);
}
function federation_queue_followers($actor, $activity)
{
    global $smcFunc;
    federation_net();
    $q = $smcFunc['db_query']('', 'SELECT remote_actor, inbox, shared_inbox FROM {db_prefix}federation_followers WHERE id_actor = {int:id} AND status = {string:active}',
        array('id' => (int) $actor['id_actor'], 'active' => 'active'));
    $rows = array(); while ($row = $smcFunc['db_fetch_assoc']($q)) $rows[] = $row;
    $smcFunc['db_free_result']($q);
    if ($rows) federation_enqueue($actor, federation_follower_destinations($rows, federation_public_fanout($actor, $activity)), $activity);
}
function federation_publish_topic($board, $topic, $message, $only_actor = 0)
{
    global $smcFunc, $modSettings, $user_info;
    if (empty($modSettings['federation_enabled']) || empty($modSettings['federation_outbound']) || !federation_guest_public_board($board) || !federation_topic_is_public($topic)) return false;
    $q = $smcFunc['db_query']('', '
        SELECT m.id_msg, m.id_member, m.subject, m.body, m.poster_time, m.approved, t.id_board, t.approved AS topic_approved
        FROM {db_prefix}messages AS m JOIN {db_prefix}topics AS t ON (m.id_topic = t.id_topic)
        WHERE m.id_msg = {int:msg} AND m.id_topic = {int:topic} AND t.id_board = {int:board} AND t.id_first_msg = m.id_msg LIMIT 1',
        array('msg' => $message, 'topic' => $topic, 'board' => $board));
    $post = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    if (!$post || empty($post['approved']) || empty($post['topic_approved'])) return false;
    $actors = array();
    $board_actor = federation_actor_row('board', $board);
    if ($board_actor) $actors[] = $board_actor;
    if (!empty($modSettings['federation_allow_members']) && !empty($modSettings['federation_member_outbound']) && !empty($post['id_member'])) {
        $member_actor = federation_actor_row('member', (int) $post['id_member']);
        if ($member_actor) $actors[] = $member_actor;
    }
    if (!$actors) return false;
    $html = federation_content($post['subject'], $post['body']);
    foreach ($actors as $actor) {
        if ($only_actor && (int)$actor['id_actor'] !== (int)$only_actor) continue;
        // Serialize publication for this actor. Never reuse an object ID after Delete.
        if (!$smcFunc['db_transaction']('begin')) continue;
        $lock = $smcFunc['db_query']('', 'SELECT id_actor FROM {db_prefix}federation_actors WHERE id_actor = {int:id} AND enabled = 1 FOR UPDATE', array('id'=>(int)$actor['id_actor']));
        $locked = $smcFunc['db_fetch_assoc']($lock); $smcFunc['db_free_result']($lock);
        federation_public_boards(true);
        if (!$locked || !federation_topic_is_public($topic, (int)$actor['id_actor'])) { $smcFunc['db_transaction']('rollback'); continue; }
        $q = $smcFunc['db_query']('', 'SELECT id_object, visible FROM {db_prefix}federation_objects WHERE id_actor = {int:id} AND id_message = {int:msg} LIMIT 1',
            array('id' => (int) $actor['id_actor'], 'msg' => $message));
        $existing = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
        if ($existing && !empty($existing['visible'])) { $smcFunc['db_transaction']('commit'); continue; }
        if ($existing) {
            // Old object URL stays unavailable; pending Deletes still refer to the old URL.
            $smcFunc['db_query']('', 'DELETE FROM {db_prefix}federation_objects WHERE id_object = {int:id} AND visible = 0', array('id'=>(int)$existing['id_object']));
            if ((int)$smcFunc['db_affected_rows']() !== 1) { $smcFunc['db_transaction']('rollback'); continue; }
        }
        $actorurl = federation_actor_url($actor['actor_type'], (int) $actor['id_local']);
        $smcFunc['db_insert']('insert', '{db_prefix}federation_objects',
            array('id_actor' => 'int', 'id_topic' => 'int', 'id_message' => 'int', 'visible' => 'int', 'object_json' => 'string', 'activity_json' => 'string'),
            array((int) $actor['id_actor'], $topic, $message, 0, '{}', '{}'), array('id_object'));
        $objectid = (int) $smcFunc['db_insert_id']('{db_prefix}federation_objects', 'id_object');
        if ($objectid < 1 || ($existing && $objectid === (int)$existing['id_object'])) { $smcFunc['db_transaction']('rollback'); continue; }
        $objecturl = federation_url('object', ';id=' . $objectid);
        $object = array('@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $objecturl, 'type' => 'Note',
            'attributedTo' => $actorurl, 'content' => $html, 'name' => federation_decode($post['subject']), 'published'=>gmdate('c', (int)$post['poster_time']),
            'url' => federation_site() . '/index.php?topic=' . $topic . '.0', 'to' => array('https://www.w3.org/ns/activitystreams#Public'), 'cc' => array(federation_url('followers', ';kind=' . $actor['actor_type'] . ';id=' . (int)$actor['id_local'])));
        $activity = array('@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $objecturl . '#create',
            'type' => 'Create', 'actor' => $actorurl, 'object' => $object, 'to' => array('https://www.w3.org/ns/activitystreams#Public'), 'cc' => array(federation_url('followers', ';kind=' . $actor['actor_type'] . ';id=' . (int)$actor['id_local'])));
        $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_objects SET object_json = {string:object}, activity_json = {string:activity}, visible = {int:visible} WHERE id_object = {int:id}',
            array('object' => json_encode($object), 'activity' => json_encode($activity), 'visible' => 1, 'id' => $objectid));
        if (!$smcFunc['db_transaction']('commit')) continue;
        federation_queue_followers($actor, $activity);
        federation_event('outbound_create', 'Published public topic ' . $topic);
    }
    return true;
}
/** Broadcast edited public content only if it has already been federated. */
function federation_update_message($message)
{
    global $smcFunc;
    $q = $smcFunc['db_query']('', 'SELECT id_object, id_actor, id_topic, object_json FROM {db_prefix}federation_objects WHERE id_message = {int:msg} AND visible = {int:yes}',
        array('msg' => (int)$message, 'yes' => 1));
    $items = array(); while($r=$smcFunc['db_fetch_assoc']($q)) $items[]=$r;
    $smcFunc['db_free_result']($q);
    if (!$items) return;
    $q = $smcFunc['db_query']('', 'SELECT body, subject, approved, poster_time FROM {db_prefix}messages WHERE id_msg = {int:msg}',array('msg'=>(int)$message));
    $post = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    foreach ($items as $entry) {
        $actor = federation_actor_by_id((int)$entry['id_actor']);
        if (!$actor || !$post || empty($post['approved']) || !federation_topic_is_public((int) $entry['id_topic'], (int)$entry['id_actor'])) continue;
        $obj = json_decode($entry['object_json'],true);
        if (!is_array($obj)) continue;
        $new_content = federation_content($post['subject'], $post['body']);
        $new_name = federation_decode($post['subject']);
        if (($obj['content'] ?? '') === $new_content && ($obj['name'] ?? '') === $new_name && !empty($obj['published'])) continue;
        $obj['content'] = $new_content;
        $obj['name'] = $new_name;
        $obj['updated'] = gmdate('c');
        $obj['cc'] = array(federation_url('followers', ';kind=' . $actor['actor_type'] . ';id=' . (int)$actor['id_local']));
        if (empty($obj['published'])) $obj['published'] = gmdate('c',(int)$post['poster_time']);
        $actorurl = federation_actor_url($actor['actor_type'],(int)$actor['id_local']);
        $activity = array('@context'=>'https://www.w3.org/ns/activitystreams',
            'id'=>$obj['id'].'#update-'.bin2hex(random_bytes(12)), 'type'=>'Update',
            'actor'=>$actorurl,'object'=>$obj, 'to'=>array('https://www.w3.org/ns/activitystreams#Public'), 'cc'=>array(federation_url('followers', ';kind=' . $actor['actor_type'] . ';id=' . (int)$actor['id_local'])));
        $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_objects SET object_json = {string:object}, activity_json = {string:activity} WHERE id_object = {int:id}',
            array('object'=>json_encode($obj),'activity'=>json_encode(array_replace($activity,array('type'=>'Create','id'=>$obj['id'].'#create'))),'id'=>(int)$entry['id_object']));
        federation_queue_followers($actor,$activity);
    }
}
/** Mark local objects as invisible and send signed Delete to existing followers. */
function federation_delete_message($message, $only_actor = 0)
{
    global $smcFunc;
    $q=$smcFunc['db_query']('', 'SELECT id_object, id_actor, object_json FROM {db_prefix}federation_objects WHERE id_message = {int:msg} AND visible = {int:yes}' . ($only_actor ? ' AND id_actor = {int:actor}' : ''),
        array('msg'=>(int)$message,'yes'=>1,'actor'=>(int)$only_actor));
    $items=array(); while($r=$smcFunc['db_fetch_assoc']($q)) $items[]=$r;
    $smcFunc['db_free_result']($q);
    foreach($items as $item) {
        $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_objects SET visible = {int:off} WHERE id_object = {int:id} AND visible = 1',
            array('off'=>0,'id'=>(int)$item['id_object']));
        if ((int)$smcFunc['db_affected_rows']() !== 1) continue;
        $actor=federation_actor_by_id((int)$item['id_actor'], true);
        $obj=json_decode($item['object_json'],true);
        if (!$actor || !is_array($obj) || !isset($obj['id'])) continue;
        $actorurl=federation_actor_url($actor['actor_type'],(int)$actor['id_local']);
        $activity=array('@context'=>'https://www.w3.org/ns/activitystreams', 'id'=>$obj['id'].'#delete-'.bin2hex(random_bytes(12)),
            'type'=>'Delete','actor'=>$actorurl,'object'=>array('id'=>$obj['id'],'type'=>'Tombstone'),
            'to'=>array('https://www.w3.org/ns/activitystreams#Public'), 'cc'=>array(federation_url('followers', ';kind=' . $actor['actor_type'] . ';id=' . (int)$actor['id_local'])));
        federation_queue_followers($actor,$activity);
    }
}
function federation_withdraw_topics($topics)
{
    global $smcFunc;
    $topics=array_filter(array_map('intval',$topics)); if (!$topics) return;
    $q=$smcFunc['db_query']('', 'SELECT DISTINCT id_message FROM {db_prefix}federation_objects WHERE id_topic IN ({array_int:ids}) AND visible = 1',array('ids'=>$topics));
    $ids=array(); while($r=$smcFunc['db_fetch_assoc']($q)) $ids[]=(int)$r['id_message']; $smcFunc['db_free_result']($q);
    foreach($ids as $id) federation_delete_message($id);
}
/** Check topics that have just moved. */
function federation_reconcile_topics($topics = array())
{
    require_once(__DIR__ . '/Federation-Queue.php');
    federation_reconcile($topics);
}
/** Send due deliveries. Kept here for anything that loads this file alone. */
function federation_process_queue($limit = 10, $budget = 0)
{
    require_once(__DIR__ . '/Federation-Queue.php');
    return federation_run_queue($limit, $budget);
}
function federation_follow_activity($local, $remote, $undo = false)
{
    $self = federation_actor_url($local['actor_type'], (int) $local['id_local']);
    $id = $self . '#follow-' . hash('sha256', $self . '|' . $remote);
    $follow = array('@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $id, 'type' => 'Follow', 'actor' => $self, 'object' => $remote);
    return $undo ? array('@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $self . '#undo-' . bin2hex(random_bytes(12)), 'type' => 'Undo', 'actor' => $self, 'object' => $follow) : $follow;
}
function federation_follow_remote($local, $target)
{
    global $smcFunc;
    federation_net();
    $target = federation_resolve_handle($target);
    $remote = $target ? federation_remote_actor($target, $local) : false;
    if (!$remote) throw new RuntimeException(federation_message('federation_error_remote_actor_not_discoverable_or_blocked', 'Remote actor not discoverable or blocked'));
    $smcFunc['db_insert']('replace', '{db_prefix}federation_following',
        array('id_actor' => 'int', 'remote_hash' => 'string-64', 'remote_actor' => 'string', 'inbox' => 'string', 'status' => 'string-16'),
        array((int) $local['id_actor'], hash('sha256', $target), $target, $remote['inbox'], 'requested'), array('id_actor', 'remote_hash'));
    federation_enqueue($local, $remote['inbox'], federation_follow_activity($local, $target));
    federation_event('follow_requested', 'Outbound follow requested');
}
function federation_unfollow_remote($local, $target)
{
    global $smcFunc;
    $q = $smcFunc['db_query']('', 'SELECT inbox FROM {db_prefix}federation_following WHERE id_actor = {int:id} AND remote_actor = {string:actor}',
        array('id' => (int) $local['id_actor'], 'actor' => $target));
    $row = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    if (!$row) return;
    federation_enqueue($local, $row['inbox'], federation_follow_activity($local, $target, true));
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}federation_following WHERE id_actor = {int:id} AND remote_actor = {string:actor}', array('id' => (int) $local['id_actor'], 'actor' => $target));
}
