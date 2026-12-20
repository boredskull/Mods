<?php
/**
 * BoredSkull Topic Timers 1.1.0 - ISC licence.
 * Carrying out timers, from SMF's scheduled tasks.
 */
if (!defined('SMF')) die('No direct access');

function BTT_topic($id)
{
 global $smcFunc;
 $r=$smcFunc['db_query']('', 'SELECT t.id_topic,t.id_board,t.locked,t.is_sticky,b.redirect FROM {db_prefix}topics AS t INNER JOIN {db_prefix}boards AS b ON (t.id_board=b.id_board) WHERE t.id_topic={int:topic} LIMIT 1',array('topic'=>$id));
 $row=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 return $row ?: false;
}
function BTT_target($id)
{
 global $smcFunc;
 if ($id<=0) return false;
 $r=$smcFunc['db_query']('', 'SELECT id_board FROM {db_prefix}boards WHERE id_board={int:board} AND redirect={string:empty} LIMIT 1',array('board'=>$id,'empty'=>''));
 $exists=$smcFunc['db_num_rows']($r)>0;$smcFunc['db_free_result']($r);return $exists;
}
/** Recheck an author's *current* permissions against the relevant board profile.
 * Uses SMF's membergroup permissions tables without switching the scheduled task's
 * global user_info. Groups 0 and post-based groups are included as in SMF.
 */
function BTT_member_can($id_member, $action, $id_board)
{
 global $smcFunc, $modSettings;
 $id_member=(int)$id_member;
 if ($id_member<1 || $id_board<1) return false;
 $r=$smcFunc['db_query']('', 'SELECT id_group,id_post_group,additional_groups,is_activated FROM {db_prefix}members WHERE id_member={int:id} LIMIT 1',array('id'=>$id_member));
 $m=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 if (!$m || (int)$m['is_activated']!==1) return false;
 // Admin group is intrinsically privileged; however removal still requires its setting.
 if ((int)$m['id_group']===1 || in_array(1,array_map('intval',explode(',',(string)$m['additional_groups'])),true)) return true;
 if ($action==='delete') return false;
 $groups=array_unique(array_merge(array((int)$m['id_group']), (int)$m['id_post_group']>0 ? array((int)$m['id_post_group']) : array(), array_map('intval',array_filter(explode(',',(string)$m['additional_groups']),'strlen'))));
 $r=$smcFunc['db_query']('', 'SELECT id_profile,redirect,member_groups,deny_member_groups FROM {db_prefix}boards WHERE id_board={int:id} LIMIT 1',array('id'=>$id_board));
 $b=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 if (!$b || $b['redirect']!=='') return false;
 $allow=explode(',',(string)$b['member_groups']);
 $deny=empty($modSettings['deny_boards_access']) ? array() : explode(',',(string)$b['deny_member_groups']);
 $managers=empty($modSettings['board_manager_groups']) ? array() : explode(',', $modSettings['board_manager_groups']);
 if (!array_intersect($groups,array_merge($allow,$managers)) || array_intersect($groups,array_diff($deny,$managers))) return false;
 // Local moderator membership is specific to this board.
 $r=$smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}moderators WHERE id_board={int:board} AND id_member={int:member}',array('board'=>$id_board,'member'=>$id_member));
 $local=$smcFunc['db_num_rows']($r)>0; $smcFunc['db_free_result']($r);
 $r=$smcFunc['db_query']('', 'SELECT id_group FROM {db_prefix}moderator_groups WHERE id_board={int:board} AND id_group IN ({array_int:groups})',array('board'=>$id_board,'groups'=>$groups));
 $local=$local || $smcFunc['db_num_rows']($r)>0; $smcFunc['db_free_result']($r);
 if ($local) $groups[]=3;
 $permission=$action==='move'?'move_any':(in_array($action,array('pin','unpin'),true)?'make_sticky':'lock_any');
 $r=$smcFunc['db_query']('', 'SELECT add_deny FROM {db_prefix}board_permissions WHERE id_profile={int:profile} AND id_group IN ({array_int:groups}) AND permission={string:perm}',array('profile'=>(int)$b['id_profile'],'groups'=>$groups,'perm'=>$permission));
 $grant=false;$deny=false;
 while($v=$smcFunc['db_fetch_assoc']($r)){if (empty($v['add_deny'])) $deny=true;else $grant=true;}
 $smcFunc['db_free_result']($r);
 return $grant && (empty($modSettings['permission_enable_deny']) || !$deny);
}
function BTT_authorized_at_execution($row,$board)
{
 global $modSettings;
 if (empty($modSettings['btt_recheck_permissions'])) return true;
 $action=(string)$row['action'];
 if (!BTT_member_can((int)$row['id_member'],$action,(int)$board)) return false;
 if ($action==='move' && !BTT_member_can((int)$row['id_member'],'move',(int)$row['target_board'])) return false;
 return true;
}
/** Validate current board and action state before retrying a claimed job. */
function BTT_action_already_applied($row,$info)
{
 global $modSettings;
 if (!$info) return $row['action']==='delete';
 switch($row['action'])
 {
  case 'lock': return (int)$info['locked']!==0;
  case 'unlock': return (int)$info['locked']===0;
  case 'pin': return (int)$info['is_sticky']!==0;
  case 'unpin': return (int)$info['is_sticky']===0;
  case 'move': return (int)$info['id_board']===(int)$row['target_board'];
  case 'delete': return !empty($modSettings['recycle_enable']) && (int)$modSettings['recycle_board']>0 && (int)$info['id_board']===(int)$modSettings['recycle_board'] && (int)$row['id_board']!==(int)$info['id_board'];
 }
 return false;
}
function BTT_failure_status($tries)
{
 return $tries>=5?'failed':'pending';
}
/** Native SMF moderation helpers require a numeric current member even in cron.
 * Use a guest context, not an impersonated administrator, and restore it afterwards.
 */
