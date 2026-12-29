[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]Repository Manager Pro 1.1.1[/b][/size]
[i]Paste a link, look at what it is, and install it.[/i][/center]

Repository Manager Pro installs mods and themes for SMF straight from GitHub and Codeberg. There is nothing to download, unzip or zip again. You see what a package is and what is in it first, and you can be told when there is a newer version.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]Install from a link[/b]: a folder, branch, release tag, commit or whole repository. If there are several packages behind the link, you get a list[/li]
[li][b]Look first[/b]: version, author, whether it works with your SMF, the latest changes and every file, each linked to its source[/li]
[li][b]Look through the code[/b]: points at places that run commands, hide code or contact other servers. Nothing is run[/li]
[li][b]Mods[/b]: go to SMF's own Package Manager, which tests and installs them[/li]
[li][b]Themes[/b]: are installed under their own name. An installed theme can be updated where it is, so its settings stay and so do the members who chose it[/li]
[li][b]Theme backups[/b]: one is made before every update. Put it back with one click[/li]
[li][b]Repositories[/b]: save the ones you use, and see your version next to theirs[/li]
[li][b]Updates[/b]: follow what you have installed. The admin menu shows how many updates there are, and administrators get one alert for each new version[/li]
[li][b]Trusted repositories[/b]: mark them and, if you like, allow nothing else[/li]
[li][b]History[/b]: what was installed, updated or refused, and by whom[/li]
[/list]

[size=4][b]🆕 New Since 1.1.0[/b][/size]
[hr]
[list]
[li]Look through the code now reads a mod's XML files too. Mods can keep code there that SMF runs or writes into its own files[/li]
[li]It also finds functions called under another name, code taken from a request or another site, invisible characters that disguise code, and PHP under less usual file names[/li]
[li]A warning for pull requests, as well as for single commits. Both can hold code from somebody other than the author[/li]
[li]The same warning above the list, when a whole repository is opened that way[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.1.0[/b][/size]
[hr]
[list]
[li][b]Security[/b]: package descriptions in an unusual text encoding could get past the check for XML entities. They are refused now[/li]
[li][b]Security[/b]: a theme's name is made safe before it is saved, so that it can't put HTML in SMF's list of themes[/li]
[li][b]Security[/b]: the backups folder gets an index file, so that servers do not list its contents[/li]
[li]A problem in the middle of a theme update always puts the old files back, and PHP reads the old files again straight away[/li]
[li]A daily check started by a visitor could put the name of that visitor in the history[/li]
[li]A mod's author shows by name, if the package gives one[/li]
[li]Tables on phones no longer have stray lines[/li]
[li]Calls such as $object?->system() were reported by mistake[/li]
[li]SQL, comments, file names and licence headers follow SMF's guidelines[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Main > Repository Manager Pro[/b].

[b]Compatibility:[/b] SMF 2.1.x
[b]File modifications:[/b] None. It uses hooks only
[b]Requirements:[/b] PHP 7.1 or newer with cURL, SimpleXML and Zip. The Packages and Themes folders have to be writable

[b]Upgrading:[/b] Install 1.1.1 over any version from 1.0.0. Your repositories, followed packages, history and settings are kept.

[b]Uninstalling:[/b] Uninstall through the Package Manager. Your data is kept unless you choose to remove all data. The mods and themes you installed are never touched.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
In [b]Admin > Main > Repository Manager Pro > Settings[/b]:
[list]
[li]Allow GitHub, Codeberg and themes, each on its own[/li]
[li]Allow only trusted repositories[/li]
[li]Look for updates every day, every week or only when you ask[/li]
[li]Show the number of updates in the admin menu, and alert administrators[/li]
[li]Set the largest package, and how long a saved list is used[/li]
[li]GitHub token (optional). GitHub answers 60 questions an hour, or 5,000 with a token. Make one without any extra permissions and add this to Settings.php: [font=monospace]define('RMP_GITHUB_TOKEN', 'your token');[/font][/li]
[/list]

[size=4][b]🔒 How It Stays Safe[/b][/size]
[hr]
[list]
[li]Only people who can administrate the forum can use it[/li]
[li]You get exactly the commit you looked at. Every file is checked against its Git ID, and nothing is installed if one does not match[/li]
[li]It only ever contacts GitHub and Codeberg, over HTTPS, and does not follow redirects[/li]
[li]You are warned when a package you follow comes from another repository[/li]
[li]Packages with unsafe file names, symbolic links or submodules are refused[/li]
[li]Nothing is ever installed by itself[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]A mod or theme can do anything on your forum, so only install from people you trust. Looking through the code shows you where to look. It cannot tell whether a package is safe[/li]
[li]Only public repositories work. The package's folder needs its package-info.xml or theme_info.xml. Zip files inside a repository are not used[/li]
[li]Up to 1,000 files and 50 MB for each package, without Git LFS[/li]
[li]Your own changes to a theme are replaced by an update. You see which files those are first, and the backup has them[/li]
[/list]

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
