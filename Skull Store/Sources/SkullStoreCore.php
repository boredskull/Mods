<?php
/**
 * Skull Store 1.2.0 - the shop: catalogue, cart, checkout, orders.
 *
 * @package Skull Store
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

require_once __DIR__ . '/SkullStore.php';

/* =========================================================================
 * Product cards in posts
 * ====================================================================== */

function skst_bbc_card($id)
{
	global $scripturl, $txt;
	static $cache = array();
	if (isset($cache[$id]))
		return $cache[$id];
	loadLanguage('SkullStore');
	$url = $scripturl . '?action=skullstore;sa=product;id=' . $id;
	$p = $id > 0 && allowedTo('skst_view') ? skst_product($id) : array();
	if (!$p || !$p['active'])
		return $cache[$id] = '<a href="' . skst_h($url) . '">' . skst_h(skst_shop_name()) . ' #' . $id . '</a>';
	$rows = array($p);
	skst_attach_variant_stock($rows);
	skst_attach_images($rows);
	$r = $rows[0];
	$price = skst_h($r['currency']) . '&nbsp;' . number_format($r['min_price'] / 100, 2);
	if ((int) $r['min_price'] !== (int) $r['max_price'])
		$price = skst_h($txt['skst_from']) . ' ' . $price;
	$stock = (int) $r['stock'] === 0 ? ' &middot; ' . skst_h($txt['skst_sold_out']) : '';
	$img = $r['image_id'] ? '<a href="' . skst_h($url) . '" style="flex:none"><img src="' . skst_h($scripturl . '?action=skullstore;sa=image;size=s;id=' . (int) $r['image_id']) . '" alt="" loading="lazy" style="width:5.5em;height:5.5em;object-fit:cover;border-radius:4px;display:block"></a>' : '';
	return $cache[$id] = '<div class="skst_bbc" style="display:flex;gap:.9em;align-items:center;max-width:34em;margin:.5em 0;padding:.6em .7em;border:1px solid rgba(127,127,127,.35);border-radius:6px">'
		. $img . '<div style="min-width:0"><strong><a href="' . skst_h($url) . '">' . skst_h($r['title']) . '</a></strong><br>'
		. '<span class="smalltext">' . skst_h($txt['skst_' . $r['kind']] ?? $r['kind']) . $stock . '</span><br>'
		. '<strong>' . $price . '</strong> &nbsp;<a class="button" href="' . skst_h($url) . '">' . skst_h($txt['skst_view_in_shop']) . '</a></div></div>';
}

/* =========================================================================
 * Small helpers
 * ====================================================================== */

/** Names of members and membergroups. SMF stores those ready for a page, so take that off first. */
function skst_person($s)
{
	return skst_h(un_htmlspecialchars((string) $s));
}
/** Plain text for emails and files. */
function skst_plain($s)
{
	return preg_replace_callback('~&#(\d{5,7});~', function ($m) { return html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }, un_htmlspecialchars((string) $s));
}
/** Loads one of the files that only some pages need: Payments or Tasks. */
function skst_need($file)
{
	require_once __DIR__ . '/SkullStore' . $file . '.php';
}
function skst_input($data, $key)
{
	return isset($data[$key]) && is_string($data[$key]) ? trim($data[$key]) : '';
}
/** $_GET values arrive entity-encoded from SMF. */
function skst_get($key)
{
	return html_entity_decode(skst_input($_GET, $key), ENT_QUOTES, 'UTF-8');
}
/** Length as the database will count it: without utf8mb4, SMF stores an emoji as a code of up to 9 characters. */
function skst_len($s)
{
	global $smcFunc;
	if (empty($smcFunc['db_mb4']))
		$s = preg_replace('~[\x{10000}-\x{10FFFF}]~u', '&#000000;', (string) $s) ?? (string) $s;
	return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}
/** Cuts to $n characters without splitting a multibyte character. */
function skst_cut($s, $n)
{
	$s = function_exists('mb_substr') ? mb_substr((string) $s, 0, $n, 'UTF-8') : substr((string) $s, 0, $n);
	while (function_exists('mb_substr') && skst_len($s) > $n)
		$s = mb_substr($s, 0, -1, 'UTF-8');
	return $s;
}
/** Product description or category text: BBCode (no smileys) when enabled, plain text otherwise. */
function skst_rich($s)
{
	global $modSettings;
	$s = (string) $s;
	if ($s === '')
		return '';
	if (!empty($modSettings['skst_bbc']))
		return parse_bbc(skst_h($s), false);
	return nl2br(skst_h($s));
}
function skst_error($key)
{
	global $context;
	if (!empty($context['skst_soft']))
		throw new Skst_Soft_Error($key);
	loadLanguage('SkullStore');
	fatal_lang_error('skst_' . $key, false);
}
function skst_member()
{
	global $user_info;
	if ($user_info['is_guest'])
		is_not_guest();
	return (int) $user_info['id'];
}
function skst_query($sql, $params = array())
{
	global $smcFunc;
	return $smcFunc['db_query']('', $sql, $params);
}
function skst_rows($sql, $params = array())
{
	global $smcFunc;
	$r = skst_query($sql, $params);
	$rows = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$rows[] = $row;
	$smcFunc['db_free_result']($r);
	return $rows;
}
function skst_row($sql, $params = array())
{
	$rows = skst_rows($sql, $params);
	return $rows ? $rows[0] : array();
}
function skst_affected()
{
	global $smcFunc;
	return (int) $smcFunc['db_affected_rows']();
}
function skst_insert($table, $data)
{
	global $smcFunc;
	$types = array();
	foreach ($data as $k => $v)
		$types[$k] = is_int($v) ? 'int' : 'string';
	$table = '{db_prefix}skst_' . $table;
	$smcFunc['db_insert']('insert', $table, $types, array(array_values($data)), array('id'));
	return (int) $smcFunc['db_insert_id']($table, 'id');
}
/** Escapes LIKE wildcards; pair with ESCAPE {string:esc}. */
function skst_like($s)
{
	return strtr($s, array('!' => '!!', '%' => '!%', '_' => '!_'));
}
/** Parses "3", "3.5" or "3.50" into minor units. Empty means $empty (or an error if null). */
function skst_amount($value, $empty = null)
{
	$value = trim((string) $value);
	// Commas are only accepted as thousands separators ("1,250.00"); "3,50" is refused rather than read as 350.
	if (strpos($value, ',') !== false)
	{
		if (!preg_match('/^[0-9]{1,3}(?:,[0-9]{3})+(?:\.[0-9]{1,2})?$/D', $value))
			skst_error('invalid_amount');
		$value = str_replace(',', '', $value);
	}
	if ($value === '' && $empty !== null)
		return $empty;
	if (!preg_match('/^([0-9]{1,6})(?:\.([0-9]{1,2}))?$/D', $value, $m))
		skst_error('invalid');
	return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
}
/** Percentage such as "20" or "17.5" to basis points; blank gives $empty. */
function skst_percent_bp($value, $empty)
{
	$value = trim((string) $value);
	if ($value === '')
		return $empty;
	if (!preg_match('/^([0-9]{1,2}|100)(?:\.([0-9]{1,2}))?$/D', $value, $m))
		skst_error('invalid');
	$bp = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
	if ($bp > 10000)
		skst_error('invalid');
	return $bp;
}
function skst_currencies()
{
	return array('GBP', 'EUR', 'USD', 'CAD', 'AUD', 'NZD', 'CHF', 'SEK', 'NOK', 'DKK', 'PLN');
}
function skst_csv_ints($s)
{
	return array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $s)))));
}
function skst_go($page, $id = 0)
{
	redirectexit('action=skullstore;sa=' . $page . ($id ? ';id=' . (int) $id : ''));
}
function skst_product($id)
{
	return skst_row('SELECT * FROM {db_prefix}skst_products WHERE id = {int:id}', array('id' => (int) $id));
}
function skst_variants($productId, $activeOnly = false)
{
	return skst_rows('SELECT * FROM {db_prefix}skst_variants WHERE product_id = {int:id}' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY sort, id', array('id' => (int) $productId));
}
function skst_images($productId)
{
	return skst_rows('SELECT id, name, mime, size FROM {db_prefix}skst_files WHERE product_id = {int:id} AND kind = {string:img} ORDER BY sort, id', array('id' => (int) $productId, 'img' => 'image'));
}
/** Loads an order the current member may see (their own, or any for managers). */
function skst_order($id)
{
	$o = skst_row('SELECT * FROM {db_prefix}skst_orders WHERE id = {int:id}', array('id' => (int) $id));
	if (!$o || ((int) $o['buyer'] !== skst_member() && !allowedTo('skst_manage')))
		skst_error('missing');
	return $o;
}
/** Loads an order with no permission check (webhooks, tasks). */
function skst_order_raw($id)
{
	return skst_row('SELECT * FROM {db_prefix}skst_orders WHERE id = {int:id}', array('id' => (int) $id));
}
function skst_lines($id)
{
	return skst_rows('SELECT * FROM {db_prefix}skst_lines WHERE order_id = {int:id} ORDER BY id', array('id' => (int) $id));
}
function skst_tax_on()
{
	global $modSettings;
	return !empty($modSettings['skst_tax_enable']);
}
function skst_default_tax_bp()
{
	global $modSettings;
	return (int) round(max(0, min(100, (float) ($modSettings['skst_tax_rate'] ?? 0))) * 100);
}
/** Is the current member in one of the product's allowed groups? Empty list means everyone who can buy. */
function skst_group_ok($csv)
{
	global $user_info;
	$allowed = skst_csv_ints($csv);
	if (!$allowed || allowedTo('skst_manage'))
		return true;
	return (bool) array_intersect($allowed, array_map('intval', $user_info['groups']));
}
/**
 * Groups the current member may put on sale: not admin, not moderator, not post-count based.
 * Store managers who aren't administrators can't sell protected groups, or ones that come with power over the forum.
 */
function skst_sellable_groups()
{
	$admin = allowedTo('admin_forum');
	$rows = skst_rows('SELECT id_group, group_name FROM {db_prefix}membergroups WHERE id_group NOT IN ({array_int:never}) AND min_posts = {int:no_posts}' . ($admin ? '' : ' AND group_type != 1 AND id_group != 2') . ' ORDER BY group_name',
		array('never' => array(1, 3), 'no_posts' => -1));
	if ($admin || !$rows)
		return $rows;
	$strong = array();
	foreach (skst_rows('SELECT DISTINCT id_group FROM {db_prefix}permissions WHERE add_deny = 1 AND permission IN ({array_string:p})', array('p' => array('admin_forum', 'manage_permissions', 'manage_membergroups',
		'moderate_forum', 'manage_boards', 'manage_attachments', 'manage_bans', 'manage_smileys', 'edit_news', 'send_mail', 'bbc_html', 'profile_password_any', 'profile_identity_any', 'profile_remove_any', 'access_mod_center', 'skst_manage'))) as $r)
		$strong[] = (int) $r['id_group'];
	return array_values(array_filter($rows, function ($g) use ($strong) { return !in_array((int) $g['id_group'], $strong, true); }));
}
function skst_load_common()
{
	loadLanguage('SkullStore');
	skst_need('Payments');
	skst_need('Tasks');
}

/* =========================================================================
 * File storage (on disk, outside the database)
 * ====================================================================== */

function skst_storage_dir()
{
	global $modSettings, $boarddir;
	return rtrim(!empty($modSettings['skst_storage']) ? $modSettings['skst_storage'] : $boarddir . '/skullstore_files', '/\\');
}
function skst_max_upload()
{
	global $modSettings;
	return max(1, (int) ($modSettings['skst_max_upload'] ?? 50)) * 1048576;
}
/**
 * Stores one uploaded file and returns its id. $kind is 'asset' or 'image'.
 * Returns 0 for "no file chosen"; any other problem is a fatal error.
 */
function skst_store_upload($f, $kind, $productId)
{
	if (!is_array($f) || !isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE)
		return 0;
	$limit = $kind === 'image' ? 2097152 : skst_max_upload();
	if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || !filesize($f['tmp_name']) || filesize($f['tmp_name']) > $limit)
		skst_abort($kind === 'image' ? 'photo_error' : 'file_error');
	$mime = 'application/octet-stream';
	$name = substr(preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string) $f['name'])), 0, 150);
	if ($kind === 'image')
	{
		$info = @getimagesize($f['tmp_name']);
		$types = array(IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF);
		if (defined('IMAGETYPE_WEBP'))
			$types[] = IMAGETYPE_WEBP;
		if (!$info || !in_array($info[2], $types, true) || max($info[0], $info[1]) > 4096)
			skst_abort('photo_error');
		$mime = $info['mime'];
	}
	$dir = skst_storage_dir();
	if (!is_dir($dir) || !is_writable($dir))
		skst_abort('storage_error');
	$path = bin2hex(random_bytes(16)) . '.bin';
	if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $path))
		skst_abort('storage_error');
	@chmod($dir . '/' . $path, 0644);
	return skst_insert('files', array('filename' => '', 'payload' => '', 'product_id' => (int) $productId, 'kind' => $kind, 'path' => $path,
		'name' => $name !== '' ? $name : ($kind === 'image' ? 'image' : 'download.bin'), 'mime' => $mime, 'size' => (int) filesize($dir . '/' . $path),
		'version' => 1, 'sort' => 0, 'stamp' => time()));
}
/** Deletes a stored file once nothing (a product, an image list or a past order) needs it. */
function skst_file_gc($id)
{
	$id = (int) $id;
	if (!$id)
		return;
	$f = skst_row('SELECT id, kind, path, product_id FROM {db_prefix}skst_files WHERE id = {int:id}', array('id' => $id));
	if (!$f)
		return;
	$used = skst_row('SELECT id FROM {db_prefix}skst_products WHERE file_id = {int:id} OR photo_id = {int:id} LIMIT 1', array('id' => $id))
		|| skst_row('SELECT id FROM {db_prefix}skst_lines WHERE file_id = {int:id} LIMIT 1', array('id' => $id));
	if ($used || ($f['kind'] === 'image' && (int) $f['product_id'] > 0))
		return;
	if ($f['path'] !== '' && preg_match('/^[a-f0-9]{32}\.bin$/D', $f['path']))
	{
		@unlink(skst_storage_dir() . '/' . $f['path']);
		foreach ((array) glob(skst_storage_dir() . '/' . substr($f['path'], 0, 32) . '-s.*.bin') as $small)
			@unlink($small);
	}
	skst_query('DELETE FROM {db_prefix}skst_files WHERE id = {int:id}', array('id' => $id));
}
/** Streams a stored file. Falls back to 1.0.0 base64 rows that were not migrated. */
function skst_send_file($f, $download, $etag = '')
{
	$disk = $f['path'] !== '' && preg_match('/^[a-f0-9]{32}(?:-s\.(?:webp|jpg|png))?\.bin$/D', $f['path']) ? skst_storage_dir() . '/' . $f['path'] : '';
	if ($disk !== '' && !is_file($disk))
		skst_error('missing');
	while (ob_get_level())
		ob_end_clean();
	header('X-Content-Type-Options: nosniff');
	if ($download)
	{
		header('Cache-Control: private, no-store');
		header('Content-Type: application/octet-stream');
		header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $f['name'] !== '' ? $f['name'] : 'download.bin') . '"');
	}
	else
	{
		header('Cache-Control: private, max-age=31536000, immutable');
		header('ETag: "' . $etag . '"');
		header('Content-Type: ' . $f['mime']);
	}
	if ($disk !== '')
	{
		header('Content-Length: ' . filesize($disk));
		$h = fopen($disk, 'rb');
		while (!feof($h))
		{
			echo fread($h, 262144);
			flush();
		}
		fclose($h);
	}
	else
	{
		$bytes = (string) base64_decode((string) ($f['payload'] ?? ''));
		header('Content-Length: ' . strlen($bytes));
		echo $bytes;
	}
	exit;
}

