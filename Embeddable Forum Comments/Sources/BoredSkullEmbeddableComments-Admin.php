<?php
/** Embeddable Forum Comments: admin pages. ISC licence. */
if (!defined('SMF')) die('No direct access');

const BSEC_ADMIN = 'action=admin;area=bsec';
const BSEC_LIST = 25;

function BSEC_old_address() { isAllowedTo('admin_forum'); redirectexit(BSEC_ADMIN); }

function BSEC_admin() {
    global $context, $txt, $sourcedir;
    isAllowedTo('admin_forum');
    header('Cache-Control: no-store');
    loadLanguage('BoredSkullEmbeddableComments');
    require_once $sourcedir . '/BoredSkullEmbeddableComments-Publish.php';
    loadTemplate('BoredSkullEmbeddableComments');
    $pages = array('pages' => 'BSEC_pages_page', 'settings' => 'BSEC_settings_page', 'code' => 'BSEC_code_page');
    $sa = isset($_GET['sa']) && is_string($_GET['sa']) && isset($pages[$_GET['sa']]) ? $_GET['sa'] : (BSEC_domains() ? 'pages' : 'settings');
    $tabs = array();
    foreach ($pages as $key => $x) $tabs[$key] = array('description' => $txt['bsec_about_' . $key]);
    $context[$context['admin_menu_name']]['tab_data'] = array('title' => $txt['bsec_title'], 'description' => $txt['bsec_about_' . $sa], 'tabs' => $tabs);
    $context[$context['admin_menu_name']]['current_subsection'] = $sa;
    $context['page_title'] = $txt['bsec_title'];
    $context['sub_template'] = 'bsec_' . $sa;
    $context['bsec_errors'] = array();
    // Messages and a new secret survive one redirect, so refreshing never does anything twice.
    $context['bsec_done'] = $_SESSION['bsec_done'] ?? '';
    $context['bsec_new_secret'] = $_SESSION['bsec_new_secret'] ?? '';
    unset($_SESSION['bsec_done'], $_SESSION['bsec_new_secret'], $_SESSION['bsec_flash']);
    $context['bsec_boards'] = BSEC_public_boards();
    $pages[$sa]();
}
/** Reads the session of a form without losing what was typed. */
function BSEC_posted() {
    global $context, $txt;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return '';
    if (checkSession('post', '', false) !== '') $context['bsec_errors'][] = $txt['bsec_error_session'];
    return isset($_POST['bsec_do']) && is_string($_POST['bsec_do']) ? $_POST['bsec_do'] : '';
}
function BSEC_field($key) { return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : ''; }
function BSEC_finish($sa, $message) {
    $_SESSION['bsec_done'] = $message;
    redirectexit(BSEC_ADMIN . ';sa=' . $sa);
}

/* -------------------------------------------------------------- Settings */

function BSEC_settings_page() {
    global $context, $txt, $modSettings, $sourcedir, $smcFunc;
    $do = BSEC_posted();
    $member = (int) ($modSettings['bsec_publish_member'] ?? 0);
    $name = $member ? (BSEC_rows('SELECT real_name FROM {db_prefix}members WHERE id_member = {int:id}', array('id' => $member))[0]['real_name'] ?? '') : '';
    $form = array('domains' => implode("\n", BSEC_domains()), 'auto' => (int) ($modSettings['bsec_auto'] ?? 0), 'board' => (int) ($modSettings['bsec_publish_board'] ?? 0), 'member' => BSEC_plain($name),
        'strip' => !empty($modSettings['bsec_strip_tracking']), 'avatars' => !empty($modSettings['bsec_avatars']), 'publish' => !empty($modSettings['bsec_publish_enabled']));
    if ($do === 'settings') {
        $form = array('domains' => BSEC_field('domains'), 'auto' => max(0, min(2, (int) BSEC_field('auto'))), 'board' => (int) BSEC_field('board'), 'member' => BSEC_field('member'), 'strip' => !empty($_POST['strip']), 'avatars' => !empty($_POST['avatars']), 'publish' => !empty($_POST['publish']));
        $lines = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $form['domains']))));
        $origins = array();
        foreach ($lines as $line) {
            // "example.com" is clear enough, and so is a page on it.
            $origin = BSEC_page_origin(strpos($line, '://') === false ? 'https://' . $line : $line);
            if ($origin === '') $context['bsec_errors'][] = sprintf($txt['bsec_error_site'], $line);
            else $origins[$origin] = $origin;
        }
        if (count($origins) > 40) $context['bsec_errors'][] = $txt['bsec_error_sites'];
        $member = 0;
        if ($form['member'] !== '') {
            require_once $sourcedir . '/Subs-Auth.php';
            $found = findMembers(array($smcFunc['htmlspecialchars']($form['member'], ENT_QUOTES)));
            $member = $found ? (int) key($found) : 0;
            if (!$member) $context['bsec_errors'][] = sprintf($txt['bsec_error_member'], $form['member']);
        }
        if (($form['auto'] || $form['publish']) && !($member && BSEC_destination($form['board'], $member)) && !$context['bsec_errors']) $context['bsec_errors'][] = $txt['bsec_error_destination'];
        if ($form['publish'] && BSEC_secret() === '') $context['bsec_errors'][] = $txt['bsec_error_secret'];
        if (!$context['bsec_errors']) {
            updateSettings(array('bsec_domains' => implode("\n", $origins), 'bsec_auto' => $form['auto'], 'bsec_publish_board' => $form['board'], 'bsec_publish_member' => $member, 'bsec_strip_tracking' => (int) $form['strip'], 'bsec_avatars' => (int) $form['avatars'], 'bsec_publish_enabled' => (int) $form['publish']));
            BSEC_finish('settings', $txt['bsec_saved']);
        }
    } elseif ($do === 'secret' && !$context['bsec_errors']) {
        try {
            $new = bin2hex(random_bytes(32));
            updateSettings(array('bsec_publish_secret_encrypted' => BSEC_encrypt($new)));
            $_SESSION['bsec_new_secret'] = $new;
        } catch (Throwable $e) { $context['bsec_errors'][] = $txt['bsec_error_crypto']; }
        if (!$context['bsec_errors']) BSEC_finish('settings', '');
    }
    $context['bsec_form'] = $form;
    $context['bsec_has_secret'] = BSEC_secret() !== '';
    loadJavaScriptFile('suggest.js', array('defer' => false, 'minimize' => true), 'smf_suggest');
}
function BSEC_code_page() {
    global $context, $boardurl;
    $context['bsec_script'] = $boardurl . '/bs-comments.js';
    $context['bsec_example'] = (BSEC_domains()[0] ?? 'https://example.com') . '/article';
    $context['bsec_publish_url'] = $boardurl . '/bs-comments-publish.php';
}

