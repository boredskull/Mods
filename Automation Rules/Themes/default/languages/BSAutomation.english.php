<?php
// BoredSkull Automation Rules 1.2.0 - English. ISC licence.

$txt['bsar_title'] = 'Automation Rules';
$txt['bsar_help'] = 'When something happens on your forum, do something about it. New rules and edited rules are off until you turn them on.';
$txt['bsar_safety'] = 'Rules run from a queue every ten minutes. Nothing that failed is tried again unless you say so, and what a rule does never sets off another rule.';
$txt['bsar_invalid'] = 'Something went wrong. The details are in the forum error log.';

// Scheduled task (Admin > Maintenance > Scheduled Tasks)
$txt['scheduled_task_bsar_run'] = 'Automation Rules';
$txt['scheduled_task_desc_bsar_run'] = 'Scans for automation events and runs queued Automation Rules actions.';

// Alerts
$txt['alert_bsar_notice'] = '{bsar_text}';

// Trigger groups
$txt['bsar_group_members'] = 'Members';
$txt['bsar_group_posts'] = 'Posts and topics';
$txt['bsar_group_moderation'] = 'Moderation';
$txt['bsar_group_schedule'] = 'Schedule';
$txt['bsar_group_ecosystem'] = 'BoredSkull mods';
$txt['bsar_group_custom'] = 'Other mods';

// Triggers
$txt['bsar_t_registration'] = 'Member registers';
$txt['bsar_t_first_post'] = 'Member makes their first post';
$txt['bsar_t_post_milestone'] = 'Member reaches a post count';
$txt['bsar_t_member_inactive'] = 'Member has not visited for a while';
$txt['bsar_t_member_anniversary'] = 'Membership anniversary';
$txt['bsar_t_post_created'] = 'Post made';
$txt['bsar_t_topic_created'] = 'Topic started';
$txt['bsar_t_post_edited'] = 'Post edited';
$txt['bsar_t_stalled_topic'] = 'Topic stalls';
$txt['bsar_t_topic_locked'] = 'New topic locked';
$txt['bsar_t_post_reported'] = 'Post or member reported';
$txt['bsar_t_warning_issued'] = 'Warning issued';
$txt['bsar_t_scheduled'] = 'On a schedule';
$txt['bsar_t_bs_qa_answer_accepted'] = 'Q&A: answer accepted';
$txt['bsar_t_bs_topic_solved'] = 'Solved Pro: topic solved';
$txt['bsar_t_bs_trust_level_changed'] = 'Trust Levels: level changed';
$txt['bsar_t_bs_club_joined'] = 'Clubs: member joined a club';
$txt['bsar_t_bs_event_rsvp'] = 'Event Manager: RSVP';
$txt['bsar_t_bs_reactions_received'] = 'Enhanced Reactions: reactions received';
$txt['bsar_t_bs_topic_form_submitted'] = 'Topic Forms: form submitted';

// Trigger help
$txt['bsar_th_registration'] = 'Fires once per new member. Accounts awaiting activation are held for up to seven days.';
$txt['bsar_th_first_post'] = 'Fires once for each member, on their first approved post.';
$txt['bsar_th_post_milestone'] = 'Fires once for each member, on the post that takes their post count to this number. Boards that don\'t count posts are ignored.';
$txt['bsar_th_member_inactive'] = 'Fires when a member\'s last visit passes this many days, after the rule is enabled. Fires again if they return and go quiet again.';
$txt['bsar_th_member_anniversary'] = 'Checked once a day. {value} holds the number of years.';
$txt['bsar_th_post_created'] = 'Every approved post, including the first post of a topic. Posts that wait for approval count when they are approved.';
$txt['bsar_th_topic_created'] = 'The first post of a new topic, once it is approved.';
$txt['bsar_th_post_edited'] = 'Every save of an approved post. The member is the post author, not the editor.';
$txt['bsar_th_stalled_topic'] = 'Topics whose last post is this old. Topics that were already older than that when you turned the rule on are left alone.';
$txt['bsar_th_topic_locked'] = 'Only topics created after the rule is enabled, with recent activity.';
$txt['bsar_th_post_reported'] = 'New reports since the rule was enabled. The member is the author of the reported post (or the reported member). Reports already closed are skipped.';
$txt['bsar_th_warning_issued'] = 'New warnings since the rule was enabled. The member is the warned member; {value} holds the warning points given.';
$txt['bsar_th_scheduled'] = 'Fires once for each due time. There is no member or post, so use "Notify a staff group", "Start a topic" or "Webhook".';
$txt['bsar_th_ecosystem'] = 'Sent by the named BoredSkull mod. Needs a version of that mod that emits Automation Rules events.';

