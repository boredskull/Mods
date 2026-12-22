<?php
/**
 * MenuPro: how menus are kept. Loaded by the editor, the preview and the installer.
 *
 * A draft is a list of links by id, with next to them: _rules, changes to existing entries; _layout, the order under
 * each parent that was rearranged; _moves, from versions before 1.3.0 and replaced by a _layout at the next move.
 */
if (!defined('SMF'))
	die('No direct access.');

class MenuProStore
{
	const FORMAT = 2;

	public static function blank()
	{
		return array('title' => '', 'titles' => array(), 'url' => '', 'parent' => '', 'before' => '', 'rank' => 10, 'audience' => 'all', 'groups' => array(),
			'start' => '', 'end' => '', 'icon' => 'boards', 'enabled' => true, 'newtab' => false);
	}

	/** Emoji kept or posted as codes (a database without utf8mb4) back to real ones. */
	public static function emoji($text)
	{
		return preg_replace_callback('~&#(\d{4,7});~', function ($m) { return html_entity_decode($m[0], ENT_QUOTES, 'UTF-8'); }, (string) $text);
	}

	/** Letters and digits only for emoji and accents, so that any database can hold it. */
	public static function encode($draft)
	{
		return json_encode((object) $draft);
	}

	public static function isId($id)
	{
		return is_string($id) && strlen($id) <= 300 && preg_match('!^(?:[a-zA-Z0-9_.~-]|%[0-9A-F]{2})+(?:/(?:[a-zA-Z0-9_.~-]|%[0-9A-F]{2})+){0,2}$!D', $id) === 1;
	}

	/** The id of an entry from how versions before 1.3.0 wrote it: external:path, or the path of a link of your own. */
	public static function id($value, $items)
	{
		$value = strpos((string) $value, 'external:') === 0 ? substr($value, 9) : (string) $value;
		$last = substr((string) strrchr('/' . $value, '/'), 1);
		return isset($items[$last]) ? $last : $value;
	}

	/** Any draft, from any version, completed and in today's format. */
	public static function normalise($draft)
	{
		if (!is_array($draft))
			$draft = array();
		$old = ($draft['_v'] ?? 1) < self::FORMAT;
		$rules = is_array($draft['_rules'] ?? null) ? $draft['_rules'] : array();
		$moves = is_array($draft['_moves'] ?? null) ? $draft['_moves'] : array();
		$layout = is_array($draft['_layout'] ?? null) ? $draft['_layout'] : array();
		unset($draft['_rules'], $draft['_moves'], $draft['_layout'], $draft['_v']);
		$items = array();
		foreach ($draft as $id => $item)
			if (is_array($item) && isset($item['title']) && is_scalar($item['title']) && preg_match('~^[A-Za-z0-9_]{1,40}$~D', (string) $id))
				$items[(string) $id] = $item;
		foreach ($items as $id => $item)
		{
			$item += self::blank();
			foreach (array('title', 'url', 'parent', 'before', 'audience', 'start', 'end', 'icon') as $field)
				$item[$field] = is_scalar($item[$field]) ? (string) $item[$field] : '';
			$item['title'] = self::emoji($item['title']);
			$item['parent'] = self::id($item['parent'], $items);
			$item['before'] = self::id($item['before'], $items);
			$item['rank'] = (int) $item['rank'];
			$item['groups'] = is_array($item['groups']) ? array_values(array_map('intval', $item['groups'])) : array();
			$item['titles'] = is_array($item['titles']) ? $item['titles'] : array();
			$item['enabled'] = !empty($item['enabled']);
			$item['newtab'] = !empty($item['newtab']);
			$items[$id] = array_intersect_key($item, self::blank());
		}
		$order = array_flip(array_keys($items));
		uksort($items, function ($a, $b) use ($items, $order, $old) {
			// Links with the same number used to be sorted by their random key. Keep the order those menus had.
			return $items[$a]['rank'] <=> $items[$b]['rank'] ?: ($old ? strcmp($a, $b) : $order[$a] <=> $order[$b]);
		});
		$rank = 0;
		foreach ($items as $id => $item)
			$items[$id]['rank'] = $rank += 10;

		$clean = array();
		foreach ($rules as $source => $rule)
		{
			if (!is_array($rule))
				continue;
			if (!empty($rule['move']) && isset($rule['target']))
				$moves[] = array(self::id($source, $items), $rule['move'], self::id($rule['target'], $items));
			$id = self::id($source, $items);
			$new = array_intersect_key($rule, array('hidden' => 1, 'title' => 1, 'titles' => 1, 'icon' => 1, 'audience' => 1, 'groups' => 1));
			if (!empty($rule['state']))
				$new['hidden'] = 1;
			if ($new && isset($items[$id]))
				$items[$id]['enabled'] = $items[$id]['enabled'] && empty($new['hidden']);
			elseif ($new)
				$clean[$id] = $new;
		}
		$draft = $items;
		$draft['_v'] = self::FORMAT;
		foreach (array('_rules' => $clean, '_moves' => array_values($moves), '_layout' => $layout) as $key => $value)
			if ($value)
				$draft[$key] = $value;
		return $draft;
	}

	public static function links($draft)
	{
		return array_filter($draft, function ($key) { return strpos((string) $key, '_') !== 0; }, ARRAY_FILTER_USE_KEY);
	}

	/** What the forum needs to show a menu, and nothing else. */
	public static function compile($draft)
	{
		global $scripturl;
		$links = array();
		foreach (self::links($draft) as $id => $item)
		{
			// A full address on this forum is a forum link too, so that its tab lights up.
			if (strpos($item['url'], $scripturl . '?') === 0)
				$item['url'] = substr($item['url'], strlen($scripturl));
			if (!$item['enabled'])
				$item['off'] = 1;
			unset($item['rank'], $item['enabled']);
			if ($item['audience'] === 'all')
				unset($item['audience']);
			$links[$id] = array('title' => $item['title']) + array_filter($item, function ($value) { return $value !== '' && $value !== array() && $value !== false; });
		}
		return array('i' => $links, 'r' => $draft['_rules'] ?? array(), 'm' => $draft['_moves'] ?? array(), 'l' => $draft['_layout'] ?? array());
	}

	/** Nothing at all to change? Then the forum needn't look at it. */
	public static function live($draft)
	{
		$menu = self::compile($draft);
		return array_filter($menu) ? json_encode($menu) : '';
	}

	public static function draft()
	{
		global $smcFunc;
		$request = $smcFunc['db_query']('', 'SELECT draft FROM {db_prefix}menupro WHERE id = 1', array());
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		return self::normalise($row ? json_decode($row[0], true) : array());
	}

	/** Remembers a publication; the newest ten are kept. */
	public static function remember($json, $when, $member)
	{
		global $smcFunc;
		$smcFunc['db_insert']('', '{db_prefix}menupro_history', array('published_at' => 'int', 'id_member' => 'int', 'menu' => 'string'), array((int) $when, (int) $member, $json), array('id_history'));
		$request = $smcFunc['db_query']('', 'SELECT id_history FROM {db_prefix}menupro_history ORDER BY id_history DESC LIMIT 1 OFFSET 10', array());
		if ($row = $smcFunc['db_fetch_row']($request))
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}menupro_history WHERE id_history <= {int:id}', array('id' => (int) $row[0]));
		$smcFunc['db_free_result']($request);
	}
}
