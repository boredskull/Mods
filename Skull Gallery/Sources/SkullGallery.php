<?php

/**
 * Skull Gallery for SMF 2.1
 *
 * A full media gallery built on SMF: site, member and club albums with
 * unlimited nesting and per-album privacy, drag-and-drop bulk uploads,
 * images, video, audio and YouTube/Vimeo embeds, WebP variants, watermarks,
 * EXIF with GPS stripping, duplicate detection, a lightbox and slideshow,
 * member tagging, ratings, likes, favourites, collections, follows, alerts,
 * a moderation queue, statistics, RSS and a JSON API. It plugs into the
 * BoredSkull ecosystem (Clubs, Activity Stream, Trust Levels, Community
 * Digest, AI Assistant) and SMF's own likes and mentions.
 *
 * This file: settings, access rules, hooks and the action router.
 *
 * @package SkullGallery
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.1
 */

if (!defined('SMF'))
	die('No direct access...');

class SkullGallery
{
	const VERSION = '1.2.1';

	// Album privacy
	const PRIV_EVERYONE = 0;
	const PRIV_MEMBERS = 1;
	const PRIV_BUDDIES = 2;
	const PRIV_PRIVATE = 3;
	const PRIV_GROUPS = 4;
	const PRIV_PASSWORD = 5;

	// Who can upload into a site album
	const UP_STAFF = 0;
	const UP_ANYONE = 1;

	// Follow targets
	const FOLLOW_ALBUM = 1;
	const FOLLOW_MEMBER = 2;

	// Like content type (SMF limits this to 6 characters)
	const LIKE_TYPE = 'mgm';

	protected static $albums = null;
	protected static $visible = array();
	protected static $visibleIds = null;
	protected static $buddyLists = array();
	protected static $loaded = false;
	protected static $childMap = null;
	protected static $preloaded = array();

	/* ------------------------------------------------------------------
	 * Settings and small helpers
	 * ---------------------------------------------------------------- */

	public static function setting($key, $default = null)
	{
		global $modSettings;

		return isset($modSettings[$key]) && $modSettings[$key] !== '' ? $modSettings[$key] : $default;
	}

	public static function enabled()
	{
		return (bool) self::setting('mg_enabled', 0);
	}

	public static function storagePath()
	{
		global $boarddir;

		$path = rtrim((string) self::setting('mg_path', $boarddir . '/mg_files'), '/\\');
		return $path;
	}

	public static function isStaff()
	{
		return allowedTo('mg_moderate');
	}

	public static function me()
	{
		global $user_info;

		return (int) $user_info['id'];
	}

	public static function url($params = '')
	{
		global $scripturl;

		return $scripturl . '?action=media' . ($params !== '' ? ';' . ltrim($params, ';') : '');
	}

	public static function fileUrl($id, $variant = 't', $stamp = 0)
	{
		return self::url('sa=file;id=' . (int) $id . ';v=' . $variant . ($stamp ? ';t=' . (int) $stamp : ''));
	}

	public static function esc($string)
	{
		global $smcFunc;

		return $smcFunc['htmlspecialchars']((string) $string, ENT_QUOTES);
	}

	public static function loadAssets()
	{
		global $context, $txt, $modSettings;

		if (self::$loaded)
			return;
		self::$loaded = true;

		loadLanguage('SkullGallery');
		loadTemplate('SkullGallery');
		loadCSSFile('skullgallery.css', array('minimize' => true, 'seed' => self::VERSION), 'smf_skullgallery');
		loadJavaScriptFile('skullgallery.js', array('minimize' => true, 'defer' => true, 'seed' => self::VERSION), 'smf_skullgallery');

		addJavaScriptVar('mg_config', json_encode(array(
			'url' => self::url(),
			'session_var' => $context['session_var'],
			'session_id' => $context['session_id'],
			'interval' => max(2, (int) self::setting('mg_slideshow_interval', 5)),
			'nsfw_blur' => (bool) self::setting('mg_nsfw_blur', 1),
			'max_size' => (int) self::setting('mg_max_filesize', 20480) * 1024,
			'max_video' => (int) self::setting('mg_max_video_size', 204800) * 1024,
			'per_batch' => (int) self::setting('mg_files_per_batch', 50),
			'likes' => !empty($modSettings['enable_likes']),
			'txt' => array(
				'close' => $txt['mg_close'],
				'prev' => $txt['mg_prev'],
				'next' => $txt['mg_next'],
				'play' => $txt['mg_slideshow_play'],
				'pause' => $txt['mg_slideshow_pause'],
				'fullscreen' => $txt['mg_fullscreen'],
				'open' => $txt['mg_open_page'],
				'uploading' => $txt['mg_uploading'],
				'done' => $txt['mg_upload_done'],
				'failed' => $txt['mg_upload_failed'],
				'alt' => $txt['mg_alt'],
				'retry' => $txt['mg_retry_failed'],
				'partial' => $txt['mg_upload_partial'],
				'too_big' => $txt['mg_err_too_big_js'],
				'bad_type' => $txt['mg_err_type_js'],
				'all_done' => $txt['mg_upload_all_done'],
				'view_uploads' => $txt['mg_view_uploads'],
				'tag_prompt' => $txt['mg_tag_prompt'],
				'tag_mode' => $txt['mg_tag_mode_on'],
				'remove' => $txt['mg_remove'],
				'confirm' => $txt['mg_confirm_delete'],
				'show_nsfw' => $txt['mg_show_nsfw'],
				'loading' => $txt['mg_loading'],
				'error' => $txt['mg_err_generic'],
				'of' => $txt['mg_of'],
				'desc' => $txt['mg_description'],
				'tags' => $txt['mg_tags_placeholder'],
				'pending' => $txt['mg_pending'],
				'dup' => $txt['mg_possible_duplicate'],
			),
		)), false);
	}

	/**
	 * Send JSON and stop.
	 */
	public static function json($data)
	{
		while (ob_get_level() > 0 && @ob_end_clean());
		ob_start();

		if (!headers_sent())
		{
			header('Content-Type: application/json; charset=UTF-8');
			header('X-Content-Type-Options: nosniff');
		}
		echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
		obExit(false);
	}

	public static function jsonError($key, $code = 400)
	{
		global $txt;

		loadLanguage('SkullGallery');
		if (!headers_sent())
			http_response_code($code);
		self::json(array('ok' => false, 'error' => isset($txt[$key]) ? $txt[$key] : $key));
	}

