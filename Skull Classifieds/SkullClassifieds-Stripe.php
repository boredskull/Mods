<?php
/**
 * Skull Classifieds - Stripe Connect (Express) payments.
 *
 * Sellers onboard to a Stripe Express account. Buyers pay through Stripe
 * Checkout; the money goes to the seller with an optional platform fee
 * (destination charges). Featured placement can be bought by sellers.
 * Orders are only marked paid from data fetched from or signed by Stripe.
 *
 * @package Skull Classifieds
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/SkullClassifieds-Subs.php');

if (!defined('SKC_STRIPE_VERSION'))
	define('SKC_STRIPE_VERSION', '2024-06-20');

function skc_stripe_enabled()
{
	global $modSettings;
	return !empty($modSettings['skc_stripe_enabled']) && strpos((string) skc_setting('skc_stripe_secret', ''), 'sk_') === 0 && function_exists('curl_init');
}

function skc_stripe_request($method, $path, $params = array(), $idem = '')
{
	global $smcFunc;

	$key = (string) skc_setting('skc_stripe_secret', '');
	if ($key === '' || !function_exists('curl_init'))
		return false;

	$url = 'https://api.stripe.com/v1/' . $path;
	$query = http_build_query($params, '', '&');
	if ($method === 'GET' && $query !== '')
		$url .= '?' . $query;

	$headers = array('Authorization: Bearer ' . $key, 'Stripe-Version: ' . SKC_STRIPE_VERSION);
	if ($idem !== '')
		$headers[] = 'Idempotency-Key: ' . $idem;

	$ch = curl_init($url);
	curl_setopt_array($ch, array(
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT => 30,
		CURLOPT_CONNECTTIMEOUT => 10,
		CURLOPT_HTTPHEADER => $headers,
		CURLOPT_USERAGENT => 'SkullClassifieds/' . SKC_VERSION,
	));
	if ($method === 'POST')
	{
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $query);
	}

	$body = curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$err = curl_error($ch);
	// curl_close() does nothing since PHP 8.0 and is deprecated in 8.5; only call it where it still matters.
	if (PHP_VERSION_ID < 80000)
		curl_close($ch);
	unset($ch);

	$data = is_string($body) ? json_decode($body, true) : null;
	if ($code < 200 || $code >= 300 || !is_array($data))
	{
		$message = isset($data['error']['message']) ? $data['error']['message'] : ($err !== '' ? $err : 'HTTP ' . $code);
		log_error($smcFunc['htmlspecialchars']('Skull Classifieds / Stripe ' . $method . ' ' . $path . ': ' . $message), 'general');
		return false;
	}

	return $data;
}

/* ---------------------------------------------------------------------
 * Sellers
 * ------------------------------------------------------------------- */

function skc_seller($member)
{
	$rows = skc_rows('SELECT id_member, account, charges_enabled, payouts_enabled, details_submitted, updated FROM {db_prefix}skc_sellers WHERE id_member = {int:m}', array('m' => (int) $member));
	return $rows ? $rows[0] : null;
}

function skc_seller_ready($member)
{
	static $cache = array();
	$member = (int) $member;

	if (!skc_stripe_enabled())
		return false;
	if (!isset($cache[$member]))
	{
		$seller = skc_seller($member);
		$cache[$member] = $seller && !empty($seller['charges_enabled']);
	}
	return $cache[$member];
}

function skc_stripe_refresh_account($member, $account)
{
	global $smcFunc;

	$data = skc_stripe_request('GET', 'accounts/' . rawurlencode($account));
	if (!$data)
		return false;

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}skc_sellers
		SET charges_enabled = {int:c}, payouts_enabled = {int:p}, details_submitted = {int:d}, updated = {int:now}
		WHERE id_member = {int:m} AND account = {string:a}',
		array('c' => (int) !empty($data['charges_enabled']), 'p' => (int) !empty($data['payouts_enabled']),
			'd' => (int) !empty($data['details_submitted']), 'now' => time(), 'm' => (int) $member, 'a' => $account));
	return true;
}

