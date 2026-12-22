<?php
/**
 * Reply by Email 1.2.0 - BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

/** What somebody typed or sent. */
function bsrbe_h($v)
{
	return htmlspecialchars(BSRBE_emoji($v), ENT_QUOTES, 'UTF-8');
}

function bsrbe_t($k)
{
	global $txt;
	return $txt['bsrbe_' . $k] ?? $k;
}

function bsrbe_form_open($action, array $hidden = array(), $id = '', $class = '')
{
	global $context;
	$out = '<form method="post" action="' . $context['bsrbe_url'] . '" accept-charset="UTF-8"' . ($id !== '' ? ' id="' . $id . '"' : '') . ($class !== '' ? ' class="' . $class . '"' : '') . '>'
		. '<input type="hidden" name="' . $context['session_var'] . '" value="' . $context['session_id'] . '"><input type="hidden" name="bsrbe_do" value="' . $action . '">';
	foreach ($hidden as $k => $v)
		$out .= '<input type="hidden" name="' . $k . '" value="' . (int) $v . '">';
	return $out;
}

function bsrbe_button($key, $class = '')
{
	return '<button class="button' . ($class !== '' ? ' ' . $class : '') . '" type="submit">' . bsrbe_t($key) . '</button>';
}

/** Names and subjects are kept escaped. */
function bsrbe_member_link($r)
{
	global $scripturl;
	return isset($r['real_name']) ? '<a href="' . $scripturl . '?action=profile;u=' . (int) $r['id_member'] . '">' . $r['real_name'] . '</a>' : bsrbe_t('deleted_member');
}

function bsrbe_topic_link($r)
{
	global $scripturl;
	return isset($r['topic_subject']) ? '<a href="' . $scripturl . '?topic=' . (int) $r['id_topic'] . '.new#new">' . $r['topic_subject'] . '</a>' : bsrbe_t('deleted_topic');
}

function bsrbe_page_links($base, $count)
{
	global $context;
	$per = (int) $context['bsrbe_per_page'];
	if (!$context['bsrbe_start'] && $count < $per)
		return '';
	return '<div class="bsrbe-bar">' . ($context['bsrbe_start'] ? '<a class="button" href="' . $base . ';start=' . max(0, $context['bsrbe_start'] - $per) . '">' . bsrbe_t('previous') . '</a>' : '')
		. ($count === $per ? '<a class="button" href="' . $base . ';start=' . ($context['bsrbe_start'] + $per) . '">' . bsrbe_t('next') . '</a>' : '') . '</div>';
}

function bsrbe_notice()
{
	global $context;
	if ($context['bsrbe_notice'] !== '')
		echo '<div class="', $context['bsrbe_good'] ? 'infobox' : 'errorbox', '" role="status">', bsrbe_h($context['bsrbe_notice']), '</div>';
	if ($context['bsrbe_address'] !== '')
		echo '<div class="infobox">', bsrbe_t('copy_address'), '<br><code class="bsrbe-address">', bsrbe_h($context['bsrbe_address']), '</code></div>';
}

function bsrbe_table($heads)
{
	echo '<table class="table_grid bsrbe-table"><thead><tr class="title_bar">';
	foreach ($heads as $head)
		echo '<th scope="col">', $head === '' ? '' : bsrbe_t($head), '</th>';
	echo '</tr></thead><tbody>';
}

function template_bsrbe_main()
{
	global $context;
	echo '<div class="cat_bar"><h3 class="catbg">', bsrbe_t($context['bsrbe_is_admin'] ? 'name' : 'mod_label'), '</h3></div>';
	if ($context['bsrbe_is_admin'])
	{
		echo '<div class="bsrbe-bar">';
		foreach (array('queue', 'routes', 'audit', 'settings') as $view)
			echo '<a class="button', $context['bsrbe_view'] === $view ? ' active' : '', '" href="', $context['bsrbe_url'], ';view=', $view, '">', bsrbe_t('view_' . $view), '</a>';
		echo '</div>';
	}
	bsrbe_notice();
	('template_bsrbe_' . $context['bsrbe_view'])();
}

