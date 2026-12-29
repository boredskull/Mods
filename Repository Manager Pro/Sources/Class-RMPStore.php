<?php
/**
 * Repository Manager Pro 1.1.1 - saved repositories, followed packages, update
 * checks and history.
 *
 * @package RepositoryManagerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

require_once __DIR__ . '/Class-RMPRepository.php';

/**
 * Does one of a package's version ranges include this forum? For mods, no
 * range at all means any version.
 */
function rmp_fits(array $ranges, $empty)
{
	global $sourcedir;
	require_once $sourcedir . '/Subs-Package.php';
	foreach ($ranges as $range)
		if ($range === '' ? $empty : matchPackageVersion(SMF_VERSION, $range))
			return true;
	return false;
}
/**
 * How a package relates to this forum: array(fits, installed version, what can
 * be done with it).
 */
function rmp_standing(array $meta)
{
	global $sourcedir;
	require_once $sourcedir . '/Subs-Package.php';
	$mod = $meta['type'] === 'mod';
	$have = $meta['id'] !== '' ? RMP_Store::installed($meta['type'], $meta['id']) : '';
	$fits = rmp_fits($meta['compat'], $mod) || ($have !== '' && rmp_fits(array_column($meta['upgrade'], 'for'), true));
	if ($have === '')
		return array($fits, '', 'install');
	$cmp = version_compare($meta['version'], $have);
	if ($cmp <= 0)
		return array($fits, $have, $cmp ? 'older' : 'same');
	if ($mod)
	{
		$path = false;
		foreach ($meta['upgrade'] as $u)
			$path = $path || (($u['from'] === '' || matchPackageVersion($have, $u['from'])) && ($u['for'] === '' || matchPackageVersion(SMF_VERSION, $u['for'])));
		return array($fits, $have, $path ? 'update' : 'reinstall');
	}
	return array($fits, $have, 'update');
}

class RMP_Store
{
	/** Is this the daily check, and not somebody pressing a button? */
	private static $automatic = false;

	public static function cfg($key, $default)
	{
		global $modSettings;
		return isset($modSettings['rmp_' . $key]) ? $modSettings['rmp_' . $key] : $default;
	}
	public static function limit()
	{
		return max(1, min(50, (int) self::cfg('size', 20))) * 1048576;
	}
	public static function query($sql, array $params = array())
	{
		global $smcFunc;
		return $smcFunc['db_query']('', $sql, $params);
	}
	public static function rows($sql, array $params = array())
	{
		global $smcFunc;
		$r = self::query($sql, $params);
		$out = array();
		while ($row = $smcFunc['db_fetch_assoc']($r))
			$out[] = $row;
		$smcFunc['db_free_result']($r);
		return $out;
	}
	/**
	 * Data that isn't meant for people is kept as ASCII, so it survives every
	 * database character set.
	 */
	public static function unpack($json)
	{
		$data = json_decode((string) $json, true);
		return is_array($data) ? $data : array();
	}

	/* ----- repositories ----- */