function skc_payouts_page()
{
	global $context, $txt, $scripturl;

	$me = skc_member();
	isAllowedTo('skc_post');

	$seller = $context['skc_stripe'] ? skc_seller($me) : null;
	if ($seller && (isset($_GET['return']) || isset($_GET['refresh']) || time() - (int) $seller['updated'] > 600))
	{
		skc_stripe_refresh_account($me, $seller['account']);
		$seller = skc_seller($me);
	}

	$context['skc_seller'] = $seller;
	$context['skc_fee_percent'] = (float) skc_setting('skc_fee_percent', 0);
	$context['skc_scope'] = 'payouts';
	$context['page_title'] = $txt['skc_payouts'];
	$context['linktree'][] = array('url' => $scripturl . '?action=classifieds;sa=payouts', 'name' => $txt['skc_payouts']);
	$context['sub_template'] = 'skc_payouts';
}

function skc_stripe_connect($sa)
{
	global $context, $user_info, $scripturl, $smcFunc;

	$me = skc_member();
	isAllowedTo('skc_post');
	if (!$context['skc_stripe'])
		skc_error('stripe_off');

	$seller = skc_seller($me);

	if ($sa === 'dashboard')
	{
		if (!$seller)
			skc_error('stale');
		$link = skc_stripe_request('POST', 'accounts/' . rawurlencode($seller['account']) . '/login_links');
		if (!$link || empty($link['url']))
			skc_error('stripe_failed');
		redirectexit($link['url']);
	}

	if (!$seller)
	{
		$account = skc_stripe_request('POST', 'accounts', array(
			'type' => 'express',
			'email' => $user_info['email'],
			'metadata' => array('id_member' => $me),
			'capabilities' => array('card_payments' => array('requested' => 'true'), 'transfers' => array('requested' => 'true')),
		), 'skc-account-' . $me);

		if (!$account || empty($account['id']))
			skc_error('stripe_failed');

		$smcFunc['db_insert']('ignore', '{db_prefix}skc_sellers',
			array('id_member' => 'int', 'account' => 'string', 'charges_enabled' => 'int', 'payouts_enabled' => 'int', 'details_submitted' => 'int', 'updated' => 'int'),
			array($me, $account['id'], 0, 0, 0, time()), array('id_member'));
		$seller = skc_seller($me);
	}

	$link = skc_stripe_request('POST', 'account_links', array(
		'account' => $seller['account'],
		'refresh_url' => $scripturl . '?action=classifieds;sa=payouts;refresh',
		'return_url' => $scripturl . '?action=classifieds;sa=payouts;return',
		'type' => 'account_onboarding',
	));

	if (!$link || empty($link['url']))
		skc_error('stripe_failed');

	redirectexit($link['url']);
}

/* ---------------------------------------------------------------------
 * Checkout
 * ------------------------------------------------------------------- */

/** Amount the buyer owes for a won auction or a reserved sale, or 0. */
function skc_pay_amount($row)
{
	if ($row['kind'] === 'sale' && $row['status'] === 'reserved' && $row['reserved_for'])
		return $row['deal_price'];
	if ($row['kind'] === 'auction' && $row['bidder'] && $row['status'] === 'open' && $row['expires'] <= time())
		return $row['price'];
	return 0;
}

function skc_can_pay($row)
{
	return skc_stripe_enabled() && skc_pay_amount($row) > 0 && skc_seller_ready($row['owner']);
}

