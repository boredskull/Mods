<?php
/** BoredSkull Topic Tags & Prefixes display templates. ISC. */
if (!defined('SMF'))
    die('No direct access');

function tp_e($s) { return BoredTopicTags_Display::e($s); }

function template_tp_admin_tabs()
{
    global $scripturl;
    echo '<div class="tp-nav"><a class="button" href="', $scripturl, '?action=admin;area=topiclabels">Settings</a> ',
        '<a class="button" href="', $scripturl, '?action=admin;area=topiclabels;sa=prefixes">Manage prefixes</a> ',
        '<a class="button" href="', $scripturl, '?action=admin;area=topiclabels;sa=tags">Manage tags</a> ',
        '<a class="button" href="', $scripturl, '?action=topiclabels">View tag browser</a></div>';
}

function template_tp_admin_settings()
{
    global $context, $scripturl;
    template_tp_admin_tabs();
    echo '<div class="cat_bar"><h3 class="catbg">Topic tags & prefixes settings</h3></div>',
        '<form class="windowbg tp-block" method="post" action="', $scripturl, '?action=admin;area=topiclabels">';
    $options = array('enabled' => array('tp_enabled', 'Enable the modification'),
        'tags_enabled' => array('tp_tags_enabled', 'Enable topic tags'),
        'prefixes_enabled' => array('tp_prefixes_enabled', 'Enable topic prefixes'),
        'follow_enabled' => array('tp_follow_enabled', 'Allow tag subscriptions'),
        'member_tags' => array('tp_member_tags', 'Let members create new tags (otherwise existing tags only)'));
    foreach ($options as $field => $detail)
        echo '<p><label><input type="checkbox" name="', $field, '" value="1"', BoredTopicTags::setting($detail[0], 1) ? ' checked' : '', '> ', tp_e($detail[1]), '</label></p>';
    echo '<p><label for="tp-max"><strong>Maximum tags per topic</strong></label><br>',
        '<input type="number" name="max_tags" id="tp-max" min="1" max="12" value="', (int) BoredTopicTags::setting('tp_max_tags', 5), '"></p>',
        '<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">',
        '<button class="button" name="tp_save_settings" value="1" type="submit">Save settings</button></form>';
}

function template_tp_admin_prefixes()
{
    global $context, $scripturl;
    $tp = $context['tp'];
    template_tp_admin_tabs();
    echo '<div class="cat_bar"><h3 class="catbg">Coloured topic prefixes</h3></div>',
        '<div class="windowbg tp-block"><table class="table_grid tp-admin-table"><thead><tr><th>Name</th><th>Colour</th><th>Boards</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($tp['prefixes'] as $p)
        echo '<tr><td>', tp_e($p['name']), '</td><td>', BoredTopicTags_Display::renderPrefix($p), '</td><td>', tp_e($p['board_ids'] === '' ? 'All boards' : $p['board_ids']), '</td>',
            '<td>', $p['enabled'] ? 'Enabled' : 'Disabled', '</td><td><a href="', $scripturl, '?action=admin;area=topiclabels;sa=prefixes;edit=', (int) $p['id_prefix'], '">Edit</a></td></tr>';
    echo '</tbody></table></div>';
    $p = $tp['edit'];
    echo '<div class="cat_bar"><h3 class="catbg">', $p ? 'Edit prefix' : 'Add prefix', '</h3></div>',
        '<form class="windowbg tp-block" method="post" action="', $scripturl, '?action=admin;area=topiclabels;sa=prefixes">',
        '<input type="hidden" name="id_prefix" value="', $p ? (int) $p['id_prefix'] : 0, '">',
        '<p><label>Name<br><input type="text" required name="name" maxlength="40" value="', $p ? tp_e($p['name']) : '', '"></label></p>',
        '<p><label>Colour<br><input type="color" name="color" value="', $p ? tp_e($p['color']) : '#3779ad', '"></label></p>',
        '<p><label>Allowed board IDs (comma-separated, blank means all boards)<br><input type="text" class="tp-long-input" name="boards" value="', $p ? tp_e($p['board_ids']) : '', '"></label></p>',
        '<p><label>Sort order<br><input type="number" name="sort_order" min="0" max="10000" value="', $p ? (int) $p['sort_order'] : 0, '"></label></p>',
        '<p><label><input type="checkbox" name="prefix_enabled" value="1"', !$p || $p['enabled'] ? ' checked' : '', '> Enabled</label></p>',
        '<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">',
        '<button class="button" type="submit" name="tp_save_prefix" value="1">Save prefix</button>';
    if ($p)
        echo ' <button class="button" name="tp_delete_prefix" value="1" type="submit" onclick="return confirm(\'Delete this prefix from every topic?\')">Delete prefix</button>';
    echo '</form>';
}

function template_tp_admin_tags()
{
    global $context, $scripturl;
    template_tp_admin_tabs();
    echo '<div class="cat_bar"><h3 class="catbg">Manage tags</h3></div>',
        '<div class="windowbg tp-block"><p>The first 300 tags are shown alphabetically. Renaming a tag keeps its URL unchanged.</p>',
        '<table class="table_grid tp-admin-table"><thead><tr><th>Tag</th><th>Slug</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
    foreach ($context['tp']['tags'] as $tag)
    {
        echo '<tr><td>', tp_e($tag['name']), '</td><td>', tp_e($tag['slug']), '</td><td>', $tag['enabled'] ? 'Enabled' : 'Disabled', '</td><td>',
            '<form class="tp-inline-form" method="post" action="', $scripturl, '?action=admin;area=topiclabels;sa=tags">',
            '<input type="hidden" name="id_tag" value="', (int) $tag['id_tag'], '">',
            '<input type="text" name="name" maxlength="30" aria-label="New tag name" value="', tp_e($tag['name']), '">',
            '<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">',
            '<button class="button" name="tp_tag_action" value="rename">Rename</button> ',
            '<button class="button" name="tp_tag_action" value="', $tag['enabled'] ? 'disable' : 'enable', '">', $tag['enabled'] ? 'Disable' : 'Enable', '</button> ',
            '<button class="button" name="tp_tag_action" value="delete" onclick="return confirm(\'Delete this tag, its topic assignments and subscriptions?\')">Delete</button></form></td></tr>';
    }
    echo '</tbody></table></div>';
}
