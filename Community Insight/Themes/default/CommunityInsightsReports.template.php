<?php
/**
 * Community Insights for SMF 2.1.x - detailed, saved and automated reports
 *
 * @package CommunityInsights
 * @author BoredSkull (https://boredskull.net)
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */
if (!defined('SMF'))
	die('No direct access...');

function template_ci_form_session($token)
{
    global $context;
    echo '<input type="hidden" name="', CommunityInsights::h($context['session_var']), '" value="', CommunityInsights::h($context['session_id']), '">';
    if (isset($context[$token . '_token_var']))
        echo '<input type="hidden" name="', CommunityInsights::h($context[$token . '_token_var']), '" value="', CommunityInsights::h($context[$token . '_token']), '">';
}

/** Accessible compact bar chart; values remain visible via title and surrounding table. */
function template_ci_chart($title, $points)
{
    if (!is_array($points) || !$points) return;
    $max = max(array_values($points));
    echo '<div class="ci-chart-wrapper"><h4>', CommunityInsights::h($title), '</h4><div class="ci-mini-chart" role="img" aria-label="', CommunityInsights::h($title), '">';
    foreach (array_slice($points, 0, 48, true) as $label => $value)
    {
        $height = $max > 0 ? max(2, (int) round(100 * (float) $value / $max)) : 2;
        echo '<div class="ci-mini-bar"><span class="ci-mini-fill" style="height:', $height, '%" title="', CommunityInsights::h((string) $label . ': ' . $value), '"></span><span class="smalltext">', CommunityInsights::h((string) $label), '</span></div>';
    }
    echo '</div></div>';
}

