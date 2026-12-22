<?php
// BoredSkull API & Webhooks 1.1.0 - English. ISC licence.

$txt['bsapi_title'] = 'API & Webhooks';
$txt['bsapi_desc'] = 'A REST API for your forum and the BoredSkull ecosystem, with signed webhooks. Every key acts as a real member and can never do more than that member is allowed to.';
$txt['bsapi_profile_title'] = 'API keys';
$txt['bsapi_credits'] = 'API &amp; Webhooks %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';
$txt['bsapi_profile_help'] = 'Personal keys let apps and scripts use the forum as you. A key can only do what you can do, limited further by the scopes you tick. Treat keys like passwords. API address:';

// Scheduled task
$txt['scheduled_task_bsapi_deliver'] = 'API & Webhooks deliveries';
$txt['scheduled_task_desc_bsapi_deliver'] = 'Sends queued webhook deliveries and retries failed ones. New events bring it forward, so it doesn\'t need to run more often.';

// Automation Rules bridge
$txt['bsapi_bsar_trigger'] = 'API: external event';

// Tabs
$txt['bsapi_tab_overview'] = 'Overview';
$txt['bsapi_tab_keys'] = 'API keys';
$txt['bsapi_tab_webhooks'] = 'Webhooks';
$txt['bsapi_tab_log'] = 'Request log';
$txt['bsapi_tab_modules'] = 'Ecosystem & Federation';
$txt['bsapi_tab_settings'] = 'Settings';

// Scopes
$txt['bsapi_scope_read'] = 'Read boards, topics and posts the owner can see';
$txt['bsapi_scope_read_members'] = 'Read the member list and public profiles';
$txt['bsapi_scope_write_posts'] = 'Start topics, reply, like, and edit or delete posts';
$txt['bsapi_scope_read_pm'] = 'Read the owner\'s personal messages and mark them read';
$txt['bsapi_scope_write_pm'] = 'Send personal messages';
$txt['bsapi_scope_alerts'] = 'See the owner\'s alerts and unread topics, and mark them read';
$txt['bsapi_scope_moderate'] = 'Moderate: approve, lock, stick, move and remove topics, where the owner may';
$txt['bsapi_scope_federation'] = 'Federation status and federated posting';
$txt['bsapi_scope_automation'] = 'Send events to Automation Rules';

// Events
$txt['bsapi_ev_topic_created'] = 'Topic created';
$txt['bsapi_ev_post_created'] = 'Post created';
$txt['bsapi_ev_post_edited'] = 'Post edited';
$txt['bsapi_ev_post_deleted'] = 'Post deleted';
$txt['bsapi_ev_topic_deleted'] = 'Topic deleted';
$txt['bsapi_ev_post_pending'] = 'Post waiting for approval (needs "private boards" ticked)';
$txt['bsapi_ev_post_liked'] = 'Post liked';
$txt['bsapi_ev_member_registered'] = 'Member registered';
$txt['bsapi_ev_member_deleted'] = 'Member deleted';
$txt['bsapi_ev_federation_follow'] = 'Remote account followed';
$txt['bsapi_ev_federation_unfollow'] = 'Remote account unfollowed';
$txt['bsapi_ev_federation_inbound_post'] = 'Post received from the fediverse';
$txt['bsapi_ev_federation_boost'] = 'Post boosted';
$txt['bsapi_ev_federation_delivery_failed'] = 'Outgoing delivery failed';
$txt['bsapi_ev_qa_question_asked'] = 'Question asked';
$txt['bsapi_ev_qa_answer_accepted'] = 'Answer accepted';
$txt['bsapi_ev_solved_topic_solved'] = 'Topic solved';
$txt['bsapi_ev_trust_level_changed'] = 'Trust level changed';
$txt['bsapi_ev_clubs_member_joined'] = 'Member joined a club';
$txt['bsapi_ev_clubs_club_created'] = 'Club created';
$txt['bsapi_ev_events_rsvp'] = 'Event RSVP';
$txt['bsapi_ev_gallery_item_added'] = 'Gallery item added';
$txt['bsapi_ev_downloads_file_added'] = 'Download added';
$txt['bsapi_ev_classifieds_listing_created'] = 'Listing created';
$txt['bsapi_ev_blogs_entry_published'] = 'Blog entry published';
$txt['bsapi_ev_reactions_received'] = 'Reactions received';
$txt['bsapi_ev_forms_submitted'] = 'Topic form submitted';
$txt['bsapi_ev_automation_rule_done'] = 'Automation rule completed';
$txt['bsapi_ev_wiki_edited'] = 'Wiki post edited';
$txt['bsapi_ev_member_status_changed'] = 'Member changed their status';
$txt['bsapi_ev_reply_email_received'] = 'Email reply received';
$txt['bsapi_ev_reply_email_published'] = 'Email reply posted';
$txt['bsapi_ev_store_order_created'] = 'Order placed';
$txt['bsapi_ev_store_order_paid'] = 'Order paid';
$txt['bsapi_ev_store_order_fulfilled'] = 'Order completed';
$txt['bsapi_ev_store_order_cancelled'] = 'Order cancelled';
$txt['bsapi_ev_store_order_refunded'] = 'Order refunded';
$txt['bsapi_ev_ads_order_created'] = 'Ad order placed';
$txt['bsapi_ev_ads_order_paid'] = 'Ad order paid';
$txt['bsapi_ev_ads_order_cancelled'] = 'Ad order cancelled';
$txt['bsapi_ev_ads_order_refunded'] = 'Ad order refunded';
$txt['bsapi_ev_ads_campaign_review'] = 'Campaign waiting for review';
$txt['bsapi_ev_ads_campaign_live'] = 'Campaign started';
$txt['bsapi_ev_ads_campaign_rejected'] = 'Campaign rejected';
$txt['bsapi_ev_ads_campaign_expiring'] = 'Campaign ending soon';
$txt['bsapi_ev_ads_campaign_expired'] = 'Campaign ended';
$txt['bsapi_ev_ads_share_review'] = 'Ad share waiting for review';

