<?php
/** Wiki Posts 1.1.1 templates. Styling: css/bswiki.css. ISC Licence. */
if (!defined('SMF')) die('No direct access');
function bsw_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

function template_bswiki_session()
{
    global $context;
    echo '<input type="hidden" name="', bsw_e($context['session_var']), '" value="', bsw_e($context['session_id']), '">';
}

function template_bswiki_admin()
{
    global $context, $scripturl, $txt;
    $s = $context['bsw_settings'];
    echo '<div class="cat_bar"><h3 class="catbg">', bsw_e($txt['bsw_settings']), '</h3></div><div class="roundframe">';
    if (!empty($context['bsw_saved']))
        echo '<div class="infobox">', bsw_e($txt['bsw_settings_saved']), '</div>';
    if (isset($context['bsw_purged']))
        echo '<div class="infobox">', bsw_e(sprintf($txt['bsw_purged'], (int) $context['bsw_purged'])), '</div>';
    echo '<form action="', $scripturl, '?action=admin;area=modsettings;sa=bswiki" method="post"><dl class="settings">',
        '<dt>', bsw_e($txt['bsw_enable_setting']), '</dt><dd><input type="checkbox" name="bsw_enabled" value="1"', $s['enabled'] ? ' checked' : '', '></dd>';
    foreach (array('bsw_creators' => array('creator_groups', 'bsw_creator_groups', 'bsw_creator_desc'), 'bsw_editors' => array('editor_groups', 'bsw_editor_groups', 'bsw_editor_desc')) as $field => $info)
    {
        $chosen = array_map('intval', explode(',', $s[$info[0]]));
        echo '<dt>', bsw_e($txt[$info[1]]), '<br><span class="smalltext">', bsw_e($txt[$info[2]]), '</span></dt><dd class="bswiki-checks">';
        foreach ($context['bsw_groups'] as $g)
            if ((int) $g['id_group'] !== 1)
                echo '<label><input type="checkbox" name="', $field, '[]" value="', (int) $g['id_group'], '"', in_array((int) $g['id_group'], $chosen, true) ? ' checked' : '', '> ', bsw_e($g['group_name']), '</label>';
        echo '</dd>';
    }
    echo '<dt>', bsw_e($txt['bsw_notify_setting']), '</dt><dd><select name="bsw_notify">';
    foreach (array(0, 1, 2, 3) as $n)
        echo '<option value="', $n, '"', $s['notify'] === $n ? ' selected' : '', '>', bsw_e($txt['bsw_notify_' . $n]), '</option>';
    echo '</select><br><span class="smalltext">', bsw_e($txt['bsw_notify_help']), '</span></dd>',
        '<dt>', bsw_e($txt['bsw_autowatch_setting']), '<br><span class="smalltext">', bsw_e($txt['bsw_autowatch_help']), '</span></dt><dd><input type="checkbox" name="bsw_autowatch" value="1"', $s['autowatch'] ? ' checked' : '', '></dd>',
        '<dt>', bsw_e($txt['bsw_keep_setting']), '<br><span class="smalltext">', bsw_e($txt['bsw_keep_help']), '</span></dt><dd><input type="number" name="bsw_keep" min="0" max="10000" value="', (int) $s['keep'], '"></dd>',
        '</dl>';
    template_bswiki_session();
    echo '<p class="righttext"><button type="submit" name="bsw_save" value="1" class="button active">', bsw_e($txt['bsw_save_settings']), '</button></p></form>',
        '<form action="', $scripturl, '?action=admin;area=modsettings;sa=bswiki" method="post"><p>', bsw_e($txt['bsw_purge_help']), '</p>';
    template_bswiki_session();
    echo '<button type="submit" name="bsw_purge" value="1" class="button">', bsw_e($txt['bsw_purge']), '</button> <a class="button" href="', $scripturl, '?action=bswiki;sa=index">', bsw_e($txt['bsw_all_wikis']), '</a></form></div>';
}

