<?php
/**
 * Blogs Pro for SMF 2.1 - pages
 *
 * @package BoredSkull:Blogs
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/BSBlogs-Core.php');

function BSBlogs_Main()
{
	global $context, $modSettings, $txt, $scripturl;

	loadLanguage('BSBlogs');

	if (empty($modSettings['bsblogs_enabled']))
		fatal_lang_error('bsblogs_disabled', false);

	isAllowedTo('bsblog_view');

	loadTemplate('BSBlogs');
	loadCSSFile('bsblogs.css', array('minimize' => true), 'smf_bsblogs');

	BSBlogs_ProcessDue();

	$context['linktree'][] = array(
		'url' => $scripturl . '?action=blogs',
		'name' => $txt['bsblogs_title'],
	);

	$context['bsblogs_can_moderate'] = allowedTo('bsblog_moderate');
	$context['bsblogs_can_create'] = !$context['user']['is_guest'] && allowedTo('bsblog_create');

	$subActions = array(
		'index' => 'BSBlogs_Index',
		'following' => 'BSBlogs_Index',
		'directory' => 'BSBlogs_Directory',
		'view' => 'BSBlogs_ViewBlog',
		'entry' => 'BSBlogs_ViewEntry',
		'post' => 'BSBlogs_PostEntry',
		'save' => 'BSBlogs_SaveEntry',
		'delete' => 'BSBlogs_DeleteEntry',
		'comment' => 'BSBlogs_SaveComment',
		'editcomment' => 'BSBlogs_EditComment',
		'deletecomment' => 'BSBlogs_DeleteComment',
		'approvecomment' => 'BSBlogs_ApproveComment',
		'myblog' => 'BSBlogs_MyBlog',
		'settings' => 'BSBlogs_BlogSettings',
		'follow' => 'BSBlogs_Follow',
		'feed' => 'BSBlogs_Feed',
		'pending' => 'BSBlogs_PendingComments',
	);

	if (isset($_REQUEST['sa'], $subActions[$_REQUEST['sa']]))
		$sa = $_REQUEST['sa'];
	elseif (!empty($_REQUEST['entry']))
		$sa = 'entry';
	elseif (!empty($_REQUEST['blog']))
		$sa = 'view';
	else
		$sa = 'index';

	call_integration_hook('integrate_bsblogs_actions', array(&$subActions, &$sa));

	$context['bsblogs_sa'] = $sa;
	call_helper($subActions[$sa]);
}

function BSBlogs_Index()
{
	global $context, $txt, $scripturl, $smcFunc, $user_info, $modSettings;

	$per = BSBlogs_Setting('bsblogs_entries_per_page', 12, 1, 100);
	$where = BSBlogs_VisibleWhere();
	$params = BSBlogs_VisibleParams();
	$base = $scripturl . '?action=blogs';

	$context['bsblogs_my_blog'] = BSBlogs_MemberBlogId();
	$narrowed = false;

	// Entries from the blogs this member follows.
	$context['bsblogs_heading'] = $txt['bsblogs_title'];
	$following = $context['bsblogs_sa'] === 'following';
	if ($following)
	{
		is_not_guest();
		$where .= ' AND e.id_blog IN (SELECT id_blog FROM {db_prefix}bsblogs_follows WHERE id_member = {int:me})';
		$params['me'] = $user_info['id'];
		$base .= ';sa=following';
		$narrowed = true;
		$context['bsblogs_heading'] = $txt['bsblogs_following'];
		$context['linktree'][] = array('url' => $base, 'name' => $txt['bsblogs_following']);
	}

	// Entries with one tag.
	$context['bsblogs_tag'] = '';
	if (isset($_REQUEST['tag']) && is_string($_REQUEST['tag']) && $_REQUEST['tag'] !== '')
	{
		$tags = BSBlogs_ParseTags($_REQUEST['tag']);
		$tag = empty($tags) ? '' : $tags[0];
		$where .= ' AND e.id_entry IN (SELECT id_entry FROM {db_prefix}bsblogs_tags WHERE tag = {string:tag})';
		$params['tag'] = $tag;
		$base .= ';tag=' . rawurlencode(un_htmlspecialchars($tag));
		$narrowed = true;
		$context['bsblogs_tag'] = $tag;
	}

	$context['bsblogs_search'] = '';
	if (isset($_REQUEST['q']) && is_string($_REQUEST['q']))
	{
		$search = trim($smcFunc['htmlspecialchars']($_REQUEST['q'], ENT_QUOTES));
		if ($smcFunc['strlen']($search) >= 2)
		{
			// MySQL ignores capitals by itself. PostgreSQL has to be told.
			$where .= !empty($smcFunc['db_case_sensitive'])
				? ' AND (LOWER(e.subject) LIKE LOWER({string:search}) OR LOWER(e.body) LIKE LOWER({string:search}))'
				: ' AND (e.subject LIKE {string:search} OR e.body LIKE {string:search})';
			$narrowed = true;
			$params['search'] = '%' . strtr($search, array('%' => '\%', '_' => '\_', '\\' => '\\\\')) . '%';
			$base .= ';q=' . urlencode($_REQUEST['q']);
			$context['bsblogs_search'] = $search;
		}
	}

	$total = $narrowed ? BSBlogs_CountEntries($where, $params) : BSBlogs_TotalEntries();
	$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
	$context['page_index'] = constructPageIndex($base, $start, $total, $per);
	$context['bsblogs_total'] = $total;
	$context['bsblogs_entries'] = BSBlogs_GetEntries($where, $params, $start, $per);

	// Featured blogs on the first page only.
	$context['bsblogs_featured'] = array();
	if ($start == 0 && !$narrowed)
		$context['bsblogs_featured'] = BSBlogs_GetBlogs('b.is_featured = {int:one} AND b.status IN (1, 2)', array('one' => 1), 0, 4, 'b.last_entry_time DESC');

	$context['bsblogs_sidebar_blogs'] = BSBlogs_GetBlogs('b.status IN (1, 2) AND b.num_entries > {int:zero}', array('zero' => 0), 0, 8, 'b.last_entry_time DESC');

	// Most read in the last three months.
	$context['bsblogs_popular'] = cache_get_data('bsblogs_popular', 600);
	if ($context['bsblogs_popular'] === null)
	{
		$context['bsblogs_popular'] = BSBlogs_GetTitles(BSBlogs_VisibleWhere() . ' AND e.posted_time > {int:since} AND e.num_views > 0', BSBlogs_VisibleParams() + array('since' => time() - 7776000), 5, 'e.num_views DESC, e.id_entry DESC');
		cache_put_data('bsblogs_popular', $context['bsblogs_popular'], 600);
	}

	$context['page_title'] = $context['bsblogs_tag'] !== '' ? sprintf($txt['bsblogs_tagged'], $context['bsblogs_tag']) : $context['bsblogs_heading'];
	$context['sub_template'] = 'bsblogs_index';
	$context['bsblogs_feed_url'] = !empty($modSettings['bsblogs_rss']) ? $scripturl . '?action=blogs;sa=feed' : '';
	BSBlogs_AddFeedLink($context['bsblogs_feed_url'], $txt['bsblogs_title']);
}

function BSBlogs_Directory()
{
	global $context, $txt, $scripturl, $smcFunc;

	$context['bsblogs_my_blog'] = BSBlogs_MemberBlogId();
	$sorts = array(
		'recent' => 'b.last_entry_time DESC',
		'entries' => 'b.num_entries DESC',
		'followers' => 'b.num_followers DESC',
		'title' => 'b.title ASC',
		'new' => 'b.created DESC',
	);
	$sort = isset($_REQUEST['sort'], $sorts[$_REQUEST['sort']]) ? $_REQUEST['sort'] : 'recent';
	$context['bsblogs_sort'] = $sort;
	$context['bsblogs_sorts'] = array_keys($sorts);

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}bsblogs_blogs AS b
		WHERE b.status IN (1, 2)',
		array()
	);
	list ($total) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$per = 24;
	$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
	$context['page_index'] = constructPageIndex($scripturl . '?action=blogs;sa=directory;sort=' . $sort, $start, (int) $total, $per);
	$context['bsblogs_blogs'] = BSBlogs_GetBlogs('b.status IN (1, 2)', array(), $start, $per, $sorts[$sort] . ', b.id_blog DESC');

	$context['linktree'][] = array(
		'url' => $scripturl . '?action=blogs;sa=directory',
		'name' => $txt['bsblogs_directory'],
	);
	$context['page_title'] = $txt['bsblogs_directory'];
	$context['sub_template'] = 'bsblogs_directory';
}

function BSBlogs_ViewBlog()
{
	global $context, $txt, $scripturl, $smcFunc, $user_info, $modSettings, $memberContext;

	$blog = BSBlogs_LoadBlog(isset($_REQUEST['blog']) ? (int) $_REQUEST['blog'] : 0);
	if (empty($blog))
		fatal_lang_error('bsblogs_no_blog', false);

	$title = $blog['title'];
	censorText($title);
	$can_see_all = BSBlogs_CanSeeAll($blog);
	if ($blog['status'] == 0 && !$can_see_all)
		fatal_lang_error('bsblogs_no_blog', false);

	$context['bsblogs_blog'] = BSBlogs_FormatBlog($blog);
	$context['bsblogs_can_post'] = BSBlogs_CanPost($blog);
	$context['bsblogs_can_manage'] = BSBlogs_CanManageSettings($blog);
	$context['bsblogs_is_following'] = BSBlogs_IsFollowing($blog['id_blog']);

	// Owner avatar.
	$context['bsblogs_blog']['owner']['avatar'] = '';
	if (!empty($blog['id_member']) && loadMemberData(array($blog['id_member'])) && loadMemberContext($blog['id_member']))
		$context['bsblogs_blog']['owner']['avatar'] = $memberContext[$blog['id_member']]['avatar']['href'] ?? '';

	// Entry filter.
	$base = $scripturl . '?action=blogs;blog=' . $blog['id_blog'];
	if ($can_see_all)
	{
		$where = 'e.id_blog = {int:blog}';
		$params = array('blog' => $blog['id_blog']);
	}
	else
	{
		$where = BSBlogs_VisibleWhere() . ' AND e.id_blog = {int:blog}';
		$params = array_merge(BSBlogs_VisibleParams(), array('blog' => $blog['id_blog']));
	}

	$context['bsblogs_cat'] = 0;
	if (!empty($_REQUEST['cat']))
	{
		$where .= ' AND e.id_cat = {int:cat}';
		$params['cat'] = (int) $_REQUEST['cat'];
		$context['bsblogs_cat'] = (int) $_REQUEST['cat'];
		$base .= ';cat=' . (int) $_REQUEST['cat'];
	}

	// One month, in the reader's own time zone.
	$context['bsblogs_month'] = '';
	if (isset($_REQUEST['month']) && is_string($_REQUEST['month']) && preg_match('~^\d{4}-(0[1-9]|1[0-2])$~D', $_REQUEST['month']))
	{
		$month = new DateTime($_REQUEST['month'] . '-01 00:00:00', BSBlogs_UserTimezone());
		$params['from'] = $month->getTimestamp();
		$params['until'] = $month->modify('+1 month')->getTimestamp();
		$where .= ' AND e.posted_time >= {int:from} AND e.posted_time < {int:until}';
		$context['bsblogs_month'] = $_REQUEST['month'];
		$base .= ';month=' . $_REQUEST['month'];
	}

	$per = BSBlogs_Setting('bsblogs_entries_per_page', 12, 1, 100);
	$total = BSBlogs_CountEntries($where, $params);
	$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
	$context['page_index'] = constructPageIndex($base, $start, $total, $per);
	$context['bsblogs_entries'] = BSBlogs_GetEntries($where, $params, $start, $per, 'e.is_pinned DESC, e.posted_time DESC');

	// Categories with visible counts.
	$context['bsblogs_categories'] = array();
	$request = $smcFunc['db_query']('', '
		SELECT c.id_cat, c.name, COUNT(e.id_entry) AS num
		FROM {db_prefix}bsblogs_categories AS c
			LEFT JOIN {db_prefix}bsblogs_entries AS e ON (e.id_cat = c.id_cat AND e.status = {int:published} AND e.posted_time <= {int:now})
		WHERE c.id_blog = {int:blog}
		GROUP BY c.id_cat, c.name, c.cat_order
		ORDER BY c.cat_order, c.name',
		array('blog' => $blog['id_blog'], 'published' => 1, 'now' => time())
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$context['bsblogs_categories'][] = array(
			'id' => $row['id_cat'],
			'name' => BSBlogs_Censored($row['name']),
			'count' => $row['num'],
			'href' => $scripturl . '?action=blogs;blog=' . $blog['id_blog'] . ';cat=' . $row['id_cat'],
			'selected' => $context['bsblogs_cat'] == $row['id_cat'],
		);
	$smcFunc['db_free_result']($request);

	$context['bsblogs_archive'] = $blog['num_entries'] > $per ? BSBlogs_Archive($blog['id_blog']) : array();
	$context['bsblogs_authors'] = BSBlogs_GetAuthors($blog['id_blog']);

	$context['bsblogs_feed_url'] = !empty($modSettings['bsblogs_rss']) ? $scripturl . '?action=blogs;sa=feed;blog=' . $blog['id_blog'] : '';
	BSBlogs_AddFeedLink($context['bsblogs_feed_url'], $title);

	$context['bsblogs_pending_count'] = 0;
	if (BSBlogs_CanModerateComments($blog))
	{
		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*)
			FROM {db_prefix}bsblogs_comments AS cm
				INNER JOIN {db_prefix}bsblogs_entries AS e ON (e.id_entry = cm.id_entry)
			WHERE e.id_blog = {int:blog}
				AND cm.approved = {int:zero}',
			array('blog' => $blog['id_blog'], 'zero' => 0)
		);
		list ($context['bsblogs_pending_count']) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		$context['bsblogs_pending_count'] = (int) $context['bsblogs_pending_count'];
	}

	$context['linktree'][] = array(
		'url' => $scripturl . '?action=blogs;blog=' . $blog['id_blog'],
		'name' => $title,
	);
	$context['page_title'] = $title;
	$context['canonical_url'] = $scripturl . '?action=blogs;blog=' . $blog['id_blog'];
	$context['sub_template'] = 'bsblogs_view_blog';
}

function BSBlogs_ViewEntry()
{
	global $context, $txt, $scripturl, $smcFunc, $user_info, $modSettings, $memberContext;

	$entry = BSBlogs_LoadEntry(isset($_REQUEST['entry']) ? (int) $_REQUEST['entry'] : 0);
	if (empty($entry))
		fatal_lang_error('bsblogs_no_entry', false);

	$blog = BSBlogs_BlogOf($entry);
	$can_see_all = BSBlogs_CanSeeAll($blog);
	$visible = BSBlogs_EntryIsVisible($entry, $blog);
	if (!$visible && !$can_see_all)
		fatal_lang_error('bsblogs_no_entry', false);

	// Count a view once per session, and never for the author or for robots.
	if ($visible && empty($user_info['possibly_robot']) && !isBrowser('possibly_robot') && $entry['id_member'] != $user_info['id'] && empty($_SESSION['bsblogs_viewed'][$entry['id_entry']]))
	{
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsblogs_entries
			SET num_views = num_views + 1
			WHERE id_entry = {int:entry}',
			array('entry' => $entry['id_entry'])
		);
		$_SESSION['bsblogs_viewed'][$entry['id_entry']] = true;
		$entry['num_views']++;
	}

	$formatted = BSBlogs_FormatEntry($entry);
	$body = $entry['body'];
	censorText($body);
	$formatted['body'] = parse_bbc($body, true, 'bsblog' . $entry['id_entry'] . '-' . $entry['modified_time']);
	$formatted['modified'] = !empty($entry['modified_time']) && $entry['modified_time'] > $entry['posted_time'] + 60 ? timeformat($entry['modified_time']) : '';
	$formatted['can_edit'] = BSBlogs_CanEditEntry($entry, $blog);
	$formatted['edit_href'] = $scripturl . '?action=blogs;sa=post;entry=' . $entry['id_entry'];
	$formatted['delete_href'] = $scripturl . '?action=blogs;sa=delete;entry=' . $entry['id_entry'] . ';' . $context['session_var'] . '=' . $context['session_id'];
	$formatted['tags'] = array();
	foreach (BSBlogs_GetTags($entry['id_entry']) as $tag)
		$formatted['tags'][] = array('name' => BSBlogs_Censored($tag), 'href' => BSBlogs_TagHref($tag));
	$context['bsblogs_entry'] = $formatted;
	$context['bsblogs_blog'] = BSBlogs_FormatBlog($blog);
	$context['bsblogs_is_following'] = $blog['id_member'] != $user_info['id'] && BSBlogs_IsFollowing($blog['id_blog']);

	// Previous / next within the blog.
	$context['bsblogs_prev'] = $context['bsblogs_next'] = null;
	if ($visible)
	{
		foreach (array('prev' => array('<', 'DESC'), 'next' => array('>', 'ASC')) as $key => $dir)
		{
			$list = BSBlogs_GetTitles(
				BSBlogs_VisibleWhere() . ' AND e.id_blog = {int:blog} AND e.posted_time ' . $dir[0] . ' {int:pt}',
				BSBlogs_VisibleParams() + array('blog' => $blog['id_blog'], 'pt' => $entry['posted_time']),
				1, 'e.posted_time ' . $dir[1]
			);
			$context['bsblogs_' . $key] = !empty($list) ? $list[0] : null;
		}
	}

	// Related entries: the same category first, then the rest of the blog.
	$context['bsblogs_related'] = array();
	if (!empty($modSettings['bsblogs_related']) && $visible && $blog['num_entries'] > 1)
		$context['bsblogs_related'] = BSBlogs_GetEntries(
			BSBlogs_VisibleWhere() . ' AND e.id_blog = {int:blog} AND e.id_entry != {int:self}',
			BSBlogs_VisibleParams() + array('blog' => $blog['id_blog'], 'self' => $entry['id_entry'], 'cat' => $entry['id_cat']),
			0, 3, 'CASE WHEN e.id_cat = {int:cat} AND e.id_cat > 0 THEN 0 ELSE 1 END, e.posted_time DESC'
		);

	// Comments.
	$context['bsblogs_can_mod_comments'] = BSBlogs_CanModerateComments($blog);
	$comment_where = 'cm.id_entry = {int:entry}';
	$comment_params = array('entry' => $entry['id_entry']);
	if (!$context['bsblogs_can_mod_comments'])
	{
		$comment_where .= ' AND (cm.approved = {int:one}' . (!$user_info['is_guest'] ? ' OR cm.id_member = {int:me}' : '') . ')';
		$comment_params['one'] = 1;
		$comment_params['me'] = $user_info['id'];
	}

	// Guests only see approved comments, and those are already counted.
	$num_comments = (int) $entry['num_comments'];
	if (!$user_info['is_guest'])
	{
		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*)
			FROM {db_prefix}bsblogs_comments AS cm
			WHERE ' . $comment_where,
			$comment_params
		);
		list ($num_comments) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
	}

	$per = BSBlogs_Setting('bsblogs_comments_per_page', 20, 1, 200);
	$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
	// A link to one comment opens the page it is on.
	if (!empty($_REQUEST['c']))
	{
		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*)
			FROM {db_prefix}bsblogs_comments AS cm
			WHERE ' . $comment_where . '
				AND cm.id_comment < {int:comment}',
			$comment_params + array('comment' => (int) $_REQUEST['c'])
		);
		list ($before) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		$start = (int) (floor($before / $per) * $per);
	}
	// After a problem with a new comment, the form is under the last page.
	elseif (!empty($context['bsblogs_comment_error']))
		$start = (int) (floor(max(0, $num_comments - 1) / $per) * $per);
	$context['page_index'] = constructPageIndex($scripturl . '?action=blogs;entry=' . $entry['id_entry'], $start, (int) $num_comments, $per);
	$context['bsblogs_comment_count'] = (int) $num_comments;

	$comment_params['start'] = $start;
	$comment_params['limit'] = $per;
	$request = $smcFunc['db_query']('', '
		SELECT cm.id_comment, cm.id_member, cm.poster_name, cm.body, cm.posted_time, cm.modified_time, cm.approved,
			mem.real_name
		FROM {db_prefix}bsblogs_comments AS cm
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = cm.id_member)
		WHERE ' . $comment_where . '
		ORDER BY cm.id_comment
		LIMIT {int:start}, {int:limit}',
		$comment_params
	);
	$rows = array();
	$members = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$rows[] = $row;
		if (!empty($row['id_member']))
			$members[] = (int) $row['id_member'];
	}
	$smcFunc['db_free_result']($request);

	// The writer and everyone who commented, in one go.
	$members[] = (int) $entry['id_member'];
	$members = array_unique(array_filter($members));
	if (!empty($members))
	{
		$loaded = loadMemberData($members);
		if (!empty($loaded))
			foreach ($loaded as $mid)
				loadMemberContext($mid);
	}

	// Author card.
	$context['bsblogs_author'] = array('id' => 0, 'name' => $formatted['author']['name'], 'avatar' => '', 'group' => '', 'posts' => 0, 'href' => '');
	if (!empty($entry['id_member']) && isset($memberContext[$entry['id_member']]))
	{
		$m = $memberContext[$entry['id_member']];
		$context['bsblogs_author'] = array(
			'id' => $m['id'],
			'name' => $m['name'],
			'href' => $m['href'],
			'avatar' => $m['avatar']['href'] ?? '',
			'group' => !empty($m['group']) ? $m['group'] : ($m['post_group'] ?? ''),
			'posts' => $m['posts'] ?? 0,
		);
	}

	$context['bsblogs_comments'] = array();
	foreach ($rows as $row)
	{
		$cbody = $row['body'];
		censorText($cbody);
		$is_author = !$user_info['is_guest'] && $row['id_member'] == $user_info['id'];
		$name = !empty($row['real_name']) ? $row['real_name'] : $row['poster_name'];
		$sess = ';' . $context['session_var'] . '=' . $context['session_id'];

		$context['bsblogs_comments'][] = array(
			'id' => $row['id_comment'],
			'body' => parse_bbc($cbody, true, 'bsblogc' . $row['id_comment'] . '-' . $row['modified_time']),
			'time' => timeformat($row['posted_time']),
			'iso' => date('c', $row['posted_time']),
			'modified' => !empty($row['modified_time']) ? timeformat($row['modified_time']) : '',
			'approved' => !empty($row['approved']),
			'author' => array(
				'id' => $row['id_member'],
				'name' => $name,
				'href' => !empty($row['real_name']) ? $scripturl . '?action=profile;u=' . $row['id_member'] : '',
				'avatar' => isset($memberContext[$row['id_member']]['avatar']['href']) ? $memberContext[$row['id_member']]['avatar']['href'] : '',
				'is_entry_author' => $row['id_member'] == $entry['id_member'],
			),
			'can_edit' => $is_author || $context['bsblogs_can_moderate'],
			'can_delete' => $is_author || $context['bsblogs_can_mod_comments'],
			'can_approve' => empty($row['approved']) && $context['bsblogs_can_mod_comments'],
			'edit_href' => $scripturl . '?action=blogs;sa=editcomment;comment=' . $row['id_comment'],
			'delete_href' => $scripturl . '?action=blogs;sa=deletecomment;comment=' . $row['id_comment'] . $sess,
			'approve_href' => $scripturl . '?action=blogs;sa=approvecomment;comment=' . $row['id_comment'] . $sess,
		);
	}

	$context['bsblogs_likes'] = $visible ? BSBlogs_LikeInfo($entry) : null;
	$context['bsblogs_can_comment'] = BSBlogs_CanComment($entry, $blog, $visible);
	$context['bsblogs_comments_closed'] = !$context['bsblogs_can_comment'] && allowedTo('bsblog_comment') && !$user_info['is_guest'];
	$context['bsblogs_comment_pending'] = isset($_REQUEST['pending']);
	$context['bsblogs_comment_error'] = $context['bsblogs_comment_error'] ?? '';
	$context['bsblogs_comment_text'] = $context['bsblogs_comment_text'] ?? '';
	$context['bsblogs_comment_max'] = BSBlogs_Setting('bsblogs_comment_max_length', 5000, 100, 65000);

	// SEO bits.
	$context['meta_description'] = $formatted['excerpt'];
	if (!empty($formatted['cover']) && isset($context['meta_tags']) && is_array($context['meta_tags']))
		$context['meta_tags'][] = array('property' => 'og:image', 'content' => $formatted['cover']);
	$context['canonical_url'] = $scripturl . '?action=blogs;entry=' . $entry['id_entry'];

	$context['linktree'][] = array(
		'url' => $scripturl . '?action=blogs;blog=' . $blog['id_blog'],
		'name' => $context['bsblogs_blog']['title'],
	);
	$context['linktree'][] = array(
		'url' => $scripturl . '?action=blogs;entry=' . $entry['id_entry'],
		'name' => $formatted['subject'],
	);
	$context['page_title'] = $formatted['subject'];
	$context['sub_template'] = 'bsblogs_entry';
}

/**
 * New/edit entry form. Also re-displays the form with errors after a failed save.
 */
