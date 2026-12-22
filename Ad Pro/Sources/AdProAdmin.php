<?php
/**
 * AdPro 1.2.0 - Admin > Configuration > AdPro.
 * Campaigns (approval, complimentary campaigns), orders, packages, places, reports, revenue share, importers, settings.
 *
 * @package AdPro
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

function adp_admin()
{
	global $context, $txt, $sourcedir, $scripturl;
	require_once $sourcedir . '/AdProCore.php';
	adp_page_files();
	loadTemplate('AdProAdmin');
	// Page views counted since the last time, so every figure is exact.
	adp_add_up();
	$subs = array(
		'overview' => array('adp_admin_overview', 'adpro_manage'),
		'campaigns' => array('adp_admin_campaigns', 'adpro_manage'),
		'orders' => array('adp_admin_orders', 'adpro_manage'),
		'packages' => array('adp_admin_packages', 'adpro_manage'),
		'coupons' => array('adp_admin_coupons', 'adpro_manage'),
		'places' => array('adp_admin_places', 'adpro_manage'),
		'reports' => array('adp_admin_reports', 'adpro_manage'),
		'share' => array('adp_admin_share', 'adpro_manage'),
		'import' => array('adp_admin_import', 'admin_forum'),
		'settings' => array('adp_admin_settings', 'admin_forum'),
	);
	$sa = isset($_GET['sa'], $subs[$_GET['sa']]) ? $_GET['sa'] : 'overview';
	isAllowedTo($subs[$sa][1]);
	$context['page_title'] = $txt['adp_name'];
	$context[$context['admin_menu_name']]['tab_data'] = array('title' => $txt['adp_name'], 'description' => $txt['adp_admin_desc'],
		'tabs' => array_fill_keys(array_keys($subs), array()));
	$context['adp_admin_url'] = $scripturl . '?action=admin;area=adpro;sa=' . $sa;
	$context['adp_admin_sa'] = $sa;
	$context['adp_manage'] = true;
	call_user_func($subs[$sa][0]);
}

function adp_admin_back($sa, $extra = '')
{
	redirectexit('action=admin;area=adpro;sa=' . $sa . $extra);
}

/* ----- overview ----- */

