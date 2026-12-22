<?php
/**
 * AdPro 1.2.0 - events (alerts, emails, ecosystem) and the hourly scheduled task.
 *
 * @package AdPro
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

require_once __DIR__ . '/AdProCore.php';

/**
 * $event: order_created, order_paid, order_cancelled, order_refunded, campaign_live, campaign_review,
 * campaign_rejected, campaign_expiring, campaign_expired, share_review.
 */
function adp_on_event($event, $o, $c = array())
{
	global $modSettings, $txt;
	loadLanguage('AdPro');
	if (!$c && !empty($o['campaign_id']))
		$c = adp_campaign((int) $o['campaign_id']);
	$owner = (int) ($c['member'] ?? $o['member'] ?? 0);
	$orderLabel = isset($o['id']) ? $txt['adp_order'] . ' #' . (int) $o['id'] : '';
	$campLabel = (string) ($c['name'] ?? '');
	$staffAlerts = !empty($modSettings['adp_alert_staff']);
	$comp = ($o['pay_method'] ?? '') === 'comp';

	switch ($event)
	{
		case 'order_created':
			if (!$comp && (int) ($o['amount'] ?? 0) > 0)
			{
				if ($staffAlerts)
					adp_alert(adp_staff_ids($owner), 'staff_new_order', (int) $o['id'], $orderLabel);
				adp_mail($event, $o, $c, $owner);
			}
			break;
		case 'order_paid':
			if (!$comp)
			{
				adp_alert(array($owner), 'order_paid', (int) $o['id'], $orderLabel);
				adp_mail($event, $o, $c, $owner);
				if ($staffAlerts)
					adp_alert(adp_staff_ids($owner), 'staff_paid', (int) $o['id'], $orderLabel);
			}
			if (function_exists('BSAR_emit'))
				BSAR_emit('adp_order_paid', 'adp:paid:' . (int) $o['id'], array('member' => $owner, 'value' => (int) $o['amount']));
			break;
		case 'order_cancelled':
		case 'order_refunded':
			adp_alert(array($owner), $event, (int) $o['id'], $orderLabel);
			adp_mail($event, $o, $c, $owner);
			break;
		case 'campaign_live':
			adp_alert(array($owner), 'campaign_live', (int) $c['id'], $campLabel);
			adp_mail($event, $o, $c, $owner);
			if (function_exists('BSAR_emit'))
				BSAR_emit('adp_campaign_approved', 'adp:live:' . (int) $c['id'] . ':' . (int) $c['revision'], array('member' => $owner, 'value' => (int) $c['id']));
			break;
		case 'campaign_review':
		case 'share_review':
			if ($staffAlerts)
				adp_alert(adp_staff_ids(0), $event === 'share_review' ? 'staff_share' : 'staff_review', (int) $c['id'], $campLabel !== '' ? $campLabel : '#' . (int) $c['id']);
			break;
		case 'campaign_rejected':
		case 'campaign_expiring':
		case 'campaign_expired':
			adp_alert(array($owner), $event, (int) $c['id'], $campLabel);
			adp_mail($event, $o, $c, $owner);
			if ($event === 'campaign_expired' && function_exists('BSAR_emit'))
				BSAR_emit('adp_campaign_expired', 'adp:expired:' . (int) $c['id'] . ':' . (int) $c['ends'] . ':' . (int) $c['quota'], array('member' => $owner, 'value' => (int) $c['id']));
			break;
	}
	call_integration_hook('integrate_adpro_' . $event, array($o, $c));
	if (function_exists('BSAPI_event'))
		BSAPI_event('ads.' . $event, array('campaign' => $c ? array('id' => (int) $c['id'], 'name' => $c['name'], 'state' => $c['state'], 'impressions' => (int) $c['impressions'], 'clicks' => (int) $c['clicks']) : null,
			'order' => isset($o['id']) ? array('id' => (int) $o['id'], 'state' => $o['state'], 'amount' => (int) $o['amount'], 'currency' => $o['currency'], 'method' => $o['pay_method']) : null,
			'member' => array('id' => $owner)));
}

function adp_staff_ids($except)
{
	global $sourcedir;
	require_once $sourcedir . '/Subs-Members.php';
	return array_values(array_diff(array_map('intval', (array) membersAllowedTo('adpro_manage')), array((int) $except)));
}

