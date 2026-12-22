<?php
/**
 * Skull Store 1.2.0 - Stripe Checkout, PayPal Orders v2, refunds and webhooks.
 *
 * Secrets live in Settings.php (or environment variables), never in the database:
 *   define('SKULL_STORE_STRIPE_KEY', 'sk_live_...');      define('SKULL_STORE_STRIPE_WEBHOOK', 'whsec_...');
 *   define('SKULL_STORE_PAYPAL_CLIENT', '...');           define('SKULL_STORE_PAYPAL_SECRET', '...');
 *   define('SKULL_STORE_PAYPAL_WEBHOOK', 'WEBHOOK_ID');   define('SKULL_STORE_PAYPAL_SANDBOX', true); // optional
 *
 * @package Skull Store
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

define('SKST_STRIPE_VERSION', '2024-06-20');

function skst_secret($name)
{
	return defined($name) ? (string) constant($name) : (string) getenv($name);
}

/**
 * One HTTPS request. Returns array(status, decoded JSON or array()). Status 0 means no response.
 * $GLOBALS['skst_transport'] may hold a callable with the same signature (used by the test suite).
 */
function skst_http($method, $url, $headers, $body = null)
{
	if (isset($GLOBALS['skst_transport']) && is_callable($GLOBALS['skst_transport']))
		return call_user_func($GLOBALS['skst_transport'], $method, $url, $headers, $body);
	if (!function_exists('curl_init'))
		return array(0, array());
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 25, CURLOPT_FOLLOWLOCATION => false));
	if ($body !== null)
		curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
	$raw = curl_exec($ch);
	$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	// Not needed since PHP 8.0, and deprecated in 8.5.
	if (PHP_VERSION_ID < 80000)
		curl_close($ch);
	$json = is_string($raw) ? json_decode($raw, true) : null;
	return array(is_string($raw) ? $status : 0, is_array($json) ? $json : array());
}

/* =========================================================================
 * Gateway-neutral entry points
 * ====================================================================== */

/** Buyer pressed "Pay". */
function skst_pay($o)
{
	if ((int) $o['buyer'] !== skst_member() || $o['state'] !== 'pending')
		skst_error('changed');
	if ($o['pay_method'] === 'stripe')
		skst_stripe_pay($o);
	elseif ($o['pay_method'] === 'paypal')
		skst_paypal_pay($o);
	skst_error('changed');
}

/** "Check payment status" (buyer or staff). */
function skst_verify($o)
{
	if ($o['state'] !== 'pending')
		return;
	if ($o['pay_method'] === 'stripe')
	{
		if (!skst_stripe_enabled() || !(int) $o['pay_started'])
			skst_error('changed');
		$session = $o['stripe_session'];
		if ($session === '' && allowedTo('skst_manage'))
			$session = skst_input($_POST, 'session_id');
		if (!preg_match('/^cs_[a-zA-Z0-9_]+$/D', $session))
			skst_error('reconcile');
		list(, $s) = skst_stripe('GET', 'checkout/sessions/' . $session);
		if (!$s || !skst_stripe_bind($o, $s))
			skst_error('stripe_error');
		skst_stripe_apply(skst_order_raw((int) $o['id']), $s, false);
	}
	elseif ($o['pay_method'] === 'paypal')
	{
		if (!skst_paypal_enabled() || $o['pay_ref'] === '')
			skst_error('changed');
		skst_paypal_sync($o, false);
	}
}

/**
 * Brings a pending order in line with its gateway. With $cancel, an unpaid order is cancelled
 * (expiring any open Stripe session first). Returns 'paid', 'cancelled', 'pending' or 'wait'
 * (the gateway could not be reached; nothing was changed).
 */
