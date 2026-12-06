<?php

/**
 * Skull Gallery for SMF 2.1 - templates
 *
 * @package SkullGallery
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

/* ----------------------------------------------------------------------
 * Shared pieces
 * -------------------------------------------------------------------- */

function mg_e($s)
{
	return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8', false);
}

function mg_count($key, $n)
{
	global $txt;
	return sprintf($txt[$key . ((int) $n === 1 ? '_one' : '')], comma_format($n));
}

function mg_sess()
{
	global $context;
	return $context['session_var'] . '=' . $context['session_id'];
}

function template_mg_nav($current = '')
{
	global $context, $txt, $user_info;

	$url = SkullGallery::url();
	$tabs = array(
		'home' => array($txt['mg_nav_home'], $url, true),
		'search' => array($txt['mg_search'], $url . ';sa=search', true),
		'member' => array($txt['mg_my_media'], $url . ';sa=member', !$user_info['is_guest']),
		'favorites' => array($txt['mg_favorites'], $url . ';sa=favorites', !$user_info['is_guest']),
		'collections' => array($txt['mg_collections'], $url . ';sa=collections', true),
		'unviewed' => array($txt['mg_unviewed'] . (!empty($context['mg_unviewed']) ? ' <span class="mg_count">' . comma_format($context['mg_unviewed']) . '</span>' : ''), $url . ';sa=unviewed', !$user_info['is_guest']),
		'stats' => array($txt['mg_stats'], $url . ';sa=stats', true),
	);

	echo '
	<nav class="mg_nav" aria-label="', $txt['mg_menu'], '">
		<ul>';
	foreach ($tabs as $k => $t)
		if ($t[2])
			echo '
			<li><a href="', $t[1], '"', $current === $k ? ' class="active" aria-current="page"' : '', '>', $t[0], '</a></li>';
	echo '
		</ul>
		<form class="mg_nav_search" action="', $url, ';sa=search" method="get" role="search">
			<input type="hidden" name="action" value="media">
			<input type="hidden" name="sa" value="search">
			<input type="search" name="q" placeholder="', $txt['mg_search_placeholder'], '" aria-label="', $txt['mg_search'], '">
		</form>';
	if (allowedTo('mg_upload'))
		echo '
		<a class="button mg_upload_btn" href="', $url, ';sa=upload', !empty($context['mg_album']['can_upload']) ? ';album=' . $context['mg_album']['id'] : '', '">', $txt['mg_upload'], '</a>';
	echo '
	</nav>';

	if (!empty($_SESSION['mg_notice']) && isset($txt[$_SESSION['mg_notice']]))
	{
		echo '
	<div class="infobox">', $txt[$_SESSION['mg_notice']], '</div>';
		unset($_SESSION['mg_notice']);
	}
}

/**
 * A grid of media cards.
 */
function template_mg_grid(array $items, $empty = '', $selectable = false, $next = '')
{
	global $context, $txt;

	if (empty($items))
	{
		echo '
	<div class="mg_empty">', $empty !== '' ? $empty : $txt['mg_no_media'], '</div>';
		return;
	}

	$layout = !empty($context['mg_layout']) ? $context['mg_layout'] : 'justified';
	echo '
	<div class="mg_grid mg_layout_', $layout, $selectable ? ' mg_selectable' : '', '" data-mg-grid>';
	template_mg_grid_items($items, $selectable);
	echo '
	</div>';

	if ($next !== '')
		echo '
	<div class="mg_more"><button type="button" class="button" data-mg-more="', $next, '">', $txt['mg_load_more'], '</button></div>';
}

function template_mg_grid_items(array $items, $selectable = false)
{
	global $txt;

	foreach ($items as $i)
	{
		$classes = array('mg_item', 'mg_type_' . $i['type']);
		if ($i['nsfw'])
			$classes[] = 'mg_nsfw';
		if (!$i['approved'])
			$classes[] = 'mg_unapproved';

		echo '
		<figure class="', implode(' ', $classes), '" style="--r:', $i['ratio'], '" data-mg-item data-id="', $i['id'], '" data-type="', $i['type'], '" data-href="', $i['href'], '" data-title="', mg_e(un_htmlspecialchars($i['title'])), '" data-medium="', $i['medium'], '" data-src="', $i['src'], '" data-w="', $i['width'], '" data-h="', $i['height'], '">
			<a class="mg_thumb" href="', $i['href'], '">
				<img src="', $i['thumb'], '" alt="', mg_e(un_htmlspecialchars($i['alt'])), '" loading="lazy" decoding="async"', $i['width'] > 1 ? ' width="' . $i['width'] . '" height="' . $i['height'] . '"' : '', '>';

		if (in_array($i['type'], array('video', 'embed'), true))
			echo '
				<span class="mg_play" aria-hidden="true"></span>';
		echo '
				<span class="mg_badges">';
		if ($i['is_new'])
			echo '<span class="mg_badge mg_badge_new">', $txt['mg_new'], '</span>';
		if (!$i['approved'])
			echo '<span class="mg_badge mg_badge_pending">', $txt['mg_pending'], '</span>';
		if ($i['type'] === 'audio')
			echo '<span class="mg_badge">', $txt['mg_type_audio'], '</span>';
		if ($i['duration'] !== '')
			echo '<span class="mg_badge mg_badge_time">', $i['duration'], '</span>';
		echo '</span>';
		if ($i['nsfw'])
			echo '
				<span class="mg_nsfw_label">', $txt['mg_nsfw_label'], '</span>';
		echo '
			</a>';

		if ($selectable)
			echo '
			<label class="mg_select"><input type="checkbox" name="items[]" value="', $i['id'], '" form="mg_batch_form" aria-label="', $txt['mg_select'], '"></label>';

		echo '
			<figcaption>
				<a class="mg_item_title" href="', $i['href'], '">', $i['title'], '</a>
				<span class="mg_item_meta">
					<span title="', $txt['mg_views'], '">&#128065; ', comma_format($i['views']), '</span>';
		if ($i['comments'])
			echo '
					<span title="', $txt['mg_comments'], '">&#128172; ', comma_format($i['comments']), '</span>';
		if ($i['votes'])
			echo '
					<span title="', $txt['mg_rating'], '">&#9733; ', $i['rating'], '</span>';
		echo '
				</span>
			</figcaption>
		</figure>';
	}
}

function template_mg_album_cards(array $albums, $class = '')
{
	global $txt;

	echo '
	<div class="mg_albums ', $class, '">';
	foreach ($albums as $a)
	{
		echo '
		<a class="mg_album_card', $a['locked'] ? ' mg_locked' : '', '" href="', $a['href'], '">
			<span class="mg_album_cover">', $a['cover'] !== '' ? '<img src="' . $a['cover'] . '" alt="" loading="lazy">' : '<span class="mg_album_empty"></span>', $a['locked'] ? '<span class="mg_lock" title="' . $txt['mg_locked'] . '"></span>' : '', '</span>
			<span class="mg_album_info">
				<strong>', $a['title'], '</strong>
				<span class="smalltext">', mg_count('mg_n_items', $a['num_media']), $a['num_sub'] ? ' &middot; ' . mg_count('mg_n_albums', $a['num_sub']) : '', '</span>';
		if (!empty($a['owner_link']))
			echo '
				<span class="smalltext mg_album_owner">', sprintf($txt['mg_by'], strip_tags($a['owner_link'])), '</span>';
		if (!empty($a['club_link']))
			echo '
				<span class="smalltext mg_album_owner">', strip_tags($a['club_link']), '</span>';
		echo '
			</span>
		</a>';
	}
	echo '
	</div>';
}

function template_mg_section($title, $link = '', $linkText = '')
{
	echo '
	<div class="cat_bar mg_section_bar">
		<h3 class="catbg">', $title, $link !== '' ? '<a class="mg_section_link" href="' . $link . '">' . $linkText . '</a>' : '', '</h3>
	</div>';
}

/* ----------------------------------------------------------------------
 * Home
 * -------------------------------------------------------------------- */

