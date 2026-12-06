<?php
// Version: 2.1; Newsletter

/**
 * Newsletter Studio for SMF 2.1 - English
 *
 * @package NewsletterStudio
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

$txt['nl_credits'] = 'Newsletter Studio %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';

// Admin shell
$txt['nl_admin_title'] = 'Newsletter Studio';
$txt['nl_admin_desc'] = 'Write, schedule and track newsletters, run automated email series and manage subscribers, lists and sign-up forms.';
$txt['nl_tab_dashboard'] = 'Dashboard';
$txt['nl_tab_campaigns'] = 'Campaigns';
$txt['nl_tab_automations'] = 'Automations';
$txt['nl_tab_subscribers'] = 'Subscribers';
$txt['nl_tab_lists'] = 'Lists';
$txt['nl_tab_forms'] = 'Sign-up forms';
$txt['nl_tab_templates'] = 'Templates';
$txt['nl_tab_suppression'] = 'Suppression';
$txt['nl_tab_settings'] = 'Settings';
$txt['nl_tab_integrations'] = 'Integrations';
$txt['scheduled_task_newsletter_studio'] = 'Newsletter Studio';
$txt['scheduled_task_desc_newsletter_studio'] = 'Sends queued newsletters in batches, starts scheduled campaigns, picks A/B winners and runs automations.';
$txt['permissionname_newsletter_send'] = 'Write and send newsletters';
$txt['permissionhelp_newsletter_send'] = 'Create campaigns and automations, send tests, send to subscribers and view reports.';
$txt['permissionname_newsletter_subscribers'] = 'Manage newsletter subscribers';
$txt['permissionhelp_newsletter_subscribers'] = 'View, import, export and edit subscribers, lists, sign-up forms and the suppression list.';

// General words
$txt['nl_save'] = 'Save';
$txt['nl_save_draft'] = 'Save draft';
$txt['nl_edit'] = 'Edit';
$txt['nl_delete'] = 'Delete';
$txt['nl_duplicate'] = 'Duplicate';
$txt['nl_cancel'] = 'Cancel';
$txt['nl_pause'] = 'Pause';
$txt['nl_resume'] = 'Resume';
$txt['nl_turn_on'] = 'Turn on';
$txt['nl_add'] = 'Add';
$txt['nl_remove'] = 'Remove';
$txt['nl_apply'] = 'Apply';
$txt['nl_filter'] = 'Filter';
$txt['nl_copy'] = 'Copy';
$txt['nl_open'] = 'Open';
$txt['nl_yes'] = 'Yes';
$txt['nl_no'] = 'No';
$txt['nl_on'] = 'On';
$txt['nl_off'] = 'Off';
$txt['nl_none'] = '(none)';
$txt['nl_any'] = 'Any';
$txt['nl_never'] = 'never';
$txt['nl_hours'] = 'hours';
$txt['nl_days'] = 'days';
$txt['nl_seconds'] = 'seconds';
$txt['nl_untitled'] = 'Untitled';
$txt['nl_copy_of'] = 'Copy of %1$s';
$txt['nl_member'] = 'Member';
$txt['nl_deleted'] = 'deleted';
$txt['nl_description'] = 'Description';
$txt['nl_report'] = 'Report';
$txt['nl_preview'] = 'Preview';
$txt['nl_import'] = 'Import';
$txt['nl_export_csv'] = 'Export CSV';
$txt['nl_total_n'] = '%1$s in total';
$txt['nl_regular_members'] = 'Regular members (no primary group)';
$txt['nl_public'] = 'Public';
$txt['nl_hidden'] = 'Hidden';
$txt['nl_builtin'] = 'Built in';
$txt['nl_detected'] = 'Detected';
$txt['nl_not_installed'] = 'Not installed';

// Statuses
$txt['nl_status_draft'] = 'Draft';
$txt['nl_status_scheduled'] = 'Scheduled';
$txt['nl_status_sending'] = 'Sending';
$txt['nl_status_sent'] = 'Sent';
$txt['nl_status_paused'] = 'Paused';
$txt['nl_status_cancelled'] = 'Cancelled';
$txt['nl_status_live'] = 'Live';
$txt['nl_sub_pending'] = 'Unconfirmed';
$txt['nl_sub_active'] = 'Subscribed';
$txt['nl_sub_unsubscribed'] = 'Unsubscribed';
$txt['nl_sub_bounced'] = 'Bounced';
$txt['nl_sub_complained'] = 'Complained';
$txt['nl_q_queued'] = 'Queued';
$txt['nl_q_sent'] = 'Sent';
$txt['nl_q_failed'] = 'Failed';
$txt['nl_q_skipped'] = 'Skipped';
$txt['nl_ev_1'] = 'Opened';
$txt['nl_ev_2'] = 'Clicked';
$txt['nl_ev_3'] = 'Unsubscribed';
$txt['nl_ev_4'] = 'Bounced';
$txt['nl_ev_5'] = 'Complained';
$txt['nl_source_form'] = 'Sign-up form';
$txt['nl_source_import'] = 'Import';
$txt['nl_source_admin'] = 'Added by staff';
$txt['nl_source_member'] = 'Forum member';
$txt['nl_source_profile'] = 'Profile';
$txt['nl_source_prefs'] = 'Preference centre';
$txt['nl_reason'] = 'Reason';
$txt['nl_reason_manual'] = 'Added by staff';
$txt['nl_reason_bounce'] = 'Hard bounce';
$txt['nl_reason_complaint'] = 'Spam complaint';
$txt['nl_reason_erased'] = 'Data deleted on request';

// Dashboard
$txt['nl_new_campaign'] = 'New campaign';
$txt['nl_new_automation'] = 'New automation';
$txt['nl_new_form'] = 'New sign-up form';
$txt['nl_kpi_active'] = 'Subscribers';
$txt['nl_kpi_pending_n'] = '%1$s waiting to confirm';
$txt['nl_kpi_new30'] = 'New sign-ups, 30 days';
$txt['nl_kpi_unsub_n'] = '%1$s unsubscribed';
$txt['nl_kpi_open_avg'] = 'Average open rate';
$txt['nl_kpi_click_n'] = '%1$s%% clicked';
$txt['nl_kpi_sent30'] = 'Emails sent, 30 days';
$txt['nl_kpi_queued_n'] = '%1$s in the queue';
$txt['nl_growth_title'] = 'Growth over the last 30 days';
$txt['nl_growth_in'] = 'New sign-ups';
$txt['nl_growth_out'] = 'Unsubscribes';
$txt['nl_growth_note'] = '(members who receive newsletters through their account aren\'t counted as sign-ups)';
$txt['nl_recent_campaigns'] = 'Recent campaigns';
$txt['nl_no_campaigns'] = 'No campaigns yet.';
$txt['nl_last_run'] = 'Sending task last ran: %1$s';
$txt['nl_health_disabled'] = 'Newsletter Studio is switched off. Turn it on in Settings.';
$txt['nl_health_task_off'] = 'The "Newsletter Studio" scheduled task is disabled, so nothing will be sent. Enable it under Maintenance &gt; Scheduled Tasks.';
$txt['nl_health_task_stale'] = 'Emails are waiting but the sending task hasn\'t run since %1$s. SMF runs tasks when people visit the forum; on a quiet forum, set up a cron job (see Settings).';
$txt['nl_health_no_address'] = 'Add a postal address in Settings. Many countries require one in marketing email, and it helps with spam filters.';
$txt['nl_health_no_from'] = 'The forum has no webmaster email address set, so mail can\'t be sent.';

// Campaign list
$txt['nl_filter_all'] = 'All';
$txt['nl_col_campaign'] = 'Campaign';
$txt['nl_col_status'] = 'Status';
$txt['nl_col_sent'] = 'Sent';
$txt['nl_col_opens'] = 'Opens';
$txt['nl_col_clicks'] = 'Clicks';
$txt['nl_col_when'] = 'When';
$txt['nl_when_scheduled'] = 'Goes out %1$s';

// Editor
$txt['nl_edit_campaign'] = 'Edit campaign';
$txt['nl_new_step'] = 'New automation email';
$txt['nl_field_internal_name'] = 'Name';
$txt['nl_field_internal_name_desc'] = 'Only staff see this.';
$txt['nl_field_subject'] = 'Subject line';
$txt['nl_field_ab'] = 'A/B test';
$txt['nl_field_ab_desc'] = 'Try two subject lines on a sample, then send the winner to everyone else.';
$txt['nl_ab_enable'] = 'Test a second subject line';
$txt['nl_field_subject_b'] = 'Subject line B';
$txt['nl_ab_sample'] = 'Sample:';
$txt['nl_ab_each'] = 'each';
$txt['nl_ab_wait'] = 'Wait';
$txt['nl_ab_metric'] = 'Winner by';
$txt['nl_ab_by_opens'] = 'open rate';
$txt['nl_ab_by_clicks'] = 'click rate';
$txt['nl_field_preheader'] = 'Preview text';
$txt['nl_field_preheader_desc'] = 'Shown after the subject in most inboxes.';
$txt['nl_field_template'] = 'Design';
$txt['nl_manage_templates'] = 'Manage designs';
$txt['nl_field_delay'] = 'Send after';
$txt['nl_field_delay_desc'] = 'Time after someone enters the automation. 0 sends straight away.';
$txt['nl_content'] = 'Content';
$txt['nl_insert'] = 'Insert:';
$txt['nl_format_bbc'] = 'Forum editor (BBCode)';
$txt['nl_format_html'] = 'Raw HTML';
$txt['nl_format_switch_note'] = 'Save after switching: what is in the editor is converted. Going from HTML back to BBCode keeps the text and links but may lose some layout. Only administrators can use raw HTML.';
$txt['nl_audience'] = 'Who gets it';
$txt['nl_aud_lists'] = 'Subscribers on these lists';
$txt['nl_aud_no_lists'] = 'No lists yet. <a href="%1$s">Create one</a>.';
$txt['nl_aud_members'] = 'Forum members';
$txt['nl_aud_groups'] = 'Only these groups (leave empty for all members)';
$txt['nl_aud_groups_desc'] = 'Includes primary, additional and post-count groups (*). Hold Ctrl or Cmd to pick several.';
$txt['nl_aud_posts'] = 'Post count';
$txt['nl_aud_registered'] = 'Registered at least';
$txt['nl_aud_active'] = 'Visited in the last';
$txt['nl_aud_inactive'] = 'Not visited for';
$txt['nl_aud_language'] = 'Forum language';
$txt['nl_aud_clubs'] = 'Members of these clubs';
$txt['nl_aud_trust'] = 'Trust level at least';
$txt['nl_aud_trust_n'] = 'Level %1$d: %2$s';
$txt['nl_aud_respect'] = 'Respect each member\'s "receive newsletters from the forum" setting';
$txt['nl_aud_skip_unengaged'] = 'Leave out people who haven\'t opened or clicked any of the last %1$d emails';
$txt['nl_estimate'] = 'This will reach about';
$txt['nl_estimate_people'] = 'people (each address once)';
$txt['nl_options'] = 'Options';
$txt['nl_tracking'] = 'Tracking';
$txt['nl_track_opens_label'] = 'Count opens (adds an invisible image)';
$txt['nl_track_clicks_label'] = 'Count link clicks';
$txt['nl_archive'] = 'Archive';
$txt['nl_is_public_label'] = 'Publish in the forum\'s newsletter archive once sent';
$txt['nl_field_from_name'] = 'From name';
$txt['nl_field_reply_to'] = 'Reply-to address';
$txt['nl_send_test'] = 'Send a test';
$txt['nl_send_test_desc'] = 'Up to five addresses, separated by commas. A/B tests send both versions.';
$txt['nl_send_test_btn'] = 'Save and send test';
$txt['nl_checklist'] = 'Before you send';
$txt['nl_send'] = 'Send';
$txt['nl_send_now'] = 'Send now';
$txt['nl_or_schedule'] = 'Or choose a time:';
$txt['nl_your_timezone'] = 'In your own time zone.';
$txt['nl_schedule'] = 'Schedule';
$txt['nl_unschedule'] = 'Unschedule (back to draft)';
$txt['nl_scheduled_for'] = 'Scheduled for %1$s.';
$txt['nl_confirm_send'] = 'Send this newsletter now? This can be paused but not undone.';
$txt['nl_confirm_delete'] = 'Delete this for good?';
$txt['nl_confirm_cancel'] = 'Stop sending? People who haven\'t had it yet won\'t get it.';
$txt['nl_desktop'] = 'Desktop';
$txt['nl_mobile'] = 'Mobile';
$txt['nl_preview_note'] = 'Saved version, with your name filled in.';

// Merge tags and blocks
$txt['nl_tag_name'] = 'Full name (or the fallback word)';
$txt['nl_tag_first_name'] = 'First name';
$txt['nl_tag_email'] = 'Their email address';
$txt['nl_tag_forum_name'] = 'Forum name';
$txt['nl_tag_forum_url'] = 'Forum address';
$txt['nl_tag_date'] = 'Today\'s date';
$txt['nl_tag_unsubscribe_url'] = 'Unsubscribe link (the footer already has one)';
$txt['nl_tag_preferences_url'] = 'Preference centre link';
$txt['nl_tag_web_version_url'] = 'View in browser link';
$txt['nl_blockname_since_last_issue'] = 'Since the last issue';
$txt['nl_blockdesc_since_last_issue'] = 'New public topics since the last public campaign began sending. The first issue uses the newest topics.';
$txt['nl_block_since_last_issue'] = 'New since the last issue';
$txt['nl_blockname_unanswered'] = 'Topics awaiting a reply';
$txt['nl_blockdesc_unanswered'] = 'Recent unlocked public topics with no replies.';
$txt['nl_block_unanswered'] = 'Be the first to reply';
$txt['nl_chk_ab_tracking'] = 'Enable tracking for the selected A/B winner metric, change the metric, or turn off the A/B test.';
$txt['nl_blockname_topics'] = 'Latest topics';
$txt['nl_blockname_popular'] = 'Popular topics';
$txt['nl_blockname_events'] = 'Upcoming events';
$txt['nl_blockname_members'] = 'New members';
$txt['nl_blockname_stats'] = 'Forum stats';
$txt['nl_blockname_gallery'] = 'Gallery';
$txt['nl_blockname_questions'] = 'Questions';
$txt['nl_blockdesc_topics'] = 'Newest topics from boards guests can see. Add :8 for eight.';
$txt['nl_blockdesc_popular'] = 'Most-replied topics of the last 30 days.';
$txt['nl_blockdesc_events'] = 'Next events from the calendar.';
$txt['nl_blockdesc_members'] = 'Names of the newest members.';
$txt['nl_blockdesc_stats'] = 'Members, topics and posts.';
$txt['nl_blockdesc_gallery'] = 'Latest uploads from public Media Gallery albums.';
$txt['nl_blockdesc_questions'] = 'Open and popular questions from Questions & Answers.';
$txt['nl_block_topics'] = 'New on the forum';
$txt['nl_block_popular'] = 'Popular discussions';
$txt['nl_block_events'] = 'Coming up';
$txt['nl_block_members'] = 'Say hello to';
$txt['nl_block_stats'] = 'The community at a glance';
$txt['nl_block_gallery'] = 'Fresh in the gallery';
$txt['nl_block_questions'] = 'Can you help?';
$txt['nl_block_meta'] = '%1$s &middot; by %2$s &middot; %3$s replies';
$txt['nl_stat_members'] = 'members';
$txt['nl_stat_topics'] = 'topics';
$txt['nl_stat_posts'] = 'posts';
$txt['nl_qa_open'] = 'Open';
$txt['nl_qa_solved'] = 'Solved';
$txt['nl_qa_meta'] = '%1$s answers &middot; score %2$s';

// AI
$txt['nl_ai_subjects'] = 'Suggest subjects';
$txt['nl_ai_preheader'] = 'Suggest preview text';
$txt['nl_ai_draft'] = 'Draft with AI';
$txt['nl_ai_improve'] = 'Polish with AI';
$txt['nl_ai_brief'] = 'What should this newsletter say?';
$txt['nl_ai_brief_ph'] = 'e.g. Welcome the 40 new members this month, mention the photo contest ending Friday, thank the moderators.';
$txt['nl_ai_write'] = 'Write a draft';

// Checks
$txt['nl_chk_no_subject'] = 'Add a subject line.';
$txt['nl_chk_long_subject'] = 'The subject is %1$d characters; around 60 or fewer shows in full on phones.';
$txt['nl_chk_subject_ok'] = 'Subject line looks good.';
$txt['nl_chk_spammy'] = 'The subject uses words or capitals that spam filters dislike.';
$txt['nl_chk_no_preheader'] = 'No preview text: inboxes will show the first words of the email instead.';
$txt['nl_chk_no_body'] = 'The email has no content.';
$txt['nl_chk_unknown_tags'] = 'Unknown tags will be removed or shown as typed: %1$s';
$txt['nl_chk_unknown_blocks'] = 'Unknown blocks will be left out: %1$s';
$txt['nl_chk_too_big'] = 'The email is about %1$d KB. Gmail cuts off messages over 102 KB.';
$txt['nl_chk_http_images'] = 'Some images use http:// and may be blocked. Use https:// where you can.';
$txt['nl_chk_many_links'] = 'Lots of links can look like spam.';
$txt['nl_chk_no_alt'] = 'Some images have no alt text, which screen readers and blocked-image views rely on.';
$txt['nl_chk_ab_same'] = 'Both subject lines are the same.';
$txt['nl_chk_ab_small'] = 'Under 100 recipients, an A/B test won\'t tell you much.';
$txt['nl_chk_no_audience'] = 'Nobody matches the audience you picked.';
$txt['nl_chk_audience'] = 'Goes to about %1$s people.';
$txt['nl_chk_no_address'] = 'No postal address in the footer (Settings).';

// Flash messages
$txt['nl_flash_saved'] = 'Saved.';
$txt['nl_flash_deleted'] = 'Deleted.';
$txt['nl_flash_duplicated'] = 'Copied. You\'re editing the copy.';
$txt['nl_flash_test_sent'] = 'Test sent to %1$s.';
$txt['nl_flash_test_failed'] = 'The test to %1$s couldn\'t be sent. Check the address and the forum\'s mail settings.';
$txt['nl_flash_fix_errors'] = 'Fix the problems marked in "Before you send" first.';
$txt['nl_flash_bad_time'] = 'Choose a time at least a minute from now.';
$txt['nl_flash_scheduled'] = 'Scheduled for %1$s.';
$txt['nl_flash_unscheduled'] = 'Back to draft.';
$txt['nl_flash_sending'] = 'Sending to %1$s people. The first batch has gone; the rest follow automatically.';
$txt['nl_flash_paused'] = 'Paused.';
$txt['nl_flash_resumed'] = 'Sending again.';
$txt['nl_flash_cancelled'] = 'Stopped.';
$txt['nl_flash_batch'] = '%1$s emails sent.';
$txt['nl_flash_batch_none'] = 'Nothing sent: either nothing is due or the hourly/daily limit has been reached.';
$txt['nl_flash_decided'] = 'The A/B winner has been chosen and goes to everyone else.';
$txt['nl_flash_bulk'] = 'Done for %1$s subscribers.';
$txt['nl_flash_add_invalid'] = 'That isn\'t a valid email address.';
$txt['nl_flash_add_suppressed'] = 'That address is on the suppression list or has bounced. Remove it there first.';
$txt['nl_flash_add_already'] = 'Already subscribed.';
$txt['nl_flash_add_pending'] = 'Added. A confirmation email has gone to them.';
$txt['nl_flash_add_done'] = 'Subscriber added.';
$txt['nl_flash_import_note'] = 'Say how these people agreed to hear from you.';
$txt['nl_flash_imported'] = 'Import finished: %1$s subscribed, %2$s sent a confirmation email, %3$s already subscribed, %4$s suppressed or bounced, %5$s invalid.';
$txt['nl_flash_form_nolists'] = 'Saved, but the form has no lists, so it won\'t accept sign-ups yet.';
$txt['nl_flash_tpl_nocontent'] = 'A design must contain {content}, where the newsletter goes.';
$txt['nl_flash_suppressed'] = '%1$s addresses added.';
$txt['nl_flash_unsuppressed'] = 'Removed from the suppression list.';
$txt['nl_flash_newkey'] = 'New webhook key created. Update the address at your mail provider.';

// Report
$txt['nl_started_at'] = 'Started %1$s';
$txt['nl_finished_at'] = 'finished %1$s';
$txt['nl_send_batch'] = 'Send next batch now';
$txt['nl_view_archive'] = 'View in archive';
$txt['nl_progress'] = '%1$d%% done: %2$s of %3$s sent, %4$s still to go.';
$txt['nl_kpi_delivered'] = 'Sent';
$txt['nl_kpi_failed_n'] = '%1$s failed';
$txt['nl_kpi_skipped_n'] = '%1$s skipped';
$txt['nl_kpi_opens'] = 'Open rate';
$txt['nl_kpi_people_n'] = '%1$s people';
$txt['nl_kpi_clicks'] = 'Click rate';
$txt['nl_kpi_cto_n'] = '%1$s%% of openers clicked';
$txt['nl_kpi_unsubs'] = 'Unsubscribe rate';
$txt['nl_kpi_bounces'] = 'Bounces';
$txt['nl_opens_off_note'] = 'Open tracking was off for this campaign; opens only count people who clicked.';
$txt['nl_ab_results'] = 'A/B test';
$txt['nl_ab_winner'] = 'Winner';
$txt['nl_ab_decided'] = 'Version %1$s won and was sent to everyone else on %2$s.';
$txt['nl_ab_pending'] = 'The winner is picked %1$d hours after sending started, by %2$s.';
$txt['nl_ab_decide_now'] = 'Pick the winner now';
$txt['nl_timeline'] = 'First 48 hours';
$txt['nl_timeline_hour'] = 'Hour %1$d: %2$d opens, %3$d clicks';
$txt['nl_timeline_note'] = '(each bar is one hour)';
$txt['nl_top_links'] = 'Links clicked';
$txt['nl_link_clicks'] = '%1$s clicks, %2$s people';
$txt['nl_no_clicks'] = 'No clicks yet.';
$txt['nl_recent_activity'] = 'Latest activity';
$txt['nl_no_activity'] = 'Nothing yet.';

// Automations
$txt['nl_automations_desc'] = 'Automations send a series of emails, each a set time after someone joins a list, registers, or stops visiting.';
$txt['nl_auto_empty_title'] = 'No automations yet. Some ideas:';
$txt['nl_auto_idea_welcome'] = 'A welcome email when someone subscribes, then a "best of the forum" email a week later.';
$txt['nl_auto_idea_member'] = 'A getting-started series for new forum members.';
$txt['nl_auto_idea_winback'] = 'A "here\'s what you\'ve missed" email for members who haven\'t visited in 60 days.';
$txt['nl_col_name'] = 'Name';
$txt['nl_col_trigger'] = 'Starts when';
$txt['nl_col_steps'] = 'Emails';
$txt['nl_col_enrolled'] = 'People so far';
$txt['nl_trigger_subscribed'] = 'Someone subscribes to';
$txt['nl_trigger_subscribed_any'] = 'Someone subscribes to any list';
$txt['nl_trigger_subscribed_list'] = 'Someone subscribes to %1$s';
$txt['nl_trigger_registered'] = 'Someone registers on the forum';
$txt['nl_trigger_inactive'] = 'A member hasn\'t visited for';
$txt['nl_trigger_inactive_n'] = 'A member hasn\'t visited for %1$d days';
$txt['nl_trigger_note'] = 'Each person goes through an automation once. New-member emails wait until the account is activated.';
$txt['nl_any_list'] = 'any list';
$txt['nl_auto_enabled'] = 'On (people are added and emails go out)';
$txt['nl_steps'] = 'Emails in this automation';
$txt['nl_enrolled_n'] = '%1$s people so far';
$txt['nl_delay_immediately'] = 'Straight away';
$txt['nl_delay_days'] = 'After %1$d days';
$txt['nl_delay_hours'] = 'After %1$d hours';
$txt['nl_step_stats'] = '%1$s sent &middot; %2$s opened &middot; %3$s clicked';
$txt['nl_no_steps'] = 'No emails yet.';
$txt['nl_add_step'] = 'Add an email';
$txt['nl_confirm_delete_auto'] = 'Delete this automation and all its emails and stats?';

// Subscribers
$txt['nl_search_subs'] = 'Email or name';
$txt['nl_any_status'] = 'Any status';
$txt['nl_any_source'] = 'Any source';
$txt['nl_unengaged_only'] = 'Unengaged only';
$txt['nl_add_subscriber'] = 'Add subscriber';
$txt['nl_field_email'] = 'Email address';
$txt['nl_field_name'] = 'Name';
$txt['nl_add_confirmed'] = 'They\'ve already agreed to receive the newsletter';
$txt['nl_consent_note'] = 'How did they agree?';
$txt['nl_consent_note_ph'] = 'e.g. Signed up at our meet-up, May 2026';
$txt['nl_add_desc'] = 'Without the tick, they\'ll be sent a confirmation email first.';
$txt['nl_col_source'] = 'Source';
$txt['nl_col_added'] = 'Added';
$txt['nl_col_engagement'] = 'Engagement';
$txt['nl_eng_clicked'] = 'Clicked %1$s';
$txt['nl_eng_opened'] = 'Opened %1$s';
$txt['nl_eng_none_n'] = 'No opens in %1$d emails';
$txt['nl_no_subscribers'] = 'No subscribers found.';
$txt['nl_bulk_choose'] = 'With selected…';
$txt['nl_bulk_add_list'] = 'Add to list';
$txt['nl_bulk_remove_list'] = 'Remove from list';
$txt['nl_bulk_activate'] = 'Mark as subscribed';
$txt['nl_bulk_confirm'] = 'Resend confirmation email';
$txt['nl_bulk_unsubscribe'] = 'Unsubscribe';
$txt['nl_bulk_suppress'] = 'Suppress (never email)';
$txt['nl_bulk_delete'] = 'Delete';
$txt['nl_bulk_erase'] = 'Delete and forget (GDPR)';
$txt['nl_bulk_list'] = 'List…';
$txt['nl_confirm_bulk'] = 'Apply this to all selected subscribers?';
$txt['nl_on_suppression'] = 'On the suppression list: %1$s. Setting them to Subscribed removes them from it.';
$txt['nl_confirmed_at'] = 'Confirmed %1$s';
$txt['nl_consent'] = 'Consent record';
$txt['nl_bounces'] = 'Soft bounces';
$txt['nl_history'] = 'Emails';
$txt['nl_no_history'] = 'Nothing sent to them yet.';
$txt['nl_due_at'] = 'Due %1$s';

// Import
$txt['nl_import_desc'] = 'Upload a CSV file or paste addresses. A header row with "email" and "name" columns is used if present; otherwise each line can be an address, "address,name" or "Name &lt;address&gt;". Duplicates, bounced and suppressed addresses are skipped.';
$txt['nl_import_file'] = 'CSV file';
$txt['nl_import_paste'] = 'Or paste';
$txt['nl_import_paste_desc'] = 'Up to 50,000 rows at a time.';
$txt['nl_import_lists'] = 'Add them to';
$txt['nl_import_consent'] = 'Consent';
$txt['nl_import_mode_confirm'] = 'Send each new address a confirmation email (safest)';
$txt['nl_import_mode_consented'] = 'They\'ve already agreed; subscribe them straight away';
$txt['nl_import_consent_desc'] = 'If you choose the second option, describe how they agreed; it\'s kept with each subscriber.';
$txt['nl_import_go'] = 'Import';
$txt['nl_consent_import'] = 'Imported by staff: %1$s';
$txt['nl_consent_form'] = 'Signed up using the "%1$s" form';
$txt['nl_consent_profile'] = 'Chose to receive newsletters in their forum profile';

// Lists
$txt['nl_col_subscribers'] = 'Subscribers';
$txt['nl_col_visibility'] = 'Shown to subscribers';
$txt['nl_no_lists'] = 'No lists yet.';
$txt['nl_edit_list'] = 'Edit list';
$txt['nl_new_list'] = 'New list';
$txt['nl_list_public'] = 'Public: subscribers can see and choose it in their preferences';
$txt['nl_list_double'] = 'Always ask new sign-ups to confirm by email';
$txt['nl_double_short'] = 'Confirm';
$txt['nl_lists_note'] = 'Lists are topics people choose, like "Monthly news" or "Events". Forum members can also be emailed without joining a list, using the member filters in each campaign.';
$txt['nl_confirm_delete_list'] = 'Delete this list? Subscribers stay, but are taken off it.';

// Forms
$txt['nl_forms_desc'] = 'Sign-up forms can go on the board index, in the archive, on their own page, or on any other website.';
$txt['nl_col_signups'] = 'Sign-ups';
$txt['nl_no_forms'] = 'No sign-up forms yet.';
$txt['nl_form_no_lists'] = 'no lists';
$txt['nl_form_title'] = 'Heading';
$txt['nl_form_title_default'] = 'Get our newsletter';
$txt['nl_form_intro'] = 'Introduction';
$txt['nl_form_lists'] = 'Subscribes people to';
$txt['nl_form_let_choose'] = 'Let people choose which of these lists they want';
$txt['nl_form_fields'] = 'Fields';
$txt['nl_form_ask_name'] = 'Ask for their name';
$txt['nl_form_consent'] = 'Consent checkbox';
$txt['nl_form_consent_desc'] = 'Leave empty for no checkbox. The wording is saved with each sign-up.';
$txt['nl_form_consent_default'] = 'Yes, I\'d like to receive the newsletter. I can unsubscribe at any time.';
$txt['nl_form_button'] = 'Button text';
$txt['nl_form_button_default'] = 'Subscribe';
$txt['nl_form_double'] = 'Confirm by email (double opt-in)';
$txt['nl_form_double_default'] = 'Use the forum default';
$txt['nl_form_success'] = 'Thank-you message';
$txt['nl_form_redirect'] = 'Or send them to this page';
$txt['nl_form_enabled'] = 'Accepting sign-ups';
$txt['nl_form_share'] = 'Use this form';
$txt['nl_form_link'] = 'Link to the form';
$txt['nl_form_iframe'] = 'Embed on another website (recommended)';
$txt['nl_form_html'] = 'Or paste plain HTML';
$txt['nl_form_html_note'] = 'The plain HTML version uses your own site\'s styles and opens the result in a new tab. It has the honeypot but not the timing check, so if you get bot sign-ups, use the embed instead or turn off "Allow forms without a time token" in Settings.';
$txt['nl_form_missing'] = 'This sign-up form isn\'t available.';
$txt['nl_form_thanks_title'] = 'Thank you';
$txt['nl_form_error_title'] = 'Something\'s not right';
$txt['nl_form_back'] = 'Go back';
$txt['nl_form_pending'] = 'Nearly there: check your inbox and click the link to confirm.';
$txt['nl_form_done'] = 'You\'re subscribed. Thank you!';
$txt['nl_form_err_method'] = 'Please use the form.';
$txt['nl_form_err_expired'] = 'The form expired. Please reload the page and try again.';
$txt['nl_form_err_consent'] = 'Please tick the box to agree.';
$txt['nl_form_err_email'] = 'Please enter a valid email address.';
$txt['nl_form_err_rate'] = 'Too many sign-ups from here. Please try again later.';
$txt['nl_form_err_lists'] = 'Please choose at least one list.';

// Templates
$txt['nl_templates_desc'] = 'Designs wrap every newsletter. The built-in ones are responsive and use your accent colour and logo.';
$txt['nl_new_template'] = 'New design';
$txt['nl_tpl_copy'] = 'Copy and edit';
$txt['nl_tpl_classic'] = 'Classic';
$txt['nl_tpl_bold'] = 'Bold header';
$txt['nl_tpl_minimal'] = 'Minimal';
$txt['nl_tpl_plain'] = 'Plain (personal letter)';
$txt['nl_tpl_help'] = 'Full HTML email. Must contain {content}. Can use {subject}, {preheader}, {logo}, {accent}, {forum_name}, {forum_url}, {footer} and the usual merge tags. If {footer} is missing, it\'s added at the end so every email keeps its unsubscribe link.';
$txt['nl_sample_subject'] = 'This month on the forum';
$txt['nl_sample_preheader'] = 'New boards, a photo contest and a big thank-you.';
$txt['nl_sample_body'] = '<p>Hi {first_name},</p><p>Here\'s what\'s been happening. This is sample text so you can see how the design looks with a few paragraphs, a <a href="https://example.com">link</a> and a list:</p><ul><li>Two new boards</li><li>A photo contest, ending Friday</li><li>Thank you to our moderators</li></ul><p>See you there!</p>';

// Suppression
$txt['nl_no_suppressed'] = 'Nobody is on the suppression list.';
$txt['nl_erased_hash'] = 'address forgotten';
$txt['nl_confirm_unsuppress'] = 'Allow email to this address again?';
$txt['nl_suppress_add'] = 'Add addresses';
$txt['nl_suppress_desc'] = 'Suppressed addresses are never emailed and can\'t be re-added by imports or forms. Use "Hard bounce" to record bounces your mail provider reported.';
$txt['nl_bounce_webhook'] = 'Automatic bounce handling';
$txt['nl_bounce_webhook_desc'] = 'Give this address to your mail provider as a webhook for bounces and complaints. Hard bounces and complaints are suppressed straight away; soft bounces after the limit in Settings.';
$txt['nl_bounce_providers'] = 'Understands Amazon SES (via SNS), Mailgun, Postmark, SendGrid and Brevo, plus a simple format: {"email": "…", "type": "hard"|"soft"|"complaint"}.';

// Integrations
$txt['nl_integrations_desc'] = 'Newsletter Studio works on its own, and adds extras when other BoredSkull mods are installed. Untick one to ignore it.';
$txt['nl_col_mod'] = 'Mod';
$txt['nl_col_adds'] = 'What it adds';
$txt['nl_col_detected'] = 'Found';
$txt['nl_col_use'] = 'Use';
$txt['nl_int_clubs'] = 'Clubs';
$txt['nl_int_clubs_desc'] = 'Send to the members of chosen clubs.';
$txt['nl_int_trust'] = 'Trust Levels';
$txt['nl_int_trust_desc'] = 'Send only to members at or above a trust level.';
$txt['nl_int_gallery'] = 'Media Gallery';
$txt['nl_int_gallery_desc'] = 'A {block:gallery} content block with the latest public uploads.';
$txt['nl_int_qa'] = 'Questions &amp; Answers';
$txt['nl_int_qa_desc'] = 'A {block:questions} block with open and popular questions.';
$txt['nl_int_digest'] = 'Community Digest';
$txt['nl_int_digest_desc'] = 'A "Latest newsletter" section in members\' digests.';
$txt['nl_int_ai'] = 'AI Assistant';
$txt['nl_int_ai_desc'] = 'Subject line and preview text ideas, first drafts and polishing in the editor.';
$txt['nl_int_activity'] = 'Activity Stream';
$txt['nl_int_activity_desc'] = 'Posts each public newsletter to the stream when it finishes sending (if your build offers ActivityStream::publish).';
$txt['nl_integrations_hooks'] = 'For developers: integrate_newsletter_blocks (&amp;$blocks) adds content blocks, and integrate_newsletter_sent ($campaign) runs when a campaign finishes.';
$txt['nl_digest_section'] = 'Latest newsletter';

// Settings
$txt['nl_enabled'] = 'Turn on Newsletter Studio';
$txt['nl_set_sender'] = 'Sender and look';
$txt['nl_from_name'] = 'From name<div class="smalltext">Leave empty to use the forum name. The address is the forum\'s webmaster email.</div>';
$txt['nl_reply_to'] = 'Reply-to address';
$txt['nl_postal_address'] = 'Postal address for the footer<div class="smalltext">Required for marketing email in many countries (for example CAN-SPAM in the US).</div>';
$txt['nl_logo_url'] = 'Logo image address (https)';
$txt['nl_accent'] = 'Accent colour';
$txt['nl_default_template'] = 'Default design';
$txt['nl_name_fallback'] = 'Word used when a name is unknown<div class="smalltext">As in "Hi there".</div>';
$txt['nl_set_delivery'] = 'Delivery';
$txt['nl_batch_size'] = 'Emails per run<div class="smalltext">The task runs every five minutes.</div>';
$txt['nl_per_run'] = 'per run';
$txt['nl_hourly_cap'] = 'Most emails per hour';
$txt['nl_daily_cap'] = 'Most emails per day';
$txt['nl_zero_unlimited'] = '0 = no limit';
$txt['nl_zero_forever'] = '0 = keep for ever';
$txt['nl_use_queue'] = 'Pass newsletters through SMF\'s own mail queue<div class="smalltext">Usually off: Newsletter Studio already sends in batches.</div>';
$txt['nl_set_subs'] = 'Subscribers';
$txt['nl_double_optin'] = 'Ask new sign-ups to confirm by email (double opt-in)';
$txt['nl_signup_rate'] = 'Most sign-ups from one visitor';
$txt['nl_per_hour_ip'] = 'per hour (0 = no limit)';
$txt['nl_allow_embed'] = 'Allow sign-up forms to be embedded on other websites';
$txt['nl_allow_tokenless'] = 'Allow forms without a time token (plain HTML embeds)';
$txt['nl_soft_bounce_limit'] = 'Soft bounces before an address is suppressed';
$txt['nl_unengaged_after'] = 'Count someone as unengaged after this many emails with no opens or clicks';
$txt['nl_announce_missing_default'] = 'Treat members who never set SMF\'s newsletter preference as opted in<div class="smalltext">Used only if the forum has no default for that preference.</div>';
$txt['nl_set_privacy'] = 'Tracking and privacy';
$txt['nl_track_opens'] = 'Track opens in new campaigns';
$txt['nl_track_clicks'] = 'Track clicks in new campaigns';
$txt['nl_store_ip'] = 'IP addresses for opens, clicks and sign-ups';
$txt['nl_ip_none'] = 'Don\'t store';
$txt['nl_ip_anon'] = 'Store anonymised (recommended)';
$txt['nl_ip_full'] = 'Store in full';
$txt['nl_ignore_open_secs'] = 'Ignore opens this soon after sending<div class="smalltext">Some mail services open every message on arrival; a few seconds filters them out.</div>';
$txt['nl_retention_days'] = 'Keep open and click history for';
$txt['nl_set_display'] = 'On the forum';
$txt['nl_archive_enabled'] = 'Public newsletter archive at ?action=newsletters';
$txt['nl_archive_guests'] = 'Guests can see the archive';
$txt['nl_menu_button'] = 'Add a "Newsletters" button to the main menu';
$txt['nl_archive_form'] = 'Sign-up form beside the archive';
$txt['nl_profile_area'] = 'Newsletters';
$txt['nl_boardindex_box'] = 'Show a sign-up box below the board index';
$txt['nl_boardindex_form'] = 'Form in that box';
$txt['nl_boardindex_who'] = 'Show the box to';
$txt['nl_who_guests'] = 'Guests only';
$txt['nl_who_unsubscribed'] = 'Guests and members who aren\'t subscribed';
$txt['nl_settings_help'] = '<strong>Bounce webhook:</strong> <code>%1$s</code> (<a href="%2$s">make a new key</a>). <strong>Reliable sending:</strong> SMF runs scheduled tasks when people visit. On a quiet forum, add a server cron job that runs SMF\'s <code>cron.php</code> every five minutes with the forum\'s PHP CLI (for example <code>php /path/to/forum/cron.php</code>).';

// Footer and confirmation emails
$txt['nl_footer_why'] = 'You\'re receiving this because you subscribed to news from %1$s.';
$txt['nl_footer_web'] = 'View in browser';
$txt['nl_footer_prefs'] = 'Update preferences';
$txt['nl_footer_unsub'] = 'Unsubscribe';
$txt['nl_confirm_lists_body'] = 'Confirm that you want to add these newsletter lists to your subscriptions: %1$s.';
$txt['nl_confirm_mail_subject'] = 'Please confirm your subscription to %1$s';
$txt['nl_confirm_mail_heading'] = 'One click to confirm';
$txt['nl_confirm_mail_body'] = 'Thanks for signing up. Please confirm your email address so we know it\'s really you.';
$txt['nl_confirm_mail_button'] = 'Yes, subscribe me';
$txt['nl_confirm_mail_ignore'] = 'If you didn\'t ask for this, ignore this email and you won\'t hear from us.';

// Public pages
$txt['nl_page_footer'] = 'Newsletter for %1$s';
$txt['nl_page_notfound_title'] = 'Not found';
$txt['nl_page_notfound'] = 'That page doesn\'t exist.';
$txt['nl_page_disabled'] = 'Newsletters are switched off on this forum at the moment.';
$txt['nl_page_badlink_title'] = 'This link doesn\'t work';
$txt['nl_page_badlink'] = 'The link may be incomplete or out of date. Try the link from a more recent email.';
$txt['nl_unsub_title'] = 'Unsubscribe';
$txt['nl_unsub_confirm'] = 'Stop all newsletters to <strong>%1$s</strong>?';
$txt['nl_unsub_button'] = 'Unsubscribe';
$txt['nl_unsub_manage_instead'] = 'Choose what I get instead';
$txt['nl_unsub_done_title'] = 'You\'re unsubscribed';
$txt['nl_unsub_done'] = '<strong>%1$s</strong> won\'t get any more newsletters.';
$txt['nl_unsub_changed_mind'] = 'Clicked by mistake?';
$txt['nl_unsub_already'] = '<strong>%1$s</strong> is already unsubscribed.';
$txt['nl_resubscribe'] = 'Resubscribe';
$txt['nl_resub_title'] = 'Welcome back';
$txt['nl_resub_done'] = 'You\'re subscribed again.';
$txt['nl_confirm_title'] = 'Subscription';
$txt['nl_confirm_done'] = 'Thanks! <strong>%1$s</strong> is confirmed.';
$txt['nl_confirm_failed'] = 'This confirmation link has expired or the address was removed. Please sign up again.';
$txt['nl_prefs_title'] = 'Your newsletter preferences';
$txt['nl_prefs_for'] = 'For %1$s';
$txt['nl_prefs_lists'] = 'What would you like to receive?';
$txt['nl_prefs_save'] = 'Save preferences';
$txt['nl_prefs_saved'] = 'Saved.';
$txt['nl_prefs_unsub_all'] = 'Unsubscribe from everything';
$txt['nl_prefs_unsub_all_done'] = 'You\'re unsubscribed from everything. Tick a list and save to come back.';
$txt['nl_prefs_status_0'] = 'This address hasn\'t been confirmed yet. Check your inbox for the confirmation email.';
$txt['nl_prefs_status_1'] = '';
$txt['nl_prefs_status_2'] = 'You\'re currently unsubscribed. Tick what you\'d like and save to subscribe again.';
$txt['nl_prefs_status_3'] = 'Email to this address has been bouncing, so we\'ve stopped sending. Contact the forum team if that\'s wrong.';
$txt['nl_prefs_status_4'] = 'This address marked a newsletter as spam, so we\'ve stopped sending. Contact the forum team to change that.';
$txt['nl_prefs_member_note'] = 'This address belongs to a forum account. Members can also change this in their profile.';
$txt['nl_prefs_consent_log'] = 'Chose to subscribe in the preference centre';
$txt['nl_prefs_privacy'] = 'Your data';
$txt['nl_prefs_privacy_desc'] = 'Download what we hold about this subscription, or delete it. Deleting doesn\'t affect a forum account.';
$txt['nl_prefs_export'] = 'Download my data';
$txt['nl_prefs_erase_confirm'] = 'I understand this deletes my subscription and history for good';
$txt['nl_prefs_erase'] = 'Delete my data';
$txt['nl_prefs_erase_tick'] = 'Tick the box to confirm.';
$txt['nl_prefs_erased_title'] = 'Deleted';
$txt['nl_prefs_erased'] = 'Your subscription and history have been deleted, and you won\'t be emailed again.';

// Archive and profile
$txt['nl_archive_title'] = 'Newsletters';
$txt['nl_archive_desc'] = 'Past newsletters from the forum.';
$txt['nl_archive_empty'] = 'No newsletters have been published yet.';
$txt['nl_archive_all'] = 'All newsletters';
$txt['nl_err_archive_off'] = 'The newsletter archive isn\'t available.';
$txt['nl_err_not_found'] = 'That newsletter item couldn\'t be found.';
$txt['nl_err_no_email'] = 'This account has no usable email address.';
$txt['nl_err_session'] = 'Your session timed out. Please reload the page.';
$txt['nl_err_ai_off'] = 'The AI Assistant isn\'t available.';
$txt['nl_err_ai_failed'] = 'The AI didn\'t return anything usable. Try again.';
$txt['nl_profile_intro'] = 'Newsletters go to <strong>%1$s</strong>, the address on this account.';
$txt['nl_profile_receive'] = 'Send me newsletters';
$txt['nl_profile_bounced'] = 'Email to this address has been bouncing or was marked as spam, so newsletters are paused. Update the address in Account Settings, or contact the forum team.';
$txt['nl_profile_more'] = 'You can also manage this, download or delete your newsletter data in the <a href="%1$s">preference centre</a>.';
$txt['nl_profile_saved'] = 'Your newsletter choices are saved.';
$txt['nl_profile_blocked'] = 'Saved, but this address can\'t receive newsletters right now (it bounced or was suppressed).';

// Added for the 1.0.0 release
$txt['nl_merge_fallback_hint'] = 'Tip: give a name tag its own fallback, e.g. {first_name|friend}.';
$txt['nl_import_automations'] = 'Start "when someone subscribes" automations for the people imported (usually off for existing contacts)';
$txt['nl_confirm_press'] = 'Press the button to confirm <strong>%1$s</strong>.';
$txt['nl_consent_lists_confirmed'] = 'Confirmed by email link for: %1$s';
$txt['nl_why_title'] = 'Would you tell us why? (optional)';
$txt['nl_why_too_many'] = 'Too many emails';
$txt['nl_why_not_relevant'] = 'Not interested in the content';
$txt['nl_why_never_signed'] = 'I never signed up';
$txt['nl_why_other'] = 'Another reason';
$txt['nl_why_none'] = 'No reason given';
$txt['nl_why_send'] = 'Send';
$txt['nl_why_thanks'] = 'Thanks, that helps us improve.';
$txt['nl_why_report'] = 'Why people unsubscribed';
$txt['nl_unsub_survey'] = 'Ask people why they unsubscribed<div class="smalltext">An optional question after unsubscribing; the answers appear in each campaign\'s report.</div>';
$txt['nl_notify_finished'] = 'Email the author when a newsletter finishes sending<div class="smalltext">A short summary with a link to the report.</div>';
$txt['nl_finished_mail_subject'] = 'Newsletter sent: %1$s';
$txt['nl_finished_mail_body'] = 'Hello %1$s,

Your newsletter "%2$s" has finished sending.

Delivered: %3$s
Failed: %4$s
Opened so far: %5$s%%
Clicked so far: %6$s%%

Full report: %7$s';
$txt['nl_resend_btn'] = 'Resend to non-openers (%1$s)';
$txt['nl_resend_desc'] = 'Make a new draft that goes only to people who received this newsletter and neither opened nor clicked it.';
$txt['nl_resend_name'] = 'Resend: %1$s';
$txt['nl_flash_resend'] = 'A resend draft was created. Consider a new subject line, then send it when you\'re ready.';
$txt['nl_aud_resend'] = 'People who received <a href="%1$s">%2$s</a> and haven\'t opened or clicked it. Anyone who has unsubscribed or bounced since is left out.';
$txt['nl_chk_resend_no_opens'] = 'The original had open tracking off, so everyone who didn\'t click counts as a non-opener.';
$txt['nl_chk_resend_soon'] = 'The original finished less than a day ago; many people open newsletters a day or two later.';
