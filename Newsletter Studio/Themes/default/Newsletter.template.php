<?php

/**
 * Newsletter Studio for SMF 2.1 - templates
 *
 * @package NewsletterStudio
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

function nl_e($s)
{
	return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function nl_sess()
{
	global $context;
	return $context['session_var'] . '=' . $context['session_id'];
}

function nl_hidden_session()
{
	global $context;
	return '<input type="hidden" name="' . $context['session_var'] . '" value="' . $context['session_id'] . '">';
}

function nl_num($n)
{
	return comma_format((int) $n);
}

function template_nl_flash()
{
	global $context;

	if (empty($context['nl_flash']))
		return;
	$class = $context['nl_flash']['type'] === 'error' ? 'errorbox' : 'infobox';
	echo '
	<div class="', $class, '">', $context['nl_flash']['text'], '</div>';
}

function nl_status_badge(array $c)
{
	global $txt;

	$map = array(0 => 'draft', 1 => 'scheduled', 2 => 'sending', 3 => 'sent', 4 => 'paused', 5 => 'cancelled');
	$key = isset($map[$c['status']]) ? $map[$c['status']] : 'draft';
	if ($c['kind'] == 1)
		$key = $c['status'] == 2 ? 'live' : 'paused';
	return '<span class="nl_badge nl_badge_' . $key . '">' . $txt['nl_status_' . $key] . '</span>';
}

function nl_sub_badge($status)
{
	global $txt;
	$keys = array(0 => 'pending', 1 => 'active', 2 => 'unsubscribed', 3 => 'bounced', 4 => 'complained');
	$k = isset($keys[(int) $status]) ? $keys[(int) $status] : 'pending';
	return '<span class="nl_badge nl_sub_' . $k . '">' . $txt['nl_sub_' . $k] . '</span>';
}

function nl_pct($part, $whole, $dec = 1)
{
	return $whole > 0 ? round($part / $whole * 100, $dec) . '%' : '–';
}

function nl_tile($value, $label, $sub = '', $accent = false)
{
	return '<div class="nl_tile' . ($accent ? ' nl_tile_accent' : '') . '"><div class="nl_tile_v">' . $value . '</div><div class="nl_tile_l">' . $label . '</div>' . ($sub !== '' ? '<div class="nl_tile_s">' . $sub . '</div>' : '') . '</div>';
}

/* ----------------------------------------------------------------------
 * Dashboard
 * -------------------------------------------------------------------- */

function template_nl_admin_dashboard()
{
	global $context, $txt;

	$s = $context['nl_stats'];
	$b = $context['nl_base'];

	template_nl_flash();

	foreach ($context['nl_health'] as $h)
		echo '
	<div class="', $h[0] === 'error' ? 'errorbox' : 'noticebox', '">', $h[1], '</div>';

	echo '
	<div class="nl_actions_top">
		<a class="button" href="', $b, ';sa=edit">', $txt['nl_new_campaign'], '</a>
		<a class="button" href="', $b, ';sa=automation">', $txt['nl_new_automation'], '</a>
		<a class="button" href="', $b, ';sa=import">', $txt['nl_import'], '</a>
		<a class="button" href="', $b, ';sa=form">', $txt['nl_new_form'], '</a>
	</div>
	<div class="nl_tiles">
		', nl_tile(nl_num($s['active']), $txt['nl_kpi_active'], $s['pending'] ? sprintf($txt['nl_kpi_pending_n'], nl_num($s['pending'])) : '', true), '
		', nl_tile('+' . nl_num($s['new30']), $txt['nl_kpi_new30'], sprintf($txt['nl_kpi_unsub_n'], nl_num($s['unsub30']))), '
		', nl_tile($s['open_rate'] === null ? '–' : $s['open_rate'] . '%', $txt['nl_kpi_open_avg'], $s['click_rate'] === null ? '' : sprintf($txt['nl_kpi_click_n'], $s['click_rate'])), '
		', nl_tile(nl_num($s['sent30']), $txt['nl_kpi_sent30'], $s['queued'] ? sprintf($txt['nl_kpi_queued_n'], nl_num($s['queued'])) : ''), '
	</div>

	<div class="cat_bar"><h3 class="catbg">', $txt['nl_growth_title'], '</h3></div>
	<div class="windowbg nl_chart_wrap">';

	$max = 1;
	foreach ($context['nl_growth'] as $d)
		$max = max($max, $d['in'], $d['out']);
	echo '
		<div class="nl_bars" role="img" aria-label="', $txt['nl_growth_title'], '">';
	foreach ($context['nl_growth'] as $day => $d)
		echo '
			<div class="nl_bar_col" title="', nl_e($day), ': +', $d['in'], ' / -', $d['out'], '">
				<div class="nl_bar nl_bar_in" style="height:', round($d['in'] / $max * 100), '%"></div>
				<div class="nl_bar nl_bar_out" style="height:', round($d['out'] / $max * 100), '%"></div>
			</div>';
	echo '
		</div>
		<div class="nl_legend"><span class="nl_key nl_key_in"></span> ', $txt['nl_growth_in'], ' <span class="nl_key nl_key_out"></span> ', $txt['nl_growth_out'], ' <span class="nl_muted">', $txt['nl_growth_note'], '</span></div>
	</div>

	<div class="cat_bar"><h3 class="catbg">', $txt['nl_recent_campaigns'], '</h3></div>';
	template_nl_campaign_table($context['nl_recent']);

	echo '
	<p class="nl_muted nl_small">', sprintf($txt['nl_last_run'], $context['nl_last_run'] ? timeformat($context['nl_last_run']) : $txt['nl_never']), '</p>';
}

function template_nl_campaign_table(array $rows)
{
	global $context, $txt;

	$b = $context['nl_base'];
	if (empty($rows))
	{
		echo '
	<div class="windowbg"><p class="centertext">', $txt['nl_no_campaigns'], ' <a href="', $b, ';sa=edit">', $txt['nl_new_campaign'], '</a></p></div>';
		return;
	}

	echo '
	<table class="table_grid nl_table">
		<thead><tr class="title_bar">
			<th>', $txt['nl_col_campaign'], '</th><th>', $txt['nl_col_status'], '</th><th class="nl_num">', $txt['nl_col_sent'], '</th>
			<th class="nl_num">', $txt['nl_col_opens'], '</th><th class="nl_num">', $txt['nl_col_clicks'], '</th><th>', $txt['nl_col_when'], '</th><th></th>
		</tr></thead><tbody>';

	foreach ($rows as $c)
	{
		$editable = in_array($c['status'], array(0, 1));
		$href = $b . ';sa=' . ($editable ? 'edit' : 'report') . ';id=' . $c['id_campaign'];
		$when = $c['status'] == 1 ? sprintf($txt['nl_when_scheduled'], timeformat($c['scheduled'])) : ($c['finished'] ? timeformat($c['finished']) : ($c['started'] ? timeformat($c['started']) : timeformat($c['updated'] ?: $c['created'])));

		echo '
			<tr class="windowbg">
				<td><a href="', $href, '"><strong>', nl_e($c['name']), '</strong></a>', $c['name'] !== $c['subject'] ? '<div class="nl_muted nl_small">' . nl_e($c['subject']) . '</div>' : '', $c['subject_b'] !== '' ? ' <span class="nl_badge nl_badge_ab">A/B</span>' : '', '</td>
				<td>', nl_status_badge($c), '</td>
				<td class="nl_num">', $c['status'] >= 2 ? nl_num($c['num_sent']) . ($c['num_total'] > $c['num_sent'] && $c['status'] != 3 ? ' / ' . nl_num($c['num_total']) : '') : '–', '</td>
				<td class="nl_num">', $c['num_sent'] ? nl_pct($c['num_opens'], $c['num_sent']) : '–', '</td>
				<td class="nl_num">', $c['num_sent'] ? nl_pct($c['num_clicks'], $c['num_sent']) : '–', '</td>
				<td class="nl_small">', $when, '</td>
				<td class="nl_row_actions">
					', $c['status'] >= 2 ? '<a href="' . $b . ';sa=report;id=' . $c['id_campaign'] . '">' . $txt['nl_report'] . '</a>' : '<a href="' . $b . ';sa=edit;id=' . $c['id_campaign'] . '">' . $txt['nl_edit'] . '</a>', '
					&middot; <a href="', $b, ';sa=campaign;do=duplicate;id=', $c['id_campaign'], ';', nl_sess(), '">', $txt['nl_duplicate'], '</a>
				</td>
			</tr>';
	}
	echo '
		</tbody>
	</table>';
}

/* ----------------------------------------------------------------------
 * Campaign list
 * -------------------------------------------------------------------- */

function template_nl_admin_campaigns()
{
	global $context, $txt;

	$b = $context['nl_base'];
	template_nl_flash();

	echo '
	<div class="nl_toolbar">
		<div class="nl_filters">';
	foreach (array('' => $txt['nl_filter_all'], 'draft' => $txt['nl_status_draft'], 'scheduled' => $txt['nl_status_scheduled'], 'sending' => $txt['nl_status_sending'], 'sent' => $txt['nl_status_sent']) as $k => $label)
		echo '<a href="', $b, ';sa=campaigns', $k !== '' ? ';status=' . $k : '', '" class="nl_pill', $context['nl_filter'] === $k ? ' active' : '', '">', $label, '</a>';
	echo '
		</div>
		<a class="button" href="', $b, ';sa=edit">', $txt['nl_new_campaign'], '</a>
	</div>';

	template_nl_campaign_table($context['nl_campaigns']);

	echo '
	<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
}

/* ----------------------------------------------------------------------
 * Editor
 * -------------------------------------------------------------------- */

