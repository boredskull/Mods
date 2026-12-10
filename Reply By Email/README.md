# Reply by Email 1.1.1

SMF 2.1.x · PHP 7.1+ with OpenSSL (AES-256-GCM) · Mailgun · ISC licence · by BoredSkull

Members reply to forum topics straight from their inbox. Each reply goes into a staff review queue before it is posted, unless you turn on trusted auto-publish (off by default). The mod uses hooks only and makes no SMF core edits.

## How it works
1. Mailgun receives mail for a dedicated reply subdomain and forwards it to `https://YOUR_FORUM/bs-reply-inbound.php`.
2. Every request must carry a valid Mailgun webhook signature that is less than 5 minutes old.
3. The `reply-<secret>@your-reply-domain` address identifies one member and one topic. The sender address must match both that address and the member's current account email.
4. The reply text is pulled out of the email (quotes, attributions and signatures are removed), then queued.
5. Staff publish or reject it from the admin page or the Moderation Center. Publishing re-checks the member's permissions, bans, warnings, activation and board visibility at that moment.

## New in 1.1.1
**Fixes**
- **Mailgun retries no longer create duplicates.** Mailgun signs every retry with a new token, so 1.1.0's token-based check let a retried email through as a second submission (and, for auto-publish groups, a second post) whenever the forum saved the first attempt but Mailgun never got the answer. Duplicates are now recognised by the email's own Message-ID, per reply address. The webhook token is still recorded, so a signed request can't be replayed with different content.
- **Out-of-office replies are ignored.** Once notifications carry a reply address, holiday autoresponders reply to it. Mail marked `Auto-Submitted`, `X-Autoreply`/`X-Autorespond`, `Precedence: bulk/junk/list/auto_reply`, or with an "Automatic reply"/"Out of Office" style subject is now rejected (setting, on by default).
- **Reviewers can reach the queue.** SMF's Moderation Center turns away members who only have "Review emailed replies". `?action=bsreplyemail` now shows them the queue directly, and they get an "Email replies" menu link.
- The stylesheet loads from the default theme, so the queue is styled on custom themes too.
- Notification reply addresses now work on PostgreSQL for members whose stored email has capital letters.
- Reply addresses that expired more than 30 days ago and never received an email are removed by daily maintenance.
- Credits line follows the usual BoredSkull format (1.1.0 still added "by").

**New**
- **Profile › Modify Profile › Reply by Email** for members: see their live reply addresses (topic, how many emails, expiry), revoke one or all, see what happened to their recent emailed replies, and turn off reply addresses in their notification emails (which also revokes the ones already sent).

## New in 1.1.0
**Automatic reply addresses (optional)**
- Topic notification emails can carry a private `Reply-To` address for that member and topic, so members just press Reply.
- The address is derived from SMF's auth secret, so the database never stores it in plain text. It is reused until it is close to expiring.
- Plain-text notifications get a `##- Reply above this line -##` marker so the quoted copy is cut off cleanly.

**Sender checks**
- Mailgun's SPF, DKIM and spam results are recorded and shown as badges in the queue.
- A result is trusted only when Mailgun's header appears exactly once, so a forged copy of the header cannot pass.
- Options: reject mail that Mailgun flags as spam (on by default), and reject mail unless SPF or DKIM passes.

**Trusted auto-publish (optional, off by default)**
- Choose membergroups whose replies go live straight away.
- This happens only when SPF and DKIM both pass and Mailgun says the mail is not spam. Every normal permission, ban and warning check still applies.
- Anything else waits in the queue.

**Review**
- New `Review emailed replies` permission and a Moderation Center page that shows the pending count, so moderators can work the queue without admin access.
- Staff can tidy the reply text before publishing; the original email stays in the record.
- Rejections can include an optional reason, which is sent to the member.
- Bulk reject, and status filters (Pending, Publishing, Published, Rejected, Failed, All).
- Members get an alert when staff publish or reject their emailed reply.
- Options: published replies can count towards post count (on boards that count posts), and can trigger normal topic notifications.

