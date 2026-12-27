<?php
/**
 * Invites and Referrals - staff pages.
 *
 * @package Invites and Referrals
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

function template_bsiv_manage_above()
{
	global $context, $txt;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsiv_manage'], '</h3>
	</div>
	<div class="bsiv_tabs">';
	foreach (allowedTo('admin_forum') ? array('people', 'codes', 'rewards', 'limits') : array('people', 'codes') as $tab)
		echo '
		<a class="button', $tab === $context['bsiv_tab'] ? ' active" aria-current="page' : '', '" href="', bsiv_url($tab), '">', $txt['bsiv_tab_' . $tab], '</a>';
	if (allowedTo('admin_forum'))
		echo '
		<a class="button" href="', $GLOBALS['scripturl'], '?action=admin;area=modsettings;sa=invites">', $txt['settings'], '</a>';
	echo '
	</div>';
}

function template_bsiv_manage_below()
{
}

function template_bsiv_people()
{
	global $context, $scripturl, $txt;

	$s = $context['bsiv_stats'];
	echo '
	<div class="roundframe bsiv_box">
		<ul class="bsiv_numbers">
			<li><strong>', comma_format($s['signups']), '</strong> ', $txt['bsiv_s_signups'], '</li>
			<li><strong>', comma_format($s['joined']), '</strong> ', $txt['bsiv_s_joined'], '</li>
			<li><strong>', comma_format($s['counted']), '</strong> ', $txt['bsiv_s_counted'], '</li>
			<li><strong>', comma_format($s['held']), '</strong> ', $txt['bsiv_s_held'], '</li>
		</ul>
		<form action="', $scripturl, '" method="get" class="bsiv_form">
			<input type="hidden" name="action" value="invites"><input type="hidden" name="sa" value="people">
			<label>', $txt['bsiv_show'], ' <select name="show">';
	foreach (array('all', 'held', 'waiting', 'counted', 'rejected') as $show)
		echo '
				<option value="', $show, '"', $show === $context['bsiv_show'] ? ' selected' : '', '>', $txt['bsiv_show_' . $show], '</option>';
	echo '
			</select></label>
			<label>', $txt['bsiv_name_search'], ' <input type="search" name="q" value="', $context['bsiv_q'], '"></label>
			<input type="submit" value="', $txt['go'], '" class="button">
		</form>
		<form action="', bsiv_url('staff'), '" method="post" class="bsiv_form">
			<input type="hidden" name="what" value="credit">
			', bsiv_tpl_session(), '
			<label>', $txt['bsiv_credit_member'], ' <input type="text" name="member" required></label>
			<label>', $txt['bsiv_credit_by'], ' <input type="text" name="referrer" required></label>
			<input type="submit" value="', $txt['bsiv_credit_save'], '" class="button">
		</form>
	</div>';

	if (!$context['bsiv_rows'])
	{
		echo '
	<div class="information">', $txt['bsiv_none_here'], '</div>';
		return;
	}
	echo '
	<div class="bsiv_scroll">
	<table class="table_grid">
		<thead>
			<tr class="title_bar">
				<th class="lefttext">', $txt['bsiv_member'], '</th>
				<th class="lefttext">', $txt['bsiv_joined'], '</th>
				<th class="lefttext">', $txt['bsiv_invited_by_short'], '</th>
				<th class="lefttext">', $txt['bsiv_code'], '</th>
				<th class="lefttext">', $txt['bsiv_state'], '</th>
				<th></th>
			</tr>
		</thead>
		<tbody>';
	foreach ($context['bsiv_rows'] as $p)
	{
		$status = (int) $p['status'];
		echo '
			<tr class="windowbg">
				<td>', bsiv_tpl_member($p['id_member'], $p['real_name']), '<br><span class="smalltext">', sprintf($txt['bsiv_n_posts'], comma_format($p['posts'])), '</span></td>
				<td>', timeformat($p['joined'], '%d %b %Y'), '</td>
				<td>', bsiv_tpl_member($p['id_referrer'], $p['referrer']), '</td>
				<td>', empty($p['code']) ? '' : $p['code'] . '<br><span class="smalltext">' . $txt['bsiv_kind_' . $p['kind']] . ($p['note'] === '' ? '' : ': ' . $p['note']) . '</span>', '</td>
				<td>', (int) $p['id_referrer'] ? $txt['bsiv_status_' . $status] : $txt['bsiv_no_credit'], !empty($p['same_ip']) ? '<br><span class="smalltext error">' . $txt['bsiv_same_ip'] . '</span>' : '', '</td>
				<td class="righttext">', (int) $p['id_referrer'] && $status !== BSIV_COUNTED ? bsiv_tpl_button('staff', array('what' => 'count', 'id' => $p['id_member']), $txt['bsiv_do_count']) : '',
					(int) $p['id_referrer'] && $status !== BSIV_REJECTED ? bsiv_tpl_button('staff', array('what' => 'reject', 'id' => $p['id_member']), $txt['bsiv_do_reject'], $txt['bsiv_do_reject_sure']) : '', '</td>
			</tr>';
	}
	echo '
		</tbody>
	</table>
	</div>
	<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
}

function template_bsiv_codes()
{
	global $context, $txt;

	echo '
	<div class="bsiv_tabs"><a class="button" href="', bsiv_url('newcodes'), '">+ ', $txt['bsiv_new_codes'], '</a><a class="button" href="', bsiv_url('csv'), '">', $txt['bsiv_csv'], '</a>',
		$context['bsiv_dead'] ? bsiv_tpl_button('staff', array('what' => 'clear'), sprintf($txt['bsiv_clear'], comma_format($context['bsiv_dead'])), $txt['bsiv_clear_sure']) : '', '</div>';
	if ($context['bsiv_cleared'])
		echo '
	<div class="infobox">', $txt['bsiv_cleared'], '</div>';

	if ($context['bsiv_batch'])
	{
		echo '
	<div class="infobox">
		<label for="bsiv_batch">', $txt['bsiv_batch'], '</label>
		<textarea id="bsiv_batch" rows="', min(8, count($context['bsiv_batch']) + 1), '" readonly>';
		foreach ($context['bsiv_batch'] as $code)
			echo bsiv_link($code), "\n";
		echo '</textarea>
	</div>';
	}
	if (!$context['bsiv_rows'])
	{
		echo '
	<div class="information">', $txt['bsiv_no_codes'], '</div>';
		return;
	}
	echo '
	<div class="bsiv_scroll">
	<table class="table_grid">
		<thead>
			<tr class="title_bar">
				<th class="lefttext">', $txt['bsiv_code'], '</th>
				<th class="lefttext">', $txt['bsiv_owner'], '</th>
				<th>', $txt['bsiv_clicks'], '</th>
				<th>', $txt['bsiv_uses'], '</th>
				<th class="lefttext">', $txt['bsiv_expires'], '</th>
				<th class="lefttext">', $txt['bsiv_state'], '</th>
				<th></th>
			</tr>
		</thead>
		<tbody>';
	$groups = bsiv_groups();
	foreach ($context['bsiv_rows'] as $c)
	{
		$problem = bsiv_code_problem($c);
		echo '
			<tr class="windowbg">
				<td><strong>', $c['code'], '</strong><br><span class="smalltext">', $txt['bsiv_kind_' . $c['kind']], $c['note'] === '' ? '' : ': ' . $c['note'], isset($groups[(int) $c['id_group']]) ? ' &middot; ' . sprintf($txt['bsiv_joins_group'], $groups[(int) $c['id_group']]) : '', '</span></td>
				<td>', bsiv_tpl_member($c['id_member'], $c['real_name']), '</td>
				<td class="centertext">', comma_format($c['clicks']), '</td>
				<td class="centertext">', comma_format($c['uses']), (int) $c['max_uses'] ? ' / ' . comma_format($c['max_uses']) : '', '</td>
				<td>', (int) $c['expires'] ? timeformat($c['expires'], '%d %b %Y') : $txt['bsiv_never'], '</td>
				<td>', $txt[!empty($c['revoked']) ? 'bsiv_state_revoked' : 'bsiv_state_' . ($problem ?: 'ok')], '</td>
				<td class="righttext">', empty($c['revoked']) ? bsiv_tpl_button('staff', array('what' => 'revoke', 'id' => $c['id_code']), $txt['bsiv_cancel']) : bsiv_tpl_button('staff', array('what' => 'revoke', 'undo' => 1, 'id' => $c['id_code']), $txt['bsiv_restore']),
					(int) $c['kind'] !== BSIV_STAFF && (int) $c['id_member'] && empty($c['revoked']) ? bsiv_tpl_button('staff', array('what' => 'revokeall', 'id' => $c['id_member']), $txt['bsiv_cancel_all'], $txt['bsiv_cancel_all_sure']) : '', '</td>
			</tr>';
	}
	echo '
		</tbody>
	</table>
	</div>
	<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
}

function template_bsiv_newcodes()
{
	global $context, $txt;

	echo '
	<form action="', bsiv_url('staff'), '" method="post" class="roundframe bsiv_box">
		<input type="hidden" name="what" value="codes">
		', bsiv_tpl_session(), '
		<p>', $txt['bsiv_newcodes_help'], '</p>
		<dl class="settings">
			<dt><label for="amount"><strong>', $txt['bsiv_amount'], '</strong></label></dt>
			<dd><input type="number" name="amount" id="amount" value="1" min="1" max="200"></dd>
			<dt><label for="code"><strong>', $txt['bsiv_own_code'], '</strong></label><br><span class="smalltext">', $txt['bsiv_own_code_help'], '</span></dt>
			<dd><input type="text" name="code" id="code" maxlength="24" size="24" placeholder="SUMMER-2027"></dd>
			<dt><label for="uses"><strong>', $txt['bsiv_each_uses'], '</strong></label><br><span class="smalltext">', $txt['bsiv_zero'], '</span></dt>
			<dd><input type="number" name="uses" id="uses" value="1" min="0" max="1000000"></dd>
			<dt><label for="days"><strong>', $txt['bsiv_works_for'], '</strong></label><br><span class="smalltext">', $txt['bsiv_zero_never'], '</span></dt>
			<dd><input type="number" name="days" id="days" value="30" min="0" max="3650"> ', $txt['bsiv_days'], '</dd>
			<dt><label for="note"><strong>', $txt['bsiv_note'], '</strong></label><br><span class="smalltext">', $txt['bsiv_note_help'], '</span></dt>
			<dd><input type="text" name="note" id="note" maxlength="80" size="40"></dd>';
	if ($context['bsiv_groups'])
	{
		echo '
			<dt><label for="id_group"><strong>', $txt['bsiv_group'], '</strong></label></dt>
			<dd><select name="id_group" id="id_group">
				<option value="0">', $txt['bsiv_no_group'], '</option>';
		foreach ($context['bsiv_groups'] as $id => $name)
			echo '
				<option value="', $id, '">', $name, '</option>';
		echo '
			</select></dd>';
	}
	echo '
		</dl>
		<input type="submit" value="', $txt['bsiv_make_codes'], '" class="button">
	</form>';
}

function template_bsiv_limits()
{
	global $context, $txt;

	$usual = bsiv_setting('per_month');
	echo isset($_GET['saved']) ? '
	<div class="infobox">' . $txt['bsiv_limits_saved'] . '</div>' : '', '
	<form action="', bsiv_url('staff'), '" method="post" class="roundframe bsiv_box">
		<input type="hidden" name="what" value="limits">
		', bsiv_tpl_session(), '
		<p>', $txt['bsiv_limits_help'], ' ', $usual ? sprintf($txt['bsiv_limits_usual'], $usual) : $txt['bsiv_limits_none'], '</p>
		<dl class="settings">';
	foreach ($context['bsiv_groups'] as $id => $name)
		echo '
			<dt><label for="limit_', $id, '">', $name, '</label></dt>
			<dd><input type="number" name="limit[', $id, ']" id="limit_', $id, '" value="', isset($context['bsiv_limits'][$id]) ? $context['bsiv_limits'][$id] : '', '" min="0" max="10000" placeholder="', $txt['bsiv_limits_blank'], '"></dd>';
	echo '
		</dl>
		<input type="submit" value="', $txt['save'], '" class="button">
	</form>';
}

function template_bsiv_rewards()
{
	global $context, $txt;

	echo isset($_GET['saved']) ? '
	<div class="infobox">' . $txt['bsiv_saved'] . '</div>' : '', '
	<form action="', bsiv_url('staff'), '" method="post" class="roundframe bsiv_box">
		<input type="hidden" name="what" value="rewards">
		', bsiv_tpl_session(), '
		<p>', $txt['bsiv_rewards_help'], '</p>
		<ul class="bsiv_list">';
	$rows = array();
	foreach ($context['bsiv_rewards'] as $need => $group)
		$rows[] = array($need, (int) $group);
	for ($i = 0; $i < 3; $i++)
		$rows[] = array('', 0);
	foreach ($rows as $n => $row)
	{
		echo '
			<li><label><input type="number" name="need[', $n, ']" value="', $row[0], '" min="0" max="100000"> ', $txt['bsiv_reward_at'], '</label>
				<select name="group[', $n, ']" aria-label="', $txt['bsiv_group'], '">
					<option value="0">', $txt['bsiv_no_group'], '</option>';
		foreach ($context['bsiv_groups'] as $id => $name)
			echo '
					<option value="', $id, '"', $id === $row[1] ? ' selected' : '', '>', $name, '</option>';
		echo '
				</select></li>';
	}
	echo '
		</ul>
		<input type="submit" value="', $txt['save'], '" class="button">
	</form>';
}