/** Do not output arbitrary provider markup; only escaped text and numeric values. */
function template_ci_data($data, $depth = 0)
{
    global $scripturl;
    if ($depth > 5) return;
    if (!is_array($data))
    {
        echo CommunityInsights::h($data === null ? 'N/A' : (is_bool($data) ? ($data ? 'Yes' : 'No') : $data));
        return;
    }
    if (empty($data)) { echo '<p class="smalltext">No results for this range.</p>'; return; }
    // Compact horizontal chart for time series, with accessible numeric values.
    $isList = array_keys($data) === range(0, count($data) - 1);
    if ($isList && isset($data[0]) && is_array($data[0]))
    {
        $columns = array_keys($data[0]);
        echo '<div class="ci-overflow"><table class="table_grid ci-table"><thead><tr>';
        foreach ($columns as $key) echo '<th>', CommunityInsights::h(str_replace('_', ' ', $key)), '</th>';
        echo '</tr></thead><tbody>';
        foreach (array_slice($data, 0, 150) as $r)
        {
            echo '<tr>';
            foreach ($columns as $key)
            {
                $value = isset($r[$key]) ? $r[$key] : '';
                echo '<td>';
                if ($key === 'subject' && !empty($r['id_topic']))
                    echo '<a href="', CommunityInsights::h($scripturl . '?topic=' . (int) $r['id_topic'] . '.0'), '">', CommunityInsights::h(un_htmlspecialchars((string) $value)), '</a>';
                elseif ($key === 'name' && !empty($r['id_board']))
                    echo '<a href="', CommunityInsights::h($scripturl . '?board=' . (int) $r['id_board'] . '.0'), '">', CommunityInsights::h(un_htmlspecialchars((string) $value)), '</a>';
                elseif (in_array($key, array('board_name', 'real_name'), true))
                    echo CommunityInsights::h(un_htmlspecialchars((string) $value)); // SMF stores these already escaped.
                elseif (is_array($value)) echo CommunityInsights::h(json_encode($value));
                else template_ci_data($value, $depth + 1);
                echo '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div>';
        return;
    }
    if ($isList)
    {
        echo '<ul class="ci-list">';
        foreach (array_slice($data, 0, 150) as $v) { echo '<li>'; template_ci_data($v, $depth + 1); echo '</li>'; }
        echo '</ul>';
        return;
    }
    echo '<div class="ci-report-values">';
    foreach ($data as $key => $value)
    {
        if ($key === 'daily' && is_array($value) && $value)
        {
            $bars = array();
            foreach ($value as $day => $entry)
            {
                if (!is_array($entry)) continue;
                $label = isset($entry['date']) ? $entry['date'] : (isset($entry['day']) ? $entry['day'] : $day);
                $metric = isset($entry['posts']) ? 'posts' : (isset($entry['reports']) ? 'reports' : (isset($entry['responded']) ? 'responded' : null));
                if ($metric !== null) $bars[(string) $label] = (int) $entry[$metric];
            }
            if ($bars) template_ci_chart('Daily activity', $bars);
        }
        if ($key === 'weekdays' && is_array($value))
        {
            echo '<div class="ci-heatmap" role="table" aria-label="Posting heatmap by weekday and hour in UTC">';
            foreach (array('Mon','Tue','Wed','Thu','Fri','Sat','Sun') as $day => $label)
            {
                echo '<div class="ci-heatmap-label">', $label, '</div>';
                for ($h = 0; $h < 24; $h++)
                {
                    $v = isset($value[$day][$h]) ? (int) $value[$day][$h] : 0;
                    $shade = $v === 0 ? 0 : min(5, 1 + (int) floor(log(1 + $v)));
                    echo '<span class="ci-heat-', $shade, '" title="', $label, ' ', sprintf('%02d', $h), ':00 UTC: ', $v, ' posts" aria-label="', $v, ' posts"></span>';
                }
            }
            echo '</div><p class="smalltext">Columns represent 00:00 to 23:00 UTC.</p>';
            continue;
        }
        echo '<div class="ci-report-pair"><strong>', CommunityInsights::h(str_replace('_', ' ', (string) $key)), '</strong><div>';
        template_ci_data($value, $depth + 1);
        echo '</div></div>';
    }
    echo '</div>';
}

function template_ci_advanced()
{
    global $context, $scripturl, $txt;
    $ci = $context['ci_advanced'];
    $base = $scripturl . '?action=communityinsights';
    echo '<div class="ci-dashboard"><div class="title_bar"><h3 class="titlebg">', CommunityInsights::h($txt['ci_title']), ' ', CommunityInsights::VERSION, '</h3></div>';
    template_ci_nav($ci['sa']);

    if ($ci['sa'] === 'reports')
    {
        template_ci_header('report-index', 'Detailed reports');
        echo '<p>Select a report to view data from boards you are permitted to see.</p><div class="ci-report-index">';
        foreach ($ci['types'] as $id => $label)
            echo '<a class="button" href="', CommunityInsights::h($base . ';sa=report;type=' . $id), '">', CommunityInsights::h($label), '</a>';
        echo '</div>'; template_ci_end();
    }
    elseif ($ci['sa'] === 'report')
    {
        template_ci_header('report-builder', 'Report builder');
        echo '<form method="get" action="', CommunityInsights::h($scripturl), '" class="ci-report-form"><input type="hidden" name="action" value="communityinsights"><input type="hidden" name="sa" value="report">';
        echo '<label>Report type <select name="type">';
        foreach ($ci['types'] as $id => $label)
            echo '<option value="', CommunityInsights::h($id), '"', $id === $ci['type'] ? ' selected' : '', '>', CommunityInsights::h($label), '</option>';
        echo '</select></label><label>Preset range <select name="days">';
        foreach (array(7,30,90,365) as $days)
            echo '<option value="', $days, '"', (int) $ci['dates']['days'] === $days ? ' selected' : '', '>', $days, ' days</option>';
        echo '</select></label><label>From <input type="date" name="from" value="', CommunityInsights::h(isset($ci['options']['from']) ? $ci['options']['from'] : ''), '"></label>';
        echo '<label>To <input type="date" name="to" value="', CommunityInsights::h(isset($ci['options']['to']) ? $ci['options']['to'] : ''), '"></label>';
        if ($ci['type'] === 'compare')
        {
            echo '<fieldset><legend>Compare up to five visible boards</legend><div class="ci-checks">';
            foreach ($ci['boards'] as $board)
                echo '<label><input type="checkbox" name="boards[]" value="', (int) $board['id_board'], '"', in_array((int) $board['id_board'], isset($ci['options']['boards']) && is_array($ci['options']['boards']) ? array_map('intval', $ci['options']['boards']) : array(), true) ? ' checked' : '', '> ', CommunityInsights::h(un_htmlspecialchars($board['name'])), '</label>';
            echo '</div></fieldset>';
        }
        echo '<button class="button" type="submit">Generate report</button></form>'; template_ci_end();
        if ($ci['type'])
        {
            template_ci_header('results', isset($ci['types'][$ci['type']]) ? $ci['types'][$ci['type']] : 'Report');
            if (!empty($ci['report'])) echo '<p class="smalltext">Saved report: ', CommunityInsights::h($ci['report']['title']), '</p>';
            template_ci_data($ci['data']);
            foreach ($ci['charts'] as $chart) template_ci_chart($chart['title'], $chart['points']);
            template_ci_end();
            template_ci_header('save-export', 'Save and export');
            echo '<div class="ci-actions"><form method="post" action="', CommunityInsights::h($base . ';sa=save_report'), '">';
            template_ci_form_session('ci_report');
            echo '<input type="hidden" name="report_type" value="', CommunityInsights::h($ci['type']), '">';
            echo '<input type="hidden" name="days" value="', (int) $ci['dates']['days'], '">';
            echo '<input type="hidden" name="from" value="', CommunityInsights::h(isset($ci['options']['from']) ? $ci['options']['from'] : ''), '">';
            echo '<input type="hidden" name="to" value="', CommunityInsights::h(isset($ci['options']['to']) ? $ci['options']['to'] : ''), '">';
            if (!empty($ci['options']['boards']) && is_array($ci['options']['boards']))
                foreach (array_slice($ci['options']['boards'], 0, 5) as $boardId)
                    echo '<input type="hidden" name="boards[]" value="', (int) $boardId, '">';
            if (!empty($ci['report'])) echo '<input type="hidden" name="id_report" value="', (int) $ci['report']['id_report'], '">';
            echo '<label>Report name <input name="title" required maxlength="120" value="', CommunityInsights::h(!empty($ci['report']) ? $ci['report']['title'] : $ci['types'][$ci['type']]), '"></label> ';
            echo '<button type="submit" class="button">', !empty($ci['report']) ? 'Update saved report' : 'Save report', '</button></form>';
            if ($ci['can_export'])
            {
                $query = ';days=' . (int) $ci['dates']['days'];
                if ($ci['dates']['custom']) $query .= ';from=' . gmdate('Y-m-d', $ci['dates']['start']) . ';to=' . gmdate('Y-m-d', $ci['dates']['end']);
                echo '<form method="post" action="', CommunityInsights::h($base . ';sa=export' . $query), '">';
                template_ci_form_session('ci_report');
                echo '<input type="hidden" name="ci_range_start" value="', (int) $ci['dates']['start'], '"><input type="hidden" name="ci_range_end" value="', (int) $ci['dates']['end'], '">';
                echo '<input type="hidden" name="widget" value="', CommunityInsights::h($ci['type']), '">';
                if (!empty($ci['report'])) echo '<input type="hidden" name="id_report" value="', (int) $ci['report']['id_report'], '">';
                if ($ci['type'] === 'compare' && !empty($ci['options']['boards']) && is_array($ci['options']['boards']))
                    foreach (array_slice($ci['options']['boards'], 0, 5) as $boardId)
                        echo '<input type="hidden" name="boards[]" value="', (int) $boardId, '">';
                echo '<label>Export <select name="format"><option value="csv">CSV</option><option value="json">JSON</option></select></label> <button class="button" type="submit">Download</button></form>';
            }
            echo '</div>'; template_ci_end();
        }
    }
    elseif ($ci['sa'] === 'saved')
    {
        template_ci_header('saved', 'Saved reports');
        if (empty($ci['saved'])) echo '<p>No reports saved yet. Create one in Detailed reports.</p>';
        else
        {
            echo '<div class="ci-overflow"><table class="table_grid ci-table"><thead><tr><th>Name</th><th>Type</th><th>Updated</th><th>Actions</th></tr></thead><tbody>';
            foreach ($ci['saved'] as $r)
            {
                echo '<tr><td>', CommunityInsights::h($r['title']), '</td><td>', CommunityInsights::h($r['report_type']), '</td><td>', timeformat($r['updated']), '</td><td>';
                echo '<a class="button" href="', CommunityInsights::h($base . ';sa=report;id=' . (int) $r['id_report']), '">Run / Edit</a> ';
                echo '<form method="post" class="ci-inline" action="', CommunityInsights::h($base . ';sa=delete_report'), '">';
                template_ci_form_session('ci_report');
                echo '<input type="hidden" name="id_report" value="', (int) $r['id_report'], '"><button class="button" type="submit">Delete</button></form></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        template_ci_end();
    }
    elseif ($ci['sa'] === 'history')
    {
        template_ci_header('history', 'Export history');
        echo '<p class="smalltext">This audit trail records download events. Historical export files are not stored; re-run a saved report to get fresh data under your current permissions.</p>';
        if (!$ci['history']) echo '<p>No exports recorded.</p>';
        else
        {
            echo '<table class="table_grid ci-table"><thead><tr><th>Time</th><th>Report</th><th>Format</th><th>From</th><th>To</th></tr></thead><tbody>';
            foreach ($ci['history'] as $h)
                echo '<tr><td>', timeformat($h['exported']), '</td><td>', CommunityInsights::h($h['report_type']), '</td><td>', CommunityInsights::h(strtoupper($h['format'])), '</td><td>', gmdate('Y-m-d', $h['range_start']), '</td><td>', gmdate('Y-m-d', $h['range_end']), '</td></tr>';
            echo '</tbody></table>';
        }
        template_ci_end();
    }
    elseif ($ci['sa'] === 'automation')
    {
        template_ci_header('automation', 'Automated reports');
        echo '<p class="smalltext">Schedules send a report-type-specific aggregate summary for the saved date range to the report owner only, provided the owner is still an administrator. Snapshot metrics cover complete recorded UTC days; full permission-checked reports remain on-demand.</p>';
        if (empty($ci['saved'])) echo '<p>Save a report first.</p>';
        else
        {
            echo '<form method="post" action="', CommunityInsights::h($base . ';sa=save_schedule'), '">'; template_ci_form_session('ci_automation');
            echo '<label>Saved report <select name="id_report">';
            foreach ($ci['saved'] as $r) echo '<option value="', (int) $r['id_report'], '">', CommunityInsights::h($r['title']), '</option>';
            echo '</select></label> <label>Frequency <select name="frequency"><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="monthly">Monthly (30 days)</option></select></label> <button class="button">Schedule report</button></form>';
        }
        foreach ($ci['schedules'] as $s)
        {
            echo '<div class="ci-schedule-row">', CommunityInsights::h($s['title']), ' · ', CommunityInsights::h($s['frequency']), ' · Next: ', timeformat($s['next_send']);
            echo '<form method="post" class="ci-inline" action="', CommunityInsights::h($base . ';sa=delete_schedule'), '">';
            template_ci_form_session('ci_automation');
            echo '<input type="hidden" name="id_schedule" value="', (int) $s['id_schedule'], '"><button class="button">Remove</button></form></div>';
        }
        template_ci_end();
    }
    elseif ($ci['sa'] === 'alerts')
    {
        template_ci_header('alerts', 'Custom thresholds and alerts');
        echo '<p class="smalltext">Thresholds are checked in the scheduled task, at most once daily per rule, and sent only to current administrator accounts.</p>';
        echo '<form method="post" action="', CommunityInsights::h($base . ';sa=save_alert'), '">'; template_ci_form_session('ci_alert');
        echo '<label>Metric <select name="metric"><option value="posts_day">Posts yesterday</option><option value="topics_day">Topics yesterday</option><option value="posts_change_pct">Absolute day-on-day post change (%)</option><option value="posts_drop_pct">Day-on-day posting drop (%)</option><option value="new_members_day">New registrations yesterday</option><option value="unanswered_topics">Open unanswered topics (no external reply, mature)</option><option value="open_reports">Open reports</option></select></label> ';
        echo '<label>When <select name="comparator"><option value="gt">Above</option><option value="lt">Below</option></select></label> <label>Threshold <input type="number" name="threshold" min="0" max="1000000" step="0.1" required></label> <button class="button">Add alert</button></form>';
        foreach ($ci['alerts'] as $a)
        {
            echo '<div class="ci-schedule-row">', CommunityInsights::h($a['metric'] . ' ' . $a['comparator'] . ' ' . $a['threshold']);
            if ($a['last_triggered']) echo ' · Last triggered: ', timeformat($a['last_triggered']);
            echo '<form method="post" class="ci-inline" action="', CommunityInsights::h($base . ';sa=delete_alert'), '">';
            template_ci_form_session('ci_alert'); echo '<input type="hidden" name="id_rule" value="', (int) $a['id_rule'], '"><button class="button">Remove</button></form></div>';
        }
        template_ci_end();
    }
    elseif ($ci['sa'] === 'access')
    {
        template_ci_header('permissions', 'SMF permissions overview');
        echo '<p>Community Insights uses SMF’s native membergroup permissions. Changes must be made in the standard SMF Permissions screen, not in a separate permission database.</p>';
        echo '<table class="table_grid ci-table"><thead><tr><th>Permission</th><th>Purpose</th><th>Your access</th></tr></thead><tbody>';
        foreach ($ci['permissions'] as $permission => $purpose)
            echo '<tr><td>', CommunityInsights::h($permission), '</td><td>', CommunityInsights::h($purpose), '</td><td>', CommunityInsights::can($permission) ? 'Allowed' : 'Denied', '</td></tr>';
        echo '</tbody></table><p><a class="button" href="', CommunityInsights::h($scripturl . '?action=admin;area=permissions'), '">Open SMF Permissions</a></p>';
        template_ci_end();
    }
    echo '</div>';
}
