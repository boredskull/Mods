<?php
/**
 * Bot Insights - English language strings
 *
 * @package BotInsights
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.4.1
 */

if (!defined('SMF'))
	die('No direct access...');

$txt['bi_credits'] = 'Bot Insights %s %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';

$txt['bi_title'] = 'Bot Insights';
$txt['bi_overview'] = 'Overview';
$txt['bi_content'] = 'Content';
$txt['bi_money'] = 'Monetisation';
$txt['bi_robots'] = 'Robots.txt';
$txt['bi_cloud'] = 'Cloudflare';
$txt['bi_settings'] = 'Settings';
$txt['bi_desc'] = 'Which crawlers visit your forum, what they read, and how they are verified, blocked or rate-limited. Only daily totals are stored: no IP addresses or user agents.';
$txt['bi_content_desc'] = 'The topics and boards crawlers request most, and how much of it is AI traffic.';
$txt['bi_money_desc'] = 'An illustrative estimate of what AI crawling could be worth. No payment service is connected.';
$txt['bi_robots_desc'] = 'Build robots.txt rules to ask crawlers to stay away. Well-behaved crawlers follow them; use blocking in Settings for the rest.';
$txt['bi_cloud_desc'] = 'Optional: what each crawler asked Cloudflare for, next to what reached the forum.';
$txt['bi_settings_desc'] = 'Tracking, DNS verification, blocking and rate limits per crawler, custom crawlers and the monetisation assumptions.';

$txt['bi_type_search'] = 'Search';
$txt['bi_type_training'] = 'AI training';
$txt['bi_type_ai_search'] = 'AI search';
$txt['bi_type_ai_user'] = 'AI assistant';
$txt['bi_type_seo'] = 'SEO tool';
$txt['bi_type_social'] = 'Link preview';
$txt['bi_type_other'] = 'Other';

$txt['bi_period_label'] = 'Period';
$txt['bi_days_1'] = 'Today';
$txt['bi_days_7'] = '7 days';
$txt['bi_days_30'] = '30 days';
$txt['bi_days_90'] = '90 days';
$txt['bi_days_365'] = '1 year';
$txt['bi_category'] = 'Category';
$txt['bi_all'] = 'All';
$txt['bi_clear_filter'] = 'Clear filter';

// Overview
$txt['bi_total'] = 'Crawler requests';
$txt['bi_vs_prev'] = 'vs previous period';
$txt['bi_ai'] = 'AI crawler requests';
$txt['bi_share_of_all'] = '%1$s%% of all crawler requests';
$txt['bi_verified_card'] = 'Passed DNS verification';
$txt['bi_verify_off_hint'] = 'Turn on DNS verification in Settings';
$txt['bi_failed_n'] = '%1$s claims failed';
$txt['bi_enforced'] = 'Blocked or rate-limited';
$txt['bi_enforced_sub'] = '%1$s blocked, %2$s rate-limited';
$txt['bi_crawlers'] = 'Different crawlers';
$txt['bi_top_is'] = 'Busiest: %1$s';
$txt['bi_empty'] = 'No crawler activity recorded for this period yet.';
$txt['bi_daily'] = 'Requests per day';
$txt['bi_by_crawler'] = 'By crawler';
$txt['bi_export'] = 'Export CSV';
$txt['bi_bot'] = 'Crawler';
$txt['bi_hits'] = 'Requests';
$txt['bi_share'] = 'Share';
$txt['bi_verified'] = 'DNS verified';
$txt['bi_blocked_col'] = 'Blocked / limited';
$txt['bi_last_seen'] = 'Last seen';
$txt['bi_failed_title'] = 'Requests that claimed to be this crawler but failed DNS verification (likely impostors)';
$txt['bi_failed_short'] = 'failed';
$txt['bi_warning'] = 'Crawlers are identified by the user agent they send, which anyone can fake. DNS verification confirms the main search crawlers; for the rest a name is a claim, not proof. Counts are requests reaching the forum (guests only), not unique visitors. Dates are UTC.';

// Content
$txt['bi_content_split'] = '%1$s requests were for boards and topics; %2$s were for other pages (board index, profiles, search, feeds and so on).';
$txt['bi_top_topics'] = 'Most crawled topics';
$txt['bi_top_boards'] = 'Most crawled boards';
$txt['bi_topic'] = 'Topic';
$txt['bi_board'] = 'Board';
$txt['bi_ai_short'] = 'AI';
$txt['bi_topic_n'] = 'Topic #%1$d (deleted)';
$txt['bi_board_n'] = 'Board #%1$d';
$txt['bi_crawlers_n'] = '%1$d different crawlers';

