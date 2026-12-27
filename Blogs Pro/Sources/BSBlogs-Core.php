<?php
/**
 * Blogs Pro for SMF 2.1 - data, publishing, alerts and permission checks
 *
 * @package BoredSkull:Blogs
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.1
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/BSBlogs.php');

/**
 * Text for our alerts, with current titles. Blog alerts have the blog as their content_id, the rest have the entry.
 */
function BSBlogs_FormatAlerts(&$alerts)
{
	global $smcFunc, $scripturl, $txt, $user_info;

	$entry_ids = $blog_ids = array();
	foreach ($alerts as $id_alert => $alert)
	{
		if (!isset($alert['content_type']) || $alert['content_type'] !== 'bsblog')
			continue;
		if (!allowedTo('bsblog_view'))
		{
			$alerts[$id_alert]['visible'] = false;
			continue;
		}
		if (in_array($alert['content_action'], BSBlogs_BlogAlerts()))
			$blog_ids[$id_alert] = (int) $alert['content_id'];
		else
			$entry_ids[$id_alert] = (int) $alert['content_id'];
	}

	loadLanguage('BSBlogs');

	$titles = array();
	if (!empty($entry_ids))
	{
		// An entry that has gone back to being a draft keeps its title to its writers.
		$request = $smcFunc['db_query']('', '
			SELECT e.id_entry, e.subject
			FROM {db_prefix}bsblogs_entries AS e
				INNER JOIN {db_prefix}bsblogs_blogs AS b ON (b.id_blog = e.id_blog)
			WHERE e.id_entry IN ({array_int:ids})
				AND ((' . BSBlogs_VisibleWhere() . ') OR e.id_member = {int:me} OR b.id_member = {int:me})',
			array_merge(BSBlogs_VisibleParams(), array('ids' => array_unique(array_values($entry_ids)), 'me' => $user_info['id']))
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			censorText($row['subject']);
			$titles['entry'][$row['id_entry']] = $row['subject'];
		}
		$smcFunc['db_free_result']($request);
	}
	if (!empty($blog_ids))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_blog, title
			FROM {db_prefix}bsblogs_blogs
			WHERE id_blog IN ({array_int:ids})',
			array('ids' => array_unique(array_values($blog_ids)))
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			censorText($row['title']);
			$titles['blog'][$row['id_blog']] = $row['title'];
		}
		$smcFunc['db_free_result']($request);
	}

	foreach (array('entry' => $entry_ids, 'blog' => $blog_ids) as $kind => $list)
		foreach ($list as $id_alert => $id)
		{
			if (!isset($alerts[$id_alert]['extra']) || !is_array($alerts[$id_alert]['extra']))
				$alerts[$id_alert]['extra'] = array();

			// Comment alerts carry a link to the comment itself.
			$href = $kind === 'entry' && !empty($alerts[$id_alert]['extra']['content_link']) ? $alerts[$id_alert]['extra']['content_link'] : $scripturl . '?action=blogs;' . $kind . '=' . $id;
			$link = !isset($titles[$kind][$id]) ? $txt['bsblogs_deleted_' . $kind]
				: (!isset($alerts[$id_alert]['show_links']) || $alerts[$id_alert]['show_links'] ? '<a href="' . $href . '">' . $titles[$kind][$id] . '</a>' : '<strong>' . $titles[$kind][$id] . '</strong>');

			$alerts[$id_alert]['extra'][$kind . '_link'] = $link;
			if (isset($alerts[$id_alert]['text']))
				$alerts[$id_alert]['text'] = str_replace('{' . $kind . '_link}', $link, $alerts[$id_alert]['text']);
		}
}

/** Alerts about a whole blog. */
function BSBlogs_BlogAlerts()
{
	return array('blogapproved', 'madeauthor');
}

function BSBlogs_WhosOnlineText($actions)
{
	global $txt, $scripturl, $smcFunc;

	loadLanguage('BSBlogs');

	if (!allowedTo('bsblog_view'))
		return $txt['bsblogs_who_index_plain'];

	if (!empty($actions['entry']))
	{
		$request = $smcFunc['db_query']('', '
			SELECT e.id_entry, e.subject
			FROM {db_prefix}bsblogs_entries AS e
				INNER JOIN {db_prefix}bsblogs_blogs AS b ON (b.id_blog = e.id_blog)
			WHERE e.id_entry = {int:entry}
				AND ' . BSBlogs_VisibleWhere(),
			array_merge(BSBlogs_VisibleParams(), array('entry' => (int) $actions['entry']))
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		if (!empty($row))
		{
			censorText($row['subject']);
			return sprintf($txt['bsblogs_who_entry'], $scripturl . '?action=blogs;entry=' . $row['id_entry'], $row['subject']);
		}
	}

	if (!empty($actions['blog']))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_blog, title
			FROM {db_prefix}bsblogs_blogs
			WHERE id_blog = {int:blog}
				AND status IN (1, 2)',
			array('blog' => (int) $actions['blog'])
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		if (!empty($row))
		{
			censorText($row['title']);
			return sprintf($txt['bsblogs_who_blog'], $scripturl . '?action=blogs;blog=' . $row['id_blog'], $row['title']);
		}
	}

	return sprintf($txt['bsblogs_who_index'], $scripturl . '?action=blogs');
}

/**
 * Publishes scheduled entries whose time has come. Cheap: only runs a query
 * when the stored "next due" timestamp has passed.
 */