function template_bsrbe_settings()
{
	global $context, $boardurl, $boarddir;
	$c = $context['bsrbe_config'];
	$label = function ($name, $help = '') {
		return '<dt><label for="bsrbe_' . $name . '">' . bsrbe_t('set_' . $name) . '</label>' . ($help !== '' ? '<br><span class="smalltext">' . bsrbe_t($help) . '</span>' : '') . '</dt>';
	};
	$check = function ($name, $help = '') use ($c, $label) {
		return $label($name, $help) . '<dd><input type="checkbox" id="bsrbe_' . $name . '" name="' . $name . '" value="1"' . ($c[$name] ? ' checked' : '') . '></dd>';
	};
	$number = function ($name, $min, $max) use ($c, $label) {
		return $label($name) . '<dd><input type="number" id="bsrbe_' . $name . '" name="' . $name . '" value="' . (int) $c[$name] . '" min="' . $min . '" max="' . $max . '" required></dd>';
	};
	$choice = function ($name, $options, $value, $help = '') use ($label) {
		$out = $label($name, $help) . '<dd><select id="bsrbe_' . $name . '" name="' . $name . '">';
		foreach ($options as $key => $text)
			$out .= '<option value="' . $key . '"' . ((string) $key === (string) $value ? ' selected' : '') . '>' . bsrbe_t($text) . '</option>';
		return $out . '</select></dd>';
	};
	$last = $context['bsrbe_last'];
	echo '<div class="roundframe bsrbe"><p><strong>', bsrbe_t(BSRBE_ready($c + array('signing_key' => $context['bsrbe_has_key'] ? str_repeat('x', 32) : '')) ? 'ready' : 'not_ready'), '</strong> ',
		(int) $last[0] ? bsrbe_t('last') . ': ' . timeformat((int) $last[0]) . ', ' . bsrbe_h($last[1] ?? '') . '.' : bsrbe_t('last_never'), '</p>',
		bsrbe_form_open('settings'), '<h4>', bsrbe_t('section_mailgun'), '</h4><dl class="settings">',
		$check('enabled'),
		$choice('source', array('mailgun' => 'source_mailgun', 'pipe' => 'source_pipe'), $c['source']),
		'<dt><label for="bsrbe_domain">', bsrbe_t('domain'), '</label></dt><dd><input type="text" id="bsrbe_domain" name="domain" value="', bsrbe_h($c['domain']), '" placeholder="reply.example.com"></dd>',
		$label('local', 'help_local'), '<dd><input type="text" id="bsrbe_local" name="local" value="', bsrbe_h($c['local']), '" maxlength="15" required></dd></dl>',
		'<div data-source="mailgun"><p>', bsrbe_t('help_mailgun'), '<br><code class="bsrbe-address">', $boardurl, '/bs-reply-inbound.php</code></p><dl class="settings"><dt><label for="bsrbe_key">', bsrbe_t('key'), '</label><br><span class="smalltext">', bsrbe_t($context['bsrbe_has_key'] ? 'key_stored' : 'key_missing'), '</span></dt>',
		'<dd><input type="password" id="bsrbe_key" name="signing_key" autocomplete="new-password"', $context['bsrbe_has_key'] ? ' placeholder="' . bsrbe_t('retain_key') . '"' : '', '></dd></dl></div>',
		'<div data-source="pipe"><p>', bsrbe_t('help_pipe'), '<br><code class="bsrbe-address">|', PHP_BINDIR, '/php -q ', bsrbe_h($boarddir), '/bs-reply-inbound.php</code></p><dl class="settings">',
		$label('authserv', 'help_authserv'), '<dd><input type="text" id="bsrbe_authserv" name="authserv" value="', bsrbe_h($c['authserv']), '" placeholder="mail.example.com"></dd></dl></div>',
		'<h4>', bsrbe_t('section_auto'), '</h4><dl class="settings">', $check('auto', 'help_auto'), $choice('boards', array(0 => 'boards_0', 1 => 'boards_1'), $c['boards'], 'help_boards'), $number('lifetime', 1, 365), $number('rate', 1, 200), '</dl>',
		'<h4>', bsrbe_t('section_checks'), '</h4><dl class="settings">', $check('reject_spam'), $check('reject_autoreply'), $check('require_auth'),
		'<dt>', bsrbe_t('set_autopublish_groups'), '<br><span class="smalltext">', bsrbe_t('set_autopublish_help'), '</span></dt><dd>';
	foreach ($context['bsrbe_groups'] as $g)
		echo '<label class="bsrbe-group"><input type="checkbox" name="autopublish_groups[]" value="', (int) $g['id_group'], '"', in_array((int) $g['id_group'], $c['autopublish_groups'], true) ? ' checked' : '', '> ', $g['group_name'], '</label> ';
	echo '</dd></dl><h4>', bsrbe_t('section_publish'), '</h4><dl class="settings">', $check('count_posts'), $check('notify'), $number('retention', 0, 3650), '</dl>',
		'<h4>', bsrbe_t('section_people'), '</h4><dl class="settings">', $check('alert_staff'), $check('alert'), $check('tell', 'help_tell'), '</dl>', bsrbe_button('save', 'active'), '</form></div>',
		'<script>(function () { var s = document.getElementById("bsrbe_source"); function show() { document.querySelectorAll("[data-source]").forEach(function (e) { e.hidden = e.dataset.source !== s.value; }); } s.addEventListener("change", show); show(); })();</script>';
}

