<?php
/**
 * BoredSkull Topic Lifecycle Manager for SMF 2.1.x
 * Copyright (c) 2026 BoredSkull. ISC License.
 */
if (!defined('SMF')) {
    die('No direct access');
}

/* ------------------------------------------------------------------
 * Admin menu: one "Topic Lifecycle" entry with Dashboard + Settings tabs
 * ------------------------------------------------------------------ */

function BSAL_admin_areas(&$admin_areas)
{
    global $txt;
    loadLanguage('BoredSkullAutoLock');
    $admin_areas['config']['areas']['topiclifecycle'] = array(
        'label' => $txt['bsal_title'],
        'file' => 'BoredSkullAutoLock.php',
        'function' => 'BSAL_admin_main',
        'icon' => 'maintain',
        'permission' => array('admin_forum'),
        'subsections' => array(
            'dashboard' => array($txt['bsal_tab_dashboard']),
            'settings' => array($txt['bsal_tab_settings']),
        ),
    );
}

/**
 * Legacy 1.1.0 hook (integrate_modify_modifications). The installer removes it, but if it
 * is still registered this keeps old Modification Settings links working by redirecting
 * them to the new Topic Lifecycle area instead of logging errors.
 */
function BSAL_admin_tab(&$subActions)
{
    $subActions['bsal'] = 'BSAL_legacy_redirect';
    $subActions['bsal_dashboard'] = 'BSAL_legacy_redirect';
}

function BSAL_legacy_redirect()
{
    $sa = isset($_REQUEST['sa']) && $_REQUEST['sa'] === 'bsal' ? 'settings' : 'dashboard';
    redirectexit('action=admin;area=topiclifecycle;sa=' . $sa);
}

function BSAL_credits()
{
    global $context, $txt;
    loadLanguage('BoredSkullAutoLock');
    $context['credits_modifications'][] = sprintf($txt['bsal_credits'], '1.3.0');
}

function BSAL_admin_main()
{
    global $context, $txt;
    isAllowedTo('admin_forum');
    loadLanguage('BoredSkullAutoLock');
    loadTemplate('BoredSkullAutoLock');

    $subActions = array('dashboard' => 'BSAL_dashboard', 'settings' => 'BSAL_admin_settings');
    $sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) && isset($subActions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'dashboard';
    $context['sub_action'] = $sa;

    $context[$context['admin_menu_name']]['tab_data'] = array(
        'title' => $txt['bsal_title'],
        'description' => $txt['bsal_admin_desc'],
        'tabs' => array(
            'dashboard' => array('description' => $txt['bsal_dashboard_desc']),
            'settings' => array('description' => $txt['bsal_settings_desc']),
        ),
    );

    if (!empty($_SESSION['bsal_notice'])) {
        $context['bsal_notice'] = $_SESSION['bsal_notice'];
        unset($_SESSION['bsal_notice']);
    }

    call_user_func($subActions[$sa]);
}

/* ------------------------------------------------------------------
 * Helpers
 * ------------------------------------------------------------------ */

/** Parse board:days[:archive] rules. Days 0 = use the default. Invalid input fails closed. */
function BSAL_rules($raw)
{
    $rules = array();
    foreach (explode(',', (string) $raw) as $part) {
        if (trim($part) === '') continue;
        if (!preg_match('/^([1-9][0-9]{0,8}):([0-9]{1,5})(?::([1-9][0-9]{0,8}))?$/D', trim($part), $m) || (int) $m[2] > 36500 || isset($rules[(int) $m[1]])) return false;
        $rules[(int) $m[1]] = array((int) $m[2], isset($m[3]) ? (int) $m[3] : 0);
    }
    return $rules;
}

function BSAL_ids($value)
{
    return array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $value)), function ($id) { return $id > 0; })));
}

function BSAL_rows($sql, $params = array())
{
    global $smcFunc;
    $q = $smcFunc['db_query']('', $sql, $params);
    $rows = array();
    if ($q) {
        while ($row = $smcFunc['db_fetch_assoc']($q)) $rows[] = $row;
        $smcFunc['db_free_result']($q);
    }
    return $rows;
}