function skst_gateway_sync($o, $cancel)
{
	if ($o['state'] !== 'pending')
		return in_array($o['state'], array('paid', 'fulfilled'), true) ? 'paid' : 'cancelled';
	$quiet = array('verified' => true, 'quiet' => true);
	if (in_array($o['pay_method'], array('manual', 'free'), true) || !(int) $o['pay_started'])
	{
		if (!$cancel)
			return 'pending';
		return skst_transition($o, 'cancelled', $quiet) ? 'cancelled' : 'wait';
	}
	if ($o['pay_method'] === 'stripe')
	{
		if (!skst_stripe_enabled())
			return 'wait';
		$s = array();
		if ($o['stripe_session'] !== '')
		{
			list($status, $s) = skst_stripe('GET', 'checkout/sessions/' . $o['stripe_session']);
			if ($status !== 200)
				return 'wait';
		}
		elseif (time() - (int) $o['pay_started'] < 86400 + 600)
		{
			// The create call may have reached Stripe even though we never saw the answer.
			// Repeating it with the same idempotency key returns that session (or makes one we then expire).
			list($status, $s) = skst_stripe_create($o);
			if ($status !== 200)
				return 'wait';
		}
		if ($s)
		{
			if (!skst_stripe_bind($o, $s))
				return 'wait';
			$o = skst_order_raw((int) $o['id']);
			if (($s['payment_status'] ?? '') === 'paid' && ($s['status'] ?? '') === 'complete')
				return skst_stripe_apply($o, $s, true) ? 'paid' : 'wait';
			if (!$cancel)
				return 'pending';
			if (($s['status'] ?? '') === 'open')
			{
				list($status, $s) = skst_stripe('POST', 'checkout/sessions/' . $s['id'] . '/expire', array(), 'skst-exp-' . $s['id']);
				if ($status !== 200 || ($s['status'] ?? '') !== 'expired')
					return 'wait';
			}
			if (($s['status'] ?? '') === 'complete')
				return 'wait'; // complete but not yet paid (should not happen for cards)
		}
		elseif (!$cancel)
			return 'pending';
		// Any session made more than 24 hours ago has expired at Stripe.
		return skst_transition($o, 'cancelled', $quiet) ? 'cancelled' : 'wait';
	}
	if ($o['pay_method'] === 'paypal')
	{
		if (!skst_paypal_enabled())
			return 'wait';
		if ($o['pay_ref'] !== '')
		{
			$r = skst_paypal_sync($o, true);
			if ($r === 'paid' || $r === 'wait')
				return $r;
		}
		if (!$cancel)
			return 'pending';
		// An unapproved PayPal order lapses on its own; only this store can capture it, and it now never will.
		return skst_transition(skst_order_raw((int) $o['id']), 'cancelled', $quiet) ? 'cancelled' : 'wait';
	}
	return 'wait';
}

/** Sends money back. Returns the gateway's refund id ('' for manual orders) or false. */
function skst_gateway_refund($o, $amount, $sequence)
{
	$key = 'skst-rf-' . $o['ticket'] . '-' . $sequence . '-' . $amount;
	if ($o['pay_method'] === 'stripe')
	{
		if (!skst_stripe_enabled())
			return false;
		$intent = $o['capture_ref'];
		if ($intent === '' && $o['stripe_session'] !== '')
		{
			list(, $s) = skst_stripe('GET', 'checkout/sessions/' . $o['stripe_session']);
			$intent = (string) ($s['payment_intent'] ?? '');
		}
		if (!preg_match('/^pi_[A-Za-z0-9_]+$/D', $intent))
			return false;
		list($status, $r) = skst_stripe('POST', 'refunds', array('payment_intent' => $intent, 'amount' => $amount, 'metadata' => array('skst_order' => (string) $o['id'])), $key);
		return $status === 200 && in_array($r['status'] ?? '', array('succeeded', 'pending'), true) ? (string) $r['id'] : false;
	}
	if ($o['pay_method'] === 'paypal')
	{
		if (!skst_paypal_enabled() || !preg_match('/^[A-Z0-9]{5,40}$/D', $o['capture_ref']))
			return false;
		list($status, $r) = skst_paypal('POST', 'v2/payments/captures/' . $o['capture_ref'] . '/refund',
			array('amount' => array('value' => skst_decimal($amount), 'currency_code' => $o['currency']), 'custom_id' => 'skst-refund-' . (int) $o['id']), $key);
		return in_array($status, array(200, 201), true) && in_array($r['status'] ?? '', array('COMPLETED', 'PENDING'), true) ? (string) $r['id'] : false;
	}
	return '';
}

