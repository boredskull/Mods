<?php
/** Wiki Posts 1.2.0 templates. Styling: css/bswiki.css. ISC Licence. */
if (!defined('SMF')) die('No direct access');

function bsw_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

function template_bswiki_session()
{
    global $context;
    echo '<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">';
}

function template_bswiki_head($title)
{
    echo '<div class="cat_bar"><h3 class="catbg">', $title, '</h3></div>';
}

/** Back to the post, and between the pages about one wiki. */
function template_bswiki_nav($now = '')
{
    global $context, $txt, $scripturl;
    $p = $context['bsw_post'];
    echo '<div class="bswiki-bar"><a class="button" href="', $scripturl, '?topic=', (int) $p['id_topic'], '.msg', (int) $p['id_msg'], '#msg', (int) $p['id_msg'], '">', $txt['bsw_back'], '</a>';
    if (!empty($p['wiki_enabled']))
        foreach (array('history' => 'bsw_revision_history', 'contributors' => 'bsw_contributors') as $sa => $label)
            echo '<a class="button', $sa === $now ? ' active' : '', '" href="', $context['bsw_base'], ';sa=', $sa, '">', $txt[$label], '</a>';
    if ($now !== '' && BSW_can_edit($p))
        echo '<a class="button" href="', $context['bsw_base'], ';sa=edit">', $txt['bsw_edit'], '</a>';
    echo '</div>';
}

function template_bswiki_admin()
{
    global $context, $scripturl, $txt;
    $s = $context['bsw_settings'];
    $url = $scripturl . '?action=admin;area=modsettings;sa=bswiki';
    $check = function ($name, $on, $help = '') use ($txt) {
        echo '<dt><label for="bsw_', $name, '">', $txt['bsw_' . $name . '_setting'] ?? $txt['bsw_enable_setting'], '</label>', $help !== '' ? '<br><span class="smalltext">' . $txt[$help] . '</span>' : '',
            '</dt><dd><input type="checkbox" id="bsw_', $name, '" name="bsw_', $name, '" value="1"', $on ? ' checked' : '', '></dd>';
    };
    template_bswiki_head($txt['bsw_settings']);
    echo '<div class="roundframe">';
    if (!empty($context['bsw_saved']))
        echo '<div class="infobox">', $txt['bsw_settings_saved'], '</div>';
    if (isset($context['bsw_purged']))
        echo '<div class="infobox">', BSW_count($context['bsw_purged'], 'purged'), '</div>';
    echo '<form action="', $url, '" method="post"><dl class="settings">';
    $check('enabled', $s['enabled']);
    foreach (array('bsw_creators' => array('creator_groups', 'bsw_creator_groups', 'bsw_creator_desc'), 'bsw_editors' => array('editor_groups', 'bsw_editor_groups', 'bsw_editor_desc')) as $field => $info)
    {
        $chosen = array_map('intval', explode(',', $s[$info[0]]));
        echo '<dt>', $txt[$info[1]], '<br><span class="smalltext">', $txt[$info[2]], '</span></dt><dd class="bswiki-checks">';
        $counted = false;
        foreach ($context['bsw_groups'] as $g)
        {
            if ((int) $g['id_group'] === 1) continue;
            if (!$counted && (int) $g['min_posts'] !== -1)
            {
                $counted = true;
                echo '<p class="smalltext">', $txt['bsw_post_groups'], ':</p>';
            }
            // Group names are kept escaped.
            echo '<label><input type="checkbox" name="', $field, '[]" value="', (int) $g['id_group'], '"', in_array((int) $g['id_group'], $chosen, true) ? ' checked' : '', '> ', $g['group_name'], '</label>';
        }
        echo '</dd>';
    }
    echo '<dt>', $txt['bsw_boards_setting'], '<br><span class="smalltext">', $txt['bsw_boards_help'], '</span></dt><dd class="bswiki-checks"><details', $s['boards'] ? ' open' : '', '><summary>', $txt['bsw_boards_some'], '</summary>';
    foreach ($context['bsw_boards'] as $cat)
    {
        echo '<p class="smalltext">', $cat['name'], '</p>';
        foreach ($cat['boards'] as $b)
            echo '<label><input type="checkbox" name="bsw_boards[]" value="', (int) $b['id'], '"', in_array((int) $b['id'], $s['boards'], true) ? ' checked' : '', '> ', $b['name'], '</label>';
    }
    echo '</details></dd>',
        '<dt><label for="bsw_notify">', $txt['bsw_notify_setting'], '</label><br><span class="smalltext">', $txt['bsw_notify_help'], '</span></dt><dd><select id="bsw_notify" name="bsw_notify">';
    foreach (array(0, 1, 2, 3) as $n)
        echo '<option value="', $n, '"', $s['notify'] === $n ? ' selected' : '', '>', $txt['bsw_notify_' . $n], '</option>';
    echo '</select></dd>';
    $check('autowatch', $s['autowatch'], 'bsw_autowatch_help');
    $check('minor', $s['minor'], 'bsw_minor_help');
    $check('badge', $s['badge'], 'bsw_badge_help');
    echo '<dt><label for="bsw_keep">', $txt['bsw_keep_setting'], '</label><br><span class="smalltext">', $txt['bsw_keep_help'], '</span></dt><dd><input type="number" id="bsw_keep" name="bsw_keep" min="0" max="10000" value="', (int) $s['keep'], '"></dd></dl>';
    template_bswiki_session();
    echo '<div class="bswiki-bar"><button type="submit" name="bsw_save" value="1" class="button active bswiki-end">', $txt['bsw_save_settings'], '</button></div></form><hr>',
        '<p>', sprintf($txt['bsw_totals'], comma_format((int) $context['bsw_totals'][0]), comma_format((int) $context['bsw_totals'][1])), ' ', $txt['bsw_purge_help'], '</p>',
        '<form action="', $url, '" method="post"><div class="bswiki-bar">';
    template_bswiki_session();
    echo '<button type="submit" name="bsw_purge" value="1" class="button">', $txt['bsw_purge'], '</button><a class="button" href="', $scripturl, '?action=bswiki;sa=index">', $txt['bsw_all_wikis'], '</a></div></form></div>';
}