function BTT_native_action($callback)
{
 global $user_info;
 $previous=$user_info;
 if (!is_array($user_info)) $user_info=array();
 if (!isset($user_info['id'])) $user_info['id']=0;
 $user_info['id']=(int)$user_info['id'];
 if (!isset($user_info['is_guest'])) $user_info['is_guest']=$user_info['id']===0;
 // SMF recounts open reports when a reported topic is moved or removed, and reads this. Cron has none.
 if (!isset($user_info['mod_cache'])) $user_info['mod_cache']=array('id'=>$user_info['id'],'time'=>time(),'gq'=>'0=1','bq'=>'1=1','ap'=>array(),'mb'=>array(),'mq'=>'0=1');
 try { return $callback(); }
 finally { $user_info=$previous; }
}
function BTT_execute($row)
{
 global $smcFunc,$sourcedir,$modSettings;
 $topic=(int)$row['id_topic'];$info=BTT_topic($topic);
 // Only removal is considered completed when the topic no longer exists.
 if (!$info)
 {
  if ($row['action']==='delete') return true;
  throw new RuntimeException('Topic no longer exists; review required');
 }
 if ($info['redirect']!=='') throw new RuntimeException('Source topic is in a redirect board');
 $action=$row['action'];$board=(int)$info['id_board'];
 // Completed just before a crash: do not repeat destructive operations.
 if (BTT_action_already_applied($row,$info)) return true;
 if ($board!==(int)$row['id_board']) throw new RuntimeException('Topic board changed since scheduling; manual review required');
 if (!BTT_authorized_at_execution($row,$board)) throw new RuntimeException('Scheduling member no longer has required permissions');
 if ($action==='lock' || $action==='unlock')
 {
  $smcFunc['db_query']('', 'UPDATE {db_prefix}topics SET locked={int:value} WHERE id_topic={int:topic} AND id_board={int:board}',array('value'=>$action==='lock'?1:0,'topic'=>$topic,'board'=>$board));
 }
 elseif (in_array($action,array('pin','unpin'),true)) $smcFunc['db_query']('', 'UPDATE {db_prefix}topics SET is_sticky={int:value} WHERE id_topic={int:topic} AND id_board={int:board}',array('value'=>$action==='pin'?1:0,'topic'=>$topic,'board'=>$board));
 elseif ($action==='move')
 {
  $dest=(int)$row['target_board'];
  if (!BTT_target($dest)) throw new RuntimeException('Destination board is unavailable');
  require_once($sourcedir.'/MoveTopic.php');
  BTT_native_action(function() use ($topic,$dest) { moveTopics(array($topic),$dest); });
  $after=BTT_topic($topic);
  if (!$after || (int)$after['id_board']!==$dest) throw new RuntimeException('Move did not reach destination; inspect topic before retrying');
 }
 elseif ($action==='delete')
 {
  if (empty($modSettings['btt_delete_enabled'])) throw new RuntimeException('Timed deletion disabled by administrator');
  require_once($sourcedir.'/RemoveTopic.php');
  BTT_native_action(function() use ($topic) { removeTopics(array($topic),true,false,true); });
  if (!BTT_action_already_applied($row,BTT_topic($topic))) throw new RuntimeException('Removal did not complete; inspect topic before retrying');
 }
 else throw new RuntimeException('Unknown action');
 return true;
}
/** Only one worker, or one change to the queue, at a time. Waits up to $wait seconds. */
function BTT_acquire_lock($wait=0)
{
 global $smcFunc,$db_prefix,$db_name;
 $lock='btt_'.sha1($db_name.':'.$db_prefix);
 if (stripos($smcFunc['db_title'],'postgre')===false)
 {
  $r=$smcFunc['db_query']('', 'SELECT GET_LOCK({string:name}, {int:wait}) AS acquired',array('name'=>$lock,'wait'=>(int)$wait));
  $got=$smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
  return !empty($got['acquired']) ? $lock : false;
 }
 $until=microtime(true)+$wait;
 do
 {
  $r=$smcFunc['db_query']('', 'SELECT CASE WHEN pg_try_advisory_lock({int:key}) THEN 1 ELSE 0 END AS acquired',array('key'=>crc32($lock)));
  $got=$smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
  if (!empty($got['acquired'])) return $lock;
  usleep(200000);
 }
 while (microtime(true)<$until);
 return false;
}
function BTT_release_lock($lock)
{
 global $smcFunc;
 if (stripos($smcFunc['db_title'],'postgre')===false) $r=$smcFunc['db_query']('', 'SELECT RELEASE_LOCK({string:name})',array('name'=>$lock));
 else $r=$smcFunc['db_query']('', 'SELECT pg_advisory_unlock({int:key})',array('key'=>crc32($lock)));
 $smcFunc['db_free_result']($r);
}
/**
 * SMF's task runs when the next timer is due, and once a day when nothing is waiting.
 * Call this after changing the queue. While the task itself runs, SMF works out its own next time afterwards.
 */