function skst_decimal($minor)
{
	return number_format($minor / 100, 2, '.', '');
}

/* =========================================================================
 * Stripe
 * ====================================================================== */

function skst_stripe_enabled()
{
	return skst_secret('SKULL_STORE_STRIPE_KEY') !== '' && skst_secret('SKULL_STORE_STRIPE_WEBHOOK') !== '';
}

function skst_stripe($method, $path, $params = null, $idempotency = '')
{
	$headers = array('Authorization: Bearer ' . skst_secret('SKULL_STORE_STRIPE_KEY'), 'Stripe-Version: ' . SKST_STRIPE_VERSION);
	if ($idempotency !== '')
		$headers[] = 'Idempotency-Key: ' . $idempotency;
	if ($params !== null)
		$headers[] = 'Content-Type: application/x-www-form-urlencoded';
	return skst_http($method, 'https://api.stripe.com/v1/' . $path, $headers, $params !== null ? http_build_query($params, '', '&') : null);
}

/** Creates (or, with the same attempt number, re-reads) the order's Checkout Session. */
function skst_stripe_create($o)
{
	global $scripturl;
	$back = $scripturl . '?action=skullstore;sa=order;id=' . (int) $o['id'];
	return skst_stripe('POST', 'checkout/sessions', array(
		'mode' => 'payment',
		'payment_method_types' => array('card'),
		'success_url' => $back,
		'cancel_url' => $back,
		'client_reference_id' => (string) $o['id'],
		'customer_email' => filter_var($o['email'], FILTER_VALIDATE_EMAIL) ? $o['email'] : null,
		'metadata' => array('skst_ticket' => $o['ticket']),
		'payment_intent_data' => array('metadata' => array('skst_order' => (string) $o['id'])),
		'line_items' => array(array('quantity' => 1, 'price_data' => array('currency' => strtolower($o['currency']), 'unit_amount' => (int) $o['total'],
			'product_data' => array('name' => 'Order #' . (int) $o['id'])))),
	), 'skst-' . $o['ticket'] . '-' . (int) $o['pay_attempt']);
}

function skst_stripe_match($o, $s)
{
	return isset($s['object'], $s['id'], $s['mode'], $s['amount_total'], $s['currency'], $s['metadata']['skst_ticket'], $s['client_reference_id'])
		&& $s['object'] === 'checkout.session' && $s['mode'] === 'payment' && $o['pay_method'] === 'stripe'
		&& preg_match('/^cs_[a-zA-Z0-9_]+$/D', $s['id']) && ($o['stripe_session'] === '' || $o['stripe_session'] === $s['id'])
		&& hash_equals($o['ticket'], (string) $s['metadata']['skst_ticket']) && (string) $o['id'] === (string) $s['client_reference_id']
		&& (int) $o['total'] === (int) $s['amount_total'] && strtolower($o['currency']) === $s['currency'];
}

function skst_stripe_bind($o, $s)
{
	if (!skst_stripe_match($o, $s))
		return false;
	skst_query('UPDATE {db_prefix}skst_orders SET stripe_session = {string:s} WHERE id = {int:id} AND pay_started > 0 AND stripe_session = {string:blank}',
		array('s' => $s['id'], 'id' => (int) $o['id'], 'blank' => ''));
	$fresh = skst_order_raw((int) $o['id']);
	return $fresh && $fresh['stripe_session'] === $s['id'];
}

