<?php
/** Ban Appeals 1.2.0: settings page, staff queue, case pages and decisions. */
if (!defined('SMF')) die('No direct access');
require_once(__DIR__.'/BoredSkullBanAppeals-Core.php');

function BSBA_admin_permission(){if(!allowedTo('manage_bans'))fatal_lang_error('cannot_manage_bans',false);}

function BSBA_settings_page($return_config=false){
 global $context,$scripturl,$sourcedir,$smcFunc;
 isAllowedTo('admin_forum');
 require_once($sourcedir.'/ManageServer.php');
 loadLanguage('BoredSkullBanAppeals');
 $vars=array(
  array('check','bsba_enabled'),
  array('check','bsba_ban_link','subtext'=>BSBA_text('ban_link_desc')),
  array('check','bsba_allow_shortening'),
  '',
  array('check','bsba_notify_member','subtext'=>BSBA_text('notify_member_desc')),
  array('check','bsba_notify_staff','subtext'=>BSBA_text('notify_staff_desc')),
  '',
  array('int','bsba_reappeal_days','subtext'=>BSBA_text('reappeal_days_desc'),'min'=>0,'max'=>3650),
  array('int','bsba_keep_days','subtext'=>BSBA_text('keep_days_desc'),'min'=>0,'max'=>3650),
  '',
  array('callback','bsba_replies'),
 );
 if($return_config)return $vars;
 $url='action=admin;area=modsettings;sa=bsbanappeals';
 if(isset($_GET['save'])){
  checkSession('post');
  $save=array_filter($vars,function($v){return is_array($v)&&$v[0]!=='callback';});
  saveDBSettings($save);
  // Kept out of SMF's settings table, because that is loaded on every page.
  $replies=BSBA_input($_POST['bsba_replies']??'');
  $smcFunc['db_query']('','DELETE FROM {db_prefix}bsba_notes WHERE id_appeal=0 AND kind=9');
  if($replies!=='')BSBA_add_note(0,0,0,$smcFunc['substr']($replies,0,20000),9);
  $_SESSION['adm-save']=true;
  redirectexit($url);
 }
 if(!empty($context['admin_menu_name']))$context[$context['admin_menu_name']]['tab_data']['tabs']['bsbanappeals']=array('label'=>BSBA_text('title'),'description'=>BSBA_text('admin_desc'));
 $context['page_title']=$context['settings_title']=BSBA_text('title');
 $context['post_url']=$scripturl.'?'.$url.';save';
 $context['settings_message']='<a href="'.BSBA_escape($scripturl.'?action=bsbanappeals').'">'.BSBA_escape(BSBA_text('open_queue')).'</a> &bull; '.BSBA_escape(BSBA_text('public_url')).' <a href="'.BSBA_escape(BSBA_public_url()).'">'.BSBA_escape(BSBA_public_url()).'</a>';
 $context['bsba_replies_raw']=BSBA_replies_raw();
 loadTemplate('BoredSkullBanAppeals');
 prepareDBSettingContext($vars);
}
function BSBA_replies_raw(){$row=BSBA_row('SELECT body FROM {db_prefix}bsba_notes WHERE id_appeal=0 AND kind=9 LIMIT 1');return $row?$row['body']:'';}
/** Saved replies are separated by a line of three dashes. The first line of each is its name. */
function BSBA_saved_replies(){
 $out=array();
 foreach(preg_split('/^\s*-{3,}\s*$/m',BSBA_replies_raw()) as $block){
  $parts=explode("\n",trim($block),2);
  if(trim($parts[0])!=='' && trim($parts[1]??'')!=='')$out[]=array('name'=>trim($parts[0]),'text'=>trim($parts[1]));
 }
 return $out;
}

/** Everyone active who can actually open the queue: administrators and groups allowed to manage bans. */
function BSBA_staff_list(){
 global $sourcedir;
 require_once($sourcedir.'/Subs-Members.php');
 $ids=membersAllowedTo('manage_bans');
 return $ids?BSBA_rows('SELECT id_member,real_name FROM {db_prefix}members WHERE id_member IN ({array_int:ids}) AND is_activated=1 ORDER BY real_name',array('ids'=>$ids)):array();
}
function BSBA_open_case($id){
 $a=BSBA_row('SELECT * FROM {db_prefix}bsba_appeals WHERE id_appeal={int:id}',array('id'=>$id));
 if(!$a)throw new RuntimeException(BSBA_text('not_found'));
 return $a;
}
function BSBA_check_note($text){$text=BSBA_input($text);if(BSBA_length($text)>2000)throw new RuntimeException(BSBA_text('note_long'));return $text;}

