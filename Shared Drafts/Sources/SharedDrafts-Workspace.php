<?php
/** Shared Drafts 1.2.1: the draft list, editor, revisions and discussion. ISC licence. */
if (!defined('SMF')) die('No direct access');
require_once(__DIR__.'/SharedDrafts.php');
define('BSD_PER_PAGE', 25);
define('BSD_EDIT_WINDOW', 900);

/* ---------------------------------------------------------------- Access */
function BSD_visible_boards()
{
 global $smcFunc; static $boards=null;
 if ($boards!==null) return $boards;
 $boards=array();
 $r=$smcFunc['db_query']('', 'SELECT b.id_board,b.name,b.redirect,c.name AS cat_name FROM {db_prefix}boards AS b LEFT JOIN {db_prefix}categories AS c ON (c.id_cat=b.id_cat) WHERE {query_see_board} ORDER BY c.cat_order,b.board_order',array());
 while ($row=$smcFunc['db_fetch_assoc']($r)) $boards[(int)$row['id_board']]=$row;
 $smcFunc['db_free_result']($r); return $boards;
}
/** Administrators can still reach drafts whose board has been deleted, so that they can be moved. */
function BSD_board_gone($id) { global $user_info; return !empty($user_info['is_admin']) && !isset(BSD_visible_boards()[(int)$id]); }
function BSD_can_read_board($id) { return isset(BSD_visible_boards()[(int)$id]) || BSD_board_gone($id); }
function BSD_board_name($id) { $boards=BSD_visible_boards(); return isset($boards[(int)$id]) ? un_htmlspecialchars($boards[(int)$id]['name']) : BSD_text(BSD_board_gone($id) ? 'deleted_board' : 'unavailable_board'); }
function BSD_board_exists($id) { $boards=BSD_visible_boards(); return isset($boards[(int)$id]) && $boards[(int)$id]['redirect']===''; }
/** Every use is about writing. boardsAllowedTo() doesn't know about bans from posting or mutes, so they're checked here. */
function BSD_board_allowed($permission,$board)
{
 global $user_info,$modSettings; static $cache=array();
 if (!empty($user_info['is_admin'])) return true;
 if (isset($_SESSION['ban']['cannot_post']) || (!empty($modSettings['warning_mute']) && $modSettings['warning_mute'] <= $user_info['warning'])) return false;
 if (!isset($cache[$permission])) $cache[$permission]=array_map('intval',boardsAllowedTo($permission));
 return in_array(0,$cache[$permission],true) || in_array((int)$board,$cache[$permission],true);
}
/** The board can take a new draft. */
function BSD_can_prepare_board($board) { return BSD_staff() && BSD_board_exists($board) && BSD_board_allowed('post_new',$board); }
/** An existing draft can be changed: the same, or its board has gone and an administrator is moving it. */
function BSD_can_edit($draft) { return BSD_can_prepare_board((int)$draft['id_board']) || (BSD_staff() && BSD_board_gone($draft['id_board'])); }
function BSD_can_publish($board) { return BSD_can_prepare_board($board) && BSD_board_allowed('approve_posts',$board); }
/** Creator or administrator; nobody may delete a draft that is mid-publication except an administrator. */
function BSD_can_delete($draft)
{
 global $user_info;
 if (!BSD_staff()) return false;
 if (!empty($user_info['is_admin'])) return true;
 return $draft['status']!=='publishing' && (int)$draft['id_creator']===(int)$user_info['id'];
}
function BSD_boards() { return array_filter(BSD_visible_boards(),function($row){ return $row['redirect']==='' && BSD_board_allowed('post_new',$row['id_board']); }); }

/* ------------------------------------------------------------------ Text */

function BSD_input($key) { $value=$_POST[$key]??''; return is_string($value) ? trim(str_replace(array("\r\n","\r"),"\n",$value)) : ''; }
/** MySQL forums store emoji as codes. Turn them back into characters before showing, editing or publishing. */
function BSD_decode($text)
{
 return preg_replace_callback('/&#(\d{5,7});/',function($m){ return $m[1]>=65536 && $m[1]<=1114111 ? html_entity_decode($m[0],ENT_QUOTES,'UTF-8') : $m[0]; },(string)$text);
}
/** Real characters, counting an emoji code in full, because that is what has to fit in the column. */
function BSD_stored_length($text) { return strlen(preg_replace('/[\x80-\xBF]/','',(string)$text)); }
function BSD_prepared_fits($subject,$body)
{
 global $modSettings;
 return BSD_stored_length($subject)<=255 && strlen($body)<=max(65534,(int)($modSettings['max_messageLength']??0));
}
/** Render draft BBCode exactly as it would appear once published. */
function BSD_render($raw)
{
 global $smcFunc,$sourcedir;
 require_once($sourcedir.'/Subs-Post.php');
 $body=$smcFunc['htmlspecialchars']((string)$raw,ENT_QUOTES);
 preparsecode($body,true);
 return parse_bbc($body,true);
}

