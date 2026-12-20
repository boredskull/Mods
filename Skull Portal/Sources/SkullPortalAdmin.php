<?php
/** Skull Portal 1.2.0: administration and credits. */
if (!defined('SMF')) die('No direct access');

function skullportal_credits()
{
    global $context;

    $context['copyrights']['mods'][] = 'Skull Portal 1.2.0 <a href="https://boredskull.net/">BoredSkull</a> &copy; 2026';
}

function skullportal_presets()
{
    return array(
        'classic'=>array('label'=>'Classic sidebars','widths'=>array(1,3,1),'map'=>array('welcome'=>'left','navigation'=>'left','stats'=>'right')),
        'nine'=>array('label'=>'Nine zone','widths'=>array(1,2,1),'map'=>array('welcome'=>'top_left','navigation'=>'left','stats'=>'bottom_right')),
        'dashboard'=>array('label'=>'Dashboard','widths'=>array(1,1,1),'map'=>array('welcome'=>'top','navigation'=>'left','stats'=>'right')),
        'magazine'=>array('label'=>'Magazine','widths'=>array(1,4,1),'map'=>array('welcome'=>'top','navigation'=>'left','stats'=>'bottom')),
        'minimal'=>array('label'=>'Minimalist','widths'=>array(1,4,1),'map'=>array('welcome'=>'centre','navigation'=>'centre','stats'=>'bottom')),
        'left'=>array('label'=>'Left sidebar','widths'=>array(1,4,1),'map'=>array('welcome'=>'left','navigation'=>'left','stats'=>'centre')),
    );
}

/** Run after every change: the forum's pages only look for blocks when there are some. */
function skullportal_changed()
{
    global $smcFunc;
    $request = $smcFunc['db_query']('', 'SELECT COUNT(*) AS total FROM {db_prefix}skullportal_blocks WHERE enabled = {int:yes} AND display_on != {string:portal} AND COALESCE(forum_position, position) != {string:disabled}',
        array('yes' => 1, 'portal' => 'portal', 'disabled' => 'disabled'));
    $row = $smcFunc['db_fetch_assoc']($request);
    $smcFunc['db_free_result']($request);
    updateSettings(array('skullportal_forum_blocks' => $row['total'] > 0 ? (int) $row['total'] : 'no'));
    cache_put_data('skullportal_portal', null);
    cache_put_data('skullportal_forum', null);
}

/** Shorten a title by characters, counting emoji at the length they're stored in and never cutting one in half. */
function skullportal_cut($title, $length)
{
    global $smcFunc;
    if (isset($smcFunc['fix_utf8mb4'])) $title = $smcFunc['fix_utf8mb4']($title);
    return mb_strlen($title, 'UTF-8') <= $length ? $title : preg_replace('~&#?\d{0,7}$~', '', mb_substr($title, 0, $length, 'UTF-8'));
}

