<?php
/**
 * BoredSkull Custom User Status 1.2.1 - templates. Styling: css/bscus.css.
 *
 * @license ISC
 */
if (!defined('SMF')) die('No direct access...');

function bscus_session() {
	global $context;
	echo '<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">';
}
function bscus_t($key) {
	global $txt;
	return BSCUS_e($txt['bscus_' . $key]);
}

/* ----- setting your status ----- */

function template_bscus_editor() {
	global $context, $txt, $scripturl, $modSettings;
	$d = $context['bscus_data'];
	$date = $d['expires_date'] ?? (!empty($d['expires_at']) ? (new DateTimeImmutable('@' . (int) $d['expires_at']))->setTimezone(new DateTimeZone($context['bscus_tz_name']))->format('Y-m-d') : '');
	$current = (int) ($context['bscus_current_expiry'] ?? 0);
	$clear = $d['clear_after'] ?? ($current ? 'keep' : (!empty($d['expires_at']) ? 'date' : 'never'));
	$max = BSCUS_max_chars();
	$action = BSCUS_e($scripturl . '?action=profile;u=' . (int) $context['bscus_member'] . ';area=bscus');
	echo '<div class="cat_bar"><h3 class="catbg">', bscus_t('title'), '</h3></div><div class="roundframe bscus-editor">';
	if (!empty($context['bscus_error']))
		echo '<div class="errorbox" role="alert">', BSCUS_e($context['bscus_error']), '</div>';
	elseif (!empty($context['bscus_saved']))
		echo '<div class="infobox">', bscus_t('saved'), '</div>';
	// What other members see right now (rendered by the same code as posts); the script turns it into a live preview.
	echo '<div class="bscus-preview-wrap"><strong>', bscus_t('preview'), '</strong><div id="bscus_preview" class="bscus-preview" aria-live="polite">',
		$context['bscus_preview'] !== '' ? $context['bscus_preview'] : '<em>' . bscus_t('preview_empty') . '</em>', '</div></div>';
	if (!empty($context['bscus_presets'])) {
		echo '<form method="post" action="', $action, '" class="bscus-presets"><strong>', bscus_t('quick'), '</strong>';
		bscus_session();
		foreach ($context['bscus_presets'] as $i => $p)
			echo '<button type="submit" class="button" name="preset" value="', (int) $i, '" title="', bscus_t('dur_' . $p['duration']), '">', BSCUS_e(trim($p['emoji'] . ' ' . $p['text'])), '</button>';
		echo '</form>';
	}
	echo '<form method="post" action="', $action, '" id="bscus_form">';
	if ($context['bscus_moods']) {
		echo '<fieldset class="bscus-moods"><legend>', bscus_t('mood'), '</legend>
			<label class="bscus-pick"><input type="radio" name="mood" value="0"', empty($d['mood']) ? ' checked' : '', '><span class="bscus-pick-face">&ndash;</span><span class="bscus-pick-name">', bscus_t('no_mood'), '</span></label>';
		foreach ($context['bscus_moods'] as $id => $m)
			echo '<label class="bscus-pick"', $m['about'] !== '' ? ' title="' . BSCUS_e($m['about']) . '"' : '', '><input type="radio" name="mood" value="', $id, '"', (int) $d['mood'] === $id ? ' checked' : '', ' data-label="', BSCUS_e(trim($m['emoji'] . ' ' . $m['name'])), '" data-color="', BSCUS_e($m['color']), '"><span class="bscus-pick-face">', $m['emoji'] !== '' ? BSCUS_e($m['emoji']) : '&bull;', '</span><span class="bscus-pick-name">', BSCUS_e($m['name']), '</span></label>';
		echo '</fieldset>';
		if (!empty($modSettings['bscus_colors'])) {
			$palette = BSCUS_palette();
			$own = $d['color'] !== '' && !in_array($d['color'], $palette, true);
			echo '<fieldset class="bscus-colors"><legend>', bscus_t('color'), '</legend>
			<label class="bscus-swatch-text"><input type="radio" name="color" value=""', $d['color'] === '' ? ' checked' : '', '> ', bscus_t('color_mood'), '</label>';
			foreach ($palette as $i => $c)
				echo '<label class="bscus-swatch" style="background:', $c, '" title="', BSCUS_e($txt['bscus_color_names'][$i]), '"><input type="radio" name="color" value="', $c, '"', $d['color'] === $c ? ' checked' : '', ' aria-label="', BSCUS_e($txt['bscus_color_names'][$i]), '"></label>';
			echo '<label class="bscus-swatch-text"><input type="radio" name="color" value="own"', $own ? ' checked' : '', '> ', bscus_t('color_own'), '</label> <input type="color" name="own_color" value="', BSCUS_e($own ? $d['color'] : '#2f7fb8'), '" aria-label="', bscus_t('color_own'), '">
			</fieldset>';
		}
	}
	echo '<dl class="settings">
		<dt><label for="bscus_text">', bscus_t('message'), '</label></dt>
		<dd class="bscus-line"><input id="bscus_emoji" name="emoji" type="text" maxlength="40" size="4" value="', BSCUS_e($d['emoji']), '" aria-label="', bscus_t('emoji'), '" data-bscus-emoji>
			<input id="bscus_text" name="status_text" type="text" size="40" maxlength="', 2 * $max, '" value="', BSCUS_e($d['status_text']), '"> <small id="bscus_count" class="bscus-count">', BSCUS_e(sprintf($txt['bscus_max_help'], $max)), '</small></dd>
		<dt><label for="bscus_clear_after">', bscus_t('clear_after'), '</label></dt><dd><select id="bscus_clear_after" name="clear_after">';
	if ($current)
		echo '<option value="keep"', $clear === 'keep' ? ' selected' : '', '>', BSCUS_e(sprintf($txt['bscus_dur_keep'], BSCUS_when($current))), '</option>';
	foreach (BSCUS_durations() as $dur)
		echo '<option value="', $dur, '"', $clear === $dur ? ' selected' : '', '>', bscus_t('dur_' . $dur), '</option>';
	echo '</select> <input id="bscus_date" name="expires_date" type="date" min="', $context['bscus_min_date'], '" max="', $context['bscus_max_date'], '" value="', BSCUS_e($date), '" aria-label="', bscus_t('expires'), '">
		<small>', BSCUS_e(sprintf($txt['bscus_tz_help'], $context['bscus_tz_name'])), '</small></dd>';
	if (!empty($modSettings['bscus_allow_away']))
		echo '<dt><label for="bscus_away">', bscus_t('away'), '</label></dt><dd><input type="checkbox" id="bscus_away" name="is_away" value="1"', !empty($d['is_away']) ? ' checked' : '', '> <small>', bscus_t('away_help'), !empty($context['bscus_mention_warning']) ? ' ' . bscus_t('mention_warning_help') : '', '</small></dd>';
	echo '</dl>';
	bscus_session();
	echo '<button type="submit" class="button active" name="bscus_save" value="1">', bscus_t('save'), '</button> <button type="submit" class="button" name="bscus_clear" value="1" formnovalidate>', bscus_t('clear'), '</button></form>
		<p><small>', bscus_t('clear_help'), '</small></p></div>';
}

