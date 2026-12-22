<?php
// Skull Store 1.2.0 - English. BoredSkull, ISC licence.
if (!defined('SMF'))
	die('No direct access');

$skst_labels = array(
	// General and navigation
	'name' => 'Skull Store', 'catalog' => 'Shop', 'cart' => 'My cart', 'orders' => 'My orders', 'manage' => 'Manage products', 'queue' => 'Fulfilment queue',
	'saved' => 'Wishlist', 'admin_link' => 'Store admin', 'new' => 'Add product', 'edit' => 'Edit product', 'edit_short' => 'Edit', 'low_queue' => 'Low stock',
	'search' => 'Search products', 'category' => 'Category', 'all' => 'All categories', 'filter' => 'Filter', 'sort' => 'Sort',
	'sort_new' => 'Newest', 'sort_price_asc' => 'Price: low to high', 'sort_price_desc' => 'Price: high to low', 'sort_name' => 'Name', 'sort_rating' => 'Top rated',
	'featured' => 'Featured', 'prev' => 'Previous', 'next' => 'Next', 'none' => '(none)', 'choose' => 'Choose…', 'remove' => 'Remove', 'save' => 'Save',
	'empty_products' => 'No products match this view.', 'empty_orders' => 'No orders match this view.', 'empty_cart' => 'Your cart is empty.', 'empty_saved' => 'Your wishlist is empty.',
	'was' => 'Was', 'image' => 'Image',
	'archived' => 'Archived', 'available' => 'Available', 'sold_out' => 'Sold out', 'units' => '%d in stock', 'from' => 'From',
	'who' => 'Browsing the <a href="%1$s">shop</a>.', 'who_product' => 'Viewing <a href="%1$s">%2$s</a> in the shop.',

	// Products
	'physical' => 'Physical product', 'digital' => 'Digital download', 'group' => 'Membergroup', 'qty' => 'Quantity', 'add' => 'Add to cart',
	'option' => 'Option', 'bookmark' => 'Save to wishlist', 'unsave' => 'Remove from wishlist', 'not_allowed' => 'This product is only available to certain membergroups.',
	'group_for_days' => 'Gives you the %1$s membergroup for %2$d days. Buying again extends it.', 'group_forever' => 'Gives you the %1$s membergroup permanently.',
	'title' => 'Product name', 'body' => 'Description', 'kind' => 'Product type', 'kind_fixed' => 'The type cannot be changed after saving.', 'price' => 'Price',
	'inventory' => 'Units available (−1 for unlimited)', 'product_tax_rate' => 'Tax rate (blank uses the store default)', 'active' => 'Visible in shop',
	'section_basics' => 'Product', 'section_shipping' => 'Shipping', 'section_download' => 'Download', 'section_group' => 'Membergroup', 'section_images' => 'Images',
	'section_variants' => 'Options (size, colour…)', 'section_access' => 'Who can buy', 'weight' => 'Weight', 'ship_extra' => 'Extra shipping per unit',
	'current_file' => 'Current file', 'version' => 'version', 'asset' => 'Upload a new file (up to %d MB; becomes a new version)',
	'file_updates' => 'Buyers always download the latest version', 'licensing' => 'Issue a licence key with each order line',
	'download_cap' => 'Downloads per order line (0 for unlimited)', 'group_id' => 'Membergroup', 'group_days' => 'Days (0 = permanent)',
	'group_help' => 'Admin, Moderator and post-count groups cannot be sold. Store managers who are not administrators also cannot sell protected groups, or groups that can run the forum. The group is added as an additional group and removed when it runs out or is refunded, unless the member already had it.',
	'photo' => 'Add images (PNG, JPEG, GIF or WebP, up to 2 MB each, 8 in all)',
	'was_price' => 'Old price, shown crossed out (blank for none)', 'remove_product' => 'Delete product', 'remove_product_confirm' => 'Delete this product, its images and its file?', 'remove_product_help' => 'Possible because nobody has ordered it. Products with orders can only be hidden from the shop.',
	'variants_help' => 'Leave all options empty to sell the product as it is. With options, each one has its own stock; a blank price uses the product price.',
	'variant_label' => 'Option', 'inherit' => 'product price', 'sort_order' => 'Order', 'allowed_help' => 'Leave all unticked so everyone with the buy permission can buy. Works with Trust Levels groups.',
	'regular_members' => 'Regular members',
	'guest_buy' => '<a href="%1$s">Log in</a> or <a href="%2$s">sign up</a> to buy this.', 'view_in_shop' => 'View in shop',
	'bbc_hint' => 'Show it in a post with', 'bbc' => 'Allow BBCode in product and category descriptions', 'bbc_allowed' => 'BBCode allowed',

	// Reviews
	'reviews_title' => 'Reviews', 'no_reviews' => 'No reviews yet.', 'verified' => 'Verified buyer', 'awaiting_approval' => 'Awaiting approval',
	'write_review' => 'Write a review', 'edit_review' => 'Edit your review', 'rating' => 'Rating', 'save_review' => 'Save review',
	'review_approve' => 'Approve', 'review_delete' => 'Delete',

	// Cart and checkout
	'item' => 'Item', 'cart_qty' => 'Quantity (0 to remove)', 'line_total' => 'Total', 'update' => 'Update', 'subtotal' => 'Subtotal', 'delivery' => 'Delivery',
	'ship' => 'Ship to address', 'collect' => 'Collect in person', 'digital_delivery' => 'Digital', 'zone' => 'Shipping zone', 'free_over' => 'free over %s',
	'destination' => 'Recipient and shipping address', 'coupon' => 'Coupon code', 'method' => 'Payment method', 'manual' => 'Manual payment',
	'stripe' => 'Card (Stripe)', 'paypal' => 'PayPal', 'free' => 'Free order', 'review' => 'Review order', 'place' => 'Place order', 'back_to_cart' => 'Back to cart',
	'buyer_note' => 'Note to the shop', 'buyer_note_hint' => 'Optional: gift message, delivery instructions…',
	'agree_terms' => 'I have read and agree to these terms', 'agreed_on' => 'Agreed to the shop\'s terms on %1$s',
	'discount' => 'Discount', 'shipping' => 'Shipping', 'total' => 'Order total', 'included' => 'included', 'refunded' => 'Refunded',

	// Orders
	'order' => 'Order', 'buyer' => 'Buyer', 'state' => 'Status', 'date' => 'Date', 'all_states' => 'All', 'find_order' => 'Order number or buyer',
	'pending' => 'Awaiting payment', 'paid' => 'Awaiting fulfilment', 'fulfilled' => 'Fulfilled', 'cancelled' => 'Cancelled',
	'license_key' => 'Licence key', 'remaining' => 'Downloads remaining', 'download' => 'Download', 'reset' => 'Reset download allowance',
	'tracking' => 'Tracking or collection reference', 'manual_wait' => 'Contact the shop team with your order number to arrange payment.',
	'pay' => 'Pay by card', 'pay_paypal' => 'Pay with PayPal', 'verify' => 'Check payment status', 'session_id' => 'Stripe Checkout Session ID',
	'staff_actions' => 'Staff', 'mark_paid' => 'Confirm payment received', 'mark_fulfilled' => 'Mark fulfilled', 'mark_cancelled' => 'Cancel and release stock',
	'force_cancel' => 'Check with gateway and cancel', 'force_cancel_help' => 'Asks the payment gateway first: a paid order is marked paid instead, an open checkout is closed, then the order is cancelled and its stock released.',
	'refund' => 'Refund', 'refund_amount' => 'Amount', 'refund_note' => 'Note', 'restock' => 'Return to stock',
	'staff_note' => 'Staff note', 'staff_note_hint' => '(only store managers see this)',
	'refund_help' => 'The money is sent back through the payment gateway. A full refund also removes bought membergroups and stops downloads.',
	'refund_help_manual' => 'Manual orders: this records the refund; send the money back yourself. A full refund also removes bought membergroups and stops downloads.',
	'refund_line' => 'Refunded %1$s on %2$s', 'grant_line' => 'Membergroup %1$s until %2$s', 'forever' => 'no end date', 'ended' => 'ended',
	'receipt' => 'Receipt', 'invoice' => 'Invoice', 'slip' => 'Packing slip', 'print' => 'Print', 'paid_on' => 'paid', 'number' => 'number', 'ship_to' => 'Ship to',
	'price_drop' => 'Price drop since saving:', 'restocked' => 'Back in stock since you saved it',
	'cancel_mine' => 'Cancel this order', 'cancel_mine_confirm' => 'Cancel this order?', 'refund_outside' => 'Refunded at the payment gateway',

	// Errors
	'invalid' => 'Check the submitted values and try again.', 'invalid_amount' => 'Enter amounts like 3.50, using a full stop for pence or cents.',
	'note_error' => 'Keep the note to the shop under 500 characters.', 'file_error' => 'Upload a digital file within the size limit.',
	'photo_error' => 'Images must be PNG, JPEG, GIF or WebP, up to 2 MB and 4096 pixels per side.', 'too_many_images' => 'A product can have up to 8 images.',
	'storage_error' => 'The store file folder is missing or not writable. Check Admin › Skull Store › Settings.',
	'changed' => 'The order or product has changed. Open it again and review the current details.', 'missing' => 'This item is unavailable.',
	'stock_error' => 'A product is unavailable in the requested quantity. Adjust the cart and try again.', 'mixed' => 'Place separate orders for products in different currencies.',
	'limit' => 'Reduce the quantity or split this cart into smaller orders.', 'minimum' => 'Card and PayPal payments need an order total of at least 0.50. Use manual payment instead.',
	'coupon_error' => 'This coupon is invalid, inactive or used up.', 'coupon_used' => 'You have already used this coupon as many times as it allows.',
	'coupon_none' => 'This coupon does not apply to anything in your cart.', 'coupon_min' => 'Your cart does not reach this coupon\'s minimum spend.',
	'coupon_code' => 'Coupon codes use 2–40 letters, numbers, dashes or underscores.', 'coupon_exists' => 'Another coupon already uses that code.',
	'address_error' => 'Enter the recipient and a shipping address of up to 1000 characters.', 'zone_error' => 'Choose a shipping zone.',
	'no_shipping' => 'Physical products cannot be bought until the store sets up shipping or collection.',
	'choose_variant' => 'Choose an option first.', 'cart_full' => 'Your cart can hold up to 20 different items.', 'already_owned' => 'You already have this membergroup permanently.',
	'group_error' => 'Choose a membergroup that can be sold, and a number of days.', 'review_error' => 'Only buyers can review a product, with a rating from 1 to 5.',
	'refund_error' => 'That refund amount is not possible for this order.',
	'refund_seen' => 'This order has just been refunded, or a refund is being made. Open the order again to see where it stands before refunding more.', 'was_error' => 'The old price must be higher than the price.', 'remove_error' => 'This product has been ordered, so it can only be hidden from the shop.', 'terms_error' => 'Tick the box to agree to the shop\'s terms first.', 'refund_gateway' => 'The payment gateway did not accept the refund. Nothing was changed; try again or refund from the gateway dashboard.',
	'gateway_wait' => 'The payment gateway could not be reached. Nothing was changed; try again shortly.',
	'stripe_error' => 'Stripe could not verify this checkout. Return to the order and retry.', 'paypal_error' => 'PayPal could not verify this payment. Return to the order and retry.',
	'paypal_pending' => 'PayPal is still processing this payment. The order updates when it clears.',
	'reconcile' => 'The shop manager must reconcile this order using its Stripe Checkout Session ID.',
	'exhausted' => 'Your download allowance has been used. Contact the shop team with your order number.',

	// Admin
	'admin_settings' => 'Settings', 'admin_categories' => 'Categories', 'admin_coupons' => 'Coupons', 'admin_shipping' => 'Shipping', 'admin_reports' => 'Reports',
	'admin_desc' => 'Store settings and tools. Products are managed in the shop itself: <a href="%1$s">Manage products</a> &middot; <a href="%2$s">Fulfilment queue</a>.',
	'settings_shop' => 'Shop', 'settings_tax' => 'Tax', 'settings_files' => 'Files', 'settings_people' => 'Reviews and notifications',
	'currency' => 'Default currency for new products',
	'shop_name' => 'Name of the shop', 'shop_name_sub' => 'Used in the menu and as the title of the shop.', 'manual_sub' => 'Used anyway while no payment gateway is set up.', 'terms' => 'Terms buyers must agree to', 'terms_sub' => 'Shown above the "Place order" button with a box to tick. BBCode works when it is on for descriptions. Leave empty for no terms.', 'pickup' => 'Offer free collection on physical orders', 'low' => 'Low-stock threshold',
	'expire_days' => 'Cancel unpaid orders after (days)', 'expire_days_sub' => '0 keeps them until staff cancel them. Card orders are checked with the gateway first.',
	'instructions' => 'Manual payment instructions shown on unpaid orders', 'shop_address' => 'Shop name and address for receipts', 'shop_address_sub' => 'Shown at the top of receipts and invoices.',
	'tax_enable' => 'Charge tax (VAT)', 'tax_inclusive' => 'Prices already include tax', 'tax_rate' => 'Default tax rate (%)', 'tax_shipping' => 'Charge tax on shipping',
	'tax_label' => 'Tax name on receipts', 'tax_number' => 'Your tax/VAT registration number',
	'storage' => 'Folder for downloads and images', 'storage_sub' => 'Best outside the web root. Must exist and be writable. Changing it does not move existing files.',
	'max_upload' => 'Largest digital file', 'max_upload_sub' => 'Also limited by PHP: upload_max_filesize %1$s, post_max_size %2$s.',
	'reviews' => 'Let buyers review products', 'reviews_approve' => 'Reviews need staff approval', 'email_buyer' => 'Email buyers about their orders',
	'email_staff' => 'Email store managers when an order is paid', 'alert_staff' => 'Alert store managers about new and paid orders and low stock',
	'gateways' => 'Payment gateways', 'on' => 'on', 'off' => 'off',
	'test_mode' => 'on, with TEST keys: no real money is taken',
	'gateways_help' => 'Keys go in Settings.php, never the database: SKULL_STORE_STRIPE_KEY and SKULL_STORE_STRIPE_WEBHOOK for Stripe; SKULL_STORE_PAYPAL_CLIENT, SKULL_STORE_PAYPAL_SECRET and SKULL_STORE_PAYPAL_WEBHOOK (plus SKULL_STORE_PAYPAL_SANDBOX for testing) for PayPal. Add the webhook addresses above in each dashboard, with these events: checkout.session.completed, checkout.session.expired and charge.refunded for Stripe; CHECKOUT.ORDER.APPROVED, PAYMENT.CAPTURE.COMPLETED and PAYMENT.CAPTURE.REFUNDED for PayPal.',
	'cat_name' => 'Name', 'cat_desc' => 'Description', 'cat_new' => 'New category', 'add_category' => 'Add category', 'products' => 'products',
	'coupon_new' => 'New coupon', 'coupon_edit' => 'Edit coupon', 'coupon_kind' => 'Discount', 'coupon_percent' => 'Percent', 'coupon_fixed' => 'Fixed amount',
	'coupon_value' => 'Value', 'min_spend' => 'Minimum spend', 'max_uses' => 'Total uses', 'per_member' => 'Uses per member', 'zero_unlimited' => '0 for unlimited',
	'starts' => 'Starts', 'expires' => 'Expires', 'coupon_products' => 'Only these product IDs', 'coupon_products_sub' => 'Comma separated; blank for all',
	'coupon_categories' => 'Only these categories', 'coupon_categories_sub' => 'None ticked means all', 'uses' => 'Uses', 'deactivate' => 'Deactivate',
	'shipping_help' => 'Buyers choose a zone at checkout. Charge = base + per kg (rounded up, from product weights) + each product\'s extra shipping. Free over: 0 for never.',
	'zone_base' => 'Base charge', 'zone_per_kg' => 'Per kg', 'zone_free_over' => 'Free over', 'zone_new' => 'New zone', 'amounts_in' => 'Amounts in %s.',
	'to' => 'To', 'export_orders' => 'Export orders (CSV)', 'export_lines' => 'Export sold items (CSV)', 'no_sales' => 'No paid orders in this period.',
	'stat_orders' => 'Orders', 'stat_gross' => 'Gross', 'stat_discount' => 'Discounts', 'stat_shipping' => 'Shipping', 'stat_tax' => 'Tax', 'stat_refunded' => 'Refunded', 'stat_net' => 'Net',
	'month' => 'Month', 'top_products' => 'Top products', 'revenue' => 'Revenue',
	'cat_delete_confirm' => 'Delete this category? Its products are kept without a category.',

	// Automation Rules triggers
	'bsar_skst_order_paid' => 'Store: order paid', 'bsar_skst_order_fulfilled' => 'Store: order fulfilled', 'bsar_skst_order_refunded' => 'Store: order refunded',
	'bsar_skst_review_added' => 'Store: product reviewed',
);
foreach ($skst_labels as $skst_key => $skst_value)
	$txt['skst_' . $skst_key] = $skst_value;
