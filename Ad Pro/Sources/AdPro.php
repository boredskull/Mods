<?php
/**
 * AdPro 1.1.1 - ad display engine, tracking, hooks and helpers.
 * Ads are placed with hooks only: template layers, the topic message loop and a light output filter.
 *
 * @package AdPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

if (!defined('ADP_VERSION'))
	define('ADP_VERSION', '1.1.1');

/* =========================================================================
 * Helpers
 * ====================================================================== */

function adp_h($s)
{
	return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function adp_in($data, $key)
{
	return isset($data[$key]) && is_string($data[$key]) ? trim($data[$key]) : '';
}
function adp_get($key)
{
	return html_entity_decode(adp_in($_GET, $key), ENT_QUOTES, 'UTF-8');
}
function adp_len($s)
{
	return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen(utf8_decode($s));
}
function adp_error($key)
{
	loadLanguage('AdPro');
	fatal_lang_error('adp_' . $key, false);
}
function adp_member()
{
	global $user_info;
	if ($user_info['is_guest'])
		is_not_guest();
	return (int) $user_info['id'];
}
function adp_query($sql, $params = array())
{
	global $smcFunc;
	return $smcFunc['db_query']('', $sql, $params);
}
function adp_rows($sql, $params = array())
{
	global $smcFunc;
	$r = adp_query($sql, $params);
	$rows = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$rows[] = $row;
	$smcFunc['db_free_result']($r);
	return $rows;
}
function adp_row($sql, $params = array())
{
	$rows = adp_rows($sql, $params);
	return $rows ? $rows[0] : array();
}
function adp_affected()
{
	global $smcFunc;
	return (int) $smcFunc['db_affected_rows']();
}
function adp_insert($table, $data)
{
	global $smcFunc;
	$types = array();
	foreach ($data as $k => $v)
		$types[$k] = is_int($v) ? 'int' : 'string';
	$table = '{db_prefix}adp_' . $table;
	$smcFunc['db_insert']('insert', $table, $types, array(array_values($data)), array('id'));
	return (int) $smcFunc['db_insert_id']($table, 'id');
}
function adp_update($table, $id, $data)
{
	$sets = array();
	foreach ($data as $k => $v)
		$sets[] = $k . ' = {' . (is_int($v) ? 'int' : 'string') . ':' . $k . '}';
	adp_query('UPDATE {db_prefix}adp_' . $table . ' SET ' . implode(', ', $sets) . ' WHERE id = {int:adp_id}', $data + array('adp_id' => (int) $id));
}
function adp_amount($value, $empty = null)
{
	$value = str_replace(',', '', trim((string) $value));
	if ($value === '' && $empty !== null)
		return $empty;
	if (!preg_match('/^([0-9]{1,6})(?:\.([0-9]{1,2}))?$/D', $value, $m))
		adp_error('invalid');
	return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
}
function adp_decimal($minor)
{
	return number_format($minor / 100, 2, '.', '');
}
function adp_ints($s)
{
	return array_values(array_unique(array_filter(array_map('intval', is_array($s) ? $s : explode(',', (string) $s)), function ($v) { return $v !== 0 || false; })));
}
/** Membergroup ids from a checkbox list (allows 0 and -1). */
function adp_groups_from($list)
{
	$out = array();
	foreach ((array) $list as $g)
		if (is_scalar($g) && preg_match('/^-?[0-9]{1,5}$/D', (string) $g))
			$out[] = (int) $g;
	return implode(',', array_unique($out));
}
function adp_csv_groups($s)
{
	$out = array();
	foreach (explode(',', (string) $s) as $g)
		if (preg_match('/^-?[0-9]+$/D', trim($g)))
			$out[] = (int) $g;
	return $out;
}
function adp_countries($s)
{
	$out = array();
	foreach (preg_split('/[\s,]+/', strtoupper((string) $s)) as $c)
		if (preg_match('/^[A-Z]{2}$/D', $c))
			$out[] = $c;
	return implode(',', array_unique($out));
}
function adp_valid_url($url)
{
	return strlen($url) <= 255 && preg_match('~^https?://[^\s<>"]+$~iD', $url) && filter_var($url, FILTER_VALIDATE_URL);
}
function adp_go($sa, $id = 0)
{
	redirectexit('action=adpro;sa=' . $sa . ($id ? ';id=' . (int) $id : ''));
}
function adp_place($id)
{
	return adp_row('SELECT * FROM {db_prefix}adp_places WHERE id = {int:id}', array('id' => (int) $id));
}
function adp_package($id)
{
	return adp_row('SELECT * FROM {db_prefix}adp_packages WHERE id = {int:id}', array('id' => (int) $id));
}
function adp_campaign($id)
{
	return adp_row('SELECT * FROM {db_prefix}adp_campaigns WHERE id = {int:id}', array('id' => (int) $id));
}
/** A campaign the current member may manage: their own, or any for staff. */
function adp_my_campaign($id)
{
	$c = adp_campaign($id);
	if (!$c || ((int) $c['member'] !== adp_member() && !allowedTo('adpro_manage')))
		adp_error('missing');
	return $c;
}
function adp_order($id)
{
	$o = adp_row('SELECT * FROM {db_prefix}adp_orders WHERE id = {int:id}', array('id' => (int) $id));
	if (!$o || ((int) $o['member'] !== adp_member() && !allowedTo('adpro_manage')))
		adp_error('missing');
	return $o;
}
function adp_order_raw($id)
{
	return adp_row('SELECT * FROM {db_prefix}adp_orders WHERE id = {int:id}', array('id' => (int) $id));
}
function adp_types()
{
	return array('banner', 'text', 'sponsored', 'html', 'links');
}
function adp_billings()
{
	return array('impressions', 'clicks', 'days', 'flat');
}
function adp_flush_cache()
{
	cache_put_data('adp_campaigns', null, 1);
	adp_live(true);
}
function adp_load_common()
{
	global $sourcedir;
	loadLanguage('AdPro');
	require_once $sourcedir . '/AdProPayments.php';
	require_once $sourcedir . '/AdProTasks.php';
}

/* =========================================================================
 * Hooks
 * ====================================================================== */

/** integrate_actions */
function adp_actions(&$actions)
{
	$actions['adpro'] = array('AdPro.php', 'adp_main');
}

/** integrate_menu_buttons: "Advertise" after the member list, for members who can buy. */
function adp_buttons(&$buttons)
{
	global $txt, $scripturl, $modSettings;
	if (empty($modSettings['adp_menu']) || !allowedTo('adpro_buy'))
		return;
	loadLanguage('AdPro');
	$button = array('title' => $txt['adp_advertise'], 'href' => $scripturl . '?action=adpro', 'show' => true, 'sub_buttons' => array(), 'icon' => 'stats');
	$after = isset($buttons['mlist']) ? 'mlist' : (isset($buttons['calendar']) ? 'calendar' : '');
	if ($after === '')
	{
		$buttons['adpro'] = $button;
		return;
	}
	$new = array();
	foreach ($buttons as $k => $v)
	{
		$new[$k] = $v;
		if ($k === $after)
			$new['adpro'] = $button;
	}
	$buttons = $new;
}

/** integrate_load_permissions */
function adp_permissions(&$permissionGroups, &$permissionList)
{
	loadLanguage('AdPro');
	$permissionGroups['membergroup'][] = 'adpro';
	foreach (array('buy', 'manage', 'hide') as $p)
		$permissionList['membergroup']['adpro_' . $p] = array(false, 'adpro');
}

/** integrate_load_illegal_guest_permissions: guests can't buy, manage or go ad-free. */
function adp_illegal_guest_permissions()
{
	global $context;
	$context['non_guest_permissions'] = array_merge((array) ($context['non_guest_permissions'] ?? array()), array('adpro_buy', 'adpro_manage', 'adpro_hide'));
}

/** integrate_admin_areas */
function adp_admin_areas(&$admin_areas)
{
	global $txt;
	loadLanguage('AdPro');
	$admin_areas['config']['areas']['adpro'] = array(
		'label' => $txt['adp_name'],
		'file' => 'AdProAdmin.php',
		'function' => 'adp_admin',
		'icon' => 'stats',
		'permission' => array('admin_forum', 'adpro_manage'),
		'subsections' => array(
			'overview' => array($txt['adp_admin_overview'], 'adpro_manage'),
			'campaigns' => array($txt['adp_admin_campaigns'], 'adpro_manage'),
			'orders' => array($txt['adp_admin_orders'], 'adpro_manage'),
			'packages' => array($txt['adp_admin_packages'], 'adpro_manage'),
			'coupons' => array($txt['adp_admin_coupons'], 'adpro_manage'),
			'places' => array($txt['adp_admin_places'], 'adpro_manage'),
			'reports' => array($txt['adp_admin_reports'], 'adpro_manage'),
			'share' => array($txt['adp_admin_share'], 'adpro_manage'),
			'import' => array($txt['adp_admin_import'], 'admin_forum'),
			'settings' => array($txt['adp_admin_settings'], 'admin_forum'),
		),
	);
}

/** integrate_credits */
function adp_credits()
{
	global $context, $txt;
	loadLanguage('AdPro');
	$context['copyrights']['mods'][] = sprintf($txt['adp_credits'], ADP_VERSION);
}

/** integrate_whos_online */
function adp_whos_online($actions)
{
	global $txt, $scripturl;
	if (!isset($actions['action']) || $actions['action'] !== 'adpro')
		return '';
	loadLanguage('AdPro');
	return sprintf($txt['adp_who'], $scripturl . '?action=adpro');
}

/** integrate_fetch_alerts */
function adp_fetch_alerts(&$alerts, &$formats)
{
	global $scripturl;
	$found = false;
	foreach ($alerts as $id => $a)
	{
		if ($a['content_type'] !== 'adpro')
			continue;
		$found = true;
		$isOrder = in_array($a['content_action'], array('order_paid', 'order_cancelled', 'order_refunded', 'staff_new_order', 'staff_paid'), true);
		if ($a['content_action'] === 'waitlist_open')
			$url = $scripturl . '?action=adpro;sa=buy;package=' . (int) $a['content_id'];
		elseif ($a['content_action'] === 'staff_share')
			$url = $scripturl . '?action=admin;area=adpro;sa=share';
		elseif ($a['content_action'] === 'staff_review')
			$url = $scripturl . '?action=admin;area=adpro;sa=campaigns;edit=' . (int) $a['content_id'];
		else
			$url = $scripturl . '?action=adpro;sa=' . ($isOrder ? 'order' : 'campaign') . ';id=' . (int) $a['content_id'];
		$label = isset($a['extra']['label']) ? (string) $a['extra']['label'] : '#' . (int) $a['content_id'];
		$alerts[$id]['extra']['content_link'] = '<a href="' . $url . '">' . adp_h($label) . '</a>';
		$alerts[$id]['extra']['content_url'] = $url;
	}
	if ($found)
		loadLanguage('AdPro');
}

/** integrate_bsar_triggers (Automation Rules) */
function adp_bsar_triggers(&$types)
{
	global $txt;
	loadLanguage('AdPro');
	foreach (array('adp_order_paid', 'adp_campaign_approved', 'adp_campaign_expired') as $t)
		if (!isset($types[$t]))
			$types[$t] = $txt['adp_bsar_' . $t];
}

/* =========================================================================
 * Display: should this request show ads?
 * ====================================================================== */

function adp_request_ok()
{
	global $modSettings, $user_info, $context;
	static $ok = null;
	if ($ok !== null)
		return $ok;
	$ok = false;
	if (empty($modSettings['adp_enabled']) || isset($_REQUEST['xml']) || isset($_REQUEST['api']) || (defined('WIRELESS') && WIRELESS))
		return false;
	$action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
	$skip = array('admin', 'login', 'login2', 'logout', 'register', 'register2', 'signup', 'signup2', 'reminder', 'activate', 'dlattach', 'jsoption', 'keepalive',
		'verificationcode', 'xmlhttp', '.xml', 'helpadmin', 'jsmodify', 'quotefast', 'spellcheck', 'printpage', 'requestmembers', 'suggest', 'viewsmfile', 'moderate', 'pm');
	if (in_array($action, $skip, true))
		return false;
	if (!empty($user_info['is_admin']))
		return $ok = empty($modSettings['adp_hide_admins']);
	if (!$user_info['is_guest'] && allowedTo('adpro_hide'))
		return false;
	return $ok = true;
}

/** integrate_load_theme: adds the ad layers and loads the template. */
function adp_load_theme()
{
	global $context;
	if (!adp_request_ok() || empty($context['template_layers']) || !in_array('body', $context['template_layers'], true))
		return;
	loadLanguage('AdPro');
	loadTemplate('AdPro');
	loadCSSFile('adpro.css', array('minimize' => true, 'default_theme' => true), 'adp_css');
	if (adp_viewable())
		loadJavaScriptFile('adpro.js', array('minimize' => true, 'defer' => true, 'default_theme' => true), 'adp_js');
	$layers = array();
	foreach ($context['template_layers'] as $layer)
	{
		$layers[] = $layer;
		if ($layer === 'html')
			$layers[] = 'adp_outer';
		elseif ($layer === 'body')
			$layers[] = 'adp_inner';
	}
	$context['template_layers'] = $layers;
	$context['adp_active'] = true;
}

/* =========================================================================
 * Campaign selection
 * ====================================================================== */

/** All campaigns that could run now, cached for a minute. */
function adp_live($reset = false)
{
	static $live = null;
	if ($reset)
		return $live = null;
	if ($live !== null)
		return $live;
	$live = cache_get_data('adp_campaigns', 60);
	if (!is_array($live))
	{
		$live = adp_rows('SELECT c.id, c.member, c.type, c.title, c.body, c.url, c.image_id, c.html, c.keywords, c.positions, c.target_groups, c.exclude_groups, c.target_boards,
				c.countries, c.device, c.days_mask, c.hour_from, c.hour_to, c.freq_cap, c.weight, c.starts, c.ends, c.billing, c.quota, c.impressions, c.clicks,
				p.slug, p.width, p.height, p.positions AS place_positions, p.style, p.max_ads, f.width AS img_w, f.height AS img_h
			FROM {db_prefix}adp_campaigns AS c
				INNER JOIN {db_prefix}adp_places AS p ON (p.id = c.place_id AND p.active = 1)
				LEFT JOIN {db_prefix}adp_files AS f ON (f.id = c.image_id)
			WHERE c.state = {string:active}', array('active' => 'active'));
		cache_put_data('adp_campaigns', $live, 60);
	}
	return $live;
}

function adp_country()
{
	foreach (array('HTTP_CF_IPCOUNTRY', 'GEOIP_COUNTRY_CODE', 'HTTP_X_COUNTRY_CODE', 'MM_COUNTRY_CODE') as $k)
		if (!empty($_SERVER[$k]) && preg_match('/^[A-Z]{2}$/D', strtoupper($_SERVER[$k])))
			return strtoupper($_SERVER[$k]);
	if (function_exists('geoip_country_code_by_name') && !empty($_SERVER['REMOTE_ADDR']))
	{
		$c = @geoip_country_code_by_name($_SERVER['REMOTE_ADDR']);
		if (is_string($c) && preg_match('/^[A-Z]{2}$/D', $c))
			return $c;
	}
	return '';
}
function adp_is_mobile()
{
	return isset($_SERVER['HTTP_USER_AGENT']) && preg_match('~Mobile|Android|iPhone|iPod|Opera Mini|IEMobile|BlackBerry~i', $_SERVER['HTTP_USER_AGENT']);
}
function adp_is_bot()
{
	global $user_info;
	if (!empty($user_info['possibly_robot']))
		return true;
	$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
	return $ua === '' || (bool) preg_match('~bot|crawl|spider|slurp|facebookexternalhit|preview|monitor|curl|wget|python|headless|lighthouse~i', $ua);
}

/** Does a campaign pass every targeting rule for this visitor and page? */
function adp_eligible($c, $now = null)
{
	global $user_info, $board;
	$now = $now ?? time();
	if (((int) $c['starts'] && (int) $c['starts'] > $now) || ((int) $c['ends'] && (int) $c['ends'] <= $now))
		return false;
	if (($c['billing'] === 'impressions' && (int) $c['impressions'] >= (int) $c['quota']) || ($c['billing'] === 'clicks' && (int) $c['clicks'] >= (int) $c['quota']))
		return false;
	$groups = array_map('intval', (array) $user_info['groups']);
	$target = adp_csv_groups($c['target_groups']);
	if ($target && !array_intersect($target, $groups))
		return false;
	$exclude = adp_csv_groups($c['exclude_groups']);
	if ($exclude && array_intersect($exclude, $groups))
		return false;
	$boards = adp_csv_groups($c['target_boards']);
	if ($boards && (empty($board) || !in_array((int) $board, $boards, true)))
		return false;
	if ($c['countries'] !== '')
	{
		$cc = adp_country();
		if ($cc === '' || !in_array($cc, explode(',', $c['countries']), true))
			return false;
	}
	if (($c['device'] === 'mobile' && !adp_is_mobile()) || ($c['device'] === 'desktop' && adp_is_mobile()))
		return false;
	if ((int) $c['days_mask'] && !((int) $c['days_mask'] & (1 << ((int) date('N', $now) - 1))))
		return false;
	$from = (int) $c['hour_from'];
	$to = (int) $c['hour_to'];
	if ($from !== $to && $from >= 0 && $to >= 0)
	{
		$h = (int) date('G', $now);
		if ($from < $to ? ($h < $from || $h >= $to) : ($h < $from && $h >= $to))
			return false;
	}
	if ((int) $c['freq_cap'] && (int) ($_SESSION['adp_fc'][date('Ymd', $now)][(int) $c['id']] ?? 0) >= (int) $c['freq_cap'])
		return false;
	return true;
}

/** Does a positional campaign (between posts, between categories) run at position $pos? "3" = after #3, "*3" = every 3rd. */
function adp_position_match($csv, $pos)
{
	foreach (explode(',', (string) $csv) as $p)
	{
		$p = trim($p);
		if ($p === '')
			continue;
		if ($p[0] === '*')
		{
			$n = (int) substr($p, 1);
			if ($n > 0 && $pos % $n === 0)
				return true;
		}
		elseif ((int) $p === $pos)
			return true;
	}
	return false;
}

/**
 * Picks up to $n campaigns for a place by weight, never the same one twice on a page.
 * $pos is the position for positional places.
 */
function adp_pick($slug, $n = 1, $pos = null)
{
	static $used = array();
	$pool = array();
	$total = 0;
	foreach (adp_live() as $c)
	{
		if ($c['slug'] !== $slug || isset($used[(int) $c['id']]) || !adp_eligible($c))
			continue;
		if ($pos !== null && !adp_position_match($c['positions'] !== '' ? $c['positions'] : $c['place_positions'], $pos))
			continue;
		$w = max(1, min(100, (int) $c['weight'] ?: 10));
		$pool[] = array($c, $w);
		$total += $w;
	}
	$out = array();
	while ($pool && count($out) < $n)
	{
		$r = mt_rand(1, $total);
		foreach ($pool as $i => $entry)
		{
			$r -= $entry[1];
			if ($r <= 0)
			{
				$out[] = $entry[0];
				$used[(int) $entry[0]['id']] = true;
				$total -= $entry[1];
				array_splice($pool, $i, 1);
				break;
			}
		}
	}
	return $out;
}

/* =========================================================================
 * Rendering and counting
 * ====================================================================== */

/** HTML for a place, or '' when nothing runs there. Counts impressions. */
function adp_place_html($slug, $pos = null)
{
	global $modSettings;
	if (!adp_request_ok())
		return '';
	$max = 1;
	foreach (adp_live() as $c)
		if ($c['slug'] === $slug)
		{
			$max = max(1, (int) $c['max_ads']);
			break;
		}
	$share = adp_share_html($slug);
	if ($share !== '')
		return $share;
	$html = '';
	foreach (adp_pick($slug, $max, $pos) as $c)
		$html .= adp_render($c);
	if ($html === '')
		return '';
	return adp_wrap_place($slug, $html);
}

/** The box around a place. "Post" style places look like a post in the topic. */
function adp_wrap_place($slug, $html, $extra = '')
{
	global $modSettings, $txt;
	$style = 'box';
	foreach (adp_live() as $c)
		if ($c['slug'] === $slug)
		{
			$style = $c['style'] === 'post' ? 'post' : 'box';
			break;
		}
	return '<div class="adp_place adp_place_' . adp_h($slug) . ' adp_style_' . $style . ($style === 'post' ? ' windowbg' : '') . $extra . '">'
		. (!empty($modSettings['adp_label']) ? '<span class="adp_label">' . adp_h($txt['adp_label_text'] ?? 'Advertisement') . '</span>' : '') . $html . '</div>';
}

/** Count impressions only when an ad is actually seen (setting). */
function adp_viewable()
{
	global $modSettings;
	return !empty($modSettings['adp_viewable']);
}

/** One random token per page; the browser reports which ads it saw against it. */
function adp_view_token()
{
	static $t = null;
	if ($t !== null)
		return $t;
	$t = bin2hex(random_bytes(8));
	if (!isset($_SESSION['adp_v']) || !is_array($_SESSION['adp_v']))
		$_SESSION['adp_v'] = array();
	// Keep the last 30 pages only.
	while (count($_SESSION['adp_v']) >= 30)
		array_shift($_SESSION['adp_v']);
	$_SESSION['adp_v'][$t] = array();
	return $t;
}

/** data-adp attribute for an ad element (viewable mode only). */
function adp_view_attr($id)
{
	if (!adp_viewable() || adp_is_bot())
		return '';
	return ' data-adp="' . adp_view_token() . '.' . (int) $id . '"';
}

function adp_render($c)
{
	global $scripturl, $txt;
	adp_count_impression((int) $c['id']);
	$click = adp_h($scripturl . '?action=adpro;sa=go;c=' . (int) $c['id']);
	$rel = ' rel="sponsored noopener" target="_blank"';
	$v = adp_view_attr((int) $c['id']);
	switch ($c['type'])
	{
		case 'banner':
			$w = (int) ($c['img_w'] ?: $c['width']);
			$h = (int) ($c['img_h'] ?: $c['height']);
			return '<div class="adp_ad adp_banner"' . $v . '><a href="' . $click . '"' . $rel . '><img src="' . adp_h($scripturl . '?action=adpro;sa=img;f=' . (int) $c['image_id']) . '" alt="' . adp_h($c['title']) . '"'
				. ($w ? ' width="' . $w . '"' : '') . ($h ? ' height="' . $h . '"' : '') . ' loading="lazy"></a></div>';
		case 'text':
			return '<div class="adp_ad adp_text"' . $v . '><a class="adp_text_title" href="' . $click . '"' . $rel . '>' . adp_h($c['title']) . '</a><span class="adp_text_body">' . adp_h($c['body']) . '</span>'
				. '<span class="adp_text_url">' . adp_h((string) parse_url($c['url'], PHP_URL_HOST)) . '</span></div>';
		case 'sponsored':
			return '<div class="adp_ad adp_sponsored"' . $v . '><div class="adp_sponsored_head"><span class="adp_badge">' . adp_h($txt['adp_sponsored'] ?? 'Sponsored') . '</span> <a href="' . $click . '"' . $rel . '><strong>' . adp_h($c['title']) . '</strong></a></div>'
				. ((int) $c['image_id'] ? '<a href="' . $click . '"' . $rel . '><img class="adp_sponsored_img" src="' . adp_h($scripturl . '?action=adpro;sa=img;f=' . (int) $c['image_id']) . '" alt="" loading="lazy"></a>' : '')
				. '<p>' . nl2br(adp_h($c['body'])) . '</p><a class="button" href="' . $click . '"' . $rel . '>' . adp_h($txt['adp_learn_more'] ?? 'Learn more') . '</a></div>';
		case 'html':
			return '<div class="adp_ad adp_html"' . $v . '>' . $c['html'] . '</div>';
	}
	return '';
}

function adp_count_impression($id)
{
	static $registered = false;
	if (adp_is_bot())
		return;
	$day = date('Ymd');
	if (!isset($_SESSION['adp_fc'][$day]))
		$_SESSION['adp_fc'] = array($day => array());
	$_SESSION['adp_fc'][$day][$id] = ($_SESSION['adp_fc'][$day][$id] ?? 0) + 1;
	if (adp_viewable())
	{
		// Counted later by adp_seen(), when the browser reports the ad was in view.
		$t = adp_view_token();
		$_SESSION['adp_v'][$t][$id] = ($_SESSION['adp_v'][$t][$id] ?? 0) + 1;
		return;
	}
	$GLOBALS['adp_impressions'][$id] = ($GLOBALS['adp_impressions'][$id] ?? 0) + 1;
	if (!$registered)
	{
		$registered = true;
		register_shutdown_function('adp_flush');
	}
}

/** Viewable impressions: the browser reports ads that were at least half in view for a second. */
function adp_seen()
{
	while (ob_get_level())
		ob_end_clean();
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
		adp_seen_count(adp_in($_POST, 't'), adp_in($_POST, 'i'));
	http_response_code(204);
	exit;
}

/** Counts the reported ads that this visitor's page really showed. Returns how many were counted. */
function adp_seen_count($t, $ids)
{
	if (!preg_match('/^[a-f0-9]{16}$/D', $t) || !isset($_SESSION['adp_v'][$t]) || adp_is_bot())
		return 0;
	$n = 0;
	foreach (array_slice(adp_ints($ids), 0, 50) as $id)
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

/** Writes this page's impressions in one go after the page is sent. */
function adp_flush()
{
	if (empty($GLOBALS['adp_impressions']))
		return;
	$counts = $GLOBALS['adp_impressions'];
	$GLOBALS['adp_impressions'] = array();
	foreach ($counts as $id => $n)
	{
		adp_query('UPDATE {db_prefix}adp_campaigns SET impressions = impressions + {int:n} WHERE id = {int:id}', array('n' => $n, 'id' => $id));
		adp_stat($id, 'impressions', $n);
	}
}

function adp_stat($id, $field, $n)
{
	global $smcFunc;
	$day = (int) date('Ymd');
	adp_query('UPDATE {db_prefix}adp_stats SET ' . ($field === 'clicks' ? 'clicks = clicks' : 'impressions = impressions') . ' + {int:n} WHERE campaign_id = {int:id} AND day = {int:day}',
		array('n' => $n, 'id' => $id, 'day' => $day));
	if (adp_affected())
		return;
	$smcFunc['db_insert']('ignore', '{db_prefix}adp_stats', array('campaign_id' => 'int', 'day' => 'int', 'impressions' => 'int', 'clicks' => 'int'),
		array($id, $day, $field === 'impressions' ? $n : 0, $field === 'clicks' ? $n : 0), array('id'));
	if (!adp_affected()) // another request made the row first
		adp_query('UPDATE {db_prefix}adp_stats SET ' . ($field === 'clicks' ? 'clicks = clicks' : 'impressions = impressions') . ' + {int:n} WHERE campaign_id = {int:id} AND day = {int:day}',
			array('n' => $n, 'id' => $id, 'day' => $day));
}

/** Click: counted once per visitor per campaign per day, never for bots, then a redirect. */
function adp_click($id)
{
	global $smcFunc, $user_info;
	$c = adp_campaign($id);
	// Only ads that have run may redirect; anything else (pending, rejected, unpaid) would make the
	// forum an open redirect for whatever link someone typed into an order. Owners and staff can still test theirs.
	$ran = in_array($c['state'] ?? '', array('active', 'expired', 'paused'), true);
	if (!$c || !adp_valid_url($c['url']) || (!$ran && ($user_info['is_guest'] || ((int) $c['member'] !== (int) $user_info['id'] && !allowedTo('adpro_manage')))))
		adp_error('missing');
	if (!adp_is_bot() && in_array($c['state'], array('active', 'expired', 'paused'), true))
	{
		$who = $user_info['is_guest'] ? 'g' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '') : 'm' . (int) $user_info['id'];
		$hash = hash('sha256', $id . '|' . date('Ymd') . '|' . $who);
		$smcFunc['db_insert']('ignore', '{db_prefix}adp_seen', array('hash' => 'string', 'stamp' => 'int'), array($hash, time()), array('id'));
		if (adp_affected())
		{
			adp_query('UPDATE {db_prefix}adp_campaigns SET clicks = clicks + 1 WHERE id = {int:id}', array('id' => $id));
			adp_stat($id, 'clicks', 1);
		}
	}
	while (ob_get_level())
		ob_end_clean();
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
	$name = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $c['name'])), '-');
	$tags = http_build_query(array('utm_source' => $source, 'utm_medium' => $c['type'] === 'links' ? 'link' : (string) $c['type'],
		'utm_campaign' => $name !== '' ? $name : 'ad-' . (int) $c['id']), '', '&', PHP_QUERY_RFC3986);
	$hash = '';
	if (($p = strpos($url, '#')) !== false)
	{
		$hash = substr($url, $p);
		$url = substr($url, 0, $p);
	}
	return $url . (strpos($url, '?') === false ? '?' : '&') . $tags . $hash;
}