/** Side-by-side diff rows from BSW_diff(): equal|del|ins|change|fold|big. */
function template_bswiki_diff($diff, $leftLabel, $rightLabel)
{
    global $txt;
    if ($diff && $diff[0][0] === 'big')
    {
        echo '<p class="noticebox">', $txt['bsw_diff_big'], '</p><div class="bswiki-grid"><pre class="bswiki-source">', bsw_e($diff[0][1]), '</pre><pre class="bswiki-source">', bsw_e($diff[0][2]), '</pre></div>';
        return;
    }
    $changed = false;
    foreach ($diff as $row)
        if ($row[0] !== 'equal' && $row[0] !== 'fold') $changed = true;
    if (!$changed)
    {
        echo '<p class="information">', $txt['bsw_no_changes'], '</p>';
        return;
    }
    echo '<table class="bswiki-diff"><thead><tr><th>', $leftLabel, '</th><th>', $rightLabel, '</th></tr></thead><tbody>';
    $cls = array('equal' => array('same', 'same'), 'del' => array('del', ''), 'ins' => array('', 'ins'), 'change' => array('del', 'ins'));
    foreach ($diff as $row)
    {
        if ($row[0] === 'fold')
            echo '<tr class="bswiki-fold"><td colspan="2">', BSW_count($row[1], 'folded'), '</td></tr>';
        else
            echo '<tr><td class="', $cls[$row[0]][0], '">', $row[1], '</td><td class="', $cls[$row[0]][1], '">', $row[2], '</td></tr>';
    }
    echo '</tbody></table>';
}

