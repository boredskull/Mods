<?php
/**
 * Topic Tags & Prefixes - SMF 2.1.x
 * Posting, the tag and prefix pages, following and the label editor.
 * (c) 2026 BoredSkull. ISC License.
 * @version 1.1.0
 */
if (!defined('SMF'))
    die('No direct access');

require_once(dirname(__FILE__) . '/TopicTags-Display.php');

class BoredTopicTags_Pages extends BoredTopicTags_Display
{
    private static $prefixCache = null;

    public static function cleanName($name, $max = 32)
    {
        $name = preg_replace('~[\x00-\x1f\x7f<>\\[\\]]~u', '', trim((string) $name));
        $name = preg_replace('~\s+~u', ' ', $name);
        if (function_exists('mb_substr'))
            return mb_substr($name, 0, $max, 'UTF-8');
        return substr($name, 0, $max);
    }

    public static function slug($name)
    {
        $text = self::cleanName($name, 32);
        if (function_exists('iconv'))
        {
            $trans = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if ($trans !== false)
                $text = $trans;
        }
        $text = strtolower($text);
        $text = trim(preg_replace('~[^a-z0-9]+~', '-', $text), '-');
        if ($text === '')
            return 'tag-' . substr(sha1($name), 0, 12);
        // Preserve distinct technical tags such as C++, C# and C.
        if (preg_match('~[^\p{L}\p{N}\s-]~u', $name))
            $text .= '-' . substr(sha1(strtolower($name)), 0, 7);
        return substr($text, 0, 56);
    }

    public static function tagNames($raw)
    {
        $max = max(1, min(12, (int) self::setting('tp_max_tags', 5)));
        $out = array();
        if (!is_scalar($raw)) return $out;
        foreach (explode(',', (string) $raw) as $input)
        {
            // Some people type the # as well. It's shown in front of every tag.
            $name = self::cleanName(ltrim($input, "# \t\r\n"), 30);
            if ($name === '')
                continue;
            $slug = self::slug($name);
            $out[$slug] = $name;
            if (count($out) >= $max)
                break;
        }
        return $out;
    }

    public static function postForm()
    {
        global $context;
        $board = !empty($_REQUEST['board']) ? (int) $_REQUEST['board'] : (!empty($context['current_board']) ? (int) $context['current_board'] : 0);
        if (!$board || (!self::may('post_new', $board) && !self::may('post_unapproved_topics', $board)))
            return;
        $prefixes = self::prefixesForBoard($board);
        $choice = array();
        foreach ($prefixes as $p)
            $choice[] = array('id' => (int) $p['id_prefix'], 'name' => preg_replace_callback('~&#\d{5,7};~', function ($m) { return html_entity_decode($m[0], ENT_QUOTES, 'UTF-8'); }, $p['name']), 'color' => $p['color']);
        $data = array(
            'prefixes' => $choice,
            'maxTags' => max(1, min(12, (int) self::setting('tp_max_tags', 5))),
            'tagsEnabled' => (bool) self::setting('tp_tags_enabled', 1),
            'prefixEnabled' => (bool) self::setting('tp_prefixes_enabled', 1),
            // Keep what the member entered when the post form is shown again (preview or error).
            'selectedPrefix' => isset($_POST['tp_prefix']) && is_scalar($_POST['tp_prefix']) ? (int) $_POST['tp_prefix'] : 0,
            'tags' => isset($_POST['tp_tags']) && is_scalar($_POST['tp_tags']) ? self::cleanName($_POST['tp_tags'], 350) : '',
            'label' => 'Topic labels',
            'tagsLabel' => 'Tags (comma-separated)',
            'prefixLabel' => 'Topic prefix',
        );
        self::attachAssets(true);
        // A JSON data island. JS attaches fields to the existing native SMF post form.
        $context['html_headers'] .= '<script>window.boredTopicTagsComposer=' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
    }

