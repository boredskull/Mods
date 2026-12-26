<?php
/**
 * Skull Avatars 1.0.0
 *
 * Adds a set of avatars to SMF's own gallery, and shows the gallery as pictures instead of a list of names.
 * Hooks only; no core edits and no queries.
 *
 * @package SkullAvatars
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access...');

if (!defined('SKAV_VERSION'))
	define('SKAV_VERSION', '1.0.0');

/**
 * Loads the picture picker, only on pages that show the avatar field to someone who may use the gallery.
 *
 * @param array $fields The names of the profile fields on this page
 */
function skav_profile_context(&$fields)
{
	global $txt;

	if (!in_array('avatar_choice', $fields))
		return;

	loadLanguage('SkullAvatars');
	loadCSSFile('skullavatars.css', array('default_theme' => true, 'minimize' => true), 'smf_skullavatars');
	loadJavaScriptFile('skullavatars.js', array('default_theme' => true, 'defer' => true, 'minimize' => true), 'smf_skullavatars');

	addJavaScriptVar('skav_txt', json_encode(array(
		'sets' => $txt['skav_sets'],
		'other' => $txt['skav_other'],
		'random' => $txt['skav_random'],
		'chosen' => $txt['skav_chosen'],
	)));
}

/** The credits page. */
function skav_credits()
{
	global $context, $txt;

	loadLanguage('SkullAvatars');
	$context['copyrights']['mods'][] = sprintf($txt['skav_credits'], SKAV_VERSION);
}