function BSBlogs_ProcessDue()
{
	global $modSettings, $smcFunc;

	if (empty($modSettings['bsblogs_next_due']) || $modSettings['bsblogs_next_due'] > time())
		return;

	$request = $smcFunc['db_query']('', '
		SELECT id_entry, id_blog, id_member, subject
		FROM {db_prefix}bsblogs_entries
		WHERE status = {int:published}
			AND notified = {int:zero}
			AND posted_time <= {int:now}
		ORDER BY posted_time
		LIMIT 25',
		array('published' => 1, 'zero' => 0, 'now' => time())
	);
	$due = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$due[] = $row;
	$smcFunc['db_free_result']($request);

	$blogs = array();
	foreach ($due as $row)
	{
		BSBlogs_EntryWentLive($row);
		$blogs[$row['id_blog']] = true;
	}

	foreach (array_keys($blogs) as $id_blog)
		BSBlogs_RecountBlog($id_blog);

	BSBlogs_UpdateNextDue();
}

function BSBlogs_UpdateNextDue()
{
	global $smcFunc, $modSettings;

	$request = $smcFunc['db_query']('', '
		SELECT MIN(posted_time)
		FROM {db_prefix}bsblogs_entries
		WHERE status = {int:published}
			AND notified = {int:zero}',
		array('published' => 1, 'zero' => 0)
	);
	list ($next) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$next = (int) $next;
	if (!isset($modSettings['bsblogs_next_due']) || (int) $modSettings['bsblogs_next_due'] !== $next)
		updateSettings(array('bsblogs_next_due' => $next));
}

/**
 * Called once per entry, when it first becomes publicly visible.
 */
function BSBlogs_EntryWentLive($entry)
{
	global $smcFunc;

	// Claim the entry atomically, so two simultaneous requests never alert followers twice.
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsblogs_entries
		SET notified = {int:one}
		WHERE id_entry = {int:entry}
			AND notified = {int:zero}',
		array('one' => 1, 'zero' => 0, 'entry' => (int) $entry['id_entry'])
	);
	if ($smcFunc['db_affected_rows']() < 1)
		return;

	$blog = BSBlogs_LoadBlog((int) $entry['id_blog']);
	if (empty($blog) || $blog['status'] != 1)
		return;

	$followers = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_member
		FROM {db_prefix}bsblogs_follows
		WHERE id_blog = {int:blog}
			AND id_member != {int:author}',
		array('blog' => $blog['id_blog'], 'author' => (int) $entry['id_member'])
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$followers[] = (int) $row['id_member'];
	$smcFunc['db_free_result']($request);

	// Anyone mentioned hears about that rather than getting two alerts.
	$request = $smcFunc['db_query']('', '
		SELECT body
		FROM {db_prefix}bsblogs_entries
		WHERE id_entry = {int:entry}',
		array('entry' => (int) $entry['id_entry'])
	);
	list ($body) = $smcFunc['db_fetch_row']($request) ?: array('');
	$smcFunc['db_free_result']($request);
	$mentioned = BSBlogs_MentionedIn($body);
	if (!empty($mentioned))
	{
		BSBlogs_SendAlerts($mentioned, 'bsblog_mention', 'mentionentry', (int) $entry['id_entry'], $entry['subject'], '', (int) $entry['id_member']);
		$followers = array_diff($followers, $mentioned);
	}

	if (!empty($followers))
		BSBlogs_SendAlerts($followers, 'bsblog_entry', 'newentry', (int) $entry['id_entry'], $entry['subject'], '', (int) $entry['id_member']);

	call_integration_hook('integrate_bsblogs_entry_published', array($entry, $blog));
}

/**
 * Sends on-site alerts, honouring each member's alert preferences.
 */
function BSBlogs_SendAlerts($members, $pref, $action, $id_entry, $subject, $anchor = '', $sender = null)
{
	global $smcFunc, $sourcedir, $user_info, $scripturl;

	$members = array_unique(array_filter(array_map('intval', (array) $members)));
	if (empty($members))
		return;

	require_once($sourcedir . '/Subs-Notify.php');
	$prefs = getNotifyPrefs($members, $pref, true);

	$sender_id = $sender === null ? (int) $user_info['id'] : (int) $sender;
	$sender_name = $sender === null ? $user_info['name'] : '';
	if ($sender !== null && $sender_id)
	{
		$request = $smcFunc['db_query']('', '
			SELECT real_name
			FROM {db_prefix}members
			WHERE id_member = {int:id}',
			array('id' => $sender_id)
		);
		list ($sender_name) = $smcFunc['db_fetch_row']($request) ?: array('');
		$smcFunc['db_free_result']($request);
	}

	$url = $scripturl . '?action=blogs;entry=' . $id_entry . $anchor;
	censorText($subject);
	$extra = $smcFunc['json_encode'](array(
		'entry_link' => '<a href="' . $url . '">' . $subject . '</a>',
		'content_subject' => $subject,
		'content_link' => $url,
	));

	$rows = array();
	$alerted = array();
	$email = array();
	foreach ($members as $id_member)
	{
		if ($id_member == $sender_id)
			continue;
		$value = isset($prefs[$id_member][$pref]) ? (int) $prefs[$id_member][$pref] : 1;
		if ($value & 0x02)
			$email[] = $id_member;
		if (!($value & 0x01))
			continue;

		$rows[] = array(time(), $id_member, $sender_id, $sender_name, 'bsblog', $id_entry, $action, 0, $extra);
		$alerted[] = $id_member;
	}

	if (!empty($email))
		BSBlogs_SendEmails($email, $action, $subject, $url, $sender_name);

	if (empty($rows))
		return;

	$smcFunc['db_insert']('insert',
		'{db_prefix}user_alerts',
		array(
			'alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string',
			'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string',
		),
		$rows,
		array('id_alert')
	);

	updateMemberData($alerted, array('alerts' => '+'));
}

