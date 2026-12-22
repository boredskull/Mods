<?php
// SPDX-License-Identifier: ISC
if (!defined('SMF'))
	exit;

/**
 * Importer for the Pretty URLs mod (Customization Site mod 636) and for
 * hand-made mapping lists. Board aliases live in the bsf_aliases setting;
 * topic slugs live in {db_prefix}bsf_legacy_topics and are resolved to the
 * topic ID, after which SMF loads the topic and the mod redirects (301) to
 * the current friendly URL.
 */
class BsfImport
{
	const BATCH = 500;
	const ACTION = '~^[a-z0-9][a-z0-9_.-]{0,63}$~D';

	private static function realPrefix()
	{
		global $db_prefix;
		return preg_match('~^(`?)(.+?)\1\.(.*?)$~', $db_prefix, $m) ? $m[3] : $db_prefix;
	}

	public static function tableExists($name)
	{
		global $smcFunc;
		db_extend('extra');
		$full = strtolower(self::realPrefix() . $name);
		foreach ((array) $smcFunc['db_list_tables'](false, self::realPrefix() . $name) as $table)
			if (strtolower($table) === $full)
				return true;
		return false;
	}

	private static function columns($table)
	{
		global $smcFunc;
		db_extend('packages');
		return array_map('strtolower', (array) $smcFunc['db_list_columns']('{db_prefix}' . $table, false));
	}

	/** Which Pretty URLs topic sources exist on this forum, with row counts. */
	public static function topicSources()
	{
		$sources = array();
		if (self::tableExists('pretty_topic_urls'))
		{
			$cols = self::columns('pretty_topic_urls');
			if (in_array('id_topic', $cols, true) && in_array('pretty_url', $cols, true))
				$sources['table'] = self::count('SELECT COUNT(*) FROM {db_prefix}pretty_topic_urls WHERE pretty_url != {string:empty}');
		}
		if (in_array('pretty_url', self::columns('topics'), true))
			$sources['column'] = self::count('SELECT COUNT(*) FROM {db_prefix}topics WHERE pretty_url IS NOT NULL AND pretty_url != {string:empty}');
		return $sources;
	}

	private static function count($sql, $params = array())
	{
		global $smcFunc;
		$request = $smcFunc['db_query']('', $sql, $params + array('empty' => ''));
		list($n) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		return (int) $n;
	}

	/**
	 * Imports one batch. Returns array(processed rows read, imported, skipped).
	 * Re-running is safe: existing rows and their hit counters are kept.
	 */
	public static function topicBatch($source, $offset)
	{
		global $smcFunc;
		if ($source === 'table')
			$sql = '
				SELECT p.id_topic, p.pretty_url, t.id_board
				FROM {db_prefix}pretty_topic_urls AS p
					INNER JOIN {db_prefix}topics AS t ON (t.id_topic = p.id_topic)
				WHERE p.pretty_url != {string:empty}
				ORDER BY p.id_topic, p.pretty_url
				LIMIT {int:offset}, {int:limit}';
		elseif ($source === 'column')
			$sql = '
				SELECT t.id_topic, t.pretty_url, t.id_board
				FROM {db_prefix}topics AS t
				WHERE t.pretty_url IS NOT NULL AND t.pretty_url != {string:empty}
				ORDER BY t.id_topic
				LIMIT {int:offset}, {int:limit}';
		else
			return array(0, 0, 0);

		$request = $smcFunc['db_query']('', $sql, array('empty' => '', 'offset' => (int) $offset, 'limit' => self::BATCH));
		$rows = array();
		$read = $skipped = 0;
		while ($row = $smcFunc['db_fetch_row']($request))
		{
			$read++;
			$slug = BsfUrls::legacySlug($row[1]);
			if ($slug === null)
			{
				$skipped++;
				continue;
			}
			$rows[$slug . '|' . $row[0]] = array($slug, (int) $row[0], (int) $row[2], 0, 0);
		}
		$smcFunc['db_free_result']($request);
		self::insert(array_values($rows));
		return array($read, count($rows), $skipped);
	}

	private static function insert(array $rows)
	{
		global $smcFunc;
		if (!$rows)
			return;
		$smcFunc['db_insert']('ignore',
			'{db_prefix}bsf_legacy_topics',
			array('slug' => 'string-191', 'id_topic' => 'int', 'id_board' => 'int', 'hits' => 'int', 'last_hit' => 'int'),
			$rows,
			array('slug', 'id_topic')
		);
	}

	public static function refreshCount()
	{
		$n = self::tableExists('bsf_legacy_topics') ? self::count('SELECT COUNT(*) FROM {db_prefix}bsf_legacy_topics') : 0;
		updateSettings(array('bsf_legacy_count' => $n));
		return $n;
	}