function skst_stripe_pay($o)
{
	if (!skst_stripe_enabled())
		skst_error('changed');
	if (!(int) $o['pay_started'])
	{
		skst_query('UPDATE {db_prefix}skst_orders SET pay_started = {int:now} WHERE id = {int:id} AND pay_started = 0 AND state = {string:pending}',
			array('now' => time(), 'id' => (int) $o['id'], 'pending' => 'pending'));
		$o = skst_order_raw((int) $o['id']);
		if ($o['state'] !== 'pending' || !(int) $o['pay_started'])
			skst_error('changed');
	}
	if ($o['stripe_session'] !== '')
		list($status, $s) = skst_stripe('GET', 'checkout/sessions/' . $o['stripe_session']);
	else
	{
		if (time() - (int) $o['pay_started'] >= 23 * 3600)
			skst_error('reconcile');
		list($status, $s) = skst_stripe_create($o);
		// A definite rejection (bad key, bad amount): the next try uses a fresh idempotency key,
		// so fixing the setting takes effect at once. No response at all keeps the key for a safe retry.
		if ($status >= 400 && $status !== 409 && $status !== 429)
			skst_query('UPDATE {db_prefix}skst_orders SET pay_attempt = pay_attempt + 1 WHERE id = {int:id}', array('id' => (int) $o['id']));
	}
	if ($status !== 200 || !$s || !skst_stripe_bind($o, $s))
		skst_error('stripe_error');
	if (($s['status'] ?? '') === 'open' && !empty($s['url']) && parse_url($s['url'], PHP_URL_SCHEME) === 'https' && parse_url($s['url'], PHP_URL_HOST) === 'checkout.stripe.com')
	{
		header('Location: ' . $s['url'], true, 303);
		exit;
	}
	skst_stripe_apply(skst_order_raw((int) $o['id']), $s, false);
	skst_go('order', $o['id']);
}

/** Applies a bound session's result. Quiet mode never shows an error page. */
function skst_stripe_apply($o, $s, $quiet)
{
	if ($o['state'] !== 'pending')
		return true;
	$opts = array('verified' => true, 'quiet' => $quiet, 'capture_ref' => is_string($s['payment_intent'] ?? null) ? $s['payment_intent'] : '');
	if (($s['payment_status'] ?? '') === 'paid' && ($s['status'] ?? '') === 'complete')
		return skst_transition($o, 'paid', $opts);
	if (($s['status'] ?? '') === 'expired' && ($s['payment_status'] ?? '') === 'unpaid')
		return skst_transition($o, 'cancelled', $opts);
	return true;
}

function skst_stripe_signature_valid($body, $header, $secret, $now)
{
	$time = '';
	$signatures = array();
	foreach (explode(',', $header) as $field)
	{
		$pair = explode('=', trim($field), 2);
		if (count($pair) !== 2)
			continue;
		if ($pair[0] === 't')
			$time = $pair[1];
		if ($pair[0] === 'v1')
			$signatures[] = $pair[1];
	}
	if ($secret === '' || !preg_match('/^[0-9]{1,12}$/D', $time) || abs($now - (int) $time) > 300)
		return false;
	$expected = hash_hmac('sha256', $time . '.' . $body, $secret);
	foreach ($signatures as $sig)
		if (hash_equals($expected, $sig))
			return true;
	return false;
}

/** Returns an HTTP status for Stripe. Never shows an SMF error page. */
function skst_stripe_webhook($body)
{
	if (!skst_stripe_signature_valid($body, $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '', skst_secret('SKULL_STORE_STRIPE_WEBHOOK'), time()))
		return 400;
	$event = json_decode($body, true);
	$s = $event['data']['object'] ?? array();
	if (($event['type'] ?? '') === 'charge.refunded')
		return skst_stripe_refunded((string) (is_string($s['payment_intent'] ?? null) ? $s['payment_intent'] : ''));
	if (!in_array($event['type'] ?? '', array('checkout.session.completed', 'checkout.session.expired'), true))
		return 204;
	$o = skst_row('SELECT * FROM {db_prefix}skst_orders WHERE ticket = {string:t}', array('t' => (string) ($s['metadata']['skst_ticket'] ?? '')));
	if (!$o || $o['state'] !== 'pending')
		return 204;
	if (!skst_stripe_bind($o, $s))
	{
		log_error('Skull Store: Stripe webhook session did not match order #' . (int) $o['id'], 'general');
		return 204;
	}
	// A transition lost to a simultaneous "Check payment status" is fine: re-read and report success.
	skst_stripe_apply(skst_order_raw((int) $o['id']), $s, true);
	return 204;
}

