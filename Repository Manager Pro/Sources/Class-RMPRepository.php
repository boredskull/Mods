<?php
/**
 * Repository Manager Pro 1.1.1 - reads public repositories on GitHub and
 * Codeberg.
 *
 * @package RepositoryManagerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

class RMP_Error extends RuntimeException
{
	public $key;
	public $args;
	public function __construct($key, array $args = array())
	{
		parent::__construct($key);
		$this->key = $key;
		$this->args = $args;
	}
}

/**
 * A repository source is data, never a network destination.
 * All network destinations are built from fixed HTTPS provider hosts below.
 */
class RMP_Source
{
	public static function parse($url, $ref = '', $directory = '')
	{
		$url = trim($url);
		if (strlen($url) > 2048 || preg_match('~[\x00-\x20\x7f\\\\]~', $url))
			throw new RMP_Error('rmp_invalid_url');
		$url = preg_replace('~^http://~i', 'https://', $url);
		if (preg_match('~^(?:www\.)?(?:github\.com|codeberg\.org)/~i', $url))
			$url = 'https://' . $url;
		$u = parse_url($url);
		if (!$u || !isset($u['scheme'], $u['host'], $u['path']) || strtolower($u['scheme']) !== 'https' || isset($u['user']) || isset($u['pass']) || isset($u['port']))
			throw new RMP_Error('rmp_invalid_url');
		$host = preg_replace('~^www\.~', '', strtolower($u['host']));
		if (!in_array($host, array('github.com', 'codeberg.org'), true))
			throw new RMP_Error('rmp_invalid_url');
		$parts = explode('/', trim($u['path'], '/'));
		$parts = array_map('rawurldecode', $parts);
		if (count($parts) < 2)
			throw new RMP_Error('rmp_invalid_url');
		$owner = array_shift($parts);
		$repo = preg_replace('~\.git$~i', '', array_shift($parts));
		foreach (array($owner, $repo) as $part)
			if (!preg_match('~^[A-Za-z0-9][A-Za-z0-9_.-]{0,99}$~D', $part))
				throw new RMP_Error('rmp_invalid_url');

		// Full branch names with slashes can be provided explicitly. The
		// directory field
		// overrides the path inferred from a normal provider directory URL.
		$urlRef = '';
		$urlPath = '';
		if ($parts)
		{
			if ($host === 'github.com' && in_array($parts[0], array('tree', 'blob'), true) && count($parts) >= 2)
			{
				// A link to the manifest means the folder it is in.
				if ($parts[0] === 'blob' && !in_array(array_pop($parts), array('package-info.xml', 'theme_info.xml'), true))
					throw new RMP_Error('rmp_directory_required');
				array_shift($parts);
			}
			elseif (count($parts) >= 3 && $parts[0] === 'releases' && $parts[1] === 'tag')
				$parts = array(implode('/', array_slice($parts, 2)));
			elseif ($host === 'codeberg.org' && count($parts) >= 3 && $parts[0] === 'src' && in_array($parts[1], array('branch', 'tag', 'commit'), true))
				$parts = array_slice($parts, 2);
			else
				throw new RMP_Error('rmp_invalid_url');
			if ($ref !== '')
			{
				$joined = implode('/', $parts);
				if ($joined === $ref || strpos($joined, $ref . '/') === 0)
				{
					$urlRef = $ref;
					$urlPath = substr($joined, strlen($ref) + 1);
				}
				else
					throw new RMP_Error('rmp_ref_mismatch');
			}
			else
			{
				$urlRef = array_shift($parts);
				$urlPath = implode('/', $parts);
			}
		}
		$source = array('provider' => $host === 'github.com' ? 'github' : 'codeberg', 'owner' => $owner, 'repo' => $repo, 'ref' => trim($ref !== '' ? $ref : $urlRef), 'path' => trim($directory !== '' ? $directory : $urlPath, '/'));
		return self::validate($source);
	}

