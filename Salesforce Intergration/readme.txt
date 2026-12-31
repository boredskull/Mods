[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Salesforce Integration 0.8.0[/b][/size]
[i]Your forum and Salesforce, both ways[/i][/center]

Salesforce Integration links your forum to a Salesforce org. This is a development version, so try it on a test forum.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]Secure connection[/b]: uses a Salesforce external client app, with the secret stored encrypted.[/li]
[li][b]Members[/b]: sends them as contacts or leads, links people who are in Salesforce already, and keeps their details up to date.[/li]
[li][b]Field mapping[/b]: choose which profile details go in which Salesforce fields, custom ones included.[/li]
[li][b]Support cases[/b]: turns topics into cases, by board or with a button, and adds replies as comments.[/li]
[li][b]Leads[/b]: turns forms made with Topic Forms into leads.[/li]
[li][b]Updates back[/b]: brings case statuses and public comments back to the topic.[/li]
[li][b]Profiles and groups[/b]: shows chosen Salesforce details on profiles, and gives out membergroups by account.[/li]
[li][b]Background queue[/b]: sends everything from a scheduled task and tries again if Salesforce is busy.[/li]
[li][b]Log and limits[/b]: records what was sent and what went wrong, and stops before using up your allowance.[/li]
[li][b]Its own permission[/b]: let a trusted group manage it without making them full admins.[/li]
[/list]

[size=4][b]🆕 New Since 0.7.0[/b][/size]
[hr]
[list]
[li]Case statuses come back to the forum, and can lock the topic or post a reply.[/li]
[li]Public case comments can be posted as replies.[/li]
[li]Added Salesforce details on member profiles, with their own permission.[/li]
[li]Added membergroups given out by Salesforce account.[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Salesforce > Salesforce Integration[/b].

[b]Compatibility:[/b] SMF 2.1
[b]File modifications:[/b] None, it only uses hooks
[b]Requirements:[/b] PHP 7.2 or later with cURL and OpenSSL, an https:// forum address, and a Salesforce edition with API access

[b]Upgrading:[/b] Install over any earlier version. Your settings are kept.

[b]Uninstalling:[/b] Uninstall through the Package Manager. Your settings and links are kept unless you tick the box to remove all data. Nothing is deleted from Salesforce.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
[list]
[li]Go to Admin > Salesforce > Connection and follow the steps there to make the app in Salesforce.[/li]
[li]Try it with a sandbox or a Developer Edition org first.[/li]
[li]Switch it on in the settings.[/li]
[li]Choose whether members are sent as contacts or leads.[/li]
[li]Press Queue everyone on the Members page to send the members you already have.[/li]
[li]Choose the boards whose topics become cases, and the forms that make leads.[/li]
[li]Give out the "See Salesforce details on profiles" permission if you want profiles to show them.[/li]
[/list]

[size=4][b]🔗 Integrations[/b][/size]
[hr]
[list]
[li][b]Topic Forms[/b]: forms become leads.[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]Members are matched by email address. If several records share one, the oldest is used.[/li]
[li]Someone deleted in Salesforce stays deleted. The forum won't make them again.[/li]
[li]Changing the My Domain address to another org forgets what was linked in the old one.[/li]
[li]It works through SMF scheduled tasks, so a very quiet forum may need a real cron job.[/li]
[li]Updates come back when the forum checks: every 15 minutes for cases unless you change it, and hourly for profiles and groups.[/li]
[li]Only use membergroups by account if your forum checks email addresses.[/li]
[li]Your Salesforce edition has to include API access.[/li]
[li]This is an independent mod. It isn't made or endorsed by Salesforce.[/li]
[/list]

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
