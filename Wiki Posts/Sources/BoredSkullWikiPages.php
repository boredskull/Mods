<?php
/**
 * Wiki Posts 1.2.0: the wiki pages, saving, notifications, settings and upkeep.
 * Loaded only when one of these is needed; the hooks are in BoredSkullWiki.php.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF')) die('No direct access');
require_once(__DIR__ . '/BoredSkullWiki.php');

function BSW_text($key)
{
    global $txt;
    BSW_language();
    return $txt['bsw_' . $key];
}

function BSW_style()
{
    loadCSSFile('bswiki.css', array('minimize' => true, 'default_theme' => true), 'bswiki_css');
}

/** Cuts escaped text to what a column holds, never through the middle of a code such as &quot; */
function BSW_fit($escaped, $bytes = 255)
{
    global $smcFunc;
    while (strlen($escaped) > $bytes)
        $escaped = $smcFunc['substr']($escaped, 0, $smcFunc['strlen']($escaped) - 1);
    return $escaped;
}

/** Who made a revision, ready to print. Editor 0 is a change made outside the wiki. */
function BSW_editor_name($row)
{
    global $txt;
    if (!(int) $row['id_editor']) return $txt['bsw_outside'];
    return $row['editor_name'] !== null ? $row['editor_name'] : $txt['bsw_deleted_member'];
}

/* =========================================================================
 * Content
 * ====================================================================== */

function BSW_has_drift($post)
{
    if (empty($post['wiki_version'])) return true;
    $last = BSW_revision($post['id_msg'], (int) $post['wiki_version']);
    return !$last || $last['body'] !== $post['body'];
}

/** The post was changed by something else (another mod, or while this one was off): record that as a version of its own. */
function BSW_reconcile($post)
{
    global $smcFunc;
    if (!BSW_has_drift($post)) return $post;
    $smcFunc['db_transaction']('begin');
    $locked = BSW_lock($post['id_msg']);
    $fresh = BSW_get_post($post['id_msg']);
    if (!empty($locked['wiki_enabled']) && $fresh && BSW_has_drift($fresh))
    {
        BSW_claim($post['id_msg'], (int) $locked['version'], (int) $locked['version'] + 1, 1, 1);
        BSW_add_revision($post['id_msg'], (int) $locked['version'] + 1, 0, $fresh['subject'], $fresh['body'], BSW_text('revision_outside'));
    }
    $smcFunc['db_transaction']('commit');
    return BSW_get_post($post['id_msg']);
}

function BSW_editor_body($stored)
{
    global $sourcedir;
    require_once($sourcedir . '/Subs-Post.php');
    return BSW_plain(un_preparsecode((string) $stored));
}

function BSW_prepare_body($raw)
{
    global $smcFunc, $sourcedir, $modSettings, $context;
    require_once($sourcedir . '/Subs-Post.php');
    // 0 means no limit, as everywhere else in SMF. A limit above 65535 means the forum has the bigger column.
    $max = (int) ($modSettings['max_messageLength'] ?? 0);
    if (trim($raw) === '' || ($max && $smcFunc['strlen']($raw) > $max))
        fatal_lang_error('bsw_error_length', false);
    if (!allowedTo('bbc_html') && preg_match('~\[html(?:\]|=)~i', $raw)) fatal_lang_error('bsw_error_html', false);
    $body = $smcFunc['htmlspecialchars']($raw, ENT_QUOTES);
    preparsecode($body);
    if ($max && $max <= 65535 && strlen($body) > 65534) fatal_lang_error('bsw_error_length', false);
    if ($smcFunc['htmltrim'](strip_tags(parse_bbc($body, false), implode('', (array) ($context['allowed_html_tags'] ?? array())) . '<img><iframe><video><audio>')) === '')
        fatal_lang_error('bsw_error_readable', false);
    return $body;
}

/** Subject as SMF stores it: escaped, no line breaks or tabs, at most 100 characters. */
function BSW_prepare_subject($raw)
{
    global $smcFunc;
    $raw = trim(strtr((string) $raw, array("\r" => '', "\n" => '', "\t" => '')));
    if ($raw === '' || $smcFunc['htmltrim']($raw) === '')
        fatal_lang_error('bsw_error_subject', false);
    if ($smcFunc['strlen']($raw) > 100)
        $raw = $smcFunc['substr']($raw, 0, 100);
    return BSW_fit($smcFunc['htmlspecialchars']($raw, ENT_QUOTES));
}

/** A summary is kept as typed (and escaped when shown), with emoji in the form this database can hold. */
function BSW_prepare_summary($raw)
{
    global $smcFunc;
    $raw = trim(strtr((string) $raw, array("\r" => ' ', "\n" => ' ', "\t" => ' ')));
    if ($smcFunc['strlen']($raw) > 200) fatal_lang_error('bsw_error_summary', false);
    return BSW_fit(isset($smcFunc['fix_utf8mb4']) ? $smcFunc['fix_utf8mb4']($raw) : $raw);
}

function BSW_secure_post($id)
{
    global $board, $topic;
    $post = BSW_get_post($id);
    if (!$post || empty($board) || empty($topic) || (int) $board !== (int) $post['id_board'] || (int) $topic !== (int) $post['id_topic'] || empty($post['approved']) || empty($post['topic_approved']))
        fatal_lang_error('bsw_error_not_found', false);
    return $post;
}

/* =========================================================================
 * Settings
 * ====================================================================== */

