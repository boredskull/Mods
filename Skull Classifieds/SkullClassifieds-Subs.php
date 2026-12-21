<?php
/**
 * Skull Classifieds - shared helpers, photos, alerts and scheduled work.
 *
 * @package Skull Classifieds
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');

if (!defined('SKC_VERSION'))
	define('SKC_VERSION', '1.2.0');

/* ---------------------------------------------------------------------
 * Small helpers
 * ------------------------------------------------------------------- */

function skc_input($data, $key)
{
	return isset($data[$key]) && is_string($data[$key]) ? trim($data[$key]) : '';
}

function skc_error($key)
{
	loadLanguage('SkullClassifieds');
	fatal_lang_error('skc_' . $key, false);
}

function skc_member()
{
	global $user_info;
	if ($user_info['is_guest'])
		is_not_guest();
	return (int) $user_info['id'];
}

function skc_rows($sql, $params = array())
{
	global $smcFunc;
	$result = $smcFunc['db_query']('', $sql, $params);
	$rows = array();
	while ($row = $smcFunc['db_fetch_assoc']($result))
		$rows[] = $row;
	$smcFunc['db_free_result']($result);
	return $rows;
}

/** Escape text that is NOT stored in SMF's htmlspecialchars form (setting values, fixed keys). */
function skc_escape($text)
{
	return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Escape a LIKE pattern fragment so % and _ typed by members are literal. */
function skc_like($text)
{
	return addcslashes($text, '\\%_');
}

function skc_currencies()
{
	return array('GBP', 'EUR', 'USD', 'CAD', 'AUD');
}

/** Format an amount in minor units; the currency code is whitelisted so it is safe to echo. */
function skc_money($cents, $currency)
{
	$currency = in_array($currency, skc_currencies(), true) ? $currency : 'GBP';
	return $currency . ' ' . number_format(((int) $cents) / 100, 2);
}

/** Parse a decimal amount entered by a member into minor units. */
function skc_cents($value, $fatal = true)
{
	$value = str_replace(',', '', trim((string) $value));
	if (!preg_match('/^([0-9]{1,7})(?:\.([0-9]{1,2}))?$/D', $value, $m))
	{
		if ($fatal)
			skc_error('amount_error');
		return false;
	}
	return (int) $m[1] * 100 + (isset($m[2]) ? (int) str_pad($m[2], 2, '0') : 0);
}

function skc_setting($key, $default)
{
	global $modSettings;
	return isset($modSettings[$key]) && $modSettings[$key] !== '' ? $modSettings[$key] : $default;
}

/** Minimum bid step in minor units (setting is stored as a decimal amount). */
function skc_bid_step()
{
	$step = (int) round(((float) skc_setting('skc_bid_step', 1)) * 100);
	return max(1, $step);
}

/** Visible-to-everyone listing states. */
function skc_public_states()
{
	return array('open', 'reserved', 'closed', 'sold');
}

/** Categories as id => name (names are stored htmlspecialchars'd, like the rest of SMF). */
function skc_categories()
{
	if (($cats = cache_get_data('skc_categories', 600)) !== null)
		return $cats;

	$cats = array();
	foreach (skc_rows('SELECT id_cat, name FROM {db_prefix}skc_categories ORDER BY sort, id_cat') as $row)
		$cats[(int) $row['id_cat']] = $row['name'];

	cache_put_data('skc_categories', $cats, 600);
	return $cats;
}

/**
 * Read-only accessor for companion mods (Activity Stream, Digest...).
 * Returns null when the current member may not see the listing. Text fields
 * are already htmlspecialchars'd exactly like SMF message subjects.
 */
function skc_public_listing($id)
{
	global $user_info;

	if (!allowedTo('skc_view'))
		return null;

	$rows = skc_rows('
		SELECT l.id, l.owner, l.title, l.kind, l.price, l.currency, l.status, l.expires, l.town, l.id_cat, l.featured_until
		FROM {db_prefix}skc_listings AS l
		WHERE l.id = {int:id}', array('id' => (int) $id));

	if (!$rows)
		return null;

	$row = $rows[0];
	if (!in_array($row['status'], skc_public_states(), true) && (int) $row['owner'] !== (int) $user_info['id'] && !allowedTo('skc_moderate'))
		return null;

	return $row;
}

/* ---------------------------------------------------------------------
 * Photos (stored as re-encoded files, never in the database)
 * ------------------------------------------------------------------- */

function skc_photo_dir()
{
	global $boarddir;
	$dir = $boarddir . '/skc_photos';

	if (!is_dir($dir))
	{
		@mkdir($dir, 0755, true);
		@file_put_contents($dir . '/index.php', "<?php\nheader('Location: ../index.php');\n");
		@file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n");
	}

	return $dir;
}

/**
 * Re-encode an image with GD. This drops EXIF (including GPS location),
 * applies camera orientation, caps the size and writes a full image and a thumbnail.
 * Returns array(file, mime, width, height) or a language-key string on failure.
 */
function skc_store_image($path)
{
	if (!function_exists('imagecreatefromstring') || !function_exists('imagecreatetruecolor'))
		return 'photo_gd';

	$info = @getimagesize($path);
	$types = array(IMAGETYPE_JPEG, IMAGETYPE_PNG);
	if (defined('IMAGETYPE_WEBP') && function_exists('imagewebp'))
		$types[] = IMAGETYPE_WEBP;

	if (!$info || !in_array($info[2], $types, true) || $info[0] < 1 || $info[1] < 1 || $info[0] > 8000 || $info[1] > 8000 || $info[0] * $info[1] > 40000000)
		return 'photo_error';

	// Roughly 5 bytes per pixel while decoding and resizing.
	setMemoryLimit(max(128, (int) ceil($info[0] * $info[1] * 5 / 1048576) + 64) . 'M');

	$src = @imagecreatefromstring((string) @file_get_contents($path));
	if (!$src)
		return 'photo_error';

	// Camera orientation, so portrait phone photos are not sideways once EXIF is gone.
	if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data'))
	{
		$exif = @exif_read_data($path);
		$turn = array(3 => 180, 6 => -90, 8 => 90);
		if (!empty($exif['Orientation']) && isset($turn[$exif['Orientation']]))
		{
			$rotated = imagerotate($src, $turn[$exif['Orientation']], 0);
			if ($rotated)
			{
				imagedestroy($src);
				$src = $rotated;
			}
		}
	}

	$alpha = $info[2] !== IMAGETYPE_JPEG;
	$ext = $alpha ? 'png' : 'jpg';
	$name = bin2hex(random_bytes(16));
	$dir = skc_photo_dir();
	$out = array();

	foreach (array('' => 1600, '_t' => 480) as $suffix => $max)
	{
		$w = imagesx($src);
		$h = imagesy($src);
		$scale = min(1, $max / max($w, $h));
		$nw = max(1, (int) round($w * $scale));
		$nh = max(1, (int) round($h * $scale));

		$dst = imagecreatetruecolor($nw, $nh);
		if ($alpha)
		{
			imagealphablending($dst, false);
			imagesavealpha($dst, true);
			imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
		}
		imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

		$file = $dir . '/' . $name . $suffix . '.' . $ext;
		$ok = $alpha ? imagepng($dst, $file, 6) : imagejpeg($dst, $file, 85);
		imagedestroy($dst);

		if (!$ok)
		{
			imagedestroy($src);
			skc_delete_photo_files($name . '.' . $ext);
			return 'photo_error';
		}

		if ($suffix === '')
			$out = array('file' => $name . '.' . $ext, 'mime' => $alpha ? 'image/png' : 'image/jpeg', 'width' => $nw, 'height' => $nh);
	}

	imagedestroy($src);
	return $out;
}

function skc_delete_photo_files($file)
{
	if (!preg_match('/^[a-f0-9]{32}\.(jpg|png)$/D', $file))
		return;

	$dir = skc_photo_dir();
	@unlink($dir . '/' . $file);
	@unlink($dir . '/' . preg_replace('/\.(jpg|png)$/', '_t.$1', $file));
}

/**
 * Validate and store the uploaded photos[] files. Nothing is kept if any file fails.
 */
function skc_process_uploads($room)
{
	$stored = array();
	if (empty($_FILES['photos']['name']) || !is_array($_FILES['photos']['name']))
		return $stored;

	$limit = max(1, min(20, (int) skc_setting('skc_photo_mb', 5))) * 1048576;
	$fail = '';

	foreach (array_keys($_FILES['photos']['name']) as $i)
	{
		$error = (int) $_FILES['photos']['error'][$i];
		if ($error === UPLOAD_ERR_NO_FILE)
			continue;

		if (count($stored) >= $room)
		{
			$fail = 'photo_count';
			break;
		}

		$tmp = $_FILES['photos']['tmp_name'][$i];
		if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($tmp) || filesize($tmp) > $limit)
		{
			$fail = 'photo_error';
			break;
		}

		$result = skc_store_image($tmp);
		if (!is_array($result))
		{
			$fail = $result;
			break;
		}
		$stored[] = $result;
	}

	if ($fail !== '')
	{
		foreach ($stored as $photo)
			skc_delete_photo_files($photo['file']);
		skc_error($fail);
	}

	return $stored;
}

/** Stream a photo after checking the member may see its listing. */
function skc_photo_output($photo_id, $thumb)
{
	global $context, $user_info;

	$rows = skc_rows('
		SELECT p.file, p.mime, l.status, l.owner
		FROM {db_prefix}skc_photos AS p
			INNER JOIN {db_prefix}skc_listings AS l ON (l.id = p.listing)
		WHERE p.id = {int:id}', array('id' => (int) $photo_id));

	if (!$rows || (!in_array($rows[0]['status'], skc_public_states(), true) && (int) $rows[0]['owner'] !== (int) $user_info['id'] && empty($context['skc_mod'])))
		send_http_status(404);
	elseif (preg_match('/^([a-f0-9]{32})\.(jpg|png)$/D', $rows[0]['file'], $m))
	{
		$file = skc_photo_dir() . '/' . $m[1] . ($thumb ? '_t' : '') . '.' . $m[2];
		if (is_file($file))
		{
			while (@ob_get_level() > 0)
				@ob_end_clean();

			header('Content-Type: ' . ($m[2] === 'png' ? 'image/png' : 'image/jpeg'));
			header('Content-Length: ' . filesize($file));
			header('Cache-Control: private, max-age=86400');
			header('X-Content-Type-Options: nosniff');
			header('Content-Disposition: inline');
			readfile($file);
			die;
		}
		send_http_status(404);
	}
	else
		send_http_status(404);

	die;
}

/* ---------------------------------------------------------------------
 * Alerts
 * ------------------------------------------------------------------- */

/** Which preference group each alert action belongs to (see skc_alert_types). */
function skc_alert_group($action)
{
	$map = array(
		'offer' => 'skc_offers', 'counter' => 'skc_offers', 'accepted' => 'skc_offers', 'declined' => 'skc_offers',
		'withdrawn' => 'skc_offers', 'bought' => 'skc_offers', 'released' => 'skc_offers',
		'bid' => 'skc_bids', 'outbid' => 'skc_bids', 'won' => 'skc_bids', 'auction_sold' => 'skc_bids', 'auction_ended' => 'skc_bids',
		'expired' => 'skc_listings', 'approved' => 'skc_listings', 'hidden' => 'skc_listings', 'featured' => 'skc_listings',
		'paid' => 'skc_payments', 'payment_received' => 'skc_payments', 'refunded' => 'skc_payments', 'auto_refunded' => 'skc_payments',
		'reported' => 'skc_reports', 'pending' => 'skc_reports',
	);
	return isset($map[$action]) ? $map[$action] : 'skc_listings';
}

/**
 * Send an SMF alert to members, respecting each member's alert preferences.
 * $title must be the stored (already escaped) listing title.
 */
function skc_alert($members, $action, $listing_id, $title, $extra = array(), $system = false)
{
	global $smcFunc, $user_info, $sourcedir;

	// System alerts (auction endings, time-outs) have no sender and may reach the current member.
	$self = !$system && empty($user_info['is_guest']) ? (int) $user_info['id'] : 0;
	$members = array_values(array_diff(array_unique(array_map('intval', (array) $members)), array(0, $self)));
	if (!$members)
		return;

	require_once($sourcedir . '/Subs-Notify.php');
	$pref = skc_alert_group($action);
	$prefs = getNotifyPrefs($members, $pref, true);

	$rows = array();
	$sent = array();
	foreach ($members as $member)
	{
		// No stored preference means the default (on).
		if (isset($prefs[$member][$pref]) && !((int) $prefs[$member][$pref] & 0x01))
			continue;

		$rows[] = array(
			time(), $member, $self, $self ? $user_info['name'] : '', 'skc', (int) $listing_id, $action, 0,
			$smcFunc['json_encode'](array('title' => $title) + $extra),
		);
		$sent[] = $member;
	}

	if (!$rows)
		return;

	$smcFunc['db_insert']('insert', '{db_prefix}user_alerts',
		array('alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string',
			'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string'),
		$rows, array('id_alert'));

	updateMemberData($sent, array('alerts' => '+'));
}

/** Alert everyone who can moderate classifieds. */
function skc_alert_moderators($action, $listing_id, $title)
{
	global $sourcedir;
	require_once($sourcedir . '/Subs-Members.php');
	skc_alert(membersAllowedTo('skc_moderate'), $action, $listing_id, $title);
}

/* ---------------------------------------------------------------------
 * Time-based work: auction endings, expiry notices, reservation time-outs
 * ------------------------------------------------------------------- */

/**
 * Page-view catch-up. The scheduled task does this every 15 minutes; page views only
 * fill the gaps, at most once a minute when SMF caching is on (every view without it).
 */
function skc_catch_up()
{
	if (cache_get_data('skc_catch_up', 60) !== null)
		return;
	cache_put_data('skc_catch_up', time(), 60);
	skc_finalize(10);
}

/** Scheduled task entry point (see install.php). */
function skc_task()
{
	skc_finalize(200);
	return true;
}

function skc_finalize($limit = 20)
{
	global $smcFunc;

	$now = time();

	// 1. Listings that have just ended: tell the right people exactly once.
	$ended = skc_rows('
		SELECT id, owner, bidder, kind, title, price, currency
		FROM {db_prefix}skc_listings
		WHERE status = {string:open} AND expires <= {int:now} AND notified = {int:no}
		ORDER BY expires
		LIMIT {int:limit}', array('open' => 'open', 'now' => $now, 'no' => 0, 'limit' => (int) $limit));

	foreach ($ended as $row)
	{
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}skc_listings SET notified = {int:yes}
			WHERE id = {int:id} AND notified = {int:no}', array('id' => $row['id'], 'yes' => 1, 'no' => 0));

		if (!$smcFunc['db_affected_rows']())
			continue;

		$amount = array('amount' => skc_money($row['price'], $row['currency']));
		if ($row['kind'] === 'auction' && $row['bidder'])
		{
			skc_alert(array($row['bidder']), 'won', $row['id'], $row['title'], $amount, true);
			skc_alert(array($row['owner']), 'auction_sold', $row['id'], $row['title'], $amount, true);
		}
		elseif ($row['kind'] === 'auction')
			skc_alert(array($row['owner']), 'auction_ended', $row['id'], $row['title'], array(), true);
		else
			skc_alert(array($row['owner']), 'expired', $row['id'], $row['title'], array(), true);
	}

	// 2. Reservations that were not paid in time go back on sale.
	$stale = skc_rows('
		SELECT l.id, l.owner, l.reserved_for, l.title
		FROM {db_prefix}skc_listings AS l
		WHERE l.status = {string:reserved} AND l.reserved_until > {int:zero} AND l.reserved_until <= {int:now}
			AND NOT EXISTS (SELECT 1 FROM {db_prefix}skc_orders AS o WHERE o.listing = l.id AND o.type = {string:item} AND o.status = {string:paid})
		LIMIT {int:limit}', array('reserved' => 'reserved', 'zero' => 0, 'now' => $now, 'item' => 'item', 'paid' => 'paid', 'limit' => (int) $limit));

	foreach ($stale as $row)
	{
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}skc_listings
			SET status = {string:open}, reserved_for = 0, deal_price = 0, reserved_until = 0, terms = terms + 1, revision = revision + 1
			WHERE id = {int:id} AND status = {string:reserved} AND reserved_until > 0 AND reserved_until <= {int:now}',
			array('id' => $row['id'], 'open' => 'open', 'reserved' => 'reserved', 'now' => $now));

		if ($smcFunc['db_affected_rows']())
		{
			// The checkout pages ran out with the reservation; stop them being offered again.
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}skc_orders SET status = {string:expired}
				WHERE listing = {int:id} AND type = {string:item} AND status = {string:pending}',
				array('expired' => 'expired', 'id' => $row['id'], 'item' => 'item', 'pending' => 'pending'));

			skc_alert(array($row['owner'], $row['reserved_for']), 'released', $row['id'], $row['title'], array(), true);
		}
	}

	// 3. Abandoned checkouts.
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}skc_orders SET status = {string:expired}
		WHERE status = {string:pending} AND created < {int:cutoff}',
		array('expired' => 'expired', 'pending' => 'pending', 'cutoff' => $now - 90000));
}