/* ----- everybody's statuses ----- */

/** The moods in use, each with a count. $link is where they lead. */
function bscus_mood_counts($limit = 0) {
	global $context, $scripturl, $txt, $modSettings;
	$c = $context['bscus_counts'];
	$now = $context['bscus_mood'] ?? 0;
	foreach ($limit ? array_slice($c['moods'], 0, $limit, true) : $c['moods'] as $id => $n)
		echo '<a class="bscus-count-link', $now === $id ? ' bscus-now' : '', '" href="', $scripturl, '?action=statuses;mood=', $id, '">', BSCUS_mood_html($id), ' <span>', comma_format($n), '</span></a> ';
	if ($c['away'] && !empty($modSettings['bscus_allow_away']))
		echo '<a class="bscus-count-link', !empty($context['bscus_away_only']) ? ' bscus-now' : '', '" href="', $scripturl, '?action=statuses;away=1"><span class="bscus-away">', bscus_t('away'), '</span> <span>', comma_format($c['away']), '</span></a> ';
}

function template_bscus_list() {
	global $context, $scripturl;
	echo '<div class="cat_bar"><h3 class="catbg">', bscus_t('list'), '</h3></div><div class="roundframe bscus-counts">
		<a class="bscus-count-link', !$context['bscus_mood'] && !$context['bscus_away_only'] ? ' bscus-now' : '', '" href="', $scripturl, '?action=statuses">', bscus_t('everybody'), ' <span>', comma_format($context['bscus_counts']['all']), '</span></a> ';
	bscus_mood_counts();
	if (allowedTo('bscus_set'))
		echo '<a class="button bscus-mine" href="', $scripturl, '?action=profile;area=bscus">', bscus_t('popup'), '</a>';
	echo '</div>';
	if (!$context['bscus_rows']) {
		echo '<p class="windowbg">', bscus_t('none_found'), '</p>';
		return;
	}
	echo '<div class="bscus-grid">';
	foreach ($context['bscus_rows'] as $r)
		echo '<div class="windowbg"><a href="', $scripturl, '?action=profile;u=', (int) $r['id_member'], '"><strong>', $r['real_name'], '</strong></a> <small>', timeformat((int) $r['updated_at']), '</small>', $r['html'], '</div>';
	echo '</div><div class="pagesection"><div class="pagelinks">', $context['bscus_page_index'], '</div></div>';
}