/** All boards in forum order, keyed by ID. */
function BSAL_boards($refresh = false)
{
    static $boards = null;
    if ($boards === null || $refresh) {
        $boards = array();
        foreach (BSAL_rows('SELECT b.id_board, b.name, b.child_level, b.member_groups, b.deny_member_groups, b.redirect, c.id_cat, c.name AS cat_name
            FROM {db_prefix}boards AS b
            LEFT JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
            ORDER BY c.cat_order, b.board_order') as $b) {
            $boards[(int) $b['id_board']] = $b;
        }
    }
    return $boards;
}

/** Membergroups that can be exempted (excludes the special moderator group). */
function BSAL_groups()
{
    $groups = array();
    foreach (BSAL_rows('SELECT id_group, group_name, min_posts FROM {db_prefix}membergroups WHERE id_group != {int:mod} ORDER BY min_posts, id_group', array('mod' => 3)) as $g) {
        $groups[(int) $g['id_group']] = $g;
    }
    return $groups;
}

function BSAL_group_set($list)
{
    $ids = array_map('intval', array_filter(explode(',', (string) $list), 'strlen'));
    sort($ids);
    return implode(',', array_unique($ids));
}

function BSAL_recycle_board()
{
    global $modSettings;
    return (int) ($modSettings['recycle_board'] ?? 0);
}

/** Returns a language key describing why $archive can't be used for $source, or '' if fine. */
function BSAL_archive_problem($source, $archive, $included)
{
    $boards = BSAL_boards();
    if (!isset($boards[$archive])) return 'bsal_err_archive_missing';
    if ($archive === $source) return 'bsal_err_archive_self';
    if (in_array($archive, $included, true)) return 'bsal_err_archive_monitored';
    if ($archive === BSAL_recycle_board()) return 'bsal_err_archive_recycle';
    if (!empty($boards[$archive]['redirect'])) return 'bsal_err_archive_redirect';
    if (!isset($boards[$source])
        || BSAL_group_set($boards[$archive]['member_groups']) !== BSAL_group_set($boards[$source]['member_groups'])
        || BSAL_group_set($boards[$archive]['deny_member_groups']) !== BSAL_group_set($boards[$source]['deny_member_groups'])) {
        return 'bsal_err_archive_access';
    }
    return '';
}

/** Returns why a monitored board is skipped, or ''. */
function BSAL_board_problem($board)
{
    $boards = BSAL_boards();
    if (!isset($boards[$board])) return 'bsal_issue_board_gone';
    if (!empty($boards[$board]['redirect'])) return 'bsal_issue_board_redirect';
    if ($board === BSAL_recycle_board()) return 'bsal_issue_board_recycle';
    return '';
}

/** Lock (and archive) candidates plus "warn" rows inside the warning window. Read-only. */
function BSAL_candidates($now, $limit = 500)
{
    global $modSettings;
    $rules = BSAL_rules($modSettings['bsal_board_rules'] ?? '');
    if ($rules === false) return array();
    $included = BSAL_ids($modSettings['bsal_included_boards'] ?? '');
    $exclude = BSAL_ids($modSettings['bsal_exempt_topics'] ?? '');
    $groups = BSAL_ids($modSettings['bsal_exempt_groups'] ?? '');
    $default = max(1, min(36500, (int) ($modSettings['bsal_days'] ?? 30)));
    $out = array();
    foreach ($included as $board) {
        if (BSAL_board_problem($board) !== '') continue;
        list($days, $archive) = $rules[$board] ?? array(0, 0);
        if ($days < 1) $days = $default;
        if ($days > 36500) continue;
        // Archive only to a non-monitored board with identical access rules.
        if ($archive && BSAL_archive_problem($board, $archive, $included) !== '') continue;
        $cutoff = $now - $days * 86400;
        $warning = min($days - 1, max(0, (int) ($modSettings['bsal_warning_days'] ?? 0)));
        // Exempt starters and vetoed topics are never locked, so they stay at the front of the
        // queue. Read on past them (oldest first, in pages) so they can't crowd out the rest.
        $kept = 0;
        $after_time = -1;
        $after_id = 0;
        for ($page = 0; $page < 20 && $kept < $limit; $page++) {
            $params = array('board' => $board, 'cutoff' => $cutoff + $warning * 86400, 'limit' => $limit, 'excluded' => $exclude, 'after_time' => $after_time, 'after_id' => $after_id);
            $rows = BSAL_rows('SELECT t.id_topic, t.id_board, t.id_last_msg, t.id_member_started, m.poster_time, f.subject, u.id_group, u.id_post_group, u.additional_groups
                FROM {db_prefix}topics AS t
                INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_last_msg)
                INNER JOIN {db_prefix}messages AS f ON (f.id_msg = t.id_first_msg)
                LEFT JOIN {db_prefix}members AS u ON (u.id_member = t.id_member_started)
                WHERE t.id_board = {int:board} AND t.locked = 0 AND t.approved = 1 AND t.id_redirect_topic = 0 AND m.poster_time <= {int:cutoff}
                    AND (m.poster_time > {int:after_time} OR (m.poster_time = {int:after_time} AND t.id_topic > {int:after_id}))'
                . (!empty($modSettings['bsal_skip_sticky']) ? ' AND t.is_sticky = 0' : '')
                . ($exclude ? ' AND t.id_topic NOT IN ({array_int:excluded})' : '')
                . ' ORDER BY m.poster_time, t.id_topic LIMIT {int:limit}', $params);
            foreach ($rows as $row) {
                $after_time = (int) $row['poster_time'];
                $after_id = (int) $row['id_topic'];
                if ($groups && array_intersect($groups, array_merge(array((int) $row['id_group'], (int) $row['id_post_group']), BSAL_ids($row['additional_groups'] ?? '')))) continue;
                $row['cutoff'] = $cutoff;
                $row['due'] = (int) $row['poster_time'] + $days * 86400;
                $row['archive'] = $archive;
                $row['action'] = (int) $row['poster_time'] <= $cutoff ? ($archive ? 'archive' : 'lock') : 'warn';
                $allow = true;
                call_integration_hook('integrate_boredskull_lifecycle_candidate', array($row, &$allow));
                if ($allow) {
                    $out[] = $row;
                    if (++$kept >= $limit) break;
                }
            }
            if (count($rows) < $limit) break;
        }
    }
    usort($out, function ($a, $b) { return (int) $a['poster_time'] <=> (int) $b['poster_time']; });
    return array_slice($out, 0, $limit);
}

