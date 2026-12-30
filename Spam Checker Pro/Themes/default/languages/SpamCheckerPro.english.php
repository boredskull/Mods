<?php
/**
 * Spam Checker Pro 1.1.1 - English.
 *
 * @package SpamCheckerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

$txt['scp_title'] = 'Spam Checker Pro';
$txt['scp_credits'] = 'Spam Checker Pro %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';

// What members see
$txt['scp_signup_blocked'] = 'Sorry, this sign-up couldn\'t be accepted because it looks like spam. If that\'s wrong, please contact the forum\'s administrator.';
$txt['scp_signup_held'] = 'Thanks for signing up. An administrator has to approve your account before you can log in. You\'ll get an email when that\'s done.';
$txt['scp_post_blocked'] = 'Sorry, this post couldn\'t be accepted because it looks like spam. If that\'s wrong, please contact the forum\'s administrator.';
$txt['scp_pm_blocked'] = 'Sorry, this message couldn\'t be sent because it looks like spam. If that\'s wrong, please contact the forum\'s administrator.';
$txt['scp_profile_blocked'] = 'These details couldn\'t be saved because they look like spam. If that\'s wrong, please contact the forum\'s administrator.';
$txt['scp_trap_label'] = 'Leave this empty';
$txt['scp_post_held'] = 'Thanks for your post. A moderator will look at it before everybody can see it.';

// Pages
$txt['scp_tab_queue'] = 'Waiting';
$txt['scp_tab_log'] = 'Log';
$txt['scp_tab_check'] = 'Check somebody';
$txt['scp_tab_lists'] = 'Allow and block';
$txt['scp_desc_queue'] = 'Sign-ups and posts that look like spam. Allow them, or delete them.';
$txt['scp_desc_log'] = 'Everything that was checked, and why it got its score.';
$txt['scp_desc_check'] = 'Look up a name, email address, IP address or text. Fill in what you have.';
$txt['scp_desc_lists'] = 'Your own list comes before everything else. If something is on both sides, allowing wins.';
$txt['scp_profile'] = 'Check for spam';

$txt['scp_score'] = 'likely to be spam';
$txt['scp_no_answer'] = 'didn\'t answer';
$txt['scp_nothing'] = 'nothing found';
$txt['scp_nobody'] = 'No service was asked.';
$txt['scp_anonymous'] = 'Anonymous or guest';
$txt['scp_visible'] = 'Everybody can see this post, because post moderation is off in SMF.';
$txt['scp_existing'] = 'This is an existing member, found by a scan.';
$txt['scp_queue_empty'] = 'Nothing is waiting.';
$txt['scp_log_empty'] = 'Nothing to show.';
$txt['scp_waiting'] = '%s waiting in Spam Checker Pro';
$txt['scp_waiting_one'] = '%s waiting in Spam Checker Pro';

$txt['scp_kind_signup'] = 'Sign-up';
$txt['scp_kind_post'] = 'Post';
$txt['scp_kind_pm'] = 'Private message';
$txt['scp_kind_profile'] = 'Profile';
$txt['scp_kind_blog'] = 'Blog comment';
$txt['scp_kind_ad'] = 'Classified ad';
$txt['scp_kind_manual'] = 'Checked by hand';
$txt['scp_kind_scan'] = 'Member scan';
$txt['scp_kind_api'] = 'Another app';
$txt['scp_action_passed'] = 'Let through';
$txt['scp_action_held'] = 'Held';
$txt['scp_action_blocked'] = 'Refused';
$txt['scp_action_flagged'] = 'Looks like spam';
$txt['scp_status_approved'] = 'Allowed by staff';
$txt['scp_status_spam'] = 'Marked as spam';
$txt['scp_status_gone'] = 'Removed elsewhere';
$txt['scp_by'] = 'By %1$s, %2$s';

$txt['scp_act_ok'] = 'Allow';
$txt['scp_act_leave'] = 'Not spam';
$txt['scp_act_spam'] = 'Spam: delete it';
$txt['scp_act_signup'] = 'Spam: delete the account';
$txt['scp_act_account'] = 'Spam: delete the account and its posts';
$txt['scp_act_late'] = 'Remember as spam';
$txt['scp_sure_spam'] = 'Delete this for good and remember it as spam? If it starts a topic, the replies go too.';
$txt['scp_sure_signup'] = 'Delete this account and remember it as spam?';
$txt['scp_sure_account'] = 'Delete this account and everything it posted, with all replies in the topics it started? This can\'t be undone.';
$txt['scp_sure_late'] = 'Remember these details as spam? The account itself stays.';
$txt['scp_act_allow'] = 'Always allow this email address';
$txt['scp_pick'] = 'Select';
$txt['scp_many'] = 'With selected:';
$txt['scp_sure_many'] = 'Delete everything selected and remember it as spam? For sign-ups, that is the account. For posts that start a topic, the replies go too.';
$txt['scp_sure_many_account'] = 'Delete the selected accounts and everything they posted, with all replies in the topics they started? This can\'t be undone.';
$txt['scp_cant_delete'] = 'Deleting this account needs the permission to delete any account, and it can\'t be staff or have more than 25 posts.';
$txt['scp_done_allow'] = 'Added to your list. They can try again now.';
$txt['scp_done_many'] = 'Done: %s.';
$txt['scp_done_left'] = 'Left alone, because that choice isn\'t possible for them: %s.';
$txt['scp_done_ok'] = 'Allowed.';
$txt['scp_done_spam'] = 'Done, and remembered as spam.';
$txt['scp_done_account'] = 'The account and its posts are gone.';

$txt['scp_what'] = 'What';
$txt['scp_result'] = 'Result';
$txt['scp_all'] = 'All';
$txt['scp_find'] = 'Name, email or IP';
$txt['scp_go'] = 'Go';
$txt['scp_field_name'] = 'Name';
$txt['scp_field_email'] = 'Email address';
$txt['scp_field_ip'] = 'IP address';
$txt['scp_field_text'] = 'Text';
$txt['scp_check_now'] = 'Check now';

$txt['scp_list_allow'] = 'Always allow';
$txt['scp_list_block'] = 'Always block';
$txt['scp_type_email'] = 'Email address';
$txt['scp_type_domain'] = 'Email domain';
$txt['scp_type_ip'] = 'IP address';
$txt['scp_type_name'] = 'Name';
$txt['scp_value'] = 'Value';
$txt['scp_add'] = 'Add';
$txt['scp_added'] = 'Added';
$txt['scp_remove'] = 'Remove';
$txt['scp_list_empty'] = 'The list is empty.';
$txt['scp_list_error'] = 'That doesn\'t look right. Examples: 203.0.113.7, 203.0.113.*, name@example.com or example.com.';

// Services
$txt['scp_service_list'] = 'Your own list';
$txt['scp_service_own'] = 'Built-in checks';
$txt['scp_service_sfs'] = 'Stop Forum Spam';
$txt['scp_service_cleantalk'] = 'CleanTalk';
$txt['scp_service_akismet'] = 'Akismet';
$txt['scp_service_abuseipdb'] = 'AbuseIPDB';
$txt['scp_service_honeypot'] = 'Project Honey Pot';
$txt['scp_service_ai'] = 'AI Assistant';

// Reasons
$txt['scp_why_list_allow'] = '%s is always allowed';
$txt['scp_why_list_block'] = '%s is always blocked';
$txt['scp_why_own_text'] = 'the same text was marked as spam before';
$txt['scp_why_own_email'] = 'this email address was marked as spam before';
$txt['scp_why_own_ip'] = 'this IP address was marked as spam before';
$txt['scp_why_own_domain'] = 'throwaway email address (%s)';
$txt['scp_why_own_many'] = '%s other sign-ups from this IP address in a day';
$txt['scp_why_own_trap'] = 'filled in a box that people can\'t see';
$txt['scp_why_own_edit'] = 'this is an edit of an earlier post';
$txt['scp_why_own_links'] = 'links to other sites: %s';
$txt['scp_why_own_words'] = 'blocked words: %s';
$txt['scp_why_sfs_ip'] = 'IP address reported %1$s times (%2$s%% sure)';
$txt['scp_why_sfs_email'] = 'email address reported %1$s times (%2$s%% sure)';
$txt['scp_why_sfs_name'] = 'name reported %1$s times (%2$s%% sure)';
$txt['scp_why_sfs_black_ip'] = 'IP address is on the blacklist';
$txt['scp_why_sfs_black_email'] = 'email address is on the blacklist';
$txt['scp_why_sfs_black_name'] = 'name is on the blacklist';
$txt['scp_why_cleantalk'] = 'says it\'s spam (%s)';
$txt['scp_why_akismet'] = 'says it\'s spam';
$txt['scp_why_akismet_sure'] = 'says it\'s certainly spam';
$txt['scp_why_abuseipdb'] = 'IP address reported %1$s times (%2$s%% sure)';
$txt['scp_why_honeypot'] = 'suspicious IP address (threat %1$s, last seen %2$s days ago)';
$txt['scp_why_honeypot_spam'] = 'known comment spammer (threat %1$s, last seen %2$s days ago)';
$txt['scp_why_ai'] = '%s';
$txt['scp_why_ai_own'] = 'already screens new members\' posts by itself';

// Other BoredSkull mods
$txt['scp_rule_held'] = 'Sign-up or post held as possible spam';
$txt['scp_rule_confirmed'] = 'Marked as spam by staff';
$txt['scp_api_scope'] = 'Check names, emails, IP addresses and text for spam';
$txt['scp_api_held'] = 'Possible spam held';
$txt['scp_api_blocked'] = 'Spam refused';
$txt['scp_api_confirmed'] = 'Spam confirmed by staff';
$txt['scp_portal'] = 'Spam waiting (staff only)';
$txt['scp_n_checked'] = 'Checked';
$txt['scp_n_held'] = 'Held';
$txt['scp_n_blocked'] = 'Refused';
$txt['scp_n_spam'] = 'Confirmed as spam';
