<?php
/**
 * BoredSkull Custom User Status 1.1.1 - templates. Styling: css/bscus.css.
 *
 * @license ISC
 */
if (!defined('SMF')) die('No direct access...');

function bscus_e($s) {
	return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function bscus_session() {
	global $context;
	echo '<input type="hidden" name="', bscus_e($context['session_var']), '" value="', bscus_e($context['session_id']), '">';
}

function template_bscus_editor() {
	global $context, $txt, $scripturl, $modSettings;
	$d = $context['bscus_data'];
	$away_help = $txt['bscus_away_help'] . (!empty($context['bscus_mention_warning']) ? ' ' . $txt['bscus_mention_warning_help'] : '');
	$date = $d['expires_date'] ?? (!empty($d['expires_at']) ? (new DateTimeImmutable('@' . (int) $d['expires_at']))->setTimezone(new DateTimeZone($context['bscus_tz_name']))->format('Y-m-d') : '');
	$current = (int) ($context['bscus_current_expiry'] ?? 0);
	$clear = $d['clear_after'] ?? ($current ? 'keep' : (!empty($d['expires_at']) ? 'date' : 'never'));
	$max = BSCUS_max_chars();
	$action = $scripturl . '?action=profile;u=' . (int) $context['bscus_member'] . ';area=bscus';
	echo '<div class="cat_bar"><h3 class="catbg">', bscus_e($txt['bscus_title']), '</h3></div><div class="roundframe bscus-editor">';
	if (!empty($context['bscus_error']))
		echo '<div class="errorbox">', bscus_e($context['bscus_error']), '</div>';
	// What other members see right now (rendered by the same code as posts); the script turns it into a live preview.
	echo '<div class="bscus-preview-wrap"><span class="bscus-presets-label">', bscus_e($txt['bscus_preview']), '</span><div id="bscus_preview" class="bscus-preview" aria-live="polite">',
		$context['bscus_preview'] !== '' ? $context['bscus_preview'] : '<em>' . bscus_e($txt['bscus_preview_empty']) . '</em>', '</div></div>';
	if (!empty($context['bscus_presets'])) {
		echo '<form method="post" action="', bscus_e($action), '" class="bscus-presets"><span class="bscus-presets-label">', bscus_e($txt['bscus_quick']), '</span>';
		bscus_session();
		foreach ($context['bscus_presets'] as $i => $p)
			echo '<button type="submit" class="button" name="preset" value="', (int) $i, '" title="', bscus_e($txt['bscus_dur_' . $p['duration']]), '">', bscus_e(trim($p['emoji'] . ' ' . $p['text'])), '</button>';
		echo '</form>';
	}
	echo '<form method="post" action="', bscus_e($action), '" id="bscus_form"><dl class="settings">',
		'<dt><label for="bscus_emoji">', bscus_e($txt['bscus_emoji']), '</label></dt><dd><input id="bscus_emoji" name="emoji" type="text" maxlength="40" size="6" list="bscus_emoji_list" value="', bscus_e($d['emoji']), '"><datalist id="bscus_emoji_list">';
	foreach (explode(' ', $txt['bscus_emoji_suggestions']) as $e)
		echo '<option value="', bscus_e($e), '">';
	echo '</datalist></dd>',
		'<dt><label for="bscus_text">', bscus_e($txt['bscus_message']), '</label></dt><dd><input id="bscus_text" name="status_text" type="text" size="40" maxlength="', 2 * $max, '" value="', bscus_e($d['status_text']), '"> <small id="bscus_count" class="bscus-count">', bscus_e(sprintf($txt['bscus_max_help'], $max)), '</small></dd>',
		'<dt><label for="bscus_clear_after">', bscus_e($txt['bscus_clear_after']), '</label></dt><dd><select id="bscus_clear_after" name="clear_after">';
	if ($current)
		echo '<option value="keep"', $clear === 'keep' ? ' selected' : '', '>', bscus_e(sprintf($txt['bscus_dur_keep'], timeformat($current))), '</option>';
	foreach (BSCUS_durations() as $dur)
		echo '<option value="', $dur, '"', $clear === $dur ? ' selected' : '', '>', bscus_e($txt['bscus_dur_' . $dur]), '</option>';
	echo '</select> <input id="bscus_date" name="expires_date" type="date" min="', bscus_e($context['bscus_min_date']), '" max="', bscus_e($context['bscus_max_date']), '" value="', bscus_e($date), '" aria-label="', bscus_e($txt['bscus_expires']), '">',
		' <small>', bscus_e(sprintf($txt['bscus_tz_help'], $context['bscus_tz_name'])), '</small></dd>';
	if (!empty($modSettings['bscus_allow_away']))
		echo '<dt><label for="bscus_away">', bscus_e($txt['bscus_away']), '</label></dt><dd><input type="checkbox" id="bscus_away" name="is_away" value="1"', !empty($d['is_away']) ? ' checked' : '', '> <small>', bscus_e($away_help), '</small></dd>';
	echo '</dl>';
	bscus_session();
	echo '<button type="submit" class="button active" name="bscus_save" value="1">', bscus_e($txt['bscus_save']), '</button> <button type="submit" class="button" name="bscus_clear" value="1" formnovalidate>', bscus_e($txt['bscus_clear']), '</button></form>',
		'<p><small>', bscus_e($txt['bscus_clear_help']), '</small></p></div>';
}

/** Staff view of another member's status: see it, remove it with a reason. */
function template_bscus_moderate_one() {
	global $context, $txt, $scripturl;
	echo '<div class="cat_bar"><h3 class="catbg">', bscus_e($txt['bscus_title']), '</h3></div><div class="roundframe">';
	if (empty($context['bscus_data'])) {
		echo '<p>', bscus_e($txt['bscus_none']), '</p></div>';
		return;
	}
	echo $context['bscus_html'], '<form method="post" action="', bscus_e($scripturl . '?action=profile;u=' . (int) $context['bscus_member'] . ';area=bscus'), '" class="bscus-remove">',
		'<label>', bscus_e($txt['bscus_remove_reason']), ' <input name="reason" maxlength="200" size="40"></label> ';
	bscus_session();
	echo '<button type="submit" class="button" name="bscus_remove" value="1">', bscus_e($txt['bscus_remove']), '</button></form><p><small>', bscus_e($txt['bscus_remove_help']), '</small></p></div>';
}

/** Moderation Center list. */
function template_bscus_mod_list() {
	global $context, $txt, $scripturl;
	echo '<div class="cat_bar"><h3 class="catbg">', bscus_e($txt['bscus_title']), '</h3></div>';
	if (!empty($context['bscus_removed']))
		echo '<div class="infobox">', bscus_e($txt['bscus_removed_done']), '</div>';
	echo '<form method="get" action="', bscus_e($scripturl), '" class="bscus-find windowbg"><input type="hidden" name="action" value="moderate"><input type="hidden" name="area" value="bscus">
		<label>', bscus_e($txt['bscus_find']), ' <input type="search" name="find" value="', bscus_e($context['bscus_find']), '"></label>
		<label><input type="checkbox" name="away" value="1"', !empty($context['bscus_away_only']) ? ' checked' : '', '> ', bscus_e($txt['bscus_away_only']), '</label>
		<button class="button" type="submit">', bscus_e($txt['bscus_search']), '</button>
		<span class="bscus-total">', bscus_e(sprintf($txt['bscus_total'], (int) $context['bscus_total'])), '</span></form>';
	if ($context['bscus_rows'])
		echo '<div class="pagesection"><div class="pagelinks">', $context['bscus_page_index'], '</div></div>';
	if (!$context['bscus_rows'])
		echo '<p class="windowbg">', bscus_e($txt['bscus_none_found']), '</p>';
	else {
		echo '<table class="table_grid bscus-table"><thead><tr class="title_bar"><th>', bscus_e($txt['bscus_member']), '</th><th>', bscus_e($txt['bscus_message']), '</th><th>', bscus_e($txt['bscus_updated']), '</th><th></th></tr></thead><tbody>';
		foreach ($context['bscus_rows'] as $r) {
			$text = $r['status_text'];
			censorText($text);
			echo '<tr class="windowbg"><td><a href="', bscus_e($scripturl . '?action=profile;u=' . (int) $r['id_member']), '">', bscus_e($r['real_name'] ?? '#' . (int) $r['id_member']), '</a></td>',
				'<td>', bscus_e(trim($r['emoji'] . ' ' . $text)), !empty($r['is_away']) ? ' <span class="bscus-away">' . bscus_e($txt['bscus_away']) . '</span>' : '',
				(int) $r['expires_at'] ? '<br><small>' . bscus_e(sprintf($txt['bscus_until'], timeformat((int) $r['expires_at']))) . '</small>' : '', '</td>',
				'<td>', timeformat((int) $r['updated_at']), '</td><td><form method="post" action="', bscus_e($scripturl . '?action=moderate;area=bscus'), '" class="bscus-remove">',
				'<input type="hidden" name="member" value="', (int) $r['id_member'], '"><input name="reason" maxlength="200" placeholder="', bscus_e($txt['bscus_remove_reason']), '"> ';
			bscus_session();
			echo '<button class="button" type="submit">', bscus_e($txt['bscus_remove']), '</button></form></td></tr>';
		}
		echo '</tbody></table>';
	}
	if ($context['bscus_rows'])
		echo '<div class="pagesection"><div class="pagelinks">', $context['bscus_page_index'], '</div></div>';
}
