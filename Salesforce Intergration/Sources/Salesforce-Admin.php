<?php
/**
 * Salesforce Integration: the admin pages.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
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
		'members' => 'bssf_admin_members',
		'mapping' => 'bssf_admin_mapping',
		'forms' => 'bssf_admin_forms',
		'people' => 'bssf_admin_people',
		'queue' => 'bssf_admin_queue',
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
	loadCSSFile('salesforce.css', array('default_theme' => true, 'minimize' => false, 'seed' => rawurlencode(BSSF_VERSION)), 'bssf');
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
	global $modSettings, $sourcedir;

	$context['bssf_status'] = bssf_status();
	$context['bssf_requirements'] = bssf_requirements();

	require_once($sourcedir . '/Salesforce-Queue.php');
	require_once($sourcedir . '/Salesforce-Members.php');

	// One query for every kind of link, however many there are.
	$counts = array('member' => 0, 'case' => 0, 'closed' => 0, 'ticket' => 0, 'lead' => 0, 'order' => 0, 'comments' => 0);
	foreach (bssf_rows('
		SELECT kind, CASE WHEN extra = {string:closed} THEN 1 ELSE 0 END AS is_closed, COUNT(*) AS items
		FROM {db_prefix}bssf_links
		WHERE state = {int:fine}
			AND sf_id != {string:blank}
		GROUP BY kind, CASE WHEN extra = {string:closed} THEN 1 ELSE 0 END',
		array(
			'closed' => 'closed',
			'fine' => 0,
			'blank' => '',
		)
	) as $row)
	{
		$kind = in_array($row['kind'], array('reply', 'comment'), true) ? 'comments' : $row['kind'];
		if (isset($counts[$kind]))
			$counts[$kind] += (int) $row['items'];
		if ($row['is_closed'])
			$counts['closed'] += (int) $row['items'];
	}
	$context['bssf_counts'] = $counts;
	$context['bssf_queue'] = bssf_queue_counts();
	$context['bssf_calls'] = bssf_calls_today();
	$context['bssf_usage'] = bssf_org_usage();
	$context['bssf_last_run'] = (int) ($modSettings['bssf_last_run'] ?? 0);
	$context['bssf_total'] = bssf_member_object() === '' ? 0 : bssf_member_counts()['total'];

	// What an admin might want to look into.
	$context['bssf_problems'] = array();
	if ($context['bssf_status'] === 'ready')
	{
		$task = bssf_rows('
			SELECT disabled
			FROM {db_prefix}scheduled_tasks
			WHERE task = {string:task}',
			array(
				'task' => 'bssf_sync',
			)
		);
		if (!$task || $task[0]['disabled'])
			$context['bssf_problems'][] = 'task';
		elseif ($context['bssf_last_run'] && $context['bssf_last_run'] < time() - 7200)
			$context['bssf_problems'][] = 'late';
	}
	if ($context['bssf_queue']['failed'])
		$context['bssf_problems'][] = 'failed';
	if (bssf_unchecked_emails())
		$context['bssf_problems'][] = 'emails';

	bssf_page('overview');
}

/**
 * Shows and saves the settings.
 */
