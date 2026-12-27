<?php
/**
 * Invites and Referrals - members' own pages.
 *
 * @package Invites and Referrals
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

function bsiv_tpl_session()
{
	global $context;

	return '<input type="hidden" name="' . $context['session_var'] . '" value="' . $context['session_id'] . '">';
}

/** A form that's one button. */
function bsiv_tpl_button($sa, $fields, $label, $confirm = '')
{
	$html = '<form action="' . bsiv_url($sa) . '" method="post" class="bsiv_inline">';
	foreach ($fields as $name => $value)
		$html .= '<input type="hidden" name="' . $name . '" value="' . $value . '">';

	return $html . bsiv_tpl_session() . '<button type="submit" class="button' . ($confirm === '' ? '' : ' you_sure" data-confirm="' . $confirm) . '">' . $label . '</button></form>';
}

/** A link in a box, with copy and share buttons when the browser can. */
function bsiv_tpl_copy($text, $label, $share = false)
{
	global $context, $txt;

	return '<span class="bsiv_copy"><input type="text" readonly value="' . $text . '" aria-label="' . $label . '"><button type="button" class="button" data-bsiv="copy" data-done="' . $txt['bsiv_copied'] . '" hidden>' . $txt['bsiv_copy'] . '</button>'
		. ($share ? '<button type="button" class="button" data-bsiv="share" data-title="' . $context['forum_name_html_safe'] . '" hidden>' . $txt['bsiv_share'] . '</button>' : '') . '</span>';
}

function bsiv_tpl_member($id, $name)
{
	global $scripturl, $txt;

	return $id && (string) $name !== '' ? '<a href="' . $scripturl . '?action=profile;u=' . (int) $id . '">' . $name . '</a>' : $txt['bsiv_nobody'];
}

function bsiv_tpl_people($people)
{
	global $txt;

	echo '
	<div class="bsiv_scroll">
	<table class="table_grid">
		<thead>
			<tr class="title_bar">
				<th class="lefttext">', $txt['bsiv_member'], '</th>
				<th class="lefttext">', $txt['bsiv_joined'], '</th>
				<th>', $txt['bsiv_posts'], '</th>
				<th class="lefttext">', $txt['bsiv_state'], '</th>
			</tr>
		</thead>
		<tbody>';
	foreach ($people as $p)
		echo '
			<tr class="windowbg">
				<td>', bsiv_tpl_member($p['id_member'], $p['real_name']), (string) $p['note'] === '' ? '' : '<br><span class="smalltext">' . sprintf($txt['bsiv_invited_as'], $p['note']) . '</span>', '</td>
				<td>', timeformat($p['joined'], '%d %b %Y'), '</td>
				<td class="centertext">', comma_format($p['posts']), '</td>
				<td>', $txt['bsiv_status_' . $p['status']], (int) $p['status'] === BSIV_WAITING && (int) $p['is_activated'] !== 1 ? ' (' . $txt['bsiv_not_active'] . ')' : '', '</td>
			</tr>';
	echo '
		</tbody>
	</table>
	</div>';
}

/** What it takes for a referral to count, in words. */
function bsiv_tpl_rules()
{
	global $txt;

	$posts = bsiv_setting('count_posts');
	$days = bsiv_setting('count_days');
	if ($posts && $days)
		return sprintf($txt['bsiv_rule_both'], $posts, $days);
	if ($posts)
		return sprintf($txt['bsiv_rule_posts'], $posts);

	return $days ? sprintf($txt['bsiv_rule_days'], $days) : $txt['bsiv_rule_none'];
}

