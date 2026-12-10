<?php
/**
 * Wiki Posts 1.1.1 for SMF 2.1.x.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF')) die('No direct access');

define('BSW_VERSION', '1.1.1');

function BSW_language()
{
    static $loaded = false;
    if ($loaded) return;
    loadLanguage('BoredSkullWiki', 'english', false);
    loadLanguage('BoredSkullWiki', '', false);
    $loaded = true;
}

function BSW_actions(&$actions)
{
    $actions['bswiki'] = array('BoredSkullWiki.php', 'BSW_dispatch');
}

function BSW_admin_tab(&$subActions)
{
    global $context, $txt;
    BSW_language();
    $txt['bswiki'] = $txt['bsw_title'];
    $subActions['bswiki'] = 'BSW_admin';
    if (isset($context['admin_menu_name']))
        $context[$context['admin_menu_name']]['tab_data']['tabs']['bswiki'] = array('label' => $txt['bsw_title'], 'description' => $txt['bsw_desc']);
}

function BSW_admin_areas(&$areas)
{
    global $txt;
    BSW_language();
    $txt['bswiki'] = $txt['bsw_title'];
    if (isset($areas['config']['areas']['modsettings']))
        $areas['config']['areas']['modsettings']['subsections']['bswiki'] = array($txt['bswiki']);
}

function BSW_credits()
{
    global $context, $txt;
    BSW_language();
    $context['credits_modifications'][] = sprintf($txt['bsw_credits'], BSW_VERSION);
}

function BSW_load_theme()
{
    if (!empty($GLOBALS['modSettings']['bsw_enabled']))
        loadCSSFile('bswiki.css', array('minimize' => true, 'default_theme' => true), 'bswiki_css');
}

function BSW_text($key)
{
    global $txt;
    BSW_language();
    return $txt['bsw_' . $key];
}

// Require normal board permission; moderated/muted members cannot bypass posting controls.
function BSW_board_write($post)
{
    global $user_info, $board, $modSettings;
    if (!empty($user_info['is_guest']) || empty($user_info['id']) || empty($board) || (int) $board !== (int) $post['id_board'] || isset($_SESSION['ban']['cannot_post']) || (!empty($modSettings['warning_mute']) && (int) ($user_info['warning'] ?? 0) >= (int) $modSettings['warning_mute'])) return false;
    return allowedTo(array('post_reply_any', 'modify_any'));
}

function BSW_moderator($post)
{
    global $board;
    return !empty($board) && (int) $board === (int) $post['id_board'] && allowedTo('moderate_board');
}

function BSW_settings()
{
    global $modSettings;
    return array(
        'enabled' => !empty($modSettings['bsw_enabled']),
        'creator_groups' => isset($modSettings['bsw_creators']) ? (string) $modSettings['bsw_creators'] : '1',
        'editor_groups' => isset($modSettings['bsw_editors']) ? (string) $modSettings['bsw_editors'] : '1',
        // 0 none, 1 personal message (1.0.x behaviour), 2 alert, 3 both
        'notify' => isset($modSettings['bsw_notify']) ? max(0, min(3, (int) $modSettings['bsw_notify'])) : 1,
        'keep' => max(0, (int) ($modSettings['bsw_keep'] ?? 0)),
        'autowatch' => !empty($modSettings['bsw_autowatch']),
    );
}

function BSW_group_allowed($csv)
{
    global $user_info;
    if (!empty($user_info['is_guest'])) return false;
    if (allowedTo('admin_forum')) return true;
    $groups = array_map('intval', isset($user_info['groups']) && is_array($user_info['groups']) ? $user_info['groups'] : array());
    $allowed = array_map('intval', array_filter(explode(',', $csv), 'strlen'));
    return count(array_intersect($groups, $allowed)) > 0;
}

function BSW_can_create($post)
{
    global $user_info;
    $s = BSW_settings();
    if (!$s['enabled'] || !BSW_board_write($post) || (!BSW_group_allowed($s['creator_groups']) && !BSW_moderator($post)) || empty($post['approved'])) return false;
    if (empty($post['id_member']) || empty($post['id_topic']) || empty($post['topic_approved']) || (!empty($post['locked']) && !BSW_moderator($post))) return false;
    return (int) $post['id_member'] === (int) $user_info['id'] || BSW_moderator($post);
}

function BSW_can_edit($post)
{
    $s = BSW_settings();
    if (!$s['enabled'] || !BSW_board_write($post) || empty($post['wiki_enabled']) || empty($post['approved']) || empty($post['topic_approved'])) return false;
    if (!empty($post['locked']) && !BSW_moderator($post)) return false;
    if (!BSW_group_allowed($s['editor_groups']) && !BSW_moderator($post)) return false;
    $can = true;
    call_integration_hook('integrate_bswiki_can_edit', array(&$can, $post));
    return !empty($can);
}

function BSW_can_manage($post)
{
    global $user_info;
    if (!BSW_settings()['enabled'] || !BSW_board_write($post) || empty($post['approved']) || empty($post['topic_approved'])) return false;
    if (!empty($post['locked']) && !BSW_moderator($post)) return false;
    return (int) $post['id_member'] === (int) $user_info['id'] || BSW_moderator($post);
}

function BSW_has_drift($post)
{
    if (empty($post['wiki_version'])) return true;
    $last = BSW_revision($post['id_msg'], (int) $post['wiki_version']);
    return !$last || $last['body'] !== $post['body'];
}

function BSW_editor_body($stored)
{
    global $sourcedir;
    require_once($sourcedir . '/Subs-Post.php');
    return un_htmlspecialchars(un_preparsecode((string) $stored));
}

function BSW_prepare_body($raw)
{
    global $smcFunc, $sourcedir, $modSettings;
    require_once($sourcedir . '/Subs-Post.php');
    $max = !empty($modSettings['max_messageLength']) ? (int) $modSettings['max_messageLength'] : 65534;
    if (trim($raw) === '' || $smcFunc['strlen']($raw) > $max)
        fatal_lang_error('bsw_error_length', false);
    if (!allowedTo('bbc_html') && preg_match('~\[html(?:\]|=)~i', $raw)) fatal_lang_error('bsw_error_html', false);
    $body = $smcFunc['htmlspecialchars']($raw, ENT_QUOTES);
    preparsecode($body);
    if (strlen($body) > 65534) fatal_lang_error('bsw_error_length', false);
    if ($smcFunc['htmltrim'](strip_tags(parse_bbc($body, false))) === '')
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
    return $smcFunc['htmlspecialchars']($raw, ENT_QUOTES);
}

function BSW_get_posts($ids)
{
    global $smcFunc;
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) return array();
    $req = $smcFunc['db_query']('', '
        SELECT m.id_msg, m.id_topic, m.id_board, m.id_member, m.poster_name,
               m.subject, m.body, m.approved, t.approved AS topic_approved,
               t.locked, COALESCE(w.wiki_enabled, 0) AS wiki_enabled,
               COALESCE(w.version, 0) AS wiki_version
        FROM {db_prefix}messages AS m
          INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
          LEFT JOIN {db_prefix}bswiki_posts AS w ON (w.id_msg = m.id_msg)
        WHERE m.id_msg IN ({array_int:msgs})', array('msgs' => $ids));
    $rows = array();
    while ($row = $smcFunc['db_fetch_assoc']($req)) $rows[(int) $row['id_msg']] = $row;
    $smcFunc['db_free_result']($req);
    return $rows;
}

function BSW_get_post($id)
{
    $rows = BSW_get_posts(array($id));
    return $rows[(int) $id] ?? false;
}

/** One batch per topic page: wiki state, last editor, contributor count, and whether the viewer watches. */
function BSW_display_list(&$messages, &$posters)
{
    global $context, $smcFunc, $user_info;
    $context['bsw_page_posts'] = BSW_settings()['enabled'] ? BSW_get_posts($messages) : array();
    $wikis = array();
    foreach ($context['bsw_page_posts'] as $id => $p)
        if (!empty($p['wiki_enabled'])) $wikis[] = (int) $id;
    $context['bsw_page_meta'] = array();
    if (!$wikis) return;
    $req = $smcFunc['db_query']('', 'SELECT r.id_msg, COUNT(DISTINCT r.id_editor) AS contributors FROM {db_prefix}bswiki_revisions AS r WHERE r.id_msg IN ({array_int:ids}) GROUP BY r.id_msg', array('ids' => $wikis));
    while ($row = $smcFunc['db_fetch_assoc']($req)) $context['bsw_page_meta'][(int) $row['id_msg']]['contributors'] = (int) $row['contributors'];
    $smcFunc['db_free_result']($req);
    $req = $smcFunc['db_query']('', 'SELECT r.id_msg, r.id_editor, r.created_at, mem.real_name FROM {db_prefix}bswiki_revisions AS r
        INNER JOIN {db_prefix}bswiki_posts AS w ON (w.id_msg = r.id_msg AND w.version = r.version) LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = r.id_editor)
        WHERE r.id_msg IN ({array_int:ids})', array('ids' => $wikis));
    while ($row = $smcFunc['db_fetch_assoc']($req)) $context['bsw_page_meta'][(int) $row['id_msg']] += array('editor' => $row['real_name'], 'editor_id' => (int) $row['id_editor'], 'edited' => (int) $row['created_at']);
    $smcFunc['db_free_result']($req);
    if (empty($user_info['is_guest']))
    {
        $req = $smcFunc['db_query']('', 'SELECT id_msg FROM {db_prefix}bswiki_watch WHERE id_member = {int:me} AND id_msg IN ({array_int:ids})', array('me' => (int) $user_info['id'], 'ids' => $wikis));
        while ($row = $smcFunc['db_fetch_assoc']($req)) $context['bsw_page_meta'][(int) $row['id_msg']]['watching'] = true;
        $smcFunc['db_free_result']($req);
    }
}

