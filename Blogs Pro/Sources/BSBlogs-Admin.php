<?php
/**
 * Blogs Pro for SMF 2.1 - admin panel
 *
 * @package BoredSkull:Blogs
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/BSBlogs-Pages.php');

function BSBlogs_Admin()
{
	global $context, $txt;

	isAllowedTo('admin_forum');

	loadLanguage('BSBlogs');
	loadTemplate('BSBlogs');
	loadCSSFile('bsblogs.css', array('minimize' => true), 'smf_bsblogs');

	$subActions = array(
		'settings' => 'BSBlogs_AdminSettings',
		'blogs' => 'BSBlogs_AdminBlogs',
		'comments' => 'BSBlogs_AdminComments',
	);

	$sa = isset($_REQUEST['sa'], $subActions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'settings';

	$context['page_title'] = $txt['bsblogs_admin'];
	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['bsblogs_admin'],
		'description' => $txt['bsblogs_admin_desc'],
		'tabs' => array(
			'settings' => array('description' => $txt['bsblogs_admin_settings_desc']),
			'blogs' => array('description' => $txt['bsblogs_admin_blogs_desc']),
			'comments' => array('description' => $txt['bsblogs_admin_comments_desc']),
		),
	);

	call_helper($subActions[$sa]);
}

function BSBlogs_AdminSettings($return_config = false)
{
	global $context, $txt, $scripturl, $sourcedir;

	require_once($sourcedir . '/ManageServer.php');

	$config_vars = array(
		array('check', 'bsblogs_enabled'),
		'',
		array('int', 'bsblogs_entries_per_page', 'min' => 1, 'max' => 100),
		array('int', 'bsblogs_excerpt_length', 'min' => 40, 'max' => 2000, 'postinput' => $txt['bsblogs_chars']),
		array('check', 'bsblogs_allow_cover'),
		array('check', 'bsblogs_related'),
		array('check', 'bsblogs_likes', 'subtext' => $txt['bsblogs_likes_desc']),
		array('check', 'bsblogs_approve_blogs'),
		'',
		array('check', 'bsblogs_comments_enabled'),
		array('int', 'bsblogs_comments_per_page', 'min' => 1, 'max' => 200),
		array('select', 'bsblogs_comment_approval', array(
			0 => $txt['bsblogs_comment_approval_none'],
			1 => $txt['bsblogs_comment_approval_all'],
			2 => $txt['bsblogs_comment_approval_new'],
		)),
		array('int', 'bsblogs_comment_approval_posts', 'min' => 0, 'max' => 100000),
		array('int', 'bsblogs_comment_max_length', 'min' => 100, 'max' => 65000, 'postinput' => $txt['bsblogs_chars']),
		'',
		array('check', 'bsblogs_infocenter'),
		array('int', 'bsblogs_infocenter_count', 'min' => 1, 'max' => 20),
		array('check', 'bsblogs_rss'),
		'',
		array('permissions', 'bsblog_view'),
		array('permissions', 'bsblog_create'),
		array('permissions', 'bsblog_comment'),
		array('permissions', 'bsblog_moderate'),
	);

	if ($return_config)
		return $config_vars;

	if (isset($_GET['save']))
	{
		checkSession();
		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=bsblogs;sa=settings');
	}

	$context['post_url'] = $scripturl . '?action=admin;area=bsblogs;sa=settings;save';
	$context['settings_title'] = $txt['bsblogs_admin_settings'];
	$context['sub_template'] = 'show_settings';

	prepareDBSettingContext($config_vars);
}

function BSBlogs_AdminBlogs()
{
	global $context, $txt, $scripturl, $smcFunc;

	$context['bsblogs_admin_errors'] = array();

	// Single-blog actions from the list.
	if (!empty($_GET['do']) && !empty($_GET['blog']))
	{
		checkSession('get');

		$id_blog = (int) $_GET['blog'];
		$blog = BSBlogs_LoadBlog($id_blog);
		if (empty($blog))
			fatal_lang_error('bsblogs_no_blog', false);

		$updates = array(
			'approve' => array('status', 1),
			'lock' => array('status', 2),
			'unlock' => array('status', 1),
			'feature' => array('is_featured', 1),
			'unfeature' => array('is_featured', 0),
		);

		if (isset($updates[$_GET['do']]))
		{
			list ($col, $val) = $updates[$_GET['do']];
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}bsblogs_blogs
				SET ' . $col . ' = {int:val}
				WHERE id_blog = {int:blog}',
				array('val' => $val, 'blog' => $id_blog)
			);

			// A newly approved blog may have entries that went live while it was pending.
			if ($_GET['do'] === 'approve' && $blog['status'] == 0)
			{
				BSBlogs_RecountBlog($id_blog);
				BSBlogs_AlertAboutBlog($blog['id_member'], $blog, 'blogapproved');
				call_integration_hook('integrate_bsblogs_blog_approved', array($id_blog));
			}
		}
		elseif ($_GET['do'] === 'delete')
			BSBlogs_DeleteBlog($id_blog);
		elseif ($_GET['do'] === 'recount')
		{
			BSBlogs_RecountBlog($id_blog);
			BSBlogs_RecountFollowers($id_blog);
		}

		redirectexit('action=admin;area=bsblogs;sa=blogs');
	}

	// Create a blog for a member (e.g. a staff/news blog).
	if (isset($_POST['create_blog']))
	{
		checkSession();

		$owner_name = isset($_POST['owner']) && is_string($_POST['owner']) ? trim($_POST['owner']) : '';
		$title = BSBlogs_PostedLine($_POST['title'] ?? '', 100);
		$desc = BSBlogs_PostedText($_POST['description'] ?? '');

		$id_owner = $owner_name === '' ? 0 : BSBlogs_FindMember($owner_name);

		if (empty($id_owner))
			$context['bsblogs_admin_errors'][] = $txt['bsblogs_error_owner'];
		if ($title === '')
			$context['bsblogs_admin_errors'][] = $txt['bsblogs_error_title'];

		if (empty($context['bsblogs_admin_errors']))
		{
			BSBlogs_CreateBlog($id_owner, $title, $desc, 1, !empty($_POST['featured']) ? 1 : 0);
			redirectexit('action=admin;area=bsblogs;sa=blogs');
		}
	}

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}bsblogs_blogs',
		array()
	);
	list ($total) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$per = 30;
	$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
	$context['page_index'] = constructPageIndex($scripturl . '?action=admin;area=bsblogs;sa=blogs', $start, (int) $total, $per);
	$context['bsblogs_blogs'] = BSBlogs_GetBlogs('1=1', array(), $start, $per, 'b.status ASC, b.last_entry_time DESC, b.id_blog DESC');

	$sess = ';' . $context['session_var'] . '=' . $context['session_id'];
	foreach ($context['bsblogs_blogs'] as $id => $blog)
	{
		$base = $scripturl . '?action=admin;area=bsblogs;sa=blogs;blog=' . $id . $sess . ';do=';
		$context['bsblogs_blogs'][$id]['actions'] = array();
		if ($blog['is_pending'])
			$context['bsblogs_blogs'][$id]['actions']['approve'] = $base . 'approve';
		elseif ($blog['is_locked'])
			$context['bsblogs_blogs'][$id]['actions']['unlock'] = $base . 'unlock';
		else
			$context['bsblogs_blogs'][$id]['actions']['lock'] = $base . 'lock';
		$context['bsblogs_blogs'][$id]['actions'][$blog['is_featured'] ? 'unfeature' : 'feature'] = $base . ($blog['is_featured'] ? 'unfeature' : 'feature');
		$context['bsblogs_blogs'][$id]['actions']['recount'] = $base . 'recount';
		$context['bsblogs_blogs'][$id]['actions']['delete'] = $base . 'delete';
	}

	$context['bsblogs_create'] = array(
		'owner' => isset($_POST['owner']) && is_string($_POST['owner']) ? $smcFunc['htmlspecialchars']($_POST['owner'], ENT_QUOTES) : '',
		'title' => isset($_POST['title']) && is_string($_POST['title']) ? $smcFunc['htmlspecialchars']($_POST['title'], ENT_QUOTES) : '',
		'description' => isset($_POST['description']) && is_string($_POST['description']) ? $smcFunc['htmlspecialchars']($_POST['description'], ENT_QUOTES) : '',
	);

	loadJavaScriptFile('suggest.js', array('defer' => false, 'minimize' => true), 'smf_suggest');

	$context['sub_template'] = 'bsblogs_admin_blogs';
}

function BSBlogs_DeleteBlog($id_blog)
{
	global $smcFunc;

	$id_blog = (int) $id_blog;

	call_integration_hook('integrate_bsblogs_blog_deleted', array($id_blog));

	$entries = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_entry
		FROM {db_prefix}bsblogs_entries
		WHERE id_blog = {int:blog}',
		array('blog' => $id_blog)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$entries[] = (int) $row['id_entry'];
	$smcFunc['db_free_result']($request);

	foreach (array_chunk($entries, 200) as $chunk)
		BSBlogs_DeleteEntries($chunk);

	// These alerts point at the blog itself.
	BSBlogs_DeleteAlerts('content_id = {int:blog} AND content_action IN ({array_string:blog_alerts})', array('blog' => $id_blog, 'blog_alerts' => BSBlogs_BlogAlerts()));

	foreach (array('bsblogs_categories', 'bsblogs_follows', 'bsblogs_authors', 'bsblogs_blogs') as $table)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}' . $table . '
			WHERE id_blog = {int:blog}',
			array('blog' => $id_blog)
		);

	BSBlogs_UpdateNextDue();
}

function BSBlogs_AdminComments()
{
	global $context, $txt, $scripturl, $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}bsblogs_comments
		WHERE approved = {int:zero}',
		array('zero' => 0)
	);
	list ($total) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$per = 30;
	$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
	$context['page_index'] = constructPageIndex($scripturl . '?action=admin;area=bsblogs;sa=comments', $start, (int) $total, $per);

	$request = $smcFunc['db_query']('', '
		SELECT cm.id_comment, cm.id_member, cm.poster_name, cm.body, cm.posted_time,
			e.id_entry, e.subject, b.id_blog, b.title AS blog_title, mem.real_name
		FROM {db_prefix}bsblogs_comments AS cm
			INNER JOIN {db_prefix}bsblogs_entries AS e ON (e.id_entry = cm.id_entry)
			INNER JOIN {db_prefix}bsblogs_blogs AS b ON (b.id_blog = e.id_blog)
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = cm.id_member)
		WHERE cm.approved = {int:zero}
		ORDER BY cm.posted_time ASC
		LIMIT {int:start}, {int:limit}',
		array('zero' => 0, 'start' => $start, 'limit' => $per)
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
			'approve_href' => $scripturl . '?action=blogs;sa=approvecomment;from=admin;comment=' . $row['id_comment'] . $sess,
			'delete_href' => $scripturl . '?action=blogs;sa=deletecomment;from=admin;comment=' . $row['id_comment'] . $sess,
		);
	}
	$smcFunc['db_free_result']($request);

	$context['sub_template'] = 'bsblogs_admin_comments';
}
