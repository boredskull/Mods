<?php

/**
 * Newsletter Studio for SMF 2.1 - everything subscribers see
 *
 * Endpoints in nl.php (no theme, works on members-only forums):
 *   o, c          open pixel and click redirect
 *   u, u1         unsubscribe page, RFC 8058 one-click unsubscribe
 *   confirm       double opt-in confirmation
 *   prefs         preference centre (lists, name, download/delete my data)
 *   web, archive  personal web version, public archive copy
 *   form          hosted sign-up form, embeddable in an iframe
 *   subscribe     sign-up form handler (HTML or JSON)
 *   bounce        bounce/complaint webhook
 *
 * In the forum theme: ?action=newsletters (archive) and the profile area.
 *
 * @package NewsletterStudio
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

class NewsletterPublic
{
	const CSP = "default-src 'none'; img-src * data:; style-src 'unsafe-inline' *; font-src * data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'";

	public static function endpoint()
	{
		global $txt;

		loadLanguage('Newsletter');

		$sa = isset($_GET['sa']) ? (string) $_GET['sa'] : '';
		$map = array(
			'o' => 'open', 'c' => 'click', 'u' => 'unsubscribePage', 'u1' => 'oneClick', 'resub' => 'resubscribe', 'why' => 'unsubscribeWhy',
			'confirm' => 'confirmPage', 'prefs' => 'prefsPage', 'web' => 'webVersion', 'archive' => 'archiveCopy',
			'form' => 'formPage', 'subscribe' => 'subscribeHandler', 'bounce' => 'bounceHook',
		);

		if (!isset($map[$sa]))
			self::page($txt['nl_page_notfound_title'], '<p>' . $txt['nl_page_notfound'] . '</p>', 404);

		// Tracking and bounces must work even if the mod is switched off mid-send.
		if (!Newsletter::enabled() && !in_array($sa, array('o', 'c', 'u', 'u1', 'why', 'prefs', 'bounce')))
			self::page($txt['nl_page_notfound_title'], '<p>' . $txt['nl_page_disabled'] . '</p>', 404);

		call_user_func(array(__CLASS__, $map[$sa]));
	}

	/* ------------------------------------------------------------------
	 * Page shell
	 * ---------------------------------------------------------------- */

	public static function page($title, $body, $code = 200, $wide = false, $frameable = false)
	{
		global $mbname, $scripturl, $txt;

		if (!headers_sent())
		{
			http_response_code($code);
			header('Content-Type: text/html; charset=UTF-8');
			header('X-Robots-Tag: noindex, nofollow');
			header('Cache-Control: no-store');
			header('Referrer-Policy: no-referrer');
			header("Content-Security-Policy: default-src 'none'; img-src * data:; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'" . ($frameable ? '' : "; frame-ancestors 'self'"));
			if ($frameable)
				header_remove('X-Frame-Options');
			else
				header('X-Frame-Options: SAMEORIGIN');
		}

		$accent = Newsletter::accent();
		$forum = Newsletter::esc(un_htmlspecialchars($mbname));
		echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>', Newsletter::esc($title), ' - ', $forum, '</title>
<style>
*{box-sizing:border-box} body{margin:0;background:#f2f4f7;font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#22282e}
.w{max-width:', $wide ? 720 : 520, 'px;margin:40px auto;padding:0 14px} .card{background:#fff;border-radius:10px;box-shadow:0 1px 3px rgba(0,0,0,.08);overflow:hidden}
.bar{height:5px;background:', $accent, '} .in{padding:26px 28px} h1{font-size:21px;margin:0 0 10px} .muted{color:#76808a;font-size:13px}
.forum{font-weight:600;color:', $accent, ';text-decoration:none;font-size:14px} label{display:block;margin:10px 0 4px;font-weight:600;font-size:14px}
input[type=text],input[type=email]{width:100%;padding:10px 12px;border:1px solid #cfd6de;border-radius:6px;font:inherit}
.chk{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border:1px solid #e3e8ee;border-radius:8px;margin:8px 0;font-weight:400}
.chk input{margin-top:4px} .chk small{display:block;color:#76808a}
button,.btn{display:inline-block;background:', $accent, ';color:#fff;border:0;border-radius:6px;padding:11px 20px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
.btn2{background:#e9edf2;color:#2a3138} .danger{background:#b3261e} .row{display:flex;gap:10px;flex-wrap:wrap;margin-top:16px}
.note{background:#f0f7ee;border:1px solid #cfe5c7;color:#2d5a22;padding:10px 12px;border-radius:6px;margin-bottom:14px}
.err{background:#fdf0ef;border:1px solid #f1c7c3;color:#8a1f17;padding:10px 12px;border-radius:6px;margin-bottom:14px}
.hp{position:absolute;left:-5000px;width:1px;height:1px;overflow:hidden} hr{border:0;border-top:1px solid #e9edf2;margin:22px 0}
</style></head><body><div class="w"><div class="card"><div class="bar"></div><div class="in">
<a class="forum" href="', Newsletter::esc($scripturl), '">', $forum, '</a>
<h1>', Newsletter::esc($title), '</h1>', $body, '
</div></div><p class="muted" style="text-align:center;margin-top:14px;">', sprintf($txt['nl_page_footer'], $forum), '</p></div></body></html>';

		exit;
	}

	protected static function sub()
	{
		$s = isset($_REQUEST['s']) ? (int) $_REQUEST['s'] : 0;
		$t = isset($_REQUEST['t']) ? (string) $_REQUEST['t'] : '';
		if (!Newsletter::checkToken($s, $t))
			return null;
		return Newsletter::subscriber($s);
	}

	protected static function badLink()
	{
		global $txt;
		self::page($txt['nl_page_badlink_title'], '<p>' . $txt['nl_page_badlink'] . '</p>', 403);
	}

	protected static function hidden(array $sub, array $extra = array())
	{
		$out = '<input type="hidden" name="s" value="' . $sub['id_subscriber'] . '"><input type="hidden" name="t" value="' . Newsletter::token($sub['id_subscriber']) . '">';
		foreach ($extra as $k => $v)
			$out .= '<input type="hidden" name="' . Newsletter::esc($k) . '" value="' . Newsletter::esc($v) . '">';
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Tracking
	 * ---------------------------------------------------------------- */

	public static function open()
	{
		$c = isset($_GET['c']) ? (int) $_GET['c'] : 0;
		$s = isset($_GET['s']) ? (int) $_GET['s'] : 0;
		$t = isset($_GET['t']) ? (string) $_GET['t'] : '';

		if ($c > 0 && Newsletter::checkToken($s, $t))
			self::recordOpen($c, $s);

		if (!headers_sent())
		{
			header('Content-Type: image/gif');
			header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
			header('Pragma: no-cache');
			header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
		}
		echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
		exit;
	}

	public static function recordOpen($c, $s)
	{
		global $smcFunc;

		$now = time();
		$ignore = max(0, (int) Newsletter::setting('nl_ignore_open_secs', 0));

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}nl_queue
			SET opened = {int:now}
			WHERE id_campaign = {int:c}
				AND id_subscriber = {int:s}
				AND status = {int:sent}
				AND opened = {int:zero}
				AND sent_time <= {int:cutoff}',
			array('now' => $now, 'c' => $c, 's' => $s, 'sent' => Newsletter::Q_SENT, 'zero' => 0, 'cutoff' => $now - $ignore)
		);
		$first = $smcFunc['db_affected_rows']() > 0;

		if ($first)
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET num_opens = num_opens + 1 WHERE id_campaign = {int:c}', array('c' => $c));

		// Keep the activity log readable: one open per person per ten minutes.
		$request = $smcFunc['db_query']('', '
			SELECT 1 FROM {db_prefix}nl_events
			WHERE id_campaign = {int:c} AND id_subscriber = {int:s} AND type = {int:open} AND time > {int:recent}
			LIMIT 1',
			array('c' => $c, 's' => $s, 'open' => Newsletter::EV_OPEN, 'recent' => $now - 600)
		);
		$recent = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);

		if (!$recent && ($first || self::wasSent($c, $s)))
		{
			Newsletter::logEvent($c, $s, Newsletter::EV_OPEN);
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET last_open = {int:now}, since_engaged = {int:zero} WHERE id_subscriber = {int:s}', array('now' => $now, 'zero' => 0, 's' => $s));
		}

		return $first;
	}

	protected static function wasSent($c, $s)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT 1 FROM {db_prefix}nl_queue WHERE id_campaign = {int:c} AND id_subscriber = {int:s} AND status = {int:sent}', array('c' => $c, 's' => $s, 'sent' => Newsletter::Q_SENT));
		$yes = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);
		return $yes;
	}

	public static function click()
	{
		global $smcFunc, $scripturl;

		$l = isset($_GET['l']) ? (int) $_GET['l'] : 0;
		$s = isset($_GET['s']) ? (int) $_GET['s'] : 0;
		$t = isset($_GET['t']) ? (string) $_GET['t'] : '';

		$request = $smcFunc['db_query']('', 'SELECT id_campaign, url FROM {db_prefix}nl_links WHERE id_link = {int:l}', array('l' => $l));
		$link = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		// Only addresses stored with the campaign can be reached, so this is never an open redirect.
		if (!$link || !preg_match('~^https?://~i', $link['url']))
		{
			header('Location: ' . $scripturl, true, 302);
			exit;
		}

		if (Newsletter::checkToken($s, $t))
			self::recordClick((int) $link['id_campaign'], $s, $l);

		header('Location: ' . str_replace(array("\r", "\n"), '', $link['url']), true, 302);
		header('Referrer-Policy: no-referrer');
		exit;
	}

	public static function recordClick($c, $s, $l)
	{
		global $smcFunc;

		if (!self::wasSent($c, $s))
			return false;

		$now = time();
		$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_links SET clicks = clicks + 1 WHERE id_link = {int:l}', array('l' => $l));

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}nl_queue SET clicked = {int:now}
			WHERE id_campaign = {int:c} AND id_subscriber = {int:s} AND clicked = {int:zero}',
			array('now' => $now, 'c' => $c, 's' => $s, 'zero' => 0)
		);
		$first = $smcFunc['db_affected_rows']() > 0;
		if ($first)
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET num_clicks = num_clicks + 1 WHERE id_campaign = {int:c}', array('c' => $c));

		// A click proves an open, even when images were blocked.
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}nl_queue SET opened = {int:now}
			WHERE id_campaign = {int:c} AND id_subscriber = {int:s} AND opened = {int:zero}',
			array('now' => $now, 'c' => $c, 's' => $s, 'zero' => 0)
		);
		if ($smcFunc['db_affected_rows']() > 0)
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET num_opens = num_opens + 1 WHERE id_campaign = {int:c}', array('c' => $c));

		Newsletter::logEvent($c, $s, Newsletter::EV_CLICK, $l);
		$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET last_click = {int:now}, since_engaged = {int:zero} WHERE id_subscriber = {int:s}', array('now' => $now, 'zero' => 0, 's' => $s));

		return $first;
	}

	/* ------------------------------------------------------------------
	 * Unsubscribe and confirm
	 * ---------------------------------------------------------------- */

	public static function unsubscribePage()
	{
		global $txt;

		$sub = self::sub();
		if (!$sub)
			self::badLink();
		$c = isset($_REQUEST['c']) ? (int) $_REQUEST['c'] : 0;

		if ($_SERVER['REQUEST_METHOD'] === 'POST')
		{
			Newsletter::unsubscribe($sub['id_subscriber'], $c);
			self::page($txt['nl_unsub_done_title'], '<div class="note">' . sprintf($txt['nl_unsub_done'], Newsletter::esc($sub['email'])) . '</div>' . self::whyForm($sub, $c) . '
<p class="muted">' . $txt['nl_unsub_changed_mind'] . '</p>
<form method="post" action="' . Newsletter::esc(Newsletter::endpoint('sa=resub')) . '">' . self::hidden($sub) . '<button type="submit" class="btn2">' . $txt['nl_resubscribe'] . '</button></form>');
		}

		if ($sub['status'] === Newsletter::SUB_UNSUBSCRIBED)
			self::page($txt['nl_unsub_title'], '<p>' . sprintf($txt['nl_unsub_already'], Newsletter::esc($sub['email'])) . '</p>
<form method="post" action="' . Newsletter::esc(Newsletter::endpoint('sa=resub')) . '">' . self::hidden($sub) . '<button type="submit">' . $txt['nl_resubscribe'] . '</button></form>');

		// A page with a button, because mail scanners open links on their own.
		self::page($txt['nl_unsub_title'], '<p>' . sprintf($txt['nl_unsub_confirm'], Newsletter::esc($sub['email'])) . '</p>
<form method="post" action="' . Newsletter::esc(Newsletter::endpoint('sa=u')) . '">' . self::hidden($sub, array('c' => $c)) . '
<div class="row"><button type="submit" class="danger">' . $txt['nl_unsub_button'] . '</button>
<a class="btn btn2" href="' . Newsletter::esc(Newsletter::subscriberLink('prefs', $sub['id_subscriber'])) . '">' . $txt['nl_unsub_manage_instead'] . '</a></div></form>');
	}

	/**
	 * Optional "why are you leaving?" question shown after unsubscribing.
	 */
	protected static function whyForm(array $sub, $c)
	{
		global $txt;

		if ($c <= 0 || !Newsletter::setting('nl_unsub_survey', 1))
			return '';

		$out = '<form method="post" action="' . Newsletter::esc(Newsletter::endpoint('sa=why')) . '">' . self::hidden($sub, array('c' => $c)) . '
<label>' . $txt['nl_why_title'] . '</label>';
		foreach (Newsletter::$unsubReasons as $r)
			$out .= '<label class="chk"><input type="radio" name="reason" value="' . $r . '"><span>' . $txt['nl_why_' . $r] . '</span></label>';
		return $out . '<div class="row"><button type="submit" class="btn2">' . $txt['nl_why_send'] . '</button></div></form><hr>';
	}

	public static function unsubscribeWhy()
	{
		global $txt;

		$sub = self::sub();
		if (!$sub || $_SERVER['REQUEST_METHOD'] !== 'POST')
			self::badLink();

		Newsletter::unsubscribeReason(isset($_POST['c']) ? (int) $_POST['c'] : 0, $sub['id_subscriber'], isset($_POST['reason']) ? (string) $_POST['reason'] : '');
		self::page($txt['nl_unsub_done_title'], '<div class="note">' . $txt['nl_why_thanks'] . '</div>
<form method="post" action="' . Newsletter::esc(Newsletter::endpoint('sa=resub')) . '">' . self::hidden($sub) . '<p class="muted">' . $txt['nl_unsub_changed_mind'] . '</p><button type="submit" class="btn2">' . $txt['nl_resubscribe'] . '</button></form>');
	}

	/**
	 * RFC 8058: mailbox providers POST "List-Unsubscribe=One-Click" here.
	 */
	public static function oneClick()
	{
		if ($_SERVER['REQUEST_METHOD'] !== 'POST')
			self::unsubscribePage();

		$sub = self::sub();
		if ($sub)
			Newsletter::unsubscribe($sub['id_subscriber'], isset($_REQUEST['c']) ? (int) $_REQUEST['c'] : 0);

		http_response_code($sub ? 200 : 403);
		header('Content-Type: text/plain; charset=UTF-8');
		echo $sub ? 'Unsubscribed' : 'Invalid link';
		exit;
	}

	public static function resubscribe()
	{
		global $smcFunc, $txt;

		$sub = self::sub();
		if (!$sub || $_SERVER['REQUEST_METHOD'] !== 'POST')
			self::badLink();

		if ($sub['status'] === Newsletter::SUB_UNSUBSCRIBED && Newsletter::isSuppressed($sub['email']) === false)
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET status = {int:a} WHERE id_subscriber = {int:id}', array('a' => Newsletter::SUB_ACTIVE, 'id' => $sub['id_subscriber']));

		self::page($txt['nl_resub_title'], '<div class="note">' . $txt['nl_resub_done'] . '</div><p><a href="' . Newsletter::esc(Newsletter::subscriberLink('prefs', $sub['id_subscriber'])) . '">' . $txt['nl_footer_prefs'] . '</a></p>');
	}

	public static function confirmPage()
	{
		global $txt;

		$sub = self::sub();
		if (!$sub)
			self::badLink();

		if (isset($_GET['lists']))
		{
			$ids = (string) $_GET['lists'];
			$expires = isset($_GET['expires']) ? (int) $_GET['expires'] : 0;
			$signature = isset($_GET['sig']) ? (string) $_GET['sig'] : '';
			if ($sub['status'] !== Newsletter::SUB_ACTIVE || $expires < time() || !preg_match('~^\d+(?:,\d+)*$~D', $ids)
				|| !hash_equals(Newsletter::listConfirmationSignature($sub, $ids, $expires), $signature))
				self::badLink();
			$lists = array_intersect_key(Newsletter::lists(), array_flip(explode(',', $ids)));
			if (!$lists)
				self::badLink();
			if ($_SERVER['REQUEST_METHOD'] !== 'POST')
			{
				$names = implode(', ', array_map(array('Newsletter', 'esc'), array_column($lists, 'name')));
				self::page($txt['nl_confirm_title'], '<form method="post"><p>' . sprintf($txt['nl_confirm_lists_body'], $names) . '</p><button>' . $txt['nl_confirm_mail_button'] . '</button></form>');
			}
			$result = Newsletter::subscribe($sub['email'], $sub['name'], array_keys($lists), array('confirmed' => true, 'source' => $sub['source'] !== '' ? $sub['source'] : 'form', 'consent' => sprintf($txt['nl_consent_lists_confirmed'], implode(', ', array_column($lists, 'name')))));
			if (!in_array($result['status'], array('already', 'subscribed'), true))
				self::badLink();
		}
		else
		{
			// Mail scanners open links on their own: confirming takes a button press.
			if ($sub['status'] === Newsletter::SUB_PENDING && $_SERVER['REQUEST_METHOD'] !== 'POST')
				self::page($txt['nl_confirm_title'], '<form method="post"><p>' . sprintf($txt['nl_confirm_press'], Newsletter::esc($sub['email'])) . '</p><button type="submit">' . $txt['nl_confirm_mail_button'] . '</button></form>');
			if (!Newsletter::confirm($sub['id_subscriber']))
				self::page($txt['nl_confirm_title'], '<div class="err">' . $txt['nl_confirm_failed'] . '</div>', 410);
		}

		self::page($txt['nl_confirm_title'], '<div class="note">' . sprintf($txt['nl_confirm_done'], Newsletter::esc($sub['email'])) . '</div>
<p><a href="' . Newsletter::esc(Newsletter::subscriberLink('prefs', $sub['id_subscriber'])) . '">' . $txt['nl_footer_prefs'] . '</a></p>');
	}

	/* ------------------------------------------------------------------
	 * Preference centre
	 * ---------------------------------------------------------------- */

	public static function prefsPage()
	{
		global $smcFunc, $txt;

		$sub = self::sub();
		if (!$sub)
			self::badLink();

		$mine = Newsletter::subscriberLists($sub['id_subscriber']);
		$shown = array();
		foreach (Newsletter::lists() as $l)
			if ($l['is_public'] || in_array($l['id'], $mine))
				$shown[$l['id']] = $l;

		$notice = '';
		if ($_SERVER['REQUEST_METHOD'] === 'POST')
		{
			$do = isset($_POST['do']) ? $_POST['do'] : 'save';

			if ($do === 'export')
				self::exportData($sub);

			if ($do === 'erase')
			{
				if (empty($_POST['sure']))
					$notice = '<div class="err">' . $txt['nl_prefs_erase_tick'] . '</div>';
				else
				{
					Newsletter::erase($sub['id_subscriber']);
					self::page($txt['nl_prefs_erased_title'], '<div class="note">' . $txt['nl_prefs_erased'] . '</div>');
				}
			}
			elseif ($do === 'all')
			{
				Newsletter::unsubscribe($sub['id_subscriber']);
				$notice = '<div class="note">' . $txt['nl_prefs_unsub_all_done'] . '</div>';
			}
			else
			{
				$want = isset($_POST['lists']) && is_array($_POST['lists']) ? array_map('intval', $_POST['lists']) : array();
				$want = array_values(array_intersect($want, array_keys($shown)));
				$drop = array_diff(array_intersect($mine, array_keys($shown)), $want);
				if (!empty($drop))
					Newsletter::unsubscribe($sub['id_subscriber'], 0, $drop);

				$name = isset($_POST['name']) ? trim((string) $_POST['name']) : $sub['name'];
				$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET name = {string:n} WHERE id_subscriber = {int:id}', array('n' => $smcFunc['substr'](preg_replace('~[\x00-\x1F\x7F]~u', '', $name), 0, 80), 'id' => $sub['id_subscriber']));

				$add = array_diff($want, $mine);
				if (!empty($add) || $sub['status'] === Newsletter::SUB_UNSUBSCRIBED)
					Newsletter::subscribe($sub['email'], $name, $add, array('source' => 'prefs', 'confirmed' => true, 'consent' => $txt['nl_prefs_consent_log']));

				$notice = '<div class="note">' . $txt['nl_prefs_saved'] . '</div>';
			}

			$sub = Newsletter::subscriber($sub['id_subscriber']);
			$mine = Newsletter::subscriberLists($sub['id_subscriber']);
		}

		$body = $notice . '<p class="muted">' . sprintf($txt['nl_prefs_for'], Newsletter::esc($sub['email'])) . '</p>';
		if ($sub['status'] !== Newsletter::SUB_ACTIVE)
			$body .= '<div class="err">' . $txt['nl_prefs_status_' . $sub['status']] . '</div>';

		$body .= '<form method="post" action="' . Newsletter::esc(Newsletter::endpoint('sa=prefs')) . '">' . self::hidden($sub) . '
<label for="nl_name">' . $txt['nl_field_name'] . '</label><input type="text" id="nl_name" name="name" maxlength="80" value="' . Newsletter::esc($sub['name']) . '">';

		if (!empty($shown))
		{
			$body .= '<label>' . $txt['nl_prefs_lists'] . '</label>';
			foreach ($shown as $l)
				$body .= '<label class="chk"><input type="checkbox" name="lists[]" value="' . $l['id'] . '"' . (in_array($l['id'], $mine) ? ' checked' : '') . '><span>' . Newsletter::esc($l['name']) . ($l['description'] !== '' ? '<small>' . Newsletter::esc($l['description']) . '</small>' : '') . '</span></label>';
		}
		if ((int) $sub['id_member'] > 0)
			$body .= '<p class="muted">' . $txt['nl_prefs_member_note'] . '</p>';

		$body .= '<div class="row"><button type="submit" name="do" value="save">' . $txt['nl_prefs_save'] . '</button>'
			. ($sub['status'] === Newsletter::SUB_ACTIVE ? '<button type="submit" name="do" value="all" class="btn2">' . $txt['nl_prefs_unsub_all'] . '</button>' : '') . '</div></form>
<hr><h2 style="font-size:16px;margin:0 0 6px;">' . $txt['nl_prefs_privacy'] . '</h2><p class="muted">' . $txt['nl_prefs_privacy_desc'] . '</p>
<form method="post" action="' . Newsletter::esc(Newsletter::endpoint('sa=prefs')) . '">' . self::hidden($sub) . '
<div class="row"><button type="submit" name="do" value="export" class="btn2">' . $txt['nl_prefs_export'] . '</button></div>
<label class="chk"><input type="checkbox" name="sure" value="1"><span>' . $txt['nl_prefs_erase_confirm'] . '</span></label>
<button type="submit" name="do" value="erase" class="danger">' . $txt['nl_prefs_erase'] . '</button></form>';

		self::page($txt['nl_prefs_title'], $body);
	}

	protected static function exportData(array $sub)
	{
		global $smcFunc;

		$data = array(
			'email' => $sub['email'], 'name' => $sub['name'], 'status' => $sub['status'],
			'subscribed' => gmdate('c', $sub['created']), 'confirmed' => $sub['confirmed'] ? gmdate('c', $sub['confirmed']) : null,
			'source' => $sub['source'], 'consent' => array('time' => $sub['consent_time'] ? gmdate('c', (int) $sub['consent_time']) : null, 'ip' => $sub['consent_ip'], 'text' => $sub['consent_text']),
			'lists' => array(), 'emails' => array(), 'activity' => array(),
		);
		$lists = Newsletter::lists();
		foreach (Newsletter::subscriberLists($sub['id_subscriber']) as $l)
			if (isset($lists[$l]))
				$data['lists'][] = $lists[$l]['name'];

		$request = $smcFunc['db_query']('', '
			SELECT c.subject, q.sent_time, q.opened, q.clicked
			FROM {db_prefix}nl_queue AS q
				INNER JOIN {db_prefix}nl_campaigns AS c ON (c.id_campaign = q.id_campaign)
			WHERE q.id_subscriber = {int:s} AND q.status = {int:sent}
			ORDER BY q.sent_time',
			array('s' => $sub['id_subscriber'], 'sent' => Newsletter::Q_SENT)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$data['emails'][] = array('subject' => $row['subject'], 'sent' => gmdate('c', (int) $row['sent_time']), 'opened' => $row['opened'] ? gmdate('c', (int) $row['opened']) : null, 'clicked' => $row['clicked'] ? gmdate('c', (int) $row['clicked']) : null);
		$smcFunc['db_free_result']($request);

		$names = array(1 => 'open', 2 => 'click', 3 => 'unsubscribe', 4 => 'bounce', 5 => 'complaint');
		$request = $smcFunc['db_query']('', 'SELECT type, time, ip FROM {db_prefix}nl_events WHERE id_subscriber = {int:s} ORDER BY time', array('s' => $sub['id_subscriber']));
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$data['activity'][] = array('type' => isset($names[$row['type']]) ? $names[$row['type']] : (int) $row['type'], 'time' => gmdate('c', (int) $row['time']), 'ip' => $row['ip']);
		$smcFunc['db_free_result']($request);

		header('Content-Type: application/json; charset=UTF-8');
		header('Content-Disposition: attachment; filename="newsletter-data.json"');
		header('Cache-Control: no-store');
		echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		exit;
	}

	/* ------------------------------------------------------------------
	 * Web versions
	 * ---------------------------------------------------------------- */

	protected static function outputEmailHtml($html, $newTab = false)
	{
		// Don't count viewing the web copy as an email open.
		$html = preg_replace('~<img[^>]+nl\.php\?sa=o[^>]*>~i', '', $html);
		// The archive copy is shown in a sandboxed frame: links open in a new tab.
		if ($newTab)
			$html = preg_match('~<head\b[^>]*>~i', $html) ? preg_replace('~<head\b[^>]*>~i', '$0<base target="_blank">', $html, 1) : '<base target="_blank">' . $html;
		header('Content-Type: text/html; charset=UTF-8');
		header('Content-Security-Policy: ' . self::CSP);
		header('X-Robots-Tag: noindex');
		header('Referrer-Policy: no-referrer');
		echo $html;
		exit;
	}

	public static function webVersion()
	{
		$sub = self::sub();
		$c = NewsletterSender::campaign(isset($_GET['c']) ? (int) $_GET['c'] : 0);
		if (!$sub || !$c || $c['final_html'] === '')
			self::badLink();

		global $smcFunc;
		$request = $smcFunc['db_query']('', 'SELECT variant FROM {db_prefix}nl_queue WHERE id_campaign = {int:c} AND id_subscriber = {int:s} AND status = {int:sent}', array('c' => $c['id_campaign'], 's' => $sub['id_subscriber'], 'sent' => Newsletter::Q_SENT));
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		if (!$row)
			self::badLink();
		$c['subject_used'] = NewsletterSender::subjectFor($c, (int) $row[0]);

		self::outputEmailHtml(NewsletterSender::personalise($c['final_html'], $sub, $c));
	}

	public static function canViewArchive()
	{
		global $user_info;

		if (!Newsletter::setting('nl_archive_enabled', 1))
			return allowedTo('admin_forum');
		return !$user_info['is_guest'] || (Newsletter::setting('allow_guestAccess', 0) && Newsletter::setting('nl_archive_guests', 1));
	}

	/**
	 * The public copy: personal fields blanked, no tracking.
	 */
	public static function archiveHtml(array $c)
	{
		$blank = array('id_subscriber' => 0, 'email' => '', 'name' => '');
		$html = NewsletterSender::personalise($c['final_html'], $blank, $c);
		$html = preg_replace_callback('~href="[^"]*nl\.php\?sa=c&amp;l=(\d+)[^"]*"~', function ($m) {
			global $smcFunc;
			$request = $smcFunc['db_query']('', 'SELECT url FROM {db_prefix}nl_links WHERE id_link = {int:l}', array('l' => (int) $m[1]));
			$row = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			return 'href="' . ($row ? Newsletter::esc($row[0]) : '#') . '"';
		}, $html);
		return $html;
	}

	public static function archiveCopy()
	{
		$c = NewsletterSender::campaign(isset($_GET['c']) ? (int) $_GET['c'] : 0);
		$staff = Newsletter::canSend();
		if (!$c || $c['final_html'] === '' || (!$staff && (!$c['is_public'] || $c['status'] !== Newsletter::C_SENT || !self::canViewArchive())))
			self::badLink();

		$c['subject_used'] = $c['ab_winner'] === 2 ? $c['subject_b'] : $c['subject'];
		self::outputEmailHtml(self::archiveHtml($c), true);
	}

	/* ------------------------------------------------------------------
	 * Sign-up forms
	 * ---------------------------------------------------------------- */

	public static function loadForm($id)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}nl_forms WHERE id_form = {int:id}', array('id' => (int) $id));
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);
		if (!$row)
			return null;

		foreach (array('id_form', 'ask_name', 'let_choose', 'double_optin', 'signups', 'created', 'enabled') as $k)
			$row[$k] = (int) $row[$k];
		$row['lists'] = array_values(array_intersect(array_filter(array_map('intval', explode(',', $row['lists']))), array_keys(Newsletter::lists())));
		return $row;
	}

	public static function timeToken()
	{
		$ts = time();
		return $ts . '.' . substr(hash_hmac('sha256', 'ts:' . $ts, Newsletter::secret()), 0, 16);
	}

	protected static function timeTokenAge($token)
	{
		if (!is_string($token) || !preg_match('~^(\d+)\.([0-9a-f]{16})$~', $token, $m))
			return null;
		if (!hash_equals(substr(hash_hmac('sha256', 'ts:' . $m[1], Newsletter::secret()), 0, 16), $m[2]))
			return null;
		return time() - (int) $m[1];
	}

	/**
	 * Form markup shared by the hosted page, the board index box and the embed code.
	 */
	public static function formHtml(array $form, $compact = false, $withToken = true)
	{
		global $txt;

		$lists = Newsletter::lists();
		$id = 'nlf' . $form['id_form'];
		$out = '<form class="nl_form" method="post" action="' . Newsletter::esc(Newsletter::endpoint('sa=subscribe')) . '" target="' . ($compact ? '_blank' : '_self') . '">
<input type="hidden" name="form" value="' . $form['id_form'] . '">' . ($withToken ? '<input type="hidden" name="ts" value="' . self::timeToken() . '">' : '') . '
<div class="hp" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>';

		if ($form['ask_name'])
			$out .= '<label for="' . $id . 'n">' . $txt['nl_field_name'] . '</label><input type="text" id="' . $id . 'n" name="name" maxlength="80" autocomplete="name">';
		$out .= '<label for="' . $id . 'e">' . $txt['nl_field_email'] . '</label><input type="email" id="' . $id . 'e" name="email" required maxlength="255" autocomplete="email">';

		if ($form['let_choose'] && count($form['lists']) > 1)
			foreach ($form['lists'] as $l)
				if (isset($lists[$l]))
					$out .= '<label class="chk"><input type="checkbox" name="lists[]" value="' . $l . '" checked><span>' . Newsletter::esc($lists[$l]['name']) . ($lists[$l]['description'] !== '' ? '<small>' . Newsletter::esc($lists[$l]['description']) . '</small>' : '') . '</span></label>';

		if (trim($form['consent_text']) !== '')
			$out .= '<label class="chk"><input type="checkbox" name="consent" value="1" required><span>' . Newsletter::esc($form['consent_text']) . '</span></label>';

		$out .= '<div class="row"><button type="submit">' . Newsletter::esc($form['button'] !== '' ? $form['button'] : $txt['nl_form_button_default']) . '</button></div></form>';
		return $out;
	}

	public static function formPage()
	{
		global $txt;

		$form = self::loadForm(isset($_GET['id']) ? (int) $_GET['id'] : 0);
		if (!$form || !$form['enabled'])
			self::page($txt['nl_page_notfound_title'], '<p>' . $txt['nl_form_missing'] . '</p>', 404);

		$body = ($form['intro'] !== '' ? '<p>' . nl2br(Newsletter::esc($form['intro'])) . '</p>' : '') . self::formHtml($form);
		// The hosted page may be framed by other sites when embedding is allowed.
		self::page($form['title'] !== '' ? $form['title'] : $txt['nl_form_title_default'], $body, 200, false, (bool) Newsletter::setting('nl_allow_embed', 1));
	}

	protected static function rateLimited()
	{
		global $smcFunc;

		$limit = (int) Newsletter::setting('nl_signup_rate', 5);
		if ($limit <= 0)
			return false;

		$raw = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
		$key = 'nl_rl_' . md5($raw . Newsletter::secret());
		$hits = function_exists('cache_get_data') ? cache_get_data($key, 3600) : null;
		$hits = is_array($hits) ? array_filter($hits, function ($t) { return $t > time() - 3600; }) : array();
		if (count($hits) >= $limit)
			return true;
		$hits[] = time();
		if (function_exists('cache_put_data'))
			cache_put_data($key, $hits, 3600);

		// Without a cache, fall back to the stored (possibly anonymised) consent IP.
		$ip = Newsletter::ip();
		if ($ip !== '')
		{
			$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}nl_subscribers WHERE consent_ip = {string:ip} AND consent_time > {int:t}', array('ip' => $ip, 't' => time() - 3600));
			list ($n) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			if ($n >= $limit * (Newsletter::setting('nl_store_ip', 1) == 1 ? 4 : 1))
				return true;
		}

		return false;
	}

	public static function subscribeHandler()
	{
		global $smcFunc, $txt, $user_info;

		$json = isset($_REQUEST['ajax']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false && strpos($_SERVER['HTTP_ACCEPT'], 'text/html') === false);
		$reply = function ($ok, $message, $code = 200) use ($json, $txt) {
			if ($json)
			{
				http_response_code($code);
				header('Content-Type: application/json; charset=UTF-8');
				echo json_encode(array('ok' => $ok, 'message' => strip_tags($message)));
				exit;
			}
			NewsletterPublic::page($ok ? $txt['nl_form_thanks_title'] : $txt['nl_form_error_title'], '<div class="' . ($ok ? 'note' : 'err') . '">' . $message . '</div>' . (!$ok ? '<p><a href="javascript:history.back()">' . $txt['nl_form_back'] . '</a></p>' : ''), $code);
		};

		if ($_SERVER['REQUEST_METHOD'] !== 'POST')
			$reply(false, $txt['nl_form_err_method'], 405);

		$form = self::loadForm(isset($_POST['form']) ? (int) $_POST['form'] : 0);
		if (!$form || !$form['enabled'] || empty($form['lists']))
			$reply(false, $txt['nl_form_missing'], 404);

		// Bots: honeypot, too fast, or a forged time token.
		if (!empty($_POST['website']))
			$reply(true, Newsletter::esc($form['success'] !== '' ? $form['success'] : $txt['nl_form_pending']));
		if (isset($_POST['ts']))
		{
			$age = self::timeTokenAge($_POST['ts']);
			if ($age === null || $age < 2 || $age > 86400)
				$reply(false, $txt['nl_form_err_expired'], 400);
		}
		elseif (!Newsletter::setting('nl_allow_tokenless', 1))
			$reply(false, $txt['nl_form_err_expired'], 400);

		if (trim($form['consent_text']) !== '' && empty($_POST['consent']))
			$reply(false, $txt['nl_form_err_consent'], 400);

		$email = Newsletter::normEmail(isset($_POST['email']) ? $_POST['email'] : '');
		if ($email === false)
			$reply(false, $txt['nl_form_err_email'], 400);

		if (self::rateLimited())
			$reply(false, $txt['nl_form_err_rate'], 429);

		$lists = $form['lists'];
		if ($form['let_choose'] && count($form['lists']) > 1)
		{
			$picked = isset($_POST['lists']) && is_array($_POST['lists']) ? array_map('intval', $_POST['lists']) : array();
			$lists = array_values(array_intersect($form['lists'], $picked));
			if (empty($lists))
				$reply(false, $txt['nl_form_err_lists'], 400);
		}

		$double = $form['double_optin'] === -1 ? (bool) Newsletter::setting('nl_double_optin', 1) : (bool) $form['double_optin'];
		foreach ($lists as $l)
		{
			$all = Newsletter::lists();
			if (isset($all[$l]) && $all[$l]['double_optin'] === 1)
				$double = true;
		}

		// A logged-in member signing up with their own, already verified address.
		$confirmed = !$user_info['is_guest'] && strtolower($user_info['email']) === $email;

		$result = Newsletter::subscribe($email, isset($_POST['name']) ? $_POST['name'] : '', $lists, array(
			'source' => 'form',
			'id_form' => $form['id_form'],
			'double_optin' => $double,
			'confirmed' => $confirmed,
			'consent' => trim($form['consent_text']) !== '' ? $form['consent_text'] : sprintf($txt['nl_consent_form'], $form['name']),
			'id_member' => $confirmed ? $user_info['id'] : 0,
		));

		if (in_array($result['status'], array('subscribed', 'pending')))
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_forms SET signups = signups + 1 WHERE id_form = {int:id}', array('id' => $form['id_form']));

		// Same answer for "already subscribed" and "blocked", so the form can't be used to probe addresses.
		switch ($result['status'])
		{
			case 'invalid':
				$reply(false, $txt['nl_form_err_email'], 400);
			case 'pending':
				$reply(true, $txt['nl_form_pending']);
			default:
				if (!empty($form['redirect_url']) && preg_match('~^https?://~i', $form['redirect_url']) && !$json)
				{
					header('Location: ' . str_replace(array("\r", "\n"), '', $form['redirect_url']), true, 303);
					exit;
				}
				$reply(true, Newsletter::esc($form['success'] !== '' ? $form['success'] : ($double ? $txt['nl_form_pending'] : $txt['nl_form_done'])));
		}
	}

	/* ------------------------------------------------------------------
	 * Bounce webhook
	 * ---------------------------------------------------------------- */

	public static function bounceHook()
	{
		$key = (string) Newsletter::setting('nl_bounce_key', '');
		$given = isset($_GET['key']) ? (string) $_GET['key'] : '';

		header('Content-Type: application/json; charset=UTF-8');
		if (strlen($key) < 20 || !hash_equals($key, $given) || $_SERVER['REQUEST_METHOD'] !== 'POST')
		{
			http_response_code(403);
			echo '{"ok":false}';
			exit;
		}

		$raw = file_get_contents('php://input');
		if (strlen($raw) > 2097152)
		{
			http_response_code(413);
			echo '{"ok":false}';
			exit;
		}

		$events = self::parseBounces($raw, $_POST);
		$done = array('hard' => 0, 'soft' => 0, 'complaint' => 0);
		foreach (array_slice($events, 0, 1000) as $e)
		{
			$r = Newsletter::bounce($e[0], $e[1]);
			$done[$r]++;
		}

		updateSettings(array('nl_bounce_last' => time()));
		echo json_encode(array('ok' => true, 'processed' => $done));
		exit;
	}

	/**
	 * Understands Amazon SES (SNS), Mailgun, Postmark, SendGrid, Brevo and a
	 * simple generic format: {"email": "...", "type": "hard|soft|complaint"}.
	 *
	 * @return array list of array(email, type)
	 */
	public static function parseBounces($raw, array $post = array())
	{
		$data = json_decode((string) $raw, true);
		if (!is_array($data))
			$data = $post;
		if (!is_array($data) || empty($data))
			return array();

		$out = array();
		$add = function ($email, $type) use (&$out) {
			$email = Newsletter::normEmail($email);
			if ($email !== false && in_array($type, array('hard', 'soft', 'complaint')))
				$out[] = array($email, $type);
		};

		// Amazon SNS envelope.
		if (isset($data['Type']) && in_array($data['Type'], array('SubscriptionConfirmation', 'Notification')))
		{
			if ($data['Type'] === 'SubscriptionConfirmation' && !empty($data['SubscribeURL']))
			{
				global $sourcedir;
				if (!function_exists('fetch_web_data') && !empty($sourcedir) && file_exists($sourcedir . '/Subs-Package.php'))
					require_once($sourcedir . '/Subs-Package.php');
				$host = parse_url($data['SubscribeURL'], PHP_URL_HOST);
				if (parse_url($data['SubscribeURL'], PHP_URL_SCHEME) === 'https' && preg_match('~^sns\.[a-z0-9\-]+\.amazonaws\.com$~', (string) $host) && function_exists('fetch_web_data'))
					fetch_web_data($data['SubscribeURL']);
				return array();
			}
			$data = isset($data['Message']) ? json_decode($data['Message'], true) : null;
			if (!is_array($data))
				return array();
		}

		// SES notification.
		$sesType = isset($data['notificationType']) ? $data['notificationType'] : (isset($data['eventType']) ? $data['eventType'] : null);
		if ($sesType === 'Bounce' && isset($data['bounce']['bouncedRecipients']))
		{
			foreach ($data['bounce']['bouncedRecipients'] as $r)
				$add(isset($r['emailAddress']) ? $r['emailAddress'] : '', isset($data['bounce']['bounceType']) && $data['bounce']['bounceType'] === 'Permanent' ? 'hard' : 'soft');
			return $out;
		}
		if ($sesType === 'Complaint' && isset($data['complaint']['complainedRecipients']))
		{
			foreach ($data['complaint']['complainedRecipients'] as $r)
				$add(isset($r['emailAddress']) ? $r['emailAddress'] : '', 'complaint');
			return $out;
		}

		// Mailgun.
		if (isset($data['event-data']['event']))
		{
			$ed = $data['event-data'];
			$rcpt = isset($ed['recipient']) ? $ed['recipient'] : '';
			if ($ed['event'] === 'failed')
				$add($rcpt, isset($ed['severity']) && $ed['severity'] === 'permanent' ? 'hard' : 'soft');
			elseif ($ed['event'] === 'complained')
				$add($rcpt, 'complaint');
			return $out;
		}

		// Postmark.
		if (isset($data['RecordType']))
		{
			$email = isset($data['Email']) ? $data['Email'] : '';
			if ($data['RecordType'] === 'SpamComplaint')
				$add($email, 'complaint');
			elseif ($data['RecordType'] === 'Bounce')
				$add($email, isset($data['Type']) && in_array($data['Type'], array('HardBounce', 'BadEmailAddress', 'ManuallyDeactivated', 'Blocked')) ? 'hard' : 'soft');
			return $out;
		}

		// Lists: SendGrid, generic.
		$items = array_keys($data) === range(0, count($data) - 1) ? $data : array($data);
		foreach ($items as $item)
		{
			if (!is_array($item))
				continue;
			$email = isset($item['email']) ? $item['email'] : (isset($item['recipient']) ? $item['recipient'] : '');
			$event = isset($item['event']) ? strtolower((string) $item['event']) : (isset($item['type']) ? strtolower((string) $item['type']) : '');

			if (in_array($event, array('hard', 'hard_bounce', 'hardbounce', 'permanent', 'dropped', 'blocked', 'invalid_email')))
				$add($email, 'hard');
			elseif ($event === 'bounce')
				$add($email, isset($item['type']) && strtolower($item['type']) === 'blocked' ? 'soft' : 'hard');
			elseif (in_array($event, array('soft', 'soft_bounce', 'softbounce', 'deferred', 'temporary')))
				$add($email, 'soft');
			elseif (in_array($event, array('complaint', 'spam', 'spamreport', 'spam_report', 'abuse')))
				$add($email, 'complaint');
		}

		return $out;
	}

	/* ------------------------------------------------------------------
	 * Forum pages: archive and profile
	 * ---------------------------------------------------------------- */

	public static function forumPage()
	{
		global $context, $txt, $scripturl, $smcFunc;

		loadLanguage('Newsletter');
		loadTemplate('Newsletter');
		loadCSSFile('newsletter.css', array('minimize' => true), 'smf_newsletter');

		if (!Newsletter::enabled() || !self::canViewArchive())
			fatal_lang_error('nl_err_archive_off', false);

		$context['linktree'][] = array('url' => $scripturl . '?action=newsletters', 'name' => $txt['nl_archive_title']);

		if (isset($_GET['sa']) && $_GET['sa'] === 'rss')
			self::rss();

		if (isset($_GET['sa']) && $_GET['sa'] === 'view')
		{
			$c = NewsletterSender::campaign(isset($_GET['id']) ? (int) $_GET['id'] : 0);
			if (!$c || $c['kind'] !== Newsletter::KIND_CAMPAIGN || (!Newsletter::canSend() && (!$c['is_public'] || $c['status'] !== Newsletter::C_SENT)))
				fatal_lang_error('nl_err_not_found', false, array(), 404);

			$c['subject_shown'] = $c['ab_winner'] === 2 ? $c['subject_b'] : $c['subject'];
			$context['nl_issue'] = $c;
			$context['nl_issue_src'] = Newsletter::endpoint('sa=archive&c=' . $c['id_campaign']);
			$context['page_title'] = Newsletter::esc($c['subject_shown']);
			$context['linktree'][] = array('url' => $scripturl . '?action=newsletters;sa=view;id=' . $c['id_campaign'], 'name' => Newsletter::esc($c['subject_shown']));
			$context['sub_template'] = 'nl_archive_view';
			return;
		}

		$perPage = 15;
		$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}nl_campaigns WHERE kind = {int:k} AND status = {int:sent} AND is_public = {int:yes}', array('k' => Newsletter::KIND_CAMPAIGN, 'sent' => Newsletter::C_SENT, 'yes' => 1));
		list ($total) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
		$context['page_index'] = constructPageIndex($scripturl . '?action=newsletters', $start, (int) $total, $perPage);

		$request = $smcFunc['db_query']('', '
			SELECT id_campaign, subject, subject_b, ab_winner, preheader, finished, body_html
			FROM {db_prefix}nl_campaigns
			WHERE kind = {int:k} AND status = {int:sent} AND is_public = {int:yes}
			ORDER BY finished DESC
			LIMIT {int:start}, {int:per}',
			array('k' => Newsletter::KIND_CAMPAIGN, 'sent' => Newsletter::C_SENT, 'yes' => 1, 'start' => $start, 'per' => $perPage)
		);
		$context['nl_issues'] = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['nl_issues'][] = array(
				'id' => (int) $row['id_campaign'],
				'subject' => (int) $row['ab_winner'] === 2 ? $row['subject_b'] : $row['subject'],
				'excerpt' => $row['preheader'] !== '' ? Newsletter::esc($row['preheader']) : NewsletterSender::excerpt(preg_replace('~\{[a-z_:0-9]+\}~', '', strip_tags($row['body_html'])), 180),
				'date' => timeformat((int) $row['finished'], false),
				'href' => $scripturl . '?action=newsletters;sa=view;id=' . $row['id_campaign'],
			);
		$smcFunc['db_free_result']($request);

		$context['nl_archive_form'] = (int) Newsletter::setting('nl_archive_form', 0) > 0 ? self::loadForm((int) Newsletter::setting('nl_archive_form', 0)) : null;
		$context['page_title'] = $txt['nl_archive_title'];
		$context['html_headers'] .= '
	<link rel="alternate" type="application/rss+xml" title="' . $txt['nl_archive_title'] . '" href="' . $scripturl . '?action=newsletters;sa=rss">';
		$context['sub_template'] = 'nl_archive';
	}

	protected static function rss()
	{
		global $smcFunc, $scripturl, $mbname, $txt;

		$request = $smcFunc['db_query']('', '
			SELECT id_campaign, subject, subject_b, ab_winner, preheader, finished
			FROM {db_prefix}nl_campaigns
			WHERE kind = {int:k} AND status = {int:sent} AND is_public = {int:yes}
			ORDER BY finished DESC
			LIMIT 20',
			array('k' => Newsletter::KIND_CAMPAIGN, 'sent' => Newsletter::C_SENT, 'yes' => 1)
		);
		ob_end_clean();
		if (!empty($GLOBALS['modSettings']['enableCompressedOutput']))
			@ob_start('ob_gzhandler');
		else
			ob_start();
		header('Content-Type: application/rss+xml; charset=UTF-8');
		$x = function ($s) { return htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); };
		echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<rss version="2.0"><channel><title>', $x(un_htmlspecialchars($mbname) . ' - ' . $txt['nl_archive_title']), '</title><link>', $x($scripturl . '?action=newsletters'), '</link><description>', $x($txt['nl_archive_desc']), '</description>';
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$link = $scripturl . '?action=newsletters;sa=view;id=' . $row['id_campaign'];
			echo '<item><title>', $x((int) $row['ab_winner'] === 2 ? $row['subject_b'] : $row['subject']), '</title><link>', $x($link), '</link><guid>', $x($link), '</guid><pubDate>', gmdate('D, d M Y H:i:s', (int) $row['finished']), ' GMT</pubDate><description>', $x($row['preheader']), '</description></item>';
		}
		$smcFunc['db_free_result']($request);
		echo '</channel></rss>';
		obExit(false);
	}

	public static function profile($memID)
	{
		global $context, $txt, $smcFunc, $user_profile, $scripturl, $user_info;

		loadLanguage('Newsletter');
		loadTemplate('Newsletter');
		loadCSSFile('newsletter.css', array('minimize' => true), 'smf_newsletter');

		$memID = (int) $memID;
		$sid = NewsletterSender::ensureMemberSubscriber($memID);
		$sub = $sid ? Newsletter::subscriber($sid) : null;
		if (!$sub)
			fatal_lang_error('nl_err_no_email', false);

		$mine = Newsletter::subscriberLists($sub['id_subscriber']);
		$lists = Newsletter::lists();
		$shown = array();
		foreach ($lists as $l)
			if ($l['is_public'] || in_array($l['id'], $mine))
				$shown[$l['id']] = $l;

		if (isset($_POST['nl_save']))
		{
			checkSession();

			$want = isset($_POST['lists']) && is_array($_POST['lists']) ? array_values(array_intersect(array_map('intval', $_POST['lists']), array_keys($shown))) : array();
			$drop = array_diff(array_intersect($mine, array_keys($shown)), $want);
			if (!empty($drop))
				Newsletter::unsubscribe($sub['id_subscriber'], 0, $drop);

			$receive = !empty($_POST['receive']);
			if (!$receive && $sub['status'] === Newsletter::SUB_ACTIVE)
				Newsletter::unsubscribe($sub['id_subscriber']);
			elseif ($receive)
			{
				$r = Newsletter::subscribe($sub['email'], $sub['name'], array_diff($want, $mine), array('source' => 'profile', 'confirmed' => true, 'id_member' => $memID, 'override' => $memID === (int) $user_info['id'] ? false : allowedTo('admin_forum'), 'consent' => $txt['nl_consent_profile']));
				if (in_array($r['status'], array('suppressed', 'blocked')))
					$_SESSION['nl_profile_msg'] = 'nl_profile_blocked';
			}

			if (empty($_SESSION['nl_profile_msg']))
				$_SESSION['nl_profile_msg'] = 'nl_profile_saved';
			redirectexit('action=profile;area=newsletters;u=' . $memID);
		}

		$context['nl_profile'] = array(
			'sub' => $sub,
			'lists' => $shown,
			'mine' => $mine,
			'receive' => $sub['status'] === Newsletter::SUB_ACTIVE,
			'blocked' => in_array($sub['status'], array(Newsletter::SUB_BOUNCED, Newsletter::SUB_COMPLAINED)),
			'prefs_url' => Newsletter::subscriberLink('prefs', $sub['id_subscriber']),
			'msg' => isset($_SESSION['nl_profile_msg']) ? $txt[$_SESSION['nl_profile_msg']] : '',
		);
		unset($_SESSION['nl_profile_msg']);

		$context['page_title'] = $txt['nl_profile_area'];
		$context['sub_template'] = 'nl_profile';
		$context['nl_profile_url'] = $scripturl . '?action=profile;area=newsletters;u=' . $memID;
	}
}
