# Who's Replying 2.1.0

For SMF 2.1. ISC licence. Uses hooks only: no core files or themes are edited.

New replies, likes, edits and deletions show up in a topic while it's open, and members can see who else is viewing it or writing a reply.

## Getting started
Admin > Configuration > Modification Settings > Who's Replying. A new installation is off until you tick Enable. Upgrades keep your settings.

Members choose what new replies do for them (tell me, add them, or nothing) under Look and Layout in their profile.

## Live topics
- A "2 new replies" bar stays in view while you read. Press Show and they are added to the page, or have them added straight away. On an earlier page the bar links to them instead. The browser tab shows the number too.
- Posts are drawn by the forum's own theme, one by one, so menus, likes, moderation tick boxes, code boxes and folded posts from ignored members work as usual.
- Likes, Enhanced Reactions (1.1.1 or later), edits, approvals and deletions update on the page. A post you are editing, or have ticked, is left alone until you're done.
- Showing one changed post doesn't mark anything else as read.
- The page says so when the topic is locked or is no longer available.
- Checks run every 10 to 120 seconds, slow down when nobody touches the page and stop after an hour. Background tabs don't ask at all unless you switch that on.
- Optional Server-Sent Events: new replies within about 3 seconds. Each open topic then holds one PHP process while somebody is reading. Falls back to normal checks by itself.
- Guests can be included (off by default). Boards can be left out.

## Who's viewing and replying
- Nobody is listed unless they choose to be, per topic or everywhere. Hidden online status and both people's ignore lists are respected. Guests are never listed.
- Typing in the quick reply or the full editor shows as Replying straight away.
- Leaving the page, closing the tab, or half an hour without touching the page takes you off the list.

## For developers
- `integrate_bswr_signatures` `(&$signatures, $topic)`: add to a post's signature, keyed by post ID, and that post is redrawn on open pages when it changes.
- `integrate_bswr_response` `(&$lists, $topic, $member)`: change the viewing and replying lists. Don't add anybody who hasn't agreed to be shown.
- `bswr:posts` is fired on `document` when posts are added or redrawn, with the elements in `detail.nodes`.

## Upgrading and uninstalling
Installs over 1.0.1, 1.0.2, 1.1.0 and 2.0.0. Uninstalling keeps your settings unless you tick SMF's option to remove all data.

## 2.1.0 changelog
**Lighter**
- Live checks are answered before SMF loads its theme: 13 queries down to 8, and 237 bytes down to 31.
- Opening a topic no longer makes a second request straight away: 38 queries down to 25.
- A changed or new post is fetched by itself instead of with the whole page: 91 KB down to 4 KB.
- 4 KB of code on every page instead of 23 KB.
- Quiet and abandoned pages ask less often, then stop. Changing tabs for a moment costs nothing.

**Fixed**
- Posts waiting for approval disappeared from a moderator's open page.
- A like or edit on the page marked new replies as read before they had been seen.
- Live checks changed what a member was doing in Who's Online.
- Members got a "new reply" for their own post waiting for approval.
- Posts by ignored members were counted, and shown in full when added.
- Added and redrawn posts had no moderation tick boxes, and Select and Expand on code did nothing.
- A change that arrived while another was loading, or while the post was being edited, was never shown.
- If the server refused the Server-Sent Events connection, live updates stopped for good.
- A page left open past its session said activity was unavailable until it was reloaded.
- Emoji in names showed as codes.
- "Check activity without sharing" stayed on show while sharing, and the box was squeezed next to Jump To.
- The list of names was read out again by screen readers at every check.

**New**
- Each member's own choice, boards to leave out, the bar that stays in view, the count in the browser tab, background tabs, notices for locked and removed topics, approvals shown live, two additions for developers.

## 2.0.0 changelog
- Added: live topics. New replies, likes, reactions, edits and deletions without reloading; "new replies" bar or automatic insertion; optional Server-Sent Events; optional guests; one combined request for sharing members.
- Added: presence can be switched off separately. Settings page grouped into Live topics and Who's viewing and replying.
- Fixed: the widget never started on a standard SMF 2.1 theme. SMF runs deferred inline JavaScript in a DOMContentLoaded listener, after bswr.js (defer) had already looked for its config. The config is now printed as normal inline JavaScript, and the script waits for it if a theme prints it late.
- Direct upgrade from 1.0.1, 1.0.2 and 1.1.0. Settings and presence data are kept.

## 1.1.0 changelog
- Fixed: "Replying" was never reported in SCEditor's WYSIWYG mode because the editor iframe is created after the script bound its listeners. Iframes are now bound whenever they appear.
- Fixed: the admin tab description was overwritten by SMF; it is now set by the settings page.
- Fixed: the retired editing setting was "removed" with updateSettings(null), which does not delete settings in 2.1; it is now deleted directly.
- Fixed: "Remove all data" now drops the presence table and removes settings and the per-member preference. Credits follow the BoredSkull format. Direct upgrade from 1.0.2.
- Added: full reply editor tracking, immediate Replying updates, "Always share" member preference, profile links, "and N more", min/max on numeric settings.

## 1.0.2 changelog
- Database package API for portable installation.
- Explicit read-only observation; hidden-tab pause, idle backoff and TTL-aware heartbeats.
- Session-scoped sharing choice; separate withdrawal and read-only requests.
- Decode stored names before safe text rendering; mutual ignore-list filtering.
- Admin menu subsection, label, install redirect and credits.
- Move per-message hook to once-per-topic and theme context; separate JS/CSS.
- Remove unused editing state, helpers and setting; retain legacy hook stub.
- Generic Who's Online label, noindex headers, SMF error logging.
- Readme, licence and upgrade manifest entries.

## Testing
2.1.0: SMF 2.1.8 with PHP 8.3, on MariaDB and PostgreSQL, in Chrome with the default theme. Upgraded from 2.0.0, clean install, both kinds of uninstall. Also with Enhanced Reactions, Anonymous Posting, Custom User Status, Moderation Toolkit, Questions & Answers, Rich Link Previews, Social Media Links, Solved Pro, Trust Levels and Wiki Posts installed.
