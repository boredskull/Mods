<?php
if (!defined('SMF')) die('No direct access');
/** Render styled blocks consistently on portal and forum surfaces. */
function skullportal_render_column($blocks)
{
    global $user_info, $context;
    foreach ($blocks as $block)
    {
        $style = skullportal_block_style($block);
        $options = skullportal_style_options($block);
        $classes = 'skullportal-card';
        foreach (array('header-bg', 'header-text', 'body-bg', 'body-text', 'border', 'radius') as $key)
            if (strpos($style, '--sp-' . $key . ':') !== false) $classes .= ' sp-custom-' . $key;
        $title = skullportal_esc($block['title']);
        if ($options['icon'] !== '') $title = '<span class="sp-block-icon" aria-hidden="true">' . skullportal_esc(skullportal_icons()[$options['icon']]) . '</span> ' . $title;
        if ($options['title_url'] !== '') $title = '<a href="' . skullportal_esc($options['title_url']) . '">' . $title . '</a>';
        echo '<article class="', $classes, '"', $style !== '' ? ' style="' . skullportal_esc($style) . '"' : '', '>';
        $collapsible = !empty($block['show_title']) && $options['collapse'] !== 'none';
        $bodyId = 'sp-body-' . (int)$block['id_block'];
        $scope = !empty($context['skullportal_columns']) && ($context['sub_template'] ?? '') === 'skullportal' ? 'portal' : 'forum';
        if (!empty($block['show_title']))
        {
            echo '<div class="cat_bar"><h3 class="catbg sp-block-heading">', $title;
            if ($collapsible) echo '<button class="sp-collapse" type="button" data-sp-collapse="', (int)$block['id_block'], '" data-sp-member="', (int)($user_info['id'] ?? 0), '" data-sp-surface="', $scope, '" data-default="', $options['collapse'], '" aria-controls="', $bodyId, '" aria-expanded="true" hidden>−</button>';
            echo '</h3></div>';
        }
        echo '<div class="windowbg" id="', $bodyId, '"', $options['min_height'] ? ' style="min-height:' . $options['min_height'] . 'px"' : '', '>', $block['rendered'], '</div></article>';
    }
}

/** Render occupied lanes only. A spanning block reserves adjacent lanes in its band;
 * additional blocks continue on the next band, retaining order within each lane. */
function skullportal_render_row($columns, $zones, $widths, $row)
{
    $queues = array();
    $hasSpan = false;
    foreach ($zones as $i=>$zone)
    {
        $queues[$i] = array_values($columns[$zone] ?? array());
        foreach ($queues[$i] as $block) if (skullportal_style_options($block)['span'] > 1) $hasSpan = true;
    }
    if (!array_filter($queues)) return;
    echo '<section class="sp-grid-row" aria-label="', skullportal_esc(ucfirst($row)), ' blocks">';
    if (!$hasSpan)
    {
        $active = array();
        foreach ($queues as $i=>$queue) if ($queue) $active[] = $i;
        skullportal_band_start($active, $widths);
        foreach ($active as $i)
        {
            echo '<div class="skullportal-column" data-zone="', $zones[$i], '">';
            skullportal_render_column($queues[$i]);
            echo '</div>';
        }
        echo '</div>';
    }
    else while (array_filter($queues))
    {
        $occupied = array(); $items = array(); $used = array();
        // Prioritise spanning heads; a conflicting head waits for the next band.
        foreach (array(3,2,1) as $size)
            foreach ($queues as $i=>$queue)
            {
                if (isset($used[$i]) || !$queue || skullportal_style_options($queue[0])['span'] !== $size) continue;
                $start = min($i, 3-$size);
                $lanes = range($start,$start+$size-1);
                if (array_intersect($lanes,$occupied)) continue;
                $occupied = array_merge($occupied,$lanes); $used[$i] = true;
                $items[$start] = array('lanes'=>$lanes,'block'=>array_shift($queues[$i]));
            }
        sort($occupied); ksort($items);
        skullportal_band_start($occupied,$widths);
        foreach ($items as $item)
        {
            echo '<div class="skullportal-column" style="grid-column:span ', count($item['lanes']), '">';
            skullportal_render_column(array($item['block']));
            echo '</div>';
        }
        echo '</div>';
    }
    echo '</section>';
}
function skullportal_band_start($active, $widths)
{
    $tracks = array();
    foreach ($active as $i) $tracks[] = 'minmax(0,' . (int)$widths[$i] . 'fr)';
    echo '<div class="sp-grid-band" style="grid-template-columns:', implode(' ',$tracks), '">';
}
function template_skullportal()
{
    global $context;
    $columns = $context['skullportal_columns'] ?? array();
    if (!empty($context['skullportal_preview']))
        echo '<div class="skullportal-preview-banner" role="status">Administrator preview: visibility and permissions remain enforced. <a href="', skullportal_esc($context['skullportal_admin_url'] ?? '?action=admin;area=skullportal'), '">Return to settings</a></div>';
    $layout = skullportal_layout('portal');
    foreach (skullportal_rows() as $row=>$zones) skullportal_render_row($columns,$zones,$layout['widths'][$row],$row);
}

