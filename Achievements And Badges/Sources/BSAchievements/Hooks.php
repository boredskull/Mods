<?php
/**
 * Achievements and Badges - integration hooks.
 *
 * Thin entry points: each one raises events with the engine and then flushes
 * alerts once, so several badges from one action become one alert.
 *
 * @package Achievements and Badges
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Engine.php');

/**
 * integrate_load_theme: language, CSS, and the once-a-day member checks.
 */
function bsa_load_theme()
{
	global $user_info;

	loadLanguage('BSAchievements');

	if (!BSA::enabled())
		return;

	loadCSSFile('bs_achievements.css', array('minimize' => true, 'default_theme' => true), 'smf_bsa');

	if (empty($user_info['is_guest']))
		bsa_daily_member_check();
}

/**
 * Visit days, anniversaries, profile completion, founding member and staff.
 * Runs at most once per member per day (per session), and is cheap when it does.
 */
function bsa_daily_member_check()
{
	global $user_info, $user_settings, $smcFunc, $modSettings;

	$today = BSA::today();
	if (isset($_SESSION['bsa_day']) && $_SESSION['bsa_day'] === $today)
		return;
	$_SESSION['bsa_day'] = $today;

	$id = (int) $user_info['id'];

	BSA::raiseDaily('core.visit_days', $id);

	// Whole years since registration.
	if (!empty($user_settings['date_registered']))
	{
		$years = (int) floor((time() - (int) $user_settings['date_registered']) / (365.25 * 86400));
		if ($years > 0)
			BSA::raise('core.years', $id, 'max', $years);
	}

	// Avatar, signature and personal text all filled in.
	$has_avatar = !empty($user_info['avatar']['url']) || !empty($user_info['avatar']['filename']) || !empty($user_settings['id_attach']);
	if ($has_avatar && trim((string) $user_settings['signature']) !== '' && trim((string) $user_settings['personal_text']) !== '')
		BSA::raise('core.profile_complete', $id, 'set', 1);

	// Among the first N members to register (by member ID order).
	if (BSA::isWatched('core.founding'))
	{
		$limit = isset($modSettings['bsa_founding_count']) ? (int) $modSettings['bsa_founding_count'] : 100;
		if ($limit > 0)
		{
			$request = $smcFunc['db_query']('', '
				SELECT COUNT(*)
				FROM {db_prefix}members
				WHERE id_member < {int:member}',
				array('member' => $id)
			);
			list ($before) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);

			if ((int) $before < $limit)
				BSA::raise('core.founding', $id, 'set', 1);
		}
	}

	// Staff: held while in a staff group, removed when they leave it.
	BSA::raise('core.staff', $id, 'set', count(array_intersect(BSA::staffGroups(), $user_info['groups'])) > 0 ? 1 : 0);

	// BoredSkull mods: catch up anything the hourly sync hasn't seen yet.
	BSA::syncMembers(array($id));

	BSA::flush();
}

/**
 * integrate_after_create_post: replies. SMF fires this before a new topic row exists,
 * so new topics are handled in bsa_create_topic instead.
 */
function bsa_after_create_post($msgOptions, $topicOptions, $posterOptions, $message_columns, $message_parameters)
{
	if (empty($topicOptions['id']))
		return;

	bsa_process_post($msgOptions, $topicOptions, $posterOptions, false);
}

/**
 * integrate_create_topic: new topics, once the topic row exists.
 */
function bsa_create_topic(&$msgOptions, &$topicOptions, &$posterOptions)
{
	bsa_process_post($msgOptions, $topicOptions, $posterOptions, true);
}

/**
 * Posts, topics, streaks, boards, night posts, popular topics, welcomes and revived topics.
 */
