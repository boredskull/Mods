# Scheduled Topics 1.1.0

BoredSkull modification for SMF 2.1.x. ISC licensed.

## Features

- Independent scheduled-topic composer with BBCode text and subject.
- UTC scheduling and secure owner-only editing/cancellation.
- Publish-now and private queue/history.
- Scheduled task that runs when the next topic is due (and at least once an hour), subject to SMF cron/traffic and settings.
- Atomic database claim to prevent concurrent duplicate publication.
- Native SMF `createPost()` publication, including its background notification/mention handling.
- Separate Modification Settings tab. Optional member scheduling, off by default. Members must have direct posting permission on the selected board; moderation-only posting is not supported.
- Extension hook `integrate_bst_published` after publication.
- No edits to SMF core files or theme source files.

**Limitations:** Only new topics. No scheduled replies, recurring posts, attachments, polls, topic announcements, automatic sticky/lock, or Event Manager/Community Digest UI in this version. Those integrations are not advertised without a verified installed modification. The 'Schedule instead' button on SMF's new topic page opens the separate composer and does not carry across the editor draft. Publishing requires SMF scheduled tasks to execute. Failed items are retained for inspection; owners can clear or explicitly resend eligible failed or interrupted items after duplicate checks.

## Install

1. Back up the forum database and files.
2. Upload the ZIP through SMF Package Manager.
3. Open **Admin → Configuration → Modification Settings → Scheduled Topics** and review permissions.
4. Visit `?action=bstschedule` to schedule a topic.
5. In **Admin → Maintenance → Scheduled Tasks**, ensure `bst_publish` is enabled and runs regularly.
6. Test post creation and each alert type on a staging site before production.

## Uninstall

Normal uninstall disables the scheduled task and preserves queue data and the administrator’s feature preferences. Reinstallation restores the task if it had been active. If you explicitly select SMF’s database-removal option, the queue and mod settings are removed, so back up first.

## ISC Licence

Copyright (c) 2026 BoredSkull

Permission to use, copy, modify, and/or distribute this software for any purpose with or without fee is hereby granted, provided that the above copyright notice and this permission notice appear in all copies.

THE SOFTWARE IS PROVIDED "AS IS" AND THE AUTHOR DISCLAIMS ALL WARRANTIES WITH REGARD TO THIS SOFTWARE INCLUDING ALL IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS. IN NO EVENT SHALL THE AUTHOR BE LIABLE FOR ANY SPECIAL, DIRECT, INDIRECT, OR CONSEQUENTIAL DAMAGES OR ANY DAMAGES WHATSOEVER RESULTING FROM LOSS OF USE, DATA OR PROFITS, WHETHER IN AN ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION, ARISING OUT OF OR IN CONNECTION WITH THE USE OR PERFORMANCE OF THIS SOFTWARE.

## Audit notes for 1.0.1
- Corrected uninstall hook reversal and removal of installed PHP files.
- Added publication-time administrator group revalidation.
- Isolated post-publication integration failures from successful topic publication.
- Added pre-publication extension veto hook.
- Added empty-board list rejection.
- An interrupted PHP process can leave an item in `publishing` with its topic created. These records **must be reviewed manually** before any retry to avoid duplicate posts.
- In 1.0.1, administrator role was required at publication time.

## Changelog 1.0.2
- Added automatic post-install redirect to the Scheduled Topics admin settings.
- Registered the Modification Settings subsection and loaded its language label before menu creation.
- Added scheduled task name and description language strings.
- Re-enabled the retained scheduled task on reinstall.
- Queue data remains intact on uninstall.

## Changelog 1.0.3
- Enabled the member scheduling setting and implemented member authorization, with owner-only queues.
- Revalidate the author and board permissions, active account, warning restrictions, and recorded IP/email/member bans at publication. Members subject to moderation cannot use the scheduler.
- Added normal post text preparation and message length checks; scheduled privileged HTML is not supported.
- Redesigned settings, publishing queue and composer; added status indicators, visible queue counts (up to 100 displayed records), alternating rows, responsive layout and action confirmations.
- Preserved install redirect, scheduled task and existing integration hooks.

Test with an ordinary member who may post directly, a member with no posting access, a member under post moderation, a banned member, and a member whose board permissions are revoked after scheduling. Verify member queues are private, and check actual scheduled-task publication and notification delivery. Back up before replacing 1.0.2.