function template_bswiki_editor()
{
    global $context, $txt;
    $p = $context['bsw_post'];
    $draft = $context['bsw_draft'] ?? array();
    template_bswiki_head($txt['bsw_edit_heading'] . $p['subject']);
    echo '<div class="roundframe">';
    if (!empty($context['bsw_also_editing']))
        echo '<div class="noticebox" role="status">', sprintf($txt[$context['bsw_also_editing']['minutes'] === 1 ? 'bsw_also_editing_1' : 'bsw_also_editing'], $context['bsw_also_editing']['name'], $context['bsw_also_editing']['minutes']), '</div>';
    if (!empty($context['bsw_conflict']))
    {
        $c = $context['bsw_conflict'];
        echo '<div class="errorbox" role="alert">', sprintf($txt['bsw_conflict'], (int) $c['from'], (int) $c['to']), '</div>';
        if ($c['diff'] !== null)
        {
            echo '<details class="bswiki-conflict" open><summary><strong>', $txt['bsw_conflict_changes'], '</strong></summary>';
            template_bswiki_diff($c['diff'], $txt['bsw_version'] . ' ' . (int) $c['from'], $txt['bsw_version'] . ' ' . (int) $c['to']);
            echo '</details>';
        }
    }
    if (!empty($context['bsw_preview_html']))
        echo '<div class="title_bar"><h4 class="titlebg">', $txt['bsw_preview'], '</h4></div><div class="windowbg bswiki-preview"><div class="inner">', $context['bsw_preview_html'], '</div></div>';
    echo '<form method="post" id="bswiki_form" name="bswiki_form" action="', $context['bsw_base'], ';sa=save" onsubmit="submitonce(this);">',
        '<p class="smalltext">', $txt['bsw_editor_desc_text'], '</p>',
        '<div class="bswiki-field"><label for="bsw_subject">', $txt['bsw_subject'], '</label><input type="text" id="bsw_subject" name="subject" maxlength="100" class="bswiki-wide" required value="', isset($draft['subject']) ? bsw_e($draft['subject']) : $p['subject'], '"></div>',
        '<div class="bswiki-field"><div id="bbcBox_message"></div><div id="smileyBox_message"></div>';
    template_control_richedit('message', 'smileyBox_message', 'bbcBox_message');
    echo '</div><div class="bswiki-field"><label for="bsw_summary">', $txt['bsw_summary'], '</label>',
        '<input type="text" id="bsw_summary" name="summary" maxlength="200" class="bswiki-wide" value="', BSW_show($draft['summary'] ?? ''), '" placeholder="', $txt['bsw_summary_placeholder'], '"></div>';
    if (!empty($context['bsw_can_minor']))
        echo '<div class="bswiki-field"><label><input type="checkbox" name="minor" value="1"', !empty($draft['minor']) ? ' checked' : '', '> ', $txt['bsw_minor'], '</label></div>';
    echo '<input type="hidden" name="version" value="', (int) ($draft['version'] ?? $p['wiki_version']), '">';
    template_bswiki_session();
    echo '<div class="bswiki-bar"><button class="button active" type="submit" accesskey="s">', !empty($context['bsw_conflict']) ? $txt['bsw_save_anyway'] : $txt['bsw_save_changes'], '</button>',
        '<button class="button" type="submit" name="preview" value="1" accesskey="p">', $txt['bsw_preview'], '</button></div></form></div>';
    template_bswiki_nav();
}

function template_bswiki_toggle()
{
    global $context, $txt;
    $on = empty($context['bsw_post']['wiki_enabled']);
    template_bswiki_head($txt[$on ? 'bsw_enable_word' : 'bsw_disable_word'] . $txt['bsw_wiki_mode']);
    echo '<div class="roundframe"><p>', $txt[$on ? 'bsw_toggle_on' : 'bsw_toggle_off'], '</p><form method="post" action="', $context['bsw_base'], ';sa=toggle">';
    template_bswiki_session();
    echo '<input type="hidden" name="expected_mode" value="', (int) $context['bsw_post']['wiki_enabled'], '"><input type="hidden" name="expected_version" value="', (int) $context['bsw_post']['wiki_version'], '">',
        '<div class="bswiki-bar"><button type="submit" class="button active" name="bsw_confirm" value="1">', $txt['bsw_confirm'], '</button></div></form></div>';
    template_bswiki_nav();
}