function BSBlogs_PostEntry()
{
	global $context, $txt, $scripturl, $smcFunc, $user_info, $sourcedir, $modSettings;

	is_not_guest();

	$entry = null;
	if (!empty($_REQUEST['entry']))
	{
		$entry = BSBlogs_LoadEntry((int) $_REQUEST['entry']);
		if (empty($entry))
			fatal_lang_error('bsblogs_no_entry', false);
		$blog = BSBlogs_BlogOf($entry);
	}
	else
	{
		$id_blog = !empty($_REQUEST['blog']) ? (int) $_REQUEST['blog'] : BSBlogs_MemberBlogId();
		if (empty($id_blog))
			redirectexit('action=blogs;sa=myblog');
		$blog = BSBlogs_LoadBlog($id_blog);
	}

	if (empty($blog) || !(empty($entry) ? BSBlogs_CanPost($blog) : BSBlogs_CanEditEntry($entry, $blog)))
		fatal_lang_error('bsblogs_no_access', false);

	$failed = !empty($context['bsblogs_errors']) || isset($context['bsblogs_preview']);

	// Values: posted data on error, otherwise the existing entry, otherwise blank.
	if ($failed)
	{
		$values = array(
			'subject' => isset($_POST['subject']) && is_string($_POST['subject']) ? $smcFunc['htmlspecialchars']($_POST['subject'], ENT_QUOTES) : '',
			'body' => isset($_POST['bsblog_body']) && is_string($_POST['bsblog_body']) ? $smcFunc['htmlspecialchars']($_POST['bsblog_body'], ENT_QUOTES) : '',
			'cover_url' => isset($_POST['cover_url']) && is_string($_POST['cover_url']) ? $smcFunc['htmlspecialchars']($_POST['cover_url'], ENT_QUOTES) : '',
			'id_cat' => isset($_POST['id_cat']) ? (int) $_POST['id_cat'] : 0,
			'is_pinned' => !empty($_POST['is_pinned']),
			'allow_comments' => !empty($_POST['allow_comments']),
			'schedule' => isset($_POST['schedule']) && is_string($_POST['schedule']) ? $smcFunc['htmlspecialchars']($_POST['schedule'], ENT_QUOTES) : '',
			'tags' => isset($_POST['tags']) && is_string($_POST['tags']) ? $smcFunc['htmlspecialchars']($_POST['tags'], ENT_QUOTES) : '',
		);
	}
	elseif (!empty($entry))
	{
		require_once($sourcedir . '/Subs-Post.php');
		$values = array(
			'subject' => $entry['subject'],
			'body' => un_preparsecode($entry['body']),
			'cover_url' => $smcFunc['htmlspecialchars']($entry['cover_url'], ENT_QUOTES),
			'id_cat' => (int) $entry['id_cat'],
			'is_pinned' => !empty($entry['is_pinned']),
			'allow_comments' => !empty($entry['allow_comments']),
			'schedule' => $entry['posted_time'] > time() ? BSBlogs_FormatLocalInput($entry['posted_time']) : '',
			'tags' => implode(', ', BSBlogs_GetTags($entry['id_entry'])),
		);
	}
	else
	{
		$values = array(
			'subject' => '',
			'body' => '',
			'cover_url' => '',
			'id_cat' => !empty($_REQUEST['cat']) ? (int) $_REQUEST['cat'] : 0,
			'is_pinned' => false,
			'allow_comments' => true,
			'schedule' => '',
			'tags' => '',
		);
	}

	// The editor.
	require_once($sourcedir . '/Subs-Editor.php');
	$editorOptions = array(
		'id' => 'bsblog_body',
		'value' => $values['body'],
		'height' => '360px',
		'width' => '100%',
		'labels' => array('post_button' => $txt['bsblogs_publish']),
		'preview_type' => 0,
		'form' => 'postmodify',
	);
	create_control_richedit($editorOptions);
	$context['post_box_name'] = $editorOptions['id'];

	$context['bsblogs_form'] = $values;
	$context['bsblogs_form']['id_entry'] = !empty($entry) ? $entry['id_entry'] : 0;
	$context['bsblogs_form']['id_blog'] = $blog['id_blog'];
	$context['bsblogs_form']['is_draft'] = !empty($entry) ? empty($entry['status']) : false;
	$context['bsblogs_form']['is_new'] = empty($entry);
	$context['bsblogs_form']['allow_cover'] = !empty($modSettings['bsblogs_allow_cover']);
	$context['bsblogs_form']['timezone'] = BSBlogs_UserTimezone()->getName();
	$context['bsblogs_categories'] = BSBlogs_GetCategories($blog['id_blog']);
	$context['bsblogs_blog'] = BSBlogs_FormatBlog($blog);

	$context['linktree'][] = array(
		'url' => $scripturl . '?action=blogs;blog=' . $blog['id_blog'],
		'name' => $context['bsblogs_blog']['title'],
	);
	$context['page_title'] = empty($entry) ? $txt['bsblogs_new_entry'] : $txt['bsblogs_edit_entry'];
	$context['linktree'][] = array('name' => $context['page_title']);
	$context['sub_template'] = 'bsblogs_post';
}

