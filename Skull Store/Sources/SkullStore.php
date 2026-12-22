<?php
/**
 * Skull Store 1.2.0 - hooks. This is all an ordinary forum page loads.
 * SkullStoreCore.php is the shop itself; SkullStorePayments.php, SkullStoreTasks.php and SkullStoreAdmin.php load when needed.
 *
 * @package Skull Store
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

if (!defined('SKST_VERSION'))
	define('SKST_VERSION', '1.2.0');

/* =========================================================================
 * Integration hooks
 * ====================================================================== */

/** integrate_actions */
function skst_actions(&$actions)
{
	$actions['skullstore'] = array('SkullStoreCore.php', 'skst_main');
}

/** integrate_menu_buttons: placed after the member list (or calendar), not after Logout. */
function skst_buttons(&$buttons)
{
	global $scripturl;
	if (!allowedTo('skst_view'))
		return;
	$button = array('title' => skst_h(skst_shop_name()), 'href' => $scripturl . '?action=skullstore', 'show' => true, 'sub_buttons' => array(), 'icon' => 'packages');
	$after = isset($buttons['mlist']) ? 'mlist' : (isset($buttons['calendar']) ? 'calendar' : (isset($buttons['search']) ? 'search' : ''));
	if ($after === '')
	{
		$buttons['skullstore'] = $button;
		return;
	}
	$new = array();
	foreach ($buttons as $key => $value)
	{
		$new[$key] = $value;
		if ($key === $after)
			$new['skullstore'] = $button;
	}
	$buttons = $new;
}

/** integrate_load_permissions */
function skst_permissions(&$permissionGroups, &$permissionList)
{
	loadLanguage('SkullStore');
	$permissionGroups['membergroup'][] = 'skullstore';
	foreach (array('view', 'buy', 'manage') as $p)
		$permissionList['membergroup']['skst_' . $p] = array(false, 'skullstore');
}

/** integrate_admin_areas: Admin > Configuration > Skull Store. Also loads the task labels for Scheduled Tasks. */
function skst_admin_areas(&$admin_areas)
{
	global $txt;
	loadLanguage('SkullStore');
	$admin_areas['config']['areas']['skullstore'] = array(
		'label' => $txt['skst_name'],
		'file' => 'SkullStoreAdmin.php',
		'function' => 'skst_admin',
		'icon' => 'packages',
		'permission' => array('admin_forum', 'skst_manage'),
		'subsections' => array(
			'settings' => array($txt['skst_admin_settings'], 'admin_forum'),
			'categories' => array($txt['skst_admin_categories'], 'skst_manage'),
			'coupons' => array($txt['skst_admin_coupons'], 'skst_manage'),
			'shipping' => array($txt['skst_admin_shipping'], 'skst_manage'),
			'reports' => array($txt['skst_admin_reports'], 'skst_manage'),
		),
	);
}

/** integrate_credits */
function skst_credits()
{
	global $context, $txt;
	loadLanguage('SkullStore');
	$context['copyrights']['mods'][] = sprintf($txt['skst_credits'], SKST_VERSION);
}

/** integrate_whos_online */
function skst_whos_online($actions)
{
	global $txt, $scripturl;
	if (!isset($actions['action']) || $actions['action'] !== 'skullstore')
		return '';
	loadLanguage('SkullStore');
	if (!allowedTo('skst_view'))
		return '';
	if (isset($actions['sa'], $actions['id']) && $actions['sa'] === 'product')
	{
		require_once __DIR__ . '/SkullStoreCore.php';
		$p = skst_product((int) $actions['id']);
		if ($p && $p['active'])
			return sprintf($txt['skst_who_product'], $scripturl . '?action=skullstore;sa=product;id=' . (int) $p['id'], skst_h($p['title']));
	}
	return sprintf($txt['skst_who'], $scripturl . '?action=skullstore');
}

/**
 * integrate_fetch_alerts: gives store alerts their target and link text.
 * SMF uses extra['content_link'] as the address it redirects to when an alert is opened,
 * so it must be a plain URL; the alert text uses {skst_link} for the HTML link.
 */
function skst_fetch_alerts(&$alerts, &$formats)
{
	global $scripturl;
	$found = false;
	foreach ($alerts as $id => $alert)
	{
		if ($alert['content_type'] !== 'skst')
			continue;
		$found = true;
		$isProduct = in_array($alert['content_action'], array('price_drop', 'restock', 'low_stock'), true);
		$url = $scripturl . '?action=skullstore;sa=' . ($isProduct ? 'product' : 'order') . ';id=' . (int) $alert['content_id'];
		$label = isset($alert['extra']['label']) ? (string) $alert['extra']['label'] : '#' . (int) $alert['content_id'];
		if (!is_array($alerts[$id]['extra']))
			$alerts[$id]['extra'] = array();
		$alerts[$id]['extra']['content_link'] = $url;
		$alerts[$id]['extra']['skst_link'] = '<a href="' . $url . '">' . skst_h($label) . '</a>';
	}
	if ($found)
		loadLanguage('SkullStore');
}

/** integrate_bsar_triggers (Automation Rules): store events rules can react to. */
function skst_bsar_triggers(&$types)
{
	global $txt;
	loadLanguage('SkullStore');
	foreach (array('skst_order_paid', 'skst_order_fulfilled', 'skst_order_refunded', 'skst_review_added') as $t)
		if (!isset($types[$t]))
			$types[$t] = $txt['skst_bsar_' . $t];
}

/**
 * integrate_bbc_codes: [product]12[/product] shows a small product card in posts.
 * Styled inline, because topic pages do not load the store stylesheet.
 */
function skst_bbc_codes(&$codes, &$no_autolink_tags)
{
	$codes[] = array(
		'tag' => 'product',
		'type' => 'unparsed_content',
		'content' => '$1',
		'validate' => 'skst_bbc_validate',
		'block_level' => true,
		'disabled_content' => '$1',
	);
}
function skst_bbc_validate(&$tag, &$data, $disabled, $params = array())
{
	require_once __DIR__ . '/SkullStoreCore.php';
	$data = skst_bbc_card((int) trim(strip_tags((string) $data)));
}

/** integrate_simple_actions: product images need no theme templates, menu or alerts. */
function skst_simple_actions(&$actions, &$areas, &$subActions)
{
	$subActions['skullstore'] = array('image', 'photo');
}

/** integrate_pre_log_stats: nor are they page views. */
function skst_pre_log_stats(&$no_stat_actions)
{
	$no_stat_actions['skullstore'] = array('sa' => array('image', 'photo'));
}

/** integrate_delete_members: the cart and wishlist go. Orders stay, for the accounts. */
function skst_delete_members($users)
{
	global $smcFunc;
	$users = array_filter(array_map('intval', (array) $users));
	if (!$users)
		return;
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}skst_cart WHERE member IN ({array_int:u})', array('u' => $users));
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}skst_saved WHERE buyer IN ({array_int:u})', array('u' => $users));
}

/** The shop's name, as plain text. Kept in the settings, so the menu needs no language file. */
function skst_shop_name()
{
	global $modSettings, $txt;
	if (isset($modSettings['skst_shop_name']) && trim($modSettings['skst_shop_name']) !== '')
		return un_htmlspecialchars($modSettings['skst_shop_name']);
	loadLanguage('SkullStore');
	return $txt['skst_name'];
}

/** Text for the page. Databases without utf8mb4 hold emoji as codes, so those are left to work. */
function skst_h($s)
{
	$s = htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	return strpos($s, '&amp;#') === false ? $s : preg_replace('~&amp;#(\d{5,7});~', '&#$1;', $s);
}
