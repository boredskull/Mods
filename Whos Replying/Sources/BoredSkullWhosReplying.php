<?php
/**
 * Who's Replying for SMF 2.1, by BoredSkull (https://boredskull.net). ISC licence.
 * This small file is all that loads on every page. The rest is only read when it's needed:
 * -Topic.php on topic and reply pages, -Live.php for live checks, -Admin.php for the settings.
 */
if (!defined('SMF')) die('No direct access...');
define('BSWR_VERSION', '2.1.0');

function BSWR_is_enabled() { global $modSettings; return !empty($modSettings['bswr_enabled']); }
function BSWR_is_member() { global $user_info; return !empty($user_info['id']) && empty($user_info['is_guest']); }
function BSWR_presence_on() { global $modSettings; return !isset($modSettings['bswr_presence']) || !empty($modSettings['bswr_presence']); }
function BSWR_live_allowed() {
    global $modSettings;
    return BSWR_is_enabled() && !empty($modSettings['bswr_live']) && (BSWR_is_member() || !empty($modSettings['bswr_live_guests']));
}
/** Boards the administrator has left out. */
function BSWR_board_off($board) {
    global $modSettings;
    return !empty($modSettings['bswr_boards']) && in_array((string)(int)$board, explode(',', $modSettings['bswr_boards']), true);
}

/**
 * Answer live checks before SMF loads the theme, its languages and its templates: none of that
 * is needed for a few bytes of JSON. The member, their boards and their bans are known by now.
 * Anything out of the ordinary goes through SMF's normal route instead (see BSWR_actions).
 */
function BSWR_pre_load_theme() {
    global $maintenance, $modSettings, $user_info, $board_info, $sourcedir;
    if (!isset($_GET['action']) || $_GET['action'] !== 'bswr' || SMF === 'SSI' || !empty($maintenance)) return;
    // SMF can load the theme once to list the languages, before it knows who this is. Wait for the real one.
    if (!isset($board_info) || empty($user_info['query_see_topic_board'])) return;
    if (!empty($user_info['is_guest']) && empty($modSettings['allow_guestAccess'])) return;
    if (empty($user_info['is_admin'])) {
        // SMF checks bans when these change. Let it, and never answer somebody who is banned.
        $ban = isset($_SESSION['ban']) ? $_SESSION['ban'] : array();
        if (empty($ban['last_checked']) || isset($ban['cannot_access']) || $ban['last_checked'] < (int)($modSettings['banLastUpdated'] ?? 0)
            || $ban['id_member'] != $user_info['id'] || $ban['ip'] != $user_info['ip'] || $ban['ip2'] != $user_info['ip2']) return;
    }
    require_once($sourcedir . '/BoredSkullWhosReplying-Live.php');
    BSWR_endpoint();
}
function BSWR_actions(&$actions) { $actions['bswr'] = array('BoredSkullWhosReplying-Live.php', 'BSWR_endpoint'); }

/** Live checks aren't page views, and don't move members around Who's Online. */
function BSWR_pre_log_stats(&$no_stat_actions) {
    global $modSettings, $topic, $board, $context;
    $no_stat_actions['bswr'] = true;
    if (empty($topic) || !BSWR_is_enabled()) return;
    $action = $_REQUEST['action'] ?? '';
    // Fetching a post for the page that's already open isn't another view of the topic.
    if ($action === '' && isset($_GET['bswr'])) {
        $context['bswr_last_read'] = $_SESSION['last_read_topic'] ?? 0;
        $_SESSION['last_read_topic'] = $topic;
    }
    // The full editor, when it's replying to a topic. Not new topics or edits.
    elseif (($action === 'post' || $action === 'post2') && empty($_REQUEST['msg']) && !empty($modSettings['bswr_full_editor']) && BSWR_is_member() && BSWR_presence_on() && !BSWR_board_off($board)) {
        $context['bswr_editor'] = true;
        add_integration_function('integrate_theme_context', 'BSWR_theme_context', false, '$sourcedir/BoredSkullWhosReplying-Topic.php');
    }
}
/** Runs once per topic page. */
function BSWR_display_topic() {
    global $board, $sourcedir, $context;
    if (isset($context['bswr_last_read'])) $_SESSION['last_read_topic'] = $context['bswr_last_read'];
    if (!BSWR_is_enabled() || BSWR_board_off($board)) return;
    require_once($sourcedir . '/BoredSkullWhosReplying-Topic.php');
    BSWR_topic_start();
}
