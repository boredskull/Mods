<?php
/** BoredSkull Shared Drafts presentation. ISC licence. */
if (!defined('SMF')) die('No direct access');
function BSD_h($str) { return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8'); }
/** Escaped interface text. */
function BSD_t($key) { return BSD_h(BSD_text($key)); }
/** A member's name, which SMF has already encoded once. */
function BSD_name($name) { return BSD_h((string)$name!=='' ? un_htmlspecialchars($name) : BSD_text('unknown_editor')); }
function BSD_csrf() { global $context; return '<input type="hidden" name="'.BSD_h($context['session_var']).'" value="'.BSD_h($context['session_id']).'">'; }
function BSD_url($query='') { global $scripturl; return BSD_h($scripturl.'?action=shareddrafts'.$query); }
function BSD_title($text) { return '<div class="cat_bar"><h3 class="catbg">'.$text.'</h3></div>'; }
function BSD_editing_box()
{
 global $context;
 if (empty($context['bsd_editing'])) return;
 list($name,$ago)=$context['bsd_editing'];
 echo '<div class="noticebox">',BSD_h(sprintf(BSD_text('editing_notice'),$name,max(1,(int)ceil($ago/60)))),'</div>';
}
function BSD_pages() { global $context; if (!empty($context['page_index'])) echo '<div class="pagesection"><div class="pagelinks">',$context['page_index'],'</div></div>'; }
function BSD_diff_lines($diff)
{
 if ($diff===false) { echo '<p>',BSD_t('diff_too_large'),'</p>'; return; }
 if (!array_filter($diff,function($l){ return $l[0]!==' '; })) { echo '<p>',BSD_t('diff_none'),'</p>'; return; }
 echo '<div style="font-family:monospace;white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.4">';
 foreach ($diff as $line)
 {
  list($op,$text)=$line;
  $style=$op==='+' ? 'background:#e6ffed;color:#22863a' : ($op==='-' ? 'background:#ffeef0;color:#b31d28;text-decoration:line-through' : 'opacity:.75');
  $tag=$op==='+' ? 'ins' : ($op==='-' ? 'del' : 'div');
  echo '<',$tag,' style="display:block;',$style,'"',$op!==' ' ? ' title="'.BSD_t($op==='+' ? 'diff_added' : 'diff_removed').'"' : '','>',$op===' ' ? '&nbsp;' : $op,' ',BSD_h($text),'</',$tag,'>';
 }
 echo '</div>';
}
function template_bsd_admin()
{
 global $context,$scripturl,$modSettings;
 $check=function($key){ global $modSettings; return '<input type="checkbox" id="'.$key.'" name="'.$key.'" value="1"'.(!empty($modSettings[$key]) ? ' checked' : '').'>'; };
 $row=function($key,$label,$help,$field){ echo '<dt><label for="',$key,'">',BSD_t($label),'</label>',$help ? '<br><span class="smalltext">'.BSD_t($help).'</span>' : '','</dt><dd>',$field,'</dd>'; };
 if ($context['bsd_saved']) echo '<div class="infobox">',BSD_t('settings_saved'),'</div>';
 echo BSD_title(BSD_t('title')),'<div class="windowbg"><p>',BSD_t('ui_2'),' <a href="',BSD_url(),'">',BSD_t('ui_7'),'</a></p><form method="post" action="',BSD_h($scripturl),'?action=admin;area=modsettings;sa=bsd"><dl class="settings">';
 $row('bsd_enabled','ui_3','',$check('bsd_enabled'));
 echo '<dt>',BSD_t('groups'),'<br><span class="smalltext">',BSD_t('groups_desc'),'</span></dt><dd>';
 foreach ($context['bsd_groups'] as $id=>$group) echo '<label><input type="checkbox" name="bsd_groups[]" value="',$id,'"',in_array($id,$context['bsd_chosen'],true) ? ' checked' : '','> ',BSD_h(un_htmlspecialchars($group['group_name'])),(int)$group['min_posts']>=0 ? ' <span class="smalltext">('.BSD_h(sprintf(BSD_text('post_group'),(int)$group['min_posts'])).')</span>' : '','</label><br>';
 echo '</dd>';
 $row('bsd_use_editor','use_editor','use_editor_desc',$check('bsd_use_editor'));
 $row('bsd_menu_button','menu_button','menu_button_desc',$check('bsd_menu_button'));
 $row('bsd_alerts','alerts','alerts_desc',$check('bsd_alerts'));
 $row('bsd_keep_days','keep_days','keep_days_desc','<input type="number" id="bsd_keep_days" name="bsd_keep_days" min="0" max="3650" value="'.(int)($modSettings['bsd_keep_days']??0).'">');
 echo '</dl>',BSD_csrf(),'<button class="button" name="bsd_save" value="1">',BSD_t('ui_6'),'</button></form></div>';
}
function template_bsd_list()
{
 global $context;
 $links=array();
 foreach (array('draft','publishing','published','all') as $key)
 {
  $count=$key==='all' ? array_sum($context['bsd_counts']) : $context['bsd_counts'][$key];
  if ($key==='publishing' && !$count && $context['bsd_filter']!=='publishing') continue;
  $text=BSD_t($key==='all' ? 'filter_all' : 'status_'.$key).' ('.$count.')';
  $links[]=$context['bsd_filter']===$key ? '<strong>'.$text.'</strong>' : '<a href="'.BSD_url(';status='.$key.$context['bsd_extra']).'">'.$text.'</a>';
 }
 echo BSD_title(BSD_t('title')),'<div class="windowbg"><p>',BSD_t('ui_9'),'</p><p><a class="button floatnone" href="',BSD_url(';sa=new'),'">',BSD_t('ui_10'),'</a></p><p>',implode(' &middot; ',$links),'</p>
 <form method="post" action="',BSD_url(),'"><input type="hidden" name="status" value="',$context['bsd_filter'],'"><input type="search" name="find" size="32" maxlength="80" value="',BSD_h($context['bsd_find']),'" placeholder="',BSD_t('find'),'" aria-label="',BSD_t('find'),'"> <label><input type="checkbox" name="mine" value="1"',$context['bsd_mine'] ? ' checked' : '','> ',BSD_t('mine'),'</label> <button class="button floatnone">',BSD_t('find_button'),'</button></form></div>';
 if (!$context['bsd_items']) { echo '<div class="windowbg"><p>',BSD_t('ui_16'),'</p></div>'; return; }
 BSD_pages();
 echo '<div style="overflow-x:auto"><table class="table_grid"><thead><tr class="title_bar"><th class="lefttext">',BSD_t('ui_11'),'</th><th class="lefttext">',BSD_t('ui_12'),'</th><th class="lefttext">',BSD_t('created_by'),'</th><th>',BSD_t('comments'),'</th><th class="lefttext">',BSD_t('ui_15'),'</th></tr></thead><tbody>';
 foreach ($context['bsd_items'] as $row)
 {
  $flag=$row['status']!=='draft' ? ($context['bsd_filter']===$row['status'] ? '' : 'status_'.$row['status']) : ($row['ready_member'] ? 'ready' : '');
  echo '<tr class="windowbg"><td><a href="',BSD_url(';sa=view;id='.(int)$row['id_draft']),'"><strong>',BSD_h($row['subject']),'</strong></a>',$flag!=='' ? ' <span class="new_posts">'.BSD_t($flag).'</span>' : '','<br><span class="smalltext">',BSD_h(sprintf(BSD_text('version_n'),(int)$row['version'])),'</span></td><td>',BSD_h(BSD_board_name($row['id_board'])),'</td><td>',BSD_name($row['creator_name']),'</td><td class="centertext">',(int)$row['num_comments'],'</td><td class="smalltext">',timeformat((int)$row['updated_at']),'</td></tr>';
 }
 echo '</tbody></table></div>';
 BSD_pages();
}
function template_bsd_editor()
{
 global $context;
 $row=$context['bsd_item'];$id=(int)$row['id_draft'];
 BSD_editing_box();
 if ($context['bsd_error']!=='') echo '<div class="errorbox" role="alert">',BSD_h($context['bsd_error']),'</div>';
 if (!empty($context['bsd_conflict']))
 {
  $c=$context['bsd_conflict'];
  echo '<div class="errorbox" role="alert">',BSD_h(sprintf(BSD_text('conflict'),(string)$c['name']!=='' ? un_htmlspecialchars($c['name']) : BSD_text('unknown_editor'))),'</div>',BSD_title(BSD_h(sprintf(BSD_text('conflict_changes'),$c['version']))),'<div class="windowbg">';
  if ($c['subject']!==$row['subject']) echo '<p><strong>',BSD_t('conflict_subject'),'</strong> ',BSD_h($c['subject']),'</p>';
  BSD_diff_lines($c['diff']);
  echo '</div>';
 }
 echo BSD_title(BSD_t($id ? 'ui_43' : 'ui_44')),'<div class="windowbg"><form method="post" action="',BSD_url(';sa=save'),'" id="bsd_editor_form" name="bsd_editor_form" accept-charset="UTF-8"><dl class="settings"><dt><label for="bsd_subject">',BSD_t('ui_17'),'</label></dt><dd><input type="text" id="bsd_subject" name="subject" maxlength="255" size="70" required value="',BSD_h($row['subject']),'"></dd><dt><label for="bsd_board">',BSD_t('ui_18'),'</label></dt><dd><select id="bsd_board" name="bsd_board" required>';
 if (!isset($context['bsd_boards'][(int)$row['id_board']])) echo '<option value="" disabled selected>',BSD_t($context['bsd_boards'] ? 'choose_board' : 'no_boards'),'</option>';
 $cat=null;
 foreach ($context['bsd_boards'] as $board)
 {
  $name=(string)$board['cat_name'];
  if ($name!==$cat) { if ($cat!==null) echo '</optgroup>'; echo '<optgroup label="',BSD_h(un_htmlspecialchars($name)),'">'; $cat=$name; }
  echo '<option value="',(int)$board['id_board'],'"',(int)$row['id_board']===(int)$board['id_board'] ? ' selected' : '','>',BSD_h(un_htmlspecialchars($board['name'])),'</option>';
 }
 if ($cat!==null) echo '</optgroup>';
 echo '</select></dd></dl><p><strong>',BSD_t('ui_19'),'</strong></p>';
 if ($context['bsd_rich_editor']) template_control_richedit('body', true, true);
 else echo '<textarea name="body" rows="17" style="width:100%;box-sizing:border-box" required>',BSD_h($row['body']),'</textarea>';
 if ($id) echo '<dl class="settings"><dt><label for="bsd_summary">',BSD_t('ui_20'),'</label></dt><dd><input type="text" id="bsd_summary" name="summary" maxlength="200" size="70" placeholder="',BSD_t('ui_45'),'" value="',BSD_h($context['bsd_summary']),'"></dd></dl>';
 echo '<input type="hidden" name="id" value="',$id,'"><input type="hidden" name="version" value="',(int)$row['version'],'">',BSD_csrf(),'<p><button class="button floatnone" type="submit"',$context['bsd_boards'] ? '' : ' disabled','>',BSD_t($id ? 'ui_21' : 'save_draft'),'</button> <a class="button floatnone" href="',BSD_url($id ? ';sa=view;id='.$id : ''),'">',BSD_t('ui_22'),'</a></p></form></div>';
}
function template_bsd_view()
{
 global $context,$user_info;
 $d=$context['bsd_item'];$id=(int)$d['id_draft'];$draft=$d['status']==='draft';$editable=$draft && $context['bsd_can_edit'];
 $post=function($sa,$more='') use($id,$d){ return '<form method="post" action="'.BSD_url(';sa='.$sa).'"'.$more.'>'.BSD_csrf().'<input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="version" value="'.(int)$d['version'].'">'; };
 BSD_editing_box();
 echo BSD_title(BSD_h($d['subject'])),'<div class="windowbg"><p><strong>',BSD_t('ui_23'),'</strong> ',BSD_t('status_'.$d['status']),' &nbsp; <strong>',BSD_t('ui_24'),'</strong> ',(int)$d['version'],' &nbsp; <strong>',BSD_t('ui_25'),'</strong> ',BSD_h(BSD_board_name($d['id_board'])),' &nbsp; <strong>',BSD_t('created_by'),':</strong> ',BSD_name($d['creator_name']),', ',timeformat((int)$d['created_at']),'</p>';
 if (BSD_board_gone($d['id_board'])) echo '<p class="error">',BSD_t('board_gone'),'</p>';
 if ($context['bsd_too_long']) echo '<p class="error">',BSD_h(sprintf(BSD_text('too_long'),number_format($context['bsd_too_long'][0]),number_format($context['bsd_too_long'][1]))),'</p>';
 if ($d['status']==='published' && (int)$d['id_topic']) echo '<p><a class="button floatnone" href="',str_replace('?action=shareddrafts','?topic='.(int)$d['id_topic'].'.0',BSD_url()),'">',BSD_t('ui_26'),'</a></p>';
 if ($d['status']==='publishing')
 {
  echo '<p class="error">',BSD_t('ui_27'),'</p>';
  if (!empty($context['user']['is_admin']))
  {
   echo $post('reconcile'),'<p><strong>',BSD_t('ui_28'),'</strong>',BSD_t('reconcile_help'),'</p><label>',BSD_t('ui_29'),'<input type="number" min="1" name="topic" required></label> <label><input type="checkbox" name="bsd_confirm_reconcile" value="1" required>',BSD_t('ui_52'),'</label> <button class="button floatnone" type="submit">',BSD_t('ui_30'),'</button></form>';
   if ((int)$d['updated_at']<=time()-900) echo $post('reset'),'<p>',BSD_t('reset_help'),'</p><label><input type="checkbox" name="bsd_confirm_reset" value="1" required> ',BSD_t('reset_confirm'),'</label> <button class="button floatnone" type="submit">',BSD_t('reset_button'),'</button></form>';
  }
 }
 if ($draft && $d['ready_member']) echo '<p><span class="new_posts">',BSD_t('ready'),'</span> ',sprintf(BSD_t('ready_by'),BSD_name($d['ready_name'])),'</p>';
 echo '<div>';
 if ($editable) echo '<a class="button floatnone" href="',BSD_url(';sa=edit;id='.$id),'">',BSD_t('ui_31'),'</a> ';
 echo '<a class="button floatnone" href="',BSD_url(),'">',BSD_t('ui_32'),'</a> ';
 if ($editable) echo $post('ready',' style="display:inline"'),$d['ready_member'] ? '' : '<input type="hidden" name="ready" value="1">','<button class="button floatnone" type="submit">',BSD_t($d['ready_member'] ? 'ready_undo' : 'ready_mark'),'</button></form>';
 echo '</div></div>',BSD_title(BSD_t('preview')),'<div class="windowbg"><div class="bbc_preview">',$context['bsd_rendered'],'</div><details style="margin-top:1em"><summary>',BSD_t('show_source'),'</summary><div style="padding:1em;white-space:pre-wrap;overflow-wrap:anywhere;font-family:monospace">',BSD_h($d['body']),'</div></details></div>';
 // Discussion.
 if ($context['bsd_comments'] || $d['status']!=='published')
 {
  echo BSD_title(BSD_t('discussion')),'<div class="windowbg">';
  foreach ($context['bsd_comments'] as $c)
  {
   echo '<div style="margin-bottom:1em"><strong>',BSD_name($c['editor_name']),'</strong> <span class="smalltext">',timeformat((int)$c['posted_at']),'</span>';
   if (!empty($context['user']['is_admin']) || (int)$c['id_member']===(int)$user_info['id']) echo ' ',$post('uncomment',' style="display:inline" onsubmit="return confirm('.BSD_h(json_encode(BSD_text('comment_delete_confirm'))).')"'),'<input type="hidden" name="comment" value="',(int)$c['id_comment'],'"><button type="submit" class="button floatnone">',BSD_t('comment_delete'),'</button></form>';
   echo '<br>',nl2br(BSD_h($c['body'])),'</div>';
  }
  if ($d['status']!=='published') echo $post('comment'),'<label>',BSD_t('comment_add'),' <span class="smalltext">',BSD_t('comment_help'),'</span><textarea name="comment" rows="3" maxlength="2000" required style="display:block;width:100%;box-sizing:border-box"></textarea></label><p><button class="button floatnone" type="submit">',BSD_t('comment_button'),'</button></p></form>';
  echo '</div>';
 }
 if ($editable)
 {
  echo BSD_title(BSD_t('ui_33')),'<div class="windowbg">';
  if ($context['bsd_can_publish'])
  {
   echo $post('publish',' onsubmit="return confirm('.BSD_h(json_encode(BSD_text('ui_46'))).')"');
   if ($context['bsd_can_sticky']) echo '<label><input type="checkbox" name="bsd_sticky" value="1"> ',BSD_t('publish_sticky'),'</label><br>';
   if ($context['bsd_can_lock']) echo '<label><input type="checkbox" name="bsd_lock" value="1"> ',BSD_t('publish_lock'),'</label><br>';
   echo '<label><input type="checkbox" name="bsd_go_topic" value="1" checked> ',BSD_t('publish_go_topic'),'</label><p><button class="button floatnone" type="submit">',BSD_t('ui_33'),'</button></p></form>';
  }
  else echo '<p>',BSD_t('ui_34'),'</p>';
  echo '</div>';
 }
 echo BSD_title(BSD_t('ui_35')),'<div style="overflow-x:auto"><table class="table_grid"><thead><tr class="title_bar"><th>',BSD_t('ui_13'),'</th><th class="lefttext">',BSD_t('ui_37'),'</th><th class="lefttext">',BSD_t('ui_38'),'</th><th class="lefttext">',BSD_t('ui_39'),'</th></tr></thead><tbody>';
 foreach ($context['bsd_revisions'] as $r) echo '<tr class="windowbg"><td class="centertext"><a href="',BSD_url(';sa=revision;id='.$id.';v='.(int)$r['version']),'">',(int)$r['version'],'</a></td><td>',BSD_name($r['editor_name']),'</td><td>',BSD_h($r['summary']),(int)$r['version']<(int)$d['version'] ? ' <a class="smalltext" href="'.BSD_url(';sa=revision;id='.$id.';v='.(int)$d['version'].';with='.(int)$r['version']).'">'.BSD_t('compare_latest').'</a>' : '','</td><td class="smalltext">',timeformat((int)$r['edited_at']),'</td></tr>';
 echo '</tbody></table></div>';
 if ($context['bsd_can_delete']) echo '<div class="windowbg">',$post('delete',' onsubmit="return confirm('.BSD_h(json_encode(BSD_text('delete_confirm_js'))).')"'),'<label><input type="checkbox" name="bsd_confirm_delete" value="1" required> ',BSD_t($d['status']==='published' ? 'delete_confirm_published' : 'delete_confirm'),'</label> <button class="button floatnone" type="submit">',BSD_t('delete_button'),'</button></form></div>';
}
function template_bsd_revision()
{
 global $context;
 $d=$context['bsd_item'];$r=$context['bsd_revision'];$p=$context['bsd_previous'];$id=(int)$d['id_draft'];
 echo BSD_title(BSD_h(BSD_text('ui_47').(int)$r['version'].BSD_text('ui_48').$d['subject'])),'<div class="windowbg"><p>',BSD_t('ui_49'),timeformat((int)$r['edited_at']),BSD_t('ui_50'),BSD_name($r['editor_name']),'</p><p><strong>',BSD_t('ui_25'),'</strong> ',BSD_h(BSD_board_name($r['id_board'])),'</p><p><strong>',BSD_t('ui_40'),'</strong> ',BSD_h($r['subject']),'</p>';
 if ($r['summary']!=='') echo '<p><strong>',BSD_t('ui_38'),':</strong> ',BSD_h($r['summary']),'</p>';
 if ($context['bsd_can_restore']) echo '<form method="post" action="',BSD_url(';sa=restore'),'"><input type="hidden" name="id" value="',$id,'"><input type="hidden" name="version" value="',(int)$d['version'],'"><input type="hidden" name="revision" value="',(int)$r['version'],'">',BSD_csrf(),'<button class="button floatnone" type="submit">',BSD_t('ui_41'),'</button></form>';
 echo '<p><a href="',BSD_url(';sa=view;id='.$id),'">',BSD_t('ui_42'),'</a></p></div>',BSD_title(BSD_h($p ? sprintf(BSD_text('changes_from'),(int)$p['version']) : BSD_text('changes'))),'<div class="windowbg">';
 if (!$p) echo '<p>',BSD_t('no_previous'),'</p>';
 else
 {
  if ($p['subject']!==$r['subject']) echo '<p><strong>',BSD_t('ui_17'),':</strong> <del style="background:#ffeef0;color:#b31d28">',BSD_h($p['subject']),'</del> &rarr; <ins style="background:#e6ffed;color:#22863a">',BSD_h($r['subject']),'</ins></p>';
  if ((int)$p['id_board']!==(int)$r['id_board']) echo '<p><strong>',BSD_t('ui_18'),':</strong> ',BSD_h(BSD_board_name($p['id_board'])),' &rarr; ',BSD_h(BSD_board_name($r['id_board'])),'</p>';
  BSD_diff_lines($context['bsd_diff']);
 }
 echo '</div>',BSD_title(BSD_t('preview')),'<div class="windowbg"><div class="bbc_preview">',$context['bsd_rendered'],'</div></div>';
}
