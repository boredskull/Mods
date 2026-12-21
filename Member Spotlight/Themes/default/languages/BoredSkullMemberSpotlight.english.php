<?php
if (!defined('SMF')) die('No direct access');

// General
$txt['bsms_spotlight'] = 'Member Spotlight';
$txt['bsms_admin_desc'] = 'Choose a featured member or configure automatic rotation.';
$txt['bsms_member_of_week'] = 'Member of the Week';
$txt['bsms_member_of_month'] = 'Member of the Month';

// Period labels. %1$d = week number, %2$d = year; month label: %1$s = month name, %2$d = year.
$txt['bsms_week_label'] = 'Week %1$d';
$txt['bsms_week_year_label'] = 'Week %1$d, %2$d';
$txt['bsms_month_label'] = '%1$s %2$d';

// Selection methods (shown in profile history)
$txt['bsms_method_manual'] = 'Chosen by staff';
$txt['bsms_method_activity'] = 'Automatic';

// Featured card
$txt['bsms_community_recognition'] = 'Community recognition';
$txt['bsms_why_chosen'] = 'Why they were chosen';
$txt['bsms_meet_featured'] = 'Meet our featured members →';

// Admin page
$txt['bsms_admin_intro'] = 'Celebrate the members who make your community special. Weekly and monthly awards can feature different members and include a public recognition message.';
$txt['bsms_none_selected'] = 'No member selected for this period.';
$txt['bsms_award_settings'] = 'Award settings';
$txt['bsms_enable'] = 'Enable Member Spotlight';
$txt['bsms_show_on_index'] = 'Display both awards on the board index';
$txt['bsms_enable_award'] = 'Enable this award';
$txt['bsms_selection_method'] = 'Selection method';
$txt['bsms_mode_manual'] = 'Administrator chooses';
$txt['bsms_mode_activity'] = 'Automatic (recent approved posts)';
$txt['bsms_maintenance_note'] = 'Automatic selections run during SMF daily maintenance. Members can receive both awards.';
$txt['bsms_save_settings'] = 'Save award settings';
$txt['bsms_feature_member'] = 'Feature a member';
$txt['bsms_award'] = 'Award';
$txt['bsms_member_input'] = 'Username, display name or member ID';
$txt['bsms_member_placeholder'] = 'Exact username or member ID';
$txt['bsms_eligible_note'] = 'Only eligible, active members are available. Use an ID if display names are duplicated.';
$txt['bsms_reason_label'] = 'Why does this member deserve recognition?';
$txt['bsms_optional'] = '(optional)';
$txt['bsms_reason_placeholder'] = 'For always welcoming new members and contributing thoughtful discussions...';
$txt['bsms_reason_public_note'] = 'This message is visible to everyone. Avoid private or sensitive information.';
$txt['bsms_trust_integration'] = 'Trust Levels integration';
$txt['bsms_trust_boost_label'] = 'Give a one-level Trust Levels promotion when featuring this member';
$txt['bsms_trust_boost_note'] = 'Optional staff action. Existing locked levels are protected. Promotions are recorded and held at their new level; higher manual-only levels are not bypassed.';
$txt['bsms_feature_submit'] = 'Feature selected member';
$txt['bsms_edit_reason'] = 'Edit a recognition message';
$txt['bsms_new_reason'] = 'New public message';
$txt['bsms_update_reason'] = 'Update recognition message';

// Admin notices
$txt['bsms_notice_no_changes'] = 'No changes were made.';
$txt['bsms_notice_settings_saved'] = 'Award settings saved.';
$txt['bsms_notice_select_failed'] = 'Member not selected. Use an exact username, unique display name or member ID; the member must be eligible.';
$txt['bsms_notice_selected_weekly'] = 'Member of the Week selected and recognition message saved.';
$txt['bsms_notice_selected_monthly'] = 'Member of the Month selected and recognition message saved.';
$txt['bsms_notice_reason_needs_member'] = 'Select a member for this award before updating the recognition message.';
$txt['bsms_notice_reason_updated'] = 'Recognition message updated.';

// Trust Levels results
$txt['bsms_trust_unavailable'] = 'Trust Levels is unavailable or the member is ineligible.';
$txt['bsms_trust_load_failed'] = 'Trust Levels could not be loaded.';
$txt['bsms_trust_already'] = 'Trust reward already given for this member and period.';
$txt['bsms_trust_no_level'] = 'Member has no calculated Trust Level yet. Recalculate in Trust Levels first.';
$txt['bsms_trust_locked'] = 'Trust Level is staff-locked; no change made.';
$txt['bsms_trust_top'] = 'Member already has the highest Trust Level.';
$txt['bsms_trust_manual_next'] = 'Next level requires an explicit staff promotion in Trust Levels.';
$txt['bsms_trust_log_reason'] = 'Member Spotlight: %1$s';
$txt['bsms_trust_failed'] = 'Trust reward could not be completed; check the error log.';
$txt['bsms_trust_promoted'] = 'Trust Level promoted by one and staff-locked to preserve the award.';

// Profile
$txt['bsms_not_featured'] = 'This member has not been featured yet.';
$txt['bsms_optout_notice'] = 'Opting out prevents future selection and removes you from the current public spotlight. Historical recognition remains visible on your profile.';
$txt['bsms_optout_label'] = 'Do not feature me in Member Spotlight';
$txt['bsms_save_preference'] = 'Save preference';

// Public page
$txt['bsms_none_featured'] = 'No members have been featured for the current periods yet.';

// Error log
$txt['bsms_err_scoring'] = 'Member Spotlight candidate scoring callback failed: %1$s';
$txt['bsms_err_selection'] = 'Member Spotlight selection failed: %1$s';
$txt['bsms_err_callback'] = 'Member Spotlight optional callback failed: %1$s';
$txt['bsms_err_trust'] = 'Member Spotlight trust reward failed: %1$s';
$txt['bsms_err_concurrent'] = 'Concurrent selection changed the period';
$txt['bsms_err_audit'] = 'Could not write selection audit';

// Credits
$txt['bsms_credits'] = 'Member Spotlight %s by <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';
