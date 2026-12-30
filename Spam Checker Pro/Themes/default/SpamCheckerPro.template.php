<?php

/**
 * Spam Checker Pro: templates.
 *
 * @package SpamCheckerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.1
 */

function template_scp_notice_above()
{
	global $txt;

	echo '
	<div class="infobox" role="status">', $txt['scp_post_held'], '</div>';
}

function template_scp_notice_below()
{
}

/** Puts the hidden box inside whatever sign-up form the theme has. */
function template_scp_trap_above()
{
	ob_start();
}

function template_scp_trap_below()
{
	global $txt;

	$box = '
			<div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" aria-hidden="true"><label>' . $txt['scp_trap_label'] . ' <input type="text" name="' . SpamCheckerPro::trapName() . '" value="" tabindex="-1" autocomplete="off"></label></div>';
	echo preg_replace_callback('~<form\b[^>]*action=signup2[^>]*>~i', function ($m) use ($box)
	{
		return $m[0] . $box;
	}, ob_get_clean(), 1);
}

function template_scp_hidden($name)
{
	global $context;

	echo '
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		<input type="hidden" name="', $context['scp-' . $name . '_token_var'], '" value="', $context['scp-' . $name . '_token'], '">';
}

function template_scp_score($score, $label = true)
{
	global $txt;

	echo '<span class="scp_score scp_', $score >= 75 ? 'high' : ($score >= 40 ? 'mid' : 'low'), '">', $score, '%</span>', $label ? ' <span class="smalltext">' . $txt['scp_score'] . '</span>' : '';
}

/** What each service said. */
function template_scp_found(array $found)
{
	global $txt;

	echo '
		<ul class="scp_found">';
	foreach ($found as $id => $f)
	{
		if (isset($f['error']))
			$text = '<em>' . $txt['scp_no_answer'] . '</em>';
		else
		{
			$text = implode('; ', array_filter(array_map('SpamCheckerCore::why', isset($f['why']) ? $f['why'] : array())));
			$text = $text === '' ? $txt['scp_nothing'] : $text;
		}
		echo '
			<li><strong>', $txt['scp_service_' . $id], '</strong>', isset($f['risk']) ? ' ' . $f['risk'] . '%' : '', ': ', $text, '</li>';
	}
	if (!$found)
		echo '
			<li>', $txt['scp_nobody'], '</li>';
	echo '
		</ul>';
}

function template_scp_who(array $r)
{
	global $txt, $scripturl;

	$name = $r['name'] !== '' || $r['id_member'] ? ($r['id_member'] && $r['is_activated'] !== null ? '<a href="' . $scripturl . '?action=profile;u=' . $r['id_member'] . '">' . $r['real_name'] . '</a>' : $r['name']) : $txt['scp_anonymous'];
	echo '<strong>', $name, '</strong>', $r['email'] !== '' ? ' &middot; <span class="scp_wrap">' . $r['email'] . '</span>' : '', $r['ip'] !== '' ? ' &middot; <a href="' . $scripturl . '?action=moderate;area=spamchecker;sa=log;q=' . urlencode($r['ip']) . '">' . $r['ip'] . '</a>' : '';
}

function template_scp_done()
{
	global $context;

	if ($context['scp_done'] !== '')
		echo '
	<div class="infobox">', $context['scp_done'], '</div>';
}

