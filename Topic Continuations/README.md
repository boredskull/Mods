# Topic Continuations 1.2.0
BoredSkull for Simple Machines Forum 2.1. PHP 7.3 or later. MySQL, MariaDB or PostgreSQL. ISC licence.

Long-running topics carry on in a new part by themselves: when they reach a number of posts, or every day, week, month or year. The old part is locked and every part is linked to the others.

## Getting started
1. Install through Package Manager. It opens Admin > Configuration > Topic Continuations.
2. Turn the mod on under Settings.
3. Open the topic you want to continue and press **Continue in parts**, or paste its link on the Rules page.

New parts are made by SMF's own scheduled tasks. The check runs every hour, and straight after a reply that fills a topic. **Start the next part now** does it by hand.

## What you can choose
- **When**: after a number of posts, or daily, weekly (Mondays), monthly or yearly. Dated topics can have a post limit too.
- **The title**: with {title}, {part}, {month}, {week}, {year} and {date}.
- **The first message**: your own BBCode, with links to the first and previous parts, or the short standard one.
- **Series you already have**: add older topics as earlier parts, or say that a topic is already part 7.
- Lock the old part or leave it open, keep the discussion sticky, end the old part with a link, and wait until somebody has replied.
- Followers can follow the new part automatically and be told about it.
- Post new parts as any member, such as a bot account.

## On your topics
Links to the first, previous, next and latest parts above and below the topic, a notice on older parts, a page listing every part, and a link that always leads to the latest one (`?action=bstc;sa=latest;rule=ID`). Members only see parts in boards they can read.

## If a rule stops
A new topic can't be taken back, so a rule never tries twice by itself. If its latest part is locked, moved, deleted or recycled, or something fails half way, the rule stops and is marked **Needs you**. The Rules page says why. Enter the topic it should carry on from and press **Carry on**.

Polls and redirect topics can't be continued. Existing posts are never moved.

## For developers
`integrate_bstc_continued($id_rule, $old_topic, $new_topic, $part_no)` runs after each new part.
From 1.2.0 BSTopicContinuations.php holds only the hooks. BSTopicContinuations-Core.php makes the parts and the navigation, and BSTopicContinuations-Admin.php has the admin pages.

## Uninstalling
Topics always stay. Rules and links between parts are kept too, unless you tick "Remove all data".

## Changes in 1.2.0
- Fixed: the automatic check always failed. SMF's scheduled tasks run on a bare page where posting stopped half way, leaving a stray topic and a stopped rule. Only the button on the admin page worked.
- Fixed: the mod could not be installed on a new PostgreSQL forum.
- Fixed: the links between parts vanished from part 102 onwards, and showed the wrong numbers once a part was deleted.
- Fixed: a rule whose topic had been moved to another board could never be started again.
- Fixed: a rule stopped for good when its first part was deleted.
- Fixed: moving old parts to an archive board removed their links.
- Fixed: emoji in titles showed as codes on MySQL.
- Fixed: long titles lost their part number.
- Fixed: messages used the language of whoever started the check instead of the forum's.
- Fixed: what you had typed was lost if something on the form was wrong.
- Added: weekly parts, post limits on dated topics, your own first message, {title} and {week}, earlier parts, starting part number, topic buttons, the page of all parts, the link to the latest part, starting a part by hand, keeping topics sticky, waiting for replies, telling followers, choosing the author by name, and putting stopped rules right.
- Changed: new parts stay sticky by default. Turn it off under Settings.
- Changed: the admin page is now under Configuration instead of Modification Settings.
- Faster: 4 KB of code on every page instead of 29 KB, and no extra query on ordinary topics.
