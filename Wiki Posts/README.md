# BoredSkull Wiki Posts 1.2.0

SMF 2.1.x, ISC licence. Hooks only: no edits to core files or theme templates.

## Features
- Turn a post into a community wiki that several members keep up to date. Tick a box while posting, or use "Make this a wiki" in a post's More menu later.
- SMF's own editor with toolbar and smileys, a preview, an edit summary and a "small edit" tick that notifies nobody.
- Full history: view, compare any two versions, restore, and hide versions that had personal details in them.
- Edits that cross each other never overwrite: the second editor sees what changed and merges. A notice says when somebody else has the wiki open.
- Protect a wiki for a while, so that only its author and moderators can edit it.
- Contributors page per wiki; All wikis, Recent wiki changes and Wikis you watch, with a search box.
- Watching: an alert, an email, both or neither, chosen by each member in their alert preferences.
- Admin: Configuration, Modification Settings, Wiki Posts.

## Good to know
- Everybody who can read the topic, guests included, can read the history. Don't use wiki mode for anything private.
- While a post is a wiki, its attachments and poll can't be changed. Stop it being a wiki first; the history is kept.
- Editors need permission to reply on the board. Posting bans and mutes apply.
- 1.1.1 and older could turn emoji in a wiki into codes such as `&#127838;` when it was edited, on databases without utf8mb4. 1.2.0 no longer does, but codes already saved in a post stay until you restore an older version or retype them.

## For developers
- `integrate_bswiki_can_edit` (`&$can`, `$post`): refuse an edit.
- `integrate_bswiki_edited` (`$id_msg`, `$id_member`, `$version`): after a save.
- Automation Rules trigger `bswiki_edited`; REST API webhook event `wiki.edited`.
- `Sources/BoredSkullWiki.php` holds the hooks. `BoredSkullWikiPages.php` is loaded only for the wiki's own pages and saving.

## Upgrade and uninstall
Upgrades from 1.0.1 to 1.1.1 with the Package Manager; wikis, history, watchers and settings are kept. Back up first. A normal uninstall keeps the data; ticking "Remove all data" deletes it. Post texts are never removed.

## 1.2.0 changelog
**Fixes**
- Emoji in a wiki turned into codes such as `&#127838;` when the wiki was next edited, on MySQL and MariaDB databases without utf8mb4. Comparisons and alerts showed the codes too.
- Opening a wiki alert led to the board index instead of the post.
- Authors who weren't in an editor group could make a wiki but not edit it.
- A post changed by anything else (another mod, or while this one was off) could not be edited until the wiki was turned off and on. The change is now recorded as a version of its own.
- A wiki with only a picture could not be saved.
- A subject with many emoji gave a database error.
- The message to the author showed `&amp;` and `&#91;` codes, and a copy was left among the editor's sent messages on every edit.
- Forums that allow messages over 65,534 characters could not save long wikis.
- "Modify" from other places opened the normal editor and then refused to save. It now opens the wiki editor.
- Group names with `&` were shown as `&amp;` in the settings; "1 contributors" is now "1 contributor".

**Lighter**
- No queries of its own on topic pages (was 4 with wikis, 1 without): what it needs comes with SMF's own query.
- 20 KB of code instead of 51 KB on topic pages, and none at all on the board index. The stylesheet loads only on the wiki's own pages.
- Fewer queries for the history and for comparing.

**New**
- SMF's editor; "make this post a wiki" while posting; protected wikis; small edits; notice when somebody else is editing.
- Contributors page, wiki edits per member, wikis you watch, search.
- Alert preferences with email. Several edits before you look are one alert, with the summary.
- "Wiki" mark in topic lists.
- Choose the boards where wikis can be made, and post count groups as makers or editors.
- Tables become cards on phones, and comparisons go one under the other.

## 1.1.1 changelog
**Fixes**
- Quick Edit no longer appears on wiki posts. 1.1.0 hid a button key SMF doesn't use (`quick_edit`); SMF 2.1 calls it `quickedit`, so the button showed and failed with an error when saved.
- The stylesheet loads from the default theme, so wiki pages are styled on custom themes too.
- Watch and author alerts now count post-count groups (and respect deny groups), matching SMF's own board access. Members who could only see the board through their post-count group were silently skipped.
- Editor names with `&`, quotes or `<` no longer show as `&amp;amp;` in the wiki banner.
- The Modification Settings tab registers its `label`, avoiding "Undefined array key label" in GenericMenu.
- Recycled wikis no longer appear in All wikis or Recent wiki changes.
- The comparison now marks folded stretches ("⋯ 12 unchanged lines ⋯") and keeps two lines of context around every change; 1.1.0 dropped unchanged lines with no marker, including lines after a change.
- The last revision on a history page can be compared with the one before it (on the next page).
- Permission errors say why instead of showing "You are not allowed to access this section".
- Credits line follows the usual BoredSkull format.

