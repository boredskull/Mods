<?php
/**
 * BoredSkull API & Webhooks 1.1.0
 * ISC licence. SMF 2.1.x, PHP 7.0+.
 *
 * The part every page loads: hooks only. The API itself is in BSApiServer.php and
 * BSApiRoutes.php, webhooks are in BSApiWebhooks.php, and the admin and profile
 * pages are in BSApiAdmin.php. Each loads only when it is needed.
 */
if (!defined('SMF')) die('No direct access');

define('BSAPI_VERSION', '1.1.0');

function BSAPI_is_api_request()
{
	return isset($_REQUEST['action']) && $_REQUEST['action'] === 'api';
}

/* ------------------------------------------------------------------------
 * API requests
 * --------------------------------------------------------------------- */

/**
 * integrate_pre_load: SMF answers every OPTIONS (CORS preflight) request with an
 * empty 204 before any other hook runs, so add the API's CORS headers here.
 */
function BSAPI_pre_load()
{
	global $modSettings;
	if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'OPTIONS' || empty($modSettings['bsapi_enabled']))
		return;
	// SMF has not split ;-style query strings into $_GET yet at this point, so read the raw query string.
	$qs = isset($_SERVER['QUERY_STRING']) ? (string) $_SERVER['QUERY_STRING'] : '';
	if (!preg_match('~(?:^|[;&])action=api(?:[;&]|$)~', $qs))
		return;
	require_once(__DIR__ . '/BSApiServer.php');
	BSAPI_cors_headers(true);
}

/** integrate_load_session: API calls carry a key, not a cookie, so they get no stored session. */
function BSAPI_load_session()
{
	if (!BSAPI_is_api_request())
		return;
	require_once(__DIR__ . '/BSApiServer.php');
	BSAPI_no_session();
}

/**
 * integrate_verify_user: authenticates API requests by key. SMF then loads the key
 * owner's settings and permissions, so every permission check applies to them.
 */
function BSAPI_verify_user()
{
	if (!BSAPI_is_api_request())
		return 0;
	require_once(__DIR__ . '/BSApiServer.php');
	return BSAPI_authenticate();
}

/**
 * integrate_verify_tfa: a valid API key is the second factor for its own owner, so
 * members with two-factor login can still use keys.
 */
function BSAPI_verify_tfa($id_member, $user_settings = array())
{
	return BSAPI_is_api_request() && !empty($GLOBALS['bsapi_key']) && (int) $GLOBALS['bsapi_key']['id_member'] === (int) $id_member;
}

/** integrate_force_tfasetup: never redirect an API call to the 2FA setup page. */
function BSAPI_force_tfasetup(&$force)
{
	if (BSAPI_is_api_request())
		$force = false;
}

/** integrate_simple_actions: the API answers in JSON, so SMF needn't load the theme's templates or build the menu. */
function BSAPI_simple_actions(&$simpleActions)
{
	$simpleActions[] = 'api';
}

function BSAPI_actions(&$actions)
{
	$actions['api'] = array('BSApiServer.php', 'BSAPI_dispatch');
}

/** integrate_pre_log_stats: API calls are not page views (no Who's Online entry, no hit counting). */
function BSAPI_pre_log_stats(&$no_stat_actions)
{
	$no_stat_actions['api'] = true;
}

/* ------------------------------------------------------------------------
 * Events and webhooks
 * --------------------------------------------------------------------- */

/**
 * Does a switched-on webhook want this event? The list is kept in SMF's settings,
 * which are already loaded, so events nobody listens to cost no query at all.
 */
function BSAPI_listening($event)
{
	global $modSettings;
	if (empty($modSettings['bsapi_webhooks']))
		return false;
	return !isset($modSettings['bsapi_listen']) || strpos(',' . $modSettings['bsapi_listen'] . ',', ',' . $event . ',') !== false;
}

/**
 * Public API for every mod: queue an event for subscribed webhooks.
 *   BSAPI_event('qa.answer_accepted', array('board' => 3, 'topic' => 10, 'post' => array('id' => 55), 'member' => array('id' => 7)));
 * 'board' (if any) is used for board filters and the private-board rule.
 */
function BSAPI_event($event, $data = array())
{
	if (!is_string($event) || !is_array($data) || !BSAPI_listening($event))
		return false;
	require_once(__DIR__ . '/BSApiWebhooks.php');
	return BSAPI_queue($event, $data);
}

/** Runs one of the handlers in BSApiWebhooks.php, if any of its events is wanted. */
function BSAPI_when($events, $handler, $args)
{
	foreach ($events as $event)
		if (BSAPI_listening($event))
		{
			require_once(__DIR__ . '/BSApiWebhooks.php');
			call_user_func_array($handler, $args);
			return;
		}
}

