<?php
/** Public, email-verified Ban Appeals endpoint. No forum action bypass. */
$ssi_guest_access = true; // Only this standalone appeal endpoint needs guest access.
require_once(__DIR__.'/SSI.php');
require_once($sourcedir.'/BoredSkullBanAppeals-Core.php');
loadLanguage('BoredSkullBanAppeals');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
if(empty($modSettings['bsba_enabled'])){http_response_code(404);exit(BSBA_text('disabled'));}
$message='';$link='';$success=false;$confirm_token='';$case=null;$is_case=isset($_REQUEST['case']);
$is_post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
$field=function($name){return BSBA_input($_POST[$name]??'');};
// SMF's resolved peer address. Forwarded headers are not trusted here.
$ip=(string)($user_info['ip']??$_SERVER['REMOTE_ADDR']??'unknown');
if($is_case){
 $case=BSBA_public_case($_REQUEST['case'],$_REQUEST['key']??'');
 if(!$case)$message=BSBA_text('case_invalid');
 elseif($is_post){
  try{
   BSBA_check_csrf();
   if(!BSBA_rate_hit(array('ip:'.$ip=>60,'case:'.$case['id_appeal']=>10)))throw new RuntimeException(BSBA_text('rate_limit'));
   BSBA_member_reply($case,$field('reply'));
   $success=true;$message=BSBA_text('case_replied');
   $case['waiting']=2;
  }catch(Throwable $e){$message=in_array($e->getMessage(),array(BSBA_text('rate_limit'),BSBA_text('csrf_error'),BSBA_text('reply_length'),BSBA_text('reply_closed')),true)?$e->getMessage():BSBA_text('request_failed');}
 }
}elseif($is_post && isset($_POST['confirm_appeal'])){
 try{BSBA_check_csrf();$link=BSBA_public_verify($field('token'));$success=(bool)$link;$message=BSBA_text($success?'submitted':'verify_failed');}
 catch(Throwable $e){$message=$e->getMessage()===BSBA_text('csrf_error')?$e->getMessage():BSBA_text('verify_failed');}
 // A failed security check hasn't used the link up, so offer the button again.
 if(!$success && BSBA_verification_request($field('token')))$confirm_token=$field('token');
}elseif($is_post){
 try{
  BSBA_check_csrf();
  if(!empty($_POST['website']))throw new RuntimeException(BSBA_text('request_failed'));
  $username=$field('username');$email=$field('email');$reason=$field('reason');
  if($username===''||strlen($username)>320||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>255||!BSBA_reason_ok($reason))throw new RuntimeException(BSBA_text('invalid_request'));
  if(!BSBA_rate_allow($ip,$email))throw new RuntimeException(BSBA_text('rate_limit'));
  BSBA_enqueue_request($username,$email,$reason);
  $success=true;$message=BSBA_text('request_received');
 }catch(Throwable $e){$message=in_array($e->getMessage(),array(BSBA_text('rate_limit'),BSBA_text('invalid_request'),BSBA_text('csrf_error')),true)?$e->getMessage():BSBA_text('request_failed');}
}elseif(isset($_GET['verify'])){
 $token=is_string($_GET['verify'])?$_GET['verify']:'';
 if(BSBA_verification_request($token)){$confirm_token=$token;$message=BSBA_text('verify_valid');}
 else $message=BSBA_text('verify_invalid');
}
$e='BSBA_escape';$url=$e(BSBA_public_url());
$csrf='<input type="hidden" name="csrf" value="'.$e(BSBA_csrf()).'">';
$heading=BSBA_text($is_case?'case_heading':'heading');
echo '<!doctype html><html lang="'.$e($txt['lang_dictionary']??'en').'"'.(!empty($context['right_to_left'])?' dir="rtl"':'').'><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>'.$e($heading.' - '.BSBA_forum_name()).'</title><style>body{font:16px/1.5 system-ui,sans-serif;max-width:680px;margin:3rem auto;padding:0 1rem;color:#222}label{display:block;font-weight:600;margin-top:1rem}input,textarea{box-sizing:border-box;width:100%;padding:.65rem;border:1px solid #777;border-radius:5px;font:inherit}textarea{min-height:160px}button{margin-top:1.4rem;padding:.65rem 1.3rem}blockquote{margin:0 0 1rem;padding:.8rem 1rem;border-inline-start:4px solid #777;overflow-wrap:anywhere}.notice{padding:1rem;background:#eee;border-radius:6px;overflow-wrap:anywhere}.hp{position:absolute;left:-10000px}small{color:#555}a{color:#0645ad}@media (prefers-color-scheme:dark){body{background:#111;color:#ddd}input,textarea{background:#1c1c1c;color:#ddd;border-color:#555}.notice{background:#262626}small{color:#aaa}a{color:#8ab4f8}}</style></head><body><main><p><a href="'.$e($scripturl).'">'.$e(BSBA_forum_name()).'</a></p><h1>'.$e($heading).'</h1>';
if(!$is_case)echo '<p>'.$e(BSBA_text('intro1')).' <strong>'.$e(BSBA_text('intro2')).'</strong>. '.$e(BSBA_text('intro3')).'</p>';
if($message!=='')echo '<p class="notice" role="status">'.$e($message).($link!==''?'<br>'.$e(BSBA_text('case_follow')).' <a href="'.$e($link).'">'.$e(BSBA_text('case_heading')).'</a>':'').'</p>';
if($case){
 $quote=function($title,$time,$text){echo '<p><strong>'.BSBA_escape($title).'</strong> <small>'.BSBA_escape(strip_tags(timeformat((int)$time,false))).'</small></p><blockquote>'.nl2br(BSBA_show($text)).'</blockquote>';};
 echo '<p><strong>'.$e(BSBA_text('case_status')).'</strong> '.$e(BSBA_text('status_'.$case['status'])).'</p>';
 if($case['appeal_text']!=='')$quote(BSBA_text('case_text'),$case['created_at'],$case['appeal_text']);
 foreach(BSBA_case_messages($case['id_appeal']) as $m)$quote(BSBA_text((int)$m['kind']===1?'case_from_staff':'case_from_you'),$m['created_at'],$m['body']);
 if($case['status']==='open' && (int)$case['waiting']===1)echo '<form method="post" action="'.$url.'">'.$csrf.'<input type="hidden" name="case" value="'.(int)$case['id_appeal'].'"><input type="hidden" name="key" value="'.$e($_REQUEST['key']).'"><label for="reply">'.$e(BSBA_text('case_reply')).'</label><textarea id="reply" name="reply" maxlength="2000" required aria-describedby="reply_help">'.$e($field('reply')).'</textarea><small id="reply_help">'.$e(BSBA_text('case_reply_help')).'</small><button type="submit">'.$e(BSBA_text('case_reply_button')).'</button></form>';
}
if($confirm_token!=='')echo '<form method="post" action="'.$url.'">'.$csrf.'<input type="hidden" name="token" value="'.$e($confirm_token).'"><button type="submit" name="confirm_appeal" value="1">'.$e(BSBA_text('confirm')).'</button></form>';
if(!$is_case && ($is_post||!isset($_GET['verify'])) && !$success && !isset($_POST['confirm_appeal']))echo '<form method="post" action="'.$url.'">'.$csrf.'<div class="hp" aria-hidden="true"><label>'.$e(BSBA_text('website')).'<input name="website" tabindex="-1" autocomplete="off"></label></div><label for="username">'.$e(BSBA_text('account')).'</label><input id="username" name="username" required maxlength="80" autocomplete="username" value="'.$e($field('username')).'"><label for="email">'.$e(BSBA_text('email')).'</label><input id="email" type="email" name="email" maxlength="255" required autocomplete="email" value="'.$e($field('email')).'"><label for="reason">'.$e(BSBA_text('reason')).'</label><textarea id="reason" name="reason" minlength="30" maxlength="6000" required aria-describedby="reason_help">'.$e($field('reason')).'</textarea><small id="reason_help">'.$e(BSBA_text('reason_help')).'</small><button type="submit">'.$e(BSBA_text('request_button')).'</button></form>';
// The email is sent by SMF's task runner. Start it the way every forum page does, rather than waiting for somebody to visit one.
if($is_post && $success && empty($modSettings['cron_is_real_cron'])){$ts=time();$ts-=$ts%15;echo '<script>fetch('.json_encode($boardurl.'/cron.php?ts='.$ts,JSON_HEX_TAG).').catch(function(){});</script>';}
echo '</main></body></html>';