function template_bswiki_history()
{
    global $context, $txt, $scripturl;
    $mod = !empty($context['bsw_is_mod']);
    $url = $context['bsw_base'];
    $current = (int) $context['bsw_post']['wiki_version'];
    $revs = $context['bsw_revisions'];
    template_bswiki_head($txt['bsw_history_heading'] . ': ' . $context['bsw_post']['subject']);
    template_bswiki_nav('history');
    echo '<div class="roundframe"><p>', $txt['bsw_history_desc'], '</p>';
    // Pick any two versions with the radio buttons and Compare; no JavaScript needed.
    echo '<form method="get" action="', $scripturl, '" id="bswiki_compare_form">',
        '<input type="hidden" name="action" value="bswiki"><input type="hidden" name="topic" value="', (int) $context['bsw_post']['id_topic'], '.0">',
        '<input type="hidden" name="msg" value="', (int) $context['bsw_post']['id_msg'], '"><input type="hidden" name="sa" value="compare">',
        '<div class="bswiki-bar">', $context['bsw_page_index'] !== '' ? '<div class="pagelinks">' . $context['bsw_page_index'] . '</div>' : '', '<span>', BSW_count($context['bsw_total'], 'total_revisions'), '</span>',
        count($revs) > 1 ? '<button class="button bswiki-end" type="submit">' . $txt['bsw_compare_selected'] . '</button>' : '', '</div>',
        '<table class="table_grid bswiki-table"><thead><tr class="title_bar"><th class="bswiki-pick">', $txt['bsw_old'], '</th><th class="bswiki-pick">', $txt['bsw_new'], '</th><th>', $txt['bsw_version'], '</th><th>', $txt['bsw_editor'], '</th><th>', $txt['bsw_when'], '</th><th>', $txt['bsw_summary_col'], '</th><th>', $txt['bsw_actions'], '</th></tr></thead><tbody>';
    $forms = '';
    foreach ($revs as $i => $r)
    {
        $hidden = !empty($r['hidden']);
        $v = (int) $r['version'];
        $older = $revs[$i + 1] ?? ($i === count($revs) - 1 ? $context['bsw_next_older'] : null);
        $pickable = !$hidden || $mod;
        echo '<tr class="windowbg', $hidden ? ' bswiki-hidden' : '', '">',
            '<td class="bswiki-pick" data-label="', $txt['bsw_old'], '">', $pickable ? '<input type="radio" name="old" value="' . $v . '"' . ($i === 1 ? ' checked' : '') . ' aria-label="' . $txt['bsw_old'] . ' ' . $v . '">' : '', '</td>',
            '<td class="bswiki-pick" data-label="', $txt['bsw_new'], '">', $pickable ? '<input type="radio" name="new" value="' . $v . '"' . ($i === 0 ? ' checked' : '') . ' aria-label="' . $txt['bsw_new'] . ' ' . $v . '">' : '', '</td>',
            '<td data-label="', $txt['bsw_version'], '"><strong>', $v, '</strong>', $v === $current ? ' <span class="bswiki-tag">' . $txt['bsw_current'] . '</span>' : '', '</td><td data-label="', $txt['bsw_editor'], '">', BSW_editor_name($r), '</td>',
            '<td data-label="', $txt['bsw_when'], '">', timeformat((int) $r['created_at']), '</td><td class="bswiki-sum">', !empty($r['minor']) ? '<span class="bswiki-tag">' . $txt['bsw_minor_tag'] . '</span> ' : '',
            $hidden && !$mod ? $txt['bsw_hidden_note'] : BSW_show($r['edit_summary']) . ($hidden ? ' (' . $txt['bsw_hidden_note'] . ')' : ''), '</td><td><div class="bswiki-do">';
        if ($pickable)
        {
            echo '<a href="', $url, ';sa=view;revision=', $v, '">', $txt['bsw_view'], '</a>';
            if ($older && (empty($older['hidden']) || $mod))
                echo '<a href="', $url, ';sa=compare;old=', (int) $older['version'], ';new=', $v, '">', $txt['bsw_changes'], '</a>';
            if (!empty($context['bsw_can_restore']) && $v !== $current)
                echo '<a href="', $url, ';sa=restore;revision=', $v, '">', $txt['bsw_restore'], '</a>';
        }
        // Hide/unhide buttons point at forms outside this GET form (HTML can't nest forms).
        if ($mod && $v !== $current)
        {
            echo '<button type="submit" class="bswiki-link" form="bswiki_hide_', $v, '">', $txt[$hidden ? 'bsw_unhide' : 'bsw_hide'], '</button>';
            $forms .= '<form id="bswiki_hide_' . $v . '" method="post" action="' . $url . ';sa=hide"><input type="hidden" name="revision" value="' . $v . '">'
                . '<input type="hidden" name="' . $context['session_var'] . '" value="' . $context['session_id'] . '"></form>';
        }
        echo '</div></td></tr>';
    }
    if (empty($revs)) echo '<tr class="windowbg"><td colspan="7">', $txt['bsw_no_revisions'], '</td></tr>';
    echo '</tbody></table>', $context['bsw_page_index'] !== '' ? '<div class="bswiki-bar"><div class="pagelinks">' . $context['bsw_page_index'] . '</div></div>' : '', '</form>', $forms, '</div>';
}