function BTT_reschedule($running=false)
{
 global $smcFunc,$modSettings;
 $now=time(); $next=$now+86400;
 if (!empty($modSettings['btt_enabled']))
 {
  $r=$smcFunc['db_query']('', 'SELECT status,MIN(GREATEST(execute_at,retry_at)) AS due,MIN(claimed_at) AS claimed FROM {db_prefix}btt_timers WHERE status IN ({array_string:active}) GROUP BY status',array('active'=>array('pending','processing')));
  while ($row=$smcFunc['db_fetch_assoc']($r)) $next=min($next,$row['status']==='pending'?(int)$row['due']:(int)$row['claimed']+901);
  $smcFunc['db_free_result']($r);
 }
 // A timer can be due and still have to wait for an earlier one, so look again in a minute at the soonest.
 $next=max($next,$running?$now+60:$now);
 $smcFunc['db_query']('', 'UPDATE {db_prefix}scheduled_tasks SET next_time={int:next} WHERE task={string:task}',array('next'=>$next,'task'=>'btt_process'));
 if ($running) return;
 $r=$smcFunc['db_query']('', 'SELECT MIN(next_time) AS next_time FROM {db_prefix}scheduled_tasks WHERE disabled={int:no}',array('no'=>0));
 $row=$smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
 $first=!empty($row['next_time'])?(int)$row['next_time']:$now+86400;
 if (!isset($modSettings['next_task_time']) || (int)$modSettings['next_task_time']!==$first) updateSettings(array('next_task_time'=>$first));
}
function scheduled_btt_process()
{
 global $smcFunc,$modSettings;
 if (empty($modSettings['btt_enabled'])) { BTT_reschedule(true); return true; }
 $now=time();
 $lock=BTT_acquire_lock();
 if (!$lock) return true;
 try {
 // Interrupted jobs require explicit review; their side effects may already exist.
 $smcFunc['db_query']('', 'UPDATE {db_prefix}btt_timers SET status={string:failed},error_message={string:reason} WHERE status={string:processing} AND claimed_at < {int:expiry}',array('failed'=>'failed','processing'=>'processing','reason'=>'Interrupted execution; inspect topic before retrying','expiry'=>$now-900));
 $r=$smcFunc['db_query']('', 'SELECT * FROM {db_prefix}btt_timers WHERE status={string:pending} AND execute_at<={int:now} AND retry_at<={int:now} ORDER BY execute_at,id_timer LIMIT 20',array('pending'=>'pending','now'=>$now));
 $items=array();while($row=$smcFunc['db_fetch_assoc']($r))$items[]=$row;$smcFunc['db_free_result']($r);
 foreach($items as $row)
 {
  $id=(int)$row['id_timer'];
  $prior=$smcFunc['db_query']('', 'SELECT id_timer FROM {db_prefix}btt_timers WHERE id_topic={int:topic} AND status IN ({array_string:active}) AND (execute_at < {int:due} OR (execute_at={int:due} AND id_timer < {int:id})) LIMIT 1',array('topic'=>(int)$row['id_topic'],'active'=>array('pending','processing'),'due'=>(int)$row['execute_at'],'id'=>$id));
  $blocked=$smcFunc['db_num_rows']($prior)>0; $smcFunc['db_free_result']($prior);
  if ($blocked) continue;
  // Claim is atomic, with a status and retry timestamp guard.
  $smcFunc['db_query']('', 'UPDATE {db_prefix}btt_timers SET status={string:processing},claimed_at={int:now},attempts=attempts+1 WHERE id_timer={int:id} AND status={string:pending} AND retry_at<={int:now}',array('processing'=>'processing','now'=>time(),'id'=>$id,'pending'=>'pending'));
  if (!$smcFunc['db_affected_rows']()) continue;
  try
  {
   $permit=true;
   call_integration_hook('integrate_btt_before_execute',array(&$row,&$permit));
   if (!$permit) throw new RuntimeException('An integration vetoed this timer');
   BTT_execute($row);
   $smcFunc['db_query']('', 'UPDATE {db_prefix}btt_timers SET status={string:done},completed_at={int:now},error_message={string:empty} WHERE id_timer={int:id} AND status={string:processing}',array('done'=>'done','now'=>time(),'empty'=>'','id'=>$id,'processing'=>'processing'));
   // Observer failures must never make a successfully executed action retry.
   try { call_integration_hook('integrate_btt_executed',array($row)); }
   catch (Throwable $observer_error) { log_error('Topic Timers observer error: '.$observer_error->getMessage(),'general'); }
  }
  catch (Throwable $e)
  {
   $tries=(int)$row['attempts']+1;
   $status=in_array($row['action'],array('move','delete'),true) ? 'failed' : BTT_failure_status($tries);
   // Permission and changed-board failures require human intervention.
   if (strpos($e->getMessage(),'permission')!==false || strpos($e->getMessage(),'board changed')!==false || strpos($e->getMessage(),'no longer has')!==false || strpos($e->getMessage(),'no longer exists')!==false || strpos($e->getMessage(),'vetoed')!==false) $status='failed';
   $delay=min(3600,60*(1<<min($tries,5)));
   $smcFunc['db_query']('', 'UPDATE {db_prefix}btt_timers SET status={string:status},retry_at={int:next},error_message={string:error} WHERE id_timer={int:id} AND status={string:processing}',array('status'=>$status,'next'=>time()+$delay,'error'=>substr($e->getMessage(),0,250),'id'=>$id,'processing'=>'processing'));
  }
 }
 BTT_reschedule(true);
 return true;
 } finally {
  BTT_release_lock($lock);
 }
}