/** Side-by-side diff rows from BSW_diff(): equal|del|ins|change|fold|big. */
function template_bswiki_diff($diff, $leftLabel, $rightLabel)
{
    global $txt;
    if ($diff && $diff[0][0] === 'big')
    {
        echo '<p class="noticebox">', bsw_e($txt['bsw_diff_big']), '</p><div class="bswiki-grid"><pre class="bswiki-source">', bsw_e($diff[0][1]), '</pre><pre class="bswiki-source">', bsw_e($diff[0][2]), '</pre></div>';
        return;
    }
    $changed = false;
    foreach ($diff as $row)
        if ($row[0] !== 'equal' && $row[0] !== 'fold') $changed = true;
    if (!$changed)
    {
        echo '<p class="information">', bsw_e($txt['bsw_no_changes']), '</p>';
        return;
    }
    echo '<table class="bswiki-diff"><thead><tr><th>', bsw_e($leftLabel), '</th><th>', bsw_e($rightLabel), '</th></tr></thead><tbody>';
    $cls = array('equal' => array('', ''), 'del' => array('del', ''), 'ins' => array('', 'ins'), 'change' => array('del', 'ins'));
    foreach ($diff as $row)
    {
        if ($row[0] === 'fold')
            echo '<tr class="bswiki-fold"><td colspan="2">', bsw_e(sprintf($txt['bsw_folded'], (int) $row[1])), '</td></tr>';
        else
            echo '<tr><td class="', $cls[$row[0]][0], '">', $row[1], '</td><td class="', $cls[$row[0]][1], '">', $row[2], '</td></tr>';
    }
    echo '</tbody></table>';
}

function template_bswiki_editor()
{
    global $context, $txt;
    $p = $context['bsw_post'];
    $draft = $context['bsw_draft'] ?? null;
    echo '<div class="cat_bar"><h3 class="catbg">', bsw_e($txt['bsw_edit_heading']), bsw_e(un_htmlspecialchars($p['subject'])), '</h3></div><div class="roundframe">';
    if (!empty($context['bsw_conflict']))
    {
        $c = $context['bsw_conflict'];
        echo '<div class="errorbox">', bsw_e(sprintf($txt['bsw_conflict'], (int) $c['from'], (int) $c['to'])), '</div>';
        if ($c['diff'] !== null)
        {
            echo '<details class="bswiki-conflict" open><summary>', bsw_e($txt['bsw_conflict_changes']), '</summary>';
            template_bswiki_diff($c['diff'], $txt['bsw_version'] . ' ' . (int) $c['from'], $txt['bsw_version'] . ' ' . (int) $c['to']);
            echo '</details>';
        }
    }
    if (!empty($context['bsw_preview_html']))
        echo '<div class="title_bar"><h4 class="titlebg">', bsw_e($txt['bsw_preview']), '</h4></div><div class="windowbg bswiki-preview inner">', $context['bsw_preview_html'], '</div>';
    echo '<form method="post" action="', bsw_e($context['bsw_base']), ';sa=save"><p>', bsw_e($txt['bsw_editor_desc_text']), '</p>',
        '<p><label for="bsw_subject"><strong>', bsw_e($txt['bsw_subject']), '</strong></label></p>',
        '<input id="bsw_subject" name="subject" maxlength="100" class="bswiki-wide" required value="', bsw_e($draft['subject'] ?? un_htmlspecialchars($p['subject'])), '">',
        '<p><label for="bsw_body"><strong>', bsw_e($txt['bsw_content']), '</strong></label></p>',
        '<textarea id="bsw_body" name="message" rows="20" class="bswiki-wide" required>', bsw_e($draft ? $draft['message'] : BSW_editor_body($p['body'])), '</textarea>',
        '<p><label for="bsw_summary">', bsw_e($txt['bsw_summary']), '</label></p>',
        '<input id="bsw_summary" name="summary" maxlength="200" class="bswiki-wide" value="', bsw_e($draft['summary'] ?? ''), '" placeholder="', bsw_e($txt['bsw_summary_placeholder']), '">',
        '<input type="hidden" name="version" value="', (int) ($draft['version'] ?? $p['wiki_version']), '">';
    template_bswiki_session();
    echo '<p><button class="button active" type="submit">', bsw_e(!empty($context['bsw_conflict']) ? $txt['bsw_save_anyway'] : $txt['bsw_save_changes']), '</button> <button class="button" type="submit" name="preview" value="1">', bsw_e($txt['bsw_preview']), '</button> ',
        '<a class="button" href="', bsw_e($context['bsw_base']), ';sa=history">', bsw_e($txt['bsw_revision_history']), '</a></p></form></div>';
}

