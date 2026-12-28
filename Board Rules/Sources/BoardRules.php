<?php
/**
 * Board Rules for SMF 2.1
 *
 * What every page needs: the menu button, the "rules changed" notice and the
 * rules for the current board. The rules page, registration and alerts are in
 * BoardRulesPage.php.
 *
 * @package BoardRules
 * @author BoredSkull <https://boredskull.net>
 * @copyright 2026 BoredSkull
 * @license ISC (see license.txt)
 * @version 1.1.1
 */

if (!defined('SMF'))
	die('No direct access...');

/* -------------------------------------------------------------------------
 * Hooks
 * ---------------------------------------------------------------------- */

/**
 * integrate_actions - registers ?action=rules and wraps registration.
 */
function BoardRules_Actions(&$actionArray)
{
	global $modSettings;

	if (empty($modSettings['boardrules_enabled']))
		return;

	$actionArray['rules'] = array('BoardRulesPage.php', 'BoardRules_Page');

	if (!empty($modSettings['boardrules_reg_accept']))
	{
		$actionArray['signup'] = array('BoardRulesPage.php', 'BoardRules_Signup');
		$actionArray['signup2'] = array('BoardRulesPage.php', 'BoardRules_Signup2');
	}
}

/**
 * integrate_load_theme - language, CSS and the template layers for the
 * "rules changed" banner and per-board rules.
 */
function BoardRules_LoadTheme()
{
	global $modSettings, $context, $board, $topic, $user_info, $board_info;

	if (empty($modSettings['boardrules_enabled']))
		return;

	loadLanguage('BoardRules');

	// Enforce acceptance here, not in integrate_actions: SMF never runs that
	// hook for the board index, message index or topic pages, so members
	// could read the whole forum without accepting.
	BoardRules_ForceAcceptance();

	// Just the menu icon. The rest is only for pages that show some rules.
	loadCSSFile('boardrules_icon.css', array('minimize' => true), 'smf_boardrules_icon');

	if (isset($_REQUEST['xml']) || isset($_REQUEST['api']) || empty($context['template_layers']) || !in_array('body', $context['template_layers']))
		return;

	$action = BoardRules_CurrentAction();

	// Rules changed since this member last accepted them?
	if (!empty($modSettings['boardrules_banner']) && $action !== 'rules' && $action !== 'admin' && BoardRules_NeedsAcceptance())
	{
		BoardRules_LoadTemplateOnce();
		$context['template_layers'][] = 'boardrules_notice';
	}

	// Not allowed in this board? Then they shouldn't see its rules on the
	// error page. Its own moderators are let in anyway.
	if (!empty($board_info['error']) && ($board_info['error'] !== 'access' || empty($user_info['is_mod']) || !empty($modSettings['deny_boards_access'])))
		return;

	// Rules that apply to the current board.
	if (empty($board) || ($user_info['is_guest'] && !empty($modSettings['boardrules_guests_hidden'])))
		return;

	$show = false;
	if ($action === '' && empty($topic))
		$show = !empty($modSettings['boardrules_show_messageindex']);
	elseif ($action === '' && !empty($topic))
		$show = !empty($modSettings['boardrules_show_display']);
	elseif ($action === 'post' || $action === 'post2')
		$show = !empty($modSettings['boardrules_show_post']);

	if (!$show)
		return;

	$rules = BoardRules_GetBoardRules((int) $board);
	if (empty($rules))
		return;

	$context['boardrules_board_rules'] = $rules;
	$context['boardrules_board_name'] = isset($board_info['name']) ? $board_info['name'] : '';
	BoardRules_LoadTemplateOnce();
	$context['template_layers'][] = 'boardrules_board';
}

/**
 * integrate_menu_buttons - adds a "Rules" button after Home.
 */
function BoardRules_MenuButtons(&$buttons)
{
	global $modSettings, $txt, $scripturl, $user_info;

	if (empty($modSettings['boardrules_enabled']) || empty($modSettings['boardrules_menu_button']))
		return;

	if ($user_info['is_guest'] && !empty($modSettings['boardrules_guests_hidden']))
		return;

	// Already loaded, except on the page that installs the mod.
	if (!isset($txt['boardrules_menu']))
		loadLanguage('BoardRules');

	$new = array(
		'rules' => array(
			'title' => $txt['boardrules_menu'],
			'href' => $scripturl . '?action=rules',
			'icon' => 'boardrules',
			'show' => true,
		),
	);

	$keys = array_keys($buttons);
	$pos = array_search('home', $keys);
	if ($pos === false)
		$buttons += $new;
	else
		$buttons = array_slice($buttons, 0, $pos + 1, true) + $new + array_slice($buttons, $pos + 1, null, true);
}

