[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Skull SEO 1.2.1[/b][/size]
[i]Make your forum easy for search engines to find, crawl and understand.[/i][/center]

Search engines can only list what they can find and make sense of. Skull SEO tells them what's on your forum, what has changed and what to leave alone.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]Sitemaps[/b]: your public boards and topics, with the date each one last changed. A separate small sitemap covers the last two days[/li]
[li][b]IndexNow[/b]: new, edited, approved and deleted topics are sent to Bing, Yandex, Seznam, Naver and others every 10 minutes. If sending fails, it's tried again[/li]
[li][b]Private stays private[/b]: private boards, unapproved topics and the recycle bin are left out of sitemaps, and are checked again just before anything is sent to IndexNow[/li]
[li][b]Structured data[/b]: topics are marked up as forum discussions, with replies, authors, dates and likes[/li]
[li][b]Descriptions and link previews[/b]: taken from the opening post or board description, with an image if there is one[/li]
[li][b]Less wasted crawling[/b]: crawlers get a tiny "not modified" answer for pages that haven't changed, and low-value pages like search and login are kept out of results[/li]
[li][b]Preview[/b]: see how any topic could look in search results and when shared, and whether it can be listed[/li]
[li][b]Checks[/b]: finds places where robots.txt, the sitemap, noindex and page addresses disagree[/li]
[li][b]Overview[/b]: a readiness score with help for anything that needs fixing[/li]
[/list]

[size=4][b]🆕 New Since 1.2.0[/b][/size]
[hr]
[list]
[li][b]Pretty URLs[/b]: if you use that mod, sitemaps and IndexNow now use its addresses. A new topic's pretty address is made before it's sent[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.2.0[/b][/size]
[hr]
[list]
[li][b]Privacy[/b]: a topic or board that was made private, moved to a private board or unapproved while waiting to be sent to IndexNow was still sent. With Friendly URLs, that included its title. This also affected failed entries that were sent again later[/li]
[li][b]Privacy[/b]: turning off "Allow guests to browse the forum" didn't stop topics and boards being sent to IndexNow[/li]
[li]Deleted and recycled topics are now sent by number only, so search engines can drop them without seeing the title[/li]
[/list]

If you use IndexNow, please update soon. The update can't take back anything that has already been sent.

Thanks to shoza for the detailed report.

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Configuration > Skull SEO[/b].

[b]Compatibility:[/b] SMF 2.1.x
[b]File modifications:[/b] None. Skull SEO only uses hooks
[b]Requirements:[/b] PHP 7.1 or newer. Tested on PHP 8.3

[b]Upgrading:[/b] Install it over any earlier version. Your settings and IndexNow key are kept.

[b]Uninstalling:[/b] Settings are kept unless you tick the option to remove all data.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
[list]
[li]Open the Overview and fix anything marked red[/li]
[li]Add the Sitemap line it shows to the robots.txt at the root of your domain[/li]
[li]Paste your Google Search Console and Bing Webmaster Tools codes in Settings, then submit the sitemap address in both[/li]
[li]Choose any public boards to leave out, and which pages to keep out of search results[/li]
[li]Turn IndexNow on or off, and see what's waiting, sent or failed[/li]
[/list]

[size=4][b]🔗 Integrations[/b][/size]
[hr]
[list]
[li][b]Friendly URLs[/b]: its addresses are used everywhere[/li]
[li][b]Pretty URLs[/b]: its addresses are used in sitemaps and IndexNow[/li]
[li][b]Bot Insights[/b]: compare crawler visits with what was sent to IndexNow, and get a warning if a limit or block is holding a search engine back. Needs version 1.3.0 or newer for all of it[/li]
[li][b]Knowledge Base, Board Downloads and Question Answer[/b]: their public pages are added to the sitemap[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]Google doesn't use IndexNow. It reads your sitemap instead[/li]
[li]Page tags are only added for guests, which is what crawlers are[/li]
[li]Nothing can force a search engine to list or rank a page. This removes obstacles and gives clear signals[/li]
[/list]

[size=4][b]🧩 For Developers[/b][/size]
[hr]
[list]
[li][font=monospace]integrate_skseo_topic (&$post, $topic)[/font]: change a topic's structured data, or empty it to leave it out[/li]
[li][font=monospace]integrate_skseo_sitemap (&$urls)[/font]: add pages to the sitemap, each with a url and the time it changed. Only add what guests can see[/li]
[/list]

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull/mods/tree/main/Skull%20SEO"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline/Mods/src/branch/main/Skull%20SEO"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
