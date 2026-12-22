<?php
/** Topic Continuations: making new parts, and the navigation between them. ISC licence. */
if (!defined('SMF')) die('No direct access');

const BSTC_MODES = array('count', 'daily', 'weekly', 'monthly', 'yearly');
const BSTC_PARTS_PER_PAGE = 50;

function BSTC_rows($sql, $params = array()) {
    global $smcFunc;
    $request = $smcFunc['db_query']('', $sql, $params);
    $rows = array();
    while ($row = $smcFunc['db_fetch_assoc']($request)) $rows[] = $row;
    $smcFunc['db_free_result']($request);
    return $rows;
}
function BSTC_exec($sql, $params = array()) {
    global $smcFunc;
    $smcFunc['db_query']('', $sql, $params);
    return (int) $smcFunc['db_affected_rows']();
}
/** Stored plain text as it was typed: MySQL forums keep emoji as &#number;. */
function BSTC_plain($text) {
    return preg_replace_callback('~&#[0-9]{4,7};~', function ($m) { return html_entity_decode($m[0], ENT_QUOTES, 'UTF-8'); }, (string) $text);
}
/** Text as the database will hold it, to measure it. */
function BSTC_stored($text) {
    global $smcFunc;
    return isset($smcFunc['fix_utf8mb4']) ? $smcFunc['fix_utf8mb4']($text) : $text;
}
function BSTC_topic_url($topic) { global $scripturl; return $scripturl . '?topic=' . (int) $topic . '.0'; }

/* ---------------------------------------------------------------- Dates */

/** In UTC, or in the forum's default time zone when that option is on. */
function BSTC_date($format, $ts) {
    global $modSettings;
    $zone = 'UTC';
    if (!empty($modSettings['bstc_forum_timezone']) && !empty($modSettings['default_timezone']) && in_array($modSettings['default_timezone'], timezone_identifiers_list(), true)) $zone = $modSettings['default_timezone'];
    $d = new DateTime('@' . (int) $ts);
    $d->setTimezone(new DateTimeZone($zone));
    return $d->format($format);
}
function BSTC_period($mode, $ts) {
    $formats = array('daily' => 'Y-m-d', 'weekly' => 'o-\WW', 'monthly' => 'Y-m', 'yearly' => 'Y');
    return isset($formats[$mode]) ? BSTC_date($formats[$mode], $ts) : '';
}

/* --------------------------------------------------------------- Wording */

/** Runs something in the forum's default language rather than the language of whoever set this off. */
function BSTC_in_forum_language($callback) {
    global $txt, $language;
    $saved = $txt;
    loadLanguage('index', $language, false, true);
    loadLanguage('BSTopicContinuations', $language, false, true);
    $result = $callback();
    // Scheduled tasks have no wording loaded at all, and SMF needs some to tidy up the message.
    if ($saved) $txt = $saved;
    return $result;
}
/** Everything a title or an opening message can mention. */
function BSTC_tokens($part, $ts, $title) {
    global $txt;
    $month = (int) BSTC_date('n', $ts);
    return array(
        '{part}' => (string) $part,
        '{title}' => $title,
        '{month}' => $txt['months'][$month] ?? date('F', mktime(0, 0, 0, $month, 1)),
        '{week}' => (string) (int) BSTC_date('W', $ts),
        '{year}' => BSTC_date('Y', $ts),
        '{date}' => BSTC_date('Y-m-d', $ts),
    );
}
/**
 * The new part's title, as plain text. SMF titles stop at 100 characters, and emoji take up more room
 * than they seem to. Whatever has to go, the part number stays.
 */
