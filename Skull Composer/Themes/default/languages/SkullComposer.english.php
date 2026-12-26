<?php
/**
 * Skull Composer - English language strings
 *
 * @package SkullComposer
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.6
 */

$txt['skc_credits'] = 'Skull Composer %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';

// Admin
$txt['skc_admin_title'] = 'Skull Composer';
$txt['skc_admin_desc'] = 'A modern composer that replaces SCEditor: live preview, markdown shortcuts, slash commands, paste-to-upload, a docked reply box, multi-quote and edit history. Posts are always stored as plain BBCode, so everything still displays correctly if you switch it off.';
$txt['skc_admin_rollout'] = 'Rollout';
$txt['skc_admin_rollout_desc'] = 'Choose where the composer replaces SCEditor. Turn phases on one at a time, and keep the classic editor in boards where you need it.';
$txt['skc_admin_features'] = 'Features';
$txt['skc_admin_features_desc'] = 'Writing aids, autosave and the topic-page tools.';
$txt['skc_admin_history'] = 'Edit history';
$txt['skc_admin_history_desc'] = 'Every edit keeps the previous version, with word-level differences and one-click restore for moderators.';

$txt['skc_enabled'] = 'Enable Skull Composer';
$txt['skc_phases'] = 'Where to use it';
$txt['skc_scope_topics'] = 'Phase 1: new topics, replies and quick reply';
$txt['skc_scope_topics_sub'] = 'The full posting page and the quick reply box on topic pages.';
$txt['skc_scope_quickedit'] = 'Phase 2: quick edit';
$txt['skc_scope_quickedit_sub'] = 'A compact composer on the inline edit box. Needs phase 1.';
$txt['skc_scope_pm'] = 'Phase 2: personal messages';
$txt['skc_scope_pm_sub'] = 'Writing and replying to personal messages.';
$txt['skc_scope_tp'] = 'TinyPortal';
$txt['skc_scope_tp_sub'] = 'BBC articles, BBC blocks and download descriptions. TinyPortal\'s HTML articles keep their own editor.';
$txt['skc_scope_other'] = 'Phase 3: everywhere else';
$txt['skc_scope_other_sub'] = 'Signatures, calendar, news, newsletters and editors added by other mods.';
$txt['skc_allow_classic'] = 'Members can switch back to the classic editor';
$txt['skc_allow_classic_sub'] = 'Adds a "Classic editor" link to the composer. The choice is remembered per member (per browser for guests).';
$txt['skc_boards_off'] = 'Keep the classic editor in these boards';
$txt['skc_boards_off_sub'] = 'Ticked boards use SCEditor for posting, quick reply and quick edit.';