/* =========================================================================
 * Router
 * ====================================================================== */

function skst_main()
{
	global $context, $txt, $user_info, $scripturl;
	$page = skst_input($_GET, 'sa');
	$id = (int) skst_input($_GET, 'id');
	if ($page === 'image' || $page === 'photo')
		skst_serve_image($page, $id);
	loadLanguage('SkullStore');
	if ($_SERVER['REQUEST_METHOD'] === 'POST' || in_array($page, array('cart', 'order', 'paypal_return'), true))
		skst_load_common();
	isAllowedTo('skst_view');
	loadTemplate('SkullStore');
	loadCSSFile('skullstore.css', array('minimize' => true), 'skst_css');
	$context['page_title'] = skst_shop_name();
	$context['linktree'][] = array('name' => skst_h(skst_shop_name()), 'url' => $scripturl . '?action=skullstore');
	$context['skst_manage'] = !$user_info['is_guest'] && allowedTo('skst_manage');
	$context['skst_buy'] = !$user_info['is_guest'] && allowedTo('skst_buy');
	$context['skst_cart_count'] = $context['skst_buy'] ? skst_cart_count((int) $user_info['id']) : 0;

	if (in_array($page, array('manage', 'edit', 'save', 'transition', 'queue', 'slip', 'refund', 'forcecancel', 'reviewmod', 'reset', 'staffnote', 'remove'), true))
	{
		skst_member();
		isAllowedTo('skst_manage');
	}

	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		skst_member();
		checkSession('post');
		switch ($page)
		{
			case 'bookmark':
				skst_bookmark($id);
				return;
			case 'save':
				skst_save_product($id);
				return;
			case 'cartchange':
				isAllowedTo('skst_buy');
				skst_cart_change($id, (int) skst_input($_POST, 'variant'), skst_input($_POST, 'qty'), isset($_POST['add']));
				return;
			case 'review':
				isAllowedTo('skst_buy');
				$context['skst_soft'] = true;
				try
				{
					skst_review_order();
					$context['skst_soft'] = false;
					return;
				}
				catch (Skst_Soft_Error $e)
				{
					$context['skst_soft'] = false;
					$context['skst_form_error'] = $e->getMessage();
					$page = 'cart';
				}
				break;
			case 'checkout':
				isAllowedTo('skst_buy');
				skst_checkout();
				return;
			case 'transition':
				skst_transition(skst_order($id), skst_input($_POST, 'next'), array('tracking' => skst_input($_POST, 'tracking'), 'manager' => true));
				skst_go('order', $id);
				return;
			case 'cancel':
				// Buyers may give up on an order they haven't paid for.
				$o = skst_order($id);
				if ((int) $o['buyer'] !== skst_member())
					skst_error('changed');
				skst_force_cancel($o);
				skst_go('order', $id);
				return;
			case 'remove':
				skst_remove_product($id);
				return;
			case 'forcecancel':
				skst_force_cancel(skst_order($id));
				skst_go('order', $id);
				return;
			case 'refund':
				$restock = array();
				foreach ((array) ($_POST['restock'] ?? array()) as $lineId => $on)
					if (is_scalar($on))
						$restock[] = (int) $lineId;
				skst_refund(skst_order($id), skst_amount(skst_input($_POST, 'amount')), $restock, skst_input($_POST, 'note'), (int) skst_input($_POST, 'seen'));
				skst_go('order', $id);
				return;
			case 'download':
				skst_download($id);
				return;
			case 'staffnote':
				skst_order($id);
				$note = skst_input($_POST, 'staff_note');
				if (skst_len($note) > 2000)
					skst_error('invalid');
				skst_query('UPDATE {db_prefix}skst_orders SET staff_note = {string:n} WHERE id = {int:id}', array('n' => $note, 'id' => $id));
				skst_go('order', $id);
				return;
			case 'reset':
				skst_order($id);
				skst_query('UPDATE {db_prefix}skst_lines SET downloads = 0 WHERE order_id = {int:o} AND id = {int:l}', array('o' => $id, 'l' => (int) skst_input($_POST, 'line')));
				skst_go('order', $id);
				return;
			case 'pay':
				skst_pay(skst_order($id));
				return;
			case 'verify':
				skst_verify(skst_order($id));
				skst_go('order', $id);
				return;
			case 'rate':
				skst_review_save($id);
				return;
			case 'reviewmod':
				skst_review_moderate((int) skst_input($_POST, 'review'), skst_input($_POST, 'do'));
				skst_go('product', $id);
				return;
			default:
				skst_error('invalid');
		}
	}

	$start = max(0, (int) skst_input($_GET, 'start'));
	$context['skst_start'] = $start;
	switch ($page)
	{
		case 'paypal_return':
			skst_paypal_return(skst_order($id));
			return;
		case 'product':
			skst_view_product($id);
			break;
		case 'saved':
			$context['skst_rows'] = skst_rows('SELECT p.id, p.title, p.currency, p.price, p.was_price, p.stock, p.active, s.baseline, s.was_empty
				FROM {db_prefix}skst_saved AS s INNER JOIN {db_prefix}skst_products AS p ON (p.id = s.product_id)
				WHERE s.buyer = {int:b} AND p.active = 1 ORDER BY s.id DESC LIMIT 31 OFFSET {int:start}', array('b' => skst_member(), 'start' => $start));
			skst_attach_variant_stock($context['skst_rows']);
			skst_attach_images($context['skst_rows']);
			break;
		case 'edit':
			$context['skst_product'] = $id ? skst_product($id) : array();
			if ($id && !$context['skst_product'])
				skst_error('missing');
			$context['skst_variants'] = $id ? skst_variants($id) : array();
			$context['skst_images'] = $id ? skst_images($id) : array();
			$context['skst_asset'] = $id && $context['skst_product']['file_id'] ? skst_row('SELECT id, name, size, version FROM {db_prefix}skst_files WHERE id = {int:id}', array('id' => $context['skst_product']['file_id'])) : array();
			$context['skst_categories'] = skst_categories();
			$context['skst_groups'] = skst_sellable_groups();
			$context['skst_can_remove'] = $id && !skst_row('SELECT id FROM {db_prefix}skst_lines WHERE product_id = {int:id} LIMIT 1', array('id' => $id));
			// Regular members (group 0) has no membergroups row, so it is added by hand.
			$context['skst_all_groups'] = array_merge(array(array('id_group' => 0, 'group_name' => '')),
				skst_rows('SELECT id_group, group_name FROM {db_prefix}membergroups WHERE min_posts = {int:no} ORDER BY group_name', array('no' => -1)));
			break;
		case 'cart':
			$member = skst_member();
			isAllowedTo('skst_buy');
			$context['skst_quote'] = skst_quote($member);
			$context['skst_form'] = skst_checkout_form($member);
			$context['skst_methods'] = skst_methods();
			break;
		case 'orders':
		case 'queue':
			skst_list_orders($page, $start);
			break;
		case 'order':
			$context['skst_order'] = skst_order($id);
			$context['skst_lines'] = skst_lines($id);
			$context['skst_refunds'] = skst_rows('SELECT * FROM {db_prefix}skst_refunds WHERE order_id = {int:id} ORDER BY id', array('id' => $id));
			$context['skst_grants'] = skst_rows('SELECT g.*, mg.group_name FROM {db_prefix}skst_grants AS g LEFT JOIN {db_prefix}membergroups AS mg ON (mg.id_group = g.group_id) WHERE g.order_id = {int:id} ORDER BY g.id', array('id' => $id));
			$context['page_title'] = $txt['skst_order'] . ' #' . $id;
			break;
		case 'receipt':
		case 'slip':
			$context['skst_order'] = skst_order($id);
			$context['skst_lines'] = skst_lines($id);
			$context['skst_refunds'] = skst_rows('SELECT * FROM {db_prefix}skst_refunds WHERE order_id = {int:id} ORDER BY id', array('id' => $id));
			$context['template_layers'] = array();
			$context['page_title'] = ($page === 'slip' ? $txt['skst_slip'] : $txt['skst_receipt']) . ' #' . $id;
			break;
		case 'download':
			skst_error('invalid');
			return;
		case 'manage':
		default:
			if ($page !== 'manage')
				$page = 'catalog';
			skst_list_products($page === 'manage', $start);
	}
	$context['sub_template'] = 'skst_' . $page;
	skst_linktree($page, $id);
}

