<?php
/**
 * BoredSkull Anonymous Posting for SMF 2.1.x: clearing the private records of posts that have gone
 * @version 1.1.0
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');

function BSAP_purge_ids($ids) {
    global $smcFunc;
    if (!$ids) return;
    foreach (array('bsap_authors','bsap_reveals') as $table)
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $table . ' WHERE id_msg IN ({array_int:ids})', array('ids'=>array_map('intval',$ids)));
}
function BSAP_remove_message($msg, $row, $recycle) {
    if (!$recycle) BSAP_purge_ids(array((int)$msg));
}
/** Note the anonymous posts in topics about to be removed. SMF calls this before it decides whether they are recycled. */
function BSAP_remove_topics_before($topics, $recycle_board = 0) {
    global $smcFunc;
    $topics = array_filter(array_map('intval', (array) $topics));
    if (!$topics) return;
    $r = $smcFunc['db_query']('', 'SELECT m.id_msg FROM {db_prefix}messages AS m INNER JOIN {db_prefix}bsap_authors AS a ON (a.id_msg = m.id_msg) WHERE m.id_topic IN ({array_int:topics})', array('topics' => $topics));
    while ($row = $smcFunc['db_fetch_assoc']($r)) $GLOBALS['bsap_removing'][(int)$row['id_msg']] = (int)$row['id_msg'];
    $smcFunc['db_free_result']($r);
}
/** The topics are gone. Keep the records of any message that still exists, such as one moved to the recycle board. */
function BSAP_remove_topics($topics) {
    global $smcFunc;
    $ids = $GLOBALS['bsap_removing'] ?? array();
    unset($GLOBALS['bsap_removing']);
    if (!$ids) return;
    $r = $smcFunc['db_query']('', 'SELECT id_msg FROM {db_prefix}messages WHERE id_msg IN ({array_int:ids})', array('ids' => $ids));
    while ($row = $smcFunc['db_fetch_assoc']($r)) unset($ids[(int)$row['id_msg']]);
    $smcFunc['db_free_result']($r);
    BSAP_purge_ids(array_values($ids));
}
function BSAP_prune() {
    global $smcFunc;
    // No dependence on the removeTopics hook's recycle implementation: only missing messages qualify.
    foreach (array('bsap_authors','bsap_reveals') as $table) {
        $r = $smcFunc['db_query']('', 'SELECT DISTINCT a.id_msg FROM {db_prefix}' . $table . ' AS a LEFT JOIN {db_prefix}messages AS m ON (m.id_msg=a.id_msg) WHERE m.id_msg IS NULL LIMIT 1000', array());
        $ids = array(); while ($row=$smcFunc['db_fetch_assoc']($r)) $ids[]=(int)$row['id_msg'];
        $smcFunc['db_free_result']($r); BSAP_purge_ids($ids);
    }
}
