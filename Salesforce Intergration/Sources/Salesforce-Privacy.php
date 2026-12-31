<?php
/**
 * Salesforce Integration: members' choice about sharing, and erasing data.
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
 * The part of a query that leaves out members who haven't agreed, or who have
 * said no if agreeing isn't needed.
 *
 * @param array $values The query's values, which this adds to
 * @return string
 */
function bssf_consent_where(&$values)
{
	global $modSettings;

	$needed = !empty($modSettings['bssf_consent']);
	$values['agreed'] = $needed ? 1 : 0;

	return '
				AND ' . ($needed ? '' : 'NOT ') . 'EXISTS (
					SELECT c.id_member
					FROM {db_prefix}bssf_consent AS c
					WHERE c.id_member = mem.id_member
						AND c.agreed = {int:agreed}
				)';
}

/**
 * Which of these members' posts, tickets and orders can be sent. Guests can't
 * agree, so theirs are only sent if agreeing isn't needed.
 *
 * @param array $ids Members, with 0 for guests
 * @return array The ones that can, as keys
 */
function bssf_may_share($ids)
{
	global $modSettings;

	$needed = !empty($modSettings['bssf_consent']);
	$ids = array_unique(array_map('intval', $ids));
	if (!$ids)
		return array();

	$said = array_column(bssf_rows('
		SELECT id_member, agreed
		FROM {db_prefix}bssf_consent
		WHERE id_member IN ({array_int:ids})',
		array(
			'ids' => $ids,
		)
	), 'agreed', 'id_member');

	$allowed = array();
	foreach ($ids as $id)
		if (isset($said[$id]) ? $said[$id] : !$needed)
			$allowed[$id] = true;

	return $allowed;
}

/**
 * Records a member's choice and acts on it.
 *
 * @param int $id The member
 * @param bool $agreed What they chose
 */
function bssf_set_consent($id, $agreed)
{
	global $smcFunc;

	$smcFunc['db_insert']('replace', '{db_prefix}bssf_consent',
		array('id_member' => 'int', 'agreed' => 'int', 'changed' => 'int'),
		array($id, (int) $agreed, time()),
		array('id_member')
	);

	if (!$agreed)
	{
		bssf_forget_members(array($id), false);
		return;
	}

	// If their record hasn't been deleted yet, keep it.
	$erase = bssf_links('erase', array($id));
	if ($erase)
	{
		bssf_drop('member', array($id));
		bssf_rename_link('erase', 'member', $id);
		bssf_drop('erase', array($id));
	}
	bssf_enqueue('member', array($id));
}

/**
 * Takes items out of the queue and forgets their links.
 *
 * @param string $kind What they are
 * @param array $ids The forum's ids
 */
function bssf_drop($kind, $ids)
{
	global $smcFunc;

	foreach (array('bssf_queue', 'bssf_links') as $table)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}' . $table . '
			WHERE kind = {string:kind}
				AND local_id IN ({array_int:ids})',
			array(
				'kind' => $kind,
				'ids' => $ids,
			)
		);
}

/**
 * Changes what a link is for.
 *
 * @param string $from The kind it is
 * @param string $to The kind it will be
 * @param int $id The forum's id
 */
function bssf_rename_link($from, $to, $id)
{
	global $smcFunc;

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bssf_links
		SET kind = {string:to}
		WHERE kind = {string:from}
			AND local_id = {int:id}',
		array(
			'to' => $to,
			'from' => $from,
			'id' => $id,
		)
	);
}

/**
 * Stops sharing members' details. If an admin has chosen to, their records
 * are deleted from Salesforce too, but only ones the forum made.
 *
 * @param array $ids The members
 * @param bool $deleted Whether their accounts are being deleted
 */
