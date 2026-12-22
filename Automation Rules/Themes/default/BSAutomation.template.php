<?php
/** BoredSkull Automation Rules 1.2.0 admin template. ISC licence. */
if (!defined('SMF')) die('No direct access');

function template_bsar_escape($s)
{
	return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** A rule's own name. Emoji come back as codes from databases without utf8mb4. */
function template_bsar_plain($s)
{
	return template_bsar_escape(BSAR_plain($s));
}

/** Names stored by SMF are already HTML-escaped; normalise before escaping once. */
function template_bsar_name($s)
{
	return template_bsar_escape(BSAR_plain(un_htmlspecialchars((string) $s)));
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
			$out .= '<br><span class="smalltext">' . sprintf($txt['bsar_sum_hours'], (int) $r['delay_hours']) . ($p['no_replies'] ? ', ' . $txt['bsar_no_replies'] : '') . '</span>';
			break;
		case 'topic_replies':
			$out .= '<br><span class="smalltext">' . sprintf($txt['bsar_sum_replies'], $p['reply_count']) . '</span>';
			break;
		case 'post_liked':
			$out .= '<br><span class="smalltext">' . sprintf($txt['bsar_sum_likes'], $p['like_count']) . '</span>';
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
	if ($c['has_link'])
		$parts[] = $txt['bsar_cond_has_link'];
	if ($c['keywords'] !== '')
		$parts[] = $txt['bsar_cond_keywords'] . ': ' . template_bsar_escape($c['keywords']) . ($c['whole_words'] ? ' (' . $txt['bsar_whole_words'] . ')' : '');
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

/** What an event was about, as a link where there is something to link to. */
function template_bsar_event($key)
{
	global $scripturl, $txt;
	if (preg_match('/^(post|reply|edit|likes|topic|stalled|locked|replies|registration|firstpost|milestone|inactive|anniv|birthday):(\d+)/', $key, $m))
	{
		$id = (int) $m[2];
		if (in_array($m[1], array('post', 'reply', 'edit', 'likes'), true))
			return '<a href="' . $scripturl . '?msg=' . $id . '">' . sprintf($txt['bsar_ev_post'], $id) . '</a>';
		if (in_array($m[1], array('topic', 'stalled', 'locked', 'replies'), true))
			return '<a href="' . $scripturl . '?topic=' . $id . '.0">' . sprintf($txt['bsar_ev_topic'], $id) . '</a>';
		return '<a href="' . $scripturl . '?action=profile;u=' . $id . '">' . sprintf($txt['bsar_ev_member'], $id) . '</a>';
	}
	if (preg_match('/^schedule:(\d+)$/', $key, $m))
		return timeformat((int) $m[1]);
	return template_bsar_escape($key);
}

function template_bsar_token()
{
	global $context;
	return '<input type="hidden" name="' . template_bsar_escape($context['session_var']) . '" value="' . template_bsar_escape($context['session_id']) . '">';
}

function template_bsar_form($tab, $more = '')
{
	return '<form method="post" action="' . template_bsar_escape(template_bsar_url($tab)) . '" accept-charset="UTF-8"' . $more . '>';
}

function template_bsar_url($tab)
{
	global $scripturl;
	return $scripturl . '?action=admin;area=modsettings;sa=bsautomation;tab=' . $tab;
}

function template_bsar_admin()
{
	global $context, $txt;
	$e = 'template_bsar_escape';
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsar_title'], '</h3></div>
	<div class="roundframe">
		<div class="buttonlist floatleft">';
	foreach ($context['bsar_tabs'] as $t)
		echo '<a class="button floatnone', $t === $context['bsar_tab'] ? ' active' : '', '" href="', $e(template_bsar_url($t)), '">', $t === 'edit' && !empty($context['bsar_edit']['id_rule']) ? $txt['bsar_edit'] . ' #' . (int) $context['bsar_edit']['id_rule'] : $txt['bsar_tab_' . $t], $t === 'activity' && $context['bsar_waiting'] ? ' <span class="amt">' . $context['bsar_waiting'] . '</span>' : '', '</a>';
	echo '</div>
		<br class="clear">
	</div>';
	if ($context['bsar_error'] !== '')
		echo '
	<div class="errorbox">', $e($context['bsar_error']), '</div>';
	elseif (isset($_GET['done']) && is_string($_GET['done']) && isset($txt['bsar_done_' . $_GET['done']]))
		echo '
	<div class="infobox">', $txt['bsar_done_' . $_GET['done']], '</div>';
	call_user_func('template_bsar_tab_' . $context['bsar_tab']);
}

/* ---- Rules ---- */

function template_bsar_presets()
{
	global $txt;
	$links = array();
	foreach (array('welcome', 'links', 'report', 'nudge', 'regular', 'anniversary', 'birthday', 'weekly', 'comeback') as $k)
		$links[] = '<a href="' . template_bsar_escape(template_bsar_url('edit')) . ';preset=' . $k . '">' . template_bsar_escape($txt['bsar_preset_' . $k]) . '</a>';
	return '<p><strong>' . $txt['bsar_presets'] . ':</strong> ' . implode(' &middot; ', $links) . '</p>';
}

function template_bsar_tab_rules()
{
	global $context, $txt;
	$e = 'template_bsar_escape';
	echo '
	<div class="windowbg">
		<p class="smalltext">', $txt['bsar_safety'], '</p>
		', template_bsar_presets(), '
	</div>';
	if (!$context['bsar_rules'])
		echo '
	<div class="windowbg"><p>', $txt['bsar_no_rules'], '</p></div>';
	else
		echo '
	', template_bsar_form('rules'), '
	<div class="bsar_rules">';
	foreach ($context['bsar_rules'] as $rule)
	{
		$id = (int) $rule['id_rule'];
		$s = (isset($context['bsar_stats'][$id]) ? $context['bsar_stats'][$id] : array()) + array('done' => 0, 'skipped' => 0, 'needs_review' => 0, 'last' => 0);
		echo '
		<div class="windowbg bsar_rule', $rule['enabled'] ? '' : ' bsar_off', '">
			<div class="bsar_head">
				<h4>', template_bsar_plain($rule['rule_name'] !== '' ? $rule['rule_name'] : $txt['bsar_unnamed']), ' <span class="smalltext">#', $id, '</span></h4>
				<span class="bsar_state">', $txt[$rule['enabled'] ? 'bsar_on' : 'bsar_is_off'], '</span>
			</div>', $rule['rule_desc'] !== '' ? '
			<p class="smalltext">' . template_bsar_plain($rule['rule_desc']) . '</p>' : '', '
			<dl class="bsar_flow">
				<dt>', $txt['bsar_when'], '</dt><dd>', template_bsar_trigger_summary($rule), '</dd>
				', $rule['trigger_type'] === 'scheduled' ? '' : '<dt>' . $txt['bsar_if'] . '</dt><dd>' . template_bsar_cond_summary($rule['c']) . '</dd>', '
				<dt>', $txt['bsar_then'], '</dt><dd>', $rule['a'] ? implode('<br>', array_map('template_bsar_action_summary', $rule['a'])) : $txt['bsar_missing'], '</dd>
			</dl>
			<p class="smalltext">', sprintf($txt['bsar_stats_line'], $s['done'], $s['skipped'], $s['needs_review']), $s['last'] ? ' &middot; ' . $txt['bsar_last_fired'] . ' ' . timeformat($s['last']) : '', ' &middot; <a href="', $e(template_bsar_url('activity')), ';rule=', $id, '">', $txt['bsar_history'], '</a></p>
			<div class="bsar_buttons">
				<button class="button floatnone" name="', $rule['enabled'] ? 'disable' : 'enable', '" value="', $id, '">', $txt[$rule['enabled'] ? 'bsar_disable' : 'bsar_enable'], '</button>
				<a class="button floatnone" href="', $e(template_bsar_url('edit')), ';edit=', $id, '">', $txt['bsar_edit_short'], '</a>
				<a class="button floatnone" href="', $e(template_bsar_url('test')), ';rule=', $id, '">', $txt['bsar_dry_run'], '</a>
				<button class="button floatnone" name="copy" value="', $id, '">', $txt['bsar_copy'], '</button>
				<button class="button floatnone" name="export" value="', $id, '">', $txt['bsar_export'], '</button>
				<button class="button floatnone you_sure" name="delete" value="', $id, '" data-confirm="', $e($txt['bsar_confirm_delete']), '">', $txt['bsar_delete'], '</button>
			</div>
		</div>';
	}
	if ($context['bsar_rules'])
		echo '
	</div>
	', template_bsar_token(), '
	</form>';
	echo '
	<div class="windowbg">
		', template_bsar_form('rules', ' enctype="multipart/form-data" class="bsar_line"'), '
			<strong>', $txt['bsar_files'], '</strong>', $context['bsar_rules'] ? '
			<button class="button floatnone" name="export" value="0">' . $txt['bsar_export_all'] . '</button>' : '', '
			<label>', $txt['bsar_import_file'], ' <input type="file" name="rules_file" accept=".json,application/json"></label>
			<button class="button floatnone" name="import" value="1">', $txt['bsar_import'], '</button>
			', template_bsar_token(), '
		</form>
		<p class="smalltext">', $txt['bsar_files_help'], '</p>
	</div>';
}

/* ---- Add or edit ---- */

function template_bsar_number($name, $value, $min, $max, $id = '')
{
	return '<input type="number" name="' . $name . '"' . ($id !== '' ? ' id="' . $id . '"' : '') . ' min="' . $min . '" max="' . $max . '" value="' . (int) $value . '">';
}

function template_bsar_tab_edit()
{
	global $context, $txt;
	$e = 'template_bsar_escape';
	$r = $context['bsar_edit'];
	$trigger = isset($r['trigger_type']) ? $r['trigger_type'] : 'registration';
	$p = isset($r['params']) ? $r['params'] : BSAR_rule_params(array('params' => array('milestone_posts' => 50, 'inactive_days' => 90)));
	$c = isset($r['conditions']) ? $r['conditions'] : array_merge(BSAR_rule_conditions(array('conditions' => '{}')), array('whole_words' => 1));
	$acts = isset($r['actions']) ? $r['actions'] : array(array('type' => 'send_pm'));
	$id = (int) (isset($r['id_rule']) ? $r['id_rule'] : 0);

	if (!$r)
		echo '
	<div class="windowbg">', template_bsar_presets(), '</div>';
	echo '
	', template_bsar_form('edit'), '
	<div class="title_bar"><h4 class="titlebg">', $txt['bsar_when'], '</h4></div>
	<div class="windowbg">
			<dl class="settings">
				<dt><label for="bsar_name">', $txt['bsar_name'], '</label></dt>
				<dd><input type="text" id="bsar_name" name="rule_name" maxlength="80" size="40" required value="', template_bsar_plain(isset($r['rule_name']) ? $r['rule_name'] : ''), '"></dd>
				<dt><label for="bsar_desc">', $txt['bsar_desc'], '</label></dt>
				<dd><input type="text" id="bsar_desc" name="rule_desc" maxlength="255" size="50" value="', template_bsar_plain(isset($r['rule_desc']) ? $r['rule_desc'] : ''), '"></dd>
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
			echo '<option value="', $e($key), '"', $key === $trigger ? ' selected' : '', '>', $e($label), '</option>';
		echo '</optgroup>';
	}
	echo '</select>
					<div class="smalltext" id="bsar_trigger_help"></div></dd>
			</dl>
			<dl class="settings" data-triggers="stalled_topic">
				<dt>', $txt['bsar_hours'], '</dt>
				<dd>', template_bsar_number('hours', isset($r['delay_hours']) ? $r['delay_hours'] : 48, 1, 8760), '
					<label><input type="checkbox" name="no_replies" value="1"', $p['no_replies'] ? ' checked' : '', '> ', $txt['bsar_no_replies'], '</label></dd>
			</dl>
			<dl class="settings" data-triggers="post_milestone">
				<dt>', $txt['bsar_milestone'], '</dt>
				<dd>', template_bsar_number('milestone_posts', max(1, $p['milestone_posts']), 1, 1000000), '</dd>
			</dl>
			<dl class="settings" data-triggers="topic_replies">
				<dt>', $txt['bsar_reply_count'], '</dt>
				<dd>', template_bsar_number('reply_count', $p['reply_count'], 1, 100000), '</dd>
			</dl>
			<dl class="settings" data-triggers="post_liked">
				<dt>', $txt['bsar_like_count'], '</dt>
				<dd>', template_bsar_number('like_count', $p['like_count'], 1, 100000), '</dd>
			</dl>
			<dl class="settings" data-triggers="member_inactive">
				<dt>', $txt['bsar_inactive_days'], '</dt>
				<dd>', template_bsar_number('inactive_days', max(1, $p['inactive_days']), 1, 3650), '</dd>
			</dl>
			<dl class="settings" data-triggers="scheduled">
				<dt>', $txt['bsar_freq'], '</dt>
				<dd><select name="freq" id="bsar_freq">';
	foreach (array('daily', 'weekly', 'monthly') as $f)
		echo '<option value="', $f, '"', $p['freq'] === $f ? ' selected' : '', '>', $txt['bsar_freq_' . $f], '</option>';
	echo '</select>
					<select name="weekday" data-freq="weekly">';
	for ($i = 0; $i < 7; $i++)
		echo '<option value="', $i, '"', (int) $p['weekday'] === $i ? ' selected' : '', '>', $e($txt['days'][$i]), '</option>';
	echo '</select>
					<label data-freq="monthly">', $txt['bsar_monthday'], ' ', template_bsar_number('monthday', $p['monthday'], 1, 28), '</label>
					', $txt['bsar_at'], ' <select name="hour">';
	for ($i = 0; $i < 24; $i++)
		echo '<option value="', $i, '"', (int) $p['hour'] === $i ? ' selected' : '', '>', sprintf('%02d:00', $i), '</option>';
	echo '</select>
					<div class="smalltext">', $txt['bsar_schedule_help'], '</div></dd>
			</dl>
	</div>

	<div id="bsar_conditions">
	<div class="title_bar"><h4 class="titlebg">', $txt['bsar_conditions'], '</h4></div>
	<div class="windowbg">
			<p class="smalltext">', $txt['bsar_conditions_help'], '</p>
			<dl class="settings">
				<dt>', $txt['bsar_match'], '</dt>
				<dd>
					<label><input type="radio" name="match" value="all"', $c['match'] !== 'any' ? ' checked' : '', '> ', $txt['bsar_match_all'], '</label>
					<label><input type="radio" name="match" value="any"', $c['match'] === 'any' ? ' checked' : '', '> ', $txt['bsar_match_any'], '</label>
				</dd>
				<dt>', $txt['bsar_cond_keywords'], '<br><span class="smalltext">', $txt['bsar_keywords_help'], '</span></dt>
				<dd><input type="text" name="c_keywords" maxlength="500" size="50" value="', $e($c['keywords']), '">
					<br><label><input type="checkbox" name="c_whole_words" value="1"', $c['whole_words'] ? ' checked' : '', '> ', $txt['bsar_whole_words'], '</label></dd>
				<dt>', $txt['bsar_cond_has_link'], '</dt>
				<dd><input type="checkbox" name="c_has_link" value="1"', $c['has_link'] ? ' checked' : '', ' aria-label="', $txt['bsar_cond_has_link'], '"></dd>
				<dt>', $txt['bsar_cond_posts'], '</dt>
				<dd>', $txt['bsar_min'], ' ', template_bsar_number('c_min_posts', $c['min_posts'], 0, 100000000), ' ', $txt['bsar_max'], ' ', template_bsar_number('c_max_posts', $c['max_posts'], 0, 100000000), '</dd>
				<dt>', $txt['bsar_cond_age'], '</dt>
				<dd>', $txt['bsar_min'], ' ', template_bsar_number('c_min_age', $c['min_age'], 0, 36500), ' ', $txt['bsar_max'], ' ', template_bsar_number('c_max_age', $c['max_age'], 0, 36500), '</dd>
				<dt>', $txt['bsar_cond_boards'], '</dt>
				<dd><select name="c_boards[]" multiple size="5" aria-label="', $txt['bsar_cond_boards'], '">', template_bsar_options($context['bsar_boards'], $c['boards']), '</select></dd>
				<dt>', $txt['bsar_cond_groups_any'], '</dt>
				<dd><select name="c_groups_any[]" multiple size="5" aria-label="', $txt['bsar_cond_groups_any'], '">', template_bsar_options($context['bsar_all_groups'], $c['groups_any']), '</select></dd>
				<dt>', $txt['bsar_cond_regex'], '<br><span class="smalltext">', $txt['bsar_regex_help'], '</span></dt>
				<dd><input type="text" name="c_regex" maxlength="200" size="50" value="', $e($c['regex']), '"></dd>
			</dl>
			<p class="smalltext"><strong>', $txt['bsar_exclusions'], '</strong> ', $txt['bsar_exclusions_help'], '</p>
			<dl class="settings">
				<dt>', $txt['bsar_cond_exclude_boards'], '</dt>
				<dd><select name="c_exclude_boards[]" multiple size="5" aria-label="', $txt['bsar_cond_exclude_boards'], '">', template_bsar_options($context['bsar_boards'], $c['exclude_boards']), '</select></dd>
				<dt>', $txt['bsar_cond_groups_none'], '</dt>
				<dd><select name="c_groups_none[]" multiple size="5" aria-label="', $txt['bsar_cond_groups_none'], '">', template_bsar_options($context['bsar_all_groups'], $c['groups_none']), '</select></dd>
			</dl>
	</div>
	</div>

	<div class="title_bar"><h4 class="titlebg">', $txt['bsar_actions'], '</h4></div>
	<div class="windowbg">
		<p class="smalltext">', $txt['bsar_actions_help'], '</p>';
	for ($i = 0; $i < 5; $i++)
		template_bsar_action_row($i, isset($acts[$i]) && is_array($acts[$i]) ? $acts[$i] : array('type' => ''));
	echo '
		<button type="button" class="button floatnone" id="bsar_more" hidden>', $txt['bsar_add_action'], '</button>
		<p class="smalltext"><strong>', $txt['bsar_placeholders'], ':</strong> <code>{member_name} {member_link} {member_url} {member_id} {member_posts} {topic_subject} {topic_link} {topic_url} {post_link} {post_url} {post_excerpt} {board_name} {board_link} {board_url} {forum_name} {forum_url} {date} {rule_name} {value}</code><br>', $txt['bsar_placeholders_help'], '</p>
		<dl class="settings">
			<dt><label for="bsar_delay">', $txt['bsar_delay'], '</label><br><span class="smalltext">', $txt['bsar_delay_help'], '</span></dt>
			<dd>', template_bsar_number('action_delay', isset($r['action_delay']) ? $r['action_delay'] : 0, 0, 720, 'bsar_delay'), '</dd>
			<dt><label for="bsar_limit">', $txt['bsar_limit'], '</label><br><span class="smalltext">', $txt['bsar_limit_help'], '</span></dt>
			<dd>', template_bsar_number('daily_limit', $p['daily_limit'], 1, 5000, 'bsar_limit'), '</dd>
		</dl>
	</div>
	<div class="windowbg bsar_buttons">
		<button class="button floatnone" name="save" value="', $id, '">', $txt['bsar_save'], '</button>
		<button class="button floatnone" name="save_on" value="', $id, '">', $txt['bsar_save_on'], '</button>
		<a class="button floatnone" href="', $e(template_bsar_url('rules')), '">', $txt['bsar_cancel'], '</a>
		<span class="smalltext">', $txt['bsar_save_help'], '</span>
	</div>
	', template_bsar_token(), '
	</form>';

	$help = array();
	foreach (array_keys($context['bsar_triggers']) as $k)
		$help[$k] = isset($txt['bsar_th_' . $k]) ? $txt['bsar_th_' . $k] : (BSAR_trigger_group($k) === 'ecosystem' ? $txt['bsar_th_ecosystem'] : '');
	echo '
	<script>
	(function () {
		var help = ', json_encode($help, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ';
		var t = document.getElementById("bsar_trigger"), f = document.getElementById("bsar_freq"), more = document.getElementById("bsar_more");
		function all(sel, fn, from) { Array.prototype.forEach.call((from || document).querySelectorAll(sel), fn); }
		function show(el, on) {
			el.hidden = !on;
			all("input,select,textarea", function (x) { x.disabled = !on; }, el);
			if (/^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName)) el.disabled = !on;
		}
		function has(list, v) { return list.split(",").indexOf(v) !== -1; }
		function freq() {
			all("[data-freq]", function (el) { show(el, t.value === "scheduled" && el.getAttribute("data-freq") === f.value); });
		}
		function trig() {
			all("[data-triggers]", function (el) { show(el, has(el.getAttribute("data-triggers"), t.value)); });
			show(document.getElementById("bsar_conditions"), t.value !== "scheduled");
			document.getElementById("bsar_trigger_help").textContent = help[t.value] || "";
			freq();
		}
		/* A group is only messaged from somebody when it is by PM. */
		function row(r) {
			var type = r.querySelector(".bsar_type").value, m = r.querySelector(".bsar_method");
			all("[data-for]", function (el) { show(el, has(el.getAttribute("data-for"), type)); }, r);
			if (type === "notify_staff" && m.value !== "pm") all("[data-pm]", function (el) { show(el, false); }, r);
		}
		function next() {
			var left = false;
			all(".bsar_action", function (r) { left = left || r.hidden; });
			more.hidden = !left;
		}
		all(".bsar_action", function (r, i) {
			r.querySelector(".bsar_type").addEventListener("change", function () { row(r); });
			r.querySelector(".bsar_method").addEventListener("change", function () { row(r); });
			row(r);
			if (i && !r.querySelector(".bsar_type").value) r.hidden = true;
		});
		more.addEventListener("click", function () {
			var r = document.querySelector(".bsar_action[hidden]");
			if (r) { r.hidden = false; r.querySelector(".bsar_type").focus(); }
			next();
		});
		t.addEventListener("change", trig);
		f.addEventListener("change", freq);
		trig();
		next();
	})();
	</script>';
}

