<?php
/**
 * AdPro 1.2.0 - the Advertise pages: packages, orders, campaigns, coupons, invoices, waiting lists.
 *
 * @package AdPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

loadLanguage('AdProAds+AdPro');
require_once __DIR__ . '/AdProCount.php';
require_once __DIR__ . '/AdProPayments.php';
require_once __DIR__ . '/AdProTasks.php';

/** Template and stylesheets for the Advertise and admin pages. */
function adp_page_files()
{
	loadTemplate('AdPro');
	loadCSSFile('adpro-ads.css', array('minimize' => true, 'default_theme' => true), 'adp_ads_css');
	loadCSSFile('adpro.css', array('minimize' => true, 'default_theme' => true), 'adp_css');
}
/** One line of a CSV file. PHP 8.4 wants every option named. */
function adp_csv_line($out, $cells)
{
	fputcsv($out, array_map('adp_emoji', $cells), ',', '"', '');
}

/** The Advertise pages. */
function adp_pages()
{
	global $context, $txt, $scripturl, $user_info, $modSettings;
	$sa = adp_in($_GET, 'sa');
	$id = (int) adp_in($_GET, 'id');
	adp_page_files();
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
			// Start from an ad this member ran before.
			$context['adp_campaign'] = (int) adp_in($_GET, 'from') ? adp_earlier_ad((int) adp_in($_GET, 'from'), $p, $context['adp_place'], $context['adp_manage']) : array();
			$context['adp_earlier'] = adp_rows('SELECT id, name, type FROM {db_prefix}adp_campaigns WHERE member = {int:m} AND type IN ({array_string:types}) ORDER BY id DESC LIMIT 10',
				array('m' => adp_member(), 'types' => explode(',', $p['types'])));
			$context['adp_sold_out'] = adp_package_full($p, adp_member());
			$context['adp_staff_only'] = $context['adp_sold_out'] && $context['adp_manage'];
			$context['adp_coupons_on'] = (bool) adp_row('SELECT id FROM {db_prefix}adp_coupons WHERE active = 1 LIMIT 1');
			$context['page_title'] = adp_h($p['name']);
			$context['linktree'][] = array('name' => adp_h($p['name']));
			$context['sub_template'] = 'adp_buy';
			adp_load_form_script();
			break;
		case 'campaigns':
			adp_add_up();
			$context['adp_rows'] = adp_rows('SELECT c.*, p.name AS place_name FROM {db_prefix}adp_campaigns AS c LEFT JOIN {db_prefix}adp_places AS p ON (p.id = c.place_id)
				WHERE c.member = {int:m} ORDER BY CASE c.state WHEN {string:a} THEN 0 WHEN {string:r} THEN 1 WHEN {string:u} THEN 2 ELSE 3 END, c.id DESC LIMIT 200',
				array('m' => adp_member(), 'a' => 'active', 'r' => 'pending_review', 'u' => 'unpaid'));
			$context['adp_prefs'] = adp_prefs(adp_member());
			$context['adp_weekly_on'] = !empty($modSettings['adp_weekly_report']);
			$context['page_title'] = $txt['adp_my_campaigns'];
			$context['sub_template'] = 'adp_campaigns';
			break;
		case 'campaign':
			adp_add_up();
			$c = adp_my_campaign($id);
			$context['adp_campaign'] = $c;
			$context['adp_place'] = adp_place((int) $c['place_id']);
			$context['adp_package'] = adp_package((int) $c['package_id']);
			$context['adp_stats'] = adp_rows('SELECT day, impressions, clicks FROM {db_prefix}adp_stats WHERE campaign_id = {int:id} AND day >= {int:from} ORDER BY day DESC',
				array('id' => $id, 'from' => (int) date('Ymd', time() - 30 * 86400)));
			$context['adp_orders'] = adp_rows('SELECT * FROM {db_prefix}adp_orders WHERE campaign_id = {int:id} ORDER BY id DESC', array('id' => $id));
			$context['adp_boards'] = adp_board_list($c['target_boards']);
			$context['adp_coupons_on'] = (bool) adp_row('SELECT id FROM {db_prefix}adp_coupons WHERE active = 1 LIMIT 1');
			$context['page_title'] = adp_h($c['name']);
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
			adp_add_up();
			$context['adp_share'] = adp_row('SELECT * FROM {db_prefix}adp_share WHERE member = {int:m}', array('m' => adp_member()));
			$context['sub_template'] = 'adp_share';
			break;
		default:
			$context['adp_packages'] = adp_rows('SELECT k.*, p.name AS place_name, p.slug, p.width, p.height, p.description AS place_desc
				FROM {db_prefix}adp_packages AS k INNER JOIN {db_prefix}adp_places AS p ON (p.id = k.place_id AND p.active = 1)
				WHERE k.active = 1 ORDER BY p.sort, k.sort, k.price');
			$used = adp_slots_used(array_column(array_filter($context['adp_packages'], function ($k) { return (int) $k['slots'] > 0; }), 'id'), (int) $user_info['id']);
			foreach ($context['adp_packages'] as $i => $k)
				$context['adp_packages'][$i]['sold_out'] = (int) $k['slots'] > 0 && ($used[(int) $k['id']] ?? 0) >= (int) $k['slots'];
			$context['adp_waiting'] = $user_info['is_guest'] ? array() : array_map('intval', array_column(adp_rows('SELECT package_id FROM {db_prefix}adp_waitlist WHERE member = {int:m}',
				array('m' => (int) $user_info['id'])), 'package_id'));
			$context['adp_waitlist_on'] = !empty($modSettings['adp_waitlist']);
			$context['sub_template'] = 'adp_packages';
	}
}

