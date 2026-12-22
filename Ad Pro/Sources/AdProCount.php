<?php
/**
 * AdPro 1.2.0 - clicks, view counts, images, embeds, adding up, and the list of running ads.
 *
 * @package AdPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

require_once __DIR__ . '/AdProDisplay.php';

/** Public addresses used by the ads themselves. */
function adp_endpoint($sa)
{
	$int = function ($k) { return isset($_GET[$k]) && is_string($_GET[$k]) ? (int) $_GET[$k] : 0; };
	if ($sa === 'go')
		adp_click($int('c'));
	elseif ($sa === 'img')
		adp_serve_image($int('f'));
	elseif ($sa === 'embed')
		adp_embed(isset($_GET['place']) && is_string($_GET['place']) ? $_GET['place'] : '');
	else
		adp_seen();
}
function adp_not_here()
{
	loadLanguage('AdPro');
	fatal_lang_error('adp_missing', false, array(), 404);
}
function adp_end_output()
{
	while (ob_get_level())
		ob_end_clean();
}

/* ----- adding up ----- */

/** Moves the page counts into the campaign totals and daily statistics. Safe to run from several pages at once. */
function adp_add_up()
{
	global $smcFunc;
	$skip = array('db_error_skip' => true);
	$r = $smcFunc['db_query']('', 'SELECT MAX(id) FROM {db_prefix}adp_hits', $skip);
	$max = $r ? (int) ($smcFunc['db_fetch_row']($r)[0] ?? 0) : 0;
	if (!$max)
		return;
	$smcFunc['db_transaction']('begin');
	// Claim the rows first: a page doing the same at this moment finds none left.
	$batch = mt_rand(1, 2000000000);
	$ok = $smcFunc['db_query']('', 'UPDATE {db_prefix}adp_hits SET batch = {int:b} WHERE id <= {int:max} AND batch = 0', $skip + array('b' => $batch, 'max' => $max));
	$ids = array();
	if ($ok && adp_affected())
	{
		foreach (adp_rows('SELECT campaign_id, day, SUM(n) AS n FROM {db_prefix}adp_hits WHERE batch = {int:b} GROUP BY campaign_id, day ORDER BY campaign_id, day', array('b' => $batch)) as $row)
		{
			$id = (int) $row['campaign_id'];
			$n = (int) $row['n'];
			if ($id < 0)
			{
				$ok = $ok && $smcFunc['db_query']('', 'UPDATE {db_prefix}adp_share SET impressions = impressions + {int:n} WHERE id = {int:id}', $skip + array('n' => $n, 'id' => -$id));
				continue;
			}
			$ids[$id] = $id;
			$ok = $ok && $smcFunc['db_query']('', 'UPDATE {db_prefix}adp_campaigns SET impressions = impressions + {int:n} WHERE id = {int:id}', $skip + array('n' => $n, 'id' => $id));
			$ok = $ok && adp_stat($id, 'impressions', $n, (int) $row['day']);
		}
		$ok = $ok && $smcFunc['db_query']('', 'DELETE FROM {db_prefix}adp_hits WHERE id <= {int:max} AND batch = {int:b}', $skip + array('b' => $batch, 'max' => $max));
	}
	$smcFunc['db_transaction']($ok ? 'commit' : 'rollback');
	if ($ok && $ids)
		adp_check_bought(array_values($ids));
}

/** Adds to a campaign's figures for a day. */
function adp_stat($id, $field, $n, $day = 0)
{
	global $smcFunc;
	$day = $day ?: (int) date('Ymd');
	$add = 'UPDATE {db_prefix}adp_stats SET ' . ($field === 'clicks' ? 'clicks = clicks' : 'impressions = impressions') . ' + {int:n} WHERE campaign_id = {int:id} AND day = {int:day}';
	$p = array('n' => $n, 'id' => $id, 'day' => $day, 'db_error_skip' => true);
	if (!$smcFunc['db_query']('', $add, $p))
		return false;
	if (adp_affected())
		return true;
	$smcFunc['db_insert']('ignore', '{db_prefix}adp_stats', array('campaign_id' => 'int', 'day' => 'int', 'impressions' => 'int', 'clicks' => 'int'),
		array($id, $day, $field === 'impressions' ? $n : 0, $field === 'clicks' ? $n : 0), array('campaign_id', 'day'));
	if (!adp_affected()) // another request made the row first
		return (bool) $smcFunc['db_query']('', $add, $p);
	return true;
}

