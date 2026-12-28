[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Board Rules 1.1.1[/b][/size]
[i]Clear rules, in one place, that people actually see.[/i][/center]

Most forums keep their rules in a pinned topic that nobody opens. When you change one, you've no way of knowing who has read it.

Board Rules gives your rules a page of their own, shows the right ones on the right boards, and tells members when something changes.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]A proper rules page[/b]: rules are grouped into categories and numbered for you, with a contents list, search, a printable version and a link to every rule[/li]
[li][b]Rules for each board[/b]: a rule can cover the whole forum or just the boards you choose. Board rules can show above the topic list, above topics and on the posting page[/li]
[li][b]Penalty badges[/b]: add an optional badge to a rule, such as "Warning" or "Ban"[/li]
[li][b]Change notices[/b]: publish an update with a short summary, show members a notice and send an alert. Fix a typo without telling anyone[/li]
[li][b]Acceptance[/b]: ask members to accept new rules before they carry on, and see how many have[/li]
[li][b]Registration[/b]: new members agree to the rules when they sign up[/li]
[li][b]Easy to manage[/b]: add, edit, reorder or switch off rules one at a time, with BBCode[/li]
[li][b]More than one language[/b]: write rules for every language or just one[/li]
[li][b]Ready to use[/b]: comes with 24 example rules in 5 categories to edit or replace[/li]
[/list]

[size=4][b]🆕 New Since 1.1.0[/b][/size]
[hr]
[list]
[li]On forums that guests can't browse, new visitors can now read the rules while they register[/li]
[li]The settings page explains what guests can still see when you hide the rules from them[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.1.0[/b][/size]
[hr]
[list]
[li]Members who had to accept both your rules and a new registration agreement or privacy policy were stuck in an endless redirect[/li]
[li]With the rules hidden from guests, the link on the registration form led to the login page instead of the rules[/li]
[li]The rules link in Who's Online was broken[/li]
[li]Uninstalling without removing the data left blank alerts behind, with errors in the log[/li]
[li]On a new install, opening Changes & Notifications and publishing the first update added errors to the log[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Configuration > Board Rules[/b].

[b]Compatibility:[/b] SMF 2.1.x
[b]File modifications:[/b] None. Board Rules only uses hooks
[b]Requirements:[/b] Nothing beyond SMF itself

[b]Upgrading:[/b] Install it over 1.0.1, 1.0.2, 1.0.3 or 1.1.0. Your rules, settings and members' acceptances are kept.

[b]Uninstalling:[/b] Your rules and settings are kept unless you tick the option to remove all data. The mod's alerts are always removed.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
[list]
[li]Edit the example rules under [b]Rules[/b] and [b]Categories[/b]. They show as soon as the mod is installed[/li]
[li]Under [b]Settings[/b], write your introduction and choose where board rules appear[/li]
[li]Choose whether new members must accept the rules, and whether existing members must accept updates[/li]
[li]When you change something important, publish it under [b]Changes & Notifications[/b][/li]
[/list]

[size=4][b]🔗 Integrations[/b][/size]
[hr]
[list]
[li][b]Community Insight[/b]: can show how many members have accepted the rules in its reports[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]New members have to agree to the rules from the start. You can turn that off in the settings[/li]
[li]Making existing members accept updates is off until you turn it on. Administrators are never blocked[/li]
[li]Nobody is told about a change until you publish it[/li]
[li]Hiding the rules from guests removes the menu button and board rules. While new members must accept the rules, guests can still open the rules page[/li]
[li]Still on 1.0.3 or older with private boards? Please update. Those versions showed a private board's name and rules on its error page[/li]
[/list]

[size=4][b]🧩 For Developers[/b][/size]
[hr]
Board Rules doesn't add hooks of its own. These are the SMF hooks it uses:
[list]
[li][font=monospace]integrate_actions[/font]: adds the rules page, and the tick box on the registration form[/li]
[li][font=monospace]integrate_load_theme[/font]: shows the notice and board rules, and asks members to accept updates[/li]
[li][font=monospace]integrate_menu_buttons[/font]: adds the Rules button[/li]
[li][font=monospace]integrate_admin_areas[/font]: adds the admin pages[/li]
[li][font=monospace]integrate_alert_types[/font] and [font=monospace]integrate_fetch_alerts[/font]: add the "rules updated" alert and its text[/li]
[li][font=monospace]integrate_delete_members[/font]: removes a deleted member's acceptance record[/li]
[li][font=monospace]integrate_credits[/font]: adds the mod to the credits page[/li]
[/list]

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull/mods/tree/main/Board%20Rules"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline/Mods/src/branch/main/Board%20Rules"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
