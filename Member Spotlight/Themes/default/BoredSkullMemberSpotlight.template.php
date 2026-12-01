<?php
/** Member Spotlight 1.1.1: theme-friendly, responsive cards and admin forms. All text lives in BoredSkullMemberSpotlight.<language>.php */
if (!defined('SMF')) die('No direct access');
function BSMS_member_link($m) {
 global $scripturl;
 return '<a href="'.BSMS_escape($scripturl).'?action=profile;u='.(int)$m['id_member'].'">'.BSMS_escape($m['real_name']).'</a>';
}
function BSMS_feature_card($m, $compact = false) {
 global $scripturl, $txt;
 $monthly = isset($m['award']) && $m['award']==='monthly';
 $title = $monthly ? $txt['bsms_member_of_month'] : $txt['bsms_member_of_week'];
 echo '<section class="bsms-award bsms-',($monthly?'month':'week'),($compact?' bsms-compact':''),'" aria-label="',BSMS_escape($title),'">';
 echo '<div class="bsms-topline"><span class="bsms-emblem" aria-hidden="true">',($monthly?'🏆':'⭐'),'</span><div><span class="bsms-kicker">',$txt['bsms_community_recognition'],'</span><h3>',$title,'</h3></div></div>';
 echo '<div class="bsms-person">';
 if (!empty($m['avatar_html'])) echo '<div class="bsms-avatar">',$m['avatar_html'],'</div>';
 else echo '<div class="bsms-avatar bsms-placeholder" aria-hidden="true">★</div>';
 echo '<div><div class="bsms-member-name">',BSMS_member_link($m),'</div><span class="bsms-period">',BSMS_escape(BSMS_period_label($m['period_key'])),'</span></div></div>';
 if (!empty($m['reason'])) echo '<div class="bsms-reason"><strong>',$txt['bsms_why_chosen'],'</strong><p>',nl2br(BSMS_escape($m['reason'])),'</p></div>';
 echo '<a class="bsms-more" href="',BSMS_escape($scripturl),'?action=spotlight">',$txt['bsms_meet_featured'],'</a></section>';
}
function template_ic_block_bsms_spotlight() {
 global $context;
 if (empty($context['bsms_featured'])) return;
 echo '<div class="bsms-awards-grid">';
 foreach ($context['bsms_featured'] as $featured) BSMS_feature_card($featured,true);
 echo '</div>';
}
function BSMS_admin_hidden($action) {
 global $context;
 echo '<input type="hidden" name="bsms_action" value="',BSMS_escape($action),'"><input type="hidden" name="',BSMS_escape($context['session_var']),'" value="',BSMS_escape($context['session_id']),'">';
}
function BSMS_award_options() {
 global $txt;
 return '<option value="weekly">'.$txt['bsms_member_of_week'].'</option><option value="monthly">'.$txt['bsms_member_of_month'].'</option>';
}
function template_bsms_admin() {
 global $context,$modSettings,$scripturl,$txt;
 $url=BSMS_escape($scripturl).'?action=admin;area=modsettings;sa=bsms';
 $awards=array('weekly'=>$txt['bsms_member_of_week'],'monthly'=>$txt['bsms_member_of_month']);
 echo '<div class="cat_bar"><h3 class="catbg">',$txt['bsms_spotlight'],'</h3></div>';
 if (!empty($context['bsms_notice'])) echo '<div class="noticebox" role="status">',BSMS_escape($context['bsms_notice']),'</div>';
 echo '<p class="description">',$txt['bsms_admin_intro'],'</p>';
 echo '<div class="bsms-awards-grid">';
 foreach ($awards as $award=>$label) {
   $m=$context['bsms_'.$award];
   if ($m) BSMS_feature_card($m,true);
   else echo '<div class="roundframe bsms-empty"><strong>',$label,'</strong><p>',$txt['bsms_none_selected'],'</p></div>';
 }
 echo '</div>';
 echo '<form method="post" action="',$url,'"><div class="cat_bar"><h3 class="catbg">',$txt['bsms_award_settings'],'</h3></div><div class="roundframe">';
 echo '<p><label><input type="checkbox" name="bsms_enabled" value="1"',!empty($modSettings['bsms_enabled'])?' checked':'','> ',$txt['bsms_enable'],'</label></p>';
 echo '<p><label><input type="checkbox" name="bsms_show_index" value="1"',!empty($modSettings['bsms_show_index'])?' checked':'','> ',$txt['bsms_show_on_index'],'</label></p>';
 foreach ($awards as $period=>$label) {
  $enabled=!isset($modSettings['bsms_'.$period.'_enabled'])||!empty($modSettings['bsms_'.$period.'_enabled']);
  $mode=isset($modSettings['bsms_mode_'.$period])?$modSettings['bsms_mode_'.$period]:'manual';
  echo '<fieldset class="bsms-fieldset"><legend><strong>',$label,'</strong></legend><p><label><input type="checkbox" name="bsms_',$period,'_enabled" value="1"',$enabled?' checked':'','> ',$txt['bsms_enable_award'],'</label></p>';
  echo '<label for="bsms_mode_',$period,'">',$txt['bsms_selection_method'],' </label><select name="bsms_mode_',$period,'" id="bsms_mode_',$period,'"><option value="manual"',$mode==='manual'?' selected':'','>',$txt['bsms_mode_manual'],'</option><option value="activity"',$mode==='activity'?' selected':'','>',$txt['bsms_mode_activity'],'</option></select></fieldset>';
 }
 echo '<p class="smalltext">',$txt['bsms_maintenance_note'],'</p>';
 BSMS_admin_hidden('settings');echo '<button class="button" type="submit">',$txt['bsms_save_settings'],'</button></div></form>';
 echo '<form method="post" action="',$url,'"><div class="cat_bar"><h3 class="catbg">',$txt['bsms_feature_member'],'</h3></div><div class="roundframe">';
 echo '<p><label for="bsms_award"><strong>',$txt['bsms_award'],'</strong></label> <select id="bsms_award" name="bsms_award">',BSMS_award_options(),'</select></p>';
 echo '<p><label for="bsms_member"><strong>',$txt['bsms_member_input'],'</strong></label></p><p><input type="text" id="bsms_member" name="bsms_member" maxlength="80" size="36" required placeholder="',BSMS_escape($txt['bsms_member_placeholder']),'"></p>';
 echo '<p class="smalltext">',$txt['bsms_eligible_note'],'</p>';
 echo '<p><label for="bsms_reason"><strong>',$txt['bsms_reason_label'],'</strong> ',$txt['bsms_optional'],'</label></p><textarea id="bsms_reason" name="bsms_reason" maxlength="500" rows="4" cols="65" class="bsms-textarea" placeholder="',BSMS_escape($txt['bsms_reason_placeholder']),'"></textarea>';
 echo '<p class="smalltext">',$txt['bsms_reason_public_note'],'</p>';
 if (!empty($context['bsms_trust_available'])) echo '<fieldset class="bsms-fieldset"><legend>',$txt['bsms_trust_integration'],'</legend><label><input type="checkbox" name="bsms_trust_boost" value="1"> ',$txt['bsms_trust_boost_label'],'</label><p class="smalltext">',$txt['bsms_trust_boost_note'],'</p></fieldset>';
 BSMS_admin_hidden('select');echo '<button class="button" type="submit">',$txt['bsms_feature_submit'],'</button></div></form>';
 echo '<form method="post" action="',$url,'"><div class="cat_bar"><h3 class="catbg">',$txt['bsms_edit_reason'],'</h3></div><div class="roundframe">';
 echo '<p><label for="bsms_edit_award">',$txt['bsms_award'],' </label><select id="bsms_edit_award" name="bsms_award">',BSMS_award_options(),'</select></p>';
 echo '<p><label for="bsms_edit_reason">',$txt['bsms_new_reason'],'</label></p><textarea id="bsms_edit_reason" name="bsms_reason" maxlength="500" rows="3" cols="65" class="bsms-textarea"></textarea>';
 BSMS_admin_hidden('reason');echo '<p><button class="button" type="submit">',$txt['bsms_update_reason'],'</button></p></div></form>';
}
function template_bsms_profile() {
 global $context,$scripturl,$txt;
 echo '<div class="cat_bar"><h3 class="catbg">',$txt['bsms_spotlight'],'</h3></div><div class="roundframe">';
 if (empty($context['bsms_history'])) echo '<p>',$txt['bsms_not_featured'],'</p>';
 else {
  echo '<ul>';
  foreach ($context['bsms_history'] as $h) {
   $method=isset($txt['bsms_method_'.$h['method']])?$txt['bsms_method_'.$h['method']]:$h['method'];
   echo '<li>',BSMS_escape(BSMS_period_label($h['period_key'],true)),' (',BSMS_escape($method),')</li>';
  }
  echo '</ul>';
 }
 if (!empty($context['bsms_own'])) echo '<p>',BSMS_escape($context['bsms_optout_notice']),'</p><form method="post" action="',BSMS_escape($scripturl),'?action=spotlight"><input type="hidden" name="bsms_optout" value="1"><label><input type="checkbox" name="bsms_optout_value" value="1"',!empty($context['bsms_opted_out'])?' checked':'','> ',$txt['bsms_optout_label'],'</label> <input type="hidden" name="',BSMS_escape($context['session_var']),'" value="',BSMS_escape($context['session_id']),'"> <button type="submit" class="button">',$txt['bsms_save_preference'],'</button></form>';
 echo '</div>';
}
function template_bsms_public() {
 global $context,$txt;
 echo '<div class="cat_bar"><h3 class="catbg">',$txt['bsms_spotlight'],'</h3></div><div class="bsms-awards-grid">';
 $has=false;foreach (array('weekly','monthly') as $period) if (!empty($context['bsms_'.$period])) {$has=true;BSMS_feature_card($context['bsms_'.$period]);}
 if (!$has) echo '<div class="roundframe"><p>',$txt['bsms_none_featured'],'</p></div>';
 echo '</div>';
}
