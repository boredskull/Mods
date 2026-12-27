<?php
/**
 * Skull Portal 1.2.1 - BoredSkull. ISC License.
 * Loads and shows blocks, on the portal and on the forum's pages.
 * Public extension hooks: integrate_skullportal_blocks(&$types),
 * integrate_skullportal_block_output(&$html, $block, $page).
 * Registry entry: ['label'=>string, 'render'=>callable, 'active'=>callable, 'visible'=>optional callable].
 * A registered render callback receives (array $block) and RETURNS trusted HTML.
 * Integration authors must enforce their own access permissions and HTML escaping.
 */
if (!defined('SMF')) die('No direct access');

/** SMF stores emoji as codes such as &#128293; where the database can't hold them. */
function skullportal_esc($value)
{
    return preg_replace('~&amp;(#\d{5,7};)~', '&$1', htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

/** Fixed, shared layout vocabulary. Disabled is a per-surface holding area. */
function skullportal_zones($holding = false)
{
    $zones = array('top_left'=>'Top Left','top'=>'Top','top_right'=>'Top Right',
        'left'=>'Left','centre'=>'Centre','right'=>'Right',
        'bottom_left'=>'Bottom Left','bottom'=>'Bottom','bottom_right'=>'Bottom Right');
    if ($holding) $zones['disabled'] = 'Disabled blocks';
    return $zones;
}

function skullportal_rows()
{
    return array('top'=>array('top_left','top','top_right'), 'middle'=>array('left','centre','right'), 'bottom'=>array('bottom_left','bottom','bottom_right'));
}

function skullportal_layout_defaults()
{
    return array('widths'=>array('top'=>array(1, 3, 1), 'middle'=>array(1, 3, 1), 'bottom'=>array(1, 3, 1)), 'hidden'=>array());
}

function skullportal_layout_normalise($data)
{
    $result = skullportal_layout_defaults();
    if (!is_array($data)) return $result;
    foreach ($result['widths'] as $row => $widths)
        foreach ($widths as $i => $default)
            if (isset($data['widths'][$row][$i]) && is_scalar($data['widths'][$row][$i]) && is_numeric($data['widths'][$row][$i]))
                $result['widths'][$row][$i] = max(1, min(12, (int) $data['widths'][$row][$i]));
    foreach (skullportal_zones() as $zone => $label)
        if (isset($data['hidden']) && is_array($data['hidden']) && in_array($zone, $data['hidden'], true)) $result['hidden'][] = $zone;
    return $result;
}

function skullportal_layout($page)
{
    global $modSettings;
    $key = $page === 'forum' ? 'skullportal_layout_forum' : 'skullportal_layout_portal';
    return skullportal_layout_normalise(json_decode((string) ($modSettings[$key] ?? ''), true));
}

function skullportal_style_options($block)
{
    static $known = array();
    $key = (string) ($block['style_settings'] ?? '');
    if (isset($known[$key])) return $known[$key];
    $style = json_decode((string) ($block['style_settings'] ?? ''), true);
    if (!is_array($style)) $style = array();
    return $known[$key] = array('span'=>max(1,min(3,(int) ($style['span'] ?? 1))),
        'min_height'=>max(0,min(1200,(int) ($style['min_height'] ?? 0))),
        'collapse'=>in_array($style['collapse'] ?? '', array('open','closed'),true) ? $style['collapse'] : 'none',
        'icon'=>isset(skullportal_icons()[$style['icon'] ?? '']) ? $style['icon'] : '',
        'title_url'=>skullportal_title_url($style['title_url'] ?? ''));
}

function skullportal_icons()
{
    return array('home'=>'⌂','star'=>'★','info'=>'ℹ','clock'=>'◷','chat'=>'▤','calendar'=>'▦','download'=>'↓','link'=>'↗','heart'=>'♥','check'=>'✓');
}

function skullportal_title_url($url)
{
    if (!is_string($url)) return '';
    $url = trim($url);
    if ($url === '' || strlen($url) > 1000 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) return '';
    // A forum-relative query/path or an absolute HTTP(S) URL, never a script scheme or protocol-relative URL.
    if (preg_match('~^(?:\?(?!/)|/(?!/)|index\.php(?:[?/#]|$)|#)~i', $url)) return $url;
    if (filter_var($url,FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($url,PHP_URL_SCHEME)),array('http','https'),true)) return $url;
    return '';
}

/** Styles for the blocks, and the script only when one of them can be collapsed. */
function skullportal_assets($columns = array())
{
    loadCSSFile('skullportal.css', array('default_theme'=>true,'minimize'=>false,'seed'=>'sp120'), 'skullportal');
    foreach ($columns as $blocks)
        foreach ($blocks as $block)
            if (!empty($block['show_title']) && skullportal_style_options($block)['collapse'] !== 'none')
                return loadJavaScriptFile('skullportal.js', array('default_theme'=>true,'defer'=>true,'minimize'=>false,'seed'=>'sp120'), 'skullportal');
}

/** Other mods are only asked for their blocks when $extensions is true. */
function skullportal_types($extensions = true)
{
    $types = array(
        'bbc' => array('label' => 'BBCode', 'render' => 'skullportal_render_bbc'),
        'text' => array('label' => 'Plain text', 'render' => 'skullportal_render_text'),
        'html' => array('label' => 'HTML (trusted admin)', 'render' => 'skullportal_render_html'),
        'welcome' => array('label' => 'Welcome', 'render' => 'skullportal_render_welcome'),
        'stats' => array('label' => 'Forum statistics', 'render' => 'skullportal_render_stats'),
        'navigation' => array('label' => 'Navigation links', 'render' => 'skullportal_render_navigation'),
    );
    if (!$extensions) return $types;
    // Providers register themselves. Never hard-code ecosystem blocks: if the
    // provider hook is gone, its block type disappears from the admin and site.
    $native = $types;
    call_integration_hook('integrate_skullportal_blocks', array(&$types));
    // Built-ins are not replaceable by optional integrations.
    foreach ($native as $key => $definition) $types[$key] = $definition;
    $builtins = array('bbc', 'text', 'html', 'welcome', 'stats', 'navigation');
    foreach ($types as $id => $type)
    {
        if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{0,59}$/', $id) || !is_array($type)
            || empty($type['label']) || !isset($type['render']) || !is_callable($type['render']))
            unset($types[$id]);
        // Every extension must explicitly confirm that its provider is active.
        // Hook registration by itself is not evidence that a mod is enabled.
        elseif (!in_array($id, $builtins, true))
        {
            if (!isset($type['active']) || !is_callable($type['active']))
            {
                unset($types[$id]);
                continue;
            }
            try { if (!call_user_func($type['active'])) unset($types[$id]); }
            catch (Throwable $exception) { unset($types[$id]); }
        }
    }
    return $types;
}

