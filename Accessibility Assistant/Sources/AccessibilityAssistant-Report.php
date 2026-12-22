<?php
/**
 * BoredSkull Accessibility Assistant 1.5.0 for SMF 2.1.x
 * The admin report on images without descriptions. Loads on that page only.
 * Copyright (c) 2026 BoredSkull; ISC License.
 */
if (!defined('SMF'))
    die('No direct access');

class BoredAccessibilityAssistant_Report
{
    const STEP = 1000;
    const PAGE = 20;

    public static function main()
    {
        global $context, $txt, $scripturl, $smcFunc, $modSettings;
        $url = $scripturl . '?action=admin;area=accessibilityassistant;sa=report';
        if (isset($_REQUEST['scan']))
            return self::scan();
        loadTemplate('AccessibilityAssistant');
        loadCSSFile('accessibility_tools.css', array('minimize' => false, 'seed' => BoredAccessibilityAssistant::VERSION), 'baa_tools_css');
        $context['page_title'] = $txt['baa_report_tab'];
        $context['sub_template'] = 'baa_report';
        $context['baa_report'] = array('url' => $url, 'time' => empty($modSettings['baa_report_time']) ? '' : timeformat($modSettings['baa_report_time']), 'boards' => array(), 'posts' => array(), 'board' => null);
        createToken('baa_scan', 'post');

        // One board's posts, checked again as they're listed, so anything fixed since the scan drops off.
        $board = isset($_REQUEST['in']) ? (int) $_REQUEST['in'] : 0;
        $start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
        if ($board)
            self::recheck($board, $start);

        $request = $smcFunc['db_query']('', '
            SELECT b.id_board, b.name, COUNT(*) AS posts, SUM(r.images) AS images, SUM(r.missing) AS missing, SUM(CASE WHEN r.missing > 0 THEN 1 ELSE 0 END) AS todo
            FROM {db_prefix}baa_report AS r
                INNER JOIN {db_prefix}messages AS m ON (m.id_msg = r.id_msg)
                INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
            WHERE b.id_board != {int:recycle}
            GROUP BY b.id_board, b.name
            ORDER BY missing DESC, b.name',
            array('recycle' => self::recycle())
        );
        while ($row = $smcFunc['db_fetch_assoc']($request))
        {
            $row['described'] = (int) floor(100 * ($row['images'] - $row['missing']) / max(1, $row['images']));
            $row['href'] = $url . ';in=' . $row['id_board'];
            $context['baa_report']['boards'][$row['id_board']] = $row;
        }
        $smcFunc['db_free_result']($request);

        if (!$board || !isset($context['baa_report']['boards'][$board]))
            return;
        $context['baa_report']['board'] = $context['baa_report']['boards'][$board];
        $context['page_index'] = constructPageIndex($url . ';in=' . $board, $start, $context['baa_report']['board']['todo'], self::PAGE);
        $request = $smcFunc['db_query']('', '
            SELECT m.id_msg, m.id_topic, m.id_member, m.poster_name, m.poster_time, m.subject, r.missing, COALESCE(mem.real_name, m.poster_name) AS name
            FROM {db_prefix}baa_report AS r
                INNER JOIN {db_prefix}messages AS m ON (m.id_msg = r.id_msg)
                LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
            WHERE m.id_board = {int:board}
                AND r.missing > 0
            ORDER BY r.id_msg DESC
            LIMIT {int:start}, {int:limit}',
            array('board' => $board, 'start' => $start, 'limit' => self::PAGE)
        );
        while ($row = $smcFunc['db_fetch_assoc']($request))
        {
            censorText($row['subject']);
            $context['baa_report']['posts'][] = array(
                'subject' => $row['subject'],
                'href' => $scripturl . '?msg=' . $row['id_msg'],
                'edit' => $scripturl . '?action=post;msg=' . $row['id_msg'] . ';topic=' . $row['id_topic'] . '.0',
                'poster' => $row['name'],
                'time' => timeformat($row['poster_time']),
                'missing' => (int) $row['missing'],
            );
        }
        $smcFunc['db_free_result']($request);
    }

    /** Goes through the posts in short steps, so a big forum doesn't run out of time. */
    private static function scan()
    {
        global $context, $txt, $smcFunc, $sourcedir;
        checkSession('post');
        $at = isset($_POST['at']) ? max(0, (int) $_POST['at']) : 0;
        if ($at === 0)
        {
            validateToken('baa_scan', 'post');
            $smcFunc['db_query']('', 'DELETE FROM {db_prefix}baa_report', array());
        }
        @set_time_limit(60);
        $request = $smcFunc['db_query']('', 'SELECT COALESCE(MAX(id_msg), 0) FROM {db_prefix}messages', array());
        list ($last) = $smcFunc['db_fetch_row']($request);
        $smcFunc['db_free_result']($request);
        $until = microtime(true) + 4;
        while ($at < $last && microtime(true) < $until)
        {
            self::check('m.id_msg > {int:from} AND m.id_msg <= {int:to}', array('from' => $at, 'to' => $at + self::STEP));
            $at += self::STEP;
        }
        if ($at >= $last)
        {
            updateSettings(array('baa_report_time' => time()));
            redirectexit('action=admin;area=accessibilityassistant;sa=report');
        }
        loadTemplate('Admin');
        $context['page_title'] = $txt['baa_report_tab'];
        $context['sub_template'] = 'not_done';
        $context['continue_percent'] = min(99, (int) floor(100 * $at / $last));
        $context['continue_get_data'] = '?action=admin;area=accessibilityassistant;sa=report;scan';
        $context['continue_post_data'] = '<input type="hidden" name="at" value="' . $at . '"><input type="hidden" name="' . $context['session_var'] . '" value="' . $context['session_id'] . '">';
        $context['continue_countdown'] = 1;
    }