function BSW_admin()
{
    global $context, $txt, $smcFunc, $sourcedir;
    isAllowedTo('admin_forum');
    BSW_language();
    if (isset($_POST['bsw_save']))
    {
        checkSession('post');
        $groups = array();
        foreach (array('bsw_creators', 'bsw_editors') as $field)
        {
            $ids = array();
            foreach ((array) ($_POST[$field] ?? array()) as $g)
                if (is_scalar($g) && preg_match('/^[0-9]{1,5}$/D', (string) $g)) $ids[] = (int) $g;
            // Administrators can always create and edit; keep the stored list non-empty.
            $groups[$field] = implode(',', array_unique(array_merge(array(1), $ids)));
        }
        $boards = array();
        foreach ((array) ($_POST['bsw_boards'] ?? array()) as $b)
            if (is_scalar($b) && (int) $b > 0) $boards[] = (int) $b;
        updateSettings(array('bsw_enabled' => !empty($_POST['bsw_enabled']) ? 1 : 0,
            'bsw_notify' => max(0, min(3, (int) ($_POST['bsw_notify'] ?? 1))),
            'bsw_keep' => max(0, min(10000, (int) ($_POST['bsw_keep'] ?? 0))),
            'bsw_autowatch' => !empty($_POST['bsw_autowatch']) ? 1 : 0,
            'bsw_minor' => !empty($_POST['bsw_minor']) ? 1 : 0,
            'bsw_badge' => !empty($_POST['bsw_badge']) ? 1 : 0,
            'bsw_boards' => implode(',', array_unique($boards))) + $groups);
        $_SESSION['bsw_saved'] = true;
        redirectexit('action=admin;area=modsettings;sa=bswiki');
    }
    if (isset($_POST['bsw_purge']))
    {
        checkSession('post');
        $context['bsw_purged'] = BSW_purge_orphans();
    }
    $req = $smcFunc['db_query']('', 'SELECT id_group, group_name, min_posts FROM {db_prefix}membergroups WHERE id_group != {int:reg} ORDER BY min_posts, group_name', array('reg' => 0));
    $context['bsw_groups'] = array(array('id_group' => 0, 'group_name' => $txt['bsw_regular_members'], 'min_posts' => -1));
    while ($row = $smcFunc['db_fetch_assoc']($req)) $context['bsw_groups'][] = $row;
    $smcFunc['db_free_result']($req);
    require_once($sourcedir . '/Subs-MessageIndex.php');
    $context['bsw_boards'] = getBoardList(array('not_redirection' => true, 'use_permissions' => false));
    $req = $smcFunc['db_query']('', 'SELECT (SELECT COUNT(*) FROM {db_prefix}bswiki_posts WHERE wiki_enabled = {int:yes}), (SELECT COUNT(*) FROM {db_prefix}bswiki_revisions)', array('yes' => 1));
    $context['bsw_totals'] = $smcFunc['db_fetch_row']($req);
    $smcFunc['db_free_result']($req);
    $context['bsw_settings'] = BSW_settings();
    $context['bsw_saved'] = !empty($_SESSION['bsw_saved']);
    unset($_SESSION['bsw_saved']);
    $context['page_title'] = $txt['bsw_title'];
    BSW_style();
    loadTemplate('BoredSkullWiki');
    $context['sub_template'] = 'bswiki_admin';
}

/* =========================================================================
 * Pages
 * ====================================================================== */

