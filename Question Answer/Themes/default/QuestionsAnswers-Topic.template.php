<?php

/**
 * Questions & Answers templates: topics and the post form.
 *
 * @package QuestionsAnswers
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.1
 */

/**
 * Vote box shown at the side of each answer (returned, not echoed).
 */
function template_qa_votebox(array $v)
{
	global $txt;

	$score_title = sprintf($txt['qa_score_title'], $v['up'], $v['down']);
	$out = '
		<div class="qa_votebox" data-msg="' . $v['id'] . '" data-url="' . $v['vote_url'] . '">';

	if ($v['can_vote'])
		$out .= '
			<a href="' . $v['vote_url'] . ';v=up" class="qa_vote qa_up' . ($v['mine'] > 0 ? ' qa_voted' : '') . '" data-v="up" title="' . $txt['qa_vote_up'] . '" aria-label="' . $txt['qa_vote_up'] . '" aria-pressed="' . ($v['mine'] > 0 ? 'true' : 'false') . '" rel="nofollow"></a>';

	$out .= '
			<span class="qa_score' . ($v['score'] > 0 ? ' qa_pos' : ($v['score'] < 0 ? ' qa_neg' : '')) . '" title="' . $score_title . '">' . $v['score'] . '</span>';

	if ($v['can_vote'] && $v['downvotes'])
		$out .= '
			<a href="' . $v['vote_url'] . ';v=down" class="qa_vote qa_down' . ($v['mine'] < 0 ? ' qa_voted' : '') . '" data-v="down" title="' . $txt['qa_vote_down'] . '" aria-label="' . $txt['qa_vote_down'] . '" aria-pressed="' . ($v['mine'] < 0 ? 'true' : 'false') . '" rel="nofollow"></a>';

	if ($v['can_accept'])
		$out .= '
			<a href="' . $v['accept_url'] . '" class="qa_accept' . ($v['accepted'] ? ' qa_is_accepted' : '') . '" title="' . ($v['accepted'] ? $txt['qa_unaccept'] : $txt['qa_accept']) . '" aria-label="' . ($v['accepted'] ? $txt['qa_unaccept'] : $txt['qa_accept']) . '"></a>';
	elseif ($v['accepted'])
		$out .= '
			<span class="qa_accept qa_is_accepted" title="' . $txt['qa_accepted_answer'] . '"></span>';

	$out .= '
		</div>';

	if ($v['accepted'])
		$out .= '
		<div class="qa_accepted_label">' . $txt['qa_accepted_answer'] . '</div>';

	return $out;
}

/**
 * Accepted answer summary under the question (returned, not echoed).
 */
function template_qa_solution(array $s)
{
	global $txt;

	return '
		<div class="qa_solution">
			<div class="qa_solution_head">
				<strong>' . $txt['qa_solution'] . '</strong>
				<span class="smalltext">' . sprintf($txt['qa_solution_by'], $s['author_link']) . ' · ' . sprintf($txt['qa_n_score'], $s['score']) . '</span>
			</div>
			<div class="qa_solution_text">' . $s['text'] . '</div>
			<a href="' . $s['url'] . '" class="qa_solution_link">' . $txt['qa_go_to_answer'] . '</a>
		</div>';
}

/* ----------------------------------------------------------------------
 * Topic layer
 * -------------------------------------------------------------------- */

function template_qa_topic_above()
{
	global $txt;

	// Display() has finished: show the page in score order if needed.
	QA_Display::hookMessageOrder();

	$b = QA_Display::topicBar();

	if (!$b['is_question'])
	{
		if ($b['can_convert'])
			echo '
	<div class="qa_bar qa_bar_plain">
		<span>', $txt['qa_convert_desc'], '</span>
		<a href="', $b['convert_url'], '" class="button">', $txt['qa_convert'], '</a>
	</div>';
		return;
	}

	echo '
	<div class="qa_bar">
		<span class="qa_badge ', $b['solved'] ? 'qa_badge_solved' : 'qa_badge_open', '">', $b['solved'] ? $txt['qa_solved'] : $txt['qa_unsolved'], '</span>
		<span class="qa_bar_count">', sprintf($b['answers'] === 1 ? $txt['qa_one_answer'] : $txt['qa_n_answers'], $b['answers']), '</span>
		<span class="qa_sort">', $txt['qa_sort_by'], '
			<a href="', $b['sort_url'], 'votes"', $b['sort'] === 'votes' ? ' class="active" aria-current="true"' : '', '>', $txt['qa_sort_votes'], '</a>
			<a href="', $b['sort_url'], 'date"', $b['sort'] === 'date' ? ' class="active" aria-current="true"' : '', '>', $txt['qa_sort_date'], '</a>
		</span>';

	if ($b['can_manage'])
	{
		echo '
		<span class="qa_bar_actions">';
		if (!$b['solved'])
			echo '
			<a href="', $b['solve_url'], '" class="button" title="', $txt['qa_mark_solved_desc'], '">', $txt['qa_mark_solved'], '</a>';
		else
			echo '
			<a href="', $b['unsolve_url'], '" class="button" data-qa-confirm="', $txt['qa_mark_unsolved_confirm'], '">', $txt['qa_mark_unsolved'], '</a>';
		if ($b['can_convert'])
			echo '
			<a href="', $b['unconvert_url'], '" class="button" data-qa-confirm="', $txt['qa_unconvert_confirm'], '">', $txt['qa_unconvert'], '</a>';
		echo '
		</span>';
	}

	echo '
	</div>';

	if ($b['can_manage'] && !$b['solved'])
		echo '
	<p class="qa_hint smalltext">', $txt['qa_accept_hint'], '</p>';
}

function template_qa_topic_below()
{
}

/* ----------------------------------------------------------------------
 * Post page layer
 * -------------------------------------------------------------------- */

function template_qa_post_above()
{
	global $context, $txt;

	if (!empty($context['qa_post_notice']))
	{
		echo '
	<div class="noticebox qa_post_notice">', $txt['qa_post_question_only'], '</div>';
		return;
	}

	// If the theme doesn't draw the option from posting_fields, add it here.
	echo '
	<script>
		document.addEventListener("DOMContentLoaded", function () {
			if (document.getElementById("qa_question"))
				return;
			var header = document.getElementById("post_header"), form = document.forms.postmodify;
			if (!header && !form)
				return;
			var wrap = document.createElement("div");
			wrap.className = "qa_post_option";
			wrap.innerHTML = ', JavaScriptEscape('<label><input type="checkbox" name="qa_question" id="qa_question" value="1"' . (!empty($context['qa_post_checked']) ? ' checked' : '') . '> <strong>' . $txt['qa_post_label'] . '</strong> <span class="smalltext">' . $txt['qa_post_desc'] . '</span></label>'), ';
			if (header)
				header.parentNode.insertBefore(wrap, header.nextSibling);
			else
				form.insertBefore(wrap, form.firstChild);
		});
	</script>';
}

function template_qa_post_below()
{
}
