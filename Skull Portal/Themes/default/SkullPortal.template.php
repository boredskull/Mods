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