    private static function recheck($board, $start)
    {
        global $smcFunc;
        $request = $smcFunc['db_query']('', '
            SELECT r.id_msg
            FROM {db_prefix}baa_report AS r
                INNER JOIN {db_prefix}messages AS m ON (m.id_msg = r.id_msg)
            WHERE m.id_board = {int:board}
                AND r.missing > 0
            ORDER BY r.id_msg DESC
            LIMIT {int:start}, {int:limit}',
            array('board' => $board, 'start' => $start, 'limit' => self::PAGE)
        );
        $posts = array();
        while ($row = $smcFunc['db_fetch_assoc']($request))
            $posts[] = (int) $row['id_msg'];
        $smcFunc['db_free_result']($request);
        if (empty($posts))
            return;
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}baa_report WHERE id_msg IN ({array_int:posts})', array('posts' => $posts));
        self::check('m.id_msg IN ({array_int:posts})', array('posts' => $posts));
    }

    private static function check($where, $values)
    {
        global $smcFunc;
        $body = !empty($smcFunc['db_case_sensitive']) ? 'LOWER(m.body)' : 'm.body';
        $request = $smcFunc['db_query']('', '
            SELECT m.id_msg, m.body
            FROM {db_prefix}messages AS m
            WHERE ' . $where . '
                AND (' . $body . ' LIKE {string:img} OR ' . $body . ' LIKE {string:attach})',
            $values + array('img' => '%[img%', 'attach' => '%[attach%')
        );
        $found = $attached = array();
        while ($row = $smcFunc['db_fetch_assoc']($request))
        {
            $count = self::count($row['body']);
            $found[$row['id_msg']] = $count;
            $attached = array_merge($attached, array_keys($count['attached']));
        }
        $smcFunc['db_free_result']($request);

        // Only attachments that are images count.
        $images = array();
        foreach (array_chunk(array_unique($attached), 500) as $ids)
        {
            $request = $smcFunc['db_query']('', '
                SELECT id_attach
                FROM {db_prefix}attachments
                WHERE id_attach IN ({array_int:ids})
                    AND (width > 0 OR mime_type LIKE {string:image})',
                array('ids' => $ids, 'image' => 'image/%')
            );
            while ($row = $smcFunc['db_fetch_assoc']($request))
                $images[$row['id_attach']] = true;
            $smcFunc['db_free_result']($request);
        }
        $rows = array();
        foreach ($found as $id => $count)
        {
            foreach (array_intersect_key($count['attached'], $images) as $without)
            {
                $count['images']++;
                $count['missing'] += $without;
            }
            if ($count['images'] > 0)
                $rows[] = array($id, min(65535, $count['images']), min(65535, $count['missing']));
        }
        if ($rows)
            $smcFunc['db_insert']('replace', '{db_prefix}baa_report', array('id_msg' => 'int', 'images' => 'int', 'missing' => 'int'), $rows, array('id_msg'));
    }

    /** Images in a post's own words. Quoted images are put right where they were first posted, and code isn't shown as images. */
    public static function count($body)
    {
        $body = (string) $body;
        $clean = preg_replace('~\[(code|php|nobbc)\b[^\]]*\].*?\[/\1\]~is', '', $body);
        if ($clean !== null)
            $body = $clean;
        for ($i = 0; $i < 10 && stripos($body, '[quote') !== false; $i++)
        {
            // The innermost quotes first.
            $clean = preg_replace('~\[quote\b[^\]]*\][^\[]*+(?:\[(?!/?quote\b)[^\[]*+)*+\[/quote\]~i', '', $body);
            if ($clean === null || $clean === $body)
                break;
            $body = $clean;
        }
        $out = array('images' => 0, 'missing' => 0, 'attached' => array());
        if (preg_match_all('~\[(img|attach)(?=[\]\s=])([^\]]{0,4096})\]~i', $body, $tags, PREG_SET_ORDER))
            foreach ($tags as $tag)
            {
                $alt = preg_match('~\salt=(.*?)(?=\s(?:alt|title|width|height|id|type|display|name)=|$)~is', $tag[2], $value) ? trim(str_replace(array('&quot;', '"'), '', $value[1])) : '';
                if (strtolower($tag[1]) === 'img')
                {
                    $out['images']++;
                    $out['missing'] += $alt === '' ? 1 : 0;
                }
                elseif (preg_match('~\sid=(\d{1,10})~i', $tag[2], $id) && !preg_match('~\sdisplay=link\b~i', $tag[2]))
                    $out['attached'][(int) $id[1]] = $alt === '' ? 1 : 0;
            }
        return $out;
    }

    private static function recycle()
    {
        global $modSettings;
        return !empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']) ? (int) $modSettings['recycle_board'] : 0;
    }
}
