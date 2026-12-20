<?php
/** Only remove package settings; retain blocks against accidental data loss. */
if (!defined('SMF')) die('No direct access');
global $modSettings;
if (function_exists('updateSettings')) updateSettings(array(
    // Removed rather than turned off, so the portal works again after a reinstall.
    'skullportal_enabled' => null,
    'skullportal_homepage' => null,
    'skullportal_previous_default_action' => null,
    'skullportal_forum_blocks' => null,
    'integrate_default_action' => ($modSettings['integrate_default_action'] ?? '') === 'skullportal_main' ? ($modSettings['skullportal_previous_default_action'] ?? '') : ($modSettings['integrate_default_action'] ?? ''),
));
// Deliberately preserve skullportal_blocks on uninstall for safe reinstalls.