function skc_pay_start($id, $type, $internal = false)
{
	global $context, $user_info, $scripturl, $smcFunc;

	$me = skc_member();
	if (!$context['skc_stripe'])
		skc_error('stripe_off');

	$row = skc_listing($id);
	$now = time();

	if ($type === 'item')
	{
		$buyer = skc_listing_buyer($row);
		$amount = skc_pay_amount($row);
		if ($buyer !== $me || $amount <= 0 || !skc_seller_ready($row['owner']) || skc_has_paid_order($id))
			skc_error('stale');

		$seller = skc_seller($row['owner']);
		$currency = $row['currency'];
		$fee = (int) floor($amount * max(0, min(50, (float) skc_setting('skc_fee_percent', 0))) / 100);
		$expires = $now + 86000;

		// Keep the reservation alive for at least as long as the checkout page is valid.
		if ($row['status'] === 'reserved' && $row['reserved_until'] > 0)
		{
			$min = $now + 1860;
			$expires = max($min, min($row['reserved_until'], $now + 86000));
			if ($row['reserved_until'] < $expires)
				$smcFunc['db_query']('', 'UPDATE {db_prefix}skc_listings SET reserved_until = {int:until} WHERE id = {int:id}', array('until' => $expires, 'id' => $id));
		}
		$name = $row['title'];
	}
	else
	{
		$amount = (int) round(((float) skc_setting('skc_feature_price', 0)) * 100);
		if ($row['owner'] !== $me || $amount <= 0 || $row['status'] !== 'open' || $row['expires'] <= $now)
			skc_error('stale');

		$seller = null;
		$currency = skc_setting('skc_feature_currency', 'GBP');
		if (!in_array($currency, skc_currencies(), true))
			$currency = 'GBP';
		$fee = 0;
		$expires = $now + 86000;
		$name = $row['title'];
	}

	// Reuse a checkout that is still open.
	$pending = skc_rows('
		SELECT session_url FROM {db_prefix}skc_orders
		WHERE listing = {int:id} AND buyer = {int:m} AND type = {string:type} AND status = {string:pending} AND expires > {int:soon} AND amount = {int:amount}
		ORDER BY id DESC LIMIT 1', array('id' => $id, 'm' => $me, 'type' => $type, 'pending' => 'pending', 'soon' => $now + 120, 'amount' => $amount));
	if ($pending && strpos($pending[0]['session_url'], 'https://') === 0)
		redirectexit($pending[0]['session_url']);

	$smcFunc['db_insert']('insert', '{db_prefix}skc_orders',
		array('type' => 'string', 'listing' => 'int', 'buyer' => 'int', 'seller' => 'int', 'amount' => 'int', 'fee' => 'int', 'currency' => 'string',
			'session' => 'string', 'session_url' => 'string', 'payment_intent' => 'string', 'status' => 'string', 'created' => 'int', 'expires' => 'int', 'paid_time' => 'int'),
		array($type, $id, $me, $type === 'item' ? $row['owner'] : 0, $amount, $fee, $currency, '', '', '', 'pending', $now, $expires, 0),
		array('id'));
	$order = (int) $smcFunc['db_insert_id']('{db_prefix}skc_orders', 'id');

	$view = $scripturl . '?action=classifieds;sa=view;id=' . $id;
	$params = array(
		'mode' => 'payment',
		'client_reference_id' => (string) $order,
		'customer_email' => $user_info['email'],
		'success_url' => $view . ';paid={CHECKOUT_SESSION_ID}',
		'cancel_url' => $view,
		'expires_at' => $expires,
		'metadata' => array('skc_order' => $order, 'skc_listing' => $id, 'skc_type' => $type),
		'line_items' => array(array(
			'quantity' => 1,
			'price_data' => array(
				'currency' => strtolower($currency),
				'unit_amount' => $amount,
				'product_data' => array('name' => ($type === 'feature' ? 'Featured listing: ' : '') . $smcFunc['substr'](un_htmlspecialchars($name), 0, 200)),
			),
		)),
		'payment_intent_data' => array('metadata' => array('skc_order' => $order)),
	);

	if ($type === 'item')
	{
		$params['payment_intent_data']['transfer_data'] = array('destination' => $seller['account']);
		if ($fee > 0)
			$params['payment_intent_data']['application_fee_amount'] = $fee;
	}

	$session = skc_stripe_request('POST', 'checkout/sessions', $params, 'skc-order-' . $order);
	if (!$session || empty($session['id']) || empty($session['url']))
	{
		$smcFunc['db_query']('', 'UPDATE {db_prefix}skc_orders SET status = {string:s} WHERE id = {int:id}', array('s' => 'expired', 'id' => $order));
		if ($internal)
			redirectexit('action=classifieds;sa=view;id=' . $id);
		skc_error('stripe_failed');
	}

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}skc_orders SET session = {string:session}, session_url = {string:url}
		WHERE id = {int:id}', array('session' => $session['id'], 'url' => $session['url'], 'id' => $order));

	redirectexit($session['url']);
}