/* ----- the places, called from the template layers ----- */

function adp_page_kind()
{
	global $board, $topic;
	$action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
	if (!empty($topic))
		return 'topic';
	if (!empty($board))
		return 'board';
	return $action === '' ? 'index' : 'other';
}

/** integrate_prepare_display_context: wraps the topic's message loop once, so ads print between posts. */
function adp_display_context(&$output, &$message, $counter)
{
	global $context;
	if (empty($context['adp_active']))
		return;
	// Link words are added here, per visitor, so they never end up in SMF's shared post cache.
	if (isset($output['body']) && is_string($output['body']))
		adp_link_words_apply($output['body']);
	if (!empty($context['adp_wrapped']))
		return;
	$context['adp_wrapped'] = true;
	$context['adp_orig_get_message'] = $context['get_message'];
	// This hook runs while the first post is being prepared, so that post is already on its way.
	$context['adp_post_pos'] = 1;
	$context['get_message'] = 'adp_get_message';
}

function adp_get_message($reset = false)
{
	global $context;
	$msg = call_user_func($context['adp_orig_get_message'], $reset);
	if ($reset)
		return $msg;
	if ($msg === false)
	{
		if ($context['adp_post_pos'] > 0)
			echo adp_place_html('after_last_post');
		return false;
	}
	// Ads for "after post N" print just before post N+1.
	if ($context['adp_post_pos'] > 0)
		echo adp_place_html('after_post', $context['adp_post_pos']);
	$context['adp_post_pos']++;
	return $msg;
}

