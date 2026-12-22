<?php
// SPDX-License-Identifier: ISC
if (!defined('SMF'))
	exit;

/** Reads friendly and old addresses, and moves visitors to the right one. */
class BsfRoutes
{
	private static $incoming;
	private static $missing = '';
	private static $queryless = '';

	public static function legacySlug($raw)
	{
		// Pretty URLs stores apostrophes as \x12 and prints them as '.
		$slug = str_replace("\x12", "'", rawurldecode(trim((string) $raw, '/')));
		$slug = function_exists('mb_strtolower') ? mb_strtolower($slug, 'UTF-8') : strtolower($slug);
		return preg_match(BsfUrls::LEGACY_SLUG, $slug) && !preg_match('~^\.+$~D', $slug) ? $slug : null;
	}
	public static function parse($path, $aliases)
	{
		global $modSettings;
		// Turn a name chosen in the settings, or one used before, back into the standard one.
		$first = explode('/', $path, 2);
		$kind = isset($first[1]) ? BsfUrls::names()[$first[0]] ?? null : null;
		if ($kind !== null)
			$path = BsfUrls::FOLDERS[$kind] . '/' . $first[1];

		if ($kind !== null && preg_match('~^[a-z]+/0/([a-f0-9]{32})/$~D', $path, $m))
			return array('action' => 'bsfprobe', 'kind' => $kind, 'nonce' => $m[1]);

		if (preg_match('~^(board|topic|member)s/([1-9][0-9]{0,9})/([^/]{1,864})(?:/([1-9][0-9]{0,9}|msg(?:0|[1-9][0-9]{0,9})|from[1-9][0-9]{0,9}|new))?/?$~D', $path, $m))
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
			return isset(BsfUrls::PAGES[$m[1]]) ? array('action' => BsfUrls::PAGES[$m[1]]) : null;

		if (preg_match('~^extensions/([a-z][a-z0-9-]*)/?$~D', $path, $m))
		{
			$routes = BsfUrls::extensions();
			return isset($routes[$m[1]]) ? array('action' => $routes[$m[1]]) : null;
		}

		// Imported Pretty URLs paths: alias/, alias/20/, alias/topic-slug/, alias/topic-slug/msg123/,
		// 12/topic-slug/ (boards without a path), profile/name/ and action paths such as recent/.
		$trimmed = trim($path, '/');
		if ($trimmed === '' || strlen($trimmed) > 1024 || ($trimmed !== $path && $trimmed . '/' !== $path))
			return null;
		$segments = explode('/', $trimmed);
		$first = strtolower(rawurldecode($segments[0]));
		if (isset(BsfUrls::names()[$first]))
			return null;

		if ($first === 'profile' && count($segments) === 2 && !empty($modSettings['bsf_legacy_profiles']))
		{
			$name = rawurldecode($segments[1]);
			return $name !== '' && strlen($name) <= 255 && !preg_match('~[\x00-\x1F\x7F]~', $name) ? array('legacy_profile' => $name) : null;
		}
		if (count($segments) === 1 && isset(BsfUrls::legacyActions()[$first]))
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
		if ($slug === null || !BsfUrls::validStart($start))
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
			// The old "queryless" addresses of SMF itself: index.php/topic,12.0.html
			if (!empty($modSettings['bsf_force']) && in_array($method, array('GET', 'HEAD'), true) && strpos($_SERVER['REQUEST_URI'] ?? '', '?') === false
				&& preg_match('~^' . preg_quote($base, '~') . 'index\.php[/?](topic|board),([1-9][0-9]{0,9}\.[a-z0-9]{1,14})\.html$~D', $path, $m) && !empty($modSettings['bsf_' . $m[1]]))
			{
				self::$queryless = $m[1] . '=' . $m[2];
				return;
			}

			if (!empty($modSettings['bsf_force']) && !empty($modSettings['bsf_pages']) && in_array($method, array('GET', 'HEAD'), true)
				&& ($path === $base || $path === $base . 'index.php') && preg_match('~^action=([a-z]+)$~D', $_SERVER['QUERY_STRING'] ?? '', $m)
				&& ($page = array_search($m[1], BsfUrls::PAGES, true)) !== false)
				self::movedTo(BsfUrls::prefix() . BsfUrls::name('page') . '/' . $page . '/');
			return;
		}