function template_nl_admin_edit()
{
	global $context, $txt, $scripturl;

	$c = $context['nl_campaign'];
	$a = $c['audience'];
	$b = $context['nl_base'];
	$isAuto = $c['kind'] == 1;
	$action = $b . ';sa=edit' . ($c['id_campaign'] ? ';id=' . $c['id_campaign'] : '') . ($isAuto && !$c['id_campaign'] ? ';automation=' . $c['id_automation'] : '');

	template_nl_flash();

	if ($isAuto)
		echo '
	<p class="nl_breadcrumb"><a href="', $b, ';sa=automation;id=', $c['id_automation'], '">&larr; ', nl_e($context['nl_automation']['name']), '</a></p>';

	echo '
	<form id="nl_editor_form" action="', $action, '" method="post" accept-charset="UTF-8" enctype="multipart/form-data"
		data-estimate-url="', $b, ';sa=estimate" data-ai-url="', $b, ';sa=ai" data-session-var="', $context['session_var'], '" data-session-id="', $context['session_id'], '">
		', nl_hidden_session(), '
		<input type="hidden" name="nl_save" value="1">
		<div class="nl_edit_grid">
			<div class="nl_edit_main">
				<div class="cat_bar"><h3 class="catbg">', $c['id_campaign'] ? $txt['nl_edit_campaign'] : ($isAuto ? $txt['nl_new_step'] : $txt['nl_new_campaign']), ' ', $c['id_campaign'] ? nl_status_badge($c) : '', '</h3></div>
				<div class="windowbg nl_fields">
					<dl class="settings">
						<dt><label for="nl_name">', $txt['nl_field_internal_name'], '</label><br><span class="smalltext">', $txt['nl_field_internal_name_desc'], '</span></dt>
						<dd><input type="text" id="nl_name" name="name" value="', nl_e($c['name']), '" maxlength="120" class="nl_wide"></dd>

						<dt><label for="nl_subject">', $txt['nl_field_subject'], '</label></dt>
						<dd>
							<input type="text" id="nl_subject" name="subject" value="', nl_e($c['subject']), '" maxlength="200" class="nl_wide" data-nl-count="70" required>
							<span class="nl_counter" data-for="nl_subject"></span>';
	if ($context['nl_ai'])
		echo '
							<button type="button" class="button nl_ai_btn" data-nl-ai="subjects" data-target="nl_subject">', $txt['nl_ai_subjects'], '</button>';
	echo '
							<div class="nl_ai_out" data-for="nl_subject"></div>
						</dd>';

	if (!$isAuto)
		echo '
						<dt>', $txt['nl_field_ab'], '<br><span class="smalltext">', $txt['nl_field_ab_desc'], '</span></dt>
						<dd>
							<label><input type="checkbox" name="ab_enabled" value="1" id="nl_ab_toggle"', $c['subject_b'] !== '' ? ' checked' : '', '> ', $txt['nl_ab_enable'], '</label>
							<div id="nl_ab_fields" class="nl_sub_fields"', $c['subject_b'] === '' ? ' hidden' : '', '>
								<label for="nl_subject_b">', $txt['nl_field_subject_b'], '</label>
								<input type="text" id="nl_subject_b" name="subject_b" value="', nl_e($c['subject_b']), '" maxlength="200" class="nl_wide">
								<div class="nl_inline">
									<label>', $txt['nl_ab_sample'], ' <input type="number" name="ab_percent" min="5" max="50" value="', $c['ab_percent'] ?: 20, '" class="nl_tiny">% ', $txt['nl_ab_each'], '</label>
									<label>', $txt['nl_ab_wait'], ' <input type="number" name="ab_hours" min="1" max="72" value="', $c['ab_hours'] ?: 4, '" class="nl_tiny"> ', $txt['nl_hours'], '</label>
									<label>', $txt['nl_ab_metric'], ' <select name="ab_metric"><option value="opens"', $c['ab_metric'] !== 'clicks' ? ' selected' : '', '>', $txt['nl_ab_by_opens'], '</option><option value="clicks"', $c['ab_metric'] === 'clicks' ? ' selected' : '', '>', $txt['nl_ab_by_clicks'], '</option></select></label>
								</div>
							</div>
						</dd>';

	echo '
						<dt><label for="nl_preheader">', $txt['nl_field_preheader'], '</label><br><span class="smalltext">', $txt['nl_field_preheader_desc'], '</span></dt>
						<dd>
							<input type="text" id="nl_preheader" name="preheader" value="', nl_e($c['preheader']), '" maxlength="200" class="nl_wide" data-nl-count="90">
							<span class="nl_counter" data-for="nl_preheader"></span>';
	if ($context['nl_ai'])
		echo '
							<button type="button" class="button nl_ai_btn" data-nl-ai="preheader" data-target="nl_preheader">', $txt['nl_ai_preheader'], '</button>';
	echo '
							<div class="nl_ai_out" data-for="nl_preheader"></div>
						</dd>

						<dt><label for="nl_template">', $txt['nl_field_template'], '</label></dt>
						<dd><select id="nl_template" name="template">';
	foreach ($context['nl_templates'] as $k => $label)
		echo '<option value="', nl_e($k), '"', $c['template'] === $k ? ' selected' : '', '>', nl_e($label), '</option>';
	echo '</select> <a href="', $b, ';sa=templates" class="nl_small">', $txt['nl_manage_templates'], '</a></dd>';

	if ($isAuto)
	{
		$days = $c['delay_hours'] % 24 === 0 && $c['delay_hours'] > 0;
		echo '
						<dt><label for="nl_delay">', $txt['nl_field_delay'], '</label><br><span class="smalltext">', $txt['nl_field_delay_desc'], '</span></dt>
						<dd><input type="number" id="nl_delay" name="delay_value" min="0" step="1" value="', $days ? $c['delay_hours'] / 24 : $c['delay_hours'], '" class="nl_tiny">
							<select name="delay_unit"><option value="hours"', !$days ? ' selected' : '', '>', $txt['nl_hours'], '</option><option value="days"', $days ? ' selected' : '', '>', $txt['nl_days'], '</option></select></dd>';
	}
	echo '
					</dl>
				</div>

				<div class="cat_bar"><h3 class="catbg">', $txt['nl_content'], '</h3></div>
				<div class="windowbg">
					<div class="nl_insert_bar">
						<span class="nl_small nl_muted">', $txt['nl_insert'], '</span>';
	foreach ($context['nl_merge'] as $tag)
		echo '<button type="button" class="nl_chip" data-nl-insert="{', $tag, '}" title="', nl_e($txt['nl_tag_' . $tag]), '">{', $tag, '}</button>';
	echo '
						<span class="nl_sep"></span>';
	foreach ($context['nl_blocks'] as $blk)
		echo '<button type="button" class="nl_chip nl_chip_block" data-nl-insert="{block:', $blk, '}" title="', nl_e(isset($txt['nl_blockdesc_' . $blk]) ? $txt['nl_blockdesc_' . $blk] : $blk), '">', nl_e(isset($txt['nl_blockname_' . $blk]) ? $txt['nl_blockname_' . $blk] : $blk), '</button>';
	if ($context['nl_ai'])
		echo '
						<span class="nl_sep"></span>
						<button type="button" class="nl_chip nl_chip_ai" data-nl-ai-draft="1">', $txt['nl_ai_draft'], '</button>
						<button type="button" class="nl_chip nl_chip_ai" data-nl-ai="improve" data-target="body">', $txt['nl_ai_improve'], '</button>';
	echo '
					</div>
					<p class="nl_small nl_muted nl_merge_hint">', $txt['nl_merge_fallback_hint'], '</p>
					<div id="nl_ai_draft_box" class="nl_sub_fields" hidden>
						<label for="nl_ai_brief">', $txt['nl_ai_brief'], '</label>
						<textarea id="nl_ai_brief" rows="3" class="nl_wide" placeholder="', nl_e($txt['nl_ai_brief_ph']), '"></textarea>
						<button type="button" class="button" data-nl-ai="draft" data-target="body">', $txt['nl_ai_write'], '</button>
					</div>
					<div class="nl_ai_out" data-for="body"></div>';

	if ($context['nl_can_html'])
		echo '
					<div class="nl_format">
						<label><input type="radio" name="body_format" value="bbc"', !$context['nl_html_mode'] ? ' checked' : '', '> ', $txt['nl_format_bbc'], '</label>
						<label><input type="radio" name="body_format" value="html"', $context['nl_html_mode'] ? ' checked' : '', '> ', $txt['nl_format_html'], '</label>
						<span class="nl_small nl_muted">', $txt['nl_format_switch_note'], '</span>
					</div>';
	else
		echo '
					<input type="hidden" name="body_format" value="', $context['nl_html_mode'] ? 'html' : 'bbc', '">';

	if ($context['nl_html_mode'])
		echo '
					<textarea id="nl_body_html" name="nl_body_html" rows="22" class="nl_code nl_wide"', !$context['nl_can_html'] ? ' readonly' : '', '>', nl_e($c['body']), '</textarea>';
	else
		template_control_richedit($context['nl_editor_id'], 'smileyBox_message', 'bbcBox_message');

	echo '
				</div>';

	if (!$isAuto && $a['resend_of'] > 0)
		echo '
				<div class="cat_bar"><h3 class="catbg">', $txt['nl_audience'], '</h3></div>
				<div class="windowbg nl_audience">
					<input type="hidden" name="aud_resend_of" value="', (int) $a['resend_of'], '" data-nl-aud>
					<p>', sprintf($txt['nl_aud_resend'], $b . ';sa=report;id=' . (int) $a['resend_of'], nl_e(isset($context['nl_resend_name']) ? $context['nl_resend_name'] : '#' . (int) $a['resend_of'])), '</p>
					<div class="nl_estimate"><span class="nl_muted">', $txt['nl_estimate'], '</span> <strong id="nl_estimate">', $context['nl_estimate'] === null ? '–' : nl_num($context['nl_estimate']), '</strong> <span class="nl_muted">', $txt['nl_estimate_people'], '</span></div>
				</div>';
	elseif (!$isAuto)
	{
		echo '
				<div class="cat_bar"><h3 class="catbg">', $txt['nl_audience'], '</h3></div>
				<div class="windowbg nl_audience">
					<div class="nl_aud_col">
						<h4>', $txt['nl_aud_lists'], '</h4>';
		if (empty($context['nl_lists']))
			echo '
						<p class="nl_muted">', sprintf($txt['nl_aud_no_lists'], $b . ';sa=lists'), '</p>';
		foreach ($context['nl_lists'] as $l)
			echo '
						<label class="nl_check"><input type="checkbox" name="aud_lists[]" value="', $l['id'], '"', in_array($l['id'], $a['lists']) ? ' checked' : '', ' data-nl-aud> ', nl_e($l['name']), ' <span class="nl_muted">(', nl_num($l['members']), ')</span></label>';
		echo '
					</div>
					<div class="nl_aud_col">
						<h4><label><input type="checkbox" name="aud_members" value="1" id="nl_aud_members"', $a['members'] ? ' checked' : '', ' data-nl-aud> ', $txt['nl_aud_members'], '</label></h4>
						<div id="nl_member_filters"', !$a['members'] ? ' class="nl_dim"' : '', '>
							<label for="nl_groups">', $txt['nl_aud_groups'], '</label>
							<select id="nl_groups" name="aud_groups[]" multiple size="5" class="nl_wide" data-nl-aud>';
		foreach ($context['nl_groups'] as $gid => $gname)
			echo '<option value="', $gid, '"', in_array($gid, $a['groups']) ? ' selected' : '', '>', nl_e($gname), '</option>';
		echo '
							</select>
							<span class="nl_small nl_muted">', $txt['nl_aud_groups_desc'], '</span>
							<div class="nl_inline">
								<label>', $txt['nl_aud_posts'], ' <input type="number" name="aud_min_posts" min="0" value="', $a['min_posts'], '" class="nl_tiny" placeholder="0" data-nl-aud> – <input type="number" name="aud_max_posts" min="0" value="', $a['max_posts'], '" class="nl_tiny" placeholder="∞" data-nl-aud></label>
							</div>
							<div class="nl_inline">
								<label>', $txt['nl_aud_registered'], ' <input type="number" name="aud_registered_days" min="0" value="', $a['registered_days'], '" class="nl_tiny" data-nl-aud> ', $txt['nl_days'], '</label>
							</div>
							<div class="nl_inline">
								<label>', $txt['nl_aud_active'], ' <input type="number" name="aud_active_days" min="0" value="', $a['active_days'], '" class="nl_tiny" data-nl-aud> ', $txt['nl_days'], '</label>
								<label>', $txt['nl_aud_inactive'], ' <input type="number" name="aud_inactive_days" min="0" value="', $a['inactive_days'], '" class="nl_tiny" data-nl-aud> ', $txt['nl_days'], '</label>
							</div>';
		if (count($context['nl_languages']) > 1)
		{
			echo '
							<label for="nl_lang">', $txt['nl_aud_language'], '</label>
							<select id="nl_lang" name="aud_language" data-nl-aud><option value="">', $txt['nl_any'], '</option>';
			foreach ($context['nl_languages'] as $k => $name)
				echo '<option value="', nl_e($k), '"', $a['language'] === $k ? ' selected' : '', '>', nl_e($name), '</option>';
			echo '</select>';
		}
		if (!empty($context['nl_clubs']))
		{
			echo '
							<label for="nl_clubs">', $txt['nl_aud_clubs'], '</label>
							<select id="nl_clubs" name="aud_clubs[]" multiple size="4" class="nl_wide" data-nl-aud>';
			foreach ($context['nl_clubs'] as $club)
				echo '<option value="', $club['id'], '"', in_array($club['id'], $a['clubs']) ? ' selected' : '', '>', nl_e($club['name']), ' (', nl_num($club['members']), ')</option>';
			echo '</select>';
		}
		if (!empty($context['nl_trust']))
		{
			echo '
							<label for="nl_trust">', $txt['nl_aud_trust'], '</label>
							<select id="nl_trust" name="aud_trust_min" data-nl-aud><option value="">', $txt['nl_any'], '</option>';
			foreach ($context['nl_trust'] as $lvl => $name)
				if ($lvl > 0)
					echo '<option value="', $lvl, '"', $a['trust_min'] !== '' && (int) $a['trust_min'] === $lvl ? ' selected' : '', '>', sprintf($txt['nl_aud_trust_n'], $lvl, nl_e($name)), '</option>';
			echo '</select>';
		}
		echo '
							<label class="nl_check"><input type="checkbox" name="aud_respect_announce" value="1"', $a['respect_announce'] ? ' checked' : '', ' data-nl-aud> ', $txt['nl_aud_respect'], '</label>
						</div>
						<label class="nl_check"><input type="checkbox" name="aud_skip_unengaged" value="1"', $a['skip_unengaged'] ? ' checked' : '', ' data-nl-aud> ', sprintf($txt['nl_aud_skip_unengaged'], (int) Newsletter::setting('nl_unengaged_after', 10)), '</label>
					</div>
					<div class="nl_estimate"><span class="nl_muted">', $txt['nl_estimate'], '</span> <strong id="nl_estimate">', $context['nl_estimate'] === null ? '–' : nl_num($context['nl_estimate']), '</strong> <span class="nl_muted">', $txt['nl_estimate_people'], '</span></div>
				</div>';
	}

	echo '
				<div class="cat_bar"><h3 class="catbg">', $txt['nl_options'], '</h3></div>
				<div class="windowbg">
					<dl class="settings">
						<dt>', $txt['nl_tracking'], '</dt>
						<dd>
							<label class="nl_check"><input type="checkbox" name="track_opens" value="1"', $c['track_opens'] ? ' checked' : '', '> ', $txt['nl_track_opens_label'], '</label>
							<label class="nl_check"><input type="checkbox" name="track_clicks" value="1"', $c['track_clicks'] ? ' checked' : '', '> ', $txt['nl_track_clicks_label'], '</label>
						</dd>';
	if (!$isAuto)
		echo '
						<dt>', $txt['nl_archive'], '</dt>
						<dd><label class="nl_check"><input type="checkbox" name="is_public" value="1"', $c['is_public'] ? ' checked' : '', '> ', $txt['nl_is_public_label'], '</label></dd>';
	echo '
						<dt><label for="nl_from_name">', $txt['nl_field_from_name'], '</label></dt>
						<dd><input type="text" id="nl_from_name" name="from_name" value="', nl_e($c['from_name']), '" maxlength="80" placeholder="', nl_e(Newsletter::setting('nl_from_name', '')), '"></dd>
						<dt><label for="nl_reply_to">', $txt['nl_field_reply_to'], '</label></dt>
						<dd><input type="email" id="nl_reply_to" name="reply_to" value="', nl_e($c['reply_to']), '" maxlength="255" placeholder="', nl_e(Newsletter::setting('nl_reply_to', '')), '"></dd>
					</dl>
				</div>
			</div>

			<aside class="nl_edit_side">
				<div class="windowbg nl_side_box">
					<button type="submit" name="nl_action" value="save" class="button nl_full">', $txt['nl_save_draft'], '</button>
					', $c['id_campaign'] ? '<a href="#nl_preview" class="button nl_full nl_btn2">' . $txt['nl_preview'] . '</a>' : '', '
				</div>';

	if ($c['id_campaign'])
	{
		echo '
				<div class="windowbg nl_side_box">
					<h4>', $txt['nl_send_test'], '</h4>
					<input type="text" name="test_email" value="', nl_e($context['nl_test_email']), '" class="nl_wide" placeholder="you@example.com">
					<span class="nl_small nl_muted">', $txt['nl_send_test_desc'], '</span>
					<button type="submit" name="nl_action" value="test" class="button nl_full">', $txt['nl_send_test_btn'], '</button>
				</div>';

		if (!empty($context['nl_checks']))
		{
			echo '
				<div class="windowbg nl_side_box">
					<h4>', $txt['nl_checklist'], '</h4>
					<ul class="nl_checks">';
			foreach ($context['nl_checks'] as $chk)
				echo '<li class="nl_chk_', $chk[0], '">', $chk[1], '</li>';
			echo '
					</ul>
				</div>';
		}

		if (!$isAuto)
		{
			echo '
				<div class="windowbg nl_side_box">
					<h4>', $txt['nl_send'], '</h4>';
			if ($c['status'] == 1)
				echo '
					<p>', sprintf($txt['nl_scheduled_for'], timeformat($c['scheduled'])), '</p>
					<button type="submit" name="nl_action" value="unschedule" class="button nl_full nl_btn2">', $txt['nl_unschedule'], '</button>';
			else
				echo '
					<button type="submit" name="nl_action" value="send" class="button nl_full nl_btn_primary" data-nl-confirm="', nl_e($txt['nl_confirm_send']), '">', $txt['nl_send_now'], '</button>
					<label for="nl_when" class="nl_small">', $txt['nl_or_schedule'], '</label>
					<input type="datetime-local" id="nl_when" name="schedule_at" class="nl_wide">
					<span class="nl_small nl_muted">', $txt['nl_your_timezone'], '</span>
					<button type="submit" name="nl_action" value="schedule" class="button nl_full nl_btn2">', $txt['nl_schedule'], '</button>';
			echo '
				</div>';
		}

		echo '
				<div class="nl_side_links nl_small">
					<a href="', $b, ';sa=campaign;do=duplicate;id=', $c['id_campaign'], ';', nl_sess(), '">', $txt['nl_duplicate'], '</a> &middot;
					<a href="', $b, ';sa=campaign;do=delete;id=', $c['id_campaign'], ';', nl_sess(), '" data-nl-confirm="', nl_e($txt['nl_confirm_delete']), '" class="nl_danger_link">', $txt['nl_delete'], '</a>
				</div>';
	}

	echo '
			</aside>
		</div>
	</form>';

	if ($c['id_campaign'])
	{
		echo '
	<div class="cat_bar" id="nl_preview"><h3 class="catbg">', $txt['nl_preview'], '</h3></div>
	<div class="windowbg nl_preview_wrap">
		<div class="nl_device_bar">
			<button type="button" class="nl_pill active" data-nl-device="desktop">', $txt['nl_desktop'], '</button>
			<button type="button" class="nl_pill" data-nl-device="mobile">', $txt['nl_mobile'], '</button>';
		if ($c['subject_b'] !== '')
			echo '
			<button type="button" class="nl_pill" data-nl-variant="1">A</button>
			<button type="button" class="nl_pill" data-nl-variant="2">B</button>';
		echo '
			<span class="nl_muted nl_small">', $txt['nl_preview_note'], '</span>
		</div>
		<div class="nl_inbox_line"><strong>', nl_e(Newsletter::setting('nl_from_name', '') ?: un_htmlspecialchars($GLOBALS['mbname'])), '</strong> <span>', nl_e($c['subject']), '</span> <span class="nl_muted">– ', nl_e($c['preheader']), '</span></div>
		<iframe id="nl_preview_frame" class="nl_preview_frame" src="', $b, ';sa=preview;id=', $c['id_campaign'], '" data-base="', $b, ';sa=preview;id=', $c['id_campaign'], '" title="', $txt['nl_preview'], '" sandbox=""></iframe>
	</div>';
	}
}

