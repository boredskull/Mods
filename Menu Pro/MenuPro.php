<?php
/**
 * MenuPro for Simple Machines Forum 2.1. Copyright BoredSkull.
 */
if (!defined('SMF'))
	die('No direct access.');

require_once __DIR__ . '/MenuProLayout.php';

class MenuPro
{
	const VERSION = '1.2.1';
	const ICONS = array('boards', 'home', 'calendar', 'members', 'mlist', 'search', 'stats', 'features', 'posts', 'help',
		'admin', 'moderate', 'login', 'signup', 'none');
	const CACHE_KEY = 'menupro_live';
	const NATIVE = array('home', 'search', 'admin', 'moderate', 'calendar', 'mlist', 'login', 'logout', 'signup');

	public static function modSettings(&$actions)
	{
		global $context;
		$context['mp_general_handler'] = $actions['general'];
		$actions['general'] = 'MenuPro::general';
	}

	public static function general($return_config = false)
	{
		global $context, $sourcedir;
		if ($return_config)
			return call_user_func(call_helper($context['mp_general_handler'], true), true);
		call_helper($context['mp_general_handler']);
		$context['mp_settings_template'] = $context['sub_template'];
		require_once $sourcedir . '/MenuProAdmin.php';
		menuProAdmin();
	}

	public static function escape($value)
	{
		return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	// Fill keys missing from configurations saved by older versions, and drop malformed entries.
	public static function normalise($items)
	{
		if (!is_array($items))
			return array();
		$blank = self::blank();
		foreach ($items as $id => $item)
		{
			if ($id === '_rules')
				continue;
			if (!is_array($item) || !isset($item['title'], $item['url']) || !is_string($item['url']) || $item['url'] === '')
			{
				unset($items[$id]);
				continue;
			}
			$item += $blank;
			foreach (array('title', 'url', 'parent', 'before', 'audience', 'start', 'end', 'icon') as $field)
				$item[$field] = (string) $item[$field];
			$item['rank'] = (int) $item['rank'];
			$item['groups'] = is_array($item['groups']) ? array_map('intval', $item['groups']) : array();
			$item['enabled'] = !empty($item['enabled']);
			$item['newtab'] = !empty($item['newtab']);
			$items[$id] = $item;
		}
		if (isset($items['_rules']) && !is_array($items['_rules']))
			unset($items['_rules']);
		return $items;
	}

	public static function clearCache()
	{
		if (function_exists('cache_put_data'))
			cache_put_data(self::CACHE_KEY, null);
	}

	public static function credits()
	{
		global $context, $txt;
		loadLanguage('MenuPro');
		if (isset($txt['menupro_credits']))
			$context['copyrights']['mods'][] = sprintf($txt['menupro_credits'], self::VERSION);
	}

	// Score how closely a forum link matches the current request: every parameter must match.
	public static function matchScore($url, $get)
	{
		if ($url === '' || $url[0] !== '?')
			return 0;
		// The #anchor never reaches the server, so it can't count against a match.
		$url = explode('#', $url, 2)[0];
		$score = 0;
		foreach (preg_split('~[;&]~', substr($url, 1), -1, PREG_SPLIT_NO_EMPTY) as $pair)
		{
			$parts = explode('=', $pair, 2);
			$key = rawurldecode($parts[0]);
			$value = isset($parts[1]) ? rawurldecode($parts[1]) : '';
			if (!isset($get[$key]) || !is_scalar($get[$key]))
				return 0;
			// SMF normalises board and topic to integers, dropping any .start suffix.
			if (in_array($key, array('board', 'topic'), true) ? (int) $value !== (int) $get[$key] : $value !== (string) $get[$key])
				return 0;
			$score++;
		}
		return $score;
	}

	public static function blank()
	{
		return array('title' => '', 'url' => '', 'parent' => '', 'before' => '', 'rank' => 10,
			'audience' => 'all', 'groups' => array(), 'start' => '', 'end' => '', 'icon' => 'boards',
			'enabled' => true, 'newtab' => false);
	}

	public static function validUrl($url)
	{
		if ($url === '' || strlen($url) > 1500 || preg_match('~[\x00-\x20\x7f<>"\x27]|\\\\~', $url))
			return false;
		if ($url[0] === '?')
			return strlen($url) > 1;
		// Site-relative paths such as /gallery/ (but not //host, which would leave the site).
		if ($url[0] === '/')
			return !isset($url[1]) || $url[1] !== '/';
		return preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL)
			&& !isset(parse_url($url)['user']);
	}

