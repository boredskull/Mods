<?php
/**
 * Skull Store 1.2.0 - install and upgrade (runs for both).
 * Creates missing tables and columns, migrates 1.0.0 data once, and registers the hourly task.
 *
 * @package Skull Store
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

global $smcFunc, $modSettings, $boarddir, $db_type, $db_prefix;
db_extend('packages');

/* Short schema notation: an integer is a varchar length, 'auto' an auto-increment id. Amounts are minor units. */
$skst_schema = array(
	'products' => array(
		'cols' => array('id' => 'auto', 'title' => 120, 'category' => 80, 'category_id' => 'int', 'body' => 'text', 'kind' => 12, 'currency' => 3, 'price' => 'int', 'stock' => 'int',
			'active' => 'int', 'featured' => 'int', 'revision' => 'int', 'photo_id' => 'int', 'file_id' => 'int', 'file_updates' => 'int', 'licensing' => 'int', 'download_cap' => 'int',
			'weight' => 'int', 'ship_extra' => 'int', 'tax_rate' => 'int', 'group_id' => 'int', 'group_days' => 'int', 'allowed_groups' => 255, 'created' => 'int', 'low_alerted' => 'int', 'was_price' => 'int'),
		'idx' => array(array('type' => 'index', 'columns' => array('active', 'category_id'))),
	),
	'variants' => array(
		'cols' => array('id' => 'auto', 'product_id' => 'int', 'label' => 80, 'price' => 'int', 'stock' => 'int', 'sort' => 'int', 'active' => 'int'),
		'idx' => array(array('type' => 'index', 'columns' => array('product_id'))),
	),
	'categories' => array(
		'cols' => array('id' => 'auto', 'name' => 80, 'description' => 'text', 'sort' => 'int'),
		'idx' => array(),
	),
	'saved' => array(
		'cols' => array('id' => 'auto', 'buyer' => 'int', 'product_id' => 'int', 'baseline' => 'int', 'was_empty' => 'int', 'notified_price' => 'int', 'notify_stock' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('buyer', 'product_id'))),
	),
	'files' => array(
		'cols' => array('id' => 'auto', 'filename' => 160, 'payload' => 'mediumtext', 'product_id' => 'int', 'kind' => 8, 'path' => 64, 'name' => 160, 'mime' => 80,
			'size' => 'int', 'version' => 'int', 'sort' => 'int', 'stamp' => 'int'),
		'idx' => array(array('type' => 'index', 'columns' => array('product_id', 'kind'))),
	),
	'orders' => array(
		'cols' => array('id' => 'auto', 'buyer' => 'int', 'stamp' => 'int', 'ticket' => 40, 'currency' => 3, 'subtotal' => 'int', 'discount' => 'int', 'shipping' => 'int', 'total' => 'int',
			'delivery' => 12, 'destination' => 'text', 'pay_method' => 12, 'state' => 16, 'stripe_session' => 160, 'pay_started' => 'int', 'tracking' => 160, 'promo' => 40,
			'tax' => 'int', 'tax_inclusive' => 'int', 'refunded' => 'int', 'coupon_id' => 'int', 'zone_id' => 'int', 'zone_name' => 80, 'buyer_name' => 80, 'email' => 255,
			'pay_ref' => 160, 'capture_ref' => 160, 'pay_attempt' => 'int', 'paid_at' => 'int', 'buyer_note' => 'text', 'staff_note' => 'text',
			'checked' => 'int', 'refund_lock' => 'int', 'terms_at' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('ticket')), array('type' => 'index', 'columns' => array('buyer', 'id')), array('type' => 'index', 'columns' => array('state', 'id')), array('type' => 'index', 'columns' => array('capture_ref'))),
	),
	'lines' => array(
		'cols' => array('id' => 'auto', 'order_id' => 'int', 'product_id' => 'int', 'title' => 120, 'kind' => 12, 'price' => 'int', 'qty' => 'int', 'file_id' => 'int', 'license_key' => 40,
			'download_cap' => 'int', 'downloads' => 'int', 'variant_id' => 'int', 'variant_label' => 80, 'tax' => 'int', 'discount' => 'int', 'group_id' => 'int', 'group_days' => 'int',
			'weight' => 'int', 'restocked' => 'int'),
		'idx' => array(array('type' => 'index', 'columns' => array('order_id')), array('type' => 'index', 'columns' => array('product_id'))),
	),
	'coupons' => array(
		'cols' => array('id' => 'auto', 'code' => 40, 'kind' => 8, 'value' => 'int', 'min_spend' => 'int', 'max_uses' => 'int', 'uses' => 'int', 'per_member' => 'int',
			'starts' => 'int', 'expires' => 'int', 'products' => 255, 'categories' => 255, 'active' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('code'))),
	),
	'coupon_uses' => array(
		'cols' => array('id' => 'auto', 'coupon_id' => 'int', 'member' => 'int', 'order_id' => 'int'),
		'idx' => array(array('type' => 'index', 'columns' => array('coupon_id', 'member')), array('type' => 'index', 'columns' => array('order_id'))),
	),
	'zones' => array(
		'cols' => array('id' => 'auto', 'name' => 80, 'base' => 'int', 'per_kg' => 'int', 'free_over' => 'int', 'sort' => 'int', 'active' => 'int'),
		'idx' => array(),
	),
	'cart' => array(
		'cols' => array('id' => 'auto', 'member' => 'int', 'product_id' => 'int', 'variant_id' => 'int', 'qty' => 'int', 'stamp' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('member', 'product_id', 'variant_id'))),
	),
	'reviews' => array(
		'cols' => array('id' => 'auto', 'product_id' => 'int', 'member' => 'int', 'member_name' => 80, 'rating' => 'int', 'body' => 'text', 'stamp' => 'int', 'approved' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('product_id', 'member'))),
	),
	'grants' => array(
		'cols' => array('id' => 'auto', 'member' => 'int', 'group_id' => 'int', 'order_id' => 'int', 'line_id' => 'int', 'expires' => 'int', 'had_before' => 'int', 'active' => 'int', 'stamp' => 'int'),
		'idx' => array(array('type' => 'index', 'columns' => array('member', 'group_id')), array('type' => 'index', 'columns' => array('active', 'expires')), array('type' => 'index', 'columns' => array('order_id'))),
	),
	'refunds' => array(
		'cols' => array('id' => 'auto', 'order_id' => 'int', 'amount' => 'int', 'stamp' => 'int', 'member' => 'int', 'gateway_ref' => 160, 'note' => 255, 'restocked' => 'int'),
		'idx' => array(array('type' => 'index', 'columns' => array('order_id'))),
	),
);