function template_bsrbe_routes()
{
	global $context;
	echo '<div class="roundframe bsrbe"><h4>', bsrbe_t('create_title'), '</h4><p class="smalltext">', bsrbe_t('route_help'), '</p>', bsrbe_form_open('newroute', array(), '', 'bsrbe-bar'),
		'<input type="text" name="member" required placeholder="', bsrbe_t('member_input'), '" aria-label="', bsrbe_t('member_input'), '"><input type="text" name="for_topic" required placeholder="', bsrbe_t('topic_input'), '" aria-label="', bsrbe_t('topic_input'), '">',
		bsrbe_button('create', 'active'), '</form></div>';
	$all = $context['bsrbe_show_all'];
	bsrbe_table(array('member_input_short', 'topic', 'origin', 'usage', 'expires', 'state'));
	if (!$context['bsrbe_routes'])
		echo '<tr class="windowbg"><td colspan="6">', bsrbe_t('none'), '</td></tr>';
	foreach ($context['bsrbe_routes'] as $r)
	{
		$live = (int) $r['active'] === 1 && (int) $r['expires_at'] > time();
		echo '<tr class="windowbg"><td>', bsrbe_member_link($r), '<br><span class="smalltext">', bsrbe_h($r['sender_email']), '</span></td><td>', bsrbe_topic_link($r), '</td>';
		bsrbe_route_cells($r);
		echo '<td>', $live ? bsrbe_form_open('revoke', array('route' => $r['id_route'])) . bsrbe_button('revoke') . '</form>' : bsrbe_t((int) $r['active'] === 1 ? 'expired' : 'revoked'), '</td></tr>';
	}
	echo '</tbody></table>', bsrbe_page_links($context['bsrbe_url'] . ';view=routes' . ($all ? ';all=1' : ''), count($context['bsrbe_routes'])),
		'<p><a href="', $context['bsrbe_url'], ';view=routes', $all ? '' : ';all=1', '">', bsrbe_t($all ? 'show_live' : 'show_all'), '</a></p>',
		'<div class="roundframe bsrbe"><h4>', bsrbe_t('bulk_revoke'), '</h4>',
		bsrbe_form_open('revoke_member', array(), '', 'bsrbe-bar'), '<input type="text" name="member" required placeholder="', bsrbe_t('member_input'), '" aria-label="', bsrbe_t('member_input'), '">', bsrbe_button('revoke_member'), '</form>',
		bsrbe_form_open('revoke_auto', array(), '', 'bsrbe-bar'), '<label><input type="checkbox" required> ', bsrbe_t('confirm_revoke_auto'), '</label>', bsrbe_button('revoke_auto'), '</form></div>';
}

function bsrbe_route_cells($r)
{
	echo '<td data-label="', bsrbe_t('origin'), '">', bsrbe_t('origin_' . ($r['origin'] === 'auto' ? 'auto' : 'manual')), '</td>',
		'<td data-label="', bsrbe_t('usage'), '">', (int) $r['uses'], (int) $r['last_used'] ? ' <span class="smalltext">(' . timeformat((int) $r['last_used']) . ')</span>' : '', '</td><td data-label="', bsrbe_t('expires'), '">', timeformat((int) $r['expires_at']), '</td>';
}

function template_bsrbe_audit()
{
	global $context, $txt;
	bsrbe_table(array('time', 'event', 'details', 'actor'));
	if (!$context['bsrbe_audit'])
		echo '<tr class="windowbg"><td colspan="4">', bsrbe_t('none'), '</td></tr>';
	foreach ($context['bsrbe_audit'] as $a)
		echo '<tr class="windowbg"><td>', timeformat((int) $a['created_at']), '</td><td><strong>', $txt['bsrbe_event_' . $a['event']] ?? bsrbe_h($a['event']), '</strong>', (int) $a['id_submission'] ? ' #' . (int) $a['id_submission'] : '', '</td>',
			'<td>', isset($txt[$a['details']]) ? $txt[$a['details']] : bsrbe_h($a['details']), '</td><td>', (int) $a['id_actor'] ? bsrbe_member_link(array('id_member' => $a['id_actor'], 'real_name' => $a['real_name'])) : bsrbe_t('system'), '</td></tr>';
	echo '</tbody></table>', bsrbe_page_links($context['bsrbe_url'] . ';view=audit', count($context['bsrbe_audit']));
}

