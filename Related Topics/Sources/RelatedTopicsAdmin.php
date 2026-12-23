<?php

/**
 * Related Topics for SMF 2.1 - settings, credits and upkeep
 *
 * @package RelatedTopics
 * @version 1.1.0
 * @license ISC Bryan "Bored Skull" Deakin
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/RelatedTopics.php');

/**
 * Hook: integrate_credits
 */
function rtopics_credits()
{
	global $context, $txt;

	loadLanguage('RelatedTopics');

	$context['credits_modifications'][] = sprintf($txt['rtopics_credits'], RTOPICS_VERSION);
}

/**
 * Hook: integrate_weekly_maintenance
 * Clears matches for topics that nobody has looked at for a long time, or that have gone.
 */
function rtopics_weekly_maintenance()
{
	global $smcFunc;

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}related_topics
		WHERE updated < {int:old}',
		array('old' => time() - 180 * 86400)
	);
}

/**
 * Hook: integrate_admin_areas
 */
function rtopics_admin_areas(&$admin_areas)
{
	global $txt;

	loadLanguage('RelatedTopics');

	$admin_areas['config']['areas']['modsettings']['subsections']['relatedtopics'] = array($txt['rtopics_admin_title']);
}

/**
 * Hook: integrate_modify_modifications
 */
function rtopics_modify_modifications(&$sub_actions)
{
	$sub_actions['relatedtopics'] = 'rtopics_settings';
}

/**
 * Hook: integrate_admin_search
 */
function rtopics_admin_search(&$language_files, &$include_files, &$settings_search)
{
	$language_files[] = 'RelatedTopics';
	$settings_search[] = array('rtopics_settings', 'area=modsettings;sa=relatedtopics');
}

/**
 * Admin settings page: Admin > Configuration > Modification Settings > Related Topics
 */
function rtopics_settings($return_config = false)
{
	global $txt, $scripturl, $context;

	loadLanguage('RelatedTopics');

	$config_vars = array(
		array('title', 'rtopics_section_general'),
		array('check', 'rtopics_enabled'),
		array('check', 'rtopics_guests'),
		array('check', 'rtopics_last_page_only'),

		array('title', 'rtopics_section_matching'),
		array('int', 'rtopics_count', 'min' => 1, 'max' => 12, 'subtext' => $txt['rtopics_count_sub']),
		array('select', 'rtopics_scope', array(
			'any' => $txt['rtopics_scope_any'],
			'category' => $txt['rtopics_scope_category'],
			'board' => $txt['rtopics_scope_board'],
		)),
		array('select', 'rtopics_fallback', array(
			'board' => $txt['rtopics_fallback_board'],
			'recent' => $txt['rtopics_fallback_recent'],
			'none' => $txt['rtopics_fallback_none'],
		), 'subtext' => $txt['rtopics_fallback_sub']),
		array('int', 'rtopics_min_word', 'min' => 2, 'max' => 10, 'subtext' => $txt['rtopics_min_word_sub']),
		array('int', 'rtopics_min_matches', 'min' => 1, 'max' => 8, 'subtext' => $txt['rtopics_min_matches_sub']),
		array('text', 'rtopics_stopwords', 'size' => 50, 'subtext' => $txt['rtopics_stopwords_sub']),
		array('text', 'rtopics_exclude_boards', 'size' => 30, 'subtext' => $txt['rtopics_exclude_boards_sub']),
		array('int', 'rtopics_refresh', 'min' => 1, 'max' => 90, 'postinput' => $txt['rtopics_days'], 'subtext' => $txt['rtopics_refresh_sub']),

		array('title', 'rtopics_section_appearance'),
		array('text', 'rtopics_title', 'size' => 40, 'subtext' => $txt['rtopics_title_sub']),
		array('select', 'rtopics_position', array(
			'bottom' => $txt['rtopics_position_bottom'],
			'before_reply' => $txt['rtopics_position_before_reply'],
			'top' => $txt['rtopics_position_top'],
		)),
		array('select', 'rtopics_style', array(
			'cards' => $txt['rtopics_style_cards'],
			'overlay' => $txt['rtopics_style_overlay'],
			'gradient' => $txt['rtopics_style_gradient'],
			'minimal' => $txt['rtopics_style_minimal'],
		)),
		array('select', 'rtopics_scheme', array(
			'light' => $txt['rtopics_scheme_light'],
			'dark' => $txt['rtopics_scheme_dark'],
		), 'subtext' => $txt['rtopics_scheme_sub']),
		array('select', 'rtopics_columns', array(
			2 => '2',
			3 => '3',
			4 => '4',
		)),
		array('select', 'rtopics_ratio', array(
			'wide' => $txt['rtopics_ratio_wide'],
			'classic' => $txt['rtopics_ratio_classic'],
			'square' => $txt['rtopics_ratio_square'],
		)),
		array('select', 'rtopics_hover', array(
			'lift' => $txt['rtopics_hover_lift'],
			'glow' => $txt['rtopics_hover_glow'],
			'zoom' => $txt['rtopics_hover_zoom'],
			'none' => $txt['rtopics_hover_none'],
		)),
		array('select', 'rtopics_mobile', array(
			'scroll' => $txt['rtopics_mobile_scroll'],
			'stack' => $txt['rtopics_mobile_stack'],
		)),
		array('text', 'rtopics_accent', 'size' => 10, 'subtext' => $txt['rtopics_accent_sub']),
		array('check', 'rtopics_animate'),

		array('title', 'rtopics_section_content'),
		array('check', 'rtopics_show_image', 'subtext' => $txt['rtopics_show_image_sub']),
		array('check', 'rtopics_show_board'),
		array('check', 'rtopics_show_excerpt'),
		array('int', 'rtopics_excerpt_length', 'min' => 30, 'max' => 400, 'postinput' => $txt['rtopics_characters']),
		array('int', 'rtopics_title_length', 'min' => 20, 'max' => 200, 'postinput' => $txt['rtopics_characters']),
		array('check', 'rtopics_show_meta'),
		array('check', 'rtopics_new_window'),
	);

	if ($return_config)
		return $config_vars;

	$context['post_url'] = $scripturl . '?action=admin;area=modsettings;save;sa=relatedtopics';
	$context['settings_title'] = $txt['rtopics_admin_title'];

	if (isset($_GET['save']))
	{
		checkSession();

		// Tidy free-text values before saving.
		$_POST['rtopics_accent'] = rtopics_sanitize_color(isset($_POST['rtopics_accent']) ? $_POST['rtopics_accent'] : '');

		$boards = array();
		$raw_boards = isset($_POST['rtopics_exclude_boards']) && is_string($_POST['rtopics_exclude_boards']) ? $_POST['rtopics_exclude_boards'] : '';
		foreach (explode(',', $raw_boards) as $part)
		{
			$part = trim($part);
			if ($part !== '' && ctype_digit($part) && (int) $part > 0 && (string) (int) $part === ltrim($part, '0'))
				$boards[(int) $part] = (int) $part;
		}
		$_POST['rtopics_exclude_boards'] = implode(',', $boards);

		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;

		redirectexit('action=admin;area=modsettings;sa=relatedtopics');
	}

	prepareDBSettingContext($config_vars);
}