/** integrate_buffer: between categories and the welcome area, which have no hook. */
function adp_buffer($buffer)
{
	global $context;
	if (empty($context['adp_active']))
		return $buffer;
	// Render a place only where its spot exists, so impressions are never counted for ads that can't show.
	if (($p = strpos($buffer, '<div id="inner_section">')) !== false && ($welcome = adp_place_html('welcome')) !== '')
		$buffer = substr_replace($buffer, $welcome, $p, 0);
	if (adp_page_kind() === 'index')
	{
		$marker = '<div class="main_container">';
		$offsets = array();
		$off = 0;
		while (($p = strpos($buffer, $marker, $off)) !== false)
		{
			$offsets[] = $p;
			$off = $p + strlen($marker);
		}
		// After category N = before container N+1. Insert from the end so earlier offsets stay valid.
		for ($i = count($offsets) - 1; $i >= 1; $i--)
		{
			$html = adp_place_html('between_categories', $i);
			if ($html !== '')
				$buffer = substr_replace($buffer, $html, $offsets[$i], 0);
		}
	}
	// This runs while the page is sent, after shutdown functions, so write these impressions now.
	adp_flush();
	return $buffer;
}

/** Kept for anyone upgrading with the old hook still registered: link words now run from adp_display_context(). */
function adp_link_words(&$message, &$smileys, &$cache_id, &$parse_tags)
{
}

