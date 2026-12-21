<?php
/**
 * BoredSkull Moderation Toolkit 1.2.0
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF')) die('No direct access');

function BSMT_actions(&$actions) { $actions['bsmt'] = array('BoredSkullModerationToolkit.php', 'BSMT_dispatch'); }
function BSMT_admin_tab(&$subActions) {
    global $context, $txt;
    loadLanguage('BoredSkullModerationToolkit');
    $subActions['bsmt'] = 'BSMT_admin';
    if (!empty($context['admin_menu_name']))
        $context[$context['admin_menu_name']]['tab_data']['tabs']['bsmt'] = array('description' => $txt['bsmt_description']);
}
/** Register the visible Configuration > Modification Settings submenu item. */
function BSMT_admin_areas(&$admin_areas) {
    global $txt;
    loadLanguage('BoredSkullModerationToolkit');
    if (!isset($admin_areas['config']['areas']['modsettings']['subsections'])) return;
    $admin_areas['config']['areas']['modsettings']['subsections']['bsmt'] = array($txt['bsmt_title']);
}
/** Extend the actual SMF Moderation Center, not a competing action/page. */
function BSMT_moderate_areas(&$moderation_areas) {
    global $txt;
    if (!isset($moderation_areas['main']['areas'])) return;
    loadLanguage('BoredSkullModerationToolkit');
    $moderation_areas['main']['areas']['bsmt'] = array(
        'label' => $txt['bsmt_title'],
        'function' => 'BSMT_moderation_page',
        'icon' => 'administration',
        'enabled' => BSMT_moderation_access(),
    );
}
/** Ensure moderation permissions are evaluated with SMF's moderation context when available. */
function BSMT_moderation_access() {
    global $context;
    return !empty($context['can_moderate_boards']) || !empty($context['can_moderate_users'])
        || !empty($context['can_moderate_groups']) || !empty($context['can_moderate_approvals'])
        || BSMT_can_moderate();
}
/** Add an actual native block to the Moderation Center home (?action=moderate). */
function BSMT_mod_centre_blocks(&$valid_blocks) {
    if (BSMT_moderation_access()) $valid_blocks['bsmt'] = 'BSMTToolkit';
}
/** Native moderation home block controller. */
function ModBlockBSMTToolkit() {
    loadTemplate('BoredSkullModerationToolkit');
    return 'bsmt_toolkit_block';
}
/** Native Moderation Center controller: keeps SMF's menu, breadcrumbs and context. */
function BSMT_moderation_page() {
    if (!BSMT_moderation_access()) fatal_lang_error('no_access', false);
    BSMT_dispatch();
}
/** Optional AI Assistant integration. The companion mod owns all API calls and limits. */
function BSMT_ai_available() {
    global $modSettings, $sourcedir;
    static $available = null;
    if ($available !== null) return $available;
    if (empty($modSettings['integrate_actions']) || strpos((string) $modSettings['integrate_actions'], 'AIAssistant::hookActions') === false)
        return $available = false;
    if (!is_file($sourcedir . '/AIAssistant.php') || empty($modSettings['aiassist_enabled']))
        return $available = false;
    if (!class_exists('AIAssistant', false)) require_once($sourcedir . '/AIAssistant.php');
    return $available = class_exists('AIAssistant', false) && AIAssistant::taskEnabled('review')
        && allowedTo('aiassist_review') && !empty(AIAssistant::availableProviders());
}
function BSMT_ai_can_review($board) {
    global $modSettings;
    if (!BSMT_ai_available() || !BSMT_can_moderate_board((int) $board)) return false;
    if (!(allowedTo('moderate_forum') || allowedTo('moderate_board', (int) $board))) return false;
    $excluded = array_map('intval', explode(',', (string) (isset($modSettings['aiassist_excluded_boards']) ? $modSettings['aiassist_excluded_boards'] : '')));
    return !in_array((int) $board, $excluded, true);
}
function BSMT_is_admin() { return allowedTo('admin_forum'); }
function BSMT_can_moderate() {
    global $user_info;
    return BSMT_is_admin() || allowedTo('moderate_forum') || (!empty($user_info['mod_cache']['bq']) && $user_info['mod_cache']['bq'] !== '0=1');
}
function BSMT_board_query() {
    global $user_info;
    if (BSMT_is_admin() || allowedTo('moderate_forum')) return '1=1';
    return !empty($user_info['mod_cache']['bq']) ? $user_info['mod_cache']['bq'] : '0=1';
}
function BSMT_can_moderate_board($id) {
    static $known = array();
    $id = (int) $id;
    if (isset($known[$id])) return $known[$id];
    if (BSMT_is_admin() || allowedTo('moderate_forum')) return $known[$id] = true;
    if ($id <= 0) return $known[$id] = false;
    if (allowedTo('moderate_board', $id)) return $known[$id] = true;
    if (!BSMT_can_moderate()) return $known[$id] = false;
    $expr = BSMT_board_query();
    if ($expr === '1=1') return $known[$id] = true;
    if ($expr === '0=1') return $known[$id] = false;
    $row = BSMT_query_one('SELECT id_board FROM {db_prefix}boards WHERE id_board={int:id} AND '. $expr . ' LIMIT 1',array('id'=>$id));
    return $known[$id] = (bool) $row;
}
function BSMT_can_restore_post($post) {
    return $post && BSMT_can_moderate_board((int)$post['id_board']) && allowedTo('modify_any', (int)$post['id_board']);
}
function BSMT_can_assign_member($id,$board) {
    global $modSettings;
    if (!$id || !BSMT_can_moderate_board($board)) return false;
    $m=BSMT_query_one('SELECT id_group,id_post_group,additional_groups,warning FROM {db_prefix}members WHERE id_member={int:id} AND is_activated={int:yes}',array('id'=>(int)$id,'yes'=>1));
    if (!$m) return false;
    $groups=array_unique(array_merge(array((int)$m['id_group'],(int)$m['id_post_group']),array_map('intval',array_filter(explode(',',(string)$m['additional_groups']),'strlen'))));
    if (in_array(1,$groups,true)) return true;
    $b=BSMT_query_one('SELECT id_profile,member_groups,deny_member_groups FROM {db_prefix}boards WHERE id_board={int:id}',array('id'=>(int)$board));
    if (!$b || !array_intersect($groups,explode(',',$b['member_groups'])) || (!empty($modSettings['permission_enable_deny']) && array_intersect($groups,explode(',',$b['deny_member_groups'])) && $b['deny_member_groups']!=='')) return false;
    $direct=BSMT_query_one('SELECT id_member FROM {db_prefix}moderators WHERE id_board={int:board} AND id_member={int:member}',array('board'=>(int)$board,'member'=>(int)$id));
    $group=BSMT_query_one('SELECT id_group FROM {db_prefix}moderator_groups WHERE id_board={int:board} AND id_group IN ({array_int:groups})',array('board'=>(int)$board,'groups'=>$groups));
    if ($direct || $group) $groups[]=3;
    $global=BSMT_query_list('SELECT add_deny FROM {db_prefix}permissions WHERE permission={string:perm} AND id_group IN ({array_int:groups})',array('perm'=>'moderate_forum','groups'=>$groups));
    $local=BSMT_query_list('SELECT add_deny FROM {db_prefix}board_permissions WHERE id_profile={int:profile} AND permission={string:perm} AND id_group IN ({array_int:groups})',array('profile'=>(int)$b['id_profile'],'perm'=>'moderate_board','groups'=>$groups));
    foreach (array($global,$local) as $perms) {
        $vals=array_map('intval',array_column($perms,'add_deny'));
        if (in_array(1,$vals,true) && (empty($modSettings['permission_enable_deny']) || !in_array(0,$vals,true))) return true;
    }
    return ($direct || $group) && (!in_array(0,array_map('intval',array_column($local,'add_deny')),true) || empty($modSettings['permission_enable_deny']));
}