function adp_admin_overview()
{
	global $context, $modSettings;
	$now = time();
	$from = $now - 29 * 86400;
	$p = array('from' => (int) date('Ymd', $from), 'to' => (int) date('Ymd', $now), 'fts' => $from, 'paid' => array('paid', 'refunded'), 'comp' => 'comp');
	$counts = array();
	foreach (adp_rows('SELECT state, COUNT(*) AS n FROM {db_prefix}adp_campaigns GROUP BY state') as $r)
		$counts[$r['state']] = (int) $r['n'];
	$context['adp_counts'] = $counts;
	$context['adp_pending_orders'] = (int) adp_row('SELECT COUNT(*) AS n FROM {db_prefix}adp_orders WHERE state = {string:p}', array('p' => 'pending'))['n'];
	$context['adp_waiting_total'] = (int) adp_row('SELECT COUNT(*) AS n FROM {db_prefix}adp_waitlist WHERE notified = 0')['n'];
	$context['adp_share_waiting'] = !empty($modSettings['adp_share_enable']) ? (int) adp_row('SELECT COUNT(*) AS n FROM {db_prefix}adp_share WHERE approved = 0')['n'] : 0;
	$context['adp_money'] = adp_row('SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS gross, COALESCE(SUM(refunded), 0) AS refunded FROM {db_prefix}adp_orders
		WHERE state IN ({array_string:paid}) AND pay_method != {string:comp} AND paid_at >= {int:fts}', $p);
	$context['adp_series'] = adp_day_series(adp_rows('SELECT day, SUM(impressions) AS impressions, SUM(clicks) AS clicks FROM {db_prefix}adp_stats
		WHERE day BETWEEN {int:from} AND {int:to} GROUP BY day', $p), $from, $now);
	$context['adp_review'] = adp_rows('SELECT c.id, c.name, c.member_name, c.type, c.created, c.revision, p.name AS place_name FROM {db_prefix}adp_campaigns AS c
		LEFT JOIN {db_prefix}adp_places AS p ON (p.id = c.place_id) WHERE c.state = {string:r} ORDER BY c.id LIMIT 10', array('r' => 'pending_review'));
	$context['adp_top'] = adp_rows('SELECT s.campaign_id, c.name, c.member_name, SUM(s.impressions) AS impressions, SUM(s.clicks) AS clicks
		FROM {db_prefix}adp_stats AS s INNER JOIN {db_prefix}adp_campaigns AS c ON (c.id = s.campaign_id)
		WHERE s.day BETWEEN {int:from} AND {int:to} GROUP BY s.campaign_id, c.name, c.member_name ORDER BY impressions DESC LIMIT 5', $p);
	$context['adp_recent_orders'] = adp_rows('SELECT o.id, o.buyer_name, o.amount, o.currency, o.state, o.pay_method, o.created, c.name AS campaign_name
		FROM {db_prefix}adp_orders AS o LEFT JOIN {db_prefix}adp_campaigns AS c ON (c.id = o.campaign_id) ORDER BY o.id DESC LIMIT 8');
	$context['adp_ending'] = adp_rows('SELECT id, name, member_name, billing, quota, impressions, clicks, ends FROM {db_prefix}adp_campaigns
		WHERE state = {string:a} AND member > 0 AND ((ends > 0 AND ends <= {int:soon}) OR (billing = {string:imp} AND quota > 0 AND impressions * 10 >= quota * 9)
			OR (billing = {string:clk} AND quota > 0 AND clicks * 10 >= quota * 9)) ORDER BY ends LIMIT 8',
		array('a' => 'active', 'soon' => $now + 7 * 86400, 'imp' => 'impressions', 'clk' => 'clicks'));
	$context['adp_checks'] = adp_setup_checks();
	$context['sub_template'] = 'adp_admin_overview';
}

/** Things worth fixing before selling ads. */
function adp_setup_checks()
{
	global $modSettings;
	$out = array();
	if (empty($modSettings['adp_enabled']))
		$out[] = 'check_disabled';
	if (!adp_row('SELECT id FROM {db_prefix}adp_packages WHERE active = 1 LIMIT 1'))
		$out[] = 'check_no_packages';
	if (!adp_stripe_enabled() && !adp_paypal_enabled())
		$out[] = 'check_no_gateway';
	if (!is_dir(adp_storage()) || !is_writable(adp_storage()))
		$out[] = 'check_storage';
	if (!empty($modSettings['adp_invoice_tax_rate']) && trim((string) ($modSettings['adp_invoice_name'] ?? '')) === '')
		$out[] = 'check_invoice';
	return $out;
}

/* ----- campaigns ----- */

function adp_admin_campaigns()
{
	global $context, $smcFunc, $user_info;
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession();
		$id = (int) adp_in($_POST, 'id');
		$do = adp_in($_POST, 'do');
		if ($do === 'save')
		{
			$id = adp_admin_save_campaign($id);
			adp_admin_back('campaigns', ';edit=' . $id . ';saved');
		}
		$c = adp_campaign($id);
		if (!$c)
			adp_error('missing');
		switch ($do)
		{
			case 'approve':
				if (!in_array($c['state'], array('pending_review', 'rejected'), true))
					adp_error('changed');
				// The advertiser may have edited the ad since this page was opened: approve only what was on it.
				if ((int) adp_in($_POST, 'seen_rev') !== (int) $c['revision'])
					adp_error('approve_seen');
				adp_update('campaigns', $id, array('state' => 'active', 'approved_at' => time(), 'reject_reason' => '') + adp_approve_dates($c));
				adp_on_event('campaign_live', adp_order_raw((int) $c['order_id']) ?: array(), adp_campaign($id));
				break;
			case 'reject':
				$reason = adp_in($_POST, 'reason');
				if ($reason === '' || !adp_fits($reason, 255, 1000) || !in_array($c['state'], array('pending_review', 'active', 'paused'), true))
					adp_error('reason_error');
				adp_update('campaigns', $id, array('state' => 'rejected', 'reject_reason' => $reason, 'review_from' => (int) $c['review_from'] ?: ($c['state'] === 'pending_review' ? 0 : time())));
				adp_on_event('campaign_rejected', adp_order_raw((int) $c['order_id']) ?: array(), adp_campaign($id));
				break;
			case 'pause':
			case 'resume':
				adp_pause($c, $do === 'pause');
				break;
			case 'end':
				if (!in_array($c['state'], array('active', 'paused'), true))
					adp_error('changed');
				adp_update('campaigns', $id, array('state' => 'expired'));
				break;
			case 'copy':
				$id = adp_admin_copy($c);
				adp_flush_cache();
				adp_admin_back('campaigns', ';edit=' . $id);
				break;
			case 'delete':
				adp_query('DELETE FROM {db_prefix}adp_campaigns WHERE id = {int:id}', array('id' => $id));
				adp_query('DELETE FROM {db_prefix}adp_stats WHERE campaign_id = {int:id}', array('id' => $id));
				adp_file_gc((int) $c['image_id']);
				break;
			default:
				adp_error('invalid');
		}
		adp_flush_cache();
		adp_admin_back('campaigns', isset($_POST['back_edit']) ? ';edit=' . $id : '');
	}
	if (isset($_GET['edit']) || isset($_GET['new']))
	{
		$c = isset($_GET['edit']) ? adp_campaign((int) $_GET['edit']) : array();
		if (isset($_GET['edit']) && !$c)
			adp_error('missing');
		$context['adp_campaign'] = $c;
		$context['adp_places'] = adp_rows('SELECT * FROM {db_prefix}adp_places ORDER BY sort, name');
		$context['adp_place'] = $c ? adp_place((int) $c['place_id']) : array();
		$context['adp_boards'] = adp_board_list($c['target_boards'] ?? '');
		$context['adp_groups'] = adp_rows('SELECT id_group, group_name FROM {db_prefix}membergroups WHERE min_posts = {int:no} ORDER BY group_name', array('no' => -1));
		$context['adp_stats'] = $c ? adp_day_series(adp_rows('SELECT day, impressions, clicks FROM {db_prefix}adp_stats WHERE campaign_id = {int:id} AND day >= {int:from}',
			array('id' => (int) $c['id'], 'from' => (int) date('Ymd', time() - 29 * 86400))), time() - 29 * 86400, time()) : array();
		$context['adp_orders'] = $c ? adp_rows('SELECT * FROM {db_prefix}adp_orders WHERE campaign_id = {int:id} ORDER BY id DESC', array('id' => (int) $c['id'])) : array();
		$context['sub_template'] = 'adp_admin_campaign';
		$context['adp_admin_tab'] = 'campaigns';
		adp_load_form_script();
		return;
	}
	$where = '1=1';
	$params = array();
	$state = adp_in($_GET, 'state');
	if (in_array($state, array('unpaid', 'pending_review', 'active', 'paused', 'rejected', 'expired', 'cancelled'), true))
	{
		$where = 'c.state = {string:state}';
		$params['state'] = $state;
	}
	if (isset($_GET['comp']))
		$where .= ' AND c.comp = 1';
	$context['adp_state'] = $state;
	$context['adp_comp_filter'] = isset($_GET['comp']);
	$context['adp_counts'] = array();
	foreach (adp_rows('SELECT state, COUNT(*) AS n FROM {db_prefix}adp_campaigns GROUP BY state') as $r)
		$context['adp_counts'][$r['state']] = (int) $r['n'];
	$context['adp_rows'] = adp_rows('SELECT c.id, c.name, c.member, c.member_name, c.type, c.state, c.billing, c.quota, c.impressions, c.clicks, c.ends, c.comp, c.comp_reason, c.source, c.revision, c.staff_paused, p.name AS place_name
		FROM {db_prefix}adp_campaigns AS c LEFT JOIN {db_prefix}adp_places AS p ON (p.id = c.place_id) WHERE ' . $where . ' ORDER BY CASE WHEN c.state = {string:rev} THEN 0 ELSE 1 END, c.id DESC LIMIT 300',
		$params + array('rev' => 'pending_review'));
	$context['sub_template'] = 'adp_admin_campaigns';
}

/** Creates (complimentary) or edits any campaign with every option. */
function adp_admin_save_campaign($id)
{
	global $smcFunc, $user_info, $modSettings;
	$old = $id ? adp_campaign($id) : array();
	if ($id && !$old)
		adp_error('missing');
	$place = adp_place($id ? (int) $old['place_id'] : (int) adp_in($_POST, 'place_id'));
	if (!$place)
		adp_error('missing');
	$d = adp_read_creative($place, adp_types(), true, $old);
	$billing = adp_in($_POST, 'billing');
	if (!in_array($billing, adp_billings(), true))
		adp_error('invalid');
	$quota = max(0, (int) adp_in($_POST, 'quota'));
	if (in_array($billing, array('impressions', 'clicks'), true) && $quota < 1)
		adp_error('quota_error');
	// A date that wasn't touched keeps its time of day.
	$date = function ($field, $end) use ($old)
	{
		$v = adp_in($_POST, $field);
		return !empty($old[$field]) && $v === date('Y-m-d', (int) $old[$field]) ? (int) $old[$field] : adp_admin_date($v, $end);
	};
	$starts = $date('starts', false);
	$ends = $date('ends', true);
	// Days that were bought but haven't started have no end date yet: approving the ad sets it.
	$waiting = $old && $old['billing'] === 'days' && !(int) $old['ends'] && in_array($old['state'], array('unpaid', 'pending_review', 'rejected'), true);
	if ($waiting && $billing === 'days')
		$quota = $quota ?: (int) $old['quota'];
	elseif ($billing === 'days' && !$ends)
		adp_error('ends_error');
	$owner = 0;
	$ownerName = '';
	if ($id && (int) $old['member'] && adp_in($_POST, 'owner') === html_entity_decode($old['member_name'], ENT_QUOTES, 'UTF-8'))
	{
		// Unchanged: keep the same member even if another member now shares the name.
		$owner = (int) $old['member'];
		$ownerName = $old['member_name'];
	}
	elseif (adp_in($_POST, 'owner') !== '')
	{
		$m = adp_find_member(adp_in($_POST, 'owner'));
		$owner = (int) $m['id_member'];
		$ownerName = $m['real_name'];
	}
	$reason = adp_in($_POST, 'comp_reason');
	if ((!$id && $reason === '') || !adp_fits($reason, 255, 255))
		adp_error('comp_reason_error');
	if ($id && (int) adp_in($_POST, 'revision') !== (int) $old['revision'])
		adp_error('changed');
	$image = (int) ($old['image_id'] ?? 0);
	$new = in_array($d['type'], array('banner', 'sponsored'), true) ? adp_store_image($_FILES['image'] ?? null, $d['type'] === 'banner' ? $place : array(), $owner) : 0;
	if ($new)
		$image = $new;
	if ($d['type'] === 'banner' && !$image)
		adp_error('image_error');
	$data = $d + array('image_id' => in_array($d['type'], array('banner', 'sponsored'), true) ? $image : 0, 'billing' => $billing, 'quota' => $quota,
		'starts' => $starts, 'ends' => $ends, 'member' => $owner, 'member_name' => $ownerName);
	if ($id)
	{
		if ($reason !== '')
			$data += array('comp_reason' => $reason);
		adp_query('UPDATE {db_prefix}adp_campaigns SET revision = revision + 1 WHERE id = {int:id} AND revision = {int:rev}', array('id' => $id, 'rev' => (int) adp_in($_POST, 'revision')));
		if (!adp_affected())
		{
			adp_file_gc($new);
			adp_error('changed');
		}
		adp_update('campaigns', $id, $data + array('recheck' => 0));
		if ($image !== (int) $old['image_id'])
			adp_file_gc((int) $old['image_id']);
	}
	else
	{
		$smcFunc['db_transaction']('begin');
		$id = adp_insert('campaigns', $data + array('name' => $d['name'], 'package_id' => 0, 'place_id' => (int) $place['id'], 'impressions' => 0, 'clicks' => 0, 'state' => 'active',
			'reject_reason' => '', 'comp' => 1, 'comp_reason' => $reason, 'comp_by' => (int) $user_info['id'], 'order_id' => 0, 'created' => time(), 'approved_at' => time(),
			'reminded' => 0, 'source' => '', 'revision' => 1));
		$oid = adp_comp_order($id, $owner, $ownerName, $reason);
		$smcFunc['db_transaction']('commit');
		if ($owner)
			adp_on_event('campaign_live', adp_order_raw($oid), adp_campaign($id));
	}
	adp_flush_cache();
	return $id;
}

/** An order record at no cost keeps complimentary campaigns visible in reports and the audit trail. */
function adp_comp_order($id, $owner, $ownerName, $reason)
{
	global $modSettings;
	$oid = adp_insert('orders', array('member' => $owner, 'buyer_name' => $ownerName, 'email' => '', 'campaign_id' => $id, 'package_id' => 0, 'kind' => 'new', 'amount' => 0,
		'currency' => $modSettings['adp_currency'] ?? 'GBP', 'pay_method' => 'comp', 'state' => 'paid', 'ticket' => bin2hex(random_bytes(20)), 'stripe_session' => '', 'pay_started' => 0,
		'pay_ref' => '', 'capture_ref' => '', 'pay_attempt' => 0, 'refunded' => 0, 'created' => time(), 'paid_at' => time(), 'note' => $reason));
	adp_update('campaigns', $id, array('order_id' => $oid));
	return $oid;
}

/** A paused complimentary copy of a campaign, to change and start. */
function adp_admin_copy($c)
{
	global $txt, $user_info, $smcFunc;
	$reason = sprintf($txt['adp_copy_of'], (int) $c['id']);
	$name = adp_emoji($c['name']);
	$data = array();
	foreach (array('member_name', 'title', 'body', 'url', 'html', 'keywords', 'positions', 'target_groups', 'exclude_groups', 'target_boards', 'countries', 'device', 'type', 'billing') as $k)
		$data[$k] = (string) $c[$k];
	foreach (array('member', 'place_id', 'image_id', 'days_mask', 'hour_from', 'hour_to', 'freq_cap', 'weight', 'quota') as $k)
		$data[$k] = (int) $c[$k];
	$ends = (int) $c['ends'] > time() ? (int) $c['ends'] : 0;
	if ($data['billing'] === 'days' && !$ends)
		$data['billing'] = 'flat';
	$smcFunc['db_transaction']('begin');
	$id = adp_insert('campaigns', $data + array('name' => mb_substr($name, 0, 70, 'UTF-8') . ' (' . $txt['adp_copy_word'] . ')', 'package_id' => 0, 'starts' => 0, 'ends' => $ends, 'impressions' => 0, 'clicks' => 0,
		'state' => 'paused', 'reject_reason' => '', 'comp' => 1, 'comp_reason' => $reason, 'comp_by' => (int) $user_info['id'], 'order_id' => 0, 'created' => time(), 'approved_at' => time(),
		'reminded' => 0, 'source' => '', 'revision' => 1, 'staff_paused' => 1));
	adp_comp_order($id, $data['member'], $data['member_name'], $reason);
	$smcFunc['db_transaction']('commit');
	return $id;
}

function adp_admin_date($s, $end)
{
	if ($s === '')
		return 0;
	if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $s, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]))
		adp_error('invalid');
	return mktime($end ? 23 : 0, $end ? 59 : 0, $end ? 59 : 0, (int) $m[2], (int) $m[3], (int) $m[1]);
}

/* ----- orders ----- */

function adp_admin_orders()
{
	global $context;
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession();
		$o = adp_order_raw((int) adp_in($_POST, 'id'));
		if (!$o)
			adp_error('missing');
		switch (adp_in($_POST, 'do'))
		{
			case 'paid':
				adp_order_transition($o, 'paid', array('manager' => true));
				break;
			case 'cancel':
				adp_order_transition($o, 'cancelled', array('manager' => true));
				break;
			case 'sync':
				$r = adp_gateway_sync($o, isset($_POST['cancel']));
				if ($r === 'wait')
					adp_error('gateway_wait');
				break;
			case 'refund':
				adp_refund($o, adp_amount(adp_in($_POST, 'amount')), adp_in($_POST, 'note'), (int) adp_in($_POST, 'seen'));
				break;
			case 'comp':
				adp_make_comp($o, adp_in($_POST, 'reason'));
				break;
			default:
				adp_error('invalid');
		}
		adp_admin_back('orders', ';state=' . adp_in($_POST, 'state_filter'));
	}
	$state = adp_in($_GET, 'state');
	$where = in_array($state, array('pending', 'paid', 'cancelled', 'refunded'), true) ? 'o.state = {string:state}' : '1=1';
	$context['adp_state'] = $state;
	$context['adp_counts'] = array();
	foreach (adp_rows('SELECT state, COUNT(*) AS n FROM {db_prefix}adp_orders GROUP BY state') as $r)
		$context['adp_counts'][$r['state']] = (int) $r['n'];
	$context['adp_rows'] = adp_rows('SELECT o.*, c.name AS campaign_name FROM {db_prefix}adp_orders AS o LEFT JOIN {db_prefix}adp_campaigns AS c ON (c.id = o.campaign_id)
		WHERE ' . $where . ' ORDER BY o.id DESC LIMIT 300', array('state' => $state));
	$context['sub_template'] = 'adp_admin_orders';
}

/* ----- packages ----- */

function adp_admin_packages()
{
	global $context;
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession();
		$id = (int) adp_in($_POST, 'id');
		if (isset($_POST['delete']) && $id)
			adp_update('packages', $id, array('active' => 0));
		else
		{
			$place = adp_place((int) adp_in($_POST, 'place_id'));
			$billing = adp_in($_POST, 'billing');
			$types = array_values(array_intersect(adp_types(), array_map('strval', (array) ($_POST['types'] ?? array()))));
			$types = array_values(array_diff($types, array('html')));
			if ($place && $place['kind'] === 'links')
				$types = array('links');
			else
				$types = array_values(array_diff($types, array('links')));
			$name = adp_in($_POST, 'name');
			$qty = (int) adp_in($_POST, 'quantity');
			if (!$place || $name === '' || !adp_fits($name, 80, 255) || !in_array($billing, adp_billings(), true) || !$types || ($billing !== 'flat' && ($qty < 1 || $qty > 100000000)))
				adp_error('package_error');
			$data = array('name' => $name, 'description' => adp_in($_POST, 'description'), 'place_id' => (int) $place['id'], 'billing' => $billing,
				'quantity' => $billing === 'flat' ? 0 : $qty, 'price' => adp_amount(adp_in($_POST, 'price')), 'types' => implode(',', $types),
				'approval' => (int) isset($_POST['approval']), 'slots' => max(0, (int) adp_in($_POST, 'slots')), 'active' => (int) isset($_POST['active']), 'sort' => (int) adp_in($_POST, 'sort'));
			if (adp_len($data['description']) > 2000)
				adp_error('too_long');
			if ($id)
				adp_update('packages', $id, $data);
			else
				adp_insert('packages', $data + array('created' => time()));
		}
		adp_flush_cache();
		adp_admin_back('packages');
	}
	$context['adp_rows'] = adp_rows('SELECT k.*, p.name AS place_name,
			(SELECT COUNT(*) FROM {db_prefix}adp_campaigns AS c WHERE c.package_id = k.id AND c.state IN ({array_string:live})) AS live,
			(SELECT COUNT(*) FROM {db_prefix}adp_waitlist AS w WHERE w.package_id = k.id) AS waiting
		FROM {db_prefix}adp_packages AS k LEFT JOIN {db_prefix}adp_places AS p ON (p.id = k.place_id) ORDER BY k.active DESC, p.sort, k.sort',
		array('live' => array('active', 'paused', 'pending_review', 'unpaid')));
	$context['adp_edit'] = isset($_GET['edit']) ? adp_package((int) $_GET['edit']) : array();
	$context['adp_places'] = adp_rows('SELECT id, name, kind FROM {db_prefix}adp_places ORDER BY sort, name');
	$context['sub_template'] = 'adp_admin_packages';
}

/* ----- places ----- */

function adp_admin_places()
{
	global $context;
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession();
		foreach ((array) ($_POST['place'] ?? array()) as $key => $row)
		{
			if (!is_array($row))
				continue;
			$isNew = strpos((string) $key, 'new') === 0;
			$old = $isNew ? array() : adp_place((int) $key);
			if (!$isNew && !$old)
				continue;
			if (!$isNew && isset($row['delete']))
			{
				if ($old['kind'] !== 'custom' || adp_row('SELECT id FROM {db_prefix}adp_campaigns WHERE place_id = {int:id} LIMIT 1', array('id' => (int) $key)))
					adp_error('place_in_use');
				adp_query('DELETE FROM {db_prefix}adp_places WHERE id = {int:id}', array('id' => (int) $key));
				continue;
			}
			$name = adp_in($row, 'name');
			if ($isNew && $name === '')
				continue;
			$pos = preg_replace('/\s+/', '', adp_in($row, 'positions'));
			if ($name === '' || !adp_fits($name, 80, 255) || adp_len(adp_in($row, 'description')) > 500 || ($pos !== '' && !preg_match('/^(\*?[0-9]{1,3})(,\*?[0-9]{1,3})*$/D', $pos)))
				adp_error('invalid');
			$data = array('name' => $name, 'description' => adp_in($row, 'description'), 'width' => max(0, min(4000, (int) adp_in($row, 'width'))),
				'height' => max(0, min(4000, (int) adp_in($row, 'height'))), 'max_ads' => max(1, min(10, (int) adp_in($row, 'max_ads'))), 'positions' => $pos,
				'style' => adp_in($row, 'style') === 'post' ? 'post' : 'box', 'active' => (int) isset($row['active']), 'sort' => (int) adp_in($row, 'sort'));
			if ($isNew)
			{
				$slug = strtolower(adp_in($row, 'slug'));
				if (!preg_match('/^[a-z][a-z0-9_]{2,39}$/D', $slug) || adp_row('SELECT id FROM {db_prefix}adp_places WHERE slug = {string:s}', array('s' => $slug)))
					adp_error('slug_error');
				adp_insert('places', $data + array('slug' => $slug, 'kind' => 'custom'));
			}
			else
				adp_update('places', (int) $key, $data);
		}
		adp_flush_cache();
		adp_admin_back('places');
	}
	$context['adp_rows'] = adp_rows('SELECT * FROM {db_prefix}adp_places ORDER BY sort, name');
	$context['sub_template'] = 'adp_admin_places';
}

