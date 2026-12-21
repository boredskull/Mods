<?php
/** Member Spotlight 1.2.0: theme-friendly, responsive cards and admin forms. All text lives in BoredSkullMemberSpotlight.<language>.php */
if (!defined('SMF')) die('No direct access');
function BSMS_member_link($m) {
 global $scripturl;
 // SMF stores display names ready to show.
 return '<a href="'.BSMS_escape($scripturl).'?action=profile;u='.(int)$m['id_member'].'">'.$m['real_name'].'</a>';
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
 if (!empty($m['reason'])) echo '<div class="bsms-reason"><strong>',$txt['bsms_why_chosen'],'</strong><p>',nl2br(preg_replace('~&amp;(#\d{1,7};)~', '&$1', BSMS_escape($m['reason']))),'</p></div>';
 echo '<a class="bsms-more" href="',BSMS_escape($scripturl),'?action=spotlight">',$txt['bsms_meet_featured'],'</a></section>';
}
function template_ic_block_bsms_spotlight() {
 global $context;
 if (empty($context['bsms_featured'])) return;
 echo '<div class="bsms-awards-grid">';
 foreach ($context['bsms_featured'] as $featured) BSMS_feature_card($featured,true);
 echo '</div>';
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
