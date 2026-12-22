[center][size=16pt][b]Skull SEO[/b][/size]
[i]Bring in the good bots: make your SMF 2.1 forum easy to find, crawl and understand[/i]
Version 1.1.0 by [url=https://boredskull.net]BoredSkull[/url][/center]

[hr]

[size=12pt][b]What it does[/b][/size]
[list]
[li][b]XML sitemaps[/b] at [tt]index.php?action=sitemap[/tt]: the board index, public boards and every public topic, with last-change dates. Private boards, moved topics and the recycle bin are always left out. Split into files for big forums, and kept for an hour whether or not SMF's cache is on.[/li]
[li][b]IndexNow[/b]: new, edited, approved and deleted topics are sent to Bing, Yandex, Seznam, Naver and other IndexNow engines every 10 minutes. The key file is created for you. (Google doesn't use IndexNow; it reads your sitemap.)[/li]
[li][b]Forum structured data[/b]: topics are marked up as DiscussionForumPosting with their replies, author, dates, reply, view and like counts, plus breadcrumbs and site details, which is what Google uses for its forum and discussion features.[/li]
[li][b]Meta descriptions[/b] from the opening post or board description, and a forum description for the board index.[/li]
[li][b]Open Graph and Twitter cards[/b] for rich link previews, using the first image in a topic or a default image.[/li]
[li][b]Crawl efficiency[/b]: crawlers get a tiny "not modified" answer for topics that haven't changed, so they spend their visits on new content; noindex for login, search, profiles, print views and other low-value pages.[/li]
[li][b]Preview[/b]: enter any topic to see how it looks in search results and when shared, and whether it can be listed.[/li]
[li][b]Page numbers[/b] in the titles of later pages, so search engines don't see the same title over and over.[/li]
[li][b]Friendly addresses[/b]: uses the addresses from Friendly URLs or SMF's own search engine friendly URLs, if either is on.[/li]
[li][b]Verification codes[/b] for Google Search Console, Bing Webmaster Tools and Yandex.[/li]
[li][b]Health checks[/b] with a readiness score: guest access, maintenance mode, public boards, HTTPS, robots.txt problems, sitemap, IndexNow and verification.[/li]
[li][b]Bot Insights tie-in[/b]: if Bot Insights is installed, the overview shows search crawler visits for the last 14 days, so you can see whether changes bring more crawling.[/li]
[/list]

Admin > Configuration > Skull SEO.

[size=12pt][b]After installing[/b][/size]
[list type=decimal]
[li]Open the Overview and fix anything marked red.[/li]
[li]Add the Sitemap line it shows to the robots.txt at the root of your domain.[/li]
[li]Verify the forum in Google Search Console and Bing Webmaster Tools (paste the codes in Settings) and submit the sitemap address in both.[/li]
[/list]

[size=12pt][b]Good to know[/b][/size]
[list]
[li]All of the page tags are added for guests only, which is what crawlers are, so members' pages cost nothing extra.[/li]
[li]No core or theme files are edited.[/li]
[li]Nothing here can force a search engine to crawl or rank a page. It removes obstacles and gives them clear signals.[/li]
[/list]

[size=12pt][b]For developers[/b][/size]
[list]
[li][tt]integrate_skseo_topic(&$post, $topic)[/tt]: change the structured data of a topic, or empty it to leave it out.[/li]
[li][tt]integrate_skseo_sitemap(&$urls)[/tt]: add pages to the sitemap, each [tt]array('url' => full address, 'changed' => time)[/tt]. Only add what guests can see.[/li]
[/list]

[size=12pt][b]Licence[/b][/size]
ISC. See license.txt.