	public static function externalKey($value)
	{
		return preg_match('!^external:(?:[a-zA-Z0-9_.~-]|%[0-9A-F]{2})+(?:/(?:[a-zA-Z0-9_.~-]|%[0-9A-F]{2})+){0,2}$!D', $value) === 1;
	}

	// Depth includes any native parent. A cycle also exceeds the depth limit.
	public static function validTree($items)
	{
		foreach ($items as $item)
		{
			$parent = $item['parent'];
			$depth = 1;
			while ($parent !== '')
			{
				if (++$depth + substr_count($parent, '/') > 3)
					return false;
				if (in_array($parent, self::NATIVE, true) || self::externalKey($parent))
					break;
				if (!isset($items[$parent]))
					return false;
				$parent = $items[$parent]['parent'];
			}
		}
		return true;
	}

	public static function visible($item, $user, $utc)
	{
		if (!$item['enabled'] || ($item['start'] !== '' && $utc < $item['start'])
			|| ($item['end'] !== '' && $utc >= $item['end']))
			return false;
		switch ($item['audience'])
		{
			case 'all': return true;
			case 'guests': return !empty($user['is_guest']);
			case 'members': return empty($user['is_guest']);
			case 'groups': return empty($user['is_guest']) && (bool) array_intersect($user['groups'], $item['groups']);
		}
		return false;
	}

	public static function ordered($items)
	{
		// Sort by rank, then stable item key, including on older PHP versions.
		uksort($items, function ($a, $b) use ($items) {
			return $items[$a]['rank'] === $items[$b]['rank'] ? strcmp($a, $b) : ($items[$a]['rank'] < $items[$b]['rank'] ? -1 : 1);
		});
		return $items;
	}

	public static function apply(&$buttons, $items, $user, $utc, $scripturl)
	{
		$children = array();
		foreach (self::ordered($items) as $id => $item)
			if (self::visible($item, $user, $utc))
			{
				$parent = $item['parent'];
				if (self::externalKey($parent))
				{
					$parent = substr($parent, 9);
					if (!isset($buttons[rawurldecode(explode('/', $parent)[0])]))
						continue;
				}
				$children[$parent][$id] = $item;
			}

		foreach ($children as $parent => $links)
		{
			if ($parent === '' || isset($items[$parent]))
				continue;
			$built = array();
			foreach ($links as $key => $child)
				$built[$key] = self::button($key, $child, $children, $scripturl);
			MenuProLayout::attach($buttons, $parent, $built);
		}

		$insert = array();
		foreach (isset($children['']) ? $children[''] : array() as $id => $item)
		{
			$before = self::externalKey($item['before']) ? rawurldecode(substr($item['before'], 9)) : $item['before'];
			$anchor = isset($buttons[$before]) ? $before : '';
			$insert[$anchor][$id] = self::button($id, $item, $children, $scripturl);
		}

		$result = array();
		foreach ($buttons as $id => $button)
		{
			if (isset($insert[$id]))
				$result += $insert[$id];
			$result[$id] = $button;
		}
		$buttons = isset($insert['']) ? $result + $insert[''] : $result;
	}

	private static function button($id, $item, $children, $scripturl)
	{
		$url = $item['url'][0] === '?' ? $scripturl . $item['url'] : $item['url'];
		$button = array('title' => self::escape($item['title']), 'href' => self::escape($url),
			'icon' => $item['icon'] === 'none' ? '' : '<span class="main_icons ' . self::escape($item['icon']) . '"></span>',
			'show' => true, 'active_button' => false, 'sub_buttons' => array());
		if ($item['newtab'])
			$button['target'] = '_blank';
		if (isset($children[$id]))
			foreach ($children[$id] as $key => $child)
				$button['sub_buttons'][$key] = self::button($key, $child, $children, $scripturl);
		return $button;
	}

