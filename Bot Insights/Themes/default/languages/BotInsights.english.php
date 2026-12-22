<?php
/**
 * Bot Insights - English language strings
 *
 * @package BotInsights
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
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
$txt['bi_cloud_desc'] = 'Optional zone-wide request totals from Cloudflare, for comparison with what reaches the forum.';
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
$txt['bi_cloud_chk_token'] = 'API token set in the server environment (BOT_INSIGHTS_CF_TOKEN)';
$txt['bi_cloud_chk_zone'] = 'Zone ID entered in Settings';
$txt['bi_cloud_chk_curl'] = 'PHP cURL extension available';
$txt['bi_cloud_help'] = 'Shows zone-wide HTTP request totals by hostname for the last 24 hours. These are all requests, not just crawlers. The token needs the Analytics Read permission and is never stored in the forum.';
$txt['bi_fetch'] = 'Fetch analytics';
$txt['bi_cloud_refresh'] = 'Ignore the 10-minute cache';
$txt['bi_cloud_error'] = 'Analytics unavailable.';
$txt['bi_cloud_err_token'] = 'No API token: set BOT_INSIGHTS_CF_TOKEN in the PHP environment.';
$txt['bi_cloud_err_zone'] = 'No valid zone ID: enter the 32-character zone ID in Settings.';
$txt['bi_cloud_err_curl'] = 'The PHP cURL extension is not installed.';
$txt['bi_cloud_err_connect'] = 'Could not connect to Cloudflare.';
$txt['bi_cloud_err_auth'] = 'Cloudflare refused the token. Check it has Analytics Read permission for this zone.';
$txt['bi_cloud_err_api'] = 'Cloudflare returned an error. The analytics dataset may not be available on this plan.';
$txt['bi_host'] = 'Hostname';
$txt['bi_requests_24h'] = 'Requests (24 h)';

// Settings
$txt['bi_saved'] = 'Settings saved.';
$txt['bi_general'] = 'General';
$txt['bi_disabled'] = 'Pause tracking and enforcement';
$txt['bi_disabled_sub'] = 'Stops counting, blocking and rate limiting. Existing statistics are kept.';
$txt['bi_verify'] = 'Verify search crawlers by DNS';
$txt['bi_verify_sub'] = 'Forward-confirmed reverse DNS for crawlers marked "Supported" below. Each crawler and IP is checked at most once a day, so the cost is small.';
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
$txt['bi_limit_help'] = 'Over the limit gets HTTP 429 with Retry-After. Empty means no limit. If the forum sits behind a proxy or CDN, set up SMF\'s reverse-proxy settings so real IP addresses are used.';
$txt['bi_custom'] = 'Custom crawlers';
$txt['bi_custom_help'] = 'One per line: Name | text to find in the user agent | category. Categories: search, training, ai_search, ai_user, seo, social, other. Up to 50. If several crawlers match, the longest text wins.';
$txt['bi_currency'] = 'Currency symbol';
$txt['bi_price'] = 'Price per paid request';
$txt['bi_percent'] = 'Share of requests assumed paid (%)';
$txt['bi_paid_types'] = 'Count these categories';
$txt['bi_zone'] = 'Cloudflare zone ID';
$txt['bi_zone_help'] = 'Found on the zone\'s overview page in Cloudflare. The API token goes in the server environment, never here.';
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
