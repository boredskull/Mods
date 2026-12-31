<?php
/**
 * Salesforce Integration: the queue, and the task that empties it.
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

/**
 * What each kind of item needs to be sent, in the order they're sent.
 *
 * @return array File and function by kind
 */
function bssf_senders()
{
	return array(
		'erase' => array('Salesforce-Privacy.php', 'bssf_send_erasures'),
		'member' => array('Salesforce-Members.php', 'bssf_send_members'),
		'case' => array('Salesforce-Cases.php', 'bssf_send_cases'),
		'reply' => array('Salesforce-Cases.php', 'bssf_send_replies'),
		'lead' => array('Salesforce-Leads.php', 'bssf_send_leads'),
		'ticket' => array('Salesforce-Ecosystem.php', 'bssf_send_tickets'),
		'order' => array('Salesforce-Ecosystem.php', 'bssf_send_orders'),
	);
}

/**
 * Lets one run happen at a time.
 *
 * @return bool Whether this one can go ahead
 */
function bssf_lock()
{
	global $smcFunc;

	// It frees itself, in case a run is cut short.
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}settings
		SET value = {string:until}
		WHERE variable = {string:lock}
			AND value < {string:now}',
		array(
			'until' => (string) (time() + 300),
			'lock' => 'bssf_lock',
			'now' => (string) time(),
		)
	);

	return $smcFunc['db_affected_rows']() > 0;
}

/**
 * Lets the next run start.
 */
function bssf_unlock()
{
	global $smcFunc;

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}settings
		SET value = {string:free}
		WHERE variable = {string:lock}',
		array(
			'free' => '0',
			'lock' => 'bssf_lock',
		)
	);
}

/**
 * The scheduled task.
 *
 * @return bool Always true, so SMF records that it ran
 */
function bssf_task()
{
	if (bssf_status() !== 'ready')
		return true;
	loadLanguage('Salesforce');
	if (!bssf_lock())
		return true;

	try
	{
		require_once(__DIR__ . '/Salesforce-Members.php');
		bssf_find_members();
		require_once(__DIR__ . '/Salesforce-Ecosystem.php');
		bssf_find_tickets();
		bssf_run_queue();
		require_once(__DIR__ . '/Salesforce-Updates.php');
		bssf_check_updates();
		updateSettings(array('bssf_last_run' => (string) time()));
	}
	catch (Throwable $e)
	{
		log_error('Salesforce Integration: ' . $e->getMessage(), 'general', $e->getFile(), $e->getLine());
	}
	bssf_unlock();

	return true;
}

/**
 * Sends what's waiting, for up to 20 seconds.
 *
 * @return int How many items were dealt with
 */
function bssf_run_queue()
{
	$started = microtime(true);
	$dealt = 0;

	// Most runs find nothing to do, so one query settles it.
	$waiting = array_column(bssf_rows('
		SELECT DISTINCT kind
		FROM {db_prefix}bssf_queue
		WHERE state = {int:waiting}
			AND next_try <= {int:now}',
		array(
			'waiting' => 0,
			'now' => time(),
		)
	), 'kind', 'kind');

	foreach (array_intersect_key(bssf_senders(), $waiting) as $kind => $sender)
	{
		require_once(__DIR__ . '/' . $sender[0]);

		while (microtime(true) - $started < 20 && bssf_status() === 'ready')
		{
			$items = array_column(bssf_rows('
				SELECT local_id, mark, tries, added, payload
				FROM {db_prefix}bssf_queue
				WHERE state = {int:waiting}
					AND kind = {string:kind}
					AND next_try <= {int:now}
				ORDER BY next_try, local_id
				LIMIT {int:limit}',
				array(
					'waiting' => 0,
					'kind' => $kind,
					'now' => time(),
					'limit' => 100,
				)
			), null, 'local_id');
			if (!$items)
				break;

			$results = $sender[1](array_map('intval', array_keys($items)), $items);

			// If it was told to stop, nothing here has really been tried.
			if (bssf_status() !== 'ready' && !array_filter($results, function ($result)
			{
				return !empty($result['ok']);
			}))
				return $dealt;

			bssf_settle($kind, $items, $results);
			$dealt += count($items);
			if (count($items) < 100)
				break;
		}
	}

	return $dealt;
}

/**
 * Takes what was sent off the queue, and decides when to try the rest again.
 *
 * @param string $kind What they are
 * @param array $items The items, by forum id
 * @param array $results What happened to each
 */
function bssf_settle($kind, $items, $results)
{
	global $smcFunc;

	$done = array();
	foreach ($items as $id => $item)
	{
		$result = $results[$id] ?? array('ok' => true);

		// A limit was reached part of the way through, so this wasn't tried.
		if (($result['message'] ?? '') === 'paused')
			continue;

		// The mark changes if something is queued again while it's being sent.
		if (!empty($result['ok']))
		{
			$done[$item['mark']][] = (int) $id;
			continue;
		}

		// It isn't ready to go yet, so look again in an hour.
		if (!empty($result['wait']))
			$result = array('message' => '', 'retry' => true);
		else
			$item['tries']++;
		$tries = $item['tries'];
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bssf_queue
			SET tries = {int:tries}, next_try = {int:next}, state = {int:state}, error = {string:error}
			WHERE kind = {string:kind}
				AND local_id = {int:id}
				AND mark = {string:mark}',
			array(
				'tries' => $tries,
				'next' => time() + ($result['message'] === '' ? 3600 : 300 * pow(2, min($tries, 8))),
				'state' => $result['retry'] && $tries < 8 ? 0 : 1,
				'error' => bssf_cut($result['message'], 255),
				'kind' => $kind,
				'id' => $id,
				'mark' => $item['mark'],
			)
		);
	}

	foreach ($done as $mark => $ids)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}bssf_queue
			WHERE kind = {string:kind}
				AND local_id IN ({array_int:ids})
				AND mark = {string:mark}',
			array(
				'kind' => $kind,
				'ids' => $ids,
				'mark' => (string) $mark,
			)
		);
}

/**
 * How many items are waiting, and how many were given up on.
 *
 * @return array waiting and failed
 */
function bssf_queue_counts()
{
	$counts = array(0, 0);
	foreach (bssf_rows('
		SELECT state, COUNT(*) AS items
		FROM {db_prefix}bssf_queue
		GROUP BY state'
	) as $row)
		$counts[(int) $row['state']] = (int) $row['items'];

	return array('waiting' => $counts[0], 'failed' => $counts[1]);
}