// Money
$txt['bi_estimate'] = 'Illustrative value for the period';
$txt['bi_money_basis'] = 'Based on %1$s requests, assuming %2$s%% are paid at %3$s each.';
$txt['bi_per_month'] = 'At this rate, per month';
$txt['bi_per_month_sub'] = 'Period average scaled to 30 days';
$txt['bi_disclaimer'] = 'This is a projection, not income. No billing or payment service is connected.';
$txt['bi_change_assumptions'] = 'Change the assumptions';
$txt['bi_value'] = 'Value';

// Robots
$txt['bi_robots_which'] = 'Crawlers to ask to stay away';
$txt['bi_pick_ai'] = 'AI training and AI search';
$txt['bi_pick_seo'] = 'SEO tools';
$txt['bi_pick_none'] = 'Clear';
$txt['bi_robots_tokens'] = 'AI opt-out tokens';
$txt['bi_robots_tokens_help'] = 'These aren\'t crawlers: they tell Google and Apple not to use your content for AI, while normal search indexing continues.';
$txt['bi_robots_rules'] = 'Rules';
$txt['bi_robots_all'] = 'Disallow the whole site';
$txt['bi_robots_paths'] = 'Disallow only these paths (one per line):';
$txt['bi_robots_delay'] = 'Crawl-delay (seconds, 0 = none; not supported by Google)';
$txt['bi_robots_generate'] = 'Generate';
$txt['bi_robots_output'] = 'Add this to robots.txt';
$txt['bi_robots_none'] = 'Choose at least one crawler or token.';
$txt['bi_copy'] = 'Copy';
$txt['bi_copied'] = 'Copied';
$txt['bi_download'] = 'Download';
$txt['bi_robots_help'] = 'Add these lines to the robots.txt at the root of your domain, keeping your existing rules. This page doesn\'t change any files. robots.txt is a request: well-behaved crawlers honour it, others ignore it.';