		$relative = $portable ? $_GET['friendly'] : substr($path, strlen($base));
		$route = is_string($relative) && ($portable ? $path === $base . 'index.php' : strpos($path, $base) === 0) ? self::parse($relative, BsfUrls::aliases()) : null;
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
			self::movedTo(BsfLinks::actionUrl($route['legacy_action']) ?? $boardurl . '/index.php?action=' . rawurlencode($route['legacy_action']));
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
			self::$missing = is_string($relative) ? $relative : '';
			$_GET = array('action' => 'bsfnotfound');
			$_SERVER['QUERY_STRING'] = 'action=bsfnotfound';
			return;
		}
		$plain = $portable ? count($_GET) === 1 : strpos($_SERVER['REQUEST_URI'], '?') === false;
		$legacy = !isset(BsfUrls::names()[explode('/', $relative, 2)[0]]);
		self::$incoming = array($relative, $route, $plain, $portable, $legacy);
		// Use only the selected route and passive listing options. cleanRequest rebuilds GET.
		$params = $route + array_intersect_key($_GET, array_flip(array('sort', 'desc', 'asc', 'all', 'boardseen', 'topicseen', 'language', 'theme')));
		$params = array_filter($params, 'is_scalar');
		$_GET = $params;
		$_SERVER['QUERY_STRING'] = http_build_query($params, '', '&');
	}
	public static function notFound()
	{
		loadLanguage('FriendlyURLs');
		self::recordMissing();
		header('Cache-Control: private, no-store');
		fatal_lang_error('bsf_not_found', false, array(), 404);
	}
	/** Remembers an address that led nowhere, so an administrator can point it somewhere. Keeps 300 of them. */
	private static function recordMissing()
	{
		global $smcFunc, $modSettings;
		$path = trim(rawurldecode((string) self::$missing), '/');
		if (empty($modSettings['bsf_missing']) || $path === '' || strlen($path) > 191 || preg_match('~[\x00-\x1F\x7F]~', $path) || !preg_match('~^.+$~suD', $path) || !preg_match('~^[\x{20}-\x{FFFF}]+$~uD', $path))
			return;
		// Pictures, scripts and probing for files aren't pages somebody was looking for.
		if (preg_match('~\.(?!html?$)[a-z0-9]{1,5}$~iD', $path))
			return;
		$from = substr((string) ($_SERVER['HTTP_REFERER'] ?? ''), 0, 255);
		if (!preg_match('~^https?://[\x21-\x7E]+$~D', $from))
			$from = '';
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsf_missing
			SET hits = hits + 1, last_hit = {int:now}' . ($from !== '' ? ', referer = {string:from}' : '') . '
			WHERE path = {string:path}',
			array('now' => time(), 'from' => $from, 'path' => $path)
		);
		if ($smcFunc['db_affected_rows']())
			return;
		$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}bsf_missing', array());
		list($count) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		if ($count >= 300)
		{
			// Full: make room by dropping the ones seen once, more than a week ago.
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsf_missing WHERE hits = {int:one} AND last_hit < {int:old}', array('one' => 1, 'old' => time() - 604800));
			if (!$smcFunc['db_affected_rows']())
				return;
		}
		$smcFunc['db_insert']('ignore', '{db_prefix}bsf_missing', array('path' => 'string-191', 'hits' => 'int', 'last_hit' => 'int', 'referer' => 'string-255'),
			array($path, 1, time(), $from), array('path'));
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
	private static function reading()
	{
		return in_array($_SERVER['REQUEST_METHOD'] ?? '', array('GET', 'HEAD'), true);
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
		if (empty($modSettings['bsf_force']) || !self::reading() || (self::$queryless === '' && !self::plainIndex()))
			return;
		if (!preg_match('~^(topic|board)=([1-9][0-9]{0,9})(?:\.([a-z0-9]+))?$~D', self::$queryless !== '' ? self::$queryless : self::rawQuery(), $m))
			return;
		$start = isset($m[3]) && $m[3] !== '' ? $m[3] : '0';
		$url = null;
		if ($m[1] === 'topic' && !empty($modSettings['bsf_topic']) && (int) ($context['current_topic'] ?? 0) === (int) $m[2] && isset($context['subject']) && BsfUrls::validStart($start))
			$url = BsfLinks::url('topic', $m[2], $context['subject'], $start);
		elseif ($m[1] === 'board' && empty($context['current_topic']) && !empty($modSettings['bsf_board']) && (int) ($context['current_board'] ?? 0) === (int) $m[2] && isset($board_info['name']) && ctype_digit($start))
			$url = BsfLinks::url('board', $m[2], $board_info['name'], $start);
		if ($url !== null)
		{
			header('Cache-Control: private, no-store');
			redirectexit($url, false, true);
		}
	}
	public static function canonical()
	{
		global $context, $modSettings, $board_info;
		if (!self::$incoming)
			return self::forceFriendly();
		if (!self::reading())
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
		$url = BsfLinks::url($kind, $id, $title, $start);
		if ($portable || $legacy || rawurldecode(substr($url, strlen(BsfUrls::prefix()))) !== rawurldecode($path))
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
		if (!$id || !self::reading() || !isset($user_profile[$id]['real_name']))
			return;
		if (empty($context['user']['is_owner']) && !allowedTo('profile_view'))
			return;
		$enabled = !empty($modSettings['bsf_members']);
		$target = $enabled ? BsfLinks::url('member', $id, $user_profile[$id]['real_name']) : $scripturl . '?action=profile;u=' . $id;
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
		if ($legacy || $portable || ($enabled && rawurldecode(substr($target, strlen(BsfUrls::prefix()))) !== rawurldecode($path)))
		{
			header('Cache-Control: private, no-store');
			redirectexit($target, false, true);
		}
	}
}
