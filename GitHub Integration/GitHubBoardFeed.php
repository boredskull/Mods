<?php
/** GitHub Integration board publishing for SMF 2.1.x. */
if (!defined('SMF'))
    die('No direct access.');

function bsgi_feed_boards($selected = 0)
{
    global $smcFunc, $modSettings;

    $query = $smcFunc['db_query']('', '
        SELECT b.id_board, b.name
        FROM {db_prefix}boards AS b
        WHERE {query_see_board} AND b.redirect = {string:empty}
            AND b.id_board != {int:recycle}' . ($selected ? ' AND b.id_board = {int:selected}' : '') . '
        ORDER BY b.board_order',
        array('empty' => '', 'selected' => $selected, 'recycle' => empty($modSettings['recycle_enable']) ? 0 : (int) $modSettings['recycle_board']));
    $boards = array();
    while ($row = $smcFunc['db_fetch_assoc']($query))
        $boards[$row['id_board']] = $row['name'];
    $smcFunc['db_free_result']($query);
    return $boards;
}

function bsgi_feed_items($repo, $resource, $items, $seed = false)
{
    global $modSettings, $txt;
    if (empty($modSettings['bsgi_board']) || empty($modSettings['bsgi_enabled']))
        return;

    bsgi_lang();
    foreach ($items as $item)
    {
        if (!is_array($item)) continue;
        if ($resource === 'release')
        {
            if (empty($item['tag_name']) || !empty($item['draft'])) continue;
            $id = $item['tag_name'];
            $title = empty($item['name']) ? $id : $item['name'];
            $url = 'https://github.com/' . $repo . '/releases/tag/' . rawurlencode($id);
        }
        else
        {
            $number = (int) ($item['number'] ?? 0);
            if ($number <= 0 || empty($item['title']) || ($resource === 'issues' && isset($item['pull_request']))) continue;
            $id = (string) $number;
            $title = '#' . $number . ' ' . $item['title'];
            $url = 'https://github.com/' . $repo . ($resource === 'issues' ? '/issues/' : '/pull/') . $number;
        }
        $state = ($item['state'] ?? '') === 'closed' ? 'closed' : 'open';
        $label = $resource === 'release' ? 'release' : $resource . '_' . $state;
        // A new topic for a new item, a state change or a new title. Comments, labels,
        // new PR commits and release-note edits change updated_at/body and must not repost.
        $revision = array('v2', $id, $state, $title);
        bsgi_feed_post($repo, $resource, $revision, $txt['bsgi_kind_' . $label], $title, $url, '', $seed);
    }
}

function bsgi_feed_webhook($repo, $event, $action, $payload)
{
    global $modSettings, $txt;
    if (empty($modSettings['bsgi_board']) || empty($modSettings['bsgi_enabled']) || ($payload['repository']['private'] ?? true) !== false)
        return;
    if ($event === 'push')
    {
        $ref = $payload['ref'] ?? '';
        $sha = $payload['after'] ?? '';
        if (!is_string($ref) || strpos($ref, 'refs/heads/') !== 0 || !empty($payload['deleted']) || !is_string($sha) || !preg_match('~^[0-9a-f]{40}$~D', $sha)) return;
        bsgi_lang();
        $message = $payload['head_commit']['message'] ?? '';
        $message = is_string($message) ? trim(str_replace(array("\r\n", "\r"), "\n", $message)) : '';
        $summary = explode("\n", $message, 2)[0];
        bsgi_feed_post($repo, 'push', array($ref, $sha), $txt['bsgi_kind_push'], substr($ref, 11) . ' · ' . ($summary !== '' ? $summary : substr($sha, 0, 7)), 'https://github.com/' . $repo . '/commit/' . $sha, $message);
    }
    elseif ($event === 'release' && in_array($action, array('published','edited','released','prereleased'), true))
        bsgi_feed_items($repo, 'release', array($payload['release'] ?? null));
    elseif (in_array($action, array('opened','edited','closed','reopened','synchronize'), true))
    {
        if ($event === 'issues' && !empty($modSettings['bsgi_show_issues']))
            bsgi_feed_items($repo, 'issues', array($payload['issue'] ?? null));
        elseif ($event === 'pull_request' && !empty($modSettings['bsgi_show_prs']))
            bsgi_feed_items($repo, 'prs', array($payload['pull_request'] ?? null));
    }
}

function bsgi_feed_post($repo, $kind, $revision, $label, $title, $url, $message = '', $seed = false)
{
    global $smcFunc, $sourcedir, $modSettings, $txt;
    $board = (int) $modSettings['bsgi_board'];
    $key = hash('sha256', serialize(array(strtolower($repo), $kind, $revision)));
    require_once($sourcedir . '/Subs-Post.php');
    $smcFunc['db_transaction']('begin');
    try
    {
        $smcFunc['db_insert']('ignore', '{db_prefix}bsgi_posts', array('event_key'=>'string'), array($key), array('event_key'));
        if ($smcFunc['db_affected_rows']() == 1 && !$seed)
        {
            // Background publishing uses the admin-selected destination, independently of the visiting member.
            $q = $smcFunc['db_query']('', 'SELECT id_board FROM {db_prefix}boards WHERE id_board = {int:board} AND redirect = {string:empty} AND id_board != {int:recycle} FOR UPDATE',
                array('board'=>$board, 'empty'=>'', 'recycle'=>empty($modSettings['recycle_enable']) ? 0 : (int) $modSettings['recycle_board']));
            $exists = $smcFunc['db_num_rows']($q);
            $smcFunc['db_free_result']($q);
            if (!$exists)
            {
                $smcFunc['db_transaction']('rollback');
                return;
            }
            $subject = $smcFunc['htmlspecialchars']($repo . ' · ' . $label . ' · ' . $title);
            $body = '[url=' . $url . ']' . $txt['bsgi_view_update'] . '[/url]';
            if ($message !== '')
            {
                // Leave room for SMF markup even when every character needs escaping.
                $preview = $smcFunc['substr']($message, 0, 4000);
                if ($preview !== $message) $preview .= '…';
                $plain = htmlspecialchars($preview, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $plain = strtr($plain, array('[' => '&#91;', ']' => '&#93;', "\n" => '<br>'));
                $body = $plain . '<br><br>' . $body;
            }
            $msg = array('subject'=>$smcFunc['substr']($subject, 0, 100), 'body'=>$body, 'smileys_enabled'=>false);
            $topic = array('board'=>$board, 'is_approved'=>true);
            $poster = array('id'=>0, 'name'=>$txt['bsgi_feed_author'], 'email'=>'', 'ip'=>'127.0.0.1', 'update_post_count'=>false);
            if (!createPost($msg, $topic, $poster))
                throw new RuntimeException($txt['bsgi_post_failed']);
        }
        $smcFunc['db_transaction']('commit');
    }
    catch (Throwable $e)
    {
        $smcFunc['db_transaction']('rollback');
        throw $e;
    }
}
