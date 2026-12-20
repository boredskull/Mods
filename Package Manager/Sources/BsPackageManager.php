<?php
/**
 * Package Manager Enhancements 1.1.0
 * ISC License. SMF 2.1.x.
 * The small part that loads on admin pages. The dashboard is in BsPackageManager-Dashboard.php.
 * This mod NEVER installs, upgrades, removes, or executes package content.
 */
if (!defined('SMF')) {
    die('No direct access');
}

/**
 * The two words that every admin page needs have a small language file of their own.
 * A translation without one uses its full file.
 */
function bspm_load_labels()
{
    global $txt, $user_info, $settings;
    if (isset($txt['bspm_dashboard'])) return;
    $language = isset($user_info['language']) ? $user_info['language'] : 'english';
    $file = $settings['default_theme_dir'] . '/languages/BsPackageManager%s.' . $language . '.php';
    loadLanguage($language !== 'english' && !is_file(sprintf($file, 'Menu')) && is_file(sprintf($file, '')) ? 'BsPackageManager' : 'BsPackageManagerMenu');
}

/**
 * Register Package Dashboard in SMF's REAL admin menu, before createMenu()
 * builds the package tabs. `integrate_manage_packages` is too late for that.
 * Preserve Browse Packages as SMF's default first subsection.
 */
function bspm_register_admin_areas(&$admin_areas)
{
    if (empty($admin_areas['forum']['areas']['packages']['subsections']) ||
        !is_array($admin_areas['forum']['areas']['packages']['subsections'])) {
        return;
    }

    bspm_load_labels();
    global $txt;

    $subsections = $admin_areas['forum']['areas']['packages']['subsections'];
    if (isset($subsections['bspm'])) {
        return;
    }

    // Keep Browse as the native default, then insert Dashboard beside it.
    $updated = array();
    $added = false;
    foreach ($subsections as $key => $definition) {
        $updated[$key] = $definition;
        if ($key === 'browse') {
            $updated['bspm'] = array($txt['bspm_dashboard']);
            $added = true;
        }
    }
    if (!$added) {
        $updated['bspm'] = array($txt['bspm_dashboard']);
    }
    $admin_areas['forum']['areas']['packages']['subsections'] = $updated;
}

/** Extend SMF's existing Package Manager menu; the native engine is untouched. */
function bspm_register_dashboard(&$subActions)
{
    global $context;
    $subActions['bspm'] = 'bspm_dashboard';

    // Packages.php resolves the subaction before firing this hook, so its
    // value must be updated here for our added subaction to be dispatched.
    if (isset($_REQUEST['sa']) && $_REQUEST['sa'] === 'bspm') {
        $context['sub_action'] = 'bspm';
    }

    bspm_load_assets(isset($context['sub_action']) ? $context['sub_action'] : 'browse');
    bspm_add_tab();
}

/**
 * Add Packages uses PackageGet(), not Packages(). Its tab_data is built
 * separately, so the manage-packages hook never runs on that page.
 */
function bspm_register_package_get_tabs(&$subActions)
{
    bspm_load_assets('get');
    bspm_add_tab();
}

/** SMF has already created tab_data. Give the dashboard's tab its description, leaving the stock tabs untouched. */
function bspm_add_tab()
{
    global $context, $txt;
    if (empty($context['admin_menu_name'])) return;
    $menu_name = $context['admin_menu_name'];
    if (empty($context[$menu_name]['tab_data']['tabs']) || !is_array($context[$menu_name]['tab_data']['tabs']) || isset($context[$menu_name]['tab_data']['tabs']['bspm'])) return;
    bspm_load_labels();
    $ordered = array();
    foreach ($context[$menu_name]['tab_data']['tabs'] as $key => $definition) {
        $ordered[$key] = $definition;
        if ($key === 'browse') $ordered['bspm'] = array('description' => $txt['bspm_dashboard_desc']);
    }
    if (!isset($ordered['bspm'])) $ordered['bspm'] = array('description' => $txt['bspm_dashboard_desc']);
    $context[$menu_name]['tab_data']['tabs'] = $ordered;
}

/** Each package page gets only the script, styles and words that it uses. Files live in the default theme. */
function bspm_load_assets($page)
{
    global $context, $txt, $scripturl;
    if (!empty($context['bspm_loaded'])) return;
    if (empty($_REQUEST['action']) || $_REQUEST['action'] !== 'admin' || empty($_REQUEST['area']) || $_REQUEST['area'] !== 'packages' || !allowedTo('admin_forum')) return;
    if (isset($_REQUEST['bspm_classic']) && (string) $_REQUEST['bspm_classic'] === '1') return;
    $context['bspm_loaded'] = true;
    $seed = array('minimize' => false, 'seed' => 'bspm110');
    if ($page === 'bspm') {
        loadCSSFile('BsPackageManager-Dashboard.css', $seed, 'bspm-css');
        loadJavaScriptFile('BsPackageManager-Dashboard.js', array('defer' => true) + $seed, 'bspm-js');
        return;
    }
    $words = array('classic');
    $part = '';
    if ($page === 'browse') {
        $part = 'Browse';
        $words = array_merge($words, array('browse', 'browse_desc', 'browse_placeholder', 'default_order', 'name_asc', 'name_desc', 'rows_displayed', 'search', 'search_empty', 'sort_packages'));
    } elseif ($page === 'get') {
        $part = 'Upload';
        $words = array_merge($words, array('choose_files', 'drop_aria', 'drop_desc', 'drop_title', 'file_size', 'http_error', 'interrupted', 'network_error', 'no_selected', 'original_uploader', 'pause_notice', 'paused', 'progress', 'queue_aria', 'queue_counts', 'ready', 'rejected', 'remove', 'resume', 'review_install', 'send_error', 'unconfirmed', 'unconfirmed_file', 'unexpected_link', 'unsupported', 'upload_desc', 'upload_notice', 'upload_selected', 'upload_title', 'uploaded_state', 'uploading', 'uploading_file'));
    } elseif ($page === 'options' || $page === 'perms') {
        $part = 'Settings';
        $words = array_merge($words, array('file_permissions', 'filter_paths', 'find_file', 'options', 'options_desc', 'permissions_desc', 'permissions_warning'));
    } else $words[] = 'safety_notice';
    loadLanguage('BsPackageManager');
    loadCSSFile('BsPackageManager.css', $seed, 'bspm-css');
    loadJavaScriptFile('BsPackageManager.js', array('defer' => true) + $seed, 'bspm-js');
    if ($part !== '') loadJavaScriptFile('BsPackageManager-' . $part . '.js', array('defer' => true) + $seed, 'bspm-js-part');
    $strings = array();
    foreach ($words as $key) if (isset($txt['bspm_' . $key])) $strings['bspm_' . $key] = $txt['bspm_' . $key];
    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    addInlineJavaScript('window.bspmStrings = ' . json_encode($strings, $flags | JSON_INVALID_UTF8_SUBSTITUTE) . ';window.bspmClassicUrl = ' . json_encode($scripturl . '?action=admin;area=packages;sa=browse;bspm_classic=1', $flags) . ';', false);
}

/** Dashboard is an additional admin view, not a replacement for SMF's installation steps. */
function bspm_dashboard()
{
    global $sourcedir;
    require_once($sourcedir . '/BsPackageManager-Dashboard.php');
    bspm_show_dashboard();
}

/** Add the mod to SMF credits. */
function bspm_credits()
{
    global $context, $txt;
    loadLanguage('BsPackageManager');
    $context['credits_modifications'][] = sprintf($txt['bspm_credits'], '1.1.0');
}
