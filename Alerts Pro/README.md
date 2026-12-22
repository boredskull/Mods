# Alerts Pro 1.2.0

By BoredSkull (https://boredskull.net) for SMF 2.1. ISC licence. Uses hooks only: no core files or themes are edited.

A better alerts dropdown, an alert centre with search, and quick ways to deal with alerts: mark, save, flag, snooze, mute or delete.

## Where things are
- Settings: Admin > Configuration > Modification Settings > Alerts Pro (they used to be under General)
- Alert centre: index.php?action=alertspro, or the links in the dropdown
- Each member's choices: Alert preferences, at the bottom of the alert centre

## Good to know
- Alerts from muted members and topics are marked as read and kept under Muted. Moderation and administration alerts can't be muted.
- Snoozed alerts leave the lists until they're due. SMF's own number in the menu still counts them.
- Searching looks through a member's latest 5,000 alerts.
- Live reminders are off by default. However many tabs somebody has open, only one of them asks the server.
- What SMF alerts people about is still set in SMF's own notification settings. SMF's desktop notifications keep working.

## Upgrading and uninstalling
Installs over 1.0.0 and 1.1.0 and keeps everything. Uninstalling leaves the alerts themselves alone, and keeps saved, flagged and muted choices unless you tick SMF's option to remove all data.

## 1.2.0
**Fixed**
- The dropdown was cut off on the right: SMF fixes that menu's width and put its own scroller around it.
- Mentions, Replies and Reactions could look empty when the latest alerts were all of another kind.
- Names with & or emoji showed as codes.
- The ⋯ menu was cut off when only a few alerts were listed.
- Live reminders were missed by anybody who changed page before the next check, or had nothing unread.
- Desktop reminders only appeared while the forum was the tab in front.
- Saved and flagged alerts were deleted by SMF's own clean-up of old alerts.
- Mark all read also marked snoozed alerts.
- The dropdown went out of date once it had been opened.
- Forms in the alert centre failed after opening it in a second tab.
- Quick actions failed once the session had run out.
- The mod's own requests changed what a member was doing in Who's Online.
- "Snooze until tomorrow" meant 24 hours. It now means eight in the morning.
- Notes about deleted alerts were never cleared out.
- Removing all data when uninstalling left the tables and settings behind.

**Lighter**
- 5 KB of code and text on every page instead of 34 KB.
- The dropdown reads 623 database rows instead of 6,831 for a member with 3,000 alerts, and is 38 KB instead of 60 KB.
- A reminder check with nothing new takes 7 queries instead of 13, and no longer happens on every page load.

**New**
- Search covers a member's history, not just the page.
- Delete read, keeping saved, flagged and snoozed alerts.
- Open the dropdown on Unread, if you prefer.
- Muted alerts no longer push the number up.
- A settings tab of its own, a phone layout that fits, and Who's Online support.
