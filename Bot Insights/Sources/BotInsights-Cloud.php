<?php
/**
 * Bot Insights - Cloudflare credentials (admin only).
 * @package BotInsights
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.4.1
 */
if (!defined('SMF'))
	die('No direct access...');

function bi_cf_valid_token($token)
{
	return is_string($token) && preg_match('/^[A-Za-z0-9._-]{16,512}$/D', $token) === 1;
}

function bi_cf_inside($path, $root)
{
	return $path === $root || strpos($path, rtrim($root, '/') . '/') === 0;
}

/** Private account home, never a web directory or a temporary directory. */
function bi_cf_home()
{
	global $boarddir;

	if (DIRECTORY_SEPARATOR !== '/' || empty($_SERVER['DOCUMENT_ROOT']) || empty($boarddir))
		return '';
	$doc = @realpath($_SERVER['DOCUMENT_ROOT']);
	$board = @realpath($boarddir);
	if ($doc === false || $board === false || $doc === '/' || $board === '/')
		return '';
	$homes = array();
	// cPanel may not expose HOME to LiteSpeed/PHP-FPM.
	if (preg_match('~^(/home[0-9]*/[^/]+)(?:/|$)~', $doc, $match))
		$homes[] = $match[1];
	$homes[] = (string) getenv('HOME');
	// The account PHP runs as knows its own home, even where HOME isn't passed on.
	if (function_exists('posix_getpwuid') && function_exists('posix_geteuid'))
		$homes[] = (string) (@posix_getpwuid(posix_geteuid())['dir'] ?? '');
	foreach ($homes as $candidate)
	{
		if ($candidate === '' || $candidate[0] !== '/')
			continue;
		$home = @realpath($candidate);
		if ($home === false || $home === '/' || dirname($home) === '/' || !@is_dir($home)
			|| !bi_cf_inside($doc, $home) || !bi_cf_inside($board, $home)
			|| bi_cf_inside($home, $doc) || bi_cf_inside($home, $board)
			|| bi_cf_inside($home, '/tmp') || bi_cf_inside($home, '/var/tmp')
			// Plesk keeps its accounts in /var/www/vhosts, which isn't a web folder itself.
			|| preg_match('~/(?:public_html|public|htdocs|httpdocs|wwwroot|www|web)(?:/|$)~i', preg_replace('~^/var/www/vhosts(?=/[^/]+)~', '', $home)))
			continue;
		return $home;
	}
	return '';
}

function bi_cf_dir_path()
{
	global $boarddir;
	$home = bi_cf_home();
	$board = empty($boarddir) ? false : @realpath($boarddir);
	return $home === '' || $board === false ? '' : $home . '/.boredskull-bot-insights-' . substr(hash('sha256', $board), 0, 32);
}

/** A separate owner-only directory per forum. Reject symlinks and broad modes. */
function bi_cf_dir($create = false)
{
	$dir = bi_cf_dir_path();
	if ($dir === '')
		return '';
	clearstatcache(true, $dir);
	if (@is_link($dir))
		return '';
	if (!@is_dir($dir))
	{
		if (!$create || !@mkdir($dir, 0700))
			return '';
		clearstatcache(true, $dir);
	}
	$mode = @fileperms($dir);
	if (@is_link($dir) || @realpath($dir) !== $dir || $mode === false || ($mode & 0077) !== 0
		|| (function_exists('posix_geteuid') && @fileowner($dir) !== posix_geteuid()))
		return '';
	return $dir;
}

/** Never follow a symbolic link or accept a file readable by other users. */
function bi_cf_private_file($path)
{
	clearstatcache(true, $path);
	if (@is_link($path) || !@is_file($path))
		return false;
	$mode = @fileperms($path);
	return $mode !== false && ($mode & 0077) === 0
		&& (!function_exists('posix_geteuid') || @fileowner($path) === posix_geteuid());
}

function bi_cf_storage_available()
{
	$path = bi_cf_dir_path();
	if ($path === '')
		return false;
	if (@is_link($path) || @file_exists($path))
	{
		$dir = bi_cf_dir();
		if ($dir === '' || !@is_writable($dir))
			return false;
		$file = $dir . '/cloudflare-token';
		return !@is_link($file) && (!@file_exists($file) || bi_cf_private_file($file));
	}
	return @is_writable(dirname($path));
}