function BSW_secure_post($id)
{
    global $board, $topic;
    $post = BSW_get_post($id);
    if (!$post || empty($board) || empty($topic) || (int) $board !== (int) $post['id_board'] || (int) $topic !== (int) $post['id_topic'] || empty($post['approved']) || empty($post['topic_approved']))
        fatal_lang_error('bsw_error_not_found', false);
    return $post;
}

function BSW_display(&$output, &$message, $counter)
{
    global $scripturl, $context, $txt, $user_info;
    if (!BSW_settings()['enabled'] || empty($output['id']) || empty($context['current_topic'])) return;
    $post = isset($context['bsw_page_posts']) ? ($context['bsw_page_posts'][(int) $output['id']] ?? false) : BSW_get_post((int) $output['id']);
    if (!$post || empty($post['approved']) || empty($post['topic_approved'])) return;
    BSW_language();
    $base = $scripturl . '?action=bswiki;topic=' . (int) $post['id_topic'] . '.0;msg=' . (int) $post['id_msg'];
    if (!empty($post['wiki_enabled']))
    {
        $meta = $context['bsw_page_meta'][(int) $post['id_msg']] ?? array();
        $info = sprintf($txt['bsw_banner_version'], (int) $post['wiki_version']);
        if (!empty($meta['editor']))
            $info .= ' · ' . sprintf($txt['bsw_banner_last'], htmlspecialchars(un_htmlspecialchars($meta['editor']), ENT_QUOTES, 'UTF-8'), timeformat((int) $meta['edited']));
        if (!empty($meta['contributors']))
            $info .= ' · ' . sprintf($txt['bsw_banner_contributors'], (int) $meta['contributors']);
        $output['bswiki'] = true;
        $output['body'] = '<div class="information bswiki-banner"><strong>' . $txt['bsw_banner'] . '</strong> · ' . $txt['bsw_banner_desc']
            . '<br><span class="smalltext">' . $info . ' · <a href="' . $scripturl . '?action=bswiki;sa=index">' . $txt['bsw_all_wikis'] . '</a></span></div>' . $output['body'];
        $output['quickbuttons']['bswiki_history'] = array('label' => $txt['bsw_history'], 'href' => $base . ';sa=history', 'icon' => 'modify_button', 'show' => true);
        if (BSW_can_edit($post))
            $output['quickbuttons']['bswiki_edit'] = array('label' => $txt['bsw_edit'], 'href' => $base . ';sa=edit', 'icon' => 'modify_button', 'show' => true);
        // Less frequent actions go in the post's "More" menu, like SMF's own.
        if (empty($user_info['is_guest']))
            $output['quickbuttons']['more']['bswiki_watch'] = array('label' => !empty($meta['watching']) ? $txt['bsw_unwatch'] : $txt['bsw_watch'],
                'href' => $base . ';sa=watch;' . $context['session_var'] . '=' . $context['session_id'], 'icon' => 'notify_button', 'show' => true);
        if (BSW_can_manage($post))
            $output['quickbuttons']['more']['bswiki_toggle'] = array('label' => $txt['bsw_disable'], 'href' => $base . ';sa=toggle', 'icon' => 'lock', 'show' => true);
        // SMF 2.1 calls the Quick Edit button "quickedit"; hide it (and Modify) so nobody edits around the wiki.
        foreach (array('quickedit', 'quick_edit') as $key)
            if (isset($output['quickbuttons'][$key])) $output['quickbuttons'][$key]['show'] = false;
        if (isset($output['quickbuttons']['more']['modify'])) $output['quickbuttons']['more']['modify']['show'] = false;
    }
    elseif (BSW_can_create($post))
        $output['quickbuttons']['more']['bswiki_toggle'] = array('label' => $txt['bsw_enable'], 'href' => $base . ';sa=toggle', 'icon' => 'modify_button', 'show' => true);
}