function template_bsiv_mine()
{
	global $context, $scripturl, $txt;

	$link = $context['bsiv_link'];
	if ($context['bsiv_sent'])
		echo '
	<div class="infobox">', $txt['bsiv_sent'], '</div>';

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsiv_invites'], '</h3>
	</div>
	<div class="roundframe bsiv_box">
		<ul class="bsiv_numbers">', $link ? '
			<li><strong>' . comma_format($link['clicks']) . '</strong> ' . $txt['bsiv_clicks'] . '</li>' : '', '
			<li><strong>', comma_format($context['bsiv_joined']), '</strong> ', $txt['bsiv_joined'], '</li>
			<li><strong>', comma_format($context['bsiv_total']), '</strong> ', $txt['bsiv_counted'], '</li>
		</ul>
		<p>', bsiv_tpl_rules(), $context['bsiv_next'] ? ' ' . sprintf($txt['bsiv_next_reward'], $context['bsiv_next']['need'], $context['bsiv_next']['group']) : '', '</p>
	</div>';

	if ($link)
	{
		echo '
	<div class="title_bar">
		<h3 class="titlebg">', $txt['bsiv_your_link'], '</h3>
	</div>
	<div class="windowbg bsiv_box">';
		if (!empty($link['revoked']))
			echo '
		<p>', $txt['bsiv_link_off'], '</p>';
		else
			echo '
		<p>', $txt[bsiv_setting('only') ? 'bsiv_link_help_only' : 'bsiv_link_help'], '</p>
		', bsiv_tpl_copy(bsiv_link($link['code']), $txt['bsiv_your_link'], true), '
		<div id="bsiv_page" data-home="', $scripturl, '" data-ref="', $link['code'], '" data-error="', $txt['bsiv_page_error'], '" hidden>
			<p><label for="bsiv_url">', $txt['bsiv_page_help'], '</label></p>
			<p><input type="url" id="bsiv_url" placeholder="', $scripturl, '?topic=1.0" size="50"></p>
			<div id="bsiv_result" hidden>', bsiv_tpl_copy('', $txt['bsiv_page_link'], true), '</div>
			<p id="bsiv_problem" role="alert" hidden></p>
		</div>';
		echo '
	</div>';
	}

	if ($context['bsiv_can_invite'])
		template_bsiv_mine_codes();

	echo '
	<div class="title_bar">
		<h3 class="titlebg">', $txt['bsiv_your_people'], '</h3>
	</div>';
	if ($context['bsiv_people'])
		bsiv_tpl_people($context['bsiv_people']);
	else
		echo '
	<div class="windowbg bsiv_box">', $txt['bsiv_no_people'], '</div>';
}

function template_bsiv_mine_codes()
{
	global $context, $txt;

	$left = $context['bsiv_left'];
	$most = bsiv_setting('expire');
	$expiry = '
				<label>' . $txt['bsiv_works_for'] . ' <input type="number" name="days" value="' . ($most ?: 14) . '" min="' . ($most ? 1 : 0) . '" max="' . ($most ?: 3650) . '"> ' . $txt['bsiv_days'] . ($most ? '' : ' (' . $txt['bsiv_zero_never'] . ')') . '</label>';

	echo '
	<div class="title_bar">
		<h3 class="titlebg">', $txt['bsiv_your_invites'], '</h3>
	</div>
	<div class="windowbg bsiv_box">
		<p>', $txt[bsiv_setting('only') ? 'bsiv_invites_help_only' : 'bsiv_invites_help'], $left < 0 ? '' : ' ' . sprintf($txt['bsiv_left'], $left, $context['bsiv_limit']), '</p>';
	if ($left !== 0)
	{
		echo '
		<form action="', bsiv_url('act'), '" method="post" class="bsiv_form">
			<input type="hidden" name="what" value="make">
			', bsiv_tpl_session(), '
				<label>', $txt['bsiv_note_who'], ' <input type="text" name="note" maxlength="80"></label>', bsiv_setting('max_uses') > 1 ? '
				<label>' . $txt['bsiv_people_it_lets'] . ' <input type="number" name="uses" value="1" min="1" max="' . bsiv_setting('max_uses') . '"></label>' : '', $expiry, '
				<input type="submit" value="', $txt['bsiv_make'], '" class="button">
		</form>';
		if (bsiv_setting('email'))
			echo '
		<form action="', bsiv_url('act'), '" method="post" class="bsiv_form">
			<input type="hidden" name="what" value="email">
			', bsiv_tpl_session(), '
				<label>', $txt['bsiv_send_to'], ' <input type="email" name="email" maxlength="200" required></label>', $expiry, '
				<input type="submit" value="', $txt['bsiv_send'], '" class="button">
		</form>';
	}
	if ($context['bsiv_codes'])
	{
		echo '
		<ul class="bsiv_list">';
		foreach ($context['bsiv_codes'] as $c)
		{
			$problem = bsiv_code_problem($c + array('is_activated' => 1));
			echo '
			<li', $problem === '' ? '' : ' class="bsiv_dead"', '>
				<div>', $problem === '' ? bsiv_tpl_copy(bsiv_link($c['code']), $txt['bsiv_invite_link'], true) : '<strong>' . $c['code'] . '</strong>', '
				<span class="smalltext">', $c['note'] === '' ? '' : $c['note'] . ' &middot; ', $c['email'] === '' ? '' : $c['email'] . ' &middot; ', $problem === '' ? '' : '<strong>' . $txt['bsiv_state_' . $problem] . '</strong> &middot; ',
					sprintf($txt['bsiv_used_of'], $c['uses'], $c['max_uses']), $c['expires'] && $problem === '' ? ' &middot; ' . sprintf($txt['bsiv_until'], timeformat($c['expires'], '%d %b %Y')) : '', '</span></div>
				', $problem === '' ? bsiv_tpl_button('act', array('what' => 'revoke', 'code' => $c['id_code']), $txt['bsiv_cancel'], $txt['bsiv_cancel_sure']) : '', '
			</li>';
		}
		echo '
		</ul>';
	}
	$ended = array_filter($context['bsiv_ended']);
	if ($ended)
	{
		foreach ($ended as $why => $number)
			$ended[$why] = sprintf($txt['bsiv_n_' . $why], comma_format($number));
		echo '
		<p class="smalltext bsiv_ended">', implode(' &middot; ', $ended), '</p>';
	}
	echo '
	</div>';
}