	public static function validate(array $s)
	{
		foreach (array('provider', 'owner', 'repo', 'ref', 'path') as $key)
			if (!isset($s[$key]) || !is_string($s[$key]))
				throw new RMP_Error('rmp_invalid_url');
		if (!in_array($s['provider'], array('github', 'codeberg'), true))
			throw new RMP_Error('rmp_invalid_url');
		foreach (array($s['owner'], $s['repo']) as $v)
			if (!preg_match('~^[A-Za-z0-9][A-Za-z0-9_.-]{0,99}$~D', $v))
				throw new RMP_Error('rmp_invalid_url');
		if (strlen($s['ref']) > 250 || !preg_match('//u', $s['ref']) || preg_match('~[\x00-\x20\x7f\\\\\~^:?*\[]~', $s['ref']) || strpos($s['ref'], '..') !== false || strpos($s['ref'], '@{') !== false || ($s['ref'] !== '' && ($s['ref'][0] === '/' || substr($s['ref'], -1) === '/')))
			throw new RMP_Error('rmp_invalid_ref');
		if ($s['path'] !== '')
			self::safePath($s['path']);
		return array_intersect_key($s, array_flip(array('provider', 'owner', 'repo', 'ref', 'path')));
	}

	/**
	 * Validate a relative portable path before placing it inside an archive.
	 */
	public static function safePath($path)
	{
		if (!is_string($path) || $path === '' || !preg_match('//u', $path) || strlen($path) > 512 || preg_match('~[\x00-\x1f\x7f\\\\:<>|"\?*]~', $path))
			throw new RMP_Error('rmp_unsafe_path');
		foreach (explode('/', $path) as $part)
		{
			if ($part === '' || $part === '.' || $part === '..' || strlen($part) > 255 || preg_match('~[. ]$~D', $part) || strtolower($part) === '.git' || preg_match('~^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|$)~i', $part))
				throw new RMP_Error('rmp_unsafe_path');
		}
		return $path;
	}

	public static function encodePath($path)
	{
		return implode('/', array_map('rawurlencode', explode('/', $path)));
	}

	/** Pull requests and full commits can hold code from anybody's copy. */
	public static function borrowed($ref)
	{
		return (bool) preg_match('~^(?:(?:refs/)?pull/.+|[0-9a-f]{40})$~iD', $ref);
	}

	public static function host(array $s)
	{
		return $s['provider'] === 'github' ? 'github.com' : 'codeberg.org';
	}

	public static function url(array $s)
	{
		$s = self::validate($s);
		return 'https://' . self::host($s) . '/' . rawurlencode($s['owner']) . '/' . rawurlencode($s['repo']);
	}

	/** One file of a commit, for people to read. */
	public static function fileUrl(array $s, $commit, $path, $line = 0)
	{
		return self::url($s) . ($s['provider'] === 'github' ? '/blob/' : '/src/commit/') . $commit . '/' . self::encodePath(($s['path'] !== '' ? $s['path'] . '/' : '') . $path) . ($line ? '#L' . (int) $line : '');
	}

	public static function key(array $s)
	{
		return hash('sha256', $s['provider'] . '|' . strtolower($s['owner'] . '/' . $s['repo']) . '|' . $s['ref'] . '|' . $s['path']);
	}

	public static function decode($value)
	{
		$s = json_decode($value, true);
		if (!is_array($s))
			throw new RMP_Error('rmp_invalid_url');
		return self::validate($s);
	}
}

/**
 * Reads one repository. The API gives the list of files with their Git ids;
 * the files come from GitHub's raw host or Codeberg's
 * API, several at a time, and each one is checked against its id. So what gets
 * installed is exactly the commit that was looked at.
 */
class RMP_Provider
{
	private $source;
	private $api;
	private $deadline;
	private $maxBytes;
	private $github;
	/**
	 * A commit and its files, when the forum read them earlier. A commit never
	 * changes, so they are still right.
	 */
	private $given = null;
	/**
	 * Answers used more than once in a page: many packages often share one
	 * repository.
	 */
	private static $memory = array();
	/**
	 * One curl handle for the whole page, so that its connections are used
	 * again.
	 */
	private static $multi = null;
	const MAX_TREE_BYTES = 8388608;
	const MAX_FILES = 1000;
	const PARALLEL = 8;
	const BATCH_FILES = 30;
	const BATCH_BYTES = 1048576;

