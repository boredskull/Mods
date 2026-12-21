<?php
/**
 * GitHub Integration 1.2.0 for SMF 2.1.x
 * Copyright (c) 2026 BoredSkull - ISC license
 */
if (!defined('SMF'))
    die('No direct access.');

require_once(__DIR__ . '/GitHubBoardFeed.php');

function bsgi_lang()
{
    global $settings, $txt;
    loadLanguage('GitHubIntegration');
    // A custom theme can supply an older language file. Keep its translations
    // and fill missing labels from the installed default-theme file.
    if (!isset($txt['bsgi_board']) && !empty($settings['default_theme_dir']))
    {
        $path = $settings['default_theme_dir'] . '/languages/GitHubIntegration.english.php';
        if (is_file($path))
        {
            $defaults = static function ($file) {
                $txt = array();
                require $file;
                return $txt;
            };
            $txt += $defaults($path);
        }
    }
}

function bsgi_modifications(&$subActions)
{
    global $context, $txt;
    bsgi_lang();
    $subActions['bsgi'] = 'bsgi_admin';
    $context[$context['admin_menu_name']]['tab_data']['tabs']['bsgi'] = array('label' => $txt['bsgi_title'], 'description' => $txt['bsgi_desc']);
}

function bsgi_admin_areas(&$areas)
{
    global $txt;
    bsgi_lang();
    if (isset($areas['config']['areas']['modsettings']))
        $areas['config']['areas']['modsettings']['subsections']['bsgi'] = array($txt['bsgi_title']);
}

define('BSGI_VERSION', '1.2.0');

function bsgi_credits()
{
    global $context, $txt;
    bsgi_lang();
    $context['credits_modifications'][] = sprintf($txt['bsgi_credits'], BSGI_VERSION);
}

// Scheduled Tasks admin page: load the task name and description.
function bsgi_scheduled_tasks_lang(&$subActions)
{
    bsgi_lang();
}

// Independent, domain-separated equivalent of AI Assistant's AES-GCM storage.
function bsgi_crypto_key()
{
    global $auth_secret, $image_proxy_secret, $db_name, $db_passwd;
    $secret = !empty($auth_secret) ? $auth_secret : (!empty($image_proxy_secret) ? $image_proxy_secret : $db_name . '|' . $db_passwd);
    return hash('sha256', 'bsgi|' . $secret, true);
}
function bsgi_encrypt($plain)
{
    if ($plain === '') return '';
    if (!function_exists('openssl_encrypt')) throw new RuntimeException('OpenSSL unavailable');
    $iv = random_bytes(12); $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', bsgi_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false || strlen($tag) !== 16) throw new RuntimeException('Encryption failed');
    return 'g1:' . base64_encode($iv . $tag . $cipher);
}
function bsgi_secret()
{
    global $modSettings;
    $value = (string) ($modSettings['bsgi_secret_encrypted'] ?? '');
    if (strpos($value, 'g1:') !== 0 || !function_exists('openssl_decrypt')) return '';
    $raw = base64_decode(substr($value, 3), true);
    if ($raw === false || strlen($raw) < 29) return '';
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', bsgi_crypto_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? '' : $plain;
}

function bsgi_actions(&$actionArray)
{
    $actionArray['github'] = array('GitHubIntegration.php', 'bsgi_public');
    $actionArray['githubhook'] = array('GitHubIntegration.php', 'bsgi_webhook');
}

function bsgi_repository_panel()
{
    global $context, $modSettings;

    global $board;
    if (!empty($modSettings['bsgi_board']) && (int) $board !== (int) $modSettings['bsgi_board'])
        return;
    if (empty($modSettings['bsgi_enabled']) || isset($_REQUEST['xml']) || empty($context['template_layers']))
        return;

    $repos = bsgi_repos();
    if (!$repos || in_array('bsgi_panel', $context['template_layers'], true))
        return;

    bsgi_lang();
    loadTemplate('GitHubIntegration');
    $context['bsgi_panel_repos'] = $repos;
    $context['template_layers'][] = 'bsgi_panel';
}