function BSBlogs_SaveEntry()
{
	global $context, $txt, $smcFunc, $user_info, $sourcedir, $modSettings;

	is_not_guest();
	// Every problem below goes back to the form with the text still in it.
	$session = checkSession('post', '', false);

	$entry = null;
	if (!empty($_POST['entry']))
	{
		$entry = BSBlogs_LoadEntry((int) $_POST['entry']);
		if (empty($entry))
			fatal_lang_error('bsblogs_no_entry', false);
		$blog = BSBlogs_BlogOf($entry);
		$_REQUEST['entry'] = $entry['id_entry'];
	}
	else
	{
		$blog = BSBlogs_LoadBlog(!empty($_POST['blog']) ? (int) $_POST['blog'] : 0);
		$_REQUEST['blog'] = !empty($blog) ? $blog['id_blog'] : 0;
	}

	if (empty($blog) || !(empty($entry) ? BSBlogs_CanPost($blog) : BSBlogs_CanEditEntry($entry, $blog)))
		fatal_lang_error('bsblogs_no_access', false);

	require_once($sourcedir . '/Subs-Post.php');

	$errors = array();
	if ($session !== '')
		$errors[] = $txt['bsblogs_error_session'];

	// Subject.
	$subject = BSBlogs_PostedLine($_POST['subject'] ?? '', 150);
	if ($subject === '')
		$errors[] = $txt['bsblogs_error_subject'];

	// Body.
	$body = isset($_POST['bsblog_body']) && is_string($_POST['bsblog_body']) ? $_POST['bsblog_body'] : '';
	// The rich editor in WYSIWYG mode submits HTML. Convert it the way SMF's Post2() does:
	// load the converter first, convert, then unescape.
	if (!empty($_REQUEST['bsblog_body_mode']))
	{
		require_once($sourcedir . '/Subs-Editor.php');
		$body = un_htmlspecialchars(html_to_bbc($body));
		// If the form comes back, it needs the BBCode rather than the HTML.
		$_POST['bsblog_body'] = $body;
		unset($_REQUEST['bsblog_body_mode'], $_POST['bsblog_body_mode']);
	}
	$body = $smcFunc['htmlspecialchars']($body, ENT_QUOTES);
	preparsecode($body);
	$body = BSBlogs_AddMentions($body);
	if ($smcFunc['htmltrim'](strip_tags(parse_bbc($body, false), '<img>')) === '')
		$errors[] = $txt['bsblogs_error_body'];
	if (!empty($modSettings['max_messageLength']) && $smcFunc['strlen']($body) > $modSettings['max_messageLength'])
		$errors[] = sprintf($txt['bsblogs_error_long'], $modSettings['max_messageLength']);

	// Category must belong to this blog.
	$id_cat = !empty($_POST['id_cat']) ? (int) $_POST['id_cat'] : 0;
	if ($id_cat && !isset(BSBlogs_GetCategories($blog['id_blog'])[$id_cat]))
		$id_cat = 0;

	// Cover image.
	$cover = '';
	if (!empty($modSettings['bsblogs_allow_cover']) && !empty($_POST['cover_url']) && is_string($_POST['cover_url']))
	{
		$cover = trim($_POST['cover_url']);
		$scheme = strtolower((string) parse_url($cover, PHP_URL_SCHEME));
		if (strlen($cover) > 255 || filter_var($cover, FILTER_VALIDATE_URL) === false || !in_array($scheme, array('http', 'https')))
		{
			$errors[] = $txt['bsblogs_error_cover'];
			$cover = '';
		}
	}
	elseif (!empty($entry) && empty($modSettings['bsblogs_allow_cover']))
		$cover = $entry['cover_url'];

	// Schedule.
	$schedule_ts = 0;
	if (!empty($_POST['schedule']) && is_string($_POST['schedule']))
	{
		$schedule_ts = BSBlogs_ParseLocalInput($_POST['schedule']);
		if ($schedule_ts === false)
		{
			$errors[] = $txt['bsblogs_error_schedule'];
			$schedule_ts = 0;
		}
		elseif ($schedule_ts <= time() + 60)
			$schedule_ts = 0;
	}

	$tags = BSBlogs_ParseTags($_POST['tags'] ?? '');

	if (isset($_POST['preview']) && $session === '')
	{
		$shown = $body;
		censorText($shown);
		$context['bsblogs_preview'] = array('subject' => BSBlogs_Censored($subject), 'body' => parse_bbc($shown));
		$errors = array();
	}

	if (!empty($errors) || isset($context['bsblogs_preview']))
	{
		$context['bsblogs_errors'] = $errors;
		return BSBlogs_PostEntry();
	}

	$status = isset($_POST['save_draft']) ? 0 : 1;
	$is_pinned = !empty($_POST['is_pinned']) ? 1 : 0;
	$allow_comments = !empty($_POST['allow_comments']) ? 1 : 0;
	$now = time();
	$excerpt = BSBlogs_MakeExcerpt($body);

	if (empty($entry))
	{
		$posted = $schedule_ts ?: $now;

		$id_entry = $smcFunc['db_insert']('insert',
			'{db_prefix}bsblogs_entries',
			array(
				'id_blog' => 'int', 'id_member' => 'int', 'id_cat' => 'int', 'subject' => 'string-255', 'body' => 'string', 'excerpt' => 'string', 'num_words' => 'int',
				'cover_url' => 'string-255', 'status' => 'int', 'is_pinned' => 'int', 'allow_comments' => 'int',
				'posted_time' => 'int', 'modified_time' => 'int', 'num_views' => 'int', 'num_comments' => 'int', 'notified' => 'int',
			),
			array(
				$blog['id_blog'], $user_info['id'], $id_cat, $subject, $body, $excerpt['excerpt'], $excerpt['num_words'],
				$cover, $status, $is_pinned, $allow_comments,
				$posted, 0, 0, 0, 0,
			),
			array('id_entry'),
			1
		);
		$is_new = true;
		$notified = 0;
	}
	else
	{
		$id_entry = $entry['id_entry'];
		$posted = $entry['posted_time'];
		if ($schedule_ts)
			$posted = $schedule_ts;
		elseif (empty($entry['status']) && $status == 1 && empty($entry['notified']))
			$posted = $now;
		elseif ($entry['posted_time'] > $now && empty($_POST['schedule']))
			$posted = $now;

		// Moved into the future, it is announced again when it comes back.
		$notified = $posted > $now ? 0 : (int) $entry['notified'];

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsblogs_entries
			SET id_cat = {int:cat}, subject = {string:subject}, body = {string:body}, excerpt = {string:excerpt}, num_words = {int:num_words}, cover_url = {string:cover},
				status = {int:status}, is_pinned = {int:pinned}, allow_comments = {int:comments},
				posted_time = {int:posted}, modified_time = {int:now}, notified = {int:notified}
			WHERE id_entry = {int:entry}',
			array(
				'cat' => $id_cat, 'subject' => $subject, 'body' => $body, 'cover' => $cover,
				'status' => $status, 'pinned' => $is_pinned, 'comments' => $allow_comments,
				'posted' => $posted, 'now' => $now, 'entry' => $id_entry,
				'excerpt' => $excerpt['excerpt'], 'num_words' => $excerpt['num_words'], 'notified' => $notified,
			)
		);
		$is_new = false;
	}

	BSBlogs_SaveTags($id_entry, $tags);

	if ($status == 1 && $posted <= $now && empty($notified))
		BSBlogs_EntryWentLive(array(
			'id_entry' => $id_entry,
			'id_blog' => $blog['id_blog'],
			'id_member' => !empty($entry) ? $entry['id_member'] : $user_info['id'],
			'subject' => $subject,
		));
	// Already published: only people who weren't mentioned before.
	elseif ($status == 1 && $posted <= $now)
		BSBlogs_SendAlerts(array_diff(BSBlogs_MentionedIn($body), BSBlogs_MentionedIn($entry['body'])), 'bsblog_mention', 'mentionentry', $id_entry, $subject);

	BSBlogs_UpdateNextDue();
	BSBlogs_RecountBlog($blog['id_blog']);

	call_integration_hook('integrate_bsblogs_entry_saved', array($id_entry, $is_new, $status, $posted));

	redirectexit('action=blogs;entry=' . $id_entry);
}

