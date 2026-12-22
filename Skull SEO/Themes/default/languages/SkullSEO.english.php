<?php
/**
 * Skull SEO - English language strings
 *
 * @package SkullSEO
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */
if (!defined('SMF'))
	die('No direct access...');

$txt['skseo_credits'] = 'Skull SEO %s %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';

$txt['skseo_title'] = 'Skull SEO';
$txt['skseo_overview'] = 'Overview';
$txt['skseo_settings'] = 'Settings';
$txt['skseo_indexnow_tab'] = 'IndexNow';
$txt['skseo_desc'] = 'Help search engines find, crawl and understand your forum: sitemaps, instant change notifications, forum structured data, clean meta and social tags, and fewer wasted crawls.';
$txt['skseo_settings_desc'] = 'Sitemaps, meta and social tags, structured data, crawl hygiene and search engine verification.';
$txt['skseo_indexnow_desc'] = 'IndexNow tells Bing, Yandex, Seznam, Naver and other participating search engines about new and changed topics within minutes. Google does not use IndexNow; it finds changes through your sitemap.';

// Overview
$txt['skseo_score'] = 'Crawl readiness';
$txt['skseo_score_good'] = 'In good shape';
$txt['skseo_score_fair'] = 'A few things to fix';
$txt['skseo_score_poor'] = 'Crawlers are being held back';
$txt['skseo_in_sitemap'] = 'Topics in the sitemap';
$txt['skseo_in_sitemap_sub'] = 'from %1$d public boards, in %2$d sitemap file(s)';
$txt['skseo_indexnow_card'] = 'Waiting for IndexNow';
$txt['skseo_last_sent'] = 'Last sent %1$s (HTTP %2$s)';
$txt['skseo_none_sent'] = 'Nothing sent yet';
$txt['skseo_crawl_7d'] = 'Search crawler visits (7 days)';
$txt['skseo_vs_prev_week'] = 'vs the week before';
$txt['skseo_crawl_14d'] = 'Search crawler visits, last 14 days';
$txt['skseo_dns_share'] = '%1$d%% of checked search crawler visits passed DNS verification.';
$txt['skseo_get_bi'] = 'Install Bot Insights to see here how often search crawlers visit, and whether that goes up after you make changes.';
$txt['skseo_health'] = 'Health checks';
$txt['skseo_sitemap_box'] = 'Your sitemap';
$txt['skseo_robots_add'] = 'Add this line to the robots.txt at the root of your domain:';
$txt['skseo_copy'] = 'Copy';
$txt['skseo_copied'] = 'Copied';
$txt['skseo_submit_consoles'] = 'Then submit the same address in Google Search Console and Bing Webmaster Tools. That is the fastest way to get a new forum crawled.';

$txt['skseo_chk_guest_ok'] = 'Guests (and crawlers) can browse the forum';
$txt['skseo_chk_guest_bad'] = 'Guest browsing is turned off, so crawlers only see the login page';
$txt['skseo_chk_guest_help'] = 'Admin > Configuration > Features and Options > "Allow guests to browse the forum".';
$txt['skseo_chk_maint_ok'] = 'Maintenance mode is off';
$txt['skseo_chk_maint_bad'] = 'Maintenance mode is on, so crawlers get an error page';
$txt['skseo_chk_boards_ok'] = '%1$d of %2$d boards are public';
$txt['skseo_chk_boards_bad'] = 'No boards can be read by guests (%2$d boards in total)';
$txt['skseo_chk_boards_help'] = 'Give the Guests group access to the boards you want found, under Admin > Boards.';
$txt['skseo_chk_https_ok'] = 'The forum uses HTTPS';
$txt['skseo_chk_https_warn'] = 'The forum address is not HTTPS';
$txt['skseo_chk_https_help'] = 'Search engines favour secure sites. Change the Forum URL in Server Settings once HTTPS works.';
$txt['skseo_chk_sitemap_ok'] = 'XML sitemap is on (%1$s topics)';
$txt['skseo_chk_sitemap_warn'] = 'The XML sitemap is off';
$txt['skseo_chk_robots_missing_warn'] = 'No robots.txt found at the web root';
$txt['skseo_chk_robots_missing_help'] = 'Not required, but it is where crawlers look for your sitemap. Create one with the line shown on the right.';
$txt['skseo_chk_robots_block_ok'] = 'robots.txt does not block the whole site';
$txt['skseo_chk_robots_block_bad'] = 'robots.txt blocks every crawler from the whole site';
$txt['skseo_chk_robots_block_help'] = 'Remove "Disallow: /" from the "User-agent: *" group, or nothing will be crawled.';
$txt['skseo_chk_robots_sitemap_ok'] = 'robots.txt lists the sitemap';
$txt['skseo_chk_robots_sitemap_warn'] = 'robots.txt doesn\'t list the sitemap yet';
$txt['skseo_chk_robots_sitemap_help'] = 'Add the Sitemap line shown on the right.';
$txt['skseo_chk_indexnow_ok'] = 'IndexNow is on and its key file is in place';
$txt['skseo_chk_indexnow_warn'] = 'IndexNow is on, but the key file couldn\'t be written';
$txt['skseo_chk_indexnow_help'] = 'Submissions use a fallback key address. If engines reject them, create the key file from the IndexNow tab.';
$txt['skseo_chk_indexnow_off_warn'] = 'IndexNow is off';
$txt['skseo_chk_verify_ok'] = 'Verified with: %1$s';
$txt['skseo_chk_verify_warn'] = 'No search engine verification codes yet';
$txt['skseo_chk_verify_help'] = 'Verifying in Google Search Console and Bing Webmaster Tools lets you submit the sitemap and see crawl problems. Paste the codes in Settings.';
$txt['skseo_chk_crawlers_ok'] = 'Search crawlers visited %1$s times in the last 7 days';
$txt['skseo_chk_crawlers_warn'] = 'No search crawler visits recorded in the last 7 days';
$txt['skseo_chk_crawlers_help'] = 'Submit the sitemap in Search Console and Bing Webmaster Tools, and check Bot Insights isn\'t blocking them.';

