<?php
/**
 * Salesforce Integration: signing in to the forum with a Salesforce account.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Salesforce.php');
require_once(__DIR__ . '/Salesforce-Connection.php');

/**
 * The address people sign in at: the org's own, or an Experience Cloud site.
 * Only Salesforce's addresses are accepted, as it's sent the secret.
 *
 * @param string $text What was typed
 * @return string The host and path, or nothing if it isn't one
 */
function bssf_clean_site($text)
{
	$text = strtolower(trim((string) $text));
	if (preg_match('~^(?:https?://)?([a-z0-9][a-z0-9-]*(?:\.[a-z0-9-]+)?\.my\.site\.com)(/[a-z0-9_-]+)?(?:/.*)?$~', $text, $found))
		return $found[1] . (isset($found[2]) && $found[2] !== '/s' ? $found[2] : '');

	return bssf_clean_domain($text);
}

/**
 * Where people sign in.
 *
 * @return string
 */
function bssf_sign_in_site()
{
	global $modSettings;

	$site = bssf_clean_site($modSettings['bssf_sso_site'] ?? '');

	return $site === '' ? bssf_clean_domain($modSettings['bssf_domain'] ?? '') : $site;
}

/**
 * Whether people can sign in with Salesforce.
 *
 * @return bool
 */
function bssf_sso_on()
{
	global $modSettings;

	return !empty($modSettings['bssf_enabled']) && !empty($modSettings['bssf_sso']) && !empty($modSettings['bssf_connected']) && bssf_supported();
}

/**
 * Handles ?action=login;bssf=... It lives under the login action so it works
 * on forums that guests can't look at.
 */
function bssf_login_action()
{
	global $context, $txt, $user_info;

	loadLanguage('Salesforce');
	loadTemplate('Salesforce');
	$context['robot_no_index'] = true;
	$context['page_title'] = $txt['bssf_sso_title'];
	$context['sub_template'] = 'bssf_message';
	$context['bssf_message'] = $txt['bssf_sso_failed'];

	if (!bssf_sso_on())
		return;

	switch ((string) ($_GET['bssf'] ?? ''))
	{
		case 'go':
			if (!$user_info['is_guest'])
				redirectexit();

			// SMF doesn't keep a session for someone with no cookies yet.
			if (empty($_COOKIE))
			{
				if (isset($_GET['again']))
				{
					$context['bssf_message'] = $txt['bssf_sso_cookies'];
					return;
				}
				redirectexit('action=login;bssf=go;again');
			}
			bssf_sso_start('login');
			break;

		case 'link':
			is_not_guest();
			checkSession();
			validateToken('bssf-profile');
			bssf_sso_start('link');
			break;

		case 'back':
			bssf_sso_back();
			break;

		case 'join':
			bssf_sso_join();
			break;
	}
}

/**
 * Sends someone to Salesforce to sign in.
 *
 * @param string $mode 'login', or 'link' for a member who's signed in
 */
function bssf_sso_start($mode)
{
	global $boardurl, $modSettings, $user_info;

	$verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
	$state = bin2hex(random_bytes(16));
	$_SESSION['bssf_sso'] = array('state' => $state, 'verifier' => $verifier, 'mode' => $mode, 'member' => (int) $user_info['id'], 'time' => time());

	redirectexit('https://' . bssf_sign_in_site() . '/services/oauth2/authorize?' . http_build_query(array(
		'response_type' => 'code',
		'client_id' => $modSettings['bssf_client'],
		'redirect_uri' => $boardurl . '/salesforce-signin.php',
		'scope' => 'openid email profile',
		'state' => $state,
		'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
		'code_challenge_method' => 'S256',
	), '', '&', PHP_QUERY_RFC3986));
}

/**
 * Deals with someone coming back from Salesforce.
 */