$txt['skc_writing'] = 'Writing';
$txt['skc_preview'] = 'Live preview';
$txt['skc_preview_tab'] = 'Preview tab (switch between writing and preview)';
$txt['skc_preview_side'] = 'Side by side (tab on narrow screens)';
$txt['skc_preview_off'] = 'Off until the member turns it on';
$txt['skc_preview_button'] = 'Preview button';
$txt['skc_preview_button_buttons'] = 'Next to Save draft and Post';
$txt['skc_preview_button_toolbar'] = 'In the toolbar (with Write / Preview tabs)';
$txt['skc_preview_button_sub'] = 'Next to the post buttons, it takes the place of SMF\'s Preview button and keeps its Alt+P shortcut.';
$txt['skc_modern_layout'] = 'Modern posting form';
$txt['skc_sceditor_update'] = 'Keep the classic editor on the newest SCEditor';
$txt['skc_sceditor_update_sub'] = 'Where SCEditor is still used (classic editor, boards and phases left out), load the bundled SCEditor %1$s when SMF\'s own copy is older. Your forum ships SCEditor %2$s. No core files are changed.';
$txt['skc_modern_layout_sub'] = 'Tidier layout for the subject, attachments, other options and buttons. Only spacing and layout change; colours, fonts and buttons stay your theme\'s.';
$txt['skc_markdown'] = 'Markdown shortcuts';
$txt['skc_markdown_sub'] = '**bold**, *italic*, __underline__, ~~strike~~, `code`, # headings, > quotes, - lists, 1. lists, ``` code blocks and --- rules turn into BBCode as you type. Ctrl+Z undoes a conversion.';
$txt['skc_slash'] = 'Slash commands';
$txt['skc_slash_sub'] = 'Type / at the start of a line for /quote, /code, /table, /poll, /youtube and commands added by other mods.';
$txt['skc_mentions'] = '@mention suggestions';
$txt['skc_mentions_sub'] = 'Needs mentions to be enabled in SMF and the mention permission.';
$txt['skc_emoji'] = 'Smiley and emoji picker';
$txt['skc_smiley_row'] = 'Show the forum\'s smileys in a row under the toolbar';
$txt['skc_smiley_row_sub'] = 'Like SMF\'s own editor, with a More button for smileys whose location is set to Popup. The smiley button on the toolbar then shows emoji only.';
$txt['skc_paste_upload'] = 'Paste or drop images to upload them';
$txt['skc_paste_upload_sub'] = 'Uses SMF\'s own attachment uploader on the posting page and inserts [attach id=…] where the caret is. Attachment permissions and limits still apply.';
$txt['skc_safety'] = 'Never lose a post';
$txt['skc_autosave'] = 'Autosave to the browser';
$txt['skc_autosave_sub'] = 'Saves as you type and offers to restore after a crash, an expired session or a closed tab. Works alongside SMF\'s server drafts.';
$txt['skc_autosave_days'] = 'Keep browser autosaves for';
$txt['skc_days'] = 'days';
$txt['skc_seconds'] = 'seconds';
$txt['skc_topic_tools'] = 'Topic pages';
$txt['skc_dock'] = 'Docked reply box';
$txt['skc_dock_sub'] = 'Quick reply becomes a resizable panel at the bottom of the screen that stays open while you scroll and read.';
$txt['skc_selquote'] = 'Select text to quote it';
$txt['skc_selquote_sub'] = 'Selecting text in a post shows a Quote button.';
$txt['skc_multiquote'] = 'Multi-quote';
$txt['skc_multiquote_sub'] = 'Collect quotes from several posts, across pages, and insert them in one go.';
$txt['skc_newreplies'] = 'Tell writers about new replies';
$txt['skc_newreplies_sub'] = 'While someone is writing, the composer checks for replies posted since they opened the page.';
$txt['skc_newreplies_interval'] = 'Check every';

$txt['skc_history'] = 'Record edit history';
$txt['skc_history_sub'] = 'Adds "Edit history" to the buttons of edited posts.';
$txt['skc_history_view'] = 'Who can see edit history';
$txt['skc_history_view_mods'] = 'Moderators only';
$txt['skc_history_view_authors'] = 'Moderators and the post\'s author';
$txt['skc_history_view_all'] = 'Everyone who can see the post';
$txt['skc_history_restore'] = 'Moderators can restore earlier versions';
$txt['skc_history_restore_sub'] = 'Needs the "Modify any post" permission in the board. A restore is itself recorded, so it can be undone.';
$txt['skc_history_max'] = 'Versions kept per post';
$txt['skc_history_max_sub'] = '0 = no limit.';
$txt['skc_history_days'] = 'Delete versions older than';
$txt['skc_history_days_sub'] = '0 = keep forever.';
$txt['skc_history_storage'] = 'Storage';
$txt['skc_history_stats'] = '%1$s versions of %2$s posts (%3$s)';
$txt['skc_history_prune'] = 'Apply limits now';
$txt['skc_history_pruned'] = '%1$d versions removed.';
$txt['skc_history_clear'] = 'Delete all history';
$txt['skc_history_clear_confirm'] = 'Delete every stored version of every post? This cannot be undone.';