    /**
     * SMF calls integrate_create_topic only after the new topic row exists.
     * integrate_after_create_post is too early: its topic id is still empty.
     */
    public static function hookCreateTopic(&$msgOptions, &$topicOptions, &$posterOptions)
    {
        global $user_info;
        if (!self::active() || empty($_POST['tp_meta_marker']) || empty($user_info['id']))
            return;

        $topic = !empty($topicOptions['id']) ? (int) $topicOptions['id'] : 0;
        $message = !empty($msgOptions['id']) ? (int) $msgOptions['id'] : 0;
        if (!$topic || !$message || (int) $posterOptions['id'] !== (int) $user_info['id'])
            return;

        // This hook is only for new topics, so SMF has just made it with these details.
        $board = !empty($topicOptions['board']) ? (int) $topicOptions['board'] : 0;
        self::saveLabels($topic, $board, isset($_POST['tp_tags']) ? $_POST['tp_tags'] : '', isset($_POST['tp_prefix']) && is_scalar($_POST['tp_prefix']) ? (int) $_POST['tp_prefix'] : 0, true);
    }

    public static function hookRemoveTopics($topics)
    {
        global $smcFunc;
        if (!is_array($topics)) $topics = array($topics);
        $ids = array_values(array_unique(array_filter(array_map('intval', $topics))));
        if (!$ids) return;
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_topic_tags WHERE id_topic IN ({array_int:topics})', array('topics' => $ids));
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_topic_prefix WHERE id_topic IN ({array_int:topics})', array('topics' => $ids));
        self::clearCache();
    }

    public static function hookDeleteMembers($users)
    {
        global $smcFunc;
        if ($users = array_filter(array_map('intval', (array) $users)))
            $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_follows WHERE id_member IN ({array_int:members})', array('members' => $users));
    }

    public static function allPrefixes()
    {
        global $smcFunc;
        if (self::$prefixCache !== null)
            return self::$prefixCache;
        $r = $smcFunc['db_query']('', 'SELECT id_prefix, name, color, board_ids, sort_order, enabled FROM {db_prefix}tp_prefixes ORDER BY sort_order, name', array());
        self::$prefixCache = array();
        while ($p = $smcFunc['db_fetch_assoc']($r))
            self::$prefixCache[(int) $p['id_prefix']] = $p;
        $smcFunc['db_free_result']($r);
        return self::$prefixCache;
    }

    public static function prefixesForBoard($board)
    {
        $out = array();
        if (!self::setting('tp_prefixes_enabled', 1))
            return $out;
        foreach (self::allPrefixes() as $p)
        {
            if (!empty($p['enabled']) && self::inBoards($p['board_ids'], $board))
                $out[] = $p;
        }
        return $out;
    }

