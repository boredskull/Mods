<?php
/** Board Downloads templates. Native SMF-compatible HTML, no theme core edits. */
if (!defined('SMF'))
    die('No direct access');

function bd_esc($value)
{
    return BoredBoardDownloads_Pages::e($value);
}
/** Text that SMF has escaped already. */
function bd_html($value)
{
    return BoredBoardDownloads_Pages::html($value);
}
/** The thumbnail SMF made, if it's wide enough for the space. Otherwise the picture itself. */
function bd_image_url($file, $width)
{
    return bd_file_url(!empty($file['thumb_id']) && (int) $file['thumb_width'] >= $width ? $file['thumb_id'] : $file['id_attach']) . ';image';
}
function bd_file_url($id)
{
    global $scripturl;
    return $scripturl . '?action=dlattach;attach=' . (int) $id;
}
/** timeformat() can return HTML such as <strong>Today</strong>; output it as plain text. */
function bd_time($timestamp)
{
    return bd_esc(trim(html_entity_decode(strip_tags(timeformat((int) $timestamp)), ENT_QUOTES, 'UTF-8')));
}
function bd_size($bytes)
{
    $bytes = max(0, (int) $bytes);
    if ($bytes < 1024) return number_format($bytes) . ' B';
    if ($bytes < 1048576) return number_format($bytes / 1024, 1) . ' KB';
    return number_format($bytes / 1048576, 2) . ' MB';
}
/** Labels are supplied by Topic Tags & Prefixes, already scoped to this topic. */
function bd_labels($topic)
{
    if (empty($topic['labels'])) return;
    $labels = $topic['labels'];
    echo '<div class="bd-labels">';
    if (!empty($labels['prefix']) && !empty($labels['prefix']['name']))
        echo '<span class="bd-label bd-prefix">', bd_esc($labels['prefix']['name']), '</span> ';
    if (!empty($labels['tags']))
        foreach ($labels['tags'] as $tag)
            if (!empty($tag['name']))
                echo '<span class="bd-label">#', bd_esc($tag['name']), '</span> ';
    echo '</div>';
}
/** The page heading. The catalogue doesn't need a link to itself. */
function bd_menu($home = false, $total = null)
{
    global $scripturl, $txt;
    echo '<div class="bd-header"><h2>', bd_esc($txt['bd_title']), $total === null ? '' : ' <span class="bd-count">' . comma_format((int) $total) . '</span>', '</h2><div class="bd-links">';
    if (!$home)
        echo '<a href="', bd_esc($scripturl . '?action=boarddownloads'), '">', bd_esc($txt['bd_browse']), '</a>';
    if (allowedTo('admin_forum'))
        echo '<a href="', bd_esc($scripturl . '?action=admin;area=modsettings;sa=boarddownloads'), '">', bd_esc($txt['bd_settings']), '</a>';
    echo '</div></div>';
}
/** An address in the catalogue that keeps the search and the order. */
function bd_browse_url($board, $page = 0)
{
    global $context, $scripturl;
    return bd_esc($scripturl . '?action=boarddownloads' . ($board ? ';board_id=' . (int) $board : '') . ($context['bd_sort'] === 'recent' ? '' : ';sort=' . rawurlencode($context['bd_sort']))
        . ($context['bd_search'] === '' ? '' : ';q=' . rawurlencode($context['bd_search'])) . ($page ? ';page=' . (int) $page : ''));
}
/** One download: picture, name, a line about it, and the button. */
function bd_card($topic)
{
    global $context, $scripturl, $txt;
    $url = bd_esc($scripturl . '?action=boarddownloads;sa=topic;id=' . (int) $topic['id_topic']);
    $meta = array();
    if (!empty($topic['primary']))
        $meta[] = bd_esc(bd_size($topic['primary']['size']));
    // The sort order decides what else is worth showing.
    if ($context['bd_sort'] === 'popular')
        $meta[] = comma_format((int) $topic['num_views']) . ' ' . bd_esc($txt['bd_views']);
    else
        $meta[] = bd_esc(trim(strip_tags(timeformat((int) $topic[$context['bd_sort'] === 'updated' ? 'updated_time' : 'poster_time'], '%d %b %Y'))));

    echo '<article class="windowbg bd-card"><a href="', $url, '" class="bd-cover" tabindex="-1" aria-hidden="true">';
    if (!empty($topic['preview']))
        echo '<img loading="lazy" src="', bd_esc(bd_image_url($topic['preview'], 280)), '" alt="">';
    echo '</a><div class="bd-card-body"><h3><a href="', $url, '">', bd_html($topic['title']), '</a>',
        $topic['version'] === '' ? '' : ' <span class="bd-version">' . bd_esc($topic['version']) . '</span>', '</h3>';
    if ($topic['summary'] !== '')
        echo '<p>', bd_esc($topic['summary']), '</p>';
    bd_labels($topic);
    echo '<div class="bd-card-foot"><span class="bd-meta">', implode(' &middot; ', $meta), '</span>';
    if (!empty($topic['primary']))
        echo '<a class="button bd-primary" href="', bd_esc(bd_file_url($topic['primary']['id_attach'])), '" aria-label="', bd_esc($txt['bd_download']), ': ', bd_html($topic['title']), '">', bd_esc($txt['bd_download']), '</a>';
    else
        echo '<span class="bd-meta">', bd_esc($txt['bd_file_unavailable']), '</span>';
    echo '</div></div></article>';
}
/** Page links, with a gap where some are left out. */
function bd_page_links($page, $pages, $url)
{
    global $txt;
    if ($pages < 2)
        return;
    echo '<nav class="bd-pagination" aria-label="', bd_esc($txt['bd_pages']), '">';
    $last = -1;
    for ($i = 0; $i < $pages; $i++)
    {
        if ($i !== 0 && $i !== $pages - 1 && abs($i - $page) > 2)
            continue;
        if ($i > $last + 1)
            echo '<span class="bd-gap" aria-hidden="true">&hellip;</span>';
        $last = $i;
        echo '<a class="button', $page === $i ? ' active" aria-current="page' : '', '" href="', $url($i), '">', $i + 1, '</a>';
    }
    echo '</nav>';
}
function template_bd_browse()
{
    global $context, $txt, $scripturl;
    if (!empty($context['bd_no_boards']))
    {
        bd_menu(true);
        echo '<div class="windowbg bd-notice">', bd_esc($txt['bd_no_boards']), '</div>';
        return;
    }
    $filter = (int) $context['bd_board_filter'];
    bd_menu(true);

    // Tabs for switching boards. On the front page the names above each row do that.
    $tabs = array();
    foreach ($context['bd_boards'] as $board)
        if (!empty($board['total']) || (int) $board['id_board'] === $filter)
            $tabs[] = $board;
    echo '<div class="bd-bar">';
    if (!$context['bd_sections'] && count($tabs) > 1)
    {
        echo '<nav class="bd-tabs" aria-label="', bd_esc($txt['bd_filter_board']), '"><a class="button', $filter ? '' : ' active" aria-current="page', '" href="', bd_browse_url(0), '">', bd_esc($txt['bd_all']), ' <span class="bd-count">', comma_format($context['bd_total']), '</span></a>';
        foreach ($tabs as $board)
            echo '<a class="button', (int) $board['id_board'] === $filter ? ' active" aria-current="page' : '', '" href="', bd_browse_url($board['id_board']), '">', bd_html($board['name']), ' <span class="bd-count">', comma_format((int) $board['total']), '</span></a>';
        echo '</nav>';
    }
    echo '<form class="bd-search" action="', bd_esc($scripturl), '" method="get"><input type="hidden" name="action" value="boarddownloads">',
        $filter ? '<input type="hidden" name="board_id" value="' . $filter . '">' : '',
        '<input name="q" type="search" maxlength="80" value="', bd_esc($context['bd_search']), '" placeholder="', bd_esc($txt['bd_search']), '" aria-label="', bd_esc($txt['bd_search']), '">',
        '<select name="sort" aria-label="', bd_esc($txt['bd_sort']), '">';
    foreach (array('recent', 'popular', 'title', 'updated') as $sort)
        echo '<option value="', $sort, '"', $context['bd_sort'] === $sort ? ' selected' : '', '>', bd_esc($txt['bd_sort_' . $sort]), '</option>';
    echo '</select><button class="button" type="submit">', bd_esc($txt['bd_search_button']), '</button></form></div>';

    if (!$context['bd_topics'] && !$context['bd_sections'])
    {
        echo '<div class="windowbg bd-notice">', bd_esc($txt['bd_no_downloads']), '</div>';
        return;
    }
    foreach ($context['bd_sections'] as $section)
    {
        $id = 'bd_row_' . (int) $section['id_board'];
        echo '<section class="bd-section" aria-labelledby="', $id, '_name"><div class="bd-section-head"><h3 id="', $id, '_name"><a href="', bd_browse_url($section['id_board']), '" title="', bd_esc($txt['bd_see_all']), '">', bd_html($section['name']), ' <span class="bd-count">', comma_format($section['total']), '</span><span class="bd-more" aria-hidden="true">&rsaquo;</span></a></h3>',
            '<span class="bd-arrows" hidden><button type="button" class="button" data-bd-move="-1" aria-controls="', $id, '" aria-label="', bd_esc($txt['bd_row_back']), '">&lsaquo;</button><button type="button" class="button" data-bd-move="1" aria-controls="', $id, '" aria-label="', bd_esc($txt['bd_row_on']), '">&rsaquo;</button></span></div>',
            '<div class="bd-row" id="', $id, '" tabindex="0" role="group" aria-labelledby="', $id, '_name">';
        foreach ($section['topics'] as $topic)
            bd_card($topic);
        echo '</div></section>';
    }
    if ($context['bd_topics'])
    {
        echo '<div class="bd-grid">';
        foreach ($context['bd_topics'] as $topic)
            bd_card($topic);
        echo '</div>';
        bd_page_links($context['bd_page'], $context['bd_pages'], function ($page) use ($filter)
        {
            return bd_browse_url($filter, $page);
        });
    }
}
function template_bd_topic()
{
    global $context, $txt, $scripturl;
    $topic = $context['bd_topic'];
    $id = (int) $topic['id_topic'];
    bd_menu();
    // 1.3.2: title, meta and the download panel come first; screenshots follow,
    // then the full description, so visitors no longer scroll to the bottom.
    echo '<div class="cat_bar"><h3 class="catbg">', bd_html($topic['subject']), '</h3></div>',
        '<div class="windowbg bd-detail bd-topbar"><div class="bd-meta">', bd_html($topic['board_name']), ' · ',
        bd_html($topic['poster_name']), ' · ', bd_time($topic['poster_time']),
        !empty($topic['primary']) && count($topic['files']) === 1 ? ' · ' . bd_html($topic['primary']['filename']) : '', '</div>';
    bd_labels($topic);
    echo '<div class="bd-topbar-actions">';
    if (!empty($topic['primary']))
        echo '<a class="button bd-primary" href="', bd_esc(bd_file_url($topic['primary']['id_attach'])), '">',
            bd_esc($txt['bd_download']), ' · ', bd_esc(bd_size($topic['primary']['size'])), '</a>';
    echo '<a class="button" href="', bd_esc($scripturl . '?topic=' . $id . '.0'), '">', bd_esc($txt['bd_discussion']), '</a>';
    if (!empty($context['bd_admin']))
        echo '<a class="button" href="', bd_esc($scripturl . '?action=boarddownloads;sa=manage;id=' . $id), '">', bd_esc($txt['bd_manage_files']), '</a>';
    echo '</div></div>';

    // The button above is enough when there's only one file.
    if (empty($topic['files']))
        echo '<div class="windowbg bd-notice">', bd_esc($txt['bd_file_unavailable']), '</div>';
    elseif (count($topic['files']) > 1)
    {
        echo '<div class="cat_bar"><h3 class="catbg">', bd_esc($txt['bd_available_files']), '</h3></div>';
        echo '<div class="bd-files">';
        foreach ($topic['files'] as $file)
            echo '<div class="windowbg bd-file"><div><strong>', bd_html($file['filename']), '</strong><div class="bd-meta">',
                bd_esc(bd_size($file['size'])), ' · ', bd_esc(strtoupper($file['fileext'])), '</div></div>',
                '<a class="button', $topic['primary'] && (int) $topic['primary']['id_attach'] === (int) $file['id_attach'] ? ' bd-primary' : '',
                '" href="', bd_esc(bd_file_url($file['id_attach'])), '">', bd_esc($txt['bd_download']), '</a></div>';
        echo '</div>';
    }

    if (!empty($topic['screenshots']))
    {
        echo '<div class="cat_bar"><h3 class="catbg">', bd_esc($txt['bd_screenshots']), '</h3></div><div class="bd-screenshots">';
        foreach ($topic['screenshots'] as $file)
        {
            $url = bd_file_url($file['id_attach']) . ';image';
            echo '<a href="', bd_esc($url), '"><img loading="lazy" src="', bd_esc(bd_image_url($file, 140)), '" alt="',
                bd_html($txt['bd_screenshot_alt'] . ': ' . $file['filename']), '"></a>';
        }
        echo '</div>';
    }

    echo '<article class="windowbg bd-detail"><div class="bd-content">', $topic['body_html'], '</div></article>';

    if (!empty($topic['related']))
    {
        echo '<section class="windowbg bd-related"><h3>', bd_esc($txt['bd_related']), '</h3><ul>';
        foreach ($topic['related'] as $related)
            if (is_array($related) && isset($related['text'], $related['url'])
                && is_string($related['text']) && is_string($related['url'])
                && strpos($related['url'], $scripturl) === 0)
                echo '<li><a href="', bd_esc($related['url']), '">', bd_html($related['text']), '</a></li>';
        echo '</ul></section>';
    }
}
function template_bd_manage()
{
    global $context, $txt, $scripturl;
    $topic = $context['bd_manage_topic'];
    $selected = array_keys($context['bd_manage_choice']['files']);
    $primary = $context['bd_manage_choice']['primary'] ? (int) $context['bd_manage_choice']['primary']['id_attach'] : 0;
    bd_menu();
    echo '<div class="cat_bar"><h3 class="catbg">', bd_esc($txt['bd_manage_files']), ': ', bd_html($topic['subject']), '</h3></div>',
        '<p class="description">', bd_esc($txt['bd_manage_help']), '</p>',
        '<form class="windowbg bd-adminform" action="', bd_esc($scripturl . '?action=boarddownloads;sa=manage;id=' . (int) $topic['id_topic']), '" method="post">';
    if (!$context['bd_manage_files'])
        echo '<p>', bd_esc($txt['bd_no_attachments']), '</p>';
    foreach ($context['bd_manage_files'] as $file)
    {
        $id = (int) $file['id_attach'];
        if (empty($file['is_download']))
        {
            echo '<p class="bd-meta">', bd_html($file['filename']), ' (', bd_esc($txt['bd_not_downloadable']), ')</p>';
            continue;
        }
        echo '<div class="bd-file bd-manage-row"><label><input type="checkbox" name="files[]" value="', $id, '"',
            in_array($id, $selected, true) ? ' checked' : '', '> ', bd_html($file['filename']), ' (', bd_esc(bd_size($file['size'])), ')</label>',
            '<label><input type="radio" name="primary" value="', $id, '"', $primary === $id ? ' checked' : '', '> ', bd_esc($txt['bd_primary']), '</label></div>';
    }
    echo '<input type="hidden" name="', bd_esc($context['session_var']), '" value="', bd_esc($context['session_id']), '">',
        '<p><button type="submit" class="button">', bd_esc($txt['bd_save']), '</button></p></form>';
}