function template_bsar_action_row($i, $a)
{
	global $context, $txt;
	$e = 'template_bsar_escape';
	$v = function ($k, $d = '') use ($a) { return isset($a[$k]) ? $a[$k] : $d; };
	$type = (string) $v('type');
	$n = 'act[' . $i . ']';
	$g = (int) $v('group', 0);
	$sender = (string) $v('sender', $context['bsar_sender_default']);
	if (isset($context['bsar_senders'][(int) $sender]) && ctype_digit($sender))
		$sender = $context['bsar_senders'][(int) $sender];
	echo '
		<div class="bsar_action" data-row="', $i, '">
			<dl class="settings">
				<dt><strong>', sprintf($txt['bsar_action_n'], $i + 1), '</strong></dt>
				<dd><select name="', $n, '[type]" class="bsar_type" aria-label="', sprintf($txt['bsar_action_n'], $i + 1), '"><option value="">', $txt['bsar_a_none'], '</option>';
	foreach (BSAR_action_types() as $t)
		echo '<option value="', $t, '"', $type === $t ? ' selected' : '', '>', $txt['bsar_a_' . $t], '</option>';
	echo '</select></dd>
				<dt data-for="notify_staff">', $txt['bsar_staff_group'], '</dt>
				<dd data-for="notify_staff"><select name="', $n, '[group_staff]">', template_bsar_options($context['bsar_staff_groups'], $type === 'notify_staff' ? $g : 2), '</select></dd>
				<dt data-for="notify_staff">', $txt['bsar_method'], '</dt>
				<dd data-for="notify_staff"><select name="', $n, '[method]" class="bsar_method"><option value="alert"', $v('method', 'alert') !== 'pm' ? ' selected' : '', '>', $txt['bsar_method_alert'], '</option><option value="pm"', $v('method') === 'pm' ? ' selected' : '', '>', $txt['bsar_method_pm'], '</option></select></dd>
				<dt data-for="add_group">', $txt['bsar_group'], '</dt>
				<dd data-for="add_group"><select name="', $n, '[group_add]">', template_bsar_options($context['bsar_groups'], $type === 'add_group' ? $g : 0, $txt['bsar_choose']), '</select><div class="smalltext">', $txt['bsar_group_help'], '</div></dd>
				<dt data-for="remove_group">', $txt['bsar_group'], '</dt>
				<dd data-for="remove_group"><select name="', $n, '[group_remove]">', template_bsar_options($context['bsar_removable_groups'], $type === 'remove_group' ? $g : 0, $txt['bsar_choose']), '</select><div class="smalltext">', $txt['bsar_remove_help'], '</div></dd>
				<dt data-for="post_topic">', $txt['bsar_board'], '</dt>
				<dd data-for="post_topic"><select name="', $n, '[board]">', template_bsar_options($context['bsar_boards'], (int) $v('board', 0), $txt['bsar_choose']), '</select></dd>
				<dt data-for="send_pm,notify_staff,post_reply,post_topic" data-pm>', $txt['bsar_sender'], '<br><span class="smalltext">', $txt['bsar_sender_help'], '</span></dt>
				<dd data-for="send_pm,notify_staff,post_reply,post_topic" data-pm><input type="text" name="', $n, '[sender]" size="25" maxlength="80" value="', $e($sender), '"></dd>
				<dt data-for="send_pm,notify_staff,post_topic" data-pm>', $txt['bsar_subject'], '</dt>
				<dd data-for="send_pm,notify_staff,post_topic" data-pm><input type="text" name="', $n, '[subject]" maxlength="100" size="50" value="', $e($v('subject', $type === '' ? $txt['bsar_default_subject'] : '')), '"></dd>
				<dt data-for="webhook">', $txt['bsar_webhook_url'], '</dt>
				<dd data-for="webhook"><input type="url" name="', $n, '[url]" maxlength="255" size="60" placeholder="https://" value="', $e($v('url')), '"></dd>
				<dt data-for="webhook">', $txt['bsar_webhook_format'], '</dt>
				<dd data-for="webhook"><select name="', $n, '[format]">';
	foreach (array('json', 'discord', 'slack') as $f)
		echo '<option value="', $f, '"', $v('format', 'json') === $f ? ' selected' : '', '>', $txt['bsar_format_' . $f], '</option>';
	echo '</select></dd>
				<dt data-for="webhook">', $txt['bsar_webhook_secret'], '<br><span class="smalltext">', $txt['bsar_webhook_secret_help'], '</span></dt>
				<dd data-for="webhook"><input type="text" name="', $n, '[secret]" maxlength="64" size="40" autocomplete="off" spellcheck="false" value="', $e($v('secret')), '"></dd>
				<dt data-for="send_pm,send_alert,notify_staff,post_reply,post_topic,webhook">', $txt['bsar_body'], '</dt>
				<dd data-for="send_pm,send_alert,notify_staff,post_reply,post_topic,webhook"><textarea name="', $n, '[body]" rows="4" cols="65" maxlength="4000">', $e($v('body')), '</textarea></dd>
			</dl>
		</div>';
}

