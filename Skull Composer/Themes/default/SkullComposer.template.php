<?php
/**
 * Skull Composer - templates
 *
 * @package SkullComposer
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.5
 */

/**
 * Edit history of one post, newest version first.
 */
function template_skc_history()
{
	global $context, $txt;

	$history = $context['skc_history'];

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['skc_history_title'], ': ', $history['subject'], '</h3>
	</div>';

	if ($history['restored'])
		echo '
	<div class="infobox">', $txt['skc_restored'], '</div>';

	echo '
	<div class="information">
		', sprintf($txt['skc_history_intro'], '<a href="' . $history['href'] . '">' . $history['subject'] . '</a>', $history['count']), '
	</div>';

	if ($history['count'] === 0)
		echo '
	<div class="windowbg">', $txt['skc_history_none'], '</div>';

	foreach ($history['versions'] as $version)
	{
		echo '
	<div class="windowbg skc-rev', $version['current'] ? ' skc-rev--current' : '', '" id="skc_rev', $version['n'], '">
		<div class="skc-rev-head">
			<strong>', $version['label'], '</strong>
			<span class="smalltext">', sprintf($txt['skc_by_on'], $version['by'], $version['time']), '</span>';

		if ($version['subject_diff'] !== '')
			echo '
			<span class="skc-tag">', $txt['skc_subject_changed'], '</span>';

		if ($version['restore_href'] !== '')
			echo '
			<span class="skc-rev-actions">
				<a class="button" href="', $version['restore_href'], '" onclick="return confirm(', JavaScriptEscape($txt['skc_restore_confirm']), ');">', $txt['skc_restore'], '</a>
			</span>';

		echo '
		</div>';

		if ($version['subject_diff'] !== '')
			echo '
		<div class="skc-diff skc-diff--subject">', $version['subject_diff'], '</div>';

		if ($version['diff'] !== null)
			echo '
		<details open>
			<summary>', $txt['skc_changes'], '</summary>
			<div class="skc-diff">', $version['diff'], '</div>
		</details>';
		else
			echo '
		<details open>
			<summary>', $txt['skc_text'], '</summary>
			<div class="skc-diff">', $version['text_html'], '</div>
		</details>';

		echo '
		<details>
			<summary>', $txt['skc_rendered'], '</summary>
			<div class="inner skc-rendered">', $version['rendered'], '</div>
		</details>
	</div>';
	}
}

/**
 * Admin: boards that keep the classic editor.
 */
function template_callback_skc_boards()
{
	global $context, $txt;

	echo '
		<dt>
			<strong>', $txt['skc_boards_off'], '</strong><br>
			<span class="smalltext">', $txt['skc_boards_off_sub'], '</span>
		</dt>
		<dd>
			<div class="skc-boardlist">';

	foreach ($context['skc_board_list'] as $category)
	{
		echo '
				<fieldset>
					<legend>', $category['name'], '</legend>';

		foreach ($category['boards'] as $board)
			echo '
					<label style="margin-', $context['right_to_left'] ? 'right' : 'left', ': ', ((int) $board['child_level'] * 1.5), 'em;">
						<input type="checkbox" name="skc_boards_off[]" value="', (int) $board['id'], '"', in_array((int) $board['id'], $context['skc_boards_off'], true) ? ' checked' : '', '>
						', $board['name'], '
					</label><br>';

		echo '
				</fieldset>';
	}

	echo '
			</div>
		</dd>';
}

/**
 * Admin: history storage and maintenance.
 */
function template_callback_skc_history_stats()
{
	global $context, $txt;

	$stats = $context['skc_stats'];

	echo '
		<dt>
			<strong>', $txt['skc_history_storage'], '</strong>';

	if ($stats['pruned'] !== null)
		echo '<br>
			<span class="smalltext">', sprintf($txt['skc_history_pruned'], $stats['pruned']), '</span>';

	echo '
		</dt>
		<dd>
			<div class="skc-stats">
				<span>', sprintf($txt['skc_history_stats'], $stats['revisions'], $stats['posts'], $stats['size']), '</span>
				<a class="button" href="', $stats['prune_href'], '">', $txt['skc_history_prune'], '</a>
				<a class="button" href="', $stats['clear_href'], '" onclick="return confirm(', JavaScriptEscape($txt['skc_history_clear_confirm']), ');">', $txt['skc_history_clear'], '</a>
			</div>
		</dd>';
}
