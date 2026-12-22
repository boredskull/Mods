<?php
if (!defined('SMF')) die('No direct access');

$txt['bstc_name'] = 'Topic Continuations';
$txt['bstc_credits'] = 'Topic Continuations %s %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';
$txt['bstc_admin_desc'] = 'Long-running topics carry on in a new part when they are full, or every day, week, month or year.';
$txt['bstc_settings_desc'] = 'Choose what happens to the old part, who posts the new one and who hears about it.';
$txt['bstc_tab_rules'] = 'Rules';
$txt['bstc_tab_settings'] = 'Settings';

// On topics
$txt['bstc_part_label'] = 'Part %d';
$txt['bstc_parts'] = 'Topic parts';
$txt['bstc_position'] = 'Part %1$d of %2$d';
$txt['bstc_first'] = 'First';
$txt['bstc_previous'] = 'Previous';
$txt['bstc_next'] = 'Next';
$txt['bstc_latest'] = 'Latest';
$txt['bstc_all_parts'] = 'All parts';
$txt['bstc_go_latest'] = 'Go to the latest part';
$txt['bstc_continued_notice'] = 'This discussion has continued in a newer topic.';
$txt['bstc_continued_link'] = 'Go to %s';
$txt['bstc_button_start'] = 'Continue in parts';
$txt['bstc_button_manage'] = 'Manage parts';
$txt['bstc_topic'] = 'Topic';
$txt['bstc_posts'] = 'Posts';
$txt['bstc_started'] = 'Started';
$txt['bstc_last_post'] = 'Last post';
$txt['bstc_open_now'] = 'Open';
$txt['bstc_no_parts'] = 'There are no parts here that you can read.';

// What new parts say
$txt['bstc_opening_second'] = 'This topic continues from [url={previous}]Part {previous_part}[/url].';
$txt['bstc_opening'] = 'This topic continues from [url={previous}]Part {previous_part}[/url]. It all began in [url={first}]Part {first_part}[/url].';
$txt['bstc_reply_body'] = 'This discussion continues in [url=%1$s]Part %2$d[/url].';
$txt['bstc_system_author'] = 'Forum Continuations';

// Rules
$txt['bstc_create_title'] = 'Set up a topic';
$txt['bstc_starting_topic'] = 'Topic';
$txt['bstc_starting_topic_help'] = 'Its number, or paste its link.';
$txt['bstc_mode'] = 'Start a new part';
$txt['bstc_mode_short'] = 'New part';
$txt['bstc_mode_count'] = 'After a number of posts';
$txt['bstc_mode_daily'] = 'Every day';
$txt['bstc_mode_weekly'] = 'Every week, on Monday';
$txt['bstc_mode_monthly'] = 'Every month';
$txt['bstc_mode_yearly'] = 'Every year';
$txt['bstc_limit'] = 'Posts in each part';
$txt['bstc_limit_help'] = 'Optional here: also start a new part early if this many posts are reached.';
$txt['bstc_pattern'] = 'Title of new parts';
$txt['bstc_pattern_default'] = '{title} - {month} {year} (Part {part})';
$txt['bstc_tokens'] = 'You can use {title} (title of the first part), {part}, {month}, {week}, {year} and {date}.';
$txt['bstc_opening_label'] = 'First message of new parts';
$txt['bstc_opening_help'] = 'Leave empty for a short message with links. BBCode is allowed, and as well as the words above you can use {previous} and {first} (links), {previous_part} and {first_part}.';
$txt['bstc_earlier'] = 'Earlier parts';
$txt['bstc_earlier_help'] = 'Optional. Numbers or links of older topics in the same series, oldest first, to include them in the navigation.';
$txt['bstc_part_number'] = 'This topic is part';
$txt['bstc_part_number_help'] = 'Raise it if the topic is already, say, part 7. Earlier parts in the box above are counted for you.';
$txt['bstc_create'] = 'Create rule';
$txt['bstc_existing'] = 'Your topics';
$txt['bstc_no_rules'] = 'Nothing is set up yet.';
$txt['bstc_part'] = 'Part';
$txt['bstc_board'] = 'Board';
$txt['bstc_state_on'] = 'On';
$txt['bstc_state_off'] = 'Off';
$txt['bstc_state_review'] = 'Needs you';
$txt['bstc_progress_count'] = '%1$s of %2$s';
$txt['bstc_progress_due'] = 'New part at the next check';
$txt['bstc_missing_topic'] = 'Topic #%d no longer exists';
$txt['bstc_processing'] = 'A new part is being made. If this stays for more than an hour, something went wrong.';
$txt['bstc_edit'] = 'Edit';
$txt['bstc_save'] = 'Save changes';
$txt['bstc_enable'] = 'Turn on';
$txt['bstc_disable'] = 'Turn off';
$txt['bstc_now'] = 'Start the next part now';
$txt['bstc_now_confirm'] = 'Start the next part now? The new topic is posted straight away.';
$txt['bstc_delete'] = 'Delete rule';
$txt['bstc_confirm_delete'] = 'Delete this rule and the links between its parts? The topics themselves stay.';
$txt['bstc_permalink'] = 'Link to the latest part';
$txt['bstc_permalink_help'] = 'This link always leads to the newest part, so it suits menus and signatures.';
$txt['bstc_run'] = 'Check now';
$txt['bstc_author_is'] = 'New parts are posted by %s.';
$txt['bstc_tz_utc'] = 'Dates are in UTC.';
$txt['bstc_tz_forum'] = 'Dates use the forum time zone.';
$txt['bstc_master_off'] = 'Topic Continuations is switched off, so no new parts will be made.';
$txt['bstc_settings_link'] = 'Open settings';
$txt['bstc_done_created'] = 'The rule was created.';
$txt['bstc_done_saved'] = 'Your changes were saved.';
$txt['bstc_done_on'] = 'The rule is on.';
$txt['bstc_done_off'] = 'The rule is off.';
$txt['bstc_done_deleted'] = 'The rule was deleted. Its topics are still there.';
$txt['bstc_done_now'] = 'The next part has been started.';
$txt['bstc_done_fixed'] = 'The rule is on again.';
$txt['bstc_done_run'] = 'Checked. New parts made: %d.';
$txt['bstc_done_run_one'] = 'Checked. One new part was made.';

