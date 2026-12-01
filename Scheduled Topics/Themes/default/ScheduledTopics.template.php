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
 echo <<<'HTML'
<script>
(function(){
 const start=performance.now();
 function init(){
 const clock=document.querySelector('[data-bst-clock]'); if(!clock)return;
 const base=Number(clock.dataset.bstClock);
 const formats=JSON.parse(clock.dataset.formats);
 const unit=(name,value)=>formats[name].replace(/\{n\}/g,()=>String(value));
 function tick(){
 const now=base+Math.floor((performance.now()-start)/1000);
 const iso=new Date(now*1000).toISOString();
 const parts={year:iso.slice(0,4), month:formats.months[Number(iso.slice(5,7))], day:iso.slice(8,10), time:iso.slice(11,19)};
 const date=formats.date.replace(/\{(year|month|day|time)\}/g,(_,key)=>parts[key]);
 clock.textContent=formats.utc.replace(/\{date\}/g,()=>date);
 let overdue=0;
 document.querySelectorAll('[data-bst-due]').forEach(function(el){
 const delta=Number(el.dataset.bstDue)-now;
 const n=Math.abs(delta), d=Math.floor(n/86400), h=Math.floor(n%86400/3600), m=Math.floor(n%3600/60), sec=n%60;
 el.textContent=(delta<=0?clock.dataset.overdueBy:clock.dataset.dueIn)+[d && unit('day',d), h && unit('hour',h), unit('minute',m), unit('second',sec)].filter(Boolean).join(' ');
 const badge=el.closest('tr').querySelector('.bst-status');
 if(delta<=0){overdue++;badge.textContent=clock.dataset.overdue;badge.classList.add('bst-overdue');}
 });
 const count=document.querySelector('[data-bst-overdue-count]');if(count)count.textContent=overdue;
 }
 tick();setInterval(tick,1000);
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
</script>
HTML;
}
function BST_styles()
{
 echo '<style>
 .bst-shell{margin:12px 0}.bst-panel{padding:16px;margin:0 0 12px;overflow:hidden}.bst-heading{font-weight:bold;font-size:1.12em;margin:0 0 6px}.bst-muted{opacity:.82;font-size:.92em;line-height:1.5}.bst-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.bst-actions{display:flex;gap:6px;flex-wrap:wrap;align-items:center}.bst-actions .button{float:none;margin:0;white-space:nowrap}.bst-actions form{margin:0}.bst-setting{display:flex;align-items:center;justify-content:space-between;gap:20px;padding:14px 12px;border-bottom:1px solid rgba(128,128,128,.22)}.bst-setting input{width:19px;height:19px;flex:none;cursor:pointer}.bst-setting label{display:block;font-weight:bold;cursor:pointer}.bst-setting:nth-child(even){background:rgba(128,128,128,.07)}.bst-setting:hover,.bst-setting:focus-within{background:rgba(100,150,180,.12)}.bst-setting .bst-muted{margin-top:3px}.bst-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:8px;margin:12px 0}.bst-stat{border:1px solid rgba(128,128,128,.28);border-radius:5px;padding:10px 13px}.bst-stat strong{display:block;font-size:1.45em;margin-bottom:3px}.bst-table{width:100%;border-collapse:collapse}.bst-table th,.bst-table td{text-align:left;padding:12px 10px;border-bottom:1px solid rgba(128,128,128,.22);vertical-align:middle}.bst-table tbody tr:nth-child(even){background:rgba(128,128,128,.07)}.bst-table tbody tr:hover,.bst-table tbody tr:focus-within{background:rgba(100,150,180,.12)}.bst-table td:first-child{overflow-wrap:anywhere}.bst-status{display:inline-block;padding:4px 9px;border:1px solid currentColor;border-radius:12px;font-size:.85em;font-weight:bold;text-transform:capitalize}.bst-overdue{color:#982d2d;background:#fce8e8}.bst-clock{margin:10px 0}.bst-pending{color:#8a5600;background:#fff3d6}.bst-published{color:#205e35;background:#e6f5e9}.bst-failed{color:#982d2d;background:#fce8e8}.bst-cancelled,.bst-publishing{color:#475569;background:#edf0f5}.bst-empty{text-align:center;padding:25px}.bst-compose label{display:block;font-weight:bold;margin:14px 0 5px}.bst-compose input:not([type=hidden]),.bst-compose select,.bst-compose textarea{box-sizing:border-box;max-width:100%}.bst-compose textarea{width:100%;min-height:220px;resize:vertical}.bst-compose #bst_subject{width:100%}.bst-compose .bst-actions{margin-top:16px}
 @media(max-width:720px){.bst-panel{padding:10px}.bst-table thead{position:absolute;clip:rect(0,0,0,0);width:1px;height:1px;overflow:hidden}.bst-table,.bst-table tbody,.bst-table tr,.bst-table td{display:block;width:auto}.bst-table tr{padding:8px;border-bottom:1px solid rgba(128,128,128,.3)}.bst-table td{padding:5px 6px;border:0}.bst-table td[data-label]::before{content:attr(data-label) ": ";font-weight:bold}.bst-table td:first-child::before{display:none}.bst-table td:first-child{font-size:1.08em;font-weight:bold}.bst-actions .button{white-space:normal}.bst-setting{padding:12px 5px}}
 </style>';
}
function template_bst_admin()
{
 global $context,$scripturl,$txt;
 BST_styles();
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
 BST_styles();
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
 BST_styles();
 $r=$context['bst_row'];
 echo '<div class="cat_bar"><h3 class="catbg">',($r['id_schedule']?$txt['bst_edit_topic']:$txt['bst_new_topic']),'</h3></div><div class="roundframe bst-panel bst-compose"><p class="bst-muted">',BST_e($txt['bst_composer_help']),'</p>'; BST_clock(); echo '<form method="post" action="',$scripturl,'?action=bstschedule;sa=save"><dl class="settings"><dt><label for="bst_board">',BST_e($txt['bst_board']),'</label></dt><dd><select id="bst_board" name="board" required>';
 foreach($context['bst_boards'] as $b)echo '<option value="',(int)$b['id_board'],'" ',((int)$b['id_board']===(int)$r['id_board']?'selected':''),'>',BST_e(html_entity_decode($b['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8')),'</option>';
 echo '</select></dd><dt><label for="bst_subject">',BST_e($txt['bst_subject']),'</label></dt><dd><input id="bst_subject" name="subject" maxlength="100" required style="width:100%" value="',BST_e($r['subject']),'"/></dd><dt><label for="bst_message">',BST_e($txt['bst_message']),'</label></dt><dd><textarea id="bst_message" name="message" rows="13" style="width:100%" required>',BST_e($r['body']),'</textarea></dd><dt><label for="bst_time">',BST_e($txt['bst_publish_utc']),'</label></dt><dd><input id="bst_time" name="publish_at" type="datetime-local" required value="',gmdate('Y-m-d\TH:i',(int)$r['publish_at']),'"/><div class="smalltext">',BST_e($txt['bst_time_help']),'</div></dd></dl><input type="hidden" name="id" value="',(int)$r['id_schedule'],'"/><input type="hidden" name="',$context['session_var'],'" value="',BST_e($context['session_id']),'"/><button class="button" type="submit">',BST_e($txt['bst_save_schedule']),'</button> <a class="button" href="',$scripturl,'?action=bstschedule">',BST_e($txt['bst_back_queue']),'</a></form></div>';
}