- Repair retained task timing on reinstall and refresh SMF's earliest scheduled-task timestamp.
- Load essential task dependencies before processing due topics.
- For diagnosis, run Publish scheduled topics from Admin > Maintenance > Scheduled Tasks after a topic is due. Check task and error logs. For low-traffic sites, configure SMF's supported server cron runner; the one-minute task interval is not a delivery guarantee.

## Changelog 1.0.4
- Server-based UTC clock on queue, composer and admin diagnostics.
- Live countdown and overdue indication for pending topics.
- Administrator diagnostics for task registration, next execution, worker start and completion, and overdue count.
- Stale publishing claims older than one hour are marked failed, never blindly retried; inspect destination board before rescheduling.

## Changelog 1.0.5
- Supply a validated poster IP explicitly to SMF createPost during cron publication. Uses the author’s last recorded member IP (not necessarily the IP at scheduling time), with 0.0.0.0 as an unspecified fallback.
- Validate the IP after the pre-publication integration hook.
- Previously interrupted publications remain protected from automatic duplicate retries. Check the destination board before rescheduling.


### 1.0.6
- Load SMF Logging.php before createPost and flush statistics.
- Failed or stale publishing entries can be cleared or resent by their owner. Resend requires checking the destination board, and is blocked for known topic IDs or matching topics. Clear removes only the queue entry. Active publishing entries are protected for one hour.
- Retain a known topic ID when publication throws after creation.

### 1.0.7
- Initialise missing guest user-context fields around SMF createPost during cron execution, preserving the existing context and restoring it afterwards.

## 1.0.8
- Use the native SMF posting fields hook to display the scheduling link in the new topic header, without JavaScript or theme edits. Requires normal board posting permission. Existing publication logic unchanged.


## 1.0.9
- Replace the incorrect licence file with the complete ISC licence and display it during installation.
- Use a single version constant in the administration heading and SMF credits.
- Add a non-destructive Package Manager upgrade route from 1.0.0–1.0.8. Existing queue rows and feature preferences are retained; older packages have not all been tested individually.
- Use SMF’s database package API with portable column/index definitions. PostgreSQL is intended but requires live verification. No schema overwrite is performed.
- Preserve enabled/member settings on install and upgrade, and preserve the pre-uninstall task state for reinstall. Previously uninstalled legacy builds that stored `bst_enabled=0` remain disabled until explicitly enabled.
- Correct double-escaped board names while retaining HTML escaping.
- Move interface labels, status text, confirmation prompts, countdown labels and errors into the English language file, including the new-topic scheduling button. English is the fallback; translations are not supplied.
- Reject oversized drafts after entity encoding and SMF preprocessing, and check the final body again immediately before publication (including changes by integrations). A conservative 65,534-byte prepared-body limit applies independently of the forum’s configured character limit.
- Existing `integrate_bst_before_publish` and `integrate_bst_published` hooks and post-install redirect retained. No core file modifications.
- Normal uninstall keeps data; explicit SMF database removal deletes the queue, task and mod settings.

## 1.0.10
- The owner queue now has pages of 100 and prioritises failed and interrupted publications. Completed history is ordered by most recent activity.
- Edits and cancellations report when a publication worker has already claimed the topic. An identical edit to a pending topic is accepted.
- Scheduled BBCode uses the author’s display name for /me and SMF’s effective time offset for [time], during validation and publication.
- Supports upgrading directly from 1.0.9 without changing the queue schema.
- Localised clock, countdown, month names and error-log messages. Direct file access exits silently.

## 1.1.0
Efficiency release. Queues, settings and permissions are unchanged.
- The scheduled task sleeps until the next topic is due instead of running every minute, and checks at least once an hour as a safety net. Scheduling, editing or resending a topic wakes it on time.
- Only a small hooks file loads on ordinary pages. The queue, publishing code and full language file load where they're used.
- Styles and the countdown script are now cached files. The countdown pauses in background tabs.
- Host names are only looked up when publishing if a host name is banned.
- Fixed: emoji in subjects and messages showed as codes in the queue, the editor and the published topic.
- Fixed: a subject with many emoji was cut short when saved. You now get the length message instead.
- Fixed: staff given the "administrate forum" permission without being in the Administrator group could schedule topics that then failed to publish.
- Upgrades in place from any earlier version.
