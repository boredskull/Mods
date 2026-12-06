<?php

/**
 * Skull Gallery for SMF 2.1 - BoredSkull ecosystem integrations
 *
 * Every integration is optional, detected at runtime and switchable in
 * Admin > Configuration > Skull Gallery > Integrations. When a companion
 * mod isn't installed (or its switch is off) the gallery behaves as if it
 * weren't there. Club albums fail closed: if Clubs goes away, only admins
 * can see them.
 *
 *  - Clubs: club albums, visible and uploadable by club members, run by leaders
 *  - Activity Stream: uploads appear in timelines (integrate_activity_stream_*)
 *  - Trust Levels: daily upload caps and approval by trust level
 *  - Community Digest: a "New in the gallery" section
 *  - AI Assistant: title/description/tag suggestions and comment screening
 *  - SMF likes and mentions: media likes and @mentions in comments, so mods
 *    built on the core systems (such as reactions or expanded mentions) apply
 *
 * @package SkullGallery
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

class SkullGalleryIntegrations
{
	/**
	 * Names used to talk to companion mods. Adjust here if a build differs.
	 */
	public static $map = array(
		'clubs' => array('class' => 'Clubs', 'file' => 'Clubs.php', 'setting' => 'clubs_enabled', 'table' => 'clubs', 'members' => 'club_members'),
		'activity' => array('class' => 'ActivityStream', 'file' => 'ActivityStream.php', 'setting' => 'as_enabled'),
		'trust' => array('class' => 'TrustLevels', 'file' => 'TrustLevels.php', 'setting' => 'tl_enabled', 'table' => 'trust_members'),
		'digest' => array('class' => 'CommunityDigest', 'file' => 'CommunityDigest.php', 'setting' => 'cd_enabled'),
		'ai' => array('class' => 'AIAssistant', 'file' => 'AIAssistant.php', 'setting' => 'aiassist_enabled'),
	);

	protected static $status = array();
	protected static $trustLevel = null;

	/* ------------------------------------------------------------------
	 * Detection
	 * ---------------------------------------------------------------- */

	/**
	 * Is the companion mod installed (its source file exists and it hasn't
	 * been switched off in its own settings)?
	 */
	public static function installed($key)
	{
		global $sourcedir, $modSettings;

		if (isset(self::$status[$key]))
			return self::$status[$key];

		if (!isset(self::$map[$key]))
			return self::$status[$key] = false;

		$m = self::$map[$key];
		$found = class_exists($m['class'], false);
		if (!$found && file_exists($sourcedir . '/' . $m['file']))
		{
			require_once($sourcedir . '/' . $m['file']);
			$found = class_exists($m['class'], false);
		}

		// A companion mod with its own on/off switch must be on.
		if ($found && isset($modSettings[$m['setting']]) && empty($modSettings[$m['setting']]))
			$found = false;

		return self::$status[$key] = $found;
	}

	public static function active($key)
	{
		return SkullGallery::setting('mg_int_' . $key, 1) && self::installed($key);
	}

	public static function statusList()
	{
		$out = array();
		foreach (array_keys(self::$map) as $key)
			$out[$key] = array('installed' => self::installed($key), 'enabled' => (bool) SkullGallery::setting('mg_int_' . $key, 1));
		$out['likes'] = array('installed' => true, 'enabled' => !empty($GLOBALS['modSettings']['enable_likes']));
		$out['mentions'] = array('installed' => true, 'enabled' => !empty($GLOBALS['modSettings']['enable_mentions']));
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Clubs
	 * ---------------------------------------------------------------- */

	protected static function club($id)
	{
		if (!self::active('clubs') || !method_exists('Clubs', 'load'))
			return null;

		$club = Clubs::load((int) $id);
		return empty($club) ? null : $club;
	}

	public static function clubCanSee($id)
	{
		$club = self::club($id);
		if ($club === null)
			return allowedTo('admin_forum');

		if (isset($club['status']) && $club['status'] !== 'active')
			return method_exists('Clubs', 'isOwner') ? Clubs::isOwner($club) : allowedTo('admin_forum');

		if (method_exists('Clubs', 'canSeeContent'))
			return (bool) Clubs::canSeeContent($club);

		return allowedTo('admin_forum');
	}

	public static function clubIsLeader($id)
	{
		$club = self::club($id);
		return $club !== null && method_exists('Clubs', 'isLeader') && Clubs::isLeader($club);
	}

	public static function clubCanUpload($id)
	{
		$club = self::club($id);
		if ($club === null || !self::clubCanSee($id))
			return false;

		if (self::clubIsLeader($id))
			return true;

		if (SkullGallery::setting('mg_club_upload', 'members') !== 'members')
			return false;

		// Read-only clubs: only leaders post, so only leaders upload.
		if (isset($club['type']) && $club['type'] === 'readonly')
			return false;

		return method_exists('Clubs', 'isMember') && Clubs::isMember($club);
	}

	public static function clubName($id)
	{
		$club = self::club($id);
		return $club !== null && isset($club['name']) ? $club['name'] : '';
	}

	public static function clubUrl($id)
	{
		global $scripturl;

		return $scripturl . '?action=clubs;club=' . (int) $id;
	}

	/**
	 * Clubs the current member leads (or belongs to, when members may upload):
	 * id => name, for the album form.
	 */
	public static function clubsForMember($leadersOnly = false)
	{
		global $smcFunc;

		$me = SkullGallery::me();
		if ($me <= 0 || !self::active('clubs'))
			return array();

		$m = self::$map['clubs'];
		$roles = $leadersOnly ? array('owner', 'leader') : array('owner', 'leader', 'member');

		$out = array();
		$request = $smcFunc['db_query']('', '
			SELECT c.id_club, c.name
			FROM {db_prefix}' . $m['members'] . ' AS cm
				INNER JOIN {db_prefix}' . $m['table'] . ' AS c ON (c.id_club = cm.id_club)
			WHERE cm.id_member = {int:me}
				AND cm.role IN ({array_string:roles})
				AND c.status = {string:active}
			ORDER BY c.name',
			array('me' => $me, 'roles' => $roles, 'active' => 'active', 'db_error_skip' => true)
		);
		if ($request === false)
			return array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$out[(int) $row['id_club']] = $row['name'];
		$smcFunc['db_free_result']($request);

		return $out;
	}

	/* ------------------------------------------------------------------
	 * Trust Levels
	 * ---------------------------------------------------------------- */

	public static function trustLevel()
	{
		global $smcFunc;

		if (self::$trustLevel !== null)
			return self::$trustLevel;

		$me = SkullGallery::me();
		if ($me <= 0 || !self::active('trust'))
			return self::$trustLevel = -1;

		$request = $smcFunc['db_query']('', '
			SELECT level
			FROM {db_prefix}' . self::$map['trust']['table'] . '
			WHERE id_member = {int:me}',
			array('me' => $me, 'db_error_skip' => true)
		);
		if ($request === false)
			return self::$trustLevel = -1;
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		return self::$trustLevel = $row ? (int) $row[0] : 0;
	}

	/**
	 * "0=0,1=10,2=*" means level 0 can't upload, level 1 can upload ten a
	 * day and level 2 and above have no trust-level cap.
	 *
	 * @return int|null null = no cap from Trust Levels, otherwise uploads per day (0 = none)
	 */
	public static function trustDailyLimit()
	{
		if (SkullGallery::isStaff())
			return null;

		$level = self::trustLevel();
		if ($level < 0)
			return null;

		$map = self::parseLevelMap(SkullGallery::setting('mg_tl_daily', ''));
		if (empty($map))
			return null;

		// Use the highest configured level at or below the member's level.
		$limit = null;
		ksort($map);
		foreach ($map as $l => $n)
			if ($l <= $level)
				$limit = $n;

		return $limit === null || $limit < 0 ? null : $limit;
	}

	public static function trustNeedsApproval()
	{
		$below = (int) SkullGallery::setting('mg_tl_approve_below', 0);
		if ($below <= 0 || SkullGallery::isStaff())
			return false;

		$level = self::trustLevel();
		return $level >= 0 && $level < $below;
	}

	public static function parseLevelMap($string)
	{
		$map = array();
		foreach (preg_split('~[,\s]+~', (string) $string) as $pair)
			if (preg_match('~^(\d+)\s*[=:]\s*(\d+|\*)$~', $pair, $m))
				$map[(int) $m[1]] = $m[2] === '*' ? -1 : (int) $m[2];
		return $map;
	}

	/* ------------------------------------------------------------------
	 * Activity Stream
	 * ---------------------------------------------------------------- */

	public static function hookActivityTypes(&$types)
	{
		global $txt;

		if (!SkullGallery::enabled() || !SkullGallery::setting('mg_int_activity', 1))
			return;

		loadLanguage('SkullGallery');
		$types['media'] = $txt['mg_activity_type'];
	}

	/**
	 * Add gallery uploads to a stream. Uploads by the same member into the
	 * same album within an hour are grouped into one item.
	 */
	public static function hookActivityFetch(&$items, $config = array(), $before = 0, $limit = 30)
	{
		global $smcFunc, $txt, $scripturl;

		if (!SkullGallery::enabled() || !SkullGallery::setting('mg_int_activity', 1) || !allowedTo('mg_view'))
			return;

		$config = is_array($config) ? $config : array();
		if (isset($config['types']) && is_array($config['types']) && !in_array('media', $config['types'], true))
			return;

		$albums = SkullGallery::visibleAlbumIds();
		if (empty($albums))
			return;

		loadLanguage('SkullGallery');

		$where = array('m.id_album IN ({array_int:albums})', 'm.approved = {int:yes}');
		$params = array('albums' => $albums, 'yes' => 1, 'limit' => max(10, min(200, (int) $limit * 4)));

		// The stream's cursor may be a timestamp or "time:type:id".
		$beforeTime = 0;
		if (is_numeric($before))
			$beforeTime = (int) $before;
		elseif (is_string($before) && preg_match('~^(\d+)~', $before, $m))
			$beforeTime = (int) $m[1];
		if ($beforeTime > 0)
		{
			$where[] = 'm.created < {int:before}';
			$params['before'] = $beforeTime;
		}

		$scope = isset($config['members']) ? $config['members'] : 'all';
		$me = SkullGallery::me();
		if ($scope === 'me')
		{
			$where[] = 'm.id_member = {int:who}';
			$params['who'] = $me;
		}
		elseif ($scope === 'user' && !empty($config['user']))
		{
			$where[] = 'm.id_member = {int:who}';
			$params['who'] = (int) $config['user'];
		}
		elseif ($scope === 'followed')
		{
			$ids = self::activityFollowed($me);
			if (empty($ids))
				return;
			$where[] = 'm.id_member IN ({array_int:who})';
			$params['who'] = $ids;
		}

		if (isset($config['own']) && $config['own'] === false && $me > 0)
		{
			$where[] = 'm.id_member != {int:me}';
			$params['me'] = $me;
		}

		if (!empty($GLOBALS['user_info']['ignoreusers']))
		{
			$where[] = 'm.id_member NOT IN ({array_int:ignored})';
			$params['ignored'] = array_map('intval', $GLOBALS['user_info']['ignoreusers']);
		}

		$request = $smcFunc['db_query']('', '
			SELECT m.id_media, m.id_album, m.id_member, m.title, m.type, m.created, m.updated, m.nsfw, m.has_poster,
				COALESCE(mem.real_name, m.poster_name) AS real_name
			FROM {db_prefix}mg_media AS m
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
			WHERE ' . implode(' AND ', $where) . '
			ORDER BY m.created DESC
			LIMIT {int:limit}',
			$params
		);

		$groups = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$key = (int) $row['id_member'] . ':' . (int) $row['id_album'];
			$last = isset($groups[$key]) ? end($groups[$key]) : null;
			$gk = $key . ':' . ($last && $last['first'] - (int) $row['created'] < 3600 ? $last['first'] : (int) $row['created']);
			if (!isset($groups[$key][$gk]))
				$groups[$key][$gk] = array('first' => (int) $row['created'], 'rows' => array());
			$groups[$key][$gk]['rows'][] = $row;
		}
		$smcFunc['db_free_result']($request);

		foreach ($groups as $set)
			foreach ($set as $g)
			{
				$rows = $g['rows'];
				$top = $rows[0];
				$album = SkullGallery::album($top['id_album']);
				if (!$album)
					continue;

				$member = $top['id_member'] > 0 ? '<a href="' . $scripturl . '?action=profile;u=' . (int) $top['id_member'] . '">' . $top['real_name'] . '</a>' : $top['real_name'];
				$albumLink = '<a href="' . SkullGallery::url('sa=album;id=' . $album['id_album']) . '">' . SkullGallery::esc($album['title']) . '</a>';
				$line = count($rows) === 1
					? sprintf($txt['mg_activity_one'], $member, '<a href="' . SkullGallery::url('sa=view;id=' . (int) $top['id_media']) . '">' . SkullGallery::esc($top['title'] !== '' ? $top['title'] : $txt['mg_untitled']) . '</a>', $albumLink)
					: sprintf($txt['mg_activity_many'], $member, count($rows), $albumLink);

				$strip = '<span class="mg_as_strip">';
				foreach (array_slice($rows, 0, 4) as $r)
					$strip .= '<a href="' . SkullGallery::url('sa=view;id=' . (int) $r['id_media']) . '"' . (!empty($r['nsfw']) ? ' class="mg_nsfw"' : '') . '><img src="' . SkullGallery::fileUrl((int) $r['id_media'], 't', (int) $r['updated']) . '" alt="" loading="lazy" style="width:72px;height:72px;object-fit:cover;border-radius:6px;margin:4px 4px 0 0"></a>';
				$strip .= '</span>';

				$items[] = array(
					'type' => 'media',
					'time' => (int) $top['created'],
					'key' => 'mg' . (int) $top['id_media'],
					'id' => (int) $top['id_media'],
					'actor' => (int) $top['id_member'],
					'html' => $line . '<br>' . $strip,
					'icon' => 'attachment',
				);
			}
	}

	/**
	 * Members the viewer follows in Activity Stream, plus gallery follows.
	 */
	protected static function activityFollowed($me)
	{
		global $smcFunc;

		$ids = array();
		if ($me <= 0)
			return $ids;

		foreach (array('followingIds', 'following', 'followedMembers') as $method)
			if (class_exists('ActivityStream', false) && method_exists('ActivityStream', $method))
			{
				$r = @call_user_func(array('ActivityStream', $method), $me);
				if (is_array($r))
				{
					$ids = array_map('intval', array_values(array_filter($r, 'is_numeric')) ?: array_keys($r));
					break;
				}
			}

		$request = $smcFunc['db_query']('', '
			SELECT id_target FROM {db_prefix}mg_follows WHERE id_member = {int:me} AND type = {int:t}',
			array('me' => $me, 't' => SkullGallery::FOLLOW_MEMBER)
		);
		while ($row = $smcFunc['db_fetch_row']($request))
			$ids[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		return array_values(array_unique(array_filter($ids)));
	}

	/* ------------------------------------------------------------------
	 * Community Digest
	 * ---------------------------------------------------------------- */

	public static function hookDigestSections(&$builders, &$ctx)
	{
		if (!SkullGallery::enabled() || !SkullGallery::setting('mg_int_digest', 1))
			return;

		$builders['gallery'] = array('SkullGalleryIntegrations', 'digestSection');
	}

	/**
	 * Digests are built for other members, so only albums every member can
	 * see are included (no private, buddy, group, password or club albums).
	 */
	public static function digestSection(&$ctx)
	{
		global $smcFunc, $txt;

		loadLanguage('SkullGallery');

		$albums = SkullGallery::publicAlbumIds(true);
		if (empty($albums))
			return array();

		$since = isset($ctx['since']) ? (int) $ctx['since'] : time() - 86400;
		$until = isset($ctx['until']) ? (int) $ctx['until'] : time();

		$request = $smcFunc['db_query']('', '
			SELECT id_album, COUNT(*) AS n, MAX(id_media) AS last_media
			FROM {db_prefix}mg_media
			WHERE id_album IN ({array_int:albums})
				AND approved = {int:yes}
				AND created > {int:since}
				AND created <= {int:until}
			GROUP BY id_album
			ORDER BY n DESC
			LIMIT 5',
			array('albums' => $albums, 'yes' => 1, 'since' => $since, 'until' => $until)
		);
		$lines = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$album = SkullGallery::album($row['id_album']);
			if (!$album)
				continue;
			$lines[] = array(
				'text' => sprintf($txt['mg_digest_line'], comma_format($row['n']), $album['title']),
				'href' => SkullGallery::url('sa=album;id=' . $album['id_album']),
				'meta' => '',
				'image' => SkullGallery::fileUrl((int) $row['last_media'], 't'),
			);
		}
		$smcFunc['db_free_result']($request);

		if (empty($lines))
			return array();

		return array('title' => $txt['mg_digest_title'], 'lines' => $lines);
	}

	/* ------------------------------------------------------------------
	 * AI Assistant
	 * ---------------------------------------------------------------- */

	public static function aiAvailable()
	{
		if (!self::active('ai') || !method_exists('AIAssistant', 'callAI') || !method_exists('AIAssistant', 'resolveProvider'))
			return false;

		return AIAssistant::resolveProvider('gallery') !== null;
	}

	protected static function aiRateOk()
	{
		$limit = (int) SkullGallery::setting('mg_ai_hourly', 20);
		if ($limit <= 0 || SkullGallery::isStaff())
			return true;

		$now = time();
		$log = isset($_SESSION['mg_ai_log']) && is_array($_SESSION['mg_ai_log']) ? $_SESSION['mg_ai_log'] : array();
		$log = array_values(array_filter($log, function ($t) use ($now) { return $t > $now - 3600; }));
		if (count($log) >= $limit)
			return false;
		$log[] = $now;
		$_SESSION['mg_ai_log'] = $log;
		return true;
	}

	/**
	 * Suggest a title, description and tags from what we know about a file.
	 * Text only: the image itself is not sent to the AI.
	 *
	 * @return array|string array on success, error language key otherwise
	 */
	public static function aiSuggest(array $info)
	{
		if (!self::aiAvailable())
			return 'mg_err_ai_unavailable';
		if (!self::aiRateOk())
			return 'mg_err_ai_rate';

		$facts = array();
		foreach (array('filename' => 'File name', 'album' => 'Album', 'type' => 'Media type', 'camera' => 'Camera', 'taken' => 'Taken', 'title' => 'Current title', 'description' => 'Current description', 'tags' => 'Current tags') as $k => $label)
			if (!empty($info[$k]))
				$facts[] = $label . ': ' . mb_substr(strip_tags((string) $info[$k]), 0, 500);

		$system = 'You help members of a forum describe the photos and videos they share in a media gallery. '
			. 'You cannot see the file. Work only from the facts given, improve what the member already wrote, and never invent specific people, places or events that the facts do not mention. '
			. 'Reply with JSON only: {"title": "...", "description": "...", "tags": ["...", "..."]}. Title under 70 characters, description one or two sentences, 3 to 8 short lowercase tags.';

		try
		{
			$provider = AIAssistant::resolveProvider('gallery');
			$result = AIAssistant::callAI('gallery', $provider, $system, implode("\n", $facts));
		}
		catch (Exception $e)
		{
			return 'mg_err_ai_failed';
		}

		$text = isset($result['text']) ? (string) $result['text'] : '';
		if (!preg_match('~\{.*\}~s', $text, $m) || !is_array($data = json_decode($m[0], true)))
			return 'mg_err_ai_failed';

		$tags = array();
		if (isset($data['tags']) && is_array($data['tags']))
			$tags = SkullGallery::parseTags(implode(',', array_filter($data['tags'], 'is_string')));

		return array(
			'title' => isset($data['title']) && is_string($data['title']) ? mb_substr(trim($data['title']), 0, 120) : '',
			'description' => isset($data['description']) && is_string($data['description']) ? mb_substr(trim($data['description']), 0, 1000) : '',
			'tags' => array_slice($tags, 0, 8),
		);
	}

	/**
	 * Screen a comment from a new member. Returns true when it should be held
	 * for approval. If the AI is unavailable the comment goes through.
	 */
	public static function aiHoldComment($body, $title)
	{
		global $user_info;

		$threshold = (int) SkullGallery::setting('mg_ai_screen_posts', 0);
		if ($threshold <= 0 || SkullGallery::isStaff() || !self::aiAvailable() || !method_exists('AIAssistant', 'moderate'))
			return false;
		if (!$user_info['is_guest'] && (int) $user_info['posts'] >= $threshold)
			return false;

		try
		{
			$r = AIAssistant::moderate($title, $body, 'review');
		}
		catch (Exception $e)
		{
			return false;
		}

		return isset($r['verdict']) && $r['verdict'] === 'violation';
	}
}
