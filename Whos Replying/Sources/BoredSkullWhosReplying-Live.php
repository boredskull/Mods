<?php
/** Who's Replying: answers live checks and heartbeats. ISC licence. */
if (!defined('SMF')) die('No direct access...');

function BSWR_state_valid($state) { return in_array($state, array('viewing','replying'), true); }
function BSWR_int_param($value) { if (is_int($value)) return max(0, $value); return is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value) ? (int)$value : 0; }
function BSWR_id_list($value) {
    if (!is_string($value) || $value === '') return array();
    $ids = array();
    foreach (explode(',', $value) as $id) if (preg_match('/^[1-9][0-9]{0,9}$/D', $id)) $ids[] = (int)$id;
    return array_slice(array_values(array_unique($ids)), 0, 100);
}
/**
 * The topic, if this person can see it. One small row that also says whether anything is new,
 * so a check on a quiet topic needs nothing else from the messages table to know that.
 */
function BSWR_topic_row($topic) {
    global $smcFunc, $user_info;
    if ($topic < 1) return false;
    // SMF's own rule for which boards this person can see.
    $visible = !empty($user_info['query_see_topic_board']) ? $user_info['query_see_topic_board'] : '0=1';
    $req = $smcFunc['db_query']('', '
        SELECT t.id_board, t.id_last_msg, t.unapproved_posts, t.locked
        FROM {db_prefix}topics AS t
        WHERE t.id_topic = {int:topic} AND (' . $visible . ')
            AND (t.approved = {int:yes} OR (t.id_member_started = {int:viewer} AND t.id_member_started != {int:guest}))',
        array('topic'=>$topic, 'yes'=>1, 'viewer'=>(int)$user_info['id'], 'guest'=>0));
    $row = $smcFunc['db_fetch_assoc']($req);
    $smcFunc['db_free_result']($req);
    return $row && !BSWR_board_off($row['id_board']) ? $row : false;
}
/**
 * How the posts on a page look: a signature for each (likes, edits, approval, reactions), the ones
 * that are gone, and the ones waiting for approval. "h" sums it all up: while it stays the same
 * there is nothing to send.
 */