// Settings
$txt['skseo_h_sitemap'] = 'XML sitemap';
$txt['skseo_sitemap'] = 'Publish an XML sitemap';
$txt['skseo_sitemap_sub'] = 'At index.php?action=sitemap: the front page, public boards and public topics, with the dates they changed. Rebuilt at most once an hour.';
$txt['skseo_sitemap_per'] = 'Topics per sitemap file';
$txt['skseo_sitemap_per_sub'] = '1,000 to 50,000. Smaller files are quicker to build on big forums.';
$txt['skseo_boards_off'] = 'Leave these boards out';
$txt['skseo_boards_off_sub'] = 'They\'re left out of the sitemap and out of search results. Boards guests can\'t read, redirect boards and the recycling bin always are.';
$txt['skseo_h_meta'] = 'Descriptions and sharing';
$txt['skseo_meta'] = 'Write meta descriptions';
$txt['skseo_meta_sub'] = 'Topics use the opening post, boards their description, so search results show a useful snippet.';
$txt['skseo_index_desc'] = 'Forum description';
$txt['skseo_index_desc_sub'] = 'One or two sentences for the board index. Shown in search results and link previews.';
$txt['skseo_og'] = 'Open Graph and Twitter card tags';
$txt['skseo_og_sub'] = 'Rich link previews on Facebook, X, Discord, Slack and others, using the first image in a topic where there is one.';
$txt['skseo_og_image'] = 'Default share image';
$txt['skseo_og_image_sub'] = 'Full https:// address of an image (1200 × 630 works best) for pages without one.';
$txt['skseo_twitter_site'] = 'X / Twitter account';
$txt['skseo_twitter_site_sub'] = 'Without the @. Optional.';
$txt['skseo_h_data'] = 'Structured data';
$txt['skseo_jsonld'] = 'Forum structured data';
$txt['skseo_jsonld_sub'] = 'Marks topics up as DiscussionForumPosting with their replies, plus breadcrumbs and site details, so Google can show your threads in its forum and discussion features.';
$txt['skseo_jsonld_comments'] = 'Replies to include per page';
$txt['skseo_jsonld_comments_sub'] = '0 = opening post only.';
$txt['skseo_h_crawl'] = 'Crawl efficiency';
$txt['skseo_lastmod'] = 'Tell crawlers when a topic hasn\'t changed';
$txt['skseo_lastmod_sub'] = 'A crawler checking a topic it already has gets a tiny "not modified" answer instead of the page, so its visits go on new content. People\'s browsers are left out of this.';
$txt['skseo_noindex'] = 'Keep low-value pages out of search results';
$txt['skseo_noindex_sub'] = 'Adds noindex to the pages below. SMF already does the same for sorted lists and links to single posts. Crawlers still follow the links on them.';
$txt['skseo_noindex_actions'] = 'Actions to noindex';
$txt['skseo_noindex_actions_sub'] = 'Comma separated.';
$txt['skseo_noindex_thin'] = 'Noindex short topics with fewer replies than';
$txt['skseo_noindex_thin_sub'] = 'Only topics whose opening post is under 200 characters. They leave the sitemap too. 0 = off.';
$txt['skseo_indexnow'] = 'Notify search engines with IndexNow';
$txt['skseo_indexnow_sub'] = 'New, edited, approved and deleted public topics are queued and sent every 10 minutes.';
$txt['skseo_h_verify'] = 'Search engine verification';
$txt['skseo_verify_google'] = 'Google Search Console code';
$txt['skseo_verify_bing'] = 'Bing Webmaster Tools code';
$txt['skseo_verify_yandex'] = 'Yandex Webmaster code';
$txt['skseo_verify_sub'] = 'Paste the code, or the whole &lt;meta&gt; tag you were given.';

