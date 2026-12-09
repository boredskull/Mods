# BoredSkull Automation Rules v1.1.0

SMF 2.1.x, PHP 7.0+, ISC licence. Standalone hook-first automation engine. Build your forum, your way!

Administration > Configuration > Modification Settings > Automation Rules.

## What's new in 1.1.0
- **Rule names and descriptions**.
- **13 native triggers**: member registers, first post, post count milestone, inactive for N days, membership anniversary, approved post, new topic, post edited, topic stalls, new topic locked, post/member reported, warning issued, and on a schedule (daily, weekly or monthly at a set hour).
- **Ecosystem triggers** for Q&A, Solved Pro, Trust Levels, Clubs, Event Manager, Enhanced Reactions and Topic Forms (see "Ecosystem API").
- **Multiple conditions**: several boards, excluded boards, member groups (any of / none of), minimum and maximum posts, account age, keywords and a regular expression, combined with "all of these" or "any one of these". Exclusions always apply.
- **Up to five actions per rule**, run in order: private message, alert, notify a staff group (alert or PM), add a permissionless secondary group, remove a secondary group, reply to the topic, start a topic, webhook (JSON, Discord or Slack).
- **Delayed actions**: wait up to 720 hours before acting. Conditions are checked when the action runs.
- **Placeholders**: `{member_name} {member_link} {member_url} {member_id} {topic_subject} {topic_link} {topic_url} {post_link} {post_url} {board_name} {board_link} {board_url} {forum_name} {forum_url} {date} {rule_name} {value}`.
- **Test a rule**: check a rule against a real member, topic or post and preview exactly what it would send, without acting.
- **Presets**: welcome PM, stalled-topic nudge, Regulars group at 50 posts, report alerts, anniversary, weekly thread, come-back PM.
- **Per-rule stats** for the last seven days, and the last log note shown beside jobs waiting for review.
- The scheduled task now has a name and description in Admin > Scheduled Tasks.

## Upgrade safety
Direct upgrade from 1.0.1 or 1.0.2. 1.0.x rules are converted to the new format with identical behaviour, named "Rule #id", and keep their enabled state (1.0.1 upgrades are still disabled for review, as in 1.0.2). New and edited rules are saved disabled. Disabling or re-enabling a rule skips its pending events; an already running job may finish. Uninstallation removes the scheduled task and disables rules, preserving data.

## Trigger semantics
- **Registration**: inactive pending-activation accounts are deferred for up to seven days, retried hourly.
- **Post triggers** (post, topic, first post, milestone, edit): the message, topic, author and board are revalidated before acting. First post fires once per member. Milestone fires on the post that makes the post count exactly N; boards that do not count posts are ignored. Edits fire on each save; the member is the author.
- **Stalled topic**: unchanged from 1.0.2 (rolling seven-day window after activation, 200 candidates per scan, persisted cursor, revalidated before acting).
- **Locked topic**: unchanged from 1.0.2 (topics created after activation only).
- **Reported**: new `log_reported` rows since activation (monotonic cursor). The member is the author of the reported post, or the reported member. Guest posts have no member. Reports closed before the action runs are skipped.
- **Warning issued**: new warning entries in `log_comments` since activation. `{value}` holds the warning points.
- **Inactive**: members whose last visit crosses N days after activation, within a rolling seven-day window. Fires once per absence; returning cancels pending actions.
- **Anniversary**: scanned once a day (server date), up to 40 years, 500 members per scan with a persisted cursor. 29 February registrations only match in leap years.
- **Scheduled**: forum default time zone, runs within ten minutes of the due time. Missed times are not replayed. Scheduled events have no member or post, so conditions and member actions are not allowed.

## Actions and safety
- Actions run only from the queue. **Actions never trigger further automations** (a loop guard blocks native hooks and `BSAR_emit` while actions run).
- If an action fails, later actions in the rule are stopped and the job goes to review, with a note listing what was already done. Nothing is ever retried automatically.
- **PM**: authorised active sender; recipient ignore, buddy-only and staff-only preferences are respected.
- **Alert**: native SMF alert (`content_type` bsar), text up to 255 characters, links to the post, topic or profile. Rendered through `integrate_fetch_alerts`.
- **Notify staff**: up to 50 members of any non post-count group, as alerts or one PM.
- **Add group**: unchanged 1.0.2 fail-closed checks (no permissions, board access or moderation). Never use for elevated Trust Levels groups.
- **Remove group**: removes a secondary group only. Never groups 1–3, protected or post-count groups.
- **Reply / start topic**: posts as the sender account, which must be able to see the board. Never replies to locked or unapproved topics. Does not count towards the sender's post count. No edits, moves, locks or deletes.
- **Webhook**: HTTPS on port 443 to public IPv4 hosts only, DNS pinned to the checked address, no redirects, 3 second connect / 5 second total timeout. JSON bodies are signed when a secret is configured with `X-BSAR-Signature: sha256=<HMAC of body>`. Discord payloads disable mentions. No email addresses or IPs are sent.
- 100 actions per rule per day (a rule's actions for one event count as one).

## Ecosystem API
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

## Testing (staging only)
Verify on MySQL/MariaDB and PostgreSQL: install, upgrade from 1.0.2 (rule conversion), uninstall; each trigger; alerts display in the dropdown and profile alerts page; PM, staff PM and alert delivery; reply/topic creation as a service account; webhooks to Discord, Slack and a JSON endpoint (check signature); delayed actions; scheduled rules across the forum time zone; the dry-run tool; concurrent claims and the daily cap; group add/remove and permission-cache effects.
