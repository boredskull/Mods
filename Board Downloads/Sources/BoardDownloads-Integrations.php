<?php
/**
 * Board Downloads 1.5.1 for SMF 2.1.x.
 * What other mods get from this one, and the links to them.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
    die('No direct access');

require_once(__DIR__ . '/BoardDownloads-Pages.php');

class BoredBoardDownloads_Integrations extends BoredBoardDownloads_Pages
{
    /** Community Insights 1.1.x: aggregates only; no private topic names or downloads. */
    public static function insightsProvider(&$providers, $dates)
    {
        if (self::traditional()) return;
        if (!self::setting('enabled', 1) || !self::setting('insights', 1) || !allowedTo('admin_forum'))
            return;
        $boards = self::ids(self::setting('boards'), 200);
        if (!$boards || !self::extensions())
            return;
        $params = self::boardConditions($boards);
        $params['start'] = isset($dates['start']) ? (int) $dates['start'] : 0;
        $params['end'] = isset($dates['end']) ? (int) $dates['end'] : time();
        // Community Insights 1.2.0 and later knows which messages are from which days.
        $range = is_callable(array('CommunityInsights', 'idRange')) ? CommunityInsights::idRange('t.id_first_msg', $params['start'], $params['end']) : '';
        // SMF core permission clause is still applied even to administrator metrics.
        $rows = self::rows(self::query('SELECT COUNT(*) AS total
            FROM {db_prefix}topics AS t
              INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
              INNER JOIN {db_prefix}messages AS fm ON (fm.id_msg = t.id_first_msg)
            WHERE t.id_board IN ({array_int:boards}) AND {query_see_board}
              AND t.approved = {int:approved} AND fm.approved = {int:approved}
              AND fm.poster_time BETWEEN {int:start} AND {int:end}
              AND ' . self::fileExistsSql() . $range, $params));
        global $txt;
        loadLanguage('BoardDownloads');
        $providers[] = array('id' => 'boarddownloads', 'title' => $txt['bd_admin_title'],
            'permission' => 'admin_forum',
            'items' => array($txt['bd_insights_new_topics'] => $rows ? (int) $rows[0]['total'] : 0));
    }

    /** Community Digest 1.1.x builder: uses its per-recipient approved, visible topic pool. */
    public static function digestSections(&$builders, &$ctx)
    {
        if (self::traditional()) return;
        if (self::setting('enabled', 1) && self::setting('digest', 1))
            $builders['boarddownloads'] = array(__CLASS__, 'digestSection');
    }

    public static function digestSection(array &$ctx)
    {
        if (self::traditional()) return array();
        if (empty($ctx['pool']) || empty($ctx['boards']) || empty($ctx['member'])
            || !class_exists('CommunityDigestEngine', false)
            || !CommunityDigestEngine::generalPermission($ctx['member'], 'bd_view'))
            return array();
        $boards = array_values(array_intersect(self::ids(self::setting('boards'), 200), self::ids($ctx['boards'], 2000)));
        if (!$boards || !self::extensions())
            return array();
        $candidates = array();
        foreach ($ctx['pool'] as $id => $topic)
            if (isset($topic['id_board']) && in_array((int) $topic['id_board'], $boards, true))
                $candidates[(int) $id] = $topic;
        if (!$candidates)
            return array();
        // Recipients share most of their topics, so each one is only looked up once in a run.
        static $checked = array();
        if ($unknown = array_diff_key($candidates, $checked))
        {
            $checked += array_fill_keys(array_keys($unknown), false);
            foreach (self::rows(self::query('SELECT t.id_topic
                FROM {db_prefix}topics AS t
                  INNER JOIN {db_prefix}messages AS fm ON (fm.id_msg = t.id_first_msg)
                WHERE t.id_topic IN ({array_int:topics}) AND t.approved = {int:approved} AND fm.approved = {int:approved}
                  AND EXISTS (SELECT 1 FROM {db_prefix}messages AS am
                      INNER JOIN {db_prefix}attachments AS fa ON (fa.id_msg = am.id_msg)
                      WHERE am.id_topic = t.id_topic AND am.approved = {int:approved} AND fa.approved = {int:approved}
                          AND fa.attachment_type = {int:normal_attach} AND fa.fileext IN ({array_string:extensions}))',
                self::boardConditions($boards, array('topics' => array_keys($unknown))))) as $row)
                $checked[(int) $row['id_topic']] = true;
        }
        global $txt;
        loadLanguage('BoardDownloads');
        $wanted = array();
        foreach ($candidates as $id => $t)
        {
            if (empty($checked[$id]))
                continue;
            $wanted[$id] = array('topic' => $t,
                'score' => isset($t['last_time']) ? (float) $t['last_time'] : 0,
                'reason' => $txt['bd_digest_reason'], 'badge' => $txt['bd_download']);
        }
        return $wanted ? array('title' => $txt['bd_new_downloads'],
            'items' => CommunityDigestEngine::take($ctx, $wanted)) : array();
    }

    /** Activity Stream 1.1.x. Only visible approved topics with a downloadable file.
     * Cursor is interpreted conservatively and never broadens access. */
    public static function activityTypes(&$types)
    {
        if (self::traditional()) return;
        if (self::setting('enabled', 1) && self::setting('activity', 1) && self::canView())
        {
            global $txt;
            loadLanguage('BoardDownloads');
            $types['boarddownload'] = $txt['bd_new_downloads'];
        }
    }

    public static function activityFetch(&$items, $config, $before, $limit)
    {
        if (self::traditional()) return;
        global $scripturl, $txt;
        loadLanguage('BoardDownloads');
        if (!self::setting('enabled', 1) || !self::setting('activity', 1) || !self::canView())
            return;
        $boards = self::allowedBoards();
        if (!$boards || !self::extensions())
            return;
        $max = max(1, min(30, (int) $limit));
        $cutoff = time() + 1;
        if (is_numeric($before) && (int) $before > 0)
            $cutoff = (int) $before;
        elseif (is_array($before) && isset($before['time']) && is_numeric($before['time']))
            $cutoff = (int) $before['time'];
        // Respect the companion stream's chosen activity types, when supplied.
        if (is_array($config) && !empty($config['types']) && is_array($config['types'])
            && !in_array('boarddownload', $config['types'], true))
            return;
        $params = self::boardConditions($boards, array('cutoff' => $cutoff, 'max_rows' => $max));
        $filter = self::streamFilter(is_array($config) ? $config : array(), $params);
        if ($filter === null)
            return;
        $select = 'SELECT t.id_topic, fm.id_member, fm.subject, fm.poster_time
            FROM {db_prefix}topics AS t
                INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
                INNER JOIN {db_prefix}messages AS fm ON (fm.id_msg = t.id_first_msg)
            WHERE t.id_board IN ({array_int:boards}) AND {query_see_board}
                AND t.approved = {int:approved} AND fm.approved = {int:approved}
                AND fm.poster_time < {int:cutoff} AND ' . self::fileExistsSql() . $filter;
        $end = '
            ORDER BY fm.poster_time DESC, t.id_topic DESC LIMIT {int:max_rows}';
        if (isset($config['members']) && $config['members'] !== 'all')
            $rows = self::rows(self::query($select . $end, $params));
        else
        {
            // Go down the list of download topics until there are enough that the member can see.
            $since = isset($params['since']) ? $params['since'] : 0;
            $ids = array();
            foreach (self::listTopics($boards, 'recent', 'fm.poster_time DESC', '', 'times') as $topic)
                if ($topic[1] < $cutoff && $topic[1] >= $since)
                    $ids[] = $topic[0];
            $rows = array();
            foreach (array_chunk($ids, 200) as $chunk)
            {
                $rows = array_merge($rows, self::rows(self::query($select . ' AND t.id_topic IN ({array_int:chunk})' . $end, array('chunk' => $chunk) + $params)));
                if (count($rows) >= $max)
                    break;
            }
            $rows = array_slice($rows, 0, $max);
        }
        foreach ($rows as $row)
        {
            $id = (int) $row['id_topic'];
            $subject = $row['subject'];
            censorText($subject);
            $items[] = array('type' => 'boarddownload', 'time' => (int) $row['poster_time'],
                'key' => 'bd' . $id, 'actor' => (int) $row['id_member'],
                'html' => self::e($txt['bd_shared_download']) . $subject,
                'snippet' => '', 'url' => $scripturl . '?action=boarddownloads;sa=topic;id=' . $id);
        }
    }

    /**
     * A stream can be about certain members, boards or days: a profile's Activity page, My
     * activity, or one that a member made. Null means that nothing can match.
     */
    private static function streamFilter($config, &$params)
    {
        global $user_info;
        $me = (int) $user_info['id'];
        $members = isset($config['members']) ? $config['members'] : 'all';
        $where = '';
        if (!empty($config['boards']))
        {
            if (!$params['boards'] = array_values(array_intersect($params['boards'], self::ids($config['boards']))))
                return null;
        }
        // Ignored boards are left out unless they were asked for.
        elseif ($members !== 'user' && !empty($user_info['ignoreboards'])
            && !$params['boards'] = array_values(array_diff($params['boards'], array_map('intval', (array) $user_info['ignoreboards']))))
            return null;
        if (!empty($config['days']))
        {
            $where .= ' AND fm.poster_time >= {int:since}';
            $params['since'] = time() - (int) $config['days'] * 86400;
        }
        $params['me'] = $me;
        if ($members === 'me' || $members === 'followed')
        {
            if (!$me)
                return null;
            $where .= $members === 'me' ? ' AND t.id_member_started = {int:me} AND fm.id_member = {int:me}'
                : ' AND t.id_member_started IN (SELECT fo.id_followed FROM {db_prefix}as_follows AS fo WHERE fo.id_member = {int:me})';
        }
        elseif ($members === 'user')
        {
            $where .= ' AND t.id_member_started = {int:user} AND fm.id_member = {int:user}';
            $params['user'] = isset($config['user']) ? (int) $config['user'] : 0;
        }
        elseif (isset($config['own']) && !$config['own'] && $me)
            $where .= ' AND fm.id_member != {int:me}';
        if (!empty($user_info['ignoreusers']) && $members !== 'user')
        {
            $where .= ' AND fm.id_member NOT IN ({array_int:ignored})';
            $params['ignored'] = array_map('intval', (array) $user_info['ignoreusers']);
        }
        return $where;
    }

    /** Published KB articles from the same source topic and visible calendar events. */
    public static function related($id)
    {
        global $sourcedir, $modSettings, $scripturl, $txt;
        loadLanguage('BoardDownloads');
        $result = array();
        if (self::setting('knowledge', 1) && !empty($modSettings['kb_enabled'])
            && is_file($sourcedir . '/KnowledgeBase.php'))
        {
            require_once($sourcedir . '/KnowledgeBase.php');
            if (class_exists('BoredKnowledgeBase', false) && is_callable(array('BoredKnowledgeBase', 'loadArticle')))
            {
                $articles = self::rows(self::query('SELECT a.id_article
                    FROM {db_prefix}kb_articles AS a
                    WHERE a.source_topic = {int:topic} AND a.status = {string:published}
                    ORDER BY a.updated DESC LIMIT 8',
                    array('topic' => (int) $id, 'published' => 'published')));
                foreach ($articles as $article)
                {
                    $a = BoredKnowledgeBase::loadArticle((int) $article['id_article']);
                    if (!$a || !BoredKnowledgeBase::canView($a))
                        continue;
                    $result[] = array('text' => $txt['bd_kb_article'] . (int) $a['id_article'],
                        'url' => $scripturl . '?action=knowledgebase;sa=article;id=' . (int) $a['id_article']);
                }
            }
        }
        if (self::setting('events', 1) && !empty($modSettings['em_enabled'])
            && is_file($sourcedir . '/EventManager.php'))
        {
            require_once($sourcedir . '/EventManager.php');
            if (class_exists('EM', false) && EM::enabled())
            {
                $events = self::rows(self::query('SELECT cal.id_event
                    FROM {db_prefix}calendar AS cal
                    WHERE cal.id_topic = {int:topic} ORDER BY cal.start_date DESC LIMIT 8',
                    array('topic' => (int) $id)));
                $ids = array_map('intval', array_column($events, 'id_event'));
                // Event Manager 1.3.0 and later can load them together.
                $many = $ids && is_callable(array('EM', 'loadMany')) ? EM::loadMany($ids) : null;
                foreach ($ids as $eventId)
                {
                    $event = $many === null ? EM::load($eventId) : (isset($many[$eventId]) ? $many[$eventId] : null);
                    if (!$event || !$event['enabled'] || !EM::canSee($event))
                        continue;
                    $result[] = array('text' => $txt['bd_event'] . $event['title'],
                        'url' => $scripturl . '?action=events;sa=view;event=' . (int) $event['id']);
                }
            }
        }
        // External extensions (including chat integrations) can add safe related URLs.
        // Consumers must check permissions and return only text/url pairs.
        call_integration_hook('integrate_boarddownloads_related', array(&$result, (int) $id));
        return $result;
    }

    /** A stable read-only integration point for future BoredSkull companion mods. */
    public static function catalogueInfo($topicId)
    {
        if (self::traditional()) return null;
        if (!self::canView())
            return null;
        $topic = self::loadTopic((int) $topicId);
        if (!$topic || !self::setting('enabled', 1))
            return null;
        $files = self::files(array((int) $topicId), false);
        $visible = self::visibleFiles(isset($files[$topicId]) ? $files[$topicId] : array(),
            self::choice($topic));
        if (!$visible['files'])
            return null;
        censorText($topic['subject']);
        return array('topic' => (int) $topicId,
            'title' => $topic['subject'], 'url' => self::baseUrl() . ';sa=topic;id=' . (int) $topicId,
            'files' => count($visible['files']));
    }

    /** Viewer-scoped traditional catalogue descriptor for optional ecosystem consumers. */
    public static function traditionalInfo($entryId)
    {
        if (!self::traditional() || !self::setting('enabled', 1) || !self::canView()) return null;
        require_once(__DIR__ . '/BoardDownloadsTraditional.php');
        return BoredBDTraditional::catalogueInfo((int) $entryId);
    }
}
