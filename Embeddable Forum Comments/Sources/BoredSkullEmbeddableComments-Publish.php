<?php
/** Embeddable Forum Comments: making topics for pages. ISC licence. */
if (!defined('SMF')) die('No direct access');
require_once(dirname(__FILE__) . '/BoredSkullEmbeddableComments-Core.php');

/* --------------------------------------------------- The signing secret */

function BSEC_crypto_key() { return hash('sha256', 'bsec-publisher-v1|' . get_auth_secret(), true); }
function BSEC_encrypt($plain) {
    if (!function_exists('openssl_encrypt')) throw new RuntimeException('OpenSSL is missing');
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', BSEC_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'bsec-publisher');
    if ($cipher === false || strlen($tag) !== 16) throw new RuntimeException('Encryption failed');
    return 'g1:' . base64_encode($iv . $tag . $cipher);
}
function BSEC_secret() {
    global $modSettings;
    $value = $modSettings['bsec_publish_secret_encrypted'] ?? '';
    if (strpos($value, 'g1:') !== 0 || !function_exists('openssl_decrypt')) return '';
    $raw = base64_decode(substr($value, 3), true);
    if ($raw === false || strlen($raw) < 29) return '';
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', BSEC_crypto_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'bsec-publisher');
    return is_string($plain) ? $plain : '';
}
/** updateSettings() can't delete a setting in SMF 2.1. */
function BSEC_delete_settings($keys) {
    global $modSettings;
    BSEC_exec('DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:keys})', array('keys' => (array) $keys));
    foreach ((array) $keys as $key) unset($modSettings[$key]);
    updateSettings(array('settings_updated' => time()));
}

/* ----------------------------------------------------------- Making topics */

/** SMF runs background tasks with nobody logged in, not even a guest, and without the files posting needs. */
function BSEC_ready_to_post() {
    global $user_info, $sourcedir, $language, $modSettings;
    foreach (array('Logging', 'Subs-Post', 'Subs-Members') as $file) require_once($sourcedir . '/' . $file . '.php');
    $user_info = (array) $user_info + array(
        'id' => 0, 'name' => '', 'username' => '', 'email' => '', 'ip' => '127.0.0.1', 'ip2' => '127.0.0.1',
        'is_guest' => true, 'is_admin' => false, 'is_mod' => false, 'groups' => array(-1), 'permissions' => array(),
        'language' => $language, 'time_format' => $modSettings['time_format'] ?? '', 'time_offset' => 0,
        'buddies' => array(), 'ignoreusers' => array(), 'possibly_robot' => false,
    );
}
/** A topic title in the room SMF has for it: 100 characters, and 255 once stored. */
function BSEC_subject($title) {
    global $smcFunc;
    $title = mb_substr(trim(preg_replace('~\s+~u', ' ', $title)), 0, 100, 'UTF-8');
    while (mb_strlen(BSEC_stored($smcFunc['htmlspecialchars']($title, ENT_QUOTES)), 'UTF-8') > 255) $title = mb_substr($title, 0, -1, 'UTF-8');
    return $smcFunc['htmlspecialchars']($title, ENT_QUOTES);
}
/** The board and member that new topics use, or null if either isn't right any more. */
function BSEC_destination($board = null, $member = null) {
    global $modSettings;
    $board = (int) ($board ?? $modSettings['bsec_publish_board'] ?? 0);
    $member = (int) ($member ?? $modSettings['bsec_publish_member'] ?? 0);
    if (!isset(BSEC_public_boards()[$board])) return null;
    $rows = BSEC_rows('SELECT id_member, real_name, email_address FROM {db_prefix}members WHERE id_member = {int:id} AND is_activated = {int:active}', array('id' => $member, 'active' => 1));
    return $rows ? array('board' => $board, 'member' => (int) $rows[0]['id_member'], 'name' => $rows[0]['real_name'], 'email' => $rows[0]['email_address']) : null;
}
/**
 * Makes the topic for a page and links them, or does neither. Two requests for the same page at the
 * same moment make one topic. Returns the topic's number, or 0 if somebody else is already doing it.
 */
