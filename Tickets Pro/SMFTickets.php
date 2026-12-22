<?php
/**
 * Tickets Pro by BoredSkull. ISC licence.
 *
 * Only the hooks live here, because SMF loads this file on every page.
 * SMFTickets-Core.php holds the data functions, SMFTickets-Pages.php the ticket pages
 * and SMFTickets-Admin.php the settings.
 */
if (!defined('SMF')) die('No direct access');
define('BST_VERSION', '1.2.0');

function bst_lang() { loadLanguage('SMFTickets'); }
function bst_t($key) { global $txt; return $txt['bst_' . $key] ?? $key; }
function bst_core() { global $sourcedir; require_once $sourcedir . '/SMFTickets-Core.php'; }

function bst_rows($sql, $args = array()) {
    global $smcFunc;
    $q = $smcFunc['db_query']('', $sql, $args);
    $rows = array();
    while ($row = $smcFunc['db_fetch_assoc']($q)) $rows[] = $row;
    $smcFunc['db_free_result']($q);
    return $rows;
}

/**
 * Departments the current member staffs. Read from a setting (department => groups) that is
 * rewritten whenever a department is saved, so ordinary pages need no query for it.
 */
function bst_my_departments() {
    global $modSettings, $user_info;
    static $mine = null;
    if ($mine !== null) return $mine;
    $mine = array();
    if (!empty($user_info['is_guest'])) return $mine;
    $map = json_decode((string)($modSettings['bst_staff_map'] ?? ''), true);
    if (!is_array($map)) {
        // Missing just after "Remove all data", when the other files may be gone too.
        if (!is_file($GLOBALS['sourcedir'] . '/SMFTickets-Core.php')) return $mine;
        bst_core();
        $map = bst_save_staff_map();
    }
    $all = allowedTo('admin_forum');
    foreach ($map as $id => $groups)
        if ($all || array_intersect($user_info['groups'], (array)$groups)) $mine[] = (int)$id;
    return $mine;
}

function bst_actions(&$actions) { $actions['tickets'] = array('SMFTickets-Pages.php', 'bst_main'); }

function bst_menu(&$buttons) {
    global $scripturl, $user_info;
    if (!empty($user_info['is_guest'])) return;
    bst_lang();
    $url = $scripturl . '?action=tickets';
    $button = array('title'=>bst_t('menu'),'href'=>$url,'show'=>true,'icon'=>'inbox','sub_buttons'=>array(
        'bst_new'=>array('title'=>bst_t('open'),'href'=>$url.';sa=new','show'=>true),
        'bst_my'=>array('title'=>bst_t('filter_my'),'href'=>$url.';filter=my','show'=>true),
        'bst_queue'=>array('title'=>bst_t('filter_queue'),'href'=>$url.';filter=queue','show'=>(bool)bst_my_departments(),'is_last'=>true),
    ));
    $count = bst_badge_count();
    if ($count) $button['amt'] = $count;
    $buttons['tickets'] = $button;
}

/**
 * Unread replies on the member's own tickets, plus tickets waiting in the departments they staff.
 * Kept in the session for two minutes. A new alert changes the member's alert count, which
 * refreshes it at once.
 */
function bst_badge_count() {
    global $user_info;
    $me = (int)$user_info['id'];
    $alerts = (int)($user_info['alerts'] ?? 0);
    $kept = $_SESSION['bst_badge'] ?? null;
    if (is_array($kept) && $kept[0] === $me && $kept[1] === $alerts && $kept[2] > time() - 120) return (int)$kept[3];
    $rows = bst_rows('SELECT COUNT(*) AS n FROM {db_prefix}bst_tickets WHERE owner={int:me} AND unread=1', array('me'=>$me));
    $count = (int)$rows[0]['n'];
    if ($staff = bst_my_departments()) {
        $rows = bst_rows('SELECT COUNT(*) AS n FROM {db_prefix}bst_tickets WHERE department IN ({array_int:d}) AND status={string:staff} AND assignee IN (0, {int:me})', array('d'=>$staff,'staff'=>'staff','me'=>$me));
        $count += (int)$rows[0]['n'];
    }
    $_SESSION['bst_badge'] = array($me, $alerts, time(), $count);
    return $count;
}