/* --------------------------------------------------------------- Drafts */

/** One draft, or null. */
function BSD_find($id)
{
 global $smcFunc;
 $r=$smcFunc['db_query']('', 'SELECT d.*,COALESCE(c.real_name,{string:blank}) AS creator_name,COALESCE(e.real_name,{string:blank}) AS editing_name,COALESCE(y.real_name,{string:blank}) AS ready_name FROM {db_prefix}bsd_drafts AS d LEFT JOIN {db_prefix}members AS c ON (c.id_member=d.id_creator) LEFT JOIN {db_prefix}members AS e ON (e.id_member=d.editing_member) LEFT JOIN {db_prefix}members AS y ON (y.id_member=d.ready_member) WHERE d.id_draft={int:id} LIMIT 1',array('id'=>(int)$id,'blank'=>''));
 $row=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 if (!$row || !BSD_can_read_board($row['id_board'])) return null;
 $row['subject']=BSD_decode($row['subject']);$row['body']=BSD_decode($row['body']);
 return $row;
}
function BSD_get($id)
{
 if (!BSD_staff()) fatal_error(BSD_text('error_1'),false);
 $row=BSD_find($id);
 if (!$row) fatal_error(BSD_text('error_2'),false);
 return $row;
}
function BSD_get_revision($id,$version)
{
 global $smcFunc;
 $r=$smcFunc['db_query']('', 'SELECT r.*,m.real_name AS editor_name FROM {db_prefix}bsd_revisions AS r LEFT JOIN {db_prefix}members AS m ON (m.id_member=r.id_editor) WHERE r.id_draft={int:id} AND r.version={int:version}',array('id'=>(int)$id,'version'=>(int)$version));
 $row=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
 if (!$row || !BSD_can_read_board($row['id_board'])) return null;
 foreach (array('subject','body','summary') as $key) $row[$key]=BSD_decode($row[$key]);
 return $row;
}
/** Another member opened the editor recently: returns array(name, seconds ago) or null. */
function BSD_editing_notice($draft)
{
 global $user_info;
 if (empty($draft['editing_member']) || (int)$draft['editing_member']===(int)$user_info['id'] || (int)$draft['editing_since']<time()-BSD_EDIT_WINDOW) return null;
 return array($draft['editing_name']!=='' ? un_htmlspecialchars($draft['editing_name']) : BSD_text('unknown_editor'), max(0,time()-(int)$draft['editing_since']));
}
function BSD_release_edit($id)
{
 global $smcFunc,$user_info;
 $smcFunc['db_query']('', 'UPDATE {db_prefix}bsd_drafts SET editing_member=0,editing_since=0 WHERE id_draft={int:id} AND editing_member={int:me}',array('id'=>(int)$id,'me'=>(int)$user_info['id']));
}
/** Open drafts for each board, kept in a setting for the menu. Only written when something changed. */
function BSD_sync_open($totals=null)
{
 global $smcFunc,$modSettings;
 if ($totals===null)
 {
  $totals=array();
  $r=$smcFunc['db_query']('', 'SELECT id_board,COUNT(*) AS total FROM {db_prefix}bsd_drafts WHERE status={string:draft} GROUP BY id_board',array('draft'=>'draft'));
  while ($row=$smcFunc['db_fetch_assoc']($r)) $totals[(int)$row['id_board']]=(int)$row['total'];
  $smcFunc['db_free_result']($r);
 }
 ksort($totals); $pairs=array();
 foreach ($totals as $board=>$total) if ($total) $pairs[]=$board.':'.$total;
 $open=implode(',',$pairs);
 if ($open!==($modSettings['bsd_open']??'')) updateSettings(array('bsd_open'=>$open));
}
/** Record in SMF's administration log. */
function BSD_log($action,$draft,$extra=array())
{
 global $smcFunc;
 logAction('bsd_'.$action,array('draft'=>(int)$draft['id_draft'],'subject'=>$smcFunc['htmlspecialchars']($draft['subject'],ENT_QUOTES))+$extra,'admin');
}
/** Alert everyone else who has worked on the draft and can still see it. */
function BSD_notify($draft,$action)
{
 global $smcFunc,$modSettings,$user_info,$scripturl;
 if (empty($modSettings['bsd_alerts'])) return;
 $id=(int)$draft['id_draft']; $people=array((int)$draft['id_creator']=>true);
 $r=$smcFunc['db_query']('', 'SELECT id_editor FROM {db_prefix}bsd_revisions WHERE id_draft={int:id} UNION SELECT id_member FROM {db_prefix}bsd_comments WHERE id_draft={int:id}',array('id'=>$id));
 while ($row=$smcFunc['db_fetch_row']($r)) $people[(int)$row[0]]=true;
 $smcFunc['db_free_result']($r);
 unset($people[0],$people[(int)$user_info['id']]);
 if (!$people) return;
 $allowed=$denied=array();
 $r=$smcFunc['db_query']('', 'SELECT id_group,deny FROM {db_prefix}board_permissions_view WHERE id_board={int:board}',array('board'=>(int)$draft['id_board']));
 while ($row=$smcFunc['db_fetch_row']($r)) if ($row[1]) $denied[]=(int)$row[0]; else $allowed[]=(int)$row[0];
 $smcFunc['db_free_result']($r);
 $staff=BSD_groups(); $send=array();
 $r=$smcFunc['db_query']('', 'SELECT id_member,id_group,id_post_group,additional_groups FROM {db_prefix}members WHERE id_member IN ({array_int:people}) AND is_activated=1',array('people'=>array_keys($people)));
 while ($row=$smcFunc['db_fetch_assoc']($r))
 {
  $groups=array_map('intval',array_merge(array($row['id_group'],$row['id_post_group']),array_filter(explode(',',$row['additional_groups']))));
  if (in_array(1,$groups,true) || (array_intersect($groups,$staff) && array_intersect($groups,$allowed) && !array_intersect($groups,$denied))) $send[]=(int)$row['id_member'];
 }
 $smcFunc['db_free_result']($r);
 if (!$send) return;
 $rows=array(); $extra=$smcFunc['json_encode'](array('content_link'=>$scripturl.'?action=shareddrafts;sa=view;id='.$id));
 foreach ($send as $member) $rows[]=array(time(),$member,(int)$user_info['id'],$user_info['name'],'bsd',$id,$action,0,$extra);
 $smcFunc['db_insert']('', '{db_prefix}user_alerts',array('alert_time'=>'int','id_member'=>'int','id_member_started'=>'int','member_name'=>'string','content_type'=>'string','content_id'=>'int','content_action'=>'string','is_read'=>'int','extra'=>'string'),$rows,array());
 updateMemberData($send,array('alerts'=>'+'));
}

