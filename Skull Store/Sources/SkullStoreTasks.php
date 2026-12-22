<?php
/**
 * Skull Store 1.2.0 - notifications, ecosystem events and the hourly scheduled task.
 *
 * @package Skull Store
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

/* =========================================================================
 * Order events: alerts, emails, hooks for other mods
 * ====================================================================== */

/**
 * Called after an order is created or changes state. $event: created, paid, fulfilled, cancelled, refunded.
 * Never throws: a failed notification must not undo a payment.
 */
function skst_on_event($event, $o, $extra = array())
{
	global $modSettings, $txt;
	loadLanguage('SkullStore');
	$id = (int) $o['id'];
	$buyer = (int) $o['buyer'];
	$label = $txt['skst_order'] . ' #' . $id;

	// A download is there as soon as it's paid for. "Paid" says so; "on its way" as well would only confuse.
	$quiet = $event === 'fulfilled' && $o['delivery'] === 'digital' && ($extra['old'] ?? '') === 'pending';
	if ($event !== 'created' && !$quiet)
		skst_alert(array($buyer), 'order_' . $event, $id, $label);
	if (!empty($modSettings['skst_alert_staff']) && in_array($event, array('created', 'paid'), true))
		skst_alert(skst_staff_ids($buyer), $event === 'created' ? 'staff_new' : 'staff_paid', $id, $label);

	if (!empty($modSettings['skst_email_buyer']) && !$quiet)
		skst_email_order($o, $event, array($o['email']));
	if (!empty($modSettings['skst_email_staff']) && $event === 'paid')
	{
		$emails = array();
		foreach (skst_rows('SELECT email_address FROM {db_prefix}members WHERE id_member IN ({array_int:ids})', array('ids' => skst_staff_ids(0) ?: array(0))) as $m)
			$emails[] = $m['email_address'];
		skst_email_order($o, 'staff_paid', $emails);
	}

	// integrate_skull_store_order_created keeps its 1.0.0 arguments ($id, $state) and gains the order row third,
	// so it is called once. The other events get ($order, $extra); integrate_skull_store_order_state is the 1.0.0 hook.
	if ($event === 'created')
		call_integration_hook('integrate_skull_store_order_created', array($id, $o['state'], $o));
	else
	{
		call_integration_hook('integrate_skull_store_order_state', array($id, $extra['old'] ?? '', $o['state']));
		call_integration_hook('integrate_skull_store_order_' . $event, array($o, $extra));
	}

	// Automation Rules: rules can react to store events.
	if (function_exists('BSAR_emit') && in_array($event, array('paid', 'fulfilled', 'refunded'), true))
		BSAR_emit('skst_order_' . $event, 'skst:' . $event . ':' . $id . ($event === 'refunded' ? ':' . (int) $o['refunded'] : ''), array('member' => $buyer, 'value' => (int) $o['total']));

	// REST API webhooks.
	if (function_exists('BSAPI_event'))
		BSAPI_event('store.order_' . $event, array('order' => array('id' => $id, 'state' => $o['state'], 'total' => (int) $o['total'], 'refunded' => (int) $o['refunded'],
			'currency' => $o['currency'], 'items' => count(skst_lines($id))), 'member' => array('id' => $buyer, 'name' => $o['buyer_name'])));
}

/** Members who manage the store, except $except. */
function skst_staff_ids($except)
{
	global $sourcedir;
	require_once $sourcedir . '/Subs-Members.php';
	$ids = array_map('intval', (array) membersAllowedTo('skst_manage'));
	return array_values(array_diff($ids, array((int) $except)));
}

/** Adds SMF alerts. Content type 'skst'; text comes from $txt['alert_skst_' . $action]. */
function skst_alert($members, $action, $contentId, $label)
{
	global $smcFunc;
	$members = array_values(array_unique(array_filter(array_map('intval', $members))));
	if (!$members)
		return;
	$rows = array();
	foreach ($members as $m)
		$rows[] = array(time(), $m, 0, '', 'skst', (int) $contentId, $action, 0, json_encode(array('label' => $label)));
	$smcFunc['db_insert']('insert', '{db_prefix}user_alerts',
		array('alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string', 'content_type' => 'string',
			'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string'), $rows, array('id_alert'));
	updateMemberData($members, array('alerts' => '+'));
}

function skst_email_order($o, $event, $to)
{
	global $txt, $scripturl, $mbname, $sourcedir;
	$key = 'skst_mail_' . $event;
	if (!isset($txt[$key . '_subject']))
		return;
	require_once $sourcedir . '/Subs-Post.php';
	$lines = array();
	foreach (skst_lines((int) $o['id']) as $l)
		$lines[] = (int) $l['qty'] . ' x ' . skst_plain($l['title']) . ($l['variant_label'] !== '' ? ' (' . skst_plain($l['variant_label']) . ')' : '') . ' - ' . skst_money_plain((int) $l['price'] * (int) $l['qty'], $o['currency']);
	$replace = array(
		'{forum}' => un_htmlspecialchars($mbname),
		'{order}' => '#' . (int) $o['id'],
		'{name}' => skst_plain($o['buyer_name']),
		'{items}' => implode("\n", $lines),
		'{total}' => skst_money_plain((int) $o['total'], $o['currency']),
		'{refunded}' => skst_money_plain((int) $o['refunded'], $o['currency']),
		'{tracking}' => $o['tracking'],
		'{tracking_line}' => $o['tracking'] !== '' ? sprintf($txt['skst_mail_tracking_line'], $o['tracking']) . "\n" : '',
		'{url}' => $scripturl . '?action=skullstore;sa=order;id=' . (int) $o['id'],
	);
	$subject = strtr($txt[$key . '_subject'], $replace);
	$body = strtr($txt[$key . '_body'], $replace);
	foreach ($to as $email)
		if (filter_var($email, FILTER_VALIDATE_EMAIL))
			sendmail($email, $subject, $body, null, 'skst' . (int) $o['id'], false, 2);
}

