<?php
/** Tickets Pro templates. ISC licence. */
if (!defined('SMF')) die('No direct access');

/** Member names are stored escaped; tidy them so they can never be escaped twice. */
function bst_name($id) {
    global $context;
    $name = $context['bst_names'][(int)$id] ?? null;
    return $name === null || $name === '' ? bst_e(bst_t('former_member')) : $name;
}
function bst_url($suffix = '') { return bst_e($GLOBALS['scripturl'] . '?action=tickets' . $suffix); }
function bst_member_link($id) {
    global $context, $scripturl;
    return isset($context['bst_names'][(int)$id]) ? '<a href="' . bst_e($scripturl) . '?action=profile;u=' . (int)$id . '">' . bst_name($id) . '</a>' : bst_name($id);
}
function bst_token() {
    global $context;
    echo '<input type="hidden" name="', bst_e($context['session_var']), '" value="', bst_e($context['session_id']), '">';
}
function bst_select($name, $label, $options, $selected, $id = '') {
    $id = $id ?: 'bst_' . $name;
    echo '
			<div class="bst_field"><label for="', $id, '">', bst_e($label), '</label>
				<select name="', bst_e($name), '" id="', $id, '">';
    foreach ($options as $v => $text) echo '<option value="', bst_e($v), '"', (string)$selected === (string)$v ? ' selected' : '', '>', bst_e($text), '</option>';
    echo '</select></div>';
}
function bst_category_list($d, $v = '') {
    $items = array('' => bst_t('uncategorised'));
    foreach (bst_choices($d, $v) as $c) $items[$c] = $c;
    return $items;
}
function bst_states() { return array('staff'=>bst_t('status_staff'), 'member'=>bst_t('status_member'), 'closed'=>bst_t('status_closed')); }
function bst_priorities() { return array('low'=>bst_t('priority_low'), 'normal'=>bst_t('priority_normal'), 'high'=>bst_t('priority_high'), 'urgent'=>bst_t('priority_urgent')); }
function bst_badge($kind, $key, $names) { return '<span class="bst_badge bst_' . $kind . '_' . bst_e($key) . '">' . bst_e($names[$key] ?? $key) . '</span>'; }
/** $label is already escaped. */
function bst_head($label) {
    echo '
	<div class="cat_bar"><h3 class="catbg">', $label, '</h3></div>';
}
function bst_errors($errors) {
    if (!$errors) return;
    echo '
	<div class="errorbox" role="alert"><strong>', bst_e(bst_t('errors_title')), '</strong><ul>';
    foreach ($errors as $e) echo '<li>', bst_e($e), '</li>';
    echo '</ul></div>';
}
function bst_preview_box($html) {
    if ($html !== '') echo '
	<div class="cat_bar"><h3 class="catbg">', bst_e(bst_t('preview')), '</h3></div>
	<div class="windowbg bst_text bst_preview">', $html, '</div>';
}
function bst_duration($seconds) {
    if ($seconds < 5400) return sprintf(bst_t('minutes'), max(1, round($seconds / 60)));
    if ($seconds < 172800) return sprintf(bst_t('hours'), comma_format($seconds / 3600, 1));
    return sprintf(bst_t('days'), comma_format($seconds / 86400, 1));
}

/* ----------------------------------------------------------------- Lists */

