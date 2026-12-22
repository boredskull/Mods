<?php
/** Who's Replying: settings, member options, credits and clean-up. ISC licence. */
if (!defined('SMF')) die('No direct access...');

function BSWR_admin_areas(&$areas) {
    global $txt;
    if (!isset($areas['config']['areas']['modsettings'])) return;
    loadLanguage('BoredSkullWhosReplying');
    $areas['config']['areas']['modsettings']['subsections']['bswr'] = array($txt['bswr_title']);
}
function BSWR_credits() {
    global $context, $txt;
    loadLanguage('BoredSkullWhosReplying');
    $context['credits_modifications'][] = sprintf($txt['bswr_credits'], BSWR_VERSION, $txt['by']);
}
function BSWR_setting_tab(&$subActions) { $subActions['bswr'] = 'BSWR_admin_settings'; }
/** Each member's own choices, on their Look and Layout page. SMF saves them by itself. */
function BSWR_theme_options() {
    global $context, $txt, $modSettings;
    if (!BSWR_is_enabled()) return;
    $live = !empty($modSettings['bswr_live']);
    $always = BSWR_presence_on() && !empty($modSettings['bswr_allow_always']);
    if (!$live && !$always) return;
    loadLanguage('BoredSkullWhosReplying');
    $context['theme_options'][] = $txt['bswr_section_live'];
    if ($live) $context['theme_options'][] = array('id'=>'bswr_live_pref', 'label'=>$txt['bswr_pref'], 'default'=>true, 'options'=>array(
        ''=>$txt['bswr_pref_default'], 'bar'=>$txt['bswr_pref_bar'], 'auto'=>$txt['bswr_pref_auto'], 'off'=>$txt['bswr_pref_off']));
    if ($always) $context['theme_options'][] = array('id'=>'bswr_always', 'label'=>$txt['bswr_pref_always'], 'default'=>true);
}
function BSWR_admin_settings() {
    global $context, $txt, $scripturl, $sourcedir;
    isAllowedTo('admin_forum');
    loadLanguage('BoredSkullWhosReplying+BoredSkullWhosReplyingAdmin');
    require_once($sourcedir . '/ManageServer.php');
    $limits = array('bswr_live_poll'=>array(10,120,20), 'bswr_sse_seconds'=>array(10,55,25), 'bswr_poll_seconds'=>array(10,60,20), 'bswr_ttl_seconds'=>array(60,180,75), 'bswr_max_users'=>array(1,20,8));
    $int = function ($key, $note = '') use ($limits, $txt) { return array('int', $key, 'subtext'=>$note === '' ? '' : $txt[$note], 'min'=>$limits[$key][0], 'max'=>$limits[$key][1]); };
    $config = array(
        array('check','bswr_enabled'),
        array('boards','bswr_boards'),
        array('title','bswr_section_live'),
        array('check','bswr_live','subtext'=>$txt['bswr_live_desc']),
        array('select','bswr_live_mode',array('bar'=>$txt['bswr_live_mode_bar'],'auto'=>$txt['bswr_live_mode_auto']),'subtext'=>$txt['bswr_live_mode_desc']),
        array('check','bswr_live_counts','subtext'=>$txt['bswr_live_counts_desc']),
        $int('bswr_live_poll','bswr_live_poll_desc'),
        array('check','bswr_live_background','subtext'=>$txt['bswr_live_background_desc']),
        array('check','bswr_live_guests','subtext'=>$txt['bswr_live_guests_desc']),
        array('check','bswr_sse','subtext'=>$txt['bswr_sse_desc']),
        $int('bswr_sse_seconds','bswr_sse_seconds_desc'),
        array('title','bswr_section_presence'),
        array('check','bswr_presence','subtext'=>$txt['bswr_presence_desc']),
        array('check','bswr_show_viewers'),
        $int('bswr_poll_seconds','bswr_poll_explain'),
        $int('bswr_ttl_seconds','bswr_ttl_explain'),
        $int('bswr_max_users'),
        array('check','bswr_full_editor','subtext'=>$txt['bswr_full_editor_desc']),
        array('check','bswr_allow_always','subtext'=>$txt['bswr_allow_always_desc']),
        array('check','bswr_profile_links'),
    );
    // SMF rebuilds the tabs after the hook that adds this one, so the description goes in here.
    if (!empty($context['admin_menu_name'])) $context[$context['admin_menu_name']]['tab_data']['tabs']['bswr'] = array('label'=>$txt['bswr_title'], 'description'=>$txt['bswr_admin_desc']);
    $context['page_title'] = $context['settings_title'] = $txt['bswr_title'];
    $context['post_url'] = $scripturl . '?action=admin;area=modsettings;sa=bswr;save';
    if (isset($_GET['save'])) {
        checkSession();
        foreach ($limits as $key => $limit) $_POST[$key] = min($limit[1], max($limit[0], (int)($_POST[$key] ?? $limit[2])));
        if (!in_array($_POST['bswr_live_mode'] ?? '', array('bar','auto'), true)) $_POST['bswr_live_mode'] = 'bar';
        saveDBSettings($config);
        $_SESSION['adm-save'] = true;
        redirectexit('action=admin;area=modsettings;sa=bswr');
    }
    prepareDBSettingContext($config);
}
function BSWR_daily_cleanup() {
    global $smcFunc;
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bswr_presence WHERE updated_at < {int:older}', array('older'=>time()-86400));
}
