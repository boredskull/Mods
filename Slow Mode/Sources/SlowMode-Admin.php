<?php
/**
 * Slow Mode 1.1.0 - the settings page, a topic's own rule, and daily tidying.
 * BoredSkull, ISC License.
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/SlowMode.php');

function BSM_admin_areas(&$areas)
{
    global $txt;
    BSM_lang();
    $areas['config']['areas']['modsettings']['subsections']['bsm'] = array($txt['bsm'], 'admin_forum');
}

function BSM_admin(&$subActions)
{
    global $context, $txt;
    BSM_lang();
    $subActions['bsm'] = 'BSM_admin_page';
    $context[$context['admin_menu_name']]['tab_data']['tabs']['bsm'] = array('label' => $txt['bsm'], 'description' => $txt['bsm_desc']);
}

function BSM_admin_page()
{
    global $context, $smcFunc, $scripturl, $modSettings, $txt;
    isAllowedTo('admin_forum');
    BSM_lang();
    $rules = array();
    $r = $smcFunc['db_query']('', 'SELECT scope_id, minutes FROM {db_prefix}bsm_rules WHERE scope={string:scope}', array('scope' => 'board'));
    while ($row = $smcFunc['db_fetch_assoc']($r)) $rules[(int) $row['scope_id']] = (int) $row['minutes'];
    $smcFunc['db_free_result']($r);
    if (isset($_POST['bsm_save'])) {
        checkSession('post');
        updateSettings(array('bsm_enabled' => !empty($_POST['enabled']) ? 1 : 0, 'bsm_exempt_mod' => !empty($_POST['exempt_mod']) ? 1 : 0));
        $changes = array();
        foreach (isset($_POST['minutes']) && is_array($_POST['minutes']) ? $_POST['minutes'] : array() as $id => $minute) {
            $id = (int) $id;
            $minute = is_scalar($minute) ? max(0, min(1440, (int) $minute)) : 0;
            if ($id > 0 && $minute !== ($rules[$id] ?? 0)) $changes[$id] = array($rules[$id] ?? 0, $minute);
        }
        BSM_save_rules('board', $changes);
        redirectexit('action=admin;area=modsettings;sa=bsm');
    }
    $boards = array();
    $r = $smcFunc['db_query']('', 'SELECT id_board, name FROM {db_prefix}boards WHERE redirect = {string:blank} ORDER BY board_order', array('blank' => ''));
    while ($row = $smcFunc['db_fetch_assoc']($r)) $boards[(int) $row['id_board']] = $row['name'];
    $smcFunc['db_free_result']($r);
    $context['bsm_history'] = array();
    $r = $smcFunc['db_query']('', 'SELECT scope, scope_id, old_minutes, new_minutes, id_member, changed_at FROM {db_prefix}bsm_history ORDER BY id DESC LIMIT 30', array());
    while ($row = $smcFunc['db_fetch_assoc']($r)) $context['bsm_history'][] = $row;
    $smcFunc['db_free_result']($r);
    $context['bsm_boards'] = $boards;
    $context['bsm_rules'] = $rules;
    $context['bsm_enabled'] = !empty($modSettings['bsm_enabled']);
    $context['bsm_exempt_mod'] = !empty($modSettings['bsm_exempt_mod']);
    $context['post_url'] = $scripturl . '?action=admin;area=modsettings;sa=bsm';
    $context['page_title'] = $txt['bsm'];
    loadTemplate('SlowMode');
    $context['sub_template'] = 'bsm_admin';
}

/** A topic's own rule. SMF has already checked that the topic exists and loaded its board. */
function BSM_manage()
{
    global $context, $topic, $board, $scripturl, $user_info, $txt, $sourcedir;
    BSM_lang();
    if (empty($topic) || empty($board) || $user_info['is_guest'] || !allowedTo('moderate_board')) fatal_lang_error('cannot_admin_forum', false);
    require_once($sourcedir . '/SlowMode-Post.php');
    $id = (int) $topic;
    $current = BSM_rule('topic', $id);
    if (isset($_POST['bsm_save'])) {
        checkSession('post');
        $minutes = isset($_POST['minutes']) && is_scalar($_POST['minutes']) ? max(0, min(1440, (int) $_POST['minutes'])) : 0;
        if ($minutes !== $current) BSM_save_rules('topic', array($id => array($current, $minutes)));
        redirectexit('topic=' . $id . '.0');
    }
    $context['bsm_minutes'] = $current;
    $context['bsm_board_minutes'] = BSM_board_minutes((int) $board);
    $context['bsm_topic'] = $id;
    $context['page_title'] = $txt['bsm_topic_title'];
    $context['bsm_post_url'] = $scripturl . '?action=bsm;topic=' . $id . '.0';
    loadTemplate('SlowMode');
    $context['sub_template'] = 'bsm_topic';
}