function BSWR_post_state($topic, $ids) {
    global $smcFunc, $user_info, $modSettings;
    if (empty($ids)) return array('h'=>'');
    sort($ids);
    $counts = !empty($modSettings['bswr_live_counts']);
    $sigs = $waiting = array();
    $req = $smcFunc['db_query']('', '
        SELECT id_msg, approved, id_member, likes, modified_time
        FROM {db_prefix}messages
        WHERE id_msg IN ({array_int:ids}) AND id_topic = {int:topic}',
        array('ids'=>$ids, 'topic'=>$topic));
    while ($row = $smcFunc['db_fetch_row']($req)) {
        $id = (int)$row[0];
        $sigs[$id] = (int)$row[1] . ($counts ? '.' . (int)$row[3] . '.' . (int)$row[4] : '');
        if (empty($row[1]) && ((int)$row[2] !== (int)$user_info['id'] || empty($row[2]))) $waiting[] = $id;
    }
    $smcFunc['db_free_result']($req);
    // Enhanced Reactions keeps its own table. Its hook says whether it's installed.
    if ($counts && $sigs && strpos($modSettings['integrate_prepare_display_context'] ?? '', 'bsr_prepare_post') !== false) {
        $req = $smcFunc['db_query']('', '
            SELECT content_id, COUNT(*), MAX(changed_at) FROM {db_prefix}bs_reaction_items
            WHERE content_type = {string:msg} AND content_id IN ({array_int:ids})
            GROUP BY content_id',
            array('msg'=>'msg', 'ids'=>array_keys($sigs), 'db_error_skip'=>true));
        if ($req) {
            while ($row = $smcFunc['db_fetch_row']($req)) $sigs[(int)$row[0]] .= '.' . (int)$row[1] . '.' . (int)$row[2];
            $smcFunc['db_free_result']($req);
        }
    }
    // Other mods can add to a signature, to have a post redrawn when something of theirs changes on it.
    if ($counts && $sigs) call_integration_hook('integrate_bswr_signatures', array(&$sigs, $topic));
    ksort($sigs); sort($waiting);
    $out = array('sigs'=>(object)array_map('strval', $sigs), 'gone'=>array_values(array_diff($ids, array_keys($sigs))), 'waiting'=>$waiting);
    $out['h'] = substr(md5(json_encode($out)), 0, 10);
    return $out;
}
/** What has changed since the page last asked. $posts is false when only new replies are wanted. */
function BSWR_live_state($row, $topic, $ask, $posts = true) {
    global $smcFunc, $user_info;
    if (!$row) return array('closed'=>1);
    $viewer = BSWR_is_member() ? (int)$user_info['id'] : 0;
    $out = array('locked'=>empty($row['locked']) ? 0 : 1);
    if ((int)$row['id_last_msg'] > $ask['last'] || ($viewer && !empty($row['unapproved_posts']))) {
        $ignored = $ask['skip'] && !empty($user_info['ignoreusers']) ? array_map('intval', $user_info['ignoreusers']) : array();
        $req = $smcFunc['db_query']('', '
            SELECT COUNT(*), MIN(id_msg), MAX(id_msg) FROM {db_prefix}messages
            WHERE id_topic = {int:topic} AND id_msg > {int:last}
                AND ' . ($viewer ? '(approved = {int:yes} OR id_member = {int:viewer})' : 'approved = {int:yes}') . ($ignored ? '
                AND id_member NOT IN ({array_int:ignored})' : ''),
            array('topic'=>$topic, 'last'=>$ask['last'], 'yes'=>1, 'viewer'=>$viewer, 'ignored'=>$ignored));
        list($count, $first, $latest) = $smcFunc['db_fetch_row']($req);
        $smcFunc['db_free_result']($req);
        if ($count > 0) $out += array('count'=>(int)$count, 'first'=>(int)$first, 'latest'=>(int)$latest);
    }
    if ($posts && $ask['ids']) {
        $state = BSWR_post_state($topic, $ask['ids']);
        if ($state['h'] !== $ask['h']) $out += $state;
    }
    return $out;
}
function BSWR_asked($from) {
    return array('last'=>BSWR_int_param($from['last'] ?? ''), 'ids'=>BSWR_id_list($from['ids'] ?? ''),
        'h'=>isset($from['h']) && is_string($from['h']) ? $from['h'] : '', 'skip'=>!empty($from['skip']));
}
/** SMF only counts page loads as being online. Somebody reading along shouldn't drop off the list. */
function BSWR_still_here() {
    global $smcFunc;
    if (empty($_POST['here']) || !BSWR_is_member() || max((int)($_SESSION['bswr_here'] ?? 0), (int)($_SESSION['log_time'] ?? 0)) > time() - 240) return;
    $_SESSION['bswr_here'] = time();
    $smcFunc['db_query']('', 'UPDATE {db_prefix}log_online SET log_time = {int:now} WHERE session = {string:session}', array('now'=>time(), 'session'=>session_id()));
}

