# BoredSkull Automation Rules v1.2.0

SMF 2.1.x, PHP 7.0+, ISC licence. Standalone hook-first automation engine. Build your forum, your way!

Administration > Configuration > Modification Settings > Automation Rules.

A rule says **when** something happens, **if** it matches your conditions, **do** up to five things. Nine presets cover the usual ones.

- **17 triggers**: member registers, first post, post count, inactive for N days, membership anniversary, birthday, post made, topic started, reply posted, topic reaches N replies, post edited, post reaches N likes, topic stalls, new topic locked, post or member reported, warning issued, and on a schedule. Companion mods add their own (see "Ecosystem API").
- **Conditions**: boards, excluded boards, member groups (any of / none of), post count, account age, keywords (whole words if you like), contains a link, and a regular expression. "All of these" or "any one of these". Exclusions always apply.
- **8 actions**: private message, alert, notify a staff group, add to or remove from a member group, reply to the topic, start a topic, webhook (JSON, Discord or Slack).
- **Placeholders**: `{member_name} {member_link} {member_url} {member_id} {member_posts} {topic_subject} {topic_link} {topic_url} {post_link} {post_url} {post_excerpt} {board_name} {board_link} {board_url} {forum_name} {forum_url} {date} {rule_name} {value}`.
- **Test tab**: check a rule against a real post, topic or member and see exactly what it would send. Webhooks can be sent for real from there.
- **Activity tab**: what ran, what was skipped and why, and what needs a look.
- **Copy, export and import** rules.

## Upgrading
From 1.0.1, 1.0.2 or 1.1.0: upload this package and press Upgrade. Rules, their on/off state, history and waiting events are kept. (Rules from 1.0.1 are switched off for review.)

**Rules on new topics, first posts and post counts now work as described**, and on PostgreSQL all rules start working, so look through the ones you have switched on before you upgrade.

New rules are off unless you press "Save and turn on". Editing, turning off or turning on a rule clears its waiting events; a job that is already running may finish. Uninstalling removes the scheduled task and switches rules off, and keeps your data unless you tick "Remove all data".

## Trigger semantics
- **Registration**: inactive pending-activation accounts are deferred for up to seven days, retried hourly.
- **Post triggers** (post, topic, reply, first post, milestone, likes, edit): the message, topic, author and board are revalidated before acting. Posts that wait for approval count when they are approved. First post fires once per member. Milestone fires on the post that takes the post count to N; boards that do not count posts are ignored. Edits fire on each save; the member is the author.
- **Topic reaches N replies**: once per topic. The member is the one who started it.
- **Post reaches N likes**: SMF's own likes, once per post.
- Topics in the recycle bin are left alone.
- **Stalled topic**: rolling seven-day window after activation, 200 per scan, revalidated before acting. Optionally only topics with no replies at all.
- **Locked topic**: topics created after activation, with a post in the last seven days.
- **Reported**: new `log_reported` rows since activation (monotonic cursor). The member is the author of the reported post, or the reported member. Guest posts have no member. Reports closed before the action runs are skipped.
- **Warning issued**: new warning entries in `log_comments` since activation. `{value}` holds the warning points.
- **Inactive**: members whose last visit crosses N days after activation, within a rolling seven-day window. Fires once per absence; returning cancels pending actions.
- **Anniversary**: scanned once a day (server date), up to 40 years, 500 members per scan with a persisted cursor. 29 February registrations only match in leap years.
- **Birthday**: scanned once a day, from the profile. No age is given.
- **Scheduled**: forum default time zone, runs within ten minutes of the due time. SMF runs its tasks when somebody visits, so on a quiet forum it runs at the next visit, up to 12 hours late. Scheduled events have no member or post, so conditions and member actions are not allowed.

## Actions and safety
- Actions run only from the queue. **Actions never trigger further automations** (a loop guard blocks native hooks and `BSAR_emit` while actions run).
- If an action fails, later actions in the rule are stopped and the job goes to review, with a note listing what was already done. Nothing is ever retried automatically. An administrator can carry on from the action that failed.
- **PM**: active sender; the member's choice of who may message them is respected, and skips the PM rather than the whole rule.
- **Alert**: native SMF alert (`content_type` bsar), text up to 255 characters, links to the post, topic or profile. Rendered through `integrate_fetch_alerts`.
- **Notify staff**: up to 50 members of any non post-count group, as alerts or one PM to those who accept it.
- **Add group**: fails closed. Only groups with no permissions, board access or moderation. Never use for elevated Trust Levels groups.
- **Remove group**: removes a secondary group only. Never groups 1–3, protected or post-count groups.
- **Reply / start topic**: posts as the sender account, which must be able to see the board. Never replies to locked or unapproved topics. Does not count towards the sender's post count. No edits, moves, locks or deletes.
- **Webhook**: HTTPS on port 443 to public IPv4 hosts only, DNS pinned to the checked address, no redirects, 3 second connect / 5 second total timeout. JSON bodies are signed when a secret is configured with `X-BSAR-Signature: sha256=<HMAC of body>`. Discord payloads disable mentions. No email addresses or IPs are sent.
- A daily limit per rule, 100 unless you change it (up to 5,000). A rule's actions for one event count as one, and skipped events don't count.

