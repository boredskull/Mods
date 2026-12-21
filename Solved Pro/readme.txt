[size=4][b]Solved Pro[/b][/size] v1.1.0 by [url=https://boredskull.net]BoredSkull[/url]
For SMF 2.1.x - 100% hook based, no core file edits.

Let members mark topics as solved and pick the reply that solved them, with every option configurable per board.

[b]Features[/b]
[list]
[li][b]Board-specific settings[/b] - on the Solved Pro > Boards admin tab (one table for all boards) or on each board's own edit page: on/off, starter can mark, require a solution post, starter can unsolve, lock on solve, move on solve, reminder days and colour.[/li]
[li][b]Pick the solution post[/b] - a "Solution" button on every reply. The chosen post gets an "Accepted solution" badge and a coloured edge.[/li]
[li][b]Solved banner[/b] - shown at the top of solved topics with a preview of the solution, who marked it, and a "Jump to solution" button.[/li]
[li][b]Board listings[/b] - tick icon, prefix text and/or a coloured edge on solved topics.[/li]
[li][b]Unsolved topics page[/b] - filter by board or "no replies yet", so helpers can find questions to answer.[/li]
[li][b]Top solvers[/b] - leaderboard by week, month, year or all time.[/li]
[li][b]Solution counts[/b] - shown under members' names in posts, plus an "Accepted solutions" profile page.[/li]
[li][b]Alerts[/b] - when your reply is accepted, when your topic is marked solved, and optional reminders to mark a solution after X days (per board). Members can turn them off in alert preferences.[/li]
[li][b]Permissions[/b] - "Solved Pro: own topics / any topic" board permissions, so permission profiles can set different rules per board and group, plus a "View unsolved topics and top solvers" membergroup permission.[/li]
[li][b]Log[/b] - who marked what solved or unsolved, and when.[/li]
[li][b]Maintenance[/b] - recount totals, clean up orphaned data, and import solved data left by other solved-topic mods.[/li]
[li][b]Developer hooks[/b] - integrate_solvedpro_solved and integrate_solvedpro_unsolved, plus SolvedPro::isSolved(), ::markSolved() and ::markUnsolved() for other mods.[/li]
[/list]

[b]After installing[/b]
Go to Admin > Configuration > Solved Pro > Boards and switch it on for the boards you want. Default permissions: regular members can mark their own topics; global and board moderators can mark any topic. Regular members and global moderators can view the Unsolved topics and Top solvers pages; guests can't until you allow it in Admin > Permissions.

[b]Changes in 1.1.0[/b]
[list]
[li]Topic starters on boards where "Starter can unsolve" is off can no longer change or remove the chosen solution by opening the solution link directly.[/li]
[li]Deleting or recycling an accepted solution post now takes it off the author's solution count straight away. The topic stays solved.[/li]
[li]Solved topics load the "marked by" name and the solution preview in one query instead of two.[/li]
[li]Saving the Boards tab writes every board in one query.[/li]
[li]The Accepted solutions profile page no longer counts entries it can't show.[/li]
[li]Credits now appear with the other modifications. Direct upgrade from 1.0.0.[/li]
[/list]

[b]License[/b]
ISC - see LICENSE.txt
