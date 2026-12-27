# Custom User Status 1.2.1 (BoredSkull)

Standalone SMF 2.1.x mod. Members pick a mood and write a short status, with an emoji, an end time and an Away flag if they like. Statuses show on topic posts, personal messages and profile summaries, on a page of their own and, if you want, on the board index. Admins make the moods and quick statuses, and choose the limits, the placement and who can set or remove statuses.

## New in 1.2.1
- Security: members who are banned from posting, or muted by the warning system, can no longer set or change a status. A status they already had stays until it ends or staff remove it.

## New in 1.2.0
**New**
- **Moods:** members pick one from a grid, and it shows as a coloured badge with its meaning on hover. Twelve are included. Admins add, change, order, switch off or delete them under the **Moods** tab. A mood works on its own or with a message, an end time and Away.
- **Colours:** members can choose the colour of their badge, from ten or any other. The text turns dark or light to stay readable. Can be switched off.
- **Emoji chooser** next to every emoji box, for members and in the settings.
- **Everybody's statuses** at `index.php?action=statuses`, with counts and a filter for each mood and for Away. For everybody who can see the member list. Can be switched off.
- **Board index:** how many members have each mood, in the info centre. Off by default.
- **Away notice** above the form when you write a personal message to somebody who is away.
- **My status** in the menu under your name.
- **Quick statuses** have a proper form instead of lines to type. A quick status leaves the mood as it is.
- **Show statuses to guests** can be switched off.
- Moderation search finds moods as well.

