# Embeddable Forum Comments 1.2.0
BoredSkull for Simple Machines Forum 2.1. PHP 7.3 or later. MySQL, MariaDB or PostgreSQL. ISC licence.

Show forum discussions under the pages of your other websites. Each page has its own topic: visitors read the replies on your site, and join in on the forum.

## Getting started
1. Install through Package Manager. It opens Admin > Configuration > Embeddable Forum Comments.
2. Under **Settings**, list your sites, such as https://example.com.
3. Paste this where the comments should appear. **Code to copy** has it with your forum's address filled in:

```html
<div class="bsec-comments"></div>
<script src="https://YOUR-FORUM/bs-comments.js" defer></script>
```

4. Give the page a topic, in any of these ways:
   - **By hand**: Pages > Add a page. Start a new topic or use one you already have.
   - **From a list**: set "When a page has no discussion yet" to "List it for me". Pages that visitors open appear on the Pages tab, with a button to make their topic.
   - **Automatically**: set it to "Make a topic for it". The forum looks at the page first. It must be on one of your sites, open without a redirect and contain the code above. Its title and description start the topic. SMF's background tasks do this, usually within a minute or so while the forum has visitors.
   - **From your own server**: a signed request, described below.

## Options
On the comments element:
- `data-page-url="https://example.com/article"`: which page this is. Otherwise the page's canonical address is used, or the address in the browser.
- `data-order="newest"`: newest first.
- `data-limit="10"`: comments to show at a time, up to 30.
- `data-load="now"`: don't wait until somebody scrolls near the comments.
- `data-label-heading="..."`: your own wording. Also region, join, more, empty, unavailable, mismatch, count, count-one, view, loading, retry, preparing, rest and closed.

Number of comments in a list of articles: `<a href="/article" data-bsec-count></a>`.
In your CSS: `.bsec-comments { --bsec-accent: #c33; }`. In JavaScript, after adding comments to an open page: `BSECComments.load()`.

If your site has a Content Security Policy, allow your forum under script-src, style-src and connect-src, and wherever avatars come from under img-src.

## What is shown
Only approved replies, in approved topics, on boards that guests can read, whoever is logged in. If the topic is hidden, moved to a private board, recycled or deleted, its comments stop at once. The word censor is always applied. Email addresses and IP addresses are never sent. Bold, italics, lists, quotes, code and links are kept. Pictures and videos become links.

Only sites on your list can show comments, and only for their own pages. That is a rule for browsers, not a password: everything here is already public on your forum.

An address matches with or without the slash at the end, with http or https, with or without www (if both are on your list), and without tracking codes such as utm_source.

## Signed requests from your server
Turn on "Let my own server start discussions", choose a board and a member, and make a secret. Keep it on your server. POST this JSON to `bs-comments-publish.php`:

```json
{"url": "https://example.com/article", "title": "Article title", "body": "A few words about it"}
```

Headers: `X-BSEC-Timestamp`, the current Unix time, and `X-BSEC-Signature`, the hex HMAC-SHA256 of the timestamp, a line break and the exact body, using the secret. **Code to copy** has a PHP example. The answer has `topic_url` and `created`: 201 for a new topic, 200 if the page already had one. The title can be up to 160 characters and the body up to 5,000.

## For developers
- `integrate_bsec_topic_created(&$event)` runs after a topic is made, with topic_id, board_id, page_url and publisher_member.
- `bs-comments-api.php?url=...` returns each comment as `text` and `html`. It also takes `after`, `limit`, `order=newest`, and `count[]` for up to 50 pages at once.
- From 1.2.0 BoredSkullEmbeddableComments.php holds only the hooks.

## Uninstalling
Topics always stay. Pages and settings are kept too, unless you tick "Remove all data".

## Changes in 1.2.0
- Fixed: a page whose topic was deleted could never have a new one.
- Fixed: pages with accents or other letters in their address never found their comments.
- Fixed: replies with only a link, a picture or a video showed up empty.
- Fixed: emoji showed as codes on MySQL.
- Fixed: a bad connection while loading more removed the comments that were already there.
- Fixed: long comments were cut off without saying so.
- Fixed: titles in Russian, Greek and similar were refused at half the length.
- Fixed: a page didn't match with a slash at the end, with www or with http instead of https.
- Fixed: what you had typed was lost if something on a form was wrong.
- Fixed: merged topics lost their page.
- Added: topics made from the page itself, automatically or with one click, formatting, avatars, newest first, comment counts for article lists, retry, canonical addresses, sites with a port number, editing and searching pages, choosing the member by name, linking a topic by pasting its address, and a page of code to copy.
- Changed: the settings are now under Configuration instead of Modification Settings.
- Faster: each request for comments takes about 5 ms instead of 8, without starting a visitor session, and not until somebody scrolls near them. 2 KB of code on every forum page instead of 26 KB.