function template_scp_queue()
{
	global $context, $txt;

	template_scp_done();

	if (!$context['scp_rows'])
	{
		echo '
	<div class="windowbg">', $txt['scp_queue_empty'], '</div>';
		return;
	}

	echo '
	<form action="', $context['scp_url'], '" method="post" accept-charset="', $context['character_set'], '">';

	foreach ($context['scp_rows'] as $id => $r)
	{
		echo '
		<div class="windowbg scp_item">
			<p><input type="checkbox" name="pick[]" value="', $id, '" aria-label="', $txt['scp_pick'], '"> ', template_scp_score($r['score']), ' &middot; ', $txt['scp_kind_' . $r['kind']], ' &middot; ', timeformat($r['log_time']), '</p>
			<p>', template_scp_who($r), '</p>';
		if ($r['title'] !== '' || $r['excerpt'] !== '')
			echo '
			<blockquote class="scp_text">', $r['title'] !== '' ? '<strong>' . ($r['href'] !== '' ? '<a href="' . $r['href'] . '">' . $r['title'] . '</a>' : $r['title']) . '</strong><br>' : '', $r['excerpt'], '</blockquote>';
		if ($r['action'] === 'flagged')
			echo '
			<p class="scp_warn">', $txt[$r['kind'] === 'scan' ? 'scp_existing' : 'scp_visible'], '</p>';
		template_scp_found($r['found']);

		$signup = $r['kind'] === 'signup';
		echo '
			<p class="scp_buttons">
				<button type="submit" class="button" name="act[', $id, ']" value="ok">', $txt[$r['kind'] === 'scan' ? 'scp_act_leave' : 'scp_act_ok'], '</button>';
		if (in_array('spam', $r['choices'], true))
			echo '
				<button type="submit" class="button you_sure" name="act[', $id, ']" value="spam" data-confirm="', $txt[$signup ? 'scp_sure_signup' : 'scp_sure_spam'], '">', $txt[$signup ? 'scp_act_signup' : 'scp_act_spam'], '</button>';
		if (in_array('account', $r['choices'], true))
			echo '
				<button type="submit" class="button you_sure" name="act[', $id, ']" value="account" data-confirm="', $txt['scp_sure_account'], '">', $txt['scp_act_account'], '</button>';
		echo '
			</p>', count($r['choices']) === 1 ? '
			<p class="smalltext">' . $txt['scp_cant_delete'] . '</p>' : '', '
		</div>';
	}
	echo '
		<div class="windowbg scp_buttons">
			<label><input type="checkbox" onclick="invertAll(this, this.form, \'pick\');"> ', $txt['check_all'], '</label>
			<span>', $txt['scp_many'], '</span>
			<button type="submit" class="button" name="many" value="ok">', $txt['scp_act_ok'], '</button>
			<button type="submit" class="button you_sure" name="many" value="spam" data-confirm="', $txt['scp_sure_many'], '">', $txt['scp_act_spam'], '</button>
			<button type="submit" class="button you_sure" name="many" value="account" data-confirm="', $txt['scp_sure_many_account'], '">', $txt['scp_act_account'], '</button>
		</div>';
	template_scp_hidden('queue');
	echo '
	</form>
	<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
}

