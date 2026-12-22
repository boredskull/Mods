<?php
/**
 * Blogs Pro for SMF 2.1 - templates
 *
 * @package BoredSkull:Blogs
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

/* ------------------------------------------------------------------------
 * Shared pieces
 * --------------------------------------------------------------------- */

function bsblogs_toolbar()
{
	global $context, $txt, $scripturl;

	echo '
	<div class="bsb_toolbar">
		<form class="bsb_search" action="', $scripturl, '" method="get" accept-charset="', $context['character_set'], '">
			<input type="hidden" name="action" value="blogs">
			<input type="search" name="q" value="', $context['bsblogs_search'] ?? '', '" placeholder="', $txt['bsblogs_search_placeholder'], '" aria-label="', $txt['bsblogs_search'], '">
			<button type="submit" class="button">', $txt['bsblogs_search'], '</button>
		</form>
		<div class="bsb_toolbar_links">
			<a class="button" href="', $scripturl, '?action=blogs">', $txt['bsblogs_latest'], '</a>
			<a class="button" href="', $scripturl, '?action=blogs;sa=directory">', $txt['bsblogs_directory'], '</a>';

	if (!$context['user']['is_guest'])
		echo '
			<a class="button" href="', $scripturl, '?action=blogs;sa=following">', $txt['bsblogs_following'], '</a>';

	if (!empty($context['bsblogs_my_blog']))
		echo '
			<a class="button active" href="', $scripturl, '?action=blogs;blog=', $context['bsblogs_my_blog'], '">', $txt['bsblogs_my_blog'], '</a>';
	elseif (!empty($context['bsblogs_can_create']))
		echo '
			<a class="button active" href="', $scripturl, '?action=blogs;sa=myblog">', $txt['bsblogs_start_blog'], '</a>';

	echo '
		</div>
	</div>';
}

function bsblogs_entry_card($entry, $show_blog = true)
{
	global $txt;

	echo '
		<article class="bsb_card', $entry['is_pinned'] ? ' bsb_pinned' : '', '">
			<a class="bsb_card_cover', empty($entry['cover']) ? ' bsb_nocover' : '', '" href="', $entry['href'], '"', !empty($entry['cover']) ? ' style="background-image: url(\'' . $entry['cover'] . '\');"' : '', ' aria-hidden="true" tabindex="-1">';

	if (empty($entry['cover']))
		echo '<span>', $entry['blog']['title'], '</span>';

	echo '</a>
			<div class="bsb_card_body">
				<div class="bsb_badges">';

	if ($entry['is_pinned'])
		echo '<span class="bsb_badge bsb_badge_pin">', $txt['bsblogs_pinned'], '</span>';
	if ($entry['is_draft'])
		echo '<span class="bsb_badge bsb_badge_draft">', $txt['bsblogs_draft'], '</span>';
	if ($entry['is_scheduled'])
		echo '<span class="bsb_badge bsb_badge_sched" title="', $entry['time'], '">', $txt['bsblogs_scheduled'], '</span>';
	if (!empty($entry['category']['name']))
		echo '<a class="bsb_badge" href="', $entry['category']['href'], '">', $entry['category']['name'], '</a>';

	echo '
				</div>
				<h3 class="bsb_card_title"><a href="', $entry['href'], '">', $entry['subject'], '</a></h3>
				<p class="bsb_card_excerpt">', $entry['excerpt'], '</p>
				<div class="bsb_meta">';

	if ($show_blog)
		echo '<a href="', $entry['blog']['href'], '">', $entry['blog']['title'], '</a> &middot; ';

	echo !empty($entry['author']['href']) ? '<a href="' . $entry['author']['href'] . '">' . $entry['author']['name'] . '</a>' : $entry['author']['name'], '
					<br><time datetime="', $entry['iso'], '">', $entry['time'], '</time>
					&middot; ', sprintf($txt['bsblogs_min_read'], $entry['reading_time']), '
					&middot; <span title="', $txt['bsblogs_comments'], '"><span class="main_icons im_on"></span> ', $entry['comments'], '</span>
				</div>
			</div>
		</article>';
}

function bsblogs_blog_tile($blog)
{
	global $txt;

	echo '
		<a class="bsb_blogtile" href="', $blog['href'], '">
			<span class="bsb_initial">', $blog['initial'], '</span>
			<span class="bsb_blogtile_text">
				<strong>', $blog['title'], '</strong>
				<small>', $blog['owner']['name'], ' &middot; ', sprintf($blog['entries'] == 1 ? $txt['bsblogs_n_entry'] : $txt['bsblogs_n_entries'], $blog['entries']), '</small>
			</span>
		</a>';
}

/** Member name suggestions for one text box. SMF looks the object up by name, so it has to be global. */
function bsblogs_suggest($id)
{
	echo '
	<script>
		if (typeof smc_AutoSuggest !== "undefined")
			var o_', $id, ' = new smc_AutoSuggest({
				sSelf: "o_', $id, '",
				sSessionId: smf_session_id,
				sSessionVar: smf_session_var,
				sSuggestId: "', $id, '",
				sControlId: "', $id, '",
				sSearchType: "member",
				bItemList: false
			});
	</script>';
}

function bsblogs_errors($errors)
{
	global $txt;

	if (empty($errors))
		return;

	echo '
	<div class="errorbox">
		<strong>', $txt['bsblogs_errors_title'], '</strong>
		<ul>';
	foreach ($errors as $error)
		echo '
			<li>', $error, '</li>';
	echo '
		</ul>
	</div>';
}

/* ------------------------------------------------------------------------
 * Blogs home
 * --------------------------------------------------------------------- */