// Form
$txt['bsar_edit'] = 'Edit rule';
$txt['bsar_name'] = 'Rule name';
$txt['bsar_desc'] = 'Description (optional)';
$txt['bsar_when'] = 'When';
$txt['bsar_hours'] = 'Hours since the last post';
$txt['bsar_milestone'] = 'Post count';
$txt['bsar_inactive_days'] = 'Days since last visit';
$txt['bsar_freq'] = 'Repeat';
$txt['bsar_freq_daily'] = 'Every day';
$txt['bsar_freq_weekly'] = 'Every week on';
$txt['bsar_freq_monthly'] = 'Every month';
$txt['bsar_monthday'] = 'on day';
$txt['bsar_at'] = 'at';
$txt['bsar_schedule_help'] = 'In the forum\'s own time zone. Runs within ten minutes, or at the next visit if nobody is about, up to 12 hours late.';
$txt['bsar_delay'] = 'Wait before acting (hours)';
$txt['bsar_delay_help'] = '0 acts on the next queue run. Up to 720 (30 days). Conditions are checked when the action runs, not when the event happens.';

$txt['bsar_conditions'] = 'Conditions';
$txt['bsar_conditions_help'] = 'Leave everything empty to act on every event. 0 means no limit. Conditions are checked when the actions run.';
$txt['bsar_match'] = 'Match';
$txt['bsar_match_all'] = 'All of these';
$txt['bsar_match_any'] = 'Any one of these';
$txt['bsar_cond_boards'] = 'In boards';
$txt['bsar_regular_members'] = 'Regular members';
$txt['bsar_cond_groups_any'] = 'Member is in any of these groups';
$txt['bsar_cond_posts'] = 'Member post count';
$txt['bsar_cond_min_posts'] = 'Minimum posts';
$txt['bsar_cond_max_posts'] = 'Maximum posts';
$txt['bsar_cond_age'] = 'Account age (days)';
$txt['bsar_cond_min_age'] = 'Account at least (days)';
$txt['bsar_cond_max_age'] = 'Account at most (days)';
$txt['bsar_cond_keywords'] = 'Post contains a keyword';
$txt['bsar_keywords_help'] = 'Comma separated, not case sensitive. Checks the subject and text.';
$txt['bsar_cond_regex'] = 'Post matches pattern';
$txt['bsar_regex_help'] = 'Regular expression without delimiters, not case sensitive. Up to 200 characters.';
$txt['bsar_cond_none'] = 'Every event';
$txt['bsar_exclusions'] = 'Exclusions.';
$txt['bsar_exclusions_help'] = 'These always apply, whichever match option is chosen.';
$txt['bsar_cond_exclude_boards'] = 'Never in boards';
$txt['bsar_cond_groups_none'] = 'Never for members of';
$txt['bsar_min'] = 'Min';
$txt['bsar_max'] = 'Max';

