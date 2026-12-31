<?php
/**
 * Salesforce Integration: topics as Salesforce cases.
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
require_once(__DIR__ . '/Salesforce-Privacy.php');

/**
 * Turns a post into plain text.
 *
 * @param string $body The post as it's stored
 * @return string
 */
function bssf_text($body)
{
	$html = preg_replace('~<br\s*/?>|</(?:div|p|li|blockquote|h\d|tr)>~i', "\n", parse_bbc($body, false));

	return trim(preg_replace('~\n{3,}~', "\n\n", bssf_plain(strip_tags($html))));
}

/**
 * The Contacts that members are linked to. Cases can't point at a Lead.
 *
 * @param array $ids Members
 * @return array Contact ids by member
 */
function bssf_contacts($ids)
{
	$contacts = array();
	foreach (bssf_links('member', array_filter(array_unique($ids))) as $id => $link)
		if ($link['object'] === 'Contact' && $link['sf_id'] !== '' && $link['state'] != 2)
			$contacts[$id] = $link['sf_id'];

	return $contacts;
}

/**
 * Makes records that point at a contact. If the contact has been deleted, it
 * makes them without it.
 *
 * @param array $records The records
 * @return array The same as bssf_save_records()
 */
function bssf_save_with_contacts($records)
{
	$results = $records ? bssf_save_records('POST', $records) : array();

	$again = array();
	foreach ($results as $id => $result)
		if (isset($result['error'], $records[$id]['ContactId']) && bssf_is_gone($result['error']))
		{
			$again[$id] = $records[$id];
			unset($again[$id]['ContactId']);
		}

	return $again ? array_replace($results, bssf_save_records('POST', $again)) : $results;
}

/**
 * Makes a case from each topic.
 *
 * @param array $ids The topics
 * @param array $items Their places in the queue
 * @return array For each: ok, or message and retry
 */
function bssf_send_cases($ids, $items)
{
	global $modSettings, $scripturl;

	$cases = array();
	foreach (bssf_rows('
		SELECT t.id_topic, m.subject, m.body, m.id_member, m.poster_name, m.poster_email, mem.real_name, mem.email_address
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
		WHERE t.id_topic IN ({array_int:ids})
			AND t.approved = {int:approved}
			AND t.id_board != {int:recycle}',
		array(
			'ids' => $ids,
			'approved' => 1,
			'recycle' => empty($modSettings['recycle_enable']) ? 0 : (int) $modSettings['recycle_board'],
		)
	) as $row)
		$cases[(int) $row['id_topic']] = array(
			'member' => (int) $row['id_member'],
			'subject' => $row['subject'],
			'text' => bssf_text($row['body']),
			'name' => $row['real_name'] ?? $row['poster_name'],
			'email' => $row['email_address'] ?? $row['poster_email'],
			'url' => $scripturl . '?topic=' . $row['id_topic'] . '.0',
		);

	return bssf_make_cases('case', $ids, $items, $cases);
}

/**
 * Makes cases and links them.
 *
 * @param string $kind What they're made from
 * @param array $ids Everything that was asked for
 * @param array $items Their places in the queue
 * @param array $cases What each says, by forum id
 * @return array For each: ok, or message and retry
 */
function bssf_make_cases($kind, $ids, $items, $cases)
{
	global $modSettings;

	$results = array_fill_keys($ids, array('ok' => true));
	$links = bssf_links($kind, $ids);
	$allowed = bssf_may_share(array_column($cases, 'member'));
	foreach ($cases as $id => $case)
		if (!empty($links[$id]['sf_id']) || !isset($allowed[$case['member']]))
			unset($cases[$id]);
	if (!$cases)
		return $results;

	$contacts = bssf_contacts(array_column($cases, 'member'));
	$create = $made = array();
	foreach ($cases as $id => $case)
	{
		$subject = mb_substr(bssf_plain($case['subject']), 0, 255, 'UTF-8');

		// If an answer went missing, the case may be there already.
		if ($items[$id]['tries'] > 0)
		{
			$there = bssf_query('SELECT Id, Description FROM Case WHERE Subject = ' . bssf_quote($subject) . ' AND CreatedDate >= ' . gmdate('Y-m-d\TH:i:s\Z', $items[$id]['added'] - 600) . ' LIMIT 50');
			if (!$there['ok'])
			{
				$results[$id] = array('message' => trim($there['error'] . ' ' . $there['message']), 'retry' => $there['retry']);
				continue;
			}
			foreach ($there['data'] as $record)
				if (preg_match('~' . preg_quote($case['url'], '~') . '(?!\d)~', (string) $record['Description']))
					$made[$id] = $record['Id'];
			if (isset($made[$id]))
				continue;
		}

		$create[$id] = array(
			'type' => 'Case',
			'Subject' => $subject === '' ? '-' : $subject,
			'Description' => mb_substr($case['text'], 0, 31000, 'UTF-8') . "\n\n" . $case['url'],
			'Origin' => trim($modSettings['bssf_case_origin'] ?? '') === '' ? 'Web' : bssf_plain($modSettings['bssf_case_origin']),
			'SuppliedName' => mb_substr(bssf_plain($case['name']), 0, 80, 'UTF-8'),
		);
		if (strlen($case['email']) <= 80 && filter_var($case['email'], FILTER_VALIDATE_EMAIL))
			$create[$id]['SuppliedEmail'] = $case['email'];
		if (isset($contacts[$case['member']]))
			$create[$id]['ContactId'] = $contacts[$case['member']];
	}

	foreach (bssf_save_with_contacts($create) as $id => $saved)
	{
		if (isset($saved['id']))
			$made[$id] = $saved['id'];
		else
		{
			$results[$id] = array('message' => $saved['message'], 'retry' => $saved['retry']);
			if (!$saved['retry'])
				bssf_save_link($kind, $id, array('object' => 'Case', 'state' => 1, 'error' => bssf_cut($saved['message'], 255)), isset($links[$id]));
		}
	}

	foreach ($made as $id => $sf_id)
	{
		bssf_save_link($kind, $id, array('object' => 'Case', 'sf_id' => $sf_id, 'made' => 1, 'synced' => time(), 'state' => 0, 'error' => ''), isset($links[$id]));
		bssf_log('case', bssf_plain($cases[$id]['subject']) . ' as ' . $sf_id);
	}

	// Salesforce numbers them itself. It's only for show, so it can fail.
	if ($made)
	{
		$numbers = bssf_query('SELECT Id, CaseNumber FROM Case WHERE Id IN (' . implode(',', array_map('bssf_quote', $made)) . ')');
		$by_id = array_flip($made);
		foreach ($numbers['data'] as $record)
			if (isset($by_id[$record['Id']]))
				bssf_save_link($kind, $by_id[$record['Id']], array('label' => (string) $record['CaseNumber']), true);
	}

	return $results;
}

