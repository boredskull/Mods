<?php
/**
 * AdPro 1.2.0 - install / upgrade. Safe to run more than once.
 *
 * @package AdPro
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

global $smcFunc, $modSettings, $boarddir, $settings;
db_extend('packages');

$adp_schema = array(
	'places' => array(
		'cols' => array('id' => 'auto', 'slug' => 40, 'name' => 255, 'description' => 'text', 'kind' => 12, 'width' => 'int', 'height' => 'int', 'max_ads' => 'int',
			'positions' => 100, 'style' => 12, 'active' => 'int', 'sort' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('slug'))),
	),
	'packages' => array(
		'cols' => array('id' => 'auto', 'name' => 255, 'description' => 'text', 'place_id' => 'int', 'billing' => 12, 'quantity' => 'int', 'price' => 'int', 'types' => 60,
			'approval' => 'int', 'slots' => 'int', 'active' => 'int', 'sort' => 'int', 'created' => 'int'),
		'idx' => array(array('type' => 'index', 'columns' => array('active', 'place_id'))),
	),
	'campaigns' => array(
		'cols' => array('id' => 'auto', 'member' => 'int', 'member_name' => 255, 'name' => 255, 'package_id' => 'int', 'place_id' => 'int', 'type' => 12, 'title' => 255, 'body' => 1000,
			'url' => 255, 'image_id' => 'int', 'html' => 'text', 'keywords' => 255, 'positions' => 100, 'target_groups' => 255, 'exclude_groups' => 255, 'target_boards' => 255,
			'countries' => 255, 'device' => 8, 'days_mask' => 'int', 'hour_from' => 'int', 'hour_to' => 'int', 'freq_cap' => 'int', 'weight' => 'int', 'starts' => 'int', 'ends' => 'int',
			'billing' => 12, 'quota' => 'int', 'impressions' => 'int', 'clicks' => 'int', 'state' => 16, 'reject_reason' => 1000, 'comp' => 'int', 'comp_reason' => 1000, 'comp_by' => 'int',
			'order_id' => 'int', 'created' => 'int', 'approved_at' => 'int', 'reminded' => 'int', 'source' => 60, 'revision' => 'int',
			// 1.2.0: paused by staff, changed after it finished, and when a review of a running ad began
			'staff_paused' => 'int', 'recheck' => 'int', 'review_from' => 'int'),
		'idx' => array(array('type' => 'index', 'columns' => array('state', 'place_id')), array('type' => 'index', 'columns' => array('member')), array('type' => 'index', 'columns' => array('source'))),
	),
	'orders' => array(
		'cols' => array('id' => 'auto', 'member' => 'int', 'buyer_name' => 255, 'email' => 255, 'campaign_id' => 'int', 'package_id' => 'int', 'kind' => 8, 'amount' => 'int',
			'currency' => 3, 'pay_method' => 12, 'state' => 16, 'ticket' => 40, 'stripe_session' => 160, 'pay_started' => 'int', 'pay_ref' => 160, 'capture_ref' => 160,
			'pay_attempt' => 'int', 'refunded' => 'int', 'created' => 'int', 'paid_at' => 'int', 'note' => 1000, 'refund_lock' => 'int',
			// 1.1.0: coupons and invoices
			'list_price' => 'int', 'discount' => 'int', 'coupon_id' => 'int', 'invoice_no' => 'int', 'bill_to' => 1000),
		'idx' => array(array('type' => 'unique', 'columns' => array('ticket')), array('type' => 'index', 'columns' => array('member')), array('type' => 'index', 'columns' => array('state')),
			array('type' => 'index', 'columns' => array('coupon_id')), array('type' => 'index', 'columns' => array('campaign_id'))),
	),
	'coupons' => array(
		'cols' => array('id' => 'auto', 'code' => 40, 'kind' => 8, 'value' => 'int', 'packages' => 255, 'max_uses' => 'int', 'uses' => 'int', 'expires' => 'int',
			'active' => 'int', 'note' => 255, 'created' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('code'))),
	),
	'waitlist' => array(
		'cols' => array('id' => 'auto', 'member' => 'int', 'package_id' => 'int', 'stamp' => 'int', 'notified' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('member', 'package_id')), array('type' => 'index', 'columns' => array('package_id', 'notified'))),
	),
	'advertisers' => array(
		'cols' => array('id' => 'auto', 'member' => 'int', 'weekly' => 'int', 'last_report' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('member'))),
	),
	'counters' => array(
		'cols' => array('id' => 'auto', 'name' => 20, 'value' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('name'))),
	),
	'refunds' => array(
		'cols' => array('id' => 'auto', 'order_id' => 'int', 'amount' => 'int', 'stamp' => 'int', 'member' => 'int', 'gateway_ref' => 160, 'note' => 255),
		'idx' => array(array('type' => 'index', 'columns' => array('order_id'))),
	),
	'stats' => array(
		'cols' => array('id' => 'auto', 'campaign_id' => 'int', 'day' => 'int', 'impressions' => 'int', 'clicks' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('campaign_id', 'day')), array('type' => 'index', 'columns' => array('day'))),
	),
	'seen' => array(
		'cols' => array('id' => 'auto', 'hash' => 64, 'stamp' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('hash')), array('type' => 'index', 'columns' => array('stamp'))),
	),
	'files' => array(
		'cols' => array('id' => 'auto', 'member' => 'int', 'path' => 64, 'mime' => 80, 'size' => 'int', 'width' => 'int', 'height' => 'int', 'stamp' => 'int'),
		'idx' => array(),
	),
	// One small row per page view; added up into campaigns and stats every few pages.
	'hits' => array(
		'cols' => array('id' => 'auto', 'campaign_id' => 'int', 'day' => 'int', 'n' => 'int', 'batch' => 'int'),
		'idx' => array(),
	),
	'share' => array(
		'cols' => array('id' => 'auto', 'member' => 'int', 'html' => 'text', 'approved' => 'int', 'stamp' => 'int', 'impressions' => 'int'),
		'idx' => array(array('type' => 'unique', 'columns' => array('member'))),
	),
);

foreach ($adp_schema as $adp_name => $adp_def)
{
	$adp_columns = array();
	foreach ($adp_def['cols'] as $adp_field => $adp_type)
	{
		if ($adp_type === 'auto')
			$adp_col = array('name' => $adp_field, 'type' => 'int', 'auto' => true);
		elseif ($adp_type === 'int')
			$adp_col = array('name' => $adp_field, 'type' => 'int', 'default' => 0);
		elseif (is_int($adp_type))
			$adp_col = array('name' => $adp_field, 'type' => 'varchar', 'size' => $adp_type, 'default' => '');
		else
			$adp_col = array('name' => $adp_field, 'type' => $adp_type);
		$adp_columns[] = $adp_col;
	}
	$adp_indexes = array_merge(array(array('type' => 'primary', 'columns' => array('id'))), $adp_def['idx']);
	$smcFunc['db_create_table']('{db_prefix}adp_' . $adp_name, $adp_columns, $adp_indexes, array(), 'ignore');
	// Older versions: add what is missing, and make room where text could be cut off.
	$adp_now = $smcFunc['db_list_columns']('{db_prefix}adp_' . $adp_name, true);
	foreach ($adp_columns as $adp_col)
	{
		$adp_field = $adp_col['name'];
		if (!isset($adp_now[$adp_field]))
		{
			$smcFunc['db_add_column']('{db_prefix}adp_' . $adp_name, $adp_col, array(), 'ignore');
			if ($adp_col['type'] === 'int')
				$smcFunc['db_query']('', 'UPDATE {db_prefix}adp_' . $adp_name . ' SET ' . $adp_field . ' = 0 WHERE ' . $adp_field . ' IS NULL', array());
		}
		elseif ($adp_col['type'] === 'varchar' && (int) ($adp_now[$adp_field]['size'] ?? 0) < $adp_col['size'])
			$smcFunc['db_change_column']('{db_prefix}adp_' . $adp_name, $adp_field, array('type' => 'varchar', 'size' => $adp_col['size'], 'default' => ''));
	}
	$adp_have = array();
	foreach ($smcFunc['db_list_indexes']('{db_prefix}adp_' . $adp_name, true) as $adp_ix)
	{
		$adp_key = implode(',', $adp_ix['columns']);
		// 1.1.1 and older made every index twice; each view and click had to update both.
		if (in_array($adp_key, $adp_have, true) && strpos($adp_ix['name'], 'adp_') === 0)
			$smcFunc['db_remove_index']('{db_prefix}adp_' . $adp_name, $adp_ix['name']);
		$adp_have[] = $adp_key;
	}
	foreach ($adp_def['idx'] as $adp_ix)
		if (!in_array(implode(',', $adp_ix['columns']), $adp_have, true))
			$smcFunc['db_add_index']('{db_prefix}adp_' . $adp_name, $adp_ix + array('name' => 'adp_' . implode('_', $adp_ix['columns'])), array(), 'ignore');
}

/* Built-in places. Names are replaced by language strings in the admin; these are fallbacks. */
$adp_places = array(
	array('top_of_page', 'Top of every page', 'builtin', 728, 90, '', 'box'),
	array('above_content', 'Below the menu', 'builtin', 728, 90, '', 'box'),
	array('below_content', 'Above the footer', 'builtin', 728, 90, '', 'box'),
	array('page_bottom', 'Very bottom of the page', 'builtin', 728, 90, '', 'box'),
	array('tower_left', 'Left tower', 'builtin', 160, 600, '', 'box'),
	array('tower_right', 'Right tower', 'builtin', 160, 600, '', 'box'),
	array('welcome', 'Welcome area', 'builtin', 468, 60, '', 'box'),
	array('board_index_top', 'Board index: top', 'builtin', 728, 90, '', 'box'),
	array('between_categories', 'Board index: between categories', 'builtin', 728, 90, '1', 'box'),
	array('board_index_bottom', 'Board index: bottom', 'builtin', 728, 90, '', 'box'),
	array('message_index_top', 'Topic list: top', 'builtin', 728, 90, '', 'box'),
	array('topic_top', 'Topic: above the posts', 'builtin', 728, 90, '', 'box'),
	array('after_post', 'Topic: between posts', 'builtin', 728, 90, '1', 'post'),
	array('after_last_post', 'Topic: after the last post', 'builtin', 728, 90, '', 'post'),
	array('link_words', 'Link words in posts', 'links', 0, 0, '', 'box'),
);
$adp_rows = array();
foreach ($adp_places as $adp_i => $adp_p)
	$adp_rows[] = array($adp_p[0], $adp_p[1], '', $adp_p[2], $adp_p[3], $adp_p[4], 1, $adp_p[5], $adp_p[6], 1, $adp_i + 1);