/** Sponsored link words inside a post's HTML (never inside links, code or tags). Up to the set number per page. */
function adp_link_words_apply(&$message)
{
	global $modSettings, $scripturl;
	static $words = null, $done = 0;
	if ($words === null)
	{
		$words = array();
		foreach (adp_live() as $c)
			if ($c['slug'] === 'link_words' && $c['keywords'] !== '' && adp_valid_url($c['url']) && adp_eligible($c))
				foreach (explode(',', $c['keywords']) as $w)
					if (($w = trim($w)) !== '' && !isset($words[mb_strtolower($w)]))
						$words[mb_strtolower($w)] = $c;
	}
	$max = max(0, (int) ($modSettings['adp_link_max'] ?? 3));
	if (!$words || $done >= $max)
		return;
	$parts = preg_split('~(<[^>]*>)~', $message, -1, PREG_SPLIT_DELIM_CAPTURE);
	$depth = 0;
	foreach ($parts as $i => $part)
	{
		if ($part !== '' && $part[0] === '<')
		{
			if (preg_match('~^<(a|code|pre|script|style)\b~i', $part))
				$depth++;
			elseif (preg_match('~^</(a|code|pre|script|style)>~i', $part))
				$depth = max(0, $depth - 1);
			continue;
		}
		if ($depth || $part === '')
			continue;
		foreach ($words as $lw => $c)
		{
			if ($done >= $max)
				break 2;
			$re = '~(?<![\pL\pN])(' . preg_quote($lw, '~') . ')(?![\pL\pN])~iu';
			if (preg_match($re, $part))
			{
				$attr = adp_view_attr((int) $c['id']);
				adp_count_impression((int) $c['id']);
				$part = preg_replace($re, '<a class="adp_linkword" href="' . adp_h($scripturl . '?action=adpro;sa=go;c=' . (int) $c['id']) . '" rel="sponsored noopener" target="_blank" title="' . adp_h($GLOBALS['txt']['adp_sponsored'] ?? 'Sponsored') . '"' . $attr . '>$1</a>', $part, 1);
				unset($words[$lw]);
				$done++;
			}
		}
		$parts[$i] = $part;
	}
	$message = implode('', $parts);
}

/** Revenue sharing: on a member's own topics, their approved code sometimes replaces the ad. */
function adp_share_html($slug)
{
	global $modSettings, $context;
	static $share = null;
	if (empty($modSettings['adp_share_enable']) || !in_array($slug, array('topic_top', 'after_post'), true) || empty($context['topic_starter_id']))
		return '';
	if ($share === null)
		$share = adp_row('SELECT id, html FROM {db_prefix}adp_share WHERE member = {int:m} AND approved = 1', array('m' => (int) $context['topic_starter_id']));
	if (!$share || mt_rand(1, 100) > (int) ($modSettings['adp_share_percent'] ?? 20))
		return '';
	if (!adp_is_bot())
		adp_query('UPDATE {db_prefix}adp_share SET impressions = impressions + 1 WHERE id = {int:id}', array('id' => (int) $share['id']));
	return adp_wrap_place($slug, $share['html'], ' adp_share');
}

/** For SSI pages and themes: echo adp_ssi('my_custom_place'); */
function adp_ssi($slug, $output_method = 'echo')
{
	global $context;
	loadLanguage('AdPro');
	$context['adp_active'] = true;
	$html = adp_place_html((string) $slug);
	if ($output_method === 'echo')
		echo $html;
	return $html;
}

/* =========================================================================
 * Front end: action=adpro
 * ====================================================================== */

