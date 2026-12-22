<?php
/** Tickets Pro: data, permissions, saving and notifications. ISC licence. */
if (!defined('SMF')) die('No direct access');

/* Kinds of post, in bst_posts.is_note. */
const BST_PUBLIC = 0;
const BST_NOTE = 1;   // Staff only.
const BST_EVENT = 2;  // Staff only. A change made to the ticket, stored as JSON.

const BST_MAX_BODY = 12000;

function bst_run($sql, $args) {
    global $smcFunc;
    $smcFunc['db_query']('', $sql, $args);
    return $smcFunc['db_affected_rows']();
}
/** Escapes stored plain text. MySQL forums keep emoji as &#number;, which has to survive. */
function bst_e($s) {
    return preg_replace('~&amp;(#[0-9]{4,7};)~', '&$1', htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}
/** Text as the database will hold it: MySQL forums turn emoji into codes. Needed to compare or measure it. */
function bst_stored($s) {
    global $smcFunc;
    return isset($smcFunc['fix_utf8mb4']) ? $smcFunc['fix_utf8mb4']($s) : $s;
}
/** The same text for places that take no HTML, such as emails. */
function bst_plain($s) {
    return preg_replace_callback('~&#[0-9]{4,7};~', function ($m) { return html_entity_decode($m[0], ENT_QUOTES, 'UTF-8'); }, (string)$s);
}

/* ------------------------------------------------------------ Departments */

function bst_departments($fresh = false) {
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    $cache = array();
    foreach (bst_rows('SELECT * FROM {db_prefix}bst_departments ORDER BY name, id') as $d) $cache[(int)$d['id']] = $d;
    return $cache;
}
function bst_ids($text) {
    return $text === null || $text === '' ? array() : array_map('intval', explode(',', (string)$text));
}
function bst_groups($d) { return array_values(array_filter(bst_ids($d['staff_groups']))); }
function bst_staff($d) { return in_array((int)$d['id'], bst_my_departments(), true); }
/** Members can open tickets in a department unless it is limited to certain groups. Staff always can. */
function bst_can_open($d) {
    global $user_info;
    $groups = bst_ids($d['open_groups'] ?? '');
    return !$groups || bst_staff($d) || (bool)array_intersect($user_info['groups'], $groups);
}
/** Writes the department => staff groups setting that bst_my_departments() reads. */
function bst_save_staff_map() {
    $map = array();
    foreach (bst_departments(true) as $id => $d) $map[$id] = bst_groups($d);
    updateSettings(array('bst_staff_map'=>json_encode((object)$map)));
    return $map;
}
function bst_lines($text) { return array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/u', (string)$text)), 'strlen'))); }
function bst_choices($d, $current = '') {
    $options = bst_lines($d['categories']);
    if ($current !== '' && !in_array($current, $options, true)) $options[] = $current;
    return $options;
}
/** Saved replies: blocks separated by a line containing only ---; the first line of each block is its title. */
function bst_canned($d) {
    $out = array();
    foreach (preg_split('/^\s*---\s*$/mu', (string)($d['canned'] ?? '')) as $block) {
        $lines = preg_split('/\R/u', trim($block), 2);
        if (count($lines) === 2 && trim($lines[0]) !== '' && trim($lines[1]) !== '') $out[] = array('title'=>trim($lines[0]), 'text'=>trim($lines[1]));
    }
    return array_slice($out, 0, 30);
}

/* ---------------------------------------------------------------- Members */

function bst_names($ids) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) return array();
    return array_column(bst_rows('SELECT id_member, real_name FROM {db_prefix}members WHERE id_member IN ({array_int:ids})', array('ids'=>$ids)), 'real_name', 'id_member');
}
/**
 * Active members who can staff a department: its groups, or administrators when it has none.
 * Finding them means reading every member, so the list is kept with the department for ten minutes.
 * Assigning a ticket always checks the member again.
 */