function template_bswiki_contributors()
{
    global $context, $txt, $scripturl;
    template_bswiki_head($txt['bsw_contributors_heading'] . $context['bsw_post']['subject']);
    template_bswiki_nav('contributors');
    echo '<table class="table_grid bswiki-table"><thead><tr class="title_bar"><th>', $txt['bsw_editor'], '</th><th>', $txt['bsw_edits'], '</th><th>', $txt['bsw_first_edit'], '</th><th>', $txt['bsw_last_edit'], '</th><th></th></tr></thead><tbody>';
    foreach ($context['bsw_contributors'] as $r)
        echo '<tr class="windowbg"><td>', $r['editor_name'] !== null ? '<a href="' . $scripturl . '?action=profile;u=' . (int) $r['id_editor'] . '"><strong>' . $r['editor_name'] . '</strong></a>' : $txt['bsw_deleted_member'], '</td>',
            '<td data-label="', $txt['bsw_edits'], '">', comma_format((int) $r['edits']), '</td><td data-label="', $txt['bsw_first_edit'], '">', timeformat((int) $r['first_at']), '</td><td data-label="', $txt['bsw_last_edit'], '">', timeformat((int) $r['last_at']), '</td>',
            '<td><a href="', $scripturl, '?action=bswiki;sa=recent;u=', (int) $r['id_editor'], '">', $txt['bsw_all_edits'], '</a></td></tr>';
    echo '</tbody></table>';
}

function template_bswiki_compare()
{
    global $context, $txt;
    list($old, $new) = $context['bsw_compare'];
    template_bswiki_head($txt['bsw_compare_heading'] . (int) $old['version'] . $txt['bsw_and'] . (int) $new['version']);
    echo '<div class="roundframe"><p>', $txt['bsw_compare_desc'], '</p>';
    if ($old['subject'] !== $new['subject'])
        echo '<p><strong>', $txt['bsw_subject'], ':</strong> <del>', $old['subject'], '</del> &rarr; <ins>', $new['subject'], '</ins></p>';
    $label = function ($r) use ($txt) { return $txt['bsw_version'] . ' ' . (int) $r['version'] . ', ' . BSW_editor_name($r); };
    template_bswiki_diff($context['bsw_diff'], $label($old), $label($new));
    echo '</div>';
    template_bswiki_nav();
}

function template_bswiki_restore()
{
    global $context, $txt;
    $v = (int) $context['bsw_revision']['version'];
    template_bswiki_head($txt['bsw_restore_heading'] . $v);
    echo '<div class="roundframe"><p>', $txt['bsw_restore_desc'], '</p><form method="post" action="', $context['bsw_base'], ';sa=restore;revision=', $v, '">';
    template_bswiki_session();
    echo '<input type="hidden" name="expected_version" value="', (int) $context['bsw_post']['wiki_version'], '"><div class="bswiki-bar"><button type="submit" class="button active" name="bsw_confirm" value="1">', $txt['bsw_restore_button'], '</button></div></form></div>';
    template_bswiki_nav();
}

