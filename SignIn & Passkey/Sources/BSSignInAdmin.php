<?php
/**
 * BoredSkull Sign-in & Passkeys 1.0.1: admin area and profile page.
 * ISC licence.
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/BSSignIn.php');

function BSSL_admin_areas(&$areas)
{
	global $txt;
	loadLanguage('BSSignIn');
	$areas['config']['areas']['modsettings']['subsections']['bssl'] = array($txt['bssl_title']);
}

function BSSL_admin_tab(&$subActions)
{
	global $context, $txt;
	loadLanguage('BSSignIn');
	$subActions['bssl'] = 'BSSL_admin';
	$context[$context['admin_menu_name']]['tab_data']['tabs']['bssl'] = array('label' => $txt['bssl_title'], 'description' => $txt['bssl_desc']);
}

function BSSL_profile_areas(&$areas)
{
	global $txt, $modSettings;
	loadLanguage('BSSignIn');
	$areas['edit_profile']['areas']['bssl_methods'] = array(
		'label' => $txt['bssl_profile_title'],
		'file' => 'BSSignInAdmin.php',
		'function' => 'BSSL_profile',
		'icon' => 'login',
		'enabled' => !empty($modSettings['bssl_enabled']),
		'permission' => array('own' => array('is_not_guest'), 'any' => array()),
	);
}

/** Would removing this sign-in method leave a social-only member with no way in? */
function BSSL_would_lock_out($member, $remove_link = 0, $remove_passkey = 0)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}bssl_social_members WHERE id_member = {int:m}', array('m' => (int) $member));
	$social_only = $smcFunc['db_num_rows']($r);
	$smcFunc['db_free_result']($r);
	if (!$social_only)
		return false;
	$r = $smcFunc['db_query']('', 'SELECT COUNT(*) AS c FROM {db_prefix}bssl_links WHERE id_member = {int:m} AND id_link != {int:l}', array('m' => (int) $member, 'l' => (int) $remove_link));
	$links = (int) $smcFunc['db_fetch_assoc']($r)['c'];
	$smcFunc['db_free_result']($r);
	$r = $smcFunc['db_query']('', 'SELECT COUNT(*) AS c FROM {db_prefix}bssl_passkeys WHERE id_member = {int:m} AND id_passkey != {int:p}', array('m' => (int) $member, 'p' => (int) $remove_passkey));
	$keys = (int) $smcFunc['db_fetch_assoc']($r)['c'];
	$smcFunc['db_free_result']($r);
	return $links + $keys === 0;
}

function BSSL_member_methods($member)
{
	global $smcFunc;
	$out = array('links' => array(), 'passkeys' => array());
	$r = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}bssl_links WHERE id_member = {int:m} ORDER BY provider', array('m' => (int) $member));
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$out['links'][$row['provider']] = $row;
	$smcFunc['db_free_result']($r);
	$r = $smcFunc['db_query']('', 'SELECT id_passkey, name, created_at, last_used, transports, aaguid FROM {db_prefix}bssl_passkeys WHERE id_member = {int:m} ORDER BY id_passkey', array('m' => (int) $member));
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$out['passkeys'][] = $row;
	$smcFunc['db_free_result']($r);
	return $out;
}

/** Unlink / remove passkey for a member. Throws on lock-out. */
function BSSL_remove_method($member, $kind, $id, $by)
{
	global $smcFunc;
	if ($kind === 'link')
	{
		if (BSSL_would_lock_out($member, $id, 0))
			throw new Exception('bssl_err_last_method');
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bssl_links WHERE id_link = {int:id} AND id_member = {int:m}', array('id' => (int) $id, 'm' => (int) $member));
		BSSL_log($member, 'unlink', 'link #' . (int) $id . ($by !== $member ? ' by #' . (int) $by : ''));
	}
	else
	{
		if (BSSL_would_lock_out($member, 0, $id))
			throw new Exception('bssl_err_last_method');
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bssl_passkeys WHERE id_passkey = {int:id} AND id_member = {int:m}', array('id' => (int) $id, 'm' => (int) $member));
		BSSL_log($member, 'passkey_remove', 'passkey #' . (int) $id . ($by !== $member ? ' by #' . (int) $by : ''));
	}
}

/** Renames one of the member's own passkeys. */
function BSSL_rename_passkey($member, $id, $name)
{
	global $smcFunc;
	$name = trim(preg_replace('/[\x00-\x1f\x7f]+/u', '', (string) $name));
	if ($name === '')
		throw new Exception('bssl_err_passkey_name');
	$smcFunc['db_query']('', 'UPDATE {db_prefix}bssl_passkeys SET name = {string:n} WHERE id_passkey = {int:id} AND id_member = {int:m}',
		array('n' => mb_substr($name, 0, 60), 'id' => (int) $id, 'm' => (int) $member));
}