function bssf_admin_settings()
{
	global $context, $scripturl, $sourcedir, $txt;

	require_once($sourcedir . '/ManageServer.php');
	loadLanguage('ManageSettings');

	// Without what it needs, it can be switched off but not on.
	$supported = bssf_supported();
	$groups = array();
	foreach (bssf_rows('
		SELECT id_group, group_name
		FROM {db_prefix}membergroups
		WHERE id_group != {int:moderator}
		ORDER BY min_posts, group_name',
		array(
			'moderator' => 3,
		)
	) as $row)
		$groups[(int) $row['id_group']] = $row['group_name'];
	$config_vars = array(
		array('check', 'bssf_enabled', 'disabled' => !$supported),
		array('title', 'bssf_members'),
		array('select', 'bssf_member_object', array('none' => $txt['bssf_object_none'], 'Contact' => $txt['bssf_object_contact'], 'Lead' => $txt['bssf_object_lead'])),
		array('select', 'bssf_member_groups', $groups, 'multiple' => true, 'size' => min(8, count($groups)), 'subtext' => $txt['bssf_member_groups_help']),
		array('check', 'bssf_overwrite', 'subtext' => $txt['bssf_overwrite_help']),
		array('text', 'bssf_company', 40, 'subtext' => $txt['bssf_company_help']),
		array('title', 'bssf_cases'),
		array('boards', 'bssf_case_boards'),
		array('select', 'bssf_case_replies', array('none' => $txt['bssf_replies_none'], 'chosen' => $txt['bssf_replies_chosen'], 'all' => $txt['bssf_replies_all'])),
		array('text', 'bssf_case_origin', 20, 'subtext' => $txt['bssf_case_origin_help']),
		array('check', 'bssf_post_comments', 'subtext' => $txt['bssf_post_comments_help']),
		array('check', 'bssf_post_status'),
		array('check', 'bssf_lock_closed', 'subtext' => $txt['bssf_lock_closed_help']),
		array('text', 'bssf_poster', 30, 'subtext' => $txt['bssf_poster_help']),
		array('int', 'bssf_case_minutes', 'min' => 5, 'max' => 1440, 'postinput' => $txt['bssf_minutes']),
		array('title', 'bssf_leads'),
		array('text', 'bssf_lead_source', 20, 'subtext' => $txt['bssf_lead_source_help']),
		array('title', 'bssf_privacy'),
		array('check', 'bssf_consent', 'subtext' => $txt['bssf_consent_help']),
		array('check', 'bssf_erase', 'subtext' => $txt['bssf_erase_help']),
		array('title', 'bssf_limits'),
		array('int', 'bssf_max_calls', 'min' => 0, 'subtext' => $txt['bssf_max_calls_help']),
		array('int', 'bssf_max_usage', 'min' => 1, 'max' => 100, 'subtext' => $txt['bssf_max_usage_help'], 'postinput' => '%'),
		array('check', 'bssf_log_calls', 'subtext' => $txt['bssf_log_calls_help']),
	);

	// These only show up if there's something for them to work with.
	$extra = array();
	if (bssf_has_mod('tickets'))
		$extra[] = array('check', 'bssf_tickets', 'subtext' => $txt['bssf_tickets_help']);
	if (bssf_has_mod('store'))
	{
		$extra[] = array('check', 'bssf_orders', 'subtext' => $txt['bssf_orders_help']);
		$extra[] = array('text', 'bssf_order_stage', 20, 'subtext' => $txt['bssf_order_stage_help']);
	}
	if ($extra)
		$config_vars = array_merge($config_vars, array(array('title', 'bssf_other_mods')), $extra);

	if (isset($_GET['save']))
	{
		checkSession();
		if (!$supported)
			unset($_POST['bssf_enabled']);

		// SMF skips a list with nothing picked, so it could never be cleared.
		if (empty($_POST['bssf_member_groups']))
		{
			unset($_POST['bssf_member_groups']);
			updateSettings(array('bssf_member_groups' => ''));
		}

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
	global $boardurl;

	isAllowedTo('admin_forum');
	require_once($sourcedir . '/Salesforce-Connection.php');
	require_once($sourcedir . '/Salesforce-Api.php');
	require_once($sourcedir . '/Salesforce-SignIn.php');

	$context['bssf_error'] = '';
	if (bssf_pressed('disconnect'))
	{
		updateSettings(array_fill_keys(array('bssf_client', 'bssf_secret', 'bssf_token', 'bssf_connected', 'bssf_org'), null));
		bssf_done('connection', 'disconnect');
	}

	if (bssf_pressed('save_sso'))
	{
		$site = trim((string) ($_POST['bssf_sso_site'] ?? ''));
		if ($site !== '' && bssf_clean_site($site) === '')
			$context['bssf_error'] = $txt['bssf_bad_site'];
		else
		{
			updateSettings(array(
				'bssf_sso' => empty($_POST['bssf_sso']) ? '0' : '1',
				'bssf_sso_join' => empty($_POST['bssf_sso_join']) ? '0' : '1',
				'bssf_sso_site' => bssf_clean_site($site),
			));
			bssf_done('connection', 'save');
		}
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
			// Another org has other records, so the links mean nothing there.
			if (!empty($modSettings['bssf_domain']) && $domain !== $modSettings['bssf_domain'])
				bssf_forget_links();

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
	$context['bssf_callback'] = $boardurl . '/salesforce-signin.php';
	$context['bssf_sso_site'] = htmlspecialchars($modSettings['bssf_sso_site'] ?? '', ENT_QUOTES, 'UTF-8');
	$context['bssf_sso'] = !empty($modSettings['bssf_sso']);
	$context['bssf_sso_join'] = !empty($modSettings['bssf_sso_join']);
	bssf_page('connection');
}

/**
 * Forgets everything that's linked, for when the forum moves to another org.
 */
function bssf_forget_links()
{
	global $smcFunc;
	global $sourcedir;

	require_once($sourcedir . '/Salesforce-Updates.php');
	foreach (bssf_rows('
		SELECT local_id, extra
		FROM {db_prefix}bssf_links
		WHERE kind = {string:kind}
			AND extra != {string:blank}',
		array(
			'kind' => 'member',
			'blank' => '',
		)
	) as $row)
		bssf_change_groups((int) $row['local_id'], array(), array_map('intval', explode(',', $row['extra'])));
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bssf_details',
		array()
	);

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bssf_links',
		array()
	);
}

