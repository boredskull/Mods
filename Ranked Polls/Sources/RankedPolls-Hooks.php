<?php

/**
 * Ranked Polls: what every page needs.
 *
 * The rest is in RankedPolls.php, loaded when there's a poll to show, save or count.
 *
 * @package RankedPolls
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

// Other mods may look for the main class without loading it themselves.
spl_autoload_register(function ($class)
{
	if ($class === 'RankedPolls')
		require_once(__DIR__ . '/RankedPolls.php');
});

class RankedPolls_Hooks
{
	const VERSION = '1.2.0';

	protected static $vote_action = null;
	protected static $edit_poll_action = null;

	public static function enabledBoards()
	{
		global $modSettings;

		$boards = !empty($modSettings['rp_boards']) ? json_decode($modSettings['rp_boards'], true) : array();

		return is_array($boards) ? array_map('intval', $boards) : array();
	}

	public static function boardEnabled($id_board)
	{
		global $modSettings;

		return !empty($modSettings['rp_enabled']) && in_array((int) $id_board, self::enabledBoards(), true);
	}

	/**
	 * integrate_load_theme: the "Ranked-choice" option on the forms for adding and editing polls.
	 */
	public static function loadTheme()
	{
		global $modSettings, $board, $topic, $board_info;

		if (empty($modSettings['rp_enabled']) || empty($board) || !empty($board_info['error']) || !isset($_REQUEST['action']))
			return;

		// The forms are also shown by the actions that save them: for previews, and if there's
		// something to put right. From the post form, polls can only be added to new topics.
		if (in_array($_REQUEST['action'], array('editpoll', 'editpoll2'), true)
			|| (empty($topic) && ($_REQUEST['action'] === 'post' || ($_REQUEST['action'] === 'post2' && isset($_REQUEST['poll'])))))
			RankedPolls::formOption();
	}

	/**
	 * Only for the pages that use them. They're separate from SMF's combined files, which
	 * would otherwise be different on these pages and have to be downloaded again.
	 */
	public static function loadAssets($script = true)
	{
		loadCSSFile('rankedpolls.css', array('minimize' => false, 'seed' => self::VERSION), 'smf_rankedpolls');
		if ($script)
			loadJavaScriptFile('rankedpolls.js', array('minimize' => false, 'defer' => true, 'seed' => self::VERSION), 'smf_rankedpolls');
	}

	/**
	 * integrate_actions
	 */
	public static function actions(&$actionArray)
	{
		$actionArray['rankedpoll'] = array('RankedPolls.php', 'RankedPolls::action');

		// SMF's normal vote action must not count votes on ranked polls.
		if (isset($actionArray['vote']))
		{
			self::$vote_action = $actionArray['vote'];
			$actionArray['vote'] = array('RankedPolls.php', 'RankedPolls::voteGuard');
		}

		// SMF edits/deletes choices before it fires its post-save hook.
		// Check structural changes here, before the core edit is executed.
		if (isset($actionArray['editpoll2']))
		{
			self::$edit_poll_action = $actionArray['editpoll2'];
			$actionArray['editpoll2'] = array('RankedPolls.php', 'RankedPolls::editPollGuard');
		}
	}

	/**
	 * integrate_after_create_post: a new topic with a poll.
	 */
	public static function afterCreatePost($msgOptions, $topicOptions = array(), $posterOptions = array())
	{
		global $board;

		if (empty($_POST['rp_ranked']) || empty($topicOptions['poll']))
			return;

		$id_board = !empty($topicOptions['board']) ? (int) $topicOptions['board'] : (int) $board;
		if (!self::boardEnabled($id_board) || !allowedTo('rankedpoll_create'))
			return;

		RankedPolls::makeRanked((int) $topicOptions['poll'], RankedPolls::wantedAnonymous());
	}

	/**
	 * integrate_redirect: runs after SMF has finished with a poll
	 * (adding one to a topic, editing, resetting votes, removing).
	 */
	public static function redirect(&$setLocation, &$refresh = false, &$permanent = false)
	{
		global $topic;

		$action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';

		if ($action === 'removepoll')
			RankedPolls::pruneOrphans();
		elseif ($action === 'editpoll2' && !empty($topic))
			RankedPolls::pollSaved($topic);
	}

	/**
	 * integrate_display_topic: find out if the topic's poll is ranked along with the rest of its
	 * details, so that topics with a normal poll need nothing more.
	 */
	public static function displayTopic(&$topic_selects, &$topic_tables, &$topic_parameters)
	{
		$topic_selects[] = 'rpoll.id_poll AS ranked_poll';
		$topic_tables[] = 'LEFT JOIN {db_prefix}rp_polls AS rpoll ON (rpoll.id_poll = t.id_poll)';
	}

	/**
	 * integrate_display_message_list: swap SMF's poll box for the ranked
	 * ballot and results.
	 */
	public static function displayMessageList(&$messages, &$posters)
	{
		global $context;

		// Disabling Ranked Polls stops creating new ranked polls, but existing
		// ranked polls must still render their original ballot and results.
		// Otherwise SMF renders a normal poll that voteGuard rightly rejects.
		if (!empty($context['is_poll']) && !empty($context['topicinfo']['ranked_poll']))
			RankedPolls::showPoll((int) $context['topicinfo']['id_poll']);
	}

	/**
	 * integrate_fetch_alerts: our alert text lives in our language file.
	 */
	public static function fetchAlerts(&$alerts, &$formats = array())
	{
		loadLanguage('RankedPolls');
	}
}