function BSW_guard_modify(&$columns, &$params, &$msgOptions, &$topicOptions, &$posterOptions, &$messageInts)
{
    if (!BSW_settings()['enabled']) return;
    if (!empty($GLOBALS['bswiki_edit_in_progress']) && (int) $GLOBALS['bswiki_edit_in_progress'] === (int) ($msgOptions['id'] ?? 0)) return;
    $post = BSW_get_post($msgOptions['id'] ?? 0);
    if ($post && !empty($post['wiki_enabled']) && (isset($msgOptions['body']) || isset($msgOptions['subject']))) {
        BSW_language();
        fatal_lang_error('bsw_error_use_editor', false);
    }
}

function BSW_post2_guard(&$errors)
{
    if (!BSW_settings()['enabled']) return;
    if (!empty($_REQUEST['msg']))
    {
        $post = BSW_get_post((int) $_REQUEST['msg']);
        if ($post && !empty($post['wiki_enabled'])) { BSW_language(); fatal_lang_error('bsw_error_use_editor2', false); }
    }
}

/* =========================================================================
 * Settings
 * ====================================================================== */

function BSW_admin()
{
    global $context, $txt, $smcFunc;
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
        updateSettings(array('bsw_enabled' => !empty($_POST['bsw_enabled']) ? 1 : 0,
            'bsw_notify' => max(0, min(3, (int) ($_POST['bsw_notify'] ?? 1))),
            'bsw_keep' => max(0, min(10000, (int) ($_POST['bsw_keep'] ?? 0))),
            'bsw_autowatch' => !empty($_POST['bsw_autowatch']) ? 1 : 0) + $groups);
        $_SESSION['bsw_saved'] = true;
        redirectexit('action=admin;area=modsettings;sa=bswiki');
    }
    if (isset($_POST['bsw_purge']))
    {
        checkSession('post');
        $context['bsw_purged'] = BSW_purge_orphans();
    }
    $req = $smcFunc['db_query']('', 'SELECT id_group, group_name FROM {db_prefix}membergroups WHERE min_posts = {int:no} OR id_group = {int:reg} ORDER BY group_name', array('no' => -1, 'reg' => 0));
    $context['bsw_groups'] = array(array('id_group' => 0, 'group_name' => $txt['bsw_regular_members']));
    while ($row = $smcFunc['db_fetch_assoc']($req)) if ((int) $row['id_group'] !== 0) $context['bsw_groups'][] = $row;
    $smcFunc['db_free_result']($req);
    $context['bsw_settings'] = BSW_settings();
    $context['bsw_saved'] = !empty($_SESSION['bsw_saved']);
    unset($_SESSION['bsw_saved']);
    $context['page_title'] = $txt['bsw_title'];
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
    loadTemplate('BoredSkullWiki');
    $context['robot_no_index'] = true;
    if ($sa === 'index' || $sa === 'recent')
    {
        BSW_index($sa);
        return;
    }
    if (!in_array($sa, array('history', 'compare', 'view'), true) && !empty($user_info['is_guest'])) is_not_guest();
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
        redirectexit('topic=' . (int) $post['id_topic'] . '.0;msg' . $id . '#msg' . $id);
    }
    if ($sa === 'edit' || $sa === 'save')
    {
        if (!BSW_can_edit($post)) fatal_lang_error('bsw_error_permission', false);
        if ($sa === 'save')
        {
            checkSession('post');
            foreach (array('message', 'summary', 'subject') as $k)
                if (isset($_POST[$k]) && !is_string($_POST[$k])) fatal_lang_error('bsw_error_action', false);
            $raw = trim((string) ($_POST['message'] ?? ''));
            $summary = trim((string) ($_POST['summary'] ?? ''));
            $rawSubject = isset($_POST['subject']) ? (string) $_POST['subject'] : un_htmlspecialchars($post['subject']);
            $expected = (int) ($_POST['version'] ?? -1);
            if ($smcFunc['strlen']($summary) > 200) fatal_lang_error('bsw_error_summary', false);
            $body = BSW_prepare_body($raw);
            $subject = BSW_prepare_subject($rawSubject);
            $draft = array('message' => $raw, 'summary' => $summary, 'subject' => $rawSubject, 'version' => $expected);
            if (isset($_POST['preview']))
            {
                // Preview: nothing is saved; the editor reopens with the text as typed.
                $html = parse_bbc($body, true);
                censorText($html);
                $context['bsw_preview_html'] = $html;
                $context['bsw_draft'] = $draft;
                $context['sub_template'] = 'bswiki_editor';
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
                $context['sub_template'] = 'bswiki_editor';
                return;
            }
            BSW_save($post, $body, $summary, $expected, $subject);
            redirectexit('topic=' . (int) $post['id_topic'] . '.0;msg' . $id . '#msg' . $id);
        }
        if (BSW_has_drift($post)) fatal_lang_error('bsw_error_drift', false);
        $context['sub_template'] = 'bswiki_editor';
        return;
    }
    if ($sa === 'history' || $sa === 'compare')
    {
        $req = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}bswiki_revisions WHERE id_msg = {int:msg}', array('msg' => $id));
        list ($total) = $smcFunc['db_fetch_row']($req);
        $smcFunc['db_free_result']($req);
        $start = max(0, (int) ($_GET['start'] ?? 0));
        $start = min($start - ($start % 50), max(0, (int) $total - 1 - (((int) $total - 1) % 50)));
        // One extra row so the last revision on a page can still be compared with the one before it.
        $req = $smcFunc['db_query']('', 'SELECT r.id_revision, r.version, r.id_editor, r.created_at, r.edit_summary, r.hidden, m.real_name AS editor_name
            FROM {db_prefix}bswiki_revisions AS r LEFT JOIN {db_prefix}members AS m ON (m.id_member = r.id_editor)
            WHERE r.id_msg = {int:msg} ORDER BY r.version DESC LIMIT 51 OFFSET {int:start}', array('msg' => $id, 'start' => $start));
        $rows = array(); while ($row = $smcFunc['db_fetch_assoc']($req)) $rows[] = $row;
        $smcFunc['db_free_result']($req);
        $context['bsw_next_older'] = $rows[50] ?? null;
        $context['bsw_revisions'] = array_slice($rows, 0, 50);
        $context['bsw_total'] = (int) $total;
        $context['bsw_page_index'] = constructPageIndex($context['bsw_base'] . ';sa=history', $start, (int) $total, 50);
        $context['bsw_start'] = $start;
        $context['bsw_can_restore'] = BSW_can_manage($post) && BSW_can_edit($post);
        if ($sa === 'compare')
        {
            // Any two versions, in either order: the older one is always on the left.
            $a = (int) ($_GET['old'] ?? 0);
            $b = (int) ($_GET['new'] ?? 0);
            if ($a === $b) fatal_lang_error('bsw_error_same', false);
            $one = BSW_revision($id, min($a, $b));
            $two = BSW_revision($id, max($a, $b));
            if (!$one || !$two) fatal_lang_error('bsw_error_revision', false);
            if ((!empty($one['hidden']) || !empty($two['hidden'])) && !$context['bsw_is_mod']) fatal_lang_error('bsw_error_hidden', false);
            $context['bsw_compare'] = array($one, $two);
            $context['bsw_diff'] = BSW_diff(BSW_editor_body($one['body']), BSW_editor_body($two['body']));
            $context['sub_template'] = 'bswiki_compare';
        }
        else $context['sub_template'] = 'bswiki_history';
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
        $req = $smcFunc['db_query']('', 'SELECT real_name FROM {db_prefix}members WHERE id_member = {int:m}', array('m' => (int) $rev['id_editor']));
        $row = $smcFunc['db_fetch_assoc']($req);
        $smcFunc['db_free_result']($req);
        $context['bsw_revision']['editor_name'] = $row['real_name'] ?? null;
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
            redirectexit('topic=' . (int) $post['id_topic'] . '.0;msg' . $id . '#msg' . $id);
        }
        if (BSW_has_drift($post)) fatal_lang_error('bsw_error_drift', false);
        $context['bsw_revision'] = $revision;
        $context['sub_template'] = 'bswiki_restore';
        return;
    }
    fatal_lang_error('bsw_error_action', false);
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
        else
        {
            // Unique key on id_msg: a second "first enable" at the same moment fails here instead of duplicating.
            $smcFunc['db_insert']('ignore', '{db_prefix}bswiki_posts', array('id_msg' => 'int', 'wiki_enabled' => 'int', 'version' => 'int', 'created_by' => 'int', 'updated_at' => 'int'),
                array($id, 1, 1, (int) $user_info['id'], time()), array('id_msg'));
            if (!$smcFunc['db_affected_rows']()) { $smcFunc['db_transaction']('rollback'); fatal_lang_error('bsw_error_stale', false); }
            BSW_add_revision($id, 1, $user_info['id'], $fresh['subject'], $fresh['body'], BSW_text('revision_enabled'));
        }
        $smcFunc['db_transaction']('commit');
    }
    catch (Throwable $e)
    {
        $smcFunc['db_transaction']('rollback');
        throw $e;
    }
    redirectexit('topic=' . (int) $post['id_topic'] . '.0;msg' . $id . '#msg' . $id);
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

