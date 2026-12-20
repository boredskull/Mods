<?php
/**
 * Topic Tags & Prefixes - SMF 2.1.x
 * Labels on topic and board pages.
 * (c) 2026 BoredSkull. ISC License.
 * @version 1.1.0
 */
if (!defined('SMF'))
    die('No direct access');

require_once(dirname(__FILE__) . '/TopicTags.php');

class BoredTopicTags_Display extends BoredTopicTags
{
    public static function boot()
    {
        loadLanguage('TopicTags');
    }

    /** SMF stores emoji as codes such as &#128293; where the database can't hold them. */
    public static function e($s)
    {
        return preg_replace('~&amp;(#\d{5,7};)~', '&$1', htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    public static function attachAssets($composer = false)
    {
        if (function_exists('loadCSSFile'))
            loadCSSFile('topic_tags.css', array('minimize' => false, 'order_pos' => 250), 'topic_tags');
        if ($composer && function_exists('loadJavaScriptFile'))
            loadJavaScriptFile('topic_tags.js', array('defer' => true, 'minimize' => false), 'topic_tags');
    }

    /**
     * Have SMF's own topic query bring the labels along, so that showing them takes no
     * queries. A slug only has a-z, 0-9 and hyphens, and names have no control characters.
     */
    public static function hookDisplayTopic(&$selects, &$tables, &$parameters)
    {
        global $smcFunc;
        if (!self::active())
            return;
        if (self::setting('tp_prefixes_enabled', 1))
        {
            array_push($selects, 'tpp.id_prefix AS tp_id_prefix', 'tpp.name AS tp_prefix_name', 'tpp.color AS tp_prefix_color', 'tpp.board_ids AS tp_prefix_boards');
            $tables[] = 'LEFT JOIN {db_prefix}tp_topic_prefix AS tpl ON (tpl.id_topic = t.id_topic)';
            $tables[] = 'LEFT JOIN {db_prefix}tp_prefixes AS tpp ON (tpp.id_prefix = tpl.id_prefix AND tpp.enabled = 1)';
        }
        if (self::setting('tp_tags_enabled', 1))
        {
            $parameters['tp_colon'] = ':';
            $parameters['tp_line'] = "\n";
            $item = 'CONCAT(tpt.id_tag, {string:tp_colon}, tpt.slug, {string:tp_colon}, tpt.name)';
            $list = $smcFunc['db_title'] === 'PostgreSQL' ? 'STRING_AGG(' . $item . ', {string:tp_line} ORDER BY tpt.name)' : 'GROUP_CONCAT(' . $item . ' ORDER BY tpt.name SEPARATOR {string:tp_line})';
            $selects[] = '(SELECT ' . $list . '
                FROM {db_prefix}tp_topic_tags AS tpx
                    INNER JOIN {db_prefix}tp_tags AS tpt ON (tpt.id_tag = tpx.id_tag AND tpt.enabled = 1)
                WHERE tpx.id_topic = t.id_topic) AS tp_tag_list';
        }
    }

    /** The labels that hookDisplayTopic() brought along. */
    private static function displayLabels($topic)
    {
        global $context;
        $info = isset($context['topicinfo']) ? $context['topicinfo'] : array();
        $tags = self::setting('tp_tags_enabled', 1);
        $prefixes = self::setting('tp_prefixes_enabled', 1);
        // MySQL cuts a long list off after 1,024 bytes.
        if (($tags && !array_key_exists('tp_tag_list', $info)) || ($prefixes && !array_key_exists('tp_id_prefix', $info))
            || ($tags && strlen((string) $info['tp_tag_list']) > 1000))
            return self::topicLabels(array($topic));
        $out = array();
        if ($prefixes && !empty($info['tp_id_prefix']) && self::inBoards($info['tp_prefix_boards'], $context['current_board']))
            $out['prefix'] = array('id_topic' => $topic, 'id_prefix' => $info['tp_id_prefix'], 'name' => $info['tp_prefix_name'], 'color' => $info['tp_prefix_color']);
        if ($tags && (string) $info['tp_tag_list'] !== '')
            foreach (explode("\n", $info['tp_tag_list']) as $item)
            {
                list ($id, $slug, $name) = explode(':', $item, 3);
                $out['tags'][] = array('id_topic' => $topic, 'id_tag' => $id, 'name' => $name, 'slug' => $slug);
            }
        return $out ? array($topic => $out) : array();
    }

    /** What canEdit() needs to know, from the topic that SMF has loaded already. */
    private static function displayOwner($topic)
    {
        global $context;
        if (empty($context['topicinfo']['id_first_msg']) || empty($context['current_board']))
            return null;
        $info = $context['topicinfo'];
        return array('id_topic' => $topic, 'id_board' => $context['current_board'], 'id_first_msg' => $info['id_first_msg'],
            'id_member_started' => $info['id_member_started'], 'approved' => $info['approved'], 'locked' => $info['locked'],
            // A topic is approved along with its first post.
            'first_post_time' => $info['topic_started_time'], 'first_post_approved' => $info['approved'], 'can_see' => 1);
    }

    /** Is a prefix for this board? No boards means all of them. */
    protected static function inBoards($list, $board)
    {
        return (string) $list === '' || in_array((int) $board, array_map('intval', explode(',', $list)), true);
    }

    public static function hookMessageIndex(&$buttons)
    {
        global $context;
        if (!self::active() || empty($context['topics']))
            return;
        $ids = array();
        foreach ($context['topics'] as $topic)
            if (!empty($topic['id']) && !empty($topic['approved']))
                $ids[] = (int) $topic['id'];
        $meta = self::topicLabels($ids);
        if (!$meta)
            return;
        self::attachAssets();
        foreach ($context['topics'] as &$topic)
        {
            $id = (int) $topic['id'];
            if (empty($meta[$id]))
                continue;
            $prefix = !empty($meta[$id]['prefix']) ? self::renderPrefix($meta[$id]['prefix']) : '';
            if ($prefix !== '')
                $topic['first_post']['link'] = $prefix . ' ' . $topic['first_post']['link'];
            if (!empty($meta[$id]['tags']))
                $topic['first_post']['link'] .= '<span class="tp-inline-tags">' . self::renderTags($meta[$id]['tags']) . '</span>';
        }
        unset($topic);
    }

    public static function hookDisplay(&$buttons)
    {
        global $context, $scripturl;
        if (!self::active())
            return;
        $topic = !empty($context['current_topic']) ? (int) $context['current_topic'] : 0;
        if (!$topic)
            return;
        $meta = self::displayLabels($topic);
        // Don't add HTML to $context['subject']: the quick reply copies it into a hidden
        // "subject" field, which broke the page and put markup into reply subjects.
        // A template layer shows the labels and moves them into the topic title.
        $labels = array('prefix' => '', 'tags' => '');
        if (!empty($meta[$topic]['prefix']))
            $labels['prefix'] = self::renderPrefix($meta[$topic]['prefix']);
        if (!empty($meta[$topic]['tags']))
            $labels['tags'] = '<span class="tp-topic-tags">' . self::renderTags($meta[$topic]['tags']) . '</span>';
        if ($labels['prefix'] !== '' || $labels['tags'] !== '')
        {
            self::attachAssets();
            loadTemplate('TopicTagsDisplay');
            $context['tp_display_labels'] = $labels;
            if (isset($context['template_layers']) && is_array($context['template_layers']) && !in_array('tp_display', $context['template_layers'], true))
                $context['template_layers'][] = 'tp_display';
        }
        if (self::canEdit($topic, self::displayOwner($topic)))
        {
            self::boot();
            $buttons['tp_edit'] = array('text' => 'tp_edit_button', 'url' => $scripturl . '?action=topiclabels;sa=edit;topic=' . $topic, 'active' => false);
        }
    }

    public static function renderPrefix($prefix)
    {
        global $scripturl;
        $color = preg_match('~^#[0-9a-fA-F]{6}$~', $prefix['color']) ? $prefix['color'] : '#427aa5';
        $rgb = array(hexdec(substr($color, 1, 2)), hexdec(substr($color, 3, 2)), hexdec(substr($color, 5, 2)));
        $dark = ($rgb[0]*299 + $rgb[1]*587 + $rgb[2]*114)/1000 < 150;
        return '<a class="tp-prefix" style="background-color:' . $color . ';color:' . ($dark ? '#ffffff' : '#172334') . '" href="' . $scripturl . '?action=topiclabels;sa=prefix;id=' . (int) $prefix['id_prefix'] . '">' . self::e($prefix['name']) . '</a>';
    }

    public static function renderTags($tags)
    {
        global $scripturl;
        $html = '';
        foreach ($tags as $tag)
            $html .= '<a class="tp-tag" href="' . $scripturl . '?action=topiclabels;sa=tag;tag=' . rawurlencode($tag['slug']) . '">#' . self::e($tag['name']) . '</a> ';
        return $html;
    }

    public static function topicOwner($topic)
    {
        global $smcFunc;
        $r = $smcFunc['db_query']('', '
            SELECT t.id_topic, t.id_board, t.id_first_msg, t.id_member_started, t.approved, t.locked,
                m.poster_time AS first_post_time, m.approved AS first_post_approved,
                CASE WHEN {query_see_board} THEN 1 ELSE 0 END AS can_see
            FROM {db_prefix}topics AS t
                INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
                INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
            WHERE t.id_topic = {int:topic} LIMIT 1', array('topic' => (int) $topic));
        $row = $smcFunc['db_fetch_assoc']($r);
        $smcFunc['db_free_result']($r);
        return $row ?: null;
    }

    /** SMF has the permissions for the current board already. Asking for another board's takes a query. */
    protected static function may($permission, $board)
    {
        global $board_info;
        if (!empty($board_info['id']) && (int) $board_info['id'] === (int) $board && empty($board_info['error']))
            return allowedTo($permission);
        return allowedTo($permission, $board);
    }

    public static function canEdit($topic, $owner = null)
    {
        global $user_info, $modSettings;
        if ($user_info['is_guest'] || !self::active())
            return false;
        if ($owner === null)
            $owner = self::topicOwner((int) $topic);
        // Having modify_own on a board must not bypass its current visibility.
        if (!$owner || empty($owner['can_see']))
            return false;
        $board = (int) $owner['id_board'];
        if (allowedTo('admin_forum'))
            return true;
        // SMF requires moderation permission to edit a locked discussion.
        if (!empty($owner['locked']) && !self::may('moderate_board', $board))
            return false;
        if (self::may('modify_any', $board))
            return true;
        if ((int) $owner['id_member_started'] !== (int) $user_info['id'] || !self::may('modify_own', $board))
            return false;
        // Match SMF's edit deadline, including its five-minute grace period.
        // Unapproved first posts are exempt while post moderation is active.
        if ((empty($modSettings['postmod_active']) || !empty($owner['first_post_approved'])) &&
            !empty($modSettings['edit_disable_time']) &&
            (int) $owner['first_post_time'] + ((int) $modSettings['edit_disable_time'] + 5) * 60 < time())
            return false;
        return true;
    }

    public static function topicLabels(array $ids)
    {
        global $smcFunc;
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids || !self::active())
            return array();
        $tags = self::setting('tp_tags_enabled', 1);
        $prefixes = self::setting('tp_prefixes_enabled', 1);
        // Prefixes and tags together. A topic's prefix repeats on each of its tags.
        $r = $smcFunc['db_query']('', '
            SELECT t.id_topic, t.id_board' . ($prefixes ? ', p.id_prefix, p.name AS prefix_name, p.color, p.board_ids' : '') . ($tags ? ', tg.id_tag, tg.name, tg.slug' : '') . '
            FROM {db_prefix}topics AS t' . ($prefixes ? '
                LEFT JOIN {db_prefix}tp_topic_prefix AS l ON (l.id_topic = t.id_topic)
                LEFT JOIN {db_prefix}tp_prefixes AS p ON (p.id_prefix = l.id_prefix AND p.enabled = 1)' : '') . ($tags ? '
                LEFT JOIN {db_prefix}tp_topic_tags AS x ON (x.id_topic = t.id_topic)
                LEFT JOIN {db_prefix}tp_tags AS tg ON (tg.id_tag = x.id_tag AND tg.enabled = 1)' : '') . '
            WHERE t.id_topic IN ({array_int:topics})' . ($tags ? '
            ORDER BY tg.name' : ''), array('topics' => $ids));
        $out = array();
        while ($row = $smcFunc['db_fetch_assoc']($r))
        {
            $topic = (int) $row['id_topic'];
            if (!empty($row['id_prefix']) && !isset($out[$topic]['prefix']) && self::inBoards($row['board_ids'], $row['id_board']))
                $out[$topic]['prefix'] = array('id_topic' => $topic, 'id_prefix' => $row['id_prefix'], 'name' => $row['prefix_name'], 'color' => $row['color']);
            if (!empty($row['id_tag']))
                $out[$topic]['tags'][] = array('id_topic' => $topic, 'id_tag' => $row['id_tag'], 'name' => $row['name'], 'slug' => $row['slug']);
        }
        $smcFunc['db_free_result']($r);
        return $out;
    }
}
