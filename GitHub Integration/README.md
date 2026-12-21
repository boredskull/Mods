# GitHub Integration 1.2.0 (BoredSkull)

**SMF 2.1.x · ISC licence · hooks-first · standalone**


## Installation and upgrade

Back up your forum/database. Install via Package Manager (direct upgrade from 1.0.1 – 1.1.1 supported). Settings are preserved and a configured legacy webhook secret is encrypted during migration. The package redirects to **Administration → Configuration → Modification Settings → GitHub Integration**. OpenSSL AES-256-GCM is required for configuring or migrating secrets; if unavailable, enable OpenSSL before upgrading a configured installation. Fresh installs may use the dashboard without a secret. Rotating SMF's `$auth_secret` (or fallback key material) requires re-entering the secret. The encryption is standalone and uses a distinct key domain from AI Assistant. Database backups and older cache files may still contain the original plaintext; rotate the webhook secret if exposure is a concern.

Add up to 30 public repositories using `owner/repository` or a full HTTPS GitHub repository URL, one per line, and enable the dashboard. Enable the GitHub snapshot refresh task in SMF Scheduled Tasks; the dashboard is at `index.php?action=github`. No token is needed and private repositories are not supported.

## API and refresh behaviour

Public visits and `bsgi_fetch()` only read persistent database snapshots, even when SMF's cache is disabled. There are no page-triggered GitHub calls. The scheduled task runs every 10 minutes, with an atomic database gate and at most four requests per run (normally at most 24 per hour). It rotates through the least recently attempted due resources; each successful snapshot is eligible for refresh after 15 minutes. A 403/429 pauses refresh for an hour. This budget is local to one installation and does not coordinate with Board Downloads, other forums, or external API clients sharing the IP. SMF's scheduler depends on its normal scheduling mechanisms; quiet forums may require cron. Up to 90 resources (30 repos × 3 types) can take about four hours to populate on a regular schedule; slower if rate-limited. No network call is made merely by saving settings or receiving a webhook. Webhooks mark existing relevant snapshots due; next refresh is subject to the scheduled budget. Failures are consistently `null`, eligible for retry after 90 seconds, but actual retries occur on a later scheduled run. Old snapshots expire from public reads after six hours and records older than seven days are pruned. A repository that becomes private may still have previously public metadata visible until the next refresh or snapshot expiration; remove it from the configured list to immediately prevent further reads. A release endpoint 404 gets a separate no-release state (GitHub also returns 404 for missing/inaccessible repos, so this is not definitive). Issues use search with `is:issue is:open` and request up to 30 results, subject to GitHub search availability/indexing. Pull requests are limited to 8. Release assets are links, never fetched or installed.

`bsgi_fetch($repo, $resource, $force = false)` remains callable for allowed, enabled resources; `force` is intentionally ignored to prevent bypassing the budget. `null` means pending, failed, stale or unavailable; `array('_no_release'=>true)` means a release endpoint 404; empty list means no matching issues/PRs. Snapshots contain only display fields: release tag/name/URL and up to 15 asset name/download URLs; issue and PR number/title/URL. Consumers requiring full API response fields must adapt. No GitHub credentials are sent.

## Webhooks and ecosystem

Configure `https://YOUR-FORUM/index.php?action=githubhook` in GitHub Settings → Webhooks, `application/json`, HTTPS, and a matching random secret (24–200 characters). Select Releases, Issues, Pull requests. Clearing the saved secret overrides a replacement value and rejects all deliveries. Only configured repositories are accepted after HMAC-SHA256 verification, with a 1 MB request limit. The webhook uses the full SMF request path: maintenance mode, guest access settings, IP bans, proxies or security middleware can block delivery. GitHub does not automatically redeliver failed webhooks; inspect delivery status and manually redeliver when needed.

Successful delivery IDs are recorded persistently for seven days (cleanup via scheduled task). Concurrent pending delivery IDs return HTTP 503. Exceptions or explicit `false` from listeners release the claim and return 503; a fatal termination can leave a pending claim for ten minutes. Successful IDs return HTTP 200 on repeat, and newly processed deliveries return 202. If some listeners succeeded before another failed, they may run again. Listener-specific idempotency is mandatory; external effects cannot be rolled back, and the system is not a guaranteed queue. Listeners must finish well within ten minutes. A previously accepted delivery may run again after deduplication expiry or manual deletion.