**Reply addresses**
- Create an address using a member ID, username or display name, plus a topic ID or a pasted topic link.
- The address lifetime and the hourly limit per address are now settings.
- The address list shows where each address came from (manual or notification), how many emails it has received and when it was last used, and has a filter for live addresses.
- Revoke in bulk: every address for one member, or every notification address.

**Admin**
- The admin page is split into Queue, Reply addresses, Audit log and Settings. The audit log, which was recorded but never shown before, can now be viewed.
- Optional daily purge of reviewed email text after N days.

**Integrations**
- New `integrate_bsrbe_published` hook.
- When the other BoredSkull mods are installed: an Auto Reactions trigger (`bsrbe_published`) and API events (`reply_email.received`, `reply_email.published`).

## Fixes in 1.1.0
- Expired addresses were listed as "Active". They now show Active, Expired or Revoked.
- Revoking could be sent an invalid ID and reported success without checking anything. It now validates the ID and reports how many addresses it revoked.
- When Mailgun's `stripped-text` was present but empty, a good `body-plain` was ignored and the email rejected.
- Quote trimming broke on any line starting with "From:". It also missed Gmail's wrapped "On … wrote:" lines, Outlook separators and non-English attributions, and threw away bottom-posted or inline replies. All of these are now handled.
- Zero-width and control characters are now stripped from reply text.
- The 1.0.1 plaintext key clean-up used `updateSettings(null)`, which SMF cannot store. The setting row is now deleted properly.
- The tab label set in `integrate_modify_modifications` was overwritten by SMF. The tab now comes from the admin area subsection only.
- Upgrades now work from 1.0.0, 1.0.1 and 1.0.2 (previously only from 1.0.1).
- Inline styles have moved to `bsreplyemail.css`.
- Credits now use the standard BoredSkull line.
- Uninstalling with "Remove all data" now drops the tables, settings, alerts and permission. A normal uninstall still keeps everything.

## Setup
1. Install the package and check that `bs-reply-inbound.php` is in your forum root.
2. Go to **Admin › Configuration › Modification Settings › Reply by Email › Settings**. Enter the reply domain and your Mailgun **Webhook Signing Key** (not your API key), then enable the queue.
3. In Mailgun, point the MX records of a dedicated reply subdomain at Mailgun. Create a Route that matches that domain and forwards to `https://YOUR_FORUM/bs-reply-inbound.php`.
4. Either tick **Add a private reply address to topic notification emails**, or create addresses by hand under **Reply addresses**.
5. Give moderators the **Review emailed replies** permission if they should work the queue.

## Things to know
- A Mailgun signature proves that Mailgun delivered the request. It does not prove who wrote the email. A reply address works like a password: anyone holding it, who can also send from the member's address, can queue a reply. Keep auto-publish for groups you trust.
- Automatic addresses rely on SMF adding its `Message-ID` header (`-m…` or `-t…`) to topic notifications, through `integrate_outgoing_email`. If you have ticked *Don't add a Message-ID header* in mail settings, no reply addresses are added. Digests and any email that links more than one topic are left alone.
- Only replies to existing, approved, unlocked topics on boards that guests can see are accepted. The mod never creates topics, accepts attachments or handles PMs.
- If the server stops halfway through publishing, the reply stays in **Publishing** and is never retried automatically. After 15 minutes, check the topic, then use *Mark published* (with the message ID) or *Mark failed*.
- A normal uninstall keeps all data. Revoke active addresses first if you are removing the mod for good.

## Verification status (1.1.0)
- 136 assertions pass on the SQLite SMF stand-in.
- They cover:
  - the upgrade from 1.0.2, including the key migration
  - webhook signature, freshness, duplicates and rate limits
  - quote trimming
  - SPF, DKIM and spam handling, including forged headers
  - staff and moderator review, edits, bulk reject, alerts and bans
  - reconciling uncertain publications
  - trusted auto-publish
  - automatic `Reply-To` addresses
  - route admin, settings validation, every admin view rendering, daily purge and the remove-data uninstall
- Not yet tested on a live SMF forum, with real Mailgun delivery, or on PostgreSQL.
- 1.1.1: 23 further checks against a real SQLite database cover retry and replay handling, auto-reply detection, PostgreSQL-style email matching, opt-out, the member page, reviewer access and the daily prune. Still not tested with real Mailgun delivery.