/** Emails for members who chose email in their alert preferences, each in the member's own language. Queued mail. */
function BSBlogs_SendEmails($members, $action, $subject, $url, $sender_name)
{
	global $smcFunc, $sourcedir, $txt, $mbname, $language, $user_info;

	loadLanguage('BSBlogs');
	if (!isset($txt['bsblogs_mail_subject_' . $action]))
		return;
	require_once($sourcedir . '/Subs-Post.php');

	$languages = array();
	$request = $smcFunc['db_query']('', '
		SELECT email_address, lngfile
		FROM {db_prefix}members
		WHERE id_member IN ({array_int:members})
			AND is_activated = {int:active}',
		array('members' => array_map('intval', $members), 'active' => 1)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		if (!empty($row['email_address']))
			$languages[empty($row['lngfile']) ? $language : $row['lngfile']][] = $row['email_address'];
	$smcFunc['db_free_result']($request);

	$current = !empty($user_info['language']) ? $user_info['language'] : $language;
	$plain_subject = un_htmlspecialchars($subject);
	foreach ($languages as $lang => $addresses)
	{
		if ($lang !== $current)
			loadLanguage('BSBlogs', $lang, false, true);
		sendmail(
			$addresses,
			sprintf($txt['bsblogs_mail_subject_' . $action], $plain_subject, un_htmlspecialchars($mbname)),
			sprintf($txt['bsblogs_mail_body_' . $action], un_htmlspecialchars((string) $sender_name), $plain_subject, $url),
			null, 'bsblog' . md5($url), false, 3
		);
		if ($lang !== $current)
			loadLanguage('BSBlogs', $current, false, true);
	}
}

/** Alerts about a whole blog: it was approved, or the member can now write in it. On-site only; each is a one-off. */
function BSBlogs_AlertAboutBlog($members, $blog, $action)
{
	global $smcFunc, $user_info;

	$members = array_diff(array_unique(array_filter(array_map('intval', (array) $members))), array((int) $user_info['id']));
	if (empty($members))
		return;

	$rows = array();
	foreach ($members as $id_member)
		$rows[] = array(time(), $id_member, (int) $user_info['id'], $user_info['name'], 'bsblog', (int) $blog['id_blog'], $action, 0, $smcFunc['json_encode'](array('content_subject' => $blog['title'])));

	$smcFunc['db_insert']('insert',
		'{db_prefix}user_alerts',
		array(
			'alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string',
			'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string',
		),
		$rows,
		array('id_alert')
	);
	updateMemberData($members, array('alerts' => '+'));
}

/**
 * Deletes entries, their comments and their alerts.
 */
function BSBlogs_DeleteEntries($ids)
{
	global $smcFunc;

	$ids = array_filter(array_map('intval', (array) $ids));
	if (empty($ids))
		return;

	call_integration_hook('integrate_bsblogs_entries_deleted', array($ids));

	foreach (array('bsblogs_comments', 'bsblogs_tags', 'bsblogs_entries') as $table)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}' . $table . '
			WHERE id_entry IN ({array_int:ids})',
			array('ids' => $ids)
		);
	BSBlogs_DeleteAlerts('content_id IN ({array_int:ids}) AND content_action NOT IN ({array_string:blog_alerts})', array('ids' => $ids, 'blog_alerts' => BSBlogs_BlogAlerts()));
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}user_likes
		WHERE content_type = {string:type}
			AND content_id IN ({array_int:ids})',
		array('type' => 'bsblog', 'ids' => $ids)
	);
}

/**
 * Deletes Blogs alerts matching $where and recounts the unread alert counter
 * of every member who had one of them unread, so no phantom counts remain.
 */
function BSBlogs_DeleteAlerts($where, $params)
{
	global $smcFunc;

	$params['bsb_type'] = 'bsblog';
	$members = array();
	$request = $smcFunc['db_query']('', '
		SELECT DISTINCT id_member
		FROM {db_prefix}user_alerts
		WHERE content_type = {string:bsb_type}
			AND is_read = 0
			AND ' . $where,
		$params
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$members[] = (int) $row['id_member'];
	$smcFunc['db_free_result']($request);

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}user_alerts
		WHERE content_type = {string:bsb_type}
			AND ' . $where,
		$params
	);

	foreach (array_chunk($members, 100) as $chunk)
	{
		$counts = array_fill_keys($chunk, 0);
		$request = $smcFunc['db_query']('', '
			SELECT id_member, COUNT(*) AS n
			FROM {db_prefix}user_alerts
			WHERE id_member IN ({array_int:members})
				AND is_read = 0
			GROUP BY id_member',
			array('members' => $chunk)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$counts[(int) $row['id_member']] = (int) $row['n'];
		$smcFunc['db_free_result']($request);

		foreach ($counts as $id_member => $n)
			updateMemberData($id_member, array('alerts' => $n));
	}
}

function BSBlogs_RecountEntry($id_entry)
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}bsblogs_comments
		WHERE id_entry = {int:entry}
			AND approved = {int:one}',
		array('entry' => (int) $id_entry, 'one' => 1)
	);
	list ($count) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsblogs_entries
		SET num_comments = {int:count}
		WHERE id_entry = {int:entry}',
		array('count' => (int) $count, 'entry' => (int) $id_entry)
	);
}

function BSBlogs_RecountBlog($id_blog)
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*), COALESCE(SUM(num_comments), 0), COALESCE(MAX(posted_time), 0)
		FROM {db_prefix}bsblogs_entries
		WHERE id_blog = {int:blog}
			AND status = {int:published}
			AND posted_time <= {int:now}',
		array('blog' => (int) $id_blog, 'published' => 1, 'now' => time())
	);
	list ($entries, $comments, $last) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsblogs_blogs
		SET num_entries = {int:entries}, num_comments = {int:comments}, last_entry_time = {int:last}
		WHERE id_blog = {int:blog}',
		array('entries' => (int) $entries, 'comments' => (int) $comments, 'last' => (int) $last, 'blog' => (int) $id_blog)
	);
}