// When a rule stops
$txt['bstc_fix_label'] = 'Carry on from topic';
$txt['bstc_fix_button'] = 'Carry on';
$txt['bstc_fix_help'] = 'Use the same topic once it is put right, or the number or link of another. If a new part was made but not recorded, enter that one.';
$txt['bstc_reason_missing'] = 'The latest part no longer exists.';
$txt['bstc_reason_recycled'] = 'The latest part is in the recycle bin.';
$txt['bstc_reason_moved'] = 'The latest part was moved to another board. Carry on to make new parts there.';
$txt['bstc_reason_locked'] = 'The latest part is locked.';
$txt['bstc_reason_unapproved'] = 'The latest part is waiting for approval.';
$txt['bstc_reason_poll'] = 'The latest part has a poll.';
$txt['bstc_reason_redirect'] = 'The latest part only redirects to another topic.';
$txt['bstc_reason_invalid'] = 'The schedule or the number of posts is not valid.';
$txt['bstc_reason_existing'] = 'A newer part is already recorded.';
$txt['bstc_reason_interrupted'] = 'A new part was started but may not be finished. Look in the board for it.';
$txt['bstc_reason_held'] = 'The new part was made, but it is waiting for approval or was moved.';
$txt['bstc_reason_failed'] = 'Making the new part failed. Look in the board for it, and see the forum error log.';
$txt['bstc_reason_root'] = 'The first part is missing.';
$txt['bstc_reason_unknown'] = 'Something stopped this rule. Check its latest part.';

// Problems on the forms
$txt['bstc_errors_title'] = 'Please check the following:';
$txt['bstc_error_session'] = 'Your session had run out. Nothing you typed is lost: please press the button again.';
$txt['bstc_error_topic'] = 'Topic %s wasn\'t found. Enter its number or paste its link.';
$txt['bstc_error_topic_state'] = 'Topic #%1$d can\'t be used: %2$s';
$txt['bstc_error_used'] = 'Topic #%d already belongs to another rule.';
$txt['bstc_error_mode'] = 'Choose when to start a new part.';
$txt['bstc_error_limit'] = 'Enter a number of posts from 2 to 100,000.';
$txt['bstc_error_pattern'] = 'New parts need a title.';
$txt['bstc_error_pattern_long'] = 'The title can be up to 150 characters. Emoji can take up the space of several.';
$txt['bstc_error_opening_long'] = 'The first message can be up to 5,000 characters.';
$txt['bstc_error_earlier'] = 'You can add up to 200 earlier parts.';
$txt['bstc_error_gone'] = 'That rule has changed or no longer exists.';
$txt['bstc_error_busy'] = 'This rule is making a new part. Please try again later.';
$txt['bstc_error_confirm'] = 'Please confirm that first.';
$txt['bstc_error_now'] = 'The next part couldn\'t be started. The rule below shows why.';

// Settings
$txt['bstc_enabled'] = 'Turn on Topic Continuations';
$txt['bstc_enable_desc'] = 'While this is off, no new parts are made and the links between parts are hidden.';
$txt['bstc_lock_old'] = 'Lock the old part';
$txt['bstc_carry_sticky'] = 'Keep the discussion sticky';
$txt['bstc_carry_sticky_desc'] = 'If the old part is sticky, the new one takes its place.';
$txt['bstc_link_reply'] = 'End the old part with a "continues in" reply';
$txt['bstc_link_reply_desc'] = 'Links to the new part, and puts the old one back at the top of the board for a moment.';
$txt['bstc_skip_quiet'] = 'Wait until somebody has replied';
$txt['bstc_skip_quiet_desc'] = 'A daily, weekly, monthly or yearly part stays open until it has at least one reply, so quiet topics don\'t leave a row of empty ones.';
$txt['bstc_copy_subscribers'] = 'Followers of the old part follow the new one';
$txt['bstc_copy_subscribers_desc'] = 'With the same notification preferences.';
$txt['bstc_notify'] = 'Tell followers about each new part';
$txt['bstc_notify_desc'] = 'People who follow the board, and the topic if the option above is on, are notified as they are for any new topic.';
$txt['bstc_notice_old'] = 'Show "this discussion has continued" on older parts';
$txt['bstc_notice_old_desc'] = 'Points people who arrive from a search engine to the latest part.';
$txt['bstc_poster_name'] = 'Member who posts new parts';
$txt['bstc_poster_name_desc'] = 'Leave empty to use a system name. New parts don\'t add to the member\'s post count.';
$txt['bstc_bad_poster'] = 'No active member called "%s" was found.';
$txt['bstc_forum_timezone'] = 'Use the forum time zone';
$txt['bstc_forum_timezone_desc'] = 'For schedules and the dates in titles. Otherwise UTC is used.';
$txt['bstc_max_per_run'] = 'New parts to make in one go';
$txt['bstc_batch_desc'] = 'From 1 to 20. Any others follow at the next check, an hour later.';

// Logs and scheduled task
$txt['modlog_ac_bstc_created'] = 'Automatically created continuation topic {topic}';
$txt['scheduled_task_bstc_check'] = 'Topic Continuations check';
$txt['scheduled_task_desc_bstc_check'] = 'Starts new parts for topics that are full or due.';
