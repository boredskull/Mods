<?php
/**
 * Community Insights 1.1.x - reporting, automation and historical analytics.
 * All report routes recheck SMF permissions and visible board scope.
 * @license ISC
 */
if (!defined('SMF'))
    die('No direct access...');

class CommunityInsightsAdvanced
{
    public static function featureList()
    {
        // Each entry is [permission, display label]. Use only identifiers, never SQL fragments from requests.
        return array(
            'content' => array('ci_core', 'Content and engagement'),
            'response' => array('ci_core', 'Response times'),
            'scoring' => array('ci_core', 'Topic engagement rankings'),
            'trending' => array('ci_core', 'Trending discussions'),
            'heatmap' => array('ci_core', 'Posting heatmap (UTC)'),
            'compare' => array('ci_core', 'Board comparison'),
            'onboarding' => array('ci_members', 'New member onboarding'),
            'retention' => array('ci_members', 'Retention by cohort'),
            'contributions' => array('ci_members', 'Helpful contributors'),
            'modtrends' => array('ci_moderation', 'Moderation trends'),
            'snapshots' => array('ci_core', 'Daily historical snapshots'),
        );
    }

    public static function availableFeatures()
    {
        $out = array();
        foreach (self::featureList() as $id => $config)
            if (CommunityInsights::can($config[0]))
                $out[$id] = $config[1];
        $extra = array();
        call_integration_hook('integrate_ci_report_types', array(&$extra));
        foreach ((array) $extra as $id => $config)
            if (preg_match('/^[a-z][a-z0-9_]{0,31}$/D', (string) $id)
                && is_array($config) && !empty($config['label']) && !empty($config['permission'])
                && CommunityInsights::can($config['permission']) && isset($config['callback']) && is_callable($config['callback']) && !isset($out[$id]))
                $out[$id] = strip_tags((string) $config['label']);
        return $out;
    }

    public static function features($available = null)
    {
        return array_merge(array('overview' => 'Community overview', 'smf' => 'SMF forum totals', 'activity' => 'Activity trends',
            'popular' => 'Most viewed topics', 'discussion' => 'Discussion health', 'boards' => 'Board performance',
            'members' => 'Member engagement', 'moderation' => 'Moderation workload'), $available === null ? self::availableFeatures() : $available);
    }

    /** Every report this member may open. */
    public static function allowedFeatures()
    {
        $out = array();
        $available = self::availableFeatures();
        $widgets = CommunityInsights::allowedWidgets();
        foreach (self::features($available) as $id => $label)
            if (isset($available[$id]) || in_array($id, $widgets, true))
                $out[$id] = $label;
        return $out;
    }

    public static function allowed($id)
    {
        if (isset(self::featureList()[$id]))
            return CommunityInsights::can(self::featureList()[$id][0]);
        if (in_array($id, CommunityInsights::$reports, true))
            return in_array($id, CommunityInsights::allowedWidgets(), true);
        return isset(self::availableFeatures()[$id]);
    }

    public static function calculate($type, $dates, $options = array())
    {
        if (!self::allowed($type))
            return array();
        if (in_array($type, CommunityInsights::$reports, true))
            return CommunityInsights::censored($type, CommunityInsights::cached($type, $dates, function () use ($type, $dates) { return call_user_func(array('CommunityInsights', $type), $dates); }));
        $method = 'report_' . $type;
        if (isset(self::featureList()[$type]) && method_exists(__CLASS__, $method))
        {
            // Only the board comparison has an option that changes the result.
            $name = $type;
            if ($type === 'compare')
                $name .= ':' . implode(',', self::chosenBoards($options));
            $data = CommunityInsights::cached($name, $dates, function () use ($method, $dates, $options) {
                return call_user_func(array(__CLASS__, $method), $dates, $options);
            });
            if (!empty($data['topics']) && is_array($data['topics']))
                $data['topics'] = CommunityInsights::prepareTopics($data['topics']);
            return $data;
        }
        $extra = array();
        call_integration_hook('integrate_ci_report_types', array(&$extra));
        if (isset($extra[$type]) && is_array($extra[$type]) && !empty($extra[$type]['permission']) && CommunityInsights::can($extra[$type]['permission'])
            && isset($extra[$type]['callback']) && is_callable($extra[$type]['callback']))
            return self::sanitizeExternal(call_user_func($extra[$type]['callback'], $dates, $options));
        return array();
    }

    /** Limit untrusted provider data to bounded scalar aggregates (never HTML). */
    public static function sanitizeExternal($data)
    {
        global $smcFunc;
        if (!is_array($data))
            return array();
        $out = array();
        foreach (array_slice($data, 0, 100, true) as $k => $value)
        {
            if (!is_scalar($value))
                continue;
            $label = $smcFunc['substr'](strip_tags((string) $k), 0, 80);
            $out[$label] = is_numeric($value) ? (float) $value : $smcFunc['substr'](strip_tags((string) $value), 0, 180);
        }
        return $out;
    }

    /** Third-party charts: at most four safe numeric series per report, no raw HTML. */
    public static function chartExtensions($reportType, $dates)
    {
        global $smcFunc;
        $requested = array();
        call_integration_hook('integrate_ci_report_charts', array(&$requested, $reportType, $dates));
        $out = array();
        foreach (array_slice((array) $requested, 0, 4) as $chart)
        {
            if (!is_array($chart) || empty($chart['title']) || empty($chart['points']) || !is_array($chart['points'])) continue;
            $points = array();
            foreach (array_slice($chart['points'], 0, 48) as $label => $value)
            {
                if (!is_scalar($value) || !is_numeric($value) || !is_finite((float) $value)) continue;
                $points[$smcFunc['substr'](strip_tags((string) $label), 0, 32)] = max(0, (float) $value);
            }
            if ($points)
                $out[] = array('title' => $smcFunc['substr'](strip_tags((string) $chart['title']), 0, 80), 'points' => $points);
        }
        return $out;
    }

    /** Use the dashboard's date boundaries for every saved and detailed report. */
    public static function dateParams($options)
    {
        return CommunityInsights::dateParams($options);
    }