	public static function isAjax()
	{
		return isset($_REQUEST['xml']) || isset($_REQUEST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
	}

	/**
	 * Fail with a language string, as JSON for AJAX requests.
	 */
	public static function fail($key, $code = 403)
	{
		if (self::isAjax())
			self::jsonError($key, $code);

		loadLanguage('SkullGallery');
		fatal_lang_error($key, false, array(), $code);
	}

	/* ------------------------------------------------------------------
	 * Albums and access rules
	 * ---------------------------------------------------------------- */

	/**
	 * Every album, keyed by id (cached; descriptions loaded separately).
	 */
	public static function albums()
	{
		global $smcFunc;

		if (self::$albums !== null)
			return self::$albums;

		if (($cached = cache_get_data('mg_albums', 300)) !== null)
			return self::$albums = $cached;

		self::$albums = array();
		$request = $smcFunc['db_query']('', '
			SELECT id_album, id_parent, id_owner, id_club, title, privacy, member_groups, password, cover, sort_order,
				num_media, last_media, last_time, id_board, upload_mode, allow_comments, approve_uploads, sort_media, created, updated
			FROM {db_prefix}mg_albums
			ORDER BY sort_order, id_album',
			array()
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			foreach (array('id_album', 'id_parent', 'id_owner', 'id_club', 'privacy', 'cover', 'sort_order', 'num_media', 'last_media', 'last_time', 'id_board', 'upload_mode', 'allow_comments', 'approve_uploads', 'created', 'updated') as $k)
				$row[$k] = (int) $row[$k];
			$row['groups'] = $row['member_groups'] === '' ? array() : array_map('intval', explode(',', $row['member_groups']));
			self::$albums[$row['id_album']] = $row;
		}
		$smcFunc['db_free_result']($request);

		cache_put_data('mg_albums', self::$albums, 300);

		return self::$albums;
	}

	public static function album($id)
	{
		$albums = self::albums();
		return isset($albums[(int) $id]) ? $albums[(int) $id] : null;
	}

	public static function flushAlbums()
	{
		self::$albums = null;
		self::$visible = array();
		self::$visibleIds = null;
		self::$childMap = null;
		cache_put_data('mg_albums', null, 0);
	}

	public static function albumDescription($id)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT description FROM {db_prefix}mg_albums WHERE id_album = {int:id}', array('id' => (int) $id));
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		return $row ? $row[0] : '';
	}

	/**
	 * Parent chain from the top down, including the album itself.
	 */
	public static function chain($id)
	{
		$albums = self::albums();
		$chain = array();
		while ($id != 0)
		{
			if (!isset($albums[$id]) || isset($chain[$id]))
				return array();
			$chain[$id] = $albums[$id];
			$id = $albums[$id]['id_parent'];
		}
		return array_reverse($chain);
	}

	public static function children($id)
	{
		// Built once per request, so album lists don't rescan every album for each one.
		if (self::$childMap === null)
		{
			self::$childMap = array();
			foreach (self::albums() as $a)
				self::$childMap[$a['id_parent']][$a['id_album']] = $a;
		}
		return isset(self::$childMap[(int) $id]) ? self::$childMap[(int) $id] : array();
	}

	/**
	 * Can anyone at all (guests included) see this album and every parent?
	 * No password, no club, no member or group limits.
	 */
	public static function isPublicAlbum($id)
	{
		$chain = self::chain((int) $id);
		if (empty($chain))
			return false;
		foreach ($chain as $c)
			if ($c['id_club'] > 0 || $c['privacy'] !== self::PRIV_EVERYONE)
				return false;
		return true;
	}

	public static function descendants($id)
	{
		$ids = array();
		$queue = array((int) $id);
		$seen = array((int) $id => true);
		while (!empty($queue))
		{
			$current = array_shift($queue);
			foreach (self::children($current) as $c)
			{
				if (isset($seen[$c['id_album']]))
					continue;
				$seen[$c['id_album']] = true;
				$ids[] = $c['id_album'];
				$queue[] = $c['id_album'];
			}
		}
		return $ids;
	}