function bst_admin_areas(&$areas) {
    bst_lang();
    $areas['config']['areas']['bstickets'] = array('label'=>bst_t('admin_title'),'file'=>'SMFTickets-Admin.php','function'=>'bst_admin','icon'=>'features','permission'=>array('admin_forum'));
}
function bst_credits() {
    global $context, $txt;
    bst_lang();
    $context['credits_modifications'][] = sprintf($txt['bst_credits'], BST_VERSION, $txt['by']);
}
function bst_who($actions) {
    if (isset($actions['action']) && $actions['action'] === 'tickets') { bst_lang(); return bst_t('who'); }
    return false;
}
function bst_daily() {
    global $modSettings;
    if (empty($modSettings['bst_autoclose_days'])) return;
    bst_core();
    bst_autoclose((int)$modSettings['bst_autoclose_days']);
}
function bst_delete_members($users) { bst_core(); bst_forget_members($users); }

/* ---------------------------------------------------------------- Alerts */

function bst_alert_types(&$types, &$options) {
    bst_lang();
    $types['bstickets'] = array('bst_staff_reply'=>array('alert'=>'yes','email'=>'yes'));
    // Only offered to members who staff at least one department.
    if (bst_my_departments()) $types['bstickets']['bst_staff_activity'] = array('alert'=>'yes','email'=>'yes');
}
function bst_fetch_alerts(&$alerts, &$formats) {
    global $scripturl;
    foreach ($alerts as &$alert) {
        if ($alert['content_type'] !== 'bst') continue;
        bst_lang();
        $alert['extra']['content_link'] = $scripturl.'?action=tickets;sa=view;id='.(int)$alert['content_id'].';latest#latest';
        $alert['extra']['ticket'] = '#'.(int)$alert['content_id'];
    }
}

/* ----------------------------------------------------------- Integrations */

function bst_portal_types(&$types) {
    bst_lang();
    $types['bst_my_tickets'] = array('label'=>bst_t('portal_label'),'render'=>'bst_portal_render','active'=>'bst_portal_active','visible'=>'bst_portal_visible');
}
function bst_portal_active() { return true; }
function bst_portal_visible($block) { return empty($GLOBALS['user_info']['is_guest']) && !empty($GLOBALS['user_info']['id']); }
function bst_portal_render($block) {
    global $scripturl, $user_info;
    if (!bst_portal_visible($block)) return '';
    bst_lang();
    $rows = bst_rows('SELECT COUNT(*) AS total, COALESCE(SUM(unread),0) AS unread FROM {db_prefix}bst_tickets WHERE owner={int:id}',array('id'=>$user_info['id']));
    return '<p><a href="'.htmlspecialchars($scripturl, ENT_QUOTES).'?action=tickets;filter=my">'.htmlspecialchars(sprintf(bst_t('portal_total'), (int)$rows[0]['total']), ENT_QUOTES).'</a></p><p>'.htmlspecialchars(sprintf(bst_t('portal_unread'), (int)$rows[0]['unread']), ENT_QUOTES).'</p>';
}
function bst_download_link(&$links,$topic) {
    global $user_info,$scripturl;
    bst_lang();
    if (empty($user_info['is_guest']) && $topic > 0) $links[] = array('text'=>bst_t('request_support'),'url'=>$scripturl.'?action=tickets;sa=new;download='.(int)$topic);
}
function bst_insights(&$providers,$dates) {
    if (!allowedTo('admin_forum')) return;
    bst_lang();
    $rows = bst_rows('SELECT COUNT(*) AS opened FROM {db_prefix}bst_tickets WHERE created BETWEEN {int:start} AND {int:end}',array('start'=>(int)$dates['start'],'end'=>(int)$dates['end']));
    $providers[] = array('id'=>'smf_tickets','title'=>bst_t('admin_title'),'permission'=>'admin_forum','items'=>array(bst_t('insights_opened')=>(int)$rows[0]['opened']));
}