function BSBlogs_RecountFollowers($id_blog)
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}bsblogs_follows
		WHERE id_blog = {int:blog}',
		array('blog' => (int) $id_blog)
	);
	list ($count) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsblogs_blogs
		SET num_followers = {int:count}
		WHERE id_blog = {int:blog}',
		array('count' => (int) $count, 'blog' => (int) $id_blog)
	);
}

function BSBlogs_VisibleWhere()
{
	// Leaving out blogs awaiting approval this way lets the database walk the newest entries first and stop,
	// rather than collect every blog's entries and sort them.
	return 'e.status = {int:bsb_published} AND e.posted_time <= {int:bsb_now} AND NOT EXISTS (SELECT 1 FROM {db_prefix}bsblogs_blogs AS wait WHERE wait.id_blog = e.id_blog AND wait.status = 0)';
}

function BSBlogs_VisibleParams()
{
	return array('bsb_published' => 1, 'bsb_now' => time());
}

function BSBlogs_EntryIsVisible($entry, $blog)
{
	return $entry['status'] == 1 && $entry['posted_time'] <= time() && in_array($blog['status'], array(1, 2));
}

function BSBlogs_Setting($key, $default, $min, $max)
{
	global $modSettings;

	$value = isset($modSettings[$key]) ? (int) $modSettings[$key] : $default;
	return max($min, min($max, $value ?: $default));
}

function BSBlogs_MemberBlogId($id_member = null)
{
	global $smcFunc, $user_info;
	static $cache = array();

	$id_member = $id_member === null ? (int) $user_info['id'] : (int) $id_member;
	if (empty($id_member))
		return 0;

	if (!isset($cache[$id_member]))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_blog
			FROM {db_prefix}bsblogs_blogs
			WHERE id_member = {int:mem}
			ORDER BY id_blog
			LIMIT 1',
			array('mem' => $id_member)
		);
		list ($id) = $smcFunc['db_fetch_row']($request) ?: array(0);
		$smcFunc['db_free_result']($request);
		$cache[$id_member] = (int) $id;
	}

	return $cache[$id_member];
}

function BSBlogs_LoadBlog($id_blog)
{
	global $smcFunc, $user_info;

	if (empty($id_blog))
		return array();

	$request = $smcFunc['db_query']('', '
		SELECT b.id_blog, b.id_member, b.title, b.description, b.status, b.is_featured, b.allow_comments,
			b.created, b.last_entry_time, b.num_entries, b.num_comments, b.num_followers, mem.real_name,
			COALESCE(ba.id_member, 0) AS is_author
		FROM {db_prefix}bsblogs_blogs AS b
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = b.id_member)
			LEFT JOIN {db_prefix}bsblogs_authors AS ba ON (ba.id_blog = b.id_blog AND ba.id_member = {int:me})
		WHERE b.id_blog = {int:blog}',
		array('blog' => (int) $id_blog, 'me' => (int) $user_info['id'])
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	return !empty($row) ? $row : array();
}

/** One entry with everything in it. Its blog comes from the same query: see BSBlogs_BlogOf(). */
function BSBlogs_LoadEntry($id_entry)
{
	global $smcFunc, $user_info;

	if (empty($id_entry))
		return array();

	$request = $smcFunc['db_query']('', '
		SELECT e.id_entry, e.id_blog, e.id_member, e.id_cat, e.subject, e.body, e.excerpt, e.num_words, e.cover_url, e.status, e.is_pinned,
			e.allow_comments, e.posted_time, e.modified_time, e.num_views, e.num_comments, e.notified,
			b.title AS blog_title, c.name AS cat_name, mem.real_name,
			b.id_member AS b_id_member, b.title AS b_title, b.description AS b_description, b.status AS b_status, b.is_featured AS b_is_featured,
			b.allow_comments AS b_allow_comments, b.created AS b_created, b.last_entry_time AS b_last_entry_time, b.num_entries AS b_num_entries,
			b.num_comments AS b_num_comments, b.num_followers AS b_num_followers, own.real_name AS b_real_name, COALESCE(ba.id_member, 0) AS b_is_author
		FROM {db_prefix}bsblogs_entries AS e
			INNER JOIN {db_prefix}bsblogs_blogs AS b ON (b.id_blog = e.id_blog)
			LEFT JOIN {db_prefix}bsblogs_categories AS c ON (c.id_cat = e.id_cat)
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = e.id_member)
			LEFT JOIN {db_prefix}members AS own ON (own.id_member = b.id_member)
			LEFT JOIN {db_prefix}bsblogs_authors AS ba ON (ba.id_blog = b.id_blog AND ba.id_member = {int:me})
		WHERE e.id_entry = {int:entry}',
		array('entry' => (int) $id_entry, 'me' => (int) $user_info['id'])
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	return !empty($row) ? $row : array();
}

/** The blog an entry from BSBlogs_LoadEntry() belongs to. */
function BSBlogs_BlogOf($entry)
{
	$blog = array('id_blog' => $entry['id_blog']);
	foreach ($entry as $key => $value)
		if (strpos($key, 'b_') === 0)
			$blog[substr($key, 2)] = $value;

	return $blog;
}

