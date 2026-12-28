<?php
/**
 * Mentions Expanded - background notification task.
 *
 * Checks the current post/board state and records each processed recipient to
 * prevent duplicate notifications across retries, edits and overlapping
 * groups.
 *
 * @package MentionsExpanded
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.0
 */

if (!defined('SMF'))
	die('No direct access...');

class MentionsExpanded_Notify extends SMF_BackgroundTask
{
	public function execute()
	{
		global $smcFunc, $sourcedir, $modSettings, $scripturl, $language, $mbname, $txt;

		if (empty($modSettings['mentions_expanded_enabled']) || empty($modSettings['enable_mentions']))
			return true;

		$d = $this->_details;
		$msg = !empty($d['msg']) ? (int) $d['msg'] : 0;
		$poster = !empty($d['poster_id']) ? (int) $d['poster_id'] : 0;
		$last_id = !empty($d['last_id']) ? (int) $d['last_id'] : 0;
		$batch = max(50, min(2000, (int) (isset($modSettings['mentions_expanded_batch']) ? $modSettings['mentions_expanded_batch'] : 500)));

		if (!$msg || !$poster)
			return true;

		// Core's edit hook runs BEFORE the edited body is saved. Never send a
		// notification until we've verified what actually exists in the
		// database.
		$request = $smcFunc['db_query']('', '
			SELECT m.id_board, m.id_topic, m.body, m.subject, m.approved, m.modified_time,
				t.approved AS topic_approved
			FROM {db_prefix}messages AS m
				INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			WHERE m.id_msg = {int:msg}
			LIMIT 1',
			array('msg' => $msg)
		);
		$post = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		// Deleted, unapproved or moved to an inaccessible context? Do not
		// notify.
		if (empty($post) || empty($post['approved']) || empty($post['topic_approved']))
			return true;

		$board = (int) $post['id_board'];
		if (!$board)
			return true;

		require_once($sourcedir . '/MentionsExpanded-Post.php');
		$body = mex_clean_body($post['body']);
		$everyone = !empty($d['everyone']) && !empty($modSettings['mentions_expanded_everyone']) && mex_has_token($body, 'everyone');
		$here = array();
		if (!empty($d['here']) && !empty($modSettings['mentions_expanded_here']) && mex_has_token($body, 'here'))
			$here = array_values(array_unique(array_filter(array_map('intval', (array) $d['here']))));

		$groups = array();
		if (!empty($d['groups']) && !empty($modSettings['mentions_expanded_groups_enabled']))
		{
			$available = mex_mentionable_groups();
			foreach ((array) $d['groups'] as $id)
			{
				$id = (int) $id;
				if (isset($available[$id]) && mex_has_token($body, $available[$id]))
					$groups[$id] = $id;
			}
		}

		if (!$everyone && empty($here) && empty($groups))
			return true;

		require_once($sourcedir . '/Subs-Notify.php');

		$params = array(
			'msg' => $msg,
			'last' => $last_id,
			'poster' => $poster,
			'active' => 1,
			'batch' => $batch,
			'admin' => 1,
			'blank' => '',
			'type' => 'msg',
		);

		$targets = array();
		if ($everyone)
			$targets[] = '1=1';
		if (!empty($groups))
		{
			$params['t_groups'] = array_values($groups);
			$targets[] = 'mem.id_group IN ({array_int:t_groups})';
			foreach ($params['t_groups'] as $i => $group)
			{
				$params['tg_' . $i] = $group;
				$targets[] = 'FIND_IN_SET({int:tg_' . $i . '}, mem.additional_groups) != 0';
			}
		}
		if (!empty($here))
		{
			$params['t_here'] = $here;
			$targets[] = 'mem.id_member IN ({array_int:t_here})';
		}

		// Which groups can see this board? SMF 2.1's board_permissions_view is
		// the authoritative table for board visibility. It's the same for
		// everybody, so only ask once.
		$can_see = array(0 => array(), 1 => array());
		$request = $smcFunc['db_query']('', '
			SELECT id_group, deny
			FROM {db_prefix}board_permissions_view
			WHERE id_board = {int:board}',
			array('board' => $board)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$can_see[empty($row['deny']) ? 0 : 1][] = (int) $row['id_group'];
		$smcFunc['db_free_result']($request);

		$visibility = $this->inGroups('allow', $can_see[0], $params);
		if (!empty($modSettings['deny_boards_access']) && !empty($can_see[1]))
			$visibility .= ' AND NOT ' . $this->inGroups('deny', $can_see[1], $params);
		$visibility = '(mem.id_group = {int:admin} OR FIND_IN_SET({int:admin}, mem.additional_groups) != 0 OR (' . $visibility . '))';

		// Core mentions have their own notification task. Skip those
		// recipients regardless of which job is scheduled first so we don't
		// duplicate emails. Also skip anybody we've already told about this
		// post.
		$request = $smcFunc['db_query']('', '
			SELECT mem.id_member, mem.email_address, mem.lngfile
			FROM {db_prefix}members AS mem
				LEFT JOIN {db_prefix}mentions AS core ON (
					core.content_type = {string:type} AND core.content_id = {int:msg}
					AND core.id_mentioned = mem.id_member)
				LEFT JOIN {db_prefix}mentions_expanded_recipients AS done ON (
					done.id_msg = {int:msg} AND done.id_member = mem.id_member)
			WHERE mem.id_member > {int:last}
				AND mem.id_member != {int:poster}
				AND mem.is_activated = {int:active}
				AND core.id_mentioned IS NULL
				AND done.id_member IS NULL
				AND (' . implode(' OR ', $targets) . ')
				AND ' . $visibility . '
				AND FIND_IN_SET({int:poster}, mem.pm_ignore_list) = 0
			ORDER BY mem.id_member
			LIMIT {int:batch}',
			$params
		);

		$members = array();
		$max_id = $last_id;
		$fetched = 0;
		while ($member = $smcFunc['db_fetch_assoc']($request))
		{
			++$fetched;
			$max_id = max($max_id, (int) $member['id_member']);
			$members[(int) $member['id_member']] = $member;
		}
		$smcFunc['db_free_result']($request);

		$email = array();
		if (!empty($members))
		{
			$prefs = getNotifyPrefs(array_keys($members), 'msg_mention', true);

			// Who wants to know, and how?
			$want = array();
			foreach ($members as $id => $member)
			{
				$pref = isset($prefs[$id]['msg_mention']) ? (int) $prefs[$id]['msg_mention'] : 1;
				$want[$id] = ($pref & 0x01) | (!empty($modSettings['mentions_expanded_email']) && !empty($member['email_address']) ? $pref & 0x02 : 0);
			}

			$want = $this->send(array_filter($want), $msg, $poster, $d, $post);

			// Another task is busy with the same members. Leave this one to be
			// tried again.
			if ($want === false)
				return false;

			foreach ($want as $id => $how)
				if ($how & 0x02)
				{
					$lang = empty($members[$id]['lngfile']) || empty($modSettings['userLanguage']) ? $language : $members[$id]['lngfile'];
					$email[$lang][] = $members[$id]['email_address'];
				}
		}

		// Email delivery happens after the DB transaction. A crashed mail
		// process could lose an email, but claiming recipients prevents email
		// floods on retry.
		if (!empty($email))
		{
			require_once($sourcedir . '/Subs-Post.php');
			foreach ($email as $lang => $addresses)
			{
				loadLanguage('MentionsExpanded', $lang, false, true);
				$subject = sprintf($txt['mentions_expanded_email_subject'], un_htmlspecialchars($post['subject']));
				$body = sprintf($txt['mentions_expanded_email_body'],
					un_htmlspecialchars(isset($d['poster_name']) ? $d['poster_name'] : ''),
					un_htmlspecialchars($post['subject']),
					$scripturl . '?msg=' . $msg,
					un_htmlspecialchars($mbname));

				// SMF puts each address in its mail queue separately, so
				// nobody sees the others.
				sendmail($addresses, $subject, $body, null, 'mex_' . $msg, false, 3);
			}
		}

		if ($fetched >= $batch)
		{
			$d['last_id'] = $max_id;
			$smcFunc['db_insert']('insert',
				'{db_prefix}background_tasks',
				array('task_file' => 'string', 'task_class' => 'string', 'task_data' => 'string', 'claimed_time' => 'int'),
				array('$sourcedir/tasks/MentionsExpanded-Notify.php', 'MentionsExpanded_Notify', $smcFunc['json_encode']($d), 0),
				array('id_task')
			);
		}
		return true;
	}

	/**
	 * SQL for "is this member in one of these groups?"
	 *
	 * Group 0 ("Regular Members") only applies to members with no primary
	 * group, exactly as SMF builds $user_info['groups'].
	 */
	private function inGroups($name, array $groups, array &$params)
	{
		if (empty($groups))
			return '1=0';

		$params[$name] = $groups;
		$sql = 'mem.id_group IN ({array_int:' . $name . '})';

		$groups = array_values(array_filter($groups, function ($id)
		{
			return $id > 0;
		}));
		if (!empty($groups))
		{
			$params[$name . '_named'] = $groups;
			$sql .= ' OR mem.id_post_group IN ({array_int:' . $name . '_named})';

			$extra = array();
			foreach ($groups as $i => $id)
			{
				$params[$name . '_' . $i] = $id;
				$extra[] = 'FIND_IN_SET({int:' . $name . '_' . $i . '}, mem.additional_groups) != 0';
			}
			$sql .= ' OR (mem.additional_groups != {string:blank} AND (' . implode(' OR ', $extra) . '))';
		}

		return '(' . $sql . ')';
	}

	/**
	 * Claim these members for this post and send their alerts, all in one go.
	 *
	 * @param int[] $want id_member => how (1 = alert, 2 = email)
	 * @return int[]|bool Those we got, or false if another task got in the way
	 */
	private function send(array $want, $msg, $poster, array $d, array $post)
	{
		global $smcFunc, $scripturl, $cache_enable;

		// SMF may have already sent an alert for a mention that has since been
		// edited out. Can't have happened if the post was never edited. This
		// looks through all of their alerts.
		if (!empty($want) && !empty($post['modified_time']))
		{
			$request = $smcFunc['db_query']('', '
				SELECT id_member
				FROM {db_prefix}user_alerts
				WHERE id_member IN ({array_int:members})
					AND content_type = {literal:msg}
					AND content_id = {int:msg}
					AND content_action = {literal:mention}',
				array('members' => array_keys($want), 'msg' => $msg)
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
				unset($want[(int) $row['id_member']]);
			$smcFunc['db_free_result']($request);
		}

		$extra = $smcFunc['json_encode'](array(
			'content_subject' => $post['subject'],
			'content_link' => $scripturl . '?msg=' . $msg,
		));

		for ($attempt = 0; $attempt < 3 && !empty($want); $attempt++)
		{
			$claims = $alerts = $alert_members = array();
			foreach ($want as $id => $how)
			{
				$claims[] = array($msg, $id, time());
				if ($how & 0x01)
				{
					$alert_members[] = $id;
					$alerts[] = array(time(), $id, $poster, isset($d['poster_name']) ? $d['poster_name'] : '', 'msg', $msg, 'mex_mention', 0, $extra);
				}
			}

			// Claims, alerts and the alert counters belong to one transaction,
			// so a retry can't send any of them twice.
			$smcFunc['db_transaction']('begin');
			try
			{
				$smcFunc['db_insert']('ignore',
					'{db_prefix}mentions_expanded_recipients',
					array('id_msg' => 'int', 'id_member' => 'int', 'processed_time' => 'int'),
					$claims,
					array('id_msg', 'id_member')
				);

				// Did another task get to some of them first? Take those out
				// and start again.
				if ($smcFunc['db_affected_rows']() != count($claims))
				{
					$smcFunc['db_transaction']('rollback');

					$request = $smcFunc['db_query']('', '
						SELECT id_member
						FROM {db_prefix}mentions_expanded_recipients
						WHERE id_msg = {int:msg}
							AND id_member IN ({array_int:members})',
						array('msg' => $msg, 'members' => array_keys($want))
					);
					while ($row = $smcFunc['db_fetch_assoc']($request))
						unset($want[(int) $row['id_member']]);
					$smcFunc['db_free_result']($request);
					continue;
				}

				if (!empty($alerts))
				{
					$smcFunc['db_insert']('',
						'{db_prefix}user_alerts',
						array('alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int',
							'member_name' => 'string', 'content_type' => 'string', 'content_id' => 'int',
							'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string'),
						$alerts,
						array('id_alert')
					);

					// Each of them has one more. updateMemberData() would
					// count every alert they have again, member by member.
					$smcFunc['db_query']('', '
						UPDATE {db_prefix}members
						SET alerts = alerts + 1
						WHERE id_member IN ({array_int:members})',
						array('members' => $alert_members)
					);
				}
				$smcFunc['db_transaction']('commit');
			}
			catch (Throwable $error)
			{
				$smcFunc['db_transaction']('rollback');
				throw $error;
			}

			// SMF keeps these for a minute when caching is turned up.
			if (!empty($cache_enable) && $cache_enable >= 2)
				foreach ($alert_members as $id)
				{
					cache_put_data('user_settings-' . $id, null, 60);
					if ($cache_enable >= 3)
						foreach (array('profile', 'normal', 'minimal') as $set)
							cache_put_data('member_data-' . $set . '-' . $id, null, 120);
				}

			return $want;
		}

		return empty($want) ? array() : false;
	}
}
