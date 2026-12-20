<?php
/**
 * Knowledge Base 1.1.0 - standalone SMF 2.1.x knowledge articles.
 * Articles, revisions, and who can see them.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
    die('No direct access');

require_once(__DIR__ . '/KnowledgeBase.php');

class BoredKnowledgeBase_Core extends BoredKnowledgeBase
{
    /** SMF stores emoji as codes such as &#128293; where the database can't hold them. */
    public static function e($s)
    {
        return preg_replace('~&amp;(#\d{5,7};)~', '&$1', htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    /** Article text for display, with the forum's word censor. */
    public static function text($s)
    {
        return self::e(censorText($s));
    }

    /** Escape a name SMF already stores HTML-escaped (member names), without double-escaping. */
    public static function name($s)
    {
        return htmlspecialchars(html_entity_decode((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Body HTML. Bodies are stored as typed, but SMF's parse_bbc() expects
     * HTML-escaped input (as forum posts are stored), so escape first.
     */
    public static function renderBody($body)
    {
        global $smcFunc;
        // censorText() needs a variable.
        $body = (string) $body;
        censorText($body);
        return parse_bbc($smcFunc['htmlspecialchars']($body, ENT_QUOTES));
    }

    /**
     * SQL: can guests read board alias b? SMF 2.1 decides visibility from
     * board_permissions_view (not the legacy boards.member_groups list, which
     * other mods may not keep in step), honouring deny rows when enabled.
     */
    public static function guestBoardSql($alias = 'b')
    {
        global $modSettings;
        $sql = 'EXISTS (SELECT 1 FROM {db_prefix}board_permissions_view AS kb_gv
                WHERE kb_gv.id_board = ' . $alias . '.id_board AND kb_gv.id_group = -1 AND kb_gv.deny = 0)';
        if (!empty($modSettings['deny_boards_access']))
            $sql .= ' AND NOT EXISTS (SELECT 1 FROM {db_prefix}board_permissions_view AS kb_gd
                WHERE kb_gd.id_board = ' . $alias . '.id_board AND kb_gd.id_group = -1 AND kb_gd.deny = 1)';
        return $sql;
    }

    /** Detect the optional Q&A mod through its registered SMF integration hooks. */
    public static function qaAvailable()
    {
        global $modSettings;
        if (class_exists('QA', false) && method_exists('QA', 'enabled'))
            return true;

        // SMF stores registered integration callbacks in modSettings.
        // Match the Q&A class callback, not an unrelated setting or table.
        foreach ($modSettings as $key => $callbacks)
        {
            if (strpos((string) $key, 'integrate_') !== 0 || !is_string($callbacks))
                continue;
            if (preg_match('~(?:^|[,\\n])\\s*(?:[^,\\n]*[|])?QA::[A-Za-z_][A-Za-z_0-9]*~', $callbacks))
                return true;
        }
        return false;
    }

    public static function canReview()
    {
        return allowedTo('kb_review') || allowedTo('admin_forum');
    }

    public static function canManage()
    {
        return allowedTo('admin_forum');
    }

    public static function canEdit($article)
    {
        global $user_info;
        if (empty($article) || $article['status'] === 'archived' || $user_info['is_guest'])
            return false;
        return allowedTo('admin_forum') || allowedTo('kb_edit_any') ||
            ((int) $article['id_author'] === (int) $user_info['id'] && allowedTo('kb_edit_own'));
    }

    public static function canView($article)
    {
        global $user_info;
        if (!$article)
            return false;
        // The copied source is never declassified. If a public Q&A source becomes
        // restricted, the linked article is withheld from everyone until reviewed.
        if (!empty($article['source_topic']) && !self::publicSource((int) $article['source_topic'], (int) $article['source_msg']))
            return false;
        if ($article['status'] === 'published')
            return !empty($article['category_enabled']) || self::canManage() || self::canReview() || self::canEdit($article);
        // Only administrators can archive an article, and they need to see it to restore it.
        if ($article['status'] === 'archived' && self::canManage())
            return true;
        // A submitted revision is visible to the reviser and reviewers; an
        // unsubmitted draft belongs to its reviser (plus administrators).
        return self::canViewPending($article);
    }

    /** Only reviewers see submitted proposals. Drafts stay with their editor. */
    public static function canViewPending($article)
    {
        global $user_info;
        if (empty($article['pending_revision']) || $user_info['is_guest'])
            return false;
        if (self::canManage())
            return true;
        $r = self::loadRevision((int) $article['pending_revision'], (int) $article['id_article']);
        return $r && ((int) $r['id_editor'] === (int) $user_info['id']
            || (!empty($article['pending_submitted']) && self::canReview()));
    }

    /**
     * Is the original answer still approved, and can guests and this member read its board?
     * Both are looked up together, and once.
     */
    private static function sourceAccess($topic, $msg)
    {
        global $smcFunc;
        static $known = array();
        if ($topic <= 0 || $msg <= 0)
            return array('guests' => false, 'member' => false);
        if (!isset($known[$topic . '-' . $msg]))
        {
            $r = $smcFunc['db_query']('', '
                SELECT CASE WHEN ' . self::guestBoardSql('b') . ' THEN 1 ELSE 0 END AS guests,
                    CASE WHEN {query_see_board} THEN 1 ELSE 0 END AS member
                FROM {db_prefix}topics AS t
                    INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
                    INNER JOIN {db_prefix}messages AS m ON (m.id_msg = {int:msg} AND m.id_topic = t.id_topic)
                WHERE t.id_topic = {int:topic} AND t.approved = {int:yes} AND m.approved = {int:yes}
                LIMIT 1', array('topic' => (int) $topic, 'msg' => (int) $msg, 'yes' => 1));
            $row = $smcFunc['db_fetch_assoc']($r);
            $smcFunc['db_free_result']($r);
            $known[$topic . '-' . $msg] = array('guests' => !empty($row['guests']), 'member' => !empty($row['member']));
        }
        return $known[$topic . '-' . $msg];
    }

    /** A publicly accessible KB must never copy material from a restricted Q&A board. */
    public static function publicSource($topic, $msg)
    {
        $access = self::sourceAccess((int) $topic, (int) $msg);
        return $access['guests'];
    }

    /** Check original visibility again before showing a source link. */
    public static function safeSourceLink($topic, $msg)
    {
        global $scripturl;
        $access = self::sourceAccess((int) $topic, (int) $msg);
        return $access['member'] ? $scripturl . '?topic=' . (int) $topic . '.msg' . (int) $msg . '#msg' . (int) $msg : '';
    }

    /** Public articles, previously approved revisions, and authorised proposals. */
    public static function canViewRevision($article, $revision)
    {
        global $user_info;
        if (!$article || !$revision || $user_info['is_guest'])
            return false;
        if (!empty($revision['is_published']))
            return self::canEdit($article) || self::canReview() || self::canManage();
        if (self::canManage() || (int) $revision['id_editor'] === (int) $user_info['id'])
            return true;
        return self::canReview() && !empty($article['pending_submitted'])
            && (int) $article['pending_revision'] === (int) $revision['id_revision'];
    }

    /** With $revision, what's published comes along too, as rev_title and so on. */
    public static function loadArticle($id, $revision = false)
    {
        global $smcFunc;
        if ($id <= 0)
            return null;
        $r = $smcFunc['db_query']('', '
            SELECT a.*, c.name AS category_name, c.enabled AS category_enabled,
                COALESCE(mem.real_name, {string:former}) AS author_name' . ($revision ? ',
                r.id_revision AS rev_id_revision, r.title AS rev_title, r.summary AS rev_summary, r.body AS rev_body' : '') . '
            FROM {db_prefix}kb_articles AS a
                INNER JOIN {db_prefix}kb_categories AS c ON (c.id_category = a.id_category)
                LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = a.id_author)' . ($revision ? '
                LEFT JOIN {db_prefix}kb_revisions AS r ON (r.id_revision = a.current_revision AND r.id_article = a.id_article)' : '') . '
            WHERE a.id_article = {int:id}
            LIMIT 1', array('id' => (int) $id, 'former' => 'Former member'));
        $a = $smcFunc['db_fetch_assoc']($r);
        $smcFunc['db_free_result']($r);
        return $a ?: null;
    }

    public static function loadRevision($id, $article)
    {
        global $smcFunc;
        // A revision never changes once it's saved, apart from being published.
        static $loaded = array();
        if ($id <= 0)
            return null;
        if (isset($loaded[$id . '-' . $article]))
            return $loaded[$id . '-' . $article];
        $r = $smcFunc['db_query']('', '
            SELECT r.*, COALESCE(mem.real_name, {string:former}) AS editor_name
            FROM {db_prefix}kb_revisions AS r
                LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = r.id_editor)
            WHERE r.id_revision = {int:rev} AND r.id_article = {int:article}
            LIMIT 1', array('rev' => (int) $id, 'article' => (int) $article, 'former' => 'Former member'));
        $row = $smcFunc['db_fetch_assoc']($r);
        $smcFunc['db_free_result']($r);
        if ($row)
            $loaded[$id . '-' . $article] = $row;
        return $row ?: null;
    }

    public static function currentRevision($article, $editor = false)
    {
        $id = $editor && !empty($article['pending_revision']) ? (int) $article['pending_revision'] : (int) $article['current_revision'];
        return self::loadRevision($id, (int) $article['id_article']);
    }

    /** There are only a few, so all of them are loaded once. */
    public static function categories($includeDisabled = false)
    {
        global $smcFunc;
        static $all = null;
        if ($all === null)
        {
            $all = array();
            $r = $smcFunc['db_query']('', '
                SELECT id_category, name, description, enabled, sort_order
                FROM {db_prefix}kb_categories
                ORDER BY sort_order, name, id_category', array());
            while ($row = $smcFunc['db_fetch_assoc']($r))
                $all[] = $row;
            $smcFunc['db_free_result']($r);
        }
        return $includeDisabled ? $all : array_values(array_filter($all, function ($category) { return !empty($category['enabled']); }));
    }

    public static function validCategory($id)
    {
        foreach (self::categories(false) as $c)
            if ((int) $c['id_category'] === (int) $id)
                return true;
        return false;
    }

    /** Only allow extracting an accepted, approved answer in a currently visible Q&A board. */
    public static function qaSource($topic)
    {
        global $smcFunc;
        if (!self::setting('qa_integration', 1) || !class_exists('QA', false) || !QA::enabled() || $topic <= 0)
            return null;
        $r = $smcFunc['db_query']('', '
            SELECT t.id_topic, t.id_board, q.id_answer, m.body AS answer_body, m.approved AS answer_approved,
                   firstmsg.subject AS question_title
            FROM {db_prefix}qa_topics AS q
                INNER JOIN {db_prefix}topics AS t ON (t.id_topic = q.id_topic)
                INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
                INNER JOIN {db_prefix}messages AS m ON (m.id_msg = q.id_answer AND m.id_topic = t.id_topic)
                INNER JOIN {db_prefix}messages AS firstmsg ON (firstmsg.id_msg = t.id_first_msg)
            WHERE q.id_topic = {int:topic} AND q.solved = {int:yes}
                AND q.id_answer > {int:zero}
                AND t.approved = {int:yes} AND m.approved = {int:yes} AND firstmsg.approved = {int:yes}
                AND {query_see_board}
                AND ' . self::guestBoardSql('b') . '
            LIMIT 1', array('topic' => (int) $topic, 'yes' => 1, 'zero' => 0));
        $row = $smcFunc['db_fetch_assoc']($r);
        $smcFunc['db_free_result']($r);
        if (!$row || QA::boardMode((int) $row['id_board']) === QA::MODE_OFF)
            return null;
        // Forum posts are stored HTML-escaped with <br> line breaks; the editor
        // and Knowledge Base store plain text, so convert once on import.
        $row['answer_body'] = un_htmlspecialchars(str_replace(array('<br>', '<br />'), "\n", $row['answer_body']));
        $row['question_title'] = un_htmlspecialchars($row['question_title']);
        return $row;
    }
}