/* ----------------------------------------------------------------------
 * Report
 * -------------------------------------------------------------------- */

function template_nl_admin_report()
{
	global $context, $txt, $scripturl;

	$c = $context['nl_campaign'];
	$k = $context['nl_kpi'];
	$b = $context['nl_base'];
	$id = $c['id_campaign'];
	$isAuto = $c['kind'] == 1;

	template_nl_flash();

	if ($isAuto && $context['nl_automation'])
		echo '
	<p class="nl_breadcrumb"><a href="', $b, ';sa=automation;id=', $c['id_automation'], '">&larr; ', nl_e($context['nl_automation']['name']), '</a></p>';

	echo '
	<div class="cat_bar"><h3 class="catbg">', nl_e($c['name']), ' ', nl_status_badge($c), '</h3></div>
	<div class="windowbg nl_report_head">
		<div>
			<div class="nl_subject_line">', nl_e($c['subject']), $c['subject_b'] !== '' ? ' <span class="nl_muted">/ ' . nl_e($c['subject_b']) . '</span>' : '', '</div>
			<div class="nl_muted nl_small">', $c['started'] ? sprintf($txt['nl_started_at'], timeformat($c['started'])) : '', $c['finished'] ? ' &middot; ' . sprintf($txt['nl_finished_at'], timeformat($c['finished'])) : '', '</div>
		</div>
		<div class="nl_report_actions">';
	if (!$isAuto)
	{
		if ($c['status'] == 2)
			echo '
			<a class="button" href="', $b, ';sa=campaign;do=batch;id=', $id, ';', nl_sess(), '">', $txt['nl_send_batch'], '</a>
			<a class="button" href="', $b, ';sa=campaign;do=pause;id=', $id, ';', nl_sess(), '">', $txt['nl_pause'], '</a>';
		if ($c['status'] == 4)
			echo '
			<a class="button" href="', $b, ';sa=campaign;do=resume;id=', $id, ';', nl_sess(), '">', $txt['nl_resume'], '</a>';
		if (in_array($c['status'], array(2, 4)))
			echo '
			<a class="button" href="', $b, ';sa=campaign;do=cancel;id=', $id, ';', nl_sess(), '" data-nl-confirm="', nl_e($txt['nl_confirm_cancel']), '">', $txt['nl_cancel'], '</a>';
		if ($c['is_public'] && $c['status'] == 3)
			echo '
			<a class="button" href="', $scripturl, '?action=newsletters;sa=view;id=', $id, '">', $txt['nl_view_archive'], '</a>';
		if (!empty($context['nl_can_resend']) && $context['nl_resend_count'] > 0)
			echo '
			<a class="button" href="', $b, ';sa=campaign;do=resend;id=', $id, ';', nl_sess(), '" title="', nl_e($txt['nl_resend_desc']), '">', sprintf($txt['nl_resend_btn'], nl_num($context['nl_resend_count'])), '</a>';
	}
	else
		echo '
			<a class="button" href="', $b, ';sa=edit;id=', $id, '">', $txt['nl_edit'], '</a>';
	echo '
			<a class="button" href="', $b, ';sa=campaign;do=duplicate;id=', $id, ';', nl_sess(), '">', $txt['nl_duplicate'], '</a>
			<a class="button" href="', $b, ';sa=report;id=', $id, ';export">', $txt['nl_export_csv'], '</a>
		</div>
	</div>';

	if (in_array($c['status'], array(2, 4)) && !$isAuto)
		echo '
	<div class="windowbg">
		<div class="nl_progress"><div class="nl_progress_bar" style="width:', $k['progress'], '%"></div></div>
		<div class="nl_small nl_muted">', sprintf($txt['nl_progress'], $k['progress'], nl_num($k['sent']), nl_num($k['total']), nl_num($k['waiting'])), '</div>
	</div>';

	echo '
	<div class="nl_tiles">
		', nl_tile(nl_num($k['sent']), $txt['nl_kpi_delivered'], $k['failed'] ? sprintf($txt['nl_kpi_failed_n'], nl_num($k['failed'])) : ($k['skipped'] ? sprintf($txt['nl_kpi_skipped_n'], nl_num($k['skipped'])) : ''), true), '
		', nl_tile($k['open_rate'] . '%', $txt['nl_kpi_opens'], sprintf($txt['nl_kpi_people_n'], nl_num($k['opens']))), '
		', nl_tile($k['click_rate'] . '%', $txt['nl_kpi_clicks'], sprintf($txt['nl_kpi_cto_n'], $k['cto'])), '
		', nl_tile($k['unsub_rate'] . '%', $txt['nl_kpi_unsubs'], sprintf($txt['nl_kpi_people_n'], nl_num($k['unsubs']))), '
		', nl_tile(nl_num($k['bounces']), $txt['nl_kpi_bounces']), '
	</div>';

	if (!$c['track_opens'])
		echo '
	<div class="noticebox">', $txt['nl_opens_off_note'], '</div>';

	if (!empty($context['nl_reasons']))
	{
		$all = max(1, array_sum($context['nl_reasons']));
		echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['nl_why_report'], '</h3></div>
	<div class="windowbg">';
		foreach ($context['nl_reasons'] as $r => $n)
			echo '
		<div class="nl_link_row"><div class="nl_link_url">', $txt['nl_why_' . $r], '</div><div class="nl_link_bar"><span style="width:', round($n / $all * 100), '%"></span></div><div class="nl_num nl_small">', nl_num($n), '</div></div>';
		echo '
	</div>';
	}

	if ($context['nl_ab'])
	{
		$r = $context['nl_ab'];
		echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['nl_ab_results'], '</h3></div>
	<div class="windowbg">
		<table class="table_grid nl_table">
			<thead><tr class="title_bar"><th></th><th>', $txt['nl_field_subject'], '</th><th class="nl_num">', $txt['nl_col_sent'], '</th><th class="nl_num">', $txt['nl_col_opens'], '</th><th class="nl_num">', $txt['nl_col_clicks'], '</th></tr></thead><tbody>';
		foreach (array(1 => 'A', 2 => 'B') as $v => $label)
			echo '
				<tr class="windowbg', $c['ab_winner'] == $v ? ' nl_winner' : '', '"><td><strong>', $label, '</strong>', $c['ab_winner'] == $v ? ' <span class="nl_badge nl_badge_sent">' . $txt['nl_ab_winner'] . '</span>' : '', '</td><td>', nl_e($v == 2 ? $c['subject_b'] : $c['subject']), '</td><td class="nl_num">', nl_num($r[$v]['sent']), '</td><td class="nl_num">', nl_pct($r[$v]['opens'], $r[$v]['sent']), '</td><td class="nl_num">', nl_pct($r[$v]['clicks'], $r[$v]['sent']), '</td></tr>';
		echo '
			</tbody></table>
		<p class="nl_small">', $c['ab_winner'] ? sprintf($txt['nl_ab_decided'], $c['ab_winner'] == 2 ? 'B' : 'A', timeformat($c['ab_decided'])) : sprintf($txt['nl_ab_pending'], $c['ab_hours'], $txt['nl_ab_by_' . ($c['ab_metric'] === 'clicks' ? 'clicks' : 'opens')]), '</p>';
		if (!$c['ab_winner'] && $c['status'] == 2)
			echo '
		<a class="button" href="', $b, ';sa=campaign;do=decide;id=', $id, ';', nl_sess(), '">', $txt['nl_ab_decide_now'], '</a>';
		echo '
	</div>';
	}

	// Timeline
	$max = 1;
	foreach ($context['nl_hours'] as $h)
		$max = max($max, $h['o'], $h['c']);
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['nl_timeline'], '</h3></div>
	<div class="windowbg nl_chart_wrap">
		<div class="nl_bars nl_bars_48" role="img" aria-label="', $txt['nl_timeline'], '">';
	foreach ($context['nl_hours'] as $i => $h)
		echo '
			<div class="nl_bar_col" title="', sprintf($txt['nl_timeline_hour'], $i + 1, $h['o'], $h['c']), '"><div class="nl_bar nl_bar_in" style="height:', round($h['o'] / $max * 100), '%"></div><div class="nl_bar nl_bar_click" style="height:', round($h['c'] / $max * 100), '%"></div></div>';
	echo '
		</div>
		<div class="nl_legend"><span class="nl_key nl_key_in"></span> ', $txt['nl_col_opens'], ' <span class="nl_key nl_key_click"></span> ', $txt['nl_col_clicks'], ' <span class="nl_muted">', $txt['nl_timeline_note'], '</span></div>
	</div>

	<div class="nl_two_col">
		<div>
			<div class="cat_bar"><h3 class="catbg">', $txt['nl_top_links'], '</h3></div>
			<div class="windowbg">';
	if (empty($context['nl_links']))
		echo '<p class="nl_muted">', $txt['nl_no_clicks'], '</p>';
	else
	{
		$top = max(1, $context['nl_links'][0]['clicks']);
		foreach ($context['nl_links'] as $l)
			echo '
				<div class="nl_link_row"><div class="nl_link_url"><a href="', nl_e($l['url']), '" target="_blank" rel="noopener noreferrer">', nl_e(mb_strimwidth(preg_replace('~^https?://~', '', $l['url']), 0, 70, '…')), '</a></div>
				<div class="nl_link_bar"><span style="width:', round($l['clicks'] / $top * 100), '%"></span></div><div class="nl_num nl_small">', sprintf($txt['nl_link_clicks'], nl_num($l['clicks']), nl_num($l['people'])), '</div></div>';
	}
	echo '
			</div>
		</div>
		<div>
			<div class="cat_bar"><h3 class="catbg">', $txt['nl_recent_activity'], '</h3></div>
			<div class="windowbg">';
	if (empty($context['nl_activity']))
		echo '<p class="nl_muted">', $txt['nl_no_activity'], '</p>';
	else
	{
		echo '<ul class="nl_activity">';
		foreach ($context['nl_activity'] as $e)
			echo '<li><span class="nl_ev nl_ev_', (int) $e['type'], '">', $txt['nl_ev_' . (int) $e['type']], '</span> ', $e['id_subscriber'] ? '<a href="' . $b . ';sa=subscriber;id=' . $e['id_subscriber'] . '">' . nl_e($e['email']) . '</a>' : '<em>' . $txt['nl_deleted'] . '</em>', ' <span class="nl_muted nl_small">', timeformat((int) $e['time']), '</span></li>';
		echo '</ul>';
	}
	echo '
			</div>
		</div>
	</div>';
}