	public function __construct(array $source, $maxBytes = 20971520, $seconds = 85)
	{
		$this->source = RMP_Source::validate($source);
		$this->maxBytes = max(1048576, min(52428800, (int) $maxBytes));
		$this->deadline = microtime(true) + max(3, min(110, (int) $seconds));
		if (!function_exists('curl_multi_init') || !function_exists('simplexml_load_string') || !class_exists('ZipArchive'))
			throw new RMP_Error('rmp_extensions');
		$this->github = $source['provider'] === 'github';
		$this->api = ($this->github ? 'https://api.github.com/repos/' : 'https://codeberg.org/api/v1/repos/') . rawurlencode($source['owner']) . '/' . rawurlencode($source['repo']);
	}

	/**
	 * Works from a list of files that was read earlier: no questions about
	 * those.
	 */
	public function reuse(array $pin, array $tree)
	{
		$this->given = array($pin, array());
		foreach ($tree as $path => $e)
			$this->given[1][$path] = array('type' => $e[0] ? 'blob' : 'tree', 'mode' => $e[0] ?: '40000', 'sha' => $e[1], 'size' => $e[2]);
	}

	/**
	 * Fetches several addresses at once: key => array(url, most bytes).
	 * Returns key => body.
	 * Fixed HTTPS hosts only, no redirects.
	 */
	private function fetch(array $jobs, $json = false)
	{
		if (self::$multi === null)
			self::$multi = curl_multi_init();
		$multi = self::$multi;
		$out = array();
		$running = array();
		$fail = null;
		while ($jobs || $running)
		{
			$left = (int) floor($this->deadline - microtime(true));
			if ($left < 1)
				$fail = $fail ?: new RMP_Error('rmp_time_limit');
			while (!$fail && $jobs && count($running) < self::PARALLEL)
			{
				$key = key($jobs);
				list($url, $limit) = $jobs[$key];
				unset($jobs[$key]);
				$host = parse_url($url, PHP_URL_HOST);
				if (strpos($url, 'https://') !== 0 || !in_array($host, array('api.github.com', 'raw.githubusercontent.com', 'codeberg.org'), true))
				{
					$fail = new RMP_Error('rmp_invalid_url');
					break;
				}
				$job = new stdClass;
				$job->key = $key;
				$job->body = '';
				$job->big = false;
				$job->quota = array();
				$headers = array('Accept: ' . ($json ? 'application/json' : 'application/octet-stream'));
				// Optional: a token in Settings.php raises GitHub's limit from
				// 60 to 5,000 questions an hour.
				if ($host === 'api.github.com' && defined('RMP_GITHUB_TOKEN') && RMP_GITHUB_TOKEN !== '')
					$headers[] = 'Authorization: Bearer ' . RMP_GITHUB_TOKEN;
				$job->curl = curl_init($url);
				$options = array(
					CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => min(8, $left), CURLOPT_TIMEOUT => min(30, $left), CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
					CURLOPT_USERAGENT => 'BoredSkull-RepositoryManagerPro/' . (defined('RMP_VERSION') ? RMP_VERSION : '1'), CURLOPT_HTTPHEADER => $headers, CURLOPT_ENCODING => '',
					CURLOPT_HEADERFUNCTION => function ($c, $line) use ($job)
					{
						if (preg_match('~^x-ratelimit-(reset|remaining|limit):\s*(\d+)~i', $line, $m))
							$job->quota[strtolower($m[1])] = (int) $m[2];
						return strlen($line);
					},
					CURLOPT_WRITEFUNCTION => function ($c, $chunk) use ($job, $limit)
					{
						if (strlen($job->body) + strlen($chunk) > $limit)
						{
							$job->big = true;
							return 0;
						}
						$job->body .= $chunk;
						return strlen($chunk);
					},
				);
				if (defined('CURLPROTO_HTTPS'))
					$options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
				curl_setopt_array($job->curl, $options);
				curl_multi_add_handle($multi, $job->curl);
				$running[] = $job;
			}
			if ($fail)
				break;
			curl_multi_exec($multi, $active);
			while ($info = curl_multi_info_read($multi))
				foreach ($running as $i => $job)
					if ($job->curl === $info['handle'])
					{
						$status = (int) curl_getinfo($job->curl, CURLINFO_HTTP_CODE);
						// For the settings page: how much GitHub still answers.
						if (count($job->quota) === 3 && $this->github && isset($_SESSION) && SMF !== 'BACKGROUND')
							$_SESSION['rmp_quota'] = $job->quota;
						if ($job->big)
							$fail = new RMP_Error('rmp_size_limit');
						elseif ($info['result'] !== CURLE_OK)
							$fail = new RMP_Error('rmp_network');
						elseif ($status !== 200)
							$fail = self::refusal($status, $this->github && empty($job->quota['remaining']) ? ($job->quota['reset'] ?? 0) : 0);
						else
							$out[$job->key] = $job->body;
						curl_multi_remove_handle($multi, $job->curl);
						unset($running[$i]);
						break;
					}
			if ($running && !$fail && curl_multi_select($multi, 1) === -1)
				usleep(20000);
		}
		foreach ($running as $job)
			curl_multi_remove_handle($multi, $job->curl);
		if ($fail)
			throw $fail;
		return $out;
	}