/* -------------------------------------------------------------------------
 * Acceptance
 * ---------------------------------------------------------------------- */

/**
 * Does the current member still need to review the latest rule change?
 */
function BoardRules_NeedsAcceptance()
{
	global $modSettings, $user_info, $user_settings;
	static $needs = null;

	if ($needs !== null)
		return $needs;

	$needs = false;
	if (empty($modSettings['boardrules_enabled']) || $user_info['is_guest'] || empty($modSettings['boardrules_version']))
		return $needs;

	// Only treat a recent registration as acceptance if the rules checkbox
	// was actually enabled. Without it, they must explicitly accept updates.
	if (!empty($modSettings['boardrules_reg_accept']) && !empty($user_settings['date_registered']) && (int) $user_settings['date_registered'] >= (int) $modSettings['boardrules_last_update'])
		return $needs;

	// Once accepted, a version stays accepted, so don't ask the database on
	// every page.
	$current = $modSettings['boardrules_version'] . '-' . $modSettings['boardrules_last_update'];
	if (isset($_SESSION['boardrules_accepted']) && $_SESSION['boardrules_accepted'] === $current)
		return $needs;

	$needs = BoardRules_AcceptedVersion($user_info['id']) < (int) $modSettings['boardrules_version'];
	if (!$needs)
		$_SESSION['boardrules_accepted'] = $current;

	return $needs;
}

