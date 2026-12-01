# Member Spotlight 1.1.1

SMF 2.1.x modification. ISC licensed (see LICENSE.txt).

## Features
- Independent Member of the Week and Member of the Month awards.
- Manual exact username/display name/member ID selection or automatic activity-based selection per award.
- Public nomination reason up to 500 characters.
- Featured member cards with avatars and distinct weekly/monthly designs on board index and public page.
- Optional Trust Levels integration, only displayed if enabled companion integration is detected. Administrator may choose one-level award promotion at manual selection. Locked levels and manual-only destination levels are protected. Promotion uses Trust Levels' own method and log, and is staff-locked to preserve it.
- Member opt-out, eligibility and audit history retained.
- Post-install redirect to administration.

## Changes in 1.1.1
- All user-facing, admin and error-log text moved into `BoredSkullMemberSpotlight.english.php` for translation.
- Language file is now loaded wherever the mod outputs text (fixes the board index block title).
- Periods display as "Week 49" / "November 2026" instead of `2026-W49` / `2026-11` (profile history adds the year to weeks).
- Register Member Spotlight in the Configuration > Modification Settings dropdown using the SMF 2.1 `integrate_admin_areas` hook.
- Retain its settings tab using `integrate_modify_modifications`.
- Update stylesheet cache seed.

## Installation
Use SMF 2.1 Package Manager on a backed-up test forum first. The installer keeps existing spotlight records when upgrading. Remove or update the previous package through Package Manager as required for your forum; don't manually delete the tables.

## Limitations
The Trust Levels promotion is a lasting staff-locked promotion, not temporary bonus points. Unlock it later from Trust Levels if you want automatic recalculation again. No Trust Levels UI appears without the compatible installed mod.