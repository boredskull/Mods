[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Colorize Boards 1.2.1[/b][/size]
[i]Give every board a colour of its own.[/i][/center]

On a busy board index, every board looks the same. Your announcements sit in the same colour as the off-topic chat, and new members have to read the lot to find their way around.

Colorize Boards lets you give boards and categories their own colours. You pick them on the pages where you already edit your boards, with no code to write.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]Names and descriptions[/b]: give each board and category its own text colours, with names in bold or italic if you like[/li]
[li][b]Backgrounds and accent borders[/b]: make a board or category stand out on the board index[/li]
[li][b]Easy to pick[/b]: use the colour picker, or type a code such as #ff0000 or a name such as red. Leave it blank to keep your theme's colour[/li]
[li][b]Five presets[/b]: Ocean, Forest, Sunset, Midnight and Pastel to get you started[/li]
[li][b]Live preview[/b]: see your text and background colours as you choose, and check that they're easy to read[/li]
[li][b]Whole categories[/b]: use a category's background and border for all its boards, or copy one board's style to the rest[/li]
[li][b]Different themes[/b]: use the same colours everywhere, or set different ones for a single theme[/li]
[li][b]Colours all over the forum[/b]: they show on the board index, at the top of each board, and on board links in recent posts, unread posts, statistics and search results[/li]
[li][b]Light on your server[/b]: colours go into one small stylesheet, which is only made again when you change something[/li]
[/list]

[size=4][b]🆕 New Since 1.2.0[/b][/size]
[hr]
[list]
[li]The preset names and the readability check can now be translated[/li]
[li]The licence shows in the Package Manager before you install[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.2.0[/b][/size]
[hr]
[list]
[li]The Ocean preset used white text on a pale blue background, which was very hard to read. It's now dark blue[/li]
[li]Problems saving or removing the stylesheet are no longer hidden from the error log[/li]
[li]Tidied the code to follow SMF's coding guidelines. Your colours look and work the same as before[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Forum > Boards[/b].

[b]Compatibility:[/b] SMF 2.1.x
[b]File modifications:[/b] None. Colorize Boards only uses hooks
[b]Requirements:[/b] PHP 7.1 or newer, the same as SMF 2.1. Tested on PHP 8.3

[b]Upgrading:[/b] Install it over 1.0.1, 1.0.2, 1.1.0 or 1.2.0. Your colours and settings are kept.

[b]Uninstalling:[/b] Your colours are kept unless you tick the option to remove all data.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
[list]
[li]Go to [b]Admin > Forum > Boards > Modify Boards[/b] and edit a board or category[/li]
[li]Choose your colours, or start from a preset, then save[/li]
[li]To set colours for one theme, enter its ID. Use 0 for all themes[/li]
[li]Turn the whole mod on or off under [b]Admin > Forum > Boards > Settings[/b][/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]A board's own colours always come before its category's[/li]
[li]Name colours are used on links around the forum too, so very light ones can be hard to see there. That includes the Midnight preset[/li]
[li]Copying a style to the other boards in a category replaces the colours they had[/li]
[li]The readability check only works with codes such as #ff0000, not colour names. It's a guide, and won't stop you saving[/li]
[li]Works with SMF's default theme, and custom themes that keep its usual board layout. On others, some backgrounds and borders may not show[/li]
[li]No database tables are added[/li]
[li]Inspired by the original Colorize Boards mod. Thanks to its creator for the idea[/li]
[/list]

[size=4][b]🧩 For Developers[/b][/size]
[hr]
Colorize Boards doesn't add hooks of its own. These are the main ones it uses:
[list]
[li][font=monospace]integrate_load_theme[/font]: adds the stylesheet[/li]
[li][font=monospace]integrate_messageindex_buttons[/font]: colours the heading at the top of each board[/li]
[li][font=monospace]integrate_edit_board[/font] and [font=monospace]integrate_edit_category[/font]: add the colour options to the edit pages[/li]
[li][font=monospace]integrate_modify_board[/font] and [font=monospace]integrate_modify_category[/font]: save them[/li]
[li][font=monospace]integrate_delete_board[/font] and [font=monospace]integrate_delete_category[/font]: clear the colours of anything you delete[/li]
[/list]

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull/mods/tree/main/Colorize%20Boards"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline/Mods/src/branch/main/Colorize%20Boards"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