function bsrbe_auth_badges(array $a)
{
	$out = '';
	foreach (array('spf', 'dkim', 'dmarc') as $k)
		if (isset($a[$k]))
			$out .= '<span class="bsrbe-badge bsrbe-' . ($a[$k] === 'pass' ? 'good' : ($a[$k] === 'none' ? 'unknown' : 'bad')) . '">' . ($a[$k] === 'pass' ? '✓ ' : ($a[$k] === 'none' ? '? ' : '✗ ')) . strtoupper($k) . '</span> ';
	if ($a['spam'] === 'yes')
		$out .= '<span class="bsrbe-badge bsrbe-bad">✗ ' . bsrbe_t('spam') . '</span>';
	return $out;
}

function template_bsrbe_queue()
{
	global $context, $scripturl;
	$base = $context['bsrbe_url'] . ($context['bsrbe_is_admin'] ? ';view=queue' : '');
	echo '<div class="bsrbe-bar">';
	foreach (array_merge(array_keys($context['bsrbe_counts']), array('all')) as $s)
		if ($s === 'all' || $s === 'pending' || $context['bsrbe_counts'][$s] || $context['bsrbe_status'] === $s)
			echo '<a class="button', $context['bsrbe_status'] === $s ? ' active' : '', '" href="', $base, ';status=', $s, '">', bsrbe_t($s === 'all' ? 'all' : 'status_' . $s), $s !== 'all' ? ' (' . comma_format($context['bsrbe_counts'][$s]) . ')' : '', '</a>';
	echo '</div>';
	if ($context['bsrbe_counts']['publishing'] > 0)
		echo '<div class="errorbox">', bsrbe_t('recovery_help'), '</div>';
	if (!$context['bsrbe_submissions'])
		echo '<p class="windowbg">', bsrbe_t('none'), '</p>';
	$pending = false;
	foreach ($context['bsrbe_submissions'] as $r)
	{
		$id = (int) $r['id_submission'];
		$waits = $r['status'] === 'pending';
		$pending = $pending || $waits;
		$safe = BSRBE_auth_trusted($r['auth_parts']);
		echo '<div class="windowbg bsrbe bsrbe-reply"><div class="bsrbe-bar">', $waits ? '<input type="checkbox" form="bsrbe_bulk" name="ids[]" value="' . $id . '" aria-label="' . sprintf(bsrbe_t('select'), $id) . '">' : '',
			'<span class="bsrbe-grow"><strong>', bsrbe_member_link($r), '</strong> &rarr; <strong>', bsrbe_topic_link($r), '</strong><br><span class="smalltext">', timeformat((int) $r['created_at']), '</span> ', bsrbe_auth_badges($r['auth_parts']),
			(int) $r['attachments'] ? ' <span class="bsrbe-badge">📎 ' . sprintf(bsrbe_t((int) $r['attachments'] === 1 ? 'left_out_1' : 'left_out'), (int) $r['attachments']) . '</span>' : '', '</span>';
		if (!$waits)
			echo '<span class="bsrbe-badge bsrbe-', $r['status'] === 'published' ? 'good' : 'bad', '">', bsrbe_t('status_' . $r['status']), '</span>';
		echo '</div>';
		if ($waits)
			echo bsrbe_form_open('approve', array('submission' => $id)),
				'<textarea class="bsrbe-body" name="body" rows="', min(14, max(3, 1 + substr_count($r['body'], "\n") + (int) (strlen($r['body']) / 110))), '" aria-label="', bsrbe_t('edit_help'), '">', bsrbe_h($r['body']), '</textarea><div class="bsrbe-bar">',
				// Nothing to confirm when the sender checks out.
				$safe ? '' : '<label><input type="checkbox" name="confirm_sender_risk" value="1" required> ' . bsrbe_t('verify_sender') . '</label>', bsrbe_button('publish', 'active'), '</div></form>',
				bsrbe_form_open('reject', array('submission' => $id), '', 'bsrbe-bar bsrbe-no'), '<input type="text" name="reason" maxlength="200" placeholder="', bsrbe_t('reason_optional'), '" aria-label="', bsrbe_t('reason_optional'), '">', bsrbe_button('reject'), '</form>';
		else
		{
			echo $r['body'] === '' ? '<p class="smalltext">' . bsrbe_t('body_purged') . '</p>' : '<div class="bsrbe-text">' . bsrbe_h($r['body']) . '</div>', '<p class="smalltext">';
			if ((int) $r['reviewed_at'] > 0)
				echo timeformat((int) $r['reviewed_at']), ', ', $r['reviewer_name'] ?? bsrbe_t('system');
			if (!empty($r['id_message']))
				echo ' &middot; <a href="', $scripturl, '?msg=', (int) $r['id_message'], '">', bsrbe_t('view_post'), '</a>';
			echo $r['note'] !== '' ? '<br>' . bsrbe_h($r['note']) : '', '</p>';
			if ($r['status'] === 'publishing' && $context['bsrbe_is_admin'])
				foreach (array('mark_published', 'mark_failed') as $action)
					echo bsrbe_form_open($action, array('submission' => $id), '', 'bsrbe-bar'), '<label><input type="checkbox" name="confirm_recovery" value="1" required> ', bsrbe_t('confirm_recovery'), '</label>',
						$action === 'mark_published' ? '<label>' . bsrbe_t('message_id') . ' <input type="number" min="1" name="message" required></label>' : '', bsrbe_button($action), '</form>';
		}
		echo '</div>';
	}
	if ($pending)
		echo '<div class="roundframe bsrbe"><form method="post" action="', $context['bsrbe_url'], '" id="bsrbe_bulk" class="bsrbe-bar"><input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">',
			'<button class="button" type="submit" name="bsrbe_do" value="bulk_approve">', bsrbe_t('bulk_approve'), '</button><button class="button" type="submit" name="bsrbe_do" value="bulk_reject">', bsrbe_t('bulk_reject'), '</button>',
			'<input type="text" name="reason" maxlength="200" placeholder="', bsrbe_t('reason_optional'), '" aria-label="', bsrbe_t('reason_optional'), '"></form><p class="smalltext">', bsrbe_t('help_bulk'), ' ', bsrbe_t('security'), '</p></div>';
	echo bsrbe_page_links($base . ';status=' . $context['bsrbe_status'], count($context['bsrbe_submissions']));
}

