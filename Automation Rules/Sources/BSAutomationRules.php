<?php
/**
 * BoredSkull Automation Rules 1.2.0
 * ISC licence. SMF 2.1.x, PHP 7.0+.
 *
 * The part every page loads: hooks only. BSAutomationEngine.php takes in events and
 * runs the queue, and BSAutomationAdmin.php is the admin page. Each loads only when
 * it is needed. Events are queued, and actions always run from the queue, never
 * inline with the request that raised the event.
 */
if (!defined('SMF')) die('No direct access');

define('BSAR_VERSION', '1.2.0');

/** integrate_pre_load: being here is enough. It means BSAR_emit() is there for other mods everywhere, scheduled tasks included. */
function BSAR_ready()
{
}

/** integrate_actions */
function BSAR_actions(&$actions)
{
	$actions['bsautomation'] = array('BSAutomationAdmin.php', 'BSAR_legacy_admin');
}

/** Does any enabled rule listen for one of these? A list kept in the settings, so ordinary posts cost no queries. */
function BSAR_live($triggers)
{
	global $modSettings;
	if (!isset($modSettings['bsar_live']))
		return true;
	foreach ((array) $triggers as $t)
		if (strpos(',' . $modSettings['bsar_live'] . ',', ',' . $t . ',') !== false)
			return true;
	return false;
}

/** Automation actions never raise further automation events (loop guard). */
function BSAR_executing($set = null)
{
	static $state = false;
	if ($set !== null)
		$state = (bool) $set;
	return $state;
}

/** Runs one of the engine's event handlers. An error there must never stop the visitor's post. */
function BSAR_event($handler, $args)
{
	try
	{
		require_once(__DIR__ . '/BSAutomationEngine.php');
		call_user_func_array($handler, $args);
	}
	catch (Throwable $e)
	{
		log_error('Automation Rules: ' . $e->getMessage(), 'general', $e->getFile(), $e->getLine());
	}
}

/** For other mods: raise an event. The actions stay the same audited set. */
function BSAR_emit($trigger, $event_key, $payload)
{
	if (is_string($trigger) && is_string($event_key) && is_array($payload) && !BSAR_executing() && BSAR_live($trigger))
		BSAR_event('BSAR_take_event', array($trigger, $event_key, $payload));
}

/** Triggers raised by a new approved post. */
function BSAR_post_triggers()
{
	return array('post_created', 'topic_created', 'reply_created', 'first_post', 'post_milestone', 'topic_replies');
}

/** integrate_after_create_post: replies. A new topic isn't in the database yet at this point; see the next one. */
function BSAR_after_post($msg, $topic, $poster, $columns = null, $params = null)
{
	if (!BSAR_executing() && !empty($topic['id']) && !empty($msg['id']) && !empty($msg['approved']) && !empty($poster['id']) && BSAR_live(BSAR_post_triggers()))
		BSAR_event('BSAR_take_post', array((int) $msg['id'], !empty($poster['update_post_count']) ? 1 : 0, 1));
}

/** integrate_create_topic: the first post of a new topic. */
function BSAR_after_topic(&$msg, &$topic, &$poster)
{
	if (!BSAR_executing() && !empty($topic['id']) && !empty($msg['id']) && !empty($msg['approved']) && !empty($poster['id']) && BSAR_live(BSAR_post_triggers()))
		BSAR_event('BSAR_take_post', array((int) $msg['id'], !empty($poster['update_post_count']) ? 1 : 0, 0));
}

/** integrate_after_approve_posts: posts that had to wait for a moderator. */
function BSAR_after_approve($approve, $msgs, $topics = array(), $members = array())
{
	if ($approve && !BSAR_executing() && BSAR_live(BSAR_post_triggers()))
		BSAR_event('BSAR_take_approved', array($msgs, $topics, $members));
}

/** integrate_modify_post */
function BSAR_modify_post(&$columns = null, &$params = null, &$msgOptions = null, &$topicOptions = null, &$posterOptions = null)
{
	if (!BSAR_executing() && is_array($msgOptions) && !empty($msgOptions['id']) && (isset($msgOptions['body']) || isset($msgOptions['subject'])) && BSAR_live('post_edited'))
		BSAR_event('BSAR_take_edit', array((int) $msgOptions['id']));
}

/** integrate_issue_like */
function BSAR_after_like($like)
{
	if (!BSAR_executing() && BSAR_live('post_liked') && is_object($like) && $like->get('type') === 'msg')
		BSAR_event('BSAR_take_like', array((int) $like->get('content')));
}

/** integrate_register_after */
function BSAR_after_register($options, $member_id)
{
	if ($member_id && !BSAR_executing() && BSAR_live('registration'))
		BSAR_event('BSAR_take_member', array((int) $member_id));
}

/** The scheduled task, every ten minutes. */
function BSAR_scheduled()
{
	require_once(__DIR__ . '/BSAutomationEngine.php');
	BSAR_scan();
	BSAR_run(200);
	return true;
}

function BSAR_maintenance()
{
	require_once(__DIR__ . '/BSAutomationEngine.php');
	BSAR_tidy();
}

/** integrate_fetch_alerts: shows Automation Rules alerts. Their text is stored as typed and escaped here. */
function BSAR_fetch_alerts(&$alerts, &$formats = null)
{
	global $scripturl, $smcFunc;
	if (!is_array($alerts))
		return;
	foreach ($alerts as $id => $alert)
	{
		if (!isset($alert['content_type']) || $alert['content_type'] !== 'bsar')
			continue;
		loadLanguage('BSAutomation');
		$extra = isset($alert['extra']) ? $alert['extra'] : array();
		if (!is_array($extra))
			$extra = $smcFunc['json_decode']((string) $extra, true);
		$alerts[$id]['extra']['bsar_text'] = htmlspecialchars((string) (isset($extra['text']) ? $extra['text'] : ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$href = (string) (isset($extra['href']) ? $extra['href'] : '');
		if ($href === $scripturl || strpos($href, $scripturl . '?') === 0)
			$alerts[$id]['extra']['content_link'] = $href;
		$alerts[$id]['icon'] = '<span class="alert_icon main_icons features"></span>';
	}
}

function BSAR_admin_areas(&$areas)
{
	global $txt;
	// Also gives the scheduled task its name on Admin > Scheduled Tasks.
	loadLanguage('BSAutomation');
	$areas['config']['areas']['modsettings']['subsections']['bsautomation'] = array($txt['bsar_title']);
}

function BSAR_admin_tab(&$subActions)
{
	global $context, $txt;
	loadLanguage('BSAutomation');
	$subActions['bsautomation'] = 'BSAR_admin';
	$context[$context['admin_menu_name']]['tab_data']['tabs']['bsautomation'] = array('label' => $txt['bsar_title'], 'description' => $txt['bsar_help']);
}

function BSAR_admin()
{
	require_once(__DIR__ . '/BSAutomationAdmin.php');
	BSAR_admin_page();
}

function BSAR_credits()
{
	global $context;
	$context['credits_modifications'][] = 'Automation Rules ' . BSAR_VERSION . ' &copy; 2026 <a href="https://boredskull.net">BoredSkull</a> (ISC)';
}
