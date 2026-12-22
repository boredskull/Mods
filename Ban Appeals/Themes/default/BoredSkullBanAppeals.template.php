<?php
if(!defined('SMF'))die('No direct access');

function template_bsba_flash(){
 global $context;
 if(!empty($context['bsba_flash']))echo '<div class="'.($context['bsba_flash_error']?'errorbox':'infobox').'" role="status">'.BSBA_escape($context['bsba_flash']).'</div>';
}
function template_bsba_pages(){
 global $context;
 if(!empty($context['bsba_pages']))echo '<div class="pagesection"><div class="pagelinks">'.$context['bsba_pages'].'</div></div>';
}
function template_bsba_queue(){
 global $context;
 $e='BSBA_escape';$base=$context['bsba_base'];
 echo '<div class="cat_bar"><h3 class="catbg">'.$e(BSBA_text('title')).'</h3></div>';
 template_bsba_flash();
 $links=array();
 foreach(array('open','denied','lifted','shortened','closed','all') as $key){
  $count=$key==='all'?array_sum($context['bsba_counts']):$context['bsba_counts'][$key];
  $label=$e(BSBA_text($key==='all'?'filter_all':'status_'.$key)).' ('.(int)$count.')';
  $links[]=$context['bsba_filter']===$key?'<strong>'.$label.'</strong>':'<a href="'.$e($base.';status='.$key.$context['bsba_extra']).'">'.$label.'</a>';
 }
 echo '<div class="windowbg"><p>'.implode(' &middot; ',$links).' &middot; <a href="'.$e($base.';log').'">'.$e(BSBA_text('action_log')).'</a></p>
 <form action="'.$e($base).'" method="post"><input type="hidden" name="status" value="'.$e($context['bsba_filter']).'"><input type="search" name="find" maxlength="80" value="'.$e($context['bsba_find']).'" placeholder="'.$e(BSBA_text('find')).'" aria-label="'.$e(BSBA_text('find')).'"> <label><input type="checkbox" name="mine" value="1"'.($context['bsba_mine']?' checked':'').'> '.$e(BSBA_text('mine')).'</label> <button class="button floatnone">'.$e(BSBA_text('find_button')).'</button></form></div>';
 template_bsba_pages();
 if(!$context['bsba_appeals']){echo '<div class="windowbg"><p>'.$e(BSBA_text('none')).'</p></div>';return;}
 echo '<table class="table_grid"><thead><tr class="title_bar"><th class="lefttext">'.$e(BSBA_text('column_appeal')).'</th><th class="lefttext">'.$e(BSBA_text('column_ban')).'</th><th class="lefttext">'.$e(BSBA_text('column_assigned')).'</th><th class="lefttext">'.$e(BSBA_text('column_updated')).'</th></tr></thead><tbody>';
 foreach($context['bsba_appeals'] as $a){
  $text=$a['appeal_text']===''?BSBA_text('cleared'):$a['appeal_text'];
  $text=BSBA_show(shorten_subject($text,140));
  $flag=$a['status']!=='open'?BSBA_text('status_'.$a['status']):((int)$a['waiting']===1?BSBA_text('waiting_member'):((int)$a['waiting']===2?BSBA_text('waiting_replied'):''));
  echo '<tr class="windowbg"><td><a href="'.$e($base.';case='.(int)$a['id_appeal']).'"><strong>#'.(int)$a['id_appeal'].' '.BSBA_show_smf($a['real_name']?:($a['member_name']?:BSBA_text('deleted_member'))).'</strong></a>'.($flag!==''?' <span class="new_posts">'.$e($flag).'</span>':'').'<br><span class="smalltext">'.$text.'</span></td>
  <td>'.($a['ban_name']===null?'<em>'.$e(BSBA_text('ban_removed_short')).'</em>':BSBA_show_smf($a['ban_name'])).'</td><td>'.($a['id_assignee']?BSBA_show_smf($a['assignee_name']?:'#'.$a['id_assignee']):$e(BSBA_text('unassigned'))).'</td><td class="smalltext">'.timeformat((int)$a['updated_at']).'</td></tr>';
 }
 echo '</tbody></table>';
 template_bsba_pages();
}
function template_bsba_case(){
 global $context,$modSettings;
 $e='BSBA_escape';$a=$context['bsba_case'];$id=(int)$a['id_appeal'];$base=$context['bsba_base'];$draft=$context['bsba_draft'];
 $open=$a['status']==='open';$exists=$a['ban_name']!==null;
 $session='<input type="hidden" name="'.$e($context['session_var']).'" value="'.$e($context['session_id']).'"><input type="hidden" name="id_appeal" value="'.$id.'">';
 $draft_text=function($form,$field) use($draft){return ($draft['form']??'')===$form?BSBA_show($draft[$field]):'';};
 $area='style="display:block;width:100%;box-sizing:border-box"';
 echo '<div class="cat_bar"><h3 class="catbg">'.$e(BSBA_text('appeal_number')).$id.' &bull; '.BSBA_show_smf($a['real_name']?:($a['member_name']?:BSBA_text('deleted_member'))).' &bull; '.$e(BSBA_text('status_'.$a['status'])).'</h3></div>';
 template_bsba_flash();
 echo '<div class="windowbg"><p><a href="'.$e($base).'">&laquo; '.$e(BSBA_text('back')).'</a></p>';
 if((int)$a['waiting']===1)echo '<p><strong>'.$e(BSBA_text('waiting_member')).'</strong></p>';
 if(!$exists)echo '<p><em>'.$e(BSBA_text($open?'ban_removed':'ban_removed_short')).'</em> (#'.(int)$a['id_ban_group'].')</p>';
 else echo '<dl class="settings"><dt>'.$e(BSBA_text('ban')).'</dt><dd>'.BSBA_show_smf($a['ban_name']).' (#'.(int)$a['id_ban_group'].')</dd><dt>'.$e(BSBA_text('ban_reason')).'</dt><dd>'.BSBA_show_smf($a['reason']).'</dd>'.((string)$a['ban_notes']!==''?'<dt>'.$e(BSBA_text('ban_notes')).'</dt><dd>'.nl2br(BSBA_show_smf($a['ban_notes'])).'</dd>':'').'<dt>'.$e(BSBA_text('expiry')).'</dt><dd>'.(!empty($a['expire_time'])?timeformat((int)$a['expire_time']):$e(BSBA_text('indefinite'))).'</dd></dl>';
 if($context['bsba_other']){
  $links=array();
  foreach($context['bsba_other'] as $o)$links[]='<a href="'.$e($base.';case='.(int)$o['id_appeal']).'">#'.(int)$o['id_appeal'].'</a> ('.$e(BSBA_text('status_'.$o['status'])).', '.timeformat((int)$o['updated_at']).')';
  echo '<p><strong>'.$e(BSBA_text('other_appeals')).'</strong> '.implode(', ',$links).'</p>';
 }
 echo '<p><strong>'.$e(BSBA_text('appeal')).'</strong> <span class="smalltext">'.timeformat((int)$a['created_at']).'</span></p><blockquote class="bbc_standard_quote">'.($a['appeal_text']===''?'<em>'.$e(BSBA_text('cleared')).'</em>':nl2br(BSBA_show($a['appeal_text']))).'</blockquote>';
 $private='';
 foreach($context['bsba_notes'] as $n){
  $who=(int)$n['id_author']?BSBA_show_smf($n['author_name']?:'#'.$n['id_author']):$e(BSBA_text('system'));
  $html='<strong>'.$who.'</strong> <span class="smalltext">'.timeformat((int)$n['created_at']).'</span>';
  if((int)$n['kind']===0)$private.='<p>'.$html.'<br>'.nl2br(BSBA_show($n['body'])).'</p>';
  else echo '<p>'.$html.' <span class="smalltext">'.$e(BSBA_text((int)$n['kind']===1?'to_member':'from_member')).'</span></p><blockquote class="bbc_standard_quote">'.nl2br(BSBA_show($n['body'])).'</blockquote>';
 }
 if(!$open)echo '<p><strong>'.$e(BSBA_text('decision_note')).'</strong> '.($a['decision_note']!==''?nl2br(BSBA_show($a['decision_note'])):'&mdash;').'</p>';
 echo '</div>';
 if($open){
  $shorten=$exists && !empty($modSettings['bsba_allow_shortening']);
  echo '<div class="title_bar"><h3 class="titlebg">'.$e(BSBA_text('respond')).'</h3></div><div class="windowbg"><form action="'.$e($base).'" method="post">'.$session;
  if($context['bsba_replies']){
   echo '<p><label>'.$e(BSBA_text('saved_replies')).' <select onchange="if(this.value)this.form.reply.value=this.value;this.selectedIndex=0"><option value="">'.$e(BSBA_text('saved_replies_pick')).'</option>';
   foreach($context['bsba_replies'] as $r)echo '<option value="'.BSBA_show($r['text']).'">'.BSBA_show($r['name']).'</option>';
   echo '</select></label></p>';
  }
  echo '<label>'.$e(BSBA_text('reply_to_member')).' <span class="smalltext">'.$e(BSBA_text(!empty($modSettings['bsba_notify_member'])?'reply_help':'reply_help_off')).'</span><textarea name="reply" maxlength="2000" rows="4" '.$area.'>'.$draft_text('decide','reply').'</textarea></label>
  <p><button name="send_message" value="1" class="button floatnone">'.$e(BSBA_text('send_message')).'</button> <span class="smalltext">'.$e(BSBA_text('send_message_help')).'</span></p><hr>
  <label>'.$e(BSBA_text('internal_note')).'<textarea name="note" maxlength="2000" rows="2" '.$area.'>'.$draft_text('decide','note').'</textarea></label>';
  if($shorten)echo '<p><label>'.$e(BSBA_text('shorten_hours')).' <input name="hours" type="number" value="72" min="1" max="8760"></label></p>';
  echo '<p><button name="decision" value="deny" class="button floatnone">'.$e(BSBA_text('deny')).'</button>';
  if($shorten)echo ' <button name="decision" value="shorten" class="button floatnone">'.$e(BSBA_text('shorten')).'</button>';
  if($exists)echo ' <button name="decision" value="lift" class="button floatnone" onclick="return confirm('.$e(json_encode(BSBA_text('lift_confirm'))).');">'.$e(BSBA_text('lift')).'</button>';
  echo ' <button name="decision" value="close" class="button floatnone">'.$e(BSBA_text('close')).'</button></p><p class="smalltext">'.$e(BSBA_text('safe_help')).' '.$e(BSBA_text('close_help')).'</p></form></div>';
 }
 echo '<div class="title_bar"><h3 class="titlebg">'.$e(BSBA_text('private_notes')).'</h3></div><div class="windowbg">'.$private.'<form action="'.$e($base).'" method="post">'.$session.'<label>'.$e(BSBA_text('add_note')).'<textarea name="note" maxlength="2000" rows="2" '.$area.'>'.$draft_text('note','note').'</textarea></label>
 <p><label>'.$e(BSBA_text('assign')).' <select name="assignee"><option value="0">'.$e(BSBA_text('unassigned')).'</option>';
 $listed=false;
 foreach($context['bsba_staff'] as $m){
  $selected=(int)$a['id_assignee']===(int)$m['id_member'];$listed=$listed||$selected;
  echo '<option value="'.(int)$m['id_member'].'"'.($selected?' selected':'').'>'.BSBA_show_smf($m['real_name']).'</option>';
 }
 // Someone who can no longer review stays assigned until staff change it.
 if(!$listed && $a['id_assignee'])echo '<option value="'.(int)$a['id_assignee'].'" selected>'.BSBA_show_smf($a['assignee_name']?:'#'.$a['id_assignee']).'</option>';
 echo '</select></label> <button class="button floatnone" name="save_note" value="1">'.$e(BSBA_text('save_review')).'</button></p></form></div>
 <div class="title_bar"><h3 class="titlebg">'.$e(BSBA_text('history')).'</h3></div><div class="windowbg"><details><summary>'.$e(BSBA_text('history_show')).' ('.count($context['bsba_events']).')</summary>';
 template_bsba_events();
 echo '</details></div>';
}
function template_bsba_events(){
 global $context;
 $e='BSBA_escape';
 foreach($context['bsba_events'] as $a)echo '<p class="smalltext">#'.(int)$a['id_event'].' '.timeformat((int)$a['created_at']).' &bull; '.$e(BSBA_text('status_'.$a['action'])).' &bull; '.$e(BSBA_text('member')).BSBA_show_smf($a['real_name']?:'#'.$a['id_member']).' &bull; '.$e(BSBA_text('actor')).': '.($a['id_actor']?BSBA_show_smf($a['actor_name']?:'#'.$a['id_actor']):$e(BSBA_text('system'))).($a['details']!==''?' &bull; '.nl2br(BSBA_show($a['details'])):'').'</p>';
}
function template_bsba_log(){
 global $context;
 $e='BSBA_escape';
 echo '<div class="cat_bar"><h3 class="catbg">'.$e(BSBA_text('action_log')).'</h3></div><div class="windowbg"><p><a href="'.$e($context['bsba_base']).'">&laquo; '.$e(BSBA_text('back')).'</a></p></div>';
 template_bsba_pages();
 echo '<div class="windowbg">';template_bsba_events();echo '</div>';
 template_bsba_pages();
}
function template_callback_bsba_replies(){
 global $context;
 echo '</dl><p><label for="bsba_replies"><strong>'.BSBA_escape(BSBA_text('replies_setting')).'</strong></label><br><span class="smalltext">'.BSBA_escape(BSBA_text('replies_desc')).'</span></p><textarea name="bsba_replies" id="bsba_replies" rows="10" maxlength="20000" style="width:100%;box-sizing:border-box">'.BSBA_show($context['bsba_replies_raw']).'</textarea><dl class="settings">';
}
