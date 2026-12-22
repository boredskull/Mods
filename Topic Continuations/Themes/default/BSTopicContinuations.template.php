<?php
/** Topic Continuations templates. ISC licence. */
if (!defined('SMF')) die('No direct access');

function bstc_e($v) { return preg_replace('~&amp;(#[0-9]{4,7};)~', '&$1', htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8')); }
function bstc_token() {
    global $context;
    echo '<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">';
}

/* -------------------------------------------------------------- On topics */

function bstc_nav_bar() {
    global $context, $txt;
    $nav = $context['bstc_nav'];
    $label = function ($p) use ($txt) { return sprintf($txt['bstc_part_label'], $p['part']); };
    $link = function ($p, $text, $extra = '') { return '<a href="' . bstc_e($p['url']) . '"' . $extra . '>' . $text . '</a>'; };
    echo '
	<nav class="bstc_nav" aria-label="', bstc_e($txt['bstc_parts']), '">
		<strong>', bstc_e(sprintf($txt['bstc_position'], $nav['here'], $nav['total'])), '</strong>
		<span class="bstc_steps">';
    if ($nav['first']) echo $link($nav['first'], '&laquo; ' . bstc_e($txt['bstc_first']));
    if ($nav['prev']) echo $link($nav['prev'], '&lsaquo; ' . bstc_e($txt['bstc_previous']), ' rel="prev"');
    echo '<span class="bstc_numbers">';
    foreach ($nav['parts'] as $p) echo $p['current'] ? '<span class="bstc_here" aria-current="page">' . $p['part'] . '</span>' : $link($p, $p['part'], ' title="' . bstc_e($label($p)) . '"');
    echo '</span>';
    if ($nav['next']) echo $link($nav['next'], bstc_e($txt['bstc_next']) . ' &rsaquo;', ' rel="next"');
    if ($nav['last']) echo $link($nav['last'], bstc_e($txt['bstc_latest']) . ' &raquo;');
    echo '</span>
		<a class="bstc_all" href="', bstc_e($nav['all']), '">', bstc_e($txt['bstc_all_parts']), '</a>
	</nav>';
}
function template_bstc_nav_above() {
    global $context, $txt;
    $nav = $context['bstc_nav'];
    if ($nav['continued']) echo '
	<div class="noticebox">', bstc_e($txt['bstc_continued_notice']), ' <a href="', bstc_e($nav['last']['url']), '"><strong>', bstc_e(sprintf($txt['bstc_continued_link'], sprintf($txt['bstc_part_label'], $nav['last']['part']))), '</strong></a></div>';
    bstc_nav_bar();
}
function template_bstc_nav_below() { bstc_nav_bar(); }

/** Every part of one discussion. */
function template_bstc_parts() {
    global $context, $txt;
    echo '
	<div class="cat_bar"><h3 class="catbg">', bstc_e($txt['bstc_all_parts']), '</h3></div>
	<div class="pagesection"><div class="pagelinks floatleft">', $context['page_index'], '</div><a class="button floatright" href="', bstc_e($context['bstc_latest_url']), '">', bstc_e($txt['bstc_go_latest']), '</a></div>
	<table class="table_grid bstc_table"><thead><tr class="title_bar"><th>', bstc_e($txt['bstc_part']), '</th><th>', bstc_e($txt['bstc_topic']), '</th><th>', bstc_e($txt['bstc_posts']), '</th><th>', bstc_e($txt['bstc_started']), '</th><th>', bstc_e($txt['bstc_last_post']), '</th></tr></thead><tbody>';
    foreach ($context['bstc_list'] as $p) echo '
		<tr class="windowbg"><td class="bstc_num">', $p['part'], '</td><td class="bstc_main"><a href="', bstc_e($p['url']), '">', $p['subject'], '</a>', $p['open'] ? ' <span class="bstc_badge bstc_on">' . bstc_e($txt['bstc_open_now']) . '</span>' : '', '</td><td data-label="', bstc_e($txt['bstc_posts']), '">', $p['posts'], '</td><td data-label="', bstc_e($txt['bstc_started']), '">', $p['started'], '</td><td data-label="', bstc_e($txt['bstc_last_post']), '">', $p['last'], '</td></tr>';
    echo '
	</tbody></table>
	<div class="pagesection"><div class="pagelinks floatleft">', $context['page_index'], '</div></div>';
}

/* ----------------------------------------------------------------- Admin */

/** The fields that new and existing rules share. */
function bstc_rule_fields($p, $r) {
    global $txt;
    echo '
			<dt><label for="', $p, '_mode">', bstc_e($txt['bstc_mode']), '</label></dt>
			<dd><select id="', $p, '_mode" name="bstc_mode" data-bstc="', $p, '">';
    foreach (BSTC_MODES as $m) echo '<option value="', $m, '"', $m === $r['mode'] ? ' selected' : '', '>', bstc_e($txt['bstc_mode_' . $m]), '</option>';
    echo '</select></dd>
			<dt><label for="', $p, '_limit">', bstc_e($txt['bstc_limit']), '</label><br><span class="smalltext" id="', $p, '_limit_help">', bstc_e($txt['bstc_limit_help']), '</span></dt>
			<dd><input id="', $p, '_limit" type="number" name="bstc_limit" min="0" max="100000" value="', (int) $r['max_posts'] ?: '', '"></dd>
			<dt><label for="', $p, '_pattern">', bstc_e($txt['bstc_pattern']), '</label><br><span class="smalltext">', bstc_e($txt['bstc_tokens']), '</span></dt>
			<dd><input id="', $p, '_pattern" type="text" name="bstc_pattern" maxlength="150" value="', bstc_e($r['title_pattern']), '" class="bstc_full" required></dd>
			<dt><label for="', $p, '_opening">', bstc_e($txt['bstc_opening_label']), '</label><br><span class="smalltext">', bstc_e($txt['bstc_opening_help']), '</span></dt>
			<dd><textarea id="', $p, '_opening" name="bstc_opening" rows="4" maxlength="5000" class="bstc_full">', bstc_e($r['opening']), '</textarea></dd>';
}
function bstc_form($do, $id = 0) {
    global $scripturl;
    echo '
		<form method="post" action="', $scripturl, '?action=admin;area=bstc"><input type="hidden" name="bstc_do" value="', $do, '">', $id ? '<input type="hidden" name="bstc_id" value="' . $id . '">' : '';
    bstc_token();
}
function template_bstc_admin() {
    global $context, $scripturl, $txt, $modSettings;
    if ($context['bstc_done'] !== '') echo '<div class="infobox">', bstc_e($context['bstc_done']), '</div>';
    if ($context['bstc_errors']) {
        echo '<div class="errorbox" role="alert"><strong>', bstc_e($txt['bstc_errors_title']), '</strong><ul>';
        foreach (array_unique($context['bstc_errors']) as $e) echo '<li>', bstc_e($e), '</li>';
        echo '</ul></div>';
    }
    if (empty($modSettings['bstc_enabled'])) echo '<div class="noticebox">', bstc_e($txt['bstc_master_off']), ' <a href="', $scripturl, '?action=admin;area=bstc;sa=settings">', bstc_e($txt['bstc_settings_link']), '</a></div>';

    $n = $context['bstc_new'];
    echo '
	<details class="bstc_box" id="new"', $context['bstc_open_new'] || !$context['bstc_rules'] ? ' open' : '', '><summary class="title_bar"><span class="titlebg">', bstc_e($txt['bstc_create_title']), '</span></summary><div class="windowbg">';
    bstc_form('save');
    echo '
		<dl class="settings">
			<dt><label for="bstc_topic">', bstc_e($txt['bstc_starting_topic']), '</label><br><span class="smalltext">', bstc_e($txt['bstc_starting_topic_help']), '</span></dt>
			<dd><input id="bstc_topic" type="text" name="bstc_topic" value="', bstc_e($n['topic']), '" class="bstc_full" required></dd>';
    bstc_rule_fields('bstc_new', $n);
    echo '
			<dt><label for="bstc_earlier">', bstc_e($txt['bstc_earlier']), '</label><br><span class="smalltext">', bstc_e($txt['bstc_earlier_help']), '</span></dt>
			<dd><textarea id="bstc_earlier" name="bstc_earlier" rows="2" class="bstc_full">', bstc_e($n['earlier']), '</textarea></dd>
			<dt><label for="bstc_part">', bstc_e($txt['bstc_part_number']), '</label><br><span class="smalltext">', bstc_e($txt['bstc_part_number_help']), '</span></dt>
			<dd><input id="bstc_part" type="number" name="bstc_part" min="1" max="100000" value="', max(1, (int) $n['part_no']), '"></dd>
		</dl>
		<button class="button">', bstc_e($txt['bstc_create']), '</button>
		</form>
	</div></details>
	<div class="cat_bar"><h3 class="catbg">', bstc_e($txt['bstc_existing']), '</h3></div>
	<div class="information bstc_about"><span>', bstc_e(sprintf($txt['bstc_author_is'], $context['bstc_poster'] ? html_entity_decode($context['bstc_poster']['real_name'], ENT_QUOTES, 'UTF-8') : $txt['bstc_system_author'])), ' ', bstc_e($txt[!empty($modSettings['bstc_forum_timezone']) ? 'bstc_tz_forum' : 'bstc_tz_utc']), '</span>';
    bstc_form('run');
    echo '<button class="button">', bstc_e($txt['bstc_run']), '</button></form></div>';
    if (!$context['bstc_rules']) echo '<div class="windowbg">', bstc_e($txt['bstc_no_rules']), '</div>';
    if ($context['page_index'] !== '') echo '<div class="pagesection"><div class="pagelinks">', $context['page_index'], '</div></div>';
    foreach ($context['bstc_rules'] as $r) bstc_rule_card($r);
    // The post limit is needed for "after a number of posts" and optional for the rest.
    echo '
	<script>document.querySelectorAll("[data-bstc]").forEach(function (m) { var f = document.getElementById(m.getAttribute("data-bstc") + "_limit"), h = document.getElementById(m.getAttribute("data-bstc") + "_limit_help"); function sync() { var c = m.value === "count"; f.required = c; f.min = c ? 2 : 0; h.hidden = c; } m.addEventListener("change", sync); sync(); });</script>';
}
function bstc_rule_card($r) {
    global $context, $scripturl, $txt;
    $id = (int) $r['id_rule'];
    $review = !empty($r['review_required']);
    $title = function ($s) { return html_entity_decode((string) $s, ENT_QUOTES, 'UTF-8'); };
    $posts = (int) $r['num_replies'] + 1;
    $limit = (int) $r['max_posts'];
    $state = $review ? 'review' : ($r['enabled'] ? 'on' : 'off');
    echo '
	<div class="windowbg bstc_rule', $review ? ' bstc_stopped' : '', '" id="rule', $id, '">
		<div class="bstc_head">
			<h4>', $r['current_subject'] !== null ? '<a href="' . $scripturl . '?topic=' . (int) $r['current_topic'] . '.0">' . bstc_e($title($r['current_subject'])) . '</a>' : bstc_e(sprintf($txt['bstc_missing_topic'], $r['current_topic'])), '</h4>
			<span class="bstc_badge bstc_', $state, '">', bstc_e($txt['bstc_state_' . $state]), '</span>
		</div>
		<ul class="bstc_facts">
			<li><span>', bstc_e($txt['bstc_part']), '</span> ', (int) $r['part_no'], '</li>
			<li><span>', bstc_e($txt['bstc_board']), '</span> ', $r['board_name'] ?? '&mdash;', '</li>
			<li><span>', bstc_e($txt['bstc_mode_short']), '</span> ', bstc_e($txt['bstc_mode_' . $r['mode']] ?? $r['mode']), '</li>';
    if ($r['num_replies'] !== null) echo '
			<li><span>', bstc_e($txt['bstc_posts']), '</span> ', $limit >= 2 ? bstc_e(sprintf($txt['bstc_progress_count'], comma_format($posts), comma_format($limit))) . ' <progress max="' . $limit . '" value="' . min($posts, $limit) . '"></progress>' : comma_format($posts), '</li>';
    if ($r['due'] && $state === 'on') echo '
			<li><strong>', bstc_e($txt['bstc_progress_due']), '</strong></li>';
    echo '
		</ul>';
    if ($r['busy']) echo '<p class="noticebox">', bstc_e($txt['bstc_processing']), '</p>';
    if ($review) {
        echo '<div class="errorbox"><strong>', bstc_e($txt['bstc_reason_' . $r['review_reason']] ?? $txt['bstc_reason_unknown']), '</strong>';
        if (!$r['busy']) {
            bstc_form('fix', $id);
            echo '<p><label for="bstc_fix', $id, '">', bstc_e($txt['bstc_fix_label']), '</label> <input type="text" id="bstc_fix', $id, '" name="bstc_topic" size="30" value="', $r['current_subject'] !== null ? (int) $r['current_topic'] : '', '" required> <button class="button">', bstc_e($txt['bstc_fix_button']), '</button></p><p class="smalltext">', bstc_e($txt['bstc_fix_help']), '</p></form>';
        }
        echo '</div>';
    }
    echo '
		<div class="bstc_tools">';
    if (!$r['busy']) {
        if (!$review) {
            bstc_form('toggle', $id);
            echo '<button class="button">', bstc_e($txt[$r['enabled'] ? 'bstc_disable' : 'bstc_enable']), '</button></form>';
            if ($r['enabled']) {
                bstc_form('now', $id);
                echo '<input type="hidden" name="bstc_confirm" value="1"><button class="button" onclick="return confirm(', bstc_e(json_encode($txt['bstc_now_confirm'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP)), ');">', bstc_e($txt['bstc_now']), '</button></form>';
            }
        }
        bstc_form('delete', $id);
        echo '<input type="hidden" name="bstc_confirm" value="1"><button class="button" onclick="return confirm(', bstc_e(json_encode($txt['bstc_confirm_delete'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP)), ');">', bstc_e($txt['bstc_delete']), '</button></form>';
    }
    echo '<a href="', $scripturl, '?action=bstc;sa=parts;rule=', $id, '">', bstc_e($txt['bstc_all_parts']), '</a> <a href="', $scripturl, '?action=bstc;sa=latest;rule=', $id, '" title="', bstc_e($txt['bstc_permalink_help']), '">', bstc_e($txt['bstc_permalink']), '</a>
		</div>
		<details', $context['bstc_open'] === $id ? ' open' : '', '><summary>', bstc_e($txt['bstc_edit']), '</summary>';
    bstc_form('edit', $id);
    echo '
		<dl class="settings">';
    bstc_rule_fields('bstc_edit' . $id, $r['form']);
    echo '
		</dl>
		<button class="button">', bstc_e($txt['bstc_save']), '</button></form></details>
	</div>';
}
