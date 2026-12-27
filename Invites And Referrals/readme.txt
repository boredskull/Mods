[size=5][b]Invites and Referrals[/b][/size] 1.1.1
[i]Referral links, invites and invite-only sign-ups for SMF 2.1, by [url=https://boredskull.net]BoredSkull[/url][/i]

Everything uses hooks, so no SMF files are edited.

[b]For members[/b]
[list]
[li]A personal link, plus a tool that adds it to any topic's address[/li]
[li]Invites that work for a set number of people and run out after a set time[/li]
[li]A list of who joined, who each invite was for, whether each one counts yet, and alerts when they do[/li]
[li]A reminder before an unused invite runs out[/li]
[li]A leaderboard for all time, the last year and the last 30 days[/li]
[/list]

[b]For staff[/b]
[list]
[li]Invite-only sign-ups[/li]
[li]Referrals only count after the posts and days you choose[/li]
[li]Referrals that share an IP address wait for a check, and staff get an alert[/li]
[li]Different invite limits for each group. Groups given by Trust Levels work too[/li]
[li]Staff actions show in the moderation log[/li]
[li]Unused invites are cleared 30 days after they're cancelled or run out, or straight away with one button[/li]
[li]Rewards: join a group after enough referrals[/li]
[li]Staff codes in batches or with your own wording, which can add people to a group[/li]
[li]See who invited whom, correct the credit, and cancel any invite[/li]
[li]Optional: invites by email, and no approval wait for invited people[/li]
[/list]

[b]Works with other BoredSkull mods, if you have them[/b]
Achievements and Badges, API & Webhooks and Automation Rules can all use referrals. Invites also cover sign-ups through SignIn & Passkey.

[b]After installing[/b]
Settings are in Admin > Configuration > Modification Settings > Invites and Referrals. Invite-only is off until you turn it on. Rewards and staff codes are under Invites > Manage invites.

It remembers who sent a visitor with a cookie, for 30 days unless you change it. You may want to mention that in your privacy policy.

Needs SMF 2.1.x and PHP 7.1 or newer. MySQL/MariaDB and PostgreSQL.

[b]Changelog[/b]
1.1.1 - The links at the top of the settings page are now buttons, like the rest of the admin area
1.1.0
[list]
[li]Cancelled and expired invites that nobody used no longer fill a member's page. One line shows how many there were[/li]
[li]Those invites are deleted after 30 days, and staff can clear them straight away[/li]
[li]"People you invited" shows who each invite was for[/li]
[li]Staff get an alert when a referral needs checking[/li]
[li]Staff actions are added to the moderation log[/li]
[li]Each group can have its own limit on making invites[/li]
[li]Members get a reminder before an unused invite runs out[/li]
[li]Fixed: someone could be emailed twice within 30 days if the first invite was cancelled[/li]
[li]Fixed: emailed invites were marked as cancelled after somebody used them[/li]
[/list]
1.0.0 - First release
