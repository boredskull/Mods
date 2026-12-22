<?php
// Forum Maintenance Centre templates. ISC licence.
if (!defined('SMF'))
	die('No direct access');

function template_fmc()
{
	global $context, $scripturl, $txt;
	$e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
	$plain = function ($s) { return html_entity_decode((string) $s, ENT_QUOTES, 'UTF-8'); };
	$report = $context['fmc_report'];
	$job = $report ? $report['job'] : null;
	$words = array();
	foreach (array('working', 'done', 'paused', 'none', 'failed', 'going', 'pause', 'again', 'edit', 'by', 'more', 'saved', 'mark', 'all_checks', 'csv_msg', 'csv_post', 'csv_by', 'csv_link', 'csv_check', 'csv_text', 'csv_marked') as $key)
		$words[$key] = $txt['fmc_js_' . $key];
	foreach (fmc_checks() as $check)
		$words['check_' . $check] = $txt['fmc_' . $check];

	echo '
	<div id="fmc" data-words="', $e(json_encode($words)), '" data-url="', $e($scripturl), '">';
	if ($context['fmc_last'])
	{
		$last = $context['fmc_last'];
		echo '
		<div class="', empty($last['found']) ? 'infobox' : 'noticebox', '" id="fmc-last">', sprintf($txt['fmc_last'], timeformat($last['time']), $last['name'], comma_format($last['checked']), comma_format($last['found'])), '</div>';
	}
	echo '
		<div class="cat_bar"><h3 class="catbg">', $txt['fmc_tab'], '</h3></div>
		<form class="windowbg" id="fmc-form" method="post" action="', $scripturl, '?action=admin;area=maintain;sa=fmc">
			<fieldset class="fmc-checks">
				<legend>', $txt['fmc_scan'], '</legend>';
	foreach (fmc_checks() as $check)
		echo '
				<label><input type="checkbox" name="checks[]" value="', $check, '"', !$job || in_array($check, $job['checks'], true) ? ' checked' : '', '> <strong>', $txt['fmc_' . $check], '</strong><span class="smalltext">', $txt['fmc_' . $check . '_desc'], '</span></label>';
	echo '
			</fieldset>
			<div class="fmc-options">
				<label>', $txt['fmc_board'], ' <select name="board"><option value="0">', $txt['fmc_all_boards'], '</option>';
	$cat = null;
	foreach ($context['fmc_boards'] as $id => $board)
	{
		if ($board['cat_name'] !== $cat)
			echo $cat !== null ? '</optgroup>' : '', '<optgroup label="', $e($plain($cat = $board['cat_name'])), '">';
		echo '<option value="', $id, '"', $job && $job['board'] === $id ? ' selected' : '', '>', str_repeat('&nbsp;&nbsp;', (int) $board['child_level']), $e($plain($board['name'])), '</option>';
	}
	echo $cat !== null ? '</optgroup>' : '', '</select></label>';
	if ($context['fmc_recycling'])
		echo '
				<label><input type="checkbox" name="recycled" value="1"', $job && $job['recycled'] ? ' checked' : '', '> ', $txt['fmc_recycled'], '</label>';
	echo '
				<label><input type="checkbox" name="gentle" value="1"', $job && $job['gentle'] ? ' checked' : '', '> ', $txt['fmc_gentle'], '</label>
				<button type="submit" class="button">', $txt['fmc_start'], '</button>
			</div>
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<p class="smalltext">', $txt['fmc_hint'], '</p>
			<noscript><p class="smalltext">', $txt['fmc_manual'], '</p></noscript>
		</form>
		<section id="fmc-report"', $report ? '' : ' hidden', '>
			<div class="cat_bar"><h3 class="catbg">', $txt['fmc_report'], '</h3></div>
			<div class="windowbg">
				<progress id="fmc-progress" max="100" value="', $job ? $job['percent'] : 0, '" aria-label="', $txt['fmc_progress'], '"></progress>
				<p id="fmc-status" role="status">', $job ? $txt[$job['done'] ? 'fmc_js_done' : 'fmc_js_going'] : '', '</p>
				<ul class="fmc-numbers">
					<li><strong id="fmc-checked">', $job ? comma_format($job['checked']) : 0, '</strong> ', $txt['fmc_count'], '</li>
					<li><strong id="fmc-found">', $job ? comma_format($job['found']) : 0, '</strong> ', $txt['fmc_issues'], '</li>
				</ul>
				<div id="fmc-tools" hidden>
					<button type="button" class="button" id="fmc-go" hidden></button>
					<select id="fmc-filter" aria-label="', $txt['fmc_filter'], '"></select>
					<label><input type="checkbox" id="fmc-hide"> ', $txt['fmc_hide'], '</label>
					<button type="button" class="button" id="fmc-csv">', $txt['fmc_csv'], '</button>
					<button type="button" class="button" id="fmc-clear">', $txt['fmc_clear'], '</button>
				</div>';
	// Without JavaScript, carry on a page at a time.
	if ($job && !$job['done'])
	{
		echo '
				<form id="fmc-next" method="post" action="', $scripturl, '?action=admin;area=maintain;sa=fmc">
					<input type="hidden" name="going" value="1"><input type="hidden" name="checks" value="', implode(',', $job['checks']), '">
					<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">';
		foreach (array('board', 'recycled', 'gentle', 'attach_at', 'attach_end', 'post_at', 'post_end', 'checked', 'found') as $key)
			echo '<input type="hidden" name="', $key, '" value="', $job[$key], '">';
		echo '
					<button type="submit" class="button">', $txt['fmc_js_again'], '</button>
				</form>';
	}
	echo '
			</div>
			<table class="table_grid" id="fmc-table"', $report && $report['issues'] ? '' : ' hidden', '>
				<thead><tr class="title_bar"><th class="fmc-tick"></th><th>', $txt['fmc_source'], '</th><th>', $txt['fmc_finding'], '</th><th></th></tr></thead>
				<tbody id="fmc-rows">';
	foreach ($report ? $report['issues'] : array() as $issue)
		echo '
					<tr class="windowbg"><td></td><td>', $issue['msg'] ? '<a href="' . $scripturl . '?msg=' . $issue['msg'] . '" target="_blank" rel="noopener">' . $e($issue['label']) . '</a>' : $e($issue['label']), ' <span class="smalltext">', $e($issue['who']), '</span></td><td>', $e($issue['text']), '</td><td></td></tr>';
	echo '
				</tbody>
			</table>
			<p class="centertext"><button type="button" class="button" id="fmc-more" hidden></button></p>
		</section>
	</div>';
}
