<?php

/**
 * Spam Checker Pro: the hooks. Ordinary pages load this file and nothing else.
 *
 * @package SpamCheckerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.1
 */

if (!defined('SMF'))
	die('No direct access...');

// While an older version is upgraded, that one is still in memory.
if (class_exists('SpamCheckerPro', false))
	return;

class SpamCheckerPro
{
	const VERSION = '1.1.1';

	/** What was decided about the sign-up or post being handled right now. */
	private static $signup = null;
	private static $post = null;

	public static function on($what = '')
	{
		global $modSettings;

		return !empty($modSettings['scp_enabled']) && ($what === '' || !empty($modSettings['scp_check_' . $what]));
	}

	public static function core()
	{
		global $sourcedir;

		require_once($sourcedir . '/Class-SpamCheckerPro-Core.php');
		loadLanguage('SpamCheckerPro');
	}

	/* ---------- Sign-ups ---------- */

	/** integrate_register_check */
	public static function registerCheck(&$regOptions, &$reg_errors)
	{
		global $user_info, $txt;

		self::$signup = null;
		// Only when everything else is fine: a typo in a password shouldn't
		// cost a question to every service.
		if (!empty($reg_errors) || !self::on('signups') || !isset($regOptions['interface']) || $regOptions['interface'] !== 'guest')
			return;

		self::core();
		try
		{
			$result = SpamCheckerCore::check(array(
				'kind' => 'signup', 'trap' => self::trapped(), 'name' => (string) $regOptions['username'], 'email' => (string) $regOptions['email'], 'ip' => $user_info['ip'],
			));
		}
		catch (Throwable $e)
		{
			// Never lose a real member to a fault in here.
			log_error('Spam Checker Pro: ' . $e->getMessage(), 'general');
			return;
		}

		// Children wait for a parent's permission, and that must stay so.
		if ($result['action'] === 'held' && isset($regOptions['require']) && $regOptions['require'] === 'coppa')
			$result['action'] = 'flagged';
		$result['log'] = SpamCheckerCore::log($result);
		if ($result['action'] === 'blocked')
		{
			$reg_errors[] = array('done', $txt['scp_signup_blocked'], false);
			SpamCheckerCore::tell('blocked', $result);
			return;
		}
		if ($result['action'] === 'held')
			$regOptions['require'] = 'approval';
		self::$signup = $result;
	}

	/**
	 * A box on the sign-up form that people can't see. Scripts tend to fill in
	 * everything they find.
	 */
	public static function trapName()
	{
		return 'url_' . substr(md5('scp' . $GLOBALS['boardurl']), 0, 6);
	}

	private static function trapped()
	{
		return !empty($GLOBALS['modSettings']['scp_trap']) && isset($_POST[self::trapName()]) && $_POST[self::trapName()] !== '';
	}

	/** integrate_register_after */
	public static function registerAfter($regOptions, $memberID)
	{
		if (self::$signup === null)
			return;

		self::$signup['member'] = (int) $memberID;
		SpamCheckerCore::update(self::$signup['log'], array('id_member' => (int) $memberID));
		if (self::$signup['action'] === 'held')
		{
			SpamCheckerCore::countOpen();
			SpamCheckerCore::tell('held', self::$signup);
		}
	}

	/**
	 * integrate_activate: SMF is about to log a new member in, or somebody was
	 * approved.
	 */
	public static function activate($username)
	{
		global $context, $txt, $smcFunc;

		if (self::$signup !== null && self::$signup['action'] === 'held')
		{
			// The forum lets new members straight in, but this one has to wait.
			loadLanguage('Login');
			loadTemplate('Register');
			$context['page_title'] = $txt['register'];
			$context['title'] = $txt['registration_successful'];
			$context['description'] = $txt['scp_signup_held'];
			$context['sub_template'] = 'after';
			obExit();
		}

		if (!self::on() || !self::openItems())
			return;
		$request = $smcFunc['db_query']('', '
			SELECT id_member
			FROM {db_prefix}members
			WHERE member_name = {string:name}
				AND is_activated IN ({array_int:active})',
			array('name' => $username, 'active' => array(1, 11))
		);
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		if ($row)
		{
			self::core();
			SpamCheckerCore::settle('signup', array((int) $row[0]), 'approved');
		}
	}

