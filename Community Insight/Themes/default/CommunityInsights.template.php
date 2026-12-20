<?php
/**
 * Community Insights for SMF 2.1.x - accessible, responsive dashboard.
 * @author BoredSkull (https://boredskull.net)
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */
if (!defined('SMF'))
	die('No direct access...');

function template_ci_card($label, $value, $foot = '')
{
	echo '<div class="ci-card"><div class="ci-label">', CommunityInsights::h($label), '</div><div class="ci-value">', comma_format((float) $value, ($value == (int) $value ? 0 : 1)), '</div>';
	if ($foot !== '')
		echo '<div class="smalltext">', CommunityInsights::h($foot), '</div>';
	echo '</div>';
}

function template_ci_header($id, $title)
{
	$ci = isset($GLOBALS['context']['ci']) ? $GLOBALS['context']['ci'] : array();
    $widths = isset($ci['layout_meta']['widths']) ? $ci['layout_meta']['widths'] : array();
    $width = isset($widths[$id]) && (int) $widths[$id] === 1 ? ' ci-half' : ' ci-full';
    // On the dashboard, use the member's saved widget order. Other panels go after the widgets.
    $order = '';
    if (isset($ci['layout']) && is_array($ci['layout']))
    {
        $position = array_search($id, $ci['layout'], true);
        $order = ' style="order: ' . ($position === false ? 1000 : $position + 1) . '"';
    }
    echo '<section class="ci-section', $width, '" id="ci-', CommunityInsights::h($id), '"', $order, '><div class="cat_bar"><h3 class="catbg">', CommunityInsights::h($title), '</h3></div><div class="windowbg ci-panel">';
}
function template_ci_end()
{
	echo '</div></section>';
}