function BSBlogs_LoadComment($id_comment)
{
	global $smcFunc;

	if (empty($id_comment))
		return array();

	$request = $smcFunc['db_query']('', '
		SELECT id_comment, id_entry, id_member, poster_name, body, posted_time, modified_time, approved
		FROM {db_prefix}bsblogs_comments
		WHERE id_comment = {int:comment}',
		array('comment' => (int) $id_comment)
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	return !empty($row) ? $row : array();
}

function BSBlogs_GetCategories($id_blog)
{
	global $smcFunc;

	$cats = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_cat, name, cat_order
		FROM {db_prefix}bsblogs_categories
		WHERE id_blog = {int:blog}
		ORDER BY cat_order, name',
		array('blog' => (int) $id_blog)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$cats[$row['id_cat']] = array('id' => $row['id_cat'], 'name' => $row['name'], 'order' => $row['cat_order']);
	$smcFunc['db_free_result']($request);

	return $cats;
}

function BSBlogs_CountEntries($where, $params)
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}bsblogs_entries AS e
			LEFT JOIN {db_prefix}bsblogs_blogs AS b ON (b.id_blog = e.id_blog)
		WHERE ' . $where,
		$params
	);
	list ($total) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	return (int) $total;
}

/**
 * Entries for lists. The full text is only fetched for feeds; cards use the stored excerpt.
 */
function BSBlogs_GetEntries($where, $params, $start, $limit, $order = 'e.posted_time DESC', $with_html = false)
{
	global $smcFunc;

	$params['bsb_start'] = (int) $start;
	$params['bsb_limit'] = (int) $limit;

	$request = $smcFunc['db_query']('', '
		SELECT e.id_entry, e.id_blog, e.id_member, e.id_cat, e.subject, ' . ($with_html ? 'e.body, ' : '') . 'e.excerpt, e.num_words, e.cover_url, e.status, e.is_pinned,
			e.allow_comments, e.posted_time, e.modified_time, e.num_views, e.num_comments,
			b.title AS blog_title, c.name AS cat_name, mem.real_name
		FROM {db_prefix}bsblogs_entries AS e
			LEFT JOIN {db_prefix}bsblogs_blogs AS b ON (b.id_blog = e.id_blog)
			LEFT JOIN {db_prefix}bsblogs_categories AS c ON (c.id_cat = e.id_cat)
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = e.id_member)
		WHERE ' . $where . '
		ORDER BY ' . $order . '
		LIMIT {int:bsb_start}, {int:bsb_limit}',
		$params
	);
	$rows = $missing = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$rows[$row['id_entry']] = $row;
		if (empty($row['num_words']))
			$missing[] = (int) $row['id_entry'];
	}
	$smcFunc['db_free_result']($request);

	// Entries from before 1.2.0 get their excerpt the first time they are listed.
	if (!empty($missing))
		foreach (BSBlogs_FillExcerpts($missing) as $id => $excerpt)
			$rows[$id] = array_merge($rows[$id], $excerpt);

	$entries = array();
	foreach ($rows as $id => $row)
	{
		$entries[$id] = BSBlogs_FormatEntry($row);
		if ($with_html)
		{
			censorText($row['body']);
			$entries[$id]['body_html'] = parse_bbc($row['body'], true, 'bsblog' . $id . '-' . $row['modified_time']);
		}
	}

	return $entries;
}

/** The start of an entry as plain text, and how many words it has. */
function BSBlogs_MakeExcerpt($body)
{
	global $smcFunc;

	$plain = BSBlogs_PlainText($body);

	return array(
		'excerpt' => $smcFunc['substr']($plain, 0, 2000),
		'num_words' => max(1, $plain === '' ? 0 : count(preg_split('~\s+~u', $plain))),
	);
}

/**
 * Shortens a text at the end of a word where it can (some languages have no spaces).
 */
function BSBlogs_ShortenText($text, $len)
{
	global $smcFunc;

	if ($smcFunc['strlen']($text) <= $len)
		return $text;

	$cut = $smcFunc['substr']($text, 0, $len);
	$words = preg_replace('~\s+\S*$~u', '', $cut);

	return ($words !== null && $smcFunc['strlen']($words) > $len / 2 ? $words : $cut) . '...';
}

function BSBlogs_FillExcerpts($ids)
{
	global $smcFunc;

	$done = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_entry, body
		FROM {db_prefix}bsblogs_entries
		WHERE id_entry IN ({array_int:ids})',
		array('ids' => $ids)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$done[(int) $row['id_entry']] = BSBlogs_MakeExcerpt($row['body']);
	$smcFunc['db_free_result']($request);

	foreach ($done as $id => $excerpt)
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsblogs_entries
			SET excerpt = {string:excerpt}, num_words = {int:num_words}
			WHERE id_entry = {int:entry}',
			$excerpt + array('entry' => $id)
		);

	return $done;
}

/** Just titles and links, for sidebars and previous/next. */
function BSBlogs_GetTitles($where, $params, $limit, $order)
{
	global $smcFunc, $scripturl;

	$request = $smcFunc['db_query']('', '
		SELECT e.id_entry, e.subject, e.num_views
		FROM {db_prefix}bsblogs_entries AS e
			LEFT JOIN {db_prefix}bsblogs_blogs AS b ON (b.id_blog = e.id_blog)
		WHERE ' . $where . '
		ORDER BY ' . $order . '
		LIMIT {int:bsb_limit}',
		$params + array('bsb_limit' => (int) $limit)
	);
	$titles = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		censorText($row['subject']);
		$titles[] = array('subject' => $row['subject'], 'href' => $scripturl . '?action=blogs;entry=' . $row['id_entry'], 'views' => comma_format($row['num_views']));
	}
	$smcFunc['db_free_result']($request);

	return $titles;
}