// Cloudflare
$txt['bi_cf_configuration'] = 'Cloudflare configuration';
$txt['bi_cf_analytics'] = 'Analytics';
$txt['bi_cf_token'] = 'Cloudflare API token';
$txt['bi_cf_token_help'] = 'Paste a zone-scoped, read-only Analytics token. Leave blank to keep the existing token. It is saved in a private, owner-only file outside the web root, never displayed again.';
$txt['bi_cf_source_environment'] = 'Server environment';
$txt['bi_cf_source_saved'] = 'Private file';
$txt['bi_cf_source_none'] = 'Not configured';
$txt['bi_cf_environment_help'] = 'Your server already provides a token (BOT_INSIGHTS_CF_TOKEN), so there is nothing to paste here. Enter the zone ID and choose Save & verify. To enter a token here instead, remove that variable from the server first.';
$txt['bi_cf_save_verify'] = 'Save & verify';
$txt['bi_cf_remove'] = 'Remove saved token';
$txt['bi_cf_remove_confirm'] = 'Remove the locally saved Cloudflare token? This does not revoke it at Cloudflare or remove an environment variable.';
$txt['bi_cf_verified'] = 'Cloudflare verified access to the selected zone. Configuration saved.';
$txt['bi_cf_removed'] = 'The locally saved Cloudflare token was removed. Revoke it in Cloudflare if no longer needed.';
$txt['bi_cf_err_storage'] = 'A safe, writable private account directory could not be established. No token was saved. Set BOT_INSIGHTS_CF_TOKEN in the server environment or ask your host for help.';
$txt['bi_cf_err_remove'] = 'The private token file could not be removed. Check permissions or revoke the token at Cloudflare.';
$txt['bi_cf_err_https'] = 'Use an HTTPS forum connection to save or remove credentials. If the forum already uses HTTPS, the connection between Cloudflare and your server may not: set SSL/TLS to Full (strict) in Cloudflare, not Flexible.';
$txt['bi_cf_err_format'] = 'The token format is invalid. Paste only the API token, not a curl command or authorization header.';
$txt['bi_cf_err_environment'] = 'Remove the server-managed token before saving a different one here.';
$txt['bi_cloud_err_rate'] = 'Cloudflare is rate-limiting API requests. Wait and try again.';
$txt['bi_cf_settings_link'] = 'Manage the zone ID and API token in the dedicated Cloudflare tab.';
$txt['bi_cloud_chk_token'] = 'API token';
$txt['bi_cloud_chk_zone'] = 'Zone ID';
$txt['bi_cloud_chk_curl'] = 'PHP cURL extension';
$txt['bi_cloud_help'] = 'Use a zone-scoped token with Analytics Read permission. Tokens are never saved in the forum database.';
$txt['bi_fetch'] = 'Fetch analytics';
$txt['bi_cloud_refresh'] = 'Ignore the 10-minute cache';
$txt['bi_cloud_error'] = 'Analytics unavailable.';
$txt['bi_cloud_err_token'] = 'No API token: enter a token here or set BOT_INSIGHTS_CF_TOKEN in the server environment.';
$txt['bi_cloud_err_zone'] = 'No valid zone ID: enter the 32-character zone ID from your Cloudflare dashboard.';
$txt['bi_cloud_err_curl'] = 'The PHP cURL extension is not installed.';
$txt['bi_cloud_err_connect'] = 'Could not connect to Cloudflare.';
$txt['bi_cloud_err_auth'] = 'Cloudflare refused the token. Check it has Analytics Read permission for this zone.';
$txt['bi_cloud_err_api'] = 'Cloudflare returned an error. The analytics dataset may not be available on this plan.';
$txt['bi_cloud_err_nozone'] = 'Cloudflare found no zone with this ID that the token can read. Check the zone ID, and that the token covers that zone.';
$txt['bi_cf_err_lost'] = 'SMF asked for your password again, so the token wasn\'t passed on and nothing was saved. Please paste it once more.';
$txt['bi_cf_day'] = 'Crawlers for';
$txt['bi_cf_day_yesterday'] = 'yesterday';
$txt['bi_cf_day_today'] = 'today so far';
$txt['bi_cf_hosts'] = 'All requests by hostname, last 24 hours';
$txt['bi_cf_crawlers'] = 'Crawlers at Cloudflare and at the forum';
$txt['bi_cf_crawlers_sum'] = 'Cloudflare had %1$s crawler requests for the forum. The forum itself counted %2$s.';
$txt['bi_cf_crawlers_note'] = 'Days are UTC. Cloudflare\'s figures are estimates from a sample, for the 5,000 most common combinations of user agent and result, and include files the forum never sees, such as images and style sheets. "Refused" is every 401, 402, 403 and 429, whether Cloudflare or the forum sent it.';
$txt['bi_cf_crawlers_failed'] = 'The crawler comparison isn\'t available.';
$txt['bi_cf_at'] = 'At Cloudflare';
$txt['bi_cf_refused'] = 'Refused';
$txt['bi_cf_sent'] = 'Data sent';
$txt['bi_cf_here'] = 'Reached the forum';
$txt['bi_cf_around'] = 'More here than at Cloudflare: it may be going straight to your server';
$txt['bi_cf_proxy_ok'] = 'The forum sees visitors\' own IP addresses';
$txt['bi_cf_proxy_bad'] = 'The forum sees Cloudflare\'s IP addresses instead of visitors\' own';
$txt['bi_cf_proxy_none'] = 'This page didn\'t come through Cloudflare, so visitors\' IP addresses can\'t be checked';
$txt['bi_cf_proxy_title'] = 'The forum sees Cloudflare\'s IP addresses instead of visitors\' own.';
$txt['bi_cf_proxy_help'] = 'Until that is fixed, DNS verification is skipped for requests that come through Cloudflare, and rate limits count visitors together. In SMF\'s security settings, set the Reverse Proxy IP Header to CF-Connecting-IP and paste the addresses below into Reverse Proxy Servers IPs.';
$txt['bi_cf_proxy_where'] = 'Open SMF\'s security settings';
$txt['bi_cf_proxy_ranges'] = 'Cloudflare\'s IP addresses';
$txt['bi_host'] = 'Hostname';
$txt['bi_requests_24h'] = 'Requests (24 h)';