function BSBA_staff_note($id,$text,$assignee){
 global $smcFunc,$user_info;
 BSBA_admin_permission();
 $appeal=BSBA_open_case($id);$text=BSBA_check_note($text);
 if($assignee===null)$assignee=(int)$appeal['id_assignee'];
 $changed=$assignee!==(int)$appeal['id_assignee'];
 if($changed && $assignee && !in_array($assignee,array_map('intval',array_column(BSBA_staff_list(),'id_member')),true))throw new RuntimeException(BSBA_text('assignee_group'));
 if($text==='' && !$changed)return;
 $member=(int)$appeal['id_member'];$group=(int)$appeal['id_ban_group'];$detail=$text!==''?$text:BSBA_text('assignment_updated');
 BSBA_begin();
 try{
  if($text!=='')BSBA_add_note($id,$member,$user_info['id'],$text);
  // updated_at on a closed case is the decision date. Re-appeals and clean-up count from it, so a note mustn't move it.
  $smcFunc['db_query']('','UPDATE {db_prefix}bsba_appeals SET id_assignee={int:assignee}'.($appeal['status']==='open'?',updated_at={int:now}':'').' WHERE id_appeal={int:id}',array('assignee'=>$assignee,'now'=>time(),'id'=>$id));
  BSBA_event_record($user_info['id'],$member,$group,'review_note',$detail);
  BSBA_commit();
 }catch(Throwable $e){BSBA_rollback();throw $e;}
 BSBA_event_notify($user_info['id'],$member,$group,'review_note',$detail);
}
/** Email the member a question. They answer once from their case page. */
function BSBA_staff_message($id,$text){
 global $smcFunc,$user_info;
 BSBA_admin_permission();
 $appeal=BSBA_open_case($id);$text=BSBA_check_note($text);
 if($text==='')throw new RuntimeException(BSBA_text('message_empty'));
 $member=(int)$appeal['id_member'];$group=(int)$appeal['id_ban_group'];
 $m=BSBA_row('SELECT email_address FROM {db_prefix}members WHERE id_member={int:id}',array('id'=>$member));
 if(!$m||$m['email_address']==='')throw new RuntimeException(BSBA_text('message_no_member'));
 BSBA_begin();
 try{
  $smcFunc['db_query']('','UPDATE {db_prefix}bsba_appeals SET waiting=1,updated_at={int:now} WHERE id_appeal={int:id} AND status={string:open}',array('now'=>time(),'id'=>$id,'open'=>'open'));
  if((int)$smcFunc['db_affected_rows']()!==1){
   // MySQL reports 0 when nothing changed, such as two messages within a second.
   $now=BSBA_open_case($id);if($now['status']!=='open')throw new RuntimeException(BSBA_text('closed'));
  }
  BSBA_add_note($id,$member,$user_info['id'],$text,1);
  BSBA_event_record($user_info['id'],$member,$group,'message',$text);
  BSBA_commit();
 }catch(Throwable $e){BSBA_rollback();throw $e;}
 BSBA_event_notify($user_info['id'],$member,$group,'message',$text);
 BSBA_mail_member($member,BSBA_case_url($id,$appeal['created_at'],$m['email_address']),'question',$text);
}
/** Only a single, exact member-ID trigger can be changed automatically; no shared, IP, email or hostname bans. */
function BSBA_safe_group($group,$member){
 $rows=BSBA_rows('SELECT id_member,email_address,hostname,ip_low,ip_high FROM {db_prefix}ban_items WHERE id_ban_group={int:group} FOR UPDATE',array('group'=>$group));
 if(count($rows)!==1)return false;
 $r=$rows[0];
 return (int)$r['id_member']===$member && trim((string)$r['email_address'])==='' && trim((string)$r['hostname'])===''
  && (empty($r['ip_low']) || $r['ip_low']==='0.0.0.0') && (empty($r['ip_high']) || $r['ip_high']==='0.0.0.0');
}
function BSBA_staff_decide($id,$choice,$hours,$note,$reply=''){
 global $smcFunc,$user_info,$sourcedir,$modSettings;
 BSBA_admin_permission();
 $results=array('deny'=>'denied','lift'=>'lifted','shorten'=>'shortened','close'=>'closed');
 if(!isset($results[$choice]))throw new RuntimeException(BSBA_text('decision_unknown'));
 $note=BSBA_check_note($note);$reply=BSBA_check_note($reply);
 $changes_ban=$choice==='lift'||$choice==='shorten';
 if($choice==='shorten'){
  if(empty($modSettings['bsba_allow_shortening']))throw new RuntimeException(BSBA_text('shorten_disabled'));
  if($hours<1||$hours>8760)throw new RuntimeException(BSBA_text('hours_invalid'));
 }
 $appeal=BSBA_open_case($id);
 $member=(int)$appeal['id_member'];$group=(int)$appeal['id_ban_group'];$newexpiry=0;
 BSBA_begin();
 try{
  if($changes_ban){
   $ban=BSBA_row('SELECT expire_time FROM {db_prefix}ban_groups WHERE id_ban_group={int:group} FOR UPDATE',array('group'=>$group));
   if(!$ban)throw new RuntimeException(BSBA_text('ban_missing'));
   if(!BSBA_safe_group($group,$member))throw new RuntimeException(BSBA_text('shared_ban'));
   if(!BSBA_active_group_for_member($member,$group))throw new RuntimeException(BSBA_text('inactive_ban'));
   $newexpiry=$choice==='lift'?time()-1:time()+$hours*3600;
   if($choice==='shorten' && !empty($ban['expire_time']) && $newexpiry>=(int)$ban['expire_time'])throw new RuntimeException(BSBA_text('expiry_earlier'));
  }
  // The first decision wins, even if two people press a button at the same moment.
  $smcFunc['db_query']('','UPDATE {db_prefix}bsba_appeals SET status={string:status},id_reviewer={int:reviewer},decision_note={string:note},waiting=0,updated_at={int:now} WHERE id_appeal={int:id} AND status={string:open}',
   array('status'=>$results[$choice],'reviewer'=>$user_info['id'],'note'=>$note,'now'=>time(),'id'=>$id,'open'=>'open'));
  if((int)$smcFunc['db_affected_rows']()!==1)throw new RuntimeException(BSBA_text('closed'));
  if($changes_ban)$smcFunc['db_query']('','UPDATE {db_prefix}ban_groups SET expire_time={int:expire} WHERE id_ban_group={int:group}',array('expire'=>$newexpiry,'group'=>$group));
  if($reply!=='')BSBA_add_note($id,$member,$user_info['id'],$reply,1);
  BSBA_event_record($user_info['id'],$member,$group,$choice,$note.($reply!==''?"\n[".BSBA_text('reply_to_member')."] ".$reply:''));
  BSBA_commit();
 }catch(Throwable $e){BSBA_rollback();throw $e;}
 BSBA_sync_open();
 if($changes_ban){
  try{require_once($sourcedir.'/ManageBans.php');updateSettings(array('banLastUpdated'=>time()));updateBanMembers();}
  catch(Throwable $e){BSBA_log('ban cache refresh: '.$e->getMessage());}
 }
 if(!empty($modSettings['bsba_notify_member'])){
  try{
   $m=BSBA_row('SELECT email_address FROM {db_prefix}members WHERE id_member={int:id}',array('id'=>$member));
   if($m)BSBA_mail_member($member,BSBA_case_url($id,$appeal['created_at'],$m['email_address']),'decision',$reply,$choice,$newexpiry);
  }catch(Throwable $e){BSBA_log('decision email: '.$e->getMessage());}
 }
 BSBA_event_notify($user_info['id'],$member,$group,$choice,$note);
}