function BSTC_title($pattern, $tokens) {
    global $txt, $smcFunc;
    $pattern = BSTC_plain($pattern);
    $title = trim(preg_replace('~\s+~u', ' ', strtr($pattern, $tokens)));
    $label = sprintf($txt['bstc_part_label'], $tokens['{part}']);
    if (strpos($pattern, '{part}') === false) $title .= ' - ' . $label;
    $fits = function ($text) use ($smcFunc) {
        return mb_strlen($text, 'UTF-8') <= 100 && mb_strlen(BSTC_stored($smcFunc['htmlspecialchars']($text, ENT_QUOTES)), 'UTF-8') <= 255;
    };
    if ($fits($title)) return $title;
    $start = mb_substr($title, 0, 100, 'UTF-8');
    while ($start !== '' && !$fits(rtrim($start) . '... - ' . $label)) $start = mb_substr($start, 0, -1, 'UTF-8');
    return rtrim($start) . '... - ' . $label;
}
/** The first message of a new part, as BBCode. */
function BSTC_opening($rule, $tokens, $first, $previous) {
    global $txt;
    $tokens += array('{first}' => BSTC_topic_url($first['id_topic']), '{previous}' => BSTC_topic_url($previous), '{previous_part}' => (string) $rule['part_no']);
    $text = trim(BSTC_plain($rule['opening'] ?? ''));
    if ($text === '') $text = (int) $first['id_topic'] === (int) $previous ? $txt['bstc_opening_second'] : $txt['bstc_opening'];
    return strtr($text, $tokens + array('{first_part}' => (string) $first['part_no']));
}
/** Escapes and tidies a message, as SMF does for posts. */
function BSTC_prepare($text) {
    global $smcFunc, $sourcedir;
    require_once($sourcedir . '/Subs-Post.php');
    $body = $smcFunc['htmlspecialchars'](str_replace("\r\n", "\n", $text), ENT_QUOTES);
    preparsecode($body);
    return $body;
}

/* ----------------------------------------------------------------- Rules */

