<?php
/** BoredSkull Member Spotlight 1.2.0 | ISC licence
 * The board index, menus, daily maintenance and credits. */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/BoredSkullMemberSpotlight-Lib.php');

/** Register the item in the Configuration > Modification Settings dropdown.
 *  SMF builds this menu separately from ModifyModSettings()'s page tabs.
 */
function BSMS_admin_areas(&$admin_areas) {
    global $txt;
    if (!isset($admin_areas['config']['areas']['modsettings']['subsections']) ||
        !is_array($admin_areas['config']['areas']['modsettings']['subsections'])) return;
    BSMS_lang();
    $admin_areas['config']['areas']['modsettings']['subsections']['bsms'] = array($txt['bsms_spotlight']);
}
function BSMS_admin_tab(&$subActions) {
    global $context, $txt;
    BSMS_lang();
    $subActions['bsms'] = 'BSMS_admin';
    if (!empty($context['admin_menu_name'])) {
        $menu = $context['admin_menu_name'];
        $context[$menu]['tab_data']['tabs']['bsms'] = array(
            'label' => $txt['bsms_spotlight'],
            'description' => $txt['bsms_admin_desc'],
        );
    }
}
function BSMS_admin() {
    require_once(__DIR__ . '/BoredSkullMemberSpotlight-Admin.php');
    BSMS_admin_page();
}
function BSMS_profile_areas(&$areas) {
    global $txt;
    if (!BSMS_enabled()) return;
    BSMS_lang();
    $areas['info']['areas']['bsms'] = array('label' => $txt['bsms_spotlight'], 'icon' => 'members', 'file' => 'BoredSkullMemberSpotlight-Pages.php', 'function' => 'BSMS_profile', 'permission' => array('own' => 'is_not_guest', 'any' => 'profile_view'));
}
function BSMS_board_index() {
    global $context, $modSettings;
    if (!BSMS_enabled() || empty($modSettings['bsms_show_index'])) return;
    $featured = BSMS_featured();
    if (!$featured) return;
    BSMS_lang();
    loadTemplate('BoredSkullMemberSpotlight');
    loadCSSFile('member-spotlight.css', array('default_theme'=>true, 'minimize'=>false, 'seed'=>BSMS_VERSION), 'bsms');
    $context['bsms_featured'] = $featured;
    if (empty($context['info_center']) || !is_array($context['info_center'])) $context['info_center'] = array();
    $context['info_center'][] = array('tpl' => 'bsms_spotlight', 'txt' => 'bsms_spotlight');
}
function BSMS_daily() {
    if (!BSMS_enabled()) return;
    require_once(__DIR__ . '/BoredSkullMemberSpotlight-Admin.php');
    BSMS_lang_full();
    BSMS_rotate();
}
function BSMS_credits() {
    global $context, $txt;
    BSMS_lang();
    $context['credits_modifications'][] = sprintf($txt['bsms_credits'], BSMS_VERSION);
}