// Module names for reserved events
$txt['bsapi_mod_federation'] = 'Federation';
$txt['bsapi_mod_qa'] = 'Q&A';
$txt['bsapi_mod_solved'] = 'Solved Pro';
$txt['bsapi_mod_trust'] = 'Trust Levels';
$txt['bsapi_mod_clubs'] = 'Clubs';
$txt['bsapi_mod_events'] = 'Event Manager';
$txt['bsapi_mod_gallery'] = 'Media Gallery';
$txt['bsapi_mod_downloads'] = 'Downloads';
$txt['bsapi_mod_classifieds'] = 'Classifieds';
$txt['bsapi_mod_blogs'] = 'Blogs Pro';
$txt['bsapi_mod_reactions'] = 'Enhanced Reactions';
$txt['bsapi_mod_forms'] = 'Topic Forms';
$txt['bsapi_mod_automation'] = 'Automation Rules';
$txt['bsapi_mod_wiki'] = 'Wiki Posts';
$txt['bsapi_mod_status'] = 'Custom User Status';
$txt['bsapi_mod_reply_email'] = 'Reply by Email';
$txt['bsapi_mod_store'] = 'Skull Store';
$txt['bsapi_mod_ads'] = 'AdPro';

// Overview
$txt['bsapi_off_notice'] = 'The API is switched off. Turn it on under Settings.';
$txt['bsapi_base_url'] = 'API address';
$txt['bsapi_requests_24h'] = 'Requests, last 24 hours';
$txt['bsapi_requests_line'] = '%1$d in total: %2$d OK, %3$d refused, %4$d rate limited, %5$d errors';
$txt['bsapi_active_keys'] = 'Active keys';
$txt['bsapi_active_hooks'] = 'Active webhooks';
$txt['bsapi_queue_line'] = '%1$d waiting, %2$d failed today';
$txt['bsapi_bridge_federation'] = 'Federation';
$txt['bsapi_bridge_automation'] = 'Automation Rules';
$txt['bsapi_connected'] = 'Connected';
$txt['bsapi_not_connected'] = 'Not connected (needs a Federation version that registers with the API)';
$txt['bsapi_not_installed'] = 'Not installed';
$txt['bsapi_modules_registered'] = 'Registered modules';
$txt['bsapi_none'] = 'None';
$txt['bsapi_none_yet'] = 'Nothing yet.';
$txt['bsapi_openapi'] = 'API description';
$txt['bsapi_openapi_help'] = 'OpenAPI 3.1, always public. Import it into Postman, Insomnia or a code generator.';
$txt['bsapi_quick_start'] = 'Quick start';
$txt['bsapi_quick_start_help'] = 'Create a key under API keys, then try it. Add an Idempotency-Key header to POST, PATCH and DELETE requests so a retry never posts twice.';
$txt['bsapi_top_routes'] = 'Busiest endpoints, last 24 hours';
$txt['bsapi_route'] = 'Endpoint';
$txt['bsapi_requests'] = 'Requests';