	private static function refusal($status, $reset)
	{
		if ($status === 403 || $status === 429)
			return $reset > time() ? new RMP_Error('rmp_rate_limit_until', array(max(1, (int) ceil(($reset - time()) / 60)))) : new RMP_Error('rmp_rate_limit');
		if ($status === 401)
			return new RMP_Error('rmp_bad_token');
		if ($status === 404 || $status === 409 || $status === 422 || $status === 451)
			return new RMP_Error('rmp_not_found');
		if ($status >= 300 && $status < 400)
			return new RMP_Error('rmp_moved');
		return new RMP_Error('rmp_http_status', array($status));
	}

	/** One question to the API. The same question is asked once per page. */
	private function ask($path, $limit = 1048576)
	{
		$url = $this->api . $path;
		if (!isset(self::$memory[$url]))
		{
			$data = json_decode($this->fetch(array(array($url, $limit)), true)[0], true);
			if (!is_array($data))
				throw new RMP_Error('rmp_response');
			self::$memory[$url] = $data;
		}
		return self::$memory[$url];
	}

	private static function sha($value)
	{
		if (!is_string($value) || !preg_match('~^[0-9a-f]{40}$~D', $value))
			throw new RMP_Error('rmp_response');
		return $value;
	}

	/** Turns a branch, tag or commit into one fixed commit. */
	public function resolve($name = false)
	{
		if ($this->given)
			return $this->given[0];
		$ref = $this->source['ref'];
		// GitHub knows the main branch as HEAD. Its name is only needed for a
		// list.
		if ($ref === '' && $this->github && !$name)
			$ref = 'HEAD';
		elseif ($ref === '')
		{
			$repo = $this->ask('');
			if (empty($repo['default_branch']) || !is_string($repo['default_branch']))
				throw new RMP_Error('rmp_response');
			$ref = RMP_Source::validate(array('ref' => $repo['default_branch']) + $this->source)['ref'];
		}
		$extra = $this->github ? '' : '?stat=false&files=false&verification=false';
		$point = $this->github ? '/commits/' : '/git/commits/';
		try
		{
			$data = $this->ask($point . rawurlencode($ref) . $extra, 4194304);
		}
		catch (RMP_Error $e)
		{
			// Codeberg finds branches with a slash in their name only by
			// asking for the branch.
			if ($this->github || strpos($ref, '/') === false || $e->key !== 'rmp_not_found')
				throw $e;
			$branch = $this->ask('/branches/' . RMP_Source::encodePath($ref));
			$data = $this->ask($point . self::sha($branch['commit']['id'] ?? null) . $extra, 4194304);
		}
		return array('commit' => self::sha($data['sha'] ?? null), 'tree' => self::sha($data['commit']['tree']['sha'] ?? null), 'ref' => $ref === 'HEAD' ? '' : $ref,
			'date' => (int) strtotime((string) ($data['commit']['committer']['date'] ?? '')));
	}