function BSBlogs_FormatEntry($row)
{
	global $scripturl, $txt;

	if (empty($row['num_words']) && isset($row['body']))
		$row = array_merge($row, BSBlogs_MakeExcerpt($row['body']));

	$subject = $row['subject'];
	$plain = (string) $row['excerpt'];
	foreach (array('blog_title', 'cat_name') as $key)
		if (!empty($row[$key]))
			censorText($row[$key]);
	censorText($subject);
	censorText($plain);

	$len = BSBlogs_Setting('bsblogs_excerpt_length', 280, 40, 2000);

	return array(
		'id' => $row['id_entry'],
		'subject' => $subject,
		'href' => $scripturl . '?action=blogs;entry=' . $row['id_entry'],
		'excerpt' => BSBlogs_ShortenText($plain, $len),
		'cover' => BSBlogs_CoverUrl($row['cover_url']),
		'time' => timeformat($row['posted_time']),
		'timestamp' => (int) $row['posted_time'],
		'iso' => date('c', $row['posted_time']),
		'is_draft' => empty($row['status']),
		'is_scheduled' => !empty($row['status']) && $row['posted_time'] > time(),
		'is_pinned' => !empty($row['is_pinned']),
		'views' => comma_format($row['num_views']),
		'comments' => comma_format($row['num_comments']),
		'num_comments' => (int) $row['num_comments'],
		'reading_time' => max(1, (int) ceil($row['num_words'] / 200)),
		'blog' => array(
			'id' => $row['id_blog'],
			'title' => $row['blog_title'],
			'href' => $scripturl . '?action=blogs;blog=' . $row['id_blog'],
		),
		'author' => array(
			'id' => $row['id_member'],
			'name' => !empty($row['real_name']) ? $row['real_name'] : $txt['guest_title'],
			'href' => !empty($row['real_name']) ? $scripturl . '?action=profile;u=' . $row['id_member'] : '',
		),
		'category' => array(
			'id' => $row['id_cat'],
			'name' => !empty($row['cat_name']) ? $row['cat_name'] : '',
			'href' => !empty($row['cat_name']) ? $scripturl . '?action=blogs;blog=' . $row['id_blog'] . ';cat=' . $row['id_cat'] : '',
		),
	);
}

function BSBlogs_GetBlogs($where, $params, $start, $limit, $order)
{
	global $smcFunc;

	$params['bsb_start'] = (int) $start;
	$params['bsb_limit'] = (int) $limit;

	$request = $smcFunc['db_query']('', '
		SELECT b.id_blog, b.id_member, b.title, b.description, b.status, b.is_featured, b.allow_comments,
			b.created, b.last_entry_time, b.num_entries, b.num_comments, b.num_followers, mem.real_name
		FROM {db_prefix}bsblogs_blogs AS b
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = b.id_member)
		WHERE ' . $where . '
		ORDER BY ' . $order . '
		LIMIT {int:bsb_start}, {int:bsb_limit}',
		$params
	);
	$blogs = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$blogs[$row['id_blog']] = BSBlogs_FormatBlog($row);
	$smcFunc['db_free_result']($request);

	return $blogs;
}

function BSBlogs_FormatBlog($row)
{
	global $scripturl, $txt, $context;

	$sess = ';' . $context['session_var'] . '=' . $context['session_id'];

	$title = $row['title'];
	$description = $row['description'];
	censorText($title);
	censorText($description);

	return array(
		'id' => $row['id_blog'],
		'title' => $title,
		'description' => nl2br($description),
		// As typed, for editing.
		'raw_title' => $row['title'],
		'raw_description' => $row['description'],
		'href' => $scripturl . '?action=blogs;blog=' . $row['id_blog'],
		'status' => (int) $row['status'],
		'is_pending' => $row['status'] == 0,
		'is_locked' => $row['status'] == 2,
		'is_featured' => !empty($row['is_featured']),
		'allow_comments' => !empty($row['allow_comments']),
		'created' => timeformat($row['created']),
		'last_entry' => !empty($row['last_entry_time']) ? timeformat($row['last_entry_time']) : '',
		'entries' => comma_format($row['num_entries']),
		'comments' => comma_format($row['num_comments']),
		'followers' => comma_format($row['num_followers']),
		'initial' => BSBlogs_Initial($title),
		'owner' => array(
			'id' => $row['id_member'],
			'name' => !empty($row['real_name']) ? $row['real_name'] : $txt['guest_title'],
			'href' => !empty($row['real_name']) ? $scripturl . '?action=profile;u=' . $row['id_member'] : '',
		),
		'post_href' => $scripturl . '?action=blogs;sa=post;blog=' . $row['id_blog'],
		'settings_href' => $scripturl . '?action=blogs;sa=settings;blog=' . $row['id_blog'],
		'follow_href' => $scripturl . '?action=blogs;sa=follow;blog=' . $row['id_blog'] . $sess,
	);
}

function BSBlogs_Initial($title)
{
	global $smcFunc;

	$plain = un_htmlspecialchars($title);
	$first = $smcFunc['substr']($plain, 0, 1);
	return $smcFunc['htmlspecialchars']($smcFunc['strtoupper']($first));
}

function BSBlogs_PlainText($body, $cache_id = '')
{
	$text = parse_bbc($body, false, $cache_id);
	$text = preg_replace('~<br\s*/?>|</(p|div|li|h\d|blockquote)>~i', ' ', $text);
	$text = strip_tags($text);
	$text = preg_replace('~\s+~u', ' ', $text);

	return trim($text);
}

function BSBlogs_CoverUrl($url)
{
	global $modSettings, $smcFunc;

	if ($url === '' || $url === null || empty($modSettings['bsblogs_allow_cover']))
		return '';

	if (function_exists('get_proxied_url'))
		$url = get_proxied_url($url);

	// This goes inside url('...') in a style attribute, so nothing may close the quotes or brackets.
	$url = strtr($url, array("'" => '%27', '"' => '%22', '(' => '%28', ')' => '%29', '\\' => '%5C', ' ' => '%20', "\r" => '', "\n" => ''));

	return $smcFunc['htmlspecialchars']($url, ENT_QUOTES);
}