	protected static function ownerBuddies($owner)
	{
		global $smcFunc;

		$owner = (int) $owner;
		if (isset(self::$buddyLists[$owner]))
			return self::$buddyLists[$owner];

		$owners = array($owner);
		foreach (self::albums() as $a)
			if ($a['privacy'] === self::PRIV_BUDDIES && !isset(self::$buddyLists[$a['id_owner']]))
				$owners[] = $a['id_owner'];
		$owners = array_unique($owners);

		foreach ($owners as $o)
			self::$buddyLists[$o] = array();

		$request = $smcFunc['db_query']('', '
			SELECT id_member, buddy_list
			FROM {db_prefix}members
			WHERE id_member IN ({array_int:owners})',
			array('owners' => $owners)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			self::$buddyLists[(int) $row['id_member']] = $row['buddy_list'] === '' ? array() : array_map('intval', explode(',', $row['buddy_list']));
		$smcFunc['db_free_result']($request);

		return self::$buddyLists[$owner];
	}

	public static function isUnlocked($id)
	{
		$album = self::album($id);
		return !empty($album['password']) && isset($_SESSION['mg_unlocked'][$id])
			&& $_SESSION['mg_unlocked'][$id] === hash('sha256', $album['password']);
	}

	/**
	 * Can the current member see this album (ignoring its parents)?
	 *
	 * @return bool|string true, false, or 'password' when a password is needed.
	 */
	public static function canSeeSingle(array $album)
	{
		global $user_info;

		$me = self::me();

		// Club albums follow the club's own visibility rules.
		if ($album['id_club'] > 0)
		{
			require_once(__DIR__ . '/SkullGallery-Integrations.php');
			return SkullGalleryIntegrations::clubCanSee($album['id_club']);
		}

		if ($me > 0 && $album['id_owner'] === $me)
			return true;
		if (self::isStaff())
			return true;

		$result = false;
		switch ($album['privacy'])
		{
			case self::PRIV_EVERYONE:
				$result = true;
				break;
			case self::PRIV_MEMBERS:
				$result = !$user_info['is_guest'];
				break;
			case self::PRIV_BUDDIES:
				$result = $me > 0 && in_array($me, self::ownerBuddies($album['id_owner']), true);
				break;
			case self::PRIV_PRIVATE:
				$result = false;
				break;
			case self::PRIV_GROUPS:
				$result = count(array_intersect($album['groups'], array_map('intval', $user_info['groups']))) > 0;
				break;
			case self::PRIV_PASSWORD:
				$result = self::isUnlocked($album['id_album']) ? true : 'password';
				break;
		}

		call_integration_hook('integrate_mg_can_see_album', array(&$result, $album));

		return $result;
	}

	/**
	 * Can the current member see this album, including every parent?
	 *
	 * @return bool|string true, false or 'password' (id stored in $locked).
	 */
	public static function canSeeAlbum($album, &$locked = 0)
	{
		if (is_numeric($album))
			$album = self::album($album);
		if (empty($album))
			return false;

		$key = $album['id_album'];
		if (isset(self::$visible[$key]))
		{
			$locked = self::$visible[$key][1];
			return self::$visible[$key][0];
		}

		$chain = self::chain($key);
		$result = !empty($chain);
		$locked = 0;
		foreach ($chain as $a)
		{
			$r = self::canSeeSingle($a);
			if ($r === false)
			{
				$result = false;
				$locked = 0;
				break;
			}
			if ($r === 'password' && $result === true)
			{
				$result = 'password';
				$locked = $a['id_album'];
			}
		}

		self::$visible[$key] = array($result, $locked);

		return $result;
	}

	/**
	 * Ids of every album whose media the current member can see right now.
	 */
	public static function visibleAlbumIds()
	{
		if (self::$visibleIds !== null)
			return self::$visibleIds;

		$ids = array();
		foreach (self::albums() as $a)
			if (self::canSeeAlbum($a) === true)
				$ids[] = $a['id_album'];

		// Callers must check for an empty list before using it in IN ().
		return self::$visibleIds = $ids;
	}

	/**
	 * Albums anyone can see (guests and members alike, no password, no club):
	 * safe for RSS, Open Graph and digests sent to other members.
	 */
	public static function publicAlbumIds($membersToo = false)
	{
		$albums = self::albums();
		$ids = array();
		foreach ($albums as $a)
		{
			$chain = self::chain($a['id_album']);
			$ok = !empty($chain);
			foreach ($chain as $c)
				if ($c['id_club'] > 0 || !in_array($c['privacy'], $membersToo ? array(self::PRIV_EVERYONE, self::PRIV_MEMBERS) : array(self::PRIV_EVERYONE), true))
				{
					$ok = false;
					break;
				}
			if ($ok)
				$ids[] = $a['id_album'];
		}
		return $ids;
	}

	public static function isAlbumOwner(array $album)
	{
		return self::me() > 0 && $album['id_owner'] === self::me() && $album['id_club'] === 0;
	}

	/**
	 * SMF's own test for members who may read but not post: banned from posting, or muted by a warning.
	 * For things allowed by role or ownership, which integrate_post_ban_permissions can't take away.
	 */
	public static function postingBanned()
	{
		global $user_info, $modSettings;

		return empty($user_info['is_admin'])
			&& (isset($_SESSION['ban']['cannot_post']) || (!empty($modSettings['warning_mute']) && $modSettings['warning_mute'] <= $user_info['warning']));
	}

	/**
	 * Staff, the owner of a member album, or a club leader.
	 */
	public static function canManageAlbum(array $album)
	{
		if (self::isStaff() && $album['id_club'] === 0)
			return true;

		if ($album['id_club'] > 0)
		{
			require_once(__DIR__ . '/SkullGallery-Integrations.php');
			return (SkullGalleryIntegrations::clubIsLeader($album['id_club']) && !self::postingBanned()) || allowedTo('admin_forum');
		}

		return self::isAlbumOwner($album) && allowedTo('mg_manage_own');
	}

	public static function canUpload(array $album)
	{
		if (!allowedTo('mg_upload') || self::canSeeAlbum($album) !== true)
			return false;

		if ($album['id_club'] > 0)
		{
			require_once(__DIR__ . '/SkullGallery-Integrations.php');
			return SkullGalleryIntegrations::clubCanUpload($album['id_club']);
		}

		if (self::isStaff())
			return true;

		// Member albums: only the owner.
		if ($album['id_owner'] > 0)
			return self::isAlbumOwner($album);

		return $album['upload_mode'] === self::UP_ANYONE;
	}

	/**
	 * Albums the current member can upload to, for pickers.
	 */
	public static function uploadTargets()
	{
		$out = array();
		foreach (self::albums() as $a)
			if (self::canUpload($a))
				$out[$a['id_album']] = $a;
		return $out;
	}

	public static function canEditMedia(array $media)
	{
		$album = self::album($media['id_album']);
		if (empty($album))
			return self::isStaff();
		if (self::canManageAlbum($album))
			return true;

		return self::me() > 0 && (int) $media['id_member'] === self::me() && allowedTo('mg_manage_own');
	}

	/**
	 * Load one media item with access checks.
	 *
	 * @return array|null
	 */
	public static function loadMedia($id, $check = true)
	{
		$rows = self::fetchMediaRows(array((int) $id));
		$row = isset($rows[(int) $id]) ? $rows[(int) $id] : null;

		if (empty($row))
			return null;

		return $check ? self::checkMedia($row) : $row;
	}

	/**
	 * Media rows by id, with numeric columns as integers. Always read fresh.
	 */
	protected static function fetchMediaRows(array $ids)
	{
		global $smcFunc;

		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
		if (empty($ids))
			return array();

		$out = array();
		$request = $smcFunc['db_query']('', '
			SELECT m.*, COALESCE(mem.real_name, m.poster_name) AS real_name
			FROM {db_prefix}mg_media AS m
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
			WHERE m.id_media IN ({array_int:ids})',
			array('ids' => $ids)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			foreach (array('id_media', 'id_album', 'id_member', 'filesize', 'width', 'height', 'duration', 'has_poster', 'animated', 'taken', 'views', 'num_comments', 'num_favorites', 'num_likes', 'rating_sum', 'rating_count', 'rating_avg', 'approved', 'nsfw', 'allow_download', 'id_topic', 'featured', 'created', 'updated') as $k)
				$row[$k] = (int) $row[$k];
			$out[$row['id_media']] = $row;
		}
		$smcFunc['db_free_result']($request);

		return $out;
	}

	/**
	 * Load several items in one query for read-only display ([media] embeds, alert lists).
	 */
	public static function preloadMedia(array $ids)
	{
		$need = array();
		foreach (array_map('intval', $ids) as $id)
			if ($id > 0 && !array_key_exists($id, self::$preloaded))
				$need[] = $id;
		if (empty($need))
			return;

		$rows = self::fetchMediaRows($need);
		foreach ($need as $id)
			self::$preloaded[$id] = isset($rows[$id]) ? $rows[$id] : null;
	}

	/**
	 * Read-only lookup that uses preloaded rows, with the same access checks as loadMedia().
	 */
	public static function displayMedia($id)
	{
		$id = (int) $id;
		if (!array_key_exists($id, self::$preloaded))
			return self::loadMedia($id);

		return self::$preloaded[$id] === null ? null : self::checkMedia(self::$preloaded[$id]);
	}

	/**
	 * The access checks of loadMedia() for a row already fetched.
	 */
	protected static function checkMedia(array $row)
	{
		if (!self::enabled() || !allowedTo('mg_view'))
			return null;

		$album = self::album($row['id_album']);
		if (empty($album) || self::canSeeAlbum($album) !== true)
			return null;

		// Unapproved media: the uploader and album managers only.
		if (!$row['approved'] && !(self::me() > 0 && $row['id_member'] === self::me()) && !self::canEditMedia($row))
			return null;

		return $row;
	}

	/* ------------------------------------------------------------------
	 * Quotas and limits
	 * ---------------------------------------------------------------- */

	/**
	 * Storage quota in bytes for the current member (0 = unlimited).
	 */
	public static function quota()
	{
		global $user_info;

		if (self::isStaff() || allowedTo('admin_forum'))
			return 0;

		$map = json_decode((string) self::setting('mg_quota_groups', ''), true);
		if (!is_array($map) || empty($map))
			return 0;

		$best = -1;
		foreach ($user_info['groups'] as $g)
			if (isset($map[(int) $g]))
			{
				$mb = (int) $map[(int) $g];
				if ($mb === 0)
					return 0;
				$best = max($best, $mb);
			}

		return $best < 0 ? 0 : $best * 1048576;
	}

	public static function usage($id_member)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT COALESCE(SUM(filesize), 0)
			FROM {db_prefix}mg_media
			WHERE id_member = {int:m}',
			array('m' => (int) $id_member)
		);
		list ($bytes) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		return (int) $bytes;
	}

	public static function uploadsToday($id_member)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*)
			FROM {db_prefix}mg_media
			WHERE id_member = {int:m}
				AND created > {int:since}',
			array('m' => (int) $id_member, 'since' => time() - 86400)
		);
		list ($n) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		return (int) $n;
	}

	/**
	 * Daily upload cap for the current member: null = no cap, 0 = can't
	 * upload. The forum-wide setting, tightened by Trust Levels when that mod
	 * is installed.
	 */
	public static function dailyLimit()
	{
		if (self::isStaff())
			return null;

		$limit = (int) self::setting('mg_daily_limit', 0);
		$limit = $limit > 0 ? $limit : null;

		require_once(__DIR__ . '/SkullGallery-Integrations.php');
		$tl = SkullGalleryIntegrations::trustDailyLimit();
		if ($tl !== null)
			$limit = $limit === null ? $tl : min($limit, $tl);

		return $limit;
	}

	public static function formatBytes($bytes)
	{
		$bytes = (float) $bytes;
		foreach (array('B', 'KB', 'MB', 'GB', 'TB') as $unit)
		{
			if ($bytes < 1024 || $unit === 'TB')
				return ($unit === 'B' ? (int) $bytes : round($bytes, 1)) . ' ' . $unit;
			$bytes /= 1024;
		}
		return '';
	}

	/* ------------------------------------------------------------------
	 * Media rows for grids
	 * ---------------------------------------------------------------- */

	public static function seenBefore()
	{
		global $smcFunc;
		static $seen = null;

		if ($seen !== null)
			return $seen;

		$me = self::me();
		if ($me <= 0 || !self::setting('mg_track_unviewed', 1))
			return $seen = PHP_INT_MAX;

		$request = $smcFunc['db_query']('', 'SELECT seen_before FROM {db_prefix}mg_members WHERE id_member = {int:m}', array('m' => $me));
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		if (empty($row))
		{
			// First visit: only the last week counts as new.
			$seen = time() - 7 * 86400;
			$smcFunc['db_insert']('ignore', '{db_prefix}mg_members',
				array('id_member' => 'int', 'seen_before' => 'int', 'last_visit' => 'int'),
				array($me, $seen, time()), array('id_member'));
			return $seen;
		}

		return $seen = (int) $row[0];
	}

	/**
	 * Standard SELECT columns and joins for grids. Pass $params by reference;
	 * adds the "me" and "seen" parameters used here.
	 */
	public static function gridSelect(array &$params)
	{
		$params['mg_me'] = self::me();
		$params['mg_seen'] = self::seenBefore();

		$track = self::me() > 0 && self::setting('mg_track_unviewed', 1);

		return array(
			'select' => 'm.id_media, m.id_album, m.id_member, m.type, m.title, m.alt_text, m.width, m.height, m.views, m.num_comments,
				m.num_favorites, m.num_likes, m.rating_avg, m.rating_count, m.approved, m.nsfw, m.created, m.updated, m.duration,
				m.has_poster, m.embed_provider, m.featured, COALESCE(mem.real_name, m.poster_name) AS real_name'
				. ($track ? ', CASE WHEN s.id_media IS NULL AND m.created > {int:mg_seen} THEN 1 ELSE 0 END AS is_new' : ', 0 AS is_new'),
			'join' => '
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)'
				. ($track ? '
				LEFT JOIN {db_prefix}mg_seen AS s ON (s.id_media = m.id_media AND s.id_member = {int:mg_me})' : ''),
		);
	}

	public static function prepareMedia(array $row)
	{
		global $scripturl, $txt;

		$id = (int) $row['id_media'];
		$w = max(1, (int) $row['width']);
		$h = max(1, (int) $row['height']);
		if ($row['type'] !== 'image' && empty($row['has_poster']))
		{
			$w = $row['type'] === 'audio' ? 1 : 16;
			$h = $row['type'] === 'audio' ? 1 : 9;
		}
		$album = self::album($row['id_album']);
		$title = $row['title'] !== '' ? $row['title'] : $txt['mg_untitled'];
		$stamp = (int) $row['updated'];

		return array(
			'id' => $id,
			'title' => $title,
			'alt' => $row['alt_text'] !== '' ? $row['alt_text'] : $title,
			'type' => $row['type'],
			'href' => self::url('sa=view;id=' . $id),
			'thumb' => self::fileUrl($id, 't', $stamp),
			'medium' => $row['type'] === 'image' ? self::fileUrl($id, 'm', $stamp) : (!empty($row['has_poster']) ? self::fileUrl($id, 'p', $stamp) : ''),
			'src' => in_array($row['type'], array('video', 'audio'), true) ? self::fileUrl($id, 'o', $stamp) : '',
			'provider' => isset($row['embed_provider']) ? $row['embed_provider'] : '',
			'has_thumb' => $row['type'] === 'image' || !empty($row['has_poster']),
			'width' => $w,
			'height' => $h,
			'ratio' => round($w / $h, 4),
			'views' => (int) $row['views'],
			'comments' => (int) $row['num_comments'],
			'favorites' => (int) $row['num_favorites'],
			'likes' => isset($row['num_likes']) ? (int) $row['num_likes'] : 0,
			'rating' => round(((int) $row['rating_avg']) / 100, 1),
			'votes' => (int) $row['rating_count'],
			'approved' => !empty($row['approved']),
			'nsfw' => !empty($row['nsfw']),
			'is_new' => !empty($row['is_new']),
			'featured' => !empty($row['featured']),
			'duration' => !empty($row['duration']) ? sprintf('%d:%02d', floor($row['duration'] / 60), $row['duration'] % 60) : '',
			'time' => timeformat($row['created']),
			'timestamp' => (int) $row['created'],
			'poster' => array(
				'id' => (int) $row['id_member'],
				'name' => $row['real_name'],
				'link' => $row['id_member'] > 0 ? '<a href="' . $scripturl . '?action=profile;u=' . (int) $row['id_member'] . '">' . $row['real_name'] . '</a>' : $row['real_name'],
			),
			'album' => $album ? array('id' => $album['id_album'], 'title' => $album['title'], 'href' => self::url('sa=album;id=' . $album['id_album'])) : null,
		);
	}

	/**
	 * Fetch prepared grid items.
	 *
	 * @param string $where Extra SQL conditions (already AND-joined).
	 */
	public static function fetchGrid($where, array $params, $order = 'm.created DESC, m.id_media DESC', $limit = 30, $start = 0, $includeUnapproved = false)
	{
		global $smcFunc;

		$albums = isset($params['albums']) ? $params['albums'] : self::visibleAlbumIds();
		if (empty($albums))
			return array();
		$params['albums'] = $albums;
		$params['start'] = (int) $start;
		$params['limit'] = (int) $limit;

		$g = self::gridSelect($params);
		$request = $smcFunc['db_query']('', '
			SELECT ' . $g['select'] . '
			FROM {db_prefix}mg_media AS m' . $g['join'] . '
			WHERE m.id_album IN ({array_int:albums})' . ($includeUnapproved ? '' : '
				AND m.approved = {int:mg_yes}') . ($where !== '' ? '
				AND ' . $where : '') . '
			ORDER BY ' . $order . '
			LIMIT {int:start}, {int:limit}',
			$params + array('mg_yes' => 1)
		);
		$items = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$items[] = self::prepareMedia($row);
		$smcFunc['db_free_result']($request);

		return $items;
	}

	public static function countGrid($where, array $params, $includeUnapproved = false)
	{
		global $smcFunc;

		$albums = isset($params['albums']) ? $params['albums'] : self::visibleAlbumIds();
		if (empty($albums))
			return 0;
		$params['albums'] = $albums;

		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*)
			FROM {db_prefix}mg_media AS m
			WHERE m.id_album IN ({array_int:albums})' . ($includeUnapproved ? '' : '
				AND m.approved = {int:mg_yes}') . ($where !== '' ? '
				AND ' . $where : ''),
			$params + array('mg_yes' => 1)
		);
		list ($n) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		return (int) $n;
	}

	public static function sortOrder($key)
	{
		$orders = array(
			'new' => 'm.created DESC, m.id_media DESC',
			'old' => 'm.created ASC, m.id_media ASC',
			'title' => 'm.title ASC, m.id_media ASC',
			'views' => 'm.views DESC, m.id_media DESC',
			'rating' => 'm.rating_avg DESC, m.rating_count DESC, m.id_media DESC',
			'comments' => 'm.num_comments DESC, m.id_media DESC',
			'favorites' => 'm.num_favorites DESC, m.id_media DESC',
			'taken' => 'm.taken DESC, m.id_media DESC',
		);
		return isset($orders[$key]) ? $orders[$key] : $orders['new'];
	}

	/**
	 * Update an album's counters, cover and last upload.
	 */
	public static function recountAlbum($id)
	{
		global $smcFunc;

		$id = (int) $id;
		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*), COALESCE(MAX(id_media), 0), COALESCE(MAX(created), 0)
			FROM {db_prefix}mg_media
			WHERE id_album = {int:id}
				AND approved = {int:yes}',
			array('id' => $id, 'yes' => 1)
		);
		list ($n, $last, $time) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}mg_albums
			SET num_media = {int:n}, last_media = {int:last}, last_time = {int:time}
			WHERE id_album = {int:id}',
			array('n' => (int) $n, 'last' => (int) $last, 'time' => (int) $time, 'id' => $id)
		);

		// Drop a cover that no longer exists or moved away.
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}mg_albums
			SET cover = 0
			WHERE id_album = {int:id}
				AND cover > 0
				AND cover NOT IN (SELECT id_media FROM {db_prefix}mg_media WHERE id_album = {int:id})',
			array('id' => $id)
		);

		self::flushAlbums();
	}

	/**
	 * Cover media id for an album: chosen cover, else latest upload, else a
	 * child album's cover.
	 */
	public static function coverFor(array $album, $depth = 0)
	{
		if ($album['cover'] > 0)
			return $album['cover'];
		if ($album['last_media'] > 0)
			return $album['last_media'];
		if ($depth < 3)
			foreach (self::children($album['id_album']) as $c)
				if (self::canSeeAlbum($c) === true && ($id = self::coverFor($c, $depth + 1)))
					return $id;
		return 0;
	}

	public static function prepareAlbum(array $a)
	{
		global $txt, $scripturl;

		$see = self::canSeeAlbum($a);
		$cover = $see === true ? self::coverFor($a) : 0;
		$sub = 0;
		foreach (self::children($a['id_album']) as $c)
			if (self::canSeeAlbum($c) !== false)
				$sub++;

		$owner = '';
		if ($a['id_owner'] > 0 && $a['id_club'] === 0)
			$owner = $a['id_owner'];

		return array(
			'id' => $a['id_album'],
			'title' => $a['title'],
			'href' => self::url('sa=album;id=' . $a['id_album']),
			'cover' => $cover ? self::fileUrl($cover, 't') : '',
			'num_media' => $a['num_media'],
			'num_sub' => $sub,
			'locked' => $see === 'password',
			'privacy' => $a['privacy'],
			'club' => $a['id_club'],
			'owner' => $owner,
			'updated' => $a['last_time'] ? timeformat($a['last_time']) : '',
		);
	}

	/* ------------------------------------------------------------------
	 * Tags
	 * ---------------------------------------------------------------- */

	public static function parseTags($string)
	{
		global $smcFunc;

		$tags = array();
		foreach (preg_split('~[,#\n]+~u', (string) $string) as $t)
		{
			$t = trim(preg_replace('~\s+~u', ' ', strip_tags($t)));
			$t = $smcFunc['strtolower']($t);
			$t = preg_replace('~[<>"\'&;\\\\]~u', '', $t);
			if ($t === '' || $smcFunc['strlen']($t) > 40)
				continue;
			$tags[$t] = $t;
			if (count($tags) >= 20)
				break;
		}
		return array_values($tags);
	}

	public static function setTags($id_media, array $tags)
	{
		global $smcFunc;

		$id_media = (int) $id_media;

		$old = array();
		$request = $smcFunc['db_query']('', 'SELECT id_tag FROM {db_prefix}mg_media_tags WHERE id_media = {int:id}', array('id' => $id_media));
		while ($row = $smcFunc['db_fetch_row']($request))
			$old[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_media_tags WHERE id_media = {int:id}', array('id' => $id_media));

		$ids = array();
		if (!empty($tags))
		{
			$smcFunc['db_insert']('ignore', '{db_prefix}mg_tags', array('tag' => 'string-50'), array_map(function ($t) { return array($t); }, $tags), array('id_tag'));

			$request = $smcFunc['db_query']('', 'SELECT id_tag FROM {db_prefix}mg_tags WHERE tag IN ({array_string:tags})', array('tags' => $tags));
			while ($row = $smcFunc['db_fetch_row']($request))
				$ids[] = (int) $row[0];
			$smcFunc['db_free_result']($request);

			if (!empty($ids))
				$smcFunc['db_insert']('ignore', '{db_prefix}mg_media_tags', array('id_media' => 'int', 'id_tag' => 'int'),
					array_map(function ($t) use ($id_media) { return array($id_media, $t); }, $ids), array('id_media', 'id_tag'));
		}

		self::recountTags(array_unique(array_merge($old, $ids)));
	}

	public static function recountTags(array $ids)
	{
		global $smcFunc;

		if (empty($ids))
			return;

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}mg_tags
			SET num = (SELECT COUNT(*) FROM {db_prefix}mg_media_tags AS mt WHERE mt.id_tag = {db_prefix}mg_tags.id_tag)
			WHERE id_tag IN ({array_int:ids})',
			array('ids' => array_map('intval', $ids))
		);
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_tags WHERE num = {int:zero} AND id_tag IN ({array_int:ids})', array('zero' => 0, 'ids' => array_map('intval', $ids)));
	}

	public static function mediaTags($id_media)
	{
		global $smcFunc;

		$tags = array();
		$request = $smcFunc['db_query']('', '
			SELECT t.tag
			FROM {db_prefix}mg_media_tags AS mt
				INNER JOIN {db_prefix}mg_tags AS t ON (t.id_tag = mt.id_tag)
			WHERE mt.id_media = {int:id}
			ORDER BY t.tag',
			array('id' => (int) $id_media)
		);
		while ($row = $smcFunc['db_fetch_row']($request))
			$tags[] = $row[0];
		$smcFunc['db_free_result']($request);

		return $tags;
	}

	/* ------------------------------------------------------------------
	 * Alerts
	 * ---------------------------------------------------------------- */

	/**
	 * Send an alert about a media item to members who want it.
	 *
	 * @param int[]  $members
	 * @param string $action  comment, upload, tag, mention, approved, report, pending
	 * @param string $pref    alert preference to check (defaults to the action)
	 */
	public static function alert(array $members, $action, array $media, array $extra = array(), $pref = null)
	{
		global $smcFunc, $sourcedir, $user_info;

		$members = array_values(array_unique(array_filter(array_map('intval', $members))));
		$members = array_diff($members, array(self::me()));
		if (empty($members))
			return;

		require_once($sourcedir . '/Subs-Notify.php');
		$pref = 'mg_' . ($pref === null ? $action : $pref);
		$prefs = getNotifyPrefs($members, $pref, true);

		$title = $media['title'] !== '' ? $media['title'] : '#' . $media['id_media'];
		$extra += array(
			'content_subject' => $title,
			'content_link' => self::url('sa=view;id=' . $media['id_media']),
			'media_link' => '<a href="' . self::url('sa=view;id=' . $media['id_media']) . '">' . $title . '</a>',
		);

		$rows = array();
		$alerted = array();
		foreach ($members as $m)
		{
			$value = isset($prefs[$m][$pref]) ? (int) $prefs[$m][$pref] : 0;
			if (!($value & 0x01))
				continue;

			$rows[] = array(time(), $m, self::me(), self::me() > 0 ? $user_info['name'] : '', 'mg_media', (int) $media['id_media'], $action, 0, $smcFunc['json_encode']($extra));
			$alerted[] = $m;
		}

		if (empty($rows))
			return;

		$smcFunc['db_insert']('insert',
			'{db_prefix}user_alerts',
			array('alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string', 'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string'),
			$rows,
			array('id_alert')
		);

		updateMemberData($alerted, array('alerts' => '+'));
	}

	/* ------------------------------------------------------------------
	 * Hooks
	 * ---------------------------------------------------------------- */

	public static function hookActions(&$actionArray)
	{
		$actionArray['media'] = array('SkullGallery.php', 'SkullGallery::main');
	}

	public static function hookMenuButtons(&$buttons)
	{
		global $txt;

		if (!self::enabled())
			return;

		loadLanguage('SkullGallery');

		$button = array(
			'media' => array(
				'title' => $txt['mg_menu'],
				'href' => self::url(),
				'icon' => 'attachment',
				'show' => allowedTo('mg_view'),
				'sub_buttons' => array(
					'media_upload' => array(
						'title' => $txt['mg_upload'],
						'href' => self::url('sa=upload'),
						'show' => allowedTo('mg_upload'),
					),
					'media_mine' => array(
						'title' => $txt['mg_my_media'],
						'href' => self::url('sa=member'),
						'show' => !$GLOBALS['user_info']['is_guest'],
					),
					'media_search' => array(
						'title' => $txt['mg_search'],
						'href' => self::url('sa=search'),
						'show' => true,
					),
				),
			),
		);

		$pos = array_search('mlist', array_keys($buttons), true);
		if ($pos === false)
			$pos = array_search('search', array_keys($buttons), true);
		if ($pos === false)
			$buttons += $button;
		else
			$buttons = array_slice($buttons, 0, $pos, true) + $button + array_slice($buttons, $pos, null, true);
	}

	public static function hookPermissions(&$permissionGroups, &$permissionList, &$leftPermissionGroups, &$hiddenPermissions, &$relabelPermissions)
	{
		loadLanguage('SkullGallery');

		$permissionGroups['membergroup'][] = 'skullgallery';
		$leftPermissionGroups[] = 'skullgallery';

		foreach (array('mg_view', 'mg_upload', 'mg_create_album', 'mg_comment', 'mg_rate', 'mg_manage_own', 'mg_autoapprove', 'mg_download', 'mg_tag_members', 'mg_moderate') as $p)
			$permissionList['membergroup'][$p] = array(false, 'skullgallery');
	}

	public static function hookIllegalGuestPermissions()
	{
		global $context;

		$context['non_guest_permissions'] = array_merge(
			isset($context['non_guest_permissions']) ? $context['non_guest_permissions'] : array(),
			array('mg_upload', 'mg_create_album', 'mg_comment', 'mg_rate', 'mg_manage_own', 'mg_autoapprove', 'mg_tag_members', 'mg_moderate')
		);
	}

	/** integrate_post_ban_permissions: a ban from posting, or a mute, covers this mod too. */
	public static function hookPostBanPermissions(&$denied_permissions)
	{
		$denied_permissions = array_merge($denied_permissions, array('mg_upload', 'mg_create_album', 'mg_comment', 'mg_manage_own', 'mg_tag_members', 'mg_moderate'));
	}

	public static function hookAdminAreas(&$admin_areas)
	{
		global $txt;

		loadLanguage('SkullGallery');

		$admin_areas['config']['areas']['skullgallery'] = array(
			'label' => $txt['mg_admin_title'],
			'file' => 'SkullGallery-Admin.php',
			'function' => 'SkullGalleryAdmin::main',
			'icon' => 'attachment',
			'permission' => array('admin_forum'),
			'subsections' => array(
				'settings' => array($txt['mg_tab_settings']),
				'processing' => array($txt['mg_tab_processing']),
				'watermark' => array($txt['mg_tab_watermark']),
				'limits' => array($txt['mg_tab_limits']),
				'queue' => array($txt['mg_tab_queue']),
				'reports' => array($txt['mg_tab_reports']),
				'integrations' => array($txt['mg_tab_integrations']),
				'maintenance' => array($txt['mg_tab_maintenance']),
				'import' => array($txt['mg_tab_import']),
			),
		);
	}

	public static function hookProfileAreas(&$profile_areas)
	{
		global $txt;

		if (!self::enabled())
			return;

		loadLanguage('SkullGallery');

		$profile_areas['info']['areas']['media'] = array(
			'label' => $txt['mg_profile_label'],
			'file' => 'SkullGallery-Browse.php',
			'function' => 'SkullGalleryBrowse::profileArea',
			'icon' => 'attachment',
			'permission' => array(
				'own' => array('mg_view'),
				'any' => array('mg_view'),
			),
		);
	}

	public static function hookCredits()
	{
		global $context, $txt;

		loadLanguage('SkullGallery');
		$context['credits_modifications'][] = sprintf($txt['mg_credits'], self::VERSION);
	}

	public static function hookWhosOnline($actions)
	{
		global $txt;

		if (empty($actions['action']) || $actions['action'] !== 'media')
			return '';

		loadLanguage('SkullGallery');

		if (isset($actions['sa']) && $actions['sa'] === 'view' && isset($actions['id']))
		{
			$media = self::loadMedia((int) $actions['id']);
			if ($media)
				return sprintf($txt['mg_who_viewing'], self::url('sa=view;id=' . $media['id_media']), self::esc($media['title'] !== '' ? $media['title'] : $txt['mg_untitled']));
		}

		return sprintf($txt['mg_who_gallery'], self::url());
	}

	/**
	 * Don't log file requests (thumbnails, video) as page views or online activity.
	 */
	public static function hookPreLogStats(&$no_stat_actions)
	{
		if (isset($_REQUEST['action'], $_REQUEST['sa']) && $_REQUEST['action'] === 'media' && in_array($_REQUEST['sa'], array('file', 'likeinfo', 'slideshow', 'api', 'rss'), true))
			$no_stat_actions['media'] = true;
	}

	public static function hookAlertTypes(&$alert_types, &$group_options)
	{
		loadLanguage('SkullGallery');

		$alert_types['skullgallery'] = array(
			'mg_comment' => array('alert' => 'yes', 'email' => 'never'),
			'mg_upload' => array('alert' => 'yes', 'email' => 'never'),
			'mg_tag' => array('alert' => 'yes', 'email' => 'never'),
			'mg_mention' => array('alert' => 'yes', 'email' => 'never'),
			'mg_approved' => array('alert' => 'yes', 'email' => 'never'),
		);

		if (self::isStaff())
			$alert_types['skullgallery']['mg_report'] = array('alert' => 'yes', 'email' => 'never');
	}

	/**
	 * Refresh the link in gallery alerts and make sure our strings are loaded.
	 */
	public static function hookFetchAlerts(&$alerts, &$formats)
	{
		global $txt;

		$any = false;
		foreach ($alerts as $id => $alert)
			if (isset($alert['content_type']) && in_array($alert['content_type'], array('mg_media', self::LIKE_TYPE), true))
			{
				$any = true;
				break;
			}

		if (!$any)
			return;

		loadLanguage('SkullGallery');

		$ids = array();
		foreach ($alerts as $alert)
			if (isset($alert['content_type']) && in_array($alert['content_type'], array('mg_media', self::LIKE_TYPE), true))
				$ids[] = (int) $alert['content_id'];
		self::preloadMedia($ids);

		foreach ($alerts as $id => $alert)
		{
			if (!isset($alert['content_type']) || !in_array($alert['content_type'], array('mg_media', self::LIKE_TYPE), true))
				continue;

			$media = self::displayMedia((int) $alert['content_id']);
			$title = $media ? ($media['title'] !== '' ? self::esc($media['title']) : $txt['mg_untitled']) : $txt['mg_media_removed'];
			$link = $media ? '<a href="' . self::url('sa=view;id=' . $media['id_media']) . '">' . $title . '</a>' : $title;

			if (!isset($alerts[$id]['extra']) || !is_array($alerts[$id]['extra']))
				$alerts[$id]['extra'] = array();

			$alerts[$id]['extra']['media_link'] = $link;
			$alerts[$id]['extra']['content_link'] = $media ? self::url('sa=view;id=' . $media['id_media']) : self::url();
			$alerts[$id]['extra']['content_subject'] = $title;
		}
	}

	/**
	 * SMF's core likes system for media items.
	 */
	public static function hookValidLikes($type, $content, $sa = '', $js = false, $extra = null)
	{
		if ($type !== self::LIKE_TYPE)
			return false;

		$media = self::loadMedia((int) $content);
		if (empty($media) || !$media['approved'])
			return false;

		return array(
			'type' => self::LIKE_TYPE,
			'can_see' => true,
			'can_like' => $media['id_member'] === self::me() ? 'cannot_like_content' : (allowedTo('likes_like') ? true : 'cannot_like_content'),
			'flush_cache' => '',
			'redirect' => 'action=media;sa=view;id=' . $media['id_media'],
			'callback' => 'SkullGallery::likeCallback',
		);
	}

	public static function likeCallback($likes = null)
	{
		$id = 0;
		if (is_object($likes) && method_exists($likes, 'get'))
			$id = (int) $likes->get('content');
		if ($id <= 0 && isset($_REQUEST['like']))
			$id = (int) $_REQUEST['like'];
		if ($id > 0)
			self::recountLikes($id);
	}

	public static function recountLikes($id)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*)
			FROM {db_prefix}user_likes
			WHERE content_type = {string:type}
				AND content_id = {int:id}',
			array('type' => self::LIKE_TYPE, 'id' => (int) $id)
		);
		list ($n) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET num_likes = {int:n} WHERE id_media = {int:id}', array('n' => (int) $n, 'id' => (int) $id));

		return (int) $n;
	}

	public static function hookFindLikeAuthor($type, $id)
	{
		if ($type !== self::LIKE_TYPE)
			return false;

		$media = self::loadMedia((int) $id, false);
		return $media ? $media['id_member'] : false;
	}

	public static function hookDeleteMembers($users)
	{
		global $smcFunc;

		$users = array_map('intval', (array) $users);
		if (empty($users))
			return;

		// Media and comments stay, credited to the poster's name.
		$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET id_member = {int:guest} WHERE id_member IN ({array_int:users})', array('guest' => 0, 'users' => $users));
		$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_comments SET id_member = {int:guest} WHERE id_member IN ({array_int:users})', array('guest' => 0, 'users' => $users));
		// Their member albums become site albums run by staff.
		$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_albums SET id_owner = {int:guest}, upload_mode = {int:staff} WHERE id_owner IN ({array_int:users})', array('guest' => 0, 'staff' => self::UP_STAFF, 'users' => $users));

		foreach (array('mg_favorites', 'mg_seen', 'mg_members', 'mg_follows', 'mg_ratings') as $t)
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $t . ' WHERE id_member IN ({array_int:users})', array('users' => $users));
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_notes WHERE id_member IN ({array_int:users})', array('users' => $users));
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_follows WHERE type = {int:member} AND id_target IN ({array_int:users})', array('member' => self::FOLLOW_MEMBER, 'users' => $users));

		$request = $smcFunc['db_query']('', 'SELECT id_collection FROM {db_prefix}mg_collections WHERE id_member IN ({array_int:users})', array('users' => $users));
		$cols = array();
		while ($row = $smcFunc['db_fetch_row']($request))
			$cols[] = (int) $row[0];
		$smcFunc['db_free_result']($request);
		if (!empty($cols))
		{
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_collection_items WHERE id_collection IN ({array_int:c})', array('c' => $cols));
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_collections WHERE id_collection IN ({array_int:c})', array('c' => $cols));
		}

		// Ratings changed: recompute averages lazily via maintenance; flush albums.
		self::flushAlbums();
	}

	// Gallery embeds depend on the current viewer's permissions and unlocked albums.
	public static function hookPreParseBbc(&$message, &$smileys, &$cacheId, &$parseTags)
	{
		if (stripos($message, '[media') !== false)
		{
			// Every [media] embed in this message in one query, instead of one query per embed.
			if (preg_match_all('~\[media(?:=[a-z]+)?\]\s*(\d+)\s*\[/media\]~i', $message, $m))
				self::preloadMedia($m[1]);
		}

		if ($cacheId !== '' && (stripos($message, '[media') !== false || stripos($message, '[album') !== false))
			$cacheId = '';
	}

	/**
	 * [media]123[/media], [media=medium]123[/media] and [album]5[/album].
	 */
	public static function hookBbcCodes(&$codes, &$no_autolink_tags)
	{
		$codes[] = array(
			'tag' => 'media',
			'type' => 'unparsed_content',
			'content' => '$1',
			'validate' => function (&$tag, &$data, $disabled) {
				$data = SkullGallery::bbcMedia($data, 'small');
			},
			'disabled_content' => '$1',
		);
		$codes[] = array(
			'tag' => 'media',
			'type' => 'unparsed_equals_content',
			'content' => '$1',
			'validate' => function (&$tag, &$data, $disabled) {
				$data[0] = SkullGallery::bbcMedia($data[0], $data[1]);
			},
			'disabled_content' => '$1',
		);
		$codes[] = array(
			'tag' => 'album',
			'type' => 'unparsed_content',
			'content' => '$1',
			'validate' => function (&$tag, &$data, $disabled) {
				$data = SkullGallery::bbcAlbum($data);
			},
			'block_level' => true,
			'disabled_content' => '$1',
		);
		$no_autolink_tags[] = 'media';
		$no_autolink_tags[] = 'album';
	}

	public static function bbcMedia($id, $size = 'small')
	{
		global $txt;

		loadLanguage('SkullGallery');
		$id = (int) trim(strip_tags((string) $id));
		$media = $id > 0 && self::enabled() && allowedTo('mg_view') ? self::displayMedia($id) : null;
		if (empty($media) || !$media['approved'])
			return '<span class="mg_bbc_missing">' . $txt['mg_bbc_unavailable'] . '</span>';

		$size = in_array($size, array('small', 'medium', 'large'), true) ? $size : 'small';
		$item = self::prepareMedia($media);
		$src = $size === 'small' || !$item['has_thumb'] ? $item['thumb'] : ($item['medium'] !== '' ? $item['medium'] : $item['thumb']);
		$title = self::esc($item['title']);

		if ($media['type'] === 'video' && $size !== 'small')
			return '<span class="mg_bbc mg_bbc_' . $size . '"><video controls preload="metadata" src="' . $item['src'] . '"' . ($item['has_thumb'] ? ' poster="' . self::fileUrl($id, 'p') . '"' : '') . '></video><a class="mg_bbc_caption" href="' . $item['href'] . '">' . $title . '</a></span>';
		if ($media['type'] === 'audio')
			return '<span class="mg_bbc mg_bbc_audio"><audio controls preload="none" src="' . $item['src'] . '"></audio><a class="mg_bbc_caption" href="' . $item['href'] . '">' . $title . '</a></span>';

		return '<a class="mg_bbc mg_bbc_' . $size . ($item['nsfw'] ? ' mg_nsfw' : '') . '" href="' . $item['href'] . '" title="' . $title . '"><img src="' . $src . '" alt="' . self::esc($item['alt']) . '" loading="lazy"' . ($item['width'] > 1 ? ' width="' . $item['width'] . '" height="' . $item['height'] . '"' : '') . '>' . ($media['type'] !== 'image' ? '<span class="mg_play"></span>' : '') . '<span class="mg_bbc_caption">' . $title . '</span></a>';
	}

	public static function bbcAlbum($id)
	{
		global $txt;

		loadLanguage('SkullGallery');
		$id = (int) trim(strip_tags((string) $id));
		$album = $id > 0 && self::enabled() && allowedTo('mg_view') ? self::album($id) : null;
		if (empty($album) || self::canSeeAlbum($album) !== true)
			return '<span class="mg_bbc_missing">' . $txt['mg_bbc_unavailable'] . '</span>';

		$items = self::fetchGrid('m.id_album = {int:album}', array('album' => $id), self::sortOrder('new'), 6);
		$html = '<span class="mg_bbc_album"><a class="mg_bbc_album_title" href="' . self::url('sa=album;id=' . $id) . '">' . self::esc($album['title']) . ' <small>(' . comma_format($album['num_media']) . ')</small></a><span class="mg_bbc_strip">';
		foreach ($items as $i)
			$html .= '<a href="' . $i['href'] . '"' . ($i['nsfw'] ? ' class="mg_nsfw"' : '') . '><img src="' . $i['thumb'] . '" alt="' . self::esc($i['alt']) . '" loading="lazy"></a>';
		return $html . '</span></span>';
	}

	public static function hookBbcButtons(&$bbc_tags, &$editor_tag_map = array())
	{
		global $txt;

		if (!self::enabled() || !allowedTo('mg_view'))
			return;

		loadLanguage('SkullGallery');

		$row = count($bbc_tags) - 1;
		if ($row < 0)
			$row = 0;
		$bbc_tags[$row][] = array();
		$bbc_tags[$row][] = array(
			'code' => 'media',
			'description' => $txt['mg_bbc_button'],
			'before' => '[media]',
			'after' => '[/media]',
		);

		addInlineCss('.sceditor-button-media div { background: url(data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16"><rect x="1.5" y="2.5" width="13" height="11" rx="1.5" fill="none" stroke="#555"/><circle cx="5.5" cy="6" r="1.4" fill="#555"/><path d="M2 12l4-4 3 3 2-2 3 3" fill="none" stroke="#555"/></svg>') . ') no-repeat center !important; }');
	}

	/* ------------------------------------------------------------------
	 * Router
	 * ---------------------------------------------------------------- */

	public static function main()
	{
		global $context, $txt, $user_info;

		loadLanguage('SkullGallery');

		if (!self::enabled())
			fatal_lang_error('mg_err_disabled', false);

		$sa = isset($_REQUEST['sa']) ? (string) $_REQUEST['sa'] : 'home';

		// Files are streamed before any theme output.
		if ($sa === 'file')
		{
			isAllowedTo('mg_view');
			require_once(__DIR__ . '/SkullGallery-Image.php');
			SkullGalleryImage::serve();
			return;
		}

		isAllowedTo('mg_view');
		self::loadAssets();

		$context['linktree'][] = array('url' => self::url(), 'name' => $txt['mg_menu']);
		$context['mg_is_staff'] = self::isStaff();
		$context['canonical_url'] = self::url($sa !== 'home' ? 'sa=' . $sa : '');

		$browse = array(
			'home' => 'home', 'album' => 'album', 'view' => 'view', 'member' => 'member', 'search' => 'search',
			'tag' => 'tag', 'tags' => 'tags', 'stats' => 'stats', 'favorites' => 'favorites', 'collections' => 'collections',
			'collection' => 'collection', 'unviewed' => 'unviewed', 'markseen' => 'markSeen', 'rss' => 'rss', 'api' => 'api',
			'unlock' => 'unlock', 'likeinfo' => 'likeInfo', 'clubs' => 'clubs', 'slideshow' => 'slideshow',
		);
		$manage = array(
			'upload' => 'upload', 'upload2' => 'upload2', 'finishbatch' => 'finishBatch', 'embed' => 'embed',
			'edit' => 'edit', 'delete' => 'delete', 'batch' => 'batch', 'albumedit' => 'albumEdit', 'albumdelete' => 'albumDelete',
			'comment' => 'comment', 'commentedit' => 'commentEdit', 'commentdelete' => 'commentDelete', 'rate' => 'rate',
			'favorite' => 'favorite', 'note' => 'note', 'notedelete' => 'noteDelete', 'report' => 'report', 'follow' => 'follow',
			'feature' => 'feature', 'approve' => 'approve', 'collectionedit' => 'collectionEdit', 'collectionadd' => 'collectionAdd',
			'collectiondelete' => 'collectionDelete', 'ai' => 'aiSuggest', 'rotate' => 'rotate', 'setcover' => 'setCover',
		);

		if (isset($browse[$sa]))
		{
			require_once(__DIR__ . '/SkullGallery-Browse.php');
			call_user_func(array('SkullGalleryBrowse', $browse[$sa]));
		}
		elseif (isset($manage[$sa]))
		{
			require_once(__DIR__ . '/SkullGallery-Manage.php');
			call_user_func(array('SkullGalleryManage', $manage[$sa]));
		}
		else
		{
			$handled = false;
			call_integration_hook('integrate_mg_action', array($sa, &$handled));
			if (!$handled)
			{
				require_once(__DIR__ . '/SkullGallery-Browse.php');
				SkullGalleryBrowse::home();
			}
		}
	}
}
