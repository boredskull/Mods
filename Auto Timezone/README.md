# Auto Timezone 1.1.0

SMF 2.1 modification by [BoredSkull](https://boredskull.net). ISC licence.

Shows every forum date and time in the time zone of the device each member is browsing on.

- Automatic mode per member (On, Off or forum default), stored on the account
- Profile page (Modify Profile > Auto Timezone) with live clocks for the saved and the detected zone
- Optional notice when a device and the profile disagree: *Use my device time*, *Update my profile* or *Dismiss* (30 days)
- New accounts get the time zone of their browser (optional), also when your registration form asks for one
- Optional for guests; search engines always see forum time
- Optional line at the bottom of every page with the time zone in use
- Hooks only, no core edits, no external services

## Settings

Admin > Configuration > Modification Settings > Auto Timezone. The page also shows how many members made a choice and which time zones your members use, and can clear everybody's choice.

## Good to know

- The first time a device visits with automatic mode on, the page loads itself once more to show the right time.
- The saved profile time zone is never changed unless the member asks. SMF uses that one for emails.
- Needs JavaScript and cookies. Without them, members see their profile time zone as usual.
- Requires SMF 2.1 and PHP 7.0 or newer.

## Data

- Settings: `atz_enabled`, `atz_members_default`, `atz_notice`, `atz_register`, `atz_guests`, `atz_footer`
- Member choice: `{db_prefix}themes` row, `id_theme = 1`, `variable = 'atz_mode'` (`1` on, `0` off, no row = forum default)
- Cookies: `<forum cookie>_atz` (browser zone, 60 days), `<forum cookie>_atzd` (dismissed notice, 30 days)

Uninstalling removes hooks and files. Tick *Remove all data* to remove settings and member choices too.

## For developers

`$user_info['atz_active']` is true when the browser's zone is in use, and `$user_info['atz_profile_timezone']` holds the saved one. Both are set in `integrate_load_theme`; `$user_info['timezone']` and `timeformat()` follow the zone in use.

## Changelog

### 1.1.0

- New: the right time from the first page on a new device.
- New: the time zone in use at the bottom of every page (off by default).
- New: the registration form has the right time zone selected.
- New: the settings show your members' time zones, and can clear everybody's choice.
- New: the notice closes without loading the page again.
- Lighter: no queries at all, and 9 KB of code on each page instead of 17 KB.
- Fixed: if the registration form asked for a time zone, new accounts got the forum's zone.
- Fixed: "Update my profile" was shown to members who may not change their profile, and then did nothing.
- Fixed: a choice made by an admin could take 5 minutes to arrive.
- Fixed: an admin looking at a member with automatic mode on was told that times are shown in the saved zone.
- Upgrades from 1.0.0 without uninstalling first.

### 1.0.0

First release.
