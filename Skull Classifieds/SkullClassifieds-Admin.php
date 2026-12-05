<?php
/**
 * Skull Classifieds - admin area (Configuration > Skull Classifieds).
 *
 * @package Skull Classifieds
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/SkullClassifieds-Subs.php');

function skc_admin()
{
	global $context, $txt;

	isAllowedTo('admin_forum');
	loadLanguage('SkullClassifieds');
	loadCSSFile('SkullClassifieds.css', array('minimize' => true), 'skc');

	$subs = array('general' => 'skc_admin_general', 'categories' => 'skc_admin_categories', 'payments' => 'skc_admin_payments');
	$sa = isset($_GET['sa'], $subs[$_GET['sa']]) ? $_GET['sa'] : 'general';

	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['skc_name'],
		'description' => $txt['skc_admin_desc'],
		'tabs' => array('general' => array(), 'categories' => array(), 'payments' => array()),
	);
	$context['page_title'] = $txt['skc_name'];

	call_user_func($subs[$sa]);
}

function skc_admin_settings($sa, $config_vars)
{
	global $context, $scripturl, $sourcedir, $txt;

	require_once($sourcedir . '/ManageServer.php');

	if (isset($_GET['save']))
	{
		checkSession();
		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=classifieds;sa=' . $sa);
	}

	$context['post_url'] = $scripturl . '?action=admin;area=classifieds;sa=' . $sa . ';save';
	$context['settings_title'] = $txt['skc_admin_' . $sa];
	$context['sub_template'] = 'show_settings';
	prepareDBSettingContext($config_vars);
}

function skc_admin_general()
{
	global $txt;

	skc_admin_settings('general', array(
		array('check', 'skc_review'),
		array('check', 'skc_soft_close'),
		array('float', 'skc_bid_step', 'step' => 0.01, 'min' => 0.01, 'postinput' => $txt['skc_unit_currency']),
		array('int', 'skc_bump_hours', 'min' => 0, 'postinput' => $txt['skc_unit_hours']),
		array('int', 'skc_pay_hours', 'min' => 1, 'postinput' => $txt['skc_unit_hours']),
		'',
		array('int', 'skc_max_photos', 'min' => 1, 'max' => 20),
		array('int', 'skc_photo_mb', 'min' => 1, 'max' => 20, 'postinput' => 'MB'),
		array('int', 'skc_feature_days', 'min' => 1, 'postinput' => $txt['skc_unit_days']),
	));
}

function skc_admin_payments()
{
	global $txt, $boardurl;

	$hook = $boardurl . '/skc_stripe_webhook.php';
	skc_admin_settings('payments', array(
		array('check', 'skc_stripe_enabled', 'subtext' => function_exists('curl_init') ? '' : $txt['skc_no_curl']),
		array('password', 'skc_stripe_secret', 'subtext' => $txt['skc_stripe_secret_sub']),
		array('password', 'skc_stripe_whsec', 'subtext' => sprintf($txt['skc_stripe_whsec_sub'], skc_escape($hook))),
		array('password', 'skc_stripe_whsec_connect', 'subtext' => sprintf($txt['skc_stripe_whsec_connect_sub'], skc_escape($hook))),
		'',
		array('float', 'skc_fee_percent', 'step' => 0.1, 'min' => 0, 'max' => 50, 'postinput' => '%'),
		array('float', 'skc_feature_price', 'step' => 0.01, 'min' => 0, 'subtext' => $txt['skc_feature_price_sub']),
		array('select', 'skc_feature_currency', array_combine(skc_currencies(), skc_currencies())),
	));
}

function skc_admin_categories()
{
	global $context, $smcFunc, $scripturl, $txt;

	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession();

		$names = isset($_POST['cat_name']) && is_array($_POST['cat_name']) ? $_POST['cat_name'] : array();
		$sorts = isset($_POST['cat_sort']) && is_array($_POST['cat_sort']) ? $_POST['cat_sort'] : array();
		$delete = isset($_POST['cat_delete']) && is_array($_POST['cat_delete']) ? array_map('intval', $_POST['cat_delete']) : array();

		foreach ($names as $id => $name)
		{
			$id = (int) $id;
			$name = trim((string) $name);
			$escaped = $smcFunc['htmlspecialchars']($name, ENT_QUOTES);
			if ($id <= 0 || $name === '' || $smcFunc['strlen']($name) > 80 || $smcFunc['strlen']($escaped) > 255)
				continue;
			$smcFunc['db_query']('', 'UPDATE {db_prefix}skc_categories SET name = {string:name}, sort = {int:sort} WHERE id_cat = {int:id}',
				array('name' => $escaped, 'sort' => isset($sorts[$id]) ? (int) $sorts[$id] : 0, 'id' => $id));
		}

		// Only empty categories can be removed, so no listing is ever orphaned.
		if ($delete)
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}skc_categories
				WHERE id_cat IN ({array_int:ids})
					AND NOT EXISTS (SELECT 1 FROM {db_prefix}skc_listings AS l WHERE l.id_cat = {db_prefix}skc_categories.id_cat)',
				array('ids' => $delete));

		$new = trim(skc_input($_POST, 'cat_new'));
		$escaped = $smcFunc['htmlspecialchars']($new, ENT_QUOTES);
		if ($new !== '' && $smcFunc['strlen']($new) <= 80 && $smcFunc['strlen']($escaped) <= 255)
			$smcFunc['db_insert']('insert', '{db_prefix}skc_categories', array('name' => 'string', 'sort' => 'int'),
				array($escaped, (int) skc_input($_POST, 'cat_new_sort')), array('id_cat'));

		cache_put_data('skc_categories', null);
		redirectexit('action=admin;area=classifieds;sa=categories');
	}

	$context['skc_admin_cats'] = skc_rows('
		SELECT c.id_cat, c.name, c.sort, COUNT(l.id) AS listings
		FROM {db_prefix}skc_categories AS c
			LEFT JOIN {db_prefix}skc_listings AS l ON (l.id_cat = c.id_cat)
		GROUP BY c.id_cat, c.name, c.sort
		ORDER BY c.sort, c.id_cat');

	$context['post_url'] = $scripturl . '?action=admin;area=classifieds;sa=categories';
	loadTemplate('SkullClassifieds');
	$context['sub_template'] = 'skc_admin_categories';
}
