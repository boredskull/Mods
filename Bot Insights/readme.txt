[center][size=16pt][b]Bot Insights[/b][/size]
[i]Crawler analytics and controls for SMF 2.1[/i]
Version 1.4.1 by [url=https://boredskull.net]BoredSkull[/url][/center]

[hr]

[size=12pt][b]What it does[/b][/size]
Bot Insights shows which crawlers visit your forum, what they read, and lets you verify, block or rate-limit them. Only daily totals are stored: no IP addresses and no user agents.

[list]
[li][b]Overview[/b]: requests, AI share, DNS verification rate, blocked and rate-limited counts, a daily chart by category, and a per-crawler table that also points out crawlers your robots.txt sends away but that keep coming. Filter by period (today to a year), category or a single crawler. CSV export.[/li]
[li][b]68 known crawlers[/b] in seven categories (search, AI training, AI search, AI assistant fetches, SEO tools, link previews, other), plus your own custom crawlers.[/li]
[li][b]Content[/b]: the most crawled topics and boards, by name, with the AI share of each.[/li]
[li][b]DNS verification[/b] for Googlebot, Bingbot, Applebot, YandexBot, Baiduspider, Amazonbot, PetalBot, SeznamBot, Yeti and Google's and Bing's other crawlers, cached for a day per crawler and IP. New addresses are checked after the crawler has its page, where the server allows it (PHP-FPM or LiteSpeed), and only so many a minute. Optionally block impostors that fail the check. If the name servers don't answer, nobody is blocked.[/li]
[li][b]Blocking and rate limits[/b] per crawler, on every page and attachment, with separate limits for browsing, searches, attachments and print pages, and one for everyone else. Limits can apply to each IP address or to a crawler as a whole. Buttons tick all AI training crawlers, all AI or all SEO tools at once.[/li]
[li][b]Unusually busy crawlers[/b] are pointed out by comparing them with their last two weeks.[/li]
[li][b]Suggestions[/b], such as limiting an aggressive crawler or letting a search engine back in. One click to apply, and nothing changes by itself.[/li]
[li][b]How requests were answered[/b]: sent, not modified, errors, blocked and limited, and how many were for useful addresses.[/li]
[li][b]Resource use[/b] (optional): time and memory by crawler and kind of page, from a sample of requests.[/li]
[li][b]Robots.txt generator[/b] with one-click AI and SEO presets, Google-Extended / Applebot-Extended opt-out tokens, path rules and crawl-delay; copy or download. Tells you if robots.txt is in the forum folder, where crawlers never look.[/li]
[li][b]Monetisation estimate[/b] with your own price, share and categories (illustrative only).[/li]
[li][b]Cloudflare[/b] (optional, read-only): each crawler's requests, refusals and data at Cloudflare next to what reached the forum, crawlers that seem to go around Cloudflare, and requests by hostname. Enter and verify a token in the Cloudflare tab, or use the server environment.[/li]
[/list]

Admin > Maintenance > Bot Insights.

[size=12pt][b]Good to know[/b][/size]
[list]
[li]Crawler names come from the user agent, which can be faked. Only DNS-verified counts are proof.[/li]
[li]Only guest GET/HEAD requests are counted; members are never tracked or blocked.[/li]
[li]Behind a proxy or CDN, configure SMF's reverse-proxy settings so rate limits and DNS checks use real IP addresses. With Cloudflare, the mod warns you when that hasn't been done, gives you the addresses to paste, and doesn't take search engines for impostors in the meantime.[/li]
[li]With checks after the page is sent, an impostor's first request from an address is let through. The next one isn't. The setting can be turned off.[/li]
[li]Topic and board details are kept for 90 days and daily totals for two years; both can be changed. An hourly scheduled task adds up finished days and removes what has expired.[/li]
[/list]

[size=12pt][b]Cloudflare setup[/b][/size]
[list]
[li]In Cloudflare, create a custom token with [b]Zone > Analytics > Read[/b] limited to your forum's specific zone. Copy the API token itself, not the curl example. Copy the 32-character Zone ID from the zone's overview page.[/li]
[li]Go to Admin > Maintenance > Bot Insights > Cloudflare over HTTPS. Enter the zone ID and token, then [b]Save & verify[/b]. The analytics query must succeed before a new token or zone is saved. A blank token field keeps the existing token.[/li]
[li]The mod stores an admin-entered token in a per-forum, hidden, owner-only directory in the hosting account's private home (directory 0700, token file 0600). This is not an encrypted vault: keep filesystem permissions, account access and private backups secure. The token is never written to the SMF database or rendered in the admin page.[/li]
[li]Automatic storage is designed for Unix hosting where PHP can write to a private account home outside both the document root and forum directory. On unsupported or restricted hosts, the mod refuses to store the token; [tt]BOT_INSIGHTS_CF_TOKEN[/tt] remains supported and takes precedence if configured.[/li]
[li]Remove saved token in the Cloudflare tab deletes the local copy, not the Cloudflare credential itself. Revoke unused tokens in Cloudflare. Uninstall attempts to remove the mod-managed file even when data is retained; remove it first if possible, and revoke it if the host cannot delete the file. Environment tokens are not removed.[/li]
[li]If the forum moves to another absolute directory or hosting account, re-enter the token or configure an environment token. Revoke and clean up old credential files. Do not copy them into public_html or repositories.[/li]
[/list]

[size=12pt][b]For developers[/b][/size]
[list]
[li][tt]integrate_bi_bots(&$bots)[/tt]: add crawlers, each [tt]name => array(category, text to find in the user agent or null for the name, array of DNS names)[/tt].[/li]
[li][tt]integrate_bi_request($bot, $verified, &$blocked)[/tt]: decide whether a request is blocked.[/li]
[/list]

[size=12pt][b]Changelog[/b][/size]
[list]
[li]1.4.1: sections in Settings fold up, and stay the way you leave them; clearer note when the server provides the Cloudflare token. Fixed: icons covered the text of message boxes in some themes.[/li]
[li]1.4.0: Cloudflare setup directly in Admin: enter, replace, remove and verify the token, kept in a private file outside the web folder; server environment tokens still work. The Cloudflare tab compares each crawler's requests there with what reached the forum, for yesterday or today, and points out crawlers that seem to go around Cloudflare. Warning when SMF sees Cloudflare's IP addresses instead of visitors' own. CSV exports include days whose board and topic details have expired. Fixed: real search engines could be blocked as impostors behind Cloudflare; Cloudflare could refuse the query because it asked for a day and a second; unclear messages for a wrong zone or plan.[/li]
[li]1.3.0: rate limits are exact, however many requests come at once; blocked and limited requests are added up in SMF's cache folder instead of a database write for each; separate limits for searches, attachments and print pages; DNS checks after the page is sent, with a limit per minute; unusually busy crawlers; suggestions; how requests were answered; resource use; robots.txt location check. Fixed: installing on some PostgreSQL forums; robots.txt in the forum folder was read as if crawlers used it; generated path rules left out the forum's folder; blocked requests counted as topics read.[/li]
[li]1.2.0: custom crawlers are saved; stricter Googlebot check; unanswered DNS checks no longer count as failed; attachments covered; faster reports; robots.txt check; shared rate limits; more crawlers.[/li]
[li]1.1.0: fixes (blocking and limits now apply on every page, DNS results cached in the database so they work without SMF's cache, keyed hashes for rate-limit identities, removed a hook SMF doesn't have, formula-safe CSV); 30 more crawlers in seven categories; custom crawlers; impostor detection and blocking; blocked and rate-limited counts; trend chart, period and category filters, per-crawler view; topic and board names in Content; robots.txt presets, tokens, paths, copy and download; Cloudflare diagnostics and caching; redesigned admin pages; ISC licence and credits line; optional data removal on uninstall.[/li]
[li]1.0.0: test builds.[/li]
[/list]

[size=12pt][b]Licence[/b][/size]
ISC. See license.txt.