function BSW_dispatch()
{
    global $context, $scripturl, $smcFunc, $user_info, $txt;
    BSW_language();
    $id = isset($_REQUEST['msg']) ? (int) $_REQUEST['msg'] : 0;
    $sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) ? $_REQUEST['sa'] : 'history';
    if (!BSW_settings()['enabled']) fatal_lang_error('bsw_error_disabled', false);
    BSW_style();
    loadTemplate('BoredSkullWiki');
    $context['robot_no_index'] = true;
    if (in_array($sa, array('index', 'recent', 'watching'), true))
    {
        BSW_index($sa);
        return;
    }
    if (!in_array($sa, array('history', 'compare', 'view', 'contributors'), true) && !empty($user_info['is_guest'])) is_not_guest();
    $post = BSW_secure_post($id);
    $context['page_title'] = $txt['bsw_title'];
    $context['bsw_post'] = $post;
    $context['bsw_base'] = $scripturl . '?action=bswiki;topic=' . (int) $post['id_topic'] . '.0;msg=' . (int) $post['id_msg'];
    $context['bsw_is_mod'] = BSW_moderator($post);

    if ($sa === 'toggle')
    {
        BSW_toggle($post, $id);
        return;
    }
    if (empty($post['wiki_enabled'])) fatal_lang_error('bsw_error_not_wiki', false);

    if ($sa === 'watch')
    {
        checkSession('get');
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bswiki_watch WHERE id_msg = {int:msg} AND id_member = {int:me}', array('msg' => $id, 'me' => (int) $user_info['id']));
        if (!$smcFunc['db_affected_rows']())
            $smcFunc['db_insert']('ignore', '{db_prefix}bswiki_watch', array('id_msg' => 'int', 'id_member' => 'int'), array($id, (int) $user_info['id']), array('id_msg', 'id_member'));
        BSW_back($post);
    }
    if ($sa === 'protect')
    {
        // Only the author and moderators may edit for now; the wiki and its history stay.
        checkSession('get');
        if (!BSW_can_manage($post)) fatal_lang_error('bsw_error_permission', false);
        $smcFunc['db_query']('', 'UPDATE {db_prefix}bswiki_posts SET protected = {int:p} WHERE id_msg = {int:msg}', array('p' => empty($post['protected']) ? 1 : 0, 'msg' => $id));
        BSW_back($post);
    }
    if ($sa === 'contributors')
    {
        $req = $smcFunc['db_query']('', 'SELECT r.id_editor, COUNT(*) AS edits, MIN(r.created_at) AS first_at, MAX(r.created_at) AS last_at, MAX(m.real_name) AS editor_name
            FROM {db_prefix}bswiki_revisions AS r LEFT JOIN {db_prefix}members AS m ON (m.id_member = r.id_editor)
            WHERE r.id_msg = {int:msg} AND r.id_editor > {int:none} GROUP BY r.id_editor ORDER BY edits DESC, last_at DESC LIMIT 200', array('msg' => $id, 'none' => 0));
        $context['bsw_contributors'] = array();
        while ($row = $smcFunc['db_fetch_assoc']($req)) $context['bsw_contributors'][] = $row;
        $smcFunc['db_free_result']($req);
        $context['sub_template'] = 'bswiki_contributors';
        return;
    }
    if ($sa === 'edit' || $sa === 'save')
    {
        if (!BSW_can_edit($post)) fatal_lang_error('bsw_error_permission', false);
        $post = $context['bsw_post'] = BSW_reconcile($post);
        $context['bsw_can_minor'] = BSW_settings()['minor'];
        if ($sa === 'save')
        {
            checkSession('post');
            foreach (array('message', 'summary', 'subject') as $k)
                if (isset($_POST[$k]) && !is_string($_POST[$k])) fatal_lang_error('bsw_error_action', false);
            $raw = trim((string) ($_POST['message'] ?? ''));
            $summary = BSW_prepare_summary($_POST['summary'] ?? '');
            $minor = $context['bsw_can_minor'] && !empty($_POST['minor']);
            $rawSubject = isset($_POST['subject']) ? (string) $_POST['subject'] : BSW_plain($post['subject']);
            $expected = (int) ($_POST['version'] ?? -1);
            $body = BSW_prepare_body($raw);
            $subject = BSW_prepare_subject($rawSubject);
            $draft = array('message' => $raw, 'summary' => $summary, 'subject' => $rawSubject, 'version' => $expected, 'minor' => $minor);
            if (isset($_POST['preview']))
            {
                // Preview: nothing is saved; the editor reopens with the text as typed.
                $html = parse_bbc($body, true);
                censorText($html);
                $context['bsw_preview_html'] = $html;
                $context['bsw_draft'] = $draft;
                BSW_editor($post);
                return;
            }
            if ($expected !== (int) $post['wiki_version'])
            {
                // Edit conflict: someone saved first. Keep the member's text, show what changed since they
                // started, and let them save over the new version once they've merged it in.
                $base = BSW_revision($id, $expected);
                $current = BSW_revision($id, (int) $post['wiki_version']);
                $context['bsw_conflict'] = array('from' => $expected, 'to' => (int) $post['wiki_version'],
                    'diff' => $base && $current && empty($base['hidden']) ? BSW_diff(BSW_editor_body($base['body']), BSW_editor_body($current['body'])) : null);
                $draft['version'] = (int) $post['wiki_version'];
                $context['bsw_draft'] = $draft;
                BSW_editor($post);
                return;
            }
            BSW_save($post, $body, $summary, $expected, $subject, false, $minor);
            BSW_back($post);
        }
        BSW_editor($post);
        return;
    }
    if ($sa === 'history')
    {
        $start = max(0, (int) ($_GET['start'] ?? 0));
        $start -= $start % 50;
        $rows = BSW_history($id, $start);
        // A history that ends on its first page has just been counted; anything else needs asking.
        $total = $start + count($rows);
        if ($start || count($rows) > 50)
        {
            $req = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}bswiki_revisions WHERE id_msg = {int:msg}', array('msg' => $id));
            list ($total) = $smcFunc['db_fetch_row']($req);
            $smcFunc['db_free_result']($req);
            if (!$rows && $total)
                $rows = BSW_history($id, $start = (int) (floor(($total - 1) / 50) * 50));
        }
        $context['bsw_next_older'] = $rows[50] ?? null;
        $context['bsw_revisions'] = array_slice($rows, 0, 50);
        $context['bsw_total'] = (int) $total;
        $context['bsw_page_index'] = $total > 50 ? constructPageIndex($context['bsw_base'] . ';sa=history', $start, (int) $total, 50) : '';
        $context['bsw_can_edit'] = BSW_can_edit($post);
        $context['bsw_can_restore'] = $context['bsw_can_edit'] && BSW_can_manage($post);
        $context['sub_template'] = 'bswiki_history';
        return;
    }
    if ($sa === 'compare')
    {
        // Any two versions, in either order: the older one is always on the left.
        $a = (int) ($_GET['old'] ?? 0);
        $b = (int) ($_GET['new'] ?? 0);
        if ($a === $b) fatal_lang_error('bsw_error_same', false);
        $found = BSW_revisions($id, array($a, $b));
        $one = $found[min($a, $b)] ?? false;
        $two = $found[max($a, $b)] ?? false;
        if (!$one || !$two) fatal_lang_error('bsw_error_revision', false);
        if ((!empty($one['hidden']) || !empty($two['hidden'])) && !$context['bsw_is_mod']) fatal_lang_error('bsw_error_hidden', false);
        $context['bsw_compare'] = array($one, $two);
        $context['bsw_diff'] = BSW_diff(BSW_editor_body($one['body']), BSW_editor_body($two['body']));
        $context['sub_template'] = 'bswiki_compare';
        return;
    }
    if ($sa === 'view')
    {
        // One revision, rendered as it looked at the time.
        $rev = BSW_revision($id, (int) ($_GET['revision'] ?? 0));
        if (!$rev) fatal_lang_error('bsw_error_revision', false);
        if (!empty($rev['hidden']) && !$context['bsw_is_mod']) fatal_lang_error('bsw_error_hidden', false);
        $html = parse_bbc($rev['body'], true);
        $subject = $rev['subject'];
        censorText($html);
        censorText($subject);
        $context['bsw_revision'] = $rev;
        $context['bsw_view_html'] = $html;
        $context['bsw_view_subject'] = $subject;
        $context['bsw_can_restore'] = BSW_can_manage($post) && BSW_can_edit($post) && (int) $rev['version'] !== (int) $post['wiki_version'];
        $context['sub_template'] = 'bswiki_view';
        return;
    }
    if ($sa === 'hide')
    {
        // Moderators can hide a revision's content (for example personal details an editor removed).
        checkSession('post');
        if (!$context['bsw_is_mod']) fatal_lang_error('cannot_moderate_board', false);
        $rev = BSW_revision($id, (int) ($_POST['revision'] ?? 0));
        if (!$rev) fatal_lang_error('bsw_error_revision', false);
        if ((int) $rev['version'] === (int) $post['wiki_version']) fatal_lang_error('bsw_error_hide_current', false);
        $smcFunc['db_query']('', 'UPDATE {db_prefix}bswiki_revisions SET hidden = {int:h}, hidden_by = {int:me} WHERE id_revision = {int:id}',
            array('h' => empty($rev['hidden']) ? 1 : 0, 'me' => (int) $user_info['id'], 'id' => (int) $rev['id_revision']));
        redirectexit('action=bswiki;topic=' . (int) $post['id_topic'] . '.0;msg=' . $id . ';sa=history');
    }
    if ($sa === 'restore')
    {
        if (!BSW_can_edit($post) || !BSW_can_manage($post)) fatal_lang_error('bsw_error_permission', false);
        $revision = BSW_revision($id, (int) ($_REQUEST['revision'] ?? 0));
        if (!$revision) fatal_lang_error('bsw_error_revision', false);
        if (!empty($revision['hidden']) && !$context['bsw_is_mod']) fatal_lang_error('bsw_error_hidden', false);
        if (isset($_POST['bsw_confirm']))
        {
            checkSession('post');
            BSW_save($post, $revision['body'], sprintf(BSW_text('restored_revision'), $revision['version']), (int) ($_POST['expected_version'] ?? -1), $revision['subject'], true);
            BSW_back($post);
        }
        $context['bsw_post'] = BSW_reconcile($post);
        $context['bsw_revision'] = $revision;
        $context['sub_template'] = 'bswiki_restore';
        return;
    }
    fatal_lang_error('bsw_error_action', false);
}

/** Back to the post itself. */
function BSW_back($post)
{
    redirectexit('topic=' . (int) $post['id_topic'] . '.msg' . (int) $post['id_msg'] . '#msg' . (int) $post['id_msg']);
}