// Edit history page
$txt['skc_history_btn'] = 'Edit history';
$txt['skc_history_title'] = 'Edit history';
$txt['skc_history_intro'] = 'Versions of %1$s, newest first. %2$d earlier version(s) recorded. Changes are shown against the version before: <ins>added</ins>, <del>removed</del>.';
$txt['skc_history_none'] = 'No earlier versions have been recorded for this post. Edits are recorded from the moment Skull Composer was installed.';
$txt['skc_current_version'] = 'Current version';
$txt['skc_version_first'] = 'Version %1$d (earliest recorded)';
$txt['skc_version_n'] = 'Version %1$d';
$txt['skc_by_on'] = 'by %1$s, %2$s';
$txt['skc_subject_changed'] = 'Subject changed';
$txt['skc_changes'] = 'Changes';
$txt['skc_text'] = 'Text';
$txt['skc_rendered'] = 'As displayed';
$txt['skc_restore'] = 'Restore this version';
$txt['skc_restore_confirm'] = 'Make this version the live post? The current text stays in the history.';
$txt['skc_restored'] = 'The version was restored.';
$txt['skc_restore_reason'] = 'Restored the version from %1$s';

// Errors
$txt['skc_err_session'] = 'Your session has expired. Reload the page; your text is saved in this browser.';
$txt['skc_err_quote'] = 'That post could not be quoted.';
$txt['skc_err_no_msg'] = 'That post does not exist or you cannot see it.';
$txt['skc_err_no_history_access'] = 'You are not allowed to see the edit history of this post.';
$txt['skc_err_no_rev'] = 'That version no longer exists.';
$txt['skc_err_no_restore'] = 'You are not allowed to restore versions of this post.';

// Browser strings
$txt['skc_js_toolbar'] = 'Formatting';
$txt['skc_js_more'] = 'More formatting';
$txt['skc_js_more_icons'] = 'More icons';
$txt['skc_js_write'] = 'Write';
$txt['skc_js_preview'] = 'Preview';
$txt['skc_js_toggle_preview'] = 'Live preview';
$txt['skc_js_back_to_edit'] = 'Edit';
$txt['skc_js_show_preview'] = 'Show preview';
$txt['skc_js_hide_preview'] = 'Hide preview';
$txt['skc_js_preview_empty'] = 'Nothing to preview yet.';
$txt['skc_js_ph'] = 'Write your post…';
$txt['skc_js_ph_lite'] = 'Edit your post…';
$txt['skc_js_hint_md'] = 'Markdown shortcuts on';
$txt['skc_js_hint_slash'] = '/ for commands';
$txt['skc_js_hint_mention'] = '@ to mention';
$txt['skc_js_classic'] = 'Classic editor';
$txt['skc_js_classic_title'] = 'Switch to the old editor (your text comes with you)';
$txt['skc_js_try_new'] = 'Try the new composer';
$txt['skc_js_insert'] = 'Insert';
$txt['skc_js_cancel'] = 'Cancel';
$txt['skc_js_select_first'] = 'Select some text first.';
$txt['skc_js_btn_unsupported'] = 'The "{0}" button only works in the classic editor.';
$txt['skc_js_md_done'] = 'Converted to BBCode (Ctrl+Z to undo)';
$txt['skc_js_md_list_hint'] = 'Press Enter on an empty item to finish the list.';
$txt['skc_js_err_server'] = 'The server did not respond. Try again.';
$txt['skc_js_err_quote'] = 'That post could not be quoted.';

$txt['skc_js_btn_bold'] = 'Bold (Ctrl+B)';
$txt['skc_js_btn_italic'] = 'Italic (Ctrl+I)';
$txt['skc_js_btn_underline'] = 'Underline (Ctrl+U)';
$txt['skc_js_btn_strike'] = 'Strikethrough';
$txt['skc_js_btn_link'] = 'Link (Ctrl+K)';
$txt['skc_js_btn_image'] = 'Image';
$txt['skc_js_btn_quote'] = 'Quote';
$txt['skc_js_btn_code'] = 'Code';
$txt['skc_js_btn_color'] = 'Colour';
$txt['skc_js_btn_emoticon'] = 'Smileys and emoji';