/**
 * Adds replies to their topics' cases as comments.
 *
 * @param array $ids The messages
 * @return array For each: ok, or message and retry
 */
function bssf_send_replies($ids)
{
	global $modSettings, $scripturl;

	$results = array_fill_keys($ids, array('ok' => true));
	$links = bssf_links('reply', $ids);
	$rows = bssf_rows('
		SELECT m.id_msg, m.id_topic, m.id_member, m.body, m.poster_name, mem.real_name, l.sf_id
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}bssf_links AS l ON (l.kind = {string:case} AND l.local_id = m.id_topic AND l.state = {int:fine})
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
		WHERE m.id_msg IN ({array_int:ids})
			AND m.approved = {int:approved}
			AND m.id_board != {int:recycle}
			AND l.sf_id != {string:blank}
		ORDER BY m.id_msg',
		array(
			'case' => 'case',
			'fine' => 0,
			'ids' => $ids,
			'approved' => 1,
			'recycle' => empty($modSettings['recycle_enable']) ? 0 : (int) $modSettings['recycle_board'],
			'blank' => '',
		)
	);
	$allowed = bssf_may_share(array_column($rows, 'id_member'));

	$create = array();
	foreach ($rows as $row)
	{
		$id = (int) $row['id_msg'];
		if (!empty($links[$id]['sf_id']) || !isset($allowed[(int) $row['id_member']]))
			continue;

		// Comments hold 4,000 bytes, not letters.
		$create[$id] = array(
			'type' => 'CaseComment',
			'ParentId' => $row['sf_id'],
			'CommentBody' => mb_strcut(bssf_plain($row['real_name'] ?? $row['poster_name']) . ":\n" . bssf_text($row['body']), 0, 3700, 'UTF-8') . "\n\n" . $scripturl . '?msg=' . $id,
			'IsPublished' => true,
		);
	}

	foreach ($create ? bssf_save_records('POST', $create) : array() as $id => $saved)
	{
		if (isset($saved['id']))
			bssf_save_link('reply', $id, array('object' => 'CaseComment', 'sf_id' => $saved['id'], 'made' => 1, 'synced' => time(), 'state' => 0, 'error' => ''), isset($links[$id]));
		else
			$results[$id] = array('message' => $saved['message'], 'retry' => $saved['retry']);
	}

	return $results;
}

/**
 * The buttons on a topic and its replies: queues one, whatever board it's in.
 */
function bssf_send_topic()
{
	global $modSettings, $topic;

	isAllowedTo('bssf_send');
	checkSession('get');
	if (empty($topic))
		fatal_lang_error('not_a_topic', false);

	$msg = (int) ($_GET['msg'] ?? 0);
	if (!empty($modSettings['bssf_enabled']) && $msg)
	{
		// The post has to be in the topic that SMF has let them into.
		if (bssf_rows('
			SELECT id_msg
			FROM {db_prefix}messages
			WHERE id_msg = {int:msg}
				AND id_topic = {int:topic}',
			array(
				'msg' => $msg,
				'topic' => $topic,
			)
		))
			bssf_enqueue('reply', array($msg));
		redirectexit('topic=' . $topic . '.msg' . $msg . '#msg' . $msg);
	}
	if (!empty($modSettings['bssf_enabled']))
		bssf_enqueue('case', array($topic));
	redirectexit('topic=' . $topic . '.0');
}
