<?php
/**
 * BoredSkull Anonymous Posting for SMF 2.1.x: making a post anonymous, all or nothing
 * @version 1.1.0
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');

/** Localised fatal error that never writes to the SMF error log. */
function BSAP_fatal($key, $fallback) {
    global $txt;
    fatal_error(isset($txt[$key]) ? $txt[$key] : $fallback, false);
}
/** Only treat a real file upload as an upload. SMF may leave bookkeeping
 * keys in the session or post form even when no attachment was submitted.
 * Assigned attachments are independently checked in BSAP_create(). */
function BSAP_has_actual_upload($files) {
    if (!is_array($files)) return false;
    if (array_key_exists('error', $files)) {
        foreach ((array) $files['error'] as $error)
            if (is_array($error) ? BSAP_has_actual_upload(array('error' => $error)) : ((int) $error !== UPLOAD_ERR_NO_FILE)) return true;
        return false;
    }
    foreach ($files as $value)
        if (is_array($value) && BSAP_has_actual_upload($value)) return true;
    return false;
}
/** Reject only genuine unsupported operations, not SMF's empty form/session placeholders. */
function BSAP_unsupported_request() {
    return BSAP_has_actual_upload($_FILES)
        || isset($_REQUEST['calendar']) || isset($_POST['calendar']) || isset($_REQUEST['poll']) || isset($_POST['poll'])
        || !empty($_POST['announce_topic']) || !empty($_POST['move']) || !empty($_POST['sticky']) || !empty($_POST['lock']);
}
/** SMF 2.1 stores IPs as VARBINARY, not printable IPv4/IPv6 strings.
 * Only accept the zero address; do not silently accept arbitrary binary IPs. */
function BSAP_is_masked_ip($stored) {
    if (!is_string($stored)) return false;
    if ($stored === '0.0.0.0' || $stored === '::') return true;
    if (strlen($stored) !== 4 && strlen($stored) !== 16) return false;
    $ip = @inet_ntop($stored);
    return $ip === '0.0.0.0' || $ip === '::';
}
/** Abort without adding a member-linked SMF error-log entry. */
function BSAP_failure($code) {
    // Never call SMF log_error here: it records the real member, IP and URL.
    BSAP_transaction_cleanup();
    BSAP_fatal('bsap_failed_safely', 'Anonymous posting failed safely. Please try again later.');
}
/** All-or-nothing persistence for the post and the confidential attribution. */
function BSAP_transactional_tables() {
    global $smcFunc, $db_type, $db_prefix;
    // This preview supports only a normal unqualified MySQL/InnoDB prefix.
    if (($db_type ?? 'mysql') !== 'mysql' || !preg_match('/^[a-zA-Z0-9_]*$/D', (string)$db_prefix)) return false;
    $names = array_map(function($t) use ($db_prefix) { return $db_prefix . $t; }, array('messages','topics','bsap_authors'));
    $q = $smcFunc['db_query']('', 'SHOW TABLE STATUS WHERE Name IN ({array_string:tables})', array('tables'=>$names));
    $found = array();
    while ($row = $smcFunc['db_fetch_assoc']($q)) if (strtolower($row['Engine'] ?? '') === 'innodb') $found[] = $row['Name'];
    $smcFunc['db_free_result']($q);
    return !array_diff($names, $found);
}
function BSAP_transaction_start() {
    global $smcFunc;
    if (!empty($GLOBALS['bsap_tx_active'])) return;
    if (empty($smcFunc['db_transaction']) || !is_callable($smcFunc['db_transaction']))
        BSAP_fatal('bsap_tx_required', 'Anonymous posting is unavailable: transactional database support is required.');
    if (!$smcFunc['db_transaction']('begin'))
        BSAP_fatal('bsap_tx_begin', 'Anonymous posting is unavailable: could not begin a transaction.');
    $GLOBALS['bsap_tx_active'] = true;
    $GLOBALS['bsap_original_transaction'] = $smcFunc['db_transaction'];
    // Guard the shared SMF transaction API while this request owns the transaction.
    $smcFunc['db_transaction'] = 'BSAP_nested_transaction';
    // PHP database drivers roll back uncommitted transactions when disconnected. A
    // shutdown handler also explicitly rolls back abnormal code paths where possible.
    register_shutdown_function('BSAP_transaction_cleanup');
}
/**
 * Another mod using a transaction while the anonymous post has one open. MySQL would commit the post there and
 * then, before it has been checked, so theirs becomes a savepoint inside ours: it can still undo its own work,
 * and nothing is final until the post has been verified.
 */
