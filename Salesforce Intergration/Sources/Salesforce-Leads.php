<?php
/**
 * Salesforce Integration: forum forms as Salesforce leads, using Topic Forms.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Salesforce-Cases.php');
require_once(__DIR__ . '/Salesforce-Mapping.php');

/**
 * The boards whose forms make leads, and where each answer goes.
 *
 * @return array Lines of field, type and length, by board and form field
 */
function bssf_lead_forms()
{
	global $modSettings;

	$forms = json_decode($modSettings['bssf_lead_forms'] ?? '', true);

	return is_array($forms) ? $forms : array();
}

/**
 * Makes a lead from each form that was filled in.
 *
 * @param array $ids The topics the forms made
 * @param array $items Their places in the queue, with the answers
 * @return array For each: ok, wait, or message and retry
 */
function bssf_send_leads($ids, $items)
{
	global $mbname, $modSettings, $scripturl;

	$results = array_fill_keys($ids, array('ok' => true));
	$links = bssf_links('lead', $ids);
	$rows = bssf_rows('
		SELECT t.id_topic, t.approved, m.subject, m.id_member, m.poster_name, m.poster_email, mem.real_name, mem.email_address
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
		WHERE t.id_topic IN ({array_int:ids})
			AND t.id_board != {int:recycle}',
		array(
			'ids' => $ids,
			'recycle' => empty($modSettings['recycle_enable']) ? 0 : (int) $modSettings['recycle_board'],
		)
	);
	$allowed = bssf_may_share(array_column($rows, 'id_member'));
	$forms = bssf_lead_forms();

	$create = $made = array();
	foreach ($rows as $row)
	{
		$id = (int) $row['id_topic'];
		$form = json_decode((string) $items[$id]['payload'], true);
		if (!empty($links[$id]['sf_id']) || !is_array($form) || !isset($allowed[(int) $row['id_member']]))
			continue;

		// A moderator hasn't looked at it yet.
		if (!$row['approved'])
		{
			$results[$id] = array('wait' => true);
			continue;
		}

		$url = $scripturl . '?topic=' . $id . '.0';
		$email = $row['email_address'] ?? $row['poster_email'];
		$lead = array(
			'type' => 'Lead',
			'LastName' => mb_substr(bssf_plain($row['real_name'] ?? $row['poster_name']), 0, 80, 'UTF-8'),
			'Company' => trim($modSettings['bssf_company'] ?? '') === '' ? bssf_plain($mbname) : bssf_plain($modSettings['bssf_company']),
			'LeadSource' => trim($modSettings['bssf_lead_source'] ?? '') === '' ? 'Web' : bssf_plain($modSettings['bssf_lead_source']),
		);
		if (strlen($email) <= 80 && filter_var($email, FILTER_VALIDATE_EMAIL))
			$lead['Email'] = $email;

		$text = array(bssf_plain($row['subject']), '');
		foreach ($form['answers'] as $key => $answer)
		{
			if ($answer['value'] === '')
				continue;
			$text[] = $answer['label'] . ': ' . $answer['value'];

			$to = $forms[$form['board']][$key] ?? null;
			$value = $to ? bssf_convert($answer['value'], $to['type'], (int) $to['length']) : null;
			if ($value !== null)
				$lead[$to['field']] = $value;
		}
		$lead += array('Description' => mb_substr(implode("\n", $text), 0, 31000, 'UTF-8') . "\n\n" . $url);

		// If an answer went missing, the lead may be there already.
		if ($items[$id]['tries'] > 0)
		{
			$there = bssf_query('SELECT Id FROM Lead WHERE LastName = ' . bssf_quote($lead['LastName']) . ' AND Email = ' . (isset($lead['Email']) ? bssf_quote($lead['Email']) : 'null') . ' AND CreatedDate >= ' . gmdate('Y-m-d\TH:i:s\Z', $items[$id]['added'] - 60) . ' LIMIT 1');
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
		$create[$id] = $lead;
	}

	foreach ($create ? bssf_save_records('POST', $create) : array() as $id => $saved)
	{
		if (isset($saved['id']))
			$made[$id] = $saved['id'];
		else
			$results[$id] = array('message' => $saved['message'], 'retry' => $saved['retry']);
	}
	foreach ($made as $id => $sf_id)
	{
		bssf_save_link('lead', $id, array('object' => 'Lead', 'sf_id' => $sf_id, 'made' => 1, 'synced' => time(), 'state' => 0, 'error' => ''), isset($links[$id]));
		bssf_log('lead', 'Topic ' . $id . ' as ' . $sf_id);
	}

	return $results;
}