// Settings
$txt['bi_saved'] = 'Settings saved.';
$txt['bi_general'] = 'General';
$txt['bi_disabled'] = 'Pause tracking and enforcement';
$txt['bi_disabled_sub'] = 'Stops counting, blocking and rate limiting. Existing statistics are kept.';
$txt['bi_verify'] = 'Verify search crawlers by DNS';
$txt['bi_verify_sub'] = 'Forward-confirmed reverse DNS for crawlers marked "Supported" below. Each crawler and IP is checked at most once a day.';
$txt['bi_block_spoofed'] = 'Block requests that fail DNS verification';
$txt['bi_block_spoofed_sub'] = 'Anything claiming to be Googlebot, bingbot and so on without passing the check gets HTTP 403. Turns on DNS verification. If the name servers don\'t answer, nobody is blocked.';
$txt['bi_retention'] = 'Keep topic and board details for';
$txt['bi_days_unit'] = 'days';
$txt['bi_controls'] = 'Crawlers';
$txt['bi_dns'] = 'DNS check';
$txt['bi_dns_yes'] = 'Supported';
$txt['bi_block'] = 'Block (403)';
$txt['bi_limit'] = 'Rate limit';
$txt['bi_per_min'] = 'per minute';
$txt['bi_block_x'] = 'Block %1$s';
$txt['bi_limit_x'] = 'Rate limit for %1$s';
$txt['bi_unknown_sub'] = 'Unlisted bots, scripts and empty user agents';
$txt['bi_limit_help'] = 'Over the limit gets HTTP 429 with Retry-After. An empty box has no limit of its own: searches, attachments and print pages then count towards browsing. 0 means never limit. If the forum sits behind a proxy or CDN, set up SMF\'s reverse-proxy settings so real IP addresses are used.';
$txt['bi_custom'] = 'Custom crawlers';
$txt['bi_custom_help'] = 'One per line: Name | text to find in the user agent | category. Categories: search, training, ai_search, ai_user, seo, social, other. Up to 50. If several crawlers match, the longest text wins.';
$txt['bi_currency'] = 'Currency symbol';
$txt['bi_price'] = 'Price per paid request';
$txt['bi_percent'] = 'Share of requests assumed paid (%)';
$txt['bi_paid_types'] = 'Count these categories';
$txt['bi_zone'] = 'Cloudflare zone ID';
$txt['bi_zone_help'] = 'Found on the zone\'s overview page in Cloudflare. Enter the ID for the same zone your API token can read.';
$txt['bi_expand_all'] = 'Expand all';
$txt['bi_collapse_all'] = 'Collapse all';
$txt['bi_save'] = 'Save settings';
$txt['bi_reset'] = 'Delete all statistics';
$txt['bi_reset_confirm'] = 'Delete every recorded statistic? Settings are kept. This cannot be undone.';

$txt['scheduled_task_bi_prune'] = 'Bot Insights clean-up';
$txt['scheduled_task_desc_bi_prune'] = 'Adds up finished days and removes expired statistics, rate-limit counters and DNS results.';

$txt['bi_keep_totals'] = 'Keep daily totals for';
$txt['bi_limit_together'] = 'Count each crawler as a whole';
$txt['bi_limit_together_sub'] = 'Rate limits normally apply to each IP address, but big crawlers use many. With this on, all of a crawler\'s addresses share one limit.';
$txt['bi_skipped'] = 'These custom crawlers were left out. The name must be at least 2 letters and not one that\'s already listed, and the text to find at least 3:';
$txt['bi_quick_block'] = 'Tick to block';
$txt['bi_all_ai'] = 'All AI';
$txt['bi_quick_help'] = 'Nothing changes until you save. Blocking a search engine takes the forum out of its results.';
$txt['bi_ignores'] = 'Sent away by robots.txt, but still coming';

