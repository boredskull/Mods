<?php
if (!defined('SMF')) die('No direct access');
global $smcFunc;
// Recount only affected members; other mods' alerts are preserved.
$q = $smcFunc['db_query']('', 'SELECT DISTINCT id_member FROM {db_prefix}user_alerts WHERE content_type={string:type}',array('type'=>'bst'));
$members = array();
while ($row=$smcFunc['db_fetch_row']($q)) $members[]=(int)$row[0];
$smcFunc['db_free_result']($q);
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts WHERE content_type={string:type}',array('type'=>'bst'));
foreach ($members as $id) {
    $q=$smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}user_alerts WHERE id_member={int:id} AND is_read=0',array('id'=>$id));
    $count=$smcFunc['db_fetch_row']($q);
    $smcFunc['db_free_result']($q);
    updateMemberData($id,array('alerts'=>(int)$count[0]));
}