/**
 * Shows which members are linked, and sends them.
 */
function bssf_admin_members()
{
	global $context, $smcFunc, $sourcedir, $txt;

	require_once($sourcedir . '/Salesforce-Members.php');
	$context['bssf_object'] = bssf_member_object();
	$context['bssf_error'] = '';
	$ready = bssf_status() === 'ready' && $context['bssf_object'] !== '';

	if ($ready && bssf_pressed('send_one'))
	{
		$name = $smcFunc['htmlspecialchars'](trim((string) ($_POST['member'] ?? '')), ENT_QUOTES);
		$found = bssf_rows('
			SELECT id_member
			FROM {db_prefix}members
			WHERE member_name = {string:name}
				OR real_name = {string:name}
			LIMIT 1',
			array(
				'name' => $name,
			)
		);
		if (!$found)
			$context['bssf_error'] = $txt['bssf_no_member'];
		else
		{
			$id = (int) $found[0]['id_member'];
			$result = bssf_send_members(array($id))[$id];
			if (!empty($result['ok']) && empty(bssf_links('member', array($id))[$id]['sf_id']))
				$context['bssf_error'] = $txt['bssf_not_eligible'];
			elseif (!empty($result['ok']))
				bssf_done('members', 'send_one');
			else
				$context['bssf_error'] = sprintf($txt['bssf_send_failed'], htmlspecialchars($result['message'], ENT_QUOTES, 'UTF-8'));
		}
	}
	if ($ready && bssf_pressed('send_all'))
	{
		bssf_queue_everyone();
		bssf_done('members', 'send_all');
	}

	$context['bssf_ready'] = $ready;
	$context['bssf_counts'] = $context['bssf_object'] === '' ? array('total' => 0, 'linked' => 0, 'refused' => 0) : bssf_member_counts();
	bssf_list('members', $txt['bssf_none_members'], '
		FROM {db_prefix}bssf_links AS l
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = l.local_id)
		WHERE l.kind = {string:kind}',
		'l.local_id, l.object, l.sf_id, l.made, l.synced, l.state, l.error, mem.real_name',
		'l.state DESC, l.synced DESC, l.local_id DESC',
		array(
			'kind' => 'member',
		),
		array(
			'bssf_col_member' => function ($row)
			{
				global $scripturl;

				return '<a href="' . $scripturl . '?action=profile;u=' . $row['local_id'] . '">' . $row['real_name'] . '</a>';
			},
			'bssf_col_record' => 'bssf_record_link',
			'bssf_col_how' => function ($row)
			{
				global $txt;

				return $row['sf_id'] === '' ? '' : $txt[$row['made'] ? 'bssf_how_made' : 'bssf_how_found'];
			},
			'bssf_col_when' => function ($row)
			{
				return $row['synced'] ? timeformat($row['synced']) : '';
			},
			'bssf_col_state' => function ($row)
			{
				global $txt;

				return $txt['bssf_state_' . (int) $row['state']] . ($row['error'] === '' ? '' : '<br><span class="smalltext">' . htmlspecialchars($row['error'], ENT_QUOTES, 'UTF-8') . '</span>');
			},
		)
	);
	bssf_page('members');
}

