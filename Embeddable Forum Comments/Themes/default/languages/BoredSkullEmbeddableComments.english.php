<?php
if (!defined('SMF')) die('No direct access');

$txt['bsec_title'] = 'Embeddable Forum Comments';
$txt['bsec_credits'] = 'Embeddable Forum Comments %s %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';
$txt['bsec_tab_pages'] = 'Pages';
$txt['bsec_tab_settings'] = 'Settings';
$txt['bsec_tab_code'] = 'Code to copy';
$txt['bsec_about_pages'] = 'Pages on your other sites, and the forum topics that hold their comments.';
$txt['bsec_about_settings'] = 'Choose which sites can show comments, and where new discussions go.';
$txt['bsec_about_code'] = 'Paste this into your pages. Only topics that guests can read are ever shown.';

// What visitors see on your other sites
$txt['bsec_embed_region'] = 'Forum comments';
$txt['bsec_embed_heading'] = 'Discussion';
$txt['bsec_embed_join'] = 'Join the discussion on the forum';
$txt['bsec_embed_more'] = 'Load more comments';
$txt['bsec_embed_empty'] = 'No replies yet. Join the discussion!';
$txt['bsec_embed_end'] = 'No more comments.';
$txt['bsec_embed_unavailable'] = 'Comments are unavailable right now.';
$txt['bsec_embed_count'] = '%d comments';
$txt['bsec_embed_count_one'] = '1 comment';
$txt['bsec_embed_view'] = 'View on the forum';
$txt['bsec_embed_loading'] = 'Loading comments...';
$txt['bsec_embed_retry'] = 'Try again';
$txt['bsec_embed_preparing'] = 'The discussion for this page is being set up. Please come back soon.';
$txt['bsec_embed_rest'] = 'Read the rest on the forum';
$txt['bsec_embed_closed'] = 'This discussion is closed.';
$txt['bsec_word_picture'] = 'Picture';
$txt['bsec_word_video'] = 'Video';
$txt['bsec_word_attachment'] = '(attachment)';
$txt['bsec_word_nothing'] = 'This reply can be read on the forum.';
$txt['bsec_read_page'] = 'Read the full page';

// Pages
$txt['bsec_add'] = 'Add a page';
$txt['bsec_add_button'] = 'Add page';
$txt['bsec_page'] = 'Page';
$txt['bsec_page_url'] = 'Page address';
$txt['bsec_page_title'] = 'Title';
$txt['bsec_page_title_help'] = 'Leave empty to use the topic\'s own.';
$txt['bsec_how'] = 'Its discussion';
$txt['bsec_how_new'] = 'Start a new topic';
$txt['bsec_how_link'] = 'Use a topic that already exists';
$txt['bsec_topic'] = 'Topic';
$txt['bsec_topic_help'] = 'Its number, or paste its link.';
$txt['bsec_board'] = 'Board';
$txt['bsec_first_message'] = 'First message';
$txt['bsec_first_message_help'] = 'Leave empty for a link to the page. BBCode is allowed.';
$txt['bsec_choose_board'] = 'Choose a board';
$txt['bsec_board_not_public'] = '(guests can\'t read it)';
$txt['bsec_pages'] = 'Your pages';
$txt['bsec_no_pages'] = 'No pages have been added yet.';
$txt['bsec_none_found'] = 'No pages match your search.';
$txt['bsec_search'] = 'Search by address or title';
$txt['bsec_search_button'] = 'Search';
$txt['bsec_replies'] = 'Comments';
$txt['bsec_edit'] = 'Edit';
$txt['bsec_save'] = 'Save';
$txt['bsec_remove'] = 'Remove';
$txt['bsec_remove_confirm'] = 'Remove this page? Its topic stays on the forum, but the page won\'t show comments any more.';
$txt['bsec_topic_missing'] = 'This topic no longer exists';
$txt['bsec_topic_hidden'] = 'Guests can\'t read this topic, so its comments are hidden';
$txt['bsec_saved'] = 'Your changes were saved.';
$txt['bsec_made'] = 'The page has its own topic now.';
$txt['bsec_linked'] = 'The page and the topic are linked.';
$txt['bsec_removed'] = 'The page was removed. Its topic is still on the forum.';
$txt['bsec_forgotten'] = 'The page was taken off the list.';

// Pages that asked for comments
$txt['bsec_waiting'] = 'Pages without a discussion';
$txt['bsec_waiting_help'] = 'Visitors opened these pages, and they asked for comments that don\'t exist yet. Making a topic uses the page\'s own title and description.';
$txt['bsec_state'] = 'Status';
$txt['bsec_make'] = 'Make a topic';
$txt['bsec_forget'] = 'Forget';
$txt['bsec_note_waiting'] = 'Waiting';
$txt['bsec_note_site'] = 'This site isn\'t on your list any more.';
$txt['bsec_note_destination'] = 'Choose a board and a member for new discussions under Settings first.';
$txt['bsec_note_unreachable'] = 'The forum couldn\'t open the page. It may not exist, or may redirect somewhere else.';
$txt['bsec_note_no_code'] = 'The page doesn\'t contain the code that shows comments.';
$txt['bsec_note_no_title'] = 'The page has no title.';
$txt['bsec_note_query'] = 'The address has a ? in it and the page doesn\'t give a canonical address. Add it by hand if it is right.';
$txt['bsec_note_failed'] = 'Making the topic failed. See the forum error log.';

