<?php
// Forum Maintenance Centre, English. ISC licence.
if (!defined('SMF'))
	die('No direct access');

$txt['fmc_tab'] = 'Maintenance Centre';
$txt['fmc_credits'] = 'Forum Maintenance Centre %s %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';
$txt['fmc_intro'] = 'Find what has broken in your posts over the years, and go straight to it. Nothing is changed for you.';
$txt['fmc_last'] = 'Last finished %1$s by %2$s. %3$s posts and files checked, %4$s things found.';
$txt['fmc_scan'] = 'Look for';
$txt['fmc_attachments'] = 'Damaged attachments';
$txt['fmc_attachments_desc'] = 'Files that are missing, empty, the wrong size or belong to a post that is gone.';
$txt['fmc_attach_tags'] = 'Missing inline attachments';
$txt['fmc_attach_tags_desc'] = 'Attachments shown inside a post that have since been deleted.';
$txt['fmc_links'] = 'Dead links to this forum';
$txt['fmc_links_desc'] = 'Links to topics, posts, boards, members and files that are gone.';
$txt['fmc_quotes'] = 'Quotes of deleted posts';
$txt['fmc_quotes_desc'] = 'The link at the top of these quotes leads nowhere.';
$txt['fmc_images'] = 'Pictures without https';
$txt['fmc_images_desc'] = 'Browsers warn about these or don\'t show them, because your forum uses https.';
$txt['fmc_bbc'] = 'Unknown BBCode';
$txt['fmc_bbc_desc'] = 'Tags that show as plain text, often left behind by an old mod.';
$txt['fmc_board'] = 'Look in';
$txt['fmc_all_boards'] = 'All boards';
$txt['fmc_recycled'] = 'Include the recycling bin';
$txt['fmc_gentle'] = 'Go gently (slower, for busy forums)';
$txt['fmc_start'] = 'Start';
$txt['fmc_hint'] = 'You can stop and carry on later. The report is kept in this browser, so it is still here when you come back.';
$txt['fmc_manual'] = 'Without JavaScript the report comes a page at a time. Press Carry on for the next part.';
$txt['fmc_report'] = 'Report';
$txt['fmc_progress'] = 'Progress';
$txt['fmc_count'] = 'posts and files checked';
$txt['fmc_issues'] = 'things found';
$txt['fmc_filter'] = 'Show';
$txt['fmc_hide'] = 'Hide the ones I\'ve dealt with';
$txt['fmc_csv'] = 'Download (CSV)';
$txt['fmc_clear'] = 'Clear report';
$txt['fmc_source'] = 'Where';
$txt['fmc_finding'] = 'What';

// What was found
$txt['fmc_folder'] = 'Attachment folder %d can\'t be read, so the file could not be checked.';
$txt['fmc_hash'] = 'The database has no file name for this attachment.';
$txt['fmc_missing_file'] = 'The file is missing.';
$txt['fmc_no_dat'] = 'The file is there, but its name should end in .dat for SMF to find it.';
$txt['fmc_empty_file'] = 'The file is empty.';
$txt['fmc_size'] = 'The file is %1$s bytes but should be %2$s. It may be damaged.';
$txt['fmc_orphan'] = 'Belongs to post #%d, which no longer exists.';
$txt['fmc_dead_attach'] = 'Shows attachment #%d, which no longer exists.';
$txt['fmc_dead_topic'] = 'Links to topic #%d, which no longer exists.';
$txt['fmc_moved_topic'] = 'Links to topic #%1$d, which no longer exists. Its post #%2$d is now in topic #%3$d.';
$txt['fmc_dead_msg'] = 'Links to post #%d, which no longer exists.';
$txt['fmc_dead_msg_in'] = 'Links to post #%1$d, which no longer exists. Topic #%2$d is still there.';
$txt['fmc_dead_board'] = 'Links to board #%d, which no longer exists.';
$txt['fmc_dead_member'] = 'Links to member #%d, who no longer exists.';
$txt['fmc_dead_file'] = 'Links to attachment #%d, which no longer exists.';
$txt['fmc_dead_quote'] = 'Quotes post #%d, which no longer exists.';
$txt['fmc_http_image'] = 'Pictures loaded without https: %1$d from %2$s.';
$txt['fmc_unknown'] = 'Uses [%s], which your forum doesn\'t know.';

// Problems
$txt['fmc_invalid'] = 'Choose at least one thing to look for.';
$txt['fmc_registry'] = 'SMF could not list its BBCode. Please try again.';
$txt['fmc_failed'] = 'Your session has expired. Reload the page, then carry on.';

// Used by the page's script
$txt['fmc_js_working'] = 'Checking…';
$txt['fmc_js_done'] = 'Finished.';
$txt['fmc_js_paused'] = 'Paused.';
$txt['fmc_js_none'] = 'Finished. Nothing found.';
$txt['fmc_js_failed'] = 'That didn\'t go through. Carry on to try again. If it keeps happening, reload the page and sign in to the administration centre again.';
$txt['fmc_js_going'] = 'There is more to check.';
$txt['fmc_js_pause'] = 'Pause';
$txt['fmc_js_again'] = 'Carry on';
$txt['fmc_js_edit'] = 'Edit post';
$txt['fmc_js_by'] = 'by %s';
$txt['fmc_js_more'] = 'Show %d more';
$txt['fmc_js_saved'] = 'Report from %s.';
$txt['fmc_js_mark'] = 'Dealt with';
$txt['fmc_js_all_checks'] = 'Everything';
$txt['fmc_js_csv_msg'] = 'Post ID';
$txt['fmc_js_csv_post'] = 'Where';
$txt['fmc_js_csv_by'] = 'Posted by';
$txt['fmc_js_csv_link'] = 'Link';
$txt['fmc_js_csv_check'] = 'Check';
$txt['fmc_js_csv_text'] = 'What';
$txt['fmc_js_csv_marked'] = 'Dealt with';
