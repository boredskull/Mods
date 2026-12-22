<?php
// AdPro 1.2.0 - English. BoredSkull, ISC licence.
if (!defined('SMF'))
	die('No direct access');

$adp_labels = array(
	// General
	'name' => 'AdPro', 'packages' => 'Ad packages', 'my_campaigns' => 'My campaigns', 'share' => 'Revenue sharing', 'admin_link' => 'AdPro admin',
	'who' => 'Looking at <a href="%1$s">advertising</a>.',
	'all' => 'All', 'save' => 'Save', 'delete' => 'Delete', 'remove' => 'Remove', 'approve' => 'Approve', 'reject' => 'Reject', 'pause' => 'Pause', 'resume' => 'Resume',
	'end' => 'End now', 'cancel' => 'Cancel order', 'show' => 'Show', 'preview' => 'Preview', 'csv' => 'Download CSV', 'none_yet' => 'Nothing yet.', 'approved' => 'Approved', 'note' => 'Note',
	'impressions' => 'impressions', 'clicks' => 'clicks', 'until' => 'until', 'no_end' => 'no end date', 'day' => 'Day', 'from' => 'From', 'to' => 'To',

	// Types, billing, states
	'type_banner' => 'Banner', 'type_text' => 'Text ad', 'type_sponsored' => 'Sponsored post', 'type_html' => 'HTML code', 'type_links' => 'Link words',
	'billing_impressions' => 'Per impressions', 'billing_clicks' => 'Per clicks', 'billing_days' => 'Per days', 'billing_flat' => 'Flat (no limit)',
	'bill_impressions' => '%s impressions', 'bill_clicks' => '%s clicks', 'bill_days' => '%s days', 'bill_flat' => 'Runs until ended',
	'state_unpaid' => 'Awaiting payment', 'state_pending_review' => 'Awaiting review', 'state_active' => 'Live', 'state_paused' => 'Paused', 'state_rejected' => 'Rejected',
	'state_expired' => 'Finished', 'state_cancelled' => 'Cancelled',
	'ostate_pending' => 'Awaiting payment', 'ostate_paid' => 'Paid', 'ostate_cancelled' => 'Cancelled', 'ostate_refunded' => 'Refunded',
	'okind_new' => 'New campaign', 'okind_renew' => 'Renewal',
	'pay_manual' => 'Manual payment', 'pay_stripe' => 'Card (Stripe)', 'pay_paypal' => 'PayPal', 'pay_free' => 'Free', 'pay_comp' => 'Complimentary',

	// Advertiser pages
	'no_packages' => 'There are no ad packages for sale right now.', 'choose_package' => 'Choose this package', 'login_to_buy' => 'Log in to advertise.', 'sold_out' => 'Sold out',
	'approval_note' => 'Ads in this package are checked by staff before they go live. You can edit them at any time.',
	'creative' => 'Your ad', 'campaign_name' => 'Campaign name', 'ad_type' => 'Ad type', 'ad_title' => 'Headline', 'ad_body' => 'Text',
	'ad_url' => 'Link to', 'keywords' => 'Words to link', 'keywords_help' => 'Up to 5, separated by commas. The first time each word appears in a post, it links to your site.',
	'image' => 'Image', 'image_help' => 'Banners: up to %1$d×%2$d pixels and %3$d KB. PNG, JPEG, GIF or WebP.',
	'html_code' => 'HTML code (staff only)', 'html_help' => 'Shown exactly as entered. Use for ad networks or house ads. Never paste code you do not trust.',
	'targeting' => 'Who sees it', 'device' => 'Devices', 'device_all' => 'All devices', 'device_mobile' => 'Mobile only', 'device_desktop' => 'Desktop only',
	'countries' => 'Countries', 'boards' => 'Only these boards', 'boards_help' => 'Leave nothing selected to show everywhere.',
	'target_groups' => 'Only these groups', 'exclude_groups' => 'Never these groups', 'guests' => 'Guests', 'regular_members' => 'Regular members',
	'days' => 'Days', 'day_1' => 'Mon', 'day_2' => 'Tue', 'day_3' => 'Wed', 'day_4' => 'Thu', 'day_5' => 'Fri', 'day_6' => 'Sat', 'day_7' => 'Sun',
	'hours' => 'Hours (forum time)', 'freq_cap' => 'Max views per visitor per day', 'weight' => 'Weight',
	'positions' => 'Positions', 'positions_help' => 'Between posts/categories: "1,3" = after #1 and #3; "*4" = every 4th. Blank uses the place default.',
	'checkout' => 'Checkout', 'start_date' => 'Start on', 'start_help' => 'Leave blank to start as soon as it is paid (and approved).', 'method' => 'Payment method',
	'place_order' => 'Place order',
	'comp' => 'Complimentary (no charge)', 'comp_short' => 'Comp', 'comp_help' => 'Runs this campaign at no cost, for example a competition prize, a partner or a house ad. It is logged with your reason and shown as complimentary in reports.',
	'comp_reason' => 'Reason', 'comp_reason_eg' => 'e.g. December competition winner', 'owner' => 'Give it to member', 'owner_eg' => 'member name (blank = house ad)',
	'no_campaigns' => 'You have no campaigns yet.', 'campaign' => 'Campaign', 'place' => 'Place', 'status' => 'Status', 'runs' => 'Runs',
	'rejected_because' => 'Not approved:', 'finish_payment' => 'Finish paying for this campaign', 'renew_for' => 'Renew for', 'renew' => 'Renew',
	'last_30_days' => 'Last 30 days', 'edit_creative' => 'Edit ad and targeting', 'edit_review_note' => 'Changes are checked by staff again before they go live.',
	'orders' => 'Orders', 'order' => 'Order', 'refunded' => 'Refunded', 'manual_wait' => 'Contact the forum team with your order number to arrange payment.',
	'pay_by_card' => 'Pay by card', 'pay_with_paypal' => 'Pay with PayPal', 'check_payment' => 'Check payment status', 'waiting_review' => 'Paid. Your ad is waiting for staff approval.',
	'manage_orders' => 'Manage orders',
	'share_intro' => 'Add your own ad code (for example your ad network code). On topics you started, it is shown instead of a forum ad %d%% of the time, once staff approve it.',
	'share_live' => 'Your code is live.', 'share_waiting' => 'Your code is waiting for staff approval.', 'share_help' => 'Saving again sends it back for approval. Clear the box and save to stop.',

	// Admin
	'admin_campaigns' => 'Campaigns', 'admin_orders' => 'Orders', 'admin_packages' => 'Packages', 'admin_places' => 'Ad places', 'admin_reports' => 'Reports',
	'admin_share' => 'Revenue sharing', 'admin_import' => 'Import', 'admin_settings' => 'Settings',
	'admin_desc' => 'Sell and run ads: approve campaigns, run complimentary ones, manage packages and places, and see reports.',
	'new_comp' => 'New complimentary campaign', 'comp_only' => 'Complimentary only', 'advertiser' => 'Advertiser', 'house' => 'House ad', 'imported' => 'Imported',
	'placement' => 'Placement and duration', 'billing' => 'Billing', 'quota' => 'Impressions or clicks', 'starts' => 'Starts', 'ends' => 'Ends',
	'reject_reason' => 'Reason (sent to the advertiser)', 'delete_confirm' => 'Delete this campaign and its statistics? Orders are kept.',
	'links_place_note' => 'Link words campaigns go in the "Link words in posts" place.', 'amount' => 'Amount', 'actions' => 'Actions', 'mark_paid' => 'Confirm payment received',
	'check_and_cancel' => 'Check with gateway and cancel', 'make_comp' => 'Make complimentary', 'refund' => 'Refund',
	'edit_package' => 'Edit package', 'new_package' => 'New package', 'package_name' => 'Name', 'description' => 'Description', 'price' => 'Price', 'ad_types' => 'Ad types allowed',
	'types_help' => 'HTML code ads are for staff only and cannot be sold.', 'quantity_help' => 'impressions, clicks or days (ignored for flat)',
	'slots' => 'Slots', 'slots_help' => 'How many can run at once (0 = no limit).', 'approval' => 'Staff approve ads first', 'sort_order' => 'Order', 'active' => 'Active', 'retire' => 'Retire',
	'places_help' => 'Built-in places need no theme edits. Custom places show wherever you put the PHP snippet (themes, portal blocks, SSI pages) or the iframe (other sites).',
	'size' => 'Size (px)', 'max_ads' => 'Ads at once', 'style' => 'Style', 'style_box' => 'Box', 'style_post' => 'Like a post', 'new_slug' => 'new_place_id', 'new_place' => 'New custom place',
	'export_stats' => 'Export daily stats (CSV)', 'export_orders' => 'Export orders (CSV)', 'paid_orders' => 'Paid orders', 'net_revenue' => 'Net revenue', 'comp_given' => 'Complimentary campaigns',
	'share_admin_help' => 'Members\' own ad code, shown on topics they started. Check it before approving: it runs on your forum as it is.',
	'gateways' => 'Payment gateways', 'on' => 'on', 'off' => 'off',
	'gateways_help' => 'Keys go in Settings.php: ADPRO_STRIPE_KEY, ADPRO_STRIPE_WEBHOOK, ADPRO_PAYPAL_CLIENT, ADPRO_PAYPAL_SECRET, ADPRO_PAYPAL_WEBHOOK (ADPRO_PAYPAL_SANDBOX for testing). Skull Store\'s keys are used if these are not set.',
	'settings_general' => 'General', 'settings_money' => 'Payments', 'settings_ads' => 'Ads', 'settings_notify' => 'Notifications',
	'enabled' => 'Show ads', 'menu' => 'Add an "Advertise" button to the menu', 'label' => 'Label ads "Advertisement"', 'hide_admins' => 'Hide ads from administrators',
	'intro' => 'Text at the top of the Advertise page', 'intro_sub' => 'Audience, rules, contact details…', 'currency' => 'Currency',
	'expire_days' => 'Cancel unpaid orders after (days, 0 = never)', 'remind_days' => 'Remind advertisers this many days before a campaign ends',
	'instructions' => 'Manual payment instructions', 'link_max' => 'Link words per page', 'max_image_kb' => 'Largest banner image',
	'storage' => 'Folder for banner images', 'storage_sub' => 'Must exist and be writable.', 'share_enable' => 'Let members share revenue with their own ad code',
	'share_percent' => 'Share of ads on their topics', 'email_advertiser' => 'Email advertisers about orders and campaigns', 'alert_staff' => 'Alert staff about new orders and ads to review',

	// Importers
	'import_admgmt' => 'SMFHacks Ad Management (free)', 'import_adseller' => 'SMFHacks Ad Seller Pro',
	'import_admgmt_help' => 'Each ad becomes one house campaign per place it was shown in, with its boards and post positions. Hits become impressions. Nothing is changed in the old tables.',
	'import_admgmt_after' => 'After importing, uninstall Ad Management so ads are not shown twice.',
	'import_apply_settings' => 'Copy "hide ads from admins"', 'import_apply_groups' => 'Groups that could not see ads get AdPro\'s "Never show ads" permission',
	'import_adseller_help' => 'Ad Seller Pro\'s table layout is not published, so AdPro reads whatever adseller tables exist and matches columns by name. Check the preview before importing; ads are imported with their advertiser, link, views, clicks and end date where found.',
	'import_not_found' => 'Not installed on this forum (no tables found).', 'import_unusable' => 'This table has no recognisable ID and link or code columns, so it cannot be imported.',
	'becomes' => 'Becomes', 'nowhere' => 'shown nowhere', 'columns' => 'Columns', 'mapping' => 'Matched', 'import_into' => 'Import into place', 'import_now' => 'Import now',
	'import_done' => 'Imported %1$d campaigns (%2$d already imported or skipped).', 'import_php' => '%d PHP ads were imported paused: AdPro never runs PHP. Rewrite them as HTML, then resume.',
	'import_note_ads_disabled' => 'Ad Management had "disable all ads" switched on.', 'import_note_guests_hidden' => 'Guests could not see Ad Management ads. AdPro always shows ads to guests; use "Never these groups" on campaigns to match.',

	// Errors
	'invalid' => 'Check the submitted values and try again.', 'missing' => 'This item is unavailable.', 'changed' => 'This was changed meanwhile. Open it again and retry.',
	'too_long' => 'A field is too long.', 'url_error' => 'Enter a full link starting with https:// (or http://).', 'title_error' => 'Enter a headline.',
	'type_error' => 'That ad type is not available here.', 'html_error' => 'Enter the HTML code (up to 64 KB).', 'keyword_error' => 'Enter 1 to 5 words or short phrases, separated by commas.',
	'positions_error' => 'Positions look like "1,3" or "*4".', 'image_error' => 'Upload a PNG, JPEG, GIF or WebP image within the size limit.',
	'image_size' => 'The image is bigger than this place allows.', 'storage_error' => 'The AdPro image folder is missing or not writable.',
	'package_full' => 'This package is sold out right now.', 'comp_reason_error' => 'Give a reason for the complimentary campaign (up to 255 characters).',
	'owner_error' => 'No member has that name or ID.', 'owner_ambiguous' => 'More than one member matches that name. Use their member ID (for example #42) instead.', 'minimum' => 'Card and PayPal payments need at least 0.50.', 'renew_error' => 'This campaign cannot be renewed.',
	'reconcile' => 'Enter the Stripe Checkout Session ID to reconcile this order.', 'gateway_error' => 'The payment gateway could not confirm this payment. Try again from the order page.',
	'gateway_wait' => 'The payment gateway could not be reached. Nothing was changed.', 'already_paid' => 'This order has already been paid at the gateway.',
	'refund_error' => 'That refund amount is not possible.', 'refund_gateway' => 'The gateway did not accept the refund. Nothing was changed.',
	'reason_error' => 'Give a reason (up to 255 characters).', 'quota_error' => 'Set how many impressions or clicks.', 'ends_error' => 'Set an end date for day-based campaigns.',
	'package_error' => 'Check the package name, place, billing, quantity and ad types.', 'place_in_use' => 'Only custom places with no campaigns can be deleted.',
	'slug_error' => 'Place IDs use 3–40 lowercase letters, numbers or underscores and must be new.',

	// 1.1.0: layout
	'campaign_name_help' => 'Only you and staff see this.', 'ad_body_help' => 'Up to 255 characters.', 'ad_url_help_staff' => 'Optional for HTML code ads.',
	'countries_help' => 'Two-letter codes such as GB, IE. Blank shows it everywhere.', 'advanced_targeting' => 'More targeting (staff)',
	'target_groups_help' => 'Tick none to show to everyone.', 'exclude_groups_help' => 'These groups never see it.', 'hours_help' => 'From and to, 0–24, forum time. Blank for all day.',
	'freq_cap_help' => '0 = no limit.', 'weight_help' => 'Higher weights are shown more often when ads share a place (1–100).', 'image_help_any' => 'Any size, up to %1$d KB. PNG, JPEG, GIF or WebP.',
	'image_keep' => 'Leave empty to keep the current image.', 'place_order_help' => 'You can check everything on the next page before paying.', 'your_order' => 'Your order',
	'total' => 'Total', 'summary' => 'Summary', 'reviewed' => 'Reviewed by staff', 'limited_slots' => 'Limited places', 'see_packages' => 'See the ad packages.',
	'live_campaigns' => 'Live campaigns', 'impressions_total' => 'Impressions', 'clicks_total' => 'Clicks', 'ctr' => 'Click-through rate', 'impressions_h' => 'Impressions', 'clicks_h' => 'Clicks',
	'date' => 'Date', 'how_to_pay' => 'How to pay', 'pay_now' => 'Pay now', 'pay_now_help' => 'You will be taken to a secure payment page and brought back here afterwards.',
	'check_payment_help' => 'Paid but this page still says "Awaiting payment"?', 'order_live' => 'Paid. Your ad is live.', 'chart_label' => 'Impressions and clicks per day',
	'open' => 'Open', 'edit' => 'Edit', 'saved' => 'Saved.', 'cancel_edit' => 'Cancel', 'options' => 'Options', 'quantity' => 'Quantity', 'dates' => 'Dates', 'width' => 'Width', 'height' => 'Height',
	'owner_help' => 'Runs the campaign under another member\'s account.', 'owner_help_admin' => 'Leave blank for a house ad.', 'quota_help' => 'How many impressions or clicks to deliver (impression and click billing only).',
	'package_desc_help' => 'Shown on the Advertise page.', 'slots_used' => 'Running', 'n_waiting' => '%d waiting', 'retired' => 'Retired', 'add_place' => 'Add a custom place',
	'place_code' => 'Code to show this place', 'refund_help' => 'Card and PayPal refunds go back through the gateway.', 'by_campaign' => 'By campaign', 'sync' => 'Check with gateway and cancel',

	// 1.1.0: live preview
	'preview' => 'Preview', 'preview_empty' => 'Fill in your ad to see it here.', 'preview_help' => 'A guide only: the forum theme decides the final look.',
	'preview_html_note' => 'Preview with scripts turned off. Ad network code may only show on the live forum.',
	'preview_links_sample' => 'Example post: I was looking at %s the other day and it was great.',

	// 1.1.0: overview
	'admin_overview' => 'Overview', 'awaiting_review' => 'Awaiting review', 'unpaid_orders' => 'Unpaid orders', 'revenue_30' => 'Net revenue, 30 days',
	'impressions_30' => 'Impressions, 30 days', 'ctr_30' => 'Click-through, 30 days', 'on_waitlists' => 'On waiting lists', 'share_to_review' => 'Revenue sharing to review',
	'review_queue' => 'Waiting for review', 'review_empty' => 'Nothing to review.', 'recent_orders' => 'Recent orders', 'top_campaigns' => 'Top campaigns, 30 days',
	'ending_soon' => 'Ending within a week', 'see_all' => 'See all', 'checks_title' => 'Before you sell ads:',
	'check_disabled' => 'Ads are switched off in Settings.', 'check_no_packages' => 'There are no active packages, so nothing is for sale.',
	'check_no_gateway' => 'No card or PayPal keys are set, so only manual payment is offered.', 'check_storage' => 'The banner image folder is missing or not writable.',
	'check_invoice' => 'A tax rate is set but the business name for invoices is empty.',

	// 1.1.0: coupons
	'admin_coupons' => 'Coupons', 'coupon' => 'Coupon code', 'coupon_help' => 'Optional. The discount is shown on the next page, before you pay.',
	'coupon_after' => 'Coupon discounts are applied on the next page.', 'discount' => 'Discount', 'new_coupon' => 'New coupon', 'edit_coupon' => 'Edit coupon',
	'coupon_code' => 'Code', 'coupon_code_help' => '3–40 letters, numbers, - or _. Not case-sensitive.', 'coupon_packages_help' => 'Tick none to allow every package.',
	'max_uses' => 'Uses allowed', 'max_uses_help' => '0 = unlimited. Unpaid orders that are cancelled give their use back.', 'expires' => 'Expires',
	'expires_help' => 'Last day it can be used. Blank = never.', 'coupon_note_help' => 'For staff only, e.g. "Newsletter offer".', 'uses' => 'Used',
	'discount_given' => 'Discount given', 'n_paid' => '%d paid', 'some_packages' => 'Some packages only', 'coupon_expired' => 'Expired', 'used_up' => 'Used up',
	'turn_off' => 'Turn off', 'turn_on' => 'Turn on',

	// 1.1.0: invoices
	'invoice' => 'Invoice', 'view_invoice' => 'View invoice', 'bill_to' => 'Invoice to', 'bill_to_help' => 'Company name, address and VAT number if you need them on the invoice. Leave blank to use your forum name.',
	'invoice_no' => 'Invoice number', 'invoice_date' => 'Date paid', 'invoice_from' => 'From', 'invoice_to' => 'To', 'advertising' => 'Advertising', 'net' => 'Net amount',
	'tax_line' => 'Tax included at %s%%', 'total_paid' => 'Total paid', 'paid_by' => 'Paid by', 'reference' => 'reference', 'tax_id' => 'VAT / tax number',
	'print' => 'Print or save as PDF', 'back_to_order' => 'Back to the order',
	'settings_invoice' => 'Invoices', 'invoice_prefix' => 'Invoice number prefix', 'invoice_name' => 'Business name on invoices (blank = forum name)',
	'invoice_address' => 'Business address', 'invoice_tax_id' => 'VAT or tax number', 'invoice_tax_rate' => 'Tax included in prices',
	'invoice_tax_rate_sub' => 'For example 20 for UK VAT. Blank or 0 shows no tax line. Prices are treated as including tax.', 'invoice_footer' => 'Invoice footer',

	// 1.1.0: waiting list, UTM, viewable impressions, weekly report
	'waitlist_join' => 'Tell me when there\'s room', 'waitlist_leave' => 'Leave the waiting list', 'waitlist_on' => 'You\'re on the waiting list.',
	'waitlist' => 'Waiting lists for sold-out packages', 'waitlist_sub' => 'Members are alerted and emailed in turn when a place frees up, and have a week to buy.',
	'utm' => 'Add UTM tags to advertisers\' links', 'utm_sub' => 'Adds utm_source, utm_medium and utm_campaign so advertisers see your forum in their analytics. Links that already have UTM tags are left alone.',
	'utm_source' => 'UTM source', 'utm_source_sub' => 'Blank uses your forum\'s domain.',
	'viewable' => 'Count viewable impressions only', 'viewable_sub' => 'An impression counts once at least half the ad has been on screen for one second, instead of when the page loads. Needs JavaScript; visitors without it are not counted.',
	'weekly_report' => 'Weekly email report for advertisers', 'weekly_report_sub' => 'Sent on Mondays with each campaign\'s impressions, clicks and CTR for the last 7 days. Advertisers can turn it off.',
	'weekly_pref' => 'Email me a weekly report of my campaigns', 'tax_rate_error' => 'The tax rate must be a number from 0 to 100.',
	'prefix_error' => 'The invoice prefix can use up to 12 letters, numbers, /, - or _.',
	'coupon_error' => 'That coupon code is not valid for this package, has expired or has been used up.', 'coupon_admin_error' => 'Check the code (3–40 letters, numbers, - or _) and the discount (1–100% or an amount).',
	'coupon_dupe' => 'Another coupon already uses that code.', 'no_invoice' => 'Invoices are only available for paid orders.',

	// 1.2.0
	'copy' => 'Duplicate', 'copy_of' => 'Copy of #%d', 'copy_word' => 'copy', 'by_staff' => 'by staff', 'place_desc' => 'Description on the Advertise page (optional)',
	'staff_paused_note' => 'Staff have paused this ad. Contact the forum team if you have questions.', 'staff_paused_error' => 'Staff paused this ad, so only staff can resume it.',
	'recheck_note' => 'You changed this ad after it finished. Staff will check the new version if you renew it.',
	'waiting_again' => 'Your changes are waiting for staff approval. Days that pass meanwhile are added back.',
	'approve_seen' => 'This was changed after you opened the page. Look at the new version, then approve it.', 'refund_seen' => 'This order has just been refunded or changed. Check it before refunding more.',
	'refund_outside' => 'Refunded at the payment gateway', 'full_staff' => 'As staff you can still run a complimentary campaign.', 'earlier' => 'Start from an earlier ad:',
	'skip_boards' => 'No ads in these boards', 'filler' => 'Show "Your ad here" in empty places', 'filler_sub' => 'Only where a package is for sale, and only to guests and members who can buy ads.',

	// Automation Rules
	'bsar_adp_order_paid' => 'AdPro: ad order paid', 'bsar_adp_campaign_approved' => 'AdPro: campaign went live', 'bsar_adp_campaign_expired' => 'AdPro: campaign finished',
);
foreach ($adp_labels as $adp_k => $adp_v)
	$txt['adp_' . $adp_k] = $adp_v;
