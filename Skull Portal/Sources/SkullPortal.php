<?php
/**
 * Skull Portal 1.2.0 - BoredSkull. ISC License.
 * The small part that loads on every page. Blocks load from SkullPortal-Blocks.php when a page shows some.
 * Extension hooks are described there and in the readme.
 */
if (!defined('SMF')) die('No direct access');

function skullportal_actions(&$actions)
{
    $actions['portal'] = array('SkullPortal.php', 'skullportal_main');
    // Keep the normal board index accessible when Skull Portal is the homepage.
    $actions['forum'] = array('SkullPortal.php', 'skullportal_forum_main');
}

/** Dedicated entry point for the traditional board index when the portal is Home. */
function skullportal_forum_main()
{
    global $sourcedir, $modSettings, $context, $scripturl;
    require_once($sourcedir . '/BoardIndex.php');
    BoardIndex();
    // SMF gives the board index the homepage's address and hides ?action=forum from search
    // engines. With the portal as homepage, this is the board index's own address.
    if (!empty($modSettings['skullportal_enabled']) && !empty($modSettings['skullportal_homepage']))
    {
        $context['canonical_url'] = $scripturl . '?action=forum';
        if (!array_diff(array_keys($_GET), array('action', 'PHPSESSID'))) unset($context['robot_no_index']);
    }
}

/**
 * The words needed outside the admin page have a small language file of their own.
 * A translation without one uses its full file.
 */
function skullportal_labels()
{
    global $txt, $user_info, $settings;
    if (isset($txt['skullportal_forum'])) return;
    $language = isset($user_info['language']) ? $user_info['language'] : 'english';
    $file = $settings['default_theme_dir'] . '/languages/SkullPortal%s.' . $language . '.php';
    loadLanguage($language !== 'english' && !is_file(sprintf($file, 'Menu')) && is_file(sprintf($file, '')) ? 'SkullPortal' : 'SkullPortalMenu');
}

function skullportal_menu(&$buttons)
{
    global $scripturl, $modSettings, $txt, $user_info;

    // Keep management accessible from the existing Admin dropdown, without
    // adding another top-level menu button. SMF only supplies the Admin button
    // to users permitted to access the administration centre.
    if (isset($buttons['admin']) && !empty($buttons['admin']['show']) && !empty($user_info['is_admin']))
    {
        skullportal_labels();
        if (!isset($buttons['admin']['sub_buttons']) || !is_array($buttons['admin']['sub_buttons']))
            $buttons['admin']['sub_buttons'] = array();
        $buttons['admin']['sub_buttons']['skullportal'] = array(
            'title' => $txt['skullportal_admin'],
            'href' => $scripturl . '?action=admin;area=skullportal',
            'show' => true,
        );
    }

    // The portal is already reachable through Home when used as the homepage.
    // Do not add a duplicate top-level Skull Portal menu item.
    unset($buttons['skullportal']);

    // If the forum index is no longer the homepage, provide its own link
    // directly after Home, without changing the order of other SMF buttons.
    if (empty($modSettings['skullportal_enabled']) || empty($modSettings['skullportal_homepage']))
    {
        unset($buttons['skullportal_forum']);
        return;
    }

    skullportal_labels();
    $forum = array(
        'title' => $txt['skullportal_forum'],
        'href' => $scripturl . '?action=forum',
        'show' => true,
        'sub_buttons' => array(),
    );

    // Remove any previous instance first to prevent duplicate buttons.
    unset($buttons['skullportal_forum']);
    $reordered = array();
    $inserted = false;
    foreach ($buttons as $key => $button)
    {
        $reordered[$key] = $button;
        if ($key === 'home')
        {
            $reordered['skullportal_forum'] = $forum;
            $inserted = true;
        }
    }
    if (!$inserted)
        $reordered = array('skullportal_forum' => $forum) + $reordered;
    $buttons = $reordered;
}

/** Highlight the correct menu item when the portal replaces the forum homepage. */
function skullportal_current_action(&$current_action)
{
    global $modSettings;
    if (empty($modSettings['skullportal_enabled']) || empty($modSettings['skullportal_homepage']))
        return;

    $action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
    if ($action === 'portal')
    {
        $current_action = 'home';
        return;
    }

    // SMF routes boards and topics without an action parameter; these belong
    // to Forum rather than the portal's Home button.
    if ($action === 'forum' || $action === 'display' || ($action === '' &&
        (isset($_REQUEST['board']) || isset($_REQUEST['topic']))))
        $current_action = 'skullportal_forum';
}