/** Breadcrumbs below "Skull Store". */
function skst_linktree($page, $id)
{
	global $context, $txt, $scripturl;
	$base = $scripturl . '?action=skullstore;sa=';
	$cat = $context['skst_category_row'] ?? array();
	if (in_array($page, array('catalog', 'product'), true) && !empty($cat['id']))
		$context['linktree'][] = array('name' => skst_h($cat['name']), 'url' => $base . 'catalog;category=' . (int) $cat['id']);
	if ($page === 'product')
		$context['linktree'][] = array('name' => skst_h($context['skst_product']['title']), 'url' => $base . 'product;id=' . (int) $id);
	elseif (in_array($page, array('order', 'edit'), true))
	{
		$parent = $page === 'edit' ? 'manage' : ($context['skst_manage'] && (int) $context['skst_order']['buyer'] !== (int) $GLOBALS['user_info']['id'] ? 'queue' : 'orders');
		$context['linktree'][] = array('name' => $txt['skst_' . $parent], 'url' => $base . $parent);
		if ($page === 'edit' && !empty($context['skst_product']))
			$context['linktree'][] = array('name' => skst_h($context['skst_product']['title']), 'url' => $base . 'product;id=' . (int) $id);
		$context['linktree'][] = array('name' => $page === 'edit' ? $txt['skst_' . ($id ? 'edit' : 'new')] : $txt['skst_order'] . ' #' . (int) $id);
	}
	elseif (in_array($page, array('cart', 'orders', 'queue', 'saved', 'manage'), true))
		$context['linktree'][] = array('name' => $txt['skst_' . $page], 'url' => $base . $page);
}

/** Would a guest be allowed to buy after logging in? (Regular members hold skst_buy.) */
function skst_guest_could_buy()
{
	$r = skst_row('SELECT add_deny FROM {db_prefix}permissions WHERE id_group = {int:reg} AND permission = {string:p}', array('reg' => 0, 'p' => 'skst_buy'));
	return !empty($r['add_deny']);
}

/* =========================================================================
 * Catalogue
 * ====================================================================== */

function skst_categories()
{
	return skst_rows('SELECT id, name, description, sort FROM {db_prefix}skst_categories ORDER BY sort, name');
}
function skst_zones()
{
	return skst_rows('SELECT * FROM {db_prefix}skst_zones WHERE active = 1 ORDER BY sort, name');
}

/**
 * Products with little left: the product itself or, when it is sold in options, any one of them.
 * Returns product id => the options that are low ('' for the product itself).
 */