function adp_in($data, $key)
{
	return isset($data[$key]) && is_string($data[$key]) ? trim($data[$key]) : '';
}
function adp_get($key)
{
	return html_entity_decode(adp_in($_GET, $key), ENT_QUOTES, 'UTF-8');
}
/** Length in characters, as people count them. */
function adp_len($s)
{
	return mb_strlen(adp_emoji($s), 'UTF-8');
}
/** Does a text fit its column? MySQL forums need about 9 characters for an emoji. */
function adp_fits($s, $chars, $column)
{
	return adp_len($s) <= $chars && mb_strlen(preg_replace('/[\x{10000}-\x{10FFFF}]/u', '&#000000;', $s), 'UTF-8') <= $column;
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
function adp_countries($s)
{
	$out = array();
	foreach (preg_split('/[\s,]+/', strtoupper((string) $s)) as $c)
		if (preg_match('/^[A-Z]{2}$/D', $c))
			$out[] = $c;
	return implode(',', array_unique($out));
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
/** Boards this member can see. Boards an ad already uses ($chosen) stay in the list. */
function adp_board_list($chosen = '')
{
	return adp_rows('SELECT b.id_board, b.name, c.name AS cat FROM {db_prefix}boards AS b INNER JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
		WHERE b.redirect = {string:blank} AND ({query_see_board}' . (allowedTo('adpro_manage') ? ' OR 1=1' : '') . ' OR b.id_board IN ({array_int:chosen})) ORDER BY c.cat_order, b.board_order',
		array('blank' => '', 'chosen' => adp_ints($chosen) ?: array(0)));
}

/** How many places of each package are taken: by campaigns, by renewals being paid, and by others on the waiting list who were just told. */
function adp_slots_used($ids, $member = 0)
{
	$ids = array_values(array_filter(array_map('intval', $ids)));
	$used = array();
	if (!$ids)
		return $used;
	foreach (adp_rows('SELECT c.package_id, COUNT(*) AS n FROM {db_prefix}adp_campaigns AS c WHERE c.package_id IN ({array_int:ids}) AND (c.state IN ({array_string:live})
			OR (c.state = {string:done} AND EXISTS (SELECT 1 FROM {db_prefix}adp_orders AS o WHERE o.campaign_id = c.id AND o.kind = {string:renew} AND o.state = {string:pending})))
		GROUP BY c.package_id', array('ids' => $ids, 'live' => array('active', 'paused', 'pending_review', 'unpaid'), 'done' => 'expired', 'renew' => 'renew', 'pending' => 'pending')) as $r)
		$used[(int) $r['package_id']] = (int) $r['n'];
	foreach (adp_rows('SELECT package_id, COUNT(*) AS n FROM {db_prefix}adp_waitlist WHERE package_id IN ({array_int:ids}) AND notified > 0 AND member != {int:m} GROUP BY package_id',
		array('ids' => $ids, 'm' => (int) $member)) as $r)
		$used[(int) $r['package_id']] = ($used[(int) $r['package_id']] ?? 0) + (int) $r['n'];
	return $used;
}

/** Is a limited package sold out for this member? */
function adp_package_full($k, $member = 0)
{
	return (int) $k['slots'] > 0 && (adp_slots_used(array($k['id']), $member)[(int) $k['id']] ?? 0) >= (int) $k['slots'];
}

/** The parts of a member's earlier ad that a new one can start from. */
function adp_earlier_ad($id, $k, $place, $staff)
{
	$c = adp_my_campaign($id);
	if (!in_array($c['type'], explode(',', $k['types']), true))
		return array();
	$out = array_intersect_key($c, array_flip(array('id', 'type', 'name', 'title', 'body', 'url', 'keywords', 'target_boards', 'countries', 'device', 'image_id')));
	if ((int) $out['image_id'] && !adp_image_fits((int) $out['image_id'], $c['type'] === 'banner' ? $place : array()))
		$out['image_id'] = 0;
	return $out;
}
/** Is a stored image small enough for a place? */
function adp_image_fits($id, $place)
{
	$f = adp_row('SELECT width, height FROM {db_prefix}adp_files WHERE id = {int:id}', array('id' => (int) $id));
	return $f && (!$place || !(int) $place['width'] || !(int) $place['height'] || ((int) $f['width'] <= (int) $place['width'] && (int) $f['height'] <= (int) $place['height']));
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
/** Deletes an image no campaign uses any more. */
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
		'target_boards' => implode(',', array_intersect(adp_ints($_POST['target_boards'] ?? array()), array_map('intval', array_column(adp_board_list($old['target_boards'] ?? ''), 'id_board')))),
		'countries' => adp_countries(adp_in($_POST, 'countries')),
		'device' => in_array(adp_in($_POST, 'device'), array('mobile', 'desktop'), true) ? adp_in($_POST, 'device') : 'all',
	);
	if ($d['name'] === '')
		$d['name'] = $d['title'] !== '' ? $d['title'] : ($old['name'] ?? 'Campaign');
	if (!adp_fits($d['name'], 80, 255) || !adp_fits($d['title'], 80, 255) || !adp_fits($d['body'], 255, 1000) || strlen($d['target_boards']) > 255 || strlen($d['countries']) > 255)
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
function adp_buy($packageId)
{
	global $smcFunc, $user_info, $modSettings;
	$member = adp_member();
	$k = adp_package($packageId);
	if (!$k || !$k['active'])
		adp_error('missing');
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
	// Staff can run any package at no cost (competition prize, partner, house ad), even a sold-out one.
	$comp = $staff && isset($_POST['comp']);
	if (!$comp && adp_package_full($k, $member))
		adp_error('package_full');
	$compReason = $comp ? adp_in($_POST, 'comp_reason') : '';
	if ($comp && ($compReason === '' || !adp_fits($compReason, 255, 255)))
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
		$from = (int) adp_in($_POST, 'from');
		if (!$image && $from)
			$image = (int) (adp_earlier_ad($from, $k, $place, $staff)['image_id'] ?? 0);
		if (!$image && $d['type'] === 'banner')
			adp_error('image_error');
	}
	$smcFunc['db_transaction']('begin');
	$cid = adp_insert('campaigns', $d + array('member' => $owner, 'member_name' => $ownerName, 'package_id' => (int) $k['id'], 'place_id' => (int) $place['id'],
		'image_id' => $image, 'target_groups' => $d['target_groups'] ?? '', 'exclude_groups' => $d['exclude_groups'] ?? '', 'positions' => $d['positions'] ?? '',
		'days_mask' => $d['days_mask'] ?? 0, 'hour_from' => $d['hour_from'] ?? -1, 'hour_to' => $d['hour_to'] ?? -1, 'freq_cap' => $d['freq_cap'] ?? 0, 'weight' => $d['weight'] ?? 10,
		'starts' => $starts, 'ends' => 0, 'billing' => $k['billing'], 'quota' => 0, 'impressions' => 0, 'clicks' => 0, 'state' => 'unpaid', 'reject_reason' => '',
		'comp' => (int) $comp, 'comp_reason' => $compReason, 'comp_by' => $comp ? $member : 0, 'order_id' => 0, 'created' => time(), 'approved_at' => 0, 'reminded' => 0,
		'source' => '', 'revision' => 1, 'staff_paused' => 0, 'recheck' => 0, 'review_from' => 0));
	// Two buyers can pass the sold-out check at the same moment; the second one stops here.
	if ((int) $k['slots'] && !$comp)
	{
		if ((adp_slots_used(array($k['id']), $member)[(int) $k['id']] ?? 0) > (int) $k['slots'])
			adp_abort('package_full', $image);
	}
	$oid = adp_new_order($cid, $k, 'new', $owner, $ownerName, $method, $comp ? $compReason : '', $coupon, $image);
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
function adp_new_order($cid, $k, $kind, $member, $name, $method, $note, $coupon = array(), $image = 0)
{
	global $modSettings, $user_info;
	list($list, $discount, $amount, $method) = adp_quote($k, $method, $coupon);
	if ($discount > 0)
	{
		// Claim one use of the coupon; fails if it ran out in the meantime.
		adp_query('UPDATE {db_prefix}adp_coupons SET uses = uses + 1 WHERE id = {int:id} AND active = 1 AND (max_uses = 0 OR uses < max_uses)', array('id' => (int) $coupon['id']));
		if (!adp_affected())
			adp_abort('coupon_error', $image);
	}
	$email = adp_row('SELECT email_address FROM {db_prefix}members WHERE id_member = {int:m}', array('m' => $member));
	return adp_insert('orders', array('member' => $member, 'buyer_name' => $name, 'email' => (string) ($email['email_address'] ?? ''), 'campaign_id' => $cid,
		'package_id' => (int) $k['id'], 'kind' => $kind, 'amount' => $amount, 'currency' => $modSettings['adp_currency'] ?? 'GBP', 'pay_method' => $method,
		'state' => 'pending', 'ticket' => bin2hex(random_bytes(20)), 'stripe_session' => '', 'pay_started' => 0, 'pay_ref' => '', 'capture_ref' => '', 'pay_attempt' => 0,
		'refunded' => 0, 'created' => time(), 'paid_at' => 0, 'note' => $method === 'comp' ? sprintf('%s (%s %s)', $note, $modSettings['adp_currency'] ?? 'GBP', adp_decimal((int) $k['price'])) : '',
		'list_price' => $list, 'discount' => $discount, 'coupon_id' => $discount > 0 ? (int) $coupon['id'] : 0, 'invoice_no' => 0, 'bill_to' => ''));
}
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
/** Undoes an order that can't go through, with the image uploaded for it. */
function adp_abort($key, $image = 0)
{
	global $smcFunc;
	$smcFunc['db_transaction']('rollback');
	adp_file_gc($image);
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
	if ($comp && ($reason === '' || !adp_fits($reason, 255, 255)))
		adp_error('comp_reason_error');
	// A finished campaign gave its place in a limited package back, so there has to be one free again.
	$again = !$comp && (int) $k['slots'] && $c['state'] === 'expired' && !adp_row('SELECT id FROM {db_prefix}adp_orders WHERE campaign_id = {int:id} AND kind = {string:r} AND state = {string:p} LIMIT 1',
		array('id' => (int) $c['id'], 'r' => 'renew', 'p' => 'pending'));
	if ($again && adp_package_full($k, (int) $c['member']))
		adp_error('package_full');
	$method = $comp ? 'comp' : adp_pick_method();
	$coupon = $comp ? array() : adp_coupon_find(adp_in($_POST, 'coupon'), (int) $k['id']);
	adp_quote($k, $method, $coupon);
	$smcFunc['db_transaction']('begin');
	$oid = adp_new_order((int) $c['id'], $k, 'renew', (int) $c['member'], $c['member_name'], $method, $reason, $coupon);
	if ($again && (adp_slots_used(array($k['id']), (int) $c['member'])[(int) $k['id']] ?? 0) > (int) $k['slots'])
		adp_abort('package_full');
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
		// An ad that was changed after it finished is checked before it runs again.
		if ($c['state'] === 'expired' && !empty($c['recheck']) && !empty($k['approval']))
			$data += array('state' => 'pending_review', 'review_from' => $now);
		elseif ($c['state'] === 'expired')
			$data += array('state' => 'active', 'recheck' => 0);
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
	if ((int) adp_in($_POST, 'revision') !== (int) $c['revision'])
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
	// An advertiser's changes go back to review when the package needs approval, and always after staff turned the ad down.
	$review = !$staff && ((!empty($k['approval']) && in_array($c['state'], array('active', 'paused'), true)) || $c['state'] === 'rejected');
	if ($review)
		$data += array('state' => 'pending_review', 'review_from' => (int) $c['review_from'] ?: time());
	// A finished ad stays finished, but its new version waits for staff before it can run or be linked to again.
	elseif (!$staff && $c['state'] === 'expired' && !empty($k['approval']))
		$data['recheck'] = 1;
	elseif ($staff)
		$data['recheck'] = 0;
	adp_query('UPDATE {db_prefix}adp_campaigns SET revision = revision + 1 WHERE id = {int:id} AND revision = {int:rev}', array('id' => (int) $c['id'], 'rev' => (int) adp_in($_POST, 'revision')));
	if (!adp_affected())
	{
		adp_file_gc($newImage);
		adp_error('changed');
	}
	adp_update('campaigns', (int) $c['id'], $data);
	if ($image !== (int) $c['image_id'])
		adp_file_gc((int) $c['image_id']);
	adp_flush_cache();
	if ($review)
		adp_on_event('campaign_review', array(), adp_campaign((int) $c['id']));
	adp_go('campaign', (int) $c['id']);
}
/** What staff pause, only staff can resume. */
function adp_pause($c, $pause)
{
	$staff = allowedTo('adpro_manage');
	if ($pause && $c['state'] === 'active')
		adp_update('campaigns', (int) $c['id'], array('state' => 'paused', 'staff_paused' => (int) ($staff && (int) $c['member'] !== adp_member())));
	elseif (!$pause && $c['state'] === 'paused' && ($staff || empty($c['staff_paused'])))
		adp_update('campaigns', (int) $c['id'], array('state' => 'active', 'staff_paused' => 0));
	else
		adp_error($c['state'] === 'paused' && !$pause ? 'staff_paused_error' : 'changed');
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
	adp_add_up();
	adp_query('DELETE FROM {db_prefix}adp_share WHERE member = {int:m}', array('m' => $member));
	if ($html !== '')
	{
		$smcFunc['db_insert']('insert', '{db_prefix}adp_share', array('member' => 'int', 'html' => 'string', 'approved' => 'int', 'stamp' => 'int', 'impressions' => 'int'),
			array($member, $html, 0, time(), 0), array('id'));
		adp_on_event('share_review', array(), array('id' => $member, 'member' => $member, 'name' => ''));
	}
	adp_flush_cache();
	adp_go('share');
}

/** The script for the live ad preview on buy and edit forms. */
function adp_load_form_script()
{
	global $txt;
	loadJavaScriptFile('adpro-form.js', array('minimize' => true, 'defer' => true, 'default_theme' => true), 'adp_form_js');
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
		$smcFunc['db_insert']('ignore', '{db_prefix}adp_advertisers', array('member' => 'int', 'weekly' => 'int', 'last_report' => 'int'), array($member, $weekly, time()), array('member'));
	adp_go('campaigns');
}

/** The advertiser's company name and address for invoices. */
function adp_save_billing($o)
{
	if ((int) $o['member'] !== adp_member() && !allowedTo('adpro_manage'))
		adp_error('missing');
	$bill = trim(str_replace("\r", '', (string) ($_POST['bill_to'] ?? '')));
	if (!adp_fits($bill, 500, 1000))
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
	elseif (adp_package_full($k, $member))
		$smcFunc['db_insert']('ignore', '{db_prefix}adp_waitlist', array('member' => 'int', 'package_id' => 'int', 'stamp' => 'int', 'notified' => 'int'),
			array($member, (int) $k['id'], time(), 0), array('member', 'package_id'));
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

/**
 * Approving a campaign: days that were bought start now (or on the start date), and days that passed while staff looked at
 * a changed ad are given back.
 */
function adp_approve_dates($c, $now = null)
{
	$now = $now ?? time();
	$data = array('starts' => (int) $c['starts'] ?: $now, 'review_from' => 0, 'recheck' => 0, 'staff_paused' => 0);
	if ($c['billing'] === 'days' && !(int) $c['ends'] && (int) $c['quota'] > 0)
		$data['ends'] = max($data['starts'], $now) + (int) $c['quota'] * 86400;
	elseif ($c['billing'] === 'days' && (int) $c['ends'] && (int) $c['review_from'] && (int) $c['ends'] > (int) $c['review_from'])
		$data['ends'] = (int) $c['ends'] + max(0, $now - max((int) $c['review_from'], $data['starts']));
	return $data;
}

/** The advertiser's daily stats for one campaign as CSV. */
function adp_campaign_csv($c)
{
	adp_add_up();
	$rows = adp_rows('SELECT day, impressions, clicks FROM {db_prefix}adp_stats WHERE campaign_id = {int:id} ORDER BY day', array('id' => (int) $c['id']));
	$name = adp_file_name($c['name']);
	while (ob_get_level())
		ob_end_clean();
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="adpro-' . ($name !== '' ? $name : 'campaign') . '-' . (int) $c['id'] . '.csv"');
	header('Cache-Control: private, no-store');
	header('X-Content-Type-Options: nosniff');
	$out = fopen('php://output', 'w');
	adp_csv_line($out, array('day', 'impressions', 'clicks', 'ctr_percent'));
	foreach ($rows as $r)
		adp_csv_line($out, array(adp_day_text($r['day']), (int) $r['impressions'], (int) $r['clicks'], (int) $r['impressions'] ? number_format(100 * $r['clicks'] / $r['impressions'], 2, '.', '') : '0.00'));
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