function template_bst_list() {
    global $context;
    $staff = $context['bst_is_staff'];
    $filter = $context['bst_filter'];
    if ($context['bst_done'] !== '') echo '<div class="infobox">', bst_e($context['bst_done']), '</div>';
    bst_head(bst_e(bst_t('support_tickets')));
    $carry = ($context['bst_sort'] !== 'new' ? ';sort=' . $context['bst_sort'] : '') . ($context['bst_dept'] ? ';dept=' . $context['bst_dept'] : '');
    echo '
	<div class="windowbg bst_bar">
		<nav class="bst_tabs" aria-label="', bst_e(bst_t('queues')), '">';
    foreach ($context['bst_filters'] as $f) {
        $n = isset($context['bst_counts'][$f]) ? ' <span class="bst_count">' . comma_format($context['bst_counts'][$f]) . '</span>' : '';
        echo '<a href="', bst_url(';filter=' . $f . ($f === 'my' ? '' : $carry)), '"', $filter === $f ? ' class="active" aria-current="page"' : '', '>', bst_e(bst_t('filter_' . $f)), $n, '</a>';
    }
    echo '</nav>
		<div class="bst_actions">', $staff ? '<a class="button" href="' . bst_url(';sa=stats') . '">' . bst_e(bst_t('stats')) . '</a> ' : '', '<a class="button active" href="', bst_url(';sa=new'), '">', bst_e(bst_t('open')), '</a></div>
	</div>
	<form class="bst_search" method="get" action="', bst_e($GLOBALS['scripturl']), '" role="search">
		<input type="hidden" name="action" value="tickets"><input type="hidden" name="filter" value="', bst_e($filter), '">
		<input type="search" name="q" maxlength="80" aria-label="', bst_e(bst_t('search')), '" value="', bst_e($context['bst_q']), '" placeholder="', bst_e(bst_t($filter === 'my' ? 'search_hint_my' : 'search_hint')), '">';
    if ($filter !== 'my' && count($context['bst_my_depts']) > 1) {
        echo '
		<select name="dept" aria-label="', bst_e(bst_t('department')), '"><option value="0">', bst_e(bst_t('all_departments')), '</option>';
        foreach ($context['bst_my_depts'] as $id) echo '<option value="', $id, '"', $id === $context['bst_dept'] ? ' selected' : '', '>', bst_e($context['bst_depts'][$id]['name'] ?? '?'), '</option>';
        echo '</select>';
    }
    echo '
		<select name="sort" aria-label="', bst_e(bst_t('sort')), '">';
    foreach (array('new','old','priority') as $s) echo '<option value="', $s, '"', $s === $context['bst_sort'] ? ' selected' : '', '>', bst_e(bst_t('sort_' . $s)), '</option>';
    echo '</select>
		<button class="button">', bst_e(bst_t('show')), '</button>
	</form>';

    $rows = $context['bst_rows'];
    if (!$rows) { echo '<div class="windowbg">', bst_e(bst_t('empty_queue')), '</div>'; return; }
    $bulk = $filter !== 'my';
    if ($bulk) {
        echo '
	<form method="post" action="', bst_url(';sa=bulk'), '" id="bst_bulk_form">';
        bst_token();
        foreach (array('filter'=>$filter, 'sort'=>$context['bst_sort'], 'dept'=>$context['bst_dept'], 'start'=>$context['bst_start']) as $k => $v) echo '<input type="hidden" name="', $k, '" value="', bst_e($v), '">';
    }
    echo '
	<table class="table_grid bst_table"><thead><tr class="title_bar">';
    if ($bulk) echo '<th class="bst_check"><input type="checkbox" id="bst_all" aria-label="', bst_e(bst_t('select_all')), '"></th>';
    echo '<th>', bst_e(bst_t('col_ticket')), '</th><th>', bst_e(bst_t('col_status')), '</th><th>', bst_e(bst_t('col_priority')), '</th>';
    if ($bulk) echo '<th>', bst_e(bst_t('col_assignee')), '</th>';
    echo '<th>', bst_e(bst_t('col_updated')), '</th></tr></thead><tbody>';
    foreach ($rows as $t) {
        censorText($t['subject']);
        $id = (int)$t['id'];
        echo '
		<tr class="windowbg">';
        if ($bulk) echo '<td class="bst_check"><input type="checkbox" name="ids[]" value="', $id, '" aria-label="', bst_e(sprintf(bst_t('select_ticket'), $id)), '"></td>';
        echo '<td class="bst_main"><a href="', bst_url(';sa=view;id=' . $id), '">', $t['unread'] && !$bulk ? '<strong>' . bst_e($t['subject']) . '</strong>' : bst_e($t['subject']), '</a>', $t['unread'] && !$bulk ? ' <span class="new_posts">' . bst_e(bst_t('new_reply')) . '</span>' : '', '
			<div class="smalltext">#', $id, ' &middot; ', bst_e($context['bst_depts'][$t['department']]['name'] ?? '?'), $bulk ? ' &middot; ' . bst_name($t['owner']) : '', '</div></td>
			<td>', bst_badge('status', $t['status'], bst_states()), '</td><td>', bst_badge('priority', $t['priority'], bst_priorities()), '</td>';
        if ($bulk) echo '<td class="bst_assignee">', $t['assignee'] ? bst_name($t['assignee']) : '&mdash;', '</td>';
        echo '<td class="bst_when">', timeformat((int)$t['updated']), '</td></tr>';
    }
    echo '</tbody></table>
	<div class="pagesection bst_foot">';
    if ($bulk) {
        echo '<div class="bst_bulk"><label for="bst_bulk">', bst_e(bst_t('bulk')), '</label> <select name="bulk" id="bst_bulk"><option value="">', bst_e(bst_t('bulk_choose')), '</option>';
        if ($filter !== 'closed') echo '<option value="close">', bst_e(bst_t('bulk_close')), '</option>';
        echo '<option value="claim">', bst_e(bst_t('bulk_claim')), '</option><option value="release">', bst_e(bst_t('bulk_release')), '</option>';
        foreach (bst_priorities() as $k => $v) echo '<option value="priority_', $k, '">', bst_e(sprintf(bst_t('bulk_priority'), $v)), '</option>';
        echo '</select> <button class="button">', bst_e(bst_t('bulk_go')), '</button></div>';
    }
    $url = ';filter=' . $filter . $carry . ($context['bst_q'] !== '' ? ';q=' . rawurlencode($context['bst_q']) : '') . ';start=';
    echo '<div class="bst_pages">';
    if ($context['bst_start']) echo '<a class="button" href="', bst_url($url . max(0, $context['bst_start'] - BST_PER_PAGE)), '">', bst_e(bst_t('previous')), '</a> ';
    if ($context['bst_more']) echo '<a class="button" href="', bst_url($url . ($context['bst_start'] + BST_PER_PAGE)), '">', bst_e(bst_t('next')), '</a>';
    echo '</div></div>';
    if ($bulk) echo '
	</form>
	<script>(function(){var f=document.getElementById("bst_bulk_form"),a=document.getElementById("bst_all"),b=function(){return Array.prototype.slice.call(f.querySelectorAll("input[name=\'ids[]\']"));};
	a.addEventListener("change",function(){b().forEach(function(c){c.checked=a.checked;});});
	f.addEventListener("submit",function(e){if(!f.elements.bulk.value||!b().some(function(c){return c.checked;})||!confirm(', bst_js(bst_t('bulk_confirm')), '))e.preventDefault();});})();</script>';
}
function bst_js($v) { return json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); }