function BSBlogs_DeleteEntry()
{
	is_not_guest();
	checkSession('get');

	$entry = BSBlogs_LoadEntry(isset($_REQUEST['entry']) ? (int) $_REQUEST['entry'] : 0);
	if (empty($entry))
		fatal_lang_error('bsblogs_no_entry', false);

	$blog = BSBlogs_BlogOf($entry);
	if (empty($blog) || !BSBlogs_CanEditEntry($entry, $blog))
		fatal_lang_error('bsblogs_no_access', false);

	BSBlogs_DeleteEntries(array($entry['id_entry']));
	BSBlogs_RecountBlog($blog['id_blog']);
	BSBlogs_UpdateNextDue();

	redirectexit('action=blogs;blog=' . $blog['id_blog']);
}

function BSBlogs_SaveComment()
{
	global $context, $txt, $smcFunc, $user_info, $sourcedir, $modSettings, $scripturl;

	is_not_guest();
	$session = checkSession('post', '', false);
	isAllowedTo('bsblog_comment');

	require_once($sourcedir . '/Subs-Post.php');

	$comment = null;
	if (!empty($_POST['comment']))
	{
		$comment = BSBlogs_LoadComment((int) $_POST['comment']);
		if (empty($comment))
			fatal_lang_error('bsblogs_no_comment', false);
		$entry_id = $comment['id_entry'];
	}
	else
		$entry_id = isset($_POST['entry']) ? (int) $_POST['entry'] : 0;

	$entry = BSBlogs_LoadEntry($entry_id);
	if (empty($entry))
		fatal_lang_error('bsblogs_no_entry', false);
	$blog = BSBlogs_BlogOf($entry);

	$visible = BSBlogs_EntryIsVisible($entry, $blog);

	if (!empty($comment))
	{
		if ($comment['id_member'] != $user_info['id'] && !allowedTo('bsblog_moderate'))
			fatal_lang_error('bsblogs_no_access', false);
	}
	elseif (!BSBlogs_CanComment($entry, $blog, $visible))
		fatal_lang_error('bsblogs_comments_closed', false);

	$body = isset($_POST['comment_body']) && is_string($_POST['comment_body']) ? $_POST['comment_body'] : '';
	$typed = $body;
	$body = $smcFunc['htmlspecialchars']($body, ENT_QUOTES);
	preparsecode($body);

	$body = BSBlogs_AddMentions($body);

	// Any problem goes back to the form with the comment still in it.
	$max = BSBlogs_Setting('bsblogs_comment_max_length', 5000, 100, 65000);
	$error = '';
	if ($session !== '')
		$error = $txt['bsblogs_error_session'];
	elseif ($smcFunc['htmltrim'](strip_tags(parse_bbc($body, false), '<img>')) === '')
		$error = $txt['bsblogs_error_comment_empty'];
	elseif ($smcFunc['strlen']($body) > $max)
		$error = sprintf($txt['bsblogs_error_comment_long'], $max);
	elseif (empty($comment) && spamProtection('post', true))
		$error = $txt['bsblogs_error_comment_fast'];

	if ($error !== '')
	{
		$context['bsblogs_comment_error'] = $error;
		$context['bsblogs_comment_text'] = $smcFunc['htmlspecialchars']($typed, ENT_QUOTES);
		$_REQUEST['entry'] = $entry['id_entry'];
		$_REQUEST['comment'] = !empty($comment) ? $comment['id_comment'] : 0;
		return empty($comment) ? BSBlogs_ViewEntry() : BSBlogs_EditComment();
	}

	$needs_approval = BSBlogs_CommentNeedsApproval($blog);

	if (!empty($comment))
	{
		if ($body !== $comment['body'])
		{
			// A changed comment is checked again, or approval could be edited around.
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}bsblogs_comments
				SET body = {string:body}, modified_time = {int:now}, approved = {int:approved}
				WHERE id_comment = {int:comment}',
				array('body' => $body, 'now' => time(), 'approved' => $needs_approval ? 0 : (int) $comment['approved'], 'comment' => $comment['id_comment'])
			);
			if ($needs_approval && !empty($comment['approved']))
			{
				BSBlogs_RecountEntry($entry['id_entry']);
				BSBlogs_RecountBlog($blog['id_blog']);
				BSBlogs_SendAlerts(array($blog['id_member']), 'bsblog_comment', 'pendingcomment', $entry['id_entry'], $entry['subject'], BSBlogs_CommentAnchor($comment['id_comment']));
			}
			elseif (!$needs_approval && !empty($comment['approved']))
				BSBlogs_SendAlerts(array_diff(BSBlogs_MentionedIn($body), BSBlogs_MentionedIn($comment['body'])), 'bsblog_mention', 'mentioncomment', $entry['id_entry'], $entry['subject'], BSBlogs_CommentAnchor($comment['id_comment']));
			call_integration_hook('integrate_bsblogs_comment_saved', array($comment['id_comment'], $entry['id_entry'], false));
		}
		redirectexit('action=blogs;entry=' . $entry['id_entry'] . ($needs_approval ? ';pending' : '') . BSBlogs_CommentAnchor($comment['id_comment']));
	}

	$approved = $needs_approval ? 0 : 1;

	$id_comment = $smcFunc['db_insert']('insert',
		'{db_prefix}bsblogs_comments',
		array('id_entry' => 'int', 'id_member' => 'int', 'poster_name' => 'string-255', 'body' => 'string', 'posted_time' => 'int', 'modified_time' => 'int', 'approved' => 'int'),
		array($entry['id_entry'], $user_info['id'], $user_info['name'], $body, time(), 0, $approved),
		array('id_comment'),
		1
	);

	BSBlogs_RecountEntry($entry['id_entry']);
	BSBlogs_RecountBlog($blog['id_blog']);

	// Tell the entry's writer. A comment that needs approving goes to the blog's owner, who can approve it.
	$told = array((int) ($approved ? $entry['id_member'] : ($blog['id_member'] ?: $entry['id_member'])));
	BSBlogs_SendAlerts($told, 'bsblog_comment', $approved ? 'newcomment' : 'pendingcomment', $entry['id_entry'], $entry['subject'], BSBlogs_CommentAnchor($id_comment));
	if ($approved)
		BSBlogs_SendAlerts(array_diff(BSBlogs_MentionedIn($body), $told), 'bsblog_mention', 'mentioncomment', $entry['id_entry'], $entry['subject'], BSBlogs_CommentAnchor($id_comment));

	call_integration_hook('integrate_bsblogs_comment_saved', array($id_comment, $entry['id_entry'], true));

	redirectexit('action=blogs;entry=' . $entry['id_entry'] . ($approved ? '' : ';pending') . BSBlogs_CommentAnchor($id_comment));
}