/* ------------------------------------------------------------ Controller */

function BSD_dispatch()
{
 global $context,$scripturl,$sourcedir;
 BSD_language();
 if (!BSD_staff()) fatal_error(BSD_text('error_4'),false);
 $context['robot_no_index']=true;$context['page_title']=BSD_text('title');
 $context['linktree'][]=array('url'=>$scripturl.'?action=shareddrafts','name'=>BSD_text('title'));
 $pages=array('new'=>'BSD_page_edit','edit'=>'BSD_page_edit','save'=>'BSD_do_save','view'=>'BSD_page_view','revision'=>'BSD_page_revision');
 $posts=array('publish'=>'BSD_do_publish','delete'=>'BSD_do_delete','restore'=>'BSD_do_restore','comment'=>'BSD_do_comment','uncomment'=>'BSD_do_uncomment','ready'=>'BSD_do_ready','reconcile'=>'BSD_reconcile','reset'=>'BSD_reset');
 $sa=isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) ? $_REQUEST['sa'] : '';
 if (isset($posts[$sa]))
 {
  checkSession('post');
  if (in_array($sa,array('publish','reconcile','reset'),true)) require_once($sourcedir.'/SharedDrafts-Publish.php');
  $posts[$sa](); return;
 }
 loadTemplate('SharedDrafts');
 if (isset($pages[$sa])) $pages[$sa](); else BSD_page_list();
}
function BSD_go($id) { redirectexit('action=shareddrafts'.($id ? ';sa=view;id='.(int)$id : '')); }
function BSD_crumb($draft)
{
 global $context,$scripturl,$smcFunc;
 $context['linktree'][]=array('url'=>$scripturl.'?action=shareddrafts;sa=view;id='.(int)$draft['id_draft'],'name'=>$smcFunc['htmlspecialchars']($draft['subject'],ENT_QUOTES));
}
function BSD_page_list()
{
 global $context,$smcFunc,$scripturl,$user_info;
 $statuses=array('draft','publishing','published');
 $filter=isset($_REQUEST['status']) && in_array($_REQUEST['status'],array_merge($statuses,array('all')),true) ? $_REQUEST['status'] : 'draft';
 $mine=!empty($_REQUEST['mine']);
 $find=isset($_REQUEST['find']) && is_string($_REQUEST['find']) ? $smcFunc['substr'](trim($_REQUEST['find']),0,80) : '';
 // One count gives the filter totals and keeps the menu's total right.
 $counts=array_fill_keys($statuses,0);$open=array();
 $r=$smcFunc['db_query']('', 'SELECT id_board,status,COUNT(*) AS total FROM {db_prefix}bsd_drafts GROUP BY id_board,status');
 while ($row=$smcFunc['db_fetch_assoc']($r))
 {
  if ($row['status']==='draft') $open[(int)$row['id_board']]=(int)$row['total'];
  if (isset($counts[$row['status']]) && BSD_can_read_board($row['id_board'])) $counts[$row['status']]+=(int)$row['total'];
 }
 $smcFunc['db_free_result']($r);
 BSD_sync_open($open);
 $where=array();$args=array('blank'=>'');
 if (empty($user_info['is_admin'])) { $where[]='d.id_board IN ({array_int:boards})';$args['boards']=array_keys(BSD_visible_boards()) ?: array(0); }
 if ($filter!=='all') { $where[]='d.status={string:status}';$args['status']=$filter; }
 if ($mine) { $where[]='d.id_creator={int:me}';$args['me']=(int)$user_info['id']; }
 if ($find!=='')
 {
  $where[]=!empty($smcFunc['db_case_sensitive']) ? 'LOWER(d.subject) LIKE LOWER({string:find})' : 'd.subject LIKE {string:find}';
  $args['find']='%'.addcslashes($find,'\\%_').'%';
 }
 $where=$where ? ' WHERE '.implode(' AND ',$where) : '';
 if ($mine || $find!=='')
 {
  $r=$smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}bsd_drafts AS d'.$where,$args);
  list($total)=$smcFunc['db_fetch_row']($r);$smcFunc['db_free_result']($r);$total=(int)$total;
 }
 else $total=$filter==='all' ? array_sum($counts) : $counts[$filter];
 $extra=($mine ? ';mine=1' : '').($find!=='' ? ';find='.rawurlencode($find) : '');
 $start=max(0,(int)($_REQUEST['start']??0)); if ($start>=$total) $start=0;
 $context['page_index']=$total>BSD_PER_PAGE ? constructPageIndex($scripturl.'?action=shareddrafts;status='.$filter.$extra,$start,$total,BSD_PER_PAGE) : '';
 $context['bsd_items']=array();
 if ($total)
 {
  $r=$smcFunc['db_query']('', 'SELECT d.id_draft,d.subject,d.id_board,d.version,d.status,d.updated_at,d.ready_member,d.num_comments,COALESCE(m.real_name,{string:blank}) AS creator_name FROM {db_prefix}bsd_drafts AS d LEFT JOIN {db_prefix}members AS m ON (m.id_member=d.id_creator)'.$where.' ORDER BY d.updated_at DESC,d.id_draft DESC LIMIT {int:limit} OFFSET {int:start}',$args+array('start'=>$start,'limit'=>BSD_PER_PAGE));
  while ($row=$smcFunc['db_fetch_assoc']($r)) { $row['subject']=BSD_decode($row['subject']);$context['bsd_items'][]=$row; }
  $smcFunc['db_free_result']($r);
 }
 $context['bsd_filter']=$filter;$context['bsd_counts']=$counts;$context['bsd_mine']=$mine;$context['bsd_find']=$find;$context['bsd_extra']=$extra;
 $context['sub_template']='bsd_list';
}
function BSD_page_edit()
{
 global $smcFunc,$user_info,$context;
 $id=($_REQUEST['sa']??'')==='edit' ? (int)($_REQUEST['id']??0) : 0;
 if (!$id) { BSD_show_editor(array('id_draft'=>0,'id_board'=>(int)($_REQUEST['board']??0),'subject'=>'','body'=>'','version'=>0)); return; }
 $row=BSD_get($id);
 if (!BSD_can_edit($row)) fatal_error(BSD_text('edit_board_denied'),false);
 if ($row['status']!=='draft') fatal_error(BSD_text('error_20'),false);
 $context['bsd_editing']=BSD_editing_notice($row);
 // Advisory only: records who has the editor open. Saving still uses the version check.
 if (!$context['bsd_editing']) $smcFunc['db_query']('', 'UPDATE {db_prefix}bsd_drafts SET editing_member={int:me},editing_since={int:now} WHERE id_draft={int:id}',array('me'=>(int)$user_info['id'],'now'=>time(),'id'=>$id));
 BSD_show_editor($row);
}
/** The editor, for a fresh start or with what was typed after a problem. */
function BSD_show_editor($row,$error='',$summary='')
{
 global $context,$modSettings,$smcFunc,$sourcedir;
 if ($row['id_draft']) BSD_crumb($row);
 $context['bsd_item']=$row;$context['bsd_boards']=BSD_boards();$context['bsd_error']=$error;$context['bsd_summary']=$summary;
 $context['page_title']=BSD_text($row['id_draft'] ? 'ui_43' : 'ui_44');
 $context['bsd_rich_editor']=!empty($modSettings['bsd_use_editor']);
 if ($context['bsd_rich_editor'])
 {
  require_once($sourcedir.'/Subs-Editor.php');
  create_control_richedit(array('id'=>'body','value'=>$smcFunc['htmlspecialchars']($row['body'],ENT_QUOTES),'labels'=>array('post_button'=>BSD_text('ui_21')),'height'=>'300px','width'=>'100%','preview_type'=>0,'required'=>true,'form'=>'bsd_editor_form'));
 }
 $context['sub_template']='bsd_editor';
}
function BSD_do_save()
{
 global $context,$smcFunc,$sourcedir,$user_info;
 $id=(int)($_POST['id']??0);$version=(int)($_POST['version']??0);
 // Rich editor in WYSIWYG mode submits HTML; convert it the same way SMF's Post2() does.
 if (!empty($_REQUEST['body_mode']) && isset($_POST['body']) && is_string($_POST['body']))
 {
  require_once($sourcedir.'/Subs-Editor.php');
  $_POST['body']=un_htmlspecialchars(html_to_bbc($_POST['body']));
 }
 $row=array('id_draft'=>$id,'id_board'=>(int)($_POST['bsd_board']??0),'subject'=>BSD_input('subject'),'body'=>BSD_input('body'),'version'=>$version);
 $summary=BSD_input('summary');
 // Every problem below comes back to the editor with the text still in it.
 $session=checkSession('post','',false);
 if ($session!=='') { BSD_show_editor($row,BSD_text('session'),$summary); return; }
 $old=null;
 if ($id)
 {
  $old=BSD_find($id);
  if (!$old || $old['status']!=='draft' || !BSD_can_edit($old))
  {
   $row['id_draft']=$row['version']=0;
   BSD_show_editor($row,BSD_text(!$old ? 'gone_deleted' : ($old['status']!=='draft' ? 'gone_published' : 'edit_board_denied')),$summary); return;
  }
  if ($version!==(int)$old['version']) { BSD_conflict($row,$old,$summary); return; }
 }
 $stored=$smcFunc['htmlspecialchars']($row['subject'],ENT_QUOTES);
 $error='';
 if ($row['subject']==='' || $row['body']==='') $error='need_text';
 elseif (!BSD_prepared_fits($stored,'')) $error='subject_long';
 elseif (!BSD_prepared_fits('',$row['body'])) $error='body_long';
 elseif ($smcFunc['strlen']($summary)>200) $error='summary_long';
 elseif (!BSD_can_prepare_board($row['id_board'])) $error='error_6';
 if ($error!=='') { BSD_show_editor($row,BSD_text($error),$summary); return; }
 // Nothing changed, so there is nothing to record.
 if ($old && $summary==='' && $old['subject']===$row['subject'] && str_replace("\r\n","\n",$old['body'])===$row['body'] && (int)$old['id_board']===$row['id_board']) { BSD_release_edit($id); BSD_go($id); }
 try { $saved=BSD_save_revision_atomic($id,$version,(int)$user_info['id'],$row['subject'],$row['body'],$row['id_board'],$id ? $summary : BSD_text('initial_draft'),time(),!$id); }
 catch (Throwable $e)
 {
  // Somebody saved in the same moment.
  $now=$id ? BSD_find($id) : null;
  if ($now && $now['status']==='draft' && (int)$now['version']!==$version) { BSD_conflict($row,$now,$summary); return; }
  log_error('Shared Drafts save: '.$e->getMessage(),'general');
  BSD_show_editor($row,BSD_text('save_failed'),$summary); return;
 }
 BSD_release_edit($saved);
 BSD_sync_open();
 BSD_go($saved);
}
/** Two people edited at once: keep this version in the editor and show what the other person changed. */
function BSD_conflict($row,$current,$summary)
{
 global $context;
 $base=BSD_get_revision($row['id_draft'],$row['version']);$latest=BSD_get_revision($row['id_draft'],$current['version']);
 $context['bsd_conflict']=array('name'=>$latest ? $latest['editor_name'] : '','version'=>(int)$current['version'],'subject'=>$current['subject'],'diff'=>$base ? BSD_diff($base['body'],$current['body']) : false);
 $row['version']=(int)$current['version'];
 BSD_show_editor($row,'',$summary);
}
function BSD_page_view()
{
 global $context,$smcFunc,$user_info,$modSettings;
 $id=(int)($_REQUEST['id']??0);$draft=BSD_get($id);
 // Back on this page means finished editing.
 if ((int)$draft['editing_member']===(int)$user_info['id']) { BSD_release_edit($id);$draft['editing_member']=0; }
 $context['bsd_item']=$draft;$context['bsd_revisions']=$context['bsd_comments']=array();
 $r=$smcFunc['db_query']('', 'SELECT r.version,r.id_editor,r.summary,r.edited_at,r.id_board,m.real_name AS editor_name FROM {db_prefix}bsd_revisions AS r LEFT JOIN {db_prefix}members AS m ON (m.id_member=r.id_editor) WHERE r.id_draft={int:id} ORDER BY r.version DESC LIMIT 100',array('id'=>$id));
 while ($row=$smcFunc['db_fetch_assoc']($r)) if (BSD_can_read_board($row['id_board'])) { $row['summary']=BSD_decode($row['summary']);$context['bsd_revisions'][]=$row; }
 $smcFunc['db_free_result']($r);
 if ($draft['num_comments'])
 {
  $r=$smcFunc['db_query']('', 'SELECT c.id_comment,c.id_member,c.body,c.posted_at,m.real_name AS editor_name FROM {db_prefix}bsd_comments AS c LEFT JOIN {db_prefix}members AS m ON (m.id_member=c.id_member) WHERE c.id_draft={int:id} ORDER BY c.id_comment',array('id'=>$id));
  while ($row=$smcFunc['db_fetch_assoc']($r)) { $row['body']=BSD_decode($row['body']);$context['bsd_comments'][]=$row; }
  $smcFunc['db_free_result']($r);
 }
 $board=(int)$draft['id_board'];
 $context['bsd_can_edit']=BSD_can_edit($draft);$context['bsd_can_publish']=BSD_can_publish($board);
 $context['bsd_can_sticky']=$context['bsd_can_publish'] && BSD_board_allowed('make_sticky',$board);
 $context['bsd_can_lock']=$context['bsd_can_publish'] && BSD_board_allowed('lock_any',$board);
 $context['bsd_can_delete']=BSD_can_delete($draft);
 $context['bsd_editing']=BSD_editing_notice($draft);
 $context['bsd_rendered']=BSD_render($draft['body']);
 $length=$smcFunc['strlen']($smcFunc['htmlspecialchars']($draft['body'],ENT_QUOTES));$limit=(int)($modSettings['max_messageLength']??0);
 $context['bsd_too_long']=$draft['status']==='draft' && $limit && $length>$limit ? array($length,$limit) : null;
 $context['page_title']=BSD_text('title').' - '.$smcFunc['htmlspecialchars']($draft['subject'],ENT_QUOTES);
 BSD_crumb($draft);
 $context['sub_template']='bsd_view';
}
function BSD_page_revision()
{
 global $context;
 $draft=BSD_get((int)($_REQUEST['id']??0));$v=(int)($_REQUEST['v']??0);
 $revision=BSD_get_revision($draft['id_draft'],$v);
 if (!$revision) fatal_error(BSD_text('error_12'),false);
 // Compared with the one before, unless another is chosen and the reader may see it.
 $with=(int)($_REQUEST['with']??0);
 $previous=BSD_get_revision($draft['id_draft'],$with>0 && $with!==$v ? $with : $v-1);
 $context['bsd_revision']=$revision;$context['bsd_previous']=$previous;$context['bsd_item']=$draft;
 $context['bsd_diff']=$previous ? BSD_diff($previous['body'],$revision['body']) : null;
 $context['bsd_rendered']=BSD_render($revision['body']);
 $context['bsd_can_restore']=$draft['status']==='draft' && BSD_can_edit($draft) && BSD_can_prepare_board((int)$revision['id_board']) && $v!==(int)$draft['version'];
 BSD_crumb($draft);
 $context['sub_template']='bsd_revision';
}

