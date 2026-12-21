<?php
/** Federation 1.1.0: menu entries, and quick checks when something is posted, changed or removed. Copyright (c) 2026 BoredSkull. ISC licence. */
if (!defined('SMF')) die('No direct access');

/** Three strings for menus and credits; a translation without the small file uses its full one. */
function federation_menu_lang()
{
    global $txt, $settings, $user_info;
    if (isset($txt['federation_title'])) return;
    $language = $user_info['language'] ?? 'english';
    $dir = $settings['default_theme_dir'] . '/languages/Federation';
    loadLanguage($language !== 'english' && !is_file($dir . 'Menu.' . $language . '.php') && is_file($dir . '.' . $language . '.php') ? 'Federation' : 'FederationMenu');
}
function federation_admin_areas(&$areas)
{
    global $txt;
    if (!isset($areas['config']['areas']['modsettings'])) return;
    federation_menu_lang();
    $areas['config']['areas']['modsettings']['subsections']['federation'] = array($txt['federation_title']);
}
function federation_modsettings(&$subActions)
{
    $subActions['federation'] = 'federation_admin';
}
function federation_profile_areas(&$areas)
{
    global $modSettings, $txt, $context;
    if (empty($context['user']['is_owner'])) return;
    if (empty($modSettings['federation_enabled']) || empty($modSettings['federation_allow_members'])) return;
    federation_menu_lang();
    $areas['edit_profile']['areas']['federation'] = array(
        'label' => $txt['federation_profile'], 'file' => 'Federation-Hooks.php',
        'function' => 'federation_profile', 'icon' => 'members',
        'permission' => array('own' => array('profile_extra_own'), 'any' => array()),
    );
}
/** Does this board, or this member, have a live federated identity? */
function federation_has_actor($board, $member)
{
    global $smcFunc, $modSettings;
    if (empty($modSettings['federation_allow_members']) || empty($modSettings['federation_member_outbound'])) $member = 0;
    $q = $smcFunc['db_query']('', 'SELECT id_actor FROM {db_prefix}federation_actors WHERE enabled = {int:yes} AND ((actor_type = {string:board} AND id_local = {int:id_board}) OR (actor_type = {string:member} AND id_local = {int:id_member})) LIMIT 1',
        array('yes' => 1, 'board' => 'board', 'id_board' => (int) $board, 'member' => 'member', 'id_member' => (int) $member));
    $found = $smcFunc['db_num_rows']($q) > 0;
    $smcFunc['db_free_result']($q);
    return $found;
}
/** Which of these messages or topics have ever been published? Nearly always none, so nothing else needs loading. */
function federation_published($column, $ids)
{
    global $smcFunc, $modSettings;
    $ids = array_filter(array_map('intval', (array) $ids));
    if (empty($modSettings['federation_enabled']) || !$ids) return array();
    $q = $smcFunc['db_query']('', 'SELECT DISTINCT ' . ($column === 'topic' ? 'id_topic' : 'id_message') . ' AS id FROM {db_prefix}federation_objects WHERE ' . ($column === 'topic' ? 'id_topic' : 'id_message') . ' IN ({array_int:ids})', array('ids' => $ids));
    $found = array();
    while ($row = $smcFunc['db_fetch_assoc']($q)) $found[] = (int) $row['id'];
    $smcFunc['db_free_result']($q);
    return $found;
}
function federation_create_topic($msgOptions, $topicOptions, $posterOptions = array())
{
    global $sourcedir, $modSettings;
    if (empty($modSettings['federation_enabled']) || empty($modSettings['federation_outbound'])) return;
    $board = !empty($topicOptions['board']) ? (int) $topicOptions['board'] : 0;
    $topic = !empty($topicOptions['id']) ? (int) $topicOptions['id'] : 0;
    $message = !empty($msgOptions['id']) ? (int) $msgOptions['id'] : 0;
    if (!$board || !$topic || !$message || !federation_has_actor($board, $posterOptions['id'] ?? 0)) return;
    require_once($sourcedir . '/Federation-Protocol.php');
    federation_publish_topic($board, $topic, $message);
}
function federation_modify_post($message_columns, $update_parameters, $msgOptions, $topicOptions, $posterOptions)
{
    global $modSettings;
    if (empty($modSettings['federation_enabled']) || empty($modSettings['federation_outbound']) || empty($msgOptions['id'])) return;
    // SMF fires this hook before saving. Read committed content at shutdown.
    if (federation_published('message', $msgOptions['id'])) register_shutdown_function('federation_modify_saved', (int) $msgOptions['id']);
}
function federation_modify_saved($message)
{
    if (federation_lifecycle_load()) federation_update_message($message);
}
function federation_remove_message($message, $row, $recycle)
{
    if (federation_published('message', $message) && federation_lifecycle_load()) federation_delete_message((int) $message);
}
/** A deleted account's federated identity goes too. The worker withdraws what it published. */
function federation_delete_members($users)
{
    global $smcFunc;
    $users = array_filter(array_map('intval', (array) $users));
    if ($users) $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_actors SET enabled = {int:off} WHERE actor_type = {string:kind} AND id_local IN ({array_int:ids})',
        array('off' => 0, 'kind' => 'member', 'ids' => $users));
}
function federation_admin()
{
    global $sourcedir;
    isAllowedTo('admin_forum');
    require_once($sourcedir . '/Federation-Admin.php');
    federation_admin_page();
}
function federation_profile($memID)
{
    global $sourcedir;
    require_once($sourcedir . '/Federation-Member.php');
    federation_member_page((int) $memID);
}

function federation_credits()
{
    global $context, $txt;
    federation_menu_lang();
    $context['credits_modifications'][] = sprintf($txt['federation_credits'], FEDERATION_VERSION, $txt['by']);
}
function federation_lifecycle_load()
{
    global $sourcedir, $modSettings;
    if (empty($modSettings['federation_enabled'])) return false;
    require_once($sourcedir . '/Federation-Protocol.php');
    return true;
}
function federation_remove_topics($topics)
{
    $topics = federation_published('topic', $topics);
    if ($topics && federation_lifecycle_load()) federation_withdraw_topics($topics);
}
function federation_after_approve($approve, $msgs, $topic_changes, $member_changes)
{
    global $smcFunc, $modSettings;
    $ids = array_map('intval', (array)$msgs);
    if (empty($modSettings['federation_enabled']) || !$ids) return;
    if (!$approve) {
        $ids = federation_published('message', $ids);
        if ($ids && federation_lifecycle_load()) foreach ($ids as $id) federation_delete_message($id);
        return;
    }
    if (empty($modSettings['federation_outbound'])) return;
    $q = $smcFunc['db_query']('', 'SELECT id_board, id_topic, id_first_msg FROM {db_prefix}topics WHERE id_first_msg IN ({array_int:ids}) AND approved = 1', array('ids'=>$ids));
    $rows = array(); while ($r=$smcFunc['db_fetch_assoc']($q)) $rows[]=$r;
    $smcFunc['db_free_result']($q);
    if ($rows && federation_lifecycle_load()) foreach ($rows as $r) federation_publish_topic((int)$r['id_board'], (int)$r['id_topic'], (int)$r['id_first_msg']);
}
function federation_move_end()
{
    global $topic;
    if (!empty($topic) && federation_published('topic', $topic) && federation_lifecycle_load()) federation_reconcile_topics(array((int)$topic));
}