unset($skst_labels, $skst_key, $skst_value);

$txt['skst_credits'] = 'Skull Store %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';

$txt['permissiongroup_skullstore'] = 'Skull Store';
$txt['permissionname_skst_view'] = 'Browse the store';
$txt['permissionname_skst_buy'] = 'Place store orders';
$txt['permissionname_skst_manage'] = 'Manage store products, orders, refunds and fulfilment';
$txt['cannot_skst_view'] = 'You are not allowed to browse the store.';
$txt['cannot_skst_buy'] = 'You are not allowed to place store orders.';
$txt['cannot_skst_manage'] = 'You are not allowed to manage the store.';
$txt['permissionhelp_skst_manage'] = 'Includes refunds, reviews moderation and the Skull Store admin pages other than Settings.';

$txt['scheduled_task_skst_hourly'] = 'Skull Store upkeep';
$txt['scheduled_task_desc_skst_hourly'] = 'Cancels unpaid orders past the time limit, ends expired membergroups, and sends wishlist and low-stock alerts.';

// Alerts
$txt['alert_skst_order_paid'] = 'Payment received for {skst_link}.';
$txt['alert_skst_order_fulfilled'] = '{skst_link} has been fulfilled.';
$txt['alert_skst_order_cancelled'] = '{skst_link} was cancelled.';
$txt['alert_skst_order_refunded'] = 'A refund was issued for {skst_link}.';
$txt['alert_skst_staff_new'] = 'New store order: {skst_link}.';
$txt['alert_skst_staff_paid'] = 'Store order paid: {skst_link}.';
$txt['alert_skst_price_drop'] = '{skst_link} on your wishlist is now cheaper.';
$txt['alert_skst_restock'] = '{skst_link} on your wishlist is back in stock.';
$txt['alert_skst_low_stock'] = '{skst_link} is low on stock.';
$txt['alert_skst_group_expired'] = 'Your {skst_link} membergroup from the store has ended.';