function BSBlogs_EditComment()
{
	global $context, $txt, $scripturl, $user_info, $sourcedir;

	is_not_guest();

	$comment = BSBlogs_LoadComment(isset($_REQUEST['comment']) ? (int) $_REQUEST['comment'] : 0);
	if (empty($comment))
		fatal_lang_error('bsblogs_no_comment', false);

	if ($comment['id_member'] != $user_info['id'] && !allowedTo('bsblog_moderate'))
		fatal_lang_error('bsblogs_no_access', false);

	$entry = BSBlogs_LoadEntry($comment['id_entry']);
	if (empty($entry))
		fatal_lang_error('bsblogs_no_entry', false);

	require_once($sourcedir . '/Subs-Post.php');

	$context['bsblogs_edit_comment'] = array(
		'id' => $comment['id_comment'],
		'body' => $context['bsblogs_comment_text'] ?? un_preparsecode($comment['body']),
		'error' => $context['bsblogs_comment_error'] ?? '',
		'entry_subject' => BSBlogs_Censored($entry['subject']),
		'entry_href' => $scripturl . '?action=blogs;entry=' . $entry['id_entry'],
	);
	$context['bsblogs_comment_max'] = BSBlogs_Setting('bsblogs_comment_max_length', 5000, 100, 65000);

	$context['page_title'] = $txt['bsblogs_edit_comment'];
	$context['linktree'][] = array('url' => $context['bsblogs_edit_comment']['entry_href'], 'name' => $context['bsblogs_edit_comment']['entry_subject']);
	$context['linktree'][] = array('name' => $txt['bsblogs_edit_comment']);
	$context['sub_template'] = 'bsblogs_edit_comment';
}

