<?php
/**
 * Skull Composer - upgrade from 1.0.x or 1.1.x to 1.1.6.
 *
 * @package SkullComposer
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.6
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot upgrade - please verify you put this in the same place as SMF\'s index.php.');

global $modSettings;

$changes = array();

// 1.1.0 previews in a tab by default; move 1.0.0's default over. The preview
// button setting arrived in 1.1.0, so without it this forum is still on 1.0.x.
// From 1.1.0 on, side by side is the admin's own choice, so leave it alone.
if (!isset($modSettings['skc_preview']) || ($modSettings['skc_preview'] === 'side' && !isset($modSettings['skc_preview_button'])))
	$changes['skc_preview'] = 'tab';
if (!isset($modSettings['skc_preview_button']))
	$changes['skc_preview_button'] = 'buttons';
if (!isset($modSettings['skc_modern_layout']))
	$changes['skc_modern_layout'] = 1;
// 1.1.2: smiley row under the toolbar, bundled SCEditor 3.2.3.
if (!isset($modSettings['skc_smiley_row']))
	$changes['skc_smiley_row'] = 1;
if (!isset($modSettings['skc_sceditor_update']))
	$changes['skc_sceditor_update'] = 1;

// 1.1.4: TinyPortal has its own switch.
if (!isset($modSettings['skc_scope_tp']))
	$changes['skc_scope_tp'] = 1;

if (!empty($changes))
	updateSettings($changes);

if (SMF == 'SSI')
	echo 'Skull Composer upgraded to 1.1.6.';