function adp_main()
{
	global $context, $txt, $scripturl, $user_info, $modSettings;
	adp_load_common();
	$sa = adp_in($_GET, 'sa');
	$id = (int) adp_in($_GET, 'id');
	// Public endpoints used by ads themselves.
	if ($sa === 'go')
		adp_click((int) adp_in($_GET, 'c'));
	if ($sa === 'img')
		adp_serve_image((int) adp_in($_GET, 'f'));
	if ($sa === 'embed')
		adp_embed(adp_in($_GET, 'place'));
	if ($sa === 'seen')
		adp_seen();

	loadTemplate('AdPro');
	loadCSSFile('adpro.css', array('minimize' => true, 'default_theme' => true), 'adp_css');
	$context['page_title'] = $txt['adp_advertise'];
	$context['linktree'][] = array('name' => $txt['adp_advertise'], 'url' => $scripturl . '?action=adpro');
	$context['adp_manage'] = !$user_info['is_guest'] && allowedTo('adpro_manage');
	$context['adp_buy'] = !$user_info['is_guest'] && allowedTo('adpro_buy');

	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		adp_member();
		checkSession('post');
		switch ($sa)
		{
			case 'buy':
				isAllowedTo('adpro_buy');
				adp_buy((int) adp_in($_POST, 'package'));
				return;
			case 'edit':
				adp_edit_creative(adp_my_campaign($id));
				return;
			case 'pause':
			case 'resume':
				adp_pause(adp_my_campaign($id), $sa === 'pause');
				adp_go('campaign', $id);
				return;
			case 'renew':
				isAllowedTo('adpro_buy');
				adp_renew(adp_my_campaign($id));
				return;
			case 'pay':
				adp_pay(adp_order($id));
				return;
			case 'verify':
				adp_verify(adp_order($id));
				adp_go('order', $id);
				return;
			case 'share':
				adp_share_save();
				return;
			case 'billing':
				adp_save_billing(adp_order($id));
				return;
			case 'waitlist':
				isAllowedTo('adpro_buy');
				adp_waitlist_toggle((int) adp_in($_POST, 'package'));
				return;
			case 'prefs':
				adp_save_prefs();
				return;
			default:
				adp_error('invalid');
		}
	}

	switch ($sa)
	{
		case 'paypal_return':
			adp_paypal_return(adp_order($id));
			return;
		case 'invoice':
			adp_invoice(adp_order($id));
			return;
		case 'csv':
			adp_campaign_csv(adp_my_campaign($id));
			return;
		case 'buy':
			isAllowedTo('adpro_buy');
			$p = adp_package((int) adp_in($_GET, 'package'));
			if (!$p || !$p['active'])
				adp_error('missing');
			$context['adp_package'] = $p;
			$context['adp_place'] = adp_place((int) $p['place_id']);
			$context['adp_boards'] = adp_board_list();
			$context['adp_campaign'] = array();
			$context['adp_sold_out'] = adp_package_full($p) && !$context['adp_manage'];
			$context['adp_coupons_on'] = (bool) adp_row('SELECT id FROM {db_prefix}adp_coupons WHERE active = 1 LIMIT 1');
			$context['page_title'] = $p['name'];
			$context['linktree'][] = array('name' => $p['name']);
			$context['sub_template'] = 'adp_buy';
			adp_load_form_script();
			break;
		case 'campaigns':
			$context['adp_rows'] = adp_rows('SELECT c.*, p.name AS place_name FROM {db_prefix}adp_campaigns AS c LEFT JOIN {db_prefix}adp_places AS p ON (p.id = c.place_id)
				WHERE c.member = {int:m} ORDER BY CASE c.state WHEN {string:a} THEN 0 WHEN {string:r} THEN 1 WHEN {string:u} THEN 2 ELSE 3 END, c.id DESC LIMIT 200',
				array('m' => adp_member(), 'a' => 'active', 'r' => 'pending_review', 'u' => 'unpaid'));
			$context['adp_prefs'] = adp_prefs(adp_member());
			$context['adp_weekly_on'] = !empty($modSettings['adp_weekly_report']);
			$context['page_title'] = $txt['adp_my_campaigns'];
			$context['sub_template'] = 'adp_campaigns';
			break;
		case 'campaign':
			$c = adp_my_campaign($id);
			$context['adp_campaign'] = $c;
			$context['adp_place'] = adp_place((int) $c['place_id']);
			$context['adp_package'] = adp_package((int) $c['package_id']);
			$context['adp_stats'] = adp_rows('SELECT day, impressions, clicks FROM {db_prefix}adp_stats WHERE campaign_id = {int:id} AND day >= {int:from} ORDER BY day DESC',
				array('id' => $id, 'from' => (int) date('Ymd', time() - 30 * 86400)));
			$context['adp_orders'] = adp_rows('SELECT * FROM {db_prefix}adp_orders WHERE campaign_id = {int:id} ORDER BY id DESC', array('id' => $id));
			$context['adp_boards'] = adp_board_list();
			$context['adp_coupons_on'] = (bool) adp_row('SELECT id FROM {db_prefix}adp_coupons WHERE active = 1 LIMIT 1');
			$context['page_title'] = $c['name'];
			$context['sub_template'] = 'adp_campaign';
			adp_load_form_script();
			break;
		case 'order':
			$context['adp_order'] = adp_order($id);
			$context['adp_campaign'] = adp_campaign((int) $context['adp_order']['campaign_id']);
			$context['adp_refunds'] = adp_rows('SELECT * FROM {db_prefix}adp_refunds WHERE order_id = {int:id} ORDER BY id', array('id' => $id));
			$context['adp_package'] = adp_package((int) $context['adp_order']['package_id']);
			$context['adp_coupon'] = (int) $context['adp_order']['coupon_id'] ? adp_row('SELECT code FROM {db_prefix}adp_coupons WHERE id = {int:id}', array('id' => (int) $context['adp_order']['coupon_id'])) : array();
			$context['page_title'] = $txt['adp_order'] . ' #' . $id;
			$context['sub_template'] = 'adp_order';
			break;
		case 'share':
			adp_member();
			if (empty($modSettings['adp_share_enable']))
				adp_error('missing');
			$context['adp_share'] = adp_row('SELECT * FROM {db_prefix}adp_share WHERE member = {int:m}', array('m' => adp_member()));
			$context['sub_template'] = 'adp_share';
			break;
		default:
			$context['adp_packages'] = adp_rows('SELECT k.*, p.name AS place_name, p.slug, p.width, p.height, p.description AS place_desc
				FROM {db_prefix}adp_packages AS k INNER JOIN {db_prefix}adp_places AS p ON (p.id = k.place_id AND p.active = 1)
				WHERE k.active = 1 ORDER BY p.sort, k.sort, k.price');
			foreach ($context['adp_packages'] as $i => $k)
				$context['adp_packages'][$i]['sold_out'] = adp_package_full($k);
			$context['adp_waiting'] = $user_info['is_guest'] ? array() : array_map('intval', array_column(adp_rows('SELECT package_id FROM {db_prefix}adp_waitlist WHERE member = {int:m}',
				array('m' => (int) $user_info['id'])), 'package_id'));
			$context['adp_waitlist_on'] = !empty($modSettings['adp_waitlist']);
			$context['sub_template'] = 'adp_packages';
	}
}

/** Days from $from to $to (Ymd ints) with zero-filled impressions, clicks and revenue. */
function adp_day_series($rows, $fromTs, $toTs)
{
	$by = array();
	foreach ($rows as $r)
		$by[(int) $r['day']] = $r;
	$out = array();
	$last = (int) date('Ymd', $toTs);
	// Step by calendar day (not 86400 seconds), so clock changes never repeat or skip a day.
	for ($i = 0; $i < 400; $i++)
	{
		$t = mktime(12, 0, 0, (int) date('n', $fromTs), (int) date('j', $fromTs) + $i, (int) date('Y', $fromTs));
		$d = (int) date('Ymd', $t);
		if ($d > $last)
			break;
		$out[] = array('day' => $d, 'impressions' => (int) ($by[$d]['impressions'] ?? 0), 'clicks' => (int) ($by[$d]['clicks'] ?? 0));
	}
	return $out;
}

function adp_board_list()
{
	return adp_rows('SELECT b.id_board, b.name, c.name AS cat FROM {db_prefix}boards AS b INNER JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
		WHERE b.redirect = {string:blank} ORDER BY c.cat_order, b.board_order', array('blank' => ''));
}

/** A package with limited slots is full when that many campaigns from it are live or waiting. */
function adp_package_full($k)
{
	if (!(int) $k['slots'])
		return false;
	$n = adp_row('SELECT COUNT(*) AS n FROM {db_prefix}adp_campaigns WHERE package_id = {int:id} AND state IN ({array_string:live})',
		array('id' => (int) $k['id'], 'live' => array('active', 'paused', 'pending_review', 'unpaid')));
	return (int) $n['n'] >= (int) $k['slots'];
}

function adp_serve_image($id)
{
	$f = adp_row('SELECT * FROM {db_prefix}adp_files WHERE id = {int:id}', array('id' => $id));
	if (!$f || !preg_match('/^[a-f0-9]{32}\.bin$/D', $f['path']) || !is_file(adp_storage() . '/' . $f['path']))
		adp_error('missing');
	$etag = 'adp-' . (int) $f['id'] . '-' . (int) $f['stamp'];
	while (ob_get_level())
		ob_end_clean();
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
	global $settings, $context;
	loadLanguage('AdPro');
	$context['adp_active'] = true;
	$html = adp_place_html($slug);
	while (ob_get_level())
		ob_end_clean();
	// SMF's frame protection (X-Frame-Options / frame-ancestors) is right for the forum, but this page
	// exists to be framed by other sites. It holds nothing but the ad.
	if (function_exists('header_remove'))
	{
		header_remove('X-Frame-Options');
		header_remove('Content-Security-Policy');
	}
	header('Content-Type: text/html; charset=UTF-8');
	header('X-Robots-Tag: noindex');
	global $scripturl;
	echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="robots" content="noindex"><base target="_blank"><link rel="stylesheet" href="', adp_h($settings['default_theme_url']), '/css/adpro.css"></head><body class="adp_embed">', $html;
	if (adp_viewable())
		echo '<script>var smf_scripturl = ', json_encode($scripturl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES), ';</script><script src="', adp_h($settings['default_theme_url']), '/scripts/adpro.js" defer></script>';
	echo '</body></html>';
	exit;
}

function adp_storage()
{
	global $modSettings, $boarddir;
	return rtrim(!empty($modSettings['adp_storage']) ? $modSettings['adp_storage'] : $boarddir . '/adpro_files', '/\\');
}

/** Stores an uploaded banner. Checks type, size and (if the place has them) dimensions. */
function adp_store_image($f, $place, $member)
{
	global $modSettings;
	if (!is_array($f) || !isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE)
		return 0;
	$limit = max(10, (int) ($modSettings['adp_max_image_kb'] ?? 500)) * 1024;
	if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || filesize($f['tmp_name']) > $limit)
		adp_error('image_error');
	$info = @getimagesize($f['tmp_name']);
	$types = array(IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF);
	if (defined('IMAGETYPE_WEBP'))
		$types[] = IMAGETYPE_WEBP;
	if (!$info || !in_array($info[2], $types, true))
		adp_error('image_error');
	if ($place && (int) $place['width'] && (int) $place['height'] && ($info[0] > (int) $place['width'] || $info[1] > (int) $place['height']))
		adp_error('image_size');
	$dir = adp_storage();
	$path = bin2hex(random_bytes(16)) . '.bin';
	if (!is_dir($dir) || !move_uploaded_file($f['tmp_name'], $dir . '/' . $path))
		adp_error('storage_error');
	@chmod($dir . '/' . $path, 0644);
	return adp_insert('files', array('member' => (int) $member, 'path' => $path, 'mime' => $info['mime'], 'size' => (int) filesize($dir . '/' . $path),
		'width' => (int) $info[0], 'height' => (int) $info[1], 'stamp' => time()));
}

function adp_file_gc($id)
{
	if (!(int) $id || adp_row('SELECT id FROM {db_prefix}adp_campaigns WHERE image_id = {int:id} LIMIT 1', array('id' => (int) $id)))
		return;
	$f = adp_row('SELECT path FROM {db_prefix}adp_files WHERE id = {int:id}', array('id' => (int) $id));
	if ($f && preg_match('/^[a-f0-9]{32}\.bin$/D', $f['path']))
		@unlink(adp_storage() . '/' . $f['path']);
	adp_query('DELETE FROM {db_prefix}adp_files WHERE id = {int:id}', array('id' => (int) $id));
}

/**
 * Reads and checks the creative and targeting fields shared by buying, editing and the admin form.
 * $full allows HTML code, weight and every targeting rule (staff only).
 */