function BSBlogs_DeleteComment()
{
	global $user_info, $smcFunc;

	is_not_guest();
	checkSession('get');

	list ($comment, $entry, $blog) = BSBlogs_LoadCommentChain();

	if ($comment['id_member'] != $user_info['id'] && !BSBlogs_CanModerateComments($blog))
		fatal_lang_error('bsblogs_no_access', false);

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bsblogs_comments
		WHERE id_comment = {int:comment}',
		array('comment' => $comment['id_comment'])
	);

	call_integration_hook('integrate_bsblogs_comment_deleted', array($comment['id_comment'], $entry['id_entry']));

	BSBlogs_RecountEntry($entry['id_entry']);
	BSBlogs_RecountBlog($blog['id_blog']);

	if (isset($_REQUEST['from']) && $_REQUEST['from'] === 'admin' && allowedTo('admin_forum'))
		redirectexit('action=admin;area=bsblogs;sa=comments');
	if (isset($_REQUEST['from']) && $_REQUEST['from'] === 'pending')
		redirectexit('action=blogs;sa=pending');

	redirectexit('action=blogs;entry=' . $entry['id_entry'] . '#comments');
}

function BSBlogs_ApproveComment()
{
	global $smcFunc;

	is_not_guest();
	checkSession('get');

	list ($comment, $entry, $blog) = BSBlogs_LoadCommentChain();

	if (!BSBlogs_CanModerateComments($blog))
		fatal_lang_error('bsblogs_no_access', false);

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsblogs_comments
		SET approved = {int:one}
		WHERE id_comment = {int:comment}',
		array('one' => 1, 'comment' => $comment['id_comment'])
	);

	// Tell its writer, and anyone it mentions.
	if (empty($comment['approved']))
	{
		BSBlogs_SendAlerts(array($comment['id_member']), 'bsblog_approved', 'approvedcomment', $entry['id_entry'], $entry['subject'], BSBlogs_CommentAnchor($comment['id_comment']));
		BSBlogs_SendAlerts(array_diff(BSBlogs_MentionedIn($comment['body']), array((int) $comment['id_member'])), 'bsblog_mention', 'mentioncomment', $entry['id_entry'], $entry['subject'], BSBlogs_CommentAnchor($comment['id_comment']), (int) $comment['id_member']);
	}

	BSBlogs_RecountEntry($entry['id_entry']);
	BSBlogs_RecountBlog($blog['id_blog']);

	if (isset($_REQUEST['from']) && $_REQUEST['from'] === 'admin' && allowedTo('admin_forum'))
		redirectexit('action=admin;area=bsblogs;sa=comments');
	if (isset($_REQUEST['from']) && $_REQUEST['from'] === 'pending')
		redirectexit('action=blogs;sa=pending');

	redirectexit('action=blogs;entry=' . $entry['id_entry'] . BSBlogs_CommentAnchor($comment['id_comment']));
}

function BSBlogs_LoadCommentChain()
{
	$comment = BSBlogs_LoadComment(isset($_REQUEST['comment']) ? (int) $_REQUEST['comment'] : 0);
	if (empty($comment))
		fatal_lang_error('bsblogs_no_comment', false);
	$entry = BSBlogs_LoadEntry($comment['id_entry']);
	if (empty($entry))
		fatal_lang_error('bsblogs_no_entry', false);

	return array($comment, $entry, BSBlogs_BlogOf($entry));
}

function BSBlogs_MyBlog()
{
	global $context, $txt, $smcFunc, $user_info, $modSettings, $scripturl;

	is_not_guest();

	$existing = BSBlogs_MemberBlogId();
	if (!empty($existing))
		redirectexit('action=blogs;blog=' . $existing);

	isAllowedTo('bsblog_create');

	$context['bsblogs_errors'] = array();
	$context['bsblogs_create'] = array('title' => '', 'description' => '');

	if (isset($_POST['create_blog']))
	{
		checkSession();

		$title = BSBlogs_PostedLine($_POST['title'] ?? '', 100);
		$desc = BSBlogs_PostedText($_POST['description'] ?? '');

		if ($title === '')
			$context['bsblogs_errors'][] = $txt['bsblogs_error_title'];

		if (empty($context['bsblogs_errors']))
		{
			$status = !empty($modSettings['bsblogs_approve_blogs']) && !allowedTo('bsblog_moderate') ? 0 : 1;
			$id_blog = BSBlogs_CreateBlog($user_info['id'], $title, $desc, $status);
			redirectexit('action=blogs;blog=' . $id_blog);
		}

		$context['bsblogs_create'] = array('title' => $title, 'description' => $desc);
	}

	$context['bsblogs_create']['needs_approval'] = !empty($modSettings['bsblogs_approve_blogs']) && !allowedTo('bsblog_moderate');
	$context['page_title'] = $txt['bsblogs_create_blog'];
	$context['linktree'][] = array('url' => $scripturl . '?action=blogs;sa=myblog', 'name' => $txt['bsblogs_create_blog']);
	$context['sub_template'] = 'bsblogs_create';
}

