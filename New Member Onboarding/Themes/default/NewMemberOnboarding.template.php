<?php
/** New Member Onboarding presentation, SMF 2.1 */
function template_bsno_dashboard()
{
    global $context, $scripturl, $modSettings, $txt;
    $p=$context['bsno_progress'];
    $member=(int)$context['bsno_member'];
    echo '<div class="cat_bar"><h3 class="catbg">', BSNO_esc($txt['bsno_progress']), '</h3></div><div class="roundframe">';
    echo '<p><strong>', sprintf($txt['bsno_progress_count'], $p['completed'], $p['total'], $p['percent']), '</strong></p>';
    echo '<progress value="', $p['completed'], '" max="', max(1,$p['total']), '" style="width:100%" aria-label="', BSNO_esc($txt['bsno_progress']), '"></progress><ul class="normallist">';
    foreach ($p['steps'] as $key=>$step) {
        if (empty($step['enabled'])) continue;
        $done=!empty($p['done'][$key]);
        echo '<li style="padding:0.6em 0"><strong>', $done ? '&#10003; ' : '&#9633; ', BSNO_esc($step['title']), '</strong> ', BSNO_esc($step['description']);
        if (!$done) {
            if ($key==='avatar') echo ' <a href="', $scripturl, '?action=profile;area=forumprofile;u=', $member, '">', BSNO_esc($txt['bsno_edit_profile']), '</a>';
            if ($key==='intro') {
                echo ' <a href="', $scripturl, '?action=post;board=', (int)$modSettings['bsno_intro_board'], '.0">', BSNO_esc($txt['bsno_start_intro']), '</a>';
            }
            if ($key==='post') echo ' <a href="', $scripturl, '">', BSNO_esc($txt['bsno_browse']), '</a>';
            if ($key==='rules') {
                if (!empty($modSettings['bsno_rules_url']) && BSNO_valid_rules_url($modSettings['bsno_rules_url'])) {
                    $raw=(string)$modSettings['bsno_rules_url'];
                    $href=$raw[0]==='?' ? $scripturl.$raw : $raw;
                    echo ' <a href="', BSNO_esc($href), '" target="_blank" rel="noopener noreferrer">', BSNO_esc($txt['bsno_read_rules']), '</a>';
                }
                echo '<form action="', $scripturl, '?action=onboarding" method="post" style="margin-top:0.5em"><input type="hidden" name="bsno_revision" value="', BSNO_rules_revision(), '"><label><input type="checkbox" name="bsno_confirm_rules" value="1" required> ', BSNO_esc($txt['bsno_confirm_rules']), '</label> <button class="button" type="submit" name="bsno_save_ack" value="1">', BSNO_esc($txt['bsno_confirm']), '</button><input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '"></form>';
            }
        }
        echo '</li>';
    }
    echo '</ul><form action="', $scripturl, '?action=onboarding" method="post"><p class="smalltext">', BSNO_esc($txt[!empty($context['bsno_dismissed'])?'bsno_dismissed':'bsno_dismiss_help']), '</p><button class="button" type="submit" name="', !empty($context['bsno_dismissed'])?'bsno_resume':'bsno_dismiss', '" value="1">', BSNO_esc($txt[!empty($context['bsno_dismissed'])?'bsno_resume':'bsno_dismiss']), '</button><input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '"></form></div>';
}
function template_bsno_admin()
{
    global $context, $scripturl, $modSettings, $txt;
    echo '<div class="cat_bar"><h3 class="catbg">', BSNO_esc($txt['bsno_title']), '</h3></div><div class="roundframe"><form method="post" action="', $scripturl, '?action=admin;area=modsettings;sa=bsno">';
    foreach (array('enabled'=>'bsno_enable','avatar'=>'bsno_avatar_setting','intro'=>'bsno_intro_setting','rules'=>'bsno_rules_setting','post'=>'bsno_post_setting','include_existing'=>'bsno_include_existing') as $key=>$label)
        echo '<p><label><input type="checkbox" name="bsno_', $key, '" value="1"', !empty($modSettings['bsno_'.$key])?' checked':'', '> ', BSNO_esc($txt[$label]), '</label></p>';
    echo '<p class="smalltext">', BSNO_esc($txt['bsno_scope_help']), '</p><p><label for="bsno_intro_board">', BSNO_esc($txt['bsno_intro_board']), '</label> <select name="bsno_intro_board" id="bsno_intro_board"><option value="0">', BSNO_esc($txt['bsno_no_board']), '</option>';
    if (!empty($context['bsno_invalid_selection'])) echo '<option value="', (int)$modSettings['bsno_intro_board'], '" selected>', BSNO_esc($txt['bsno_invalid_board']), '</option>';
    foreach ($context['bsno_boards'] as $id=>$name) echo '<option value="', $id, '"', (int)($modSettings['bsno_intro_board']??0)===$id?' selected':'', '>', BSNO_esc(html_entity_decode($name, ENT_QUOTES, 'UTF-8')), '</option>';
    echo '</select></p><p><label for="bsno_rules_url">', BSNO_esc($txt['bsno_rules_url']), '</label> <input type="text" size="65" name="bsno_rules_url" id="bsno_rules_url" value="', BSNO_esc($modSettings['bsno_rules_url']??''), '"></p>';
    echo '<p><label><input type="checkbox" name="bsno_reset_rules" value="1"> ', BSNO_esc($txt['bsno_reset_rules']), '</label></p>';
    echo '<p class="smalltext">', BSNO_esc($txt['bsno_rules_help']), '</p><p class="smalltext">', BSNO_esc($txt['bsno_hooks_help']), '</p>';
    echo '<p><button type="submit" class="button" name="bsno_save" value="1">', BSNO_esc($txt['bsno_save']), '</button></p><input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '"></form></div>';
}
