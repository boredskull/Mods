<?php
/** BoredSkull Topic Forms 1.2.0 - ISC licence. SMF 2.1.x. The small part: hooks only. */
if (!defined('SMF')) die('No direct access');

/** Two strings for the admin menu and credits; a translation without the small file uses its full one. */
function BSTF_menu_lang() {
    global $txt, $settings, $user_info;
    if (isset($txt['bstf'])) return;
    $language = $user_info['language'] ?? 'english';
    $dir = $settings['default_theme_dir'] . '/languages/';
    loadLanguage($language !== 'english' && !is_file($dir . 'TopicFormsMenu.' . $language . '.php') && is_file($dir . 'TopicForms.' . $language . '.php') ? 'TopicForms' : 'TopicFormsMenu');
}
function BSTF_admin_areas(&$areas) {
    global $txt;
    if (!isset($areas['config']['areas']['modsettings'])) return;
    BSTF_menu_lang();
    $areas['config']['areas']['modsettings']['subsections']['bstf'] = array($txt['bstf']);
}
function BSTF_credits() {
    global $context, $txt;
    BSTF_menu_lang();
    $context['credits_modifications'][] = sprintf($txt['bstf_credits'], '1.2.0', $txt['by']);
}
/**
 * Is this a new topic on a board with a live form? The boards are kept in one
 * setting, so every other board is ruled out without asking the database.
 */
function BSTF_applies($calendar) {
    global $topic, $board, $modSettings, $sourcedir;
    if (!empty($topic) || empty($board) || !empty($_REQUEST['msg']) || isset($_REQUEST['poll']) || $calendar) return false;
    if (isset($modSettings['bstf_boards']) && !in_array((string) $board, explode(',', $modSettings['bstf_boards']), true)) return false;
    require_once($sourcedir . '/TopicForms-Post.php');
    return true;
}
/** Runs after SMF prepares the posting fields and before the theme renders them. */
function BSTF_post_end() {
    global $context;
    if (BSTF_applies(!empty($context['make_event']))) BSTF_show();
}
/** Allow a form-only topic through SMF's ordinary non-empty message check. */
function BSTF_post2_start(&$errors) {
    // Never trust a client-supplied internal form-only marker.
    unset($_POST['bstf_form_only']);
    if (BSTF_applies(isset($_POST['calendar']))) BSTF_start();
}
/** Validate at the final native Post2 hook, covering normal post forms and direct HTTP requests. */
function BSTF_post2_pre(&$errors) {
    if (BSTF_applies(isset($_POST['calendar']))) BSTF_validate($errors);
}
