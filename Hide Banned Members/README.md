# BoredSkull Hide Banned Members 1.1.0

SMF 2.1.x · ISC · hooks only. Fix for Admin > Members List and SMF banned-status accounts.

## Behaviour

- Hide members when `members.is_activated >= 10`, or an active member-ID-specific access/login ban exists in `ban_items`/`ban_groups`.
- Both Admin > Members List and its search (`sa=query`) use the `integrate_member_list` hook to apply a filter **before counting and paging**, preserving accurate admin pagination.
- The public member list and public member search are filtered server-side after the standard SMF query. Their counts and pagination may still include hidden rows because SMF offers no equivalent public SQL-filter hook.
- Applies to administrators as requested. Banned users remain available to SMF's Ban Center, profile moderation and direct profile links.
- Does not filter third-party lists unless they call `bshbm_should_hide($id)` or `bshbm_filter_member_ids($ids)`; the public BoredSkull API remains available.
- Uses existing SMF tables. No schema changes. Uninstall removes hooks/files, and the mod's settings if you choose to remove its data. It never removes accounts or bans.
- The removal applies to account-linked bans and SMF banned status, **not IP/email-only bans** unless SMF has marked the account banned.

## Upgrade

Upgrade in place from any version back to 1.0.0 through the Package Manager; there is no need to uninstall first. No database changes.

## Testing

Static syntax, XML and ZIP checks included. Live MariaDB and SMF rendering require verification on staging. Test with the banned member shown in Admin > Members List, the public member list, and a newly unbanned member.

## Real settings page (v1.0.2 settings edition)

Admin → Members → Members List → **Hide Banned Members** tab. Requires forum administrator permission.

Options: enable modification; filter public member directory; filter Admin Members List; filter member search results; display forum-wide hidden-member count notice on the admin list. These are all enabled by default, including after upgrading from an installation without settings. Changing them never deletes accounts, posts, bans, or database tables. The settings tab appears only for forum administrators. The notice is informational and does not appear on the public member list.

## v1.0.2 fix

Load SMF 2.1 `Sources/ManageServer.php` in the custom Members administration settings action before calling `prepareDBSettingContext()` or `saveDBSettings()`. Fixes fatal undefined-function error. Existing member and ban records are not deleted.

## v1.0.3

- Fixed permanent bans (no expiry date) not being recognised. SMF stores these with an empty (NULL) expiry, which the ban check skipped, so a permanently banned member stayed visible unless SMF had already flagged the account.
- Added an upgrade path from 1.0.0 to 1.0.2, so you no longer need to uninstall before updating.
- Added the readme and ISC licence to the Package Manager screens, and a credits line on the forum credits page.

## v1.1.0 efficiency release

- Topic pages no longer look up every banned member. SMF marks most of them itself, and the few it doesn't are kept in a setting that updates when a ban is added, changed, starts or ends.
- Pages that don't show members load none of this mod. The public member list is the only page that filters it.
- The Admin members list no longer checks every account against every ban.
- `bshbm_filter_member_ids($ids)` only looks at the members it's given.
- The settings page, the Admin list and the credits have their own file, which loads when it's needed.
- Fixed: the notice on the Admin members list could count bans of accounts that have been deleted.
- Removing the mod's data when uninstalling now removes its settings.
