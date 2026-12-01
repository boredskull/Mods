<?php
/** BoredSkull Member Spotlight v1.1.1 | ISC licence */
if (!defined('SMF')) die('No direct access');

function BSMS_escape($v) { global $smcFunc; return $smcFunc['htmlspecialchars']((string)$v, ENT_QUOTES); }
function BSMS_enabled() { global $modSettings; return !empty($modSettings['bsms_enabled']); }
function BSMS_period_key($timestamp = null, $period = null) {
    global $modSettings;
    $timestamp = $timestamp === null ? time() : (int)$timestamp;
    $period = $period === null ? 'weekly' : $period;
    return $period === 'monthly' ? gmdate('Y-m', $timestamp) : gmdate('o-\WW', $timestamp);
}
function BSMS_lang() {
    static $loaded = false;
    if (!$loaded && function_exists('loadLanguage')) { loadLanguage('BoredSkullMemberSpotlight', '', false); $loaded = true; }
}
/** Human-readable period: "Week 49" (or "Week 49, 2026" with $with_year) / "November 2026". */
function BSMS_period_label($key, $with_year = false) {
    global $txt;
    BSMS_lang();
    $key = (string) $key;
    if (preg_match('~^(\d{4})-W(\d{1,2})$~', $key, $m))
        return $with_year ? sprintf($txt['bsms_week_year_label'], (int)$m[2], (int)$m[1]) : sprintf($txt['bsms_week_label'], (int)$m[2]);
    if (preg_match('~^(\d{4})-(\d{1,2})$~', $key, $m) && isset($txt['months'][(int)$m[2]]))
        return sprintf($txt['bsms_month_label'], $txt['months'][(int)$m[2]], (int)$m[1]);
    return $key;
}
function BSMS_actions(&$actions) { $actions['spotlight'] = array('BoredSkullMemberSpotlight.php', 'BSMS_public'); }
/** Register the item in the Configuration > Modification Settings dropdown.
 *  SMF builds this menu separately from ModifyModSettings()'s page tabs.
 */