function adp_read_creative($place, $types, $full, $old = array())
{
	$type = adp_in($_POST, 'type');
	if ($place['kind'] === 'links')
		$type = 'links';
	if (!in_array($type, $types, true) || ($type === 'html' && !$full) || ($type === 'links') !== ($place['kind'] === 'links'))
		adp_error('type_error');
	$d = array(
		'type' => $type,
		'name' => adp_in($_POST, 'name'),
		'title' => adp_in($_POST, 'title'),
		'body' => adp_in($_POST, 'body'),
		'url' => adp_in($_POST, 'url'),
		'html' => $full && $type === 'html' ? (string) ($_POST['html'] ?? '') : '',
		'keywords' => '',
		'target_boards' => implode(',', adp_ints($_POST['target_boards'] ?? array())),
		'countries' => adp_countries(adp_in($_POST, 'countries')),
		'device' => in_array(adp_in($_POST, 'device'), array('mobile', 'desktop'), true) ? adp_in($_POST, 'device') : 'all',
	);
	if ($d['name'] === '')
		$d['name'] = $d['title'] !== '' ? $d['title'] : ($old['name'] ?? 'Campaign');
	if (adp_len($d['name']) > 80 || adp_len($d['title']) > 80 || adp_len($d['body']) > 255 || strlen($d['target_boards']) > 255 || strlen($d['countries']) > 255)
		adp_error('too_long');
	if ($type !== 'html' && !adp_valid_url($d['url']))
		adp_error('url_error');
	if ($type === 'html')
	{
		if (trim($d['html']) === '' || strlen($d['html']) > 65000)
			adp_error('html_error');
		if ($d['url'] !== '' && !adp_valid_url($d['url']))
			adp_error('url_error');
	}
	if (in_array($type, array('text', 'sponsored', 'banner', 'links'), true) && $d['title'] === '')
		adp_error('title_error');
	if ($type === 'links')
	{
		$words = array();
		foreach (explode(',', adp_in($_POST, 'keywords')) as $w)
		{
			$w = trim(preg_replace('/\s+/', ' ', $w));
			if ($w === '')
				continue;
			if (!preg_match('/^[\pL\pN][\pL\pN \'-]{1,39}$/uD', $w))
				adp_error('keyword_error');
			$words[] = $w;
		}
		if (!$words || count($words) > 5)
			adp_error('keyword_error');
		$d['keywords'] = implode(',', array_unique($words));
	}
	if ($full)
	{
		$d['target_groups'] = adp_groups_from($_POST['target_groups'] ?? array());
		$d['exclude_groups'] = adp_groups_from($_POST['exclude_groups'] ?? array());
		$d['weight'] = max(1, min(100, (int) adp_in($_POST, 'weight') ?: 10));
		$d['freq_cap'] = max(0, min(1000, (int) adp_in($_POST, 'freq_cap')));
		$mask = 0;
		foreach ((array) ($_POST['days'] ?? array()) as $day)
			if (is_scalar($day) && (int) $day >= 1 && (int) $day <= 7)
				$mask |= 1 << ((int) $day - 1);
		$d['days_mask'] = $mask === 127 ? 0 : $mask;
		$d['hour_from'] = adp_in($_POST, 'hour_from') === '' ? -1 : max(0, min(23, (int) adp_in($_POST, 'hour_from')));
		$d['hour_to'] = adp_in($_POST, 'hour_to') === '' ? -1 : max(0, min(24, (int) adp_in($_POST, 'hour_to')));
		$pos = preg_replace('/\s+/', '', adp_in($_POST, 'positions'));
		if ($pos !== '' && !preg_match('/^(\*?[0-9]{1,3})(,\*?[0-9]{1,3})*$/D', $pos))
			adp_error('positions_error');
		$d['positions'] = $pos;
	}
	return $d;
}

/* ----- buying ----- */

function adp_buy($packageId)
{
	global $smcFunc, $user_info, $modSettings;
	$member = adp_member();
	$k = adp_package($packageId);
	if (!$k || !$k['active'])
		adp_error('missing');
	if (adp_package_full($k))
		adp_error('package_full');
	$place = adp_place((int) $k['place_id']);
	if (!$place || !$place['active'])
		adp_error('missing');
	$staff = allowedTo('adpro_manage');
	$d = adp_read_creative($place, explode(',', $k['types']), $staff);
	$start = adp_in($_POST, 'start');
	$starts = 0;
	if ($start !== '')
	{
		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $start, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]))
			adp_error('invalid');
		$starts = max(0, mktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]));
		if ($starts < time() - 86400 || $starts > time() + 366 * 86400)
			adp_error('invalid');
	}
	// Staff can run any package at no cost (competition prize, partner, house ad).
	$comp = $staff && isset($_POST['comp']);
	$compReason = $comp ? adp_in($_POST, 'comp_reason') : '';
	if ($comp && ($compReason === '' || adp_len($compReason) > 255))
		adp_error('comp_reason_error');
	$owner = $member;
	if ($comp && adp_in($_POST, 'owner') !== '')
	{
		$o = adp_find_member(adp_in($_POST, 'owner'));
		$owner = (int) $o['id_member'];
	}
	$ownerName = $owner === $member ? (string) $user_info['name'] : (string) $o['real_name'];
	// Work out the price first, so a failed checkout never leaves an uploaded image behind.
	$method = $comp ? 'comp' : adp_pick_method();
	$coupon = $comp ? array() : adp_coupon_find(adp_in($_POST, 'coupon'), (int) $k['id']);
	adp_quote($k, $method, $coupon);
	$image = 0;
	if (in_array($d['type'], array('banner', 'sponsored'), true))
	{
		$image = adp_store_image($_FILES['image'] ?? null, $d['type'] === 'banner' ? $place : array(), $owner);
		if (!$image && $d['type'] === 'banner')
			adp_error('image_error');
	}
	$smcFunc['db_transaction']('begin');
	$cid = adp_insert('campaigns', $d + array('member' => $owner, 'member_name' => $ownerName, 'package_id' => (int) $k['id'], 'place_id' => (int) $place['id'],
		'image_id' => $image, 'target_groups' => $d['target_groups'] ?? '', 'exclude_groups' => $d['exclude_groups'] ?? '', 'positions' => $d['positions'] ?? '',
		'days_mask' => $d['days_mask'] ?? 0, 'hour_from' => $d['hour_from'] ?? -1, 'hour_to' => $d['hour_to'] ?? -1, 'freq_cap' => $d['freq_cap'] ?? 0, 'weight' => $d['weight'] ?? 10,
		'starts' => $starts, 'ends' => 0, 'billing' => $k['billing'], 'quota' => 0, 'impressions' => 0, 'clicks' => 0, 'state' => 'unpaid', 'reject_reason' => '',
		'comp' => (int) $comp, 'comp_reason' => $compReason, 'comp_by' => $comp ? $member : 0, 'order_id' => 0, 'created' => time(), 'approved_at' => 0, 'reminded' => 0,
		'source' => '', 'revision' => 1));
	// Two buyers can pass the sold-out check at the same moment; the second one stops here.
	if ((int) $k['slots'] && !$comp)
	{
		$n = adp_row('SELECT COUNT(*) AS n FROM {db_prefix}adp_campaigns WHERE package_id = {int:id} AND state IN ({array_string:live}) AND id <= {int:cid}',
			array('id' => (int) $k['id'], 'live' => array('active', 'paused', 'pending_review', 'unpaid'), 'cid' => $cid));
		if ((int) $n['n'] > (int) $k['slots'])
		{
			adp_file_gc_rollback($image);
			adp_abort('package_full');
		}
	}
	$oid = adp_new_order($cid, $k, 'new', $owner, $ownerName, $method, $comp ? $compReason : '', $coupon);
	adp_update('campaigns', $cid, array('order_id' => $oid));
	$smcFunc['db_transaction']('commit');
	adp_query('DELETE FROM {db_prefix}adp_waitlist WHERE member = {int:m} AND package_id = {int:k}', array('m' => $owner, 'k' => (int) $k['id']));
	$o = adp_order_raw($oid);
	adp_on_event('order_created', $o);
	if ((int) $o['amount'] === 0)
		adp_order_transition($o, 'paid', array('verified' => true));
	adp_go('order', $oid);
}

function adp_pick_method()
{
	$m = adp_in($_POST, 'method');
	$ok = array('manual');
	if (adp_stripe_enabled())
		$ok[] = 'stripe';
	if (adp_paypal_enabled())
		$ok[] = 'paypal';
	if (!in_array($m, $ok, true))
		adp_error('invalid');
	return $m;
}

/**
 * Price of a package for a payment method and coupon: array(list price, discount, amount due, method).
 * Gateways need at least 0.50 to take a card payment.
 */
function adp_quote($k, $method, $coupon = array())
{
	$list = (int) $k['price'];
	$discount = $method === 'comp' ? 0 : adp_coupon_discount($coupon, $list);
	$amount = $method === 'comp' ? 0 : $list - $discount;
	if ($amount === 0 && $method !== 'comp')
		$method = 'free';
	if (in_array($method, array('stripe', 'paypal'), true) && $amount < 50)
		adp_error('minimum');
	return array($list, $discount, $amount, $method);
}

function adp_new_order($cid, $k, $kind, $member, $name, $method, $note, $coupon = array())
{
	global $modSettings, $user_info;
	list($list, $discount, $amount, $method) = adp_quote($k, $method, $coupon);
	if ($discount > 0)
	{
		// Claim one use of the coupon; fails if it ran out in the meantime.
		adp_query('UPDATE {db_prefix}adp_coupons SET uses = uses + 1 WHERE id = {int:id} AND active = 1 AND (max_uses = 0 OR uses < max_uses)', array('id' => (int) $coupon['id']));
		if (!adp_affected())
			adp_abort('coupon_error');
	}
	$email = adp_row('SELECT email_address FROM {db_prefix}members WHERE id_member = {int:m}', array('m' => $member));
	return adp_insert('orders', array('member' => $member, 'buyer_name' => $name, 'email' => (string) ($email['email_address'] ?? ''), 'campaign_id' => $cid,
		'package_id' => (int) $k['id'], 'kind' => $kind, 'amount' => $amount, 'currency' => $modSettings['adp_currency'] ?? 'GBP', 'pay_method' => $method,
		'state' => 'pending', 'ticket' => bin2hex(random_bytes(20)), 'stripe_session' => '', 'pay_started' => 0, 'pay_ref' => '', 'capture_ref' => '', 'pay_attempt' => 0,
		'refunded' => 0, 'created' => time(), 'paid_at' => 0, 'note' => $method === 'comp' ? sprintf('%s (%s %s)', $note, $modSettings['adp_currency'] ?? 'GBP', adp_decimal((int) $k['price'])) : '',
		'list_price' => $list, 'discount' => $discount, 'coupon_id' => $discount > 0 ? (int) $coupon['id'] : 0, 'invoice_no' => 0, 'bill_to' => ''));
}

