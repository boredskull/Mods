<?php
if (!defined('SMF'))
	die('No direct access.');

class MenuProLayout
{
	// Paths identify the original supplier and position, even after the item moves.
	public static function catalogue($buttons, $prefix = '', $label = '')
	{
		$list = array();
		foreach ($buttons as $key => $button)
		{
			if ((string) $key === '' || !is_array($button))
				continue;
			$id = $prefix . rawurlencode((string) $key);
			$name = isset($button['title']) ? trim(html_entity_decode(strip_tags($button['title']), ENT_QUOTES, 'UTF-8')) : '';
			$title = $label . ($name === '' ? $key : $name);
			$list[$id] = $title;
			if (!empty($button['sub_buttons']) && substr_count($id, '/') < 2)
				$list += self::catalogue($button['sub_buttons'], $id . '/', $title . ' › ');
		}
		return $list;
	}

	private static function &siblings(&$buttons, $keys)
	{
		$cursor = &$buttons;
		foreach ($keys as $key)
		{
			if (!isset($cursor[$key]['sub_buttons']))
				$cursor[$key]['sub_buttons'] = array();
			$cursor = &$cursor[$key]['sub_buttons'];
		}
		return $cursor;
	}

	private static function height($node)
	{
		$height = 1;
		foreach (empty($node['sub_buttons']) ? array() : $node['sub_buttons'] as $child)
			$height = max($height, 1 + self::height($child));
		return $height;
	}

	// Apply rules only to nodes already emitted by SMF for this visitor.
	public static function arrange(&$buttons, $rules, &$action, $strict = false)
	{
		$paths = array();
		foreach (self::catalogue($buttons) as $id => $title)
			$paths[$id] = array_map('rawurldecode', explode('/', $id));
		foreach ($rules as $id => $rule)
		{
			if (empty($rule['move']) || !isset($paths[$id], $paths[$rule['target']]))
				continue;
			$from = $paths[$id];
			$target = $paths[$rule['target']];
			if (array_slice($target, 0, count($from)) === $from)
			{
				if ($strict) return false;
				continue;
			}
			$to = $target;
			$anchor = end($target);
			if ($rule['move'] !== 'inside')
				array_pop($to);
			$oldParent = $from;
			$key = array_pop($oldParent);
			$source = &self::siblings($buttons, $oldParent);
			$node = $source[$key];
			$new = &self::siblings($buttons, $to);
			if (count($to) + self::height($node) > 3 || ($oldParent !== $to && isset($new[$key])))
			{
				if ($strict) return false;
				continue;
			}
			unset($source[$key]);
			// A dropdown promoted to the main bar needs the top-level template fields.
			if (!$to)
				$node += array('icon' => '<span class="main_icons boards"></span>', 'active_button' => false);
			$placed = array();
			foreach ($new as $sibling => $button)
			{
				if ($rule['move'] === 'before' && (string) $sibling === (string) $anchor)
					$placed[$key] = $node;
				$placed[$sibling] = $button;
				if ($rule['move'] === 'after' && (string) $sibling === (string) $anchor)
					$placed[$key] = $node;
			}
			if ($rule['move'] === 'inside')
				$placed[$key] = $node;
			$new = $placed;
			foreach ($paths as &$path)
				if (array_slice($path, 0, count($from)) === $from)
					$path = array_merge($to, array($key), array_slice($path, count($from)));
			unset($path, $source, $new);
		}
		if (isset($paths[rawurlencode($action)]))
			$action = $paths[rawurlencode($action)][0];
		foreach ($rules as $id => $rule)
		{
			if (empty($rule['state']) || !isset($paths[$id]))
				continue;
			$path = $paths[$id];
			$key = array_pop($path);
			// An earlier removal can already have removed the whole branch.
			$cursor = &$buttons;
			foreach ($path as $part)
			{
				if (!isset($cursor[$part]['sub_buttons']))
					continue 2;
				$cursor = &$cursor[$part]['sub_buttons'];
			}
			unset($cursor[$key], $cursor);
		}
		return true;
	}

	// Return the top-level key whose branch contains $key, or null when it is not in the menu.
	public static function topLevelOf($buttons, $key)
	{
		foreach ($buttons as $top => $button)
			if ((string) $top === (string) $key || (!empty($button['sub_buttons']) && self::contains($button['sub_buttons'], $key)))
				return (string) $top;
		return null;
	}

	private static function contains($buttons, $key)
	{
		foreach ($buttons as $id => $button)
			if ((string) $id === (string) $key || (!empty($button['sub_buttons']) && self::contains($button['sub_buttons'], $key)))
				return true;
		return false;
	}

	public static function attach(&$buttons, $path, $links)
	{
		$cursor = &$buttons;
		foreach (array_map('rawurldecode', explode('/', $path)) as $key)
		{
			if (!isset($cursor[$key]))
				return;
			if (!isset($cursor[$key]['sub_buttons']))
				$cursor[$key]['sub_buttons'] = array();
			$cursor = &$cursor[$key]['sub_buttons'];
		}
		$cursor += $links;
	}
}