/* ------------------------------------------------------------------------
 * Profile: Sign-in methods (own account)
 * --------------------------------------------------------------------- */

function BSSL_profile($memID)
{
	global $context, $txt, $user_info, $modSettings, $scripturl;
	loadLanguage('BSSignIn');
	loadTemplate('BSSignIn');
	if ((int) $memID !== (int) $user_info['id'])
		fatal_lang_error('no_access', false);
	$context['sub_template'] = 'bssl_profile';
	$context['page_title'] = $txt['bssl_profile_title'];
	$context['bssl_error'] = '';
	$context['bssl_url'] = $scripturl . '?action=profile;area=bssl_methods';
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession('post');
		try
		{
			if (isset($_POST['unlink']))
				BSSL_remove_method((int) $user_info['id'], 'link', (int) $_POST['unlink'], (int) $user_info['id']);
			elseif (isset($_POST['remove_passkey']))
				BSSL_remove_method((int) $user_info['id'], 'passkey', (int) $_POST['remove_passkey'], (int) $user_info['id']);
			elseif (isset($_POST['rename_passkey']))
				BSSL_rename_passkey((int) $user_info['id'], (int) $_POST['rename_passkey'], isset($_POST['pk_name'][(int) $_POST['rename_passkey']]) && is_string($_POST['pk_name'][(int) $_POST['rename_passkey']]) ? $_POST['pk_name'][(int) $_POST['rename_passkey']] : '');
			redirectexit('action=profile;area=bssl_methods;done');
		}
		catch (Exception $e)
		{
			$context['bssl_error'] = isset($txt[$e->getMessage()]) ? $txt[$e->getMessage()] : $txt['bssl_err_generic'];
		}
	}
	$context['bssl_methods'] = BSSL_member_methods($user_info['id']);
	$context['bssl_providers'] = BSSL_enabled_providers();
	$context['bssl_passkeys'] = !empty($modSettings['bssl_passkeys']);
	$context['bssl_linked'] = isset($_GET['linked']) ? BSSL_provider_name((string) $_GET['linked']) : '';
}

/* ------------------------------------------------------------------------
 * Admin
 * --------------------------------------------------------------------- */

