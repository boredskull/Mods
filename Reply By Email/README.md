# Reply by Email 1.2.0

SMF 2.1.x, PHP 7.1+, by BoredSkull, ISC licence. Hooks only: no edits to core files.

Members answer forum topics straight from their email. Their replies wait for review, or go straight into the topic for the groups you trust.

## How it works
1. Notification emails carry a private reply address for that member and that topic. The member just presses Reply.
2. The reply reaches your forum through Mailgun, or through your own mail server.
3. The mod checks that it came from the member's own email address, takes out the quoted text and the signature, and puts the reply up for review.
4. Your staff publish or reject it. Bans, warnings and permissions are checked at that moment.

## Setting it up
Go to Admin, Configuration, Modification Settings, Reply by Email, Settings.

**With Mailgun:** point the MX records of a subdomain such as reply.example.com at Mailgun, make a route for it that forwards to `https://YOUR_FORUM/bs-reply-inbound.php`, and fill in the domain and your webhook signing key.

**With your own mail server:** have it pipe the email for a subdomain, or for one mailbox that supports plus addresses, to `php -q /path/to/forum/bs-reply-inbound.php`. In cPanel that is a forwarder or default address with "Pipe to a Program". The settings page shows the command. If your server adds an Authentication-Results header, fill in its name so that SPF, DKIM and DMARC results count.

Then tick "Add a private reply address to notification emails", and give your moderators the "Review replies by email" permission.

## Good to know
- The checks say where an email was sent from, not who typed it. A reply address works a little like a password, so keep "publish straight away" for groups you trust.
- Files are left out; the text still comes through. New topics and personal messages can't be sent by email.
- Topics take replies only where guests can read, unless you change that in the settings.
- If you ticked "Don't add a Message-ID header" somewhere in your mail setup, no addresses are added: the mod recognises notifications by it.
- If the server stops halfway through publishing, the reply is kept under "Interrupted" and never tried again by itself.

## Upgrade and uninstall
Upgrades from 1.0.0 to 1.1.1 with the Package Manager; addresses, replies and settings are kept, and addresses that members already have keep working. A normal uninstall keeps the data; ticking "Remove all data" deletes it. Posts stay.

## For developers
- `integrate_bsrbe_received` (id_submission, id_topic) and `integrate_bsrbe_published` (id_submission, id_topic, id_msg, id_member, auto).
- Automation Rules trigger `bsrbe_published`; API events `reply_email.received` and `reply_email.published`.
- `BSReplyEmail.php` holds the hooks. `BSReplyEmailMail.php` and `BSReplyEmailPages.php` are loaded only for mail and for the mod's own pages.

## New in 1.2.0
**Fixes**
- On PostgreSQL no reply was ever accepted: each one ended in a database error.
- Emoji in a reply were published as codes such as `&#127881;` on databases without utf8mb4.
- Opening an alert about a reply led to the board index instead of the post.
- A reply with a picture in the signature was refused without a word. Files are now left out and the text is kept.
- Replies that only came as HTML were refused.
- A long reason with accents for a rejection gave a blank page, and the member wasn't told.
- A reply that was waiting could not be published any more once its address had expired.
- Reloading the page after publishing or rejecting sent the action again.
- Making an address for a topic that doesn't exist gave a "missing or off limits" page.
- Family and other combined emoji were taken apart.

**Lighter**
- 6 KB of code on every page instead of 62 KB.
- Adding reply addresses to six notifications takes 13 queries instead of 36, and 7 instead of 24 when they already have one. Members are now looked up by index.
- The number of waiting replies comes with the settings instead of a query in every Moderation Center page.

**New**
- Your own mail server instead of Mailgun, and plus addresses for a single mailbox.
- Topics in boards that only members can read (off until you choose it).
- Quote and mention emails get a reply address too.
- Members get an email when their reply could not be accepted, and why. Refused emails are in the log, and the settings page shows the last email that came in.
- Alerts for reviewers when a reply is waiting. Publish several at once; nothing to tick when the sender checks out.
- Regular members and post count groups can be allowed to publish straight away.
- Staff can publish replies from members whose posts need approval.
- Long lines that mail programs break are put back together. More languages of quote headers and phone signatures.
- Deleted accounts leave no address or email text behind, and the log keeps one year.
- New settings pages and review queue that work on phones.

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

### Fixes in 1.1.0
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
