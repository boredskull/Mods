[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Salesforce Integration 0.1.0[/b][/size]
[i]The groundwork for linking your forum to Salesforce[/i][/center]

This is an early development version. It adds the admin pages, the permission and a server check. It doesn't connect to Salesforce yet.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]Overview page[/b]: shows whether the integration is on, and whether your server has what it needs.[/li]
[li][b]Its own permission[/b]: let a trusted group manage it without making them full admins.[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Salesforce > Salesforce Integration[/b].

[b]Compatibility:[/b] SMF 2.1
[b]File modifications:[/b] None, it only uses hooks
[b]Requirements:[/b] PHP 7.0 or later with cURL and OpenSSL, and an https:// forum address

[b]Uninstalling:[/b] Uninstall through the Package Manager. Your settings are kept unless you tick the box to remove all data.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
[list]
[li]Check that everything under Server check says Ready.[/li]
[li]To let another group manage it, give them "Manage Salesforce Integration" in their permissions. Only a full admin can do this.[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]Nothing is sent to or received from Salesforce in this version, even when it's switched on.[/li]
[li]This is an independent mod. It isn't made or endorsed by Salesforce.[/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size][/center]