/** BBCode only: HTML is shown as text, the way posts show it. HTML has a block type of its own. */
function skullportal_render_bbc($block)
{
    global $sourcedir;
    // [html] would let markup back in.
    $content = (string) $block['content'];
    while (preg_match('~\[/?html\]~i', $content))
        $content = preg_replace('~\[/?html\]~i', '', $content);
    $content = skullportal_esc($content);
    // SMF cleans link addresses when a post is saved. That code is only loaded when a link isn't an ordinary one.
    if (preg_match('~\[(?:i?url|ftp)\b~i', $content) && strpos(str_ireplace(array('http://', 'https://', 'mailto:'), '', $content), ':') !== false)
    {
        require_once($sourcedir . '/Subs-Post.php');
        fixTags($content);
    }
    return parse_bbc($content, true, 'skullportal' . $block['id_block']);
}

function skullportal_render_text($block)
{
    return nl2br(skullportal_esc($block['content']));
}

function skullportal_render_html($block)
{
    // The editor is restricted to admin_forum; do not use this for untrusted input.
    return $block['content'];
}

/**
 * Welcome is a self-contained member information block. The content field is
 * reserved for JSON display preferences, never custom HTML/BBCode.
 * Existing free-form content from older release candidates is ignored.
 */
function skullportal_welcome_options($block)
{
    $defaults = array('avatar' => true, 'name' => true, 'group' => true,
        'stars' => true, 'posts' => true, 'unread' => true,
        'replies' => true, 'profile' => true, 'account' => true, 'logout' => true);
    $raw = json_decode((string) ($block['content'] ?? ''), true);
    if (!is_array($raw) || !isset($raw['welcome_options']) || !is_array($raw['welcome_options']))
        return $defaults;
    foreach ($defaults as $key => $value)
        if (array_key_exists($key, $raw['welcome_options']))
            $defaults[$key] = (bool) $raw['welcome_options'][$key];
    return $defaults;
}

