<?php
/**
 * Salesforce Integration: the admin pages.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.3.0
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * Picks the admin page to show.
 */
function bssf_admin()
{
	global $context, $sourcedir, $txt;

	isAllowedTo('bssf_manage');
	require_once($sourcedir . '/Salesforce.php');
	loadLanguage('Salesforce');

	$pages = array(
		'overview' => 'bssf_admin_overview',
		'settings' => 'bssf_admin_settings',
		'connection' => 'bssf_admin_connection',
		'log' => 'bssf_admin_log',
	);
	$page = isset($_REQUEST['sa'], $pages[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'overview';

	$context['page_title'] = $txt['bssf_title'];
	$context['sub_action'] = $page;
	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['bssf_title'],
		'description' => $txt['bssf_' . $page . '_desc'],
	);

	loadTemplate('SalesforceAdmin');
	loadCSSFile('salesforce.css', array('default_theme' => true, 'minimize' => false, 'seed' => BSSF_VERSION), 'bssf');
	$pages[$page]();
}

/**
 * Whether one of a page's buttons was pressed. It checks the session too.
 *
 * @param string $button The button's name
 * @return bool
 */
function bssf_pressed($button)
{
	static $checked = false;

	if (!isset($_POST[$button]))
		return false;

	if (!$checked)
	{
		checkSession();
		validateToken('bssf-admin');
		$checked = true;
	}

	return true;
}

/**
 * Goes back to a page after a button has done its work.
 *
 * @param string $page The page
 * @param string $message Which of the bssf_did_ messages to show
 */
function bssf_done($page, $message)
{
	$_SESSION['bssf_did'] = $message;
	redirectexit('action=admin;area=salesforce;sa=' . $page);
}

/**
 * Gets a page with buttons ready.
 *
 * @param string $page The page
 */
function bssf_page($page)
{
	global $context, $scripturl, $txt;

	$context['sub_template'] = 'bssf_' . $page;
	$context['bssf_url'] = $scripturl . '?action=admin;area=salesforce;sa=';
	$context['bssf_did'] = isset($_SESSION['bssf_did']) ? ($txt['bssf_did_' . $_SESSION['bssf_did']] ?? '') : '';
	unset($_SESSION['bssf_did']);
	createToken('bssf-admin');
}

/**
 * Shows where the integration stands and what the server is missing.
 */
function bssf_admin_overview()
{
	global $context;

	$context['bssf_status'] = bssf_status();
	$context['bssf_requirements'] = bssf_requirements();

	bssf_page('overview');
}

/**
 * Shows and saves the settings.
 */
function bssf_admin_settings()
{
	global $context, $scripturl, $sourcedir, $txt;

	require_once($sourcedir . '/ManageServer.php');

	// Without what it needs, it can be switched off but not on.
	$supported = bssf_supported();
	$config_vars = array(
		array('check', 'bssf_enabled', 'disabled' => !$supported),
		array('title', 'bssf_limits'),
		array('int', 'bssf_max_calls', 'min' => 0, 'subtext' => $txt['bssf_max_calls_help']),
		array('int', 'bssf_max_usage', 'min' => 1, 'max' => 100, 'subtext' => $txt['bssf_max_usage_help'], 'postinput' => '%'),
		array('check', 'bssf_log_calls', 'subtext' => $txt['bssf_log_calls_help']),
	);

	if (isset($_GET['save']))
	{
		checkSession();
		if (!$supported)
			unset($_POST['bssf_enabled']);

		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=salesforce;sa=settings');
	}

	$context['post_url'] = $scripturl . '?action=admin;area=salesforce;sa=settings;save';
	$context['settings_title'] = $txt['settings'];
	if (!$supported)
		$context['settings_message'] = array('label' => $txt['bssf_status_unsupported_help'], 'tag' => 'div', 'class' => 'errorbox');
	$context['sub_template'] = 'show_settings';
	prepareDBSettingContext($config_vars);
}

/**
 * Connects the forum to a Salesforce org.
 */
function bssf_admin_connection()
{
	global $context, $modSettings, $sourcedir, $txt;

	isAllowedTo('admin_forum');
	require_once($sourcedir . '/Salesforce-Connection.php');
	require_once($sourcedir . '/Salesforce-Api.php');

	$context['bssf_error'] = '';
	if (bssf_pressed('disconnect'))
	{
		updateSettings(array_fill_keys(array('bssf_client', 'bssf_secret', 'bssf_token', 'bssf_connected', 'bssf_org'), null));
		bssf_done('connection', 'disconnect');
	}

	if (bssf_pressed('connect') && bssf_supported())
	{
		$domain = bssf_clean_domain((string) ($_POST['bssf_domain'] ?? ''));
		$client = trim((string) ($_POST['bssf_client'] ?? ''));
		$secret = trim((string) ($_POST['bssf_secret'] ?? ''));
		if ($domain === '')
			$context['bssf_error'] = $txt['bssf_bad_domain'];
		elseif (!preg_match('~^[A-Za-z0-9._]{20,300}$~', $client))
			$context['bssf_error'] = $txt['bssf_bad_client'];
		elseif ($secret === '' && (empty($modSettings['bssf_secret']) || $domain !== ($modSettings['bssf_domain'] ?? '')))
			$context['bssf_error'] = $txt['bssf_bad_secret'];
		else
		{
			// SMF only forgets a null on the next page, and this one goes on to
			// use them.
			$set = array('bssf_domain' => $domain, 'bssf_client' => $client, 'bssf_token' => '', 'bssf_connected' => '0', 'bssf_org' => '', 'bssf_pause' => '0');
			if ($secret !== '')
				$set['bssf_secret'] = bssf_encrypt($secret);
			updateSettings($set);

			$result = bssf_test();
			if (isset($result['name']))
			{
				updateSettings(array('bssf_connected' => '1', 'bssf_org' => $result['name']));
				bssf_log('connect', $result['name']);
				bssf_done('connection', 'connect');
			}
			bssf_log('connect', trim($result['error'] . ' ' . $result['message']), true);
			$context['bssf_error'] = sprintf($txt['bssf_test_failed'], htmlspecialchars(trim($result['error'] . ': ' . $result['message'], ': '), ENT_QUOTES, 'UTF-8'))
				. (isset($txt['bssf_why_' . $result['error']]) ? '<br>' . $txt['bssf_why_' . $result['error']] : '');
		}
	}

	$typed = $context['bssf_error'] !== '' && isset($_POST['connect']);
	$context['bssf_domain'] = htmlspecialchars((string) ($typed ? $_POST['bssf_domain'] : $modSettings['bssf_domain'] ?? ''), ENT_QUOTES, 'UTF-8');
	$context['bssf_client'] = htmlspecialchars((string) ($typed ? $_POST['bssf_client'] : $modSettings['bssf_client'] ?? ''), ENT_QUOTES, 'UTF-8');
	$context['bssf_has_secret'] = !empty($modSettings['bssf_secret']);
	$context['bssf_connected'] = !empty($modSettings['bssf_connected']);
	$context['bssf_org'] = htmlspecialchars($modSettings['bssf_org'] ?? '', ENT_QUOTES, 'UTF-8');
	$context['bssf_kind'] = bssf_domain_kind($modSettings['bssf_domain'] ?? '');
	bssf_page('connection');
}

/**
 * Shows the log.
 */
function bssf_admin_log()
{
	global $context, $smcFunc, $sourcedir, $txt;

	require_once($sourcedir . '/Salesforce-Api.php');
	if (bssf_pressed('clear'))
	{
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}bssf_log',
			array()
		);
		bssf_done('log', 'clear');
	}
	$context['bssf_only_errors'] = isset($_GET['errors']);
	$context['bssf_calls'] = bssf_calls_today();
	$context['bssf_usage'] = bssf_org_usage();

	bssf_list($context['bssf_only_errors'] ? 'log;errors' : 'log', $txt['bssf_none_log'], '
		FROM {db_prefix}bssf_log
		WHERE error >= {int:least}',
		'logged, event, error, code, detail',
		'id_log DESC',
		array(
			'least' => $context['bssf_only_errors'] ? 1 : 0,
		),
		array(
			'bssf_col_when' => function ($row)
			{
				return timeformat($row['logged']);
			},
			'bssf_col_event' => function ($row)
			{
				global $txt;

				return '<span class="' . ($row['error'] ? 'bssf_no' : 'bssf_yes') . '">' . ($txt['bssf_event_' . $row['event']] ?? $row['event']) . '</span>';
			},
			'bssf_col_detail' => function ($row)
			{
				return htmlspecialchars($row['detail'], ENT_QUOTES, 'UTF-8') . ($row['code'] ? ' <span class="smalltext">(' . (int) $row['code'] . ')</span>' : '');
			},
		)
	);
	bssf_page('log');
}

