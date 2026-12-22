<?php
// Who's Replying 2.1.0: the settings page
if (!defined('SMF')) die('No direct access...');

$txt['bswr_admin_desc'] = 'Live topics: new replies, likes, reactions and edits appear without reloading, plus who is viewing and replying.';
$txt['bswr_enabled'] = 'Enable Who\'s Replying';
$txt['bswr_show_viewers'] = 'Show who is viewing';
$txt['bswr_poll_seconds'] = 'Polling interval (seconds)';
$txt['bswr_poll_explain'] = '10–60 seconds for active sharing. Quiet topics back off within the presence timeout. Read-only observation refreshes every 2–3 minutes.';
$txt['bswr_ttl_seconds'] = 'Presence timeout (seconds)';
$txt['bswr_ttl_explain'] = '60–180 seconds. Records disappear when the heartbeat stops.';
$txt['bswr_max_users'] = 'Maximum names displayed per state';
$txt['bswr_full_editor'] = 'Also track the full reply editor';
$txt['bswr_full_editor_desc'] = 'Shows the widget when replying to a topic from the full post page, and reports typing there as Replying. Not used for new topics or edits.';
$txt['bswr_allow_always'] = 'Let members choose "Always share in every topic"';
$txt['bswr_allow_always_desc'] = 'Stored per member. Members can still stop sharing in a single topic. Off means sharing is chosen per topic and tab, as before.';
$txt['bswr_profile_links'] = 'Link names to member profiles';
$txt['bswr_section_presence'] = 'Who\'s viewing and replying';
$txt['bswr_live'] = 'Show new replies live';
$txt['bswr_live_desc'] = 'Members reading a topic are told about new replies without reloading the page.';
$txt['bswr_live_mode'] = 'When new replies arrive';
$txt['bswr_live_mode_bar'] = 'Show a "new replies" bar; they appear when clicked';
$txt['bswr_live_mode_auto'] = 'Add them to the page straight away';
$txt['bswr_live_counts'] = 'Keep likes, reactions and edits up to date';
$txt['bswr_live_counts_desc'] = 'Posts on the page are redrawn when their likes, Enhanced Reactions or text change.';
$txt['bswr_live_poll'] = 'Live check interval (seconds)';
$txt['bswr_live_poll_desc'] = '10–120 seconds. One small request per open topic. It slows down when nobody touches the page, and stops after an hour. Members who share their activity get it with their heartbeat.';
$txt['bswr_live_guests'] = 'Live topics for guests too';
$txt['bswr_live_guests_desc'] = 'Off by default. Guests never appear in who\'s viewing or replying.';
$txt['bswr_sse'] = 'Use Server-Sent Events (instant updates)';
$txt['bswr_sse_desc'] = 'New replies arrive within about 3 seconds over a held-open connection. Each open topic keeps one PHP process busy while somebody is reading it, so only use this if your host allows it. Goes back to the check interval by itself if the connection is blocked.';
$txt['bswr_sse_seconds'] = 'Stream length before reconnecting (seconds)';
$txt['bswr_sse_seconds_desc'] = '10–55 seconds. Keep it below your host\'s PHP time limit.';
$txt['bswr_presence'] = 'Show who is viewing and replying';
$txt['bswr_presence_desc'] = 'Members choose whether to share their activity, as in earlier versions.';
$txt['bswr_boards'] = 'Leave these boards out';
$txt['bswr_live_mode_desc'] = 'Members can choose for themselves, or switch it off, under Look and Layout in their profile.';
$txt['bswr_live_background'] = 'Keep checking in background tabs';
$txt['bswr_live_background_desc'] = 'Every two minutes, so the number of new replies shows in the browser tab. Stops after an hour. Off means background tabs don\'t ask at all.';
