<?php
/**
 * Slow Mode 1.1.0 - working out how long is left, and holding a place while a post is saved.
 * BoredSkull, ISC License.
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/SlowMode.php');

/** The rules for a board and a topic, in minutes. */
function BSM_rules($board, $topic)
{
    return array('board' => BSM_board_minutes($board), 'topic' => $topic > 0 && BSM_has_topics() ? BSM_rule('topic', $topic) : 0);
}

function BSM_rule($scope, $id)
{
    global $smcFunc;
    if ($id <= 0) return 0;
    $r = $smcFunc['db_query']('', 'SELECT minutes FROM {db_prefix}bsm_rules WHERE scope={string:scope} AND scope_id={int:id} LIMIT 1', array('scope' => $scope, 'id' => $id));
    $row = $smcFunc['db_fetch_assoc']($r);
    $smcFunc['db_free_result']($r);
    return $row ? max(0, (int) $row['minutes']) : 0;
}

/** Extensions can set $exempt = true; only loaded integrations participate. */
function BSM_exempt($board, $topic)
{
    global $user_info, $modSettings, $board_info;
    static $known = array();
    if ($user_info['is_admin']) return true;
    if (isset($known[$board . '.' . $topic])) return $known[$board . '.' . $topic];
    // SMF already knows the permissions for the board this page is about.
    $here = isset($board_info['id']) && (int) $board_info['id'] === (int) $board;
    $exempt = !empty($modSettings['bsm_exempt_mod']) && (allowedTo('moderate_forum') || ($here ? allowedTo('moderate_board') : allowedTo('moderate_board', $board)));
    if (!$exempt) call_integration_hook('integrate_bsm_exemption', array(&$exempt, (int) $user_info['id'], (int) $board, (int) $topic));
    return $known[$board . '.' . $topic] = ($exempt === true);
}

/** Anonymous subjects are represented by a keyed hash of IP, never a raw IP. */
function BSM_subject()
{
    global $user_info, $modSettings;
    if (!$user_info['is_guest']) return 'm:' . (int) $user_info['id'];
    if (empty($modSettings['bsm_guest_secret'])) return '';
    return 'g:' . hash_hmac('sha256', (string) $user_info['ip'], $modSettings['bsm_guest_secret']);
}

/** Determine remaining time from both rules, including claims in progress. */
function BSM_remaining($board, $topic, $rules = null)
{
    global $smcFunc, $user_info, $modSettings;
    if (empty($modSettings['bsm_enabled'])) return 0;
    $rules = array_filter($rules === null ? BSM_rules($board, $topic) : $rules);
    if (!$rules || BSM_exempt($board, $topic)) return 0;
    $subject = BSM_subject();
    if ($subject === '') return 0;
    $now = time();
    $wait = 0;
    $where = array();
    if (isset($rules['board'])) $where[] = '(scope = {string:board_scope} AND scope_id = {int:board})';
    if (isset($rules['topic'])) $where[] = '(scope = {string:topic_scope} AND scope_id = {int:topic})';
    $r = $smcFunc['db_query']('', 'SELECT scope, next_allowed, pending_until, touched_at FROM {db_prefix}bsm_slots WHERE subject_key = {string:subject} AND (' . implode(' OR ', $where) . ')',
        array('subject' => $subject, 'board_scope' => 'board', 'topic_scope' => 'topic', 'board' => (int) $board, 'topic' => (int) $topic));
    while ($row = $smcFunc['db_fetch_assoc']($r))
        $wait = max($wait, (int) $row['next_allowed'] > 0 ? (int) $row['touched_at'] + $rules[$row['scope']] * 60 - $now : 0, (int) $row['pending_until'] - $now);
    $smcFunc['db_free_result']($r);
    // Members' earlier posts count too, for a rule that was only just turned on. Their newest post is enough.
    if (!$user_info['is_guest']) {
        foreach ($rules as $scope => $minutes) {
            // This can't add anything to what's already left to wait.
            if ($wait >= $minutes * 60) continue;
            $r = $smcFunc['db_query']('', 'SELECT poster_time FROM {db_prefix}messages WHERE id_member = {int:member} AND ' . ($scope === 'topic' ? 'id_topic = {int:id}' : 'id_board = {int:id}') . ' ORDER BY id_msg DESC LIMIT 1',
                array('member' => (int) $user_info['id'], 'id' => (int) ($scope === 'topic' ? $topic : $board)));
            $row = $smcFunc['db_fetch_assoc']($r);
            $smcFunc['db_free_result']($r);
            if ($row) $wait = max($wait, (int) $row['poster_time'] + $minutes * 60 - $now);
        }
    }
    return max(0, $wait);
}

