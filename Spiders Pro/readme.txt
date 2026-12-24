[center][size=16pt][b]Spiders Pro[/b][/size]
[i]A modern spider list for SMF 2.1 that keeps itself growing[/i]
Version 1.1.0 by [url=https://boredskull.net]BoredSkull[/url][/center]

[hr]

[size=12pt][b]What it does[/b][/size]
Adds 212 current spiders, crawlers and bots to SMF's spider list, so they show up by name instead of as guests, and catches the ones that aren't in it yet.

[list]
[li][b]New bots[/b]: guests that look like bots but aren't in your list are noted down, with a name, visits and an example user agent. Add them with one click, or ignore them. Text that would also match ordinary browsers is refused.[/li]
[li][b]Labels[/b] such as AI, SEO or Search next to spiders in Who's Online and on the front page.[/li]
[li][b]Ten categories[/b]: search engines (43), AI (39), SEO and marketing (34), social and link previews (28), feed readers (15), uptime and speed (16), archives (4), validators (5), security scanners (8), tools and scripts (20). Add or remove whole categories.[/li]
[li][b]What is this bot?[/b] Who runs each spider, what it does and where to read more.[/li]
[li][b]Search Engines page[/b]: which ones have found your forum, and when they last came.[/li]
[li][b]Clean-up[/b] of spiders that no longer exist, such as those of closed search engines.[/li]
[/list]

Admin > Forum > Spiders Pro.

[size=12pt][b]With other BoredSkull mods[/b][/size]
[list]
[li][b]Bot Insights[/b] 1.3.0 or newer: spiders are counted by name instead of as "unknown", and can be blocked or limited one by one.[/li]
[li][b]Skull SEO[/b] 1.2.0 or newer: extra search engines are included in its crawler report, and the Search Engines page shows who robots.txt keeps out and who is told about new posts.[/li]
[/list]
Both are optional.

[size=12pt][b]Good to know[/b][/size]
[list]
[li]SMF only recognises spiders when tracking is on: Admin > Forum > Search Engines > Settings. Who sees them in Who's Online is set there too.[/li]
[li]Labels appear wherever SMF lists spiders as online. SMF leaves them out if "Do not include guests or bots in Users Online stats" is ticked, under Admin > Configuration > Features and Options.[/li]
[li]SMF 2.1.8 itself only counts visitors as online on pages such as Recent Posts and Stats, not on boards and topics, so fewer spiders show up there than in 2.1.7. Their visits are still counted.[/li]
[li]No core or theme files are edited.[/li]
[li]No IP addresses are kept.[/li]
[li]A user agent is only a claim. Anybody can pretend to be a bot.[/li]
[li]If Bot Insights blocks or limits "unknown" crawlers, no names are shared with it, so they can't get around that.[/li]
[li]Uninstalling keeps the spiders in your list, so your statistics aren't lost.[/li]
[/list]

[size=12pt][b]For developers[/b][/size]
All text is in SpidersPro.english.php and SpidersProInfo.english.php.

[size=12pt][b]Changelog[/b][/size]
[list]
[li]1.1.0: new bots, labels, categories, information on every spider, Search Engines page, clean-up, and links with Bot Insights and Skull SEO.[/li]
[li]1.0.0: first release.[/li]
[/list]

Thanks to Karl Benson's More Spiders mod for the original idea.

[size=12pt][b]Licence[/b][/size]
ISC. See license.txt.
