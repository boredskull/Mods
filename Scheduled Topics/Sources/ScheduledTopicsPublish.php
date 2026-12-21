<?php
/**
 * BoredSkull Scheduled Topics 1.1.0: publishing. Loaded by the scheduled task, and when a queue page needs it.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 * Hooks only; no SMF core/theme source edits.
 */
if (!defined('SMF')) exit;

require_once(dirname(__FILE__).'/ScheduledTopics.php');
/**
 * SMF's scheduled task. Instead of running every minute it sleeps until the next topic is due,
 * and looks at least once an hour as a safety net.
 */
function scheduled_bst_publish()
{
 global $smcFunc,$modSettings,$sourcedir,$txt;
 if (empty($modSettings['bst_enabled'])) {BST_sleep(false);return true;}
 $started=time();
 // Due topics, plus claims left behind by an interrupted run.
 $r=$smcFunc['db_query']('', 'SELECT id_schedule,status FROM {db_prefix}bst_queue WHERE (status={string:pending} AND publish_at<={int:now}) OR (status={string:publishing} AND updated_at<{int:cutoff}) ORDER BY publish_at LIMIT 20',array('pending'=>'pending','publishing'=>'publishing','now'=>$started,'cutoff'=>$started-3600));
 $due=array();$stale=array();
 while($v=$smcFunc['db_fetch_assoc']($r)) if ($v['status']==='pending') $due[]=(int)$v['id_schedule']; else $stale[]=(int)$v['id_schedule'];
 $smcFunc['db_free_result']($r);
 if ($due || $stale)
 {
  // Recorded before any work starts, so an interrupted run shows in the diagnostics.
  updateSettings(array('bst_last_start'=>$started));
  require_once($sourcedir.'/Load.php');
  require_once($sourcedir.'/Security.php');
  if (function_exists('loadEssentialThemeData')) loadEssentialThemeData();
  loadLanguage('ScheduledTopics', '', false);
  foreach($due as $id) BST_publish_one($id);
  // A stale claim may have created a topic before interruption. Never retry blindly.
  if ($stale) $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_queue SET status={string:failed},error_message={string:error},updated_at={int:now} WHERE id_schedule IN ({array_int:ids}) AND status={string:publishing} AND updated_at<{int:cutoff}',array('failed'=>'failed','error'=>$txt['bst_error_interrupted'],'now'=>time(),'ids'=>$stale,'publishing'=>'publishing','cutoff'=>time()-3600));
 }
 BST_sleep();
 updateSettings(array('bst_last_start'=>$started,'bst_last_finish'=>time()));
 return true;
}
/**
 * Put the task to sleep until the next topic is due. The long sleep is set before looking for the next
 * topic: anything scheduled in between either shows up in the query or brings the time forward itself.
 */
