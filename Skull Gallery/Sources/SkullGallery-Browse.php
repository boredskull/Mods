<?php

/**
 * Skull Gallery for SMF 2.1 - browsing pages
 *
 * Home, albums, the media page, member galleries, search, tags, stats,
 * favourites, collections, unviewed media, RSS, the JSON API and the
 * profile area.
 *
 * @package SkullGallery
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

class SkullGalleryBrowse
{
	/* ------------------------------------------------------------------
	 * Home
	 * ---------------------------------------------------------------- */

	public static function home()
	{
		global $context, $txt, $smcFunc, $user_info;

		require_once(__DIR__ . '/SkullGallery-Integrations.php');

		$context['page_title'] = $txt['mg_menu'];
		$context['sub_template'] = 'mg_home';

		// Featured: staff picks, else the best of the last month.
		$context['mg_featured'] = SkullGallery::fetchGrid('m.featured > {int:zero}', array('zero' => 0), 'm.featured DESC', 5);
		$context['mg_featured_is_pick'] = !empty($context['mg_featured']);
		if (empty($context['mg_featured']))
			$context['mg_featured'] = SkullGallery::fetchGrid('m.created > {int:since} AND m.rating_count >= {int:min} AND m.type != {string:audio}',
				array('since' => time() - 30 * 86400, 'min' => max(1, (int) SkullGallery::setting('mg_rating_min_votes', 3)), 'audio' => 'audio'),
				'm.rating_avg DESC, m.views DESC', 5);
		if (empty($context['mg_featured']))
			$context['mg_featured'] = SkullGallery::fetchGrid('m.type = {string:image}', array('image' => 'image'), 'm.views DESC, m.id_media DESC', 5);

		$site = $members = $clubs = array();
		foreach (SkullGallery::albums() as $a)
		{
			if ($a['id_parent'] !== 0 || SkullGallery::canSeeAlbum($a) === false)
				continue;
			if ($a['id_club'] > 0)
				$clubs[] = $a;
			elseif ($a['id_owner'] > 0)
				$members[] = $a;
			else
				$site[] = $a;
		}
		usort($members, function ($x, $y) { return $y['last_time'] - $x['last_time']; });
		usort($clubs, function ($x, $y) { return $y['last_time'] - $x['last_time']; });

		$context['mg_site_albums'] = array_map(array('SkullGallery', 'prepareAlbum'), $site);
		$context['mg_member_albums'] = array_map(array('SkullGallery', 'prepareAlbum'), array_slice(array_filter($members, function ($a) { return $a['num_media'] > 0; }), 0, 8));
		$context['mg_club_albums'] = array_map(array('SkullGallery', 'prepareAlbum'), array_slice($clubs, 0, 8));
		self::addOwners($context['mg_member_albums']);
		self::addClubNames($context['mg_club_albums']);

		$per = (int) SkullGallery::setting('mg_per_page', 30);
		$context['mg_recent'] = SkullGallery::fetchGrid('', array(), SkullGallery::sortOrder('new'), $per);
		$context['mg_more_url'] = SkullGallery::url('sa=search;sort=new');

		$context['mg_tags'] = self::tagCloud(30);
		$context['mg_stats'] = self::totals();

		$context['mg_can_upload'] = allowedTo('mg_upload') && !empty(SkullGallery::uploadTargets());
		$context['mg_can_create_album'] = self::canCreateAlbum();
		$context['mg_unviewed'] = $user_info['is_guest'] ? 0 : self::countUnviewed();
		$context['mg_pending'] = SkullGallery::isStaff() ? self::countPending() : 0;
		$context['mg_open_reports'] = SkullGallery::isStaff() ? self::countReports() : 0;
		$context['mg_rss'] = SkullGallery::setting('mg_rss', 1) ? SkullGallery::url('sa=rss') : '';
		$context['mg_layout'] = SkullGallery::setting('mg_layout', 'justified');
	}

	public static function canCreateAlbum()
	{
		if (SkullGallery::isStaff())
			return true;
		return allowedTo('mg_create_album') && SkullGallery::setting('mg_user_albums', 1);
	}

	protected static function addOwners(array &$albums)
	{
		global $smcFunc, $scripturl;

		$ids = array();
		foreach ($albums as $a)
			if (!empty($a['owner']))
				$ids[] = (int) $a['owner'];
		if (empty($ids))
			return;

		$names = array();
		$request = $smcFunc['db_query']('', 'SELECT id_member, real_name FROM {db_prefix}members WHERE id_member IN ({array_int:ids})', array('ids' => array_unique($ids)));
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$names[(int) $row['id_member']] = $row['real_name'];
		$smcFunc['db_free_result']($request);

		foreach ($albums as &$a)
			if (!empty($a['owner']) && isset($names[$a['owner']]))
				$a['owner_link'] = '<a href="' . SkullGallery::url('sa=member;u=' . $a['owner']) . '">' . $names[$a['owner']] . '</a>';
	}

	protected static function addClubNames(array &$albums)
	{
		foreach ($albums as &$a)
			if (!empty($a['club']))
			{
				$name = SkullGalleryIntegrations::clubName($a['club']);
				$a['club_link'] = $name !== '' ? '<a href="' . SkullGalleryIntegrations::clubUrl($a['club']) . '">' . SkullGallery::esc($name) . '</a>' : '';
			}
	}

	public static function totals()
	{
		global $smcFunc;

		$albums = SkullGallery::visibleAlbumIds();
		if (empty($albums))
			return array_fill_keys(array('media', 'albums', 'views', 'comments', 'contributors', 'bytes'), 0);

		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*), COALESCE(SUM(views), 0), COALESCE(SUM(num_comments), 0), COUNT(DISTINCT id_member), COALESCE(SUM(filesize), 0)
			FROM {db_prefix}mg_media
			WHERE approved = {int:yes} AND id_album IN ({array_int:albums})',
			array('yes' => 1, 'albums' => $albums)
		);
		list ($media, $views, $comments, $contributors, $bytes) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$out = array(
			'media' => (int) $media,
			'albums' => count($albums),
			'views' => (int) $views,
			'comments' => (int) $comments,
			'contributors' => (int) $contributors,
			'bytes' => (int) $bytes,
		);
		return $out;
	}

	public static function tagCloud($limit = 30)
	{
		global $smcFunc;

		$albums = SkullGallery::visibleAlbumIds();
		if (empty($albums))
			return array();
		$tags = array();
		$request = $smcFunc['db_query']('', '
			SELECT t.tag, COUNT(*) AS num
			FROM {db_prefix}mg_tags AS t
				INNER JOIN {db_prefix}mg_media_tags AS mt ON (mt.id_tag = t.id_tag)
				INNER JOIN {db_prefix}mg_media AS m ON (m.id_media = mt.id_media)
			WHERE m.approved = {int:yes} AND m.id_album IN ({array_int:albums})
			GROUP BY t.tag
			ORDER BY num DESC, t.tag
			LIMIT {int:limit}',
			array('yes' => 1, 'albums' => $albums, 'limit' => (int) $limit)
		);
		$max = 1;
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$tags[$row['tag']] = (int) $row['num'];
			$max = max($max, (int) $row['num']);
		}
		$smcFunc['db_free_result']($request);

		ksort($tags);
		$out = array();
		foreach ($tags as $t => $n)
			$out[] = array('tag' => $t, 'num' => $n, 'href' => SkullGallery::url('sa=tag;tag=' . urlencode($t)), 'weight' => 1 + (int) round(4 * log(1 + $n) / log(1 + $max)));
		return $out;
	}

	protected static function countUnviewed()
	{
		if (!SkullGallery::setting('mg_track_unviewed', 1))
			return 0;
		return SkullGallery::countGrid('m.created > {int:seen} AND m.id_member != {int:me} AND NOT EXISTS (SELECT 1 FROM {db_prefix}mg_seen AS s WHERE s.id_media = m.id_media AND s.id_member = {int:me})',
			array('seen' => SkullGallery::seenBefore(), 'me' => SkullGallery::me()));
	}

	public static function countPending()
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}mg_media WHERE approved = {int:no}', array('no' => 0));
		list ($a) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}mg_comments WHERE approved = {int:no}', array('no' => 0));
		list ($b) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		return (int) $a + (int) $b;
	}

	public static function countReports()
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}mg_reports WHERE closed = {int:no}', array('no' => 0));
		list ($n) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		return (int) $n;
	}

	/* ------------------------------------------------------------------
	 * Album
	 * ---------------------------------------------------------------- */

	public static function album()
	{
		global $context, $txt, $smcFunc;

		require_once(__DIR__ . '/SkullGallery-Integrations.php');

		$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
		$album = SkullGallery::album($id);
		if (empty($album))
			SkullGallery::fail('mg_err_no_album', 404);

		$locked = 0;
		$see = SkullGallery::canSeeAlbum($album, $locked);
		if ($see === false)
			SkullGallery::fail('mg_err_no_album', 404);

		self::albumLinktree($album);

		if ($see === 'password')
		{
			$lockedAlbum = SkullGallery::album($locked);
			$context['mg_unlock'] = array('id' => $locked, 'title' => $lockedAlbum['title'], 'return' => $album['id_album']);
			$context['page_title'] = $album['title'];
			$context['sub_template'] = 'mg_password';
			return;
		}

		$canManage = SkullGallery::canManageAlbum($album);
		$sort = isset($_GET['sort']) && in_array($_GET['sort'], array('new', 'old', 'title', 'views', 'rating', 'comments', 'favorites', 'taken'), true) ? $_GET['sort'] : $album['sort_media'];
		$type = isset($_GET['type']) && in_array($_GET['type'], array('image', 'video', 'audio', 'embed'), true) ? $_GET['type'] : '';

		$where = 'm.id_album = {int:album}' . ($type !== '' ? ' AND m.type = {string:type}' : '');
		$params = array('album' => $album['id_album'], 'type' => $type);

		$per = (int) SkullGallery::setting('mg_per_page', 30);
		$total = SkullGallery::countGrid($where, $params, $canManage);
		$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
		$base = SkullGallery::url('sa=album;id=' . $album['id_album'] . ($sort !== $album['sort_media'] ? ';sort=' . $sort : '') . ($type !== '' ? ';type=' . $type : ''));
		$context['page_index'] = constructPageIndex($base, $start, $total, $per);

		// Managers also see what's waiting for approval.
		$items = SkullGallery::fetchGrid($where, $params, SkullGallery::sortOrder($sort), $per, $start, $canManage);

		if (SkullGallery::isAjax())
			self::gridJson($items, $start + $per < $total ? $base . ';start=' . ($start + $per) : '');

		$children = array();
		foreach (SkullGallery::children($album['id_album']) as $c)
			if (SkullGallery::canSeeAlbum($c) !== false)
				$children[] = SkullGallery::prepareAlbum($c);

		$desc = SkullGallery::albumDescription($album['id_album']);
		$context['mg_album'] = SkullGallery::prepareAlbum($album) + array(
			'description' => $desc !== '' ? parse_bbc($desc) : '',
			'sort' => $sort,
			'type' => $type,
			'total' => $total,
			'base' => $base,
			'can_upload' => SkullGallery::canUpload($album),
			'can_manage' => $canManage,
			'can_create_sub' => $canManage && count(SkullGallery::chain($album['id_album'])) < (int) SkullGallery::setting('mg_album_depth', 5),
			'is_following' => self::isFollowing(SkullGallery::FOLLOW_ALBUM, $album['id_album']),
			'rss' => SkullGallery::setting('mg_rss', 1) && in_array($album['id_album'], SkullGallery::publicAlbumIds(), true) ? SkullGallery::url('sa=rss;album=' . $album['id_album']) : '',
			'privacy_label' => $txt['mg_privacy_' . $album['privacy']],
			'club_name' => $album['id_club'] > 0 ? SkullGalleryIntegrations::clubName($album['id_club']) : '',
			'club_url' => $album['id_club'] > 0 ? SkullGalleryIntegrations::clubUrl($album['id_club']) : '',
			'owner_name' => '',
		);
		if ($album['id_owner'] > 0 && $album['id_club'] === 0)
		{
			$request = $smcFunc['db_query']('', 'SELECT real_name FROM {db_prefix}members WHERE id_member = {int:id}', array('id' => $album['id_owner']));
			$row = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			$context['mg_album']['owner_name'] = $row ? $row[0] : '';
			$context['mg_album']['owner_href'] = SkullGallery::url('sa=member;u=' . $album['id_owner']);
		}

		$context['mg_children'] = $children;
		$context['mg_items'] = $items;
		$context['mg_next_url'] = $start + $per < $total ? $base . ';start=' . ($start + $per) : '';
		$context['mg_layout'] = SkullGallery::setting('mg_layout', 'justified');
		$context['mg_move_targets'] = $canManage ? self::albumOptions(true) : array();
		$context['page_title'] = $album['title'];
		$context['sub_template'] = 'mg_album';

		if (SkullGallery::setting('mg_og_tags', 1) && !empty($context['mg_album']['cover']))
			self::ogTags($album['title'], $desc, $context['mg_album']['cover'], $album['id_album']);
	}

	public static function albumLinktree(array $album)
	{
		global $context, $txt;

		if ($album['id_club'] > 0)
		{
			$name = SkullGalleryIntegrations::clubName($album['id_club']);
			if ($name !== '')
				$context['linktree'][] = array('url' => SkullGallery::url('sa=clubs'), 'name' => $txt['mg_club_albums']);
		}
		elseif ($album['id_owner'] > 0)
			$context['linktree'][] = array('url' => SkullGallery::url('sa=member;u=' . $album['id_owner']), 'name' => $txt['mg_member_albums']);

		foreach (SkullGallery::chain($album['id_album']) as $a)
			$context['linktree'][] = array('url' => SkullGallery::url('sa=album;id=' . $a['id_album']), 'name' => SkullGallery::esc($a['title']));
	}

	/**
	 * Albums for <select>s, indented by depth.
	 *
	 * @param bool $uploadOnly only albums the member can upload to / manage
	 */
	public static function albumOptions($manageOnly = false, $uploadOnly = false)
	{
		$albums = SkullGallery::albums();
		$out = array();
		$walk = function ($parent, $depth) use (&$walk, &$out, $albums, $manageOnly, $uploadOnly) {
			foreach ($albums as $a)
			{
				if ($a['id_parent'] !== $parent)
					continue;
				if (SkullGallery::canSeeAlbum($a) === false)
					continue;
				$ok = true;
				if ($manageOnly && !SkullGallery::canManageAlbum($a))
					$ok = false;
				if ($uploadOnly && !SkullGallery::canUpload($a))
					$ok = false;
				if ($ok)
					$out[$a['id_album']] = str_repeat('&nbsp;&nbsp;&nbsp;', $depth) . SkullGallery::esc($a['title']);
				$walk($a['id_album'], $depth + 1);
			}
		};
		$walk(0, 0);
		return $out;
	}

	protected static function gridJson(array $items, $next)
	{
		ob_start();
		template_mg_grid_items($items);
		$html = ob_get_clean();

		SkullGallery::json(array('ok' => true, 'html' => $html, 'next' => $next, 'count' => count($items)));
	}

	protected static function ogTags($title, $desc, $image, $albumId)
	{
		global $context;

		if (!in_array((int) $albumId, SkullGallery::publicAlbumIds(), true))
			return;

		$context['meta_tags'][] = array('property' => 'og:title', 'content' => SkullGallery::esc($title));
		$context['meta_tags'][] = array('property' => 'og:image', 'content' => $image);
		if ($desc !== '')
			$context['meta_tags'][] = array('property' => 'og:description', 'content' => SkullGallery::esc(shorten_subject(strip_tags(parse_bbc($desc, false)), 200)));
		$context['meta_tags'][] = array('name' => 'twitter:card', 'content' => 'summary_large_image');
	}

	public static function isFollowing($type, $target)
	{
		global $smcFunc;

		$me = SkullGallery::me();
		if ($me <= 0)
			return false;

		$request = $smcFunc['db_query']('', '
			SELECT 1 FROM {db_prefix}mg_follows
			WHERE id_member = {int:me} AND type = {int:type} AND id_target = {int:t}',
			array('me' => $me, 'type' => (int) $type, 't' => (int) $target)
		);
		$yes = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);

		return $yes;
	}

	public static function unlock()
	{
		global $smcFunc;

		checkSession();

		$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
		$return = isset($_POST['return']) ? (int) $_POST['return'] : $id;
		$album = SkullGallery::album($id);
		if (empty($album) || $album['privacy'] !== SkullGallery::PRIV_PASSWORD)
			SkullGallery::fail('mg_err_no_album', 404);

		// Light brute-force brake.
		$tries = isset($_SESSION['mg_unlock_tries']) ? $_SESSION['mg_unlock_tries'] : array('n' => 0, 't' => time());
		if (time() - $tries['t'] > 900)
			$tries = array('n' => 0, 't' => time());
		if ($tries['n'] >= 10)
			SkullGallery::fail('mg_err_too_many_tries', 429);

		$pass = isset($_POST['password']) ? (string) $_POST['password'] : '';
		if ($album['password'] === '' || !password_verify($pass, $album['password']))
		{
			$tries['n']++;
			$_SESSION['mg_unlock_tries'] = $tries;
			$_SESSION['mg_unlock_error'] = true;
			redirectexit('action=media;sa=album;id=' . $return);
		}

		$_SESSION['mg_unlocked'][$id] = hash('sha256', $album['password']);
		redirectexit('action=media;sa=album;id=' . $return);
	}

	/* ------------------------------------------------------------------
	 * Media page
	 * ---------------------------------------------------------------- */

	public static function view()
	{
		global $context, $txt, $smcFunc, $scripturl, $modSettings, $user_info, $memberContext;

		require_once(__DIR__ . '/SkullGallery-Integrations.php');

		$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
		$media = $id > 0 ? SkullGallery::loadMedia($id, false) : null;
		if (empty($media))
			SkullGallery::fail('mg_err_no_media', 404);

		$album = SkullGallery::album($media['id_album']);
		$locked = 0;
		$see = $album ? SkullGallery::canSeeAlbum($album, $locked) : false;
		if ($see === 'password')
			redirectexit('action=media;sa=album;id=' . $album['id_album']);
		if ($see !== true || (!$media['approved'] && !SkullGallery::canEditMedia($media)))
			SkullGallery::fail('mg_err_no_media', 404);

		self::albumLinktree($album);
		$me = SkullGallery::me();

		// Count a view once per session; mark as seen.
		if (empty($_SESSION['mg_viewed'][$id]))
		{
			$_SESSION['mg_viewed'][$id] = true;
			$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET views = views + 1 WHERE id_media = {int:id}', array('id' => $id));
			$media['views']++;
		}
		if ($me > 0 && SkullGallery::setting('mg_track_unviewed', 1) && $media['created'] > SkullGallery::seenBefore())
			$smcFunc['db_insert']('ignore', '{db_prefix}mg_seen', array('id_member' => 'int', 'id_media' => 'int'), array($me, $id), array('id_member', 'id_media'));

		$item = SkullGallery::prepareMedia($media);
		$canEdit = SkullGallery::canEditMedia($media);
		$canManage = SkullGallery::canManageAlbum($album);

		// Neighbours in the album (newest first) and a filmstrip.
		$strip = self::neighbours($media, 5);

		$exif = $media['exif'] !== '' ? json_decode($media['exif'], true) : array();
		$exifRows = array();
		if (is_array($exif))
		{
			if (!empty($exif['make']) || !empty($exif['model']))
				$exifRows[$txt['mg_exif_camera']] = SkullGallery::esc(trim((isset($exif['make']) && (!isset($exif['model']) || stripos($exif['model'], $exif['make']) === false) ? $exif['make'] . ' ' : '') . (isset($exif['model']) ? $exif['model'] : '')));
			if (!empty($exif['lens']))
				$exifRows[$txt['mg_exif_lens']] = SkullGallery::esc($exif['lens']);
			$settingsLine = array();
			foreach (array('focal', 'aperture', 'exposure', 'iso') as $k)
				if (!empty($exif[$k]))
					$settingsLine[] = SkullGallery::esc($exif[$k]);
			if (!empty($settingsLine))
				$exifRows[$txt['mg_exif_settings']] = implode(' &middot; ', $settingsLine);
			if (isset($exif['flash']))
				$exifRows[$txt['mg_exif_flash']] = $exif['flash'] ? $txt['mg_yes'] : $txt['mg_no'];
			if (!empty($exif['software']))
				$exifRows[$txt['mg_exif_software']] = SkullGallery::esc($exif['software']);
			if (isset($exif['lat'], $exif['lng']) && SkullGallery::setting('mg_show_gps', 0))
				$exifRows[$txt['mg_exif_location']] = '<a href="https://www.openstreetmap.org/?mlat=' . (float) $exif['lat'] . '&amp;mlon=' . (float) $exif['lng'] . '#map=14/' . (float) $exif['lat'] . '/' . (float) $exif['lng'] . '" target="_blank" rel="noopener nofollow">' . (float) $exif['lat'] . ', ' . (float) $exif['lng'] . '</a>';
		}
		if ($media['taken'])
			$exifRows = array($txt['mg_exif_taken'] => timeformat($media['taken'], false, 'none')) + $exifRows;

		// My rating, favourite, like, follows.
		$myRating = 0;
		$isFav = false;
		$liked = false;
		if ($me > 0)
		{
			$request = $smcFunc['db_query']('', '
				SELECT
					(SELECT rating FROM {db_prefix}mg_ratings WHERE id_media = {int:id} AND id_member = {int:me}) AS r,
					(SELECT COUNT(*) FROM {db_prefix}mg_favorites WHERE id_media = {int:id} AND id_member = {int:me}) AS f,
					(SELECT COUNT(*) FROM {db_prefix}user_likes WHERE content_type = {string:lt} AND content_id = {int:id} AND id_member = {int:me}) AS l',
				array('id' => $id, 'me' => $me, 'lt' => SkullGallery::LIKE_TYPE)
			);
			$row = $smcFunc['db_fetch_assoc']($request);
			$smcFunc['db_free_result']($request);
			$myRating = (int) $row['r'];
			$isFav = !empty($row['f']);
			$liked = !empty($row['l']);
		}

		// Area tags / notes.
		$notes = array();
		$request = $smcFunc['db_query']('', '
			SELECT n.id_note, n.id_member, n.label, n.x, n.y, n.w, n.h, n.added_by, mem.real_name
			FROM {db_prefix}mg_notes AS n
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = n.id_member)
			WHERE n.id_media = {int:id}
			ORDER BY n.id_note',
			array('id' => $id)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$notes[] = array(
				'id' => (int) $row['id_note'],
				'member' => (int) $row['id_member'],
				'label' => $row['id_member'] > 0 && $row['real_name'] !== null ? $row['real_name'] : SkullGallery::esc($row['label']),
				'href' => $row['id_member'] > 0 ? $scripturl . '?action=profile;u=' . (int) $row['id_member'] : '',
				'x' => (int) $row['x'] / 10, 'y' => (int) $row['y'] / 10, 'w' => (int) $row['w'] / 10, 'h' => (int) $row['h'] / 10,
				'can_remove' => $canEdit || ($me > 0 && ((int) $row['id_member'] === $me || (int) $row['added_by'] === $me)),
			);
		$smcFunc['db_free_result']($request);

		// Collections I could add this to.
		$myCollections = array();
		if ($me > 0)
		{
			$request = $smcFunc['db_query']('', '
				SELECT c.id_collection, c.title, CASE WHEN ci.id_media IS NULL THEN 0 ELSE 1 END AS has_it
				FROM {db_prefix}mg_collections AS c
					LEFT JOIN {db_prefix}mg_collection_items AS ci ON (ci.id_collection = c.id_collection AND ci.id_media = {int:id})
				WHERE c.id_member = {int:me}
				ORDER BY c.title',
				array('me' => $me, 'id' => $id)
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$myCollections[] = array('id' => (int) $row['id_collection'], 'title' => SkullGallery::esc($row['title']), 'has' => !empty($row['has_it']));
			$smcFunc['db_free_result']($request);
		}

		// Uploader card.
		$poster = null;
		if ($media['id_member'] > 0 && loadMemberData(array($media['id_member']), false, 'normal'))
		{
			loadMemberContext($media['id_member']);
			$poster = $memberContext[$media['id_member']];
		}

		$context['mg_media'] = $item + array(
			'raw' => $media,
			'description' => $media['description'] !== '' ? parse_bbc($media['description']) : '',
			'tags' => array_map(function ($t) { return array('name' => SkullGallery::esc($t), 'href' => SkullGallery::url('sa=tag;tag=' . urlencode($t))); }, SkullGallery::mediaTags($id)),
			'exif' => $exifRows,
			'notes' => $notes,
			'my_rating' => $myRating,
			'is_fav' => $isFav,
			'liked' => $liked,
			'size' => $media['filesize'] ? SkullGallery::formatBytes($media['filesize']) : '',
			'dimensions' => $media['width'] && $media['type'] !== 'audio' ? $media['width'] . ' &times; ' . $media['height'] : '',
			'embed_html' => self::embedHtml($media),
			'download' => ($canEdit || (allowedTo('mg_download') && $media['allow_download'])) && $media['type'] !== 'embed' ? SkullGallery::fileUrl($id, 'o') . ';dl=1' : '',
			'full' => $media['type'] === 'image' && ($canEdit || (allowedTo('mg_download') && $media['allow_download'])) ? SkullGallery::fileUrl($id, 'o', $media['updated']) : '',
			'can_edit' => $canEdit,
			'can_manage' => $canManage,
			'can_rate' => allowedTo('mg_rate') && $me > 0 && ($media['id_member'] !== $me || SkullGallery::setting('mg_rate_own', 0)),
			'can_comment' => allowedTo('mg_comment') && $album['allow_comments'] && $media['approved'],
			'can_tag' => $media['type'] === 'image' && $media['approved'] && ($canEdit || allowedTo('mg_tag_members')),
			'can_like' => !empty($modSettings['enable_likes']) && allowedTo('likes_like') && $me > 0 && $media['id_member'] !== $me && $media['approved'],
			'can_feature' => SkullGallery::isStaff(),
			'can_report' => $me > 0 && $media['id_member'] !== $me,
			'can_cover' => $canManage && $media['type'] !== 'audio',
			'is_following_member' => $media['id_member'] > 0 ? self::isFollowing(SkullGallery::FOLLOW_MEMBER, $media['id_member']) : false,
			'poster_card' => $poster,
			'collections' => $myCollections,
			'bbc' => '[media]' . $id . '[/media]',
			'permalink' => SkullGallery::url('sa=view;id=' . $id),
		);
		$context['mg_strip'] = $strip['items'];
		$context['mg_prev'] = $strip['prev'];
		$context['mg_next'] = $strip['next'];
		$context['mg_position'] = $strip['position'];
		$context['mg_album_info'] = array('id' => $album['id_album'], 'title' => $album['title'], 'href' => SkullGallery::url('sa=album;id=' . $album['id_album']), 'total' => $album['num_media']);
		$context['mg_ai'] = $canEdit && SkullGalleryIntegrations::aiAvailable();

		self::loadComments($media, $album);

		$context['page_title'] = $item['title'];
		$context['sub_template'] = 'mg_view';
		$context['canonical_url'] = SkullGallery::url('sa=view;id=' . $id);

		if (SkullGallery::setting('mg_og_tags', 1) && $item['has_thumb'] && $media['approved'])
			self::ogTags($item['title'], $media['description'], $media['type'] === 'image' ? $item['medium'] : SkullGallery::fileUrl($id, 'p'), $album['id_album']);
	}

	protected static function neighbours(array $media, $n)
	{
		global $smcFunc;

		$params = array('album' => $media['id_album'], 'created' => $media['created'], 'id' => $media['id_media'], 'yes' => 1, 'n' => $n);
		$approved = SkullGallery::canManageAlbum(SkullGallery::album($media['id_album'])) ? '' : ' AND m.approved = {int:yes}';

		$g = SkullGallery::gridSelect($params);
		$newer = $older = array();

		$request = $smcFunc['db_query']('', '
			SELECT ' . $g['select'] . '
			FROM {db_prefix}mg_media AS m' . $g['join'] . '
			WHERE m.id_album = {int:album}' . $approved . '
				AND (m.created > {int:created} OR (m.created = {int:created} AND m.id_media > {int:id}))
			ORDER BY m.created ASC, m.id_media ASC
			LIMIT {int:n}',
			$params
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$newer[] = SkullGallery::prepareMedia($row);
		$smcFunc['db_free_result']($request);

		$request = $smcFunc['db_query']('', '
			SELECT ' . $g['select'] . '
			FROM {db_prefix}mg_media AS m' . $g['join'] . '
			WHERE m.id_album = {int:album}' . $approved . '
				AND (m.created < {int:created} OR (m.created = {int:created} AND m.id_media < {int:id}))
			ORDER BY m.created DESC, m.id_media DESC
			LIMIT {int:n}',
			$params
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$older[] = SkullGallery::prepareMedia($row);
		$smcFunc['db_free_result']($request);

		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*) FROM {db_prefix}mg_media AS m
			WHERE m.id_album = {int:album}' . $approved . '
				AND (m.created > {int:created} OR (m.created = {int:created} AND m.id_media > {int:id}))',
			$params
		);
		list ($before) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$current = SkullGallery::prepareMedia($media + array('real_name' => '', 'is_new' => 0));
		$current['current'] = true;

		return array(
			'items' => array_merge(array_reverse($newer), array($current), $older),
			'prev' => !empty($newer) ? $newer[0] : null,
			'next' => !empty($older) ? $older[0] : null,
			'position' => (int) $before + 1,
		);
	}

	public static function embedHtml(array $media)
	{
		if ($media['type'] !== 'embed')
			return '';

		$id = rawurlencode($media['embed_id']);
		if ($media['embed_provider'] === 'youtube')
			$src = 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0';
		elseif ($media['embed_provider'] === 'vimeo')
			$src = 'https://player.vimeo.com/video/' . $id . '?dnt=1';
		else
			return '';

		return '<iframe src="' . $src . '" title="' . SkullGallery::esc($media['title']) . '" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>';
	}

	protected static function loadComments(array $media, array $album)
	{
		global $context, $smcFunc, $memberContext, $scripturl, $txt;

		$canSeeUnapproved = SkullGallery::canManageAlbum($album);
		$me = SkullGallery::me();
		$params = array('id' => $media['id_media'], 'yes' => 1, 'me' => $me);
		$where = 'c.id_media = {int:id}' . ($canSeeUnapproved ? '' : ' AND (c.approved = {int:yes} OR (c.id_member = {int:me} AND {int:me} > 0))');

		$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}mg_comments AS c WHERE ' . $where, $params);
		list ($total) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$per = max(5, (int) SkullGallery::setting('mg_comments_per_page', 15));
		$start = isset($_REQUEST['cstart']) ? max(0, (int) $_REQUEST['cstart']) : 0;
		$context['mg_comments_index'] = $total > $per ? constructPageIndex(SkullGallery::url('sa=view;id=' . $media['id_media']) . ';cstart=%1$d#comments', $start, (int) $total, $per, true) : '';

		$rows = array();
		$members = array();
		$request = $smcFunc['db_query']('', '
			SELECT c.id_comment, c.id_member, c.poster_name, c.body, c.approved, c.created, c.modified
			FROM {db_prefix}mg_comments AS c
			WHERE ' . $where . '
			ORDER BY c.created ASC, c.id_comment ASC
			LIMIT {int:start}, {int:per}',
			$params + array('start' => $start, 'per' => $per)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$rows[] = $row;
			if ($row['id_member'] > 0)
				$members[] = (int) $row['id_member'];
		}
		$smcFunc['db_free_result']($request);

		if (!empty($members))
		{
			loadMemberData(array_unique($members), false, 'normal');
			foreach (array_unique($members) as $m)
				loadMemberContext($m);
		}

		$editMinutes = (int) SkullGallery::setting('mg_comment_edit_minutes', 0);
		$context['mg_comments'] = array();
		foreach ($rows as $row)
		{
			$mid = (int) $row['id_member'];
			$own = $me > 0 && $mid === $me;
			$body = $row['body'];
			censorText($body);
			$context['mg_comments'][] = array(
				'id' => (int) $row['id_comment'],
				'member' => $mid > 0 && isset($memberContext[$mid]) ? $memberContext[$mid] : array('id' => 0, 'name' => $row['poster_name'], 'link' => $row['poster_name'], 'avatar' => array('image' => '')),
				'body' => parse_bbc($body, true, 'mgc' . (int) $row['id_comment']),
				'raw' => $row['body'],
				'time' => timeformat($row['created']),
				'modified' => $row['modified'] ? timeformat($row['modified']) : '',
				'approved' => !empty($row['approved']),
				'can_edit' => $canSeeUnapproved || ($own && !SkullGallery::postingBanned() && ($editMinutes === 0 || time() - (int) $row['created'] < $editMinutes * 60)),
				'can_delete' => $canSeeUnapproved || ($own && allowedTo('mg_manage_own')) || SkullGallery::canEditMedia($media),
				'can_report' => $me > 0 && !$own,
			);
		}
		$context['mg_comments_total'] = (int) $total;

		if (allowedTo('mg_comment'))
		{
			// Quick editor (plain textarea with BBCode).
			$context['mg_comment_form'] = true;
		}
	}

	/* ------------------------------------------------------------------
	 * Member gallery and profile
	 * ---------------------------------------------------------------- */

	public static function member()
	{
		global $context, $txt, $smcFunc, $memberContext, $user_info;

		$u = isset($_REQUEST['u']) ? (int) $_REQUEST['u'] : SkullGallery::me();
		if ($u <= 0)
			is_not_guest();

		if (!loadMemberData(array($u), false, 'normal'))
			SkullGallery::fail('mg_err_no_member', 404);
		loadMemberContext($u);

		self::memberData($u);

		$context['linktree'][] = array('url' => SkullGallery::url('sa=member;u=' . $u), 'name' => $memberContext[$u]['name']);
		$context['page_title'] = sprintf($txt['mg_member_gallery'], $memberContext[$u]['name']);
		$context['sub_template'] = 'mg_member';
	}

	public static function profileArea($memID = 0)
	{
		global $context, $txt, $memberContext, $user_info;

		if (empty($memID))
			$memID = isset($context['id_member']) ? (int) $context['id_member'] : (int) $user_info['id'];

		SkullGallery::loadAssets();
		if (!isset($memberContext[$memID]))
		{
			loadMemberData(array($memID), false, 'normal');
			loadMemberContext($memID);
		}

		self::memberData((int) $memID, SkullGallery::url('sa=member;u=' . (int) $memID));

		$context['page_title'] = sprintf($txt['mg_member_gallery'], $memberContext[$memID]['name']);
		$context['sub_template'] = 'mg_member';
		$context['mg_in_profile'] = true;
	}

	protected static function memberData($u, $base = null)
	{
		global $context, $memberContext;

		$per = (int) SkullGallery::setting('mg_per_page', 30);
		$isMe = $u === SkullGallery::me();
		$where = 'm.id_member = {int:u}';
		$params = array('u' => $u);

		$total = SkullGallery::countGrid($where, $params, $isMe);
		$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
		$base = $base === null ? SkullGallery::url('sa=member;u=' . $u) : $base;
		$context['page_index'] = constructPageIndex($base, $start, $total, $per);
		$items = SkullGallery::fetchGrid($where, $params, SkullGallery::sortOrder('new'), $per, $start, $isMe);

		if (SkullGallery::isAjax())
			self::gridJson($items, $start + $per < $total ? $base . ';start=' . ($start + $per) : '');

		$albums = array();
		foreach (SkullGallery::albums() as $a)
			if ($a['id_owner'] === $u && $a['id_club'] === 0 && $a['id_parent'] === 0 && SkullGallery::canSeeAlbum($a) !== false)
				$albums[] = SkullGallery::prepareAlbum($a);

		$context['mg_member'] = $memberContext[$u] + array(
			'gallery_total' => $total,
			'is_me' => $isMe,
			'is_following' => self::isFollowing(SkullGallery::FOLLOW_MEMBER, $u),
			'usage' => $isMe ? SkullGallery::formatBytes(SkullGallery::usage($u)) : '',
			'quota' => $isMe && SkullGallery::quota() > 0 ? SkullGallery::formatBytes(SkullGallery::quota()) : '',
			'can_create_album' => $isMe && self::canCreateAlbum(),
		);
		$context['mg_member_album_list'] = $albums;
		$context['mg_items'] = $items;
		$context['mg_next_url'] = $start + $per < $total ? $base . ';start=' . ($start + $per) : '';
		$context['mg_layout'] = SkullGallery::setting('mg_layout', 'justified');
	}

	/* ------------------------------------------------------------------
	 * Search and tags
	 * ---------------------------------------------------------------- */

	public static function search()
	{
		global $context, $txt, $smcFunc;

		$q = isset($_REQUEST['q']) ? trim($smcFunc['htmltrim']((string) $_REQUEST['q'])) : '';
		$type = isset($_REQUEST['type']) && in_array($_REQUEST['type'], array('image', 'video', 'audio', 'embed'), true) ? $_REQUEST['type'] : '';
		$sort = isset($_REQUEST['sort']) && in_array($_REQUEST['sort'], array('new', 'old', 'title', 'views', 'rating', 'comments', 'favorites'), true) ? $_REQUEST['sort'] : 'new';
		$albumId = isset($_REQUEST['album']) ? (int) $_REQUEST['album'] : 0;
		$tag = isset($_REQUEST['tag']) ? $smcFunc['strtolower'](trim((string) $_REQUEST['tag'])) : '';
		$memberName = isset($_REQUEST['by']) ? trim((string) $_REQUEST['by']) : '';
		$period = isset($_REQUEST['period']) ? (int) $_REQUEST['period'] : 0;

		$where = array();
		$params = array();

		if ($q !== '')
		{
			$like = '%' . strtr($smcFunc['htmlspecialchars']($q), array('\\' => '\\\\', '%' => '\%', '_' => '\_')) . '%';
			$where[] = '(m.title LIKE {string:q} OR m.description LIKE {string:q} OR m.id_media IN (SELECT mt.id_media FROM {db_prefix}mg_media_tags AS mt INNER JOIN {db_prefix}mg_tags AS t ON (t.id_tag = mt.id_tag) WHERE t.tag LIKE {string:qtag}))';
			$params['q'] = $like;
			$params['qtag'] = strtr($smcFunc['strtolower']($q), array('\\' => '\\\\', '%' => '\%', '_' => '\_')) . '%';
		}
		if ($type !== '')
		{
			$where[] = 'm.type = {string:type}';
			$params['type'] = $type;
		}
		if ($albumId > 0)
		{
			$ids = array_merge(array($albumId), SkullGallery::descendants($albumId));
			$params['albums'] = array_values(array_intersect($ids, SkullGallery::visibleAlbumIds()));
		}
		if ($tag !== '')
		{
			$where[] = 'm.id_media IN (SELECT mt.id_media FROM {db_prefix}mg_media_tags AS mt INNER JOIN {db_prefix}mg_tags AS t ON (t.id_tag = mt.id_tag) WHERE t.tag = {string:tag})';
			$params['tag'] = $tag;
		}
		if ($memberName !== '')
		{
			$request = $smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}members WHERE real_name = {string:n} OR member_name = {string:n} LIMIT 1', array('n' => $smcFunc['htmlspecialchars']($memberName)));
			$row = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			$where[] = 'm.id_member = {int:by}';
			$params['by'] = $row ? (int) $row[0] : -1;
		}
		if (in_array($period, array(1, 7, 30, 365), true))
		{
			$where[] = 'm.created > {int:since}';
			$params['since'] = time() - $period * 86400;
		}

		$searched = $q !== '' || $type !== '' || $albumId > 0 || $tag !== '' || $memberName !== '' || $period > 0 || isset($_REQUEST['sort']);

		$per = (int) SkullGallery::setting('mg_per_page', 30);
		$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
		$base = SkullGallery::url('sa=search' . ($q !== '' ? ';q=' . urlencode($q) : '') . ($type !== '' ? ';type=' . $type : '') . ';sort=' . $sort
			. ($albumId ? ';album=' . $albumId : '') . ($tag !== '' ? ';tag=' . urlencode($tag) : '') . ($memberName !== '' ? ';by=' . urlencode($memberName) : '') . ($period ? ';period=' . $period : ''));

		$total = 0;
		$items = array();
		if ($searched)
		{
			$w = implode(' AND ', $where);
			$total = SkullGallery::countGrid($w, $params);
			$items = SkullGallery::fetchGrid($w, $params, SkullGallery::sortOrder($sort), $per, $start);
		}

		if (SkullGallery::isAjax())
			self::gridJson($items, $start + $per < $total ? $base . ';start=' . ($start + $per) : '');

		$context['page_index'] = $searched ? constructPageIndex($base, $start, $total, $per) : '';
		$context['mg_search'] = array(
			'q' => SkullGallery::esc($q), 'type' => $type, 'sort' => $sort, 'album' => $albumId, 'tag' => SkullGallery::esc($tag),
			'by' => SkullGallery::esc($memberName), 'period' => $period, 'searched' => $searched, 'total' => $total,
		);
		$context['mg_album_options'] = self::albumOptions();
		$context['mg_items'] = $items;
		$context['mg_next_url'] = $start + $per < $total ? $base . ';start=' . ($start + $per) : '';
		$context['mg_layout'] = SkullGallery::setting('mg_layout', 'justified');
		$context['mg_tags'] = $searched ? array() : self::tagCloud(40);

		$context['linktree'][] = array('url' => SkullGallery::url('sa=search'), 'name' => $txt['mg_search']);
		$context['page_title'] = $tag !== '' ? sprintf($txt['mg_tagged'], SkullGallery::esc($tag)) : $txt['mg_search'];
		$context['sub_template'] = 'mg_search';
	}

	public static function tag()
	{
		$_REQUEST['tag'] = isset($_REQUEST['tag']) ? $_REQUEST['tag'] : '';
		self::search();
	}

	public static function tags()
	{
		global $context, $txt;

		$context['mg_tags'] = self::tagCloud(300);
		$context['linktree'][] = array('url' => SkullGallery::url('sa=tags'), 'name' => $txt['mg_all_tags']);
		$context['page_title'] = $txt['mg_all_tags'];
		$context['sub_template'] = 'mg_tags';
	}

	/* ------------------------------------------------------------------
	 * Stats
	 * ---------------------------------------------------------------- */

	public static function stats()
	{
		global $context, $txt, $smcFunc, $scripturl;

		$context['mg_stats'] = self::totals();
		$min = max(1, (int) SkullGallery::setting('mg_rating_min_votes', 3));

		$context['mg_top'] = array(
			'viewed' => SkullGallery::fetchGrid('', array(), SkullGallery::sortOrder('views'), 8),
			'rated' => SkullGallery::fetchGrid('m.rating_count >= {int:min}', array('min' => $min), SkullGallery::sortOrder('rating'), 8),
			'commented' => SkullGallery::fetchGrid('m.num_comments > {int:zero}', array('zero' => 0), SkullGallery::sortOrder('comments'), 8),
			'favorited' => SkullGallery::fetchGrid('m.num_favorites > {int:zero}', array('zero' => 0), SkullGallery::sortOrder('favorites'), 8),
			'week' => SkullGallery::fetchGrid('m.created > {int:since}', array('since' => time() - 7 * 86400), 'm.views + m.num_comments * 5 + m.num_favorites * 10 + m.num_likes * 5 DESC', 8),
		);

		$albums = SkullGallery::visibleAlbumIds();
		$context['mg_uploaders'] = array();
		$context['mg_recent_comments'] = array();
		if (!empty($albums))
		{
			$request = $smcFunc['db_query']('', '
				SELECT m.id_member, COALESCE(mem.real_name, MAX(m.poster_name)) AS name, COUNT(*) AS n, SUM(m.views) AS v
				FROM {db_prefix}mg_media AS m
					LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
				WHERE m.approved = {int:yes}
					AND m.id_album IN ({array_int:albums})
					AND m.id_member > {int:zero}
				GROUP BY m.id_member, mem.real_name
				ORDER BY n DESC
				LIMIT 10',
				array('yes' => 1, 'albums' => $albums, 'zero' => 0)
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$context['mg_uploaders'][] = array('name' => $row['name'], 'href' => SkullGallery::url('sa=member;u=' . (int) $row['id_member']), 'count' => (int) $row['n'], 'views' => (int) $row['v']);
			$smcFunc['db_free_result']($request);

			$request = $smcFunc['db_query']('', '
				SELECT c.id_comment, c.id_media, c.body, c.created, COALESCE(mem.real_name, c.poster_name) AS name, c.id_member, m.title, m.updated
				FROM {db_prefix}mg_comments AS c
					INNER JOIN {db_prefix}mg_media AS m ON (m.id_media = c.id_media)
					LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = c.id_member)
				WHERE c.approved = {int:yes}
					AND m.approved = {int:yes}
					AND m.id_album IN ({array_int:albums})
				ORDER BY c.created DESC
				LIMIT 8',
				array('yes' => 1, 'albums' => $albums)
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
			{
				$body = $row['body'];
				censorText($body);
				$context['mg_recent_comments'][] = array(
					'member' => $row['id_member'] > 0 ? '<a href="' . $scripturl . '?action=profile;u=' . (int) $row['id_member'] . '">' . $row['name'] . '</a>' : $row['name'],
					'snippet' => shorten_subject(strip_tags(parse_bbc($body, false)), 120),
					'time' => timeformat($row['created']),
					'href' => SkullGallery::url('sa=view;id=' . (int) $row['id_media']) . '#c' . (int) $row['id_comment'],
					'title' => $row['title'] !== '' ? SkullGallery::esc($row['title']) : $txt['mg_untitled'],
					'thumb' => SkullGallery::fileUrl((int) $row['id_media'], 't', (int) $row['updated']),
				);
			}
			$smcFunc['db_free_result']($request);
		}

		$context['linktree'][] = array('url' => SkullGallery::url('sa=stats'), 'name' => $txt['mg_stats']);
		$context['page_title'] = $txt['mg_stats'];
		$context['sub_template'] = 'mg_stats';
	}

	/* ------------------------------------------------------------------
	 * Favourites, unviewed, collections
	 * ---------------------------------------------------------------- */

	public static function favorites()
	{
		global $context, $txt;

		is_not_guest();
		$me = SkullGallery::me();
		$per = (int) SkullGallery::setting('mg_per_page', 30);
		$where = 'm.id_media IN (SELECT f.id_media FROM {db_prefix}mg_favorites AS f WHERE f.id_member = {int:me})';
		$params = array('me' => $me);
		$total = SkullGallery::countGrid($where, $params);
		$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
		$base = SkullGallery::url('sa=favorites');
		$items = SkullGallery::fetchGrid($where, $params, SkullGallery::sortOrder('new'), $per, $start);

		if (SkullGallery::isAjax())
			self::gridJson($items, $start + $per < $total ? $base . ';start=' . ($start + $per) : '');

		self::simpleGrid($txt['mg_favorites'], $items, $total, $base, $start, $per, $txt['mg_no_favorites']);
	}

	public static function unviewed()
	{
		global $context, $txt;

		is_not_guest();
		$me = SkullGallery::me();
		$per = (int) SkullGallery::setting('mg_per_page', 30);
		$where = 'm.created > {int:seen} AND m.id_member != {int:me} AND NOT EXISTS (SELECT 1 FROM {db_prefix}mg_seen AS s WHERE s.id_media = m.id_media AND s.id_member = {int:me})';
		$params = array('seen' => SkullGallery::seenBefore(), 'me' => $me);
		$total = SkullGallery::countGrid($where, $params);
		$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
		$base = SkullGallery::url('sa=unviewed');
		$items = SkullGallery::fetchGrid($where, $params, SkullGallery::sortOrder('new'), $per, $start);

		if (SkullGallery::isAjax())
			self::gridJson($items, $start + $per < $total ? $base . ';start=' . ($start + $per) : '');

		self::simpleGrid($txt['mg_unviewed'], $items, $total, $base, $start, $per, $txt['mg_no_unviewed']);
		$context['mg_mark_seen'] = $total > 0 ? SkullGallery::url('sa=markseen;' . $context['session_var'] . '=' . $context['session_id']) : '';
	}

	public static function markSeen()
	{
		global $smcFunc;

		is_not_guest();
		checkSession('get');

		$me = SkullGallery::me();
		$smcFunc['db_insert']('replace', '{db_prefix}mg_members',
			array('id_member' => 'int', 'seen_before' => 'int', 'last_visit' => 'int'),
			array($me, time(), time()), array('id_member'));
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_seen WHERE id_member = {int:me}', array('me' => $me));

		redirectexit('action=media');
	}

	protected static function simpleGrid($title, array $items, $total, $base, $start, $per, $empty)
	{
		global $context;

		$context['page_index'] = constructPageIndex($base, $start, $total, $per);
		$context['mg_items'] = $items;
		$context['mg_grid_title'] = $title;
		$context['mg_grid_empty'] = $empty;
		$context['mg_grid_total'] = $total;
		$context['mg_next_url'] = $start + $per < $total ? $base . ';start=' . ($start + $per) : '';
		$context['mg_layout'] = SkullGallery::setting('mg_layout', 'justified');
		$context['linktree'][] = array('url' => $base, 'name' => $title);
		$context['page_title'] = $title;
		$context['sub_template'] = 'mg_simple_grid';
	}

	public static function canSeeCollection(array $c)
	{
		$me = SkullGallery::me();
		if ($me > 0 && (int) $c['id_member'] === $me)
			return true;
		if (SkullGallery::isStaff())
			return true;
		if ((int) $c['privacy'] === 0)
			return true;
		if ((int) $c['privacy'] === 1)
			return $me > 0;
		return false;
	}

	public static function loadCollection($id)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT c.*, COALESCE(mem.real_name, {string:empty}) AS real_name
			FROM {db_prefix}mg_collections AS c
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = c.id_member)
			WHERE c.id_collection = {int:id}',
			array('id' => (int) $id, 'empty' => '')
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		return $row ?: null;
	}

	public static function collections()
	{
		global $context, $txt, $smcFunc;

		$me = SkullGallery::me();
		$u = isset($_REQUEST['u']) ? (int) $_REQUEST['u'] : 0;

		$where = $u > 0 ? 'c.id_member = {int:u}' : '1=1';
		$privacy = SkullGallery::isStaff() ? '' : ' AND (c.privacy = 0' . ($me > 0 ? ' OR c.privacy = 1 OR c.id_member = {int:me}' : '') . ')';

		$context['mg_collections'] = array();
		$request = $smcFunc['db_query']('', '
			SELECT c.id_collection, c.id_member, c.title, c.privacy, c.num_items, c.updated, COALESCE(mem.real_name, {string:empty}) AS real_name,
				(SELECT ci.id_media FROM {db_prefix}mg_collection_items AS ci WHERE ci.id_collection = c.id_collection ORDER BY ci.added DESC LIMIT 1) AS cover
			FROM {db_prefix}mg_collections AS c
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = c.id_member)
			WHERE ' . $where . $privacy . '
				AND (c.num_items > 0 OR c.id_member = {int:me})
			ORDER BY CASE WHEN c.id_member = {int:me} THEN 0 ELSE 1 END, c.updated DESC
			LIMIT 100',
			array('u' => $u, 'me' => $me, 'empty' => '')
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['mg_collections'][] = array(
				'id' => (int) $row['id_collection'],
				'title' => SkullGallery::esc($row['title']),
				'href' => SkullGallery::url('sa=collection;id=' . (int) $row['id_collection']),
				'owner' => $row['real_name'],
				'mine' => $me > 0 && (int) $row['id_member'] === $me,
				'num' => (int) $row['num_items'],
				'privacy' => (int) $row['privacy'],
				'cover' => !empty($row['cover']) ? SkullGallery::fileUrl((int) $row['cover'], 't') : '',
			);
		$smcFunc['db_free_result']($request);

		$context['mg_can_collect'] = $me > 0;
		$context['linktree'][] = array('url' => SkullGallery::url('sa=collections'), 'name' => $txt['mg_collections']);
		$context['page_title'] = $txt['mg_collections'];
		$context['sub_template'] = 'mg_collections';
	}

	public static function collection()
	{
		global $context, $txt;

		$c = self::loadCollection(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0);
		if (empty($c) || !self::canSeeCollection($c))
			SkullGallery::fail('mg_err_no_collection', 404);

		$per = (int) SkullGallery::setting('mg_per_page', 30);
		$where = 'm.id_media IN (SELECT ci.id_media FROM {db_prefix}mg_collection_items AS ci WHERE ci.id_collection = {int:c})';
		$params = array('c' => (int) $c['id_collection']);
		$total = SkullGallery::countGrid($where, $params);
		$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
		$base = SkullGallery::url('sa=collection;id=' . (int) $c['id_collection']);
		$items = SkullGallery::fetchGrid($where, $params, SkullGallery::sortOrder('new'), $per, $start);

		if (SkullGallery::isAjax())
			self::gridJson($items, $start + $per < $total ? $base . ';start=' . ($start + $per) : '');

		$context['linktree'][] = array('url' => SkullGallery::url('sa=collections'), 'name' => $txt['mg_collections']);
		self::simpleGrid(SkullGallery::esc($c['title']), $items, $total, $base, $start, $per, $txt['mg_collection_empty']);

		$mine = SkullGallery::me() > 0 && (int) $c['id_member'] === SkullGallery::me();
		$context['mg_collection'] = array(
			'id' => (int) $c['id_collection'],
			'description' => $c['description'] !== '' ? parse_bbc($c['description']) : '',
			'owner' => $c['real_name'],
			'owner_href' => SkullGallery::url('sa=member;u=' . (int) $c['id_member']),
			'can_edit' => $mine || SkullGallery::isStaff(),
			'edit' => SkullGallery::url('sa=collectionedit;id=' . (int) $c['id_collection']),
		);
	}

	/* ------------------------------------------------------------------
	 * Club albums
	 * ---------------------------------------------------------------- */

	public static function clubs()
	{
		global $context, $txt;

		require_once(__DIR__ . '/SkullGallery-Integrations.php');

		$albums = array();
		foreach (SkullGallery::albums() as $a)
			if ($a['id_club'] > 0 && $a['id_parent'] === 0 && SkullGallery::canSeeAlbum($a) === true)
				$albums[] = SkullGallery::prepareAlbum($a);
		self::addClubNames($albums);

		$context['mg_club_album_list'] = $albums;
		$context['mg_clubs_enabled'] = SkullGalleryIntegrations::active('clubs');
		$context['mg_my_clubs'] = allowedTo('mg_create_album') ? SkullGalleryIntegrations::clubsForMember(true) : array();
		$context['linktree'][] = array('url' => SkullGallery::url('sa=clubs'), 'name' => $txt['mg_club_albums']);
		$context['page_title'] = $txt['mg_club_albums'];
		$context['sub_template'] = 'mg_clubs';
	}

	/* ------------------------------------------------------------------
	 * Slideshow data, likes, RSS and API
	 * ---------------------------------------------------------------- */

	/**
	 * Every item in an album for the slideshow (no 50-image cap).
	 */
	public static function slideshow()
	{
		$id = isset($_REQUEST['album']) ? (int) $_REQUEST['album'] : 0;
		$album = SkullGallery::album($id);
		if (empty($album) || SkullGallery::canSeeAlbum($album) !== true)
			SkullGallery::jsonError('mg_err_no_album', 404);

		$sort = isset($_GET['sort']) ? (string) $_GET['sort'] : $album['sort_media'];
		$items = SkullGallery::fetchGrid('m.id_album = {int:album} AND m.type != {string:audio}', array('album' => $id, 'audio' => 'audio'), SkullGallery::sortOrder($sort), 2000);

		$out = array();
		foreach ($items as $i)
			$out[] = array('id' => $i['id'], 'title' => $i['title'], 'type' => $i['type'], 'href' => $i['href'], 'src' => $i['type'] === 'image' ? $i['medium'] : ($i['src'] !== '' ? $i['src'] : $i['medium']), 'poster' => $i['medium'], 'w' => $i['width'], 'h' => $i['height'], 'nsfw' => $i['nsfw']);

		SkullGallery::json(array('ok' => true, 'items' => $out));
	}

	public static function likeInfo()
	{
		global $smcFunc;

		$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
		$media = SkullGallery::loadMedia($id);
		if (empty($media))
			SkullGallery::jsonError('mg_err_no_media', 404);

		$n = SkullGallery::recountLikes($id);
		$liked = false;
		if (SkullGallery::me() > 0)
		{
			$request = $smcFunc['db_query']('', 'SELECT 1 FROM {db_prefix}user_likes WHERE content_type = {string:t} AND content_id = {int:id} AND id_member = {int:me}',
				array('t' => SkullGallery::LIKE_TYPE, 'id' => $id, 'me' => SkullGallery::me()));
			$liked = $smcFunc['db_num_rows']($request) > 0;
			$smcFunc['db_free_result']($request);
		}

		SkullGallery::json(array('ok' => true, 'count' => $n, 'liked' => $liked));
	}

	public static function rss()
	{
		global $context, $mbname, $boardurl, $smcFunc;

		if (!SkullGallery::setting('mg_rss', 1))
			SkullGallery::fail('mg_err_disabled', 404);

		$public = SkullGallery::publicAlbumIds();
		$albumId = isset($_REQUEST['album']) ? (int) $_REQUEST['album'] : 0;
		if ($albumId > 0 && !in_array($albumId, $public, true))
			SkullGallery::fail('mg_err_no_album', 404);
		$albums = $albumId > 0 ? array_values(array_intersect(array_merge(array($albumId), SkullGallery::descendants($albumId)), $public)) : $public;
		$album = $albumId > 0 ? SkullGallery::album($albumId) : null;

		$items = empty($albums) ? array() : SkullGallery::fetchGrid('', array('albums' => $albums), SkullGallery::sortOrder('new'), 30);

		$title = $mbname . ' - ' . ($album ? $album['title'] : $GLOBALS['txt']['mg_menu']);
		$link = $album ? SkullGallery::url('sa=album;id=' . $albumId) : SkullGallery::url();

		while (ob_get_level() > 0 && @ob_end_clean());
		header('Content-Type: application/rss+xml; charset=UTF-8');

		$x = function ($s) { return htmlspecialchars(un_htmlspecialchars((string) $s), ENT_XML1 | ENT_QUOTES, 'UTF-8'); };

		echo '<?xml version="1.0" encoding="UTF-8"?>', "\n",
			'<rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/"><channel>',
			'<title>', $x($title), '</title><link>', $x($link), '</link><description>', $x($title), '</description>';
		foreach ($items as $i)
			echo '<item><title>', $x($i['title']), '</title><link>', $x($i['href']), '</link><guid isPermaLink="true">', $x($i['href']), '</guid>',
				'<pubDate>', gmdate('D, d M Y H:i:s', $i['timestamp']), ' GMT</pubDate>',
				'<description>', $x('<a href="' . $i['href'] . '"><img src="' . $i['thumb'] . '" alt=""></a>'), '</description>',
				$i['has_thumb'] && !$i['nsfw'] ? '<media:thumbnail url="' . $x($i['thumb']) . '" />' : '',
				'</item>';
		echo '</channel></rss>';
		exit;
	}

	/**
	 * Read-only JSON API, using the visitor's own permissions.
	 *
	 *   ?action=media;sa=api;q=recent[;limit=20][;album=ID]
	 *   ?action=media;sa=api;q=media;id=ID
	 *   ?action=media;sa=api;q=album;id=ID
	 *   ?action=media;sa=api;q=albums
	 *   ?action=media;sa=api;q=search;s=TEXT
	 */
	public static function api()
	{
		if (!SkullGallery::setting('mg_api', 1))
			SkullGallery::jsonError('mg_err_disabled', 404);

		$q = isset($_REQUEST['q']) ? (string) $_REQUEST['q'] : 'recent';
		$limit = isset($_REQUEST['limit']) ? max(1, min(100, (int) $_REQUEST['limit'])) : 20;
		$pub = function ($i) {
			return array(
				'id' => $i['id'], 'title' => un_htmlspecialchars($i['title']), 'type' => $i['type'], 'url' => $i['href'],
				'thumbnail' => $i['thumb'], 'medium' => $i['medium'], 'width' => $i['width'], 'height' => $i['height'],
				'views' => $i['views'], 'comments' => $i['comments'], 'rating' => $i['rating'], 'votes' => $i['votes'],
				'nsfw' => $i['nsfw'], 'created' => $i['timestamp'], 'member' => array('id' => $i['poster']['id'], 'name' => $i['poster']['name']),
				'album' => $i['album'] ? array('id' => $i['album']['id'], 'title' => un_htmlspecialchars($i['album']['title'])) : null,
			);
		};

		switch ($q)
		{
			case 'media':
				$m = SkullGallery::loadMedia(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0);
				if (empty($m) || !$m['approved'])
					SkullGallery::jsonError('mg_err_no_media', 404);
				$i = SkullGallery::prepareMedia($m);
				SkullGallery::json(array('ok' => true, 'media' => $pub($i) + array('description' => $m['description'], 'tags' => SkullGallery::mediaTags($m['id_media']))));
				break;

			case 'album':
				$a = SkullGallery::album(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0);
				if (empty($a) || SkullGallery::canSeeAlbum($a) !== true)
					SkullGallery::jsonError('mg_err_no_album', 404);
				$items = SkullGallery::fetchGrid('m.id_album = {int:a}', array('a' => $a['id_album']), SkullGallery::sortOrder($a['sort_media']), $limit);
				SkullGallery::json(array('ok' => true, 'album' => array('id' => $a['id_album'], 'title' => un_htmlspecialchars($a['title']), 'count' => $a['num_media'], 'url' => SkullGallery::url('sa=album;id=' . $a['id_album'])), 'items' => array_map($pub, $items)));
				break;

			case 'albums':
				$out = array();
				foreach (SkullGallery::albums() as $a)
					if (SkullGallery::canSeeAlbum($a) === true)
						$out[] = array('id' => $a['id_album'], 'parent' => $a['id_parent'], 'title' => un_htmlspecialchars($a['title']), 'count' => $a['num_media'], 'url' => SkullGallery::url('sa=album;id=' . $a['id_album']));
				SkullGallery::json(array('ok' => true, 'albums' => $out));
				break;

			case 'search':
				global $smcFunc;
				$s = isset($_REQUEST['s']) ? trim((string) $_REQUEST['s']) : '';
				if ($s === '')
					SkullGallery::json(array('ok' => true, 'items' => array()));
				$like = '%' . strtr($smcFunc['htmlspecialchars']($s), array('\\' => '\\\\', '%' => '\%', '_' => '\_')) . '%';
				$items = SkullGallery::fetchGrid('(m.title LIKE {string:q} OR m.description LIKE {string:q})', array('q' => $like), SkullGallery::sortOrder('new'), $limit);
				SkullGallery::json(array('ok' => true, 'items' => array_map($pub, $items)));
				break;

			default:
				$params = array();
				$albumId = isset($_REQUEST['album']) ? (int) $_REQUEST['album'] : 0;
				if ($albumId > 0)
					$params['albums'] = array_values(array_intersect(array_merge(array($albumId), SkullGallery::descendants($albumId)), SkullGallery::visibleAlbumIds()));
				$items = SkullGallery::fetchGrid('', $params, SkullGallery::sortOrder('new'), $limit);
				SkullGallery::json(array('ok' => true, 'items' => array_map($pub, $items)));
		}
	}
}
