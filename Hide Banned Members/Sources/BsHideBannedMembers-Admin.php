<?php
/**
 * BoredSkull Hide Banned Members 1.1.0
 * Settings, the Admin member list and credits.
 * SMF 2.1.x; ISC license.
 */
if (!defined('SMF'))
    die('No direct access...');

require_once(dirname(__FILE__) . '/BsHideBannedMembers.php');

/** Add a settings tab to Admin > Members > Members List via SMF 2.1 hook. */
function bshbm_register_members_settings(&$subActions)
{
    global $context, $txt, $scripturl;
    if (!allowedTo('admin_forum'))
        return;
    loadLanguage('BsHideBannedMembers');
    $subActions['bshbm'] = array('bshbm_settings', 'admin_forum');
    $context['tabs']['bshbm'] = array(
        'label' => $txt['bshbm_settings_title'],
        'description' => $txt['bshbm_settings_title'],
        'url' => $scripturl . '?action=admin;area=viewmembers;sa=bshbm',
    );
    $context['last_tab'] = 'bshbm';
}

/** SMF's standard settings renderer and CSRF validation are used. */
function bshbm_settings($return_config = false)
{
    global $context, $txt, $scripturl, $sourcedir;
    isAllowedTo('admin_forum');
    // The member administration area does not load the DB settings helpers.
    // SMF defines prepareDBSettingContext() and saveDBSettings() here.
    require_once($sourcedir . '/ManageServer.php');
    loadLanguage('BsHideBannedMembers');
    loadLanguage('ManageSettings');
    $context['sub_template'] = 'show_settings';
    $config_vars = array(
        array('check', 'bshbm_enabled'),
        array('check', 'bshbm_public'),
        array('check', 'bshbm_admin'),
        array('check', 'bshbm_search'),
        array('check', 'bshbm_notice'),
    );
    if ($return_config)
        return $config_vars;

    if (isset($_GET['save']))
    {
        checkSession();
        saveDBSettings($config_vars);
        $_SESSION['adm-save'] = true;
        redirectexit('action=admin;area=viewmembers;sa=bshbm');
    }

    // SMF's settings context normally displays missing checkbox values as off.
    // Match our backward-compatible runtime defaults on first install.
    global $modSettings;
    foreach (array('bshbm_enabled', 'bshbm_public', 'bshbm_admin', 'bshbm_search', 'bshbm_notice') as $key)
        if (!isset($modSettings[$key]))
            $modSettings[$key] = '1';

    $context['post_url'] = $scripturl . '?action=admin;area=viewmembers;sa=bshbm;save';
    $context['settings_title'] = $txt['bshbm_settings_title'];
    prepareDBSettingContext($config_vars);
}

/**
 * SMF 2.1 Subs-List.php calls integrate_member_list before counting or paging
 * the Admin > Members List. Apply identical SQL conditions to both callbacks.
 * Unlike a render-only filter, this gives correct admin totals and full pages.
 */
function bshbm_admin_member_list(&$options)
{
    if (!bshbm_enabled() || !bshbm_enabled('bshbm_admin'))
        return;
    if (!empty($_REQUEST['sa']) && $_REQUEST['sa'] === 'query' && !bshbm_enabled('bshbm_search'))
        return;
    if (!isset($options['get_items']['params'], $options['get_count']['params']))
        return;

    $extra = bshbm_extra_ids();
    $where_extra = 'mem.is_activated < {int:bshbm_banned_status}' . ($extra ? ' AND mem.id_member NOT IN ({array_int:bshbm_extra})' : '');
    $params_extra = array('bshbm_banned_status' => 10, 'bshbm_extra' => $extra);

    bshbm_admin_notice($options);

    foreach (array('get_items', 'get_count') as $part)
    {
        $params = &$options[$part]['params'];
        $params[0] = '(' . (!empty($params[0]) ? $params[0] : '1=1') . ') AND (' . $where_extra . ')';
        if (!isset($params[1]) || !is_array($params[1]))
            $params[1] = array();
        $params[1] = array_merge($params[1], $params_extra);
        unset($params);
    }
}

/** Optional informational notice on admin Member List (not a new ban list). */
function bshbm_admin_notice(&$options)
{
    global $txt, $smcFunc;
    if (!bshbm_enabled() || !bshbm_enabled('bshbm_admin') || !bshbm_enabled('bshbm_notice'))
        return;
    if (bshbm_has_other_lists())
        $n = count(bshbm_banned_ids());
    else
    {
        $request = $smcFunc['db_query']('', '
            SELECT COUNT(*) FROM {db_prefix}members
            WHERE is_activated >= {int:banned_status} OR id_member IN ({array_int:extra})',
            array('banned_status' => 10, 'extra' => bshbm_extra_ids() ?: array(0)));
        list ($n) = $smcFunc['db_fetch_row']($request);
        $smcFunc['db_free_result']($request);
    }
    if (!$n)
        return;
    loadLanguage('BsHideBannedMembers');
    if (!isset($options['additional_rows']) || !is_array($options['additional_rows']))
        $options['additional_rows'] = array();
    $options['additional_rows'][] = array(
        'position' => 'top_of_list',
        'value' => '<div class="information">' . sprintf($txt['bshbm_hidden_count'], $n) . '</div>',
    );
}

/** integrate_credits */
function bshbm_credits()
{
    global $context, $txt;
    loadLanguage('BsHideBannedMembers');
    $context['copyrights']['mods'][] = sprintf($txt['bshbm_credits'], $txt['bshbm_by']);
}
