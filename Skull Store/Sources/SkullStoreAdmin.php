<?php
/**
 * Skull Store 1.2.0 - Admin > Configuration > Skull Store.
 * Settings, categories, coupons, shipping zones and sales reports with CSV export.
 *
 * @package Skull Store
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

function skst_admin()
{
	global $context, $txt, $scripturl;
	require_once __DIR__ . '/SkullStoreCore.php';
	skst_load_common();
	loadTemplate('SkullStoreAdmin');
	loadCSSFile('skullstore.css', array('minimize' => true), 'skst_css');
	$subs = array(
		'settings' => array('skst_admin_settings_page', 'admin_forum'),
		'categories' => array('skst_admin_categories', 'skst_manage'),
		'coupons' => array('skst_admin_coupons', 'skst_manage'),
		'shipping' => array('skst_admin_shipping', 'skst_manage'),
		'reports' => array('skst_admin_reports', 'skst_manage'),
	);
	$sa = isset($_GET['sa'], $subs[$_GET['sa']]) ? $_GET['sa'] : (allowedTo('admin_forum') ? 'settings' : 'categories');
	isAllowedTo($subs[$sa][1]);
	$context['page_title'] = $txt['skst_name'];
	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['skst_name'],
		'description' => sprintf($txt['skst_admin_desc'], $scripturl . '?action=skullstore;sa=manage', $scripturl . '?action=skullstore;sa=queue'),
		'tabs' => array('settings' => array(), 'categories' => array(), 'coupons' => array(), 'shipping' => array(), 'reports' => array()),
	);
	$context['skst_admin_url'] = $scripturl . '?action=admin;area=skullstore;sa=' . $sa;
	call_user_func($subs[$sa][0]);
}

function skst_admin_settings_page($return_config = false)
{
	global $context, $txt, $scripturl, $sourcedir;
	require_once $sourcedir . '/ManageServer.php';
	$currencies = array_combine(skst_currencies(), skst_currencies());
	$config_vars = array(
		array('title', 'skst_settings_shop'),
		array('text', 'skst_shop_name', 'size' => 30, 'subtext' => $txt['skst_shop_name_sub']),
		array('select', 'skst_currency', $currencies),
		array('check', 'skst_pickup'),
		array('int', 'skst_low', 'min' => 0, 'max' => 9999),
		array('int', 'skst_expire_days', 'min' => 0, 'max' => 365, 'subtext' => $txt['skst_expire_days_sub']),
		array('check', 'skst_manual', 'subtext' => $txt['skst_manual_sub']),
		array('large_text', 'skst_instructions'),
		array('large_text', 'skst_terms', 'subtext' => $txt['skst_terms_sub']),
		array('check', 'skst_bbc'),
		array('large_text', 'skst_shop_address', 'subtext' => $txt['skst_shop_address_sub']),
		array('title', 'skst_settings_tax'),
		array('check', 'skst_tax_enable'),
		array('check', 'skst_tax_inclusive'),
		array('float', 'skst_tax_rate', 'step' => 0.01, 'min' => 0, 'max' => 100),
		array('check', 'skst_tax_shipping'),
		array('text', 'skst_tax_label', 'size' => 12),
		array('text', 'skst_tax_number', 'size' => 30),
		array('title', 'skst_settings_files'),
		array('text', 'skst_storage', 'size' => 60, 'subtext' => $txt['skst_storage_sub']),
		array('int', 'skst_max_upload', 'min' => 1, 'max' => 2048, 'postinput' => 'MB', 'subtext' => sprintf($txt['skst_max_upload_sub'], ini_get('upload_max_filesize'), ini_get('post_max_size'))),
		array('title', 'skst_settings_people'),
		array('check', 'skst_reviews'),
		array('check', 'skst_reviews_approve'),
		array('check', 'skst_email_buyer'),
		array('check', 'skst_email_staff'),
		array('check', 'skst_alert_staff'),
	);
	if ($return_config)
		return $config_vars;
	$context['post_url'] = $scripturl . '?action=admin;area=skullstore;sa=settings;save';
	$context['settings_title'] = $txt['skst_admin_settings'];
	$context['settings_insert_above'] = skst_admin_gateway_note();
	if (isset($_GET['save']))
	{
		checkSession();
		$dir = rtrim(skst_input($_POST, 'skst_storage'), '/\\');
		if ($dir !== '' && (!is_dir($dir) || !is_writable($dir)))
			fatal_lang_error('skst_storage_error', false);
		saveDBSettings($config_vars);
		redirectexit('action=admin;area=skullstore;sa=settings');
	}
	prepareDBSettingContext($config_vars);
	$context['sub_template'] = 'show_settings';
}

function skst_admin_gateway_note()
{
	global $txt, $boardurl;
	$s = skst_stripe_enabled();
	$p = skst_paypal_enabled();
	return '<div class="information"><strong>' . $txt['skst_gateways'] . '</strong><br>'
		. 'Stripe: ' . ($s ? $txt['skst_' . (skst_test_mode('stripe') ? 'test_mode' : 'on')] : $txt['skst_off']) . ' &middot; <code>' . skst_h($boardurl . '/skull-store-webhook.php') . '</code><br>'
		. 'PayPal: ' . ($p ? $txt['skst_' . (skst_test_mode('paypal') ? 'test_mode' : 'on')] : $txt['skst_off']) . ' &middot; <code>' . skst_h($boardurl . '/skull-store-webhook.php?gateway=paypal') . '</code><br>'
		. '<span class="smalltext">' . $txt['skst_gateways_help'] . '</span></div>';
}

/* ----- Categories ----- */

