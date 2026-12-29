[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Profile Wall 1.2.1[/b][/size]
[i]A place on every profile to say hello.[/i][/center]

Profile Wall adds a Wall tab to every member's profile, where members can leave comments, reply and like. It uses SMF's own editor, alerts and permissions.

Version 1.2.1 closes several ways around comment approval and the ignore list, and fixes a handful of bugs. Upgrading is recommended for everyone.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]Comments and replies[/b]: written in the full SMF editor, with BBCode and smileys[/li]
[li][b]Likes[/b]: like a comment without reloading the page[/li]
[li][b]Alerts[/b]: for new comments, replies and likes. Each member can turn them off[/li]
[li][b]Wall privacy[/b]: each member can open their wall to everyone, to buddies only, or to nobody[/li]
[li][b]Owner approval[/b]: members can choose to approve comments before they appear on their wall[/li]
[li][b]Moderation[/b]: an approval queue and a reports page for your moderators[/li]
[li][b]Featured comment[/b]: keep one comment at the top of the wall[/li]
[li][b]Profile summary[/b]: shows the latest wall comments[/li]
[li][b]Limits[/b]: flood control, a maximum length and an optional time limit on editing[/li]
[/list]

[size=4][b]🆕 New Since 1.2.0[/b][/size]
[hr]
[list]
[li]The approval queue and reports are now in the Moderation Center, so moderators can use them. Before, only administrators could open them[/li]
[li]Comments held for a moderator are marked "Awaiting a moderator"[/li]
[li]Uninstalling with the option to remove all data now also removes the mod's settings, permissions and alerts[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.2.0[/b][/size]
[hr]
[list]
[li]Members who had been ignored or shut out of a wall could still edit their old comments on it[/li]
[li]Members could still get wall alerts from people they ignore[/li]
[li]Members who need approval could post on their own wall without it[/li]
[li]Wall owners could approve comments that were waiting for a moderator[/li]
[li]An approved comment could be edited without being approved again[/li]
[li]Members whose posts are moderated because of warnings could still post on walls unapproved[/li]
[li]Muted members could still like comments[/li]
[li]Liking and unliking a comment repeatedly sent an alert each time[/li]
[li]Saving the notifications page turned wall alerts off[/li]
[li]Comments containing only a video were refused as empty[/li]
[li]Approving comments failed on PostgreSQL[/li]
[li]Deleting a comment left its alerts behind[/li]
[li]Reports from deleted members showed no name[/li]
[li]Some malformed links caused an error page[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Configuration > Profile Wall[/b].

[b]Compatibility:[/b] SMF 2.1.x, with MySQL, MariaDB or PostgreSQL
[b]File modifications:[/b] None. Profile Wall only uses hooks
[b]Requirements:[/b] None

[b]Upgrading:[/b] Install it over any earlier version. Comments, likes, settings and permissions are kept.

[b]Uninstalling:[/b] Everything is kept unless you tick the option to remove all data.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
[list]
[li]Choose your limits and features under [b]Admin > Configuration > Profile Wall[/b][/li]
[li]Choose who can view, post and moderate under [b]Admin > Members > Permissions[/b][/li]
[li]To check a group's comments first, take away [b]Post wall comments without approval[/b][/li]
[li]Moderators will find the queue and reports under [b]Moderate > Profile Wall[/b][/li]
[/list]

[size=4][b]🔗 Integrations[/b][/size]
[hr]
[list]
[li][b]Community Digest[/b]: can include wall comments in its roundups[/li]
[li][b]Community Insights[/b]: includes wall activity in its reports[/li]
[li][b]Achievements and Badges[/b]: members can earn badges for wall comments[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]On new installs, guests can't view walls until you allow it. Upgrades keep the permissions you already have[/li]
[li]If you upgraded and don't want guests to see walls, take [b]View profile walls[/b] away from Guests[/li]
[li]Anyone who saved their notifications page on an earlier version may need to turn wall alerts back on[/li]
[li]IP addresses are no longer saved with comments, and upgrading deletes the ones already saved. The mod never used them[/li]
[li]A group that moderates walls also needs access to the Moderation Center to see the queue and reports[/li]
[li]When an account is deleted, its wall goes too. Comments it left on other walls stay as guest comments[/li]
[/list]

[size=4][b]🧩 For Developers[/b][/size]
[hr]
Profile Wall doesn't add hooks of its own. These are the main ones it uses:
[list]
[li][font=monospace]integrate_profile_areas[/font]: adds the Wall tab and the summary preview[/li]
[li][font=monospace]integrate_admin_areas[/font] and [font=monospace]integrate_moderate_areas[/font]: add the settings, queue and reports[/li]
[li][font=monospace]integrate_alert_types[/font] and [font=monospace]integrate_fetch_alerts[/font]: add the wall alerts[/li]
[li][font=monospace]integrate_post_ban_permissions[/font] and [font=monospace]integrate_warn_permissions[/font]: apply bans and warnings to walls[/li]
[li][font=monospace]integrate_delete_members[/font]: tidies up after deleted accounts[/li]
[/list]

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull/mods/tree/main/Profile%20Wall"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline/Mods/src/branch/main/Profile%20Wall"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