unset($adp_labels, $adp_k, $adp_v);

$txt['adp_credits'] = 'AdPro %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';
$txt['permissiongroup_adpro'] = 'AdPro';
$txt['permissionname_adpro_buy'] = 'Buy ads';
$txt['permissionname_adpro_manage'] = 'Manage ads, orders and complimentary campaigns';
$txt['permissionname_adpro_hide'] = 'Never show ads';
$txt['cannot_adpro_buy'] = 'You are not allowed to buy ads.';
$txt['cannot_adpro_manage'] = 'You are not allowed to manage ads.';
$txt['cannot_adpro_hide'] = 'You are not allowed to browse without ads.';
$txt['permissionhelp_adpro_hide'] = 'Members of these groups browse ad-free (for example supporters). Admins follow the "Hide ads from administrators" setting instead.';
$txt['scheduled_task_adp_hourly'] = 'AdPro upkeep';
$txt['scheduled_task_desc_adp_hourly'] = 'Ends finished campaigns, sends reminders and cancels unpaid ad orders.';

$txt['alert_adpro_order_paid'] = 'Payment received for {adp_link}.';
$txt['alert_adpro_order_cancelled'] = '{adp_link} was cancelled.';
$txt['alert_adpro_order_refunded'] = 'A refund was issued for {adp_link}.';
$txt['alert_adpro_campaign_live'] = 'Your ad {adp_link} is now live.';
$txt['alert_adpro_campaign_rejected'] = 'Your ad {adp_link} was not approved.';
$txt['alert_adpro_campaign_expiring'] = 'Your ad {adp_link} ends soon.';
$txt['alert_adpro_campaign_expired'] = 'Your ad {adp_link} has finished.';
$txt['alert_adpro_staff_new_order'] = 'New ad order: {adp_link}.';
$txt['alert_adpro_staff_paid'] = 'Ad order paid: {adp_link}.';
$txt['alert_adpro_staff_review'] = 'Ad waiting for review: {adp_link}.';
$txt['alert_adpro_staff_share'] = 'Revenue sharing code waiting for review.';