function BSEC_create_topic($url, $title, $body, $to) {
    global $smcFunc;
    BSEC_ready_to_post();
    $hash = hash('sha256', $url);
    // A claim without a page is left over from something that went wrong, or from a topic since deleted.
    BSEC_exec('DELETE FROM {db_prefix}bsec_claims WHERE url_sha256 = {string:hash} AND claimed_at < {int:old} AND NOT EXISTS (SELECT 1 FROM {db_prefix}bsec_pages AS p WHERE p.url_sha256 = {string:hash})', array('hash' => $hash, 'old' => time() - 300));
    $smcFunc['db_transaction']('begin');
    try {
        $smcFunc['db_insert']('ignore', '{db_prefix}bsec_claims', array('url_sha256' => 'string-64', 'claimed_at' => 'int'), array($hash, time()), array('url_sha256'));
        if ($smcFunc['db_affected_rows']() !== 1) { $smcFunc['db_transaction']('rollback'); return 0; }
        $message = array('subject' => BSEC_subject($title), 'body' => $smcFunc['htmlspecialchars'](str_replace("\r\n", "\n", $body), ENT_QUOTES), 'icon' => 'xx', 'smileys_enabled' => true, 'approved' => 1, 'send_notifications' => true);
        preparsecode($message['body']);
        $topic = array('id' => 0, 'board' => $to['board'], 'mark_as_read' => false);
        $poster = array('id' => $to['member'], 'name' => $to['name'], 'email' => $to['email'], 'ip' => '127.0.0.1', 'update_post_count' => false);
        if (!createPost($message, $topic, $poster) || empty($topic['id'])) throw new RuntimeException('SMF did not make the topic');
        if ($problem = BSEC_save_link($url, $title, $to['board'], (int) $topic['id'])) throw new RuntimeException($problem);
        $smcFunc['db_transaction']('commit');
    } catch (Throwable $e) {
        $smcFunc['db_transaction']('rollback');
        throw $e;
    }
    $event = array('topic_id' => (int) $topic['id'], 'board_id' => $to['board'], 'page_url' => $url, 'publisher_member' => $to['member']);
    try { call_integration_hook('integrate_bsec_topic_created', array(&$event)); }
    catch (Throwable $e) { BSEC_log('another mod failed after a topic was made: ' . $e->getMessage()); }
    return (int) $topic['id'];
}

/* -------------------------------------------------- Signed by your server */

function BSEC_publish_signed($raw, $timestamp, $signature) {
    global $modSettings, $scripturl;
    $no = function ($status, $error) { return array($status, array('error' => $error)); };
    $secret = BSEC_secret();
    if (empty($modSettings['bsec_publish_enabled']) || $secret === '') return $no(403, 'Publishing disabled');
    if (strlen($raw) > 65536 || !ctype_digit((string) $timestamp) || abs(time() - (int) $timestamp) > 300 || !hash_equals(hash_hmac('sha256', $timestamp . "\n" . $raw, $secret), strtolower((string) $signature))) return $no(403, 'Invalid signature');
    $data = json_decode($raw, true);
    if (!is_array($data)) return $no(400, 'Invalid JSON');
    $url = BSEC_normalize_url($data['url'] ?? null);
    $title = is_string($data['title'] ?? null) ? trim($data['title']) : '';
    $body = is_string($data['body'] ?? null) ? trim($data['body']) : '';
    if ($url === '' || mb_strlen($title, 'UTF-8') < 2 || mb_strlen($title, 'UTF-8') > 160 || $body === '' || mb_strlen($body, 'UTF-8') > 5000) return $no(400, 'Invalid article information');
    $answer = function ($status, $topic, $created) use ($scripturl) { return array($status, array('topic_url' => $scripturl . '?topic=' . $topic . '.0', 'created' => $created)); };
    if ($page = BSEC_find_page($url, $data['url'])) return $page['is_public'] ? $answer(200, (int) $page['id_topic'], false) : $no(404, 'No public discussion linked to this page');
    if (!($to = BSEC_destination())) return $no(403, 'Publisher not configured');
    try {
        if ($topic = BSEC_create_topic($url, $title, $body, $to)) return $answer(201, $topic, true);
        return ($page = BSEC_find_page($url)) && $page['is_public'] ? $answer(200, (int) $page['id_topic'], false) : $no(409, 'This page is being set up; try again shortly');
    } catch (Throwable $e) {
        BSEC_log('a signed request failed: ' . $e->getMessage());
        return $no(500, 'Could not provision topic; administrator should inspect the forum');
    }
}

/* ----------------------------------------------- Pages that ask for a topic */