function skullportal_render_welcome($block)
{
    global $user_info, $user_settings, $scripturl, $txt, $modSettings, $context;

    skullportal_labels();
    $options = skullportal_welcome_options($block);
    if (!empty($user_info['is_guest']))
    {
        $html = '<div class="skullportal-welcome"><p>'
            . skullportal_esc($txt['skullportal_guest_welcome'])
            . '</p><div class="skullportal-member-links"><a href="'
            . skullportal_esc($scripturl . '?action=login') . '">'
            . skullportal_esc($txt['login'] ?? 'Log in') . '</a>';
        // SMF disables registration using registration_method = 3.
        if ((int) ($modSettings['registration_method'] ?? 0) !== 3)
            $html .= '<a href="' . skullportal_esc($scripturl . '?action=register') . '">'
                . skullportal_esc($txt['register'] ?? 'Register') . '</a>';
        return $html . '</div></div>';
    }

    $id = (int) $user_info['id'];
    // SMF has already loaded this member, apart from what their groups are called.
    $rank = $stars = '';
    if ($options['group'] || $options['stars'])
        list ($rank, $stars) = skullportal_member_rank((int) $user_settings['id_group'], (int) $user_settings['id_post_group']);
    $avatar = array();
    if ($options['avatar'])
        $avatar = !empty($context['user']['avatar']['image']) ? $context['user']['avatar'] : set_avatar_data(array(
            'filename' => $user_info['avatar']['filename'], 'avatar' => $user_info['avatar']['url'], 'email' => $user_info['email']));
    $profileUrl = $scripturl . '?action=profile;u=' . $id;
    $html = '<div class="skullportal-welcome"><div class="skullportal-member-panel">';
    if (!empty($avatar['image']))
        $html .= '<div class="skullportal-member-avatar">' . $avatar['image'] . '</div>';
    $html .= '<div class="skullportal-member-details">';
    if ($options['name'])
        $html .= '<a class="skullportal-member-name" href="' . skullportal_esc($profileUrl) . '">'
            . $user_info['name'] . '</a>';
    if ($options['group'] && $rank !== '')
        $html .= '<div class="skullportal-member-rank">' . $rank . '</div>';
    if ($options['stars'] && $stars !== '')
        $html .= '<div class="skullportal-member-stars">' . $stars . '</div>';
    if ($options['posts'])
        $html .= '<div class="skullportal-member-posts">'
            . skullportal_esc($txt['posts'] ?? 'Posts') . ': ' . comma_format($user_info['posts']) . '</div>';
    $html .= '</div></div><div class="skullportal-member-links">';
    $links = array();
    if ($options['unread'])
        $links[] = array($scripturl . '?action=unread', $txt['skullportal_unread']);
    if ($options['replies'])
        $links[] = array($scripturl . '?action=unreadreplies', $txt['skullportal_replies']);
    if ($options['profile'])
        $links[] = array($profileUrl, $txt['profile'] ?? 'Profile');
    if ($options['account'])
        $links[] = array($scripturl . '?action=profile;area=account', $txt['account'] ?? 'Account');
    if ($options['logout'])
        $links[] = array($scripturl . '?action=logout;' . $context['session_var'] . '=' . $context['session_id'], $txt['logout'] ?? 'Log out');
    foreach ($links as $link)
        $html .= '<a href="' . skullportal_esc($link[0]) . '">' . skullportal_esc($link[1]) . '</a>';
    return $html . '</div></div>';
}