function BoardRules_AcceptedVersion($id_member)
{
	global $smcFunc;

	$id_member = (int) $id_member;
	if (($version = cache_get_data('boardrules_acc_' . $id_member, 600)) !== null)
		return (int) $version;

	$request = $smcFunc['db_query']('', '
		SELECT version
		FROM {db_prefix}boardrules_accept
		WHERE id_member = {int:member}',
		array('member' => $id_member)
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	$version = !empty($row) ? (int) $row['version'] : 0;
	cache_put_data('boardrules_acc_' . $id_member, $version, 600);

	return $version;
}

/**
 * Sends members who still need to accept to the rules page.
 */
function BoardRules_ForceAcceptance()
{
	global $modSettings, $user_info;

	if (empty($modSettings['boardrules_force_accept']) || $user_info['is_guest'] || $user_info['is_admin'])
		return;

	// SSI pages (portals, external scripts) load the theme too, but should
	// never be redirected.
	if (SMF === 'SSI')
		return;

	if (isset($_REQUEST['xml']) || isset($_REQUEST['api']) || isset($_REQUEST['ajax']))
		return;

	// SMF sends members to action=agreement in the same way when there's a
	// new registration agreement or privacy policy. Anything it lets through
	// has to be let through here too, or the two would redirect to each other
	// forever.
	$allowed = array(
		'rules' => true,
		'agreement' => true,
		'acceptagreement' => true,
		'login' => true,
		'login2' => true,
		'logintfa' => true,
		'logout' => true,
		'pm' => array('sa' => array('popup')),
		'profile' => array('area' => array('popup', 'alerts_popup')),
		'keepalive' => true,
		'jsoption' => true,
		'verificationcode' => true,
		'dlattach' => true,
		'helpadmin' => true,
		'reminder' => true,
		'activate' => true,
		'viewsmfile' => true,
		'about:unknown' => true,
		'xmlhttp' => true,
		'.xml' => true,
	);
	if (is_filtered_request($allowed, 'action'))
		return;

	if (!BoardRules_NeedsAcceptance())
		return;

	redirectexit('action=rules;force');
}

/**
 * Do new members have to agree to the rules before they can register?
 */
function BoardRules_RegistrationNeedsRules()
{
	global $modSettings;

	if (empty($modSettings['boardrules_reg_accept']))
		return false;

	// 3 means that registration is switched off.
	return empty($modSettings['registration_method']) || $modSettings['registration_method'] != 3;
}

/* -------------------------------------------------------------------------
 * Data helpers
 * ---------------------------------------------------------------------- */

/**
 * A short summary of the rules, kept with SMF's own settings so that it costs
 * nothing to read: which languages are used, and which boards have rules of
 * their own.
 *
 * @param bool $rebuild The rules have changed
 * @return array array('langs' => string[], 'boards' => int[])
 */
function BoardRules_Index($rebuild = false)
{
	global $modSettings, $smcFunc;

	if (!$rebuild && isset($modSettings['boardrules_index']))
	{
		$index = json_decode($modSettings['boardrules_index'], true);
		if (isset($index['langs'], $index['boards']))
			return $index;
	}

	$langs = $boards = array();
	$request = $smcFunc['db_query']('', '
		SELECT lang, NULL AS boards
		FROM {db_prefix}boardrules_categories
		WHERE enabled = {int:on}
		UNION ALL
		SELECT lang, boards
		FROM {db_prefix}boardrules_rules
		WHERE enabled = {int:on}',
		array('on' => 1)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		if ($row['lang'] !== '')
			$langs[$row['lang']] = $row['lang'];
		foreach (BoardRules_ParseBoards($row['boards']) as $id_board)
			$boards[$id_board] = $id_board;
	}
	$smcFunc['db_free_result']($request);

	sort($langs);
	sort($boards);
	$index = array('langs' => $langs, 'boards' => $boards);
	updateSettings(array('boardrules_index' => json_encode($index)));

	return $index;
}

/**
 * Rules that target a specific board, in the member's language.
 */
function BoardRules_GetBoardRules($id_board)
{
	global $smcFunc, $modSettings;

	// Most boards don't have any.
	$index = BoardRules_Index();
	if (!in_array($id_board, $index['boards'], true))
		return array();

	$lang = BoardRules_EffectiveLang();
	$key = 'boardrules_board_' . $id_board . '_' . (int) (isset($modSettings['boardrules_rev']) ? $modSettings['boardrules_rev'] : 0) . '_' . md5($lang);
	if (($rows = cache_get_data($key, 3600)) === null)
	{
		$rows = array();
		$request = $smcFunc['db_query']('', '
			SELECT r.id_rule, r.title, r.body, r.penalty, r.updated
			FROM {db_prefix}boardrules_rules AS r
				INNER JOIN {db_prefix}boardrules_categories AS c ON (c.id_cat = r.id_cat)
			WHERE FIND_IN_SET({int:board}, r.boards) != 0
				AND r.enabled = {int:on}
				AND c.enabled = {int:on}
				AND r.lang IN ({array_string:langs})
				AND c.lang IN ({array_string:langs})
			ORDER BY c.cat_order, c.id_cat, r.rule_order, r.id_rule',
			array('board' => $id_board, 'on' => 1, 'langs' => array_unique(array('', $lang)))
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = $row;
		$smcFunc['db_free_result']($request);

		cache_put_data($key, $rows, 3600);
	}

	$rules = array();
	foreach ($rows as $row)
		$rules[] = array(
			'id' => (int) $row['id_rule'],
			'title' => $row['title'],
			'body' => parse_bbc($row['body'], true, 'boardrules_' . $row['id_rule'] . '_' . $row['updated']),
			'penalty' => $row['penalty'],
		);

	return $rules;
}

/**
 * Languages that have at least one language-specific category or rule.
 */
function BoardRules_UsedLanguages()
{
	$index = BoardRules_Index();

	return $index['langs'];
}

/**
 * Member language if rules exist in it, else the forum default, else neutral
 * only.
 */
function BoardRules_EffectiveLang()
{
	global $user_info, $language;

	$used = BoardRules_UsedLanguages();
	$want = !empty($user_info['language']) ? $user_info['language'] : $language;

	if (in_array($want, $used, true))
		return $want;
	if (in_array($language, $used, true))
		return $language;

	return '';
}

function BoardRules_ParseBoards($csv)
{
	$csv = trim((string) $csv);
	if ($csv === '')
		return array();

	return array_values(array_filter(array_map('intval', explode(',', $csv))));
}

function BoardRules_CurrentAction()
{
	return isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
}

function BoardRules_LoadTemplateOnce()
{
	static $loaded = false;

	if (!$loaded)
	{
		loadTemplate('BoardRules');

		// Kept out of SMF's combined file, or every page that shows rules
		// would get its own copy of the whole forum stylesheet.
		loadCSSFile('boardrules.css', array('minimize' => false), 'smf_boardrules');
		$loaded = true;
	}
}
