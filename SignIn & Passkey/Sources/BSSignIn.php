<?php
/**
 * BoredSkull Sign-in & Passkeys 1.1.0
 * ISC licence. SMF 2.1.x, PHP 7.0+ (cURL and OpenSSL).
 *
 * The part every page loads: hooks only. Signing in, linking, signing up and
 * passkeys are in BSSignInCore.php (with BSWebAuthn.php), and the admin and
 * profile pages are in BSSignInAdmin.php. Each loads only when it is needed.
 */
if (!defined('SMF')) die('No direct access');

define('BSSL_VERSION', '1.1.0');

function BSSL_actions(&$actions)
{
	$actions['sociallogin'] = array('BSSignInCore.php', 'BSSL_main');
	$actions['passkey'] = array('BSSignInCore.php', 'BSSL_passkey');
}

/** integrate_simple_actions: answers for the script need no theme templates or menu. */
function BSSL_simple_actions(&$actions, &$areas, &$subActions)
{
	$subActions['sociallogin'] = array('js');
	$subActions['passkey'] = array('login_options', 'register_options', 'register');
}

/** integrate_pre_log_stats: nor are they page views. */
function BSSL_pre_log_stats(&$no_stat_actions)
{
	$no_stat_actions['sociallogin'] = array('sa' => array('js', 'go'));
	$no_stat_actions['passkey'] = true;
}

/** Is there anything to offer a visitor? */
function BSSL_any_method()
{
	global $modSettings;
	if (!empty($modSettings['bssl_passkeys']))
		return true;
	foreach (array('google', 'microsoft', 'discord', 'github', 'facebook', 'x', 'tiktok', 'twitch', 'linkedin', 'gitlab', 'mastodon', 'oidc') as $id)
		if (!empty($modSettings['bssl_' . $id . '_enabled']))
			return true;
	return false;
}

/**
 * integrate_load_theme: the buttons for guests. The login and registration pages get
 * them straight away. Every other page only gets a few lines of script, which fetch
 * the rest when somebody opens the login box.
 */
function BSSL_load_theme()
{
	global $modSettings, $user_info, $settings, $scripturl, $maintenance;
	if (empty($modSettings['bssl_enabled']) || !$user_info['is_guest'])
		return;
	$action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
	$ours = $action === 'sociallogin' || $action === 'passkey';
	// With guest access off, SMF only lets guests reach its own login and registration pages.
	// Signing in with a provider or a passkey is part of logging in, so open those two actions to guests
	// for this request only. Nothing else changes: every page behind them still checks permissions.
	if ($ours && empty($modSettings['allow_guestAccess']))
		$modSettings['allow_guestAccess'] = 1;
	// In maintenance mode only an administrator's password works, so don't offer anything else.
	if ($ours || !empty($maintenance) || isset($_REQUEST['xml']) || isset($_REQUEST['ajax']) || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') || !BSSL_any_method())
		return;
	if (in_array($action, array('login', 'login2', 'signup', 'signup2'), true))
	{
		require_once(__DIR__ . '/BSSignInCore.php');
		BSSL_assets();
		return;
	}
	$files = array(
		$settings['default_theme_url'] . '/css/bssignin.css?' . BSSL_VERSION,
		$scripturl . '?action=sociallogin;sa=js;v=' . (isset($modSettings['settings_updated']) ? (int) $modSettings['settings_updated'] : 0),
		$settings['default_theme_url'] . '/scripts/bssignin.js?' . BSSL_VERSION,
	);
	addInlineJavaScript('
	(function(d,u){var n=0;function l(){if(n++)return;var c=d.createElement("link");c.rel="stylesheet";c.href=u[0];d.head.appendChild(c);[u[1],u[2]].forEach(function(s){var e=d.createElement("script");e.src=s;e.async=false;d.head.appendChild(e)})}d.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("a[href]");if(a&&/action=login\b/.test(a.href))l()},true);function f(){if(d.getElementById("frmLogin"))l()}d.readyState=="loading"?d.addEventListener("DOMContentLoaded",f):f()})(document,' . json_encode($files, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_SLASHES) . ');', true);
}

function BSSL_profile_areas(&$areas)
{
	global $txt, $modSettings;
	if (empty($modSettings['bssl_enabled']))
		return;
	loadLanguage('BSSignIn');
	$areas['edit_profile']['areas']['bssl_methods'] = array(
		'label' => $txt['bssl_profile_title'],
		'file' => 'BSSignInAdmin.php',
		'function' => 'BSSL_profile',
		'icon' => 'login',
		'permission' => array('own' => array('is_not_guest'), 'any' => array()),
	);
}

/** integrate_delete_members: tidy up when members are deleted. */
function BSSL_delete_members($users)
{
	global $smcFunc;
	$users = array_filter(array_map('intval', (array) $users));
	if (!$users)
		return;
	foreach (array('bssl_links', 'bssl_passkeys', 'bssl_handles', 'bssl_social_members') as $t)
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $t . ' WHERE id_member IN ({array_int:u})', array('u' => $users));
}

/** integrate_reset_pass: once a social-only member sets a password, they can unlink freely. */
function BSSL_reset_pass($old_user, $user, $password = null)
{
	global $smcFunc;
	// When an administrator changes the username too, SMF calls this before or after saving the new one.
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bssl_social_members
		WHERE id_member IN (SELECT id_member FROM {db_prefix}members WHERE member_name IN ({array_string:names}))',
		array('names' => array_values(array_unique(array((string) $old_user, (string) $user)))));
}

function BSSL_maintenance()
{
	require_once(__DIR__ . '/BSSignInCore.php');
	BSSL_tidy();
}

/** integrate_bsapi_modules: lets API & Webhooks send these events to webhooks. */
function BSSL_api_modules(&$modules)
{
	global $txt;
	loadLanguage('BSSignIn');
	$modules['signin'] = array(
		'name' => 'Sign-in & Passkeys',
		'version' => BSSL_VERSION,
		'scopes' => array(),
		'routes' => array(),
		'events' => array('signin.linked' => $txt['bssl_ev_link'], 'signin.passkey_added' => $txt['bssl_ev_passkey_add'], 'signin.signed_up' => $txt['bssl_ev_signup']),
	);
}

function BSSL_credits()
{
	global $context, $txt;
	loadLanguage('BSSignIn');
	$context['credits_modifications'][] = sprintf($txt['bssl_credits'], BSSL_VERSION);
}