function BSSL_admin()
{
	global $context, $txt, $smcFunc, $modSettings, $scripturl;
	isAllowedTo('admin_forum');
	loadLanguage('BSSignIn');
	loadTemplate('BSSignIn');
	$tabs = array('providers', 'settings', 'accounts', 'log');
	$tab = isset($_GET['tab']) && in_array($_GET['tab'], $tabs, true) ? $_GET['tab'] : 'providers';
	$context['bssl_tab'] = $tab;
	$context['bssl_tabs'] = $tabs;
	$context['sub_template'] = 'bssl_admin';
	$context['page_title'] = $txt['bssl_title'];
	$context['bssl_url'] = $scripturl . '?action=admin;area=modsettings;sa=bssl';
	$context['bssl_error'] = '';

	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession('post');
		try
		{
			if ($tab === 'providers')
			{
				$set = array();
				foreach (BSSL_providers() as $id => $p)
				{
					$set['bssl_' . $id . '_enabled'] = !empty($_POST['p'][$id]['enabled']) ? 1 : 0;
					if (empty($p['dynamic']))
					{
						$set['bssl_' . $id . '_id'] = substr(trim(isset($_POST['p'][$id]['id']) ? (string) $_POST['p'][$id]['id'] : ''), 0, 255);
						$secret = trim(isset($_POST['p'][$id]['secret']) ? (string) $_POST['p'][$id]['secret'] : '');
						if ($secret !== '')
							$set['bssl_' . $id . '_secret'] = substr($secret, 0, 255);
						if (!empty($_POST['p'][$id]['clear']))
							$set['bssl_' . $id . '_secret'] = '';
					}
				}
				$allow = array();
				foreach (explode("\n", isset($_POST['mastodon_allow']) ? (string) $_POST['mastodon_allow'] : '') as $line)
					if (($d = BSSL_clean_instance($line)) !== '')
						$allow[] = $d;
				$set['bssl_mastodon_allow'] = implode("\n", array_unique($allow));
				updateSettings($set);
				if (!empty($_POST['forget_instance']))
					$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bssl_instances WHERE domain = {string:d}', array('d' => (string) $_POST['forget_instance']));
			}
			elseif ($tab === 'settings')
			{
				$rp = strtolower(trim(isset($_POST['rp_id']) ? (string) $_POST['rp_id'] : ''));
				$host = strtolower(parse_url($GLOBALS['boardurl'], PHP_URL_HOST));
				if ($rp !== '' && $rp !== $host && substr($host, -strlen('.' . $rp)) !== '.' . $rp)
					throw new Exception('bssl_err_rp');
				updateSettings(array(
					'bssl_enabled' => !empty($_POST['enabled']) ? 1 : 0,
					'bssl_signup' => !empty($_POST['signup']) ? 1 : 0,
					'bssl_signup_approval' => !empty($_POST['signup_approval']) ? 1 : 0,
					'bssl_lock_email' => !empty($_POST['lock_email']) ? 1 : 0,
					'bssl_passkeys' => !empty($_POST['passkeys']) ? 1 : 0,
				'bssl_autofill' => !empty($_POST['autofill']) ? 1 : 0,
				'bssl_notify' => !empty($_POST['notify']) ? 1 : 0,
					'bssl_max_passkeys' => max(1, min(50, (int) (isset($_POST['max_passkeys']) ? $_POST['max_passkeys'] : 10))),
					'bssl_rp_id' => $rp,
				));
			}
			elseif ($tab === 'accounts')
			{
				$m = (int) (isset($_POST['member']) ? $_POST['member'] : 0);
				if (isset($_POST['unlink']))
					BSSL_remove_method($m, 'link', (int) $_POST['unlink'], (int) $GLOBALS['user_info']['id']);
				elseif (isset($_POST['remove_passkey']))
					BSSL_remove_method($m, 'passkey', (int) $_POST['remove_passkey'], (int) $GLOBALS['user_info']['id']);
				redirectexit('action=admin;area=modsettings;sa=bssl;tab=accounts;u=' . $m . ';saved');
			}
			redirectexit('action=admin;area=modsettings;sa=bssl;tab=' . $tab . ';saved');
		}
		catch (Exception $e)
		{
			$context['bssl_error'] = isset($txt[$e->getMessage()]) ? $txt[$e->getMessage()] : $txt['bssl_err_generic'];
		}
	}

	if ($tab === 'providers')
	{
		$context['bssl_all_providers'] = BSSL_providers();
		$r = $smcFunc['db_query']('', 'SELECT domain, created_at FROM {db_prefix}bssl_instances ORDER BY domain LIMIT 200', array());
		$context['bssl_instances'] = array();
		while ($row = $smcFunc['db_fetch_assoc']($r))
			$context['bssl_instances'][] = $row;
		$smcFunc['db_free_result']($r);
	}
	elseif ($tab === 'accounts')
	{
		$context['bssl_member'] = null;
		$q = trim(isset($_REQUEST['u']) ? (string) $_REQUEST['u'] : '');
		if ($q !== '')
		{
			$r = $smcFunc['db_query']('', '
				SELECT id_member, real_name, member_name
				FROM {db_prefix}members
				WHERE ' . (ctype_digit($q) ? 'id_member = {int:id}' : '(member_name = {string:q} OR real_name = {string:q})') . '
				LIMIT 1',
				array('id' => (int) $q, 'q' => $q));
			$row = $smcFunc['db_fetch_assoc']($r);
			$smcFunc['db_free_result']($r);
			if ($row)
			{
				$context['bssl_member'] = $row;
				$context['bssl_methods'] = BSSL_member_methods($row['id_member']);
			}
		}
		$r = $smcFunc['db_query']('', '
			SELECT l.id_member, l.provider, l.display_name, l.linked_at, l.last_login, m.real_name
			FROM {db_prefix}bssl_links AS l
				LEFT JOIN {db_prefix}members AS m ON (m.id_member = l.id_member)
			ORDER BY l.id_link DESC
			LIMIT 50',
			array());
		$context['bssl_recent'] = array();
		while ($row = $smcFunc['db_fetch_assoc']($r))
			$context['bssl_recent'][] = $row;
		$smcFunc['db_free_result']($r);
		$context['bssl_counts'] = array();
		$r = $smcFunc['db_query']('', 'SELECT provider, COUNT(*) AS c FROM {db_prefix}bssl_links GROUP BY provider', array());
		while ($row = $smcFunc['db_fetch_assoc']($r))
			$context['bssl_counts'][$row['provider']] = (int) $row['c'];
		$smcFunc['db_free_result']($r);
		$r = $smcFunc['db_query']('', 'SELECT COUNT(*) AS c FROM {db_prefix}bssl_passkeys', array());
		$context['bssl_counts']['passkeys'] = (int) $smcFunc['db_fetch_assoc']($r)['c'];
		$smcFunc['db_free_result']($r);
	}
	elseif ($tab === 'log')
	{
		$r = $smcFunc['db_query']('', '
			SELECT g.*, m.real_name
			FROM {db_prefix}bssl_log AS g
				LEFT JOIN {db_prefix}members AS m ON (m.id_member = g.id_member)
			ORDER BY g.id_log DESC
			LIMIT 100',
			array());
		$context['bssl_log'] = array();
		while ($row = $smcFunc['db_fetch_assoc']($r))
			$context['bssl_log'][] = $row;
		$smcFunc['db_free_result']($r);
	}
}