function template_bsblogs_index()
{
	global $context, $txt;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $context['bsblogs_heading'];

	if (!empty($context['bsblogs_feed_url']))
		echo '
			<a class="bsb_rss floatright" href="', $context['bsblogs_feed_url'], '" title="', $txt['bsblogs_feed'], '"><span class="bsb_feed_icon"></span></a>';

	echo '
		</h3>
	</div>';

	bsblogs_toolbar();

	if (!empty($context['bsblogs_featured']))
	{
		echo '
	<div class="bsb_section">
		<h4 class="bsb_heading">', $txt['bsblogs_featured_blogs'], '</h4>
		<div class="bsb_featured">';
		foreach ($context['bsblogs_featured'] as $blog)
			echo '
			<a class="bsb_feature windowbg" href="', $blog['href'], '">
				<span class="bsb_initial bsb_initial_lg">', $blog['initial'], '</span>
				<strong>', $blog['title'], '</strong>
				<small>', $blog['owner']['name'], '</small>
				<span class="bsb_feature_desc">', $blog['description'], '</span>
			</a>';
		echo '
		</div>
	</div>';
	}

	echo '
	<div class="bsb_layout">
		<div class="bsb_main">';

	if ($context['bsblogs_tag'] !== '')
		echo '
			<div class="information">', sprintf($txt['bsblogs_tagged'], '<strong>#' . $context['bsblogs_tag'] . '</strong>'), ' &middot; <a href="', $GLOBALS['scripturl'], '?action=blogs">', $txt['bsblogs_all_entries'], '</a></div>';
	if ($context['bsblogs_search'] !== '')
		echo '
			<div class="information">', sprintf($txt['bsblogs_search_results'], $context['bsblogs_search'], $context['bsblogs_total']), '</div>';

	if (empty($context['bsblogs_entries']))
		echo '
			<div class="windowbg bsb_empty">', $txt[$context['bsblogs_sa'] === 'following' ? 'bsblogs_following_none' : 'bsblogs_no_entries'], '</div>';
	else
	{
		echo '
			<div class="bsb_grid">';
		foreach ($context['bsblogs_entries'] as $entry)
			bsblogs_entry_card($entry);
		echo '
			</div>
			<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
	}

	echo '
		</div>
		<aside class="bsb_side">
			<div class="title_bar"><h4 class="titlebg">', $txt['bsblogs_active_blogs'], '</h4></div>
			<div class="windowbg bsb_side_box">';

	if (empty($context['bsblogs_sidebar_blogs']))
		echo '
				<p class="centertext">', $txt['bsblogs_no_blogs'], '</p>';
	else
		foreach ($context['bsblogs_sidebar_blogs'] as $blog)
			bsblogs_blog_tile($blog);

	echo '
				<a class="bsb_more" href="', $GLOBALS['scripturl'], '?action=blogs;sa=directory">', $txt['bsblogs_view_all_blogs'], ' &rsaquo;</a>
			</div>';

	if (!empty($context['bsblogs_popular']))
	{
		echo '
			<div class="title_bar"><h4 class="titlebg">', $txt['bsblogs_most_read'], '</h4></div>
			<div class="windowbg bsb_side_box">
				<ul class="bsb_catlist">';
		foreach ($context['bsblogs_popular'] as $entry)
			echo '
					<li><a href="', $entry['href'], '">', $entry['subject'], '</a> <span class="bsb_count">', $entry['views'], '</span></li>';
		echo '
				</ul>
			</div>';
	}

	echo '
		</aside>
	</div>';
}

/* ------------------------------------------------------------------------
 * Directory
 * --------------------------------------------------------------------- */

function template_bsblogs_directory()
{
	global $context, $txt, $scripturl;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsblogs_directory'], '</h3>
	</div>';

	bsblogs_toolbar();

	echo '
	<div class="bsb_sortbar">
		', $txt['bsblogs_sort_by'], ':';
	foreach ($context['bsblogs_sorts'] as $sort)
		echo '
		<a href="', $scripturl, '?action=blogs;sa=directory;sort=', $sort, '"', $context['bsblogs_sort'] === $sort ? ' class="active"' : '', '>', $txt['bsblogs_sort_' . $sort], '</a>';
	echo '
	</div>';

	if (empty($context['bsblogs_blogs']))
	{
		echo '
	<div class="windowbg bsb_empty">', $txt['bsblogs_no_blogs'], '</div>';
		return;
	}

	echo '
	<div class="bsb_dir">';
	foreach ($context['bsblogs_blogs'] as $blog)
	{
		echo '
		<div class="windowbg bsb_dir_item">
			<a class="bsb_initial bsb_initial_lg" href="', $blog['href'], '">', $blog['initial'], '</a>
			<div class="bsb_dir_text">
				<h4><a href="', $blog['href'], '">', $blog['title'], '</a>', $blog['is_featured'] ? ' <span class="bsb_badge bsb_badge_pin">' . $txt['bsblogs_featured'] . '</span>' : '', $blog['is_locked'] ? ' <span class="bsb_badge">' . $txt['bsblogs_locked'] . '</span>' : '', '</h4>
				<div class="bsb_meta">', $txt['bsblogs_by_member'], ' ', !empty($blog['owner']['href']) ? '<a href="' . $blog['owner']['href'] . '">' . $blog['owner']['name'] . '</a>' : $blog['owner']['name'], '</div>
				<p>', $blog['description'], '</p>
			</div>
			<ul class="bsb_stats">
				<li><strong>', $blog['entries'], '</strong> ', $blog['entries'] == 1 ? $txt['bsblogs_one_entry'] : $txt['bsblogs_entries'], '</li>
				<li><strong>', $blog['comments'], '</strong> ', $blog['comments'] == 1 ? $txt['bsblogs_one_comment'] : $txt['bsblogs_comments_lower'], '</li>
				<li><strong>', $blog['followers'], '</strong> ', $blog['followers'] == 1 ? $txt['bsblogs_one_follower'] : $txt['bsblogs_followers'], '</li>
				<li class="bsb_meta">', $blog['last_entry'] !== '' ? $txt['bsblogs_last_entry'] . ': ' . $blog['last_entry'] : $txt['bsblogs_no_entries_yet'], '</li>
			</ul>
		</div>';
	}
	echo '
	</div>
	<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
}