function bsgi_repos()
{
    global $modSettings;
    $value = json_decode(isset($modSettings['bsgi_repos']) ? $modSettings['bsgi_repos'] : '[]', true);
    if (!is_array($value))
        return array();
    return array_slice(array_values(array_filter($value, 'bsgi_repo_valid')), 0, 30);
}

function bsgi_escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function bsgi_repo_valid($value)
{
    return is_string($value) && preg_match('~^[A-Za-z0-9_.-]{1,100}/[A-Za-z0-9_.-]{1,100}$~D', $value) && strpos($value, '..') === false;
}

function bsgi_admin()
{
    global $context, $txt, $scripturl, $modSettings;
    isAllowedTo('admin_forum');
    bsgi_lang();
    $context['page_title'] = $txt['bsgi_title'];
    $context['sub_template'] = 'bsgi_admin';
    $context['bsgi_repos'] = bsgi_repos();
    $context['bsgi_notice'] = '';
    $context['bsgi_webhook_url'] = $scripturl . '?action=githubhook';
    if (isset($_POST['bsgi_save']))
    {
        checkSession('post');
        validateToken('bsgi-save');
        $raw = isset($_POST['bsgi_repos']) && is_string($_POST['bsgi_repos']) ? $_POST['bsgi_repos'] : '';
        if (strlen($raw) > 12000)
            fatal_error($txt['bsgi_too_many'], false);
        $repos = preg_split('/\r\n|\r|\n/', $raw);
        $clean = array();
        foreach ($repos as $repo)
        {
            $repo = trim($repo);
            if ($repo === '')
                continue;
            if (preg_match('~^https://github\.com/([^/]+/[^/]+?)(?:\.git)?/?$~iD', $repo, $match))
                $repo = $match[1];
            if (!bsgi_repo_valid($repo))
                fatal_error($txt['bsgi_invalid_repo'] . ': ' . bsgi_escape($repo), false);
            $clean[strtolower($repo)] = $repo;
        }
        if (count($clean) > 30)
            fatal_error($txt['bsgi_too_many'], false);
        $secret = isset($_POST['bsgi_secret']) && is_string($_POST['bsgi_secret']) ? trim($_POST['bsgi_secret']) : '';
        $stored = (string) ($modSettings['bsgi_secret_encrypted'] ?? '');
        if (!empty($_POST['bsgi_clear_secret']))
            $stored = '';
        elseif ($secret !== '')
        {
            if (strlen($secret) < 24 || strlen($secret) > 200)
                fatal_error($txt['bsgi_invalid_secret'], false);
            try { $stored = bsgi_encrypt($secret); }
            catch (Throwable $e) { fatal_error($txt['bsgi_crypto_error'], false); }
        }
        $selected = (int) ($_POST['bsgi_board'] ?? 0);
        if ($selected && !bsgi_feed_boards($selected))
            fatal_error($txt['bsgi_invalid_board'], false);
        updateSettings(array(
            'bsgi_board' => $selected,
            'bsgi_repos' => json_encode(array_values($clean)),
            'bsgi_secret' => null,
            'bsgi_secret_encrypted' => $stored,
            'bsgi_enabled' => !empty($_POST['bsgi_enabled']) ? '1' : '0',
            'bsgi_show_issues' => !empty($_POST['bsgi_show_issues']) ? '1' : '0',
            'bsgi_show_prs' => !empty($_POST['bsgi_show_prs']) ? '1' : '0',
        ));
        redirectexit('action=admin;area=modsettings;sa=bsgi;saved');
    }
    if (isset($_GET['saved']))
        $context['bsgi_notice'] = $txt['bsgi_saved'];
    $context['bsgi_boards'] = bsgi_feed_boards();
    createToken('bsgi-save');
    loadTemplate('GitHubIntegration');
}

