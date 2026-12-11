# Auto Timezone 1.0.0

SMF 2.1 modification by [BoredSkull](https://boredskull.net). ISC licence.

Shows every forum date and time in the time zone of the device each member is browsing on.

- Per-member automatic mode (On / Off / forum default), stored on the account
- Profile page (Modify Profile > Auto Timezone) with live clocks for saved and detected zones
- Optional mismatch notice with *Use my device time*, *Update my profile* and *Dismiss* (30 days)
- New registrations get the browser time zone (optional)
- Optional guest detection; search engines always see forum time
- Admin page: Admin > Configuration > Modification Settings > Auto Timezone
- Hook-only, no core edits, no external services

## Hooks
`integrate_user_info`, `integrate_load_theme`, `integrate_actions`, `integrate_profile_areas`,
`integrate_register`, `integrate_admin_areas`, `integrate_modify_modifications`, `integrate_credits`

## Data
- Settings: `atz_enabled`, `atz_members_default`, `atz_notice`, `atz_register`, `atz_guests`
- Member choice: `{db_prefix}themes` row, `id_theme = 1`, `variable = 'atz_mode'` (`1` on, `0` off, no row = forum default)
- Cookies: `<forum cookie>_atz` (browser zone, 30 days), `<forum cookie>_atzd` (dismissed notice, 30 days)

Uninstalling removes hooks and files. Tick *Remove all data* to remove settings and member choices too.

## Notes
- The browser zone is read on the first page view and used from the next one.
- When an admin changes another member's choice, it reaches that member's session within 5 minutes.