/** A refund at Stripe, from the store or from Stripe's own dashboard: write down the ones the store doesn't have. */
function skst_stripe_refunded($intent)
{
	if (!preg_match('/^pi_[A-Za-z0-9_]+$/D', $intent))
		return 204;
	$o = skst_row('SELECT * FROM {db_prefix}skst_orders WHERE capture_ref = {string:ref} AND pay_method = {string:m}', array('ref' => $intent, 'm' => 'stripe'));
	if (!$o)
		return 204;
	// The store is making one right now. Stripe sends this again later, when it has been written down.
	if ((int) $o['refund_lock'] > time() - 120)
		return 503;
	list($status, $list) = skst_stripe('GET', 'refunds?limit=100&payment_intent=' . rawurlencode($intent));
	if ($status !== 200)
		return 503;
	foreach (array_reverse((array) ($list['data'] ?? array())) as $r)
		if (is_array($r) && in_array($r['status'] ?? '', array('succeeded', 'pending'), true) && ($r['payment_intent'] ?? '') === $intent)
			skst_outside_refund($o, (int) ($r['amount'] ?? 0), (string) ($r['id'] ?? ''));
	return 204;
}

/** A refund the store hears about from the gateway. */
function skst_outside_refund($o, $amount, $ref)
{
	global $txt;
	$o = skst_order_raw((int) $o['id']);
	if ($amount < 1 || $ref === '' || strlen($ref) > 160)
		return;
	if (!skst_record_refund($o, $amount, $ref, $txt['skst_refund_outside'], 0, array()) && $o['state'] !== 'refunded')
		log_error('Skull Store: a refund of ' . skst_decimal($amount) . ' (' . $ref . ') does not fit order #' . (int) $o['id'], 'general');
}

/* =========================================================================
 * PayPal (Orders v2)
 * ====================================================================== */

function skst_paypal_enabled()
{
	return skst_secret('SKULL_STORE_PAYPAL_CLIENT') !== '' && skst_secret('SKULL_STORE_PAYPAL_SECRET') !== '';
}
function skst_paypal_base()
{
	return skst_secret('SKULL_STORE_PAYPAL_SANDBOX') !== '' && skst_secret('SKULL_STORE_PAYPAL_SANDBOX') !== '0' ? 'https://api-m.sandbox.paypal.com/' : 'https://api-m.paypal.com/';
}
function skst_paypal_token($forget = false)
{
	static $token = '';
	// Named after the keys, so that new keys (or leaving the sandbox) take effect at once.
	$key = 'skst_pp_' . substr(hash('sha256', skst_paypal_base() . skst_secret('SKULL_STORE_PAYPAL_CLIENT') . skst_secret('SKULL_STORE_PAYPAL_SECRET')), 0, 20);
	if ($forget)
	{
		$token = '';
		if (function_exists('cache_put_data'))
			cache_put_data($key, null, 0);
	}
	if ($token !== '')
		return $token;
	$cached = !$forget && function_exists('cache_get_data') ? cache_get_data($key, 3600) : null;
	if (is_string($cached) && $cached !== '')
		return $token = $cached;
	list($status, $r) = skst_http('POST', skst_paypal_base() . 'v1/oauth2/token',
		array('Authorization: Basic ' . base64_encode(skst_secret('SKULL_STORE_PAYPAL_CLIENT') . ':' . skst_secret('SKULL_STORE_PAYPAL_SECRET')), 'Content-Type: application/x-www-form-urlencoded'),
		'grant_type=client_credentials');
	if ($status !== 200 || empty($r['access_token']))
		return '';
	$token = (string) $r['access_token'];
	if (function_exists('cache_put_data'))
		cache_put_data($key, $token, max(60, (int) ($r['expires_in'] ?? 600) - 120));
	return $token;
}
function skst_paypal($method, $path, $body = null, $requestId = '')
{
	$token = skst_paypal_token();
	if ($token === '')
		return array(0, array());
	$headers = array('Authorization: Bearer ' . $token, 'Content-Type: application/json', 'Prefer: return=representation');
	if ($requestId !== '')
		$headers[] = 'PayPal-Request-Id: ' . $requestId;
	$body = $body !== null ? json_encode($body, JSON_UNESCAPED_SLASHES) : null;
	$answer = skst_http($method, skst_paypal_base() . $path, $headers, $body);
	// PayPal can end a token early. Ask for another, once.
	if ($answer[0] === 401 && ($token = skst_paypal_token(true)) !== '')
	{
		$headers[0] = 'Authorization: Bearer ' . $token;
		$answer = skst_http($method, skst_paypal_base() . $path, $headers, $body);
	}
	return $answer;
}
function skst_paypal_link($order, $rel)
{
	foreach ((array) ($order['links'] ?? array()) as $l)
		if (($l['rel'] ?? '') === $rel && is_string($l['href'] ?? null))
			return $l['href'];
	return '';
}
/** Does a PayPal order belong to this store order, for the right amount? */
function skst_paypal_match($o, $pp)
{
	$unit = $pp['purchase_units'][0] ?? array();
	return is_array($pp) && preg_match('/^[A-Z0-9]{5,40}$/D', (string) ($pp['id'] ?? ''))
		&& ($o['pay_ref'] === '' || $o['pay_ref'] === $pp['id'])
		&& hash_equals($o['ticket'], (string) ($unit['custom_id'] ?? ''))
		&& (string) ($unit['reference_id'] ?? '') === (string) $o['id']
		&& ($unit['amount']['currency_code'] ?? '') === $o['currency']
		&& ($unit['amount']['value'] ?? '') === skst_decimal((int) $o['total']);
}

