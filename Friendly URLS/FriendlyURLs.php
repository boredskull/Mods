<?php
// SPDX-License-Identifier: ISC
if (!defined('SMF'))
	exit;

class BsfUrls
{
	const VERSION = '1.2.0';
	// Characters Pretty URLs used in paths, plus Unicode letters for manual mappings.
	const LEGACY_SLUG = "#^[\\p{L}\\p{N}\\p{M}_.~!*'()\$-]{1,191}\$#uD";
	// Old board paths: Pretty URLs characters, at least one letter or digit, no dots.
	const ALIAS = "#^(?=.*[a-z0-9])[a-z0-9_~!*'()\$-]{1,128}\$#D";
	// Top-level paths owned by this mod.
	const NAMESPACES = array('boards', 'topics', 'members', 'pages', 'extensions');
	// Friendly page path => core SMF action. Only plain ?action=x links are converted.
	const PAGES = array(
		'recent' => 'recent',
		'unread' => 'unread',
		'replies' => 'unreadreplies',
		'members' => 'mlist',
		'stats' => 'stats',
		'online' => 'who',
		'search' => 'search',
		'calendar' => 'calendar',
		'help' => 'help',
		'login' => 'login',
		'register' => 'signup',
		'terms' => 'agreement',
	);
	const KINDS = array('board' => 'boards', 'topic' => 'topics', 'member' => 'members');
	const SETTINGS = array('board' => 'bsf_board', 'topic' => 'bsf_topic', 'member' => 'bsf_members', 'page' => 'bsf_pages', 'extension' => 'bsf_extensions');

	private static $incoming;
	private static $extensions;
	private static $feed = false;
	private static $visibleTitles = array('board' => array(), 'topic' => array(), 'member' => array());
	// Titles looked up from the database for this request (permission checked).
	private static $resolved = array('board' => array(), 'topic' => array(), 'member' => array());
	// Message ID => topic ID, for ?msg= links.
	private static $msgTopic = array();

	public static function slug($title)
	{
		global $modSettings;
		$text = html_entity_decode(strip_tags((string) $title), ENT_QUOTES, 'UTF-8');
		if (!empty($modSettings['bsf_slug_ascii']))
			$text = self::ascii($text);
		$text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
		// Apostrophes join words: "What's new" becomes whats-new, not what-s-new.
		$text = (string) preg_replace("~(?<=[\\p{L}\\p{N}])['\u{2019}\u{2018}`\u{00B4}](?=[\\p{L}\\p{N}])~u", '', $text);
		$text = trim((string) preg_replace('~[^\p{L}\p{N}\p{M}]+~u', '-', $text), '-');
		$stop = self::stopWords();
		if ($stop && $text !== '')
		{
			$kept = array();
			foreach (explode('-', $text) as $word)
				if (!isset($stop[$word]))
					$kept[] = $word;
			// Never strip a title down to nothing.
			if ($kept)
				$text = implode('-', $kept);
		}
		$max = self::slugLength();
		preg_match('~^.{0,' . $max . '}~us', $text, $short);
		$slug = $short[0] ?? '';
		// Prefer to cut at a word boundary when the title was trimmed.
		if ($slug !== $text && ($cut = strrpos($slug, '-')) !== false && $cut >= strlen($slug) / 2)
			$slug = substr($slug, 0, $cut);
		$slug = rtrim($slug, '-');
		return rawurlencode($slug === '' ? '-' : $slug);
	}

	private static function stopWords()
	{
		global $modSettings;
		static $cache = array();
		$raw = (string) ($modSettings['bsf_stopwords'] ?? '');
		if (!isset($cache[$raw]))
		{
			$cache[$raw] = array();
			$lower = function_exists('mb_strtolower') ? mb_strtolower($raw, 'UTF-8') : strtolower($raw);
			foreach (preg_split('~[\s,;]+~u', $lower, -1, PREG_SPLIT_NO_EMPTY) as $word)
				$cache[$raw][$word] = true;
		}
		return $cache[$raw];
	}

	private static function slugLength()
	{
		global $modSettings;
		$len = (int) ($modSettings['bsf_slug_length'] ?? 72);
		return $len < 16 || $len > 72 ? 72 : $len;
	}