/**
 * Preserve a proper Forum breadcrumb when Skull Portal replaces SMF's home.
 * The main menu and the breadcrumb tree are independent in SMF 2.1.
 * Only replace the root URL, leaving board/topic ancestors untouched.
 */
function skullportal_forum_linktree()
{
    global $context, $scripturl;

    $action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
    $is_forum_page = $action === 'forum' || $action === 'display'
        || ($action === '' && (isset($_REQUEST['board']) || isset($_REQUEST['topic'])));

    if (!$is_forum_page || empty($context['linktree']) || !is_array($context['linktree']))
        return;

    // SMF's initial breadcrumb is the forum root, traditionally $scripturl.
    // Don't change a custom theme/mod's unrelated first breadcrumb.
    if (!isset($context['linktree'][0]) || !is_array($context['linktree'][0]))
        return;

    $root = &$context['linktree'][0];
    if (!isset($root['url']) || !is_string($root['url']))
        return;

    if ($root['url'] === $scripturl || $root['url'] === $scripturl . '?'
        || $root['url'] === $scripturl . '?action=portal')
        $root['url'] = $scripturl . '?action=forum';
}

function skullportal_admin_areas(&$admin_areas)
{
    global $txt;
    skullportal_labels();
    $admin_areas['config']['areas']['skullportal'] = array(
        'label' => $txt['skullportal_admin'],
        'file' => 'SkullPortalAdmin.php', 'function' => 'skullportal_admin',
        'icon' => 'features', 'permission' => array('admin_forum'),
    );
}

function skullportal_pre_load()
{
    // Loading this file before the SMF default-action dispatcher makes the
    // skullportal_main callback available when configured as default action.
}

/** Inject a theme-independent content layer around regular forum pages. */
function skullportal_forum_context()
{
    global $context, $modSettings, $sourcedir;
    if (empty($modSettings['skullportal_enabled'])) return;
    if (!empty($modSettings['skullportal_homepage'])) skullportal_forum_linktree();
    // Nothing is placed on the forum's pages. The admin page keeps this count up to date.
    if (($modSettings['skullportal_forum_blocks'] ?? '') === 'no') return;

    // Do not wrap the portal itself, admin, login, profiles, XML, or other actions.
    $action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
    if ($action !== '' && !in_array($action, array('forum', 'display'), true)) return;
    // An empty action with board/topic parameters is a forum page, even when
    // Skull Portal owns the site's default (empty-URL) homepage.
    if ($action === '' && !empty($modSettings['skullportal_homepage'])
        && !isset($_REQUEST['board']) && !isset($_REQUEST['topic'])) return;
    if (isset($_REQUEST['xml']) || !empty($context['xml']) || !isset($context['template_layers'])
        || !is_array($context['template_layers'])) return;
    // Board and topic pages are routed by board/topic query parameters.
    // An empty action is SMF's board index or a board/topic route.
    if ($action === '' && isset($_REQUEST['action'])) return;

    // A forum-page integration hook can run more than once if another theme
    // rebuilds context; avoid duplicating the wrapping template layer.
    if (in_array('skullportal_forum', $context['template_layers'], true)) return;

    require_once($sourcedir . '/SkullPortal-Blocks.php');
    $columns = skullportal_collect_blocks('forum');
    if (!array_filter($columns)) return;

    loadTemplate('SkullPortal');
    skullportal_assets($columns);
    $context['skullportal_forum_columns'] = $columns;
    // SMF 2.1 layers run *_above before the action and *_below after it.
    // BoardIndex's Info Centre is in the boardindex_outer layer. Put our
    // wrapper outside that layer, so the bottom blocks are emitted after it.
    // The layer's *_below function runs after the layers nested within it.
    $index = array_search('boardindex_outer', $context['template_layers'], true);
    if ($index !== false)
        array_splice($context['template_layers'], $index, 0, array('skullportal_forum'));
    else
        $context['template_layers'][] = 'skullportal_forum';
}

/** The portal page. This is also SMF's default action when the portal is the homepage. */
function skullportal_main()
{
    global $sourcedir;
    require_once($sourcedir . '/SkullPortal-Blocks.php');
    skullportal_page();
}
