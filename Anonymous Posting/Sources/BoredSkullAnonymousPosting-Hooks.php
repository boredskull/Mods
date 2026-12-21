<?php
/**
 * BoredSkull Anonymous Posting for SMF 2.1.x: who may use it, the topic page, and the checks made when anybody posts
 * @version 1.1.0
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');

/** The words used outside the admin area; a translation without the small file uses its full one. */
function BSAP_lang() {
    global $txt, $settings, $user_info;
    if (isset($txt['bsap_title'])) return;
    $language = $user_info['language'] ?? 'english';
    $file = $settings['default_theme_dir'] . '/languages/BoredSkullAnonymousPosting%s.' . $language . '.php';
    loadLanguage($language !== 'english' && !is_file(sprintf($file, 'Menu')) && is_file(sprintf($file, '')) ? 'BoredSkullAnonymousPosting' : 'BoredSkullAnonymousPostingMenu');
}
function BSAP_boards($key) {
    global $modSettings;
    return array_values(array_unique(array_filter(array_map('intval', explode(',', isset($modSettings[$key]) ? (string) $modSettings[$key] : '')))));
}
function BSAP_enabled_board($board) {
    global $modSettings;
    return !empty($modSettings['bsap_enabled']) && $board > 0 && in_array((int) $board, BSAP_boards('bsap_boards'), true);
}
function BSAP_forced_board($board) { return BSAP_enabled_board((int)$board) && in_array((int)$board, BSAP_boards('bsap_force_boards'), true); }
function BSAP_can_use($member, $board) {
    global $user_info;
    if (!$member || empty($user_info['id']) || (int)$user_info['id'] !== (int)$member || !BSAP_enabled_board($board)) return false;
    if (empty($user_info['is_admin']) && !allowedTo('bsap_use')) return false;
    $allowed = true;
    try { call_integration_hook('integrate_bsap_can_use', array(&$allowed, $member, $board)); } catch (Throwable $e) { return false; }
    return $allowed === true;
}
function BSAP_requested($board) {
    return BSAP_forced_board($board) || (isset($_POST['bsap_anonymous']) && $_POST['bsap_anonymous'] === '1');
}
function BSAP_new_post_request() {
    return !empty($_REQUEST['action']) && $_REQUEST['action'] === 'post2' && empty($_REQUEST['msg'])
        && empty($_POST['save_draft']) && empty($_REQUEST['preview']) && empty($_POST['preview']);
}
/** Prevent anonymous operations on boards that are not explicitly enabled. */
function BSAP_active_request() {
    global $board;
    return BSAP_new_post_request() && (int)$board > 0 && BSAP_requested((int)$board);
}
/** The code that posts anonymously, loaded only for an anonymous post. */
function BSAP_load() {
    global $sourcedir;
    require_once($sourcedir . '/BoredSkullAnonymousPosting-Post.php');
}
function BSAP_post_end() {
    global $board, $user_info;
    if (!$board || isset($_REQUEST['xml']) || !empty($_REQUEST['msg']) || !BSAP_can_use((int)$user_info['id'], (int)$board)) return;
    BSAP_load();
    BSAP_add_option();
}
function BSAP_pre(&$errors) {
    if (!BSAP_active_request() || !empty($errors)) return;
    BSAP_load();
    BSAP_begin_post($errors);
}
function BSAP_create(&$msgOptions, &$topicOptions, &$posterOptions, &$message_columns, &$message_parameters) {
    if (!BSAP_active_request()) return;
    BSAP_load();
    BSAP_mask_post($msgOptions, $topicOptions, $posterOptions, $message_columns, $message_parameters);
}
function BSAP_after_create($msgOptions, $topicOptions, $posterOptions, $message_columns, $message_parameters) {
    if (!empty($GLOBALS['bsap_pending_author'])) BSAP_store_author($msgOptions, $topicOptions, $posterOptions);
}
function BSAP_post2_end() {
    if (!empty($GLOBALS['bsap_tx_active'])) BSAP_finish_post();
}
function BSAP_display_topic(&$topic_selects, &$topic_tables, &$topic_parameters) {
    global $board, $user_info, $context, $txt;
    if (!$board || !BSAP_can_use((int)$user_info['id'], (int)$board)) return;
    BSAP_lang();
    $label = json_encode(' ' . $txt['bsap_post_anonymously'] . ' - ' . $txt['bsap_disclaimer'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    $checked = BSAP_forced_board($board) ? 'true' : 'false';
    $js = '(function(){function setup(){var f=document.querySelector("#quickreply form#postmodify");if(!f||document.getElementById("bsap_qr"))return;var l=document.createElement("label");l.id="bsap_qr";var c=document.createElement("input");c.type="checkbox";c.name="bsap_anonymous";c.value="1";c.checked=' . $checked . ';c.disabled=' . $checked . ';l.appendChild(c);l.appendChild(document.createTextNode(' . $label . '));var r=f.querySelector("#post_confirm_buttons");if(r&&r.parentNode)r.parentNode.insertBefore(l,r);else f.appendChild(l);}if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",setup);else setup();})();';
    addInlineJavaScript($js, true);
}
/** Remember the page's messages. Only staff who may reveal authors, and only if a guest's post turns up, need more. */
function BSAP_batch(&$messages, &$posters) {
    global $context;
    $context['bsap_page_messages'] = $messages;
    unset($context['bsap_page_authors']);
}
function BSAP_display(&$output,&$message,$counter) {
    global $user_info, $context, $scripturl, $smcFunc;
    if (!empty($message['id_member']) || empty($output['id']) || empty($user_info['id']) || !empty($user_info['is_guest']) || !allowedTo('bsap_reveal')) return;
    if (!isset($context['bsap_page_authors'])) {
        // The first guest post on the page: find out which of the page's posts are anonymous.
        $context['bsap_page_authors'] = array();
        $ids = !empty($context['bsap_page_messages']) ? $context['bsap_page_messages'] : array($output['id']);
        $r = $smcFunc['db_query']('', 'SELECT id_msg FROM {db_prefix}bsap_authors WHERE id_msg IN ({array_int:ids})', array('ids'=>array_map('intval',$ids)));
        while ($row = $smcFunc['db_fetch_assoc']($r)) $context['bsap_page_authors'][(int)$row['id_msg']] = true;
        $smcFunc['db_free_result']($r);
    }
    if (empty($context['bsap_page_authors'][(int)$output['id']])) return;
    BSAP_lang();
    // SMF Display.template.php already places messages inside quickModForm.
    // Never nest a POST form inside that form: browsers can silently submit
    // to the wrong action. Use a GET link to a separate, staff-only page.
    $link = $scripturl . '?action=bsapreveal;msg=' . (int) $output['id'];
    $value = '<a class="button" href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">'
        . htmlspecialchars($GLOBALS['txt']['bsap_reveal_button'] ?? 'Reveal author (logged)', ENT_QUOTES, 'UTF-8') . '</a>';
    $output['custom_fields']['below_avatar'][] = array('col_name' => 'bsap_reveal', 'value' => $value);
}
/** Register the entry in Configuration > Modification Settings. */
function BSAP_admin_areas(&$admin_areas) {
    global $txt;
    if (!isset($admin_areas['config']['areas']['modsettings'])) return;
    BSAP_lang();
    $admin_areas['config']['areas']['modsettings']['subsections']['bsap'] = array($txt['bsap_title']);
    $admin_areas['config']['areas']['modsettings']['subsections']['bsapaudit'] = array($txt['bsap_audit_title']);
}
function BSAP_credits() {
    global $context, $txt;
    BSAP_lang();
    $context['credits_modifications'][]=sprintf($txt['bsap_credits'], BSAP_VERSION, $txt['by'] ?? 'by');
}