    /** Save a topic's labels. $new means that it was just made, so it has none yet. */
    public static function saveLabels($topic, $board, $rawTags, $prefixId, $new = false)
    {
        global $smcFunc;
        $topic = (int) $topic;
        if (!$topic || !$board || !self::active())
            return;
        $allowedPrefix = 0;
        if (self::setting('tp_prefixes_enabled', 1))
        {
            if ($prefixId)
                foreach (self::prefixesForBoard($board) as $p)
                    if ((int) $p['id_prefix'] === (int) $prefixId)
                        $allowedPrefix = (int) $prefixId;
            if ($allowedPrefix)
                $smcFunc['db_insert']('replace', '{db_prefix}tp_topic_prefix', array('id_topic' => 'int', 'id_prefix' => 'int'), array($topic, $allowedPrefix), array('id_topic'));
            elseif (!$new)
                $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_topic_prefix WHERE id_topic = {int:topic}', array('topic' => $topic));
        }

        $ids = array();
        if (self::setting('tp_tags_enabled', 1))
        {
            $ids = self::tagIds(self::tagNames($rawTags));
            $current = array();
            if (!$new)
            {
                // Tags that are switched off aren't on the form, so they stay as they are.
                $r = $smcFunc['db_query']('', '
                    SELECT x.id_tag
                    FROM {db_prefix}tp_topic_tags AS x
                        INNER JOIN {db_prefix}tp_tags AS t ON (t.id_tag = x.id_tag AND t.enabled = {int:yes})
                    WHERE x.id_topic = {int:topic}', array('topic' => $topic, 'yes' => 1));
                while ($row = $smcFunc['db_fetch_assoc']($r))
                    $current[] = (int) $row['id_tag'];
                $smcFunc['db_free_result']($r);
            }
            if ($gone = array_diff($current, $ids))
                $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_topic_tags WHERE id_topic = {int:topic} AND id_tag IN ({array_int:tags})', array('topic' => $topic, 'tags' => $gone));
            $rows = array();
            foreach (array_diff($ids, $current) as $tag)
                $rows[] = array($topic, $tag);
            if ($rows)
                $smcFunc['db_insert']('ignore', '{db_prefix}tp_topic_tags', array('id_topic' => 'int', 'id_tag' => 'int'), $rows, array('id_topic', 'id_tag'));
        }
        if (!$new || $ids || $allowedPrefix)
            self::clearCache();
        // Consumers can invalidate caches, index tags or emit their own notifications.
        call_integration_hook('integrate_tp_topic_labels_saved', array($topic, $ids, $allowedPrefix));
    }

    /** IDs of the tags with these names, making the new ones if the member may. */
    private static function tagIds(array $names)
    {
        global $smcFunc, $user_info;
        if (!$names)
            return array();
        $found = self::tagsBySlug(array_keys($names));
        $rows = array();
        // Slugs of only digits come back from the array as numbers.
        foreach ($names as $slug => $name)
            if (!isset($found[$slug]))
                $rows[] = array((string) $slug, $name, (int) $user_info['id'], 1, time());
        if ($rows && (self::setting('tp_member_tags', 1) || allowedTo('admin_forum')))
        {
            $smcFunc['db_insert']('ignore', '{db_prefix}tp_tags', array('slug' => 'string-64', 'name' => 'string-40', 'created_by' => 'int', 'enabled' => 'int', 'created_at' => 'int'), $rows, array('slug'));
            // A disabled tag with this slug makes the insert a no-op; never attach it.
            $found = self::tagsBySlug(array_keys($names));
        }
        $ids = array();
        foreach ($names as $slug => $name)
            if (isset($found[$slug]))
                $ids[] = $found[$slug];
        return $ids;
    }

    private static function tagsBySlug(array $slugs)
    {
        global $smcFunc;
        $found = array();
        $r = $smcFunc['db_query']('', 'SELECT id_tag, slug FROM {db_prefix}tp_tags WHERE slug IN ({array_string:slugs}) AND enabled = {int:enabled}', array('slugs' => array_map('strval', $slugs), 'enabled' => 1));
        while ($row = $smcFunc['db_fetch_assoc']($r))
            $found[$row['slug']] = (int) $row['id_tag'];
        $smcFunc['db_free_result']($r);
        return $found;
    }

    public static function dispatch()
    {
        global $context, $txt;
        self::boot();
        if (!self::active())
            fatal_lang_error('feature_disabled', false);
        self::attachAssets();
        loadTemplate('TopicTags');
        $context['page_title'] = $txt['tp_title'];
        $sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) ? $_REQUEST['sa'] : 'browse';
        if ($sa === 'edit')
            return self::editPage();
        if ($sa === 'toggle')
            return self::toggleFollow();
        if ($sa === 'following')
        {
            if (!self::setting('tp_follow_enabled', 1) || !self::setting('tp_tags_enabled', 1))
                fatal_lang_error('no_access', false);
            return self::followingPage();
        }
        if ($sa === 'prefix')
        {
            if (!self::setting('tp_prefixes_enabled', 1))
                fatal_lang_error('no_access', false);
            return self::listPage('prefix');
        }
        if ($sa === 'tag')
        {
            if (!self::setting('tp_tags_enabled', 1))
                fatal_lang_error('no_access', false);
            return self::listPage('tag');
        }
        return self::browsePage();
    }

