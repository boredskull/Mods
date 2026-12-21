# Topic Lifecycle Manager 1.3.0
BoredSkull | SMF 2.1.x | ISC licence | Build your forum, your way!

Automatically lock (and optionally archive) topics that have had no new posts for a set number of days.

## Where to find it
Admin > Configuration > **Topic Lifecycle**, with two tabs:
* **Dashboard**: mode, counts, configuration warnings, "Due now" and "Due soon" previews, and recent actions you can undo.
* **Settings**: mode (Off / Dry run / Live), default rule, per-board table (monitor, days, archive to) and exemptions.

## Upgrading
Back up files and database. Choose **Upgrade** in Package Manager (from 1.0.0 – 1.2.0), or uninstall the old version **without deleting its settings** and install this ZIP. Package ID remains boredskull:auto-lock-topics, and all settings and history carry over. The two old Modification Settings tabs are replaced by the single Topic Lifecycle area.

## What changed in 1.3.0
* Fix: topics whose starter is in an exempt group, or that another mod vetoes, could fill the 500-topic daily batch for a board. Because they are never locked, they came back first every day, so on a board with 500 or more of them nothing after them was ever locked. The daily run now reads on past them.
* Faster: the action history (up to 500 entries) has moved out of the forum settings into its own table. SMF loads every setting on every page, so the whole history used to travel with each page view, and every lock rewrote it and cleared the settings cache. Existing history is moved across on upgrade.
* Direct upgrade from 1.0.0 – 1.2.0 in Package Manager; credits appear with the other modifications.

## What changed in 1.2.0
* Manager and Dashboard merged into one admin area with Dashboard and Settings tabs.
* Dashboard: status cards, a "How it works" guide, plain-language configuration warnings, board names instead of IDs, overdue and due-in times.
* "Due now" topics can be ticked and applied straight away (in any mode), with select-all.
* "Recent actions" explains why there is nothing to tick when it is empty, and shows for every row whether it can be undone, and why not if it can't.
* Settings rebuilt: mode radio buttons in place of the separate enable and dry-run boxes; a board table replaces the board list and the `board:days:archive` text field; exempt membergroups are now checkboxes; validation errors are shown on the page without losing input.
* Fix: a restored topic recorded its archive board, so it could never be unlocked afterwards.
* Archive access comparison ignores group order (e.g. `-1,0` matches `0,-1`).
* Credits line added.
* Upgrade clean-up: the installer removes the leftover 1.1.0 Modification Settings hook and refreshes PHP's opcode cache, so old pages no longer log "BSAL_admin_tab could not be called" errors. Old Modification Settings links redirect to the new area.

## Features
* Opt-in automatic locking with board-specific day limits and optional archive destination. The archive board must not be monitored, must not be a redirect or recycle board, and must have the same allowed and denied groups.
* Topic and starter-membergroup exemptions. Sticky (optional), redirect, unapproved and recycle-bin topics are excluded.
* Warning window shown on the dashboard only; members are not messaged.
* Recent action history (500 entries, latest 100 shown), with bulk unlock and restore. Restore leaves the topic locked; unlock it separately. Checks on the last post and board guard reversals but cannot distinguish a manual relock from a lifecycle lock.
* Daily maintenance, up to 500 candidates per run. Dry run and Off prevent automatic changes. Nothing is ever deleted.

## Developer hooks
`integrate_boredskull_lifecycle_candidate($row, &$allow)` lets integrations veto a candidate. Called for preview as well as maintenance, so callbacks must be read-only except for the allow flag.
`integrate_boredskull_lifecycle_action($row, $action)` fires after a recorded action (lock, archive, unlock, restore).