$txt['bsar_actions'] = 'Actions';
$txt['bsar_actions_help'] = 'Up to five, in this order. If one fails, the rest wait for you on the Activity tab.';
$txt['bsar_action_n'] = 'Action %1$d';
$txt['bsar_a_none'] = '(none)';
$txt['bsar_a_send_pm'] = 'Send private message';
$txt['bsar_a_send_alert'] = 'Send an alert';
$txt['bsar_a_notify_staff'] = 'Notify a staff group';
$txt['bsar_a_add_group'] = 'Add to a member group';
$txt['bsar_a_remove_group'] = 'Remove from a member group';
$txt['bsar_a_post_reply'] = 'Reply to the topic';
$txt['bsar_a_post_topic'] = 'Start a topic';
$txt['bsar_a_webhook'] = 'Webhook';
$txt['bsar_staff_group'] = 'Group to notify';
$txt['bsar_method'] = 'Send as';
$txt['bsar_method_alert'] = 'Alert';
$txt['bsar_method_pm'] = 'Private message';
$txt['bsar_board'] = 'Board';
$txt['bsar_group'] = 'Member group';
$txt['bsar_choose'] = 'Choose…';
$txt['bsar_group_help'] = 'Only non-protected secondary groups with no allowed permissions, board access or board moderation assignments are listed. Never use this for elevated Trust Levels groups.';
$txt['bsar_remove_help'] = 'Removes a secondary (additional) group only. Primary groups, administrators and moderators are never changed.';
$txt['bsar_sender'] = 'Send as';
$txt['bsar_sender_help'] = 'A member name or ID. Messages and posts come from this account, and it has to be able to see the board.';
$txt['bsar_subject'] = 'Subject';
$txt['bsar_body'] = 'Message';
$txt['bsar_default_subject'] = 'Community notification';
$txt['bsar_webhook_url'] = 'URL';
$txt['bsar_webhook_format'] = 'Format';
$txt['bsar_format_json'] = 'JSON (full event)';
$txt['bsar_format_discord'] = 'Discord';
$txt['bsar_format_slack'] = 'Slack';
$txt['bsar_webhook_secret'] = 'Signing secret';
$txt['bsar_webhook_secret_help'] = 'Leave empty to make one. The receiver can use it to check the X-BSAR-Signature header (sha256 HMAC of the body).';
$txt['bsar_placeholders'] = 'Placeholders';
$txt['bsar_placeholders_help'] = 'In messages and posts, the _link ones become links. In subjects, alerts and webhooks they are plain addresses. {post_excerpt} is the start of the post. They are empty when the event has no member, topic or post.';
$txt['bsar_save'] = 'Save, leave it off';
$txt['bsar_cancel'] = 'Cancel';

// Presets
$txt['bsar_presets'] = 'Start from a preset';
$txt['bsar_preset_welcome'] = 'Welcome new members';
$txt['bsar_preset_welcome_desc'] = 'Private message to each new member once their account is active.';
$txt['bsar_preset_welcome_subject'] = 'Welcome to {forum_name}!';
$txt['bsar_preset_welcome_body'] = "Hi {member_name},\n\nWelcome to {forum_name}! Why not introduce yourself and say hello?\n\nSee you around.";
$txt['bsar_preset_nudge'] = 'Nudge stalled topics';
$txt['bsar_preset_nudge_desc'] = 'Tells topic starters when nobody has replied for three days.';
$txt['bsar_preset_nudge_subject'] = 'Your topic: {topic_subject}';
$txt['bsar_preset_nudge_body'] = "Hi {member_name},\n\nYour topic {topic_link} hasn't had a reply for a while. Adding a little more detail often helps people answer.";
$txt['bsar_preset_regular'] = 'Regulars group at 50 posts';
$txt['bsar_preset_regular_desc'] = 'Adds a cosmetic group and sends an alert. Choose the group before saving.';
$txt['bsar_preset_regular_body'] = 'You\'ve reached {value} posts. Thanks for being part of {forum_name}!';
$txt['bsar_preset_report'] = 'Alert moderators about reports';
$txt['bsar_preset_report_desc'] = 'Sends an alert to Global Moderators for each new report.';
$txt['bsar_preset_report_body'] = 'New report in {board_name}: {topic_subject}';
$txt['bsar_preset_anniversary'] = 'Membership anniversary';
$txt['bsar_preset_anniversary_desc'] = 'Alert on each yearly anniversary of joining.';
$txt['bsar_preset_anniversary_body'] = 'Happy {value}-year anniversary at {forum_name}!';
$txt['bsar_preset_weekly'] = 'Weekly discussion thread';
$txt['bsar_preset_weekly_desc'] = 'Starts a topic every Monday at 09:00. Choose the board before saving.';
$txt['bsar_preset_weekly_subject'] = 'Weekly chat: {date}';
$txt['bsar_preset_weekly_body'] = "What's everyone been up to this week?";
$txt['bsar_preset_comeback'] = 'Welcome back, we miss you';
$txt['bsar_preset_comeback_desc'] = 'Private message to members who have not visited for 90 days.';
$txt['bsar_preset_comeback_subject'] = 'We miss you at {forum_name}';
$txt['bsar_preset_comeback_body'] = "Hi {member_name},\n\nIt's been a while! Here's what's new: {forum_url}\n\nHope to see you soon.";