function BSBlogs_BlogSettings()
{
	global $context, $txt, $smcFunc, $scripturl, $sourcedir;

	is_not_guest();

	$blog = BSBlogs_LoadBlog(isset($_REQUEST['blog']) ? (int) $_REQUEST['blog'] : 0);
	if (empty($blog) || !BSBlogs_CanManageSettings($blog))
		fatal_lang_error('bsblogs_no_access', false);

	$context['bsblogs_errors'] = array();

	if (isset($_POST['save_settings']))
	{
		checkSession();

		$title = BSBlogs_PostedLine($_POST['title'] ?? '', 100);
		$desc = BSBlogs_PostedText($_POST['description'] ?? '');
		$allow = !empty($_POST['allow_comments']) ? 1 : 0;

		if ($title === '')
			$context['bsblogs_errors'][] = $txt['bsblogs_error_title'];

		// More writers, by name.
		$authors = BSBlogs_GetAuthors($blog['id_blog']);
		$removed = array_intersect(array_keys($authors), array_map('intval', array_keys((array) ($_POST['author_remove'] ?? array()))));
		$added = array();
		foreach (explode(',', isset($_POST['new_authors']) && is_string($_POST['new_authors']) ? $_POST['new_authors'] : '') as $name)
		{
			$name = trim($name);
			if ($name === '')
				continue;
			$found = BSBlogs_FindMember($name);
			if (!$found)
				$context['bsblogs_errors'][] = sprintf($txt['bsblogs_error_member'], $smcFunc['htmlspecialchars']($name, ENT_QUOTES));
			elseif ($found != $blog['id_member'] && !isset($authors[$found]))
				$added[$found] = $found;
		}
		if (count($authors) - count($removed) + count($added) > 20)
			$context['bsblogs_errors'][] = $txt['bsblogs_error_authors'];

		// Staff can hand a blog to somebody else.
		$owner = (int) $blog['id_member'];
		if ($context['bsblogs_can_moderate'] && isset($_POST['owner']) && is_string($_POST['owner']) && trim($_POST['owner']) !== '' && trim($_POST['owner']) !== un_htmlspecialchars((string) $blog['real_name']))
		{
			$owner = BSBlogs_FindMember(trim($_POST['owner']));
			if (!$owner)
				$context['bsblogs_errors'][] = $txt['bsblogs_error_owner'];
		}

		if (empty($context['bsblogs_errors']))
		{
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}bsblogs_blogs
				SET title = {string:title}, description = {string:desc}, id_member = {int:owner}, allow_comments = {int:allow}
				WHERE id_blog = {int:blog}',
				array('title' => $title, 'desc' => $desc, 'allow' => $allow, 'owner' => $owner, 'blog' => $blog['id_blog'])
			);

			// The new owner doesn't need to be a co-author or a follower as well.
			if ($owner != $blog['id_member'])
			{
				$removed[] = $owner;
				unset($added[$owner]);
				$smcFunc['db_query']('', '
					DELETE FROM {db_prefix}bsblogs_follows
					WHERE id_blog = {int:blog}
						AND id_member = {int:owner}',
					array('blog' => $blog['id_blog'], 'owner' => $owner)
				);
				BSBlogs_RecountFollowers($blog['id_blog']);
			}
			if (!empty($removed))
				$smcFunc['db_query']('', '
					DELETE FROM {db_prefix}bsblogs_authors
					WHERE id_blog = {int:blog}
						AND id_member IN ({array_int:removed})',
					array('blog' => $blog['id_blog'], 'removed' => $removed)
				);
			if (!empty($added))
			{
				$rows = array();
				foreach ($added as $id_member)
					$rows[] = array($blog['id_blog'], $id_member);
				$smcFunc['db_insert']('ignore', '{db_prefix}bsblogs_authors', array('id_blog' => 'int', 'id_member' => 'int'), $rows, array('id_blog', 'id_member'));
				BSBlogs_AlertAboutBlog($added, $blog, 'madeauthor');
			}

			// Categories: rename / reorder / delete existing.
			$existing = BSBlogs_GetCategories($blog['id_blog']);
			$deleted = array();
			foreach ($existing as $id_cat => $cat)
			{
				if (!empty($_POST['cat_delete'][$id_cat]))
				{
					$deleted[] = $id_cat;
					continue;
				}

				$name = isset($_POST['cat_name'][$id_cat]) ? BSBlogs_PostedLine($_POST['cat_name'][$id_cat], 80) : $cat['name'];
				$order = isset($_POST['cat_order'][$id_cat]) ? max(0, min(9999, (int) $_POST['cat_order'][$id_cat])) : $cat['order'];
				if ($name === '')
					$name = $cat['name'];

				if ($name !== $cat['name'] || $order != $cat['order'])
					$smcFunc['db_query']('', '
						UPDATE {db_prefix}bsblogs_categories
						SET name = {string:name}, cat_order = {int:order}
						WHERE id_cat = {int:cat}',
						array('name' => $name, 'order' => $order, 'cat' => $id_cat)
					);
			}

			if (!empty($deleted))
			{
				$smcFunc['db_query']('', '
					DELETE FROM {db_prefix}bsblogs_categories
					WHERE id_cat IN ({array_int:cats})',
					array('cats' => $deleted)
				);
				$smcFunc['db_query']('', '
					UPDATE {db_prefix}bsblogs_entries
					SET id_cat = {int:zero}
					WHERE id_cat IN ({array_int:cats})',
					array('zero' => 0, 'cats' => $deleted)
				);
			}

			// New categories, one per line.
			if (!empty($_POST['new_cats']) && is_string($_POST['new_cats']))
			{
				$count = count($existing) - count($deleted);
				$rows = array();
				foreach (preg_split('~\R~u', $_POST['new_cats']) as $line)
				{
					$line = BSBlogs_PostedLine($line, 80);
					if ($line === '' || $count >= 50)
						continue;
					$rows[] = array($blog['id_blog'], $line, ++$count);
				}
				if (!empty($rows))
					$smcFunc['db_insert']('insert',
						'{db_prefix}bsblogs_categories',
						array('id_blog' => 'int', 'name' => 'string-255', 'cat_order' => 'int'),
						$rows,
						array('id_cat')
					);
			}

			redirectexit('action=blogs;sa=settings;blog=' . $blog['id_blog'] . ';saved');
		}
	}

	$context['bsblogs_blog'] = BSBlogs_FormatBlog($blog);
	$context['bsblogs_authors'] = BSBlogs_GetAuthors($blog['id_blog']);
	loadJavaScriptFile('suggest.js', array('defer' => false, 'minimize' => true), 'smf_suggest');
	$context['bsblogs_categories'] = BSBlogs_GetCategories($blog['id_blog']);
	$context['bsblogs_saved'] = isset($_REQUEST['saved']);

	$context['linktree'][] = array('url' => $scripturl . '?action=blogs;blog=' . $blog['id_blog'], 'name' => $context['bsblogs_blog']['title']);
	$context['linktree'][] = array('name' => $txt['bsblogs_blog_settings']);
	$context['page_title'] = $txt['bsblogs_blog_settings'];
	$context['sub_template'] = 'bsblogs_settings';
}

function BSBlogs_Follow()
{
	global $smcFunc, $user_info;

	is_not_guest();
	checkSession('get');

	$blog = BSBlogs_LoadBlog(isset($_REQUEST['blog']) ? (int) $_REQUEST['blog'] : 0);
	if (empty($blog) || !in_array($blog['status'], array(1, 2)))
		fatal_lang_error('bsblogs_no_blog', false);

	if (BSBlogs_IsFollowing($blog['id_blog']))
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}bsblogs_follows
			WHERE id_blog = {int:blog}
				AND id_member = {int:me}',
			array('blog' => $blog['id_blog'], 'me' => $user_info['id'])
		);
	elseif ($blog['id_member'] != $user_info['id'])
		$smcFunc['db_insert']('ignore',
			'{db_prefix}bsblogs_follows',
			array('id_blog' => 'int', 'id_member' => 'int', 'follow_time' => 'int'),
			array($blog['id_blog'], $user_info['id'], time()),
			array('id_blog', 'id_member')
		);

	BSBlogs_RecountFollowers($blog['id_blog']);

	if (!empty($_REQUEST['entry']))
		redirectexit('action=blogs;entry=' . (int) $_REQUEST['entry']);
	redirectexit('action=blogs;blog=' . $blog['id_blog']);
}

function BSBlogs_Feed()
{
	global $modSettings, $scripturl, $mbname, $txt, $context;

	if (empty($modSettings['bsblogs_rss']))
		fatal_lang_error('bsblogs_feed_disabled', false);

	$where = BSBlogs_VisibleWhere();
	$params = BSBlogs_VisibleParams();
	$title = $mbname . ' - ' . $txt['bsblogs_title'];
	$link = $scripturl . '?action=blogs';
	$desc = $txt['bsblogs_feed_desc'];

	if (!empty($_REQUEST['blog']))
	{
		$blog = BSBlogs_LoadBlog((int) $_REQUEST['blog']);
		if (empty($blog) || !in_array($blog['status'], array(1, 2)))
			fatal_lang_error('bsblogs_no_blog', false);
		$where .= ' AND e.id_blog = {int:blog}';
		$params['blog'] = $blog['id_blog'];
		$title = BSBlogs_Censored($blog['title']) . ' - ' . $mbname;
		$link = $scripturl . '?action=blogs;blog=' . $blog['id_blog'];
		$desc = $blog['description'] !== '' ? BSBlogs_Censored($blog['description']) : $desc;
	}

	$entries = BSBlogs_GetEntries($where, $params, 0, 20, 'e.posted_time DESC', true);

	$x = function ($s) {
		return htmlspecialchars(un_htmlspecialchars((string) $s), ENT_QUOTES | ENT_XML1, 'UTF-8');
	};

	ob_end_clean();
	if (!empty($modSettings['enableCompressedOutput']))
		@ob_start('ob_gzhandler');
	else
		ob_start();

	header('Content-Type: application/rss+xml; charset=UTF-8');

	echo '<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dc="http://purl.org/dc/elements/1.1/">
	<channel>
		<title>', $x($title), '</title>
		<link>', $x($link), '</link>
		<description>', $x($desc), '</description>
		<generator>Blogs Pro by BoredSkull</generator>
		<atom:link href="', $x($scripturl . '?action=blogs;sa=feed' . (!empty($params['blog']) ? ';blog=' . $params['blog'] : '')), '" rel="self" type="application/rss+xml" />';

	foreach ($entries as $entry)
	{
		$html = str_replace(']]>', ']]]]><![CDATA[>', $entry['body_html']);
		echo '
		<item>
			<title>', $x($entry['subject']), '</title>
			<link>', $x($entry['href']), '</link>
			<guid isPermaLink="true">', $x($entry['href']), '</guid>
			<pubDate>', gmdate('D, d M Y H:i:s', $entry['timestamp']), ' GMT</pubDate>
			<dc:creator>', $x($entry['author']['name']), '</dc:creator>', !empty($entry['category']['name']) ? '
			<category>' . $x($entry['category']['name']) . '</category>' : '', '
			<description><![CDATA[', $html, ']]></description>
		</item>';
	}

	echo '
	</channel>
</rss>';

	obExit(false);
}