function template_scp_log()
{
	global $context, $txt, $scripturl;

	template_scp_done();

	$f = $context['scp_filter'];
	echo '
	<form class="windowbg scp_filter" action="', $scripturl, '" method="get">
		<input type="hidden" name="action" value="moderate">
		<input type="hidden" name="area" value="spamchecker">
		<input type="hidden" name="sa" value="log">
		<label>', $txt['scp_what'], ' <select name="kind"><option value="">', $txt['scp_all'], '</option>';
	foreach (SpamCheckerCore::kindsHere() as $k)
		echo '<option value="', $k, '"', $k === $f['kind'] ? ' selected' : '', '>', $txt['scp_kind_' . $k], '</option>';
	echo '</select></label>
		<label>', $txt['scp_result'], ' <select name="result"><option value="">', $txt['scp_all'], '</option>';
	foreach (array('passed', 'held', 'blocked', 'flagged') as $k)
		echo '<option value="', $k, '"', $k === $f['action'] ? ' selected' : '', '>', $txt['scp_action_' . $k], '</option>';
	echo '</select></label>
		<label>', $txt['scp_find'], ' <input type="search" name="q" value="', $f['q'], '" maxlength="80"></label>
		<button type="submit" class="button">', $txt['scp_go'], '</button>
	</form>';

	if (!$context['scp_rows'])
	{
		echo '
	<div class="windowbg">', $txt['scp_log_empty'], '</div>';
		return;
	}

	echo '
	<form action="', $context['scp_url'], '" method="post" accept-charset="', $context['character_set'], '">';
	foreach ($context['scp_rows'] as $id => $r)
	{
		echo '
		<details class="windowbg scp_item">
			<summary>', template_scp_score($r['score'], false), ' ', $r['status'] !== '' && $r['status'] !== 'open' ? $txt['scp_status_' . $r['status']] : $txt['scp_action_' . $r['action']], ' &middot; ', $txt['scp_kind_' . $r['kind']], ' &middot; ', $r['name'] !== '' ? $r['name'] : $txt['scp_anonymous'], ' &middot; <span class="smalltext">', timeformat($r['log_time']), '</span></summary>
			<p>', template_scp_who($r), '</p>';
		if ($r['title'] !== '' || $r['excerpt'] !== '')
			echo '
			<blockquote class="scp_text">', $r['title'] !== '' ? '<strong>' . ($r['href'] !== '' ? '<a href="' . $r['href'] . '">' . $r['title'] . '</a>' : $r['title']) . '</strong><br>' : '', $r['excerpt'], '</blockquote>';
		template_scp_found($r['found']);
		if ($r['id_staff'] && $r['staff_name'] !== null)
			echo '
			<p class="smalltext">', sprintf($txt['scp_by'], $r['staff_name'], timeformat($r['staff_time'])), '</p>';
		if ($r['action'] === 'blocked' && $r['email'] !== '')
			echo '
			<p><button type="submit" class="button" name="allow[', $id, ']" value="1">', $txt['scp_act_allow'], '</button></p>';
		if ($r['late'])
			echo '
			<p><button type="submit" class="button you_sure" name="late[', $id, ']" value="1" data-confirm="', $txt[$r['kind'] === 'post' ? 'scp_sure_spam' : 'scp_sure_late'], '">', $txt[$r['kind'] === 'post' ? 'scp_act_spam' : 'scp_act_late'], '</button></p>';
		echo '
		</details>';
	}
	template_scp_hidden('log');
	echo '
	</form>
	<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
}

function template_scp_check()
{
	global $context, $txt;

	if ($context['scp_result'] !== null)
	{
		echo '
	<div class="windowbg scp_item">
		<p>', template_scp_score($context['scp_result']['score']), '</p>';
		template_scp_found($context['scp_result']['found']);
		echo '
	</div>';
	}

	$v = $context['scp_values'];
	echo '
	<form class="windowbg" action="', $context['scp_url'], $context['scp_member'] ? ';u=' . $context['scp_member'] : '', '" method="post" accept-charset="', $context['character_set'], '">
		<dl class="settings">';
	foreach (array('name' => 'text', 'email' => 'text', 'ip' => 'text') as $k => $type)
		echo '
			<dt><label for="scp_', $k, '">', $txt['scp_field_' . $k], '</label></dt>
			<dd><input type="', $type, '" name="', $k, '" id="scp_', $k, '" value="', $v[$k], '" maxlength="255" autocomplete="off"></dd>';
	echo '
			<dt><label for="scp_text">', $txt['scp_field_text'], '</label></dt>
			<dd><textarea name="text" id="scp_text" rows="5">', $v['text'], '</textarea></dd>
		</dl>';
	template_scp_hidden('check');
	echo '
		<input type="submit" name="go" value="', $txt['scp_check_now'], '" class="button">
	</form>';
}

