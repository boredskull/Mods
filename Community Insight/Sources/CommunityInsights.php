<?php
/**
 * Community Insights - independent analytics dashboard for SMF 2.1.x.
 * Data from other modifications is optional and permission scoped.
 *
 * @package CommunityInsights
 * @author BoredSkull (https://boredskull.net)
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */
if (!defined('SMF'))
	die('No direct access...');

class CommunityInsights
{
	const VERSION = '1.2.0';

	/** Built-in widgets that are also reports. */
	public static $reports = array('overview', 'smf', 'activity', 'popular', 'discussion', 'boards', 'members', 'moderation');

	public static function enabled()
	{
		global $modSettings;
		return !empty($modSettings['ci_enabled']);
	}

	public static function can($permission)
	{
		return allowedTo('admin_forum') || allowedTo($permission);
	}

	public static function widgets()
	{
		return array(
			'overview' => 'ci_core',
			'smf' => 'ci_core',
			'activity' => 'ci_core',
			'popular' => 'ci_core',
			'discussion' => 'ci_core',
			'boards' => 'ci_core',
			'members' => 'ci_members',
			'moderation' => 'ci_moderation',
			'recommendations' => 'ci_core',
			'integrations' => 'ci_integrations',
		);
	}

	public static function allowedWidgets()
	{
		global $modSettings;
		static $out = null;
		if ($out !== null)
			return $out;
		$out = array();
		foreach (self::widgets() as $id => $permission)
		{
			if (!self::can($permission))
				continue;
			if ($id === 'recommendations' && empty($modSettings['ci_recommendations']))
				continue;
			if ($id === 'integrations')
			{
				if (empty($modSettings['ci_integrations']))
					continue;
				require_once(dirname(__FILE__) . '/CommunityInsights-Providers.php');
				if (!CommunityInsightsProviders::hasAvailableForUser())
					continue;
			}
			$out[] = $id;
		}
		return $out;
	}

	public static function cleanWidgets($widgets, $permitted)
	{
		if (!is_array($widgets))
			return array();
		return array_values(array_unique(array_intersect(array_map('strval', array_filter($widgets, 'is_scalar')), $permitted)));
	}

	/**
	 * Escape plain text for HTML. Uses SMF's own helper so it respects the forum
	 * charset and never blanks out text that isn't valid UTF-8.
	 * Do NOT use on topic subjects or board names: SMF stores those already escaped.
	 */
	public static function h($value)
	{
		global $smcFunc;
		return $smcFunc['htmlspecialchars']((string) $value, ENT_QUOTES);
	}

	/** Censor subjects for the person looking. Done after the cache, which members share. */
	public static function prepareTopics(array $rows)
	{
		foreach ($rows as &$row)
			if (isset($row['subject']))
				censorText($row['subject']);
		return $rows;
	}

	/**
	 * Run a query and return all rows. With $skipErrors a failed query returns an
	 * empty array instead of a fatal database error (used by optional integrations).
	 */
	public static function read($sql, $params = array(), $skipErrors = false)
	{
		global $smcFunc;
		if ($skipErrors)
			$params['db_error_skip'] = true;
		$request = $smcFunc['db_query']('', $sql, $params);
		if ($request === false)
			return array();
		$rows = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = $row;
		$smcFunc['db_free_result']($request);
		return $rows;
	}

	public static function first($sql, $params = array(), $skipErrors = false)
	{
		$rows = self::read($sql, $params, $skipErrors);
		return isset($rows[0]) ? $rows[0] : array();
	}