function bsgi_http($url)
{
    // Only fixed HTTPS API URLs, no credentials, no redirects.
    if (!preg_match('~^https://api\.github\.com/(?:repos/[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+/(?:releases/latest|pulls\?state=open&per_page=8)|search/issues\?q=[A-Za-z0-9%_.-]+&per_page=30&sort=updated&order=desc)$~D', $url))
        return array(0, null);
    $headers = array('Accept: application/vnd.github+json', 'User-Agent: BoredSkull-SMF-GitHubIntegration/' . BSGI_VERSION, 'X-GitHub-Api-Version: 2022-11-28');
    $body = ''; $status = 0;
    if (function_exists('curl_init'))
    {
        $handle = curl_init($url);
        if ($handle === false) return array(0, null);
        curl_setopt_array($handle, array(CURLOPT_HTTPHEADER => $headers, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_MAXREDIRS => 0, CURLOPT_WRITEFUNCTION => function($h, $chunk) use (&$body) {
            if (strlen($body) + strlen($chunk) > 1000000) return 0;
            $body .= $chunk; return strlen($chunk);
        }));
        $ok = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        // curl_close() does nothing since PHP 8.0 and is deprecated in 8.5.
        if (PHP_VERSION_ID < 80000)
            curl_close($handle);
        unset($handle);
        if ($ok === false) return array($status === 403 || $status === 429 ? $status : 0, null);
    }
    else
    {
        $ctx = stream_context_create(array('http' => array('method' => 'GET', 'timeout' => 8, 'ignore_errors' => true, 'follow_location' => 0, 'header' => implode("\r\n", $headers))));
        $body = @file_get_contents($url, false, $ctx, 0, 1000001);
        if (isset($http_response_header[0]) && preg_match('~^HTTP/\S+\s+(\d{3})(?:\s|$)~', $http_response_header[0], $m)) $status = (int) $m[1];
    }
    if ($status !== 200 || !is_string($body) || strlen($body) > 1000000) return array($status, null);
    $data = json_decode($body, true);
    return array($status, is_array($data) ? $data : null);
}
function bsgi_array_is_list($value)
{
    return is_array($value) && ($value === array() || array_keys($value) === range(0, count($value) - 1));
}
function bsgi_allowed_repo($repo)
{
    if (!bsgi_repo_valid($repo)) return false;
    foreach (bsgi_repos() as $listed) if (strcasecmp($repo, $listed) === 0) return true;
    return false;
}
function bsgi_resources()
{
    global $modSettings;
    $resources = array('release');
    if (!empty($modSettings['bsgi_show_issues'])) $resources[] = 'issues';
    if (!empty($modSettings['bsgi_show_prs'])) $resources[] = 'prs';
    return $resources;
}
function bsgi_key($repo, $resource) { return sha1(strtolower($repo) . ':' . $resource); }
// Read-only public/consumer API. Even legacy force=true cannot trigger network traffic.
// Snapshot rows read ahead for one page (see bsgi_prefetch), keyed by snapshot key.
function &bsgi_snapshot_cache()
{
    static $cache = array();
    return $cache;
}
// Load every enabled resource of a repository in one query.
function bsgi_prefetch($repo)
{
    global $smcFunc;
    if (!bsgi_allowed_repo($repo)) return;
    $cache = &bsgi_snapshot_cache();
    $keys = array();
    foreach (bsgi_resources() as $resource)
    {
        $keys[] = bsgi_key($repo, $resource);
        $cache[bsgi_key($repo, $resource)] = false;
    }
    $q = $smcFunc['db_query']('', 'SELECT snapshot_key, payload, status, attempted FROM {db_prefix}bsgi_snapshots WHERE snapshot_key IN ({array_string:k})', array('k'=>$keys));
    while ($row = $smcFunc['db_fetch_assoc']($q))
        $cache[$row['snapshot_key']] = $row;
    $smcFunc['db_free_result']($q);
}
function bsgi_fetch($repo, $resource, $force = false, &$reason = null)
{
    global $smcFunc;
    if (!bsgi_allowed_repo($repo) || !in_array($resource, bsgi_resources(), true)) return null;
    $cache = &bsgi_snapshot_cache();
    $key = bsgi_key($repo,$resource);
    if (array_key_exists($key, $cache))
        $row = $cache[$key];
    else
    {
        $q = $smcFunc['db_query']('', 'SELECT payload, status, attempted FROM {db_prefix}bsgi_snapshots WHERE snapshot_key = {string:k}', array('k'=>$key));
        $row = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    }
    $reason = 'bsgi_pending';
    if (!$row) return null;
    if ((int)$row['attempted'] < time()-21600)
    {
        $reason = 'bsgi_stale';
        return null;
    }
    $reason = 'bsgi_unavailable';
    if ($row['status'] === 'no_release') return array('_no_release'=>true);
    if ($row['status'] === 'error')
    {
        $details = json_decode($row['payload'], true);
        if (isset($details['http']))
        {
            $code = (int) $details['http'];
            if ($code === 0) $reason = 'bsgi_transport';
            elseif ($code === 200) $reason = 'bsgi_invalid_response';
            else $reason = $code;
        }
        return null;
    }
    if ($row['status'] !== 'ok') return null;
    $data = json_decode($row['payload'], true);
    return is_array($data) ? $data : null;
}
function bsgi_resource_url($repo, $resource)
{
    $safe = implode('/', array_map('rawurlencode', explode('/', $repo)));
    if ($resource === 'issues') return 'https://api.github.com/search/issues?q=' . rawurlencode('repo:' . $repo . ' is:issue is:open') . '&per_page=30&sort=updated&order=desc';
    return 'https://api.github.com/repos/' . $safe . '/' . ($resource === 'release' ? 'releases/latest' : 'pulls?state=open&per_page=8');
}
function bsgi_normalise($resource, $status, $data)
{
    if ($resource === 'release' && $status === 404) return array('no_release', array());
    if ($status !== 200 || !is_array($data)) return array('error', array());
    if ($resource === 'issues') $data = $data['items'] ?? null;
    if ($resource !== 'release')
    {
        if (!bsgi_array_is_list($data)) return array('error', array());
        if ($resource === 'issues') $data = array_values(array_filter($data, function($item) { return is_array($item) && !isset($item['pull_request']); }));
        $data = array_slice($data, 0, $resource === 'issues' ? 30 : 8);
        // Keep only public-display fields; do not persist issue/PR bodies or user data.
        $data = array_values(array_map(function($item) { return array_intersect_key((array)$item, array_flip(array('number','title','html_url'))); }, $data));
    }
    else
    {
        if (empty($data['tag_name']) || !is_string($data['tag_name'])) return array('error', array());
        $data = array_intersect_key($data, array_flip(array('tag_name','name','html_url','assets')));
        $data['assets'] = array_values(array_map(function($item) { return array_intersect_key((array)$item, array_flip(array('name','browser_download_url'))); }, array_slice(is_array($data['assets'] ?? null) ? $data['assets'] : array(),0,15)));
    }
    return array('ok', $data);
}
// SMF scheduled task only. Durable gate prevents repeated or concurrent task calls from bypassing budget.
function bsgi_scheduled_task()
{
    global $smcFunc, $modSettings;
    $now = time();
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsgi_deliveries WHERE touched < {int:cutoff}', array('cutoff'=>$now-604800));
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsgi_snapshots WHERE attempted < {int:cutoff}', array('cutoff'=>$now-604800));
    if (empty($modSettings['bsgi_enabled']) || !bsgi_repos()) return true;
    $smcFunc['db_insert']('ignore', '{db_prefix}bsgi_gate', array('id_gate'=>'int', 'next_run'=>'int'), array(1, 0), array('id_gate'));
    $smcFunc['db_query']('', 'UPDATE {db_prefix}bsgi_gate SET next_run = {int:next} WHERE id_gate = 1 AND next_run <= {int:now}', array('next'=>$now+600,'now'=>$now));
    if ((int)$smcFunc['db_affected_rows']() !== 1) return true;
    $jobs = array();
    foreach (bsgi_repos() as $repo) foreach (bsgi_resources() as $resource) $jobs[bsgi_key($repo,$resource)] = array($repo,$resource,0,0);
    $seed_before = (int) ($modSettings['bsgi_feed_seed_before'] ?? 0);
    if (!$jobs) return true;
    $q = $smcFunc['db_query']('', 'SELECT snapshot_key, attempted, next_try FROM {db_prefix}bsgi_snapshots', array());
    while ($r = $smcFunc['db_fetch_assoc']($q)) if (isset($jobs[$r['snapshot_key']])) { $jobs[$r['snapshot_key']][2]=(int)$r['attempted']; $jobs[$r['snapshot_key']][3]=(int)$r['next_try']; }
    $smcFunc['db_free_result']($q);
    uasort($jobs,function($a,$b) { return $a[2]<=>$b[2]; });
    $count=0;
    foreach ($jobs as $key=>$job)
    {
        if ($job[3]>$now) continue;
        if ($count++ >= 4) break;
        list($repo,$resource)=$job;
        list($http,$data)=bsgi_http(bsgi_resource_url($repo,$resource));
        list($status,$payload)=bsgi_normalise($resource,$http,$data);
        if ($status === 'error')
            $payload = array('http' => $http);
        $smcFunc['db_insert']('replace','{db_prefix}bsgi_snapshots',array('snapshot_key'=>'string','payload'=>'string','status'=>'string','attempted'=>'int','next_try'=>'int'),array($key,json_encode($payload),$status,time(),time()+($status==='error'?90:900)),array('snapshot_key'));
        if ($status === 'ok' && !empty($modSettings['bsgi_board']))
        {
            $items = $resource === 'release' ? array($data) : ($resource === 'issues' ? array_slice($data['items'], 0, 30) : array_slice($data, 0, 8));
            // First refresh after upgrading from 1.1.0/1.1.1 TEST: record items already
            // published under the old revision format without posting them again.
            $seed = $job[2] > 0 && $job[2] < $seed_before;
            try { bsgi_feed_items($repo, $resource, $items, $seed); }
            catch (Throwable $e) { log_error($e->getMessage() . ' (' . $repo . ')', 'general'); }
        }
        if ($http===403 || $http===429)
        {
            $smcFunc['db_query']('', 'UPDATE {db_prefix}bsgi_gate SET next_run = {int:next} WHERE id_gate = 1',array('next'=>time()+3600));
            break;
        }
    }
    return true;
}

