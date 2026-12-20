<?php
/** Skull Portal 1.2.0 installer. Executed by the SMF package manager. Existing blocks and settings are kept. */
if (!defined('SMF')) die('No direct access');
global $smcFunc, $modSettings;
db_extend('packages');

$smcFunc['db_create_table']('{db_prefix}skullportal_blocks', array(
    array('name' => 'id_block', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'auto' => true),
    array('name' => 'title', 'type' => 'varchar', 'size' => 150, 'default' => '', 'not_null' => true),
    array('name' => 'block_type', 'type' => 'varchar', 'size' => 60, 'default' => 'bbc', 'not_null' => true),
    array('name' => 'content', 'type' => 'mediumtext', 'not_null' => true),
    array('name' => 'position', 'type' => 'varchar', 'size' => 12, 'default' => 'centre', 'not_null' => true),
    array('name' => 'display_on', 'type' => 'varchar', 'size' => 12, 'default' => 'both', 'not_null' => true),
    array('name' => 'sort_order', 'type' => 'int', 'default' => 0, 'not_null' => true),
    array('name' => 'visibility', 'type' => 'varchar', 'size' => 12, 'default' => 'everyone', 'not_null' => true),
    array('name' => 'enabled', 'type' => 'tinyint', 'size' => 4, 'default' => 1, 'not_null' => true),
    array('name' => 'show_title', 'type' => 'tinyint', 'size' => 4, 'default' => 1, 'not_null' => true),
    array('name' => 'style_settings', 'type' => 'text', 'not_null' => false),
    array('name' => 'forum_position', 'type' => 'varchar', 'size' => 12, 'not_null' => false),
    array('name' => 'forum_sort_order', 'type' => 'int', 'not_null' => false),
), array(
    array('type' => 'primary', 'columns' => array('id_block')),
    array('name' => 'position_order', 'type' => 'index', 'columns' => array('position', 'sort_order')),
), array(), 'ignore');

// Columns added after 1.0.0. They're left alone where they exist.
foreach (array(
    array('name' => 'display_on', 'type' => 'varchar', 'size' => 12, 'default' => 'both', 'not_null' => true),
    array('name' => 'style_settings', 'type' => 'text', 'not_null' => false),
    array('name' => 'forum_position', 'type' => 'varchar', 'size' => 12, 'not_null' => false),
    array('name' => 'forum_sort_order', 'type' => 'int', 'not_null' => false),
) as $column)
    $smcFunc['db_add_column']('{db_prefix}skullportal_blocks', $column, array(), 'ignore');
$smcFunc['db_query']('', 'UPDATE {db_prefix}skullportal_blocks SET forum_position = position WHERE forum_position IS NULL', array());
$smcFunc['db_query']('', 'UPDATE {db_prefix}skullportal_blocks SET forum_sort_order = sort_order WHERE forum_sort_order IS NULL', array());

// Never overwrite homepage or enabled settings during an upgrade.
$new = array();
if (!isset($modSettings['skullportal_enabled'])) $new['skullportal_enabled'] = '1';
if (!isset($modSettings['skullportal_homepage'])) $new['skullportal_homepage'] = '0';
// The forum's pages only look for blocks when there are some.
$request = $smcFunc['db_query']('', 'SELECT COUNT(*) AS total FROM {db_prefix}skullportal_blocks WHERE enabled = {int:yes} AND display_on != {string:portal} AND forum_position != {string:disabled}',
    array('yes' => 1, 'portal' => 'portal', 'disabled' => 'disabled'));
$row = $smcFunc['db_fetch_assoc']($request);
$smcFunc['db_free_result']($request);
$new['skullportal_forum_blocks'] = $row['total'] > 0 ? (int) $row['total'] : 'no';
updateSettings($new);