// Emails: {forum} {name} {campaign} {order} {amount} {reason} {order_url} {campaign_url}
$txt['adp_mail_order_created_subject'] = '{forum}: ad order {order}';
$txt['adp_mail_order_created_body'] = "Hi {name},\n\nThanks for your ad order {order} ({amount}) for \"{campaign}\".\n\nPay or check it here:\n{order_url}";
$txt['adp_mail_order_paid_subject'] = '{forum}: payment received for ad order {order}';
$txt['adp_mail_order_paid_body'] = "Hi {name},\n\nWe have received {amount} for \"{campaign}\".\n\nFollow your campaign here:\n{campaign_url}";
$txt['adp_mail_order_cancelled_subject'] = '{forum}: ad order {order} cancelled';
$txt['adp_mail_order_cancelled_body'] = "Hi {name},\n\nAd order {order} was cancelled because it was not paid.\n\n{order_url}";
$txt['adp_mail_order_refunded_subject'] = '{forum}: refund for ad order {order}';
$txt['adp_mail_order_refunded_body'] = "Hi {name},\n\nA refund was issued for ad order {order}.\n\n{order_url}";
$txt['adp_mail_campaign_live_subject'] = '{forum}: your ad is live';
$txt['adp_mail_campaign_live_body'] = "Hi {name},\n\n\"{campaign}\" is now live. Watch its impressions and clicks here:\n{campaign_url}";
$txt['adp_mail_campaign_rejected_subject'] = '{forum}: your ad needs changes';
$txt['adp_mail_campaign_rejected_body'] = "Hi {name},\n\n\"{campaign}\" was not approved:\n{reason}\n\nEdit it and it will be checked again:\n{campaign_url}";
$txt['adp_mail_campaign_expiring_subject'] = '{forum}: your ad ends soon';
$txt['adp_mail_campaign_expiring_body'] = "Hi {name},\n\n\"{campaign}\" is nearly finished. Renew it to keep it running:\n{campaign_url}";
$txt['adp_mail_campaign_expired_subject'] = '{forum}: your ad has finished';
$txt['adp_mail_campaign_expired_body'] = "Hi {name},\n\n\"{campaign}\" has finished. See its results or renew it here:\n{campaign_url}";
$txt['alert_adpro_waitlist_open'] = 'There\'s room in {adp_link} now. Buy within a week to keep your place.';
$txt['adp_mail_waitlist_open_subject'] = '{forum}: an ad place is free';
$txt['adp_mail_waitlist_open_body'] = "Hi {name},\n\nThere's room in the ad package \"{package}\" now. You're next on the waiting list and have a week to buy it:\n{buy_url}";
$txt['adp_mail_weekly_subject'] = '{forum}: your weekly ad report';
$txt['adp_mail_weekly_body'] = "Hi {name},\n\nHere's how your ads did over the last 7 days: {impressions} impressions and {clicks} clicks.\n\n{report}\n\nAll your campaigns:\n{campaigns_url}\n\nYou can turn these emails off on that page.";
$txt['adp_days_after_approval'] = '%d days, starting when the ad is approved';

// Profile > Notifications
$txt['alert_group_adpro'] = 'Advertising';
$txt['alert_adp_order'] = 'My ad orders are paid, cancelled or refunded';
$txt['alert_adp_campaign'] = 'My ads go live, are turned down, end soon or finish, or a place I am waiting for is free';
$txt['alert_adp_staff'] = 'Staff: new ad orders, payments and ads to review';
