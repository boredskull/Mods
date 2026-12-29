[center][img]https://boredskull.net/template/header.png[/img]

[size=6][b]YouTube Video Card 1.2.1[/b][/size]
[i]Give every YouTube video in your topics the full story.[/i][/center]

YouTube Video Card shows the title, channel, date, views, likes and description under each YouTube video, with YouTube comments if you want them. Members use the same YouTube button as before, and videos in older posts become cards too.

Version 1.2.1 stops a member being able to use up your YouTube API quota, and fixes several display bugs. Upgrading is recommended for everyone.

[size=4][b]✨ What It Does[/b][/size]
[hr]
[list]
[li][b]Video details[/b]: title, channel, date, views, likes and a description that folds away[/li]
[li][b]Press to play[/b]: shows a picture first, so YouTube's player only loads when someone presses play[/li]
[li][b]YouTube comments[/b]: fetched when someone presses Show comments. Off by default on new installs[/li]
[li][b]Member choices[/b]: if you allow it, members choose what they see on their own cards[/li]
[li][b]Light on your quota[/b]: videos on a page are looked up together, and the results are saved[/li]
[li][b]Light on your pages[/b]: pages without a video or an editor load nothing from the mod[/li]
[li][b]Languages[/b]: English and Finnish[/li]
[/list]

[size=4][b]🆕 New Since 1.2.0[/b][/size]
[hr]
[list]
[li]Printed topics show the video's address instead of a picture[/li]
[li]Deleting an account also deletes that member's video card preferences[/li]
[/list]

[size=4][b]🐛 Fixed Since 1.2.0[/b][/size]
[hr]
[list]
[li]On MySQL and MariaDB, posting the same video ID twice with different capitals made every view of the topic use API quota[/li]
[li]Emoji in titles, descriptions and comments turned into number codes on many MySQL and MariaDB forums[/li]
[li]Switching off the YouTube tag in the BBCode settings showed broken code in posts[/li]
[li]Links under a video lost their start time[/li]
[li]Without an API key, a title that couldn't be refreshed wasn't tried again for days[/li]
[li]Show more and Show comments had stray shadows around them[/li]
[li]Members who chose the most comments allowed didn't get more when you raised the maximum[/li]
[/list]

[size=4][b]📥 Installation[/b][/size]
[hr]
Install through the SMF Package Manager, then go to [b]Admin > Configuration > Modification Settings > YouTube Video Card[/b].

[b]Compatibility:[/b] SMF 2.1.x, with MySQL, MariaDB or PostgreSQL
[b]File modifications:[/b] None. YouTube Video Card only uses hooks
[b]Requirements:[/b] PHP 7.0 or newer, with cURL or allow_url_fopen. A free YouTube Data API key for everything except the video and its title

[b]Upgrading:[/b] Install it over 1.0.1 or any later version. Settings and members' preferences are kept. Saved video details are cleared, and fetched again as topics are viewed.

[b]Uninstalling:[/b] Settings and preferences are kept unless you tick the option to remove all data.

[size=4][b]⚙️ Configuration[/b][/size]
[hr]
[list]
[li]Create a project in the [url="https://console.cloud.google.com/"]Google Cloud Console[/url] and turn on YouTube Data API v3[/li]
[li]Create a key under [b]APIs & Services > Credentials[/b], and restrict it to YouTube Data API v3[/li]
[li]Paste the key into the mod's settings[/li]
[li]Choose what to show, and whether members can choose for themselves[/li]
[/list]

[size=4][b]🔗 Integrations[/b][/size]
[hr]
[list]
[li][b]Rich Link Previews[/b]: leaves YouTube links alone, so the two mods work side by side[/li]
[/list]

[size=4][b]💡 Good to Know[/b][/size]
[hr]
[list]
[li]If older videos still look the same, empty the cache under [b]Admin > Configuration > Server Settings > Cache[/b][/li]
[li]Your staff can't moderate comments made on YouTube[/li]
[li]Your API key stays on your server. Video details and comments are fetched by your forum, not by visitors[/li]
[li]Video pictures come from YouTube, the player from youtube-nocookie.com and commenters' pictures from Google. Those services can see visitors' IP addresses, so mention them in your privacy policy. You can turn commenters' pictures off[/li]
[li]If a video won't play, check that your site doesn't send a "no-referrer" policy[/li]
[/list]

[size=4][b]🧩 For Developers[/b][/size]
[hr]
YouTube Video Card doesn't add hooks of its own. These are the main ones it uses:
[list]
[li][font=monospace]integrate_bbc_codes[/font] and [font=monospace]integrate_pre_parsebbc[/font]: turn the YouTube tag into a card and notice the videos on a page[/li]
[li][font=monospace]integrate_sceditor_options[/font]: makes cards work in previews[/li]
[li][font=monospace]integrate_XMLhttpMain_subActions[/font]: sends details and comments to the page[/li]
[li][font=monospace]integrate_profile_areas[/font] and [font=monospace]integrate_delete_members[/font]: add members' preferences and tidy up after deleted accounts[/li]
[/list]

[size=4][b]💻 Source Code[/b][/size]
[hr]
The source code is freely available. Contributions, suggestions and improvements are always welcome.

[list]
[li][url="https://github.com/boredskull/mods/tree/main/YT%20Video%20Card"]GitHub[/url][/li]
[li][url="https://codeberg.org/BoredSkullOnline/Mods/src/branch/main/YT%20Video%20Card"]Codeberg[/url][/li]
[/list]

[hr]
[center][size=4][b]Free and open source. No premium edition.[/b][/size]

Released under the [url="https://opensource.org/license/isc-license-txt"]ISC Licence[/url].

[size=4][b][url="https://boredskull.net/"]BoredSkull.net[/url][/b][/size]

[b]Bugs and Support Requests should not be posted in this topic 💀[/b][/center]