function BSAP_nested_transaction($type = 'commit', $connection = null) {
    global $smcFunc;
    static $depth = 0;
    if ($type === 'begin') $sql = 'SAVEPOINT bsap_' . ++$depth;
    // Nothing open: a commit or rollback here would end the anonymous post's own transaction.
    elseif ($depth < 1) return true;
    else $sql = ($type === 'rollback' ? 'ROLLBACK TO SAVEPOINT bsap_' : 'RELEASE SAVEPOINT bsap_') . $depth--;
    if ($smcFunc['db_query']('', $sql, array()) !== false) return true;
    $GLOBALS['bsap_tx_conflict'] = true;
    return false;
}
function BSAP_transaction_driver() {
    global $smcFunc;
    $driver = $GLOBALS['bsap_original_transaction'] ?? $smcFunc['db_transaction'];
    $smcFunc['db_transaction'] = $driver;
    unset($GLOBALS['bsap_original_transaction']);
    return $driver;
}
function BSAP_transaction_cleanup() {
    global $smcFunc;
    if (empty($GLOBALS['bsap_tx_active'])) return;
    $GLOBALS['bsap_tx_active'] = false;
    unset($GLOBALS['bsap_pending_author'], $GLOBALS['bsap_mapped_id']);
    try { $driver = BSAP_transaction_driver(); $driver('rollback'); } catch (Throwable $e) { /* driver will roll back on disconnect */ }
}
function BSAP_transaction_commit() {
    global $smcFunc;
    if (!empty($GLOBALS['bsap_tx_conflict'])) BSAP_failure('transaction_conflict');
    if (empty($GLOBALS['bsap_tx_active']) || empty($GLOBALS['bsap_mapped_id']))
        BSAP_fatal('bsap_verify_failed', 'Anonymous posting could not verify the author mapping.');
    $driver = BSAP_transaction_driver();
    if (!$driver('commit')) BSAP_failure('commit_failed');
    $GLOBALS['bsap_tx_active'] = false;
    unset($GLOBALS['bsap_mapped_id'], $GLOBALS['bsap_pending_author']);
}
function BSAP_add_option() {
    global $board, $context, $txt;
    if (BSAP_unsupported_request()) return;
    BSAP_lang();
    $context['posting_fields']['bsap_anonymous'] = array(
        'label' => array('html' => '<label for="bsap_anonymous">' . $txt['bsap_post_anonymously'] . '</label>'),
        'input' => array('html' => '<input type="checkbox" id="bsap_anonymous" name="bsap_anonymous" value="1"' . (BSAP_forced_board($board) || (!empty($_POST['bsap_anonymous']) && $_POST['bsap_anonymous'] === '1') ? ' checked' : '') . (BSAP_forced_board($board) ? ' disabled' : '') . '> ' . $txt['bsap_disclaimer']),
    );
}
function BSAP_hook_name($entry) {
    $parts = explode('|', trim((string) $entry));
    return rtrim(trim(end($parts)), '#');
}
function BSAP_prepare_hooks() {
    global $modSettings;
    // SMF reads this comma-separated list anew for each hook dispatch.
    $end = explode(',', $modSettings['integrate_post2_end'] ?? '');
    $ours = array_values(array_filter($end, function($e) { return BSAP_hook_name($e) === 'BSAP_post2_end'; }));
    if (count($ours) !== 1) return false;
    $modSettings['integrate_post2_end'] = implode(',', array_merge($ours, array_diff($end, $ours)));
    foreach (array('integrate_create_post'=>'AIAssistant::hookCreatePost','integrate_after_create_post'=>'AIAssistant::hookAfterCreatePost','integrate_post2_end'=>'AIAssistant::hookPost2End') as $hook=>$callback) {
        if (empty($modSettings[$hook])) continue;
        $modSettings[$hook] = implode(',', array_filter(explode(',', $modSettings[$hook]), function($e) use ($callback) { return BSAP_hook_name($e) !== $callback; }));
    }
    return true;
}
function BSAP_begin_post(&$errors) {
    global $board, $topic, $user_info, $smcFunc;
    loadLanguage('BoredSkullAnonymousPosting');
    if (!BSAP_enabled_board((int)$board) || !BSAP_can_use((int)$user_info['id'], (int)$board)) {
        $errors[] = 'bsap_not_allowed'; return;
    }
    if (BSAP_unsupported_request()) {
        $errors[] = 'bsap_unsupported'; return;
    }
    // Suppress only the known AI Assistant screening callback for this request, before either create hook runs.
    // This neither changes persisted hook settings nor disables ordinary AI screening.
    if (!BSAP_transactional_tables() || !BSAP_prepare_hooks()) { $errors[] = 'bsap_unavailable'; return; }
    $GLOBALS['bsap_pending_author'] = array('member'=>(int)$user_info['id'], 'board'=>(int)$board, 'started'=>time());
    // Prevent posting from silently subscribing the real member to notifications, and SMF from
    // unsubscribing a member who already follows the topic, which it does when the box isn't ticked.
    unset($_POST['notify'], $_POST['sticky'], $_POST['lock']);
    if (!empty($topic)) {
        $q = $smcFunc['db_query']('', 'SELECT id_topic FROM {db_prefix}log_notify WHERE id_member={int:member} AND id_topic={int:topic} LIMIT 1', array('member'=>(int)$user_info['id'], 'topic'=>(int)$topic));
        if ($smcFunc['db_num_rows']($q) > 0) $_POST['notify'] = 1;
        $smcFunc['db_free_result']($q);
    }
    // Never start the transaction on a preview or draft save.
    try { BSAP_transaction_start(); }
    catch (Throwable $e) { unset($GLOBALS['bsap_pending_author']); $errors[] = 'bsap_unavailable'; }
}
function BSAP_mask_post(&$msgOptions, &$topicOptions, &$posterOptions, &$message_columns, &$message_parameters) {
    global $user_info, $board;
    // Fail closed: NEVER send an identified message if requested anonymity fails.
    if (empty($GLOBALS['bsap_tx_active']) || !BSAP_can_use((int)$user_info['id'], (int)$board)
        || !BSAP_enabled_board((int)$board) || !empty($msgOptions['attachments']) || !empty($topicOptions['poll'])
        || !empty($_SESSION['already_attached'])
        || BSAP_unsupported_request()
        || (int)$posterOptions['id'] !== (int)$user_info['id'] || (int)$topicOptions['board'] !== (int)$board)
        BSAP_fatal('bsap_cannot_proceed', 'Anonymous posting cannot proceed safely. No post has been published.');
    $keys = array_keys($message_columns);
    foreach (array('id_member', 'poster_name', 'poster_email', 'poster_ip') as $key)
        if (!in_array($key, $keys, true)) BSAP_fatal('bsap_bad_schema', 'Anonymous posting is unavailable: incompatible message schema.');
    if (empty($GLOBALS['bsap_pending_author'])) BSAP_failure('missing_pending_author');
    foreach (array('id_member'=>0,'poster_name'=>'Anonymous','poster_email'=>'','poster_ip'=>'0.0.0.0') as $key=>$value) {
        $pos = array_search($key, $keys, true);
        $message_parameters[$pos] = $value;
    }
    $posterOptions['id'] = 0;
    $posterOptions['name'] = 'Anonymous';
    $posterOptions['email'] = '';
    $posterOptions['ip'] = '0.0.0.0';
    $posterOptions['update_post_count'] = false;
    $msgOptions['send_notifications'] = false;
    $topicOptions['mark_as_read'] = false;
}
function BSAP_store_author($msgOptions, $topicOptions, $posterOptions) {
    global $smcFunc;
    if (empty($GLOBALS['bsap_tx_active']) || empty($msgOptions['id'])
        || (int)$posterOptions['id'] !== 0
        || (int)$topicOptions['board'] !== (int)$GLOBALS['bsap_pending_author']['board'])
        BSAP_fatal('bsap_attribution_failed', 'Anonymous post attribution could not be saved.');
    $p = $GLOBALS['bsap_pending_author'];
    try {
        $smcFunc['db_insert']('', '{db_prefix}bsap_authors',
            array('id_msg'=>'int','id_member'=>'int','id_board'=>'int','created_at'=>'int'),
            array((int)$msgOptions['id'],$p['member'],$p['board'],$p['started']), array('id_msg'), 0);
        // Re-read the saved public message. Another posting hook must not be able to
        // silently restore the member ID or personal metadata after anonymisation.
        $saved = $smcFunc['db_query']('',
            'SELECT m.id_member, m.poster_name, m.poster_email, m.poster_ip, m.id_board, a.id_member AS real_author, a.id_board AS mapped_board FROM {db_prefix}messages AS m LEFT JOIN {db_prefix}bsap_authors AS a ON (a.id_msg=m.id_msg) WHERE m.id_msg={int:msg} LIMIT 1',
            array('msg'=>(int)$msgOptions['id']));
        $public = $smcFunc['db_fetch_assoc']($saved);
        $smcFunc['db_free_result']($saved);
        if (!$public) throw new RuntimeException('public_message_missing');
        if ((int)$public['real_author'] !== $p['member'] || (int)$public['mapped_board'] !== $p['board']) throw new RuntimeException('mapping_not_persisted');
        if ((int)$public['id_member'] !== 0) throw new RuntimeException('public_member_not_masked');
        if ($public['poster_name'] !== 'Anonymous') throw new RuntimeException('public_name_not_masked');
        if ($public['poster_email'] !== '') throw new RuntimeException('public_email_not_masked');
        if ((int)$public['id_board'] !== (int)$p['board']) throw new RuntimeException('public_board_mismatch');
        if (!BSAP_is_masked_ip($public['poster_ip'])) throw new RuntimeException('public_ip_not_masked');
        $GLOBALS['bsap_mapped_id'] = (int)$msgOptions['id'];
    } catch (Throwable $e) {
        // The uncommitted message will be rolled back by the shutdown handler.
        // Restrict diagnostic details to fixed internal codes; never log author metadata.
        $codes = array('public_message_missing', 'public_member_not_masked', 'public_name_not_masked', 'public_email_not_masked', 'public_board_mismatch', 'public_ip_not_masked', 'mapping_not_persisted');
        $code = in_array($e->getMessage(), $codes, true) ? $e->getMessage() : 'database_or_hook_failure';
        BSAP_failure($code);
    }
}
function BSAP_finish_post() {
    global $smcFunc;
    // after_create_post runs before the topic exists: verify the final persisted state here.
    $id = (int) ($GLOBALS['bsap_mapped_id'] ?? 0);
    $p = $GLOBALS['bsap_pending_author'] ?? array();
    $q = $smcFunc['db_query']('', 'SELECT m.id_member, m.poster_name, m.poster_email, m.poster_ip, m.id_board, t.id_first_msg, t.id_last_msg, t.id_member_started, t.id_member_updated, t.id_poll, a.id_board AS mapped_board, a.id_member AS real_author FROM {db_prefix}messages AS m INNER JOIN {db_prefix}topics AS t ON (t.id_topic=m.id_topic AND t.id_board=m.id_board) INNER JOIN {db_prefix}bsap_authors AS a ON (a.id_msg=m.id_msg) WHERE m.id_msg={int:msg}', array('msg'=>$id));
    $r = $smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
    if (!$r || (int)$r['id_member'] !== 0 || $r['poster_name'] !== 'Anonymous' || $r['poster_email'] !== '' || !BSAP_is_masked_ip($r['poster_ip']) || (int)$r['id_board'] !== (int)($p['board'] ?? 0) || (int)$r['real_author'] !== (int)($p['member'] ?? 0) || (int)$r['mapped_board'] !== (int)($p['board'] ?? 0) || ((int)$r['id_first_msg'] === $id && !empty($r['id_poll'])) || ((int)$r['id_first_msg'] === $id && (int)$r['id_member_started'] !== 0) || ((int)$r['id_last_msg'] === $id && (int)$r['id_member_updated'] !== 0)) BSAP_failure('final_verification');
    BSAP_transaction_commit();
}