	public static function clearTopics()
	{
		global $smcFunc;
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsf_legacy_topics', array());
		updateSettings(array('bsf_legacy_count' => 0));
	}

	public static function stats()
	{
		global $smcFunc;
		$stats = array('count' => 0, 'hits' => 0, 'last' => 0, 'top' => array());
		if (!self::tableExists('bsf_legacy_topics'))
			return $stats;
		$request = $smcFunc['db_query']('', 'SELECT COUNT(*), COALESCE(SUM(hits), 0), COALESCE(MAX(last_hit), 0) FROM {db_prefix}bsf_legacy_topics', array());
		list($stats['count'], $stats['hits'], $stats['last']) = array_map('intval', $smcFunc['db_fetch_row']($request));
		$smcFunc['db_free_result']($request);
		$request = $smcFunc['db_query']('', '
			SELECT l.slug, l.id_topic, l.hits, l.last_hit, m.subject
			FROM {db_prefix}bsf_legacy_topics AS l
				LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = l.id_topic)
				LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE l.hits > {int:zero}
			ORDER BY l.hits DESC, l.last_hit DESC
			LIMIT 10',
			array('zero' => 0)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$stats['top'][] = $row;
		$smcFunc['db_free_result']($request);
		return $stats;
	}

	/**
	 * Board aliases from Pretty URLs settings (pretty_board_lookup is slug => id,
	 * pretty_board_urls is id => slug). Returns preview rows with a status.
	 */
	public static function boardPreview($settings, $boards, &$issues, &$hasSource)
	{
		$known = BsfUrls::aliases();
		$candidates = array();
		$issues = array();
		$hasSource = false;
		foreach (array('pretty_board_lookup', 'pretty_board_urls') as $source)
		{
			if (!array_key_exists($source, $settings))
				continue;
			$hasSource = true;
			$raw = $settings[$source];
			if ($raw === '')
				continue;
			$values = null;
			if (is_array($raw))
				$values = $raw;
			elseif (is_string($raw) && strlen($raw) <= 4194304)
			{
				$values = json_decode($raw, true);
				if (!is_array($values) && substr($raw, 0, 2) === 'a:')
					$values = @unserialize($raw, array('allowed_classes' => false));
			}
			if (!is_array($values))
			{
				$issues[$source] = true;
				continue;
			}
			foreach ($values as $key => $value)
			{
				if (!is_int($value) && !is_string($value))
				{
					$issues[$source] = true;
					continue;
				}
				list($path, $id) = $source === 'pretty_board_lookup' ? array($key, $value) : array($value, $key);
				// Pretty URLs keeps apostrophes as \x12 and prints them as '.
				$path = strtolower(str_replace("\x12", "'", trim((string) $path, '/')));
				$candidates[$path][(string) (int) $id] = true;
			}
		}
		$rows = array();
		foreach ($candidates as $path => $ids)
		{
			$path = (string) $path;
			$id = (int) key($ids);
			$rows[] = array('path' => $path, 'id' => $id, 'target' => $boards[$id] ?? '', 'status' => self::aliasStatus($path, $id, $boards, $known, count($ids)));
		}
		return $rows;
	}

	public static function aliasStatus($path, $id, $boards, $known, $idCount = 1)
	{
		global $boarddir;
		if (!preg_match(BsfUrls::ALIAS, $path) || isset(BsfUrls::names()[$path]) || in_array($path, array('profile', 'index.php'), true)
			|| isset(BsfUrls::legacyActions()[$path]) || file_exists($boarddir . '/' . $path))
			return 'reserved';
		if ($idCount !== 1 || (isset($known[$path]) && (int) $known[$path] !== (int) $id))
			return 'conflict';
		if (!isset($boards[$id]))
			return 'missing';
		return isset($known[$path]) ? 'imported' : 'ready';
	}

