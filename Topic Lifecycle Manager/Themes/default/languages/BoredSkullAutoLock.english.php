<?php
/** BoredSkull Topic Lifecycle Manager - English language strings. ISC License. */
if (!defined('SMF')) {
    die('No direct access');
}

// Menu and tabs
$txt['bsal_title'] = 'Topic Lifecycle';
$txt['bsal_tab_dashboard'] = 'Dashboard';
$txt['bsal_tab_settings'] = 'Settings';
$txt['bsal_admin_desc'] = 'Automatically lock (and optionally archive) topics that have had no new posts for a set number of days.';
$txt['bsal_dashboard_desc'] = 'See what the lifecycle rules will do next, act on due topics straight away, and undo recent actions.';
$txt['bsal_settings_desc'] = 'Choose the mode, which boards are monitored, how long topics may stay inactive and what is exempt.';
$txt['bsal_credits'] = 'Topic Lifecycle Manager %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';

// Status
$txt['bsal_mode'] = 'Mode';
$txt['bsal_mode_off'] = 'Off';
$txt['bsal_mode_dry'] = 'Dry run';
$txt['bsal_mode_live'] = 'Live';
$txt['bsal_mode_off_desc'] = 'Nothing happens automatically. The dashboard still shows a preview.';
$txt['bsal_mode_dry_desc'] = 'Preview only. The dashboard shows what would happen, but daily maintenance changes nothing. Recommended while you set things up.';
$txt['bsal_mode_live_desc'] = 'Daily maintenance locks (and archives) due topics automatically. Switch on only after checking the dashboard preview.';
$txt['bsal_stat_due'] = 'Due now';
$txt['bsal_stat_soon'] = 'Due soon';
$txt['bsal_stat_boards'] = 'Boards monitored';
$txt['bsal_stat_history'] = 'Actions recorded';

// How it works
$txt['bsal_howto_title'] = 'How it works';
$txt['bsal_howto_1'] = '<strong>Pick boards</strong> on the <a href="%s">Settings</a> tab. Only ticked boards are checked.';
$txt['bsal_howto_2'] = '<strong>Set the inactivity limit</strong> (days since the last post). Each board can override it and can optionally move locked topics to an archive board.';
$txt['bsal_howto_3'] = '<strong>Check the preview</strong> below. "Due now" topics are locked on the next daily maintenance run; "Due soon" topics fall inside your warning window.';
$txt['bsal_howto_4'] = '<strong>Switch to Live</strong> when you are happy. You can also tick due topics and apply them straight away, in any mode.';
$txt['bsal_howto_5'] = '<strong>Changed your mind?</strong> Use "Recent actions" to unlock a topic or move an archived topic back. Nothing is ever deleted.';

// Dashboard sections
$txt['bsal_due_title'] = 'Due now';
$txt['bsal_due_desc'] = 'These topics have passed their inactivity limit. They will be handled on the next daily maintenance run when the mode is Live, or you can tick them and apply now.';
$txt['bsal_due_empty'] = 'No topics are due. Either everything is active, or no boards are monitored yet.';
$txt['bsal_soon_title'] = 'Due soon';
$txt['bsal_soon_desc'] = 'Topics inside the warning window (%d days). Nothing happens to these yet; a new post resets their timer.';
$txt['bsal_soon_empty'] = 'No topics are approaching their limit.';
$txt['bsal_soon_off'] = 'The warning window is set to 0 days, so upcoming topics are not shown. Change it on the Settings tab.';
$txt['bsal_history_title'] = 'Recent actions';
$txt['bsal_history_desc'] = 'Tick a topic and choose Unlock or Restore. Only the latest action for each topic can be undone, and only if nobody has posted in or moved the topic since.';
$txt['bsal_history_empty'] = 'No actions have been recorded yet. In Dry run or Off mode nothing is changed automatically, so this list stays empty until a topic is locked (automatically in Live mode, or with "Apply to selected now" above).';
$txt['bsal_history_limited'] = 'Showing the latest %1$d of %2$d recorded actions.';

// Columns
$txt['bsal_col_topic'] = 'Topic';
$txt['bsal_col_board'] = 'Board';
$txt['bsal_col_action'] = 'What will happen';
$txt['bsal_col_last_post'] = 'Last post';
$txt['bsal_col_due'] = 'Due';
$txt['bsal_col_done'] = 'Action';
$txt['bsal_col_date'] = 'Date';
$txt['bsal_col_undo'] = 'Can be undone?';
$txt['bsal_select_all'] = 'Select all';

// Action labels
$txt['bsal_act_lock'] = 'Lock';
$txt['bsal_act_archive'] = 'Lock and move to %s';
$txt['bsal_hist_lock'] = 'Locked';
$txt['bsal_hist_archive'] = 'Moved to archive';
$txt['bsal_hist_unlock'] = 'Unlocked';
$txt['bsal_hist_restore'] = 'Restored to original board';
$txt['bsal_overdue'] = '%d day(s) overdue';
$txt['bsal_due_today'] = 'today';
$txt['bsal_in_days'] = 'in %d day(s)';

// Undo notes
$txt['bsal_can_unlock'] = 'Yes - unlock';
$txt['bsal_can_restore'] = 'Yes - restore';
$txt['bsal_note_deleted'] = 'No - topic deleted';
$txt['bsal_note_already_unlocked'] = 'No - already unlocked';
$txt['bsal_note_changed'] = 'No - topic has changed since';
$txt['bsal_note_unlocked'] = 'No - nothing to undo';
$txt['bsal_note_older'] = 'Older entry';

