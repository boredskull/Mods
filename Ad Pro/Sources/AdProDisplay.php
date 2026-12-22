<?php
/**
 * AdPro 1.2.0 - shows the ads. Loaded only on pages that can have one.
 *
 * Everything needed to pick an ad is in the adp_live setting, which SMF loads anyway, so choosing ads costs no queries.
 * One INSERT per page counts them all; AdProCount.php adds these up.
 *
 * @package AdPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

/* ----- small helpers ----- */

/** Text as typed: MySQL forums keep emoji as &#128512; codes. */
function adp_emoji($s)
{
	$s = (string) $s;
	return strpos($s, '&#') === false ? $s : preg_replace_callback('~&#(\d{4,7});~', function ($m) { return html_entity_decode($m[0], ENT_QUOTES, 'UTF-8'); }, $s);
}
/** Plain text for a page. */
function adp_h($s)
{
	return htmlspecialchars(adp_emoji($s), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
/** Names that SMF has already escaped (members, groups, boards, categories). */
function adp_n($s)
{
	return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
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
function adp_csv_groups($s)
{
	$out = array();
	foreach (explode(',', (string) $s) as $g)
		if (preg_match('/^-?[0-9]+$/D', trim($g)))
			$out[] = (int) $g;
	return $out;
}
function adp_valid_url($url)
{
	return strlen($url) <= 255 && preg_match('~^https?://[^\s<>"]+$~iD', $url) && filter_var($url, FILTER_VALIDATE_URL);
}

/* ----- should this request show ads? ----- */

function adp_request_ok()
{
	global $modSettings, $user_info, $board;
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
	if (!empty($board) && !empty($modSettings['adp_skip_boards']) && in_array((int) $board, adp_csv_groups($modSettings['adp_skip_boards']), true))
		return false;
	if (!empty($user_info['is_admin']))
		return $ok = empty($modSettings['adp_hide_admins']);
	if (!$user_info['is_guest'] && allowedTo('adpro_hide'))
		return false;
	return $ok = true;
}

/** Called when the theme loads: adds the ad layers. */
function adp_start_page()
{
	global $context;
	if (empty($context['template_layers']) || !in_array('body', $context['template_layers'], true) || !adp_request_ok())
		return;
	$live = adp_live();
	if (!$live['c'] && !$live['s'] && !$live['f'])
		return;
	loadLanguage('AdProAds');
	loadCSSFile('adpro-ads.css', array('minimize' => true, 'default_theme' => true), 'adp_ads_css');
	if (adp_viewable())
		loadJavaScriptFile('adpro-view.js', array('minimize' => true, 'defer' => true, 'default_theme' => true), 'adp_view_js');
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

/* ----- what is running ----- */

/**
 * array('p' => places by id string, 'c' => campaigns, 's' => members with an approved code of their own, 'f' => places with something for sale).
 */
function adp_live($reset = false)
{
	global $modSettings, $sourcedir;
	static $live = null;
	if ($reset)
		$live = null;
	if ($live !== null)
		return $live;
	$raw = $modSettings['adp_live'] ?? '';
	$live = $raw === '-' ? array() : json_decode($raw, true);
	if (!is_array($live) || ($live && ($live['v'] ?? 0) !== 2))
	{
		require_once $sourcedir . '/AdProCount.php';
		$live = adp_build_live();
	}
	elseif (!empty($live['q']))
		$live['c'] = adp_live_rows(false);
	return $live = $live + array('p' => array(), 'c' => array(), 's' => array(), 'f' => array());
}

/** Forums with very many campaigns: too big for a setting, so they are read (and cached for a minute where a cache is on). */
function adp_live_rows($fresh)
{
	global $sourcedir;
	$rows = $fresh ? null : cache_get_data('adp_campaigns', 60);
	if (!is_array($rows))
	{
		require_once $sourcedir . '/AdProCount.php';
		$rows = adp_running();
		cache_put_data('adp_campaigns', $rows, 60);
	}
	return $rows;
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

/** Does a campaign pass every targeting rule for this visitor and page? Rules that aren't set are left out of the row. */
function adp_eligible($c, $now = null)
{
	global $user_info, $board;
	$now = $now ?? time();
	if ((!empty($c['starts']) && $c['starts'] > $now) || (!empty($c['ends']) && $c['ends'] <= $now))
		return false;
	$groups = array_map('intval', (array) $user_info['groups']);
	if (!empty($c['target_groups']) && !array_intersect(adp_csv_groups($c['target_groups']), $groups))
		return false;
	if (!empty($c['exclude_groups']) && array_intersect(adp_csv_groups($c['exclude_groups']), $groups))
		return false;
	// "0" is a real group (regular members), and empty('0') is true.
	if ((($c['target_groups'] ?? '') === '0' && !in_array(0, $groups, true)) || (($c['exclude_groups'] ?? '') === '0' && in_array(0, $groups, true)))
		return false;
	if (!empty($c['target_boards']) && (empty($board) || !in_array((int) $board, adp_csv_groups($c['target_boards']), true)))
		return false;
	if (!empty($c['countries']))
	{
		$cc = adp_country();
		if ($cc === '' || !in_array($cc, explode(',', $c['countries']), true))
			return false;
	}
	if (!empty($c['device']) && ($c['device'] === 'mobile') !== (bool) adp_is_mobile())
		return false;
	if (!empty($c['days_mask']) && !($c['days_mask'] & (1 << ((int) date('N', $now) - 1))))
		return false;
	if (isset($c['hours']))
	{
		list($from, $to) = $c['hours'];
		$h = (int) date('G', $now);
		if ($from < $to ? ($h < $from || $h >= $to) : ($h < $from && $h >= $to))
			return false;
	}
	if (!empty($c['freq_cap']) && (int) ($_SESSION['adp_fc'][date('Ymd', $now)][$c['id']] ?? 0) >= $c['freq_cap'])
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

/** One of $pool by weight, taken out of it. */
function adp_draw(&$pool)
{
	$total = 0;
	foreach ($pool as $c)
		$total += $c['weight'] ?? 10;
	$r = mt_rand(1, max(1, $total));
	foreach ($pool as $i => $c)
	{
		$r -= $c['weight'] ?? 10;
		if ($r <= 0)
		{
			unset($pool[$i]);
			return $c;
		}
	}
	return array_pop($pool);
}

/** Up to $n campaigns for a place, never the same one twice on a page. $pos is the position for positional places. */
function adp_pick($slug, $n = 1, $pos = null)
{
	static $used = array();
	$live = adp_live();
	$pool = array();
	foreach ($live['c'] as $c)
		if ($c['slug'] === $slug && !isset($used[$c['id']]) && ($pos === null || adp_position_match($c['positions'] ?? $live['p'][$slug]['positions'], $pos)) && adp_eligible($c))
			$pool[] = $c;
	$out = array();
	while ($pool && count($out) < $n)
	{
		$c = adp_draw($pool);
		$used[$c['id']] = true;
		$out[] = $c;
	}
	return $out;
}

/* ----- showing and counting ----- */

/** HTML for a place, or '' when nothing runs there. Counts impressions. */
function adp_place_html($slug, $pos = null)
{
	$place = adp_live()['p'][$slug] ?? null;
	if (!$place || !adp_request_ok())
		return '';
	$html = adp_share_html($slug, $pos);
	if ($html !== '')
		return adp_wrap_place($slug, $html, ' adp_share');
	foreach (adp_pick($slug, $place['max'], $pos) as $c)
		$html .= adp_render($c);
	if ($html === '')
		return $pos === null ? adp_filler($slug) : '';
	return adp_wrap_place($slug, $html);
}

/** The box around a place. "Post" style places look like a post in the topic. */
function adp_wrap_place($slug, $html, $extra = '', $label = true)
{
	global $modSettings, $txt;
	$post = (adp_live()['p'][$slug]['style'] ?? '') === 'post';
	return '<div class="adp_place adp_place_' . adp_h($slug) . ' adp_style_' . ($post ? 'post windowbg' : 'box') . $extra . '">'
		. ($label && !empty($modSettings['adp_label']) ? '<span class="adp_label">' . adp_h($txt['adp_label_text'] ?? 'Advertisement') . '</span>' : '') . $html . '</div>';
}

/** "Advertise here" in an empty place that has a package for sale (setting). */
function adp_filler($slug)
{
	global $modSettings, $txt, $scripturl, $user_info, $context;
	if (empty($modSettings['adp_filler']) || !in_array($slug, adp_live()['f'], true) || (!$user_info['is_guest'] && !allowedTo('adpro_buy')) || ($context['current_action'] ?? '') === 'adpro')
		return '';
	return adp_wrap_place($slug, '<a class="adp_filler" href="' . $scripturl . '?action=adpro" rel="nofollow">' . adp_h($txt['adp_advertise_here'] ?? 'Advertise here') . '</a>', ' adp_empty_place', false);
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
	if (!empty($c['more']))
		$c = array_merge($c, adp_row('SELECT title, body, html FROM {db_prefix}adp_campaigns WHERE id = {int:id}', array('id' => $c['id'])));
	adp_count_impression($c);
	$click = adp_h($scripturl . '?action=adpro;sa=go;c=' . $c['id']);
	$rel = ' rel="sponsored noopener" target="_blank"';
	$v = adp_view_attr($c['id']);
	switch ($c['type'])
	{
		case 'banner':
			list($w, $h) = $c['size'] ?? array(0, 0);
			return '<div class="adp_ad adp_banner"' . $v . '><a href="' . $click . '"' . $rel . '><img src="' . adp_h(adp_image_src($c)) . '" alt="' . adp_h($c['title']) . '"'
				. ($w ? ' width="' . $w . '"' : '') . ($h ? ' height="' . $h . '"' : '') . ' loading="lazy"></a></div>';
		case 'text':
			return '<div class="adp_ad adp_text"' . $v . '><a class="adp_text_title" href="' . $click . '"' . $rel . '>' . adp_h($c['title']) . '</a><span class="adp_text_body">' . adp_h($c['body'] ?? '') . '</span>'
				. '<span class="adp_text_url">' . adp_h((string) parse_url($c['url'], PHP_URL_HOST)) . '</span></div>';
		case 'sponsored':
			return '<div class="adp_ad adp_sponsored"' . $v . '><div class="adp_sponsored_head"><span class="adp_badge">' . adp_h($txt['adp_sponsored'] ?? 'Sponsored') . '</span> <a href="' . $click . '"' . $rel . '><strong>' . adp_h($c['title']) . '</strong></a></div>'
				. (!empty($c['image_id']) ? '<a href="' . $click . '"' . $rel . '><img class="adp_sponsored_img" src="' . adp_h(adp_image_src($c)) . '" alt="" loading="lazy"></a>' : '')
				. '<p>' . nl2br(adp_h($c['body'] ?? '')) . '</p><a class="button" href="' . $click . '"' . $rel . '>' . adp_h($txt['adp_learn_more'] ?? 'Learn more') . '</a></div>';
		case 'html':
			return '<div class="adp_ad adp_html"' . $v . '>' . $c['html'] . '</div>';
	}
	return '';
}

/** A running ad's image has a public copy that the web server sends by itself; without one, SMF sends it. */
function adp_image_src($c)
{
	global $scripturl, $settings;
	return !empty($c['file']) ? $settings['default_theme_url'] . '/images/adpro/' . $c['file'] : $scripturl . '?action=adpro;sa=img;f=' . (int) ($c['image_id'] ?? 0);
}

function adp_count_impression($c)
{
	global $user_info;
	static $registered = false;
	$id = (int) $c['id'];
	if (adp_is_bot())
		return;
	if (!empty($c['freq_cap']))
	{
		$day = date('Ymd');
		if (!isset($_SESSION['adp_fc'][$day]))
			$_SESSION['adp_fc'] = array($day => array());
		$_SESSION['adp_fc'][$day][$id] = ($_SESSION['adp_fc'][$day][$id] ?? 0) + 1;
	}
	// Advertisers don't use up their own ads by looking at them.
	if (!empty($c['member']) && $c['member'] === (int) $user_info['id'])
		return;
	if (adp_viewable() && $id > 0)
	{
		// Counted later by adp_seen_count(), when the browser reports the ad was in view.
		$t = adp_view_token();
		$_SESSION['adp_v'][$t][$id] = ($_SESSION['adp_v'][$t][$id] ?? 0) + 1;
		return;
	}
	$GLOBALS['adp_impressions'][$id] = ($GLOBALS['adp_impressions'][$id] ?? 0) + 1;
	if (!$registered)
	{
		$registered = true;
		register_shutdown_function('adp_flush', true);
	}
}

/** Writes this page's impressions: one INSERT, however many ads. */
function adp_flush($shutdown = false)
{
	global $smcFunc, $sourcedir;
	if (empty($GLOBALS['adp_impressions']))
		return;
	// The page's output is still waiting, and showing it can add more ads: adp_show_buffer() writes them all.
	if ($shutdown && in_array('adp_buffer', ob_list_handlers(), true))
		return;
	$counts = $GLOBALS['adp_impressions'];
	$GLOBALS['adp_impressions'] = array();
	$day = (int) date('Ymd');
	$rows = array();
	foreach ($counts as $id => $n)
		$rows[] = array($id, $day, $n);
	$smcFunc['db_insert']('insert', '{db_prefix}adp_hits', array('campaign_id' => 'int', 'day' => 'int', 'n' => 'int'), $rows, array('id'));
	// Now and then a page adds them up; always when one of these ads is close to what was bought.
	$near = false;
	foreach (adp_live()['c'] as $c)
		$near = $near || (!empty($c['near']) && isset($counts[$c['id']]));
	if ($near || mt_rand(1, 40) === 1)
	{
		require_once $sourcedir . '/AdProCount.php';
		adp_add_up();
	}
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
/** Right after <body>, before the forum header. */
function template_adp_outer_above()
{
	echo adp_place_html('top_of_page');
}
/** After the footer. */
function template_adp_outer_below()
{
	echo adp_place_html('page_bottom');
}
/** Start of the content area: towers, below-menu and page-type places. */
function template_adp_inner_above()
{
	global $context;
	// The towers are hidden on narrow screens, so phones never load or count them.
	$phone = adp_is_mobile();
	$left = $phone ? '' : adp_place_html('tower_left');
	$right = $phone ? '' : adp_place_html('tower_right');
	$context['adp_towers'] = $left !== '' || $right !== '';
	$context['adp_right'] = $right;
	if ($context['adp_towers'])
		echo '<div class="adp_towers"><aside class="adp_tower adp_tower_left">', $left, '</aside><div class="adp_tower_main">';
	echo adp_place_html('above_content');
	$places = array('index' => 'board_index_top', 'board' => 'message_index_top', 'topic' => 'topic_top');
	if (isset($places[adp_page_kind()]))
		echo adp_place_html($places[adp_page_kind()]);
}
/** End of the content area. */
function template_adp_inner_below()
{
	global $context;
	if (adp_page_kind() === 'index')
		echo adp_place_html('board_index_bottom');
	echo adp_place_html('below_content');
	if (!empty($context['adp_towers']))
		echo '</div><aside class="adp_tower adp_tower_right">', $context['adp_right'], '</aside></div>';
}

/** Runs for each post: link words, and once per page it wraps the message loop so ads print between posts. */
function adp_show_post(&$output)
{
	global $context;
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

/** The finished page: between categories and the welcome area, which have no hook. */
function adp_show_buffer($buffer)
{
	// Render a place only where its spot exists, so impressions are never counted for ads that can't show.
	if (($p = strpos($buffer, '<div id="inner_section">')) !== false && ($welcome = adp_place_html('welcome')) !== '')
		$buffer = substr_replace($buffer, $welcome, $p, 0);
	if (adp_page_kind() === 'index' && isset(adp_live()['p']['between_categories']))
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
	// This runs while the page is sent, after shutdown functions, so write the impressions now.
	adp_flush();
	return $buffer;
}

/** Sponsored link words inside a post's HTML (never inside links, code or tags). Up to the set number per page. */
function adp_link_words_apply(&$message)
{
	global $modSettings, $scripturl, $txt;
	static $words = null, $re = '', $done = 0;
	$max = max(0, (int) ($modSettings['adp_link_max'] ?? 3));
	if ($words === null)
	{
		$words = array();
		$live = adp_live();
		$running = array();
		if ($max && isset($live['p']['link_words']))
			foreach ($live['c'] as $c)
				if ($c['slug'] === 'link_words' && !empty($c['keywords']) && adp_eligible($c))
					$running[] = $c;
		// Advertisers who chose the same word take turns, by weight.
		while ($running)
		{
			$c = adp_draw($running);
			foreach (explode(',', $c['keywords']) as $w)
				if (($w = mb_strtolower(trim($w), 'UTF-8')) !== '' && !isset($words[$w]))
					$words[$w] = $c;
		}
		if ($words)
		{
			// Longest first, all in one pass: a word is never linked inside another link.
			$list = array_map('strval', array_keys($words));
			usort($list, function ($a, $b) { return strlen($b) - strlen($a); });
			$list = array_map(function ($w) { return str_replace("'", '(?:\'|&#0?39;|&apos;)', preg_quote($w, '~')); }, $list);
			$re = '~(?<![\pL\pN&#])(?:' . implode('|', $list) . ')(?![\pL\pN])~iu';
		}
	}
	if (!$words || $done >= $max || !preg_match($re, $message))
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
		if ($depth || $part === '' || $done >= $max)
			continue;
		$new = preg_replace_callback($re, function ($m) use (&$words, &$done, $max, $scripturl, $txt)
		{
			$key = mb_strtolower(str_replace(array('&#39;', '&#039;', '&apos;'), "'", $m[0]), 'UTF-8');
			if ($done >= $max || empty($words[$key]))
				return $m[0];
			$c = $words[$key];
			$words[$key] = false;
			$done++;
			adp_count_impression($c);
			return '<a class="adp_linkword" href="' . adp_h($scripturl . '?action=adpro;sa=go;c=' . $c['id']) . '" rel="sponsored noopener" target="_blank" title="'
				. adp_h($txt['adp_sponsored'] ?? 'Sponsored') . '"' . adp_view_attr($c['id']) . '>' . $m[0] . '</a>';
		}, $part);
		if ($new !== null)
			$parts[$i] = $new;
	}
	$message = implode('', $parts);
}

/** Revenue sharing: on a member's own topics, their approved code sometimes replaces the ad. */
function adp_share_html($slug, $pos)
{
	global $modSettings, $context;
	static $share = null;
	if (!in_array($slug, array('topic_top', 'after_post'), true) || empty($context['topic_starter_id']) || !in_array((int) $context['topic_starter_id'], adp_live()['s'], true)
		|| ($pos !== null && !adp_position_match(adp_live()['p'][$slug]['positions'], $pos)) || mt_rand(1, 100) > (int) ($modSettings['adp_share_percent'] ?? 20))
		return '';
	if ($share === null)
		$share = adp_row('SELECT id, html FROM {db_prefix}adp_share WHERE member = {int:m} AND approved = 1', array('m' => (int) $context['topic_starter_id']));
	if (!$share)
		return '';
	// Counted with the ads, under a negative number.
	adp_count_impression(array('id' => -(int) $share['id']));
	return $share['html'];
}
