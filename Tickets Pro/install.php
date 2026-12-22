<?php
if (!defined('SMF')) die('No direct access');

// Everything runs inside a function, because the installer shares its variables with SMF.
(function () {
global $smcFunc, $modSettings;
db_extend('packages');
db_extend('extra');
$is_new = !in_array('bst_tickets', array_map(function ($t) { return preg_replace('~^.*?(bst_tickets)$~', '$1', $t); }, $smcFunc['db_list_tables']()), true);
$number = function ($name, $auto = false) {
    $c = array('name' => $name, 'type' => 'int', 'unsigned' => true);
    if ($auto) $c['auto'] = true;
    else $c['default'] = 0;
    return $c;
};
$string = function ($name, $size) {
    return array('name' => $name, 'type' => 'varchar', 'size' => $size, 'default' => '');
};
$long = function ($name) { return array('name' => $name, 'type' => 'text'); };
$body = array('name' => 'body', 'type' => 'mediumtext');
$schemas = array(
    'bst_departments' => array(array($number('id', true), $string('name', 255), $string('description', 255), $long('staff_groups'), $long('open_groups'), $long('categories'), $long('fields'), $long('canned'), $long('staff_list')) , array()),
    'bst_tickets' => array(array($number('id', true), $number('department'), $number('owner'), $number('opened_by'), $number('assignee'), $number('created'), $number('updated'), $number('first_reply'), $number('closed_at'), $number('revision'), $number('unread'), $string('subject', 255), $string('category', 255), $string('priority', 12), $string('status', 12), $long('details'), $string('request_key', 64)), array(array('unique', 'owner', 'request_key'), array('index','department','status','updated'),array('index','owner','updated'))),
    'bst_posts' => array(array($number('id', true), $number('ticket'), $number('author'), $number('posted'), $number('is_note'), $number('is_ready'), $body), array(array('index','ticket','id'))),
);
foreach ($schemas as $table => $schema) {
    $indexes = array(array('type' => 'primary', 'columns' => array('id')));
    foreach ($schema[1] as $idx) $indexes[] = array('type' => array_shift($idx), 'columns' => $idx);
    $smcFunc['db_create_table']('{db_prefix}' . $table, $schema[0], $indexes, array(), 'ignore');
}
$existing = $smcFunc['db_query']('', 'SELECT id FROM {db_prefix}bst_departments LIMIT 1', array());
$empty = !$smcFunc['db_fetch_row']($existing);
$smcFunc['db_free_result']($existing);
if ($empty) $smcFunc['db_insert']('insert', '{db_prefix}bst_departments',
    array('name'=>'string','description'=>'string','staff_groups'=>'string','open_groups'=>'string','categories'=>'string','fields'=>'string','canned'=>'string','staff_list'=>'string'),
    array('Modification Support', '', '', '', "Installation\nBug report\nFeature request\nOther", "Modification\nSMF version\nMod version", '', ''), array('id'));

// Bring tables from before 1.2.0 up to date. Old messages are converted when they are first read.
if (!$is_new) {
    $add = function ($table, $columns) use ($smcFunc) {
        $have = $smcFunc['db_list_columns']('{db_prefix}' . $table, false);
        $added = array();
        foreach ($columns as $c) if (!in_array($c['name'], $have, true)) { $smcFunc['db_add_column']('{db_prefix}' . $table, $c, array(), 'ignore'); $added[] = $c['name']; }
        // PostgreSQL leaves new columns empty in the rows that are already there.
        foreach ($columns as $c) if (isset($c['default'])) $smcFunc['db_query']('', 'UPDATE {db_prefix}' . $table . ' SET ' . $c['name'] . ' = {' . ($c['type'] === 'int' ? 'int' : 'string') . ':value} WHERE ' . $c['name'] . ' IS NULL', array('value' => $c['default']));
        return $added;
    };
    $add('bst_departments', array($long('canned'), $string('description', 255), $long('open_groups'), $long('staff_list')));
    $added = $add('bst_tickets', array($number('opened_by'), $number('first_reply'), $number('closed_at')));
    $add('bst_posts', array($number('is_ready')));
    // Emoji are stored as codes on MySQL, so these need more room than the limits on the form.
    $smcFunc['db_change_column']('{db_prefix}bst_departments', 'name', $string('name', 255));
    $smcFunc['db_change_column']('{db_prefix}bst_tickets', 'subject', $string('subject', 255));
    $smcFunc['db_change_column']('{db_prefix}bst_tickets', 'category', $string('category', 255));
    $smcFunc['db_change_column']('{db_prefix}bst_posts', 'body', $body);
    $smcFunc['db_add_index']('{db_prefix}bst_tickets', array('type' => 'index', 'name' => 'bst_queue', 'columns' => array('department','status','updated')), array(), 'ignore');
    // Work out first replies and closing times for the overview.
    if (in_array('first_reply', $added, true)) {
        $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_tickets SET first_reply = COALESCE((SELECT MIN(p.posted) FROM {db_prefix}bst_posts AS p WHERE p.ticket = {db_prefix}bst_tickets.id AND p.is_note = 0 AND p.author > 0 AND p.author <> {db_prefix}bst_tickets.owner), 0)', array('db_error_skip' => true));
        $smcFunc['db_query']('', 'UPDATE {db_prefix}bst_tickets SET closed_at = updated WHERE status = {string:closed}', array('closed' => 'closed'));
    }
}

// Default alert preferences (member 0): on-site alerts on, email off.
$smcFunc['db_insert']('ignore', '{db_prefix}user_alerts_prefs',
    array('id_member'=>'int','alert_pref'=>'string','alert_value'=>'int'),
    array(array(0,'bst_staff_reply',1), array(0,'bst_staff_activity',1)),array('id_member','alert_pref'));

$defaults = array('bst_autoclose_days'=>0, 'bst_member_reopen'=>0, 'bst_max_open'=>0);
$updates = array();
foreach ($defaults as $key => $value) if (!isset($modSettings[$key])) $updates[$key] = $value;
if ($updates) updateSettings($updates);

// Which groups staff which department, so that ordinary pages don't have to look it up.
$map = array();
$q = $smcFunc['db_query']('', 'SELECT id, staff_groups FROM {db_prefix}bst_departments ORDER BY id', array());
while ($row = $smcFunc['db_fetch_assoc']($q)) $map[(int)$row['id']] = array_values(array_filter(array_map('intval', explode(',', (string)$row['staff_groups']))));
$smcFunc['db_free_result']($q);
updateSettings(array('bst_staff_map' => json_encode((object)$map)));
})();