function template_bswiki_index()
{
    global $context, $txt, $scripturl;
    $tab = $context['bsw_tab'];
    $recent = $tab === 'recent';
    template_bswiki_head($context['page_title']);
    echo '<div class="bswiki-bar">';
    foreach (array('index' => 'bsw_all_wikis', 'recent' => 'bsw_recent', 'watching' => 'bsw_watching') as $sa => $label)
        if ($sa !== 'watching' || !$context['user']['is_guest'])
            echo '<a class="button', $tab === $sa && !$context['bsw_member'] ? ' active' : '', '" href="', $scripturl, '?action=bswiki;sa=', $sa, '">', $txt[$label], '</a>';
    echo '<form method="get" action="', $scripturl, '" role="search"><input type="hidden" name="action" value="bswiki"><input type="hidden" name="sa" value="', $tab, '">',
        $context['bsw_member'] ? '<input type="hidden" name="u" value="' . (int) $context['bsw_member']['id_member'] . '">' : '',
        '<input type="search" name="find" maxlength="80" value="', bsw_e($context['bsw_find']), '" placeholder="', $txt['bsw_find'], '" aria-label="', $txt['bsw_find'], '"><button type="submit" class="button">', $txt['bsw_find_go'], '</button></form></div>';
    if (!$context['bsw_rows'])
        echo '<p class="windowbg">', $txt['bsw_no_wikis'], '</p>';
    else
    {
        echo '<table class="table_grid bswiki-table"><thead><tr class="title_bar"><th>', $txt['bsw_subject'], '</th><th>', $txt['bsw_board'], '</th><th class="bswiki-num">', $txt['bsw_version'], '</th>', $recent ? '' : '<th class="bswiki-num">' . $txt['bsw_contributors'] . '</th>', '<th>', $txt['bsw_editor'], '</th><th>', $txt['bsw_when'], '</th>', $recent ? '<th>' . $txt['bsw_summary_col'] . '</th>' : '', '</tr></thead><tbody>';
        foreach ($context['bsw_rows'] as $r)
        {
            $subject = $r['subject'];
            censorText($subject);
            $about = $scripturl . '?action=bswiki;topic=' . (int) $r['id_topic'] . '.0;msg=' . (int) $r['id_msg'];
            echo '<tr class="windowbg"><td class="bswiki-sum"><a href="', $scripturl, '?topic=', (int) $r['id_topic'], '.msg', (int) $r['id_msg'], '#msg', (int) $r['id_msg'], '"><strong>', $subject, '</strong></a>', !empty($r['protected']) ? ' 🔒' : '', '</td>',
                '<td data-label="', $txt['bsw_board'], '"><a href="', $scripturl, '?board=', (int) $r['id_board'], '.0">', $r['board_name'], '</a></td>',
                '<td data-label="', $txt['bsw_version'], '"><a href="', $about, ';sa=', $recent && (int) $r['version'] > 1 && empty($r['hidden']) ? 'compare;old=' . ((int) $r['version'] - 1) . ';new=' . (int) $r['version'] : 'history', '">', (int) $r['version'], '</a></td>';
            if (!$recent)
                echo '<td data-label="', $txt['bsw_contributors'], '"><a href="', $about, ';sa=contributors">', (int) $r['contributors'], '</a></td>';
            echo '<td data-label="', $txt['bsw_editor'], '">', (int) $r['id_editor'] && $r['editor_name'] !== null ? '<a href="' . $scripturl . '?action=bswiki;sa=recent;u=' . (int) $r['id_editor'] . '">' . $r['editor_name'] . '</a>' : BSW_editor_name($r), '</td>',
                '<td data-label="', $txt['bsw_when'], '">', timeformat((int) $r['updated_at']), '</td>';
            if ($recent)
                echo '<td class="bswiki-sum">', !empty($r['minor']) ? '<span class="bswiki-tag">' . $txt['bsw_minor_tag'] . '</span> ' : '', !empty($r['hidden']) ? '<em>' . $txt['bsw_hidden_note'] . '</em>' : BSW_show($r['edit_summary']), '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
    $url = $scripturl . '?action=bswiki;sa=' . $tab . ($context['bsw_member'] ? ';u=' . (int) $context['bsw_member']['id_member'] : '') . ($context['bsw_find'] !== '' ? ';find=' . rawurlencode($context['bsw_find']) : '') . ';start=';
    echo '<div class="bswiki-bar">';
    if ($context['bsw_start']) echo '<a class="button" href="', $url, max(0, $context['bsw_start'] - 30), '">', $txt['bsw_newer'], '</a>';
    if ($context['bsw_has_more']) echo '<a class="button bswiki-end" href="', $url, $context['bsw_start'] + 30, '">', $txt['bsw_older'], '</a>';
    echo '</div>';
}

function template_bswiki_view()
{
    global $context, $txt;
    $r = $context['bsw_revision'];
    template_bswiki_head(sprintf($txt['bsw_view_heading'], (int) $r['version']));
    echo '<div class="roundframe"><p class="information bswiki-about">', sprintf($txt['bsw_view_desc'], (int) $r['version'], BSW_editor_name($r)), ' ', timeformat((int) $r['created_at']),
        $r['edit_summary'] !== '' ? '<br>' . $txt['bsw_summary'] . ': ' . BSW_show($r['edit_summary']) : '', !empty($r['hidden']) ? ' <em>(' . $txt['bsw_hidden_note'] . ')</em>' : '', '</p>',
        '<div class="windowbg bswiki-preview"><h4 class="bswiki-view-subject">', $context['bsw_view_subject'], '</h4><div class="inner">', $context['bsw_view_html'], '</div></div>';
    if (!empty($context['bsw_can_restore']))
        echo '<div class="bswiki-bar"><a class="button active" href="', $context['bsw_base'], ';sa=restore;revision=', (int) $r['version'], '">', $txt['bsw_restore'], '</a></div>';
    echo '</div>';
    template_bswiki_nav();
}
