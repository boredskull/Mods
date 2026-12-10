# AdPro 1.1.1

Sell and run ads on SMF 2.1. By [BoredSkull](https://boredskull.net). Hooks only, no theme or core edits. ISC licence.

## Ad places (no template edits)

- **Every page:** top of page, below the menu, above the footer, very bottom, left and right towers, welcome area.
- **Board index:** top, bottom, and between categories (after category 1, 2…, or every Nth).
- **Topic list:** top.
- **Topics:** above the posts, between posts (after #1, #3…, or every Nth), after the last post.
- **Link words:** chosen words in post text become sponsored links.
- **Custom places:** put `<?php if (function_exists('adp_ssi')) adp_ssi('place_id'); ?>` in a theme, portal block or SSI page, or use the `<iframe>` code from Admin › AdPro › Ad places on another site.

The between-categories and welcome places look for SMF 2.1's default markup (`main_container`, `inner_section`). Themes that rename those simply don't show those two places.

## Ads

- **Types:** banners, text ads, sponsored posts (look like a post, labelled Sponsored), link words, and HTML code (staff only, for ad networks and house ads).
- **Targeting:** membergroups (only or never), boards, countries, device, days of the week, hours, views per visitor per day, and weight for rotation.
- **Countries:** read from Cloudflare's `CF-IPCountry` header, a GeoIP server variable, or PHP's geoip extension. Country-targeted ads don't show when none of these is available.
- **Ad-free groups:** the "Never show ads" permission (pairs well with a Skull Store membergroup product).
- **Stats:** impressions are written once per page. Clicks are counted once per visitor per campaign per day. Bots are never counted. Links use `rel="sponsored"`.
- **Viewable impressions (optional):** count an impression only once at least half the ad has been on screen for one second.
- **UTM tags (optional):** adds `utm_source`, `utm_medium` and `utm_campaign` to advertisers' links, unless the link already has UTM tags.

## Selling

- **Packages:** sold per place, by impressions, clicks, days or flat, with an optional number of slots (limited inventory) and optional staff approval.
- **Advertisers:** buy from the Advertise page, upload their ad (with a live preview as they type), choose targeting and a start date, and pay by card (Stripe), PayPal or manually. Their dashboard shows live stats with a 30-day chart. They can edit, pause, resume and renew. Edits go back to review when the package needs approval.
- **Coupons:** percentage or fixed discounts, for all or chosen packages, with a use limit and an expiry date. Cancelled unpaid orders give their use back.
- **Invoices:** every paid order has a printable invoice with a sequential number, your business name, address and VAT number, and an optional tax-inclusive breakdown. Advertisers can add their own company details.
- **Waiting lists:** members can join the waiting list of a sold-out package. When a place frees up, the next members are alerted and emailed and have a week to buy.
- **Weekly reports (optional):** a Monday email to each advertiser with every campaign's impressions, clicks and CTR for the last 7 days. Advertisers can turn it off.
- **Staff:**
  - approve or reject with a reason
  - edit or end any campaign
  - refund in full or in part (a full refund stops the campaign)
  - "Check with gateway and cancel" for stuck card orders
  - unpaid orders expire after a set number of days
- **Complimentary campaigns (no charge):** staff can:
  - tick **Complimentary** when buying any package (with a reason, and optionally for another member)
  - make any unpaid order complimentary (the gateway is checked first, so a payment in progress is never given away)
  - create house or prize campaigns directly in Admin › AdPro › Campaigns

  Each one keeps an order record at 0 with the reason and list price, and shows as complimentary in reports.
- **Revenue sharing:** members can add their own ad code. Once approved, it replaces the forum's ad on topics they started a set percentage of the time.
- **Overview:** the admin home page shows what needs doing (ads to review, unpaid orders, setup problems), 30-day revenue, impressions and CTR, a chart, top campaigns and campaigns ending soon.
- **Reports:** impressions, clicks, CTR, revenue, complimentary campaigns and revenue sharing, with a chart and CSV export of daily stats and orders.

## Importers (Admin › AdPro › Import)

- **SMFHacks Ad Management (free):**
  - every ad becomes one house campaign per place it used, with boards, post and category positions, and hits
  - PHP ads, which Ad Management ran with `eval()`, are imported **paused**, because AdPro never runs PHP
  - optionally copies "hide ads from admins", and gives groups that couldn't see ads the "Never show ads" permission
  - shows a preview first, can be run again safely, and never changes the old tables
- **SMFHacks Ad Seller Pro:** its table layout isn't published, so AdPro finds any `adseller` tables, matches columns by name and shows a preview before importing. Imported ads keep their advertiser, link, image, views, clicks and end date where found. **Best effort: please check the preview on a real Ad Seller Pro install.**

## Payment setup

Keys go in `Settings.php`. If AdPro's own keys aren't set, it uses Skull Store's (`SKULL_STORE_…`).

```php
define('ADPRO_STRIPE_KEY', 'sk_live_...');
define('ADPRO_STRIPE_WEBHOOK', 'whsec_...');
define('ADPRO_PAYPAL_CLIENT', '...');
define('ADPRO_PAYPAL_SECRET', '...');
define('ADPRO_PAYPAL_WEBHOOK', 'WEBHOOK_ID');
// define('ADPRO_PAYPAL_SANDBOX', true);
```

Webhooks:

- Stripe: `https://your-forum/adpro-webhook.php` (`checkout.session.completed`, `checkout.session.expired`).
- PayPal: `https://your-forum/adpro-webhook.php?gateway=paypal` (`CHECKOUT.ORDER.APPROVED`, `PAYMENT.CAPTURE.COMPLETED`).

AdPro and Skull Store can share one Stripe account: each one ignores the other's sessions.

## Ecosystem

- Automation Rules triggers: `adp_order_paid`, `adp_campaign_approved`, `adp_campaign_expired`.
- REST API webhooks: `ads.order_created`, `ads.order_paid`, `ads.campaign_live`, `ads.campaign_expired`, and others.
- Integration hooks `integrate_adpro_<event>`.
- Alerts and emails for advertisers and staff.

## Uninstalling

A normal uninstall keeps all data and removes the hourly task. **Remove all data** drops AdPro's tables, settings, permissions and alerts, and deletes the banner images. Ad Management and Ad Seller tables are never touched.

## Changelog

### 1.1.1

Fixed:

- **Ad links could be used as an open redirect.** `?action=adpro;sa=go;c=N` redirected to any campaign's link, including ads still waiting for review, rejected or unpaid, so anyone placing an order could make the forum forward visitors to a link staff never approved. Only ads that have run (active, paused or finished) redirect now; owners and staff can still test their own.
- **Day-based campaigns lost days while waiting for review.** The clock started at payment, so an ad that sat in review for three days lost three of its days. Days now start when the ad is approved (or on its start date, if later).
- **Complimentary orders could still be charged.** Making an order complimentary while its Stripe Checkout page was still open left that page payable, so the advertiser could pay for a free order with no record of the money. The checkout is now closed at Stripe first; if it can't be closed, nothing changes.
- **Embed codes didn't work on other sites.** SMF's frame protection header stopped the `<iframe>` from loading anywhere but the forum. The embed page now allows framing (it contains only the ad).
- **Limited-slot packages could be oversold** when two members bought the last slot at the same moment. The second order is now refused and its upload removed.
- **Choosing a member by name could pick the wrong one.** Complimentary campaigns for another member and the admin campaign form took the first match for a name. They now accept a member ID (`#42`) or an exact unique name, say when a name is ambiguous, and match names containing `&` or quotes.
- The stylesheet and script load from the default theme, so ads and AdPro pages are styled on custom themes too.
- The "Advertise" menu button is on for new installs (1.1.0 left it off until the settings were saved).

New:

- Advertisers can download their campaign's daily impressions, clicks and CTR as CSV from the campaign page.
- Day-based campaigns waiting for review show "7 days, starting when the ad is approved".

### 1.1.0

New:

- Admin overview page: review queue, unpaid orders, revenue, a 30-day chart, top campaigns, campaigns ending soon and setup checks.
- Live ad preview on the buy, edit and admin campaign forms. HTML code is previewed in a sandbox with scripts off.
- Coupon codes (Admin › AdPro › Coupons).
- Printable invoices with sequential numbers, business details and a tax-inclusive breakdown (Settings › Invoices).
- Waiting lists for sold-out packages.
- Weekly email reports for advertisers.
- Optional viewable impressions and UTM tags (Settings › Ads).

Layout:

- Advertiser pages: tabs, packages grouped by ad place, a numbered three-step order form with an order summary, stat tiles, progress bars and charts.
- Admin pages: status tabs with counts, clearer tables, row actions that open in place, and the package and coupon forms folded away until needed.
- Forms use one labelled row per field with help text underneath. Only the fields for the chosen ad type are shown.

Fixed:

- Link words were added inside SMF's shared post cache, so for a few minutes everyone saw them (including ad-free members) and impressions went uncounted. They are now added per visitor.
- Welcome-area and between-category ads counted impressions that were never saved, and the welcome ad was counted even on themes without a welcome area.
- Guests opening a buy page logged "Undefined array key cannot_adpro_buy" errors.
- Guests could be given the buy, manage or ad-free permissions.
- Staff alerts for new and paid orders linked to the wrong page, and revenue-sharing alerts went to a campaign page.
- The place style setting ("Like a post") had no effect.
- A failed checkout (for example below the card minimum) left the uploaded image behind.
- Saving an advertiser's campaign in the admin could move it to another member with the same name.
- "End now" could be used on campaigns that were not running.

### 1.0.0

First release.