function BSW_add_revision($msg, $version, $editor, $subject, $body, $summary)
{
    global $smcFunc;
    $smcFunc['db_insert']('', '{db_prefix}bswiki_revisions',
        array('id_msg' => 'int', 'version' => 'int', 'id_editor' => 'int', 'created_at' => 'int', 'subject' => 'string-255', 'body' => 'string', 'edit_summary' => 'string-200', 'hidden' => 'int', 'hidden_by' => 'int'),
        array((int) $msg, (int) $version, (int) $editor, time(), $subject, $body, $summary, 0, 0), array('id_revision'));
}

function BSW_revision($msg, $version)
{
    global $smcFunc;
    $req = $smcFunc['db_query']('', 'SELECT id_revision, version, id_editor, created_at, subject, body, edit_summary, hidden
        FROM {db_prefix}bswiki_revisions WHERE id_msg = {int:msg} AND version = {int:version} LIMIT 1',
        array('msg' => (int) $msg, 'version' => (int) $version));
    $row = $smcFunc['db_fetch_assoc']($req);
    $smcFunc['db_free_result']($req);
    return $row ?: false;
}

function BSW_save($post, $body, $summary, $expected, $subject = null, $restore = false)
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
            fatal_lang_error('bsw_error_drift', false);
        }
        if ($restore && !allowedTo('bbc_html') && preg_match('~\[html(?:\]|=)~i', $body)) {
            $smcFunc['db_transaction']('rollback');
            fatal_lang_error('bsw_error_html_restore', false);
        }
        $subject = $subject === null ? $fresh['subject'] : $subject;
        if ($fresh['body'] === $body && $fresh['subject'] === $subject) { $smcFunc['db_transaction']('commit'); return; }
        require_once($sourcedir . '/Subs-Post.php');
        $safe_summary = $smcFunc['htmlspecialchars']($summary, ENT_QUOTES);
        if (strlen($safe_summary) > 255) { $smcFunc['db_transaction']('rollback'); fatal_lang_error('bsw_error_summary_storage', false); }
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
        BSW_add_revision($post['id_msg'], $next, $user_info['id'], $saved['subject'], $saved['body'], $summary);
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
        BSAPI_event('wiki.edited', array('board' => (int) $post['id_board'], 'post' => array('id' => (int) $post['id_msg'], 'topic' => (int) $post['id_topic'], 'subject' => un_htmlspecialchars($saved['subject']),
            'url' => $GLOBALS['scripturl'] . '?topic=' . (int) $post['id_topic'] . '.0;msg' . (int) $post['id_msg'] . '#msg' . (int) $post['id_msg']), 'version' => $next, 'member' => array('id' => (int) $user_info['id'], 'name' => $user_info['name'])));
    try { BSW_notify($post, $saved, $safe_summary, $next); }
    catch (Throwable $e) { log_error('Wiki Posts notification failed: ' . $e->getMessage(), 'general'); }
}

