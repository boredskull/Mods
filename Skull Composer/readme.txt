[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Skull Composer 1.1.9[/b][/size]
[i]A modern composer for SMF 2.1.[/i][/center]

Skull Composer replaces SMF's editor with a faster, tidier one. You write in BBCode with a live preview, so nothing gets lost switching between two editing modes.

Posts are always saved as plain BBCode. If you ever remove the mod, every post still displays as it should.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]Live preview[/b]: in its own tab or side by side, exactly as the post will look[/li]
[li][b]Matches your theme[/b]: it takes its border, background, font and colours from the theme[/li]
[li][b]Markdown shortcuts[/b]: type **bold**, # headings, > quotes or - lists and they become BBCode[/li]
[li][b]Slash commands[/b]: type / at the start of a line for quotes, tables, polls, images and more[/li]
[li][b]Paste or drop images[/b]: they upload through SMF's own attachments[/li]
[li][b]Docked reply box[/b]: stays open while you scroll through the topic[/li]
[li][b]Quoting[/b]: select text to quote it, or quote several posts across pages at once[/li]
[li][b]Autosave[/b]: your text is saved in your browser as you type, with a restore prompt after a crash[/li]
[li][b]New reply notices[/b]: see when somebody posts while you are writing[/li]
[li][b]Mentions, smileys and emoji[/b]: suggestions and pickers built in[/li]
[li][b]Edit history[/b]: see what changed in a post, with one-click restore for moderators[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.1.8[/b][/size]
[hr]
[list]
[li]Long button names in the More icons menu overlapped the buttons around them[/li]
[li]The More icons menu is wider. Names can use two lines, and the full name shows when you point at it[/li]
[li]Text icons in that menu no longer run into the button names[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Configuration > Skull Composer[/b].

[b]Compatibility:[/b] SMF 2.1.x
[b]File modifications:[/b] None. Skull Composer only uses hooks
[b]Requirements:[/b] A modern browser

[b]Upgrading:[/b] Install it over any earlier version. Your settings and edit history are kept.

[b]Uninstalling:[/b] SMF's own editor comes back. Your settings and edit history are kept unless you tick the option to remove all data.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
Under [b]Rollout[/b], choose where the composer is used:
[list]
[li]New topics, replies and quick reply (on by default)[/li]
[li]Quick edit and personal messages (on by default)[/li]
[li]TinyPortal articles, blocks and download descriptions (on by default, shown when TinyPortal is installed)[/li]
[li]Signatures, calendar, newsletters and every other editor (off by default)[/li]
[li]Boards that keep the classic editor[/li]
[li]Whether members can switch back to the classic editor[/li]
[/list]

[size=4][b]🔗 Integrations[/b][/size]
[hr]
[list]
[li][b]Advanced BBCode & Editor Manager[/b]: your own BBCodes and toolbars appear in the composer. Use 1.2.1 or newer for their icons[/li]
[li][b]Mentions Expanded[/b]: @everyone, @here and groups appear in the @mention list[/li]
[li][b]TinyPortal[/b]: works in BBC articles, BBC blocks and download descriptions[/li]
[li][b]Other mods[/b]: buttons they add to SMF's editor appear on the toolbar[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]Edit history starts from the day you install it[/li]
[li]The classic editor uses the included SCEditor 3.2.3 if your SMF has an older one. You can turn this off[/li]
[li]Ctrl+Z undoes a Markdown shortcut[/li]
[li]Ctrl+Enter posts, and Ctrl+Shift+P shows the preview[/li]
[/list]

[size=4][b]🧩 For Developers[/b][/size]
[hr]
[list]
[li][font=monospace]integrate_skc_commands[/font]: add slash commands[/li]
[li][font=monospace]integrate_skc_mentions[/font]: add entries to the @mention list[/li]
[li][font=monospace]integrate_skc_mention_search[/font]: change the @mention results[/li]
[li][font=monospace]integrate_skc_config[/font]: change any composer setting for the current page[/li]
[li][font=monospace]$context['skc_disable'] = true[/font]: keep SMF's own editor on a page[/li]
[li][font=monospace]SkullComposer.registerCommand()[/font], [font=monospace]registerAction()[/font], [font=monospace]insert()[/font] and [font=monospace]get()[/font]: work with the composer from JavaScript[/li]
[li][font=monospace]skc:ready[/font] and [font=monospace]skc:preview[/font]: events sent by the textarea[/li]
[/list]

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull/mods/tree/main/Skull%20Composer"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline/Mods/src/branch/main/Skull%20Composer"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