/**
 * integrate_after_create_post: replies. For a new topic SMF calls this before the
 * topic row exists, so new topics are announced from integrate_create_topic.
 */
function BSAPI_after_post($msg, $topic, $poster, $columns = null, $params = null)
{
	if (!empty($msg['id']) && !empty($topic['id']))
		BSAPI_when(empty($msg['approved']) ? array('post.pending') : array('post.created'), 'BSAPI_on_post', array((int) $msg['id'], false, !empty($msg['approved'])));
}

/** integrate_create_topic: the topic and its first post now both exist. */
function BSAPI_create_topic(&$msgOptions, &$topicOptions, &$posterOptions)
{
	if (!empty($msgOptions['id']))
		BSAPI_when(empty($msgOptions['approved']) ? array('post.pending') : array('topic.created', 'post.created'), 'BSAPI_on_post', array((int) $msgOptions['id'], true, !empty($msgOptions['approved'])));
}

/** integrate_after_approve_posts: posts held for moderation are announced when a moderator approves them. */
function BSAPI_after_approve($approve, $msgs, $topic_changes = array(), $member_post_changes = array())
{
	if ($approve)
		BSAPI_when(array('topic.created', 'post.created'), 'BSAPI_on_approve', array((array) $msgs));
}

/** integrate_modify_post */
function BSAPI_modify_post(&$columns = null, &$params = null, &$msgOptions = null, &$topicOptions = null, &$posterOptions = null)
{
	if (is_array($msgOptions) && !empty($msgOptions['id']))
		BSAPI_when(array('post.edited'), 'BSAPI_on_edit', array($msgOptions));
}

/** integrate_remove_message: a single reply removed (or moved to the recycle bin). */
function BSAPI_remove_message($message, $row = array(), $recycle = false)
{
	BSAPI_when(array('post.deleted'), 'BSAPI_on_remove_message', array($message, $row, $recycle));
}

/** integrate_remove_topics_before: whole topics removed (or moved to the recycle bin). */
function BSAPI_remove_topics($topics, $recycle_board = 0)
{
	if (!empty($topics))
		BSAPI_when(array('topic.deleted'), 'BSAPI_on_remove_topics', array((array) $topics, $recycle_board));
}

/** integrate_issue_like */
function BSAPI_issue_like($likes)
{
	BSAPI_when(array('post.liked'), 'BSAPI_on_like', array($likes));
}

/** integrate_register_after */
function BSAPI_after_register($options, $member_id)
{
	if ($member_id)
		BSAPI_when(array('member.registered'), 'BSAPI_on_register', array($options, $member_id));
}

/** integrate_delete_members: their keys stop at once, and webhooks are told. */
function BSAPI_delete_members($users)
{
	require_once(__DIR__ . '/BSApiWebhooks.php');
	BSAPI_on_delete_members((array) $users);
}

/** The scheduled task. */
function BSAPI_scheduled()
{
	global $modSettings;
	if (empty($modSettings['bsapi_webhooks']))
		return true;
	require_once(__DIR__ . '/BSApiWebhooks.php');
	BSAPI_recover();
	BSAPI_deliver(100);
	return true;
}

/** integrate_daily_maintenance */
function BSAPI_maintenance()
{
	require_once(__DIR__ . '/BSApiWebhooks.php');
	BSAPI_tidy();
}

/** Personal keys stop working when personal keys are switched off, or their owner leaves the allowed groups. */
function BSAPI_member_can_have_keys()
{
	global $modSettings, $user_info;
	if (empty($modSettings['bsapi_enabled']) || empty($modSettings['bsapi_member_keys']) || $user_info['is_guest'])
		return false;
	if ($user_info['is_admin'])
		return true;
	$groups = array_filter(array_map('intval', explode(',', isset($modSettings['bsapi_member_groups']) ? $modSettings['bsapi_member_groups'] : '')));
	return !$groups || (bool) array_intersect($groups, array_map('intval', $user_info['groups']));
}

/* ------------------------------------------------------------------------
 * Small print
 * --------------------------------------------------------------------- */

function BSAPI_credits()
{
	global $context, $txt;
	loadLanguage('BSApi');
	$context['credits_modifications'][] = sprintf($txt['bsapi_credits'], BSAPI_VERSION);
}

/** integrate_manage_scheduled_tasks: so the delivery task shows its name in Admin > Scheduled Tasks. */
function BSAPI_scheduled_tasks_lang(&$subActions)
{
	loadLanguage('BSApi');
}

/** integrate_bsar_triggers: lets API callers start Automation Rules. */
function BSAPI_bsar_triggers(&$types)
{
	global $txt;
	loadLanguage('BSApi');
	$types['bsapi_external'] = $txt['bsapi_bsar_trigger'];
}