function BSMT_resolve_member_name($input) {
    $input = trim((string) $input);
    global $smcFunc;
    if ($input === '' || $smcFunc['strlen']($input) > 255) fatal_error(BSMT_text('bsmt_ui_66a5e999e949'), false);
    $matches = BSMT_query_list('SELECT id_member, real_name, member_name FROM {db_prefix}members WHERE real_name={string:name} OR member_name={string:name} LIMIT 3', array('name'=>BSMT_e($input)));
    if (!$matches) fatal_error(BSMT_text('bsmt_ui_1d24f3ede1ba'), false);
    if (count($matches) !== 1) fatal_error(BSMT_text('bsmt_ui_23aafd19d3bb'), false);
    return $matches[0];
}
/** Escape for HTML, keeping numeric character references (SMF stores emoji as &#...; without utf8mb4). */
function BSMT_e($value) {
    global $smcFunc;
    return preg_replace('~&amp;(#(?:\d{1,7}|x[0-9a-fA-F]{1,6});)~', '&$1', $smcFunc['htmlspecialchars']((string) $value, ENT_QUOTES));
}
/** Length in characters, as SMF and the form's maxlength count them. */
function BSMT_len($value) { global $smcFunc; return $smcFunc['strlen']((string) $value); }
function BSMT_url($extra = '') { global $scripturl; return $scripturl . '?action=moderate;area=bsmt' . $extra; }
function BSMT_audit($kind, $object, $detail = '') {
    global $smcFunc, $user_info;
    $smcFunc['db_insert']('', '{db_prefix}bsmt_log', array('id_actor' => 'int','kind' => 'string-40','id_object' => 'int','details' => 'string-65534','created_at' => 'int'), array((int) $user_info['id'], substr($kind, 0, 40), (int)$object, substr($detail, 0, 3000), time()), array('id_log'));
}
function BSMT_query_one($sql, $params) {
    global $smcFunc;
    $request = $smcFunc['db_query']('', $sql, $params);
    $row = $smcFunc['db_fetch_assoc']($request);
    $smcFunc['db_free_result']($request);
    return $row ?: false;
}
function BSMT_query_list($sql, $params = array()) {
    global $smcFunc;
    $request = $smcFunc['db_query']('', $sql, $params);
    $rows = array(); while ($row = $smcFunc['db_fetch_assoc']($request)) $rows[] = $row;
    $smcFunc['db_free_result']($request); return $rows;
}
function BSMT_post($id) {
    return BSMT_query_one('SELECT m.id_msg, m.id_topic, m.id_board, m.id_member, m.subject, m.body, m.approved, m.modified_time, t.approved AS topic_approved FROM {db_prefix}messages AS m INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic) WHERE m.id_msg = {int:msg} LIMIT 1', array('msg' => (int)$id));
}
function BSMT_can_view_post($post) {
    global $user_info;
    if (!$post) return false;
    $board = (int)$post['id_board'];
    // permission-aware access works on direct action URLs as well as topic pages
    $visibility = isset($user_info['query_see_board']) ? $user_info['query_see_board'] : '0=1';
    $visible = BSMT_query_one('SELECT b.id_board FROM {db_prefix}boards AS b WHERE b.id_board={int:board} AND (' . $visibility . ') LIMIT 1',array('board'=>$board));
    if (!$visible) return false;
    if ((!$post['approved'] || !$post['topic_approved']) && !BSMT_can_moderate_board($board)) return false;
    return true;
}
function BSMT_can_history($post) {
    global $user_info, $modSettings;
    if (!empty($user_info['is_guest']) || empty($modSettings['bsmt_history']) || !BSMT_can_view_post($post)) return false;
    if (BSMT_can_moderate_board((int)$post['id_board'])) return true;
    $scope = isset($modSettings['bsmt_history_visibility']) ? $modSettings['bsmt_history_visibility'] : 'moderators';
    if ($scope === 'everyone') return !$user_info['is_guest'];
    return $scope === 'author' && !$user_info['is_guest'] && (int)$post['id_member'] === (int)$user_info['id'];
}
function BSMT_wiki_active($id) {
    // No speculative function calls: integration is explicitly discovered from the SMF hook registry.
    // Wiki Posts continues to own and display its own revisions independently.
    global $modSettings, $sourcedir;
    if (empty($modSettings['integrate_actions']) || !is_string($modSettings['integrate_actions']) || strpos($modSettings['integrate_actions'],'BSW_actions')===false) return false;
    if (!function_exists('BSW_get_post') && is_file($sourcedir.'/BoredSkullWiki.php')) require_once($sourcedir.'/BoredSkullWiki.php');
    if (!function_exists('BSW_get_post')) return false;
    $wiki=BSW_get_post((int)$id);
    return !empty($wiki['wiki_enabled']);
}
function BSMT_reconcile_revisions($post) {
    global $smcFunc;
    if (!$post) return;
    $pending=BSMT_query_list('SELECT id_revision,after_hash FROM {db_prefix}bsmt_revisions WHERE id_msg={int:msg} AND confirmed={int:no}',array('msg'=>(int)$post['id_msg'],'no'=>0));
    $actual=hash('sha256',$post['subject']."\0".$post['body']);
    foreach($pending as $r) {
        if (hash_equals((string)$r['after_hash'],$actual))
            $smcFunc['db_query']('','UPDATE {db_prefix}bsmt_revisions SET confirmed={int:yes} WHERE id_revision={int:id} AND confirmed={int:no}',array('yes'=>1,'no'=>0,'id'=>(int)$r['id_revision']));
        else
            $smcFunc['db_query']('','DELETE FROM {db_prefix}bsmt_revisions WHERE id_revision={int:id} AND confirmed={int:no}',array('id'=>(int)$r['id_revision'],'no'=>0));
    }
}
function BSMT_display_list(&$messages,&$posters) {
    global $modSettings,$context,$user_info,$sourcedir;
    $context['bsmt_display_history']=array();
    if (empty($modSettings['bsmt_history']) || !empty($user_info['is_guest']) || !$messages) return;
    $scope=$modSettings['bsmt_history_visibility'] ?? 'moderators';
    $board=(int)($GLOBALS['board'] ?? 0);
    $moderator=BSMT_can_moderate_board($board);
    if (!$moderator && $scope==='moderators') return;
    $ids=array_values(array_unique(array_map('intval',$messages)));
    $rows=BSMT_query_list('SELECT DISTINCT m.id_msg,m.id_member,m.id_topic,m.approved,t.approved AS topic_approved FROM {db_prefix}messages AS m INNER JOIN {db_prefix}topics AS t ON (t.id_topic=m.id_topic) INNER JOIN {db_prefix}bsmt_revisions AS r ON (r.id_msg=m.id_msg) WHERE m.id_msg IN ({array_int:ids}) AND m.id_board={int:board} AND r.created_at >= {int:cutoff}',array('ids'=>$ids,'board'=>$board,'cutoff'=>BSMT_cutoff()));
    foreach ($rows as $r) if ($moderator || ($r['approved'] && $r['topic_approved'] && ($scope==='everyone' || ($scope==='author' && (int)$r['id_member']===(int)$user_info['id'])))) $context['bsmt_display_history'][(int)$r['id_msg']]=false;
    // Only use the companion batch API when available; older Wiki Posts owns its own button.
    if (!empty($modSettings['integrate_actions']) && strpos($modSettings['integrate_actions'],'BSW_actions')!==false) {
        if (!function_exists('BSW_get_posts') && is_file($sourcedir.'/BoredSkullWiki.php')) require_once($sourcedir.'/BoredSkullWiki.php');
        if (function_exists('BSW_get_posts')) {
            foreach (BSW_get_posts($ids) as $r) if (!empty($r['wiki_enabled'])) unset($context['bsmt_display_history'][(int)$r['id_msg']]);
        } elseif (function_exists('BSW_get_post')) {
            foreach (array_keys($context['bsmt_display_history']) as $id) if (BSMT_wiki_active($id)) unset($context['bsmt_display_history'][$id]);
        }
    }
}
function BSMT_display(&$output,&$message,$counter) {
    global $context,$scripturl;
    if (!isset($context['bsmt_display_history'][(int)($output['id'] ?? 0)])) return;
    $output['quickbuttons']['bsmt_history']=array('label'=>BSMT_text('bsmt_ui_528df636e714'),'href'=>$scripturl.'?action=bsmt;topic='.(int)$context['current_topic'].'.0;msg='.(int)$output['id'].';sa=history','icon'=>'modify_button','show'=>true);
}
function BSMT_cutoff() {
    global $modSettings;
    $days=max(1,min(3650,(int)($modSettings['bsmt_history_days'] ?? 90)));
    return time()-86400*$days;
}
function BSMT_prune_history() {
    global $smcFunc;
    $smcFunc['db_query']('','DELETE FROM {db_prefix}bsmt_revisions WHERE created_at < {int:cutoff}',array('cutoff'=>BSMT_cutoff()));
    $smcFunc['db_query']('','DELETE FROM {db_prefix}bsmt_revisions WHERE NOT EXISTS (SELECT 1 FROM {db_prefix}messages AS m WHERE m.id_msg={db_prefix}bsmt_revisions.id_msg)',array());
    // Assignments and notes for reports that SMF has deleted can never be shown again.
    $smcFunc['db_query']('','DELETE FROM {db_prefix}bsmt_assignments WHERE NOT EXISTS (SELECT 1 FROM {db_prefix}log_reported AS r WHERE r.id_report={db_prefix}bsmt_assignments.id_report)',array());
    $smcFunc['db_query']('','DELETE FROM {db_prefix}bsmt_notes WHERE NOT EXISTS (SELECT 1 FROM {db_prefix}log_reported AS r WHERE r.id_report={db_prefix}bsmt_notes.id_report)',array());
}
function BSMT_remove_message($id,$row=array(),$recycle=false) {
    global $smcFunc;
    $smcFunc['db_query']('','DELETE FROM {db_prefix}bsmt_revisions WHERE id_msg={int:id}',array('id'=>(int)$id));
}
function BSMT_remove_topics($topics,$recycle_board=0) {
    global $smcFunc;
    $ids=array_values(array_filter(array_map('intval',(array)$topics)));
    if ($ids) $smcFunc['db_query']('','DELETE FROM {db_prefix}bsmt_revisions WHERE id_msg IN (SELECT id_msg FROM {db_prefix}messages WHERE id_topic IN ({array_int:ids}))',array('ids'=>$ids));
}