/* ------------------------------------------------------------------------
 * Single blog
 * --------------------------------------------------------------------- */

function template_bsblogs_view_blog()
{
	global $context, $txt, $scripturl;

	$blog = $context['bsblogs_blog'];

	echo '
	<div class="bsb_hero windowbg">
		<div class="bsb_hero_avatar">';
	if (!empty($blog['owner']['avatar']))
		echo '<img src="', $blog['owner']['avatar'], '" alt="">';
	else
		echo '<span class="bsb_initial bsb_initial_xl">', $blog['initial'], '</span>';
	echo '
		</div>
		<div class="bsb_hero_text">
			<h2>', $blog['title'];
	if ($blog['is_pending'])
		echo ' <span class="bsb_badge bsb_badge_draft">', $txt['bsblogs_pending'], '</span>';
	if ($blog['is_locked'])
		echo ' <span class="bsb_badge">', $txt['bsblogs_locked'], '</span>';
	echo '</h2>
			<div class="bsb_meta">', $txt['bsblogs_by_member'], ' ', !empty($blog['owner']['href']) ? '<a href="' . $blog['owner']['href'] . '">' . $blog['owner']['name'] . '</a>' : $blog['owner']['name'];
	foreach ($context['bsblogs_authors'] as $author)
		echo ', <a href="', $author['href'], '">', $author['name'], '</a>';
	echo ' &middot; ', sprintf($txt['bsblogs_started'], $blog['created']), '</div>';
	if ($blog['description'] !== '')
		echo '
			<p class="bsb_hero_desc">', $blog['description'], '</p>';
	echo '
			<ul class="bsb_inline_stats">
				<li><strong>', $blog['entries'], '</strong> ', $blog['entries'] == 1 ? $txt['bsblogs_one_entry'] : $txt['bsblogs_entries'], '</li>
				<li><strong>', $blog['comments'], '</strong> ', $blog['comments'] == 1 ? $txt['bsblogs_one_comment'] : $txt['bsblogs_comments_lower'], '</li>
				<li><strong>', $blog['followers'], '</strong> ', $blog['followers'] == 1 ? $txt['bsblogs_one_follower'] : $txt['bsblogs_followers'], '</li>
			</ul>
		</div>
		<div class="bsb_hero_actions">';

	if (!empty($context['bsblogs_can_post']))
		echo '
			<a class="button active" href="', $blog['post_href'], '">', $txt['bsblogs_new_entry'], '</a>';
	if (!empty($context['bsblogs_pending_count']))
		echo '
			<a class="button" href="', $GLOBALS['scripturl'], '?action=blogs;sa=pending">', sprintf($txt['bsblogs_pending_link'], $context['bsblogs_pending_count']), '</a>';
	if (!empty($context['bsblogs_can_manage']))
		echo '
			<a class="button" href="', $blog['settings_href'], '">', $txt['bsblogs_blog_settings'], '</a>';
	if (!$context['user']['is_guest'] && $blog['owner']['id'] != $context['user']['id'] && !$blog['is_pending'])
		echo '
			<a class="button" href="', $blog['follow_href'], '">', $context['bsblogs_is_following'] ? $txt['bsblogs_unfollow'] : $txt['bsblogs_follow'], '</a>';
	if (!empty($context['bsblogs_feed_url']))
		echo '
			<a class="button" href="', $context['bsblogs_feed_url'], '"><span class="bsb_feed_icon"></span> ', $txt['bsblogs_feed'], '</a>';

	echo '
		</div>
	</div>';

	if ($blog['is_pending'])
		echo '
	<div class="noticebox">', $txt['bsblogs_pending_notice'], '</div>';

	echo '
	<div class="bsb_layout">
		<div class="bsb_main">';

	if (empty($context['bsblogs_entries']))
		echo '
			<div class="windowbg bsb_empty">', $txt['bsblogs_no_entries'], !empty($context['bsblogs_can_post']) ? ' <a href="' . $blog['post_href'] . '">' . $txt['bsblogs_write_first'] . '</a>' : '', '</div>';
	else
	{
		echo '
			<div class="bsb_grid">';
		foreach ($context['bsblogs_entries'] as $entry)
			bsblogs_entry_card($entry, false);
		echo '
			</div>
			<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
	}

	echo '
		</div>
		<aside class="bsb_side">
			<div class="title_bar"><h4 class="titlebg">', $txt['bsblogs_categories'], '</h4></div>
			<div class="windowbg bsb_side_box">
				<ul class="bsb_catlist">
					<li', empty($context['bsblogs_cat']) && $context['bsblogs_month'] === '' ? ' class="active"' : '', '><a href="', $blog['href'], '">', $txt['bsblogs_all_entries'], '</a></li>';
	foreach ($context['bsblogs_categories'] as $cat)
		echo '
					<li', $cat['selected'] ? ' class="active"' : '', '><a href="', $cat['href'], '">', $cat['name'], '</a> <span class="bsb_count">', $cat['count'], '</span></li>';
	echo '
				</ul>
			</div>';

	if (!empty($context['bsblogs_archive']))
	{
		echo '
			<div class="title_bar"><h4 class="titlebg">', $txt['bsblogs_archive'], '</h4></div>
			<div class="windowbg bsb_side_box">
				<ul class="bsb_catlist bsb_archive">';
		foreach ($context['bsblogs_archive'] as $month)
			echo '
					<li', $context['bsblogs_month'] === $month['key'] ? ' class="active"' : '', '><a href="', $month['href'], '">', $month['name'], '</a> <span class="bsb_count">', $month['count'], '</span></li>';
		echo '
				</ul>
			</div>';
	}

	echo '
		</aside>
	</div>';
}