/** A member's rank and its icons, the way SMF shows them beside posts. */
function skullportal_member_rank($group, $postGroup)
{
    global $smcFunc, $settings, $context;
    $groups = array();
    $request = $smcFunc['db_query']('', 'SELECT id_group, group_name, icons FROM {db_prefix}membergroups WHERE id_group IN ({array_int:groups})', array('groups' => array($group, $postGroup)));
    while ($row = $smcFunc['db_fetch_assoc']($request))
        $groups[(int) $row['id_group']] = $row;
    $smcFunc['db_free_result']($request);
    $main = $group > 0 && isset($groups[$group]) ? $groups[$group] : array('group_name' => '', 'icons' => '');
    $posts = $groups[$postGroup] ?? array('group_name' => '', 'icons' => '');
    $icons = explode('#', (string) ($main['icons'] !== '' ? $main['icons'] : $posts['icons']));
    $stars = '';
    if (!empty($icons[0]) && !empty($icons[1]))
    {
        $url = (file_exists($settings['actual_theme_dir'] . '/images/membericons/' . $icons[1]) ? $settings['images_url'] : $settings['default_images_url']) . '/membericons/' . $icons[1];
        $stars = str_repeat('<img src="' . str_replace('$language', $context['user']['language'], $url) . '" alt="*">', (int) $icons[0]);
    }
    return array($main['group_name'] !== '' ? $main['group_name'] : $posts['group_name'], $stars);
}

function skullportal_render_stats($block)
{
    global $modSettings;
    return '<ul><li>Members: ' . (int) ($modSettings['totalMembers'] ?? 0)
        . '</li><li>Topics: ' . (int) ($modSettings['totalTopics'] ?? 0)
        . '</li><li>Posts: ' . (int) ($modSettings['totalMessages'] ?? 0) . '</li></ul>';
}

function skullportal_render_navigation($block)
{
    global $scripturl;
    return '<ul><li><a href="' . skullportal_esc($scripturl . '?action=forum') . '">Forum</a></li>'
        . '<li><a href="' . skullportal_esc($scripturl . '?action=recent') . '">Recent posts</a></li>'
        . '<li><a href="' . skullportal_esc($scripturl . '?action=help') . '">Help</a></li></ul>';
}

/**
 * Convert saved per-block presentation options into safe, scoped CSS variables.
 * Never allow arbitrary CSS from stored data to reach the page.
 */
function skullportal_block_style($block)
{
    $settings = json_decode((string) ($block['style_settings'] ?? ''), true);
    if (!is_array($settings)) return '';
    $names = array(
        'header_bg' => '--sp-header-bg', 'header_text' => '--sp-header-text',
        'body_bg' => '--sp-body-bg', 'body_text' => '--sp-body-text',
        'border' => '--sp-border',
    );
    $css = array();
    foreach ($names as $name => $variable)
        if (!empty($settings[$name]) && is_string($settings[$name])
            && preg_match('/^#[0-9a-fA-F]{6}$/D', $settings[$name]))
            $css[] = $variable . ':' . $settings[$name];
    $radii = array('square' => '0px', 'small' => '4px', 'rounded' => '12px');
    if (isset($settings['radius']) && isset($radii[$settings['radius']]))
        $css[] = '--sp-radius:' . $radii[$settings['radius']];
    return implode(';', $css);
}

function skullportal_visible($block, $types)
{
    global $user_info;
    if (!$block['enabled'] || !isset($types[$block['block_type']])) return false;
    if ($block['visibility'] === 'members' && !empty($user_info['is_guest'])) return false;
    if ($block['visibility'] === 'guests' && empty($user_info['is_guest'])) return false;
    if (strpos((string) $block['visibility'], 'group:') === 0)
    {
        if (!empty($user_info['is_guest'])) return false;
        $wanted = (int) substr($block['visibility'], 6);
        $groups = array_map('intval', array_merge(
            array((int) ($user_info['groups'][0] ?? $user_info['id_group'] ?? 0)),
            (array) ($user_info['groups'] ?? array())
        ));
        if ($wanted < 1 || !in_array($wanted, $groups, true)) return false;
    }
    if (isset($types[$block['block_type']]['visible']))
    {
        $fn = $types[$block['block_type']]['visible'];
        if (!is_callable($fn)) return false;
        try { if (!call_user_func($fn, $block)) return false; }
        catch (Throwable $exception)
        {
            error_log('Skull Portal visibility check failed: ' . $exception->getMessage());
            return false;
        }
    }
    return true;
}

