# Skull Store 1.1.1

A shop for SMF 2.1 by [BoredSkull](https://boredskull.net). It sells physical products, digital downloads and membergroups. Payments can be manual, by card (Stripe Checkout) or through PayPal. Hooks only, no core edits. ISC licence.

## Features

- **Products:** options with their own price and stock (size, colour…), up to 8 images with a click-through gallery, managed categories, featured products, sorting, search, BBCode descriptions, and a per-product "who can buy" list of membergroups (works with Trust Levels groups).
- **Products in posts:** `[product]12[/product]` shows a product card (image, price, "View in shop") in any post. Managers see the tag for each product on its page.
- **Membergroup products:** sell a group for a number of days or permanently. Buying again extends it. The group is removed when it runs out or is fully refunded, unless the member already had it.
- **Digital downloads:** files are stored on disk (not in the database), licence keys, a download allowance per order line, and "buyers always get the latest version".
- **Checkout:** the cart is saved per member, so it survives logging out and switching devices. Buyers can leave a note for the shop (gift message, delivery instructions). Coupons can be a percentage or a fixed amount, with dates, total and per-member limits, a minimum spend, and product or category limits. Shipping zones charge a base fee, a fee per kg and an extra per product, with free shipping over an amount, and collection is optional. VAT can be included in or added to prices, with a rate per product and tax on shipping.
- **Orders:** alerts and emails to buyers, staff alerts for new and paid orders, a printable receipt or invoice and packing slip, tracking references, private staff notes, full and partial refunds (through Stripe or PayPal) with a choice of which items go back into stock, and search in the fulfilment queue.
- **Reviews:** verified buyers only, with optional approval and star ratings in the shop.
- **Wishlist:** alerts when a saved item drops in price or comes back into stock.
- **Admin › Configuration › Skull Store:** settings, categories, coupons, shipping zones, and sales reports with CSV export.
- **Hourly task:** cancels unpaid orders after a set number of days (checking the gateway first), ends expired membergroups, and sends wishlist and low-stock alerts.
- **BoredSkull ecosystem:** Automation Rules triggers (`skst_order_paid`, `skst_order_fulfilled`, `skst_order_refunded`, `skst_review_added`), REST API webhooks (`store.order_created`, `_paid`, `_fulfilled`, `_cancelled`, `_refunded`), and integration hooks for other mods (below).

## Payment setup

Keys go in `Settings.php`, never in the database:

```php
// Stripe
define('SKULL_STORE_STRIPE_KEY', 'sk_live_...');
define('SKULL_STORE_STRIPE_WEBHOOK', 'whsec_...');
// PayPal
define('SKULL_STORE_PAYPAL_CLIENT', '...');
define('SKULL_STORE_PAYPAL_SECRET', '...');
define('SKULL_STORE_PAYPAL_WEBHOOK', 'WEBHOOK_ID');
// define('SKULL_STORE_PAYPAL_SANDBOX', true); // while testing
```

Webhook addresses (also shown on the settings page):

- Stripe: `https://your-forum/skull-store-webhook.php`, with the events `checkout.session.completed` and `checkout.session.expired`.
- PayPal: `https://your-forum/skull-store-webhook.php?gateway=paypal`, with the events `CHECKOUT.ORDER.APPROVED` and `PAYMENT.CAPTURE.COMPLETED`.

## Hooks for other mods

- `integrate_skull_store_order_paid`, `_order_fulfilled`, `_order_cancelled`, `_order_refunded`: receive `($order, $extra)`.
- `integrate_skull_store_order_created ($id, $state, $order)`: the 1.0.0 arguments, with the order row added third.
- `integrate_skull_store_order_state ($id, $old, $new)`: the 1.0.0 hook, kept.
- `integrate_skull_store_product_saved ($id, $wasEdit)` and `integrate_skull_store_review ($productId, $member, $rating)`.

## Upgrading from 1.0.0 or 1.1.0

Use the package manager's upgrade. From 1.1.0 it adds the buyer and staff note columns and the `[product]` BBCode. From 1.0.0 it also:

- moves stored files out of the database onto disk
- turns free-text categories into managed categories
- turns the single coupon into a coupon
- turns the flat shipping fee into a "Standard" shipping zone
- fills in buyer names on old orders

Old image and order links keep working. The Stripe webhook address doesn't change.

## Uninstalling

A normal uninstall keeps all store data and removes the hourly task. Ticking **Remove all data** also drops the store tables, settings, permissions and store alerts, and deletes the stored files. Membergroups that members bought are left as they are.

## Changelog

### 1.1.1

**Fixes**

- Opening a store alert now goes to the order or product. It used to lead to a broken address.
- "You are not allowed…" errors for the store permissions now show proper text instead of `cannot_skst_manage`.
- "Regular members" can now be ticked in a product's "who can buy" list.
- A "who can buy" list too long to save is refused, instead of being cleared (which opened the product to everyone).
- Amounts like `3,50` are refused with a clear message instead of being read as 350.00. Thousands separators (`1,250.00`) still work.
- Percentage coupons refuse values such as `12.5` instead of quietly saving 12.
- Partial refunds no longer put every item back into stock. Staff now tick the items to restock.
- Shop cards, the product page and wishlist price-drop alerts use option prices, so "From" shows whenever options cost different amounts.
- Names and categories are shortened by characters, never mid-character.
- CSV export is ready for PHP 8.4.
- `integrate_skull_store_order_created` was called twice per order with two different sets of arguments. It is now called once, with `($id, $state, $order)`.

**New**

- `[product]ID[/product]` BBCode for product cards in posts.
- BBCode in product and category descriptions (setting, on by default).
- Buyer note at checkout, shown on the order, receipt, packing slip and CSV export.
- Private staff notes on orders.
- Breadcrumbs for categories, products, cart, review, orders and the editor.
- Product gallery: thumbnails switch the main image.
- Choosing an option shows its price and stock straight away.
- The product editor shows only the fields for the chosen product type.
- Guests see "Log in or sign up to buy this" on products.

### 1.1.0

**Fixes**

- Pending card orders whose checkout was never created can now be cancelled. "Check with gateway and cancel" asks Stripe or PayPal first, so a paid order is recorded as paid rather than cancelled.
- Unpaid orders now expire after a set number of days, and their stock is released.
- Paid orders can be refunded in full or in part, with optional restocking.
- Webhooks never return an SMF error page. A webhook that loses a race with the buyer's "Check payment status" returns a clean 204.
- A Stripe checkout rejected because of a bad key or amount now retries with a new idempotency key, so a corrected setting works straight away.
- Files are stored on disk and streamed. Files that are no longer needed are deleted. The size limit is now an admin setting.
- Images are cached by the browser (ETag and 304).
- ISC licence and credits hook, matching the other BoredSkull mods.
- "Remove all data" now really removes everything.
- Staff can see the buyer's name, profile and email.
- Text lengths are counted in characters. Search treats `%` and `_` as plain text.
- The menu button sits after Members. The store appears in Who's Online. It has its own admin area.
- Prices are entered as `3.50` everywhere. Styling moved to `skullstore.css`.
- The Stripe API version is pinned. The checkout session is cleaned up after an order.

**New features:** options, categories, images, featured products and sorting; membergroup products; coupons; shipping zones; VAT; refunds; PayPal; saved carts; reviews; wishlist alerts; download updates; order alerts and emails; receipts and packing slips; reports and CSV export; the hourly task; ecosystem events.

### 1.0.0

First test build.