/* --------------------------------------------------------------- Actions */

function BSD_do_publish()
{
 $id=(int)($_POST['id']??0);$draft=BSD_get($id);$board=(int)$draft['id_board'];
 if ($draft['status']!=='draft') fatal_error(BSD_text('error_9'),false);
 if (!BSD_can_publish($board)) fatal_error(BSD_text('error_10'),false);
 // Only what was on the screen gets published.
 if (isset($_POST['version']) && (int)$_POST['version']!==(int)$draft['version']) fatal_error(BSD_text('error_28'),false);
 $topic=BSD_publish($draft,array('sticky'=>!empty($_POST['bsd_sticky']) && BSD_board_allowed('make_sticky',$board),'lock'=>!empty($_POST['bsd_lock']) && BSD_board_allowed('lock_any',$board)));
 if (!empty($_POST['bsd_go_topic']) && $topic) redirectexit('topic='.$topic.'.0');
 BSD_go($id);
}
function BSD_do_delete()
{
 global $smcFunc;
 $id=(int)($_POST['id']??0);$draft=BSD_get($id);
 if (!BSD_can_delete($draft)) fatal_error(BSD_text('error_30'),false);
 if (empty($_POST['bsd_confirm_delete'])) fatal_error(BSD_text('error_31'),false);
 if (!$smcFunc['db_transaction']('begin')) fatal_error(BSD_text('save_failed'),false);
 $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsd_drafts WHERE id_draft={int:id} AND status={string:status} AND updated_at={int:updated}',array('id'=>$id,'status'=>$draft['status'],'updated'=>(int)$draft['updated_at']));
 if (!$smcFunc['db_affected_rows']()) { $smcFunc['db_transaction']('rollback'); fatal_error(BSD_text('error_28'),false); }
 foreach (array('bsd_revisions','bsd_comments') as $table) $smcFunc['db_query']('', 'DELETE FROM {db_prefix}'.$table.' WHERE id_draft={int:id}',array('id'=>$id));
 $smcFunc['db_transaction']('commit');
 BSD_log('deleted',$draft);
 BSD_sync_open();
 BSD_go(0);
}
function BSD_do_restore()
{
 global $user_info;
 $id=(int)($_POST['id']??0);$v=(int)($_POST['revision']??0);$current=(int)($_POST['version']??0);
 $draft=BSD_get($id);
 if (!BSD_can_edit($draft)) fatal_error(BSD_text('edit_board_denied'),false);
 if ($draft['status']!=='draft' || (int)$draft['version']!==$current) fatal_error(BSD_text('error_11'),false);
 $rev=BSD_get_revision($id,$v);
 if (!$rev) fatal_error(BSD_text('error_12'),false);
 if (!BSD_can_prepare_board((int)$rev['id_board'])) fatal_error(BSD_text('error_13'),false);
 try { BSD_save_revision_atomic($id,$current,(int)$user_info['id'],$rev['subject'],$rev['body'],(int)$rev['id_board'],sprintf(BSD_text('restored_revision'),$v),time(),false); }
 catch (Throwable $e) { log_error('Shared Drafts restore: '.$e->getMessage(),'general'); fatal_error(BSD_text('save_failed'),false); }
 BSD_sync_open();
 BSD_go($id);
}
/** Discussion is open to everyone who can read the draft, until it is published. */
function BSD_do_comment()
{
 global $smcFunc,$user_info;
 $id=(int)($_POST['id']??0);$draft=BSD_get($id);$body=BSD_input('comment');
 if ($draft['status']==='published') fatal_error(BSD_text('comment_closed'),false);
 if ($body==='' || $smcFunc['strlen']($body)>2000) fatal_error(BSD_text('comment_length'),false);
 $smcFunc['db_insert']('', '{db_prefix}bsd_comments',array('id_draft'=>'int','id_member'=>'int','body'=>'string','posted_at'=>'int'),array($id,(int)$user_info['id'],$body,time()),array('id_comment'));
 BSD_count_comments($id);
 BSD_notify($draft,'comment');
 BSD_go($id);
}
function BSD_do_uncomment()
{
 global $smcFunc,$user_info;
 $id=(int)($_POST['id']??0);BSD_get($id);
 $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsd_comments WHERE id_comment={int:comment} AND id_draft={int:id}'.(empty($user_info['is_admin']) ? ' AND id_member={int:me}' : ''),array('comment'=>(int)($_POST['comment']??0),'id'=>$id,'me'=>(int)$user_info['id']));
 BSD_count_comments($id);
 BSD_go($id);
}
function BSD_count_comments($id)
{
 global $smcFunc;
 $smcFunc['db_query']('', 'UPDATE {db_prefix}bsd_drafts SET num_comments=(SELECT COUNT(*) FROM {db_prefix}bsd_comments WHERE id_draft={int:id}) WHERE id_draft={int:id}',array('id'=>$id));
}
/** Mark this version as ready to publish, or take that back. Saving any change clears it. */
function BSD_do_ready()
{
 global $smcFunc,$user_info;
 $id=(int)($_POST['id']??0);$draft=BSD_get($id);$ready=!empty($_POST['ready']);
 if (!BSD_can_edit($draft)) fatal_error(BSD_text('edit_board_denied'),false);
 $smcFunc['db_query']('', 'UPDATE {db_prefix}bsd_drafts SET ready_member={int:me} WHERE id_draft={int:id} AND status={string:draft} AND version={int:version}',array('me'=>$ready ? (int)$user_info['id'] : 0,'id'=>$id,'draft'=>'draft','version'=>(int)($_POST['version']??0)));
 if (!$smcFunc['db_affected_rows']() && (int)($_POST['version']??0)!==(int)$draft['version']) fatal_error(BSD_text('error_28'),false);
 if ($ready && !$draft['ready_member']) BSD_notify($draft,'ready');
 BSD_go($id);
}