function bst_staff_members($d, $fresh = false) {
    $groups = bst_groups($d) ?: array(1);
    $kept = $fresh ? null : json_decode((string)($d['staff_list'] ?? ''), true);
    if (is_array($kept) && $kept['groups'] === $groups && $kept['time'] > time() - 600) return $kept['members'];
    $or = array('id_group IN ({array_int:groups})');
    $args = array('groups'=>$groups, 'active'=>1, 'limit'=>200);
    foreach ($groups as $i => $g) { $or[] = 'FIND_IN_SET({int:g' . $i . '}, additional_groups) != 0'; $args['g' . $i] = $g; }
    $rows = bst_rows('SELECT id_member, real_name FROM {db_prefix}members WHERE is_activated={int:active} AND (' . implode(' OR ', $or) . ') ORDER BY real_name LIMIT {int:limit}', $args);
    bst_run('UPDATE {db_prefix}bst_departments SET staff_list={string:list} WHERE id={int:id}', array('list'=>json_encode(array('time'=>time(), 'groups'=>$groups, 'members'=>$rows)), 'id'=>(int)$d['id']));
    return $rows;
}
/** Can this member be given a ticket in this department? */
function bst_eligible($id, $d) {
    $m = bst_rows('SELECT id_group, id_post_group, additional_groups FROM {db_prefix}members WHERE id_member={int:id} AND is_activated={int:active}', array('id'=>(int)$id,'active'=>1));
    if (!$m) return false;
    $groups = array_merge(array((int)$m[0]['id_group'], (int)$m[0]['id_post_group']), bst_ids($m[0]['additional_groups']));
    return in_array(1, $groups, true) || (bool)array_intersect(bst_groups($d), $groups);
}
/** Deleted members can't keep tickets assigned to them. Their own tickets stay for the staff. */
function bst_forget_members($users) {
    $users = array_filter(array_map('intval', (array)$users));
    if ($users) bst_run('UPDATE {db_prefix}bst_tickets SET assignee=0 WHERE assignee IN ({array_int:users})', array('users'=>$users));
}

/* --------------------------------------------------------------- Messages */

/** Turns what somebody typed into what is stored: escaped and tidied, as SMF does for posts. */
function bst_prepare($raw) {
    global $smcFunc, $sourcedir;
    require_once $sourcedir . '/Subs-Post.php';
    $body = $smcFunc['htmlspecialchars']($raw, ENT_QUOTES);
    preparsecode($body);
    return $body;
}
/** Is there anything to read in a prepared message? */
function bst_has_text($body) {
    global $smcFunc;
    return $smcFunc['htmltrim'](strip_tags(parse_bbc($body, false), '<img><video><audio><iframe>')) !== '';
}
function bst_render($body, $cache = '') {
    censorText($body);
    return parse_bbc($body, true, $cache);
}
/**
 * Messages from before 1.2.0 were stored exactly as typed. Each is converted the first time it is
 * read, as its author rather than as whoever is reading.
 */
function bst_convert_post($p) {
    global $user_info;
    $keep = $user_info;
    $user_info['name'] = $p['real_name'] ?? '';
    $user_info['permissions'] = array();
    $user_info['is_admin'] = false;
    $body = bst_prepare(bst_plain($p['body']));
    $user_info = $keep;
    bst_run('UPDATE {db_prefix}bst_posts SET body={string:body}, is_ready=1 WHERE id={int:id} AND is_ready=0', array('body'=>$body, 'id'=>(int)$p['id']));
    return $body;
}
function bst_message($ticket, $body, $kind, $author) {
    global $smcFunc;
    $smcFunc['db_insert']('insert','{db_prefix}bst_posts',array('ticket'=>'int','author'=>'int','posted'=>'int','is_note'=>'int','is_ready'=>'int','body'=>'string'),
        array((int)$ticket, (int)$author, time(), (int)$kind, 1, $body), array('id'));
}

/* ---------------------------------------------------------------- Tickets */

function bst_load($id) {
    $rows = bst_rows('SELECT * FROM {db_prefix}bst_tickets WHERE id={int:id}', array('id'=>(int)$id));
    return $rows ? $rows[0] : null;
}
/** The newest message a member can see, or that staff can see. Events don't count. */
function bst_last_post($ticket, $staff) {
    $rows = bst_rows('SELECT id, author, body FROM {db_prefix}bst_posts WHERE ticket={int:id} AND is_note<={int:kind} ORDER BY id DESC LIMIT 1', array('id'=>(int)$ticket, 'kind'=>$staff ? BST_NOTE : BST_PUBLIC));
    return $rows ? $rows[0] : array('id'=>0, 'author'=>0, 'body'=>'');
}
/**
 * Saves changes to a ticket, with an optional message, and records what changed for the staff.
 * Returns false if somebody else changed the ticket first: load it again and retry.
 *
 * $set can hold category, priority, status, assignee and department.
 * $post is null, or array('body'=>prepared text, 'kind'=>BST_PUBLIC or BST_NOTE).
 */