/* =========================================================================
 * Notifications: author (PM and/or alert) and watchers (alert)
 * ====================================================================== */

function BSW_notify($post, $saved, $safe_summary, $version)
{
    global $sourcedir, $user_info, $smcFunc, $board_info;
    $s = BSW_settings();
    $author = (int) $post['id_member'];
    $me = (int) $user_info['id'];
    if (($s['notify'] & 1) && $author > 0 && $author !== $me)
    {
        require_once($sourcedir . '/Subs-Post.php');
        $subject = sprintf(BSW_text('pm_subject'), $post['subject']);
        $safe_name = str_replace(array('[', ']'), array('&#91;', '&#93;'), $user_info['name']);
        $safe_sum = str_replace(array('[', ']'), array('&#91;', '&#93;'), $safe_summary);
        $message = sprintf(BSW_text('pm_body'), '[b]' . $safe_name . '[/b]') . "\n\n" .
            ($safe_sum !== '' ? BSW_text('summary') . ': ' . $safe_sum . "\n\n" : '') .
            '[url=' . $GLOBALS['scripturl'] . '?topic=' . (int) $post['id_topic'] . '.0;msg' . (int) $post['id_msg'] . '#msg' . (int) $post['id_msg'] . ']' . BSW_text('pm_view') . '[/url]';
        sendpm(array('to' => array($author), 'bcc' => array()), $subject, $message, true);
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
    $req = $smcFunc['db_query']('', 'SELECT id_member, id_group, id_post_group, additional_groups FROM {db_prefix}members WHERE id_member IN ({array_int:ids})', array('ids' => $to));
    $visible = array();
    list ($allowed, $denied) = BSW_board_groups((int) $post['id_board']);
    while ($row = $smcFunc['db_fetch_assoc']($req))
    {
        // Same groups SMF uses for board access: primary, post-count and additional.
        $groups = array_merge(array((int) $row['id_group'], (int) $row['id_post_group']), array_map('intval', array_filter(explode(',', (string) $row['additional_groups']), 'strlen')));
        if (in_array(1, $groups, true) || (array_intersect($groups, $allowed) && !array_intersect($groups, $denied))) $visible[] = (int) $row['id_member'];
    }
    $smcFunc['db_free_result']($req);
    if (!$visible) return;
    $rows = array();
    foreach ($visible as $m)
        $rows[] = array(time(), $m, $me, $user_info['name'], 'bswiki', (int) $post['id_msg'], 'edited', 0, json_encode(array('subject' => un_htmlspecialchars($saved['subject']), 'topic' => (int) $post['id_topic'], 'version' => $version)));
    $smcFunc['db_insert']('insert', '{db_prefix}user_alerts', array('alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string',
        'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string'), $rows, array('id_alert'));
    updateMemberData($visible, array('alerts' => '+'));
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

/** integrate_fetch_alerts */
function BSW_fetch_alerts(&$alerts, &$formats)
{
    global $scripturl;
    $found = false;
    foreach ($alerts as $id => $a)
        if (($a['content_type'] ?? '') === 'bswiki')
        {
            if (!$found) BSW_language();
            $found = true;
            $url = $scripturl . '?topic=' . (int) ($a['extra']['topic'] ?? 0) . '.0;msg' . (int) $a['content_id'] . '#msg' . (int) $a['content_id'];
            $alerts[$id]['extra']['content_link'] = '<a href="' . $url . '">' . htmlspecialchars((string) ($a['extra']['subject'] ?? ''), ENT_QUOTES, 'UTF-8') . '</a>';
            $alerts[$id]['extra']['content_url'] = $url;
        }
}

/** integrate_bsar_triggers */
function BSW_bsar_triggers(&$types)
{
    global $txt;
    BSW_language();
    if (!isset($types['bswiki_edited'])) $types['bswiki_edited'] = $txt['bsw_bsar_edited'];
}

/* =========================================================================
 * Wiki index and recent changes (only boards the visitor can see)
 * ====================================================================== */

function BSW_index($sa)
{
    global $context, $smcFunc, $txt;
    $start = max(0, (int) ($_GET['start'] ?? 0));
    $context['page_title'] = $sa === 'recent' ? $txt['bsw_recent'] : $txt['bsw_all_wikis'];
    $context['linktree'][] = array('name' => $context['page_title']);
    $context['bsw_tab'] = $sa;
    $context['bsw_start'] = $start;
    global $modSettings;
    $rows = array();
    // Recycled wikis aren't wikis any more as far as the lists are concerned.
    $recycle = !empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']) ? (int) $modSettings['recycle_board'] : 0;
    if ($sa === 'index')
        $req = $smcFunc['db_query']('', 'SELECT w.id_msg, w.version, w.updated_at, m.id_topic, m.subject, b.id_board, b.name AS board_name, mem.real_name AS editor_name, r.id_editor
            FROM {db_prefix}bswiki_posts AS w
                INNER JOIN {db_prefix}messages AS m ON (m.id_msg = w.id_msg AND m.approved = {int:yes})
                INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic AND t.approved = {int:yes})
                INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
                LEFT JOIN {db_prefix}bswiki_revisions AS r ON (r.id_msg = w.id_msg AND r.version = w.version)
                LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = r.id_editor)
            WHERE w.wiki_enabled = {int:yes} AND {query_see_board} AND b.id_board != {int:recycle}
            ORDER BY w.updated_at DESC LIMIT 31 OFFSET {int:start}', array('yes' => 1, 'start' => $start, 'recycle' => $recycle));
    else
        $req = $smcFunc['db_query']('', 'SELECT r.id_msg, r.version, r.created_at AS updated_at, r.edit_summary, r.hidden, m.id_topic, m.subject, b.id_board, b.name AS board_name, mem.real_name AS editor_name, r.id_editor
            FROM {db_prefix}bswiki_revisions AS r
                INNER JOIN {db_prefix}bswiki_posts AS w ON (w.id_msg = r.id_msg AND w.wiki_enabled = {int:yes})
                INNER JOIN {db_prefix}messages AS m ON (m.id_msg = r.id_msg AND m.approved = {int:yes})
                INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic AND t.approved = {int:yes})
                INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
                LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = r.id_editor)
            WHERE {query_see_board} AND b.id_board != {int:recycle}
            ORDER BY r.created_at DESC, r.id_revision DESC LIMIT 31 OFFSET {int:start}', array('yes' => 1, 'start' => $start, 'recycle' => $recycle));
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

/** integrate_daily_maintenance */
function BSW_daily()
{
    BSW_purge_orphans();
    BSW_trim_revisions();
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
    $skipped = 0;
    foreach ($rows as $i => $r)
    {
        if ($keep[$i]) { if ($skipped) { $out[] = array('fold', $skipped, ''); $skipped = 0; } $out[] = $r; }
        else $skipped++;
    }
    if ($skipped) $out[] = array('fold', $skipped, '');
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
