<?php

/**
 * Solved Pro - English
 *
 * @package SolvedPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

// General
$txt['solvedpro_title'] = 'Solved Pro';
$txt['solvedpro_credits'] = 'Solved Pro %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';
$txt['solvedpro_menu'] = 'Solved';
$txt['solvedpro_solved'] = 'Solved';
$txt['solvedpro_solutions'] = 'Solutions';

// Topic view
$txt['solvedpro_mark_solved'] = 'Mark solved';
$txt['solvedpro_mark_unsolved'] = 'Mark unsolved';
$txt['solvedpro_mark_solution'] = 'Solution';
$txt['solvedpro_change_solution'] = 'Make solution';
$txt['solvedpro_unmark_solution'] = 'Not the solution';
$txt['solvedpro_solution_badge'] = 'Accepted solution';
$txt['solvedpro_banner_solved'] = 'This topic has been solved';
$txt['solvedpro_banner_by'] = 'Marked by %1$s &middot; %2$s';
$txt['solvedpro_banner_answer_by'] = 'Solution by %1$s';
$txt['solvedpro_jump'] = 'Jump to solution';

// Unsolved / top pages
$txt['solvedpro_unsolved_topics'] = 'Unsolved topics';
$txt['solvedpro_unsolved_count'] = '%1$s unsolved';
$txt['solvedpro_unsolved_none'] = 'Nothing waiting for an answer here. Nice work!';
$txt['solvedpro_filter_board'] = 'Board:';
$txt['solvedpro_all_boards'] = 'All Solved Pro boards';
$txt['solvedpro_filter_noreplies'] = 'No replies yet';
$txt['solvedpro_filter_go'] = 'Filter';
$txt['solvedpro_started_by'] = 'Started by %1$s, %2$s';
$txt['solvedpro_top_solvers'] = 'Top solvers';
$txt['solvedpro_top_none'] = 'No solutions have been accepted in this period yet.';
$txt['solvedpro_period_week'] = 'This week';
$txt['solvedpro_period_month'] = 'This month';
$txt['solvedpro_period_year'] = 'This year';
$txt['solvedpro_period_all'] = 'All time';

// Profile
$txt['solvedpro_profile_solutions'] = 'Accepted solutions';
$txt['solvedpro_profile_title'] = 'Solutions by %1$s';
$txt['solvedpro_profile_none'] = 'No accepted solutions yet.';
$txt['solvedpro_col_topic'] = 'Topic';
$txt['solvedpro_col_board'] = 'Board';
$txt['solvedpro_col_solved'] = 'Solved';
$txt['solvedpro_col_time'] = 'Time';
$txt['solvedpro_col_member'] = 'Member';
$txt['solvedpro_col_action'] = 'Action';

// Errors
$txt['solvedpro_disabled'] = 'Solved Pro is currently turned off.';
$txt['solvedpro_no_topic'] = 'That topic could not be found.';
$txt['solvedpro_no_permission'] = 'You are not allowed to change the solved status of this topic.';
$txt['solvedpro_bad_post'] = 'That post is not part of this topic, or is awaiting approval.';
$txt['solvedpro_no_first_post'] = 'The opening post cannot be chosen as the solution.';
$txt['solvedpro_no_own_post'] = 'You cannot choose your own reply as the solution.';
$txt['solvedpro_post_required'] = 'In this board, pick the reply that solved the topic using its "Solution" button.';

// Permissions
$txt['permissiongroup_solvedpro'] = 'Solved Pro';
$txt['permissionname_solvedpro_mark'] = 'Mark topics solved and choose solutions';
$txt['permissionhelp_solvedpro_mark'] = 'Allows marking a topic as solved, choosing the reply that solved it, and (depending on board settings) marking it unsolved again.';
$txt['permissionname_solvedpro_mark_own'] = 'Own topics';
$txt['permissionname_solvedpro_mark_any'] = 'Any topic';
$txt['permissionname_solvedpro_view_lists'] = 'View unsolved topics and top solvers';
$txt['permissionhelp_solvedpro_view_lists'] = 'Allows viewing the Unsolved topics and Top solvers pages, and shows their buttons. Topics are still limited to boards the member can see.';
$txt['cannot_solvedpro_view_lists'] = 'You are not allowed to view the unsolved topics or top solvers pages.';

// Alerts
$txt['alert_solvedpro'] = 'When my reply is accepted as a solution, my topic is marked solved, or my topic may need marking solved';
$txt['alert_msg_solvedpro_solution'] = '{member_link} accepted your reply in {msg_msg} as the solution';
$txt['alert_msg_solvedpro_solved'] = '{member_link} marked your topic {msg_msg} as solved';
$txt['alert_msg_solvedpro_remind'] = 'Did your topic {msg_msg} get solved? Mark the reply that helped as the solution';

// Scheduled task
$txt['scheduled_task_solvedpro_reminders'] = 'Solved Pro reminders';
$txt['scheduled_task_desc_solvedpro_reminders'] = 'Reminds topic starters to mark a solution on boards with reminders switched on.';

// Admin: general
$txt['solvedpro_admin_desc'] = 'Let members mark topics solved and choose the reply that answered them. Most options can be set per board on the Boards tab.';
$txt['solvedpro_tab_general'] = 'General';
$txt['solvedpro_tab_boards'] = 'Boards';
$txt['solvedpro_tab_log'] = 'Log';
$txt['solvedpro_tab_maintenance'] = 'Maintenance';
$txt['solvedpro_enabled'] = 'Enable Solved Pro';
$txt['solvedpro_default_new_boards'] = 'Switch Solved Pro on for newly created boards';
$txt['solvedpro_allow_first_post'] = 'Allow the opening post to be chosen as the solution';
$txt['solvedpro_allow_own_post'] = 'Allow topic starters to choose their own reply as the solution';
$txt['solvedpro_index_style'] = 'How solved topics show in board listings';
$txt['solvedpro_style_both'] = 'Tick icon and prefix';
$txt['solvedpro_style_icon'] = 'Tick icon only';
$txt['solvedpro_style_prefix'] = 'Prefix only';
$txt['solvedpro_style_none'] = 'Nothing';
$txt['solvedpro_prefix'] = 'Prefix text';
$txt['solvedpro_color'] = 'Default solved colour';
$txt['solvedpro_color_sub'] = 'Hex colour, e.g. #2e8b57. Boards can override this.';
$txt['solvedpro_index_highlight'] = 'Highlight solved topics in board listings with a coloured edge';
$txt['solvedpro_show_banner'] = 'Show a "solved" banner with the solution at the top of solved topics';
$txt['solvedpro_excerpt_length'] = 'Solution preview length in the banner (characters)';
$txt['solvedpro_excerpt_sub'] = '0 shows the full solution post.';
$txt['solvedpro_poster_count'] = 'Show members\' accepted solution count under their name in posts';
$txt['solvedpro_menu_button'] = 'Add a "Solved" button to the main menu';
$txt['solvedpro_alerts'] = 'Send alerts';
$txt['solvedpro_alerts_sub'] = 'Alerts for accepted solutions, solved topics and reminders. Members can turn these off in their alert preferences.';

// Admin: boards
$txt['solvedpro_boards_desc'] = 'Choose which boards use Solved Pro and how each one behaves. These options also appear on each board\'s edit page.';
$txt['solvedpro_boards_perm_note'] = 'Who can mark topics is controlled by the "Solved Pro" board permissions (own topics / any topic). Use permission profiles to give a board different rules for different groups.';
$txt['solvedpro_toggle_all'] = 'Tick or untick this column for every board';
$txt['solvedpro_board_enabled'] = 'Enabled';
$txt['solvedpro_board_enabled_desc'] = 'Use Solved Pro in this board.';
$txt['solvedpro_board_starter_can'] = 'Starter can mark';
$txt['solvedpro_board_starter_can_desc'] = 'Topic starters with the "own topics" permission can mark their topic solved.';
$txt['solvedpro_board_require_post'] = 'Require solution';
$txt['solvedpro_board_require_post_desc'] = 'Topics can only be solved by choosing the reply that solved them.';
$txt['solvedpro_board_starter_unsolve'] = 'Starter can unsolve';
$txt['solvedpro_board_starter_unsolve_desc'] = 'Topic starters can mark their topic unsolved or change the solution.';
$txt['solvedpro_board_auto_lock'] = 'Lock on solve';
$txt['solvedpro_board_auto_lock_desc'] = 'Lock the topic when it is solved. It is unlocked again if marked unsolved.';
$txt['solvedpro_board_move_to'] = 'Move on solve';
$txt['solvedpro_board_move_to_desc'] = 'Move solved topics to another board. They move back if marked unsolved.';
$txt['solvedpro_board_reminder_days'] = 'Reminder (days)';
$txt['solvedpro_board_reminder_days_desc'] = 'Alert the starter to mark a solution this many days after posting, if their topic has replies. 0 = off.';
$txt['solvedpro_board_color'] = 'Colour';
$txt['solvedpro_board_color_desc'] = 'Solved colour for this board. Leave empty to use the default.';
$txt['solvedpro_dont_move'] = '(don\'t move)';
$txt['solvedpro_color_inherit'] = 'default';

// Admin: log
$txt['solvedpro_log_desc'] = 'Every time a topic is marked solved or unsolved, or its solution changes.';
$txt['solvedpro_log_empty'] = 'Nothing logged yet.';
$txt['solvedpro_log_solve'] = 'Marked solved';
$txt['solvedpro_log_solve_post'] = 'Marked solved with a solution';
$txt['solvedpro_log_change'] = 'Changed solution';
$txt['solvedpro_log_clear'] = 'Removed solution (still solved)';
$txt['solvedpro_log_unsolve'] = 'Marked unsolved';
$txt['solvedpro_deleted_topic'] = 'Deleted topic';

// Admin: maintenance
$txt['solvedpro_maint_desc'] = 'Tools to keep Solved Pro data tidy.';
$txt['solvedpro_maint_run'] = 'Run now';
$txt['solvedpro_maint_confirm'] = 'This cannot be undone. Continue?';
$txt['solvedpro_maint_recount'] = 'Recount solution totals';
$txt['solvedpro_maint_recount_desc'] = 'Rebuilds every member\'s accepted solution count.';
$txt['solvedpro_maint_recount_done'] = 'Solution totals rebuilt for %1$d members.';
$txt['solvedpro_maint_prune'] = 'Clean up orphaned data';
$txt['solvedpro_maint_prune_desc'] = 'Removes solved records for deleted topics, unlinks deleted solution posts, and drops settings for deleted boards.';
$txt['solvedpro_maint_prune_done'] = '%1$d records cleaned up.';
$txt['solvedpro_maint_import'] = 'Import from another solved-topic mod';
$txt['solvedpro_maint_import_desc'] = 'Looks for solved flags and solution posts left in the topics table by other solved-topic or best-answer mods, and copies them into Solved Pro. Topics already in Solved Pro are skipped. Run this before uninstalling the other mod.';
$txt['solvedpro_maint_import_none'] = 'No data from another solved-topic mod was found.';
$txt['solvedpro_maint_import_done'] = 'Imported %1$d solved topics and switched on %2$d boards (found columns: %3$s).';
$txt['solvedpro_maint_clearlog'] = 'Empty the log';
$txt['solvedpro_maint_clearlog_desc'] = 'Deletes every log entry.';
$txt['solvedpro_maint_clearlog_done'] = 'The log has been emptied.';
$txt['solvedpro_maint_clearreminders'] = 'Reset reminders';
$txt['solvedpro_maint_clearreminders_desc'] = 'Forgets which topics have already been reminded, so they can be reminded again.';
$txt['solvedpro_maint_clearreminders_done'] = 'Reminders have been reset.';