function bst_apply($t, $set, $post = null, $author = null, $silent = false) {
    global $smcFunc, $user_info;
    $author = $author === null ? (int)$user_info['id'] : (int)$author;
    $now = time();
    $new = array_merge(array_intersect_key($t, array('category'=>1,'priority'=>1,'status'=>1,'assignee'=>1,'department'=>1)), $set);
    $public = $post && $post['kind'] === BST_PUBLIC;
    $by_owner = $author === (int)$t['owner'];
    $closing = $new['status'] === 'closed' && $t['status'] !== 'closed';

    $sql = 'revision=revision+1, updated={int:now}, category={string:category}, priority={string:priority}, status={string:status}, assignee={int:assignee}, department={int:department}';
    if ($closing) $sql .= ', closed_at={int:now}';
    elseif ($new['status'] !== 'closed') $sql .= ', closed_at=0';
    if ($public && !$by_owner && $author) $sql .= ', first_reply=CASE WHEN first_reply=0 THEN {int:now} ELSE first_reply END';
    if (!$by_owner && ($public || $closing)) $sql .= ', unread=1';

    $smcFunc['db_transaction']('begin');
    $n = bst_run('UPDATE {db_prefix}bst_tickets SET ' . $sql . ' WHERE id={int:id} AND revision={int:r}', $new + array('now'=>$now, 'id'=>(int)$t['id'], 'r'=>(int)$t['revision']));
    if (!$n) { $smcFunc['db_transaction']('rollback'); return false; }
    if ($post) bst_message($t['id'], $post['body'], $post['kind'], $author);
    $events = array();
    foreach (array('department','category','priority','assignee') as $key)
        if ((string)$new[$key] !== (string)$t[$key]) $events[] = array($key, $t[$key], $new[$key]);
    // Every reply moves the status along, so only closing and reopening are worth a line.
    if ($closing || ($t['status'] === 'closed' && $new['status'] !== 'closed')) $events[] = array('status', $t['status'], $new['status']);
    if ($events) bst_message($t['id'], json_encode($events), BST_EVENT, $author);
    $smcFunc['db_transaction']('commit');

    // Notifications come after the commit, so they can never undo a saved reply.
    if (!$silent) {
        $now_t = array_merge($t, $new);
        $d = bst_departments()[(int)$new['department']] ?? null;
        if (!$by_owner && $public) bst_notify_owner($now_t, 'reply');
        elseif (!$by_owner && $closing) bst_notify_owner($now_t, 'closed');
        $moved = (int)$new['department'] !== (int)$t['department'];
        $assigned = (int)$new['assignee'] !== (int)$t['assignee'] ? (int)$new['assignee'] : 0;
        if ($assigned && $assigned !== $author) bst_notify_staff($now_t, $d, 'assigned', $assigned);
        elseif ($moved && !$assigned) bst_notify_staff($now_t, $d, 'moved');
        if ($by_owner && $public && !$closing) bst_notify_staff($now_t, $d, 'memberreply');
    }
    unset($_SESSION['bst_badge']);
    return true;
}
/** Applies the same change to a ticket, trying again if somebody else saves at the same moment. */
function bst_change($id, $callback) {
    for ($try = 0; $try < 3; $try++) {
        $t = bst_load($id);
        if (!$t) return false;
        $set = $callback($t);
        if (!$set) return false;
        if (bst_apply($t, $set)) return true;
    }
    return false;
}
/** Closes tickets left waiting for the member. */
function bst_autoclose($days) {
    global $txt;
    if ($days < 1) return;
    bst_lang();
    $due = bst_rows('SELECT * FROM {db_prefix}bst_tickets WHERE status={string:member} AND updated < {int:cutoff} ORDER BY id LIMIT 200', array('member'=>'member','cutoff'=>time() - $days * 86400));
    foreach ($due as $t) bst_apply($t, array('status'=>'closed'), array('body'=>bst_prepare(sprintf($days == 1 ? $txt['bst_autoclosed_one'] : $txt['bst_autoclosed'], $days)), 'kind'=>BST_PUBLIC), 0);
}
function bst_delete_ticket($id) {
    global $smcFunc;
    $id = (int)$id;
    $members = array_column(bst_rows('SELECT DISTINCT id_member FROM {db_prefix}user_alerts WHERE content_type={string:type} AND content_id={int:id}', array('type'=>'bst','id'=>$id)), 'id_member');
    $smcFunc['db_transaction']('begin');
    bst_run('DELETE FROM {db_prefix}user_alerts WHERE content_type={string:type} AND content_id={int:id}', array('type'=>'bst','id'=>$id));
    bst_run('DELETE FROM {db_prefix}bst_posts WHERE ticket={int:id}', array('id'=>$id));
    bst_run('DELETE FROM {db_prefix}bst_tickets WHERE id={int:id}', array('id'=>$id));
    $smcFunc['db_transaction']('commit');
    foreach ($members as $m) bst_recount_alerts($m);
    unset($_SESSION['bst_badge']);
}