    public static function report_content($dates)
    {
        $scope = CommunityInsights::postScope($dates['start'], $dates['end']);
        $summary = CommunityInsights::first('SELECT COUNT(*) AS posts, COUNT(DISTINCT m.id_topic) AS active_topics,
            COUNT(DISTINCT CASE WHEN m.id_member > 0 THEN m.id_member END) AS contributors
            FROM {db_prefix}messages AS m
            WHERE ' . $scope['where'], $scope['params']);
        $parts = CommunityInsights::cachedMany(array(
            'boards' => function () use ($dates) { return CommunityInsights::boards($dates); },
            'activity' => function () use ($dates) { return CommunityInsights::activity($dates); },
        ), $dates);
        return array('posts' => (int) $summary['posts'], 'active_topics' => (int) $summary['active_topics'],
            'contributors' => (int) $summary['contributors'], 'board_performance' => $parts['boards'], 'activity' => $parts['activity']);
    }

    public static function report_response($dates)
    {
        $scope = CommunityInsights::scope($dates);
        $params = $scope['params'];
        $params['limit'] = 2000;
        // Only the first external reply counts; guest starters are compared by poster name.
        $rows = CommunityInsights::read('SELECT t.id_topic, fm.poster_time AS started,
            (SELECT MIN(r.poster_time) FROM {db_prefix}messages AS r
                WHERE r.id_topic = t.id_topic AND r.id_msg != t.id_first_msg AND r.approved = {int:approved}
                AND r.poster_time BETWEEN fm.poster_time AND {int:end}
                AND (CASE WHEN t.id_member_started > 0 THEN r.id_member != t.id_member_started
                  ELSE r.poster_name != fm.poster_name END)) AS first_response
            FROM {db_prefix}topics AS t
            JOIN {db_prefix}messages AS fm ON (fm.id_msg = t.id_first_msg)
            WHERE ' . $scope['where'] . ' AND fm.poster_time BETWEEN {int:start} AND {int:end}' . CommunityInsights::idRange('t.id_first_msg', $dates['start'], $dates['end']) . '
            ORDER BY t.id_first_msg DESC LIMIT {int:limit}', $params);
        $durations = array(); $bins = array(); $responded = 0;
        foreach ($rows as $r)
        {
            $day = gmdate('Y-m-d', (int) $r['started']);
            if (!isset($bins[$day])) $bins[$day] = array('started' => 0, 'responded' => 0, 'hours_sum' => 0);
            $bins[$day]['started']++;
            if ($r['first_response'] !== null && (int) $r['first_response'] >= (int) $r['started'])
            {
                $hours = ((int) $r['first_response'] - (int) $r['started']) / 3600;
                $durations[] = $hours; $responded++; $bins[$day]['responded']++; $bins[$day]['hours_sum'] += $hours;
            }
        }
        sort($durations, SORT_NUMERIC); $n = count($durations);
        $median = $n ? ($durations[(int) floor(($n - 1) / 2)] + $durations[(int) floor($n / 2)]) / 2 : 0;
        ksort($bins);
        foreach ($bins as &$v) $v['average_hours'] = $v['responded'] ? round($v['hours_sum'] / $v['responded'], 2) : null;
        unset($v);
        return array('topics_analysed' => count($rows), 'replied' => $responded, 'average_hours' => $n ? round(array_sum($durations) / $n, 2) : null,
            'median_hours' => $n ? round($median, 2) : null, 'daily' => $bins,
            'sample_limit' => 2000, 'sampled' => count($rows) >= 2000);
    }

    /** Relative 0-100 scoring within the displayed candidate set, not universal performance. */
    public static function report_scoring($dates)
    {
        $scope = CommunityInsights::scope($dates); $p = $scope['params']; $p['limit'] = 75;
        // Replies and contributors are limited to the selected report end;
        // SMF does not retain historical per-topic view totals, so views remain
        // an explicitly live signal rather than an invented historical count.
        // Pick the topics first, so only their replies are read.
        $recent = CommunityInsights::read('SELECT t.id_topic
            FROM {db_prefix}topics AS t
            JOIN {db_prefix}messages AS fm ON (fm.id_msg = t.id_first_msg)
            WHERE ' . $scope['where'] . ' AND fm.poster_time BETWEEN {int:start} AND {int:end}'
            . CommunityInsights::idRange('t.id_first_msg', $dates['start'], $dates['end']) . '
            ORDER BY t.id_first_msg DESC LIMIT {int:limit}', $p);
        $p['topics'] = $recent ? array_map('intval', array_column($recent, 'id_topic')) : array(0);
        $rows = CommunityInsights::read('SELECT t.id_topic, fm.subject, b.name AS board_name,
            t.num_views,
            SUM(CASE WHEN m.id_msg != t.id_first_msg THEN 1 ELSE 0 END) AS num_replies,
            COUNT(DISTINCT CASE WHEN m.id_member > 0 THEN m.id_member ELSE NULL END) AS contributors
            FROM {db_prefix}topics AS t JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
            JOIN {db_prefix}messages AS fm ON (fm.id_msg = t.id_first_msg)
            LEFT JOIN {db_prefix}messages AS m ON (m.id_topic = t.id_topic AND m.approved = {int:approved}
                AND m.poster_time BETWEEN fm.poster_time AND {int:end})
            WHERE t.id_topic IN ({array_int:topics})
            GROUP BY t.id_topic, t.id_first_msg, fm.subject, b.name, t.num_views
            ORDER BY t.id_first_msg DESC', $p);
        global $modSettings;
        $wReplies = isset($modSettings['ci_score_replies']) ? (int) $modSettings['ci_score_replies'] : 2;
        $wContributors = isset($modSettings['ci_score_contributors']) ? (int) $modSettings['ci_score_contributors'] : 4;
        $wViews = isset($modSettings['ci_score_views']) ? (int) $modSettings['ci_score_views'] : 3;
        $max = 0;
        foreach ($rows as &$r)
        {
            $r['raw_score'] = round($wReplies * (int) $r['num_replies'] + $wContributors * max(0, (int) $r['contributors']) + $wViews * log(1 + (int) $r['num_views']), 3);
            $max = max($max, $r['raw_score']);
        }
        unset($r);
        foreach ($rows as &$r) { $r['score'] = $max > 0 ? (int) round(100 * $r['raw_score'] / $max) : 0; unset($r['raw_score']); }
        unset($r);
        usort($rows, function ($a, $b) { return $b['score'] <=> $a['score']; });
        return array('formula' => 'Relative score: ' . $wReplies . '×replies + ' . $wContributors . '×contributors + ' . $wViews . '×ln(1+views), normalised to 0–100 among up to 75 recent topics',
            'topics' => array_slice($rows, 0, 25), 'note' => 'Replies and contributors are measured through the selected end date. Topic views are current totals because SMF does not retain historical per-topic view counts.');
    }

    /** Compare equal adjacent windows *within* the selected reporting range. */
    public static function report_trending($dates)
    {
        $p = array();
        // The normal case uses two 24-hour windows ending at the selected
        // period's end, not at the server's current time. Shorter custom ranges
        // use equal halves so neither comparison leaks outside the selection.
        $span = max(1, (int) $dates['end'] - (int) $dates['start'] + 1);
        if ($span < 2)
            return array('window' => 'Not enough time in the selected range', 'topics' => array());
        $seconds = min(86400, (int) floor($span / 2));
        $p['recent'] = (int) $dates['end'] - $seconds + 1;
        $p['previous'] = $p['recent'] - $seconds;
        $p['end'] = (int) $dates['end'];
        $scope = CommunityInsights::postScope($p['previous'], $p['end']);
        $rows = CommunityInsights::read('SELECT m.id_topic,
            SUM(CASE WHEN m.poster_time >= {int:recent} THEN 1 ELSE 0 END) AS last24,
            SUM(CASE WHEN m.poster_time < {int:recent} THEN 1 ELSE 0 END) AS previous24
            FROM {db_prefix}messages AS m
            WHERE ' . $scope['where'] . '
            GROUP BY m.id_topic
            HAVING SUM(CASE WHEN m.poster_time >= {int:recent} THEN 1 ELSE 0 END) > 0
            ORDER BY last24 DESC, m.id_topic LIMIT {int:limit}', $scope['params'] + array('recent' => $p['recent'], 'limit' => 30));
        if ($rows)
        {
            // Names for the thirty that are shown.
            $names = array();
            foreach (CommunityInsights::read('SELECT t.id_topic, fm.subject, b.name AS board_name
                FROM {db_prefix}topics AS t JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
                JOIN {db_prefix}messages AS fm ON (fm.id_msg = t.id_first_msg)
                WHERE t.id_topic IN ({array_int:topics})', array('topics' => array_map('intval', array_column($rows, 'id_topic')))) as $r)
                $names[(int) $r['id_topic']] = $r;
            foreach ($rows as $i => $r)
                if (isset($names[(int) $r['id_topic']]))
                    $rows[$i] = $names[(int) $r['id_topic']] + $r;
                else
                    unset($rows[$i]);
            $rows = array_values($rows);
        }
        foreach ($rows as &$r) { $r['momentum'] = (int) $r['last24'] - (int) $r['previous24']; } unset($r);
        usort($rows, function ($a, $b) { return $b['momentum'] <=> $a['momentum']; });
        $label = $seconds === 86400 ? '24 hours' : ($seconds % 3600 === 0 ? ($seconds / 3600) . ' hours' : $seconds . ' seconds');
        return array('window' => 'Final ' . $label . ' versus preceding equal window within selected period', 'topics' => $rows);
    }

    public static function report_heatmap($dates)
    {
        $scope = CommunityInsights::postScope($dates['start'], $dates['end']);
        // Hours since Thursday 00:00 UTC, which is when the count of seconds started.
        $rows = CommunityInsights::read('SELECT (m.poster_time % 604800 - m.poster_time % 3600) AS slot, COUNT(*) AS posts
            FROM {db_prefix}messages AS m
            WHERE ' . $scope['where'] . '
            GROUP BY m.poster_time % 604800 - m.poster_time % 3600', $scope['params']);
        $out = array_fill(0, 7, array_fill(0, 24, 0));
        foreach ($rows as $r)
        {
            $hour = intdiv((int) $r['slot'], 3600);
            $out[(intdiv($hour, 24) + 3) % 7][$hour % 24] += (int) $r['posts'];
        }
        return array('timezone' => 'UTC', 'weekdays' => $out);
    }

    /** Up to five boards picked for the comparison. */
    private static function chosenBoards($options)
    {
        $boards = isset($options['boards']) && is_array($options['boards']) ? array_filter($options['boards'], 'is_scalar') : array();
        return array_slice(array_values(array_unique(array_filter(array_map('intval', $boards)))), 0, 5);
    }

    public static function report_compare($dates, $options = array())
    {
        $selected = self::chosenBoards($options);
        $period = $dates['end'] - $dates['start'] + 1;
        $before = max(0, $dates['start'] - $period);
        $see = CommunityInsights::boardCondition('m.id_board', !empty($selected));
        if ($selected)
            $see .= ' AND m.id_board IN (' . implode(', ', $selected) . ')';
        // This period's posts, and the number in the one before it.
        $totals = array();
        foreach (CommunityInsights::read('SELECT m.id_board,
            SUM(CASE WHEN m.poster_time >= {int:start} THEN 1 ELSE 0 END) AS posts,
            SUM(CASE WHEN m.poster_time < {int:start} THEN 1 ELSE 0 END) AS previous_posts,
            COUNT(DISTINCT CASE WHEN m.poster_time >= {int:start} THEN m.id_topic ELSE NULL END) AS active_topics,
            COUNT(DISTINCT CASE WHEN m.poster_time >= {int:start} AND m.id_member > 0 THEN m.id_member ELSE NULL END) AS contributors
            FROM {db_prefix}messages AS m
            WHERE m.approved = {int:approved} AND ' . $see . '
                AND m.id_topic NOT IN (SELECT ut.id_topic FROM {db_prefix}topics AS ut WHERE ut.approved != {int:approved})
                AND m.poster_time BETWEEN {int:before} AND {int:end}' . CommunityInsights::idRange('m.id_msg', $before, $dates['end']) . '
            GROUP BY m.id_board', array('approved' => 1, 'before' => $before, 'start' => (int) $dates['start'], 'end' => (int) $dates['end'])) as $r)
            $totals[(int) $r['id_board']] = $r;
        // Quiet boards count too: they have no posts.
        $rows = $previous = array();
        foreach (CommunityInsights::read('SELECT b.id_board, b.name FROM {db_prefix}boards AS b
            WHERE ' . str_replace('m.id_board', 'b.id_board', $see) . '
            ORDER BY b.board_order') as $r)
        {
            $id = (int) $r['id_board'];
            $row = array('id_board' => $id, 'name' => $r['name']);
            foreach (array('posts', 'active_topics', 'contributors') as $column)
                $row[$column] = isset($totals[$id]) ? (int) $totals[$id][$column] : 0;
            $previous[$id] = isset($totals[$id]) ? (int) $totals[$id]['previous_posts'] : 0;
            $rows[] = $row;
        }
        $order = array_flip(array_column($rows, 'id_board'));
        usort($rows, function ($a, $b) use ($order) { return $b['posts'] <=> $a['posts'] ?: $order[$a['id_board']] <=> $order[$b['id_board']]; });
        $rows = array_slice($rows, 0, 5);
        $responseRates = array();
        if ($rows)
        {
            $responseParams = array('boards' => array_map('intval', array_column($rows, 'id_board')),
                'approved' => 1, 'start' => (int) $dates['start'],
                'end' => (int) $dates['end'],
                'mature' => max(0, (int) $dates['end'] - 3600 * 48), 'seconds' => 3600 * 48);
            $responseRows = CommunityInsights::read('SELECT t.id_board, COUNT(*) AS eligible,
                SUM(CASE WHEN EXISTS (SELECT 1 FROM {db_prefix}messages AS reply
                    WHERE reply.id_topic = t.id_topic AND reply.id_msg != t.id_first_msg
                    AND reply.approved = {int:approved}
                    AND reply.poster_time BETWEEN first_msg.poster_time AND {int:end}
                    AND reply.poster_time <= first_msg.poster_time + {int:seconds}
                    AND (CASE WHEN t.id_member_started > 0 THEN reply.id_member != t.id_member_started
                              ELSE reply.poster_name != first_msg.poster_name END))
                    THEN 1 ELSE 0 END) AS responded
                FROM {db_prefix}topics AS t
                JOIN {db_prefix}messages AS first_msg ON (first_msg.id_msg = t.id_first_msg)
                WHERE t.approved = {int:approved}
                    AND t.id_board IN ({array_int:boards})
                    AND first_msg.poster_time BETWEEN {int:start} AND {int:mature}' . CommunityInsights::idRange('t.id_first_msg', $dates['start'], max($dates['start'], $responseParams['mature'])) . '
                GROUP BY t.id_board', $responseParams);
            foreach ($responseRows as $r)
                $responseRates[(int) $r['id_board']] = (int) $r['eligible'] > 0 ? round(100 * (int) $r['responded'] / (int) $r['eligible'], 1) : null;
        }
        foreach ($rows as &$row)
        {
            $old = isset($previous[(int) $row['id_board']]) ? $previous[(int) $row['id_board']] : 0;
            $row['previous_posts'] = $old;
            $row['change_pct'] = $old ? round(((int) $row['posts'] - $old) * 100 / $old, 1) : null;
            $row['response_rate_pct'] = isset($responseRates[(int) $row['id_board']]) ? $responseRates[(int) $row['id_board']] : null;
        }
        unset($row);
        return array('boards' => $rows, 'note' => 'Board selection is limited to five visible boards. Change compares matching date ranges; response rate is first external reply within 48 hours.');
    }

    public static function report_onboarding($dates)
    {
        $p = array('start' => $dates['start'], 'end' => min(time(), $dates['end']), 'active' => 1, 'limit' => 500);
        $members = CommunityInsights::read('SELECT id_member, date_registered FROM {db_prefix}members
            WHERE is_activated = {int:active} AND date_registered BETWEEN {int:start} AND {int:end}
            ORDER BY date_registered DESC LIMIT {int:limit}', $p);
        if (!$members) return array('joined' => 0, 'first_post' => 0, 'first_topic' => 0, 'replied_to' => 0, 'regular_contributors' => 0, 'sampled' => false);
        $ids = array_column($members, 'id_member');
        $p['ids'] = $ids;
        // Count first post/topic and an external response, without displaying private message text.
        $rows = CommunityInsights::read('SELECT m.id_member,
            COUNT(*) AS posts, SUM(CASE WHEN m.id_msg = t.id_first_msg THEN 1 ELSE 0 END) AS topics,
            SUM(CASE WHEN m.id_msg = t.id_first_msg AND EXISTS
                (SELECT 1 FROM {db_prefix}messages AS r WHERE r.id_topic = t.id_topic AND r.approved = {int:active}
                AND r.poster_time BETWEEN m.poster_time AND {int:end}
                AND r.id_member != m.id_member AND r.id_msg != m.id_msg) THEN 1 ELSE 0 END) AS topics_replied
            FROM {db_prefix}messages AS m JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
            WHERE m.id_member IN ({array_int:ids}) AND m.approved = {int:active} AND t.approved = {int:active} AND ' . CommunityInsights::boardCondition('m.id_board', true) . '
              AND m.poster_time BETWEEN {int:start} AND {int:end}' . CommunityInsights::idRange('m.id_msg', $p['start'], $p['end']) . '
            GROUP BY m.id_member', $p);
        $first = 0; $topics = 0; $replied = 0; $regular = 0;
        foreach ($rows as $r) { if ($r['posts']) $first++; if ($r['topics']) $topics++; if ($r['topics_replied']) $replied++; if ((int) $r['posts'] >= 5) $regular++; }
        return array('joined' => count($members), 'first_post' => $first, 'first_topic' => $topics,
            'replied_to' => $replied, 'regular_contributors' => $regular, 'sampled' => count($members) >= 500, 'note' => 'Only activity in boards you can access is counted. Most recent 500 activated signups maximum.');
    }

    public static function report_retention($dates)
    {
        $cohorts = array();
        $end = min($dates['end'], time());
        $firstMonth = new DateTimeImmutable(gmdate('Y-m-01 00:00:00', $end), new DateTimeZone('UTC'));
        $months = array();
        $ids = array();
        for ($i = 0; $i < 6; $i++)
        {
            $monthStart = $firstMonth->modify('-' . $i . ' months');
            // A partial month must not include registrations made after the selected report end date.
            $months[$i] = CommunityInsights::read('SELECT id_member, date_registered FROM {db_prefix}members
                WHERE is_activated = {int:active} AND date_registered BETWEEN {int:start} AND {int:finish}
                ORDER BY id_member DESC LIMIT {int:limit}', array('start' => $monthStart->getTimestamp(),
                    'finish' => min($end, $monthStart->modify('+1 month')->getTimestamp() - 1), 'active' => 1, 'limit' => 250));
            foreach ($months[$i] as $m)
                $ids[] = (int) $m['id_member'];
            $cohorts[$i] = array('month' => $monthStart->format('Y-m-01'), 'members_sampled' => count($months[$i]), 'sampled' => count($months[$i]) >= 250,
                'day7' => 0, 'day30' => 0, 'day90' => 0, 'eligible7' => 0, 'eligible30' => 0, 'eligible90' => 0);
            $first = $monthStart->getTimestamp();
        }
        // The database works out who came back, for all six months together.
        $returned = array();
        if ($ids)
            foreach (CommunityInsights::read('SELECT m.id_member,
                MAX(CASE WHEN m.poster_time BETWEEN mem.date_registered + 86400 AND mem.date_registered + 604800 THEN 1 ELSE 0 END) AS day7,
                MAX(CASE WHEN m.poster_time BETWEEN mem.date_registered + 1987200 AND mem.date_registered + 2592000 THEN 1 ELSE 0 END) AS day30,
                MAX(CASE WHEN m.poster_time BETWEEN mem.date_registered + 7171200 AND mem.date_registered + 7776000 THEN 1 ELSE 0 END) AS day90
                FROM {db_prefix}members AS mem JOIN {db_prefix}messages AS m ON (m.id_member = mem.id_member)
                WHERE mem.id_member IN ({array_int:ids}) AND m.approved = {int:active} AND ' . CommunityInsights::boardCondition('m.id_board', true) . '
                    AND m.id_topic NOT IN (SELECT ut.id_topic FROM {db_prefix}topics AS ut WHERE ut.approved != {int:active})
                    AND m.poster_time BETWEEN {int:start} AND {int:end}' . CommunityInsights::idRange('m.id_msg', $first, $end) . '
                GROUP BY m.id_member', array('ids' => $ids, 'active' => 1, 'start' => $first, 'end' => $end)) as $r)
                $returned[(int) $r['id_member']] = $r;
        foreach ($months as $i => $members)
            foreach ($members as $m)
                foreach (array(7, 30, 90) as $days)
                {
                    if ((int) $m['date_registered'] + $days * 86400 > $end) continue;
                    $cohorts[$i]['eligible' . $days]++;
                    if (!empty($returned[(int) $m['id_member']]['day' . $days]))
                        $cohorts[$i]['day' . $days]++;
                }
        return array('cohorts' => $cohorts, 'note' => 'Retention means an approved post after the first 24 hours, in the seven-day window ending on day 7, 30, or 90. Historical ranges are evaluated as at their selected end date. Up to 250 registered members per month.');
    }

    public static function report_contributions($dates)
    {
        $scope = CommunityInsights::scope($dates); $p = $scope['params']; $p['limit'] = 20;
        $rows = CommunityInsights::read('SELECT m.id_member, mem.real_name, COUNT(*) AS external_replies,
            COUNT(DISTINCT t.id_topic) AS discussions_helped
            FROM {db_prefix}messages AS m
            JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
            JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
            WHERE ' . $scope['where'] . ' AND m.approved = {int:approved}
              AND m.id_msg != t.id_first_msg AND m.id_member != t.id_member_started
              AND m.poster_time BETWEEN {int:start} AND {int:end}' . CommunityInsights::idRange('m.id_msg', $dates['start'], $dates['end']) . '
            GROUP BY m.id_member, mem.real_name
            ORDER BY discussions_helped DESC, external_replies DESC, m.id_member LIMIT {int:limit}', $p);
        return array('members' => $rows, 'note' => 'Helpful contribution here means a reply to someone else’s topic, not a quality judgement.');
    }

    public static function report_modtrends($dates)
    {
        $params = array('start' => $dates['start'], 'end' => $dates['end']);
        $rows = CommunityInsights::read('SELECT FLOOR(r.time_started / 86400) AS day,
            COUNT(*) AS reports, SUM(CASE WHEN r.closed = 1 THEN 1 ELSE 0 END) AS currently_closed,
            AVG(CASE WHEN r.closed = 1 THEN GREATEST(0, r.time_updated - r.time_started) ELSE NULL END) AS last_update_seconds
            FROM {db_prefix}log_reported AS r
            WHERE ' . CommunityInsights::boardCondition('r.id_board', true) . ' AND r.time_started BETWEEN {int:start} AND {int:end}
            GROUP BY FLOOR(r.time_started / 86400) ORDER BY day ASC', $params, true);
        $out = array(); $total = 0; $closed = 0;
        foreach ($rows as $r)
        {
            $total += (int) $r['reports']; $closed += (int) $r['currently_closed'];
            $out[] = array('day' => gmdate('Y-m-d', (int) $r['day'] * 86400), 'reports' => (int) $r['reports'],
                'currently_closed' => (int) $r['currently_closed'], 'average_time_to_last_update_hours' => $r['last_update_seconds'] !== null ? round($r['last_update_seconds'] / 3600, 1) : null);
        }
        return array('reports' => $total, 'currently_closed' => $closed, 'daily' => $out,
            'note' => 'Time to last update is a proxy only; SMF does not separately record an exact report-closure timestamp.');
    }

    public static function report_snapshots($dates)
    {
        // Historical snapshots must be filtered by CURRENT board visibility.
        $rows = CommunityInsights::read('SELECT s.day_utc, SUM(s.posts) AS posts, SUM(s.topics) AS topics
            FROM {db_prefix}ci_snapshots AS s
            WHERE ' . CommunityInsights::boardCondition('s.id_board', true) . ' AND s.day_utc BETWEEN {int:start} AND {int:end}
            GROUP BY s.day_utc ORDER BY s.day_utc', array('start' => (int) floor($dates['start'] / 86400), 'end' => (int) floor($dates['end'] / 86400)));
        foreach ($rows as &$r) $r['date'] = gmdate('Y-m-d', (int) $r['day_utc'] * 86400); unset($r);
        return array('daily' => $rows, 'note' => 'Daily UTC snapshots begin accumulating after installation. Historical days are not fabricated or backfilled.');
    }

    public static function reportRecord($id)
    {
        global $user_info;
        if ($id <= 0) return array();
        return CommunityInsights::first('SELECT id_report, id_member, title, report_type, options, created, updated
          FROM {db_prefix}ci_reports WHERE id_report = {int:report} AND id_member = {int:member}',
          array('report' => (int) $id, 'member' => (int) $user_info['id']));
    }

    public static function savedReports()
    {
        global $user_info;
        return CommunityInsights::read('SELECT id_report, title, report_type, options, created, updated
          FROM {db_prefix}ci_reports WHERE id_member = {int:member} ORDER BY updated DESC LIMIT 100', array('member' => (int) $user_info['id']));
    }

    public static function saveReport()
    {
        global $smcFunc, $user_info;
        checkSession('post'); validateToken('ci_report');
        if (!CommunityInsights::can('ci_view')) fatal_lang_error('ci_bad_request', false);
        $id = !empty($_POST['id_report']) ? (int) $_POST['id_report'] : 0;
        if ($id && !self::reportRecord($id)) fatal_lang_error('ci_bad_request', false);
        $type = isset($_POST['report_type']) ? (string) $_POST['report_type'] : '';
        if (!self::allowed($type)) fatal_lang_error('ci_bad_request', false);
        $title = preg_replace('/[\x00-\x1f\x7f]+/', ' ', trim(strip_tags(isset($_POST['title']) ? (string) $_POST['title'] : '')));
        if ($title === '' || $smcFunc['strlen']($title) > 120) fatal_lang_error('ci_bad_request', false);
        $options = array('days' => isset($_POST['days']) ? (int) $_POST['days'] : 30,
            'from' => isset($_POST['from']) ? (string) $_POST['from'] : '', 'to' => isset($_POST['to']) ? (string) $_POST['to'] : '',
            'boards' => isset($_POST['boards']) && is_array($_POST['boards']) ? array_slice(array_values(array_unique(array_map('intval', $_POST['boards']))), 0, 5) : array());
        $options['days'] = in_array($options['days'], array(7,30,90,365), true) ? $options['days'] : 30;
        // Persist only validated calendar inputs.
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $options['from']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $options['to'])) { $options['from'] = ''; $options['to'] = ''; }
        if ($id)
            $smcFunc['db_query']('', 'UPDATE {db_prefix}ci_reports SET title = {string:title}, report_type = {string:type},
              options = {string:options}, updated = {int:now} WHERE id_report = {int:id} AND id_member = {int:member}',
              array('title' => $title, 'type' => $type, 'options' => json_encode($options), 'now' => time(), 'id' => $id, 'member' => (int) $user_info['id']));
        else
            $smcFunc['db_insert']('insert', '{db_prefix}ci_reports',
              array('id_member' => 'int', 'title' => 'string-120', 'report_type' => 'string-32', 'options' => 'string', 'created' => 'int', 'updated' => 'int'),
              array((int) $user_info['id'], $title, $type, json_encode($options), time(), time()), array('id_report'));
        redirectexit('action=communityinsights;sa=saved');
    }

    public static function deleteReport()
    {
        global $smcFunc, $user_info;
        checkSession('post'); validateToken('ci_report');
        $id = isset($_POST['id_report']) ? (int) $_POST['id_report'] : 0;
        if (!self::reportRecord($id)) fatal_lang_error('ci_bad_request', false);
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}ci_schedules WHERE id_report = {int:id} AND id_member = {int:member}', array('id' => $id, 'member' => (int) $user_info['id']));
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}ci_reports WHERE id_report = {int:id} AND id_member = {int:member}', array('id' => $id, 'member' => (int) $user_info['id']));
        redirectexit('action=communityinsights;sa=saved');
    }

    public static function recordExport($type, $format, $dates, $reportId = 0)
    {
        global $smcFunc, $user_info;
        $smcFunc['db_insert']('insert', '{db_prefix}ci_export_history',
            array('id_member' => 'int', 'id_report' => 'int', 'report_type' => 'string-32', 'format' => 'string-8', 'range_start' => 'int', 'range_end' => 'int', 'exported' => 'int'),
            array((int) $user_info['id'], (int) $reportId, $type, $format, $dates['start'], $dates['end'], time()), array('id_export'));
    }

    public static function exportHistory()
    {
        global $user_info;
        return CommunityInsights::read('SELECT id_export, id_report, report_type, format, range_start, range_end, exported
          FROM {db_prefix}ci_export_history WHERE id_member = {int:member} ORDER BY id_export DESC LIMIT 100', array('member' => (int) $user_info['id']));
    }

    public static function schedules()
    {
        global $user_info;
        return CommunityInsights::read('SELECT s.id_schedule, s.id_report, r.title, s.frequency, s.next_send, s.enabled
          FROM {db_prefix}ci_schedules AS s JOIN {db_prefix}ci_reports AS r ON (r.id_report = s.id_report)
          WHERE s.id_member = {int:member} ORDER BY s.id_schedule DESC', array('member' => (int) $user_info['id']));
    }

    public static function saveSchedule()
    {
        global $smcFunc, $user_info;
        if (!allowedTo('admin_forum')) fatal_lang_error('ci_bad_request', false);
        checkSession('post'); validateToken('ci_automation');
        $id = isset($_POST['id_report']) ? (int) $_POST['id_report'] : 0;
        $row = self::reportRecord($id);
        if (!$row || !self::allowed($row['report_type'])) fatal_lang_error('ci_bad_request', false);
        $freq = isset($_POST['frequency']) ? (string) $_POST['frequency'] : 'weekly';
        if (!in_array($freq, array('daily','weekly','monthly'), true)) fatal_lang_error('ci_bad_request', false);
        $existing = CommunityInsights::first('SELECT id_schedule FROM {db_prefix}ci_schedules WHERE id_report = {int:report} AND id_member = {int:member}',
          array('report' => $id, 'member' => (int) $user_info['id']));
        $next = time() + ($freq === 'daily' ? 86400 : ($freq === 'weekly' ? 604800 : 2592000));
        if ($existing)
            $smcFunc['db_query']('', 'UPDATE {db_prefix}ci_schedules SET frequency={string:freq}, next_send={int:next}, enabled={int:on}
              WHERE id_schedule={int:id} AND id_member={int:member}',
              array('freq' => $freq, 'next' => $next, 'on' => 1, 'id' => (int) $existing['id_schedule'], 'member' => (int) $user_info['id']));
        else
            $smcFunc['db_insert']('insert', '{db_prefix}ci_schedules',
              array('id_member' => 'int', 'id_report' => 'int', 'frequency' => 'string-12', 'next_send' => 'int', 'enabled' => 'int'),
              array((int) $user_info['id'], $id, $freq, $next, 1), array('id_schedule'));
        redirectexit('action=communityinsights;sa=automation');
    }

    public static function deleteSchedule()
    {
        global $smcFunc, $user_info;
        if (!allowedTo('admin_forum')) fatal_lang_error('ci_bad_request', false);
        checkSession('post'); validateToken('ci_automation');
        $id = isset($_POST['id_schedule']) ? (int) $_POST['id_schedule'] : 0;
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}ci_schedules WHERE id_schedule={int:id} AND id_member={int:member}',
          array('id' => $id, 'member' => (int) $user_info['id']));
        redirectexit('action=communityinsights;sa=automation');
    }

    public static function alertRules()
    {
        global $user_info;
        return CommunityInsights::read('SELECT id_rule, metric, comparator, threshold, enabled, last_triggered FROM {db_prefix}ci_alert_rules
           WHERE id_member={int:member} ORDER BY id_rule DESC', array('member' => (int) $user_info['id']));
    }

    public static function saveAlert()
    {
        global $smcFunc, $user_info;
        if (!allowedTo('admin_forum')) fatal_lang_error('ci_bad_request', false);
        checkSession('post'); validateToken('ci_alert');
        $metric = isset($_POST['metric']) ? (string) $_POST['metric'] : '';
        $comparison = isset($_POST['comparator']) ? (string) $_POST['comparator'] : '';
        if (!in_array($metric, array('posts_day', 'topics_day', 'posts_change_pct', 'posts_drop_pct', 'new_members_day', 'unanswered_topics', 'open_reports'), true)
            || !in_array($comparison, array('gt','lt'), true)) fatal_lang_error('ci_bad_request', false);
        $threshold = isset($_POST['threshold']) ? (float) $_POST['threshold'] : -1;
        if (!is_finite($threshold) || $threshold < 0 || $threshold > 1000000) fatal_lang_error('ci_bad_request', false);
        $smcFunc['db_insert']('insert', '{db_prefix}ci_alert_rules',
          array('id_member' => 'int', 'metric' => 'string-32', 'comparator' => 'string-2', 'threshold' => 'float', 'enabled' => 'int', 'last_triggered' => 'int'),
          array((int) $user_info['id'], $metric, $comparison, $threshold, 1, 0), array('id_rule'));
        redirectexit('action=communityinsights;sa=alerts');
    }

    public static function deleteAlert()
    {
        global $smcFunc, $user_info;
        if (!allowedTo('admin_forum')) fatal_lang_error('ci_bad_request', false);
        checkSession('post'); validateToken('ci_alert');
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}ci_alert_rules WHERE id_rule={int:id} AND id_member={int:member}',
          array('id' => isset($_POST['id_rule']) ? (int) $_POST['id_rule'] : 0, 'member' => (int) $user_info['id']));
        redirectexit('action=communityinsights;sa=alerts');
    }

    public static function accessOverview()
    {
        return array('ci_view' => 'Open analytics dashboard', 'ci_core' => 'View general metrics', 'ci_members' => 'Member engagement and cohort analysis',
          'ci_moderation' => 'Moderation metrics', 'ci_integrations' => 'Provider metrics', 'ci_export' => 'Export permitted reports');
    }

}

/** Page controller for the expanded reporting suite. */
function CommunityInsightsAdvancedPage($sa)
{
    global $context, $txt, $scripturl, $user_info;
    if (!CommunityInsights::can('ci_view') || empty($user_info['id']))
        fatal_lang_error('ci_bad_request', false);

    $changes = array('save_report' => 'saveReport', 'delete_report' => 'deleteReport',
        'save_schedule' => 'saveSchedule', 'delete_schedule' => 'deleteSchedule',
        'save_alert' => 'saveAlert', 'delete_alert' => 'deleteAlert');
    if (isset($changes[$sa]))
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') fatal_lang_error('ci_bad_request', false);
        call_user_func(array('CommunityInsightsAdvanced', $changes[$sa]));
        return;
    }
    if (in_array($sa, array('automation','alerts','access'), true) && !allowedTo('admin_forum'))
        fatal_lang_error('ci_bad_request', false);

    // The second one uses the panels of the first.
    loadTemplate('CommunityInsights');
    loadTemplate('CommunityInsightsReports');
    loadCSSFile('communityinsights.css', array('minimize' => false), 'smf_communityinsights');
    $context['sub_template'] = 'ci_advanced';
    $context['page_title'] = $txt['ci_title'];
    $context['robot_no_index'] = true;
    $context['linktree'][] = array('name' => $txt['ci_title'], 'url' => $scripturl . '?action=communityinsights');
    $allowed = in_array($sa, array('report', 'reports'), true) ? CommunityInsightsAdvanced::allowedFeatures() : array();

    $report = array(); $options = $_GET;
    $type = isset($_GET['type']) ? (string) $_GET['type'] : 'content';
    if ($sa === 'report' && !empty($_GET['id']))
    {
        $report = CommunityInsightsAdvanced::reportRecord((int) $_GET['id']);
        if (!$report) fatal_lang_error('ci_bad_request', false);
        $type = $report['report_type'];
        $opts = json_decode($report['options'], true);
        $options = is_array($opts) ? $opts : array();
    }
    if (!isset($allowed[$type])) $type = key($allowed);
    if ($type === null) $type = '';
    foreach (array('from','to') as $field)
        if (isset($options[$field]) && !is_string($options[$field])) $options[$field] = '';
    $dates = CommunityInsightsAdvanced::dateParams($options);
    $data = $sa === 'report' && $type !== '' ? CommunityInsightsAdvanced::calculate($type, $dates, $options) : array();
    $boards = array();
    if ($sa === 'report' && $type === 'compare')
        $boards = CommunityInsights::read('SELECT b.id_board, b.name FROM {db_prefix}boards AS b
            WHERE {query_see_board} ORDER BY b.board_order ASC LIMIT 300');
    $context['ci_advanced'] = array(
        'sa' => $sa, 'types' => $allowed, 'report' => $report, 'type' => $type, 'options' => $options,
        'dates' => $dates, 'data' => $data, 'boards' => $boards,
        'charts' => $sa === 'report' && $type !== '' ? CommunityInsightsAdvanced::chartExtensions($type, $dates) : array(),
        'saved' => in_array($sa, array('saved','automation'), true) ? CommunityInsightsAdvanced::savedReports() : array(),
        'history' => $sa === 'history' ? CommunityInsightsAdvanced::exportHistory() : array(),
        'schedules' => $sa === 'automation' ? CommunityInsightsAdvanced::schedules() : array(),
        'alerts' => $sa === 'alerts' ? CommunityInsightsAdvanced::alertRules() : array(),
        'permissions' => CommunityInsightsAdvanced::accessOverview(),
        'can_export' => CommunityInsights::can('ci_export'), 'admin' => allowedTo('admin_forum'),
    );
    createToken('ci_report');
    createToken('ci_automation');
    createToken('ci_alert');
}

function CommunityInsightsExport()
{
    global $user_info;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !CommunityInsights::can('ci_export') || empty($user_info['id']))
        fatal_lang_error('ci_no_export', false);
    checkSession('post');
    validateToken('ci_report');
    $saved = array();
    $reportId = isset($_POST['id_report']) ? (int) $_POST['id_report'] : 0;
    if ($reportId)
    {
        $saved = CommunityInsightsAdvanced::reportRecord($reportId);
        if (!$saved) fatal_lang_error('ci_bad_request', false);
        $type = $saved['report_type'];
        $options = json_decode($saved['options'], true);
        $options = is_array($options) ? $options : array();
    }
    else
    {
        $type = isset($_POST['widget']) ? (string) $_POST['widget'] : '';
        $options = $_GET;
        if (isset($_POST['boards']) && is_array($_POST['boards']))
            $options['boards'] = array_slice(array_map('intval', $_POST['boards']), 0, 5);
    }
    if (!CommunityInsightsAdvanced::allowed($type)) fatal_lang_error('ci_bad_request', false);
    $format = isset($_POST['format']) ? (string) $_POST['format'] : 'csv';
    if (!in_array($format, array('csv', 'json'), true)) fatal_lang_error('ci_bad_request', false);
    $dates = $reportId ? CommunityInsightsAdvanced::dateParams($options) : CommunityInsights::dates();
    $dates = CommunityInsights::exportDates($dates, $_POST);
    if ($dates === null) fatal_lang_error('ci_bad_request', false);
    $data = CommunityInsightsAdvanced::calculate($type, $dates, $options);
    CommunityInsightsAdvanced::recordExport($type, $format, $dates, $reportId);
    while (ob_get_level()) ob_end_clean();
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, private');
    $name = 'community-insights-' . $type . '-' . gmdate('Ymd') . '.' . $format;
    header('Content-Disposition: attachment; filename="' . $name . '"');
    if ($format === 'json')
    {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(array('report' => $type, 'generated_utc' => gmdate('c'),
            'range_start' => gmdate('c', $dates['start']), 'range_end' => gmdate('c', $dates['end']),
            'data' => $data), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0));
        exit;
    }
    header('Content-Type: text/csv; charset=UTF-8');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    CommunityInsightsCsvRow($out, array('Community Insights', $type, gmdate('Y-m-d', $dates['start']), gmdate('Y-m-d', $dates['end'])));
    CommunityInsightsFlattenCsv($out, $data);
    fclose($out);
    exit;
}

/** Scalar CSV flattening keeps nested advanced reports exportable without executable formulas. */
function CommunityInsightsFlattenCsv($out, $data, $prefix = '', $depth = 0, &$count = 0)
{
    if ($depth > 6 || $count >= 2500) return;
    if (!is_array($data))
    {
        CommunityInsightsCsvRow($out, array($prefix, is_scalar($data) ? $data : ''));
        $count++;
        return;
    }
    foreach ($data as $key => $value)
    {
        if ($count >= 2500) break;
        $name = $prefix === '' ? (string) $key : $prefix . '.' . (string) $key;
        CommunityInsightsFlattenCsv($out, $value, $name, $depth + 1, $count);
    }
}

/**
 * Write one CSV row: decode SMF's stored HTML entities, guard against formula injection,
 * and pass the escape argument explicitly (PHP 8.4 deprecates relying on its default).
 */
function CommunityInsightsCsvRow($handle, array $cells)
{
	fputcsv($handle, array_map('CommunityInsightsCsvCell', $cells), ',', '"', '');
}

function CommunityInsightsCsvCell($value)
{
	// SMF stores subjects and board names HTML-escaped; export the readable text.
	$value = un_htmlspecialchars((string) $value);
	// Spreadsheet formula injection protection, including leading whitespace. Negative numbers are safe.
	if (!is_numeric($value) && preg_match('/^\s*[=+@\-]/u', $value))
		return "'" . $value;
	return $value;
}