function adp_alert($members, $action, $contentId, $label)
{
	global $smcFunc, $sourcedir;
	$members = array_values(array_unique(array_filter(array_map('intval', $members))));
	if (!$members)
		return;
	// Members choose under Profile > Notifications.
	require_once $sourcedir . '/Subs-Notify.php';
	$type = 'adp_' . (strpos($action, 'staff_') === 0 ? 'staff' : (strpos($action, 'order_') === 0 ? 'order' : 'campaign'));
	$prefs = getNotifyPrefs($members, $type, true);
	$rows = array();
	$told = array();
	foreach ($members as $m)
		if ((int) ($prefs[$m][$type] ?? 1) & 1)
		{
			$rows[] = array(time(), $m, 0, '', 'adpro', (int) $contentId, $action, 0, json_encode(array('label' => adp_emoji($label))));
			$told[] = $m;
		}
	if (!$rows)
		return;
	$smcFunc['db_insert']('insert', '{db_prefix}user_alerts', array('alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string',
		'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string'), $rows, array('id_alert'));
	updateMemberData($told, array('alerts' => '+'));
}

/** Text and link of each alert (integrate_fetch_alerts). */
function adp_show_alerts(&$alerts)
{
	global $scripturl;
	foreach ($alerts as $id => $a)
	{
		if (($a['content_type'] ?? '') !== 'adpro')
			continue;
		$cid = (int) $a['content_id'];
		$action = $a['content_action'];
		if ($action === 'waitlist_open')
			$url = '?action=adpro;sa=buy;package=' . $cid;
		elseif ($action === 'staff_share')
			$url = '?action=admin;area=adpro;sa=share';
		elseif ($action === 'staff_review')
			$url = '?action=admin;area=adpro;sa=campaigns;edit=' . $cid;
		else
			$url = '?action=adpro;sa=' . (strpos($action, 'campaign_') === 0 ? 'campaign' : 'order') . ';id=' . $cid;
		$label = adp_h($a['extra']['label'] ?? '#' . $cid);
		// SMF sends a click on the alert to content_link, so that has to be the bare address.
		$alerts[$id]['extra']['content_link'] = $scripturl . $url;
		$alerts[$id]['extra']['adp_link'] = !empty($a['show_links']) ? '<a href="' . $scripturl . $url . '">' . $label . '</a>' : '<strong>' . $label . '</strong>';
	}
}

/** Deleted members: their waiting-list places, preferences and shared code go. Campaigns and orders stay, for the accounts. */
function adp_forget_members($users)
{
	$users = array_values(array_filter(array_map('intval', $users)));
	if (!$users)
		return;
	foreach (array('waitlist', 'advertisers', 'share') as $table)
		adp_query('DELETE FROM {db_prefix}adp_' . $table . ' WHERE member IN ({array_int:users})', array('users' => $users));
	adp_flush_cache();
}

/** Sends one of the emails: $txt['adp_mail_<key>_subject'] and _body, with {placeholders}. */
function adp_mail_member($member, $key, $vars)
{
	global $txt, $mbname, $sourcedir;
	if (!isset($txt['adp_mail_' . $key . '_subject']) || !$member)
		return;
	$m = adp_row('SELECT real_name, email_address FROM {db_prefix}members WHERE id_member = {int:id}', array('id' => (int) $member));
	if (!$m || !filter_var($m['email_address'], FILTER_VALIDATE_EMAIL))
		return;
	require_once $sourcedir . '/Subs-Post.php';
	$vars = array_map('adp_emoji', $vars) + array('{forum}' => un_htmlspecialchars($mbname), '{name}' => html_entity_decode($m['real_name'], ENT_QUOTES, 'UTF-8'));
	sendmail($m['email_address'], strtr($txt['adp_mail_' . $key . '_subject'], $vars), strtr($txt['adp_mail_' . $key . '_body'], $vars), null, 'adp' . $key, false, 2);
}

function adp_mail($event, $o, $c, $member)
{
	global $modSettings, $scripturl;
	if (empty($modSettings['adp_email_advertiser']))
		return;
	adp_mail_member($member, $event, array(
		'{campaign}' => (string) ($c['name'] ?? ''),
		'{order}' => isset($o['id']) ? '#' . (int) $o['id'] : '',
		'{amount}' => isset($o['amount']) ? $o['currency'] . ' ' . adp_decimal((int) $o['amount']) : '',
		'{reason}' => (string) ($c['reject_reason'] ?? ''),
		'{order_url}' => isset($o['id']) ? $scripturl . '?action=adpro;sa=order;id=' . (int) $o['id'] : '',
		'{campaign_url}' => isset($c['id']) ? $scripturl . '?action=adpro;sa=campaign;id=' . (int) $c['id'] : '',
	));
}

