<?php
/**
 * BoredSkull Topic Timers 1.1.0 - ISC licence.
 * The timers page for a topic, and the settings.
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__.'/TopicTimers-Run.php');

function BTT_task_labels(&$subActions)
{
 global $txt;
 loadLanguage('TopicTimers','',false);
 $txt['scheduled_task_btt_process']=$txt['scheduled_task_btt_process'] ?? 'Process topic timers';
 $txt['scheduled_task_desc_btt_process']=$txt['scheduled_task_desc_btt_process'] ?? 'Executes due topic timers.';
}
function BTT_admin_areas(&$areas)
{
 global $txt;
 loadLanguage('TopicTimers','',false);
 $txt['btt_title']=$txt['btt_title'] ?? 'Topic Timers';
 $txt['btt']=$txt['btt'] ?? 'Topic Timers';
 $areas['config']['areas']['modsettings']['subsections']['btt']=array($txt['btt_title'] ?? 'Topic Timers', array('admin_forum'));
}
function BTT_admin_tabs(&$subActions)
{
 global $context,$txt;
 loadLanguage('TopicTimers','',false);
 $subActions['btt']='BTT_admin';
 $context[$context['admin_menu_name']]['tab_data']['tabs']['btt']=array('description'=>$txt['btt_description'] ?? 'Schedule automatic topic actions.');
}
function BTT_can($action,$board)
{
 global $user_info,$modSettings,$board_info;
 if (!empty($user_info['is_guest']) || empty($modSettings['btt_enabled'])) return false;
 // SMF has already checked the board this page belongs to.
 $here=isset($board_info['id']) && empty($board_info['error']) && (int)$board_info['id']===(int)$board;
 if (!$here && !BTT_visible($board)) return false;
 if (allowedTo('admin_forum')) return true;
 if ($action==='delete') return false;
 $perm = $action==='move' ? 'move_any' : (in_array($action,array('pin','unpin'),true) ? 'make_sticky' : 'lock_any');
 return $here ? allowedTo($perm) : allowedTo($perm,$board);
}
function BTT_visible($board)
{
 global $smcFunc;
 $r=$smcFunc['db_query']('', 'SELECT b.id_board FROM {db_prefix}boards AS b WHERE b.id_board={int:board} AND {query_see_board}',array('board'=>(int)$board));
 $ok=$smcFunc['db_num_rows']($r)>0; $smcFunc['db_free_result']($r); return $ok;
}
function BTT_scheduler_info()
{
 global $smcFunc,$modSettings;
 $r=$smcFunc['db_query']('', 'SELECT id_task,next_time,disabled FROM {db_prefix}scheduled_tasks WHERE task={string:task} LIMIT 1',array('task'=>'btt_process'));
 $task=$smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
 $last=0;
 if ($task)
 {
  $r=$smcFunc['db_query']('', 'SELECT time_run AS last_run FROM {db_prefix}log_scheduled_tasks WHERE id_task={int:id} ORDER BY id_log DESC LIMIT 1',array('id'=>(int)$task['id_task']));
  $row=$smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r); $last=(int)($row['last_run']??0);
 }
 return array('exists'=>(bool)$task,'disabled'=>!$task || !empty($task['disabled']),'enabled'=>!empty($modSettings['btt_enabled']),'next'=>(int)($task['next_time']??0),'last'=>$last);
}
function BTT_admin()
{
 global $context,$modSettings,$scripturl,$txt;
 isAllowedTo('admin_forum');loadLanguage('TopicTimers','',false);
 if (isset($_POST['btt_save']))
 {
  checkSession('post');
  updateSettings(array('btt_enabled'=>empty($_POST['btt_enabled'])?0:1,'btt_delete_enabled'=>empty($_POST['btt_delete_enabled'])?0:1,'btt_recheck_permissions'=>empty($_POST['btt_recheck_permissions'])?0:1));
  BTT_reschedule();
  redirectexit('action=admin;area=modsettings;sa=btt');
 }
 if (isset($_POST['btt_retry_failed']))
 {
  checkSession('post');
  global $smcFunc;
  $id=(int)($_POST['id_timer']??0);
  BTT_retry_failed($id,0);
  redirectexit('action=admin;area=modsettings;sa=btt');
 }
 global $smcFunc;
 $request=$smcFunc['db_query']('', 'SELECT id_timer,id_topic,action,execute_at,error_message FROM {db_prefix}btt_timers WHERE status={string:failed} ORDER BY id_timer DESC LIMIT 100',array('failed'=>'failed'));
 $context['btt_scheduler']=BTT_scheduler_info();
 $context['btt_failed']=array();
 while ($row=$smcFunc['db_fetch_assoc']($request)) $context['btt_failed'][]=$row;
 $smcFunc['db_free_result']($request);
 $context['page_title']='Topic Timers';
 $context['btt_settings']=array('enabled'=>!empty($modSettings['btt_enabled']),'delete'=>!empty($modSettings['btt_delete_enabled']),'recheck'=>!empty($modSettings['btt_recheck_permissions']));
 loadTemplate('TopicTimers');$context['sub_template']='btt_admin';
}
function BTT_dispatch()
{
 global $context,$smcFunc,$user_info,$scripturl,$modSettings;
 if (empty($user_info['is_guest']) && !empty($modSettings['btt_enabled'])) {} else fatal_error('Topic Timers is disabled or unavailable.',false);
 $topic=(int)($_REQUEST['topic']??0);
 $context['page_title']='Topic Timers';$context['robot_no_index']=true;
 $sa=(string)($_REQUEST['sa']??'list');
 loadTemplate('TopicTimers');
 if ($sa==='save')
 {
  checkSession('post');
  $topic=(int)($_POST['topic']??0);$action=(string)($_POST['timer_action']??'');
  if (!in_array($action,array('lock','unlock','move','pin','unpin','delete'),true)) fatal_error('Invalid timer action.',false);
  $info=BTT_topic($topic);
  if (!$info || $info['redirect']!=='') fatal_error('Topic not available.',false);
  if (!BTT_action_available($action,$info)) fatal_error('The topic state has changed. Refresh and choose an available action.',false);
  if (!BTT_can($action,(int)$info['id_board'])) fatal_lang_error('cannot_admin_forum',false);
  if ($action==='delete' && empty($modSettings['btt_delete_enabled'])) fatal_error('Timed topic removal is disabled.',false);
  $target=$action==='move'?(int)($_POST['target_board']??0):0;
  if ($action==='move' && ($target===(int)$info['id_board'] || !BTT_target($target) || !BTT_can('move',$target))) fatal_error('Choose an accessible destination board.',false);
  $raw=trim((string)($_POST['execute_at']??''));
  $dt=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,new DateTimeZone('UTC'));
  if (!$dt || $dt->format('Y-m-d\TH:i')!==$raw || $dt->getTimestamp()<=time()+30) fatal_error('Choose a future UTC time (at least 30 seconds ahead).',false);
  $lock=BTT_acquire_lock(3);
  if (!$lock) fatal_error('Topic Timers is busy. Please try again.',false);
  try {
  // Never execute two contradictory actions on the same topic at the same timestamp.
  $conflict=$smcFunc['db_query']('', 'SELECT id_timer FROM {db_prefix}btt_timers WHERE id_topic={int:topic} AND execute_at={int:due} AND status IN ({array_string:statuses}) LIMIT 1',array('topic'=>$topic,'due'=>$dt->getTimestamp(),'statuses'=>array('pending','processing')));
  $has_conflict=$smcFunc['db_num_rows']($conflict)>0;$smcFunc['db_free_result']($conflict);
  if (!$has_conflict) {
  $smcFunc['db_insert']('', '{db_prefix}btt_timers',array('id_topic'=>'int','id_board'=>'int','id_member'=>'int','action'=>'string-12','target_board'=>'int','execute_at'=>'int','created_at'=>'int','status'=>'string-12'),array($topic,(int)$info['id_board'],(int)$user_info['id'],$action,$target,$dt->getTimestamp(),time(),'pending'),array('id_timer'));
  BTT_reschedule();
  }
  } finally { BTT_release_lock($lock); }
  if ($has_conflict) fatal_error('Another active timer for this topic already uses that time. Choose a different minute.',false);
  call_integration_hook('integrate_btt_created',array($topic,$action,$dt->getTimestamp()));
  redirectexit('action=topictimers;topic='.$topic);
 }
 if ($sa==='retry')
 {
  checkSession('post');
  isAllowedTo('admin_forum');
  $id=(int)($_POST['id_timer']??0);
  BTT_retry_failed($id,$topic);
  redirectexit('action=topictimers;topic='.$topic);
 }
 if ($sa==='cancel')
 {
  checkSession('post');$id=(int)($_POST['id_timer']??0);
  $r=$smcFunc['db_query']('', 'SELECT id_timer,id_topic,id_board,id_member,action,status FROM {db_prefix}btt_timers WHERE id_timer={int:id} LIMIT 1',array('id'=>$id));
  $item=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
  if (!$item || (int)$item['id_topic']!==$topic || ((int)$item['id_member']!==(int)$user_info['id'] && !allowedTo('admin_forum'))) fatal_error('Timer not available.',false);
  $current=BTT_topic($topic);
  if (!$current || !BTT_can((string)$item['action'],(int)$current['id_board'])) fatal_error('Permission denied.',false);
  $smcFunc['db_query']('', 'UPDATE {db_prefix}btt_timers SET status={string:cancelled} WHERE id_timer={int:id} AND status={string:pending}',array('cancelled'=>'cancelled','id'=>$id,'pending'=>'pending'));
  BTT_reschedule();
  redirectexit('action=topictimers;topic='.$topic);
 }
 if (!$topic) fatal_error('Choose a topic first.',false);
 $info=BTT_topic($topic);if (!$info || $info['redirect']!=='') fatal_error('Topic not found.',false);
 $board=(int)$info['id_board'];
 $context['btt_allowed']=array();
 foreach(array('lock','unlock','move','pin','unpin','delete') as $act)
  if (BTT_action_available($act,$info) && BTT_can($act,$board) && ($act!=='delete' || !empty($modSettings['btt_delete_enabled']))) $context['btt_allowed'][]=$act;
 if (empty($context['btt_allowed'])) fatal_error('You cannot manage timers for this topic.',false);
 $context['btt_topic']=$info;
 $context['btt_boards']=array();
 if (in_array('move',$context['btt_allowed'],true))
 {
  // Every board they can see and move topics in, together.
  $movable=allowedTo('admin_forum') ? array(0) : boardsAllowedTo('move_any');
  if (!empty($movable))
  {
   $request=$smcFunc['db_query']('', 'SELECT b.id_board,b.name FROM {db_prefix}boards AS b WHERE {query_see_board} AND b.redirect={string:empty} AND b.id_board!={int:board}'.(in_array(0,$movable)?'':' AND b.id_board IN ({array_int:movable})').' ORDER BY b.board_order',array('empty'=>'','board'=>$board,'movable'=>$movable));
   while ($b=$smcFunc['db_fetch_assoc']($request)) $context['btt_boards'][]=$b;
   $smcFunc['db_free_result']($request);
  }
 }
 $request=$smcFunc['db_query']('', 'SELECT id_timer,id_topic,id_member,action,target_board,execute_at,status,error_message,retry_at FROM {db_prefix}btt_timers WHERE id_topic={int:topic}' . (!allowedTo('admin_forum') ? ' AND id_member={int:member}' : '') . ' ORDER BY id_timer DESC LIMIT 100',array('topic'=>$topic,'member'=>(int)$user_info['id']));
 $context['btt_rows']=array();while($row=$smcFunc['db_fetch_assoc']($request)) $context['btt_rows'][]=$row;
 $smcFunc['db_free_result']($request);
 $context['btt_scheduler']=BTT_scheduler_info();
 $context['sub_template']='btt_list';
}
function BTT_action_available($action,$info)
{
 switch ($action) {
  case 'lock': return empty($info['locked']);
  case 'unlock': return !empty($info['locked']);
  case 'pin': return empty($info['is_sticky']);
  case 'unpin': return !empty($info['is_sticky']);
  default: return true;
 }
}
function BTT_retry_failed($id,$topic=0)
{
 global $smcFunc;
 $lock=BTT_acquire_lock(3);
 if (!$lock) fatal_error('Topic Timers is busy. Please try again.',false);
 $error='';
 try {
  $r=$smcFunc['db_query']('', 'SELECT * FROM {db_prefix}btt_timers WHERE id_timer={int:id} AND status={string:failed}',array('id'=>$id,'failed'=>'failed'));
  $row=$smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
  if (!$row || ($topic && (int)$row['id_topic']!==$topic)) $error='Failed timer not available.';
  else {
   $r=$smcFunc['db_query']('', 'SELECT id_timer FROM {db_prefix}btt_timers WHERE id_topic={int:topic} AND execute_at={int:due} AND status IN ({array_string:active}) LIMIT 1',array('topic'=>(int)$row['id_topic'],'due'=>(int)$row['execute_at'],'active'=>array('pending','processing')));
   $conflict=$smcFunc['db_num_rows']($r)>0; $smcFunc['db_free_result']($r);
   if ($conflict) $error='Another active timer already uses this time.';
   else $smcFunc['db_query']('', 'UPDATE {db_prefix}btt_timers SET status={string:pending},attempts={int:zero},claimed_at={int:zero},retry_at={int:now},error_message={string:empty} WHERE id_timer={int:id} AND status={string:failed}',array('pending'=>'pending','zero'=>0,'now'=>time(),'empty'=>'','id'=>$id,'failed'=>'failed'));
  }
 } finally { BTT_release_lock($lock); }
 if ($error!=='') fatal_error($error,false);
 BTT_reschedule();
}