/** SMF's own editor, plus a word of warning when somebody else has this wiki open. */
function BSW_editor($post)
{
    global $context, $sourcedir, $smcFunc, $user_info;
    $now = time();
    $me = (int) $user_info['id'];
    $other = (int) $post['editing_by'];
    $context['bsw_also_editing'] = false;
    if ($other && $other !== $me && (int) $post['editing_at'] > $now - 900)
    {
        $req = $smcFunc['db_query']('', 'SELECT real_name FROM {db_prefix}members WHERE id_member = {int:other}', array('other' => $other));
        if ($row = $smcFunc['db_fetch_assoc']($req))
            $context['bsw_also_editing'] = array('name' => $row['real_name'], 'minutes' => max(1, (int) round(($now - (int) $post['editing_at']) / 60)));
        $smcFunc['db_free_result']($req);
    }
    if (!$context['bsw_also_editing'])
        $smcFunc['db_query']('', 'UPDATE {db_prefix}bswiki_posts SET editing_by = {int:me}, editing_at = {int:now} WHERE id_msg = {int:msg}', array('me' => $me, 'now' => $now, 'msg' => (int) $post['id_msg']));
    require_once($sourcedir . '/Subs-Editor.php');
    create_control_richedit(array(
        'id' => 'message',
        'value' => bsw_e(isset($context['bsw_draft']) ? $context['bsw_draft']['message'] : BSW_editor_body($post['body'])),
        'height' => '360px',
        'width' => '100%',
        'form' => 'bswiki_form',
        'preview_type' => 0,
        'required' => true,
    ));
    $context['sub_template'] = 'bswiki_editor';
}

function BSW_toggle($post, $id)
{
    global $context, $smcFunc, $user_info;
    if (!BSW_can_manage($post) || (empty($post['wiki_enabled']) && !BSW_can_create($post))) fatal_lang_error('bsw_error_permission', false);
    $context['sub_template'] = 'bswiki_toggle';
    if (!isset($_POST['bsw_confirm']))
        return;
    checkSession('post');
    if (!$smcFunc['db_transaction']('begin')) throw new RuntimeException(BSW_text('error_modify'));
    try
    {
        $locked = BSW_lock($id);
        $fresh = BSW_get_post($id);
        if (!$fresh || (int) $fresh['id_topic'] !== (int) $post['id_topic'] || !BSW_can_manage($fresh) || (empty($fresh['wiki_enabled']) && !BSW_can_create($fresh))) { $smcFunc['db_transaction']('rollback'); fatal_lang_error('bsw_error_permission', false); }
        if (!isset($_POST['expected_mode']) || (int) $_POST['expected_mode'] !== (int) $locked['wiki_enabled'] || !isset($_POST['expected_version']) || (int) $_POST['expected_version'] !== (int) $locked['version']) { $smcFunc['db_transaction']('rollback'); fatal_lang_error('bsw_error_stale', false); }
        if (!empty($locked['wiki_enabled']))
            BSW_claim($id, (int) $locked['version'], (int) $locked['version'], 0, 1);
        elseif (!empty($locked['version']))
        {
            $previous = BSW_revision($id, (int) $locked['version']);
            if (!$previous || $previous['subject'] !== $fresh['subject'] || BSW_has_drift($fresh))
            {
                $next = (int) $locked['version'] + 1;
                BSW_claim($id, (int) $locked['version'], $next, 1, 0);
                BSW_add_revision($id, $next, $user_info['id'], $fresh['subject'], $fresh['body'], BSW_text('revision_reenabled'));
            }
            else
                BSW_claim($id, (int) $locked['version'], (int) $locked['version'], 1, 0);
        }
        // Unique key on id_msg: a second "first enable" at the same moment fails here instead of duplicating.
        elseif (!BSW_first($fresh)) { $smcFunc['db_transaction']('rollback'); fatal_lang_error('bsw_error_stale', false); }
        $smcFunc['db_transaction']('commit');
    }
    catch (Throwable $e)
    {
        $smcFunc['db_transaction']('rollback');
        throw $e;
    }
    BSW_back($post);
}

/** Version 1 of a new wiki. False if it already is one. */
function BSW_first($post)
{
    global $smcFunc, $user_info;
    $smcFunc['db_insert']('ignore', '{db_prefix}bswiki_posts', array('id_msg' => 'int', 'wiki_enabled' => 'int', 'version' => 'int', 'created_by' => 'int', 'updated_at' => 'int'),
        array((int) $post['id_msg'], 1, 1, (int) $user_info['id'], time()), array('id_msg'));
    if (!$smcFunc['db_affected_rows']()) return false;
    BSW_add_revision($post['id_msg'], 1, $user_info['id'], $post['subject'], $post['body'], BSW_text('revision_enabled'));
    return true;
}

/**
 * Atomically moves a wiki row from $from to $to (and sets the mode). Fails if anyone else moved it first.
 * This works even where FOR UPDATE does nothing (MyISAM), because the UPDATE itself is conditional.
 */
function BSW_claim($id, $from, $to, $mode, $expectMode)
{
    global $smcFunc;
    $smcFunc['db_query']('', 'UPDATE {db_prefix}bswiki_posts SET version = {int:to}, wiki_enabled = {int:mode}, updated_at = {int:now}
        WHERE id_msg = {int:msg} AND version = {int:from} AND wiki_enabled = {int:expect}',
        array('to' => $to, 'mode' => $mode, 'now' => time(), 'msg' => (int) $id, 'from' => $from, 'expect' => $expectMode));
    if (!$smcFunc['db_affected_rows']() && !($from === $to && (int) $mode === (int) $expectMode))
    {
        $smcFunc['db_transaction']('rollback');
        fatal_lang_error('bsw_error_stale', false);
    }
}

function BSW_lock($id)
{
    global $smcFunc;
    $parent = $smcFunc['db_query']('', 'SELECT id_msg FROM {db_prefix}messages WHERE id_msg = {int:msg} FOR UPDATE', array('msg' => (int) $id));
    $exists = $smcFunc['db_fetch_assoc']($parent);
    $smcFunc['db_free_result']($parent);
    if (!$exists) throw new RuntimeException(BSW_text('error_not_found'));
    $req = $smcFunc['db_query']('', 'SELECT wiki_enabled, version FROM {db_prefix}bswiki_posts WHERE id_msg = {int:msg} FOR UPDATE', array('msg' => (int) $id));
    $row = $smcFunc['db_fetch_assoc']($req);
    $smcFunc['db_free_result']($req);
    return $row ?: array('wiki_enabled' => 0, 'version' => 0);
}

