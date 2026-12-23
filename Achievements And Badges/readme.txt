[size=4][b]Achievements and Badges[/b][/size] 1.0.4 by [url=https://boredskull.net]BoredSkull[/url]

Automatic badges for SMF 2.1. Members earn badges for posting, starting topics, likes, polls, streaks, anniversaries and more. Tiered badges go from Bronze to Silver to Gold, and show how rare they are across the forum.

[b]Badges[/b]
[list]
[li]20 built-in badges that work on any SMF 2.1 forum, awarded automatically[/li]
[li]Bronze, Silver and Gold tiers, shield medal icons, rarity (Common to Legendary)[/li]
[li]Retroactive scan: members are credited for everything they did before install[/li]
[li]Make your own badges: pick what they count, set up to three levels, points, who can earn them, seasonal dates, secret or staff-only[/li]
[li]Icon builder: 79 glyphs and 10 colours, or upload your own image[/li]
[li]Manual badges awarded by staff, to members or whole groups, with a full log[/li]
[/list]

[b]For members[/b]
[list]
[li]Achievements tab on every profile, with progress bars to the next level[/li]
[li]Badges beside posts and on the profile summary; members choose which ones[/li]
[li]Badge directory, a page for every badge (first to earn it, recent holders) and a points leaderboard[/li]
[li]Badge alerts, grouped so one action gives one alert[/li]
[/list]

[b]BoredSkull mods[/b]
Installed BoredSkull mods, SMF Arcade and SMF Quiz are detected automatically and get their own badges: Q&A, Trust Levels, Enhanced Reactions, Clubs, Event Manager, Ranked Polls, Profile Wall, Mentions Expanded, Activity Stream, Wiki Posts, Skull Gallery, Board Downloads, Skull Classifieds, Skull Store, AdPro and Yuletide, plus SMF Arcade (scores, games played, champion, top 3, ratings) and SMF Quiz (quizzes completed, perfect scores, top scores, quizzes written, league leaders). Badges also appear in Activity Stream and Community Digest, are available through API & Webhooks, and can start Automation Rules.

API & Webhooks: GET v1/achievements/badges, GET v1/achievements/badges/{id}, GET v1/achievements/members/{id}/badges, POST v1/achievements/members/{id}/badges with badge (slug), level and reason, and DELETE v1/achievements/members/{id}/badges/{badge ID}.

[b]Permissions[/b]
Three permissions decide who sees what: View badges and achievements (profile tab, directory, badge pages), See badges beside posts (topics and profile summary), and View the badge leaderboard.

[b]Tools[/b]
Recheck members after changing requirements, recount a member, import from Member Awards, and export or import badge packs between forums.

[b]Settings[/b]
Admin > Members > Achievements

[b]For developers[/b]
Register triggers with the integrate_bs_achievements_triggers hook, raise them with BSA::raise(), and react to awards with integrate_bs_achievement_awarded.

[b]Licence[/b]
ISC. Badge glyphs adapted from Lucide (ISC).

[b]1.0.4[/b]
[list]
[li]Fixed: deleting a member left their badges behind, so the leaderboard logged "member id not previously loaded" errors and skipped a place[/li]
[li]Fixed: upgrading clears badges left behind by members who were already deleted. The daily task and the retroactive scan now check for them too[/li]
[/list]

[b]1.0.3[/b]
[list]
[li]Fixed: upgrading gave guests, members and global moderators back badge permissions the admin had removed[/li]
[li]Fixed: groups denied "View badges" in 1.0.0 or 1.0.1 are now denied the two permissions split from it as well[/li]
[li]Fixed: uninstalling without removing data left scheduled tasks behind, which logged errors, and badge alerts with no text[/li]
[li]Fixed: removing all data now also removes custom badge icons and corrects members' unread alert counts[/li]
[li]Fixed: awards through API & Webhooks are checked: the member, badge and level must exist, and the badge must be switched on[/li]
[li]Fixed: revoking a badge or reading a single badge through API & Webhooks always failed. Both now use the badge's ID, which the badge lists include[/li]
[li]Fixed: the Award page could give a level the badge doesn't have when JavaScript was off[/li]
[/list]

[b]1.0.2[/b]
[list]
[li]Added: SMF Arcade and SMF Quiz badges (10), updated instantly when a score or quiz result is saved[/li]
[li]Added: separate permissions for badges beside posts and for the leaderboard; groups that could see badges keep seeing everything[/li]
[li]Fixed: mod badges are now added during an upgrade, not only after the next daily task[/li]
[/list]