// Emails ({forum} {order} {name} {items} {total} {refunded} {tracking} {tracking_line} {url})
$txt['skst_mail_created_subject'] = '{forum}: order {order} received';
$txt['skst_mail_created_body'] = "Hi {name},\n\nThanks for your order {order}.\n\n{items}\n\nTotal: {total}\n\nView or pay for it here:\n{url}";
$txt['skst_mail_paid_subject'] = '{forum}: payment received for order {order}';
$txt['skst_mail_paid_body'] = "Hi {name},\n\nWe have received payment for order {order} ({total}).\n\n{items}\n\nReceipt and downloads:\n{url}";
$txt['skst_mail_fulfilled_subject'] = '{forum}: order {order} is on its way';
$txt['skst_mail_fulfilled_body'] = "Hi {name},\n\nOrder {order} has been fulfilled.\n{tracking_line}\n{url}";
$txt['skst_mail_tracking_line'] = 'Tracking or collection reference: %s';
$txt['skst_mail_cancelled_subject'] = '{forum}: order {order} cancelled';
$txt['skst_mail_cancelled_body'] = "Hi {name},\n\nOrder {order} has been cancelled. If you think this is a mistake, reply with your order number.\n\n{url}";
$txt['skst_mail_refunded_subject'] = '{forum}: refund for order {order}';
$txt['skst_mail_refunded_body'] = "Hi {name},\n\nA refund has been issued for order {order}. Refunded so far: {refunded}.\n\n{url}";
$txt['skst_mail_staff_paid_subject'] = '{forum}: order {order} paid';
$txt['skst_mail_staff_paid_body'] = "Order {order} from {name} has been paid ({total}).\n\n{items}\n\n{url}";