function BSW_add_revision($msg, $version, $editor, $subject, $body, $summary, $minor = false)
{
    global $smcFunc;
    $smcFunc['db_insert']('', '{db_prefix}bswiki_revisions',
        array('id_msg' => 'int', 'version' => 'int', 'id_editor' => 'int', 'created_at' => 'int', 'subject' => 'string-255', 'body' => 'string', 'edit_summary' => 'string-255', 'hidden' => 'int', 'hidden_by' => 'int', 'minor' => 'int'),
        array((int) $msg, (int) $version, (int) $editor, time(), $subject, $body, $summary, 0, 0, $minor ? 1 : 0), array('id_revision'));
    // What topic pages show, kept with the wiki so that they never have to count.
    $req = $smcFunc['db_query']('', 'SELECT COUNT(DISTINCT id_editor) FROM {db_prefix}bswiki_revisions WHERE id_msg = {int:msg} AND id_editor > {int:none}', array('msg' => (int) $msg, 'none' => 0));
    list ($contributors) = $smcFunc['db_fetch_row']($req);
    $smcFunc['db_free_result']($req);
    // Trimmed histories forget early contributors; the count doesn't.
    $smcFunc['db_query']('', 'UPDATE {db_prefix}bswiki_posts SET last_editor = {int:editor}, edited_at = {int:now}, editing_by = 0, contributors = CASE WHEN contributors > {int:c} THEN contributors ELSE {int:c} END WHERE id_msg = {int:msg}',
        array('editor' => (int) $editor, 'now' => time(), 'c' => (int) $contributors, 'msg' => (int) $msg));
}

/** Several versions of one wiki, with their text, keyed by version. */
function BSW_revisions($msg, $versions)
{
    global $smcFunc;
    $req = $smcFunc['db_query']('', 'SELECT r.id_revision, r.version, r.id_editor, r.created_at, r.subject, r.body, r.edit_summary, r.hidden, r.minor, m.real_name AS editor_name
        FROM {db_prefix}bswiki_revisions AS r LEFT JOIN {db_prefix}members AS m ON (m.id_member = r.id_editor)
        WHERE r.id_msg = {int:msg} AND r.version IN ({array_int:versions})',
        array('msg' => (int) $msg, 'versions' => array_map('intval', $versions)));
    $rows = array();
    while ($row = $smcFunc['db_fetch_assoc']($req)) $rows[(int) $row['version']] = $row;
    $smcFunc['db_free_result']($req);
    return $rows;
}

function BSW_revision($msg, $version)
{
    return BSW_revisions($msg, array($version))[(int) $version] ?? false;
}

