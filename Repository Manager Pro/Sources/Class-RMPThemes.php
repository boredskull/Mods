<?php
/**
 * Repository Manager Pro 1.1.1 - installs themes, and updates them where they
 * are.
 *
 * SMF's own theme installer only takes uploads, names a theme after its zip
 * file and can't update one. This uses the parts of
 * it that do the registering, and keeps a copy of the old files before it
 * changes any.
 *
 * @package RepositoryManagerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

class RMP_Themes
{
	/**
	 * What an update would do to an installed theme. $files: path => array(git
	 * id, size).
	 */
	public static function compare($id, array $files)
	{
		$theme = RMP_Store::themes()[$id] ?? null;
		if (!$theme)
			return array();
		$before = RMP_Store::themeFiles($id);
		$out = array('theme' => $theme, 'new' => array(), 'changed' => array(), 'removed' => array(), 'yours' => array(), 'known' => (bool) $before);
		foreach ($files as $path => $f)
		{
			$here = self::gitId($theme['dir'] . '/' . $path);
			if ($here === '')
				$out['new'][] = $path;
			elseif ($here !== $f[0])
			{
				$out['changed'][] = $path;
				// Different from what was installed: somebody edited it on
				// this forum.
				if (isset($before[$path]) && $before[$path] !== $here)
					$out['yours'][] = $path;
			}
		}
		foreach ($before as $path => $sha)
			if (!isset($files[$path]) && ($here = self::gitId($theme['dir'] . '/' . $path)) !== '')
				// A file the theme no longer has goes too, unless it was
				// edited here.
				$out[$here === $sha ? 'removed' : 'yours'][] = $path;
		return $out;
	}
	private static function gitId($file)
	{
		$s = is_file($file) ? file_get_contents($file) : false;
		return $s === false ? '' : sha1('blob ' . strlen($s) . "\0" . $s);
	}
	private static function ids(array $files)
	{
		return array_map(function ($f)
		{
			return $f[0];
		}, $files);
	}

	/** One element of the theme's own description. */
	private static function tag(array $contents, $name)
	{
		$xml = simplexml_load_string($contents['theme_info.xml'], 'SimpleXMLElement', LIBXML_NONET);
		return trim((string) $xml->children($xml->getNamespaces()[''] ?? '')->{$name});
	}

	/** Can everything be written? Checked before the first change. */
	private static function writable($dir, array $paths)
	{
		foreach ($paths as $path)
		{
			$file = $dir . '/' . $path;
			while (!file_exists($file))
				$file = dirname($file);
			if (!is_writable($file))
				throw new RMP_Error('rmp_theme_unwritable', array(basename($dir) . '/' . ltrim(substr($file, strlen($dir)), '/')));
		}
	}
	private static function write($dir, array $contents)
	{
		foreach ($contents as $path => $data)
		{
			$file = $dir . '/' . RMP_Source::safePath((string) $path);
			$folder = dirname($file);
			if ((!is_dir($folder) && !mkdir($folder, 0755, true)) || !is_writable(is_file($file) ? $file : $folder) || file_put_contents($file, $data) !== strlen($data))
				throw new RMP_Error('rmp_theme_write');
			self::forget($file);
		}
	}

	/** PHP keeps compiled files in memory, and has to read this one again. */
	private static function forget($file)
	{
		if (function_exists('opcache_invalidate') && substr($file, -4) === '.php')
			opcache_invalidate($file, true);
	}

	/** Installs as a new theme. Returns its number. */
	public static function install(array $review, array $contents)
	{
		global $boarddir, $boardurl, $sourcedir, $smcFunc, $context;
		$base = $boarddir . '/Themes';
		if (!is_writable($base))
			throw new RMP_Error('rmp_theme_unwritable', array('Themes'));
		// The name of its folder in the repository, or else its own.
		$name = basename($review['source']['path']);
		$name = $name === '' || in_array(strtolower($name), array('theme', 'themes', 'src', 'upload', 'package'), true) ? $review['name'] : $name;
		$name = trim(preg_replace('~[^A-Za-z0-9_-]+~', '_', $name), '_');
		$name = substr($name !== '' ? $name : 'theme', 0, 40);
		$taken = array_map('strtolower', (array) scandir($base));
		for ($dir = $name, $i = 2; in_array(strtolower($dir), $taken, true) || in_array(strtolower($dir), array('temp', 'default'), true); $i++)
			$dir = $name . '-' . $i;

		require_once $sourcedir . '/Subs-Themes.php';
		require_once $sourcedir . '/Subs-Package.php';
		loadLanguage('Themes+Errors');
		$path = $base . '/' . $dir;
		$info = null;
		try
		{
			if (!mkdir($path, 0755))
				throw new RMP_Error('rmp_theme_write');
			self::write($path, $contents);
			// A theme built on another one can't work without it. SMF would
			// stop halfway.
			$based = self::tag($contents, 'based-on');
			if ($based !== '' && $based !== 'default' && !RMP_Store::rows('
				SELECT id_theme
				FROM {db_prefix}themes
				WHERE id_member = 0
					AND variable = {string:d}
					AND value LIKE {string:v}', array('d' => 'theme_dir', 'v' => '%/' . $based)))
				throw new RMP_Error('rmp_theme_based', array($based));
			$info = get_theme_info($path);
		}
		catch (Throwable $e)
		{
			remove_dir($path);
			throw $e;
		}
		$url = $boardurl . '/Themes/' . $dir;
		$version = $review['version'];
		$new = array('theme_dir' => $path, 'theme_url' => $url, 'images_url' => $url . '/images', 'name' => $smcFunc['htmlspecialchars']($review['name'], ENT_QUOTES) . ($dir !== $name ? ' (' . substr($dir, strlen($name) + 1) . ')' : ''));
		if (!empty($info['images_url']))
			$new['images_url'] = $url . '/' . trim(substr($info['images_url'], strlen($path)), '/');
		// With a version, SMF would take a theme with a similar name for an
		// older copy and not install this one. Added below.
		unset($info['version']);
		$id = (int) theme_install($new + $info);
		$smcFunc['db_insert']('replace', '{db_prefix}themes', array('id_member' => 'int', 'id_theme' => 'int', 'variable' => 'string-255', 'value' => 'string-65534'),
			array(0, $id, 'version', $version), array('id_member', 'id_theme', 'variable'));
		self::fresh();
		RMP_Store::track($review, self::ids($review['files']));
		return $id;
	}

	/**
	 * Updates an installed theme where it is. Settings, and members who chose
	 * it, stay. Returns array(number, backup file).
	 */
	public static function update(array $review, array $contents)
	{
		$done = self::apply($review, $contents);
		RMP_Store::track($review, self::ids($review['files']));
		return $done;
	}

	/**
	 * Makes an installed theme's files match these, after a backup. All or
	 * nothing.
	 */
	private static function apply(array $review, array $contents)
	{
		global $smcFunc;
		// Somebody may just have uploaded files by FTP.
		clearstatcache(true);
		$plan = self::compare($review['id'], $review['files']);
		if (!$plan)
			throw new RMP_Error('rmp_missing_record');
		$dir = realpath($plan['theme']['dir']);
		$id = $plan['theme']['id'];
		if ($dir === false || $id < 2)
			throw new RMP_Error('rmp_missing_record');
		$write = array_intersect_key($contents, array_flip(array_merge($plan['new'], $plan['changed'])));
		self::writable($dir, array_merge(array_map('strval', array_keys($write)), $plan['removed']));
		$backup = self::backup($dir, $plan['theme']);
		try
		{
			self::write($dir, $write);
			foreach ($plan['removed'] as $path)
				unlink($dir . '/' . $path);
		}
		catch (Throwable $e)
		{
			self::undo($dir, $backup, $plan['new']);
			throw $e;
		}
		// Not get_theme_info(): that deletes the whole theme when something is
		// wrong.
		$rows = array(array(0, $id, 'version', $review['version']), array(0, $id, 'install_for', implode(',', $review['compat'])));
		foreach (array('theme_layers' => 'layers', 'theme_templates' => 'templates') as $var => $tag)
			if (($value = self::tag($contents, $tag)) !== '')
				$rows[] = array(0, $id, $var, $value);
		$smcFunc['db_insert']('replace', '{db_prefix}themes', array('id_member' => 'int', 'id_theme' => 'int', 'variable' => 'string-255', 'value' => 'string-65534'), $rows, array('id_member', 'id_theme', 'variable'));
		self::fresh();
		return array($id, basename($backup));
	}

	/** Browsers and SMF have to see the new files at once. */
	private static function fresh()
	{
		deleteAllMinified();
		clean_cache();
		updateSettings(array('settings_updated' => time(), 'browser_cache' => time()));
		RMP_Store::themes(true);
	}

	/**
	 * Zips a theme as it is now into Packages/backups, where SMF keeps its
	 * own.
	 */
	private static function backup($dir, array $theme)
	{
		global $packagesdir;
		$to = $packagesdir . '/backups';
		if ((!is_dir($to) && (!is_writable($packagesdir) || !mkdir($to, 0755))) || !is_writable($to))
			throw new RMP_Error('rmp_backup');
		// Without one, some servers show visitors a list of the backups.
		if (!is_file($to . '/index.php') && is_file($packagesdir . '/index.php'))
			copy($packagesdir . '/index.php', $to . '/index.php');
		$file = $to . '/theme_' . preg_replace('~[^A-Za-z0-9._-]+~', '_', basename($dir) . '_' . $theme['version']) . '_' . date('Y-m-d_His') . '_' . bin2hex(random_bytes(4)) . '.zip';
		$zip = new ZipArchive();
		if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true)
			throw new RMP_Error('rmp_backup');
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f)
			// SMF makes and deletes its minified files all the time, so those
			// are left out.
			if ($f->isFile() && !$f->isLink() && !preg_match('~^minified_[0-9a-f]+\.(?:css|js)$~D', $f->getFilename()) && !$zip->addFile($f->getPathname(), strtr(substr($f->getPathname(), strlen($dir) + 1), '\\', '/')))
			{
				$zip->unchangeAll();
				$zip->close();
				if (is_file($file))
					unlink($file);
				throw new RMP_Error('rmp_backup');
			}
		// What it was installed with, so that your own changes are still
		// recognised after going back.
		$note = json_encode(array('rmp' => 1, 'files' => RMP_Store::themeFiles($theme['package'])));
		if (strlen($note) < 65000)
			$zip->setArchiveComment($note);
		if (!$zip->close() || !is_file($file))
			throw new RMP_Error('rmp_backup');
		return $file;
	}

	/**
	 * The backups of themes in Packages/backups, newest first: file =>
	 * array(id, name, version, size, time, theme or null).
	 */
	public static function backups()
	{
		global $packagesdir;
		$files = glob($packagesdir . '/backups/theme_*.zip') ?: array();
		$times = array_combine($files, array_map('filemtime', $files));
		arsort($times);
		$out = array();
		foreach (array_slice($times, 0, 100, true) as $file => $time)
		{
			$zip = new ZipArchive();
			if ($zip->open($file) !== true)
				continue;
			$xml = $zip->getFromName('theme_info.xml', 262145);
			$zip->close();
			try
			{
				$info = RMP_Provider::manifest((string) $xml, 'theme');
			}
			catch (RMP_Error $e)
			{
				continue;
			}
			$out[basename($file)] = array('id' => $info['id'], 'name' => $info['name'], 'version' => $info['version'], 'compat' => $info['compat'], 'size' => (int) filesize($file), 'time' => $time, 'theme' => RMP_Store::themes()[$info['id']] ?? null);
		}
		return $out;
	}
	/**
	 * Puts a theme back as it was in a backup. The theme as it is now is
	 * backed up first. Returns array(theme, backup file).
	 */
	public static function restore($name)
	{
		global $packagesdir;
		$info = self::backups()[$name] ?? null;
		if (!$info || !$info['theme'])
			throw new RMP_Error('rmp_missing_record');
		$zip = new ZipArchive();
		if ($zip->open($packagesdir . '/backups/' . $name) !== true)
			throw new RMP_Error('rmp_missing_record');
		$contents = $files = array();
		$size = 0;
		for ($i = 0; $i < $zip->numFiles; $i++)
		{
			$stat = $zip->statIndex($i);
			try
			{
				// Files no package can have, such as a .git folder, were never
				// changed by an update either.
				if (substr($stat['name'], -1) === '/' || !RMP_Source::safePath($stat['name']))
					continue;
			}
			catch (RMP_Error $e)
			{
				continue;
			}
			if (($size += $stat['size']) > 104857600)
				throw new RMP_Error('rmp_size_limit');
			$data = $zip->getFromIndex($i);
			if ($data === false || strlen($data) !== $stat['size'])
				throw new RMP_Error('rmp_backup_broken');
			$contents[$stat['name']] = $data;
			$files[$stat['name']] = array(sha1('blob ' . strlen($data) . "\0" . $data), strlen($data));
		}
		$note = RMP_Store::unpack($zip->getArchiveComment());
		$zip->close();
		list($id, $backup) = self::apply(array('id' => $info['id'], 'files' => $files, 'version' => $info['version'], 'compat' => $info['compat']), $contents);
		RMP_Store::query('
			UPDATE {db_prefix}rmp_tracked
			SET files = {string:f}
			WHERE track_key = {string:k}', array('f' => json_encode(!empty($note['rmp']) ? $note['files'] : array()), 'k' => RMP_Store::key('theme', $info['id'])));
		RMP_Store::history('theme_restore', $info['name'] . ' ' . $info['version'], '', 'installed');
		return array(array('id' => $id, 'name' => $info['name'], 'version' => $info['version']), $backup);
	}
	public static function deleteBackup($name)
	{
		global $packagesdir;
		if (!isset(self::backups()[$name]) || !is_writable($packagesdir . '/backups') || !unlink($packagesdir . '/backups/' . $name))
			throw new RMP_Error('rmp_missing_record');
	}
	/** After a write that failed halfway. */
	private static function undo($dir, $backup, array $new)
	{
		foreach ($new as $path)
			if (is_file($dir . '/' . $path))
				unlink($dir . '/' . $path);
		$zip = new ZipArchive();
		if ($zip->open($backup) === true)
		{
			$zip->extractTo($dir);
			for ($i = 0; $i < $zip->numFiles; $i++)
				self::forget($dir . '/' . $zip->getNameIndex($i));
			$zip->close();
		}
	}
}
