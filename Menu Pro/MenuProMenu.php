<?php
/**
 * MenuPro: turns SMF's menu into the published one. Only loaded when a menu has been published, or for the editor.
 *
 * Every entry has an id: for a link of your own its key (mp_...), for one of SMF's or a mod's the path it was
 * registered at (admin, admin/errorlog). The id stays the same wherever the entry is moved to.
 *
 * A compiled menu has: i, the links of your own; r, changes to existing entries; l, the order of the entries
 * under each parent that was rearranged; m, moves made with versions before 1.3.0.
 */
if (!defined('SMF'))
	die('No direct access.');

class MenuProMenu
{
	const DEPTH = 3;

	/** @var array id => button, without its sub buttons */
	public $nodes = array();
	/** @var array parent id => list of ids; '' is the bar itself */
	public $kids = array('' => array());
	/** @var array id => key of the tab it ended up under */
	public $tops = array();

	public static function escape($value)
	{
		return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	/** Puts the menu on the page for this visitor, with the right tab lit. */
	public static function show(&$buttons, $menu)
	{
		global $user_info;
		$active = '';
		foreach ($buttons as $key => $button)
			if (!empty($button['active_button']))
			{
				$active = (string) $key;
				break;
			}
		$self = new self($buttons, $menu, $user_info, gmdate('Y-m-d\TH:i'));
		$buttons = $self->tree();

		$top = isset($self->tops[rawurlencode($active)]) ? $self->tops[rawurlencode($active)] : '';
		// A page that has no tab of its own lights the tab with a link to it.
		if ($active === '' || $active === 'home')
		{
			$best = 0;
			foreach ($menu['i'] as $id => $item)
				if (isset($self->tops[$id]) && ($score = self::matchScore($item['url'] ?? '', $_GET)) > $best)
				{
					$best = $score;
					$top = $self->tops[$id];
				}
		}
		foreach ($buttons as $key => $button)
			$buttons[$key]['active_button'] = (string) $key === (string) $top;
	}

	/** Score how closely a forum link matches the current request: every parameter must match. */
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
			$value = isset($parts[1]) ? urldecode($parts[1]) : '';
			if (!isset($get[$key]) || !is_scalar($get[$key]))
				return 0;
			// SMF normalises board and topic to integers, dropping any .start suffix, and escapes the rest.
			if (in_array($key, array('board', 'topic'), true) ? (int) $value !== (int) $get[$key] : $value !== htmlspecialchars_decode((string) $get[$key], ENT_QUOTES))
				return 0;
			$score++;
		}
		return $score;
	}

	/** @param bool $all For the editor: leave nothing out, but mark what would be. */
	public function __construct($buttons, $menu, $user, $utc, $all = false)
	{
		$this->all = $all;
		$this->rules = $menu['r'] ?? array();
		$this->user = $user;
		$this->language = $user['language'] ?? '';
		$this->flatten($buttons);
		if (!empty($menu['i']))
			$this->addLinks($menu['i'], $utc);
		foreach ($menu['m'] ?? array() as $move)
			$this->move($move[0], $move[1], $move[2]);
		if (!empty($menu['l']))
			$this->arrange($menu['l']);
	}

	private $all, $rules, $user, $language, $done;

	private function flatten($buttons, $parent = '', $depth = 1)
	{
		foreach ($buttons as $key => $button)
		{
			if ((string) $key === '' || !is_array($button))
				continue;
			$id = ($parent === '' ? '' : $parent . '/') . rawurlencode((string) $key);
			$sub = !empty($button['sub_buttons']) ? $button['sub_buttons'] : array();
			$button['sub_buttons'] = array();
			$this->nodes[$id] = array('_key' => (string) $key) + $button;
			$this->kids[$parent][] = $id;
			if ($sub && $depth < self::DEPTH)
				$this->flatten($sub, $id, $depth + 1);
		}
	}

	/** May this visitor see it? */
	private function audience($item)
	{
		switch ($item['audience'] ?? 'all')
		{
			case 'all': return true;
			case 'guests': return !empty($this->user['is_guest']);
			case 'members': return empty($this->user['is_guest']);
			case 'groups': return empty($this->user['is_guest']) && (bool) array_intersect(array_map('intval', $this->user['groups']), $item['groups'] ?? array());
		}
		return false;
	}

	private function addLinks($items, $utc)
	{
		global $scripturl;
		$under = array();
		foreach ($items as $id => $item)
		{
			$on = empty($item['off']) && (empty($item['start']) || $utc >= $item['start']) && (empty($item['end']) || $utc < $item['end']) && $this->audience($item);
			if (!$on && !$this->all)
				continue;
			$url = $item['url'] ?? '';
			$node = array('_key' => $id, '_own' => true, 'title' => $this->title($item), 'href' => self::escape($url !== '' && $url[0] === '?' ? $scripturl . $url : $url),
				'icon' => self::icon($item['icon'] ?? 'boards'), 'show' => true, 'active_button' => false, 'sub_buttons' => array());
			if ($url === '')
				$node['_heading'] = true;
			if (!empty($item['newtab']))
				$node['target'] = '_blank';
			$under[$item['parent'] ?? ''][$id] = array($node, $item['before'] ?? '');
		}
		// Parents first, whatever order they were made in.
		$queue = array_merge(array(''), array_keys($this->nodes));
		$before = array();
		while ($queue)
		{
			$parent = array_shift($queue);
			foreach ($under[$parent] ?? array() as $id => $entry)
			{
				$this->nodes[$id] = $entry[0];
				if ($parent === '' && $entry[1] !== '' && ($at = array_search($entry[1], $this->kids[''], true)) !== false)
					array_splice($this->kids[''], $at, 0, array($id));
				else
					$this->kids[$parent][] = $id;
				$queue[] = $id;
			}
			unset($under[$parent]);
		}
	}

	private function title($item)
	{
		return self::escape($item['titles'][$this->language] ?? $item['title']);
	}

	/** One of SMF's icons, an emoji of your own (e:...), or none. */
	public static function icon($icon)
	{
		if ($icon === 'none' || $icon === '')
			return '';
		if (strpos($icon, 'e:') === 0)
			return '<span aria-hidden="true" style="margin-right: .3em">' . self::escape(substr($icon, 2)) . '</span>';
		return '<span class="main_icons ' . self::escape($icon) . '"></span>';
	}

	public function parentOf($id)
	{
		foreach ($this->kids as $parent => $list)
			if (in_array((string) $id, array_map('strval', $list), true))
				return (string) $parent;
		return null;
	}

	public function depth($id)
	{
		for ($depth = 0; $id !== '' && $id !== null && $depth < 20; $depth++)
			$id = $this->parentOf($id);
		return $depth;
	}

	public function height($id, $level = 0)
	{
		$height = 0;
		if ($level < 20)
			foreach ($this->kids[$id] ?? array() as $kid)
				$height = max($height, $this->height($kid, $level + 1));
		return $height + 1;
	}

	/** Is $id the same as, or somewhere under, $branch? */
	public function within($id, $branch)
	{
		for ($i = 0; $id !== '' && $id !== null && $i < 20; $i++)
		{
			if ((string) $id === (string) $branch)
				return true;
			$id = $this->parentOf($id);
		}
		return false;
	}

	/** Moves an entry with everything under it. False, and nothing changed, if it can't go there. */
	public function move($id, $where, $target)
	{
		if (!isset($this->nodes[$id]) || !isset($this->nodes[$target]) || $this->within($target, $id))
			return false;
		$to = $where === 'inside' ? $target : $this->parentOf($target);
		$from = $this->parentOf($id);
		if ($to === null || $from === null || $this->depth($to) + $this->height($id) > self::DEPTH)
			return false;
		$this->kids[$from] = array_values(array_diff($this->kids[$from], array($id)));
		$list = $this->kids[$to] ?? array();
		$at = $where === 'inside' ? count($list) : array_search($target, $list, true) + ($where === 'after' ? 1 : 0);
		array_splice($list, $at, 0, array($id));
		$this->kids[$to] = $list;
		return true;
	}

	/**
	 * Puts entries where the published order has them. What this visitor doesn't have is passed over, and an entry
	 * that is new since then (from a mod installed later) stays next to the one it followed.
	 */
	private function arrange($layout)
	{
		$claimed = array();
		foreach ($layout as $parent => $list)
			if ((string) $parent === '' || isset($this->nodes[$parent]))
				foreach ($list as $id)
					if (isset($this->nodes[$id]))
						$claimed[$id] = (string) $parent;
		$old = $this->kids;
		foreach ($this->kids as $parent => $list)
			$this->kids[$parent] = array_values(array_filter($list, function ($id) use ($claimed, $parent) { return !isset($claimed[$id]) || $claimed[$id] === (string) $parent; }));
		foreach ($layout as $parent => $list)
		{
			if ((string) $parent !== '' && !isset($this->nodes[$parent]))
				continue;
			$placed = array_values(array_filter($list, function ($id) use ($claimed, $parent) { return isset($claimed[$id]) && $claimed[$id] === (string) $parent; }));
			$previous = null;
			foreach ($old[$parent] ?? array() as $id)
			{
				if (isset($claimed[$id]) && $claimed[$id] !== (string) $parent)
					continue;
				if (!in_array($id, $placed, true))
					array_splice($placed, $previous === null ? 0 : array_search($previous, $placed, true) + 1, 0, array($id));
				$previous = $id;
			}
			$this->kids[$parent] = $placed;
		}
	}

	/** The nested buttons that SMF's theme expects. */
	public function tree()
	{
		$this->done = array();
		$tree = $this->branch('', 1, null);
		// A visitor who lacks part of the menu can leave two entries inside each other; bring those back to the bar.
		foreach ($this->nodes as $id => $node)
			if (!isset($this->done[$id]) && !$this->all && $this->lost($id))
			{
				$this->kids['~'] = array($id);
				$tree += $this->branch('~', 1, null);
			}
		return $tree;
	}

	private function lost($id)
	{
		for ($i = 0; $i < 20; $i++)
		{
			$id = $this->parentOf($id);
			if ($id === '' || $id === null || $id === '~' || isset($this->done[$id]))
				return false;
		}
		return true;
	}

	private function branch($parent, $depth, $top)
	{
		$result = array();
		foreach ($this->kids[$parent] ?? array() as $id)
		{
			if (isset($this->done[$id]))
				continue;
			$this->done[$id] = true;
			$node = $this->nodes[$id];
			$rule = $this->rules[$id] ?? array();
			$node['_id'] = (string) $id;
			if ($rule)
			{
				if (!$this->all && (!empty($rule['hidden']) || !$this->audience($rule)))
				{
					$this->skip($id);
					continue;
				}
				if (isset($rule['title']))
					$node['title'] = $this->title($rule);
				if (isset($rule['icon']))
					$node['icon'] = self::icon($rule['icon']);
			}
			$key = $node['_key'];
			if (isset($result[$key]))
				$key = strtr((string) $id, '/', '_');
			$tab = $top === null ? $key : $top;
			$this->tops[$id] = $tab;
			$sub = $this->branch($id, $depth + 1, $tab);
			if ($depth < self::DEPTH)
				$node['sub_buttons'] = $sub;
			if (!empty($node['_heading']) && !$this->all)
			{
				// A heading opens the first thing under it, and has no use without one.
				$first = reset($sub);
				if (!$first)
				{
					unset($this->tops[$id]);
					continue;
				}
				$node['href'] = $first['href'];
				if (isset($first['target']))
					$node['target'] = $first['target'];
			}
			// A submenu entry promoted to the bar needs what the bar's template expects.
			if ($depth === 1)
				$node += array('icon' => '<span class="main_icons boards"></span>', 'active_button' => false);
			$result[$key] = $node;
			// Themes show three levels; anything deeper follows its parent instead of getting lost.
			if ($depth >= self::DEPTH)
				$result += $sub;
		}
		return $result;
	}

	private function skip($id)
	{
		foreach ($this->kids[$id] ?? array() as $kid)
			if (!isset($this->done[$kid]))
			{
				$this->done[$kid] = true;
				$this->skip($kid);
			}
	}
}