function template_bswiki_toggle()
{
    global $context, $txt;
    $on = empty($context['bsw_post']['wiki_enabled']);
    echo '<div class="cat_bar"><h3 class="catbg">', $on ? bsw_e($txt['bsw_enable_word']) : bsw_e($txt['bsw_disable_word']), bsw_e($txt['bsw_wiki_mode']), '</h3></div><div class="roundframe">',
        '<p>', $on ? bsw_e($txt['bsw_toggle_on']) : bsw_e($txt['bsw_toggle_off']), '</p><form method="post" action="', bsw_e($context['bsw_base']), ';sa=toggle">';
    template_bswiki_session();
    echo '<input type="hidden" name="expected_mode" value="', (int) $context['bsw_post']['wiki_enabled'], '"><input type="hidden" name="expected_version" value="', (int) $context['bsw_post']['wiki_version'], '">',
        '<button type="submit" class="button" name="bsw_confirm" value="1">', bsw_e($txt['bsw_confirm']), '</button></form></div>';
}

function template_bswiki_history()
{
    global $context, $txt;
    $mod = !empty($context['bsw_is_mod']);
    $url = bsw_e($context['bsw_base']);
    $current = (int) $context['bsw_post']['wiki_version'];
    $revs = $context['bsw_revisions'];
    echo '<div class="cat_bar"><h3 class="catbg">', bsw_e($txt['bsw_history_heading']), ': ', bsw_e(un_htmlspecialchars($context['bsw_post']['subject'])), '</h3></div><div class="roundframe"><p>', bsw_e($txt['bsw_history_desc']), '</p>';
    // Pick any two versions with the radio buttons and Compare; the template needs no JavaScript.
    echo '<form method="get" action="', bsw_e($GLOBALS['scripturl']), '" id="bswiki_compare_form">',
        '<input type="hidden" name="action" value="bswiki"><input type="hidden" name="topic" value="', (int) $context['bsw_post']['id_topic'], '.0">',
        '<input type="hidden" name="msg" value="', (int) $context['bsw_post']['id_msg'], '"><input type="hidden" name="sa" value="compare">',
        '<div class="pagesection"><div class="pagelinks">', $context['bsw_page_index'], '</div>', count($revs) > 1 ? '<button class="button bswiki-right" type="submit">' . bsw_e($txt['bsw_compare_selected']) . '</button>' : '', '</div>',
        '<table class="table_grid bswiki-table"><thead><tr class="title_bar"><th class="bswiki-pick">', bsw_e($txt['bsw_old']), '</th><th class="bswiki-pick">', bsw_e($txt['bsw_new']), '</th><th>', bsw_e($txt['bsw_version']), '</th><th>', bsw_e($txt['bsw_editor']), '</th><th>', bsw_e($txt['bsw_when']), '</th><th>', bsw_e($txt['bsw_summary_col']), '</th><th>', bsw_e($txt['bsw_actions']), '</th></tr></thead><tbody>';
    $forms = '';
    foreach ($revs as $i => $r)
    {
        $hidden = !empty($r['hidden']);
        $v = (int) $r['version'];
        $older = $revs[$i + 1] ?? ($i === count($revs) - 1 ? $context['bsw_next_older'] : null);
        $pickable = !$hidden || $mod;
        echo '<tr class="windowbg', $hidden ? ' bswiki-hidden' : '', $v === $current ? ' bswiki-current' : '', '">',
            '<td class="bswiki-pick">', $pickable ? '<input type="radio" name="old" value="' . $v . '"' . ($i === 1 ? ' checked' : '') . ' aria-label="' . bsw_e($txt['bsw_old'] . ' ' . $v) . '">' : '', '</td>',
            '<td class="bswiki-pick">', $pickable ? '<input type="radio" name="new" value="' . $v . '"' . ($i === 0 ? ' checked' : '') . ' aria-label="' . bsw_e($txt['bsw_new'] . ' ' . $v) . '">' : '', '</td>',
            '<td>', $v, $v === $current ? ' <span class="bswiki-tag">' . bsw_e($txt['bsw_current']) . '</span>' : '', '</td><td>', bsw_e($r['editor_name'] ? un_htmlspecialchars($r['editor_name']) : $txt['bsw_deleted_member']), '</td>',
            '<td>', timeformat((int) $r['created_at']), '</td><td>', $hidden && !$mod ? '<em>' . bsw_e($txt['bsw_hidden_note']) . '</em>' : bsw_e($r['edit_summary']) . ($hidden ? ' <em>(' . bsw_e($txt['bsw_hidden_note']) . ')</em>' : ''), '</td><td>';
        $links = array();
        if ($pickable)
        {
            $links[] = '<a href="' . $url . ';sa=view;revision=' . $v . '">' . bsw_e($txt['bsw_view']) . '</a>';
            if ($older && (empty($older['hidden']) || $mod))
                $links[] = '<a href="' . $url . ';sa=compare;old=' . (int) $older['version'] . ';new=' . $v . '">' . bsw_e($txt['bsw_changes']) . '</a>';
            if (!empty($context['bsw_can_restore']) && $v !== $current)
                $links[] = '<a href="' . $url . ';sa=restore;revision=' . $v . '">' . bsw_e($txt['bsw_restore']) . '</a>';
        }
        echo $links ? implode(' | ', $links) : bsw_e($txt['bsw_view_only']);
        // Hide/unhide buttons point at forms outside this GET form (HTML can't nest forms).
        if ($mod && $v !== $current)
        {
            echo ' | <button type="submit" class="button" form="bswiki_hide_', $v, '">', bsw_e($hidden ? $txt['bsw_unhide'] : $txt['bsw_hide']), '</button>';
            $forms .= '<form id="bswiki_hide_' . $v . '" method="post" action="' . $url . ';sa=hide"><input type="hidden" name="revision" value="' . $v . '">'
                . '<input type="hidden" name="' . bsw_e($context['session_var']) . '" value="' . bsw_e($context['session_id']) . '"></form>';
        }
        echo '</td></tr>';
    }
    if (empty($revs)) echo '<tr class="windowbg"><td colspan="7">', bsw_e($txt['bsw_no_revisions']), '</td></tr>';
    echo '</tbody></table><div class="pagesection"><div class="pagelinks">', $context['bsw_page_index'], '</div><span class="bswiki-right smalltext">', bsw_e(sprintf($txt['bsw_total_revisions'], (int) $context['bsw_total'])), '</span></div></form>', $forms, '</div>';
}

