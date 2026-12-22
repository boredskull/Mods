# Ban Appeals 1.2.0
BoredSkull Mods Ecosystem | SMF 2.1.x | PHP 7.3 or newer with OpenSSL | ISC

Lets banned members appeal their ban, with email verification, and gives staff a queue to answer from.

New installations are off until you enable them. Upgrades from 1.0.1, 1.0.2 and 1.1.0 keep settings, appeals, notes and history.

## Setting up
1. Install the package. You are taken to Admin > Configuration > Modification Settings > Ban Appeals.
2. Tick "Enable public ban appeals".
3. Send yourself through it once with a test account, so you know your forum's email works.

The public form is at `https://your-forum/ban-appeal.php`. With "Link to the appeal form on SMF's ban messages" on, banned members see the link under the ban message.

## For members
- The form takes an account name, registered email and appeal. It never says whether the account or the ban exists.
- If the details match, a verification link is emailed. It works once, for one hour, and has to be confirmed with a button, so mail scanners can't use it up.
- After confirming, the member gets a private link to follow the appeal, read messages and answer questions. The link stops working if the account's email address changes.
- One appeal per ban, unless you allow another after a number of days.

Only bans on a member account can be appealed here. IP, hostname and email-only bans can't.

## For staff
- The queue is in the Moderation Center (Members > Ban Appeals) and at `index.php?action=bsbanappeals`. It needs the "Manage ban list" permission. Open appeals are counted on the Moderate button.
- Filter by outcome, search by member or appeal number, or show only the ones assigned to you.
- Ask the member a question, add private notes, assign the case, then deny, lift, shorten or close.
- Lift and shorten only work on a ban that covers that one member and nothing else. Anything shared goes through SMF's Ban Manager.
- Only people who can manage bans can be assigned. SMF doesn't give Global Moderators that permission by default.
- Saved replies are set up on the settings page.

## Privacy and limits
- Requests wait in an encrypted background job. Rate limits store hashes, not addresses: three requests an hour for each email, sixty for each IP.
- "Clear closed appeals after (days)" removes the text, messages and notes from old cases but keeps the outcome.
- The form sets one cookie, `bsba_csrf`, which is needed for security and goes when the browser closes.
- Uninstalling keeps appeals unless you tick SMF's option to remove all data.

## For developers
- `integrate_bsba_event($actor, $member, $ban, $action, $detail)` runs after a change is saved. Actions: submitted, resubmitted, review_note, deny, lift, shorten, close, and new in 1.2.0, message and member_reply.
- `integrate_bsba_queue(&$appeals)` receives the appeals on the current queue page, or the single appeal on a case page.
- Treat the contents as private and check permissions before showing any of it.
- From 1.2.0, `BoredSkullBanAppeals.php` holds only the hooks. Include `BoredSkullBanAppeals-Core.php` or `-Staff.php` if you call other functions.

## 1.2.0
Fixed
- A first-time visitor's appeal, or a verification link opened in a different browser, failed the security check.
- Capital letters had to match in account names on PostgreSQL.
- Ban names, reasons and notes with & or quotes showed codes, and so did emoji in appeals on MySQL.
- Long appeals with line breaks could be refused below 6,000 characters. Notes in Russian, Greek and similar were refused at about half the limit.
- Adding a note to a closed appeal restarted the wait before the member could appeal again.
- People who couldn't open the queue could be assigned appeals.
- A note or decision that was refused lost what had been typed.

Added
- Link to the appeal form on SMF's ban messages.
- Private appeal page for the member, and questions and answers between staff and member.
- Saved replies, search, "Assigned to me" and an open-appeal count on the Moderate button.
- Confirmation email, and emails to the reviewer when a member answers.
- Automatic clearing of old closed appeals.

Faster
- SMF loads 3.5 KB of the mod on every page instead of 33 KB.
- The queue is a list, with each appeal on its own page. With 60 open appeals the queue page went from 94 KB to 20 KB, and from 17 database queries to 14.
- The open-appeal count no longer needs a query, and verification emails are sent straight away on quiet forums.

## 1.1.0
- Decision emails, member replies, administrator notifications, re-appeals, Close, status filters and the Moderation Center entry.
- Fixed verification emails sent without text, appeals stuck when a ban was removed elsewhere, and permanent bans losing out to temporary ones.

## 1.0.2
- Encrypted background verification, rate limits, staff assignment and direct upgrades from 1.0.1.