function skst_money_plain($n, $currency)
{
	return $currency . ' ' . number_format($n / 100, 2);
}

/* =========================================================================
 * Hourly scheduled task
 * ====================================================================== */

function skst_task_hourly()
{
	global $modSettings;
	require_once __DIR__ . '/SkullStoreCore.php';
	require_once __DIR__ . '/SkullStorePayments.php';
	loadLanguage('SkullStore');
	$now = time();

	// 1. Unpaid orders past the time limit: check the gateway, then cancel and release stock.
	$days = (int) ($modSettings['skst_expire_days'] ?? 3);
	if ($days > 0)
		foreach (skst_rows('SELECT * FROM {db_prefix}skst_orders WHERE state = {string:p} AND stamp < {int:cut} ORDER BY checked, id LIMIT 25', array('p' => 'pending', 'cut' => $now - $days * 86400)) as $o)
		{
			// Ones the gateway can't answer for go to the back of the line, or they would hold up all the others.
			skst_query('UPDATE {db_prefix}skst_orders SET checked = {int:now} WHERE id = {int:id}', array('now' => $now, 'id' => (int) $o['id']));
			skst_gateway_sync($o, true);
		}

	// 2. Membergroups that have run out.
	foreach (skst_rows('SELECT g.*, mg.group_name FROM {db_prefix}skst_grants AS g LEFT JOIN {db_prefix}membergroups AS mg ON (mg.id_group = g.group_id)
		WHERE g.active = 1 AND g.expires > 0 AND g.expires <= {int:now} ORDER BY g.id LIMIT 100', array('now' => $now)) as $g)
	{
		skst_revoke_grant($g);
		skst_alert(array((int) $g['member']), 'group_expired', (int) $g['order_id'], un_htmlspecialchars((string) $g['group_name']));
	}

	// 3. Wishlist: price drops and restocks.
	for ($last = 0, $round = 0; $round < 50; $round++)
	{
		$saved = skst_rows('SELECT s.id, s.buyer, s.notified_price, s.notify_stock, p.id AS product_id, p.title, p.price, p.stock
			FROM {db_prefix}skst_saved AS s INNER JOIN {db_prefix}skst_products AS p ON (p.id = s.product_id) WHERE p.active = 1 AND s.id > {int:last} ORDER BY s.id LIMIT 1000', array('last' => $last));
		if (!$saved)
			break;
		$last = (int) $saved[count($saved) - 1]['id'];
		$products = array();
		foreach ($saved as $s)
			$products[(int) $s['product_id']] = array('id' => $s['product_id'], 'price' => $s['price'], 'stock' => $s['stock']);
		$products = array_values($products);
		skst_attach_variant_stock($products);
		$stockOf = $priceOf = array();
		foreach ($products as $p)
		{
			$stockOf[(int) $p['id']] = (int) $p['stock'];
			$priceOf[(int) $p['id']] = (int) $p['min_price'];
		}
		foreach ($saved as $s)
		{
			$stock = $stockOf[(int) $s['product_id']];
			$s['price'] = $priceOf[(int) $s['product_id']];
			if ((int) $s['price'] < (int) $s['notified_price'])
				skst_alert(array((int) $s['buyer']), 'price_drop', (int) $s['product_id'], $s['title']);
			if ((int) $s['notify_stock'] && $stock !== 0)
				skst_alert(array((int) $s['buyer']), 'restock', (int) $s['product_id'], $s['title']);
			$notify = (int) ($stock === 0);
			if ((int) $s['price'] !== (int) $s['notified_price'] || (int) $s['notify_stock'] !== $notify)
				skst_query('UPDATE {db_prefix}skst_saved SET notified_price = {int:p}, notify_stock = {int:n} WHERE id = {int:id}', array('p' => (int) $s['price'], 'n' => $notify, 'id' => (int) $s['id']));
		}
	}

	// 4. Low stock: one alert to staff for each product, until it is restocked.
	$low = skst_low_products();
	$flagged = array();
	foreach (skst_rows('SELECT id FROM {db_prefix}skst_products WHERE low_alerted = 1') as $p)
		$flagged[] = (int) $p['id'];
	$new = array_values(array_diff(array_keys($low), $flagged));
	if ($new)
	{
		$staff = !empty($modSettings['skst_alert_staff']) ? skst_staff_ids(0) : array();
		foreach (skst_rows('SELECT id, title FROM {db_prefix}skst_products WHERE id IN ({array_int:ids})', array('ids' => $new)) as $p)
			skst_alert($staff, 'low_stock', (int) $p['id'], $p['title'] . ($low[(int) $p['id']] !== array('') ? ' (' . implode(', ', $low[(int) $p['id']]) . ')' : ''));
		skst_query('UPDATE {db_prefix}skst_products SET low_alerted = 1 WHERE id IN ({array_int:ids})', array('ids' => $new));
	}
	$fine = array_values(array_diff($flagged, array_keys($low)));
	if ($fine)
		skst_query('UPDATE {db_prefix}skst_products SET low_alerted = 0 WHERE id IN ({array_int:ids})', array('ids' => $fine));
	return true;
}