function template_bswiki_compare()
{
    global $context, $txt;
    list($old, $new) = $context['bsw_compare'];
    echo '<div class="cat_bar"><h3 class="catbg">', bsw_e($txt['bsw_compare_heading']), (int) $old['version'], bsw_e($txt['bsw_and']), (int) $new['version'], '</h3></div>',
        '<div class="roundframe"><p>', bsw_e($txt['bsw_compare_desc']), '</p>';
    if ($old['subject'] !== $new['subject'])
        echo '<p><strong>', bsw_e($txt['bsw_subject']), ':</strong> <del>', bsw_e(un_htmlspecialchars($old['subject'])), '</del> &rarr; <ins>', bsw_e(un_htmlspecialchars($new['subject'])), '</ins></p>';
    template_bswiki_diff($context['bsw_diff'], $txt['bsw_version'] . ' ' . (int) $old['version'], $txt['bsw_version'] . ' ' . (int) $new['version']);
    echo '<p><a class="button" href="', bsw_e($context['bsw_base']), ';sa=history">', bsw_e($txt['bsw_revision_history']), '</a></p>';
    echo '</div>';
}

function template_bswiki_restore()
{
    global $context, $txt;
    echo '<div class="cat_bar"><h3 class="catbg">', bsw_e($txt['bsw_restore_heading']), (int) $context['bsw_revision']['version'], '</h3></div>',
        '<div class="roundframe"><p>', bsw_e($txt['bsw_restore_desc']), '</p><form method="post" action="', bsw_e($context['bsw_base']), ';sa=restore;revision=', (int) $context['bsw_revision']['version'], '">';
    template_bswiki_session();
    echo '<input type="hidden" name="expected_version" value="', (int) $context['bsw_post']['wiki_version'], '"><button type="submit" class="button" name="bsw_confirm" value="1">', bsw_e($txt['bsw_restore_button']), '</button></form></div>';
}

