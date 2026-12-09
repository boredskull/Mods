# BoredSkull API & Webhooks v1.0.0

SMF 2.1.x, PHP 7.0+, MySQL/MariaDB or PostgreSQL, ISC licence. A REST API for your forum and the whole BoredSkull ecosystem, with signed webhooks, a Federation bridge and an Automation Rules bridge.

Administration > Configuration > Modification Settings > API & Webhooks. The API and webhooks are **off** after install: switch them on under Settings.

## Keys and permissions
- **Every key acts as a real member.** SMF loads that member's permissions for the request, so a key can never do more than its owner. Scopes limit it further.
- **App keys** (admin): for bots, sites and sync scripts. Give each its own service account. Optional expiry, IPv4 allowlist and per-key rate limit. Admins can edit a key's name, scopes, allowlist, rate limit and expiry later, or give it a new secret (the old one stops working at once).
- **Personal keys** (members): Profile > API keys. Turn on in Settings, optionally limited to some groups, up to N keys each, expiring after 30, 90 or 365 days (or never). App-only scopes (such as `automation`) are never offered. Personal keys follow the forum's flood control and hourly PM limit.
- Keys look like `bsk_` + 48 hex characters. Only a SHA-256 hash is stored; the key is shown once.
- Send the key as `Authorization: Bearer bsk_…` or `X-API-Key: bsk_…`. Keys in the query string are ignored.
- Members with two-factor login can use keys: the key counts as the second factor for its own owner.
- Requests without a key always run as a guest. The browser's forum login is ignored for API calls, so there is no CSRF risk. If "Allow reading without a key" is on, they can read boards guests can see, rate limited per IP.
- Banned owners, maintenance mode and guest access being off all return JSON errors, never an HTML page.

## Address
`https://example.com/index.php?action=api;r=v1/...`

Optional short address (Apache), then set it under Settings:
```
RewriteRule ^api/(.*)$ index.php?action=api&r=$1 [QSA,L]
```

`GET /v1/openapi.json` is an OpenAPI 3.1 description of every endpoint (including modules) and every webhook event. It is always public. Import it into Postman, Insomnia or a code generator.

## Core endpoints (v1)
| Method | Path | Scope |
|---|---|---|
| GET | `/v1` | none: version, modules, bridges, the routes this key can see |
| GET | `/v1/openapi.json` | none |
| GET | `/v1/me` | read |
| GET | `/v1/recent?since=&page=&limit=` | read |
| GET | `/v1/boards` | read |
| GET | `/v1/boards/{id}/topics?page=&limit=` | read |
| POST | `/v1/boards/{id}/topics` `{"subject","body","federate"}` | write:posts |
| GET | `/v1/topics/{id}` | read |
| GET | `/v1/topics/{id}/posts?page=&limit=` | read |
| POST | `/v1/topics/{id}/replies` `{"body","federate"}` | write:posts |
| GET | `/v1/posts/{id}` | read |
| PATCH | `/v1/posts/{id}` `{"subject","body","reason"}` | write:posts |
| DELETE | `/v1/posts/{id}` | write:posts |
| GET | `/v1/members/{id}` | read:members |
| GET | `/v1/pm?unread=1` | read:pm |
| POST | `/v1/pm` `{"to":[ids],"subject","body"}` | write:pm |
| GET | `/v1/federation` | federation |
| POST | `/v1/automation/events` `{"event_key","member","topic","board","message","value"}` | automation (app keys) |

- Posting uses SMF's own permissions: post_new / post_reply_any / own, and unapproved variants (the response says `"approved": false`). Locked topics need moderate_board. Bodies are BBCode. Mentions, quote alerts and topic notifications work as on the forum.
- Editing follows modify_own / modify_any / modify_replies and the forum's edit time limit, and records the edit reason. Deleting follows delete_own / delete_any / delete_replies and the recycle bin. The first post can only be deleted when the topic has no replies (then the topic goes, which needs remove_own / remove_any).
- `"federate": true` needs the `federation` scope too, and only approved posts are federated.
- Posts return `body` (BBCode) and `body_html` (parsed, censored). Emoji and other characters come back as real characters.
- `/v1/recent` lists the newest approved posts across every board the caller can see; pass `since` (a post ID) to fetch only newer ones.
- Errors: `{"error":{"code":"missing_scope","message":"…"}}` with 400, 401, 403, 404, 405, 409, 413, 422, 429, 500, 501 or 503.
- Rate limits: `X-RateLimit-Limit`, `X-RateLimit-Remaining`, and `Retry-After` on 429.
- JSON bodies are limited to 64 KB, page `limit` to 50, PM recipients to 10.

## Safe retries: Idempotency-Key
Add `Idempotency-Key: <1-80 letters, numbers, _ . : ->` to any POST, PATCH or DELETE. If the same key sends the same request again within 24 hours, the first successful response is returned (with `Idempotency-Replayed: true`) instead of posting twice. The same Idempotency-Key with a different body returns 422; one still running returns 409.

## Browser apps (CORS)
List the sites allowed to call the API from a browser under Settings > Browser apps (one per line, or `*`). Preflight requests are answered, and `X-RateLimit-*`, `Retry-After` and `Idempotency-Replayed` are exposed. Keys are never sent as cookies, so allowing a site cannot let it act as a logged-in member.

