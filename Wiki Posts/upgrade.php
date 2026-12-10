<?php
if (!defined('SMF')) die('No direct access');
global $smcFunc;
// Repair legacy raw HTML edit reasons where the current reason matches a recorded Wiki summary.
// Compare against the original value in the UPDATE to avoid overwriting a concurrent edit.
$request = $smcFunc['db_query']('', '
    SELECT m.id_msg, m.modified_reason, r.edit_summary
    FROM {db_prefix}bswiki_posts AS w
    INNER JOIN {db_prefix}messages AS m ON (m.id_msg = w.id_msg)
    INNER JOIN {db_prefix}bswiki_revisions AS r ON (r.id_msg = w.id_msg AND r.version = w.version)
    WHERE m.modified_reason = r.edit_summary', array());
while ($row = $smcFunc['db_fetch_assoc']($request))
{
    if ($row['modified_reason'] !== $row['edit_summary'] || strpos($row['modified_reason'], '<') === false) continue;
    $safe = $smcFunc['htmlspecialchars']($row['modified_reason'], ENT_QUOTES);
    // Do not truncate a partial HTML entity into the column; the original summary remains in history.
    if (strlen($safe) > 255) $safe = 'Legacy Wiki edit (see revision history)';
    $smcFunc['db_query']('', 'UPDATE {db_prefix}messages SET modified_reason = {string:safe} WHERE id_msg = {int:msg} AND modified_reason = {string:old}',
        array('safe'=>$safe,'msg'=>(int)$row['id_msg'],'old'=>$row['modified_reason']));
}
$smcFunc['db_free_result']($request);