/* ----------------------------------------------------------------------
 * Automations
 * -------------------------------------------------------------------- */

function nl_trigger_text(array $a, array $lists)
{
	global $txt;

	if ($a['trigger_type'] === 'registered')
		return $txt['nl_trigger_registered'];
	if ($a['trigger_type'] === 'inactive')
		return sprintf($txt['nl_trigger_inactive_n'], $a['trigger_value']);
	return $a['id_list'] > 0 && isset($lists[$a['id_list']]) ? sprintf($txt['nl_trigger_subscribed_list'], nl_e($lists[$a['id_list']]['name'])) : $txt['nl_trigger_subscribed_any'];
}

function template_nl_admin_automations()
{
	global $context, $txt;

	$b = $context['nl_base'];
	template_nl_flash();

	echo '
	<div class="nl_toolbar"><p class="nl_muted">', $txt['nl_automations_desc'], '</p><a class="button" href="', $b, ';sa=automation">', $txt['nl_new_automation'], '</a></div>';

	if (empty($context['nl_automations']))
	{
		echo '
	<div class="windowbg nl_empty">
		<h4>', $txt['nl_auto_empty_title'], '</h4>
		<ul class="nl_ideas"><li>', $txt['nl_auto_idea_welcome'], '</li><li>', $txt['nl_auto_idea_member'], '</li><li>', $txt['nl_auto_idea_winback'], '</li></ul>
		<a class="button" href="', $b, ';sa=automation">', $txt['nl_new_automation'], '</a>
	</div>';
		return;
	}

	echo '
	<table class="table_grid nl_table">
		<thead><tr class="title_bar"><th>', $txt['nl_col_name'], '</th><th>', $txt['nl_col_trigger'], '</th><th class="nl_num">', $txt['nl_col_steps'], '</th><th class="nl_num">', $txt['nl_col_enrolled'], '</th><th class="nl_num">', $txt['nl_col_opens'], '</th><th>', $txt['nl_col_status'], '</th><th></th></tr></thead><tbody>';
	foreach ($context['nl_automations'] as $a)
		echo '
			<tr class="windowbg">
				<td><a href="', $b, ';sa=automation;id=', $a['id_automation'], '"><strong>', nl_e($a['name']), '</strong></a></td>
				<td>', nl_trigger_text($a, $context['nl_lists']), '</td>
				<td class="nl_num">', nl_num($a['steps']), '</td>
				<td class="nl_num">', nl_num($a['enrolled']), '</td>
				<td class="nl_num">', nl_pct($a['opens'], $a['sent']), '</td>
				<td>', $a['enabled'] ? '<span class="nl_badge nl_badge_live">' . $txt['nl_status_live'] . '</span>' : '<span class="nl_badge nl_badge_paused">' . $txt['nl_status_paused'] . '</span>', '</td>
				<td class="nl_row_actions"><a href="', $b, ';sa=automation;do=toggle;id=', $a['id_automation'], ';', nl_sess(), '">', $a['enabled'] ? $txt['nl_pause'] : $txt['nl_turn_on'], '</a></td>
			</tr>';
	echo '
		</tbody></table>';
}