function skullportal_admin()
{
    global $context, $txt, $smcFunc, $modSettings, $scripturl, $sourcedir;
    isAllowedTo('admin_forum');
    require_once($sourcedir . '/SkullPortal-Blocks.php');
    loadLanguage('SkullPortal');
    loadTemplate('SkullPortalAdmin');
    loadCSSFile('skullportal_admin.css', array('default_theme'=>true,'minimize'=>false,'seed'=>'sp120'), 'skullportal_admin');
    loadJavaScriptFile('skullportal_admin.js', array('default_theme'=>true,'defer'=>true,'minimize'=>false,'seed'=>'sp120'), 'skullportal_admin');
    $context['page_title'] = $txt['skullportal_admin'];
    $context['sub_template'] = 'skullportal_admin';
    $context['skullportal_admin_url'] = $scripturl . '?action=admin;area=skullportal';
    $context['skullportal_types'] = skullportal_types();
    $context['skullportal_edit'] = null;
    $surface = ($_GET['surface'] ?? '') === 'forum' ? 'forum' : 'portal';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') $surface = ($_POST['surface'] ?? '') === 'forum' ? 'forum' : 'portal';
    $context['skullportal_surface'] = $surface;
    $positionField = $surface === 'forum' ? 'forum_position' : 'position';
    $orderField = $surface === 'forum' ? 'forum_sort_order' : 'sort_order';
    $returnUrl = 'action=admin;area=skullportal;surface=' . $surface;
    $context['skullportal_groups'] = array();
    $groupRequest = $smcFunc['db_query']('', 'SELECT id_group, group_name FROM {db_prefix}membergroups WHERE id_group > {int:min} ORDER BY group_name', array('min' => 0));
    while ($group = $smcFunc['db_fetch_assoc']($groupRequest))
        $context['skullportal_groups'][(int) $group['id_group']] = $group['group_name'];
    $smcFunc['db_free_result']($groupRequest);
    $op = isset($_REQUEST['spop']) && is_string($_REQUEST['spop']) ? $_REQUEST['spop'] : '';

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST')
    {
        checkSession('post');
        validateToken('skullportal', 'post');
        if ($op === 'settings')
        {
            $enabled = empty($_POST['portal_enabled']) ? '0' : '1';
            $homepage = $enabled === '1' && !empty($_POST['portal_homepage']);
            $previous = (string) ($modSettings['skullportal_previous_default_action'] ?? '');
            $currentDefault = (string) ($modSettings['integrate_default_action'] ?? '');
            if ($homepage && $currentDefault !== 'skullportal_main') $previous = $currentDefault;
            if (!$homepage && $currentDefault !== 'skullportal_main') $previous = $currentDefault;
            updateSettings(array(
                'skullportal_previous_default_action' => $previous,
                'skullportal_enabled' => $enabled,
                'skullportal_homepage' => $homepage ? '1' : '0',
                // SMF's native default-action dispatcher; restore on disable.
                'integrate_default_action' => $homepage ? 'skullportal_main' : ($currentDefault === 'skullportal_main' ? $previous : $currentDefault),
            ));
            redirectexit($returnUrl);
        }
        if ($op === 'save')
        {
            $id = max(0, (int) ($_POST['id_block'] ?? 0));
            $type = (string) ($_POST['block_type'] ?? '');
            if (!isset($context['skullportal_types'][$type])) fatal_lang_error('skullportal_invalid_type', false);
            $title = trim((string) ($_POST['title'] ?? ''));
            $title = skullportal_cut($title, 150);
            if ($title === '') $title = $context['skullportal_types'][$type]['label'];
            $position = (string) ($_POST['position'] ?? 'centre');
            if (!isset(skullportal_zones(true)[$position])) $position = 'centre';
            $forumPosition = (string) ($_POST['forum_position'] ?? $position);
            if (!isset(skullportal_zones(true)[$forumPosition])) $forumPosition = 'centre';
            $display_on = (string) ($_POST['display_on'] ?? 'both');
            if (!in_array($display_on, array('portal', 'forum', 'both'), true)) $display_on = 'both';
            $visibility = (string) ($_POST['visibility'] ?? '');
            if (!in_array($visibility, array('everyone', 'members', 'guests'), true))
            {
                $groupID = strpos($visibility, 'group:') === 0 ? (int) substr($visibility, 6) : 0;
                if ($visibility !== 'group:' . $groupID || !isset($context['skullportal_groups'][$groupID]))
                    fatal_lang_error('skullportal_invalid_audience', false);
            }
            $content = (string) ($_POST['content'] ?? '');
            if ($type === 'welcome')
            {
                $options = array();
                foreach (array_keys(skullportal_welcome_options(array())) as $option)
                    $options[$option] = !empty($_POST['welcome_options'])
                        && is_array($_POST['welcome_options'])
                        && !empty($_POST['welcome_options'][$option]);
                $content = json_encode(array('welcome_options' => $options));
            }
            if (strlen($content) > 200000) fatal_error('Block content is too large.', false);
            // Only validated hexadecimal colours are accepted. Empty = theme default.
            $style = array();
            $submittedStyle = isset($_POST['style']) && is_array($_POST['style']) ? $_POST['style'] : array();
            foreach (array('header_bg', 'header_text', 'body_bg', 'body_text', 'border') as $styleKey)
            {
                $value = trim((string) ($submittedStyle[$styleKey] ?? ''));
                if ($value !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/D', $value))
                    fatal_lang_error('skullportal_invalid_colour', false);
                $style[$styleKey] = $value;
            }
            $radius = (string) ($submittedStyle['radius'] ?? 'theme');
            if (!in_array($radius, array('theme', 'square', 'small', 'rounded'), true))
                $radius = 'theme';
            $style['radius'] = $radius;
            $style['span'] = max(1,min(3,(int) ($submittedStyle['span'] ?? 1)));
            $style['min_height'] = max(0,min(1200,(int) ($submittedStyle['min_height'] ?? 0)));
            $style['collapse'] = in_array($submittedStyle['collapse'] ?? '',array('open','closed'),true) ? $submittedStyle['collapse'] : 'none';
            $icon = is_string($submittedStyle['icon'] ?? null) ? $submittedStyle['icon'] : '';
            $style['icon'] = isset(skullportal_icons()[$icon]) ? $icon : '';
            $style['title_url'] = skullportal_title_url($submittedStyle['title_url'] ?? '');
            if (!empty($submittedStyle['title_url']) && $style['title_url'] === '') fatal_error('Enter a safe HTTP(S) or forum-relative title link.',false);
            $styleSettings = json_encode($style);
            $params = array(
                'title' => $title, 'type' => $type, 'content' => $content, 'position' => $position,
                'sort' => max(-99999, min(99999, (int) ($_POST['sort_order'] ?? 0))),
                'forum_position' => $forumPosition, 'forum_sort_order' => max(-99999,min(99999,(int) ($_POST['forum_sort_order'] ?? $_POST['sort_order'] ?? 0))),
                'display_on' => $display_on, 'visibility' => $visibility, 'enabled' => empty($_POST['enabled']) ? 0 : 1,
                'show_title' => empty($_POST['show_title']) ? 0 : 1,
                'style_settings' => $styleSettings,
            );
            if ($id > 0)
            {
                // Prevent a forged POST from overwriting a block belonging to
                // an unavailable integration provider.
                $existingRequest = $smcFunc['db_query']('',
                    'SELECT block_type FROM {db_prefix}skullportal_blocks WHERE id_block={int:id} LIMIT 1',
                    array('id' => $id));
                $existing = $smcFunc['db_fetch_assoc']($existingRequest);
                $smcFunc['db_free_result']($existingRequest);
                if (!$existing) fatal_lang_error('skullportal_invalid_block', false);
                if (!isset($context['skullportal_types'][$existing['block_type']]))
                    fatal_lang_error('skullportal_invalid_type', false);
                $params['id'] = $id;
                $smcFunc['db_query']('', 'UPDATE {db_prefix}skullportal_blocks SET
                    title={string:title}, block_type={string:type}, content={string:content},
                    position={string:position}, display_on={string:display_on}, sort_order={int:sort}, visibility={string:visibility},
                    enabled={int:enabled}, show_title={int:show_title}, style_settings={string:style_settings}, forum_position={string:forum_position}, forum_sort_order={int:forum_sort_order}
                    WHERE id_block={int:id}', $params);
            }
            else
            {
                $smcFunc['db_insert']('insert', '{db_prefix}skullportal_blocks',
                    array('title' => 'string', 'block_type' => 'string', 'content' => 'string',
                        'position' => 'string', 'display_on' => 'string', 'sort_order' => 'int', 'visibility' => 'string',
                        'enabled' => 'int', 'show_title' => 'int', 'style_settings' => 'string', 'forum_position'=>'string','forum_sort_order'=>'int'),
                    array(array(
                        $params['title'], $params['type'], $params['content'],
                        $params['position'], $params['display_on'], $params['sort'],
                        $params['visibility'], $params['enabled'], $params['show_title'], $params['style_settings'], $params['forum_position'], $params['forum_sort_order']
                    )), array('id_block'));
            }
            skullportal_changed();
            redirectexit($returnUrl);
        }
        if ($op === 'duplicate')
        {
            $id = max(0, (int) ($_POST['id_block'] ?? 0));
            $request = $smcFunc['db_query']('', 'SELECT title, block_type, content, position, display_on, sort_order, visibility, enabled, show_title, style_settings, forum_position, forum_sort_order FROM {db_prefix}skullportal_blocks WHERE id_block={int:id}', array('id' => $id));
            $block = $smcFunc['db_fetch_assoc']($request);
            $smcFunc['db_free_result']($request);
            if ($block && isset($context['skullportal_types'][$block['block_type']]))
                $smcFunc['db_insert']('insert', '{db_prefix}skullportal_blocks',
                    array('title'=>'string','block_type'=>'string','content'=>'string','position'=>'string','display_on'=>'string','sort_order'=>'int','visibility'=>'string','enabled'=>'int','show_title'=>'int','style_settings'=>'string','forum_position'=>'string','forum_sort_order'=>'int'),
                    array(array(skullportal_cut($block['title'], 143) . ' (copy)',$block['block_type'],$block['content'],$block['position'],$block['display_on'],(int)$block['sort_order']+1,$block['visibility'],0,(int)$block['show_title'],$block['style_settings'],$block['forum_position'] ?? $block['position'],(int)($block['forum_sort_order'] ?? $block['sort_order'])+1)), array('id_block'));
            skullportal_changed();
            redirectexit($returnUrl);
        }
        if ($op === 'reorder')
        {
            // Scope edits to blocks available on this surface and to installed providers.
            $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? $_POST['ids'] : array();
            $valid = array();
            $check = $smcFunc['db_query']('', 'SELECT id_block, block_type, {raw:position_field} AS pos, {raw:order_field} AS sort FROM {db_prefix}skullportal_blocks WHERE display_on IN ({array_string:scope})', array('scope'=>array('both',$surface),'position_field'=>$positionField,'order_field'=>$orderField));
            while ($r = $smcFunc['db_fetch_assoc']($check))
                if (isset($context['skullportal_types'][$r['block_type']])) $valid[(int)$r['id_block']] = $r['pos'] . ':' . $r['sort'];
            $smcFunc['db_free_result']($check);
            $order = array_fill_keys(array_keys(skullportal_zones(true)),0);
            foreach ($ids as $position => $list)
            {
                if (!isset($order[$position]) || !is_array($list)) continue;
                foreach ($list as $rawId)
                {
                    if (!is_scalar($rawId)) continue;
                    $id = (int)$rawId;
                    if (!isset($valid[$id])) continue;
                    $sort = $order[$position]++;
                    // Only the ones that moved.
                    if ($valid[$id] !== $position . ':' . $sort)
                        $smcFunc['db_query']('', 'UPDATE {db_prefix}skullportal_blocks SET {raw:position_field}={string:pos}, {raw:order_field}={int:sort} WHERE id_block={int:id}', array('position_field'=>$positionField,'order_field'=>$orderField,'pos'=>$position,'sort'=>$sort,'id'=>$id));
                    unset($valid[$id]);
                }
            }
            skullportal_changed();
            redirectexit($returnUrl);
        }
        if ($op === 'gridsettings')
        {
            $layout = skullportal_layout_normalise($_POST['grid'] ?? array());
            updateSettings(array('skullportal_layout_' . $surface => json_encode($layout)));
            skullportal_changed();
            redirectexit($returnUrl);
        }
        if ($op === 'layout')
        {
            $presets = skullportal_presets();
            $key = is_string($_POST['layout'] ?? null) ? $_POST['layout'] : '';
            if (isset($presets[$key]))
            {
                $preset = $presets[$key];
                $layout = skullportal_layout_defaults();
                foreach ($layout['widths'] as $row => $width) $layout['widths'][$row] = $preset['widths'];
                updateSettings(array('skullportal_layout_' . $surface => json_encode($layout)));
                // Never move parked blocks or unrelated extension blocks.
                foreach ($preset['map'] as $type=>$position)
                    $smcFunc['db_query']('', 'UPDATE {db_prefix}skullportal_blocks SET {raw:position_field}={string:pos} WHERE block_type={string:type} AND display_on IN ({array_string:scope}) AND {raw:position_field} != {string:disabled}',array('position_field'=>$positionField,'pos'=>$position,'type'=>$type,'scope'=>array('both',$surface),'disabled'=>'disabled'));
            }
            skullportal_changed();
            redirectexit($returnUrl);
        }
        if ($op === 'delete')
        {
            $id = max(0, (int) ($_POST['id_block'] ?? 0));
            if ($id) $smcFunc['db_query']('', 'DELETE FROM {db_prefix}skullportal_blocks WHERE id_block={int:id}', array('id' => $id));
            skullportal_changed();
            redirectexit($returnUrl);
        }
    }

    if ($op === 'edit')
    {
        $id = max(0, (int) ($_GET['id'] ?? 0));
        if ($id)
        {
            $request = $smcFunc['db_query']('', 'SELECT id_block, title, block_type, content, position,
                sort_order, visibility, enabled, show_title, display_on, style_settings, forum_position, forum_sort_order FROM {db_prefix}skullportal_blocks
                WHERE id_block={int:id} LIMIT 1', array('id' => $id));
            $context['skullportal_edit'] = $smcFunc['db_fetch_assoc']($request);
            $smcFunc['db_free_result']($request);
            if (!$context['skullportal_edit']) fatal_lang_error('skullportal_invalid_block', false);
            // Do not expose saved blocks whose optional provider is unavailable,
            // including via a manually constructed administrator edit URL.
            if (!isset($context['skullportal_types'][$context['skullportal_edit']['block_type']]))
                fatal_lang_error('skullportal_invalid_type', false);
        }
        else
            $context['skullportal_edit'] = array('id_block' => 0, 'title' => '', 'block_type' => 'bbc',
                'content' => '', 'position' => 'centre', 'sort_order' => 0,
                'visibility' => 'everyone', 'display_on' => 'both', 'enabled' => 1, 'show_title' => 1, 'style_settings' => '', 'forum_position'=>'centre','forum_sort_order'=>0);
    }
    $context['skullportal_rows'] = array();
    $request = $smcFunc['db_query']('', 'SELECT id_block, title, block_type, position, sort_order,
        visibility, enabled, display_on, forum_position, forum_sort_order FROM {db_prefix}skullportal_blocks ORDER BY position, sort_order, id_block', array());
    while ($row = $smcFunc['db_fetch_assoc']($request))
    {
        // Keep unavailable provider blocks in the database for reinstalls,
        // but never expose their controls while the provider is absent.
        if (isset($context['skullportal_types'][$row['block_type']]))
            $context['skullportal_rows'][] = $row;
    }
    $smcFunc['db_free_result']($request);
    $context['skullportal_layout'] = skullportal_layout($surface);
    $context['skullportal_arrange_rows'] = array_values(array_filter($context['skullportal_rows'],function($row) use ($surface) { return in_array($row['display_on'],array('both',$surface),true); }));
    usort($context['skullportal_arrange_rows'],function($a,$b) use ($orderField) { return ((int)$a[$orderField] <=> (int)$b[$orderField]) ?: ((int)$a['id_block'] <=> (int)$b['id_block']); });
    createToken('skullportal', 'post');
}
