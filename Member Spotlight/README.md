# Member Spotlight 1.2.0

SMF 2.1.x modification. ISC licensed (see LICENSE.txt).

## Features
- Independent Member of the Week and Member of the Month awards.
- Manual exact username/display name/member ID selection or automatic activity-based selection per award.
- Public nomination reason up to 500 characters.
- Featured member cards with avatars and distinct weekly/monthly designs on board index and public page.
- Optional Trust Levels integration, only displayed if enabled companion integration is detected. Administrator may choose one-level award promotion at manual selection. Locked levels and manual-only destination levels are protected. Promotion uses Trust Levels' own method and log, and is staff-locked to preserve it.
- Member opt-out, eligibility and audit history retained.
- Post-install redirect to administration.

## Changes in 1.2.0
Efficiency release. Awards, history, opt-outs and settings are unchanged.
- The board index shows both awards with one query, or none when nobody has been chosen. Bans are checked when a ban changes and once a day, instead of on every page.
- Only the code, words and styles a page needs are loaded.
- Automatic selection reads the last 30 days of messages instead of all of them.
- Works on PostgreSQL as well as MySQL and MariaDB.
- Can be upgraded in place from 1.1.1.
- Uninstalling with "Remove all data" ticked now removes the tables and settings.
- Added to the forum's credits page.
- Fixed: display names with & or quotes showed codes, and couldn't be found when choosing a member.
- Fixed: a recognition message was cut off at a < character, such as in <3.
- Fixed: emoji in a recognition message showed as codes.
- Fixed: automatic selection could feature the same member again after two weeks when the monthly award was also in use.
- Fixed: automatic selection counted posts in the recycle board.

## Changes in 1.1.1
- All user-facing, admin and error-log text moved into `BoredSkullMemberSpotlight.english.php` for translation.
- Language file is now loaded wherever the mod outputs text (fixes the board index block title).
- Periods display as "Week 49" / "November 2026" instead of `2026-W49` / `2026-11` (profile history adds the year to weeks).
- Register Member Spotlight in the Configuration > Modification Settings dropdown using the SMF 2.1 `integrate_admin_areas` hook.
- Retain its settings tab using `integrate_modify_modifications`.
- Update stylesheet cache seed.

## Installation
Use SMF 2.1 Package Manager on a backed-up test forum first. Upgrade 1.1.1 in place through Package Manager. Uninstall anything older first. Existing awards, history and opt-outs are kept.

## Limitations
The Trust Levels promotion is a lasting staff-locked promotion, not temporary bonus points. Unlock it later from Trust Levels if you want automatic recalculation again. No Trust Levels UI appears without the compatible installed mod.