function skst_paypal_pay($o)
{
	global $scripturl;
	if (!skst_paypal_enabled())
		skst_error('changed');
	if (!(int) $o['pay_started'])
	{
		skst_query('UPDATE {db_prefix}skst_orders SET pay_started = {int:now} WHERE id = {int:id} AND pay_started = 0 AND state = {string:pending}',
			array('now' => time(), 'id' => (int) $o['id'], 'pending' => 'pending'));
		$o = skst_order_raw((int) $o['id']);
	}
	if ($o['pay_ref'] !== '')
	{
		list($status, $pp) = skst_paypal('GET', 'v2/checkout/orders/' . $o['pay_ref']);
		if ($status === 200 && in_array($pp['status'] ?? '', array('APPROVED', 'COMPLETED'), true))
		{
			skst_paypal_sync($o, false);
			skst_go('order', $o['id']);
		}
		// PayPal forgets an order that nobody approved after a few hours. Start another one.
		if ($status === 404 || ($pp['status'] ?? '') === 'VOIDED')
		{
			skst_query('UPDATE {db_prefix}skst_orders SET pay_ref = {string:blank}, pay_attempt = pay_attempt + 1 WHERE id = {int:id} AND pay_ref = {string:ref} AND state = {string:pending}',
				array('blank' => '', 'id' => (int) $o['id'], 'ref' => $o['pay_ref'], 'pending' => 'pending'));
			$o = skst_order_raw((int) $o['id']);
			if ($o['state'] !== 'pending')
				skst_error('changed');
		}
	}
	if ($o['pay_ref'] === '')
	{
		$back = $scripturl . '?action=skullstore;sa=paypal_return;id=' . (int) $o['id'];
		list($status, $pp) = skst_paypal('POST', 'v2/checkout/orders', array(
			'intent' => 'CAPTURE',
			'purchase_units' => array(array('reference_id' => (string) $o['id'], 'custom_id' => $o['ticket'], 'description' => 'Order #' . (int) $o['id'],
				'amount' => array('currency_code' => $o['currency'], 'value' => skst_decimal((int) $o['total'])))),
			'application_context' => array('return_url' => $back, 'cancel_url' => $scripturl . '?action=skullstore;sa=order;id=' . (int) $o['id'],
				'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING'),
		), 'skst-' . $o['ticket'] . '-' . (int) $o['pay_attempt']);
		if ($status >= 400)
			skst_query('UPDATE {db_prefix}skst_orders SET pay_attempt = pay_attempt + 1 WHERE id = {int:id}', array('id' => (int) $o['id']));
		if (!in_array($status, array(200, 201), true) || !skst_paypal_match($o, $pp))
			skst_error('paypal_error');
		skst_query('UPDATE {db_prefix}skst_orders SET pay_ref = {string:ref} WHERE id = {int:id} AND pay_ref = {string:blank}', array('ref' => $pp['id'], 'id' => (int) $o['id'], 'blank' => ''));
		$o = skst_order_raw((int) $o['id']);
		if ($o['pay_ref'] !== $pp['id'])
			skst_error('paypal_error');
	}
	$url = skst_paypal_link($pp ?? array(), 'payer-action') ?: skst_paypal_link($pp ?? array(), 'approve');
	$host = (string) parse_url($url, PHP_URL_HOST);
	if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https' || !preg_match('/(^|\.)paypal\.com$/D', $host))
		skst_error('paypal_error');
	header('Location: ' . $url, true, 303);
	exit;
}