	/**
	 * Single UTC reporting-window implementation for the dashboard, reports and
	 * exports. Presets end at the last complete five-minute boundary, or longer if
	 * results are cached for longer, so that views share the same cached results.
	 * Boundaries are inclusive and never extend into the future.
	 */
	public static function dateParams($options, $now = null)
	{
		$step = $now === null ? max(300, self::cacheMinutes() * 60) : 300;
		$now = $now === null ? time() : (int) $now;
		$end = (int) (floor($now / $step) * $step);
		$rawDays = isset($options['days']) && is_scalar($options['days']) ? (int) $options['days'] : 30;
		$days = in_array($rawDays, array(7, 30, 90, 365), true) ? $rawDays : 30;
		$start = $end - $days * 86400 + 1;
		$custom = false;
		if (isset($options['from'], $options['to']) && is_string($options['from']) && is_string($options['to'])
			&& preg_match('/^\d{4}-\d{2}-\d{2}$/D', $options['from'])
			&& preg_match('/^\d{4}-\d{2}-\d{2}$/D', $options['to']))
		{
			$a = DateTimeImmutable::createFromFormat('!Y-m-d', $options['from'], new DateTimeZone('UTC'));
			$b = DateTimeImmutable::createFromFormat('!Y-m-d', $options['to'], new DateTimeZone('UTC'));
			if ($a && $b && $a->format('Y-m-d') === $options['from'] && $b->format('Y-m-d') === $options['to']
				&& $a <= $b && $b->getTimestamp() <= $now
				&& $b->getTimestamp() - $a->getTimestamp() <= 365 * 86400)
			{
				$start = $a->getTimestamp();
				$end = max($start, min($end, $b->getTimestamp() + 86399));
				$custom = true;
			}
		}
		return array('start' => (int) $start, 'end' => (int) $end, 'days' => $days,
			'custom' => $custom, 'prev' => (int) ($start - ($end - $start + 1)));
	}

	/** The dashboard uses exactly the same date validation as saved reports. */
	public static function dates()
	{
		return self::dateParams($_GET);
	}

	/**
	 * Keep a CSV/JSON export pinned to the exact period shown on the form.
	 * Token and session validation happen in the controller before this runs.
	 * Invalid or overlong submitted periods are rejected, not silently expanded.
	 */
	public static function exportDates($dates, $post, $now = null)
	{
		if (!isset($post['ci_range_start']) && !isset($post['ci_range_end']))
			return $dates; // Support older links/forms that don't include the pair.
		if (!isset($post['ci_range_start'], $post['ci_range_end'])
			|| !is_scalar($post['ci_range_start']) || !is_scalar($post['ci_range_end'])
			|| !preg_match('/^[0-9]{1,12}$/D', (string) $post['ci_range_start'])
			|| !preg_match('/^[0-9]{1,12}$/D', (string) $post['ci_range_end']))
			return null;
		$start = (int) $post['ci_range_start'];
		$end = (int) $post['ci_range_end'];
		$now = $now === null ? time() : (int) $now;
		if ($start < 0 || $end < $start || $end > $now || $end - $start + 1 > 366 * 86400)
			return null;
		$dates['start'] = $start;
		$dates['end'] = $end;
		$dates['prev'] = $start - ($end - $start + 1);
		return $dates;
	}