/* ----- reports ----- */

function adp_admin_reports()
{
	global $context;
	$to = adp_in($_GET, 'to');
	$from = adp_in($_GET, 'from');
	$toTs = $to !== '' ? adp_admin_date($to, true) : time();
	$fromTs = $from !== '' ? adp_admin_date($from, false) : $toTs - 30 * 86400;
	if ($fromTs > $toTs)
		list($fromTs, $toTs) = array($toTs, $fromTs);
	$p = array('from' => (int) date('Ymd', $fromTs), 'to' => (int) date('Ymd', $toTs), 'fts' => $fromTs, 'tts' => $toTs, 'paid' => array('paid', 'refunded'));
	$export = adp_in($_GET, 'export');
	if ($export === 'stats' || $export === 'orders')
		adp_admin_csv($export, $p);
	$context['adp_by_campaign'] = adp_rows('SELECT s.campaign_id, c.name, c.member_name, c.comp, pl.name AS place_name, SUM(s.impressions) AS impressions, SUM(s.clicks) AS clicks
		FROM {db_prefix}adp_stats AS s LEFT JOIN {db_prefix}adp_campaigns AS c ON (c.id = s.campaign_id) LEFT JOIN {db_prefix}adp_places AS pl ON (pl.id = c.place_id)
		WHERE s.day BETWEEN {int:from} AND {int:to} GROUP BY s.campaign_id, c.name, c.member_name, c.comp, pl.name ORDER BY impressions DESC LIMIT 100', $p);
	$context['adp_by_day'] = adp_day_series(adp_rows('SELECT day, SUM(impressions) AS impressions, SUM(clicks) AS clicks FROM {db_prefix}adp_stats WHERE day BETWEEN {int:from} AND {int:to} GROUP BY day', $p),
		$fromTs, min($toTs, max($fromTs, $toTs)));
	$money = adp_row('SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS gross, COALESCE(SUM(refunded), 0) AS refunded FROM {db_prefix}adp_orders
		WHERE state IN ({array_string:paid}) AND pay_method != {string:comp} AND paid_at BETWEEN {int:fts} AND {int:tts}', $p + array('comp' => 'comp'));
	$comp = adp_rows('SELECT o.id, o.note, o.buyer_name, o.paid_at, c.name FROM {db_prefix}adp_orders AS o LEFT JOIN {db_prefix}adp_campaigns AS c ON (c.id = o.campaign_id)
		WHERE o.pay_method = {string:comp} AND o.paid_at BETWEEN {int:fts} AND {int:tts} ORDER BY o.id DESC LIMIT 100', $p + array('comp' => 'comp'));
	$context['adp_money'] = $money;
	$context['adp_comp'] = $comp;
	$context['adp_share_rows'] = adp_rows('SELECT s.member, s.impressions, m.real_name FROM {db_prefix}adp_share AS s LEFT JOIN {db_prefix}members AS m ON (m.id_member = s.member) WHERE s.approved = 1 ORDER BY s.impressions DESC LIMIT 50');
	$context['adp_from'] = date('Y-m-d', $fromTs);
	$context['adp_to'] = date('Y-m-d', $toTs);
	$context['sub_template'] = 'adp_admin_reports';
}

function adp_csv_cell($v)
{
	$v = (string) $v;
	return $v !== '' && strpos("=+-@\t\r", $v[0]) !== false ? "'" . $v : $v;
}

function adp_admin_csv($kind, $p)
{
	while (ob_get_level())
		ob_end_clean();
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="adpro-' . $kind . '-' . $p['from'] . '-' . $p['to'] . '.csv"');
	header('Cache-Control: private, no-store');
	$out = fopen('php://output', 'w');
	if ($kind === 'stats')
	{
		adp_csv_line($out, array('day', 'campaign_id', 'campaign', 'advertiser', 'place', 'complimentary', 'impressions', 'clicks', 'ctr_percent'));
		foreach (adp_rows('SELECT s.day, s.campaign_id, s.impressions, s.clicks, c.name, c.member_name, c.comp, pl.slug FROM {db_prefix}adp_stats AS s
			LEFT JOIN {db_prefix}adp_campaigns AS c ON (c.id = s.campaign_id) LEFT JOIN {db_prefix}adp_places AS pl ON (pl.id = c.place_id)
			WHERE s.day BETWEEN {int:from} AND {int:to} ORDER BY s.day, s.campaign_id LIMIT 200000', $p) as $r)
			adp_csv_line($out, array_map('adp_csv_cell', array($r['day'], $r['campaign_id'], $r['name'], $r['member_name'], $r['slug'], $r['comp'] ? 'yes' : 'no', $r['impressions'], $r['clicks'],
				(int) $r['impressions'] ? number_format(100 * $r['clicks'] / $r['impressions'], 2, '.', '') : '0.00')));
	}
	else
	{
		adp_csv_line($out, array('order', 'paid_at', 'state', 'advertiser', 'campaign_id', 'kind', 'method', 'currency', 'amount', 'refunded', 'note'));
		foreach (adp_rows('SELECT * FROM {db_prefix}adp_orders WHERE state IN ({array_string:paid}) AND paid_at BETWEEN {int:fts} AND {int:tts} ORDER BY paid_at LIMIT 100000', $p) as $o)
			adp_csv_line($out, array_map('adp_csv_cell', array($o['id'], date('Y-m-d H:i', (int) $o['paid_at']), $o['state'], $o['buyer_name'], $o['campaign_id'], $o['kind'], $o['pay_method'],
				$o['currency'], adp_decimal((int) $o['amount']), adp_decimal((int) $o['refunded']), $o['note'])));
	}
	fclose($out);
	exit;
}

/* ----- coupons ----- */

function adp_admin_coupons()
{
	global $context, $smcFunc;
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession();
		$id = (int) adp_in($_POST, 'id');
		if (isset($_POST['toggle']) && $id)
		{
			adp_query('UPDATE {db_prefix}adp_coupons SET active = 1 - active WHERE id = {int:id}', array('id' => $id));
			adp_admin_back('coupons');
		}
		$code = adp_coupon_code(adp_in($_POST, 'code'));
		$kind = adp_in($_POST, 'kind') === 'fixed' ? 'fixed' : 'percent';
		$value = $kind === 'percent' ? (int) adp_in($_POST, 'value') : adp_amount(adp_in($_POST, 'value'));
		$expires = adp_admin_date(adp_in($_POST, 'expires'), true);
		$note = adp_in($_POST, 'note');
		if (!preg_match('/^[A-Z0-9_-]{3,40}$/D', $code) || $value < 1 || ($kind === 'percent' && $value > 100) || !adp_fits($note, 255, 255))
			adp_error('coupon_admin_error');
		$dupe = adp_row('SELECT id FROM {db_prefix}adp_coupons WHERE code = {string:c} AND id != {int:id}', array('c' => $code, 'id' => $id));
		if ($dupe)
			adp_error('coupon_dupe');
		$data = array('code' => $code, 'kind' => $kind, 'value' => $value, 'packages' => implode(',', adp_ints($_POST['packages'] ?? array())),
			'max_uses' => max(0, (int) adp_in($_POST, 'max_uses')), 'expires' => $expires, 'active' => (int) isset($_POST['active']), 'note' => $note);
		if ($id)
			adp_update('coupons', $id, $data);
		else
			adp_insert('coupons', $data + array('uses' => 0, 'created' => time()));
		adp_admin_back('coupons');
	}
	$context['adp_rows'] = adp_rows('SELECT cp.*, (SELECT COUNT(*) FROM {db_prefix}adp_orders AS o WHERE o.coupon_id = cp.id AND o.state IN ({array_string:paid})) AS paid_uses,
			(SELECT COALESCE(SUM(o.discount), 0) FROM {db_prefix}adp_orders AS o WHERE o.coupon_id = cp.id AND o.state IN ({array_string:paid})) AS given
		FROM {db_prefix}adp_coupons AS cp ORDER BY cp.active DESC, cp.id DESC', array('paid' => array('paid', 'refunded')));
	$context['adp_edit'] = isset($_GET['edit']) ? adp_row('SELECT * FROM {db_prefix}adp_coupons WHERE id = {int:id}', array('id' => (int) $_GET['edit'])) : array();
	$context['adp_packages'] = adp_rows('SELECT id, name FROM {db_prefix}adp_packages WHERE active = 1 ORDER BY sort, name');
	$context['sub_template'] = 'adp_admin_coupons';
}

/* ----- revenue share ----- */

function adp_admin_share()
{
	global $context;
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession();
		// By the code's own number: saving a new version gives it another one, so code nobody has looked at can't be approved.
		$id = (int) adp_in($_POST, 'id');
		if (!adp_row('SELECT id FROM {db_prefix}adp_share WHERE id = {int:id}', array('id' => $id)))
			adp_error('approve_seen');
		if (adp_in($_POST, 'do') === 'approve')
			adp_query('UPDATE {db_prefix}adp_share SET approved = 1 WHERE id = {int:id}', array('id' => $id));
		else
			adp_query('DELETE FROM {db_prefix}adp_share WHERE id = {int:id}', array('id' => $id));
		adp_flush_cache();
		adp_admin_back('share');
	}
	$context['adp_rows'] = adp_rows('SELECT s.*, m.real_name FROM {db_prefix}adp_share AS s LEFT JOIN {db_prefix}members AS m ON (m.id_member = s.member) ORDER BY s.approved, s.stamp DESC');
	$context['sub_template'] = 'adp_admin_share';
}

/* ----- settings ----- */

function adp_admin_settings()
{
	global $context, $txt, $scripturl, $sourcedir, $boardurl;
	require_once $sourcedir . '/ManageServer.php';
	// The words of SMF's own board picker.
	loadLanguage('ManageSettings');
	$c = array('GBP', 'EUR', 'USD', 'CAD', 'AUD', 'NZD', 'CHF', 'SEK', 'NOK', 'DKK', 'PLN');
	$vars = array(
		array('title', 'adp_settings_general'),
		array('check', 'adp_enabled'),
		array('check', 'adp_menu'),
		array('check', 'adp_label'),
		array('check', 'adp_hide_admins'),
		array('boards', 'adp_skip_boards'),
		array('check', 'adp_filler', 'subtext' => $txt['adp_filler_sub']),
		array('large_text', 'adp_intro', 'subtext' => $txt['adp_intro_sub']),
		array('title', 'adp_settings_money'),
		array('select', 'adp_currency', array_combine($c, $c)),
		array('int', 'adp_expire_days', 'min' => 0, 'max' => 365),
		array('int', 'adp_remind_days', 'min' => 1, 'max' => 60),
		array('large_text', 'adp_instructions'),
		array('title', 'adp_settings_ads'),
		array('int', 'adp_link_max', 'min' => 0, 'max' => 20),
		array('int', 'adp_max_image_kb', 'min' => 10, 'max' => 10240, 'postinput' => 'KB'),
		array('text', 'adp_storage', 'size' => 60, 'subtext' => $txt['adp_storage_sub']),
		array('check', 'adp_share_enable'),
		array('int', 'adp_share_percent', 'min' => 1, 'max' => 100, 'postinput' => '%'),
		array('check', 'adp_viewable', 'subtext' => $txt['adp_viewable_sub']),
		array('check', 'adp_utm', 'subtext' => $txt['adp_utm_sub']),
		array('text', 'adp_utm_source', 'size' => 30, 'subtext' => $txt['adp_utm_source_sub']),
		array('check', 'adp_waitlist', 'subtext' => $txt['adp_waitlist_sub']),
		array('title', 'adp_settings_invoice'),
		array('text', 'adp_invoice_prefix', 'size' => 10),
		array('text', 'adp_invoice_name', 'size' => 50),
		array('large_text', 'adp_invoice_address', 'rows' => 4),
		array('text', 'adp_invoice_tax_id', 'size' => 30),
		array('text', 'adp_invoice_tax_rate', 'size' => 6, 'postinput' => '%', 'subtext' => $txt['adp_invoice_tax_rate_sub']),
		array('large_text', 'adp_invoice_footer', 'rows' => 2),
		array('title', 'adp_settings_notify'),
		array('check', 'adp_email_advertiser'),
		array('check', 'adp_alert_staff'),
		array('check', 'adp_weekly_report', 'subtext' => $txt['adp_weekly_report_sub']),
	);
	$context['post_url'] = $scripturl . '?action=admin;area=adpro;sa=settings;save';
	$context['settings_title'] = $txt['adp_admin_settings'];
	$context['settings_insert_above'] = '<div class="information"><strong>' . $txt['adp_gateways'] . '</strong><br>Stripe: ' . (adp_stripe_enabled() ? $txt['adp_on'] : $txt['adp_off'])
		. ' &middot; <code>' . adp_h($boardurl . '/adpro-webhook.php') . '</code><br>PayPal: ' . (adp_paypal_enabled() ? $txt['adp_on'] : $txt['adp_off'])
		. ' &middot; <code>' . adp_h($boardurl . '/adpro-webhook.php?gateway=paypal') . '</code><br><span class="smalltext">' . $txt['adp_gateways_help'] . '</span></div>';
	if (isset($_GET['save']))
	{
		checkSession();
		$dir = rtrim(adp_in($_POST, 'adp_storage'), '/\\');
		if ($dir !== '' && (!is_dir($dir) || !is_writable($dir)))
			adp_error('storage_error');
		$rate = str_replace(',', '.', adp_in($_POST, 'adp_invoice_tax_rate'));
		if ($rate !== '' && (!is_numeric($rate) || (float) $rate < 0 || (float) $rate > 100))
			adp_error('tax_rate_error');
		$_POST['adp_invoice_tax_rate'] = $rate;
		if (!preg_match('/^[A-Za-z0-9\/_-]{0,12}$/D', adp_in($_POST, 'adp_invoice_prefix')))
			adp_error('prefix_error');
		saveDBSettings($vars);
		adp_flush_cache();
		adp_admin_back('settings');
	}
	prepareDBSettingContext($vars);
	$context['sub_template'] = 'show_settings';
}

/* =========================================================================
 * Importers
 * ====================================================================== */

/** The start of a text, never cutting a character or an emoji in half. */
function adp_cut($s, $n)
{
	return mb_substr(adp_emoji($s), 0, $n, 'UTF-8');
}
/** Real table names that exist with this suffix after the forum prefix. */
function adp_find_tables($like)
{
	global $smcFunc, $db_prefix, $db_name;
	db_extend('packages');
	db_extend('extra');
	$prefix = preg_replace('~^.*\.~', '', str_replace('`', '', $db_prefix));
	$found = array();
	foreach ((array) $smcFunc['db_list_tables'](false, $prefix . $like) as $t)
		$found[] = $t;
	return array($prefix, $found);
}

function adp_admin_import()
{
	global $context, $modSettings;
	list($prefix, $am) = adp_find_tables('ads');
	$context['adp_am_found'] = in_array($prefix . 'ads', $am, true);
	list(, $as) = adp_find_tables('%adseller%');
	$context['adp_as_tables'] = $as;
	$context['adp_places'] = adp_rows('SELECT id, slug, name FROM {db_prefix}adp_places WHERE kind != {string:links} ORDER BY sort', array('links' => 'links'));

	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession();
		$what = adp_in($_POST, 'what');
		if ($what === 'admgmt' && $context['adp_am_found'])
			$context['adp_result'] = adp_import_admgmt(isset($_POST['apply_settings']), isset($_POST['apply_groups']));
		elseif ($what === 'adseller' && in_array(adp_in($_POST, 'table'), $as, true))
			$context['adp_result'] = adp_import_adseller(adp_in($_POST, 'table'), (int) adp_in($_POST, 'place_id'), false);
		adp_flush_cache();
	}
	$context['adp_am_preview'] = $context['adp_am_found'] ? adp_admgmt_plan() : array();
	$context['adp_as_preview'] = array();
	$table = adp_in($_GET, 'table');
	if ($table !== '' && in_array($table, $as, true))
		$context['adp_as_preview'] = adp_import_adseller($table, 0, true);
	$context['sub_template'] = 'adp_admin_import';
}

/* ----- SMFHacks "Ad Management" (free) ----- */

/** Each Ad Management flag and the AdPro place it becomes. */
function adp_admgmt_map()
{
	return array('show_topofpage' => 'top_of_page', 'show_index' => 'above_content', 'show_bottom' => 'below_content', 'show_towerleft' => 'tower_left',
		'show_towerright' => 'tower_right', 'show_welcome' => 'welcome', 'show_board' => 'board_index_top', 'show_threadindex' => 'message_index_top',
		'show_underchildren' => 'message_index_top', 'show_thread' => 'topic_top', 'show_lastpost' => 'after_last_post');
}

/** What would be imported: one campaign per ad per place. Reads only; changes nothing. */
function adp_admgmt_plan()
{
	global $smcFunc;
	db_extend('packages');
	$cols = array_map('strtolower', (array) $smcFunc['db_list_columns']('{db_prefix}ads', false));
	$plan = array();
	foreach (adp_rows('SELECT * FROM {db_prefix}ads ORDER BY ADS_ID') as $row)
	{
		$r = array_change_key_case($row, CASE_LOWER);
		$slugs = array();
		foreach (adp_admgmt_map() as $flag => $slug)
			if (in_array($flag, $cols, true) && (int) $r[$flag] === 1 && !in_array($slug, $slugs, true))
				$slugs[$slug] = '';
		if (trim((string) ($r['posts'] ?? '')) !== '')
			$slugs['after_post'] = adp_admgmt_positions($r['posts']);
		if (trim((string) ($r['category'] ?? '')) !== '')
			$slugs['between_categories'] = adp_admgmt_positions($r['category']);
		$plan[] = array('id' => (int) $r['ads_id'], 'name' => stripslashes((string) $r['name']), 'content' => stripslashes((string) $r['content']), 'php' => (int) ($r['type'] ?? 0) === 1,
			'boards' => implode(',', adp_ints((string) ($r['boards'] ?? ''))), 'hits' => (int) ($r['hits'] ?? 0), 'places' => $slugs);
	}
	return $plan;
}
function adp_admgmt_positions($csv)
{
	$out = array();
	foreach (explode(',', (string) $csv) as $p)
		if ((int) trim($p) > 0)
			$out[] = (int) trim($p);
	return implode(',', array_slice(array_unique($out), 0, 20));
}

function adp_import_admgmt($applySettings, $applyGroups)
{
	global $smcFunc, $modSettings, $user_info;
	$places = array();
	foreach (adp_rows('SELECT id, slug FROM {db_prefix}adp_places') as $p)
		$places[$p['slug']] = (int) $p['id'];
	$made = 0;
	$skipped = 0;
	$php = 0;
	foreach (adp_admgmt_plan() as $ad)
	{
		$first = true;
		foreach ($ad['places'] as $slug => $positions)
		{
			$source = 'admgmt:' . $ad['id'] . ':' . $slug;
			if (!isset($places[$slug]) || adp_row('SELECT id FROM {db_prefix}adp_campaigns WHERE source = {string:s}', array('s' => $source)))
			{
				$skipped++;
				continue;
			}
			adp_insert('campaigns', array('member' => 0, 'member_name' => '', 'name' => adp_cut($ad['name'] !== '' ? $ad['name'] : 'Ad #' . $ad['id'], 80), 'package_id' => 0,
				'place_id' => $places[$slug], 'type' => 'html', 'title' => '', 'body' => '', 'url' => '', 'image_id' => 0, 'html' => $ad['content'], 'keywords' => '',
				'positions' => $positions, 'target_groups' => '', 'exclude_groups' => '', 'target_boards' => $ad['boards'], 'countries' => '', 'device' => 'all',
				'days_mask' => 0, 'hour_from' => -1, 'hour_to' => -1, 'freq_cap' => 0, 'weight' => 10, 'starts' => 0, 'ends' => 0, 'billing' => 'flat', 'quota' => 0,
				'impressions' => $first ? $ad['hits'] : 0, 'clicks' => 0,
				// PHP ads ran through eval(). AdPro never runs PHP, so they wait for an admin to rewrite them as HTML.
				'state' => $ad['php'] ? 'paused' : 'active', 'reject_reason' => $ad['php'] ? 'PHP ad from Ad Management: rewrite as HTML, then resume.' : '',
				'comp' => 1, 'comp_reason' => 'Imported from Ad Management', 'comp_by' => (int) $user_info['id'], 'order_id' => 0, 'created' => time(), 'approved_at' => time(),
				'reminded' => 0, 'source' => $source, 'revision' => 1));
			$made++;
			$php += (int) $ad['php'];
			$first = false;
		}
	}
	$notes = array();
	if ($applySettings)
	{
		if (!empty($modSettings['ads_displayAdsAdmin']))
			updateSettings(array('adp_hide_admins' => 1));
		$notes[] = !empty($modSettings['ads_quickDisable']) ? 'ads_disabled' : '';
	}
	if ($applyGroups)
	{
		// Ad Management showed ads only to groups with ad_manageperm. Members' groups without it get "Never show ads".
		$see = array();
		foreach (adp_rows('SELECT id_group FROM {db_prefix}permissions WHERE permission = {string:p} AND add_deny = 1', array('p' => 'ad_manageperm')) as $r)
			$see[] = (int) $r['id_group'];
		if ($see)
		{
			$rows = array();
			foreach (array_merge(array(0), array_map('intval', array_column(adp_rows('SELECT id_group FROM {db_prefix}membergroups WHERE id_group NOT IN ({array_int:x}) AND min_posts = {int:no}',
				array('x' => array(1), 'no' => -1)), 'id_group'))) as $g)
				if (!in_array($g, $see, true))
					$rows[] = array($g, 'adpro_hide', 1);
			if ($rows)
				$smcFunc['db_insert']('ignore', '{db_prefix}permissions', array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'), $rows, array('id_group', 'permission'));
			if (!in_array(-1, $see, true))
				$notes[] = 'guests_hidden';
		}
	}
	return array('made' => $made, 'skipped' => $skipped, 'php' => $php, 'notes' => array_values(array_filter($notes)));
}

/* ----- SMFHacks "Ad Seller Pro" (best effort: its tables are not published) ----- */

/** Guesses which columns hold what, by name. */
function adp_adseller_guess($cols)
{
	$want = array(
		'id' => array('id_ad', 'ad_id', 'id', 'adid'),
		'member' => array('id_member', 'member_id', 'id_member_owner', 'userid', 'user_id'),
		'title' => array('title', 'name', 'adtitle', 'ad_title', 'headline'),
		'body' => array('description', 'body', 'adtext', 'ad_text', 'text', 'message'),
		'url' => array('url', 'link', 'adurl', 'ad_url', 'website', 'clickurl', 'click_url'),
		'image' => array('image', 'imageurl', 'image_url', 'banner', 'bannerurl', 'banner_url', 'adimage', 'filename'),
		'html' => array('html', 'code', 'adcode', 'ad_code', 'content', 'htmlcode'),
		'impressions' => array('impressions', 'views', 'totalviews', 'shown', 'hits'),
		'clicks' => array('clicks', 'totalclicks', 'total_clicks'),
		'ends' => array('expiredate', 'expire_date', 'enddate', 'end_date', 'date_end', 'expires', 'expiration'),
		'active' => array('approved', 'active', 'status', 'enabled'),
	);
	$lower = array();
	foreach ($cols as $c)
		$lower[strtolower($c)] = $c;
	$map = array();
	foreach ($want as $field => $names)
		foreach ($names as $n)
			if (isset($lower[$n]))
			{
				$map[$field] = $lower[$n];
				break;
			}
	return $map;
}

/** Preview ($dry) or import one Ad Seller table into a chosen place. */
function adp_import_adseller($table, $placeId, $dry)
{
	global $smcFunc, $user_info;
	db_extend('packages');
	$short = preg_replace('~^.*?(adseller.*)$~i', '$1', $table);
	if (!preg_match('/^[A-Za-z0-9_]{1,64}$/D', $short))
		adp_error('invalid');
	$cols = array_values(array_filter((array) $smcFunc['db_list_columns']('{db_prefix}' . $short, false), function ($c) { return (bool) preg_match('/^[A-Za-z0-9_]{1,64}$/D', $c); }));
	$map = adp_adseller_guess($cols);
	$out = array('table' => $table, 'columns' => $cols, 'map' => $map, 'rows' => array(), 'made' => 0, 'skipped' => 0, 'usable' => isset($map['id']) && (isset($map['url']) || isset($map['html'])));
	if (!$out['usable'])
		return $out;
	$place = $dry ? array() : adp_place($placeId);
	if (!$dry && !$place)
		adp_error('missing');
	$rows = adp_rows('SELECT * FROM {db_prefix}' . $short . ' ORDER BY ' . $map['id'] . ' LIMIT ' . ($dry ? 5 : 5000));
	foreach ($rows as $r)
	{
		$v = function ($f) use ($r, $map) { return isset($map[$f]) ? (string) $r[$map[$f]] : ''; };
		$url = trim($v('url'));
		$html = trim($v('html'));
		$img = trim($v('image'));
		$title = trim(strip_tags($v('title')));
		$endRaw = $v('ends');
		$ends = ctype_digit($endRaw) ? (int) $endRaw : ($endRaw !== '' && strtotime($endRaw) ? strtotime($endRaw) : 0);
		if ($ends > 0 && $ends < 100000)
			$ends = 0;
		if ($html === '' && $img !== '' && adp_valid_url($url))
			$html = '<a href="' . adp_h($url) . '" rel="sponsored noopener" target="_blank"><img src="' . adp_h($img) . '" alt="' . adp_h($title) . '"></a>';
		$type = $html !== '' ? 'html' : 'text';
		if ($type === 'text' && !adp_valid_url($url))
		{
			$out['skipped']++;
			continue;
		}
		$active = $v('active');
		$state = ($ends && $ends < time()) ? 'expired' : (($active === '' || (int) $active > 0 || in_array(strtolower($active), array('active', 'approved', 'yes'), true)) ? 'active' : 'paused');
		$c = array('member' => (int) $v('member'), 'name' => adp_cut($title !== '' ? $title : 'Ad Seller #' . $v('id'), 80), 'type' => $type, 'title' => adp_cut($title, 80),
			'body' => adp_cut(trim(strip_tags($v('body'))), 255), 'url' => adp_valid_url($url) ? $url : '', 'html' => $type === 'html' ? $html : '',
			'impressions' => (int) $v('impressions'), 'clicks' => (int) $v('clicks'), 'ends' => $ends, 'state' => $state, 'source' => 'adseller:' . $short . ':' . $v('id'));
		if ($dry)
		{
			$out['rows'][] = $c;
			continue;
		}
		if (adp_row('SELECT id FROM {db_prefix}adp_campaigns WHERE source = {string:s}', array('s' => substr($c['source'], 0, 60))))
		{
			$out['skipped']++;
			continue;
		}
		$name = $c['member'] ? adp_row('SELECT real_name FROM {db_prefix}members WHERE id_member = {int:m}', array('m' => $c['member'])) : array();
		adp_insert('campaigns', array('member' => $c['member'], 'member_name' => (string) ($name['real_name'] ?? ''), 'name' => $c['name'], 'package_id' => 0, 'place_id' => (int) $place['id'],
			'type' => $c['type'], 'title' => $c['title'], 'body' => $c['body'], 'url' => $c['url'], 'image_id' => 0, 'html' => $c['html'], 'keywords' => '', 'positions' => '',
			'target_groups' => '', 'exclude_groups' => '', 'target_boards' => '', 'countries' => '', 'device' => 'all', 'days_mask' => 0, 'hour_from' => -1, 'hour_to' => -1,
			'freq_cap' => 0, 'weight' => 10, 'starts' => 0, 'ends' => $c['ends'], 'billing' => $c['ends'] ? 'days' : 'flat', 'quota' => 0, 'impressions' => $c['impressions'],
			'clicks' => $c['clicks'], 'state' => $c['state'], 'reject_reason' => '', 'comp' => 0, 'comp_reason' => '', 'comp_by' => 0, 'order_id' => 0, 'created' => time(),
			'approved_at' => time(), 'reminded' => 0, 'source' => substr($c['source'], 0, 60), 'revision' => 1));
		$out['made']++;
	}
	return $out;
}