foreach ($skst_schema as $skst_name => $skst_def)
{
	$skst_columns = array();
	foreach ($skst_def['cols'] as $skst_field => $skst_type)
	{
		if ($skst_type === 'auto')
			$skst_col = array('name' => $skst_field, 'type' => 'int', 'auto' => true);
		elseif ($skst_type === 'int')
			$skst_col = array('name' => $skst_field, 'type' => 'int', 'default' => 0);
		elseif (is_int($skst_type))
			$skst_col = array('name' => $skst_field, 'type' => 'varchar', 'size' => $skst_type, 'default' => '');
		else
			$skst_col = array('name' => $skst_field, 'type' => $skst_type);
		$skst_columns[] = $skst_col;
	}
	$skst_indexes = array_merge(array(array('type' => 'primary', 'columns' => array('id'))), $skst_def['idx']);
	$smcFunc['db_create_table']('{db_prefix}skst_' . $skst_name, $skst_columns, $skst_indexes, array(), 'ignore');
	// Upgrades: db_create_table skips tables that exist, so add any column or index a 1.0.0 table is missing.
	$skst_had = $smcFunc['db_list_columns']('{db_prefix}skst_' . $skst_name);
	foreach ($skst_columns as $skst_col)
		if (!in_array($skst_col['name'], $skst_had, true))
		{
			$smcFunc['db_add_column']('{db_prefix}skst_' . $skst_name, $skst_col, array(), 'ignore');
			// PostgreSQL leaves a new column empty (NULL) in the rows that are there already.
			if (isset($skst_col['default']))
				$smcFunc['db_query']('', 'UPDATE {db_prefix}skst_' . $skst_name . ' SET ' . $skst_col['name'] . ' = ' . ($skst_col['type'] === 'int' ? '{int:value}' : '{string:value}') . ' WHERE ' . $skst_col['name'] . ' IS NULL', array('value' => $skst_col['default']));
		}
	// Until 1.2.0 this added every index a second time under another name. Keep one of each.
	$skst_seen = array();
	foreach ($smcFunc['db_list_indexes']('{db_prefix}skst_' . $skst_name, true) as $skst_have)
	{
		$skst_key = implode(',', $skst_have['columns']);
		if ($skst_have['type'] !== 'primary' && isset($skst_seen[$skst_key]))
			$smcFunc['db_remove_index']('{db_prefix}skst_' . $skst_name, $skst_have['name']);
		$skst_seen[$skst_key] = true;
	}
	foreach ($skst_def['idx'] as $skst_ix)
		if (!isset($skst_seen[implode(',', $skst_ix['columns'])]))
			$smcFunc['db_add_index']('{db_prefix}skst_' . $skst_name, $skst_ix + array('name' => 'skst_' . implode('_', $skst_ix['columns'])), array(), 'ignore');
}

