[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Rich Link Previews 1.1.1[/b][/size]
[i]Show people where a link goes before they click it.[/i][/center]

A bare link doesn't tell you much. It could be a news story, a recipe or something you'd rather not open, and most people simply scroll past.

Rich Link Previews adds a card under the post with the page's title, description and picture. Members don't have to learn anything. They paste a link, and the card appears.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]Just paste a link[/b]: works with plain links and ones made with the link button[/li]
[li][b]Always a card[/b]: if a website won't share its details, a simple card shows its name instead[/li]
[li][b]Your own forum too[/b]: links to your topics and boards get cards, which only show to members who can open that board[/li]
[li][b]Older posts[/b]: one button in the admin panel adds cards to posts you already have, 100 at a time[/li]
[li][b]Knows when to stay quiet[/b]: links inside quotes, code and spoilers are left alone[/li]
[li][b]Fits your theme[/b]: cards suit light and dark themes, and rearrange themselves on phones[/li]
[li][b]Built to be safe[/b]: your server only contacts public websites, with limits on size and time, and everything they send is shown as plain text[/li]
[li][b]Light on your server[/b]: cards are fetched in the background and stored, so websites aren't contacted again each time someone reads the topic[/li]
[/list]

[size=4][b]🆕 New Since 1.1.0[/b][/size]
[hr]
[list]
[li]The last fixed piece of text on the settings page can now be translated[/li]
[li]The licence shows in the Package Manager when you upgrade, as well as when you install[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.1.0[/b][/size]
[hr]
[list]
[li][b]Emoji[/b]: emoji in a website's title, description or name showed as a code on most forums. Cards you already have are fixed too[/li]
[li][b]Error log[/b]: when a website's address couldn't be looked up in the background, the mod could add an entry to your error log each time[/li]
[li]Tidied the code to follow SMF's coding guidelines[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Configuration > Modification Settings > Rich Link Previews[/b].

[b]Compatibility:[/b] SMF 2.1.x
[b]File modifications:[/b] None. Rich Link Previews only uses hooks
[b]Requirements:[/b] PHP 7.1 or newer, the same as SMF 2.1. Cards for other websites also need PHP's cURL extension

[b]Upgrading:[/b] Install it over any earlier version. Your settings and existing cards are kept.

[b]Uninstalling:[/b] Settings and cards are kept unless you tick the option to remove all data. Your posts are never changed.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
[list]
[li]Choose how many cards a post can have, from 1 to 20[/li]
[li]Show or hide pictures[/li]
[li]List any websites that should never get a card[/li]
[li]Turn cards for your own topics and boards on or off[/li]
[li]Choose how often a website's details are looked up again[/li]
[li]Set the time and size limits for looking up a page[/li]
[/list]

[size=4][b]🔗 Integrations[/b][/size]
[hr]
[list]
[li][b]YouTube Video Card[/b]: YouTube links are left for SMF's own player and this mod, so you never get two cards for one video[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]A new card can take a few seconds to appear, so refresh the topic if you don't see it[/li]
[li]Pictures load from the website they belong to, which means that site can see your visitors' IP addresses. Turn pictures off if you'd rather it didn't[/li]
[li]A card keeps the details it had when it was made, until a new post with the same link refreshes them[/li]
[li]Most hosts have cURL, and the settings page tells you if yours doesn't. Cards for your own topics and boards work without it[/li]
[/list]

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull/mods/tree/main/Rich%20Link"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline/Mods/src/branch/main/Rich%20Link"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