	/** A Git tree, or null when the service would only send part of it. */
	private function tree($sha, $recursive)
	{
		$all = array();
		for ($page = 1; $page <= 40; $page++)
		{
			$qs = array_filter(array($recursive ? 'recursive=true' : '', $this->github ? '' : 'page=' . $page . '&per_page=1000'));
			$res = $this->ask('/git/trees/' . self::sha($sha) . ($qs ? '?' . implode('&', $qs) : ''), self::MAX_TREE_BYTES);
			if (!isset($res['tree']) || !is_array($res['tree']))
			{
				if ($page > 1)
					return $all;
				throw new RMP_Error('rmp_response');
			}
			foreach ($res['tree'] as $entry)
			{
				if (!is_array($entry) || !isset($entry['path'], $entry['type'], $entry['mode'], $entry['sha']) || !is_string($entry['path']) || isset($all[$entry['path']]))
					throw new RMP_Error('rmp_response');
				$all[$entry['path']] = array('type' => $entry['type'], 'mode' => ltrim((string) $entry['mode'], '0'), 'sha' => $entry['sha'], 'size' => $entry['size'] ?? -1);
			}
			if (empty($res['truncated']))
				return $all;
			if ($this->github || !$res['tree'])
				return null;
		}
		return null;
	}

	/** Everything under the chosen folder: relative path => entry. */
	private function listing(array $pin)
	{
		$path = $this->source['path'];
		// GitHub sends the whole repository in one go. That is one question
		// for any folder, and for every package in it.
		if ($this->github || $path === '' || $this->given)
		{
			try
			{
				$all = $this->given ? $this->given[1] : $this->tree($pin['tree'], true);
			}
			catch (RMP_Error $e)
			{
				if ($e->key !== 'rmp_size_limit')
					throw $e;
				$all = null;
			}
			if ($all !== null)
			{
				if ($path === '')
					return $all;
				if (!isset($all[$path]) || $all[$path]['type'] !== 'tree')
					throw new RMP_Error('rmp_directory_required');
				$out = array();
				foreach ($all as $p => $entry)
					if (strncmp($p, $path . '/', strlen($path) + 1) === 0)
						$out[substr($p, strlen($path) + 1)] = $entry;
				return $out;
			}
			if ($path === '')
				throw new RMP_Error('rmp_tree_limit');
		}
		// Very large repositories and Codeberg: walk to the folder first.
		$tree = $pin['tree'];
		foreach (explode('/', $path) as $part)
		{
			$level = $this->tree($tree, false);
			if (!isset($level[$part]) || $level[$part]['type'] !== 'tree')
				throw new RMP_Error('rmp_directory_required');
			$tree = $level[$part]['sha'];
		}
		$all = $this->tree($tree, true);
		if ($all === null)
			throw new RMP_Error('rmp_tree_limit');
		return $all;
	}

	private static function isFile(array $entry)
	{
		return $entry['type'] === 'blob' && in_array($entry['mode'], array('100644', '100755'), true);
	}

	/**
	 * The files of a package, checked: plain files with safe names, within the
	 * limits. path => array(sha, size).
	 */
	private function files(array $listing)
	{
		$total = 0;
		$files = array();
		$names = array();
		foreach ($listing as $path => $entry)
		{
			$path = RMP_Source::safePath((string) $path);
			// Two names that differ only in capitals would overwrite each
			// other on some servers.
			$key = mb_strtolower($path, 'UTF-8');
			if (isset($names[$key]))
				throw new RMP_Error('rmp_unsafe_path');
			$names[$key] = true;
			if ($entry['type'] === 'tree')
				continue;
			if (!self::isFile($entry))
				throw new RMP_Error('rmp_unsafe_path');
			if (!is_int($entry['size']) || $entry['size'] < 0)
				throw new RMP_Error('rmp_response');
			$total += $entry['size'];
			if ($total > $this->maxBytes || count($files) >= self::MAX_FILES)
				throw new RMP_Error('rmp_size_limit');
			$files[$path] = array(self::sha($entry['sha']), $entry['size']);
		}
		return array($files, $total);
	}

