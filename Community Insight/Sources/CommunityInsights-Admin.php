<?php
/**
 * Community Insights for SMF 2.1.x - settings, permissions and credits
 *
 * @package CommunityInsights
 * @author BoredSkull (https://boredskull.net)
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */
if (!defined('SMF'))
	die('No direct access...');

function ci_admin_areas(&$admin_areas)
{
	global $txt;
	require_once(dirname(__FILE__) . '/CommunityInsights-Hooks.php');
	ci_load_labels();
	$admin_areas['config']['areas']['communityinsights'] = array(
		'label' => $txt['ci_title'],
		'file' => 'CommunityInsights-Admin.php',
		'function' => 'CommunityInsightsAdmin',
		'icon' => 'stats',
		'permission' => array('admin_forum'),
		'subsections' => array('settings' => array($txt['ci_settings'])),
	);
}

function ci_permissions(&$permissionGroups, &$permissionList, &$leftPermissionGroups, &$hiddenPermissions, &$relabelPermissions)
{
	loadLanguage('CommunityInsights');
	if (isset($permissionGroups['membergroup']) && is_array($permissionGroups['membergroup']))
		$permissionGroups['membergroup'][] = 'community_insights';
	$permissionList['membergroup'] += array(
		'ci_view' => array(false, 'community_insights'),
		'ci_core' => array(false, 'community_insights'),
		'ci_members' => array(false, 'community_insights'),
		'ci_moderation' => array(false, 'community_insights'),
		'ci_integrations' => array(false, 'community_insights'),
		'ci_export' => array(false, 'community_insights'),
	);
}

function ci_illegal_guest_permissions()
{
	global $context;
	if (!isset($context['non_guest_permissions']))
		$context['non_guest_permissions'] = array();
	$context['non_guest_permissions'] = array_merge($context['non_guest_permissions'], array(
		'ci_view', 'ci_core', 'ci_members', 'ci_moderation', 'ci_integrations', 'ci_export',
	));
}

function ci_credits()
{
	global $context, $txt;
	loadLanguage('CommunityInsights');
	$context['copyrights']['mods'][] = sprintf($txt['ci_credits'], $txt['ci_by']);
}

function CommunityInsightsAdmin()
{
	global $context, $txt, $modSettings, $scripturl;
	require_once(dirname(__FILE__) . '/CommunityInsights.php');
	require_once(dirname(__FILE__) . '/CommunityInsights-Providers.php');
	isAllowedTo('admin_forum');
	loadLanguage('CommunityInsights');
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ci_save_settings']))
	{
		checkSession('post');
		validateToken('ci_settings');
		$allowed = array_keys(CommunityInsights::widgets());
		$widgets = CommunityInsights::cleanWidgets(isset($_POST['widgets']) ? $_POST['widgets'] : array(), $allowed);
		// Its box isn't on the page while there's nothing to show, so keep the choice that was made.
		if (!CommunityInsightsProviders::hasAvailableForUser() && isset($modSettings['ci_default_widgets'])
			&& in_array('integrations', (array) json_decode($modSettings['ci_default_widgets'], true), true))
			$widgets[] = 'integrations';
        $settings = array();
        // Disabled controls are not submitted by browsers. Only write settings
        // for integrations that were actually available and editable.
        $detectedProviders = CommunityInsightsProviders::detected();
        foreach (array('qa','clubs','ranked','wall','rules') as $provider)
            if (in_array($provider, $detectedProviders, true))
                $settings['ci_int_' . $provider] = !empty($_POST['ci_int_' . $provider]) ? 1 : 0;
		updateSettings(array_merge($settings, array(
			'ci_enabled' => !empty($_POST['enabled']) ? 1 : 0,
			'ci_integrations' => !empty($_POST['integrations']) ? 1 : 0,
			'ci_recommendations' => !empty($_POST['recommendations']) ? 1 : 0,
			'ci_response_hours' => max(1, min(336, (int) (isset($_POST['response_hours']) ? $_POST['response_hours'] : 48))),
            'ci_score_replies' => max(0, min(100, (int) (isset($_POST['score_replies']) ? $_POST['score_replies'] : 2))),
            'ci_score_contributors' => max(0, min(100, (int) (isset($_POST['score_contributors']) ? $_POST['score_contributors'] : 4))),
            'ci_score_views' => max(0, min(100, (int) (isset($_POST['score_views']) ? $_POST['score_views'] : 3))),
			'ci_cache_minutes' => max(0, min(1440, (int) (isset($_POST['cache_minutes']) ? $_POST['cache_minutes'] : 5))),
			'ci_default_widgets' => json_encode($widgets),
		)));
		redirectexit('action=admin;area=communityinsights;sa=settings');
	}
	loadTemplate('CommunityInsightsAdmin');
	loadCSSFile('communityinsights.css', array('minimize' => false), 'smf_communityinsights');
	$context['page_title'] = $txt['ci_settings'];
	$context['sub_template'] = 'ci_settings';
	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['ci_title'],
		'description' => $txt['ci_intro'],
	);
	$context['ci_settings'] = array(
		'enabled' => !empty($modSettings['ci_enabled']),
		'integrations' => !empty($modSettings['ci_integrations']),
		'recommendations' => !empty($modSettings['ci_recommendations']),
		'hours' => max(1, (int) (isset($modSettings['ci_response_hours']) ? $modSettings['ci_response_hours'] : 48)),
        'score_replies' => isset($modSettings['ci_score_replies']) ? (int) $modSettings['ci_score_replies'] : 2,
        'score_contributors' => isset($modSettings['ci_score_contributors']) ? (int) $modSettings['ci_score_contributors'] : 4,
        'score_views' => isset($modSettings['ci_score_views']) ? (int) $modSettings['ci_score_views'] : 3,
		'cache_minutes' => isset($modSettings['ci_cache_minutes']) ? max(0, (int) $modSettings['ci_cache_minutes']) : 5,
		'widgets' => json_decode(isset($modSettings['ci_default_widgets']) ? $modSettings['ci_default_widgets'] : '[]', true),
        'providers' => CommunityInsightsProviders::detected(),
        'provider_settings' => $modSettings,
		'all' => array_values(array_filter(array_keys(CommunityInsights::widgets()), function ($widget) {
			if ($widget !== 'integrations')
				return true;
			return CommunityInsightsProviders::hasAvailableForUser();
		})),
	);
	createToken('ci_settings');
}