	/**
	 * Manual mappings, one per line:
	 *   board, old-path, 12
	 *   topic, old-path/old-topic-slug, 345
	 *   action, recent            (old action path, redirects to the action)
	 * Commas, tabs, semicolons, "=" or "=>" may separate fields. # starts a comment.
	 * Returns array(aliases to add, topic rows to add, list of rejected line numbers).
	 */
	public static function parseManual($text, $boards)
	{
		global $smcFunc;
		$known = BsfUrls::aliases();
		$aliases = $topics = $rejected = $actions = array();
		$lines = preg_split('~\r\n|\r|\n~', (string) $text);
		foreach (array_slice($lines, 0, 20000) as $n => $line)
		{
			$line = trim(preg_replace('~\s+#.*$|^#.*$~', '', $line));
			if ($line === '')
				continue;
			$parts = array_map('trim', preg_split('~\s*(?:=>|[,;\t=])\s*~', $line));
			if (count($parts) === 2 && strtolower($parts[0]) === 'action')
			{
				$action = strtolower(trim(parse_url($parts[1], PHP_URL_PATH) ?? $parts[1], '/'));
				if (preg_match(self::ACTION, $action) && !isset(BsfUrls::names()[$action]) && !isset($known[$action]))
					$actions[$action] = true;
				else
					$rejected[] = $n + 1;
				continue;
			}
			if (count($parts) === 2)
				array_unshift($parts, strpos(trim($parts[0], '/'), '/') === false ? 'board' : 'topic');
			if (count($parts) !== 3 || !ctype_digit(ltrim($parts[2], 'tbTB#')))
			{
				$rejected[] = $n + 1;
				continue;
			}
			$kind = strtolower($parts[0]);
			$path = trim(parse_url($parts[1], PHP_URL_PATH) ?? $parts[1], '/');
			$id = (int) ltrim($parts[2], 'tbTB#');
			if ($kind === 'board' && strpos($path, '/') === false)
			{
				$path = strtolower(rawurldecode($path));
				$status = self::aliasStatus($path, $id, $boards, $known + $aliases);
				if ($status === 'ready')
					$aliases[$path] = $id;
				elseif ($status !== 'imported')
					$rejected[] = $n + 1;
				continue;
			}
			if ($kind === 'topic' && substr_count($path, '/') >= 1)
			{
				$segments = explode('/', $path);
				$slug = BsfUrls::legacySlug(end($segments));
				if ($slug !== null && $id > 0)
				{
					$topics[$slug . '|' . $id] = array($slug, $id);
					continue;
				}
			}
			$rejected[] = $n + 1;
		}
		// Keep only topics that exist, and record their current board.
		$rows = array();
		if ($topics)
		{
			$ids = array_unique(array_column($topics, 1));
			$boardOf = array();
			foreach (array_chunk($ids, 1000) as $chunk)
			{
				$request = $smcFunc['db_query']('', 'SELECT id_topic, id_board FROM {db_prefix}topics WHERE id_topic IN ({array_int:ids})', array('ids' => $chunk));
				while ($row = $smcFunc['db_fetch_row']($request))
					$boardOf[(int) $row[0]] = (int) $row[1];
				$smcFunc['db_free_result']($request);
			}
			foreach ($topics as $t)
				if (isset($boardOf[$t[1]]))
					$rows[] = array($t[0], $t[1], $boardOf[$t[1]], 0, 0);
				else
					$rejected[] = '#' . $t[1];
		}
		return array($aliases, $rows, $rejected, array_keys($actions));
	}

	public static function saveManual($aliases, $rows, $actions = array())
	{
		if ($actions)
			self::saveActions(array_merge(array_keys(BsfUrls::legacyActions()), $actions));
		if ($aliases)
		{
			$all = BsfUrls::aliases() + $aliases;
			updateSettings(array('bsf_aliases' => json_encode((object) $all)));
		}
		foreach (array_chunk($rows, self::BATCH) as $chunk)
			self::insert($chunk);
		self::refreshCount();
	}

	/** Explains where an old address goes, for the admin URL tester. */
	public static function explain($input)
	{
		global $boardurl, $smcFunc;
		$input = trim((string) $input);
		$path = (string) (parse_url($input, PHP_URL_PATH) ?? '');
		$base = rtrim((string) parse_url($boardurl, PHP_URL_PATH), '/') . '/';
		if (strpos($input, '://') !== false || strpos($path, $base) === 0)
			$path = strpos($path, $base) === 0 ? substr($path, strlen($base)) : ltrim($path, '/');
		$path = ltrim($path, '/');
		if ($path === '')
			return array('none', null);
		$route = BsfUrls::parse($path, BsfUrls::aliases());
		if (isset($route['legacy']))
		{
			$topic = BsfUrls::legacyLookup($route['legacy'][0], $route['legacy'][1]);
			$route = $topic ? array('topic' => $topic . '.' . $route['start']) : null;
		}
		if (!$route || isset($route['nonce']))
			return array('none', null);
		if (isset($route['legacy_action']))
			return array('action', $route['legacy_action']);
		if (isset($route['legacy_profile']) || isset($route['u']))
		{
			$request = isset($route['u'])
				? $smcFunc['db_query']('', 'SELECT id_member, real_name FROM {db_prefix}members WHERE id_member = {int:id}', array('id' => (int) $route['u']))
				: $smcFunc['db_query']('', 'SELECT id_member, real_name FROM {db_prefix}members WHERE member_name = {string:name} LIMIT 1', array('name' => $route['legacy_profile']));
			$row = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			if (!$row)
				return array('gone', 'member');
			return array('member', array('id' => (int) $row[0], 'title' => $row[1], 'url' => BsfUrls::link('member', $row[0], $row[1])));
		}
		if (isset($route['action']))
			return array('action', $route['action']);
		$kind = isset($route['topic']) ? 'topic' : 'board';
		list($id, $start) = explode('.', $route[$kind]);
		if ($kind === 'topic')
			$request = $smcFunc['db_query']('', 'SELECT m.subject FROM {db_prefix}topics AS t INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg) WHERE t.id_topic = {int:id}', array('id' => (int) $id));
		else
			$request = $smcFunc['db_query']('', 'SELECT name FROM {db_prefix}boards WHERE id_board = {int:id}', array('id' => (int) $id));
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		if (!$row)
			return array('gone', $kind . ' #' . $id);
		return array($kind, array('id' => (int) $id, 'title' => $row[0], 'url' => BsfUrls::link($kind, $id, $row[0], $start)));
	}