Existing optional hook, unchanged:

```php
add_integration_function('integrate_bsgi_github_event', 'your_listener', true, '$sourcedir/YourMod.php');
function your_listener($repo, $event, $action, $payload)
{
    // Validated signed event from an allowlisted repository.
    // Treat payload as untrusted; verify event and action, escape output,
    // enforce permissions and use persistent idempotency. Return false or
    // throw on failure. Keep processing short and never install remote code.
}
```

No dependency on AI Assistant or Board Downloads; integrations remain optional. Board announcements are optional. There is no download mirroring, OAuth or code execution.

## Uninstall

Package Manager removes hooks and files and removes the scheduled task. Settings, snapshots and delivery records are retained unless the optional remove-data step is selected. Clear secrets before decommissioning or select remove-data. Reinstalling starts the task again and preserves settings if retained.

## Changelog 1.2.0

- Fixed: on PHP 8.5 every GitHub request logged a deprecation notice for `curl_close()`.
- Faster: the repository page reads its release, issues and pull request snapshots in one query instead of three.
- Upgrades from 1.0.1 – 1.1.1 now share one upgrade path, so 1.1.1 can upgrade directly.

## Changelog 1.1.1

- New push topics include the head commit message above the GitHub link, preserving paragraphs (up to 4,000 characters).
- Fixed: a new comment, label or commit on an open issue or pull request, or an edit to release notes, posted the same item again as a new topic. Topics are now posted for new items, state changes (opened/closed) and title changes only. After upgrading, the first refresh of each existing repository records already-published items without reposting them.
- Fixed: a failed board post stopped the scheduled refresh part-way through. The error is now logged and the refresh continues.
- Fixed: the upgrade from 1.1.0 did not update the language file or template.
- Fixed: the refresh task showed as `bsgi_refresh` in Scheduled Tasks instead of its name and description.
- Fixed: repository URLs ending in `.git` were saved as a different repository name.
- Fixed: on servers without cURL, HTTP/2 responses were treated as connection failures.
- The credits line now uses the language file and shows the version.

## Board publishing in 1.1.0

Enable the dashboard, choose a discussion board under **Post GitHub updates to board**, and save. The first successful refresh imports the latest release and the displayed open issues and pull requests (up to 39 topics per repository if both lists are enabled). Later refreshes publish new items and title or state changes. Polling can miss intermediate changes between refreshes. To capture branch pushes and issue/PR closures, enable the corresponding signed webhook events in GitHub. Each branch push produces one topic, regardless of the number of commits. Topics use the GitHub display name and link to the original GitHub item. Disabling the board stops future publishing. Previously published revisions are tracked across board changes. Existing topics remain on uninstall. The forum main-menu entry has been removed.

## Changelog 1.0.5

Added a GitHub main-menu link and distinct messages for pending, expired and failed fetches. New failed requests record their HTTP status.

## Changelog 1.0.4

When enabled, the mod displays configured repository links and their dashboards above board topic lists and topic pages. Links appear immediately after saving settings.

## Changelog 1.0.3

Accept full GitHub repository URLs in the repository settings.

## Changelog 1.0.2

- Added Modification Settings subsection, tab label, install redirect and credits.
- Replaced public API calls with persistent snapshots and rate-limited scheduled refreshes.
- Consistent null failure responses, shorter retry eligibility and separate no-release state.
- Prefixed the array helper and requested actual issues via the search endpoint.
- Encrypted webhook secrets with AES-256-GCM, migrated existing plaintext and prioritised clearing.
- Persistent delivery claims and retry on listener exceptions/explicit failures.
- Localised dashboard and admin labels; documented maintenance and delivery limitations.
- Added portable SMF schema installation, upgrade and optional data removal; retained ISC licence.

## Staging checks

Verify install, upgrade, uninstall, tab redirect, scheduler, snapshot rendering, rate limiting, release 404, issues search, encryption migration, clear-secret precedence, valid and invalid webhook signatures, listener redelivery, concurrency, permissions and theme rendering on a real SMF installation. PostgreSQL and live GitHub requests were not tested in the isolated harness.
