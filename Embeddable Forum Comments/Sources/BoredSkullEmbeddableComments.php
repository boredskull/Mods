<?php
/**
 * Embeddable Forum Comments for SMF 2.1. ISC licence.
 *
 * Only the hooks live here, because SMF loads this file on every page.
 *  -Core.php     addresses, links between pages and topics, and the comments themselves
 *  -Publish.php  making topics: for administrators, signed servers and pages that ask for one
 *  -Admin.php    the admin pages
 */
if (!defined('SMF')) die('No direct access');
define('BSEC_VERSION', '1.2.0');

function BSEC_actions(&$actions) {
    // The address of the admin page until 1.1.0.
    $actions['bsec'] = array('BoredSkullEmbeddableComments-Admin.php', 'BSEC_old_address');
}
function BSEC_admin_areas(&$areas) {
    global $txt;
    loadLanguage('BoredSkullEmbeddableComments');
    $areas['config']['areas']['bsec'] = array(
        'label' => $txt['bsec_title'],
        'file' => 'BoredSkullEmbeddableComments-Admin.php',
        'function' => 'BSEC_admin',
        'icon' => 'posts',
        'permission' => array('admin_forum'),
        'subsections' => array('pages' => array($txt['bsec_tab_pages']), 'settings' => array($txt['bsec_tab_settings']), 'code' => array($txt['bsec_tab_code'])),
    );
}
function BSEC_credits() {
    global $context, $txt;
    loadLanguage('BoredSkullEmbeddableComments');
    $context['credits_modifications'][] = sprintf($txt['bsec_credits'], BSEC_VERSION, $txt['by']);
}
/** A page whose topic is deleted is free to have a new one. */
function BSEC_topics_removed($topics) {
    global $sourcedir;
    require_once($sourcedir . '/BoredSkullEmbeddableComments-Core.php');
    BSEC_forget_topics((array) $topics);
}
/** A page follows its topic into the topic it was merged with. */
function BSEC_topics_merged($merged, $updated, $deleted) {
    global $sourcedir;
    require_once($sourcedir . '/BoredSkullEmbeddableComments-Core.php');
    BSEC_merge_topics((int) $merged['id_topic'], (array) $deleted);
}