function template_nl_admin_automation()
{
	global $context, $txt;

	$a = $context['nl_auto'];
	$b = $context['nl_base'];
	$id = $a['id_automation'];
	template_nl_flash();

	echo '
	<p class="nl_breadcrumb"><a href="', $b, ';sa=automations">&larr; ', $txt['nl_tab_automations'], '</a></p>
	<form action="', $b, ';sa=automation;do=save', $id ? ';id=' . $id : '', '" method="post" accept-charset="UTF-8">
		', nl_hidden_session(), '
		<div class="cat_bar"><h3 class="catbg">', $id ? nl_e($a['name']) : $txt['nl_new_automation'], '</h3></div>
		<div class="windowbg">
			<dl class="settings">
				<dt><label for="nl_aname">', $txt['nl_col_name'], '</label></dt>
				<dd><input type="text" id="nl_aname" name="name" value="', nl_e($a['name']), '" maxlength="120" class="nl_wide" required></dd>
				<dt>', $txt['nl_col_trigger'], '</dt>
				<dd>
					<label class="nl_check"><input type="radio" name="trigger_type" value="subscribed"', $a['trigger_type'] === 'subscribed' ? ' checked' : '', '> ', $txt['nl_trigger_subscribed'], '</label>
					<div class="nl_sub_fields"><select name="id_list"><option value="0">', $txt['nl_any_list'], '</option>';
	foreach ($context['nl_lists'] as $l)
		echo '<option value="', $l['id'], '"', $a['id_list'] == $l['id'] ? ' selected' : '', '>', nl_e($l['name']), '</option>';
	echo '</select></div>
					<label class="nl_check"><input type="radio" name="trigger_type" value="registered"', $a['trigger_type'] === 'registered' ? ' checked' : '', '> ', $txt['nl_trigger_registered'], '</label>
					<label class="nl_check"><input type="radio" name="trigger_type" value="inactive"', $a['trigger_type'] === 'inactive' ? ' checked' : '', '> ', $txt['nl_trigger_inactive'], '</label>
					<div class="nl_sub_fields"><input type="number" name="trigger_value" min="7" max="3650" value="', (int) $a['trigger_value'], '" class="nl_tiny"> ', $txt['nl_days'], '</div>
					<span class="smalltext">', $txt['nl_trigger_note'], '</span>
				</dd>
				<dt>', $txt['nl_col_status'], '</dt>
				<dd><label class="nl_check"><input type="checkbox" name="enabled" value="1"', $a['enabled'] ? ' checked' : '', '> ', $txt['nl_auto_enabled'], '</label></dd>
			</dl>
			<div class="righttext"><input type="submit" class="button" value="', $txt['nl_save'], '"></div>
		</div>
	</form>';

	if (!$id)
		return;

	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['nl_steps'], ' <span class="nl_muted nl_small">', sprintf($txt['nl_enrolled_n'], nl_num($context['nl_auto_enrolled'])), '</span></h3></div>
	<div class="windowbg">
		<ol class="nl_steps">';
	foreach ($context['nl_steps'] as $s)
	{
		$delay = $s['delay_hours'] === 0 ? $txt['nl_delay_immediately'] : ($s['delay_hours'] % 24 === 0 ? sprintf($txt['nl_delay_days'], $s['delay_hours'] / 24) : sprintf($txt['nl_delay_hours'], $s['delay_hours']));
		echo '
			<li>
				<div class="nl_step_when">', $delay, '</div>
				<div class="nl_step_body">
					<a href="', $b, ';sa=edit;id=', $s['id_campaign'], '"><strong>', nl_e($s['subject']), '</strong></a>
					<div class="nl_small nl_muted">', sprintf($txt['nl_step_stats'], nl_num($s['num_sent']), nl_pct($s['num_opens'], $s['num_sent']), nl_pct($s['num_clicks'], $s['num_sent'])), '</div>
				</div>
				<div class="nl_row_actions nl_small"><a href="', $b, ';sa=report;id=', $s['id_campaign'], '">', $txt['nl_report'], '</a> &middot; <a href="', $b, ';sa=edit;id=', $s['id_campaign'], '">', $txt['nl_edit'], '</a> &middot; <a href="', $b, ';sa=campaign;do=delete;id=', $s['id_campaign'], ';', nl_sess(), '" data-nl-confirm="', nl_e($txt['nl_confirm_delete']), '" class="nl_danger_link">', $txt['nl_delete'], '</a></div>
			</li>';
	}
	echo '
		</ol>
		', empty($context['nl_steps']) ? '<p class="nl_muted">' . $txt['nl_no_steps'] . '</p>' : '', '
		<a class="button" href="', $b, ';sa=edit;automation=', $id, '">', $txt['nl_add_step'], '</a>
		<a class="button nl_btn2 floatright" href="', $b, ';sa=automation;do=delete;id=', $id, ';', nl_sess(), '" data-nl-confirm="', nl_e($txt['nl_confirm_delete_auto']), '">', $txt['nl_delete'], '</a>
	</div>';
}

/* ----------------------------------------------------------------------
 * Subscribers
 * -------------------------------------------------------------------- */

function template_nl_admin_subscribers()
{
	global $context, $txt;

	$b = $context['nl_base'];
	$f = $context['nl_filters'];
	template_nl_flash();

	echo '
	<div class="nl_toolbar">
		<form action="', $b, '" method="get" class="nl_inline nl_search">
			<input type="hidden" name="action" value="admin"><input type="hidden" name="area" value="newsletterstudio"><input type="hidden" name="sa" value="subscribers">
			<input type="search" name="q" value="', nl_e($f['q']), '" placeholder="', $txt['nl_search_subs'], '">
			<select name="status"><option value="">', $txt['nl_any_status'], '</option>';
	foreach (array(1 => 'active', 0 => 'pending', 2 => 'unsubscribed', 3 => 'bounced', 4 => 'complained') as $k => $label)
		echo '<option value="', $k, '"', $f['status'] === $k ? ' selected' : '', '>', $txt['nl_sub_' . $label], '</option>';
	echo '</select>
			<select name="list"><option value="0">', $txt['nl_any_list'], '</option>';
	foreach ($context['nl_lists'] as $l)
		echo '<option value="', $l['id'], '"', $f['list'] === $l['id'] ? ' selected' : '', '>', nl_e($l['name']), '</option>';
	echo '</select>
			<select name="source"><option value="">', $txt['nl_any_source'], '</option>';
	foreach (array('form', 'import', 'admin', 'member', 'profile', 'prefs') as $src)
		echo '<option value="', $src, '"', $f['source'] === $src ? ' selected' : '', '>', $txt['nl_source_' . $src], '</option>';
	echo '</select>
			<label class="nl_check"><input type="checkbox" name="unengaged" value="1"', $f['unengaged'] ? ' checked' : '', '> ', $txt['nl_unengaged_only'], '</label>
			<input type="submit" class="button" value="', $txt['nl_filter'], '">
		</form>
		<div>
			<a class="button" href="', $b, ';sa=import">', $txt['nl_import'], '</a>
			<a class="button" href="', $b, ';sa=export;status=', $f['status'] >= 0 ? $f['status'] : '', ';list=', $f['list'], ';', nl_sess(), '">', $txt['nl_export_csv'], '</a>
			<button type="button" class="button" data-nl-toggle="nl_add_sub">', $txt['nl_add_subscriber'], '</button>
		</div>
	</div>

	<form id="nl_add_sub" action="', $b, ';sa=subscribers" method="post" class="windowbg nl_add_box" hidden accept-charset="UTF-8">
		', nl_hidden_session(), '
		<div class="nl_inline">
			<label>', $txt['nl_field_email'], ' <input type="email" name="email" required></label>
			<label>', $txt['nl_field_name'], ' <input type="text" name="name" maxlength="80"></label>
		</div>
		<div class="nl_inline">';
	foreach ($context['nl_lists'] as $l)
		echo '<label class="nl_check"><input type="checkbox" name="lists[]" value="', $l['id'], '"> ', nl_e($l['name']), '</label>';
	echo '
		</div>
		<label class="nl_check"><input type="checkbox" name="confirmed" value="1" data-nl-toggle-check="nl_add_note"> ', $txt['nl_add_confirmed'], '</label>
		<div id="nl_add_note" hidden><label>', $txt['nl_consent_note'], ' <input type="text" name="consent_note" maxlength="500" class="nl_wide" placeholder="', nl_e($txt['nl_consent_note_ph']), '"></label></div>
		<span class="nl_small nl_muted">', $txt['nl_add_desc'], '</span>
		<div><input type="submit" name="add_subscriber" class="button" value="', $txt['nl_add_subscriber'], '"></div>
	</form>

	<form action="', $b, ';sa=subscribers', $f['qs'], '" method="post" accept-charset="UTF-8">
		', nl_hidden_session(), '
		<table class="table_grid nl_table">
			<thead><tr class="title_bar">
				<th class="nl_cb"><input type="checkbox" data-nl-check-all="ids[]"></th>
				<th>', $txt['nl_field_email'], '</th><th>', $txt['nl_field_name'], '</th><th>', $txt['nl_col_status'], '</th><th>', $txt['nl_col_source'], '</th><th>', $txt['nl_col_added'], '</th><th>', $txt['nl_col_engagement'], '</th>
			</tr></thead><tbody>';
	if (empty($context['nl_subscribers']))
		echo '
				<tr class="windowbg"><td colspan="7" class="centertext">', $txt['nl_no_subscribers'], '</td></tr>';
	foreach ($context['nl_subscribers'] as $s)
	{
		$eng = $s['last_click'] ? sprintf($txt['nl_eng_clicked'], timeformat((int) $s['last_click'], false)) : ($s['last_open'] ? sprintf($txt['nl_eng_opened'], timeformat((int) $s['last_open'], false)) : ((int) $s['since_engaged'] > 0 ? sprintf($txt['nl_eng_none_n'], (int) $s['since_engaged']) : '–'));
		echo '
				<tr class="windowbg">
					<td class="nl_cb"><input type="checkbox" name="ids[]" value="', $s['id_subscriber'], '"></td>
					<td><a href="', $b, ';sa=subscriber;id=', $s['id_subscriber'], '">', nl_e($s['email']), '</a>', $s['id_member'] ? ' <a href="' . $GLOBALS['scripturl'] . '?action=profile;u=' . $s['id_member'] . '" class="nl_badge nl_badge_member" title="' . nl_e($s['member_name']) . '">' . $txt['nl_member'] . '</a>' : '', '</td>
					<td>', nl_e($s['name']), '</td>
					<td>', nl_sub_badge($s['status']), '</td>
					<td class="nl_small">', isset($txt['nl_source_' . $s['source']]) ? $txt['nl_source_' . $s['source']] : nl_e($s['source']), '</td>
					<td class="nl_small">', timeformat((int) $s['created'], false), '</td>
					<td class="nl_small">', $eng, '</td>
				</tr>';
	}
	echo '
			</tbody>
		</table>
		<div class="pagesection">
			<div class="pagelinks floatleft">', $context['page_index'], ' <span class="nl_muted">', sprintf($txt['nl_total_n'], nl_num($context['nl_total'])), '</span></div>
			<div class="floatright nl_inline">
				<select name="bulk">
					<option value="">', $txt['nl_bulk_choose'], '</option>
					<option value="add_list">', $txt['nl_bulk_add_list'], '</option>
					<option value="remove_list">', $txt['nl_bulk_remove_list'], '</option>
					<option value="activate">', $txt['nl_bulk_activate'], '</option>
					<option value="confirm">', $txt['nl_bulk_confirm'], '</option>
					<option value="unsubscribe">', $txt['nl_bulk_unsubscribe'], '</option>
					<option value="suppress">', $txt['nl_bulk_suppress'], '</option>
					<option value="delete">', $txt['nl_bulk_delete'], '</option>
					<option value="erase">', $txt['nl_bulk_erase'], '</option>
				</select>
				<select name="bulk_list"><option value="0">', $txt['nl_bulk_list'], '</option>';
	foreach ($context['nl_lists'] as $l)
		echo '<option value="', $l['id'], '">', nl_e($l['name']), '</option>';
	echo '</select>
				<input type="submit" class="button" value="', $txt['nl_apply'], '" data-nl-confirm="', nl_e($txt['nl_confirm_bulk']), '">
			</div>
		</div>
	</form>';
}

