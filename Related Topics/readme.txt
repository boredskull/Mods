[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Related Topics 1.1.1[/b][/size]
[i]There's always something else to read.[/i][/center]

Someone finds your forum through a search, reads one topic and leaves. The other five topics on the same subject never get seen.

Related Topics shows a row of similar discussions at the bottom of every topic. There's nothing to tag and no lists to keep up to date.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]Finds the matches for you[/b]: compares the words in each topic's subject, and shows the best matches first[/li]
[li][b]Search where you like[/b]: the whole forum, the same category or just the same board[/li]
[li][b]Fills the gaps[/b]: if there aren't enough matches, it adds the latest topics. You can turn that off[/li]
[li][b]Four card styles[/b]: Cards, Overlay, Gradient and Minimal, in light or dark[/li]
[li][b]Pictures from the first post[/b]: an attachment, an image or a YouTube video. Topics without one get a coloured tile with their first letter[/li]
[li][b]Your own look[/b]: choose the accent colour, 2 to 4 columns, picture shape, hover effect and what each card shows[/li]
[li][b]Placed where you want it[/b]: at the bottom of the topic, above quick reply or at the top[/li]
[li][b]Works on phones[/b]: swipe sideways or stack the cards[/li]
[li][b]Only what they can see[/b]: members are only shown topics from boards they can open. Unapproved topics and the recycle bin are left out[/li]
[li][b]Light on your server[/b]: each topic remembers its matches, and only looks for new ones once a week[/li]
[/list]

[size=4][b]🆕 New Since 1.1.0[/b][/size]
[hr]
[list]
[li]The licence shows in the Package Manager before you install[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.1.0[/b][/size]
[hr]
[list]
[li]Tidied the code to follow SMF's coding guidelines. The script now has a file of its own, so browsers can keep it[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Configuration > Modification Settings > Related Topics[/b]. Suggestions show straight away.

[b]Compatibility:[/b] SMF 2.1.x
[b]File modifications:[/b] None. Related Topics only uses hooks
[b]Requirements:[/b] PHP 7.1 or newer, the same as SMF 2.1. Tested on PHP 8.3

[b]Upgrading:[/b] Install it over 1.0.1, 1.0.2, 1.0.3 or 1.1.0. Your settings are kept.

[b]Uninstalling:[/b] Your settings are kept unless you tick the option to remove all data.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
[list]
[li]Under [b]Matching[/b], choose how many topics to suggest, where to look and how strict to be. You can also add words to ignore and leave out boards[/li]
[li]Under [b]Appearance[/b], choose a card style, colours, columns and position[/li]
[li]Under [b]Card content[/b], choose whether to show pictures, the board, a preview, the author, replies and views[/li]
[li]Under [b]General[/b], hide it from guests or only show it on the last page of a topic[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]Matching uses subjects only, so clear titles give better suggestions[/li]
[li]A brand new topic can take up to a week to be suggested on older ones. You can shorten that in the settings[/li]
[li]Board access is checked on every view, so if you hide a board, its topics disappear from the suggestions straight away[/li]
[li]Linked pictures and YouTube thumbnails load from the website they're on. Turn off [b]Show pictures[/b] and use the Cards style if you'd rather they didn't[/li]
[li]Pick the Dark scheme if your theme has a dark background[/li]
[/list]

[size=4][b]🧩 For Developers[/b][/size]
[hr]
Related Topics doesn't add hooks of its own. These are the SMF hooks it uses:
[list]
[li][font=monospace]integrate_display_message_list[/font]: finds the topics and adds the cards[/li]
[li][font=monospace]integrate_modify_modifications[/font], [font=monospace]integrate_admin_areas[/font] and [font=monospace]integrate_admin_search[/font]: add the settings page[/li]
[li][font=monospace]integrate_weekly_maintenance[/font]: clears out old matches[/li]
[li][font=monospace]integrate_credits[/font]: adds the mod to the credits page[/li]
[/list]

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull/mods/tree/main/Related%20Topics"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline/Mods/src/branch/main/Related%20Topics"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