/* ------------------------------------------------------------- New ticket */

function template_bst_choose() {
    global $context;
    bst_head(bst_e(bst_t('choose_department')));
    echo '
	<div class="bst_depts">';
    foreach ($context['bst_open_depts'] as $d) echo '
		<a class="windowbg" href="', bst_url(';sa=new;dept=' . (int)$d['id'] . ($context['bst_download'] ? ';download=' . $context['bst_download'] : '')), '"><strong>', bst_e($d['name']), '</strong>', ($d['description'] ?? '') !== '' ? '<span>' . bst_e($d['description']) . '</span>' : '', '</a>';
    echo '
	</div>';
}
function template_bst_new() {
    global $context;
    $d = $context['bst_dept'];
    $f = $context['bst_form'];
    bst_errors($context['bst_errors']);
    bst_preview_box($context['bst_preview']);
    bst_head(bst_e(bst_t('open')) . ' &middot; ' . bst_e($d['name']));
    echo '
	<form class="windowbg" method="post" action="', bst_url(';sa=new;dept=' . (int)$d['id']), '" name="bst_form" id="bst_form" onsubmit="submitonce(this);">';
    bst_token();
    echo '<input type="hidden" name="request_key" value="', bst_e($f['key']), '">';
    if (count($context['bst_open_depts']) > 1) echo '<p class="bst_change"><a href="', bst_url(';sa=new'), '">&lsaquo; ', bst_e(bst_t('change_department')), '</a></p>';
    if (($d['description'] ?? '') !== '') echo '<p class="bst_intro">', bst_e($d['description']), '</p>';
    echo '
		<div class="bst_grid">
			<div class="bst_field bst_wide"><label for="bst_subject">', bst_e(bst_t('subject')), '</label><input type="text" id="bst_subject" name="subject" maxlength="160" value="', bst_e($f['subject']), '" required></div>';
    if (bst_lines($d['categories'])) bst_select('category', bst_t('category'), array('' => bst_t('choose_category')) + bst_category_list($d), $f['category']);
    if ($context['bst_staff']) {
        bst_select('priority', bst_t('col_priority'), bst_priorities(), $f['priority']);
        echo '
			<div class="bst_field"><label for="bst_for">', bst_e(bst_t('open_for')), '</label><input type="text" id="bst_for" name="for" maxlength="80" value="', bst_e($f['for']), '" autocomplete="off"><span class="smalltext">', bst_e(bst_t('open_for_help')), '</span></div>';
    }
    foreach (bst_lines($d['fields']) as $field) {
        $key = sha1($field);
        echo '
			<div class="bst_field"><label for="f_', $key, '">', bst_e($field), ' <span class="smalltext">(', bst_e(bst_t('optional')), ')</span></label><input type="text" id="f_', $key, '" name="field_', $key, '" maxlength="250" value="', bst_e($f['fields'][$field] ?? ''), '"></div>';
    }
    echo '
		</div>
		<p class="bst_label"><strong>', bst_e(bst_t('how_help')), '</strong></p>';
    template_control_richedit('bst_body', 'smileyBox_message', 'bbcBox_message');
    echo '
		<div class="bst_submit"><button class="button active" name="open" value="1">', bst_e(bst_t('open_button')), '</button> <button class="button" name="preview" value="1" formnovalidate>', bst_e(bst_t('preview')), '</button></div>
	</form>';
    if ($context['bst_staff']) echo '
	<script>if (typeof smc_AutoSuggest !== "undefined") var o_bst_for = new smc_AutoSuggest({sSelf:"o_bst_for",sSessionId:smf_session_id,sSessionVar:smf_session_var,sSuggestId:"bst_for",sControlId:"bst_for",sSearchType:"member",bItemList:false});</script>';
}