function bsa_process_post($msgOptions, $topicOptions, $posterOptions, $is_new_topic, $poster_time = 0)
{
	global $smcFunc, $user_info, $user_settings, $modSettings;

	if (!BSA::enabled())
		return;

	$id_member = isset($posterOptions['id']) ? (int) $posterOptions['id'] : 0;
	if (empty($id_member))
		return;

	// Unapproved posts don't count.
	if (isset($msgOptions['approved']) && empty($msgOptions['approved']))
		return;

	$id_msg = (int) $msgOptions['id'];
	$id_topic = (int) $topicOptions['id'];
	$id_board = (int) $topicOptions['board'];

	// Boards that don't count posts don't count towards badges either (stops farming in spam/test boards).
	$request = $smcFunc['db_query']('', '
		SELECT count_posts
		FROM {db_prefix}boards
		WHERE id_board = {int:board}',
		array('board' => $id_board)
	);
	list ($no_count) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	if ($no_count === null || !empty($no_count))
		return;

	BSA::raise('core.posts', $id_member);
	BSA::raiseStreak('core.post_streak', $id_member);
	BSA::raiseDistinct('core.boards_posted', $id_member, $id_board);

	if ($is_new_topic)
		BSA::raise('core.topics', $id_member);

	// Night owl: midnight to 5am in the poster's own timezone.
	if (BSA::isWatched('core.night_posts'))
	{
		$tz = 'UTC';
		if ((int) $user_info['id'] === $id_member && !empty($user_settings['timezone']))
			$tz = $user_settings['timezone'];
		elseif (!empty($modSettings['default_timezone']))
			$tz = $modSettings['default_timezone'];

		// Approved later: use the member's own timezone and the original post time.
		if (!empty($poster_time) && (int) $user_info['id'] !== $id_member)
		{
			$request = $smcFunc['db_query']('', '
				SELECT timezone
				FROM {db_prefix}members
				WHERE id_member = {int:member}',
				array('member' => $id_member)
			);
			list ($member_tz) = $smcFunc['db_fetch_row']($request) ?: array('');
			$smcFunc['db_free_result']($request);
			if (!empty($member_tz))
				$tz = $member_tz;
		}

		try
		{
			$hour = (int) (new DateTime('@' . (!empty($poster_time) ? (int) $poster_time : time())))->setTimezone(new DateTimeZone($tz))->format('G');
		}
		catch (Exception $e)
		{
			$hour = (int) gmdate('G', !empty($poster_time) ? (int) $poster_time : time());
		}

		if ($hour < 5)
			BSA::raise('core.night_posts', $id_member);
	}

	if (!$is_new_topic)
	{
		// The topic's reply count hasn't been updated yet at this point, hence the +1.
		$request = $smcFunc['db_query']('', '
			SELECT id_member_started, num_replies
			FROM {db_prefix}topics
			WHERE id_topic = {int:topic}',
			array('topic' => $id_topic)
		);
		$topic = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		$starter = empty($topic) ? 0 : (int) $topic['id_member_started'];

		if (!empty($starter))
		{
			// Popular topic: the starter's best topic by replies.
			BSA::raise('core.topic_replies_max', $starter, 'max', (int) $topic['num_replies'] + 1);

			// Welcomer: replying to someone's very first topic.
			if ($starter !== $id_member && BSA::isWatched('core.welcomes'))
			{
				$request = $smcFunc['db_query']('', '
					SELECT MIN(id_topic)
					FROM {db_prefix}topics
					WHERE id_member_started = {int:starter}',
					array('starter' => $starter)
				);
				list ($first_topic) = $smcFunc['db_fetch_row']($request);
				$smcFunc['db_free_result']($request);

				if ((int) $first_topic === $id_topic)
					BSA::raiseDistinct('core.welcomes', $id_member, $starter);
			}
		}

		// Revived: a reply to a topic idle for a year. Awarded only once the reply is liked.
		if (BSA::isWatched('core.revived'))
		{
			$request = $smcFunc['db_query']('', '
				SELECT MAX(poster_time)
				FROM {db_prefix}messages
				WHERE id_topic = {int:topic}
					AND id_msg < {int:msg}',
				array(
					'topic' => $id_topic,
					'msg' => $id_msg,
				)
			);
			list ($previous) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);

			if (!empty($previous) && time() - (int) $previous >= 365 * 86400)
				BSA::addDistinct('core.revive_candidate', $id_member, $id_msg);
		}
	}

	BSA::flush();
}

/**
 * integrate_issue_like: likes given and received (message likes only).
 *
 * @param Likes $like
 */