// Keys
$txt['bsapi_create_app_key'] = 'Create an app key';
$txt['bsapi_app_key_help'] = 'App keys are for integrations you run: bots, sites, sync scripts. Give each one its own service account as the owner, with only the forum permissions it needs. The key can never exceed the owner\'s permissions.';
$txt['bsapi_key_name'] = 'Name';
$txt['bsapi_key_name_help'] = 'So you know what it is for, e.g. "Phone app" or "Discord bot".';
$txt['bsapi_owner'] = 'Owner';
$txt['bsapi_owner_id'] = 'Owner';
$txt['bsapi_member_keys_off'] = 'Personal keys are switched off under Settings, so the ones listed here don\'t work.';
$txt['bsapi_owner_help'] = 'A member\'s name or ID. The key acts as this member.';
$txt['bsapi_expires'] = 'Expires';
$txt['bsapi_expires_days'] = 'Expires after (days)';
$txt['bsapi_zero_never'] = '0 = never';
$txt['bsapi_ip_allow'] = 'Allowed IP addresses';
$txt['bsapi_ip_help'] = 'Optional. IPv4 or IPv6 addresses or ranges, comma separated, e.g. 203.0.113.10, 198.51.100.0/24, 2001:db8::/32.';
$txt['bsapi_rate_key'] = 'Requests per minute';
$txt['bsapi_zero_default'] = '0 = forum default';
$txt['bsapi_scopes'] = 'Scopes';
$txt['bsapi_core'] = 'Core';
$txt['bsapi_app_only'] = 'app keys only';
$txt['bsapi_create_key'] = 'Create key';
$txt['bsapi_token_once'] = 'Copy this key now. It will not be shown again.';
$txt['bsapi_token_label'] = 'New API key';
$txt['bsapi_no_keys'] = 'No keys yet.';
$txt['bsapi_last_used'] = 'Last used';
$txt['bsapi_never'] = 'Never';
$txt['bsapi_revoked'] = 'Revoked';
$txt['bsapi_revoke'] = 'Revoke';
$txt['bsapi_delete'] = 'Delete';
$txt['bsapi_confirm'] = 'Confirm';
$txt['bsapi_kind_app'] = 'App';
$txt['bsapi_kind_member'] = 'Personal';
$txt['bsapi_days_n'] = '%1$d days';
$txt['bsapi_edit_key'] = 'Edit key';
$txt['bsapi_expires_date_help'] = 'Leave empty for never.';
$txt['bsapi_regenerate'] = 'New secret';
$txt['bsapi_regenerate_help'] = 'Replaces the key: the old one stops working at once. Tick Confirm first.';

// Webhooks
$txt['bsapi_hooks_help'] = 'Webhooks send events to other services as they happen. Each request is signed: X-BSAPI-Signature is sha256=HMAC(secret, X-BSAPI-Timestamp + "." + body). HTTPS on port 443 to public addresses only.';
$txt['bsapi_add_hook'] = 'Add webhook';
$txt['bsapi_edit_hook'] = 'Edit webhook';
$txt['bsapi_hook_name'] = 'Webhook';
$txt['bsapi_hook_url'] = 'URL';
$txt['bsapi_url_help'] = 'https:// only. Redirects are not followed.';
$txt['bsapi_format'] = 'Format';
$txt['bsapi_format_json'] = 'JSON (full event)';
$txt['bsapi_format_discord'] = 'Discord';
$txt['bsapi_format_slack'] = 'Slack';
$txt['bsapi_secret'] = 'Signing secret';
$txt['bsapi_secret_help'] = 'Use this to check that requests came from your forum.';
$txt['bsapi_rotate'] = 'Make a new secret when saving';
$txt['bsapi_events'] = 'Events';
$txt['bsapi_events_help'] = 'BoredSkull mod events are sent once that mod raises them.';
$txt['bsapi_boards'] = 'Only these boards';
$txt['bsapi_boards_help'] = 'Leave empty for all boards. Events without a board are always sent.';
$txt['bsapi_private'] = 'Private boards';
$txt['bsapi_private_help'] = 'Off: only events from boards guests can see are sent.';
$txt['bsapi_private_label'] = 'Also send events from boards guests cannot see';
$txt['bsapi_last_delivery'] = 'Last delivery';
$txt['bsapi_fail_count'] = '%1$d failures in a row (switched off at 25)';
$txt['bsapi_enabled'] = 'Enabled';
$txt['bsapi_edit'] = 'Edit';
$txt['bsapi_log'] = 'Log';
$txt['bsapi_ping'] = 'Send test';
$txt['bsapi_enable'] = 'Enable';
$txt['bsapi_disable'] = 'Disable';
$txt['bsapi_deliveries'] = 'Recent deliveries';
$txt['bsapi_retry_help'] = 'Failed deliveries are retried after 1 minute, 5 minutes, 30 minutes and 2 hours, then marked failed. If the other side asks us to slow down (HTTP 429), we wait as long as it says. Receivers can use X-BSAPI-Delivery to ignore repeats.';
$txt['bsapi_event'] = 'Event';
$txt['bsapi_status'] = 'Status';
$txt['bsapi_attempts'] = 'Attempts';
$txt['bsapi_time'] = 'Queued';
$txt['bsapi_next_try'] = 'Next try';
$txt['bsapi_redeliver'] = 'Redeliver';
$txt['bsapi_payload'] = 'Payload';
$txt['bsapi_st_pending'] = 'Waiting';
$txt['bsapi_st_sending'] = 'Sending';
$txt['bsapi_st_sent'] = 'Delivered';
$txt['bsapi_st_failed'] = 'Failed';
$txt['bsapi_yes'] = 'Yes';
$txt['bsapi_no'] = 'No';

