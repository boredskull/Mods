<?php

/**
 * Colorize Boards for SMF 2.1
 *
 * The part that runs on every page. It only has to add a link to the
 * stylesheet with the colours in, so it is kept small. Everything else is in
 * ColorizeBoards-Admin.php.
 *
 * @package Colorize Boards
 * @version 1.2.1
 * @license ISC - Bryan "BoredSkull" Deakin
 */

if (!defined('SMF'))
	die('No direct access...');

/**
 * Hook: integrate_load_theme
 *
 * The colours are written to a stylesheet once, whenever they change, and
 * browsers keep it. Its name is worked out from the colours themselves, so a
 * change always gets a new name and a file that goes missing (a moved forum, a
 * second web server) is simply made again.
 */
function colorize_boards_load_theme()
{
	global $modSettings, $settings, $sourcedir;

	if (empty($modSettings['colorize_boards_enable']) || empty($modSettings['colorize_boards_data']))
		return;

	// Themes share one file, unless some colours are just for one theme.
	$theme = strpos($modSettings['colorize_boards_data'], '"themes":{') !== false ? (int) $settings['theme_id'] : 0;
	$file = 'colorize_boards_' . $theme . '_' . substr(md5('1.2.1' . $modSettings['colorize_boards_data']), 0, 12) . '.css';
	$path = $settings['default_theme_dir'] . '/css/' . $file;

	if (file_exists($path))
		$size = filesize($path);
	else
	{
		require_once($sourcedir . '/ColorizeBoards-Admin.php');
		$css = colorize_boards_css();
		$size = strlen($css);

		// If the folder can't be written to, the colours go in the page
		// instead.
		if (!colorize_boards_write($file, $css))
		{
			if ($css !== '')
				addInlineCss($css);
			return;
		}
	}

	// "External" stops SMF adding it to its combined files, or asking
	// everybody to download the whole forum's styles again because this file
	// is new.
	if ($size > 0)
		loadCSSFile($settings['default_theme_url'] . '/css/' . $file, array('external' => true, 'order_pos' => 9000), 'colorize_boards');
}

/**
 * Hook: integrate_messageindex_buttons
 *
 * The board title/description at the top of the message index aren't links, so
 * they need a class for the stylesheet to find.
 */
function colorize_boards_messageindex(&$buttons)
{
	global $context, $board_info, $modSettings;

	if (empty($modSettings['colorize_boards_enable']) || empty($modSettings['colorize_boards_data']) || empty($board_info['id']))
		return;

	$id = (int) $board_info['id'];
	$data = json_decode($modSettings['colorize_boards_data'], true);
	if (empty($data['b'][$id]))
		return;

	if (isset($context['name']))
		$context['name'] = '<span class="colorize_name_' . $id . '">' . $context['name'] . '</span>';

	if (isset($context['description']) && $context['description'] !== '')
		$context['description'] = '<span class="colorize_desc_' . $id . '">' . $context['description'] . '</span>';
}