	public static function repositories()
	{
		return self::rows('
			SELECT id_repo, repo_name, source_json, trusted, packages, cached_at
			FROM {db_prefix}rmp_repos
			ORDER BY repo_name, id_repo
			LIMIT 200');
	}
	/** $files: with its list of files too, which can be a few megabytes. */
	public static function repository($id, $files = false)
	{
		$rows = self::rows('
			SELECT id_repo, repo_name, source_json, trusted, catalogue, cached_at' . ($files ? ', tree' : '') . '
			FROM {db_prefix}rmp_repos
			WHERE id_repo = {int:id}', array('id' => (int) $id));
		if (!$rows)
			throw new RMP_Error('rmp_missing_record');
		return $rows[0];
	}
	/** Is the saved list older than the settings want it to be? */
	public static function stale($time)
	{
		return (int) $time <= time() - max(1, min(168, (int) self::cfg('cache_hours', 6))) * 3600;
	}
	/**
	 * Saves a repository, reads it, and returns array(number, how many
	 * packages). One that can't be read isn't kept.
	 */
	public static function addRepository($label, array $source, $trusted)
	{
		self::allowed($source, (bool) $trusted);
		$known = self::rows('
			SELECT id_repo
			FROM {db_prefix}rmp_repos
			WHERE source_key = {string:key}', array('key' => RMP_Source::key($source)));
		$id = self::saveRepository($label, $source, $trusted);
		try
		{
			return array($id, count(self::catalogue(self::repository($id), true)['items']));
		}
		catch (RMP_Error $e)
		{
			if (!$known)
				self::removeRepository($id);
			throw $e;
		}
	}
	/**
	 * Saves a repository. One with the same address keeps its name and trust,
	 * unless there is something new to say.
	 */
	public static function saveRepository($label, array $source, $trusted)
	{
		global $smcFunc;
		$source = RMP_Source::validate($source);
		$named = trim($label) !== '';
		$label = trim($label) !== '' ? trim($label) : ($source['path'] !== '' ? basename($source['path']) : $source['owner'] . '/' . $source['repo']);
		if (!preg_match('//u', $label) || mb_strlen($label, 'UTF-8') > 100)
			throw new RMP_Error('rmp_invalid_label');
		$key = array('key' => RMP_Source::key($source));
		if (!($old = self::rows('
			SELECT id_repo
			FROM {db_prefix}rmp_repos
			WHERE source_key = {string:key}', $key)))
		{
			if ((int) self::rows('
				SELECT COUNT(*) AS n
				FROM {db_prefix}rmp_repos')[0]['n'] >= 200)
				throw new RMP_Error('rmp_record_limit');
			$smcFunc['db_insert']('ignore', '{db_prefix}rmp_repos', array('source_key' => 'string', 'repo_name' => 'string', 'source_json' => 'string', 'trusted' => 'int', 'catalogue' => 'string', 'tree' => 'string', 'cached_at' => 'int'),
				array($key['key'], $label, json_encode($source), (int) $trusted, '[]', '', 0), array('source_key'));
			$old = self::rows('
				SELECT id_repo
				FROM {db_prefix}rmp_repos
				WHERE source_key = {string:key}', $key);
		}
		elseif ($named || $trusted)
			self::query('
				UPDATE {db_prefix}rmp_repos
				SET ' . implode(', ', array_filter(array($named ? 'repo_name = {string:name}' : '', $trusted ? 'trusted = 1' : ''))) . '
				WHERE id_repo = {int:id}', array('name' => $label, 'id' => $old[0]['id_repo']));
		return (int) $old[0]['id_repo'];
	}
	public static function trust($id, $on)
	{
		self::query('
			UPDATE {db_prefix}rmp_repos
			SET trusted = {int:on}
			WHERE id_repo = {int:id}', array('on' => (int) $on, 'id' => (int) $id));
	}
	public static function removeRepository($id)
	{
		self::query('
			DELETE
			FROM {db_prefix}rmp_repos
			WHERE id_repo = {int:id}', array('id' => (int) $id));
	}

	/**
	 * May this source be used? With "trusted only" on, it has to be inside a
	 * repository that was marked as trusted.
	 */
	public static function allowed(array $source, $trusting = false)
	{
		$source = RMP_Source::validate($source);
		if (!self::cfg($source['provider'], 1))
			throw new RMP_Error('rmp_provider_disabled');
		if ($trusting || !self::cfg('trusted_only', 0))
			return;
		foreach (self::rows('
			SELECT source_json, main_ref
			FROM {db_prefix}rmp_repos
			WHERE trusted = 1') as $row)
		{
			$t = RMP_Source::decode($row['source_json']);
			// Saved without a branch means the main one, whatever it is called.
			$main = $t['ref'] === '' ? (string) $row['main_ref'] : $t['ref'];
			if ($t['provider'] === $source['provider'] && strcasecmp($t['owner'], $source['owner']) === 0 && strcasecmp($t['repo'], $source['repo']) === 0
				&& ($source['ref'] === $t['ref'] || ($main !== '' && $source['ref'] === $main)) && ($t['path'] === '' || $source['path'] === $t['path'] || strpos($source['path'], $t['path'] . '/') === 0))
				return;
		}
		throw new RMP_Error('rmp_not_trusted');
	}

	/**
	 * The packages in a repository. Reads them again when the saved list is
	 * old.
	 */
	public static function catalogue(array $repo, $force = false)
	{
		$source = RMP_Source::decode($repo['source_json']);
		self::allowed($source);
		$cached = self::unpack($repo['catalogue']);
		if (!$force && !empty($cached['items']) && !self::stale($repo['cached_at']))
			return $cached;
		$provider = new RMP_Provider($source, self::limit(), 60);
		$fresh = $provider->catalogue();
		// The list of files is kept too: looking at a package then hardly
		// needs the service, which answers only so often.
		$tree = json_encode($fresh['tree']);
		unset($fresh['tree']);
		$json = json_encode($fresh);
		if ($json === false || strlen($json) > 1500000)
			throw new RMP_Error('rmp_size_limit');
		if ($tree === false || strlen($tree) > 2000000)
			$tree = '';
		self::query('
			UPDATE {db_prefix}rmp_repos
			SET catalogue = {string:data}, tree = {string:tree}, cached_at = {int:time}, packages = {int:n}, main_ref = {string:ref}
			WHERE id_repo = {int:id}',
			array('data' => $json, 'tree' => $tree, 'time' => time(), 'n' => count($fresh['items']), 'ref' => $fresh['ref'], 'id' => $repo['id_repo']));
		// What is followed from here gets its news for free.
		self::learn($source, $fresh);
		return $fresh;
	}

	/* ----- what is installed on this forum ----- */

	/** Installed mods: package id => version, straight from SMF. */
	public static function mods($again = false)
	{
		static $mods = null;
		if ($mods === null || $again)
		{
			$mods = array();
			foreach (self::rows('
				SELECT package_id, version
				FROM {db_prefix}log_packages
				WHERE install_state != {int:gone}
				ORDER BY time_installed, id_install', array('gone' => 0)) as $r)
				$mods[$r['package_id']] = (string) $r['version'];
		}
		return $mods;
	}
	/**
	 * Installed themes: id from their theme_info.xml => array(theme number,
	 * version, folder, name).
	 */
	public static function themes($again = false)
	{
		static $themes = null;
		if ($themes !== null && !$again)
			return $themes;
		$themes = array();
		$found = array();
		foreach (self::rows('
			SELECT id_theme, variable, value
			FROM {db_prefix}themes
			WHERE id_member = 0
				AND id_theme > 1
				AND variable IN ({array_string:vars})
			ORDER BY id_theme', array('vars' => array('theme_dir', 'version', 'name'))) as $r)
			$found[(int) $r['id_theme']][$r['variable']] = $r['value'];
		foreach ($found as $id => $t)
		{
			$file = ($t['theme_dir'] ?? '') . '/theme_info.xml';
			if (empty($t['theme_dir']) || !is_file($file))
				continue;
			try
			{
				$info = RMP_Provider::manifest((string) file_get_contents($file), 'theme');
				$themes[$info['id']] = array('id' => $id, 'package' => $info['id'], 'version' => ($t['version'] ?? '') !== '' ? $t['version'] : $info['version'], 'dir' => $t['theme_dir'], 'name' => $t['name'] ?? $info['name']);
			}
			catch (RMP_Error $e)
			{
				// Not one we could update anyway.
				continue;
			}
		}
		return $themes;
	}
	/** The installed version of a package, or ''. */
	public static function installed($kind, $id)
	{
		return $kind === 'mod' ? (self::mods()[$id] ?? '') : (self::themes()[$id]['version'] ?? '');
	}

	/* ----- followed packages ----- */

	public static function key($kind, $id)
	{
		return hash('sha256', $kind . '|' . $id);
	}
	/**
	 * Follows a package. $files: for an installed theme, the list it was
	 * installed with (path => Git id).
	 */
	public static function track(array $meta, $files = null, $count = true)
	{
		global $smcFunc;
		$source = $meta['source'];
		// A link to one commit never changes: look for updates on the main
		// branch.
		if (!empty($meta['loose']) || preg_match('~^[0-9a-f]{40}$~D', $source['ref']))
			$source['ref'] = '';
		$key = self::key($meta['type'], $meta['id']);
		$old = self::rows('
			SELECT files
			FROM {db_prefix}rmp_tracked
			WHERE track_key = {string:key}', array('key' => $key));
		$smcFunc['db_insert']('replace', '{db_prefix}rmp_tracked',
			array('track_key' => 'string', 'package_id' => 'string', 'package_name' => 'string', 'kind' => 'string', 'source_json' => 'string', 'files' => 'string', 'latest_version' => 'string', 'latest_commit' => 'string', 'checked_at' => 'int', 'status' => 'string'),
			array($key, $meta['id'], $meta['name'], $meta['type'], json_encode($source), $files !== null ? json_encode($files) : ($old ? (string) $old[0]['files'] : '[]'), $meta['version'], $meta['pin']['commit'], time(), self::verdict($meta)),
			array('track_key'));
		if ($count)
			self::count();
	}
	/** 'other' when a newer version exists, but not for this forum's SMF. */
	private static function verdict(array $meta)
	{
		list($fits, $have, $can) = rmp_standing($meta);
		return !$fits && $have !== '' && in_array($can, array('update', 'reinstall'), true) ? 'other' : 'checked';
	}
	/**
	 * Where updates of a package come from now, or an empty array when it
	 * isn't followed.
	 */
	public static function home($kind, $id)
	{
		$rows = self::rows('
			SELECT source_json
			FROM {db_prefix}rmp_tracked
			WHERE track_key = {string:key}
				AND status != {string:quiet}', array('key' => self::key($kind, $id), 'quiet' => 'quiet'));
		return $rows ? self::unpack($rows[0]['source_json']) : array();
	}
	/** The files a theme was installed with, if it was installed from here. */
	public static function themeFiles($id)
	{
		$rows = self::rows('
			SELECT files
			FROM {db_prefix}rmp_tracked
			WHERE track_key = {string:key}', array('key' => self::key('theme', $id)));
		return $rows ? self::unpack($rows[0]['files']) : array();
	}
	public static function tracked()
	{
		$out = self::rows('
			SELECT track_key, package_id, package_name, kind, source_json, latest_version, latest_commit, checked_at, status, skip_version, told_version
			FROM {db_prefix}rmp_tracked
			WHERE status != {string:quiet}
			ORDER BY package_name
			LIMIT 1000', array('quiet' => 'quiet'));
		foreach ($out as $i => $row)
		{
			$out[$i]['installed'] = self::installed($row['kind'], $row['package_id']);
			if ($out[$i]['installed'] === '')
				$out[$i]['state'] = 'missing';
			elseif (version_compare($row['latest_version'], $out[$i]['installed'], '>'))
				$out[$i]['state'] = $row['status'] === 'other' ? 'other' : ($row['skip_version'] === $row['latest_version'] ? 'skipped' : 'update');
			else
				$out[$i]['state'] = $row['status'] === 'error' ? 'error' : 'current';
		}
		return $out;
	}
	public static function trackedItem($key)
	{
		$rows = self::rows('
			SELECT *
			FROM {db_prefix}rmp_tracked
			WHERE track_key = {string:key}', array('key' => $key));
		if (!$rows)
			throw new RMP_Error('rmp_missing_record');
		return $rows[0];
	}
	public static function untrack($key)
	{
		// A theme keeps the list of files it was installed with, out of sight.
		// Without it, your own changes to it can't be recognised.
		$key = array('key' => $key, 'theme' => 'theme', 'none' => '[]', 'quiet' => 'quiet');
		self::query('
			UPDATE {db_prefix}rmp_tracked
			SET status = {string:quiet}
			WHERE track_key = {string:key}
				AND kind = {string:theme}
				AND files != {string:none}', $key);
		self::query('
			DELETE
			FROM {db_prefix}rmp_tracked
			WHERE track_key = {string:key}
				AND status != {string:quiet}', $key);
		self::count();
	}
	/** Hides one version. The next one shows again. */
	public static function skip($key, $on)
	{
		self::query('
			UPDATE {db_prefix}rmp_tracked
			SET skip_version = ' . ($on ? 'latest_version' : '{string:none}') . '
			WHERE track_key = {string:key}', array('key' => $key, 'none' => ''));
		self::count();
	}
	/** Keeps the number of updates for the menu. */
	public static function count($tracked = null)
	{
		$n = count(array_filter($tracked === null ? self::tracked() : $tracked, function ($r)
		{
			return $r['state'] === 'update';
		}));
		if ((int) self::cfg('updates', 0) !== $n)
			updateSettings(array('rmp_updates' => $n));
		return $n;
	}

	/**
	 * Follows everything installed on this forum that a repository also has.
	 * Returns how many were added.
	 */
	public static function follow(array $repo)
	{
		$source = RMP_Source::decode($repo['source_json']);
		$data = self::unpack($repo['catalogue']);
		$have = array_column(self::tracked(), 'package_id', 'track_key');
		$n = 0;
		foreach ($data['items'] ?? array() as $item)
			if ($item['id'] !== '' && self::installed($item['type'], $item['id']) !== '' && !isset($have[self::key($item['type'], $item['id'])]))
			{
				self::track($item + array('source' => array('path' => $item['path']) + $source, 'pin' => array('commit' => $data['commit'])), null, false);
				$n++;
			}
		if ($n)
			self::count();
		return $n;
	}
	/**
	 * Passes a freshly read catalogue on to the followed packages that come
	 * from it.
	 */
	private static function learn(array $source, array $data)
	{
		$same = array_flip(array('provider', 'owner', 'repo', 'ref'));
		$rows = array_column(self::rows('
			SELECT track_key, package_id, package_name, kind, source_json, latest_version, latest_commit, status
			FROM {db_prefix}rmp_tracked
			WHERE status != {string:quiet}', array('quiet' => 'quiet')), null, 'track_key');
		$news = array();
		foreach ($rows ? $data['items'] : array() as $item)
		{
			$row = $item['id'] !== '' ? ($rows[self::key($item['type'], $item['id'])] ?? null) : null;
			if (!$row)
				continue;
			$s = self::unpack($row['source_json']);
			if (array_intersect_key($s, $same) == array_intersect_key($source, $same) && $s['path'] === $item['path'])
				$news[] = array($row, $item);
		}
		self::found($news, $data['commit']);
		self::count();
	}
	/**
	 * Writes down what a check found: array of array(row, manifest). Those
	 * with nothing new take one query together.
	 */
	private static function found(array $news, $commit)
	{
		$plain = array();
		foreach ($news as $n)
		{
			list($row, $meta) = $n;
			$status = self::verdict($meta);
			if ($status === $row['status'] && $meta['version'] === $row['latest_version'])
				$plain[] = $row['track_key'];
			else
				self::query('
					UPDATE {db_prefix}rmp_tracked
					SET latest_version = {string:v}, latest_commit = {string:c}, checked_at = {int:t}, status = {string:s}
					WHERE track_key = {string:k}',
					array('v' => $meta['version'], 'c' => $commit, 't' => time(), 's' => $status, 'k' => $row['track_key']));
		}
		if ($plain)
			self::query('
				UPDATE {db_prefix}rmp_tracked
				SET latest_commit = {string:c}, checked_at = {int:t}
				WHERE track_key IN ({array_string:k})', array('c' => $commit, 't' => time(), 'k' => $plain));
	}
	/**
	 * This package has a problem of its own. The history gets it once, not
	 * every day.
	 */
	private static function failed(array $row, RMP_Error $e)
	{
		if ($row['status'] !== 'error')
			self::history('check', $row['package_name'], $row['source_json'], $e->key);
		self::query('
			UPDATE {db_prefix}rmp_tracked
			SET checked_at = {int:t}, status = {string:s}
			WHERE track_key = {string:k}', array('t' => time(), 's' => 'error', 'k' => $row['track_key']));
	}

	/**
	 * Checks followed packages of one repository. Reads only their versions;
	 * never installs. Returns the problems it met: key => error.
	 * One question finds out that nothing changed, and the versions are read
	 * together when something did.
	 */
	public static function check(array $rows, $seconds = 25)
	{
		$bad = $source = array();
		foreach ($rows as $i => $row)
			try
			{
				$rows[$i]['source'] = RMP_Source::decode($row['source_json']);
				self::allowed($rows[$i]['source']);
				$source = array('path' => '') + $rows[$i]['source'];
			}
			catch (RMP_Error $e)
			{
				self::failed($row, $e);
				$bad[$e->key] = $e;
				unset($rows[$i]);
			}
		if (!$rows)
			return $bad;
		$rows = array_values($rows);
		try
		{
			$provider = new RMP_Provider($source, self::limit(), $seconds);
			$commit = $provider->resolve()['commit'];
			$same = array();
			foreach ($rows as $i => $row)
				if ($row['status'] === 'checked' && $row['latest_commit'] === $commit)
				{
					$same[] = $row['track_key'];
					unset($rows[$i]);
				}
			if ($same)
				self::query('
					UPDATE {db_prefix}rmp_tracked
					SET checked_at = {int:t}
					WHERE track_key IN ({array_string:k})', array('t' => time(), 'k' => $same));
			if (!$rows)
				return $bad;
			$rows = array_values($rows);
			try
			{
				$found = $provider->versions(array_map(function ($r)
				{
					return array($r['source']['path'], $r['kind']);
				}, $rows));
			}
			catch (RMP_Error $e)
			{
				// Too large to read in one go: walk to each folder instead.
				if (!in_array($e->key, array('rmp_tree_limit', 'rmp_size_limit'), true))
					throw $e;
				foreach ($rows as $row)
					$bad = self::checkAlone($row, $seconds) + $bad;
				return $bad;
			}
			$news = array();
			$list = null;
			foreach ($rows as $i => $row)
			{
				$meta = $found[$i];
				if (!$meta || $meta['id'] !== $row['package_id'])
				{
					// Not in its folder any more. Folders get new names, so
					// look for its id in the rest of the repository.
					if ($list === null)
						$list = $provider->catalogue()['items'];
					$meta = null;
					foreach ($list as $item)
						if ($item['id'] === $row['package_id'] && $item['type'] === $row['kind'])
						{
							$moved = array('path' => $item['path']) + $row['source'];
							self::allowed($moved);
							self::query('
								UPDATE {db_prefix}rmp_tracked
								SET source_json = {string:s}
								WHERE track_key = {string:k}', array('s' => json_encode($moved), 'k' => $row['track_key']));
							$meta = $item;
							break;
						}
				}
				if ($meta)
					$news[] = array($row, $meta);
				else
				{
					$e = new RMP_Error($found[$i] ? 'rmp_identity_changed' : 'rmp_gone');
					self::failed($row, $e);
					$bad[$e->key] = $e;
				}
			}
			self::found($news, $commit);
		}
		catch (RMP_Error $e)
		{
			// The service has a problem, not the packages. What is known about
			// them stays.
			if (!self::service($e))
				foreach ($rows as $row)
					self::failed($row, $e);
			$bad[$e->key] = $e;
		}
		return $bad;
	}
	private static function service(RMP_Error $e)
	{
		return in_array($e->key, array('rmp_rate_limit', 'rmp_rate_limit_until', 'rmp_bad_token', 'rmp_network', 'rmp_time_limit', 'rmp_http_status', 'rmp_response'), true);
	}
	private static function checkAlone(array $row, $seconds)
	{
		try
		{
			$provider = new RMP_Provider($row['source'], self::limit(), $seconds);
			$meta = $provider->inspect(false);
			if ($meta['id'] !== $row['package_id'] || $meta['type'] !== $row['kind'])
				throw new RMP_Error('rmp_identity_changed');
			self::found(array(array($row, $meta)), $meta['pin']['commit']);
			return array();
		}
		catch (RMP_Error $e)
		{
			if (!self::service($e))
				self::failed($row, $e);
			return array($e->key => $e);
		}
	}
	/**
	 * Checks everything that is due, one repository after the other. Returns
	 * array(how many, problems).
	 */
	public static function checkAll($automatic)
	{
		self::$automatic = (bool) $automatic;
		$frequency = self::cfg('frequency', 'daily');
		if ($automatic && $frequency === 'manual')
			return array(0, array());
		$due = $automatic ? time() - ($frequency === 'weekly' ? 6 * 86400 : 72000) : time();
		$deadline = microtime(true) + 60;
		$done = 0;
		$bad = $groups = $down = array();
		$rows = self::tracked();
		usort($rows, function ($a, $b)
		{
			return $a['checked_at'] - $b['checked_at'];
		});
		foreach ($rows as $row)
			if ($row['installed'] !== '' && (int) $row['checked_at'] <= $due)
			{
				$s = self::unpack($row['source_json']);
				$groups[strtolower(($s['provider'] ?? '') . '|' . ($s['owner'] ?? '') . '/' . ($s['repo'] ?? '')) . '|' . ($s['ref'] ?? '')][] = $row;
			}
		foreach ($groups as $where => $group)
		{
			// When a service doesn't answer any more, don't keep asking it.
			// The other one may be fine.
			$provider = strtok($where, '|');
			$left = (int) floor($deadline - microtime(true));
			if ($left < 4)
				break;
			if (isset($down[$provider]))
				continue;
			$problems = self::check($group, min(40, $left));
			$done += count($group);
			$bad += $problems;
			foreach ($problems as $e)
				if (in_array($e->key, array('rmp_rate_limit', 'rmp_rate_limit_until', 'rmp_bad_token', 'rmp_network'), true))
				{
					$down[$provider] = true;
					$done -= count($group);
					if ($automatic)
						self::history('check', $group[0]['package_name'], $group[0]['source_json'], $e->key);
					break;
				}
		}
		$rows = self::tracked();
		self::count($rows);
		if ($automatic)
			self::tell($rows);
		return array($done, $bad);
	}
	/**
	 * One alert for the administrators about updates they haven't heard of
	 * yet.
	 */
	private static function tell(array $rows)
	{
		global $sourcedir, $smcFunc;
		$new = array_values(array_filter($rows, function ($r)
		{
			return $r['state'] === 'update' && $r['told_version'] !== $r['latest_version'];
		}));
		if (!$new || !self::cfg('alert', 1))
			return;
		require_once $sourcedir . '/Subs-Members.php';
		$to = array_map('intval', membersAllowedTo('admin_forum'));
		$names = array_map(function ($r)
		{
			return $r['package_name'] . ' ' . $r['latest_version'];
		}, array_slice($new, 0, 3));
		$extra = json_encode(array('names' => $names, 'more' => count($new) - count($names)));
		$alerts = array();
		foreach ($to as $id)
			$alerts[] = array(time(), $id, 0, '', 'rmp', 0, 'updates', 0, $extra);
		if ($alerts)
		{
			$smcFunc['db_insert']('insert', '{db_prefix}user_alerts',
				array('alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string', 'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string'),
				$alerts, array('id_alert'));
			updateMemberData($to, array('alerts' => '+'));
		}
		self::query('
			UPDATE {db_prefix}rmp_tracked
			SET told_version = latest_version
			WHERE track_key IN ({array_string:k})', array('k' => array_column($new, 'track_key')));
	}

	/* ----- the package somebody is looking at ----- */

	public static function saveReview(array $review)
	{
		global $smcFunc, $user_info;
		$smcFunc['db_insert']('replace', '{db_prefix}rmp_reviews', array('id_member' => 'int', 'created_at' => 'int', 'review' => 'string'), array((int) $user_info['id'], time(), json_encode($review)), array('id_member'));
	}
	public static function review()
	{
		global $user_info;
		$rows = self::rows('
			SELECT review
			FROM {db_prefix}rmp_reviews
			WHERE id_member = {int:m}
				AND created_at > {int:t}', array('m' => (int) $user_info['id'], 't' => time() - 3600));
		return $rows ? self::unpack($rows[0]['review']) : array();
	}
	public static function dropReview()
	{
		global $user_info;
		self::query('
			DELETE
			FROM {db_prefix}rmp_reviews
			WHERE id_member = {int:m}', array('m' => (int) $user_info['id']));
	}

	/* ----- history ----- */

	public static function history($action, $name, $source, $result, $commit = '')
	{
		global $smcFunc, $user_info;
		// The daily check runs while some member happens to visit.
		$member = SMF === 'BACKGROUND' || self::$automatic ? 0 : (int) ($user_info['id'] ?? 0);
		$smcFunc['db_insert']('insert', '{db_prefix}rmp_history',
			array('created_at' => 'int', 'id_member' => 'int', 'operation' => 'string', 'package_name' => 'string', 'source_json' => 'string', 'result' => 'string', 'commit_sha' => 'string'),
			array(time(), $member, $action, $name, is_array($source) ? json_encode($source) : $source, $result, $commit), array('id_history'));
	}
	public static function historyRows($start, $n)
	{
		return self::rows('
			SELECT h.*, m.real_name
			FROM {db_prefix}rmp_history AS h
			LEFT JOIN {db_prefix}members AS m ON (m.id_member = h.id_member)
			ORDER BY h.id_history DESC
			LIMIT {int:n} OFFSET {int:start}', array('start' => (int) $start, 'n' => (int) $n));
	}
	public static function prune()
	{
		self::query('
			DELETE
			FROM {db_prefix}rmp_history
			WHERE created_at < {int:t}', array('t' => time() - 365 * 86400));
		self::query('
			DELETE
			FROM {db_prefix}rmp_reviews
			WHERE created_at < {int:t}', array('t' => time() - 86400));
	}
}
