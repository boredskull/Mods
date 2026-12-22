<?php
/**
 * Embeddable Forum Comments: the comments for a page on another site, as JSON. Read only.
 *
 * Every visitor to every page with comments calls this, so it starts only the parts of SMF it needs,
 * the way SMF's own cron.php does: no session, no member, no theme. It never looks at cookies and
 * only ever shows what guests can read.
 */
define('SMF', 'BACKGROUND');
// SMF needs to know its own version. index.php has it near the top, so it is right after an update too.
define('SMF_VERSION', preg_match('~define\(\'SMF_VERSION\', \'([^\']+)\'\)~', (string) @file_get_contents(__DIR__ . '/index.php', false, null, 0, 4096), $version) ? $version[1] : '2.1');
define('SMF_FULL_VERSION', 'SMF ' . SMF_VERSION);
define('SMF_SOFTWARE_YEAR', date('Y'));
define('JQUERY_VERSION', '3.6.3');
define('POSTGRE_TITLE', 'PostgreSQL');
define('MYSQL_TITLE', 'MySQL');
define('SMF_USER_AGENT', 'SMF');
define('TIME_START', microtime(true));

global $maintenance, $mbname, $language, $boardurl, $boarddir, $sourcedir, $webmaster_email, $cachedir, $scripturl;
global $db_server, $db_name, $db_user, $db_prefix, $db_persist, $db_error_send, $db_last_error, $db_connection, $db_passwd, $db_type, $db_character_set;
global $modSettings, $context, $user_info, $txt, $smcFunc, $ssi_db_user, $settings, $sc;

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');
require_once __DIR__ . '/Settings.php';
if (empty($sourcedir) || !is_dir($sourcedir)) $sourcedir = __DIR__ . '/Sources';
if (empty($cachedir) || !is_dir($cachedir)) $cachedir = __DIR__ . '/cache';
foreach (array('Errors', 'Load', 'Security', 'Subs', 'BoredSkullEmbeddableComments-Core') as $file) require_once $sourcedir . '/' . $file . '.php';
if (PHP_VERSION_ID >= 80000 && is_file($sourcedir . '/Subs-Compat.php')) require_once $sourcedir . '/Subs-Compat.php';
if (!empty($maintenance)) BSEC_json(array('error' => 'The forum is closed for maintenance'), 503);

$smcFunc = array();
$scripturl = $boardurl . '/index.php';
$context = array('utf8' => true, 'character_set' => 'UTF-8');
$user_info = array('id' => 0, 'name' => '', 'email' => '', 'ip' => '', 'is_guest' => true, 'is_admin' => false, 'groups' => array(-1), 'permissions' => array(), 'possibly_robot' => false, 'language' => $language, 'time_offset' => 0);
loadDatabase();
reloadSettings();

$get = function ($key) { return isset($_GET[$key]) && is_string($_GET[$key]) ? $_GET[$key] : ''; };

// Which site is asking? Only listed ones may, and only about their own pages.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$is_cross = $origin !== '';
if (!$is_cross && !empty($_SERVER['HTTP_REFERER'])) $origin = BSEC_page_origin($_SERVER['HTTP_REFERER']);
// A page on the forum's own site sends neither with some privacy settings.
if (!$is_cross && $origin === '' && BSEC_page_origin($get('url')) === BSEC_page_origin($boardurl)) $origin = BSEC_page_origin($boardurl);
header('Vary: Origin');
if (!BSEC_allowed_origin($origin)) BSEC_json(array('error' => 'Origin not allowed'), 403);
if ($is_cross) header('Access-Control-Allow-Origin: ' . $_SERVER['HTTP_ORIGIN']);
header('Access-Control-Allow-Methods: GET');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') BSEC_json(array('error' => 'Method not allowed'), 405);

$origin = BSEC_origin($origin);
$own = function ($url) use ($origin) { return BSEC_page_origin(BSEC_normalize_url($url)) === $origin; };

// Only the number of comments, for up to 50 pages at once.
if (isset($_GET['count'])) {
    $pages = array();
    foreach (array_slice(array_filter((array) $_GET['count'], 'is_string'), 0, 50) as $url) if ($own($url)) $pages[$url] = BSEC_candidates($url, $url);
    $counts = array();
    foreach (BSEC_find_pages($pages) as $url => $page) if ($page['is_public']) $counts[$url] = (int) $page['num_replies'];
    BSEC_json(array('counts' => (object) $counts));
}

$url = $get('url');
if (!$own($url)) BSEC_json(array('error' => 'Page is not allowed'), 400);
// The script also sends the address in the browser if the page says its real one is different.
$alt = $get('alt');
$candidates = array_merge(BSEC_candidates($url, $url), $alt !== '' && $own($alt) ? BSEC_candidates($alt, $alt) : array());
$page = BSEC_find_pages(array($candidates))[0] ?? null;

// Wording in the forum's language.
$theme = BSEC_rows('SELECT variable, value FROM {db_prefix}themes WHERE id_theme = 1 AND id_member = 0 AND variable IN ({array_string:names})', array('names' => array('theme_dir', 'theme_url')));
$settings = array_column($theme, 'value', 'variable');
$settings += array('theme_dir' => $boarddir . '/Themes/default');
$settings['default_theme_dir'] = $settings['theme_dir'];
$settings['template_dirs'] = array($settings['theme_dir']);
loadLanguage('index+BoredSkullEmbeddableComments', $language, false);
$labels = array();
foreach (array('region', 'heading', 'join', 'more', 'empty', 'end', 'unavailable', 'count', 'count_one', 'view', 'loading', 'retry', 'preparing', 'rest', 'closed') as $key) $labels[$key] = $txt['bsec_embed_' . $key] ?? '';

if (!$page) {
    $soon = !empty($modSettings['allow_guestAccess']) && BSEC_page_wanted(BSEC_normalize_url($url));
    BSEC_json(array('error' => 'No public discussion linked to this page', 'preparing' => $soon, 'labels' => $labels), 404);
}
if (!$page['is_public']) BSEC_json(array('error' => 'No public discussion linked to this page', 'labels' => $labels), 404);

$words = array();
foreach (array('picture', 'video', 'attachment', 'nothing') as $key) $words[$key] = htmlspecialchars($txt['bsec_word_' . $key], ENT_QUOTES, 'UTF-8');
$after = ctype_digit($get('after')) ? min(2147483647, (int) $get('after')) : 0;
$limit = ctype_digit($get('limit')) ? max(1, min(BSEC_PER_LOAD, (int) $get('limit'))) : BSEC_PER_LOAD;
// The embed script only needs the HTML. Anything else gets the plain words as well.
$result = BSEC_comments($page, $after, $get('order') === 'newest', $limit, $words);
if ($get('format') === 'html') foreach ($result['comments'] as &$comment) unset($comment['text']);
unset($comment);
BSEC_json($result + array(
    'title' => BSEC_plain(BSEC_censored($page['page_title'])),
    'topic_url' => $scripturl . '?topic=' . (int) $page['id_topic'] . '.0',
    'total' => (int) $page['num_replies'],
    'locked' => !empty($page['locked']),
    'labels' => $labels,
));