function bi_cf_saved_token()
{
	$dir = bi_cf_dir();
	if ($dir === '')
		return '';
	$file = $dir . '/cloudflare-token';
	if (!bi_cf_private_file($file))
		return '';
	$token = @file_get_contents($file, false, null, 0, 513);
	return bi_cf_valid_token($token) ? $token : '';
}

/** Environment takes precedence. Never copy its token to the private file. */
function bi_cf_credentials()
{
	$env = (string) getenv('BOT_INSIGHTS_CF_TOKEN');
	if ($env !== '')
		return array('source' => 'environment', 'token' => bi_cf_valid_token($env) ? $env : '');
	$saved = bi_cf_saved_token();
	return array('source' => $saved === '' ? 'none' : 'saved', 'token' => $saved);
}

/** Atomically replace the token, with restrictive permissions from creation. */
function bi_cf_save_token($token)
{
	if (!bi_cf_valid_token($token) || (string) getenv('BOT_INSIGHTS_CF_TOKEN') !== '')
		return false;
	$dir = bi_cf_dir(true);
	if ($dir === '' || !@is_writable($dir))
		return false;
	$path = $dir . '/cloudflare-token';
	if (@is_link($path) || (@file_exists($path) && !bi_cf_private_file($path)))
		return false;
	try
	{
		$tmp = $dir . '/.token-' . bin2hex(random_bytes(16));
	}
	catch (Exception $e)
	{
		return false;
	}
	$old = umask(0077);
	$fp = @fopen($tmp, 'xb');
	umask($old);
	if ($fp === false)
		return false;
	$ok = @chmod($tmp, 0600) && bi_cf_private_file($tmp)
		&& @fwrite($fp, $token) === strlen($token) && @fflush($fp);
	$ok = @fclose($fp) && $ok;
	if ($ok && !@is_link($path) && (!@file_exists($path) || bi_cf_private_file($path)) && @rename($tmp, $path))
		return bi_cf_private_file($path);
	@unlink($tmp);
	return false;
}

function bi_cf_has_saved_file()
{
	$dir = bi_cf_dir();
	return $dir !== '' && (@is_file($dir . '/cloudflare-token') || @is_link($dir . '/cloudflare-token'));
}

/** Never remove an externally managed environment variable. */
function bi_cf_remove_token()
{
	$dir = bi_cf_dir();
	if ($dir === '')
		return false;
	$path = $dir . '/cloudflare-token';
	if (@is_link($path) || (@file_exists($path) && !bi_cf_private_file($path)))
		return false;
	if (@file_exists($path) && !@unlink($path))
		return false;
	// Only goes if it's empty.
	@rmdir($dir);
	return true;
}

/** Require HTTPS; do not trust arbitrary client-supplied forwarding headers. */
function bi_cf_https()
{
	global $boardurl, $scripturl;
	$https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
	return strtolower((string) parse_url((string) $boardurl, PHP_URL_SCHEME)) === 'https'
		&& strtolower((string) parse_url((string) $scripturl, PHP_URL_SCHEME)) === 'https'
		&& (in_array($https, array('on', '1', 'true'), true) || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443' || bi_cf_local_proxy_https());
}

/** A web server passing requests on to another one on the same machine or network, as many hosts have. Only that one is believed. */
function bi_cf_local_proxy_https()
{
	// SMF puts the visitor's address in REMOTE_ADDR and keeps the proxy's here.
	$peer = (string) ($_SERVER['BAN_CHECK_IP'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''));
	return filter_var($peer, FILTER_VALIDATE_IP) !== false && filter_var($peer, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
		&& strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/**
 * Do visitors' own addresses reach the forum? Judged by the request for this page.
 *
 * @return string bad: SMF sees Cloudflare's address instead; ok: it came through Cloudflare and SMF knows whose it is; none: it didn't come through Cloudflare
 */
function bi_cf_proxy()
{
	bi_load('Track');
	if (bi_cf_ip(bi_client_ip()))
		return 'bad';
	return empty($_SERVER['HTTP_CF_RAY']) ? 'none' : 'ok';
}

function bi_cf_valid_zone($zone)
{
	return is_string($zone) && preg_match('/^[a-f0-9]{32}$/iD', $zone) === 1;
}

function bi_cf_cache_key($zone, $token, $what = '')
{
	// Rotated credentials cannot read a previous token's cached analytics.
	return 'bi_cloud_v14_' . hash_hmac('sha256', strtolower($zone) . $what, $token);
}
