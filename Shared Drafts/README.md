# Shared Drafts 1.2.1
BoredSkull Mods Ecosystem | SMF 2.1.x | PHP 7.3 or newer | ISC

A private place for your staff to write topics together before anybody else sees them.

Upgrades from 1.0.1, 1.0.2 and 1.1.0 keep your drafts, revisions and settings.

## Setting up
1. Install the package. You are taken to Admin > Configuration > Modification Settings > Shared Drafts.
2. Tick the groups that should have access. Administrators always do.

The workspace is on the main menu for staff, or at `index.php?action=shareddrafts`.

## Who can do what
- **Read and comment:** staff who can see the draft's board.
- **Edit and mark as ready:** staff who can also start topics in that board.
- **Publish:** staff who can start topics and approve posts in that board, and administrators.
- **Delete:** the person who started the draft, and administrators.

Moving a draft to another board changes who can read it.

## Working on a draft
- Write in SMF's own editor, or a plain text box if you prefer (there is a setting).
- Every save makes a revision. You can compare any revision with the one before it or with the latest, and restore an old one.
- If somebody else saves while you are writing, your text stays in the editor and you are shown what they changed.
- Discuss the draft underneath it, and mark it as ready when it is.
- People who have worked on a draft get alerts about new comments and when it is marked ready.

## Publishing
- The topic is posted by whoever presses Publish. It can be made sticky or locked at the same time, if they have permission.
- Mentions and board notifications work as they do for any new topic.
- Attachments can't be added to a draft. Add them after publishing.
- "Remove published drafts after (days)" clears old private records. The topics stay.

### If publishing is interrupted
A draft that was cut off while publishing stays as "Publishing" and is never tried again by itself, because the topic may already exist. An administrator can open the draft and either:
- match it with the topic, if there is one, or
- reset it to a draft after 15 minutes, if there isn't. This is refused if the publisher has posted something since that could be the topic.

Check the board first in both cases.

## Uninstalling
Drafts are kept unless you tick SMF's option to remove all data.

## For developers
- `integrate_bsd_before_publish(&$allow, &$draft)` can stop a publication or change its subject and body.
- `integrate_bsd_after_publish($id_draft, $id_topic, $draft)` runs once the topic exists.
- From 1.2.0, `SharedDrafts.php` holds only the hooks and access checks. Other functions are in `SharedDrafts-Workspace.php`, `-Publish.php` and `-Admin.php`.

## 1.2.1
- Security: staff who are banned from posting, or muted by the warning system, can no longer write, change or publish drafts.

## 1.2.0
Fixed
- On PostgreSQL the draft list was always a database error.
- A script in a draft's title could run for other staff who edited it.
- Long titles in Russian, Greek and similar could be saved but never published.
- On MySQL, emoji showed as codes in drafts and in the published topic.
- What you had typed was lost if somebody else saved first, a field was missing or your session ran out.
- Drafts became unreachable, even for administrators, when their board was deleted.
- "Is editing" notices stayed for 15 minutes after the person had finished.
- Deleting a draft filled the error log. It now goes in the administration log.
- The editor's toolbar and smileys never showed.

Added
- Discussion on each draft, "Ready" marks and alerts.
- Side-by-side help when two people edit at once.
- Search, "Started by me" and comparing any revision with the latest.
- Staff groups are picked from a list instead of typed as numbers.
- A warning when a draft is too long to publish.
- Automatic clearing of old published drafts.
- Publishing is refused if the draft changed after you opened it.

Faster
- SMF loads 6 KB of the mod on every page instead of 32 KB.
- The menu button no longer needs its two database queries on every page for staff.
- Saving without changing anything doesn't add a revision.

## 1.1.0
- SMF editor, rendered preview, comparison with the previous revision, editing notice, filters, deletion, sticky and lock on publish, and the menu button.
- Mentions in published drafts send alerts.

## 1.0.2
- Recovery for interrupted publications, board privacy checks, and direct upgrades from 1.0.1.