$smcFunc['db_insert']('ignore', '{db_prefix}adp_places',
	array('slug' => 'string', 'name' => 'string', 'description' => 'string', 'kind' => 'string', 'width' => 'int', 'height' => 'int', 'max_ads' => 'int',
		'positions' => 'string', 'style' => 'string', 'active' => 'int', 'sort' => 'int'), $adp_rows, array('slug'));

$smcFunc['db_insert']('ignore', '{db_prefix}adp_counters', array('name' => 'string', 'value' => 'int'), array(array('invoice', 0)), array('name'));

/* Alerts are on until a member switches them off. */
$smcFunc['db_insert']('ignore', '{db_prefix}user_alerts_prefs', array('id_member' => 'int', 'alert_pref' => 'string-32', 'alert_value' => 'int'),
	array(array(0, 'adp_order', 1), array(0, 'adp_campaign', 1), array(0, 'adp_staff', 1)), array('id_member', 'alert_pref'));

/* Storage for banner images. */
$adp_dir = !empty($modSettings['adp_storage']) ? $modSettings['adp_storage'] : $boarddir . '/adpro_files';
if (!is_dir($adp_dir))
	@mkdir($adp_dir, 0755, true);
if (is_dir($adp_dir))
{
	if (!file_exists($adp_dir . '/.htaccess'))
		@file_put_contents($adp_dir . '/.htaccess', "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder Deny,Allow\n\tDeny from all\n</IfModule>\n");
	if (!file_exists($adp_dir . '/index.php'))
		@file_put_contents($adp_dir . '/index.php', "<?php\nheader('Location: ../index.php');\n");
}