function template_mg_home()
{
	global $context, $txt;

	template_mg_nav('home');

	if (!empty($context['mg_pending']) || !empty($context['mg_open_reports']))
		echo '
	<div class="noticebox">', !empty($context['mg_pending']) ? '<a href="' . $GLOBALS['scripturl'] . '?action=admin;area=skullgallery;sa=queue">' . sprintf($txt['mg_pending_notice'], $context['mg_pending']) . '</a>' : '', !empty($context['mg_pending']) && !empty($context['mg_open_reports']) ? ' &middot; ' : '', !empty($context['mg_open_reports']) ? '<a href="' . $GLOBALS['scripturl'] . '?action=admin;area=skullgallery;sa=reports">' . sprintf($txt['mg_reports_notice'], $context['mg_open_reports']) . '</a>' : '', '</div>';

	// Hero.
	if (!empty($context['mg_featured']))
	{
		echo '
	<section class="mg_hero" data-mg-hero>';
		foreach ($context['mg_featured'] as $n => $f)
			echo '
		<a class="mg_hero_slide', $n === 0 ? ' active' : '', $f['nsfw'] ? ' mg_nsfw' : '', '" href="', $f['href'], '">
			<img src="', $f['medium'] !== '' ? $f['medium'] : $f['thumb'], '" alt="', mg_e(un_htmlspecialchars($f['alt'])), '"', $n > 0 ? ' loading="lazy"' : '', '>
			<span class="mg_hero_caption">
				<span class="mg_hero_kicker">', $context['mg_featured_is_pick'] ? $txt['mg_featured'] : $txt['mg_spotlight'], '</span>
				<strong>', $f['title'], '</strong>
				<span>', sprintf($txt['mg_by'], $f['poster']['name']), $f['album'] ? ' &middot; ' . $f['album']['title'] : '', '</span>
			</span>
		</a>';
		if (count($context['mg_featured']) > 1)
		{
			echo '
		<span class="mg_hero_dots">';
			foreach ($context['mg_featured'] as $n => $f)
				echo '<button type="button" data-slide="', $n, '"', $n === 0 ? ' class="active"' : '', ' aria-label="', $n + 1, '"></button>';
			echo '</span>';
		}
		echo '
	</section>';
	}

	// Stats strip.
	$s = $context['mg_stats'];
	echo '
	<div class="mg_stats_strip">
		<span><strong>', comma_format($s['media']), '</strong> ', $txt['mg_stat_media'], '</span>
		<span><strong>', comma_format($s['albums']), '</strong> ', $txt['mg_stat_albums'], '</span>
		<span><strong>', comma_format($s['comments']), '</strong> ', $txt['mg_stat_comments'], '</span>
		<span><strong>', comma_format($s['contributors']), '</strong> ', $txt['mg_stat_contributors'], '</span>
		<span><strong>', comma_format($s['views']), '</strong> ', $txt['mg_stat_views'], '</span>
	</div>';

	$staffLink = !empty($context['mg_is_staff']) ? SkullGallery::url('sa=albumedit;site') : '';
	template_mg_section($txt['mg_albums'], $staffLink, $staffLink !== '' ? $txt['mg_new_album'] : '');
	if (empty($context['mg_site_albums']))
		echo '
	<div class="mg_empty">', $txt['mg_no_albums'], '</div>';
	else
		template_mg_album_cards($context['mg_site_albums']);

	if (!empty($context['mg_recent']))
	{
		template_mg_section($txt['mg_recent'], $context['mg_more_url'], $txt['mg_see_all']);
		template_mg_grid($context['mg_recent'], '', false, '');
	}

	if (!empty($context['mg_member_albums']))
	{
		template_mg_section($txt['mg_member_albums'], !empty($context['mg_can_create_album']) ? SkullGallery::url('sa=albumedit') : '', $txt['mg_new_album']);
		template_mg_album_cards($context['mg_member_albums'], 'mg_albums_small');
	}
	elseif (!empty($context['mg_can_create_album']))
		echo '
	<div class="mg_cta"><a class="button" href="', SkullGallery::url('sa=albumedit'), '">', $txt['mg_create_own_album'], '</a></div>';

	if (!empty($context['mg_club_albums']))
	{
		template_mg_section($txt['mg_club_albums'], SkullGallery::url('sa=clubs'), $txt['mg_see_all']);
		template_mg_album_cards($context['mg_club_albums'], 'mg_albums_small');
	}

	if (!empty($context['mg_tags']))
	{
		template_mg_section($txt['mg_popular_tags'], SkullGallery::url('sa=tags'), $txt['mg_see_all']);
		template_mg_tag_cloud($context['mg_tags']);
	}

	if (!empty($context['mg_rss']))
		echo '
	<p class="mg_rss"><a href="', $context['mg_rss'], '">', $txt['mg_rss_feed'], '</a></p>';
}

function template_mg_tag_cloud(array $tags)
{
	echo '
	<div class="windowbg mg_tag_cloud">';
	foreach ($tags as $t)
		echo '
		<a class="mg_tag mg_w', $t['weight'], '" href="', $t['href'], '">', mg_e($t['tag']), ' <small>', comma_format($t['num']), '</small></a>';
	echo '
	</div>';
}

/* ----------------------------------------------------------------------
 * Album
 * -------------------------------------------------------------------- */

function template_mg_album()
{
	global $context, $txt;

	$a = $context['mg_album'];
	template_mg_nav();

	echo '
	<header class="mg_album_head">
		<div class="mg_album_head_cover">', $a['cover'] !== '' ? '<img src="' . $a['cover'] . '" alt="">' : '', '</div>
		<div class="mg_album_head_text">
			<h2>', $a['title'], '</h2>
			<p class="mg_album_head_meta">', mg_count('mg_n_items', $a['total']), ' &middot; ', $a['privacy_label'];
	if ($a['owner_name'] !== '')
		echo ' &middot; ', sprintf($txt['mg_by'], '<a href="' . $a['owner_href'] . '">' . $a['owner_name'] . '</a>');
	if ($a['club_name'] !== '')
		echo ' &middot; <a href="', $a['club_url'], '">', mg_e($a['club_name']), '</a>';
	echo '</p>';
	if ($a['description'] !== '')
		echo '
			<div class="mg_album_desc">', $a['description'], '</div>';
	echo '
			<div class="mg_toolbar">';
	if ($a['can_upload'])
		echo '
				<a class="button active" href="', SkullGallery::url('sa=upload;album=' . $a['id']), '">', $txt['mg_upload_here'], '</a>';
	if ($a['total'] > 0)
		echo '
				<button type="button" class="button" data-mg-slideshow="', SkullGallery::url('sa=slideshow;album=' . $a['id'] . ';sort=' . $a['sort']), '">&#9654; ', $txt['mg_slideshow'], '</button>';
	if (!$GLOBALS['user_info']['is_guest'])
		echo '
				<button type="button" class="button" data-mg-follow="album" data-target="', $a['id'], '" data-on="', $txt['mg_unfollow'], '" data-off="', $txt['mg_follow'], '">', $a['is_following'] ? $txt['mg_unfollow'] : $txt['mg_follow'], '</button>';
	if ($a['can_manage'])
	{
		echo '
				<a class="button" href="', SkullGallery::url('sa=albumedit;id=' . $a['id']), '">', $txt['mg_edit_album'], '</a>';
		if ($a['can_create_sub'])
			echo '
				<a class="button" href="', SkullGallery::url('sa=albumedit;parent=' . $a['id']), '">', $txt['mg_new_sub_album'], '</a>';
	}
	if ($a['rss'] !== '')
		echo '
				<a class="button" href="', $a['rss'], '">RSS</a>';
	echo '
			</div>
		</div>
	</header>';

	if (!empty($context['mg_children']))
	{
		template_mg_section($txt['mg_sub_albums']);
		template_mg_album_cards($context['mg_children'], 'mg_albums_small');
	}

	// Sort and filter.
	$sorts = array('new' => $txt['mg_sort_new'], 'old' => $txt['mg_sort_old'], 'title' => $txt['mg_sort_title'], 'views' => $txt['mg_sort_views'], 'rating' => $txt['mg_sort_rating'], 'comments' => $txt['mg_sort_comments'], 'favorites' => $txt['mg_sort_favorites'], 'taken' => $txt['mg_sort_taken']);
	$types = array('' => $txt['mg_type_all'], 'image' => $txt['mg_type_image'], 'video' => $txt['mg_type_video'], 'audio' => $txt['mg_type_audio'], 'embed' => $txt['mg_type_embed']);
	echo '
	<form class="mg_filters" action="', SkullGallery::url(), '" method="get">
		<input type="hidden" name="action" value="media"><input type="hidden" name="sa" value="album"><input type="hidden" name="id" value="', $a['id'], '">
		<label>', $txt['mg_sort_by'], ' <select name="sort" onchange="this.form.submit()">';
	foreach ($sorts as $k => $l)
		echo '<option value="', $k, '"', $a['sort'] === $k ? ' selected' : '', '>', $l, '</option>';
	echo '</select></label>
		<label>', $txt['mg_show'], ' <select name="type" onchange="this.form.submit()">';
	foreach ($types as $k => $l)
		echo '<option value="', $k, '"', $a['type'] === $k ? ' selected' : '', '>', $l, '</option>';
	echo '</select></label>
		<noscript><input type="submit" class="button" value="', $txt['mg_go'], '"></noscript>
	</form>';

	if (!empty($context['page_index']) && $a['total'] > count($context['mg_items']))
		echo '
	<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';

	template_mg_grid($context['mg_items'], $a['can_upload'] ? $txt['mg_album_empty_upload'] : $txt['mg_album_empty'], $a['can_manage'], $context['mg_next_url']);

	if ($a['can_manage'] && !empty($context['mg_items']))
	{
		echo '
	<form id="mg_batch_form" class="windowbg mg_batch" action="', SkullGallery::url('sa=batch'), '" method="post" accept-charset="UTF-8">
		<label><input type="checkbox" data-mg-select-all> ', $txt['mg_select_all'], '</label>
		<select name="do" data-mg-batch-do>
			<option value="">', $txt['mg_with_selected'], '</option>
			<option value="approve">', $txt['mg_approve'], '</option>
			<option value="move">', $txt['mg_move_to'], '</option>
			<option value="nsfw">', $txt['mg_mark_nsfw'], '</option>
			<option value="sfw">', $txt['mg_unmark_nsfw'], '</option>
			<option value="delete">', $txt['mg_delete'], '</option>
		</select>
		<select name="target" data-mg-batch-target hidden>';
		foreach ($context['mg_move_targets'] as $id => $label)
			if ($id !== $a['id'])
				echo '<option value="', $id, '">', $label, '</option>';
		echo '</select>
		<input type="hidden" name="return_album" value="', $a['id'], '">
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		<input type="submit" class="button" value="', $txt['mg_go'], '" data-confirm-delete="', $txt['mg_confirm_batch_delete'], '">
	</form>';
	}
}

function template_mg_password()
{
	global $context, $txt;

	template_mg_nav();
	$err = !empty($_SESSION['mg_unlock_error']);
	unset($_SESSION['mg_unlock_error']);

	echo '
	<div class="windowbg mg_narrow mg_unlock">
		<div class="mg_lock mg_lock_big"></div>
		<h3>', sprintf($txt['mg_album_locked'], $context['mg_unlock']['title']), '</h3>', $err ? '
		<div class="errorbox">' . $txt['mg_wrong_password'] . '</div>' : '', '
		<form action="', SkullGallery::url('sa=unlock'), '" method="post" accept-charset="UTF-8">
			<input type="password" name="password" autocomplete="current-password" required aria-label="', $txt['mg_password'], '" placeholder="', $txt['mg_password'], '">
			<input type="hidden" name="id" value="', $context['mg_unlock']['id'], '">
			<input type="hidden" name="return" value="', $context['mg_unlock']['return'], '">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="submit" class="button" value="', $txt['mg_unlock'], '">
		</form>
	</div>';
}

/* ----------------------------------------------------------------------
 * Media page
 * -------------------------------------------------------------------- */

