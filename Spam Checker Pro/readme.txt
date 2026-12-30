[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Spam Checker Pro 1.1.1[/b][/size]
[i]Asks several spam services at once. You decide what happens.[/i][/center]

Spam Checker Pro checks sign-ups and what new members write with several spam services at the same time. It adds their answers up to one score, and holds what looks like spam for your staff. Stop Forum Spam and the built-in checks work straight away, without a key.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]One score[/b]: from 0 to 100%. You choose from which score something is held or refused, and how much each service counts[/li]
[li][b]Sign-ups[/b]: suspicious accounts wait for approval, or are refused[/li]
[li][b]First posts[/b]: are held before anybody else sees them. Later edits of those posts are checked too[/li]
[li][b]Messages and profiles[/b]: private messages, signatures and websites of new members. They are refused if they look like spam[/li]
[li][b]Built-in checks[/b]: things staff marked as spam before, throwaway email addresses, many sign-ups from one IP address, links, words you do not want, and a hidden trap for scripts on the sign-up form[/li]
[li][b]Reasons[/b]: staff see why something got its score, and allow or delete it with one button, one at a time or many at once[/li]
[li][b]Results for each service[/b]: how often it was asked, what it found and how often staff disagreed[/li]
[li][b]Allow and block lists[/b]: email addresses, domains, IP addresses and names[/li]
[li][b]Check and scan[/b]: look somebody up by hand, or scan the members you already have[/li]
[li][b]Keeps going[/b]: if a service does not answer, people get in as usual, and a failing service gets a rest[/li]
[/list]

[size=4][b]🔎 Who It Asks[/b][/size]
[hr]
[list]
[li][b]Stop Forum Spam[/b]: free. Only reporting needs a key[/li]
[li][b]CleanTalk[/b]: paid, needs a key[/li]
[li][b]Akismet[/b]: free for personal sites, needs a key[/li]
[li][b]AbuseIPDB[/b]: has a free plan, needs a key[/li]
[li][b]Project Honey Pot[/b]: free, needs a key. IPv4 only[/li]
[/list]

[size=4][b]🆕 New Since 1.1.0[/b][/size]
[hr]
[list]
[li]A post that is edited while it waits shows its new text to staff[/li]
[li]The questions before deleting now say that a topic goes together with its replies[/li]
[li]Plain words instead of codes when a service or its key does not work[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.1.0[/b][/size]
[hr]
[list]
[li]New members could not report a spam message to the administrators, because the report quotes the spam[/li]
[li][b]Privacy[/b]: a refused private message left a fingerprint of its text in the log. The text itself was never logged[/li]
[li]Links in the subject, and links that start with // instead of https://, were not counted[/li]
[li]An edit of only the subject was not checked[/li]
[li]Invisible characters inside a word hid it from your list of words[/li]
[li]IPv6 addresses on your lists are recognised however they are written[/li]
[li]The Waiting page is lighter on large forums[/li]
[li]SQL, comments, file names and licence headers follow SMF's guidelines[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Configuration > Spam Checker Pro[/b].

[b]Compatibility:[/b] SMF 2.1.x
[b]File modifications:[/b] None. It uses hooks only
[b]Requirements:[/b] PHP 7.4 or newer with cURL. OpenSSL is needed to store keys. MySQL, MariaDB or PostgreSQL

Installing also turns on SMF's own post moderation, because SMF cannot hide a waiting post without it. Nobody's permissions change.

[b]Upgrading:[/b] Install 1.1.1 over 1.0.0 or 1.1.0. Your settings, keys, lists and log are kept.

[b]Uninstalling:[/b] Allow or delete what is waiting first. Otherwise you will find it in SMF's own approval pages. Your settings, lists and log are kept unless you choose to remove all data.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
[list]
[li][b]Services[/b]: switch them on, add keys and test each one. Set how much each one counts[/li]
[li][b]Settings[/b]: the scores for holding and refusing, what is checked, after how many posts a member is no longer checked, unwanted words, extra throwaway domains and how long the log is kept[/li]
[li][b]Scan members[/b]: looks for spammers among the accounts you already have. Nothing is deleted by itself[/li]
[li][b]Permissions[/b]: [i]Handle spam[/i] for staff, and [i]Post without spam checks[/i] for groups you trust[/li]
[/list]

What is held waits in [b]Moderation Center > Spam Checker Pro[/b].

[size=4][b]🔒 Privacy[/b][/size]
[hr]
[list]
[li]The Services page says exactly what each service is sent, and has a text for your privacy policy that names only the services you use[/li]
[li]The text of private messages is only checked on your forum. It is never sent to a service or logged[/li]
[li]Keys are stored encrypted[/li]
[li]The log holds email and IP addresses, and is cleared after 30 days unless you change that. Things marked as spam are kept for at least 180 days[/li]
[li]Nothing is reported to a service unless you turn that on[/li]
[/list]

[size=4][b]🔗 Integrations[/b][/size]
[hr]
All of these are optional.
[list]
[li][b]Trust Levels[/b]: stop checking members from a level you choose[/li]
[li][b]AI Assistant[/b]: reads a post when the other services aren't sure[/li]
[li][b]Blogs Pro and Skull Classifieds[/b]: comments and ads by new members are checked too[/li]
[li][b]Anonymous Posting[/b]: anonymous posts only get the built-in text checks. Nothing about the author is sent or logged[/li]
[li][b]Sign-in & Passkeys[/b]: accounts made with a social login are checked as well[/li]
[li][b]Automation Rules[/b]: triggers for held and confirmed spam[/li]
[li][b]API & Webhooks[/b]: tell Discord, Slack or your site about spam, and let other apps check somebody[/li]
[li][b]Community Insights[/b]: spam numbers[/li]
[li][b]Skull Portal[/b]: a block for staff with what is waiting[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]No check is always right. Keep the score for refusing high, and let your staff look at the rest[/li]
[li]Moderators are never checked[/li]
[li]If your forum is behind a proxy such as Cloudflare, set that up in SMF first. Otherwise everybody seems to have the proxy's IP address[/li]
[/list]

[size=4][b]🧩 For Developers[/b][/size]
[hr]
[code]SpamCheckerPro::core();
$result = SpamCheckerCore::check(array('kind' => 'api', 'ip' => $ip, 'email' => $email, 'name' => $name, 'text' => $text));[/code]
$result['score'] is 0 to 100. The hooks integrate_scp_held, integrate_scp_blocked and integrate_scp_confirmed run with one array.

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull/mods"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline/Mods"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