function BSMT_before_modify(&$columns, &$params, &$msg, &$topic, &$poster, &$ints) {
    global $modSettings, $smcFunc, $user_info;
    if (empty($modSettings['bsmt_history']) || empty($msg['id'])) return;
    $old = BSMT_post((int)$msg['id']);
    if (!$old || BSMT_wiki_active((int)$msg['id']) || (!array_key_exists('body', $columns) && !array_key_exists('subject', $columns))) return;
    $newbody = isset($columns['body']) ? $columns['body'] : $old['body'];
    $newsubject = isset($columns['subject']) ? $columns['subject'] : $old['subject'];
    if ($newbody === $old['body'] && $newsubject === $old['subject']) return;
    // Reconcile any previous pending snapshot against the current committed post.
    BSMT_reconcile_revisions($old);
    $after_hash=hash('sha256',$newsubject."\0".$newbody);
    $smcFunc['db_insert']('', '{db_prefix}bsmt_revisions', array('id_msg' => 'int','id_editor' => 'int','subject' => 'string-255','body' => 'string','created_at' => 'int','summary' => 'string-255','after_hash'=>'string-64','confirmed'=>'int'), array((int)$msg['id'], (int)$user_info['id'], $old['subject'], $old['body'], time(), !empty($msg['modify_reason']) ? $smcFunc['substr']($msg['modify_reason'],0,200) : BSMT_e(BSMT_text('bsmt_post_edited')),$after_hash,0), array('id_revision'));
}
function BSMT_report($id) {
    return BSMT_query_one('SELECT r.id_report, r.id_board, r.id_topic, r.id_msg, r.id_member, r.subject, r.closed, r.ignore_all, r.num_reports FROM {db_prefix}log_reported AS r WHERE r.id_report = {int:report} LIMIT 1', array('report'=>(int)$id));
}
function BSMT_can_report($report) {
    return $report && BSMT_can_moderate_board((int)$report['id_board']);
}
function BSMT_restricted_until($member_id) {
    global $modSettings, $user_info;
    static $known = array();
    $member_id = (int) $member_id;
    if (empty($modSettings['bsmt_warning_ban_enabled']) || $member_id<1) return 0;
    if (isset($known[$member_id])) return $known[$member_id];
    $threshold=max(1,min(100,(int)($modSettings['bsmt_warning_threshold'] ?? 60)));
    // The current member's warning level is already loaded by SMF.
    if (!empty($user_info['id']) && (int)$user_info['id']===$member_id && isset($user_info['warning']))
        $member=array('warning'=>$user_info['warning']);
    else
        $member=BSMT_query_one('SELECT warning FROM {db_prefix}members WHERE id_member={int:id}',array('id'=>$member_id));
    if (!$member || (int)$member['warning']<$threshold) return $known[$member_id] = 0;
    $hours=max(1,min(720,(int)($modSettings['bsmt_warning_hours'] ?? 24)));
    $event=BSMT_query_one('SELECT log_time FROM {db_prefix}log_comments WHERE id_recipient={int:id} AND comment_type={string:type} AND counter > {int:zero} ORDER BY log_time DESC,id_comment DESC LIMIT 1',array('id'=>(int)$member_id,'type'=>'warning','zero'=>0));
    $expiry=$event ? (int)$event['log_time']+3600*$hours : 0;
    return $known[$member_id] = $expiry>time() ? $expiry : 0;
}