function template_mg_view()
{
	global $context, $txt, $scripturl;

	$m = $context['mg_media'];
	template_mg_nav();

	if (!$m['approved'])
		echo '
	<div class="noticebox">', $txt['mg_awaiting_approval'], $m['can_manage'] ? ' <a class="button" href="' . SkullGallery::url('sa=approve;id=' . $m['id'] . ';' . mg_sess()) . '">' . $txt['mg_approve'] . '</a>' : '', '</div>';

	echo '
	<div class="mg_view" data-mg-view="', $m['id'], '">
		<div class="mg_stage_wrap">
			<div class="mg_stage mg_stage_', $m['type'], $m['nsfw'] ? ' mg_nsfw' : '', '" data-mg-stage>';

	if ($m['type'] === 'image')
	{
		echo '
				<div class="mg_photo" data-mg-photo', $m['can_tag'] ? ' data-can-tag="1"' : '', '>
					<img src="', $m['medium'], '" alt="', mg_e(un_htmlspecialchars($m['alt'])), '" width="', $m['width'], '" height="', $m['height'], '" data-full="', $m['full'], '" data-mg-open-lightbox>';
		foreach ($m['notes'] as $n)
			echo '
					<span class="mg_note" style="left:', $n['x'], '%;top:', $n['y'], '%;width:', $n['w'], '%;height:', $n['h'], '%" data-note="', $n['id'], '"><span class="mg_note_label">', $n['label'], '</span></span>';
		echo '
				</div>';
	}
	elseif ($m['type'] === 'video')
		echo '
				<video controls preload="metadata" playsinline src="', $m['src'], '"', $m['has_thumb'] ? ' poster="' . SkullGallery::fileUrl($m['id'], 'p') . '"' : '', '></video>';
	elseif ($m['type'] === 'audio')
		echo '
				<div class="mg_audio">', $m['has_thumb'] ? '<img src="' . SkullGallery::fileUrl($m['id'], 'p') . '" alt="">' : '<span class="mg_audio_icon"></span>', '
					<audio controls preload="metadata" src="', $m['src'], '"></audio>
				</div>';
	else
		echo '
				<div class="mg_embed">', $m['embed_html'], '</div>';

	if ($m['nsfw'])
		echo '
				<button type="button" class="mg_nsfw_reveal" data-mg-reveal>', $txt['mg_show_nsfw'], '</button>';

	if ($context['mg_prev'])
		echo '
				<a class="mg_nav_arrow mg_prev" href="', $context['mg_prev']['href'], '" rel="prev" title="', $txt['mg_prev'], '" data-mg-key="ArrowLeft"><span>&#8249;</span></a>';
	if ($context['mg_next'])
		echo '
				<a class="mg_nav_arrow mg_next" href="', $context['mg_next']['href'], '" rel="next" title="', $txt['mg_next'], '" data-mg-key="ArrowRight"><span>&#8250;</span></a>';

	echo '
			</div>';

	if (!empty($m['notes']))
	{
		echo '
			<p class="mg_in_photo">', $txt['mg_in_this_photo'], ' ';
		$links = array();
		foreach ($m['notes'] as $n)
			$links[] = '<span class="mg_note_ref" data-note="' . $n['id'] . '">' . ($n['href'] !== '' ? '<a href="' . $n['href'] . '">' . $n['label'] . '</a>' : $n['label']) . ($n['can_remove'] ? ' <button type="button" class="mg_x" data-mg-note-delete="' . $n['id'] . '" title="' . $txt['mg_remove'] . '">&times;</button>' : '') . '</span>';
		echo implode(', ', $links), '</p>';
	}
	if ($m['can_tag'])
		echo '
			<p class="mg_tag_hint"><button type="button" class="button" data-mg-tag-mode>', $txt['mg_tag_people'], '</button> <span class="smalltext">', $txt['mg_tag_hint'], '</span></p>';

	// Filmstrip.
	echo '
			<div class="mg_strip_head smalltext">', sprintf($txt['mg_position'], comma_format($context['mg_position']), comma_format($context['mg_album_info']['total'])), ' &middot; <a href="', $context['mg_album_info']['href'], '">', $context['mg_album_info']['title'], '</a></div>
			<div class="mg_strip">';
	foreach ($context['mg_strip'] as $s)
		echo '
				<a href="', $s['href'], '"', !empty($s['current']) ? ' class="current" aria-current="true"' : '', $s['nsfw'] ? ' data-nsfw="1"' : '', '><img src="', $s['thumb'], '" alt="', mg_e(un_htmlspecialchars($s['alt'])), '" loading="lazy"></a>';
	echo '
			</div>
		</div>

		<aside class="mg_side">
			<h2 class="mg_title">', $m['title'], '</h2>';

	// Poster.
	echo '
			<div class="mg_poster">';
	if (!empty($m['poster_card']))
	{
		$p = $m['poster_card'];
		echo !empty($p['avatar']['image']) ? $p['avatar']['image'] : '', '
				<div><a href="', SkullGallery::url('sa=member;u=' . $p['id']), '"><strong>', $p['name'], '</strong></a><br><span class="smalltext">', $m['time'], '</span></div>';
		if (!$GLOBALS['user_info']['is_guest'] && $p['id'] !== $GLOBALS['user_info']['id'])
			echo '
				<button type="button" class="button mg_small" data-mg-follow="member" data-target="', $p['id'], '" data-on="', $txt['mg_unfollow'], '" data-off="', $txt['mg_follow'], '">', $m['is_following_member'] ? $txt['mg_unfollow'] : $txt['mg_follow'], '</button>';
	}
	else
		echo '
				<div><strong>', $m['poster']['name'], '</strong><br><span class="smalltext">', $m['time'], '</span></div>';
	echo '
			</div>';

	// Actions.
	echo '
			<div class="mg_actions">';
	if ($m['can_like'] || $m['likes'])
		echo '
				<button type="button" class="mg_action', $m['liked'] ? ' on' : '', '" data-mg-like="', $m['id'], '"', $m['can_like'] ? '' : ' disabled', ' data-like-url="', $scripturl, '?action=likes;sa=like;ltype=', SkullGallery::LIKE_TYPE, ';like=', $m['id'], ';js=1;', mg_sess(), '"><span class="mg_ico">&#128077;</span> <span data-count>', comma_format($m['likes']), '</span> <span class="mg_action_label">', $txt['mg_like'], '</span></button>';
	if (!$GLOBALS['user_info']['is_guest'])
		echo '
				<button type="button" class="mg_action', $m['is_fav'] ? ' on' : '', '" data-mg-fav="', $m['id'], '"><span class="mg_ico">&#9829;</span> <span data-count>', comma_format($m['favorites']), '</span> <span class="mg_action_label">', $txt['mg_favorite'], '</span></button>';
	echo '
				<span class="mg_action mg_static"><span class="mg_ico">&#128065;</span> ', comma_format($m['views']), ' <span class="mg_action_label">', $txt['mg_views'], '</span></span>
			</div>';

	// Rating.
	echo '
			<div class="mg_rating" data-mg-rate="', $m['id'], '"', $m['can_rate'] ? ' data-can-rate="1"' : '', ' data-mine="', $m['my_rating'], '">
				<span class="mg_stars" style="--v:', $m['rating'], '">';
	for ($i = 1; $i <= 5; $i++)
		echo '<button type="button" data-star="', $i, '"', $m['can_rate'] ? '' : ' disabled', ' aria-label="', sprintf($txt['mg_rate_n'], $i), '">&#9733;</button>';
	echo '</span>
				<span class="smalltext" data-rating-text>', $m['votes'] ? sprintf($txt['mg_rating_text'], $m['rating'], comma_format($m['votes'])) : $txt['mg_no_ratings'], '</span>
			</div>';

	// Collections.
	if (!$GLOBALS['user_info']['is_guest'])
	{
		echo '
			<details class="mg_collect">
				<summary class="button">', $txt['mg_add_to_collection'], '</summary>
				<div class="mg_collect_list" data-mg-collect="', $m['id'], '">';
		foreach ($m['collections'] as $c)
			echo '
					<label><input type="checkbox" value="', $c['id'], '"', $c['has'] ? ' checked' : '', '> ', $c['title'], '</label>';
		echo '
					<div class="mg_collect_new"><input type="text" maxlength="100" placeholder="', $txt['mg_new_collection'], '"><button type="button" class="button mg_small">', $txt['mg_add'], '</button></div>
				</div>
			</details>';
	}

	// Manage menu.
	$tools = array();
	if ($m['download'] !== '')
		$tools[] = '<a href="' . $m['download'] . '">' . $txt['mg_download'] . '</a>';
	if ($m['full'] !== '')
		$tools[] = '<a href="' . $m['full'] . '" target="_blank" rel="noopener">' . $txt['mg_full_size'] . '</a>';
	if ($m['can_edit'])
	{
		$tools[] = '<a href="' . SkullGallery::url('sa=edit;id=' . $m['id']) . '">' . $txt['mg_edit'] . '</a>';
		if ($m['type'] === 'image' && empty($m['raw']['animated']))
		{
			$tools[] = '<a href="' . SkullGallery::url('sa=rotate;id=' . $m['id'] . ';deg=-90;' . mg_sess()) . '">' . $txt['mg_rotate_left'] . '</a>';
			$tools[] = '<a href="' . SkullGallery::url('sa=rotate;id=' . $m['id'] . ';deg=90;' . mg_sess()) . '">' . $txt['mg_rotate_right'] . '</a>';
		}
	}
	if ($m['can_cover'])
		$tools[] = '<a href="' . SkullGallery::url('sa=setcover;id=' . $m['id'] . ';' . mg_sess()) . '">' . $txt['mg_set_cover'] . '</a>';
	if ($m['can_feature'])
		$tools[] = '<a href="' . SkullGallery::url('sa=feature;id=' . $m['id'] . ';' . mg_sess()) . '">' . ($m['featured'] ? $txt['mg_unfeature'] : $txt['mg_feature']) . '</a>';
	if ($m['can_report'])
		$tools[] = '<a href="' . SkullGallery::url('sa=report;id=' . $m['id']) . '">' . $txt['mg_report'] . '</a>';
	if ($m['can_edit'])
		$tools[] = '<a class="mg_danger" href="' . SkullGallery::url('sa=delete;id=' . $m['id'] . ';' . mg_sess()) . '" data-confirm="' . $txt['mg_confirm_delete'] . '">' . $txt['mg_delete'] . '</a>';
	if (!empty($tools))
		echo '
			<div class="mg_tools">', implode('', $tools), '</div>';

	// Info.
	echo '
			<dl class="mg_info">
				<dt>', $txt['mg_album'], '</dt><dd><a href="', $context['mg_album_info']['href'], '">', $context['mg_album_info']['title'], '</a></dd>';
	if ($m['dimensions'] !== '')
		echo '
				<dt>', $txt['mg_dimensions'], '</dt><dd>', $m['dimensions'], '</dd>';
	if ($m['size'] !== '')
		echo '
				<dt>', $txt['mg_filesize'], '</dt><dd>', $m['size'], '</dd>';
	if ($m['duration'] !== '')
		echo '
				<dt>', $txt['mg_duration'], '</dt><dd>', $m['duration'], '</dd>';
	foreach ($m['exif'] as $label => $value)
		echo '
				<dt>', $label, '</dt><dd>', $value, '</dd>';
	if (!empty($m['raw']['id_topic']))
		echo '
				<dt>', $txt['mg_topic'], '</dt><dd><a href="', $scripturl, '?topic=', $m['raw']['id_topic'], '.0">', $txt['mg_view_topic'], '</a></dd>';
	echo '
			</dl>';

	if (!empty($m['tags']))
	{
		echo '
			<div class="mg_tags">';
		foreach ($m['tags'] as $t)
			echo '<a class="mg_tag" href="', $t['href'], '">#', $t['name'], '</a>';
		echo '</div>';
	}

	echo '
			<details class="mg_share">
				<summary>', $txt['mg_share'], '</summary>
				<label>', $txt['mg_share_bbc'], '<input type="text" readonly value="', $m['bbc'], '" data-mg-copy></label>
				<label>', $txt['mg_share_link'], '<input type="text" readonly value="', $m['permalink'], '" data-mg-copy></label>
			</details>
		</aside>
	</div>';

	if ($m['description'] !== '')
		echo '
	<div class="windowbg mg_description">', $m['description'], '</div>';

	template_mg_comments();
}

