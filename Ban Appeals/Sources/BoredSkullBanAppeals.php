<?php
/**
 * BoredSkull Ban Appeals 1.2.0. ISC Licence.
 * Hooks only. SMF loads this file on every page, so everything else lives in
 * BoredSkullBanAppeals-Core.php and BoredSkullBanAppeals-Staff.php and is loaded when needed.
 */
if (!defined('SMF')) die('No direct access');
define('BSBA_VERSION','1.2.0');

function BSBA_text($key){global $txt;return $txt['bsba_'.$key]??$key;}
function BSBA_escape($value){return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function BSBA_public_url(){global $boardurl;return rtrim($boardurl,'/').'/ban-appeal.php';}

function BSBA_actions(&$actions){$actions['bsbanappeals']=array('BoredSkullBanAppeals-Staff.php','BSBA_staff');}

/** Runs once the menu is built, cached or not: open-appeal count for staff, appeal link for banned visitors. */
function BSBA_current_action(&$current_action){
 global $context,$modSettings,$scripturl,$txt;
 if($current_action==='home' && ($_REQUEST['action']??'')==='bsbanappeals')$current_action='moderate';
 $open=(int)($modSettings['bsba_open']??0);
 if($open>0 && !empty($context['menu_buttons']['moderate']) && allowedTo('manage_bans')){
  loadLanguage('BoredSkullBanAppeals');
  $button=&$context['menu_buttons']['moderate'];
  $button['sub_buttons']['bsbanappeals']=array('title'=>BSBA_text('title'),'href'=>$scripturl.'?action=bsbanappeals','show'=>true,'amt'=>$open);
  $button['amt']=(int)($button['amt']??0)+$open;
 }
 if(empty($_SESSION['ban']) || empty($modSettings['bsba_enabled']) || empty($modSettings['bsba_ban_link']))return;
 $on_error=isset($context['error_message']) && (isset($_SESSION['ban']['cannot_access']) || isset($_SESSION['ban']['cannot_login']));
 if(!$on_error && !isset($_SESSION['ban']['cannot_post']))return;
 loadLanguage('BoredSkullBanAppeals');
 $link='<br><a href="'.BSBA_escape(BSBA_public_url()).'">'.BSBA_escape(BSBA_text('ban_link_text')).'</a>';
 if($on_error)$context['error_message'].=$link;
 // The posting-ban notice goes through sprintf().
 elseif(isset($txt['you_are_post_banned']))$txt['you_are_post_banned'].=str_replace('%','%%',$link);
}

function BSBA_admin_areas(&$areas){
 loadLanguage('BoredSkullBanAppeals');
 $areas['config']['areas']['modsettings']['subsections']['bsbanappeals']=array(BSBA_text('title'));
}
function BSBA_admin_tab(&$subActions){
 // Tab data is rebuilt by SMF after this hook, so the description is set on the settings page itself.
 $subActions['bsbanappeals']='BSBA_settings';
}
function BSBA_settings($return_config=false){
 global $sourcedir;
 require_once($sourcedir.'/BoredSkullBanAppeals-Staff.php');
 return BSBA_settings_page($return_config);
}
/** Moderation Center entry with an open-appeal count. */
function BSBA_moderate_areas(&$areas){
 global $modSettings;
 $open=(int)($modSettings['bsba_open']??0);
 if(empty($modSettings['bsba_enabled']) && !$open)return;
 loadLanguage('BoredSkullBanAppeals');
 $entry=array('label'=>BSBA_text('title'),'function'=>'BSBA_staff','file'=>'BoredSkullBanAppeals-Staff.php','icon'=>'ban','permission'=>array('manage_bans'));
 if($open)$entry['amt']=$open;
 if(isset($areas['members']['areas']))$areas['members']['areas']['bsbanappeals']=$entry;
 elseif(isset($areas['main']['areas']))$areas['main']['areas']['bsbanappeals']=$entry;
}
function BSBA_credits(){global $context,$txt;loadLanguage('BoredSkullBanAppeals');$context['credits_modifications'][]=sprintf($txt['bsba_credits'],BSBA_VERSION,$txt['by']);}
function BSBA_daily(){
 global $sourcedir;
 require_once($sourcedir.'/BoredSkullBanAppeals-Core.php');
 BSBA_daily_cleanup();
}