/* Storage folder for downloads and images (outside the database from 1.1.0). */
$skst_dir = !empty($modSettings['skst_storage']) ? $modSettings['skst_storage'] : $boarddir . '/skullstore_files';
if (!is_dir($skst_dir))
	@mkdir($skst_dir, 0755, true);
if (is_dir($skst_dir))
{
	if (!file_exists($skst_dir . '/.htaccess'))
		@file_put_contents($skst_dir . '/.htaccess', "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder Deny,Allow\n\tDeny from all\n</IfModule>\n");
	if (!file_exists($skst_dir . '/index.php'))
		@file_put_contents($skst_dir . '/index.php', "<?php\nheader('Location: ../index.php');\n");
}

/* First install only. */
if (empty($modSettings['skst_installed']))
{
	$smcFunc['db_insert']('ignore', '{db_prefix}permissions', array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'),
		array(array(-1, 'skst_view', 1), array(0, 'skst_view', 1), array(0, 'skst_buy', 1)), array('id_group', 'permission'));
	updateSettings(array('skst_installed' => 1, 'skst_currency' => 'GBP', 'skst_low' => 3, 'skst_pickup' => 1));
}

/* Defaults for settings that aren't there yet. */
$skst_defaults = array('skst_expire_days' => 3, 'skst_bbc' => 1, 'skst_max_upload' => 50, 'skst_tax_rate' => '20', 'skst_tax_label' => 'VAT', 'skst_reviews' => 1,
	'skst_email_buyer' => 1, 'skst_alert_staff' => 1, 'skst_storage' => $skst_dir, 'skst_shop_name' => 'Skull Store', 'skst_manual' => 1);
$skst_new = array();
foreach ($skst_defaults as $skst_k => $skst_v)
	if (!isset($modSettings[$skst_k]))
		$skst_new[$skst_k] = $skst_v;
if ($skst_new)
	updateSettings($skst_new);