function template_mg_comments()
{
	global $context, $txt;

	$m = $context['mg_media'];

	echo '
	<section class="mg_comments" id="comments">
		<div class="cat_bar"><h3 class="catbg">', $txt['mg_comments'], ' (', comma_format($context['mg_comments_total']), ')</h3></div>';

	if (!empty($context['mg_comments_index']))
		echo '
		<div class="pagesection"><div class="pagelinks">', $context['mg_comments_index'], '</div></div>';

	foreach ($context['mg_comments'] as $c)
	{
		echo '
		<article class="windowbg mg_comment', $c['approved'] ? '' : ' mg_unapproved', '" id="c', $c['id'], '">
			<div class="mg_comment_avatar">', !empty($c['member']['avatar']['image']) ? $c['member']['avatar']['image'] : '', '</div>
			<div class="mg_comment_body">
				<div class="mg_comment_head"><strong>', !empty($c['member']['link']) ? $c['member']['link'] : $c['member']['name'], '</strong> <span class="smalltext">', $c['time'], $c['modified'] !== '' ? ' &middot; ' . sprintf($txt['mg_edited'], $c['modified']) : '', '</span>', $c['approved'] ? '' : ' <span class="mg_badge mg_badge_pending">' . $txt['mg_pending'] . '</span>', '</div>
				<div class="inner">', $c['body'], '</div>
				<div class="mg_comment_tools smalltext">';
		if (!$c['approved'] && $m['can_manage'])
			echo '<a href="', SkullGallery::url('sa=approve;comment=' . $c['id'] . ';' . mg_sess()), '">', $txt['mg_approve'], '</a>';
		if ($c['can_edit'])
			echo '<a href="', SkullGallery::url('sa=commentedit;comment=' . $c['id']), '">', $txt['mg_edit'], '</a>';
		if ($c['can_delete'])
			echo '<a href="', SkullGallery::url('sa=commentdelete;comment=' . $c['id'] . ';' . mg_sess()), '" data-confirm="', $txt['mg_confirm_delete_comment'], '">', $txt['mg_delete'], '</a>';
		if ($c['can_report'])
			echo '<a href="', SkullGallery::url('sa=report;comment=' . $c['id']), '">', $txt['mg_report'], '</a>';
		echo '</div>
			</div>
		</article>';
	}

	if (empty($context['mg_comments']))
		echo '
		<div class="windowbg mg_empty">', $txt['mg_no_comments'], '</div>';

	if ($m['can_comment'])
		echo '
		<form class="windowbg mg_comment_form" action="', SkullGallery::url('sa=comment'), '" method="post" accept-charset="UTF-8">
			<textarea name="body" rows="4" required placeholder="', $txt['mg_comment_placeholder'], '"></textarea>
			<input type="hidden" name="id" value="', $m['id'], '">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<div class="mg_form_foot"><span class="smalltext">', $txt['mg_bbc_allowed'], '</span><input type="submit" class="button" value="', $txt['mg_post_comment'], '"></div>
		</form>';
	elseif ($GLOBALS['user_info']['is_guest'])
		echo '
		<div class="windowbg mg_empty">', sprintf($txt['mg_login_to_comment'], $GLOBALS['scripturl'] . '?action=login'), '</div>';

	echo '
	</section>';
}

/* ----------------------------------------------------------------------
 * Member, search, simple grids, tags, stats, collections, clubs
 * -------------------------------------------------------------------- */

function template_mg_member()
{
	global $context, $txt;

	$m = $context['mg_member'];
	if (empty($context['mg_in_profile']))
		template_mg_nav($m['is_me'] ? 'member' : '');
	else
		echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['mg_profile_label'], '</h3></div>';

	echo '
	<header class="mg_member_head windowbg">
		', !empty($m['avatar']['image']) ? $m['avatar']['image'] : '', '
		<div>
			<h2>', sprintf($txt['mg_member_gallery'], $m['name']), '</h2>
			<p class="smalltext">', mg_count('mg_n_items', $m['gallery_total']), $m['usage'] !== '' ? ' &middot; ' . sprintf($txt['mg_usage'], $m['usage']) . ($m['quota'] !== '' ? ' / ' . $m['quota'] : '') : '', '</p>
		</div>
		<div class="mg_toolbar">';
	if ($m['can_create_album'])
		echo '<a class="button" href="', SkullGallery::url('sa=albumedit'), '">', $txt['mg_new_album'], '</a>';
	if (!$m['is_me'] && !$GLOBALS['user_info']['is_guest'])
		echo '<button type="button" class="button" data-mg-follow="member" data-target="', $m['id'], '" data-on="', $txt['mg_unfollow'], '" data-off="', $txt['mg_follow'], '">', $m['is_following'] ? $txt['mg_unfollow'] : $txt['mg_follow'], '</button>';
	echo '<a class="button" href="', SkullGallery::url('sa=collections;u=' . $m['id']), '">', $txt['mg_collections'], '</a>
		</div>
	</header>';

	if (!empty($context['mg_member_album_list']))
	{
		template_mg_section($txt['mg_albums']);
		template_mg_album_cards($context['mg_member_album_list'], 'mg_albums_small');
	}

	template_mg_section($txt['mg_uploads']);
	template_mg_grid($context['mg_items'], $txt['mg_member_no_media'], false, $context['mg_next_url']);
}

function template_mg_search()
{
	global $context, $txt;

	$s = $context['mg_search'];
	template_mg_nav('search');

	echo '
	<form class="windowbg mg_search_form" action="', SkullGallery::url(), '" method="get">
		<input type="hidden" name="action" value="media"><input type="hidden" name="sa" value="search">
		<input type="search" name="q" value="', $s['q'], '" placeholder="', $txt['mg_search_placeholder'], '" class="mg_search_q">
		<select name="type">
			<option value="">', $txt['mg_type_all'], '</option>';
	foreach (array('image', 'video', 'audio', 'embed') as $t)
		echo '<option value="', $t, '"', $s['type'] === $t ? ' selected' : '', '>', $txt['mg_type_' . $t], '</option>';
	echo '
		</select>
		<select name="album"><option value="0">', $txt['mg_all_albums'], '</option>';
	foreach ($context['mg_album_options'] as $id => $label)
		echo '<option value="', $id, '"', $s['album'] === $id ? ' selected' : '', '>', $label, '</option>';
	echo '</select>
		<input type="text" name="by" value="', $s['by'], '" placeholder="', $txt['mg_by_member'], '">
		<input type="text" name="tag" value="', $s['tag'], '" placeholder="', $txt['mg_tag'], '">
		<select name="period">
			<option value="0">', $txt['mg_any_time'], '</option>';
	foreach (array(1 => 'mg_past_day', 7 => 'mg_past_week', 30 => 'mg_past_month', 365 => 'mg_past_year') as $d => $k)
		echo '<option value="', $d, '"', $s['period'] === $d ? ' selected' : '', '>', $txt[$k], '</option>';
	echo '</select>
		<select name="sort">';
	foreach (array('new', 'old', 'title', 'views', 'rating', 'comments', 'favorites') as $k)
		echo '<option value="', $k, '"', $s['sort'] === $k ? ' selected' : '', '>', $txt['mg_sort_' . $k], '</option>';
	echo '</select>
		<input type="submit" class="button" value="', $txt['mg_search'], '">
	</form>';

	if ($s['searched'])
	{
		echo '
	<p class="mg_result_count">', mg_count('mg_n_results', $s['total']), '</p>';
		template_mg_grid($context['mg_items'], $txt['mg_no_results'], false, $context['mg_next_url']);
	}
	elseif (!empty($context['mg_tags']))
	{
		template_mg_section($txt['mg_popular_tags']);
		template_mg_tag_cloud($context['mg_tags']);
	}
}