function template_scp_lists()
{
	global $context, $txt;

	if ($context['scp_error'] !== '')
		echo '
	<div class="errorbox" role="alert">', $context['scp_error'], '</div>';

	echo '
	<form class="windowbg scp_filter" action="', $context['scp_url'], '" method="post" accept-charset="', $context['character_set'], '">
		<select name="allowed" aria-label="', $txt['scp_result'], '"><option value="0">', $txt['scp_list_block'], '</option><option value="1">', $txt['scp_list_allow'], '</option></select>
		<select name="type" aria-label="', $txt['scp_what'], '">';
	foreach (array('email', 'domain', 'ip', 'name') as $k)
		echo '<option value="', $k, '">', $txt['scp_type_' . $k], '</option>';
	echo '</select>
		<input type="text" name="value" value="', $context['scp_typed'], '" maxlength="200" aria-label="', $txt['scp_value'], '" required>';
	template_scp_hidden('lists');
	echo '
		<button type="submit" name="add" value="1" class="button">', $txt['scp_add'], '</button>
	</form>';

	if (!$context['scp_items'])
	{
		echo '
	<div class="windowbg">', $txt['scp_list_empty'], '</div>';
		return;
	}

	echo '
	<form action="', $context['scp_url'], '" method="post" accept-charset="', $context['character_set'], '">
		<table class="table_grid">
			<thead><tr class="title_bar">
				<th scope="col" class="lefttext">', $txt['scp_result'], '</th>
				<th scope="col" class="lefttext">', $txt['scp_value'], '</th>
				<th scope="col" class="lefttext">', $txt['scp_added'], '</th>
				<th scope="col"></th>
			</tr></thead>
			<tbody>';
	foreach ($context['scp_items'] as $id => $row)
		echo '
				<tr class="windowbg">
					<td>', $txt[$row['allowed'] ? 'scp_list_allow' : 'scp_list_block'], '</td>
					<td class="scp_wrap">', $txt['scp_type_' . $row['type']], ': <strong>', $row['value'], '</strong></td>
					<td class="smalltext">', $row['real_name'] !== null ? $row['real_name'] . ', ' : '', timeformat($row['added']), '</td>
					<td><button type="submit" name="remove[', $id, ']" value="1" class="button">', $txt['scp_remove'], '</button></td>
				</tr>';
	echo '
			</tbody>
		</table>';
	template_scp_hidden('lists');
	echo '
	</form>';
}

function template_scp_services()
{
	global $context, $txt, $smcFunc;

	if ($context['scp_saved'] !== null)
	{
		list ($problem, $id, $error) = $context['scp_saved'];
		if ($problem !== '')
			echo '
	<div class="errorbox" role="alert">', $txt['scp_openssl'], '</div>';
		if ($id !== '')
			echo '
	<div class="', $error === '' ? 'infobox' : 'errorbox', '" role="status">', sprintf($txt[$error === '' ? 'scp_test_ok' : 'scp_test_bad'], $txt['scp_service_' . $id], $smcFunc['htmlspecialchars'](SpamCheckerCore::problem($error), ENT_QUOTES)), '</div>';
		elseif ($problem === '')
			echo '
	<div class="infobox">', $txt['settings_saved'], '</div>';
	}

	echo '
	<form action="', $context['scp_url'], '" method="post" accept-charset="', $context['character_set'], '">';
	foreach ($context['scp_services'] as $id => $s)
	{
		echo '
		<fieldset class="windowbg scp_service">
			<legend><label><input type="checkbox" name="on[', $id, ']" value="1"', $s['on'] ? ' checked' : '', '> <strong>', $txt['scp_service_' . $id], '</strong></label></legend>
			<p>', $txt['scp_about_' . $id], '</p>
			<p><strong>', $txt['scp_sends'], '</strong> ', $txt['scp_sends_' . $id], '</p>';
		if ($s['off'])
			echo '
			<p class="scp_warn">', $txt['scp_ai_off'], '</p>';
		if ($s['on'] && $s['needs_key'])
			echo '
			<p class="scp_warn">', $txt['scp_needs_key'], '</p>';
		if ($s['problem'] !== '')
			echo '
			<p class="scp_warn">', sprintf($txt['scp_problem'], $s['problem']), $s['paused'] ? ' ' . sprintf($txt['scp_paused'], $s['paused']) : '', '</p>';
		echo '
', $s['results'] === null ? '' : '
			<p class="smalltext">' . sprintf($txt['scp_results'], comma_format($s['results'][0]), comma_format($s['results'][1]), comma_format($s['results'][2])) . '</p>', '
			<p class="scp_fields">
				<label>', $txt['scp_weight'], ' <input type="number" name="weight[', $id, ']" value="', $s['weight'], '" min="0" max="100"> %</label>';
		if ($s['keyed'])
			echo '
				<label>', $txt[$id === 'sfs' ? 'scp_key_sfs' : 'scp_key'], ' <input type="password" name="key[', $id, ']" value="" autocomplete="new-password" placeholder="', $s['has_key'] ? $txt['scp_key_saved'] : '', '" size="30"></label>', $s['has_key'] ? '
				<label><input type="checkbox" name="forget[' . $id . ']" value="1"> ' . $txt['scp_key_forget'] . '</label>' : '';
		if ($s['testable'])
			echo '
				<button type="submit" name="test[', $id, ']" value="1" class="button">', $txt['scp_test'], '</button>';
		echo '
			</p>
		</fieldset>';
	}
	echo '
		<div class="windowbg">
			<p><label><input type="checkbox" name="hash_email" value="1"', $context['scp_hash'] ? ' checked' : '', '> ', $txt['scp_hash_email'], '</label></p>
			<p><label><input type="checkbox" name="report" value="1"', $context['scp_report'] ? ' checked' : '', '> ', $txt['scp_report'], '</label><br><span class="smalltext">', $txt['scp_report_sub'], '</span></p>
			<p>', $txt['scp_privacy'], '</p>
			<blockquote class="scp_text">', $context['scp_privacy'], '</blockquote>
		</div>';
	template_scp_hidden('services');
	echo '
		<input type="submit" name="save" value="', $txt['save'], '" class="button">
	</form>';
}