/* ------------------------------------------------------------------------
 * Single entry
 * --------------------------------------------------------------------- */

function template_bsblogs_entry()
{
	global $context, $txt, $scripturl;

	$entry = $context['bsblogs_entry'];
	$blog = $context['bsblogs_blog'];
	$author = $context['bsblogs_author'];

	echo '
	<article class="bsb_entry windowbg">';

	if (!empty($entry['cover']))
		echo '
		<div class="bsb_entry_cover" style="background-image: url(\'', $entry['cover'], '\');"></div>';

	echo '
		<header class="bsb_entry_head">
			<div class="bsb_badges">';
	if ($entry['is_draft'])
		echo '<span class="bsb_badge bsb_badge_draft">', $txt['bsblogs_draft'], '</span>';
	if ($entry['is_scheduled'])
		echo '<span class="bsb_badge bsb_badge_sched">', sprintf($txt['bsblogs_scheduled_for'], $entry['time']), '</span>';
	if ($entry['is_pinned'])
		echo '<span class="bsb_badge bsb_badge_pin">', $txt['bsblogs_pinned'], '</span>';
	if (!empty($entry['category']['name']))
		echo '<a class="bsb_badge" href="', $entry['category']['href'], '">', $entry['category']['name'], '</a>';
	echo '
			</div>
			<h1 class="bsb_entry_title">', $entry['subject'], '</h1>
			<div class="bsb_byline">';
	if (!empty($author['avatar']))
		echo '<img class="bsb_avatar" src="', $author['avatar'], '" alt="">';
	echo '
				<div>
					<strong>', !empty($author['href']) ? '<a href="' . $author['href'] . '">' . $author['name'] . '</a>' : $author['name'], '</strong>
					', $txt['bsblogs_in'], ' <a href="', $blog['href'], '">', $blog['title'], '</a><br>
					<span class="bsb_meta"><time datetime="', $entry['iso'], '">', $entry['time'], '</time>
					&middot; ', sprintf($txt['bsblogs_min_read'], $entry['reading_time']), '
					&middot; ', sprintf($txt['bsblogs_n_views'], $entry['views']);
	if (!empty($entry['modified']))
		echo '
					&middot; <em>', sprintf($txt['bsblogs_edited'], $entry['modified']), '</em>';
	echo '</span>
				</div>
			</div>';

	if ($entry['can_edit'])
		echo '
			<div class="bsb_entry_tools">
				<a class="button" href="', $entry['edit_href'], '">', $txt['modify'], '</a>
				<a class="button you_sure" href="', $entry['delete_href'], '" data-confirm="', $txt['bsblogs_delete_entry_confirm'], '">', $txt['delete'], '</a>
			</div>';

	echo '
		</header>
		<div class="bsb_entry_body">', $entry['body'], '</div>';

	if (!empty($entry['tags']))
	{
		echo '
		<div class="bsb_tags" aria-label="', $txt['bsblogs_tags'], '">';
		foreach ($entry['tags'] as $tag)
			echo '
			<a class="bsb_badge" href="', $tag['href'], '">#', $tag['name'], '</a>';
		echo '
		</div>';
	}

	echo '
		<footer class="bsb_entry_foot">';

	// SMF Likes for the entry.
	if (!empty($context['bsblogs_likes']))
	{
		$likes = $context['bsblogs_likes'];
		echo '
			<span id="bsb_likes" class="bsb_likes">';
		if ($likes['can_like'])
			echo '<a class="button" href="', $likes['href'], '">', $likes['mine'] ? $txt['unlike'] : $txt['like'], '</a> ';
		if ($likes['count'])
			echo '<span class="bsb_meta">', sprintf($txt['bsblogs_like_count'], comma_format($likes['count'])), '</span>';
		echo '</span>';
	}

	if (!$context['user']['is_guest'] && $blog['owner']['id'] != $context['user']['id'])
		echo '
			<a class="button" href="', $blog['follow_href'], ';entry=', $entry['id'], '">', $context['bsblogs_is_following'] ? $txt['bsblogs_unfollow_blog'] : $txt['bsblogs_follow_blog'], '</a>';

	echo '
			<div class="bsb_prevnext">';
	if (!empty($context['bsblogs_prev']))
		echo '
				<a class="bsb_prev" href="', $context['bsblogs_prev']['href'], '"><small>&lsaquo; ', $txt['bsblogs_previous'], '</small>', $context['bsblogs_prev']['subject'], '</a>';
	if (!empty($context['bsblogs_next']))
		echo '
				<a class="bsb_next" href="', $context['bsblogs_next']['href'], '"><small>', $txt['bsblogs_next'], ' &rsaquo;</small>', $context['bsblogs_next']['subject'], '</a>';
	echo '
			</div>
		</footer>
	</article>';

	// About the author.
	if (!empty($author['id']))
	{
		echo '
	<div class="bsb_author windowbg">';
		if (!empty($author['avatar']))
			echo '
		<img class="bsb_avatar bsb_avatar_lg" src="', $author['avatar'], '" alt="">';
		echo '
		<div>
			<strong><a href="', $author['href'], '">', $author['name'], '</a></strong>', !empty($author['group']) ? ' <span class="bsb_meta">' . $author['group'] . '</span>' : '', '
			<div class="bsb_meta">', sprintf($txt['bsblogs_author_line'], $blog['title']), ' &middot; ', sprintf($blog['entries'] == 1 ? $txt['bsblogs_n_entry'] : $txt['bsblogs_n_entries'], $blog['entries']), ' &middot; ', $blog['followers'], ' ', $blog['followers'] == 1 ? $txt['bsblogs_one_follower'] : $txt['bsblogs_followers'], '</div>
			<a href="', $blog['href'], '">', $txt['bsblogs_more_from'], ' &rsaquo;</a>
		</div>
	</div>';
	}

	// Related.
	if (!empty($context['bsblogs_related']))
	{
		echo '
	<div class="bsb_section">
		<h4 class="bsb_heading">', $txt['bsblogs_related_title'], '</h4>
		<div class="bsb_grid bsb_grid_3">';
		foreach ($context['bsblogs_related'] as $rel)
			bsblogs_entry_card($rel, false);
		echo '
		</div>
	</div>';
	}

	// Comments.
	echo '
	<div class="cat_bar" id="comments">
		<h3 class="catbg">', $txt['bsblogs_comments'], ' (', $context['bsblogs_comment_count'], ')</h3>
	</div>';

	if (!empty($context['bsblogs_comment_pending']))
		echo '
	<div class="noticebox">', $txt['bsblogs_comment_awaiting'], '</div>';

	if (empty($context['bsblogs_comments']))
		echo '
	<div class="windowbg bsb_empty">', $txt['bsblogs_no_comments'], '</div>';
	else
	{
		foreach ($context['bsblogs_comments'] as $comment)
		{
			echo '
	<div class="windowbg bsb_comment', $comment['approved'] ? '' : ' bsb_unapproved', $comment['author']['is_entry_author'] ? ' bsb_by_author' : '', '" id="c', $comment['id'], '">
		<div class="bsb_comment_side">';
			if (!empty($comment['author']['avatar']))
				echo '<img class="bsb_avatar" src="', $comment['author']['avatar'], '" alt="">';
			echo '
		</div>
		<div class="bsb_comment_main">
			<div class="bsb_comment_head">
				<strong>', !empty($comment['author']['href']) ? '<a href="' . $comment['author']['href'] . '">' . $comment['author']['name'] . '</a>' : $comment['author']['name'], '</strong>';
			if ($comment['author']['is_entry_author'])
				echo ' <span class="bsb_badge bsb_badge_pin">', $txt['bsblogs_author'], '</span>';
			if (!$comment['approved'])
				echo ' <span class="bsb_badge bsb_badge_draft">', $txt['bsblogs_awaiting_approval'], '</span>';
			echo '
				<a class="bsb_meta" href="#c', $comment['id'], '"><time datetime="', $comment['iso'], '">', $comment['time'], '</time></a>';
			if (!empty($comment['modified']))
				echo ' <em class="bsb_meta">', sprintf($txt['bsblogs_edited'], $comment['modified']), '</em>';
			echo '
				<span class="bsb_comment_tools">';
			if ($comment['can_approve'])
				echo '<a href="', $comment['approve_href'], '">', $txt['approve'], '</a>';
			if ($comment['can_edit'])
				echo '<a href="', $comment['edit_href'], '">', $txt['modify'], '</a>';
			if ($comment['can_delete'])
				echo '<a class="you_sure" href="', $comment['delete_href'], '" data-confirm="', $txt['bsblogs_delete_comment_confirm'], '">', $txt['delete'], '</a>';
			echo '</span>
			</div>
			<div class="bsb_comment_body">', $comment['body'], '</div>
		</div>
	</div>';
		}

		echo '
	<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
	}

	if (!empty($context['bsblogs_can_comment']))
	{
		echo '
	<form class="windowbg bsb_comment_form" id="bsb_comment_form" action="', $scripturl, '?action=blogs;sa=comment#bsb_comment_form" method="post" accept-charset="', $context['character_set'], '">', $context['bsblogs_comment_error'] !== '' ? '
		<div class="errorbox" role="alert">' . $context['bsblogs_comment_error'] . '</div>' : '', '
		<label for="comment_body"><strong>', $txt['bsblogs_leave_comment'], '</strong></label>
		<textarea id="comment_body" name="comment_body" rows="5" maxlength="', $context['bsblogs_comment_max'], '" required>', $context['bsblogs_comment_text'], '</textarea>
		<div class="bsb_form_foot">
			<span class="bsb_meta">', $txt['bsblogs_bbc_allowed'], '</span>
			<input type="hidden" name="entry" value="', $entry['id'], '">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="submit" class="button" value="', $txt['bsblogs_post_comment'], '">
		</div>
	</form>';
	}
	elseif ($context['user']['is_guest'])
		echo '
	<div class="information">', sprintf($txt['bsblogs_login_to_comment'], $scripturl . '?action=login'), '</div>';
	elseif (!empty($context['bsblogs_comments_closed']))
		echo '
	<div class="information">', $txt['bsblogs_comments_closed'], '</div>';
}