/**
 * A link to a record in Salesforce.
 *
 * @param array $row A row from the links table
 * @return string
 */
function bssf_record_link($row)
{
	global $modSettings;

	return $row['sf_id'] === '' ? '' : '<a href="https://' . $modSettings['bssf_domain'] . '/' . $row['sf_id'] . '" target="_blank" rel="noopener">' . $row['object'] . ' ' . $row['sf_id'] . '</a>';
}

/**
 * Chooses which forum details go in which Salesforce fields.
 */
function bssf_admin_mapping()
{
	global $context, $sourcedir, $txt;

	require_once($sourcedir . '/Salesforce-Members.php');
	$object = bssf_member_object();
	$context['bssf_object'] = $object;
	$context['bssf_error'] = '';
	$context['bssf_fields'] = array();
	$context['bssf_lines'] = array();

	if ($object !== '' && bssf_pressed('reset'))
	{
		updateSettings(array('bssf_map_' . strtolower($object) => null));
		bssf_done('mapping', 'reset');
	}

	if ($object !== '' && bssf_status() === 'ready')
	{
		$answer = bssf_fields($object);
		if (isset($answer['fields']))
			$context['bssf_fields'] = $answer['fields'];
		else
			$context['bssf_error'] = sprintf($txt['bssf_no_fields'], htmlspecialchars(trim($answer['error'] . ' ' . $answer['message']), ENT_QUOTES, 'UTF-8'));
	}

	if ($context['bssf_fields'])
	{
		$sources = bssf_sources();
		$context['bssf_sources'] = $sources;
		$context['bssf_lines'] = bssf_map($object);

		if (bssf_pressed('save'))
		{
			$map = array();
			foreach ((array) ($_POST['field'] ?? array()) as $number => $field)
			{
				$source = $_POST['source'][$number] ?? '';
				if (!is_string($field) || !is_string($source) || !isset($context['bssf_fields'][$field]) || ($source !== 'text' && !isset($sources[$source])))
					continue;
				$map[$field] = array(
					'field' => $field,
					'source' => $source,
					'text' => $source === 'text' ? bssf_cut($_POST['text'][$number] ?? '', 255) : '',
					'type' => $context['bssf_fields'][$field]['type'],
					'length' => $context['bssf_fields'][$field]['length'],
				);
			}
			$context['bssf_lines'] = array_values($map);

			// Salesforce refuses records without these.
			$missing = array();
			foreach ($context['bssf_fields'] as $name => $field)
				if ($field['required'] && !isset($map[$name]))
					$missing[] = htmlspecialchars($field['label'], ENT_QUOTES, 'UTF-8');
			if ($missing)
				$context['bssf_error'] = sprintf($txt['bssf_map_missing'], implode(', ', $missing));
			else
			{
				updateSettings(array('bssf_map_' . strtolower($object) => json_encode(array_values($map))));
				bssf_done('mapping', 'save');
			}
		}
	}

	bssf_page('mapping');
}

/**
 * Shows what's waiting and what was given up on.
 */