/* One-off migration of 1.0.0 data. Every step is safe to repeat. */
if (empty($modSettings['skst_migrated_110']))
{
	// Categories were free text: turn each distinct name into a managed category.
	$skst_r = $smcFunc['db_query']('', 'SELECT DISTINCT category FROM {db_prefix}skst_products WHERE category_id = {int:none} AND category != {string:blank}', array('none' => 0, 'blank' => ''));
	$skst_cats = array();
	while ($skst_row = $smcFunc['db_fetch_assoc']($skst_r))
		$skst_cats[] = $skst_row['category'];
	$smcFunc['db_free_result']($skst_r);
	foreach ($skst_cats as $skst_i => $skst_cat)
	{
		$smcFunc['db_insert']('insert', '{db_prefix}skst_categories', array('name' => 'string', 'description' => 'string', 'sort' => 'int'), array($skst_cat, '', $skst_i + 1), array('id'));
		$skst_cid = $smcFunc['db_insert_id']('{db_prefix}skst_categories', 'id');
		$smcFunc['db_query']('', 'UPDATE {db_prefix}skst_products SET category_id = {int:cid} WHERE category = {string:cat} AND category_id = {int:none}', array('cid' => $skst_cid, 'cat' => $skst_cat, 'none' => 0));
	}

	// Files moved out of the database onto disk.
	$skst_r = $smcFunc['db_query']('', 'SELECT id FROM {db_prefix}skst_files WHERE path = {string:blank} AND payload != {string:blank}', array('blank' => ''));
	$skst_ids = array();
	while ($skst_row = $smcFunc['db_fetch_assoc']($skst_r))
		$skst_ids[] = (int) $skst_row['id'];
	$smcFunc['db_free_result']($skst_r);
	foreach ($skst_ids as $skst_fid)
	{
		$skst_r = $smcFunc['db_query']('', 'SELECT filename, payload FROM {db_prefix}skst_files WHERE id = {int:id}', array('id' => $skst_fid));
		$skst_row = $smcFunc['db_fetch_assoc']($skst_r);
		$smcFunc['db_free_result']($skst_r);
		$skst_bytes = base64_decode($skst_row['payload'], true);
		if ($skst_bytes === false || !is_dir($skst_dir))
			continue;
		$skst_path = bin2hex(random_bytes(16)) . '.bin';
		if (@file_put_contents($skst_dir . '/' . $skst_path, $skst_bytes) !== strlen($skst_bytes))
			continue;
		$skst_image = in_array($skst_row['filename'], array('image/png', 'image/jpeg'), true);
		// Owning product: the one that uses it as its photo or download.
		$skst_r = $smcFunc['db_query']('', 'SELECT id FROM {db_prefix}skst_products WHERE ' . ($skst_image ? 'photo_id' : 'file_id') . ' = {int:id} LIMIT 1', array('id' => $skst_fid));
		$skst_owner = $smcFunc['db_fetch_assoc']($skst_r);
		$smcFunc['db_free_result']($skst_r);
		if (!$skst_owner && !$skst_image)
		{
			$skst_r = $smcFunc['db_query']('', 'SELECT product_id AS id FROM {db_prefix}skst_lines WHERE file_id = {int:id} LIMIT 1', array('id' => $skst_fid));
			$skst_owner = $smcFunc['db_fetch_assoc']($skst_r);
			$smcFunc['db_free_result']($skst_r);
		}
		$smcFunc['db_query']('', 'UPDATE {db_prefix}skst_files SET payload = {string:blank}, path = {string:path}, kind = {string:kind}, name = {string:name}, mime = {string:mime},
			size = {int:size}, version = {int:one}, product_id = {int:pid}, stamp = {int:now} WHERE id = {int:id}',
			array('blank' => '', 'path' => $skst_path, 'kind' => $skst_image ? 'image' : 'asset', 'name' => $skst_image ? 'image' : $skst_row['filename'],
				'mime' => $skst_image ? $skst_row['filename'] : 'application/octet-stream', 'size' => strlen($skst_bytes), 'one' => 1,
				'pid' => $skst_owner ? (int) $skst_owner['id'] : 0, 'now' => time(), 'id' => $skst_fid));
	}

	// The single global coupon becomes a coupon row; the flat shipping fee becomes the first zone.
	if (!empty($modSettings['skst_promo']) && !empty($modSettings['skst_percent']))
		$smcFunc['db_insert']('ignore', '{db_prefix}skst_coupons',
			array('code' => 'string', 'kind' => 'string', 'value' => 'int', 'min_spend' => 'int', 'max_uses' => 'int', 'uses' => 'int', 'per_member' => 'int', 'starts' => 'int', 'expires' => 'int', 'products' => 'string', 'categories' => 'string', 'active' => 'int'),
			array(strtoupper(trim($modSettings['skst_promo'])), 'percent', min(100, max(1, (int) $modSettings['skst_percent'])), 0, 0, 0, 0, 0, 0, '', '', 1), array('code'));
	$skst_r = $smcFunc['db_query']('', 'SELECT COUNT(*) AS n FROM {db_prefix}skst_zones', array());
	$skst_row = $smcFunc['db_fetch_assoc']($skst_r);
	$smcFunc['db_free_result']($skst_r);
	if (empty($skst_row['n']))
		$smcFunc['db_insert']('insert', '{db_prefix}skst_zones', array('name' => 'string', 'base' => 'int', 'per_kg' => 'int', 'free_over' => 'int', 'sort' => 'int', 'active' => 'int'),
			array('Standard', max(0, (int) ($modSettings['skst_ship_fee'] ?? 0)), 0, 0, 1, 1), array('id'));

	// Wishlist alert baselines, buyer names on old orders, default tax rate marker, creation times.
	$smcFunc['db_query']('', 'UPDATE {db_prefix}skst_saved SET notified_price = baseline, notify_stock = was_empty WHERE notified_price = {int:none}', array('none' => 0));
	$smcFunc['db_query']('', 'UPDATE {db_prefix}skst_products SET tax_rate = {int:def}, created = {int:now} WHERE created = {int:none}', array('def' => -1, 'now' => time(), 'none' => 0));
	$skst_r = $smcFunc['db_query']('', 'SELECT DISTINCT o.buyer, m.real_name FROM {db_prefix}skst_orders AS o INNER JOIN {db_prefix}members AS m ON (m.id_member = o.buyer) WHERE o.buyer_name = {string:blank}', array('blank' => ''));
	$skst_names = array();
	while ($skst_row = $smcFunc['db_fetch_assoc']($skst_r))
		$skst_names[(int) $skst_row['buyer']] = $skst_row['real_name'];
	$smcFunc['db_free_result']($skst_r);
	foreach ($skst_names as $skst_buyer => $skst_real)
		$smcFunc['db_query']('', 'UPDATE {db_prefix}skst_orders SET buyer_name = {string:name} WHERE buyer = {int:buyer} AND buyer_name = {string:blank}', array('name' => function_exists('mb_substr') ? mb_substr($skst_real, 0, 80, 'UTF-8') : substr($skst_real, 0, 80), 'buyer' => $skst_buyer, 'blank' => ''));
	$smcFunc['db_query']('', 'UPDATE {db_prefix}skst_orders SET paid_at = stamp WHERE paid_at = {int:none} AND state IN ({array_string:done})', array('none' => 0, 'done' => array('paid', 'fulfilled')));

	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:old})', array('old' => array('skst_promo', 'skst_percent', 'skst_ship_fee')));
	updateSettings(array('skst_migrated_110' => 1));
}

/* Hourly task: unpaid-order expiry, membergroup expiry, wishlist and low-stock alerts. */
$skst_r = $smcFunc['db_query']('', 'SELECT id_task FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'skst_hourly'));
$skst_has_task = $smcFunc['db_num_rows']($skst_r) > 0;
$smcFunc['db_free_result']($skst_r);
if (!$skst_has_task)
{
	// A new forum on PostgreSQL has not used its task counter yet, and would hand out a number that is taken.
	if ($db_type === 'postgresql')
		$smcFunc['db_query']('', 'SELECT setval({string:seq}, (SELECT COALESCE(MAX(id_task), 1) FROM {db_prefix}scheduled_tasks))', array('seq' => $db_prefix . 'scheduled_tasks_seq'));
	$smcFunc['db_insert']('insert', '{db_prefix}scheduled_tasks',
		array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string', 'disabled' => 'int', 'task' => 'string', 'callable' => 'string'),
		array(time() + 600, 0, 1, 'h', 0, 'skst_hourly', '$sourcedir/SkullStoreTasks.php|skst_task_hourly'), array('id_task'));
}

updateSettings(array('skst_version' => '1.2.0'));