/* ------------------------------------------------------------------------
 * Entry editor
 * --------------------------------------------------------------------- */

function template_bsblogs_post()
{
	global $context, $txt, $scripturl;

	$f = $context['bsblogs_form'];

	echo '
	<form action="', $scripturl, '?action=blogs;sa=save" method="post" accept-charset="', $context['character_set'], '" name="postmodify" id="postmodify" class="flow_hidden" onsubmit="submitonce(this);">
		<div class="cat_bar">
			<h3 class="catbg">', $context['page_title'], ' &middot; ', $context['bsblogs_blog']['title'], '</h3>
		</div>';

	bsblogs_errors($context['bsblogs_errors'] ?? array());

	if (isset($context['bsblogs_preview']))
		echo '
		<div class="windowbg bsb_preview">
			<div class="bsb_meta">', $txt['bsblogs_preview_note'], '</div>
			<h1 class="bsb_entry_title">', $context['bsblogs_preview']['subject'], '</h1>
			<div class="bsb_entry_body">', $context['bsblogs_preview']['body'], '</div>
		</div>';

	echo '
		<div class="bsb_editor_layout">
			<div class="roundframe bsb_editor_main">
				<dl class="settings bsb_fullwidth">
					<dt><label for="bsb_subject"><strong>', $txt['bsblogs_entry_title'], '</strong></label></dt>
					<dd><input type="text" id="bsb_subject" name="subject" value="', $f['subject'], '" maxlength="150" required class="bsb_input_full"></dd>
				</dl>
				<div id="post_area">';

	template_control_richedit($context['post_box_name'], 'smileyBox_message', 'bbcBox_message');

	echo '
				</div>
			</div>
			<div class="roundframe bsb_editor_side">
				<h4 class="bsb_heading">', $txt['bsblogs_publishing'], '</h4>
				<label class="bsb_field">', $txt['bsblogs_category'], '
					<select name="id_cat">
						<option value="0">', $txt['bsblogs_uncategorised'], '</option>';
	foreach ($context['bsblogs_categories'] as $cat)
		echo '
						<option value="', $cat['id'], '"', $f['id_cat'] == $cat['id'] ? ' selected' : '', '>', $cat['name'], '</option>';
	echo '
					</select>
				</label>
				<a class="bsb_small" href="', $context['bsblogs_blog']['settings_href'], '">', $txt['bsblogs_manage_categories'], '</a>
				<label class="bsb_field">', $txt['bsblogs_tags'], '
					<input type="text" name="tags" value="', $f['tags'], '" maxlength="400">
					<small class="bsb_meta">', $txt['bsblogs_tags_help'], '</small>
				</label>';

	if ($f['allow_cover'])
		echo '
				<label class="bsb_field">', $txt['bsblogs_cover'], '
					<input type="url" name="cover_url" value="', $f['cover_url'], '" placeholder="https://" maxlength="255">
					<small class="bsb_meta">', $txt['bsblogs_cover_help'], '</small>
				</label>';

	echo '
				<label class="bsb_field">', $txt['bsblogs_schedule'], '
					<input type="datetime-local" name="schedule" value="', $f['schedule'], '">
					<small class="bsb_meta">', sprintf($txt['bsblogs_schedule_help'], $f['timezone']), '</small>
				</label>
				<label class="bsb_check"><input type="checkbox" name="allow_comments" value="1"', $f['allow_comments'] ? ' checked' : '', '> ', $txt['bsblogs_allow_comments'], '</label>
				<label class="bsb_check"><input type="checkbox" name="is_pinned" value="1"', $f['is_pinned'] ? ' checked' : '', '> ', $txt['bsblogs_pin_entry'], '</label>
				<div class="bsb_publish_buttons">
					<input type="hidden" name="blog" value="', $f['id_blog'], '">
					<input type="hidden" name="entry" value="', $f['id_entry'], '">
					<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
					<input type="submit" name="publish" class="button active" value="', $f['is_new'] || $f['is_draft'] ? $txt['bsblogs_publish'] : $txt['bsblogs_update'], '">
					<input type="submit" name="preview" class="button" value="', $txt['preview'], '">
					<input type="submit" name="save_draft" class="button" value="', $f['is_new'] || $f['is_draft'] ? $txt['bsblogs_save_draft'] : $txt['bsblogs_unpublish'], '">
				</div>
			</div>
		</div>
	</form>';
}

