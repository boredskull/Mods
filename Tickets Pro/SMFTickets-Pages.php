<?php
/** Tickets Pro: the ticket pages. ISC licence. */
if (!defined('SMF')) die('No direct access');

const BST_PER_PAGE = 25;
const BST_POSTS_PER_PAGE = 30;

function bst_main() {
    global $context;
    is_not_guest();
    bst_lang();
    bst_core();
    $context['bst_depts'] = bst_departments();
    $context['bst_is_staff'] = (bool)bst_my_departments();
    $context['robot_no_index'] = true;
    $pages = array('new'=>'bst_new','view'=>'bst_view','save'=>'bst_update','bulk'=>'bst_bulk','stats'=>'bst_stats','delete'=>'bst_delete');
    $sa = isset($_GET['sa']) && is_string($_GET['sa']) && isset($pages[$_GET['sa']]) ? $pages[$_GET['sa']] : 'bst_list';
    $sa();
}
function bst_setup($template, $title) {
    global $context, $scripturl;
    loadTemplate('SMFTickets');
    loadCSSFile('smftickets.css', array('default_theme'=>true, 'minimize'=>false, 'seed'=>'?' . BST_VERSION), 'smftickets');
    $context['sub_template'] = 'bst_'.$template;
    $context['page_title'] = $title;
    $context['linktree'][] = array('name'=>bst_t('menu'),'url'=>$scripturl.'?action=tickets');
}
function bst_fail($key) { fatal_error(bst_t('error_' . $key), false); }
function bst_view_url($id, $latest = true) { return 'action=tickets;sa=view;id=' . (int)$id . ($latest ? ';latest#latest' : ''); }
function bst_like($text) { return '%' . strtr($text, array('\\'=>'\\\\','%'=>'\\%','_'=>'\\_')) . '%'; }

/* ------------------------------------------------------------ Form input */

/** One line of plain text from the form. Problems are added to $errors instead of ending the page. */
function bst_line($key, $label, $max, &$errors, $required = false, $column = 0) {
    $v = isset($_POST[$key]) && is_string($_POST[$key]) ? trim(preg_replace('~\s+~u', ' ', $_POST[$key]) ?? '') : '';
    $stored = bst_stored($v);
    if ($required && $v === '') $errors[] = sprintf(bst_t('error_required'), $label);
    // Emoji are stored as codes on most MySQL forums, so they take more room than they seem to.
    elseif (mb_strlen($v, 'UTF-8') > $max || ($column && mb_strlen($stored, 'UTF-8') > $column)) $errors[] = sprintf(bst_t('error_too_long'), $label, $max);
    return $v;
}
/** The message box, as BBCode, whichever way the editor sent it. */
function bst_body(&$errors) {
    global $sourcedir;
    $v = isset($_POST['bst_body']) && is_string($_POST['bst_body']) ? $_POST['bst_body'] : '';
    if (!empty($_POST['bst_body_mode'])) {
        require_once $sourcedir . '/Subs-Editor.php';
        $v = un_htmlspecialchars(html_to_bbc($v));
        unset($_REQUEST['bst_body_mode'], $_POST['bst_body_mode']);
    }
    // Browsers count a line break as one character and send two.
    $v = trim(str_replace(array("\r\n", "\r"), "\n", $v));
    if (mb_strlen($v, 'UTF-8') > BST_MAX_BODY) $errors[] = sprintf(bst_t('error_too_long'), bst_t('message'), BST_MAX_BODY);
    return $v;
}
/** Session check that keeps what was typed: the form comes back with a fresh session. */
function bst_check_session(&$errors) {
    if (checkSession('post', '', false) !== '') $errors[] = bst_t('error_session');
}
function bst_check_flood(&$errors) {
    global $modSettings;
    if (!$errors && spamProtection('post', true)) $errors[] = sprintf(bst_t('error_flood'), (int)$modSettings['spamWaitTime']);
}
function bst_editor($value, $button) {
    global $context, $sourcedir;
    require_once $sourcedir . '/Subs-Editor.php';
    create_control_richedit(array('id'=>'bst_body','value'=>htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),'height'=>'220px','width'=>'100%','labels'=>array('post_button'=>$button),'preview_type'=>0,'form'=>'bst_form'));
    $context['post_box_name'] = 'bst_body';
}
function bst_find_member($name) {
    global $sourcedir, $smcFunc;
    require_once $sourcedir . '/Subs-Auth.php';
    $found = findMembers(array($smcFunc['htmlspecialchars']($name, ENT_QUOTES)));
    return $found ? (int)key($found) : 0;
}