function bsa_issue_like($like)
{
	global $smcFunc;

	if (!BSA::enabled() || !is_object($like) || !method_exists($like, 'get'))
		return;

	// Unlikes don't take badges away, and don't count.
	if ($like->get('type') !== 'msg' || $like->get('alreadyLiked'))
		return;

	$user = $like->get('user');
	$liker = isset($user['id']) ? (int) $user['id'] : 0;
	$id_msg = (int) $like->get('content');
	if (empty($liker) || empty($id_msg))
		return;

	$request = $smcFunc['db_query']('', '
		SELECT id_member
		FROM {db_prefix}messages
		WHERE id_msg = {int:msg}',
		array('msg' => $id_msg)
	);
	list ($owner) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	$owner = (int) $owner;

	if (empty($owner) || $owner === $liker)
		return;

	// Given: once per message, so like/unlike/like again doesn't farm it.
	BSA::raiseDistinct('core.likes_given', $liker, 'msg:' . $id_msg);

	// Received: each member can add at most one towards your count per day.
	if (BSA::isWatched('core.likes_received') && BSA::addDistinct('core.like_pair', $owner, $liker . ':' . BSA::today()))
		BSA::raise('core.likes_received', $owner);

	// Revived: the year-later reply has now been liked.
	if (BSA::isWatched('core.revived'))
	{
		$request = $smcFunc['db_query']('', '
			SELECT 1
			FROM {db_prefix}bsa_distinct
			WHERE id_member = {int:owner}
				AND trigger_key = {string:key}
				AND item_key = {string:item}',
			array(
				'owner' => $owner,
				'key' => 'core.revive_candidate',
				'item' => (string) $id_msg,
			)
		);
		$candidate = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);

		if ($candidate)
			BSA::raise('core.revived', $owner, 'set', 1);
	}

	BSA::flush();
}

/**
 * integrate_poll_vote: each poll counts once, however many times the vote is changed.
 */
function bsa_poll_vote(&$id_poll, &$options)
{
	global $user_info;

	if (!BSA::enabled() || !empty($user_info['is_guest']))
		return;

	BSA::raiseDistinct('core.poll_votes', (int) $user_info['id'], (int) $id_poll);
	BSA::flush();
}

/**
 * integrate_poll_add_edit: new polls, whether made with a new topic or added later.
 */
function bsa_poll_add_edit($id_poll, $is_edit)
{
	global $user_info;

	if (!BSA::enabled() || $is_edit || !empty($user_info['is_guest']))
		return;

	BSA::raise('core.polls_created', (int) $user_info['id']);
	BSA::flush();
}

/**
 * integrate_profile_save: re-run the daily checks on the next page, so a newly
 * completed profile is noticed straight away.
 */
function bsa_profile_save(&$profile_vars, &$post_errors, $memID, $cur_profile = array(), $current_area = '')
{
	global $user_info;

	if ((int) $memID === (int) $user_info['id'])
		unset($_SESSION['bsa_day']);
}

/**
 * integrate_display_message_list: load featured badges for everyone on the page in one go.
 */
function bsa_display_message_list(&$messages, &$posters)
{
	global $modSettings;

	if (BSA::enabled() && !empty($modSettings['bsa_show_sidebar']) && allowedTo('bsa_view_post_badges'))
		BSA::loadFeatured($posters);
}

/**
 * integrate_prepare_display_context: featured badges in the post sidebar.
 */
function bsa_prepare_display_context(&$output, &$message, $counter)
{
	global $modSettings, $txt;

	if (!BSA::enabled() || empty($modSettings['bsa_show_sidebar']) || empty($output['member']['id']))
		return;

	// Who can see badges beside posts is its own permission.
	static $can_see = null;
	if ($can_see === null)
		$can_see = allowedTo('bsa_view_post_badges');
	if (!$can_see)
		return;

	$id = (int) $output['member']['id'];
	if (!isset(BSA::$featured[$id]))
		BSA::loadFeatured(array($id));

	if (empty(BSA::$featured[$id]))
		return;

	$allowed = array('bottom_poster', 'below_avatar', 'standard', 'above_signature');
	$placement = isset($modSettings['bsa_sidebar_placement']) && in_array($modSettings['bsa_sidebar_placement'], $allowed) ? $modSettings['bsa_sidebar_placement'] : 'bottom_poster';

	$output['custom_fields'][$placement][] = array(
		'title' => $txt['bsa_badges'],
		'col_name' => 'bsa_badges',
		'value' => bsa_badge_strip($id, BSA::$featured[$id]),
		'placement' => 0,
	);
}

