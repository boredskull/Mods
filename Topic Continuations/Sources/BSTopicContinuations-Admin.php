<?php
/** Topic Continuations: admin pages. ISC licence. */
if (!defined('SMF')) die('No direct access');

function BSTC_admin() {
    global $context, $txt;
    isAllowedTo('admin_forum');
    BSTC_language();
    BSTC_core();
    $context[$context['admin_menu_name']]['tab_data'] = array('title' => $txt['bstc_name'], 'description' => $txt['bstc_admin_desc'], 'tabs' => array('rules' => array('description' => $txt['bstc_admin_desc']), 'settings' => array('description' => $txt['bstc_settings_desc'])));
    $context['page_title'] = $txt['bstc_name'];
    loadCSSFile('BSTopicContinuations.css', array('default_theme' => true, 'minimize' => true), 'bstc');
    if (($_REQUEST['sa'] ?? '') === 'settings') return BSTC_settings();
    BSTC_rules_page();
}

/* -------------------------------------------------------------- Settings */

function BSTC_settings() {
    global $context, $txt, $scripturl, $sourcedir, $modSettings;
    require_once($sourcedir . '/ManageServer.php');
    $config = array(
        array('check', 'bstc_enabled', 'subtext' => $txt['bstc_enable_desc']),
        '',
        array('check', 'bstc_lock_old'),
        array('check', 'bstc_carry_sticky', 'subtext' => $txt['bstc_carry_sticky_desc']),
        array('check', 'bstc_link_reply', 'subtext' => $txt['bstc_link_reply_desc']),
        array('check', 'bstc_skip_quiet', 'subtext' => $txt['bstc_skip_quiet_desc']),
        '',
        array('check', 'bstc_copy_subscribers', 'subtext' => $txt['bstc_copy_subscribers_desc']),
        array('check', 'bstc_notify', 'subtext' => $txt['bstc_notify_desc']),
        array('check', 'bstc_notice_old', 'subtext' => $txt['bstc_notice_old_desc']),
        '',
        array('text', 'bstc_poster_name', 'subtext' => $txt['bstc_poster_name_desc'], 'size' => 30),
        array('check', 'bstc_forum_timezone', 'subtext' => $txt['bstc_forum_timezone_desc']),
        array('int', 'bstc_max_per_run', 'min' => 1, 'max' => 20, 'subtext' => $txt['bstc_batch_desc']),
    );
    $poster = BSTC_poster_member($modSettings['bstc_poster_id'] ?? 0);
    // The member is chosen by name but remembered by number, so a new name doesn't matter.
    $modSettings['bstc_poster_name'] = $poster ? html_entity_decode($poster['real_name'], ENT_QUOTES, 'UTF-8') : '';
    if (isset($_GET['save'])) {
        checkSession();
        $name = trim((string) ($_POST['bstc_poster_name'] ?? ''));
        $id = 0;
        if ($name !== '' && !($id = BSTC_member_by_name($name))) $context['bstc_errors'] = array(sprintf($txt['bstc_bad_poster'], $name));
        if ($id && !BSTC_poster_member($id)) $context['bstc_errors'] = array(sprintf($txt['bstc_bad_poster'], $name));
        if (empty($context['bstc_errors'])) {
            $save = array_filter($config, function ($c) { return is_array($c) && $c[1] !== 'bstc_poster_name'; });
            saveDBSettings($save);
            updateSettings(array('bstc_poster_id' => $id));
            $_SESSION['adm-save'] = true;
            redirectexit('action=admin;area=bstc;sa=settings');
        }
        // Show the page again as it was filled in.
        foreach ($config as $c) if (is_array($c)) $modSettings[$c[1]] = $c[0] === 'check' ? (int) !empty($_POST[$c[1]]) : ($c[0] === 'int' ? (int) ($_POST[$c[1]] ?? 0) : $name);
        $context['settings_insert_above'] = '<div class="errorbox">' . htmlspecialchars($context['bstc_errors'][0], ENT_QUOTES, 'UTF-8') . '</div>';
    }
    $context['post_url'] = $scripturl . '?action=admin;area=bstc;sa=settings;save';
    $context['settings_title'] = $txt['bstc_tab_settings'];
    loadJavaScriptFile('suggest.js', array('defer' => false, 'minimize' => true), 'smf_suggest');
    addInlineJavaScript('
	if (typeof smc_AutoSuggest !== "undefined") window.o_bstc_poster = new smc_AutoSuggest({sSelf: "o_bstc_poster", sSessionId: smf_session_id, sSessionVar: smf_session_var, sSuggestId: "bstc_poster_name", sControlId: "bstc_poster_name", sSearchType: "member", bItemList: false});', true);
    prepareDBSettingContext($config);
    $context['sub_template'] = 'show_settings';
}
function BSTC_member_by_name($name) {
    global $sourcedir, $smcFunc;
    require_once($sourcedir . '/Subs-Auth.php');
    $found = findMembers(array($smcFunc['htmlspecialchars']($name, ENT_QUOTES)));
    return $found ? (int) key($found) : 0;
}

/* ----------------------------------------------------------------- Rules */

function BSTC_rules_page() {
    global $context, $txt, $scripturl, $modSettings;
    $context['bstc_errors'] = array();
    $context['bstc_new'] = array('topic' => max(0, (int) ($_GET['setup'] ?? 0)) ?: '', 'earlier' => '', 'part_no' => 1, 'mode' => 'monthly', 'max_posts' => 0, 'title_pattern' => $txt['bstc_pattern_default'], 'opening' => '');
    $context['bstc_open'] = (int) ($_GET['edit'] ?? 0);
    $context['bstc_open_new'] = $context['bstc_new']['topic'] !== '';
    $typed = null;
    if (($do = $_POST['bstc_do'] ?? '') && is_string($do)) {
        if (checkSession('post', '', false) !== '') $context['bstc_errors'][] = $txt['bstc_error_session'];
        $id = (int) ($_POST['bstc_id'] ?? 0);
        $done = '';
        if ($do === 'save' || $do === 'edit') {
            $typed = BSTC_read_rule($context['bstc_errors']);
            if (!$context['bstc_errors']) $done = $do === 'save' ? BSTC_create_rule($typed, $context['bstc_errors']) : BSTC_edit_rule($id, $typed, $context['bstc_errors']);
        } elseif (!$context['bstc_errors']) {
            if ($do === 'toggle') $done = BSTC_toggle_rule($id);
            elseif ($do === 'delete') $done = BSTC_delete_rule($id, $context['bstc_errors']);
            elseif ($do === 'fix') $done = BSTC_fix_rule($id, $context['bstc_errors']);
            elseif ($do === 'now') $done = BSTC_start_now($id, $context['bstc_errors']);
            elseif ($do === 'run') {
                if (empty($modSettings['bstc_enabled'])) $context['bstc_errors'][] = $txt['bstc_master_off'];
                else { $made = BSTC_run(); $done = $made === 1 ? $txt['bstc_done_run_one'] : sprintf($txt['bstc_done_run'], $made); }
            }
        }
        if (!$context['bstc_errors']) {
            BSTC_refresh_settings();
            $_SESSION['bstc_done'] = $done;
            redirectexit('action=admin;area=bstc');
        }
        // Something to put right: keep the form open, as it was filled in.
        if ($do === 'save') { $context['bstc_new'] = $typed; $context['bstc_open_new'] = true; }
        else $context['bstc_open'] = $id;
    }
    $context['bstc_done'] = $_SESSION['bstc_done'] ?? '';
    unset($_SESSION['bstc_done']);

    $total = (int) BSTC_rows('SELECT COUNT(*) AS n FROM {db_prefix}bstc_rules')[0]['n'];
    $start = (int) ($_GET['start'] ?? 0);
    $context['page_index'] = $total > 30 ? constructPageIndex($scripturl . '?action=admin;area=bstc;sa=rules', $start, $total, 30) : '';
    if ($total <= 30) $start = 0;
    $context['bstc_rules'] = array();
    $rows = BSTC_rows('
        SELECT r.*, cm.subject AS current_subject, ct.num_replies, fm.subject AS first_subject, b.name AS board_name
        FROM {db_prefix}bstc_rules AS r
            LEFT JOIN {db_prefix}topics AS ct ON (ct.id_topic = r.current_topic) LEFT JOIN {db_prefix}messages AS cm ON (cm.id_msg = ct.id_first_msg)
            LEFT JOIN {db_prefix}topics AS ft ON (ft.id_topic = r.root_topic) LEFT JOIN {db_prefix}messages AS fm ON (fm.id_msg = ft.id_first_msg)
            LEFT JOIN {db_prefix}boards AS b ON (b.id_board = r.id_board)
        ORDER BY r.review_required DESC, r.id_rule DESC LIMIT {int:limit} OFFSET {int:start}', array('limit' => 30, 'start' => $start));
    // A link to a rule further down the list still has to show it.
    if ($context['bstc_open'] && !in_array($context['bstc_open'], array_map('intval', array_column($rows, 'id_rule')), true)) $rows = array_merge(BSTC_rows('
        SELECT r.*, cm.subject AS current_subject, ct.num_replies, fm.subject AS first_subject, b.name AS board_name
        FROM {db_prefix}bstc_rules AS r
            LEFT JOIN {db_prefix}topics AS ct ON (ct.id_topic = r.current_topic) LEFT JOIN {db_prefix}messages AS cm ON (cm.id_msg = ct.id_first_msg)
            LEFT JOIN {db_prefix}topics AS ft ON (ft.id_topic = r.root_topic) LEFT JOIN {db_prefix}messages AS fm ON (fm.id_msg = ft.id_first_msg)
            LEFT JOIN {db_prefix}boards AS b ON (b.id_board = r.id_board)
        WHERE r.id_rule = {int:id}', array('id' => $context['bstc_open'])), $rows);
    $now = time();
    foreach ($rows as $r) {
        $r['form'] = $typed && $do === 'edit' && $context['bstc_open'] === (int) $r['id_rule'] ? $typed : $r;
        $r['busy'] = (int) $r['processing_until'] >= $now;
        $r['due'] = $r['num_replies'] !== null && BSTC_is_due($r, $r, $now);
        $context['bstc_rules'][] = $r;
    }
    $context['bstc_poster'] = BSTC_poster_member($modSettings['bstc_poster_id'] ?? 0);
    $context['sub_template'] = 'bstc_admin';
    loadTemplate('BSTopicContinuations');
}
/** A topic number, or the number out of a pasted link. */
function BSTC_topic_number($value) {
    $value = trim((string) $value);
    if (preg_match('~^#?([0-9]{1,9})$~D', $value, $m) || preg_match('~[?;&/]topic[=,/]([0-9]{1,9})~', $value, $m)) return (int) $m[1];
    return 0;
}
/** Reads the rule form. Problems go into $errors; what was typed is always returned. */
function BSTC_read_rule(&$errors) {
    global $txt;
    $get = function ($key) { return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : ''; };
    $rule = array(
        'topic' => $get('bstc_topic'), 'earlier' => $get('bstc_earlier'), 'part_no' => (int) ($_POST['bstc_part'] ?? 1),
        'mode' => $get('bstc_mode'), 'max_posts' => (int) $get('bstc_limit'),
        'title_pattern' => preg_replace('~\s+~u', ' ', $get('bstc_pattern')) ?? '', 'opening' => str_replace("\r\n", "\n", $get('bstc_opening')),
    );
    if (!in_array($rule['mode'], BSTC_MODES, true)) { $rule['mode'] = 'monthly'; $errors[] = $txt['bstc_error_mode']; }
    if ($rule['mode'] === 'count' ? $rule['max_posts'] < 2 : $rule['max_posts'] < 0 || $rule['max_posts'] === 1) $errors[] = $txt['bstc_error_limit'];
    if ($rule['max_posts'] > 100000) $errors[] = $txt['bstc_error_limit'];
    if ($rule['title_pattern'] === '') $errors[] = $txt['bstc_error_pattern'];
    if (mb_strlen($rule['title_pattern'], 'UTF-8') > 150 || mb_strlen(BSTC_stored($rule['title_pattern']), 'UTF-8') > 1000) $errors[] = $txt['bstc_error_pattern_long'];
    if (mb_strlen($rule['opening'], 'UTF-8') > 5000) $errors[] = $txt['bstc_error_opening_long'];
    return $rule;
}
/** Can this topic join a rule? Adds the reason to $errors if not. */
function BSTC_check_topic($number, $must_be_open, &$errors, $own_rule = 0) {
    global $txt;
    $topic = $number ? BSTC_find_topic($number) : null;
    if (!$topic) { $errors[] = sprintf($txt['bstc_error_topic'], $number ? '#' . $number : ''); return null; }
    $problem = BSTC_topic_problem($topic);
    if ($problem && ($must_be_open || !in_array($problem, array('locked', 'poll'), true))) { $errors[] = sprintf($txt['bstc_error_topic_state'], $number, $txt['bstc_reason_' . $problem]); return null; }
    $used = BSTC_rows('SELECT id_rule FROM {db_prefix}bstc_parts WHERE id_topic = {int:topic} AND id_rule <> {int:own}', array('topic' => $number, 'own' => $own_rule));
    if ($used) { $errors[] = sprintf($txt['bstc_error_used'], $number); return null; }
    return $topic;
}
function BSTC_create_rule($rule, &$errors) {
    global $smcFunc, $txt;
    $current = BSTC_check_topic(BSTC_topic_number($rule['topic']), true, $errors);
    $earlier = array();
    foreach (preg_split('~[\s,]+~', $rule['earlier'], -1, PREG_SPLIT_NO_EMPTY) as $item) {
        $number = BSTC_topic_number($item);
        if ($topic = BSTC_check_topic($number, false, $errors)) $earlier[(int) $topic['id_topic']] = (int) $topic['id_topic'];
        if (count($errors) > 4) break;
    }
    if ($errors) return '';
    $id_topic = (int) $current['id_topic'];
    unset($earlier[$id_topic]);
    if (count($earlier) > 200) { $errors[] = $txt['bstc_error_earlier']; return ''; }
    // "This is part 7" counts for more than the list, but can't be lower than it.
    $part = max(count($earlier) + 1, min(100000, $rule['part_no']));
    $chain = array_values($earlier);
    $chain[] = $id_topic;
    $first = $part - count($chain) + 1;
    $smcFunc['db_insert']('insert', '{db_prefix}bstc_rules',
        array('root_topic' => 'int', 'current_topic' => 'int', 'id_board' => 'int', 'mode' => 'string-12', 'max_posts' => 'int', 'title_pattern' => 'string', 'opening' => 'string', 'first_part' => 'int', 'part_no' => 'int', 'period_key' => 'string-16', 'enabled' => 'int', 'pending' => 'int', 'processing_until' => 'int', 'review_required' => 'int'),
        array($chain[0], $id_topic, (int) $current['id_board'], $rule['mode'], $rule['max_posts'], $rule['title_pattern'], $rule['opening'], $first, $part, BSTC_period($rule['mode'], time()), 1, 0, 0, 0), array('id_rule'));
    $id = (int) BSTC_rows('SELECT id_rule FROM {db_prefix}bstc_rules WHERE current_topic = {int:topic} ORDER BY id_rule DESC LIMIT 1', array('topic' => $id_topic))[0]['id_rule'];
    $rows = array();
    foreach ($chain as $i => $topic) $rows[] = array($id, $first + $i, $topic, $i ? $chain[$i - 1] : 0);
    $smcFunc['db_insert']('insert', '{db_prefix}bstc_parts', array('id_rule' => 'int', 'part_no' => 'int', 'id_topic' => 'int', 'previous_topic' => 'int'), $rows, array('id_rule', 'part_no'));
    return $txt['bstc_done_created'];
}
function BSTC_edit_rule($id, $rule, &$errors) {
    global $txt;
    $old = BSTC_get_rule($id);
    if (!$old) { $errors[] = $txt['bstc_error_gone']; return ''; }
    // A new schedule starts from now, so it never makes a part straight away.
    $period = $rule['mode'] === $old['mode'] ? $old['period_key'] : BSTC_period($rule['mode'], time());
    BSTC_exec('UPDATE {db_prefix}bstc_rules SET mode = {string:mode}, max_posts = {int:max}, title_pattern = {string:pattern}, opening = {string:opening}, period_key = {string:period} WHERE id_rule = {int:id}', array('mode' => $rule['mode'], 'max' => $rule['max_posts'], 'pattern' => $rule['title_pattern'], 'opening' => $rule['opening'], 'period' => $period, 'id' => $id));
    return $txt['bstc_done_saved'];
}
function BSTC_toggle_rule($id) {
    global $txt;
    $rule = BSTC_get_rule($id);
    if (!$rule || $rule['review_required']) return '';
    BSTC_exec('UPDATE {db_prefix}bstc_rules SET enabled = {int:on} WHERE id_rule = {int:id} AND review_required = 0 AND processing_until < {int:now}', array('on' => $rule['enabled'] ? 0 : 1, 'id' => $id, 'now' => time()));
    return $txt[$rule['enabled'] ? 'bstc_done_off' : 'bstc_done_on'];
}
function BSTC_delete_rule($id, &$errors) {
    global $smcFunc, $txt;
    if (empty($_POST['bstc_confirm'])) { $errors[] = $txt['bstc_error_confirm']; return ''; }
    $smcFunc['db_transaction']('begin');
    $gone = BSTC_exec('DELETE FROM {db_prefix}bstc_rules WHERE id_rule = {int:id} AND processing_until < {int:now}', array('id' => $id, 'now' => time()));
    if ($gone) BSTC_exec('DELETE FROM {db_prefix}bstc_parts WHERE id_rule = {int:id}', array('id' => $id));
    $smcFunc['db_transaction']('commit');
    if (!$gone) $errors[] = $txt['bstc_error_busy'];
    return $txt['bstc_done_deleted'];
}
function BSTC_start_now($id, &$errors) {
    global $txt, $modSettings;
    if (empty($modSettings['bstc_enabled'])) { $errors[] = $txt['bstc_master_off']; return ''; }
    if (empty($_POST['bstc_confirm'])) { $errors[] = $txt['bstc_error_confirm']; return ''; }
    try { $made = BSTC_process($id, true); }
    catch (Throwable $e) { log_error('Topic Continuations rule ' . $id . ': ' . $e->getMessage(), 'general'); $made = false; }
    if (!$made) $errors[] = $txt['bstc_error_now'];
    return $txt['bstc_done_now'];
}
/**
 * Puts a stopped rule right. The administrator says which topic it should carry on from:
 *  - the same one, after it was unlocked or moved: carry on, in whatever board it is in now;
 *  - an earlier or later part of this rule: that becomes the latest part;
 *  - another topic: it takes the place of a missing part, or becomes the next part if the
 *    old one is still there (a part that was made but not recorded).
 */
function BSTC_fix_rule($id, &$errors) {
    global $smcFunc, $txt;
    $rule = BSTC_get_rule($id);
    if (!$rule || !$rule['review_required']) { $errors[] = $txt['bstc_error_gone']; return ''; }
    if ((int) $rule['processing_until'] >= time()) { $errors[] = $txt['bstc_error_busy']; return ''; }
    $topic = BSTC_check_topic(BSTC_topic_number($_POST['bstc_topic'] ?? ''), true, $errors, $id);
    if (!$topic) return '';
    $new = (int) $topic['id_topic'];
    $old = (int) $rule['current_topic'];
    $part = (int) $rule['part_no'];
    $known = BSTC_rows('SELECT part_no FROM {db_prefix}bstc_parts WHERE id_rule = {int:id} AND id_topic = {int:topic}', array('id' => $id, 'topic' => $new));
    if ($known) $part = (int) $known[0]['part_no'];
    else {
        $previous = 0;
        if (BSTC_find_topic($old)) {
            $part++;
            $previous = $old;
        }
        BSTC_exec('DELETE FROM {db_prefix}bstc_parts WHERE id_rule = {int:id} AND part_no = {int:part}', array('id' => $id, 'part' => $part));
        $smcFunc['db_insert']('insert', '{db_prefix}bstc_parts', array('id_rule' => 'int', 'part_no' => 'int', 'id_topic' => 'int', 'previous_topic' => 'int'), array($id, $part, $new, $previous), array('id_rule', 'part_no'));
    }
    BSTC_exec('DELETE FROM {db_prefix}bstc_parts WHERE id_rule = {int:id} AND part_no > {int:part}', array('id' => $id, 'part' => $part));
    BSTC_exec('UPDATE {db_prefix}bstc_rules SET current_topic = {int:topic}, part_no = {int:part}, id_board = {int:board}, period_key = {string:period}, enabled = 1, review_required = 0, review_reason = {string:empty}, processing_until = 0 WHERE id_rule = {int:id}', array('topic' => $new, 'part' => $part, 'board' => (int) $topic['id_board'], 'period' => BSTC_period($rule['mode'], time()), 'empty' => '', 'id' => $id));
    BSTC_fix_first($id);
    return $txt['bstc_done_fixed'];
}