function template_mg_simple_grid()
{
	global $context, $txt;

	$sa = isset($_REQUEST['sa']) ? $_REQUEST['sa'] : '';
	template_mg_nav(in_array($sa, array('favorites', 'unviewed'), true) ? $sa : ($sa === 'collection' ? 'collections' : ''));

	echo '
	<div class="cat_bar"><h3 class="catbg">', $context['mg_grid_title'], ' <span class="smalltext">(', comma_format($context['mg_grid_total']), ')</span>';
	if (!empty($context['mg_mark_seen']))
		echo '<a class="mg_section_link" href="', $context['mg_mark_seen'], '">', $txt['mg_mark_all_seen'], '</a>';
	if (!empty($context['mg_collection']['can_edit']))
		echo '<a class="mg_section_link" href="', $context['mg_collection']['edit'], '">', $txt['mg_edit'], '</a>';
	echo '</h3></div>';

	if (!empty($context['mg_collection']))
		echo '
	<div class="windowbg mg_collection_head"><span class="smalltext">', sprintf($txt['mg_by'], '<a href="' . $context['mg_collection']['owner_href'] . '">' . $context['mg_collection']['owner'] . '</a>'), '</span>', $context['mg_collection']['description'] !== '' ? '<div>' . $context['mg_collection']['description'] . '</div>' : '', '</div>';

	template_mg_grid($context['mg_items'], $context['mg_grid_empty'], false, $context['mg_next_url']);
}

function template_mg_tags()
{
	global $context, $txt;

	template_mg_nav('search');
	template_mg_section($txt['mg_all_tags']);
	if (empty($context['mg_tags']))
		echo '<div class="mg_empty">', $txt['mg_no_tags'], '</div>';
	else
		template_mg_tag_cloud($context['mg_tags']);
}

function template_mg_stats()
{
	global $context, $txt;

	template_mg_nav('stats');
	$s = $context['mg_stats'];

	echo '
	<div class="mg_stat_tiles">
		<div class="windowbg"><strong>', comma_format($s['media']), '</strong><span>', $txt['mg_stat_media'], '</span></div>
		<div class="windowbg"><strong>', comma_format($s['albums']), '</strong><span>', $txt['mg_stat_albums'], '</span></div>
		<div class="windowbg"><strong>', comma_format($s['views']), '</strong><span>', $txt['mg_stat_views'], '</span></div>
		<div class="windowbg"><strong>', comma_format($s['comments']), '</strong><span>', $txt['mg_stat_comments'], '</span></div>
		<div class="windowbg"><strong>', comma_format($s['contributors']), '</strong><span>', $txt['mg_stat_contributors'], '</span></div>
		<div class="windowbg"><strong>', SkullGallery::formatBytes($s['bytes']), '</strong><span>', $txt['mg_stat_storage'], '</span></div>
	</div>';

	foreach (array('week' => 'mg_top_week', 'viewed' => 'mg_top_viewed', 'rated' => 'mg_top_rated', 'commented' => 'mg_top_commented', 'favorited' => 'mg_top_favorited') as $k => $label)
		if (!empty($context['mg_top'][$k]))
		{
			template_mg_section($txt[$label]);
			$old = isset($context['mg_layout']) ? $context['mg_layout'] : null;
			$context['mg_layout'] = 'grid';
			template_mg_grid($context['mg_top'][$k]);
			$context['mg_layout'] = $old;
		}

	echo '
	<div class="mg_two_col">
		<div>';
	template_mg_section($txt['mg_top_uploaders']);
	echo '
			<ol class="windowbg mg_rank">';
	foreach ($context['mg_uploaders'] as $u)
		echo '<li><a href="', $u['href'], '">', $u['name'], '</a> <span class="smalltext">', mg_count('mg_n_items', $u['count']), ' &middot; ', mg_count('mg_n_views', $u['views']), '</span></li>';
	echo '</ol>
		</div>
		<div>';
	template_mg_section($txt['mg_recent_comments']);
	echo '
			<ul class="windowbg mg_recent_comments">';
	foreach ($context['mg_recent_comments'] as $c)
		echo '<li><a href="', $c['href'], '"><img src="', $c['thumb'], '" alt="" loading="lazy"></a><div>', $c['member'], ' <span class="smalltext">', $c['time'], '</span><br><a href="', $c['href'], '">', $c['title'], '</a>: ', $c['snippet'], '</div></li>';
	echo '</ul>
		</div>
	</div>';
}

function template_mg_collections()
{
	global $context, $txt;

	template_mg_nav('collections');
	template_mg_section($txt['mg_collections'], !empty($context['mg_can_collect']) ? SkullGallery::url('sa=collectionedit') : '', $txt['mg_new_collection']);

	if (empty($context['mg_collections']))
	{
		echo '
	<div class="mg_empty">', $txt['mg_no_collections'], '</div>';
		return;
	}

	echo '
	<div class="mg_albums mg_albums_small">';
	foreach ($context['mg_collections'] as $c)
		echo '
		<a class="mg_album_card" href="', $c['href'], '">
			<span class="mg_album_cover">', $c['cover'] !== '' ? '<img src="' . $c['cover'] . '" alt="" loading="lazy">' : '<span class="mg_album_empty"></span>', '</span>
			<span class="mg_album_info"><strong>', $c['title'], '</strong><span class="smalltext">', mg_count('mg_n_items', $c['num']), ' &middot; ', $c['mine'] ? $txt['mg_yours'] : sprintf($txt['mg_by'], $c['owner']), ' &middot; ', $txt['mg_cprivacy_' . $c['privacy']], '</span></span>
		</a>';
	echo '
	</div>';
}

function template_mg_clubs()
{
	global $context, $txt;

	template_mg_nav();
	template_mg_section($txt['mg_club_albums']);

	if (!empty($context['mg_my_clubs']))
	{
		echo '
	<div class="mg_toolbar mg_club_new">';
		foreach ($context['mg_my_clubs'] as $id => $name)
			echo '
		<a class="button" href="', SkullGallery::url('sa=albumedit;club=' . $id), '">', sprintf($txt['mg_new_club_album'], mg_e($name)), '</a>';
		echo '
	</div>';
	}

	if (!$context['mg_clubs_enabled'])
		echo '
	<div class="mg_empty">', $txt['mg_clubs_off'], '</div>';
	elseif (empty($context['mg_club_album_list']))
		echo '
	<div class="mg_empty">', $txt['mg_no_club_albums'], '</div>';
	else
		template_mg_album_cards($context['mg_club_album_list']);
}

/* ----------------------------------------------------------------------
 * Forms
 * -------------------------------------------------------------------- */

function template_mg_upload()
{
	global $context, $txt;

	template_mg_nav();
	$l = $context['mg_limits'];

	if (empty($context['mg_targets']))
	{
		echo '
	<div class="windowbg mg_narrow">
		<p>', $txt['mg_no_upload_targets'], '</p>', $context['mg_can_create_album'] ? '
		<a class="button" href="' . SkullGallery::url('sa=albumedit') . '">' . $txt['mg_new_album'] . '</a>' : '', '
	</div>';
		return;
	}

	if ($context['mg_blocked'])
	{
		echo '
	<div class="errorbox">', $txt['mg_err_trust_blocked'], '</div>';
		return;
	}

	echo '
	<div class="mg_upload" data-mg-uploader data-batch="', $context['mg_batch'], '" data-accept="', $context['mg_accept'], '" data-ai="', $context['mg_ai'] ? 1 : 0, '">
		<div class="windowbg mg_upload_opts">
			<label>', $txt['mg_upload_to'], '
				<select name="album" data-mg-album>';
	foreach ($context['mg_targets'] as $id => $label)
		echo '<option value="', $id, '"', $context['mg_selected'] === $id ? ' selected' : '', '>', $label, '</option>';
	echo '</select>
			</label>', $context['mg_can_create_album'] ? ' <a class="smalltext" href="' . SkullGallery::url('sa=albumedit') . '">' . $txt['mg_new_album'] . '</a>' : '', '
			<label class="mg_inline"><input type="checkbox" data-mg-nsfw> ', $txt['mg_mark_all_nsfw'], '</label>
			<label>', $txt['mg_tags_all'], ' <input type="text" data-mg-tags-all placeholder="', $txt['mg_tags_placeholder'], '"></label>
		</div>

		<div class="mg_dropzone" data-mg-drop tabindex="0" role="button" aria-label="', $txt['mg_drop_here'], '">
			<input type="file" multiple accept="', $context['mg_accept'], '" data-mg-input hidden>
			<div class="mg_drop_icon"></div>
			<strong>', $txt['mg_drop_here'], '</strong>
			<span>', $txt['mg_or_browse'], '</span>
			<span class="smalltext">', sprintf($txt['mg_upload_limits'], $l['max_image'], $l['max_video'], strtoupper(str_replace(',', ', ', $context['mg_ext_list']))), '</span>';
	if ($l['quota'] !== '')
		echo '
			<span class="smalltext">', sprintf($txt['mg_quota_info'], $l['usage'], $l['quota']), '</span>';
	if ($l['daily'] !== null)
		echo '
			<span class="smalltext">', sprintf($txt['mg_daily_info'], $l['today'], $l['daily']), '</span>';
	if ($l['needs_approval'])
		echo '
			<span class="smalltext">', $txt['mg_upload_needs_approval'], '</span>';
	echo '
		</div>

		<ul class="mg_queue" data-mg-queue></ul>

		<div class="mg_upload_foot" data-mg-foot hidden>
			<span data-mg-summary></span>
			<button type="button" class="button active" data-mg-start>', $txt['mg_start_upload'], '</button>
			<button type="button" class="button" data-mg-clear>', $txt['mg_clear'], '</button>
		</div>
	</div>';

	if ($context['mg_allow_embeds'])
		echo '
	<details class="windowbg mg_embed_form">
		<summary>', $txt['mg_add_embed'], '</summary>
		<form action="', SkullGallery::url('sa=embed'), '" method="post" accept-charset="UTF-8">
			<input type="url" name="url" required placeholder="https://www.youtube.com/watch?v=..." class="mg_wide">
			<input type="text" name="title" maxlength="255" placeholder="', $txt['mg_title_optional'], '" class="mg_wide">
			<textarea name="description" rows="2" placeholder="', $txt['mg_description'], '" class="mg_wide"></textarea>
			<input type="text" name="tags" placeholder="', $txt['mg_tags_placeholder'], '" class="mg_wide">
			<input type="hidden" name="album" value="', $context['mg_selected'], '" data-mg-embed-album>
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="submit" class="button" value="', $txt['mg_add_embed_btn'], '">
		</form>
	</details>';
}

