<?php
/** Ban Appeals 1.2.0: shared helpers, the public appeal form, member case page, emails and daily clean-up. */
if (!defined('SMF')) die('No direct access');
require_once(__DIR__.'/BoredSkullBanAppeals.php');

function BSBA_row($sql, $args = array()) {
 global $smcFunc;
 $r=$smcFunc['db_query']('', $sql, $args);
 $row=$smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r); return $row ?: null;
}
function BSBA_rows($sql,$args=array()) {
 global $smcFunc; $r=$smcFunc['db_query']('', $sql,$args); $out=array();
 while($row=$smcFunc['db_fetch_assoc']($r))$out[]=$row;
 $smcFunc['db_free_result']($r); return $out;
}
/** Text typed into the mod: escape it, but show emoji that SMF stored as codes. */
function BSBA_show($value){return preg_replace('/&amp;#(\d{3,7});/','&#$1;',BSBA_escape($value));}
/** Text SMF itself already encoded, such as names and ban reasons. */
function BSBA_show_smf($value){return BSBA_escape(html_entity_decode((string)$value,ENT_QUOTES,'UTF-8'));}
/** Browsers count a line break as one character but send two. Count and store it as one. */
function BSBA_input($value){return is_string($value)?trim(str_replace(array("\r\n","\r"),"\n",$value)):'';}
function BSBA_length($text){global $smcFunc;return isset($smcFunc['strlen'])?$smcFunc['strlen']($text):mb_strlen($text,'UTF-8');}
function BSBA_begin(){global $smcFunc;if(!$smcFunc['db_transaction']('begin'))throw new RuntimeException(BSBA_text('transaction_failed'));}
function BSBA_commit(){global $smcFunc;if(!$smcFunc['db_transaction']('commit'))throw new RuntimeException(BSBA_text('transaction_failed'));}
function BSBA_rollback(){global $smcFunc;$smcFunc['db_transaction']('rollback');}
function BSBA_log($message){if(function_exists('log_error'))log_error('Ban Appeals '.$message);}
/** The open count is a setting, which SMF has already loaded on every page. Only written when it changes. */
function BSBA_sync_open($open=null){
 global $modSettings;
 if($open===null){$row=BSBA_row('SELECT COUNT(*) AS total FROM {db_prefix}bsba_appeals WHERE status={string:open}',array('open'=>'open'));$open=(int)($row['total']??0);}
 if($open!==(int)($modSettings['bsba_open']??0))updateSettings(array('bsba_open'=>$open));
}
/** Note kinds: 0 private staff note, 1 message to the member, 2 reply from the member, 9 saved replies (id_appeal 0). */
function BSBA_add_note($appeal,$member,$author,$body,$kind=0){
 global $smcFunc;
 if(!$smcFunc['db_insert']('','{db_prefix}bsba_notes',array('id_appeal'=>'int','id_member'=>'int','id_author'=>'int','kind'=>'int','body'=>'string','created_at'=>'int'),array($appeal,$member,$author,$kind,$body,time()),array('id_note'),1))
  throw new RuntimeException(BSBA_text('note_failed'));
}
function BSBA_token_hash($token) { return hash_hmac('sha256',$token,get_auth_secret()); }
/**
 * CSRF check for the public page. SMF does not save sessions for visitors who arrive without
 * cookies, so this pairs its own cookie with a signed form field instead.
 */
