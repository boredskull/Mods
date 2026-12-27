<?php
/**
 * Skull Classifieds - hooks and the classifieds action.
 *
 * @package Skull Classifieds
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/SkullClassifieds-Subs.php');

/* ---------------------------------------------------------------------
 * Hooks
 * ------------------------------------------------------------------- */

function skc_actions(&$actions)
{
	$actions['classifieds'] = array('SkullClassifieds.php', 'skc_main');
}

function skc_buttons(&$buttons)
{
	global $scripturl, $txt;

	if (!allowedTo('skc_view'))
		return;
	loadCSSFile('SkullClassifieds.css', array('minimize' => true), 'skc');

	loadLanguage('SkullClassifieds');
	$button = array('classifieds' => array(
		'title' => $txt['skc_menu'],
		'href' => $scripturl . '?action=classifieds',
		'icon' => 'skc_menu',
		'show' => true,
		'sub_buttons' => array(),
	));

	// After Search, not after Logout.
	$keys = array_keys($buttons);
	$pos = array_search('search', $keys, true);
	$pos = $pos === false ? min(1, count($keys)) : $pos + 1;
	$buttons = array_slice($buttons, 0, $pos, true) + $button + array_slice($buttons, $pos, null, true);
}

function skc_permissions(&$permissionGroups, &$permissionList)
{
	loadLanguage('SkullClassifieds');
	foreach (array('skc_view', 'skc_post', 'skc_moderate') as $permission)
		$permissionList['membergroup'][$permission] = array(false, 'skc');
}

function skc_illegal_guest_permissions()
{
	global $context;
	$context['non_guest_permissions'] = array_merge($context['non_guest_permissions'], array('skc_post', 'skc_moderate'));
}

/** integrate_post_ban_permissions: a ban from posting, or a mute, covers this mod too. */
function skc_post_ban_permissions(&$denied_permissions)
{
	$denied_permissions = array_merge($denied_permissions, array('skc_post', 'skc_moderate'));
}

function skc_admin_areas(&$admin_areas)
{
	global $txt;
	loadLanguage('SkullClassifieds');

	$admin_areas['config']['areas']['classifieds'] = array(
		'label' => $txt['skc_name'],
		'file' => 'SkullClassifieds-Admin.php',
		'function' => 'skc_admin',
		'icon' => 'modifications',
		'permission' => array('admin_forum'),
		'subsections' => array(
			'general' => array($txt['skc_admin_general']),
			'categories' => array($txt['skc_admin_categories']),
			'payments' => array($txt['skc_admin_payments']),
		),
	);
}

function skc_alert_types(&$alert_types, &$group_options)
{
	loadLanguage('SkullClassifieds');
	$alert_types['skc'] = array(
		'skc_offers' => array('alert' => 'yes', 'email' => 'never'),
		'skc_bids' => array('alert' => 'yes', 'email' => 'never'),
		'skc_listings' => array('alert' => 'yes', 'email' => 'never'),
		'skc_payments' => array('alert' => 'yes', 'email' => 'never'),
		'skc_reports' => array('alert' => 'yes', 'email' => 'never', 'permission' => array('name' => 'skc_moderate', 'is_board' => false)),
	);
}

function skc_fetch_alerts(&$alerts, &$formats)
{
	global $txt, $scripturl;

	$loaded = false;
	foreach ($alerts as $id => $alert)
	{
		if ($alert['content_type'] !== 'skc')
			continue;

		if (!$loaded)
		{
			loadLanguage('SkullClassifieds');
			$loaded = true;
		}

		$extra = $alert['extra'];
		if (is_string($extra))
			$extra = json_decode($extra, true);
		if (!is_array($extra))
			$extra = array();
		$url = $scripturl . '?action=classifieds;sa=view;id=' . (int) $alert['content_id'];

		// fetch_alerts() selects the sender as sender_id / sender_name (not id_member_started / member_name).
		$sender_id = !empty($alert['sender_id']) ? (int) $alert['sender_id'] : 0;
		$sender_name = isset($alert['sender_name']) && $alert['sender_name'] !== '' ? $alert['sender_name'] : '';
		if ($sender_id && $sender_name !== '')
			$member = '<a href="' . $scripturl . '?action=profile;u=' . $sender_id . '">' . $sender_name . '</a>';
		elseif ($sender_name !== '')
			$member = '<strong>' . $sender_name . '</strong>';
		else
			$member = $txt['skc_someone'];

		$key = 'skc_alert_' . $alert['content_action'];
		$alerts[$id]['text'] = strtr(isset($txt[$key]) ? $txt[$key] : $txt['skc_alert_generic'], array(
			'{member}' => $member,
			'{listing}' => '<a href="' . $url . '">' . (isset($extra['title']) ? $extra['title'] : '') . '</a>',
			'{amount}' => isset($extra['amount']) ? $extra['amount'] : '',
		));
		$alerts[$id]['target_href'] = $url;
		$alerts[$id]['icon'] = '<span class="main_icons skc_menu"></span>';
	}
}

function skc_whos_online($actions)
{
	global $txt, $scripturl;

	if (empty($actions['action']) || $actions['action'] !== 'classifieds')
		return '';

	loadLanguage('SkullClassifieds');
	if (isset($actions['sa'], $actions['id']) && $actions['sa'] === 'view' && allowedTo('skc_view'))
		return sprintf($txt['skc_who_view'], $scripturl . '?action=classifieds;sa=view;id=' . (int) $actions['id']);

	return sprintf($txt['skc_who'], $scripturl . '?action=classifieds');
}

