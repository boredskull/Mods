<?php
/**
 * New Member Onboarding 1.1.0 for SMF 2.1.x
 * Copyright (c) 2026 BoredSkull. ISC license.
 */
if (!defined('SMF')) die;

function BSNO_enabled() { global $modSettings; return !empty($modSettings['bsno_enabled']); }
function BSNO_esc($value) { global $smcFunc; return $smcFunc['htmlspecialchars']((string) $value, ENT_QUOTES); }

function BSNO_actions(&$actions)
{
    $actions['onboarding'] = array('NewMemberOnboarding.php', 'BSNO_dashboard');
}
function BSNO_lang() { loadLanguage('NewMemberOnboarding'); }
function BSNO_profile_areas(&$areas)
{
    global $user_info, $context, $txt;
    if (!BSNO_enabled() || empty($user_info['id']) || (int)($context['id_member'] ?? 0) !== (int)$user_info['id']) return;
    if (!BSNO_status($user_info['id'])['show']) return;
    BSNO_lang();
    $areas['info']['areas']['bsno'] = array(
        'label' => $txt['bsno_progress'], 'icon' => 'profile',
        'file' => 'NewMemberOnboarding.php', 'function' => 'BSNO_profile_page',
        'permission' => array('own' => 'is_not_guest', 'any' => 'admin_forum'),
    );
}
function BSNO_admin_areas(&$areas)
{
    global $txt;
    BSNO_lang();
    if (isset($areas['config']['areas']['modsettings']))
        $areas['config']['areas']['modsettings']['subsections']['bsno'] = array($txt['bsno_title']);
}
function BSNO_modifications(&$subActions)
{
    global $context, $txt;
    BSNO_lang();
    $subActions['bsno'] = 'BSNO_admin';
    $context[$context['admin_menu_name']]['tab_data']['tabs']['bsno'] = array(
        'label' => $txt['bsno_title'], 'description' => $txt['bsno_admin_desc'],
    );
}
function BSNO_credits()
{
    global $context, $txt;
    BSNO_lang();
    $context['credits_modifications'][] = sprintf($txt['bsno_credits'], '1.1.0');
}
// Compatibility with any stale cached pre-upgrade hook registration.
function BSNO_menu(&$buttons) { unset($buttons['bsno']); }
// The native menu cache is shared by member groups; personalise only after it is loaded.
function BSNO_theme_context()
{
    global $context, $scripturl, $user_info, $txt;
    if (!isset($context['menu_buttons'])) return;
    unset($context['menu_buttons']['bsno']); // Also discard any cached legacy button.
    if (!BSNO_enabled() || empty($user_info['id']) || !BSNO_status($user_info['id'])['show']) return;
    BSNO_lang();
    $buttons = &$context['menu_buttons'];
    $active = ($context['current_action'] ?? '') === 'onboarding';
    if ($active) foreach ($buttons as &$button) $button['active_button'] = false;
    unset($button);
    $offset = array_search('home', array_keys($buttons), true);
    $offset = $offset === false ? 0 : $offset + 1;
    $entry = array('title'=>$txt['bsno_getting_started'], 'href'=>$scripturl.'?action=onboarding', 'show'=>true, 'sub_buttons'=>array(), 'active_button'=>$active, 'icon'=>'<span class="main_icons profile"></span>');
    $buttons = array_slice($buttons, 0, $offset, true) + array('bsno'=>$entry) + array_slice($buttons, $offset, null, true);
}
// Rules links are shown to every member, so only HTTP(S) URLs and local SMF queries are accepted.
function BSNO_valid_rules_url($url)
{
    $url = (string) $url;
    if (preg_match('~[\x00-\x20\x7F]~', $url)) return false;
    if ($url[0] === '?') return strlen($url) > 1;
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, array('http', 'https'), true) && filter_var($url, FILTER_VALIDATE_URL) !== false && (string) parse_url($url, PHP_URL_HOST) !== '';
}
function BSNO_rules_revision()
{
    global $modSettings;
    return hash('sha256', $modSettings['bsno_rules_url'] . '|' . ($modSettings['bsno_rules_revision'] ?? '') . '|' . ($modSettings['bsno_rules_updated'] ?? 0));
}

