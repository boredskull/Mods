[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Salesforce Integration 0.3.0[/b][/size]
[i]A connection that looks after itself[/i][/center]

Salesforce Integration links your forum to a Salesforce org. This is a development version, so try it on a test forum.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]Secure connection[/b]: uses a Salesforce external client app, with the secret stored encrypted.[/li]
[li][b]Log and limits[/b]: records what was sent and what went wrong, and stops before using up your allowance.[/li]
[li][b]Its own permission[/b]: let a trusted group manage it without making them full admins.[/li]
[/list]

[size=4][b]🆕 New Since 0.2.0[/b][/size]
[hr]
[list]
[li]Added the API client. It signs in again by itself when a token runs out.[/li]
[li]Added limits on daily calls, and on how much of the org's allowance can be used.[/li]
[li]Added a log of connections, errors and pauses, kept for 30 days.[/li]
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
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]Nothing is sent to Salesforce in this version apart from the connection test.[/li]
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
