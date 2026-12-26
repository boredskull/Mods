[size=4][b]Codeberg Integration[/b][/size] 1.0.0 by [url=https://boredskull.net]BoredSkull[/url]

Shows releases, issues and pull requests from [b]Codeberg[/b] on your forum, and posts updates to a board. It also works with any other public [b]Forgejo[/b] or [b]Gitea[/b] server.

[b]What it does[/b]
[list]
[li]A page for each repository with its latest release and downloads, open issues and open pull requests.[/li]
[li]Links to your repositories above your boards and topics.[/li]
[li]Posts new releases, issues and pull requests to a board you choose. Each gets one topic, and closing, merging or reopening is added as a reply.[/li]
[li]Posts new commits, with one topic for each branch.[/li]
[li]Signed webhooks, so updates arrive straight away. They're optional.[/li]
[/list]

[b]Setting it up[/b]
[list]
[li]Go to Admin > Configuration > Modification Settings > Codeberg Integration.[/li]
[li]List your repositories, one on each line. Use owner/repository for Codeberg, or the full address for another server.[/li]
[li]Switch it on and save, then press Check now.[/li]
[li]If you want updates posted, choose a board.[/li]
[li]If you want the webhook, copy the Target URL and Secret into the repository's Settings > Webhooks page.[/li]
[/list]

[b]Good to know[/b]
[list]
[li]Only public repositories work. No account or access token is needed.[/li]
[li]Visitors never wait for Codeberg. Pages show a saved copy, which a scheduled task updates.[/li]
[li]The task makes up to six requests every ten minutes. If a server asks the forum to slow down, it does.[/li]
[li]The server needs an https:// address.[/li]
[li]Nothing is downloaded or installed from a repository.[/li]
[li]Uninstalling keeps your settings unless you tick the box to remove all data. Topics it posted always stay.[/li]
[/list]

[b]For other mods[/b]
[list]
[li]integrate_bscb_event($repository, $event, $action, $payload) runs for each verified webhook delivery. Treat the payload as untrusted.[/li]
[li]bscb_fetch($repository, $resource), in Codeberg-Lib.php, returns the saved 'release', 'issues' or 'pulls'.[/li]
[/list]

Requires SMF 2.1 and PHP 7.0 or later. Works on MySQL, MariaDB and PostgreSQL. ISC licence.