function bsgi_public()
{
    global $context, $modSettings, $txt, $scripturl;
    bsgi_lang();
    if (empty($modSettings['bsgi_enabled']))
        fatal_lang_error('no_access', false);
    $repos = bsgi_repos();
    $requested = isset($_GET['repo']) && is_string($_GET['repo']) ? $_GET['repo'] : '';
    $chosen = '';
    foreach ($repos as $repo)
        if ($requested === $repo || ($requested === '' && $chosen === ''))
            $chosen = $repo;
    if ($chosen === '')
        fatal_lang_error('no_access', false);
    $context['bsgi_feed_board'] = empty($modSettings['bsgi_board']) ? array() : bsgi_feed_boards((int) $modSettings['bsgi_board']);
    $context['bsgi_repo'] = $chosen;
    $context['bsgi_all_repos'] = $repos;
    bsgi_prefetch($chosen);
    $context['bsgi_release'] = bsgi_fetch($chosen, 'release', false, $context['bsgi_reason']['bsgi_release']);
    $context['bsgi_issues'] = !empty($modSettings['bsgi_show_issues']) ? bsgi_fetch($chosen, 'issues', false, $context['bsgi_reason']['bsgi_issues']) : null;
    $context['bsgi_prs'] = !empty($modSettings['bsgi_show_prs']) ? bsgi_fetch($chosen, 'prs', false, $context['bsgi_reason']['bsgi_prs']) : null;
    $context['page_title'] = $txt['bsgi_title'] . ' - ' . $chosen;
    $context['sub_template'] = 'bsgi_public';
    loadTemplate('GitHubIntegration');
}

