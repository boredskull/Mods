[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Advanced BBCode & Editor Manager 1.2.1[/b][/size]
[i]Your own BBCodes, and the right editor for everyone.[/i][/center]

SMF gives everybody the same editor. New members face rows of buttons they'll never use, and adding a BBCode of your own usually means editing code or finding another mod.

Advanced BBCode & Editor Manager puts it all on a few admin pages. Make your own BBCodes, arrange the toolbar by dragging buttons around, and choose which formatting each group can use in each board.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]15 ready-made BBCodes[/b]: alert, info, warning and success boxes, moderator notes, banners, spoilers, panels, progress bars, badges, columns, media cards and more[/li]
[li][b]Make your own[/b]: start from a design or write your own HTML, add options, and see a live preview[/li]
[li][b]Toolbar buttons[/b]: give each BBCode its own icon, tooltip and keyboard shortcut[/li]
[li][b]Drag-and-drop toolbars[/b]: build as many as you like, and try one yourself before anyone else sees it[/li]
[li][b]The right editor for everyone[/b]: choose who gets each toolbar by group, by board, and for posts, personal messages or signatures[/li]
[li][b]Enforced by your forum[/b]: typing a BBCode by hand won't get round a toolbar that doesn't allow it[/li]
[li][b]Command search[/b]: press Alt and / to find any button[/li]
[li][b]Colours[/b]: change text, background, border and title colours, for every theme or just one[/li]
[li][b]History[/b]: every change is saved, and you can go back with one click[/li]
[li][b]Import and export[/b]: copy your whole setup to another forum, icons included[/li]
[/list]

[size=4][b]🆕 New Since 1.2.0[/b][/size]
[hr]
[list]
[li]All 15 ready-made BBCodes have their own icon in Skull Composer[/li]
[li]In Skull Composer, type / to add any BBCode you can use, such as /badge[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.2.0[/b][/size]
[hr]
[list]
[li]In Skull Composer, every custom BBCode button showed "bbm_" instead of an icon[/li]
[li]Icons you'd uploaded didn't show in Skull Composer[/li]
[li]Keyboard shortcuts and the command search didn't work in Skull Composer[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager. It takes you to the library, where you can add your first BBCodes.

[b]Compatibility:[/b] SMF 2.1.x
[b]File modifications:[/b] None. It only uses hooks
[b]Requirements:[/b] PHP 7.0 or newer. For icons that aren't PNG, you'll also need PHP's GD extension

[b]Upgrading:[/b] Install it over any earlier version. Your BBCodes, toolbars, assignments and history are kept.

[b]Uninstalling:[/b] Your setup is kept unless you tick the option to remove all data. Posts that use your BBCodes will show the codes as plain text.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
Go to [b]Admin > Configuration > BBCode & Editor Manager[/b].
[list]
[li]Add BBCodes from the library, or make your own[/li]
[li]To change the toolbar, create an editor profile[/li]
[li]Add an assignment to choose who gets it. Until you do, everyone keeps SMF's normal editor plus your new buttons[/li]
[/list]

[size=4][b]🔗 Integrations[/b][/size]
[hr]
[list]
[li][b]Skull Composer[/b]: your BBCodes, icons, shortcuts, toolbars and command search all work in the composer[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]If a member uses a BBCode they aren't allowed, the code is removed when they save and their words are kept[/li]
[li]Deleting a BBCode doesn't change old posts, but they'll show it as plain text. You can bring it back from the history[/li]
[li]In Skull Composer, a BBCode of your own without an icon shows its first two letters[/li]
[/list]

[size=4][b]🧩 For Developers[/b][/size]
[hr]
Advanced BBCode & Editor Manager doesn't add hooks of its own. These are the main ones it uses:
[list]
[li][font=monospace]integrate_bbc_codes[/font]: adds your BBCodes[/li]
[li][font=monospace]integrate_bbc_buttons[/font]: builds the toolbar[/li]
[li][font=monospace]integrate_preparsecode[/font]: removes BBCodes a member isn't allowed to use[/li]
[/list]

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull/mods/tree/main/Advanced%20BBCode%20%26%20Editor%20Manager"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline/Mods/src/branch/main/Advanced%20BBCode%20%26%20Editor%20Manager"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