**Fixes**
- On MySQL and MariaDB without utf8mb4 (SMF's usual setup), emoji showed as codes such as `&#127861;`, quick statuses lost their emoji, and long emoji or several in a message stopped with a database error.
- "Away until Today" showed the HTML of the bold text.
- Names with `&` were shown wrongly in the Moderation Center, and couldn't be found by searching.
- The settings page lit up the wrong tab.

**Efficiency**
- Statuses are read along with the member, so topics need 0 extra queries (was 1) and a page of personal messages 0 (was one for each sender).
- The stylesheet only loads where statuses are shown. The mod's code is split, so pages load 15 KB or nothing, instead of 29 KB on every page.

**For developers**
- `integrate_bscus_status_changed` rows also have `mood` and `color`. The REST API event has `mood`. New Automation Rules trigger: `bscus_mood_set`.
- The functions that save statuses are now in `BoredSkullCustomStatusPages.php`. `BSCUS_away_info()`, `BSCUS_record()` and `BSCUS_status_html()` are where they were.

## New in 1.1.1
**Fixes**
- The stylesheet now loads from the default theme, so statuses are styled on custom themes too (before, `bscus.css` 404'd on any theme without its own copy).
- Re-saving a status no longer silently changes its end time: the editor offers **Keep current (date and time)** and selects it by default.
- Quick statuses longer than the "Maximum status message length" are cut to fit instead of failing with "too long".
- "This week" (and other quick durations) are cut to the "Maximum expiry duration" instead of being refused when the limit is shorter than the duration. A chosen date past the limit is still refused.
- Deleting a member now deletes their status (`integrate_delete_members`); no more orphaned rows in Moderation Center.
- Profile summaries: if the post placement is above/below the signature, the summary shows the status below the avatar instead of not at all.
- Moderation search uses SMF's own lowercase function, so it works without mbstring.
- The removal alert reads "Reason: ..." and leaves the reason out cleanly when none is given.
- Malformed requests are checked before any field is read.

**New**
- **Live preview** in the editor, using the same markup as posts, plus a characters-left counter. The date box only appears for "On a date". Works without JavaScript too.
- **Personal messages:** statuses show on PMs in the same placement as posts (`integrate_prepare_pm_context`).
- **Where to show:** separate switches for topic posts, personal messages and profile summaries.
- **Moderation Center:** total count, "Away only" filter, standard SMF page index, and a confirmation after removing.
- Global Moderators get "Remove members' custom statuses" on a fresh install or an upgrade from 1.0.x (testers already on 1.1.0 keep their own settings).
- Help text for the "Set a custom status" permission.

## New in 1.1.0
- **Quick statuses:** one-click presets (emoji, text, how long, and optionally Away), set by the admin. Six defaults are included.
- **Clear after:** don't clear, 30 minutes, 1 hour, 4 hours, today, this week, or a chosen date, in the member's own time zone.
- **Away until:** posts show "Away until <date and time>" when an away status has an end time. Other statuses show their end time on hover.
- **Emoji suggestions** in the emoji box.
- **Permissions:** "Set a custom status" (granted on install or upgrade to regular members and every non-post-count group) and "Remove members' custom statuses".
- **Moderation:** Remove button with an optional reason on any member's Custom User Status profile page, and a searchable list in Moderation Center › Custom User Status. The member gets an alert.
- **Word censoring** applies to statuses.
- **Settings:** placement in posts and the "STATUS:" label.
- **Ecosystem:** `integrate_bscus_status_changed($member, $row|null, $by)`, REST API event `member.status_changed`, Automation Rules trigger `bscus_away_set`.

## Installation
Install with SMF Package Manager. After installation, SMF redirects to Admin > Configuration > Modification Settings > Custom User Status. Enable the mod there; it starts disabled by design. There is no separate Configuration entry. Members edit their own status under Profile > Modify Profile > Custom User Status. Only the owner can edit a status; staff with the remove permission see it on the same page with a Remove button instead. Use Clear status to remove everything.

## Mentions Expanded integration
Away is a standalone status indicator. Standard SMF mentions and Mentions Expanded 1.1.0 do not consume away information. The warning-specific help text is hidden unless an enabled, compatible extension explicitly advertises working warning support. Notifications are never suppressed.

### Ecosystem hooks (1.0.8)
- `integrate_bscus_away_info`: Custom User Status registers `BSCUS_provide_away_info($member, &$info)`. Consumers initialise `$info = null` and call `call_integration_hook('integrate_bscus_away_info', array($memberId, &$info));`. An active away status returns `array('away'=>true,'message'=>..., 'emoji'=>..., 'expires_at'=>...)`; otherwise the initial null remains unchanged. Escape member-supplied strings for the output context. The existing `BSCUS_away_info($memberId)` API remains available.
- `integrate_bscus_mention_warning_support`: Custom User Status passes a boolean reference, initially false. A consumer registers its own callback receiving `&$supported` and sets it to true only when its actual away-warning feature is active. Leave it unchanged otherwise. This is a capability handshake, not an implementation of mention warnings.
- No companion files are loaded or modified directly. Neither mod requires the other; both hooks are safe when no consumer/provider is installed. Mentions Expanded requires a separate update to consume the API, display warnings and advertise support.

## Security and privacy
Edits require a logged-in profile owner and SMF post-session verification. Member text is HTML-escaped on output; expired statuses are hidden immediately and removed by daily maintenance. No permission, moderation or account status is altered. No external services are contacted.

## Upgrade and uninstall
- Back up the forum and database before changing packages. Direct Package Manager upgrade is available from 1.0.7 through 1.2.0. Earlier 1.0.x versions should be uninstalled first without removing data, then install 1.2.0, to avoid leaving old hook registrations behind.
- Normal uninstall preserves the status table and settings. Select SMF's **Remove all data** option only if you want to permanently delete all member statuses, this mod's settings, its permissions and its alerts. This action is not reversible without a backup.
- Uses SMF's portable table API with `ignore` for existing tables. Existing records and settings are not overwritten.

## Known limits and staging verification
- From 1.1.0, "Today", "This week" and chosen dates end at 23:59:59 in the member's own time zone (forum time zone if they have none). Statuses saved by 1.0.x keep their stored expiry. The daily cleanup removes expired records; display filters expired statuses independently.
- Profile summary, topic and PM display use standard SMF custom-field placements. Custom themes (including bsmodern) must render those placements; verify on staging.
- SMF's database package API supports MySQL/MariaDB and PostgreSQL; both have been tested. Emoji work with or without utf8mb4.
- The mention-warning capability hooks are unchanged. Mentions Expanded still requires its own consumer implementation.
- PHP validation counts Unicode code points, not grapheme clusters. Multi-code-point emoji sequences count as multiple characters.

## Older history

### 1.0.1 maintenance fixes
- Reject malformed request arrays and invalid UTF-8 without PHP exceptions.
- Count Unicode characters safely even without mbstring; check storage length.
- Clear all stored status data when emoji and message are empty.
- Correct expiry day boundaries and show blank editor fields for expired statuses.
- Invalidate the request-local status cache when saving.
- Remove unused action registration function.

Upgrade: uninstall the old package, then install 1.0.1. The existing status table is preserved. Always back up before package upgrades.

### 1.0.2 administration fixes
- Adds a dedicated Admin > Configuration > Custom User Status entry (also visible while disabled).
- Redirects to settings after installation via SMF package redirect.
- Save action now returns to the dedicated settings page.
- Leaves existing status data intact. Status display and editing remain disabled until switched on in Admin.


### 1.0.3 TEST
- Fixed a fatal error when opening admin settings: SMF 2.1 defines `prepareDBSettingContext()` and `saveDBSettings()` in `ManageServer.php`, not `ManageSettings.php`.
- Keeps the existing admin redirect, profile editor and data-preserving uninstall behaviour.

### 1.0.4 TEST
- Make Admin > Configuration > Modification Settings > Custom User Status the only administrator settings location.
- Remove the duplicate dedicated Configuration menu item and associated integration hook.
- Direct package installation and setting-save redirects to `action=admin;area=modsettings;sa=bscus`.
- Preserve existing database records and settings.

### 1.0.5 TEST
- Fix the Modification Settings tab registration by supplying its required `label` key. Avoids `Undefined array key "label"` in GenericMenu.template.php.
- Retain the dedicated tab under Configuration > Modification Settings, installation redirect, and existing member status data.


### 1.0.6 TEST
- Fix duplicate status text on topic posts. SMF automatically carries custom fields from member context into post output, so using both that hook and the explicit post-display hook rendered the same status twice.
- Keep the compact status below the avatar via `integrate_prepare_display_context` and remove the redundant `integrate_member_context` callback.
- Preserve status records, profile editor, away API, Modification Settings tab and install redirect.
- If 1.0.5 is installed, uninstall the package through SMF first so its old hook registration is removed, then install 1.0.6. Data table is retained.

### 1.0.7 TEST
- Display **STATUS:** above the member's status text on topic posts, each on its own line.
- Retain optional emoji and Away text on the status line. No database or configuration changes.

### 1.0.8 TEST
- Clarify that expiry is at 23:59:59 UTC on the selected date; display valid UTC date bounds in the editor.
- Keep standalone Away help visible when Away is enabled; show mention-related wording only when a compatible extension confirms active warning support.
- Add documented optional ecosystem hooks for away-status lookup and capability detection. No change to standard SMF mention notifications.
- Prevent stale request-cached statuses from appearing after expiry; clearing a status no longer depends on its old expiry date.
- Respect the admin Away toggle for existing status indicators and away lookups.
- Preserve the data table, configuration, profile editor and installation redirect.

Upgrade: back up the forum, uninstall 1.0.7 using Package Manager, then install 1.0.8. Existing status records and settings are preserved. Test on staging before production.

### 1.0.9 TEST
- Restrict the status editor to the profile owner and move it under Modify Profile. Guests and other profile viewers do not receive an editor link; direct requests are still checked server-side.
- Reject both forward slashes and backslashes in the emoji/symbol field.
- Move STATUS: and credits text to language strings.
- Enforce the configured length by Unicode code point instead of byte count. Do not silently truncate overlong messages. The input permits enough UTF-16 units for supplementary-plane characters.
- Preserve submitted fields after validation errors, with output escaping. Add a dedicated Clear status button that bypasses expired date validation but still requires the owner's post session.
- Batch all topic posters in one query via `integrate_display_message_list`, including members with no status; retain expiry checks on cached records.
- Show status beneath the avatar on profile summaries via `integrate_load_custom_profile_fields`, without adding duplicate topic output.
- Allow Away-only statuses and respect the admin Away toggle. Clearing or unchecking the final remaining field removes the record.
- Style status text with lightweight inline CSS through `integrate_load_theme` for long-word wrapping.
- Add `integrate_credits` and retain the ISC licence.
- Use SMF package database tools for table creation. Support explicit Remove all data on uninstall; otherwise preserve records and settings.
- Add direct upgrades from 1.0.7 and 1.0.8 with settings and status data preserved. Keep the admin installation redirect and existing ecosystem hooks.
- Retain explicit UTC expiry semantics rather than changing the interpretation of saved dates.
