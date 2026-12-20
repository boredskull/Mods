<?php

/**
 * Questions & Answers for SMF 2.1: settings, and deciding what each page needs.
 *
 * Turns topics into questions: replies are answers that members vote up
 * or down, answers can be sorted by score, the asker (or a moderator)
 * accepts the best answer, which marks the topic solved, and members earn
 * reputation from votes and accepted answers. Boards can allow questions
 * optionally or be question-only.
 *
 * Only this file is loaded on every page. Question topics also use
 * QuestionsAnswers-Display.php, changes use QuestionsAnswers-Manage.php, and the
 * pages and admin panel are in QuestionsAnswers-Pages.php.
 *
 * @package QuestionsAnswers
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.1
 */

if (!defined('SMF'))
	die('No direct access...');

class QA
{
	const VERSION = '1.3.1';

	const MODE_OFF = 0;
	const MODE_OPTIONAL = 1;
	const MODE_ONLY = 2;

	/** @var array|null|false Question row for the topic being displayed */
	public static $current = null;

	/** @var array Topic row (first message, starter, board...) for the topic being displayed */
	public static $topic_row = array();

	protected static $questions = array();

	/**
	 * Escape text for HTML exactly once. SMF stores subjects, member names and
	 * board names already escaped ("&" as "&amp;"), so decode first; otherwise
	 * they show up as "Q&amp;A". Anything not escaped yet is escaped as normal.
	 */
	public static function escape($text)
	{
		$text = function_exists('un_htmlspecialchars') ? un_htmlspecialchars((string) $text) : htmlspecialchars_decode((string) $text, ENT_QUOTES);

		return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	public static function enabled()
	{
		global $modSettings;

		return !empty($modSettings['qa_enabled']);
	}

	public static function setting($key, $default = 0)
	{
		global $modSettings;

		return isset($modSettings['qa_' . $key]) ? $modSettings['qa_' . $key] : $default;
	}

	/**
	 * @return array id_board => mode
	 */
	public static function boards()
	{
		static $from = null, $out = array();

		$setting = (string) self::setting('boards', '{}');
		if ($setting === $from)
			return $out;

		$from = $setting;
		$boards = json_decode($setting, true);
		$out = array();
		foreach (is_array($boards) ? $boards : array() as $id => $mode)
			if ((int) $mode > 0)
				$out[(int) $id] = min(2, (int) $mode);

		return $out;
	}

	public static function boardMode($id_board)
	{
		$boards = self::boards();

		return isset($boards[(int) $id_board]) ? $boards[(int) $id_board] : self::MODE_OFF;
	}

	public static function points()
	{
		return array(
			'up' => (int) self::setting('points_up', 10),
			'down' => (int) self::setting('points_down', 2),
			'accepted' => (int) self::setting('points_accepted', 15),
		);
	}

	/**
	 * integrate_load_theme: on question topics and boards, switch on the rest of the mod
	 * for this page. Everywhere else there's nothing to do.
	 */
	public static function loadTheme()
	{
		global $topic, $board;

		if (empty($board) || !empty($_REQUEST['action']) || isset($_REQUEST['xml']) || !self::enabled())
			return;

		$mode = self::boardMode($board);

		if (empty($topic))
		{
			if ($mode !== self::MODE_OFF && self::setting('index_badges', 1))
				self::addHook('integrate_messageindex_buttons', 'decorateTopics');
			return;
		}

		if ($mode === self::MODE_OFF && !self::setting('rep_everywhere', 0))
			return;

		if ($mode !== self::MODE_OFF)
			self::addHook('integrate_display_topic', 'displayTopic');
		self::addHook('integrate_display_message_list', 'displayMessageList');
		self::addHook('integrate_load_member_data', 'loadMemberData');
		self::addHook('integrate_prepare_display_context', 'prepareDisplayContext');
	}

	/**
	 * For this page only.
	 */
	protected static function addHook($hook, $method)
	{
		add_integration_function($hook, 'QA_Display::' . $method, false, '$sourcedir/QuestionsAnswers-Display.php');
	}

	/**
	 * Only for the pages that use them. They're separate from SMF's combined styles, which
	 * would otherwise be different on these pages and have to be downloaded again.
	 */
	public static function loadStyles()
	{
		loadCSSFile('questionsanswers.css', array('minimize' => false, 'seed' => self::VERSION), 'smf_qa');
	}

	/**
	 * integrate_post_end
	 */
	public static function postEnd()
	{
		global $board, $topic;

		// SMF fetches a message preview as XML. Adding anything to that stops the preview from showing.
		if (isset($_REQUEST['xml']) || !empty($topic) || empty($board) || !self::enabled())
			return;

		$mode = self::boardMode($board);
		if ($mode !== self::MODE_OFF)
			QA::postOptions($mode);
	}

	public static function actions(&$actionArray)
	{
		$actionArray['questions'] = array('QuestionsAnswers-Pages.php', 'QA_Pages::action');
	}

	public static function menuButtons(&$buttons)
	{
		global $txt, $scripturl;

		if (!self::enabled() || !self::setting('show_menu', 1) || empty(self::boards()))
			return;

		loadLanguage('QuestionsAnswers');

		$button = array('questions' => array(
			'title' => $txt['qa_menu'],
			'href' => $scripturl . '?action=questions',
			'show' => true,
			'icon' => 'help',
		));

		$keys = array_keys($buttons);
		$pos = array_search('search', $keys, true);
		if ($pos === false)
			$pos = array_search('home', $keys, true);
		$buttons = $pos === false ? $button + $buttons : array_slice($buttons, 0, $pos + 1, true) + $button + array_slice($buttons, $pos + 1, null, true);
	}

	public static function fetchAlerts(&$alerts, &$formats = array())
	{
		loadLanguage('QuestionsAnswers');
	}

	/**
	 * Anything else is in QA_Manage, loaded the first time it's needed.
	 */
	public static function __callStatic($name, $arguments)
	{
		require_once(__DIR__ . '/QuestionsAnswers-Manage.php');

		if (static::class === 'QA_Manage' || !method_exists('QA_Manage', $name))
			throw new \BadMethodCallException('Call to undefined method QA::' . $name . '()');

		return call_user_func_array(array('QA_Manage', $name), $arguments);
	}
}