/* ---- Test ---- */

function template_bsar_tab_test()
{
	global $context, $txt;
	$e = 'template_bsar_escape';
	$d = isset($context['bsar_dry']) ? $context['bsar_dry'] : null;
	$pick = isset($_POST['dryrun_rule']) ? $_POST['dryrun_rule'] : (isset($_GET['rule']) ? $_GET['rule'] : 0);
	$was = function ($k) { return isset($_POST[$k]) && is_string($_POST[$k]) ? template_bsar_escape($_POST[$k]) : ''; };
	echo '
	<div class="windowbg">
		<p class="smalltext">', $txt['bsar_dry_help'], '</p>';
	if (!$context['bsar_rules'])
		echo '<p>', $txt['bsar_no_rules'], '</p>';
	else
	{
		echo '
		', template_bsar_form('test'), '
		<dl class="settings">
			<dt><label for="bsar_dr">', $txt['bsar_rule'], '</label></dt>
			<dd><select id="bsar_dr" name="dryrun_rule">';
		foreach ($context['bsar_rules'] as $rule)
			echo '<option value="', (int) $rule['id_rule'], '"', is_scalar($pick) && (int) $pick === (int) $rule['id_rule'] ? ' selected' : '', '>', template_bsar_plain($rule['rule_name']), ' (#', (int) $rule['id_rule'], ')</option>';
		echo '</select></dd>
			<dt><label for="bsar_dm">', $txt['bsar_dry_message'], '</label></dt><dd><input type="number" id="bsar_dm" name="t_message" min="0" value="', $was('t_message'), '"></dd>
			<dt><label for="bsar_dt">', $txt['bsar_dry_topic'], '</label></dt><dd><input type="number" id="bsar_dt" name="t_topic" min="0" value="', $was('t_topic'), '"></dd>
			<dt><label for="bsar_du">', $txt['bsar_dry_member'], '</label></dt><dd><input type="text" id="bsar_du" name="t_member" size="25" value="', $was('t_member'), '"></dd>
			<dt><label for="bsar_dv"><code>{value}</code></label></dt><dd><input type="number" id="bsar_dv" name="t_value" min="0" value="', $was('t_value'), '"></dd>
		</dl>
		<button class="button floatnone" name="dryrun" value="1">', $txt['bsar_dry_run'], '</button>', $d && $d['has_hook'] ? '
		<button class="button floatnone" name="send_hooks" value="1">' . $txt['bsar_send_hooks'] . '</button>' : '', '
		', template_bsar_token(), '
		</form>';
	}
	echo '
	</div>';
	if (!$d)
		return;
	foreach ($d['hooks'] as $n => $result)
		echo '
	<div class="', $result === true ? 'infobox' : 'errorbox', '">', sprintf($txt['bsar_action_n'], $n), ': ', $result === true ? $txt['bsar_hook_ok'] : $e($result), '</div>';
	echo '
	<div class="', $d['pass'] ? 'infobox' : 'errorbox', '">', $d['pass'] ? $txt['bsar_dry_pass'] : $txt['bsar_dry_fail'], $d['why'] ? ' ' . $e(implode(' ', $d['why'])) : '', $d['capped'] ? '<br>' . $txt['bsar_dry_capped'] : '', '</div>';
	if ($d['tests'])
	{
		echo '
	<div class="windowbg"><ul class="bsar_tests">';
		foreach ($d['tests'] as $k => $ok)
			echo '<li>', $ok ? '&#10003;' : '&#10007;', ' ', $txt['bsar_cond_' . $k], '</li>';
		echo '</ul></div>';
	}
	foreach ($d['preview'] as $n => $pv)
		echo '
	<div class="title_bar"><h4 class="titlebg">', sprintf($txt['bsar_action_n'], $n + 1), ': ', $txt['bsar_a_' . $pv['type']], '</h4></div>
	<div class="windowbg">', $pv['note'] !== '' ? '<p><em>' . $pv['note'] . '</em></p>' : '', $pv['subject'] !== '' ? '<p><strong>' . $txt['bsar_subject'] . ':</strong> ' . $e($pv['subject']) . '</p>' : '', $pv['body'] !== '' ? '<pre class="bsar_preview">' . $e($pv['body']) . '</pre>' : '', '</div>';
}