## Webhooks
- Events: `topic.created`, `post.created`, `post.edited`, `post.deleted`, `topic.deleted`, `member.registered`, plus the reserved ecosystem and Federation events (below) and any a module registers.
- Posts waiting for approval are never sent. They are sent (`topic.created` / `post.created` with `"approved_later": true`) when a moderator approves them.
- `member.registered` carries the display name, never the login name, and fires for members who register themselves (not for accounts an admin creates).
- Formats: JSON (full event), Discord (an embed with title, link, excerpt, author and board) and Slack (Block Kit message). HTTPS on port 443 to public IPv4 addresses only (private, shared/CGNAT, documentation and multicast ranges are refused), DNS pinned to the checked address, no redirects, 6 second timeout.
- Board filter, and **private boards are excluded unless you allow them** per webhook.
- Headers: `X-BSAPI-Event`, `X-BSAPI-Delivery` (unique ID: ignore repeats), `X-BSAPI-Timestamp`, `X-BSAPI-Signature: sha256=<HMAC-SHA256(secret, timestamp + "." + body)>`.
- Queue: sent by a scheduled task every 2 minutes. Retries after 1, 5, 30 and 120 minutes, then failed. An endpoint is switched off after 25 failures in a row. Admin can send a test (even to a switched-off webhook), read the log with each payload, and redeliver.

Checking a signature (PHP):
```php
$expected = 'sha256=' . hash_hmac('sha256', $_SERVER['HTTP_X_BSAPI_TIMESTAMP'] . '.' . file_get_contents('php://input'), $secret);
$ok = hash_equals($expected, $_SERVER['HTTP_X_BSAPI_SIGNATURE']) && abs(time() - (int) $_SERVER['HTTP_X_BSAPI_TIMESTAMP']) < 300;
```

## Admin
- **Overview:** requests in the last 24 hours, active keys and webhooks, the delivery queue, bridges, registered modules, busiest endpoints and a quick-start example.
- **API keys:** create, edit, give a new secret, revoke and delete.
- **Webhooks:** add, edit, rotate the secret, send a test, switch off, delivery log with payloads and redeliver.
- **Request log:** the last 100 requests, filtered by key and result. Kept for 14 days.
- **Ecosystem & Federation:** bridges, registered modules (switch any off) and the reserved events.
- **Settings:** API and webhooks on/off, public read, rate limits, personal keys, browser apps (CORS) and the short address.

## Ecosystem: how a BoredSkull mod plugs in
Register with one hook (`integrate_bsapi_modules`), then raise events with `BSAPI_event()`:

```php
// In the mod's package-info: <hook hook="integrate_bsapi_modules" function="QA_bsapi" file="$sourcedir/QA.php" />
function QA_bsapi(&$modules)
{
	$modules['qa'] = array(
		'name' => 'Q&A', 'version' => '1.2.0',
		'scopes' => array('qa:read' => array('label' => 'Read questions and answers', 'member' => true), 'qa:write' => array('label' => 'Answer and vote', 'member' => true)),
		'routes' => array(
			array('GET', 'v1/qa/questions/{id}', 'QA_api_question', 'qa:read'),
			array('POST', 'v1/qa/questions/{id}/answers', 'QA_api_answer', 'qa:write'),
		),
		'events' => array('qa.answer_accepted' => 'Answer accepted'),
	);
}
// Route handler: ($params, $body, $ctx) => array(status, data). Throw new BSAPI_Error(403, 'forbidden', '…') to refuse.
// Use BSAPI_see_board_sql() in queries (alias b) so keyless reads only see guest boards.
function QA_api_question($p, $body, $ctx) { /* … */ return array(200, array('id' => $p['id'])); }

// When something happens:
if (function_exists('BSAPI_event')) BSAPI_event('qa.answer_accepted', array('board' => $board, 'topic' => $topic, 'post' => array('id' => $msg), 'member' => array('id' => $member)));
```
Module rules: the module ID becomes the route prefix (`v1/qa/...`), the scope prefix (`qa:...`) and the event prefix (`qa.*`). Routes must use one of the module's own scopes. Admins can switch any module off. Module routes appear in `/v1` and `/v1/openapi.json` automatically.

Reserved events (subscribable now): Federation (`federation.follow`, `federation.unfollow`, `federation.inbound_post`, `federation.boost`, `federation.delivery_failed`), Q&A, Solved Pro, Trust Levels, Clubs, Event Manager, Media Gallery, Downloads, Classifieds, Blogs, Enhanced Reactions, Topic Forms and Automation Rules. The full list is in Admin > Ecosystem & Federation.

## Federation bridge
Federation connects by registering as module `federation` and answering two hooks:
```php
// "federate": true on an API post (only sent for approved posts, and only for keys with the federation scope)
function FED_bsapi_federate(&$done, $msg, $topic, $board, $member) { $done = FED_publish_message($msg); }
// GET /v1/federation status block
function FED_bsapi_status(&$status) { $status = array('actor' => '…', 'followers' => 0, 'queue' => 0); }
```
…and raising `federation.*` events with `BSAPI_event()`.

## Automation Rules bridge
With Automation Rules 1.1+, the trigger "API: external event" appears in its rule builder. `POST /v1/automation/events` (app keys with the `automation` scope) starts those rules. `member` defaults to the key owner. With 1.1+, Automation Rules webhooks and API webhooks can point at the same receivers.

## Upgrading from the 1.0.0 test build
Uninstall the test build (leave "Remove all data" unticked), then install this package. Keys, webhooks and logs are kept.

## Uninstall
Removes the scheduled task and switches the API off. Keys, webhooks and logs are kept for a reinstall, unless you tick "Remove all data associated with this modification".