/** A page of history without the texts, and one row more so that the last can be compared with the one before it. */
function BSW_history($msg, $start)
{
    global $smcFunc;
    $req = $smcFunc['db_query']('', 'SELECT r.id_revision, r.version, r.id_editor, r.created_at, r.edit_summary, r.hidden, r.minor, m.real_name AS editor_name
        FROM {db_prefix}bswiki_revisions AS r LEFT JOIN {db_prefix}members AS m ON (m.id_member = r.id_editor)
        WHERE r.id_msg = {int:msg} ORDER BY r.version DESC LIMIT 51 OFFSET {int:start}', array('msg' => (int) $msg, 'start' => $start));
    $rows = array();
    while ($row = $smcFunc['db_fetch_assoc']($req)) $rows[] = $row;
    $smcFunc['db_free_result']($req);
    return $rows;
}

function BSW_save($post, $body, $summary, $expected, $subject = null, $restore = false, $minor = false)
{
    global $smcFunc, $sourcedir, $user_info;
    if (!$smcFunc['db_transaction']('begin')) throw new RuntimeException(BSW_text('error_modify'));
    try
    {
        $locked = BSW_lock($post['id_msg']);
        if (empty($locked['wiki_enabled']) || (int) $locked['version'] !== (int) $expected)
        {
            $smcFunc['db_transaction']('rollback');
            fatal_lang_error('bsw_error_stale', false);
        }
        $fresh = BSW_get_post($post['id_msg']);
        if (!$fresh || !BSW_can_edit($fresh) || ($restore && !BSW_can_manage($fresh)) || (int) $fresh['id_board'] !== (int) $post['id_board'] || (int) $fresh['id_topic'] !== (int) $post['id_topic'])
        {
            $smcFunc['db_transaction']('rollback');
            fatal_lang_error('bsw_error_permission', false);
        }
        if (BSW_has_drift($fresh))
        {
            $smcFunc['db_transaction']('rollback');
            fatal_lang_error('bsw_error_stale', false);
        }
        if ($restore && !allowedTo('bbc_html') && preg_match('~\[html(?:\]|=)~i', $body)) {
            $smcFunc['db_transaction']('rollback');
            fatal_lang_error('bsw_error_html_restore', false);
        }
        $subject = $subject === null ? $fresh['subject'] : $subject;
        if ($fresh['body'] === $body && $fresh['subject'] === $subject) { $smcFunc['db_transaction']('commit'); return; }
        require_once($sourcedir . '/Subs-Post.php');
        $safe_summary = BSW_fit($smcFunc['htmlspecialchars'](BSW_emoji($summary), ENT_QUOTES));
        // Claim the next version before touching the post: a second editor saving at the same moment
        // loses here, cleanly, even on MyISAM tables where the locks above do nothing.
        $next = (int) $locked['version'] + 1;
        BSW_claim($post['id_msg'], (int) $locked['version'], $next, 1, 1);
        $msgOptions = array('id' => (int) $post['id_msg'], 'body' => $body, 'approved' => 1,
            'modify_time' => time(), 'modify_name' => $user_info['name'], 'modify_reason' => $safe_summary !== '' ? $safe_summary : $smcFunc['htmlspecialchars'](BSW_text('edit_default'), ENT_QUOTES), 'send_notifications' => true);
        if ($subject !== $fresh['subject']) $msgOptions['subject'] = $subject;
        $topicOptions = array('id' => (int) $post['id_topic'], 'board' => (int) $post['id_board']);
        $posterOptions = array('id' => (int) $post['id_member']);
        $GLOBALS['bswiki_edit_in_progress'] = (int) $post['id_msg'];
        try { $ok = modifyPost($msgOptions, $topicOptions, $posterOptions); }
        finally { unset($GLOBALS['bswiki_edit_in_progress']); }
        if (!$ok) throw new RuntimeException(BSW_text('error_modify'));
        $saved = BSW_get_post($post['id_msg']);
        if (!$saved) throw new RuntimeException(BSW_text('error_modify'));
        BSW_add_revision($post['id_msg'], $next, $user_info['id'], $saved['subject'], $saved['body'], $summary, $minor);
        if (BSW_settings()['autowatch'])
            $smcFunc['db_insert']('ignore', '{db_prefix}bswiki_watch', array('id_msg' => 'int', 'id_member' => 'int'), array((int) $post['id_msg'], (int) $user_info['id']), array('id_msg', 'id_member'));
        $smcFunc['db_transaction']('commit');
    }
    catch (Throwable $e)
    {
        $smcFunc['db_transaction']('rollback');
        throw $e;
    }
    call_integration_hook('integrate_bswiki_edited', array($post['id_msg'], $user_info['id'], $next));
    if (function_exists('BSAR_emit'))
        BSAR_emit('bswiki_edited', 'bswiki:' . (int) $post['id_msg'] . ':' . $next, array('member' => (int) $user_info['id'], 'topic' => (int) $post['id_topic'], 'board' => (int) $post['id_board'], 'message' => (int) $post['id_msg'], 'value' => $next));
    if (function_exists('BSAPI_event'))
        BSAPI_event('wiki.edited', array('board' => (int) $post['id_board'], 'post' => array('id' => (int) $post['id_msg'], 'topic' => (int) $post['id_topic'], 'subject' => BSW_plain($saved['subject']),
            'url' => $GLOBALS['scripturl'] . '?topic=' . (int) $post['id_topic'] . '.0;msg' . (int) $post['id_msg'] . '#msg' . (int) $post['id_msg']), 'version' => $next, 'member' => array('id' => (int) $user_info['id'], 'name' => $user_info['name'])));
    if ($minor) return;
    try { BSW_notify($post, $saved, $summary, $next); }
    catch (Throwable $e) { log_error('Wiki Posts notification failed: ' . $e->getMessage(), 'general'); }
}

/* =========================================================================
 * Notifications: author (message and/or alert) and watchers (alert and/or email, as each prefers)
 * ====================================================================== */

function BSW_notify($post, $saved, $summary, $version)
{
    global $sourcedir, $user_info, $smcFunc, $scripturl, $mbname, $txt;
    $s = BSW_settings();
    $author = (int) $post['id_member'];
    $me = (int) $user_info['id'];
    $url = $scripturl . '?topic=' . (int) $post['id_topic'] . '.msg' . (int) $post['id_msg'] . '#msg' . (int) $post['id_msg'];
    if (($s['notify'] & 1) && $author > 0 && $author !== $me)
    {
        require_once($sourcedir . '/Subs-Post.php');
        // sendpm() escapes everything itself, so it gets plain text. Nobody's name or summary is BBCode.
        $flat = function ($text) { return strpos($text, '[') === false ? $text : '[nobbc]' . str_ireplace('[/nobbc]', '', $text) . '[/nobbc]'; };
        $message = sprintf(BSW_text('pm_body'), '[b]' . $flat(BSW_plain($user_info['name'])) . '[/b]') . "\n\n" .
            ($summary !== '' ? BSW_text('summary') . ': ' . $flat(BSW_emoji($summary)) . "\n\n" : '') . '[url=' . $url . ']' . BSW_text('pm_view') . '[/url]';
        // Not kept among the editor's own sent messages.
        sendpm(array('to' => array($author), 'bcc' => array()), sprintf(BSW_text('pm_subject'), BSW_plain($saved['subject'])), $message, false);
    }
    // Alerts: watchers always; the author too when alerts are switched on.
    $to = array();
    $req = $smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}bswiki_watch WHERE id_msg = {int:msg}', array('msg' => (int) $post['id_msg']));
    while ($row = $smcFunc['db_fetch_assoc']($req)) $to[] = (int) $row['id_member'];
    $smcFunc['db_free_result']($req);
    if ($s['notify'] & 2) $to[] = $author;
    elseif (($s['notify'] & 1)) $to = array_diff($to, array($author)); // already has a PM
    $to = array_values(array_diff(array_unique(array_filter($to)), array($me)));
    if (!$to) return;
    // Only members who can still see the board are told.
    $req = $smcFunc['db_query']('', 'SELECT id_member, id_group, id_post_group, additional_groups, email_address, is_activated FROM {db_prefix}members WHERE id_member IN ({array_int:ids}) AND is_activated = {int:active}', array('ids' => $to, 'active' => 1));
    $visible = array();
    list ($allowed, $denied) = BSW_board_groups((int) $post['id_board']);
    while ($row = $smcFunc['db_fetch_assoc']($req))
    {
        // Same groups SMF uses for board access: primary, post-count and additional.
        $groups = array_merge(array((int) $row['id_group'], (int) $row['id_post_group']), array_map('intval', array_filter(explode(',', (string) $row['additional_groups']), 'strlen')));
        if (in_array(1, $groups, true) || (array_intersect($groups, $allowed) && !array_intersect($groups, $denied))) $visible[(int) $row['id_member']] = $row['email_address'];
    }
    $smcFunc['db_free_result']($req);
    if (!$visible) return;
    require_once($sourcedir . '/Subs-Notify.php');
    $prefs = getNotifyPrefs(array_keys($visible), 'bswiki_watch', true);
    $wants = function ($m) use ($prefs) { return (int) ($prefs[$m]['bswiki_watch'] ?? 1); };

    // One alert per wiki: until it has been read, further edits are added to it.
    $alert = array_values(array_filter(array_keys($visible), function ($m) use ($wants) { return $wants($m) & 1; }));
    if ($alert)
    {
        $waiting = array();
        $req = $smcFunc['db_query']('', 'SELECT id_alert, id_member, extra FROM {db_prefix}user_alerts WHERE id_member IN ({array_int:ids}) AND is_read = {int:unread} AND content_type = {string:type} AND content_id = {int:msg}',
            array('ids' => $alert, 'unread' => 0, 'type' => 'bswiki', 'msg' => (int) $post['id_msg']));
        while ($row = $smcFunc['db_fetch_assoc']($req))
            $waiting[(int) $row['id_member']] = array((int) $row['id_alert'], (int) ($smcFunc['json_decode']($row['extra'], true, false)['edits'] ?? 1));
        $smcFunc['db_free_result']($req);
        $extra = array('subject' => BSW_plain($saved['subject']), 'topic' => (int) $post['id_topic'], 'version' => $version, 'summary' => BSW_emoji($summary));
        $rows = array();
        foreach ($alert as $m)
            if (isset($waiting[$m]))
                $smcFunc['db_query']('', 'UPDATE {db_prefix}user_alerts SET alert_time = {int:now}, id_member_started = {int:me}, member_name = {string:name}, extra = {string:extra} WHERE id_alert = {int:id}',
                    array('now' => time(), 'me' => $me, 'name' => $user_info['name'], 'extra' => json_encode($extra + array('edits' => $waiting[$m][1] + 1)), 'id' => $waiting[$m][0]));
            else
                $rows[$m] = array(time(), $m, $me, $user_info['name'], 'bswiki', (int) $post['id_msg'], 'edited', 0, json_encode($extra));
        if ($rows)
        {
            $smcFunc['db_insert']('insert', '{db_prefix}user_alerts', array('alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string',
                'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string'), array_values($rows), array('id_alert'));
            updateMemberData(array_keys($rows), array('alerts' => '+'));
        }
    }
    foreach ($visible as $m => $address)
        if (($wants($m) & 2) && $address !== '')
        {
            require_once($sourcedir . '/Subs-Post.php');
            sendmail($address, sprintf(BSW_text('pm_subject'), BSW_plain($saved['subject'])), sprintf(BSW_text('pm_body_watch'), BSW_plain($user_info['name']), BSW_plain($saved['subject']))
                . ($summary !== '' ? "\n\n" . BSW_text('summary') . ': ' . BSW_emoji($summary) : '') . "\n\n" . $url . "\n\n" . BSW_text('mail_why') . "\n" . $scripturl . '?action=profile;area=notification;sa=alerts',
                null, 'bswiki' . (int) $post['id_msg'], false, 4);
        }
}

