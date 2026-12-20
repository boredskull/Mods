<?php
/**
 * Package Manager Enhancements 1.1.0
 * ISC License. SMF 2.1.x.
 * The dashboard: what's installed, what's been downloaded, and SMF's own history.
 * This mod NEVER installs, upgrades, removes, or executes package content.
 */
if (!defined('SMF')) {
    die('No direct access');
}

/**
 * What was found in each archive last time. Opening them all is slow, and they rarely change, so
 * it's kept in SMF's cache folder. Only names, versions and descriptions, never what's installed.
 */
function bspm_known_archives()
{
    global $cachedir;
    $data = @file_get_contents($cachedir . '/bspm_packages.php');
    if (!is_string($data) || strpos($data, "\n") === false) return array();
    $known = json_decode(substr($data, strpos($data, "\n") + 1), true);
    return is_array($known) ? $known : array();
}

/** The first line keeps the file from being read over the web. Without a writable folder, archives are read each time. */
function bspm_remember_archives($known)
{
    global $cachedir;
    if (empty($cachedir) || !@is_writable($cachedir)) return;
    $file = $cachedir . '/bspm_packages.php';
    $data = json_encode($known, JSON_INVALID_UTF8_SUBSTITUTE);
    $temp = $file . '.' . mt_rand() . '.tmp';
    if ($data !== false && @file_put_contents($temp, "<?php die; ?>\n" . str_replace('<?', '\\u003C?', $data)) && !@rename($temp, $file)) @unlink($temp);
}

/** Details of one archive, opened only when it's new or has changed. */
function bspm_archive_info($packagesdir, $filename, $known, &$seen)
{
    $path = $packagesdir . '/' . $filename;
    $stat = @stat(is_dir($path) ? $path . '/package-info.xml' : $path);
    if (!$stat) return false;
    $key = $stat['mtime'] . '-' . $stat['ctime'] . '-' . $stat['size'];
    if (isset($known[$filename]['key']) && $known[$filename]['key'] === $key) $info = $known[$filename]['info'];
    else {
        $info = getPackageInfo($filename);
        $info = is_array($info) ? array_intersect_key($info, array_flip(array('id', 'name', 'version', 'type', 'description', 'author'))) : false;
    }
    $seen[$filename] = array('key' => $key, 'info' => $info);
    return $info;
}