function template_nl_admin_subscriber()
{
	global $context, $txt, $scripturl;

	$s = $context['nl_sub'];
	$b = $context['nl_base'];
	template_nl_flash();

	echo '
	<p class="nl_breadcrumb"><a href="', $b, ';sa=subscribers">&larr; ', $txt['nl_tab_subscribers'], '</a></p>
	<div class="nl_two_col">
		<div>
			<form action="', $b, ';sa=subscriber;id=', $s['id_subscriber'], '" method="post" accept-charset="UTF-8">
				', nl_hidden_session(), '
				<div class="cat_bar"><h3 class="catbg">', nl_e($s['email']), ' ', nl_sub_badge($s['status']), '</h3></div>
				<div class="windowbg">
					<dl class="settings">
						<dt>', $txt['nl_field_name'], '</dt><dd><input type="text" name="name" value="', nl_e($s['name']), '" maxlength="80"></dd>
						<dt>', $txt['nl_col_status'], '</dt><dd><select name="status">';
	foreach (array(1 => 'active', 0 => 'pending', 2 => 'unsubscribed', 3 => 'bounced', 4 => 'complained') as $k => $label)
		echo '<option value="', $k, '"', $s['status'] === $k ? ' selected' : '', '>', $txt['nl_sub_' . $label], '</option>';
	echo '</select>', $context['nl_sub_suppressed'] ? '<div class="nl_small nl_warn">' . sprintf($txt['nl_on_suppression'], $txt['nl_reason_' . $context['nl_sub_suppressed']]) . '</div>' : '', '</dd>
						<dt>', $txt['nl_tab_lists'], '</dt><dd>';
	foreach ($context['nl_lists'] as $l)
		echo '<label class="nl_check"><input type="checkbox" name="lists[]" value="', $l['id'], '"', in_array($l['id'], $context['nl_sub_lists']) ? ' checked' : '', '> ', nl_e($l['name']), '</label>';
	echo '</dd>
						<dt>', $txt['nl_member'], '</dt><dd>', $s['id_member'] ? '<a href="' . $scripturl . '?action=profile;u=' . $s['id_member'] . '">#' . $s['id_member'] . '</a>' : '–', '</dd>
						<dt>', $txt['nl_col_source'], '</dt><dd>', isset($txt['nl_source_' . $s['source']]) ? $txt['nl_source_' . $s['source']] : nl_e($s['source']), '</dd>
						<dt>', $txt['nl_col_added'], '</dt><dd>', timeformat($s['created']), $s['confirmed'] ? '<br><span class="nl_small">' . sprintf($txt['nl_confirmed_at'], timeformat($s['confirmed'])) . '</span>' : '', '</dd>
						<dt>', $txt['nl_consent'], '</dt><dd class="nl_small">', $s['consent_text'] !== '' ? nl_e($s['consent_text']) : '–', $s['consent_ip'] !== '' ? '<br>' . nl_e($s['consent_ip']) : '', $s['consent_time'] ? '<br>' . timeformat((int) $s['consent_time']) : '', '</dd>
						<dt>', $txt['nl_bounces'], '</dt><dd>', (int) $s['bounces'], '</dd>
					</dl>
					<div class="righttext"><input type="submit" name="save_subscriber" class="button" value="', $txt['nl_save'], '"></div>
				</div>
			</form>
		</div>
		<div>
			<div class="cat_bar"><h3 class="catbg">', $txt['nl_history'], '</h3></div>
			<div class="windowbg">';
	if (empty($context['nl_history']))
		echo '<p class="nl_muted">', $txt['nl_no_history'], '</p>';
	else
	{
		echo '<ul class="nl_activity">';
		$qnames = array(0 => 'queued', 1 => 'sent', 2 => 'failed', 3 => 'skipped', 7 => 'queued', 9 => 'queued');
		foreach ($context['nl_history'] as $h)
		{
			$state = $qnames[(int) $h['status']];
			echo '<li><a href="', $b, ';sa=report;id=', $h['id_campaign'], '">', nl_e(in_array((int) $h['variant'], array(2, 4)) ? $h['subject_b'] : $h['subject']), '</a> <span class="nl_badge nl_q_', $state, '">', $txt['nl_q_' . $state], '</span>',
				$h['opened'] ? ' <span class="nl_ev nl_ev_1">' . $txt['nl_ev_1'] . '</span>' : '', $h['clicked'] ? ' <span class="nl_ev nl_ev_2">' . $txt['nl_ev_2'] . '</span>' : '',
				'<div class="nl_small nl_muted">', $h['sent_time'] ? timeformat((int) $h['sent_time']) : ($h['due'] ? sprintf($txt['nl_due_at'], timeformat((int) $h['due'])) : ''), '</div></li>';
		}
		echo '</ul>';
	}
	echo '
			</div>
		</div>
	</div>';
}

function template_nl_admin_import()
{
	global $context, $txt;

	$b = $context['nl_base'];
	template_nl_flash();

	echo '
	<p class="nl_breadcrumb"><a href="', $b, ';sa=subscribers">&larr; ', $txt['nl_tab_subscribers'], '</a></p>
	<form action="', $b, ';sa=import" method="post" enctype="multipart/form-data" accept-charset="UTF-8">
		', nl_hidden_session(), '
		<div class="cat_bar"><h3 class="catbg">', $txt['nl_import'], '</h3></div>
		<div class="windowbg">
			<p>', $txt['nl_import_desc'], '</p>
			<dl class="settings">
				<dt>', $txt['nl_import_file'], '</dt><dd><input type="file" name="csv" accept=".csv,.txt,.tsv,text/csv,text/plain"></dd>
				<dt>', $txt['nl_import_paste'], '<br><span class="smalltext">', $txt['nl_import_paste_desc'], '</span></dt>
				<dd><textarea name="paste" rows="8" class="nl_wide nl_code" placeholder="email,name&#10;sam@example.com,Sam Taylor&#10;Alex &lt;alex@example.com&gt;"></textarea></dd>
				<dt>', $txt['nl_import_lists'], '</dt><dd>';
	if (empty($context['nl_lists']))
		echo '<span class="nl_warn">', sprintf($txt['nl_aud_no_lists'], $b . ';sa=lists'), '</span>';
	foreach ($context['nl_lists'] as $l)
		echo '<label class="nl_check"><input type="checkbox" name="lists[]" value="', $l['id'], '"> ', nl_e($l['name']), '</label>';
	echo '</dd>
				<dt>', $txt['nl_import_consent'], '</dt>
				<dd>
					<label class="nl_check"><input type="radio" name="mode" value="confirm" checked> ', $txt['nl_import_mode_confirm'], '</label>
					<label class="nl_check"><input type="radio" name="mode" value="consented"> ', $txt['nl_import_mode_consented'], '</label>
					<input type="text" name="consent_note" maxlength="300" class="nl_wide" placeholder="', nl_e($txt['nl_consent_note_ph']), '">
					<span class="smalltext">', $txt['nl_import_consent_desc'], '</span>
				</dd>
				<dt>', $txt['nl_tab_automations'], '</dt>
				<dd><label class="nl_check"><input type="checkbox" name="run_automations" value="1"> ', $txt['nl_import_automations'], '</label></dd>
			</dl>
			<div class="righttext"><input type="submit" name="do_import" class="button" value="', $txt['nl_import_go'], '"></div>
		</div>
	</form>';
}

/* ----------------------------------------------------------------------
 * Lists
 * -------------------------------------------------------------------- */

function template_nl_admin_lists()
{
	global $context, $txt;

	$b = $context['nl_base'];
	$e = $context['nl_edit_list'];
	template_nl_flash();

	echo '
	<div class="nl_two_col nl_two_col_wide">
		<div>
			<table class="table_grid nl_table">
				<thead><tr class="title_bar"><th>', $txt['nl_col_name'], '</th><th class="nl_num">', $txt['nl_col_subscribers'], '</th><th>', $txt['nl_col_visibility'], '</th><th></th></tr></thead><tbody>';
	if (empty($context['nl_lists']))
		echo '<tr class="windowbg"><td colspan="4" class="centertext">', $txt['nl_no_lists'], '</td></tr>';
	foreach ($context['nl_lists'] as $l)
		echo '
					<tr class="windowbg">
						<td><strong>', nl_e($l['name']), '</strong>', $l['description'] !== '' ? '<div class="nl_small nl_muted">' . nl_e($l['description']) . '</div>' : '', '</td>
						<td class="nl_num"><a href="', $b, ';sa=subscribers;list=', $l['id'], ';status=1">', nl_num($l['members']), '</a></td>
						<td>', $l['is_public'] ? $txt['nl_public'] : $txt['nl_hidden'], $l['double_optin'] ? ' <span class="nl_badge">' . $txt['nl_double_short'] . '</span>' : '', '</td>
						<td class="nl_row_actions"><a href="', $b, ';sa=lists;edit=', $l['id'], '">', $txt['nl_edit'], '</a> &middot; <a href="', $b, ';sa=lists;delete=', $l['id'], ';', nl_sess(), '" data-nl-confirm="', nl_e($txt['nl_confirm_delete_list']), '" class="nl_danger_link">', $txt['nl_delete'], '</a></td>
					</tr>';
	echo '
				</tbody></table>
			<p class="nl_small nl_muted">', $txt['nl_lists_note'], '</p>
		</div>
		<form action="', $b, ';sa=lists" method="post" accept-charset="UTF-8">
			', nl_hidden_session(), '
			<input type="hidden" name="id_list" value="', $e ? $e['id'] : 0, '">
			<div class="cat_bar"><h3 class="catbg">', $e ? $txt['nl_edit_list'] : $txt['nl_new_list'], '</h3></div>
			<div class="windowbg">
				<label>', $txt['nl_col_name'], '<input type="text" name="name" value="', $e ? nl_e($e['name']) : '', '" maxlength="100" class="nl_wide" required></label>
				<label>', $txt['nl_description'], '<input type="text" name="description" value="', $e ? nl_e($e['description']) : '', '" maxlength="255" class="nl_wide"></label>
				<label class="nl_check"><input type="checkbox" name="is_public" value="1"', !$e || $e['is_public'] ? ' checked' : '', '> ', $txt['nl_list_public'], '</label>
				<label class="nl_check"><input type="checkbox" name="double_optin" value="1"', $e && $e['double_optin'] ? ' checked' : '', '> ', $txt['nl_list_double'], '</label>
				<input type="submit" name="save_list" class="button" value="', $txt['nl_save'], '">', $e ? ' <a href="' . $b . ';sa=lists">' . $txt['nl_cancel'] . '</a>' : '', '
			</div>
		</form>
	</div>';
}