	private static function openItems()
	{
		global $modSettings;

		return !empty($modSettings['scp_open']);
	}

	/* ---------- Posts ---------- */

	/** integrate_create_post */
	public static function createPost(&$msgOptions, &$topicOptions, &$posterOptions, &$message_columns, &$message_parameters)
	{
		global $user_info, $txt, $modSettings;

		self::$post = null;
		if (!self::on('posts') || (isset($msgOptions['approved']) && empty($msgOptions['approved'])))
			return;

		// Anonymous Posting: nothing about the real author is looked up, sent
		// or written down.
		$anonymous = (function_exists('BSAP_active_request') && BSAP_active_request()) || (empty($posterOptions['id']) && !$user_info['is_guest']);

		// Only what this visitor writes, not what other mods post for somebody
		// else.
		if (!$anonymous && (int) $posterOptions['id'] !== (int) $user_info['id'])
			return;

		self::core();
		if (SpamCheckerCore::exempt())
			return;

		try
		{
			$who = array(
				'kind' => 'post', 'anonymous' => $anonymous, 'member' => $anonymous ? 0 : (int) $user_info['id'],
				'name' => $anonymous ? '' : (string) $posterOptions['name'], 'email' => $anonymous ? '' : (string) $posterOptions['email'], 'ip' => $anonymous ? '' : $user_info['ip'],
				'subject' => (string) $msgOptions['subject'], 'text' => (string) $msgOptions['body'], 'new_topic' => empty($topicOptions['id']), 'board' => (int) $topicOptions['board'],
			);
			$result = SpamCheckerCore::check($who);
		}
		catch (Throwable $e)
		{
			log_error('Spam Checker Pro: ' . $e->getMessage(), 'general');
			return;
		}

		if ($result['action'] === 'blocked')
		{
			$result['log'] = SpamCheckerCore::log($result);
			SpamCheckerCore::tell('blocked', $result);
			fatal_error($txt['scp_post_blocked'], false);
		}
		// SMF only hides a post that waits when its post moderation is on.
		// Without that, staff still get to see it.
		if ($result['action'] === 'held' && empty($modSettings['postmod_active']))
			$result['action'] = 'flagged';
		if ($result['action'] === 'held')
		{
			$msgOptions['approved'] = 0;
			$index = array_search('approved', array_keys($message_columns), true);
			$keys = array_keys($message_parameters);
			if ($index !== false && isset($keys[$index]))
				$message_parameters[$keys[$index]] = 0;
		}
		self::$post = $result;
	}

	/**
	 * integrate_after_create_post. A new topic has no number yet here: see
	 * createTopic().
	 */
	public static function afterCreatePost($msgOptions = array(), $topicOptions = array(), $posterOptions = array())
	{
		if (self::$post === null || empty($msgOptions['id']))
			return;

		self::$post['msg'] = (int) $msgOptions['id'];
		self::$post['topic'] = empty($topicOptions['id']) ? 0 : (int) $topicOptions['id'];
		// Another mod may have hidden the author since.
		if (empty($posterOptions['id']) && self::$post['member'])
			self::$post = array_merge(self::$post, array('member' => 0, 'name' => '', 'email' => '', 'ip' => ''));
		self::$post['log'] = SpamCheckerCore::log(self::$post);

		if (self::$post['topic'])
			self::postDone();
	}

	/** integrate_create_topic */
	public static function createTopic(&$msgOptions, &$topicOptions, &$posterOptions)
	{
		if (self::$post === null || empty(self::$post['log']) || self::$post['topic'] || empty($topicOptions['id']))
			return;

		self::$post['topic'] = (int) $topicOptions['id'];
		SpamCheckerCore::update(self::$post['log'], array('id_topic' => self::$post['topic']));
		self::postDone();
	}