/* ------------------------------------------------------------------------
 * Create blog / blog settings / edit comment
 * --------------------------------------------------------------------- */

function template_bsblogs_create()
{
	global $context, $txt, $scripturl;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsblogs_create_blog'], '</h3>
	</div>';

	bsblogs_errors($context['bsblogs_errors']);

	if (!empty($context['bsblogs_create']['needs_approval']))
		echo '
	<div class="information">', $txt['bsblogs_create_needs_approval'], '</div>';

	echo '
	<form class="roundframe" action="', $scripturl, '?action=blogs;sa=myblog" method="post" accept-charset="', $context['character_set'], '">
		<p>', $txt['bsblogs_create_intro'], '</p>
		<dl class="settings">
			<dt><label for="bsb_title"><strong>', $txt['bsblogs_blog_title'], '</strong></label></dt>
			<dd><input type="text" id="bsb_title" name="title" value="', $context['bsblogs_create']['title'], '" maxlength="100" required class="bsb_input_full"></dd>
			<dt><label for="bsb_desc"><strong>', $txt['bsblogs_blog_description'], '</strong></label><br><span class="smalltext">', $txt['bsblogs_blog_description_help'], '</span></dt>
			<dd><textarea id="bsb_desc" name="description" rows="4" maxlength="1000" class="bsb_input_full">', $context['bsblogs_create']['description'], '</textarea></dd>
		</dl>
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		<input type="submit" name="create_blog" class="button" value="', $txt['bsblogs_create_blog'], '">
	</form>';
}

