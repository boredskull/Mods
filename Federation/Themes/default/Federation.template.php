<?php
/** Federation: the member's identity page and feed. */
function federation_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function federation_t($key) { global $txt; return federation_h($txt[$key]); }
function federation_post_fields($who)
{
    global $context;
    echo '<input type="hidden" name="',federation_h($context['session_var']),'" value="',federation_h($context['session_id']),'">';
    echo '<input type="hidden" name="',federation_h($context[$who.'_token_var']),'" value="',federation_h($context[$who.'_token']),'">';
}
function template_federation_profile()
{
    global $context, $txt;
    $actor = $context['federation_member_actor'];
    $url = federation_h($context['federation_profile_post']);
    echo '<div class="cat_bar"><h3 class="catbg">',federation_h($txt['federation_profile']),'</h3></div><div class="federation-panel federation-member"><p>',federation_h($txt['federation_member_intro']),'</p>';
    if ($context['federation_member_error']) echo '<div class="errorbox" role="alert">',federation_h($context['federation_member_error']),'</div>';
    if ($context['federation_member_message']) echo '<div class="infobox" role="status">',federation_h($context['federation_member_message']),'</div>';
    echo '<section class="federation-member-card"><div class="federation-member-heading"><h4>' . federation_t('federation_ui_my_federated_identity') . '</h4><strong class="federation-state ', $actor?'fed-enabled':'fed-disabled','">', $actor?$txt['federation_ui_enabled']:$txt['federation_ui_disabled'],'</strong></div><div class="federation-member-body">';
    if ($actor) echo '<label for="fed-address">' . federation_t('federation_ui_your_federated_address') . '</label><input id="fed-address" class="fed-address" type="text" readonly value="@member-',(int)$actor['id_local'],'@',federation_h(federation_origin()),'"><p class="fed-help">' . federation_t('federation_ui_select_and_copy_this_address_to_share_your_identity_with_others') . '</p>';
    else echo '<p>' . federation_t('federation_ui_enable_your_identity_to_follow_remote_accounts_and_receive_approv') . '</p>';
    echo '<div class="federation-member-actions">';
    if ($actor) echo '<a class="button" href="',federation_h(federation_url('feed')),'">' . federation_t('federation_ui_view_my_federated_feed') . '</a>';
    echo '<form method="post" action="',$url,'">'; federation_post_fields('federation_member');
    echo '<button type="submit" class="button" name="federation_action" value="',$actor?'disable':'enable','">',$actor?$txt['federation_ui_disable_my_federated_identity']:$txt['federation_ui_enable_my_federated_identity'],'</button></form></div></div></section>';
    if ($actor) {
        echo '<section class="federation-member-card"><div class="federation-member-heading"><h4>' . federation_t('federation_ui_follow_a_remote_account') . '</h4></div><div class="federation-member-body"><p id="fed-follow-help">' . federation_t('federation_ui_enter_an_user_host_handle_or_full_https_activitypub_actor_url_you') . '</p><form method="post" action="',$url,'">'; federation_post_fields('federation_member');
        echo '<label for="federation-remote">' . federation_t('federation_ui_remote_actor_handle_or_url') . '</label><div class="federation-member-actions fed-follow-form"><input id="federation-remote" type="text" name="remote_url" maxlength="2048" required aria-describedby="fed-follow-help" placeholder="@alex@example.social"><button type="submit" class="button" name="federation_action" value="follow">' . federation_t('federation_ui_follow') . '</button></div></form></div></section>';
        echo '<section class="federation-member-card"><div class="federation-member-heading"><h4>' . federation_t('federation_ui_following') . '</h4><span>',count($context['federation_member_follows']), federation_t('federation_ui_shown'),'</span></div><div class="federation-member-body">';
        if (!$context['federation_member_follows']) echo '<div class="fed-empty"><strong>' . federation_t('federation_ui_no_remote_accounts_yet') . '</strong><p>' . federation_t('federation_ui_use_the_form_above_to_send_your_first_follow_request') . '</p></div>';
        foreach ($context['federation_member_follows'] as $row) {
            echo '<div class="federation-row fed-account"><div><strong>',federation_h($row['remote_actor']),'</strong><p>',federation_t('federation_ui_status'),federation_h($row['status']),'</p></div><form method="post" action="',$url,'">'; federation_post_fields('federation_member');
            echo '<input type="hidden" name="remote_url" value="',federation_h($row['remote_actor']),'"><button type="submit" class="button" name="federation_action" value="unfollow">' . federation_t('federation_ui_unfollow') . '</button></form></div>';
        }
        echo '</div></section>';
        echo '<section class="federation-member-card"><div class="federation-member-heading"><h4>' . federation_t('federation_ui_my_followers') . '</h4></div><div class="federation-member-body">';
        if (!$context['federation_member_followers']) echo '<p>' . federation_t('federation_ui_no_followers_yet') . '</p>';
        foreach ($context['federation_member_followers'] as $row) {
            echo '<div class="federation-row fed-account"><strong>',federation_h($row['remote_actor']),'</strong><form method="post" action="',$url,'">'; federation_post_fields('federation_member');
            echo '<input type="hidden" name="remote_url" value="',federation_h($row['remote_actor']),'"><button type="submit" class="button" name="federation_action" value="remove_follower">' . federation_t('federation_ui_remove_follower') . '</button></form></div>';
        }
        echo '</div></section>';
    }
    echo '</div>';
}

function template_federation_feed()
{
    global $context, $scripturl, $user_info, $txt;
    echo '<div class="cat_bar"><h3 class="catbg">' . federation_t('federation_ui_federated_feed') . '</h3></div><div class="federation-panel federation-member"><div class="federation-member-actions"><a class="button" href="',federation_h($scripturl.'?action=profile;area=federation;u='.(int)$user_info['id']),'">' . federation_t('federation_ui_back_to_my_federated_identity') . '</a></div><p>' . federation_t('federation_ui_only_administrator_approved_remote_activities_delivered_to_your_f') . '</p><section class="federation-member-card"><div class="federation-member-heading"><h4>' . federation_t('federation_ui_recent_activity') . '</h4></div><div class="federation-member-body">';
    if (empty($context['federation_feed'])) echo '<div class="fed-empty"><strong>' . federation_t('federation_ui_no_approved_remote_activity_yet') . '</strong><p>' . federation_t('federation_ui_approved_activities_will_appear_here_when_received') . '</p></div>';
    foreach ($context['federation_feed'] as $item) {
        echo '<article class="federation-row fed-feed-item"><div class="federation-member-heading"><strong>', federation_h($item['type']), '</strong><small>', gmdate('Y-m-d H:i', $item['received']), ' UTC</small></div><p class="fed-help">',federation_t('federation_ui_from_76'),federation_h($item['actor']),'</p><p class="fed-content">', federation_h($item['content']), '</p></article>';
    }
    echo '</div></section></div>';
}