function BSMS_admin_areas(&$admin_areas) {
    global $txt;
    BSMS_lang();
    if (!isset($admin_areas['config']['areas']['modsettings']['subsections']) ||
        !is_array($admin_areas['config']['areas']['modsettings']['subsections'])) return;
    $admin_areas['config']['areas']['modsettings']['subsections']['bsms'] = array($txt['bsms_spotlight']);
}
function BSMS_admin_tab(&$subActions) {
    global $context, $txt;
    BSMS_lang();
    $subActions['bsms'] = 'BSMS_admin';
    if (!empty($context['admin_menu_name'])) {
        $menu = $context['admin_menu_name'];
        $context[$menu]['tab_data']['tabs']['bsms'] = array(
            'label' => $txt['bsms_spotlight'],
            'description' => $txt['bsms_admin_desc'],
        );
    }
}
function BSMS_profile_areas(&$areas) {
    global $txt;
    if (!BSMS_enabled()) return;
    BSMS_lang();
    $areas['info']['areas']['bsms'] = array('label' => $txt['bsms_spotlight'], 'icon' => 'members', 'file' => 'BoredSkullMemberSpotlight.php', 'function' => 'BSMS_profile', 'permission' => array('own' => 'is_not_guest', 'any' => 'profile_view'));
}
function BSMS_board_index() {
    global $context;
    if (!BSMS_enabled()) return;
    $featured = array_filter(array('weekly' => BSMS_current('weekly'), 'monthly' => BSMS_current('monthly')));
    if (!$featured || empty($GLOBALS['modSettings']['bsms_show_index'])) return;
    BSMS_lang();
    loadTemplate('BoredSkullMemberSpotlight');
    loadCSSFile('member-spotlight.css', array('minimize'=>true, 'seed'=>'1.1.1'), 'bsms');
    $context['bsms_featured'] = $featured;
    if (empty($context['info_center']) || !is_array($context['info_center'])) $context['info_center'] = array();
    $context['info_center'][] = array('tpl' => 'bsms_spotlight', 'txt' => 'bsms_spotlight');
}
function BSMS_daily() { if (BSMS_enabled()) { BSMS_lang(); BSMS_rotate(); } }
function BSMS_eligible($member_id) {
    global $smcFunc;
    $member_id = (int) $member_id;
    if ($member_id < 1) return false;
    // Use the member's stored email and IPs in addition to exact member-ID bans.
    // A suspended account (including a full-ban activation flag) is never eligible.
    $r = $smcFunc['db_query']('', 'SELECT m.id_member, m.email_address, m.member_ip, m.member_ip2 FROM {db_prefix}members AS m LEFT JOIN {db_prefix}bsms_optouts AS o ON (o.id_member=m.id_member) WHERE m.id_member={int:id} AND m.is_activated={int:active} AND o.id_member IS NULL LIMIT 1', array('id'=>$member_id,'active'=>1));
    $member = $smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
    if (!$member) return false;
    $conditions = array('bi.id_member={int:id}');
    $params = array('id'=>$member_id,'yes'=>1,'now'=>time());
    if (!empty($member['email_address'])) {
        $conditions[] = '{string:email} LIKE bi.email_address';
        $params['email'] = $member['email_address'];
    }
    foreach (array('member_ip'=>'ip1','member_ip2'=>'ip2') as $column=>$var) {
        if (empty($member[$column]) || $member[$column]==='unknown') continue;
        $conditions[] = '{inet:'.$var.'} BETWEEN bi.ip_low AND bi.ip_high';
        $params[$var] = inet_dtop($member[$column]);
        if (!$params[$var]) { array_pop($conditions); unset($params[$var]); }
    }
    $r=$smcFunc['db_query']('ban_like','SELECT bi.id_ban FROM {db_prefix}ban_items AS bi INNER JOIN {db_prefix}ban_groups AS bg ON (bg.id_ban_group=bi.id_ban_group) WHERE ('.implode(' OR ',$conditions).') AND (bg.cannot_access={int:yes} OR bg.cannot_login={int:yes} OR bg.cannot_post={int:yes}) AND (bg.expire_time IS NULL OR bg.expire_time>{int:now}) LIMIT 1',$params);
    $banned=(bool)$smcFunc['db_num_rows']($r);$smcFunc['db_free_result']($r);
    return !$banned;
}
function BSMS_resolve_member($input) {
    global $smcFunc;
    $input = trim((string)$input);
    if ($input === '') return 0;
    if (ctype_digit($input)) return (int)$input;
    // Exact matches only: avoid silently choosing the wrong member when names overlap.
    $r = $smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}members WHERE member_name={string:name} OR real_name={string:name} LIMIT 2', array('name'=>$input));
    $ids = array();
    while ($row = $smcFunc['db_fetch_assoc']($r)) $ids[] = (int)$row['id_member'];
    $smcFunc['db_free_result']($r);
    return count($ids) === 1 ? $ids[0] : 0;
}
function BSMS_reason($key) {
    global $smcFunc;
    $r = $smcFunc['db_query']('', 'SELECT reason FROM {db_prefix}bsms_reasons WHERE period_key={string:key} LIMIT 1', array('key'=>$key));
    $row = $smcFunc['db_fetch_assoc']($r);
    $smcFunc['db_free_result']($r);
    return $row ? (string)$row['reason'] : '';
}
function BSMS_set_reason($key, $reason) {
    global $smcFunc;
    $reason = trim(strip_tags((string)$reason));
    if (function_exists('mb_substr')) $reason = mb_substr($reason, 0, 500, 'UTF-8');
    else $reason = substr($reason, 0, 500);
    $smcFunc['db_insert']('replace', '{db_prefix}bsms_reasons', array('period_key'=>'string-16','reason'=>'string-500'), array($key,$reason), array('period_key'));
}
function BSMS_current($period = 'weekly') {
    global $smcFunc, $modSettings;
    if (!BSMS_enabled()) return false;
    $r = $smcFunc['db_query']('', 'SELECT h.id_member, h.period_key, h.selected_at, h.method, m.real_name, m.avatar FROM {db_prefix}bsms_history AS h INNER JOIN {db_prefix}members AS m ON (m.id_member=h.id_member) WHERE h.period_key={string:period} ORDER BY h.id_history DESC LIMIT 1', array('period'=>BSMS_period_key(null, $period)));
    $row=$smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
    if (!$row || !BSMS_eligible((int)$row['id_member'])) return false;
    if (isset($modSettings['bsms_'.$period.'_enabled']) && empty($modSettings['bsms_'.$period.'_enabled'])) return false;
    $row['show_index'] = !empty($modSettings['bsms_show_index']);
    $row['award'] = $period;
    $row['reason'] = BSMS_reason($row['period_key']);
    // Let SMF generate correct avatar markup for external and uploaded avatars.
    $row['avatar_html'] = '';
    if (function_exists('loadMemberData') && function_exists('loadMemberContext')) {
        global $memberContext;
        loadMemberData(array((int) $row['id_member']));
        if (loadMemberContext((int) $row['id_member']) && !empty($memberContext[(int) $row['id_member']]['avatar']['image'])) {
            $row['avatar_html'] = $memberContext[(int) $row['id_member']]['avatar']['image'];
        }
    }
    return $row;
}
function BSMS_candidate($period = 'weekly') {
    global $smcFunc, $txt;
    // Bounded candidate set: established contributors during the preceding 30 days.
    $r=$smcFunc['db_query']('', 'SELECT m.id_member, COUNT(msg.id_msg) AS activity FROM {db_prefix}members AS m INNER JOIN {db_prefix}messages AS msg ON (msg.id_member=m.id_member AND msg.approved={int:yes} AND msg.poster_time>={int:since}) LEFT JOIN {db_prefix}bsms_optouts AS o ON (o.id_member=m.id_member) WHERE m.is_activated={int:active} AND o.id_member IS NULL GROUP BY m.id_member ORDER BY activity DESC LIMIT 100', array('yes'=>1,'since'=>time()-30*86400,'active'=>1));
    $scores=array();
    while ($row=$smcFunc['db_fetch_assoc']($r)) { $id=(int)$row['id_member']; $scores[$id]=(int)$row['activity']; }
    $smcFunc['db_free_result']($r);
    if (!$scores) return 0;
    // Optional integrations can add scores for Trust Levels, Q&A and Enhanced Reactions.
    // No integration-specific UI or dependency is assumed by this mod.
    try { call_integration_hook('integrate_bsms_candidate_scores', array(&$scores)); }
    catch (Throwable $e) { log_error(sprintf($txt['bsms_err_scoring'], $e->getMessage())); }
    foreach ($scores as $id=>$value) if (!is_numeric($id) || (int)$id<1 || !is_numeric($value) || !is_finite((float)$value) || (float)$value<=0) unset($scores[$id]);
    arsort($scores, SORT_NUMERIC);
    // Prefer someone not already selected in the preceding two periods.
    $r=$smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}bsms_history WHERE period_key!={string:current} ORDER BY selected_at DESC LIMIT 2', array('current'=>BSMS_period_key(null, $period)));
    $recent=array(); while ($row=$smcFunc['db_fetch_assoc']($r)) $recent[(int)$row['id_member']]=true; $smcFunc['db_free_result']($r);
    foreach (array_keys($scores) as $id) if (!isset($recent[(int)$id]) && BSMS_eligible((int)$id)) return (int)$id;
    foreach (array_keys($scores) as $id) if (BSMS_eligible((int)$id)) return (int)$id;
    return 0;
}
function BSMS_select($member_id, $method='manual', $period='weekly') {
    global $smcFunc, $txt;
    $member_id=(int)$member_id;
    if (!in_array($method,array('manual','activity'),true) || !BSMS_eligible($member_id)) return false;
    $key=BSMS_period_key(null, $period);
    $now=time();
    $changed=false;
    $smcFunc['db_transaction']('begin');
    try {
        // Lock the existing selection to avoid competing administrative replacements.
        $r=$smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}bsms_history WHERE period_key={string:key} LIMIT 1 FOR UPDATE', array('key'=>$key));
        $previous=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
        $old=$previous?(int)$previous['id_member']:0;
        if ($old === $member_id) {
            $smcFunc['db_transaction']('commit');
            return true;
        }
        if ($old && $method==='activity' && BSMS_eligible($old)) {
            $smcFunc['db_transaction']('commit');
            return false;
        }
        if ($old) {
            $smcFunc['db_query']('', 'UPDATE {db_prefix}bsms_history SET id_member={int:member}, selected_at={int:now}, method={string:method} WHERE period_key={string:key}',array('member'=>$member_id,'now'=>$now,'method'=>$method,'key'=>$key));
        } else {
            $smcFunc['db_insert']('ignore','{db_prefix}bsms_history',array('period_key'=>'string-16','id_member'=>'int','selected_at'=>'int','method'=>'string-16'),array($key,$member_id,$now,$method),array('id_history'));
        }
        $r=$smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}bsms_history WHERE period_key={string:key} LIMIT 1',array('key'=>$key));
        $selected=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
        if (!$selected || (int)$selected['id_member']!==$member_id) throw new RuntimeException($txt['bsms_err_concurrent']);
        // Append-only audit preserves the replaced member and the new member.
        $event=$smcFunc['db_insert']('', '{db_prefix}bsms_selection_audit',array('period_key'=>'string-16','previous_member'=>'int','id_member'=>'int','selected_at'=>'int','method'=>'string-16'),array($key,$old,$member_id,$now,$method),array('id_audit'),1);
        if (!$event) throw new RuntimeException($txt['bsms_err_audit']);
        $smcFunc['db_transaction']('commit');
        $changed=true;
    } catch (Throwable $e) {
        $smcFunc['db_transaction']('rollback');
        log_error(sprintf($txt['bsms_err_selection'], $e->getMessage()));
        return false;
    }
    if ($changed) {
        BSMS_set_reason($key, '');
        try { call_integration_hook('integrate_bsms_selected',array($member_id,$key,$method)); }
        catch (Throwable $e) { log_error(sprintf($txt['bsms_err_callback'], $e->getMessage())); }
    }
    return true;
}
function BSMS_rotate() {
    global $modSettings;
    if (!BSMS_enabled()) return;
    foreach (array('weekly', 'monthly') as $period) {
        if (empty($modSettings['bsms_'.$period.'_enabled']) && isset($modSettings['bsms_'.$period.'_enabled'])) continue;
        if (BSMS_current($period)) continue;
        $mode = isset($modSettings['bsms_mode_'.$period]) ? $modSettings['bsms_mode_'.$period] : (isset($modSettings['bsms_mode']) ? $modSettings['bsms_mode'] : 'manual');
        if ($mode !== 'activity') continue;
        $candidate = BSMS_candidate($period);
        if ($candidate) BSMS_select($candidate, 'activity', $period);
    }
}
function BSMS_trust_available() {
    global $sourcedir, $modSettings, $smcFunc;
    if (empty($modSettings['tl_enabled']) || !is_file($sourcedir . '/TrustLevels.php')) return false;
    // Check that the companion mod actually registered its hooks, not merely leftover files.
    $r = $smcFunc['db_query']('', 'SELECT value FROM {db_prefix}settings WHERE variable={string:hooks} LIMIT 1', array('hooks'=>'integrate_admin_areas'));
    $row = $smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
    return !empty($row['value']) && strpos($row['value'], 'TrustLevels') !== false;
}
function BSMS_trust_boost($id, $key) {
    global $sourcedir, $smcFunc, $user_info, $txt;
    if (!BSMS_trust_available() || !BSMS_eligible($id)) return $txt['bsms_trust_unavailable'];
    require_once($sourcedir . '/TrustLevels.php');
    if (!class_exists('TrustLevels')) return $txt['bsms_trust_load_failed'];
    $r = $smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}bsms_trust_awards WHERE period_key={string:key} AND id_member={int:id} LIMIT 1', array('key'=>$key,'id'=>$id));
    $already = $smcFunc['db_num_rows']($r) > 0; $smcFunc['db_free_result']($r);
    if ($already) return $txt['bsms_trust_already'];
    $r=$smcFunc['db_query']('', 'SELECT level, locked FROM {db_prefix}trust_members WHERE id_member={int:id} LIMIT 1',array('id'=>$id));
    $old=$smcFunc['db_fetch_assoc']($r);$smcFunc['db_free_result']($r);
    if (!$old) return $txt['bsms_trust_no_level'];
    if (!empty($old['locked'])) return $txt['bsms_trust_locked'];
    $current=(int)$old['level'];
    if ($current>=TrustLevels::top()) return $txt['bsms_trust_top'];
    $levels=TrustLevels::levels();
    if (!empty($levels[$current+1]['manual'])) return $txt['bsms_trust_manual_next'];
    // A spotlight reward is a one-step promotion. Keep future automatic recalculation
    // from immediately undoing it by using the established staff-lock mechanism.
    try {
        TrustLevels::setLevel($id,$current+1,$current,(int)$user_info['id'],sprintf($txt['bsms_trust_log_reason'], BSMS_period_label($key, true)),true);
        $smcFunc['db_insert']('ignore','{db_prefix}bsms_trust_awards',array('period_key'=>'string-16','id_member'=>'int','awarded_at'=>'int','old_level'=>'int','new_level'=>'int'),array($key,$id,time(),$current,$current+1),array('period_key','id_member'));
    } catch (Throwable $e) { log_error(sprintf($txt['bsms_err_trust'], $e->getMessage())); return $txt['bsms_trust_failed']; }
    return $txt['bsms_trust_promoted'];
}
function BSMS_admin() {
    global $context, $modSettings, $txt;
    isAllowedTo('admin_forum');
    BSMS_lang();
    loadTemplate('BoredSkullMemberSpotlight');
    loadCSSFile('member-spotlight.css', array('minimize'=>true, 'seed'=>'1.1.1'), 'bsms');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkSession('post');
        $action = isset($_POST['bsms_action']) ? (string) $_POST['bsms_action'] : '';
        $period = isset($_POST['bsms_award']) && $_POST['bsms_award'] === 'monthly' ? 'monthly' : 'weekly';
        $notice = $txt['bsms_notice_no_changes'];
        if ($action === 'settings') {
            $updates = array(
                'bsms_enabled' => !empty($_POST['bsms_enabled']) ? 1 : 0,
                'bsms_show_index' => !empty($_POST['bsms_show_index']) ? 1 : 0,
                'bsms_weekly_enabled' => !empty($_POST['bsms_weekly_enabled']) ? 1 : 0,
                'bsms_monthly_enabled' => !empty($_POST['bsms_monthly_enabled']) ? 1 : 0,
                'bsms_mode_weekly' => isset($_POST['bsms_mode_weekly']) && $_POST['bsms_mode_weekly'] === 'activity' ? 'activity' : 'manual',
                'bsms_mode_monthly' => isset($_POST['bsms_mode_monthly']) && $_POST['bsms_mode_monthly'] === 'activity' ? 'activity' : 'manual',
            );
            updateSettings($updates); $modSettings=array_merge($modSettings,$updates);
            $notice = $txt['bsms_notice_settings_saved'];
        } elseif ($action === 'select') {
            $id = BSMS_resolve_member(isset($_POST['bsms_member']) ? $_POST['bsms_member'] : '');
            if (!$id || !BSMS_select($id, 'manual', $period))
                $notice = $txt['bsms_notice_select_failed'];
            else {
                BSMS_set_reason(BSMS_period_key(null, $period), isset($_POST['bsms_reason']) ? $_POST['bsms_reason'] : '');
                $notice = $txt['bsms_notice_selected_'.$period];
                if (!empty($_POST['bsms_trust_boost']) && BSMS_trust_available())
                    $notice .= ' '.BSMS_trust_boost($id,BSMS_period_key(null,$period));
            }
        } elseif ($action === 'reason') {
            if (!BSMS_current($period)) $notice = $txt['bsms_notice_reason_needs_member'];
            else { BSMS_set_reason(BSMS_period_key(null, $period), isset($_POST['bsms_reason']) ? $_POST['bsms_reason'] : ''); $notice = $txt['bsms_notice_reason_updated']; }
        }
        $_SESSION['bsms_notice'] = $notice;
        redirectexit('action=admin;area=modsettings;sa=bsms');
    }
    $context['page_title'] = $txt['bsms_spotlight'];
    $context['sub_template'] = 'bsms_admin';
    $context['bsms_weekly'] = BSMS_current('weekly');
    $context['bsms_monthly'] = BSMS_current('monthly');
    $context['bsms_trust_available'] = BSMS_trust_available();
    $context['bsms_notice'] = isset($_SESSION['bsms_notice']) ? $_SESSION['bsms_notice'] : '';
    unset($_SESSION['bsms_notice']);
}
function BSMS_history($member_id) {
    global $smcFunc;
    $r=$smcFunc['db_query']('', 'SELECT period_key,selected_at,method FROM {db_prefix}bsms_selection_audit WHERE id_member={int:id} ORDER BY selected_at DESC LIMIT 30', array('id'=>(int)$member_id));
    $rows=array();while ($x=$smcFunc['db_fetch_assoc']($r)) $rows[]=$x;$smcFunc['db_free_result']($r);return $rows;
}
function BSMS_profile($memID) {
    global $context,$smcFunc,$user_info,$txt;
    if (!BSMS_enabled()) fatal_lang_error('no_access',false);
    BSMS_lang();
    loadTemplate('BoredSkullMemberSpotlight');
    loadCSSFile('member-spotlight.css', array('minimize'=>true, 'seed'=>'1.1.1'), 'bsms');
    $context['page_title']=$txt['bsms_spotlight'];$context['sub_template']='bsms_profile';
    $context['bsms_member']=(int)$memID;
    $context['bsms_history']=BSMS_history($memID);
    $context['bsms_own']=(int)$user_info['id']===(int)$memID;
    $r=$smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}bsms_optouts WHERE id_member={int:id} LIMIT 1', array('id'=>(int)$memID));
    $context['bsms_opted_out']=(bool)$smcFunc['db_num_rows']($r);$smcFunc['db_free_result']($r);
    $context['bsms_optout_notice']=$txt['bsms_optout_notice'];
}
function BSMS_public() {
    global $context,$user_info,$smcFunc,$txt;
    if (!BSMS_enabled()) fatal_lang_error('no_access',false);
    if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['bsms_optout'])) {
        if (!empty($user_info['is_guest']) || empty($user_info['id'])) fatal_lang_error('no_access',false);
        checkSession('post');
        if (!empty($_POST['bsms_optout_value'])) $smcFunc['db_insert']('ignore','{db_prefix}bsms_optouts',array('id_member'=>'int','opted_at'=>'int'),array((int)$user_info['id'],time()),array('id_member'));
        else $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsms_optouts WHERE id_member={int:id}',array('id'=>(int)$user_info['id']));
        redirectexit('action=profile;area=bsms;u='.(int)$user_info['id']);
    }
    loadTemplate('BoredSkullMemberSpotlight');
    loadCSSFile('member-spotlight.css', array('minimize'=>true, 'seed'=>'1.1.1'), 'bsms');
    BSMS_lang();
    $context['page_title']=$txt['bsms_spotlight'];$context['sub_template']='bsms_public';
    $context['bsms_weekly']=BSMS_current('weekly');
    $context['bsms_monthly']=BSMS_current('monthly');
}