function template_bsblogs_settings()
{
	global $context, $txt, $scripturl;

	$blog = $context['bsblogs_blog'];

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsblogs_blog_settings'], ' &middot; ', $blog['title'], '</h3>
	</div>';

	if (!empty($context['bsblogs_saved']))
		echo '
	<div class="infobox">', $txt['bsblogs_settings_saved'], '</div>';

	bsblogs_errors($context['bsblogs_errors']);

	echo '
	<form class="roundframe" action="', $scripturl, '?action=blogs;sa=settings;blog=', $blog['id'], '" method="post" accept-charset="', $context['character_set'], '">
		<dl class="settings">
			<dt><label for="bsb_title"><strong>', $txt['bsblogs_blog_title'], '</strong></label></dt>
			<dd><input type="text" id="bsb_title" name="title" value="', $blog['raw_title'], '" maxlength="100" required class="bsb_input_full"></dd>
			<dt><label for="bsb_desc"><strong>', $txt['bsblogs_blog_description'], '</strong></label></dt>
			<dd><textarea id="bsb_desc" name="description" rows="4" maxlength="1000" class="bsb_input_full">', $blog['raw_description'], '</textarea></dd>
			<dt><label for="bsb_authors"><strong>', $txt['bsblogs_authors'], '</strong></label><br><span class="smalltext">', $txt['bsblogs_authors_help'], '</span></dt>
			<dd>';

	foreach ($context['bsblogs_authors'] as $author)
		echo '
				<div>', $author['name'], ' <label class="smalltext"><input type="checkbox" name="author_remove[', $author['id'], ']" value="1"> ', $txt['bsblogs_author_remove'], '</label></div>';

	echo '
				<input type="text" id="bsb_authors" name="new_authors" value="" placeholder="', $txt['bsblogs_authors_add'], '" class="bsb_input_full">
			</dd>';

	if (!empty($context['bsblogs_can_moderate']))
		echo '
			<dt><label for="bsb_owner"><strong>', $txt['bsblogs_owner'], '</strong></label><br><span class="smalltext">', $txt['bsblogs_owner_help'], '</span></dt>
			<dd><input type="text" id="bsb_owner" name="owner" value="', $blog['owner']['href'] !== '' ? $blog['owner']['name'] : '', '"></dd>';

	echo '
			<dt><label for="bsb_allow"><strong>', $txt['bsblogs_blog_allow_comments'], '</strong></label></dt>
			<dd><input type="checkbox" id="bsb_allow" name="allow_comments" value="1"', $blog['allow_comments'] ? ' checked' : '', '></dd>
		</dl>
		<h4 class="bsb_heading">', $txt['bsblogs_categories'], '</h4>';

	if (!empty($context['bsblogs_categories']))
	{
		echo '
		<table class="table_grid bsb_cat_table">
			<thead>
				<tr class="title_bar">
					<th>', $txt['bsblogs_cat_name'], '</th>
					<th>', $txt['bsblogs_cat_order'], '</th>
					<th>', $txt['delete'], '</th>
				</tr>
			</thead>
			<tbody>';
		foreach ($context['bsblogs_categories'] as $cat)
			echo '
				<tr class="windowbg">
					<td><input type="text" name="cat_name[', $cat['id'], ']" value="', $cat['name'], '" maxlength="80"></td>
					<td><input type="number" name="cat_order[', $cat['id'], ']" value="', $cat['order'], '" min="0" max="9999" size="4"></td>
					<td class="centertext"><input type="checkbox" name="cat_delete[', $cat['id'], ']" value="1"></td>
				</tr>';
		echo '
			</tbody>
		</table>';
	}

	echo '
		<dl class="settings">
			<dt><label for="bsb_newcats"><strong>', $txt['bsblogs_add_categories'], '</strong></label><br><span class="smalltext">', $txt['bsblogs_add_categories_help'], '</span></dt>
			<dd><textarea id="bsb_newcats" name="new_cats" rows="3" class="bsb_input_full"></textarea></dd>
		</dl>
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		<input type="submit" name="save_settings" class="button" value="', $txt['save'], '">
		<a class="button" href="', $blog['href'], '">', $txt['bsblogs_back_to_blog'], '</a>
	</form>';

	bsblogs_suggest('bsb_authors');
	if (!empty($context['bsblogs_can_moderate']))
		bsblogs_suggest('bsb_owner');
}

function template_bsblogs_edit_comment()
{
	global $context, $txt, $scripturl;

	$c = $context['bsblogs_edit_comment'];

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsblogs_edit_comment'], '</h3>
	</div>
	<form class="roundframe bsb_comment_form" action="', $scripturl, '?action=blogs;sa=comment" method="post" accept-charset="', $context['character_set'], '">', $c['error'] !== '' ? '
		<div class="errorbox" role="alert">' . $c['error'] . '</div>' : '', '
		<p>', $txt['bsblogs_on_entry'], ' <a href="', $c['entry_href'], '">', $c['entry_subject'], '</a></p>
		<textarea name="comment_body" rows="8" maxlength="', $context['bsblogs_comment_max'], '" required>', $c['body'], '</textarea>
		<div class="bsb_form_foot">
			<input type="hidden" name="comment" value="', $c['id'], '">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<a class="button" href="', $c['entry_href'], BSBlogs_CommentAnchor($c['id']), '">', $txt['bsblogs_cancel'], '</a>
			<input type="submit" class="button" value="', $txt['save'], '">
		</div>
	</form>';
}

/* ------------------------------------------------------------------------
 * Profile tab
 * --------------------------------------------------------------------- */

function template_bsblogs_profile()
{
	global $context, $txt, $scripturl;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsblogs_profile_tab'], '</h3>
	</div>';

	if (empty($context['bsblogs_profile_blogs']))
	{
		echo '
	<div class="windowbg bsb_empty">', $txt['bsblogs_profile_none'];
		if (!empty($context['bsblogs_can_create']))
			echo ' <a href="', $scripturl, '?action=blogs;sa=myblog">', $txt['bsblogs_start_blog'], '</a>';
		echo '</div>';
	}
	else
	{
		echo '
	<div class="windowbg bsb_side_box bsb_profile_blogs">';
		foreach ($context['bsblogs_profile_blogs'] as $blog)
			bsblogs_blog_tile($blog);
		echo '
	</div>';
	}

	if (!empty($context['bsblogs_entries']))
	{
		echo '
	<div class="bsb_section">
		<h4 class="bsb_heading">', $txt['bsblogs_recent_entries'], '</h4>
		<div class="bsb_grid">';
		foreach ($context['bsblogs_entries'] as $entry)
			bsblogs_entry_card($entry);
		echo '
		</div>
	</div>';
	}
}

