<?php
/**
 * Board Downloads 1.4.0 for SMF 2.1.x.
 * The download pages, and what the other parts share.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
    die('No direct access');

require_once(__DIR__ . '/BoardDownloads.php');

class BoredBoardDownloads_Pages extends BoredBoardDownloads
{
    /** SMF stores emoji as codes such as &#128293; where the database can't hold them. */
    public static function e($value)
    {
        return preg_replace('~&amp;(#\d{5,7};)~', '&$1', htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    /** For text that SMF has escaped already: subjects, and the names of boards, members and files. */
    public static function html($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }

    public static function ids($value, $limit = 500)
    {
        $out = array();
        foreach ((array) (is_array($value) ? $value : explode(',', (string) $value)) as $part)
        {
            $id = (int) $part;
            if ($id > 0)
                $out[$id] = $id;
            if (count($out) >= $limit)
                break;
        }
        return array_values($out);
    }

    public static function extensions($input = null)
    {
        $value = $input === null ? self::setting('extensions', 'zip,7z,rar,tar,gz,pdf,txt,docx,odt,ods,xlsx,pptx,mp3,mp4') : $input;
        $out = array();
        foreach (explode(',', strtolower((string) $value)) as $part)
        {
            $part = trim(ltrim(trim($part), '.'));
            if (preg_match('/^[a-z0-9]{1,10}$/D', $part))
                $out[$part] = $part;
            if (count($out) >= 40)
                break;
        }
        return array_values($out);
    }

    // Explicit SQL escape character keeps %, _, ! and backslashes literal on both engines.
    public static function searchPattern($value)
    {
        return '%' . strtr($value, array('!' => '!!', '%' => '!%', '_' => '!_')) . '%';
    }

    public static function cut($value, $length)
    {
        global $smcFunc;
        return $smcFunc['substr']($value, 0, $length);
    }

    public static function boardTopicId()
    {
        // Support old bookmarked catalogue links; all new links use id.
        $value = isset($_GET['id']) ? $_GET['id'] : (isset($_GET['topic']) ? $_GET['topic'] : 0);
        return is_scalar($value) && ctype_digit((string) $value) ? (int) $value : 0;
    }

    public static function allowedBoards()
    {
        // An empty configuration deliberately publishes nothing.
        $configured = self::ids(self::setting('boards'), 200);
        if (!$configured)
            return array();
        // view_attachments is an SMF general permission, not a per-board
        // visibility test. boardsAllowedTo() can return no board IDs for
        // guests even when the source board is publicly readable.
        // Every catalogue SQL query applies {query_see_board}; SMF's
        // dlattach handler independently enforces attachment permissions.
        return $configured;
    }

    /** A club board is supported as an ordinary SMF source board, never as a permission bypass. */
    public static function tagsForTopics($ids)
    {
        global $modSettings, $sourcedir;
        if (!self::setting('tags', 1) || empty($modSettings['tp_enabled']) || !is_file($sourcedir . '/TopicTags.php'))
            return array();
        require_once($sourcedir . '/TopicTags.php');
        if (!class_exists('BoredTopicTags', false) || !is_callable(array('BoredTopicTags', 'topicLabels')))
            return array();
        return BoredTopicTags::topicLabels(self::ids($ids, 100));
    }

    public static function startPage($template, $title)
    {
        global $context;
        loadLanguage('BoardDownloads');
        loadTemplate('BoardDownloads');
        self::loadCss();
        $context['sub_template'] = $template;
        $context['page_title'] = $title;
        $context['linktree'][] = array('url' => self::baseUrl(), 'name' => $title);
    }

    public static function loadCss()
    {
        loadCSSFile('board_downloads.css', array('minimize' => false), 'smf_boarddownloads');
    }

    public static function baseUrl()
    {
        global $scripturl;
        return $scripturl . '?action=boarddownloads';
    }

    public static function dispatch()
    {
        loadLanguage('BoardDownloads');
        $sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) ? $_REQUEST['sa'] : '';
        if ($sa === 'settings')
        {
            isAllowedTo('admin_forum');
            redirectexit('action=admin;area=modsettings;sa=boarddownloads');
            return;
        }
        if (!self::setting('enabled', 1))
            fatal_lang_error('bd_disabled', false);
        if (!self::canView())
            isAllowedTo('bd_view');
        if (self::traditional())
        {
            require_once(__DIR__ . '/BoardDownloadsTraditional.php');
            BoredBDTraditional::dispatch($sa);
            return;
        }
        if ($sa === 'manage') self::manage();
        elseif ($sa === 'topic') self::topic();
        elseif ($sa === '') self::browse();
        else fatal_lang_error('no_access', false);
    }

    public static function query($sql, $params = array())
    {
        global $smcFunc;
        return $smcFunc['db_query']('', $sql, $params);
    }

    public static function rows($request)
    {
        global $smcFunc;
        $rows = array();
        while ($row = $smcFunc['db_fetch_assoc']($request))
            $rows[] = $row;
        $smcFunc['db_free_result']($request);
        return $rows;
    }

    /** SQL clause is only appended for the allowed board IDs, never a user-supplied identifier. */
    public static function boardConditions($boards, $params = array())
    {
        $params['boards'] = $boards;
        $params['approved'] = 1;
        $params['normal_attach'] = 0;
        $params['extensions'] = self::extensions();
        return $params;
    }

    /**
     * Topics with an approved file that has an allowed extension, as a condition on t.id_topic.
     * Written so that the database can begin with the attachments, which there are usually
     * far fewer of than messages. It needs the parameters from boardConditions().
     */
    public static function fileExistsSql()
    {
        return 't.id_topic IN (
                SELECT am.id_topic
                FROM {db_prefix}attachments AS fa
                    INNER JOIN {db_prefix}messages AS am ON (am.id_msg = fa.id_msg)
                WHERE fa.attachment_type = {int:normal_attach} AND fa.approved = {int:approved}
                    AND fa.fileext IN ({array_string:extensions})
                    AND am.id_board IN ({array_int:boards}) AND am.approved = {int:approved}
            )';
    }

    /**
     * The topics with downloads in these boards, in order. Finding them means looking through
     * the attachments, so the list is kept for up to five minutes, or until an
     * attachment is added, approved or removed. Members who can see the same download boards share it. Searches aren't kept.
     * With $times it has the time of each topic too.
     */
    protected static function listTopics($boards, $sort, $order, $search, $times = false)
    {
        global $smcFunc, $modSettings;
        if ($search === '')
        {
            $key = md5(implode('|', array(self::VERSION, implode(',', $boards), implode(',', self::extensions()), $sort, $sort === 'updated' ? $modSettings['maxMsgID'] : 0, $times ? 'times' : '')));
            $saved = self::rows(self::query('SELECT data FROM {db_prefix}bd_cache WHERE cache_key = {string:key} AND expires > {int:now}', array('key' => $key, 'now' => time())));
            if ($saved && is_array($data = json_decode($saved[0]['data'], true)))
                return $data;
        }
        // These are only boards the member can see.
        $rows = self::rows(self::query('
            SELECT t.id_topic, fm.poster_time
            FROM {db_prefix}topics AS t
                INNER JOIN {db_prefix}messages AS fm ON (fm.id_msg = t.id_first_msg)' . (strpos($order, 'lm.') === false ? '' : '
                INNER JOIN {db_prefix}messages AS lm ON (lm.id_msg = t.id_last_msg)') . '
            WHERE t.id_board IN ({array_int:boards}) AND t.approved = {int:approved} AND fm.approved = {int:approved}
                AND ' . self::fileExistsSql() . ($search === '' ? '' : '
                AND fm.subject LIKE {string:search} ESCAPE {string:like_escape}') . '
            ORDER BY ' . $order . ', t.id_topic DESC',
            self::boardConditions($boards, array('search' => self::searchPattern($search), 'like_escape' => '!'))));
        $ids = array();
        foreach ($rows as $row)
            $ids[] = $times ? array((int) $row['id_topic'], (int) $row['poster_time']) : (int) $row['id_topic'];
        if ($search === '')
        {
            self::query('DELETE FROM {db_prefix}bd_cache WHERE expires <= {int:now}', array('now' => time()));
            $smcFunc['db_insert']('replace', '{db_prefix}bd_cache', array('cache_key' => 'string-32', 'expires' => 'int', 'data' => 'string'),
                array($key, time() + 300, json_encode($ids)), array('cache_key'));
        }
        return $ids;
    }

    public static function browse()
    {
        global $context, $smcFunc, $txt;
        if (!self::canView())
            isAllowedTo('bd_view');
        self::startPage('bd_browse', $txt['bd_title']);
        $boards = self::allowedBoards();
        $context['bd_boards'] = array();
        $context['bd_topics'] = array();
        $context['bd_board_filter'] = 0;
        $context['bd_search'] = '';
        $context['bd_page'] = 0;
        $context['bd_pages'] = 0;
        $context['bd_sort'] = 'recent';
        $context['bd_no_boards'] = !$boards;
        $context['bd_admin'] = allowedTo('admin_forum');
        if (!$boards || !self::extensions())
            return;
        $names = self::rows(self::query('
            SELECT b.id_board, b.name FROM {db_prefix}boards AS b
            WHERE b.id_board IN ({array_int:boards}) AND {query_see_board}
            ORDER BY b.board_order', array('boards' => $boards)));
        $visible = $boardNames = array();
        foreach ($names as $name)
        {
            $context['bd_boards'][] = $name;
            $visible[] = (int) $name['id_board'];
            $boardNames[(int) $name['id_board']] = $name['name'];
        }
        if (!$visible)
        {
            $context['bd_no_boards'] = true;
            return;
        }
        $selected = !empty($_GET['board_id']) ? (int) $_GET['board_id'] : 0;
        $context['bd_board_filter'] = in_array($selected, $visible, true) ? $selected : 0;
        $boards = $context['bd_board_filter'] ? array($context['bd_board_filter']) : $visible;
        $search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
        $search = self::cut($search, 80);
        $context['bd_search'] = $search;
        $sort = isset($_GET['sort']) && is_string($_GET['sort']) ? $_GET['sort'] : 'recent';
        $order = array('recent' => 'fm.poster_time DESC', 'popular' => 't.num_views DESC, lm.poster_time DESC',
            'title' => 'fm.subject ASC', 'updated' => 'lm.poster_time DESC');
        $context['bd_sort'] = isset($order[$sort]) ? $sort : 'recent';
        $found = self::listTopics($boards, $context['bd_sort'], $order[$context['bd_sort']], $search);
        $total = count($found);
        $limit = max(5, min(50, (int) self::setting('page_size', 15)));
        $pages = (int) ceil($total / $limit);
        $page = isset($_GET['page']) ? max(0, min(100000, (int) $_GET['page'])) : 0;
        $page = $pages ? min($page, $pages - 1) : 0;
        $context['bd_page'] = $page;
        $context['bd_pages'] = $pages;
        $context['bd_total'] = $total;
        if (!$total)
            return;
        // Everything about the topics on this page is read afresh, and checked again.
        $topics = array_fill_keys(array_slice($found, $page * $limit, $limit), null);
        foreach (self::rows(self::query('
            SELECT t.id_topic, t.id_board, t.num_views, t.num_replies, t.id_first_msg,
                fm.subject, fm.body, fm.smileys_enabled, fm.poster_time, fm.poster_name,
                lm.poster_time AS updated_time, c.id_primary, c.selected_ids
            FROM {db_prefix}topics AS t
                INNER JOIN {db_prefix}messages AS fm ON (fm.id_msg = t.id_first_msg)
                INNER JOIN {db_prefix}messages AS lm ON (lm.id_msg = t.id_last_msg)
                LEFT JOIN {db_prefix}bd_topic_files AS c ON (c.id_topic = t.id_topic)
            WHERE t.id_topic IN ({array_int:ids}) AND t.id_board IN ({array_int:boards})
                AND t.approved = {int:approved} AND fm.approved = {int:approved}', array('ids' => array_keys($topics), 'boards' => $boards, 'approved' => 1))) as $topic)
            $topics[(int) $topic['id_topic']] = $topic + array('board_name' => $boardNames[(int) $topic['id_board']]);
        $topics = array_filter($topics);
        $ids = array_keys($topics);
        $files = self::files($ids, true);
        $labels = $ids ? self::tagsForTopics($ids) : array();
        foreach ($topics as $topic)
        {
            $tid = (int) $topic['id_topic'];
            $available = isset($files[$tid]) ? $files[$tid] : array();
            $chosen = self::visibleFiles($available, self::choice($topic));
            $topic['preview'] = null;
            foreach ($available as $file)
                if (!empty($file['is_preview']))
                {
                    $topic['preview'] = $file;
                    break;
                }
            $topic['labels'] = isset($labels[$tid]) ? $labels[$tid] : array();
            $topic['files'] = $chosen['files'];
            $topic['primary'] = $chosen['primary'];
            $topic['summary'] = self::excerpt($topic['body'], 225);
            censorText($topic['summary']);
            censorText($topic['subject']);
            $context['bd_topics'][] = $topic;
        }
    }

    public static function excerpt($bbcode, $max)
    {
        $text = preg_replace('~\[(?:/?[a-z][a-z0-9]*)(?:=[^\]]*)?\]~i', ' ', (string) $bbcode);
        $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        return self::cut($text, $max);
    }

    /** Loads attached files only through authorised, approved topic and message rows. */
    public static function attachments($topicIds, $includeImages = true)
    {
        $topicIds = self::ids($topicIds, 100);
        if (!$topicIds)
            return array();
        $boards = self::allowedBoards();
        if (!$boards)
            return array();
        $visible = self::rows(self::query('
            SELECT t.id_topic
            FROM {db_prefix}topics AS t
                INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
            WHERE t.id_topic IN ({array_int:topics}) AND t.id_board IN ({array_int:boards})
                AND {query_see_board} AND t.approved = {int:approved}', array('topics' => $topicIds, 'boards' => $boards, 'approved' => 1)));
        return self::files(array_map('intval', array_column($visible, 'id_topic')), $includeImages);
    }

    /** The approved files in these topics. The caller has checked that the member can see them. */
    protected static function files($topicIds, $includeImages = true)
    {
        if (!$topicIds)
            return array();
        $files = self::rows(self::query('
            SELECT m.id_topic, a.id_attach, a.filename, a.fileext, a.size, a.mime_type,
                m.poster_time, m.id_msg, th.id_attach AS thumb_id, th.width AS thumb_width
            FROM {db_prefix}messages AS m
                INNER JOIN {db_prefix}attachments AS a ON (a.id_msg = m.id_msg)
                LEFT JOIN {db_prefix}attachments AS th ON (th.id_attach = a.id_thumb AND a.id_thumb > {int:normal_attach})
            WHERE m.id_topic IN ({array_int:topics}) AND m.approved = {int:approved}
                AND a.approved = {int:approved} AND a.attachment_type = {int:normal_attach}
            ORDER BY m.poster_time DESC, a.id_attach DESC', array('topics' => $topicIds, 'approved' => 1, 'normal_attach' => 0)));
        $allowed = self::extensions();
        $all = array();
        foreach ($files as $file)
        {
            $extension = strtolower((string) $file['fileext']);
            $isPreview = in_array($extension, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true)
                && strpos(strtolower((string) $file['mime_type']), 'image/') === 0;
            $file['is_preview'] = $isPreview;
            $file['is_download'] = in_array($extension, $allowed, true);
            if (!$includeImages && !$file['is_download'])
                continue;
            $all[(int) $file['id_topic']][(int) $file['id_attach']] = $file;
        }
        return $all;
    }

    public static function choices($topicIds)
    {
        $topicIds = self::ids($topicIds, 100);
        if (!$topicIds)
            return array();
        $rows = self::rows(self::query('
            SELECT id_topic, id_primary, selected_ids FROM {db_prefix}bd_topic_files
            WHERE id_topic IN ({array_int:topics})', array('topics' => $topicIds)));
        $out = array();
        foreach ($rows as $row)
            $out[(int) $row['id_topic']] = $row;
        return $out;
    }

    /** The administrator's choice of files, if the topic was loaded with one. */
    protected static function choice($topic)
    {
        return isset($topic['selected_ids']) ? array('id_topic' => $topic['id_topic'], 'id_primary' => $topic['id_primary'], 'selected_ids' => $topic['selected_ids']) : null;
    }

    /** Prevent stale attachment IDs or hidden files from being rendered. */
    public static function visibleFiles($available, $selection)
    {
        $files = array();
        if ($selection !== null)
        {
            foreach (self::ids($selection['selected_ids'], 200) as $id)
                if (isset($available[$id]) && !empty($available[$id]['is_download']))
                    $files[$id] = $available[$id];
        }
        else
        {
            foreach ($available as $id => $file)
                if (!empty($file['is_download']))
                    $files[$id] = $file;
        }
        $primaryId = $selection === null ? 0 : (int) $selection['id_primary'];
        if (!$primaryId || !isset($files[$primaryId]))
            $primaryId = $files ? (int) key($files) : 0;
        return array('files' => $files, 'primary' => $primaryId ? $files[$primaryId] : null);
    }

    public static function loadTopic($id)
    {
        $boards = self::allowedBoards();
        if ($id <= 0 || !$boards)
            return null;
        $rows = self::rows(self::query('
            SELECT t.id_topic, t.id_board, t.id_first_msg, t.num_replies, t.num_views,
                fm.subject, fm.body, fm.smileys_enabled, fm.poster_name, fm.poster_time,
                b.name AS board_name, lm.poster_time AS updated_time,
                c.id_primary, c.selected_ids
            FROM {db_prefix}topics AS t
                INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
                INNER JOIN {db_prefix}messages AS fm ON (fm.id_msg = t.id_first_msg)
                INNER JOIN {db_prefix}messages AS lm ON (lm.id_msg = t.id_last_msg)
                LEFT JOIN {db_prefix}bd_topic_files AS c ON (c.id_topic = t.id_topic)
            WHERE t.id_topic = {int:topic} AND t.id_board IN ({array_int:boards})
                AND {query_see_board} AND t.approved = {int:approved}
                AND fm.approved = {int:approved}
            LIMIT 1', array('topic' => $id, 'boards' => $boards, 'approved' => 1)));
        return $rows ? $rows[0] : null;
    }

    public static function topic()
    {
        global $context;
        if (!self::canView())
            isAllowedTo('bd_view');
        $id = self::boardTopicId();
        $topic = self::loadTopic($id);
        if (!$topic)
            fatal_lang_error('topic_gone', false);
        $files = self::files(array($id), true);
        $available = isset($files[$id]) ? $files[$id] : array();
        $chosen = self::visibleFiles($available, self::choice($topic));
        if (!$chosen['files'] && !allowedTo('admin_forum'))
            fatal_lang_error('topic_gone', false);
        $labels = self::tagsForTopics(array($id));
        $topic['labels'] = isset($labels[$id]) ? $labels[$id] : array();
        require_once(__DIR__ . '/BoardDownloads-Integrations.php');
        $topic['related'] = BoredBoardDownloads_Integrations::related($id);
        $topic['primary'] = $chosen['primary'];
        $topic['files'] = $chosen['files'];
        $topic['screenshots'] = array();
        foreach ($available as $file)
            if (!empty($file['is_preview']) && count($topic['screenshots']) < 6)
                $topic['screenshots'][] = $file;
        censorText($topic['body']);
        $topic['body_html'] = parse_bbc($topic['body'], !empty($topic['smileys_enabled']), (int) $topic['id_first_msg']);
        censorText($topic['subject']);
        self::startPage('bd_topic', $topic['subject']);
        $context['bd_topic'] = $topic;
        $context['bd_admin'] = allowedTo('admin_forum');
    }

    public static function manage()
    {
        global $context, $smcFunc, $user_info, $txt;
        isAllowedTo('admin_forum');
        if (!self::canView())
            isAllowedTo('bd_view');
        $id = self::boardTopicId();
        $topic = self::loadTopic($id);
        if (!$topic)
            fatal_lang_error('topic_gone', false);
        $all = self::files(array($id), true);
        $available = isset($all[$id]) ? $all[$id] : array();
        if ($_SERVER['REQUEST_METHOD'] === 'POST')
        {
            checkSession('post');
            $selected = isset($_POST['files']) && is_array($_POST['files']) ? self::ids($_POST['files'], 200) : array();
            $filtered = array();
            foreach ($selected as $fileId)
                if (isset($available[$fileId]) && !empty($available[$fileId]['is_download']))
                    $filtered[] = $fileId;
            if (!$filtered)
                fatal_lang_error('bd_choose_file', false);
            $primary = isset($_POST['primary']) ? (int) $_POST['primary'] : 0;
            if (!in_array($primary, $filtered, true))
                $primary = $filtered[0];
            $smcFunc['db_insert']('replace', '{db_prefix}bd_topic_files',
                array('id_topic'=>'int','id_primary'=>'int','selected_ids'=>'string','updated_by'=>'int','updated_at'=>'int'),
                array($id, $primary, implode(',', $filtered), (int) $user_info['id'], time()), array('id_topic'));
            redirectexit('action=boarddownloads;sa=topic;id=' . $id);
        }
        self::startPage('bd_manage', $txt['bd_choose_title']);
        censorText($topic['subject']);
        $context['bd_manage_topic'] = $topic;
        $context['bd_manage_files'] = $available;
        $context['bd_manage_choice'] = self::visibleFiles($available, self::choice($topic));
    }
}