/**
 * Expire any open item checkouts for a listing (on reopen, close or hide), so a checkout
 * page the buyer left open cannot be paid after the reservation has gone.
 */
function skc_cancel_checkouts($listing)
{
	global $smcFunc;

	$orders = skc_rows('
		SELECT id, session FROM {db_prefix}skc_orders
		WHERE listing = {int:id} AND type = {string:item} AND status = {string:pending}',
		array('id' => (int) $listing, 'item' => 'item', 'pending' => 'pending'));

	foreach ($orders as $order)
	{
		$smcFunc['db_query']('', 'UPDATE {db_prefix}skc_orders SET status = {string:e} WHERE id = {int:id} AND status = {string:p}',
			array('e' => 'expired', 'p' => 'pending', 'id' => (int) $order['id']));

		if ($order['session'] !== '' && skc_stripe_enabled())
			skc_stripe_request('POST', 'checkout/sessions/' . rawurlencode($order['session']) . '/expire');
	}
}

/** Called on the success redirect: ask Stripe for the truth rather than trusting the URL. */
function skc_stripe_sync($session_id)
{
	global $user_info;

	$order = skc_rows('SELECT id, buyer FROM {db_prefix}skc_orders WHERE session = {string:s}', array('s' => $session_id));
	if (!$order || (int) $order[0]['buyer'] !== (int) $user_info['id'])
		return;

	$session = skc_stripe_request('GET', 'checkout/sessions/' . rawurlencode($session_id));
	if ($session)
		skc_stripe_apply_session($session);
}

function skc_stripe_apply_session($session)
{
	global $smcFunc;

	$order_id = isset($session['metadata']['skc_order']) ? (int) $session['metadata']['skc_order'] : (int) (isset($session['client_reference_id']) ? $session['client_reference_id'] : 0);
	$orders = skc_rows('SELECT * FROM {db_prefix}skc_orders WHERE id = {int:id}', array('id' => $order_id));
	if (!$orders || $orders[0]['session'] !== (isset($session['id']) ? $session['id'] : ''))
		return false;
	$order = $orders[0];

	if (isset($session['payment_status']) && $session['payment_status'] === 'paid'
		&& (int) $session['amount_total'] === (int) $order['amount'] && strtoupper($session['currency']) === $order['currency'])
		return skc_mark_paid($order, isset($session['payment_intent']) && is_string($session['payment_intent']) ? $session['payment_intent'] : '');

	if (isset($session['status']) && $session['status'] === 'expired')
		$smcFunc['db_query']('', 'UPDATE {db_prefix}skc_orders SET status = {string:e} WHERE id = {int:id} AND status = {string:p}',
			array('e' => 'expired', 'p' => 'pending', 'id' => $order['id']));

	return false;
}