function BSTC_get_rule($id) {
    $rows = BSTC_rows('SELECT * FROM {db_prefix}bstc_rules WHERE id_rule = {int:rule}', array('rule' => (int) $id));
    return $rows ? $rows[0] : null;
}
function BSTC_find_topic($topic) {
    $rows = BSTC_rows('
        SELECT t.id_topic, t.id_board, t.num_replies, t.locked, t.is_sticky, t.approved, t.id_poll, t.id_redirect_topic, m.subject
        FROM {db_prefix}topics AS t INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
        WHERE t.id_topic = {int:topic}', array('topic' => (int) $topic));
    return $rows ? $rows[0] : null;
}
function BSTC_first_part($id_rule) {
    $rows = BSTC_rows('
        SELECT p.id_topic, p.part_no, m.subject
        FROM {db_prefix}bstc_parts AS p
            INNER JOIN {db_prefix}topics AS t ON (t.id_topic = p.id_topic)
            INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
        WHERE p.id_rule = {int:rule} AND t.approved = 1
        ORDER BY p.part_no LIMIT 1', array('rule' => (int) $id_rule));
    return $rows ? $rows[0] : null;
}
/** Why a topic can't be continued, or an empty string if it can. */
function BSTC_topic_problem($topic) {
    global $modSettings;
    if (!$topic) return 'missing';
    if (!empty($modSettings['recycle_enable']) && (int) $topic['id_board'] === (int) $modSettings['recycle_board']) return 'recycled';
    if (!empty($topic['id_redirect_topic'])) return 'redirect';
    if (!empty($topic['locked'])) return 'locked';
    if (empty($topic['approved'])) return 'unapproved';
    if (!empty($topic['id_poll'])) return 'poll';
    return '';
}
function BSTC_review_reason($rule, $topic) {
    if ($reason = BSTC_topic_problem($topic)) return $reason;
    if ((int) $topic['id_board'] !== (int) $rule['id_board']) return 'moved';
    if (!in_array($rule['mode'], BSTC_MODES, true) || ($rule['mode'] === 'count' && (int) $rule['max_posts'] < 2)) return 'invalid';
    return '';
}
/** Is it time for the next part? */
function BSTC_is_due($rule, $topic, $now) {
    global $modSettings;
    $posts = (int) $topic['num_replies'] + 1;
    if ((int) $rule['max_posts'] >= 2 && $posts >= (int) $rule['max_posts']) return true;
    if ($rule['mode'] === 'count' || BSTC_period($rule['mode'], $now) === $rule['period_key']) return false;
    return empty($modSettings['bstc_skip_quiet']) || (int) $topic['num_replies'] > 0;
}
function BSTC_mark_review($id, $reason, $claim) {
    BSTC_exec('UPDATE {db_prefix}bstc_rules SET enabled = 0, review_required = 1, review_reason = {string:reason} WHERE id_rule = {int:id} AND processing_until = {int:claim}', array('id' => $id, 'reason' => $reason, 'claim' => $claim));
}
/** Keeps the two settings that let ordinary pages skip the database. */
function BSTC_refresh_settings() {
    global $modSettings;
    $watch = array();
    $has = 0;
    foreach (BSTC_rows('SELECT current_topic, max_posts, enabled FROM {db_prefix}bstc_rules ORDER BY id_rule') as $r) {
        $has = 1;
        if ($r['enabled'] && (int) $r['max_posts'] >= 2) $watch[(int) $r['current_topic']] = (int) $r['max_posts'];
    }
    $new = array('bstc_has_rules' => $has, 'bstc_watch' => $watch ? json_encode($watch) : '');
    foreach ($new as $key => $value) if ((string) ($modSettings[$key] ?? '') === (string) $value) unset($new[$key]);
    if ($new) updateSettings($new);
}
/** A reply just came in for a topic with a post limit. If it is full, run the scheduled task next. */
function BSTC_check_soon($topic, $limit) {
    $t = BSTC_find_topic($topic);
    // SMF adds the reply to the topic's total a moment after this.
    if (!$t || (int) $t['num_replies'] + 2 < $limit) return;
    if (BSTC_exec('UPDATE {db_prefix}scheduled_tasks SET next_time = {int:now} WHERE task = {string:task} AND disabled = 0', array('now' => time() - 1, 'task' => 'bstc_check'))) updateSettings(array('next_task_time' => time() - 1));
}

/* ------------------------------------------------------- Making new parts */

/** Member who posts new parts, or null for the system name. */
function BSTC_poster_member($id) {
    if ((int) $id < 1) return null;
    $rows = BSTC_rows('SELECT id_member, real_name, email_address FROM {db_prefix}members WHERE id_member = {int:id} AND is_activated = {int:active}', array('id' => (int) $id, 'active' => 1));
    return $rows ? $rows[0] : null;
}
function BSTC_poster_options($guest_name) {
    global $modSettings, $smcFunc;
    if ($m = BSTC_poster_member($modSettings['bstc_poster_id'] ?? 0)) return array('id' => (int) $m['id_member'], 'name' => $m['real_name'], 'email' => $m['email_address'], 'update_post_count' => false);
    return array('id' => 0, 'name' => $smcFunc['htmlspecialchars']($guest_name, ENT_QUOTES), 'email' => '', 'ip' => '0.0.0.0', 'update_post_count' => false);
}
function BSTC_run() {
    global $modSettings;
    if (empty($modSettings['bstc_enabled'])) return 0;
    BSTC_refresh_settings();
    if (empty($modSettings['bstc_has_rules'])) return 0;
    $limit = max(1, min(20, (int) ($modSettings['bstc_max_per_run'] ?? 5)));
    $now = time();
    // Rules that are due, and those whose topic needs somebody to look at it.
    $where = array('r.max_posts >= 2 AND t.num_replies + 1 >= r.max_posts');
    $params = array('now' => $now, 'lim' => $limit, 'count' => 'count');
    foreach (array_diff(BSTC_MODES, array('count')) as $mode) {
        $where[] = 'r.mode = {string:' . $mode . '} AND r.period_key <> {string:p_' . $mode . '}' . (empty($modSettings['bstc_skip_quiet']) ? '' : ' AND t.num_replies > 0');
        $params += array($mode => $mode, 'p_' . $mode => BSTC_period($mode, $now));
    }
    $ids = array_column(BSTC_rows('
        SELECT r.id_rule
        FROM {db_prefix}bstc_rules AS r LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = r.current_topic)
        WHERE r.enabled = 1 AND r.review_required = 0 AND r.processing_until < {int:now}
            AND (t.id_topic IS NULL OR t.id_board <> r.id_board OR t.locked <> 0 OR t.approved = 0 OR t.id_poll <> 0 OR t.id_redirect_topic <> 0
                OR (r.mode = {string:count} AND r.max_posts < 2) OR (' . implode(') OR (', $where) . '))
        ORDER BY r.last_checked, r.id_rule LIMIT {int:lim}', $params), 'id_rule');
    $made = 0;
    foreach ($ids as $id) {
        try { $made += (int) BSTC_process((int) $id); }
        catch (Throwable $e) { log_error('Topic Continuations rule ' . $id . ': ' . $e->getMessage(), 'general'); }
    }
    if ($ids) BSTC_refresh_settings();
    return $made;
}
/**
 * SMF runs scheduled tasks on a bare page: nobody is logged in, not even a guest, and the files that
 * posting relies on aren't loaded. Without this a new part would stop half way there.
 */
function BSTC_ready_to_post() {
    global $user_info, $sourcedir, $language, $modSettings;
    require_once($sourcedir . '/Logging.php');
    require_once($sourcedir . '/Subs-Post.php');
    require_once($sourcedir . '/Subs-Members.php');
    $user_info = (array) $user_info + array(
        'id' => 0, 'name' => '', 'username' => '', 'email' => '', 'ip' => '0.0.0.0', 'ip2' => '0.0.0.0',
        'is_guest' => true, 'is_admin' => false, 'is_mod' => false, 'groups' => array(-1), 'permissions' => array(),
        'language' => $language, 'time_format' => $modSettings['time_format'] ?? '%b %d, %Y, %I:%M %p', 'time_offset' => 0,
        'buddies' => array(), 'ignoreusers' => array(), 'possibly_robot' => false,
    );
}
function BSTC_log($action, $topic, $board) {
    try { logAction($action, array('topic' => (int) $topic, 'board' => (int) $board, 'automatic' => 'Topic Continuations')); }
    catch (Throwable $e) { log_error('Topic Continuations moderation log: ' . $e->getMessage(), 'general'); }
}
/**
 * Makes the next part for one rule. SMF can't undo a topic once it is made, so the rule is switched
 * off first and only switched on again when everything has worked. If anything stops half way, an
 * administrator has to look; it never tries again by itself, so there is never a second copy.
 */
function BSTC_process($id, $force = false) {
    global $smcFunc, $modSettings, $user_info;
    if (empty($modSettings['bstc_enabled'])) return false;
    $now = time();
    $claim = $now + 180;
    // Only one page load can hold a rule at a time.
    if (BSTC_exec('UPDATE {db_prefix}bstc_rules SET processing_until = {int:until}, last_checked = {int:now} WHERE id_rule = {int:id} AND processing_until < {int:now} AND enabled = 1 AND review_required = 0', array('id' => $id, 'until' => $claim, 'now' => $now)) !== 1) return false;
    $viewer = $user_info;
    try {
        BSTC_ready_to_post();
        $rule = BSTC_get_rule($id);
        $old = BSTC_find_topic($rule['current_topic']);
        if ($reason = BSTC_review_reason($rule, $old)) { BSTC_mark_review($id, $reason, $claim); return false; }
        if (!$force && !BSTC_is_due($rule, $old, $now)) return false;
        $old_id = (int) $old['id_topic'];
        $board = (int) $rule['id_board'];
        $part = (int) $rule['part_no'] + 1;
        // Left over from a page load that died after making the topic.
        if (BSTC_rows('SELECT id_topic FROM {db_prefix}bstc_parts WHERE id_rule = {int:id} AND part_no >= {int:part} LIMIT 1', array('id' => $id, 'part' => $part))) { BSTC_mark_review($id, 'existing', $claim); return false; }
        $first = BSTC_first_part($id) ?: array('id_topic' => $old_id, 'part_no' => (int) $rule['part_no'], 'subject' => $old['subject']);

        $words = BSTC_in_forum_language(function () use ($rule, $part, $now, $first, $old_id) {
            global $txt;
            $tokens = BSTC_tokens($part, $now, html_entity_decode($first['subject'], ENT_QUOTES, 'UTF-8'));
            return array(
                'title' => BSTC_title($rule['title_pattern'], $tokens),
                'body' => BSTC_opening($rule, $tokens, $first, $old_id),
                'author' => $txt['bstc_system_author'],
                're' => $txt['response_prefix'] ?? 'Re: ',
                'reply' => sprintf($txt['bstc_reply_body'], '{url}', $part),
            );
        });

        $busy = $now + 3600;
        if (BSTC_exec('UPDATE {db_prefix}bstc_rules SET enabled = 0, review_required = 1, review_reason = {string:reason}, processing_until = {int:busy} WHERE id_rule = {int:id} AND current_topic = {int:old} AND enabled = 1 AND processing_until = {int:claim}', array('id' => $id, 'old' => $old_id, 'reason' => 'interrupted', 'claim' => $claim, 'busy' => $busy)) !== 1) throw new RuntimeException('The rule changed before its next part was made');
        $claim = $busy;

        $sticky = !empty($modSettings['bstc_carry_sticky']) && !empty($old['is_sticky']);
        $msg = array('subject' => $smcFunc['htmlspecialchars']($words['title'], ENT_QUOTES), 'body' => BSTC_prepare($words['body']), 'icon' => 'xx', 'smileys_enabled' => true, 'approved' => 1, 'send_notifications' => !empty($modSettings['bstc_notify']));
        $topicOpts = array('id' => 0, 'board' => $board, 'mark_as_read' => false, 'sticky_mode' => $sticky ? 1 : null);
        $poster = BSTC_poster_options($words['author']);
        if (!createPost($msg, $topicOpts, $poster) || empty($topicOpts['id'])) throw new RuntimeException('SMF did not make the topic');
        $new = (int) $topicOpts['id'];
        BSTC_log('bstc_created', $new, $board);
        $created = BSTC_find_topic($new);
        if (!$created || (int) $created['id_board'] !== $board || empty($created['approved'])) { BSTC_mark_review($id, 'held', $claim); return false; }

        $smcFunc['db_insert']('insert', '{db_prefix}bstc_parts', array('id_rule' => 'int', 'part_no' => 'int', 'id_topic' => 'int', 'previous_topic' => 'int'), array($id, $part, $new, $old_id), array('id_rule', 'part_no'));
        if (!empty($modSettings['bstc_copy_subscribers'])) BSTC_copy_subscribers($old_id, $new);
        $set = array();
        if (!empty($modSettings['bstc_lock_old'])) $set[] = 'locked = 1';
        if ($sticky) $set[] = 'is_sticky = 0';
        if ($set) BSTC_exec('UPDATE {db_prefix}topics SET ' . implode(', ', $set) . ' WHERE id_topic = {int:old}', array('old' => $old_id));
        if (!empty($modSettings['bstc_lock_old'])) BSTC_log('lock', $old_id, $board);

        if (BSTC_exec('UPDATE {db_prefix}bstc_rules SET current_topic = {int:new}, part_no = {int:part}, period_key = {string:period}, enabled = 1, review_required = 0, review_reason = {string:empty} WHERE id_rule = {int:id} AND current_topic = {int:old} AND review_required = 1 AND processing_until = {int:claim}', array('id' => $id, 'new' => $new, 'old' => $old_id, 'part' => $part, 'period' => BSTC_period($rule['mode'], $now), 'empty' => '', 'claim' => $claim)) !== 1) throw new RuntimeException('The rule could not be moved on to its new part');

        // The new part is finished. Nothing below can undo it.
        if (!empty($modSettings['bstc_link_reply'])) {
            try {
                $reply = array('subject' => $words['re'] . $old['subject'], 'body' => BSTC_prepare(str_replace('{url}', BSTC_topic_url($new), $words['reply'])), 'icon' => 'xx', 'smileys_enabled' => true, 'approved' => 1, 'send_notifications' => false);
                $replyTopic = array('id' => $old_id, 'board' => $board, 'mark_as_read' => false);
                $replyPoster = BSTC_poster_options($words['author']);
                createPost($reply, $replyTopic, $replyPoster);
            } catch (Throwable $e) { log_error('Topic Continuations link reply: ' . $e->getMessage(), 'general'); }
        }
        try { call_integration_hook('integrate_bstc_continued', array($id, $old_id, $new, $part)); }
        catch (Throwable $e) { log_error('Topic Continuations extension hook: ' . $e->getMessage(), 'general'); }
        return true;
    } catch (Throwable $e) {
        BSTC_mark_review($id, 'failed', $claim);
        throw $e;
    } finally {
        $user_info = $viewer;
        BSTC_exec('UPDATE {db_prefix}bstc_rules SET processing_until = 0 WHERE id_rule = {int:id} AND processing_until = {int:claim}', array('id' => $id, 'claim' => $claim));
    }
}
/** The people following the old part follow the new one too, with the same preferences. */
function BSTC_copy_subscribers($old, $new) {
    global $smcFunc;
    $last = 0;
    do {
        $rows = BSTC_rows('SELECT n.id_member, p.alert_value FROM {db_prefix}log_notify AS n LEFT JOIN {db_prefix}user_alerts_prefs AS p ON (p.id_member = n.id_member AND p.alert_pref = {string:pref}) WHERE n.id_topic = {int:old} AND n.id_board = 0 AND n.id_member > {int:last} ORDER BY n.id_member LIMIT 250', array('old' => $old, 'pref' => 'topic_notify_' . $old, 'last' => $last));
        $notify = $prefs = array();
        foreach ($rows as $row) {
            $last = (int) $row['id_member'];
            $notify[] = array($last, $new, 0);
            if ($row['alert_value'] !== null) $prefs[] = array($last, 'topic_notify_' . $new, (int) $row['alert_value']);
        }
        if ($notify) $smcFunc['db_insert']('ignore', '{db_prefix}log_notify', array('id_member' => 'int', 'id_topic' => 'int', 'id_board' => 'int'), $notify, array('id_member', 'id_topic', 'id_board'));
        if ($prefs) $smcFunc['db_insert']('ignore', '{db_prefix}user_alerts_prefs', array('id_member' => 'int', 'alert_pref' => 'string', 'alert_value' => 'int'), $prefs, array('id_member', 'alert_pref'));
    } while (count($rows) === 250);
}

/* ---------------------------------------- Topics deleted or merged by staff */

function BSTC_forget_topics($topics) {
    $topics = array_values(array_filter(array_map('intval', (array) $topics)));
    if (!$topics) return;
    $rules = array_column(BSTC_rows('SELECT DISTINCT id_rule FROM {db_prefix}bstc_parts WHERE id_topic IN ({array_int:topics})', array('topics' => $topics)), 'id_rule');
    if (!$rules) return;
    BSTC_exec('DELETE FROM {db_prefix}bstc_parts WHERE id_topic IN ({array_int:topics})', array('topics' => $topics));
    // Without its current topic a rule can't go on. An administrator can point it at another one.
    BSTC_exec('UPDATE {db_prefix}bstc_rules SET enabled = 0, review_required = 1, review_reason = {string:reason} WHERE current_topic IN ({array_int:topics})', array('topics' => $topics, 'reason' => 'missing'));
    foreach ($rules as $rule) BSTC_fix_first($rule);
    BSTC_refresh_settings();
}
function BSTC_merge_topics($into, $deleted) {
    foreach (array_filter(array_map('intval', $deleted)) as $gone) {
        $part = BSTC_rows('SELECT id_rule FROM {db_prefix}bstc_parts WHERE id_topic = {int:t}', array('t' => $gone));
        if (!$part || $gone === $into) continue;
        // Merged with another part? Then there is one part fewer. Otherwise the merged topic takes its place.
        if (BSTC_rows('SELECT id_rule FROM {db_prefix}bstc_parts WHERE id_topic = {int:t}', array('t' => $into))) BSTC_exec('DELETE FROM {db_prefix}bstc_parts WHERE id_topic = {int:t}', array('t' => $gone));
        else BSTC_exec('UPDATE {db_prefix}bstc_parts SET id_topic = {int:into} WHERE id_topic = {int:t}', array('t' => $gone, 'into' => $into));
        BSTC_exec('UPDATE {db_prefix}bstc_rules SET current_topic = {int:into} WHERE current_topic = {int:t}', array('t' => $gone, 'into' => $into));
        BSTC_fix_first($part[0]['id_rule']);
    }
    BSTC_refresh_settings();
}
/** Points a rule at the earliest part that is left. */
function BSTC_fix_first($id_rule) {
    $rows = BSTC_rows('SELECT id_topic, part_no FROM {db_prefix}bstc_parts WHERE id_rule = {int:rule} ORDER BY part_no LIMIT 1', array('rule' => (int) $id_rule));
    if ($rows) BSTC_exec('UPDATE {db_prefix}bstc_rules SET root_topic = {int:topic}, first_part = {int:part} WHERE id_rule = {int:rule}', array('topic' => (int) $rows[0]['id_topic'], 'part' => (int) $rows[0]['part_no'], 'rule' => (int) $id_rule));
}

/* ------------------------------------------------------------- Navigation */

/** One query, however many parts there are: the first, the last and those around this one. */
function BSTC_build_navigation() {
    global $context, $modSettings, $scripturl;
    $info = $context['topicinfo'];
    $rule = (int) $info['bstc_rule'];
    $here = (int) $info['bstc_part'];
    $rows = BSTC_rows('
        SELECT p.id_topic, p.part_no
        FROM {db_prefix}bstc_parts AS p INNER JOIN {db_prefix}topics AS t ON (t.id_topic = p.id_topic)
        WHERE p.id_rule = {int:rule} AND (p.part_no BETWEEN {int:from} AND {int:to} OR p.part_no IN ({int:first}, {int:last}))
            AND t.approved = 1 AND {query_see_topic_board}
        ORDER BY p.part_no', array('rule' => $rule, 'from' => $here - 4, 'to' => $here + 4, 'first' => (int) $info['bstc_first'], 'last' => (int) $info['bstc_last']));
    $parts = array();
    foreach ($rows as $row) $parts[(int) $row['part_no']] = array('part' => (int) $row['part_no'], 'url' => BSTC_topic_url($row['id_topic']), 'current' => (int) $row['part_no'] === $here);
    if (count($parts) < 2 || !isset($parts[$here])) return;
    $numbers = array_keys($parts);
    $index = array_search($here, $numbers, true);
    $last = end($numbers);
    BSTC_language();
    $context['bstc_nav'] = array(
        'parts' => array_filter($parts, function ($p) use ($here) { return abs($p['part'] - $here) <= 3; }),
        'here' => $here, 'total' => max($last, (int) $info['bstc_last']),
        'first' => $index > 0 ? $parts[$numbers[0]] : null,
        'prev' => $index > 0 ? $parts[$numbers[$index - 1]] : null,
        'next' => $here !== $last ? $parts[$numbers[$index + 1]] : null,
        'last' => $here !== $last ? $parts[$last] : null,
        'continued' => !empty($modSettings['bstc_notice_old']) && $here !== $last,
        'all' => $scripturl . '?action=bstc;sa=parts;rule=' . $rule,
    );
    loadCSSFile('BSTopicContinuations.css', array('default_theme' => true, 'minimize' => true), 'bstc');
    loadTemplate('BSTopicContinuations');
    $context['template_layers'][] = 'bstc_nav';
}

/* ----------------------------------------------------------- Public pages */

/** ?action=bstc: the list of parts, and a link that always leads to the latest one. */
function BSTC_main() {
    global $context, $txt, $scripturl, $modSettings;
    BSTC_language();
    $sa = $_GET['sa'] ?? '';
    // Old bookmarks of the admin page.
    if ($sa !== 'parts' && $sa !== 'latest') { isAllowedTo('admin_forum'); redirectexit('action=admin;area=bstc'); }
    $id = (int) ($_GET['rule'] ?? 0);
    $see = 'p.id_rule = {int:rule} AND t.approved = 1 AND {query_see_topic_board}';
    $from = 'FROM {db_prefix}bstc_parts AS p INNER JOIN {db_prefix}topics AS t ON (t.id_topic = p.id_topic)';
    if (empty($modSettings['bstc_enabled'])) fatal_lang_error('bstc_no_parts', false, null, 404);
    if ($sa === 'latest') {
        $rows = BSTC_rows('SELECT p.id_topic ' . $from . ' WHERE ' . $see . ' ORDER BY p.part_no DESC LIMIT 1', array('rule' => $id));
        if (!$rows) fatal_lang_error('bstc_no_parts', false, null, 404);
        redirectexit('topic=' . (int) $rows[0]['id_topic'] . (isset($_GET['new']) ? '.new;topicseen#new' : '.0'));
    }
    $total = (int) BSTC_rows('SELECT COUNT(*) AS n ' . $from . ' WHERE ' . $see, array('rule' => $id))[0]['n'];
    if (!$total) fatal_lang_error('bstc_no_parts', false, null, 404);
    $start = (int) ($_REQUEST['start'] ?? 0);
    $context['page_index'] = constructPageIndex($scripturl . '?action=bstc;sa=parts;rule=' . $id, $start, $total, BSTC_PARTS_PER_PAGE);
    $context['bstc_list'] = array();
    foreach (BSTC_rows('
        SELECT p.part_no, p.id_topic, t.num_replies, t.locked, m.subject, m.poster_time, l.poster_time AS last_time
        ' . $from . ' INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg) INNER JOIN {db_prefix}messages AS l ON (l.id_msg = t.id_last_msg)
        WHERE ' . $see . ' ORDER BY p.part_no DESC LIMIT {int:limit} OFFSET {int:start}', array('rule' => $id, 'limit' => BSTC_PARTS_PER_PAGE, 'start' => $start)) as $row) {
        censorText($row['subject']);
        $context['bstc_list'][] = array('part' => (int) $row['part_no'], 'url' => BSTC_topic_url($row['id_topic']), 'subject' => $row['subject'], 'posts' => comma_format($row['num_replies'] + 1), 'started' => timeformat($row['poster_time']), 'last' => timeformat($row['last_time']), 'open' => empty($row['locked']));
    }
    $context['bstc_latest_url'] = $scripturl . '?action=bstc;sa=latest;rule=' . $id;
    $context['page_title'] = $txt['bstc_all_parts'];
    $context['linktree'][] = array('url' => $scripturl . '?action=bstc;sa=parts;rule=' . $id, 'name' => $txt['bstc_all_parts']);
    $context['sub_template'] = 'bstc_parts';
    loadCSSFile('BSTopicContinuations.css', array('default_theme' => true, 'minimize' => true), 'bstc');
    loadTemplate('BSTopicContinuations');
}
