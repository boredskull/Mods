<?php

/**
 * Solved Pro
 *
 * Mark topics as solved, pick the post that solved them, and configure
 * everything per board.
 *
 * @package SolvedPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	die('No direct access...');

class SolvedPro
{
	const VERSION = '1.1.0';
	const DEFAULT_COLOR = '#2e8b57';

	/** @var array|null Per-board settings, keyed by board id. */
	private static $boardCache = null;

	/** @var array Solved state per topic: row array, or false when not solved. */
	private static $topicState = array();

	/** @var array Memoised permission checks. */
	private static $permCache = array();

	/** @var bool Whether CSS has been queued for this page. */
	private static $assetsLoaded = false;

	/* --------------------------------------------------------------------
	 * Core helpers / public API (safe for other mods to call)
	 * ------------------------------------------------------------------ */

	public static function enabled()
	{
		global $modSettings;

		return !empty($modSettings['solvedpro_enabled']);
	}

	public static function boardDefaults()
	{
		return array(
			'enabled' => 0,
			'starter_can' => 1,
			'require_post' => 0,
			'starter_unsolve' => 1,
			'auto_lock' => 0,
			'move_to' => 0,
			'reminder_days' => 0,
			'color' => '',
		);
	}

	/**
	 * All stored board settings.
	 */
	public static function boards()
	{
		global $smcFunc;

		if (self::$boardCache !== null)
			return self::$boardCache;

		if (($cached = cache_get_data('solvedpro_boards', 3600)) !== null)
			return self::$boardCache = $cached;

		$boards = array();
		$request = $smcFunc['db_query']('', '
			SELECT id_board, enabled, starter_can, require_post, starter_unsolve,
				auto_lock, move_to, reminder_days, color
			FROM {db_prefix}solvedpro_boards',
			array()
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$id = (int) $row['id_board'];
			unset($row['id_board']);
			foreach ($row as $k => $v)
				$row[$k] = $k === 'color' ? (string) $v : (int) $v;
			$boards[$id] = $row;
		}
		$smcFunc['db_free_result']($request);

		cache_put_data('solvedpro_boards', $boards, 3600);

		return self::$boardCache = $boards;
	}

	public static function boardSettings($id_board)
	{
		$boards = self::boards();

		return isset($boards[(int) $id_board]) ? $boards[(int) $id_board] : self::boardDefaults();
	}

	public static function boardEnabled($id_board)
	{
		if (!self::enabled() || empty($id_board))
			return false;

		$settings = self::boardSettings($id_board);

		return !empty($settings['enabled']);
	}

	public static function enabledBoards()
	{
		$out = array();
		foreach (self::boards() as $id => $s)
			if (!empty($s['enabled']))
				$out[] = $id;

		return $out;
	}

	public static function sanitizeBoardInput($in)
	{
		$in = is_array($in) ? $in : array();
		$out = self::boardDefaults();

		foreach (array('enabled', 'starter_can', 'require_post', 'starter_unsolve', 'auto_lock') as $k)
			$out[$k] = !empty($in[$k]) ? 1 : 0;

		$out['move_to'] = isset($in['move_to']) ? max(0, (int) $in['move_to']) : 0;
		$out['reminder_days'] = isset($in['reminder_days']) ? min(365, max(0, (int) $in['reminder_days'])) : 0;

		$color = isset($in['color']) ? trim((string) $in['color']) : '';
		$out['color'] = preg_match('~^#[0-9a-fA-F]{6}$~', $color) ? strtolower($color) : '';

		return $out;
	}

	public static function saveBoardSettings($id_board, array $s)
	{
		global $smcFunc;

		$id_board = (int) $id_board;
		if ($id_board <= 0)
			return;

		$s = self::sanitizeBoardInput($s);

		// Don't move a topic into the board it is already in.
		if ($s['move_to'] == $id_board)
			$s['move_to'] = 0;

		$smcFunc['db_insert']('replace',
			'{db_prefix}solvedpro_boards',
			array(
				'id_board' => 'int', 'enabled' => 'int', 'starter_can' => 'int', 'require_post' => 'int',
				'starter_unsolve' => 'int', 'auto_lock' => 'int', 'move_to' => 'int',
				'reminder_days' => 'int', 'color' => 'string-7',
			),
			array(
				$id_board, $s['enabled'], $s['starter_can'], $s['require_post'],
				$s['starter_unsolve'], $s['auto_lock'], $s['move_to'],
				$s['reminder_days'], $s['color'],
			),
			array('id_board')
		);

		self::clearBoardCache();
	}

	/**
	 * Save several boards in one query (admin Boards tab).
	 *
	 * @param array $all Board id => raw input.
	 */
	public static function saveManyBoardSettings(array $all)
	{
		global $smcFunc;

		$rows = array();
		foreach ($all as $id_board => $in)
		{
			$id_board = (int) $id_board;
			if ($id_board <= 0)
				continue;
			$s = self::sanitizeBoardInput($in);
			if ($s['move_to'] == $id_board)
				$s['move_to'] = 0;
			$rows[] = array($id_board, $s['enabled'], $s['starter_can'], $s['require_post'], $s['starter_unsolve'], $s['auto_lock'], $s['move_to'], $s['reminder_days'], $s['color']);
		}

		foreach (array_chunk($rows, 200) as $chunk)
			$smcFunc['db_insert']('replace',
				'{db_prefix}solvedpro_boards',
				array(
					'id_board' => 'int', 'enabled' => 'int', 'starter_can' => 'int', 'require_post' => 'int',
					'starter_unsolve' => 'int', 'auto_lock' => 'int', 'move_to' => 'int',
					'reminder_days' => 'int', 'color' => 'string-7',
				),
				$chunk,
				array('id_board')
			);

		self::clearBoardCache();
	}

	public static function clearBoardCache()
	{
		self::$boardCache = null;
		cache_put_data('solvedpro_boards', null);
	}

	/**
	 * Solved rows for a list of topics, keyed by topic id (unsolved topics omitted).
	 */
	public static function getSolved($topics)
	{
		global $smcFunc;

		$topics = array_values(array_unique(array_filter(array_map('intval', (array) $topics))));
		if (empty($topics))
			return array();

		$need = array_values(array_diff($topics, array_keys(self::$topicState)));
		if (!empty($need))
		{
			foreach ($need as $t)
				self::$topicState[$t] = false;

			$request = $smcFunc['db_query']('', '
				SELECT id_topic, id_msg, id_member_solution, id_member_solved, solved_time, auto_locked, moved_from
				FROM {db_prefix}solvedpro_topics
				WHERE id_topic IN ({array_int:topics})',
				array('topics' => $need)
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
				self::$topicState[(int) $row['id_topic']] = array_map('intval', $row);
			$smcFunc['db_free_result']($request);
		}

		$out = array();
		foreach ($topics as $t)
			if (!empty(self::$topicState[$t]))
				$out[$t] = self::$topicState[$t];

		return $out;
	}

	/**
	 * @return array|false
	 */
	public static function isSolved($id_topic)
	{
		$rows = self::getSolved(array($id_topic));

		return isset($rows[(int) $id_topic]) ? $rows[(int) $id_topic] : false;
	}

	/**
	 * Can the current user see the Unsolved topics and Top solvers pages?
	 */
	public static function canViewLists()
	{
		return self::enabled() && allowedTo('solvedpro_view_lists');
	}

	private static function allowed($permission, $id_board)
	{
		$key = $permission . '|' . (int) $id_board;
		if (!isset(self::$permCache[$key]))
			self::$permCache[$key] = allowedTo($permission, array((int) $id_board));

		return self::$permCache[$key];
	}

	/**
	 * Can the current user mark this topic? Returns 'any', 'own' or false.
	 *
	 * @param array $topic Needs id_board and id_member_started.
	 */
	public static function canMark(array $topic)
	{
		global $user_info;

		if ($user_info['is_guest'] || !self::boardEnabled($topic['id_board']))
			return false;

		if (self::allowed('solvedpro_mark_any', $topic['id_board']))
			return 'any';

		$s = self::boardSettings($topic['id_board']);
		if (!empty($s['starter_can'])
			&& (int) $topic['id_member_started'] === (int) $user_info['id']
			&& self::allowed('solvedpro_mark_own', $topic['id_board']))
			return 'own';

		return false;
	}

	public static function canUnsolve(array $topic)
	{
		$level = self::canMark($topic);
		if ($level === 'any')
			return true;

		if ($level === 'own')
		{
			$s = self::boardSettings($topic['id_board']);

			return !empty($s['starter_unsolve']);
		}

		return false;
	}

	/**
	 * Mark a topic solved (or change/clear its solution).
	 *
	 * @param array $row Topic row: id_topic, id_board, id_member_started, id_first_msg, locked, subject.
	 * @param int $id_msg Solution message (0 = solved without a specific post).
	 * @param int $author Author of the solution message.
	 * @param int $id_member Member performing the action.
	 * @param array|false|null $previous Previous solved row, or null to look it up.
	 */
	public static function markSolved(array $row, $id_msg, $author, $id_member, $previous = null)
	{
		global $smcFunc, $sourcedir, $modSettings;

		$id_topic = (int) $row['id_topic'];
		$id_msg = (int) $id_msg;
		$author = (int) $author;
		if ($previous === null)
			$previous = self::isSolved($id_topic);

		$bs = self::boardSettings($row['id_board']);
		$auto_locked = $previous ? (int) $previous['auto_locked'] : 0;
		$moved_from = $previous ? (int) $previous['moved_from'] : 0;
		$solved_time = $previous ? (int) $previous['solved_time'] : time();

		if (!$previous)
		{
			// Auto-lock only topics that are currently open, so unsolving can safely reopen them.
			if (!empty($bs['auto_lock']) && empty($row['locked']))
			{
				$smcFunc['db_query']('', '
					UPDATE {db_prefix}topics
					SET locked = {int:locked}
					WHERE id_topic = {int:topic}',
					array('locked' => 1, 'topic' => $id_topic)
				);
				$auto_locked = 1;
			}

			if (!empty($bs['move_to']) && $bs['move_to'] != $row['id_board'] && self::boardExists($bs['move_to']))
			{
				require_once($sourcedir . '/MoveTopic.php');
				moveTopics(array($id_topic), (int) $bs['move_to']);
				$moved_from = (int) $row['id_board'];
			}
		}

		$smcFunc['db_insert']('replace',
			'{db_prefix}solvedpro_topics',
			array(
				'id_topic' => 'int', 'id_msg' => 'int', 'id_member_solution' => 'int', 'id_member_solved' => 'int',
				'solved_time' => 'int', 'auto_locked' => 'int', 'moved_from' => 'int',
			),
			array($id_topic, $id_msg, $author, (int) $id_member, $solved_time, $auto_locked, $moved_from),
			array('id_topic')
		);

		$oldAuthor = $previous ? (int) $previous['id_member_solution'] : 0;
		if ($oldAuthor !== $author)
		{
			if ($oldAuthor > 0)
				self::adjustCount($oldAuthor, -1);
			if ($author > 0)
				self::adjustCount($author, 1);
		}

		if (!$previous)
			$action = $id_msg ? 'solve_post' : 'solve';
		else
			$action = $id_msg ? 'change' : 'clear';
		self::log($id_topic, $id_msg, $id_member, $action);

		self::$topicState[$id_topic] = array(
			'id_topic' => $id_topic, 'id_msg' => $id_msg, 'id_member_solution' => $author,
			'id_member_solved' => (int) $id_member, 'solved_time' => $solved_time,
			'auto_locked' => $auto_locked, 'moved_from' => $moved_from,
		);

		// Forget any pending reminder for this topic.
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}solvedpro_reminders
			WHERE id_topic = {int:topic}',
			array('topic' => $id_topic)
		);

		if (!empty($modSettings['solvedpro_alerts']))
		{
			if ($author > 0 && $author != $id_member && $author != $oldAuthor && $id_msg > 0)
				self::sendAlert($author, 'solvedpro_solution', $id_msg, $row, $id_member);

			if (!$previous && !empty($row['id_member_started']) && $row['id_member_started'] != $id_member)
				self::sendAlert((int) $row['id_member_started'], 'solvedpro_solved', (int) $row['id_first_msg'], $row, $id_member);
		}

		call_integration_hook('integrate_solvedpro_solved', array($row, $id_msg, $author, $id_member, $previous));
	}

	/**
	 * Mark a topic as no longer solved.
	 */
	public static function markUnsolved(array $row, $id_member, $previous = null)
	{
		global $smcFunc, $sourcedir;

		$id_topic = (int) $row['id_topic'];
		if ($previous === null)
			$previous = self::isSolved($id_topic);
		if (!$previous)
			return;

		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}solvedpro_topics
			WHERE id_topic = {int:topic}',
			array('topic' => $id_topic)
		);

		// Only reopen topics we locked ourselves (and that are still moderator-locked).
		if (!empty($previous['auto_locked']) && (int) $row['locked'] === 1)
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}topics
				SET locked = {int:unlocked}
				WHERE id_topic = {int:topic}',
				array('unlocked' => 0, 'topic' => $id_topic)
			);

		// Move it back if we moved it and it hasn't been moved elsewhere since.
		if (!empty($previous['moved_from']) && self::boardExists($previous['moved_from']))
		{
			$bs = self::boardSettings($previous['moved_from']);
			if (!empty($bs['move_to']) && $bs['move_to'] == $row['id_board'])
			{
				require_once($sourcedir . '/MoveTopic.php');
				moveTopics(array($id_topic), (int) $previous['moved_from']);
			}
		}

		if (!empty($previous['id_member_solution']))
			self::adjustCount((int) $previous['id_member_solution'], -1);

		self::log($id_topic, 0, $id_member, 'unsolve');
		self::$topicState[$id_topic] = false;

		call_integration_hook('integrate_solvedpro_unsolved', array($row, $id_member, $previous));
	}

	private static function boardExists($id_board)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT id_board
			FROM {db_prefix}boards
			WHERE id_board = {int:board}
			LIMIT 1',
			array('board' => (int) $id_board)
		);
		$exists = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);

		return $exists;
	}

	private static function adjustCount($id_member, $delta)
	{
		global $smcFunc;

		if ($delta > 0)
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}members
				SET solvedpro_solutions = solvedpro_solutions + 1
				WHERE id_member = {int:member}',
				array('member' => (int) $id_member)
			);
		else
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}members
				SET solvedpro_solutions = solvedpro_solutions - 1
				WHERE id_member = {int:member}
					AND solvedpro_solutions > {int:zero}',
				array('member' => (int) $id_member, 'zero' => 0)
			);

		self::clearMemberCache($id_member);
	}

	private static function clearMemberCache($id_member)
	{
		global $modSettings;

		if (!empty($modSettings['cache_enable']) && $modSettings['cache_enable'] >= 2)
			foreach (array('minimal', 'normal', 'profile') as $set)
				cache_put_data('member_data-' . $set . '-' . (int) $id_member, null, 120);
	}

	private static function log($id_topic, $id_msg, $id_member, $action)
	{
		global $smcFunc;

		$smcFunc['db_insert']('insert',
			'{db_prefix}solvedpro_log',
			array('id_topic' => 'int', 'id_msg' => 'int', 'id_member' => 'int', 'action' => 'string-20', 'log_time' => 'int'),
			array((int) $id_topic, (int) $id_msg, (int) $id_member, $action, time()),
			array('id_log')
		);
	}

	private static function sendAlert($to, $action, $id_msg, array $topic, $from_id)
	{
		global $smcFunc, $sourcedir, $user_info, $scripturl;

		require_once($sourcedir . '/Subs-Notify.php');
		$prefs = getNotifyPrefs((int) $to, 'solvedpro', true);
		if (empty($prefs[$to]['solvedpro']) || !($prefs[$to]['solvedpro'] & 1))
			return;

		$from_name = '';
		if ($from_id > 0)
			$from_name = (int) $from_id === (int) $user_info['id'] ? $user_info['name'] : '';

		$smcFunc['db_insert']('insert',
			'{db_prefix}user_alerts',
			array(
				'alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string',
				'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string',
				'is_read' => 'int', 'extra' => 'string',
			),
			array(
				time(), (int) $to, (int) $from_id, $from_name,
				'msg', (int) $id_msg, $action,
				0, $smcFunc['json_encode'](array(
					'topic' => (int) $topic['id_topic'],
					'board' => (int) $topic['id_board'],
					'msg' => (int) $id_msg,
					'content_subject' => isset($topic['subject']) ? $topic['subject'] : '',
					'content_link' => $scripturl . '?topic=' . (int) $topic['id_topic'] . '.msg' . (int) $id_msg . '#msg' . (int) $id_msg,
				)),
			),
			array('id_alert')
		);

		updateMemberData((int) $to, array('alerts' => '+'));
	}

	public static function loadAssets($id_board = 0)
	{
		global $modSettings;

		if (self::$assetsLoaded)
			return;
		self::$assetsLoaded = true;

		loadCSSFile('solvedpro.css', array('minimize' => true, 'seed' => self::VERSION), 'smf_solvedpro');

		$color = !empty($modSettings['solvedpro_color']) ? $modSettings['solvedpro_color'] : self::DEFAULT_COLOR;
		if ($id_board)
		{
			$bs = self::boardSettings($id_board);
			if (!empty($bs['color']))
				$color = $bs['color'];
		}
		if (preg_match('~^#[0-9a-fA-F]{6}$~', $color))
			addInlineCss(':root { --solvedpro-color: ' . $color . '; }');
	}

	private static function loadTopic($id_topic)
	{
		global $smcFunc;

		if (empty($id_topic))
			return false;

		$request = $smcFunc['db_query']('', '
			SELECT t.id_topic, t.id_board, t.id_member_started, t.id_first_msg, t.locked, t.approved, m.subject
			FROM {db_prefix}topics AS t
				INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
				INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
			WHERE t.id_topic = {int:topic}
				AND {query_see_board}
			LIMIT 1',
			array('topic' => (int) $id_topic)
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		if (empty($row))
			return false;

		foreach (array('id_topic', 'id_board', 'id_member_started', 'id_first_msg', 'locked', 'approved') as $k)
			$row[$k] = (int) $row[$k];

		return $row;
	}

	/* --------------------------------------------------------------------
	 * Front-end actions: ?action=solvedpro;sa=...
	 * ------------------------------------------------------------------ */

	public static function action()
	{
		loadLanguage('SolvedPro');

		if (!self::enabled())
			fatal_lang_error('solvedpro_disabled', false);

		$subActions = array(
			'solve' => 'actionSolve',
			'unsolve' => 'actionUnsolve',
			'unsolved' => 'actionUnsolved',
			'top' => 'actionTop',
		);
		$sa = isset($_REQUEST['sa'], $subActions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'unsolved';

		call_user_func(array(__CLASS__, $subActions[$sa]));
	}

	private static function requestTopic()
	{
		global $topic;

		if (!empty($topic))
			return (int) $topic;

		return isset($_REQUEST['t']) ? (int) $_REQUEST['t'] : 0;
	}

	public static function actionSolve()
	{
		global $smcFunc, $user_info, $modSettings;

		checkSession('get');

		$row = self::loadTopic(self::requestTopic());
		if (!$row || empty($row['approved']))
			fatal_lang_error('solvedpro_no_topic', false);

		$level = self::canMark($row);
		if (!$level)
			fatal_lang_error('solvedpro_no_permission', false);

		// Changing or clearing the solution of a solved topic needs the same rights as unsolving it.
		$previous = self::isSolved($row['id_topic']);
		if ($previous && !self::canUnsolve($row))
			fatal_lang_error('solvedpro_no_permission', false);

		$bs = self::boardSettings($row['id_board']);
		$id_msg = isset($_REQUEST['solution']) ? (int) $_REQUEST['solution'] : 0;
		$author = 0;

		if ($id_msg > 0)
		{
			$request = $smcFunc['db_query']('', '
				SELECT id_msg, id_member, approved
				FROM {db_prefix}messages
				WHERE id_msg = {int:msg}
					AND id_topic = {int:topic}
				LIMIT 1',
				array('msg' => $id_msg, 'topic' => $row['id_topic'])
			);
			$msg = $smcFunc['db_fetch_assoc']($request);
			$smcFunc['db_free_result']($request);

			if (empty($msg) || empty($msg['approved']))
				fatal_lang_error('solvedpro_bad_post', false);

			if ($id_msg == $row['id_first_msg'] && empty($modSettings['solvedpro_allow_first_post']))
				fatal_lang_error('solvedpro_no_first_post', false);

			if ($level === 'own' && (int) $msg['id_member'] === (int) $user_info['id'] && empty($modSettings['solvedpro_allow_own_post']))
				fatal_lang_error('solvedpro_no_own_post', false);

			$author = (int) $msg['id_member'];
		}
		elseif (!empty($bs['require_post']))
			fatal_lang_error('solvedpro_post_required', false);

		self::markSolved($row, $id_msg, $author, $user_info['id'], $previous);

		redirectexit('topic=' . $row['id_topic'] . ($id_msg ? '.msg' . $id_msg . '#msg' . $id_msg : '.0'));
	}

	public static function actionUnsolve()
	{
		global $user_info;

		checkSession('get');

		$row = self::loadTopic(self::requestTopic());
		if (!$row)
			fatal_lang_error('solvedpro_no_topic', false);

		$previous = self::isSolved($row['id_topic']);
		if (!$previous)
			redirectexit('topic=' . $row['id_topic'] . '.0');

		if (!self::canUnsolve($row))
			fatal_lang_error('solvedpro_no_permission', false);

		$bs = self::boardSettings($row['id_board']);

		// "Clear solution" keeps the topic solved, unless the board insists on a solution post.
		if (!empty($_REQUEST['clear']) && empty($bs['require_post']))
			self::markSolved($row, 0, 0, $user_info['id'], $previous);
		else
			self::markUnsolved($row, $user_info['id'], $previous);

		redirectexit('topic=' . $row['id_topic'] . '.0');
	}

	public static function actionUnsolved()
	{
		global $context, $txt, $scripturl, $smcFunc, $modSettings;

		isAllowedTo('solvedpro_view_lists');
		loadTemplate('SolvedPro');
		self::loadAssets();

		$enabled = self::enabledBoards();

		// Boards the user can see that use Solved Pro.
		$context['solvedpro_boards'] = array();
		if (!empty($enabled))
		{
			$request = $smcFunc['db_query']('', '
				SELECT b.id_board, b.name
				FROM {db_prefix}boards AS b
					INNER JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
				WHERE b.id_board IN ({array_int:boards})
					AND {query_see_board}
				ORDER BY c.cat_order, b.board_order',
				array('boards' => $enabled)
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$context['solvedpro_boards'][(int) $row['id_board']] = $row['name'];
			$smcFunc['db_free_result']($request);
		}

		$b = isset($_REQUEST['b']) ? (int) $_REQUEST['b'] : 0;
		$context['solvedpro_filter_board'] = isset($context['solvedpro_boards'][$b]) ? $b : 0;
		$context['solvedpro_filter_noreplies'] = !empty($_REQUEST['noreplies']);
		$boardFilter = $context['solvedpro_filter_board'] ? array($b) : array_keys($context['solvedpro_boards']);

		$base = $scripturl . '?action=solvedpro;sa=unsolved'
			. ($context['solvedpro_filter_board'] ? ';b=' . $b : '')
			. ($context['solvedpro_filter_noreplies'] ? ';noreplies=1' : '');

		$context['solvedpro_topics'] = array();
		$total = 0;
		$per_page = !empty($modSettings['defaultMaxTopics']) ? (int) $modSettings['defaultMaxTopics'] : 20;
		$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;

		if (!empty($boardFilter))
		{
			$params = array('boards' => $boardFilter, 'approved' => 1, 'zero' => 0);
			$where = '
				t.id_board IN ({array_int:boards})
				AND t.approved = {int:approved}
				AND sp.id_topic IS NULL
				AND {query_see_board}' . ($context['solvedpro_filter_noreplies'] ? '
				AND t.num_replies = {int:zero}' : '');

			$request = $smcFunc['db_query']('', '
				SELECT COUNT(*)
				FROM {db_prefix}topics AS t
					INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
					LEFT JOIN {db_prefix}solvedpro_topics AS sp ON (sp.id_topic = t.id_topic)
				WHERE ' . $where,
				$params
			);
			list ($total) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			$total = (int) $total;

			if ($start >= $total)
				$start = 0;

			if ($total > 0)
			{
				$request = $smcFunc['db_query']('', '
					SELECT t.id_topic, t.id_board, t.num_replies, t.num_views, t.id_last_msg, b.name AS board_name,
						mf.subject, mf.poster_time AS first_time, mf.id_member AS first_id,
						COALESCE(memf.real_name, mf.poster_name) AS first_name,
						ml.poster_time AS last_time, ml.id_member AS last_id,
						COALESCE(meml.real_name, ml.poster_name) AS last_name
					FROM {db_prefix}topics AS t
						INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
						INNER JOIN {db_prefix}messages AS mf ON (mf.id_msg = t.id_first_msg)
						INNER JOIN {db_prefix}messages AS ml ON (ml.id_msg = t.id_last_msg)
						LEFT JOIN {db_prefix}members AS memf ON (memf.id_member = mf.id_member)
						LEFT JOIN {db_prefix}members AS meml ON (meml.id_member = ml.id_member)
						LEFT JOIN {db_prefix}solvedpro_topics AS sp ON (sp.id_topic = t.id_topic)
					WHERE ' . $where . '
					ORDER BY t.id_last_msg DESC
					LIMIT {int:start}, {int:limit}',
					array_merge($params, array('start' => $start, 'limit' => $per_page))
				);
				while ($row = $smcFunc['db_fetch_assoc']($request))
				{
					censorText($row['subject']);
					$context['solvedpro_topics'][] = array(
						'id' => (int) $row['id_topic'],
						'href' => $scripturl . '?topic=' . $row['id_topic'] . '.0',
						'subject' => $row['subject'],
						'board' => array(
							'id' => (int) $row['id_board'],
							'name' => $row['board_name'],
							'href' => $scripturl . '?board=' . $row['id_board'] . '.0',
						),
						'replies' => comma_format($row['num_replies']),
						'views' => comma_format($row['num_views']),
						'starter' => self::memberLink($row['first_id'], $row['first_name']),
						'started' => timeformat($row['first_time']),
						'last_poster' => self::memberLink($row['last_id'], $row['last_name']),
						'last_time' => timeformat($row['last_time']),
						'last_href' => $scripturl . '?topic=' . $row['id_topic'] . '.msg' . $row['id_last_msg'] . '#new',
					);
				}
				$smcFunc['db_free_result']($request);
			}
		}

		$context['page_index'] = constructPageIndex($base, $start, $total, $per_page);
		$context['solvedpro_total'] = $total;
		$context['page_title'] = $txt['solvedpro_unsolved_topics'];
		$context['linktree'][] = array('url' => $scripturl . '?action=solvedpro;sa=unsolved', 'name' => $txt['solvedpro_unsolved_topics']);
		$context['sub_template'] = 'solvedpro_unsolved';
	}

	public static function actionTop()
	{
		global $context, $txt, $scripturl, $smcFunc;

		isAllowedTo('solvedpro_view_lists');
		loadTemplate('SolvedPro');
		self::loadAssets();

		$periods = array('week' => 7, 'month' => 30, 'year' => 365, 'all' => 0);
		$period = isset($_REQUEST['period'], $periods[$_REQUEST['period']]) ? $_REQUEST['period'] : 'month';
		$context['solvedpro_period'] = $period;
		$context['solvedpro_periods'] = array_keys($periods);

		$request = $smcFunc['db_query']('', '
			SELECT sp.id_member_solution, COUNT(*) AS solutions, COALESCE(mem.real_name, {string:empty}) AS real_name
			FROM {db_prefix}solvedpro_topics AS sp
				INNER JOIN {db_prefix}topics AS t ON (t.id_topic = sp.id_topic)
				INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = sp.id_member_solution)
			WHERE sp.id_member_solution > {int:zero}
				AND {query_see_board}' . ($periods[$period] ? '
				AND sp.solved_time >= {int:since}' : '') . '
			GROUP BY sp.id_member_solution, mem.real_name
			ORDER BY solutions DESC
			LIMIT {int:limit}',
			array('zero' => 0, 'empty' => '', 'since' => time() - $periods[$period] * 86400, 'limit' => 25)
		);
		$context['solvedpro_top'] = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['solvedpro_top'][] = array(
				'link' => self::memberLink($row['id_member_solution'], $row['real_name']),
				'solutions' => comma_format($row['solutions']),
				'raw' => (int) $row['solutions'],
			);
		$smcFunc['db_free_result']($request);

		$context['page_title'] = $txt['solvedpro_top_solvers'];
		$context['linktree'][] = array('url' => $scripturl . '?action=solvedpro;sa=top', 'name' => $txt['solvedpro_top_solvers']);
		$context['sub_template'] = 'solvedpro_top';
	}

	private static function memberLink($id, $name)
	{
		global $scripturl, $txt;

		$name = $name === '' ? $txt['guest_title'] : $name;

		return !empty($id) ? '<a href="' . $scripturl . '?action=profile;u=' . (int) $id . '">' . $name . '</a>' : $name;
	}

	/* --------------------------------------------------------------------
	 * Hooks
	 * ------------------------------------------------------------------ */

	public static function actions(&$actions)
	{
		$actions['solvedpro'] = array('SolvedPro.php', 'SolvedPro::action');
	}

	public static function loadTheme()
	{
		if (isset($_REQUEST['action']) && in_array($_REQUEST['action'], array('profile', 'admin', 'helpadmin'), true))
			loadLanguage('SolvedPro');
	}

	public static function credits()
	{
		global $context, $txt;

		loadLanguage('SolvedPro');
		$context['credits_modifications'][] = sprintf($txt['solvedpro_credits'], self::VERSION);
	}

	public static function loadPermissions(&$permissionGroups, &$permissionList, $leftPermissionGroups = array(), $hiddenPermissions = array(), $relabelPermissions = array())
	{
		loadLanguage('SolvedPro');

		if (isset($permissionGroups['board']) && !in_array('solvedpro', $permissionGroups['board'], true))
			$permissionGroups['board'][] = 'solvedpro';

		if (isset($permissionGroups['membergroup']) && !in_array('solvedpro', $permissionGroups['membergroup'], true))
			$permissionGroups['membergroup'][] = 'solvedpro';

		$permissionList['board']['solvedpro_mark'] = array(true, 'solvedpro');
		$permissionList['membergroup']['solvedpro_view_lists'] = array(false, 'solvedpro');
	}

	public static function illegalGuestPermissions()
	{
		global $context;

		$context['non_guest_permissions'][] = 'solvedpro_mark';
	}

	public static function menuButtons(&$buttons)
	{
		global $txt, $scripturl, $modSettings, $user_info;

		if (empty($modSettings['solvedpro_menu_button']) || !self::canViewLists() || !self::enabledBoards())
			return;

		loadLanguage('SolvedPro');

		$new = array(
			'solvedpro' => array(
				'title' => $txt['solvedpro_menu'],
				'href' => $scripturl . '?action=solvedpro;sa=unsolved',
				'icon' => 'valid',
				'show' => true,
				'sub_buttons' => array(
					'unsolved' => array(
						'title' => $txt['solvedpro_unsolved_topics'],
						'href' => $scripturl . '?action=solvedpro;sa=unsolved',
						'show' => true,
					),
					'top' => array(
						'title' => $txt['solvedpro_top_solvers'],
						'href' => $scripturl . '?action=solvedpro;sa=top',
						'show' => true,
					),
				),
			),
		);

		// Place it after "search" when that exists, otherwise at the end.
		$pos = array_search('search', array_keys($buttons), true);
		if ($pos === false)
			$buttons += $new;
		else
			$buttons = array_slice($buttons, 0, $pos + 1, true) + $new + array_slice($buttons, $pos + 1, null, true);
	}

	/* ---------- Display (topic view) ---------- */

	private static function ensureDisplayState()
	{
		global $context, $topic, $board;

		if (isset($context['solvedpro']))
			return !empty($context['solvedpro']['enabled']);

		$context['solvedpro'] = array('enabled' => false);

		if (empty($topic) || empty($board) || empty($context['topicinfo']) || !self::boardEnabled($board))
			return false;

		loadLanguage('SolvedPro');
		self::loadAssets($board);

		$row = array(
			'id_topic' => (int) $topic,
			'id_board' => (int) $board,
			'id_member_started' => (int) $context['topicinfo']['id_member_started'],
		);
		$state = self::isSolved($topic);

		$context['solvedpro'] = array(
			'enabled' => true,
			'solved' => !empty($state),
			'state' => $state ? $state : null,
			'level' => self::canMark($row),
			'can_unsolve' => $state ? self::canUnsolve($row) : false,
			'board' => self::boardSettings($board),
			'first_msg' => (int) $context['topicinfo']['id_first_msg'],
			'solution' => null,
			'solved_by' => '',
			'solved_time' => '',
		);

		return true;
	}

	public static function displayMessageList($messages = array(), $posters = array())
	{
		global $context, $smcFunc, $modSettings, $scripturl, $topic;

		if (!self::ensureDisplayState() || !$context['solvedpro']['solved'])
			return;

		$sp = &$context['solvedpro'];
		$state = $sp['state'];

		$sp['solved_time'] = timeformat($state['solved_time']);

		// One query for who marked it and the solution post.
		$msg = array();
		if (!empty($state['id_member_solved']) || !empty($state['id_msg']))
		{
			$request = $smcFunc['db_query']('', '
				SELECT ms.real_name AS solver_name, m.id_msg, m.body, m.smileys_enabled, m.poster_time, m.id_member,
					COALESCE(mem.real_name, m.poster_name) AS poster_name
				FROM (SELECT 1 AS one) AS x
					LEFT JOIN {db_prefix}members AS ms ON (ms.id_member = {int:solver})
					LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = {int:msg} AND m.id_topic = {int:topic} AND m.approved = {int:approved})
					LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)',
				array('solver' => (int) $state['id_member_solved'], 'msg' => (int) $state['id_msg'], 'topic' => (int) $topic, 'approved' => 1)
			);
			$msg = (array) $smcFunc['db_fetch_assoc']($request);
			$smcFunc['db_free_result']($request);

			if (!empty($msg['solver_name']))
				$sp['solved_by'] = self::memberLink($state['id_member_solved'], $msg['solver_name']);
		}

		if (!empty($state['id_msg']))
		{
			if (!empty($msg['id_msg']))
			{
				censorText($msg['body']);
				$html = parse_bbc($msg['body'], $msg['smileys_enabled'], 'solvedpro' . $msg['id_msg']);
				$len = isset($modSettings['solvedpro_excerpt_length']) ? (int) $modSettings['solvedpro_excerpt_length'] : 300;

				if ($len > 0)
				{
					$plain = preg_replace('~\s+~u', ' ', strip_tags(preg_replace('~<br\s*/?>~i', ' ', $html)));
					$excerpt = shorten_subject(trim($plain), $len);
				}
				else
					$excerpt = $html;

				$sp['solution'] = array(
					'id' => (int) $msg['id_msg'],
					'href' => $scripturl . '?topic=' . (int) $topic . '.msg' . $msg['id_msg'] . '#msg' . $msg['id_msg'],
					'poster_link' => self::memberLink($msg['id_member'], $msg['poster_name']),
					'time' => timeformat($msg['poster_time']),
					'excerpt' => $excerpt,
					'full' => $len <= 0,
				);
			}
		}

		if (!empty($modSettings['solvedpro_show_banner']))
		{
			loadTemplate('SolvedPro');
			$context['template_layers'][] = 'solvedpro_banner';
		}
	}

	public static function displayButtons(&$buttons)
	{
		global $context, $scripturl, $topic;

		if (!self::ensureDisplayState())
			return;

		$sp = $context['solvedpro'];
		$session = ';' . $context['session_var'] . '=' . $context['session_id'];

		if ($sp['solved'] && $sp['can_unsolve'])
			$buttons['solvedpro'] = array(
				'text' => 'solvedpro_mark_unsolved',
				'url' => $scripturl . '?action=solvedpro;sa=unsolve;topic=' . (int) $topic . $session,
				'class' => 'solvedpro_btn_unsolve',
			);
		elseif (!$sp['solved'] && $sp['level'] && empty($sp['board']['require_post']))
			$buttons['solvedpro'] = array(
				'text' => 'solvedpro_mark_solved',
				'url' => $scripturl . '?action=solvedpro;sa=solve;topic=' . (int) $topic . $session,
				'class' => 'solvedpro_btn_solve',
			);
	}

	public static function prepareDisplayContext(&$output, &$message, $counter = 0)
	{
		global $context, $scripturl, $txt, $modSettings, $topic, $user_info;

		// Solution count in the poster area works on every board while the mod is on.
		if (self::enabled() && !empty($modSettings['solvedpro_poster_count']) && !empty($output['member']['solvedpro_solutions']))
		{
			loadLanguage('SolvedPro');
			if (!isset($output['custom_fields']['standard']) || !is_array($output['custom_fields']['standard']))
				$output['custom_fields']['standard'] = array();

			$output['custom_fields']['standard'][] = array(
				'title' => $txt['solvedpro_solutions'],
				'value' => comma_format($output['member']['solvedpro_solutions']),
				'col_name' => 'solvedpro_solutions',
				'placement' => 0,
			);
		}

		if (!self::ensureDisplayState())
			return;

		$sp = $context['solvedpro'];
		$id_msg = (int) $output['id'];
		$is_solution = $sp['solved'] && !empty($sp['state']['id_msg']) && $sp['state']['id_msg'] === $id_msg;
		$session = ';' . $context['session_var'] . '=' . $context['session_id'];

		if ($is_solution)
		{
			$output['css_class'] = (isset($output['css_class']) ? $output['css_class'] : 'windowbg') . ' solvedpro_post';
			$output['body'] = '<div class="solvedpro_badge"><span class="solvedpro_check">&#10003;</span> ' . $txt['solvedpro_solution_badge'] . '</div>' . $output['body'];

			if ($sp['can_unsolve'])
				$output['quickbuttons']['solvedpro'] = array(
					'label' => $txt['solvedpro_unmark_solution'],
					'href' => $scripturl . '?action=solvedpro;sa=unsolve;topic=' . (int) $topic . (empty($sp['board']['require_post']) ? ';clear=1' : '') . $session,
					'icon' => 'remove_button',
					'show' => true,
				);

			return;
		}

		if (empty($sp['level']) || empty($output['approved']))
			return;

		if ($id_msg === $sp['first_msg'] && empty($modSettings['solvedpro_allow_first_post']))
			return;

		$author = isset($output['member']['id']) ? (int) $output['member']['id'] : 0;
		if ($sp['level'] === 'own' && $author === (int) $user_info['id'] && empty($modSettings['solvedpro_allow_own_post']))
			return;

		// Once solved by the starter, only "any" markers may switch the solution, unless unsolve is allowed.
		if ($sp['solved'] && !$sp['can_unsolve'])
			return;

		$output['quickbuttons']['solvedpro'] = array(
			'label' => $sp['solved'] ? $txt['solvedpro_change_solution'] : $txt['solvedpro_mark_solution'],
			'href' => $scripturl . '?action=solvedpro;sa=solve;topic=' . (int) $topic . ';solution=' . $id_msg . $session,
			'icon' => 'valid',
			'show' => true,
		);
	}

	/* ---------- Message index ---------- */

	public static function messageIndexButtons(&$buttons)
	{
		global $context, $board, $scripturl, $modSettings, $txt, $smcFunc;

		if (empty($board) || !self::boardEnabled($board))
			return;

		loadLanguage('SolvedPro');
		self::loadAssets($board);

		if (self::canViewLists())
			$buttons['solvedpro_unsolved'] = array(
				'text' => 'solvedpro_unsolved_topics',
				'url' => $scripturl . '?action=solvedpro;sa=unsolved;b=' . (int) $board,
			);

		if (empty($context['topics']) || !is_array($context['topics']))
			return;

		$solved = self::getSolved(array_keys($context['topics']));
		if (empty($solved))
			return;

		$style = !empty($modSettings['solvedpro_index_style']) ? $modSettings['solvedpro_index_style'] : 'both';
		$prefix = isset($modSettings['solvedpro_prefix']) ? trim($modSettings['solvedpro_prefix']) : '';

		$badge = '';
		if ($style === 'icon' || $style === 'both')
			$badge .= '<span class="solvedpro_icon" title="' . $txt['solvedpro_solved'] . '">&#10003;</span> ';
		if (($style === 'prefix' || $style === 'both') && $prefix !== '')
			$badge .= '<span class="solvedpro_prefix">' . $smcFunc['htmlspecialchars']($prefix) . '</span> ';

		foreach ($solved as $id_topic => $s)
		{
			if (!isset($context['topics'][$id_topic]))
				continue;

			$t = &$context['topics'][$id_topic];
			$t['solvedpro'] = $s;

			if ($badge !== '' && isset($t['first_post']['link']))
				$t['first_post']['link'] = $badge . $t['first_post']['link'];

			if (!empty($modSettings['solvedpro_index_highlight']))
				$t['css_class'] = (isset($t['css_class']) ? $t['css_class'] : 'windowbg') . ' solvedpro_topic';

			unset($t);
		}
	}

	/* ---------- Members ---------- */

	public static function loadMemberData(&$select_columns, &$select_tables, $set = 'normal')
	{
		if ($set !== 'minimal')
			$select_columns .= ', mem.solvedpro_solutions';
	}

	public static function memberContext(&$data, $user = 0, $display_custom_fields = false)
	{
		global $user_profile;

		$data['solvedpro_solutions'] = isset($user_profile[$user]['solvedpro_solutions']) ? (int) $user_profile[$user]['solvedpro_solutions'] : 0;
	}

	public static function profileAreas(&$profile_areas)
	{
		global $txt;

		if (!self::enabled())
			return;

		loadLanguage('SolvedPro');

		$profile_areas['info']['areas']['solvedpro'] = array(
			'label' => $txt['solvedpro_profile_solutions'],
			'function' => 'SolvedPro::profile',
			'icon' => 'valid',
			'permission' => array(
				'own' => 'is_not_guest',
				'any' => 'profile_view',
			),
		);
	}

	public static function profile($memID)
	{
		global $context, $txt, $scripturl, $sourcedir, $user_profile;

		loadLanguage('SolvedPro');
		require_once($sourcedir . '/Subs-List.php');

		$name = isset($user_profile[$memID]['real_name']) ? $user_profile[$memID]['real_name'] : '';

		$listOptions = array(
			'id' => 'solvedpro_profile',
			'title' => sprintf($txt['solvedpro_profile_title'], $name),
			'items_per_page' => 20,
			'no_items_label' => $txt['solvedpro_profile_none'],
			'base_href' => $scripturl . '?action=profile;area=solvedpro;u=' . (int) $memID,
			'default_sort_col' => 'solved',
			'get_items' => array(
				'function' => array(__CLASS__, 'listProfileItems'),
				'params' => array((int) $memID),
			),
			'get_count' => array(
				'function' => array(__CLASS__, 'listProfileCount'),
				'params' => array((int) $memID),
			),
			'columns' => array(
				'subject' => array(
					'header' => array('value' => $txt['solvedpro_col_topic']),
					'data' => array(
						'function' => function ($row) use ($scripturl)
						{
							return '<a href="' . $scripturl . '?topic=' . $row['id_topic'] . '.msg' . $row['id_msg'] . '#msg' . $row['id_msg'] . '">' . $row['subject'] . '</a>';
						},
					),
					'sort' => array('default' => 'mf.subject', 'reverse' => 'mf.subject DESC'),
				),
				'board' => array(
					'header' => array('value' => $txt['solvedpro_col_board']),
					'data' => array(
						'function' => function ($row) use ($scripturl)
						{
							return '<a href="' . $scripturl . '?board=' . $row['id_board'] . '.0">' . $row['board_name'] . '</a>';
						},
					),
					'sort' => array('default' => 'b.name', 'reverse' => 'b.name DESC'),
				),
				'solved' => array(
					'header' => array('value' => $txt['solvedpro_col_solved']),
					'data' => array(
						'function' => function ($row)
						{
							return timeformat($row['solved_time']);
						},
					),
					'sort' => array('default' => 'sp.solved_time DESC', 'reverse' => 'sp.solved_time'),
				),
			),
		);

		createList($listOptions);

		$context['sub_template'] = 'show_list';
		$context['default_list'] = 'solvedpro_profile';
		$context['page_title'] = $txt['solvedpro_profile_solutions'];
	}

	public static function listProfileItems($start, $per_page, $sort, $memID)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT sp.id_topic, sp.id_msg, sp.solved_time, t.id_board, b.name AS board_name, mf.subject
			FROM {db_prefix}solvedpro_topics AS sp
				INNER JOIN {db_prefix}topics AS t ON (t.id_topic = sp.id_topic)
				INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
				INNER JOIN {db_prefix}messages AS mf ON (mf.id_msg = t.id_first_msg)
			WHERE sp.id_member_solution = {int:member}
				AND {query_see_board}
			ORDER BY {raw:sort}
			LIMIT {int:start}, {int:limit}',
			array('member' => $memID, 'sort' => $sort, 'start' => $start, 'limit' => $per_page)
		);
		$rows = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			censorText($row['subject']);
			$rows[] = $row;
		}
		$smcFunc['db_free_result']($request);

		return $rows;
	}

	public static function listProfileCount($memID)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*)
			FROM {db_prefix}solvedpro_topics AS sp
				INNER JOIN {db_prefix}topics AS t ON (t.id_topic = sp.id_topic)
				INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
			WHERE sp.id_member_solution = {int:member}
				AND {query_see_board}',
			array('member' => $memID)
		);
		list ($count) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		return (int) $count;
	}

	/* ---------- Alerts ---------- */

	public static function alertTypes(&$alert_types, &$group_options)
	{
		loadLanguage('SolvedPro');

		$alert_types['msg']['solvedpro'] = array('alert' => 'yes', 'email' => 'never');
	}

	public static function fetchAlerts(&$alerts, &$formats)
	{
		loadLanguage('SolvedPro');
	}

	/* ---------- Board edit page (board-specific settings) ---------- */

	public static function editBoard()
	{
		global $context, $txt, $modSettings;

		if (!self::enabled())
			return;

		loadLanguage('SolvedPro');

		$id = !empty($context['board']['id']) ? (int) $context['board']['id'] : 0;
		$boards = self::boards();
		if ($id && isset($boards[$id]))
			$s = $boards[$id];
		else
		{
			$s = self::boardDefaults();
			$s['enabled'] = !empty($modSettings['solvedpro_default_new_boards']) ? 1 : 0;
		}

		$fields = self::boardFields('solvedpro', $s, $id);
		$first = true;
		foreach ($fields as $key => $html)
		{
			$context['custom_board_settings'][] = array(
				'dt' => ($first ? '<input type="hidden" name="solvedpro_present" value="1"><strong>' . $txt['solvedpro_title'] . ':</strong> ' : '')
					. '<label for="solvedpro_' . $key . '">' . $txt['solvedpro_board_' . $key] . '</label>'
					. (isset($txt['solvedpro_board_' . $key . '_desc']) ? '<br><span class="smalltext">' . $txt['solvedpro_board_' . $key . '_desc'] . '</span>' : ''),
				'dd' => $html,
			);
			$first = false;
		}
	}

	public static function modifyBoard($id_board = 0, $boardOptions = array())
	{
		if (empty($id_board) || empty($_POST['solvedpro_present']) || !allowedTo('manage_boards'))
			return;

		$input = isset($_POST['solvedpro']) && is_array($_POST['solvedpro']) ? $_POST['solvedpro'] : array();
		self::saveBoardSettings($id_board, $input);

		// modifyBoard() can run more than once in a request; save only once.
		unset($_POST['solvedpro_present']);
	}

	/**
	 * Field HTML for one board's settings.
	 *
	 * @param string $name Input name prefix, e.g. "solvedpro" or "solvedpro_b[12]".
	 */
	public static function boardFields($name, array $s, $id_board = 0, $boardList = null)
	{
		global $txt;

		if ($boardList === null)
			$boardList = self::boardList();

		$idBase = str_replace(array('[', ']'), array('_', ''), $name);
		$out = array();

		foreach (array('enabled', 'starter_can', 'require_post', 'starter_unsolve', 'auto_lock') as $k)
			$out[$k] = '<input type="checkbox" id="' . $idBase . '_' . $k . '" name="' . $name . '[' . $k . ']" value="1" data-solvedpro-col="' . $k . '"' . (!empty($s[$k]) ? ' checked' : '') . '>';

		$select = '<select id="' . $idBase . '_move_to" name="' . $name . '[move_to]"><option value="0">' . $txt['solvedpro_dont_move'] . '</option>';
		foreach ($boardList as $bid => $b)
			if ($bid != $id_board)
				$select .= '<option value="' . $bid . '"' . ((int) $s['move_to'] === (int) $bid ? ' selected' : '') . '>' . str_repeat('&nbsp;&nbsp;', $b['level']) . $b['name'] . '</option>';
		$out['move_to'] = $select . '</select>';

		$out['reminder_days'] = '<input type="number" id="' . $idBase . '_reminder_days" name="' . $name . '[reminder_days]" min="0" max="365" value="' . (int) $s['reminder_days'] . '" style="width: 5em;">';

		$out['color'] = '<input type="text" id="' . $idBase . '_color" name="' . $name . '[color]" maxlength="7" size="8" pattern="#[0-9a-fA-F]{6}" placeholder="' . $txt['solvedpro_color_inherit'] . '" value="' . htmlspecialchars($s['color']) . '">';

		return $out;
	}

	public static function boardList()
	{
		global $smcFunc;
		static $list = null;

		if ($list !== null)
			return $list;

		$list = array();
		$request = $smcFunc['db_query']('', '
			SELECT b.id_board, b.name, b.child_level, c.name AS cat_name, c.id_cat
			FROM {db_prefix}boards AS b
				INNER JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
			ORDER BY c.cat_order, b.board_order',
			array()
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$list[(int) $row['id_board']] = array(
				'name' => $row['name'],
				'level' => (int) $row['child_level'],
				'cat' => $row['cat_name'],
				'id_cat' => (int) $row['id_cat'],
			);
		$smcFunc['db_free_result']($request);

		return $list;
	}

	/* ---------- Cleanup ---------- */

	public static function removeTopics($topics = array())
	{
		global $smcFunc;

		$topics = array_filter(array_map('intval', (array) $topics));
		if (empty($topics))
			return;

		$request = $smcFunc['db_query']('', '
			SELECT id_member_solution
			FROM {db_prefix}solvedpro_topics
			WHERE id_topic IN ({array_int:topics})
				AND id_member_solution > {int:zero}',
			array('topics' => $topics, 'zero' => 0)
		);
		$authors = array();
		while ($row = $smcFunc['db_fetch_row']($request))
			$authors[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		foreach ($authors as $a)
			self::adjustCount($a, -1);

		foreach (array('solvedpro_topics', 'solvedpro_reminders') as $table)
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}' . $table . '
				WHERE id_topic IN ({array_int:topics})',
				array('topics' => $topics)
			);
	}

	/**
	 * integrate_remove_message: a deleted (or recycled) solution post no longer counts.
	 * The topic stays solved, as when an admin cleans up orphaned data.
	 */
	public static function removeMessage($id_msg = 0, $row = array(), $recycle = false)
	{
		global $smcFunc;

		$id_msg = (int) $id_msg;
		if ($id_msg <= 0)
			return;

		$request = $smcFunc['db_query']('', '
			SELECT id_topic, id_member_solution
			FROM {db_prefix}solvedpro_topics
			WHERE id_msg = {int:msg}',
			array('msg' => $id_msg)
		);
		$hits = array();
		while ($r = $smcFunc['db_fetch_row']($request))
			$hits[(int) $r[0]] = (int) $r[1];
		$smcFunc['db_free_result']($request);

		if (empty($hits))
			return;

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}solvedpro_topics
			SET id_msg = {int:zero}, id_member_solution = {int:zero}
			WHERE id_msg = {int:msg}',
			array('zero' => 0, 'msg' => $id_msg)
		);

		foreach ($hits as $id_topic => $author)
		{
			if ($author > 0)
				self::adjustCount($author, -1);
			unset(self::$topicState[$id_topic]);
		}
	}

	/* ---------- Scheduled task ---------- */

	public static function scheduledReminders()
	{
		global $smcFunc, $modSettings;

		if (!self::enabled() || empty($modSettings['solvedpro_alerts']))
			return true;

		$targets = array();
		foreach (self::boards() as $id => $s)
			if (!empty($s['enabled']) && !empty($s['reminder_days']))
				$targets[$id] = (int) $s['reminder_days'];

		foreach ($targets as $id_board => $days)
		{
			$cut = time() - $days * 86400;

			// Only topics that crossed the threshold in the last week, so enabling this doesn't flood old topics.
			$request = $smcFunc['db_query']('', '
				SELECT t.id_topic, t.id_board, t.id_first_msg, t.id_member_started, m.subject
				FROM {db_prefix}topics AS t
					INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
					LEFT JOIN {db_prefix}solvedpro_topics AS sp ON (sp.id_topic = t.id_topic)
					LEFT JOIN {db_prefix}solvedpro_reminders AS r ON (r.id_topic = t.id_topic)
				WHERE t.id_board = {int:board}
					AND t.approved = {int:approved}
					AND t.num_replies > {int:zero}
					AND t.id_member_started > {int:zero}
					AND sp.id_topic IS NULL
					AND r.id_topic IS NULL
					AND m.poster_time < {int:cut}
					AND m.poster_time >= {int:floor}
				LIMIT {int:limit}',
				array(
					'board' => $id_board, 'approved' => 1, 'zero' => 0,
					'cut' => $cut, 'floor' => $cut - 7 * 86400, 'limit' => 100,
				)
			);
			$sent = array();
			while ($row = $smcFunc['db_fetch_assoc']($request))
			{
				self::sendAlert((int) $row['id_member_started'], 'solvedpro_remind', (int) $row['id_first_msg'], $row, 0);
				$sent[] = array((int) $row['id_topic'], time());
			}
			$smcFunc['db_free_result']($request);

			if (!empty($sent))
				$smcFunc['db_insert']('ignore',
					'{db_prefix}solvedpro_reminders',
					array('id_topic' => 'int', 'sent_time' => 'int'),
					$sent,
					array('id_topic')
				);
		}

		return true;
	}

	/* --------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	public static function adminAreas(&$admin_areas)
	{
		global $txt;

		loadLanguage('SolvedPro');

		$admin_areas['config']['areas']['solvedpro'] = array(
			'label' => $txt['solvedpro_title'],
			'function' => 'SolvedPro::admin',
			'icon' => 'modifications',
			'permission' => array('admin_forum'),
			'subsections' => array(
				'general' => array($txt['solvedpro_tab_general']),
				'boards' => array($txt['solvedpro_tab_boards']),
				'log' => array($txt['solvedpro_tab_log']),
				'maintenance' => array($txt['solvedpro_tab_maintenance']),
			),
		);
	}

	public static function admin()
	{
		global $context, $txt;

		isAllowedTo('admin_forum');
		loadLanguage('SolvedPro');
		loadTemplate('SolvedPro');
		self::loadAssets();

		$subActions = array(
			'general' => 'adminGeneral',
			'boards' => 'adminBoards',
			'log' => 'adminLog',
			'maintenance' => 'adminMaintenance',
		);
		$sa = isset($_REQUEST['sa'], $subActions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'general';

		$context['page_title'] = $txt['solvedpro_title'];
		$context['sub_action'] = $sa;
		$context[$context['admin_menu_name']]['tab_data'] = array(
			'title' => $txt['solvedpro_title'],
			'description' => $txt['solvedpro_admin_desc'],
			'tabs' => array(
				'general' => array(),
				'boards' => array('description' => $txt['solvedpro_boards_desc']),
				'log' => array('description' => $txt['solvedpro_log_desc']),
				'maintenance' => array('description' => $txt['solvedpro_maint_desc']),
			),
		);

		call_user_func(array(__CLASS__, $subActions[$sa]));
	}

	private static function adminGeneral()
	{
		global $context, $txt, $scripturl, $sourcedir;

		require_once($sourcedir . '/ManageServer.php');

		$config_vars = array(
			array('check', 'solvedpro_enabled'),
			'',
			array('check', 'solvedpro_default_new_boards'),
			array('check', 'solvedpro_allow_first_post'),
			array('check', 'solvedpro_allow_own_post'),
			'',
			array('select', 'solvedpro_index_style', array(
				'both' => $txt['solvedpro_style_both'],
				'icon' => $txt['solvedpro_style_icon'],
				'prefix' => $txt['solvedpro_style_prefix'],
				'none' => $txt['solvedpro_style_none'],
			)),
			array('text', 'solvedpro_prefix', 'size' => 20),
			array('text', 'solvedpro_color', 'size' => 8, 'subtext' => $txt['solvedpro_color_sub']),
			array('check', 'solvedpro_index_highlight'),
			'',
			array('check', 'solvedpro_show_banner'),
			array('int', 'solvedpro_excerpt_length', 'subtext' => $txt['solvedpro_excerpt_sub']),
			array('check', 'solvedpro_poster_count'),
			array('check', 'solvedpro_menu_button'),
			'',
			array('check', 'solvedpro_alerts', 'subtext' => $txt['solvedpro_alerts_sub']),
		);

		if (isset($_GET['save']))
		{
			checkSession();

			if (isset($_POST['solvedpro_color']) && !preg_match('~^#[0-9a-fA-F]{6}$~', trim($_POST['solvedpro_color'])))
				$_POST['solvedpro_color'] = self::DEFAULT_COLOR;
			if (isset($_POST['solvedpro_excerpt_length']))
				$_POST['solvedpro_excerpt_length'] = max(0, min(5000, (int) $_POST['solvedpro_excerpt_length']));

			saveDBSettings($config_vars);
			$_SESSION['adm-save'] = true;
			redirectexit('action=admin;area=solvedpro;sa=general');
		}

		$context['post_url'] = $scripturl . '?action=admin;area=solvedpro;sa=general;save';
		$context['settings_title'] = $txt['solvedpro_tab_general'];
		$context['sub_template'] = 'show_settings';

		prepareDBSettingContext($config_vars);
	}

	private static function adminBoards()
	{
		global $context, $txt, $scripturl, $modSettings;

		$boardList = self::boardList();

		if (isset($_GET['save']))
		{
			checkSession();
			validateToken('admin-solvedpro');

			$input = isset($_POST['solvedpro_b']) && is_array($_POST['solvedpro_b']) ? $_POST['solvedpro_b'] : array();
			$all = array();
			foreach ($boardList as $id => $b)
				$all[$id] = isset($input[$id]) ? $input[$id] : array();
			self::saveManyBoardSettings($all);

			$_SESSION['adm-save'] = true;
			redirectexit('action=admin;area=solvedpro;sa=boards');
		}

		$stored = self::boards();
		$context['solvedpro_admin_boards'] = array();
		foreach ($boardList as $id => $b)
		{
			$s = isset($stored[$id]) ? $stored[$id] : self::boardDefaults();
			$context['solvedpro_admin_boards'][$id] = array(
				'name' => $b['name'],
				'level' => $b['level'],
				'cat' => $b['cat'],
				'id_cat' => $b['id_cat'],
				'fields' => self::boardFields('solvedpro_b[' . $id . ']', $s, $id, $boardList),
			);
		}

		$context['solvedpro_saved'] = !empty($_SESSION['adm-save']);
		unset($_SESSION['adm-save']);

		createToken('admin-solvedpro');
		$context['post_url'] = $scripturl . '?action=admin;area=solvedpro;sa=boards;save';
		$context['sub_template'] = 'solvedpro_admin_boards';
	}

	private static function adminLog()
	{
		global $context, $txt, $scripturl, $sourcedir;

		require_once($sourcedir . '/Subs-List.php');

		$listOptions = array(
			'id' => 'solvedpro_log',
			'title' => $txt['solvedpro_tab_log'],
			'items_per_page' => 30,
			'no_items_label' => $txt['solvedpro_log_empty'],
			'base_href' => $scripturl . '?action=admin;area=solvedpro;sa=log',
			'default_sort_col' => 'time',
			'get_items' => array('function' => array(__CLASS__, 'listLogItems')),
			'get_count' => array('function' => array(__CLASS__, 'listLogCount')),
			'columns' => array(
				'time' => array(
					'header' => array('value' => $txt['solvedpro_col_time']),
					'data' => array('function' => function ($row) { return timeformat($row['log_time']); }),
					'sort' => array('default' => 'l.id_log DESC', 'reverse' => 'l.id_log'),
				),
				'member' => array(
					'header' => array('value' => $txt['solvedpro_col_member']),
					'data' => array('function' => function ($row) { return SolvedPro::linkMember($row['id_member'], $row['real_name']); }),
					'sort' => array('default' => 'mem.real_name', 'reverse' => 'mem.real_name DESC'),
				),
				'action' => array(
					'header' => array('value' => $txt['solvedpro_col_action']),
					'data' => array('function' => function ($row) use ($txt)
					{
						return isset($txt['solvedpro_log_' . $row['action']]) ? $txt['solvedpro_log_' . $row['action']] : $row['action'];
					}),
				),
				'topic' => array(
					'header' => array('value' => $txt['solvedpro_col_topic']),
					'data' => array('function' => function ($row) use ($scripturl, $txt)
					{
						if (empty($row['subject']))
							return '<em>' . $txt['solvedpro_deleted_topic'] . '</em>';

						$anchor = !empty($row['id_msg']) ? '.msg' . $row['id_msg'] . '#msg' . $row['id_msg'] : '.0';

						return '<a href="' . $scripturl . '?topic=' . $row['id_topic'] . $anchor . '">' . $row['subject'] . '</a>';
					}),
				),
			),
		);

		createList($listOptions);

		$context['sub_template'] = 'show_list';
		$context['default_list'] = 'solvedpro_log';
	}

	public static function linkMember($id, $name)
	{
		return self::memberLink($id, (string) $name);
	}

	public static function listLogItems($start, $per_page, $sort)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT l.id_log, l.id_topic, l.id_msg, l.id_member, l.action, l.log_time,
				COALESCE(mem.real_name, {string:empty}) AS real_name, COALESCE(m.subject, {string:empty}) AS subject
			FROM {db_prefix}solvedpro_log AS l
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = l.id_member)
				LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = l.id_topic)
				LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			ORDER BY {raw:sort}
			LIMIT {int:start}, {int:limit}',
			array('empty' => '', 'sort' => $sort, 'start' => $start, 'limit' => $per_page)
		);
		$rows = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = $row;
		$smcFunc['db_free_result']($request);

		return $rows;
	}

	public static function listLogCount()
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}solvedpro_log', array());
		list ($count) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		return (int) $count;
	}

	private static function adminMaintenance()
	{
		global $context, $txt, $scripturl;

		$context['solvedpro_maint_result'] = '';
		$tasks = array('recount', 'prune', 'import', 'clearlog', 'clearreminders');

		if (isset($_POST['task']) && in_array($_POST['task'], $tasks, true))
		{
			checkSession();
			validateToken('admin-solvedpro-maint');

			switch ($_POST['task'])
			{
				case 'recount':
					$n = self::recountSolutions();
					$context['solvedpro_maint_result'] = sprintf($txt['solvedpro_maint_recount_done'], $n);
					break;
				case 'prune':
					$n = self::pruneOrphans();
					self::recountSolutions();
					$context['solvedpro_maint_result'] = sprintf($txt['solvedpro_maint_prune_done'], $n);
					break;
				case 'import':
					$context['solvedpro_maint_result'] = self::importLegacy();
					break;
				case 'clearlog':
					self::truncate('solvedpro_log');
					$context['solvedpro_maint_result'] = $txt['solvedpro_maint_clearlog_done'];
					break;
				case 'clearreminders':
					self::truncate('solvedpro_reminders');
					$context['solvedpro_maint_result'] = $txt['solvedpro_maint_clearreminders_done'];
					break;
			}
		}

		$context['solvedpro_maint_tasks'] = $tasks;
		createToken('admin-solvedpro-maint');
		$context['post_url'] = $scripturl . '?action=admin;area=solvedpro;sa=maintenance';
		$context['sub_template'] = 'solvedpro_admin_maintenance';
	}

	private static function truncate($table)
	{
		global $smcFunc;

		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $table, array());
	}

	public static function recountSolutions()
	{
		global $smcFunc;

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}members
			SET solvedpro_solutions = {int:zero}
			WHERE solvedpro_solutions <> {int:zero}',
			array('zero' => 0)
		);

		$request = $smcFunc['db_query']('', '
			SELECT id_member_solution, COUNT(*) AS total
			FROM {db_prefix}solvedpro_topics
			WHERE id_member_solution > {int:zero}
			GROUP BY id_member_solution',
			array('zero' => 0)
		);
		$n = 0;
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}members
				SET solvedpro_solutions = {int:total}
				WHERE id_member = {int:member}',
				array('total' => (int) $row['total'], 'member' => (int) $row['id_member_solution'])
			);
			self::clearMemberCache((int) $row['id_member_solution']);
			$n++;
		}
		$smcFunc['db_free_result']($request);

		return $n;
	}

	public static function pruneOrphans()
	{
		global $smcFunc;

		$removed = 0;

		// Solved rows whose topic is gone.
		$request = $smcFunc['db_query']('', '
			SELECT sp.id_topic
			FROM {db_prefix}solvedpro_topics AS sp
				LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = sp.id_topic)
			WHERE t.id_topic IS NULL',
			array()
		);
		$gone = array();
		while ($row = $smcFunc['db_fetch_row']($request))
			$gone[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		if (!empty($gone))
		{
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}solvedpro_topics
				WHERE id_topic IN ({array_int:topics})',
				array('topics' => $gone)
			);
			$removed += count($gone);
		}

		// Solution posts that were deleted or moved out of their topic: keep the topic solved, drop the post link.
		$request = $smcFunc['db_query']('', '
			SELECT sp.id_topic
			FROM {db_prefix}solvedpro_topics AS sp
				LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = sp.id_msg AND m.id_topic = sp.id_topic)
			WHERE sp.id_msg > {int:zero}
				AND m.id_msg IS NULL',
			array('zero' => 0)
		);
		$lost = array();
		while ($row = $smcFunc['db_fetch_row']($request))
			$lost[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		if (!empty($lost))
		{
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}solvedpro_topics
				SET id_msg = {int:zero}, id_member_solution = {int:zero}
				WHERE id_topic IN ({array_int:topics})',
				array('zero' => 0, 'topics' => $lost)
			);
			$removed += count($lost);
		}

		// Board settings for boards that no longer exist.
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}solvedpro_boards
			WHERE id_board NOT IN (SELECT id_board FROM {db_prefix}boards)',
			array()
		);
		self::clearBoardCache();

		return $removed;
	}

	/**
	 * Best-effort import from other "solved" mods by detecting common columns on the topics table.
	 */
	public static function importLegacy()
	{
		global $smcFunc, $txt;

		db_extend('packages');
		$columns = $smcFunc['db_list_columns']('{db_prefix}topics', false);
		$columns = array_map('strtolower', (array) $columns);

		$flagCol = null;
		foreach (array('is_solved', 'solved', 'topic_solved') as $c)
			if (in_array($c, $columns, true))
			{
				$flagCol = $c;
				break;
			}

		$msgCol = null;
		foreach (array('id_msg_solved', 'id_solution', 'id_best_answer', 'best_answer', 'id_msg_best_answer') as $c)
			if (in_array($c, $columns, true))
			{
				$msgCol = $c;
				break;
			}

		if ($flagCol === null && $msgCol === null)
			return $txt['solvedpro_maint_import_none'];

		$conditions = array();
		if ($flagCol !== null)
			$conditions[] = 't.' . $flagCol . ' <> 0';
		if ($msgCol !== null)
			$conditions[] = 't.' . $msgCol . ' > 0';

		$request = $smcFunc['db_query']('', '
			SELECT t.id_topic, t.id_board, ' . ($msgCol !== null ? 'COALESCE(m.id_msg, 0) AS id_msg, COALESCE(m.id_member, 0) AS id_member' : '0 AS id_msg, 0 AS id_member') . '
			FROM {db_prefix}topics AS t' . ($msgCol !== null ? '
				LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = t.' . $msgCol . ' AND m.id_topic = t.id_topic)' : '') . '
				LEFT JOIN {db_prefix}solvedpro_topics AS sp ON (sp.id_topic = t.id_topic)
			WHERE sp.id_topic IS NULL
				AND (' . implode(' OR ', $conditions) . ')',
			array()
		);
		$rows = array();
		$boards = array();
		$now = time();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$rows[] = array((int) $row['id_topic'], (int) $row['id_msg'], (int) $row['id_member'], 0, $now, 0, 0);
			$boards[(int) $row['id_board']] = true;
		}
		$smcFunc['db_free_result']($request);

		foreach (array_chunk($rows, 200) as $chunk)
			$smcFunc['db_insert']('ignore',
				'{db_prefix}solvedpro_topics',
				array(
					'id_topic' => 'int', 'id_msg' => 'int', 'id_member_solution' => 'int', 'id_member_solved' => 'int',
					'solved_time' => 'int', 'auto_locked' => 'int', 'moved_from' => 'int',
				),
				$chunk,
				array('id_topic')
			);

		// Switch on the boards those topics live in, keeping any existing per-board options.
		$stored = self::boards();
		foreach (array_keys($boards) as $id)
		{
			$s = isset($stored[$id]) ? $stored[$id] : self::boardDefaults();
			$s['enabled'] = 1;
			self::saveBoardSettings($id, $s);
		}

		self::recountSolutions();

		return sprintf($txt['solvedpro_maint_import_done'], count($rows), count($boards), implode(', ', array_filter(array($flagCol, $msgCol))));
	}
}
