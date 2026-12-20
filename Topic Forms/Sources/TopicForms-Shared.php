<?php
/** BoredSkull Topic Forms 1.2.0 - ISC licence. SMF 2.1.x. Used by both posting and the admin page. */
if (!defined('SMF')) die('No direct access');

function BSTF_cut($value, $limit) {
    if (function_exists('mb_substr')) return mb_substr($value, 0, $limit, 'UTF-8');
    if (function_exists('iconv_substr')) return iconv_substr($value, 0, $limit, 'UTF-8');
    if (preg_match('/^.{0,'.(int)$limit.'}/us', $value, $m)) return $m[0];
    return '';
}
function BSTF_lang() {
    global $txt;
    loadLanguage('TopicForms');
}
/** SMF's database layer stores emoji as &#128293; codes: turn those back into the characters. */
function BSTF_emoji($value) {
    return preg_replace_callback('/&#(\d{5,7});/', function ($m) {
        return $m[1] > 65535 ? html_entity_decode($m[0], ENT_QUOTES, 'UTF-8') : $m[0];
    }, (string) $value);
}
function BSTF_form($board) {
    global $smcFunc;
    static $forms = array();
    if ($board < 1) return null;
    // Submitting a topic asks twice.
    if (array_key_exists($board, $forms)) return $forms[$board];
    $forms[$board] = null;
    $r = $smcFunc['db_query']('', 'SELECT id_board, title, description, fields_json, enabled, form_only, prefix_key FROM {db_prefix}bstf_forms WHERE id_board={int:board} LIMIT 1', array('board' => $board));
    $row = $smcFunc['db_fetch_assoc']($r);
    $smcFunc['db_free_result']($r);
    if (!$row) return null;
    foreach (array('title', 'description', 'fields_json') as $key) $row[$key] = BSTF_emoji($row[$key]);
    $fields = json_decode($row['fields_json'], true);
    $row['fields'] = is_array($fields) ? $fields : array();
    return $forms[$board] = $row;
}
