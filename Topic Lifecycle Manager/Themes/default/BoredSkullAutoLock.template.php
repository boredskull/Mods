<?php
/** BoredSkull Topic Lifecycle Manager templates. ISC License. */
if (!defined('SMF')) die('No direct access');

function template_bsal_styles()
{
    echo '
    <style>
        .bsal_stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px; margin: 0 0 8px; }
        .bsal_stat { margin: 0 !important; padding: 12px 14px !important; border-radius: 6px; }
        .bsal_stat .bsal_num { display: block; font-size: 1.7em; font-weight: bold; line-height: 1.2; }
        .bsal_stat .bsal_lbl { display: block; opacity: .75; font-size: .9em; }
        .bsal_badge { display: inline-block; padding: 2px 10px; border-radius: 12px; font-weight: bold; color: #fff; font-size: 1.1em; }
        .bsal_badge.off { background: #7a7a7a; }
        .bsal_badge.dry { background: #d98b00; }
        .bsal_badge.live { background: #2e8b3d; }
        .bsal_stat .bsal_badge { font-size: .7em; }
        .bsal_howto summary { cursor: pointer; font-weight: bold; }
        .bsal_howto ol { margin: 8px 0 0 20px; line-height: 1.7; }
        .bsal_table { width: 100%; }
        .bsal_table td, .bsal_table th { padding: 6px 8px; vertical-align: middle; }
        .bsal_table .bsal_chk { width: 32px; text-align: center; }
        .bsal_muted { opacity: .7; }
        .bsal_yes { color: #2e8b3d; font-weight: bold; }
        .bsal_late { color: #b13a2e; font-weight: bold; }
        .bsal_bar { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; justify-content: flex-end; padding: 8px 0; }
        .bsal_bar .bsal_hint { flex: 1 1 260px; font-size: .9em; opacity: .8; }
        .bsal_section { margin-top: 12px; }
        .bsal_modes label { display: block; padding: 8px 10px; margin: 4px 0; border: 1px solid rgba(0,0,0,.12); border-radius: 6px; cursor: pointer; }
        .bsal_modes label span.smalltext { display: block; margin: 2px 0 0 22px; }
        .bsal_groups { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 4px 12px; }
        .bsal_cat td { font-weight: bold; }
        .bsal_board_off { opacity: .55; }
        .bsal_board_off:hover, .bsal_board_off:focus-within { opacity: 1; }
        .bsal_days_in { width: 7em; }
    </style>';
}

function template_bsal_notices()
{
    global $context, $txt;
    if (!empty($context['bsal_notice'])) {
        echo '<div class="infobox">', $context['bsal_notice'], '</div>';
    }
}

/** Header checkbox that ticks every checkbox in its table body. */
function template_bsal_select_all()
{
    global $txt;
    return '<input type="checkbox" title="' . $txt['bsal_select_all'] . '" aria-label="' . $txt['bsal_select_all'] . '" onclick="var t=this.closest(\'table\');t.querySelectorAll(\'tbody input[type=checkbox]\').forEach(function(c){c.checked=this.checked;},this);">';
}

function template_bsal_dashboard()
{
    global $context, $scripturl, $txt;
    $settings_url = $scripturl . '?action=admin;area=topiclifecycle;sa=settings';
    $mode = $context['bsal_mode'];
    $names = $context['bsal_board_names'];

    template_bsal_styles();
    template_bsal_notices();

    // Status cards
    echo '
    <div class="bsal_stats">
        <div class="windowbg bsal_stat"><span class="bsal_lbl">', $txt['bsal_mode'], '</span><span class="bsal_num"><span class="bsal_badge ', $mode, '">', $txt['bsal_mode_' . $mode], '</span></span><span class="smalltext">', $txt['bsal_mode_' . $mode . '_desc'], '</span></div>
        <div class="windowbg bsal_stat"><span class="bsal_num">', count($context['bsal_due']), '</span><span class="bsal_lbl">', $txt['bsal_stat_due'], '</span></div>
        <div class="windowbg bsal_stat"><span class="bsal_num">', count($context['bsal_soon']), '</span><span class="bsal_lbl">', $txt['bsal_stat_soon'], '</span></div>
        <div class="windowbg bsal_stat"><span class="bsal_num">', $context['bsal_monitored'], '</span><span class="bsal_lbl">', $txt['bsal_stat_boards'], '</span></div>
        <div class="windowbg bsal_stat"><span class="bsal_num">', $context['bsal_history_total'], '</span><span class="bsal_lbl">', $txt['bsal_stat_history'], '</span></div>
    </div>';

    // Configuration problems
    if (!empty($context['bsal_issues'])) {
        echo '
    <div class="noticebox"><strong>', $txt['bsal_issue_title'], '</strong><ul style="margin:4px 0 0 18px">';
        foreach ($context['bsal_issues'] as $issue) echo '<li>', $issue, '</li>';
        echo '</ul></div>';
    }

    // How it works (open until the mod is set up)
    echo '
    <div class="windowbg bsal_howto">
        <details', $mode !== 'live' || !$context['bsal_monitored'] ? ' open' : '', '>
            <summary>', $txt['bsal_howto_title'], '</summary>
            <ol>
                <li>', sprintf($txt['bsal_howto_1'], $settings_url), '</li>
                <li>', $txt['bsal_howto_2'], '</li>
                <li>', $txt['bsal_howto_3'], '</li>
                <li>', $txt['bsal_howto_4'], '</li>
                <li>', $txt['bsal_howto_5'], '</li>
            </ol>
        </details>
    </div>';

    // Due now
    echo '
    <div class="bsal_section">
    <div class="cat_bar"><h3 class="catbg">', $txt['bsal_due_title'], ' (', count($context['bsal_due']), ')</h3></div>
    <p class="information">', $txt['bsal_due_desc'], '</p>
    <form method="post" action="', $scripturl, '?action=admin;area=topiclifecycle;sa=dashboard" accept-charset="', $context['character_set'], '">
    <table class="table_grid bsal_table">
        <thead><tr class="title_bar">
            <th class="bsal_chk">', !empty($context['bsal_due']) ? template_bsal_select_all() : '', '</th>
            <th class="lefttext">', $txt['bsal_col_topic'], '</th>
            <th class="lefttext">', $txt['bsal_col_board'], '</th>
            <th class="lefttext">', $txt['bsal_col_action'], '</th>
            <th class="lefttext">', $txt['bsal_col_last_post'], '</th>
            <th class="lefttext">', $txt['bsal_col_due'], '</th>
        </tr></thead>
        <tbody>';
    if (empty($context['bsal_due'])) {
        echo '<tr class="windowbg"><td colspan="6" class="centertext bsal_muted">', $txt['bsal_due_empty'], '</td></tr>';
    }
    foreach ($context['bsal_due'] as $row) {
        $id = (int) $row['id_topic'];
        $action = $row['action'] === 'archive' ? sprintf($txt['bsal_act_archive'], $names[(int) $row['archive']] ?? '#' . (int) $row['archive']) : $txt['bsal_act_lock'];
        $late = -$row['days_left'];
        echo '
            <tr class="windowbg">
                <td class="bsal_chk"><input type="checkbox" name="run_topics[]" value="', $id, '" id="bsal_run_', $id, '"></td>
                <td><label for="bsal_run_', $id, '"><a href="', $scripturl, '?topic=', $id, '.0">', $row['subject'], '</a></label></td>
                <td>', $names[(int) $row['id_board']] ?? '#' . (int) $row['id_board'], '</td>
                <td>', $action, '</td>
                <td>', timeformat((int) $row['poster_time']), '</td>
                <td><span class="bsal_late">', $late > 0 ? sprintf($txt['bsal_overdue'], $late) : $txt['bsal_due_today'], '</span></td>
            </tr>';
    }
    echo '
        </tbody>
    </table>';
    if (!empty($context['bsal_due'])) {
        echo '
    <div class="bsal_bar">
        <input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
        <input type="hidden" name="', $context['bsal-dashboard_token_var'], '" value="', $context['bsal-dashboard_token'], '">
        <button type="submit" class="button" name="bsal_action" value="run" onclick="return confirm(\'', addslashes($txt['bsal_confirm_run']), '\');">', $txt['bsal_btn_run'], '</button>
    </div>';
    }
    echo '
    </form>
    </div>';

    // Due soon
    echo '
    <div class="bsal_section">
    <div class="cat_bar"><h3 class="catbg">', $txt['bsal_soon_title'], ' (', count($context['bsal_soon']), ')</h3></div>
    <p class="information">', $context['bsal_warning_days'] > 0 ? sprintf($txt['bsal_soon_desc'], $context['bsal_warning_days']) : $txt['bsal_soon_off'], '</p>';
    if ($context['bsal_warning_days'] > 0) {
        echo '
    <table class="table_grid bsal_table">
        <thead><tr class="title_bar">
            <th class="lefttext">', $txt['bsal_col_topic'], '</th>
            <th class="lefttext">', $txt['bsal_col_board'], '</th>
            <th class="lefttext">', $txt['bsal_col_action'], '</th>
            <th class="lefttext">', $txt['bsal_col_last_post'], '</th>
            <th class="lefttext">', $txt['bsal_col_due'], '</th>
        </tr></thead>
        <tbody>';
        if (empty($context['bsal_soon'])) {
            echo '<tr class="windowbg"><td colspan="5" class="centertext bsal_muted">', $txt['bsal_soon_empty'], '</td></tr>';
        }
        foreach ($context['bsal_soon'] as $row) {
            $id = (int) $row['id_topic'];
            $action = !empty($row['archive']) ? sprintf($txt['bsal_act_archive'], $names[(int) $row['archive']] ?? '#' . (int) $row['archive']) : $txt['bsal_act_lock'];
            echo '
            <tr class="windowbg">
                <td><a href="', $scripturl, '?topic=', $id, '.0">', $row['subject'], '</a></td>
                <td>', $names[(int) $row['id_board']] ?? '#' . (int) $row['id_board'], '</td>
                <td>', $action, '</td>
                <td>', timeformat((int) $row['poster_time']), '</td>
                <td>', timeformat((int) $row['due']), ' <span class="smalltext bsal_muted">(', sprintf($txt['bsal_in_days'], max(1, (int) ceil(((int) $row['due'] - time()) / 86400))), ')</span></td>
            </tr>';
        }
        echo '
        </tbody>
    </table>';
    }
    echo '
    </div>';

    // Recent actions
    $any = false;
    foreach ($context['bsal_history'] as $item) if ($item['can'] !== '') { $any = true; break; }

    echo '
    <div class="bsal_section">
    <div class="cat_bar"><h3 class="catbg">', $txt['bsal_history_title'], '</h3></div>
    <p class="information">', $txt['bsal_history_desc'], '</p>
    <form method="post" action="', $scripturl, '?action=admin;area=topiclifecycle;sa=dashboard" accept-charset="', $context['character_set'], '">
    <table class="table_grid bsal_table">
        <thead><tr class="title_bar">
            <th class="bsal_chk">', $any ? template_bsal_select_all() : '', '</th>
            <th class="lefttext">', $txt['bsal_col_topic'], '</th>
            <th class="lefttext">', $txt['bsal_col_done'], '</th>
            <th class="lefttext">', $txt['bsal_col_board'], '</th>
            <th class="lefttext">', $txt['bsal_col_date'], '</th>
            <th class="lefttext">', $txt['bsal_col_undo'], '</th>
        </tr></thead>
        <tbody>';
    if (empty($context['bsal_history'])) {
        echo '<tr class="windowbg"><td colspan="6" class="centertext bsal_muted">', $txt['bsal_history_empty'], '</td></tr>';
    }
    foreach ($context['bsal_history'] as $item) {
        $id = $item['topic'];
        $board = $item['action'] === 'archive'
            ? ($names[$item['board']] ?? '#' . $item['board']) . ' &rarr; ' . ($names[$item['archive']] ?? '#' . $item['archive'])
            : ($names[$item['board']] ?? '#' . $item['board']);
        echo '
            <tr class="windowbg', $item['note'] === 'bsal_note_older' ? ' bsal_muted' : '', '">
                <td class="bsal_chk">', $item['can'] !== '' ? '<input type="checkbox" name="topics[]" value="' . $id . '" id="bsal_hist_' . $id . '">' : '', '</td>
                <td>', $item['can'] !== '' ? '<label for="bsal_hist_' . $id . '">' : '', $item['exists'] ? '<a href="' . $scripturl . '?topic=' . $id . '.0">' . $item['subject'] . '</a>' : $item['subject'], $item['can'] !== '' ? '</label>' : '', '</td>
                <td>', $txt['bsal_hist_' . $item['action']] ?? $item['action'], '</td>
                <td>', $board, '</td>
                <td>', timeformat($item['time']), '</td>
                <td>', $item['can'] !== '' ? '<span class="bsal_yes">' . $txt['bsal_can_' . $item['can']] . '</span>' : '<span class="bsal_muted">' . $txt[$item['note']] . '</span>', '</td>
            </tr>';
    }
    echo '
        </tbody>
    </table>';
    if ($context['bsal_history_total'] > count($context['bsal_history'])) {
        echo '<p class="smalltext bsal_muted">', sprintf($txt['bsal_history_limited'], count($context['bsal_history']), $context['bsal_history_total']), '</p>';
    }
    if ($any) {
        echo '
    <div class="bsal_bar">
        <span class="bsal_hint">', $txt['bsal_btn_restore_hint'], '</span>
        <input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
        <input type="hidden" name="', $context['bsal-dashboard_token_var'], '" value="', $context['bsal-dashboard_token'], '">
        <button type="submit" class="button" name="bsal_action" value="unlock">', $txt['bsal_btn_unlock'], '</button>
        <button type="submit" class="button" name="bsal_action" value="restore">', $txt['bsal_btn_restore'], '</button>
    </div>';
    }
    echo '
    </form>
    </div>';
}

function template_bsal_settings()
{
    global $context, $txt;
    $form = $context['bsal_form'];

    template_bsal_styles();
    template_bsal_notices();

    if (!empty($context['bsal_errors'])) {
        echo '<div class="errorbox"><strong>', $txt['bsal_errors_title'], '</strong><ul style="margin:4px 0 0 18px">';
        foreach ($context['bsal_errors'] as $e) echo '<li>', $e, '</li>';
        echo '</ul></div>';
    }

    echo '
    <form method="post" action="', $context['post_url'], '" accept-charset="', $context['character_set'], '">';

    // 1. Mode
    echo '
    <div class="cat_bar"><h3 class="catbg">1. ', $txt['bsal_set_mode_title'], '</h3></div>
    <div class="windowbg bsal_modes">
        <p class="smalltext">', $txt['bsal_set_mode_help'], '</p>';
    foreach (array('off', 'dry', 'live') as $m) {
        echo '
        <label><input type="radio" name="bsal_mode" value="', $m, '"', $form['mode'] === $m ? ' checked' : '', '> <span class="bsal_badge ', $m, '">', $txt['bsal_mode_' . $m], '</span><span class="smalltext">', $txt['bsal_mode_' . $m . '_desc'], '</span></label>';
    }
    echo '
    </div>';

    // 2. Default rule
    echo '
    <div class="cat_bar"><h3 class="catbg">2. ', $txt['bsal_set_rules_title'], '</h3></div>
    <div class="windowbg">
        <dl class="settings">
            <dt><label for="bsal_days">', $txt['bsal_days'], '</label><br><span class="smalltext">', $txt['bsal_days_desc'], '</span></dt>
            <dd><input type="number" min="1" max="36500" name="bsal_days" id="bsal_days" value="', (int) $form['days'], '" required></dd>
            <dt><label for="bsal_skip_sticky">', $txt['bsal_skip_sticky'], '</label><br><span class="smalltext">', $txt['bsal_skip_sticky_desc'], '</span></dt>
            <dd><input type="checkbox" name="bsal_skip_sticky" id="bsal_skip_sticky" value="1"', $form['skip_sticky'] ? ' checked' : '', '></dd>
            <dt><label for="bsal_warning_days">', $txt['bsal_warning_days'], '</label><br><span class="smalltext">', $txt['bsal_warning_days_desc'], '</span></dt>
            <dd><input type="number" min="0" max="365" name="bsal_warning_days" id="bsal_warning_days" value="', (int) $form['warning'], '" required></dd>
        </dl>
    </div>';

    // 3. Boards
    echo '
    <div class="cat_bar"><h3 class="catbg">3. ', $txt['bsal_set_boards_title'], '</h3></div>
    <p class="information">', $txt['bsal_set_boards_help'], '</p>
    <table class="table_grid bsal_table">
        <thead><tr class="title_bar">
            <th class="lefttext">', $txt['bsal_col_board'], '</th>
            <th class="centertext">', $txt['bsal_col_monitor'], '</th>
            <th class="lefttext">', $txt['bsal_col_days'], '</th>
            <th class="lefttext">', $txt['bsal_col_archive'], '</th>
        </tr></thead>
        <tbody>';

    // Archive dropdown options, built once.
    $options = array();
    foreach ($context['bsal_boards'] as $id => $b) {
        if (!empty($b['redirect']) || $id === $context['bsal_recycle']) continue;
        $options[$id] = str_repeat('&nbsp;&nbsp;', (int) $b['child_level']) . $b['name'];
    }

    $cat = null;
    foreach ($context['bsal_boards'] as $id => $b) {
        if ($b['id_cat'] !== $cat) {
            $cat = $b['id_cat'];
            echo '<tr class="windowbg bsal_cat"><td colspan="4">', $b['cat_name'], '</td></tr>';
        }
        $f = $form['boards'][$id];
        $special = !empty($b['redirect']) || $id === $context['bsal_recycle'];
        echo '
            <tr class="windowbg', $f['monitor'] ? '' : ' bsal_board_off', '">
                <td style="padding-left:', 12 + 18 * (int) $b['child_level'], 'px"><label for="bsal_mon_', $id, '">', $b['name'], '</label>', $special ? ' <span class="smalltext bsal_muted">(' . (!empty($b['redirect']) ? $txt['bsal_redirect_board'] : $txt['bsal_recycle_board']) . ')</span>' : '', '</td>
                <td class="centertext"><input type="checkbox" id="bsal_mon_', $id, '" name="bsal_board[', $id, '][monitor]" value="1"', $f['monitor'] ? ' checked' : '', $special ? ' disabled' : '', ' onchange="this.closest(\'tr\').classList.toggle(\'bsal_board_off\', !this.checked);"></td>
                <td><input type="number" class="bsal_days_in" min="1" max="36500" name="bsal_board[', $id, '][days]" value="', $f['days'] !== '' ? (int) $f['days'] : '', '" placeholder="', sprintf($txt['bsal_days_default'], (int) $form['days']), '" aria-label="', $txt['bsal_col_days'], '"', $special ? ' disabled' : '', '></td>
                <td><select name="bsal_board[', $id, '][archive]" aria-label="', $txt['bsal_col_archive'], '"', $special ? ' disabled' : '', '>
                    <option value="0">', $txt['bsal_archive_none'], '</option>';
        foreach ($options as $oid => $label) {
            if ($oid === $id) continue;
            echo '<option value="', $oid, '"', $f['archive'] === $oid ? ' selected' : '', '>', $label, '</option>';
        }
        echo '</select></td>
            </tr>';
    }
    echo '
        </tbody>
    </table>';

    // 4. Exemptions
    echo '
    <div class="cat_bar bsal_section"><h3 class="catbg">4. ', $txt['bsal_set_exempt_title'], '</h3></div>
    <div class="windowbg">
        <dl class="settings">
            <dt><label for="bsal_exempt_topics">', $txt['bsal_exempt_topics'], '</label><br><span class="smalltext">', $txt['bsal_exempt_topics_desc'], '</span></dt>
            <dd><input type="text" name="bsal_exempt_topics" id="bsal_exempt_topics" size="40" value="', htmlspecialchars($form['exempt_topics'], ENT_QUOTES, 'UTF-8'), '" placeholder="12, 340"></dd>
        </dl>
        <p><strong>', $txt['bsal_exempt_groups'], '</strong><br><span class="smalltext">', $txt['bsal_exempt_groups_desc'], '</span></p>
        <div class="bsal_groups">';
    foreach ($context['bsal_groups'] as $gid => $g) {
        if ($gid < 1) continue;
        echo '
            <label><input type="checkbox" name="bsal_groups[]" value="', $gid, '"', in_array($gid, $form['exempt_groups'], true) ? ' checked' : '', '> ', $g['group_name'], '</label>';
    }
    echo '
        </div>
    </div>';

    echo '
    <div class="bsal_bar">
        <input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
        <input type="hidden" name="', $context['bsal-settings_token_var'], '" value="', $context['bsal-settings_token'], '">
        <input type="submit" class="button" value="', $txt['bsal_save'], '">
    </div>
    </form>';
}