	/**
	 * Which boards the member can see, less the recycle board, as a condition on a
	 * column that holds a board ID. This way no query has to join the boards table.
	 */
	public static function boardCondition($column, $recycle = false)
	{
		global $modSettings;
		static $boards = null;

		if ($boards === null)
		{
			$boards = array('see' => array(), 'hidden' => array());
			foreach (self::read('SELECT b.id_board, CASE WHEN {query_see_board} THEN 1 ELSE 0 END AS can_see
				FROM {db_prefix}boards AS b
				ORDER BY b.id_board') as $row)
				$boards[!empty($row['can_see']) ? 'see' : 'hidden'][] = (int) $row['id_board'];
		}
		$see = $boards['see'];
		$hidden = $boards['hidden'];
		if (!$recycle && !empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']))
		{
			$hidden = array_merge($hidden, array_intersect($see, array((int) $modSettings['recycle_board'])));
			$see = array_diff($see, array((int) $modSettings['recycle_board']));
		}

		// IDs are integers from the database, and the shorter list wins.
		if (!$see)
			return '1 = 0';
		if (!$hidden)
			return '1 = 1';
		return count($hidden) < count($see) ? $column . ' NOT IN (' . implode(', ', $hidden) . ')' : $column . ' IN (' . implode(', ', $see) . ')';
	}

	/** Conditions for topics, t being {db_prefix}topics. */
	public static function scope($dates)
	{
		return array(
			'where' => 't.approved = {int:approved} AND ' . self::boardCondition('t.id_board'),
			'params' => array('approved' => 1, 'start' => (int) $dates['start'], 'end' => (int) $dates['end']),
		);
	}

	/** Conditions for approved posts in approved topics, m being {db_prefix}messages. */
	public static function postScope($start, $end)
	{
		return array(
			'where' => 'm.approved = {int:approved} AND ' . self::boardCondition('m.id_board') . '
				AND m.id_topic NOT IN (SELECT ut.id_topic FROM {db_prefix}topics AS ut WHERE ut.approved != {int:approved})
				AND m.poster_time BETWEEN {int:start} AND {int:end}' . self::idRange('m.id_msg', $start, $end),
			'params' => array('approved' => 1, 'start' => (int) $start, 'end' => (int) $end),
		);
	}

	/**
	 * SMF has no index on the time of a post, so finding a month's posts means reading
	 * every post there is. {db_prefix}ci_days remembers the first and last message ID of each
	 * day, so only that part of the table is read. The time is still checked as well, so
	 * imported posts with odd dates are counted on the right day.
	 */
	public static function idRange($column, $start, $end)
	{
		static $ranges = array();

		$first = (int) floor($start / 86400);
		$last = (int) floor($end / 86400);
		if (!isset($ranges[$first . '-' . $last]))
		{
			$done = self::updateDays(2000);
			$row = self::first('SELECT MIN(first_msg) AS first_msg, MAX(last_msg) AS last_msg
				FROM {db_prefix}ci_days
				WHERE day_utc BETWEEN {int:first} AND {int:last}', array('first' => $first, 'last' => $last));
			$low = isset($row['first_msg']) ? min((int) $row['first_msg'], $done + 1) : $done + 1;
			// Posts made since the last update aren't in the table yet.
			$high = $last * 86400 + 172800 > time() ? 0 : (isset($row['last_msg']) ? (int) $row['last_msg'] : 0);
			$ranges[$first . '-' . $last] = array($low, $high);
		}
		list ($low, $high) = $ranges[$first . '-' . $last];
		return ' AND ' . $column . ($high ? ' BETWEEN ' . min($low, $high) . ' AND ' . $high : ' >= ' . $low);
	}

	/** Add new posts to ci_days. Returns the last message ID that's in it. */
	public static function updateDays($unless_fewer_than = 1)
	{
		global $smcFunc, $modSettings;

		$done = isset($modSettings['ci_days_msg']) ? (int) $modSettings['ci_days_msg'] : 0;
		$max = isset($modSettings['maxMsgID']) ? (int) $modSettings['maxMsgID'] : 0;
		if ($max - $done < ($done ? $unless_fewer_than : 1))
			return $done;

		$days = array();
		foreach (self::read('SELECT FLOOR(poster_time / 86400) AS day_utc, MIN(id_msg) AS first_msg, MAX(id_msg) AS last_msg
			FROM {db_prefix}messages
			WHERE id_msg > {int:done} AND id_msg <= {int:max}
			GROUP BY FLOOR(poster_time / 86400)', array('done' => $done, 'max' => $max)) as $row)
			$days[max(0, (int) $row['day_utc'])] = array(max(0, (int) $row['day_utc']), (int) $row['first_msg'], (int) $row['last_msg']);
		if ($days)
		{
			foreach (self::read('SELECT day_utc, first_msg, last_msg FROM {db_prefix}ci_days
				WHERE day_utc IN ({array_int:days})', array('days' => array_keys($days))) as $row)
			{
				$day = (int) $row['day_utc'];
				$days[$day][1] = min($days[$day][1], (int) $row['first_msg']);
				$days[$day][2] = max($days[$day][2], (int) $row['last_msg']);
			}
			foreach (array_chunk($days, 500) as $rows)
				$smcFunc['db_insert']('replace', '{db_prefix}ci_days',
					array('day_utc' => 'int', 'first_msg' => 'int', 'last_msg' => 'int'), $rows, array('day_utc'));
		}
		updateSettings(array('ci_days_msg' => $max));
		return $max;
	}

	public static function cacheMinutes()
	{
		global $modSettings;
		return isset($modSettings['ci_cache_minutes']) ? max(0, min(1440, (int) $modSettings['ci_cache_minutes'])) : 5;
	}

	/**
	 * Members who can see the same boards share results. Whether someone may see a
	 * report at all is checked before this, and words are censored after it.
	 */
	private static function cacheKey($report, $dates)
	{
		global $modSettings;
		$settings = array();
		foreach (array('ci_response_hours', 'ci_score_replies', 'ci_score_contributors', 'ci_score_views') as $name)
			$settings[] = isset($modSettings[$name]) ? $modSettings[$name] : '';
		return 'ci_' . md5(implode('|', array(self::VERSION, $report, $dates['start'], $dates['end'],
			self::boardCondition('b'), self::boardCondition('b', true), implode(',', $settings))));
	}

	private static $cache = array();

	/**
	 * Fetch cached results. SMF's cache is used if it's on. Otherwise they're in the
	 * database, since SMF's own cache setting is off by default.
	 */
	private static function loadCache($reports, $dates)
	{
		global $cache_enable;

		$keys = array();
		foreach ($reports as $report)
		{
			$key = self::cacheKey($report, $dates);
			if (!array_key_exists($key, self::$cache))
			{
				$keys[] = $key;
				self::$cache[$key] = null;
			}
		}
		if (!$keys)
			return;
		if (!empty($cache_enable))
		{
			foreach ($keys as $key)
				self::$cache[$key] = cache_get_data($key, self::cacheMinutes() * 60);
			return;
		}
		foreach (self::read('SELECT cache_key, data FROM {db_prefix}ci_cache
			WHERE cache_key IN ({array_string:keys}) AND expires > {int:now}', array('keys' => $keys, 'now' => time())) as $row)
			self::$cache[$row['cache_key']] = json_decode($row['data'], true);
	}

	/**
	 * Results for one or more built-in reports. Third-party results are never cached: their
	 * providers may have permissions of their own.
	 * @param array $callbacks report => callback
	 */
	public static function cachedMany($callbacks, $dates)
	{
		global $cache_enable, $smcFunc;

		$minutes = self::cacheMinutes();
		if ($minutes)
			self::loadCache(array_keys($callbacks), $dates);
		$out = array();
		$save = array();
		foreach ($callbacks as $report => $callback)
		{
			$key = $minutes ? self::cacheKey($report, $dates) : '';
			if ($minutes && isset(self::$cache[$key]))
			{
				$out[$report] = self::$cache[$key];
				continue;
			}
			$out[$report] = call_user_func($callback);
			if (!$minutes)
				continue;
			self::$cache[$key] = $out[$report];
			if (!empty($cache_enable))
				cache_put_data($key, $out[$report], $minutes * 60);
			elseif (($json = json_encode($out[$report], JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE)) !== false)
				$save[] = array($key, time() + $minutes * 60, $json);
		}
		if ($save)
		{
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}ci_cache WHERE expires <= {int:now}', array('now' => time()));
			$smcFunc['db_insert']('replace', '{db_prefix}ci_cache',
				array('cache_key' => 'string-40', 'expires' => 'int', 'data' => 'string'), $save, array('cache_key'));
		}
		return $out;
	}

	public static function cached($report, $dates, $callback)
	{
		$data = self::cachedMany(array($report => $callback), $dates);
		return $data[$report];
	}

	/** Widget widths and the preset, read together with the layout. */
	public static $layoutMeta = array();

	public static function getLayout()
	{
		global $user_info, $modSettings;
		$permitted = self::allowedWidgets();
		$default = json_decode(isset($modSettings['ci_default_widgets']) ? $modSettings['ci_default_widgets'] : '', true);
		$default = self::cleanWidgets(is_array($default) ? $default : array('overview', 'discussion', 'boards', 'members', 'recommendations'), $permitted);
		$row = self::first('SELECT l.widgets, lm.config
			FROM {db_prefix}ci_layouts AS l
				LEFT JOIN {db_prefix}ci_layout_meta AS lm ON (lm.id_member = l.id_member)
			WHERE l.id_member = {int:member}', array('member' => (int) $user_info['id']));
		$meta = !empty($row['config']) ? json_decode($row['config'], true) : array();
		self::$layoutMeta = is_array($meta) ? $meta : array();
		if (isset($row['widgets']))
		{
			$selection = json_decode($row['widgets'], true);
			if (is_array($selection))
				return self::cleanWidgets($selection, $permitted);
		}
		return $default;
	}

	public static function presets()
	{
		return array(
			'general' => array('overview', 'activity', 'discussion', 'boards'),
			'growth' => array('overview', 'members', 'activity'),
			'moderation' => array('moderation', 'discussion'),
			'engagement' => array('activity', 'popular', 'boards', 'members'),
		);
	}

	public static function saveLayout()
	{
		global $smcFunc, $user_info;
		checkSession('post');
		validateToken('ci_layout');
		$selection = self::cleanWidgets(isset($_POST['widgets']) ? $_POST['widgets'] : array(), self::allowedWidgets());
		// A preset picks the widgets. Otherwise it's the member's own choice.
		$presets = self::presets();
		$preset = isset($_POST['ci_preset']) && is_string($_POST['ci_preset']) && isset($presets[$_POST['ci_preset']]) ? $_POST['ci_preset'] : 'custom';
		if ($preset !== 'custom')
			$selection = self::cleanWidgets($presets[$preset], self::allowedWidgets());
		$sizes = isset($_POST['ci_sizes']) && is_array($_POST['ci_sizes']) ? $_POST['ci_sizes'] : array();
		$widths = array();
		foreach ($selection as $id)
			$widths[$id] = isset($sizes[$id]) && (int) $sizes[$id] === 2 ? 2 : 1;
		$smcFunc['db_insert']('replace', '{db_prefix}ci_layout_meta',
			array('id_member' => 'int', 'config' => 'string', 'updated' => 'int'),
			array(array((int) $user_info['id'], json_encode(array('widths' => $widths, 'preset' => $preset)), time())), array('id_member'));
		$smcFunc['db_insert']('replace', '{db_prefix}ci_layouts',
			array('id_member' => 'int', 'widgets' => 'string', 'updated' => 'int'),
			array(array((int) $user_info['id'], json_encode($selection), time())), array('id_member'));
		$redirect = 'action=communityinsights;days=' . (isset($_POST['days']) ? (int) $_POST['days'] : 30);
		if (!empty($_POST['from']) && !empty($_POST['to'])
			&& preg_match('/^\d{4}-\d\d-\d\d$/D', (string) $_POST['from'])
			&& preg_match('/^\d{4}-\d\d-\d\d$/D', (string) $_POST['to']))
			$redirect .= ';from=' . $_POST['from'] . ';to=' . $_POST['to'];
		redirectexit($redirect);
	}

	public static function overview($dates)
	{
		// This period and the one before it, in one go.
		$posts = self::postScope($dates['prev'], $dates['end']);
		$row = self::first('SELECT SUM(CASE WHEN m.poster_time >= {int:now_start} THEN 1 ELSE 0 END) AS posts,
				SUM(CASE WHEN m.poster_time < {int:now_start} THEN 1 ELSE 0 END) AS previous_posts,
				COUNT(DISTINCT CASE WHEN m.poster_time >= {int:now_start} AND m.id_member > 0 THEN m.id_member ELSE NULL END) AS contributors,
				COUNT(DISTINCT CASE WHEN m.poster_time < {int:now_start} AND m.id_member > 0 THEN m.id_member ELSE NULL END) AS previous_contributors
			FROM {db_prefix}messages AS m
			WHERE ' . $posts['where'], $posts['params'] + array('now_start' => (int) $dates['start']));
		$scope = self::scope($dates);
		$topics = self::first('SELECT COUNT(*) AS topics
			FROM {db_prefix}topics AS t
				INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE ' . $scope['where'] . ' AND m.approved = {int:approved} AND m.poster_time BETWEEN {int:start} AND {int:end}'
				. self::idRange('t.id_first_msg', $dates['start'], $dates['end']), $scope['params']);
		return array('posts' => (int) $row['posts'], 'topics' => (int) $topics['topics'], 'contributors' => (int) $row['contributors'], 'previous_posts' => (int) $row['previous_posts'], 'previous_contributors' => (int) $row['previous_contributors']);
	}

	public static function smf($dates)
	{
		$scope = self::scope($dates);
		$counts = self::first('SELECT COUNT(*) AS topics, COALESCE(SUM(t.num_replies + 1), 0) AS messages, COALESCE(SUM(t.num_views), 0) AS views
			FROM {db_prefix}topics AS t
			WHERE ' . $scope['where'], $scope['params']);
		return array('topics' => (int) $counts['topics'], 'messages' => (int) $counts['messages'], 'views' => (int) $counts['views']);
	}

	/** Weekly/monthly activity bins without fetching individual posts into PHP. */
	public static function activity($dates)
	{
		$scope = self::postScope($dates['start'], $dates['end']);
		$range = max(1, $dates['end'] - $dates['start']);
		$bucket = max(86400, (int) ceil($range / 12 / 86400) * 86400);
		$params = $scope['params'];
		$params['bucket'] = $bucket;
		$rows = self::read('SELECT FLOOR((m.poster_time - {int:start}) / {int:bucket}) AS bucket, COUNT(*) AS posts
			FROM {db_prefix}messages AS m
			WHERE ' . $scope['where'] . '
			GROUP BY FLOOR((m.poster_time - {int:start}) / {int:bucket}) ORDER BY bucket ASC', $params);
		$max = min(13, (int) ceil(($range + 1) / $bucket));
		$series = array();
		for ($i = 0; $i < $max; $i++)
			$series[$i] = array('date' => gmdate('j M', $dates['start'] + $i * $bucket), 'posts' => 0);
		foreach ($rows as $row)
			if (isset($series[(int) $row['bucket']]))
				$series[(int) $row['bucket']]['posts'] = max(0, (int) $row['posts']);
		return array_values($series);
	}

	/** Popular topics born within the selected reporting period. */
	public static function popular($dates)
	{
		$scope = self::scope($dates);
		$params = $scope['params'];
		$params['limit'] = 10;
		return self::read('SELECT t.id_topic, m.subject, b.name AS board_name, t.num_views, t.num_replies
			FROM {db_prefix}topics AS t JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
			JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE ' . $scope['where'] . ' AND m.approved = {int:approved}
			AND m.poster_time BETWEEN {int:start} AND {int:end}' . self::idRange('t.id_first_msg', $dates['start'], $dates['end']) . '
			ORDER BY t.num_views DESC, t.id_topic DESC LIMIT {int:limit}', $params);
	}

	public static function discussion($dates)
	{
		global $modSettings;
		$scope = self::scope($dates);
		$hours = max(1, min(336, (int) (isset($modSettings['ci_response_hours']) ? $modSettings['ci_response_hours'] : 48)));
		// Include only topics old enough to have had the full response window.
		$params = $scope['params'];
		// Maturity is relative to the end of the selected reporting period,
		// not to today. A topic must have had the entire response window
		// before it can be evaluated as of that historical cutoff.
		$params['mature'] = max(0, (int) $dates['end'] - $hours * 3600);
		$params['seconds'] = $hours * 3600;
		$range = self::idRange('t.id_first_msg', $dates['start'], max((int) $dates['start'], $params['mature']));
		// A reply only counts as a response if someone other than the starter wrote it.
		// Guest starters (id 0) are matched by name instead, so guests can't "answer" themselves either.
		$summary = self::first('SELECT COUNT(*) AS eligible,
			SUM(CASE WHEN t.num_replies > 0 AND EXISTS (
				SELECT 1 FROM {db_prefix}messages AS r
				WHERE r.id_topic = t.id_topic AND r.id_msg != t.id_first_msg
				AND r.approved = 1 AND r.poster_time BETWEEN m.poster_time AND {int:end}
				AND r.poster_time <= m.poster_time + {int:seconds}
				AND (CASE WHEN t.id_member_started > 0 THEN r.id_member != t.id_member_started ELSE r.poster_name != m.poster_name END)
			) THEN 1 ELSE 0 END) AS responded
			FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE ' . $scope['where'] . ' AND m.poster_time BETWEEN {int:start} AND {int:mature}' . $range, $params);
		$params['limit'] = 15;
		// A starter's follow-up posts do not make a topic answered. For the
		// actionable list, exclude external replies only up to the selected
		// report end date. Replies after it must not change historical results.
		// The summary above remains the stricter "replied within N hours" metric.
		$list = self::read('SELECT t.id_topic, m.subject, b.name AS board_name, m.poster_time
			FROM {db_prefix}topics AS t INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE ' . $scope['where'] . ' AND m.poster_time BETWEEN {int:start} AND {int:mature}' . $range . '
			AND NOT EXISTS (
				SELECT 1 FROM {db_prefix}messages AS r
				WHERE r.id_topic = t.id_topic AND r.id_msg != t.id_first_msg
				AND r.approved = 1 AND r.poster_time BETWEEN m.poster_time AND {int:end}
				AND (CASE WHEN t.id_member_started > 0 THEN r.id_member != t.id_member_started ELSE r.poster_name != m.poster_name END)
			)
			ORDER BY m.poster_time ASC LIMIT {int:limit}', $params);
		return array('eligible' => (int) $summary['eligible'], 'responded' => (int) $summary['responded'], 'unanswered' => $list, 'hours' => $hours);
	}

	public static function boards($dates)
	{
		$rows = self::boardTotals($dates);
		return array_slice($rows, 0, 15);
	}

	/** Posts and contributors of every board with posts in the period, busiest first. */
	public static function boardTotals($dates)
	{
		$scope = self::postScope($dates['start'], $dates['end']);
		$totals = array();
		foreach (self::read('SELECT m.id_board, COUNT(*) AS posts,
				COUNT(DISTINCT CASE WHEN m.id_member > 0 THEN m.id_member ELSE NULL END) AS contributors
			FROM {db_prefix}messages AS m
			WHERE ' . $scope['where'] . '
			GROUP BY m.id_board', $scope['params']) as $row)
			$totals[(int) $row['id_board']] = $row;
		if (!$totals)
			return array();
		$out = array();
		foreach (self::read('SELECT id_board, name FROM {db_prefix}boards WHERE id_board IN ({array_int:boards})
			ORDER BY id_board', array('boards' => array_keys($totals))) as $row)
			$out[] = array('id_board' => (int) $row['id_board'], 'name' => $row['name'],
				'posts' => (int) $totals[$row['id_board']]['posts'], 'contributors' => (int) $totals[$row['id_board']]['contributors']);
		usort($out, function ($a, $b) { return $b['posts'] <=> $a['posts'] ?: $a['id_board'] <=> $b['id_board']; });
		return $out;
	}

	public static function members($dates)
	{
		// Aggregate cohorts. No email, IP, or identifiable member data is retrieved.
		// Only activated accounts count, so spam, unactivated and banned registrations don't skew retention.
		$first = self::first('SELECT COUNT(*) AS joined FROM {db_prefix}members
			WHERE date_registered BETWEEN {int:start} AND {int:end} AND is_activated = {int:active}',
			array('start' => $dates['start'], 'end' => $dates['end'], 'active' => 1));
		// Count only registrations whose full 30-day observation window had
		// elapsed by the selected end date (not simply by today's date).
		$cohortEnd = max(0, min((int) $dates['end'], time()) - 30 * 86400);
		$cohort = array('matured' => 0, 'first7' => 0, 'returned30' => 0);
		if ($cohortEnd >= $dates['start'])
		{
			$scope = self::postScope($dates['start'], $dates['end']);
			$params = $scope['params'] + array('cohort_end' => $cohortEnd, 'active' => 1);
			$first7 = 'm.poster_time BETWEEN mem.date_registered AND mem.date_registered + 604800';
			$later = 'm.poster_time BETWEEN mem.date_registered + 604801 AND mem.date_registered + 2592000';
			$cohort = self::first('SELECT COUNT(*) AS matured,
					SUM(CASE WHEN EXISTS (SELECT 1 FROM {db_prefix}messages AS m
						WHERE m.id_member = mem.id_member AND ' . $scope['where'] . ' AND ' . $first7 . ') THEN 1 ELSE 0 END) AS first7,
					SUM(CASE WHEN EXISTS (SELECT 1 FROM {db_prefix}messages AS m
						WHERE m.id_member = mem.id_member AND ' . $scope['where'] . ' AND ' . $later . ') THEN 1 ELSE 0 END) AS returned30
				FROM {db_prefix}members AS mem
				WHERE mem.date_registered BETWEEN {int:start} AND {int:cohort_end} AND mem.is_activated = {int:active}', $params);
		}
		return array('joined' => (int) $first['joined'], 'matured' => (int) $cohort['matured'], 'first7' => (int) $cohort['first7'], 'returned30' => (int) $cohort['returned30']);
	}

	public static function moderation($dates)
	{
		// SMF retains the report/posted date but not a full historical record of
		// approval and closure states. Filter by creation date and explicitly show
		// the CURRENT status of those period items, never a fictitious past backlog.
		$params = array('start' => (int) $dates['start'], 'end' => (int) $dates['end']);
		$pending = self::first('SELECT COUNT(*) AS total FROM {db_prefix}messages AS m
			WHERE m.approved = {int:pending} AND ' . self::boardCondition('m.id_board', true) . '
			AND m.poster_time BETWEEN {int:start} AND {int:end}' . self::idRange('m.id_msg', $dates['start'], $dates['end']),
			array_merge($params, array('pending' => 0)));
		$reports = self::first('SELECT COUNT(*) AS total,
			SUM(CASE WHEN r.closed = {int:open} THEN 1 ELSE 0 END) AS still_open
			FROM {db_prefix}log_reported AS r
			WHERE ' . self::boardCondition('r.id_board', true) . ' AND r.time_started BETWEEN {int:start} AND {int:end}',
			array_merge($params, array('open' => 0)));
		return array('pending' => (int) $pending['total'], 'open_reports' => (int) $reports['still_open'],
			'reports_created' => (int) $reports['total'],
			'note' => 'Period-filtered items; pending/open states are current, not reconstructed historical states.');
	}

	/** Censor the subjects in a widget's results. */
	public static function censored($widget, $data)
	{
		if ($widget === 'popular' && is_array($data))
			return self::prepareTopics($data);
		if ($widget === 'discussion' && !empty($data['unanswered']))
			$data['unanswered'] = self::prepareTopics($data['unanswered']);
		return $data;
	}

	public static function recommendations($data)
	{
		$notes = array();
		if (isset($data['overview']) && $data['overview']['posts'] > $data['overview']['previous_posts']
			&& $data['overview']['contributors'] < $data['overview']['previous_contributors'])
			$notes[] = 'ci_advice_concentration';
		if (!empty($data['discussion']['eligible']))
		{
			$rate = (int) $data['discussion']['responded'] / (int) $data['discussion']['eligible'];
			if ($rate < 0.5)
				$notes[] = 'ci_advice_unanswered';
		}
		if (!empty($data['members']['matured']) && $data['members']['returned30'] / $data['members']['matured'] < 0.2)
			$notes[] = 'ci_advice_retention';
		return $notes;
	}

	public static function data($layout, $dates)
	{
		$result = array();
		$allowed = self::allowedWidgets();
		$need = array_unique(array_merge($layout, in_array('recommendations', $layout, true) ? array('overview', 'discussion', 'members') : array()));
		$reports = array();
		foreach (array_intersect($need, self::$reports, $allowed) as $widget)
			$reports[$widget] = function () use ($widget, $dates) {
				return call_user_func(array('CommunityInsights', $widget), $dates);
			};
		foreach (self::cachedMany($reports, $dates) as $widget => $data)
			$result[$widget] = self::censored($widget, $data);
		if (in_array('integrations', $need, true) && in_array('integrations', $allowed, true))
		{
			require_once(dirname(__FILE__) . '/CommunityInsights-Providers.php');
			// Never cached. The enabled mods and their permission checks can change independently.
			$result['integrations'] = CommunityInsightsProviders::collect($dates);
		}
		if (in_array('recommendations', $layout, true))
			$result['recommendations'] = self::recommendations($result);
		return $result;
	}
}

function CommunityInsightsMain()
{
	global $context, $user_info, $modSettings, $scripturl, $txt;

	// Load strings first so the error messages below can be shown.
	loadLanguage('CommunityInsights');

	if (!CommunityInsights::enabled())
		fatal_lang_error('ci_disabled', false);
	// Guests (including search engine crawlers) can never hold ci_view, so send
	// them to the login prompt and keep the page out of search indexes.
	if (!empty($user_info['is_guest']))
	{
		$context['robot_no_index'] = true;
		is_not_guest($txt['cannot_ci_view']);
	}
	if (!CommunityInsights::can('ci_view'))
		isAllowedTo('ci_view');

	$subaction = isset($_GET['sa']) && is_string($_GET['sa']) ? $_GET['sa'] : '';
	if ($subaction === 'save')
	{
		if ($_SERVER['REQUEST_METHOD'] !== 'POST')
			fatal_lang_error('ci_bad_request', false);
		CommunityInsights::saveLayout();
	}
	if (in_array($subaction, array('export', 'reports', 'report', 'saved', 'save_report', 'delete_report', 'history', 'automation', 'save_schedule', 'delete_schedule', 'alerts', 'save_alert', 'delete_alert', 'access'), true))
	{
		require_once(dirname(__FILE__) . '/CommunityInsights-Advanced.php');
		$subaction === 'export' ? CommunityInsightsExport() : CommunityInsightsAdvancedPage($subaction);
		return;
	}

	loadTemplate('CommunityInsights');
	loadCSSFile('communityinsights.css', array('minimize' => false), 'smf_communityinsights');
	loadJavaScriptFile('communityinsights.js', array('minimize' => false, 'defer' => true), 'smf_communityinsights_layout');
	$context['page_title'] = $txt['ci_title'];
	$context['sub_template'] = 'ci_dashboard';
	$context['robot_no_index'] = true;
	$context['linktree'][] = array('name' => $txt['ci_title'], 'url' => $scripturl . '?action=communityinsights');
	$dates = CommunityInsights::dates();
	$layout = CommunityInsights::getLayout();
	$context['ci'] = array(
		'dates' => $dates,
		'layout' => $layout,
		'allowed' => CommunityInsights::allowedWidgets(),
		'data' => CommunityInsights::data($layout, $dates),
		'export' => CommunityInsights::can('ci_export'),
		'admin' => allowedTo('admin_forum'),
		'layout_meta' => CommunityInsights::$layoutMeta,
	);
	createToken('ci_layout');
	createToken('ci_report');
}