	/**
	 * Downloads files of a commit: full path => array(sha, size). Every byte
	 * has to match its Git id.
	 */
	private function blobs(array $files, $commit)
	{
		$out = $this->github ? array() : $this->batch($files);
		// Codeberg's ordinary pages, its raw files included, answer programs
		// with nonsense. Only its API gives the real file.
		$root = $this->github ? 'https://raw.githubusercontent.com/' . rawurlencode($this->source['owner']) . '/' . rawurlencode($this->source['repo']) . '/' . self::sha($commit) . '/'
			: $this->api . '/raw/';
		$jobs = array();
		foreach ($files as $path => $f)
			if (!isset($out[$path]))
				$jobs[$path] = array($root . RMP_Source::encodePath($path) . ($this->github ? '' : '?ref=' . self::sha($commit)), max(1, $f[1]));
		if ($jobs)
			$out += $this->fetch($jobs);
		foreach ($files as $path => $f)
		{
			if (!self::matches($out[$path], $f))
				throw new RMP_Error('rmp_hash_mismatch');
			if (strpos($out[$path], 'version https://git-lfs.github.com/spec/v1') === 0)
				throw new RMP_Error('rmp_lfs');
		}
		return $out;
	}

	private static function matches($data, array $f)
	{
		return strlen($data) === $f[1] && hash_equals($f[0], sha1('blob ' . $f[1] . "\0" . $data));
	}

	/**
	 * Codeberg's API sends many files in one answer, so a package takes a few
	 * questions instead of one for each file.
	 * Large files, and any that didn't come along, are left out here and asked
	 * for one by one.
	 */
	private function batch(array $files)
	{
		$jobs = $ids = array();
		$bytes = 0;
		$add = function () use (&$jobs, &$ids, &$bytes)
		{
			if ($ids)
				$jobs[] = array($this->api . '/git/blobs?shas=' . implode(',', array_keys($ids)), (int) ($bytes * 1.4) + 2048 * count($ids) + 4096);
			$ids = array();
			$bytes = 0;
		};
		foreach ($files as $f)
		{
			if ($f[1] > self::BATCH_BYTES || isset($ids[$f[0]]))
				continue;
			if (count($ids) >= self::BATCH_FILES || $bytes + $f[1] > self::BATCH_BYTES)
				$add();
			$ids[$f[0]] = true;
			$bytes += $f[1];
		}
		$add();
		try
		{
			$answers = $jobs ? $this->fetch($jobs, true) : array();
		}
		catch (RMP_Error $e)
		{
			// Not there, or not like this: one by one still works. Anything
			// else would only fail again.
			if (!in_array($e->key, array('rmp_not_found', 'rmp_http_status', 'rmp_size_limit'), true))
				throw $e;
			return array();
		}
		$data = array();
		foreach ($answers as $answer)
			foreach ((array) json_decode($answer, true) as $blob)
				if (is_array($blob) && isset($blob['sha'], $blob['content']) && is_string($blob['sha']) && is_string($blob['content']) && ($blob['encoding'] ?? '') === 'base64')
					$data[$blob['sha']] = (string) base64_decode($blob['content'], true);
		$out = array();
		foreach ($files as $path => $f)
			if (isset($data[$f[0]]) && self::matches($data[$f[0]], $f))
				$out[$path] = $data[$f[0]];
		return $out;
	}

	private function full($path)
	{
		return ($this->source['path'] !== '' ? $this->source['path'] . '/' : '') . $path;
	}