/** Profile › Modify Profile › Reply by Email */
function template_bsrbe_profile()
{
	global $context, $scripturl;
	echo '<div class="cat_bar"><h3 class="catbg">', bsrbe_t('name'), '</h3></div>';
	bsrbe_notice();
	echo '<div class="roundframe bsrbe"><p>', bsrbe_t($context['bsrbe_routes'] ? 'profile_intro' : 'profile_none'), '</p>';
	if (!empty($context['bsrbe_cfg']['auto']))
		echo bsrbe_form_open('optout'), '<label><input type="checkbox" name="optout" value="1"', $context['bsrbe_optout'] ? ' checked' : '', '> ', bsrbe_t('optout_label'), '</label><br><span class="smalltext">', bsrbe_t('optout_help'), '</span><p>', bsrbe_button('save_pref'), '</p></form>';
	echo '</div>';
	if ($context['bsrbe_routes'])
	{
		bsrbe_table(array('topic', 'origin', 'usage', 'expires', ''));
		foreach ($context['bsrbe_routes'] as $r)
		{
			echo '<tr class="windowbg"><td>', bsrbe_topic_link($r), '</td>';
			bsrbe_route_cells($r);
			echo '<td>', bsrbe_form_open('revoke', array('route' => $r['id_route'])), bsrbe_button('revoke'), '</form></td></tr>';
		}
		echo '</tbody></table>';
		if (count($context['bsrbe_routes']) > 1)
			echo bsrbe_form_open('revoke_all', array(), '', 'bsrbe-bar'), bsrbe_button('revoke_all_mine'), '</form>';
	}
	if ($context['bsrbe_recent'])
	{
		echo '<div class="title_bar"><h3 class="titlebg">', bsrbe_t('recent_title'), '</h3></div>';
		bsrbe_table(array('topic', 'received', 'state'));
		foreach ($context['bsrbe_recent'] as $s)
			echo '<tr class="windowbg"><td>', bsrbe_topic_link($s), '</td><td data-label="', bsrbe_t('received'), '">', timeformat((int) $s['created_at']), '</td><td><strong>', bsrbe_t('status_' . $s['status']), '</strong>',
				!empty($s['id_message']) ? ' &middot; <a href="' . $scripturl . '?msg=' . (int) $s['id_message'] . '">' . bsrbe_t('view_post') . '</a>' : '',
				$s['status'] === 'rejected' && $s['note'] !== '' ? '<br><span class="smalltext">' . bsrbe_h($s['note']) . '</span>' : '', '</td></tr>';
		echo '</tbody></table>';
	}
}
