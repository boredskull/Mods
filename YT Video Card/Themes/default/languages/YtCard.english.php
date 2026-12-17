<?php
/**
 * Copyright 2026 Bryan "BoredSkull" Deakin
 * SPDX-License-Identifier: ISC
 * Licensed under the ISC License; see license.txt for the full terms.
 */

// Version: 2.1; YtCard

// Admin
$txt['ytcard_title'] = 'YouTube Video Card';
$txt['ytcard_settings_desc'] = 'Upgrades the existing <strong>[youtube]</strong> tag. The editor\'s YouTube button works exactly as before; posts now show the video followed by its title, description and top comments. The description and comments come from the YouTube Data API, so they need an API key. Without one, only the video and its title are shown. If posts made before installing still look the same, empty the cache under Server Settings.';
$txt['ytcard_enabled'] = 'Enable YouTube Video Cards';
$txt['ytcard_api_key'] = 'YouTube Data API v3 key';
$txt['ytcard_api_key_sub'] = 'Create one in the Google Cloud Console (enable &quot;YouTube Data API v3&quot;). Restrict the key to that API, and to this server\'s IP address or to this forum\'s web address.';
$txt['ytcard_click_to_play'] = 'Only load the YouTube player when someone presses play';
$txt['ytcard_click_to_play_sub'] = 'Recommended. Shows a picture of the video first. Topics load much faster, and YouTube\'s player doesn\'t run for people who aren\'t watching.';
$txt['ytcard_show_description'] = 'Show the video description';
$txt['ytcard_show_comments'] = 'Show comments';
$txt['ytcard_show_comments_sub'] = 'External YouTube comments cannot be moderated by forum staff. Disabled by default on new installations.';
$txt['ytcard_comments_on_demand'] = 'Only fetch comments when someone asks to see them';
$txt['ytcard_comments_on_demand_sub'] = 'Recommended. Adds a Show comments button, and uses much less of your YouTube API quota.';
$txt['ytcard_api_error'] = 'YouTube Video Card: %s request failed (HTTP %d; reason: %s).';
$txt['ytcard_member_customise'] = 'Allow members to customise their video cards';
$txt['ytcard_member_customise_desc'] = 'Adds YouTube Video Card to Modify Profile. The forum-wide settings always take priority.';
$txt['ytcard_show_avatars'] = 'Show commenter profile pictures';
$txt['ytcard_show_avatars_sub'] = 'Loads small images from Google\'s servers in the visitor\'s browser.';
$txt['ytcard_comment_count'] = 'Number of comments to show';
$txt['ytcard_comment_count_sub'] = 'Between 1 and 100.';
$txt['ytcard_comment_order'] = 'Comment order';
$txt['ytcard_order_relevance'] = 'Top comments';
$txt['ytcard_order_time'] = 'Newest first';
$txt['ytcard_cache_hours'] = 'Cache video details for';
$txt['ytcard_hours'] = 'hours';
$txt['ytcard_cache_hours_sub'] = 'Changing the API key clears the cache. A longer cache uses less of your daily YouTube API quota.';
$txt['ytcard_credits'] = 'YouTube Video Card %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';

// Cards
$txt['ytcard_loading'] = 'Loading video details…';
$txt['ytcard_watch_on_youtube'] = 'Watch on YouTube';
$txt['ytcard_play'] = 'Play video';
$txt['ytcard_more_on_youtube'] = 'See the description and comments on YouTube';
$txt['ytcard_show_more'] = 'Show more';
$txt['ytcard_show_less'] = 'Show less';
$txt['ytcard_show_comments'] = 'Show comments';
$txt['ytcard_comments'] = 'Comments';
$txt['ytcard_all_comments'] = 'See all comments on YouTube';
$txt['ytcard_no_comments'] = 'No comments yet.';
$txt['ytcard_comments_disabled'] = 'Comments are turned off for this video.';
$txt['ytcard_comments_error'] = 'Comments could not be loaded right now.';
$txt['ytcard_views'] = '%s views';
$txt['ytcard_likes'] = '%s likes';
$txt['ytcard_replies'] = '%s replies';


$txt['ytcard_profile_title'] = 'YouTube Video Card';
$txt['ytcard_profile_intro'] = 'Choose what appears with embedded YouTube videos. Administrator restrictions always take priority.';
$txt['ytcard_pref_description'] = 'Show video descriptions';
$txt['ytcard_pref_comments'] = 'Show comments';
$txt['ytcard_pref_avatars'] = 'Show commenter profile pictures';
$txt['ytcard_pref_stats'] = 'Show video views and likes';
$txt['ytcard_pref_limit'] = 'Maximum comments per video';
$txt['ytcard_pref_saved'] = 'Your YouTube card preferences have been saved.';
$txt['ytcard_pref_admin_limit'] = 'Administrator maximum: %d comments per video.';