	private static function postDone()
	{
		if (self::$post['action'] === 'passed')
			return;

		if (self::$post['action'] === 'held')
			$_SESSION['scp_notice'] = true;
		SpamCheckerCore::countOpen();
		SpamCheckerCore::tell('held', self::$post);
	}

	/**
	 * integrate_modify_post: an innocent post that turns into an advert later.
	 */
	public static function modifyPost(&$columns, &$parameters, &$msgOptions, &$topicOptions, &$posterOptions)
	{
		global $user_info, $txt, $modSettings, $smcFunc;

		self::$post = null;
		if (empty($msgOptions['id']) || (!isset($msgOptions['body']) && !isset($msgOptions['subject'])))
			return;

		// Staff have to see what a waiting post says now, not what it said
		// before.
		if (self::openItems())
		{
			self::core();
			SpamCheckerCore::refresh((int) $msgOptions['id'], isset($msgOptions['subject']) ? $msgOptions['subject'] : null, isset($msgOptions['body']) ? $msgOptions['body'] : null);
		}
		if (!self::on('posts') || $user_info['is_guest'] || (isset($msgOptions['approved']) && empty($msgOptions['approved'])))
			return;

		self::core();
		if (SpamCheckerCore::exempt())
			return;

		$request = $smcFunc['db_query']('', '
			SELECT m.id_member, m.subject, m.body, m.approved, m.id_topic, m.id_board, t.id_first_msg
			FROM {db_prefix}messages AS m
				INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			WHERE m.id_msg = {int:msg}',
			array('msg' => (int) $msgOptions['id'])
		);
		$old = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);
		// Only their own post. An anonymous one has no member number, so it's
		// left alone.
		if (!$old || !$old['approved'] || (int) $old['id_member'] !== (int) $user_info['id'])
			return;

		$subject = isset($msgOptions['subject']) ? (string) $msgOptions['subject'] : $old['subject'];
		$body = isset($msgOptions['body']) ? (string) $msgOptions['body'] : $old['body'];
		try
		{
			if (!SpamCheckerCore::changed($old['subject'] . ' ' . $old['body'], $subject . ' ' . $body))
				return;
			$result = SpamCheckerCore::check(array(
				'kind' => 'post', 'edit' => true, 'member' => (int) $user_info['id'], 'name' => $user_info['name'], 'email' => $user_info['email'], 'ip' => $user_info['ip'],
				'subject' => $subject, 'text' => $body, 'board' => (int) $old['id_board'], 'topic' => (int) $old['id_topic'], 'msg' => (int) $msgOptions['id'],
				'new_topic' => $old['id_first_msg'] == $msgOptions['id'],
			));
		}
		catch (Throwable $e)
		{
			log_error('Spam Checker Pro: ' . $e->getMessage(), 'general');
			return;
		}