function skc_credits()
{
	global $context, $txt;
	loadLanguage('SkullClassifieds');
	$context['credits_modifications'][] = sprintf($txt['skc_credits'], SKC_VERSION);
}

/* ---------------------------------------------------------------------
 * The action
 * ------------------------------------------------------------------- */

function skc_main()
{
	global $context, $txt, $scripturl, $user_info, $sourcedir;

	loadLanguage('SkullClassifieds');
	isAllowedTo('skc_view');
	loadTemplate('SkullClassifieds');
	loadCSSFile('SkullClassifieds.css', array('minimize' => true), 'skc');
	require_once($sourcedir . '/SkullClassifieds-Stripe.php');

	$context['page_title'] = $txt['skc_name'];
	$context['linktree'][] = array('url' => $scripturl . '?action=classifieds', 'name' => $txt['skc_name']);
	$context['skc_categories'] = skc_categories();
	$context['skc_mod'] = !$user_info['is_guest'] && allowedTo('skc_moderate');
	$context['skc_post'] = !$user_info['is_guest'] && allowedTo('skc_post');
	$context['skc_kinds'] = array('sale', 'auction', 'wanted', 'swap', 'giveaway');
	$context['skc_delivery'] = array('collection', 'shipping', 'either');
	$context['skc_conditions'] = array('new', 'used', 'refurbished', 'parts', 'any');
	$context['skc_stripe'] = skc_stripe_enabled();

	$sa = skc_input($_GET, 'sa');
	$id = (int) skc_input($_GET, 'id');

	if ($sa === 'photo')
		skc_photo_output($id, !empty($_GET['thumb']));

	// Catch-up for quiet forums where the scheduled task rarely fires.
	skc_catch_up();

	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		skc_member();
		checkSession('post');

		if ($sa === 'save')
			skc_save($id);
		elseif (in_array($sa, array('offer', 'counter', 'accept', 'decline', 'withdraw'), true))
			skc_offer($id, $sa);
		elseif ($sa === 'pay' || $sa === 'feature_buy')
			skc_pay_start($id, $sa === 'pay' ? 'item' : 'feature');
		elseif ($sa === 'connect' || $sa === 'dashboard')
			skc_stripe_connect($sa);
		else
			skc_change($id, $sa);
		return;
	}

	if ($sa === 'new' || $sa === 'edit')
		skc_form($id, $sa === 'edit');
	elseif ($sa === 'view')
		skc_view($id);
	elseif ($sa === 'payouts')
		skc_payouts_page();
	elseif (skc_input($_GET, 'scope') === 'orders')
		skc_orders_page();
	else
		skc_browse();
}