/* ---- Activity ---- */

function template_bsar_tab_activity()
{
	global $context, $txt;
	$e = 'template_bsar_escape';
	$name = function ($id) use ($context) { return isset($context['bsar_rules'][$id]) ? template_bsar_plain($context['bsar_rules'][$id]['rule_name']) : '#' . (int) $id; };
	echo '
	<div class="windowbg">
		', template_bsar_form('activity', ' class="bsar_line"'), '
			<button class="button floatnone" name="run" value="1">', $txt['bsar_run'], '</button>
			<span class="smalltext">', $txt['bsar_run_help'], '</span>
			', template_bsar_token(), '
		</form>
		<p>';
	foreach (array('pending', 'running', 'done', 'skipped', 'needs_review', 'reviewed', 'archived') as $status)
		if (!empty($context['bsar_counts'][$status]))
			echo '<strong>', $txt['bsar_status_' . $status], '</strong>: ', comma_format($context['bsar_counts'][$status]), ' &nbsp; ';
	echo '</p>
	</div>';
	if ($context['bsar_reviews'])
	{
		echo '
	<div class="title_bar"><h4 class="titlebg">', $txt['bsar_review'], '</h4></div>
	<div class="windowbg">
		<p class="smalltext">', $txt['bsar_review_help'], '</p>
		', template_bsar_form('activity');
		foreach ($context['bsar_reviews'] as $row)
			echo '
		<div class="bsar_job"><strong>', $name((int) $row['id_rule']), '</strong>, ', template_bsar_event($row['event_key']), '<br><em>', $e($row['note'] !== '' ? $row['note'] : $txt['bsar_interrupted']), '</em>
			<div class="bsar_buttons">', $row['from'] ? '<button class="button floatnone" name="retry_queue" value="' . (int) $row['id_queue'] . '">' . sprintf($txt['bsar_retry'], $row['from']) . '</button> ' : '', '<button class="button floatnone" name="review_queue" value="', (int) $row['id_queue'], '">', $txt['bsar_mark_reviewed'], '</button></div>
		</div>';
		echo template_bsar_token(), '
		</form>
	</div>';
	}
	echo '
	<div class="title_bar"><h4 class="titlebg">', $txt['bsar_logs'], $context['bsar_only'] ? ': ' . $name($context['bsar_only']) : '', '</h4></div>
	<div class="windowbg bsar_scroll">', $context['bsar_only'] ? '
		<p><a href="' . $e(template_bsar_url('activity')) . '">' . $txt['bsar_all_rules'] . '</a></p>' : '';
	if (!$context['bsar_logs'])
		echo '<p>', $txt['bsar_no_logs'], '</p>';
	else
	{
		echo '
		<table class="table_grid">
			<thead><tr class="title_bar"><th>', $txt['bsar_time'], '</th><th>', $txt['bsar_rule'], '</th><th>', $txt['bsar_event'], '</th><th>', $txt['bsar_status'], '</th><th>', $txt['bsar_detail'], '</th></tr></thead>
			<tbody>';
		foreach ($context['bsar_logs'] as $l)
			echo '
				<tr class="windowbg"><td>', timeformat((int) $l['logged_at']), '</td><td>', $name((int) $l['id_rule']), '</td><td>', template_bsar_event($l['event_key']), '</td><td class="bsar_', $e($l['status']), '">', isset($txt['bsar_status_' . $l['status']]) ? $txt['bsar_status_' . $l['status']] : $e($l['status']), '</td><td>', $e($l['note']), '</td></tr>';
		echo '
			</tbody>
		</table>';
	}
	echo '
	</div>';
}