/**
 * Recent actions, newest first (500 at most). Kept in their own table since 1.3.0, so they are
 * no longer loaded with the forum settings on every page.
 */
function BSAL_history()
{
    $out = array();
    foreach (BSAL_rows('SELECT id_topic, id_board, id_archive, id_last_msg, action, log_time
        FROM {db_prefix}bsal_history
        ORDER BY id_entry DESC
        LIMIT {int:limit}', array('limit' => 500)) as $r) {
        $out[] = array('topic' => (int) $r['id_topic'], 'board' => (int) $r['id_board'], 'archive' => (int) $r['id_archive'], 'last' => (int) $r['id_last_msg'], 'action' => $r['action'], 'time' => (int) $r['log_time']);
    }
    return $out;
}

function BSAL_record($row, $action)
{
    global $smcFunc;
    $smcFunc['db_insert']('insert', '{db_prefix}bsal_history',
        array('id_topic' => 'int', 'id_board' => 'int', 'id_archive' => 'int', 'id_last_msg' => 'int', 'action' => 'string-10', 'log_time' => 'int'),
        array((int) $row['id_topic'], (int) $row['id_board'], (int) ($row['archive'] ?? 0), (int) $row['id_last_msg'], $action, time()),
        array('id_entry'));
    call_integration_hook('integrate_boredskull_lifecycle_action', array($row, $action));
}

/** Keep the newest 500 actions, as before. */
function BSAL_prune_history()
{
    global $smcFunc;
    $edge = BSAL_rows('SELECT id_entry FROM {db_prefix}bsal_history ORDER BY id_entry DESC LIMIT {int:skip}, 1', array('skip' => 499));
    if ($edge)
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsal_history WHERE id_entry < {int:edge}', array('edge' => (int) $edge[0]['id_entry']));
}

function BSAL_move($topic, $to)
{
    global $sourcedir;
    require_once($sourcedir . '/MoveTopic.php');
    if (!function_exists('moveTopics')) require_once($sourcedir . '/Subs-Post.php');
    if (!function_exists('moveTopics')) return false;
    moveTopics(array($topic), $to);
    $check = BSAL_rows('SELECT id_board FROM {db_prefix}topics WHERE id_topic = {int:topic}', array('topic' => $topic));
    return $check && (int) $check[0]['id_board'] === (int) $to;
}

/** Lock one due candidate (and archive it if its rule says so). Guards against races. */
function BSAL_apply($row)
{
    global $modSettings, $smcFunc;
    if (!in_array($row['action'], array('lock', 'archive'), true)) return false;
    $topic = (int) $row['id_topic'];
    $params = array('topic' => $topic, 'board' => (int) $row['id_board'], 'last' => (int) $row['id_last_msg'], 'cutoff' => (int) $row['cutoff']);
    $smcFunc['db_query']('', 'UPDATE {db_prefix}topics SET locked = 1
        WHERE id_topic = {int:topic} AND id_board = {int:board} AND id_last_msg = {int:last} AND locked = 0 AND approved = 1 AND id_redirect_topic = 0'
        . (!empty($modSettings['bsal_skip_sticky']) ? ' AND is_sticky = 0' : '')
        . ' AND EXISTS (SELECT 1 FROM {db_prefix}messages WHERE id_msg = {int:last} AND poster_time <= {int:cutoff})', $params);
    if (!$smcFunc['db_affected_rows']()) return false;
    BSAL_record($row, 'lock');
    if (!empty($row['archive']) && BSAL_move($topic, (int) $row['archive'])) BSAL_record($row, 'archive');
    return true;
}

function BSAL_daily_maintenance()
{
    global $modSettings;
    if (empty($modSettings['bsal_enabled']) || !empty($modSettings['bsal_dry_run'])) return;
    foreach (BSAL_candidates(time()) as $row) {
        // "warn" rows are only shown on the dashboard; members are not messaged.
        if ($row['action'] !== 'warn') BSAL_apply($row);
    }
    BSAL_prune_history();
}

/** Plain-language problems with the saved configuration, for the dashboard. */
function BSAL_config_issues()
{
    global $modSettings, $txt, $scripturl;
    $issues = array();
    $settings_url = $scripturl . '?action=admin;area=topiclifecycle;sa=settings';
    $boards = BSAL_boards();
    $included = BSAL_ids($modSettings['bsal_included_boards'] ?? '');
    $rules = BSAL_rules($modSettings['bsal_board_rules'] ?? '');
    if ($rules === false) {
        $issues[] = sprintf($txt['bsal_issue_rules_invalid'], $settings_url);
        $rules = array();
    }
    if (!$included) $issues[] = sprintf($txt['bsal_issue_no_boards'], $settings_url);
    foreach ($included as $board) {
        $name = isset($boards[$board]) ? $boards[$board]['name'] : '#' . $board;
        if (($p = BSAL_board_problem($board)) !== '') {
            $issues[] = sprintf($txt['bsal_issue_board_skipped'], $name, $txt[$p]);
            continue;
        }
        if (!empty($rules[$board][1]) && ($p = BSAL_archive_problem($board, $rules[$board][1], $included)) !== '') {
            $issues[] = sprintf($txt['bsal_issue_archive'], $name, $txt[$p]);
        }
    }
    return $issues;
}

function BSAL_mode()
{
    global $modSettings;
    return empty($modSettings['bsal_enabled']) ? 'off' : (!empty($modSettings['bsal_dry_run']) ? 'dry' : 'live');
}

/* ------------------------------------------------------------------
 * Dashboard
 * ------------------------------------------------------------------ */

function BSAL_dashboard()
{
    global $context, $smcFunc, $txt, $modSettings;

    if (isset($_POST['bsal_action']) && is_string($_POST['bsal_action'])) {
        checkSession('post');
        validateToken('bsal-dashboard');
        $action = $_POST['bsal_action'];
        $done = 0;
        $field = $action === 'run' ? 'run_topics' : 'topics';
        $selected = isset($_POST[$field]) && is_array($_POST[$field]) ? array_slice(array_unique(array_filter(array_map('intval', $_POST[$field]))), 0, 100) : array();

        if (!$selected) {
            $_SESSION['bsal_notice'] = $txt['bsal_none_selected'];
        } elseif ($action === 'run') {
            foreach (BSAL_candidates(time()) as $row) {
                if (in_array((int) $row['id_topic'], $selected, true) && BSAL_apply($row)) $done++;
            }
            $_SESSION['bsal_notice'] = sprintf($txt['bsal_done_run'], $done);
        } elseif ($action === 'unlock' || $action === 'restore') {
            $history = BSAL_history();
            foreach ($selected as $id) {
                foreach ($history as $entry) {
                    if ((int) $entry['topic'] !== $id) continue;
                    // Only the latest entry for a topic is considered.
                    $rows = BSAL_rows('SELECT id_topic, id_board, id_last_msg, locked FROM {db_prefix}topics WHERE id_topic = {int:topic}', array('topic' => $id));
                    if (!$rows) break;
                    $row = $rows[0];
                    $row['archive'] = (int) $entry['archive'];
                    if ($action === 'unlock' && in_array($entry['action'], array('lock', 'restore'), true) && (int) $row['id_board'] === (int) $entry['board'] && (int) $row['id_last_msg'] === (int) $entry['last']) {
                        $smcFunc['db_query']('', 'UPDATE {db_prefix}topics SET locked = 0 WHERE id_topic = {int:topic} AND id_board = {int:board} AND id_last_msg = {int:last} AND locked = 1', array('topic' => $id, 'board' => (int) $entry['board'], 'last' => (int) $entry['last']));
                        if ($smcFunc['db_affected_rows']()) {
                            BSAL_record($row, 'unlock');
                            $done++;
                        }
                    }
                    if ($action === 'restore' && $entry['action'] === 'archive' && (int) $row['id_board'] === (int) $entry['archive'] && (int) $row['id_last_msg'] === (int) $entry['last']) {
                        $boards = BSAL_boards();
                        if (isset($boards[(int) $entry['board']]) && BSAL_archive_problem((int) $entry['board'], (int) $entry['archive'], array()) === '' && BSAL_move($id, (int) $entry['board'])) {
                            // Record the topic's new (original) board so it can be unlocked afterwards.
                            $row['id_board'] = (int) $entry['board'];
                            BSAL_record($row, 'restore');
                            $done++;
                        }
                    }
                    break;
                }
            }
            $_SESSION['bsal_notice'] = sprintf($txt['bsal_done_' . $action], $done);
        }
        BSAL_prune_history();
        redirectexit('action=admin;area=topiclifecycle;sa=dashboard');
    }

    createToken('bsal-dashboard');
    $context['page_title'] = $txt['bsal_title'] . ' - ' . $txt['bsal_tab_dashboard'];
    $context['sub_template'] = 'bsal_dashboard';

    $now = time();
    $boards = BSAL_boards();
    $context['bsal_board_names'] = array();
    foreach ($boards as $id => $b) $context['bsal_board_names'][$id] = $b['name'];

    $context['bsal_due'] = array();
    $context['bsal_soon'] = array();
    foreach (BSAL_candidates($now) as $row) {
        censorText($row['subject']);
        $row['days_left'] = (int) floor(((int) $row['due'] - $now) / 86400);
        if ($row['action'] === 'warn') $context['bsal_soon'][] = $row;
        else $context['bsal_due'][] = $row;
    }

    $context['bsal_mode'] = BSAL_mode();
    $context['bsal_warning_days'] = (int) ($modSettings['bsal_warning_days'] ?? 0);
    $context['bsal_monitored'] = count(BSAL_ids($modSettings['bsal_included_boards'] ?? ''));
    $context['bsal_issues'] = BSAL_config_issues();

    // Recent actions, newest first, with what can still be undone.
    $history = BSAL_history();
    $context['bsal_history_total'] = count($history);
    $history = array_slice($history, 0, 100);
    $ids = array_values(array_unique(array_map(function ($e) { return (int) $e['topic']; }, $history)));
    $topics = array();
    if ($ids) {
        foreach (BSAL_rows('SELECT t.id_topic, t.id_board, t.id_last_msg, t.locked, m.subject
            FROM {db_prefix}topics AS t INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
            WHERE t.id_topic IN ({array_int:ids})', array('ids' => $ids)) as $t) {
            censorText($t['subject']);
            $topics[(int) $t['id_topic']] = $t;
        }
    }
    $seen = array();
    $context['bsal_history'] = array();
    foreach ($history as $entry) {
        $id = (int) $entry['topic'];
        $t = $topics[$id] ?? null;
        $item = array('topic' => $id, 'subject' => $t ? $t['subject'] : '#' . $id, 'exists' => (bool) $t, 'action' => $entry['action'], 'board' => (int) $entry['board'], 'archive' => (int) ($entry['archive'] ?? 0), 'time' => (int) $entry['time'], 'can' => '', 'note' => '');
        if (isset($seen[$id])) {
            $item['note'] = 'bsal_note_older';
        } elseif (!$t) {
            $item['note'] = 'bsal_note_deleted';
        } elseif (in_array($entry['action'], array('lock', 'restore'), true)) {
            if (empty($t['locked'])) $item['note'] = 'bsal_note_already_unlocked';
            elseif ((int) $t['id_board'] !== (int) $entry['board'] || (int) $t['id_last_msg'] !== (int) $entry['last']) $item['note'] = 'bsal_note_changed';
            else $item['can'] = 'unlock';
        } elseif ($entry['action'] === 'archive') {
            if ((int) $t['id_board'] !== (int) $entry['archive'] || (int) $t['id_last_msg'] !== (int) $entry['last']) $item['note'] = 'bsal_note_changed';
            else $item['can'] = 'restore';
        } else {
            $item['note'] = 'bsal_note_unlocked';
        }
        $seen[$id] = true;
        $context['bsal_history'][] = $item;
    }
}

/* ------------------------------------------------------------------
 * Settings
 * ------------------------------------------------------------------ */

function BSAL_settings_from_db()
{
    global $modSettings;
    $rules = BSAL_rules($modSettings['bsal_board_rules'] ?? '') ?: array();
    $included = BSAL_ids($modSettings['bsal_included_boards'] ?? '');
    $form = array(
        'mode' => BSAL_mode(),
        'days' => (string) (int) ($modSettings['bsal_days'] ?? 30),
        'warning' => (string) (int) ($modSettings['bsal_warning_days'] ?? 7),
        'skip_sticky' => !empty($modSettings['bsal_skip_sticky']),
        'exempt_topics' => implode(', ', BSAL_ids($modSettings['bsal_exempt_topics'] ?? '')),
        'exempt_groups' => BSAL_ids($modSettings['bsal_exempt_groups'] ?? ''),
        'boards' => array(),
    );
    foreach (BSAL_boards() as $id => $b) {
        $form['boards'][$id] = array(
            'monitor' => in_array($id, $included, true),
            'days' => !empty($rules[$id][0]) ? (string) $rules[$id][0] : '',
            'archive' => !empty($rules[$id][1]) ? (int) $rules[$id][1] : 0,
        );
    }
    return $form;
}

function BSAL_settings_from_post($boards, $groups, &$errors)
{
    global $txt;
    $str = function ($key) { return isset($_POST[$key]) && is_scalar($_POST[$key]) ? trim((string) $_POST[$key]) : ''; };
    $form = array(
        'mode' => $str('bsal_mode'),
        'days' => $str('bsal_days'),
        'warning' => $str('bsal_warning_days'),
        'skip_sticky' => !empty($_POST['bsal_skip_sticky']),
        'exempt_topics' => $str('bsal_exempt_topics'),
        'exempt_groups' => array(),
        'boards' => array(),
    );
    if (!in_array($form['mode'], array('off', 'dry', 'live'), true)) $errors[] = $txt['bsal_err_mode'];
    if (!preg_match('/^[0-9]{1,5}$/D', $form['days']) || (int) $form['days'] < 1 || (int) $form['days'] > 36500) $errors[] = $txt['bsal_err_days'];
    if (!preg_match('/^[0-9]{1,3}$/D', $form['warning']) || (int) $form['warning'] > 365) $errors[] = $txt['bsal_err_warning'];
    if (strlen($form['exempt_topics']) > 4000 || !preg_match('/^[0-9,\s]*$/D', $form['exempt_topics'])) $errors[] = $txt['bsal_err_exempt_topics'];

    if (isset($_POST['bsal_groups']) && is_array($_POST['bsal_groups'])) {
        foreach ($_POST['bsal_groups'] as $g) {
            if (is_scalar($g) && isset($groups[(int) $g]) && (int) $g > 0) $form['exempt_groups'][] = (int) $g;
        }
    }

    $posted = isset($_POST['bsal_board']) && is_array($_POST['bsal_board']) ? $_POST['bsal_board'] : array();
    foreach ($boards as $id => $b) {
        $p = isset($posted[$id]) && is_array($posted[$id]) ? $posted[$id] : array();
        $days = isset($p['days']) && is_scalar($p['days']) ? trim((string) $p['days']) : '';
        $form['boards'][$id] = array(
            'monitor' => !empty($p['monitor']),
            'days' => $days,
            'archive' => isset($p['archive']) && is_scalar($p['archive']) ? max(0, (int) $p['archive']) : 0,
        );
        if ($days !== '' && (!preg_match('/^[0-9]{1,5}$/D', $days) || (int) $days < 1 || (int) $days > 36500)) {
            $errors[] = sprintf($txt['bsal_err_board_days'], $b['name']);
        }
    }

    $included = array();
    foreach ($form['boards'] as $id => $f) if ($f['monitor']) $included[] = $id;
    foreach ($form['boards'] as $id => $f) {
        if ($f['monitor'] && $f['archive'] && ($p = BSAL_archive_problem($id, $f['archive'], $included)) !== '') {
            $errors[] = sprintf($txt['bsal_err_board_archive'], $boards[$id]['name'], $txt[$p]);
        }
    }
    return $form;
}

function BSAL_admin_settings()
{
    global $context, $txt, $scripturl;
    $boards = BSAL_boards();
    $groups = BSAL_groups();
    $errors = array();

    if (isset($_GET['save'])) {
        checkSession('post');
        validateToken('bsal-settings');
        $form = BSAL_settings_from_post($boards, $groups, $errors);
        if (!$errors) {
            $included = array();
            $rules = array();
            foreach ($form['boards'] as $id => $f) {
                if ($f['monitor']) $included[] = $id;
                if ($f['days'] !== '' || $f['archive']) {
                    $rules[] = $id . ':' . ($f['days'] !== '' ? (int) $f['days'] : 0) . ($f['archive'] ? ':' . (int) $f['archive'] : '');
                }
            }
            updateSettings(array(
                'bsal_enabled' => $form['mode'] === 'off' ? 0 : 1,
                'bsal_dry_run' => $form['mode'] === 'live' ? 0 : 1,
                'bsal_days' => (int) $form['days'],
                'bsal_warning_days' => (int) $form['warning'],
                'bsal_skip_sticky' => $form['skip_sticky'] ? 1 : 0,
                'bsal_included_boards' => implode(',', $included),
                'bsal_board_rules' => implode(',', $rules),
                'bsal_exempt_topics' => implode(',', BSAL_ids(str_replace(' ', '', $form['exempt_topics']))),
                'bsal_exempt_groups' => implode(',', $form['exempt_groups']),
            ));
            $_SESSION['bsal_notice'] = $txt['bsal_settings_saved'];
            redirectexit('action=admin;area=topiclifecycle;sa=settings');
        }
    } else {
        $form = BSAL_settings_from_db();
    }

    createToken('bsal-settings');
    $context['page_title'] = $txt['bsal_title'] . ' - ' . $txt['bsal_tab_settings'];
    $context['sub_template'] = 'bsal_settings';
    $context['bsal_form'] = $form;
    $context['bsal_errors'] = $errors;
    $context['bsal_boards'] = $boards;
    $context['bsal_groups'] = $groups;
    $context['bsal_recycle'] = BSAL_recycle_board();
    $context['post_url'] = $scripturl . '?action=admin;area=topiclifecycle;sa=settings;save';
}