/** Load a listing the current member may see. */
function skc_listing($id)
{
	global $user_info, $context;

	$rows = skc_rows('
		SELECT l.*, m.real_name AS seller, m.date_registered AS seller_since
		FROM {db_prefix}skc_listings AS l
			LEFT JOIN {db_prefix}members AS m ON (m.id_member = l.owner)
		WHERE l.id = {int:id}', array('id' => (int) $id));

	if (!$rows || (!in_array($rows[0]['status'], skc_public_states(), true) && (int) $rows[0]['owner'] !== (int) $user_info['id'] && empty($context['skc_mod'])))
		skc_error('missing');

	foreach (array('id', 'owner', 'price', 'bidder', 'revision', 'soft_close', 'extensions', 'terms', 'reserved_for', 'deal_price',
		'created', 'expires', 'duration', 'id_cat', 'bumped', 'featured_until', 'reserved_until', 'notified', 'seller_since') as $int)
		$rows[0][$int] = (int) $rows[0][$int];

	// The seller's account may have been deleted.
	if ($rows[0]['seller'] === null)
	{
		global $txt;
		$rows[0]['seller'] = $txt['guest_title'];
	}

	return $rows[0];
}

function skc_photos($listing)
{
	return skc_rows('
		SELECT id, width, height FROM {db_prefix}skc_photos
		WHERE listing = {int:id} ORDER BY sort, id', array('id' => (int) $listing));
}

/** Owners (and classifieds moderators) may edit a live listing that has no bids. */
function skc_editable($row)
{
	global $user_info, $context;

	$owner = $row['owner'] === (int) $user_info['id'];
	if ((!$owner && empty($context['skc_mod'])) || $row['bidder'] || !in_array($row['status'], array('open', 'pending'), true) || $row['expires'] <= time())
		skc_error('stale');
}

function skc_form($id, $edit)
{
	global $context, $sourcedir, $txt, $scripturl;

	skc_member();
	isAllowedTo('skc_post');

	$row = array();
	$context['skc_photos'] = array();
	if ($edit)
	{
		$row = skc_listing($id);
		skc_editable($row);
		$context['skc_photos'] = skc_photos($id);
	}

	if (!$context['skc_categories'])
		skc_error('no_categories');

	$context['skc_item'] = $row;
	$context['skc_max_photos'] = max(1, min(20, (int) skc_setting('skc_max_photos', 6)));
	$context['skc_photo_mb'] = max(1, min(20, (int) skc_setting('skc_photo_mb', 5)));

	// The standard SMF editor, so BBCode, smileys and any editor mods work here too.
	require_once($sourcedir . '/Subs-Post.php');
	require_once($sourcedir . '/Subs-Editor.php');
	$value = $row ? un_preparsecode($row['description']) : '';
	$value = str_replace(array('<br>', '<br />'), "\n", $value);
	create_control_richedit(array(
		'id' => 'description',
		'value' => $value,
		'width' => '100%',
		'height' => '220px',
		'labels' => array('post_button' => $txt['skc_save']),
		'preview_type' => 0,
		'required' => true,
		'form' => 'skc_listing_form',
	));
	$context['post_box_name'] = 'description';

	$context['page_title'] = $edit ? $txt['skc_edit'] : $txt['skc_new_ad'];
	$context['linktree'][] = array('url' => $scripturl . '?action=classifieds;sa=' . ($edit ? 'edit;id=' . $id : 'new'), 'name' => $context['page_title']);
	$context['sub_template'] = 'skc_form';
}

function skc_view($id)
{
	global $context, $user_info, $scripturl, $smcFunc;

	$row = skc_listing($id);
	$me = (int) $user_info['id'];
	$owner = !$user_info['is_guest'] && $row['owner'] === $me;

	// Returning from Stripe Checkout: confirm directly instead of waiting for the webhook.
	$paid = skc_input($_GET, 'paid');
	if ($paid !== '' && !$user_info['is_guest'] && preg_match('/^cs_[A-Za-z0-9_]{10,250}$/D', $paid))
	{
		skc_stripe_sync($paid);
		$row = skc_listing($id);
	}

	$row['description_html'] = parse_bbc($row['description'], true, 'skc' . $row['id'] . '-' . $row['revision']);
	$context['skc_item'] = $row;
	$context['skc_photos'] = skc_photos($id);
	$context['page_title'] = $row['title'];
	$context['linktree'][] = array('url' => $scripturl . '?action=classifieds;sa=view;id=' . $id, 'name' => $row['title']);

	$context['skc_watched'] = !$user_info['is_guest'] && (bool) skc_rows('SELECT listing FROM {db_prefix}skc_watches WHERE listing = {int:id} AND id_member = {int:m}', array('id' => $id, 'm' => $me));

	$context['skc_offers'] = array();
	if (!$user_info['is_guest'] && $row['kind'] === 'sale' && $row['status'] === 'open' && $row['expires'] > time())
		$context['skc_offers'] = skc_rows('
			SELECT o.buyer, o.amount, o.turn, m.real_name
			FROM {db_prefix}skc_offers AS o
				LEFT JOIN {db_prefix}members AS m ON (m.id_member = o.buyer)
			WHERE o.listing = {int:id} AND o.terms = {int:terms}' . ($owner ? '' : ' AND o.buyer = {int:buyer}') . '
			ORDER BY o.amount DESC, o.buyer',
			array('id' => $id, 'terms' => $row['terms'], 'buyer' => $me));

	$context['skc_bids'] = $row['kind'] === 'auction' ? skc_rows('
		SELECT b.bidder, b.amount, b.bid_time, m.real_name
		FROM {db_prefix}skc_bids AS b
			LEFT JOIN {db_prefix}members AS m ON (m.id_member = b.bidder)
		WHERE b.listing = {int:id}
		ORDER BY b.amount DESC, b.bid_time DESC
		LIMIT 20', array('id' => $id)) : array();

	$context['skc_bid_count'] = 0;
	if ($row['kind'] === 'auction')
	{
		$count = skc_rows('SELECT COUNT(*) AS c FROM {db_prefix}skc_bids WHERE listing = {int:id}', array('id' => $id));
		$context['skc_bid_count'] = (int) $count[0]['c'];
	}

	// Payment state for the two participants.
	$context['skc_order'] = null;
	$buyer = skc_listing_buyer($row);
	if (!$user_info['is_guest'] && ($owner || ($buyer && $buyer === $me)))
	{
		$orders = skc_rows('
			SELECT id, status, amount, currency, paid_time FROM {db_prefix}skc_orders
			WHERE listing = {int:id} AND type = {string:item} AND status IN ({array_string:states})
			ORDER BY id DESC LIMIT 1', array('id' => $id, 'item' => 'item', 'states' => array('paid', 'refunded', 'pending')));
		$context['skc_order'] = $orders ? $orders[0] : null;
	}

	$context['skc_payable'] = $buyer && $buyer === $me && skc_can_pay($row) && (!$context['skc_order'] || $context['skc_order']['status'] === 'pending');
	$context['skc_seller_card'] = $context['skc_stripe'] && skc_seller_ready($row['owner']) && in_array($row['kind'], array('sale', 'auction'), true);
	$context['skc_feature_price'] = $context['skc_stripe'] ? (int) round(((float) skc_setting('skc_feature_price', 0)) * 100) : 0;

	$bump_hours = (int) skc_setting('skc_bump_hours', 24);
	$context['skc_can_bump'] = $owner && $bump_hours > 0 && $row['status'] === 'open' && $row['expires'] > time() && time() - $row['bumped'] >= $bump_hours * 3600;
	$context['skc_next_bump'] = $bump_hours > 0 ? $row['bumped'] + $bump_hours * 3600 : 0;

	$context['sub_template'] = 'skc_view';
}

/** The member who has won or reserved a listing, if any. */
function skc_listing_buyer($row)
{
	if ($row['status'] === 'reserved' && $row['reserved_for'])
		return $row['reserved_for'];
	if (in_array($row['status'], array('sold', 'closed'), true) && $row['reserved_for'])
		return $row['reserved_for'];
	if ($row['kind'] === 'auction' && $row['bidder'] && ($row['expires'] <= time() || $row['status'] === 'sold'))
		return $row['bidder'];
	return 0;
}

function skc_browse()
{
	global $context, $user_info, $scripturl, $smcFunc;

	$scope = skc_input($_GET, 'scope');
	$where = array();
	$p = array('open' => 'open', 'reserved' => 'reserved', 'now' => time(), 'm' => (int) $user_info['id']);
	$join = '';

	if ($scope === 'queue')
	{
		skc_member();
		isAllowedTo('skc_moderate');
		$where[] = '(l.status IN ({string:pending}, {string:hidden}) OR l.report != {string:empty})';
		$p += array('pending' => 'pending', 'hidden' => 'hidden', 'empty' => '');
	}
	elseif ($scope === 'offers')
	{
		skc_member();
		$join = ' LEFT JOIN {db_prefix}skc_offers AS o ON (o.listing = l.id AND o.buyer = {int:m} AND o.terms = l.terms)';
		$where[] = '((o.buyer = {int:m} AND l.status = {string:open} AND l.expires > {int:now}) OR (l.reserved_for = {int:m} AND l.status IN ({string:reserved}, {string:closed}, {string:sold})))';
		$p += array('closed' => 'closed', 'sold' => 'sold');
	}
	elseif ($scope === 'bids')
	{
		skc_member();
		$where[] = 'l.bidder = {int:m} AND l.status IN ({string:open}, {string:sold})';
		$p['sold'] = 'sold';
	}
	elseif ($scope === 'mine')
	{
		skc_member();
		$where[] = 'l.owner = {int:m}';
	}
	elseif ($scope === 'watch')
	{
		skc_member();
		$join = ' INNER JOIN {db_prefix}skc_watches AS w ON (w.listing = l.id AND w.id_member = {int:m})';
		$where[] = 'l.status IN ({array_string:visible})';
		$p['visible'] = skc_public_states();
	}
	else
	{
		$scope = '';
		$where[] = 'l.status IN ({string:open}, {string:reserved}) AND l.expires > {int:now}';
	}

	$filters = array();
	foreach (array('cat', 'kind', 'delivery', 'town', 'q') as $key)
	{
		// Normalise to SMF's stored form (htmlspecialchars) whether or not the input arrived escaped.
		$value = $smcFunc['htmlspecialchars']($smcFunc['substr'](un_htmlspecialchars(skc_input($_GET, $key)), 0, 100), ENT_QUOTES);
		if ($value === '')
			continue;

		if ($key === 'q' || $key === 'town')
		{
			$filters[$key] = $value;
			$p[$key] = '%' . skc_like($smcFunc['strtolower']($value)) . '%';
			$where[] = 'LOWER(l.' . ($key === 'q' ? 'title' : 'town') . ') LIKE {string:' . $key . '}';
		}
		elseif ($key === 'cat' && isset($context['skc_categories'][(int) $value]))
		{
			$filters[$key] = (int) $value;
			$p['cat'] = (int) $value;
			$where[] = 'l.id_cat = {int:cat}';
		}
		elseif ($key === 'kind' && in_array($value, $context['skc_kinds'], true))
		{
			$filters[$key] = $value;
			$p['kind'] = $value;
			$where[] = 'l.kind = {string:kind}';
		}
		elseif ($key === 'delivery' && in_array($value, array('collection', 'shipping'), true))
		{
			$filters[$key] = $value;
			$p['methods'] = array($value, 'either');
			$where[] = 'l.delivery IN ({array_string:methods})';
		}
	}

	$sql_where = implode(' AND ', $where);
	$count = skc_rows('SELECT COUNT(*) AS c FROM {db_prefix}skc_listings AS l' . $join . ' WHERE ' . $sql_where, $p);
	$total = (int) $count[0]['c'];

	$per_page = 20;
	$context['start'] = max(0, (int) skc_input($_GET, 'start'));
	$base = $scripturl . '?action=classifieds' . ($scope !== '' ? ';scope=' . $scope : '');
	foreach ($filters as $key => $value)
		$base .= ';' . $key . '=' . urlencode(un_htmlspecialchars((string) $value));
	$context['page_index'] = constructPageIndex($base, $context['start'], $total, $per_page);

	$p['start'] = $context['start'];
	$p['per'] = $per_page;
	$order = $scope === '' ? 'CASE WHEN l.featured_until > {int:now} THEN 1 ELSE 0 END DESC, l.bumped DESC, l.id DESC' : 'l.id DESC';

	$context['skc_rows'] = skc_rows('
		SELECT l.id, l.title, l.kind, l.town, l.price, l.currency, l.status, l.expires, l.bidder, l.owner, l.featured_until, l.id_cat,
			(SELECT ph.id FROM {db_prefix}skc_photos AS ph WHERE ph.listing = l.id ORDER BY ph.sort, ph.id LIMIT 1) AS cover' .
			($scope === 'watch' ? ', w.baseline, w.currency AS baseline_currency' : '') . '
		FROM {db_prefix}skc_listings AS l' . $join . '
		WHERE ' . $sql_where . '
		ORDER BY ' . $order . '
		LIMIT {int:start}, {int:per}', $p);

	$context['skc_total'] = $total;
	$context['skc_filters'] = $filters;
	$context['skc_scope'] = $scope;
	$context['sub_template'] = 'skc_index';

	if ($context['skc_mod'])
	{
		$queue = skc_rows('SELECT COUNT(*) AS c FROM {db_prefix}skc_listings WHERE status = {string:pending} OR report != {string:empty}', array('pending' => 'pending', 'empty' => ''));
		$context['skc_queue_count'] = (int) $queue[0]['c'];
	}
}

/* ---------------------------------------------------------------------
 * Saving a listing
 * ------------------------------------------------------------------- */

function skc_save($id)
{
	global $context, $smcFunc, $modSettings, $user_info, $sourcedir;

	isAllowedTo('skc_post');
	require_once($sourcedir . '/Subs-Post.php');

	$old = null;
	if ($id)
	{
		$old = skc_listing($id);
		skc_editable($old);
	}
	$me = (int) $user_info['id'];
	$by_owner = !$old || $old['owner'] === $me;

	$data = array();
	foreach (array('title' => 100, 'town' => 80) as $key => $limit)
	{
		$value = skc_input($_POST, $key);
		if ($smcFunc['strlen']($value) > $limit || ($value === '' && $key === 'title'))
			skc_error($key === 'title' ? 'title_error' : 'invalid');
		$data[$key] = $smcFunc['htmlspecialchars']($value, ENT_QUOTES);

		// Quotes and ampersands grow when escaped; keep within the 255-character columns.
		if ($smcFunc['strlen']($data[$key]) > 255)
			skc_error($key === 'title' ? 'title_error' : 'invalid');
	}

	$description = skc_input($_POST, 'description');
	if ($description === '' || $smcFunc['strlen']($description) > 8000)
		skc_error('description_error');
	$description = $smcFunc['htmlspecialchars']($description, ENT_QUOTES);
	preparsecode($description);
	$data['description'] = $description;

	foreach (array('kind' => $context['skc_kinds'], 'condition_name' => $context['skc_conditions'], 'delivery' => $context['skc_delivery'], 'currency' => skc_currencies()) as $key => $allowed)
	{
		$data[$key] = skc_input($_POST, $key);
		if (!in_array($data[$key], $allowed, true))
			skc_error('invalid');
	}

	$data['id_cat'] = (int) skc_input($_POST, 'cat');
	if (!isset($context['skc_categories'][$data['id_cat']]) && (!$old || $old['id_cat'] !== $data['id_cat']))
		skc_error('invalid');

	$price = skc_input($_POST, 'price');
	$data['price'] = in_array($data['kind'], array('sale', 'auction'), true) || ($data['kind'] === 'wanted' && $price !== '') ? skc_cents($price === '' ? '0' : $price) : 0;
	if (in_array($data['kind'], array('sale', 'auction'), true) && $data['price'] <= 0)
		skc_error('price_error');

	// A moderator tidying someone else's ad keeps its current state.
	if (!$by_owner)
		$data['status'] = $old['status'];
	else
		$data['status'] = !empty($modSettings['skc_review']) && !$context['skc_mod'] ? 'pending' : 'open';

	// Photos: removals, cover choice and new uploads.
	$max = max(1, min(20, (int) skc_setting('skc_max_photos', 6)));
	$existing = $old ? skc_photos($id) : array();
	$existing_ids = array_map('intval', array_column($existing, 'id'));
	$remove = isset($_POST['remove_photo']) && is_array($_POST['remove_photo']) ? array_values(array_intersect($existing_ids, array_map('intval', $_POST['remove_photo']))) : array();
	$room = $max - (count($existing_ids) - count($remove));
	$uploads = skc_process_uploads(max(0, $room));

	$types = array('title' => 'string', 'town' => 'string', 'description' => 'string', 'kind' => 'string', 'condition_name' => 'string',
		'delivery' => 'string', 'currency' => 'string', 'id_cat' => 'int', 'price' => 'int', 'status' => 'string');

	if (!$old)
	{
		$days = skc_input($_POST, 'days');
		if (!in_array($days, array('3', '7', '14', '30'), true))
			skc_error('invalid');

		$now = time();
		$data += array('created' => $now, 'expires' => $now + 86400 * (int) $days, 'duration' => (int) $days, 'owner' => $me,
			'revision' => 1, 'soft_close' => (int) !empty($modSettings['skc_soft_close']), 'bumped' => $now, 'category' => '', 'photo' => '', 'report' => '');
		$types += array('created' => 'int', 'expires' => 'int', 'duration' => 'int', 'owner' => 'int', 'revision' => 'int',
			'soft_close' => 'int', 'bumped' => 'int', 'category' => 'string', 'photo' => 'string', 'report' => 'string');

		$row = array();
		foreach ($types as $key => $type)
			$row[] = $data[$key];

		$smcFunc['db_insert']('insert', '{db_prefix}skc_listings', $types, array($row), array('id'));
		$id = (int) $smcFunc['db_insert_id']('{db_prefix}skc_listings', 'id');
	}
	else
	{
		$sets = array();
		foreach ($types as $key => $type)
			$sets[] = $key . ' = {' . $type . ':' . $key . '}';
		$sets[] = 'terms = terms + 1';

		if (!skc_update($id, $sets, $data, true, false))
		{
			foreach ($uploads as $photo)
				skc_delete_photo_files($photo['file']);
			skc_error('stale');
		}
	}

	skc_save_photos($id, $existing, $remove, $uploads, (int) skc_input($_POST, 'cover'));

	if ($data['status'] === 'pending' && $by_owner)
		skc_alert_moderators('pending', $id, $data['title']);

	call_integration_hook('integrate_skull_classifieds_saved', array($id, $data['status']));
	redirectexit('action=classifieds;sa=view;id=' . $id);
}

function skc_save_photos($id, $existing, $remove, $uploads, $cover)
{
	global $smcFunc;

	if ($remove)
	{
		foreach (skc_rows('SELECT file FROM {db_prefix}skc_photos WHERE listing = {int:id} AND id IN ({array_int:ids})', array('id' => $id, 'ids' => $remove)) as $row)
			skc_delete_photo_files($row['file']);
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}skc_photos WHERE listing = {int:id} AND id IN ({array_int:ids})', array('id' => $id, 'ids' => $remove));
	}

	$sort = count($existing) + 1;
	$rows = array();
	foreach ($uploads as $photo)
		$rows[] = array($id, $photo['file'], $photo['mime'], $photo['width'], $photo['height'], $sort++);

	if ($rows)
		$smcFunc['db_insert']('insert', '{db_prefix}skc_photos',
			array('listing' => 'int', 'file' => 'string', 'mime' => 'string', 'width' => 'int', 'height' => 'int', 'sort' => 'int'),
			$rows, array('id'));

	if ($cover > 0)
	{
		$smcFunc['db_query']('', 'UPDATE {db_prefix}skc_photos SET sort = sort + 1 WHERE listing = {int:id}', array('id' => $id));
		$smcFunc['db_query']('', 'UPDATE {db_prefix}skc_photos SET sort = 0 WHERE listing = {int:id} AND id = {int:cover}', array('id' => $id, 'cover' => $cover));
	}
}

/**
 * Optimistic update: only applies when the listing still has the revision the member saw.
 */
function skc_update($id, $sets, $params, $active = false, $fail = true)
{
	global $smcFunc;

	$sets[] = 'revision = revision + 1';
	$params += array('id' => $id, 'prior' => (int) skc_input($_POST, 'revision'), 'now' => time());
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}skc_listings
		SET ' . implode(', ', $sets) . '
		WHERE id = {int:id} AND revision = {int:prior}' . ($active ? ' AND expires > {int:now}' : ''), $params);

	$updated = (bool) $smcFunc['db_affected_rows']();
	if (!$updated && $fail)
		skc_error('stale');
	return $updated;
}

function skc_has_paid_order($id)
{
	return (bool) skc_rows('SELECT id FROM {db_prefix}skc_orders WHERE listing = {int:id} AND type = {string:item} AND status = {string:paid} LIMIT 1',
		array('id' => $id, 'item' => 'item', 'paid' => 'paid'));
}

/* ---------------------------------------------------------------------
 * Listing actions (watch, bid, buy, report, owner and moderator tools)
 * ------------------------------------------------------------------- */

function skc_change($id, $action)
{
	global $smcFunc, $context, $user_info, $modSettings;

	$row = skc_listing($id);
	$me = (int) $user_info['id'];
	$owner = $me === $row['owner'];
	$now = time();
	$active = $row['expires'] > $now;
	$alerts = array();
	$then = '';

	if ($action === 'watch' || $action === 'unwatch')
	{
		if ($action === 'watch')
			$smcFunc['db_insert']('ignore', '{db_prefix}skc_watches',
				array('id_member' => 'int', 'listing' => 'int', 'baseline' => 'int', 'currency' => 'string'),
				array($me, $id, $row['kind'] === 'sale' ? $row['price'] : 0, $row['currency']), array('id_member', 'listing'));
		else
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}skc_watches WHERE id_member = {int:m} AND listing = {int:id}', array('m' => $me, 'id' => $id));

		redirectexit('action=classifieds;sa=view;id=' . $id);
	}

	if ((int) skc_input($_POST, 'revision') !== $row['revision'])
		skc_error('stale');

	$sets = array();
	$params = array();
	$live = false;
	$amount = array('amount' => skc_money($row['price'], $row['currency']));

	if ($action === 'bid')
	{
		if ($owner || $row['kind'] !== 'auction' || $row['status'] !== 'open' || !$active || $row['bidder'] === $me)
			skc_error('stale');
		isAllowedTo('skc_post');

		$bid = skc_cents(skc_input($_POST, 'bid'));
		$minimum = $row['bidder'] ? $row['price'] + skc_bid_step() : $row['price'];
		if ($bid < max(1, $minimum))
			skc_error('amount_error');

		$sets = array('price = {int:price}', 'bidder = {int:member}');
		$params = array('price' => $bid, 'member' => $me);
		if ($row['soft_close'] && $row['extensions'] < 3 && $row['expires'] - $now <= 120)
		{
			$sets[] = 'expires = expires + 120';
			$sets[] = 'extensions = extensions + 1';
		}
		$live = true;
		$amount = array('amount' => skc_money($bid, $row['currency']));
		$alerts[] = array(array($row['owner']), 'bid');
		if ($row['bidder'])
			$alerts[] = array(array($row['bidder']), 'outbid');
	}
	elseif ($action === 'buy')
	{
		if ($owner || $row['kind'] !== 'sale' || $row['status'] !== 'open' || !$active)
			skc_error('stale');
		isAllowedTo('skc_post');

		$hours = max(1, (int) skc_setting('skc_pay_hours', 48));
		$sets = array('status = {string:reserved}', 'reserved_for = {int:member}', 'deal_price = price', 'reserved_until = {int:until}', 'terms = terms + 1');
		$params = array('reserved' => 'reserved', 'member' => $me, 'until' => $now + $hours * 3600);
		$live = true;
		$alerts[] = array(array($row['owner']), 'bought');
		if ($context['skc_stripe'] && skc_seller_ready($row['owner']))
			$then = 'pay';
	}
	elseif ($action === 'report')
	{
		if ($owner || $row['report'] !== '' || !in_array($row['status'], skc_public_states(), true))
			skc_error('stale');

		$reason = skc_input($_POST, 'reason');
		if ($reason === '' || $smcFunc['strlen']($reason) > 240)
			skc_error('invalid');

		$params = array('reason' => $smcFunc['htmlspecialchars']($reason, ENT_QUOTES));
		if ($smcFunc['strlen']($params['reason']) > 1000)
			skc_error('invalid');
		$sets = array('report = {string:reason}');
	}
	else
	{
		$allowed = skc_allowed_actions($row, $owner);
		if (!isset($allowed[$action]))
			skc_error('stale');

		list($sets, $params, $live) = $allowed[$action];

		$to_owner = array('approve' => 'approved', 'hide' => 'hidden', 'feature' => 'featured');
		if (isset($to_owner[$action]))
			$alerts[] = array(array($row['owner']), $to_owner[$action]);
		if ($action === 'reopen' && $row['reserved_for'])
			$alerts[] = array(array($row['reserved_for']), 'released');
	}

	skc_update($id, $sets, $params, $live);

	// Alert moderators only once the report is actually stored.
	if ($action === 'report')
		skc_alert_moderators('reported', $id, $row['title']);

	// A reservation that has gone must not stay payable through an old checkout page.
	if (in_array($action, array('reopen', 'close', 'hide'), true))
		skc_cancel_checkouts($id);

	if ($action === 'bid')
		$smcFunc['db_insert']('insert', '{db_prefix}skc_bids',
			array('listing' => 'int', 'bidder' => 'int', 'amount' => 'int', 'bid_time' => 'int'),
			array($id, $me, $params['price'], $now), array('id_bid'));

	foreach ($alerts as $alert)
		skc_alert($alert[0], $alert[1], $id, $row['title'], $amount);

	call_integration_hook('integrate_skull_classifieds_changed', array($id, $action, $me));

	if ($then === 'pay')
		skc_pay_start($id, 'item', true);

	redirectexit('action=classifieds;sa=view;id=' . $id);
}

/**
 * Owner and moderator state changes: action => array(sets, params, require-active).
 */
function skc_allowed_actions($row, $owner)
{
	global $context, $modSettings;

	$now = time();
	$active = $row['expires'] > $now;
	$review = !empty($modSettings['skc_review']) && empty($context['skc_mod']) ? 'pending' : 'open';
	$a = array();

	if ($owner)
	{
		if ($active && $row['status'] === 'open' && $row['kind'] !== 'auction')
			$a['reserve'] = array(array('status = {string:s}', 'reserved_for = 0', 'reserved_until = 0'), array('s' => 'reserved'), true);

		if ($active && $row['status'] === 'reserved' && !skc_has_paid_order($row['id']))
			$a['reopen'] = array(array('status = {string:s}', 'terms = terms + 1', 'reserved_for = 0', 'deal_price = 0', 'reserved_until = 0'), array('s' => 'open'), true);

		// Close works after expiry too, so finished deals never get stuck as "Expired".
		if (in_array($row['status'], array('open', 'reserved'), true) && (!$row['bidder'] || !$active))
			$a['close'] = array(array('status = {string:s}', 'reserved_until = 0'), array('s' => 'closed'), false);

		// Relist an ad that ran out or was closed without a sale.
		if (!$row['bidder'] && ($row['status'] === 'closed' || ($row['status'] === 'open' && !$active)) && !skc_has_paid_order($row['id']))
		{
			$days = $row['duration'] > 0 ? $row['duration'] : 14;
			$a['relist'] = array(array('status = {string:s}', 'expires = {int:until}', 'bumped = {int:now}', 'terms = terms + 1', 'extensions = 0',
				'notified = 0', 'reserved_for = 0', 'deal_price = 0', 'reserved_until = 0'), array('s' => $review, 'until' => $now + $days * 86400, 'now' => $now), false);
		}

		$hours = (int) skc_setting('skc_bump_hours', 24);
		if ($hours > 0 && $active && $row['status'] === 'open' && $now - $row['bumped'] >= $hours * 3600)
			$a['bump'] = array(array('bumped = {int:now}'), array('now' => $now), true);
	}

	if (!empty($context['skc_mod']))
	{
		// Approval starts the clock, so time in the queue does not eat into the listing.
		if ($row['status'] === 'pending')
		{
			$days = $row['duration'] > 0 ? $row['duration'] : 14;
			$a['approve'] = array(array('status = {string:s}', 'expires = {int:until}', 'bumped = {int:now}'), array('s' => 'open', 'until' => $now + $days * 86400, 'now' => $now), false);
		}

		// Hiding remembers the state, so unhiding a sold, reserved or pending ad never puts it back on sale.
		if ($row['status'] !== 'hidden')
			$a['hide'] = array(array('status = {string:s}', 'report = {string:blank}', 'hidden_from = {string:from}'),
				array('s' => 'hidden', 'blank' => '', 'from' => $row['status']), false);
		else
		{
			$back = isset($row['hidden_from']) && in_array($row['hidden_from'], array('open', 'pending', 'reserved', 'closed', 'sold'), true)
				? $row['hidden_from'] : (skc_has_paid_order($row['id']) ? 'sold' : 'open');
			$a['unhide'] = array(array('status = {string:s}', 'hidden_from = {string:blank}'), array('s' => $back, 'blank' => ''), false);
		}

		if ($row['report'] !== '')
			$a['dismiss'] = array(array('report = {string:blank}'), array('blank' => ''), false);

		if (in_array($row['status'], array('open', 'reserved'), true) && $active)
		{
			if ($row['featured_until'] > $now)
				$a['unfeature'] = array(array('featured_until = 0'), array(), false);
			else
				$a['feature'] = array(array('featured_until = {int:until}'), array('until' => $now + max(1, (int) skc_setting('skc_feature_days', 7)) * 86400), false);
		}
	}

	return $a;
}

/* ---------------------------------------------------------------------
 * Private offers
 * ------------------------------------------------------------------- */

function skc_offer($id, $action)
{
	global $user_info, $smcFunc;

	isAllowedTo('skc_post');
	$row = skc_listing($id);
	$me = (int) $user_info['id'];
	$owner = $me === $row['owner'];
	$buyer = $owner ? (int) skc_input($_POST, 'buyer') : $me;

	if ($buyer <= 0 || $buyer === $row['owner'] || $row['kind'] !== 'sale' || $row['status'] !== 'open' || $row['expires'] <= time())
		skc_error('stale');

	$params = array('id' => $id, 'buyer' => $buyer, 'terms' => $row['terms']);
	$offers = skc_rows('SELECT amount, turn FROM {db_prefix}skc_offers WHERE listing = {int:id} AND buyer = {int:buyer} AND terms = {int:terms}', $params);
	$turn = $offers ? $offers[0]['turn'] : '';
	$my_turn = $owner ? 'seller' : 'buyer';

	if ($action === 'offer' && ($owner || $turn !== ''))
		skc_error('stale');
	if ($action === 'withdraw' && ($owner || $turn === ''))
		skc_error('stale');
	if (in_array($action, array('counter', 'accept', 'decline'), true) && $turn !== $my_turn)
		skc_error('stale');

	$amount = 0;
	if ($action === 'offer' || $action === 'counter')
	{
		$amount = skc_cents(skc_input($_POST, 'offer_amount'));
		if (!$amount)
			skc_error('amount_error');
	}

	$sets = array();
	if ($action === 'accept')
	{
		$hours = max(1, (int) skc_setting('skc_pay_hours', 48));
		$sets = array('status = {string:reserved}', 'reserved_for = {int:buyer}', 'deal_price = {int:amount}', 'reserved_until = {int:until}');
		$params += array('reserved' => 'reserved', 'amount' => (int) $offers[0]['amount'], 'until' => time() + $hours * 3600);
	}

	if ((int) skc_input($_POST, 'revision') !== $row['revision'])
		skc_error('stale');

	$smcFunc['db_transaction']('begin');
	if (!skc_update($id, $sets, $params, true, false))
	{
		$smcFunc['db_transaction']('rollback');
		skc_error('stale');
	}

	if ($action === 'offer' || $action === 'counter')
		$smcFunc['db_insert']('replace', '{db_prefix}skc_offers',
			array('listing' => 'int', 'buyer' => 'int', 'terms' => 'int', 'amount' => 'int', 'turn' => 'string'),
			array($id, $buyer, $row['terms'], $amount, $owner ? 'buyer' : 'seller'), array('listing', 'buyer'));
	else
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}skc_offers WHERE listing = {int:id} AND buyer = {int:buyer}', $params);

	$smcFunc['db_transaction']('commit');

	// Tell the other side.
	$other = $owner ? $buyer : $row['owner'];
	$events = array('offer' => 'offer', 'counter' => 'counter', 'accept' => 'accepted', 'decline' => 'declined', 'withdraw' => 'withdrawn');
	$shown = $action === 'accept' ? (int) $offers[0]['amount'] : $amount;
	skc_alert(array($other), $events[$action], $id, $row['title'], $shown ? array('amount' => skc_money($shown, $row['currency'])) : array());

	call_integration_hook('integrate_skull_classifieds_changed', array($id, $action, $me));

	// A buyer who accepts the seller's counter goes straight to checkout, just like Buy now.
	if ($action === 'accept' && !$owner && skc_stripe_enabled() && skc_seller_ready($row['owner']))
	{
		global $sourcedir;
		require_once($sourcedir . '/SkullClassifieds-Stripe.php');
		skc_pay_start($id, 'item', true);
	}

	redirectexit('action=classifieds;sa=view;id=' . $id);
}

/* ---------------------------------------------------------------------
 * Orders list (buyer and seller)
 * ------------------------------------------------------------------- */

function skc_orders_page()
{
	global $context, $txt, $scripturl;

	$me = skc_member();
	$context['skc_orders'] = skc_rows('
		SELECT o.id, o.type, o.listing, o.buyer, o.seller, o.amount, o.fee, o.currency, o.status, o.created, o.paid_time,
			l.title, mb.real_name AS buyer_name, ms.real_name AS seller_name
		FROM {db_prefix}skc_orders AS o
			LEFT JOIN {db_prefix}skc_listings AS l ON (l.id = o.listing)
			LEFT JOIN {db_prefix}members AS mb ON (mb.id_member = o.buyer)
			LEFT JOIN {db_prefix}members AS ms ON (ms.id_member = o.seller)
		WHERE (o.buyer = {int:m} OR o.seller = {int:m}) AND o.status != {string:expired}
		ORDER BY o.id DESC
		LIMIT 100', array('m' => $me, 'expired' => 'expired'));

	$context['skc_scope'] = 'orders';
	$context['page_title'] = $txt['skc_orders'];
	$context['linktree'][] = array('url' => $scripturl . '?action=classifieds;scope=orders', 'name' => $txt['skc_orders']);
	$context['sub_template'] = 'skc_orders';
}