function bssf_sso_back()
{
	global $context, $txt, $user_info;

	$saved = $_SESSION['bssf_sso'] ?? null;
	unset($_SESSION['bssf_sso'], $_SESSION['bssf_join']);
	if (!is_array($saved) || $saved['time'] < time() - 900 || !is_string($_GET['state'] ?? null) || !hash_equals($saved['state'], $_GET['state']) || $saved['member'] !== (int) $user_info['id'])
		return;
	if (!is_string($_GET['code'] ?? null) || $_GET['code'] === '')
	{
		if (($_GET['error'] ?? '') === 'access_denied')
			$context['bssf_message'] = $txt['bssf_sso_cancelled'];
		return;
	}

	$person = bssf_sso_person($_GET['code'], $saved['verifier']);
	if (!$person)
		return;

	$member = bssf_sso_member($person['id']);
	if ($saved['mode'] === 'link')
	{
		if ($member && $member !== (int) $user_info['id'])
		{
			$context['bssf_message'] = $txt['bssf_sso_taken'];
			return;
		}
		bssf_sso_link((int) $user_info['id'], $person['id']);
		redirectexit('action=profile;area=salesforce;u=' . $user_info['id'] . ';saved');
	}

	if ($member)
		bssf_sso_sign_in($member);

	// An address that matches isn't proof that it's the same person.
	if (bssf_rows('
		SELECT id_member
		FROM {db_prefix}members
		WHERE LOWER(email_address) = {string:email}',
		array(
			'email' => strtolower($person['email']),
		)
	))
		$context['bssf_message'] = $txt['bssf_sso_exists'];
	elseif (!bssf_sso_can_join())
		$context['bssf_message'] = $txt['bssf_sso_closed'];
	elseif (!$person['verified'])
		$context['bssf_message'] = $txt['bssf_sso_unverified'];
	else
	{
		$_SESSION['bssf_join'] = $person + array('time' => time());
		redirectexit('action=login;bssf=join');
	}
}

/**
 * Swaps the code for who it belongs to.
 *
 * @param string $code What Salesforce sent
 * @param string $verifier What proves the forum asked for it
 * @return array id, email, name and verified, or an empty array
 */
function bssf_sso_person($code, $verifier)
{
	global $boardurl, $modSettings;

	require_once(__DIR__ . '/Salesforce-Api.php');
	$site = 'https://' . bssf_sign_in_site();
	$answer = bssf_request('POST', $site . '/services/oauth2/token',
		array('Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'),
		http_build_query(array(
			'grant_type' => 'authorization_code',
			'code' => $code,
			'client_id' => $modSettings['bssf_client'],
			'client_secret' => bssf_decrypt($modSettings['bssf_secret']),
			'redirect_uri' => $boardurl . '/salesforce-signin.php',
			'code_verifier' => $verifier,
		), '', '&')
	);
	$token = json_decode($answer['body'], true);
	if ($answer['code'] !== 200 || !is_string($token['access_token'] ?? null))
	{
		bssf_log('sso', 'Token: ' . ($token['error'] ?? 'http_' . $answer['code']) . ' ' . ($token['error_description'] ?? ''), true, $answer['code']);
		return array();
	}

	$answer = bssf_request('GET', $site . '/services/oauth2/userinfo', array('Authorization: Bearer ' . $token['access_token'], 'Accept: application/json'));
	$user = json_decode($answer['body'], true);
	if ($answer['code'] !== 200 || !is_string($user['user_id'] ?? null) || !preg_match('~^005[a-zA-Z0-9]{12,15}$~', $user['user_id']))
	{
		bssf_log('sso', 'Couldn\'t read who signed in', true, $answer['code']);
		return array();
	}

	// The first 15 characters are the id. The rest only checks them.
	return array(
		'id' => substr($user['user_id'], 0, 15),
		'email' => (string) ($user['email'] ?? ''),
		'name' => (string) ($user['name'] ?? ''),
		'verified' => !empty($user['email_verified']) && $user['email_verified'] !== 'false',
	);
}

/**
 * Who a Salesforce user is on the forum.
 *
 * @param string $sf_id The user
 * @return int The member, or 0
 */
function bssf_sso_member($sf_id)
{
	$rows = bssf_rows('
		SELECT local_id
		FROM {db_prefix}bssf_links
		WHERE kind = {string:kind}
			AND sf_id = {string:user}',
		array(
			'kind' => 'user',
			'user' => $sf_id,
		)
	);

	return $rows ? (int) $rows[0]['local_id'] : 0;
}

/**
 * Links a member to a Salesforce user.
 *
 * @param int $id The member
 * @param string $sf_id The user
 */
function bssf_sso_link($id, $sf_id)
{
	bssf_save_link('user', $id, array('object' => 'User', 'sf_id' => $sf_id, 'synced' => time()), (bool) bssf_links('user', array($id)));
	bssf_log('sso', 'Member ' . $id . ' linked');
}