// Rule list
$txt['bsar_rule'] = 'Rule';
$txt['bsar_stats_line'] = 'Last 7 days: %1$d done, %2$d skipped, %3$d to look at';
$txt['bsar_last_fired'] = 'Last:';
$txt['bsar_next'] = 'next';
$txt['bsar_no_rules'] = 'No rules yet. Add one, or start from a preset.';
$txt['bsar_unnamed'] = '(unnamed)';
$txt['bsar_sum_hours'] = 'after %1$d hours';
$txt['bsar_sum_posts'] = 'at %1$d posts';
$txt['bsar_sum_days'] = 'after %1$d days';
$txt['bsar_sum_monthly'] = 'Monthly on day %1$d';
$txt['bsar_sum_delay'] = 'wait %1$d hours';
$txt['bsar_disable'] = 'Turn off';
$txt['bsar_enable'] = 'Turn on';
$txt['bsar_delete'] = 'Delete';
$txt['bsar_confirm_delete'] = 'Delete this rule and everything waiting for it?';
$txt['bsar_missing'] = 'Unavailable';

// Dry run
$txt['bsar_dry_help'] = 'Checks a rule against a real post, topic or member and shows exactly what it would send. Nothing is sent. A post fills in its topic and author. Timing isn\'t checked.';
$txt['bsar_dry_member'] = 'Member name or ID';
$txt['bsar_dry_topic'] = 'Topic ID';
$txt['bsar_dry_message'] = 'Post ID';
$txt['bsar_dry_run'] = 'Test';
$txt['bsar_dry_pass'] = 'This rule would act.';
$txt['bsar_dry_fail'] = 'This rule would be skipped.';
$txt['bsar_dry_capped'] = 'It has reached its limit for today, so real events would wait until tomorrow.';
$txt['bsar_dry_needs_member'] = 'Needs a member: would be skipped for this event.';

// Reasons (also stored in the run log)
$txt['bsar_why_member_missing'] = 'The member no longer exists.';
$txt['bsar_why_member_inactive'] = 'The member account is not active.';
$txt['bsar_why_no_member'] = 'This event has no member.';
$txt['bsar_why_post_missing'] = 'The post no longer exists.';
$txt['bsar_why_post_changed'] = 'The post was unapproved, moved or changed since the event.';
$txt['bsar_why_topic_changed'] = 'The topic changed since the event (reply, unlock, move or approval).';
$txt['bsar_why_report_closed'] = 'The report was closed before the action ran.';
$txt['bsar_why_member_returned'] = 'The member has visited since.';
$txt['bsar_why_excluded_board'] = 'The board is excluded.';
$txt['bsar_why_excluded_group'] = 'The member is in an excluded group.';
$txt['bsar_why_condition'] = 'Condition not met: %1$s.';
$txt['bsar_why_vetoed'] = 'Blocked by another mod.';

// Queue
$txt['bsar_run_help'] = 'Looks for new events and runs what is waiting. This is live.';
$txt['bsar_run'] = 'Run the queue now';
$txt['bsar_review'] = 'Needs a look';
$txt['bsar_mark_reviewed'] = 'Mark as dealt with';
$txt['bsar_logs'] = 'What happened';
$txt['bsar_event'] = 'Event';
$txt['bsar_status'] = 'Status';
$txt['bsar_detail'] = 'Detail';
$txt['bsar_time'] = 'Time';
$txt['bsar_status_pending'] = 'Waiting';
$txt['bsar_status_running'] = 'Running';
$txt['bsar_status_done'] = 'Done';
$txt['bsar_status_skipped'] = 'Skipped';
$txt['bsar_status_needs_review'] = 'Needs a look';
$txt['bsar_status_reviewed'] = 'Dealt with';
$txt['bsar_status_archived'] = 'Old markers';

