# Moderation Toolkit 1.2.0

A hooks-first BoredSkull extension for SMF 2.1.x. ISC licence.

## Dashboard

- Redesigned responsive moderation dashboard with report summary, assignment and private-note forms.
- Native SMF reports remain authoritative. Moderation Toolkit does not close reports itself.
- Activity and internal notes have clear empty states.
- Preset private messages can be sent by authorised admins and global moderators.

## Administration

- Dedicated administration navigation entry under Configuration > Modification Settings.
- Organised feature settings for post edit history and warning-point posting restrictions.
- Five included private message templates, seeded on first installation when the templates table is empty.
- Admins may add, edit and disable templates. Existing templates remain unchanged when upgrading.

## Installation and testing

- Back up files and database before replacing a test installation.
- Upgrade directly from 1.1.0 or 1.1.1 through Package Manager. For earlier test builds with unverified hook registrations, uninstall without removing database data, then install 1.2.0. Existing toolkit tables and settings are retained on normal uninstallation; tick "Remove all data associated with this modification" in Package Manager to delete them permanently. If an older uninstaller disabled history/restrictions, review the feature settings: the installer cannot distinguish that from a deliberate administrator choice.
- Install via SMF Package Manager and check permissions, board access, report assignment, template editing, PM delivery, edit history and uninstall hooks.
- Do not activate temporary posting restrictions before validating forum policy and permissions.
- Static validation is not a substitute for running the test package on an SMF forum.

## Licence

ISC. See `LICENSE.txt`.


## Native SMF moderation integration (1.1.0)
Moderation Toolkit is now a section of the built-in Moderation Center, available at `?action=moderate;area=bsmt`. It uses SMF's own moderation menu and breadcrumb trail. The earlier standalone `?action=bsmt` dashboard route redirects to the native section; the original post-history URL remains available to authorised post authors. Configuration stays under Administration > Configuration > Modification Settings > Moderation Toolkit. Preset messages and report data remain unchanged.

### Optional AI Assistant integration (1.1.0)

When BoredSkull AI Assistant is installed, enabled, configured with a working provider and the moderator has the `aiassist_review` permission, eligible open reports show **Review post with AI Assistant**. The action calls AI Assistant’s existing `action=aiassistant;sa=review` endpoint and displays its advisory verdict, confidence, categories and reason. AI Assistant retains ownership of its provider configuration, rules, excluded-board list, quotas, audit log and permission checks. No AI request is made just by opening the dashboard. Nothing is automatically removed, warned, restricted, or resolved. Without the AI mod, the toolkit runs independently and shows no AI controls. The endpoint contract is compatible with AI Assistant 1.2.1 as reviewed; live API integration testing remains outstanding.

## Moderation Center homepage integration (1.1.0)
The SMF native `?action=moderate` overview now includes a Moderation Toolkit panel, rendered through `integrate_mod_centre_blocks`, with a direct link to the toolkit. The toolkit also remains a native Moderation Center menu area through `integrate_moderate_areas`. Both hooks are removed during uninstall.

### Member-name entry
Moderator assignment and preset-PM recipients now accept display names or login names rather than numeric IDs. Multiple matching accounts produce an error; enter the unique login name. Clear an assignment field to unassign.

## 1.2.0 changes

- Emoji no longer show as codes in edit history (subjects, post text, edit reasons), report subjects, notes, message templates or the private messages sent from them, on forums without full emoji support in the database.
- Template titles and messages, report notes and member names are measured in characters, so Russian, Greek and other non-Latin text is no longer refused at about half the allowed length.
- Edit history converts the current post once instead of twice per revision, and checks the restore permission once.
- Board moderation checks, AI Assistant availability and posting-restriction checks are worked out once per page; the posting check uses the warning level SMF has already loaded for the current member.
- The dashboard loads template titles only, not their full text.
- Daily maintenance also removes assignments and notes for reports that SMF has deleted.
- Settings page shows its description; credits line follows the BoredSkull house style.

## 1.1.1 changes

- Use SMF package database APIs for table creation and non-destructive missing-column migration; legacy rows are backfilled before NOT NULL enforcement.
- Preserve settings on normal uninstall/reinstall; add direct upgrade from 1.1.0.
- New-topic/reply restrictions are now derived from the latest positive native SMF warning event and current warning threshold. A further positive warning renews the period while above threshold; reductions below threshold remove the restriction. No timer is created merely by attempting to post. Existing legacy restriction rows are retained but no longer used. Warning changes made outside SMF's logged warning workflow are not tracked, and changing the configured duration can recalculate an active expiry. Edits and PMs are not restricted by this mod.
- Background createPost restrictions throw RuntimeException rather than terminate requests. Scheduled Topics 1.0.9 and Shared Drafts 1.0.2 catch Throwable; their live recovery paths require testing.
- Prepare preset PM subjects and bodies with escaping and SMF preprocessing.
- Decode stored post bodies using SMF editor conversion before escaping for display and line diffs; decode edit reasons and member names once.
- Batch-load revision presence on topic pages; skip guests and unedited posts. Wiki Posts 1.0.2 uses its batch API; older Wiki Posts may need per-candidate checks.
- Revision history is retained for 90 days by default (configurable 1–3650 days). Out-of-retention revisions are immediately hidden and cannot be restored; SMF daily maintenance prunes them and orphan records. Deleting or recycling messages/topics purges their toolkit history, including at the before-remove hook. Admins can purge all history from feature settings. Back up historical data before upgrading if needed; pruning is destructive. Do not enable registered-member history unless you accept the risk of exposing previous content. Wiki Posts owns its own retention separately.
- Expand report assignee eligibility to include group moderators and board permission profiles, with access checks.
- Use member-local time formatting, handle missing fields, and add credits and language strings for UI, errors and AI review messages.
- Optional permanent data removal on uninstall (Package Manager "remove data" option drops toolkit tables and settings).
- Language strings for report counts, timestamps and placeholders; multibyte-safe edit-reason truncation.
- Retain all prior BoredSkull optional integrations and ISC licence.

## Verification limits
PHP syntax, manifest and isolated regression tests do not establish live SMF, PostgreSQL, concurrency, mail or background publishing compatibility. Verify native warning issuance, report assignment permissions, retention and Wiki integration on staging before public release.