function bsgi_webhook()
{
    global $modSettings, $smcFunc, $txt;
    bsgi_lang();
    // There is deliberately no unauthenticated ability to create topics or execute commands.
    if ($_SERVER['REQUEST_METHOD'] !== 'POST')
    {
        http_response_code(405);
        exit;
    }
    $secret = bsgi_secret();
    $signature = isset($_SERVER['HTTP_X_HUB_SIGNATURE_256']) ? $_SERVER['HTTP_X_HUB_SIGNATURE_256'] : '';
    $body = file_get_contents('php://input', false, null, 0, 1048577);
    if ($secret === '' || !is_string($body) || strlen($body) > 1048576 || !preg_match('/^sha256=[0-9a-f]{64}$/D', $signature) || !hash_equals('sha256=' . hash_hmac('sha256', $body, $secret), $signature))
    {
        http_response_code(403);
        exit;
    }
    $payload = json_decode($body, true);
    $event = isset($_SERVER['HTTP_X_GITHUB_EVENT']) ? $_SERVER['HTTP_X_GITHUB_EVENT'] : '';
    $delivery = isset($_SERVER['HTTP_X_GITHUB_DELIVERY']) ? $_SERVER['HTTP_X_GITHUB_DELIVERY'] : '';
    if (!is_array($payload) || !preg_match('/^[a-z_]{1,40}$/D', $event) || !preg_match('/^[A-Za-z0-9-]{1,80}$/D', $delivery))
    {
        http_response_code(400);
        exit;
    }
    $repo = isset($payload['repository']['full_name']) && is_string($payload['repository']['full_name']) ? $payload['repository']['full_name'] : '';
    if (!bsgi_repo_valid($repo))
    {
        http_response_code(400);
        exit;
    }
    $approved = false;
    foreach (bsgi_repos() as $listed)
        if (strcasecmp($listed, $repo) === 0)
            $approved = true;
    if (!$approved)
    {
        http_response_code(403);
        exit;
    }
    $result = bsgi_process_delivery($delivery, $repo, $event, $payload);
    http_response_code($result);
    if ($result === 202) { header('Content-Type: text/plain; charset=utf-8'); echo $txt['bsgi_accepted']; }
    exit;
}