function BSBlogs_IsFollowing($id_blog)
{
	global $smcFunc, $user_info;

	if ($user_info['is_guest'])
		return false;

	$request = $smcFunc['db_query']('', '
		SELECT 1
		FROM {db_prefix}bsblogs_follows
		WHERE id_blog = {int:blog}
			AND id_member = {int:me}',
		array('blog' => (int) $id_blog, 'me' => $user_info['id'])
	);
	$following = $smcFunc['db_num_rows']($request) > 0;
	$smcFunc['db_free_result']($request);

	return $following;
}

/** Owner, co-author or blog moderator: can see drafts, scheduled and pending content. */
function BSBlogs_CanSeeAll($blog)
{
	global $user_info;

	return allowedTo('bsblog_moderate') || (!$user_info['is_guest'] && ($blog['id_member'] == $user_info['id'] || !empty($blog['is_author'])));
}

/**
 * SMF's own test for members who may read but not post: banned from posting, or muted by a warning.
 * For things allowed by role or ownership, which integrate_post_ban_permissions can't take away.
 */
function BSBlogs_PostingBanned()
{
	global $user_info, $modSettings;

	return empty($user_info['is_admin'])
		&& (isset($_SESSION['ban']['cannot_post']) || (!empty($modSettings['warning_mute']) && $modSettings['warning_mute'] <= $user_info['warning']));
}

/** Can write in this blog. Locked blogs are moderator-only. */
function BSBlogs_CanPost($blog)
{
	return BSBlogs_CanManageSettings($blog) || (!empty($blog['is_author']) && !BSBlogs_PostingBanned() && in_array($blog['status'], array(0, 1)));
}

/** Can edit or delete this entry. Co-authors look after their own, the blog's owner after all of them. */
function BSBlogs_CanEditEntry($entry, $blog)
{
	global $user_info;

	return BSBlogs_CanManageSettings($blog) || (BSBlogs_CanPost($blog) && $entry['id_member'] == $user_info['id']);
}

function BSBlogs_CanManageSettings($blog)
{
	global $user_info;

	if (allowedTo('bsblog_moderate'))
		return true;

	return !$user_info['is_guest']
		&& $blog['id_member'] == $user_info['id']
		&& allowedTo('bsblog_create')
		&& in_array($blog['status'], array(0, 1));
}

/** Blog owners moderate comments on their own blog. */
function BSBlogs_CanModerateComments($blog)
{
	global $user_info;

	return allowedTo('bsblog_moderate') || (!$user_info['is_guest'] && $blog['id_member'] == $user_info['id']);
}

function BSBlogs_CanComment($entry, $blog, $visible)
{
	global $user_info, $modSettings;

	return $visible
		&& !$user_info['is_guest']
		&& !empty($modSettings['bsblogs_comments_enabled'])
		&& allowedTo('bsblog_comment')
		&& !empty($entry['allow_comments'])
		&& !empty($blog['allow_comments'])
		&& $blog['status'] == 1;
}

function BSBlogs_CreateBlog($id_member, $title, $desc, $status, $featured = 0)
{
	global $smcFunc;

	$id_blog = $smcFunc['db_insert']('insert',
		'{db_prefix}bsblogs_blogs',
		array(
			'id_member' => 'int', 'title' => 'string-255', 'description' => 'string', 'status' => 'int', 'is_featured' => 'int',
			'allow_comments' => 'int', 'created' => 'int', 'last_entry_time' => 'int', 'num_entries' => 'int', 'num_comments' => 'int', 'num_followers' => 'int',
		),
		array((int) $id_member, $title, $desc, (int) $status, (int) $featured, 1, time(), 0, 0, 0, 0),
		array('id_blog'),
		1
	);

	call_integration_hook('integrate_bsblogs_blog_created', array($id_blog, $id_member, $status));

	return $id_blog;
}

function BSBlogs_LikeCheck($content)
{
	global $user_info, $modSettings;

	$entry = BSBlogs_LoadEntry((int) $content);
	$blog = !empty($entry) ? BSBlogs_BlogOf($entry) : array();
	$visible = !empty($entry) && !empty($blog) && BSBlogs_EntryIsVisible($entry, $blog) && allowedTo('bsblog_view');

	if (!$visible || empty($modSettings['bsblogs_likes']))
		$can_like = 'cannot_like_content';
	elseif ($entry['id_member'] == $user_info['id'])
		$can_like = 'cannot_like_content';
	else
		$can_like = allowedTo('likes_like') ? true : 'cannot_like_content';

	return array(
		'type' => 'bsblog',
		'can_see' => $visible,
		'can_like' => $can_like,
		'redirect' => 'action=blogs;entry=' . (int) $content . '#bsb_likes',
		'flush_cache' => '',
	);
}

/** Like count, whether the viewer likes the entry, and the toggle link. */
function BSBlogs_LikeInfo($entry)
{
	global $smcFunc, $modSettings, $user_info, $scripturl, $context;

	if (empty($modSettings['bsblogs_likes']) || empty($modSettings['enable_likes']))
		return null;

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*), COALESCE(SUM(CASE WHEN id_member = {int:me} THEN 1 ELSE 0 END), 0)
		FROM {db_prefix}user_likes
		WHERE content_type = {string:type}
			AND content_id = {int:entry}',
		array('type' => 'bsblog', 'entry' => (int) $entry['id_entry'], 'me' => (int) $user_info['id'])
	);
	list ($count, $mine) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	$count = (int) $count;
	$mine = !$user_info['is_guest'] && $mine > 0;

	$can = !$user_info['is_guest'] && allowedTo('likes_like') && $entry['id_member'] != $user_info['id'];

	return array(
		'count' => $count,
		'mine' => $mine,
		'can_like' => $can,
		'href' => $can ? $scripturl . '?action=likes;sa=like;ltype=bsblog;like=' . (int) $entry['id_entry'] . ';' . $context['session_var'] . '=' . $context['session_id'] : '',
	);
}

