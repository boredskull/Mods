<?php
/**
 * Skull Classifieds - install and upgrade (safe to run again).
 * Upgrading from 1.0.0, 1.1.0 or 1.1.1: uninstall the old version WITHOUT removing data, then install this package.
 *
 * @package Skull Classifieds
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');

global $smcFunc, $modSettings, $sourcedir;

db_extend('packages');
require_once($sourcedir . '/SkullClassifieds-Subs.php');
require_once($sourcedir . '/Subs-Post.php');

if (!function_exists('skc_install_int'))
{
	function skc_install_int($name, $auto = false)
	{
		return $auto ? array('name' => $name, 'type' => 'int', 'auto' => true) : array('name' => $name, 'type' => 'int', 'default' => 0);
	}
}

/* --- Tables ------------------------------------------------------------ */

$listing_columns = array(skc_install_int('id', true));
foreach (array('owner', 'created', 'expires', 'price', 'bidder', 'revision', 'soft_close', 'extensions', 'terms', 'reserved_for', 'deal_price',
	'duration', 'notified', 'id_cat', 'bumped', 'featured_until', 'reserved_until') as $name)
	$listing_columns[] = skc_install_int($name);
foreach (array('title' => 255, 'category' => 80, 'kind' => 12, 'condition_name' => 16, 'delivery' => 12, 'town' => 255, 'currency' => 3, 'status' => 12, 'hidden_from' => 12, 'report' => 1000) as $name => $size)
	$listing_columns[] = array('name' => $name, 'type' => 'varchar', 'size' => $size, 'default' => '');
$listing_columns[] = array('name' => 'description', 'type' => 'text');
$listing_columns[] = array('name' => 'photo', 'type' => 'mediumtext');

$smcFunc['db_create_table']('{db_prefix}skc_listings', $listing_columns, array(
	array('type' => 'primary', 'columns' => array('id')),
	array('type' => 'index', 'columns' => array('status', 'id')),
	array('type' => 'index', 'columns' => array('owner', 'id')),
));

// 1.0.0 -> 1.1.x columns.
foreach (array('duration', 'notified', 'id_cat', 'bumped', 'featured_until', 'reserved_until') as $name)
	$smcFunc['db_add_column']('{db_prefix}skc_listings', skc_install_int($name), array(), 'ignore');
$smcFunc['db_add_column']('{db_prefix}skc_listings', array('name' => 'hidden_from', 'type' => 'varchar', 'size' => 12, 'default' => ''), array(), 'ignore');
$smcFunc['db_change_column']('{db_prefix}skc_listings', 'title', array('name' => 'title', 'type' => 'varchar', 'size' => 255, 'default' => ''));
$smcFunc['db_change_column']('{db_prefix}skc_listings', 'town', array('name' => 'town', 'type' => 'varchar', 'size' => 255, 'default' => ''));
$smcFunc['db_change_column']('{db_prefix}skc_listings', 'report', array('name' => 'report', 'type' => 'varchar', 'size' => 1000, 'default' => ''));
$smcFunc['db_add_index']('{db_prefix}skc_listings', array('type' => 'index', 'name' => 'idx_skc_expiry', 'columns' => array('status', 'expires')), array(), 'ignore');

$smcFunc['db_create_table']('{db_prefix}skc_watches', array(
	skc_install_int('id_member'), skc_install_int('listing'), skc_install_int('baseline'),
	array('name' => 'currency', 'type' => 'varchar', 'size' => 3, 'default' => ''),
), array(array('type' => 'primary', 'columns' => array('id_member', 'listing'))));

$smcFunc['db_create_table']('{db_prefix}skc_offers', array(
	skc_install_int('listing'), skc_install_int('buyer'), skc_install_int('terms'), skc_install_int('amount'),
	array('name' => 'turn', 'type' => 'varchar', 'size' => 10, 'default' => ''),
), array(array('type' => 'primary', 'columns' => array('listing', 'buyer'))));

$smcFunc['db_create_table']('{db_prefix}skc_bids', array(
	skc_install_int('id_bid', true), skc_install_int('listing'), skc_install_int('bidder'), skc_install_int('amount'), skc_install_int('bid_time'),
), array(
	array('type' => 'primary', 'columns' => array('id_bid')),
	array('type' => 'index', 'columns' => array('listing', 'amount')),
));