function bssf_admin_queue()
{
	global $context, $smcFunc, $sourcedir, $txt;

	require_once($sourcedir . '/Salesforce-Queue.php');
	if (bssf_pressed('run'))
	{
		$did = 'busy';
		if (bssf_status() === 'ready' && bssf_lock())
		{
			try
			{
				bssf_run_queue();
			}
			finally
			{
				bssf_unlock();
			}
			$did = 'run';
		}
		bssf_done('queue', $did);
	}
	if (bssf_pressed('retry'))
	{
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bssf_queue
			SET state = {int:waiting}, tries = {int:some}, next_try = {int:now}
			WHERE state = {int:failed}',
			array(
				'waiting' => 0,
				'some' => 1,
				'now' => 0,
				'failed' => 1,
			)
		);
		bssf_done('queue', 'retry');
	}
	if (bssf_pressed('clear'))
	{
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}bssf_queue
			WHERE state = {int:failed}',
			array(
				'failed' => 1,
			)
		);
		bssf_done('queue', 'clear');
	}

	$context['bssf_queue'] = bssf_queue_counts();
	$context['bssf_ready'] = bssf_status() === 'ready';
	bssf_list('queue', $txt['bssf_none_queue'], '
		FROM {db_prefix}bssf_queue AS q
			LEFT JOIN {db_prefix}members AS mem ON (q.kind = {string:member} AND mem.id_member = q.local_id)',
		'q.*, mem.real_name',
		'q.state DESC, q.next_try, q.added, q.local_id',
		array(
			'member' => 'member',
		),
		array(
			'bssf_col_item' => function ($row)
			{
				global $scripturl, $txt;

				$links = array(
					'member' => '?action=profile;u=',
					'case' => '?topic=',
					'lead' => '?topic=',
					'reply' => '?msg=',
					'ticket' => '?action=tickets;sa=view;id=',
				);
				$name = $row['real_name'] ?? sprintf($txt['bssf_kind_' . $row['kind']] ?? '%d', $row['local_id']);

				return isset($links[$row['kind']]) ? '<a href="' . $scripturl . $links[$row['kind']] . $row['local_id'] . '">' . $name . '</a>' : $name;
			},
			'bssf_col_added' => function ($row)
			{
				return timeformat($row['added']);
			},
			'bssf_col_tries' => function ($row)
			{
				return (int) $row['tries'];
			},
			'bssf_col_state' => function ($row)
			{
				global $txt;

				return $txt[$row['state'] ? 'bssf_failed' : 'bssf_waiting'] . ($row['error'] === '' ? '' : '<br><span class="smalltext">' . htmlspecialchars($row['error'], ENT_QUOTES, 'UTF-8') . '</span>');
			},
		)
	);
	bssf_page('queue');
}

/**
 * Topic Forms: chooses which forms make leads and where the answers go.
 */
function bssf_admin_forms()
{
	global $context, $sourcedir, $txt;

	if (!is_file($sourcedir . '/TopicForms-Shared.php'))
		redirectexit('action=admin;area=salesforce');

	require_once($sourcedir . '/Salesforce-Leads.php');
	$context['bssf_error'] = '';
	$context['bssf_fields'] = array();
	$context['bssf_forms'] = array();
	$context['bssf_chosen'] = bssf_lead_forms();

	foreach (bssf_rows('
		SELECT f.id_board, f.title, f.fields_json, b.name
		FROM {db_prefix}bstf_forms AS f
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = f.id_board)
		WHERE f.enabled = {int:on}
		ORDER BY b.board_order',
		array(
			'on' => 1,
		)
	) as $row)
	{
		$fields = json_decode($row['fields_json'], true);
		$context['bssf_forms'][(int) $row['id_board']] = array(
			'name' => $row['name'] . ($row['title'] === '' ? '' : ': ' . htmlspecialchars(bssf_plain($row['title']), ENT_QUOTES, 'UTF-8')),
			'fields' => is_array($fields) ? array_column($fields, 'label', 'key') : array(),
		);
	}

	if (bssf_status() === 'ready' && $context['bssf_forms'])
	{
		$answer = bssf_fields('Lead');
		if (isset($answer['fields']))
			$context['bssf_fields'] = $answer['fields'];
		else
			$context['bssf_error'] = sprintf($txt['bssf_no_fields'], htmlspecialchars(trim($answer['error'] . ' ' . $answer['message']), ENT_QUOTES, 'UTF-8'));
	}

	if ($context['bssf_fields'] && bssf_pressed('save'))
	{
		$chosen = array();
		foreach ($context['bssf_forms'] as $board => $form)
		{
			if (empty($_POST['on'][$board]))
				continue;

			$chosen[$board] = array();
			foreach ($form['fields'] as $key => $label)
			{
				$field = $_POST['to'][$board][$key] ?? '';
				if (is_string($field) && isset($context['bssf_fields'][$field]))
					$chosen[$board][$key] = array('field' => $field, 'type' => $context['bssf_fields'][$field]['type'], 'length' => $context['bssf_fields'][$field]['length']);
			}
		}
		updateSettings(array('bssf_lead_forms' => $chosen ? json_encode($chosen, JSON_FORCE_OBJECT) : null));
		bssf_done('forms', 'save');
	}

	bssf_page('forms');
}

