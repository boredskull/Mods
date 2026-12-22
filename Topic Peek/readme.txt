[size=14pt][b]Topic Peek[/b][/size] 1.1.0 by [url=https://boredskull.net]BoredSkull[/url]

Topic Peek adds a [b]Peek[/b] button to every topic in a board. It opens the first post in a side sheet, so members can read it without leaving the board, then move on to the next topic or open the full one.

[b]Features[/b]
[list]
[li]A Peek button on each topic, shown on hover and focus, or all the time (always shown on touch screens)[/li]
[li]A side sheet with the subject, board, reply and view counts, the poster's avatar, group and post time, the post itself and its attachments[/li]
[li]Tabs for the first post, your [i]first unread[/i] post and the [i]latest reply[/i], with links to open the topic at any of them[/li]
[li]Reply and [i]Mark as read[/i] buttons[/li]
[li]Shows a post's likes, and says when a topic has a poll[/li]
[li]Previous and next buttons (or the arrow keys, or [ and ]) to work down the topic list without closing the sheet[/li]
[li]The sheet can open from the right, from the left or in the centre, and fills the screen on phones[/li]
[li]Works on the Unread posts and Unread replies lists too, if you want it there[/li]
[li]Core checks for: board access, unapproved topics and posts, attachment permission, ignored members and word censoring (third-party access restrictions require integration)[/li]
[li]Peeking doesn't count as a view, doesn't mark the topic read unless you press Mark as read, and doesn't change where a member shows in Who's Online[/li]
[li]Members can turn it off in Profile > Look and Layout[/li]
[li]Hook based, with no edits to SMF's files or to any theme[/li]
[/list]

[b]Settings[/b]
Admin > Configuration > Modification Settings > Topic Peek
[list]
[li]Turn Topic Peek on or off, and allow or block guests[/li]
[li]When the Peek button shows, and where the sheet opens[/li]
[li]Whether members start at the first post or at their first unread one[/li]
[li]The Latest reply tab, the Reply and Mark as read buttons, the attachment list and the Unread lists[/li]
[li]Boards that should not have Topic Peek[/li]
[/list]

[b]Themes[/b]
Topic Peek uses the active theme's native windowbg, cat_bar, catbg, roundframe, button and active classes. Its layout CSS does not impose a light colour palette, so dark and custom themes can style it through their existing rules. Theme authors can still set --topicpeek-bg, --topicpeek-fg, --topicpeek-soft, --topicpeek-line, --topicpeek-muted, --topicpeek-accent, --topicpeek-width, --topicpeek-radius, --topicpeek-backdrop and --topicpeek-shadow in their own CSS if desired. Button and heading colours come from the theme's native classes.
A theme can copy TopicPeek.template.php into its own folder. When upgrading, copy the 1.1.0 template again to get the new tab and buttons. An older copy keeps working without them.
Themes that already have their own topic peek, such as BoredSkull's Lattice, keep theirs, and Topic Peek stays out of the way.

[b]Requirements[/b]
SMF 2.1.x, on MySQL, MariaDB or PostgreSQL. The sheet uses the browser's built-in dialog, which every current browser supports.

[b]Licence[/b]
ISC. See license.txt.

[b]For developers[/b]
[list]
[li]integrate_topicpeek_access($topicId, $boardId, &$access) lets another mod refuse a peek. It covers Mark as read too.[/li]
[li]The page fires a topicpeek:loaded event on document each time a post is shown. event.detail has body (the element), topic and msg.[/li]
[li]Sources/TopicPeek.php holds only what every page needs. TopicPeekView.php builds the preview and TopicPeekAdmin.php has the settings.[/li]
[/list]

[b]1.1.0 changelog[/b]
[list]
[li]Added a First unread tab, and a setting to start there.[/li]
[li]Added Reply and Mark as read buttons. Replies that arrive while you are reading stay unread.[/li]
[li]Added likes and a note on topics with a poll.[/li]
[li]Added the topicpeek:loaded event.[/li]
[li]Faster: 5 KB of code on every page instead of 17 KB, 3 to 4 fewer queries for each peek, and long topics are no longer read from end to end to find the latest reply.[/li]
[li]Faster: going back to a topic you have just peeked at needs no new request, and holding an arrow key only loads the topic you stop on.[/li]
[li]Faster: previews are compressed when the forum's compressed output setting is on, and skip the theme's templates.[/li]
[li]Fixed the Select and Expand links on code, and enlarging resized pictures, doing nothing in the sheet.[/li]
[li]Fixed attachments shown inside a post being listed again below it when the forum is set not to.[/li]
[li]Fixed members not seeing their own attachments that are waiting for approval.[/li]
[li]Fixed "1 replies".[/li]
[/list]

[b]1.0.2 changelog[/b]
[list]
[li]Reworked the preview to use the active theme's native backgrounds, category heading, buttons, active tab, alerts and footer styling.[/li]
[li]Removed fixed light colours; retained optional custom palette overrides and inherited the forum typography.[/li]
[li]Improved spacing, keyboard focus, scrolling, mobile viewport sizing and footer visibility.[/li]
[li]Added direct upgrade support from 1.0.0 and 1.0.1.[/li]
[li]Fixed double-clicking Peek opening the sheet and closing it again straight away.[/li]
[li]Fixed the sheet closing when text in a post was selected and the mouse was released outside the sheet.[/li]
[li]Fixed the arrow keys not moving between topics after the First post / Latest reply tabs were used.[/li]
[li]Fixed attachment names containing &, quotes or angle brackets showing as HTML entities.[/li]
[li]The Peek button no longer turns bold on sticky topics, and the sheet has a single accessible name.[/li]
[/list]

[b]1.0.1 changelog[/b]
[list]
[li]Fixed excluded-board filtering in unread lists and separated latest and unread navigation.[/li]
[li]Fixed stale previews, cancelled-request races and loading-state handling; previews now load only on demand.[/li]
[li]Fixed avatar display, approval visibility, malformed identifiers and ignored-post reveal handling.[/li]
[li]Hardened metadata rendering and JSON output, improved keyboard and reduced-motion behaviour, and added an upgrade from 1.0.0.[/li]
[li]Added integrate_topicpeek_access($topicId, $boardId, &$access) for other mods to veto access. This is not automatic compatibility with third-party restricted-content mods.[/li]
[/list]