/**
 * Small row of badge icons linking to the member's Achievements tab.
 */
function bsa_badge_strip($id_member, array $badges)
{
	global $scripturl, $txt;

	static $can_open = null;
	if ($can_open === null)
		$can_open = allowedTo('bsa_view');

	$html = '<span class="bsa_strip">';
	foreach ($badges as $b)
	{
		$title = $b['label'];
		$rarity = BSA::rarity($b['rarity']);
		if ($rarity !== '')
			$title .= ' - ' . $txt['bsa_rarity_' . $rarity];
		$title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');

		$img = '<img src="' . htmlspecialchars($b['icon'], ENT_QUOTES, 'UTF-8') . '" alt="' . $title . '" width="20" height="20" loading="lazy">';
		// Link to the Achievements tab only for viewers allowed to open it.
		$html .= $can_open
			? '<a href="' . $scripturl . '?action=profile;u=' . (int) $id_member . ';area=bsa" class="bsa_icon" title="' . $title . '">' . $img . '</a>'
			: '<span class="bsa_icon" title="' . $title . '">' . $img . '</span>';
	}

	return $html . '</span>';
}

/**
 * integrate_profile_areas: the Achievements tab.
 */
function bsa_profile_areas(&$profile_areas)
{
	global $txt;

	if (!BSA::enabled())
		return;

	$profile_areas['info']['areas']['bsa'] = array(
		'label' => $txt['bsa_profile_tab'],
		'file' => 'BSAchievements/Profile.php',
		'function' => 'bsa_profile',
		'icon' => 'members',
		'permission' => array(
			'own' => array('bsa_view'),
			'any' => array('bsa_view'),
		),
	);
}

/**
 * integrate_load_permissions
 */
function bsa_load_permissions(&$permissionGroups, &$permissionList, &$leftPermissionGroups, &$hiddenPermissions, &$relabelPermissions)
{
	$permissionList['membergroup']['bsa_view'] = array(false, 'profile');
	$permissionList['membergroup']['bsa_view_post_badges'] = array(false, 'profile');
	$permissionList['membergroup']['bsa_view_leaderboard'] = array(false, 'profile');
	$permissionList['membergroup']['bsa_award'] = array(false, 'member_admin');
	$permissionList['membergroup']['bsa_manage'] = array(false, 'maintenance');
}

/**
 * integrate_load_illegal_guest_permissions
 */
function bsa_illegal_guest_permissions()
{
	global $context;

	$context['non_guest_permissions'] = array_merge($context['non_guest_permissions'], array('bsa_award', 'bsa_manage'));
}

/**
 * integrate_alert_types: members can switch badge alerts off.
 */
function bsa_alert_types(&$alert_types, &$group_options)
{
	if (!BSA::enabled())
		return;

	$alert_types['bsa'] = array(
		'bsa_badge' => array('alert' => 'yes', 'email' => 'never'),
	);
}

/**
 * integrate_credits
 */
function bsa_credits()
{
	global $context, $txt;

	$context['copyrights']['mods'][] = sprintf($txt['bsa_credits'], BSA::VERSION);
}

/**
 * integrate_actions: the badge directory, badge pages and leaderboard.
 */
function bsa_actions(&$actionArray)
{
	$actionArray['badges'] = array('BSAchievements/Directory.php', 'bsa_directory');
}

/**
 * integrate_menu_buttons: optional "Badges" button.
 */