function BSBA_csrf(){
 global $boardurl;
 static $cookie=null;
 if($cookie===null){
  $cookie=$_COOKIE['bsba_csrf']??'';
  if(!is_string($cookie) || !preg_match('/^[a-f0-9]{48}$/D',$cookie)){
   $cookie=bin2hex(random_bytes(24));
   setcookie('bsba_csrf',$cookie,array('expires'=>0,'path'=>'/','secure'=>stripos($boardurl,'https://')===0,'httponly'=>true,'samesite'=>'Lax'));
  }
 }
 return BSBA_token_hash('form:'.$cookie);
}
function BSBA_check_csrf(){
 $cookie=$_COOKIE['bsba_csrf']??null;$field=$_POST['csrf']??null;
 if(!is_string($cookie) || !is_string($field) || !hash_equals(BSBA_token_hash('form:'.$cookie),$field))throw new RuntimeException(BSBA_text('csrf_error'));
}
function BSBA_active_ban($member) {
 return BSBA_row('SELECT bi.id_ban_group, bg.name AS ban_name, bg.reason, bg.notes AS ban_notes, bg.expire_time, bg.cannot_access, bg.cannot_post, bg.cannot_login
 FROM {db_prefix}ban_items AS bi
 INNER JOIN {db_prefix}ban_groups AS bg ON (bg.id_ban_group=bi.id_ban_group)
 WHERE bi.id_member={int:member} AND (bg.cannot_access={int:one} OR bg.cannot_login={int:one} OR bg.cannot_post={int:one})
 AND (bg.expire_time IS NULL OR bg.expire_time>{int:now})
 ORDER BY bg.cannot_access DESC, bg.cannot_login DESC, CASE WHEN bg.expire_time IS NULL THEN 1 ELSE 0 END DESC, bg.expire_time DESC LIMIT 1',array('member'=>$member,'one'=>1,'now'=>time()));
}
function BSBA_active_group_for_member($member, $group) {
 return BSBA_row('SELECT bg.id_ban_group, bg.reason, bg.expire_time, bg.cannot_access, bg.cannot_login, bg.cannot_post
  FROM {db_prefix}ban_items AS bi INNER JOIN {db_prefix}ban_groups AS bg ON (bg.id_ban_group=bi.id_ban_group)
  WHERE bi.id_member={int:member} AND bi.id_ban_group={int:group}
   AND (bg.cannot_access={int:one} OR bg.cannot_login={int:one} OR bg.cannot_post={int:one})
   AND (bg.expire_time IS NULL OR bg.expire_time>{int:now}) LIMIT 1 FOR UPDATE',
  array('member'=>$member,'group'=>$group,'one'=>1,'now'=>time()));
}
function BSBA_identity_hash($email) { return BSBA_token_hash(strtolower(trim((string)$email))); }
function BSBA_find_member($username,$email){
 global $smcFunc;
 $name=$smcFunc['htmlspecialchars'](trim($username),ENT_QUOTES);$email=trim($email);
 if($name===''||strlen($username)>320||$smcFunc['strlen']($name)>80||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>255)return null;
 // MySQL ignores capitals by itself and can then use the name indexes; PostgreSQL has to be told.
 $where=!empty($smcFunc['db_case_sensitive'])
  ?'(LOWER(member_name)=LOWER({string:username}) OR LOWER(real_name)=LOWER({string:username})) AND LOWER(email_address)=LOWER({string:email})'
  :'(member_name={string:username} OR real_name={string:username}) AND email_address={string:email}';
 return BSBA_row('SELECT id_member FROM {db_prefix}members WHERE '.$where.' LIMIT 1',array('username'=>$name,'email'=>$email));
}
function BSBA_public_request($username,$email,$reason) {
 global $smcFunc,$sourcedir;
 if (!BSBA_reason_ok($reason)) throw new RuntimeException(BSBA_text('length_error'));
 $member=BSBA_find_member($username,$email);
 if(!$member)return;
 $member_id=(int)$member['id_member'];
 BSBA_begin();
 try {
  $member=BSBA_row('SELECT id_member,email_address,lngfile FROM {db_prefix}members WHERE id_member={int:id} FOR UPDATE',array('id'=>$member_id));
  $ban=$member?BSBA_active_ban($member_id):null;
  if(!$member||!$ban||!hash_equals(BSBA_identity_hash($email),BSBA_identity_hash($member['email_address']))) {BSBA_rollback();return;}
  $group_id=(int)$ban['id_ban_group'];
  $args=array('member'=>$member_id,'group'=>$group_id);
  $existing=BSBA_row('SELECT id_appeal,status,updated_at FROM {db_prefix}bsba_appeals WHERE id_member={int:member} AND id_ban_group={int:group} LIMIT 1',$args);
  $pending=BSBA_row('SELECT id_request,created_at FROM {db_prefix}bsba_requests WHERE id_member={int:member} AND id_ban_group={int:group} LIMIT 1',$args);
  if(($existing && !BSBA_can_reappeal($existing))||($pending && (int)$pending['created_at']>time()-900)) {BSBA_rollback();return;}
  $token=bin2hex(random_bytes(32));$hash=BSBA_token_hash($token);
  $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsba_requests WHERE id_member={int:member} AND id_ban_group={int:group}',$args);
  $id=$smcFunc['db_insert']('', '{db_prefix}bsba_requests',array('id_member'=>'int','id_ban_group'=>'int','token_hash'=>'string-64','appeal_text'=>'string','created_at'=>'int','expires_at'=>'int','email_hash'=>'string-64'),array($member_id,$group_id,$hash,$reason,time(),time()+3600,BSBA_identity_hash($member['email_address'])),array('id_request'),1);
  if(!$id)throw new RuntimeException('Verification request insert failed.');
  BSBA_commit();
 }catch(Throwable $e){BSBA_rollback();throw $e;}
 require_once($sourcedir.'/Subs-Post.php');
 $url=BSBA_public_url().'?verify='.rawurlencode($token);
 list($subject,$message)=BSBA_member_mail($member['lngfile']??'',function() use($url){ return array(BSBA_text('mail_subject'),sprintf(BSBA_text('mail_body'),BSBA_forum_name(),$url)); });
 if(!sendmail($member['email_address'],$subject,$message,null,null,false,0))
  $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsba_requests WHERE id_request={int:id} AND token_hash={string:hash}',array('id'=>$id,'hash'=>$hash));
}
/** Read-only verification lookup, safe for mail-scanner GET requests. */
function BSBA_verification_request($token) {
 if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D',$token)) return null;
 return BSBA_row('SELECT * FROM {db_prefix}bsba_requests WHERE token_hash={string:hash} AND expires_at>{int:now} LIMIT 1',
  array('hash'=>BSBA_token_hash($token),'now'=>time()));
}
/** Returns the member's private case link, or false. */
function BSBA_public_verify($token) {
 global $smcFunc,$modSettings;
 $row=BSBA_verification_request($token);
 if (!$row) return false;
 $member_id=(int)$row['id_member']; $group_id=(int)$row['id_ban_group'];
 // The account owner must still have the same registered email and an active matching ban.
 BSBA_begin();
 try {
  // Keep the mailbox binding and ban eligibility stable while the appeal is recorded.
  $member=BSBA_row('SELECT id_member,email_address FROM {db_prefix}members WHERE id_member={int:id} FOR UPDATE',array('id'=>$member_id));
  if (!$member || !hash_equals((string)$row['email_hash'],BSBA_identity_hash($member['email_address'])))
   throw new RuntimeException(BSBA_text('email_changed'));
  if (!BSBA_active_group_for_member($member_id,$group_id)) throw new RuntimeException(BSBA_text('inactive_ban'));
  // Consume the verification token exactly once even if simultaneous requests arrive.
  $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsba_requests WHERE id_request={int:id} AND token_hash={string:hash} AND expires_at>{int:now}',
   array('id'=>(int)$row['id_request'],'hash'=>BSBA_token_hash($token),'now'=>time()));
  if ((int)$smcFunc['db_affected_rows']()!==1) throw new RuntimeException(BSBA_text('consumed'));
  $existing=BSBA_row('SELECT * FROM {db_prefix}bsba_appeals WHERE id_member={int:member} AND id_ban_group={int:group} LIMIT 1 FOR UPDATE',array('member'=>$member_id,'group'=>$group_id));
  $action='submitted';
  if ($existing) {
   // A permitted re-appeal reopens the same case; the earlier appeal and decision are kept as a system note.
   if (!BSBA_can_reappeal($existing)) throw new RuntimeException(BSBA_text('consumed'));
   $history=sprintf(BSBA_text('previous_appeal'),BSBA_text('status_'.$existing['status']),gmdate('Y-m-d H:i',(int)$existing['updated_at']),$existing['appeal_text'],$existing['decision_note']!==''?$existing['decision_note']:'-');
   BSBA_add_note((int)$existing['id_appeal'],$member_id,0,$history);
   $smcFunc['db_query']('', 'UPDATE {db_prefix}bsba_appeals SET appeal_text={string:text},status={string:open},id_reviewer=0,decision_note={string:blank},waiting=0,updated_at={int:now} WHERE id_appeal={int:id} AND status={string:old}',
    array('text'=>$row['appeal_text'],'open'=>'open','blank'=>'','now'=>time(),'id'=>(int)$existing['id_appeal'],'old'=>$existing['status']));
   if ((int)$smcFunc['db_affected_rows']()!==1) throw new RuntimeException(BSBA_text('appeal_save_failed'));
   $action='resubmitted';$case=(int)$existing['id_appeal'];$opened=(int)$existing['created_at'];
  } else {
   $appeal_insert=$smcFunc['db_insert']('', '{db_prefix}bsba_appeals',array('id_member'=>'int','id_ban_group'=>'int','appeal_text'=>'string','status'=>'string-20','decision_note'=>'string','created_at'=>'int','updated_at'=>'int'),
    array($member_id,$group_id,$row['appeal_text'],'open','',$opened=time(),$opened),array('id_appeal'),1);
   if (!$appeal_insert) throw new RuntimeException(BSBA_text('appeal_save_failed'));
   $case=(int)$appeal_insert;
  }
  BSBA_event_record(0,$member_id,$group_id,$action,BSBA_text('email_verified'));
  BSBA_commit();
 } catch(Throwable $e) { BSBA_rollback(); return false; }
 BSBA_sync_open();
 BSBA_event_notify(0,$member_id,$group_id,$action,BSBA_text('email_verified'));
 $url=BSBA_case_url($case,$opened,$member['email_address']);
 try{
  if(!empty($modSettings['bsba_notify_member']))BSBA_mail_member($member_id,$url,'receipt');
  BSBA_notify_staff($case,$member_id,'staff');
 }catch(Throwable $e){BSBA_log('notification: '.$e->getMessage());}
 return $url;
}
/** Private link to a member's own case. It stops working if the account's email address changes. */
function BSBA_case_key($id,$created,$email){return BSBA_token_hash('case:'.(int)$id.':'.(int)$created.':'.BSBA_identity_hash($email));}
function BSBA_case_url($id,$created,$email){return BSBA_public_url().'?case='.(int)$id.'&key='.BSBA_case_key($id,$created,$email);}
function BSBA_public_case($id,$key){
 if(!is_string($id) || !ctype_digit($id) || strlen($id)>9 || !is_string($key) || !preg_match('/^[a-f0-9]{64}$/D',$key))return null;
 $case=BSBA_row('SELECT a.id_appeal,a.id_member,a.id_ban_group,a.appeal_text,a.status,a.waiting,a.id_assignee,a.created_at,a.updated_at,m.email_address
  FROM {db_prefix}bsba_appeals AS a INNER JOIN {db_prefix}members AS m ON (m.id_member=a.id_member) WHERE a.id_appeal={int:id}',array('id'=>(int)$id));
 return $case && hash_equals(BSBA_case_key($case['id_appeal'],$case['created_at'],$case['email_address']),$key)?$case:null;
}
function BSBA_case_messages($id){
 return BSBA_rows('SELECT kind,body,created_at FROM {db_prefix}bsba_notes WHERE id_appeal={int:id} AND kind IN ({array_int:kinds}) ORDER BY id_note',array('id'=>(int)$id,'kinds'=>array(1,2)));
}
/** One reply for each question from staff, so a case can't be flooded. */
function BSBA_member_reply($case,$text){
 global $smcFunc;
 $length=BSBA_length($text);
 if($length<1 || $length>2000)throw new RuntimeException(BSBA_text('reply_length'));
 $id=(int)$case['id_appeal'];$member=(int)$case['id_member'];$group=(int)$case['id_ban_group'];
 BSBA_begin();
 try{
  $smcFunc['db_query']('','UPDATE {db_prefix}bsba_appeals SET waiting=2,updated_at={int:now} WHERE id_appeal={int:id} AND status={string:open} AND waiting=1',array('now'=>time(),'id'=>$id,'open'=>'open'));
  if((int)$smcFunc['db_affected_rows']()!==1)throw new RuntimeException(BSBA_text('reply_closed'));
  BSBA_add_note($id,$member,$member,$text,2);
  BSBA_event_record($member,$member,$group,'member_reply',$text);
  BSBA_commit();
 }catch(Throwable $e){BSBA_rollback();throw $e;}
 BSBA_event_notify($member,$member,$group,'member_reply',$text);
 try{BSBA_notify_staff($id,$member,'staff_reply',(int)$case['id_assignee']);}catch(Throwable $e){BSBA_log('notification: '.$e->getMessage());}
}
function BSBA_event_record($actor,$member,$ban,$action,$detail) {
 global $smcFunc;
 $result=$smcFunc['db_insert']('', '{db_prefix}bsba_events',array('id_actor'=>'int','id_member'=>'int','id_ban_group'=>'int','action'=>'string-40','details'=>'string','created_at'=>'int'),
  array($actor,$member,$ban,$action,$detail,time()),array('id_event'),1);
 if (!$result) throw new RuntimeException(BSBA_text('audit_failed'));
 return $result;
}
function BSBA_event_notify($actor,$member,$ban,$action,$detail) {
 // Other mods must not be able to undo a completed decision.
 try{call_integration_hook('integrate_bsba_event',array($actor,$member,$ban,$action,$detail));}
 catch(Throwable $e){BSBA_log('integration: '.$e->getMessage());}
}
function BSBA_event($actor,$member,$ban,$action,$detail) {
 BSBA_event_record($actor,$member,$ban,$action,$detail);
 BSBA_event_notify($actor,$member,$ban,$action,$detail);
}
function BSBA_daily_cleanup(){
 global $smcFunc,$modSettings;
 $smcFunc['db_query']('','DELETE FROM {db_prefix}bsba_requests WHERE expires_at<{int:now}',array('now'=>time()));
 $smcFunc['db_query']('','DELETE FROM {db_prefix}bsba_rate_buckets WHERE window_start<{int:cutoff}',array('cutoff'=>time()-7200));
 $days=(int)($modSettings['bsba_keep_days']??0);
 if($days<1)return;
 // Clear what was written but keep the case and its outcome, so "one appeal per ban" still holds.
 $old=BSBA_rows('SELECT id_appeal,id_member,id_ban_group FROM {db_prefix}bsba_appeals WHERE status<>{string:open} AND updated_at<{int:cutoff} AND appeal_text<>{string:blank} ORDER BY updated_at LIMIT 200',array('open'=>'open','cutoff'=>time()-$days*86400,'blank'=>''));
 foreach($old as $a){
  $args=array('id'=>(int)$a['id_appeal'],'member'=>(int)$a['id_member'],'group'=>(int)$a['id_ban_group'],'blank'=>'');
  $smcFunc['db_query']('','DELETE FROM {db_prefix}bsba_notes WHERE id_appeal={int:id}',$args);
  $smcFunc['db_query']('','UPDATE {db_prefix}bsba_events SET details={string:blank} WHERE id_member={int:member} AND id_ban_group={int:group}',$args);
  $smcFunc['db_query']('','UPDATE {db_prefix}bsba_appeals SET appeal_text={string:blank},decision_note={string:blank} WHERE id_appeal={int:id}',$args);
 }
}
/** Count one hit against each scope for this hour. False if any is over its limit. */
function BSBA_rate_hit($scopes){
 global $smcFunc;
 $start=(int)(floor(time()/3600)*3600);
 $limits=array();
 foreach($scopes as $scope=>$limit)$limits[BSBA_token_hash($scope)]=$limit;
 BSBA_begin();
 try{
  foreach($limits as $hash=>$limit){
   $args=array('hash'=>$hash,'start'=>$start,'limit'=>$limit);
   $smcFunc['db_insert']('ignore','{db_prefix}bsba_rate_buckets',array('scope_hash'=>'string-64','window_start'=>'int','hits'=>'int'),array($hash,$start,0),array('scope_hash','window_start'));
   $smcFunc['db_query']('', 'UPDATE {db_prefix}bsba_rate_buckets SET hits=hits+1 WHERE scope_hash={string:hash} AND window_start={int:start} AND hits<{int:limit}',$args);
   if((int)$smcFunc['db_affected_rows']()!==1){BSBA_rollback();return false;}
  }
  BSBA_commit();
  return true;
 }catch(Throwable $e){BSBA_rollback();throw $e;}
}
/** Limit by email whether or not the account exists, plus a higher ceiling for a shared IP. */
function BSBA_rate_allow($ip,$email){return BSBA_rate_hit(array('ip:'.$ip=>60,'email:'.strtolower(trim($email))=>3));}
function BSBA_queue_key(){return hash_hmac('sha256','bsba-background-v1',get_auth_secret(),true);}
function BSBA_pack_request($username,$email,$reason){
 $nonce=random_bytes(12);$tag='';
 $data=json_encode(array('username'=>$username,'email'=>$email,'reason'=>$reason,'created'=>time()),JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
 $encrypted=openssl_encrypt($data,'aes-256-gcm',BSBA_queue_key(),OPENSSL_RAW_DATA,$nonce,$tag,'BSBA request',16);
 if($encrypted===false)throw new RuntimeException('Encryption failed.');
 return base64_encode($nonce.$tag.$encrypted);
}
function BSBA_unpack_request($packed){
 $raw=base64_decode($packed,true);if($raw===false||strlen($raw)<29)return null;
 $data=openssl_decrypt(substr($raw,28),'aes-256-gcm',BSBA_queue_key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'BSBA request');
 if($data===false)return null;
 $r=json_decode($data,true);return is_array($r)&&isset($r['created'],$r['username'],$r['email'],$r['reason'])&&$r['created']>=time()-3600?$r:null;
}
function BSBA_enqueue_request($username,$email,$reason){
 global $smcFunc;
 $payload=json_encode(array('encrypted'=>BSBA_pack_request($username,$email,$reason)),JSON_THROW_ON_ERROR);
 $id=$smcFunc['db_insert']('', '{db_prefix}background_tasks',array('task_file'=>'string','task_class'=>'string','task_data'=>'string','claimed_time'=>'int'),array('$sourcedir/tasks/BSBA-Verify.php','BSBA_Verify_Background',$payload,0),array('id_task'),1);
 if(!$id)throw new RuntimeException('Queue unavailable.');
}
function BSBA_forum_name(){ global $mbname,$context; return un_htmlspecialchars((string)($context['forum_name']??$mbname??'')); }
function BSBA_reason_ok($reason){$length=BSBA_length($reason);return $length>=30 && $length<=6000 && strlen($reason)<=24000;}
/** A closed case may be reopened by the member after the configured waiting period (0 = never). */
function BSBA_can_reappeal($appeal){
 global $modSettings;
 $days=(int)($modSettings['bsba_reappeal_days']??0);
 return $days>0 && in_array($appeal['status'],array('denied','shortened','closed'),true) && (int)$appeal['updated_at']<=time()-$days*86400;
}
/** Build mail text in the recipient's language, then restore the current language. */
function BSBA_member_mail($lang,$build){
 global $language,$user_info;
 $lang=preg_match('/^[a-z0-9_-]+$/i',(string)$lang)?$lang:'';
 $target=$lang!==''?$lang:$language;
 $current=$user_info['language']??$language;
 if($target!==$current)loadLanguage('BoredSkullBanAppeals',$target,false,true); else loadLanguage('BoredSkullBanAppeals');
 try { return $build(); }
 finally { if($target!==$current)loadLanguage('BoredSkullBanAppeals',$current,false,true); }
}
/** Email a member about their case. $type: receipt, question or decision. Queued, so the page doesn't wait. */
function BSBA_mail_member($member_id,$url,$type,$text='',$choice='',$expiry=0){
 global $sourcedir;
 $m=BSBA_row('SELECT email_address,lngfile,real_name FROM {db_prefix}members WHERE id_member={int:id}',array('id'=>(int)$member_id));
 if(!$m||$m['email_address']==='')return;
 require_once($sourcedir.'/Subs-Post.php');
 list($subject,$body)=BSBA_member_mail($m['lngfile'],function() use($m,$url,$type,$text,$choice,$expiry){
  $forum=BSBA_forum_name();
  if($type==='decision')$main=$choice==='shorten'?sprintf(BSBA_text('outcome_shorten'),gmdate('Y-m-d H:i',(int)$expiry).' UTC'):BSBA_text('outcome_'.$choice);
  $body=sprintf(BSBA_text($type.'_mail_body'),un_htmlspecialchars($m['real_name']),$forum,$type==='decision'?$main:$text);
  if($type==='decision' && $text!=='')$body.="\n\n".BSBA_text('decision_mail_reply')."\n".$text;
  return array(sprintf(BSBA_text($type.'_mail_subject'),$forum),$body."\n\n".BSBA_text($type==='question'?'mail_reply_link':'mail_case_link')."\n".$url);
 });
 sendmail($m['email_address'],$subject,$body,null,null,false,3);
}
/** Tell the assigned reviewer, or administrators if nobody is assigned. One message for each language. */
function BSBA_notify_staff($case,$member_id,$type,$assignee=0){
 global $modSettings,$scripturl,$sourcedir;
 if(empty($modSettings['bsba_notify_staff']))return;
 $staff=$assignee?BSBA_rows('SELECT email_address,lngfile FROM {db_prefix}members WHERE id_member={int:id} AND is_activated=1',array('id'=>$assignee)):array();
 if(!$staff)$staff=BSBA_rows('SELECT email_address,lngfile FROM {db_prefix}members WHERE is_activated=1 AND (id_group=1 OR FIND_IN_SET(1,additional_groups)!=0) LIMIT 50');
 $languages=array();
 foreach($staff as $s)if($s['email_address']!=='')$languages[$s['lngfile']][]=$s['email_address'];
 if(!$languages)return;
 $member=BSBA_row('SELECT real_name FROM {db_prefix}members WHERE id_member={int:id}',array('id'=>(int)$member_id));
 require_once($sourcedir.'/Subs-Post.php');
 foreach($languages as $language=>$emails){
  list($subject,$body)=BSBA_member_mail($language,function() use($member,$scripturl,$case,$type){
   return array(sprintf(BSBA_text($type.'_mail_subject'),BSBA_forum_name()),sprintf(BSBA_text($type.'_mail_body'),un_htmlspecialchars((string)($member['real_name']??'?')),$scripturl.'?action=bsbanappeals;case='.$case));
  });
  sendmail($emails,$subject,$body,null,null,false,3);
 }
}