/** Reserve a short in-flight slot. The full cooldown starts only after Post2 succeeds. */
function BSM_post2_pre(&$post_errors)
{
    global $topic, $board, $smcFunc, $modSettings;
    // SMF saves nothing new for an edit or a preview, and turns a saved draft into a preview.
    if (empty($modSettings['bsm_enabled']) || empty($board) || !empty($post_errors) || isset($_REQUEST['msg']) || isset($_REQUEST['preview'])) return;
    $id_board = (int) $board;
    $id_topic = (int) $topic;
    $active = array_filter(BSM_rules($id_board, $id_topic));
    if (!$active || BSM_exempt($id_board, $id_topic)) return;
    $subject = BSM_subject();
    if ($subject === '') return;
    $wait = BSM_remaining($id_board, $id_topic, $active);
    if ($wait) { BSM_lang(); $post_errors[] = array('bsm_cooldown', array((int) ceil($wait / 60))); return; }
    $now = time();
    $token = bin2hex(random_bytes(16));
    $smcFunc['db_transaction']('begin');
    foreach ($active as $scope => $minutes) {
        $id = $scope === 'board' ? $id_board : $id_topic;
        $smcFunc['db_insert']('ignore', '{db_prefix}bsm_slots',
            array('subject_key' => 'string-80', 'scope' => 'string-8', 'scope_id' => 'int', 'next_allowed' => 'int', 'pending_until' => 'int', 'claim_token' => 'string-32', 'touched_at' => 'int'),
            array($subject, $scope, $id, 0, 0, '', $now), array('subject_key', 'scope', 'scope_id'));
        $smcFunc['db_query']('', 'UPDATE {db_prefix}bsm_slots SET pending_until={int:lease}, claim_token={string:token} WHERE subject_key={string:subject} AND scope={string:scope} AND scope_id={int:id} AND (next_allowed=0 OR touched_at<={int:cutoff}) AND pending_until<={int:now}',
            array('lease' => $now + 90, 'token' => $token, 'now' => $now, 'cutoff' => $now - $minutes * 60, 'subject' => $subject, 'scope' => $scope, 'id' => $id));
        if (!$smcFunc['db_affected_rows']()) {
            $smcFunc['db_transaction']('rollback');
            BSM_lang(); $post_errors[] = array('bsm_cooldown', array(1));
            return;
        }
    }
    $smcFunc['db_transaction']('commit');
    $GLOBALS['bsm_claim'] = array('subject' => $subject, 'token' => $token, 'rules' => $active, 'board' => $id_board, 'topic' => $id_topic);
}

/** Post2_end only runs after SMF has written the post successfully. */
function BSM_post2_end()
{
    global $smcFunc;
    if (empty($GLOBALS['bsm_claim'])) return;
    $claim = $GLOBALS['bsm_claim'];
    $now = time();
    foreach ($claim['rules'] as $scope => $minutes) {
        $id = $scope === 'board' ? $claim['board'] : $claim['topic'];
        $smcFunc['db_query']('', 'UPDATE {db_prefix}bsm_slots SET next_allowed={int:next}, pending_until={int:zero}, claim_token={string:empty}, touched_at={int:now} WHERE subject_key={string:subject} AND scope={string:scope} AND scope_id={int:id} AND claim_token={string:token}',
            array('next' => $now + $minutes * 60, 'zero' => 0, 'empty' => '', 'now' => $now, 'subject' => $claim['subject'], 'scope' => $scope, 'id' => $id, 'token' => $claim['token']));
    }
    unset($GLOBALS['bsm_claim']);
}

/** Only release on an explicit validation failure before publication. */
function BSM_errors(&$post_errors, &$minor_errors, $message, $subject)
{
    global $smcFunc;
    if (empty($post_errors)) return;
    BSM_lang();
    if (empty($GLOBALS['bsm_claim'])) return;
    $claim = $GLOBALS['bsm_claim'];
    $smcFunc['db_query']('', 'UPDATE {db_prefix}bsm_slots SET pending_until={int:zero}, claim_token={string:empty} WHERE subject_key={string:subject} AND claim_token={string:token}', array('zero' => 0, 'empty' => '', 'subject' => $claim['subject'], 'token' => $claim['token']));
    unset($GLOBALS['bsm_claim']);
}
