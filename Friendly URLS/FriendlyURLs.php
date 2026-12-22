<?php
// SPDX-License-Identifier: ISC
if (!defined('SMF'))
	exit;

/**
 * The part every page loads: hooks, and what the other parts share.
 * BsfLinks (FriendlyURLsLinks.php) writes friendly links; BsfRoutes (FriendlyURLsRoutes.php) reads them.
 * Both load by themselves the first time they are needed.
 */
class BsfUrls
{
	const VERSION = '1.3.0';
	// Characters Pretty URLs used in paths, plus Unicode letters for manual mappings.
	const LEGACY_SLUG = "#^[\\p{L}\\p{N}\\p{M}_.~!*'()\$-]{1,191}\$#uD";
	// Old board paths: Pretty URLs characters, at least one letter or digit, no dots.
	const ALIAS = "#^(?=.*[a-z0-9])[a-z0-9_~!*'()\$-]{1,128}\$#D";
	// Top-level paths owned by this mod.
	const NAMESPACES = array('boards', 'topics', 'members', 'pages', 'extensions');
	const FOLDERS = array('board' => 'boards', 'topic' => 'topics', 'member' => 'members', 'page' => 'pages', 'extension' => 'extensions');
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

	private static $extensions;

	/** The folder used for a kind of link: the standard one, or the name chosen in the settings. */
	public static function name($kind)
	{
		return array_search($kind, self::names(), true);
	}

	/** Every folder name that leads somewhere => its kind. The ones in use now come first. */
	public static function names()
	{
		global $modSettings;
		static $cache = array();
		$key = ($modSettings['bsf_names'] ?? '') . '|' . ($modSettings['bsf_names_old'] ?? '');
		if (!isset($cache[$key]))
		{
			$now = json_decode($modSettings['bsf_names'] ?? '', true);
			$old = json_decode($modSettings['bsf_names_old'] ?? '', true);
			$cache[$key] = array_flip(array_intersect_key(is_array($now) ? $now : array(), self::FOLDERS) + self::FOLDERS)
				+ array_flip(self::FOLDERS) + (is_array($old) ? array_intersect($old, array_keys(self::FOLDERS)) : array());
		}
		return $cache[$key];
	}

	public static function prefix()
	{
		global $boardurl;
		return rtrim($boardurl, '/') . '/';
	}
	public static function extensions()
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
		return (bool) preg_match('~^(?:0|[1-9][0-9]{0,9}|msg(?:0|[1-9][0-9]{0,9})|from[1-9][0-9]{0,9}|new)$~D', (string) $start);
	}
	public static function legacyAlias($raw)
	{
		$alias = strtolower(str_replace("\x12", "'", rawurldecode(trim((string) $raw, '/'))));
		return preg_match(BsfUrls::ALIAS, $alias) ? $alias : null;
	}
	/** Old Pretty URLs action paths that should redirect, as a lookup array. */
	public static function legacyActions()
	{
		global $modSettings;
		$list = json_decode($modSettings['bsf_legacy_actions'] ?? '[]', true);
		return is_array($list) ? array_flip(array_filter($list, 'is_string')) : array();
	}
	public static function aliases()
	{
		global $modSettings;
		$aliases = json_decode($modSettings['bsf_aliases'] ?? '{}', true);
		return is_array($aliases) ? array_change_key_case($aliases, CASE_LOWER) : array();
	}
	private static function publishing()
	{
		global $modSettings;
		foreach (self::SETTINGS as $key)
			if (!empty($modSettings[$key]))
				return true;
		return false;
	}
	/** Calls other mods may make: slug, url, link. The importer uses the rest. */
	public static function __callStatic($name, $arguments)
	{
		$class = method_exists('BsfLinks', $name) ? 'BsfLinks' : (method_exists('BsfRoutes', $name) ? 'BsfRoutes' : '');
		if ($class === '' || !is_callable(array($class, $name)))
			throw new BadMethodCallException('BsfUrls::' . $name);
		return $class::$name(...$arguments);
	}

	/* ----- hooks ----- */

	public static function incoming()
	{
		global $modSettings;
		if (isset($_GET['bsf_route']) || isset($_GET['friendly']) || !empty($modSettings['bsf_force']))
			BsfRoutes::incoming();
	}

	public static function actions(&$actions)
	{
		$actions['bsfprobe'] = array('', 'BsfRoutes::probe');
		$actions['bsfnotfound'] = array('', 'BsfRoutes::notFound');
	}

	public static function buffer($html)
	{
		global $context;
		return !empty($context['xml']) || isset($_REQUEST['xml']) || isset($_REQUEST['ajax']) || !self::publishing() ? $html : BsfLinks::buffer($html);
	}

	public static function feedData(&$xml_data)
	{
		global $modSettings;
		if (!empty($modSettings['bsf_feeds']) && self::publishing())
			BsfLinks::feedData($xml_data);
	}

	public static function fixUrl(&$val)
	{
		if (class_exists('BsfLinks', false))
			BsfLinks::fixUrl($val);
	}

	public static function redirect(&$location)
	{
		if (self::publishing())
			BsfLinks::redirect($location);
	}

	/** Board and topic pages, once SMF has loaded them and checked that the visitor may see them. */
	public static function canonical()
	{
		global $modSettings;
		if (self::publishing())
			BsfLinks::seen();
		if (class_exists('BsfRoutes', false) || !empty($modSettings['bsf_force']))
			BsfRoutes::canonical();
	}

	public static function profile()
	{
		global $modSettings;
		if (class_exists('BsfRoutes', false) || !empty($modSettings['bsf_force']))
			BsfRoutes::profile();
	}

	public static function credits()
	{
		global $context, $txt;
		loadLanguage('FriendlyURLs');
		$context['copyrights']['mods'][] = sprintf($txt['bsf_credits'], self::VERSION);
	}
}

spl_autoload_register(function ($class) {
	if ($class === 'BsfLinks' || $class === 'BsfRoutes')
		require_once(__DIR__ . '/FriendlyURLs' . substr($class, 3) . '.php');
});
