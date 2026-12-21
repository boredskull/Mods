<?php
/**
 * BoredSkull Scheduled Topics 1.1.0: the publishing queue, composer and settings. Only loaded on those pages.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 * Hooks only; no SMF core/theme source edits.
 */
if (!defined('SMF')) exit;
function BST_dispatch()
{
 global $context,$user_info,$modSettings,$smcFunc,$scripturl,$board,$sourcedir,$txt;
 loadLanguage('ScheduledTopicsMenu+ScheduledTopics', '', false);
 if (!BST_authorized()) fatal_lang_error('bst_error_unavailable',false);
 $context['page_title']=$txt['bst_title'];$context['robot_no_index']=true;
 $sa=isset($_REQUEST['sa'])?$_REQUEST['sa']:'list';
 if ($sa==='save')
 {
  checkSession('post');
  require_once($sourcedir.'/ScheduledTopicsPublish.php');
  if (!isset($_POST['subject'], $_POST['message']) || !is_string($_POST['subject']) || !is_string($_POST['message']) || trim($_POST['subject']) === '' || trim($_POST['message']) === '') fatal_lang_error('bst_error_required',false);
  $b=(int)($_POST['board']??0); $id=(int)($_POST['id']??0);
  BST_check_board($b);
  if (!isset($_POST['publish_at']) || !is_string($_POST['publish_at'])) fatal_lang_error('bst_error_time_invalid',false);
  $at=trim($_POST['publish_at']);
  $tz=new DateTimeZone('UTC');
  $dt=DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i',$at,$tz);
  if (!$dt || $dt->format('Y-m-d\\TH:i')!==$at || $dt->getTimestamp()<=time()+30) fatal_lang_error('bst_error_time_future',false);
  $subject=trim((string)$_POST['subject']);$message=trim((string)$_POST['message']);
  if ($smcFunc['strlen']($subject)>100 || BST_stored_length($subject)>255 || !BST_draft_fits($message)) fatal_lang_error('bst_error_length',false);
  if (!BST_body_fits(BST_prepare_body($message, $user_info))) fatal_lang_error('bst_error_length',false);
  if (!allowedTo('admin_forum')) spamProtection('post');
  $owner=(int)$user_info['id'];$now=time();
  if ($id)
  {
   $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_queue SET subject={string:subject},body={string:body},id_board={int:board},publish_at={int:at},updated_at={int:now},error_message={string:empty} WHERE id_schedule={int:id} AND id_member={int:member} AND status={string:pending}',array('subject'=>$subject,'body'=>$message,'board'=>$b,'at'=>$dt->getTimestamp(),'now'=>$now,'empty'=>'','id'=>$id,'member'=>$owner,'pending'=>'pending'));
   // MySQL also reports zero changed rows for an identical edit.
   if (!$smcFunc['db_affected_rows']())
    BST_assert_owner($id);
  }
  else $smcFunc['db_insert']('', '{db_prefix}bst_queue',array('id_member'=>'int','id_board'=>'int','subject'=>'string-255','body'=>'string','publish_at'=>'int','created_at'=>'int','updated_at'=>'int','status'=>'string-16'),array($owner,$b,$subject,$message,$dt->getTimestamp(),$now,$now,'pending'),array('id_schedule'));
  BST_wake($dt->getTimestamp());
  redirectexit('action=bstschedule');
 }
 if (in_array($sa,array('retry','clear'),true))
 {
  checkSession('post');
  BST_recover((int)($_POST['id']??0),$sa);
  if ($sa==='retry') {require_once($sourcedir.'/ScheduledTopicsPublish.php');BST_wake(time());}
  redirectexit('action=bstschedule');
 }
 if ($sa==='cancel' || $sa==='now')
 {
  checkSession('post');
  $id = (int) ($_POST['id'] ?? 0);
  if ($sa === 'cancel')
  {
   $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_queue SET status={string:cancelled},updated_at={int:now} WHERE id_schedule={int:id} AND id_member={int:owner} AND status={string:pending}', array('cancelled'=>'cancelled','now'=>time(),'id'=>$id,'owner'=>(int)$user_info['id'],'pending'=>'pending'));
   if (!$smcFunc['db_affected_rows']()) fatal_lang_error('bst_error_not_pending',false);
  }
  else
  {
   $owned=BST_assert_owner($id);
   BST_check_board((int)$owned['id_board']);
   if (!allowedTo('admin_forum')) spamProtection('post');
   require_once($sourcedir.'/ScheduledTopicsPublish.php');
   BST_publish_one($id, true);
  }
  redirectexit('action=bstschedule');
 }
 if ($sa==='compose' || $sa==='edit')
 {
  $id=$sa==='edit'?(int)($_REQUEST['id']??0):0;
  $row=array('id_schedule'=>0,'id_board'=>(int)$board,'subject'=>'','body'=>'','publish_at'=>time()+3600);
  if ($id) $row=BST_assert_owner($id);
  $context['bst_row']=$row;
  $context['bst_boards']=BST_boards();
  if ($id && !in_array((int)$row['id_board'], array_map('intval', array_column($context['bst_boards'], 'id_board')), true)) fatal_lang_error('bst_error_board_permission',false);
  if (empty($context['bst_boards'])) fatal_lang_error('bst_error_no_boards', false);
  BST_assets();$context['sub_template']='bst_compose';return;
 }
 $per_page = 100;
 $params = array('member'=>(int)$user_info['id']);
 $start = max(0, (int)($_GET['start'] ?? 0));
 $context['bst_pages'] = '';
 // Most queues fit on one page, which needs no separate count: ask for one row more than fits.
 $rows = $start ? array() : BST_queue_rows($params, $per_page + 1, 0);
 if ($start || count($rows) > $per_page)
 {
  $req = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}bst_queue WHERE id_member={int:member}', $params);
  list($total) = $smcFunc['db_fetch_row']($req);
  $smcFunc['db_free_result']($req);
  $start = min($start, max(0, $total - 1));
  $context['bst_pages'] = constructPageIndex($scripturl . '?action=bstschedule', $start, $total, $per_page);
  if ($total <= $per_page) $context['bst_pages'] = '';
  $rows = $start || !$rows ? BST_queue_rows($params, $per_page, $start) : array_slice($rows, 0, $per_page);
 }
 $context['bst_rows'] = $rows;
 BST_assets();
 $context['sub_template']='bst_list';
}
function BST_queue_rows($params, $limit, $start)
{
 global $smcFunc;
 $req = $smcFunc['db_query']('', '
  SELECT q.id_schedule,q.id_board,q.subject,q.publish_at,q.status,q.id_topic,q.error_message,q.updated_at
  FROM {db_prefix}bst_queue AS q
  WHERE q.id_member={int:member}
  ORDER BY CASE WHEN q.status={string:failed} OR (q.status={string:publishing} AND q.updated_at<{int:stale}) THEN 0
    WHEN q.status={string:pending} THEN 1 WHEN q.status={string:publishing} THEN 2 ELSE 3 END,
    CASE WHEN q.status={string:pending} THEN q.publish_at END ASC, q.updated_at DESC, q.id_schedule DESC
  LIMIT {int:limit} OFFSET {int:start}', $params + array('failed'=>'failed','publishing'=>'publishing','pending'=>'pending','stale'=>time()-3600,'limit'=>$limit,'start'=>$start));
 $rows=array();while($r=$smcFunc['db_fetch_assoc']($req)){$r['subject']=BST_decode($r['subject']);$rows[]=$r;}$smcFunc['db_free_result']($req);
 return $rows;
}
function BST_boards()
{
 global $smcFunc;
 $allow=boardsAllowedTo('post_new');
 $filter=in_array(0,$allow)?null:array_map('intval',$allow);
 if (!$allow)return array();
 $sql='SELECT id_board,name FROM {db_prefix}boards WHERE redirect={string:empty}' . ($filter!==null?' AND id_board IN ({array_int:boards})':'') . ' ORDER BY board_order';
 $p=array('empty'=>'');if($filter!==null)$p['boards']=$filter;
 $r=$smcFunc['db_query']('',$sql,$p);$out=array();while($v=$smcFunc['db_fetch_assoc']($r))$out[]=$v;$smcFunc['db_free_result']($r);return $out;
}
function BST_check_board($b)
{
 global $smcFunc;
 if(!$b)fatal_lang_error('bst_error_select_board',false);
 $allow=array_map('intval',boardsAllowedTo('post_new'));
 if(in_array(0,$allow,true)||in_array($b,$allow,true))
 {
  $r=$smcFunc['db_query']('','SELECT id_board FROM {db_prefix}boards WHERE id_board={int:board} AND redirect={string:empty}',array('board'=>$b,'empty'=>''));
  $found=$smcFunc['db_num_rows']($r)>0;$smcFunc['db_free_result']($r);
  if($found)return;
 }
 fatal_lang_error('bst_error_board_permission',false);
}
/** SMF's database layer turns emoji into codes on older character sets, so measure what will be saved. */
function BST_stored_length($text)
{
 global $smcFunc;
 return strlen(isset($smcFunc['fix_utf8mb4'])?$smcFunc['fix_utf8mb4']($text):$text);
}
/** Template, styles and script for this mod's own pages. */
function BST_assets()
{
 $o=array('default_theme'=>true,'minimize'=>false,'seed'=>'?v='.BST_VERSION);
 loadTemplate('ScheduledTopics');
 loadCSSFile('ScheduledTopics.css',$o+array('order_pos'=>9500),'bst_css');
 loadJavaScriptFile('ScheduledTopics.js',$o+array('defer'=>true),'bst_js');
}
function BST_assert_owner($id)
{
 global $smcFunc,$user_info;
 $r=$smcFunc['db_query']('', 'SELECT * FROM {db_prefix}bst_queue WHERE id_schedule={int:id} AND id_member={int:member} AND status={string:pending} LIMIT 1',array('id'=>$id,'member'=>$user_info['id'],'pending'=>'pending'));
 $row=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 if(!$row)fatal_lang_error('bst_error_not_pending',false);
 $row['subject']=BST_decode($row['subject']);$row['body']=BST_decode($row['body']);
 return $row;
}
/** Recover only the owner's failed or stale queue entries. Never delete forum posts. */
function BST_recover($id,$action)
{
 global $smcFunc,$user_info;
 $r=$smcFunc['db_query']('', 'SELECT * FROM {db_prefix}bst_queue WHERE id_schedule={int:id} AND id_member={int:owner}',array('id'=>$id,'owner'=>(int)$user_info['id']));
 $row=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 if (!$row || !($row['status']==='failed' || ($row['status']==='publishing' && (int)$row['updated_at']<time()-3600))) fatal_lang_error('bst_error_recover',false);
 $params=array('id'=>$id,'owner'=>(int)$user_info['id'],'status'=>$row['status'],'updated'=>(int)$row['updated_at']);
 if ($action==='clear') {
  $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bst_queue WHERE id_schedule={int:id} AND id_member={int:owner} AND status={string:status} AND updated_at={int:updated}',$params);
  return;
 }
 BST_check_board((int)$row['id_board']);
 if (!allowedTo('admin_forum')) spamProtection('post');
 if (!empty($row['id_topic'])) fatal_lang_error('bst_error_already_created',false);
 // Legacy interrupted rows lack a reliable topic ID. Conservatively block a matching subject.
 $subject=$smcFunc['substr'](str_replace(array("\r","\n","\t"),'',$smcFunc['htmlspecialchars']($row['subject'],ENT_QUOTES)),0,100);
 $r=$smcFunc['db_query']('', 'SELECT t.id_topic FROM {db_prefix}topics AS t INNER JOIN {db_prefix}messages AS m ON (m.id_msg=t.id_first_msg) WHERE t.id_board={int:board} AND t.id_member_started={int:owner} AND m.poster_time>={int:created} AND m.subject={string:subject} LIMIT 1',array('board'=>(int)$row['id_board'],'owner'=>(int)$row['id_member'],'created'=>(int)$row['created_at'],'subject'=>$subject));
 $match=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 if ($match) fatal_lang_error('bst_error_matching_topic',false);
 if (empty($_POST['verified'])) fatal_lang_error('bst_error_verify',false);
 $params+=array('pending'=>'pending','now'=>time(),'empty'=>'');
 $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_queue SET status={string:pending},publish_at={int:now},updated_at={int:now},error_message={string:empty} WHERE id_schedule={int:id} AND id_member={int:owner} AND status={string:status} AND updated_at={int:updated} AND id_topic=0',$params);
}
function BST_admin()
{
 global $context,$txt,$modSettings,$scripturl,$sourcedir;
 isAllowedTo('admin_forum');
 loadLanguage('ScheduledTopics', '', false);
 if (isset($_POST['bst_save']))
 {
  checkSession();
  $was=!empty($modSettings['bst_enabled']);
  updateSettings(array('bst_enabled'=>empty($_POST['bst_enabled'])?0:1,'bst_members'=>empty($_POST['bst_members'])?0:1));
  // Switched back on: look for overdue topics straight away.
  if (!$was && !empty($modSettings['bst_enabled'])) {require_once($sourcedir.'/ScheduledTopicsPublish.php');BST_wake(time());}
  redirectexit('action=admin;area=modsettings;sa=bst');
 }
 $context['page_title']=$txt['bst_title'];
 $context['bst_settings']=array('enabled'=>!empty($modSettings['bst_enabled']),'members'=>!empty($modSettings['bst_members']));
 $context['bst_admin']=true;
 $context['bst_diagnostics']=BST_diagnostics();
 $context['bst_dashboard']=$scripturl.'?action=bstschedule';
 BST_assets();$context['sub_template']='bst_admin';
}
function BST_diagnostics()
{
 global $smcFunc,$modSettings;
 $r=$smcFunc['db_query']('', 'SELECT next_time,disabled FROM {db_prefix}scheduled_tasks WHERE task={string:task} LIMIT 1',array('task'=>'bst_publish'));
 $task=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 $r=$smcFunc['db_query']('', 'SELECT COUNT(*) AS total FROM {db_prefix}bst_queue WHERE status={string:status} AND publish_at<={int:now}',array('status'=>'pending','now'=>time()));
 $due=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 return array('task'=>$task,'last_start'=>(int)($modSettings['bst_last_start']??0),'last_finish'=>(int)($modSettings['bst_last_finish']??0),'due'=>(int)$due['total']);
}
