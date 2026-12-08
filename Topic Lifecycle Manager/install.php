<?php
/** Installation defaults and upgrade clean-up for BoredSkull Topic Lifecycle Manager. ISC License. */
if (!defined('SMF')) {
    die('No direct access');
}
global $modSettings, $sourcedir, $settings, $boarddir;

$defaults = array('bsal_enabled' => 0, 'bsal_days' => 30, 'bsal_skip_sticky' => 1, 'bsal_included_boards' => '', 'bsal_dry_run' => 1, 'bsal_board_rules' => '', 'bsal_exempt_topics' => '', 'bsal_exempt_groups' => '', 'bsal_warning_days' => 7, 'bsal_history' => '[]');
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

if ($updates) {
    updateSettings($updates);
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
