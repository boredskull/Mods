<?php
/** Board Downloads: the settings page. It uses the functions in BoardDownloads.template.php. */
if (!defined('SMF'))
    die('No direct access');

function template_bd_settings()
{
    global $context, $txt, $scripturl;
    bd_menu();
    $config = $context['bd_settings'];
    if (!empty($context['bd_storage_rejected'])) echo '<p class="errorbox">', bd_esc($txt['bdt_storage_rejected']), '</p>';
    if (!empty($context['bd_storage_warning'])) echo '<p class="errorbox">', bd_esc($txt['bdt_storage_invalid']), '</p>';
    echo '<div class="cat_bar"><h3 class="catbg">', bd_esc($txt['bd_settings']), '</h3></div>',
        '<form class="windowbg bd-adminform" method="post" action="', bd_esc($scripturl . '?action=admin;area=modsettings;sa=boarddownloads'), '">',
        '<div class="bd-settings-main" role="group" aria-label="', bd_esc($txt['bd_settings']), '">',
        '<label class="bd-settings-option"><input type="checkbox" name="enabled" value="1"', $config['enabled'] ? ' checked' : '', '> ', bd_esc($txt['bd_enabled']), '</label>',
        '<label class="bd-settings-option"><input type="checkbox" name="show_menu" value="1"', $config['show_menu'] ? ' checked' : '', '> ', bd_esc($txt['bd_show_menu']), '</label>',
        '</div>';
    echo '<fieldset><legend>', bd_esc($txt['bdt_mode']), '</legend>',
        '<label class="bd-settings-option"><input type="radio" name="mode" value="board"', $config['mode'] === 'board' ? ' checked' : '', '> ', bd_esc($txt['bdt_board']), '</label>',
        '<label class="bd-settings-option"><input type="radio" name="mode" value="traditional"', $config['mode'] === 'traditional' ? ' checked' : '', '> ', bd_esc($txt['bdt_traditional']), '</label>',
        '<p class="smalltext">', bd_esc($txt['bdt_mode_help']), '</p></fieldset>',
        '<fieldset><legend>', bd_esc($txt['bdt_storage']), '</legend><label>', bd_esc($txt['bdt_storage_path']), ' <input type="text" name="storage" size="60" maxlength="1000" value="', bd_esc($config['storage']), '"></label>',
        '<p class="smalltext">', bd_esc($txt['bdt_storage_help']), '</p>',
        '<p class="smalltext">', bd_esc($txt['bdt_storage_example']), ' <code>/home/yourdomain/boarddownloads</code></p><label>', bd_esc($txt['bdt_max_mb']), ' <input type="number" name="max_mb" min="1" max="2048" value="', (int) $config['max_mb'], '"></label></fieldset>';
    if (!empty($context['bd_integrations_available']))
    {
        echo '<fieldset class="bd-integrations"><legend>', bd_esc($txt['bd_integrations']), '</legend>';
        foreach (array('tags', 'digest', 'insights', 'activity', 'knowledge', 'events') as $integration)
            if (!empty($context['bd_integrations_available'][$integration]))
                echo '<label class="bd-settings-option"><input type="checkbox" name="', $integration, '" value="1"', !empty($config[$integration]) ? ' checked' : '', '> ', bd_esc($txt['bd_int_' . $integration]), '</label>';
        echo '</fieldset>';
    }
    echo '<div class="bd-permissions-info"><p>', bd_esc($txt['bd_permissions_help']), '</p>',
        '<p><a class="button" href="', bd_esc($scripturl . '?action=admin;area=permissions;sa=index'), '">',
        bd_esc($txt['bd_manage_permissions']), '</a></p></div>';
    echo '<fieldset><legend>', bd_esc($txt['bd_source_boards']), '</legend><p>', bd_esc($txt['bd_boards_help']), '</p>';
    foreach ($context['bd_all_boards'] as $board)
    {
        if (!empty($board['redirect']))
            continue;
        $id = (int) $board['id_board'];
        echo '<label class="bd-board-option"><input type="checkbox" name="boards[]" value="', $id, '"',
            in_array($id, $context['bd_configured_boards'], true) ? ' checked' : '', '> ', bd_html($board['name']), ' (#', $id, ')</label>';
    }
    echo '</fieldset><p><label for="bd-ext">', bd_esc($txt['bd_extensions']), '</label><br>',
        '<input id="bd-ext" type="text" name="extensions" value="', bd_esc($config['extensions']), '" maxlength="450" size="70" required>',
        '<br><span class="smalltext">', bd_esc($txt['bd_extensions_help']), '</span></p>',
        '<p><label for="bd-page-size">', bd_esc($txt['bd_page_size']), '</label> ',
        '<input id="bd-page-size" type="number" name="page_size" value="', (int) $config['page_size'], '" min="5" max="50"></p>',
        '<input type="hidden" name="', bd_esc($context['session_var']), '" value="', bd_esc($context['session_id']), '">',
        '<p><button type="submit" class="button">', bd_esc($txt['bd_save']), '</button></p></form>';
}