/** Ends a running campaign and tells its owner, once. */
function adp_finish($c)
{
	adp_query('UPDATE {db_prefix}adp_campaigns SET state = {string:e} WHERE id = {int:id} AND state = {string:a}', array('e' => 'expired', 'id' => (int) $c['id'], 'a' => 'active'));
	if (adp_affected())
		adp_on_event('campaign_expired', array(), array_merge($c, array('state' => 'expired')));
}

/* ----- hourly task ----- */

function adp_task_hourly()
{
	global $modSettings;
	loadLanguage('AdProAds+AdPro');
	adp_add_up();
	$now = time();

	// 1. Unpaid orders past the limit: check the gateway, then cancel.
	$days = (int) ($modSettings['adp_expire_days'] ?? 3);
	if ($days > 0)
		foreach (adp_rows('SELECT * FROM {db_prefix}adp_orders WHERE state = {string:p} AND created < {int:cut} ORDER BY id LIMIT 25', array('p' => 'pending', 'cut' => $now - $days * 86400)) as $o)
			adp_gateway_sync($o, true);

	// 2. Finished campaigns: end date passed, or impressions / clicks used up.
	foreach (adp_rows('SELECT * FROM {db_prefix}adp_campaigns WHERE state = {string:a} AND ((ends > 0 AND ends <= {int:now})
		OR (billing = {string:imp} AND impressions >= quota) OR (billing = {string:clk} AND clicks >= quota)) ORDER BY id LIMIT 200',
		array('a' => 'active', 'now' => $now, 'imp' => 'impressions', 'clk' => 'clicks')) as $c)
		adp_finish($c);

	// 3. Ending soon: one reminder per campaign (reset by renewing), and never before half of it has run.
	$soon = $now + max(1, (int) ($modSettings['adp_remind_days'] ?? 3)) * 86400;
	foreach (adp_rows('SELECT * FROM {db_prefix}adp_campaigns WHERE state = {string:a} AND reminded = 0 AND member > 0 AND ((ends > 0 AND ends <= {int:soon} AND (ends - {int:now}) * 2 <= ends - starts)
		OR (billing = {string:imp} AND quota > 0 AND impressions * 10 >= quota * 9) OR (billing = {string:clk} AND quota > 0 AND clicks * 10 >= quota * 9)) ORDER BY id LIMIT 200',
		array('a' => 'active', 'soon' => $soon, 'now' => $now, 'imp' => 'impressions', 'clk' => 'clicks')) as $c)
	{
		adp_query('UPDATE {db_prefix}adp_campaigns SET reminded = 1 WHERE id = {int:id}', array('id' => (int) $c['id']));
		adp_on_event('campaign_expiring', array(), $c);
	}

	// 4. Waiting lists: tell the next members in line when a sold-out package has room again.
	if (!empty($modSettings['adp_waitlist']))
		adp_task_waitlist($now);

	// 5. Weekly advertiser reports, sent on Mondays (forum time), in batches.
	if (!empty($modSettings['adp_weekly_report']) && (int) date('N', $now) === 1)
		adp_task_weekly($now);

	// 6. Click de-duplication records are only needed for a day.
	adp_query('DELETE FROM {db_prefix}adp_seen WHERE stamp < {int:cut}', array('cut' => $now - 2 * 86400));
	adp_flush_cache();
	return true;
}