function template_mg_edit()
{
	global $context, $txt;

	$e = $context['mg_edit'];
	template_mg_nav();

	echo '
	<form class="windowbg mg_form" action="', SkullGallery::url('sa=edit;id=' . $e['id']), '" method="post" accept-charset="UTF-8" data-mg-ai-form="', $context['mg_ai'] ? 1 : 0, '" data-id="', $e['id'], '">
		<div class="mg_form_preview"><img src="', $e['thumb'], '" alt=""><span class="smalltext">', mg_e($e['filename']), '</span></div>
		<dl class="settings">
			<dt><label for="mg_title">', $txt['mg_title'], '</label></dt>
			<dd><input type="text" id="mg_title" name="title" value="', $e['title'], '" maxlength="255" class="mg_wide" data-ai-title></dd>
			<dt><label for="mg_desc">', $txt['mg_description'], '</label><br><span class="smalltext">', $txt['mg_bbc_allowed'], '</span></dt>
			<dd><textarea id="mg_desc" name="description" rows="6" class="mg_wide" data-ai-desc>', $e['description'], '</textarea></dd>
			<dt><label for="mg_tags">', $txt['mg_tags'], '</label><br><span class="smalltext">', $txt['mg_tags_sub'], '</span></dt>
			<dd><input type="text" id="mg_tags" name="tags" value="', $e['tags'], '" class="mg_wide" data-ai-tags></dd>';
	if ($e['type'] === 'image')
		echo '
			<dt><label for="mg_alt">', $txt['mg_alt'], '</label><br><span class="smalltext">', $txt['mg_alt_sub'], '</span></dt>
			<dd><input type="text" id="mg_alt" name="alt" value="', $e['alt'], '" maxlength="255" class="mg_wide"></dd>';
	echo '
			<dt><label for="mg_album">', $txt['mg_album'], '</label></dt>
			<dd><select id="mg_album" name="album">';
	foreach ($context['mg_targets'] as $id => $label)
		echo '<option value="', $id, '"', $e['album'] === $id ? ' selected' : '', '>', $label, '</option>';
	echo '</select></dd>
			<dt>', $txt['mg_options'], '</dt>
			<dd>
				<label><input type="checkbox" name="nsfw" value="1"', $e['nsfw'] ? ' checked' : '', '> ', $txt['mg_nsfw'], '</label><br>
				<label><input type="checkbox" name="allow_download" value="1"', $e['allow_download'] ? ' checked' : '', '> ', $txt['mg_allow_download'], '</label>
			</dd>
		</dl>
		<div class="mg_form_foot">';
	if ($context['mg_ai'])
		echo '<button type="button" class="button" data-mg-ai-suggest>&#10024; ', $txt['mg_ai_suggest'], '</button>';
	echo '
			<input type="hidden" name="save" value="1">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="submit" class="button active" value="', $txt['mg_save'], '">
		</div>
	</form>';
}

function template_mg_album_form()
{
	global $context, $txt;

	$f = $context['mg_album_form'];
	template_mg_nav();

	if (!empty($f['errors']))
		echo '
	<div class="errorbox">', implode('<br>', $f['errors']), '</div>';

	echo '
	<form class="windowbg mg_form" action="', SkullGallery::url('sa=albumedit' . ($f['id'] ? ';id=' . $f['id'] : '') . ($f['kind'] === 'site' && !$f['id'] ? ';site' : '') . ($f['kind'] === 'club' && !$f['id'] && $f['club'] ? ';club=' . $f['club'] : '')), '" method="post" accept-charset="UTF-8">
		<p class="mg_kind">', $txt['mg_kind_' . $f['kind']], $f['club_name'] !== '' ? ': <strong>' . mg_e($f['club_name']) . '</strong>' : '', '</p>
		<dl class="settings">
			<dt><label for="mg_atitle">', $txt['mg_title'], '</label></dt>
			<dd><input type="text" id="mg_atitle" name="title" value="', $f['title'], '" maxlength="255" required class="mg_wide"></dd>
			<dt><label for="mg_adesc">', $txt['mg_description'], '</label><br><span class="smalltext">', $txt['mg_bbc_allowed'], '</span></dt>
			<dd><textarea id="mg_adesc" name="description" rows="4" class="mg_wide">', $f['description'], '</textarea></dd>
			<dt><label for="mg_parent">', $txt['mg_parent'], '</label></dt>
			<dd><select id="mg_parent" name="parent">';
	foreach ($context['mg_parent_options'] as $id => $label)
		echo '<option value="', $id, '"', $f['parent'] === $id ? ' selected' : '', '>', $label, '</option>';
	echo '</select></dd>';

	if ($f['kind'] !== 'club')
	{
		echo '
			<dt><label for="mg_privacy">', $txt['mg_privacy'], '</label></dt>
			<dd>
				<select id="mg_privacy" name="privacy" data-mg-privacy>';
		foreach (array(0, 1, 2, 3, 4, 5) as $p)
			if ($p !== 2 || $f['kind'] === 'member')
				echo '<option value="', $p, '"', $f['privacy'] === $p ? ' selected' : '', '>', $txt['mg_privacy_' . $p], '</option>';
		echo '</select>
				<div data-mg-privacy-groups', $f['privacy'] === 4 ? '' : ' hidden', ' class="mg_groups">';
		foreach ($context['mg_group_options'] as $id => $name)
			echo '<label><input type="checkbox" name="groups[]" value="', $id, '"', in_array($id, $f['groups'], true) ? ' checked' : '', '> ', $name, '</label>';
		echo '</div>
				<div data-mg-privacy-password', $f['privacy'] === 5 ? '' : ' hidden', '>
					<input type="password" name="password" autocomplete="new-password" placeholder="', $f['has_password'] ? $txt['mg_password_keep'] : $txt['mg_password'], '">
				</div>
			</dd>';
	}
	else
		echo '
			<dt>', $txt['mg_privacy'], '</dt><dd>', $txt['mg_club_privacy'], '</dd>';

	echo '
			<dt><label for="mg_sortm">', $txt['mg_default_sort'], '</label></dt>
			<dd><select id="mg_sortm" name="sort_media">';
	foreach (array('new', 'old', 'title', 'views', 'rating', 'taken') as $k)
		echo '<option value="', $k, '"', $f['sort_media'] === $k ? ' selected' : '', '>', $txt['mg_sort_' . $k], '</option>';
	echo '</select></dd>
			<dt>', $txt['mg_options'], '</dt>
			<dd>
				<label><input type="checkbox" name="allow_comments" value="1"', $f['allow_comments'] ? ' checked' : '', '> ', $txt['mg_allow_comments'], '</label><br>
				<label><input type="checkbox" name="approve_uploads" value="1"', $f['approve_uploads'] ? ' checked' : '', '> ', $txt['mg_approve_uploads'], '</label>';
	if ($f['kind'] === 'site' && $context['mg_is_staff'])
		echo '<br>
				<label><input type="checkbox" name="upload_mode" value="1"', $f['upload_mode'] ? ' checked' : '', '> ', $txt['mg_anyone_upload'], '</label>';
	echo '
			</dd>';
	if ($context['mg_is_staff'])
	{
		echo '
			<dt><label for="mg_board">', $txt['mg_autopost_board'], '</label><br><span class="smalltext">', $txt['mg_autopost_board_sub'], '</span></dt>
			<dd><select id="mg_board" name="id_board">';
		foreach ($context['mg_board_options'] as $id => $name)
			echo '<option value="', $id, '"', $f['id_board'] === $id ? ' selected' : '', '>', $name, '</option>';
		echo '</select></dd>
			<dt><label for="mg_order">', $txt['mg_sort_order'], '</label></dt>
			<dd><input type="number" id="mg_order" name="sort_order" value="', $f['sort_order'], '" min="0" max="99999"></dd>';
	}
	echo '
		</dl>
		<div class="mg_form_foot">
			<input type="hidden" name="save" value="1">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="submit" class="button active" value="', $f['id'] ? $txt['mg_save'] : $txt['mg_create_album'], '">
		</div>
	</form>';

	if ($f['id'])
	{
		echo '
	<form class="windowbg mg_form mg_danger_zone" action="', SkullGallery::url('sa=albumdelete'), '" method="post" accept-charset="UTF-8" data-confirm="', $txt['mg_confirm_album_delete'], '">
		<h4>', $txt['mg_delete_album'], '</h4>
		<label><input type="radio" name="mode" value="delete" checked> ', $txt['mg_delete_album_media'], '</label><br>';
		if (!empty($context['mg_delete_targets']))
		{
			echo '
		<label><input type="radio" name="mode" value="move"> ', $txt['mg_move_media_to'], '</label>
		<select name="target">';
			foreach ($context['mg_delete_targets'] as $id => $label)
				echo '<option value="', $id, '">', $label, '</option>';
			echo '</select><br>';
		}
		echo '
		<span class="smalltext">', $txt['mg_delete_album_sub'], '</span>
		<input type="hidden" name="id" value="', $f['id'], '">
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		<div class="mg_form_foot"><input type="submit" class="button mg_danger" value="', $txt['mg_delete_album'], '"></div>
	</form>';
	}
}

function template_mg_comment_edit()
{
	global $context, $txt;

	$c = $context['mg_comment_edit'];
	template_mg_nav();
	echo '
	<form class="windowbg mg_form" action="', SkullGallery::url('sa=commentedit;comment=' . $c['id']), '" method="post" accept-charset="UTF-8">
		<h3>', $txt['mg_edit_comment'], '</h3>
		<textarea name="body" rows="6" class="mg_wide" required>', $c['body'], '</textarea>
		<div class="mg_form_foot">
			<a class="button" href="', SkullGallery::url('sa=view;id=' . $c['media']), '#c', $c['id'], '">', $txt['mg_cancel'], '</a>
			<input type="hidden" name="save" value="1">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="submit" class="button active" value="', $txt['mg_save'], '">
		</div>
	</form>';
}

function template_mg_report()
{
	global $context, $txt;

	$r = $context['mg_report'];
	template_mg_nav();
	echo '
	<form class="windowbg mg_form mg_narrow" action="', SkullGallery::url('sa=report;' . ($r['type'] === 'comment' ? 'comment=' . $r['item'] : 'id=' . $r['item'])), '" method="post" accept-charset="UTF-8">
		<h3>', $r['type'] === 'comment' ? $txt['mg_report_comment'] : $txt['mg_report_media'], ': ', $r['title'], '</h3>
		<textarea name="reason" rows="4" maxlength="255" class="mg_wide" required placeholder="', $txt['mg_report_reason'], '"></textarea>
		<div class="mg_form_foot">
			<a class="button" href="', SkullGallery::url('sa=view;id=' . $r['media']), '">', $txt['mg_cancel'], '</a>
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="submit" class="button active" value="', $txt['mg_send_report'], '">
		</div>
	</form>';
}

