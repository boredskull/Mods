<?php
/** Shared Drafts 1.2.0: publishing, and recovering a publication that was interrupted. ISC licence. */
if (!defined('SMF')) die('No direct access');
require_once(__DIR__.'/SharedDrafts-Workspace.php');

/** Publish a draft. Returns the new topic ID. */
function BSD_publish($draft,$options=array())
{
 global $smcFunc,$user_info,$sourcedir,$modSettings;
 $id=(int)$draft['id_draft'];
 $original=$draft;
 $allow=true;
 try { call_integration_hook('integrate_bsd_before_publish',array(&$allow,&$draft)); }
 catch (Throwable $e) { fatal_error(BSD_text('error_22'),false); }
 if (!$allow) fatal_error(BSD_text('error_23'),false);
 // Integrations may change content, but never its destination, identity, author or version.
 foreach (array('id_draft','id_board','id_creator','version','status') as $field)
  if (!isset($draft[$field]) || (string)$draft[$field] !== (string)$original[$field]) fatal_error(BSD_text('error_24'),false);
 if (!is_string($draft['subject']) || !is_string($draft['body'])) fatal_error(BSD_text('error_25'),false);
 $rawsubject=trim($draft['subject']); $rawbody=trim($draft['body']);
 if ($rawsubject==='' || $rawbody==='') fatal_error(BSD_text('error_26'),false);
 if (!BSD_can_publish((int)$draft['id_board'])) fatal_error(BSD_text('error_27'),false);
 require_once($sourcedir.'/Subs-Post.php');
 // Prepare content before claiming the draft. Any failure leaves it editable.
 $mentioned=array();
 try
 {
  $subject=$smcFunc['htmlspecialchars']($rawsubject,ENT_QUOTES);
  $body=$smcFunc['htmlspecialchars']($rawbody,ENT_QUOTES);
  preparsecode($body);
  // createPost() only sends mention alerts for members that the caller resolves, as Post2() does.
  if (!empty($modSettings['enable_mentions']) && allowedTo('mention'))
  {
   require_once($sourcedir.'/Mentions.php');
   if (class_exists('Mentions') && method_exists('Mentions','getMentionedMembers'))
   {
    $mentioned=Mentions::getMentionedMembers($body);
    if (method_exists('Mentions','getBody')) $body=Mentions::getBody($body,$mentioned);
    if (method_exists('Mentions','verifyMentionedMembers')) $mentioned=Mentions::verifyMentionedMembers($body,$mentioned);
   }
  }
  if (!BSD_prepared_fits($subject,$body)) throw new RuntimeException('Prepared message or subject exceeds the storage limit.');
  if (trim(strip_tags($body))==='') throw new RuntimeException('Draft body became empty after preprocessing.');
  if (!empty($modSettings['max_messageLength']) && $smcFunc['strlen']($body)>(int)$modSettings['max_messageLength']) throw new RuntimeException('Prepared message exceeds SMF maximum length.');
 }
 catch (Throwable $e) { fatal_error(BSD_text('publish_validation'),false); }
 // A claim is intentionally irreversible without human reconciliation.
 $claim=time();
 $smcFunc['db_query']('', 'UPDATE {db_prefix}bsd_drafts SET status={string:publishing},publisher={int:publisher},publish_subject={string:subject},updated_at={int:now},editing_member=0,editing_since=0 WHERE id_draft={int:id} AND status={string:draft} AND version={int:version}',array('publishing'=>'publishing','publisher'=>$user_info['id'],'subject'=>$subject,'now'=>$claim,'id'=>$id,'draft'=>'draft','version'=>(int)$draft['version']));
 if (!$smcFunc['db_affected_rows']()) fatal_error(BSD_text('error_28'),false);
 $msg=array('subject'=>$subject,'body'=>$body,'icon'=>'xx','smileys_enabled'=>true,'approved'=>1,'send_notifications'=>true);
 if ($mentioned) $msg['mentioned_members']=$mentioned;
 $topic=array('id'=>0,'board'=>(int)$draft['id_board'],'is_approved'=>1,'mark_as_read'=>true,
  'sticky_mode'=>!empty($options['sticky']) ? 1 : null,'lock_mode'=>!empty($options['lock']) ? 1 : null);
 $poster=array('id'=>(int)$user_info['id'],'name'=>$user_info['name'],'email'=>$user_info['email'],'update_post_count'=>true);
 try
 {
  if (!createPost($msg,$topic,$poster) || empty($topic['id'])) throw new RuntimeException('SMF createPost returned false.');
  $smcFunc['db_query']('', 'UPDATE {db_prefix}bsd_drafts SET status={string:published},id_topic={int:topic},updated_at={int:now} WHERE id_draft={int:id} AND status={string:publishing} AND updated_at={int:claim} AND version={int:version}',array('claim'=>$claim,'version'=>(int)$draft['version'],'published'=>'published','topic'=>(int)$topic['id'],'now'=>time(),'id'=>$id,'publishing'=>'publishing'));
  if (!$smcFunc['db_affected_rows']()) throw new RuntimeException('Topic created but draft confirmation failed.');
  try { call_integration_hook('integrate_bsd_after_publish',array($id,(int)$topic['id'],$draft)); } catch (Throwable $e) { log_error('Shared Drafts post-publication integration: '.$e->getMessage(),'general'); }
 }
 catch (Throwable $e)
 {
  // A topic might already exist: never reset or automatically retry publication.
  BSD_sync_open();
  log_error('Shared Drafts publication #'.$id.' requires reconciliation: '.$e->getMessage().' (candidate topic '.(int)$topic['id'].')','general');
  fatal_error(BSD_text('error_29'),false);
 }
 BSD_sync_open();
 return (int)$topic['id'];
}

