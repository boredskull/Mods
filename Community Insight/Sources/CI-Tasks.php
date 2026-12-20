<?php
/**
 * Community Insights for SMF 2.1.x - the daily scheduled task
 *
 * @package CommunityInsights
 * @author BoredSkull (https://boredskull.net)
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(dirname(__FILE__) . '/CommunityInsights.php');

function ci_run()
{
	return CommunityInsightsTasks::scheduled();
}

class CommunityInsightsTasks
{
    /**
     * Scheduled delivery does not emulate a signed-in user's SMF permissions.
     * Instead, after checking that the recipient is still an Administrator, it
     * sends a report-type-specific, bounded aggregate summary for the SAVED
     * date selection. The full report is available only after signing in.
     */
    public static function scheduledReportSummary($type, array $options, $now)
    {
        $dates = CommunityInsights::dateParams($options, (int) $now);
        $start = (int) $dates['start'];
        $end = (int) $dates['end'];
        $lines = array('Selected report period (UTC): ' . gmdate('Y-m-d H:i', $start) . ' to ' . gmdate('Y-m-d H:i', $end));

        // A snapshot covers the entire UTC day. Never count partial days as if
        // they were complete; never manufacture records before installation.
        $firstDay = (int) floor(($start + 86399) / 86400);
        $lastDay = (int) floor(($end - 86399) / 86400);
        $aggregateTypes = array('overview', 'smf', 'activity', 'popular', 'content', 'scoring',
            'trending', 'heatmap', 'boards', 'compare', 'snapshots');
        if (in_array($type, $aggregateTypes, true))
        {
            // Board comparisons must use the same selection in both the
            // aggregate header and the board breakdown.
            $chosen = in_array($type, array('boards', 'compare'), true) && isset($options['boards']) && is_array($options['boards'])
                ? array_slice(array_values(array_unique(array_filter(array_map('intval', $options['boards'])))), 0, 5) : array();
            $boardWhere = $chosen ? ' AND id_board IN ({array_int:boards})' : '';
            $totalsParams = array('start' => $firstDay, 'end' => $lastDay);
            if ($chosen) $totalsParams['boards'] = $chosen;
            if ($firstDay > $lastDay)
                $lines[] = 'No complete UTC day falls entirely within the selected period.';
            else
            {
                $totals = CommunityInsights::first('SELECT COUNT(DISTINCT day_utc) AS days,
                    COALESCE(SUM(posts), 0) AS posts, COALESCE(SUM(topics), 0) AS topics
                    FROM {db_prefix}ci_snapshots
                    WHERE day_utc BETWEEN {int:start} AND {int:end}' . $boardWhere,
                    $totalsParams);
                $days = (int) (isset($totals['days']) ? $totals['days'] : 0);
                if (!$days)
                    $lines[] = 'No captured daily snapshots are available for this period.';
                else
                {
                    $lines[] = 'Complete UTC days captured: ' . $days . ' (missing days are not filled in).';
                    $lines[] = 'Approved posts recorded: ' . (int) $totals['posts'];
                    $lines[] = 'New topics recorded: ' . (int) $totals['topics'];
                    if (in_array($type, array('boards', 'compare'), true))
                    {
                        $boardParams = array('start' => $firstDay, 'end' => $lastDay, 'limit' => 3);
                        $where = '';
                        if ($chosen)
                        {
                            $where = ' AND s.id_board IN ({array_int:boards})';
                            $boardParams['boards'] = $chosen;
                        }
                        $boards = CommunityInsights::read('SELECT b.name, SUM(s.posts) AS posts
                            FROM {db_prefix}ci_snapshots AS s JOIN {db_prefix}boards AS b ON (b.id_board = s.id_board)
                            WHERE s.day_utc BETWEEN {int:start} AND {int:end}' . $where . '
                            GROUP BY s.id_board, b.name ORDER BY posts DESC LIMIT {int:limit}', $boardParams);
                        foreach ($boards as $board)
                            $lines[] = 'Board: ' . preg_replace('/[\x00-\x1f\x7f]+/', ' ', strip_tags((string) $board['name']))
                                . ' - posts: ' . (int) $board['posts'];
                    }
                }
            }
            if (in_array($type, array('popular', 'scoring', 'trending', 'heatmap'), true))
                $lines[] = 'Topic-level rankings, momentum, and heatmap detail require opening the full report.';
            if ($type === 'compare')
                $lines[] = 'Comparative response-rate detail is available after sign-in.';
        }
        elseif (in_array($type, array('members', 'onboarding', 'retention'), true))
        {
            $r = CommunityInsights::first('SELECT COUNT(*) AS registrations FROM {db_prefix}members
                WHERE date_registered BETWEEN {int:start} AND {int:end} AND is_activated = {int:active}',
                array('start' => $start, 'end' => $end, 'active' => 1));
            $lines[] = 'Activated registrations in selected period: ' . (int) $r['registrations'];
            $lines[] = 'Cohort retention, first-post activity and individual details require opening the full report.';
        }
        elseif (in_array($type, array('moderation', 'modtrends'), true))
        {
            $r = CommunityInsights::first('SELECT COUNT(*) AS reports, SUM(CASE WHEN closed = {int:open} THEN 1 ELSE 0 END) AS still_open
                FROM {db_prefix}log_reported WHERE time_started BETWEEN {int:start} AND {int:end}',
                array('start' => $start, 'end' => $end, 'open' => 0));
            $lines[] = 'Reports opened during selected period: ' . (int) $r['reports'];
            $lines[] = 'Of those, currently open: ' . (int) $r['still_open'];
            $lines[] = 'Current status is not a historical state snapshot.';
        }
        elseif (in_array($type, array('response', 'discussion'), true))
        {
            $r = CommunityInsights::first('SELECT COUNT(*) AS topics FROM {db_prefix}topics AS t
                JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
                WHERE t.approved = {int:yes} AND m.approved = {int:yes}
                AND m.poster_time BETWEEN {int:start} AND {int:end}' . CommunityInsights::idRange('t.id_first_msg', $start, $end),
                array('yes' => 1, 'start' => $start, 'end' => $end));
            $lines[] = 'Approved discussions started during period: ' . (int) $r['topics'];
            $lines[] = 'First-response times and unanswered status require the full permission-checked report.';
        }
        elseif ($type === 'contributions')
        {
            $r = CommunityInsights::first('SELECT COUNT(*) AS replies,
                COUNT(DISTINCT CASE WHEN m.id_member > 0 THEN m.id_member END) AS contributors
                FROM {db_prefix}messages AS m JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
                WHERE m.approved = {int:yes} AND t.approved = {int:yes}
                AND m.id_msg != t.id_first_msg AND m.id_member != t.id_member_started
                AND m.poster_time BETWEEN {int:start} AND {int:end}' . CommunityInsights::idRange('m.id_msg', $start, $end),
                array('yes' => 1, 'start' => $start, 'end' => $end));
            $lines[] = 'Replies from someone other than the topic starter: ' . (int) $r['replies'];
            $lines[] = 'Distinct registered contributors: ' . (int) $r['contributors'];
        }
        else
            $lines[] = 'This custom report has no safe background summary; open it to run with current permissions.';
        $lines[] = 'This email is a bounded aggregate summary, not a full report or attachment.';
        return implode("\n", $lines);
    }

    /** Open, mature topics that have received no approved external reply. */
    public static function currentUnansweredCount($now)
    {
        global $modSettings;
        $hours = max(1, min(336, (int) (isset($modSettings['ci_response_hours']) ? $modSettings['ci_response_hours'] : 48)));
        $params = array('yes' => 1, 'zero' => 0, 'mature' => max(0, (int) $now - $hours * 3600));
        $recycle = '';
        if (!empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']))
        {
            $recycle = ' AND t.id_board != {int:recycle_board}';
            $params['recycle_board'] = (int) $modSettings['recycle_board'];
        }
        $row = CommunityInsights::first('SELECT COUNT(*) AS value
            FROM {db_prefix}topics AS t
            JOIN {db_prefix}messages AS fm ON (fm.id_msg = t.id_first_msg)
            WHERE t.approved = {int:yes} AND fm.approved = {int:yes}
              AND t.locked = {int:zero} AND fm.poster_time <= {int:mature}' . $recycle . '
              AND NOT EXISTS (SELECT 1 FROM {db_prefix}messages AS r
                WHERE r.id_topic = t.id_topic AND r.id_msg != t.id_first_msg AND r.approved = {int:yes}
                AND r.poster_time >= fm.poster_time
                AND (CASE WHEN t.id_member_started > 0 THEN r.id_member != t.id_member_started
                    ELSE r.poster_name != fm.poster_name END))', $params);
        return (int) (isset($row['value']) ? $row['value'] : 0);
    }

    /** Scheduled job checks the report owner again, and never emails private posts. */
    public static function scheduled()
    {
        global $smcFunc, $modSettings, $sourcedir, $scripturl;
        if (empty($modSettings['ci_enabled'])) return true;
        if (!function_exists('sendmail'))
            require_once($sourcedir . '/Subs-Post.php');
        self::captureSnapshot();
        $now = time();
        $schedules = CommunityInsights::read('SELECT s.id_schedule, s.id_member, s.id_report, s.frequency, s.next_send,
            r.title, r.report_type, r.options FROM {db_prefix}ci_schedules AS s JOIN {db_prefix}ci_reports AS r
            ON (r.id_report = s.id_report AND r.id_member = s.id_member)
            WHERE s.enabled = {int:on} AND s.next_send <= {int:now} ORDER BY s.next_send, s.id_schedule LIMIT 30',
            array('on' => 1, 'now' => $now));
        foreach ($schedules as $s)
        {
            $member = self::adminRecipient((int) $s['id_member']);
            $sent = false;
            if ($member)
            {
                $options = json_decode((string) $s['options'], true);
                if (!is_array($options)) $options = array();
                $title = preg_replace('/[\r\n\x00-\x1f\x7f]+/', ' ', strip_tags((string) $s['title']));
                $type = preg_replace('/[^a-z0-9_]/', '', (string) $s['report_type']);
                $body = 'Community Insights scheduled summary: ' . $title . "\n"
                    . 'Report type: ' . $type . "\n\n"
                    . self::scheduledReportSummary($type, $options, $now) . "\n\n"
                    . 'Open your saved report after signing in: ' . $scripturl
                    . '?action=communityinsights;sa=report;id=' . (int) $s['id_report'] . "\n";
                $sent = (bool) sendmail($member['email_address'], 'Community Insights: ' . $title, $body);
            }
            $step = $s['frequency'] === 'daily' ? 86400 : ($s['frequency'] === 'weekly' ? 604800 : 2592000);
            $due = (int) $s['next_send'];
            $next = $member && !$sent ? $now + 3600 : $due + (intdiv($now - $due, $step) + 1) * $step;
            $smcFunc['db_query']('', 'UPDATE {db_prefix}ci_schedules SET next_send = {int:next} WHERE id_schedule = {int:id}',
                array('next' => $next, 'id' => (int) $s['id_schedule']));
        }
        self::runAlerts($now);
        return true;
    }

    private static function adminRecipient($memberId)
    {
        global $context;
        static $checked = array();
        if (array_key_exists($memberId, $checked)) return $checked[$memberId];
        $checked[$memberId] = null;
        $r = CommunityInsights::first('SELECT email_address, id_group, additional_groups, is_activated
            FROM {db_prefix}members WHERE id_member={int:member}', array('member' => $memberId));
        if (!$r || (int) $r['is_activated'] !== 1 || !filter_var($r['email_address'], FILTER_VALIDATE_EMAIL)) return null;
        $groups = array_merge(array((int) $r['id_group']), array_map('intval', explode(',', $r['additional_groups'])));
        if (!in_array(1, $groups, true)) return null;
        // The forum's name and character set, which emails need. SMF doesn't load them for tasks.
        if (empty($context['forum_name']) && function_exists('loadEssentialThemeData')) loadEssentialThemeData();
        return $checked[$memberId] = $r;
    }

    public static function captureSnapshot()
    {
        global $smcFunc, $modSettings;
        $day = (int) floor((time() - 86400) / 86400); // Only complete UTC days, no shifting partial snapshots.
        $start = $day * 86400; $end = $start + 86399;
        CommunityInsights::updateDays();
        $params = array('yes' => 1, 'start' => $start, 'end' => $end);
        $rows = array();
        foreach (CommunityInsights::read('SELECT id_board FROM {db_prefix}boards') as $r)
            $rows[(int) $r['id_board']] = array($day, (int) $r['id_board'], 0, 0, time());
        foreach (CommunityInsights::read('SELECT t.id_board, COUNT(*) AS posts,
            SUM(CASE WHEN m.id_msg = t.id_first_msg THEN 1 ELSE 0 END) AS topics
            FROM {db_prefix}messages AS m JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
            WHERE m.approved = {int:yes} AND t.approved = {int:yes} AND m.poster_time BETWEEN {int:start} AND {int:end}'
            . CommunityInsights::idRange('m.id_msg', $start, $end) . '
            GROUP BY t.id_board', $params) as $r)
            if (isset($rows[(int) $r['id_board']]))
            {
                $rows[(int) $r['id_board']][2] = (int) $r['posts'];
                $rows[(int) $r['id_board']][3] = (int) $r['topics'];
            }
        foreach (array_chunk($rows, 200) as $chunk)
            $smcFunc['db_insert']('replace', '{db_prefix}ci_snapshots',
              array('day_utc' => 'int', 'id_board' => 'int', 'posts' => 'int', 'topics' => 'int', 'captured' => 'int'),
              $chunk, array('day_utc', 'id_board'));
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}ci_cache WHERE expires <= {int:now}', array('now' => time()));
        // Retain two years; scheduled cleanup is bounded and only touches mod data.
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}ci_snapshots WHERE day_utc < {int:minimum}', array('minimum' => $day - 730));
    }

    private static function snapshotTotals($day)
    {
        static $days = array();
        if (array_key_exists($day, $days)) return $days[$day];
        $r = CommunityInsights::first('SELECT SUM(posts) AS posts, SUM(topics) AS topics
             FROM {db_prefix}ci_snapshots WHERE day_utc = {int:day}', array('day' => $day));
        return $days[$day] = isset($r['posts']) ? array('posts' => (int) $r['posts'], 'topics' => (int) $r['topics']) : null;
    }

    private static function enabledAlertRules()
    {
        $lastId = 0;
        do
        {
            $rows = CommunityInsights::read('SELECT id_rule, id_member, metric, comparator, threshold, last_triggered
                FROM {db_prefix}ci_alert_rules WHERE enabled = {int:on} AND id_rule > {int:last}
                ORDER BY id_rule LIMIT 200', array('on' => 1, 'last' => $lastId));
            foreach ($rows as $row)
            {
                $lastId = (int) $row['id_rule'];
                yield $row;
            }
        } while (count($rows) === 200);
    }

    /** The value of one alert metric, or null if there's nothing to go by. */
    private static function metric($name, $now)
    {
        $yesterday = (int) floor(($now - 86400) / 86400);
        switch ($name)
        {
            case 'open_reports':
                $r = CommunityInsights::first('SELECT COUNT(*) AS value FROM {db_prefix}log_reported WHERE closed={int:open}', array('open' => 0));
                return (int) $r['value'];
            case 'new_members_day':
                $r = CommunityInsights::first('SELECT COUNT(*) AS value FROM {db_prefix}members WHERE date_registered BETWEEN {int:start} AND {int:end} AND is_activated = {int:active}',
                    array('start' => $yesterday * 86400, 'end' => $yesterday * 86400 + 86399, 'active' => 1));
                return (int) $r['value'];
            case 'unanswered_topics':
                return self::currentUnansweredCount($now);
        }
        $y = self::snapshotTotals($yesterday);
        if ($y === null) return null;
        if ($name === 'posts_day') return $y['posts'];
        if ($name === 'topics_day') return $y['topics'];
        $before = self::snapshotTotals($yesterday - 1);
        if ($before === null || $before['posts'] <= 0) return null;
        $change = ($y['posts'] - $before['posts']) * 100 / $before['posts'];
        if ($name === 'posts_change_pct') return round(abs($change), 2);
        return $name === 'posts_drop_pct' ? round(max(0, -$change), 2) : null;
    }

    private static function runAlerts($now)
    {
        global $smcFunc;
        $rules = self::enabledAlertRules();
        $metrics = array();
        foreach ($rules as $rule)
        {
            if ((int) $rule['last_triggered'] > $now - 86400) continue;
            // Each number is only worked out if there's a rule for it.
            if (!array_key_exists($rule['metric'], $metrics))
                $metrics[$rule['metric']] = self::metric($rule['metric'], $now);
            if ($metrics[$rule['metric']] === null) continue;
            $value = $metrics[$rule['metric']]; $threshold = (float) $rule['threshold'];
            $trigger = $rule['comparator'] === 'gt' ? $value > $threshold : $value < $threshold;
            if (!$trigger) continue;
            $member = self::adminRecipient((int) $rule['id_member']);
            if (!$member) continue;
            if (!sendmail($member['email_address'], 'Community Insights threshold alert',
                'Your Community Insights alert triggered. Metric: ' . $rule['metric'] . "\nValue: " . $value .
                "\nThreshold: " . $rule['comparator'] . ' ' . $threshold . "\n\nReview the analytics dashboard for details."))
                continue;
            $smcFunc['db_query']('', 'UPDATE {db_prefix}ci_alert_rules SET last_triggered={int:now} WHERE id_rule={int:id}',
              array('now' => $now, 'id' => (int) $rule['id_rule']));
        }
    }
}