/** Ends campaigns that have delivered what was bought, and watches closely those that soon will have. */
function adp_check_bought($ids)
{
	global $sourcedir;
	$near = array();
	foreach (adp_live()['c'] as $c)
		if (!empty($c['near']))
			$near[$c['id']] = true;
	$rebuild = false;
	foreach (adp_rows('SELECT * FROM {db_prefix}adp_campaigns WHERE id IN ({array_int:ids}) AND state = {string:a} AND billing IN ({array_string:b}) AND quota > 0',
		array('ids' => $ids, 'a' => 'active', 'b' => array('impressions', 'clicks'))) as $c)
	{
		$left = (int) $c['quota'] - (int) $c[$c['billing']];
		if ($left <= 0)
		{
			require_once $sourcedir . '/AdProTasks.php';
			adp_finish($c);
			$rebuild = true;
		}
		elseif ($c['billing'] === 'impressions' && $left < 500 && !isset($near[(int) $c['id']]))
			$rebuild = true;
	}
	if ($rebuild)
		adp_flush_cache();
}

/* ----- the list of running ads ----- */

/** Call after any change to campaigns, places, packages or shared codes. */
function adp_flush_cache()
{
	global $modSettings;
	cache_put_data('adp_campaigns', null, 1);
	unset($modSettings['adp_live']);
	adp_live(true);
	adp_live();
}