function adp_task_waitlist($now)
{
	global $scripturl;
	// Members who were told and didn't buy within a week make room for the next in line.
	adp_query('DELETE FROM {db_prefix}adp_waitlist WHERE notified > 0 AND notified < {int:cut}', array('cut' => $now - 7 * 86400));
	foreach (adp_rows('SELECT DISTINCT w.package_id FROM {db_prefix}adp_waitlist AS w INNER JOIN {db_prefix}adp_packages AS k ON (k.id = w.package_id AND k.active = 1)
		WHERE w.notified = 0 LIMIT 50') as $row)
	{
		$k = adp_package((int) $row['package_id']);
		if (!$k || !(int) $k['slots'])
			continue;
		// Members already told this week hold a place too.
		$free = (int) $k['slots'] - (adp_slots_used(array($k['id']))[(int) $k['id']] ?? 0);
		if ($free <= 0)
			continue;
		foreach (adp_rows('SELECT id, member FROM {db_prefix}adp_waitlist WHERE package_id = {int:id} AND notified = 0 ORDER BY stamp, id LIMIT {int:n}',
			array('id' => (int) $k['id'], 'n' => $free)) as $w)
		{
			adp_query('UPDATE {db_prefix}adp_waitlist SET notified = {int:now} WHERE id = {int:id} AND notified = 0', array('now' => $now, 'id' => (int) $w['id']));
			if (!adp_affected())
				continue;
			adp_alert(array((int) $w['member']), 'waitlist_open', (int) $k['id'], $k['name']);
			adp_mail_member((int) $w['member'], 'waitlist_open', array('{package}' => $k['name'], '{buy_url}' => $scripturl . '?action=adpro;sa=buy;package=' . (int) $k['id']));
		}
	}
}

/** One email per advertiser with each campaign's last 7 days. */
function adp_task_weekly($now)
{
	global $smcFunc, $scripturl, $txt;
	$weekStart = mktime(0, 0, 0, (int) date('n', $now), (int) date('j', $now) - ((int) date('N', $now) - 1), (int) date('Y', $now));
	$from = (int) date('Ymd', $now - 6 * 86400);
	$members = adp_rows('SELECT DISTINCT c.member FROM {db_prefix}adp_campaigns AS c
			LEFT JOIN {db_prefix}adp_advertisers AS a ON (a.member = c.member)
		WHERE c.member > 0 AND (a.id IS NULL OR (a.weekly = 1 AND a.last_report < {int:week}))
			AND (c.state IN ({array_string:live}) OR EXISTS (SELECT 1 FROM {db_prefix}adp_stats AS s WHERE s.campaign_id = c.id AND s.day >= {int:from}))
		LIMIT 50', array('week' => $weekStart, 'live' => array('active', 'paused'), 'from' => $from));
	foreach ($members as $row)
	{
		$m = (int) $row['member'];
		// Mark first, so a mail failure never sends the same report twice.
		adp_query('UPDATE {db_prefix}adp_advertisers SET last_report = {int:now} WHERE member = {int:m}', array('now' => $now, 'm' => $m));
		if (!adp_affected())
			$smcFunc['db_insert']('ignore', '{db_prefix}adp_advertisers', array('member' => 'int', 'weekly' => 'int', 'last_report' => 'int'), array($m, 1, $now), array('member'));
		$lines = array();
		$totalImp = 0;
		$totalClk = 0;
		foreach (adp_rows('SELECT c.id, c.name, c.state, COALESCE(SUM(s.impressions), 0) AS imp, COALESCE(SUM(s.clicks), 0) AS clk
			FROM {db_prefix}adp_campaigns AS c LEFT JOIN {db_prefix}adp_stats AS s ON (s.campaign_id = c.id AND s.day >= {int:from})
			WHERE c.member = {int:m} AND c.state IN ({array_string:states}) GROUP BY c.id, c.name, c.state ORDER BY c.id', array('m' => $m, 'from' => $from,
				'states' => array('active', 'paused', 'expired'))) as $c)
		{
			if ($c['state'] === 'expired' && !(int) $c['imp'] && !(int) $c['clk'])
				continue;
			$totalImp += (int) $c['imp'];
			$totalClk += (int) $c['clk'];
			$lines[] = '- ' . $c['name'] . ' (' . $txt['adp_state_' . $c['state']] . '): ' . number_format((int) $c['imp']) . ' ' . $txt['adp_impressions'] . ', '
				. number_format((int) $c['clk']) . ' ' . $txt['adp_clicks'] . ', CTR ' . ((int) $c['imp'] ? number_format(100 * $c['clk'] / $c['imp'], 2) . '%' : '-')
				. "\n  " . $scripturl . '?action=adpro;sa=campaign;id=' . (int) $c['id'];
		}
		if (!$lines)
			continue;
		adp_mail_member($m, 'weekly', array('{report}' => implode("\n", $lines), '{impressions}' => number_format($totalImp), '{clicks}' => number_format($totalClk),
			'{campaigns_url}' => $scripturl . '?action=adpro;sa=campaigns'));
	}
}