	/** Action names from Pretty URLs' saved action list, valid for redirects. */
	public static function actionSource(&$found = false)
	{
		global $modSettings;
		$found = isset($modSettings['pretty_action_array']);
		$raw = $modSettings['pretty_action_array'] ?? '';
		$list = is_string($raw) && substr($raw, 0, 2) === 'a:' && strlen($raw) <= 1048576 ? @unserialize($raw, array('allowed_classes' => false)) : json_decode((string) $raw, true);
		$actions = array();
		foreach ((array) $list as $action)
			if (is_string($action) && preg_match(self::ACTION, strtolower($action)) && !isset(BsfUrls::names()[strtolower($action)]))
				$actions[strtolower($action)] = true;
		return array_keys($actions);
	}

	/** True when Pretty URLs was rewriting profile links (its profiles filter). */
	public static function profileSource()
	{
		global $modSettings;
		$raw = $modSettings['pretty_filters'] ?? '';
		$filters = is_string($raw) && substr($raw, 0, 2) === 'a:' && strlen($raw) <= 1048576 ? @unserialize($raw, array('allowed_classes' => false)) : null;
		return is_array($filters) && !empty($filters['profiles']['enabled']);
	}

	/** Pretty URLs could publish under a different root than the forum. */
	public static function rootMismatch()
	{
		global $modSettings, $boardurl;
		$root = rtrim((string) ($modSettings['pretty_root_url'] ?? ''), '/');
		return $root !== '' && strcasecmp($root, rtrim($boardurl, '/')) !== 0 ? $root : '';
	}

	public static function saveActions(array $actions)
	{
		$clean = array();
		foreach ($actions as $action)
			if (is_string($action) && preg_match(self::ACTION, $action) && !isset(BsfUrls::names()[$action]))
				$clean[$action] = true;
		updateSettings(array('bsf_legacy_actions' => json_encode(array_keys($clean))));
	}

	/** Addresses that led nowhere, most visited first. */
	public static function missing()
	{
		global $smcFunc;
		$request = $smcFunc['db_query']('', 'SELECT path, hits, last_hit, referer FROM {db_prefix}bsf_missing ORDER BY hits DESC, last_hit DESC LIMIT 50', array());
		$rows = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = $row;
		$smcFunc['db_free_result']($request);
		return $rows;
	}

	public static function forgetMissing(array $paths = array())
	{
		global $smcFunc;
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsf_missing' . ($paths ? ' WHERE path IN ({array_string:paths})' : ''), array('paths' => $paths));
	}

	/** Every old address, in the manual mapping format, so it can be kept or re-imported. */
	public static function export()
	{
		global $smcFunc;
		$aliases = BsfUrls::aliases();
		$boardAlias = array();
		$out = array('# Friendly URLs ' . BsfUrls::VERSION . ' old address export, ' . gmdate('Y-m-d H:i') . ' UTC');
		foreach ($aliases as $path => $id)
		{
			$out[] = 'board, ' . $path . ', ' . (int) $id;
			if (!isset($boardAlias[(int) $id]))
				$boardAlias[(int) $id] = $path;
		}
		foreach (array_keys(BsfUrls::legacyActions()) as $action)
			$out[] = 'action, ' . $action;
		if (self::tableExists('bsf_legacy_topics'))
		{
			$offset = 0;
			do
			{
				$request = $smcFunc['db_query']('', '
					SELECT slug, id_topic, id_board
					FROM {db_prefix}bsf_legacy_topics
					ORDER BY id_topic, slug
					LIMIT {int:offset}, {int:limit}',
					array('offset' => $offset, 'limit' => 5000)
				);
				$read = 0;
				while ($row = $smcFunc['db_fetch_row']($request))
				{
					$read++;
					$out[] = 'topic, ' . ($boardAlias[(int) $row[2]] ?? (int) $row[2]) . '/' . $row[0] . ', ' . (int) $row[1];
				}
				$smcFunc['db_free_result']($request);
				$offset += $read;
			}
			while ($read === 5000);
		}
		return implode("\n", $out) . "\n";
	}
}