function template_mg_collection_form()
{
	global $context, $txt;

	$c = $context['mg_collection_form'];
	template_mg_nav('collections');
	echo '
	<form class="windowbg mg_form" action="', SkullGallery::url('sa=collectionedit' . ($c['id'] ? ';id=' . $c['id'] : '')), '" method="post" accept-charset="UTF-8">
		<dl class="settings">
			<dt><label for="mg_ctitle">', $txt['mg_title'], '</label></dt>
			<dd><input type="text" id="mg_ctitle" name="title" value="', $c['title'], '" maxlength="255" required class="mg_wide"></dd>
			<dt><label for="mg_cdesc">', $txt['mg_description'], '</label></dt>
			<dd><textarea id="mg_cdesc" name="description" rows="4" class="mg_wide">', $c['description'], '</textarea></dd>
			<dt><label for="mg_cpriv">', $txt['mg_privacy'], '</label></dt>
			<dd><select id="mg_cpriv" name="privacy">';
	foreach (array(0, 1, 2) as $p)
		echo '<option value="', $p, '"', $c['privacy'] === $p ? ' selected' : '', '>', $txt['mg_cprivacy_' . $p], '</option>';
	echo '</select><br><span class="smalltext">', $txt['mg_collection_privacy_sub'], '</span></dd>
		</dl>
		<div class="mg_form_foot">';
	if ($c['id'])
		echo '<a class="button mg_danger" href="', SkullGallery::url('sa=collectiondelete;id=' . $c['id'] . ';' . mg_sess()), '" data-confirm="', $txt['mg_confirm_delete'], '">', $txt['mg_delete'], '</a>';
	echo '
			<input type="hidden" name="save" value="1">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="submit" class="button active" value="', $txt['mg_save'], '">
		</div>
	</form>';
}

/* ----------------------------------------------------------------------
 * Admin
 * -------------------------------------------------------------------- */

function template_mg_admin_limits()
{
	global $context, $txt;

	$l = $context['mg_limits'];
	if ($l['saved'])
		echo '<div class="infobox">', $txt['settings_saved'], '</div>';

	echo '
	<form action="', $context['mg_admin_url'], ';sa=limits" method="post" accept-charset="UTF-8">
		<div class="cat_bar"><h3 class="catbg">', $txt['mg_quota_title'], '</h3></div>
		<div class="windowbg">
			<p class="smalltext">', $txt['mg_quota_desc'], '</p>
			<table class="table_grid mg_admin_table">
				<thead><tr class="title_bar"><th>', $txt['mg_group'], '</th><th>', $txt['mg_quota_mb'], '</th></tr></thead>
				<tbody>';
	foreach ($l['groups'] as $id => $name)
		echo '
					<tr class="windowbg"><td>', $name, '</td><td><input type="number" min="0" name="quota[', $id, ']" value="', isset($l['quota'][$id]) ? (int) $l['quota'][$id] : '', '" placeholder="', $txt['mg_no_limit'], '"></td></tr>';
	echo '
				</tbody>
			</table>
			<dl class="settings">
				<dt><label for="mg_daily">', $txt['mg_daily_limit'], '</label><br><span class="smalltext">', $txt['mg_zero_unlimited'], '</span></dt>
				<dd><input type="number" min="0" id="mg_daily" name="daily" value="', $l['daily'], '"></dd>
			</dl>
		</div>

		<div class="cat_bar"><h3 class="catbg">', $txt['mg_int_trust'], '</h3></div>
		<div class="windowbg">';
	if (!$l['trust_installed'])
		echo '<p>', $txt['mg_trust_missing'], '</p>';
	else
	{
		echo '
			<p class="smalltext">', $txt['mg_trust_desc'], '</p>
			<table class="table_grid mg_admin_table">
				<thead><tr class="title_bar"><th>', $txt['mg_trust_level'], '</th><th>', $txt['mg_trust_daily'], '</th></tr></thead>
				<tbody>';
		foreach ($l['levels'] as $n => $name)
			echo '
					<tr class="windowbg"><td>', $n, ' &middot; ', mg_e($name), '</td><td><input type="text" size="6" name="tl[', $n, ']" value="', isset($l['tl'][$n]) ? ($l['tl'][$n] < 0 ? '*' : $l['tl'][$n]) : '', '"></td></tr>';
		echo '
				</tbody>
			</table>
			<dl class="settings">
				<dt><label for="mg_tla">', $txt['mg_trust_approve'], '</label><br><span class="smalltext">', $txt['mg_trust_approve_sub'], '</span></dt>
				<dd><input type="number" min="0" id="mg_tla" name="tl_approve" value="', $l['tl_approve'], '"></dd>
			</dl>';
	}
	echo '
		</div>

		<div class="cat_bar"><h3 class="catbg">', $txt['mg_int_clubs'], '</h3></div>
		<div class="windowbg">
			<dl class="settings">
				<dt>', $txt['mg_club_upload'], '</dt>
				<dd><select name="club_upload"><option value="members"', $l['club_upload'] === 'members' ? ' selected' : '', '>', $txt['mg_club_upload_members'], '</option><option value="leaders"', $l['club_upload'] === 'leaders' ? ' selected' : '', '>', $txt['mg_club_upload_leaders'], '</option></select>', $l['clubs_installed'] ? '' : '<br><span class="smalltext">' . $txt['mg_clubs_missing'] . '</span>', '</dd>
			</dl>
			<input type="hidden" name="save" value="1">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="submit" class="button" value="', $txt['mg_save'], '">
		</div>
	</form>';
}

function template_mg_admin_queue()
{
	global $context, $txt;

	echo '
	<form action="', $context['mg_admin_url'], ';sa=queue" method="post" accept-charset="UTF-8">
		<div class="cat_bar"><h3 class="catbg">', $txt['mg_queue_media'], ' (', count($context['mg_queue_media']), ')</h3></div>
		<div class="windowbg">';
	if (empty($context['mg_queue_media']))
		echo '<p>', $txt['mg_queue_empty'], '</p>';
	else
	{
		echo '<div class="mg_queue_grid">';
		foreach ($context['mg_queue_media'] as $i)
			echo '
			<label class="mg_queue_item"><input type="checkbox" name="media[]" value="', $i['id'], '"><img src="', $i['thumb'], '" alt=""><span><a href="', $i['href'], '" target="_blank">', $i['title'], '</a><br><span class="smalltext">', $i['poster']['link'], ' &middot; ', $i['time'], $i['album'] ? '<br>' . $i['album']['title'] : '', '</span></span></label>';
		echo '</div>';
	}
	echo '
		</div>
		<div class="cat_bar"><h3 class="catbg">', $txt['mg_queue_comments'], ' (', count($context['mg_queue_comments']), ')</h3></div>
		<div class="windowbg">';
	if (empty($context['mg_queue_comments']))
		echo '<p>', $txt['mg_queue_empty'], '</p>';
	else
		foreach ($context['mg_queue_comments'] as $c)
			echo '
			<label class="mg_queue_comment"><input type="checkbox" name="comments[]" value="', $c['id'], '"> <span><strong>', $c['member'], '</strong> ', $txt['mg_on'], ' ', $c['media'], ' <span class="smalltext">', $c['time'], '</span><span class="mg_queue_body">', $c['body'], '</span></span></label>';
	echo '
		</div>
		<div class="windowbg mg_form_foot">
			<label><input type="checkbox" data-mg-select-all-queue> ', $txt['mg_select_all'], '</label>
			<button type="submit" name="do" value="approve" class="button active">', $txt['mg_approve'], '</button>
			<button type="submit" name="do" value="delete" class="button mg_danger" data-confirm="', $txt['mg_confirm_batch_delete'], '">', $txt['mg_delete'], '</button>
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		</div>
	</form>';
}

function template_mg_admin_reports()
{
	global $context, $txt;

	echo '
	<div class="cat_bar"><h3 class="catbg">', $context['mg_reports_closed'] ? $txt['mg_reports_closed'] : $txt['mg_reports_open'], '<a class="mg_section_link" href="', $context['mg_admin_url'], ';sa=reports', $context['mg_reports_closed'] ? '' : ';closed=1', '">', $context['mg_reports_closed'] ? $txt['mg_reports_open'] : $txt['mg_reports_closed'], '</a></h3></div>';

	if (empty($context['mg_reports']))
	{
		echo '<div class="windowbg">', $txt['mg_no_reports'], '</div>';
		return;
	}

	foreach ($context['mg_reports'] as $r)
	{
		echo '
	<div class="windowbg mg_report_row">
		<a href="', $r['href'], '" target="_blank"><img src="', $r['thumb'], '" alt=""></a>
		<div>
			<strong>', $r['type'] === 'comment' ? $txt['mg_report_comment'] : $txt['mg_report_media'], '</strong> &middot; ', $r['reporter'], ' &middot; <span class="smalltext">', $r['time'], '</span>
			<p>', mg_e(un_htmlspecialchars($r['reason'])), '</p>', $r['excerpt'] !== '' ? '<blockquote class="smalltext">' . $r['excerpt'] . '</blockquote>' : '', '
		</div>
		<div class="mg_report_tools"><a class="button" href="', $r['href'], '" target="_blank">', $txt['mg_view'], '</a>', !$r['closed'] ? '<a class="button" href="' . $r['close'] . '">' . $txt['mg_close_report'] . '</a>' : '', '</div>
	</div>';
	}
}

