<?php

/**
 * Solved Pro templates
 *
 * @package SolvedPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

/**
 * Banner shown above a solved topic.
 */
function template_solvedpro_banner_above()
{
	global $context, $txt;

	if (empty($context['solvedpro']['solved']))
		return;

	$sp = $context['solvedpro'];

	echo '
	<div class="solvedpro_banner" role="note">
		<div class="solvedpro_banner_head">
			<span class="solvedpro_check" aria-hidden="true">&#10003;</span>
			<strong>', $txt['solvedpro_banner_solved'], '</strong>';

	if (!empty($sp['solved_by']))
		echo '
			<span class="solvedpro_banner_by">', sprintf($txt['solvedpro_banner_by'], $sp['solved_by'], $sp['solved_time']), '</span>';
	elseif (!empty($sp['solved_time']))
		echo '
			<span class="solvedpro_banner_by">', $sp['solved_time'], '</span>';

	echo '
		</div>';

	if (!empty($sp['solution']))
	{
		echo '
		<div class="solvedpro_banner_body">
			<div class="solvedpro_banner_meta">', sprintf($txt['solvedpro_banner_answer_by'], $sp['solution']['poster_link']), ' &middot; ', $sp['solution']['time'], '</div>
			<div class="solvedpro_excerpt', $sp['solution']['full'] ? ' solvedpro_excerpt_full' : '', '">', $sp['solution']['excerpt'], '</div>
			<a class="button solvedpro_jump" href="', $sp['solution']['href'], '">', $txt['solvedpro_jump'], '</a>
		</div>';
	}

	echo '
	</div>';
}

function template_solvedpro_banner_below()
{
}

/**
 * Unsolved topics list.
 */
function template_solvedpro_unsolved()
{
	global $context, $txt, $scripturl;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">
			<span class="main_icons valid"></span> ', $txt['solvedpro_unsolved_topics'], '
			<span class="floatright smalltext">', sprintf($txt['solvedpro_unsolved_count'], comma_format($context['solvedpro_total'])), '</span>
		</h3>
	</div>
	<div class="information solvedpro_filters">
		<form action="', $scripturl, '" method="get" accept-charset="', $context['character_set'], '">
			<input type="hidden" name="action" value="solvedpro">
			<input type="hidden" name="sa" value="unsolved">
			<label for="solvedpro_b">', $txt['solvedpro_filter_board'], '</label>
			<select name="b" id="solvedpro_b">
				<option value="0">', $txt['solvedpro_all_boards'], '</option>';

	foreach ($context['solvedpro_boards'] as $id => $name)
		echo '
				<option value="', $id, '"', $context['solvedpro_filter_board'] == $id ? ' selected' : '', '>', $name, '</option>';

	echo '
			</select>
			<label><input type="checkbox" name="noreplies" value="1"', $context['solvedpro_filter_noreplies'] ? ' checked' : '', '> ', $txt['solvedpro_filter_noreplies'], '</label>
			<input type="submit" class="button" value="', $txt['solvedpro_filter_go'], '">
			<a class="button" href="', $scripturl, '?action=solvedpro;sa=top">', $txt['solvedpro_top_solvers'], '</a>
		</form>
	</div>';

	if (empty($context['solvedpro_topics']))
	{
		echo '
	<div class="windowbg centertext">', $txt['solvedpro_unsolved_none'], '</div>';
		return;
	}

	echo '
	<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>
	<div class="solvedpro_list">';

	foreach ($context['solvedpro_topics'] as $topic)
		echo '
		<div class="windowbg solvedpro_row">
			<div class="solvedpro_row_main">
				<a class="solvedpro_row_subject" href="', $topic['href'], '">', $topic['subject'], '</a>
				<div class="smalltext">', sprintf($txt['solvedpro_started_by'], $topic['starter'], $topic['started']), ' &middot; <a href="', $topic['board']['href'], '">', $topic['board']['name'], '</a></div>
			</div>
			<div class="solvedpro_row_stats smalltext">
				', $topic['replies'], ' ', $txt['replies'], '<br>', $topic['views'], ' ', $txt['views'], '
			</div>
			<div class="solvedpro_row_last smalltext">
				<a href="', $topic['last_href'], '">', $topic['last_time'], '</a><br>', $txt['by'], ' ', $topic['last_poster'], '
			</div>
		</div>';

	echo '
	</div>
	<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
}

/**
 * Top solvers.
 */