function BSWR_endpoint() {
    global $user_info, $user_settings, $modSettings, $smcFunc, $context;
    if (isset($_GET['sa']) && $_GET['sa'] === 'stream') BSWR_stream();
    if (!BSWR_is_enabled() || $_SERVER['REQUEST_METHOD'] !== 'POST') BSWR_json(array('ok'=>false), 403);
    $member = BSWR_is_member();
    $state = isset($_POST['state']) && is_string($_POST['state']) ? $_POST['state'] : 'none';
    // Checking for news only reads. Everything else needs the session check.
    // A page left open can outlive its session, so it gets the new token and can carry on.
    if (($state !== 'none' || isset($_POST['always'])) && checkSession('post', '', false) !== '')
        BSWR_json(array('ok'=>false, 'csrf'=>array($_SESSION['session_var'], $_SESSION['session_value'])), 403);
    // Remember "always share" as a member option (options saved for theme 1 count for every theme).
    if (isset($_POST['always'])) {
        if (!$member || empty($modSettings['bswr_allow_always'])) BSWR_json(array('ok'=>false), 403);
        $value = $_POST['always'] === '1' ? '1' : '0';
        $smcFunc['db_insert']('replace', '{db_prefix}themes', array('id_member'=>'int','id_theme'=>'int','variable'=>'string-255','value'=>'string-65534'), array((int)$user_info['id'],1,'bswr_always',$value), array('id_member','id_theme','variable'));
        cache_put_data('theme_settings-1:' . (int)$user_info['id'], null, 60);
        if (!empty($user_info['theme'])) cache_put_data('theme_settings-' . (int)$user_info['theme'] . ':' . (int)$user_info['id'], null, 60);
        BSWR_json(array('ok'=>true, 'always'=>(int)$value), 200);
    }
    $live = !empty($_POST['live']) && BSWR_live_allowed();
    $presence = $state !== 'none';
    if ($presence ? !$member || !BSWR_presence_on() || (!in_array($state, array('off','read'), true) && !BSWR_state_valid($state)) : !$live) BSWR_json(array('ok'=>false), 403);
    $topic = BSWR_int_param($_POST['t'] ?? '');
    $row = BSWR_topic_row($topic);
    BSWR_still_here();
    $out = array('ok'=>true);
    if ($live) $out['live'] = BSWR_live_state($row, $topic, BSWR_asked($_POST));
    if (!$presence) BSWR_json($out, 200);

    $id = (int)$user_info['id'];
    // Members who hide their online status are never listed.
    $sharing = $row && BSWR_state_valid($state) && !empty($user_settings['show_online']);
    $out['sharing'] = $sharing;
    if (!$row || ($state !== 'read' && !$sharing)) {
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bswr_presence WHERE id_topic = {int:topic} AND id_member = {int:member}', array('topic'=>$topic, 'member'=>$id));
        BSWR_json($out, 200);
    }
    $now = time();
    if ($sharing) $smcFunc['db_insert']('replace', '{db_prefix}bswr_presence', array('id_topic'=>'int','id_member'=>'int','state'=>'string','updated_at'=>'int'), array($topic,$id,$state,$now), array('id_topic','id_member'));
    BSWR_json($out + BSWR_people($topic, $id, $now), 200);
}
/** Who else is here, as far as this member is allowed to know. */
function BSWR_people($topic, $id, $now) {
    global $smcFunc, $modSettings, $user_info;
    $ttl = min(180, max(60, (int)($modSettings['bswr_ttl_seconds'] ?? 75)));
    $max = min(20, max(1, (int)($modSettings['bswr_max_users'] ?? 8)));
    $viewers = !empty($modSettings['bswr_show_viewers']);
    $ours = array_map('intval', (array)($user_info['ignoreusers'] ?? array()));
    $req = $smcFunc['db_query']('', '
        SELECT p.id_member, p.state, m.real_name, m.pm_ignore_list
        FROM {db_prefix}bswr_presence AS p
            INNER JOIN {db_prefix}members AS m ON (m.id_member = p.id_member)
        WHERE p.id_topic = {int:topic} AND p.updated_at >= {int:since} AND p.id_member != {int:me}' . ($viewers ? '' : ' AND p.state = {string:replying}') . '
            AND m.is_activated = {int:yes} AND m.show_online = {int:yes}
        ORDER BY p.updated_at DESC
        LIMIT {int:limit}',
        array('topic'=>$topic, 'since'=>$now-$ttl, 'me'=>$id, 'replying'=>'replying', 'yes'=>1, 'limit'=>100));
    $lists = array('viewing'=>array(), 'replying'=>array());
    $totals = array('viewing'=>0, 'replying'=>0); $ids = array();
    while ($row = $smcFunc['db_fetch_assoc']($req)) {
        if (!BSWR_state_valid($row['state']) || in_array((int)$row['id_member'], $ours, true)
            || in_array($id, array_map('intval', explode(',', (string)$row['pm_ignore_list'])), true)) continue;
        $totals[$row['state']]++;
        if (count($lists[$row['state']]) >= $max) continue;
        // Names are kept as HTML. The page adds them as text, so emoji and & need to be themselves again.
        $name = html_entity_decode($row['real_name'], ENT_QUOTES, 'UTF-8');
        $lists[$row['state']][] = $name; $ids[$name] = (int)$row['id_member'];
    }
    $smcFunc['db_free_result']($req);
    $lists['ok'] = true;
    try { call_integration_hook('integrate_bswr_response', array(&$lists, $topic, $id)); } catch (\Throwable $e) { log_error('Who\'s Replying: response extension failed.', 'general'); }
    $out = array('members'=>array(), 'more'=>array());
    foreach (array('viewing','replying') as $kind) {
        $names = isset($lists[$kind]) && is_array($lists[$kind]) && ($viewers || $kind === 'replying') ? $lists[$kind] : array();
        $names = array_slice(array_values(array_filter($names, function ($name) { return is_string($name) && $name !== '' && strlen($name) <= 500; })), 0, $max);
        $out['members'][$kind] = array();
        // Only names found here get a profile link, not ones another mod added.
        foreach ($names as $name) $out['members'][$kind][] = array('name'=>$name, 'id'=>!empty($modSettings['bswr_profile_links']) ? ($ids[$name] ?? 0) : 0);
        $out['more'][$kind] = max(0, $totals[$kind] - count($names));
    }
    return $out;
}
/**
 * Optional Server-Sent Events: holds a connection open for a short while and sends news as it
 * happens. New replies are looked for every 3 seconds, changes to posts every 9.
 */
