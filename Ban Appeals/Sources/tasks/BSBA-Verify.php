<?php
if(!defined('SMF'))die('No direct access');
class BSBA_Verify_Background extends SMF_BackgroundTask
{
 public function execute(){
  global $sourcedir,$modSettings;
  if(empty($modSettings['bsba_enabled']))return true;
  // Background tasks run without a theme; language files and mail need it (as SMF's own tasks do).
  require_once($sourcedir.'/ScheduledTasks.php');
  loadEssentialThemeData();
  require_once($sourcedir.'/BoredSkullBanAppeals-Core.php');
  try{
   $r=BSBA_unpack_request($this->_details['encrypted']??'');
   if($r)BSBA_public_request($r['username'],$r['email'],$r['reason']);
  }catch(Throwable $e){BSBA_log('background verification request could not be processed.');}
  return true;
 }
}