function template_mg_admin_integrations()
{
	global $context, $txt;

	if ($context['mg_saved'])
		echo '<div class="infobox">', $txt['settings_saved'], '</div>';

	echo '
	<form action="', $context['mg_admin_url'], ';sa=integrations" method="post" accept-charset="UTF-8">
		<div class="cat_bar"><h3 class="catbg">', $txt['mg_tab_integrations'], '</h3></div>
		<div class="windowbg">
			<p class="smalltext">', $txt['mg_integrations_desc'], '</p>
			<table class="table_grid mg_admin_table">
				<thead><tr class="title_bar"><th>', $txt['mg_integration'], '</th><th>', $txt['mg_status'], '</th><th>', $txt['mg_enabled_col'], '</th><th>', $txt['mg_what_it_does'], '</th></tr></thead>
				<tbody>';
	foreach ($context['mg_integrations'] as $key => $s)
	{
		$core = in_array($key, array('likes', 'mentions'), true);
		echo '
					<tr class="windowbg">
						<td><strong>', $txt['mg_int_' . $key], '</strong></td>
						<td>', $core ? '<span class="mg_ok">' . $txt['mg_core'] . '</span>' : ($s['installed'] ? '<span class="mg_ok">' . $txt['mg_detected'] . '</span>' : '<span class="mg_off">' . $txt['mg_not_installed'] . '</span>'), '</td>
						<td>', $core ? ($s['enabled'] ? $txt['mg_yes'] : $txt['mg_core_off']) : '<input type="checkbox" name="int[' . $key . ']" value="1"' . ($s['enabled'] ? ' checked' : '') . '>', '</td>
						<td class="smalltext">', $txt['mg_int_' . $key . '_desc'], '</td>
					</tr>';
	}
	echo '
				</tbody>
			</table>
			<dl class="settings">
				<dt><label for="mg_ais">', $txt['mg_ai_screen_posts'], '</label><br><span class="smalltext">', $txt['mg_ai_screen_posts_sub'], '</span></dt>
				<dd><input type="number" min="0" id="mg_ais" name="ai_screen_posts" value="', $context['mg_ai_screen_posts'], '"></dd>
				<dt><label for="mg_aih">', $txt['mg_ai_hourly'], '</label><br><span class="smalltext">', $txt['mg_zero_unlimited'], '</span></dt>
				<dd><input type="number" min="0" id="mg_aih" name="ai_hourly" value="', $context['mg_ai_hourly'], '"></dd>
			</dl>
			<input type="hidden" name="save" value="1">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="submit" class="button" value="', $txt['mg_save'], '">
		</div>
	</form>

	<div class="cat_bar"><h3 class="catbg">', $txt['mg_dev_hooks'], '</h3></div>
	<div class="windowbg smalltext mg_hooks_doc">', $txt['mg_dev_hooks_desc'], '</div>';
}

function template_mg_admin_maintenance()
{
	global $context, $txt;

	if ($context['mg_maint_result'] !== '')
		echo '<div class="infobox">', $context['mg_maint_result'], '</div>';

	$p = $context['mg_maint_path'];
	$g = $context['mg_maint_gd'];
	$yes = '<span class="mg_ok">&#10003;</span>';
	$no = '<span class="mg_off">&#10007;</span>';

	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['mg_maint_status'], '</h3></div>
	<div class="windowbg">
		<dl class="settings">
			<dt>', $txt['mg_maint_storage'], '</dt><dd><code>', mg_e($p['path']), '</code> ', $p['exists'] ? $yes : $no, ' ', $p['writable'] ? $txt['mg_writable'] : '<strong class="error">' . $txt['mg_not_writable'] . '</strong>', ' &middot; ', $p['protected'] ? $txt['mg_protected'] : '<strong class="error">' . $txt['mg_not_protected'] . '</strong>', $p['free'] !== '' ? ' &middot; ' . sprintf($txt['mg_free_space'], $p['free']) : '', '</dd>
			<dt>', $txt['mg_maint_php'], '</dt><dd>GD ', $g['gd'] ? $yes : $no, ' &middot; WebP ', $g['webp'] ? $yes : $no, ' &middot; AVIF ', $g['avif'] ? $yes : $no, ' &middot; EXIF ', $g['exif'] ? $yes : $no, ' &middot; Fileinfo ', $g['finfo'] ? $yes : $no, ' &middot; FreeType ', $g['ttf'] ? $yes : $no, '</dd>';
	foreach ($context['mg_maint_types'] as $type => $t)
		echo '
			<dt>', isset($txt['mg_type_' . $type]) ? $txt['mg_type_' . $type] : $type, '</dt><dd>', comma_format($t['n']), ' &middot; ', $t['bytes'], '</dd>';
	echo '
		</dl>
	</div>
	<div class="cat_bar"><h3 class="catbg">', $txt['mg_maint_tasks'], '</h3></div>
	<div class="windowbg mg_maint_tasks">
		<p><a class="button" href="', $context['mg_maint_url'], ';do=recount">', $txt['mg_maint_recount'], '</a> <span class="smalltext">', $txt['mg_maint_recount_sub'], '</span></p>
		<p><a class="button" href="', $context['mg_maint_url'], ';do=rebuild">', $txt['mg_maint_rebuild'], '</a> <span class="smalltext">', $txt['mg_maint_rebuild_sub'], '</span></p>
		<p><a class="button" href="', $context['mg_maint_url'], ';do=hashes">', $txt['mg_maint_hashes'], '</a> <span class="smalltext">', $txt['mg_maint_hashes_sub'], '</span></p>
		<p><a class="button" href="', $context['mg_maint_url'], ';do=orphans">', $txt['mg_maint_orphans'], '</a> <a class="button mg_danger" href="', $context['mg_maint_url'], ';do=orphans;fix=1" data-confirm="', $txt['mg_confirm_orphans'], '">', $txt['mg_maint_orphans_fix'], '</a> <span class="smalltext">', $txt['mg_maint_orphans_sub'], '</span></p>
	</div>';
}

function template_mg_admin_import()
{
	global $context, $txt;

	$i = $context['mg_import'];
	if ($i['result'] !== '')
		echo '<div class="infobox">', $i['result'], '</div>';

	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['mg_import_smfg'], '</h3></div>
	<div class="windowbg">';
	if ($i['smfgallery'] === null)
		echo '<p>', $txt['mg_import_smfg_none'], '</p>';
	else
	{
		$s = $i['smfgallery'];
		echo '
		<p>', sprintf($txt['mg_import_smfg_found'], comma_format($s['pics']), comma_format($s['cats'] + $s['usercats']), comma_format($s['comments'])), '</p>
		<p class="smalltext">', $s['path_ok'] ? sprintf($txt['mg_import_smfg_path'], mg_e($s['path'])) : '<strong class="error">' . $txt['mg_import_smfg_nopath'] . '</strong>', '</p>', $s['imported'] ? '
		<p class="smalltext">' . sprintf($txt['mg_import_smfg_again'], comma_format($s['imported'])) . '</p>' : '', '
		<p class="smalltext">', $txt['mg_import_smfg_note'], '</p>';
		if ($s['path_ok'])
			echo '<a class="button" href="', $context['mg_admin_url'], ';sa=import;do=smfgallery;step=albums;', mg_sess(), '">', $txt['mg_import_start'], '</a>';
	}
	echo '
	</div>

	<div class="cat_bar"><h3 class="catbg">', $txt['mg_attach_title'], '</h3></div>
	<form class="windowbg" action="', $context['mg_admin_url'], ';sa=import;do=attachmentpreview" method="post">
		<p>', $txt['mg_attach_intro'], '</p>
		<dl class="settings">
			<dt><label for="mg_attach_board">', $txt['mg_attach_board'], '</label></dt>
			<dd><select required id="mg_attach_board" name="board"><option value=""></option>';
	foreach ($i['boards'] as $id => $label)
		echo '<option value="', (int) $id, '">', mg_e($label), '</option>';
	echo '</select></dd>
			<dt><label for="mg_attach_topic">', $txt['mg_attach_topic'], '</label></dt>
			<dd><input type="number" min="1" id="mg_attach_topic" name="topic"></dd>
			<dt><label for="mg_attach_album">', $txt['mg_album'], '</label></dt>
			<dd><select required id="mg_attach_album" name="album"><option value=""></option>';
	foreach ($i['albums'] as $id => $label)
		echo '<option value="', (int) $id, '">', $label, '</option>';
	echo '</select></dd></dl>
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		<button class="button">', $txt['mg_attach_preview'], '</button>
	</form>

	<div class="cat_bar"><h3 class="catbg">', $txt['mg_import_folder'], '</h3></div>
	<form class="windowbg" action="', $context['mg_admin_url'], ';sa=import;do=folder" method="post" accept-charset="UTF-8">
		<p class="smalltext">', $txt['mg_import_folder_desc'], '</p>
		<dl class="settings">
			<dt><label for="mg_folder">', $txt['mg_import_folder_path'], '</label></dt>
			<dd><input type="text" id="mg_folder" name="folder" size="60" value="', mg_e($i['boarddir']), '/"></dd>
			<dt><label for="mg_folder_album">', $txt['mg_album'], '</label></dt>
			<dd><select id="mg_folder_album" name="album">';
	foreach ($i['albums'] as $id => $label)
		echo '<option value="', $id, '">', $label, '</option>';
	echo '</select></dd>
			<dt>', $txt['mg_options'], '</dt>
			<dd><label><input type="checkbox" name="recursive" value="1"> ', $txt['mg_import_recursive'], '</label></dd>
		</dl>
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		<input type="submit" class="button" value="', $txt['mg_import_start'], '">
	</form>';
}

function template_mg_attachment_preview()
{
	global $context, $txt;
	$p = $context['mg_attach_preview'];
	echo '<div class="cat_bar"><h3 class="catbg">', $txt['mg_attach_preview'], '</h3></div>
		<div class="windowbg"><p>', sprintf($txt['mg_attach_summary'], $p['total'], mg_e($p['board']), mg_e($p['album'])), '</p>';
	if ($p['topic'])
		echo '<p>', sprintf($txt['mg_attach_topic_number'], $p['topic']), '</p>';
	if ($p['total'])
		echo '<form method="post" action="', $context['mg_admin_url'], ';sa=import;do=attachments">
			<p>', $txt['mg_attach_audience'], '</p>
			<input type="hidden" name="job" value="', $p['job'], '">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<button class="button">', $txt['mg_import_start'], '</button></form>';
	echo '<a href="', $context['mg_admin_url'], ';sa=import">', $txt['mg_attach_back'], '</a></div>';
}
