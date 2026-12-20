<?php
/**
 * Community Insights for SMF 2.1.x - settings page
 *
 * @package CommunityInsights
 * @author BoredSkull (https://boredskull.net)
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */
if (!defined('SMF'))
	die('No direct access...');

function template_ci_settings()
{
	global $context, $scripturl, $txt;
	$s = $context['ci_settings'];
	echo '<div class="ci-settings"><div class="cat_bar"><h3 class="catbg">', CommunityInsights::h($txt['ci_settings']), '</h3></div><form method="post" action="', CommunityInsights::h($scripturl . '?action=admin;area=communityinsights;sa=settings'), '" class="windowbg ci-panel">';
	foreach (array('enabled' => 'ci_enabled_label', 'integrations' => 'ci_integrations_label', 'recommendations' => 'ci_recommendations_label') as $key => $string)
		echo '<label class="ci-setting"><input type="checkbox" name="', $key, '" value="1"', $s[$key] ? ' checked' : '', '> ', CommunityInsights::h($txt[$string]), '</label>';
	echo '<label class="ci-setting" for="ci-response-hours">', CommunityInsights::h($txt['ci_response_hours']), '</label><input type="number" id="ci-response-hours" name="response_hours" value="', (int) $s['hours'], '" min="1" max="336">';
	echo '<h4>Engagement score weights</h4>';
    foreach (array('score_replies' => 'Replies', 'score_contributors' => 'Contributors', 'score_views' => 'Views (log scale)') as $key => $label)
        echo '<label class="ci-setting">', $label, ' <input type="number" name="', $key, '" min="0" max="100" value="', (int) $s[$key], '"></label>';
    echo '<label class="ci-setting" for="ci-cache-minutes">', CommunityInsights::h($txt['ci_cache_minutes']), '</label><input type="number" id="ci-cache-minutes" name="cache_minutes" value="', (int) $s['cache_minutes'], '" min="0" max="1440">';
	echo '<h4>', CommunityInsights::h($txt['ci_default_layout']), '</h4><div class="ci-checks">';
	foreach ($s['all'] as $widget)
		echo '<label><input type="checkbox" name="widgets[]" value="', CommunityInsights::h($widget), '"', is_array($s['widgets']) && in_array($widget, $s['widgets'], true) ? ' checked' : '', '> ', CommunityInsights::h($txt['ci_widget_' . $widget]), '</label>';
	echo '</div><h4>Individual integrations</h4><p class="smalltext">Only detected, enabled companion mods produce analytics. An unchecked integration remains disabled.</p><div class="ci-checks">';
    foreach (CommunityInsightsProviders::$map as $id => $config)
    {
        $available = in_array($id, $s['providers'], true);
        $enabled = !isset($s['provider_settings']['ci_int_' . $id]) || !empty($s['provider_settings']['ci_int_' . $id]);
        echo '<label><input type="checkbox" name="ci_int_', CommunityInsights::h($id), '" value="1"', $enabled ? ' checked' : '', !$available ? ' disabled' : '', '> ', CommunityInsights::h(ucwords(str_replace(array('qa','ranked','wall','rules'), array('Questions & Answers','Ranked Polls','Profile Wall','Board Rules'), $id))), ' <small>(', $available ? 'available' : 'not detected', ')</small></label>';
    }
    echo '</div><p class="smalltext">', CommunityInsights::h($txt['ci_permissions_hint']), ' <a href="', CommunityInsights::h($scripturl . '?action=admin;area=permissions'), '">', CommunityInsights::h($txt['ci_permissions_link']), '</a></p>';
	echo '<input type="hidden" name="ci_save_settings" value="1"><input type="hidden" name="', CommunityInsights::h($context['session_var']), '" value="', CommunityInsights::h($context['session_id']), '"><input type="hidden" name="', CommunityInsights::h($context['ci_settings_token_var']), '" value="', CommunityInsights::h($context['ci_settings_token']), '"><button type="submit" class="button">', CommunityInsights::h($txt['ci_save_settings']), '</button></form></div>';
}
