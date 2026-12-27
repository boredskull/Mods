# Skull Classifieds 1.2.1

A marketplace for SMF 2.1.x from BoredSkull.net. ISC licence. Build your forum, your way!

## What's new in 1.2.1

- Security: members who are banned from posting, or muted by the warning system, can no longer post or edit listings, make offers, bid or buy. Orders already placed can still be paid.

## What's new in 1.2.0

- **Fixed:** the credits page showed "Skull Classifieds by BoredSkull" with no version number.
- **Fixed:** on PHP 8.5, every Stripe request logged a deprecation notice for `curl_close()`.
- **Faster:** now that the scheduled task runs reliably, Classifieds pages catch up on ended auctions and released reservations at most once a minute (with SMF caching on), instead of running three database queries on every page view.
- **Faster:** the stylesheet only loads for members who can see Classifieds.
- **New:** direct upgrade from 1.0.0 – 1.1.2 in Package Manager. There is no need to uninstall first.

## What's new in 1.1.2

- **Fixed:** the 15-minute scheduled task never loaded its code, because SMF 2.1 has no `integrate_autotask_include` hook. The task now names its own file, so auctions end and reservations are released on time even on quiet forums. Before this fix, catch-up only happened when someone opened Classifieds.
- **Fixed:** alerts always said "Someone" instead of linking the member who made the offer, bid, approval and so on.
- **New:** a payment that arrives for an ad no longer reserved for that buyer is refunded automatically instead of only being logged.
- **New:** a buyer who accepts the seller's counter-offer goes straight to card checkout, the same as Buy now. Offer actions now also fire `integrate_skull_classifieds_changed`.
- **Improved:** listings from deleted members show "Guest" without a broken profile link or a 1970 join date.
- **Improved:** the forum raises its memory limit as needed before decoding large photos, instead of failing on big camera images.
- **Improved:** removing data on uninstall also clears the cached settings.

## Requirements

SMF 2.1.x, PHP 7.0 or newer with GD (photos) and cURL (Stripe), and a transactional database (InnoDB on MySQL/MariaDB, or PostgreSQL).

## Installing or upgrading

Upload the ZIP under Admin → Package Manager and install it. Settings live under **Configuration → Skull Classifieds** (General, Categories, Payments).

**Upgrading from 1.0.0 – 1.2.0:** choose Upgrade in Package Manager (or uninstall *without* ticking "remove data", then install 1.2.1). The installer:

- adds the new columns and tables
- moves categories from the old comma-separated setting into a table, so renaming one never orphans listings
- converts stored text to SMF's normal escaped form
- moves base64 photos out of the database into re-encoded files, which strips EXIF and GPS data
- re-registers the scheduled task so SMF loads its file itself (see What's new)

It is safe to run the installer more than once.

## Trading

- **Listing types:** fixed price, auction, wanted, swap and giveaway.
- **Photos:** up to 20 per listing (the default is 6), as JPEG, PNG or WebP. Each photo is re-encoded with GD. That drops EXIF and GPS data, applies the camera orientation, caps the image at 1600 px and makes a thumbnail. Files are stored in `skc_photos/` with random names and are served through a permission check.
- **Descriptions:** written in the standard SMF editor, so BBCode, smileys and editor mods all work.
- **Buy now:** reserves a fixed-price ad for the buyer at the asking price.
- **Private offers:** either side can counter, and accepting reserves the ad. A reserved buyer has a set number of hours to pay (the default is 48). After that the ad goes back on sale and both sides are alerted.
- **Auctions:** there's a minimum bid increment (the default is 1.00), a bid history and an optional soft close.
- **Relist and bump:** a seller can relist an expired or closed ad. A seller can also bump a live ad once per interval (the default is 24 hours; 0 turns bumping off).
- **Featured listings:** moderators can feature an ad for free. Sellers can also buy featured placement through Stripe when the admin sets a price. Featured ads show first in Browse with a highlight.
- **Closing deals:** sellers can close a finished deal even after the ad has expired.

## Payments (Stripe Connect)

Turn this on under Configuration → Skull Classifieds → Payments.

1. Enter your Stripe secret key.
2. Add a webhook endpoint at `https://YOUR-FORUM/skc_stripe_webhook.php` for these events: `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.expired` and `charge.refunded`. Paste its signing secret into the settings.
3. Optional: add a Connect endpoint for `account.updated` with its own secret. This keeps each seller's status current.
4. Set the forum fee (0–50%) and, if you want, a price for featured placement.

Sellers connect a Stripe Express account under Classifieds → Payouts. When the seller is ready, the reserved buyer or auction winner sees **Pay by card**. Checkout is hosted by Stripe, and the money goes straight to the seller minus the forum fee (destination charges). An order is only marked paid from data that Stripe signed or that the forum fetched from Stripe itself. On paid, the ad becomes **Sold** and both sides get an alert. Refunds are made in the Stripe dashboard and are picked up by the webhook. If a seller reopens or closes a reserved ad, or a moderator hides it, any checkout the buyer still has open is cancelled, so an ad can never be paid for twice. If a payment still arrives for an ad that is no longer reserved for that buyer, it is refunded in full automatically (the transfer and forum fee are reversed too) and the buyer is alerted.

A restricted Stripe key needs write access to Accounts, Account Links, Checkout Sessions, Login Links and Refunds.

## Alerts

Members get SMF alerts for:

- offers, counter-offers, accept, decline, withdraw and Buy now
- bids, being outbid, auction results, and auctions that end without bids
- expiry, approval, hiding and featuring
- payments and refunds
- reports and pending listings (moderators only)

Members can switch each group on or off under Profile → Alerts. A scheduled task runs every 15 minutes to end auctions and release unpaid reservations. Classifieds pages also do the same catch-up, so quiet forums stay correct.

## Administration

There are three permissions, in their own "Skull Classifieds" group. Guests can only ever have Browse.

Moderators can:

- approve listings (the listing's clock starts on approval)
- edit any listing that has no bids (it keeps its current status)
- hide and unhide listings (unhiding puts the ad back in the state it was in)
- feature listings
- dismiss reports

The classifieds also show up in Who's Online and on the credits page.

A normal uninstall removes the files, hooks and scheduled task, and keeps your data. Ticking SMF's "remove data" box also removes listings, photos, orders, sellers, alerts, settings and permissions.

## For companion mods

Text fields (title, town, description, report and category names) are stored escaped, the same way SMF stores message subjects. `skc_public_listing($id)` returns a listing only if the current member is allowed to see it.

| Hook | Arguments | When it fires |
| --- | --- | --- |
| integrate_skull_classifieds_saved | Listing ID, resulting status | After a listing is created or edited |
| integrate_skull_classifieds_changed | Listing ID, action, acting member ID | After a bid, Buy now, an offer action, a state change, moderation or payment |

## Testing before you go live

Use separate seller, buyer, second-buyer and moderator accounts. Use Stripe **test mode** with the Stripe CLI (`stripe listen --forward-to https://YOUR-FORUM/skc_stripe_webhook.php`). Go through:

1. Onboard a seller.
2. Buy now, then pay with card 4242 4242 4242 4242.
3. Make an offer, counter it and accept it.
4. Let a reservation time out.
5. Run an auction, outbid, win, then pay.
6. Make a refund. Then reopen a reserved ad while its checkout tab is still open, pay in that tab, and confirm the automatic refund.
7. Buy featured placement.
8. Bump a listing and relist one.
9. Upload a phone photo and confirm its GPS data is gone.
10. Run the task under Admin → Maintenance → Scheduled Tasks (Run now) and check that an ended auction alerts the winner.
11. Uninstall keeping data, then reinstall.