    /**
     * How often each tag and prefix is used. Counting reads every label on the forum, so
     * the result is kept for five minutes, or until labels change. Members who can see the
     * same boards share it. SMF changes settings_updated when boards are edited.
     */
    private static function labelCounts()
    {
        global $smcFunc, $user_info, $modSettings;
        $key = md5(implode('|', array(self::VERSION, $user_info['query_see_board'], isset($modSettings['settings_updated']) ? $modSettings['settings_updated'] : 0,
            self::setting('tp_tags_enabled', 1), self::setting('tp_prefixes_enabled', 1))));
        $r = $smcFunc['db_query']('', 'SELECT data FROM {db_prefix}tp_cache WHERE cache_key = {string:key} AND expires > {int:now}', array('key' => $key, 'now' => time()));
        $row = $smcFunc['db_fetch_assoc']($r);
        $smcFunc['db_free_result']($r);
        if ($row && is_array($data = json_decode($row['data'], true)))
            return $data;

        $data = array(
            'tags' => self::setting('tp_tags_enabled', 1) ? self::countTags('') : array(),
            'prefixes' => self::setting('tp_prefixes_enabled', 1) ? self::countPrefixes() : array(),
        );
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_cache WHERE expires <= {int:now}', array('now' => time()));
        $smcFunc['db_insert']('replace', '{db_prefix}tp_cache', array('cache_key' => 'string-32', 'expires' => 'int', 'data' => 'string'),
            array($key, time() + 300, json_encode($data)), array('cache_key'));
        return $data;
    }

    public static function clearCache()
    {
        global $smcFunc;
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_cache WHERE expires > {int:zero}', array('zero' => 0));
    }