function BSBlogs_Profile($memID)
{
	global $context, $txt, $scripturl, $user_info, $user_profile;

	loadLanguage('BSBlogs');
	loadTemplate('BSBlogs');
	loadCSSFile('bsblogs.css', array('minimize' => true), 'smf_bsblogs');

	$memID = (int) $memID;
	$own = $memID == $user_info['id'];
	$is_mod = allowedTo('bsblog_moderate');

	$context['bsblogs_profile_blogs'] = BSBlogs_GetBlogs(
		'(b.id_member = {int:mem} OR b.id_blog IN (SELECT id_blog FROM {db_prefix}bsblogs_authors WHERE id_member = {int:mem}))' . ($own || $is_mod ? '' : ' AND b.status IN (1, 2)'),
		array('mem' => $memID),
		0, 10, 'b.created ASC'
	);

	$context['bsblogs_entries'] = BSBlogs_GetEntries(
		BSBlogs_VisibleWhere() . ' AND e.id_member = {int:mem}',
		array_merge(BSBlogs_VisibleParams(), array('mem' => $memID)),
		0, 12
	);

	$context['bsblogs_profile_own'] = $own;
	$context['bsblogs_can_create'] = $own && allowedTo('bsblog_create') && !BSBlogs_MemberBlogId();
	$context['bsblogs_profile_name'] = $user_profile[$memID]['real_name'] ?? '';
	$context['page_title'] = $txt['bsblogs_profile_tab'];
	$context['sub_template'] = 'bsblogs_profile';
}

function BSBlogs_AddFeedLink($url, $title)
{
	global $context;

	if (empty($url) || !isset($context['html_headers']))
		return;

	$context['html_headers'] .= "\n\t" . '<link rel="alternate" type="application/rss+xml" title="' . $title . '" href="' . $url . '">';
}

function BSBlogs_UserTimezone()
{
	global $user_info, $modSettings;

	$candidates = array(
		$user_info['timezone'] ?? '',
		$modSettings['default_timezone'] ?? '',
		date_default_timezone_get(),
	);

	foreach ($candidates as $tz)
	{
		if (!empty($tz))
		{
			try
			{
				return new DateTimeZone($tz);
			}
			catch (Exception $e)
			{
			}
		}
	}

	return new DateTimeZone('UTC');
}

function BSBlogs_ParseLocalInput($value)
{
	$value = trim($value);
	if (!preg_match('~^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}$~', $value))
		return false;

	$date = DateTime::createFromFormat('Y-m-d\TH:i', str_replace(' ', 'T', $value), BSBlogs_UserTimezone());
	return $date === false ? false : $date->getTimestamp();
}

function BSBlogs_FormatLocalInput($timestamp)
{
	$date = new DateTime('@' . (int) $timestamp);
	$date->setTimezone(BSBlogs_UserTimezone());
	return $date->format('Y-m-d\TH:i');
}

/** Comments awaiting approval in blogs the viewer can moderate (owners see their own blogs). */
function BSBlogs_PendingComments()
{
	global $context, $txt, $scripturl, $smcFunc, $user_info;

	is_not_guest();

	$is_mod = allowedTo('bsblog_moderate');
	$where = 'cm.approved = {int:zero}' . ($is_mod ? '' : ' AND b.id_member = {int:me}');
	$params = array('zero' => 0, 'me' => (int) $user_info['id']);

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}bsblogs_comments AS cm
			INNER JOIN {db_prefix}bsblogs_entries AS e ON (e.id_entry = cm.id_entry)
			INNER JOIN {db_prefix}bsblogs_blogs AS b ON (b.id_blog = e.id_blog)
		WHERE ' . $where,
		$params
	);
	list ($total) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$per = 30;
	$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
	$context['page_index'] = constructPageIndex($scripturl . '?action=blogs;sa=pending', $start, (int) $total, $per);

	$params['start'] = $start;
	$params['limit'] = $per;
	$request = $smcFunc['db_query']('', '
		SELECT cm.id_comment, cm.id_member, cm.poster_name, cm.body, cm.posted_time,
			e.id_entry, e.subject, b.id_blog, b.title AS blog_title, mem.real_name
		FROM {db_prefix}bsblogs_comments AS cm
			INNER JOIN {db_prefix}bsblogs_entries AS e ON (e.id_entry = cm.id_entry)
			INNER JOIN {db_prefix}bsblogs_blogs AS b ON (b.id_blog = e.id_blog)
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = cm.id_member)
		WHERE ' . $where . '
		ORDER BY cm.posted_time ASC
		LIMIT {int:start}, {int:limit}',
		$params
	);

	$sess = ';' . $context['session_var'] . '=' . $context['session_id'];
	$context['bsblogs_pending'] = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		censorText($row['body']);
		censorText($row['subject']);
		censorText($row['blog_title']);
		$context['bsblogs_pending'][] = array(
			'id' => $row['id_comment'],
			'body' => parse_bbc($row['body']),
			'time' => timeformat($row['posted_time']),
			'author' => !empty($row['real_name']) ? '<a href="' . $scripturl . '?action=profile;u=' . $row['id_member'] . '">' . $row['real_name'] . '</a>' : $row['poster_name'],
			'entry' => '<a href="' . $scripturl . '?action=blogs;entry=' . $row['id_entry'] . '">' . $row['subject'] . '</a>',
			'blog' => '<a href="' . $scripturl . '?action=blogs;blog=' . $row['id_blog'] . '">' . $row['blog_title'] . '</a>',
			'approve_href' => $scripturl . '?action=blogs;sa=approvecomment;from=pending;comment=' . $row['id_comment'] . $sess,
			'delete_href' => $scripturl . '?action=blogs;sa=deletecomment;from=pending;comment=' . $row['id_comment'] . $sess,
		);
	}
	$smcFunc['db_free_result']($request);

	$context['linktree'][] = array('url' => $scripturl . '?action=blogs;sa=pending', 'name' => $txt['bsblogs_pending_title']);
	$context['page_title'] = $txt['bsblogs_pending_title'];
	$context['sub_template'] = 'bsblogs_admin_comments';
}

function BSBlogs_Censored($text)
{
	censorText($text);
	return $text;
}

/** A description: several lines, encoded, a thousand characters at most. */
function BSBlogs_PostedText($value)
{
	global $smcFunc;

	return is_string($value) ? $smcFunc['substr']($smcFunc['htmlspecialchars'](trim($value), ENT_QUOTES), 0, 1000) : '';
}

/** Everything published, from the totals each blog already keeps. */
function BSBlogs_TotalEntries()
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT COALESCE(SUM(num_entries), 0)
		FROM {db_prefix}bsblogs_blogs
		WHERE status IN (1, 2)'
	);
	list ($total) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	return (int) $total;
}

/** Months with entries, newest first, in the reader's own time zone. */
function BSBlogs_Archive($id_blog)
{
	global $smcFunc, $scripturl, $txt;

	$zone = BSBlogs_UserTimezone();
	$months = array();
	$request = $smcFunc['db_query']('', '
		SELECT posted_time
		FROM {db_prefix}bsblogs_entries
		WHERE id_blog = {int:blog}
			AND status = 1
			AND posted_time <= {int:now}
		ORDER BY posted_time DESC
		LIMIT 5000',
		array('blog' => (int) $id_blog, 'now' => time())
	);
	while ($row = $smcFunc['db_fetch_row']($request))
	{
		$date = new DateTime('@' . (int) $row[0]);
		$key = $date->setTimezone($zone)->format('Y-m');
		$months[$key] = ($months[$key] ?? 0) + 1;
	}
	$smcFunc['db_free_result']($request);

	$archive = array();
	foreach ($months as $key => $count)
		$archive[] = array(
			'key' => $key,
			'name' => ($txt['months_titles'][(int) substr($key, 5)] ?? substr($key, 5)) . ' ' . substr($key, 0, 4),
			'count' => $count,
			'href' => $scripturl . '?action=blogs;blog=' . (int) $id_blog . ';month=' . $key,
		);

	return $archive;
}

function BSBlogs_FindMember($name)
{
	global $sourcedir;

	require_once($sourcedir . '/Subs-Auth.php');
	$found = findMembers(array($name));

	return empty($found) ? 0 : (int) key($found);
}