function BSMT_warning_block(&$errors) {
    global $user_info, $txt;
    if (empty($user_info['id']) || $user_info['is_admin']) return;
    if (!empty($_REQUEST['msg']) || isset($_POST['save_draft']) || isset($_POST['preview']) || isset($_REQUEST['preview'])) return;
    $expiry=BSMT_restricted_until((int)$user_info['id']);
    if ($expiry) {
        $errors[]='bsmt_temporarily_restricted';
        $txt['error_bsmt_temporarily_restricted']=sprintf(BSMT_text('bsmt_ui_2b0f9118626f'),timeformat($expiry));
    }
}
/** Other modifications that call SMF's createPost() are checked here too. */
function BSMT_create_post_guard(&$msg, &$topic, &$poster, &$columns, &$values) {
    global $user_info, $modSettings;
    if (empty($modSettings['bsmt_warning_ban_enabled'])) return;
    $id=isset($poster['id'])?(int)$poster['id']:0;
    if (!$id || (!empty($user_info['is_admin']) && (int)$user_info['id']===$id)) return;
    if (BSMT_restricted_until($id)) throw new \RuntimeException(BSMT_text('bsmt_ui_568d4bbabb90'));
}
/** Produce a line-level highlighted diff; strings are HTML-escaped at output. */
function BSMT_editor_body($body) {
    global $sourcedir;
    require_once($sourcedir.'/Subs-Post.php');
    return un_htmlspecialchars(un_preparsecode((string)$body));
}
/** $before and $after are editor text from BSMT_editor_body(). */
function BSMT_diff_html($before, $after) {
    $a = preg_split('~\r\n|\r|\n~', (string)$before);
    $b = preg_split('~\r\n|\r|\n~', (string)$after);
    $n = count($a); $m = count($b);
    if ($n * $m > 30000) return '<p>'.BSMT_e(BSMT_text('bsmt_ui_542b88a421a5')).'</p>';
    $dp = array_fill(0, $n+1, array_fill(0, $m+1, 0));
    for ($i=$n-1;$i>=0;$i--) for ($j=$m-1;$j>=0;$j--)
        $dp[$i][$j] = ($a[$i] === $b[$j]) ? 1+$dp[$i+1][$j+1] : max($dp[$i+1][$j],$dp[$i][$j+1]);
    $i=0; $j=0; $out='<pre style="white-space:pre-wrap;overflow-wrap:anywhere">';
    while ($i<$n || $j<$m) {
        if ($i<$n && $j<$m && $a[$i]===$b[$j]) { $out .= '  '.BSMT_e($a[$i])."\n"; $i++;$j++; }
        elseif ($i<$n && ($j===$m || $dp[$i+1][$j] >= $dp[$i][$j+1])) {
            $out .= '<del style="background:#fee2e2;color:#7f1d1d;text-decoration:none">- '.BSMT_e($a[$i])."</del>\n"; $i++;
        } else { $out .= '<ins style="background:#dcfce7;color:#14532d;text-decoration:none">+ '.BSMT_e($b[$j])."</ins>\n"; $j++; }
    }
    return $out.'</pre>';
}
function BSMT_dispatch() {
    global $context, $user_info, $smcFunc, $scripturl, $modSettings, $board, $topic, $sourcedir, $txt;
    if ($user_info['is_guest']) is_not_guest();
    loadLanguage('BoredSkullModerationToolkit');
    loadTemplate('BoredSkullModerationToolkit');
    $context['page_title'] = BSMT_text('bsmt_title');
    $context['sub_template'] = 'bsmt_main';
    $context['robot_no_index'] = true;
    $sa = isset($_REQUEST['sa']) ? $_REQUEST['sa'] : 'dashboard';
    // Preserve the original public history links, but route moderators through SMF.
    if (isset($_REQUEST['action']) && $_REQUEST['action'] === 'bsmt' && $sa !== 'history' && $sa !== 'restore') {
        if (!BSMT_can_moderate()) fatal_lang_error('no_access', false);
        redirectexit('action=moderate;area=bsmt');
    }
    if ($sa === 'history' || $sa === 'restore') {
        $post = BSMT_post(isset($_REQUEST['msg']) ? (int)$_REQUEST['msg'] : 0);
        if (!BSMT_can_history($post)) fatal_lang_error('no_access', false);
        if (BSMT_wiki_active((int)$post['id_msg'])) redirectexit('action=bswiki;topic='.(int)$post['id_topic'].'.0;msg='.(int)$post['id_msg'].';sa=history');
        BSMT_reconcile_revisions($post);
        $context['bsmt_post'] = $post;
        if ($sa === 'restore') {
            if (!BSMT_can_restore_post($post)) fatal_lang_error('no_access',false);
            checkSession('post');
            $revision = BSMT_query_one('SELECT * FROM {db_prefix}bsmt_revisions WHERE id_revision = {int:id} AND id_msg = {int:msg} AND confirmed={int:yes} AND created_at >= {int:cutoff}', array('id'=>(int)($_POST['rev'] ?? 0),'msg'=>(int)$post['id_msg'],'yes'=>1,'cutoff'=>BSMT_cutoff()));
            if (!$revision) fatal_lang_error('no_access', false);
            require_once($sourcedir . '/Subs-Post.php');
            $msg = array('id'=>(int)$post['id_msg'],'body'=>$revision['body'],'subject'=>$revision['subject'],'modify_time'=>time(),'modify_name'=>$user_info['name'],'modify_reason'=>BSMT_e(sprintf(BSMT_text('bsmt_restored_revision'),(int)$revision['id_revision'])),'approved'=>(int)$post['approved']);
            $top = array('id'=>(int)$post['id_topic'],'board'=>(int)$post['id_board'],'sticky_mode'=>null,'lock_mode'=>null,'poll'=>null);
            $poster = array('id'=>(int)$post['id_member']);
            if (!modifyPost($msg,$top,$poster)) fatal_error(BSMT_text('bsmt_ui_57e821fab65c'), false);
            BSMT_audit('restore',(int)$post['id_msg'],'Revision #'.$revision['id_revision']);
            redirectexit('topic='.$post['id_topic'].'.msg'.$post['id_msg'].'#msg'.$post['id_msg']);
        }
        $context['bsmt_can_restore'] = BSMT_can_restore_post($post);
        $context['bsmt_revisions'] = BSMT_query_list('SELECT id_revision, id_editor, subject, body, created_at, summary FROM {db_prefix}bsmt_revisions WHERE id_msg = {int:msg} AND confirmed={int:yes} AND created_at >= {int:cutoff} ORDER BY id_revision DESC LIMIT 100', array('msg'=>(int)$post['id_msg'],'yes'=>1,'cutoff'=>BSMT_cutoff()));
        return;
    }
    if (!BSMT_moderation_access()) fatal_lang_error('no_access',false);
    if ($sa === 'send_reply') {
        if (!BSMT_is_admin() && !allowedTo('moderate_forum')) fatal_lang_error('no_access',false);
        checkSession('post');
        $id = (int)(isset($_POST['template']) ? $_POST['template'] : 0);
        $recipient = BSMT_resolve_member_name(isset($_POST['member_name']) ? $_POST['member_name'] : '');
        $member = (int) $recipient['id_member'];
        $template = BSMT_query_one('SELECT * FROM {db_prefix}bsmt_templates WHERE id_template = {int:id} AND active = {int:yes}', array('id'=>$id,'yes'=>1));
        if (!$template || $member <= 0) fatal_lang_error('no_access', false);
        require_once($sourcedir.'/Subs-Post.php');
        $body=BSMT_e($template['body']);
        preparsecode($body);
        $result = sendpm(array('to'=>array($member),'bcc'=>array()), BSMT_e($template['title']), $body);
        if (!empty($result['failed'])) fatal_error(BSMT_text('bsmt_ui_b0c58e91b96a'), false);
        BSMT_audit('canned_reply',$member,'Template #'.$id);
        redirectexit('action=moderate;area=bsmt');
    }
    if ($sa === 'assign') {
        checkSession('post');
        $report = BSMT_report((int)($_POST['report'] ?? 0));
        if (!BSMT_can_report($report)) fatal_lang_error('no_access',false);
        $assignee_name = trim((string) (isset($_POST['assignee_name']) ? $_POST['assignee_name'] : ''));
        $assignee = $assignee_name === '' ? 0 : (int) BSMT_resolve_member_name($assignee_name)['id_member'];
        if ($assignee && !BSMT_can_assign_member($assignee,(int)$report['id_board'])) fatal_error(BSMT_text('bsmt_ui_96a7e7dfa7f2'), false);
        $smcFunc['db_insert']('replace','{db_prefix}bsmt_assignments',array('id_report'=>'int','id_assignee'=>'int','updated_by'=>'int','updated_at'=>'int'),array((int)$report['id_report'],$assignee,(int)$user_info['id'],time()),array('id_report'));
        BSMT_audit('report_assign',(int)$report['id_report'],'Assigned to #'.$assignee);
        redirectexit('action=moderate;area=bsmt');
    }
    if ($sa === 'note') {
        checkSession('post');
        $report = BSMT_report((int)($_POST['report'] ?? 0));
        if (!BSMT_can_report($report)) fatal_lang_error('no_access',false);
        $note = trim((string)($_POST['note'] ?? ''));
        if ($note === '' || BSMT_len($note)>2000) fatal_error(BSMT_text('bsmt_ui_6f22eacacc5a'), false);
        $smcFunc['db_insert']('', '{db_prefix}bsmt_notes', array('id_report'=>'int','id_author'=>'int','note'=>'string-65534','created_at'=>'int'), array((int)$report['id_report'],(int)$user_info['id'],$note,time()),array('id_note'));
        BSMT_audit('report_note',(int)$report['id_report'],'Internal note added');
        redirectexit('action=moderate;area=bsmt');
    }
    $where=BSMT_board_query();
    $context['bsmt_ai_available'] = BSMT_ai_available();
    $context['bsmt_reports'] = BSMT_query_list('SELECT r.id_report, r.id_board, r.id_topic, r.id_msg, r.subject, r.num_reports, r.time_updated, COALESCE(a.id_assignee,0) AS id_assignee, am.real_name AS assignee_name, am.member_name AS assignee_login FROM {db_prefix}log_reported AS r LEFT JOIN {db_prefix}bsmt_assignments AS a ON (a.id_report=r.id_report) LEFT JOIN {db_prefix}members AS am ON (am.id_member=a.id_assignee) WHERE r.closed={int:no} AND r.ignore_all={int:no} AND r.id_board != {int:no} AND ('.preg_replace('~\bid_board\b~','r.id_board',$where).') ORDER BY r.time_updated DESC LIMIT 60',array('no'=>0));
    $context['bsmt_templates'] = BSMT_query_list('SELECT id_template, title FROM {db_prefix}bsmt_templates WHERE active={int:yes} ORDER BY title LIMIT 50',array('yes'=>1));
    $context['bsmt_log'] = BSMT_is_admin() || allowedTo('moderate_forum') ? BSMT_query_list('SELECT * FROM {db_prefix}bsmt_log ORDER BY id_log DESC LIMIT 60') : array();
    $context['bsmt_notes'] = BSMT_query_list('SELECT n.* FROM {db_prefix}bsmt_notes AS n INNER JOIN {db_prefix}log_reported AS r ON (r.id_report=n.id_report) WHERE r.id_board != {int:no} AND ('.preg_replace('~\bid_board\b~','r.id_board',$where).') ORDER BY n.id_note DESC LIMIT 60',array('no'=>0));
}
function BSMT_admin() {
    global $context, $smcFunc, $scripturl, $modSettings, $txt;
    isAllowedTo('admin_forum');
    loadLanguage('BoredSkullModerationToolkit');
    loadTemplate('BoredSkullModerationToolkit');
    $context['sub_template']='bsmt_admin';
    $context['page_title']=BSMT_text('bsmt_title');
    if (isset($_POST['save_settings'])) {
        checkSession('post');
        updateSettings(array('bsmt_history'=>!empty($_POST['history'])?1:0,'bsmt_history_days'=>max(1,min(3650,(int)($_POST['history_days'] ?? 90))),'bsmt_history_visibility'=>in_array(isset($_POST['visibility'])?($_POST['visibility'] ?? 'moderators'):'moderators',array('moderators','author','everyone'),true)?($_POST['visibility'] ?? 'moderators'):'moderators','bsmt_warning_ban_enabled'=>!empty($_POST['warning_ban'])?1:0,'bsmt_warning_threshold'=>max(1,min(100,(int)($_POST['threshold'] ?? 60))),'bsmt_warning_hours'=>max(1,min(720,(int)($_POST['hours'] ?? 24)))));
        redirectexit('action=admin;area=modsettings;sa=bsmt');
    }
    if (isset($_POST['purge_history'])) {
        checkSession('post');
        $smcFunc['db_query']('','DELETE FROM {db_prefix}bsmt_revisions',array());
        redirectexit('action=admin;area=modsettings;sa=bsmt');
    }
    if (isset($_POST['add_template'])) {
        checkSession('post');
        $title=trim((string)($_POST['title'] ?? '')); $body=trim((string)($_POST['body'] ?? ''));
        if ($title==='' || BSMT_len($title)>100 || $body==='' || BSMT_len($body)>5000) fatal_error(BSMT_text('bsmt_ui_35073140c3a3'), false);
        $smcFunc['db_insert']('','{db_prefix}bsmt_templates',array('title'=>'string-255','body'=>'string-65534','active'=>'int'),array($title,$body,1),array('id_template'));
        redirectexit('action=admin;area=modsettings;sa=bsmt');
    }
    if (isset($_POST['edit_template'])) {
        checkSession('post');
        $id = (int)(isset($_POST['template_id']) ? $_POST['template_id'] : 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        if ($id < 1 || $title === '' || BSMT_len($title) > 100 || $body === '' || BSMT_len($body) > 5000)
            fatal_error(BSMT_text('bsmt_ui_e6b611214488'), false);
        $smcFunc['db_query']('', 'UPDATE {db_prefix}bsmt_templates SET title={string:title}, body={string:body} WHERE id_template={int:id} AND active={int:active}', array('title'=>$title,'body'=>$body,'id'=>$id,'active'=>1));
        redirectexit('action=admin;area=modsettings;sa=bsmt');
    }
    if (isset($_POST['delete_template'])) {
        checkSession('post');
        $smcFunc['db_query']('', 'UPDATE {db_prefix}bsmt_templates SET active={int:no} WHERE id_template={int:id}',array('no'=>0,'id'=>(int)$_POST['delete_template']));
        redirectexit('action=admin;area=modsettings;sa=bsmt');
    }
    $context['bsmt_templates']=BSMT_query_list('SELECT * FROM {db_prefix}bsmt_templates WHERE active={int:yes} ORDER BY id_template DESC LIMIT 100',array('yes'=>1));
}

function BSMT_credits() {
    global $context,$txt;
    loadLanguage('BoredSkullModerationToolkit');
    $context['credits_modifications'][]=sprintf($txt['bsmt_credits'],'1.2.0');
}

function BSMT_text($key) {
    global $txt;
    if (!isset($txt[$key])) loadLanguage('BoredSkullModerationToolkit');
    return $txt[$key] ?? $key;
}