	/** Every package under the chosen folder, with what its manifest says. */
	public function catalogue()
	{
		$pin = $this->resolve(true);
		$want = array();
		$tree = array();
		foreach ($this->listing($pin) as $path => $entry)
		{
			$file = $entry['type'] === 'blob';
			$tree[$this->full($path)] = array($file ? $entry['mode'] : ($entry['type'] === 'tree' ? 0 : 'x'), $entry['sha'], $entry['size']);
			if (self::isFile($entry) && in_array(basename($path), array('package-info.xml', 'theme_info.xml'), true) && is_int($entry['size']) && $entry['size'] <= 262144 && count($want) < 400)
				$want[RMP_Source::safePath($this->full($path))] = array(self::sha($entry['sha']), $entry['size']);
		}
		// The folder itself, so that a package right in it is found again.
		if ($this->source['path'] !== '')
			$tree[$this->source['path']] = array(0, $pin['tree'], -1);
		$items = array();
		foreach ($this->blobs($want, $pin['commit']) as $path => $xml)
		{
			$dir = dirname($path) === '.' ? '' : dirname($path);
			$kind = basename($path) === 'package-info.xml' ? 'mod' : 'theme';
			try
			{
				$items[] = array('path' => $dir) + self::manifest($xml, $kind);
			}
			catch (RMP_Error $e)
			{
				$items[] = array('path' => $dir, 'type' => $kind, 'name' => $dir !== '' ? basename($dir) : $this->source['repo'], 'id' => '', 'version' => '', 'author' => '', 'compat' => array(), 'upgrade' => array());
			}
		}
		usort($items, function ($a, $b)
		{
			return strcasecmp($a['name'], $b['name']) ?: strcmp($a['path'], $b['path']);
		});
		return array('commit' => $pin['commit'], 'pin' => $pin, 'ref' => $pin['ref'], 'items' => $items, 'tree' => $tree);
	}