	private static function ascii($text)
	{
		static $tr = null;
		if ($tr === null)
			$tr = class_exists('Transliterator') ? (Transliterator::create('Any-Latin; Latin-ASCII') ?: false) : false;
		if ($tr && ($out = $tr->transliterate($text)) !== false)
			return $out;
		if (function_exists('iconv') && ($out = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text)) !== false)
			return $out;
		return $text;
	}

	public static function url($kind, $id, $title, $start = '0')
	{
		$tail = $kind !== 'member' && (string) $start !== '0' ? $start . '/' : '';
		return self::prefix() . self::KINDS[$kind] . '/' . (int) $id . '/' . self::slug($title) . '/' . $tail;
	}

	/**
	 * Public helper for other mods (sitemaps, newsletters, digests): returns the
	 * friendly URL when that kind is published, otherwise the standard SMF URL.
	 * $kind is board, topic or member. The caller must only pass titles the
	 * reader is allowed to see.
	 */
	public static function link($kind, $id, $title, $start = '0')
	{
		global $scripturl, $modSettings;
		if (!isset(self::KINDS[$kind]))
			return '';
		if (!empty($modSettings[self::SETTINGS[$kind]]) && ($kind === 'member' || self::validStart($start)))
			return self::url($kind, $id, $title, $start);
		return $kind === 'member' ? $scripturl . '?action=profile;u=' . (int) $id : $scripturl . '?' . $kind . '=' . (int) $id . '.' . $start;
	}

	private static function prefix()
	{
		global $boardurl;
		return rtrim($boardurl, '/') . '/';
	}

	private static function extensions()
	{
		if (self::$extensions === null)
		{
			$routes = array();
			call_integration_hook('integrate_bsf_url_routes', array(&$routes));
			self::$extensions = array();
			foreach ($routes as $path => $action)
				if (preg_match('~^[a-z][a-z0-9-]{0,63}$~D', $path) && is_string($action) && preg_match('~^[a-z][a-z0-9_]{0,63}$~iD', $action))
					self::$extensions[$path] = $action;
		}
		return self::$extensions;
	}

	public static function validStart($start)
	{
		return (bool) preg_match('~^(?:0|[1-9][0-9]{0,9}|msg[1-9][0-9]{0,9}|from[1-9][0-9]{0,9}|new)$~D', (string) $start);
	}

	public static function legacySlug($raw)
	{
		// Pretty URLs stores apostrophes as \x12 and prints them as '.
		$slug = str_replace("\x12", "'", rawurldecode(trim((string) $raw, '/')));
		$slug = function_exists('mb_strtolower') ? mb_strtolower($slug, 'UTF-8') : strtolower($slug);
		return preg_match(self::LEGACY_SLUG, $slug) && !preg_match('~^\.+$~D', $slug) ? $slug : null;
	}

	public static function legacyAlias($raw)
	{
		$alias = strtolower(str_replace("\x12", "'", rawurldecode(trim((string) $raw, '/'))));
		return preg_match(self::ALIAS, $alias) ? $alias : null;
	}

	/** Old Pretty URLs action paths that should redirect, as a lookup array. */
	public static function legacyActions()
	{
		global $modSettings;
		$list = json_decode($modSettings['bsf_legacy_actions'] ?? '[]', true);
		return is_array($list) ? array_flip(array_filter($list, 'is_string')) : array();
	}

	public static function parse($path, $aliases)
	{
		global $modSettings;
		if (preg_match('~^(boards|topics|members|pages|extensions)/0/([a-f0-9]{32})/$~D', $path, $m))
			return array('action' => 'bsfprobe', 'kind' => rtrim($m[1], 's'), 'nonce' => $m[2]);

		if (preg_match('~^(board|topic|member)s/([1-9][0-9]{0,9})/([^/]{1,864})(?:/([1-9][0-9]{0,9}|msg[1-9][0-9]{0,9}|from[1-9][0-9]{0,9}|new))?/?$~D', $path, $m))
		{
			$slug = rawurldecode($m[3]);
			$start = isset($m[4]) ? $m[4] : '0';
			if ((float) $m[2] > 2147483647 || !preg_match('~^[\p{L}\p{N}\p{M}-]{1,72}$~uD', $slug) || ($m[1] === 'board' && !ctype_digit($start)))
				return null;
			if ($m[1] === 'member')
				return isset($m[4]) ? null : array('action' => 'profile', 'u' => $m[2]);
			return array($m[1] => $m[2] . '.' . $start);
		}

		if (preg_match('~^pages/([a-z]+)/?$~D', $path, $m))
			return isset(self::PAGES[$m[1]]) ? array('action' => self::PAGES[$m[1]]) : null;

		if (preg_match('~^extensions/([a-z][a-z0-9-]*)/?$~D', $path, $m))
		{
			$routes = self::extensions();
			return isset($routes[$m[1]]) ? array('action' => $routes[$m[1]]) : null;
		}

		// Imported Pretty URLs paths: alias/, alias/20/, alias/topic-slug/, alias/topic-slug/msg123/,
		// 12/topic-slug/ (boards without a path), profile/name/ and action paths such as recent/.
		$trimmed = trim($path, '/');
		if ($trimmed === '' || strlen($trimmed) > 1024 || ($trimmed !== $path && $trimmed . '/' !== $path))
			return null;
		$segments = explode('/', $trimmed);
		$first = strtolower(rawurldecode($segments[0]));
		if (in_array($first, self::NAMESPACES, true))
			return null;

		if ($first === 'profile' && count($segments) === 2 && !empty($modSettings['bsf_legacy_profiles']))
		{
			$name = rawurldecode($segments[1]);
			return $name !== '' && strlen($name) <= 255 && !preg_match('~[\x00-\x1F\x7F]~', $name) ? array('legacy_profile' => $name) : null;
		}
		if (count($segments) === 1 && isset(self::legacyActions()[$first]))
			return array('legacy_action' => $first);

		if (isset($aliases[$first]))
			$board = (int) $aliases[$first];
		elseif (!empty($modSettings['bsf_legacy_numeric']) && preg_match('~^[1-9][0-9]{0,9}$~D', $first) && (float) $first <= 2147483647)
			$board = (int) $first;
		else
			return null;
		if ($board < 1 || count($segments) > 3)
			return null;
		if (count($segments) === 1)
			return array('board' => $board . '.0');
		if (count($segments) === 2 && preg_match('~^(?:0|[1-9][0-9]{0,9})$~D', $segments[1]))
			return (float) $segments[1] > 2147483647 ? null : array('board' => $board . '.' . $segments[1]);
		$slug = self::legacySlug($segments[1]);
		$start = $segments[2] ?? '0';
		if ($slug === null || !self::validStart($start))
			return null;
		return array('legacy' => array($board, $slug), 'start' => $start);
	}

	public static function legacyLookup($board, $slug)
	{
		global $smcFunc, $modSettings;
		if (empty($modSettings['bsf_legacy_count']) || empty($smcFunc['db_query']))
			return null;
		$request = $smcFunc['db_query']('', '
			SELECT id_topic
			FROM {db_prefix}bsf_legacy_topics
			WHERE slug = {string:slug}
			ORDER BY CASE WHEN id_board = {int:board} THEN 0 ELSE 1 END, id_topic
			LIMIT 1',
			array('slug' => $slug, 'board' => (int) $board)
		);
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		return $row ? (int) $row[0] : null;
	}

	private static function recordHit($topic, $slug)
	{
		global $smcFunc, $modSettings;
		if (!empty($modSettings['bsf_legacy_no_stats']))
			return;
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsf_legacy_topics
			SET hits = hits + 1, last_hit = {int:now}
			WHERE slug = {string:slug} AND id_topic = {int:topic}',
			array('now' => time(), 'slug' => $slug, 'topic' => (int) $topic)
		);
	}

	public static function aliases()
	{
		global $modSettings;
		$aliases = json_decode($modSettings['bsf_aliases'] ?? '{}', true);
		return is_array($aliases) ? array_change_key_case($aliases, CASE_LOWER) : array();
	}

	/** Where a page or extension action is published, or null. */
	private static function actionUrl($action)
	{
		global $modSettings;
		if (!empty($modSettings['bsf_pages']) && ($page = array_search($action, self::PAGES, true)) !== false)
			return self::prefix() . 'pages/' . $page . '/';
		if (!empty($modSettings['bsf_extensions']) && ($path = array_search($action, self::extensions(), true)) !== false)
			return self::prefix() . 'extensions/' . $path . '/';
		return null;
	}

	private static function movedTo($url)
	{
		header('HTTP/1.1 301 Moved Permanently');
		header('Cache-Control: private, no-store');
		header('Location: ' . str_replace(array("\r", "\n"), '', $url));
		exit;
	}

	public static function incoming()
	{
		global $boardurl, $modSettings;
		$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
		$base = rtrim((string) parse_url($boardurl, PHP_URL_PATH), '/') . '/';
		$path = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
		$portable = isset($_GET['friendly']);

		// Optional: move plain ?action=recent style visits to their published page path.
		if (!$portable && !isset($_GET['bsf_route']))
		{
			if (!empty($modSettings['bsf_force']) && !empty($modSettings['bsf_pages']) && in_array($method, array('GET', 'HEAD'), true)
				&& ($path === $base || $path === $base . 'index.php') && preg_match('~^action=([a-z]+)$~D', $_SERVER['QUERY_STRING'] ?? '', $m)
				&& ($page = array_search($m[1], self::PAGES, true)) !== false)
				self::movedTo(self::prefix() . 'pages/' . $page . '/');
			return;
		}

		$relative = $portable ? $_GET['friendly'] : substr($path, strlen($base));
		$route = is_string($relative) && ($portable ? $path === $base . 'index.php' : strpos($path, $base) === 0) ? self::parse($relative, self::aliases()) : null;
		if ($portable && isset($route['nonce']))
			$route = null;
		if ($route && !in_array($method, array('GET', 'HEAD'), true))
		{
			http_response_code(405);
			header('Allow: GET, HEAD');
			exit;
		}
		// Old action paths carry no private information: redirect straight away.
		if (isset($route['legacy_action']))
			self::movedTo(self::actionUrl($route['legacy_action']) ?? $boardurl . '/index.php?action=' . rawurlencode($route['legacy_action']));
		if (isset($route['legacy_profile']))
			$route = array('action' => 'profile', 'user' => $route['legacy_profile']);
		if (isset($route['legacy']))
		{
			list($legacyBoard, $legacySlug) = $route['legacy'];
			$topic = self::legacyLookup($legacyBoard, $legacySlug);
			$start = $route['start'];
			$route = $topic ? array('topic' => $topic . '.' . $start) : null;
			if ($topic)
				self::recordHit($topic, $legacySlug);
		}
		if (!$route)
		{
			// Let SMF render a themed 404 page instead of a blank response.
			if (!in_array($method, array('GET', 'HEAD'), true))
			{
				http_response_code(404);
				exit;
			}
			$_GET = array('action' => 'bsfnotfound');
			$_SERVER['QUERY_STRING'] = 'action=bsfnotfound';
			return;
		}
		$plain = $portable ? count($_GET) === 1 : strpos($_SERVER['REQUEST_URI'], '?') === false;
		$legacy = !preg_match('~^(?:boards|topics|members|pages|extensions)/~', $relative);
		self::$incoming = array($relative, $route, $plain, $portable, $legacy);
		// Use only the selected route and passive listing options. cleanRequest rebuilds GET.
		$params = $route + array_intersect_key($_GET, array_flip(array('sort', 'desc', 'asc', 'all', 'boardseen', 'topicseen')));
		$params = array_filter($params, 'is_scalar');
		$_GET = $params;
		$_SERVER['QUERY_STRING'] = http_build_query($params, '', '&');
	}

	public static function actions(&$actions)
	{
		$actions['bsfprobe'] = array('', 'BsfUrls::probe');
		$actions['bsfnotfound'] = array('', 'BsfUrls::notFound');
	}

	public static function notFound()
	{
		loadLanguage('FriendlyURLs');
		header('Cache-Control: private, no-store');
		fatal_lang_error('bsf_not_found', false, array(), 404);
	}

	public static function probe()
	{
		isAllowedTo('admin_forum');
		$route = self::$incoming[1] ?? array();
		if (!isset($_SESSION['bsf_nonce'], $route['nonce']) || !hash_equals($_SESSION['bsf_nonce'], $route['nonce']))
			fatal_lang_error('no_access', false);
		$_SESSION['bsf_checked'][$route['kind']] = true;
		if (isset($_SERVER['HTTP_X_BSF_TEST']))
		{
			header('Cache-Control: private, no-store');
			header('X-BSF-Route: verified');
			http_response_code(204);
			exit;
		}
		redirectexit('action=admin;area=modsettings;sa=bsfurls');
	}

	private static function titles()
	{
		global $context;
		$titles = self::$visibleTitles;
		foreach (self::$resolved as $kind => $list)
			foreach ($list as $id => $title)
				if ($title !== false && !isset($titles[$kind][$id]))
					$titles[$kind][$id] = $title;
		$groups = array($context['boards'] ?? array());
		foreach (($context['categories'] ?? array()) as $category)
			$groups[] = $category['boards'] ?? array();
		foreach ($groups as $boards)
			foreach ((array) $boards as $board)
			{
				if (isset($board['id'], $board['name']))
					$titles['board'][$board['id']] = $board['name'];
				foreach (($board['children'] ?? array()) as $child)
					if (isset($child['id'], $child['name']))
						$titles['board'][$child['id']] = $child['name'];
			}
		foreach (($context['topics'] ?? array()) as $topic)
			if (isset($topic['id'], $topic['first_post']['subject']))
				$titles['topic'][$topic['id']] = $topic['first_post']['subject'];
		return $titles;
	}

	/**
	 * Look up titles for links SMF printed without a visible title on the page
	 * (last post columns, recent posts, info centre, links inside posts, post
	 * permalinks, profile links, feeds). Only boards the current member can see
	 * and approved topics and posts are used, and subjects are censored, so a
	 * slug never reveals more than SMF would show. Member names are only used
	 * for viewers allowed to see profiles.
	 */
	public static function resolve(array $wanted, $force = false)
	{
		global $smcFunc, $modSettings, $user_info;
		if ((!$force && empty($modSettings['bsf_resolve'])) || empty($smcFunc['db_query']) || empty($user_info['query_see_board']))
			return;
		$known = self::titles();

		// Post permalinks: find the topic first, then resolve that topic's title.
		$msgs = array();
		foreach (array_unique(array_map('intval', $wanted['msg'] ?? array())) as $id)
			if ($id > 0 && !array_key_exists($id, self::$msgTopic))
				$msgs[] = $id;
		$msgs = array_slice($msgs, 0, 500);
		if ($msgs && !empty($modSettings['bsf_topic']))
		{
			foreach ($msgs as $id)
				self::$msgTopic[$id] = null;
			$request = $smcFunc['db_query']('', '
				SELECT m.id_msg, m.id_topic
				FROM {db_prefix}messages AS m
					INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
				WHERE m.id_msg IN ({array_int:ids})
					AND m.approved = {int:approved}
					AND {query_see_board}',
				array('ids' => $msgs, 'approved' => 1)
			);
			while ($row = $smcFunc['db_fetch_row']($request))
			{
				self::$msgTopic[(int) $row[0]] = (int) $row[1];
				$wanted['topic'][] = (int) $row[1];
			}
			$smcFunc['db_free_result']($request);
		}

		foreach (array('topic', 'board', 'member') as $kind)
		{
			if ($kind === 'member' && (empty($modSettings['bsf_members']) || !function_exists('allowedTo') || !allowedTo('profile_view')))
				continue;
			$ids = array();
			foreach (array_unique(array_map('intval', $wanted[$kind] ?? array())) as $id)
				if ($id > 0 && !isset($known[$kind][$id]) && !array_key_exists($id, self::$resolved[$kind]))
					$ids[] = $id;
			$ids = array_slice($ids, 0, 500);
			if (!$ids)
				continue;
			foreach ($ids as $id)
				self::$resolved[$kind][$id] = false;
			if ($kind === 'topic')
				$request = $smcFunc['db_query']('', '
					SELECT t.id_topic, m.subject
					FROM {db_prefix}topics AS t
						INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
						INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
					WHERE t.id_topic IN ({array_int:ids})
						AND t.approved = {int:approved}
						AND {query_see_board}',
					array('ids' => $ids, 'approved' => 1)
				);
			elseif ($kind === 'board')
				$request = $smcFunc['db_query']('', '
					SELECT b.id_board, b.name
					FROM {db_prefix}boards AS b
					WHERE b.id_board IN ({array_int:ids})
						AND {query_see_board}',
					array('ids' => $ids)
				);
			else
				$request = $smcFunc['db_query']('', '
					SELECT id_member, real_name
					FROM {db_prefix}members
					WHERE id_member IN ({array_int:ids})
						AND is_activated = {int:active}',
					array('ids' => $ids, 'active' => 1)
				);
			while ($row = $smcFunc['db_fetch_row']($request))
			{
				$title = $row[1];
				if ($kind === 'topic' && function_exists('censorText'))
					censorText($title);
				self::$resolved[$kind][(int) $row[0]] = $title;
			}
			$smcFunc['db_free_result']($request);
		}
	}

	public static function format($url, $titles)
	{
		global $scripturl, $modSettings;
		if (strpos($url, $scripturl) !== 0)
			return $url;
		$tail = substr($url, strlen($scripturl));
		if (preg_match('~^\?action=([a-z][a-z0-9_]*)$~iD', $tail, $m))
			return self::actionUrl($m[1]) ?? $url;
		if (preg_match('~^\?action=profile;u=([1-9][0-9]{0,9})(#[A-Za-z0-9_-]+)?$~D', $tail, $m))
			return !empty($modSettings['bsf_members']) && isset($titles['member'][$m[1]]) ? self::url('member', $m[1], $titles['member'][$m[1]]) . ($m[2] ?? '') : $url;
		if (preg_match('~^\?msg=([1-9][0-9]{0,9})(#[A-Za-z0-9_-]+)?$~D', $tail, $m))
		{
			$topic = self::$msgTopic[(int) $m[1]] ?? null;
			if (empty($modSettings['bsf_topic']) || !$topic || !isset($titles['topic'][$topic]))
				return $url;
			return self::url('topic', $topic, $titles['topic'][$topic], 'msg' . $m[1]) . ($m[2] ?? '#msg' . $m[1]);
		}
		// SMF may have already formatted Location headers using its queryless option.
		if (preg_match('~^/(board|topic),([0-9]+\.[a-z0-9]+)\.html(#[a-zA-Z0-9_-]+)?$~D', $tail, $old))
			$tail = '?' . $old[1] . '=' . $old[2] . ($old[3] ?? '');
		if (!preg_match('~^\?(board|topic)=([1-9][0-9]{0,9})(?:\.(0|[1-9][0-9]*|new|msg[1-9][0-9]*|from[1-9][0-9]*))?((?:[;&](?:sort=[a-z_]+|desc|asc|all|boardseen|topicseen))*)(#[A-Za-z0-9_-]+)?$~D', $tail, $m))
			return $url;
		list(, $kind, $id) = $m;
		$start = $m[3] !== '' ? $m[3] : '0';
		if (empty($modSettings['bsf_' . $kind]) || ($kind === 'board' && !ctype_digit($start)) || !isset($titles[$kind][$id]))
			return $url;
		$options = ltrim(str_replace(';', '&', $m[4]), '&');
		$link = self::url($kind, $id, $titles[$kind][$id], $start);
		return $link . ($options === '' ? '' : '?' . $options) . ($m[5] ?? '');
	}

	private static function wantedIn($text)
	{
		global $scripturl;
		$wanted = array('board' => array(), 'topic' => array(), 'msg' => array(), 'member' => array());
		$quoted = preg_quote($scripturl, '~');
		if (preg_match_all('~' . $quoted . '(?:\?(?:(board|topic|msg)|action=profile;(u))=|/(board|topic),)([1-9][0-9]{0,9})~', $text, $found, PREG_SET_ORDER))
			foreach ($found as $hit)
			{
				$kind = $hit[1] !== '' ? $hit[1] : ($hit[2] !== '' ? 'member' : $hit[3]);
				$wanted[$kind][] = $hit[4];
			}
		return $wanted;
	}

	private static function publishing()
	{
		global $modSettings;
		foreach (self::SETTINGS as $key)
			if (!empty($modSettings[$key]))
				return true;
		return false;
	}

	public static function buffer($html)
	{
		global $context, $modSettings;
		if ((!empty($context['xml']) || isset($_REQUEST['xml']) || isset($_REQUEST['ajax'])) || !self::publishing())
			return $html;
		if (!empty($modSettings['bsf_resolve']))
			self::resolve(self::wantedIn($html));
		$titles = self::titles();
		// Consume complete tags and raw-text elements so quoted text cannot become a link.
		$pattern = <<<'REGEX'
~<!--.*?(?:-->|$)|<(script|style|textarea|title)\b(?:[^>"']++|"[^"]*"|'[^']*')*>.*?(?:</\1\s*>|$)|<[a-z][\w:-]*(?:[^>"']++|"[^"]*"|'[^']*')*>~is
REGEX;
		$result = preg_replace_callback($pattern, function ($match) use ($titles) {
			$tag = $match[0];
			if (!preg_match('~^<(?:a|link)\s~i', $tag))
				return $tag;
			return preg_replace_callback('~(\s+)([^\s=/>]+)(?:\s*=\s*("[^"]*"|\x27[^\x27]*\x27|[^\s>]+))?~', function ($attr) use ($titles) {
				if (strcasecmp($attr[2], 'href') || empty($attr[3]) || !in_array($attr[3][0], array('"', "'"), true))
					return $attr[0];
				$old = html_entity_decode(substr($attr[3], 1, -1), ENT_QUOTES, 'UTF-8');
				$new = self::format($old, $titles);
				return $new === $old ? $attr[0] : $attr[1] . 'href="' . htmlspecialchars($new, ENT_QUOTES, 'UTF-8') . '"';
			}, $tag);
		}, $html);
		return $result === null ? $html : $result;
	}

	/** integrate_xml_data: look up every title the feed will link to, in one pass. */
	public static function feedData(&$xml_data)
	{
		global $modSettings;
		if (empty($modSettings['bsf_feeds']) || !self::publishing())
			return;
		$wanted = array();
		array_walk_recursive($xml_data, function ($value) use (&$wanted) {
			if (is_string($value))
				$wanted = array_merge_recursive($wanted, self::wantedIn($value));
		});
		self::resolve($wanted, true);
		self::$feed = true;
	}

	/** integrate_fix_url: called by SMF for every forum URL written into a feed. */
	public static function fixUrl(&$val)
	{
		if (self::$feed)
			$val = self::format($val, self::titles());
	}

	public static function redirect(&$location)
	{
		global $modSettings;
		if (!empty($modSettings['bsf_resolve']))
			self::resolve(self::wantedIn($location));
		$location = self::format($location, self::titles());
	}

	private static function plainIndex()
	{
		global $boardurl;
		if (SMF === 'SSI')
			return false;
		$base = rtrim((string) parse_url($boardurl, PHP_URL_PATH), '/') . '/';
		$path = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
		return $path === $base || $path === $base . 'index.php';
	}

	/** The query string exactly as requested, with ; and & treated alike. */
	private static function rawQuery()
	{
		$parts = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2);
		return str_replace(';', '&', $parts[1] ?? '');
	}

	/**
	 * Optional: 301 plain ?topic= and ?board= visits to their friendly URL.
	 * Runs after SMF has loaded and authorised the page. (?msg= visits are
	 * sent on by SMF itself to ?topic=X.msgY, which is then moved here.)
	 */
	private static function forceFriendly()
	{
		global $context, $modSettings, $board_info;
		if (empty($modSettings['bsf_force']) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || !self::plainIndex())
			return;
		if (!preg_match('~^(topic|board)=([1-9][0-9]{0,9})(?:\.([a-z0-9]+))?$~D', self::rawQuery(), $m))
			return;
		$start = isset($m[3]) && $m[3] !== '' ? $m[3] : '0';
		$url = null;
		if ($m[1] === 'topic' && !empty($modSettings['bsf_topic']) && (int) ($context['current_topic'] ?? 0) === (int) $m[2] && isset($context['subject']) && self::validStart($start))
			$url = self::url('topic', $m[2], $context['subject'], $start);
		elseif ($m[1] === 'board' && empty($context['current_topic']) && !empty($modSettings['bsf_board']) && (int) ($context['current_board'] ?? 0) === (int) $m[2] && isset($board_info['name']) && ctype_digit($start))
			$url = self::url('board', $m[2], $board_info['name'], $start);
		if ($url !== null)
		{
			header('Cache-Control: private, no-store');
			redirectexit($url, false, true);
		}
	}

	public static function canonical()
	{
		global $context, $modSettings, $board_info;
		// These hooks run after SMF has authorised and loaded the requested page.
		if (!empty($context['current_board']) && isset($board_info['name']))
			self::$visibleTitles['board'][$context['current_board']] = $board_info['name'];
		if (!empty($context['current_topic']) && isset($context['subject']))
			self::$visibleTitles['topic'][$context['current_topic']] = $context['subject'];
		if (!self::$incoming)
			return self::forceFriendly();
		if ($_SERVER['REQUEST_METHOD'] !== 'GET')
			return;
		list($path, $params, $plain, $portable, $legacy) = self::$incoming;
		// Old Pretty URLs addresses always move permanently; other forms only on a plain view.
		if (!$plain && !$legacy)
			return;
		$kind = isset($params['topic']) ? 'topic' : 'board';
		if (!isset($params[$kind]))
			return;
		list($id, $start) = explode('.', $params[$kind]);
		if ((int) ($context['current_' . $kind] ?? 0) !== (int) $id)
			return;
		if (empty($modSettings['bsf_' . $kind]))
		{
			global $scripturl;
			if ($legacy || $portable)
			{
				header('Cache-Control: private, no-store');
				redirectexit($scripturl . '?' . $kind . '=' . $id . '.' . $start, false, true);
			}
			return;
		}
		$title = $kind === 'topic' ? ($context['subject'] ?? null) : ($board_info['name'] ?? null);
		if ($title === null)
			return;
		$url = self::url($kind, $id, $title, $start);
		if ($portable || $legacy || rawurldecode(substr($url, strlen(self::prefix()))) !== rawurldecode($path))
		{
			header('Cache-Control: private, no-store');
			redirectexit($url, false, true);
		}
	}

	/**
	 * integrate_profile_areas: runs once SMF has loaded the member. Moves old
	 * /profile/name/ addresses, mistyped friendly profile paths and (optionally)
	 * plain ?action=profile;u=1 visits to the canonical address, but only for
	 * viewers allowed to see that profile.
	 */
	public static function profile()
	{
		global $context, $modSettings, $user_profile, $scripturl;
		$id = (int) ($context['id_member'] ?? 0);
		if (!$id || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || !isset($user_profile[$id]['real_name']))
			return;
		if (empty($context['user']['is_owner']) && !allowedTo('profile_view'))
			return;
		$enabled = !empty($modSettings['bsf_members']);
		$target = $enabled ? self::url('member', $id, $user_profile[$id]['real_name']) : $scripturl . '?action=profile;u=' . $id;
		if (!self::$incoming)
		{
			if ($enabled && !empty($modSettings['bsf_force']) && self::plainIndex() && self::rawQuery() === 'action=profile&u=' . $id)
			{
				header('Cache-Control: private, no-store');
				redirectexit($target, false, true);
			}
			return;
		}
		list($path, $params, $plain, $portable, $legacy) = self::$incoming;
		if (($params['action'] ?? '') !== 'profile' || (!$plain && !$legacy))
			return;
		if ($legacy || $portable || ($enabled && rawurldecode(substr($target, strlen(self::prefix()))) !== rawurldecode($path)))
		{
			header('Cache-Control: private, no-store');
			redirectexit($target, false, true);
		}
	}

	public static function credits()
	{
		global $context, $txt;
		loadLanguage('FriendlyURLs');
		$context['copyrights']['mods'][] = sprintf($txt['bsf_credits'], self::VERSION);
	}
}