/** Fetches a page from an allowed site. No redirects, because they could lead anywhere. */
function BSEC_fetch($url) {
    $limit = 1048576;
    $agent = 'Mozilla/5.0 (compatible; EmbeddableForumComments/' . BSEC_VERSION . ')';
    if (function_exists('curl_init')) {
        $body = '';
        $c = curl_init($url);
        curl_setopt_array($c, array(CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8, CURLOPT_USERAGENT => $agent, CURLOPT_ENCODING => '', CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_HTTPHEADER => array('Accept: text/html'),
            CURLOPT_WRITEFUNCTION => function ($c, $data) use (&$body, $limit) { $body .= $data; return strlen($body) > $limit ? 0 : strlen($data); }));
        curl_exec($c);
        $status = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
        return $status === 200 ? $body : '';
    }
    $context = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 8, 'user_agent' => $agent, 'header' => 'Accept: text/html', 'ignore_errors' => false)));
    $body = @file_get_contents($url, false, $context, 0, $limit);
    return is_string($body) && preg_match('~^HTTP/\S+ 200~', $http_response_header[0] ?? '') ? $body : '';
}
/** What a page says about itself: its title, description and real address, and whether it shows comments. */
function BSEC_read_page($html) {
    if (!preg_match('~^[\x00-\x7f]*$~', $html) && !mb_check_encoding($html, 'UTF-8')) $html = mb_convert_encoding($html, 'UTF-8', preg_match('~charset=["\']?(windows-125[0-8]|iso-8859-[0-9]{1,2})~i', $html, $m) && in_array(strtolower($m[1]), array_map('strtolower', mb_list_encodings()), true) ? $m[1] : 'ISO-8859-1');
    $clean = function ($text) { return trim(preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8')) ?? ''); };
    $meta = $links = array();
    $attributes = function ($tag) {
        $all = array();
        preg_match_all('~([a-z:-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $tag, $m, PREG_SET_ORDER);
        foreach ($m as $a) $all[strtolower($a[1])] = $a[4] ?? $a[3] ?? $a[2];
        foreach ($m as $a) if ($a[2] !== '') $all[strtolower($a[1])] = $a[2];
        return $all;
    };
    preg_match_all('~<(?:meta|link)\b[^>]*>~i', $html, $tags);
    foreach ($tags[0] as $tag) {
        $a = $attributes($tag);
        if (isset($a['content'])) $meta += array(strtolower($a['property'] ?? $a['name'] ?? '') => $clean($a['content']));
        if (isset($a['href']) && strtolower($a['rel'] ?? '') === 'canonical') $links += array('canonical' => html_entity_decode(trim($a['href']), ENT_QUOTES, 'UTF-8'));
    }
    $title = preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m) ? $clean($m[1]) : '';
    return array(
        'has_comments' => strpos($html, 'bs-comments.js') !== false && strpos($html, 'bsec-comments') !== false,
        'title' => ($meta['og:title'] ?? '') !== '' ? $meta['og:title'] : $title,
        'description' => ($meta['og:description'] ?? '') !== '' ? $meta['og:description'] : ($meta['description'] ?? ''),
        'canonical' => $links['canonical'] ?? '',
    );
}
/**
 * Makes a topic from what a page says about itself. The page has to exist, be on an allowed site and
 * really show comments. Returns an empty string, or the key of what is wrong.
 */
function BSEC_publish_page($url) {
    global $txt, $language, $modSettings;
    $url = BSEC_normalize_url($url);
    if ($url === '') return 'site';
    if (BSEC_find_page($url)) return '';
    if (!($to = BSEC_destination())) return 'destination';
    $html = BSEC_fetch($url);
    if ($html === '') return 'unreachable';
    $page = BSEC_read_page($html);
    if (!$page['has_comments']) return 'no_code';
    if ($page['title'] === '') return 'no_title';
    // Its own idea of its address wins, so that one article never gets two topics.
    $canonical = strpos($page['canonical'], '/') === 0 && strpos($page['canonical'], '//') !== 0 ? BSEC_page_origin($url) . $page['canonical'] : $page['canonical'];
    $canonical = $canonical !== '' && BSEC_page_origin(BSEC_normalize_url($canonical)) === BSEC_page_origin($url) ? BSEC_normalize_url($canonical) : '';
    // Without one, anything could be added to the end of an address.
    if ($canonical === '' && strpos($url, '?') !== false) return 'query';
    $target = $canonical !== '' ? $canonical : $url;
    if (!BSEC_find_page($target)) {
        $saved = $txt;
        loadLanguage('index+BoredSkullEmbeddableComments', $language, false, true);
        $title = mb_substr($page['title'], 0, 160, 'UTF-8');
        // Words from the page mustn't become BBCode.
        $about = mb_substr(str_replace(array('[', ']'), array('(', ')'), $page['description']), 0, 1000, 'UTF-8');
        $body = ($about !== '' ? $about . "\n\n" : '') . '[url=' . $target . ']' . $txt['bsec_read_page'] . '[/url]';
        try { BSEC_create_topic($target, $title, $body, $to); }
        catch (Throwable $e) { BSEC_log('the topic for ' . $target . ' failed: ' . $e->getMessage()); return 'failed'; }
        finally { if ($saved) $txt = $saved; }
    }
    BSEC_exec('DELETE FROM {db_prefix}bsec_queue WHERE url_sha256 = {string:hash}', array('hash' => hash('sha256', $url)));
    return '';
}

if (class_exists('SMF_BackgroundTask', false)) {
    class BSEC_Page_Task extends SMF_BackgroundTask {
        public function execute() {
            global $sourcedir, $modSettings, $context;
            require_once $sourcedir . '/BoredSkullEmbeddableComments.php';
            if ((int) ($modSettings['bsec_auto'] ?? 0) !== 2) return true;
            require_once $sourcedir . '/ScheduledTasks.php';
            loadEssentialThemeData();
            $context += array('utf8' => true);
            $url = (string) ($this->_details['url'] ?? '');
            $problem = BSEC_publish_page($url);
            if ($problem !== '') BSEC_queue_set($url, BSEC_FAILED, $problem);
            return true;
        }
    }
}
