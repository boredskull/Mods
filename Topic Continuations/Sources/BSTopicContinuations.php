<?php
/**
 * Topic Continuations for SMF 2.1. ISC licence.
 *
 * Only the hooks live here, because SMF loads this file on every page.
 * BSTopicContinuations-Core.php makes the new parts and builds the navigation,
 * BSTopicContinuations-Admin.php has the admin pages.
 */
if (!defined('SMF')) die('No direct access');
define('BSTC_VERSION', '1.2.0');

function BSTC_language() { loadLanguage('BSTopicContinuations'); }
function BSTC_core() { global $sourcedir; require_once($sourcedir . '/BSTopicContinuations-Core.php'); }

function BSTC_actions(&$actions) {
    $actions['bstc'] = array('BSTopicContinuations-Core.php', 'BSTC_main');
}
function BSTC_admin_areas(&$areas) {
    global $txt;
    BSTC_language();
    $areas['config']['areas']['bstc'] = array(
        'label' => $txt['bstc_name'],
        'file' => 'BSTopicContinuations-Admin.php',
        'function' => 'BSTC_admin',
        'icon' => 'posts',
        'permission' => array('admin_forum'),
        'subsections' => array('rules' => array($txt['bstc_tab_rules']), 'settings' => array($txt['bstc_tab_settings'])),
    );
}
/** The moderation log needs the wording for new parts. */
function BSTC_log_language() {
    if (in_array($_REQUEST['action'] ?? '', array('admin', 'moderate'), true)) BSTC_language();
}
function BSTC_credits() {
    global $context, $txt;
    BSTC_language();
    $context['credits_modifications'][] = sprintf($txt['bstc_credits'], BSTC_VERSION, $txt['by']);
}

/* Making new parts. */

function BSTC_daily() { BSTC_core(); BSTC_run(); }
/** Hourly scheduled task. */
function BSTC_scheduled() { BSTC_core(); BSTC_run(); return true; }

/**
 * When a reply fills a topic that has a post limit, bring the scheduled task forward so the next
 * part appears within moments. The topics are kept in a setting, so other replies need no query.
 */
function BSTC_after_post($msgOptions, $topicOptions) {
    global $modSettings;
    if (empty($modSettings['bstc_enabled']) || empty($modSettings['bstc_watch']) || empty($topicOptions['id'])) return;
    $watch = json_decode($modSettings['bstc_watch'], true);
    if (empty($watch[$topicOptions['id']])) return;
    BSTC_core();
    BSTC_check_soon((int) $topicOptions['id'], (int) $watch[$topicOptions['id']]);
}

/* Topics that are deleted or merged elsewhere on the forum. */

function BSTC_topics_removed($topics) {
    global $modSettings;
    if (empty($modSettings['bstc_has_rules'])) return;
    BSTC_core();
    BSTC_forget_topics($topics);
}
function BSTC_topics_merged($merged, $updated, $deleted) {
    global $modSettings;
    if (empty($modSettings['bstc_has_rules'])) return;
    BSTC_core();
    BSTC_merge_topics((int) (is_array($merged) ? $merged['id_topic'] : $merged), (array) $deleted);
}

/* Topic pages. */

/** Asks SMF's own topic query which rule and part this is, so ordinary topics need no extra query. */
function BSTC_navigation(&$topic_selects, &$topic_tables, &$topic_params) {
    global $modSettings;
    if (empty($modSettings['bstc_enabled']) || empty($modSettings['bstc_has_rules'])) return;
    $topic_selects[] = 'bstcp.id_rule AS bstc_rule, bstcp.part_no AS bstc_part, bstcr.first_part AS bstc_first, bstcr.part_no AS bstc_last';
    $topic_tables[] = 'LEFT JOIN {db_prefix}bstc_parts AS bstcp ON (bstcp.id_topic = t.id_topic)
			LEFT JOIN {db_prefix}bstc_rules AS bstcr ON (bstcr.id_rule = bstcp.id_rule)';
}
function BSTC_topic_page(&$buttons) {
    global $context;
    if (empty($context['topicinfo']['bstc_rule'])) return;
    BSTC_core();
    BSTC_build_navigation();
}
/** Administrators can set up a rule from the topic itself. */
function BSTC_mod_button(&$buttons) {
    global $context, $scripturl, $topic;
    if (empty($context['user']['is_admin'])) return;
    BSTC_language();
    $rule = (int) ($context['topicinfo']['bstc_rule'] ?? 0);
    $buttons['bstc'] = array('text' => $rule ? 'bstc_button_manage' : 'bstc_button_start', 'url' => $scripturl . '?action=admin;area=bstc;' . ($rule ? 'edit=' . $rule . '#rule' . $rule : 'setup=' . (int) $topic . '#new'));
}