function bsa_menu_buttons(&$buttons)
{
	global $txt, $scripturl, $modSettings;

	if (!BSA::enabled() || empty($modSettings['bsa_menu_button']))
		return;

	$can_directory = allowedTo('bsa_view');
	$can_leaders = !empty($modSettings['bsa_show_leaderboard']) && allowedTo('bsa_view_leaderboard');
	if (!$can_directory && !$can_leaders)
		return;

	$button = array(
		'title' => $txt['bsa_badges'],
		'href' => $scripturl . '?action=badges' . ($can_directory ? '' : ';sa=leaders'),
		'show' => true,
		'icon' => 'members',
		'sub_buttons' => array(
			'directory' => array('title' => $txt['bsa_directory'], 'href' => $scripturl . '?action=badges', 'show' => $can_directory),
			'leaders' => array('title' => $txt['bsa_leaderboard'], 'href' => $scripturl . '?action=badges;sa=leaders', 'show' => $can_leaders),
		),
	);

	// After Members if it's there, otherwise before Log in / Sign up.
	$new = array();
	$placed = false;
	foreach ($buttons as $key => $value)
	{
		if (!$placed && in_array($key, array('login', 'signup', 'logout')))
		{
			$new['badges'] = $button;
			$placed = true;
		}
		$new[$key] = $value;
		if ($key === 'mlist')
		{
			$new['badges'] = $button;
			$placed = true;
		}
	}
	if (!$placed)
		$new['badges'] = $button;

	$buttons = $new;
}

/**
 * integrate_after_approve_posts: posts held for moderation count once approved.
 */
function bsa_after_approve_posts($approve, $msgs, $topic_changes = array(), $member_post_changes = array())
{
	global $smcFunc;

	if (!$approve || empty($msgs) || !BSA::enabled())
		return;

	$request = $smcFunc['db_query']('', '
		SELECT m.id_msg, m.id_member, m.id_topic, m.id_board, m.poster_time, t.id_first_msg
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
		WHERE m.id_msg IN ({array_int:msgs})
			AND m.id_member > {int:guest}',
		array(
			'msgs' => array_map('intval', (array) $msgs),
			'guest' => 0,
		)
	);
	$rows = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$rows[] = $row;
	$smcFunc['db_free_result']($request);

	foreach ($rows as $row)
		bsa_process_post(
			array('id' => (int) $row['id_msg'], 'approved' => 1),
			array('id' => (int) $row['id_topic'], 'board' => (int) $row['id_board']),
			array('id' => (int) $row['id_member']),
			(int) $row['id_first_msg'] === (int) $row['id_msg'],
			(int) $row['poster_time']
		);
}

/**
 * integrate_delete_members: a deleted member's badges and counters go with them.
 * The award log is kept as a record; it shows their member ID.
 */
function bsa_delete_members($users)
{
	global $smcFunc;

	$users = array_filter(array_map('intval', (array) $users));
	if (empty($users))
		return;

	foreach (array('bsa_awards', 'bsa_counters', 'bsa_distinct') as $table)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}' . $table . '
			WHERE id_member IN ({array_int:users})',
			array('users' => $users)
		);
}

/**
 * integrate_load_custom_profile_fields: featured badges and a count on the profile summary.
 */
function bsa_profile_custom_fields($memID, $area = 'summary')
{
	global $context, $txt, $scripturl, $modSettings, $smcFunc;

	if ($area !== 'summary' || !BSA::enabled() || empty($modSettings['bsa_profile_summary']) || !allowedTo('bsa_view_post_badges'))
		return;

	$memID = (int) $memID;
	BSA::loadFeatured(array($memID));

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}bsa_awards AS a
			INNER JOIN {db_prefix}bsa_badges AS b ON (b.id_badge = a.id_badge AND b.status != {int:disabled})
		WHERE a.id_member = {int:member}',
		array('member' => $memID, 'disabled' => 0)
	);
	list ($count) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	if (empty($count))
		return;

	$html = (!empty(BSA::$featured[$memID]) ? bsa_badge_strip($memID, BSA::$featured[$memID]) . '<br>' : '')
		. (allowedTo('bsa_view') ? '<a href="' . $scripturl . '?action=profile;u=' . $memID . ';area=bsa" class="bsa_summary_link">' . sprintf($txt['bsa_summary_count'], comma_format($count)) . '</a>' : '<span class="bsa_summary_link">' . sprintf($txt['bsa_summary_count'], comma_format($count)) . '</span>');

	$context['custom_fields'][] = array(
		'name' => $txt['bsa_badges'],
		'desc' => '',
		'type' => 'text',
		'order' => 0,
		'input_html' => '',
		'output_html' => $html,
		'placement' => 4,
		'colname' => 'bsa_badges',
		'value' => '',
		'show_reg' => 0,
	);
}