		if ($result['action'] === 'held' && empty($modSettings['postmod_active']))
			$result['action'] = 'flagged';
		$result['log'] = SpamCheckerCore::log($result);
		if ($result['action'] === 'blocked')
		{
			SpamCheckerCore::tell('blocked', $result);
			fatal_error($txt['scp_post_blocked'], false);
		}
		// SMF takes the post off the board itself, with all the counters, once
		// the edit is saved.
		if ($result['action'] === 'held')
			$msgOptions['approved'] = 0;
		self::$post = $result;
		self::postDone();
	}

	/**
	 * integrate_personal_message: these can't wait for approval, so they are
	 * sent or refused.
	 */
	public static function personalMessage(&$recipients, &$from, &$subject, &$message)
	{
		global $user_info;

		// Only what a member writes, not what the forum or another mod sends
		// for them.
		if (!self::on('pms') || !isset($_REQUEST['action']) || $_REQUEST['action'] !== 'pm' || empty($from['id']) || (int) $from['id'] !== (int) $user_info['id'])
			return;
		// Reporting a message to the administrators quotes it, spam and all.
		if (isset($_REQUEST['sa']) && $_REQUEST['sa'] === 'report')
			return;
		self::refuse('pm', (string) $subject, (string) $message);
	}

	/** integrate_profile_save */
	public static function profileSave(&$profile_vars, &$post_errors, $memID, $cur_profile = array(), $area = '')
	{
		global $user_info, $txt;

		if (!self::on('profiles') || !empty($post_errors) || (int) $memID !== (int) $user_info['id'])
			return;
		$text = '';
		foreach (array('website_title', 'website_url', 'personal_text', 'usertitle', 'signature') as $k)
			if (!empty($profile_vars[$k]) && is_string($profile_vars[$k]))
				$text .= $profile_vars[$k] . "<br>";
		if ($text !== '' && self::refuse('profile', '', $text))
		{
			$txt['profile_error_scp_profile'] = $txt['scp_profile_blocked'];
			$post_errors[] = 'scp_profile';
		}
	}

	/** Private messages and profiles: true when it's refused. */
	private static function refuse($kind, $subject, $text)
	{
		global $user_info, $txt;

		self::core();
		if (SpamCheckerCore::exempt())
			return false;
		try
		{
			// What somebody writes in private stays on this forum.
			$result = SpamCheckerCore::check(array(
				'kind' => $kind, 'member' => (int) $user_info['id'], 'name' => $user_info['name'], 'email' => $user_info['email'], 'ip' => $user_info['ip'], 'subject' => $subject, 'text' => $text,
			), $kind === 'pm' ? array('own', 'sfs', 'abuseipdb', 'honeypot') : null);
		}
		catch (Throwable $e)
		{
			log_error('Spam Checker Pro: ' . $e->getMessage(), 'general');
			return false;
		}
		if ($result['action'] !== 'blocked')
			return false;

		if ($kind === 'pm')
			$result['subject'] = $result['text'] = $result['hash'] = '';
		$result['log'] = SpamCheckerCore::log($result);
		SpamCheckerCore::tell('blocked', $result);
		if ($kind === 'pm')
			fatal_error($txt['scp_pm_blocked'], false);

		return true;
	}

	/**
	 * integrate_post2_end: a topic that waits for approval can't be opened by
	 * its author, so go to the board.
	 */
	public static function post2End()
	{
		if (self::$post !== null && self::$post['action'] === 'held' && !empty(self::$post['new_topic']))
			redirectexit('board=' . self::$post['board'] . '.0');
	}

	/** integrate_theme_context: tells people that they have to wait. */
	public static function themeContext()
	{
		global $context, $txt;

		// SMF would promise an activation email that a held account doesn't
		// get.
		if (self::$signup !== null && self::$signup['action'] === 'held' && isset($context['sub_template'], $context['description']) && $context['sub_template'] === 'after')
			$context['description'] = $txt['scp_signup_held'];

		if (isset($context['sub_template']) && $context['sub_template'] === 'registration_form' && self::on('signups') && !empty($GLOBALS['modSettings']['scp_trap']))
		{
			loadLanguage('SpamCheckerPro');
			loadTemplate('SpamCheckerPro');
			$context['template_layers'][] = 'scp_trap';
		}

		if (empty($_SESSION['scp_notice']) || !empty($context['simple_action']))
			return;
		unset($_SESSION['scp_notice']);
		loadLanguage('SpamCheckerPro');
		loadTemplate('SpamCheckerPro');
		$context['template_layers'][] = 'scp_notice';
	}

	/**
	 * integrate_after_approve_posts: approved in SMF's own moderation pages.
	 */
	public static function approvePosts($approve, $msgs)
	{
		if (!$approve || !self::openItems())
			return;
		self::core();
		SpamCheckerCore::settle('post', (array) $msgs, 'approved');
	}

	/** integrate_delete_members */
	public static function deleteMembers($users = array())
	{
		self::core();
		SpamCheckerCore::forgetMembers((array) $users);
	}

	/** integrate_daily_maintenance */
	public static function daily()
	{
		self::core();
		SpamCheckerCore::prune();
	}

	/* ---------- Pages ---------- */

	/** integrate_moderate_areas */
	public static function moderateAreas(&$areas)
	{
		global $txt, $modSettings;

		if (!self::on() || !isset($areas['main']['areas']))
			return;

		loadLanguage('SpamCheckerPro');
		$open = empty($modSettings['scp_open']) ? 0 : (int) $modSettings['scp_open'];
		$areas['main']['areas']['spamchecker'] = array(
			'label' => $txt['scp_title'],
			'amt' => $open,
			'file' => 'Class-SpamCheckerPro-Staff.php',
			'function' => 'SpamCheckerStaff::main',
			'icon' => 'security',
			'enabled' => allowedTo('scp_manage'),
			'subsections' => array(
				'queue' => array($txt['scp_tab_queue']),
				'log' => array($txt['scp_tab_log']),
				'check' => array($txt['scp_tab_check']),
				'lists' => array($txt['scp_tab_lists']),
			),
		);
	}

	/** integrate_profile_areas */
	public static function profileAreas(&$areas)
	{
		global $txt, $scripturl, $context;

		if (!self::on() || empty($areas['info']['areas']) || !allowedTo('scp_manage') || empty($context['id_member']))
			return;

		loadLanguage('SpamCheckerPro');
		$areas['info']['areas']['spamchecker'] = array(
			'label' => $txt['scp_profile'],
			'custom_url' => $scripturl . '?action=moderate;area=spamchecker;sa=check;u=' . (int) $context['id_member'],
			'icon' => 'security',
			'enabled' => true,
			'permission' => array('own' => array('scp_manage'), 'any' => array('scp_manage')),
		);
	}

	/** integrate_admin_areas */
	public static function adminAreas(&$areas)
	{
		global $txt;

		loadLanguage('SpamCheckerPro+SpamCheckerProAdmin');
		$areas['config']['areas']['spamchecker'] = array(
			'label' => $txt['scp_title'],
			'file' => 'Class-SpamCheckerPro-Admin.php',
			'function' => 'SpamCheckerAdmin::main',
			'icon' => 'security',
			'permission' => array('admin_forum'),
			'subsections' => array(
				'services' => array($txt['scp_tab_services']),
				'settings' => array($txt['scp_tab_settings']),
				'scan' => array($txt['scp_tab_scan']),
			),
		);
	}

	public static function loadPermissions(&$groups, &$list, &$left, &$hidden, &$relabel)
	{
		loadLanguage('SpamCheckerProAdmin');
		$groups['membergroup'][] = 'scp';
		$list['membergroup']['scp_exempt'] = array(false, 'scp');
		$list['membergroup']['scp_manage'] = array(false, 'scp');
	}

	public static function illegalGuestPermissions()
	{
		global $context;

		$context['non_guest_permissions'][] = 'scp_exempt';
		$context['non_guest_permissions'][] = 'scp_manage';
	}

	public static function credits()
	{
		global $context, $txt;

		loadLanguage('SpamCheckerPro');
		$context['credits_modifications'][] = sprintf($txt['scp_credits'], self::VERSION);
	}

	/* ---------- Other BoredSkull mods. Each hook only fires when that mod is installed. ---------- */

	private static function link($method, array $args)
	{
		global $sourcedir;

		if (!self::on())
			return;
		self::core();
		require_once($sourcedir . '/Class-SpamCheckerPro-Integrations.php');
		call_user_func_array(array('SpamCheckerIntegrations', $method), $args);
	}

	public static function automationTriggers(&$triggers)
	{
		self::link('automationTriggers', array(&$triggers));
	}

	public static function apiModules(&$modules)
	{
		self::link('apiModules', array(&$modules));
	}

	public static function insights(&$providers, $dates)
	{
		self::link('insights', array(&$providers, $dates));
	}

	public static function portalBlocks(&$types)
	{
		self::link('portalBlocks', array(&$types));
	}

	public static function blogComment($id_comment, $id_entry, $new = true)
	{
		self::link('blogComment', array((int) $id_comment, (int) $id_entry, $new));
	}

	public static function classified($id, $status)
	{
		self::link('classified', array((int) $id, (string) $status));
	}
}