/** array(allowed groups, denied groups) for a board. */
function BSW_board_groups($board)
{
    global $smcFunc, $modSettings;
    $req = $smcFunc['db_query']('', 'SELECT member_groups, deny_member_groups FROM {db_prefix}boards WHERE id_board = {int:b}', array('b' => (int) $board));
    $row = $smcFunc['db_fetch_assoc']($req);
    $smcFunc['db_free_result']($req);
    if (!$row) return array(array(), array());
    $split = function ($csv) { return array_map('intval', array_filter(explode(',', (string) $csv), 'strlen')); };
    return array($split($row['member_groups']), !empty($modSettings['deny_boards_access']) ? $split($row['deny_member_groups']) : array());
}

/* =========================================================================
 * All wikis, recent changes and watched wikis (only boards the visitor can see)
 * ====================================================================== */

function BSW_index($sa)
{
    global $context, $smcFunc, $txt, $modSettings, $user_info, $scripturl;
    if ($sa === 'watching') is_not_guest();
    $start = max(0, (int) ($_GET['start'] ?? 0));
    $context['page_title'] = $txt[array('index' => 'bsw_all_wikis', 'recent' => 'bsw_recent', 'watching' => 'bsw_watching')[$sa]];
    $context['linktree'][] = array('name' => $context['page_title'], 'url' => $scripturl . '?action=bswiki;sa=' . $sa);
    $context['bsw_tab'] = $sa;
    $context['bsw_start'] = $start;
    // SMF escapes everything in $_GET.
    $context['bsw_find'] = isset($_GET['find']) && is_string($_GET['find']) ? $smcFunc['substr'](trim(un_htmlspecialchars($_GET['find'])), 0, 80) : '';
    $context['bsw_member'] = false;
    // Recycled wikis aren't wikis any more as far as the lists are concerned.
    $where = array('{query_see_board}', 'b.id_board != {int:recycle}');
    $params = array('yes' => 1, 'start' => $start, 'me' => (int) $user_info['id'], 'recycle' => !empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']) ? (int) $modSettings['recycle_board'] : 0);
    if ($context['bsw_find'] !== '')
    {
        $where[] = 'LOWER(m.subject) LIKE {string:find}';
        $params['find'] = '%' . strtr($smcFunc['strtolower']($smcFunc['htmlspecialchars']($context['bsw_find'], ENT_QUOTES)), array('\\' => '\\\\', '%' => '\\%', '_' => '\\_')) . '%';
    }
    $member = $sa === 'recent' ? (int) ($_GET['u'] ?? 0) : 0;
    if ($member)
    {
        $req = $smcFunc['db_query']('', 'SELECT id_member, real_name FROM {db_prefix}members WHERE id_member = {int:member}', array('member' => $member));
        $context['bsw_member'] = $smcFunc['db_fetch_assoc']($req);
        $smcFunc['db_free_result']($req);
        $where[] = 'r.id_editor = {int:member}';
        $params['member'] = $member;
        if ($context['bsw_member'])
            $context['page_title'] = sprintf($txt['bsw_recent_by'], $context['bsw_member']['real_name']);
    }
    $from = '
                INNER JOIN {db_prefix}messages AS m ON (m.id_msg = w.id_msg AND m.approved = {int:yes})
                INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic AND t.approved = {int:yes})
                INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)';
    if ($sa === 'recent')
        $sql = 'SELECT r.id_msg, r.version, r.created_at AS updated_at, r.edit_summary, r.hidden, r.minor, r.id_editor, m.id_topic, m.subject, b.id_board, b.name AS board_name, mem.real_name AS editor_name
            FROM {db_prefix}bswiki_revisions AS r
                INNER JOIN {db_prefix}bswiki_posts AS w ON (w.id_msg = r.id_msg AND w.wiki_enabled = {int:yes})' . $from . '
                LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = r.id_editor)
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY r.created_at DESC, r.id_revision DESC';
    else
        $sql = 'SELECT w.id_msg, w.version, w.edited_at AS updated_at, w.protected, w.contributors, w.last_editor AS id_editor, m.id_topic, m.subject, b.id_board, b.name AS board_name, mem.real_name AS editor_name
            FROM {db_prefix}bswiki_posts AS w' . $from . ($sa === 'watching' ? '
                INNER JOIN {db_prefix}bswiki_watch AS x ON (x.id_msg = w.id_msg AND x.id_member = {int:me})' : '') . '
                LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = w.last_editor)
            WHERE w.wiki_enabled = {int:yes} AND ' . implode(' AND ', $where) . '
            ORDER BY w.edited_at DESC, w.id_msg DESC';
    $req = $smcFunc['db_query']('', $sql . ' LIMIT 31 OFFSET {int:start}', $params);
    $rows = array();
    while ($row = $smcFunc['db_fetch_assoc']($req)) $rows[] = $row;
    $smcFunc['db_free_result']($req);
    $context['bsw_has_more'] = count($rows) > 30;
    $context['bsw_rows'] = array_slice($rows, 0, 30);
    $context['sub_template'] = 'bswiki_index';
}

/* =========================================================================
 * Upkeep: purge history of deleted posts, trim old revisions
 * ====================================================================== */

/** History whose post no longer exists (deleted permanently, not recycled). Returns rows removed. */
function BSW_purge_orphans()
{
    global $smcFunc;
    $req = $smcFunc['db_query']('', 'SELECT w.id_msg FROM {db_prefix}bswiki_posts AS w LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = w.id_msg) WHERE m.id_msg IS NULL LIMIT 500', array());
    $gone = array();
    while ($row = $smcFunc['db_fetch_assoc']($req)) $gone[] = (int) $row['id_msg'];
    $smcFunc['db_free_result']($req);
    $req = $smcFunc['db_query']('', 'SELECT DISTINCT r.id_msg FROM {db_prefix}bswiki_revisions AS r LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = r.id_msg) WHERE m.id_msg IS NULL LIMIT 500', array());
    while ($row = $smcFunc['db_fetch_assoc']($req)) $gone[] = (int) $row['id_msg'];
    $smcFunc['db_free_result']($req);
    $gone = array_values(array_unique($gone));
    if (!$gone) return 0;
    foreach (array('bswiki_revisions', 'bswiki_posts', 'bswiki_watch') as $table)
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $table . ' WHERE id_msg IN ({array_int:ids})', array('ids' => $gone));
    return count($gone);
}