	/**
	 * What a package-info.xml or theme_info.xml says. Entities are refused,
	 * and nothing is loaded from elsewhere.
	 */
	public static function manifest($bytes, $kind)
	{
		if (strlen($bytes) > 262144 || preg_match('~<!ENTITY|<!DOCTYPE[^>]*\[~is', $bytes) || strpos($bytes, "\0") !== false
			// In another encoding, the check for entities would see nothing.
			|| (preg_match('~^[^>]*?\sencoding\s*=\s*["\']([^"\']*)~i', $bytes, $m) && !preg_match('~^(?:utf-8|us-ascii|iso-8859-\d+|windows-125\d)$~iD', $m[1]))
			|| strpos(ltrim($bytes, "\xEF\xBB\xBF \t\r\n"), '<') !== 0)
			throw new RMP_Error('rmp_manifest');
		$old = libxml_use_internal_errors(true);
		$xml = simplexml_load_string($bytes, 'SimpleXMLElement', LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($old);
		if (!$xml || $xml->getName() !== ($kind === 'mod' ? 'package-info' : 'theme-info'))
			throw new RMP_Error('rmp_manifest');
		// The elements are in SMF's namespace, but their attributes are in
		// none: $tag['for'] would always be empty here.
		$children = $xml->children($xml->getNamespaces()[''] ?? '');
		$attr = function ($tag, $name)
		{
			return mb_strcut(trim((string) $tag->attributes()->{$name}), 0, 200, 'UTF-8');
		};
		$data = array('type' => $kind, 'compat' => array(), 'upgrade' => array());
		foreach (array('id' => 200, 'name' => 200, 'version' => 50) as $key => $max)
		{
			$data[$key] = trim((string) $children->{$key});
			if ($data[$key] === '' || strlen($data[$key]) > $max)
				throw new RMP_Error('rmp_manifest');
		}
		$data['author'] = trim((string) $children->author);
		if (isset($children->author) && $attr($children->author, 'name') !== '')
			$data['author'] = $attr($children->author, 'name');
		$data['author'] = mb_substr($data['author'], 0, 100, 'UTF-8');
		if ($kind === 'mod' && !in_array((string) $children->type, array('modification', 'language', 'avatar'), true))
			throw new RMP_Error('rmp_manifest');
		foreach ($children->install as $tag)
			$data['compat'][] = $attr($tag, 'for');
		foreach ($children->upgrade as $tag)
			$data['upgrade'][] = array('from' => $attr($tag, 'from'), 'for' => $attr($tag, 'for'));
		if (!$data['compat'] && !$data['upgrade'])
			throw new RMP_Error('rmp_manifest');
		return $data;
	}

	/**
	 * Everything there is to know about one package before it is installed.
	 * Downloads only its manifest.
	 */
	public function inspect($changes = true)
	{
		$pin = $this->resolve();
		$listing = $this->listing($pin);
		$mod = isset($listing['package-info.xml']);
		if ($mod === isset($listing['theme_info.xml']))
		{
			$inside = 0;
			foreach ($listing as $path => $entry)
				$inside += (int) in_array(basename($path), array('package-info.xml', 'theme_info.xml'), true);
			throw new RMP_Error($mod ? 'rmp_ambiguous_manifest' : ($inside ? 'rmp_several' : 'rmp_no_manifest'));
		}
		list($files, $size) = $this->files($listing);
		$name = $mod ? 'package-info.xml' : 'theme_info.xml';
		if ($files[$name][1] > 262144)
			throw new RMP_Error('rmp_manifest');
		$bytes = $this->blobs(array($this->full($name) => $files[$name]), $pin['commit']);
		$meta = self::manifest(reset($bytes), $mod ? 'mod' : 'theme');
		$ref = strtolower($this->source['ref']);
		// GitHub and Codeberg show commits from other people's copies under
		// the original's address, if the link has the commit in it.
		$loose = (preg_match('~^[0-9a-f]{4,40}$~D', $ref) && strpos($pin['commit'], $ref) === 0) || RMP_Source::borrowed($ref);
		return $meta + array('source' => $this->source, 'loose' => $loose, 'pin' => $pin, 'files' => $files, 'size' => $size, 'log' => $changes ? $this->changes($pin) : array());
	}

	/**
	 * What several packages of one repository say about themselves, in one go.
	 * $want: array of array(folder, kind).
	 * Returns their manifests in the same order; null = no package there any
	 * more, or it can't be read.
	 */
	public function versions(array $want)
	{
		$pin = $this->resolve();
		$all = $this->listing($pin);
		$files = $names = array();
		foreach ($want as $i => $w)
		{
			$names[$i] = ($w[0] !== '' ? $w[0] . '/' : '') . ($w[1] === 'mod' ? 'package-info.xml' : 'theme_info.xml');
			$entry = $all[$names[$i]] ?? null;
			if ($entry && self::isFile($entry) && is_int($entry['size']) && $entry['size'] <= 262144)
				$files[RMP_Source::safePath($names[$i])] = array(self::sha($entry['sha']), $entry['size']);
		}
		$got = $files ? $this->blobs($files, $pin['commit']) : array();
		$out = array();
		foreach ($want as $i => $w)
			try
			{
				$out[$i] = isset($got[$names[$i]]) ? self::manifest($got[$names[$i]], $w[1]) : null;
			}
			catch (RMP_Error $e)
			{
				$out[$i] = null;
			}
		return $out;
	}

	/**
	 * Only the version, for update checks. Returns null when nothing changed
	 * since $known.
	 */
	public function version($known)
	{
		$pin = $this->resolve();
		if ($pin['commit'] === $known)
			return null;
		return $this->inspect(false);
	}

	/**
	 * The last few commit messages that touched this folder. Nice to have: any
	 * problem just means none.
	 */
	private function changes(array $pin)
	{
		$out = array();
		try
		{
			foreach ($this->ask('/commits?sha=' . $pin['commit'] . '&path=' . rawurlencode($this->source['path']) . ($this->github ? '&per_page=6' : '&limit=6&stat=false&files=false&verification=false'), 2097152) as $c)
				if (isset($c['sha'], $c['commit']['message']) && is_string($c['commit']['message']))
					$out[] = array(self::sha($c['sha']), mb_substr(trim(strtok($c['commit']['message'], "\n")), 0, 160, 'UTF-8'), (int) strtotime((string) ($c['commit']['committer']['date'] ?? '')));
		}
		catch (RMP_Error $e)
		{
			return array();
		}
		return $out;
	}

	/**
	 * Downloads a package that was inspected, exactly as it was then. No
	 * questions to the API.
	 */
	public function download(array $review)
	{
		$want = array();
		foreach ($review['files'] as $path => $f)
			$want[$this->full(RMP_Source::safePath($path))] = array(self::sha($f[0]), (int) $f[1]);
		$got = $this->blobs($want, $review['pin']['commit']);
		$out = array();
		foreach ($review['files'] as $path => $f)
			$out[$path] = $got[$this->full($path)];
		return $out;
	}
}
