<?php
/** GitHub Integration templates - ISC License */
if (!defined('SMF')) die('No direct access.');
function template_bsgi_admin()
{
    global $context, $modSettings, $scripturl, $txt;
    echo '<div class="cat_bar"><h3 class="catbg">', bsgi_escape($txt['bsgi_title']), '</h3></div><div class="roundframe">';
    if ($context['bsgi_notice']) echo '<div class="infobox">', bsgi_escape($context['bsgi_notice']), '</div>';
    echo '<p>', bsgi_escape($txt['bsgi_intro']), '</p><p class="smalltext">', bsgi_escape($txt['bsgi_refresh_admin']), '</p>';
    echo '<form action="', $scripturl, '?action=admin;area=modsettings;sa=bsgi" method="post"><dl class="settings">';
    echo '<dt><label for="bsgi_board">', bsgi_escape($txt['bsgi_board']), '</label><div class="smalltext">', bsgi_escape($txt['bsgi_board_help']), '</div></dt><dd><select id="bsgi_board" name="bsgi_board"><option value="0">', bsgi_escape($txt['bsgi_board_off']), '</option>';
    foreach ($context['bsgi_boards'] as $id => $name)
        echo '<option value="', (int) $id, '"', (int) ($modSettings['bsgi_board'] ?? 0) === (int) $id ? ' selected' : '', '>', htmlspecialchars($name, ENT_QUOTES, 'UTF-8', false), '</option>';
    echo '</select></dd>';
    foreach (array('bsgi_enabled','bsgi_show_issues','bsgi_show_prs') as $name)
        echo '<dt><label for="', $name, '">', bsgi_escape($txt[$name]), '</label></dt><dd><input type="checkbox" id="', $name, '" name="', $name, '" value="1"', !empty($modSettings[$name]) ? ' checked' : '', '></dd>';
    echo '<dt><label for="bsgi_repos">', bsgi_escape($txt['bsgi_repos']), '</label><div class="smalltext">', bsgi_escape($txt['bsgi_repos_help']), '</div></dt><dd><textarea id="bsgi_repos" name="bsgi_repos" rows="9" cols="55">', bsgi_escape(implode("\n", $context['bsgi_repos'])), '</textarea></dd>';
    echo '<dt><label for="bsgi_secret">', bsgi_escape($txt['bsgi_secret']), '</label><div class="smalltext">', bsgi_escape($txt['bsgi_secret_help']), '</div></dt><dd><input id="bsgi_secret" type="password" name="bsgi_secret" autocomplete="new-password" size="48" value="">';
    if (!empty($modSettings['bsgi_secret_encrypted'])) echo ' <span class="smalltext">', bsgi_escape(bsgi_secret() !== '' ? $txt['bsgi_configured'] : $txt['bsgi_secret_problem']), '</span>';
    echo '</dd><dt><label for="bsgi_clear_secret">', bsgi_escape($txt['bsgi_clear_secret']), '</label></dt><dd><input type="checkbox" id="bsgi_clear_secret" name="bsgi_clear_secret" value="1"> ', bsgi_escape($txt['bsgi_clear_help']), '</dd>';
    echo '</dl><input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '"><input type="hidden" name="', $context['bsgi-save_token_var'], '" value="', $context['bsgi-save_token'], '"><button type="submit" name="bsgi_save" value="1" class="button">', bsgi_escape($txt['bsgi_save']), '</button></form>';
    echo '<hr><h4>', bsgi_escape($txt['bsgi_dashboard']), '</h4><p><a href="', $scripturl, '?action=github">', $scripturl, '?action=github</a></p>';
    echo '<h4>', bsgi_escape($txt['bsgi_webhook']), '</h4><p>', bsgi_escape($txt['bsgi_payload_url']), ': <code>', bsgi_escape($context['bsgi_webhook_url']), '</code><br>', bsgi_escape($txt['bsgi_content_type']), ': application/json<br>', bsgi_escape($txt['bsgi_events']), '<br>', bsgi_escape($txt['bsgi_webhook_help']), '</p>';
    echo '<p class="smalltext">', bsgi_escape($txt['bsgi_hook_help']), ' <code>integrate_bsgi_github_event($repo, $event, $action, $payload)</code>. ', bsgi_escape($txt['bsgi_hook_help_end']), '</p></div>';
}
function bsgi_snapshot_message($reason)
{
    global $txt;
    return bsgi_escape(is_int($reason) ? sprintf($txt['bsgi_http_error'], $reason) : $txt[$reason]);
}