/* ----- coupons ----- */

function adp_coupon_code($code)
{
	return strtoupper(preg_replace('/\s+/', '', (string) $code));
}

/** A usable coupon for this package, array() for none, or an error. */
function adp_coupon_find($code, $packageId)
{
	$code = adp_coupon_code($code);
	if ($code === '')
		return array();
	if (!preg_match('/^[A-Z0-9_-]{3,40}$/D', $code))
		adp_error('coupon_error');
	$cp = adp_row('SELECT * FROM {db_prefix}adp_coupons WHERE code = {string:c}', array('c' => $code));
	if (!$cp || !(int) $cp['active'] || ((int) $cp['expires'] && (int) $cp['expires'] < time()) || ((int) $cp['max_uses'] && (int) $cp['uses'] >= (int) $cp['max_uses']))
		adp_error('coupon_error');
	$only = adp_ints($cp['packages']);
	if ($only && !in_array((int) $packageId, $only, true))
		adp_error('coupon_error');
	return $cp;
}

/** Discount in minor units, never more than the price. */
function adp_coupon_discount($cp, $price)
{
	if (!$cp)
		return 0;
	$d = $cp['kind'] === 'percent' ? (int) floor($price * max(0, min(100, (int) $cp['value'])) / 100) : (int) $cp['value'];
	return max(0, min((int) $price, $d));
}

/** Gives a coupon use back when its order is cancelled or made complimentary. */
function adp_coupon_release($o)
{
	if ((int) ($o['coupon_id'] ?? 0))
		adp_query('UPDATE {db_prefix}adp_coupons SET uses = uses - 1 WHERE id = {int:id} AND uses > 0', array('id' => (int) $o['coupon_id']));
}

function adp_abort($key)
{
	global $smcFunc;
	$smcFunc['db_transaction']('rollback');
	adp_error($key);
}

function adp_renew($c)
{
	global $smcFunc;
	$k = adp_package((int) $c['package_id']);
	if (!$k || !$k['active'] || !in_array($c['state'], array('active', 'paused', 'expired'), true))
		adp_error('renew_error');
	$staff = allowedTo('adpro_manage');
	$comp = $staff && isset($_POST['comp']);
	$reason = $comp ? adp_in($_POST, 'comp_reason') : '';
	if ($comp && ($reason === '' || adp_len($reason) > 255))
		adp_error('comp_reason_error');
	$method = $comp ? 'comp' : adp_pick_method();
	$coupon = $comp ? array() : adp_coupon_find(adp_in($_POST, 'coupon'), (int) $k['id']);
	adp_quote($k, $method, $coupon);
	$smcFunc['db_transaction']('begin');
	$oid = adp_new_order((int) $c['id'], $k, 'renew', (int) $c['member'], $c['member_name'], $method, $reason, $coupon);
	$smcFunc['db_transaction']('commit');
	$o = adp_order_raw($oid);
	adp_on_event('order_created', $o);
	if ((int) $o['amount'] === 0)
		adp_order_transition($o, 'paid', array('verified' => true));
	adp_go('order', $oid);
}

/** Order state machine. Options: verified (gateway or free), manager, quiet, capture_ref. */
function adp_order_transition($o, $next, $opts = array())
{
	global $smcFunc;
	$quiet = !empty($opts['quiet']);
	$verified = !empty($opts['verified']);
	$manager = !empty($opts['manager']);
	$old = $o['state'];
	$ok = ($old === 'pending' && $next === 'paid' && ($verified || ($manager && $o['pay_method'] === 'manual')))
		|| ($old === 'pending' && $next === 'cancelled' && ($verified || ($manager && (in_array($o['pay_method'], array('manual', 'free', 'comp'), true) || !(int) $o['pay_started']))));
	if (!$ok)
	{
		if ($quiet)
			return false;
		adp_error('changed');
	}
	$smcFunc['db_transaction']('begin');
	adp_query('UPDATE {db_prefix}adp_orders SET state = {string:next}, paid_at = {int:paid}, capture_ref = {string:cap} WHERE id = {int:id} AND state = {string:old} AND pay_started = {int:started}',
		array('next' => $next, 'paid' => $next === 'paid' ? time() : 0, 'cap' => (string) ($opts['capture_ref'] ?? $o['capture_ref']), 'id' => (int) $o['id'], 'old' => $old, 'started' => (int) $o['pay_started']));
	if (!adp_affected())
	{
		$smcFunc['db_transaction']('rollback');
		if ($quiet)
			return false;
		adp_error('changed');
	}
	$c = adp_campaign((int) $o['campaign_id']);
	if ($next === 'paid')
		adp_assign_invoice($o);
	if ($next === 'cancelled')
		adp_coupon_release($o);
	if ($next === 'paid' && $c)
		adp_apply_paid($o, $c);
	elseif ($next === 'cancelled' && $c && $o['kind'] === 'new' && $c['state'] === 'unpaid')
		adp_update('campaigns', (int) $c['id'], array('state' => 'cancelled'));
	$smcFunc['db_transaction']('commit');
	adp_flush_cache();
	$fresh = adp_order_raw((int) $o['id']);
	adp_on_event($next === 'paid' ? 'order_paid' : 'order_cancelled', $fresh);
	$c2 = $c ? adp_campaign((int) $c['id']) : array();
	if ($c2 && $c2['state'] === 'active' && (!$c || $c['state'] !== 'active'))
		adp_on_event('campaign_live', $fresh, $c2);
	elseif ($c2 && $c2['state'] === 'pending_review' && $c['state'] !== 'pending_review')
		adp_on_event('campaign_review', $fresh, $c2);
	return true;
}

/** Paid orders with money taken get the next invoice number. Call inside a transaction. */
function adp_assign_invoice($o)
{
	if ((int) $o['amount'] <= 0 || (int) ($o['invoice_no'] ?? 0) > 0)
		return (int) ($o['invoice_no'] ?? 0);
	adp_query('UPDATE {db_prefix}adp_counters SET value = value + 1 WHERE name = {string:n}', array('n' => 'invoice'));
	if (!adp_affected())
	{
		adp_query('INSERT INTO {db_prefix}adp_counters (name, value) VALUES ({string:n}, 1)', array('n' => 'invoice'));
	}
	$n = (int) (adp_row('SELECT value FROM {db_prefix}adp_counters WHERE name = {string:n}', array('n' => 'invoice'))['value'] ?? 0);
	adp_query('UPDATE {db_prefix}adp_orders SET invoice_no = {int:n} WHERE id = {int:id} AND invoice_no = 0', array('n' => $n, 'id' => (int) $o['id']));
	return $n;
}

/** What a paid order gives the campaign: quota, days, and the go-ahead (or a place in the review queue). */
function adp_apply_paid($o, $c)
{
	$k = adp_package((int) $o['package_id']);
	$qty = (int) ($k['quantity'] ?? 0);
	$now = time();
	$data = array();
	if ($o['kind'] === 'new')
	{
		$starts = (int) $c['starts'] ?: $now;
		$data['starts'] = $starts;
		$data['state'] = !empty($k['approval']) && !(int) $c['comp'] ? 'pending_review' : 'active';
		if ($c['billing'] === 'days' && $data['state'] === 'pending_review')
		{
			// Days bought don't tick away while the ad waits for review: they start at approval (adp_approve_dates()).
			$data['ends'] = 0;
			$data['quota'] = $qty;
		}
		elseif ($c['billing'] === 'days')
			$data['ends'] = max($starts, $now) + $qty * 86400;
		elseif (in_array($c['billing'], array('impressions', 'clicks'), true))
			$data['quota'] = $qty;
		if ($data['state'] === 'active')
			$data['approved_at'] = $now;
	}
	else
	{
		if ($c['billing'] === 'days')
			$data['ends'] = max((int) $c['ends'], $now) + $qty * 86400;
		elseif (in_array($c['billing'], array('impressions', 'clicks'), true))
			$data['quota'] = (int) $c['quota'] + $qty;
		if ($c['state'] === 'expired')
			$data['state'] = 'active';
		$data['reminded'] = 0;
	}
	if ($o['pay_method'] === 'comp')
		$data['comp'] = 1;
	if ($data)
		adp_update('campaigns', (int) $c['id'], $data);
}