/* --------------------------------------------------------- Notifications */

function bst_recount_alerts($member) {
    $c = bst_rows('SELECT COUNT(*) AS n FROM {db_prefix}user_alerts WHERE id_member={int:me} AND is_read=0', array('me'=>(int)$member));
    updateMemberData((int)$member, array('alerts'=>(int)$c[0]['n']));
}
function bst_notify_owner($t, $action) {
    bst_deliver(array((int)$t['owner']), 'bst_staff_reply', $action, $t);
}
/** A member's reply goes to the person assigned. If nobody is, or they left the staff, everyone gets it. */
function bst_notify_staff($t, $d, $action, $only = 0) {
    if (!$d) return;
    if ($only) $ids = array($only);
    elseif ($action === 'memberreply' && (int)$t['assignee'] && bst_eligible($t['assignee'], $d)) $ids = array((int)$t['assignee']);
    else $ids = array_column(bst_staff_members($d, true), 'id_member');
    bst_deliver($ids, 'bst_staff_activity', $action, $t);
}
/** Alerts and emails for the given members, following each one's own preference. */
function bst_deliver($ids, $pref, $action, $t) {
    global $sourcedir, $user_info, $smcFunc, $scripturl, $language, $txt;
    $ids = array_values(array_diff(array_unique(array_filter(array_map('intval', $ids))), array((int)$user_info['id'])));
    if (!$ids) return;
    $members = bst_rows('SELECT id_member, email_address, lngfile FROM {db_prefix}members WHERE id_member IN ({array_int:ids}) AND is_activated={int:active}', array('ids'=>$ids, 'active'=>1));
    if (!$members) return;
    require_once $sourcedir.'/Subs-Notify.php';
    $prefs = getNotifyPrefs(array_map('intval', array_column($members, 'id_member')), $pref, true);
    $alerted = $rows = $mails = array();
    foreach ($members as $m) {
        $id = (int)$m['id_member'];
        $value = isset($prefs[$id][$pref]) ? (int)$prefs[$id][$pref] : 1;
        if ($value & 1) { $rows[] = array(time(), $id, (int)$user_info['id'], (string)$user_info['name'], 'bst', (int)$t['id'], $action, 0, '{}'); $alerted[] = $id; }
        if (($value & 2) && !empty($m['email_address'])) $mails[$m['lngfile'] ?: $language][] = $m['email_address'];
    }
    if ($rows) {
        $smcFunc['db_insert']('insert','{db_prefix}user_alerts',
            array('alert_time'=>'int','id_member'=>'int','id_member_started'=>'int','member_name'=>'string','content_type'=>'string','content_id'=>'int','content_action'=>'string','is_read'=>'int','extra'=>'string'),
            $rows, array('id_alert'));
        updateMemberData($alerted, array('alerts'=>'+'));
    }
    if (!$mails) return;
    require_once $sourcedir.'/Subs-Post.php';
    $current = !empty($user_info['language']) ? $user_info['language'] : $language;
    $url = $scripturl.'?action=tickets;sa=view;id='.(int)$t['id'].';latest#latest';
    foreach ($mails as $lang => $addresses) {
        if ($lang !== $current) loadLanguage('SMFTickets', $lang, false, true);
        // SMF unescapes the subject itself.
        sendmail($addresses, sprintf($txt['bst_mail_subject_' . $action], (int)$t['id'], bst_e(bst_plain($t['subject']))),
            sprintf($txt['bst_mail_body'], (int)$t['id'], bst_plain($t['subject']), $url), null, 'bst' . (int)$t['id'], false, 3);
        if ($lang !== $current) loadLanguage('SMFTickets', $current, false, true);
    }
}