/* ----------------------------------------------------------------------
 * Forms
 * -------------------------------------------------------------------- */

function template_nl_admin_forms()
{
	global $context, $txt;

	$b = $context['nl_base'];
	template_nl_flash();

	echo '
	<div class="nl_toolbar"><p class="nl_muted">', $txt['nl_forms_desc'], '</p><a class="button" href="', $b, ';sa=form">', $txt['nl_new_form'], '</a></div>
	<table class="table_grid nl_table">
		<thead><tr class="title_bar"><th>', $txt['nl_col_name'], '</th><th>', $txt['nl_tab_lists'], '</th><th class="nl_num">', $txt['nl_col_signups'], '</th><th>', $txt['nl_col_status'], '</th><th></th></tr></thead><tbody>';
	if (empty($context['nl_forms']))
		echo '<tr class="windowbg"><td colspan="5" class="centertext">', $txt['nl_no_forms'], '</td></tr>';
	foreach ($context['nl_forms'] as $f)
	{
		$names = array();
		foreach ($f['lists'] as $l)
			if (isset($context['nl_lists'][$l]))
				$names[] = nl_e($context['nl_lists'][$l]['name']);
		echo '
			<tr class="windowbg">
				<td><a href="', $b, ';sa=form;id=', $f['id_form'], '"><strong>', nl_e($f['name']), '</strong></a></td>
				<td class="nl_small">', $names ? implode(', ', $names) : '<span class="nl_warn">' . $txt['nl_form_no_lists'] . '</span>', '</td>
				<td class="nl_num">', nl_num($f['signups']), '</td>
				<td>', $f['enabled'] ? '<span class="nl_badge nl_badge_live">' . $txt['nl_on'] . '</span>' : '<span class="nl_badge nl_badge_paused">' . $txt['nl_off'] . '</span>', '</td>
				<td class="nl_row_actions"><a href="', nl_e(Newsletter::endpoint('sa=form&id=' . $f['id_form'])), '" target="_blank" rel="noopener">', $txt['nl_open'], '</a></td>
			</tr>';
	}
	echo '
		</tbody></table>';
}

function template_nl_admin_form()
{
	global $context, $txt;

	$f = $context['nl_form'];
	$b = $context['nl_base'];
	$id = $f['id_form'];
	template_nl_flash();

	echo '
	<p class="nl_breadcrumb"><a href="', $b, ';sa=forms">&larr; ', $txt['nl_tab_forms'], '</a></p>
	<div class="nl_two_col nl_two_col_wide">
		<form action="', $b, ';sa=form', $id ? ';id=' . $id : '', '" method="post" accept-charset="UTF-8">
			', nl_hidden_session(), '
			<div class="cat_bar"><h3 class="catbg">', $id ? nl_e($f['name']) : $txt['nl_new_form'], '</h3></div>
			<div class="windowbg">
				<dl class="settings">
					<dt>', $txt['nl_field_internal_name'], '</dt><dd><input type="text" name="name" value="', nl_e($f['name']), '" maxlength="100" class="nl_wide" required></dd>
					<dt>', $txt['nl_form_title'], '</dt><dd><input type="text" name="title" value="', nl_e($f['title']), '" maxlength="150" class="nl_wide"></dd>
					<dt>', $txt['nl_form_intro'], '</dt><dd><textarea name="intro" rows="3" class="nl_wide" maxlength="1000">', nl_e($f['intro']), '</textarea></dd>
					<dt>', $txt['nl_form_lists'], '</dt><dd>';
	foreach ($context['nl_lists'] as $l)
		echo '<label class="nl_check"><input type="checkbox" name="lists[]" value="', $l['id'], '"', in_array($l['id'], $f['lists']) ? ' checked' : '', '> ', nl_e($l['name']), '</label>';
	if (empty($context['nl_lists']))
		echo '<span class="nl_warn">', sprintf($txt['nl_aud_no_lists'], $b . ';sa=lists'), '</span>';
	echo '
						<label class="nl_check"><input type="checkbox" name="let_choose" value="1"', $f['let_choose'] ? ' checked' : '', '> ', $txt['nl_form_let_choose'], '</label></dd>
					<dt>', $txt['nl_form_fields'], '</dt><dd><label class="nl_check"><input type="checkbox" name="ask_name" value="1"', $f['ask_name'] ? ' checked' : '', '> ', $txt['nl_form_ask_name'], '</label></dd>
					<dt>', $txt['nl_form_consent'], '<br><span class="smalltext">', $txt['nl_form_consent_desc'], '</span></dt><dd><textarea name="consent_text" rows="2" class="nl_wide" maxlength="500">', nl_e($f['consent_text']), '</textarea></dd>
					<dt>', $txt['nl_form_button'], '</dt><dd><input type="text" name="button" value="', nl_e($f['button']), '" maxlength="60"></dd>
					<dt>', $txt['nl_form_double'], '</dt><dd><select name="double_optin">
						<option value="-1"', $f['double_optin'] === -1 ? ' selected' : '', '>', $txt['nl_form_double_default'], '</option>
						<option value="1"', $f['double_optin'] === 1 ? ' selected' : '', '>', $txt['nl_yes'], '</option>
						<option value="0"', $f['double_optin'] === 0 ? ' selected' : '', '>', $txt['nl_no'], '</option></select></dd>
					<dt>', $txt['nl_form_success'], '</dt><dd><textarea name="success" rows="2" class="nl_wide" maxlength="500" placeholder="', nl_e($txt['nl_form_done']), '">', nl_e($f['success']), '</textarea></dd>
					<dt>', $txt['nl_form_redirect'], '</dt><dd><input type="url" name="redirect_url" value="', nl_e($f['redirect_url']), '" maxlength="255" class="nl_wide" placeholder="https://"></dd>
					<dt>', $txt['nl_col_status'], '</dt><dd><label class="nl_check"><input type="checkbox" name="enabled" value="1"', $f['enabled'] ? ' checked' : '', '> ', $txt['nl_form_enabled'], '</label></dd>
				</dl>
				<div class="righttext">', $id ? '<a href="' . $b . ';sa=form;id=' . $id . ';delete;' . nl_sess() . '" class="nl_danger_link" data-nl-confirm="' . nl_e($txt['nl_confirm_delete']) . '">' . $txt['nl_delete'] . '</a> ' : '', '<input type="submit" name="save_form" class="button" value="', $txt['nl_save'], '"></div>
			</div>
		</form>';

	if ($id)
	{
		$url = Newsletter::endpoint('sa=form&id=' . $id);
		$iframe = '<iframe src="' . nl_e($url) . '" style="width:100%;max-width:520px;height:460px;border:0;" title="' . nl_e($f['title']) . '" loading="lazy"></iframe>';
		$snippet = NewsletterPublic::formHtml($f, true, false);

		echo '
		<div>
			<div class="cat_bar"><h3 class="catbg">', $txt['nl_form_share'], '</h3></div>
			<div class="windowbg">
				<label>', $txt['nl_form_link'], '</label>
				<div class="nl_copy_row"><input type="text" readonly value="', nl_e($url), '" id="nl_c1" class="nl_wide"><button type="button" class="button" data-nl-copy="nl_c1">', $txt['nl_copy'], '</button></div>
				<label>', $txt['nl_form_iframe'], '</label>
				<div class="nl_copy_row"><textarea readonly rows="3" id="nl_c2" class="nl_wide nl_code">', nl_e($iframe), '</textarea><button type="button" class="button" data-nl-copy="nl_c2">', $txt['nl_copy'], '</button></div>
				<label>', $txt['nl_form_html'], '</label>
				<div class="nl_copy_row"><textarea readonly rows="5" id="nl_c3" class="nl_wide nl_code">', nl_e($snippet), '</textarea><button type="button" class="button" data-nl-copy="nl_c3">', $txt['nl_copy'], '</button></div>
				<p class="nl_small nl_muted">', $txt['nl_form_html_note'], '</p>
			</div>
			<div class="cat_bar"><h3 class="catbg">', $txt['nl_preview'], '</h3></div>
			<div class="windowbg"><iframe src="', nl_e($url), '" class="nl_form_preview" title="', $txt['nl_preview'], '"></iframe></div>
		</div>';
	}
	echo '
	</div>';
}

/* ----------------------------------------------------------------------
 * Templates
 * -------------------------------------------------------------------- */

function template_nl_admin_templates()
{
	global $context, $txt;

	$b = $context['nl_base'];
	template_nl_flash();

	echo '
	<div class="nl_toolbar"><p class="nl_muted">', $txt['nl_templates_desc'], '</p>', allowedTo('admin_forum') ? '<a class="button" href="' . $b . ';sa=template">' . $txt['nl_new_template'] . '</a>' : '', '</div>
	<div class="nl_tpl_grid">';
	foreach ($context['nl_builtin'] as $k => $name)
		echo '
		<div class="nl_tpl_card">
			<iframe src="', $b, ';sa=template;key=', $k, ';preview" title="', nl_e($name), '" sandbox="" loading="lazy" tabindex="-1"></iframe>
			<div class="nl_tpl_meta"><strong>', nl_e($name), '</strong> <span class="nl_badge">', $txt['nl_builtin'], '</span>', allowedTo('admin_forum') ? ' <a href="' . $b . ';sa=template;key=' . $k . '" class="nl_small">' . $txt['nl_tpl_copy'] . '</a>' : '', '</div>
		</div>';
	foreach ($context['nl_custom'] as $t)
		echo '
		<div class="nl_tpl_card">
			<iframe src="', $b, ';sa=template;id=', $t['id_template'], ';preview" title="', nl_e($t['name']), '" sandbox="" loading="lazy" tabindex="-1"></iframe>
			<div class="nl_tpl_meta"><strong>', nl_e($t['name']), '</strong>', allowedTo('admin_forum') ? ' <a href="' . $b . ';sa=template;id=' . $t['id_template'] . '" class="nl_small">' . $txt['nl_edit'] . '</a>' : '', '</div>
		</div>';
	echo '
	</div>';
}