/* ------------------------------------------------------------------ Lists */

function bst_list() {
    global $context, $user_info, $smcFunc, $scripturl;
    bst_setup('list', bst_t('menu'));
    $staff = bst_my_departments();
    $filters = $staff ? array('queue','unassigned','assigned','waiting','closed','my') : array('my');
    $filter = isset($_GET['filter']) && in_array($_GET['filter'], $filters, true) ? $_GET['filter'] : $filters[0];
    // The department list only helps staff who look after more than one.
    $dept = $filter !== 'my' && in_array((int)($_GET['dept'] ?? 0), $staff, true) ? (int)$_GET['dept'] : 0;
    $me = (int)$user_info['id'];
    $args = array('me'=>$me, 'closed'=>'closed', 'staff'=>'staff', 'open'=>array('staff','member'), 'departments'=>$dept ? array($dept) : $staff);
    $open = 't.status IN ({array_string:open})';
    $where = array(
        'my'=>'t.owner = {int:me}',
        'queue'=>$open,
        'unassigned'=>$open . ' AND t.assignee = 0',
        'assigned'=>$open . ' AND t.assignee = {int:me}',
        'waiting'=>'t.status = {string:staff}',
        'closed'=>'t.status = {string:closed}',
    )[$filter];
    if ($filter !== 'my') $where = 't.department IN ({array_int:departments}) AND ' . $where;

    // Search by ticket number, title or member name. SMF escapes everything in the address.
    $q = isset($_GET['q']) && is_string($_GET['q']) ? mb_substr(trim(html_entity_decode($_GET['q'], ENT_QUOTES, 'UTF-8')), 0, 80, 'UTF-8') : '';
    $join = '';
    if (preg_match('/^#?([0-9]{1,9})$/D', $q, $m)) { $where .= ' AND t.id = {int:qid}'; $args['qid'] = (int)$m[1]; }
    elseif ($q !== '') {
        $lower = $smcFunc['db_case_sensitive'] ? 'LOWER' : '';
        $args['q_subject'] = bst_like($lower ? $smcFunc['strtolower']($q) : $q);
        $args['q_name'] = bst_like($smcFunc['htmlspecialchars']($lower ? $smcFunc['strtolower']($q) : $q, ENT_QUOTES));
        $find = $lower . '(t.subject) LIKE {string:q_subject}';
        if ($filter !== 'my') { $join = ' LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = t.owner)'; $find = '(' . $find . ' OR ' . $lower . '(mem.real_name) LIKE {string:q_name})'; }
        $where .= ' AND ' . $find;
    }
    $sorts = array('new'=>'t.updated DESC, t.id DESC', 'old'=>'t.updated, t.id',
        'priority'=>'CASE t.priority WHEN {string:p1} THEN 1 WHEN {string:p2} THEN 2 WHEN {string:p3} THEN 3 ELSE 4 END, t.updated, t.id');
    $sort = isset($_GET['sort']) && is_string($_GET['sort']) && isset($sorts[$_GET['sort']]) ? $_GET['sort'] : 'new';
    $args += array('p1'=>'urgent','p2'=>'high','p3'=>'normal','offset'=>max(0, (int)($_GET['start'] ?? 0)),'limit'=>BST_PER_PAGE + 1);
    $rows = bst_rows('SELECT t.id, t.department, t.owner, t.assignee, t.updated, t.unread, t.subject, t.priority, t.status FROM {db_prefix}bst_tickets AS t'.$join.' WHERE '.$where.' ORDER BY '.$sorts[$sort].' LIMIT {int:limit} OFFSET {int:offset}', $args);

    // One query gives the number on every staff tab. Closed tickets are left out: they only grow.
    $context['bst_counts'] = array();
    if ($staff) {
        $n = bst_rows('SELECT COUNT(*) AS queue, SUM(CASE WHEN t.assignee = 0 THEN 1 ELSE 0 END) AS unassigned, SUM(CASE WHEN t.assignee = {int:me} THEN 1 ELSE 0 END) AS assigned, SUM(CASE WHEN t.status = {string:staff} THEN 1 ELSE 0 END) AS waiting FROM {db_prefix}bst_tickets AS t WHERE t.department IN ({array_int:departments}) AND '.$open, $args);
        $context['bst_counts'] = array_map('intval', $n[0]);
    }
    $context['bst_more'] = count($rows) > BST_PER_PAGE;
    $context['bst_rows'] = array_slice($rows, 0, BST_PER_PAGE);
    $context['bst_names'] = $filter === 'my' ? array() : bst_names(array_merge(array_column($rows, 'owner'), array_column($rows, 'assignee')));
    $context += array('bst_q'=>$q, 'bst_filters'=>$filters, 'bst_filter'=>$filter, 'bst_sort'=>$sort, 'bst_dept'=>$dept, 'bst_start'=>$args['offset'], 'bst_my_depts'=>$staff);
    $context['bst_done'] = $_SESSION['bst_done'] ?? '';
    unset($_SESSION['bst_done']);
}
/** The same change to several tickets from the list. */
function bst_bulk() {
    global $user_info;
    checkSession('post');
    $do = isset($_POST['bulk']) && is_string($_POST['bulk']) ? $_POST['bulk'] : '';
    $me = (int)$user_info['id'];
    $changes = array('close'=>array('status'=>'closed'), 'claim'=>array('assignee'=>$me), 'release'=>array('assignee'=>0));
    foreach (array('low','normal','high','urgent') as $p) $changes['priority_' . $p] = array('priority'=>$p);
    $back = 'action=tickets';
    foreach (array('filter','sort','dept','start') as $k) if (isset($_POST[$k]) && is_string($_POST[$k]) && preg_match('~^[a-z0-9]+$~D', $_POST[$k])) $back .= ';' . $k . '=' . $_POST[$k];
    if (!isset($changes[$do])) redirectexit($back);
    $staff = bst_my_departments();
    $done = 0;
    foreach (array_slice(array_unique(array_map('intval', array_filter((array)($_POST['ids'] ?? array()), 'is_scalar'))), 0, BST_PER_PAGE) as $id)
        $done += (int)bst_change($id, function ($t) use ($changes, $do, $staff) {
            if (!in_array((int)$t['department'], $staff, true)) return null;
            $set = array_filter($changes[$do], function ($v, $k) use ($t) { return (string)$t[$k] !== (string)$v; }, ARRAY_FILTER_USE_BOTH);
            return $set ?: null;
        });
    $_SESSION['bst_done'] = sprintf(bst_t($done === 1 ? 'bulk_done_one' : 'bulk_done'), $done);
    redirectexit($back);
}