/** In the board index's info centre. */
function template_ic_block_bscus() {
	global $scripturl;
	echo '
			<div class="sub_bar"><h4 class="subbg"><a href="', $scripturl, '?action=statuses">', bscus_t('board_title'), '</a></h4></div>
			<div class="bscus-counts bscus-ic">';
	bscus_mood_counts(12);
	echo '</div>';
}

/** Above the message form, when somebody it's going to is away. */
function template_bscus_pm_above() {
	global $context, $txt;
	echo '<div class="noticebox bscus-pm">';
	foreach ($context['bscus_pm_away'] as $p)
		echo '<div><strong>', BSCUS_e(sprintf($txt['bscus_pm_away'], un_htmlspecialchars($p['name']))), '</strong>', $p['html'], '</div>';
	echo '</div>';
}
function template_bscus_pm_below() {
}

/* ----- staff ----- */

/** Another member's status: see it, remove it with a reason. */
function template_bscus_moderate_one() {
	global $context, $scripturl;
	echo '<div class="cat_bar"><h3 class="catbg">', bscus_t('title'), '</h3></div><div class="roundframe">';
	if (empty($context['bscus_data'])) {
		echo '<p>', bscus_t('none'), '</p></div>';
		return;
	}
	echo $context['bscus_html'], '<form method="post" action="', $scripturl, '?action=profile;u=', (int) $context['bscus_member'], ';area=bscus" class="bscus-remove">
		<label>', bscus_t('remove_reason'), ' <input name="reason" maxlength="200" size="40"></label> ';
	bscus_session();
	echo '<button type="submit" class="button" name="bscus_remove" value="1">', bscus_t('remove'), '</button></form><p><small>', bscus_t('remove_help'), '</small></p></div>';
}

/** Moderation Center list. */
function template_bscus_mod_list() {
	global $context, $txt, $scripturl;
	echo '<div class="cat_bar"><h3 class="catbg">', bscus_t('title'), '</h3></div>';
	if (!empty($context['bscus_removed']))
		echo '<div class="infobox">', bscus_t('removed_done'), '</div>';
	echo '<form method="get" action="', $scripturl, '" class="bscus-find windowbg"><input type="hidden" name="action" value="moderate"><input type="hidden" name="area" value="bscus">
		<label>', bscus_t('find'), ' <input type="search" name="find" value="', BSCUS_e($context['bscus_find']), '"></label>
		<label><input type="checkbox" name="away" value="1"', !empty($context['bscus_away_only']) ? ' checked' : '', '> ', bscus_t('away_only'), '</label>
		<button class="button" type="submit">', bscus_t('search'), '</button>
		<span class="bscus-total">', BSCUS_e(sprintf($txt['bscus_total'], (int) $context['bscus_total'])), '</span></form>';
	if (!$context['bscus_rows']) {
		echo '<p class="windowbg">', bscus_t('none_found'), '</p>';
		return;
	}
	$pages = '<div class="pagesection"><div class="pagelinks">' . $context['bscus_page_index'] . '</div></div>';
	echo $pages, '<table class="table_grid bscus-table"><thead><tr class="title_bar"><th>', bscus_t('member'), '</th><th>', bscus_t('message'), '</th><th>', bscus_t('updated'), '</th><th></th></tr></thead><tbody>';
	foreach ($context['bscus_rows'] as $r) {
		echo '<tr class="windowbg"><td><a href="', $scripturl, '?action=profile;u=', (int) $r['id_member'], '">', $r['real_name'] ?? '#' . (int) $r['id_member'], '</a></td>
			<td>', BSCUS_row_html($r, false), (int) $r['expires_at'] && empty($r['is_away']) ? '<small>' . BSCUS_e(sprintf($txt['bscus_until'], BSCUS_when($r['expires_at']))) . '</small>' : '', '</td>
			<td>', timeformat((int) $r['updated_at']), '</td><td><form method="post" action="', $scripturl, '?action=moderate;area=bscus" class="bscus-remove">
			<input type="hidden" name="member" value="', (int) $r['id_member'], '"><input name="reason" maxlength="200" placeholder="', bscus_t('remove_reason'), '" aria-label="', bscus_t('remove_reason'), '"> ';
		bscus_session();
		echo '<button class="button" type="submit">', bscus_t('remove'), '</button></form></td></tr>';
	}
	echo '</tbody></table>', $pages;
}

/* ----- settings ----- */