/* ------------------------------------------------------------- One ticket */

function bst_event_text($e, $author) {
    global $context;
    $v = array($e[1], $e[2]);
    switch ($e[0]) {
        case 'status': return bst_e(bst_t($e[2] === 'closed' ? 'event_closed' : 'event_reopened'));
        case 'assignee':
            if ((int)$e[2] && (int)$e[2] === (int)$author) return bst_e(bst_t('event_claimed'));
            return sprintf(bst_e(bst_t($e[2] ? 'event_assignee' : 'event_unassigned')), $e[1] ? bst_name($e[1]) : '', $e[2] ? bst_name($e[2]) : '');
        case 'department': foreach ($v as &$x) $x = $context['bst_depts'][(int)$x]['name'] ?? '?'; unset($x); break;
        case 'priority': foreach ($v as &$x) $x = bst_priorities()[$x] ?? $x; unset($x); break;
        default: foreach ($v as &$x) if ((string)$x === '') $x = bst_t('uncategorised'); unset($x);
    }
    return sprintf(bst_e(bst_t('event_' . $e[0])), bst_e($v[0]), bst_e($v[1]));
}
function template_bst_view() {
    global $context;
    $t = $context['bst_ticket']; $staff = $context['bst_staff']; $d = $context['bst_dept']; $f = $context['bst_form'];
    $closed = $t['status'] === 'closed';
    bst_errors($context['bst_errors']);
    bst_head('#' . (int)$t['id'] . ' ' . bst_e($t['subject']));
    echo '
	<div class="bst_layout">
		<div class="bst_talk">';
    if ($context['bst_pages']) echo '
			<div class="pagesection"><div class="pagelinks">', $context['bst_pages'], '</div></div>';
    $last = count($context['bst_posts']) - 1;
    foreach ($context['bst_posts'] as $i => $p) {
        $kind = (int)$p['is_note'];
        $who = (int)$p['author'] === 0 ? bst_e(bst_t('system')) : ($p['real_name'] !== null && $p['real_name'] !== '' ? $p['real_name'] : bst_e(bst_t('former_member')));
        $anchor = $i === $last ? ' id="latest"' : '';
        if ($kind === BST_EVENT) {
            echo '
			<p class="bst_event smalltext"', $anchor, '><strong>', $who, '</strong> ', implode(', ', array_map(function ($e) use ($p) { return bst_event_text($e, $p['author']); }, $p['events'])), ' &middot; ', timeformat((int)$p['posted']), '</p>';
            continue;
        }
        $member = (int)$p['author'] === (int)$t['owner'];
        echo '
			<article class="windowbg bst_post', $kind === BST_NOTE ? ' bst_note' : ($member ? '' : ' bst_from_staff'), '"', $anchor, '>
				<header>', $p['avatar'] !== '' ? '<img src="' . $p['avatar'] . '" alt="" class="bst_avatar" loading="lazy">' : '', '<strong>', $who, '</strong>', $kind === BST_NOTE ? ' <span class="bst_badge bst_note_badge">' . bst_e(bst_t('staff_note')) . '</span>' : '', ' <span class="smalltext">', timeformat((int)$p['posted']), '</span></header>
				<div class="bst_text">', $p['html'], '</div>
			</article>';
    }
    if ($context['bst_pages']) echo '
			<div class="pagesection"><div class="pagelinks">', $context['bst_pages'], '</div></div>';
    bst_preview_box($context['bst_preview']);
    if ($context['bst_can_reply']) bst_reply_form($t, $d, $f, $staff, $closed);
    else {
        echo '
			<div class="windowbg">', bst_e(bst_t('closed_notice')), ' <a class="button" href="', bst_url(';sa=new'), '">', bst_e(bst_t('open')), '</a></div>';
        if ($f['body'] !== '') echo '
			<div class="windowbg"><label for="bst_kept">', bst_e(bst_t('your_text')), '</label><textarea id="bst_kept" rows="8" readonly>', bst_e($f['body']), '</textarea></div>';
    }
    echo '
		</div>
		<aside class="bst_side">
			<div class="title_bar"><h4 class="titlebg">', bst_e(bst_t('ticket_info')), '</h4></div>
			<dl class="windowbg bst_info">
				<dt>', bst_e(bst_t('col_status')), '</dt><dd>', bst_badge('status', $t['status'], bst_states()), '</dd>
				<dt>', bst_e(bst_t('col_priority')), '</dt><dd>', bst_badge('priority', $t['priority'], bst_priorities()), '</dd>
				<dt>', bst_e(bst_t('department')), '</dt><dd>', bst_e($d['name']), '</dd>';
    if ((string)$t['category'] !== '') echo '
				<dt>', bst_e(bst_t('category')), '</dt><dd>', bst_e($t['category']), '</dd>';
    if ($staff) echo '
				<dt>', bst_e(bst_t('col_owner')), '</dt><dd>', bst_member_link($t['owner']), '</dd>
				<dt>', bst_e(bst_t('col_assignee')), '</dt><dd>', $t['assignee'] ? bst_name($t['assignee']) : bst_e(bst_t('assign_none')), '</dd>';
    echo '
				<dt>', bst_e(bst_t('stats_opened')), '</dt><dd>', timeformat((int)$t['created']), '</dd>';
    $details = json_decode((string)$t['details'], true);
    if (is_array($details)) foreach ($details as $key => $val) if ((string)$val !== '') echo '
				<dt>', bst_e($key), '</dt><dd>', bst_e($val), '</dd>';
    echo '
			</dl>';
    if ((int)$t['opened_by'] && (int)$t['opened_by'] !== (int)$t['owner']) echo '
			<p class="smalltext">', sprintf(bst_e(bst_t('opened_for')), bst_name($t['opened_by']), bst_name($t['owner'])), '</p>';
    if ($staff && $context['bst_others']) {
        echo '
			<div class="title_bar"><h4 class="titlebg">', bst_e(bst_t('other_tickets')), '</h4></div>
			<ul class="windowbg bst_others">';
        foreach ($context['bst_others'] as $o) echo '<li><a href="', bst_url(';sa=view;id=' . (int)$o['id']), '">#', (int)$o['id'], ' ', bst_e($o['subject']), '</a> <span class="smalltext">', bst_e(bst_states()[$o['status']] ?? $o['status']), '</span></li>';
        echo '</ul>';
    }
    if ($context['user']['is_admin']) {
        echo '
			<form method="post" action="', bst_url(';sa=delete;id=' . (int)$t['id']), '" onsubmit="return confirm(', bst_e(bst_js(bst_t('delete_ticket_confirm'))), ');">';
        bst_token();
        echo '<button class="button">', bst_e(bst_t('delete')), '</button></form>';
    }
    echo '
		</aside>
	</div>';
}
function bst_reply_form($t, $d, $f, $staff, $closed) {
    global $context;
    echo '
			<form class="windowbg" method="post" action="', bst_url(';sa=save;id=' . (int)$t['id']), '" name="bst_form" id="bst_form">';
    bst_token();
    echo '<input type="hidden" name="last" value="', $context['bst_last'], '">';
    if (!$staff && $closed) echo '<p class="noticebox">', bst_e(bst_t('reopen_notice')), '</p>';
    if ($staff && $context['bst_canned']) {
        echo '
				<div class="bst_canned"><label for="bst_canned">', bst_e(bst_t('canned')), '</label> <select id="bst_canned"><option value="">', bst_e(bst_t('canned_choose')), '</option>';
        foreach ($context['bst_canned'] as $i => $c) echo '<option value="', $i, '">', bst_e($c['title']), '</option>';
        echo '</select></div>
				<script>document.getElementById("bst_canned").addEventListener("change", function () {
					var texts = ', bst_js(array_map('bst_plain', array_column($context['bst_canned'], 'text'))), ', v = texts[this.value], box = document.getElementById("bst_body"), ed = typeof sceditor !== "undefined" ? sceditor.instance(box) : null;
					this.value = "";
					if (v === undefined) return;
					if (ed) { if ((ed.val() || "").trim() !== "") v = "\n\n" + v; ed.insert(v); ed.focus(); }
					else box.value += (box.value.trim() ? "\n\n" : "") + v;
				});</script>';
    }
    template_control_richedit('bst_body', 'smileyBox_message', 'bbcBox_message');
    if ($staff) {
        echo '
				<p><label><input type="checkbox" name="note" value="1"', $f['note'] ? ' checked' : '', '> ', bst_e(bst_t('note_label')), '</label></p>
				<fieldset><legend>', bst_e(bst_t('details_legend')), '</legend>
				<input type="hidden" name="was_category" value="', bst_e($t['category']), '"><input type="hidden" name="was_priority" value="', bst_e($t['priority']), '"><input type="hidden" name="was_department" value="', (int)$t['department'], '">
				<div class="bst_grid">';
        $people = array('keep'=>bst_t('assign_keep'), '0'=>bst_t('assign_none'));
        foreach ($context['bst_staff_list'] as $m) $people[(string)(int)$m['id_member']] = html_entity_decode($m['real_name'], ENT_QUOTES, 'UTF-8');
        bst_select('assignee', bst_t('assign_to'), $people, $f['assignee']);
        bst_select('status', bst_t('col_status'), array(''=>bst_t('status_auto')) + bst_states(), $f['status']);
        bst_select('priority', bst_t('col_priority'), bst_priorities(), $f['priority']);
        bst_select('category', bst_t('category'), bst_category_list($d, $t['category']), $f['category']);
        if (count($context['bst_depts']) > 1) bst_select('department', bst_t('department'), array_column($context['bst_depts'], 'name', 'id'), $f['department']);
        echo '
				</div></fieldset>';
    }
    echo '
				<div class="bst_submit"><button class="button active" name="send" value="1">', bst_e(bst_t($staff ? 'send' : 'post_reply')), '</button>';
    if ($staff && !$closed) echo ' <button class="button" name="close" value="1">', bst_e(bst_t('close_button')), '</button>';
    echo ' <button class="button" name="preview" value="1">', bst_e(bst_t('preview')), '</button>';
    if ($staff && (int)$t['assignee'] !== (int)$context['user']['id']) echo ' <button class="button" name="claim" value="1">', bst_e(bst_t('claim')), '</button>';
    if ($context['bst_is_owner'] && !$closed) echo ' <button class="button" name="resolve" value="1">', bst_e(bst_t('resolve')), '</button>';
    echo '</div>
			</form>';
}