/** Fetch and render blocks for a given page type, using the same visibility rules. */
function skullportal_collect_blocks($page)
{
    global $smcFunc;
    $columns = array_fill_keys(array_keys(skullportal_zones()), array());
    $layout = skullportal_layout($page);
    $positionField = $page === 'forum' ? 'forum_position' : 'position';
    $orderField = $page === 'forum' ? 'forum_sort_order' : 'sort_order';
    // Sites with SMF's caching on don't need the query. The admin page clears it.
    $blocks = cache_get_data('skullportal_' . $page, 3600);
    if (!is_array($blocks))
    {
        $blocks = array();
        $request = $smcFunc['db_query']('', '
            SELECT id_block, title, block_type, content, position, sort_order, visibility, enabled, show_title, display_on, style_settings, forum_position, forum_sort_order
            FROM {db_prefix}skullportal_blocks
            WHERE enabled = {int:enabled} AND display_on IN ({array_string:scope})
            ORDER BY {raw:sort}, id_block', array('enabled' => 1, 'scope' => array('both', $page), 'sort' => $orderField));
        while ($block = $smcFunc['db_fetch_assoc']($request))
        {
            // Keep the extension callback contract: position and sort_order describe this surface.
            $block['position'] = $block[$positionField] ?? $block['position'];
            $block['sort_order'] = $block[$orderField] ?? $block['sort_order'];
            if (isset($columns[$block['position']])) $blocks[] = $block;
        }
        $smcFunc['db_free_result']($request);
        cache_put_data('skullportal_' . $page, $blocks, 3600);
    }
    // Other mods are only asked for their block types when one of these is theirs.
    $types = skullportal_types(false);
    if (array_diff(array_column($blocks, 'block_type'), array_keys($types))) $types = skullportal_types();
    foreach ($blocks as $block)
    {
        if (in_array($block['position'], $layout['hidden'], true) || !skullportal_visible($block, $types)) continue;
        try
        {
            $html = call_user_func($types[$block['block_type']]['render'], $block);
            if (!is_string($html)) continue;
            // Optional output integration for installed ecosystem providers.
            // This is invoked only after block visibility checks have passed.
            call_integration_hook('integrate_skullportal_block_output', array(&$html, $block, $page));
            if (!is_string($html)) continue;
            $block['rendered'] = $html;
            $columns[$block['position']][] = $block;
        }
        catch (Throwable $exception)
        {
            error_log('Skull Portal block ' . (int) $block['id_block'] . ': ' . $exception->getMessage());
        }
    }
    return $columns;
}

function skullportal_page()
{
    global $modSettings, $context, $scripturl;
    if (empty($modSettings['skullportal_enabled'])) redirectexit();
    loadTemplate('SkullPortal');
    // Respect the site name configured in SMF rather than showing the mod name.
    // SMF provides the forum name in theme context; Settings.php is a fallback.
    global $mbname;
    $context['page_title'] = !empty($context['forum_name']) ? $context['forum_name'] : $mbname;
    $context['sub_template'] = 'skullportal';
    $context['canonical_url'] = $scripturl . (empty($modSettings['skullportal_homepage']) ? '?action=portal' : '');
    $context['skullportal_columns'] = skullportal_collect_blocks('portal');
    skullportal_assets($context['skullportal_columns']);
    // Admin-only preview. Still uses the normal visibility and permission
    // checks, so a preview never grants access to private provider content.
    if (!empty($_GET['sp_preview']) && allowedTo('admin_forum'))
        $context['skullportal_preview'] = true;
}