$txt['skc_js_f_url'] = 'Address';
$txt['skc_js_f_text'] = 'Text to show (optional)';
$txt['skc_js_f_email'] = 'Email address';
$txt['skc_js_f_image'] = 'Image address';
$txt['skc_js_f_width'] = 'Width in pixels';
$txt['skc_js_f_optional'] = 'optional';
$txt['skc_js_f_youtube'] = 'YouTube link';
$txt['skc_js_yt_invalid'] = 'No video found in that link. Paste the address of a YouTube video.';
$txt['skc_js_size_1'] = 'Tiny';
$txt['skc_js_size_2'] = 'Small';
$txt['skc_js_size_3'] = 'Normal';
$txt['skc_js_size_4'] = 'Medium';
$txt['skc_js_size_5'] = 'Large';
$txt['skc_js_size_6'] = 'Larger';
$txt['skc_js_size_7'] = 'Huge';
$txt['skc_js_smileys'] = 'Smileys';
$txt['skc_js_smileys_more'] = 'More';
$txt['skc_js_smileys_more_title'] = 'More smileys';
$txt['skc_js_emoji'] = 'Emoji';

$txt['skc_js_cmd_quote'] = 'Quote block';
$txt['skc_js_cmd_code'] = 'Code block';
$txt['skc_js_cmd_spoiler'] = 'Spoiler';
$txt['skc_js_cmd_list'] = 'Bulleted list';
$txt['skc_js_cmd_numbered'] = 'Numbered list';
$txt['skc_js_cmd_table'] = 'Table';
$txt['skc_js_cmd_hr'] = 'Horizontal rule';
$txt['skc_js_cmd_center'] = 'Centred text';
$txt['skc_js_cmd_image'] = 'Image from a link';
$txt['skc_js_cmd_link'] = 'Link';
$txt['skc_js_cmd_youtube'] = 'YouTube video';
$txt['skc_js_cmd_emoji'] = 'Smileys and emoji';
$txt['skc_js_cmd_mention'] = 'Mention someone';
$txt['skc_js_cmd_poll'] = 'Add a poll';
$txt['skc_js_cmd_quotes'] = 'Insert multi-quotes';
$txt['skc_js_cmd_preview'] = 'Toggle live preview';
$txt['skc_js_poll_confirm'] = 'Open the poll form? Your text is saved and will be offered back on the next page.';

$txt['skc_js_saved_locally'] = 'Saved in this browser';
$txt['skc_js_restore_q'] = 'You have unsent text from {0}.';
$txt['skc_js_restore'] = 'Restore';
$txt['skc_js_discard'] = 'Discard';
$txt['skc_js_ago_s'] = 'a moment ago';
$txt['skc_js_ago_m'] = '{0} min ago';
$txt['skc_js_ago_h'] = '{0} h ago';
$txt['skc_js_ago_d'] = '{0} days ago';

$txt['skc_js_dock_title'] = 'Write a reply';
$txt['skc_js_dock_open'] = 'The reply box is docked at the bottom of the screen. Open it';
$txt['skc_js_dock_toggle'] = 'Open or close the reply box';
$txt['skc_js_dock_resize'] = 'Drag to resize';

$txt['skc_js_quoting'] = 'Fetching quote…';
$txt['skc_js_quote'] = 'Quote';
$txt['skc_js_quote_sel'] = 'Quote';
$txt['skc_js_mq_off'] = 'Multi-quote';
$txt['skc_js_mq_on'] = 'Selected';
$txt['skc_js_mq_insert'] = 'Insert {0} quote(s)';
$txt['skc_js_mq_none'] = 'No posts selected for multi-quote.';

$txt['skc_js_nr_one'] = '1 new reply since you started writing.';
$txt['skc_js_nr_many'] = '{0} new replies since you started writing.';
$txt['skc_js_nr_show'] = 'Show';
$txt['skc_js_nr_more'] = '…and {0} more.';
$txt['skc_js_dismiss'] = 'Dismiss';
$txt['skc_js_open'] = 'Open';

$txt['skc_js_uploading'] = 'Uploading {0}…';
$txt['skc_js_upload_done'] = 'Upload finished';
$txt['skc_js_upload_noid'] = 'Uploaded. Use "Insert" in the attachments box to place it in the post.';
$txt['skc_js_upload_failed'] = 'The upload failed.';
$txt['skc_js_upload_images'] = 'Only images can be added here.';
$txt['skc_js_upload_off'] = 'You can\'t attach files here.';
$txt['skc_js_upload_qr'] = 'Images can be attached from the full reply page.';
$txt['skc_js_upload_full_q'] = 'Attach images from the full reply page? Your text comes with you.';
$txt['skc_js_open_full'] = 'Open full reply page';