/* --------------------------------------------------------------- Storage */

/** Atomic optimistic draft write. Fails closed if the revision insert cannot commit. */
function BSD_save_revision_atomic($id, $version, $editor, $subject, $body, $board, $summary, $now, $create = false)
{
 global $smcFunc;
 if (!$smcFunc['db_transaction']('begin')) throw new RuntimeException('Could not start draft transaction.');
 try
 {
  if ($create)
  {
   $id=$smcFunc['db_insert']('', '{db_prefix}bsd_drafts',
    array('id_creator'=>'int','id_board'=>'int','subject'=>'string-255','body'=>'string','version'=>'int','status'=>'string-16','created_at'=>'int','updated_at'=>'int'),
    array($editor,$board,$subject,$body,1,'draft',$now,$now),array('id_draft'),1);
   if (!$id) throw new RuntimeException('Draft creation failed.');
   $version=1;
  }
  else
  {
   $smcFunc['db_query']('', 'UPDATE {db_prefix}bsd_drafts SET subject={string:subject},body={string:body},id_board={int:board},version=version+1,ready_member=0,updated_at={int:now} WHERE id_draft={int:id} AND status={string:draft} AND version={int:version}',
    array('subject'=>$subject,'body'=>$body,'board'=>$board,'now'=>$now,'id'=>$id,'draft'=>'draft','version'=>$version));
   if (!$smcFunc['db_affected_rows']()) throw new RuntimeException('Edit conflict: the draft changed. Reload it before saving.');
   $version++;
  }
  $revision=BSD_revision($id,$version,$editor,$subject,$body,$board,$summary,$now);
  if (!$revision) throw new RuntimeException('Revision history could not be saved. No changes were committed.');
  if (!$smcFunc['db_transaction']('commit')) throw new RuntimeException('Could not commit draft transaction.');
  return (int)$id;
 }
 catch (Throwable $e)
 {
  $smcFunc['db_transaction']('rollback');
  throw $e;
 }
}
function BSD_revision($id,$version,$editor,$subject,$body,$board,$summary,$when)
{
 global $smcFunc;
 return $smcFunc['db_insert']('', '{db_prefix}bsd_revisions',array('id_draft'=>'int','version'=>'int','id_editor'=>'int','subject'=>'string-255','body'=>'string','id_board'=>'int','summary'=>'string-255','edited_at'=>'int'),array($id,$version,$editor,$subject,$body,$board,$summary,$when),array('id_revision'),1);
}
/**
 * Line-based diff (longest common subsequence). Returns a list of array(op, line)
 * with op ' ', '-' or '+', or false when the texts are too large to compare.
 */