/* --------------------------------------------------------------- Overview */

function template_bst_stats() {
    global $context;
    bst_head(bst_e(bst_t('stats')));
    foreach ($context['bst_stats'] as $id => $s) {
        echo '
	<div class="title_bar"><h4 class="titlebg">', bst_e($context['bst_depts'][$id]['name'] ?? '?'), '</h4></div>
	<div class="windowbg bst_stats">
		<section><h5>', bst_e(bst_t('stats_now')), '</h5><dl>
			<div><dt>', bst_e(bst_t('stats_open')), '</dt><dd>', comma_format($s['queue']), '</dd></div>
			<div><dt>', bst_e(bst_t('filter_waiting')), '</dt><dd>', comma_format($s['waiting']), '</dd></div>
			<div><dt>', bst_e(bst_t('filter_unassigned')), '</dt><dd>', comma_format($s['unassigned']), '</dd></div>
			<div><dt>', bst_e(bst_t('stats_oldest')), '</dt><dd>', $s['oldest'] ? bst_e(bst_duration(time() - $s['oldest'])) : '&mdash;', '</dd></div>
		</dl></section>
		<section><h5>', bst_e(bst_t('stats_month')), '</h5><dl>
			<div><dt>', bst_e(bst_t('stats_opened')), '</dt><dd>', comma_format($s['opened']), '</dd></div>
			<div><dt>', bst_e(bst_t('stats_closed')), '</dt><dd>', comma_format($s['closed']), '</dd></div>
			<div><dt>', bst_e(bst_t('stats_reply')), '</dt><dd>', $s['reply'] === null ? '&mdash;' : bst_e(bst_duration($s['reply'])), '</dd></div>
		</dl></section>
	</div>';
    }
    echo '<div class="bst_gap"></div>';
    bst_head(bst_e(bst_t('stats_people')));
    if (!$context['bst_load']) { echo '<div class="windowbg">', bst_e(bst_t('stats_people_none')), '</div>'; return; }
    echo '
	<table class="table_grid bst_people"><thead><tr class="title_bar"><th>', bst_e(bst_t('col_assignee')), '</th><th>', bst_e(bst_t('stats_open')), '</th><th>', bst_e(bst_t('filter_waiting')), '</th></tr></thead><tbody>';
    foreach ($context['bst_load'] as $r) echo '<tr class="windowbg"><td>', bst_name($r['assignee']), '</td><td>', comma_format($r['n']), '</td><td>', comma_format($r['waiting']), '</td></tr>';
    echo '</tbody></table>';
}