function template_solvedpro_top()
{
	global $context, $txt, $scripturl;

	echo '
	<div class="cat_bar">
		<h3 class="catbg"><span class="main_icons valid"></span> ', $txt['solvedpro_top_solvers'], '</h3>
	</div>
	<div class="information solvedpro_periods">';

	foreach ($context['solvedpro_periods'] as $p)
		echo '
		<a class="button', $context['solvedpro_period'] === $p ? ' active' : '', '" href="', $scripturl, '?action=solvedpro;sa=top;period=', $p, '">', $txt['solvedpro_period_' . $p], '</a>';

	echo '
		<a class="button floatright" href="', $scripturl, '?action=solvedpro;sa=unsolved">', $txt['solvedpro_unsolved_topics'], '</a>
	</div>';

	if (empty($context['solvedpro_top']))
	{
		echo '
	<div class="windowbg centertext">', $txt['solvedpro_top_none'], '</div>';
		return;
	}

	$max = max(1, $context['solvedpro_top'][0]['raw']);

	echo '
	<div class="windowbg">
		<ol class="solvedpro_top">';

	foreach ($context['solvedpro_top'] as $i => $m)
		echo '
			<li>
				<span class="solvedpro_rank">', $i + 1, '</span>
				<span class="solvedpro_top_name">', $m['link'], '</span>
				<span class="solvedpro_bar"><span style="width: ', round($m['raw'] / $max * 100), '%;"></span></span>
				<span class="solvedpro_top_count">', $m['solutions'], '</span>
			</li>';

	echo '
		</ol>
	</div>';
}

/**
 * Admin: per-board settings table.
 */
function template_solvedpro_admin_boards()
{
	global $context, $txt;

	$cols = array('enabled', 'starter_can', 'require_post', 'starter_unsolve', 'auto_lock', 'move_to', 'reminder_days', 'color');

	if (!empty($context['solvedpro_saved']))
		echo '
	<div class="infobox">', $txt['settings_saved'], '</div>';

	echo '
	<form action="', $context['post_url'], '" method="post" accept-charset="', $context['character_set'], '" id="solvedpro_boards_form">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['solvedpro_tab_boards'], '</h3>
		</div>
		<div class="windowbg solvedpro_admin_wrap">
			<table class="table_grid solvedpro_admin_boards">
				<thead>
					<tr class="title_bar">
						<th scope="col" class="lefttext">', $txt['solvedpro_col_board'], '</th>';

	foreach ($cols as $c)
	{
		echo '
						<th scope="col" title="', isset($txt['solvedpro_board_' . $c . '_desc']) ? strip_tags($txt['solvedpro_board_' . $c . '_desc']) : '', '">', $txt['solvedpro_board_' . $c];

		if (in_array($c, array('enabled', 'starter_can', 'require_post', 'starter_unsolve', 'auto_lock'), true))
			echo '<br><input type="checkbox" class="solvedpro_toggle_col" data-col="', $c, '" title="', $txt['solvedpro_toggle_all'], '">';

		echo '</th>';
	}

	echo '
					</tr>
				</thead>
				<tbody>';

	$lastCat = null;
	foreach ($context['solvedpro_admin_boards'] as $id => $b)
	{
		if ($lastCat !== $b['id_cat'])
		{
			echo '
					<tr class="solvedpro_cat_row"><td colspan="', count($cols) + 1, '"><strong>', $b['cat'], '</strong></td></tr>';
			$lastCat = $b['id_cat'];
		}

		echo '
					<tr class="windowbg">
						<td class="lefttext" style="padding-left: ', 0.5 + $b['level'] * 1.25, 'em;">', $b['name'], '</td>';

		foreach ($cols as $c)
			echo '
						<td class="centertext">', $b['fields'][$c], '</td>';

		echo '
					</tr>';
	}

	echo '
				</tbody>
			</table>
			<p class="smalltext">', $txt['solvedpro_boards_perm_note'], '</p>
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="hidden" name="', $context['admin-solvedpro_token_var'], '" value="', $context['admin-solvedpro_token'], '">
			<input type="submit" class="button" value="', $txt['save'], '">
		</div>
	</form>
	<script>
		document.querySelectorAll(".solvedpro_toggle_col").forEach(function (toggle) {
			toggle.addEventListener("change", function () {
				var col = this.getAttribute("data-col"), checked = this.checked;
				document.querySelectorAll("#solvedpro_boards_form input[data-solvedpro-col=\"" + col + "\"]").forEach(function (box) {
					box.checked = checked;
				});
			});
		});
	</script>';
}

/**
 * Admin: maintenance tasks.
 */
function template_solvedpro_admin_maintenance()
{
	global $context, $txt;

	if (!empty($context['solvedpro_maint_result']))
		echo '
	<div class="infobox">', $context['solvedpro_maint_result'], '</div>';

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['solvedpro_tab_maintenance'], '</h3>
	</div>';

	foreach ($context['solvedpro_maint_tasks'] as $task)
		echo '
	<div class="windowbg solvedpro_maint_task">
		<form action="', $context['post_url'], '" method="post" accept-charset="', $context['character_set'], '"', in_array($task, array('clearlog', 'clearreminders'), true) ? ' onsubmit="return confirm(\'' . addcslashes($txt['solvedpro_maint_confirm'], "'") . '\');"' : '', '>
			<h4>', $txt['solvedpro_maint_' . $task], '</h4>
			<p class="smalltext">', $txt['solvedpro_maint_' . $task . '_desc'], '</p>
			<input type="hidden" name="task" value="', $task, '">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="hidden" name="', $context['admin-solvedpro-maint_token_var'], '" value="', $context['admin-solvedpro-maint_token'], '">
			<input type="submit" class="button" value="', $txt['solvedpro_maint_run'], '">
		</form>
	</div>';
}