/** Buyer returns from PayPal: capture the approved payment. */
function skst_paypal_return($o)
{
	if ((int) $o['buyer'] !== skst_member() || $o['pay_method'] !== 'paypal' || $o['pay_ref'] === '' || skst_get('token') !== $o['pay_ref'])
		skst_error('changed');
	if ($o['state'] === 'pending')
		skst_paypal_sync($o, false);
	skst_go('order', $o['id']);
}

/**
 * Reads the PayPal order and captures or applies it. Returns 'paid', 'pending', 'wait' or 'unpaid'.
 * Only data fetched from PayPal's API is trusted.
 */
function skst_paypal_sync($o, $quiet)
{
	list($status, $pp) = skst_paypal('GET', 'v2/checkout/orders/' . $o['pay_ref']);
	if ($status === 404)
		return 'unpaid';
	if ($status !== 200 || !skst_paypal_match($o, $pp))
	{
		if ($quiet)
			return 'wait';
		skst_error('paypal_error');
	}
	if (($pp['status'] ?? '') === 'APPROVED')
	{
		list($status, $cap) = skst_paypal('POST', 'v2/checkout/orders/' . $o['pay_ref'] . '/capture', new stdClass(), 'skst-cap-' . $o['pay_ref']);
		if (in_array($status, array(200, 201), true))
			$pp = $cap;
		else
		{
			// Lost a race with the webhook (already captured)? Read the order again.
			list($status, $pp) = skst_paypal('GET', 'v2/checkout/orders/' . $o['pay_ref']);
			if ($status !== 200 || ($pp['status'] ?? '') !== 'COMPLETED')
			{
				if ($quiet)
					return 'wait';
				skst_error('paypal_error');
			}
		}
	}
	if (($pp['status'] ?? '') !== 'COMPLETED')
		return in_array($pp['status'] ?? '', array('CREATED', 'SAVED', 'PAYER_ACTION_REQUIRED', 'VOIDED'), true) ? 'unpaid' : 'pending';
	$capture = $pp['purchase_units'][0]['payments']['captures'][0] ?? array();
	if (($capture['status'] ?? '') !== 'COMPLETED' || ($capture['amount']['value'] ?? '') !== skst_decimal((int) $o['total'])
		|| ($capture['amount']['currency_code'] ?? '') !== $o['currency'] || !preg_match('/^[A-Z0-9]{5,40}$/D', (string) ($capture['id'] ?? '')))
	{
		if ($quiet)
			return 'wait';
		skst_error(($capture['status'] ?? '') === 'PENDING' ? 'paypal_pending' : 'paypal_error');
	}
	$fresh = skst_order_raw((int) $o['id']);
	if ($fresh['state'] === 'pending')
		skst_transition($fresh, 'paid', array('verified' => true, 'quiet' => true, 'capture_ref' => $capture['id']));
	return 'paid';
}

