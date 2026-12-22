<?php
// SPDX-License-Identifier: ISC
if (!defined('SMF'))
	exit;

function template_bsf_hidden()
{
	global $context;
	echo '
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		<input type="hidden" name="', $context['bsf-admin_token_var'], '" value="', $context['bsf-admin_token'], '">';
}

function template_bsf_admin()
{
	global $context, $scripturl, $txt;
	$e = function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
	$base = $scripturl . '?action=admin;area=modsettings;sa=bsfurls';
	$tab = $context['bsf_tab'];
	$action = $base . ($tab !== 'settings' ? ';tab=' . $tab : '');

	echo '
	<style>
		.bsf-pre { white-space: pre-wrap; word-break: break-all; padding: 8px; }
		.bsf-wide { width: 100%; max-width: 40em; }
		.bsf-chips { display: flex; flex-wrap: wrap; gap: 4px 12px; margin: 4px 0 8px; }
		.bsf-chips code { white-space: nowrap; }
		.bsf-num { width: 5em; }
		.bsf-stats { display: flex; flex-wrap: wrap; gap: 8px 24px; margin: 6px 0 10px; }
		.bsf-stats strong { font-size: 1.3em; display: block; }
		.bsf-stats .bsf-when, .bsf-stats .bsf-when strong { font-size: 1em; display: inline; }
		.bsf-step { margin: 16px 0 4px; }
		.bsf-step:first-of-type { margin-top: 8px; }
		.bsf-table { width: 100%; margin: 6px 0 10px; }
		.bsf-actions { margin-top: 8px; display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
		.bsf-tabs { margin: 8px 0; }
		.bsf-names { display: grid; grid-template-columns: max-content max-content; gap: 4px 10px; align-items: center; }
		.bsf-table td { word-break: break-word; }
		#bsf-manual-text { width: 100%; min-height: 9em; font-family: monospace; }
	</style>
	<div class="cat_bar"><h3 class="catbg">', $txt['bsf_title'], '</h3></div>';
	if ($context['bsf_notice'] !== '')
		echo '<div class="infobox">', $e($context['bsf_notice']), '</div>';
	echo '<div class="bsf-actions bsf-tabs">';
	foreach (array('settings', 'import', 'old', 'missing') as $name)
		echo '<a class="button', $name === $tab ? ' active' : '', '" href="', $base, $name !== 'settings' ? ';tab=' . $name : '', '"', $name === $tab ? ' aria-current="page"' : '', '>', $txt['bsf_tab_' . $name], '</a>';
	echo '</div>';
	call_user_func('template_bsf_' . $tab, $e, $action);
}

function template_bsf_settings($e, $action)
{
	global $context, $txt;
	echo '<p class="information">', $txt['bsf_intro'], '</p>';

	// Publishing and link options.
	echo '
	<form method="post" action="', $action, '">
		<div class="windowbg">
			<dl class="settings">';
	foreach ($context['bsf_routes'] as $key => $route)
	{
		echo '
				<dt><label for="', $key, '">', $txt[$key], '</label></dt>
				<dd><input type="checkbox" id="', $key, '" name="', $key, '"', $route['enabled'] ? ' checked' : '', '>';
		if (isset($context['bsf_examples'][$key]))
			echo ' <a class="button" data-bsf-preview data-bsf-probe="', $e($route['probe']), '" href="', $e($context['bsf_examples'][$key]), '">', $txt['bsf_preview'], '</a>';
		echo ' <a data-bsf-probe="', $e($route['probe']), '" href="', $e($route['probe']), '">', $txt['bsf_test'], '</a> ', $route['checked'] ? $txt['bsf_pass'] : '', '</dd>';
	}
	$o = $context['bsf_options'];
	foreach (array('bsf_resolve', 'bsf_force', 'bsf_feeds') as $key)
		echo '
				<dt><label for="', $key, '">', $txt[$key], '</label><br><span class="smalltext">', $txt[$key . '_help'], '</span></dt>
				<dd><input type="checkbox" id="', $key, '" name="', $key, '"', $o[$key] ? ' checked' : '', '></dd>';
	echo '
				<dt><label for="bsf_slug_ascii">', $txt['bsf_slug_ascii'], '</label><br><span class="smalltext">', $txt['bsf_slug_ascii_help'], '</span></dt>
				<dd><input type="checkbox" id="bsf_slug_ascii" name="bsf_slug_ascii"', $o['bsf_slug_ascii'] ? ' checked' : '', '></dd>
				<dt><label for="bsf_slug_length">', $txt['bsf_slug_length'], '</label><br><span class="smalltext">', $txt['bsf_slug_length_help'], '</span></dt>
				<dd><input type="number" class="bsf-num" id="bsf_slug_length" name="bsf_slug_length" min="16" max="72" value="', $o['bsf_slug_length'], '">';
	if (!empty($context['bsf_slug_sample']))
		echo '<br><span class="smalltext">', $e($context['bsf_slug_sample'][0]), ' &rarr; <code>', $e($context['bsf_slug_sample'][1]), '</code></span>';
	echo '</dd>
				<dt><label for="bsf_stopwords">', $txt['bsf_stopwords'], '</label><br><span class="smalltext">', $txt['bsf_stopwords_help'], '</span></dt>
				<dd><input type="text" class="bsf-wide" id="bsf_stopwords" name="bsf_stopwords" value="', $e($o['bsf_stopwords']), '" placeholder="a, an, the, and, of"></dd>
				<dt><label for="bsf_name_board">', $txt['bsf_names'], '</label><br><span class="smalltext">', $txt['bsf_names_help'], '</span></dt>
				<dd class="bsf-names">';
	foreach ($context['bsf_names'] as $kind => $name)
		echo '<label for="bsf_name_', $kind, '">', $txt['bsf_name_' . $kind], '</label> <span>/<input type="text" id="bsf_name_', $kind, '" name="bsf_name[', $kind, ']" value="', $e($name[0]), '" placeholder="', $name[1], '" maxlength="32" size="14">/</span>';
	echo '</dd>
				<dt><label for="bsf_legacy_stats">', $txt['bsf_legacy_stats'], '</label></dt>
				<dd><input type="checkbox" id="bsf_legacy_stats" name="bsf_legacy_stats"', $o['bsf_legacy_stats'] ? ' checked' : '', '></dd>
				<dt><label for="bsf_missing">', $txt['bsf_missing_log'], '</label><br><span class="smalltext">', $txt['bsf_missing_log_help'], '</span></dt>
				<dd><input type="checkbox" id="bsf_missing" name="bsf_missing"', $o['bsf_missing'] ? ' checked' : '', '></dd>
			</dl>
			<p role="status" id="bsf-status" data-ok="', $e($txt['bsf_pass']), '" data-fail="', $e($txt['bsf_failed']), '"></p>
			<p>', $txt['bsf_state_' . $context['bsf_rule_state']], '</p>
			<details id="bsf-setup"><summary>', $txt['bsf_setup'], '</summary>
				<p>', $txt['bsf_apache'], '</p><pre class="bsf-pre">', $e($context['bsf_apache']), '</pre>
				<p>', $txt['bsf_nginx'], '</p><pre class="bsf-pre">', $e($context['bsf_nginx']), '</pre>
			</details>
			<div class="bsf-actions"><button type="submit" class="button">', $txt['save'], '</button></div>
		</div>';
	template_bsf_hidden();
	echo '
	</form>';

}

function template_bsf_import($e, $action)
{
	global $context, $txt;
	echo '
	<div class="cat_bar" id="bsf-import"><h3 class="catbg">', $txt['bsf_migrate'], '</h3></div>
	<div class="windowbg">
		<p>', $txt['bsf_migrate_intro'], '</p>';
	if ($context['bsf_root_mismatch'] !== '')
		echo '<p class="noticebox">', sprintf($txt['bsf_root_mismatch'], $e($context['bsf_root_mismatch'])), '</p>';
	echo '
		<h4 class="bsf-step">', $txt['bsf_step_boards'], '</h4>';
	if ($context['bsf_issues'])
		echo '<p class="noticebox">', sprintf($txt['bsf_bad_source'], $e(implode(', ', $context['bsf_issues']))), '</p>';
	if (!$context['bsf_has_board_source'])
		echo '<p>', $txt['bsf_no_board_source'], '</p>';
	elseif (!$context['bsf_rows'])
		echo '<p>', $txt['bsf_empty_source'], '</p>';
	else
	{
		echo '
		<form method="post" action="', $action, '">
			<p>', $txt['bsf_migrate_help'], '</p>
			<table class="table_grid bsf-table"><thead><tr class="title_bar">
				<th><input type="checkbox" data-bsf-all="bsf_select[]" aria-label="', $e($txt['bsf_select_all']), '"></th>
				<th>', $txt['bsf_alias'], '</th><th>', $txt['bsf_target'], '</th><th>', $txt['bsf_status'], '</th></tr></thead><tbody>';
		foreach ($context['bsf_rows'] as $row)
		{
			echo '<tr class="windowbg"><td>';
			if ($row['status'] === 'ready')
				echo '<input type="checkbox" aria-label="', $e($row['path']), '" name="bsf_select[]" value="', $e($row['path']), '" checked>';
			echo '</td><td>/', $e($row['path']), '/</td><td>', $e(html_entity_decode($row['target'], ENT_QUOTES, 'UTF-8')), '</td><td>', $txt['bsf_' . $row['status']], '</td></tr>';
		}
		echo '</tbody></table>
			<div class="bsf-actions"><button class="button" name="bsf_import" value="1">', $txt['bsf_import'], '</button></div>';
		template_bsf_hidden();
		echo '
		</form>';
	}

	echo '
		<h4 class="bsf-step">', $txt['bsf_step_topics'], '</h4>';
	if (!$context['bsf_legacy_table'])
		echo '<p class="errorbox">', $txt['bsf_no_table'], '</p>';
	elseif (!$context['bsf_topic_sources'])
		echo '<p>', $txt['bsf_no_topic_source'], '</p>';
	else
	{
		echo '
		<form method="post" action="', $action, '">
			<p>', $txt['bsf_topics_help'], '</p>';
		$first = true;
		foreach ($context['bsf_topic_sources'] as $source => $count)
		{
			echo '<label><input type="radio" name="bsf_source" value="', $source, '"', $first ? ' checked' : '', '> ', sprintf($txt['bsf_source_' . $source], comma_format($count)), '</label><br>';
			$first = false;
		}
		if (!$context['bsf_aliases'])
			echo '<p class="noticebox">', $txt['bsf_topics_need_aliases'], '</p>';
		echo '
			<div class="bsf-actions"><button class="button" name="bsf_import_topics" value="1">', $txt['bsf_import_topics'], '</button></div>';
		template_bsf_hidden();
		echo '
		</form>';
	}

	// Step 3: other old addresses.
	$l = $context['bsf_legacy'];
	echo '
		<h4 class="bsf-step">', $txt['bsf_step_extra'], '</h4>
		<form method="post" action="', $action, '">
			<p>', $txt['bsf_extra_help'], '</p>
			<label><input type="checkbox" name="bsf_legacy_profiles"', $l['bsf_legacy_profiles'] ? ' checked' : '', '> ', $txt['bsf_legacy_profiles'], '</label>', $context['bsf_profile_source'] ? ' <span class="smalltext">(' . $txt['bsf_profiles_were_on'] . ')</span>' : '', '<br>
			<label><input type="checkbox" name="bsf_legacy_numeric"', $l['bsf_legacy_numeric'] ? ' checked' : '', '> ', $txt['bsf_legacy_numeric'], '</label><br>';
	if ($context['bsf_source_actions'])
	{
		echo '
			<p><label><input type="checkbox" data-bsf-all="bsf_actions[]"> ', sprintf($txt['bsf_legacy_actions_found'], count($context['bsf_source_actions'])), '</label></p>
			<div class="bsf-chips">';
		foreach ($context['bsf_source_actions'] as $act)
			echo '<label><input type="checkbox" name="bsf_actions[]" value="', $e($act), '"', in_array($act, $context['bsf_legacy_actions'], true) ? ' checked' : '', '> <code>/', $e($act), '/</code></label>';
		echo '
			</div>';
	}
	elseif ($context['bsf_has_action_source'])
		echo '<p>', $txt['bsf_no_actions'], '</p>';
	echo '
			<div class="bsf-actions"><button class="button" name="bsf_import_extra" value="1">', $txt['bsf_import_extra'], '</button></div>';
	template_bsf_hidden();
	echo '
		</form>';

	// Step 4: switch Pretty URLs off.
	echo '
		<h4 class="bsf-step">', $txt['bsf_step_retire'], '</h4>';
	if ($context['bsf_pretty_block'] === 'none' && !$context['bsf_pretty_on'])
		echo '<p>', $txt['bsf_retire_clean'], '</p>';
	else
	{
		echo '
		<form method="post" action="', $action, '">
			<p>', $txt['bsf_retire_help'], '</p>';
		if ($context['bsf_pretty_block'] === 'unsafe')
			echo '<p class="noticebox">', $txt['bsf_retire_unsafe_note'], '</p>';
		echo '
			<div class="bsf-actions"><button class="button" name="bsf_retire" value="1" data-bsf-confirm="', $e($txt['bsf_retire_confirm']), '">', $txt['bsf_retire'], '</button></div>';
		template_bsf_hidden();
		echo '
		</form>';
	}

	if ($context['bsf_legacy_table'])
	{
		echo '
		<h4 class="bsf-step">', $txt['bsf_step_manual'], '</h4>
		<form method="post" action="', $action, '">
			<p>', $txt['bsf_manual_help'], '</p>
			<textarea id="bsf-manual-text" name="bsf_manual_text" spellcheck="false" placeholder="board, general-talk, 1&#10;topic, general-talk/welcome-to-smf, 1&#10;action, recent"></textarea>
			<div class="bsf-actions"><button class="button" name="bsf_manual" value="1">', $txt['bsf_manual_import'], '</button></div>';
		template_bsf_hidden();
		echo '
		</form>';
	}
	echo '
	</div>';

}

/** Old addresses: what is imported, how much it is used, and a tester. */
function template_bsf_old($e, $action)
{
	global $context, $scripturl, $txt;
	$s = $context['bsf_stats'];
	echo '
	<div class="cat_bar" id="bsf-legacy"><h3 class="catbg">', $txt['bsf_legacy'], '</h3></div>
	<div class="windowbg">
		<div class="bsf-stats">
			<div><strong>', comma_format(count($context['bsf_aliases'])), '</strong>', $txt['bsf_stat_aliases'], '</div>
			<div><strong>', comma_format($s['count']), '</strong>', $txt['bsf_stat_topics'], '</div>
			<div><strong>', comma_format(count($context['bsf_legacy_actions'])), '</strong>', $txt['bsf_stat_actions'], '</div>
			<div><strong>', comma_format($s['hits']), '</strong>', $txt['bsf_stat_hits'], '</div>
			<div><strong><span class="bsf-when">', $s['last'] ? timeformat($s['last']) : $txt['bsf_never'], '</span></strong>', $txt['bsf_stat_last'], '</div>
		</div>
		<form method="post" action="', $action, '">
			<label for="bsf_test_input">', $txt['bsf_test_label'], '</label>
			<div class="bsf-actions"><input type="text" id="bsf_test_input" name="bsf_test_input" size="60" placeholder="/general-talk/welcome-to-smf/msg5/" value="', $e($context['bsf_test'][0] ?? ''), '">
			<button class="button" name="bsf_test_url" value="1">', $txt['bsf_test_go'], '</button></div>';
	template_bsf_hidden();
	echo '
		</form>';
	if ($context['bsf_test'])
	{
		list($kind, $data) = $context['bsf_test'][1];
		echo '<p class="', in_array($kind, array('board', 'topic', 'member', 'action'), true) ? 'infobox' : 'noticebox', '">';
		if ($kind === 'board' || $kind === 'topic' || $kind === 'member')
			echo sprintf($txt['bsf_test_' . $kind], $data['id'], $e(html_entity_decode($data['title'], ENT_QUOTES, 'UTF-8'))), ' <a href="', $e($data['url']), '">', $e(rawurldecode($data['url'])), '</a>';
		elseif ($kind === 'action')
			echo sprintf($txt['bsf_test_action'], $e($data));
		else
			echo sprintf($txt['bsf_test_' . $kind], $e($data));
		echo '</p>';
	}

	if ($s['top'])
	{
		echo '
		<h4 class="bsf-step">', $txt['bsf_top'], '</h4>
		<table class="table_grid bsf-table"><thead><tr class="title_bar"><th>', $txt['bsf_old_slug'], '</th><th>', $txt['bsf_target'], '</th><th>', $txt['bsf_stat_hits'], '</th><th>', $txt['bsf_stat_last'], '</th></tr></thead><tbody>';
		foreach ($s['top'] as $row)
			echo '<tr class="windowbg"><td>', $e($row['slug']), '</td><td><a href="', $scripturl, '?topic=', (int) $row['id_topic'], '.0">', $row['subject'] !== null ? $e(html_entity_decode($row['subject'], ENT_QUOTES, 'UTF-8')) : '#' . (int) $row['id_topic'], '</a></td><td>', comma_format($row['hits']), '</td><td>', $row['last_hit'] ? timeformat($row['last_hit']) : '', '</td></tr>';
		echo '</tbody></table>';
	}

	if ($context['bsf_aliases'])
	{
		echo '
		<h4 class="bsf-step">', $txt['bsf_aliases'], '</h4>
		<form method="post" action="', $action, '">
			<table class="table_grid bsf-table"><thead><tr class="title_bar"><th></th><th>', $txt['bsf_alias'], '</th><th>', $txt['bsf_target'], '</th></tr></thead><tbody>';
		foreach ($context['bsf_aliases'] as $path => $alias)
			echo '<tr class="windowbg"><td><input type="checkbox" name="bsf_remove[]" value="', $e($path), '" aria-label="', $e($path), '"></td><td>/', $e($path), '/</td><td>', $alias['name'] !== '' ? $e(html_entity_decode($alias['name'], ENT_QUOTES, 'UTF-8')) : $txt['bsf_missing'] . ' (#' . $alias['id'] . ')', '</td></tr>';
		echo '</tbody></table>
			<div class="bsf-actions"><button class="button" name="bsf_remove_aliases" value="1" data-bsf-confirm="', $e($txt['bsf_confirm']), '">', $txt['bsf_remove_aliases'], '</button></div>';
		template_bsf_hidden();
		echo '
		</form>';
	}

	echo '
		<form method="post" action="', $action, '">
			<div class="bsf-actions">
				<a class="button" href="', $e($context['bsf_export_url']), '">', $txt['bsf_export'], '</a>';
	if ($s['count'])
		echo '
				<button class="button" name="bsf_clear_topics" value="1" data-bsf-confirm="', $e($txt['bsf_confirm']), '">', $txt['bsf_clear_topics'], '</button>';
	if ($context['bsf_legacy_actions'])
		echo '
				<button class="button" name="bsf_remove_actions" value="1" data-bsf-confirm="', $e($txt['bsf_confirm']), '">', $txt['bsf_remove_actions'], '</button>';
	echo '
			</div>';
	template_bsf_hidden();
	echo '
		</form>';
	echo '
	</div>';
}

/** Addresses that weren't found, and where to send them from now on. */
function template_bsf_missing($e, $action)
{
	global $context, $txt;
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsf_tab_missing'], '</h3></div>
	<div class="windowbg">
		<p>', $txt['bsf_missing_help'], '</p>';
	if (!$context['bsf_missing_on'])
		echo '<p class="noticebox">', $txt['bsf_missing_off'], '</p>';
	if (!$context['bsf_missing'])
		echo '<p>', $txt['bsf_missing_none'], '</p>';
	else
	{
		echo '
		<form method="post" action="', $action, '">
			<table class="table_grid bsf-table"><thead><tr class="title_bar"><th>', $txt['bsf_missing_path'], '</th><th>', $txt['bsf_stat_hits'], '</th><th>', $txt['bsf_stat_last'], '</th><th>', $txt['bsf_send_to'], '</th></tr></thead><tbody>';
		foreach ($context['bsf_missing'] as $row)
			echo '<tr class="windowbg"><td>/', $e($row['path']), '/', $row['referer'] !== '' ? '<br><span class="smalltext">' . sprintf($txt['bsf_missing_from'], $e($row['referer'])) . '</span>' : '', '</td><td>', comma_format($row['hits']), '</td><td>', timeformat($row['last_hit']), '</td>
				<td><input type="text" name="bsf_to[', $e($row['path']), ']" size="8" placeholder="T12" aria-label="', $e(sprintf($txt['bsf_send_label'], $row['path'])), '"></td></tr>';
		echo '</tbody></table>
			<div class="bsf-actions"><button class="button" name="bsf_map" value="1">', $txt['bsf_map'], '</button>
				<button class="button" name="bsf_forget" value="1" data-bsf-confirm="', $e($txt['bsf_forget_confirm']), '">', $txt['bsf_forget'], '</button></div>';
		template_bsf_hidden();
		echo '
		</form>';
	}
	echo '
	</div>';
}