function template_bswiki_index()
{
    global $context, $txt, $scripturl;
    $recent = $context['bsw_tab'] === 'recent';
    echo '<div class="cat_bar"><h3 class="catbg">', bsw_e($context['page_title']), '</h3></div><div class="bswiki-tabs">',
        '<a class="button', $recent ? '' : ' active', '" href="', $scripturl, '?action=bswiki;sa=index">', bsw_e($txt['bsw_all_wikis']), '</a>',
        '<a class="button', $recent ? ' active' : '', '" href="', $scripturl, '?action=bswiki;sa=recent">', bsw_e($txt['bsw_recent']), '</a></div>';
    if (!$context['bsw_rows'])
        echo '<p class="windowbg">', bsw_e($txt['bsw_no_wikis']), '</p>';
    else
    {
        echo '<table class="table_grid bswiki-table"><thead><tr class="title_bar"><th>', bsw_e($txt['bsw_subject']), '</th><th>', bsw_e($txt['bsw_board']), '</th><th>', bsw_e($txt['bsw_version']), '</th><th>', bsw_e($txt['bsw_editor']), '</th><th>', bsw_e($txt['bsw_when']), '</th>', $recent ? '<th>' . bsw_e($txt['bsw_summary_col']) . '</th>' : '', '</tr></thead><tbody>';
        foreach ($context['bsw_rows'] as $r)
        {
            $link = $scripturl . '?topic=' . (int) $r['id_topic'] . '.0;msg' . (int) $r['id_msg'] . '#msg' . (int) $r['id_msg'];
            echo '<tr class="windowbg"><td><a href="', bsw_e($link), '">', bsw_e(un_htmlspecialchars($r['subject'])), '</a></td><td><a href="', $scripturl, '?board=', (int) $r['id_board'], '.0">', bsw_e(un_htmlspecialchars($r['board_name'])), '</a></td>',
                '<td>', $recent ? '<a href="' . bsw_e($scripturl . '?action=bswiki;topic=' . (int) $r['id_topic'] . '.0;msg=' . (int) $r['id_msg'] . ';sa=history') . '">' . (int) $r['version'] . '</a>' : (int) $r['version'], '</td>',
                '<td>', bsw_e($r['editor_name'] !== null ? un_htmlspecialchars($r['editor_name']) : $txt['bsw_deleted_member']), '</td><td>', timeformat((int) $r['updated_at']), '</td>';
            if ($recent)
                echo '<td>', !empty($r['hidden']) ? '<em>' . bsw_e($txt['bsw_hidden_note']) . '</em>' : bsw_e($r['edit_summary']), '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
    $sa = $recent ? 'recent' : 'index';
    echo '<div class="bswiki-pages">';
    if ($context['bsw_start']) echo '<a class="button" href="', $scripturl, '?action=bswiki;sa=', $sa, ';start=', max(0, $context['bsw_start'] - 30), '">', bsw_e($txt['bsw_newer']), '</a>';
    if ($context['bsw_has_more']) echo '<a class="button" href="', $scripturl, '?action=bswiki;sa=', $sa, ';start=', $context['bsw_start'] + 30, '">', bsw_e($txt['bsw_older']), '</a>';
    echo '</div>';
}

function template_bswiki_view()
{
    global $context, $txt;
    $r = $context['bsw_revision'];
    $url = bsw_e($context['bsw_base']);
    echo '<div class="cat_bar"><h3 class="catbg">', bsw_e(sprintf($txt['bsw_view_heading'], (int) $r['version'])), '</h3></div><div class="roundframe">',
        '<p class="information">', bsw_e(sprintf($txt['bsw_view_desc'], (int) $r['version'], $r['editor_name'] !== null ? un_htmlspecialchars($r['editor_name']) : $txt['bsw_deleted_member'])), ' ', timeformat((int) $r['created_at']),
        !empty($r['hidden']) ? ' <em>(' . bsw_e($txt['bsw_hidden_note']) . ')</em>' : '', '</p>',
        '<div class="windowbg bswiki-preview"><h4 class="bswiki-view-subject">', bsw_e(un_htmlspecialchars($context['bsw_view_subject'])), '</h4><div class="inner">', $context['bsw_view_html'], '</div></div><p>',
        '<a class="button" href="', $url, ';sa=history">', bsw_e($txt['bsw_revision_history']), '</a> ';
    if (!empty($context['bsw_can_restore']))
        echo '<a class="button" href="', $url, ';sa=restore;revision=', (int) $r['version'], '">', bsw_e($txt['bsw_restore']), '</a>';
    echo '</p></div>';
}