// Buttons and results
$txt['bsal_btn_run'] = 'Apply to selected now';
$txt['bsal_btn_unlock'] = 'Unlock selected';
$txt['bsal_btn_restore'] = 'Restore selected';
$txt['bsal_btn_restore_hint'] = 'Restore moves an archived topic back to its original board but leaves it locked; unlock it afterwards if needed.';
$txt['bsal_confirm_run'] = 'Lock (and archive, where set) the selected topics now?';
$txt['bsal_done_run'] = '%d topic(s) processed.';
$txt['bsal_done_unlock'] = '%d topic(s) unlocked.';
$txt['bsal_done_restore'] = '%d topic(s) restored to their original board.';
$txt['bsal_none_selected'] = 'Nothing was selected. Tick at least one topic first.';

// Configuration checks
$txt['bsal_issue_title'] = 'Check your settings';
$txt['bsal_issue_no_boards'] = 'No boards are monitored, so nothing will ever be locked. Tick some boards on the <a href="%s">Settings</a> tab.';
$txt['bsal_issue_rules_invalid'] = 'The saved board rules could not be read. Open the <a href="%s">Settings</a> tab and save again.';
$txt['bsal_issue_board_skipped'] = '"%1$s" is monitored but will be skipped: %2$s';
$txt['bsal_issue_board_gone'] = 'it no longer exists';
$txt['bsal_issue_board_redirect'] = 'it is a redirect board';
$txt['bsal_issue_board_recycle'] = 'it is the recycle bin';
$txt['bsal_issue_archive'] = '"%1$s" is skipped because its archive board is not usable: %2$s';

// Settings page
$txt['bsal_set_mode_title'] = 'Mode';
$txt['bsal_set_mode_help'] = 'Start in Dry run, check the Dashboard, then switch to Live.';
$txt['bsal_set_rules_title'] = 'Default rule';
$txt['bsal_days'] = 'Lock topics after this many days without a post';
$txt['bsal_days_desc'] = 'Used by every monitored board unless it has its own value below. 1 to 36500. Maintenance runs once a day, so topics are handled on the first run after this point.';
$txt['bsal_skip_sticky'] = 'Never lock sticky topics';
$txt['bsal_skip_sticky_desc'] = 'Recommended. Sticky topics are left alone.';
$txt['bsal_warning_days'] = 'Warning window (days)';
$txt['bsal_warning_days_desc'] = 'Show topics on the Dashboard this many days before they are due. 0 hides them. Members are not notified.';
$txt['bsal_set_boards_title'] = 'Boards';
$txt['bsal_set_boards_help'] = 'Tick "Monitor" for each board that should be checked. Leave "Days" empty to use the default. "Archive to" moves topics to another board after locking them. That board must not be monitored itself and must have the same "who can see it" settings as the original, so nobody gains or loses access.';
$txt['bsal_col_monitor'] = 'Monitor';
$txt['bsal_col_days'] = 'Days';
$txt['bsal_col_archive'] = 'Archive to';
$txt['bsal_days_default'] = 'Default (%d)';
$txt['bsal_archive_none'] = 'Don\'t move';
$txt['bsal_redirect_board'] = 'redirect board';
$txt['bsal_recycle_board'] = 'recycle bin';
$txt['bsal_set_exempt_title'] = 'Exemptions';
$txt['bsal_exempt_topics'] = 'Never touch these topics';
$txt['bsal_exempt_topics_desc'] = 'Topic IDs, separated by commas, e.g. 12, 340. The ID is the number after "topic=" in the topic\'s address.';
$txt['bsal_exempt_groups'] = 'Never touch topics started by';
$txt['bsal_exempt_groups_desc'] = 'Topics started by members of a ticked group (primary, additional or post-count group) are left alone.';
$txt['bsal_save'] = 'Save settings';
$txt['bsal_settings_saved'] = 'Settings saved.';
$txt['bsal_errors_title'] = 'Your settings were not saved:';

// Validation
$txt['bsal_err_mode'] = 'Choose a mode.';
$txt['bsal_err_days'] = 'The default number of days must be a whole number from 1 to 36500.';
$txt['bsal_err_warning'] = 'The warning window must be a whole number from 0 to 365.';
$txt['bsal_err_board_days'] = '"%s": days must be empty or a whole number from 1 to 36500.';
$txt['bsal_err_board_archive'] = '"%1$s": the archive board can\'t be used because %2$s';
$txt['bsal_err_exempt_topics'] = 'Exempt topics must be topic numbers separated by commas.';
$txt['bsal_err_archive_missing'] = 'it doesn\'t exist.';
$txt['bsal_err_archive_self'] = 'it is the same board.';
$txt['bsal_err_archive_monitored'] = 'it is monitored itself. Untick "Monitor" for the archive board.';
$txt['bsal_err_archive_recycle'] = 'it is the recycle bin.';
$txt['bsal_err_archive_redirect'] = 'it is a redirect board.';
$txt['bsal_err_archive_access'] = 'its access settings differ. Give both boards the same allowed and denied membergroups.';

// Kept for compatibility with older error references
$txt['bsal_invalid_days'] = $txt['bsal_err_days'];
$txt['bsal_invalid_rules'] = 'Invalid lifecycle rules, exemption list or warning window.';