function BSD_reconcile()
{
 global $smcFunc,$user_info;
 isAllowedTo('admin_forum');
 checkSession('post');
 $id=(int)($_POST['id']??0); $topic_id=(int)($_POST['topic']??0);
 $draft=BSD_get($id);
 if ($draft['status']!=='publishing' || $topic_id<1 || empty($_POST['bsd_confirm_reconcile'])) fatal_error(BSD_text('error_14'),false);
 $request=$smcFunc['db_query']('', 'SELECT t.id_topic,t.id_board,m.id_member,m.subject,m.poster_time FROM {db_prefix}topics AS t INNER JOIN {db_prefix}messages AS m ON (m.id_msg=t.id_first_msg) WHERE t.id_topic={int:id} LIMIT 1',array('id'=>$topic_id));
 $found=$smcFunc['db_fetch_assoc']($request);$smcFunc['db_free_result']($request);
 $subject=$draft['publish_subject']!=='' ? $draft['publish_subject'] : $smcFunc['htmlspecialchars']($draft['subject'],ENT_QUOTES);
 if (!$found || (int)$found['id_board']!==(int)$draft['id_board'] || (int)$found['id_member']!==(int)$draft['publisher'] || $found['subject']!==$subject || (int)$found['poster_time']<(int)$draft['updated_at']-120)
  fatal_error(BSD_text('error_15'),false);
 $smcFunc['db_query']('', 'UPDATE {db_prefix}bsd_drafts SET status={string:published},id_topic={int:topic},updated_at={int:now} WHERE id_draft={int:id} AND status={string:publishing} AND id_topic={int:zero} AND updated_at={int:claim} AND version={int:version}',array('claim'=>(int)$draft['updated_at'],'version'=>(int)$draft['version'],'published'=>'published','topic'=>$topic_id,'now'=>time(),'id'=>$id,'publishing'=>'publishing','zero'=>0));
 if (!$smcFunc['db_affected_rows']()) fatal_error(BSD_text('error_16'),false);
 BSD_log('reconciled',$draft,array('topic'=>$topic_id));
 redirectexit('action=shareddrafts;sa=view;id='.$id);
}

function BSD_reset()
{
 global $smcFunc,$user_info;
 isAllowedTo('admin_forum'); checkSession('post');
 $id=(int)($_POST['id']??0); $draft=BSD_get($id);
 if ($draft['status']!=='publishing' || !empty($draft['id_topic']) || empty($_POST['bsd_confirm_reset']) || (int)$draft['updated_at']>time()-900 ) fatal_error(BSD_text('error_17'),false);
 // Conservative: include matching or orphaned messages and all recent posts by the publishing member in the original board.
 $r=$smcFunc['db_query']('', 'SELECT id_msg FROM {db_prefix}messages WHERE id_member={int:publisher} AND poster_time >= {int:since} ' . ($draft['publish_subject']!=='' ? ' AND (id_board={int:board} OR subject={string:subject})' : '') . ' LIMIT 1',array('publisher'=>(int)$draft['publisher'],'since'=>max(0,(int)$draft['updated_at']-120),'board'=>(int)$draft['id_board'],'subject'=>$draft['publish_subject']));
 $found=$smcFunc['db_num_rows']($r)>0; $smcFunc['db_free_result']($r);
 if ($found) fatal_error(BSD_text('error_18'),false);
 $smcFunc['db_query']('', 'UPDATE {db_prefix}bsd_drafts SET status={string:draft},publisher=0,publish_subject={string:blank},updated_at={int:now} WHERE id_draft={int:id} AND status={string:publishing} AND id_topic=0 AND updated_at={int:claim} AND version={int:version}',array('draft'=>'draft','blank'=>'','now'=>time(),'id'=>$id,'publishing'=>'publishing','claim'=>(int)$draft['updated_at'],'version'=>(int)$draft['version']));
 if (!$smcFunc['db_affected_rows']()) fatal_error(BSD_text('error_16'),false);
 BSD_log('reset',$draft); BSD_sync_open();
 redirectexit('action=shareddrafts;sa=view;id='.$id);
}