function bspm_plain($text)
{
    return html_entity_decode(html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
}

function bspm_collect_packages()
{
    global $sourcedir, $packagesdir, $txt;
    require_once($sourcedir . '/Subs-Package.php');
    $installed = loadInstalledPackages();
    $by_id = array();
    $entries = array();
    foreach ($installed as $pkg) {
        // SMF's list escapes ids once, and names and versions twice.
        $id = isset($pkg['package_id']) ? html_entity_decode((string) $pkg['package_id'], ENT_QUOTES, 'UTF-8') : '';
        if ($id === '') continue;
        $by_id[$id] = $pkg;
        $entries[$id] = array(
            'id' => $id,
            'name' => bspm_plain($pkg['name']),
            'installed' => bspm_plain($pkg['version']),
            'available' => '',
            'filename' => '',
            'type' => 'modification',
            'status' => 'installed',
            'date' => (int) $pkg['time_installed'],
            'notes' => array(),
            'dependencies' => array(),
            'description' => '',
            'author' => '',
        );
    }

    $dir = @opendir($packagesdir);
    $candidates = array();
    if ($dir !== false) {
        while (($filename = readdir($dir)) !== false) {
            if ($filename === '.' || $filename === '..' || $filename === 'temp') continue;
            if (!is_file($packagesdir . '/' . $filename) && !(is_dir($packagesdir . '/' . $filename) && is_file($packagesdir . '/' . $filename . '/package-info.xml'))) continue;
            if (!is_dir($packagesdir . '/' . $filename) && !preg_match('~\.(?:zip|tgz|tar\.gz)$~i', $filename)) continue;
            $candidates[] = $filename;
        }
        closedir($dir);
    }
    // Stable alphabetical selection; only metadata is cached, never installation state.
    usort($candidates, function ($a, $b) { return strcasecmp($a, $b) ?: strcmp($a, $b); });
    $count = count($candidates);
    $known = bspm_known_archives();
    $seen = array();
    foreach (array_slice($candidates, 0, 250) as $filename) {
        $info = bspm_archive_info($packagesdir, $filename, $known, $seen);
        if (!is_array($info) || empty($info['id']) || !isset($info['version'])) continue;
        $id = html_entity_decode((string) $info['id'], ENT_QUOTES, 'UTF-8');
        $version = html_entity_decode((string) $info['version'], ENT_QUOTES, 'UTF-8');
        if (!isset($entries[$id])) {
            $entries[$id] = array('id' => $id, 'name' => '', 'installed' => '', 'available' => '', 'filename' => '', 'type' => '', 'status' => 'available', 'date' => 0, 'notes' => array(), 'dependencies' => array(), 'description' => '', 'author' => '');
        }
        if ($entries[$id]['available'] !== '' && version_compare($version, $entries[$id]['available'], '<=')) continue;
        $entries[$id]['name'] = html_entity_decode((string) ($info['name'] ?? $id), ENT_QUOTES, 'UTF-8');
        $entries[$id]['available'] = $version;
        $entries[$id]['filename'] = $filename;
        $entries[$id]['type'] = html_entity_decode((string) ($info['type'] ?? 'modification'), ENT_QUOTES, 'UTF-8');
        $entries[$id]['description'] = trim(strip_tags(html_entity_decode((string) ($info['description'] ?? ''), ENT_QUOTES, 'UTF-8')));
        if (isset($info['author'])) {
            $entries[$id]['author'] = trim(strip_tags(html_entity_decode((string) (is_array($info['author']) ? ($info['author']['name'] ?? '') : $info['author']), ENT_QUOTES, 'UTF-8')));
        }
        if ($entries[$id]['installed'] !== '') {
            $entries[$id]['status'] = version_compare($version, $entries[$id]['installed'], '>') ? 'update' : 'installed';
        }
    }

    if ($seen != $known) bspm_remember_archives($seen);

    foreach ($entries as &$entry) {
        // Supply hooks with package metadata, but never trust its output as HTML.
        call_integration_hook('integrate_bspm_package_metadata', array(&$entry));
    }
    unset($entry);
    // Optional explicit dependencies declared by ecosystem extensions, not guessed from file references.
    foreach ($entries as &$entry) {
        if (empty($entry['dependencies']) || !is_array($entry['dependencies'])) continue;
        foreach ($entry['dependencies'] as $dependency) {
            if (!is_string($dependency) || trim($dependency) === '') continue;
            if (!isset($by_id[$dependency])) $entry['notes'][] = sprintf($txt['bspm_dependency_missing'], $dependency);
        }
    }
    unset($entry);
    uasort($entries, function($a, $b) { return strcasecmp((string) $a['name'], (string) $b['name']); });
    return array($entries, $count > 250);
}

function bspm_show_dashboard()
{
    global $context, $txt, $smcFunc;
    isAllowedTo('admin_forum');
    loadLanguage('BsPackageManager');
    loadTemplate('BsPackageManager', 'admin');
    $context['sub_template'] = 'bspm_dashboard';
    $context['page_title'] = $txt['bspm_dashboard'];
    list($context['bspm_packages'], $context['bspm_truncated']) = bspm_collect_packages();

    // Read-only history: this is SMF's canonical installation log.
    $context['bspm_history'] = array();
    $request = $smcFunc['db_query']('', '
        SELECT id_install, name, package_id, version, filename, time_installed,
            time_removed, member_installed, member_removed, install_state
        FROM {db_prefix}log_packages
        ORDER BY CASE WHEN install_state = 0 AND time_removed > 0 THEN time_removed ELSE time_installed END DESC, id_install DESC
        LIMIT 100', array());
    while ($row = $smcFunc['db_fetch_assoc']($request)) {
        $context['bspm_history'][] = $row;
    }
    $smcFunc['db_free_result']($request);

    $context['bspm_cards'] = array();
    call_integration_hook('integrate_bspm_dashboard_cards', array(&$context['bspm_cards']));
}