function skst_admin_categories()
{
	global $context;
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession();
		$id = (int) skst_input($_POST, 'id');
		if (isset($_POST['delete']) && $id)
		{
			skst_query('DELETE FROM {db_prefix}skst_categories WHERE id = {int:id}', array('id' => $id));
			skst_query('UPDATE {db_prefix}skst_products SET category_id = 0, category = {string:blank} WHERE category_id = {int:id}', array('id' => $id, 'blank' => ''));
		}
		else
		{
			$name = skst_input($_POST, 'name');
			$desc = skst_input($_POST, 'description');
			if ($name === '' || skst_len($name) > 80 || skst_len($desc) > 2000)
				skst_error('invalid');
			$data = array('name' => $name, 'description' => $desc, 'sort' => (int) skst_input($_POST, 'sort'));
			if ($id)
			{
				skst_query('UPDATE {db_prefix}skst_categories SET name = {string:name}, description = {string:description}, sort = {int:sort} WHERE id = {int:id}', $data + array('id' => $id));
				skst_query('UPDATE {db_prefix}skst_products SET category = {string:name} WHERE category_id = {int:id}', array('name' => $name, 'id' => $id));
			}
			else
				skst_insert('categories', $data);
		}
		redirectexit('action=admin;area=skullstore;sa=categories');
	}
	$counts = array();
	foreach (skst_rows('SELECT category_id, COUNT(*) AS n FROM {db_prefix}skst_products GROUP BY category_id') as $r)
		$counts[(int) $r['category_id']] = (int) $r['n'];
	$context['skst_rows'] = skst_rows('SELECT * FROM {db_prefix}skst_categories ORDER BY sort, name');
	foreach ($context['skst_rows'] as $i => $c)
		$context['skst_rows'][$i]['products'] = $counts[(int) $c['id']] ?? 0;
	$context['sub_template'] = 'skst_admin_categories';
}

/* ----- Coupons ----- */

