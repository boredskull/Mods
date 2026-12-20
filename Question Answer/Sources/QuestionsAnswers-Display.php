<?php

/**
 * Questions & Answers for SMF 2.1: question topics and boards.
 *
 * QA::loadTheme() adds these as hooks on the pages that need them.
 *
 * @package QuestionsAnswers
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.1
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/QuestionsAnswers.php');

class QA_Display extends QA
{
	/** @var string|null start= as requested, before Display() changes it */
	protected static $requested_start = null;

	protected static $sort = 'date';
	protected static $page_order = array();
	protected static $posters = array();
	protected static $scores = array();
	protected static $my_votes = array();
	protected static $reps = null;
	protected static $can_manage = false;
	protected static $buffer = null;
	protected static $buffer_pos = 0;

	/**
	 * integrate_display_topic: get the question, and its accepted answer, along with the topic.
	 */
	public static function displayTopic(&$topic_selects, &$topic_tables, &$topic_parameters)
	{
		self::$requested_start = isset($_REQUEST['start']) ? (string) $_REQUEST['start'] : '0';

		array_push($topic_selects,
			'qa.id_topic AS qa_topic', 'qa.solved AS qa_solved', 'qa.id_answer AS qa_id_answer', 'qa.solved_time AS qa_solved_time',
			'qa.solved_by AS qa_solved_by', 'qa.created AS qa_created', 'qa.locked_by_qa AS qa_locked_by_qa',
			'qa_m.id_member AS qa_author', 'COALESCE(qa_mem.real_name, qa_m.poster_name) AS qa_author_name',
			'qa_m.body AS qa_body', 'qa_m.approved AS qa_approved', 'COALESCE(qa_s.score, 0) AS qa_score'
		);
		array_push($topic_tables,
			'LEFT JOIN {db_prefix}qa_topics AS qa ON (qa.id_topic = t.id_topic)',
			'LEFT JOIN {db_prefix}messages AS qa_m ON (qa_m.id_msg = qa.id_answer AND qa_m.id_topic = t.id_topic)',
			'LEFT JOIN {db_prefix}members AS qa_mem ON (qa_mem.id_member = qa_m.id_member)',
			'LEFT JOIN {db_prefix}qa_scores AS qa_s ON (qa_s.id_msg = qa_m.id_msg)'
		);
	}

	/**
	 * Set things up from what displayTopic() asked for.
	 */
	protected static function prepareTopic()
	{
		global $context, $topic, $board;

		// false means it isn't a question, but reputation is still shown.
		self::$current = self::setting('rep_everywhere', 0) ? false : null;
		loadLanguage('QuestionsAnswers');

		$mode = self::boardMode($board);
		if ($mode === self::MODE_OFF)
			return;

		$info = $context['topicinfo'];
		self::$topic_row = array('id_topic' => (int) $topic, 'id_board' => (int) $board, 'subject' => $info['subject']);
		foreach (array('id_first_msg', 'id_last_msg', 'id_member_started', 'num_replies', 'locked', 'approved') as $key)
			self::$topic_row[$key] = (int) $info[$key];
		self::$can_manage = self::canManage(self::$topic_row);

		$q = null;
		if (!empty($info['qa_topic']))
		{
			$q = array('id_topic' => (int) $topic);
			foreach (array('solved', 'id_answer', 'solved_time', 'solved_by', 'created', 'locked_by_qa') as $key)
				$q[$key] = (int) $info['qa_' . $key];
		}
		// Every topic in these boards is a question, even if it was moved here.
		elseif ($mode === self::MODE_ONLY)
			$q = QA::makeQuestion($topic);

		self::$questions[(int) $topic] = $q;
		if ($q)
			self::$current = $q;

		if ($q)
		{
			// "new" links work on dates, so use date order for those.
			self::$sort = self::sortChoice();
			if (self::$requested_start === 'new' || strpos(self::$requested_start, 'from') === 0)
				self::$sort = 'date';

			loadJavaScriptFile('questionsanswers.js', array('minimize' => false, 'defer' => true, 'seed' => self::VERSION), 'smf_qa');
		}
		elseif (!self::$can_manage)
			return;

		self::loadStyles();
		loadTemplate('QuestionsAnswers-Topic');
		$context['template_layers'][] = 'qa_topic';
	}

	/**
	 * May the current member accept answers / mark solved / convert?
	 */
	public static function canManage(array $topic)
	{
		global $user_info;

		if ($user_info['is_guest'])
			return false;

		$board = (int) $topic['id_board'];

		return allowedTo('qa_accept_any', $board) || allowedTo('moderate_board', $board)
			|| ((int) $topic['id_member_started'] === (int) $user_info['id'] && allowedTo('qa_accept_own', $board));
	}

	public static function sortChoice()
	{
		if (isset($_GET['qa_sort']) && in_array($_GET['qa_sort'], array('votes', 'date'), true))
			$_SESSION['qa_sort'] = $_GET['qa_sort'];

		if (isset($_SESSION['qa_sort']) && in_array($_SESSION['qa_sort'], array('votes', 'date'), true))
			return $_SESSION['qa_sort'];

		return self::setting('default_sort', 'votes') === 'date' ? 'date' : 'votes';
	}

	/**
	 * Message IDs for a question in score order: the question, accepted answer,
	 * then answers by score (oldest first on ties).
	 *
	 * @param int $start Where to start
	 * @param int $limit How many, or 0 for all of them
	 * @return array id_msg => id_member
	 */
	public static function scoreOrder($id_topic, $first_msg, $accepted, $all_unapproved = false, $start = 0, $limit = 0)
	{
		global $smcFunc, $user_info, $modSettings;

		$approval = !empty($modSettings['postmod_active']) && !$all_unapproved;

		$request = $smcFunc['db_query']('', '
			SELECT m.id_msg, m.id_member, COALESCE(s.score, 0) AS score
			FROM {db_prefix}messages AS m
				LEFT JOIN {db_prefix}qa_scores AS s ON (s.id_msg = m.id_msg)
			WHERE m.id_topic = {int:topic}' . ($approval ? '
				AND (m.approved = {int:one}' . ($user_info['is_guest'] ? '' : ' OR m.id_member = {int:me}') . ')' : '') . '
			ORDER BY CASE WHEN m.id_msg = {int:first} THEN 0 WHEN m.id_msg = {int:accepted} THEN 1 ELSE 2 END, score DESC, m.id_msg' . ($limit > 0 ? '
			LIMIT {int:start}, {int:limit}' : ''),
			array('start' => (int) $start, 'limit' => (int) $limit, 'topic' => (int) $id_topic, 'one' => 1, 'me' => (int) $user_info['id'], 'first' => (int) $first_msg, 'accepted' => (int) $accepted)
		);
		$out = array();
		while ($row = $smcFunc['db_fetch_row']($request))
			$out[(int) $row[0]] = (int) $row[1];
		$smcFunc['db_free_result']($request);

		return $out;
	}

	/**
	 * integrate_display_message_list: switch the page's messages to score
	 * order, and load scores and votes for the page.
	 */
	public static function displayMessageList(&$messages, &$posters)
	{
		global $context, $topic, $scripturl, $options;

		self::prepareTopic();
		self::$posters = $posters;
		$q = self::$current;
		if (!$q)
			return;

		if (self::$sort !== 'votes' || empty($messages))
		{
			self::loadPageVotes($messages);
			return;
		}

		$first = self::$topic_row['id_first_msg'];
		$pin = self::setting('pin_accepted', 1) ? $q['id_answer'] : -1;

		// If it's all on one page then SMF has already found every message, and they only need sorting.
		if (count($messages) >= $context['total_visible_posts'])
		{
			$messages = array_map('intval', $messages);
			self::loadPageVotes($messages);

			$rank = array();
			foreach ($messages as $id)
				$rank[$id] = array($id === $first ? 0 : ($id === $pin ? 1 : 2), isset(self::$scores[$id]) ? -self::$scores[$id]['score'] : 0, $id);
			usort($messages, function ($a, $b) use ($rank)
			{
				return $rank[$a] <=> $rank[$b];
			});
		}
		else
		{
			$all_unapproved = allowedTo('approve_posts');
			$per_page = isset($context['messages_per_page']) ? (int) $context['messages_per_page'] : count($messages);
			$start = isset($_REQUEST['start']) && is_numeric($_REQUEST['start']) ? (int) $_REQUEST['start'] : (isset($context['start']) ? (int) $context['start'] : 0);
			$slice = null;

			// A link to a particular message: go to the page it's on in this order.
			if (preg_match('~^msg(\d+)~', (string) self::$requested_start, $m))
			{
				$order = self::scoreOrder($topic, $first, $pin, $all_unapproved);
				$pos = array_search((int) $m[1], array_keys($order), true);
				if ($pos !== false && $per_page > 0)
				{
					$start = $pos - ($pos % $per_page);
					$_REQUEST['start'] = $start;
					$context['start'] = $start;
					$context['page_index'] = constructPageIndex($scripturl . '?topic=' . $topic . '.%1$d', $start, count($order), $per_page, true);
				}
				$slice = $per_page > 0 ? array_slice($order, $start, $per_page, true) : $order;
			}
			else
				$slice = self::scoreOrder($topic, $first, $pin, $all_unapproved, max(0, $start), max(0, $per_page));

			if (!empty($slice))
			{
				$messages = array_keys($slice);
				self::$posters = $posters = array_values(array_unique(array_filter($slice)));
			}
			self::loadPageVotes($messages);
		}

		// SMF shows them by date, so only step in if that's different.
		$dated = $messages;
		sort($dated);
		if (!empty($options['view_newest_first']))
			$dated = array_reverse($dated);
		if ($dated !== $messages)
			self::$page_order = array_flip($messages);
	}

	/**
	 * integrate_load_member_data: get posters' reputation along with the rest of their details.
	 */
	public static function loadMemberData(&$select_columns, &$select_tables, &$set)
	{
		if ($set !== 'normal' || self::$current === null)
			return;

		$select_columns .= ', COALESCE(qa_r.reputation, 0) AS qa_reputation';
		$select_tables .= '
				LEFT JOIN {db_prefix}qa_members AS qa_r ON (qa_r.id_member = mem.id_member)';
	}

	protected static function reputationOf($id_member)
	{
		global $user_profile;

		if (isset($user_profile[$id_member]['qa_reputation']))
			return (int) $user_profile[$id_member]['qa_reputation'];

		// SMF had their details cached from a page that didn't need this.
		if (self::$reps === null)
			self::$reps = QA::loadReps(array_merge(self::$posters, array($id_member)));

		return isset(self::$reps[$id_member]) ? self::$reps[$id_member]['reputation'] : 0;
	}

	/**
	 * The scores of the page's answers, and this member's votes on them. An answer
	 * only has a score if somebody has voted for it.
	 */
	protected static function loadPageVotes(array $messages)
	{
		global $smcFunc, $user_info;

		self::$scores = array();
		self::$my_votes = array();

		$messages = array_values(array_filter(array_map('intval', $messages)));
		if (empty($messages))
			return;

		$request = $smcFunc['db_query']('', '
			SELECT s.id_msg, s.score, s.up, s.down' . ($user_info['is_guest'] ? '' : ', v.vote') . '
			FROM {db_prefix}qa_scores AS s' . ($user_info['is_guest'] ? '' : '
				LEFT JOIN {db_prefix}qa_votes AS v ON (v.id_msg = s.id_msg AND v.id_member = {int:me})') . '
			WHERE s.id_msg IN ({array_int:msgs})',
			array('msgs' => $messages, 'me' => (int) $user_info['id'])
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$id = (int) $row['id_msg'];
			self::$scores[$id] = array('id_msg' => $id, 'score' => (int) $row['score'], 'up' => (int) $row['up'], 'down' => (int) $row['down']);
			if (!empty($row['vote']))
				self::$my_votes[$id] = (int) $row['vote'];
		}
		$smcFunc['db_free_result']($request);
	}

	/**
	 * integrate_prepare_display_context: vote box, accepted highlight,
	 * solution box under the question, and reputation.
	 */
	public static function prepareDisplayContext(&$output, &$message, $counter)
	{
		global $txt, $scripturl, $context, $user_info;

		if (self::$current === null)
			return;

		$id_member = isset($output['member']['id']) ? (int) $output['member']['id'] : 0;

		if ($id_member > 0)
		{
			if (!isset($output['custom_fields']) || !is_array($output['custom_fields']))
				$output['custom_fields'] = array();
			$output['custom_fields']['standard']['qa_rep'] = array(
				'title' => $txt['qa_reputation'],
				'col_name' => 'qa_rep',
				'value' => '<a href="' . $scripturl . '?action=profile;area=qa;u=' . $id_member . '" class="qa_rep_value">' . comma_format(self::reputationOf($id_member)) . '</a>',
				'placement' => 0,
			);
		}

		$q = self::$current;
		if (!$q)
			return;

		$id_msg = (int) $output['id'];
		$is_question = $id_msg === self::$topic_row['id_first_msg'];

		if ($is_question)
		{
			$output['css_class'] = (isset($output['css_class']) ? $output['css_class'] : '') . ' qa_question_post';
			if ($q['id_answer'] > 0)
				$output['body'] .= self::solutionBox($q['id_answer']);
			return;
		}

		$is_accepted = $q['id_answer'] === $id_msg;
		$score = isset(self::$scores[$id_msg]) ? self::$scores[$id_msg]['score'] : 0;
		$mine = isset(self::$my_votes[$id_msg]) ? self::$my_votes[$id_msg] : 0;
		$own = $id_member === (int) $user_info['id'];
		$can_vote = !$user_info['is_guest'] && !$own && !empty($output['approved']) && allowedTo('qa_vote');

		$output['css_class'] = (isset($output['css_class']) ? $output['css_class'] : '') . ($is_accepted ? ' qa_accepted' : '');
		$output['qa'] = array('score' => $score, 'accepted' => $is_accepted);

		$output['body'] = template_qa_votebox(array(
			'id' => $id_msg,
			'score' => $score,
			'up' => isset(self::$scores[$id_msg]) ? self::$scores[$id_msg]['up'] : 0,
			'down' => isset(self::$scores[$id_msg]) ? self::$scores[$id_msg]['down'] : 0,
			'mine' => $mine,
			'can_vote' => $can_vote,
			'downvotes' => (bool) self::setting('downvotes', 1),
			'accepted' => $is_accepted,
			'can_accept' => self::$can_manage && !empty($output['approved']),
			'vote_url' => $scripturl . '?action=questions;sa=vote;msg=' . $id_msg . ';' . $context['session_var'] . '=' . $context['session_id'],
			'accept_url' => $scripturl . '?action=questions;sa=' . ($is_accepted ? 'unaccept' : 'accept') . ';msg=' . $id_msg . ';' . $context['session_var'] . '=' . $context['session_id'],
		)) . $output['body'];
	}

	/**
	 * "Solution" box shown under the question.
	 */
	public static function solutionBox($id_msg)
	{
		global $context, $scripturl;

		$row = $context['topicinfo'];
		if (empty($row['qa_approved']) || !isset($row['qa_body']))
			return '';

		censorText($row['qa_body']);
		$text = trim(preg_replace('~\s+~u', ' ', strip_tags(str_replace(array('<br>', '<br />'), ' ', parse_bbc($row['qa_body'], false, '')))));
		$text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
		if (function_exists('mb_strlen') && function_exists('mb_substr'))
			$short = mb_strlen($text, 'UTF-8') > 400 ? mb_substr($text, 0, 400, 'UTF-8') . '…' : $text;
		else
			$short = preg_match('~\A(.{400}).~us', $text, $match) ? $match[1] . '…' : $text;

		$author_name = self::escape($row['qa_author_name']);
		return template_qa_solution(array(
			'text' => self::escape($short),
			'author' => $author_name,
			'author_link' => !empty($row['qa_author']) ? '<a href="' . self::escape($scripturl) . '?action=profile;u=' . (int) $row['qa_author'] . '">' . $author_name . '</a>' : $author_name,
			'url' => $scripturl . '?topic=' . self::$topic_row['id_topic'] . '.msg' . $id_msg . '#msg' . $id_msg,
			'score' => (int) $row['qa_score'],
		));
	}

	/**
	 * Called from the topic template layer, after Display() has finished:
	 * wraps SMF's message loader so the page shows in score order.
	 */
	public static function hookMessageOrder()
	{
		global $context;

		if (empty(self::$page_order) || empty($context['get_message']) || $context['get_message'] === array('QA_Display', 'getMessage'))
			return;

		self::$buffer = null;
		self::$buffer_pos = 0;
		$context['qa_original_get_message'] = $context['get_message'];
		$context['get_message'] = array('QA_Display', 'getMessage');
	}

	public static function getMessage($reset = false)
	{
		global $context;

		if (self::$buffer === null)
		{
			self::$buffer = array();
			while ($m = call_user_func($context['qa_original_get_message']))
				self::$buffer[] = $m;

			$order = self::$page_order;
			usort(self::$buffer, function ($a, $b) use ($order)
			{
				$pa = isset($order[$a['id']]) ? $order[$a['id']] : PHP_INT_MAX;
				$pb = isset($order[$b['id']]) ? $order[$b['id']] : PHP_INT_MAX;
				return $pa - $pb;
			});
		}

		if ($reset)
		{
			self::$buffer_pos = 0;
			return true;
		}

		return self::$buffer_pos < count(self::$buffer) ? self::$buffer[self::$buffer_pos++] : false;
	}

	/**
	 * Data for the bar above a question.
	 */
	public static function topicBar()
	{
		global $context, $scripturl;

		$row = self::$topic_row;
		$q = self::$current;
		$base = $scripturl . '?action=questions;topic=' . $row['id_topic'] . ';' . $context['session_var'] . '=' . $context['session_id'];

		return array(
			'is_question' => (bool) $q,
			'solved' => $q && $q['solved'],
			'has_answer' => $q && $q['id_answer'] > 0,
			'answers' => (int) $row['num_replies'],
			'sort' => self::$sort,
			'sort_url' => $scripturl . '?topic=' . $row['id_topic'] . '.0;qa_sort=',
			'can_manage' => self::$can_manage,
			'can_convert' => self::$can_manage && self::boardMode($row['id_board']) === self::MODE_OPTIONAL,
			'solve_url' => $base . ';sa=solve',
			'unsolve_url' => $base . ';sa=unsolve',
			'convert_url' => $base . ';sa=convert',
			'unconvert_url' => $base . ';sa=unconvert',
		);
	}

	/**
	 * integrate_messageindex_buttons: badges on question topics.
	 */
	public static function decorateTopics()
	{
		global $context, $smcFunc, $board, $txt;

		if (empty($context['topics']) || !is_array($context['topics']))
			return;

		$ids = array_map('intval', array_keys($context['topics']));
		$found = array();
		$request = $smcFunc['db_query']('', '
			SELECT id_topic, solved
			FROM {db_prefix}qa_topics
			WHERE id_topic IN ({array_int:ids})',
			array('ids' => $ids)
		);
		while ($row = $smcFunc['db_fetch_row']($request))
			$found[(int) $row[0]] = (int) $row[1];
		$smcFunc['db_free_result']($request);

		loadLanguage('QuestionsAnswers');
		self::loadStyles();

		$all = self::boardMode($board) === self::MODE_ONLY;

		foreach ($context['topics'] as $id => $topic)
		{
			if (!isset($found[$id]) && !$all)
				continue;

			$solved = !empty($found[$id]);
			$badge = '<span class="qa_badge ' . ($solved ? 'qa_badge_solved' : 'qa_badge_open') . '">' . ($solved ? $txt['qa_solved'] : $txt['qa_question']) . '</span> ';

			if (isset($context['topics'][$id]['first_post']['link']))
				$context['topics'][$id]['first_post']['link'] = $badge . $context['topics'][$id]['first_post']['link'];
			$context['topics'][$id]['css_class'] = (isset($topic['css_class']) ? $topic['css_class'] : '') . ($solved ? ' qa_solved_topic' : '');
		}
	}
}