/** Keeps the newest N revisions of each wiki (never the current one). 0 keeps everything. */
function BSW_trim_revisions()
{
    global $smcFunc;
    $keep = BSW_settings()['keep'];
    if ($keep < 1) return 0;
    $req = $smcFunc['db_query']('', 'SELECT id_msg FROM {db_prefix}bswiki_revisions GROUP BY id_msg HAVING COUNT(*) > {int:keep} LIMIT 200', array('keep' => $keep));
    $msgs = array();
    while ($row = $smcFunc['db_fetch_assoc']($req)) $msgs[] = (int) $row['id_msg'];
    $smcFunc['db_free_result']($req);
    $removed = 0;
    foreach ($msgs as $msg)
    {
        $req = $smcFunc['db_query']('', 'SELECT id_revision FROM {db_prefix}bswiki_revisions WHERE id_msg = {int:m} ORDER BY version DESC LIMIT 100000 OFFSET {int:keep}', array('m' => $msg, 'keep' => $keep));
        $ids = array();
        while ($row = $smcFunc['db_fetch_assoc']($req)) $ids[] = (int) $row['id_revision'];
        $smcFunc['db_free_result']($req);
        if ($ids)
        {
            $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bswiki_revisions WHERE id_revision IN ({array_int:ids})', array('ids' => $ids));
            $removed += count($ids);
        }
    }
    return $removed;
}

/* =========================================================================
 * Line and word diff (longest common subsequence)
 * ====================================================================== */

/** Returns rows of array(type, old, new) with type equal|del|ins|change; changed lines carry word-level HTML. */
function BSW_diff($old, $new)
{
    $a = preg_split('/\R/u', $old);
    $b = preg_split('/\R/u', $new);
    $ops = BSW_lcs_ops($a, $b, 1500);
    if ($ops === null)
        return array(array('big', $old, $new));
    // Pair adjacent deletions and insertions as changed lines.
    $rows = array();
    $dels = array();
    $ins = array();
    $flush = function () use (&$rows, &$dels, &$ins) {
        $n = max(count($dels), count($ins));
        for ($i = 0; $i < $n; $i++)
        {
            if (isset($dels[$i], $ins[$i]))
            {
                list($o, $nw) = BSW_word_diff($dels[$i], $ins[$i]);
                $rows[] = array('change', $o, $nw);
            }
            elseif (isset($dels[$i])) $rows[] = array('del', htmlspecialchars($dels[$i], ENT_QUOTES, 'UTF-8'), '');
            else $rows[] = array('ins', '', htmlspecialchars($ins[$i], ENT_QUOTES, 'UTF-8'));
        }
        $dels = array();
        $ins = array();
    };
    foreach ($ops as $op)
    {
        if ($op[0] === '=') { $flush(); $e = htmlspecialchars($op[1], ENT_QUOTES, 'UTF-8'); $rows[] = array('equal', $e, $e); }
        elseif ($op[0] === '-') $dels[] = $op[1];
        else $ins[] = $op[1];
    }
    $flush();
    return BSW_fold($rows, 2);
}

/** Replaces long unchanged stretches with array('fold', count) rows, keeping $context lines around each change. */
function BSW_fold($rows, $context)
{
    $n = count($rows);
    $keep = array_fill(0, $n, false);
    foreach ($rows as $i => $r)
        if ($r[0] !== 'equal')
            for ($k = max(0, $i - $context); $k <= min($n - 1, $i + $context); $k++) $keep[$k] = true;
    $out = array();
    $skipped = array();
    // A single line is shorter than the note that would replace it.
    $flush = function () use (&$out, &$skipped) {
        if (count($skipped) === 1) $out[] = $skipped[0];
        elseif ($skipped) $out[] = array('fold', count($skipped), '');
        $skipped = array();
    };
    foreach ($rows as $i => $r)
        if ($keep[$i]) { $flush(); $out[] = $r; }
        else $skipped[] = $r;
    $flush();
    return $out;
}

/** LCS edit script. Returns null when the inputs are too large to compare quickly. */
function BSW_lcs_ops($a, $b, $limit)
{
    // Trim common head and tail first; most edits are small.
    $pre = 0;
    while ($pre < count($a) && $pre < count($b) && $a[$pre] === $b[$pre]) $pre++;
    $suf = 0;
    while ($suf < count($a) - $pre && $suf < count($b) - $pre && $a[count($a) - 1 - $suf] === $b[count($b) - 1 - $suf]) $suf++;
    $ma = array_slice($a, $pre, count($a) - $pre - $suf);
    $mb = array_slice($b, $pre, count($b) - $pre - $suf);
    $n = count($ma);
    $m = count($mb);
    if ($n > $limit || $m > $limit || $n * $m > 2250000) return null;
    $L = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
    for ($i = $n - 1; $i >= 0; $i--)
        for ($j = $m - 1; $j >= 0; $j--)
            $L[$i][$j] = $ma[$i] === $mb[$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
    $ops = array();
    for ($k = 0; $k < $pre; $k++) $ops[] = array('=', $a[$k]);
    $i = 0; $j = 0;
    while ($i < $n && $j < $m)
    {
        if ($ma[$i] === $mb[$j]) { $ops[] = array('=', $ma[$i]); $i++; $j++; }
        elseif ($L[$i + 1][$j] >= $L[$i][$j + 1]) { $ops[] = array('-', $ma[$i]); $i++; }
        else { $ops[] = array('+', $mb[$j]); $j++; }
    }
    for (; $i < $n; $i++) $ops[] = array('-', $ma[$i]);
    for (; $j < $m; $j++) $ops[] = array('+', $mb[$j]);
    for ($k = count($a) - $suf; $k < count($a); $k++) $ops[] = array('=', $a[$k]);
    return $ops;
}

function BSW_word_diff($old, $new)
{
    $split = function ($s) { return preg_split('/(\s+)/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: array(); };
    $ops = BSW_lcs_ops($split($old), $split($new), 400);
    $e = function ($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
    if ($ops === null) return array('<del>' . $e($old) . '</del>', '<ins>' . $e($new) . '</ins>');
    $o = '';
    $n = '';
    foreach ($ops as $op)
    {
        if ($op[0] === '=') { $o .= $e($op[1]); $n .= $e($op[1]); }
        elseif ($op[0] === '-') $o .= '<del>' . $e($op[1]) . '</del>';
        else $n .= '<ins>' . $e($op[1]) . '</ins>';
    }
    return array($o, $n);
}