function skst_low_products()
{
	global $modSettings;
	$low = max(0, (int) ($modSettings['skst_low'] ?? 3));
	$found = array();
	foreach (skst_rows('SELECT v.product_id, v.label FROM {db_prefix}skst_variants AS v INNER JOIN {db_prefix}skst_products AS p ON (p.id = v.product_id)
		WHERE p.active = 1 AND v.active = 1 AND v.stock BETWEEN 0 AND {int:low} ORDER BY v.sort, v.id', array('low' => $low)) as $v)
		$found[(int) $v['product_id']][] = $v['label'];
	foreach (skst_rows('SELECT p.id FROM {db_prefix}skst_products AS p LEFT JOIN {db_prefix}skst_variants AS v ON (v.product_id = p.id AND v.active = 1)
		WHERE p.active = 1 AND p.stock BETWEEN 0 AND {int:low} AND v.id IS NULL', array('low' => $low)) as $p)
		$found[(int) $p['id']] = array('');
	return $found;
}

function skst_list_products($manage, $start)
{
	global $context;
	$where = $manage ? '1=1' : 'p.active = 1';
	$params = array('start' => $start, 'img' => 'image', 'esc' => '!');
	$q = skst_get('q');
	if ($q !== '')
	{
		$where .= ' AND LOWER(p.title) LIKE {string:q} ESCAPE {string:esc}';
		$params['q'] = '%' . skst_like(function_exists('mb_strtolower') ? mb_strtolower($q, 'UTF-8') : strtolower($q)) . '%';
	}
	$cat = (int) skst_input($_GET, 'category');
	if ($cat)
	{
		$where .= ' AND p.category_id = {int:cat}';
		$params['cat'] = $cat;
	}
	if ($manage && isset($_GET['low']))
	{
		$where .= ' AND p.id IN ({array_int:low})';
		$params['low'] = array_keys(skst_low_products()) ?: array(0);
	}
	$sorts = array('new' => 'p.id DESC', 'price_asc' => 'p.price ASC, p.id DESC', 'price_desc' => 'p.price DESC, p.id DESC', 'name' => 'p.title ASC', 'rating' => 'rating DESC, reviews DESC, p.id DESC');
	$sort = skst_input($_GET, 'sort');
	if (!isset($sorts[$sort]))
		$sort = 'new';
	$context['skst_sort'] = $sort;
	$cols = 'p.id, p.title, p.category_id, p.kind, p.currency, p.price, p.was_price, p.stock, p.active, p.featured';
	// Only sorting by rating needs every review. Otherwise they are looked up for the products on the page.
	if ($sort === 'rating')
		$context['skst_rows'] = skst_rows('SELECT ' . $cols . ', COALESCE(AVG(r.rating), 0) AS rating, COUNT(r.id) AS reviews
			FROM {db_prefix}skst_products AS p
				LEFT JOIN {db_prefix}skst_reviews AS r ON (r.product_id = p.id AND r.approved = 1)
			WHERE ' . $where . ' GROUP BY ' . $cols . ' ORDER BY ' . $sorts[$sort] . ' LIMIT 31 OFFSET {int:start}', $params);
	else
		$context['skst_rows'] = skst_rows('SELECT ' . $cols . ' FROM {db_prefix}skst_products AS p WHERE ' . $where . ' ORDER BY ' . $sorts[$sort] . ' LIMIT 31 OFFSET {int:start}', $params);
	$context['skst_featured'] = !$manage && !$start && $q === '' && !$cat
		? skst_rows('SELECT ' . $cols . ' FROM {db_prefix}skst_products AS p WHERE p.active = 1 AND p.featured = 1 ORDER BY p.id DESC LIMIT 4') : array();
	// Featured products are usually on the first page too, so look everything up once.
	$all = array_merge($context['skst_rows'], $context['skst_featured']);
	skst_attach_variant_stock($all);
	skst_attach_images($all);
	skst_attach_ratings($all);
	$context['skst_featured'] = array_splice($all, count($context['skst_rows']));
	$context['skst_rows'] = $all;
	$context['skst_categories'] = skst_categories();
	$context['skst_category'] = $cat;
	foreach ($context['skst_categories'] as $c)
		if ((int) $c['id'] === $cat)
			$context['skst_category_row'] = $c;
}

/** Adds image_id: each product's first image. */
function skst_attach_images(&$rows)
{
	if (!$rows)
		return;
	$ids = array();
	foreach ($rows as $r)
		$ids[] = (int) $r['id'];
	$first = array();
	foreach (skst_rows('SELECT id, product_id FROM {db_prefix}skst_files WHERE kind = {string:img} AND product_id IN ({array_int:ids}) ORDER BY sort DESC, id DESC', array('img' => 'image', 'ids' => $ids)) as $f)
		$first[(int) $f['product_id']] = (int) $f['id'];
	foreach ($rows as $i => $r)
		$rows[$i]['image_id'] = $first[(int) $r['id']] ?? 0;
}

/** Adds rating and reviews, unless the rows have them already. */
function skst_attach_ratings(&$rows)
{
	global $modSettings;
	$ids = array();
	foreach ($rows as $r)
		if (!isset($r['reviews']))
			$ids[] = (int) $r['id'];
	$found = array();
	if ($ids && !empty($modSettings['skst_reviews']))
		foreach (skst_rows('SELECT product_id, AVG(rating) AS rating, COUNT(*) AS n FROM {db_prefix}skst_reviews WHERE approved = 1 AND product_id IN ({array_int:ids}) GROUP BY product_id', array('ids' => array_unique($ids))) as $r)
			$found[(int) $r['product_id']] = $r;
	foreach ($rows as $i => $r)
		if (!isset($r['reviews']))
			$rows[$i] += array('rating' => $found[(int) $r['id']]['rating'] ?? 0, 'reviews' => $found[(int) $r['id']]['n'] ?? 0);
}

/** Adds min_price and summed stock for products that sell through variants. */
function skst_attach_variant_stock(&$rows)
{
	if (!$rows)
		return;
	$ids = array();
	foreach ($rows as $r)
		$ids[] = (int) $r['id'];
	$byProduct = array();
	foreach (skst_rows('SELECT product_id, price, stock FROM {db_prefix}skst_variants WHERE active = 1 AND product_id IN ({array_int:ids})', array('ids' => $ids)) as $v)
		$byProduct[(int) $v['product_id']][] = $v;
	foreach ($rows as $i => $r)
	{
		$rows[$i]['has_variants'] = isset($byProduct[(int) $r['id']]);
		$rows[$i]['min_price'] = $rows[$i]['max_price'] = (int) $r['price'];
		if (!$rows[$i]['has_variants'])
			continue;
		$prices = array();
		$stock = 0;
		foreach ($byProduct[(int) $r['id']] as $v)
		{
			$prices[] = (int) $v['price'] >= 0 ? (int) $v['price'] : (int) $r['price'];
			$stock = ($stock < 0 || (int) $v['stock'] < 0) ? -1 : $stock + (int) $v['stock'];
		}
		$rows[$i]['min_price'] = min($prices);
		$rows[$i]['max_price'] = max($prices);
		$rows[$i]['stock'] = $stock;
	}
}

function skst_view_product($id)
{
	global $context, $user_info, $modSettings, $scripturl, $settings;
	$p = skst_product($id);
	if (!$p || (!$p['active'] && !$context['skst_manage']))
		skst_error('missing');
	$context['skst_product'] = $p;
	$context['page_title'] = skst_plain($p['title']) . ' - ' . skst_shop_name();
	$context['skst_guest_prompt'] = $user_info['is_guest'] && skst_guest_could_buy();
	$context['skst_variants'] = skst_variants($id, true);
	$context['skst_prices'] = array((int) $p['price']);
	if ($context['skst_variants'])
	{
		$context['skst_prices'] = array();
		foreach ($context['skst_variants'] as $v)
			$context['skst_prices'][] = (int) $v['price'] >= 0 ? (int) $v['price'] : (int) $p['price'];
	}
	$context['skst_images'] = skst_images($id);
	$context['skst_category_row'] = skst_row('SELECT id, name FROM {db_prefix}skst_categories WHERE id = {int:id}', array('id' => (int) $p['category_id']));
	$context['skst_can_buy_this'] = $context['skst_buy'] && $p['active'] && skst_group_ok($p['allowed_groups']);
	$context['skst_reviews_on'] = !empty($modSettings['skst_reviews']);
	$context['skst_reviews'] = array();
	$context['skst_my_review'] = array();
	$context['skst_can_review'] = false;
	if ($context['skst_reviews_on'])
	{
		$context['skst_reviews'] = skst_rows('SELECT * FROM {db_prefix}skst_reviews WHERE product_id = {int:id}' . ($context['skst_manage'] ? '' : ' AND (approved = 1 OR member = {int:me})') . ' ORDER BY stamp DESC LIMIT 50',
			array('id' => $id, 'me' => (int) $user_info['id']));
		$stats = skst_row('SELECT AVG(rating) AS rating, COUNT(*) AS n FROM {db_prefix}skst_reviews WHERE product_id = {int:id} AND approved = 1', array('id' => $id));
		$context['skst_rating'] = array('avg' => (float) ($stats['rating'] ?? 0), 'n' => (int) ($stats['n'] ?? 0));
		if (!$user_info['is_guest'])
		{
			$context['skst_can_review'] = skst_has_bought((int) $user_info['id'], $id);
			foreach ($context['skst_reviews'] as $r)
				if ((int) $r['member'] === (int) $user_info['id'])
					$context['skst_my_review'] = $r;
		}
	}
	$context['skst_saved'] = !$user_info['is_guest'] && skst_row('SELECT id FROM {db_prefix}skst_saved WHERE buyer = {int:b} AND product_id = {int:p}', array('b' => (int) $user_info['id'], 'p' => $id));
	$context['skst_group_name'] = '';
	if ($p['kind'] === 'group' && $p['group_id'])
	{
		$g = skst_row('SELECT group_name FROM {db_prefix}membergroups WHERE id_group = {int:id}', array('id' => (int) $p['group_id']));
		$context['skst_group_name'] = $g ? $g['group_name'] : '';
	}

	// What search engines and link previews are told.
	$url = $scripturl . '?action=skullstore;sa=product;id=' . (int) $p['id'];
	$context['canonical_url'] = $url;
	$about = trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace('<br>', ' ', skst_rich($p['body'])))) ?? '');
	if ($about !== '')
		$context['meta_description'] = skst_h(skst_cut(html_entity_decode($about, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 200));
	$rows = array($p);
	skst_attach_variant_stock($rows);
	$data = array('@context' => 'https://schema.org', '@type' => 'Product', 'name' => skst_plain($p['title']), 'url' => $url,
		'offers' => array('@type' => 'Offer', 'url' => $url, 'price' => number_format($rows[0]['min_price'] / 100, 2, '.', ''), 'priceCurrency' => $p['currency'],
			'availability' => 'https://schema.org/' . ((int) $rows[0]['stock'] === 0 ? 'OutOfStock' : 'InStock')));
	if ($about !== '')
		$data['description'] = html_entity_decode($about, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	if ($context['skst_images'])
		$data['image'] = $settings['og_image'] = $scripturl . '?action=skullstore;sa=image;id=' . (int) $context['skst_images'][0]['id'];
	if (!empty($context['skst_rating']['n']))
		$data['aggregateRating'] = array('@type' => 'AggregateRating', 'ratingValue' => round($context['skst_rating']['avg'], 1), 'reviewCount' => $context['skst_rating']['n']);
	if ($p['active'])
		$context['html_headers'] .= '
	<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
}

/** sa=image;id=IMAGE, with ;size=s for the small copy used in lists. An image never changes, so browsers may keep it. */
function skst_serve_image($page, $id)
{
	$f = array();
	if (allowedTo('skst_view'))
		// 1.0.0 addresses (sa=photo;id=PRODUCT) give the product's first image.
		$f = skst_row('SELECT f.*, p.active FROM {db_prefix}skst_files AS f INNER JOIN {db_prefix}skst_products AS p ON (p.id = f.product_id)
			WHERE ' . ($page === 'photo' ? 'p.id' : 'f.id') . ' = {int:id} AND f.kind = {string:img} ORDER BY f.sort, f.id LIMIT 1', array('id' => $id, 'img' => 'image'));
	if (!$f || (!$f['active'] && !allowedTo('skst_manage')))
	{
		while (ob_get_level())
			ob_end_clean();
		http_response_code(404);
		exit;
	}
	$small = skst_input($_GET, 'size') === 's' ? skst_small_image($f) : '';
	$etag = 'skst-' . (int) $f['id'] . '-' . (int) $f['stamp'] . ($small !== '' ? '-s' : '');
	if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH'], 'W/" ') === $etag)
	{
		while (ob_get_level())
			ob_end_clean();
		http_response_code(304);
		header('ETag: "' . $etag . '"');
		exit;
	}
	if ($small !== '')
	{
		$f['path'] = $small;
		$f['mime'] = skst_small_mime($small);
	}
	skst_send_file($f, false, $etag);
}

/**
 * Makes the small copy of an image (480 pixels at most) the first time it is asked for, and returns its file name.
 * Returns '' when the original will do: it is small already, or this server can't make one.
 */
function skst_small_image($f)
{
	if (!preg_match('/^([a-f0-9]{32})\.bin$/D', (string) $f['path'], $m))
		return '';
	$dir = skst_storage_dir() . '/';
	foreach (array('webp', 'jpg', 'png') as $ext)
		if (is_file($dir . $m[1] . '-s.' . $ext . '.bin'))
			return $m[1] . '-s.' . $ext . '.bin';
	$info = @getimagesize($dir . $f['path']);
	if (!$info || !function_exists('imagecreatefromstring') || (int) $f['size'] < 30000 || max($info[0], $info[1]) <= 480 || !setMemoryLimit(ceil($info[0] * $info[1] * 5 / 1048576 + 32) . 'M'))
		return '';
	$full = @imagecreatefromstring((string) file_get_contents($dir . $f['path']));
	if (!$full)
		return '';
	$scale = 480 / max($info[0], $info[1]);
	$w = max(1, (int) round($info[0] * $scale));
	$h = max(1, (int) round($info[1] * $scale));
	$to = imagecreatetruecolor($w, $h);
	imagealphablending($to, false);
	imagesavealpha($to, true);
	imagecopyresampled($to, $full, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
	$ext = function_exists('imagewebp') ? 'webp' : ($info[2] === IMAGETYPE_JPEG ? 'jpg' : 'png');
	// Written under another name first, so that nobody is sent half a picture.
	$name = $m[1] . '-s.' . $ext . '.bin';
	$temp = $dir . $m[1] . '-' . bin2hex(random_bytes(4)) . '.tmp';
	$ok = $ext === 'webp' ? @imagewebp($to, $temp, 82) : ($ext === 'jpg' ? @imagejpeg($to, $temp, 82) : @imagepng($to, $temp));
	if (!$ok || !filesize($temp) || filesize($temp) >= (int) $f['size'] || !@rename($temp, $dir . $name))
	{
		@unlink($temp);
		return '';
	}
	return $name;
}
function skst_small_mime($name)
{
	return strpos($name, '-s.webp') ? 'image/webp' : (strpos($name, '-s.jpg') ? 'image/jpeg' : 'image/png');
}

function skst_bookmark($id)
{
	global $smcFunc;
	$member = skst_member();
	$p = skst_product($id);
	if (isset($_POST['remove']))
		skst_query('DELETE FROM {db_prefix}skst_saved WHERE buyer = {int:b} AND product_id = {int:id}', array('b' => $member, 'id' => $id));
	elseif ($p && $p['active'])
	{
		// Stock and price as the shop shows them: summed option stock and the lowest option price.
		$rows = array($p);
		skst_attach_variant_stock($rows);
		$empty = (int) ((int) $rows[0]['stock'] === 0);
		$price = (int) $rows[0]['min_price'];
		$smcFunc['db_insert']('ignore', '{db_prefix}skst_saved', array('buyer' => 'int', 'product_id' => 'int', 'baseline' => 'int', 'was_empty' => 'int', 'notified_price' => 'int', 'notify_stock' => 'int'),
			array($member, $id, $price, $empty, $price, $empty), array('buyer', 'product_id'));
	}
	skst_go('saved');
}

/* =========================================================================
 * Product editing (managers)
 * ====================================================================== */

function skst_save_product($id)
{
	global $smcFunc, $modSettings;
	$old = $id ? skst_product($id) : array();
	if ($id && !$old)
		skst_error('missing');
	$title = skst_input($_POST, 'title');
	$body = skst_input($_POST, 'body');
	$kind = $id ? $old['kind'] : skst_input($_POST, 'kind');
	$stock = skst_input($_POST, 'stock');
	$currency = $id ? $old['currency'] : ($modSettings['skst_currency'] ?? 'GBP');
	$categoryId = (int) skst_input($_POST, 'category_id');
	if ($title === '' || skst_len($title) > 120 || skst_len($body) > 20000 || !in_array($kind, array('digital', 'physical', 'group'), true)
		|| !preg_match('/^(?:-1|[0-9]{1,6})$/D', $stock) || !in_array($currency, skst_currencies(), true))
		skst_error('invalid');
	if ($categoryId && !skst_row('SELECT id FROM {db_prefix}skst_categories WHERE id = {int:id}', array('id' => $categoryId)))
		skst_error('invalid');
	$cap = skst_input($_POST, 'download_cap');
	if ($cap !== '' && !preg_match('/^[0-9]{1,3}$/D', $cap))
		skst_error('invalid');
	$weight = skst_input($_POST, 'weight');
	if ($weight !== '' && !preg_match('/^[0-9]{1,7}$/D', $weight))
		skst_error('invalid');
	$groupId = 0;
	$groupDays = 0;
	if ($kind === 'group')
	{
		$groupId = (int) skst_input($_POST, 'group_id');
		$ok = false;
		foreach (skst_sellable_groups() as $g)
			$ok = $ok || (int) $g['id_group'] === $groupId;
		$days = skst_input($_POST, 'group_days');
		if (!$ok || !preg_match('/^[0-9]{1,4}$/D', $days !== '' ? $days : '0'))
			skst_error('group_error');
		$groupDays = (int) $days;
	}
	$allowed = array();
	foreach ((array) ($_POST['allowed_groups'] ?? array()) as $g)
		if (is_scalar($g) && preg_match('/^-?[0-9]+$/D', (string) $g))
			$allowed[] = (int) $g;
	$allowed = implode(',', array_unique($allowed));
	if (strlen($allowed) > 255)
		skst_error('invalid');
	$price = skst_amount(skst_input($_POST, 'price'));
	$was = skst_amount(skst_input($_POST, 'was_price'), 0);
	if ($was && $was <= $price)
		skst_error('was_error');
	$data = array(
		'title' => $title,
		'category_id' => $categoryId,
		'category' => '',
		'body' => $body,
		'price' => $price,
		'was_price' => $was,
		'stock' => (int) $stock,
		'active' => (int) isset($_POST['active']),
		'featured' => (int) isset($_POST['featured']),
		'licensing' => (int) ($kind === 'digital' && isset($_POST['licensing'])),
		'download_cap' => $kind === 'digital' ? (int) $cap : 0,
		'file_updates' => (int) ($kind === 'digital' && isset($_POST['file_updates'])),
		'weight' => $kind === 'physical' ? (int) $weight : 0,
		'ship_extra' => $kind === 'physical' ? skst_amount(skst_input($_POST, 'ship_extra'), 0) : 0,
		'tax_rate' => skst_percent_bp(skst_input($_POST, 'tax_rate'), -1),
		'group_id' => $groupId,
		'group_days' => $groupDays,
		'allowed_groups' => $allowed,
	);
	if ($categoryId)
	{
		$c = skst_row('SELECT name FROM {db_prefix}skst_categories WHERE id = {int:id}', array('id' => $categoryId));
		$data['category'] = skst_cut($c['name'], 80);
	}

	$smcFunc['db_transaction']('begin');
	if ($id)
	{
		$sets = array();
		foreach (array_keys($data) as $k)
			$sets[] = $k . ' = {' . (is_int($data[$k]) ? 'int' : 'string') . ':' . $k . '}';
		skst_query('UPDATE {db_prefix}skst_products SET ' . implode(', ', $sets) . ', revision = revision + 1 WHERE id = {int:id} AND revision = {int:rev}',
			$data + array('id' => $id, 'rev' => (int) skst_input($_POST, 'revision')));
		if (!skst_affected())
			skst_abort('changed');
		if ($old['stock'] != $data['stock'] || $data['stock'] > (int) ($modSettings['skst_low'] ?? 3))
			skst_query('UPDATE {db_prefix}skst_products SET low_alerted = 0 WHERE id = {int:id}', array('id' => $id));
	}
	else
		$id = skst_insert('products', $data + array('kind' => $kind, 'currency' => $currency, 'revision' => 1, 'photo_id' => 0, 'file_id' => 0, 'created' => time(), 'low_alerted' => 0));

	// Digital file: a replacement becomes a new version. Buyers get it if "updates" is on.
	$replaced = 0;
	if ($kind === 'digital')
	{
		$newFile = skst_store_upload($_FILES['asset'] ?? null, 'asset', $id);
		if ($newFile)
		{
			$prevVersion = $old && $old['file_id'] ? skst_row('SELECT version FROM {db_prefix}skst_files WHERE id = {int:id}', array('id' => (int) $old['file_id'])) : array();
			skst_query('UPDATE {db_prefix}skst_files SET version = {int:v} WHERE id = {int:id}', array('v' => (int) ($prevVersion['version'] ?? 0) + 1, 'id' => $newFile));
			skst_query('UPDATE {db_prefix}skst_products SET file_id = {int:f} WHERE id = {int:id}', array('f' => $newFile, 'id' => $id));
			$replaced = $old ? (int) $old['file_id'] : 0;
		}
		elseif (!$old || !$old['file_id'])
			skst_abort('file_error');
	}

	// Images: remove ticked, add new (up to 8 in all).
	foreach ((array) ($_POST['remove_image'] ?? array()) as $imgId)
		if (is_scalar($imgId))
		{
			$img = skst_row('SELECT id, path FROM {db_prefix}skst_files WHERE id = {int:id} AND product_id = {int:p} AND kind = {string:img}', array('id' => (int) $imgId, 'p' => $id, 'img' => 'image'));
			if ($img)
			{
				skst_query('UPDATE {db_prefix}skst_files SET product_id = 0 WHERE id = {int:id}', array('id' => (int) $img['id']));
				skst_file_gc((int) $img['id']);
			}
		}
	if (!empty($_FILES['images']['name']) && is_array($_FILES['images']['name']))
	{
		$count = count(skst_images($id));
		foreach (array_keys($_FILES['images']['name']) as $i)
		{
			$f = array();
			foreach (array('name', 'type', 'tmp_name', 'error', 'size') as $k)
				$f[$k] = $_FILES['images'][$k][$i] ?? null;
			if ($f['error'] === UPLOAD_ERR_NO_FILE)
				continue;
			if (++$count > 8)
				skst_abort('too_many_images');
			$imgId = skst_store_upload($f, 'image', $id);
			skst_query('UPDATE {db_prefix}skst_files SET sort = {int:s} WHERE id = {int:id}', array('s' => $count, 'id' => $imgId));
		}
	}

	// Variants: edit existing rows, add filled-in new rows.
	if ($kind !== 'group')
		skst_save_variants($id);

	$smcFunc['db_transaction']('commit');
	if ($replaced)
		skst_file_gc($replaced);
	call_integration_hook('integrate_skull_store_product_saved', array($id, (bool) $old));
	skst_go('product', $id);
}

/** Deletes a product nobody has ordered. The rest can only be archived, because old orders and receipts refer to them. */
function skst_remove_product($id)
{
	global $smcFunc;
	$p = skst_product($id);
	if (!$p || skst_row('SELECT id FROM {db_prefix}skst_lines WHERE product_id = {int:id} LIMIT 1', array('id' => $id)))
		skst_error('remove_error');
	$files = skst_rows('SELECT id FROM {db_prefix}skst_files WHERE product_id = {int:id}', array('id' => $id));
	$smcFunc['db_transaction']('begin');
	skst_query('DELETE FROM {db_prefix}skst_products WHERE id = {int:id}', array('id' => $id));
	foreach (array('variants', 'cart', 'saved', 'reviews') as $table)
		skst_query('DELETE FROM {db_prefix}skst_' . $table . ' WHERE product_id = {int:id}', array('id' => $id));
	skst_query('UPDATE {db_prefix}skst_files SET product_id = 0 WHERE product_id = {int:id}', array('id' => $id));
	$smcFunc['db_transaction']('commit');
	foreach ($files as $f)
		skst_file_gc((int) $f['id']);
	skst_go('manage');
}

function skst_save_variants($productId)
{
	$existing = array();
	foreach (skst_variants($productId) as $v)
		$existing[(int) $v['id']] = $v;
	$rows = (array) ($_POST['variant'] ?? array());
	if (count($rows) > 60)
		skst_abort('invalid');
	foreach ($rows as $key => $row)
	{
		if (!is_array($row))
			continue;
		$label = skst_input($row, 'label');
		$vid = (int) $key;
		$isNew = strpos((string) $key, 'new') === 0;
		if (!$isNew && !isset($existing[$vid]))
			continue;
		if (!$isNew && isset($row['delete']))
		{
			skst_query('DELETE FROM {db_prefix}skst_variants WHERE id = {int:id} AND product_id = {int:p}', array('id' => $vid, 'p' => $productId));
			skst_query('DELETE FROM {db_prefix}skst_cart WHERE variant_id = {int:id}', array('id' => $vid));
			continue;
		}
		if ($label === '')
		{
			if ($isNew)
				continue;
			skst_abort('invalid');
		}
		$stock = skst_input($row, 'stock');
		if (skst_len($label) > 80 || !preg_match('/^(?:-1|[0-9]{1,6})$/D', $stock !== '' ? $stock : '-1'))
			skst_abort('invalid');
		$data = array('label' => $label, 'price' => skst_amount(skst_input($row, 'price'), -1), 'stock' => $stock === '' ? -1 : (int) $stock,
			'sort' => (int) skst_input($row, 'sort'), 'active' => (int) isset($row['active']));
		if ($isNew)
			skst_insert('variants', $data + array('product_id' => $productId));
		else
			skst_query('UPDATE {db_prefix}skst_variants SET label = {string:label}, price = {int:price}, stock = {int:stock}, sort = {int:sort}, active = {int:active} WHERE id = {int:id} AND product_id = {int:p}',
				$data + array('id' => $vid, 'p' => $productId));
	}
}

function skst_abort($key)
{
	global $smcFunc;
	$smcFunc['db_transaction']('rollback');
	skst_error($key);
}

/* =========================================================================
 * Cart (stored per member, survives logging out and other devices)
 * ====================================================================== */

function skst_cart_count($member)
{
	$r = skst_row('SELECT COALESCE(SUM(qty), 0) AS n FROM {db_prefix}skst_cart WHERE member = {int:m}', array('m' => $member));
	return (int) ($r['n'] ?? 0);
}

function skst_cart_change($productId, $variantId, $qty, $add)
{
	global $smcFunc;
	$member = skst_member();
	if (!preg_match('/^[0-9]{1,2}$/D', $qty))
		skst_error('invalid');
	$qty = (int) $qty;
	$key = array('m' => $member, 'p' => $productId, 'v' => $variantId);
	$current = skst_row('SELECT qty FROM {db_prefix}skst_cart WHERE member = {int:m} AND product_id = {int:p} AND variant_id = {int:v}', $key);
	if ($qty === 0 && !$add)
		skst_query('DELETE FROM {db_prefix}skst_cart WHERE member = {int:m} AND product_id = {int:p} AND variant_id = {int:v}', $key);
	else
	{
		$p = skst_product($productId);
		if (!$p || !$p['active'] || !$qty || !skst_group_ok($p['allowed_groups']))
			skst_error('invalid');
		$variants = skst_variants($productId, true);
		$stock = (int) $p['stock'];
		if ($variants)
		{
			$v = null;
			foreach ($variants as $row)
				if ((int) $row['id'] === $variantId)
					$v = $row;
			if (!$v)
				skst_error('choose_variant');
			$stock = (int) $v['stock'];
		}
		elseif ($variantId)
			skst_error('invalid');
		$lines = skst_row('SELECT COUNT(*) AS n FROM {db_prefix}skst_cart WHERE member = {int:m}', array('m' => $member));
		if (!$current && (int) $lines['n'] >= 20)
			skst_error('cart_full');
		if ($add)
			$qty += (int) ($current['qty'] ?? 0);
		if ($p['kind'] === 'group')
			$qty = 1;
		if ($qty > 99 || ($stock >= 0 && $qty > $stock))
			skst_error('stock_error');
		if ($current)
			skst_query('UPDATE {db_prefix}skst_cart SET qty = {int:q}, stamp = {int:now} WHERE member = {int:m} AND product_id = {int:p} AND variant_id = {int:v}', $key + array('q' => $qty, 'now' => time()));
		else
			$smcFunc['db_insert']('ignore', '{db_prefix}skst_cart', array('member' => 'int', 'product_id' => 'int', 'variant_id' => 'int', 'qty' => 'int', 'stamp' => 'int'),
				array($member, $productId, $variantId, $qty, time()), array('member', 'product_id', 'variant_id'));
	}
	unset($_SESSION['skst_ticket'], $_SESSION['skst_review'], $_SESSION['skst_selection'], $_SESSION['skst_owner']);
	skst_go('cart');
}

/* =========================================================================
 * Pricing
 * ====================================================================== */

/** Reads the member's cart against live products. Never trusts stored prices. */
function skst_quote($member)
{
	$items = array();
	$subtotal = 0;
	$currency = '';
	$physical = false;
	$problem = '';
	$cart = skst_rows('SELECT product_id, variant_id, qty FROM {db_prefix}skst_cart WHERE member = {int:m} ORDER BY product_id, variant_id', array('m' => $member));
	$products = $options = $forever = array();
	if ($cart)
	{
		$ids = array_unique(array_map('intval', array_column($cart, 'product_id')));
		foreach (skst_rows('SELECT * FROM {db_prefix}skst_products WHERE id IN ({array_int:ids})', array('ids' => $ids)) as $p)
			$products[(int) $p['id']] = $p;
		foreach (skst_rows('SELECT * FROM {db_prefix}skst_variants WHERE active = 1 AND product_id IN ({array_int:ids}) ORDER BY sort, id', array('ids' => $ids)) as $v)
			$options[(int) $v['product_id']][] = $v;
		if (in_array('group', array_column($products, 'kind'), true))
			foreach (skst_rows('SELECT group_id FROM {db_prefix}skst_grants WHERE member = {int:m} AND active = 1 AND expires = 0', array('m' => $member)) as $g)
				$forever[] = (int) $g['group_id'];
	}
	foreach ($cart as $c)
	{
		$p = $products[(int) $c['product_id']] ?? array();
		$qty = (int) $c['qty'];
		if (!$p)
		{
			$problem = 'changed';
			continue;
		}
		$variants = $options[(int) $p['id']] ?? array();
		$v = null;
		foreach ($variants as $row)
			if ((int) $row['id'] === (int) $c['variant_id'])
				$v = $row;
		if (($variants && !$v) || (!$variants && (int) $c['variant_id']))
			$problem = 'changed';
		$unit = $v && (int) $v['price'] >= 0 ? (int) $v['price'] : (int) $p['price'];
		$stock = $v ? (int) $v['stock'] : (int) $p['stock'];
		if (!$p['active'] || ($stock >= 0 && $qty > $stock))
			$problem = $problem ?: 'stock_error';
		if (!skst_group_ok($p['allowed_groups']))
			$problem = $problem ?: 'not_allowed';
		if ($p['kind'] === 'group' && in_array((int) $p['group_id'], $forever, true))
			$problem = $problem ?: 'already_owned';
		if ($currency !== '' && $p['currency'] !== $currency)
			$problem = 'mixed';
		$currency = $p['currency'];
		$amount = $unit * $qty;
		$subtotal += $amount;
		$physical = $physical || $p['kind'] === 'physical';
		$items[] = array('key' => (int) $p['id'] . ':' . (int) ($v['id'] ?? 0), 'product' => $p, 'variant' => $v, 'qty' => $qty, 'unit' => $unit, 'amount' => $amount, 'stock' => $stock);
	}
	if ($subtotal > 99999999)
		$problem = 'limit';
	$zones = $physical ? skst_zones() : array();
	global $modSettings;
	$pickup = $physical && !empty($modSettings['skst_pickup']);
	if ($physical && !$zones && !$pickup)
		$problem = $problem ?: 'no_shipping';
	return compact('items', 'subtotal', 'currency', 'physical', 'problem', 'zones', 'pickup');
}

/** Validates a coupon code for this cart and member. Returns the coupon row; errors on any problem. */
function skst_coupon_for($code, $q, $member)
{
	$c = skst_row('SELECT * FROM {db_prefix}skst_coupons WHERE code = {string:code} AND active = 1', array('code' => strtoupper($code)));
	$now = time();
	if (!$c || ($c['starts'] && $now < $c['starts']) || ($c['expires'] && $now > $c['expires']) || ($c['max_uses'] && $c['uses'] >= $c['max_uses']))
		skst_error('coupon_error');
	if ($c['per_member'])
	{
		$used = skst_row('SELECT COUNT(*) AS n FROM {db_prefix}skst_coupon_uses AS u INNER JOIN {db_prefix}skst_orders AS o ON (o.id = u.order_id)
			WHERE u.coupon_id = {int:c} AND u.member = {int:m} AND o.state != {string:cancelled}', array('c' => (int) $c['id'], 'm' => $member, 'cancelled' => 'cancelled'));
		if ((int) $used['n'] >= (int) $c['per_member'])
			skst_error('coupon_used');
	}
	$eligible = skst_coupon_eligible($c, $q);
	if (!$eligible['sum'])
		skst_error('coupon_none');
	if ($c['min_spend'] && $eligible['sum'] < $c['min_spend'])
		skst_error('coupon_min');
	return $c;
}
function skst_coupon_eligible($c, $q)
{
	$products = skst_csv_ints($c['products']);
	$cats = skst_csv_ints($c['categories']);
	$keys = array();
	$sum = 0;
	foreach ($q['items'] as $i => $it)
		if ((!$products || in_array((int) $it['product']['id'], $products, true)) && (!$cats || in_array((int) $it['product']['category_id'], $cats, true)))
		{
			$keys[] = $i;
			$sum += $it['amount'];
		}
	return array('keys' => $keys, 'sum' => $sum);
}

/**
 * Works out discount, shipping, tax and total for a quote and a buyer's choices.
 * Discounts are spread over eligible lines; tax is charged on the discounted amounts.
 */
function skst_price($q, $sel, $coupon)
{
	global $modSettings;
	$lines = array();
	foreach ($q['items'] as $i => $it)
		$lines[$i] = array('discount' => 0, 'tax' => 0);
	$discount = 0;
	if ($coupon)
	{
		$el = skst_coupon_eligible($coupon, $q);
		$discount = $coupon['kind'] === 'fixed' ? min((int) $coupon['value'], $el['sum']) : intdiv($el['sum'] * min(100, (int) $coupon['value']), 100);
		$left = $discount;
		foreach ($el['keys'] as $n => $i)
		{
			$share = $n === count($el['keys']) - 1 ? $left : intdiv($q['items'][$i]['amount'] * $discount, max(1, $el['sum']));
			$lines[$i]['discount'] = $share;
			$left -= $share;
		}
	}
	$shipping = 0;
	if ($sel['delivery'] === 'ship' && $sel['zone'])
	{
		$z = $sel['zone'];
		$weight = 0;
		$extra = 0;
		foreach ($q['items'] as $it)
			if ($it['product']['kind'] === 'physical')
			{
				$weight += (int) $it['product']['weight'] * $it['qty'];
				$extra += (int) $it['product']['ship_extra'] * $it['qty'];
			}
		$shipping = (int) $z['base'] + (int) $z['per_kg'] * (int) ceil($weight / 1000) + $extra;
		if ((int) $z['free_over'] > 0 && $q['subtotal'] - $discount >= (int) $z['free_over'])
			$shipping = 0;
		$shipping = min(999999, $shipping);
	}
	$tax = 0;
	$inclusive = !empty($modSettings['skst_tax_inclusive']);
	if (skst_tax_on())
	{
		$def = skst_default_tax_bp();
		foreach ($q['items'] as $i => $it)
		{
			$rate = (int) $it['product']['tax_rate'] >= 0 ? (int) $it['product']['tax_rate'] : $def;
			$base = $it['amount'] - $lines[$i]['discount'];
			$lines[$i]['tax'] = $inclusive ? (int) round($base * $rate / (10000 + $rate)) : (int) round($base * $rate / 10000);
			$tax += $lines[$i]['tax'];
		}
		if ($shipping && !empty($modSettings['skst_tax_shipping']))
			$tax += $inclusive ? (int) round($shipping * $def / (10000 + $def)) : (int) round($shipping * $def / 10000);
	}
	$total = $q['subtotal'] - $discount + $shipping + ($inclusive ? 0 : $tax);
	return array('discount' => $discount, 'shipping' => $shipping, 'tax' => $tax, 'tax_inclusive' => (int) ($inclusive && skst_tax_on()), 'total' => $total, 'lines' => $lines);
}

/** Reads and checks the buyer's choices from the cart form. */
function skst_read_selection($q, $member)
{
	$delivery = $q['physical'] ? skst_input($_POST, 'delivery') : 'digital';
	$allowed = $q['physical'] ? array_merge($q['zones'] ? array('ship') : array(), $q['pickup'] ? array('collect') : array()) : array('digital');
	if (!in_array($delivery, $allowed, true))
		skst_error('invalid');
	$zone = array();
	if ($delivery === 'ship')
	{
		$zid = (int) skst_input($_POST, 'zone');
		foreach ($q['zones'] as $z)
			if ((int) $z['id'] === $zid)
				$zone = $z;
		if (!$zone)
			skst_error('zone_error');
	}
	$address = $delivery === 'ship' ? skst_input($_POST, 'destination') : '';
	if ($delivery === 'ship' && ($address === '' || skst_len($address) > 1000))
		skst_error('address_error');
	$method = skst_input($_POST, 'method');
	if (!in_array($method, skst_methods(), true))
		skst_error('invalid');
	$code = strtoupper(skst_input($_POST, 'coupon'));
	if (strlen($code) > 40)
		skst_error('coupon_error');
	$coupon = $code !== '' ? skst_coupon_for($code, $q, $member) : array();
	$note = skst_input($_POST, 'note');
	if (skst_len($note) > 500)
		skst_error('note_error');
	return array('delivery' => $delivery, 'zone' => $zone, 'address' => $address, 'method' => $method, 'code' => $code, 'coupon' => $coupon, 'note' => $note);
}

function skst_signature($q, $sel, $priced)
{
	$data = array();
	foreach ($q['items'] as $it)
		$data[] = array($it['key'], $it['product']['title'], $it['product']['kind'], $it['unit'], $it['qty'], $it['product']['file_id'], $it['product']['licensing'],
			$it['product']['download_cap'], $it['product']['group_id'], $it['product']['group_days'], $it['product']['tax_rate'], $it['variant']['label'] ?? '');
	return hash('sha256', serialize(array($data, $q['currency'], $sel['delivery'], $sel['zone'], $sel['address'], $sel['method'], $sel['code'], $sel['note'] ?? '',
		$sel['coupon'] ? array($sel['coupon']['id'], $sel['coupon']['kind'], $sel['coupon']['value']) : null, $priced)));
}

/* =========================================================================
 * Review and checkout
 * ====================================================================== */

/** A problem with what the buyer typed: they get the cart back, filled in, instead of an error page. */
class Skst_Soft_Error extends Exception {}

/** What to put in the checkout form: what they just typed, or were reviewing, or else their last address. */
function skst_checkout_form($member)
{
	if (isset($_POST['method']))
		return array('delivery' => skst_input($_POST, 'delivery'), 'zone' => (int) skst_input($_POST, 'zone'), 'address' => skst_input($_POST, 'destination'),
			'method' => skst_input($_POST, 'method'), 'code' => skst_input($_POST, 'coupon'), 'note' => skst_input($_POST, 'note'));
	if (!empty($_SESSION['skst_selection']) && ($_SESSION['skst_owner'] ?? 0) === $member)
		return $_SESSION['skst_selection'];
	$last = skst_row('SELECT delivery, destination, zone_id, pay_method FROM {db_prefix}skst_orders WHERE buyer = {int:m} AND delivery != {string:d} ORDER BY id DESC LIMIT 1', array('m' => $member, 'd' => 'digital'));
	return array('delivery' => $last['delivery'] ?? '', 'zone' => (int) ($last['zone_id'] ?? 0), 'address' => (string) ($last['destination'] ?? ''), 'method' => $last['pay_method'] ?? '', 'code' => '', 'note' => '');
}

/** Ways to pay. Manual payment can be switched off once there is another. */
function skst_methods()
{
	global $modSettings;
	$m = array();
	if (skst_stripe_enabled())
		$m[] = 'stripe';
	if (skst_paypal_enabled())
		$m[] = 'paypal';
	if (!$m || !isset($modSettings['skst_manual']) || !empty($modSettings['skst_manual']))
		array_unshift($m, 'manual');
	return $m;
}

function skst_review_order()
{
	global $context, $txt, $scripturl;
	$member = skst_member();
	$q = skst_quote($member);
	if (!$q['items'] || $q['problem'])
		skst_error($q['problem'] ?: 'changed');
	$sel = skst_read_selection($q, $member);
	$priced = skst_price($q, $sel, $sel['coupon']);
	if ($priced['total'] > 99999999)
		skst_error('limit');
	if (in_array($sel['method'], array('stripe', 'paypal'), true) && $priced['total'] > 0 && $priced['total'] < 50)
		skst_error('minimum');
	$_SESSION['skst_ticket'] = bin2hex(random_bytes(20));
	$_SESSION['skst_owner'] = $member;
	$_SESSION['skst_selection'] = array('delivery' => $sel['delivery'], 'zone' => (int) ($sel['zone']['id'] ?? 0), 'address' => $sel['address'], 'method' => $sel['method'], 'code' => $sel['code'], 'note' => $sel['note']);
	$_SESSION['skst_review'] = skst_signature($q, $sel, $priced);
	$context['skst_quote'] = $q;
	$context['skst_selection'] = $sel;
	$context['skst_priced'] = $priced;
	$context['sub_template'] = 'skst_review';
	$context['page_title'] = $txt['skst_review'];
	$context['linktree'][] = array('name' => $txt['skst_cart'], 'url' => $scripturl . '?action=skullstore;sa=cart');
	$context['linktree'][] = array('name' => $txt['skst_review']);
}

function skst_checkout()
{
	global $smcFunc, $user_info, $modSettings;
	$member = skst_member();
	$ticket = skst_input($_POST, 'ticket');
	if (!preg_match('/^[a-f0-9]{40}$/D', $ticket))
		skst_error('changed');
	$prior = skst_row('SELECT id FROM {db_prefix}skst_orders WHERE ticket = {string:t} AND buyer = {int:b}', array('t' => $ticket, 'b' => $member));
	if ($prior)
		skst_go('order', $prior['id']);
	if (!hash_equals($_SESSION['skst_ticket'] ?? '', $ticket) || ($_SESSION['skst_owner'] ?? 0) !== $member || empty($_SESSION['skst_selection']))
		skst_error('changed');

	$terms = trim((string) ($modSettings['skst_terms'] ?? '')) !== '';
	if ($terms && !isset($_POST['terms']))
		skst_error('terms_error');

	// Rebuild the order exactly as reviewed, from live data, and compare.
	$q = skst_quote($member);
	if (!$q['items'] || $q['problem'])
		skst_error('changed');
	$saved = $_SESSION['skst_selection'];
	$sel = array('delivery' => $saved['delivery'], 'zone' => array(), 'address' => $saved['address'], 'method' => $saved['method'], 'code' => $saved['code'], 'coupon' => array(), 'note' => (string) ($saved['note'] ?? ''));
	foreach ($q['zones'] as $z)
		if ((int) $z['id'] === (int) $saved['zone'])
			$sel['zone'] = $z;
	if ($saved['code'] !== '')
		$sel['coupon'] = skst_coupon_for($saved['code'], $q, $member);
	$priced = skst_price($q, $sel, $sel['coupon']);
	if (skst_signature($q, $sel, $priced) !== ($_SESSION['skst_review'] ?? ''))
		skst_error('changed');

	$smcFunc['db_transaction']('begin');
	if ($sel['coupon'])
	{
		skst_query('UPDATE {db_prefix}skst_coupons SET uses = uses + 1 WHERE id = {int:id} AND active = 1 AND (max_uses = 0 OR uses < max_uses)', array('id' => (int) $sel['coupon']['id']));
		if (!skst_affected())
			skst_abort('coupon_error');
		// The update above makes other checkouts with this coupon wait, so this count can't be out of date.
		if ((int) $sel['coupon']['per_member'])
		{
			$used = skst_row('SELECT COUNT(*) AS n FROM {db_prefix}skst_coupon_uses WHERE coupon_id = {int:c} AND member = {int:m}', array('c' => (int) $sel['coupon']['id'], 'm' => $member));
			if ((int) $used['n'] >= (int) $sel['coupon']['per_member'])
				skst_abort('coupon_used');
		}
	}
	foreach ($q['items'] as $it)
	{
		if ($it['variant'])
		{
			skst_query('UPDATE {db_prefix}skst_variants SET stock = CASE WHEN stock < 0 THEN stock ELSE stock - {int:qty} END
				WHERE id = {int:id} AND product_id = {int:p} AND active = 1 AND (stock < 0 OR stock >= {int:qty})',
				array('qty' => $it['qty'], 'id' => (int) $it['variant']['id'], 'p' => (int) $it['product']['id']));
			if (!skst_affected())
				skst_abort('stock_error');
			skst_query('UPDATE {db_prefix}skst_products SET revision = revision + 1 WHERE id = {int:id} AND active = 1', array('id' => (int) $it['product']['id']));
		}
		else
			skst_query('UPDATE {db_prefix}skst_products SET stock = CASE WHEN stock < 0 THEN stock ELSE stock - {int:qty} END, revision = revision + 1
				WHERE id = {int:id} AND active = 1 AND (stock < 0 OR stock >= {int:qty})', array('qty' => $it['qty'], 'id' => (int) $it['product']['id']));
		if (!skst_affected())
			skst_abort('stock_error');
	}
	$total = $priced['total'];
	$method = $total === 0 ? 'free' : $sel['method'];
	$id = skst_insert('orders', array('buyer' => $member, 'stamp' => time(), 'ticket' => $ticket, 'currency' => $q['currency'], 'subtotal' => $q['subtotal'],
		'discount' => $priced['discount'], 'shipping' => $priced['shipping'], 'total' => $total, 'delivery' => $sel['delivery'], 'destination' => $sel['address'],
		'pay_method' => $method, 'state' => 'pending', 'promo' => $sel['code'], 'tax' => $priced['tax'], 'tax_inclusive' => $priced['tax_inclusive'],
		'coupon_id' => (int) ($sel['coupon']['id'] ?? 0), 'zone_id' => (int) ($sel['zone']['id'] ?? 0), 'zone_name' => (string) ($sel['zone']['name'] ?? ''),
		'buyer_name' => skst_cut(un_htmlspecialchars($user_info['name']), 80), 'email' => (string) $user_info['email'], 'stripe_session' => '', 'pay_started' => 0, 'tracking' => '',
		'refunded' => 0, 'pay_ref' => '', 'capture_ref' => '', 'pay_attempt' => 0, 'paid_at' => 0, 'buyer_note' => $sel['note'], 'staff_note' => '', 'terms_at' => $terms ? time() : 0));
	foreach ($q['items'] as $i => $it)
	{
		$p = $it['product'];
		skst_insert('lines', array('order_id' => $id, 'product_id' => (int) $p['id'], 'title' => $p['title'], 'kind' => $p['kind'], 'price' => $it['unit'], 'qty' => $it['qty'],
			'file_id' => (int) $p['file_id'], 'license_key' => $p['licensing'] ? strtoupper(implode('-', str_split(bin2hex(random_bytes(12)), 6))) : '',
			'download_cap' => (int) $p['download_cap'], 'downloads' => 0, 'variant_id' => (int) ($it['variant']['id'] ?? 0), 'variant_label' => (string) ($it['variant']['label'] ?? ''),
			'tax' => $priced['lines'][$i]['tax'], 'discount' => $priced['lines'][$i]['discount'], 'group_id' => (int) $p['group_id'], 'group_days' => (int) $p['group_days'],
			'weight' => (int) $p['weight'], 'restocked' => 0));
	}
	if ($sel['coupon'])
		skst_insert('coupon_uses', array('coupon_id' => (int) $sel['coupon']['id'], 'member' => $member, 'order_id' => $id));
	skst_query('DELETE FROM {db_prefix}skst_cart WHERE member = {int:m}', array('m' => $member));
	$smcFunc['db_transaction']('commit');
	unset($_SESSION['skst_ticket'], $_SESSION['skst_review'], $_SESSION['skst_selection'], $_SESSION['skst_owner']);

	$o = skst_order_raw($id);
	skst_on_event('created', $o);
	if ($total === 0)
		skst_transition($o, 'paid', array('verified' => true));
	skst_go('order', $id);
}

/* =========================================================================
 * Order state
 * ====================================================================== */

/**
 * Moves an order between states. Options: verified (a gateway confirmed it), manager (staff action),
 * quiet (return false instead of showing an error, for webhooks and tasks), tracking, capture_ref.
 */
function skst_transition($o, $next, $opts = array())
{
	global $smcFunc;
	$quiet = !empty($opts['quiet']);
	$verified = !empty($opts['verified']);
	$manager = !empty($opts['manager']);
	$old = $o['state'];
	$ok = false;
	if ($old === 'pending' && $next === 'paid' && ($verified || ($manager && $o['pay_method'] === 'manual')))
	{
		$ok = true;
		$next = $o['delivery'] === 'digital' ? 'fulfilled' : 'paid';
	}
	elseif ($old === 'pending' && $next === 'cancelled' && ($verified || ($manager && (in_array($o['pay_method'], array('manual', 'free'), true) || !(int) $o['pay_started']))))
		$ok = true;
	elseif ($old === 'paid' && $next === 'fulfilled' && ($manager || $verified))
		$ok = true;
	// Nothing was paid for a free order, so there is nothing to refund: it is simply cancelled.
	elseif (in_array($old, array('paid', 'fulfilled'), true) && $next === 'cancelled' && $manager && !(int) $o['total'])
		$ok = true;
	if (!$ok)
	{
		if ($quiet)
			return false;
		skst_error('changed');
	}
	$tracking = $old === 'paid' ? (string) ($opts['tracking'] ?? '') : (string) $o['tracking'];
	if (skst_len($tracking) > 160)
	{
		if ($quiet)
			return false;
		skst_error('invalid');
	}
	$smcFunc['db_transaction']('begin');
	skst_query('UPDATE {db_prefix}skst_orders SET state = {string:next}, tracking = {string:tracking}, paid_at = {int:paid_at}, capture_ref = {string:cap}
		WHERE id = {int:id} AND state = {string:old} AND pay_started = {int:started}',
		array('id' => (int) $o['id'], 'old' => $old, 'next' => $next, 'tracking' => $tracking, 'started' => (int) $o['pay_started'],
			'paid_at' => $old === 'pending' && $next !== 'cancelled' ? time() : (int) $o['paid_at'],
			'cap' => isset($opts['capture_ref']) && $opts['capture_ref'] !== '' ? (string) $opts['capture_ref'] : (string) $o['capture_ref']));
	if (!skst_affected())
	{
		$smcFunc['db_transaction']('rollback');
		if ($quiet)
			return false;
		skst_error('changed');
	}
	if ($next === 'cancelled')
		skst_release($o, true);
	$smcFunc['db_transaction']('commit');

	$fresh = skst_order_raw((int) $o['id']);
	$extra = array('old' => $old);
	if ($old === 'pending' && in_array($next, array('paid', 'fulfilled'), true))
	{
		skst_grant_order($fresh);
		skst_on_event('paid', $fresh, $extra);
		if ($next === 'fulfilled')
			skst_on_event('fulfilled', $fresh, $extra);
	}
	elseif ($next === 'fulfilled')
		skst_on_event('fulfilled', $fresh, $extra);
	elseif ($next === 'cancelled')
	{
		if ($old !== 'pending')
			skst_revoke_order($fresh);
		skst_on_event('cancelled', $fresh, $extra);
	}
	return true;
}

/**
 * Puts an order's items back into stock (once per line) and, for cancellations, frees its coupon use.
 * $only limits it to those order line ids (refunds); null means every line.
 */
function skst_release($o, $coupon, $only = null)
{
	foreach (skst_lines((int) $o['id']) as $line)
	{
		if ((int) $line['restocked'] || ($only !== null && !in_array((int) $line['id'], $only, true)))
			continue;
		if ((int) $line['variant_id'])
			skst_query('UPDATE {db_prefix}skst_variants SET stock = CASE WHEN stock < 0 THEN stock ELSE stock + {int:qty} END WHERE id = {int:id}', array('qty' => (int) $line['qty'], 'id' => (int) $line['variant_id']));
		else
			skst_query('UPDATE {db_prefix}skst_products SET stock = CASE WHEN stock < 0 THEN stock ELSE stock + {int:qty} END WHERE id = {int:id}', array('qty' => (int) $line['qty'], 'id' => (int) $line['product_id']));
		skst_query('UPDATE {db_prefix}skst_products SET revision = revision + 1 WHERE id = {int:id}', array('id' => (int) $line['product_id']));
		skst_query('UPDATE {db_prefix}skst_lines SET restocked = 1 WHERE id = {int:id}', array('id' => (int) $line['id']));
	}
	if ($coupon && (int) $o['coupon_id'])
	{
		skst_query('UPDATE {db_prefix}skst_coupons SET uses = CASE WHEN uses > 0 THEN uses - 1 ELSE 0 END WHERE id = {int:id}', array('id' => (int) $o['coupon_id']));
		skst_query('DELETE FROM {db_prefix}skst_coupon_uses WHERE order_id = {int:id}', array('id' => (int) $o['id']));
	}
}

/**
 * Refunds part or all of a paid order. The gateway refund happens first; the store records it after.
 * $restock lists the order lines to put back into stock. $seen is how much had been refunded when the
 * page was opened: if that has moved on, somebody (or a second click) got there first.
 */
function skst_refund($o, $amount, $restock, $note, $seen)
{
	isAllowedTo('skst_manage');
	if (!in_array($o['state'], array('paid', 'fulfilled'), true) || $amount < 1 || $amount > (int) $o['total'] - (int) $o['refunded'] || skst_len($note) > 255)
		skst_error('refund_error');
	// One at a time. The lock lets go by itself after two minutes, in case this request never finishes.
	skst_query('UPDATE {db_prefix}skst_orders SET refund_lock = {int:now} WHERE id = {int:id} AND refunded = {int:seen} AND refund_lock < {int:stale}',
		array('now' => time(), 'id' => (int) $o['id'], 'seen' => $seen, 'stale' => time() - 120));
	if (!skst_affected())
		skst_error('refund_seen');
	$count = skst_row('SELECT COUNT(*) AS n FROM {db_prefix}skst_refunds WHERE order_id = {int:id}', array('id' => (int) $o['id']));
	$ref = skst_gateway_refund($o, $amount, (int) $count['n'] + 1);
	$done = $ref !== false && skst_record_refund($o, $amount, (string) $ref, $note, skst_member(), $restock);
	skst_query('UPDATE {db_prefix}skst_orders SET refund_lock = 0 WHERE id = {int:id}', array('id' => (int) $o['id']));
	if (!$done)
		skst_error($ref === false ? 'refund_gateway' : 'changed');
}

/**
 * Writes down a refund that has been made, here or at the gateway, once.
 * A full refund marks the order refunded, removes bought membergroups and stops downloads.
 */
function skst_record_refund($o, $amount, $ref, $note, $member, $restock)
{
	global $smcFunc;
	if ($ref !== '' && skst_row('SELECT id FROM {db_prefix}skst_refunds WHERE order_id = {int:id} AND gateway_ref = {string:ref}', array('id' => (int) $o['id'], 'ref' => $ref)))
		return true;
	$smcFunc['db_transaction']('begin');
	skst_query('UPDATE {db_prefix}skst_orders SET state = CASE WHEN refunded + {int:amt} >= total THEN {string:refunded} ELSE state END, refunded = refunded + {int:amt}
		WHERE id = {int:id} AND state IN ({array_string:ok}) AND refunded + {int:amt} <= total',
		array('amt' => $amount, 'refunded' => 'refunded', 'id' => (int) $o['id'], 'ok' => array('paid', 'fulfilled')));
	if (!skst_affected())
	{
		$smcFunc['db_transaction']('rollback');
		return false;
	}
	skst_insert('refunds', array('order_id' => (int) $o['id'], 'amount' => $amount, 'stamp' => time(), 'member' => $member, 'gateway_ref' => $ref, 'note' => $note, 'restocked' => (int) (bool) $restock));
	if ($restock)
		skst_release($o, false, $restock);
	$smcFunc['db_transaction']('commit');
	$fresh = skst_order_raw((int) $o['id']);
	if ($fresh['state'] === 'refunded')
		skst_revoke_order($fresh);
	skst_on_event('refunded', $fresh, array('amount' => $amount, 'old' => $o['state']));
	return true;
}

/** Staff "cancel anyway" for pending card orders. Checks the gateway first so a paid order is never cancelled. */
function skst_force_cancel($o)
{
	if ($o['state'] !== 'pending')
		skst_error('changed');
	$result = skst_gateway_sync($o, true);
	if ($result === 'paid' || $result === 'cancelled')
		return;
	skst_error($result === 'wait' ? 'gateway_wait' : 'stripe_error');
}

/* =========================================================================
 * Membergroup products
 * ====================================================================== */

function skst_member_groups($member)
{
	$m = skst_row('SELECT id_group, additional_groups FROM {db_prefix}members WHERE id_member = {int:id}', array('id' => $member));
	if (!$m)
		return array();
	return array_merge(array((int) $m['id_group']), skst_csv_ints($m['additional_groups']));
}

/** Gives (or extends) the membergroups bought in an order. Safe to call more than once. */
function skst_grant_order($o)
{
	global $sourcedir;
	foreach (skst_lines((int) $o['id']) as $line)
	{
		if ($line['kind'] !== 'group' || !(int) $line['group_id'])
			continue;
		if (skst_row('SELECT id FROM {db_prefix}skst_grants WHERE line_id = {int:l}', array('l' => (int) $line['id'])))
			continue;
		$member = (int) $o['buyer'];
		$group = (int) $line['group_id'];
		$days = (int) $line['group_days'];
		$prev = skst_row('SELECT * FROM {db_prefix}skst_grants WHERE member = {int:m} AND group_id = {int:g} AND active = 1 ORDER BY id DESC LIMIT 1', array('m' => $member, 'g' => $group));
		$now = time();
		if ($prev)
		{
			$had = (int) $prev['had_before'];
			$expires = ($days === 0 || (int) $prev['expires'] === 0) ? 0 : max((int) $prev['expires'], $now) + $days * 86400;
			skst_query('UPDATE {db_prefix}skst_grants SET active = 0 WHERE id = {int:id}', array('id' => (int) $prev['id']));
		}
		else
		{
			$had = (int) in_array($group, skst_member_groups($member), true);
			$expires = $days === 0 ? 0 : $now + $days * 86400;
		}
		skst_insert('grants', array('member' => $member, 'group_id' => $group, 'order_id' => (int) $o['id'], 'line_id' => (int) $line['id'], 'expires' => $expires,
			'had_before' => $had, 'active' => 1, 'stamp' => $now));
		if (!in_array($group, skst_member_groups($member), true))
		{
			require_once $sourcedir . '/Subs-Membergroups.php';
			addMembersToGroup(array($member), $group, 'only_additional', true, true);
		}
	}
}

/** Ends one grant; removes the group unless the member had it before or holds another active grant. */
function skst_revoke_grant($g)
{
	global $sourcedir;
	skst_query('UPDATE {db_prefix}skst_grants SET active = 0 WHERE id = {int:id}', array('id' => (int) $g['id']));
	if ((int) $g['had_before'])
		return;
	if (skst_row('SELECT id FROM {db_prefix}skst_grants WHERE member = {int:m} AND group_id = {int:g} AND active = 1', array('m' => (int) $g['member'], 'g' => (int) $g['group_id'])))
		return;
	require_once $sourcedir . '/Subs-Membergroups.php';
	removeMembersFromGroups(array((int) $g['member']), array((int) $g['group_id']), true, true);
}

/**
 * After a refund or cancellation: works out again what the member has left of each group in the order, from
 * the purchases that still stand. Taking back the second of two 30-day purchases leaves the first one running.
 */
function skst_revoke_order($o)
{
	global $sourcedir;
	$member = (int) $o['buyer'];
	$groups = array();
	foreach (skst_rows('SELECT DISTINCT group_id FROM {db_prefix}skst_grants WHERE order_id = {int:id}', array('id' => (int) $o['id'])) as $g)
		$groups[] = (int) $g['group_id'];
	foreach ($groups as $group)
	{
		$had = 0;
		$until = -1;
		$keep = 0;
		foreach (skst_rows('SELECT g.id, g.stamp, g.had_before, l.group_days, o.state FROM {db_prefix}skst_grants AS g
				INNER JOIN {db_prefix}skst_lines AS l ON (l.id = g.line_id) INNER JOIN {db_prefix}skst_orders AS o ON (o.id = g.order_id)
			WHERE g.member = {int:m} AND g.group_id = {int:g} ORDER BY g.id', array('m' => $member, 'g' => $group)) as $g)
		{
			$had = max($had, (int) $g['had_before']);
			if (!in_array($g['state'], array('paid', 'fulfilled'), true))
				continue;
			$keep = (int) $g['id'];
			if ((int) $g['group_days'] === 0)
				$until = 0;
			elseif ($until !== 0)
				$until = max($until, (int) $g['stamp']) + (int) $g['group_days'] * 86400;
		}
		$still = $keep && ($until === 0 || $until > time());
		skst_query('UPDATE {db_prefix}skst_grants SET active = 0 WHERE member = {int:m} AND group_id = {int:g}', array('m' => $member, 'g' => $group));
		if ($still)
			skst_query('UPDATE {db_prefix}skst_grants SET active = 1, expires = {int:until} WHERE id = {int:id}', array('until' => $until, 'id' => $keep));
		elseif (!$had)
		{
			require_once $sourcedir . '/Subs-Membergroups.php';
			removeMembersFromGroups(array($member), array($group), true, true);
		}
	}
}

/* =========================================================================
 * Downloads, orders lists, reviews
 * ====================================================================== */

function skst_download($orderId)
{
	$o = skst_order($orderId);
	if ((int) $o['buyer'] !== skst_member() || !in_array($o['state'], array('paid', 'fulfilled'), true))
		skst_error('missing');
	$lineId = (int) skst_input($_POST, 'line');
	$line = skst_row('SELECT l.*, p.file_id AS current_file, p.file_updates FROM {db_prefix}skst_lines AS l LEFT JOIN {db_prefix}skst_products AS p ON (p.id = l.product_id)
		WHERE l.order_id = {int:o} AND l.id = {int:l}', array('o' => $orderId, 'l' => $lineId));
	if (!$line || !(int) $line['file_id'])
		skst_error('missing');
	$fileId = !empty($line['file_updates']) && (int) $line['current_file'] ? (int) $line['current_file'] : (int) $line['file_id'];
	$file = skst_row('SELECT * FROM {db_prefix}skst_files WHERE id = {int:id}', array('id' => $fileId));
	// A file missing from disk must not use up one of the buyer's downloads.
	if (!$file || ($file['path'] !== '' && !is_file(skst_storage_dir() . '/' . $file['path'])))
	{
		if ($file)
			log_error('Skull Store: download file #' . (int) $file['id'] . ' is missing from ' . skst_storage_dir(), 'general');
		skst_error('missing');
	}
	skst_query('UPDATE {db_prefix}skst_lines SET downloads = downloads + 1 WHERE order_id = {int:o} AND id = {int:l} AND (download_cap = 0 OR downloads < download_cap)',
		array('o' => $orderId, 'l' => $lineId));
	if (!skst_affected())
		skst_error('exhausted');
	if ($file['name'] === '' && $file['filename'] !== '')
		$file['name'] = $file['filename'];
	skst_send_file($file, true);
}

function skst_list_orders($page, $start)
{
	global $context;
	$member = skst_member();
	$where = $page === 'orders' ? 'buyer = {int:buyer}' : '1=1';
	$params = array('buyer' => $member, 'start' => $start, 'esc' => '!');
	$state = skst_input($_GET, 'state');
	if (in_array($state, array('pending', 'paid', 'fulfilled', 'cancelled', 'refunded'), true))
	{
		$where .= ' AND state = {string:state}';
		$params['state'] = $state;
	}
	$find = skst_get('find');
	if ($page === 'queue' && $find !== '')
	{
		if (preg_match('/^#?([0-9]{1,9})$/D', $find, $m))
		{
			$where .= ' AND id = {int:find_id}';
			$params['find_id'] = (int) $m[1];
		}
		else
		{
			$where .= ' AND LOWER(buyer_name) LIKE {string:find} ESCAPE {string:esc}';
			$params['find'] = '%' . skst_like(function_exists('mb_strtolower') ? mb_strtolower($find, 'UTF-8') : strtolower($find)) . '%';
		}
	}
	$context['skst_state'] = $state;
	$context['skst_rows'] = skst_rows('SELECT id, buyer, buyer_name, state, total, refunded, currency, stamp, pay_method, delivery FROM {db_prefix}skst_orders WHERE ' . $where . ' ORDER BY id DESC LIMIT 31 OFFSET {int:start}', $params);
}

function skst_has_bought($member, $productId)
{
	return (bool) skst_row('SELECT l.id FROM {db_prefix}skst_lines AS l INNER JOIN {db_prefix}skst_orders AS o ON (o.id = l.order_id)
		WHERE o.buyer = {int:m} AND l.product_id = {int:p} AND o.state IN ({array_string:ok}) LIMIT 1', array('m' => $member, 'p' => $productId, 'ok' => array('paid', 'fulfilled')));
}

function skst_review_save($productId)
{
	global $smcFunc, $modSettings, $user_info;
	$member = skst_member();
	if (empty($modSettings['skst_reviews']) || !skst_product($productId) || !skst_has_bought($member, $productId))
		skst_error('review_error');
	$rating = (int) skst_input($_POST, 'rating');
	$body = skst_input($_POST, 'body');
	if ($rating < 1 || $rating > 5 || skst_len($body) > 2000)
		skst_error('review_error');
	$approved = (int) (empty($modSettings['skst_reviews_approve']) || allowedTo('skst_manage'));
	$existing = skst_row('SELECT id FROM {db_prefix}skst_reviews WHERE product_id = {int:p} AND member = {int:m}', array('p' => $productId, 'm' => $member));
	if ($existing)
		skst_query('UPDATE {db_prefix}skst_reviews SET rating = {int:r}, body = {string:b}, stamp = {int:now}, approved = {int:a} WHERE id = {int:id}',
			array('r' => $rating, 'b' => $body, 'now' => time(), 'a' => $approved, 'id' => (int) $existing['id']));
	else
	{
		$smcFunc['db_insert']('ignore', '{db_prefix}skst_reviews', array('product_id' => 'int', 'member' => 'int', 'member_name' => 'string', 'rating' => 'int', 'body' => 'string', 'stamp' => 'int', 'approved' => 'int'),
			array($productId, $member, skst_cut(un_htmlspecialchars($user_info['name']), 80), $rating, $body, time(), $approved), array('product_id', 'member'));
		if (function_exists('BSAR_emit'))
			BSAR_emit('skst_review_added', 'skst:review:' . $productId . ':' . $member, array('member' => $member, 'value' => $rating));
		call_integration_hook('integrate_skull_store_review', array($productId, $member, $rating));
	}
	skst_go('product', $productId);
}

function skst_review_moderate($reviewId, $do)
{
	if ($do === 'approve')
		skst_query('UPDATE {db_prefix}skst_reviews SET approved = 1 WHERE id = {int:id}', array('id' => $reviewId));
	elseif ($do === 'delete')
		skst_query('DELETE FROM {db_prefix}skst_reviews WHERE id = {int:id}', array('id' => $reviewId));
	else
		skst_error('invalid');
}
