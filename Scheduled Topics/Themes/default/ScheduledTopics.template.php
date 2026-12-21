<?php
/** BoredSkull Scheduled Topics. ISC. */
if (!defined('SMF')) exit;
function BST_e($v) {return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');}
function BST_display_date($timestamp, $with_zone = true)
{
 global $txt;
 $month = (int) gmdate('n', $timestamp);
 $date = strtr($txt['bst_date_display'], array(
  '{day}' => gmdate('d', $timestamp),
  '{month}' => $txt['months_short'][$month],
  '{year}' => gmdate('Y', $timestamp),
  '{time}' => gmdate($with_zone ? 'H:i:s' : 'H:i', $timestamp),
 ));
 return $with_zone ? strtr($txt['bst_utc_display'], array('{date}' => $date)) : $date;
}
function BST_clock()
{
 global $txt;
 $now=time();
 $formats = array(
  'date' => $txt['bst_date_display'], 'utc' => $txt['bst_utc_display'],
  'months' => $txt['months_short'], 'day' => $txt['bst_duration_day'],
  'hour' => $txt['bst_duration_hour'], 'minute' => $txt['bst_duration_minute'],
  'second' => $txt['bst_duration_second'],
 );
 echo '<p class="bst-muted bst-clock">',BST_e($txt['bst_server_time']),' <strong data-bst-clock="',$now,'" data-formats="',BST_e(json_encode($formats)),'" data-overdue="',BST_e($txt['bst_overdue']),'" data-overdue-by="',BST_e($txt['bst_overdue_by']),'" data-due-in="',BST_e($txt['bst_due_in']),'">',BST_e(BST_display_date($now)),'</strong></p>';
}
function template_bst_admin()
{
 global $context,$scripturl,$txt;
 $enabled=$context['bst_settings']['enabled'];$members=$context['bst_settings']['members'];
 echo '<div class="bst-shell"><div class="cat_bar"><h3 class="catbg">',BST_e($txt['bst_title']),' ',BST_VERSION,'</h3></div><div class="roundframe bst-panel"><div class="bst-toolbar"><div><div class="bst-heading">',BST_e($txt['bst_settings_heading']),'</div><p class="bst-muted">',BST_e($txt['bst_settings_intro']),'</p></div><span class="bst-status ',($enabled?'bst-published':'bst-cancelled'),'">',($enabled?$txt['bst_enabled_state']:$txt['bst_disabled_state']),'</span></div><form method="post" action="',BST_e($scripturl),'?action=admin;area=modsettings;sa=bst">';
 foreach(array(array('bst_enabled',$txt['bst_enabled_label'],$txt['bst_enabled_help'],$enabled),array('bst_members',$txt['bst_members_label'],$txt['bst_members_help'],$members)) as $setting)
 echo '<div class="bst-setting"><div><label for="',$setting[0],'">',BST_e($setting[1]),'</label><p class="bst-muted" id="',$setting[0],'_help">',BST_e($setting[2]),'</p></div><input type="checkbox" id="',$setting[0],'" name="',$setting[0],'" value="1" aria-describedby="',$setting[0],'_help" ',($setting[3]?'checked':''),'></div>';
 echo '<input type="hidden" name="',BST_e($context['session_var']),'" value="',BST_e($context['session_id']),'"/><div class="bst-toolbar" style="margin-top:16px"><span class="bst-muted">',BST_e($txt['bst_utc_help']),'</span><div class="bst-actions">';
 if ($enabled) echo '<a class="button" href="',BST_e($context['bst_dashboard']),'">',BST_e($txt['bst_open_queue']),'</a>';
 echo '<button class="button" type="submit" name="bst_save" value="1">',BST_e($txt['bst_save_settings']),'</button></div></div></form></div><div class="title_bar"><h3 class="titlebg">',BST_e($txt['bst_diagnostics']),'</h3></div><div class="roundframe bst-panel">';
 BST_clock();
 $d=$context['bst_diagnostics'];
 echo '<dl class="settings"><dt>',BST_e($txt['bst_task']),'</dt><dd>',(!$d['task']?$txt['bst_missing']:(!empty($d['task']['disabled'])?$txt['bst_disabled_state']:$txt['bst_enabled_state'])),'</dd><dt>',BST_e($txt['bst_next_execution']),'</dt><dd>',(!empty($d['task']['next_time'])?BST_e(BST_display_date((int)$d['task']['next_time'])):$txt['bst_unavailable']),'</dd><dt>',BST_e($txt['bst_last_start']),'</dt><dd>',($d['last_start']?BST_e(BST_display_date($d['last_start'])):$txt['bst_not_recorded']),'</dd><dt>',BST_e($txt['bst_last_finish']),'</dt><dd>',($d['last_finish']?BST_e(BST_display_date($d['last_finish'])):$txt['bst_not_recorded']),'</dd><dt>',BST_e($txt['bst_overdue_all']),'</dt><dd>',$d['due'],'</dd></dl><p class="bst-muted">',BST_e($txt['bst_diagnostics_help']),'</p></div></div>';
}
function template_bst_list()
{
 global $context,$scripturl,$txt;
 $counts=array('pending'=>0,'published'=>0,'failed'=>0,'cancelled'=>0,'publishing'=>0);
 foreach($context['bst_rows'] as $r) if(isset($counts[$r['status']])) ++$counts[$r['status']];
 echo '<div class="bst-shell"><div class="cat_bar"><h3 class="catbg">',BST_e($txt['bst_title']),'</h3></div><div class="roundframe bst-panel"><div class="bst-toolbar"><div><div class="bst-heading">',BST_e($txt['bst_queue']),'</div><p class="bst-muted">',BST_e($txt['bst_queue_intro']),'</p></div><div class="bst-actions"><a class="button" href="',BST_e($scripturl),'?action=bstschedule;sa=compose">',BST_e($txt['bst_schedule_topic']),'</a></div></div><div class="bst-stats">';
 foreach(array('pending'=>$txt['bst_pending'],'published'=>$txt['bst_published'],'failed'=>$txt['bst_failed'],'cancelled'=>$txt['bst_cancelled'],'publishing'=>$txt['bst_publishing']) as $key=>$label) echo '<div class="bst-stat"><strong>',$counts[$key],'</strong>',BST_e($label),'</div>';
 echo '<div class="bst-stat"><strong data-bst-overdue-count>',count(array_filter($context['bst_rows'],function($r){return $r['status']==='pending' && (int)$r['publish_at']<=time();})),'</strong>',BST_e($txt['bst_overdue_count']),'</div></div>'; BST_clock(); echo '<p class="bst-muted">',BST_e($txt['bst_queue_help']),'</p></div><div class="title_bar"><h3 class="titlebg">',BST_e($txt['bst_your_topics']),'</h3></div><div class="windowbg bst-panel">';
 if (!$context['bst_rows']) echo '<div class="bst-empty"><strong>',BST_e($txt['bst_empty']),'</strong><p class="bst-muted">',BST_e($txt['bst_empty_help']),'</p></div>';
 else {
 echo $context['bst_pages'];
 echo '<table class="bst-table"><thead><tr><th scope="col">',BST_e($txt['bst_subject']),'</th><th scope="col">',BST_e($txt['bst_publish_utc']),'</th><th scope="col">',BST_e($txt['bst_status']),'</th><th scope="col">',BST_e($txt['bst_actions']),'</th></tr></thead><tbody>';
 foreach($context['bst_rows'] as $r)
 {
  $status=isset($counts[$r['status']])?$r['status']:'unknown';
  echo '<tr><td data-label="',BST_e($txt['bst_subject']),'"><strong>',BST_e($r['subject']),'</strong></td><td data-label="',BST_e($txt['bst_publish_utc']),'"><time datetime="',gmdate('Y-m-d\TH:i:s\Z',(int)$r['publish_at']),'">',BST_e(BST_display_date((int)$r['publish_at'], false)),'</time></td><td data-label="',BST_e($txt['bst_status']),'"><span class="bst-status bst-',BST_e($status),'">',BST_e($txt['bst_'.$status]),'</span>';
  if($status==='pending') echo '<div class="bst-muted" data-bst-due="',(int)$r['publish_at'],'">',((int)$r['publish_at']<=time()?$txt['bst_overdue']:$txt['bst_awaiting']),'</div>';
  if($status==='failed') echo '<div class="bst-muted">',BST_e($txt['bst_failed_help']),'</div>';
  echo '</td><td><div class="bst-actions">';
  if($status==='pending')
  {
   echo '<a class="button" href="',BST_e($scripturl),'?action=bstschedule;sa=edit;id=',(int)$r['id_schedule'],'">',BST_e($txt['bst_edit']),'</a>';
   foreach(array('now'=>$txt['bst_publish_now'],'cancel'=>$txt['bst_cancel']) as $sa=>$label)
    echo '<form method="post" action="',BST_e($scripturl),'?action=bstschedule;sa=',$sa,'"><input type="hidden" name="id" value="',(int)$r['id_schedule'],'"><input type="hidden" name="',BST_e($context['session_var']),'" value="',BST_e($context['session_id']),'"/><button type="submit" class="button" onclick="return confirm(',BST_e(json_encode($sa==='cancel'?$txt['bst_confirm_cancel']:$txt['bst_confirm_now'])),')">',BST_e($label),'</button></form>';
  }
  elseif($status==='published' && $r['id_topic']) echo '<a class="button" href="',BST_e($scripturl),'?topic=',(int)$r['id_topic'],'.0">',BST_e($txt['bst_view_topic']),'</a>';
  elseif ($status==='failed' || ($status==='publishing' && (int)$r['updated_at']<time()-3600)) {
   if (!empty($r['id_topic'])) echo '<a class="button" href="',BST_e($scripturl),'?topic=',(int)$r['id_topic'],'.0">',BST_e($txt['bst_check_topic']),'</a>';
   foreach (array('retry'=>$txt['bst_resend'],'clear'=>$txt['bst_clear_entry']) as $sa=>$label) {
    if ($sa==='retry' && !empty($r['id_topic'])) continue;
    echo '<form method="post" action="',BST_e($scripturl),'?action=bstschedule;sa=',$sa,'"><input type="hidden" name="id" value="',(int)$r['id_schedule'],'"><input type="hidden" name="',BST_e($context['session_var']),'" value="',BST_e($context['session_id']),'">';
    if ($sa==='retry') echo '<label class="bst-muted"><input type="checkbox" name="verified" value="1" required> ',BST_e($txt['bst_checked']),'</label> ';
    echo '<button type="submit" class="button" onclick="return confirm(',BST_e(json_encode($sa==='retry'?$txt['bst_confirm_retry']:$txt['bst_confirm_clear'])),')">',BST_e($label),'</button></form>';
   }
  }
  elseif ($status==='publishing') echo '<span class="bst-muted">',BST_e($txt['bst_recover_help']),'</span>';
  else echo '<span class="bst-muted">',BST_e($txt['bst_no_actions']),'</span>';
  echo '</div></td></tr>';
 }
 echo '</tbody></table>', $context['bst_pages'];
 }
 echo '</div></div>';
}
function template_bst_compose()
{
 global $context,$scripturl,$txt;
 $r=$context['bst_row'];
 echo '<div class="cat_bar"><h3 class="catbg">',($r['id_schedule']?$txt['bst_edit_topic']:$txt['bst_new_topic']),'</h3></div><div class="roundframe bst-panel bst-compose"><p class="bst-muted">',BST_e($txt['bst_composer_help']),'</p>'; BST_clock(); echo '<form method="post" action="',$scripturl,'?action=bstschedule;sa=save"><dl class="settings"><dt><label for="bst_board">',BST_e($txt['bst_board']),'</label></dt><dd><select id="bst_board" name="board" required>';
 foreach($context['bst_boards'] as $b)echo '<option value="',(int)$b['id_board'],'" ',((int)$b['id_board']===(int)$r['id_board']?'selected':''),'>',BST_e(html_entity_decode($b['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8')),'</option>';
 echo '</select></dd><dt><label for="bst_subject">',BST_e($txt['bst_subject']),'</label></dt><dd><input id="bst_subject" name="subject" maxlength="100" required style="width:100%" value="',BST_e($r['subject']),'"/></dd><dt><label for="bst_message">',BST_e($txt['bst_message']),'</label></dt><dd><textarea id="bst_message" name="message" rows="13" style="width:100%" required>',BST_e($r['body']),'</textarea></dd><dt><label for="bst_time">',BST_e($txt['bst_publish_utc']),'</label></dt><dd><input id="bst_time" name="publish_at" type="datetime-local" required value="',gmdate('Y-m-d\TH:i',(int)$r['publish_at']),'"/><div class="smalltext">',BST_e($txt['bst_time_help']),'</div></dd></dl><input type="hidden" name="id" value="',(int)$r['id_schedule'],'"/><input type="hidden" name="',$context['session_var'],'" value="',BST_e($context['session_id']),'"/><button class="button" type="submit">',BST_e($txt['bst_save_schedule']),'</button> <a class="button" href="',$scripturl,'?action=bstschedule">',BST_e($txt['bst_back_queue']),'</a></form></div>';
}
