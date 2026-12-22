<?php
/**
 * AdPro 1.2.0 - Stripe Checkout, PayPal Orders v2, refunds and webhooks.
 * Keys live in Settings.php: ADPRO_STRIPE_KEY, ADPRO_STRIPE_WEBHOOK, ADPRO_PAYPAL_CLIENT, ADPRO_PAYPAL_SECRET,
 * ADPRO_PAYPAL_WEBHOOK, optional ADPRO_PAYPAL_SANDBOX. If the ADPRO_ ones are missing, Skull Store's SKULL_STORE_ keys are used.
 *
 * @package AdPro
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

if (!defined('ADP_STRIPE_VERSION'))
	define('ADP_STRIPE_VERSION', '2024-06-20');

function adp_secret($name)
{
	foreach (array('ADPRO_' . $name, 'SKULL_STORE_' . $name) as $k)
	{
		$v = defined($k) ? (string) constant($k) : (string) getenv($k);
		if ($v !== '')
			return $v;
	}
	return '';
}

/** One HTTPS request: array(status, decoded JSON). $GLOBALS['adp_transport'] can replace it (tests). */
function adp_http($method, $url, $headers, $body = null)
{
	if (isset($GLOBALS['adp_transport']) && is_callable($GLOBALS['adp_transport']))
		return call_user_func($GLOBALS['adp_transport'], $method, $url, $headers, $body);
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

/* ----- gateway-neutral ----- */

function adp_pay($o)
{
	if ((int) $o['member'] !== adp_member() || $o['state'] !== 'pending')
		adp_error('changed');
	if ($o['pay_method'] === 'stripe')
		adp_stripe_pay($o);
	elseif ($o['pay_method'] === 'paypal')
		adp_paypal_pay($o);
	adp_error('changed');
}

function adp_verify($o)
{
	if ($o['state'] !== 'pending')
		return;
	if ($o['pay_method'] === 'stripe')
	{
		$session = $o['stripe_session'];
		if ($session === '' && allowedTo('adpro_manage'))
			$session = adp_in($_POST, 'session_id');
		if (!adp_stripe_enabled() || !preg_match('/^cs_[a-zA-Z0-9_]+$/D', $session))
			adp_error('reconcile');
		list(, $s) = adp_stripe('GET', 'checkout/sessions/' . $session);
		if (!$s || !adp_stripe_bind($o, $s))
			adp_error('gateway_error');
		adp_stripe_apply(adp_order_raw((int) $o['id']), $s, false);
	}
	elseif ($o['pay_method'] === 'paypal' && $o['pay_ref'] !== '')
		adp_paypal_sync($o, false);
}

/** Pending order vs its gateway. With $cancel, unpaid orders are cancelled. Returns paid|cancelled|pending|wait. */
function adp_gateway_sync($o, $cancel)
{
	if ($o['state'] !== 'pending')
		return $o['state'] === 'paid' ? 'paid' : 'cancelled';
	$q = array('verified' => true, 'quiet' => true);
	if (!in_array($o['pay_method'], array('stripe', 'paypal'), true) || !(int) $o['pay_started'])
		return $cancel ? (adp_order_transition($o, 'cancelled', $q) ? 'cancelled' : 'wait') : 'pending';
	if ($o['pay_method'] === 'stripe')
	{
		if (!adp_stripe_enabled())
			return 'wait';
		$s = array();
		if ($o['stripe_session'] !== '')
		{
			list($st, $s) = adp_stripe('GET', 'checkout/sessions/' . $o['stripe_session']);
			if ($st !== 200)
				return 'wait';
		}
		elseif (time() - (int) $o['pay_started'] < 86400 + 600)
		{
			list($st, $s) = adp_stripe_create($o);
			if ($st !== 200)
				return 'wait';
		}
		if ($s)
		{
			if (!adp_stripe_bind($o, $s))
				return 'wait';
			$o = adp_order_raw((int) $o['id']);
			if (($s['payment_status'] ?? '') === 'paid' && ($s['status'] ?? '') === 'complete')
				return adp_stripe_apply($o, $s, true) ? 'paid' : 'wait';
			if (!$cancel)
				return 'pending';
			if (($s['status'] ?? '') === 'open')
			{
				list($st, $s) = adp_stripe('POST', 'checkout/sessions/' . $s['id'] . '/expire', array(), 'adp-exp-' . $s['id']);
				if ($st !== 200 || ($s['status'] ?? '') !== 'expired')
					return 'wait';
			}
			if (($s['status'] ?? '') === 'complete')
				return 'wait';
		}
		elseif (!$cancel)
			return 'pending';
		return adp_order_transition($o, 'cancelled', $q) ? 'cancelled' : 'wait';
	}
	if (!adp_paypal_enabled())
		return 'wait';
	if ($o['pay_ref'] !== '')
	{
		$r = adp_paypal_sync($o, true);
		if ($r === 'paid' || $r === 'wait')
			return $r;
	}
	if (!$cancel)
		return 'pending';
	return adp_order_transition(adp_order_raw((int) $o['id']), 'cancelled', $q) ? 'cancelled' : 'wait';
}

/** Returns the gateway refund id ('' for manual), or false. */
function adp_gateway_refund($o, $amount, $sequence)
{
	$key = 'adp-rf-' . (int) $o['id'] . '-' . $sequence . '-' . $amount;
	if ($o['pay_method'] === 'stripe')
	{
		$intent = $o['capture_ref'];
		if ($intent === '' && $o['stripe_session'] !== '')
		{
			list(, $s) = adp_stripe('GET', 'checkout/sessions/' . $o['stripe_session']);
			$intent = (string) ($s['payment_intent'] ?? '');
		}
		if (!adp_stripe_enabled() || !preg_match('/^pi_[A-Za-z0-9_]+$/D', $intent))
			return false;
		list($st, $r) = adp_stripe('POST', 'refunds', array('payment_intent' => $intent, 'amount' => $amount, 'metadata' => array('adp_order' => (string) $o['id'])), $key);
		return $st === 200 && in_array($r['status'] ?? '', array('succeeded', 'pending'), true) ? (string) $r['id'] : false;
	}
	if ($o['pay_method'] === 'paypal')
	{
		if (!adp_paypal_enabled() || !preg_match('/^[A-Z0-9]{5,40}$/D', $o['capture_ref']))
			return false;
		list($st, $r) = adp_paypal('POST', 'v2/payments/captures/' . $o['capture_ref'] . '/refund', array('amount' => array('value' => adp_decimal($amount), 'currency_code' => $o['currency']), 'custom_id' => 'adp-refund-' . (int) $o['id']), $key);
		return in_array($st, array(200, 201), true) && in_array($r['status'] ?? '', array('COMPLETED', 'PENDING'), true) ? (string) $r['id'] : false;
	}
	return '';
}

/* ----- Stripe ----- */

function adp_stripe_enabled()
{
	return adp_secret('STRIPE_KEY') !== '' && adp_secret('STRIPE_WEBHOOK') !== '';
}
function adp_stripe($method, $path, $params = null, $idem = '')
{
	$h = array('Authorization: Bearer ' . adp_secret('STRIPE_KEY'), 'Stripe-Version: ' . ADP_STRIPE_VERSION);
	if ($idem !== '')
		$h[] = 'Idempotency-Key: ' . $idem;
	if ($params !== null)
		$h[] = 'Content-Type: application/x-www-form-urlencoded';
	return adp_http($method, 'https://api.stripe.com/v1/' . $path, $h, $params !== null ? http_build_query($params, '', '&') : null);
}
function adp_stripe_create($o)
{
	global $scripturl;
	$back = $scripturl . '?action=adpro;sa=order;id=' . (int) $o['id'];
	return adp_stripe('POST', 'checkout/sessions', array(
		'mode' => 'payment', 'payment_method_types' => array('card'), 'success_url' => $back, 'cancel_url' => $back,
		'client_reference_id' => (string) $o['id'], 'customer_email' => filter_var($o['email'], FILTER_VALIDATE_EMAIL) ? $o['email'] : null,
		'metadata' => array('adp_ticket' => $o['ticket']), 'payment_intent_data' => array('metadata' => array('adp_order' => (string) $o['id'])),
		'line_items' => array(array('quantity' => 1, 'price_data' => array('currency' => strtolower($o['currency']), 'unit_amount' => (int) $o['amount'],
			'product_data' => array('name' => 'Advertising order #' . (int) $o['id'])))),
	), 'adp-' . $o['ticket'] . '-' . (int) $o['pay_attempt']);
}
function adp_stripe_bind($o, $s)
{
	$ok = isset($s['object'], $s['id'], $s['mode'], $s['amount_total'], $s['currency'], $s['metadata']['adp_ticket'], $s['client_reference_id'])
		&& $s['object'] === 'checkout.session' && $s['mode'] === 'payment' && $o['pay_method'] === 'stripe'
		&& preg_match('/^cs_[a-zA-Z0-9_]+$/D', $s['id']) && ($o['stripe_session'] === '' || $o['stripe_session'] === $s['id'])
		&& hash_equals($o['ticket'], (string) $s['metadata']['adp_ticket']) && (string) $o['id'] === (string) $s['client_reference_id']
		&& (int) $o['amount'] === (int) $s['amount_total'] && strtolower($o['currency']) === $s['currency'];
	if (!$ok)
		return false;
	adp_query('UPDATE {db_prefix}adp_orders SET stripe_session = {string:s} WHERE id = {int:id} AND pay_started > 0 AND stripe_session = {string:blank}', array('s' => $s['id'], 'id' => (int) $o['id'], 'blank' => ''));
	$f = adp_order_raw((int) $o['id']);
	return $f && $f['stripe_session'] === $s['id'];
}
function adp_stripe_pay($o)
{
	if (!adp_stripe_enabled())
		adp_error('changed');
	if (!(int) $o['pay_started'])
	{
		adp_query('UPDATE {db_prefix}adp_orders SET pay_started = {int:now} WHERE id = {int:id} AND pay_started = 0 AND state = {string:p}', array('now' => time(), 'id' => (int) $o['id'], 'p' => 'pending'));
		$o = adp_order_raw((int) $o['id']);
	}
	if ($o['stripe_session'] !== '')
		list($st, $s) = adp_stripe('GET', 'checkout/sessions/' . $o['stripe_session']);
	else
	{
		if (time() - (int) $o['pay_started'] >= 23 * 3600)
			adp_error('reconcile');
		list($st, $s) = adp_stripe_create($o);
		if ($st >= 400 && $st !== 409 && $st !== 429)
			adp_query('UPDATE {db_prefix}adp_orders SET pay_attempt = pay_attempt + 1 WHERE id = {int:id}', array('id' => (int) $o['id']));
	}
	if ($st !== 200 || !$s || !adp_stripe_bind($o, $s))
		adp_error('gateway_error');
	if (($s['status'] ?? '') === 'open' && !empty($s['url']) && parse_url($s['url'], PHP_URL_SCHEME) === 'https' && parse_url($s['url'], PHP_URL_HOST) === 'checkout.stripe.com')
	{
		header('Location: ' . $s['url'], true, 303);
		exit;
	}
	adp_stripe_apply(adp_order_raw((int) $o['id']), $s, false);
	adp_go('order', $o['id']);
}
function adp_stripe_apply($o, $s, $quiet)
{
	if ($o['state'] !== 'pending')
		return true;
	$opts = array('verified' => true, 'quiet' => $quiet, 'capture_ref' => is_string($s['payment_intent'] ?? null) ? $s['payment_intent'] : '');
	if (($s['payment_status'] ?? '') === 'paid' && ($s['status'] ?? '') === 'complete')
		return adp_order_transition($o, 'paid', $opts);
	if (($s['status'] ?? '') === 'expired' && ($s['payment_status'] ?? '') === 'unpaid')
		return adp_order_transition($o, 'cancelled', $opts);
	return true;
}
function adp_stripe_sig_ok($body, $header, $secret, $now)
{
	$t = '';
	$sigs = array();
	foreach (explode(',', $header) as $f)
	{
		$p = explode('=', trim($f), 2);
		if (count($p) === 2 && $p[0] === 't')
			$t = $p[1];
		elseif (count($p) === 2 && $p[0] === 'v1')
			$sigs[] = $p[1];
	}
	if ($secret === '' || !preg_match('/^[0-9]{1,12}$/D', $t) || abs($now - (int) $t) > 300)
		return false;
	$exp = hash_hmac('sha256', $t . '.' . $body, $secret);
	foreach ($sigs as $sig)
		if (hash_equals($exp, $sig))
			return true;
	return false;
}
function adp_stripe_webhook($body)
{
	if (!adp_stripe_sig_ok($body, $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '', adp_secret('STRIPE_WEBHOOK'), time()))
		return 400;
	$e = json_decode($body, true);
	$s = $e['data']['object'] ?? array();
	if (($e['type'] ?? '') === 'charge.refunded')
		return adp_stripe_refunded((string) (is_string($s['payment_intent'] ?? null) ? $s['payment_intent'] : ''));
	if (!in_array($e['type'] ?? '', array('checkout.session.completed', 'checkout.session.expired'), true))
		return 204;
	// Skull Store shares the Stripe account: its sessions carry skst_ticket, not adp_ticket.
	if (!isset($s['metadata']['adp_ticket']))
		return 204;
	$o = adp_row('SELECT * FROM {db_prefix}adp_orders WHERE ticket = {string:t}', array('t' => (string) $s['metadata']['adp_ticket']));
	if (!$o || $o['state'] !== 'pending')
		return 204;
	if (!adp_stripe_bind($o, $s))
	{
		log_error('AdPro: Stripe webhook session did not match order #' . (int) $o['id'], 'general');
		return 204;
	}
	adp_stripe_apply(adp_order_raw((int) $o['id']), $s, true);
	return 204;
}

/** A refund at Stripe, from here or from Stripe's own dashboard: write down the ones we don't have. */
function adp_stripe_refunded($intent)
{
	if (!preg_match('/^pi_[A-Za-z0-9_]+$/D', $intent))
		return 204;
	$o = adp_row('SELECT * FROM {db_prefix}adp_orders WHERE capture_ref = {string:ref} AND pay_method = {string:m}', array('ref' => $intent, 'm' => 'stripe'));
	if (!$o)
		return 204;
	// Staff are making one right now. Stripe sends this again later, when it has been written down.
	if ((int) $o['refund_lock'] > time() - 120)
		return 503;
	list($st, $list) = adp_stripe('GET', 'refunds?limit=100&payment_intent=' . rawurlencode($intent));
	if ($st !== 200)
		return 503;
	foreach (array_reverse((array) ($list['data'] ?? array())) as $r)
		if (is_array($r) && in_array($r['status'] ?? '', array('succeeded', 'pending'), true) && ($r['payment_intent'] ?? '') === $intent)
			adp_outside_refund($o, (int) ($r['amount'] ?? 0), (string) ($r['id'] ?? ''));
	return 204;
}
/** The same for PayPal. A refund names its payment only in a link. */
function adp_paypal_refunded($res)
{
	$capture = '';
	foreach ((array) ($res['links'] ?? array()) as $l)
		if (($l['rel'] ?? '') === 'up' && preg_match('~/captures/([A-Z0-9]{5,40})$~D', (string) ($l['href'] ?? ''), $m))
			$capture = $m[1];
	$o = $capture !== '' ? adp_row('SELECT * FROM {db_prefix}adp_orders WHERE capture_ref = {string:ref} AND pay_method = {string:m}', array('ref' => $capture, 'm' => 'paypal')) : array();
	if (!$o || ($res['amount']['currency_code'] ?? '') !== $o['currency'] || !preg_match('/^(\d{1,6})\.(\d{2})$/D', (string) ($res['amount']['value'] ?? ''), $a))
		return 204;
	if ((int) $o['refund_lock'] > time() - 120)
		return 503;
	adp_outside_refund($o, (int) $a[1] * 100 + (int) $a[2], (string) ($res['id'] ?? ''));
	return 204;
}
/** A refund the forum hears about from the gateway. */
function adp_outside_refund($o, $amount, $ref)
{
	global $txt;
	$o = adp_order_raw((int) $o['id']);
	if ($amount < 1 || $ref === '' || strlen($ref) > 160)
		return;
	if (!adp_record_refund($o, $amount, $ref, $txt['adp_refund_outside'], 0) && $o['state'] !== 'refunded')
		log_error('AdPro: a refund of ' . adp_decimal($amount) . ' (' . $ref . ') does not fit order #' . (int) $o['id'], 'general');
}

/* ----- PayPal ----- */

function adp_paypal_enabled()
{
	return adp_secret('PAYPAL_CLIENT') !== '' && adp_secret('PAYPAL_SECRET') !== '';
}
function adp_paypal_base()
{
	$sb = adp_secret('PAYPAL_SANDBOX');
	return $sb !== '' && $sb !== '0' ? 'https://api-m.sandbox.paypal.com/' : 'https://api-m.paypal.com/';
}
function adp_paypal_token()
{
	static $token = '';
	if ($token !== '')
		return $token;
	$c = cache_get_data('adp_pp_token', 3600);
	if (is_string($c) && $c !== '')
		return $token = $c;
	list($st, $r) = adp_http('POST', adp_paypal_base() . 'v1/oauth2/token',
		array('Authorization: Basic ' . base64_encode(adp_secret('PAYPAL_CLIENT') . ':' . adp_secret('PAYPAL_SECRET')), 'Content-Type: application/x-www-form-urlencoded'), 'grant_type=client_credentials');
	if ($st !== 200 || empty($r['access_token']))
		return '';
	$token = (string) $r['access_token'];
	cache_put_data('adp_pp_token', $token, max(60, (int) ($r['expires_in'] ?? 600) - 120));
	return $token;
}
function adp_paypal($method, $path, $body = null, $rid = '')
{
	$t = adp_paypal_token();
	if ($t === '')
		return array(0, array());
	$h = array('Authorization: Bearer ' . $t, 'Content-Type: application/json', 'Prefer: return=representation');
	if ($rid !== '')
		$h[] = 'PayPal-Request-Id: ' . $rid;
	return adp_http($method, adp_paypal_base() . $path, $h, $body !== null ? json_encode($body, JSON_UNESCAPED_SLASHES) : null);
}
function adp_paypal_match($o, $pp)
{
	$u = $pp['purchase_units'][0] ?? array();
	return preg_match('/^[A-Z0-9]{5,40}$/D', (string) ($pp['id'] ?? '')) && ($o['pay_ref'] === '' || $o['pay_ref'] === $pp['id'])
		&& hash_equals($o['ticket'], (string) ($u['custom_id'] ?? '')) && (string) ($u['reference_id'] ?? '') === 'adp-' . (int) $o['id']
		&& ($u['amount']['currency_code'] ?? '') === $o['currency'] && ($u['amount']['value'] ?? '') === adp_decimal((int) $o['amount']);
}
function adp_paypal_pay($o)
{
	global $scripturl;
	if (!adp_paypal_enabled())
		adp_error('changed');
	if (!(int) $o['pay_started'])
	{
		adp_query('UPDATE {db_prefix}adp_orders SET pay_started = {int:now} WHERE id = {int:id} AND pay_started = 0 AND state = {string:p}', array('now' => time(), 'id' => (int) $o['id'], 'p' => 'pending'));
		$o = adp_order_raw((int) $o['id']);
	}
	$pp = array();
	if ($o['pay_ref'] !== '')
	{
		list($st, $pp) = adp_paypal('GET', 'v2/checkout/orders/' . $o['pay_ref']);
		if ($st === 200 && in_array($pp['status'] ?? '', array('APPROVED', 'COMPLETED'), true))
		{
			adp_paypal_sync($o, false);
			adp_go('order', $o['id']);
		}
		// PayPal forgets an order that nobody approved after a few hours. Start another one.
		if ($st === 404 || ($pp['status'] ?? '') === 'VOIDED')
		{
			adp_query('UPDATE {db_prefix}adp_orders SET pay_ref = {string:b}, pay_attempt = pay_attempt + 1 WHERE id = {int:id} AND pay_ref = {string:r} AND state = {string:p}',
				array('b' => '', 'id' => (int) $o['id'], 'r' => $o['pay_ref'], 'p' => 'pending'));
			$o = adp_order_raw((int) $o['id']);
			if ($o['state'] !== 'pending')
				adp_error('changed');
		}
	}
	if ($o['pay_ref'] === '')
	{
		list($st, $pp) = adp_paypal('POST', 'v2/checkout/orders', array(
			'intent' => 'CAPTURE',
			'purchase_units' => array(array('reference_id' => 'adp-' . (int) $o['id'], 'custom_id' => $o['ticket'], 'description' => 'Advertising order #' . (int) $o['id'],
				'amount' => array('currency_code' => $o['currency'], 'value' => adp_decimal((int) $o['amount'])))),
			'application_context' => array('return_url' => $scripturl . '?action=adpro;sa=paypal_return;id=' . (int) $o['id'], 'cancel_url' => $scripturl . '?action=adpro;sa=order;id=' . (int) $o['id'],
				'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING'),
		), 'adp-' . $o['ticket'] . '-' . (int) $o['pay_attempt']);
		if ($st >= 400)
			adp_query('UPDATE {db_prefix}adp_orders SET pay_attempt = pay_attempt + 1 WHERE id = {int:id}', array('id' => (int) $o['id']));
		if (!in_array($st, array(200, 201), true) || !adp_paypal_match($o, $pp))
			adp_error('gateway_error');
		adp_query('UPDATE {db_prefix}adp_orders SET pay_ref = {string:r} WHERE id = {int:id} AND pay_ref = {string:b}', array('r' => $pp['id'], 'id' => (int) $o['id'], 'b' => ''));
		if (adp_order_raw((int) $o['id'])['pay_ref'] !== $pp['id'])
			adp_error('gateway_error');
	}
	$url = '';
	foreach ((array) ($pp['links'] ?? array()) as $l)
		if (in_array($l['rel'] ?? '', array('payer-action', 'approve'), true) && is_string($l['href'] ?? null))
			$url = $l['href'];
	if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https' || !preg_match('/(^|\.)paypal\.com$/D', (string) parse_url($url, PHP_URL_HOST)))
		adp_error('gateway_error');
	header('Location: ' . $url, true, 303);
	exit;
}
function adp_paypal_return($o)
{
	if ((int) $o['member'] !== adp_member() || $o['pay_method'] !== 'paypal' || $o['pay_ref'] === '' || adp_get('token') !== $o['pay_ref'])
		adp_error('changed');
	if ($o['state'] === 'pending')
		adp_paypal_sync($o, false);
	adp_go('order', $o['id']);
}
/** Returns paid|pending|wait|unpaid. Trusts only PayPal's API. */
function adp_paypal_sync($o, $quiet)
{
	list($st, $pp) = adp_paypal('GET', 'v2/checkout/orders/' . $o['pay_ref']);
	if ($st === 404)
		return 'unpaid';
	if ($st !== 200 || !adp_paypal_match($o, $pp))
	{
		if ($quiet)
			return 'wait';
		adp_error('gateway_error');
	}
	if (($pp['status'] ?? '') === 'APPROVED')
	{
		list($st, $cap) = adp_paypal('POST', 'v2/checkout/orders/' . $o['pay_ref'] . '/capture', new stdClass(), 'adp-cap-' . $o['ticket']);
		if (in_array($st, array(200, 201), true))
			$pp = $cap;
		else
		{
			list($st, $pp) = adp_paypal('GET', 'v2/checkout/orders/' . $o['pay_ref']);
			if ($st !== 200 || ($pp['status'] ?? '') !== 'COMPLETED')
			{
				if ($quiet)
					return 'wait';
				adp_error('gateway_error');
			}
		}
	}
	if (($pp['status'] ?? '') !== 'COMPLETED')
		return in_array($pp['status'] ?? '', array('CREATED', 'SAVED', 'PAYER_ACTION_REQUIRED', 'VOIDED'), true) ? 'unpaid' : 'pending';
	$cap = $pp['purchase_units'][0]['payments']['captures'][0] ?? array();
	if (($cap['status'] ?? '') !== 'COMPLETED' || ($cap['amount']['value'] ?? '') !== adp_decimal((int) $o['amount']) || ($cap['amount']['currency_code'] ?? '') !== $o['currency']
		|| !preg_match('/^[A-Z0-9]{5,40}$/D', (string) ($cap['id'] ?? '')))
	{
		if ($quiet)
			return 'wait';
		adp_error('gateway_error');
	}
	$fresh = adp_order_raw((int) $o['id']);
	if ($fresh['state'] === 'pending')
		adp_order_transition($fresh, 'paid', array('verified' => true, 'quiet' => true, 'capture_ref' => $cap['id']));
	return 'paid';
}
function adp_paypal_webhook($body)
{
	$wid = adp_secret('PAYPAL_WEBHOOK');
	if (!adp_paypal_enabled() || $wid === '' || json_decode($body) === null)
		return 400;
	$h = array();
	foreach (array('auth_algo' => 'HTTP_PAYPAL_AUTH_ALGO', 'cert_url' => 'HTTP_PAYPAL_CERT_URL', 'transmission_id' => 'HTTP_PAYPAL_TRANSMISSION_ID',
		'transmission_sig' => 'HTTP_PAYPAL_TRANSMISSION_SIG', 'transmission_time' => 'HTTP_PAYPAL_TRANSMISSION_TIME') as $k => $srv)
	{
		if (empty($_SERVER[$srv]) || strlen($_SERVER[$srv]) > 2048)
			return 400;
		$h[$k] = (string) $_SERVER[$srv];
	}
	$t = adp_paypal_token();
	if ($t === '')
		return 503;
	$vb = substr(json_encode($h + array('webhook_id' => $wid), JSON_UNESCAPED_SLASHES), 0, -1) . ',"webhook_event":' . $body . '}';
	list($st, $r) = adp_http('POST', adp_paypal_base() . 'v1/notifications/verify-webhook-signature', array('Authorization: Bearer ' . $t, 'Content-Type: application/json'), $vb);
	if ($st === 0 || $st >= 500)
		return 503;
	if ($st !== 200 || ($r['verification_status'] ?? '') !== 'SUCCESS')
		return 400;
	$e = json_decode($body, true);
	$res = $e['resource'] ?? array();
	$type = $e['event_type'] ?? '';
	if ($type === 'PAYMENT.CAPTURE.REFUNDED')
		return adp_paypal_refunded(is_array($res) ? $res : array());
	$ref = $type === 'CHECKOUT.ORDER.APPROVED' ? (string) ($res['id'] ?? '') : ($type === 'PAYMENT.CAPTURE.COMPLETED' ? (string) ($res['supplementary_data']['related_ids']['order_id'] ?? '') : '');
	if (!preg_match('/^[A-Z0-9]{5,40}$/D', $ref))
		return 204;
	$o = adp_row('SELECT * FROM {db_prefix}adp_orders WHERE pay_ref = {string:r} AND pay_method = {string:pp}', array('r' => $ref, 'pp' => 'paypal'));
	if (!$o || $o['state'] !== 'pending')
		return 204;
	return adp_paypal_sync($o, true) === 'wait' ? 503 : 204;
}

function adp_webhook()
{
	loadLanguage('AdPro');
	$body = (string) file_get_contents('php://input', false, null, 0, 1048577);
	$gw = isset($_GET['gateway']) && $_GET['gateway'] === 'paypal' ? 'paypal' : 'stripe';
	$status = strlen($body) > 1048576 ? 413 : ($gw === 'paypal' ? adp_paypal_webhook($body) : adp_stripe_webhook($body));
	while (ob_get_level())
		ob_end_clean();
	http_response_code($status);
	exit;
}

/* ----- staff money actions ----- */

/** Refund part or all. $seen is what the page showed as refunded so far, so sending the form twice refunds once. */
function adp_refund($o, $amount, $note, $seen)
{
	isAllowedTo('adpro_manage');
	if ($o['state'] !== 'paid' || $amount < 1 || $amount > (int) $o['amount'] - (int) $o['refunded'] || !adp_fits($note, 255, 255))
		adp_error('refund_error');
	// One at a time. The lock lets go by itself after two minutes, in case this request never finishes.
	adp_query('UPDATE {db_prefix}adp_orders SET refund_lock = {int:now} WHERE id = {int:id} AND refunded = {int:seen} AND refund_lock < {int:stale}',
		array('now' => time(), 'id' => (int) $o['id'], 'seen' => $seen, 'stale' => time() - 120));
	if (!adp_affected())
		adp_error('refund_seen');
	$n = adp_row('SELECT COUNT(*) AS n FROM {db_prefix}adp_refunds WHERE order_id = {int:id}', array('id' => (int) $o['id']));
	$ref = adp_gateway_refund($o, $amount, (int) $n['n'] + 1);
	$done = $ref !== false && adp_record_refund($o, $amount, (string) $ref, $note, adp_member());
	adp_query('UPDATE {db_prefix}adp_orders SET refund_lock = 0 WHERE id = {int:id}', array('id' => (int) $o['id']));
	if (!$done)
		adp_error($ref === false ? 'refund_gateway' : 'changed');
}

/**
 * Writes down a refund that has been made, here or at the gateway, once. A full refund stops the campaign; a fully refunded
 * renewal takes back only what the renewal added.
 */
function adp_record_refund($o, $amount, $ref, $note, $member)
{
	global $smcFunc;
	if ($ref !== '' && adp_row('SELECT id FROM {db_prefix}adp_refunds WHERE order_id = {int:id} AND gateway_ref = {string:ref}', array('id' => (int) $o['id'], 'ref' => $ref)))
		return true;
	$smcFunc['db_transaction']('begin');
	// "state" comes first: MySQL uses the new value of a column in what follows.
	adp_query('UPDATE {db_prefix}adp_orders SET state = CASE WHEN refunded + {int:a} >= amount THEN {string:r} ELSE state END, refunded = refunded + {int:a}
		WHERE id = {int:id} AND state = {string:paid} AND refunded + {int:a} <= amount', array('a' => $amount, 'r' => 'refunded', 'id' => (int) $o['id'], 'paid' => 'paid'));
	if (!adp_affected())
	{
		$smcFunc['db_transaction']('rollback');
		return false;
	}
	adp_insert('refunds', array('order_id' => (int) $o['id'], 'amount' => $amount, 'stamp' => time(), 'member' => $member, 'gateway_ref' => $ref, 'note' => $note));
	$f = adp_order_raw((int) $o['id']);
	$c = $f['state'] === 'refunded' ? adp_campaign((int) $o['campaign_id']) : array();
	if ($c && $o['kind'] === 'new')
		adp_update('campaigns', (int) $c['id'], array('state' => 'cancelled'));
	elseif ($c)
	{
		$qty = (int) (adp_package((int) $o['package_id'])['quantity'] ?? 0);
		if ($c['billing'] === 'days' && (int) $c['ends'])
			adp_update('campaigns', (int) $c['id'], array('ends' => max(min(time(), (int) $c['ends']), (int) $c['ends'] - $qty * 86400)));
		elseif (in_array($c['billing'], array('impressions', 'clicks'), true))
			adp_update('campaigns', (int) $c['id'], array('quota' => max(1, (int) $c['quota'] - $qty)));
	}
	$smcFunc['db_transaction']('commit');
	adp_flush_cache();
	if ($c && $o['kind'] !== 'new')
		adp_check_bought(array((int) $c['id']));
	adp_on_event('order_refunded', $f);
	return true;
}

/** Staff: an unpaid order becomes complimentary. The list price is kept in the note. */
function adp_make_comp($o, $reason)
{
	global $modSettings;
	isAllowedTo('adpro_manage');
	if ($o['state'] !== 'pending' || $reason === '' || !adp_fits($reason, 200, 200))
		adp_error('comp_reason_error');
	if ((int) $o['pay_started'] && in_array($o['pay_method'], array('stripe', 'paypal'), true))
	{
		// Never turn a payment in progress into a freebie without checking it first.
		$r = adp_gateway_sync($o, false);
		if ($r !== 'pending')
			adp_error($r === 'paid' ? 'already_paid' : 'gateway_wait');
		// An open Stripe Checkout could still be paid after this; close it first, so the advertiser can't be charged for a free order.
		// (PayPal needs our capture call to take money, and that no longer matches a 0 order.)
		if ($o['pay_method'] === 'stripe' && $o['stripe_session'] !== '')
		{
			list($st, $s) = adp_stripe('POST', 'checkout/sessions/' . $o['stripe_session'] . '/expire', array(), 'adp-exp-' . $o['stripe_session']);
			if ($st !== 200 || ($s['status'] ?? '') !== 'expired')
			{
				list($st, $s) = adp_stripe('GET', 'checkout/sessions/' . $o['stripe_session']);
				if ($st !== 200 || ($s['status'] ?? '') !== 'expired')
					adp_error(($s['status'] ?? '') === 'complete' ? 'already_paid' : 'gateway_wait');
			}
		}
	}
	adp_query('UPDATE {db_prefix}adp_orders SET pay_method = {string:comp}, note = {string:note}, amount = 0, pay_started = 0, discount = 0, coupon_id = 0 WHERE id = {int:id} AND state = {string:p}',
		array('comp' => 'comp', 'note' => sprintf('%s (%s %s)', $reason, $o['currency'], adp_decimal((int) ($o['list_price'] ?: $o['amount']))), 'id' => (int) $o['id'], 'p' => 'pending'));
	if (adp_affected())
		adp_coupon_release($o);
	adp_query('UPDATE {db_prefix}adp_campaigns SET comp = 1, comp_reason = {string:r}, comp_by = {int:by} WHERE id = {int:id}', array('r' => $reason, 'by' => adp_member(), 'id' => (int) $o['campaign_id']));
	adp_order_transition(adp_order_raw((int) $o['id']), 'paid', array('verified' => true));
}
