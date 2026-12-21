<?php
/**
 * BoredSkull Anonymous Posting for SMF 2.1.x: permissions, settings, revealing an author and the audit page
 * @version 1.1.0
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/BoredSkullAnonymousPosting-Hooks.php');
require_once(__DIR__ . '/BoredSkullAnonymousPosting-Cleanup.php');

function BSAP_permissions(&$permissionGroups, &$permissionList, &$leftPermissionGroups, &$hiddenPermissions, &$relabelPermissions) {
    loadLanguage('BoredSkullAnonymousPosting');
    $permissionList['membergroup']['bsap_use']=array(false,'general');
    $permissionList['membergroup']['bsap_reveal']=array(false,'member_admin');
}
/** Register the corresponding settings controller. */
function BSAP_admin_tab(&$subActions) {
    $subActions['bsap'] = 'BSAP_admin';
    $subActions['bsapaudit'] = 'BSAP_audit';
}
function BSAP_admin() {
    global $context, $txt, $scripturl, $modSettings;
    isAllowedTo('admin_forum'); loadLanguage('BoredSkullAnonymousPosting');
    require_once($GLOBALS['sourcedir'].'/ManageServer.php');
    $vars = array(
        array('check', 'bsap_enabled', 'subtext' => $txt['bsap_enabled_desc']),
        array('boards', 'bsap_boards', 'subtext' => $txt['bsap_boards_desc']),
        array('boards', 'bsap_force_boards', 'subtext' => $txt['bsap_force_boards_desc']),
    );
    if (isset($_GET['save'])) {
        checkSession('post');
        $allowed = array_map('intval', array_keys((array) ($_POST['bsap_boards'] ?? array())));
        $forced = array_map('intval', array_keys((array) ($_POST['bsap_force_boards'] ?? array())));
        if (array_diff($forced,$allowed)) fatal_lang_error('bsap_bad_boards',false);
        saveDBSettings($vars); $_SESSION['adm-save']=true; redirectexit('action=admin;area=modsettings;sa=bsap');
    }
    $context['page_title'] = $txt['bsap_title'];
    BSAP_admin_tabs();
    $context['post_url']=$scripturl.'?action=admin;area=modsettings;sa=bsap;save';
    $context['settings_title']=$txt['bsap_title'];
    prepareDBSettingContext($vars);
}
function BSAP_admin_tabs() {
    global $context, $txt;
    if (empty($context['admin_menu_name'])) return;
    $context[$context['admin_menu_name']]['tab_data']['tabs']['bsap'] = array('label' => $txt['bsap_title'], 'description' => $txt['bsap_admin_desc']);
    $context[$context['admin_menu_name']]['tab_data']['tabs']['bsapaudit'] = array('label' => $txt['bsap_audit_title'], 'description' => $txt['bsap_audit_desc']);
}
function BSAP_reveal() {
    global $smcFunc, $context, $scripturl, $user_info;
    // The initial GET only displays a confirmation page. Attribution is
    // NEVER disclosed or logged as a reveal until an authenticated POST.
    is_not_guest();
    loadLanguage('BoredSkullAnonymousPosting');
    isAllowedTo('bsap_reveal');
    $is_post = isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'POST';
    if ($is_post) {
        checkSession('post');
        $id = isset($_POST['msg']) && is_scalar($_POST['msg']) ? (int) $_POST['msg'] : 0;
    } else {
        $id = isset($_GET['msg']) && is_scalar($_GET['msg']) ? (int) $_GET['msg'] : 0;
    }
    if ($id < 1) fatal_lang_error('no_access', false);
    $req = $smcFunc['db_query']('',
        'SELECT a.id_member, p.id_board, p.approved, t.approved AS topic_approved, m.real_name FROM {db_prefix}bsap_authors AS a
         INNER JOIN {db_prefix}messages AS p ON (p.id_msg = a.id_msg AND p.id_member = {int:guest})
         INNER JOIN {db_prefix}topics AS t ON (t.id_topic = p.id_topic)
         LEFT JOIN {db_prefix}members AS m ON (m.id_member = a.id_member)
         WHERE a.id_msg = {int:msg} LIMIT 1',
        array('msg' => $id, 'guest' => 0));
    $row = $smcFunc['db_fetch_assoc']($req);
    $smcFunc['db_free_result']($req);
    if (!$row) fatal_lang_error('no_access', false);
    // A reveal permission never overrides the forum's board visibility rules.
    $q = $smcFunc['db_query']('',
        'SELECT b.id_board FROM {db_prefix}boards AS b WHERE b.id_board = {int:board} AND {query_see_board} LIMIT 1',
        array('board' => (int) $row['id_board']));
    $visible = $smcFunc['db_num_rows']($q) > 0;
    $smcFunc['db_free_result']($q);
    if (!$visible) fatal_lang_error('no_access', false);
    if (empty($row['approved']) || empty($row['topic_approved'])) {
        $boards = boardsAllowedTo('approve_posts');
        if (!in_array(0, array_map('intval', $boards), true) && !in_array((int)$row['id_board'], array_map('intval', $boards), true)) fatal_lang_error('no_access', false);
    }

    // No identity is inserted into the context or HTML on the GET page.
    $context['page_title'] = $is_post ? $GLOBALS['txt']['bsap_reveal_title'] : $GLOBALS['txt']['bsap_reveal_confirm_title'];
    $context['bsap_reveal_msg'] = $id;
    if (!$is_post) {
        $context['sub_template'] = 'bsap_reveal_confirm';
        loadTemplate('BoredSkullAnonymousPosting');
        return;
    }

    // Persist the audit record before showing a name, and fail closed.
    try {
        $audit = $smcFunc['db_insert']('', '{db_prefix}bsap_reveals',
            array('id_msg' => 'int', 'id_author' => 'int', 'id_viewer' => 'int', 'id_board' => 'int', 'viewed_at' => 'int'),
            array($id, (int) $row['id_member'], (int) $user_info['id'], (int) $row['id_board'], time()),
            array('id_reveal'), 1);
        if (!$audit) throw new RuntimeException('Could not save reveal audit');
    } catch (Throwable $e) {
        fatal_error($GLOBALS['txt']['bsap_reveal_audit_failed'], false);
    }
    // Do not log the revealed identity again to the general SMF moderation log.
    // The dedicated, restricted bsap_reveals record is the authoritative audit.
    $context['sub_template'] = 'bsap_reveal';
    $context['bsap_reveal_data'] = array(
        'msg' => $id,
        'member' => (int) $row['id_member'],
        'name' => $smcFunc['htmlspecialchars'](un_htmlspecialchars($row['real_name'] ?? $GLOBALS['txt']['bsap_deleted_member'])),
    );
    loadTemplate('BoredSkullAnonymousPosting');
}
function BSAP_audit() {
    global $context, $txt, $smcFunc, $scripturl;
    is_not_guest(); isAllowedTo('admin_forum');
    loadLanguage('BoredSkullAnonymousPosting'); loadTemplate('BoredSkullAnonymousPosting');
    if (isset($_POST['bsap_purge'])) { checkSession('post'); BSAP_prune(); redirectexit('action=admin;area=modsettings;sa=bsapaudit'); }
    $context['page_title']=$txt['bsap_audit_title']; $context['sub_template']='bsap_audit';
    BSAP_admin_tabs();
    $start=max(0, min(10000000, (int)($_GET['start'] ?? 0)));
    $r=$smcFunc['db_query']('', 'SELECT a.id_reveal, a.id_msg, a.id_viewer, a.viewed_at, m.real_name FROM {db_prefix}bsap_reveals AS a LEFT JOIN {db_prefix}members AS m ON (m.id_member=a.id_viewer) ORDER BY a.id_reveal DESC LIMIT {int:offset}, {int:limit}', array('offset'=>$start,'limit'=>101));
    $rows=array(); while ($row=$smcFunc['db_fetch_assoc']($r)) $rows[]=$row; $smcFunc['db_free_result']($r);
    $context['bsap_audit_more']=count($rows)>100; $context['bsap_audit_rows']=array_slice($rows,0,100); $context['bsap_audit_start']=$start;
}