/** Verifies a PayPal webhook with PayPal's own API, then syncs the order from the API. */
function skst_paypal_webhook($body)
{
	$webhookId = skst_secret('SKULL_STORE_PAYPAL_WEBHOOK');
	if (!skst_paypal_enabled() || $webhookId === '' || json_decode($body) === null)
		return 400;
	$h = array();
	foreach (array('auth_algo' => 'HTTP_PAYPAL_AUTH_ALGO', 'cert_url' => 'HTTP_PAYPAL_CERT_URL', 'transmission_id' => 'HTTP_PAYPAL_TRANSMISSION_ID',
		'transmission_sig' => 'HTTP_PAYPAL_TRANSMISSION_SIG', 'transmission_time' => 'HTTP_PAYPAL_TRANSMISSION_TIME') as $k => $server)
	{
		if (empty($_SERVER[$server]) || strlen($_SERVER[$server]) > 2048)
			return 400;
		$h[$k] = (string) $_SERVER[$server];
	}
	// The event is embedded byte for byte: re-encoding it could change it and break the check.
	$token = skst_paypal_token();
	if ($token === '')
		return 503;
	$verifyBody = substr(json_encode($h + array('webhook_id' => $webhookId), JSON_UNESCAPED_SLASHES), 0, -1) . ',"webhook_event":' . $body . '}';
	list($status, $r) = skst_http('POST', skst_paypal_base() . 'v1/notifications/verify-webhook-signature',
		array('Authorization: Bearer ' . $token, 'Content-Type: application/json'), $verifyBody);
	if ($status === 0 || $status >= 500)
		return 503;
	if ($status !== 200 || ($r['verification_status'] ?? '') !== 'SUCCESS')
		return 400;
	$event = json_decode($body, true);
	$type = $event['event_type'] ?? '';
	$res = $event['resource'] ?? array();
	if ($type === 'PAYMENT.CAPTURE.REFUNDED')
		return skst_paypal_refunded($res);
	if ($type === 'CHECKOUT.ORDER.APPROVED')
		$ref = (string) ($res['id'] ?? '');
	elseif ($type === 'PAYMENT.CAPTURE.COMPLETED')
		$ref = (string) ($res['supplementary_data']['related_ids']['order_id'] ?? '');
	else
		return 204;
	if (!preg_match('/^[A-Z0-9]{5,40}$/D', $ref))
		return 204;
	$o = skst_row('SELECT * FROM {db_prefix}skst_orders WHERE pay_ref = {string:ref} AND pay_method = {string:pp}', array('ref' => $ref, 'pp' => 'paypal'));
	if (!$o || $o['state'] !== 'pending')
		return 204;
	return skst_paypal_sync($o, true) === 'wait' ? 503 : 204;
}

/** The same for PayPal. A refund names its payment only in a link. */
function skst_paypal_refunded($res)
{
	$capture = preg_match('~/captures/([A-Z0-9]{5,40})$~D', skst_paypal_link(is_array($res) ? $res : array(), 'up'), $m) ? $m[1] : '';
	$o = $capture !== '' ? skst_row('SELECT * FROM {db_prefix}skst_orders WHERE capture_ref = {string:ref} AND pay_method = {string:m}', array('ref' => $capture, 'm' => 'paypal')) : array();
	if (!$o || ($res['amount']['currency_code'] ?? '') !== $o['currency'] || !preg_match('/^(\d{1,6})\.(\d{2})$/D', (string) ($res['amount']['value'] ?? ''), $a))
		return 204;
	if ((int) $o['refund_lock'] > time() - 120)
		return 503;
	skst_outside_refund($o, (int) $a[1] * 100 + (int) $a[2], (string) ($res['id'] ?? ''));
	return 204;
}

/** Are the gateway keys test keys? */
function skst_test_mode($gateway)
{
	return $gateway === 'stripe' ? strpos(skst_secret('SKULL_STORE_STRIPE_KEY'), '_test_') !== false : strpos(skst_paypal_base(), 'sandbox') !== false;
}

/** Entry from skull-store-webhook.php. */
function skst_webhook()
{
	loadLanguage('SkullStore');
	$body = (string) file_get_contents('php://input', false, null, 0, 1048577);
	$gateway = isset($_GET['gateway']) && $_GET['gateway'] === 'paypal' ? 'paypal' : 'stripe';
	$status = strlen($body) > 1048576 ? 413 : ($gateway === 'paypal' ? skst_paypal_webhook($body) : skst_stripe_webhook($body));
	while (ob_get_level())
		ob_end_clean();
	http_response_code($status);
	exit;
}
