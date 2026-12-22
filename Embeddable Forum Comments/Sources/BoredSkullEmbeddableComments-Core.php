<?php
/** Embeddable Forum Comments: addresses, links and comments. ISC licence. */
if (!defined('SMF')) die('No direct access');

const BSEC_PER_LOAD = 30;
const BSEC_MAX_TEXT = 5000;

function BSEC_rows($sql, $params = array()) {
    global $smcFunc;
    $request = $smcFunc['db_query']('', $sql, $params);
    $rows = array();
    while ($row = $smcFunc['db_fetch_assoc']($request)) $rows[] = $row;
    $smcFunc['db_free_result']($request);
    return $rows;
}
function BSEC_exec($sql, $params = array()) {
    global $smcFunc;
    $smcFunc['db_query']('', $sql, $params);
    return (int) $smcFunc['db_affected_rows']();
}
function BSEC_log($what) { log_error('Embeddable Forum Comments: ' . $what, 'general'); }
/** Stored text as it was typed: MySQL forums keep emoji as &#number;. */
function BSEC_plain($text) { return html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8'); }
/** Text as the database will hold it, to measure it. */
function BSEC_stored($text) {
    global $smcFunc;
    return isset($smcFunc['fix_utf8mb4']) ? $smcFunc['fix_utf8mb4']($text) : $text;
}

/* ------------------------------------------------------------- Addresses */

/** "https://example.com" or "http://localhost:3000", tidied, or an empty string if it isn't one. */
function BSEC_origin($origin) {
    if (!is_string($origin) || $origin === '' || strlen($origin) > 2048) return '';
    $p = parse_url(trim($origin));
    if (!is_array($p) || !isset($p['scheme'], $p['host']) || isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment']) || (($p['path'] ?? '/') !== '/')) return '';
    $scheme = strtolower($p['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') return '';
    $host = strtolower(rtrim($p['host'], '.'));
    // Browsers send names such as münchen.de in their ASCII form.
    if (preg_match('~[\x80-\xff]~', $host)) $host = function_exists('idn_to_ascii') ? (string) idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : '';
    if (!preg_match('/^(?=.{1,253}$)[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/D', $host) || strpos($host, '..') !== false) return '';
    $port = isset($p['port']) && $p['port'] !== ($scheme === 'https' ? 443 : 80) ? ':' . $p['port'] : '';
    return $scheme . '://' . $host . $port;
}
/** The origin of a full page address. */
function BSEC_page_origin($url) {
    if (!is_string($url) || strlen($url) > 4096) return '';
    $p = parse_url($url);
    if (!is_array($p) || empty($p['scheme']) || empty($p['host']) || isset($p['user']) || isset($p['pass'])) return '';
    return BSEC_origin($p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''));
}
function BSEC_domains() {
    global $modSettings;
    return array_values(array_unique(array_filter(array_map('BSEC_origin', preg_split('/[\r\n,]+/', (string) ($modSettings['bsec_domains'] ?? ''))))));
}
function BSEC_allowed_origin($origin) { return ($origin = BSEC_origin($origin)) !== '' && in_array($origin, BSEC_domains(), true); }
/**
 * One spelling for each page: small letters in the site name, accents encoded as browsers do,
 * no #part and (unless turned off) no tracking parameters. Empty if the site isn't allowed.
 */
function BSEC_normalize_url($url) {
    global $modSettings;
    if (!is_string($url)) return '';
    $url = preg_replace_callback('~[\x80-\xff]~', function ($m) { return rawurlencode($m[0]); }, preg_replace('~#.*$~s', '', trim($url)));
    $url = preg_replace_callback('~%[0-9a-f]{2}~i', function ($m) { return strtoupper($m[0]); }, $url);
    // The site name may hold accents too, and was encoded with the rest.
    $url = preg_replace_callback('~^([a-z]+://)([^/?]+)~i', function ($m) { return $m[1] . rawurldecode($m[2]); }, $url);
    if (strlen($url) > 1800 || preg_match('/[\x00-\x20\x7f]/', $url)) return '';
    $origin = BSEC_page_origin($url);
    if ($origin === '' || !in_array($origin, BSEC_domains(), true)) return '';
    $rest = preg_replace('~^[a-z]+://[^/?]+~i', '', $url);
    list($path, $query) = explode('?', $rest, 2) + array('', '');
    $pairs = $query === '' ? array() : explode('&', $query);
    if (!empty($modSettings['bsec_strip_tracking'])) $pairs = array_filter($pairs, function ($pair) {
        return $pair !== '' && !preg_match('/^(utm_[a-z0-9_]+|fbclid|gclid|dclid|msclkid|mc_cid|mc_eid|_ga|_gl|yclid|igshid)$/', strtolower(rawurldecode(explode('=', $pair, 2)[0])));
    });
    return $origin . ($path === '' ? '/' : $path) . ($pairs ? '?' . implode('&', $pairs) : '');
}
/**
 * Every spelling a page may have been linked under, best first: as it is, with or without the slash
 * at the end, with http or https, with or without www, and as versions before 1.2.0 stored it.
 */
function BSEC_candidates($url, $raw = '') {
    $main = BSEC_normalize_url($url);
    if ($main === '') return array();
    $origins = array($origin = BSEC_page_origin($main));
    $domains = BSEC_domains();
    foreach (array($origin, preg_replace('~^(https?://)(?:www\.)?~', '$1www.', $origin), preg_replace('~^(https?://)www\.~', '$1', $origin)) as $o)
        foreach (array($o, preg_replace('~^https?~', 'https', $o), preg_replace('~^https?~', 'http', $o)) as $variant)
            if (in_array($variant, $domains, true)) $origins[] = $variant;
    list($path, $query) = explode('?', substr($main, strlen($origin)), 2) + array('', null);
    $paths = array($path);
    if ($path !== '/') $paths[] = substr($path, -1) === '/' ? rtrim($path, '/') : $path . '/';
    $all = array();
    foreach (array_unique($origins) as $o) foreach ($paths as $p) $all[] = $o . $p . ($query === null ? '' : '?' . $query);
    // Until 1.2.0 accents were kept as they were typed, and until 1.1.0 so was everything else.
    foreach ($all as $candidate) if (strpos($candidate, '%') !== false) $all[] = preg_replace_callback('~(?:%[89A-F][0-9A-F])+~', function ($m) { return rawurldecode($m[0]); }, $candidate);
    if ($raw !== '') $all[] = preg_replace('/#.*$/s', '', $raw);
    return array_values(array_unique($all));
}

/* ----------------------------------------------------------------- Links */

/**
 * The topics linked to some pages, found with one query. Takes page => candidates and returns
 * page => row, leaving out pages without a topic. Whether guests may read it is in 'is_public'.
 */
function BSEC_find_pages($pages) {
    global $modSettings;
    $hashes = array();
    foreach ($pages as $candidates) foreach ($candidates as $c) $hashes[hash('sha256', $c)] = true;
    if (!$hashes) return array();
    $rows = array_column(BSEC_rows('
        SELECT p.id_page, p.url_sha256, p.page_url, p.page_title, p.id_topic, t.id_board, t.approved, t.id_redirect_topic, t.num_replies, t.id_first_msg, t.locked, b.redirect, b.member_groups, b.deny_member_groups
        FROM {db_prefix}bsec_pages AS p
            INNER JOIN {db_prefix}topics AS t ON (t.id_topic = p.id_topic)
            INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
        WHERE p.url_sha256 IN ({array_string:hashes})', array('hashes' => array_keys($hashes))), null, 'url_sha256');
    $found = array();
    foreach ($pages as $page => $candidates) foreach ($candidates as $c) if (isset($rows[$h = hash('sha256', $c)])) {
        $row = $rows[$h];
        $row['is_public'] = !empty($modSettings['allow_guestAccess']) && !empty($row['approved']) && empty($row['id_redirect_topic']) && BSEC_board_is_public($row);
        $found[$page] = $row;
        break;
    }
    return $found;
}
function BSEC_find_page($url, $raw = '') { return BSEC_find_pages(array(0 => BSEC_candidates($url, $raw)))[0] ?? null; }
/** Can guests read this board? Always asked about guests, whoever is logged in. */
function BSEC_board_is_public($board) {
    global $modSettings;
    if (!empty($modSettings['recycle_enable']) && (int) $board['id_board'] === (int) $modSettings['recycle_board']) return false;
    return (string) $board['redirect'] === '' && in_array('-1', explode(',', (string) $board['member_groups']), true) && !in_array('-1', explode(',', (string) $board['deny_member_groups']), true);
}
function BSEC_public_boards() {
    global $modSettings;
    if (empty($modSettings['allow_guestAccess'])) return array();
    $boards = BSEC_rows('SELECT b.id_board, b.name, b.redirect, b.member_groups, b.deny_member_groups, c.name AS cat_name FROM {db_prefix}boards AS b LEFT JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat) ORDER BY c.cat_order, b.board_order');
    return array_column(array_filter($boards, 'BSEC_board_is_public'), null, 'id_board');
}
/** Links a page to a topic. Returns an empty string, or the key of what is wrong. */
function BSEC_save_link($url, $title, $board, $topic, $id_page = 0) {
    global $smcFunc;
    $hash = hash('sha256', $url);
    if (BSEC_rows('SELECT id_page FROM {db_prefix}bsec_pages WHERE url_sha256 = {string:hash} AND id_page <> {int:id}', array('hash' => $hash, 'id' => $id_page))) return 'error_page_used';
    if (BSEC_rows('SELECT id_page FROM {db_prefix}bsec_pages WHERE id_topic = {int:topic} AND id_page <> {int:id}', array('topic' => $topic, 'id' => $id_page))) return 'error_topic_used';
    if ($id_page) BSEC_exec('UPDATE {db_prefix}bsec_pages SET page_url = {string:url}, url_sha256 = {string:hash}, page_title = {string:title} WHERE id_page = {int:id}', array('url' => $url, 'hash' => $hash, 'title' => $title, 'id' => $id_page));
    else $smcFunc['db_insert']('', '{db_prefix}bsec_pages', array('page_url' => 'string-1800', 'url_sha256' => 'string-64', 'page_title' => 'string', 'id_topic' => 'int', 'id_board' => 'int', 'created_at' => 'int'), array($url, $hash, $title, $topic, $board, time()), array('id_page'));
    BSEC_exec('DELETE FROM {db_prefix}bsec_queue WHERE url_sha256 = {string:hash}', array('hash' => $hash));
    return '';
}
function BSEC_remove_pages($pages) {
    if (!$pages) return;
    BSEC_exec('DELETE FROM {db_prefix}bsec_claims WHERE url_sha256 IN ({array_string:hashes})', array('hashes' => array_column($pages, 'url_sha256')));
    BSEC_exec('DELETE FROM {db_prefix}bsec_pages WHERE id_page IN ({array_int:ids})', array('ids' => array_map('intval', array_column($pages, 'id_page'))));
}
function BSEC_forget_topics($topics) {
    $topics = array_values(array_filter(array_map('intval', $topics)));
    if (!$topics) return;
    $pages = BSEC_rows('SELECT id_page, url_sha256, page_url FROM {db_prefix}bsec_pages WHERE id_topic IN ({array_int:topics})', array('topics' => $topics));
    BSEC_remove_pages($pages);
    // Somebody deleted it on purpose, so a visitor to the page mustn't bring it straight back.
    foreach ($pages as $p) BSEC_queue_set($p['page_url'], BSEC_STOPPED, 'deleted');
}
function BSEC_merge_topics($into, $deleted) {
    foreach (array_filter(array_map('intval', $deleted)) as $gone) {
        if ($gone === $into) continue;
        // A topic can only belong to one page. If both had one, the page of the topic that is left stays.
        if (BSEC_rows('SELECT id_page FROM {db_prefix}bsec_pages WHERE id_topic = {int:into}', array('into' => $into))) BSEC_remove_pages(BSEC_rows('SELECT id_page, url_sha256 FROM {db_prefix}bsec_pages WHERE id_topic = {int:gone}', array('gone' => $gone)));
        else BSEC_exec('UPDATE {db_prefix}bsec_pages SET id_topic = {int:into} WHERE id_topic = {int:gone}', array('into' => $into, 'gone' => $gone));
    }
}

/* ------------------------------------------------ Pages without a topic */

const BSEC_WAITING = 0;
const BSEC_FAILED = 1;
const BSEC_STOPPED = 2;

function BSEC_queue_set($url, $status, $note = '') {
    global $smcFunc;
    $smcFunc['db_insert']('replace', '{db_prefix}bsec_queue', array('url_sha256' => 'string-64', 'page_url' => 'string-1800', 'queued_at' => 'int', 'status' => 'int', 'note' => 'string-40'), array(hash('sha256', $url), $url, time(), $status, $note), array('url_sha256'));
}
/**
 * A visitor opened a page that has no topic yet. Depending on the setting, note it for the
 * administrator or let a background task make its topic. Anybody can ask, so there is a limit,
 * and the task looks at the real page before it does anything. Returns true if a topic is on its way.
 */
function BSEC_page_wanted($url) {
    global $modSettings, $smcFunc;
    $mode = (int) ($modSettings['bsec_auto'] ?? 0);
    if (!$mode) return false;
    $row = BSEC_rows('SELECT status, queued_at FROM {db_prefix}bsec_queue WHERE url_sha256 = {string:hash}', array('hash' => hash('sha256', $url)));
    $retry = $mode === 2 && $row && (int) $row[0]['status'] === BSEC_FAILED && $row[0]['queued_at'] < time() - 86400;
    if ($row && !$retry) return $mode === 2 && (int) $row[0]['status'] === BSEC_WAITING;
    $recent = BSEC_rows('SELECT COUNT(*) AS n FROM {db_prefix}bsec_queue WHERE queued_at > {int:hour} AND status < {int:stopped}', array('hour' => time() - 3600, 'stopped' => BSEC_STOPPED));
    $total = BSEC_rows('SELECT COUNT(*) AS n FROM {db_prefix}bsec_queue');
    if ((int) $recent[0]['n'] >= 30 || (int) $total[0]['n'] >= 500) return false;
    BSEC_queue_set($url, BSEC_WAITING);
    if ($mode !== 2) return false;
    $smcFunc['db_insert']('insert', '{db_prefix}background_tasks', array('task_file' => 'string-255', 'task_class' => 'string-255', 'task_data' => 'string', 'claimed_time' => 'int'),
        array('$sourcedir/BoredSkullEmbeddableComments-Publish.php', 'BSEC_Page_Task', json_encode(array('url' => $url)), 0), array('id_task'));
    return true;
}

/* -------------------------------------------------------------- Comments */

function BSEC_censored($escaped) {
    censorText($escaped, true);
    return $escaped;
}
/**
 * A stored message as very simple HTML: bold, italics, underline, strike, lists, quotes, code and links.
 * Pictures and videos become links, and everything else keeps only its words. The message is stored
 * escaped, and only the tags written here are added, so nothing a member typed can become HTML.
 */
function BSEC_html($body, $words, &$cut) {
    $simple = array('b' => 'strong', 'i' => 'em', 'u' => 'u', 's' => 's', 'list' => 'ul', 'li' => 'li', 'quote' => 'blockquote', 'code' => 'pre', 'tt' => 'code', 'sub' => 'sub', 'sup' => 'sup');
    $hidden = array('html', 'attach', 'email', 'php');
    $safe = function ($url) {
        $url = trim(html_entity_decode(strip_tags($url), ENT_QUOTES, 'UTF-8'));
        if (preg_match('~^www\.~i', $url)) $url = 'http://' . $url;
        return preg_match('~^https?://[^\s<>"\']+$~iD', $url) ? htmlspecialchars($url, ENT_QUOTES, 'UTF-8') : '';
    };
    $link = function ($url, $text) { return '<a href="' . $url . '" rel="nofollow ugc noopener" target="_blank">' . $text . '</a>'; };
    $body = preg_replace('~<br\s*/?>~i', "\n", $body);
    $body = str_replace('&nbsp;', ' ', strip_tags($body));
    $parts = preg_split('~(\[/?[a-z][^\]\n]*\])~i', $body, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    $out = ''; $open = array(); $left = BSEC_MAX_TEXT; $cut = false; $n = count($parts);
    $inner = function ($i, $tag) use ($parts, $n) {
        // The words up to the closing tag, and where that is.
        $text = '';
        for ($j = $i + 1; $j < $n; $j++) {
            if (preg_match('~^\[/' . $tag . '\]$~i', $parts[$j])) return array($text, $j);
            $text .= $parts[$j];
        }
        return array('', $i);
    };
    for ($i = 0; $i < $n && !$cut; $i++) {
        $part = $parts[$i];
        if (preg_match('~^\[(/?)([a-z][a-z0-9_]*)((?:[=\s][^\]]*)?)\]$~iD', $part, $m)) {
            $tag = strtolower($m[2]);
            $value = ltrim($m[3], '= ');
            if ($open && end($open) === 'code' && !($m[1] && $tag === 'code')) { $out .= $part; continue; }
            if (isset($simple[$tag])) {
                if (!$m[1]) {
                    $out .= '<' . $simple[$tag] . '>';
                    $open[] = $tag;
                    if ($tag === 'quote' && preg_match('~author=(.+?)(?: link=| date=|$)~', $m[3], $by)) $out .= '<cite>' . BSEC_censored(trim($by[1], '"')) . '</cite>';
                } elseif (in_array($tag, $open, true)) {
                    // Close whatever is still open inside it as well.
                    do { $last = array_pop($open); $out .= '</' . $simple[$last] . '>'; } while ($last !== $tag);
                }
                continue;
            }
            if ($m[1]) continue;
            if ($tag === 'url' || $tag === 'iurl') {
                list($text, $end) = $inner($i, $tag);
                $href = $safe($value !== '' ? trim(str_replace('&quot;', '', $value)) : $text);
                $text = trim(preg_replace('~\[[^\]]*\]~', '', $text));
                if ($end > $i) { $i = $end; $out .= $href !== '' ? $link($href, BSEC_censored($text !== '' ? $text : $href)) : BSEC_censored($text); $left -= mb_strlen($text, 'UTF-8'); }
            } elseif ($tag === 'img' || $tag === 'youtube') {
                list($text, $end) = $inner($i, $tag);
                $href = $tag === 'img' ? $safe($text) : (preg_match('~^[\w-]{6,20}$~D', trim($text)) ? 'https://www.youtube.com/watch?v=' . trim($text) : '');
                if ($end > $i) { $i = $end; if ($href !== '') $out .= $link($href, $words[$tag === 'img' ? 'picture' : 'video']); }
            } elseif (in_array($tag, $hidden, true)) {
                list(, $end) = $inner($i, $tag);
                $i = $end;
                if ($tag === 'attach') $out .= '<em>' . $words['attachment'] . '</em>';
            } elseif ($tag === 'hr') $out .= "\n";
            continue;
        }
        // Ordinary words. &amp; and the like count as one character.
        preg_match_all('~&(?:#[0-9]{1,7}|[a-z]+);|.~isu', $part, $chars);
        if (count($chars[0]) > $left) { $part = implode('', array_slice($chars[0], 0, $left)); $cut = true; }
        $left -= count($chars[0]);
        $part = BSEC_censored($part);
        if (!$open || end($open) !== 'code') $part = preg_replace_callback('~\bhttps?://[^\s<>\[\]"]+~iu', function ($u) use ($safe, $link) {
            // Leave a full stop, quotation mark or bracket after an address out of it.
            preg_match('~^(.*?)((?:&(?:quot|\#0?39|gt|lt);|[.,!?;:)])*)$~su', $u[0], $x);
            $href = $safe($x[1]);
            return $href === '' ? $u[0] : $link($href, $x[1]) . $x[2];
        }, $part);
        $out .= $part;
    }
    if ($cut) $out .= '…';
    while ($open) $out .= '</' . $simple[array_pop($open)] . '>';
    // Lines, without empty ones around blocks.
    $out = preg_replace('~\s*(</?(?:ul|li|blockquote|pre)>)\s*~', '$1', trim($out));
    return preg_replace('~\n{3,}~', "\n\n", $out);
}
/** The same comment as words only, for sites that show it themselves and for copies of the old script. */
function BSEC_text($html) {
    $html = preg_replace('~<blockquote>.*</blockquote>~s', '', $html);
    $html = preg_replace(array('~<li>~', '~</(?:li|pre|ul)>~'), array('- ', "\n"), $html);
    return trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
}
function BSEC_avatar($row) {
    global $modSettings;
    if (empty($modSettings['bsec_avatars']) || empty($row['id_member'])) return '';
    $avatar = set_avatar_data(array('filename' => $row['filename'], 'avatar' => $row['avatar'], 'email' => $row['email_address']))['href'] ?? '';
    return substr($avatar, -12) === '/default.png' ? '' : $avatar;
}
/** One lot of comments. $after is the last one the page already has, or 0 to begin. */
function BSEC_comments($page, $after, $newest, $limit, $words) {
    global $scripturl;
    // The board and topic are asked about again, in case the topic is moved at this very moment.
    $rows = BSEC_rows('
        SELECT m.id_msg, m.id_member, m.poster_name, m.body, m.poster_time, mem.real_name, mem.avatar, mem.email_address, a.filename
        FROM {db_prefix}messages AS m
            INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic AND t.approved = 1 AND t.id_board = {int:board})
            LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
            LEFT JOIN {db_prefix}attachments AS a ON (a.id_member = m.id_member AND a.id_member > 0)
        WHERE m.id_topic = {int:topic} AND m.approved = 1 AND m.id_msg > {int:first}' . ($after ? ' AND m.id_msg ' . ($newest ? '<' : '>') . ' {int:after}' : '') . '
        ORDER BY m.id_msg' . ($newest ? ' DESC' : '') . '
        LIMIT {int:limit}', array('topic' => (int) $page['id_topic'], 'board' => (int) $page['id_board'], 'first' => (int) $page['id_first_msg'], 'after' => $after, 'limit' => $limit + 1));
    $more = count($rows) > $limit;
    $comments = array();
    foreach (array_slice($rows, 0, $limit) as $row) {
        $html = BSEC_html($row['body'], $words, $cut);
        if (trim(strip_tags($html)) === '') $html = '<em>' . $words['nothing'] . '</em>';
        $comments[] = array(
            'id' => (int) $row['id_msg'],
            'author' => BSEC_plain(BSEC_censored((string) $row['real_name'] !== '' ? $row['real_name'] : $row['poster_name'])),
            'avatar' => BSEC_avatar($row),
            'url' => $scripturl . '?topic=' . (int) $page['id_topic'] . '.msg' . (int) $row['id_msg'] . '#msg' . (int) $row['id_msg'],
            'text' => BSEC_text($html),
            'html' => $html,
            'cut' => $cut,
            'posted_at' => gmdate('c', (int) $row['poster_time']),
        );
    }
    return array('comments' => $comments, 'next_after' => $comments ? end($comments)['id'] : $after, 'has_more' => $more);
}
function BSEC_json($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
