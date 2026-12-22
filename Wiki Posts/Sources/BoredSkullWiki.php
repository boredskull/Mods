<?php
/**
 * Wiki Posts 1.2.0 for SMF 2.1.x: the hooks. The pages themselves are in BoredSkullWikiPages.php,
 * which is only loaded when one of them is opened.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF')) die('No direct access');

define('BSW_VERSION', '1.2.0');

function BSW_language()
{
    static $loaded = false;
    if ($loaded) return;
    loadLanguage('BoredSkullWiki', 'english', false);
    loadLanguage('BoredSkullWiki', '', false);
    $loaded = true;
}

function BSW_pages()
{
    require_once(__DIR__ . '/BoredSkullWikiPages.php');
}

/* =========================================================================
 * Text
 * ====================================================================== */

/** Emoji kept as codes (a database without utf8mb4) back to real ones. */
function BSW_emoji($text)
{
    return preg_replace_callback('~&#(\d{4,7});~', function ($m) { return mb_chr((int) $m[1], 'UTF-8') ?: $m[0]; }, (string) $text);
}

/** HTML-escaped text (a subject, a name, a post) to what was typed. */
function BSW_plain($escaped)
{
    return un_htmlspecialchars(BSW_emoji($escaped));
}

/** Plain text to HTML. */
function BSW_show($raw)
{
    return htmlspecialchars(BSW_emoji($raw), ENT_QUOTES, 'UTF-8');
}

/** "1 version", "7 versions". */
function BSW_count($n, $key)
{
    global $txt;
    BSW_language();
    return sprintf($txt['bsw_' . $key . ((int) $n === 1 ? '_1' : '')], (int) $n);
}

/* =========================================================================
 * Settings and permissions
 * ====================================================================== */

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
        'minor' => !empty($modSettings['bsw_minor']),
        'badge' => !empty($modSettings['bsw_badge']),
        // Empty: new wikis can be made on every board.
        'boards' => array_values(array_filter(array_map('intval', explode(',', (string) ($modSettings['bsw_boards'] ?? ''))))),
    );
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

function BSW_group_allowed($csv)
{
    global $user_info;
    if (!empty($user_info['is_guest'])) return false;
    if (allowedTo('admin_forum')) return true;
    $groups = array_map('intval', isset($user_info['groups']) && is_array($user_info['groups']) ? $user_info['groups'] : array());
    $allowed = array_map('intval', array_filter(explode(',', $csv), 'strlen'));
    return count(array_intersect($groups, $allowed)) > 0;
}

/** May the viewer make wikis on this board at all? */
function BSW_can_start($board)
{
    $s = BSW_settings();
    $post = array('id_board' => (int) $board);
    return $s['enabled'] && (!$s['boards'] || in_array((int) $board, $s['boards'], true)) && BSW_board_write($post)
        && (BSW_group_allowed($s['creator_groups']) || BSW_moderator($post));
}

function BSW_can_create($post)
{
    global $user_info;
    if (empty($post['approved']) || empty($post['id_member']) || empty($post['id_topic']) || empty($post['topic_approved']) || !BSW_can_start($post['id_board'])) return false;
    if (!empty($post['locked']) && !BSW_moderator($post)) return false;
    return (int) $post['id_member'] === (int) $user_info['id'] || BSW_moderator($post);
}