/**
 * Makes a list with pages.
 *
 * @param string $page The page it's on
 * @param string $none What to say if it's empty
 * @param string $from The query, from FROM onwards
 * @param string $select The columns
 * @param string $order What to sort by
 * @param array $values The query's values
 * @param array $columns What to show, with the function that shows it
 */
function bssf_list($page, $none, $from, $select, $order, $values, $columns)
{
	global $scripturl, $sourcedir, $txt;

	require_once($sourcedir . '/Subs-List.php');
	$list = array(
		'id' => 'bssf_list',
		'items_per_page' => 30,
		'no_items_label' => $none,
		'base_href' => $scripturl . '?action=admin;area=salesforce;sa=' . $page,
		'get_items' => array(
			'function' => function ($start, $limit) use ($select, $from, $order, $values)
			{
				return bssf_rows('
		SELECT ' . $select . $from . '
		ORDER BY ' . $order . '
		LIMIT {int:start}, {int:limit}',
					$values + array('start' => $start, 'limit' => $limit)
				);
			},
		),
		'get_count' => array(
			'function' => function () use ($from, $values)
			{
				return (int) bssf_rows('
		SELECT COUNT(*) AS items' . $from, $values)[0]['items'];
			},
		),
		'columns' => array(),
	);
	foreach ($columns as $name => $show)
		$list['columns'][$name] = array(
			'header' => array('value' => $txt[$name], 'class' => 'lefttext'),
			'data' => array('function' => $show),
		);
	createList($list);
}
