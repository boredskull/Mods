<?php
/** Federation 1.1.0: the admin page. All actions require permissions and a session check. Copyright (c) 2026 BoredSkull. ISC licence. */
if (!defined('SMF')) die('No direct access');
require_once(__DIR__ . '/Federation-Lib.php');

function federation_admin_page()
{
    global $context, $txt, $smcFunc, $modSettings, $sourcedir, $scripturl;
    isAllowedTo('admin_forum');
    loadLanguage('Federation'); loadTemplate('FederationAdmin');
    loadCSSFile('federation.css', array('default_theme' => true, 'minimize' => false, 'seed' => FEDERATION_VERSION), 'federation_css');
    $context['page_title'] = $txt['federation_title'];
    $context['federation_base'] = $scripturl . '?action=admin;area=modsettings;sa=federation';
    $context['federation_error'] = '';
    $context['federation_message'] = '';
    $tab = isset($_REQUEST['tab']) && is_string($_REQUEST['tab']) ? $_REQUEST['tab'] : 'settings';
    if (!in_array($tab, array('settings','boards','review','deliveries','blocks','diagnostics'), true)) $tab='settings';
    $context['federation_tab'] = $tab;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['federation_action'])) {
        checkSession('post'); validateToken('federation_admin');
        $action = (string) $_POST['federation_action'];
        try {
            if ($action === 'save_settings') {
                $keys = array('enabled','inbound','outbound','allow_members','member_outbound');
                $values = array();
                foreach ($keys as $key) $values['federation_' . $key] = !empty($_POST['federation_' . $key]) ? 1 : 0;
                if (!federation_https_ready() && !empty($values['federation_enabled'])) throw new RuntimeException($txt['federation_ui_https_is_required_before_enabling_federation']);
                updateSettings($values);
                $modSettings = array_merge($modSettings, $values);
                $context['federation_message'] = $txt['federation_ui_settings_saved'];
            } elseif ($action === 'enable_board') {
                $id = isset($_POST['board_id']) ? (int) $_POST['board_id'] : 0;
                federation_enable_actor('board', $id);
                $context['federation_message'] = $txt['federation_ui_public_board_enabled'];
            } elseif ($action === 'disable_board') {
                $id = isset($_POST['board_id']) ? (int) $_POST['board_id'] : 0;
                $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_actors SET enabled = {int:off} WHERE actor_type = {string:kind} AND id_local = {int:id}', array('off'=>0,'kind'=>'board','id'=>$id));
                $context['federation_message'] = $txt['federation_ui_board_disabled_for_federation'];
            } elseif ($action === 'review') {
                require_once($sourcedir . '/Federation-Inbox.php');
                $id = isset($_POST['item_id']) ? (int) $_POST['item_id'] : 0;
                federation_review_inbox($id, !empty($_POST['approve']));
                $context['federation_message'] = $txt['federation_ui_remote_activity_reviewed'];
            } elseif ($action === 'run_queue') {
                require_once($sourcedir . '/Federation-Queue.php');
                $n = federation_run_queue(3, 15);
                $context['federation_message'] = sprintf($txt['federation_processed'], $n);
            } elseif ($action === 'retry_delivery') {
                $id = isset($_POST['delivery_id']) ? (int) $_POST['delivery_id'] : 0;
                $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_delivery SET status = {string:queued}, next_try = {int:now} WHERE id_delivery = {int:id} AND status = {string:failed}',
                    array('queued'=>'queued','now'=>time(),'id'=>$id,'failed'=>'failed'));
                $context['federation_message'] = $txt['federation_ui_failed_delivery_requeued'];
            } elseif ($action === 'block_domain') {
                $domain = strtolower(trim(isset($_POST['domain']) ? (string) $_POST['domain'] : ''));
                if (strlen($domain) > 190 || !preg_match('~^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$~D', $domain)) throw new RuntimeException($txt['federation_ui_invalid_domain']);
                $smcFunc['db_insert']('ignore', '{db_prefix}federation_blocks', array('domain'=>'string-190'), array($domain), array('domain'));
                $context['federation_message'] = $txt['federation_ui_domain_blocked'];
            } elseif ($action === 'unblock_domain') {
                $id = isset($_POST['block_id']) ? (int) $_POST['block_id'] : 0;
                $smcFunc['db_query']('', 'DELETE FROM {db_prefix}federation_blocks WHERE id_block = {int:id}', array('id'=>$id));
                $context['federation_message'] = $txt['federation_ui_domain_unblocked'];
            } else throw new RuntimeException($txt['federation_ui_unknown_operation']);
        } catch (Exception $e) { $context['federation_error'] = $e->getMessage(); }
    }
    $context['federation_settings'] = array();
    foreach (array('enabled','inbound','outbound','allow_members','member_outbound') as $key)
        $context['federation_settings'][$key] = !empty($modSettings['federation_' . $key]);
    // Only fetch what the open tab shows.
    if ($tab === 'boards') {
        $context['federation_boards'] = array();
        $q=$smcFunc['db_query']('', 'SELECT b.id_board, b.name, a.enabled FROM {db_prefix}boards AS b LEFT JOIN {db_prefix}federation_actors AS a ON (a.actor_type = {string:kind} AND a.id_local = b.id_board) WHERE b.redirect = {string:empty} ORDER BY b.id_board',array('empty'=>'','kind'=>'board'));
        while ($r=$smcFunc['db_fetch_assoc']($q)) {
            $r['name'] = federation_decode($r['name']);
            $r['public'] = federation_guest_public_board((int)$r['id_board']);
            $r['active'] = $r['public'] && !empty($r['enabled']);
            $context['federation_boards'][]=$r;
        }
        $smcFunc['db_free_result']($q);
    } elseif ($tab === 'review')
        $context['federation_inbox'] = federation_admin_rows('federation_inbox', 'id_inbox', 'id_inbox, activity_type, remote_actor, activity_id, payload', 'status = {string:pending}', array('pending'=>'pending'), 50);
    elseif ($tab === 'deliveries')
        $context['federation_delivery'] = federation_admin_rows('federation_delivery', 'id_delivery', 'id_delivery, status, inbox, attempts, next_try, last_error', '1=1', array(), 50);
    elseif ($tab === 'blocks')
        $context['federation_blocks'] = federation_admin_rows('federation_blocks', 'id_block', 'id_block, domain', '1=1', array(), 100);
    elseif ($tab === 'diagnostics') {
        $context['federation_log'] = federation_admin_rows('federation_log', 'id_log', 'logged, event_type, details', '1=1', array(), 30);
        $context['federation_https'] = federation_https_ready();
        $context['federation_discovery'] = array('WebFinger' => federation_site().'/.well-known/webfinger', 'NodeInfo' => federation_site().'/.well-known/nodeinfo');
    }
    createToken('federation_admin');
    $context['sub_template'] = 'federation_admin';
}
function federation_admin_rows($table, $order, $columns, $condition, $args, $limit)
{
    global $smcFunc;
    $q=$smcFunc['db_query']('', 'SELECT ' . $columns . ' FROM {db_prefix}' . $table . ' WHERE ' . $condition . ' ORDER BY ' . $order . ' DESC LIMIT {int:max}',array_merge($args,array('max'=>$limit)));
    $out=array(); while ($r=$smcFunc['db_fetch_assoc']($q)) $out[]=$r;
    $smcFunc['db_free_result']($q); return $out;
}
