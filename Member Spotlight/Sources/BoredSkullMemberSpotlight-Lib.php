<?php
/** BoredSkull Member Spotlight 1.2.0 | ISC licence
 * The current awards, used by the board index, the public page and the admin page. */
if (!defined('SMF')) die('No direct access');

if (!defined('BSMS_VERSION')) define('BSMS_VERSION', '1.2.0');

/** The words for the cards and menus. A translation without the small file uses its full one. */
function BSMS_lang() {
    global $settings, $txt, $user_info;
    if (isset($txt['bsms_spotlight'])) return;
    $language = $user_info['language'] ?? 'english';
    $file = $settings['default_theme_dir'] . '/languages/BoredSkullMemberSpotlight%s.' . $language . '.php';
    loadLanguage($language !== 'english' && !is_file(sprintf($file, 'Menu')) && is_file(sprintf($file, '')) ? 'BoredSkullMemberSpotlight' : 'BoredSkullMemberSpotlightMenu', '', false);
}
/** Every word, for the admin page, the public page and profiles. */
function BSMS_lang_full() { loadLanguage('BoredSkullMemberSpotlight', '', false); }
function BSMS_escape($v) { global $smcFunc; return $smcFunc['htmlspecialchars']((string)$v, ENT_QUOTES); }
function BSMS_enabled() { global $modSettings; return !empty($modSettings['bsms_enabled']); }
function BSMS_period_key($timestamp = null, $period = null) {
    global $modSettings;
    $timestamp = $timestamp === null ? time() : (int)$timestamp;
    $period = $period === null ? 'weekly' : $period;
    return $period === 'monthly' ? gmdate('Y-m', $timestamp) : gmdate('o-\WW', $timestamp);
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
/**
 * The featured members for this week and this month, in one query. The periods that have somebody are kept in a
 * setting, so there is no query at all when nobody has been chosen.
 */
function BSMS_featured($refresh = false) {
    global $smcFunc, $modSettings;
    static $featured = null;
    if ($featured !== null && !$refresh) return $featured;
    $featured = array();
    if (!BSMS_enabled()) return $featured;
    $keys = array();
    $chosen = isset($modSettings['bsms_chosen']) ? explode(',', $modSettings['bsms_chosen']) : null;
    foreach (array('weekly', 'monthly') as $period) {
        if (isset($modSettings['bsms_'.$period.'_enabled']) && empty($modSettings['bsms_'.$period.'_enabled'])) continue;
        $key = BSMS_period_key(null, $period);
        if ($chosen === null || in_array($key, $chosen, true)) $keys[$key] = $period;
    }
    if (!$keys) return $featured;
    $r = $smcFunc['db_query']('', 'SELECT h.id_member, h.period_key, h.selected_at, h.method, m.real_name, m.avatar, m.email_address, m.member_ip, m.member_ip2, a.filename, r.reason
        FROM {db_prefix}bsms_history AS h INNER JOIN {db_prefix}members AS m ON (m.id_member=h.id_member)
        LEFT JOIN {db_prefix}bsms_optouts AS o ON (o.id_member=h.id_member) LEFT JOIN {db_prefix}bsms_reasons AS r ON (r.period_key=h.period_key) LEFT JOIN {db_prefix}attachments AS a ON (a.id_member=h.id_member)
        WHERE h.period_key IN ({array_string:keys}) AND m.is_activated={int:active} AND o.id_member IS NULL', array('keys'=>array_keys($keys),'active'=>1));
    $rows = array();
    while ($row = $smcFunc['db_fetch_assoc']($r)) $rows[$keys[$row['period_key']]] = $row;
    $smcFunc['db_free_result']($r);
    $clear = BSMS_not_banned($rows);
    foreach ($keys as $period) {
        if (!isset($rows[$period]) || !in_array((int) $rows[$period]['id_member'], $clear, true)) continue;
        $row = $rows[$period];
        $avatar = set_avatar_data(array('filename'=>$row['filename'], 'avatar'=>$row['avatar'], 'email'=>$row['email_address']));
        unset($row['email_address'], $row['member_ip'], $row['member_ip2'], $row['filename']);
        $featured[$period] = array('award'=>$period, 'reason'=>(string) $row['reason'], 'avatar_html'=>$avatar['image'] ?? '') + $row;
    }
    return $featured;
}
function BSMS_current($period = 'weekly') { return BSMS_featured()[$period] ?? false; }
/** Which of these members aren't banned. Checked again whenever a ban changes, and once a day. */
function BSMS_not_banned($rows) {
    global $modSettings;
    $ids = array();
    foreach ($rows as $row) $ids[(int) $row['id_member']] = $row;
    if (!$ids) return array();
    ksort($ids);
    $for = ($modSettings['banLastUpdated'] ?? 0) . '|' . gmdate('Ymd') . '|' . implode(',', array_keys($ids)) . '|';
    $saved = $modSettings['bsms_clear'] ?? '';
    if (strpos($saved, $for) === 0) return array_map('intval', array_filter(explode(',', substr($saved, strlen($for)))));
    $clear = array();
    foreach ($ids as $id => $row) if (!BSMS_banned($row)) $clear[] = $id;
    updateSettings(array('bsms_clear' => $for . implode(',', $clear)));
    return $clear;
}
/** Use the member's stored email and IPs in addition to exact member-ID bans. */
function BSMS_banned($member) {
    global $smcFunc;
    $member_id = (int) $member['id_member'];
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
    return $banned;
}