function skc_mark_paid($order, $payment_intent)
{
	global $smcFunc;

	$now = time();
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}skc_orders SET status = {string:paid}, paid_time = {int:now}, payment_intent = {string:pi}
		WHERE id = {int:id} AND status IN ({string:pending}, {string:expired})',
		array('paid' => 'paid', 'now' => $now, 'pi' => $payment_intent, 'id' => (int) $order['id'], 'pending' => 'pending', 'expired' => 'expired'));

	if (!$smcFunc['db_affected_rows']())
		return false;

	$listing = skc_rows('SELECT id, title, owner FROM {db_prefix}skc_listings WHERE id = {int:id}', array('id' => (int) $order['listing']));
	if (!$listing)
		return true;
	$title = $listing[0]['title'];
	$amount = array('amount' => skc_money($order['amount'], $order['currency']));

	if ($order['type'] === 'item')
	{
		// Only a listing that is still reserved for (or won by) this buyer becomes Sold. If the seller
		// reopened or closed it while an old checkout page was still open, never sell it twice.
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}skc_listings
			SET status = {string:sold}, reserved_for = {int:buyer}, deal_price = {int:amount}, reserved_until = 0, revision = revision + 1
			WHERE id = {int:id}
				AND ((kind = {string:sale} AND status = {string:reserved} AND reserved_for = {int:buyer})
					OR (kind = {string:auction} AND status = {string:open} AND bidder = {int:buyer}))',
			array('sold' => 'sold', 'buyer' => (int) $order['buyer'], 'amount' => (int) $order['amount'], 'id' => (int) $order['listing'],
				'sale' => 'sale', 'reserved' => 'reserved', 'auction' => 'auction', 'open' => 'open'));
		$sold = (bool) $smcFunc['db_affected_rows']();

		if ($sold)
		{
			skc_alert(array($order['buyer']), 'paid', $order['listing'], $title, $amount, true);
			skc_alert(array($order['seller']), 'payment_received', $order['listing'], $title, $amount, true);
			call_integration_hook('integrate_skull_classifieds_changed', array((int) $order['listing'], 'paid', (int) $order['buyer']));
		}
		// Paid after the listing stopped being reserved for this buyer: give the money straight back.
		elseif (skc_auto_refund($order, $payment_intent))
			skc_alert(array($order['buyer']), 'auto_refunded', $order['listing'], $title, $amount, true);
		else
		{
			skc_alert(array($order['buyer']), 'paid', $order['listing'], $title, $amount, true);
			skc_alert(array($order['seller']), 'payment_received', $order['listing'], $title, $amount, true);
			log_error('Skull Classifieds: order #' . (int) $order['id'] . ' for listing #' . (int) $order['listing'] . ' was paid after the listing was no longer reserved for that buyer, and the automatic refund failed. Refund it in the Stripe dashboard.', 'general');
		}
	}
	else
	{
		$days = max(1, (int) skc_setting('skc_feature_days', 7));
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}skc_listings
			SET featured_until = (CASE WHEN featured_until > {int:now} THEN featured_until ELSE {int:now} END) + {int:span}, revision = revision + 1
			WHERE id = {int:id}', array('now' => $now, 'span' => $days * 86400, 'id' => (int) $order['listing']));

		skc_alert(array($order['buyer']), 'featured', $order['listing'], $title, array(), true);
	}

	return true;
}

/**
 * Refund an item payment in full, pulling the transfer back from the seller and returning the forum fee.
 * Returns true once Stripe has accepted the refund.
 */
function skc_auto_refund($order, $payment_intent)
{
	global $smcFunc;

	if ($payment_intent === '' || $order['type'] !== 'item')
		return false;

	$refund = skc_stripe_request('POST', 'refunds', array(
		'payment_intent' => $payment_intent,
		'reverse_transfer' => 'true',
		'refund_application_fee' => 'true',
		'metadata' => array('skc_order' => (int) $order['id'], 'skc_reason' => 'not_reserved'),
	), 'skc-refund-' . (int) $order['id']);

	if (!$refund || empty($refund['id']) || (isset($refund['status']) && in_array($refund['status'], array('failed', 'canceled'), true)))
		return false;

	$smcFunc['db_query']('', 'UPDATE {db_prefix}skc_orders SET status = {string:r} WHERE id = {int:id} AND status = {string:p}',
		array('r' => 'refunded', 'p' => 'paid', 'id' => (int) $order['id']));

	log_error('Skull Classifieds: order #' . (int) $order['id'] . ' for listing #' . (int) $order['listing'] . ' was paid after the listing was no longer reserved for that buyer, so it was refunded automatically.', 'general');
	return true;
}