function skst_admin_coupons()
{
	global $context;
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession();
		$id = (int) skst_input($_POST, 'id');
		if (isset($_POST['delete']) && $id)
			skst_query('UPDATE {db_prefix}skst_coupons SET active = 0 WHERE id = {int:id}', array('id' => $id));
		else
		{
			$code = strtoupper(skst_input($_POST, 'code'));
			$kind = skst_input($_POST, 'kind') === 'fixed' ? 'fixed' : 'percent';
			if (!preg_match('/^[A-Z0-9_-]{2,40}$/D', $code))
				skst_error('coupon_code');
			$raw = skst_input($_POST, 'value');
			if ($kind === 'percent' && !preg_match('/^[0-9]{1,3}$/D', $raw))
				skst_error('invalid');
			$value = $kind === 'fixed' ? skst_amount($raw) : (int) $raw;
			if ($value < 1 || ($kind === 'percent' && $value > 100))
				skst_error('invalid');
			$products = implode(',', skst_csv_ints(skst_input($_POST, 'products')));
			$cats = array();
			foreach ((array) ($_POST['categories'] ?? array()) as $c)
				if (is_scalar($c))
					$cats[] = (int) $c;
			$cats = implode(',', array_filter(array_unique($cats)));
			if (strlen($products) > 255 || strlen($cats) > 255)
				skst_error('invalid');
			$data = array('code' => $code, 'kind' => $kind, 'value' => $value, 'min_spend' => skst_amount(skst_input($_POST, 'min_spend'), 0),
				'max_uses' => max(0, (int) skst_input($_POST, 'max_uses')), 'per_member' => max(0, (int) skst_input($_POST, 'per_member')),
				'starts' => skst_admin_date(skst_input($_POST, 'starts'), false), 'expires' => skst_admin_date(skst_input($_POST, 'expires'), true),
				'products' => $products, 'categories' => $cats, 'active' => (int) isset($_POST['active']));
			$clash = skst_row('SELECT id FROM {db_prefix}skst_coupons WHERE code = {string:code} AND id != {int:id}', array('code' => $code, 'id' => $id));
			if ($clash)
				skst_error('coupon_exists');
			if ($id)
			{
				$sets = array();
				foreach ($data as $k => $v)
					$sets[] = $k . ' = {' . (is_int($v) ? 'int' : 'string') . ':' . $k . '}';
				skst_query('UPDATE {db_prefix}skst_coupons SET ' . implode(', ', $sets) . ' WHERE id = {int:id}', $data + array('id' => $id));
			}
			else
				skst_insert('coupons', $data + array('uses' => 0));
		}
		redirectexit('action=admin;area=skullstore;sa=coupons');
	}
	$context['skst_rows'] = skst_rows('SELECT * FROM {db_prefix}skst_coupons ORDER BY active DESC, id DESC LIMIT 200');
	$context['skst_edit'] = isset($_GET['edit']) ? skst_row('SELECT * FROM {db_prefix}skst_coupons WHERE id = {int:id}', array('id' => (int) $_GET['edit'])) : array();
	$context['skst_categories'] = skst_categories();
	$context['skst_currency'] = $GLOBALS['modSettings']['skst_currency'] ?? 'GBP';
	$context['sub_template'] = 'skst_admin_coupons';
}

/** "YYYY-MM-DD" to a UTC timestamp (start or end of that day); blank is 0. */
function skst_admin_date($s, $endOfDay)
{
	if ($s === '')
		return 0;
	if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $s, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]))
		skst_error('invalid');
	return gmmktime($endOfDay ? 23 : 0, $endOfDay ? 59 : 0, $endOfDay ? 59 : 0, (int) $m[2], (int) $m[3], (int) $m[1]);
}

/* ----- Shipping zones ----- */