$smcFunc['db_create_table']('{db_prefix}skc_photos', array(
	skc_install_int('id', true), skc_install_int('listing'),
	array('name' => 'file', 'type' => 'varchar', 'size' => 64, 'default' => ''),
	array('name' => 'mime', 'type' => 'varchar', 'size' => 20, 'default' => ''),
	skc_install_int('width'), skc_install_int('height'), skc_install_int('sort'),
), array(
	array('type' => 'primary', 'columns' => array('id')),
	array('type' => 'index', 'columns' => array('listing', 'sort')),
));

$smcFunc['db_create_table']('{db_prefix}skc_categories', array(
	skc_install_int('id_cat', true),
	array('name' => 'name', 'type' => 'varchar', 'size' => 255, 'default' => ''),
	skc_install_int('sort'),
), array(array('type' => 'primary', 'columns' => array('id_cat'))));

$smcFunc['db_create_table']('{db_prefix}skc_orders', array(
	skc_install_int('id', true),
	array('name' => 'type', 'type' => 'varchar', 'size' => 10, 'default' => 'item'),
	skc_install_int('listing'), skc_install_int('buyer'), skc_install_int('seller'), skc_install_int('amount'), skc_install_int('fee'),
	array('name' => 'currency', 'type' => 'varchar', 'size' => 3, 'default' => ''),
	array('name' => 'session', 'type' => 'varchar', 'size' => 255, 'default' => ''),
	array('name' => 'session_url', 'type' => 'text'),
	array('name' => 'payment_intent', 'type' => 'varchar', 'size' => 255, 'default' => ''),
	array('name' => 'status', 'type' => 'varchar', 'size' => 12, 'default' => 'pending'),
	skc_install_int('created'), skc_install_int('expires'), skc_install_int('paid_time'),
), array(
	array('type' => 'primary', 'columns' => array('id')),
	array('type' => 'index', 'columns' => array('session')),
	array('type' => 'index', 'columns' => array('payment_intent')),
	array('type' => 'index', 'columns' => array('listing', 'type', 'status')),
	array('type' => 'index', 'columns' => array('buyer')),
	array('type' => 'index', 'columns' => array('seller')),
));

$smcFunc['db_create_table']('{db_prefix}skc_sellers', array(
	skc_install_int('id_member'),
	array('name' => 'account', 'type' => 'varchar', 'size' => 255, 'default' => ''),
	skc_install_int('charges_enabled'), skc_install_int('payouts_enabled'), skc_install_int('details_submitted'), skc_install_int('updated'),
), array(
	array('type' => 'primary', 'columns' => array('id_member')),
	array('type' => 'index', 'columns' => array('account')),
));

/* --- Categories: move from the old comma-separated setting to a table ------ */

$have = skc_rows('SELECT COUNT(*) AS c FROM {db_prefix}skc_categories');
if (!(int) $have[0]['c'])
{
	$names = isset($modSettings['skc_categories']) ? explode(',', html_entity_decode($modSettings['skc_categories'], ENT_QUOTES, 'UTF-8')) : array('General', 'Electronics', 'Home and garden', 'Hobbies', 'Vehicles');
	$names = array_values(array_unique(array_filter(array_map('trim', $names), 'strlen')));
	if (!$names)
		$names = array('General');

	$rows = array();
	foreach ($names as $i => $name)
		$rows[] = array($smcFunc['htmlspecialchars']($smcFunc['substr']($name, 0, 80), ENT_QUOTES), $i + 1);
	$smcFunc['db_insert']('insert', '{db_prefix}skc_categories', array('name' => 'string', 'sort' => 'int'), $rows, array('id_cat'));
}