/* ----------------------------------------------------------------- Pages */

function BSEC_topic_number($value) {
    if (preg_match('~^#?([0-9]{1,9})$~D', $value, $m) || preg_match('~[?;&/]topic[=,/]([0-9]{1,9})~', $value, $m)) return (int) $m[1];
    return 0;
}
/** The page address from a form, or an empty string with the reason in the errors. */
function BSEC_posted_url() {
    global $context, $txt;
    $url = BSEC_normalize_url(BSEC_field('page_url'));
    if ($url === '') $context['bsec_errors'][] = BSEC_page_origin(BSEC_field('page_url')) === '' ? $txt['bsec_error_url'] : sprintf($txt['bsec_error_not_listed'], BSEC_page_origin(BSEC_field('page_url')));
    return $url;
}
function BSEC_posted_title() {
    global $context, $txt, $smcFunc;
    $title = preg_replace('~\s+~u', ' ', BSEC_field('title')) ?? '';
    if (mb_strlen($title, 'UTF-8') > 160) $context['bsec_errors'][] = $txt['bsec_error_title'];
    return $title;
}
function BSEC_pages_page() {
    global $context, $txt, $scripturl, $user_info, $smcFunc;
    $do = BSEC_posted();
    $form = array('page_url' => '', 'how' => 'new', 'topic' => '', 'title' => '', 'board' => 0, 'body' => '');
    $context['bsec_open'] = false;
    $context['bsec_edit'] = null;
    $id = (int) BSEC_field('id');
    if ($do === 'add') {
        $form = array('page_url' => BSEC_field('page_url'), 'how' => BSEC_field('how') === 'link' ? 'link' : 'new', 'topic' => BSEC_field('topic'), 'title' => BSEC_field('title'), 'board' => (int) BSEC_field('board'), 'body' => BSEC_field('body'));
        BSEC_add_page($form);
        $context['bsec_open'] = true;
    } elseif ($do === 'edit') {
        $url = BSEC_posted_url();
        $title = BSEC_posted_title();
        if ($title === '') $context['bsec_errors'][] = $txt['bsec_error_no_title'];
        if (!$context['bsec_errors']) {
            $problem = BSEC_save_link($url, $title, 0, 0, $id);
            if ($problem === '') BSEC_finish('pages', $txt['bsec_saved']);
            $context['bsec_errors'][] = $txt['bsec_' . $problem];
        }
        $context['bsec_edit'] = array('id' => $id, 'page_url' => BSEC_field('page_url'), 'title' => BSEC_field('title'));
    } elseif ($do && !$context['bsec_errors']) {
        if ($do === 'remove') {
            BSEC_remove_pages(BSEC_rows('SELECT id_page, url_sha256 FROM {db_prefix}bsec_pages WHERE id_page = {int:id}', array('id' => $id)));
            BSEC_finish('pages', $txt['bsec_removed']);
        }
        $hash = BSEC_field('hash');
        $row = BSEC_rows('SELECT page_url FROM {db_prefix}bsec_queue WHERE url_sha256 = {string:hash}', array('hash' => $hash));
        if ($row && $do === 'forget') {
            BSEC_exec('DELETE FROM {db_prefix}bsec_queue WHERE url_sha256 = {string:hash}', array('hash' => $hash));
            BSEC_finish('pages', $txt['bsec_forgotten']);
        }
        if ($row && $do === 'make') {
            $problem = BSEC_publish_page($row[0]['page_url']);
            if ($problem === '') BSEC_finish('pages', $txt['bsec_made']);
            BSEC_queue_set($row[0]['page_url'], BSEC_FAILED, $problem);
            $context['bsec_errors'][] = $txt['bsec_note_' . $problem];
        }
    }
    $context['bsec_form'] = $form;

    $q = isset($_GET['q']) && is_string($_GET['q']) ? mb_substr(trim(html_entity_decode($_GET['q'], ENT_QUOTES, 'UTF-8')), 0, 100, 'UTF-8') : '';
    $where = '1 = 1';
    $params = array();
    if ($q !== '') {
        $where = '(LOWER(p.page_url) LIKE {string:q} OR LOWER(p.page_title) LIKE {string:q})';
        $params['q'] = '%' . strtr($smcFunc['strtolower']($q), array('\\' => '\\\\', '%' => '\\%', '_' => '\\_')) . '%';
    }
    $total = (int) BSEC_rows('SELECT COUNT(*) AS n FROM {db_prefix}bsec_pages AS p WHERE ' . $where, $params)[0]['n'];
    $start = (int) ($_GET['start'] ?? 0);
    $context['page_index'] = $total > BSEC_LIST ? constructPageIndex($scripturl . '?' . BSEC_ADMIN . ';sa=pages' . ($q !== '' ? ';q=' . rawurlencode($q) : ''), $start, $total, BSEC_LIST) : '';
    if ($total <= BSEC_LIST) $start = 0;
    $context['bsec_q'] = $q;
    $context['bsec_pages'] = BSEC_rows('
        SELECT p.id_page, p.page_url, p.page_title, p.id_topic, t.num_replies, t.approved, t.id_board, b.name AS board_name
        FROM {db_prefix}bsec_pages AS p
            LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = p.id_topic)
            LEFT JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
        WHERE ' . $where . '
        ORDER BY p.id_page DESC LIMIT {int:limit} OFFSET {int:start}', $params + array('limit' => BSEC_LIST, 'start' => $start));
    $context['bsec_queue'] = BSEC_rows('SELECT url_sha256, page_url, queued_at, status, note FROM {db_prefix}bsec_queue WHERE status < {int:stopped} ORDER BY queued_at DESC LIMIT 50', array('stopped' => BSEC_STOPPED));
}
function BSEC_add_page($form) {
    global $context, $txt, $user_info;
    $url = BSEC_posted_url();
    $title = BSEC_posted_title();
    if ($url !== '' && BSEC_find_page($url)) $context['bsec_errors'][] = $txt['bsec_error_page_used'];
    if ($form['how'] === 'link') {
        $number = BSEC_topic_number($form['topic']);
        $topic = $number ? BSEC_rows('SELECT t.id_topic, t.id_board, t.approved, t.id_redirect_topic, m.subject FROM {db_prefix}topics AS t INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg) WHERE t.id_topic = {int:topic}', array('topic' => $number)) : array();
        if (!$topic || $topic[0]['id_redirect_topic']) $context['bsec_errors'][] = $txt['bsec_error_topic'];
        elseif (!$topic[0]['approved'] || !isset($context['bsec_boards'][(int) $topic[0]['id_board']])) $context['bsec_errors'][] = $txt['bsec_error_not_public'];
        if ($context['bsec_errors']) return;
        // Links to a topic that has since been deleted are in the way of nothing.
        $problem = BSEC_save_link($url, $title !== '' ? $title : BSEC_plain($topic[0]['subject']), (int) $topic[0]['id_board'], $number);
        if ($problem === '') BSEC_finish('pages', $txt['bsec_linked']);
        $context['bsec_errors'][] = $txt['bsec_' . $problem];
        return;
    }
    if (mb_strlen($title, 'UTF-8') < 2) $context['bsec_errors'][] = $txt['bsec_error_no_title'];
    if (!isset($context['bsec_boards'][$form['board']])) $context['bsec_errors'][] = $txt['bsec_error_board'];
    if (mb_strlen($form['body'], 'UTF-8') > 5000) $context['bsec_errors'][] = $txt['bsec_error_body'];
    if ($context['bsec_errors']) return;
    $body = $form['body'] !== '' ? $form['body'] : '[url=' . $url . ']' . $txt['bsec_read_page'] . '[/url]';
    try {
        if (BSEC_create_topic($url, $title, $body, array('board' => $form['board'], 'member' => $user_info['id'], 'name' => $user_info['name'], 'email' => $user_info['email']))) BSEC_finish('pages', $txt['bsec_made']);
        $context['bsec_errors'][] = $txt['bsec_error_busy'];
    } catch (Throwable $e) {
        BSEC_log('making a topic from the admin page failed: ' . $e->getMessage());
        $context['bsec_errors'][] = $txt['bsec_error_create'];
    }
}