    /** Tags with at least one visible and approved topic, most used first. */
    private static function countTags($q)
    {
        global $smcFunc;
        // Count for each board first, so access is only looked at once for each.
        $r = $smcFunc['db_query']('', '
            SELECT tg.id_tag, tg.name, tg.slug, SUM(c.topics) AS topic_count
            FROM (
                    SELECT x.id_tag, t.id_board, COUNT(*) AS topics
                    FROM {db_prefix}tp_topic_tags AS x' . ($q === '' ? '' : '
                        INNER JOIN {db_prefix}tp_tags AS tn ON (tn.id_tag = x.id_tag AND tn.name LIKE {string:q})') . '
                        INNER JOIN {db_prefix}topics AS t ON (t.id_topic = x.id_topic)
                    WHERE t.approved = {int:yes}
                    GROUP BY x.id_tag, t.id_board
                ) AS c
                INNER JOIN {db_prefix}boards AS b ON (b.id_board = c.id_board)
                INNER JOIN {db_prefix}tp_tags AS tg ON (tg.id_tag = c.id_tag)
            WHERE tg.enabled = {int:yes} AND {query_see_board}
            GROUP BY tg.id_tag, tg.name, tg.slug
            ORDER BY topic_count DESC, tg.name ASC
            LIMIT 150', array('q' => '%' . $smcFunc['db_escape_wildcard_string']($q) . '%', 'yes' => 1));
        $tags = array();
        while ($row = $smcFunc['db_fetch_assoc']($r))
            $tags[] = $row;
        $smcFunc['db_free_result']($r);
        return $tags;
    }

    private static function countPrefixes()
    {
        global $smcFunc;
        $r = $smcFunc['db_query']('', '
            SELECT c.id_prefix, c.id_board, c.topics
            FROM (
                    SELECT x.id_prefix, t.id_board, COUNT(*) AS topics
                    FROM {db_prefix}tp_topic_prefix AS x
                        INNER JOIN {db_prefix}topics AS t ON (t.id_topic = x.id_topic)
                    WHERE t.approved = {int:yes}
                    GROUP BY x.id_prefix, t.id_board
                ) AS c
                INNER JOIN {db_prefix}boards AS b ON (b.id_board = c.id_board)
            WHERE {query_see_board}', array('yes' => 1));
        $all = self::allPrefixes();
        $data = array();
        while ($row = $smcFunc['db_fetch_assoc']($r))
        {
            $id = (int) $row['id_prefix'];
            if (empty($all[$id]['enabled']) || !self::inBoards($all[$id]['board_ids'], $row['id_board']))
                continue;
            if (!isset($data[$id]))
                $data[$id] = array('id_prefix' => $id, 'name' => $all[$id]['name'], 'color' => $all[$id]['color'], 'topic_count' => 0);
            $data[$id]['topic_count'] += (int) $row['topics'];
        }
        $smcFunc['db_free_result']($r);
        usort($data, function ($a, $b) { return $b['topic_count'] <=> $a['topic_count'] ?: strcasecmp($a['name'], $b['name']); });
        return array_slice($data, 0, 80);
    }

    public static function browsePage()
    {
        global $context, $user_info;
        $q = isset($_GET['q']) && is_string($_GET['q']) ? self::cleanName($_GET['q'], 32) : '';
        $counts = self::labelCounts();
        $context['tp'] = array('mode' => 'browse', 'tags' => $q !== '' && self::setting('tp_tags_enabled', 1) ? self::countTags($q) : $counts['tags'],
            'search' => $q, 'prefixes' => $counts['prefixes'],
            'can_follow' => !$user_info['is_guest'] && self::setting('tp_tags_enabled', 1) && self::setting('tp_follow_enabled', 1));
        $context['sub_template'] = 'tp_browse';
    }

    /** A tag by slug or ID, and whether the member follows it. */
    private static function currentTag($column, $value)
    {
        global $smcFunc, $user_info;
        $r = $smcFunc['db_query']('', '
            SELECT t.id_tag, t.name, t.slug, f.id_member AS following
            FROM {db_prefix}tp_tags AS t
                LEFT JOIN {db_prefix}tp_follows AS f ON (f.id_tag = t.id_tag AND f.id_member = {int:member})
            WHERE ' . ($column === 'slug' ? 't.slug = {string:value}' : 't.id_tag = {int:value}') . ' AND t.enabled = {int:yes}
            LIMIT 1', array('value' => $value, 'member' => (int) $user_info['id'], 'yes' => 1));
        $tag = $smcFunc['db_fetch_assoc']($r);
        $smcFunc['db_free_result']($r);
        return $tag ?: null;
    }

    /** Topics with a tag or prefix that the member can see, as a FROM and WHERE. */
    private static function labelledTopics($type, $prefix)
    {
        // Do not disclose tags or prefix names which exist only in private boards.
        return '
                    FROM {db_prefix}' . ($type === 'tag' ? 'tp_topic_tags' : 'tp_topic_prefix') . ' AS x
                        INNER JOIN {db_prefix}topics AS t ON (t.id_topic = x.id_topic)
                        INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
                    WHERE x.' . ($type === 'tag' ? 'id_tag' : 'id_prefix') . ' = {int:item} AND t.approved = {int:approved} AND {query_see_board}'
                        . ($prefix && $prefix['board_ids'] !== '' ? ' AND t.id_board IN ({array_int:boards})' : '');
    }

    private static function hasVisibleLabel($type, $id, $prefix = null)
    {
        global $smcFunc;
        $r = $smcFunc['db_query']('', 'SELECT t.id_topic' . self::labelledTopics($type, $prefix) . ' LIMIT 1',
            array('item' => (int) $id, 'approved' => 1, 'boards' => $prefix ? array_map('intval', explode(',', $prefix['board_ids'])) : array(0)));
        $found = (bool) $smcFunc['db_fetch_assoc']($r);
        $smcFunc['db_free_result']($r);
        return $found;
    }

    public static function listPage($type)
    {
        global $context, $smcFunc, $user_info;
        $prefix = null;
        $tag = null;
        if ($type === 'tag')
        {
            $slug = isset($_GET['tag']) && is_string($_GET['tag']) ? preg_replace('~[^a-z0-9-]~', '', strtolower($_GET['tag'])) : '';
            $tag = self::currentTag('slug', $slug);
            $id = $tag ? (int) $tag['id_tag'] : 0;
        }
        else
        {
            $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
            $prefixes = self::allPrefixes();
            $prefix = isset($prefixes[$id]) && !empty($prefixes[$id]['enabled']) ? $prefixes[$id] : null;
        }
        if (!$tag && !$prefix)
            fatal_lang_error('no_access', false);
        $sort = isset($_GET['sort']) && $_GET['sort'] === 'popular' ? 'popular' : 'recent';
        $start = min(5000, max(0, (int) (isset($_GET['start']) ? $_GET['start'] : 0)));
        // Pick the 25 topics first, so messages are only looked up for those.
        $r = $smcFunc['db_query']('', '
            SELECT s.id_topic, s.id_board, s.num_replies, s.num_views, s.id_last_msg,
                mf.subject, s.board_name, m.poster_time, m.poster_name
            FROM (
                    SELECT t.id_topic, t.id_board, t.num_replies, t.num_views, t.id_first_msg, t.id_last_msg, b.name AS board_name' . self::labelledTopics($type, $prefix) . '
                    ORDER BY ' . ($sort === 'popular' ? 't.num_replies DESC, ' : '') . 't.id_last_msg DESC
                    LIMIT 26 OFFSET {int:offset}
                ) AS s
                INNER JOIN {db_prefix}messages AS mf ON (mf.id_msg = s.id_first_msg)
                INNER JOIN {db_prefix}messages AS m ON (m.id_msg = s.id_last_msg)
            ORDER BY ' . ($sort === 'popular' ? 's.num_replies DESC, ' : '') . 's.id_last_msg DESC',
            array('item' => $id, 'approved' => 1, 'offset' => $start, 'boards' => $prefix ? array_map('intval', explode(',', $prefix['board_ids'])) : array(0)));
        $rows = array();
        while ($row = $smcFunc['db_fetch_assoc']($r))
            $rows[] = $row;
        $smcFunc['db_free_result']($r);
        if (!$rows && (!$start || !self::hasVisibleLabel($type, $id, $prefix)))
            fatal_lang_error('no_access', false);
        $more = count($rows) > 25 && $start < 5000;
        $rows = array_slice($rows, 0, 25);
        $context['page_title'] = $tag ? $tag['name'] : $prefix['name'];
        $context['tp'] = array('mode' => $type, 'title' => $context['page_title'], 'tag' => $tag, 'prefix' => $prefix,
            'items' => $rows, 'sort' => $sort, 'start' => $start, 'more' => $more,
            'following' => $tag && !$user_info['is_guest'] && !empty($tag['following']));
        $context['sub_template'] = 'tp_list';
    }

    public static function toggleFollow()
    {
        global $user_info, $smcFunc;
        is_not_guest();
        checkSession('post');
        if (!self::setting('tp_tags_enabled', 1) || !self::setting('tp_follow_enabled', 1))
            fatal_lang_error('no_access', false);
        $id = isset($_POST['tag']) ? (int) $_POST['tag'] : 0;
        $tag = self::currentTag('id', $id);
        if (!$tag || (empty($tag['following']) && !self::hasVisibleLabel('tag', $id)))
            fatal_lang_error('no_access', false);
        if (!empty($tag['following']))
            $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_follows WHERE id_tag = {int:tag} AND id_member = {int:member}', array('tag' => $id, 'member' => (int) $user_info['id']));
        else
            $smcFunc['db_insert']('ignore', '{db_prefix}tp_follows', array('id_tag' => 'int', 'id_member' => 'int', 'seen_at' => 'int', 'seen_msg' => 'int'), array($id, (int) $user_info['id'], time(), self::newestMessage()), array('id_tag', 'id_member'));
        redirectexit('action=topiclabels;sa=tag;tag=' . rawurlencode($tag['slug']));
    }

    public static function followingPage()
    {
        global $smcFunc, $context, $user_info;
        is_not_guest();
        $id = (int) $user_info['id'];
        if (isset($_POST['mark_seen']))
        {
            checkSession('post');
            $smcFunc['db_query']('', 'UPDATE {db_prefix}tp_follows SET seen_at = {int:now}, seen_msg = {int:newest} WHERE id_member = {int:member}', array('now' => time(), 'newest' => self::newestMessage(), 'member' => $id));
            redirectexit('action=topiclabels;sa=following');
        }
        self::updateSeen($id);
        // Topics newer than the last message there was when the member looked.
        $r = $smcFunc['db_query']('', '
            SELECT tg.id_tag, tg.name, tg.slug, f.seen_at, SUM(CASE WHEN t.id_first_msg > f.seen_msg THEN 1 ELSE 0 END) AS new_topics
            FROM {db_prefix}tp_follows AS f
                INNER JOIN {db_prefix}tp_tags AS tg ON (tg.id_tag = f.id_tag AND tg.enabled = {int:yes})
                INNER JOIN {db_prefix}tp_topic_tags AS x ON (x.id_tag = f.id_tag)
                INNER JOIN {db_prefix}topics AS t ON (t.id_topic = x.id_topic AND t.approved = {int:yes})
                INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
            WHERE f.id_member = {int:member} AND {query_see_board}
            GROUP BY tg.id_tag, tg.name, tg.slug, f.seen_at
            ORDER BY tg.name LIMIT 500', array('member' => $id, 'yes' => 1));
        $tags = array();
        while ($row = $smcFunc['db_fetch_assoc']($r))
            $tags[] = $row;
        $smcFunc['db_free_result']($r);
        $context['tp'] = array('mode' => 'following', 'tags' => $tags);
        $context['sub_template'] = 'tp_following';
    }

    private static function newestMessage()
    {
        global $modSettings;
        return isset($modSettings['maxMsgID']) ? (int) $modSettings['maxMsgID'] : 0;
    }

    /** Follows from before 1.1.0 only have a time. Find the message to go with it, once. */
    private static function updateSeen($member)
    {
        global $smcFunc;
        $r = $smcFunc['db_query']('', '
            SELECT f.id_tag, MAX(CASE WHEN m.poster_time <= f.seen_at THEN t.id_first_msg ELSE 0 END) AS seen_msg
            FROM {db_prefix}tp_follows AS f
                INNER JOIN {db_prefix}tp_topic_tags AS x ON (x.id_tag = f.id_tag)
                INNER JOIN {db_prefix}topics AS t ON (t.id_topic = x.id_topic)
                INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
            WHERE f.id_member = {int:member} AND f.seen_msg = {int:zero}
            GROUP BY f.id_tag', array('member' => $member, 'zero' => 0));
        $seen = array();
        while ($row = $smcFunc['db_fetch_assoc']($r))
            $seen[max(1, (int) $row['seen_msg'])][] = (int) $row['id_tag'];
        $smcFunc['db_free_result']($r);
        foreach ($seen as $message => $tags)
            $smcFunc['db_query']('', 'UPDATE {db_prefix}tp_follows SET seen_msg = {int:message} WHERE id_member = {int:member} AND id_tag IN ({array_int:tags})',
                array('message' => $message, 'member' => $member, 'tags' => $tags));
    }

    public static function editPage()
    {
        global $context;
        $topic = isset($_REQUEST['topic']) ? (int) $_REQUEST['topic'] : 0;
        $owner = self::topicOwner($topic);
        if (!$owner || !self::canEdit($topic, $owner))
            fatal_lang_error('no_access', false);
        $board = (int) $owner['id_board'];
        if (isset($_POST['save_labels']))
        {
            checkSession('post');
            self::saveLabels($topic, $board, isset($_POST['tp_tags']) ? $_POST['tp_tags'] : '', isset($_POST['tp_prefix']) && is_scalar($_POST['tp_prefix']) ? (int) $_POST['tp_prefix'] : 0);
            redirectexit('topic=' . $topic . '.0');
        }
        $meta = self::topicLabels(array($topic));
        $current = isset($meta[$topic]) ? $meta[$topic] : array();
        $context['page_title'] = 'Edit tags and prefix';
        $context['tp'] = array('mode' => 'edit', 'topic' => $topic, 'prefix' => isset($current['prefix']) ? (int) $current['prefix']['id_prefix'] : 0,
            'tags' => isset($current['tags']) ? implode(', ', array_column($current['tags'], 'name')) : '',
            'prefixes' => self::prefixesForBoard($board), 'can_tags' => (bool) self::setting('tp_tags_enabled', 1), 'can_prefixes' => (bool) self::setting('tp_prefixes_enabled', 1),
            'max_tags' => (int) self::setting('tp_max_tags', 5));
        $context['sub_template'] = 'tp_edit';
    }
}

function tp_dispatch() { BoredTopicTags_Pages::dispatch(); }