/**
 * Signs a member in the way SMF does, so bans, maintenance mode and
 * two-factor sign-in all still count.
 *
 * @param int $id The member
 */
function bssf_sso_sign_in($id)
{
	global $context, $sourcedir, $txt, $user_settings;

	$rows = bssf_rows('
		SELECT *
		FROM {db_prefix}members
		WHERE id_member = {int:member}
			AND is_activated = {int:active}',
		array(
			'member' => $id,
			'active' => 1,
		)
	);
	if (!$rows)
	{
		$context['bssf_message'] = $txt['bssf_sso_inactive'];
		obExit();
	}

	$user_settings = $rows[0];
	bssf_log('sso', bssf_plain($user_settings['real_name']) . ' signed in');
	require_once($sourcedir . '/LogInOut.php');
	DoLogin();
}

/**
 * Whether new accounts can be made this way.
 *
 * @return bool
 */
function bssf_sso_can_join()
{
	global $modSettings;

	return !empty($modSettings['bssf_sso_join']) && (int) ($modSettings['registration_method'] ?? 0) !== 3;
}

/**
 * The page that makes a new account.
 */
function bssf_sso_join()
{
	global $context, $modSettings, $scripturl, $smcFunc, $sourcedir, $txt, $user_info;

	$person = $_SESSION['bssf_join'] ?? null;
	if (!$user_info['is_guest'] || !is_array($person) || $person['time'] < time() - 1800 || !bssf_sso_can_join() || bssf_sso_member($person['id']))
		return;

	$context['bssf_errors'] = array();
	$context['bssf_email'] = $smcFunc['htmlspecialchars']($person['email']);
	$context['bssf_agree'] = array_filter(array(
		'agree' => !empty($modSettings['requireAgreement']) ? sprintf($txt['bssf_join_agree'], $scripturl . '?action=agreement') : '',
		'policy' => !empty($modSettings['requirePolicyAgreement']) ? sprintf($txt['bssf_join_policy'], $scripturl . '?action=agreement') : '',
		'age' => !empty($modSettings['coppaAge']) ? sprintf($txt['bssf_join_age'], (int) $modSettings['coppaAge']) : '',
	));
	$name = isset($_POST['bssf_name']) && is_string($_POST['bssf_name']) ? trim($_POST['bssf_name']) : bssf_cut($person['name'], 25);
	$context['bssf_name'] = $smcFunc['htmlspecialchars']($name);
	$context['sub_template'] = 'bssf_join';

	if (isset($_POST['bssf_name']))
	{
		checkSession();
		validateToken('bssf-join');
		foreach (array_keys($context['bssf_agree']) as $box)
			if (empty($_POST[$box]))
				$context['bssf_errors']['agree'] = $txt['bssf_join_tick'];

		if (!$context['bssf_errors'])
		{
			loadLanguage('Errors+Login');
			require_once($sourcedir . '/Subs-Members.php');
			$approval = (int) ($modSettings['registration_method'] ?? 0) === 2;
			$password = bin2hex(random_bytes(20));
			$options = array(
				'interface' => 'guest',
				'username' => $name,
				'email' => $person['email'],
				'password' => $password,
				'password_check' => $password,
				'check_reserved_name' => true,
				'check_password_strength' => false,
				'check_email_ban' => true,
				'send_welcome_email' => !empty($modSettings['send_welcomeEmail']),
				'require' => $approval ? 'approval' : 'nothing',
				'extra_register_vars' => array(),
				'theme_vars' => array(),
			);
			if (isset($context['bssf_agree']['agree']))
				$options['theme_vars']['agreement_accepted'] = time();
			if (isset($context['bssf_agree']['policy']))
				$options['theme_vars']['policy_accepted'] = time();

			$id = registerMember($options, true);
			if (is_numeric($id) && $id > 0)
			{
				unset($_SESSION['bssf_join']);
				bssf_sso_link((int) $id, $person['id']);
				if (!$approval)
					bssf_sso_sign_in((int) $id);
				$context['sub_template'] = 'bssf_message';
				$context['bssf_message'] = $txt['bssf_join_approval'];
				return;
			}
			foreach ((array) $id as $error)
				$context['bssf_errors'][] = is_array($error) ? vsprintf($txt[$error[1]] ?? (string) $error[1], (array) ($error[3] ?? array())) : ($txt[$error] ?? $error);
		}
	}
	createToken('bssf-join');
}