function BSWR_stream() {
    global $modSettings;
    // 204 tells the browser not to try again.
    if (!BSWR_live_allowed() || empty($modSettings['bswr_sse']) || $_SERVER['REQUEST_METHOD'] !== 'GET') { http_response_code(204); exit; }
    if (checkSession('get', '', false) !== '') { http_response_code(403); exit; }
    $topic = BSWR_int_param($_GET['t'] ?? '');
    $ask = BSWR_asked($_GET);
    // Free the session so the member's other requests aren't held up while this stays open.
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    @ini_set('zlib.output_compression', '0');
    while (ob_get_level() > 0) @ob_end_clean();
    header('Content-Type: text/event-stream; charset=UTF-8');
    header('Cache-Control: no-cache, no-store, private');
    header('X-Accel-Buffering: no');
    header('X-Robots-Tag: noindex, nofollow');
    $seconds = min(55, max(10, (int)($modSettings['bswr_sse_seconds'] ?? 25)));
    @set_time_limit($seconds + 15);
    ignore_user_abort(false);
    echo "retry: 3000\n\n";
    $end = time() + $seconds;
    $previous = null;
    for ($turn = 0; time() < $end; $turn++) {
        // Asking for the topic each time also means losing access to it ends the stream.
        $state = BSWR_live_state(BSWR_topic_row($topic), $topic, $ask, $turn % 3 === 0);
        // Remember what has been sent, so it's only sent once.
        if (isset($state['h'])) $ask['h'] = $state['h'];
        $json = json_encode($state, JSON_HEX_TAG|JSON_HEX_AMP);
        if ($json !== $previous) { echo "event: live\ndata: ", $json, "\n\n"; $previous = $json; }
        else echo ": idle\n\n";
        @flush();
        if (isset($state['closed']) || connection_aborted()) break;
        sleep(3);
    }
    exit;
}
function BSWR_json($data, $status) {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    $json = json_encode($data, JSON_HEX_TAG|JSON_HEX_AMP|(defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0));
    echo $json === false ? '{"ok":false}' : $json;
    exit;
}
