<?php

/**
 * Topic Peek for SMF 2.1 - the peek sheet.
 *
 * A theme can copy this file into its own folder to change the markup.
 * topicpeek.js fills it in; every word it shows comes from here, so the
 * script holds no text.
 *
 * @package TopicPeek
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

/**
 * Nothing above the main content.
 */
function template_topicpeek_above()
{
}

/**
 * The sheet, output once after the topic list.
 */
function template_topicpeek_below()
{
	global $context, $txt, $smcFunc;

	if (empty($context['topicpeek']))
		return;
	$peek = $context['topicpeek'];
	$allowed = array();
	if (!empty($context['topics']))
		foreach ($context['topics'] as $item)
			if (!empty($item['first_post']['id']) && (empty($peek['unread']) || (!empty($item['board']['id']) && !in_array((int) $item['board']['id'], $peek['excluded']))))
				$allowed[] = (int) $item['first_post']['id'];
	$attr = function ($value) use ($smcFunc) { return $smcFunc['htmlspecialchars']($value, ENT_QUOTES); };

	echo '
	<dialog id="topicpeek" class="topicpeek windowbg topicpeek_side_', $peek['side'], '" aria-labelledby="topicpeek_subject"',
		' data-button="', $peek['button'], '"',
		' data-label="', $attr(topicpeek_plain($txt['topicpeek_btn'])), '"',
		' data-title="', $attr(topicpeek_plain($txt['topicpeek_btn_title'])), '"',
		' data-allowed="', implode(',', $allowed), '"',
		' data-start="', $peek['start'], '">
		<div class="cat_bar topicpeek_titlebar">
			<h3 id="topicpeek_subject" class="catbg topicpeek_subject">', $txt['topicpeek_title'], '</h3>
		</div>
		<div class="topicpeek_head">
			<div class="topicpeek_titles">
				<p class="topicpeek_board"></p>
				<p class="topicpeek_stats smalltext"></p>
			</div>
			<div class="topicpeek_nav">
				<button type="button" class="button topicpeek_prev" title="', $attr(topicpeek_plain($txt['topicpeek_prev'])), '" aria-label="', $attr(topicpeek_plain($txt['topicpeek_prev'])), '"><span aria-hidden="true">&lsaquo;</span></button>
				<button type="button" class="button topicpeek_next" title="', $attr(topicpeek_plain($txt['topicpeek_next'])), '" aria-label="', $attr(topicpeek_plain($txt['topicpeek_next'])), '"><span aria-hidden="true">&rsaquo;</span></button>
				<button type="button" class="button topicpeek_close" title="', $attr(topicpeek_plain($txt['topicpeek_close'])), '" aria-label="', $attr(topicpeek_plain($txt['topicpeek_close'])), '"><span aria-hidden="true">&times;</span></button>
			</div>
		</div>';

	echo '
		<div class="topicpeek_tabs" role="group" hidden>
			<button type="button" class="button active topicpeek_tab" data-which="first" aria-pressed="true">', $txt['topicpeek_tab_first'], '</button>
			<button type="button" class="button topicpeek_tab" data-which="unread" aria-pressed="false" hidden>', $txt['topicpeek_tab_unread'], '</button>
			<button type="button" class="button topicpeek_tab" data-which="last" aria-pressed="false" hidden>', $txt['topicpeek_tab_last'], '</button>
		</div>
		<div class="topicpeek_scroll">
			<div class="topicpeek_author" hidden>
				<img class="topicpeek_avatar avatar" src="data:," alt="" hidden>
				<div>
					<p class="topicpeek_name"></p>
					<p class="topicpeek_meta"><span class="topicpeek_group"></span> <span class="topicpeek_time"></span></p>
				</div>
			</div>
			<p class="approvebg topicpeek_flag topicpeek_flag_unapproved" hidden>', $txt['topicpeek_unapproved'], '</p>
			<p class="information topicpeek_flag topicpeek_flag_locked" hidden>', $txt['topicpeek_locked'], '</p>
			<p class="information topicpeek_flag topicpeek_flag_poll" hidden>', $txt['topicpeek_poll'], '</p>
			<p class="topicpeek_loading" role="status">', $txt['topicpeek_loading'], '</p>
			<p class="errorbox topicpeek_error" role="alert" hidden>', $txt['topicpeek_error'], '</p>
			<p class="errorbox topicpeek_flag topicpeek_error_read" role="alert" hidden>', $txt['topicpeek_read_error'], '</p>
			<div class="roundframe topicpeek_ignored" hidden>
				<p>', $txt['topicpeek_ignored'], '</p>
				<button type="button" class="button topicpeek_reveal">', $txt['topicpeek_reveal'], '</button>
			</div>
			<div class="post topicpeek_post" hidden>
				<div class="inner topicpeek_body"></div>
			</div>
			<p class="topicpeek_modified smalltext" hidden></p>
			<p class="topicpeek_likes smalltext" hidden></p>
			<div class="topicpeek_attachments" hidden>
				<p class="topicpeek_attachments_title">', $txt['topicpeek_attachments'], '</p>
				<ul></ul>
			</div>
		</div>
		<div class="roundframe topicpeek_foot">
			<a class="button topicpeek_open" href="#">', $txt['topicpeek_open'], '</a>
			<a class="button topicpeek_unread" href="#" hidden>', $txt['topicpeek_first_unread'], '</a>
			<a class="button topicpeek_latest" href="#" hidden>', $txt['topicpeek_latest'], '</a>
			<a class="button topicpeek_reply" href="#" hidden>', $txt['topicpeek_reply'], '</a>
			<button type="button" class="button topicpeek_read" hidden>', $txt['topicpeek_read'], '</button>
		</div>
	</dialog>';
}
