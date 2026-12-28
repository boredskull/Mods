[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Mentions Expanded 1.3.0[/b][/size]
[i]Reach everyone, whoever's online or a whole group, with one mention.[/i][/center]

SMF lets you mention one member at a time. Mentions Expanded adds three more: everyone who can see the board, whoever is online right now, or a whole membergroup.

People get SMF's normal "mentioned you" alert, and you decide who can use each mention and where.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]@everyone[/b]: notifies every activated member who can see the board[/li]
[li][b]@here[/b]: notifies members who are online when you post. You choose how recent counts as online[/li]
[li][b]@groupname[/b]: notifies a membergroup, such as @Global Moderator. You choose which groups can be mentioned[/li]
[li][b]Suggestions as you type[/b]: type @ and the first letter to see the mentions you can use, along with matching members[/li]
[li][b]One alert per post[/b]: nobody is told twice, even if they're in several groups or mentioned by name as well[/li]
[li][b]Respects your members[/b]: it follows their mention alert settings and skips anyone who ignores the poster[/li]
[li][b]Permissions for each board[/b]: choose who can use @everyone, @here and group mentions[/li]
[li][b]Highlighting[/b]: these mentions stand out in posts. You can turn this off[/li]
[li][b]Works in the background[/b]: alerts go out in batches, so mentioning everyone on a big forum doesn't slow down posting[/li]
[/list]

[size=4][b]🆕 New Since 1.2.1[/b][/size]
[hr]
[list]
[li]@everyone, @here and groups now appear in SMF's own suggestion list, in new posts, edits and quick reply[/li]
[li]Each one says who it will notify, and members only see the ones they can use in that board[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.2.1[/b][/size]
[hr]
[list]
[li]Uninstalling with the option to remove all data left the mod's settings and board permissions behind[/li]
[li]A leftover testing note is gone from the readme[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Configuration > Modification Settings > Mentions Expanded[/b].

[b]Compatibility:[/b] SMF 2.1.x
[b]File modifications:[/b] None. Mentions Expanded only uses hooks
[b]Requirements:[/b] SMF's own mentions need to be switched on

[b]Upgrading:[/b] Install it over any earlier version. Your settings, permissions and history are kept, and old mentions aren't sent again.

[b]Uninstalling:[/b] Your settings and permissions are kept unless you tick the option to remove all data. Members can still read the alerts they've already had.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
[list]
[li]Check that mentions are switched on under [b]Admin > Configuration > Features and Options[/b][/li]
[li]In the settings, choose which mentions to allow and tick the groups that can be mentioned[/li]
[li]Give [b]Use @everyone[/b], [b]Use @here[/b] and [b]Use @groupname[/b] to the groups you trust. They're board permissions, and only administrators have them to begin with[/li]
[/list]

[size=4][b]🔗 Integrations[/b][/size]
[hr]
[list]
[li][b]Skull Composer[/b]: the same suggestions appear in its @mention list[/li]
[li][b]Achievements and Badges[/b]: members can earn badges for being mentioned[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]Mentions inside quotes, code and nobbc don't notify anyone[/li]
[li]Editing a post only notifies the mentions you've just added[/li]
[li]Posts waiting for approval don't notify anyone[/li]
[li]Post count groups can't be mentioned[/li]
[li]Emails are off by default. Think twice before turning them on for a big forum[/li]
[/list]

[size=4][b]🧩 For Developers[/b][/size]
[hr]
Mentions Expanded doesn't add hooks of its own. These are the main ones it uses:
[list]
[li][font=monospace]integrate_after_create_post[/font] and [font=monospace]integrate_modify_post[/font]: find the mentions and queue the alerts[/li]
[li][font=monospace]integrate_post_end[/font] and [font=monospace]integrate_display_buttons[/font]: add the suggestions to the editor and quick reply[/li]
[li][font=monospace]integrate_post_parsebbc[/font]: highlights the mentions in posts[/li]
[li][font=monospace]integrate_fetch_alerts[/font]: gives the alerts SMF's "mentioned you" text[/li]
[li][font=monospace]integrate_load_permissions[/font]: adds the board permissions[/li]
[li][font=monospace]integrate_skc_mentions[/font]: adds the suggestions to Skull Composer[/li]
[/list]

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull/mods/tree/main/Mentions%20Expanded"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline/Mods/src/branch/main/Mentions%20Expanded"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
