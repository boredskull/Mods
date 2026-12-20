<?php
/** BoredSkull Topic Forms: the form as the new-topic page. ISC. */
function template_bstf_e($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function template_bstf_compose() {
    global $context, $scripturl, $txt;
    $e = 'template_bstf_e';
    echo '<div class="cat_bar"><h3 class="catbg">',$e($txt['start_new_topic']),'</h3></div>';
    echo '<form id="postmodify" name="postmodify" class="windowbg" method="post" enctype="multipart/form-data" onsubmit="submitonce(this);" action="',
        $e($scripturl.'?action='.$context['destination'].';board='.(int)$context['current_board']), '">';
    if (!empty($context['post_error'])) echo '<div class="errorbox" role="alert">',implode('<br>', $context['post_error']),'</div>';
    if (empty($context['becomes_approved'])) echo '<p class="noticebox">',$txt['wait_for_approval'],'</p>';
    template_post_header();
    echo $context['bstf_html'];
    if (!empty($context['can_post_attachment'])) {
        echo '<fieldset><legend>',$txt['attachments'],'</legend><input type="file" name="attachment[]" multiple>';
        if (!empty($context['attachment_restrictions'])) echo '<p class="smalltext">',implode('<br>', $context['attachment_restrictions']),'</p>';
        echo '<input type="hidden" name="attach_del[]" value="0">';
        foreach ($context['current_attachments'] as $item)
            echo '<label><input type="checkbox" name="attach_del[]" value="',$e($item['attachID']),'"',empty($item['unchecked'])?' checked':'','> ',$item['name'],'</label> ';
        echo '</fieldset>';
    }
    if (!empty($context['require_verification']))
        template_control_verification($context['visual_verification_id'], 'all');
    echo '<input type="hidden" name="',$e($context['session_var']),'" value="',$e($context['session_id']),'">',
        '<input type="hidden" name="seqnum" value="',(int)$context['form_sequence_number'],'">',
        '<button type="submit" name="post" class="button">',$e($context['submit_label']),'</button></form>';
}
