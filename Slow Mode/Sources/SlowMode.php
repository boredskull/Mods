<?php
/**
 * Slow Mode 1.1.0 for SMF 2.1.x, BoredSkull, ISC License.
 * The small part that loads with every page: its action, and the topic page.
 * Posting is in SlowMode-Post.php, the settings and rules are in SlowMode-Admin.php.
 *
 * Other mods can set $exempt = true in integrate_bsm_exemption(&$exempt, $id_member, $id_board, $id_topic).
 */
if (!defined('SMF')) die('No direct access');

function BSM_actions(&$actions)
{
    $actions['bsm'] = array('SlowMode-Admin.php', 'BSM_manage');
}

function BSM_lang()
{
    loadLanguage('SlowMode');
}

/** A board's cooldown in minutes. They're kept with SMF's settings, so this needs no query. */
function BSM_board_minutes($board)
{
    global $modSettings;
    static $boards = null;
    if ($boards === null) $boards = isset($modSettings['bsm_boards']) ? (array) json_decode($modSettings['bsm_boards'], true) : array();
    return isset($boards[$board]) ? (int) $boards[$board] : 0;
}

/** Does any topic have a rule of its own? */
function BSM_has_topics()
{
    global $modSettings;
    return !empty($modSettings['bsm_enabled']) && !empty($modSettings['bsm_topics']) && $modSettings['bsm_topics'] !== 'no';
}

/** The topic's own rule comes along with SMF's query for the topic. */
function BSM_display_topic(&$selects, &$tables, &$parameters)
{
    if (!BSM_has_topics()) return;
    $selects[] = 'bsm.minutes AS bsm_minutes';
    $tables[] = 'LEFT JOIN {db_prefix}bsm_rules AS bsm ON (bsm.scope = {string:bsm_scope} AND bsm.scope_id = t.id_topic)';
    $parameters['bsm_scope'] = 'topic';
}

/** On a topic: the button for moderators, and what applies here for everybody. */
function BSM_buttons(&$buttons)
{
    global $context, $scripturl, $modSettings, $user_info, $txt, $sourcedir;
    $board = (int) ($context['current_board'] ?? 0);
    $topic = (int) ($context['current_topic'] ?? 0);
    if (!$board || !$topic) return;
    if (!$user_info['is_guest'] && allowedTo('moderate_board')) {
        BSM_lang();
        $buttons['bsm'] = array('text' => 'bsm_action', 'url' => $scripturl . '?action=bsm;topic=' . $topic . '.0', 'show' => true);
    }
    if (empty($modSettings['bsm_enabled'])) return;
    $rules = array('board' => BSM_board_minutes($board), 'topic' => max(0, (int) ($context['topicinfo']['bsm_minutes'] ?? 0)));
    if (!$rules['board'] && !$rules['topic']) return;
    require_once($sourcedir . '/SlowMode-Post.php');
    $wait = BSM_remaining($board, $topic, $rules);
    BSM_lang();
    $context['bsm_notice'] = $txt['bsm'] . ': ' . ($rules['board'] ? sprintf($txt['bsm_notice_board'], $rules['board']) : '') . ($rules['board'] && $rules['topic'] ? ', ' : '') . ($rules['topic'] ? sprintf($txt['bsm_notice_topic'], $rules['topic']) : '') . '.';
    if ($wait) $context['bsm_notice'] .= ' ' . sprintf($txt['bsm_notice_wait'], (int) ceil($wait / 60));
    // Only ever about the reader's own posts.
    addInlineJavaScript('document.addEventListener("DOMContentLoaded", function(){var el=document.querySelector("#forumposts"); if(!el)return;var p=document.createElement("div");p.className="information";p.textContent=' . json_encode($context['bsm_notice'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';el.parentNode.insertBefore(p,el);});', true);
}