function bssf_forget_members($ids, $deleted)
{
	global $modSettings, $smcFunc;

	$ids = array_map('intval', $ids);
	foreach (bssf_links('member', $ids) as $id => $link)
	{
		// Groups that came from their Salesforce account go too.
		if (!$deleted && $link['extra'] !== '')
		{
			require_once(__DIR__ . '/Salesforce-Updates.php');
			bssf_change_groups($id, array(), array_map('intval', explode(',', $link['extra'])));
		}

		if (!empty($modSettings['bssf_erase']) && $link['made'] && $link['sf_id'] !== '' && $link['state'] != 2)
		{
			bssf_drop('erase', array($id));
			bssf_rename_link('member', 'erase', $id);
			bssf_enqueue('erase', array($id));
		}
	}
	bssf_drop('member', $ids);
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bssf_details
		WHERE id_member IN ({array_int:ids})',
		array(
			'ids' => $ids,
		)
	);

	if ($deleted)
		bssf_drop('user', $ids);
	if ($deleted)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}bssf_consent
			WHERE id_member IN ({array_int:ids})',
			array(
				'ids' => $ids,
			)
		);
}

/**
 * Deletes records from Salesforce.
 *
 * @param array $ids The members they were for
 * @return array For each: ok, or message and retry
 */
function bssf_send_erasures($ids)
{
	$results = array_fill_keys($ids, array('ok' => true));
	$links = bssf_links('erase', $ids);
	if (!$links)
		return $results;

	$answer = bssf_call('DELETE', 'composite/sobjects?ids=' . implode(',', array_column($links, 'sf_id')) . '&allOrNone=false');
	$gone = array();
	foreach (array_keys($links) as $position => $id)
	{
		$one = $answer['data'][$position] ?? array();
		$error = $one['errors'][0]['statusCode'] ?? ($answer['ok'] ? 'no_answer' : $answer['error']);
		if (!empty($one['success']) || bssf_is_gone($error))
			$gone[] = $id;
		else
			$results[$id] = array(
				'message' => trim($error . ' ' . ($one['errors'][0]['message'] ?? $answer['message'])),
				'retry' => $answer['ok'] ? bssf_worth_retrying($error) : $answer['retry'],
			);
	}

	if ($gone)
	{
		// The queue drops its own side when it hears they're done.
		global $smcFunc;
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}bssf_links
			WHERE kind = {string:kind}
				AND local_id IN ({array_int:ids})',
			array(
				'kind' => 'erase',
				'ids' => $gone,
			)
		);
		bssf_log('erased', count($gone) . ' x ' . reset($links)['object']);
	}

	return $results;
}

/**
 * The page in a member's profile.
 *
 * @param int $memID The member
 */
function bssf_profile($memID)
{
	global $context, $modSettings, $scripturl, $txt, $user_info;

	if ((int) $memID !== (int) $user_info['id'])
		fatal_lang_error('no_access', false);

	require_once(__DIR__ . '/Salesforce-Mapping.php');
	loadLanguage('Salesforce');
	if (isset($_POST['bssf_choice']))
	{
		checkSession();
		validateToken('bssf-profile');
		if ($_POST['bssf_choice'] === 'unlink')
			bssf_drop('user', array((int) $memID));
		else
			bssf_set_consent((int) $memID, $_POST['bssf_choice'] === 'yes');
		redirectexit('action=profile;area=salesforce;u=' . $memID . ';saved');
	}

	$context['bssf_shares'] = isset(bssf_may_share(array($memID))[(int) $memID]);
	$context['bssf_details'] = array();
	$object = $modSettings['bssf_member_object'] ?? '';
	if (in_array($object, array('Contact', 'Lead'), true))
		$context['bssf_details'] = array_values(array_unique(array_intersect_key(bssf_sources(), array_flip(array_column(bssf_map($object), 'source')))));
	$context['bssf_shares_posts'] = !empty($modSettings['bssf_case_boards']);
	$context['bssf_shares_tickets'] = !empty($modSettings['bssf_tickets']) && bssf_has_mod('tickets');
	$context['bssf_shares_forms'] = !empty($modSettings['bssf_lead_forms']);
	require_once(__DIR__ . '/Salesforce-SignIn.php');
	$context['bssf_sso'] = bssf_sso_on();
	$context['bssf_sso_linked'] = (bool) bssf_links('user', array($memID));
	$context['bssf_link_url'] = $scripturl . '?action=login;bssf=link';
	$context['bssf_shares_orders'] = !empty($modSettings['bssf_orders']) && bssf_has_mod('store');
	$context['bssf_post_url'] = $scripturl . '?action=profile;area=salesforce;u=' . $memID;
	$context['page_title'] = $txt['bssf_profile'];
	createToken('bssf-profile');
	loadTemplate('Salesforce');
	$context['sub_template'] = 'bssf_profile';
}