// 1.3.0
$txt['bi_load'] = 'Resource use';
$txt['bi_load_desc'] = 'How long pages take for crawlers and how much memory they need, measured on a sample of requests.';
$txt['bi_load_off'] = 'Measuring is switched off.';
$txt['bi_load_on'] = 'Turn it on in Settings';
$txt['bi_load_none'] = 'Nothing has been measured for this period yet.';
$txt['bi_load_by_page'] = 'By kind of page';
$txt['bi_load_by_bot'] = 'By crawler';
$txt['bi_load_page'] = 'Page';
$txt['bi_load_share'] = 'Share of time';
$txt['bi_load_time'] = 'Average';
$txt['bi_load_slowest'] = 'Slowest';
$txt['bi_load_memory'] = 'Memory';
$txt['bi_load_samples'] = 'Measured';
$txt['bi_load_note'] = 'Time is from the start of the request until the page is finished, so it includes waiting for the database. For attachments it can include sending the file.';
$txt['bi_page_topic'] = 'Topics';
$txt['bi_page_board'] = 'Boards';
$txt['bi_page_front'] = 'Front page';
$txt['bi_page_search'] = 'Searches';
$txt['bi_page_files'] = 'Attachments';
$txt['bi_page_print'] = 'Print pages';
$txt['bi_page_profile'] = 'Profiles';
$txt['bi_page_feed'] = 'Feeds';
$txt['bi_page_sitemap'] = 'Sitemaps';
$txt['bi_page_lists'] = 'Lists and statistics';
$txt['bi_page_login'] = 'Login and registration';
$txt['bi_page_other'] = 'Everything else';
$txt['bi_results'] = 'How requests were answered';
$txt['bi_res_ok'] = 'Page sent';
$txt['bi_res_unchanged'] = 'Not modified (304)';
$txt['bi_res_errors'] = 'Error or no access';
$txt['bi_res_blocked'] = 'Blocked (403)';
$txt['bi_res_limited'] = 'Rate-limited (429)';
$txt['bi_useful'] = 'of the requests let through were for useful addresses. The other %1$s went to forms, lists, profiles, print pages and duplicate links.';
$txt['bi_spikes'] = 'Unusually busy';
$txt['bi_spike'] = '%1$s made %2$s requests %3$s. The average day before that was %4$s, so that is %5$s times as many.';
$txt['bi_spike_new'] = '%1$s made %2$s requests %3$s, and hardly any in the two weeks before.';
$txt['bi_today'] = 'today';
$txt['bi_yesterday'] = 'yesterday';
$txt['bi_advice'] = 'Suggestions';
$txt['bi_advice_help'] = 'From the last seven days. Nothing changes until you choose it, and you can change it back in Settings. "Not now" hides a suggestion for 30 days.';
$txt['bi_adv_busy'] = '%1$s makes about %2$s requests a day, %3$d%% of all crawler traffic, with no limit. %4$d a minute for each IP address would take the peaks off.';
$txt['bi_adv_spike'] = '%1$s is unusually busy (%2$s requests in a day) and has no limit. Try %3$d a minute for each IP address.';
$txt['bi_adv_robots'] = '%1$s keeps coming although robots.txt sends it away. Blocking stops it.';
$txt['bi_adv_stubborn'] = '%1$s doesn\'t slow down when it\'s told to: %2$d%% of its requests are over the limit. Blocking it costs the server less.';
$txt['bi_adv_unblock'] = '%1$s is a search engine, and it is blocked. Your forum will drop out of its results.';
$txt['bi_adv_unlimit'] = '%1$s is a search engine, and your rate limit turned it away %2$s times. It may be missing new topics.';
$txt['bi_adv_spoofed'] = '%1$s requests claimed to be a search engine and failed the DNS check. You can block those.';
$txt['bi_adv_do_limit'] = 'Set this limit';
$txt['bi_adv_do_block'] = 'Block it';
$txt['bi_adv_do_unblock'] = 'Stop blocking it';
$txt['bi_adv_do_unlimit'] = 'Remove its limits';
$txt['bi_adv_do_spoofed'] = 'Block impostors';
$txt['bi_adv_no'] = 'Not now';
$txt['bi_adv_applied'] = 'Done. You can change it back in Settings.';
$txt['bi_adv_dismissed'] = 'Hidden for 30 days.';
$txt['bi_adv_gone'] = 'That suggestion no longer applies.';
$txt['bi_place_ok'] = 'Crawlers read %1$s, and there is a file there.';
$txt['bi_place_missing'] = 'There is no robots.txt at %1$s. If your server makes one some other way, you can ignore this.';
$txt['bi_place_misplaced'] = 'Your robots.txt is in the forum folder, %2$s, where crawlers never look. They only read %1$s. Move the file to %3$s.';
$txt['bi_place_both'] = 'Crawlers read %1$s. There is another robots.txt in the forum folder, %2$s, which they never look at.';
$txt['bi_place_unknown'] = 'This server can\'t check for the file. It has to be at %1$s: crawlers don\'t look anywhere else.';
$txt['bi_dns_later'] = 'Check new addresses after the page is sent';
$txt['bi_dns_later_sub'] = 'The crawler doesn\'t wait for the name servers. The first request from a new address is let through, even if it turns out to be an impostor.';
$txt['bi_dns_later_yes'] = 'Your server can do this.';
$txt['bi_dns_later_no'] = 'Your server can\'t do this (it needs PHP-FPM or LiteSpeed), so checks are made straight away.';
$txt['bi_dns_max'] = 'New addresses to check at most';
$txt['bi_spike_at'] = 'Point out crawlers with';
$txt['bi_spike_unit'] = 'times their usual requests (0 = never)';
$txt['bi_sample'] = 'Measure time and memory for';
$txt['bi_sample_unit'] = '% of requests (0 = off; 5 is plenty)';
$txt['bi_everyone'] = 'Everyone else';
$txt['bi_everyone_sub'] = 'For crawlers without their own number. Search engines are left out.';
$txt['bi_kind_browse'] = 'Browsing';
$txt['bi_kind_search'] = 'Searches';
$txt['bi_kind_files'] = 'Attachments';
$txt['bi_kind_print'] = 'Print pages';
