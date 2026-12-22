# Skull Store 1.2.0

A shop for SMF 2.1 by [BoredSkull](https://boredskull.net). It sells physical products, digital downloads and membergroups. Payments can be manual, by card (Stripe Checkout) or through PayPal. Hooks only, no core edits. ISC licence.

## Features

- **Products:** options with their own price and stock (size, colour…), up to 8 images with a click-through gallery, managed categories, featured products, sorting, search, BBCode descriptions, and a per-product "who can buy" list of membergroups (works with Trust Levels groups).
- **Products in posts:** `[product]12[/product]` shows a product card (image, price, "View in shop") in any post. Managers see the tag for each product on its page.
- **Membergroup products:** sell a group for a number of days or permanently. Buying again extends it. The group is removed when it runs out or is fully refunded, unless the member already had it.
- **Digital downloads:** files are stored on disk (not in the database), licence keys, a download allowance per order line, and "buyers always get the latest version".
- **Checkout:** the cart is saved per member, so it survives logging out and switching devices. Buyers can leave a note for the shop (gift message, delivery instructions). Coupons can be a percentage or a fixed amount, with dates, total and per-member limits, a minimum spend, and product or category limits. Shipping zones charge a base fee, a fee per kg and an extra per product, with free shipping over an amount, and collection is optional. VAT can be included in or added to prices, with a rate per product and tax on shipping.
- **Orders:** alerts and emails to buyers, staff alerts for new and paid orders, a printable receipt or invoice and packing slip, tracking references, private staff notes, full and partial refunds (through Stripe or PayPal) with a choice of which items go back into stock, and search in the fulfilment queue.
- **Terms:** an optional text that buyers must agree to before they place an order.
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

- Stripe: `https://your-forum/skull-store-webhook.php`, with the events `checkout.session.completed`, `checkout.session.expired` and `charge.refunded`.
- PayPal: `https://your-forum/skull-store-webhook.php?gateway=paypal`, with the events `CHECKOUT.ORDER.APPROVED`, `PAYMENT.CAPTURE.COMPLETED` and `PAYMENT.CAPTURE.REFUNDED`.

## Hooks for other mods

- `integrate_skull_store_order_paid`, `_order_fulfilled`, `_order_cancelled`, `_order_refunded`: receive `($order, $extra)`.
- `integrate_skull_store_order_created ($id, $state, $order)`: the 1.0.0 arguments, with the order row added third.
- `integrate_skull_store_order_state ($id, $old, $new)`: the 1.0.0 hook, kept.
- `integrate_skull_store_product_saved ($id, $wasEdit)` and `integrate_skull_store_review ($productId, $member, $rating)`.

## Upgrading from 1.0.0, 1.1.0 or 1.1.1

Use the package manager's upgrade. To have refunds made in the Stripe or PayPal dashboard recorded, add the refund event to your webhook there (see above). From 1.1.0 it also adds the buyer and staff note columns and the `[product]` BBCode. From 1.0.0 it also:

- moves stored files out of the database onto disk
- turns free-text categories into managed categories
- turns the single coupon into a coupon
- turns the flat shipping fee into a "Standard" shipping zone
- fills in buyer names on old orders

Old image and order links keep working. Orders that 1.1.1 wrongly marked as refunded are not changed back. The Stripe webhook address doesn't change.

## Uninstalling

A normal uninstall keeps all store data and removes the hourly task. Ticking **Remove all data** also drops the store tables, settings, permissions and store alerts, and deletes the stored files. Membergroups that members bought are left as they are.

## Changelog

### 1.2.0

**Security**

- Store managers who aren't administrators can no longer sell (and so give themselves) a membergroup with power over the forum, or a protected one.

**Fixes: payments and orders**

- On MySQL and MariaDB, refunding half an order or more marked all of it as refunded, which also stopped downloads and took bought membergroups away.
- Pressing "Refund" twice refunded a partial amount twice.
- Refunding the second of two purchases of a membergroup also ended the first.
- Buyers of a protected membergroup paid and didn't get it, and protected groups never ran out.
- A PayPal order that had lapsed could never be paid again.
- Free orders couldn't be cancelled by staff.
- 25 unpaid orders whose gateway didn't answer stopped every later unpaid order from being cancelled.
- Buyers of downloads were told their order was "on its way", with an empty tracking reference.
- Per-member coupon limits are checked again as the order is placed, so two checkouts at once can't get round them.
- Refund requests carry the order's own reference, so a reinstalled forum can't be answered with an older order's refund.
- New PayPal keys are used at once, instead of when the old access token runs out.

**Fixes: PostgreSQL**

- The first try at installing stopped with an error.
- Nothing could be put in the cart, and reviews weren't saved.

**Fixes: elsewhere**

- Low-stock lists ignored the stock of options, and alerts didn't name the option.
- Wishlist alerts only covered the first 2,000 saved items, and reports only the first 20,000 orders. Neither has a limit now.
- Names with `&` and emoji in titles showed as codes. An emoji in a full-length title caused a database error.
- Every database index was created twice. The upgrade removes the spare ones.
- A coupon for many categories could lose some of them. It is now refused with a message.
- Carts and wishlists of deleted members are removed.

**New**

- Refunds made in the Stripe or PayPal dashboard are recorded on the order.
- Buyers can cancel an order they haven't paid for.
- Terms that buyers must agree to. The order shows when they did.
- The cart keeps what was typed and shows what is wrong in place. It fills in the last address used.
- Old prices, shown crossed out.
- Name the shop whatever you like.
- Manual payment can be switched off when Stripe or PayPal is on.
- Products nobody has ordered can be deleted.
- Product pages describe themselves to search engines and link previews.
- The settings page says when test keys are in use.

**Efficiency**

- An ordinary forum page loads 7 KB of the mod's code instead of 90 KB.
- Lists use small copies of product images, made the first time they are needed. This needs PHP's GD extension; without it the full images are used.
- Images skip the forum's theme, and don't count as page views.
- Fewer database queries in the shop and the cart. Reports are added up by the database, and exports are written out as they are read.

**For developers**

- The shop's own code moved to `SkullStoreCore.php`. `SkullStore.php` holds only the hooks, so load `SkullStoreCore.php` if you call `skst_` functions.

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