function adp_edit_creative($c)
{
	global $smcFunc;
	if (in_array($c['state'], array('cancelled'), true))
		adp_error('changed');
	$place = adp_place((int) $c['place_id']);
	$k = adp_package((int) $c['package_id']);
	$staff = allowedTo('adpro_manage');
	$types = $k ? explode(',', $k['types']) : adp_types();
	$d = adp_read_creative($place, $staff ? adp_types() : $types, $staff, $c);
	if ($d['type'] === 'html' && !$staff)
		adp_error('type_error');
	$image = (int) $c['image_id'];
	$newImage = in_array($d['type'], array('banner', 'sponsored'), true) ? adp_store_image($_FILES['image'] ?? null, $d['type'] === 'banner' ? $place : array(), (int) $c['member']) : 0;
	if ($newImage)
		$image = $newImage;
	if ($d['type'] === 'banner' && !$image)
		adp_error('image_error');
	if (!$staff)
		unset($d['target_groups'], $d['exclude_groups'], $d['weight'], $d['freq_cap'], $d['days_mask'], $d['hour_from'], $d['hour_to'], $d['positions']);
	$data = $d + array('image_id' => in_array($d['type'], array('banner', 'sponsored'), true) ? $image : 0);
	// An advertiser's changes go back to review when the package needs approval.
	if (!$staff && $k && !empty($k['approval']) && in_array($c['state'], array('active', 'paused', 'rejected'), true))
		$data['state'] = 'pending_review';
	adp_query('UPDATE {db_prefix}adp_campaigns SET revision = revision + 1 WHERE id = {int:id} AND revision = {int:rev}', array('id' => (int) $c['id'], 'rev' => (int) adp_in($_POST, 'revision')));
	if (!adp_affected())
		adp_error('changed');
	adp_update('campaigns', (int) $c['id'], $data);
	if ($image !== (int) $c['image_id'])
		adp_file_gc((int) $c['image_id']);
	adp_flush_cache();
	if (($data['state'] ?? '') === 'pending_review')
		adp_on_event('campaign_review', array(), adp_campaign((int) $c['id']));
	adp_go('campaign', (int) $c['id']);
}

function adp_pause($c, $pause)
{
	if ($pause && $c['state'] === 'active')
		adp_update('campaigns', (int) $c['id'], array('state' => 'paused'));
	elseif (!$pause && $c['state'] === 'paused')
		adp_update('campaigns', (int) $c['id'], array('state' => 'active'));
	else
		adp_error('changed');
	adp_flush_cache();
}

function adp_share_save()
{
	global $smcFunc, $modSettings;
	$member = adp_member();
	if (empty($modSettings['adp_share_enable']))
		adp_error('missing');
	$html = trim((string) ($_POST['html'] ?? ''));
	if (strlen($html) > 20000)
		adp_error('html_error');
	adp_query('DELETE FROM {db_prefix}adp_share WHERE member = {int:m}', array('m' => $member));
	if ($html !== '')
	{
		$smcFunc['db_insert']('insert', '{db_prefix}adp_share', array('member' => 'int', 'html' => 'string', 'approved' => 'int', 'stamp' => 'int', 'impressions' => 'int'),
			array($member, $html, 0, time(), 0), array('id'));
		adp_on_event('share_review', array(), array('id' => $member, 'member' => $member, 'name' => ''));
	}
	adp_go('share');
}

/* ----- live preview, billing details, waiting list, report preferences, invoices ----- */

/** The script for the live ad preview on buy and edit forms. */
function adp_load_form_script()
{
	global $txt;
	loadJavaScriptFile('adpro.js', array('minimize' => true, 'defer' => true, 'default_theme' => true), 'adp_js');
	addJavaScriptVar('adp_txt', json_encode(array('sponsored' => $txt['adp_sponsored'], 'learn_more' => $txt['adp_learn_more'], 'label' => $txt['adp_label_text'],
		'html_note' => $txt['adp_preview_html_note'], 'links_sample' => $txt['adp_preview_links_sample'], 'empty' => $txt['adp_preview_empty'])));
}

/** Weekly report preference: on unless the advertiser turned it off. */
function adp_prefs($member)
{
	$p = adp_row('SELECT weekly, last_report FROM {db_prefix}adp_advertisers WHERE member = {int:m}', array('m' => (int) $member));
	return $p ?: array('weekly' => 1, 'last_report' => 0);
}

function adp_save_prefs()
{
	global $smcFunc;
	$member = adp_member();
	$weekly = (int) isset($_POST['weekly']);
	adp_query('UPDATE {db_prefix}adp_advertisers SET weekly = {int:w} WHERE member = {int:m}', array('w' => $weekly, 'm' => $member));
	if (!adp_affected() && !adp_row('SELECT id FROM {db_prefix}adp_advertisers WHERE member = {int:m}', array('m' => $member)))
		$smcFunc['db_insert']('ignore', '{db_prefix}adp_advertisers', array('member' => 'int', 'weekly' => 'int', 'last_report' => 'int'), array($member, $weekly, time()), array('id'));
	adp_go('campaigns');
}

/** The advertiser's company name and address for invoices. */
function adp_save_billing($o)
{
	if ((int) $o['member'] !== adp_member() && !allowedTo('adpro_manage'))
		adp_error('missing');
	$bill = trim(str_replace("\r", '', (string) ($_POST['bill_to'] ?? '')));
	if (adp_len($bill) > 500)
		adp_error('too_long');
	adp_update('orders', (int) $o['id'], array('bill_to' => $bill));
	adp_go('order', (int) $o['id']);
}

/** Join or leave the waiting list of a sold-out package. */
function adp_waitlist_toggle($packageId)
{
	global $smcFunc, $modSettings;
	$member = adp_member();
	$k = adp_package($packageId);
	if (!$k || !$k['active'] || empty($modSettings['adp_waitlist']))
		adp_error('missing');
	if (adp_in($_POST, 'do') === 'leave')
		adp_query('DELETE FROM {db_prefix}adp_waitlist WHERE member = {int:m} AND package_id = {int:k}', array('m' => $member, 'k' => (int) $k['id']));
	elseif (adp_package_full($k))
		$smcFunc['db_insert']('ignore', '{db_prefix}adp_waitlist', array('member' => 'int', 'package_id' => 'int', 'stamp' => 'int', 'notified' => 'int'),
			array($member, (int) $k['id'], time(), 0), array('id'));
	adp_go('packages');
}

/** A printable invoice for a paid order. A plain page, so it prints cleanly. */
function adp_invoice($o)
{
	global $modSettings, $txt, $context, $settings, $smcFunc;
	if (!in_array($o['state'], array('paid', 'refunded'), true) || (int) $o['amount'] <= 0)
		adp_error('no_invoice');
	if (!(int) $o['invoice_no'])
	{
		// Orders paid before 1.1.0 get their number the first time the invoice is opened.
		$smcFunc['db_transaction']('begin');
		adp_assign_invoice($o);
		$smcFunc['db_transaction']('commit');
		$o = adp_order_raw((int) $o['id']);
	}
	$k = adp_package((int) $o['package_id']);
	$c = adp_campaign((int) $o['campaign_id']);
	$refunds = adp_rows('SELECT amount, stamp, note FROM {db_prefix}adp_refunds WHERE order_id = {int:id} ORDER BY id', array('id' => (int) $o['id']));
	loadTemplate('AdPro');
	while (ob_get_level())
		ob_end_clean();
	header('Content-Type: text/html; charset=UTF-8');
	header('X-Robots-Tag: noindex');
	header('Cache-Control: private, no-store');
	template_adp_invoice($o, $k, $c, $refunds);
	exit;
}

/** A member from an ID ("12" or "#12") or an exact, unique username or display name. */
function adp_find_member($input)
{
	global $smcFunc;
	$input = trim((string) $input);
	if (preg_match('/^#?([1-9][0-9]{0,9})$/D', $input, $m))
		$rows = adp_rows('SELECT id_member, real_name FROM {db_prefix}members WHERE id_member = {int:id}', array('id' => (int) $m[1]));
	else
		$rows = adp_rows('SELECT id_member, real_name FROM {db_prefix}members WHERE member_name = {string:raw} OR real_name = {string:raw} OR real_name = {string:esc} LIMIT 2',
			array('raw' => $input, 'esc' => $smcFunc['htmlspecialchars']($input, ENT_QUOTES)));
	if (count($rows) > 1)
		adp_error('owner_ambiguous');
	if (!$rows)
		adp_error('owner_error');
	return $rows[0];
}

/** Removes an image uploaded for an order that is being rolled back. */
function adp_file_gc_rollback($id)
{
	if (!(int) $id)
		return;
	$f = adp_row('SELECT path FROM {db_prefix}adp_files WHERE id = {int:id}', array('id' => (int) $id));
	if ($f && preg_match('/^[a-f0-9]{32}\.bin$/D', $f['path']))
		@unlink(adp_storage() . '/' . $f['path']);
}

/** Approving a day-based campaign that waited for review: its days start now (or on its start date). */
function adp_approve_dates($c, $now = null)
{
	$now = $now ?? time();
	$data = array('starts' => (int) $c['starts'] ?: $now);
	if ($c['billing'] === 'days' && !(int) $c['ends'] && (int) $c['quota'] > 0)
		$data['ends'] = max($data['starts'], $now) + (int) $c['quota'] * 86400;
	return $data;
}

/** The advertiser's daily stats for one campaign as CSV. */
function adp_campaign_csv($c)
{
	$rows = adp_rows('SELECT day, impressions, clicks FROM {db_prefix}adp_stats WHERE campaign_id = {int:id} ORDER BY day', array('id' => (int) $c['id']));
	$name = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $c['name'])), '-');
	while (ob_get_level())
		ob_end_clean();
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="adpro-' . ($name !== '' ? $name : 'campaign') . '-' . (int) $c['id'] . '.csv"');
	header('Cache-Control: private, no-store');
	header('X-Content-Type-Options: nosniff');
	$out = fopen('php://output', 'w');
	fputcsv($out, array('day', 'impressions', 'clicks', 'ctr_percent'));
	foreach ($rows as $r)
		fputcsv($out, array(adp_day_text($r['day']), (int) $r['impressions'], (int) $r['clicks'], (int) $r['impressions'] ? number_format(100 * $r['clicks'] / $r['impressions'], 2, '.', '') : '0.00'));
	fclose($out);
	exit;
}
function adp_day_text($d)
{
	$d = (string) (int) $d;
	return substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2);
}

/** Invoice number as shown, e.g. INV-000042. */
function adp_invoice_number($o)
{
	global $modSettings;
	return ($modSettings['adp_invoice_prefix'] ?? 'INV-') . str_pad((string) (int) $o['invoice_no'], 6, '0', STR_PAD_LEFT);
}