function BSD_diff($old,$new)
{
 $a=explode("\n",str_replace("\r\n","\n",(string)$old)); $b=explode("\n",str_replace("\r\n","\n",(string)$new));
 $head=array(); $tail=array(); $s=0; $x=count($a); $y=count($b);
 while ($s<$x && $s<$y && $a[$s]===$b[$s]) $head[]=array(' ',$a[$s++]);
 while ($x>$s && $y>$s && $a[$x-1]===$b[$y-1]) { $tail[]=array(' ',$a[--$x]); $y--; }
 $tail=array_reverse($tail); $a=array_slice($a,$s,$x-$s); $b=array_slice($b,$s,$y-$s);
 $n=count($a); $m=count($b);
 if ($n*$m>250000) return false;
 $l=array_fill(0,$n+1,array_fill(0,$m+1,0));
 for ($i=$n-1;$i>=0;$i--) for ($j=$m-1;$j>=0;$j--) $l[$i][$j]=$a[$i]===$b[$j] ? $l[$i+1][$j+1]+1 : max($l[$i+1][$j],$l[$i][$j+1]);
 $out=$head; $i=0; $j=0;
 while ($i<$n && $j<$m)
 {
  if ($a[$i]===$b[$j]) { $out[]=array(' ',$a[$i]); $i++; $j++; }
  elseif ($l[$i+1][$j]>=$l[$i][$j+1]) $out[]=array('-',$a[$i++]);
  else $out[]=array('+',$b[$j++]);
 }
 while ($i<$n) $out[]=array('-',$a[$i++]);
 while ($j<$m) $out[]=array('+',$b[$j++]);
 return array_merge($out,$tail);
}
