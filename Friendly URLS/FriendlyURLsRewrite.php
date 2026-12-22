<?php
// SPDX-License-Identifier: ISC
if (!defined('SMF'))
	exit;

/** Folders the mod answers for: the standard ones (as in BsfUrls::FOLDERS), and names chosen in the settings, now or before. */
function bsfRewriteNamespaces()
{
	global $modSettings;
	$names = array('boards', 'topics', 'members', 'pages', 'extensions');
	$now = json_decode($modSettings['bsf_names'] ?? '', true);
	$old = json_decode($modSettings['bsf_names_old'] ?? '', true);
	foreach (array_merge(array_values(is_array($now) ? $now : array()), array_keys(is_array($old) ? $old : array())) as $name)
		if (is_string($name) && preg_match('~^[a-z][a-z0-9-]{1,31}$~D', $name))
			$names[] = $name;
	return array_values(array_unique($names));
}

function bsfSyncRewrite($remove = false)
{
	global $modSettings, $boarddir, $cachedir;
	$path = $boarddir . '/.htaccess';
	if (!$remove && !preg_match('~apache|litespeed~i', $_SERVER['SERVER_SOFTWARE'] ?? '') && empty($modSettings['bsf_rule_hash']))
		return 'external';

	// All package writers lock the same cache lock, including when .htaccess does not exist yet.
	$lock = @fopen($cachedir . '/bsf-rewrite.lock', 'c+b');
	if (!$lock || !flock($lock, LOCK_EX))
		return 'write';
	try
	{
		clearstatcache(true, $path);
		if (is_link($path) || (file_exists($path) && !is_file($path)))
			return 'write';
		$exists = is_file($path);
		$old = $exists ? @file_get_contents($path) : '';
		if ($old === false)
			return 'write';
		$nl = strpos($old, "\r\n") === false ? "\n" : "\r\n";
		$begin = '# BEGIN BoredSkull Friendly URLs';
		$end = '# END BoredSkull Friendly URLs';
		$start = strpos($old, $begin);
		$rest = $old;
		if ($start !== false || strpos($old, $end) !== false)
		{
			$pattern = '~^' . preg_quote($begin, '~') . '\r?\n.*?^' . preg_quote($end, '~') . '(?:\r?\n|$)~ms';
			if (substr_count($old, $begin) !== 1 || substr_count($old, $end) !== 1 || !preg_match($pattern, $old, $match)
				|| !hash_equals((string) ($modSettings['bsf_rule_hash'] ?? ''), hash('sha256', $match[0])))
				return 'modified';
			$rest = substr_replace($old, '', $start, strlen($match[0]));
		}
		elseif ($remove)
			return 'ok';

		$block = '';
		if (!$remove)
		{
			$lines = array($begin, '<IfModule mod_rewrite.c>', 'RewriteEngine On');
			foreach (bsfAliasRules('apache') as $rule)
				$lines[] = $rule;
			$lines[] = '</IfModule>';
			$lines[] = $end;
			$block = implode($nl, $lines) . $nl;
		}
		// Retain the position of an existing managed block when updating it.
		$new = substr_replace($rest, $block, $start === false ? 0 : $start, 0);
		$created = $exists ? !empty($modSettings['bsf_rule_created']) : true;
		if ($new !== $old)
		{
			if ($exists && !is_writable($path))
				return 'write';
			if ($remove && $new === '' && $created)
			{
				if (@file_get_contents($path) !== $old || !@unlink($path))
					return 'write';
			}
			elseif (!bsfWriteHtaccess($path, $old, $new, $exists))
				return 'write';
		}
		updateSettings(array('bsf_rule_hash' => $remove ? '' : hash('sha256', $block), 'bsf_rule_created' => !$remove && $created ? 1 : 0));
		return 'ok';
	}
	finally
	{
		flock($lock, LOCK_UN);
		fclose($lock);
	}
}

/**
 * Every rule: one for the friendly folders, one per old board path (which covers
 * its page offsets and old topic paths beneath it), plus optional rules for
 * numeric board paths, old profile paths and old action paths.
 */