if (empty($modSettings['adp_installed']))
{
	$smcFunc['db_insert']('ignore', '{db_prefix}permissions', array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'),
		array(array(0, 'adpro_buy', 1)), array('id_group', 'permission'));
	// The "Advertise" menu button is on for new forums (1.1.0 left it off until the setting was saved).
	updateSettings(array('adp_installed' => 1, 'adp_menu' => 1));
}
$adp_defaults = array('adp_enabled' => 1, 'adp_currency' => 'GBP', 'adp_label' => 1, 'adp_hide_admins' => 0, 'adp_expire_days' => 3, 'adp_share_enable' => 0,
	'adp_share_percent' => 20, 'adp_email_advertiser' => 1, 'adp_alert_staff' => 1, 'adp_link_max' => 3, 'adp_max_image_kb' => 500, 'adp_storage' => $adp_dir,
	'adp_remind_days' => 3, 'adp_viewable' => 0, 'adp_utm' => 0, 'adp_utm_source' => '', 'adp_weekly_report' => 0, 'adp_invoice_prefix' => 'INV-',
	'adp_invoice_name' => '', 'adp_invoice_address' => '', 'adp_invoice_tax_id' => '', 'adp_invoice_tax_rate' => '', 'adp_invoice_footer' => '', 'adp_waitlist' => 1, 'adp_filler' => 0, 'adp_skip_boards' => '');
$adp_new = array();
foreach ($adp_defaults as $adp_k => $adp_v)
	if (!isset($modSettings[$adp_k]))
		$adp_new[$adp_k] = $adp_v;
if ($adp_new)
	updateSettings($adp_new);

$adp_r = $smcFunc['db_query']('', 'SELECT id_task FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'adp_hourly'));
$adp_has = $smcFunc['db_num_rows']($adp_r) > 0;
$smcFunc['db_free_result']($adp_r);
if (!$adp_has)
	$smcFunc['db_insert']('insert', '{db_prefix}scheduled_tasks',
		array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string', 'disabled' => 'int', 'task' => 'string', 'callable' => 'string'),
		array(time() + 600, 0, 1, 'h', 0, 'adp_hourly', '$sourcedir/AdProTasks.php|adp_task_hourly'), array('id_task'));

updateSettings(array('adp_version' => '1.2.0'));

/* The list of running ads is made again by the first page that needs it. */
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable = {string:live}', array('live' => 'adp_live'));
unset($modSettings['adp_live']);
cache_put_data('adp_campaigns', null, 1);
cache_put_data('modSettings', null, 90);

/* Files that 1.2.0 replaced. */
foreach (array('/scripts/adpro.js') as $adp_old)
	if (!empty($settings['default_theme_dir']) && is_file($settings['default_theme_dir'] . $adp_old))
		@unlink($settings['default_theme_dir'] . $adp_old);