function skst_admin_shipping()
{
	global $context;
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession();
		foreach ((array) ($_POST['zone'] ?? array()) as $key => $row)
		{
			if (!is_array($row))
				continue;
			$isNew = strpos((string) $key, 'new') === 0;
			$name = skst_input($row, 'name');
			if (!$isNew && isset($row['delete']))
			{
				skst_query('DELETE FROM {db_prefix}skst_zones WHERE id = {int:id}', array('id' => (int) $key));
				continue;
			}
			if ($name === '')
			{
				if ($isNew)
					continue;
				skst_error('invalid');
			}
			if (skst_len($name) > 80)
				skst_error('invalid');
			$data = array('name' => $name, 'base' => skst_amount(skst_input($row, 'base'), 0), 'per_kg' => skst_amount(skst_input($row, 'per_kg'), 0),
				'free_over' => skst_amount(skst_input($row, 'free_over'), 0), 'sort' => (int) skst_input($row, 'sort'), 'active' => (int) isset($row['active']));
			if ($isNew)
				skst_insert('zones', $data);
			else
				skst_query('UPDATE {db_prefix}skst_zones SET name = {string:name}, base = {int:base}, per_kg = {int:per_kg}, free_over = {int:free_over}, sort = {int:sort}, active = {int:active} WHERE id = {int:id}',
					$data + array('id' => (int) $key));
		}
		redirectexit('action=admin;area=skullstore;sa=shipping');
	}
	$context['skst_rows'] = skst_rows('SELECT * FROM {db_prefix}skst_zones ORDER BY sort, name');
	$context['skst_currency'] = $GLOBALS['modSettings']['skst_currency'] ?? 'GBP';
	$context['sub_template'] = 'skst_admin_shipping';
}

/* ----- Reports ----- */

