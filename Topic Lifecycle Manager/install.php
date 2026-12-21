<?php
/** Installation defaults and upgrade clean-up for BoredSkull Topic Lifecycle Manager. ISC License. */
if (!defined('SMF')) {
    die('No direct access');
}
global $modSettings, $sourcedir, $settings, $boarddir;

global $smcFunc;

// 1.3.0: the action history moves out of the forum settings (loaded on every page) into its own table.
db_extend('packages');
$smcFunc['db_create_table']('{db_prefix}bsal_history', array(
    array('name' => 'id_entry', 'type' => 'int', 'unsigned' => true, 'auto' => true),
    array('name' => 'id_topic', 'type' => 'int', 'unsigned' => true, 'default' => 0),
    array('name' => 'id_board', 'type' => 'int', 'unsigned' => true, 'default' => 0),
    array('name' => 'id_archive', 'type' => 'int', 'unsigned' => true, 'default' => 0),
    array('name' => 'id_last_msg', 'type' => 'int', 'unsigned' => true, 'default' => 0),
    array('name' => 'action', 'type' => 'varchar', 'size' => 10, 'default' => ''),
    array('name' => 'log_time', 'type' => 'int', 'unsigned' => true, 'default' => 0),
), array(
    array('type' => 'primary', 'columns' => array('id_entry')),
    array('name' => 'idx_topic', 'type' => 'index', 'columns' => array('id_topic')),
), array(), 'ignore');

if (isset($modSettings['bsal_history'])) {
    $old = json_decode((string) $modSettings['bsal_history'], true);
    if (is_array($old) && $old) {
        $rows = array();
        // Stored newest first; insert oldest first so the newest gets the highest id.
        foreach (array_reverse(array_slice($old, 0, 500)) as $e) {
            if (!is_array($e) || empty($e['topic']) || !isset($e['action'])) continue;
            $rows[] = array((int) $e['topic'], (int) ($e['board'] ?? 0), (int) ($e['archive'] ?? 0), (int) ($e['last'] ?? 0), substr((string) $e['action'], 0, 10), (int) ($e['time'] ?? 0));
        }
        if ($rows)
            $smcFunc['db_insert']('insert', '{db_prefix}bsal_history',
                array('id_topic' => 'int', 'id_board' => 'int', 'id_archive' => 'int', 'id_last_msg' => 'int', 'action' => 'string-10', 'log_time' => 'int'),
                $rows, array('id_entry'));
    }
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable = {string:v}', array('v' => 'bsal_history'));
    unset($modSettings['bsal_history']);
    $flush_settings = true;
}

$defaults = array('bsal_enabled' => 0, 'bsal_days' => 30, 'bsal_skip_sticky' => 1, 'bsal_included_boards' => '', 'bsal_dry_run' => 1, 'bsal_board_rules' => '', 'bsal_exempt_topics' => '', 'bsal_exempt_groups' => '', 'bsal_warning_days' => 7);
$updates = array();
foreach ($defaults as $key => $value) {
    if (!isset($modSettings[$key])) {
        $updates[$key] = $value;
    }
}

// 1.1.0 registered BSAL_admin_tab on integrate_modify_modifications. 1.2.0 no longer uses it,
// so drop any leftover registration (e.g. when installed over 1.1.0 without uninstalling).
foreach (array('integrate_modify_modifications') as $hook) {
    if (empty($modSettings[$hook])) continue;
    $kept = array();
    foreach (explode(',', $modSettings[$hook]) as $call) {
        if (stripos(trim($call), 'BSAL_admin_tab') === false && trim($call) !== '') $kept[] = trim($call);
    }
    $kept = implode(',', $kept);
    if ($kept !== $modSettings[$hook]) $updates[$hook] = $kept;
}

if ($updates || !empty($flush_settings)) {
    // Also clears the cached settings after the history was moved out.
    updateSettings($updates + array('settings_updated' => time()));
}

// Make sure PHP's opcode cache serves the new files straight away rather than the old version.
if (function_exists('opcache_invalidate')) {
    $files = array($sourcedir . '/BoredSkullAutoLock.php');
    if (!empty($settings['default_theme_dir'])) {
        $files[] = $settings['default_theme_dir'] . '/BoredSkullAutoLock.template.php';
        $files[] = $settings['default_theme_dir'] . '/languages/BoredSkullAutoLock.english.php';
    }
    foreach ($files as $file) {
        if (is_file($file)) @opcache_invalidate($file, true);
    }
}