/**
 * Chooses what comes back for members: details for profiles, and groups.
 */
function bssf_admin_people()
{
	global $context, $modSettings, $sourcedir, $txt;

	isAllowedTo('admin_forum');
	require_once($sourcedir . '/Salesforce-Members.php');
	require_once($sourcedir . '/Salesforce-Updates.php');
	$object = bssf_member_object();
	$context['bssf_object'] = $object;
	$context['bssf_error'] = '';
	$context['bssf_groups'] = bssf_safe_groups();
	$context['bssf_group_field'] = $modSettings['bssf_group_field'] ?? 'Type';
	$context['bssf_rules'] = json_decode($modSettings['bssf_group_rules'] ?? '', true) ?: array();
	$context['bssf_shown'] = array_column(bssf_profile_fields($object), 'field');
	$context['bssf_fields'] = array();

	if (bssf_pressed('save_groups'))
	{
		$field = trim((string) ($_POST['group_field'] ?? ''));
		$rules = array();
		foreach ((array) ($_POST['value'] ?? array()) as $number => $value)
		{
			$group = (int) ($_POST['group'][$number] ?? 0);
			if (is_string($value) && trim($value) !== '' && isset($context['bssf_groups'][$group]))
				$rules[] = array('value' => bssf_cut($value, 100), 'group' => $group);
		}
		if (!preg_match('~^[A-Za-z][A-Za-z0-9_]{0,79}$~', $field))
			$context['bssf_error'] = $txt['bssf_bad_field'];
		else
		{
			updateSettings(array('bssf_group_field' => $field, 'bssf_group_rules' => $rules ? json_encode($rules) : null, 'bssf_next_people' => null));
			bssf_done('people', 'save');
		}
	}

	if ($object !== '' && bssf_status() === 'ready')
	{
		$answer = bssf_fields($object, true);
		if (isset($answer['fields']))
			$context['bssf_fields'] = $answer['fields'];
		else
			$context['bssf_error'] = sprintf($txt['bssf_no_fields'], htmlspecialchars(trim($answer['error'] . ' ' . $answer['message']), ENT_QUOTES, 'UTF-8'));
	}
	if ($context['bssf_fields'] && bssf_pressed('save_details'))
	{
		$fields = array();
		foreach ((array) ($_POST['show'] ?? array()) as $field)
			if (is_string($field) && isset($context['bssf_fields'][$field]))
				$fields[$field] = array('field' => $field, 'label' => $context['bssf_fields'][$field]['label'], 'type' => $context['bssf_fields'][$field]['type']);
		updateSettings(array('bssf_profile_fields' => $fields ? json_encode(array('object' => $object, 'fields' => array_values($fields))) : null, 'bssf_next_people' => null));
		bssf_done('people', 'save');
	}

	$context['bssf_unchecked'] = bssf_unchecked_emails();
	bssf_page('people');
}

/**
 * Whether groups are given out by email address on a forum that doesn't check
 * them. Someone could sign up with a customer's address.
 *
 * @return bool
 */
function bssf_unchecked_emails()
{
	global $modSettings;

	return !empty($modSettings['bssf_group_rules']) && ((int) ($modSettings['registration_method'] ?? 0) !== 1 || empty($modSettings['send_validation_onChange']));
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