	// The published menu is read on every page, so keep it in the forum cache between publications.
	public static function live()
	{
		global $smcFunc;
		$items = function_exists('cache_get_data') ? cache_get_data(self::CACHE_KEY, 3600) : null;
		if (!is_array($items))
		{
			$request = $smcFunc['db_query']('', 'SELECT live FROM {db_prefix}menupro WHERE id = 1', array());
			$row = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			$items = self::normalise($row ? json_decode($row[0], true) : array());
			if (function_exists('cache_put_data'))
				cache_put_data(self::CACHE_KEY, $items, 3600);
		}
		return $items;
	}

	/** The unpublished draft, for an administrator's preview. Never cached. */
	public static function draft()
	{
		global $smcFunc;
		$request = $smcFunc['db_query']('', 'SELECT draft FROM {db_prefix}menupro WHERE id = 1', array());
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		return self::normalise($row ? json_decode($row[0], true) : array());
	}

	public static function previewing()
	{
		return !empty($_SESSION['mp_preview']) && allowedTo('admin_forum');
	}

	public static function captureButtons(&$buttons)
	{
		global $context;
		if (allowedTo('admin_forum'))
			// Keep the reference until all menu-button callbacks have finished.
			$context['mp_registered_buttons'] = &$buttons;
	}

	public static function themeContext()
	{
		global $context, $scripturl, $smcFunc, $user_info;
		if (!isset($context['menu_buttons']) || !is_array($context['menu_buttons']))
			return;
		$buttons = &$context['menu_buttons'];
		$action = '';
		foreach ($buttons as $key => $button)
			if (!empty($button['active_button']))
			{
				$action = (string) $key;
				break;
			}
		if (allowedTo('admin_forum'))
		{
			if (isset($context['mp_registered_buttons']))
			{
				// Keep labels and keys only, so a cache hit can reuse discovery.
				$_SESSION['mp_registered_catalogue'] = MenuProLayout::catalogue($context['mp_registered_buttons']);
				unset($context['mp_registered_buttons']);
			}
			$registered = isset($_SESSION['mp_registered_catalogue']) ? $_SESSION['mp_registered_catalogue'] : array();
			$context['mp_catalogue'] = MenuProLayout::catalogue($buttons) + $registered;
		}
		$preview = self::previewing();
		$items = $preview ? self::draft() : self::live();
		$rules = isset($items['_rules']) ? $items['_rules'] : array();
		unset($items['_rules']);
		if (!empty($items) && self::validTree($items))
			self::apply($context['menu_buttons'], $items, $user_info, gmdate('Y-m-d\TH:i'), $scripturl);
		if (isset($context['mp_catalogue']) && $items)
			$context['mp_catalogue'] += MenuProLayout::catalogue($buttons);
		$original = $action;
		if ($rules)
			MenuProLayout::arrange($buttons, $rules, $action);
		// Highlight the tab holding a custom link to this page when SMF found no tab of its own.
		if ($items && ($action === '' || $action === 'home'))
		{
			$best = 0;
			foreach ($items as $id => $item)
				if (($score = self::matchScore($item['url'], $_GET)) > $best && ($top = MenuProLayout::topLevelOf($buttons, $id)) !== null)
				{
					$best = $score;
					$action = $top;
				}
		}
		if ($action !== $original && isset($buttons[$action]))
		{
			foreach ($buttons as $key => $button)
				if (!empty($button['active_button']))
					$buttons[$key]['active_button'] = false;
			$buttons[$action]['active_button'] = true;
		}
		// While previewing, a first tab says so and leads back out.
		if ($preview)
		{
			global $txt;
			loadLanguage('MenuPro');
			$buttons = array('mp_preview' => array('title' => self::escape($txt['mp_preview_exit']),
				'href' => self::escape($scripturl . '?action=admin;area=modsettings;sa=general;mp_preview=0;' . $context['session_var'] . '=' . $context['session_id']),
				'icon' => '<span class="main_icons warning"></span>', 'show' => true, 'active_button' => false, 'sub_buttons' => array())) + $buttons;
		}
	}
}
