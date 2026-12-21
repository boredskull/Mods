<?php
/** BoredSkull Member Spotlight 1.2.0 | ISC licence
 * The public page, and the history and opt-out on profiles. */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/BoredSkullMemberSpotlight-Lib.php');

function BSMS_public() {
    global $context,$user_info,$smcFunc,$txt;
    if (!BSMS_enabled()) fatal_lang_error('no_access',false);
    if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['bsms_optout'])) {
        if (!empty($user_info['is_guest']) || empty($user_info['id'])) fatal_lang_error('no_access',false);
        checkSession('post');
        if (!empty($_POST['bsms_optout_value'])) $smcFunc['db_insert']('ignore','{db_prefix}bsms_optouts',array('id_member'=>'int','opted_at'=>'int'),array((int)$user_info['id'],time()),array('id_member'));
        else $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsms_optouts WHERE id_member={int:id}',array('id'=>(int)$user_info['id']));
        redirectexit('action=profile;area=bsms;u='.(int)$user_info['id']);
    }
    loadTemplate('BoredSkullMemberSpotlight');
    loadCSSFile('member-spotlight.css', array('default_theme'=>true, 'minimize'=>false, 'seed'=>BSMS_VERSION), 'bsms');
    BSMS_lang_full();
    $context['page_title']=$txt['bsms_spotlight'];$context['sub_template']='bsms_public';
    $context['bsms_weekly']=BSMS_current('weekly');
    $context['bsms_monthly']=BSMS_current('monthly');
}
function BSMS_profile($memID) {
    global $context,$smcFunc,$user_info,$txt;
    if (!BSMS_enabled()) fatal_lang_error('no_access',false);
    BSMS_lang_full();
    loadTemplate('BoredSkullMemberSpotlight');
    loadCSSFile('member-spotlight.css', array('default_theme'=>true, 'minimize'=>false, 'seed'=>BSMS_VERSION), 'bsms');
    $context['page_title']=$txt['bsms_spotlight'];$context['sub_template']='bsms_profile';
    $context['bsms_member']=(int)$memID;
    $context['bsms_history']=BSMS_history($memID);
    $context['bsms_own']=(int)$user_info['id']===(int)$memID;
    $r=$smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}bsms_optouts WHERE id_member={int:id} LIMIT 1', array('id'=>(int)$memID));
    $context['bsms_opted_out']=(bool)$smcFunc['db_num_rows']($r);$smcFunc['db_free_result']($r);
    $context['bsms_optout_notice']=$txt['bsms_optout_notice'];
}
function BSMS_history($member_id) {
    global $smcFunc;
    $r=$smcFunc['db_query']('', 'SELECT period_key,selected_at,method FROM {db_prefix}bsms_selection_audit WHERE id_member={int:id} ORDER BY selected_at DESC LIMIT 30', array('id'=>(int)$member_id));
    $rows=array();while ($x=$smcFunc['db_fetch_assoc']($r)) $rows[]=$x;$smcFunc['db_free_result']($r);return $rows;
}