// Internal: called only after webhook authentication and allowlist validation.
function bsgi_process_delivery($delivery, $repo, $event, $payload)
{
    global $smcFunc;
    $key = hash('sha256', $delivery);
    // Completed IDs suppress retries; a failed listener releases the claim.
    $now = time();
    $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsgi_deliveries WHERE delivery_key = {string:k} AND status = {string:pending} AND touched < {int:old}', array('k'=>$key,'pending'=>'pending','old'=>$now-600));
    $smcFunc['db_insert']('ignore','{db_prefix}bsgi_deliveries',array('delivery_key'=>'string','status'=>'string','touched'=>'int'),array($key,'pending',$now),array('delivery_key'));
    if ((int)$smcFunc['db_affected_rows']() !== 1)
    {
        $q=$smcFunc['db_query']('', 'SELECT status FROM {db_prefix}bsgi_deliveries WHERE delivery_key = {string:k}',array('k'=>$key));
        $row=$smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
        return $row && $row['status']==='done' ? 200 : 503;
    }
    try
    {
        if (in_array($event, array('release','issues','pull_request'),true))
        {
            $resource=$event==='release'?'release':($event==='issues'?'issues':'prs');
            $smcFunc['db_query']('', 'UPDATE {db_prefix}bsgi_snapshots SET next_try = 0 WHERE snapshot_key = {string:k}',array('k'=>bsgi_key($repo,$resource)));
        }
        $action=isset($payload['action']) && is_string($payload['action'])?$payload['action']:'';
        bsgi_feed_webhook($repo, $event, $action, $payload);
        $results=call_integration_hook('integrate_bsgi_github_event',array($repo,$event,$action,$payload));
        if (is_array($results) && in_array(false,$results,true)) throw new RuntimeException('Listener failed');
        $smcFunc['db_query']('', 'UPDATE {db_prefix}bsgi_deliveries SET status = {string:done}, touched = {int:now} WHERE delivery_key = {string:k} AND status = {string:pending} AND touched = {int:claimed}',array('done'=>'done','now'=>time(),'k'=>$key,'pending'=>'pending','claimed'=>$now));
        if ((int)$smcFunc['db_affected_rows']() !== 1) return 503;
    }
    catch (Throwable $e)
    {
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsgi_deliveries WHERE delivery_key = {string:k} AND status = {string:pending} AND touched = {int:claimed}',array('k'=>$key,'pending'=>'pending','claimed'=>$now));
        return 503;
    }
    return 202;
}

function bsgi_safe_url($url)
{
    return is_string($url) && (bool) preg_match('~^https://(github\.com|objects\.githubusercontent\.com)/[^\s\x00-\x1f]*$~iD', $url);
}
