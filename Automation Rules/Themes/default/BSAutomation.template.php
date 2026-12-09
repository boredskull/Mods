<?php
/** BoredSkull Automation Rules 1.1.0 admin template. ISC licence. */
if (!defined('SMF')) die('No direct access');

function template_bsar_escape($s)
{
	return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** Names stored by SMF are already HTML-escaped; normalise before escaping once. */
function template_bsar_name($s)
{
	return template_bsar_escape(un_htmlspecialchars((string) $s));
}

function template_bsar_options($list, $selected, $none = null)
{
	$selected = array_map('intval', (array) $selected);
	$out = $none !== null ? '<option value="0">' . $none . '</option>' : '';
	foreach ($list as $id => $name)
		$out .= '<option value="' . (int) $id . '"' . (in_array((int) $id, $selected, true) ? ' selected' : '') . '>' . template_bsar_name($name) . '</option>';
	return $out;
}

function template_bsar_trigger_summary($r)
{
	global $txt, $context;
	$e = 'template_bsar_escape';
	$p = $r['p'];
	$out = $e(isset($context['bsar_triggers'][$r['trigger_type']]) ? $context['bsar_triggers'][$r['trigger_type']] : $r['trigger_type']);
	switch ($r['trigger_type'])
	{
		case 'stalled_topic':
			$out .= '<br><span class="smalltext">' . sprintf($txt['bsar_sum_hours'], (int) $r['delay_hours']) . '</span>';
			break;
		case 'post_milestone':
			$out .= '<br><span class="smalltext">' . sprintf($txt['bsar_sum_posts'], (int) $p['milestone_posts']) . '</span>';
			break;
		case 'member_inactive':
			$out .= '<br><span class="smalltext">' . sprintf($txt['bsar_sum_days'], (int) $p['inactive_days']) . '</span>';
			break;
		case 'scheduled':
			$when = $p['freq'] === 'daily' ? $txt['bsar_freq_daily'] : ($p['freq'] === 'monthly' ? sprintf($txt['bsar_sum_monthly'], (int) $p['monthday']) : $txt['days'][$p['weekday']]);
			$out .= '<br><span class="smalltext">' . $e($when) . ', ' . sprintf('%02d:00', (int) $p['hour']) . (!empty($r['next_run']) && $r['enabled'] ? ' &middot; ' . $txt['bsar_next'] . ' ' . timeformat((int) $r['next_run']) : '') . '</span>';
			break;
	}
	if (!empty($r['action_delay']))
		$out .= '<br><span class="smalltext">' . sprintf($txt['bsar_sum_delay'], (int) $r['action_delay']) . '</span>';
	return $out;
}

function template_bsar_cond_summary($c)
{
	global $txt, $context;
	$names = function ($ids, $list)
	{
		$out = array();
		foreach ($ids as $id)
			$out[] = isset($list[$id]) ? template_bsar_name($list[$id]) : '#' . (int) $id;
		return implode(', ', $out);
	};
	$parts = array();
	if ($c['boards'])
		$parts[] = $txt['bsar_cond_boards'] . ': ' . $names($c['boards'], $context['bsar_boards']);
	if ($c['groups_any'])
		$parts[] = $txt['bsar_cond_groups_any'] . ': ' . $names($c['groups_any'], $context['bsar_all_groups']);
	if ($c['min_posts'])
		$parts[] = $txt['bsar_cond_min_posts'] . ' ' . (int) $c['min_posts'];
	if ($c['max_posts'])
		$parts[] = $txt['bsar_cond_max_posts'] . ' ' . (int) $c['max_posts'];
	if ($c['min_age'])
		$parts[] = $txt['bsar_cond_min_age'] . ' ' . (int) $c['min_age'];
	if ($c['max_age'])
		$parts[] = $txt['bsar_cond_max_age'] . ' ' . (int) $c['max_age'];
	if ($c['keywords'] !== '')
		$parts[] = $txt['bsar_cond_keywords'] . ': ' . template_bsar_escape($c['keywords']);
	if ($c['regex'] !== '')
		$parts[] = $txt['bsar_cond_regex'] . ': <code>' . template_bsar_escape($c['regex']) . '</code>';
	$out = $parts ? implode('<br>', $parts) : $txt['bsar_cond_none'];
	if (count($parts) > 1)
		$out = '<em>' . ($c['match'] === 'any' ? $txt['bsar_match_any'] : $txt['bsar_match_all']) . '</em><br>' . $out;
	$ex = array();
	if ($c['exclude_boards'])
		$ex[] = $txt['bsar_cond_exclude_boards'] . ': ' . $names($c['exclude_boards'], $context['bsar_boards']);
	if ($c['groups_none'])
		$ex[] = $txt['bsar_cond_groups_none'] . ': ' . $names($c['groups_none'], $context['bsar_all_groups']);
	return $out . ($ex ? '<br>' . implode('<br>', $ex) : '');
}

function template_bsar_action_summary($a)
{
	global $txt, $context;
	$e = 'template_bsar_escape';
	$out = $txt['bsar_a_' . $a['type']];
	$g = isset($a['group']) ? (int) $a['group'] : 0;
	switch ($a['type'])
	{
		case 'send_pm':
		case 'post_topic':
			$out .= ': ' . $e(isset($a['subject']) ? $a['subject'] : '');
			break;
		case 'add_group':
		case 'remove_group':
			$out .= ': ' . (isset($context['bsar_all_groups'][$g]) ? template_bsar_name($context['bsar_all_groups'][$g]) : $txt['bsar_missing']);
			break;
		case 'notify_staff':
			$out .= ': ' . (isset($context['bsar_all_groups'][$g]) ? template_bsar_name($context['bsar_all_groups'][$g]) : $txt['bsar_missing']) . ' (' . ($a['method'] === 'pm' ? $txt['bsar_method_pm'] : $txt['bsar_method_alert']) . ')';
			break;
		case 'webhook':
			$host = parse_url(isset($a['url']) ? $a['url'] : '', PHP_URL_HOST);
			$out .= ': ' . $e($host ? $host : '') . ' (' . $e(isset($a['format']) ? $a['format'] : 'json') . ')';
			break;
	}
	return $out;
}

function template_bsar_admin()
{
	global $context, $scripturl, $txt;
	$e = 'template_bsar_escape';
	$url = $scripturl . '?action=admin;area=modsettings;sa=bsautomation';
	$token = '<input type="hidden" name="' . $e($context['session_var']) . '" value="' . $e($context['session_id']) . '">';
	$form = '<form method="post" action="' . $e($url) . '" accept-charset="UTF-8">';
	$r = $context['bsar_edit'];
	$trigger = isset($r['trigger_type']) ? $r['trigger_type'] : 'registration';
	$p = isset($r['params']) ? $r['params'] : array('milestone_posts' => 50, 'inactive_days' => 90, 'freq' => 'weekly', 'weekday' => 1, 'monthday' => 1, 'hour' => 9);
	$c = isset($r['conditions']) ? $r['conditions'] : array('match' => 'all', 'boards' => array(), 'exclude_boards' => array(), 'groups_any' => array(), 'groups_none' => array(), 'min_posts' => 0, 'max_posts' => 0, 'min_age' => 0, 'max_age' => 0, 'keywords' => '', 'regex' => '');
	$acts = isset($r['actions']) ? $r['actions'] : array(array('type' => 'send_pm'));

	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsar_title'], '</h3></div>
	<div class="roundframe bsar">
		<p>', $txt['bsar_help'], '</p>
		<p class="smalltext">', $txt['bsar_safety'], '</p>';

	if (!empty($context['bsar_error']))
		echo '
		<div class="errorbox">', $txt['bsar_error_prefix'], ' ', $e($context['bsar_error']), '</div>';

	// Presets
	echo '
		<p><strong>', $txt['bsar_presets'], ':</strong> ';
	$links = array();
	foreach (array('welcome', 'nudge', 'regular', 'report', 'anniversary', 'weekly', 'comeback') as $k)
		$links[] = '<a href="' . $e($url) . ';preset=' . $k . '">' . $e($txt['bsar_preset_' . $k]) . '</a>';
	echo implode(' &middot; ', $links), '</p>';

	echo '
		', $form, '
		<fieldset>
			<legend>', !empty($r['id_rule']) ? $txt['bsar_edit'] . ' #' . (int) $r['id_rule'] : $txt['bsar_create'], '</legend>
			<dl class="settings">
				<dt><label for="bsar_name">', $txt['bsar_name'], '</label></dt>
				<dd><input type="text" id="bsar_name" name="rule_name" maxlength="80" size="40" required value="', $e(isset($r['rule_name']) ? $r['rule_name'] : ''), '"></dd>
				<dt><label for="bsar_desc">', $txt['bsar_desc'], '</label></dt>
				<dd><input type="text" id="bsar_desc" name="rule_desc" maxlength="255" size="60" value="', $e(isset($r['rule_desc']) ? $r['rule_desc'] : ''), '"></dd>
				<dt><label for="bsar_trigger">', $txt['bsar_when'], '</label></dt>
				<dd><select id="bsar_trigger" name="trigger">';
	$grouped = array();
	foreach ($context['bsar_triggers'] as $key => $label)
		$grouped[BSAR_trigger_group($key)][$key] = $label;
	foreach (array('members', 'posts', 'moderation', 'schedule', 'ecosystem', 'custom') as $g)
	{
		if (empty($grouped[$g]))
			continue;
		echo '<optgroup label="', $e($txt['bsar_group_' . $g]), '">';
		foreach ($grouped[$g] as $key => $label)
			echo '<option value="', $e($key), '" data-group="', $g, '"', ($key === $trigger ? ' selected' : ''), '>', $e($label), '</option>';
		echo '</optgroup>';
	}
	echo '</select>
					<div class="smalltext" id="bsar_trigger_help"></div></dd>
			</dl>
			<dl class="settings" data-triggers="stalled_topic">
				<dt>', $txt['bsar_hours'], '</dt>
				<dd><input type="number" name="hours" min="1" max="8760" value="', (int) (isset($r['delay_hours']) ? $r['delay_hours'] : 48), '"></dd>
			</dl>
			<dl class="settings" data-triggers="post_milestone">
				<dt>', $txt['bsar_milestone'], '</dt>
				<dd><input type="number" name="milestone_posts" min="1" value="', max(1, (int) $p['milestone_posts']), '"></dd>
			</dl>
			<dl class="settings" data-triggers="member_inactive">
				<dt>', $txt['bsar_inactive_days'], '</dt>
				<dd><input type="number" name="inactive_days" min="1" max="3650" value="', max(1, (int) $p['inactive_days']), '"></dd>
			</dl>
			<dl class="settings" data-triggers="scheduled">
				<dt>', $txt['bsar_freq'], '</dt>
				<dd><select name="freq" id="bsar_freq">';
	foreach (array('daily', 'weekly', 'monthly') as $f)
		echo '<option value="', $f, '"', ($p['freq'] === $f ? ' selected' : ''), '>', $txt['bsar_freq_' . $f], '</option>';
	echo '</select>
					<select name="weekday" data-freq="weekly">';
	for ($i = 0; $i < 7; $i++)
		echo '<option value="', $i, '"', ((int) $p['weekday'] === $i ? ' selected' : ''), '>', $e($txt['days'][$i]), '</option>';
	echo '</select>
					<label data-freq="monthly">', $txt['bsar_monthday'], ' <input type="number" name="monthday" min="1" max="28" value="', (int) $p['monthday'], '"></label>
					', $txt['bsar_at'], ' <select name="hour">';
	for ($i = 0; $i < 24; $i++)
		echo '<option value="', $i, '"', ((int) $p['hour'] === $i ? ' selected' : ''), '>', sprintf('%02d:00', $i), '</option>';
	echo '</select>
					<div class="smalltext">', $txt['bsar_schedule_help'], '</div></dd>
			</dl>
			<dl class="settings">
				<dt><label for="bsar_delay">', $txt['bsar_delay'], '</label><br><span class="smalltext">', $txt['bsar_delay_help'], '</span></dt>
				<dd><input type="number" id="bsar_delay" name="action_delay" min="0" max="720" value="', (int) (isset($r['action_delay']) ? $r['action_delay'] : 0), '"></dd>
			</dl>
		</fieldset>

		<fieldset id="bsar_conditions">
			<legend>', $txt['bsar_conditions'], '</legend>
			<p class="smalltext">', $txt['bsar_conditions_help'], '</p>
			<dl class="settings">
				<dt>', $txt['bsar_match'], '</dt>
				<dd>
					<label><input type="radio" name="match" value="all"', ($c['match'] !== 'any' ? ' checked' : ''), '> ', $txt['bsar_match_all'], '</label>
					<label><input type="radio" name="match" value="any"', ($c['match'] === 'any' ? ' checked' : ''), '> ', $txt['bsar_match_any'], '</label>
				</dd>
				<dt>', $txt['bsar_cond_boards'], '</dt>
				<dd><select name="c_boards[]" multiple size="5">', template_bsar_options($context['bsar_boards'], $c['boards']), '</select></dd>
				<dt>', $txt['bsar_cond_groups_any'], '</dt>
				<dd><select name="c_groups_any[]" multiple size="5">', template_bsar_options($context['bsar_all_groups'], $c['groups_any']), '</select></dd>
				<dt>', $txt['bsar_cond_posts'], '</dt>
				<dd>', $txt['bsar_min'], ' <input type="number" name="c_min_posts" min="0" value="', (int) $c['min_posts'], '"> ', $txt['bsar_max'], ' <input type="number" name="c_max_posts" min="0" value="', (int) $c['max_posts'], '"></dd>
				<dt>', $txt['bsar_cond_age'], '</dt>
				<dd>', $txt['bsar_min'], ' <input type="number" name="c_min_age" min="0" value="', (int) $c['min_age'], '"> ', $txt['bsar_max'], ' <input type="number" name="c_max_age" min="0" value="', (int) $c['max_age'], '"></dd>
				<dt>', $txt['bsar_cond_keywords'], '<br><span class="smalltext">', $txt['bsar_keywords_help'], '</span></dt>
				<dd><input type="text" name="c_keywords" maxlength="500" size="50" value="', $e($c['keywords']), '"></dd>
				<dt>', $txt['bsar_cond_regex'], '<br><span class="smalltext">', $txt['bsar_regex_help'], '</span></dt>
				<dd><input type="text" name="c_regex" maxlength="200" size="50" value="', $e($c['regex']), '"></dd>
			</dl>
			<p class="smalltext"><strong>', $txt['bsar_exclusions'], '</strong> ', $txt['bsar_exclusions_help'], '</p>
			<dl class="settings">
				<dt>', $txt['bsar_cond_exclude_boards'], '</dt>
				<dd><select name="c_exclude_boards[]" multiple size="5">', template_bsar_options($context['bsar_boards'], $c['exclude_boards']), '</select></dd>
				<dt>', $txt['bsar_cond_groups_none'], '</dt>
				<dd><select name="c_groups_none[]" multiple size="5">', template_bsar_options($context['bsar_all_groups'], $c['groups_none']), '</select></dd>
			</dl>
		</fieldset>

		<fieldset>
			<legend>', $txt['bsar_actions'], '</legend>
			<p class="smalltext">', $txt['bsar_actions_help'], '</p>';

	for ($i = 0; $i < 5; $i++)
	{
		$a = isset($acts[$i]) && is_array($acts[$i]) ? $acts[$i] : array('type' => '');
		$v = function ($k, $d = '') use ($a) { return isset($a[$k]) ? $a[$k] : $d; };
		$type = (string) $v('type');
		$n = 'act[' . $i . ']';
		$g = (int) $v('group', 0);
		echo '
			<div class="bsar_action windowbg" data-row="', $i, '">
				<dl class="settings">
					<dt><strong>', sprintf($txt['bsar_action_n'], $i + 1), '</strong></dt>
					<dd><select name="', $n, '[type]" class="bsar_type"><option value="">', $txt['bsar_a_none'], '</option>';
		foreach (BSAR_action_types() as $t)
			echo '<option value="', $t, '"', ($type === $t ? ' selected' : ''), '>', $txt['bsar_a_' . $t], '</option>';
		echo '</select></dd>
					<dt data-for="notify_staff">', $txt['bsar_staff_group'], '</dt>
					<dd data-for="notify_staff"><select name="', $n, '[group_staff]">', template_bsar_options($context['bsar_staff_groups'], $type === 'notify_staff' ? $g : 2), '</select></dd>
					<dt data-for="notify_staff">', $txt['bsar_method'], '</dt>
					<dd data-for="notify_staff"><select name="', $n, '[method]"><option value="alert"', ($v('method', 'alert') !== 'pm' ? ' selected' : ''), '>', $txt['bsar_method_alert'], '</option><option value="pm"', ($v('method') === 'pm' ? ' selected' : ''), '>', $txt['bsar_method_pm'], '</option></select></dd>
					<dt data-for="add_group">', $txt['bsar_group'], '</dt>
					<dd data-for="add_group"><select name="', $n, '[group_add]">', template_bsar_options($context['bsar_groups'], $type === 'add_group' ? $g : 0, $txt['bsar_choose']), '</select><div class="smalltext">', $txt['bsar_group_help'], '</div></dd>
					<dt data-for="remove_group">', $txt['bsar_group'], '</dt>
					<dd data-for="remove_group"><select name="', $n, '[group_remove]">', template_bsar_options($context['bsar_removable_groups'], $type === 'remove_group' ? $g : 0, $txt['bsar_choose']), '</select><div class="smalltext">', $txt['bsar_remove_help'], '</div></dd>
					<dt data-for="post_topic">', $txt['bsar_board'], '</dt>
					<dd data-for="post_topic"><select name="', $n, '[board]">', template_bsar_options($context['bsar_boards'], (int) $v('board', 0), $txt['bsar_choose']), '</select></dd>
					<dt data-for="send_pm,notify_staff,post_reply,post_topic">', $txt['bsar_sender'], '<br><span class="smalltext">', $txt['bsar_sender_help'], '</span></dt>
					<dd data-for="send_pm,notify_staff,post_reply,post_topic"><input type="number" name="', $n, '[sender]" min="1" value="', (int) $v('sender', $context['bsar_sender_default']), '"></dd>
					<dt data-for="send_pm,notify_staff,post_topic">', $txt['bsar_subject'], '</dt>
					<dd data-for="send_pm,notify_staff,post_topic"><input type="text" name="', $n, '[subject]" maxlength="100" size="50" value="', $e($v('subject', $type === '' ? $txt['bsar_default_subject'] : '')), '"></dd>
					<dt data-for="webhook">', $txt['bsar_webhook_url'], '</dt>
					<dd data-for="webhook"><input type="url" name="', $n, '[url]" maxlength="255" size="60" placeholder="https://" value="', $e($v('url')), '"></dd>
					<dt data-for="webhook">', $txt['bsar_webhook_format'], '</dt>
					<dd data-for="webhook"><select name="', $n, '[format]">';
		foreach (array('json', 'discord', 'slack') as $f)
			echo '<option value="', $f, '"', ($v('format', 'json') === $f ? ' selected' : ''), '>', $txt['bsar_format_' . $f], '</option>';
		echo '</select></dd>
					<dt data-for="webhook">', $txt['bsar_webhook_secret'], '<br><span class="smalltext">', $txt['bsar_webhook_secret_help'], '</span></dt>
					<dd data-for="webhook"><input type="password" name="', $n, '[secret]" maxlength="64" size="40" autocomplete="off" value="', $e($v('secret')), '"></dd>
					<dt data-for="send_pm,send_alert,notify_staff,post_reply,post_topic,webhook">', $txt['bsar_body'], '</dt>
					<dd data-for="send_pm,send_alert,notify_staff,post_reply,post_topic,webhook"><textarea name="', $n, '[body]" rows="4" cols="65" maxlength="4000">', $e($v('body')), '</textarea></dd>
				</dl>
			</div>';
	}

	echo '
			<p class="smalltext"><strong>', $txt['bsar_placeholders'], ':</strong> <code>{member_name} {member_link} {member_url} {member_id} {topic_subject} {topic_link} {topic_url} {post_link} {post_url} {board_name} {board_link} {board_url} {forum_name} {forum_url} {date} {rule_name} {value}</code><br>', $txt['bsar_placeholders_help'], '</p>
		</fieldset>
		<button class="button" name="save" value="', (int) (isset($r['id_rule']) ? $r['id_rule'] : 0), '">', $txt['bsar_save'], '</button> ';
	if ($r)
		echo '<a class="button" href="', $e($url), '">', $txt['bsar_cancel'], '</a>';
	echo $token, '</form>
	</div>';

	$help = array();
	foreach (array_keys($context['bsar_triggers']) as $k)
		$help[$k] = isset($txt['bsar_th_' . $k]) ? $txt['bsar_th_' . $k] : (BSAR_trigger_group($k) === 'ecosystem' ? $txt['bsar_th_ecosystem'] : '');

	echo '
	<script>
	(function () {
		var help = ', json_encode($help, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ';
		var t = document.getElementById("bsar_trigger"), f = document.getElementById("bsar_freq");
		function show(el, on) {
			el.hidden = !on;
			Array.prototype.forEach.call(el.querySelectorAll("input,select,textarea"), function (x) { x.disabled = !on; });
			if (/^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName)) el.disabled = !on;
		}
		function trig() {
			Array.prototype.forEach.call(document.querySelectorAll("[data-triggers]"), function (el) {
				show(el, el.getAttribute("data-triggers").split(",").indexOf(t.value) !== -1);
			});
			show(document.getElementById("bsar_conditions"), t.value !== "scheduled");
			document.getElementById("bsar_trigger_help").textContent = help[t.value] || "";
			freq();
		}
		function freq() {
			Array.prototype.forEach.call(document.querySelectorAll("[data-freq]"), function (el) {
				show(el, t.value === "scheduled" && el.getAttribute("data-freq") === f.value);
			});
		}
		function row(r) {
			var type = r.querySelector(".bsar_type").value;
			Array.prototype.forEach.call(r.querySelectorAll("[data-for]"), function (el) {
				show(el, el.getAttribute("data-for").split(",").indexOf(type) !== -1);
			});
		}
		t.addEventListener("change", trig);
		f.addEventListener("change", freq);
		Array.prototype.forEach.call(document.querySelectorAll(".bsar_action"), function (r) {
			r.querySelector(".bsar_type").addEventListener("change", function () { row(r); });
			row(r);
		});
		trig();
	})();
	</script>';

	// Rules
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsar_rules'], '</h3></div>
	<div class="roundframe" style="overflow-x:auto">
		<table class="table_grid">
			<thead><tr class="title_bar">';
	foreach (array('rule', 'when', 'conditions', 'do', 'stats', 'enabled', 'controls') as $k)
		echo '<th>', $txt['bsar_' . $k], '</th>';
	echo '</tr></thead>
			<tbody>';
	if (empty($context['bsar_rules']))
		echo '<tr class="windowbg"><td colspan="7">', $txt['bsar_no_rules'], '</td></tr>';
	foreach ($context['bsar_rules'] as $rule)
	{
		$id = (int) $rule['id_rule'];
		$s = isset($context['bsar_stats'][$id]) ? $context['bsar_stats'][$id] : array();
		$acts = array();
		foreach ($rule['a'] as $a)
			$acts[] = template_bsar_action_summary($a);
		echo '
				<tr class="windowbg">
					<td><strong>#', $id, ' ', $e($rule['rule_name'] !== '' ? $rule['rule_name'] : $txt['bsar_unnamed']), '</strong>', ($rule['rule_desc'] !== '' ? '<br><span class="smalltext">' . $e($rule['rule_desc']) . '</span>' : ''), '</td>
					<td>', template_bsar_trigger_summary($rule), '</td>
					<td class="smalltext">', template_bsar_cond_summary($rule['c']), '</td>
					<td class="smalltext">', $acts ? implode('<br>', $acts) : $txt['bsar_missing'], '</td>
					<td class="smalltext">', sprintf($txt['bsar_stats_line'], (int) (isset($s['done']) ? $s['done'] : 0), (int) (isset($s['skipped']) ? $s['skipped'] : 0), (int) (isset($s['needs_review']) ? $s['needs_review'] : 0)),
						!empty($s['last']) ? '<br>' . $txt['bsar_last_fired'] . ' ' . timeformat($s['last']) : '', '</td>
					<td>', $txt[$rule['enabled'] ? 'bsar_yes' : 'bsar_no'], '</td>
					<td>', $form;
		if ($rule['enabled'])
			echo '<button class="button" name="disable" value="', $id, '">', $txt['bsar_disable'], '</button>';
		else
			echo '<a class="button" href="', $e($url), ';edit=', $id, '">', $txt['bsar_edit'], '</a> <button class="button" name="enable" value="', $id, '">', $txt['bsar_enable'], '</button><br><label class="smalltext"><input type="checkbox" name="confirm_delete" value="1"> ', $txt['bsar_confirm_delete'], '</label> <button class="button" name="delete" value="', $id, '">', $txt['bsar_delete'], '</button>';
		echo $token, '</form></td>
				</tr>';
	}
	echo '
			</tbody>
		</table>
	</div>';

	// Dry run
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsar_dry_title'], '</h3></div>
	<div class="roundframe">
		<p class="smalltext">', $txt['bsar_dry_help'], '</p>
		', $form, '
		<select name="dryrun_rule">';
	foreach ($context['bsar_rules'] as $rule)
		echo '<option value="', (int) $rule['id_rule'], '"', (!empty($context['bsar_dry']) && $context['bsar_dry']['rule'] === (int) $rule['id_rule'] ? ' selected' : ''), '>#', (int) $rule['id_rule'], ' ', $e($rule['rule_name']), '</option>';
	echo '</select>
		<label>', $txt['bsar_dry_member'], ' <input type="number" name="t_member" min="0" value="0"></label>
		<label>', $txt['bsar_dry_topic'], ' <input type="number" name="t_topic" min="0" value="0"></label>
		<label>', $txt['bsar_dry_message'], ' <input type="number" name="t_message" min="0" value="0"></label>
		<label>{value} <input type="number" name="t_value" min="0" value="0"></label>
		<button class="button" name="dryrun" value="1">', $txt['bsar_dry_run'], '</button>
		', $token, '</form>';

	if (!empty($context['bsar_dry']))
	{
		$d = $context['bsar_dry'];
		echo '
		<div class="', $d['pass'] ? 'infobox' : 'errorbox', '">', $d['pass'] ? $txt['bsar_dry_pass'] : $txt['bsar_dry_fail'], '</div>';
		if ($d['tests'])
		{
			echo '<ul>';
			foreach ($d['tests'] as $k => $ok)
				echo '<li>', $ok ? '&#10003;' : '&#10007;', ' ', $txt['bsar_cond_' . $k], '</li>';
			echo '</ul>';
		}
		foreach ($d['why'] as $w)
			echo '<p class="smalltext">', $e($w), '</p>';
		if ($d['capped'])
			echo '<p class="smalltext">', $txt['bsar_dry_capped'], '</p>';
		foreach ($d['preview'] as $n => $pv)
		{
			echo '
		<div class="windowbg"><strong>', sprintf($txt['bsar_action_n'], $n + 1), ': ', $txt['bsar_a_' . $pv['type']], '</strong>';
			if ($pv['note'] !== '')
				echo '<br><em>', $pv['note'], '</em>';
			if ($pv['subject'] !== '')
				echo '<br>', $txt['bsar_subject'], ': ', $e($pv['subject']);
			if ($pv['body'] !== '')
				echo '<pre class="bsar_preview">', $e($pv['body']), '</pre>';
			echo '</div>';
		}
	}
	echo '
	</div>';

	// Queue
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsar_counts'], '</h3></div>
	<div class="roundframe">
		<p class="smalltext">', $txt['bsar_run_help'], '</p>
		', $form, '<label>', $txt['bsar_batch'], ' <input type="number" min="1" max="500" name="batch" value="200"></label> <button class="button" name="run" value="1">', $txt['bsar_run'], '</button> <button class="button" name="preview" value="1">', $txt['bsar_preview'], '</button>', $token, '</form>';
	if (!empty($context['bsar_preview']))
		echo '<p>', $txt['bsar_preview_result'], '</p>';
	echo '<p>';
	foreach ($context['bsar_counts'] as $status => $total)
		echo '<strong>', isset($txt['bsar_status_' . $status]) ? $txt['bsar_status_' . $status] : $e($status), '</strong>: ', (int) $total, ' &nbsp; ';
	echo '</p>
	</div>
	<div class="cat_bar"><h3 class="catbg">', $txt['bsar_review'], '</h3></div>
	<div class="roundframe">';
	if (empty($context['bsar_reviews']))
		echo '<p>', $txt['bsar_review_none'], '</p>';
	foreach ($context['bsar_reviews'] as $row)
		echo $form, '#', (int) $row['id_queue'], ' ', $txt['bsar_rule'], ' #', (int) $row['id_rule'], ' ', $e($row['event_key']), ($row['note'] !== '' ? ' &ndash; <em>' . $e($row['note']) . '</em>' : ''), ' <button class="button" name="review_queue" value="', (int) $row['id_queue'], '">', $txt['bsar_mark_reviewed'], '</button>', $token, '</form>';
	echo '
	</div>
	<div class="cat_bar"><h3 class="catbg">', $txt['bsar_logs'], '</h3></div>
	<div class="roundframe" style="overflow-x:auto">
		<table class="table_grid">
			<thead><tr class="title_bar">';
	foreach (array('rule', 'event', 'status', 'detail', 'time') as $k)
		echo '<th>', $txt['bsar_' . $k], '</th>';
	echo '</tr></thead>
			<tbody>';
	foreach ($context['bsar_logs'] as $l)
	{
		$rid = (int) $l['id_rule'];
		echo '
				<tr class="windowbg"><td>#', $rid, isset($context['bsar_rules'][$rid]) ? ' ' . $e($context['bsar_rules'][$rid]['rule_name']) : '', '</td><td>', $e($l['event_key']), '</td><td>', isset($txt['bsar_status_' . $l['status']]) ? $txt['bsar_status_' . $l['status']] : $e($l['status']), '</td><td>', $e($l['note']), '</td><td>', timeformat((int) $l['logged_at']), '</td></tr>';
	}
	echo '
			</tbody>
		</table>
	</div>';
}