// Point 1.0.0 listings (category stored by name) at the new ids.
$map = array();
foreach (skc_rows('SELECT id_cat, name FROM {db_prefix}skc_categories') as $row)
	$map[html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8')] = (int) $row['id_cat'];
$first = $map ? min($map) : 0;
foreach (skc_rows('SELECT DISTINCT category FROM {db_prefix}skc_listings WHERE id_cat = 0') as $row)
	$smcFunc['db_query']('', 'UPDATE {db_prefix}skc_listings SET id_cat = {int:id} WHERE id_cat = 0 AND category = {string:name}',
		array('id' => isset($map[$row['category']]) ? $map[$row['category']] : $first, 'name' => $row['category']));
cache_put_data('skc_categories', null);

/* --- 1.0.0 stored text raw; 1.1.0 stores it the SMF way (htmlspecialchars + preparsecode) --- */

if (empty($modSettings['skc_schema']) || (int) $modSettings['skc_schema'] < 2)
{
	foreach (skc_rows('SELECT id, title, town, report, description, created, expires, bumped, duration FROM {db_prefix}skc_listings') as $row)
	{
		$description = $smcFunc['htmlspecialchars']((string) $row['description'], ENT_QUOTES);
		preparsecode($description);
		$days = (int) $row['duration'] ? (int) $row['duration'] : max(1, (int) round(((int) $row['expires'] - (int) $row['created']) / 86400));

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}skc_listings
			SET title = {string:title}, town = {string:town}, report = {string:report}, description = {string:description},
				bumped = {int:bumped}, duration = {int:days}, notified = (CASE WHEN expires <= {int:now} THEN 1 ELSE 0 END)
			WHERE id = {int:id}',
			array(
				'title' => $smcFunc['htmlspecialchars']($row['title'], ENT_QUOTES),
				'town' => $smcFunc['htmlspecialchars']($row['town'], ENT_QUOTES),
				'report' => $smcFunc['htmlspecialchars']($row['report'], ENT_QUOTES),
				'description' => $description,
				'bumped' => (int) $row['bumped'] ? (int) $row['bumped'] : (int) $row['created'],
				'days' => $days,
				'now' => time(),
				'id' => (int) $row['id'],
			));
	}

	// Photos: move base64 data out of the database into re-encoded files (also strips EXIF).
	while (true)
	{
		$rows = skc_rows('SELECT id, photo FROM {db_prefix}skc_listings WHERE photo != {string:empty} LIMIT 20', array('empty' => ''));
		if (!$rows)
			break;

		foreach ($rows as $row)
		{
			if (preg_match('~^data:image/(?:jpeg|png);base64,(.+)$~Ds', $row['photo'], $m))
			{
				$tmp = tempnam(sys_get_temp_dir(), 'skc');
				if ($tmp !== false && file_put_contents($tmp, base64_decode($m[1])) !== false)
				{
					$photo = skc_store_image($tmp);
					if (is_array($photo))
						$smcFunc['db_insert']('insert', '{db_prefix}skc_photos',
							array('listing' => 'int', 'file' => 'string', 'mime' => 'string', 'width' => 'int', 'height' => 'int', 'sort' => 'int'),
							array((int) $row['id'], $photo['file'], $photo['mime'], $photo['width'], $photo['height'], 0), array('id'));
				}
				if ($tmp !== false)
					@unlink($tmp);
			}

			$smcFunc['db_query']('', 'UPDATE {db_prefix}skc_listings SET photo = {string:empty} WHERE id = {int:id}', array('empty' => '', 'id' => (int) $row['id']));
		}
	}

	updateSettings(array('skc_schema' => 2));
}

/* --- Settings, permissions, scheduled task, photo folder ------------------- */

$defaults = array(
	'skc_review' => 0, 'skc_soft_close' => 0, 'skc_bid_step' => '1.00', 'skc_bump_hours' => 24, 'skc_pay_hours' => 48,
	'skc_max_photos' => 6, 'skc_photo_mb' => 5, 'skc_feature_days' => 7, 'skc_stripe_enabled' => 0, 'skc_fee_percent' => 0,
	'skc_feature_price' => 0, 'skc_feature_currency' => 'GBP',
);
$new = array();
foreach ($defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$new[$key] = $value;
if ($new)
	updateSettings($new);

if (empty($modSettings['skc_initialized']))
{
	$smcFunc['db_insert']('ignore', '{db_prefix}permissions', array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'),
		array(array(-1, 'skc_view', 1), array(0, 'skc_view', 1), array(0, 'skc_post', 1), array(2, 'skc_view', 1), array(2, 'skc_post', 1), array(2, 'skc_moderate', 1)),
		array('id_group', 'permission'));
	updateSettings(array('skc_initialized' => 1));
}

// The callable names its file, so SMF loads it before running the task (2.1 has no autotask include hook).
$skc_callable = '$sourcedir/SkullClassifieds-Subs.php|skc_task';
if (!skc_rows('SELECT id_task FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'skc_task')))
	$smcFunc['db_insert']('insert', '{db_prefix}scheduled_tasks',
		array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string', 'disabled' => 'int', 'task' => 'string', 'callable' => 'string'),
		array(time(), 0, 15, 'm', 0, 'skc_task', $skc_callable), array('id_task'));
else
	$smcFunc['db_query']('', 'UPDATE {db_prefix}scheduled_tasks SET callable = {string:callable} WHERE task = {string:task}',
		array('callable' => $skc_callable, 'task' => 'skc_task'));

// Builds before 1.1.2 registered a hook that SMF 2.1 never calls; tidy it away.
remove_integration_function('integrate_autotask_include', '$sourcedir/SkullClassifieds-Subs.php');

skc_photo_dir();