/** The live forum body always occupies Centre. Middle-row spanning blocks get
 * their own bands above the forum body, without swallowing the forum template. */
function template_skullportal_forum_above()
{
    global $context;
    $columns = $context['skullportal_forum_columns'] ?? array();
    $layout = skullportal_layout('forum');
    $rows = skullportal_rows();
    skullportal_render_row($columns,$rows['top'],$layout['widths']['top'],'top');
    $spanning = array();
    foreach ($rows['middle'] as $zone)
    {
        $spanning[$zone] = array(); $normal = array();
        foreach ($columns[$zone] ?? array() as $block)
        {
            if (skullportal_style_options($block)['span'] > 1) $spanning[$zone][] = $block;
            else $normal[] = $block;
        }
        $columns[$zone] = $normal;
    }
    $context['skullportal_forum_columns'] = $columns;
    skullportal_render_row($spanning,$rows['middle'],$layout['widths']['middle'],'middle spanning');
    $active = array();
    if (!empty($columns['left'])) $active[] = 0;
    $active[] = 1;
    if (!empty($columns['right'])) $active[] = 2;
    skullportal_band_start($active,$layout['widths']['middle']);
    if (!empty($columns['left'])) { echo '<aside class="skullportal-column">'; skullportal_render_column($columns['left']); echo '</aside>'; }
    echo '<div class="skullportal-forum-main">';
    if (!empty($columns['centre'])) skullportal_render_column($columns['centre']);
}
function template_skullportal_forum_below()
{
    global $context;
    $columns = $context['skullportal_forum_columns'] ?? array();
    echo '</div>';
    if (!empty($columns['right'])) { echo '<aside class="skullportal-column">'; skullportal_render_column($columns['right']); echo '</aside>'; }
    echo '</div>';
    $rows = skullportal_rows();
    $layout = skullportal_layout('forum');
    skullportal_render_row($columns,$rows['bottom'],$layout['widths']['bottom'],'bottom');
}