function BST_sleep($look = true)
{
 global $smcFunc;
 $smcFunc['db_query']('', 'UPDATE {db_prefix}scheduled_tasks SET next_time={int:next} WHERE task={string:task}',array('next'=>time()+3600,'task'=>'bst_publish'));
 if (!$look) return;
 $r=$smcFunc['db_query']('', 'SELECT MIN(publish_at) AS next_topic FROM {db_prefix}bst_queue WHERE status={string:pending}',array('pending'=>'pending'));
 $row=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 if (empty($row['next_topic'])) return;
 // More than one batch due? Carry on in a minute.
 $next=(int)$row['next_topic'];
 BST_wake($next>time()?$next:time()+60);
}
/** Make sure the task runs at this time, if it wasn't going to run sooner. */
function BST_wake($at)
{
 global $smcFunc,$modSettings;
 $at=(int)$at;
 if ($at>time()+3600) return;
 $smcFunc['db_query']('', 'UPDATE {db_prefix}scheduled_tasks SET next_time={int:at} WHERE task={string:task} AND next_time>{int:at}',array('at'=>$at,'task'=>'bst_publish'));
 if ($smcFunc['db_affected_rows']() && (empty($modSettings['next_task_time']) || $modSettings['next_task_time']>$at)) updateSettings(array('next_task_time'=>$at));
}
function BST_publish_one($id, $now = false)
{
 global $smcFunc,$sourcedir,$modSettings,$user_info,$txt;
 loadLanguage('ScheduledTopics', '', false);
 // Atomic claim prevents competing scheduled tasks from publishing the same item.
 $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_queue SET status={string:publishing},updated_at={int:now},attempts=LEAST(attempts+1,255)'.($now?',publish_at={int:now}':'').' WHERE id_schedule={int:id} AND status={string:pending}'.($now?'':' AND publish_at<={int:now}'),array('publishing'=>'publishing','pending'=>'pending','now'=>time(),'id'=>$id));
 if(!$smcFunc['db_affected_rows']())return false;
 $req=$smcFunc['db_query']('', 'SELECT q.*,m.real_name,m.member_name,m.email_address,m.is_activated,m.id_group,m.id_post_group,m.additional_groups,m.warning,m.member_ip,m.member_ip2,b.id_board AS board_exists,b.redirect,b.id_profile,b.count_posts FROM {db_prefix}bst_queue AS q LEFT JOIN {db_prefix}members AS m ON(m.id_member=q.id_member) LEFT JOIN {db_prefix}boards AS b ON(b.id_board=q.id_board) WHERE q.id_schedule={int:id}',array('id'=>$id));
 $row=$smcFunc['db_fetch_assoc']($req);$smcFunc['db_free_result']($req);
 if(!$row || empty($row['board_exists']) || !empty($row['redirect']) || empty($row['member_name']) || (int)$row['is_activated']!==1)
 {BST_fail($id,$txt['bst_error_author_board']);return false;}
 $row['subject']=BST_decode($row['subject']);$row['body']=BST_decode($row['body']);
 try
 {
  if (!BST_publication_allowed($row)) {BST_fail($id,$txt['bst_error_author_permission']);return false;}
  require_once($sourcedir.'/Logging.php');
  require_once($sourcedir.'/Subs-Post.php');
  require_once($sourcedir.'/Subs-Members.php');
  // The queue stores raw drafts. Prepare them for SMF as ordinary posts, never as privileged HTML.
  $subject = str_replace(array("\r", "\n", "\t"), '', $smcFunc['htmlspecialchars']($row['subject'], ENT_QUOTES));
  $subject = $smcFunc['substr']($subject,0,100);
  if (!BST_draft_fits($row['body'])) throw new RuntimeException($txt['bst_error_length']);
  $authors = loadMinUserInfo(array((int)$row['id_member']));
  if (empty($authors[$row['id_member']])) throw new RuntimeException($txt['bst_error_author_board']);
  $body = BST_prepare_body($row['body'], $authors[$row['id_member']]);
  if (trim($subject)==='' || trim($body)==='' || !BST_body_fits($body)) throw new RuntimeException($txt['bst_error_length']);
  $msg=array('subject'=>$subject,'body'=>$body,'icon'=>'xx','smileys_enabled'=>true,'approved'=>1,'poster_time'=>time(),'send_notifications'=>true);
  $topic=array('id'=>0,'board'=>(int)$row['id_board'],'is_approved'=>true,'mark_as_read'=>false);
  $poster=array('id'=>(int)$row['id_member'],'name'=>$row['real_name'],'email'=>$row['email_address'],'ip'=>BST_poster_ip($row),'update_post_count'=>empty($row['count_posts']));
  // Allow other modifications to veto or adjust a scheduled publication.
  $allow = true;
  call_integration_hook('integrate_bst_before_publish', array(&$allow, &$msg, &$topic, &$poster, $id));
  if (!$allow) throw new RuntimeException($txt['bst_error_veto']);
  if (!BST_body_fits($msg['body'] ?? null)) throw new RuntimeException($txt['bst_error_length']);
  if (!filter_var($poster['ip'] ?? '', FILTER_VALIDATE_IP)) throw new RuntimeException($txt['bst_error_ip']);
  // Cron does not initialise the interactive user context. Supply neutral guest
  // defaults, without impersonating the author or granting any permissions.
  $saved_context_user = $user_info ?? array();
  try {
   $user_info = $saved_context_user + array('id'=>0,'is_guest'=>true,'is_admin'=>false,'permissions'=>array(),'groups'=>array(-1),'name'=>'','username'=>'','email'=>'','ip'=>'0.0.0.0','posts'=>0);
   if(!createPost($msg,$topic,$poster) || empty($topic['id']))throw new RuntimeException($txt['bst_error_create']);
  } finally { $user_info = $saved_context_user; }
  $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_queue SET status={string:published},id_topic={int:topic},updated_at={int:now},error_message={string:empty} WHERE id_schedule={int:id}',array('published'=>'published','topic'=>$topic['id'],'now'=>time(),'empty'=>'','id'=>$id));
  trackStats();
  try { call_integration_hook('integrate_bst_published',array($id,$topic['id'],$row['id_board'])); }
  catch (Throwable $hook_error) { log_error(sprintf($txt['bst_log_integration'], $id, $hook_error->getMessage()), 'general'); }
  return true;
 }
 catch(Throwable $e) {
  if (!empty($topic['id'])) {
   $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_queue SET id_topic={int:topic} WHERE id_schedule={int:id} AND status={string:publishing}',array('topic'=>(int)$topic['id'],'id'=>$id,'publishing'=>'publishing'));
  }
  log_error(sprintf($txt['bst_log_exception'], $id, $e->getMessage()),'general');BST_fail($id,$txt['bst_error_publish']);return false;}
}
/** Conservative cross-database limit for the SMF messages.body TEXT column. */
function BST_body_fits($body)
{
 return is_string($body) && trim($body) !== '' && strlen($body) <= 65534;
}
function BST_draft_fits($body)
{
 global $smcFunc,$modSettings;
 return BST_body_fits($body) && (empty($modSettings['max_messageLength']) || $smcFunc['strlen']($body) <= (int)$modSettings['max_messageLength']);
}
function BST_prepare_body($raw, array $author)
{
 global $smcFunc,$sourcedir,$user_info;
 require_once($sourcedir.'/Subs-Post.php');
 $body = $smcFunc['htmlspecialchars']($raw, ENT_QUOTES);
 $body = preg_replace('~\[(/?html)(?=\s|=|\])~i', '&#91;$1', $body);
 $saved_user = $user_info ?? array();
 try {
  $user_info = array('id'=>(int)$author['id'],'is_admin'=>false,'is_guest'=>false,'permissions'=>array(),'name'=>$author['name'],'time_offset'=>$author['time_offset']);
  preparsecode($body);
 } finally { $user_info = $saved_user; }
 return $body;
}
/** Use the author's recorded IP, never the unrelated cron visitor's IP. */
function BST_poster_ip(array $row)
{
 foreach (array('member_ip','member_ip2') as $key) {
  if (empty($row[$key])) continue;
  $ip=inet_dtop($row[$key]);
  if (filter_var($ip,FILTER_VALIDATE_IP)) return $ip;
 }
 // No recorded address: use the unspecified address, not a fabricated client IP.
 return '0.0.0.0';
}
function BST_fail($id,$error)
{
 global $smcFunc,$txt;
 $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_queue SET status={string:failed},error_message={string:error},updated_at={int:now} WHERE id_schedule={int:id} AND status={string:publishing}',array('failed'=>'failed','error'=>$error,'now'=>time(),'id'=>$id,'publishing'=>'publishing'));
 log_error(sprintf($txt['bst_log_publication'], $id, $error),'general');
}
/** Is any host name banned at the moment? */
function BST_hostname_bans()
{
 global $smcFunc;
 static $any=null;
 if ($any===null)
 {
  $r=$smcFunc['db_query']('', 'SELECT id_ban FROM {db_prefix}ban_items WHERE hostname!={string:empty} LIMIT 1',array('empty'=>''));
  $any=$smcFunc['db_num_rows']($r)>0;$smcFunc['db_free_result']($r);
 }
 return $any;
}
/** Revalidate the author's current account, board access and normal posting permission at delivery. */
function BST_publication_allowed(array $row)
{
 global $smcFunc,$modSettings,$user_info,$sourcedir;
 $groups=array((int)$row['id_group'],(int)$row['id_post_group']);
 if (!empty($row['additional_groups'])) $groups=array_merge($groups,array_map('intval',explode(',',$row['additional_groups'])));
 $groups=array_values(array_unique(array_diff($groups,array(-1,3))));
 if (in_array(1,$groups,true)) return true;
 if (empty($modSettings['bst_members']))
 {
  // Without member scheduling the author needs the same permission as when scheduling: admin_forum.
  $req=$smcFunc['db_query']('','SELECT MIN(add_deny) AS lowest,MAX(add_deny) AS highest FROM {db_prefix}permissions WHERE permission={string:admin} AND id_group IN ({array_int:groups})',array('admin'=>'admin_forum','groups'=>$groups));
  $grant=$smcFunc['db_fetch_assoc']($req);$smcFunc['db_free_result']($req);
  if (empty($grant['highest']) || (!empty($modSettings['permission_enable_deny']) && empty($grant['lowest']))) return false;
 }
 foreach(array('warning_mute','warning_moderate') as $setting) if (!empty($modSettings[$setting]) && (int)$row['warning'] >= (int)$modSettings[$setting]) return false;
 // Check current account, email and last recorded IP bans without modifying a visitor's session.
 $conditions=array('bi.id_member=m.id_member','m.email_address LIKE bi.email_address','m.member_ip BETWEEN bi.ip_low AND bi.ip_high','m.member_ip2 BETWEEN bi.ip_low AND bi.ip_high');
 $params=array('member'=>(int)$row['id_member'],'now'=>time());
 // Looking up a host name can take seconds, so only do it when a host name is banned.
 if (empty($modSettings['disableHostnameLookup']) && BST_hostname_bans()) {
  foreach(array('member_ip','member_ip2') as $key) {
   $ip=inet_dtop($row[$key]);
   if (filter_var($ip,FILTER_VALIDATE_IP)) {
    $host=host_from_ip($ip);
    if ($host!=='') {$conditions[]='{string:'.$key.'} LIKE bi.hostname';$params[$key]=$host;}
   }
  }
 }
 $req=$smcFunc['db_query']('ban_like','SELECT bi.id_ban FROM {db_prefix}ban_items AS bi INNER JOIN {db_prefix}ban_groups AS bg ON(bg.id_ban_group=bi.id_ban_group) INNER JOIN {db_prefix}members AS m ON(m.id_member={int:member}) WHERE (bg.expire_time IS NULL OR bg.expire_time>{int:now}) AND (bg.cannot_access=1 OR bg.cannot_login=1 OR bg.cannot_post=1) AND ('.implode(' OR ',$conditions).') LIMIT 1',$params);
 $banned=$smcFunc['db_num_rows']($req)>0;$smcFunc['db_free_result']($req);
 if ($banned) return false;
 // Use SMF's native board visibility and board permission evaluator for the author, not the cron visitor.
 require_once($sourcedir.'/Security.php');
 $saved=$user_info ?? array();
 try {
  $visibility=build_query_board((int)$row['id_member']);
  $user_info=array_merge($visibility,array('id'=>(int)$row['id_member'],'groups'=>$groups,'is_admin'=>false,'is_guest'=>false,'permissions'=>array()));
  $boards=array_map('intval',boardsAllowedTo('post_new',true));
  return in_array(0,$boards,true) || in_array((int)$row['id_board'],$boards,true);
 } finally { $user_info=$saved; }
}
