# BoredSkull Wiki Posts 1.1.1

SMF 2.1.x, ISC licence. Standalone, hooks-first (no edits to core files or theme templates).

## Features
- Convert your own approved posts into collaborative Wiki posts; board moderators can manage them too.
- Separate Wiki editor for authorised membergroups with optimistic revision checks and transaction locking.
- Revision history, view any old version, compare any two versions, and restore.
- Optional personal-message notification to the original post author when another member edits.
- Admin → Configuration → Modification Settings → Wiki Posts.
- Extension hooks `integrate_bswiki_can_edit` (can veto editing) and `integrate_bswiki_edited` (after save). These provide optional integration points. No settings or UI for uninstalled mods.
- The original post author remains attributed to the post; revisions attribute their contributors individually.

## Important restrictions
- The default creator/editor group is administrator (ID 1); board moderators can also manage and edit eligible posts. All writers must have normal reply-any or modify-any permission in the current board, and posting bans and mutes are respected. Configure group IDs before enabling broader collaboration.
- Wiki history displays BBCode source and may contain content removed by editors. Anyone able to read the wiki post, including guests, can view its history, so do not enable wiki mode for confidential material.
- The editor is a plain BBCode text box with a subject field and Preview, not SMF's rich-text editor.
- Optional integrations with Trust Levels, Topic Tags and Knowledge Base require those mods to implement the documented hooks. No direct integration is claimed.
- Wiki history of permanently deleted posts is purged by the daily maintenance task (recycled posts keep theirs). Moderators can hide a revision's content at any time.

## Test checklist
1. Back up files and database, then install to staging with SMF Package Manager.
2. Enable Wiki mode on a post, check regular and Wiki edit buttons.
3. Edit as a permitted member, ensure revision increments, original poster attribution is unchanged, and notification arrives.
4. Attempt edit as unauthorised member and by direct `?action=post2`/quick-edit route.
5. Open two edit tabs and confirm stale version is blocked.
6. Compare and restore a revision. Verify restored state generates a new revision.
7. Disable and re-enable Wiki mode; verify history persists.
8. Uninstall and verify normal SMF editing remains operational.

## Upgrade and uninstall
Direct Package Manager upgrade from 1.0.1 through 1.1.0; revisions, watchers and settings are kept. Back up first. Normal uninstall retains settings and revisions. Selecting SMF’s optional database removal can delete the Wiki tables; back up first.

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