function BSW_can_edit($post)
{
    global $user_info;
    $s = BSW_settings();
    if (!$s['enabled'] || !BSW_board_write($post) || empty($post['wiki_enabled']) || empty($post['approved']) || empty($post['topic_approved'])) return false;
    $owner = BSW_moderator($post);
    if (!empty($post['locked']) && !$owner) return false;
    // Your own post stays yours to edit, whatever group you are in.
    $owner = $owner || (int) $post['id_member'] === (int) $user_info['id'];
    if (!$owner && (!empty($post['protected']) || !BSW_group_allowed($s['editor_groups']))) return false;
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

function BSW_get_posts($ids)
{
    global $smcFunc;
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) return array();
    $req = $smcFunc['db_query']('', '
        SELECT m.id_msg, m.id_topic, m.id_board, m.id_member, m.poster_name,
               m.subject, m.body, m.approved, t.approved AS topic_approved,
               t.locked, COALESCE(w.wiki_enabled, 0) AS wiki_enabled,
               COALESCE(w.version, 0) AS wiki_version, COALESCE(w.protected, 0) AS protected,
               w.editing_by, w.editing_at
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

/* =========================================================================
 * Topics and boards
 * ====================================================================== */

/** integrate_query_message: everything a topic page needs comes along with SMF's own query for its posts. */
function BSW_query_message(&$selects, &$tables, &$parameters)
{
    global $user_info;
    if (!BSW_settings()['enabled']) return;
    $selects[] = 'bsw.bsw_version, bsw.bsw_protected, bsw.bsw_contributors, bsw.bsw_editor_id, bsw.bsw_edited, bsw.bsw_editor, bsw.bsw_watching';
    $tables[] = 'LEFT JOIN (
            SELECT bw.id_msg AS bsw_msg, bw.version AS bsw_version, bw.protected AS bsw_protected, bw.contributors AS bsw_contributors, bw.last_editor AS bsw_editor_id,
                bw.edited_at AS bsw_edited, bmem.real_name AS bsw_editor, bwatch.id_member AS bsw_watching
            FROM {db_prefix}bswiki_posts AS bw
                LEFT JOIN {db_prefix}members AS bmem ON (bmem.id_member = bw.last_editor)
                LEFT JOIN {db_prefix}bswiki_watch AS bwatch ON (bwatch.id_msg = bw.id_msg AND bwatch.id_member = {int:bsw_me})
            WHERE bw.wiki_enabled = 1
        ) AS bsw ON (bsw.bsw_msg = {db_prefix}messages.id_msg)';
    $parameters['bsw_me'] = (int) $user_info['id'];
}

/** integrate_prepare_display_context */
function BSW_display(&$output, &$message, $counter)
{
    global $scripturl, $context, $txt, $user_info;
    if (empty($output['id']) || empty($context['current_topic']) || empty($message['approved']) || !array_key_exists('bsw_version', $message)) return;
    $wiki = $message['bsw_version'] !== null;
    if (!$wiki && !empty($user_info['is_guest'])) return;
    $post = array('id_msg' => (int) $output['id'], 'id_topic' => (int) $context['current_topic'], 'id_board' => (int) $context['current_board'], 'id_member' => (int) $message['id_member'],
        'approved' => 1, 'topic_approved' => !empty($context['topicinfo']['approved']), 'locked' => !empty($context['topicinfo']['locked']),
        'wiki_enabled' => $wiki ? 1 : 0, 'wiki_version' => (int) $message['bsw_version'], 'protected' => !empty($message['bsw_protected']));
    if (!$post['topic_approved']) return;
    $base = $scripturl . '?action=bswiki;topic=' . $post['id_topic'] . '.0;msg=' . $post['id_msg'];
    if (!$wiki)
    {
        if (!BSW_can_create($post)) return;
        BSW_language();
        $output['quickbuttons']['more']['bswiki_toggle'] = array('label' => $txt['bsw_enable'], 'href' => $base . ';sa=toggle', 'icon' => 'modify_button', 'show' => true);
        return;
    }
    BSW_language();
    $canEdit = BSW_can_edit($post);
    $info = array('<a href="' . $base . ';sa=history">' . sprintf($txt['bsw_banner_version'], $post['wiki_version']) . '</a>');
    if (!empty($message['bsw_editor']))
        $info[] = sprintf($txt['bsw_banner_last'], $message['bsw_editor'], timeformat((int) $message['bsw_edited']));
    if (!empty($message['bsw_contributors']))
        $info[] = '<a href="' . $base . ';sa=contributors">' . BSW_count($message['bsw_contributors'], 'banner_contributors') . '</a>';
    $info[] = '<a href="' . $scripturl . '?action=bswiki;sa=index">' . $txt['bsw_all_wikis'] . '</a>';
    $output['bswiki'] = true;
    $output['body'] = '<div class="information bswiki-banner" style="border-top: 1px solid rgba(127, 127, 127, .35);"><strong>' . $txt['bsw_banner'] . '</strong> · '
        . (!empty($post['protected']) ? '🔒 ' . $txt['bsw_banner_protected'] : ($canEdit ? $txt['bsw_banner_you'] : $txt['bsw_banner_desc']))
        . '<br><span class="smalltext">' . implode(' · ', $info) . '</span></div>' . $output['body'];

    // SMF 2.1 calls the Quick Edit button "quickedit"; hide it (and Modify) so nobody edits around the wiki.
    foreach (array('quickedit', 'quick_edit') as $key)
        if (isset($output['quickbuttons'][$key])) $output['quickbuttons'][$key]['show'] = false;
    if (isset($output['quickbuttons']['more']['modify'])) $output['quickbuttons']['more']['modify']['show'] = false;

    // Edit and history sit in front of the "More" menu; what is needed less often goes inside it.
    $more = $output['quickbuttons']['more'] ?? array();
    unset($output['quickbuttons']['more']);
    if ($canEdit)
        $output['quickbuttons']['bswiki_edit'] = array('label' => $txt['bsw_edit'], 'href' => $base . ';sa=edit', 'icon' => 'modify_button', 'show' => true);
    $output['quickbuttons']['bswiki_history'] = array('label' => $txt['bsw_history'], 'href' => $base . ';sa=history', 'icon' => 'replies', 'show' => true);
    $session = ';' . $context['session_var'] . '=' . $context['session_id'];
    if (empty($user_info['is_guest']))
        $more['bswiki_watch'] = array('label' => !empty($message['bsw_watching']) ? $txt['bsw_unwatch'] : $txt['bsw_watch'], 'href' => $base . ';sa=watch' . $session, 'icon' => 'notify_button', 'show' => true);
    if (BSW_can_manage($post))
    {
        $more['bswiki_protect'] = array('label' => !empty($post['protected']) ? $txt['bsw_unprotect'] : $txt['bsw_protect'], 'href' => $base . ';sa=protect' . $session, 'icon' => 'lock', 'show' => true);
        $more['bswiki_toggle'] = array('label' => $txt['bsw_disable'], 'href' => $base . ';sa=toggle', 'icon' => 'modify_button', 'show' => true);
    }
    $output['quickbuttons']['more'] = $more;
}

/** integrate_message_index: is the first post of each topic a wiki? Part of SMF's own query. */
function BSW_message_index(&$selects, &$tables, &$parameters, &$wheres, &$ids, &$topicWheres)
{
    $s = BSW_settings();
    if ($s['enabled'] && $s['badge'])
        $selects[] = '(SELECT bsw.version FROM {db_prefix}bswiki_posts AS bsw WHERE bsw.id_msg = t.id_first_msg AND bsw.wiki_enabled = 1) AS bsw_wiki';
}

/** integrate_messageindex_buttons: the topics are ready by now. */
function BSW_message_index_badges(&$buttons)
{
    global $context, $txt;
    foreach ($context['topics'] ?? array() as $id => $topic)
        if (!empty($topic['bsw_wiki']) && isset($topic['first_post']['link']))
        {
            BSW_language();
            $context['topics'][$id]['first_post']['link'] .= ' <span class="smalltext" title="' . $txt['bsw_banner_desc'] . '">' . $txt['bsw_badge'] . '</span>';
        }
}

/* =========================================================================
 * Posting: "make this a wiki" on the form, and no way round the wiki editor
 * ====================================================================== */

/** integrate_post_start: "Modify" on a wiki post, from wherever it was pressed, is the wiki editor. */
function BSW_post_start()
{
    if (!BSW_settings()['enabled'] || empty($_REQUEST['msg']) || isset($_REQUEST['quote'])) return;
    $post = BSW_get_post((int) $_REQUEST['msg']);
    if (!$post || empty($post['wiki_enabled'])) return;
    if (BSW_can_edit($post))
        redirectexit('action=bswiki;topic=' . (int) $post['id_topic'] . '.0;msg=' . (int) $post['id_msg'] . ';sa=edit');
    BSW_language();
    fatal_lang_error('bsw_error_permission', false);
}

/** integrate_post_end */
function BSW_post_form()
{
    global $context, $board, $txt;
    if (!empty($_REQUEST['msg']) || empty($board) || !empty($context['make_event']) || (isset($context['becomes_approved']) && !$context['becomes_approved']) || !BSW_can_start($board)) return;
    BSW_language();
    $context['posting_fields']['bsw_wiki'] = array(
        'label' => array('text' => $txt['bsw_new_label']),
        'input' => array('type' => 'checkbox', 'html' => '<label><input type="checkbox" name="bsw_wiki" id="bsw_wiki" value="1"' . (!empty($_REQUEST['bsw_wiki']) ? ' checked' : '') . '> ' . $txt['bsw_new_text'] . '</label>'),
    );
}

/** integrate_after_create_post: remember which post the ticked form made. */
function BSW_created($msgOptions, $topicOptions, $posterOptions)
{
    global $context, $user_info;
    if (!empty($_POST['bsw_wiki']) && ($context['current_action'] ?? '') === 'post2' && empty($GLOBALS['bsw_new_wiki']) && !empty($user_info['id']) && (int) ($posterOptions['id'] ?? 0) === (int) $user_info['id'])
        $GLOBALS['bsw_new_wiki'] = (int) $msgOptions['id'];
}

/** integrate_post2_end: the topic is complete now. */
function BSW_post2_end()
{
    if (empty($GLOBALS['bsw_new_wiki'])) return;
    $post = BSW_get_post($GLOBALS['bsw_new_wiki']);
    unset($GLOBALS['bsw_new_wiki']);
    if (!$post || !empty($post['wiki_version']) || !BSW_can_create($post)) return;
    BSW_pages();
    BSW_first($post);
}

/** integrate_modify_post */
function BSW_guard_modify(&$columns, &$params, &$msgOptions, &$topicOptions, &$posterOptions, &$messageInts)
{
    if ((!isset($msgOptions['body']) && !isset($msgOptions['subject'])) || !BSW_settings()['enabled']) return;
    if (!empty($GLOBALS['bswiki_edit_in_progress']) && (int) $GLOBALS['bswiki_edit_in_progress'] === (int) ($msgOptions['id'] ?? 0)) return;
    $post = BSW_get_post($msgOptions['id'] ?? 0);
    if ($post && !empty($post['wiki_enabled'])) {
        BSW_language();
        fatal_lang_error('bsw_error_use_editor', false);
    }
}

/** integrate_post2_start */
function BSW_post2_guard(&$errors)
{
    if (empty($_REQUEST['msg']) || !BSW_settings()['enabled']) return;
    $post = BSW_get_post((int) $_REQUEST['msg']);
    if ($post && !empty($post['wiki_enabled'])) { BSW_language(); fatal_lang_error('bsw_error_use_editor2', false); }
}

/* =========================================================================
 * Alerts
 * ====================================================================== */

/** integrate_alert_types: members choose alert, email, both or neither. */
function BSW_alert_types(&$types, &$options)
{
    BSW_language();
    if (BSW_settings()['enabled'])
        $types['msg']['bswiki_watch'] = array('alert' => 'yes', 'email' => 'yes');
}

/** integrate_fetch_alerts */
function BSW_fetch_alerts(&$alerts, &$formats)
{
    global $scripturl, $txt;
    foreach ($alerts as $id => $a)
        if (($a['content_type'] ?? '') === 'bswiki')
        {
            BSW_language();
            // content_link has to be a bare address: SMF sends the member there when the alert is opened.
            $url = $scripturl . '?topic=' . (int) ($a['extra']['topic'] ?? 0) . '.msg' . (int) $a['content_id'] . '#msg' . (int) $a['content_id'];
            $subject = BSW_show($a['extra']['subject'] ?? '');
            $edits = (int) ($a['extra']['edits'] ?? 1);
            $alerts[$id]['extra']['content_link'] = $url;
            $alerts[$id]['extra']['wiki_link'] = !empty($a['show_links']) ? '<a href="' . $url . '">' . $subject . '</a>' : '<strong>' . $subject . '</strong>';
            $alerts[$id]['extra']['wiki_note'] = ($edits > 1 ? ' ' . sprintf($txt['bsw_alert_edits'], $edits) : '')
                . (!empty($a['extra']['summary']) ? ': ' . sprintf($txt['bsw_alert_summary'], BSW_show($a['extra']['summary'])) : '');
        }
}

/** integrate_delete_members */
function BSW_delete_members($users)
{
    global $smcFunc;
    $users = array_values(array_filter(array_map('intval', (array) $users)));
    if ($users)
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bswiki_watch WHERE id_member IN ({array_int:users})', array('users' => $users));
}

/* =========================================================================
 * Everything else SMF asks about
 * ====================================================================== */

function BSW_actions(&$actions)
{
    $actions['bswiki'] = array('BoredSkullWikiPages.php', 'BSW_dispatch');
}

function BSW_admin_tab(&$subActions)
{
    global $context, $txt;
    BSW_language();
    BSW_pages();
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

/** integrate_whos_online */
function BSW_whos_online($actions)
{
    global $txt, $scripturl;
    if (($actions['action'] ?? '') !== 'bswiki') return '';
    BSW_language();
    return sprintf(in_array($actions['sa'] ?? '', array('edit', 'save'), true) ? $txt['bsw_who_edit'] : $txt['bsw_who'], $scripturl . '?action=bswiki;sa=index');
}

/** integrate_daily_maintenance */
function BSW_daily()
{
    BSW_pages();
    BSW_purge_orphans();
    BSW_trim_revisions();
}

/** integrate_bsar_triggers (Automation Rules) */
function BSW_bsar_triggers(&$types)
{
    global $txt;
    BSW_language();
    if (!isset($types['bswiki_edited'])) $types['bswiki_edited'] = $txt['bsw_bsar_edited'];
}