function bsfAliasRules($server, $prefix = '')
{
	global $modSettings;
	$patterns = array('(?:' . implode('|', bsfRewriteNamespaces()) . ')/');
	$aliases = json_decode($modSettings['bsf_aliases'] ?? '{}', true);
	foreach (array_keys(is_array($aliases) ? array_change_key_case($aliases, CASE_LOWER) : array()) as $alias)
	{
		$alias = (string) $alias;
		// Same rule as BsfUrls::ALIAS. Kept here so package scripts never depend on
		// whichever version of the main class is already loaded during an upgrade.
		if (preg_match("#^(?=.*[a-z0-9])[a-z0-9_~!*'()\$-]{1,128}\$#D", $alias))
			$patterns[] = str_replace('\-', '-', preg_quote($alias, '~')) . '(?:/.*)?$';
	}
	if (!empty($modSettings['bsf_legacy_numeric']))
		$patterns[] = '[1-9][0-9]{0,9}(?:/.*)?$';
	if (!empty($modSettings['bsf_legacy_profiles']))
		$patterns[] = 'profile/[^/]+/?$';
	$actions = json_decode($modSettings['bsf_legacy_actions'] ?? '[]', true);
	$actions = array_values(array_filter(is_array($actions) ? $actions : array(), function ($a) {
		return is_string($a) && preg_match('~^[a-z0-9][a-z0-9_.-]{0,63}$~D', $a);
	}));
	foreach (array_chunk($actions, 10) as $group)
		$patterns[] = '(?:' . implode('|', array_map(function ($a) { return str_replace('\-', '-', preg_quote($a, '~')); }, $group)) . ')/?$';

	$rules = array();
	foreach ($patterns as $pattern)
	{
		if ($server === 'apache')
		{
			// Never take over real files or folders.
			$rules[] = 'RewriteCond %{REQUEST_FILENAME} !-f';
			$rules[] = 'RewriteCond %{REQUEST_FILENAME} !-d';
			$rules[] = 'RewriteRule ^' . $pattern . ' index.php?bsf_route=1 [QSA,L]';
		}
		else
			$rules[] = "\t" . 'rewrite "^' . $prefix . '/' . $pattern . '" ' . $prefix . '/index.php?bsf_route=1 last;';
	}
	// Nginx: only when no real file or folder exists at that path.
	if ($server !== 'apache' && $rules)
		$rules = array_merge(array('if (!-e $request_filename) {'), $rules, array('}'));
	return $rules;
}

/** Atomically replaces the forum .htaccess if it still holds $old. */
function bsfWriteHtaccess($path, $old, $new, $exists)
{
	global $boarddir;
	$tmp = @tempnam($boarddir, '.ht-bsf-');
	if (!$tmp)
		return false;
	try
	{
		return !(realpath(dirname($tmp)) !== realpath($boarddir) || file_put_contents($tmp, $new) !== strlen($new)
			|| !chmod($tmp, $exists ? fileperms($path) & 0777 : 0644)
			|| ($exists && (fileowner($path) !== fileowner($tmp) || filegroup($path) !== filegroup($tmp)))
			|| is_link($path) || ($exists ? @file_get_contents($path) !== $old : file_exists($path)) || !@rename($tmp, $path));
	}
	finally
	{
		if (is_file($tmp))
			@unlink($tmp);
	}
}

/**
 * Finds the rewrite block the Pretty URLs mod wrote into the forum .htaccess.
 * Returns 'none', 'found' or 'unsafe' (markers present but not as one block).
 */
function bsfPrettyBlock(&$content = null)
{
	global $boarddir;
	$path = $boarddir . '/.htaccess';
	clearstatcache(true, $path);
	$content = is_file($path) && !is_link($path) ? @file_get_contents($path) : '';
	if ($content === false || $content === '' || (strpos($content, '# PRETTYURLS MOD BEGINS') === false && strpos($content, '# PRETTYURLS MOD ENDS') === false))
		return 'none';
	if (substr_count($content, '# PRETTYURLS MOD BEGINS') !== 1 || substr_count($content, '# PRETTYURLS MOD ENDS') !== 1
		|| !preg_match('~^[ \t]*# PRETTYURLS MOD BEGINS.*?# PRETTYURLS MOD ENDS[^\r\n]*(?:\r?\n)?~ms', $content))
		return 'unsafe';
	return 'found';
}

/**
 * Retires Pretty URLs: switches its output filters off and removes its block
 * from .htaccess, keeping a copy in .htaccess.bsf-backup. Everything outside
 * the block is left untouched. Returns ok, none, unsafe or write.
 */
function bsfRetirePretty()
{
	global $boarddir, $cachedir, $modSettings;
	if (!empty($modSettings['pretty_enable_filters']))
		updateSettings(array('pretty_enable_filters' => 0));
	$lock = @fopen($cachedir . '/bsf-rewrite.lock', 'c+b');
	if (!$lock || !flock($lock, LOCK_EX))
		return 'write';
	try
	{
		$state = bsfPrettyBlock($old);
		if ($state !== 'found')
			return $state;
		$path = $boarddir . '/.htaccess';
		$new = preg_replace('~^[ \t]*# PRETTYURLS MOD BEGINS.*?# PRETTYURLS MOD ENDS[^\r\n]*(?:\r?\n)?~ms', '', $old, 1);
		if (!is_writable($path) || @file_put_contents($boarddir . '/.htaccess.bsf-backup', $old) !== strlen($old))
			return 'write';
		@chmod($boarddir . '/.htaccess.bsf-backup', 0600);
		return bsfWriteHtaccess($path, $old, $new, true) ? 'ok' : 'write';
	}
	finally
	{
		flock($lock, LOCK_UN);
		fclose($lock);
	}
}