## Ecosystem API
- `BSAR_emit()` is available on every page and in scheduled and background tasks. When no rule is listening it returns at once, without a query.
- `BSAR_emit($trigger, $unique_event_key, $payload)`: payload keys `member` (required), `topic`, `board`, `message`, `value` (all integers). Native trigger IDs are reserved.
- `integrate_bsar_triggers(&$types)`: register custom trigger labels. Integrations cannot relabel or remove reserved triggers.
- `integrate_bsar_conditions(&$allow, $rule, $payload)`: veto execution.

Reserved ecosystem trigger IDs, and the one-line call each companion mod needs:

```php
// Q&A, when an answer is accepted
if (function_exists('BSAR_emit')) BSAR_emit('bs_qa_answer_accepted', 'qa:' . $answer_msg_id, array('member' => $answer_author, 'topic' => $topic_id, 'board' => $board_id, 'message' => $answer_msg_id));
// Solved Pro, when a topic is marked solved
if (function_exists('BSAR_emit')) BSAR_emit('bs_topic_solved', 'solved:' . $topic_id, array('member' => $topic_starter, 'topic' => $topic_id, 'board' => $board_id, 'message' => $solution_msg_id));
// Trust Levels, when a member's level changes ({value} = new level)
if (function_exists('BSAR_emit')) BSAR_emit('bs_trust_level_changed', 'tl:' . $member_id . ':' . $new_level, array('member' => $member_id, 'value' => $new_level));
// Clubs, when a member joins
if (function_exists('BSAR_emit')) BSAR_emit('bs_club_joined', 'club:' . $club_id . ':' . $member_id, array('member' => $member_id, 'value' => $club_id));
// Event Manager, on RSVP
if (function_exists('BSAR_emit')) BSAR_emit('bs_event_rsvp', 'rsvp:' . $event_id . ':' . $member_id, array('member' => $member_id, 'topic' => $event_topic_id, 'value' => $event_id));
// Enhanced Reactions, when a member's post passes a reaction count
if (function_exists('BSAR_emit')) BSAR_emit('bs_reactions_received', 'react:' . $msg_id . ':' . $count, array('member' => $post_author, 'message' => $msg_id, 'topic' => $topic_id, 'board' => $board_id, 'value' => $count));
// Topic Forms, after a form topic is posted
if (function_exists('BSAR_emit')) BSAR_emit('bs_topic_form_submitted', 'form:' . $msg_id, array('member' => $member_id, 'message' => $msg_id, 'topic' => $topic_id, 'board' => $board_id, 'value' => $form_id));
```

## Files
`BSAutomationRules.php` is all an ordinary page loads. `BSAutomationEngine.php` (events, scans, queue, actions) and `BSAutomationAdmin.php` load when needed.

## Changelog
### 1.2.0
- **New:** triggers for replies, a topic reaching a number of replies, a post reaching a number of likes, and birthdays.
- **New:** "Post contains a link" and "whole words only", `{post_excerpt}` and `{member_posts}`, and presets for links from new members and birthdays.
- **New:** stalled topics can be limited to those with no replies at all.
- **New:** try a failed job again from the action that failed.
- **New:** a daily limit for each rule, instead of 100 for all of them.
- **New:** copy, export and import rules. Send a rule's webhook for real from the Test tab.
- **New:** "Save and turn on", and rules can be edited without turning them off first. Senders are chosen by name.
- **New:** "Remove all data" when uninstalling.
- **Changed:** the admin page is four tabs, and only loads what the open one shows.
- **Lighter:** 6 KB of code is loaded instead of 92 KB, and posts cost no queries when no rule is listening.
- **Fixed:** new topics never set off a rule: not "topic created", nor "post created" or "first post" when the post started a topic.
- **Fixed:** on PostgreSQL no event was ever queued, so no rule ran, and the first try at installing stopped with a database error.
- **Fixed:** posts approved by a moderator never set off a rule.
- **Fixed:** the post count trigger fired one post late, and could fire on boards that don't count posts.
- **Fixed:** adding or removing a group was reported as failed after it had worked, and stopped the actions after it.
- **Fixed:** events that didn't match a rule's conditions used up its 100 a day, so a keyword rule on a busy forum stopped early.
- **Fixed:** a scheduled rule was dropped without a word when nobody visited within ten minutes of its time.
- **Fixed:** events from other mods' scheduled tasks never arrived.
- **Fixed:** a member who doesn't accept PMs sent the job to review and stopped the rest of the rule. PMs from an administrator to members who only accept those were refused.
- **Fixed:** one person in a staff group not accepting PMs stopped everybody's.
- **Fixed:** topics in the recycle bin could set off "stalled" messages.
- **Fixed:** group changes didn't show in the administration log.
- **Fixed:** emoji in rule names showed as codes.
- **Fixed:** the queue kept a marker for every event for ever.
- **Fixed:** errors in the forum log didn't say what went wrong.
- **Fixed:** a deprecation notice on PHP 8.5.

### 1.1.0
- Names and descriptions, more triggers, several conditions and actions per rule, delays, placeholders, alerts, webhooks, testing, presets and stats.