/** $rows are the lines to show; $line prints the cells of one. Three empty lines are added for new ones. */
function bscus_admin_rows($title, $help, $heads, $rows, $line) {
	global $context, $txt;
	echo BSCUS_admin_tabs(), !empty($context['bscus_done']) ? '<div class="infobox">' . $txt['settings_saved'] . '</div>' : '', '
	<div class="cat_bar"><h3 class="catbg">', $title, '</h3></div><p class="information">', $help, '</p>
	<form method="post" action="', $context['bscus_url'], '" class="bscus-rows"><table class="table_grid bscus-table"><thead><tr class="title_bar">';
	foreach ($heads as $h)
		echo '<th>', $h, '</th>';
	echo '</tr></thead><tbody>';
	$n = 0;
	foreach ($rows as $key => $row) {
		echo '<tr class="windowbg"><td><input type="number" name="row[', $key, '][order]" value="', ++$n, '" class="bscus-small" aria-label="', bscus_t('order'), '"></td>
			<td><input type="text" name="row[', $key, '][emoji]" value="', BSCUS_e($row['emoji']), '" size="4" maxlength="40" aria-label="', bscus_t('emoji'), '" data-bscus-emoji></td>';
		$line($key, $row);
		echo '<td>', isset($row['new']) ? '' : '<input type="checkbox" name="row[' . $key . '][delete]" value="1" aria-label="' . bscus_t('delete') . '">', '</td></tr>';
	}
	echo '</tbody></table>';
	bscus_session();
	echo '<div class="bscus-actions"><button type="submit" class="button active">', $txt['save'], '</button></div></form>';
}

function template_bscus_admin_moods() {
	global $context;
	$rows = $context['bscus_moods'];
	for ($i = 1; $i <= 3; $i++)
		$rows['new' . $i] = array('emoji' => '', 'name' => '', 'about' => '', 'color' => '', 'active' => 1, 'new' => 1);
	bscus_admin_rows(bscus_t('tab_moods'), bscus_t('moods_help'), array(bscus_t('order'), bscus_t('emoji_short'), bscus_t('mood_name'), bscus_t('mood_about'), bscus_t('mood_color'), bscus_t('mood_active'), bscus_t('mood_used'), bscus_t('delete')), $rows, function ($key, $m) use ($context) {
		$n = 'row[' . $key . ']';
		echo '<td><input type="text" name="', $n, '[name]" value="', BSCUS_e($m['name']), '" maxlength="40" size="14" aria-label="', bscus_t('mood_name'), '"></td>
			<td><input type="text" name="', $n, '[about]" value="', BSCUS_e($m['about']), '" maxlength="120" class="bscus-wide" aria-label="', bscus_t('mood_about'), '"></td>
			<td class="bscus-nowrap"><input type="checkbox" name="', $n, '[colored]" value="1"', $m['color'] !== '' ? ' checked' : '', ' aria-label="', bscus_t('mood_color'), '"> <input type="color" name="', $n, '[color]" value="', $m['color'] !== '' ? $m['color'] : '#2f7fb8', '" aria-label="', bscus_t('mood_color'), '"></td>
			<td><input type="checkbox" name="', $n, '[active]" value="1"', $m['active'] ? ' checked' : '', ' aria-label="', bscus_t('mood_active'), '"></td>
			<td>', isset($m['new']) ? '' : (int) ($context['bscus_counts']['moods'][$key] ?? 0), '</td>';
	});
}

function template_bscus_admin_quick() {
	global $context;
	$rows = $context['bscus_presets'];
	for ($i = 1; $i <= 3 && count($rows) < 12; $i++)
		$rows['new' . $i] = array('emoji' => '', 'text' => '', 'duration' => 'never', 'away' => false, 'new' => 1);
	bscus_admin_rows(bscus_t('tab_quick'), bscus_t('quick_help'), array(bscus_t('order'), bscus_t('emoji_short'), bscus_t('message'), bscus_t('clear_after'), bscus_t('away'), bscus_t('delete')), $rows, function ($key, $p) {
		$n = 'row[' . $key . ']';
		echo '<td><input type="text" name="', $n, '[text]" value="', BSCUS_e($p['text']), '" maxlength="280" class="bscus-wide" aria-label="', bscus_t('message'), '"></td><td><select name="', $n, '[duration]" aria-label="', bscus_t('clear_after'), '">';
		foreach (BSCUS_preset_durations() as $d)
			echo '<option value="', $d, '"', $p['duration'] === $d ? ' selected' : '', '>', bscus_t('dur_' . $d), '</option>';
		echo '</select></td><td><input type="checkbox" name="', $n, '[away]" value="1"', $p['away'] ? ' checked' : '', ' aria-label="', bscus_t('away'), '"></td>';
	});
}