/** Save rules that changed, with a note of each in the history. $changes is id => array(old, new). */
function BSM_save_rules($scope, $changes)
{
    global $smcFunc, $user_info;
    if (!$changes) return;
    $now = time();
    $history = $rows = $gone = array();
    foreach ($changes as $id => $change) {
        $history[] = array($scope, $id, $change[0], $change[1], (int) $user_info['id'], $now);
        if ($change[1]) $rows[] = array($scope, $id, $change[1], (int) $user_info['id'], $now);
        else $gone[] = $id;
    }
    $smcFunc['db_insert']('insert', '{db_prefix}bsm_history',
        array('scope' => 'string-8', 'scope_id' => 'int', 'old_minutes' => 'int', 'new_minutes' => 'int', 'id_member' => 'int', 'changed_at' => 'int'), $history, array('id'));
    if ($rows)
        $smcFunc['db_insert']('replace', '{db_prefix}bsm_rules',
            array('scope' => 'string-8', 'scope_id' => 'int', 'minutes' => 'int', 'updated_by' => 'int', 'updated_at' => 'int'), $rows, array('scope', 'scope_id'));
    if ($gone)
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsm_rules WHERE scope={string:scope} AND scope_id IN ({array_int:ids})', array('scope' => $scope, 'ids' => $gone));
    BSM_sync();
}

/** Keep the board rules, and whether any topic has one, with SMF's settings. */
function BSM_sync()
{
    global $smcFunc, $modSettings;
    $boards = array();
    $topics = 0;
    $r = $smcFunc['db_query']('', 'SELECT scope, scope_id, minutes FROM {db_prefix}bsm_rules WHERE scope = {string:board} AND minutes > {int:zero}', array('board' => 'board', 'zero' => 0));
    while ($row = $smcFunc['db_fetch_assoc']($r)) $boards[(int) $row['scope_id']] = (int) $row['minutes'];
    $smcFunc['db_free_result']($r);
    $r = $smcFunc['db_query']('', 'SELECT COUNT(*) AS total FROM {db_prefix}bsm_rules WHERE scope = {string:topic} AND minutes > {int:zero}', array('topic' => 'topic', 'zero' => 0));
    $row = $smcFunc['db_fetch_assoc']($r);
    $smcFunc['db_free_result']($r);
    ksort($boards);
    $new = array('bsm_boards' => $boards ? json_encode($boards) : '{}', 'bsm_topics' => $row['total'] > 0 ? (string) $row['total'] : 'no');
    foreach ($new as $name => $value)
        if (isset($modSettings[$name]) && $modSettings[$name] === $value) unset($new[$name]);
    if ($new) updateSettings($new);
}

/** Delete orphaned rules and expired posting slots. */
function BSM_prune()
{
    global $smcFunc;
    foreach (array('bsm_rules', 'bsm_slots') as $table)
        foreach (array('topic' => array('topics', 'id_topic'), 'board' => array('boards', 'id_board')) as $scope => $target)
            $smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $table . ' WHERE scope={string:scope} AND scope_id NOT IN (SELECT ' . $target[1] . ' FROM {db_prefix}' . $target[0] . ')', array('scope' => $scope));
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsm_slots WHERE next_allowed<{int:old} AND pending_until<{int:now} AND touched_at<{int:old}', array('old' => time() - 172800, 'now' => time()));
    BSM_sync();
}

function BSM_daily_cleanup()
{
    BSM_prune();
}