/* ---------------------------------------------------------------------
 * Webhook (called from skc_stripe_webhook.php in the forum root)
 * ------------------------------------------------------------------- */

function skc_stripe_verify($payload, $header, $secret)
{
	$t = 0;
	$signatures = array();
	foreach (explode(',', (string) $header) as $part)
	{
		$kv = explode('=', trim($part), 2);
		if (count($kv) !== 2)
			continue;
		if ($kv[0] === 't')
			$t = (int) $kv[1];
		elseif ($kv[0] === 'v1')
			$signatures[] = $kv[1];
	}

	if (!$t || !$signatures || abs(time() - $t) > 300)
		return false;

	$expected = hash_hmac('sha256', $t . '.' . $payload, $secret);
	foreach ($signatures as $signature)
		if (hash_equals($expected, $signature))
			return true;

	return false;
}

function skc_stripe_webhook()
{
	global $smcFunc;

	while (@ob_get_level() > 0)
		@ob_end_clean();

	$payload = (string) file_get_contents('php://input');
	$header = isset($_SERVER['HTTP_STRIPE_SIGNATURE']) ? $_SERVER['HTTP_STRIPE_SIGNATURE'] : '';

	$valid = false;
	foreach (array(skc_setting('skc_stripe_whsec', ''), skc_setting('skc_stripe_whsec_connect', '')) as $secret)
		if ($secret !== '' && skc_stripe_verify($payload, $header, $secret))
			$valid = true;

	$event = $valid ? json_decode($payload, true) : null;
	if (!is_array($event) || empty($event['type']) || !isset($event['data']['object']))
	{
		http_response_code(400);
		die('invalid');
	}

	$object = $event['data']['object'];
	switch ($event['type'])
	{
		case 'checkout.session.completed':
		case 'checkout.session.async_payment_succeeded':
		case 'checkout.session.expired':
			skc_stripe_apply_session($object);
			break;

		case 'charge.refunded':
			if (!empty($object['payment_intent']) && is_string($object['payment_intent']) && !empty($object['refunded']))
			{
				$orders = skc_rows('SELECT * FROM {db_prefix}skc_orders WHERE payment_intent = {string:pi} AND status = {string:paid}',
					array('pi' => $object['payment_intent'], 'paid' => 'paid'));
				foreach ($orders as $order)
				{
					$smcFunc['db_query']('', 'UPDATE {db_prefix}skc_orders SET status = {string:r} WHERE id = {int:id}', array('r' => 'refunded', 'id' => (int) $order['id']));
					$listing = skc_rows('SELECT title FROM {db_prefix}skc_listings WHERE id = {int:id}', array('id' => (int) $order['listing']));
					if ($order['type'] === 'item')
						$smcFunc['db_query']('', 'UPDATE {db_prefix}skc_listings SET status = {string:c}, revision = revision + 1 WHERE id = {int:id} AND status = {string:s}',
							array('c' => 'closed', 's' => 'sold', 'id' => (int) $order['listing']));
					if ($listing)
						skc_alert(array($order['buyer'], $order['seller']), 'refunded', $order['listing'], $listing[0]['title'],
							array('amount' => skc_money($order['amount'], $order['currency'])), true);
				}
			}
			break;

		case 'account.updated':
			if (!empty($object['id']) && is_string($object['id']))
				$smcFunc['db_query']('', '
					UPDATE {db_prefix}skc_sellers
					SET charges_enabled = {int:c}, payouts_enabled = {int:p}, details_submitted = {int:d}, updated = {int:now}
					WHERE account = {string:a}',
					array('c' => (int) !empty($object['charges_enabled']), 'p' => (int) !empty($object['payouts_enabled']),
						'd' => (int) !empty($object['details_submitted']), 'now' => time(), 'a' => $object['id']));
			break;
	}

	http_response_code(200);
	header('Content-Type: application/json');
	die('{"received":true}');
}