/* ------------------------------------------------------------- New ticket */

function bst_new() {
    global $context, $user_info, $smcFunc, $modSettings, $sourcedir, $scripturl, $txt;
    $all = $context['bst_depts'];
    if (!$all) bst_fail('no_departments');
    $depts = array_filter($all, 'bst_can_open');
    if (!$depts) bst_fail('no_access');
    bst_setup('new', bst_t('open'));
    $context['linktree'][] = array('name'=>bst_t('open'),'url'=>$scripturl.'?action=tickets;sa=new');
    $context['bst_open_depts'] = $depts;
    $context['bst_download'] = max(0, (int)($_GET['download'] ?? 0));
    if (!isset($_GET['dept']) && count($depts) > 1) { $context['sub_template'] = 'bst_choose'; return; }
    $id = isset($_GET['dept']) ? (int)$_GET['dept'] : (int)key($depts);
    if (!isset($depts[$id])) bst_fail('department');
    $d = $context['bst_dept'] = $depts[$id];
    $staff = $context['bst_staff'] = bst_staff($d);
    $me = (int)$user_info['id'];

    // Too many open already? Staff are not limited.
    $limit = $staff ? 0 : (int)($modSettings['bst_max_open'] ?? 0);
    if ($limit > 0) {
        $n = bst_rows('SELECT COUNT(*) AS n FROM {db_prefix}bst_tickets WHERE owner={int:me} AND status IN ({array_string:open})', array('me'=>$me,'open'=>array('staff','member')));
        if ((int)$n[0]['n'] >= $limit && $_SERVER['REQUEST_METHOD'] !== 'POST') bst_fail('max_open');
        $full = (int)$n[0]['n'] >= $limit;
    } else $full = false;

    $form = array('subject'=>'','category'=>'','priority'=>'normal','for'=>'','fields'=>array(),'body'=>'','key'=>bin2hex(random_bytes(20)));
    $errors = array();
    $context['bst_preview'] = '';
    if ($context['bst_download'] && strpos((string)($modSettings['integrate_actions'] ?? ''), 'BoredBoardDownloads::hooksActions') !== false && is_file($sourcedir.'/BoardDownloads.php')) {
        require_once $sourcedir.'/BoardDownloads.php';
        if (is_callable(array('BoredBoardDownloads','catalogueInfo'))) {
            $item = BoredBoardDownloads::catalogueInfo($context['bst_download']);
            if ($item) $form['fields']['Modification'] = html_entity_decode($item['title'], ENT_QUOTES, 'UTF-8');
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $key = isset($_POST['request_key']) && is_string($_POST['request_key']) && preg_match('/^[a-f0-9]{40}$/D', $_POST['request_key']) ? $_POST['request_key'] : $form['key'];
        // Sent twice? Show the ticket the first one made.
        $dupe = bst_rows('SELECT id FROM {db_prefix}bst_tickets WHERE request_key={string:key} AND (owner={int:me} OR opened_by={int:me})', array('me'=>$me,'key'=>$key));
        if ($dupe) redirectexit(bst_view_url($dupe[0]['id'], false));

        bst_check_session($errors);
        if (!empty($_SESSION['ban']['cannot_post'])) $errors[] = bst_t('error_banned');
        if ($full) $errors[] = bst_t('error_max_open');
        $form['key'] = $key;
        $form['subject'] = bst_line('subject', bst_t('subject'), 160, $errors, true, 255);
        $form['category'] = isset($_POST['category']) && is_string($_POST['category']) ? bst_stored($_POST['category']) : '';
        if ($form['category'] !== '' && !in_array($form['category'], bst_choices($d), true)) { $form['category'] = ''; $errors[] = bst_t('error_category'); }
        foreach (bst_lines($d['fields']) as $field) $form['fields'][$field] = bst_line('field_'.sha1($field), bst_plain($field), 250, $errors);
        $form['body'] = bst_body($errors);
        $body = bst_prepare($form['body']);
        if (!bst_has_text($body)) $errors[] = sprintf(bst_t('error_required'), bst_t('how_help'));
        $owner = $me;
        if ($staff) {
            $form['priority'] = isset($_POST['priority']) && in_array($_POST['priority'], array('low','normal','high','urgent'), true) ? $_POST['priority'] : 'normal';
            $form['for'] = bst_line('for', bst_t('open_for'), 80, $errors);
            if ($form['for'] !== '' && !($owner = bst_find_member($form['for']))) $errors[] = sprintf(bst_t('error_no_member'), $form['for']);
        }
        if (isset($_POST['preview'])) $context['bst_preview'] = bst_render($body);
        else {
            if (!$staff) bst_check_flood($errors);
            if (!$errors) {
                $ticket = bst_create($d, $owner, $form, $body);
                if ($ticket) redirectexit(bst_view_url($ticket, false));
                $errors[] = bst_t('error_create');
            }
        }
    }
    $context['bst_form'] = $form;
    $context['bst_errors'] = $errors;
    bst_editor($form['body'], bst_t('open_button'));
    if ($staff) loadJavaScriptFile('suggest.js', array('defer'=>false, 'minimize'=>true), 'smf_suggest');
}
function bst_create($d, $owner, $form, $body) {
    global $smcFunc, $user_info;
    $me = (int)$user_info['id'];
    $now = time();
    $details = array_filter(array_intersect_key($form['fields'], array_flip(bst_lines($d['fields']))), 'strlen');
    $smcFunc['db_transaction']('begin');
    $smcFunc['db_insert']('ignore','{db_prefix}bst_tickets',
        array('owner'=>'int','opened_by'=>'int','department'=>'int','created'=>'int','updated'=>'int','revision'=>'int','unread'=>'int','subject'=>'string','category'=>'string','priority'=>'string','status'=>'string','details'=>'string','request_key'=>'string'),
        array($owner, $me, (int)$d['id'], $now, $now, 1, (int)($owner !== $me), $form['subject'], $form['category'], $form['priority'], 'staff', json_encode((object)$details, JSON_UNESCAPED_UNICODE), $form['key']), array('owner','request_key'));
    $inserted = $smcFunc['db_affected_rows']();
    $row = bst_rows('SELECT * FROM {db_prefix}bst_tickets WHERE owner={int:owner} AND request_key={string:key}', array('owner'=>$owner,'key'=>$form['key']));
    if (!$row) { $smcFunc['db_transaction']('rollback'); return 0; }
    if ($inserted) bst_message($row[0]['id'], $body, BST_PUBLIC, $me);
    $smcFunc['db_transaction']('commit');
    if ($inserted) {
        bst_notify_staff($row[0], $d, 'new');
        if ($owner !== $me) bst_notify_owner($row[0], 'opened');
        unset($_SESSION['bst_badge']);
    }
    return (int)$row[0]['id'];
}

/* ------------------------------------------------------------- One ticket */

/** The ticket in the address, if the member may see it: array(ticket, is staff). */
function bst_ticket() {
    global $context, $user_info;
    $t = bst_load((int)($_GET['id'] ?? 0));
    if ($t && isset($context['bst_depts'][$t['department']])) {
        $staff = bst_staff($context['bst_depts'][$t['department']]);
        if ($staff || (int)$t['owner'] === (int)$user_info['id']) return array($t, $staff);
    }
    bst_fail('unavailable');
}
/** Shows a ticket. $form holds what was typed when a reply comes back with a problem. */
function bst_view($form = null, $errors = array(), $preview = '') {
    global $context, $user_info, $modSettings, $scripturl, $memberContext, $sourcedir;
    list($t, $staff) = bst_ticket();
    $id = (int)$t['id'];
    $me = (int)$user_info['id'];
    $d = $context['bst_depts'][$t['department']];
    censorText($t['subject']);
    bst_setup('view', '#' . $id . ' ' . bst_e($t['subject']));
    $url = $scripturl.'?action=tickets;sa=view;id='.$id;
    $context['linktree'][] = array('name'=>'#'.$id,'url'=>$url);

    $args = array('id'=>$id, 'public'=>BST_PUBLIC);
    $visible = 'p.ticket={int:id}' . ($staff ? '' : ' AND p.is_note={int:public}');
    $n = bst_rows('SELECT COUNT(*) AS n FROM {db_prefix}bst_posts AS p WHERE '.$visible, $args);
    $total = (int)$n[0]['n'];
    // Long tickets open on their latest page.
    $start = isset($_GET['start']) && !isset($_GET['latest']) && !$errors ? (int)$_GET['start'] : $total;
    $context['bst_pages'] = $total > BST_POSTS_PER_PAGE ? constructPageIndex($url . ';start=%1$d', $start, $total, BST_POSTS_PER_PAGE, true) : '';
    if (!$context['bst_pages']) $start = 0;
    $posts = bst_rows('SELECT p.*, m.real_name FROM {db_prefix}bst_posts AS p LEFT JOIN {db_prefix}members AS m ON (p.author=m.id_member) WHERE '.$visible.' ORDER BY p.id LIMIT {int:limit} OFFSET {int:start}', $args + array('limit'=>BST_POSTS_PER_PAGE, 'start'=>$start));
    // Deleted members have no name any more, and nothing to load.
    $authors = array_values(array_unique(array_map('intval', array_column(array_filter($posts, function ($p) { return $p['real_name'] !== null; }), 'author'))));
    if ($authors) loadMemberData($authors);
    $wanted = array($t['owner'], $t['assignee'], $t['opened_by']);
    foreach ($posts as &$p) {
        $kind = (int)$p['is_note'];
        if ($kind === BST_EVENT) {
            $p['events'] = json_decode((string)$p['body'], true) ?: array();
            foreach ($p['events'] as $e) if ($e[0] === 'assignee') array_push($wanted, $e[1], $e[2]);
        } else $p['html'] = bst_render(empty($p['is_ready']) ? bst_convert_post($p) : $p['body'], 'bst' . $p['id']);
        $p['avatar'] = $p['real_name'] !== null && $kind !== BST_EVENT && loadMemberContext((int)$p['author']) ? ($memberContext[(int)$p['author']]['avatar']['href'] ?? '') : '';
    }
    unset($p);
    $context['bst_posts'] = $posts;
    $context['bst_names'] = bst_names($wanted);
    $context += array('bst_ticket'=>$t, 'bst_staff'=>$staff, 'bst_dept'=>$d, 'bst_is_owner'=>(int)$t['owner'] === $me, 'bst_member_reopen'=>!empty($modSettings['bst_member_reopen']), 'bst_errors'=>$errors, 'bst_preview'=>$preview);

    // Reading a ticket also reads its alerts.
    if ($t['unread'] && $context['bst_is_owner']) {
        bst_run('UPDATE {db_prefix}bst_tickets SET unread=0 WHERE id={int:id} AND revision={int:r}', array('id'=>$id,'r'=>$t['revision']));
        unset($_SESSION['bst_badge']);
    }
    if (!empty($user_info['alerts']) && bst_run('UPDATE {db_prefix}user_alerts SET is_read={int:now} WHERE id_member={int:me} AND content_type={string:type} AND content_id={int:id} AND is_read=0', array('now'=>time(),'me'=>$me,'type'=>'bst','id'=>$id))) bst_recount_alerts($me);

    if ($staff) {
        $context['bst_staff_list'] = bst_staff_members($d);
        $context['bst_canned'] = bst_canned($d);
        // What else has this member asked?
        $context['bst_others'] = bst_rows('SELECT id, subject, status FROM {db_prefix}bst_tickets WHERE owner={int:owner} AND id<>{int:id} AND department IN ({array_int:d}) ORDER BY updated DESC LIMIT 5', array('owner'=>(int)$t['owner'],'id'=>$id,'d'=>bst_my_departments()));
    }
    $context['bst_last'] = (int)bst_last_post($id, $staff)['id'];
    $context['bst_form'] = $form ?? array('body'=>'','note'=>false,'category'=>$t['category'],'priority'=>$t['priority'],'status'=>'','assignee'=>'keep','department'=>(int)$t['department']);
    $context['bst_can_reply'] = $staff || $t['status'] !== 'closed' || $context['bst_member_reopen'];
    if ($context['bst_can_reply']) bst_editor($context['bst_form']['body'], bst_t('post_reply'));
}
function bst_update() {
    global $context, $user_info, $modSettings;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirectexit(bst_view_url((int)($_GET['id'] ?? 0)));
    list($t, $staff) = bst_ticket();
    $me = (int)$user_info['id'];
    $owner = $me === (int)$t['owner'];
    $post = function ($key) { return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : null; };
    $errors = array();
    bst_check_session($errors);
    $raw = bst_body($errors);
    $body = bst_prepare($raw);
    if (!bst_has_text($body)) $body = '';
    $note = $staff && isset($_POST['note']);
    $resolve = $owner && isset($_POST['resolve']);
    $form = array('body'=>$raw, 'note'=>$note, 'category'=>bst_stored($post('category') ?? $t['category']), 'priority'=>$post('priority') ?? $t['priority'], 'status'=>$post('status') ?? '', 'assignee'=>$post('assignee') ?? 'keep', 'department'=>(int)($post('department') ?? $t['department']));
    if ($form['priority'] === '' || !isset(array('low'=>1,'normal'=>1,'high'=>1,'urgent'=>1)[$form['priority']])) $errors[] = bst_t('error_details');
    if (!in_array($form['status'], array('','staff','member','closed'), true)) $errors[] = bst_t('error_details');
    if (($body !== '' || !$staff) && !empty($_SESSION['ban']['cannot_post'])) $errors[] = bst_t('error_banned');
    if (!$staff && !$resolve && $body === '') $errors[] = sprintf(bst_t('error_required'), bst_t('reply'));
    if ($note && $body === '') $errors[] = bst_t('error_note');
    if (isset($_POST['preview'])) return bst_view($form, $body === '' ? $errors : array(), $body === '' ? '' : bst_render($body));

    $flood_checked = false;
    for ($try = 0; $try < 3; $try++) {
        if ($try && !($t = bst_load($t['id']))) bst_fail('unavailable');
        $closed = $t['status'] === 'closed';
        $problems = $errors;
        if (!$staff && $closed && ($resolve || empty($modSettings['bst_member_reopen']))) {
            if ($resolve && $body === '') redirectexit(bst_view_url($t['id']));
            $problems[] = bst_t('error_closed');
        }
        // Somebody wrote while this was being typed: show it before sending. Sent twice: nothing more to do.
        $last = bst_last_post($t['id'], $staff);
        if ($body !== '' && (int)$last['id'] !== (int)$post('last')) {
            if ((int)$last['author'] === $me && $last['body'] === $body) redirectexit(bst_view_url($t['id']));
            $problems[] = bst_t('error_new_posts');
        }
        $set = $staff ? bst_staff_changes($t, $form, $me, $post, $problems) : array();
        if (!$staff && $body !== '' && !$flood_checked) { bst_check_flood($problems); $flood_checked = !$problems; }
        if ($problems) return bst_view($form, array_values(array_unique($problems)));

        if ($resolve || ($staff && isset($_POST['close']))) $set['status'] = 'closed';
        elseif (!isset($set['status']) && $body !== '' && !$note) $set['status'] = $staff && !$owner ? 'member' : 'staff';
        $set = array_filter($set, function ($v, $k) use ($t) { return (string)$t[$k] !== (string)$v; }, ARRAY_FILTER_USE_BOTH);
        $message = $body !== '' ? array('body'=>$body, 'kind'=>$note ? BST_NOTE : BST_PUBLIC) : null;
        if ($resolve && !$message) $message = array('body'=>bst_prepare(bst_t('resolved_by_member')), 'kind'=>BST_PUBLIC);
        if (!$set && !$message) redirectexit(bst_view_url($t['id']));
        if (bst_apply($t, $set, $message)) {
            // Moved to a department this member doesn't look after?
            $dept = (int)($set['department'] ?? $t['department']);
            if (!$owner && !in_array($dept, bst_my_departments(), true)) { $_SESSION['bst_done'] = bst_t('moved_away'); redirectexit('action=tickets'); }
            redirectexit(bst_view_url($t['id']));
        }
    }
    bst_view($form, array(bst_t('error_new_posts')));
}
/** What staff changed on the form. Only what differs from the page they saw counts, so nobody's change is undone by accident. */
function bst_staff_changes($t, $form, $me, $post, &$problems) {
    global $context;
    $set = array();
    $d = $context['bst_depts'][$t['department']];
    if ($form['department'] !== (int)$t['department'] && $form['department'] !== (int)$post('was_department')) {
        if (!isset($context['bst_depts'][$form['department']])) $problems[] = bst_t('error_department');
        else {
            $d = $context['bst_depts'][$form['department']];
            $set['department'] = (int)$d['id'];
            // The old department's category and staff may mean nothing in the new one.
            if (!in_array($t['category'], bst_choices($d), true)) $set['category'] = '';
            if ((int)$t['assignee'] && !bst_eligible($t['assignee'], $d)) $set['assignee'] = 0;
        }
    }
    if ($form['category'] !== bst_stored($post('was_category') ?? '')) {
        if ($form['category'] === '' || in_array($form['category'], bst_choices($d), true)) $set['category'] = $form['category'];
        elseif (!isset($set['department'])) $problems[] = bst_t('error_category');
    }
    if ($form['priority'] !== (string)$post('was_priority')) $set['priority'] = $form['priority'];
    if ($form['status'] !== '') $set['status'] = $form['status'];
    $assign = isset($_POST['claim']) ? (string)$me : $form['assignee'];
    if ($assign !== '' && $assign !== 'keep') {
        if (!preg_match('~^[0-9]{1,9}$~D', $assign)) $problems[] = bst_t('error_member_id');
        elseif ((int)$assign && (int)$assign !== (int)$t['assignee'] && !((int)$assign === $me && bst_staff($d)) && !bst_eligible($assign, $d)) $problems[] = bst_t('error_not_staff');
        else $set['assignee'] = (int)$assign;
    }
    return $set;
}
/** Administrators can remove a ticket for good. */
function bst_delete() {
    list($t) = bst_ticket();
    isAllowedTo('admin_forum');
    checkSession('post');
    bst_delete_ticket($t['id']);
    $_SESSION['bst_done'] = sprintf(bst_t('deleted'), (int)$t['id']);
    redirectexit('action=tickets');
}

/* --------------------------------------------------------------- Overview */

function bst_stats() {
    global $context, $scripturl;
    $staff = bst_my_departments();
    if (!$staff) bst_fail('unavailable');
    bst_setup('stats', bst_t('stats'));
    $context['linktree'][] = array('name'=>bst_t('stats'),'url'=>$scripturl.'?action=tickets;sa=stats');
    $args = array('d'=>$staff, 'staff'=>'staff', 'closed'=>'closed', 'from'=>time() - 30 * 86400, 'open'=>array('staff','member'));
    $stats = array_fill_keys($staff, array('queue'=>0,'waiting'=>0,'unassigned'=>0,'oldest'=>0,'opened'=>0,'closed'=>0,'reply'=>null));
    foreach (bst_rows('SELECT department, COUNT(*) AS queue, SUM(CASE WHEN status={string:staff} THEN 1 ELSE 0 END) AS waiting, SUM(CASE WHEN assignee=0 THEN 1 ELSE 0 END) AS unassigned, MIN(CASE WHEN status={string:staff} THEN updated ELSE NULL END) AS oldest FROM {db_prefix}bst_tickets WHERE department IN ({array_int:d}) AND status IN ({array_string:open}) GROUP BY department', $args) as $r)
        $stats[(int)$r['department']] = array_map('intval', array_slice($r, 1)) + $stats[(int)$r['department']];
    foreach (bst_rows('SELECT department, SUM(CASE WHEN created>={int:from} THEN 1 ELSE 0 END) AS opened, SUM(CASE WHEN closed_at>={int:from} THEN 1 ELSE 0 END) AS closed, AVG(CASE WHEN created>={int:from} AND first_reply>0 THEN first_reply-created ELSE NULL END) AS reply FROM {db_prefix}bst_tickets WHERE department IN ({array_int:d}) AND updated>={int:from} GROUP BY department', $args) as $r)
        $stats[(int)$r['department']] = array('opened'=>(int)$r['opened'], 'closed'=>(int)$r['closed'], 'reply'=>$r['reply'] === null ? null : (int)$r['reply']) + $stats[(int)$r['department']];
    $context['bst_stats'] = $stats;
    // Who has what.
    $rows = bst_rows('SELECT assignee, COUNT(*) AS n, SUM(CASE WHEN status={string:staff} THEN 1 ELSE 0 END) AS waiting FROM {db_prefix}bst_tickets WHERE department IN ({array_int:d}) AND status IN ({array_string:open}) AND assignee>0 GROUP BY assignee ORDER BY COUNT(*) DESC LIMIT 20', $args);
    $context['bst_load'] = $rows;
    $context['bst_names'] = bst_names(array_column($rows, 'assignee'));
}