function template_nl_admin_template()
{
	global $context, $txt;

	$t = $context['nl_tpl'];
	$b = $context['nl_base'];
	template_nl_flash();

	echo '
	<p class="nl_breadcrumb"><a href="', $b, ';sa=templates">&larr; ', $txt['nl_tab_templates'], '</a></p>
	<form action="', $b, ';sa=template', $t['id_template'] ? ';id=' . $t['id_template'] : '', '" method="post" accept-charset="UTF-8">
		', nl_hidden_session(), '
		<div class="cat_bar"><h3 class="catbg">', $t['id_template'] ? nl_e($t['name']) : $txt['nl_new_template'], '</h3></div>
		<div class="windowbg">
			<label>', $txt['nl_col_name'], ' <input type="text" name="name" value="', nl_e($t['name']), '" maxlength="100" required></label>
			<p class="nl_small">', $txt['nl_tpl_help'], '</p>
			<textarea name="html" rows="26" class="nl_wide nl_code" spellcheck="false">', nl_e($t['html']), '</textarea>
			<div class="righttext">', $t['id_template'] ? '<a href="' . $b . ';sa=template;id=' . $t['id_template'] . ';delete;' . nl_sess() . '" class="nl_danger_link" data-nl-confirm="' . nl_e($txt['nl_confirm_delete']) . '">' . $txt['nl_delete'] . '</a> ' : '', '<input type="submit" name="save_template" class="button" value="', $txt['nl_save'], '"></div>
		</div>
	</form>';

	if ($t['id_template'])
		echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['nl_preview'], '</h3></div>
	<div class="windowbg nl_preview_wrap"><iframe class="nl_preview_frame" src="', $b, ';sa=template;id=', $t['id_template'], ';preview" sandbox="" title="', $txt['nl_preview'], '"></iframe></div>';
}

/* ----------------------------------------------------------------------
 * Suppression
 * -------------------------------------------------------------------- */

function template_nl_admin_suppression()
{
	global $context, $txt;

	$b = $context['nl_base'];
	template_nl_flash();

	echo '
	<div class="nl_two_col nl_two_col_wide">
		<div>
			<form action="', $b, '" method="get" class="nl_inline nl_search">
				<input type="hidden" name="action" value="admin"><input type="hidden" name="area" value="newsletterstudio"><input type="hidden" name="sa" value="suppression">
				<input type="search" name="q" value="', nl_e($context['nl_q']), '" placeholder="', $txt['nl_search_subs'], '"><input type="submit" class="button" value="', $txt['nl_filter'], '">
			</form>
			<table class="table_grid nl_table">
				<thead><tr class="title_bar"><th>', $txt['nl_field_email'], '</th><th>', $txt['nl_reason'], '</th><th>', $txt['nl_col_added'], '</th><th></th></tr></thead><tbody>';
	if (empty($context['nl_suppress']))
		echo '<tr class="windowbg"><td colspan="4" class="centertext">', $txt['nl_no_suppressed'], '</td></tr>';
	foreach ($context['nl_suppress'] as $r)
		echo '
					<tr class="windowbg">
						<td>', $r['email'] !== '' ? nl_e($r['email']) : '<em class="nl_muted">' . $txt['nl_erased_hash'] . '</em>', '</td>
						<td>', isset($txt['nl_reason_' . $r['reason']]) ? $txt['nl_reason_' . $r['reason']] : nl_e($r['reason']), '</td>
						<td class="nl_small">', timeformat((int) $r['added'], false), '</td>
						<td class="nl_row_actions">', $r['reason'] !== 'erased' ? '<a href="' . $b . ';sa=suppression;remove=' . $r['email_hash'] . ';' . nl_sess() . '" data-nl-confirm="' . nl_e($txt['nl_confirm_unsuppress']) . '">' . $txt['nl_remove'] . '</a>' : '', '</td>
					</tr>';
	echo '
				</tbody></table>
			<div class="pagesection"><div class="pagelinks">', $context['page_index'], ' <span class="nl_muted">', sprintf($txt['nl_total_n'], nl_num($context['nl_total'])), '</span></div></div>
		</div>
		<div>
			<form action="', $b, ';sa=suppression" method="post" accept-charset="UTF-8">
				', nl_hidden_session(), '
				<div class="cat_bar"><h3 class="catbg">', $txt['nl_suppress_add'], '</h3></div>
				<div class="windowbg">
					<p class="nl_small">', $txt['nl_suppress_desc'], '</p>
					<textarea name="emails" rows="6" class="nl_wide nl_code" placeholder="one@example.com&#10;two@example.com"></textarea>
					<select name="reason"><option value="manual">', $txt['nl_reason_manual'], '</option><option value="bounce">', $txt['nl_reason_bounce'], '</option><option value="complaint">', $txt['nl_reason_complaint'], '</option></select>
					<input type="submit" name="add_suppress" class="button" value="', $txt['nl_add'], '">
				</div>
			</form>
			<div class="cat_bar"><h3 class="catbg">', $txt['nl_bounce_webhook'], '</h3></div>
			<div class="windowbg">
				<p class="nl_small">', $txt['nl_bounce_webhook_desc'], '</p>
				', $context['nl_webhook'] !== '' ? '<div class="nl_copy_row"><input type="text" readonly id="nl_wh" value="' . nl_e($context['nl_webhook']) . '" class="nl_wide"><button type="button" class="button" data-nl-copy="nl_wh">' . $txt['nl_copy'] . '</button></div>' : '<p><a href="' . $b . ';sa=settings">' . $txt['nl_tab_settings'] . '</a></p>', '
				<p class="nl_small nl_muted">', $txt['nl_bounce_providers'], '</p>
			</div>
		</div>
	</div>';
}

/* ----------------------------------------------------------------------
 * Integrations
 * -------------------------------------------------------------------- */

function template_nl_admin_integrations()
{
	global $context, $txt;

	$b = $context['nl_base'];
	template_nl_flash();

	echo '
	<form action="', $b, ';sa=integrations" method="post" accept-charset="UTF-8">
		', nl_hidden_session(), '
		<div class="cat_bar"><h3 class="catbg">', $txt['nl_tab_integrations'], '</h3></div>
		<div class="windowbg">
			<p>', $txt['nl_integrations_desc'], '</p>
			<table class="table_grid nl_table">
				<thead><tr class="title_bar"><th>', $txt['nl_col_mod'], '</th><th>', $txt['nl_col_adds'], '</th><th>', $txt['nl_col_detected'], '</th><th>', $txt['nl_col_use'], '</th></tr></thead><tbody>';
	foreach ($context['nl_integrations'] as $k => $s)
		echo '
					<tr class="windowbg">
						<td><strong>', $txt['nl_int_' . $k], '</strong></td>
						<td class="nl_small">', $txt['nl_int_' . $k . '_desc'], '</td>
						<td>', $s['installed'] ? '<span class="nl_badge nl_badge_live">' . $txt['nl_detected'] . '</span>' : '<span class="nl_badge nl_badge_paused">' . $txt['nl_not_installed'] . '</span>', '</td>
						<td><input type="checkbox" name="int[', $k, ']" value="1"', $s['enabled'] ? ' checked' : '', '></td>
					</tr>';
	echo '
				</tbody></table>
			<p class="nl_small nl_muted">', $txt['nl_integrations_hooks'], '</p>
			<div class="righttext"><input type="submit" name="save_integrations" class="button" value="', $txt['nl_save'], '"></div>
		</div>
	</form>';
}

/* ----------------------------------------------------------------------
 * Forum pages: archive, profile, sign-up box
 * -------------------------------------------------------------------- */

function template_nl_archive()
{
	global $context, $txt, $scripturl;

	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['nl_archive_title'], ' <a href="', $scripturl, '?action=newsletters;sa=rss" class="floatright nl_small" title="RSS"><span class="main_icons feed"></span></a></h3></div>
	<div class="nl_archive_grid">
		<div>';
	if (empty($context['nl_issues']))
		echo '
			<div class="windowbg"><p class="centertext">', $txt['nl_archive_empty'], '</p></div>';
	foreach ($context['nl_issues'] as $i)
		echo '
			<div class="windowbg nl_issue">
				<div class="nl_issue_date">', $i['date'], '</div>
				<h4><a href="', $i['href'], '">', nl_e($i['subject']), '</a></h4>
				<p>', $i['excerpt'], '</p>
			</div>';
	echo '
			<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>
		</div>';
	if (!empty($context['nl_archive_form']) && $context['nl_archive_form']['enabled'])
		echo '
		<aside class="windowbg nl_box nl_form_box">
			<h4>', nl_e($context['nl_archive_form']['title']), '</h4>
			', $context['nl_archive_form']['intro'] !== '' ? '<p>' . nl_e($context['nl_archive_form']['intro']) . '</p>' : '', '
			', NewsletterPublic::formHtml($context['nl_archive_form'], true), '
		</aside>';
	echo '
	</div>';
}

function template_nl_archive_view()
{
	global $context, $txt, $scripturl;

	$c = $context['nl_issue'];
	echo '
	<div class="cat_bar"><h3 class="catbg">', nl_e($c['subject_shown']), '</h3></div>
	<div class="windowbg">
		<div class="nl_issue_bar"><span class="nl_muted">', $c['finished'] ? timeformat($c['finished']) : '', '</span> <a href="', $scripturl, '?action=newsletters">', $txt['nl_archive_all'], '</a></div>
		<iframe class="nl_issue_frame" src="', nl_e($context['nl_issue_src']), '" title="', nl_e($c['subject_shown']), '" sandbox="allow-popups allow-popups-to-escape-sandbox" data-nl-autoheight></iframe>
	</div>';
}

function template_nl_profile()
{
	global $context, $txt;

	$p = $context['nl_profile'];
	echo '
	<div class="cat_bar"><h3 class="catbg"><span class="main_icons mail"></span> ', $txt['nl_profile_area'], '</h3></div>';
	if ($p['msg'] !== '')
		echo '
	<div class="infobox">', $p['msg'], '</div>';
	echo '
	<form action="', $context['nl_profile_url'], '" method="post" accept-charset="UTF-8" class="windowbg">
		', nl_hidden_session(), '
		<p>', sprintf($txt['nl_profile_intro'], nl_e($p['sub']['email'])), '</p>';
	if ($p['blocked'])
		echo '
		<div class="noticebox">', $txt['nl_profile_bounced'], '</div>';
	echo '
		<label class="nl_check nl_big"><input type="checkbox" name="receive" value="1"', $p['receive'] ? ' checked' : '', '> ', $txt['nl_profile_receive'], '</label>';
	if (!empty($p['lists']))
	{
		echo '
		<fieldset class="nl_fieldset"><legend>', $txt['nl_prefs_lists'], '</legend>';
		foreach ($p['lists'] as $l)
			echo '
			<label class="nl_check"><input type="checkbox" name="lists[]" value="', $l['id'], '"', in_array($l['id'], $p['mine']) ? ' checked' : '', '> <strong>', nl_e($l['name']), '</strong>', $l['description'] !== '' ? ' <span class="nl_muted">– ' . nl_e($l['description']) . '</span>' : '', '</label>';
		echo '
		</fieldset>';
	}
	echo '
		<p class="nl_small nl_muted">', sprintf($txt['nl_profile_more'], nl_e($p['prefs_url'])), '</p>
		<input type="submit" name="nl_save" class="button" value="', $txt['nl_save'], '">
	</form>';
}

function template_nl_signup_box_above()
{
}

function template_nl_signup_box_below()
{
	global $context;

	$f = $context['nl_box_form'];
	if (empty($f) || !$f['enabled'])
		return;

	echo '
	<div class="windowbg nl_box nl_board_box">
		<div class="nl_box_text"><h4>', nl_e($f['title']), '</h4>', $f['intro'] !== '' ? '<p>' . nl_e($f['intro']) . '</p>' : '', '</div>
		<div class="nl_box_form">', NewsletterPublic::formHtml($f, true), '</div>
	</div>';
}