/** Columns every list and case needs. */
function BSBA_appeal_rows($where,$args,$order){
 return BSBA_rows('SELECT a.*,m.real_name,m.member_name,bg.name AS ban_name,bg.reason,bg.notes AS ban_notes,bg.expire_time,bg.cannot_access,bg.cannot_post,bg.cannot_login,am.real_name AS assignee_name
  FROM {db_prefix}bsba_appeals AS a LEFT JOIN {db_prefix}members AS m ON (m.id_member=a.id_member)
  LEFT JOIN {db_prefix}members AS am ON (am.id_member=a.id_assignee)
  LEFT JOIN {db_prefix}ban_groups AS bg ON (bg.id_ban_group=a.id_ban_group)
  WHERE '.$where.' ORDER BY '.$order,$args);
}
function BSBA_staff(){
 global $context,$scripturl;
 BSBA_admin_permission();loadLanguage('BoredSkullBanAppeals');
 // The same pages are served at action=bsbanappeals and inside the Moderation Center.
 $base=($_REQUEST['action']??'')==='moderate'?'action=moderate;area=bsbanappeals':'action=bsbanappeals';
 $context['bsba_base']=$scripturl.'?'.$base;
 if(isset($_POST['save_note'])||isset($_POST['send_message'])||isset($_POST['decision']))BSBA_staff_post($base);
 loadTemplate('BoredSkullBanAppeals');
 $context['page_title']=BSBA_text('title');
 $context['bsba_flash']=$_SESSION['bsba_flash']??'';$context['bsba_flash_error']=!empty($_SESSION['bsba_flash_error']);
 unset($_SESSION['bsba_flash'],$_SESSION['bsba_flash_error']);
 if(isset($_GET['case']))BSBA_staff_case((int)$_GET['case']);
 elseif(isset($_GET['log']))BSBA_staff_log();
 else BSBA_staff_queue();
}
function BSBA_staff_post($base){
 checkSession('post');
 $id=(int)($_POST['id_appeal']??0);
 try{
  if(isset($_POST['save_note'])){
   BSBA_staff_note($id,$_POST['note']??'',isset($_POST['assignee']) && $_POST['assignee']!==''?(int)$_POST['assignee']:null);
   $_SESSION['bsba_flash']=BSBA_text('review_updated');
  }elseif(isset($_POST['send_message'])){
   BSBA_staff_message($id,$_POST['reply']??'');
   $_SESSION['bsba_flash']=BSBA_text('message_sent');
  }else{
   BSBA_staff_decide($id,is_string($_POST['decision'])?$_POST['decision']:'',(int)($_POST['hours']??0),$_POST['note']??'',$_POST['reply']??'');
   $_SESSION['bsba_flash']=BSBA_text('decision_saved');
  }
 }catch(Throwable $e){
  $_SESSION['bsba_flash']=$e->getMessage();$_SESSION['bsba_flash_error']=true;
  // Give back what was typed.
  $_SESSION['bsba_draft']=array('id'=>$id,'form'=>isset($_POST['save_note'])?'note':'decide','note'=>BSBA_input($_POST['note']??''),'reply'=>BSBA_input($_POST['reply']??''));
 }
 redirectexit($base.($id?';case='.$id:''));
}
function BSBA_staff_queue(){
 global $context,$smcFunc,$user_info;
 $statuses=array('open','denied','lifted','shortened','closed');
 $filter=isset($_REQUEST['status']) && in_array($_REQUEST['status'],array_merge($statuses,array('all')),true)?$_REQUEST['status']:'open';
 $mine=!empty($_REQUEST['mine']);
 $search=$smcFunc['substr'](BSBA_input($_REQUEST['find']??''),0,80);
 $counts=array_fill_keys($statuses,0);
 foreach(BSBA_rows('SELECT status,COUNT(*) AS total FROM {db_prefix}bsba_appeals GROUP BY status') as $c)if(isset($counts[$c['status']]))$counts[$c['status']]=(int)$c['total'];
 BSBA_sync_open($counts['open']);
 $where=array('1=1');$args=array();
 if($filter!=='all'){$where[]='a.status={string:filter}';$args['filter']=$filter;}
 if($mine){$where[]='a.id_assignee={int:me}';$args['me']=$user_info['id'];}
 if($search!==''){
  if(preg_match('/^#?(\d{1,9})$/',$search,$m)){$where[]='a.id_appeal={int:number}';$args['number']=(int)$m[1];}
  else{
   $lower=!empty($smcFunc['db_case_sensitive']);
   $like=$lower?'LOWER(%s) LIKE LOWER({string:find})':'%s LIKE {string:find}';
   $where[]='('.sprintf($like,'m.real_name').' OR '.sprintf($like,'m.member_name').')';
   $args['find']='%'.addcslashes($smcFunc['htmlspecialchars']($search,ENT_QUOTES),'\\%_').'%';
  }
 }
 $where=implode(' AND ',$where);
 // The filter counts already hold the total unless the list is narrowed further.
 if(!$mine && $search==='')$total=$filter==='all'?array_sum($counts):$counts[$filter];
 else{$row=BSBA_row('SELECT COUNT(*) AS total FROM {db_prefix}bsba_appeals AS a LEFT JOIN {db_prefix}members AS m ON (m.id_member=a.id_member) WHERE '.$where,$args);$total=(int)$row['total'];}
 $per=20;$start=(int)($_REQUEST['start']??0);
 $extra=($mine?';mine=1':'').($search!==''?';find='.rawurlencode($search):'');
 $context['bsba_pages']=$total>$per?constructPageIndex($context['bsba_base'].';status='.$filter.$extra,$start,$total,$per):'';
 $order=$filter==='all'?'CASE WHEN a.status={string:open} THEN 0 ELSE 1 END,a.updated_at DESC,a.id_appeal DESC':'a.updated_at DESC,a.id_appeal DESC';
 $context['bsba_appeals']=$total?BSBA_appeal_rows($where,$args+array('open'=>'open','limit'=>$per,'start'=>max(0,$start)),$order.' LIMIT {int:limit} OFFSET {int:start}'):array();
 call_integration_hook('integrate_bsba_queue',array(&$context['bsba_appeals']));
 $context+=array('bsba_counts'=>$counts,'bsba_filter'=>$filter,'bsba_mine'=>$mine,'bsba_find'=>$search,'bsba_extra'=>$extra);
 $context['sub_template']='bsba_queue';
}
function BSBA_staff_case($id){
 global $context;
 $rows=BSBA_appeal_rows('a.id_appeal={int:id}',array('id'=>$id),'a.id_appeal');
 if(!$rows)fatal_error(BSBA_text('not_found'),false);
 call_integration_hook('integrate_bsba_queue',array(&$rows));
 $a=$context['bsba_case']=reset($rows);
 $ids=array('id'=>$id,'member'=>(int)$a['id_member'],'group'=>(int)$a['id_ban_group']);
 $context['bsba_notes']=BSBA_rows('SELECT n.*,m.real_name AS author_name FROM {db_prefix}bsba_notes AS n LEFT JOIN {db_prefix}members AS m ON (m.id_member=n.id_author) WHERE n.id_appeal={int:id} ORDER BY n.id_note',$ids);
 $context['bsba_other']=BSBA_rows('SELECT id_appeal,status,updated_at FROM {db_prefix}bsba_appeals WHERE id_member={int:member} AND id_appeal<>{int:id} ORDER BY id_appeal DESC LIMIT 20',$ids);
 $context['bsba_events']=BSBA_event_rows('e.id_member={int:member} AND e.id_ban_group={int:group}',$ids+array('limit'=>50,'start'=>0));
 $context['bsba_staff']=BSBA_staff_list();
 $context['bsba_replies']=$a['status']==='open'?BSBA_saved_replies():array();
 $draft=$_SESSION['bsba_draft']??array();unset($_SESSION['bsba_draft']);
 $context['bsba_draft']=($draft['id']??0)===$id?$draft:array();
 $context['page_title']=BSBA_text('appeal_number').$id;
 $context['sub_template']='bsba_case';
}
function BSBA_event_rows($where,$args){
 return BSBA_rows('SELECT e.*,m.real_name,actor.real_name AS actor_name FROM {db_prefix}bsba_events AS e LEFT JOIN {db_prefix}members AS m ON (m.id_member=e.id_member) LEFT JOIN {db_prefix}members AS actor ON (actor.id_member=e.id_actor) WHERE '.$where.' ORDER BY e.id_event DESC LIMIT {int:limit} OFFSET {int:start}',$args);
}
function BSBA_staff_log(){
 global $context;
 $row=BSBA_row('SELECT COUNT(*) AS total FROM {db_prefix}bsba_events');$total=(int)$row['total'];
 $per=50;$start=(int)($_REQUEST['start']??0);
 $context['bsba_pages']=$total>$per?constructPageIndex($context['bsba_base'].';log',$start,$total,$per):'';
 $context['bsba_events']=BSBA_event_rows('1=1',array('limit'=>$per,'start'=>max(0,$start)));
 $context['page_title']=BSBA_text('action_log');
 $context['sub_template']='bsba_log';
}
