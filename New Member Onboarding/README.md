# New Member Onboarding 1.1.0

A standalone checklist for SMF 2.1.x by BoredSkull. Members can set an avatar, introduce themselves, read the community rules and make their first approved post. Administrators choose which steps to offer.

## Installation and upgrades

Upload the ZIP in SMF Package Manager. Select Install for a fresh installation or Upgrade for versions 1.0.2 to 1.0.4. Both 1.0.3 test packages use the same upgrade path. The installer opens **Configuration → Modification Settings → New Member Onboarding**.

Fresh installations start disabled. Choose the introduction board and rules URL, enable the desired steps, then enable onboarding. New installations prompt members registered since installation. Select **Include members registered before onboarding was installed or upgraded** to invite existing accounts. Upgrades retain the previous audience, settings, valid acknowledgements, dismissals and recorded completions.

## Member experience

Getting Started appears after Home for eligible members with an unfinished checklist. The profile shortcut is private to the account holder. Members can dismiss the shortcut and visit `?action=onboarding` to resume. A completed checklist redirects to the forum.

The introductions step appears only when the member can see the board and start a topic there. Members allowed to submit topics for approval can use the step. The topic counts after approval. The first-post step counts an approved message in an approved topic outside the recycle board.

The rules confirmation applies to the rules revision displayed on the form. Changing the URL or selecting **Require members to acknowledge the rules again** creates a new revision. Existing valid acknowledgements carry forward until a revision changes. Members with an old form must reopen the checklist before confirming.

Completion is recorded for the current checklist settings. Later removal of a post or avatar does not reopen a completed checklist. Changing the settings or registered checklist hooks triggers recalculation. With SMF caching enabled, the shortcut can take up to 60 seconds to reflect a newly completed post or avatar. Dismissal and rules confirmation clear the member's cached progress.

## Extensions and translations

Use `integrate_bsno_steps(&$steps, &$state, $member)` to add or exempt steps. Use `integrate_bsno_acknowledged($member)` to respond to rules confirmations. The package supplies English strings in `Themes/default/languages/NewMemberOnboarding.english.php`.

## Version 1.1.0

- Validated the rules URL on save: only HTTP(S) addresses with a host, or local SMF queries starting with ?, are accepted.
- The checklist hides a rules link saved by an earlier version unless it passes the same check.
- Credits line now follows the BoredSkull house style.
- Removed a redundant settings write and an unused context value.
- Added upgrade support from 1.0.4 and extra regression tests.

## Version 1.0.4

- Unified the upgrade path from 1.0.2 and both 1.0.3 test builds.
- Bound rules acknowledgements to a specific revision, including resets at the same URL.
- Excluded inaccessible introductions from checklist totals and enabled moderated submissions.
- Retained per-member menu handling, language strings and SMF's database-independent installer.
- Preserved legacy acknowledgements and added a table keyed by member and rules revision.

Uninstall through Package Manager. Leave the database removal option unchecked to retain member progress for reinstallation.
