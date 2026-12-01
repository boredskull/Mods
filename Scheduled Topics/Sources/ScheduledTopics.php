<?php
/**
 * BoredSkull Scheduled Topics 1.0.10
 * Copyright (c) 2026 BoredSkull. ISC licence.
 * Hooks only; no SMF core/theme source edits.
 */
if (!defined('SMF')) exit;
define('BST_VERSION', '1.0.10');

function BST_language()
{
 static $loaded = false;
 if ($loaded) return;
 loadLanguage('ScheduledTopics', 'english', false);
 loadLanguage('ScheduledTopics', '', false);
 $loaded = true;
}
function BST_credits()
{
 global $context,$txt;
 BST_language();
 $context['credits_modifications'][] = sprintf($txt['bst_credits'], BST_VERSION);
}

function BST_actions(&$actions) { $actions['bstschedule'] = array('ScheduledTopics.php','BST_dispatch'); }
function BST_admin_areas(&$areas)
{
 global $txt;
 BST_language();
 $txt['bst'] = $txt['bst_admin'];
 if (isset($areas['config']['areas']['modsettings']))
  $areas['config']['areas']['modsettings']['subsections']['bst'] = array($txt['bst']);
}
function BST_admin_tabs(&$subActions)
{
 global $context, $txt;
 BST_language();
 $txt['bst'] = $txt['bst_admin'];
 $subActions['bst'] = 'BST_admin';
 $context[$context['admin_menu_name']]['tab_data']['tabs']['bst'] = array('description'=>$txt['bst_description']);
}
function BST_authorized()
{
 global $user_info,$modSettings;
 return !empty($user_info['id']) && empty($user_info['is_guest']) && !empty($modSettings['bst_enabled']) && (allowedTo('admin_forum') || !empty($modSettings['bst_members'])) && !BST_restricted_request();
}
function BST_post_end()
{
 global $context,$scripturl,$board,$topic,$txt;
 if (empty($board) || !empty($topic) || !empty($context['current_topic']) || !empty($context['make_event']) || !empty($context['make_poll']) || !empty($context['editing']) || !empty($_REQUEST['msg']) || isset($_REQUEST['xml']) || !BST_authorized() || !allowedTo('post_new')) return;
 BST_language();
 $link = htmlspecialchars($scripturl . '?action=bstschedule;sa=compose;board=' . (int)$board, ENT_QUOTES, 'UTF-8');
 $label = htmlspecialchars($txt['bst_schedule_instead'], ENT_QUOTES, 'UTF-8');
 $context['posting_fields']['bst_schedule'] = array(
  'label'=>array('html'=>'<span>'.htmlspecialchars($txt['bst_title'], ENT_QUOTES, 'UTF-8').'</span>'),
  'input'=>array('type'=>'text','html'=>'<a class="button" href="'.$link.'">'.$label.'</a> <span class="smalltext">'.htmlspecialchars($txt['bst_schedule_help'], ENT_QUOTES, 'UTF-8').'</span>')
 );
}
function BST_admin()
{
 global $context,$txt,$modSettings,$scripturl;
 isAllowedTo('admin_forum');
 BST_language();
 if (isset($_POST['bst_save']))
 {
  checkSession();
  updateSettings(array('bst_enabled'=>empty($_POST['bst_enabled'])?0:1,'bst_members'=>empty($_POST['bst_members'])?0:1));
  redirectexit('action=admin;area=modsettings;sa=bst');
 }
 $context['page_title']=$txt['bst_title'];
 $context['bst_settings']=array('enabled'=>!empty($modSettings['bst_enabled']),'members'=>!empty($modSettings['bst_members']));
 $context['bst_admin']=true;
 $context['bst_diagnostics']=BST_diagnostics();
 $context['bst_dashboard']=$scripturl.'?action=bstschedule';
 loadTemplate('ScheduledTopics');$context['sub_template']='bst_admin';
}
function BST_dispatch()
{
 global $context,$user_info,$modSettings,$smcFunc,$scripturl,$board,$sourcedir,$txt;
 BST_language();
 if (!BST_authorized()) fatal_lang_error('bst_error_unavailable',false);
 $context['page_title']=$txt['bst_title'];$context['robot_no_index']=true;
 loadTemplate('ScheduledTopics');
 $sa=isset($_REQUEST['sa'])?$_REQUEST['sa']:'list';
 if ($sa==='save')
 {
  checkSession('post');
  if (!isset($_POST['subject'], $_POST['message']) || !is_string($_POST['subject']) || !is_string($_POST['message']) || trim($_POST['subject']) === '' || trim($_POST['message']) === '') fatal_lang_error('bst_error_required',false);
  $b=(int)($_POST['board']??0); $id=(int)($_POST['id']??0);
  BST_check_board($b);
  if (!isset($_POST['publish_at']) || !is_string($_POST['publish_at'])) fatal_lang_error('bst_error_time_invalid',false);
  $at=trim($_POST['publish_at']);
  $tz=new DateTimeZone('UTC');
  $dt=DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i',$at,$tz);
  if (!$dt || $dt->format('Y-m-d\\TH:i')!==$at || $dt->getTimestamp()<=time()+30) fatal_lang_error('bst_error_time_future',false);
  $subject=trim((string)$_POST['subject']);$message=trim((string)$_POST['message']);
  if ($smcFunc['strlen']($subject)>100 || strlen($subject)>255 || !BST_draft_fits($message)) fatal_lang_error('bst_error_length',false);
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
  redirectexit('action=bstschedule');
 }
 if (in_array($sa,array('retry','clear'),true))
 {
  checkSession('post');
  BST_recover((int)($_POST['id']??0),$sa);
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
   $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_queue SET publish_at={int:now} WHERE id_schedule={int:id} AND status={string:pending}',array('now'=>time()-1,'id'=>$id,'pending'=>'pending'));
   BST_publish_one($id);
  }
  redirectexit('action=bstschedule');
 }
 if ($sa==='compose' || $sa==='edit')
 {
  $id=$sa==='edit'?(int)($_REQUEST['id']??0):0;
  $row=array('id_schedule'=>0,'id_board'=>(int)$board,'subject'=>'','body'=>'','publish_at'=>time()+3600);
  if ($id) { $row=BST_assert_owner($id); BST_check_board((int)$row['id_board']); }
  $context['bst_row']=$row;
  $context['bst_boards']=BST_boards();
  if (empty($context['bst_boards'])) fatal_lang_error('bst_error_no_boards', false);
  $context['sub_template']='bst_compose';return;
 }
 $per_page = 100;
 $params = array('member'=>(int)$user_info['id']);
 $req = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}bst_queue WHERE id_member={int:member}', $params);
 list($total) = $smcFunc['db_fetch_row']($req);
 $smcFunc['db_free_result']($req);
 $start = min(max(0, (int)($_GET['start'] ?? 0)), max(0, $total - 1));
 $context['bst_pages'] = constructPageIndex($scripturl . '?action=bstschedule', $start, $total, $per_page);
 if ($total <= $per_page) $context['bst_pages'] = '';
 $req = $smcFunc['db_query']('', '
  SELECT q.id_schedule,q.id_board,q.subject,q.publish_at,q.status,q.id_topic,q.error_message,q.updated_at
  FROM {db_prefix}bst_queue AS q
  WHERE q.id_member={int:member}
  ORDER BY CASE WHEN q.status={string:failed} OR (q.status={string:publishing} AND q.updated_at<{int:stale}) THEN 0
    WHEN q.status={string:pending} THEN 1 WHEN q.status={string:publishing} THEN 2 ELSE 3 END,
    CASE WHEN q.status={string:pending} THEN q.publish_at END ASC, q.updated_at DESC, q.id_schedule DESC
  LIMIT {int:limit} OFFSET {int:start}', $params + array('failed'=>'failed','publishing'=>'publishing','pending'=>'pending','stale'=>time()-3600,'limit'=>$per_page,'start'=>$start));
 $context['bst_rows']=array();while($r=$smcFunc['db_fetch_assoc']($req))$context['bst_rows'][]=$r;$smcFunc['db_free_result']($req);
 $context['sub_template']='bst_list';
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
 if(!$b)fatal_lang_error('bst_error_select_board',false);
 foreach(BST_boards() as $row)if((int)$row['id_board']===$b)return;
 fatal_lang_error('bst_error_board_permission',false);
}
function BST_assert_owner($id)
{
 global $smcFunc,$user_info;
 $r=$smcFunc['db_query']('', 'SELECT * FROM {db_prefix}bst_queue WHERE id_schedule={int:id} AND id_member={int:member} AND status={string:pending} LIMIT 1',array('id'=>$id,'member'=>$user_info['id'],'pending'=>'pending'));
 $row=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 if(!$row)fatal_lang_error('bst_error_not_pending',false);return $row;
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
function BST_diagnostics()
{
 global $smcFunc,$modSettings;
 $r=$smcFunc['db_query']('', 'SELECT next_time,disabled FROM {db_prefix}scheduled_tasks WHERE task={string:task} LIMIT 1',array('task'=>'bst_publish'));
 $task=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 $r=$smcFunc['db_query']('', 'SELECT COUNT(*) AS total FROM {db_prefix}bst_queue WHERE status={string:status} AND publish_at<={int:now}',array('status'=>'pending','now'=>time()));
 $due=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 return array('task'=>$task,'last_start'=>(int)($modSettings['bst_last_start']??0),'last_finish'=>(int)($modSettings['bst_last_finish']??0),'due'=>(int)$due['total']);
}
function scheduled_bst_publish()
{
 global $smcFunc,$modSettings,$sourcedir,$txt;
 if (empty($modSettings['bst_enabled'])) return true;
 updateSettings(array('bst_last_start'=>time()));
 require_once($sourcedir.'/Load.php');
 require_once($sourcedir.'/Security.php');
 if (function_exists('loadEssentialThemeData')) loadEssentialThemeData();
 BST_language();
 $r=$smcFunc['db_query']('', 'SELECT id_schedule FROM {db_prefix}bst_queue WHERE status={string:pending} AND publish_at<={int:now} ORDER BY publish_at LIMIT 20',array('pending'=>'pending','now'=>time()));
 $ids=array();while($v=$smcFunc['db_fetch_assoc']($r))$ids[]=(int)$v['id_schedule'];$smcFunc['db_free_result']($r);
 foreach($ids as $id)BST_publish_one($id);
 // A stale claim may have created a topic before interruption. Never retry blindly.
 $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_queue SET status={string:failed},error_message={string:error},updated_at={int:now} WHERE status={string:publishing} AND updated_at<{int:cutoff}',array('failed'=>'failed','error'=>$txt['bst_error_interrupted'],'now'=>time(),'publishing'=>'publishing','cutoff'=>time()-3600));
 updateSettings(array('bst_last_finish'=>time()));
 return true;
}
function BST_publish_one($id)
{
 global $smcFunc,$sourcedir,$modSettings,$user_info,$txt;
 BST_language();
 // Atomic claim prevents competing scheduled tasks from publishing the same item.
 $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_queue SET status={string:publishing},updated_at={int:now},attempts=LEAST(attempts+1,255) WHERE id_schedule={int:id} AND status={string:pending} AND publish_at<={int:now}',array('publishing'=>'publishing','pending'=>'pending','now'=>time(),'id'=>$id));
 if(!$smcFunc['db_affected_rows']())return false;
 $req=$smcFunc['db_query']('', 'SELECT q.*,m.real_name,m.member_name,m.email_address,m.is_activated,m.id_group,m.id_post_group,m.additional_groups,m.warning,m.member_ip,m.member_ip2,b.id_board AS board_exists,b.redirect,b.id_profile,b.count_posts FROM {db_prefix}bst_queue AS q LEFT JOIN {db_prefix}members AS m ON(m.id_member=q.id_member) LEFT JOIN {db_prefix}boards AS b ON(b.id_board=q.id_board) WHERE q.id_schedule={int:id}',array('id'=>$id));
 $row=$smcFunc['db_fetch_assoc']($req);$smcFunc['db_free_result']($req);
 if(!$row || empty($row['board_exists']) || !empty($row['redirect']) || empty($row['member_name']) || (int)$row['is_activated']!==1)
 {BST_fail($id,$txt['bst_error_author_board']);return false;}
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
  if (trim($subject)==='' || trim($body)==='' || !BST_draft_fits($row['body']) || !BST_body_fits($body)) throw new RuntimeException($txt['bst_error_length']);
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
  if (defined('SMF') && function_exists('trackStats')) trackStats();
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

/** Do not grant member scheduling to muted, moderated or banned sessions. */
function BST_restricted_request()
{
 global $user_info,$modSettings;
 if (!empty($_SESSION['ban']['cannot_post']) || !empty($_SESSION['ban']['cannot_access']) || !empty($_SESSION['ban']['cannot_login'])) return true;
 $warning=(int)($user_info['warning']??0);
 return (!empty($modSettings['warning_mute']) && $warning >= (int)$modSettings['warning_mute']) || (!empty($modSettings['warning_moderate']) && $warning >= (int)$modSettings['warning_moderate']);
}
/** Revalidate the author's current account, board access and normal posting permission at delivery. */
function BST_publication_allowed(array $row)
{
 global $smcFunc,$modSettings,$user_info,$sourcedir;
 $groups=array((int)$row['id_group'],(int)$row['id_post_group']);
 if (!empty($row['additional_groups'])) $groups=array_merge($groups,array_map('intval',explode(',',$row['additional_groups'])));
 $groups=array_values(array_unique(array_diff($groups,array(-1,3))));
 if (in_array(1,$groups,true)) return true;
 if (empty($modSettings['bst_members']) || (int)$row['is_activated']!==1) return false;
 foreach(array('warning_mute','warning_moderate') as $setting) if (!empty($modSettings[$setting]) && (int)$row['warning'] >= (int)$modSettings[$setting]) return false;
 // Check current account, email and last recorded IP bans without modifying a visitor's session.
 $conditions=array('bi.id_member=m.id_member','m.email_address LIKE bi.email_address','m.member_ip BETWEEN bi.ip_low AND bi.ip_high','m.member_ip2 BETWEEN bi.ip_low AND bi.ip_high');
 $params=array('member'=>(int)$row['id_member'],'now'=>time());
 if (empty($modSettings['disableHostnameLookup'])) {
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
