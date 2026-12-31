<?php
/**
 * Salesforce Integration: working with other BoredSkull mods.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Salesforce-Api.php');
require_once(__DIR__ . '/Salesforce-Cases.php');

/**
 * Clubs: which clubs members are in.
 *
 * @param array $ids The members
 * @return array Club names by member
 */
function bssf_member_clubs($ids)
{
	$clubs = array();
	foreach (bssf_rows('
		SELECT cm.id_member, c.name
		FROM {db_prefix}club_members AS cm
			INNER JOIN {db_prefix}clubs AS c ON (c.id_club = cm.id_club)
		WHERE cm.id_member IN ({array_int:ids})
			AND cm.role IN ({array_string:roles})
			AND c.status = {string:active}
		ORDER BY c.name',
		array(
			'ids' => $ids,
			'roles' => array('owner', 'leader', 'member'),
			'active' => 'active',
		)
	) as $row)
		$clubs[(int) $row['id_member']][] = bssf_plain($row['name']);

	return $clubs;
}

/**
 * Tickets Pro: queues tickets opened since the last look. It starts from the
 * newest one when it's switched on, so old tickets aren't sent.
 */
function bssf_find_tickets()
{
	global $modSettings;

	if (empty($modSettings['bssf_tickets']) || !bssf_has_mod('tickets'))
	{
		if (isset($modSettings['bssf_last_ticket']))
			updateSettings(array('bssf_last_ticket' => null));
		return;
	}

	if (!isset($modSettings['bssf_last_ticket']))
	{
		list ($row) = bssf_rows('
			SELECT MAX(id) AS newest
			FROM {db_prefix}bst_tickets'
		);

		// SMF doesn't store a plain 0.
		updateSettings(array('bssf_last_ticket' => 'after ' . (int) $row['newest']));
		return;
	}

	$ids = array_map('intval', array_column(bssf_rows('
		SELECT id
		FROM {db_prefix}bst_tickets
		WHERE id > {int:last}
		ORDER BY id
		LIMIT {int:limit}',
		array(
			'last' => (int) substr($modSettings['bssf_last_ticket'], 6),
			'limit' => 200,
		)
	), 'id'));
	if ($ids)
	{
		bssf_enqueue('ticket', $ids);
		updateSettings(array('bssf_last_ticket' => 'after ' . max($ids)));
	}
}

/**
 * Tickets Pro: makes a case from each ticket. Staff notes are never sent.
 *
 * @param array $ids The tickets
 * @param array $items Their places in the queue
 * @return array For each: ok, or message and retry
 */
function bssf_send_tickets($ids, $items)
{
	global $scripturl;

	$cases = array();
	if (bssf_has_mod('tickets'))
		foreach (bssf_rows('
			SELECT t.id, t.owner, t.subject, p.body, mem.real_name, mem.email_address
			FROM {db_prefix}bst_tickets AS t
				INNER JOIN {db_prefix}members AS mem ON (mem.id_member = t.owner)
				INNER JOIN {db_prefix}bst_posts AS p ON (p.ticket = t.id AND p.is_note = {int:public})
			WHERE t.id IN ({array_int:ids})
			ORDER BY p.id DESC',
			array(
				'public' => 0,
				'ids' => $ids,
			)
		) as $row)
			// The first message comes last, so it's the one that stays.
			$cases[(int) $row['id']] = array(
				'member' => (int) $row['owner'],
				'subject' => $row['subject'],
				'text' => bssf_text($row['body']),
				'name' => $row['real_name'],
				'email' => $row['email_address'],
				'url' => $scripturl . '?action=tickets;sa=view;id=' . $row['id'],
			);

	return bssf_make_cases('ticket', $ids, $items, $cases);
}

/**
 * Skull Store: queues an order once it's paid for.
 *
 * @param array $order The order
 */
function bssf_store_order_paid($order)
{
	global $modSettings;

	if (!empty($modSettings['bssf_enabled']) && !empty($modSettings['bssf_orders']))
		bssf_enqueue('order', array($order['id']));
}

/**
 * Skull Store: makes an opportunity from each order.
 *
 * @param array $ids The orders
 * @param array $items Their places in the queue
 * @return array For each: ok, or message and retry
 */
function bssf_send_orders($ids, $items)
{
	global $mbname, $modSettings;

	$results = array_fill_keys($ids, array('ok' => true));
	if (!bssf_has_mod('store'))
		return $results;

	$orders = array_column(bssf_rows('
		SELECT id, buyer, ticket, currency, total, paid_at, buyer_name
		FROM {db_prefix}skst_orders
		WHERE id IN ({array_int:ids})',
		array(
			'ids' => $ids,
		)
	), null, 'id');
	$links = bssf_links('order', $ids);
	$allowed = bssf_may_share(array_column($orders, 'buyer'));
	foreach ($orders as $id => $order)
		if (!empty($links[$id]['sf_id']) || !isset($allowed[(int) $order['buyer']]))
			unset($orders[$id]);
	if (!$orders)
		return $results;

	$lines = array();
	foreach (bssf_rows('
		SELECT order_id, title, qty
		FROM {db_prefix}skst_lines
		WHERE order_id IN ({array_int:ids})
		ORDER BY id',
		array(
			'ids' => array_keys($orders),
		)
	) as $row)
		$lines[(int) $row['order_id']][] = $row['qty'] . ' x ' . bssf_plain($row['title']);

	$contacts = bssf_contacts(array_column($orders, 'buyer'));
	$create = $made = array();
	foreach ($orders as $id => $order)
	{
		$name = mb_substr(bssf_plain($mbname), 0, 60, 'UTF-8') . ' order ' . bssf_plain($order['ticket']);

		// If an answer went missing, the opportunity may be there already.
		if ($items[$id]['tries'] > 0)
		{
			$there = bssf_query('SELECT Id FROM Opportunity WHERE Name = ' . bssf_quote($name) . ' LIMIT 1');
			if (!$there['ok'])
			{
				$results[$id] = array('message' => trim($there['error'] . ' ' . $there['message']), 'retry' => $there['retry']);
				continue;
			}
			if ($there['data'])
			{
				$made[$id] = $there['data'][0]['Id'];
				continue;
			}
		}

		$create[$id] = array(
			'type' => 'Opportunity',
			'Name' => $name,
			'StageName' => trim($modSettings['bssf_order_stage'] ?? '') === '' ? 'Closed Won' : bssf_plain($modSettings['bssf_order_stage']),
			'CloseDate' => gmdate('Y-m-d', $order['paid_at'] ? (int) $order['paid_at'] : time()),
			'Amount' => $order['total'] / 100,
			'Description' => mb_substr(implode("\n", array_merge($lines[$id] ?? array(), array('', bssf_plain($order['buyer_name']) . ', ' . $order['currency']))), 0, 32000, 'UTF-8'),
		);
		if (isset($contacts[(int) $order['buyer']]))
			$create[$id]['ContactId'] = $contacts[(int) $order['buyer']];
	}

	foreach (bssf_save_with_contacts($create) as $id => $saved)
	{
		if (isset($saved['id']))
			$made[$id] = $saved['id'];
		else
			$results[$id] = array('message' => $saved['message'], 'retry' => $saved['retry']);
	}
	foreach ($made as $id => $sf_id)
	{
		bssf_save_link('order', $id, array('object' => 'Opportunity', 'sf_id' => $sf_id, 'made' => 1, 'synced' => time(), 'state' => 0, 'error' => ''), isset($links[$id]));
		bssf_log('order', bssf_plain($orders[$id]['ticket']) . ' as ' . $sf_id);
	}

	return $results;
}
