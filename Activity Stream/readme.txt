[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Activity Stream 1.2.1[/b][/size]
[i]Everything happening on your forum, in one place.[/i][/center]

On a busy forum it's easy to miss things. Unread posts tells you which topics have moved on, but not who's been posting, what people liked or who just joined.

Activity Stream brings it all together in one timeline. Members can follow the people they're interested in and build streams of their own.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]One timeline[/b]: new topics, replies, likes and new members, grouped by day with a short preview of each post[/li]
[li][b]Ready-made streams[/b]: All activity, Following, Popular and My activity[/li]
[li][b]Make your own[/b]: choose the kinds of activity, whose it is, which boards and how far back to go. Each stream gets its own tab[/li]
[li][b]Follow people[/b]: a Follow button on each member's Activity page, with follower and following counts[/li]
[li][b]People I follow[/b]: add people by name, see who follows you and follow them back[/li]
[li][b]Private stays private[/b]: activity only shows to people who can see the board it happened in. Posts waiting for approval and the recycle bin are never shown[/li]
[li][b]Respects your members[/b]: boards and members on someone's ignore list are hidden from them, and your word censor applies[/li]
[li][b]Light on your server[/b]: it starts with the newest posts and stops when the page is full. Only a small part of the mod loads on ordinary pages[/li]
[/list]

[size=4][b]🆕 New Since 1.2.0[/b][/size]
[hr]
[list]
[li]The licence shows in the Package Manager when you upgrade, as well as when you install[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.2.0[/b][/size]
[hr]
[list]
[li][b]Privacy[/b]: guests and members who aren't allowed to view profiles could still see a member's activity and follower counts from any profile link[/li]
[li]Tidied the code to follow SMF's coding guidelines[/li]
[/list]

If you stop guests from viewing profiles, please update soon.

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Configuration > Modification Settings > Activity Stream[/b].

[b]Compatibility:[/b] SMF 2.1.x
[b]File modifications:[/b] None. Activity Stream only uses hooks
[b]Requirements:[/b] PHP 7.1 or newer, the same as SMF 2.1. Tested on PHP 8.3

[b]Upgrading:[/b] Install it over any earlier version. Follows, streams, permissions and settings are kept.

[b]Uninstalling:[/b] Follows, streams and settings are kept unless you tick the option to remove all data.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
[list]
[li]Turn topics, replies, likes or new members on or off, and leave out any boards you like[/li]
[li]Choose how many items show on a page, and how many days Popular covers[/li]
[li]Limit how many streams each member can make, or turn them off[/li]
[li]Rename the menu button, or hide it[/li]
[li]Under [b]Permissions[/b], choose which groups can view the activity stream, and which can follow members and build streams[/li]
[/list]

[size=4][b]🔗 Integrations[/b][/size]
[hr]
[list]
[li][b]Enhanced Reactions[/b]: adds reactions to the timeline. Needs version 1.1.1 or newer[/li]
[li][b]Board Downloads[/b]: adds new downloads to the timeline[/li]
[li][b]Community Digest[/b]: can use the people a member follows in their digest[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]Guests can view the activity stream to begin with. You can change that in the permissions[/li]
[li]Someone needs permission to view profiles as well as the activity stream to see another member's Activity page[/li]
[li]It uses what SMF already stores, so your members aren't tracked any more than they were before[/li]
[li]An index is added to SMF's likes table to find the latest ones quickly. It's removed when you uninstall[/li]
[/list]

[size=4][b]🧩 For Developers[/b][/size]
[hr]
[list]
[li][font=monospace]integrate_activity_stream_types (&$types)[/font]: add your own kind of activity, as key => label[/li]
[li][font=monospace]integrate_activity_stream_fetch (&$items, $config, $before, $limit)[/font]: add items older than $before, newest first, up to $limit. Each one needs type, time, key, actor and html, and can have a snippet and url[/li]
[/list]

The classes are now in files of their own, such as Class-ActivityStream.php. [font=monospace]ActivityStream.php[/font] is still there and loads the main class, so mods that look for it keep working.

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull/mods/tree/main/Activity%20Stream"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline/Mods/src/branch/main/Activity%20Stream"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