function BSNO_generation()
{
    global $modSettings;
    $keys = array('bsno_generation','bsno_enabled','bsno_avatar','bsno_intro','bsno_rules','bsno_post','bsno_intro_board','bsno_rules_url','bsno_rules_updated','bsno_include_existing','bsno_installed_at','recycle_enable','recycle_board','integrate_bsno_steps');
    if (!empty($modSettings['bsno_rules_revision']))
        $keys[] = 'bsno_rules_revision';
    $values = array();
    foreach ($keys as $key) $values[$key] = (string)($modSettings[$key] ?? '');
    return hash('sha256', serialize($values));
}
function BSNO_cache_key($member) { return 'bsno-'.(int)$member.'-'.BSNO_generation(); }
function BSNO_invalidate($member)
{
    unset($GLOBALS['bsno_status'][(int)$member], $GLOBALS['bsno_progress'][(int)$member]);
    cache_put_data(BSNO_cache_key($member), null, 60);
}
function BSNO_mark($member, $kind, $generation)
{
    global $smcFunc;
    $smcFunc['db_insert']('replace', '{db_prefix}bsno_state', array('id_member'=>'int','kind'=>'string-12','generation'=>'string-64'), array((int)$member,$kind,$generation), array('id_member','kind'));
    BSNO_invalidate($member);
}
function BSNO_status($member)
{
    global $smcFunc, $modSettings;
    $member = (int)$member;
    if ($member < 1 || !BSNO_enabled()) return array('show'=>false,'complete'=>false,'dismissed'=>false,'eligible'=>false);
    $key = BSNO_cache_key($member);
    if (isset($GLOBALS['bsno_status'][$member][$key])) return $GLOBALS['bsno_status'][$member][$key];
    $cached = cache_get_data($key, 60);
    if (is_array($cached) && isset($cached['show'],$cached['complete'],$cached['dismissed'],$cached['eligible']))
        return $GLOBALS['bsno_status'][$member][$key] = $cached;
    $r = $smcFunc['db_query']('', 'SELECT m.date_registered, m.is_activated, c.generation AS completed_generation, d.id_member AS dismissed FROM {db_prefix}members AS m LEFT JOIN {db_prefix}bsno_state AS c ON (c.id_member=m.id_member AND c.kind={string:complete}) LEFT JOIN {db_prefix}bsno_state AS d ON (d.id_member=m.id_member AND d.kind={string:dismiss}) WHERE m.id_member={int:member} LIMIT 1', array('member'=>$member,'complete'=>'complete','dismiss'=>'dismiss'));
    $row = $smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
    $eligible = $row && (int)$row['is_activated'] === 1 && (!empty($modSettings['bsno_include_existing']) || (int)$row['date_registered'] >= (int)($modSettings['bsno_installed_at'] ?? 0));
    $complete = $row && ($row['completed_generation'] ?? '') === BSNO_generation();
    $dismissed = !empty($row['dismissed']);
    if ($eligible && !$complete && !$dismissed && BSNO_is_complete(BSNO_progress($member))) {
        BSNO_mark($member,'complete',BSNO_generation());
        $complete = true;
    }
    $status = array('show'=>$eligible && !$complete && !$dismissed,'complete'=>$complete,'dismissed'=>$dismissed,'eligible'=>(bool)$eligible);
    cache_put_data($key,$status,60);
    return $GLOBALS['bsno_status'][$member][$key] = $status;
}
function BSNO_can_intro()
{
    global $modSettings, $smcFunc;
    $board = (int)($modSettings['bsno_intro_board'] ?? 0);
    if (!$board || (!empty($modSettings['recycle_enable']) && $board === (int)($modSettings['recycle_board'] ?? 0))) return false;
    $can_post = allowedTo('post_new', array($board));
    if (!$can_post && (empty($modSettings['postmod_active']) || !allowedTo('post_unapproved_topics', array($board))))
        return false;
    $r = $smcFunc['db_query']('', 'SELECT b.id_board FROM {db_prefix}boards AS b WHERE b.id_board={int:board} AND {query_see_board} AND b.redirect={string:blank} LIMIT 1', array('board'=>$board,'blank'=>''));
    $ok = (bool)$smcFunc['db_num_rows']($r); $smcFunc['db_free_result']($r);
    return $ok;
}
function BSNO_step_config()
{
    global $modSettings, $txt;
    BSNO_lang();
    return array(
        'avatar' => array('enabled' => !empty($modSettings['bsno_avatar']), 'title' => $txt['bsno_avatar_title'], 'description' => $txt['bsno_avatar_desc']),
        'intro' => array('enabled' => !empty($modSettings['bsno_intro']) && BSNO_can_intro(), 'title' => $txt['bsno_intro_title'], 'description' => $txt['bsno_intro_desc']),
        'rules' => array('enabled' => !empty($modSettings['bsno_rules']) && !empty($modSettings['bsno_rules_url']), 'title' => $txt['bsno_rules_title'], 'description' => $txt['bsno_rules_desc']),
        'post' => array('enabled' => !empty($modSettings['bsno_post']), 'title' => $txt['bsno_post_title'], 'description' => $txt['bsno_post_desc']),
    );
}
function BSNO_progress($member)
{
    global $smcFunc, $modSettings;
    $member = (int) $member;
    $generation = BSNO_generation();
    if (isset($GLOBALS['bsno_progress'][$member][$generation])) return $GLOBALS['bsno_progress'][$member][$generation];
    $steps = BSNO_step_config();
    $state = array('avatar' => false, 'intro' => false, 'rules' => false, 'post' => false);
    if ($member < 1) return array('steps' => $steps, 'done' => $state, 'completed' => 0, 'total' => 1, 'percent' => 0);
    $r = $smcFunc['db_query']('', 'SELECT m.avatar, m.is_activated, COALESCE(a.id_attach, 0) AS attached FROM {db_prefix}members AS m LEFT JOIN {db_prefix}attachments AS a ON (a.id_member = m.id_member AND a.id_msg = {int:zero}) WHERE m.id_member = {int:member} LIMIT 1', array('member' => $member, 'zero' => 0));
    $m = $smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
    if (!$m || (int) $m['is_activated'] !== 1) return array('steps' => $steps, 'done' => $state, 'completed' => 0, 'total' => 1, 'percent' => 0);
    $state['avatar'] = !empty($m['avatar']) || !empty($m['attached']);
    if (!empty($steps['intro']['enabled'])) {
        $r = $smcFunc['db_query']('', 'SELECT id_topic FROM {db_prefix}topics WHERE id_member_started = {int:member} AND id_board = {int:board} AND approved = {int:approved} LIMIT 1', array('member'=>$member,'board'=>(int)$modSettings['bsno_intro_board'],'approved'=>1));
        $state['intro'] = (bool) $smcFunc['db_num_rows']($r); $smcFunc['db_free_result']($r);
    }
    if (!empty($steps['post']['enabled'])) {
        // Exclude recycled topics: the content is no longer a public contribution.
        $recycle = !empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']) ? (int) $modSettings['recycle_board'] : 0;
        $r = $smcFunc['db_query']('', 'SELECT m.id_msg FROM {db_prefix}messages AS m INNER JOIN {db_prefix}topics AS t ON (t.id_topic=m.id_topic) WHERE m.id_member = {int:member} AND m.approved = {int:approved} AND t.approved = {int:approved} AND m.id_board != {int:recycle_board} LIMIT 1', array('member'=>$member,'approved'=>1,'recycle_board'=>$recycle));
        $state['post'] = (bool) $smcFunc['db_num_rows']($r); $smcFunc['db_free_result']($r);
    }
    if ($steps['rules']['enabled']) {
        $r = $smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}bsno_rules_ack
            WHERE id_member = {int:member} AND revision = {string:revision}',
            array('member' => $member, 'revision' => BSNO_rules_revision()));
        $state['rules'] = (bool) $smcFunc['db_num_rows']($r);
        $smcFunc['db_free_result']($r);
        if (!$state['rules'] && empty($modSettings['bsno_rules_revision'])) {
            $r = $smcFunc['db_query']('', 'SELECT acknowledged FROM {db_prefix}bsno_ack
                WHERE id_member = {int:member} AND acknowledged > 0 AND acknowledged >= {int:updated}',
                array('member' => $member, 'updated' => (int) ($modSettings['bsno_rules_updated'] ?? 0)));
            $state['rules'] = (bool) $smcFunc['db_num_rows']($r);
            $smcFunc['db_free_result']($r);
        }
    }
    // Optional ecosystem extensions may provide extra checks or exemptions.
    // Use only registered hooks. An extension may modify $steps and $state.
    call_integration_hook('integrate_bsno_steps', array(&$steps, &$state, $member));
    // Untrusted extensions must not forge a completion above 100%.
    if (!is_array($steps)) $steps = array();
    if (!is_array($state)) $state = array();
    $total = 0; $completed = 0;
    foreach ($steps as $key => $step) {
        if (empty($step['enabled'])) continue;
        $total++;
        if (!empty($state[$key])) $completed++;
    }
    return $GLOBALS['bsno_progress'][$member][$generation] = array('steps' => $steps, 'done' => $state, 'completed' => $completed, 'total' => $total, 'percent' => $total ? (int) round($completed * 100 / $total) : 100);
}
function BSNO_is_complete($progress)
{
    // A zero-step checklist is finished, not an indefinitely visible empty task.
    return (int) $progress['completed'] >= (int) $progress['total'];
}
function BSNO_handle_ack()
{
    global $user_info, $smcFunc, $modSettings;
    BSNO_lang();
    if (empty($user_info['id']) || !BSNO_enabled()) fatal_lang_error('no_access', false);
    if (empty($modSettings['bsno_rules']) || empty($modSettings['bsno_rules_url'])) fatal_lang_error('no_access',false);
    checkSession('post');
    if (!isset($_POST['bsno_confirm_rules']) || $_POST['bsno_confirm_rules'] !== '1') fatal_lang_error('bsno_confirm_error', false);
    $revision = BSNO_rules_revision();
    if (($_POST['bsno_revision'] ?? null) !== $revision)
        fatal_lang_error('bsno_stale', false);
    $smcFunc['db_insert']('ignore', '{db_prefix}bsno_rules_ack', array('id_member' => 'int', 'revision' => 'string'),
        array((int) $user_info['id'], $revision), array('id_member', 'revision'));
    BSNO_invalidate($user_info['id']);
    call_integration_hook('integrate_bsno_acknowledged', array($user_info['id']));
}
function BSNO_dashboard()
{
    global $context, $user_info, $txt, $smcFunc;
    if (!BSNO_enabled()) fatal_lang_error('no_access', false);
    is_not_guest();
    BSNO_lang();
    $member = (int)$user_info['id'];
    if (isset($_POST['bsno_save_ack'])) { BSNO_handle_ack(); redirectexit('action=onboarding'); }
    if (isset($_POST['bsno_dismiss']) || isset($_POST['bsno_resume'])) {
        checkSession('post');
        if (isset($_POST['bsno_dismiss'])) BSNO_mark($member,'dismiss','');
        else {
            $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsno_state WHERE id_member={int:member} AND kind={string:kind}', array('member'=>$member,'kind'=>'dismiss'));
            BSNO_invalidate($member);
        }
        redirectexit('action=onboarding');
    }
    $status = BSNO_status($member);
    if ($status['complete']) redirectexit();
    $context['bsno_member'] = $member;
    $context['bsno_dismissed'] = $status['dismissed'];
    $context['bsno_progress'] = BSNO_progress($member);
    if (BSNO_is_complete($context['bsno_progress'])) {
        BSNO_mark($member,'complete',BSNO_generation());
        redirectexit();
    }
    $context['page_title'] = $txt['bsno_getting_started'];
    $context['sub_template'] = 'bsno_dashboard';
    loadTemplate('NewMemberOnboarding');
}
function BSNO_profile_page()
{
    global $context, $user_info;
    if (!BSNO_enabled() || empty($user_info['id']) || (int)($context['id_member'] ?? 0) !== (int)$user_info['id']) fatal_lang_error('no_access', false);
    redirectexit('action=onboarding');
}
function BSNO_admin()
{
    global $context, $scripturl, $modSettings, $smcFunc, $txt;
    BSNO_lang();
    isAllowedTo('admin_forum');
    if (isset($_POST['bsno_save'])) {
        checkSession('post');
        $intro = max(0, (int)($_POST['bsno_intro_board'] ?? 0));
        if ($intro) {
            if (!empty($modSettings['recycle_enable']) && $intro === (int)($modSettings['recycle_board'] ?? 0)) fatal_lang_error('bsno_invalid_board', false);
            $r=$smcFunc['db_query']('', 'SELECT id_board FROM {db_prefix}boards WHERE id_board = {int:board} AND redirect = {string:blank} LIMIT 1',array('board'=>$intro,'blank'=>''));
            $valid=(bool)$smcFunc['db_num_rows']($r); $smcFunc['db_free_result']($r);
            if (!$valid) fatal_lang_error('bsno_invalid_board', false);
        }
        $url=trim((string)($_POST['bsno_rules_url'] ?? ''));
        if (strlen($url) > 2048) fatal_lang_error('bsno_url_long',false);
        if ($url !== '' && !BSNO_valid_rules_url($url)) fatal_lang_error('bsno_invalid_url',false);
        $data=array('bsno_intro_board'=>$intro,'bsno_rules_url'=>$url);
        foreach (array('enabled','avatar','intro','rules','post','include_existing') as $key) $data['bsno_'.$key]=empty($_POST['bsno_'.$key])?0:1;
        // Administrators may require re-acknowledgement after changing the actual rules.
        if ($url !== (string) ($modSettings['bsno_rules_url'] ?? '') || !empty($_POST['bsno_reset_rules'])) {
            $data['bsno_rules_revision'] = bin2hex(random_bytes(16));
            $data['bsno_rules_updated'] = time();
        }
        foreach ($data as $key=>$value) if ((string)($modSettings[$key] ?? '') !== (string)$value) {
            $data['bsno_generation'] = bin2hex(random_bytes(16));
            break;
        }
        updateSettings($data);
        redirectexit('action=admin;area=modsettings;sa=bsno');
    }
    $context['bsno_boards'] = array();
    $r = $smcFunc['db_query']('', 'SELECT id_board, name FROM {db_prefix}boards WHERE redirect={string:blank} ORDER BY name', array('blank'=>''));
    while ($row=$smcFunc['db_fetch_assoc']($r)) if (empty($modSettings['recycle_enable']) || (int)$row['id_board'] !== (int)($modSettings['recycle_board'] ?? 0)) $context['bsno_boards'][(int)$row['id_board']] = $row['name'];
    $smcFunc['db_free_result']($r);
    $context['bsno_invalid_selection'] = !empty($modSettings['bsno_intro_board']) && !isset($context['bsno_boards'][(int)$modSettings['bsno_intro_board']]);
    $context['page_title']=$txt['bsno_title'];
    $context['sub_template']='bsno_admin';
    loadTemplate('NewMemberOnboarding');
}