function template_scp_scan()
{
	global $context, $txt, $scripturl;

	$s = $context['scp_scan'];
	if (!$context['scp_sfs'])
		echo '
	<div class="noticebox">', $txt['scp_scan_sfs'], '</div>';

	if ($s !== null)
	{
		if ($s['error'] !== '')
			echo '
	<div class="errorbox" role="alert">', sprintf($txt['scp_scan_error'], $s['error']), '</div>';
		echo '
	<div class="windowbg" role="status">
		<p>', sprintf($txt[$s['more'] || $s['error'] !== '' ? 'scp_scan_busy' : 'scp_scan_done'], comma_format($s['done']), comma_format($s['total']), comma_format($s['hits'])), '</p>
		<progress class="scp_progress" max="', max(1, $s['total']), '" value="', $s['done'], '"></progress>
		<p><a href="', $scripturl, '?action=moderate;area=spamchecker;sa=queue">', $txt['scp_scan_queue'], '</a></p>
	</div>';
	}

	$more = $s !== null && ($s['more'] || $s['error'] !== '');
	echo '
	<form class="windowbg" id="scp_scan" action="', $context['scp_url'], '" method="post" accept-charset="', $context['character_set'], '">
		<p>', $txt['scp_scan_desc'], '</p>
		<p><label>', $txt['scp_scan_posts'], ' <input type="number" name="posts" value="', $s === null ? 0 : $s['posts'], '" min="0" max="1000"></label></p>
		<input type="hidden" name="scan" value="1">', $more ? '
		<input type="hidden" name="after" value="' . $s['after'] . '">
		<input type="hidden" name="done" value="' . $s['done'] . '">
		<input type="hidden" name="hits" value="' . $s['hits'] . '">' : '';
	template_scp_hidden('scan');
	echo '
		<input type="submit" value="', $txt[$more ? 'scp_scan_more' : 'scp_scan_start'], '" class="button">', $more ? ' <a class="button floatnone" href="' . $context['scp_url'] . '">' . $txt['scp_scan_stop'] . '</a>' : '', '
	</form>';

	if ($s !== null && $s['more'])
		echo '
	<script>setTimeout(function ()
	{
		document.getElementById("scp_scan").submit();
	}, 800);</script>';
}
