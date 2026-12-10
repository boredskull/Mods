<?php
/**
 * Skull Classifieds - English strings.
 * Values are HTML: escape any & < > you add yourself.
 *
 * @package Skull Classifieds
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');

$skc_labels = array(
	// General
	'name' => 'Skull Classifieds', 'menu' => 'Classifieds', 'credits' => 'Skull Classifieds %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026',
	'browse' => 'Browse', 'mine' => 'My listings', 'watchlist' => 'Watchlist', 'offers' => 'My offers', 'bids' => 'Leading bids &amp; wins',
	'orders' => 'Orders', 'payouts' => 'Payouts', 'queue' => 'Moderation queue', 'new_ad' => 'Post a listing', 'edit' => 'Edit listing',
	'q' => 'Search titles', 'category' => 'Category', 'kind' => 'Listing type', 'delivery' => 'Delivery', 'town' => 'Town or area',
	'all' => 'All', 'filter' => 'Filter', 'none' => 'No listings match this view.', 'yes' => 'Yes', 'no' => 'No', 'you' => 'You',
	'someone' => 'Someone',

	// Types, conditions, delivery, states
	'sale' => 'For sale', 'auction' => 'Auction', 'wanted' => 'Wanted', 'swap' => 'Swap', 'giveaway' => 'Giveaway',
	'new' => 'New', 'used' => 'Used', 'refurbished' => 'Refurbished', 'parts' => 'For parts', 'any' => 'Any condition',
	'collection' => 'Collection', 'shipping' => 'Shipping', 'either' => 'Collection or shipping', 'condition_name' => 'Condition',
	'open' => 'Available', 'reserved' => 'Reserved', 'closed' => 'Closed', 'sold' => 'Sold', 'hidden' => 'Hidden',
	'pending' => 'Awaiting approval', 'won' => 'Auction ended', 'expired' => 'Expired', 'featured' => 'Featured', 'card_ok' => 'Card payment',
	'free' => 'Free', 'budget' => 'Budget', 'open_budget' => 'Open budget',

	// Form
	'title' => 'Listing title', 'description' => 'Description', 'currency' => 'Currency',
	'price' => 'Price', 'price_sub' => 'Asking price for sales, opening bid for auctions, optional budget for wanted ads.',
	'days' => 'Duration in days', 'days_sub' => 'With approval switched on, the clock starts when the listing is approved.',
	'photos' => 'Photos', 'photos_sub' => 'Up to %1$d photos, JPEG, PNG or WebP, %2$d MB each. Location data is removed when the photo is saved.',
	'cover' => 'Cover photo', 'remove_photo' => 'Remove', 'save' => 'Save',

	// Listing page
	'seller' => 'Listed by', 'member_since' => 'Member since', 'ends' => 'Ends', 'ended' => 'Ended', 'agreed' => 'Agreed price',
	'hold_until' => 'Reserved until %1$s', 'contact' => 'Message advertiser', 'winner' => 'Message winning bidder', 'message_buyer' => 'Message buyer',
	'you_won' => 'You won this auction. Pay below if card payment is offered, or message the seller to arrange the handover.',
	'outbid_notice' => '<strong>You have been outbid.</strong> Place a higher bid to get back in front.',
	'notice_pending' => 'This listing is waiting for a moderator. Only you and the moderators can see it.',
	'notice_hidden' => 'A moderator has hidden this listing. Only you and the moderators can see it.',
	'notice_paid' => 'Paid by card: %1$s on %2$s. Arrange delivery or collection by personal message.',
	'description_none' => '', 'bid_history' => 'Bid history', 'no_bids' => 'No bids yet.', 'bidder' => 'Bidder', 'amount' => 'Amount', 'when' => 'When',
	'bid_summary' => 'Current bid &middot; %1$d bids', 'your_bid' => 'Your bid', 'offer_amount' => 'Offer amount', 'private_offer' => 'Your private offer',
	'offers_received' => 'Private offers', 'await_buyer' => 'Awaiting buyer', 'await_seller' => 'Awaiting seller',
	'soft_terms' => 'Bids in the final two minutes extend this auction by two minutes, up to three times.',
	'pay_note' => 'Card payments are handled by Stripe. The seller is paid directly; the forum never sees your card details.',
	'seller_tools' => 'Seller tools', 'mod_tools' => 'Moderator tools', 'reason' => 'Report reason', 'down' => 'Down',
	'bump_wait' => 'You can bump this listing again after %1$s.',
	'feature_price_note' => 'Feature this listing at the top of Browse for %2$d days for %1$s.',

	// Buttons (do_<action>)
	'do_watch' => 'Watch', 'do_unwatch' => 'Stop watching', 'do_bid' => 'Place bid', 'do_buy' => 'Buy now', 'do_pay' => 'Pay by card',
	'do_offer' => 'Make private offer', 'do_counter' => 'Counter', 'do_accept' => 'Accept and reserve', 'do_decline' => 'Decline',
	'do_withdraw' => 'Withdraw offer', 'do_report' => 'Report listing', 'do_reserve' => 'Mark reserved', 'do_reopen' => 'Make available again',
	'do_close' => 'Close listing', 'do_relist' => 'Relist', 'do_bump' => 'Bump to top', 'do_approve' => 'Approve', 'do_hide' => 'Hide listing',
	'do_unhide' => 'Unhide listing', 'do_dismiss' => 'Dismiss report', 'do_feature' => 'Feature', 'do_unfeature' => 'Stop featuring',
	'do_feature_buy' => 'Buy featured placement',

	// Orders and payouts
	'listing' => 'Listing', 'role' => 'Role', 'fee' => 'Forum fee', 'status' => 'Status', 'no_orders' => 'No card payments yet.',
	'role_buyer' => 'Bought from %1$s', 'role_seller' => 'Sold to %1$s', 'role_feature' => 'Featured placement',
	'order_pending' => 'Checkout started', 'order_paid' => 'Paid', 'order_refunded' => 'Refunded', 'order_expired' => 'Expired',
	'payouts_intro' => 'Connect a Stripe account to accept card payments for your sales and auctions. Stripe collects your details and pays you out directly.',
	'payouts_fee' => 'The forum keeps a %1$s%% fee on each card sale.', 'payouts_status' => 'Card payments', 'payouts_payouts' => 'Payouts enabled',
	'stripe_none' => 'Not connected', 'stripe_ready' => 'Ready', 'stripe_incomplete' => 'Setup not finished',
	'connect_start' => 'Connect with Stripe', 'connect_continue' => 'Finish Stripe setup', 'connect_update' => 'Update Stripe details',
	'stripe_dashboard' => 'Open Stripe dashboard',

	// Admin
	'admin_desc' => 'Settings for the Skull Classifieds marketplace.', 'admin_general' => 'General', 'admin_categories' => 'Categories', 'admin_payments' => 'Payments',
	'admin_categories_desc' => 'Rename and reorder categories here. Listings keep their category when it is renamed. A category can only be deleted once it has no listings.',
	'order' => 'Order', 'listings' => 'Listings', 'delete' => 'Delete', 'new_category' => 'Add a category',
	'review' => 'Require moderator approval for new and edited listings',
	'soft_close' => 'Extend auctions that receive a bid in their final two minutes (applies to new auctions)',
	'bid_step' => 'Minimum bid increment', 'bump_hours' => 'Hours between bumps (0 turns bumping off)',
	'pay_hours' => 'Hours a reserved buyer has to pay before the listing is released',
	'max_photos' => 'Photos per listing', 'photo_mb' => 'Largest photo upload', 'feature_days' => 'Featured placement length',
	'unit_currency' => 'in the listing currency', 'unit_hours' => 'hours', 'unit_days' => 'days',
	'stripe_enabled' => 'Accept card payments with Stripe Connect', 'no_curl' => 'The PHP cURL extension is missing, so Stripe cannot be reached.',
	'stripe_secret' => 'Stripe secret key', 'stripe_secret_sub' => 'Starts with sk_live_ or sk_test_. A restricted key needs write access to Accounts, Account Links, Checkout Sessions, Login Links and Refunds.',
	'stripe_whsec' => 'Webhook signing secret (your account)', 'stripe_whsec_sub' => 'Add an endpoint for %1$s listening to checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.expired and charge.refunded.',
	'stripe_whsec_connect' => 'Webhook signing secret (connected accounts)', 'stripe_whsec_connect_sub' => 'Optional. A Connect endpoint for %1$s listening to account.updated keeps seller status current.',
	'fee_percent' => 'Forum fee on card sales', 'feature_price' => 'Price for sellers to buy featured placement',
	'feature_price_sub' => '0 means only moderators can feature listings.', 'feature_currency' => 'Featured placement currency',

	// Errors
	'missing' => 'This listing is unavailable.',
	'stale' => 'This listing has changed or the action is unavailable. Reload the listing and check its status.',
	'invalid' => 'Check the listing fields, category and duration.',
	'title_error' => 'Enter a title of up to 100 characters.',
	'description_error' => 'Enter a description of up to 8,000 characters.',
	'price_error' => 'Sales and auctions need a price above zero.',
	'amount_error' => 'Enter a valid amount with up to two decimal places. Bids must meet the opening price and beat the current bid by at least the minimum increment.',
	'photo_error' => 'One of the photos could not be used. Choose JPEG, PNG or WebP files within the size limit and no larger than 8000 pixels per side.',
	'photo_count' => 'That is more photos than a listing can have. Remove some first.',
	'photo_gd' => 'The forum cannot process photos because the PHP GD extension is missing. Ask the administrator to enable it.',
	'no_categories' => 'There are no classifieds categories yet. An administrator needs to add one.',
	'stripe_off' => 'Card payments are not available on this forum.',
	'stripe_failed' => 'Stripe could not be reached just now. Please try again in a moment.',

	// Who's online
	'who' => 'Browsing <a href="%1$s">Skull Classifieds</a>.', 'who_view' => 'Viewing a <a href="%1$s">classified listing</a>.',

	// Alerts (displayed text)
	'alert_generic' => 'Update on {listing}',
	'alert_offer' => '{member} made a private offer of {amount} on {listing}',
	'alert_counter' => '{member} countered with {amount} on {listing}',
	'alert_accepted' => '{member} accepted {amount} for {listing}. It is reserved for the buyer.',
	'alert_declined' => '{member} declined the offer on {listing}',
	'alert_withdrawn' => '{member} withdrew their offer on {listing}',
	'alert_bought' => '{member} chose Buy now on {listing} for {amount}',
	'alert_released' => 'The reservation on {listing} has ended and it is available again',
	'alert_bid' => '{member} bid {amount} on {listing}',
	'alert_outbid' => '{member} outbid you on {listing} with {amount}',
	'alert_won' => 'You won {listing} for {amount}',
	'alert_auction_sold' => 'Your auction {listing} ended with a winning bid of {amount}',
	'alert_auction_ended' => 'Your auction {listing} ended without bids. You can relist it.',
	'alert_expired' => 'Your listing {listing} has expired. You can relist it.',
	'alert_approved' => '{member} approved your listing {listing}',
	'alert_hidden' => '{member} hid your listing {listing}',
	'alert_featured' => '{listing} is now featured',
	'alert_paid' => 'Your card payment of {amount} for {listing} went through',
	'alert_payment_received' => 'You received a card payment of {amount} for {listing}',
	'alert_refunded' => 'The card payment of {amount} for {listing} was refunded',
	'alert_auto_refunded' => 'Your card payment of {amount} for {listing} was refunded in full because the listing was no longer reserved for you',
	'alert_reported' => '{member} reported the listing {listing}',
	'alert_pending' => '{member} posted {listing}, which is waiting for approval',
);

foreach ($skc_labels as $key => $label)
	$txt['skc_' . $key] = $label;
unset($skc_labels);

// Permissions
$txt['permissiongroup_skc'] = 'Skull Classifieds';
$txt['permissionname_skc_view'] = 'Browse classifieds';
$txt['permissionhelp_skc_view'] = 'Members can see the classifieds menu button and open public listings.';
$txt['permissionname_skc_post'] = 'Post listings, make offers, bid and buy';
$txt['permissionhelp_skc_post'] = 'Members can post and manage their own listings and trade with other members.';
$txt['permissionname_skc_moderate'] = 'Moderate classifieds';
$txt['permissionhelp_skc_moderate'] = 'Approve, edit, hide, unhide and feature any listing, and handle reports.';

// Alert preferences (Profile > Alerts)
$txt['alert_group_skc'] = 'Skull Classifieds';
$txt['alert_skc_offers'] = 'Offers, Buy now and reservations on listings I am trading';
$txt['alert_skc_bids'] = 'Bids, being outbid, and auction results';
$txt['alert_skc_listings'] = 'My listings expiring, being approved, hidden or featured';
$txt['alert_skc_payments'] = 'Card payments and refunds';
$txt['alert_skc_reports'] = 'Reported listings and listings waiting for approval';

// Scheduled task
$txt['scheduled_task_skc_task'] = 'Skull Classifieds';
$txt['scheduled_task_desc_skc_task'] = 'Ends auctions, sends expiry and result alerts, and releases unpaid reservations.';
