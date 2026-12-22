[center][size=16pt][b]Bot Insights[/b][/size]
[i]Crawler analytics and controls for SMF 2.1[/i]
Version 1.2.0 by [url=https://boredskull.net]BoredSkull[/url][/center]

[hr]

[size=12pt][b]What it does[/b][/size]
Bot Insights shows which crawlers visit your forum, what they read, and lets you verify, block or rate-limit them. Only daily totals are stored: no IP addresses and no user agents.

[list]
[li][b]Overview[/b]: requests, AI share, DNS verification rate, blocked and rate-limited counts, a daily chart by category, and a per-crawler table that also points out crawlers your robots.txt sends away but that keep coming. Filter by period (today to a year), category or a single crawler. CSV export.[/li]
[li][b]68 known crawlers[/b] in seven categories (search, AI training, AI search, AI assistant fetches, SEO tools, link previews, other), plus your own custom crawlers.[/li]
[li][b]Content[/b]: the most crawled topics and boards, by name, with the AI share of each.[/li]
[li][b]DNS verification[/b] for Googlebot, Bingbot, Applebot, YandexBot, Baiduspider, Amazonbot, PetalBot, SeznamBot, Yeti and Google's and Bing's other crawlers, cached for a day per crawler and IP. Optionally block impostors that fail the check. If the name servers don't answer, nobody is blocked.[/li]
[li][b]Blocking and rate limits[/b] per crawler, on every page and attachment. Limits can apply to each IP address or to a crawler as a whole. Buttons tick all AI training crawlers, all AI or all SEO tools at once.[/li]
[li][b]Robots.txt generator[/b] with one-click AI and SEO presets, Google-Extended / Applebot-Extended opt-out tokens, path rules and crawl-delay; copy or download.[/li]
[li][b]Monetisation estimate[/b] with your own price, share and categories (illustrative only).[/li]
[li][b]Cloudflare[/b] zone analytics (optional, read-only; token kept in the server environment).[/li]
[/list]

Admin > Maintenance > Bot Insights.

[size=12pt][b]Good to know[/b][/size]
[list]
[li]Crawler names come from the user agent, which can be faked. Only DNS-verified counts are proof.[/li]
[li]Only guest GET/HEAD requests are counted; members are never tracked or blocked.[/li]
[li]Behind a proxy or CDN, configure SMF's reverse-proxy settings so rate limits use real IP addresses.[/li]
[li]Topic and board details are kept for 90 days and daily totals for two years; both can be changed. An hourly scheduled task adds up finished days and removes what has expired.[/li]
[/list]

[size=12pt][b]For developers[/b][/size]
[list]
[li][tt]integrate_bi_bots(&$bots)[/tt]: add crawlers, each [tt]name => array(category, text to find in the user agent or null for the name, array of DNS names)[/tt].[/li]
[li][tt]integrate_bi_request($bot, $verified, &$blocked)[/tt]: decide whether a request is blocked.[/li]
[/list]

[size=12pt][b]Changelog[/b][/size]
[list]
[li]1.2.0: custom crawlers are saved; stricter Googlebot check; unanswered DNS checks no longer count as failed; attachments covered; faster reports; robots.txt check; shared rate limits; more crawlers.[/li]
[li]1.1.0: fixes (blocking and limits now apply on every page, DNS results cached in the database so they work without SMF's cache, keyed hashes for rate-limit identities, removed a hook SMF doesn't have, formula-safe CSV); 30 more crawlers in seven categories; custom crawlers; impostor detection and blocking; blocked and rate-limited counts; trend chart, period and category filters, per-crawler view; topic and board names in Content; robots.txt presets, tokens, paths, copy and download; Cloudflare diagnostics and caching; redesigned admin pages; ISC licence and credits line; optional data removal on uninstall.[/li]
[li]1.0.0: test builds.[/li]
[/list]

[size=12pt][b]Licence[/b][/size]
ISC. See license.txt.