function template_bsiv_top()
{
	global $context, $txt, $user_info;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsiv_leaderboard'], '</h3>
	</div>
	<div class="roundframe bsiv_box bsiv_periods">';
	foreach (array('all', 'year', 'month') as $period)
		echo '
		<a class="button', $period === $context['bsiv_period'] ? ' active" aria-current="page' : '', '" href="', bsiv_url('top', 'period=' . $period), '">', $txt['bsiv_period_' . $period], '</a>';
	echo '
	</div>';
	if (!$context['bsiv_top'])
	{
		echo '
	<div class="information">', $txt['bsiv_top_none'], '</div>';
		return;
	}
	echo '
	<table class="table_grid">
		<thead>
			<tr class="title_bar">
				<th class="bsiv_place">#</th>
				<th class="lefttext">', $txt['bsiv_member'], '</th>
				<th>', $txt['bsiv_referrals'], '</th>
			</tr>
		</thead>
		<tbody>';
	$place = 0;
	$last = null;
	foreach ($context['bsiv_top'] as $n => $row)
	{
		// People with the same total share a place.
		if ($row['num'] !== $last)
			$place = $n + 1;
		$last = $row['num'];
		echo '
			<tr class="windowbg', (int) $row['id_referrer'] === (int) $user_info['id'] ? ' bsiv_me' : '', '">
				<td class="centertext">', $place, '</td>
				<td>', bsiv_tpl_member($row['id_referrer'], $row['real_name']), '</td>
				<td class="centertext">', comma_format($row['num']), '</td>
			</tr>';
	}
	echo '
		</tbody>
	</table>';
}

function template_bsiv_profile()
{
	global $context, $txt;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsiv_referrals'], '</h3>
	</div>
	<div class="roundframe bsiv_box">
		<p>', sprintf($txt['bsiv_profile_total'], '<strong>' . comma_format($context['bsiv_total']) . '</strong>'), '</p>';
	if ($context['bsiv_chain'])
	{
		$names = array();
		foreach ($context['bsiv_chain'] as $row)
			$names[] = bsiv_tpl_member($row['id_referrer'], $row['real_name']);
		echo '
		<p>', $txt['bsiv_invited_by'], ' ', implode(' &larr; ', $names), '</p>';
	}
	echo '
	</div>';
	if ($context['bsiv_people'])
		bsiv_tpl_people($context['bsiv_people']);
}