// Added in 1.2.0
$txt['bsar_t_reply_created'] = 'Reply posted';
$txt['bsar_t_topic_replies'] = 'Topic reaches a number of replies';
$txt['bsar_t_post_liked'] = 'Post reaches a number of likes';
$txt['bsar_t_member_birthday'] = 'Member\'s birthday';
$txt['bsar_th_reply_created'] = 'Every approved reply. The member is the one who replied.';
$txt['bsar_th_topic_replies'] = 'Fires once, on the reply that takes the topic to this number. The member is the one who started the topic. {value} holds the number.';
$txt['bsar_th_post_liked'] = 'Fires once, on the like that takes the post to this number. The member is the author. {value} holds the number.';
$txt['bsar_th_member_birthday'] = 'Checked once a day, from the birthday in the member\'s profile. No age is given.';
$txt['bsar_if'] = 'If';
$txt['bsar_then'] = 'Do';
$txt['bsar_reply_count'] = 'Number of replies';
$txt['bsar_like_count'] = 'Number of likes';
$txt['bsar_no_replies'] = 'only if it has no replies at all';
$txt['bsar_whole_words'] = 'whole words only';
$txt['bsar_cond_has_link'] = 'Post contains a link';
$txt['bsar_sum_replies'] = 'at %1$d replies';
$txt['bsar_sum_likes'] = 'at %1$d likes';
$txt['bsar_limit'] = 'Most times a day';
$txt['bsar_limit_help'] = 'The rest wait until tomorrow. Events that were skipped don\'t count.';
$txt['bsar_add_action'] = 'Add another action';
$txt['bsar_save_on'] = 'Save and turn on';
$txt['bsar_save_help'] = 'Saving clears any events that were waiting for this rule.';
$txt['bsar_tab_rules'] = 'Rules';
$txt['bsar_tab_edit'] = 'Add a rule';
$txt['bsar_tab_test'] = 'Test';
$txt['bsar_tab_activity'] = 'Activity';
$txt['bsar_on'] = 'On';
$txt['bsar_is_off'] = 'Off';
$txt['bsar_edit_short'] = 'Edit';
$txt['bsar_copy'] = 'Copy';
$txt['bsar_copy_suffix'] = '(copy)';
$txt['bsar_history'] = 'History';
$txt['bsar_no_logs'] = 'Nothing yet.';
$txt['bsar_all_rules'] = 'Show all rules';
$txt['bsar_files'] = 'Move rules between forums';
$txt['bsar_export'] = 'Export';
$txt['bsar_export_all'] = 'Export all rules';
$txt['bsar_import'] = 'Import';
$txt['bsar_import_file'] = 'File';
$txt['bsar_files_help'] = 'Imported rules start switched off. Boards, groups and senders are matched by ID, so check those first. Webhook secrets are left out of the file.';
$txt['bsar_done_saved'] = 'Done.';
$txt['bsar_done_on'] = 'The rule is on.';
$txt['bsar_done_off'] = 'The rule is off.';
$txt['bsar_done_deleted'] = 'The rule has been deleted.';
$txt['bsar_done_copied'] = 'This is the copy. It is switched off.';
$txt['bsar_done_imported'] = 'The rules have been added, switched off.';
$txt['bsar_done_ran'] = 'The queue has been run.';
$txt['bsar_done_reviewed'] = 'Marked as dealt with.';
$txt['bsar_done_retry'] = 'It will be tried again within ten minutes.';
$txt['bsar_send_hooks'] = 'Send the webhook for real';
$txt['bsar_hook_ok'] = 'The webhook was accepted.';
$txt['bsar_review_help'] = 'These failed, or were cut off. Trying again carries on from the action that failed. If that action may have gone through after all, it could happen twice.';
$txt['bsar_retry'] = 'Try again from action %1$d';
$txt['bsar_interrupted'] = 'Cut off part of the way through, so nobody knows how far it got.';
$txt['bsar_ev_post'] = 'Post %1$d';
$txt['bsar_ev_topic'] = 'Topic %1$d';
$txt['bsar_ev_member'] = 'Member %1$d';
$txt['bsar_why_recycled'] = 'The topic is in the recycle bin.';
$txt['bsar_preset_links'] = 'Links from new members';
$txt['bsar_preset_links_desc'] = 'Alerts Global Moderators when somebody with five posts or fewer posts a link.';
$txt['bsar_preset_links_body'] = '{member_name} ({member_posts} posts) posted a link: {topic_subject}';
$txt['bsar_preset_birthday'] = 'Happy birthday';
$txt['bsar_preset_birthday_desc'] = 'An alert on the member\'s birthday.';
$txt['bsar_preset_birthday_body'] = 'Happy birthday from everyone at {forum_name}!';