function template_ci_dashboard()
{
	global $context, $scripturl, $txt, $modSettings;
	$ci = $context['ci'];
	$d = $ci['data'];
	$dates = $ci['dates'];
	$base = $scripturl . '?action=communityinsights';

	echo '<div class="ci-dashboard"><div class="title_bar"><h3 class="titlebg">', CommunityInsights::h($txt['ci_title']), '</h3></div>';
    template_ci_nav();
    echo '<p class="description">', CommunityInsights::h($txt['ci_intro']), '</p>';
	echo '<form method="get" action="', CommunityInsights::h($scripturl), '" class="windowbg ci-period">
		<input type="hidden" name="action" value="communityinsights">
		<label for="ci-days">', CommunityInsights::h($txt['ci_period']), '</label>
		<select name="days" id="ci-days">';
	foreach (array(7, 30, 90, 365) as $days)
		echo '<option value="', $days, '"', !$dates['custom'] && $dates['days'] == $days ? ' selected' : '', '>', $days, ' ', CommunityInsights::h($txt['ci_days']), '</option>';
	echo '</select><label for="ci-from">', CommunityInsights::h($txt['ci_from']), '</label><input type="date" name="from" id="ci-from" value="', !empty($_GET['from']) && $dates['custom'] ? CommunityInsights::h($_GET['from']) : '', '"><label for="ci-to">', CommunityInsights::h($txt['ci_to']), '</label><input type="date" name="to" id="ci-to" value="', !empty($_GET['to']) && $dates['custom'] ? CommunityInsights::h($_GET['to']) : '', '"><button class="button" type="submit">', CommunityInsights::h($txt['ci_apply']), '</button></form>';

	if (isset($d['overview']) && in_array('overview', $ci['layout'], true))
	{
		template_ci_header('overview', $txt['ci_widget_overview']);
		echo '<div class="ci-grid">';
		template_ci_card($txt['ci_posts'], $d['overview']['posts'], $txt['ci_previous'] . ': ' . $d['overview']['previous_posts']);
		template_ci_card($txt['ci_topics'], $d['overview']['topics']);
		template_ci_card($txt['ci_contributors'], $d['overview']['contributors'], $txt['ci_previous'] . ': ' . $d['overview']['previous_contributors']);
		echo '</div>';
		template_ci_end();
	}
	if (isset($d['smf']) && in_array('smf', $ci['layout'], true))
	{
		template_ci_header('smf', $txt['ci_widget_smf']);
		echo '<p class="smalltext">', CommunityInsights::h($txt['ci_visible_scope']), '</p><div class="ci-grid">';
		template_ci_card($txt['ci_topics'], $d['smf']['topics']);
		template_ci_card($txt['ci_messages'], $d['smf']['messages']);
		template_ci_card($txt['ci_views'], $d['smf']['views']);
		echo '</div>';
		template_ci_end();
	}

	if (isset($d['activity']) && in_array('activity', $ci['layout'], true))
	{
		template_ci_header('activity', $txt['ci_widget_activity']);
		$max = 0;
		foreach ($d['activity'] as $period)
			$max = max($max, $period['posts']);
		echo '<div class="ci-chart" role="img" aria-label="', CommunityInsights::h($txt['ci_activity_chart']), '">';
		foreach ($d['activity'] as $period)
		{
			$height = $max > 0 ? max(3, round(100 * $period['posts'] / $max)) : 3;
			echo '<div class="ci-bar-slot"><div class="ci-bar" style="height:', (int) $height, '%" title="', CommunityInsights::h($period['date'] . ': ' . $period['posts']), '"></div><span class="smalltext">', CommunityInsights::h($period['date']), '</span></div>';
		}
		echo '</div>';
		template_ci_end();
	}
	if (isset($d['popular']) && in_array('popular', $ci['layout'], true))
	{
		template_ci_header('popular', $txt['ci_widget_popular']);
		echo '<div class="ci-overflow"><table class="table_grid ci-table"><thead><tr><th>', CommunityInsights::h($txt['ci_topics']), '</th><th>', CommunityInsights::h($txt['ci_views']), '</th><th>', CommunityInsights::h($txt['ci_replies']), '</th></tr></thead><tbody>';
		foreach ($d['popular'] as $topic)
			echo '<tr><td><a href="', CommunityInsights::h($scripturl . '?topic=' . (int) $topic['id_topic'] . '.0'), '">', $topic['subject'], '</a><div class="smalltext">', $topic['board_name'], '</div></td><td>', (int) $topic['num_views'], '</td><td>', (int) $topic['num_replies'], '</td></tr>';
		echo '</tbody></table></div>';
		template_ci_end();
	}

	if (isset($d['discussion']) && in_array('discussion', $ci['layout'], true))
	{
		template_ci_header('discussion', $txt['ci_widget_discussion']);
		$disc = $d['discussion'];
		echo '<div class="ci-grid">';
		template_ci_card($txt['ci_eligible'], $disc['eligible']);
		template_ci_card($txt['ci_responded'], $disc['responded']);
		if ($disc['eligible'] > 0)
			template_ci_card($txt['ci_response_rate'], round(100 * $disc['responded'] / $disc['eligible'], 1), '%');
		echo '</div><p class="smalltext">', sprintf(CommunityInsights::h($txt['ci_response_threshold']), $disc['hours']), '</p>';
		if ($disc['unanswered'])
		{
			echo '<h4>', CommunityInsights::h($txt['ci_unanswered']), '</h4><ul class="ci-list">';
			foreach ($disc['unanswered'] as $topic)
				echo '<li><a href="', CommunityInsights::h($scripturl . '?topic=' . (int) $topic['id_topic'] . '.0'), '">', $topic['subject'], '</a> <span class="smalltext">(', $topic['board_name'], ')</span></li>';
			echo '</ul>';
		}
		template_ci_end();
	}
	if (isset($d['boards']) && in_array('boards', $ci['layout'], true))
	{
		template_ci_header('boards', $txt['ci_widget_boards']);
		echo '<div class="ci-overflow"><table class="table_grid ci-table"><thead><tr><th>', CommunityInsights::h($txt['ci_board']), '</th><th>', CommunityInsights::h($txt['ci_posts']), '</th><th>', CommunityInsights::h($txt['ci_contributors']), '</th></tr></thead><tbody>';
		foreach ($d['boards'] as $board)
			echo '<tr><td><a href="', CommunityInsights::h($scripturl . '?board=' . (int) $board['id_board'] . '.0'), '">', $board['name'], '</a></td><td>', (int) $board['posts'], '</td><td>', (int) $board['contributors'], '</td></tr>';
		echo '</tbody></table></div>';
		template_ci_end();
	}
	if (isset($d['members']) && in_array('members', $ci['layout'], true))
	{
		template_ci_header('members', $txt['ci_widget_members']);
		echo '<div class="ci-grid">';
		template_ci_card($txt['ci_registered'], $d['members']['joined']);
		template_ci_card($txt['ci_matured'], $d['members']['matured']);
		template_ci_card($txt['ci_first7'], $d['members']['first7']);
		template_ci_card($txt['ci_returned30'], $d['members']['returned30']);
		echo '</div><p class="smalltext">', CommunityInsights::h($txt['ci_cohort_note']), '</p>';
		template_ci_end();
	}
	if (isset($d['moderation']) && in_array('moderation', $ci['layout'], true))
	{
		template_ci_header('moderation', $txt['ci_widget_moderation']);
		echo '<div class="ci-grid">';
		template_ci_card($txt['ci_pending'] . ' (currently pending, posted in period)', $d['moderation']['pending']);
		template_ci_card($txt['ci_reports'] . ' (currently open, filed in period)', $d['moderation']['open_reports']);
		template_ci_card('Reports filed in selected period', $d['moderation']['reports_created']);
		echo '</div><p class="smalltext">Current pending/open status for items created during the selected period. Historic moderation status cannot be reconstructed from SMF records.</p>';
		template_ci_end();
	}
	if (isset($d['recommendations']) && in_array('recommendations', $ci['layout'], true))
	{
		template_ci_header('recommendations', $txt['ci_widget_recommendations']);
		if (!$d['recommendations'])
			echo '<p>', CommunityInsights::h($txt['ci_no_advice']), '</p>';
		else
		{
			echo '<ul class="ci-list">';
			foreach ($d['recommendations'] as $key)
				echo '<li>', CommunityInsights::h($txt[$key]), '</li>';
			echo '</ul>';
		}
		template_ci_end();
	}
	if (isset($d['integrations']) && in_array('integrations', $ci['layout'], true))
	{
		template_ci_header('integrations', $txt['ci_widget_integrations']);
		if (!$d['integrations'])
			echo '<p>', CommunityInsights::h($txt['ci_no_integrations']), '</p>';
		else
			foreach ($d['integrations'] as $provider)
			{
				$title = isset($provider['title_text']) ? $provider['title_text'] : (isset($txt[$provider['title']]) ? $txt[$provider['title']] : $provider['id']);
				echo '<div class="ci-provider"><h4>', CommunityInsights::h($title), '</h4><div class="ci-grid">';
				foreach ($provider['items'] as $label => $value)
					template_ci_card(isset($txt[$label]) ? $txt[$label] : $label, $value);
				echo '</div></div>';
			}
		template_ci_end();
	}

	template_ci_header('layout', $txt['ci_customize']);
	echo '<form method="post" action="', CommunityInsights::h($base . ';sa=save'), '">';
    echo '<label>Dashboard preset <select name="ci_preset" id="ci-preset">';
    $currentPreset = isset($ci['layout_meta']['preset']) ? $ci['layout_meta']['preset'] : 'custom';
    foreach (array('custom' => 'Custom', 'general' => 'General overview', 'growth' => 'Member growth', 'moderation' => 'Moderation', 'engagement' => 'Engagement') as $preset => $label)
        echo '<option value="', $preset, '"', $currentPreset === $preset ? ' selected' : '', '>', $label, '</option>';
    echo '</select></label><p class="smalltext">Drag widgets or use the arrows to change the order. Choose half-width or full-width panels.</p><div class="ci-widget-list" id="ci-widget-list">';
    $order = array_unique(array_merge($ci['layout'], $ci['allowed']));
    foreach ($order as $widget)
    {
        $widths = isset($ci['layout_meta']['widths']) ? $ci['layout_meta']['widths'] : array();
        $width = isset($widths[$widget]) && (int) $widths[$widget] === 1 ? 1 : 2;
        echo '<div draggable="true" class="ci-widget-choice"><label><input type="checkbox" name="widgets[]" value="', CommunityInsights::h($widget), '"', in_array($widget, $ci['layout'], true) ? ' checked' : '', '> ', CommunityInsights::h($txt['ci_widget_' . $widget]), '</label>';
        echo '<label>Width <select name="ci_sizes[', CommunityInsights::h($widget), ']"><option value="1"', $width === 1 ? ' selected' : '', '>Half</option><option value="2"', $width === 2 ? ' selected' : '', '>Full</option></select></label>';
        echo '<button class="button ci-up" type="button" aria-label="Move up">↑</button><button class="button ci-down" type="button" aria-label="Move down">↓</button></div>';
    }
    echo '</div><input type="hidden" name="days" value="', (int) $dates['days'], '">';
	if ($dates['custom'])
		echo '<input type="hidden" name="from" value="', gmdate('Y-m-d', $dates['start']), '"><input type="hidden" name="to" value="', gmdate('Y-m-d', $dates['end']), '">';
	echo '<input type="hidden" name="', CommunityInsights::h($context['session_var']), '" value="', CommunityInsights::h($context['session_id']), '"><input type="hidden" name="', CommunityInsights::h($context['ci_layout_token_var']), '" value="', CommunityInsights::h($context['ci_layout_token']), '"><button type="submit" class="button">', CommunityInsights::h($txt['ci_save_layout']), '</button></form>';
	template_ci_end();

	if ($ci['export'])
	{
		template_ci_header('export', $txt['ci_export']);
		echo '<form method="post" action="', CommunityInsights::h($base . ';sa=export;' . ($dates['custom'] ? 'from=' . gmdate('Y-m-d', $dates['start']) . ';to=' . gmdate('Y-m-d', $dates['end']) : 'days=' . $dates['days'])), '"><label for="ci-export-widget">', CommunityInsights::h($txt['ci_export_widget']), '</label><select name="widget" id="ci-export-widget">';
		foreach (array('overview', 'smf', 'discussion', 'boards', 'members', 'moderation') as $widget)
			if (in_array($widget, $ci['allowed'], true))
				echo '<option value="', $widget, '">', CommunityInsights::h($txt['ci_widget_' . $widget]), '</option>';
		echo '</select> <label>Format <select name="format"><option value="csv">CSV</option><option value="json">JSON</option></select></label><input type="hidden" name="', CommunityInsights::h($context['session_var']), '" value="', CommunityInsights::h($context['session_id']), '"><input type="hidden" name="', CommunityInsights::h($context['ci_report_token_var']), '" value="', CommunityInsights::h($context['ci_report_token']), '"><input type="hidden" name="ci_range_start" value="', (int) $dates['start'], '"><input type="hidden" name="ci_range_end" value="', (int) $dates['end'], '"><button type="submit" class="button">Download</button></form>';
		template_ci_end();
	}
	if ($ci['admin'])
		echo '<p><a class="button" href="', CommunityInsights::h($scripturl . '?action=admin;area=communityinsights;sa=settings'), '">', CommunityInsights::h($txt['ci_settings']), '</a></p>';
	echo '</div>';
}

/** Community Insights 1.1.0: new reporting suite, using native SMF section and button styles. */
function template_ci_nav($current = '')
{
    global $scripturl, $txt, $context;
    $base = $scripturl . '?action=communityinsights';
    $tabs = array('' => 'Dashboard', 'reports' => 'Detailed reports', 'saved' => 'Saved reports', 'history' => 'Export history');
    if (allowedTo('admin_forum'))
        $tabs += array('automation' => 'Automated reports', 'alerts' => 'Custom alerts', 'access' => 'Permissions');
    echo '<nav class="ci-nav" aria-label="Community Insights navigation">';
    foreach ($tabs as $id => $label)
        echo '<a class="button', $current === $id ? ' active' : '', '" href="', CommunityInsights::h($base . ($id !== '' ? ';sa=' . $id : '')), '">', CommunityInsights::h($label), '</a> ';
    echo '</nav>';
}