/* ------------------------------------------------------------------ Admin */

function bst_group_boxes($name, $groups, $chosen) {
    echo '<div class="bst_checks">';
    foreach ($groups as $g) echo '<label><input type="checkbox" name="', $name, '[]" value="', (int)$g['id_group'], '"', in_array((int)$g['id_group'], $chosen, true) ? ' checked' : '', '> ', $g['group_name'], '</label> ';
    echo '</div>';
}
function template_bst_admin() {
    global $context, $scripturl;
    if ($context['bst_saved']) echo '<div class="infobox">', bst_e(bst_t('saved')), '</div>';
    bst_errors($context['bst_errors']);
    $s = $context['bst_settings'];
    $action = bst_e($scripturl) . '?action=admin;area=bstickets';
    bst_head(bst_e(bst_t('general')));
    echo '
	<form class="windowbg" method="post" action="', $action, '">';
    bst_token();
    echo '
		<dl class="settings">
			<dt><label for="bst_autoclose">', bst_e(bst_t('autoclose_label')), '</label><br><span class="smalltext">', bst_e(bst_t('autoclose_help')), '</span></dt>
			<dd><input type="number" name="autoclose" id="bst_autoclose" min="0" max="365" value="', (int)$s['autoclose'], '"></dd>
			<dt><label for="bst_max">', bst_e(bst_t('max_open_label')), '</label><br><span class="smalltext">', bst_e(bst_t('max_open_help')), '</span></dt>
			<dd><input type="number" name="max_open" id="bst_max" min="0" max="1000" value="', (int)$s['max_open'], '"></dd>
			<dt><label for="bst_reopen">', bst_e(bst_t('reopen_label')), '</label></dt>
			<dd><input type="checkbox" name="reopen" id="bst_reopen" value="1"', $s['reopen'] ? ' checked' : '', '></dd>
		</dl>
		<button class="button" name="bst_settings" value="1">', bst_e(bst_t('save')), '</button>
	</form>';
    foreach (array_merge(array_values($context['bst_depts']), array($context['bst_new_dept'])) as $d) {
        $id = (int)$d['id'];
        $count = (int)($context['bst_dept_counts'][$id] ?? 0);
        $limited = ($d['open_groups'] ?? '') !== '' && $d['open_groups'] !== null;
        $open = $context['bst_open_form'] === $id || ($id && count($context['bst_depts']) === 1 && $context['bst_open_form'] === null);
        echo '
	<details class="bst_dept"', $open ? ' open' : '', '><summary class="title_bar"><span class="titlebg">', bst_e($id ? $d['name'] : bst_t('new_department')), $id ? ' <span class="smalltext">(' . bst_e($count === 1 ? bst_t('ticket_count_one') : sprintf(bst_t('ticket_count'), $count)) . ')</span>' : '', '</span></summary>
	<form class="windowbg" method="post" action="', $action, '">';
        bst_token();
        echo '<input type="hidden" name="department" value="', $id, '">
		<dl class="settings">
			<dt><label for="d_name_', $id, '">', bst_e(bst_t('department_name')), '</label></dt><dd><input type="text" id="d_name_', $id, '" name="name" maxlength="80" value="', bst_e($d['name']), '" required></dd>
			<dt><label for="d_desc_', $id, '">', bst_e(bst_t('dept_description')), '</label><br><span class="smalltext">', bst_e(bst_t('dept_description_help')), '</span></dt><dd><input type="text" id="d_desc_', $id, '" name="description" maxlength="200" value="', bst_e($d['description'] ?? ''), '"></dd>
			<dt>', bst_e(bst_t('staff_groups')), '<br><span class="smalltext">', bst_e(bst_t('admins_note')), '</span></dt><dd>';
        bst_group_boxes('groups', $context['bst_groups'], bst_groups($d));
        echo '</dd>
			<dt>', bst_e(bst_t('who_can_open')), '<br><span class="smalltext">', bst_e(bst_t('who_can_open_help')), '</span></dt><dd><label><input type="checkbox" name="limit_open" value="1"', $limited ? ' checked' : '', '> ', bst_e(bst_t('limit_open')), '</label>';
        bst_group_boxes('open_groups', $context['bst_all_groups'], bst_ids($d['open_groups'] ?? ''));
        echo '</dd>';
        foreach (array('categories','fields') as $key) echo '
			<dt><label for="d_', $key, '_', $id, '">', bst_e(bst_t($key)), '</label></dt><dd><textarea id="d_', $key, '_', $id, '" name="', $key, '" rows="4">', bst_e($d[$key]), '</textarea></dd>';
        echo '
			<dt><label for="d_canned_', $id, '">', bst_e(bst_t('canned_admin')), '</label><br><span class="smalltext">', bst_e(bst_t('canned_help')), '</span></dt><dd><textarea id="d_canned_', $id, '" name="canned" rows="6">', bst_e($d['canned'] ?? ''), '</textarea></dd>
		</dl>
		<button class="button">', bst_e(bst_t($id ? 'save_department' : 'create_department')), '</button>';
        if ($id && !$count) echo ' <button class="button" name="delete" value="1" formnovalidate onclick="return confirm(', bst_e(bst_js(bst_t('delete_confirm'))), ');">', bst_e(bst_t('delete_department')), '</button>';
        echo '
	</form></details>';
    }
}
