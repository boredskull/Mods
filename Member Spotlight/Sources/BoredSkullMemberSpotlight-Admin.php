<?php
/** BoredSkull Member Spotlight 1.2.0 | ISC licence
 * Choosing members, automatic selection, and the admin page. */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/BoredSkullMemberSpotlight-Lib.php');

function BSMS_eligible($member_id) {
    global $smcFunc;
    $member_id = (int) $member_id;
    if ($member_id < 1) return false;
    // A suspended account (including a full-ban activation flag) is never eligible.
    $r = $smcFunc['db_query']('', 'SELECT m.id_member, m.email_address, m.member_ip, m.member_ip2 FROM {db_prefix}members AS m LEFT JOIN {db_prefix}bsms_optouts AS o ON (o.id_member=m.id_member) WHERE m.id_member={int:id} AND m.is_activated={int:active} AND o.id_member IS NULL LIMIT 1', array('id'=>$member_id,'active'=>1));
    $member = $smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
    return $member && !BSMS_banned($member);
}
function BSMS_resolve_member($input) {
    global $smcFunc;
    $input = trim((string)$input);
    if ($input === '') return 0;
    if (ctype_digit($input)) return (int)$input;
    // Display names are stored with & and quotes escaped.
    // Exact matches only: avoid silently choosing the wrong member when names overlap.
    $r = $smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}members WHERE member_name={string:name} OR real_name={string:name} OR real_name={string:stored} LIMIT 2', array('name'=>$input, 'stored'=>$smcFunc['htmlspecialchars']($input, ENT_QUOTES)));
    $ids = array();
    while ($row = $smcFunc['db_fetch_assoc']($r)) $ids[] = (int)$row['id_member'];
    $smcFunc['db_free_result']($r);
    return count($ids) === 1 ? $ids[0] : 0;
}
function BSMS_set_reason($key, $reason) {
    global $smcFunc;
    // Take out tags only. strip_tags would also lose everything after a < such as <3.
    $reason = trim(preg_replace('~</?[a-z][^<>]*>~i', '', (string)$reason));
    if (function_exists('mb_substr')) $reason = mb_substr($reason, 0, 500, 'UTF-8');
    else $reason = substr($reason, 0, 500);
    $smcFunc['db_insert']('replace', '{db_prefix}bsms_reasons', array('period_key'=>'string-16','reason'=>'string-500'), array($key,$reason), array('period_key'));
}
/** Keep the latest periods that have somebody, so the board index knows without asking. */
function BSMS_remember_chosen() {
    global $smcFunc;
    $r = $smcFunc['db_query']('', 'SELECT period_key FROM {db_prefix}bsms_history ORDER BY selected_at DESC LIMIT 10', array());
    $keys = array(); while ($row = $smcFunc['db_fetch_assoc']($r)) $keys[] = $row['period_key'];
    $smcFunc['db_free_result']($r);
    updateSettings(array('bsms_chosen' => $keys ? implode(',', $keys) : 'none'));
}
/** The first message since a given time. Messages are numbered in order, so a few quick lookups save reading them all. */
function BSMS_first_message($since) {
    global $smcFunc, $modSettings;
    $low = 1; $high = (int) ($modSettings['maxMsgID'] ?? 0) + 1;
    while ($low < $high) {
        $middle = intdiv($low + $high, 2);
        $r = $smcFunc['db_query']('', 'SELECT id_msg, poster_time FROM {db_prefix}messages WHERE id_msg>={int:id} ORDER BY id_msg LIMIT 1', array('id'=>$middle));
        $row = $smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
        if (!$row || (int) $row['poster_time'] >= $since) $high = $middle;
        else $low = (int) $row['id_msg'] + 1;
    }
    return $low;
}
function BSMS_candidate($period = 'weekly') {
    global $smcFunc, $modSettings, $txt;
    $since = time()-30*86400;
    // Bounded candidate set: established contributors during the preceding 30 days.
    $r=$smcFunc['db_query']('', 'SELECT m.id_member, COUNT(msg.id_msg) AS activity FROM {db_prefix}members AS m INNER JOIN {db_prefix}messages AS msg ON (msg.id_member=m.id_member AND msg.approved={int:yes} AND msg.id_msg>={int:first} AND msg.poster_time>={int:since}'.(empty($modSettings['recycle_enable']) ? '' : ' AND msg.id_board!={int:recycle}').') LEFT JOIN {db_prefix}bsms_optouts AS o ON (o.id_member=m.id_member) WHERE m.is_activated={int:active} AND o.id_member IS NULL GROUP BY m.id_member ORDER BY activity DESC LIMIT 100', array('yes'=>1,'since'=>$since,'first'=>BSMS_first_message($since),'recycle'=>(int) ($modSettings['recycle_board'] ?? 0),'active'=>1));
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
    // Prefer someone who hasn't won this award in its last two periods, and doesn't hold the other one now.
    $now = array(BSMS_period_key(null, 'weekly'), BSMS_period_key(null, 'monthly'));
    $r=$smcFunc['db_query']('', 'SELECT id_member, period_key FROM {db_prefix}bsms_history WHERE period_key!={string:current} ORDER BY selected_at DESC LIMIT 25', array('current'=>BSMS_period_key(null, $period)));
    $recent=array(); $past=0;
    while ($row=$smcFunc['db_fetch_assoc']($r)) {
        $same = (strpos($row['period_key'], 'W') === false ? 'monthly' : 'weekly') === $period;
        if ($same ? $past++ < 2 : in_array($row['period_key'], $now, true)) $recent[(int)$row['id_member']]=true;
    }
    $smcFunc['db_free_result']($r);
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
            $smcFunc['db_insert']('ignore','{db_prefix}bsms_history',array('period_key'=>'string-16','id_member'=>'int','selected_at'=>'int','method'=>'string-16'),array($key,$member_id,$now,$method),array('period_key'));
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
        BSMS_remember_chosen();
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
        if ($candidate && BSMS_select($candidate, 'activity', $period)) BSMS_featured(true);
    }
}
function BSMS_trust_available() {
    global $sourcedir, $modSettings;
    if (empty($modSettings['tl_enabled']) || !is_file($sourcedir . '/TrustLevels.php')) return false;
    // Check that the companion mod actually registered its hooks, not merely leftover files.
    return strpos($modSettings['integrate_admin_areas'] ?? '', 'TrustLevels') !== false;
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
function BSMS_admin_page() {
    global $context, $modSettings, $txt;
    isAllowedTo('admin_forum');
    BSMS_lang_full();
    loadTemplate('BoredSkullMemberSpotlightAdmin');
    loadTemplate('BoredSkullMemberSpotlight');
    loadCSSFile('member-spotlight.css', array('default_theme'=>true, 'minimize'=>false, 'seed'=>BSMS_VERSION), 'bsms');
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