function template_skullportal_admin()
{
    global $context, $txt, $modSettings, $scripturl;
    $surface = $context['skullportal_surface'] ?? 'portal';
    $url = $context['skullportal_admin_url'] . ';surface=' . $surface;
    $surfaceInput = '<input type="hidden" name="surface" value="' . $surface . '">';
    $session = '<input type="hidden" name="' . skullportal_esc($context['session_var']) . '" value="' . skullportal_esc($context['session_id']) . '">';
    $token = $surfaceInput . '<input type="hidden" name="' . skullportal_esc($context['skullportal_token_var']) . '" value="' . skullportal_esc($context['skullportal_token']) . '">';
    echo '<div class="cat_bar"><h3 class="catbg">Skull Portal</h3></div>';
    if ($context['skullportal_edit'] !== null)
    {
        $b = $context['skullportal_edit'];
        echo '<form class="windowbg skullportal-form" action="', $url, ';spop=save" method="post">', $session, $token,
            '<input type="hidden" name="id_block" value="', (int) $b['id_block'], '">',
            '<label for="sp_title">', $txt['skullportal_heading'], '</label><input id="sp_title" type="text" name="title" maxlength="150" value="', skullportal_esc($b['title']), '">',
            '<label for="sp_type">', $txt['skullportal_type'], '</label><select id="sp_type" name="block_type">';
        foreach ($context['skullportal_types'] as $id => $type)
            echo '<option value="', skullportal_esc($id), '"', $id === $b['block_type'] ? ' selected' : '', '>', skullportal_esc($type['label']), '</option>';
        echo '</select>';
        $welcomeOptions = skullportal_welcome_options($b);
        echo '<div id="skullportal-content-fields"><p class="smalltext">', $txt['skullportal_html_warning'], '</p>',
            '<label for="sp_content">', $txt['skullportal_content'], '</label><textarea id="sp_content" name="content">', skullportal_esc($b['block_type'] === 'welcome' ? '' : $b['content']), '</textarea></div>';
        echo '<fieldset id="skullportal-welcome-fields"><legend>', skullportal_esc($txt['skullportal_member_options']), '</legend>',
            '<p class="smalltext">', skullportal_esc($txt['skullportal_member_automatic']), '</p>';
        foreach (array('avatar', 'name', 'group', 'stars', 'posts', 'unread', 'replies', 'profile', 'account', 'logout') as $option)
            echo '<label class="skullportal-option"><input type="checkbox" name="welcome_options[', $option,
                ']" value="1"', $welcomeOptions[$option] ? ' checked' : '', '> ',
                skullportal_esc($txt['skullportal_option_' . $option]), '</label>';
        echo '</fieldset>';
        echo '<script>(function(){var type=document.getElementById("sp_type"),content=document.getElementById("skullportal-content-fields"),welcome=document.getElementById("skullportal-welcome-fields");function toggle(){var isWelcome=type.value==="welcome";content.hidden=isWelcome;welcome.hidden=!isWelcome;content.querySelector("textarea").disabled=isWelcome;welcome.querySelectorAll("input").forEach(function(input){input.disabled=!isWelcome;});}type.addEventListener("change",toggle);toggle();})();</script>';
        foreach (array('position'=>'Portal zone','forum_position'=>'Forum zone') as $field=>$label)
        {
            echo '<label for="sp_', $field, '">', $label, '</label><select id="sp_', $field, '" name="', $field, '">';
            foreach (skullportal_zones(true) as $zone=>$name)
                echo '<option value="', $zone, '"', $zone === ($b[$field] ?? $b['position']) ? ' selected' : '', '>', $name, '</option>';
            echo '</select>';
        }
        $style = json_decode((string) ($b['style_settings'] ?? ''), true);
        if (!is_array($style)) $style = array();
        echo '<details class="skullportal-style-settings"><summary>', skullportal_esc($txt['skullportal_style_heading']), '</summary><div class="skullportal-style-fields">',
            '<p class="smalltext">', skullportal_esc($txt['skullportal_style_hint']), '</p>';
        foreach (array('header_bg', 'header_text', 'body_bg', 'body_text', 'border') as $styleKey)
            echo '<label for="sp_style_', $styleKey, '">', skullportal_esc($txt['skullportal_style_' . $styleKey]), '</label>',
                '<input class="skullportal-colour-input" type="text" id="sp_style_', $styleKey, '" name="style[', $styleKey,
                ']" maxlength="7" pattern="#[0-9a-fA-F]{6}" placeholder="#RRGGBB (optional)" value="',
                skullportal_esc($style[$styleKey] ?? ''), '">';
        echo '<label for="sp_style_radius">', skullportal_esc($txt['skullportal_style_radius']), '</label>',
            '<select id="sp_style_radius" name="style[radius]">';
        foreach (array('theme' => 'Theme default', 'square' => 'Square', 'small' => 'Small (4px)', 'rounded' => 'Rounded (12px)') as $radiusId => $radiusLabel)
            echo '<option value="', $radiusId, '"', ($style['radius'] ?? 'theme') === $radiusId ? ' selected' : '', '>', skullportal_esc($radiusLabel), '</option>';
        echo '</select><label for="sp_span">Column span</label><select id="sp_span" name="style[span]">';
        $extra = skullportal_style_options($b);
        foreach (array(1=>'One column',2=>'Two columns',3=>'Full width') as $span=>$label)
            echo '<option value="',$span,'"',$extra['span'] === $span ? ' selected' : '', '>', $label, '</option>';
        echo '</select><p class="smalltext">Spanning blocks form bands within their row. On forum pages, middle-row spans appear above the forum body.</p>',
            '<label for="sp_height">Minimum body height (px; 0 = automatic)</label><input id="sp_height" type="number" name="style[min_height]" min="0" max="1200" value="', $extra['min_height'], '">',
            '<label for="sp_collapse">Header collapse control</label><select id="sp_collapse" name="style[collapse]">';
        foreach (array('none'=>'Not collapsible','open'=>'Expanded by default','closed'=>'Collapsed by default') as $value=>$label)
            echo '<option value="',$value,'"',$extra['collapse'] === $value ? ' selected' : '', '>', $label, '</option>';
        echo '</select><label for="sp_icon">Header icon</label><select id="sp_icon" name="style[icon]"><option value="">None</option>';
        foreach (skullportal_icons() as $icon=>$symbol)
            echo '<option value="',$icon,'"',$extra['icon'] === $icon ? ' selected' : '', '>', skullportal_esc($symbol . ' ' . ucfirst($icon)), '</option>';
        echo '</select><label for="sp_title_url">Clickable title URL (optional)</label><input id="sp_title_url" name="style[title_url]" type="text" maxlength="1000" value="', skullportal_esc($extra['title_url']), '">',
            '</div></details>';
        echo '<label for="sp_display_on">Display on</label><select id="sp_display_on" name="display_on">';
        foreach (array('portal' => 'Portal only', 'forum' => 'Forum only', 'both' => 'Portal and forum') as $id => $label)
            echo '<option value="', $id, '"', $id === ($b['display_on'] ?? 'both') ? ' selected' : '', '>', $label, '</option>';
        echo '</select><label for="sp_visibility">', $txt['skullportal_visibility'], '</label><select id="sp_visibility" name="visibility">';
        $visibilityChoices = array('everyone' => 'Everyone', 'members' => 'Members', 'guests' => 'Guests');
        foreach ($context['skullportal_groups'] as $groupID => $groupName)
            $visibilityChoices['group:' . $groupID] = 'Group: ' . $groupName;
        if (!isset($visibilityChoices[$b['visibility']]))
            echo '<option value="" selected>', skullportal_esc($txt['skullportal_choose_audience']), '</option>';
        foreach ($visibilityChoices as $id => $label)
            echo '<option value="', skullportal_esc($id), '"', $id === $b['visibility'] ? ' selected' : '', '>', skullportal_esc($label), '</option>';
        echo '</select><label for="sp_sort">', $txt['skullportal_order'], '</label><input id="sp_sort" type="number" name="sort_order" value="', (int) $b['sort_order'], '">',
            '<label for="sp_forum_sort">Forum order</label><input id="sp_forum_sort" type="number" name="forum_sort_order" value="', (int)($b['forum_sort_order'] ?? $b['sort_order']), '">',
            '<label><input type="checkbox" name="enabled" value="1"', $b['enabled'] ? ' checked' : '', '> ', $txt['skullportal_enabled'], '</label>',
            '<label><input type="checkbox" name="show_title" value="1"', $b['show_title'] ? ' checked' : '', '> ', $txt['skullportal_show_title'], '</label>',
            '<p><button type="submit" class="button">', $txt['skullportal_save'], '</button> <a class="button" href="', $url, '">Cancel</a></p></form>';
        return;
    }
    echo '<form class="windowbg skullportal-form" action="', $url, ';spop=settings" method="post">', $session, $token,
        '<label><input type="checkbox" name="portal_enabled" value="1"', !empty($modSettings['skullportal_enabled']) ? ' checked' : '', '> ', $txt['skullportal_portal_enabled'], '</label>',
        '<label><input type="checkbox" name="portal_homepage" value="1"', !empty($modSettings['skullportal_homepage']) ? ' checked' : '', '> ', $txt['skullportal_homepage'], '</label>',
        '<p><button class="button" type="submit">Save settings</button> <a class="button" href="', $scripturl, '?action=portal">View portal</a> <a class="button" href="', $scripturl, '?action=portal;sp_preview=1">Live preview</a></p></form>';
    echo '<div class="cat_bar"><h3 class="catbg">Layout manager</h3></div><p class="sp-surface-tabs">';
    foreach (array('portal'=>'Portal homepage','forum'=>'Forum pages') as $key=>$label)
        echo '<a class="button', $key === $surface ? ' active' : '', '" href="', $context['skullportal_admin_url'], ';surface=', $key, '"', $key === $surface ? ' aria-current="page"' : '', '>', $label, '</a> ';
    echo '</p><div class="windowbg skullportal-preset"><h3>Quick layouts</h3><p>Applies widths and moves built-in Welcome, Navigation and Statistics blocks on this surface only. Parked blocks and other content are retained.</p><div class="sp-presets">';
    foreach (skullportal_presets() as $id=>$preset)
    {
        echo '<form action="', $url, ';spop=layout" method="post" class="skullportal-inline-form">', $session, $token, '<input type="hidden" name="layout" value="', $id, '"><button type="submit" class="button">', skullportal_esc($preset['label']), '</button></form> ';
    }
    echo '</div></div><form action="', $url, ';spop=gridsettings" method="post" class="windowbg skullportal-form">', $session, $token, '<h3>Grid widths and zone visibility</h3><p>Use relative widths from 1 to 12. Empty or hidden zones collapse. The forum body always remains visible.</p><div class="sp-width-grid">';
    $layout = $context['skullportal_layout'];
    $zones = skullportal_zones();
    foreach (skullportal_rows() as $row=>$rowZones)
        foreach ($rowZones as $i=>$zone)
            echo '<div><label for="sp-width-', $zone, '">', $zones[$zone], ' width</label><input type="number" min="1" max="12" id="sp-width-', $zone, '" name="grid[widths][', $row, '][', $i, ']" value="', $layout['widths'][$row][$i], '"><label class="skullportal-option"><input type="checkbox" name="grid[hidden][]" value="', $zone, '"', in_array($zone,$layout['hidden'],true) ? ' checked' : '', '> Hide blocks in zone</label></div>';
    echo '</div><p><button type="submit" class="button">Save grid settings</button></p></form>';
    echo '<div class="cat_bar"><h3 class="catbg">Arrange blocks</h3></div>',
        '<p class="smalltext">Drag blocks between zones, or use the move controls, then save. Disabled blocks are parked on this surface only. Global enable/disable remains in the block editor.</p>',
        '<form action="', $url, ';spop=reorder" method="post" id="skullportal-sort-form">', $session, $token,
        '<div class="skullportal-sort-grid sp-nine-grid">';
    $field = $surface === 'forum' ? 'forum_position' : 'position';
    foreach (skullportal_zones(true) as $pos=>$label)
    {
        echo '<section class="skullportal-sort-column', $pos === 'disabled' ? ' sp-disabled-zone' : '', '" data-position="', $pos, '"><h4>', $label, '</h4>';
        if ($surface === 'forum' && $pos === 'centre') echo '<p class="smalltext">Forum content (fixed)</p>';
        if (in_array($pos,$layout['hidden'],true)) echo '<p class="smalltext">Zone hidden</p>';
        echo '<ol class="skullportal-sort-list" data-position="', $pos, '">';
        foreach ($context['skullportal_arrange_rows'] as $row) if (($row[$field] ?? $row['position']) === $pos)
        {
            echo '<li draggable="true" class="skullportal-sort-item"><span class="skullportal-drag-handle" aria-hidden="true">☷</span> ', skullportal_esc($row['title']), !empty($row['enabled']) ? '' : ' (globally disabled)',
                '<input type="hidden" name="ids[', $pos, '][]" value="', (int) $row['id_block'], '">',
                '<div class="skullportal-sort-controls"><button type="button" data-move="up" aria-label="Move up">↑</button> <button type="button" data-move="down" aria-label="Move down">↓</button>',
                '<select aria-label="Move ', skullportal_esc($row['title']), ' to zone" data-target><option value="">Move to…</option>';
            foreach (skullportal_zones(true) as $target=>$name) echo '<option value="',$target,'">',$name,'</option>';
            echo '</select></div></li>';
        }
        echo '</ol></section>';
    }
    echo '</div><p><button type="submit" class="button">Save block positions</button></p></form>';
    echo '<div class="cat_bar"><h3 class="catbg">', $txt['skullportal_manage'], '</h3></div>',
        '<p><a class="button" href="', $url, ';spop=edit">', $txt['skullportal_add'], '</a></p>',
        '<div class="windowbg"><table class="skullportal-admin-table"><thead><tr><th>Title</th><th>Type</th><th>Portal / forum zones</th><th>Display on</th><th>Order</th><th>Visibility</th><th>Enabled</th><th>Actions</th></tr></thead><tbody>';
    foreach ($context['skullportal_rows'] as $b)
    {
        echo '<tr><td>', skullportal_esc($b['title']), '</td><td>', skullportal_esc($b['block_type']),
            '</td><td>', skullportal_esc($b['position']), ' / ', skullportal_esc($b['forum_position'] ?? $b['position']), '</td><td>', skullportal_esc($b['display_on'] ?? 'both'), '</td><td>', (int) $b['sort_order'],
            '</td><td>', skullportal_esc($b['visibility']), '</td><td>', $b['enabled'] ? 'Yes' : 'No',
            '</td><td><div class="skullportal-actions"><a class="button" href="', $url, ';spop=edit;id=', (int) $b['id_block'], '">Edit</a>',
            '<form method="post" action="', $url, ';spop=duplicate" class="skullportal-inline-form">', $session, $token,
            '<input type="hidden" name="id_block" value="', (int) $b['id_block'], '"><button type="submit" class="button">Duplicate</button></form>',
            '<form method="post" action="', $url, ';spop=delete" onsubmit="return confirm(\'Delete this block?\')">',
            $session, $token, '<input type="hidden" name="id_block" value="', (int) $b['id_block'], '">',
            '<button type="submit" class="button">Delete</button></form></div></td></tr>';
    }
    echo '</tbody></table></div>';
}