/**
 * Shorten encoded text to a number of characters, and further if it still wouldn't fit its column.
 * An emoji or a quote takes up several places once it is encoded.
 */
function BSBlogs_Fit($text, $chars, $column = 255)
{
	global $smcFunc;

	$text = $smcFunc['substr']($text, 0, $chars);
	while (strlen(preg_replace('~[\x80-\xBF]~', '', $text)) > $column)
		$text = $smcFunc['substr']($text, 0, $smcFunc['strlen']($text) - 1);

	return $text;
}

/** One line of posted text, encoded and fitted to its column. */
function BSBlogs_PostedLine($value, $chars, $column = 255)
{
	global $smcFunc;

	if (!is_string($value))
		return '';

	return BSBlogs_Fit($smcFunc['htmlspecialchars'](trim(strtr($value, array("\r" => '', "\n" => ' ', "\t" => ' '))), ENT_QUOTES), $chars, $column);
}

/** Turn @names into SMF's member tags, for those allowed to mention people. */
function BSBlogs_AddMentions($body)
{
	global $modSettings, $sourcedir;

	if (empty($modSettings['enable_mentions']) || !allowedTo('mention'))
		return $body;

	require_once($sourcedir . '/Mentions.php');
	$members = Mentions::getMentionedMembers($body);

	return empty($members) ? $body : Mentions::getBody($body, $members);
}

/** IDs of the members mentioned in stored text. */
function BSBlogs_MentionedIn($body)
{
	global $modSettings;

	if (empty($modSettings['enable_mentions']) || !preg_match_all('~\[member=(\d+)\]~', (string) $body, $matches))
		return array();

	return array_values(array_unique(array_map('intval', $matches[1])));
}

/** Link to one comment, whichever page it is on. */
function BSBlogs_CommentAnchor($id_comment)
{
	return ';c=' . (int) $id_comment . '#c' . (int) $id_comment;
}

/** Members who can write in a blog as well as its owner. */
function BSBlogs_GetAuthors($id_blog)
{
	global $smcFunc, $scripturl;

	$authors = array();
	$request = $smcFunc['db_query']('', '
		SELECT ba.id_member, mem.real_name
		FROM {db_prefix}bsblogs_authors AS ba
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = ba.id_member)
		WHERE ba.id_blog = {int:blog}
		ORDER BY mem.real_name',
		array('blog' => (int) $id_blog)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$authors[(int) $row['id_member']] = array('id' => (int) $row['id_member'], 'name' => $row['real_name'], 'href' => $scripturl . '?action=profile;u=' . $row['id_member']);
	$smcFunc['db_free_result']($request);

	return $authors;
}

/** An entry's tags, already encoded. */
function BSBlogs_GetTags($id_entry)
{
	global $smcFunc;

	$tags = array();
	$request = $smcFunc['db_query']('', '
		SELECT tag
		FROM {db_prefix}bsblogs_tags
		WHERE id_entry = {int:entry}
		ORDER BY tag',
		array('entry' => (int) $id_entry)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$tags[] = $row['tag'];
	$smcFunc['db_free_result']($request);

	return $tags;
}

/** Clean a comma separated list of tags: lower case, no repeats, ten at most. */
function BSBlogs_ParseTags($value)
{
	global $smcFunc;

	$tags = array();
	foreach (explode(',', is_string($value) ? $value : '') as $tag)
	{
		$tag = BSBlogs_PostedLine($smcFunc['strtolower'](ltrim(trim($tag), '#')), 40, 100);
		if ($tag !== '' && count($tags) < 10)
			$tags[$tag] = $tag;
	}

	return array_values($tags);
}

function BSBlogs_SaveTags($id_entry, $tags)
{
	global $smcFunc;

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bsblogs_tags
		WHERE id_entry = {int:entry}',
		array('entry' => (int) $id_entry)
	);
	$rows = array();
	foreach ($tags as $tag)
		$rows[] = array((int) $id_entry, $tag);
	if (!empty($rows))
		$smcFunc['db_insert']('ignore', '{db_prefix}bsblogs_tags', array('id_entry' => 'int', 'tag' => 'string-100'), $rows, array('id_entry', 'tag'));
}

function BSBlogs_TagHref($tag)
{
	global $scripturl;

	return $scripturl . '?action=blogs;tag=' . rawurlencode(un_htmlspecialchars($tag));
}

function BSBlogs_ForgetMembers($users)
{
	global $smcFunc;

	$users = array_filter(array_map('intval', (array) $users));
	if (empty($users))
		return;

	$blogs = array();
	$request = $smcFunc['db_query']('', '
		SELECT DISTINCT id_blog
		FROM {db_prefix}bsblogs_follows
		WHERE id_member IN ({array_int:users})',
		array('users' => $users)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$blogs[] = (int) $row['id_blog'];
	$smcFunc['db_free_result']($request);

	foreach (array('bsblogs_follows', 'bsblogs_authors') as $table)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}' . $table . '
			WHERE id_member IN ({array_int:users})',
			array('users' => $users)
		);

	foreach ($blogs as $id_blog)
		BSBlogs_RecountFollowers($id_blog);
}

/** Whether what this member writes in a comment has to be checked first. */
function BSBlogs_CommentNeedsApproval($blog)
{
	global $modSettings, $user_info;

	if (BSBlogs_CanModerateComments($blog))
		return false;

	$mode = (int) ($modSettings['bsblogs_comment_approval'] ?? 0);
	return $mode == 1 || ($mode == 2 && $user_info['posts'] < (int) ($modSettings['bsblogs_comment_approval_posts'] ?? 0));
}