function template_bsgi_public()
{
    global $context, $scripturl, $modSettings, $txt;
    echo '<div class="cat_bar"><h3 class="catbg">', bsgi_escape($context['page_title']), '</h3></div><div class="roundframe"><p><strong>', bsgi_escape($txt['bsgi_repos']), ':</strong> ';
    foreach ($context['bsgi_feed_board'] as $id => $name)
        echo '<a class="button" href="', $scripturl, '?board=', (int) $id, '.0">', htmlspecialchars($name, ENT_QUOTES, 'UTF-8', false), '</a> ';
    foreach ($context['bsgi_all_repos'] as $repo) echo '<a class="button" href="', $scripturl, '?action=github;repo=', rawurlencode($repo), '">', bsgi_escape($repo), '</a> ';
    echo '</p><h3><a target="_blank" rel="noopener noreferrer" href="', bsgi_escape('https://github.com/' . $context['bsgi_repo']), '">', bsgi_escape($context['bsgi_repo']), '</a></h3><h4>', bsgi_escape($txt['bsgi_release']), '</h4>';
    $release = $context['bsgi_release'];
    if (is_array($release) && !empty($release['_no_release'])) echo '<p>', bsgi_escape($txt['bsgi_no_release']), '</p>';
    elseif (is_array($release) && !empty($release['tag_name']) && is_string($release['tag_name']) && !empty($release['html_url']) && bsgi_safe_url($release['html_url']))
    {
        echo '<p><a target="_blank" rel="noopener noreferrer" href="', bsgi_escape($release['html_url']), '">', bsgi_escape(isset($release['name']) && is_string($release['name']) && $release['name'] !== '' ? $release['name'] : $release['tag_name']), '</a> <span class="smalltext">(', bsgi_escape($release['tag_name']), ')</span></p>';
        if (!empty($release['assets']) && is_array($release['assets'])) foreach (array_slice($release['assets'], 0, 15) as $asset)
            if (!empty($asset['browser_download_url']) && bsgi_safe_url($asset['browser_download_url'])) echo '<p><a href="', bsgi_escape($asset['browser_download_url']), '" rel="noopener noreferrer">', bsgi_escape($txt['bsgi_download']), ' ', bsgi_escape(isset($asset['name']) && is_string($asset['name']) ? $asset['name'] : $txt['bsgi_asset']), '</a></p>';
    }
    else echo '<p>', bsgi_snapshot_message($context['bsgi_reason']['bsgi_release']), '</p>';
    foreach (array('bsgi_issues'=>'bsgi_show_issues','bsgi_prs'=>'bsgi_show_prs') as $key=>$setting)
    {
        if (empty($modSettings[$setting])) continue;
        echo '<h4>', bsgi_escape($txt[$key]), '</h4><ul>';
        if ($context[$key] === null) echo '<li>', bsgi_snapshot_message($context['bsgi_reason'][$key]), '</li>';
        elseif (empty($context[$key])) echo '<li>', bsgi_escape($txt['bsgi_none']), '</li>';
        else foreach (array_slice($context[$key],0,30) as $item)
        {
            if (!is_array($item) || empty($item['html_url']) || !bsgi_safe_url($item['html_url']) || ($key==='bsgi_issues' && isset($item['pull_request']))) continue;
            echo '<li><a href="', bsgi_escape($item['html_url']), '" rel="noopener noreferrer" target="_blank">#', (int)($item['number'] ?? 0), ' ', bsgi_escape(isset($item['title']) && is_string($item['title']) ? $item['title'] : $txt['bsgi_untitled']), '</a></li>';
        }
        echo '</ul>';
    }
    echo '<p class="smalltext">', bsgi_escape($txt['bsgi_refresh_help']), '</p></div>';
}

function template_bsgi_panel_above()
{
    global $context, $scripturl, $txt;

    echo '<div class="cat_bar"><h3 class="catbg">', bsgi_escape($txt['bsgi_panel_title']), '</h3></div><div class="roundframe"><ul>';
    foreach ($context['bsgi_panel_repos'] as $repo)
        echo '<li><a href="https://github.com/', bsgi_escape($repo), '">', bsgi_escape($repo),
            '</a> &middot; <a href="', $scripturl, '?action=github;repo=', rawurlencode($repo), '">',
            bsgi_escape($txt['bsgi_dashboard']), '</a></li>';
    echo '</ul></div>';
}

function template_bsgi_panel_below()
{
    // The panel is fully rendered above the board or topic.
}