// Settings
$txt['bsec_set_domains'] = 'Your sites';
$txt['bsec_set_domains_help'] = 'One on each line, up to 40. Add both https://example.com and https://www.example.com if you use both.';
$txt['bsec_set_avatars'] = 'Show avatars';
$txt['bsec_set_avatars_help'] = 'Members without one get the first letter of their name.';
$txt['bsec_set_strip'] = 'Ignore tracking codes in addresses';
$txt['bsec_set_strip_help'] = 'Such as utm_source, fbclid and gclid, which newsletters and social sites add.';
$txt['bsec_set_auto'] = 'When a page has no discussion yet';
$txt['bsec_set_auto_help'] = 'The forum looks at the page first. It has to be on one of your sites and contain the code that shows comments.';
$txt['bsec_set_auto_0'] = 'Do nothing';
$txt['bsec_set_auto_1'] = 'List it for me';
$txt['bsec_set_auto_2'] = 'Make a topic for it';
$txt['bsec_set_board'] = 'Board for new discussions';
$txt['bsec_set_member'] = 'Member who starts them';
$txt['bsec_set_member_help'] = 'A member of their own works well, such as "News". Their post count doesn\'t change.';
$txt['bsec_set_publish'] = 'Let my own server start discussions';
$txt['bsec_set_publish_help'] = 'For developers. Requests have to be signed with the secret below. See "Code to copy".';
$txt['bsec_secret'] = 'Signing secret';
$txt['bsec_secret_set'] = 'There is a secret. It is stored encrypted and can\'t be shown again.';
$txt['bsec_secret_missing'] = 'There is no secret yet. You only need one to let your own server start discussions.';
$txt['bsec_secret_once'] = 'Copy this secret to your server now. It won\'t be shown again. Never put it in a web page.';
$txt['bsec_secret_make'] = 'Make a secret';
$txt['bsec_secret_replace'] = 'Make a new secret';
$txt['bsec_secret_confirm'] = 'Make a new secret? Your server can\'t start discussions until you give it the new one.';

// Code to copy
$txt['bsec_code_comments'] = 'Show comments';
$txt['bsec_code_comments_help'] = 'Put this where the comments should appear. The script is only needed once on each page.';
$txt['bsec_code_address'] = 'If a page has more than one address';
$txt['bsec_code_address_help'] = 'The page\'s canonical address is used if it has one. You can also say which address to use:';
$txt['bsec_code_count'] = 'Show the number of comments';
$txt['bsec_code_count_help'] = 'For lists of articles. It needs the same script on the page.';
$txt['bsec_code_options'] = 'Options';
$txt['bsec_option_order'] = 'Newest comments first.';
$txt['bsec_option_limit'] = 'Comments to show at a time, up to 30.';
$txt['bsec_option_label'] = 'Your own wording. Also join, more, empty, unavailable, count, count-one, view, loading, retry, preparing, rest and closed.';
$txt['bsec_option_accent'] = 'In your site\'s CSS, on .bsec-comments: the colour of buttons and letters.';
$txt['bsec_option_load'] = 'In JavaScript, after adding comments to a page that is already open.';
$txt['bsec_code_server'] = 'Start a discussion from your own server';
$txt['bsec_code_server_help'] = 'PHP example. Turn it on under Settings first, and keep $secret out of your pages. Asking twice for the same page gives the same topic.';

// Problems on the forms
$txt['bsec_errors_title'] = 'Please check the following:';
$txt['bsec_error_session'] = 'Your session had run out. Nothing you typed is lost: please press the button again.';
$txt['bsec_error_url'] = 'Enter the full address of the page, such as https://example.com/article.';
$txt['bsec_error_not_listed'] = '%s isn\'t one of your sites. Add it under Settings first.';
$txt['bsec_error_page_used'] = 'That page already has a topic.';
$txt['bsec_error_topic_used'] = 'That topic already belongs to another page.';
$txt['bsec_error_topic'] = 'That topic wasn\'t found. Enter its number or paste its link.';
$txt['bsec_error_not_public'] = 'Guests can\'t read that topic, so its comments couldn\'t be shown.';
$txt['bsec_error_no_title'] = 'Enter a title.';
$txt['bsec_error_title'] = 'The title can be up to 160 characters.';
$txt['bsec_error_board'] = 'Choose a board that guests can read.';
$txt['bsec_error_body'] = 'The first message can be up to 5,000 characters.';
$txt['bsec_error_busy'] = 'Somebody else is making a topic for this page. Please try again in a few minutes.';
$txt['bsec_error_create'] = 'The topic couldn\'t be made. See the forum error log.';
$txt['bsec_error_site'] = '"%s" isn\'t the address of a site.';
$txt['bsec_error_sites'] = 'You can list up to 40 sites.';
$txt['bsec_error_member'] = 'No member called "%s" was found.';
$txt['bsec_error_destination'] = 'New discussions need a board that guests can read and an active member to start them.';
$txt['bsec_error_secret'] = 'Make a signing secret first.';
$txt['bsec_error_crypto'] = 'The secret couldn\'t be stored safely. Your server needs PHP\'s OpenSSL extension.';