/** Reads the list from the tables and keeps it in the adp_live setting. */
function adp_build_live()
{
	$places = array();
	foreach (adp_rows('SELECT id, slug, max_ads, style, positions FROM {db_prefix}adp_places WHERE active = 1') as $p)
		$places[$p['slug']] = array('id' => (int) $p['id'], 'max' => max(1, (int) $p['max_ads']), 'style' => $p['style'] === 'post' ? 'post' : 'box', 'positions' => $p['positions']);
	$live = array('v' => 2, 'p' => $places, 'c' => adp_running(), 's' => array(), 'f' => array());
	global $modSettings;
	if (!empty($modSettings['adp_share_enable']))
		$live['s'] = array_map('intval', array_column(adp_rows('SELECT member FROM {db_prefix}adp_share WHERE approved = 1 ORDER BY id LIMIT 2000'), 'member'));
	if (!empty($modSettings['adp_filler']))
		$live['f'] = array_values(array_diff(array_column(adp_rows('SELECT DISTINCT p.slug FROM {db_prefix}adp_places AS p INNER JOIN {db_prefix}adp_packages AS k ON (k.place_id = p.id AND k.active = 1)
			WHERE p.active = 1'), 'slug'), array('after_post', 'between_categories', 'link_words')));
	if (!$live['c'] && !$live['s'] && !$live['f'])
	{
		updateSettings(array('adp_live' => '-'));
		adp_public_images(array());
		return array();
	}
	$live['c'] = adp_public_images($live['c']);
	$json = json_encode($live);
	// A setting holds up to 64 KB. Long texts and codes are left out first and read when that ad is shown.
	if (strlen($json) > 40000)
	{
		$small = $live;
		foreach ($small['c'] as $i => $c)
			if (strlen(($c['html'] ?? '') . ($c['body'] ?? '')) > 60)
			{
				unset($small['c'][$i]['html'], $small['c'][$i]['body']);
				$small['c'][$i]['more'] = 1;
			}
		$json = json_encode($small);
		if (strlen($json) > 60000)
			$json = json_encode(array('c' => array(), 'q' => 1) + $live);
	}
	updateSettings(array('adp_live' => $json));
	return $live;
}

/** Every campaign that can run now or later, with only the rules it uses. */
function adp_running()
{
	$out = array();
	foreach (adp_rows('SELECT c.id, c.member, c.type, c.title, c.body, c.url, c.image_id, c.html, c.keywords, c.positions, c.target_groups, c.exclude_groups, c.target_boards,
			c.countries, c.device, c.days_mask, c.hour_from, c.hour_to, c.freq_cap, c.weight, c.starts, c.ends, c.billing, c.quota, c.impressions, c.clicks,
			p.slug, p.width, p.height, f.width AS img_w, f.height AS img_h, f.path, f.mime
		FROM {db_prefix}adp_campaigns AS c
			INNER JOIN {db_prefix}adp_places AS p ON (p.id = c.place_id AND p.active = 1)
			LEFT JOIN {db_prefix}adp_files AS f ON (f.id = c.image_id)
		WHERE c.state = {string:active} AND (c.ends = 0 OR c.ends > {int:now}) ORDER BY c.id', array('active' => 'active', 'now' => time())) as $c)
	{
		$left = in_array($c['billing'], array('impressions', 'clicks'), true) ? (int) $c['quota'] - (int) $c[$c['billing']] : 1;
		if ($left <= 0 || ($c['type'] !== 'html' && !adp_valid_url($c['url'])))
			continue;
		$row = array('id' => (int) $c['id'], 'slug' => $c['slug'], 'type' => $c['type']);
		foreach (array('member', 'image_id', 'days_mask', 'freq_cap', 'starts', 'ends') as $k)
			if ((int) $c[$k])
				$row[$k] = (int) $c[$k];
		if ($c['starts'] <= time())
			unset($row['starts']);
		foreach (array('title', 'keywords', 'positions', 'target_groups', 'exclude_groups', 'target_boards', 'countries') as $k)
			if ((string) $c[$k] !== '')
				$row[$k] = $c[$k];
		$row += array('title' => '');
		if ($c['type'] === 'html')
			$row['html'] = $c['html'];
		else
			$row += array('body' => $c['body'], 'url' => $c['url']);
		if ($c['device'] === 'mobile' || $c['device'] === 'desktop')
			$row['device'] = $c['device'];
		if ((int) $c['hour_from'] !== (int) $c['hour_to'] && (int) $c['hour_from'] >= 0 && (int) $c['hour_to'] >= 0)
			$row['hours'] = array((int) $c['hour_from'], (int) $c['hour_to']);
		$weight = max(1, min(100, (int) $c['weight'] ?: 10));
		if ($weight !== 10)
			$row['weight'] = $weight;
		if ($c['type'] === 'banner')
			$row['size'] = array((int) ($c['img_w'] ?: $c['width']), (int) ($c['img_h'] ?: $c['height']));
		if ($c['billing'] === 'impressions' && $left < 500)
			$row['near'] = 1;
		if (!empty($row['image_id']) && preg_match('/^([a-f0-9]{32})\.bin$/D', (string) $c['path'], $m) && isset(adp_image_types()[$c['mime']]))
			$row['file'] = $m[1] . '.' . adp_image_types()[$c['mime']];
		$out[] = $row;
	}
	return $out;
}

function adp_image_types()
{
	return array('image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp');
}

/**
 * Copies running ads' images to Themes/default/images/adpro, where the web server sends them without starting SMF, and
 * removes the others. Images that can't be copied keep coming from the private folder.
 */
function adp_public_images($campaigns)
{
	$dir = adp_public_dir();
	$keep = array();
	foreach ($campaigns as $i => $c)
	{
		if (empty($c['file']))
			continue;
		$to = $dir . '/' . $c['file'];
		if ($dir === '' || (!is_dir($dir) && !@mkdir($dir, 0755, true)) || (!is_file($to) && !@copy(adp_storage() . '/' . substr($c['file'], 0, 32) . '.bin', $to)))
		{
			unset($campaigns[$i]['file']);
			continue;
		}
		@chmod($to, 0644);
		$keep[$c['file']] = true;
	}
	if ($keep && !is_file($dir . '/index.php'))
		@file_put_contents($dir . '/index.php', "<?php\nheader('Location: ../../../../index.php');\n");
	foreach ($dir !== '' ? (array) glob($dir . '/*.*') : array() as $f)
		if (preg_match('~/([a-f0-9]{32}\.(?:png|jpg|gif|webp))$~D', (string) $f, $m) && !isset($keep[$m[1]]))
			@unlink($f);
	return $campaigns;
}

function adp_public_dir()
{
	global $settings;
	// Scheduled tasks run without a theme.
	$theme = $settings['default_theme_dir'] ?? adp_row('SELECT value FROM {db_prefix}themes WHERE id_theme = 1 AND id_member = 0 AND variable = {string:v}', array('v' => 'theme_dir'))['value'] ?? '';
	return $theme !== '' && is_dir($theme . '/images') ? $theme . '/images/adpro' : '';
}

/* ----- clicks, views, images, embeds ----- */

/** Viewable impressions: the browser reports ads that were at least half in view for a second. */
function adp_seen()
{
	adp_end_output();
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
		adp_seen_count(isset($_POST['t']) && is_string($_POST['t']) ? $_POST['t'] : '', isset($_POST['i']) && is_string($_POST['i']) ? $_POST['i'] : '');
	http_response_code(204);
	exit;
}

/** Counts the reported ads that this visitor's page really showed. Returns how many were counted. */
function adp_seen_count($t, $ids)
{
	if (!preg_match('/^[a-f0-9]{16}$/D', $t) || !isset($_SESSION['adp_v'][$t]) || adp_is_bot())
		return 0;
	$n = 0;
	foreach (array_slice(array_unique(adp_csv_groups($ids)), 0, 50) as $id)
		if (!empty($_SESSION['adp_v'][$t][$id]))
		{
			// Each rendering can be counted once.
			$_SESSION['adp_v'][$t][$id]--;
			$GLOBALS['adp_impressions'][$id] = ($GLOBALS['adp_impressions'][$id] ?? 0) + 1;
			$n++;
		}
	adp_flush();
	return $n;
}

/** Click: counted once per visitor per campaign per day, never for bots or the advertiser, then a redirect. */
function adp_click($id)
{
	global $smcFunc, $user_info;
	$c = adp_row('SELECT * FROM {db_prefix}adp_campaigns WHERE id = {int:id}', array('id' => $id));
	// Only links that staff let through may redirect. Anything else (pending, rejected, unpaid, or changed after the
	// campaign finished) would make the forum forward visitors wherever someone likes. Owners and staff can test theirs.
	$ran = in_array($c['state'] ?? '', array('active', 'expired', 'paused'), true) && empty($c['recheck']);
	$own = $c && !$user_info['is_guest'] && (int) $c['member'] === (int) $user_info['id'];
	if (!$c || !adp_valid_url($c['url']) || (!$ran && ($user_info['is_guest'] || (!$own && !allowedTo('adpro_manage')))))
		adp_not_here();
	if ($ran && !$own && !adp_is_bot())
	{
		$who = $user_info['is_guest'] ? 'g' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '') : 'm' . (int) $user_info['id'];
		$smcFunc['db_insert']('ignore', '{db_prefix}adp_seen', array('hash' => 'string', 'stamp' => 'int'), array(hash('sha256', $id . '|' . date('Ymd') . '|' . $who), time()), array('hash'));
		if (adp_affected())
		{
			adp_query('UPDATE {db_prefix}adp_campaigns SET clicks = clicks + 1 WHERE id = {int:id}', array('id' => $id));
			adp_stat($id, 'clicks', 1);
			if ($c['billing'] === 'clicks')
				adp_check_bought(array($id));
		}
	}
	adp_end_output();
	header('Cache-Control: no-store');
	header('Referrer-Policy: origin');
	header('Location: ' . adp_utm_url($c), true, 302);
	exit;
}

/** Adds utm_source, utm_medium and utm_campaign to the advertiser's link (setting), unless it already has UTM tags. */
function adp_utm_url($c)
{
	global $modSettings, $boardurl;
	$url = (string) $c['url'];
	if (empty($modSettings['adp_utm']) || stripos($url, 'utm_source=') !== false)
		return $url;
	$source = trim((string) ($modSettings['adp_utm_source'] ?? ''));
	if ($source === '')
		$source = (string) parse_url($boardurl, PHP_URL_HOST);
	$tags = http_build_query(array('utm_source' => $source, 'utm_medium' => $c['type'] === 'links' ? 'link' : (string) $c['type'],
		'utm_campaign' => adp_file_name($c['name']) ?: 'ad-' . (int) $c['id']), '', '&', PHP_QUERY_RFC3986);
	$hash = '';
	if (($p = strpos($url, '#')) !== false)
	{
		$hash = substr($url, $p);
		$url = substr($url, 0, $p);
	}
	return $url . (strpos($url, '?') === false ? '?' : '&') . $tags . $hash;
}
/** A campaign name as letters, numbers and dashes. */
function adp_file_name($name)
{
	return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(preg_replace('~&#\d{4,7};~', '', (string) $name))), '-');
}

function adp_storage()
{
	global $modSettings, $boarddir;
	return rtrim(!empty($modSettings['adp_storage']) ? $modSettings['adp_storage'] : $boarddir . '/adpro_files', '/\\');
}

function adp_serve_image($id)
{
	$f = adp_row('SELECT * FROM {db_prefix}adp_files WHERE id = {int:id}', array('id' => $id));
	if (!$f || !preg_match('/^[a-f0-9]{32}\.bin$/D', $f['path']) || !is_file(adp_storage() . '/' . $f['path']))
		adp_not_here();
	$etag = 'adp-' . (int) $f['id'] . '-' . (int) $f['stamp'];
	adp_end_output();
	header_remove('Pragma');
	header_remove('Expires');
	header('X-Content-Type-Options: nosniff');
	header('Cache-Control: public, max-age=2592000');
	header('ETag: "' . $etag . '"');
	if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH'], '" ') === $etag)
	{
		header('HTTP/1.1 304 Not Modified');
		exit;
	}
	header('Content-Type: ' . $f['mime']);
	header('Content-Length: ' . filesize(adp_storage() . '/' . $f['path']));
	readfile(adp_storage() . '/' . $f['path']);
	exit;
}

/** A bare page with one place, for <iframe> use outside the forum. */
function adp_embed($slug)
{
	global $settings, $context, $scripturl;
	loadLanguage('AdProAds');
	$context['adp_active'] = true;
	$html = adp_place_html($slug);
	adp_end_output();
	// SMF's frame protection (X-Frame-Options / frame-ancestors) is right for the forum, but this page
	// exists to be framed by other sites. It holds nothing but the ad.
	header_remove('X-Frame-Options');
	header_remove('Content-Security-Policy');
	header('Content-Type: text/html; charset=UTF-8');
	header('X-Robots-Tag: noindex');
	$url = adp_h($settings['default_theme_url']);
	echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="robots" content="noindex"><base target="_blank"><link rel="stylesheet" href="', $url, '/css/adpro-ads.css"></head><body class="adp_embed">', $html;
	if (adp_viewable())
		echo '<script>var smf_scripturl = ', json_encode($scripturl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES), ';</script><script src="', $url, '/scripts/adpro-view.js" defer></script>';
	echo '</body></html>';
	exit;
}