// Request log
$txt['bsapi_log_help'] = 'The last 100 API requests. Kept for 14 days.';
$txt['bsapi_log_key'] = 'Key';
$txt['bsapi_when'] = 'Time';
$txt['bsapi_all'] = 'All';
$txt['bsapi_no_key'] = 'No key (public)';
$txt['bsapi_filter'] = 'Filter';
$txt['bsapi_log_st_ok'] = 'OK (2xx/3xx)';
$txt['bsapi_log_st_client'] = 'Refused (4xx)';
$txt['bsapi_log_st_limited'] = 'Rate limited (429)';
$txt['bsapi_log_st_server'] = 'Errors (5xx)';

// Modules
$txt['bsapi_bridges'] = 'Bridges';
$txt['bsapi_federation_help'] = 'Lets API posts federate ("federate": true), exposes Federation status and sends federation.* webhook events.';
$txt['bsapi_automation_help'] = 'POST /v1/automation/events starts Automation Rules that use the "API: external event" trigger.';
$txt['bsapi_modules_help'] = 'BoredSkull mods add their own endpoints, scopes and events here when installed. Switch a module off to hide its endpoints and scopes.';
$txt['bsapi_module'] = 'Module';
$txt['bsapi_routes'] = 'Endpoints';
$txt['bsapi_always'] = 'Always';
$txt['bsapi_no_modules'] = 'No modules have registered yet.';
$txt['bsapi_reserved_events'] = 'Reserved ecosystem events';
$txt['bsapi_reserved_help'] = 'Webhooks can subscribe to these now. They start arriving once each mod calls BSAPI_event().';

// Settings
$txt['bsapi_set_enabled'] = 'Turn on the API';
$txt['bsapi_set_webhooks'] = 'Turn on webhooks';
$txt['bsapi_set_public'] = 'Allow reading without a key';
$txt['bsapi_set_public_help'] = 'Only boards guests can see, read-only, rate limited per IP address.';
$txt['bsapi_set_rate_default'] = 'Requests per minute per key';
$txt['bsapi_set_rate_public'] = 'Requests per minute per IP without a key';
$txt['bsapi_set_member_keys'] = 'Let members create personal keys';
$txt['bsapi_set_member_groups'] = 'Groups allowed personal keys';
$txt['bsapi_set_member_groups_help'] = 'None selected = all members.';
$txt['bsapi_set_max_keys'] = 'Personal keys per member';
$txt['bsapi_set_cors'] = 'Browser apps (CORS)';
$txt['bsapi_set_cors_help'] = 'Websites allowed to call the API from a browser, one per line, e.g. https://app.example.com. * allows any site. Keys are never sent as cookies, so this cannot be used to act as a logged-in member.';
$txt['bsapi_set_pretty'] = 'Short API address (optional)';
$txt['bsapi_set_pretty_help'] = 'Only if you added the rewrite rule from the README, e.g. https://example.com/api';
$txt['bsapi_save'] = 'Save';
$txt['bsapi_saved'] = 'Saved.';

// Errors
$txt['bsapi_err_generic'] = 'That could not be saved.';
$txt['bsapi_err_scopes'] = 'Choose at least one scope.';
$txt['bsapi_err_name'] = 'A name (up to 80 characters) is required.';
$txt['bsapi_err_ip'] = 'Allowed IP addresses must be addresses like 203.0.113.10 or ranges like 198.51.100.0/24 or 2001:db8::/32.';
$txt['bsapi_err_ip_long'] = 'That is too many IP addresses (up to 255 characters). Try a range instead.';
$txt['bsapi_err_owner'] = 'There is no active member with that name or ID.';
$txt['bsapi_err_owner_two'] = 'More than one member has that name. Use the member ID instead.';
$txt['bsapi_err_confirm'] = 'Tick Confirm first.';
$txt['bsapi_err_url'] = 'The URL must start with https:// and use port 443.';
$txt['bsapi_err_events'] = 'Choose at least one event.';
$txt['bsapi_err_base'] = 'The short API address must be a full http(s) address.';
$txt['bsapi_err_cors'] = 'Browser app addresses must look like https://app.example.com (no path), or *.';
$txt['bsapi_err_date'] = 'The expiry date must be a real date.';
$txt['bsapi_err_max'] = 'You have reached the maximum number of personal keys. Revoke one first.';