// IndexNow
$txt['skseo_indexnow_disabled'] = 'IndexNow is turned off in Settings, so nothing is queued or sent.';
$txt['skseo_key'] = 'Key';
$txt['skseo_key_file'] = 'Key file';
$txt['skseo_key_location'] = 'Key address sent';
$txt['skseo_present'] = 'In place';
$txt['skseo_missing'] = 'Missing';
$txt['skseo_open'] = 'Open';
$txt['skseo_key_help'] = 'Search engines fetch the key file to confirm you own the site. It lives in the forum folder, which covers every forum address.';
$txt['skseo_create_keyfile'] = 'Create key file';
$txt['skseo_test'] = 'Send a test';
$txt['skseo_regenerate'] = 'New key';
$txt['skseo_queue_title'] = 'Queue (%1$s)';
$txt['skseo_queue_help'] = 'Public topics that changed, and their boards. Sent every 10 minutes by the scheduled task; anything still here after a day is dropped.';
$txt['skseo_queue_empty'] = 'Nothing waiting.';
$txt['skseo_flush'] = 'Send now';
$txt['skseo_log'] = 'Recent submissions';
$txt['skseo_when'] = 'When';
$txt['skseo_urls'] = 'Addresses';
$txt['skseo_result'] = 'Result';
$txt['skseo_status_200'] = 'Accepted';
$txt['skseo_status_202'] = 'Accepted; key check pending';
$txt['skseo_status_400'] = 'Bad request';
$txt['skseo_status_403'] = 'Key not valid (key file not found or different)';
$txt['skseo_status_422'] = 'Addresses don\'t belong to this host or key location';
$txt['skseo_status_429'] = 'Too many requests; will retry';
$txt['skseo_msg_keyfile_ok'] = 'Key file created.';
$txt['skseo_msg_keyfile_fail'] = 'The key file couldn\'t be written: the forum folder isn\'t writable. Upload a file named after the key, containing only the key, to the forum folder.';
$txt['skseo_msg_regenerated'] = 'A new key was created.';
$txt['skseo_msg_test_ok'] = 'Test accepted by IndexNow.';
$txt['skseo_msg_test_fail'] = 'IndexNow didn\'t accept the request. See the result below.';
$txt['skseo_msg_flush_ok'] = 'Queue sent.';
$txt['skseo_msg_queue_empty'] = 'The queue is empty.';

$txt['scheduled_task_skseo_indexnow'] = 'Skull SEO: IndexNow';
$txt['scheduled_task_desc_skseo_indexnow'] = 'Sends new and changed public topics to IndexNow search engines.';
$txt['skseo_titles'] = 'Number the pages in titles';
$txt['skseo_titles_sub'] = 'Page 2 onwards of a topic or board says so in its title, so search engines don\'t see the same title over and over. Guests only.';
$txt['skseo_status_0'] = 'Couldn\'t connect; will retry';
$txt['skseo_page_of'] = 'Page %1$d of %2$d';
$txt['skseo_deleted'] = 'Deleted topic';
$txt['skseo_preview_tab'] = 'Preview';
$txt['skseo_preview_desc'] = 'See how a topic looks in search results and when somebody shares it.';
$txt['skseo_pv_ask'] = 'Topic number or address';
$txt['skseo_pv_show'] = 'Show';
$txt['skseo_pv_nothing'] = 'There is no such topic.';
$txt['skseo_pv_search'] = 'In search results';
$txt['skseo_pv_share'] = 'When it\'s shared';
$txt['skseo_pv_no_image'] = 'No picture';
$txt['skseo_pv_replies'] = '%1$s comments';
$txt['skseo_pv_address'] = 'The address search engines are given:';
$txt['skseo_pv_note'] = 'A guide only. Search engines often write their own title and text, depending on what was searched for.';
$txt['skseo_pv_indexed'] = 'Search engines may list this topic.';
$txt['skseo_pv_guests'] = 'Guests can\'t browse the forum, so nothing can be listed.';
$txt['skseo_pv_left_out'] = 'Its board is one you\'ve left out, so it won\'t be listed.';
$txt['skseo_pv_private'] = 'Guests can\'t read its board, so it won\'t be listed.';
$txt['skseo_pv_waiting'] = 'It\'s waiting for approval, so it won\'t be listed.';
$txt['skseo_pv_moved'] = 'It\'s only a notice that the topic has moved.';
$txt['skseo_pv_thin'] = 'It\'s kept out of search results for being short, as set in Settings.';
$txt['skseo_pv_title_ok'] = 'The title is a good length.';
$txt['skseo_pv_title_long'] = 'The title is %1$d characters. Search results cut it off at around 60.';
$txt['skseo_pv_title_short'] = 'The title is very short. A few more words help people find it.';
$txt['skseo_pv_desc_ok'] = 'There is a description from the opening post.';
$txt['skseo_pv_desc_short'] = 'The opening post has little text to describe the topic with.';
$txt['skseo_pv_desc_off'] = 'Descriptions are switched off in Settings.';
$txt['skseo_pv_image_ok'] = 'It has a picture of its own to share.';
$txt['skseo_pv_image_default'] = 'It uses your default share picture.';
$txt['skseo_pv_image_none'] = 'There is no picture to share. Set a default one in Settings.';
$txt['skseo_pv_data_ok'] = 'Marked up as a forum discussion with %1$s replies.';
$txt['skseo_pv_data_off'] = 'Forum structured data is switched off in Settings.';