**New**
- **Edit conflicts don't lose your work:** if someone saves first, the editor reopens with your text, shows what they changed, and lets you save once you've merged it. A save at the very same moment is still refused safely.
- **Edit the subject** in the Wiki editor (also changes the topic title when the wiki is the first post).
- **View any version** rendered as it looked, with a Restore button for managers.
- **Compare any two versions** with From/To radio buttons in the history, plus SMF's standard page index and a revision count.
- **Watch automatically after editing** (admin setting, on by default).
- Watch and Make/Disable Wiki moved into the post's More menu; Edit Wiki and Wiki history stay on the post.
- Saved confirmation on the settings page.

## 1.1.0 changelog
**Fixes**
- Simultaneous edits are now safe on every table engine. The next version number is claimed with a conditional UPDATE *before* the post is changed, so on MyISAM (where `FOR UPDATE` does nothing) the second editor gets "changed while you were editing" instead of overwriting the post and failing half-way.
- History of permanently deleted posts is purged daily (and on demand from the settings page).
- Times show in each member's own time zone instead of UTC.
- History pages at 50 revisions instead of stopping at 100.
- The licence displays properly at install; upgrade covers 1.0.1 and 1.0.2; styles moved from inline to `css/bswiki.css`.

**New**
- Highlighted comparison: changed lines side by side, with removed words in red and added words in green; long unchanged stretches folded.
- Preview in the Wiki editor.
- Watch wiki: members get an alert whenever a watched wiki is edited (only while they can still see the board).
- Author notification can be a personal message, an alert, both or none.
- Moderators can hide a revision's content (not the live version); guests and members see "Content hidden by a moderator" and cannot compare or restore it.
- All wikis and Recent wiki changes pages (`?action=bswiki;sa=index`), showing only boards the visitor can see.
- The wiki banner shows version, last editor and time, contributor count and a link to all wikis.
- Group pickers instead of typed group IDs.
- Revisions to keep per wiki (0 = all), trimmed daily; the current version is always kept.
- Automation Rules trigger `bswiki_edited` and REST API webhook event `wiki.edited`, alongside the existing `integrate_bswiki_edited` hook.

## Older history

### 1.0.1 security and consistency corrections
- Wiki editor decodes escaped SMF content for editing and applies native SMF preparse and length validation before saving.
- All normal post2 edit submissions involving a Wiki are blocked, including blank-body and attachment-only changes.
- Re-enabling a Wiki after ordinary edits preserves the new content as a new baseline revision.
- Wiki edits refuse to proceed if the stored post differs from the last revision.
- A locked topic cannot be toggled by its author without moderation permission.
- Notification content now escapes user-provided BBCode delimiters.

Pending staging checks: SMF installation, editor compatibility, PM delivery and interactions with third-party mods.

### 1.0.2 changelog
- Use native `un_preparsecode()` and `un_htmlspecialchars()` for editor round-trips, including line breaks and non-breaking spaces.
- Escape edit summaries before SMF edit reasons and PM notifications; keep raw summaries in revision history for escaped display.
- On install/upgrade, repair current legacy edit reasons containing raw HTML when they exactly match the latest recorded Wiki summary. Previously sent PMs and unmatched historical edit reasons are not rewritten; review these separately.
- Create tables using SMF's package database API, without MySQL-only SQL, preserving existing tables and settings.
- Require current-board write permissions and honour posting bans/mutes. Recognise board moderators rather than forum-wide moderation permission.
- Ignore subject-only drift; reject body drift before opening the editor and explain how managers can reconcile it.
- Remove invalid user-info group keys.
- Register Modification Settings submenu, redirect and credits.
- Batch page message lookups using `integrate_display_message_list`.
- Allow guest history and comparison for readable, approved Wiki posts; keep editing and restoring member-only.
- Use UTC for revision timestamps. Restore both subject and body, including subject-only changes. Show subjects in comparisons.
- Serialise first-time Wiki creation by locking the existing parent message; check expected mode/version on toggle and restore. Record persisted post content after SMF hooks.
- Expand language strings for UI, notifications and errors. English fallback retained.
- Direct upgrade from 1.0.1; preserve existing data. Earlier builds not verified.
- Existing integration hooks remain unchanged. No core edits.

### 1.0.2 staging checks
Test native editor round-trip with multiple lines, literal HTML-like text and spaces; XSS summary in topic and PM (use an inert test marker); guest history on public vs private boards; banned/muted/read-only users; board moderators and locked topics; subject rename and restore; simultaneous toggles and stale restores; one batch lookup on topic page; installation and direct upgrade on MySQL and PostgreSQL; custom theme controls. Local PHP syntax and simulated regressions do not establish live compatibility.