function skst_admin_reports()
{
	global $context;
	$to = skst_input($_GET, 'to');
	$from = skst_input($_GET, 'from');
	$toTs = $to !== '' ? skst_admin_date($to, true) : time();
	$fromTs = $from !== '' ? skst_admin_date($from, false) : $toTs - 30 * 86400;
	if ($fromTs > $toTs)
		list($fromTs, $toTs) = array($toTs, $fromTs);
	$params = array('from' => $fromTs, 'to' => $toTs, 'states' => array('paid', 'fulfilled', 'refunded'));
	$export = skst_input($_GET, 'export');
	if ($export === 'orders' || $export === 'lines')
		skst_admin_csv($export, $params);

	// Added up by the database, a day at a time, so there is no limit on how many orders a report can cover.
	$sum = array();
	$months = array();
	foreach (skst_rows('SELECT currency, FLOOR(paid_at / 86400) AS day, COUNT(*) AS orders, SUM(total) AS gross, SUM(discount) AS discount, SUM(shipping) AS shipping, SUM(tax) AS tax, SUM(refunded) AS refunded
		FROM {db_prefix}skst_orders WHERE state IN ({array_string:states}) AND paid_at BETWEEN {int:from} AND {int:to} GROUP BY currency, FLOOR(paid_at / 86400) ORDER BY currency, FLOOR(paid_at / 86400)', $params) as $r)
	{
		$c = $r['currency'];
		if (!isset($sum[$c]))
			$sum[$c] = array('orders' => 0, 'gross' => 0, 'discount' => 0, 'shipping' => 0, 'tax' => 0, 'refunded' => 0, 'net' => 0);
		foreach (array('orders', 'gross', 'discount', 'shipping', 'tax', 'refunded') as $k)
			$sum[$c][$k] += (int) $r[$k];
		$net = (int) $r['gross'] - (int) $r['refunded'];
		$sum[$c]['net'] += $net;
		$m = gmdate('Y-m', (int) $r['day'] * 86400);
		$months[$c][$m] = ($months[$c][$m] ?? 0) + $net;
	}
	$context['skst_summary'] = $sum;
	$context['skst_months'] = $months;
	$context['skst_top'] = skst_rows('SELECT l.product_id, MAX(l.title) AS title, o.currency, SUM(l.qty) AS qty, SUM(l.price * l.qty - l.discount) AS revenue
		FROM {db_prefix}skst_lines AS l INNER JOIN {db_prefix}skst_orders AS o ON (o.id = l.order_id)
		WHERE o.state IN ({array_string:states}) AND o.paid_at BETWEEN {int:from} AND {int:to}
		GROUP BY l.product_id, o.currency ORDER BY revenue DESC LIMIT 15', $params);
	$low = skst_low_products();
	$context['skst_low'] = $low ? skst_rows('SELECT id, title, stock FROM {db_prefix}skst_products WHERE id IN ({array_int:ids}) ORDER BY title LIMIT 30', array('ids' => array_keys($low))) : array();
	foreach ($context['skst_low'] as $i => $p)
		$context['skst_low'][$i]['options'] = array_filter($low[(int) $p['id']]);
	$context['skst_from'] = gmdate('Y-m-d', $fromTs);
	$context['skst_to'] = gmdate('Y-m-d', $toTs);
	$context['sub_template'] = 'skst_admin_reports';
}

function skst_csv_cell($v)
{
	$v = (string) $v;
	return $v !== '' && strpos('=+-@' . "\t\r", $v[0]) !== false ? "'" . $v : $v;
}

/** fputcsv with explicit arguments (PHP 8.4 deprecates relying on the default escape character). */
function skst_fputcsv($out, $row)
{
	fputcsv($out, $row, ',', '"', '');
}

function skst_admin_csv($kind, $params)
{
	global $smcFunc;
	while (ob_get_level())
		ob_end_clean();
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="skullstore-' . $kind . '-' . gmdate('Ymd', $params['from']) . '-' . gmdate('Ymd', $params['to']) . '.csv"');
	header('Cache-Control: private, no-store');
	$out = fopen('php://output', 'w');
	if ($kind === 'orders')
	{
		skst_fputcsv($out, array('order', 'paid_at_utc', 'state', 'buyer_id', 'buyer', 'currency', 'subtotal', 'discount', 'coupon', 'shipping', 'zone', 'tax', 'tax_included', 'total', 'refunded', 'method', 'delivery', 'buyer_note'));
		$r = skst_query('SELECT * FROM {db_prefix}skst_orders WHERE state IN ({array_string:states}) AND paid_at BETWEEN {int:from} AND {int:to} ORDER BY paid_at', $params);
		while ($o = $smcFunc['db_fetch_assoc']($r))
			skst_fputcsv($out, array_map('skst_csv_cell', array($o['id'], gmdate('Y-m-d H:i', (int) $o['paid_at']), $o['state'], $o['buyer'], skst_plain($o['buyer_name']), $o['currency'],
				skst_decimal((int) $o['subtotal']), skst_decimal((int) $o['discount']), $o['promo'], skst_decimal((int) $o['shipping']), $o['zone_name'],
				skst_decimal((int) $o['tax']), $o['tax_inclusive'] ? 'yes' : 'no', skst_decimal((int) $o['total']), skst_decimal((int) $o['refunded']), $o['pay_method'], $o['delivery'], skst_plain($o['buyer_note']))));
	}
	else
	{
		skst_fputcsv($out, array('order', 'paid_at_utc', 'product_id', 'product', 'variant', 'kind', 'qty', 'unit_price', 'discount', 'tax', 'currency'));
		$r = skst_query('SELECT l.*, o.paid_at, o.currency FROM {db_prefix}skst_lines AS l INNER JOIN {db_prefix}skst_orders AS o ON (o.id = l.order_id)
			WHERE o.state IN ({array_string:states}) AND o.paid_at BETWEEN {int:from} AND {int:to} ORDER BY o.paid_at, l.id', $params);
		while ($l = $smcFunc['db_fetch_assoc']($r))
			skst_fputcsv($out, array_map('skst_csv_cell', array($l['order_id'], gmdate('Y-m-d H:i', (int) $l['paid_at']), $l['product_id'], skst_plain($l['title']), skst_plain($l['variant_label']), $l['kind'],
				$l['qty'], skst_decimal((int) $l['price']), skst_decimal((int) $l['discount']), skst_decimal((int) $l['tax']), $l['currency'])));
	}
	fclose($out);
	exit;
}
