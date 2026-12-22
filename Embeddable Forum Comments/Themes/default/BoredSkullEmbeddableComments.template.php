<?php
/** Embeddable Forum Comments templates. ISC licence. */
if (!defined('SMF')) die('No direct access');

function bsec_e($s) { return preg_replace('~&amp;(#[0-9]{4,7};)~', '&$1', htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8')); }
function bsec_form($sa, $do, $extra = '') {
    global $context, $scripturl;
    echo '<form method="post" action="', $scripturl, '?action=admin;area=bsec;sa=', $sa, '"', $extra, '><input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">', $do !== '' ? '<input type="hidden" name="bsec_do" value="' . $do . '">' : '';
}
function bsec_confirm($text) { return ' onsubmit="return confirm(' . bsec_e(json_encode($text, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP)) . ');"'; }
function bsec_messages() {
    global $context, $txt;
    if ($context['bsec_done'] !== '') echo '
	<div class="infobox">', bsec_e($context['bsec_done']), '</div>';
    if (!$context['bsec_errors']) return;
    echo '
	<div class="errorbox" role="alert"><strong>', bsec_e($txt['bsec_errors_title']), '</strong><ul>';
    foreach (array_unique($context['bsec_errors']) as $e) echo '<li>', bsec_e($e), '</li>';
    echo '</ul></div>';
}
/** Boards that guests can read, by category. A chosen board that isn't one any more is still shown. */
function bsec_board_list($id, $name, $current) {
    global $context, $txt;
    $text = function ($s) { return bsec_e(html_entity_decode((string) $s, ENT_QUOTES, 'UTF-8')); };
    echo '<select name="', $name, '" id="', $id, '"><option value="0">', bsec_e($txt['bsec_choose_board']), '</option>';
    $cat = null;
    foreach ($context['bsec_boards'] as $b) {
        if ($cat !== $b['cat_name']) { echo $cat === null ? '' : '</optgroup>', '<optgroup label="', $text($b['cat_name']), '">'; $cat = $b['cat_name']; }
        echo '<option value="', (int) $b['id_board'], '"', (int) $b['id_board'] === (int) $current ? ' selected' : '', '>', $text($b['name']), '</option>';
    }
    echo $cat === null ? '' : '</optgroup>';
    if ($current && !isset($context['bsec_boards'][$current])) echo '<option value="', (int) $current, '" selected>#', (int) $current, ' ', bsec_e($txt['bsec_board_not_public']), '</option>';
    echo '</select>';
}

/* ----------------------------------------------------------------- Pages */

function template_bsec_pages() {
    global $context, $txt, $scripturl;
    $f = $context['bsec_form'];
    bsec_messages();
    echo '
	<style>.bsec_full { width: 100%; box-sizing: border-box; } .bsec_box { margin-bottom: 12px; } .bsec_box > summary { padding: 8px 12px; cursor: pointer; } .bsec_url { overflow-wrap: anywhere; } .bsec_tools { display: flex; flex-wrap: wrap; gap: 6px; } .bsec_tools form { margin: 0; } .bsec_find { display: flex; gap: 6px; margin: 8px 0; } .bsec_find input[type="search"] { flex: 1; min-width: 0; } @media (max-width: 700px) { .bsec_table thead { display: none; } .bsec_table tr, .bsec_table td { display: block; border: 0; } .bsec_table tr { padding: 6px 0; } }</style>
	<details class="bsec_box"', $context['bsec_open'] || (!$context['bsec_pages'] && $context['bsec_q'] === '') ? ' open' : '', '><summary class="title_bar"><span class="titlebg">', bsec_e($txt['bsec_add']), '</span></summary><div class="windowbg">';
    bsec_form('pages', 'add');
    echo '
		<dl class="settings">
			<dt><label for="bsec_url">', bsec_e($txt['bsec_page_url']), '</label></dt><dd><input type="text" inputmode="url" id="bsec_url" name="page_url" value="', bsec_e($f['page_url']), '" placeholder="https://example.com/article" class="bsec_full" required></dd>
			<dt>', bsec_e($txt['bsec_how']), '</dt><dd><label><input type="radio" name="how" value="new"', $f['how'] === 'new' ? ' checked' : '', '> ', bsec_e($txt['bsec_how_new']), '</label><br><label><input type="radio" name="how" value="link"', $f['how'] === 'link' ? ' checked' : '', '> ', bsec_e($txt['bsec_how_link']), '</label></dd>
			<dt data-how="link"><label for="bsec_topic">', bsec_e($txt['bsec_topic']), '</label><br><span class="smalltext">', bsec_e($txt['bsec_topic_help']), '</span></dt><dd data-how="link"><input type="text" id="bsec_topic" name="topic" value="', bsec_e($f['topic']), '" class="bsec_full"></dd>
			<dt><label for="bsec_title">', bsec_e($txt['bsec_page_title']), '</label><br><span class="smalltext" data-how="link">', bsec_e($txt['bsec_page_title_help']), '</span></dt><dd><input type="text" id="bsec_title" name="title" maxlength="160" value="', bsec_e($f['title']), '" class="bsec_full"></dd>
			<dt data-how="new"><label for="bsec_board">', bsec_e($txt['bsec_board']), '</label></dt><dd data-how="new">';
    bsec_board_list('bsec_board', 'board', $f['board']);
    echo '</dd>
			<dt data-how="new"><label for="bsec_body">', bsec_e($txt['bsec_first_message']), '</label><br><span class="smalltext">', bsec_e($txt['bsec_first_message_help']), '</span></dt><dd data-how="new"><textarea id="bsec_body" name="body" rows="4" maxlength="5000" class="bsec_full">', bsec_e($f['body']), '</textarea></dd>
		</dl>
		<button class="button">', bsec_e($txt['bsec_add_button']), '</button></form>
	</div></details>
	<script>(function () { var r = document.querySelectorAll("input[name=how]"); function sync() { var how = document.querySelector("input[name=how]:checked").value; document.querySelectorAll("[data-how]").forEach(function (e) { e.hidden = e.getAttribute("data-how") !== how; }); } r.forEach(function (e) { e.addEventListener("change", sync); }); sync(); })();</script>';

    if ($context['bsec_queue']) {
        echo '
	<div class="cat_bar"><h3 class="catbg">', bsec_e($txt['bsec_waiting']), '</h3></div>
	<div class="information">', bsec_e($txt['bsec_waiting_help']), '</div>
	<table class="table_grid bsec_table"><thead><tr class="title_bar"><th>', bsec_e($txt['bsec_page']), '</th><th>', bsec_e($txt['bsec_state']), '</th><th></th></tr></thead><tbody>';
        foreach ($context['bsec_queue'] as $q) {
            echo '
		<tr class="windowbg"><td class="bsec_url"><a href="', bsec_e($q['page_url']), '" target="_blank" rel="noopener noreferrer">', bsec_e($q['page_url']), '</a><div class="smalltext">', timeformat((int) $q['queued_at']), '</div></td><td>', bsec_e($txt['bsec_note_' . $q['note']] ?? $txt['bsec_note_waiting']), '</td><td><div class="bsec_tools">';
            foreach (array('make', 'forget') as $do) {
                bsec_form('pages', $do);
                echo '<input type="hidden" name="hash" value="', bsec_e($q['url_sha256']), '"><button class="button">', bsec_e($txt['bsec_' . $do]), '</button></form>';
            }
            echo '</div></td></tr>';
        }
        echo '</tbody></table><br>';
    }

    echo '
	<div class="cat_bar"><h3 class="catbg">', bsec_e($txt['bsec_pages']), '</h3></div>
	<form method="get" action="', $scripturl, '" class="bsec_find"><input type="hidden" name="action" value="admin"><input type="hidden" name="area" value="bsec"><input type="hidden" name="sa" value="pages"><input type="search" name="q" value="', bsec_e($context['bsec_q']), '" maxlength="100" placeholder="', bsec_e($txt['bsec_search']), '" aria-label="', bsec_e($txt['bsec_search']), '"><button class="button">', bsec_e($txt['bsec_search_button']), '</button></form>';
    if (!$context['bsec_pages']) { echo '<div class="windowbg">', bsec_e($txt[$context['bsec_q'] === '' ? 'bsec_no_pages' : 'bsec_none_found']), '</div>'; return; }
    echo '
	<table class="table_grid bsec_table"><thead><tr class="title_bar"><th>', bsec_e($txt['bsec_page']), '</th><th>', bsec_e($txt['bsec_topic']), '</th><th>', bsec_e($txt['bsec_replies']), '</th><th></th></tr></thead><tbody>';
    foreach ($context['bsec_pages'] as $p) {
        $id = (int) $p['id_page'];
        $edit = $context['bsec_edit'] && $context['bsec_edit']['id'] === $id ? $context['bsec_edit'] : null;
        $problem = $p['num_replies'] === null ? 'bsec_topic_missing' : (!$p['approved'] || !isset($context['bsec_boards'][(int) $p['id_board']]) ? 'bsec_topic_hidden' : '');
        echo '
		<tr class="windowbg"><td class="bsec_url"><strong>', bsec_e($p['page_title']), '</strong><div class="smalltext"><a href="', bsec_e($p['page_url']), '" target="_blank" rel="noopener noreferrer">', bsec_e($p['page_url']), '</a></div>
			<details', $edit ? ' open' : '', '><summary>', bsec_e($txt['bsec_edit']), '</summary>';
        bsec_form('pages', 'edit');
        echo '<input type="hidden" name="id" value="', $id, '"><p><label>', bsec_e($txt['bsec_page_url']), '<br><input type="text" name="page_url" value="', bsec_e($edit['page_url'] ?? $p['page_url']), '" class="bsec_full" required></label></p><p><label>', bsec_e($txt['bsec_page_title']), '<br><input type="text" name="title" maxlength="160" value="', bsec_e($edit['title'] ?? $p['page_title']), '" class="bsec_full" required></label></p><button class="button">', bsec_e($txt['bsec_save']), '</button></form></details></td>
			<td><a href="', $scripturl, '?topic=', (int) $p['id_topic'], '.0">#', (int) $p['id_topic'], '</a>', $p['board_name'] !== null ? ' <span class="smalltext">' . $p['board_name'] . '</span>' : '', $problem !== '' ? '<div class="error">' . bsec_e($txt[$problem]) . '</div>' : '', '</td>
			<td>', $p['num_replies'] === null ? '&mdash;' : comma_format($p['num_replies']), '</td><td>';
        bsec_form('pages', 'remove', bsec_confirm($txt['bsec_remove_confirm']));
        echo '<input type="hidden" name="id" value="', $id, '"><button class="button">', bsec_e($txt['bsec_remove']), '</button></form></td></tr>';
    }
    echo '</tbody></table>', $context['page_index'] !== '' ? '<div class="pagesection"><div class="pagelinks">' . $context['page_index'] . '</div></div>' : '';
}

/* -------------------------------------------------------------- Settings */

function template_bsec_settings() {
    global $context, $txt;
    $f = $context['bsec_form'];
    bsec_messages();
    if ($context['bsec_new_secret'] !== '') echo '
	<div class="noticebox"><strong>', bsec_e($txt['bsec_secret_once']), '</strong><p><code>', bsec_e($context['bsec_new_secret']), '</code></p></div>';
    $check = function ($name, $on) use ($txt) {
        echo '
			<dt><label for="bsec_', $name, '">', bsec_e($txt['bsec_set_' . $name]), '</label><br><span class="smalltext">', bsec_e($txt['bsec_set_' . $name . '_help']), '</span></dt><dd><input type="checkbox" id="bsec_', $name, '" name="', $name, '" value="1"', $on ? ' checked' : '', '></dd>';
    };
    bsec_form('settings', 'settings');
    echo '
	<div class="cat_bar"><h3 class="catbg">', bsec_e($txt['bsec_tab_settings']), '</h3></div>
	<div class="windowbg">
		<dl class="settings">
			<dt><label for="bsec_domains">', bsec_e($txt['bsec_set_domains']), '</label><br><span class="smalltext">', bsec_e($txt['bsec_set_domains_help']), '</span></dt><dd><textarea name="domains" id="bsec_domains" rows="4" style="width:100%;box-sizing:border-box" placeholder="https://example.com">', bsec_e($f['domains']), '</textarea></dd>';
    $check('avatars', $f['avatars']);
    $check('strip', $f['strip']);
    echo '
		</dl><hr>
		<dl class="settings">
			<dt><label for="bsec_auto">', bsec_e($txt['bsec_set_auto']), '</label><br><span class="smalltext">', bsec_e($txt['bsec_set_auto_help']), '</span></dt><dd><select name="auto" id="bsec_auto">';
    foreach (array(0, 1, 2) as $i) echo '<option value="', $i, '"', $i === $f['auto'] ? ' selected' : '', '>', bsec_e($txt['bsec_set_auto_' . $i]), '</option>';
    echo '</select></dd>
			<dt><label for="bsec_set_board">', bsec_e($txt['bsec_set_board']), '</label></dt><dd>';
    bsec_board_list('bsec_set_board', 'board', $f['board']);
    echo '</dd>
			<dt><label for="bsec_member">', bsec_e($txt['bsec_set_member']), '</label><br><span class="smalltext">', bsec_e($txt['bsec_set_member_help']), '</span></dt><dd><input type="text" id="bsec_member" name="member" value="', bsec_e($f['member']), '" size="30" autocomplete="off"></dd>
		</dl><hr>
		<dl class="settings">';
    $check('publish', $f['publish']);
    echo '
		</dl>
		<button class="button">', bsec_e($txt['bsec_save']), '</button>
	</div></form>
	<div class="cat_bar"><h3 class="catbg">', bsec_e($txt['bsec_secret']), '</h3></div>
	<div class="windowbg"><p>', bsec_e($txt[$context['bsec_has_secret'] ? 'bsec_secret_set' : 'bsec_secret_missing']), '</p>';
    bsec_form('settings', 'secret', $context['bsec_has_secret'] ? bsec_confirm($txt['bsec_secret_confirm']) : '');
    echo '<button class="button">', bsec_e($txt[$context['bsec_has_secret'] ? 'bsec_secret_replace' : 'bsec_secret_make']), '</button></form></div>
	<script>if (typeof smc_AutoSuggest !== "undefined") var o_bsec_member = new smc_AutoSuggest({sSelf: "o_bsec_member", sSessionId: smf_session_id, sSessionVar: smf_session_var, sSuggestId: "bsec_member", sControlId: "bsec_member", sSearchType: "member", bItemList: false});</script>';
}

/* ----------------------------------------------------------- Code to copy */

function template_bsec_code() {
    global $context, $txt;
    $box = function ($title, $help, $code) {
        echo '
	<div class="cat_bar"><h3 class="catbg">', bsec_e($title), '</h3></div>
	<div class="windowbg"><p>', bsec_e($help), '</p><pre class="bbc_code" style="white-space:pre-wrap;overflow-wrap:anywhere">', bsec_e($code), '</pre></div>';
    };
    $script = '<script src="' . $context['bsec_script'] . '" defer></script>';
    $box($txt['bsec_code_comments'], $txt['bsec_code_comments_help'], '<div class="bsec-comments"></div>' . "\n" . $script);
    $box($txt['bsec_code_address'], $txt['bsec_code_address_help'], '<div class="bsec-comments" data-page-url="' . $context['bsec_example'] . '"></div>');
    $box($txt['bsec_code_count'], $txt['bsec_code_count_help'], '<a href="' . $context['bsec_example'] . '" data-bsec-count></a>');
    echo '
	<div class="cat_bar"><h3 class="catbg">', bsec_e($txt['bsec_code_options']), '</h3></div>
	<div class="windowbg"><dl class="settings">';
    foreach (array('data-order="newest"' => 'order', 'data-limit="10"' => 'limit', 'data-label-heading="..."' => 'label', '--bsec-accent: #c33;' => 'accent', 'BSECComments.load()' => 'load') as $code => $key) echo '
		<dt><code>', bsec_e($code), '</code></dt><dd>', bsec_e($txt['bsec_option_' . $key]), '</dd>';
    echo '
	</dl></div>';
    $box($txt['bsec_code_server'], $txt['bsec_code_server_help'], '$body = json_encode(array("url" => "' . $context['bsec_example'] . '", "title" => "Article title", "body" => "A few words about it"));
$time = time();
$c = curl_init("' . $context['bsec_publish_url'] . '");
curl_setopt_array($c, array(
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $body,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => array(
        "Content-Type: application/json",
        "X-BSEC-Timestamp: " . $time,
        "X-BSEC-Signature: " . hash_hmac("sha256", $time . "\n" . $body, $secret),
    ),
));
$answer = json_decode(curl_exec($c), true); // topic_url, created');
}