/* ------------------------------------------------------------------------
 * Admin
 * --------------------------------------------------------------------- */

function template_bsblogs_admin_blogs()
{
	global $context, $txt, $scripturl;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsblogs_admin_blogs'], '</h3>
	</div>';

	if (empty($context['bsblogs_blogs']))
		echo '
	<div class="windowbg bsb_empty">', $txt['bsblogs_no_blogs'], '</div>';
	else
	{
		echo '
	<table class="table_grid">
		<thead>
			<tr class="title_bar">
				<th>', $txt['bsblogs_blog'], '</th>
				<th>', $txt['bsblogs_owner'], '</th>
				<th>', $txt['bsblogs_status'], '</th>
				<th class="centertext">', $txt['bsblogs_entries'], '</th>
				<th class="centertext">', $txt['bsblogs_comments'], '</th>
				<th class="centertext">', $txt['bsblogs_followers'], '</th>
				<th>', $txt['bsblogs_actions'], '</th>
			</tr>
		</thead>
		<tbody>';

		foreach ($context['bsblogs_blogs'] as $blog)
		{
			$status = $blog['is_pending'] ? $txt['bsblogs_pending'] : ($blog['is_locked'] ? $txt['bsblogs_locked'] : $txt['bsblogs_active']);
			echo '
			<tr class="windowbg">
				<td><a href="', $blog['href'], '">', $blog['title'], '</a>', $blog['is_featured'] ? ' <span class="bsb_badge bsb_badge_pin">' . $txt['bsblogs_featured'] . '</span>' : '', '</td>
				<td>', !empty($blog['owner']['href']) ? '<a href="' . $blog['owner']['href'] . '">' . $blog['owner']['name'] . '</a>' : $blog['owner']['name'], '</td>
				<td>', $status, '</td>
				<td class="centertext">', $blog['entries'], '</td>
				<td class="centertext">', $blog['comments'], '</td>
				<td class="centertext">', $blog['followers'], '</td>
				<td class="bsb_admin_actions">';
			foreach ($blog['actions'] as $act => $href)
				echo '<a href="', $href, '"', $act === 'delete' ? ' class="you_sure" data-confirm="' . $txt['bsblogs_delete_blog_confirm'] . '"' : '', '>', $txt['bsblogs_do_' . $act], '</a> ';
			echo '</td>
			</tr>';
		}

		echo '
		</tbody>
	</table>
	<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
	}

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsblogs_admin_create'], '</h3>
	</div>';

	bsblogs_errors($context['bsblogs_admin_errors']);

	echo '
	<form class="windowbg" action="', $scripturl, '?action=admin;area=bsblogs;sa=blogs" method="post" accept-charset="', $context['character_set'], '">
		<p class="smalltext">', $txt['bsblogs_admin_create_desc'], '</p>
		<dl class="settings">
			<dt><label for="bsb_owner"><strong>', $txt['bsblogs_owner'], '</strong></label></dt>
			<dd><input type="text" id="bsb_owner" name="owner" value="', $context['bsblogs_create']['owner'], '" required></dd>
			<dt><label for="bsb_title"><strong>', $txt['bsblogs_blog_title'], '</strong></label></dt>
			<dd><input type="text" id="bsb_title" name="title" value="', $context['bsblogs_create']['title'], '" maxlength="100" required></dd>
			<dt><label for="bsb_desc"><strong>', $txt['bsblogs_blog_description'], '</strong></label></dt>
			<dd><textarea id="bsb_desc" name="description" rows="3" maxlength="1000">', $context['bsblogs_create']['description'], '</textarea></dd>
			<dt><label for="bsb_feat"><strong>', $txt['bsblogs_featured'], '</strong></label></dt>
			<dd><input type="checkbox" id="bsb_feat" name="featured" value="1"></dd>
		</dl>
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		<input type="submit" name="create_blog" class="button" value="', $txt['bsblogs_create_blog'], '">
	</form>';

	bsblogs_suggest('bsb_owner');
}

function template_bsblogs_admin_comments()
{
	global $context, $txt;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', isset($context['current_action']) && $context['current_action'] === 'blogs' ? $txt['bsblogs_pending_title'] : $txt['bsblogs_admin_comments'], '</h3>
	</div>';

	if (empty($context['bsblogs_pending']))
	{
		echo '
	<div class="windowbg bsb_empty">', $txt['bsblogs_no_pending'], '</div>';
		return;
	}

	foreach ($context['bsblogs_pending'] as $c)
		echo '
	<div class="windowbg bsb_comment">
		<div class="bsb_comment_main">
			<div class="bsb_comment_head">
				<strong>', $c['author'], '</strong> <span class="bsb_meta">', $txt['bsblogs_on_entry'], ' ', $c['entry'], ' (', $c['blog'], ') &middot; ', $c['time'], '</span>
				<span class="bsb_comment_tools">
					<a href="', $c['approve_href'], '">', $txt['approve'], '</a>
					<a class="you_sure" href="', $c['delete_href'], '" data-confirm="', $txt['bsblogs_delete_comment_confirm'], '">', $txt['delete'], '</a>
				</span>
			</div>
			<div class="bsb_comment_body">', $c['body'], '</div>
		</div>
	</div>';

	echo '
	<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
}
