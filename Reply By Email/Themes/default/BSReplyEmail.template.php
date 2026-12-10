<?php
/**
 * Reply by Email 1.1.1 - BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

function bsrbe_h($v)
{
	return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function bsrbe_t($k)
{
	global $txt;
	return bsrbe_h($txt['bsrbe_' . $k] ?? $k);
}

function bsrbe_form_open($action, array $hidden = array(), $id = '')
{
	global $context;
	$out = '<form method="post" action="' . bsrbe_h($context['bsrbe_url']) . '" accept-charset="UTF-8"' . ($id !== '' ? ' id="' . bsrbe_h($id) . '"' : '') . '>'
		. '<input type="hidden" name="' . bsrbe_h($context['session_var']) . '" value="' . bsrbe_h($context['session_id']) . '">'
		. '<input type="hidden" name="bsrbe_do" value="' . bsrbe_h($action) . '">';
	foreach ($hidden as $k => $v)
		$out .= '<input type="hidden" name="' . bsrbe_h($k) . '" value="' . bsrbe_h($v) . '">';
	return $out;
}

function bsrbe_button($key, $class = '')
{
	return '<button class="button' . ($class !== '' ? ' ' . $class : '') . '" type="submit">' . bsrbe_t($key) . '</button>';
}

function bsrbe_links($r)
{
	global $scripturl;
	$name = isset($r['real_name']) ? bsrbe_h(html_entity_decode($r['real_name'], ENT_QUOTES, 'UTF-8')) : bsrbe_t('deleted_member');
	$subject = isset($r['topic_subject']) ? bsrbe_h(html_entity_decode($r['topic_subject'], ENT_QUOTES, 'UTF-8')) : bsrbe_t('deleted_topic');
	return '<a href="' . bsrbe_h($scripturl . '?action=profile;u=' . (int) $r['id_member']) . '">' . $name . '</a> <span class="bsrbe-dim">#' . (int) $r['id_member'] . '</span><br>'
		. '<a href="' . bsrbe_h($scripturl . '?topic=' . (int) $r['id_topic'] . '.0') . '">' . $subject . '</a> <span class="bsrbe-dim">#' . (int) $r['id_topic'] . '</span>';
}

function bsrbe_pages($base, $count)
{
	global $context;
	$per = (int) $context['bsrbe_per_page'];
	$out = '<p class="bsrbe-pages">';
	if ($context['bsrbe_start'] > 0)
		$out .= '<a class="button" href="' . bsrbe_h($base . ';start=' . max(0, $context['bsrbe_start'] - $per)) . '">' . bsrbe_t('previous') . '</a> ';
	if ($count === $per)
		$out .= '<a class="button" href="' . bsrbe_h($base . ';start=' . ($context['bsrbe_start'] + $per)) . '">' . bsrbe_t('next') . '</a>';
	return $out . '</p>';
}

function template_bsrbe_main()
{
	global $context;
	echo '<div class="cat_bar"><h3 class="catbg">', bsrbe_t('name'), '</h3></div>';
	if ($context['bsrbe_is_admin'])
	{
		echo '<div class="bsrbe-tabs">';
		foreach (array('queue', 'routes', 'audit', 'settings') as $view)
			echo '<a class="button', $context['bsrbe_view'] === $view ? ' active' : '', '" href="', bsrbe_h($context['bsrbe_url'] . ';view=' . $view), '">', bsrbe_t('view_' . $view), '</a> ';
		echo '</div>';
	}
	echo '<div class="roundframe bsrbe">';
	if ($context['bsrbe_notice'] !== '')
		echo '<p class="noticebox">', bsrbe_h($context['bsrbe_notice']), '</p>';
	if ($context['bsrbe_address'] !== '')
		echo '<p class="infobox"><strong>', bsrbe_t('copy_address'), '</strong> <code class="bsrbe-address">', bsrbe_h($context['bsrbe_address']), '</code></p>';
	('template_bsrbe_' . $context['bsrbe_view'])();
	echo '</div>';
}

function template_bsrbe_settings()
{
	global $context, $txt;
	$c = $context['bsrbe_config'];
	$check = function ($name, $on) {
		return '<dt><label for="bsrbe_' . $name . '">' . bsrbe_t('set_' . $name) . '</label></dt><dd><input type="checkbox" id="bsrbe_' . $name . '" name="' . $name . '" value="1"' . ($on ? ' checked' : '') . '></dd>';
	};
	$number = function ($name, $value, $min, $max) {
		return '<dt><label for="bsrbe_' . $name . '">' . bsrbe_t('set_' . $name) . '</label></dt><dd><input type="number" id="bsrbe_' . $name . '" name="' . $name . '" value="' . (int) $value . '" min="' . $min . '" max="' . $max . '" required></dd>';
	};
	echo '<p>', bsrbe_t('intro'), ' <code>YOUR_FORUM/bs-reply-inbound.php</code></p>';
	echo bsrbe_form_open('settings'), '<dl class="settings bsrbe-settings">',
		'<dt><strong>', bsrbe_t('section_mailgun'), '</strong></dt><dd></dd>',
		$check('enabled', $c['enabled']),
		'<dt><label for="bsrbe_domain">', bsrbe_t('domain'), '</label></dt><dd><input id="bsrbe_domain" name="domain" value="', bsrbe_h($c['domain']), '" placeholder="reply.example.com" size="36"></dd>',
		'<dt><label for="bsrbe_key">', bsrbe_t('key'), '</label><br><span class="smalltext">', $context['bsrbe_has_key'] ? bsrbe_t('key_stored') : bsrbe_t('key_missing'), '</span></dt>',
		'<dd><input type="password" id="bsrbe_key" name="signing_key" autocomplete="new-password" size="46" placeholder="', bsrbe_t('retain_key'), '"></dd>',
		$number('lifetime', $c['lifetime'], 1, 365),
		$number('rate', $c['rate'], 1, 200),
		'<dt><strong>', bsrbe_t('section_auto'), '</strong></dt><dd></dd>',
		$check('auto', $c['auto']),
		$check('reject_spam', $c['reject_spam']),
		$check('require_auth', $c['require_auth']),
		$check('reject_autoreply', $c['reject_autoreply']),
		'<dt>', bsrbe_t('set_autopublish_groups'), '<br><span class="smalltext">', bsrbe_t('set_autopublish_help'), '</span></dt><dd>';
	foreach ($context['bsrbe_groups'] as $g)
		echo '<label class="bsrbe-group"><input type="checkbox" name="autopublish_groups[]" value="', (int) $g['id_group'], '"', in_array((int) $g['id_group'], $c['autopublish_groups'], true) ? ' checked' : '', '> ', bsrbe_h(html_entity_decode($g['group_name'], ENT_QUOTES, 'UTF-8')), '</label> ';
	echo '</dd>',
		'<dt><strong>', bsrbe_t('section_publish'), '</strong></dt><dd></dd>',
		$check('alert', $c['alert']),
		$check('count_posts', $c['count_posts']),
		$check('notify', $c['notify']),
		$number('retention', $c['retention'], 0, 3650),
		'</dl>', bsrbe_button('save'), '</form>';
}

function template_bsrbe_routes()
{
	global $context;
	echo '<h4 class="bsrbe-h">', bsrbe_t('create_title'), '</h4><p class="smalltext">', bsrbe_t('route_help'), '</p>',
		bsrbe_form_open('newroute'),
		'<label>', bsrbe_t('member_input'), ' <input name="member" required size="20"></label> ',
		'<label>', bsrbe_t('topic_input'), ' <input name="topic" required size="30"></label> ',
		bsrbe_button('create'), '</form>';

	$base = $context['bsrbe_url'] . ';view=routes' . ($context['bsrbe_show_all'] ? ';all=1' : '');
	echo '<h4 class="bsrbe-h">', bsrbe_t('routes'), '</h4><p>',
		$context['bsrbe_show_all']
			? '<a href="' . bsrbe_h($context['bsrbe_url'] . ';view=routes') . '">' . bsrbe_t('show_live') . '</a>'
			: '<a href="' . bsrbe_h($context['bsrbe_url'] . ';view=routes;all=1') . '">' . bsrbe_t('show_all') . '</a>',
		'</p><table class="table_grid bsrbe-table"><thead><tr class="title_bar"><th>', bsrbe_t('id'), '</th><th>', bsrbe_t('member_topic'), '</th><th>', bsrbe_t('sender'), '</th><th>', bsrbe_t('origin'), '</th><th>', bsrbe_t('usage'), '</th><th>', bsrbe_t('expires'), '</th><th>', bsrbe_t('state'), '</th></tr></thead><tbody>';
	if (!$context['bsrbe_routes'])
		echo '<tr class="windowbg"><td colspan="7">', bsrbe_t('none'), '</td></tr>';
	foreach ($context['bsrbe_routes'] as $r)
	{
		$live = (int) $r['active'] === 1 && (int) $r['expires_at'] > time();
		$state = (int) $r['active'] !== 1 ? 'revoked' : ($live ? 'active' : 'expired');
		echo '<tr class="windowbg"><td>', (int) $r['id_route'], '</td><td>', bsrbe_links($r), '</td><td>', bsrbe_h($r['sender_email']), '</td>',
			'<td>', bsrbe_t('origin_' . ($r['origin'] === 'auto' ? 'auto' : 'manual')), '</td>',
			'<td>', (int) $r['uses'], (int) $r['last_used'] ? '<br><span class="smalltext">' . timeformat((int) $r['last_used']) . '</span>' : '', '</td>',
			'<td>', timeformat((int) $r['expires_at']), '</td><td><span class="bsrbe-state bsrbe-', $state, '">', bsrbe_t($state), '</span>';
		if ($live)
			echo bsrbe_form_open('revoke', array('route' => (int) $r['id_route'])), bsrbe_button('revoke', 'bsrbe-small'), '</form>';
		echo '</td></tr>';
	}
	echo '</tbody></table>', bsrbe_pages($base, count($context['bsrbe_routes']));

	echo '<h4 class="bsrbe-h">', bsrbe_t('bulk_revoke'), '</h4><div class="bsrbe-row">',
		bsrbe_form_open('revoke_member'), '<label>', bsrbe_t('member_input'), ' <input name="member" required size="20"></label> ', bsrbe_button('revoke_member'), '</form> ',
		bsrbe_form_open('revoke_auto'), '<label><input type="checkbox" required> ', bsrbe_t('confirm_revoke_auto'), '</label> ', bsrbe_button('revoke_auto'), '</form></div>';
}

function template_bsrbe_audit()
{
	global $context, $scripturl;
	echo '<table class="table_grid bsrbe-table"><thead><tr class="title_bar"><th>', bsrbe_t('time'), '</th><th>', bsrbe_t('event'), '</th><th>', bsrbe_t('details'), '</th><th>', bsrbe_t('submission'), '</th><th>', bsrbe_t('actor'), '</th></tr></thead><tbody>';
	if (!$context['bsrbe_audit'])
		echo '<tr class="windowbg"><td colspan="5">', bsrbe_t('none'), '</td></tr>';
	foreach ($context['bsrbe_audit'] as $a)
	{
		$actor = (int) $a['id_actor'] === 0 ? bsrbe_t('system') : '<a href="' . bsrbe_h($scripturl . '?action=profile;u=' . (int) $a['id_actor']) . '">' . (isset($a['real_name']) ? bsrbe_h(html_entity_decode($a['real_name'], ENT_QUOTES, 'UTF-8')) : '#' . (int) $a['id_actor']) . '</a>';
		echo '<tr class="windowbg"><td>', timeformat((int) $a['created_at']), '</td><td><code>', bsrbe_h($a['event']), '</code></td><td>', bsrbe_h($a['details']), '</td><td>', (int) $a['id_submission'] ?: '', '</td><td>', $actor, '</td></tr>';
	}
	echo '</tbody></table>', bsrbe_pages($context['bsrbe_url'] . ';view=audit', count($context['bsrbe_audit']));
}

function bsrbe_auth_badges(array $a)
{
	$out = '';
	foreach (array('spf', 'dkim') as $k)
		$out .= '<span class="bsrbe-badge bsrbe-' . ($a[$k] === 'pass' ? 'good' : ($a[$k] === 'none' ? 'unknown' : 'bad')) . '">' . strtoupper($k) . ' ' . bsrbe_h($a[$k]) . '</span> ';
	if ($a['spam'] !== 'none')
		$out .= '<span class="bsrbe-badge bsrbe-' . ($a['spam'] === 'no' ? 'good' : 'bad') . '">' . bsrbe_t('spam') . ' ' . bsrbe_h($a['spam']) . '</span>';
	return $out;
}

function template_bsrbe_queue()
{
	global $context, $txt, $scripturl;
	$base = $context['bsrbe_url'] . ($context['bsrbe_is_admin'] ? ';view=queue' : '');
	echo '<div class="bsrbe-tabs bsrbe-status">';
	foreach (array_merge(array_keys($context['bsrbe_counts']), array('all')) as $s)
		echo '<a class="', $context['bsrbe_status'] === $s ? 'active' : '', '" href="', bsrbe_h($base . ';status=' . $s), '">', bsrbe_t($s === 'all' ? 'all' : 'status_' . $s), $s !== 'all' ? ' (' . (int) $context['bsrbe_counts'][$s] . ')' : '', '</a> ';
	echo '</div><p class="noticebox">', bsrbe_t('security'), '</p>';
	if ($context['bsrbe_counts']['publishing'] > 0)
		echo '<p class="errorbox">', bsrbe_t('recovery_help'), '</p>';

	$pending = array_filter($context['bsrbe_submissions'], function ($r) { return $r['status'] === 'pending'; });
	if ($pending)
		echo bsrbe_form_open('bulk_reject', array(), 'bsrbe_bulk'), '</form>';
	echo '<table class="table_grid bsrbe-table"><thead><tr class="title_bar"><th></th><th>', bsrbe_t('id_member_topic'), '</th><th>', bsrbe_t('content'), '</th><th>', bsrbe_t('state'), '</th><th>', bsrbe_t('review'), '</th></tr></thead><tbody>';
	if (!$context['bsrbe_submissions'])
		echo '<tr class="windowbg"><td colspan="5">', bsrbe_t('none'), '</td></tr>';
	foreach ($context['bsrbe_submissions'] as $r)
	{
		$id = (int) $r['id_submission'];
		echo '<tr class="windowbg"><td>', $r['status'] === 'pending' ? '<input type="checkbox" form="bsrbe_bulk" name="ids[]" value="' . $id . '" aria-label="#' . $id . '">' : '', '</td>',
			'<td>#', $id, '<br>', bsrbe_links($r), '<br><span class="smalltext">', timeformat((int) $r['created_at']), ' &middot; ', bsrbe_t('origin_' . ($r['origin'] === 'auto' ? 'auto' : 'manual')), '</span><br>', bsrbe_auth_badges($r['auth_parts']), '</td>',
			'<td><strong>', bsrbe_h($r['subject']), '</strong>';
		if ($r['status'] === 'pending')
			echo '<textarea class="bsrbe-body" form="bsrbe_pub_', $id, '" name="body" rows="6">', bsrbe_h($r['body']), '</textarea><span class="smalltext">', bsrbe_t('edit_help'), '</span>';
		elseif ($r['body'] === '')
			echo '<p class="bsrbe-dim">', bsrbe_t('body_purged'), '</p>';
		else
			echo '<pre class="bsrbe-pre">', bsrbe_h($r['body']), '</pre>';
		echo '</td><td><span class="bsrbe-state bsrbe-', bsrbe_h($r['status']), '">', bsrbe_h($txt['bsrbe_status_' . $r['status']] ?? $r['status']), '</span>';
		if (!empty($r['id_message']))
			echo '<br><a href="', bsrbe_h($scripturl . '?msg=' . (int) $r['id_message']), '">', bsrbe_t('message_id'), ' ', (int) $r['id_message'], '</a>';
		if ((int) $r['reviewed_at'] > 0)
			echo '<br><span class="smalltext">', isset($r['reviewer_name']) ? bsrbe_h(html_entity_decode($r['reviewer_name'], ENT_QUOTES, 'UTF-8')) : bsrbe_t('system'), ', ', timeformat((int) $r['reviewed_at']), '</span>';
		if ($r['note'] !== '')
			echo '<br><span class="smalltext">', bsrbe_h($r['note']), '</span>';
		echo '</td><td>';
		if ($r['status'] === 'pending')
			echo bsrbe_form_open('approve', array('submission' => $id), 'bsrbe_pub_' . $id),
				'<label class="bsrbe-block"><input type="checkbox" name="confirm_sender_risk" value="1" required> ', bsrbe_t('verify_sender'), '</label>', bsrbe_button('publish'), '</form>',
				bsrbe_form_open('reject', array('submission' => $id)),
				'<input name="reason" maxlength="200" placeholder="', bsrbe_t('reason_optional'), '" class="bsrbe-reason"> ', bsrbe_button('reject'), '</form>';
		elseif ($r['status'] === 'publishing' && $context['bsrbe_is_admin'])
			foreach (array('mark_published', 'mark_failed') as $action)
				echo bsrbe_form_open($action, array('submission' => $id)),
					$action === 'mark_published' ? '<label>' . bsrbe_t('message_id') . ' <input type="number" min="1" name="message" required></label> ' : '',
					'<label class="bsrbe-block"><input type="checkbox" name="confirm_recovery" value="1" required> ', bsrbe_t('confirm_recovery'), '</label>', bsrbe_button($action), '</form>';
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	if ($pending)
		echo '<div class="bsrbe-row"><input form="bsrbe_bulk" name="reason" maxlength="200" placeholder="', bsrbe_t('reason_optional'), '" class="bsrbe-reason"> <button class="button" type="submit" form="bsrbe_bulk">', bsrbe_t('bulk_reject'), '</button></div>';
	echo bsrbe_pages($base . ';status=' . $context['bsrbe_status'], count($context['bsrbe_submissions']));
}

/** Profile › Modify Profile › Reply by Email */
function template_bsrbe_profile()
{
	global $context, $scripturl, $txt;
	echo '<div class="cat_bar"><h3 class="catbg">', bsrbe_t('name'), '</h3></div><div class="roundframe bsrbe">';
	if ($context['bsrbe_notice'] !== '')
		echo '<p class="infobox">', bsrbe_h($context['bsrbe_notice']), '</p>';
	echo '<p>', bsrbe_t('profile_intro'), '</p><table class="table_grid bsrbe-table"><thead><tr class="title_bar"><th>', bsrbe_t('topic'), '</th><th>', bsrbe_t('origin'), '</th><th>', bsrbe_t('usage'), '</th><th>', bsrbe_t('expires'), '</th><th></th></tr></thead><tbody>';
	if (!$context['bsrbe_routes'])
		echo '<tr class="windowbg"><td colspan="5">', bsrbe_t('profile_none'), '</td></tr>';
	foreach ($context['bsrbe_routes'] as $r)
		echo '<tr class="windowbg"><td><a href="', bsrbe_h($scripturl . '?topic=' . (int) $r['id_topic'] . '.0'), '">', isset($r['topic_subject']) ? bsrbe_h(html_entity_decode($r['topic_subject'], ENT_QUOTES, 'UTF-8')) : bsrbe_t('deleted_topic'), '</a></td>',
			'<td>', bsrbe_t('origin_' . ($r['origin'] === 'auto' ? 'auto' : 'manual')), '</td><td>', (int) $r['uses'], (int) $r['last_used'] ? '<br><span class="smalltext">' . timeformat((int) $r['last_used']) . '</span>' : '', '</td>',
			'<td>', timeformat((int) $r['expires_at']), '</td><td>', bsrbe_form_open('revoke', array('route' => (int) $r['id_route'])), bsrbe_button('revoke', 'bsrbe-small'), '</form></td></tr>';
	echo '</tbody></table>';
	if (count($context['bsrbe_routes']) > 1)
		echo '<div class="bsrbe-row">', bsrbe_form_open('revoke_all'), bsrbe_button('revoke_all_mine'), '</form></div>';
	if (!empty($context['bsrbe_cfg']['auto']))
		echo '<h4 class="bsrbe-h">', bsrbe_t('optout_title'), '</h4>', bsrbe_form_open('optout'),
			'<label><input type="checkbox" name="optout" value="1"', $context['bsrbe_optout'] ? ' checked' : '', '> ', bsrbe_t('optout_label'), '</label><br><span class="smalltext">', bsrbe_t('optout_help'), '</span><p>', bsrbe_button('save_pref'), '</p></form>';
	if ($context['bsrbe_recent'])
	{
		echo '<h4 class="bsrbe-h">', bsrbe_t('recent_title'), '</h4><table class="table_grid bsrbe-table"><thead><tr class="title_bar"><th>', bsrbe_t('topic'), '</th><th>', bsrbe_t('received'), '</th><th>', bsrbe_t('state'), '</th></tr></thead><tbody>';
		foreach ($context['bsrbe_recent'] as $s)
			echo '<tr class="windowbg"><td><a href="', bsrbe_h($scripturl . '?topic=' . (int) $s['id_topic'] . '.0'), '">', isset($s['topic_subject']) ? bsrbe_h(html_entity_decode($s['topic_subject'], ENT_QUOTES, 'UTF-8')) : bsrbe_t('deleted_topic'), '</a></td>',
				'<td>', timeformat((int) $s['created_at']), '</td><td><span class="bsrbe-state bsrbe-', bsrbe_h($s['status']), '">', bsrbe_h($txt['bsrbe_status_' . $s['status']] ?? $s['status']), '</span>',
				!empty($s['id_message']) ? ' &middot; <a href="' . bsrbe_h($scripturl . '?msg=' . (int) $s['id_message']) . '">' . bsrbe_t('view_post') . '</a>' : '',
				$s['status'] === 'rejected' && $s['note'] !== '' ? '<br><span class="smalltext">' . bsrbe_h($s['note']) . '</span>' : '', '</td></tr>';
		echo '</tbody></table>';
	}
	echo '</div>';
}
