<?php

/**
 * Skull Gallery for SMF 2.1 - database install / upgrade
 *
 * @package SkullGallery
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings, $boarddir;

db_extend('packages');

$uint = function ($name, $type = 'int', $size = 10, $auto = false) {
	$col = array('name' => $name, 'type' => $type, 'size' => $size, 'unsigned' => true, 'null' => false);
	if ($auto)
		$col['auto'] = true;
	else
		$col['default'] = 0;
	return $col;
};
$str = function ($name, $size = 255, $default = '') {
	return array('name' => $name, 'type' => 'varchar', 'size' => $size, 'null' => false, 'default' => $default);
};
$text = function ($name) {
	return array('name' => $name, 'type' => 'text', 'null' => false);
};

$tables = array(
	'mg_albums' => array(
		array(
			$uint('id_album', 'int', 10, true),
			$uint('id_parent'),
			$uint('id_owner', 'mediumint', 8),
			$uint('id_club'),
			$str('title'),
			$text('description'),
			$uint('privacy', 'tinyint', 3),
			$str('member_groups'),
			$str('password', 64),
			$uint('cover'),
			$uint('sort_order'),
			$uint('num_media'),
			$uint('last_media'),
			$uint('last_time'),
			$uint('id_board', 'smallint', 5),
			$uint('upload_mode', 'tinyint', 3),
			array('name' => 'allow_comments', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'null' => false, 'default' => 1),
			$uint('approve_uploads', 'tinyint', 3),
			$str('sort_media', 10, 'new'),
			$uint('created'),
			$uint('updated'),
		),
		array(
			array('type' => 'primary', 'columns' => array('id_album')),
			array('type' => 'index', 'columns' => array('id_parent')),
			array('type' => 'index', 'columns' => array('id_owner')),
			array('type' => 'index', 'columns' => array('id_club')),
		),
	),
	'mg_media' => array(
		array(
			$uint('id_media', 'int', 10, true),
			$uint('id_album'),
			$uint('id_member', 'mediumint', 8),
			$str('poster_name', 80),
			$str('type', 10, 'image'),
			$str('title'),
			$text('description'),
			$str('alt_text'),
			$str('file', 80),
			$str('ext', 8),
			$str('variant_ext', 5, 'jpg'),
			$str('original_name'),
			$str('mime', 80),
			$uint('filesize'),
			$uint('width'),
			$uint('height'),
			$uint('duration'),
			$uint('has_poster', 'tinyint', 3),
			$uint('animated', 'tinyint', 3),
			$str('embed_provider', 20),
			$str('embed_id', 64),
			$str('sha1', 40),
			$str('phash', 16),
			$text('exif'),
			$uint('taken'),
			$uint('views'),
			$uint('num_comments'),
			$uint('num_favorites'),
			$uint('num_likes'),
			$uint('rating_sum'),
			$uint('rating_count'),
			$uint('rating_avg', 'smallint', 5),
			array('name' => 'approved', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'null' => false, 'default' => 1),
			$uint('nsfw', 'tinyint', 3),
			array('name' => 'allow_download', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'null' => false, 'default' => 1),
			$uint('id_topic'),
			$str('batch', 32),
			$uint('featured'),
			$uint('created'),
			$uint('updated'),
		),
		array(
			array('type' => 'primary', 'columns' => array('id_media')),
			array('type' => 'index', 'columns' => array('id_album', 'approved', 'created')),
			array('type' => 'index', 'columns' => array('id_member', 'created')),
			array('type' => 'index', 'columns' => array('created')),
			array('type' => 'index', 'columns' => array('sha1')),
			array('type' => 'index', 'columns' => array('batch')),
			array('type' => 'index', 'columns' => array('featured')),
		),
	),
	'mg_tags' => array(
		array(
			$uint('id_tag', 'int', 10, true),
			$str('tag', 50),
			$uint('num'),
		),
		array(
			array('type' => 'primary', 'columns' => array('id_tag')),
			array('type' => 'unique', 'columns' => array('tag')),
		),
	),
	'mg_media_tags' => array(
		array($uint('id_media'), $uint('id_tag')),
		array(
			array('type' => 'primary', 'columns' => array('id_media', 'id_tag')),
			array('type' => 'index', 'columns' => array('id_tag')),
		),
	),
	'mg_notes' => array(
		array(
			$uint('id_note', 'int', 10, true),
			$uint('id_media'),
			$uint('id_member', 'mediumint', 8),
			$str('label', 100),
			$uint('x', 'smallint', 5),
			$uint('y', 'smallint', 5),
			$uint('w', 'smallint', 5),
			$uint('h', 'smallint', 5),
			$uint('added_by', 'mediumint', 8),
			$uint('created'),
		),
		array(
			array('type' => 'primary', 'columns' => array('id_note')),
			array('type' => 'index', 'columns' => array('id_media')),
			array('type' => 'index', 'columns' => array('id_member')),
		),
	),
	'mg_comments' => array(
		array(
			$uint('id_comment', 'int', 10, true),
			$uint('id_media'),
			$uint('id_member', 'mediumint', 8),
			$str('poster_name', 80),
			$text('body'),
			array('name' => 'approved', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'null' => false, 'default' => 1),
			$uint('created'),
			$uint('modified'),
			$str('ip', 45),
		),
		array(
			array('type' => 'primary', 'columns' => array('id_comment')),
			array('type' => 'index', 'columns' => array('id_media', 'created')),
			array('type' => 'index', 'columns' => array('id_member')),
		),
	),
	'mg_ratings' => array(
		array($uint('id_media'), $uint('id_member', 'mediumint', 8), $uint('rating', 'tinyint', 3), $uint('created')),
		array(array('type' => 'primary', 'columns' => array('id_media', 'id_member'))),
	),
	'mg_favorites' => array(
		array($uint('id_media'), $uint('id_member', 'mediumint', 8), $uint('created')),
		array(
			array('type' => 'primary', 'columns' => array('id_media', 'id_member')),
			array('type' => 'index', 'columns' => array('id_member', 'created')),
		),
	),
	'mg_collections' => array(
		array(
			$uint('id_collection', 'int', 10, true),
			$uint('id_member', 'mediumint', 8),
			$str('title'),
			$text('description'),
			$uint('privacy', 'tinyint', 3),
			$uint('num_items'),
			$uint('created'),
			$uint('updated'),
		),
		array(
			array('type' => 'primary', 'columns' => array('id_collection')),
			array('type' => 'index', 'columns' => array('id_member')),
		),
	),
	'mg_collection_items' => array(
		array($uint('id_collection'), $uint('id_media'), $uint('added')),
		array(
			array('type' => 'primary', 'columns' => array('id_collection', 'id_media')),
			array('type' => 'index', 'columns' => array('id_media')),
		),
	),
	'mg_seen' => array(
		array($uint('id_member', 'mediumint', 8), $uint('id_media')),
		array(array('type' => 'primary', 'columns' => array('id_member', 'id_media'))),
	),
	'mg_members' => array(
		array($uint('id_member', 'mediumint', 8), $uint('seen_before'), $uint('last_visit')),
		array(array('type' => 'primary', 'columns' => array('id_member'))),
	),
	'mg_follows' => array(
		array($uint('id_member', 'mediumint', 8), $uint('type', 'tinyint', 3), $uint('id_target'), $uint('created')),
		array(
			array('type' => 'primary', 'columns' => array('id_member', 'type', 'id_target')),
			array('type' => 'index', 'columns' => array('type', 'id_target')),
		),
	),
	'mg_reports' => array(
		array(
			$uint('id_report', 'int', 10, true),
			$str('type', 10, 'media'),
			$uint('id_item'),
			$uint('id_member', 'mediumint', 8),
			$str('reason'),
			$uint('created'),
			$uint('closed', 'tinyint', 3),
			$uint('closed_by', 'mediumint', 8),
		),
		array(
			array('type' => 'primary', 'columns' => array('id_report')),
			array('type' => 'index', 'columns' => array('closed', 'created')),
		),
	),
	'mg_import_map' => array(
		array($str('source', 20), $str('type', 10), $uint('old_id'), $uint('new_id')),
		array(array('type' => 'primary', 'columns' => array('source', 'type', 'old_id'))),
	),
);

foreach ($tables as $name => $def)
	$smcFunc['db_create_table']('{db_prefix}' . $name, $def[0], $def[1], array(), 'ignore');

// Earlier test installations may already have the media table without alt text.
if (!in_array('alt_text', $smcFunc['db_list_columns']('{db_prefix}mg_media'), true))
	$smcFunc['db_add_column']('{db_prefix}mg_media', $str('alt_text'), array(), 'ignore');

// Default settings: existing values are kept on reinstall/upgrade.
$defaults = array(
	'mg_enabled' => 1,
	'mg_path' => '',
	'mg_per_page' => 30,
	'mg_layout' => 'justified',
	'mg_comments_per_page' => 15,
	'mg_max_filesize' => 20480,
	'mg_max_video_size' => 204800,
	'mg_image_ext' => 'jpg,jpeg,png,gif,webp,avif,bmp',
	'mg_video_ext' => 'mp4,webm,mov,m4v,ogv',
	'mg_audio_ext' => 'mp3,ogg,oga,m4a,wav,flac',
	'mg_allow_embeds' => 1,
	'mg_max_pixels' => 40,
	'mg_resize_original' => 0,
	'mg_max_width' => 6000,
	'mg_max_height' => 6000,
	'mg_thumb_size' => 480,
	'mg_medium_size' => 1600,
	'mg_quality' => 85,
	'mg_variant_format' => 'webp',
	'mg_keep_exif' => 1,
	'mg_show_gps' => 0,
	'mg_strip_gps' => 1,
	'mg_watermark' => 0,
	'mg_watermark_text' => '',
	'mg_watermark_image' => '',
	'mg_watermark_font' => '',
	'mg_watermark_pos' => 'br',
	'mg_watermark_opacity' => 60,
	'mg_watermark_size' => 4,
	'mg_watermark_min' => 400,
	'mg_dup_check' => 1,
	'mg_dup_distance' => 6,
	'mg_quota_groups' => '',
	'mg_daily_limit' => 0,
	'mg_files_per_batch' => 50,
	'mg_comment_approval' => 0,
	'mg_comment_edit_minutes' => 0,
	'mg_rate_own' => 0,
	'mg_rating_min_votes' => 3,
	'mg_slideshow_interval' => 5,
	'mg_nsfw_blur' => 1,
	'mg_hotlink' => 0,
	'mg_xsendfile' => '',
	'mg_rss' => 1,
	'mg_api' => 1,
	'mg_og_tags' => 1,
	'mg_user_albums' => 1,
	'mg_user_album_max' => 20,
	'mg_album_depth' => 5,
	'mg_autopost_subject' => '',
	'mg_track_unviewed' => 1,
	'mg_int_clubs' => 1,
	'mg_int_activity' => 1,
	'mg_int_trust' => 1,
	'mg_int_digest' => 1,
	'mg_int_ai' => 1,
	'mg_ai_screen_posts' => 0,
	'mg_ai_hourly' => 20,
	'mg_tl_daily' => '',
	'mg_tl_approve_below' => 0,
	'mg_club_upload' => 'members',
);

$new = array();
foreach ($defaults as $k => $v)
	if (!isset($modSettings[$k]))
		$new[$k] = $v;
if (!empty($new))
	updateSettings($new);

// File storage outside the web-readable theme folders; direct access is denied.
$path = !empty($modSettings['mg_path']) ? $modSettings['mg_path'] : $boarddir . '/mg_files';
if (!is_dir($path))
	@mkdir($path, 0755, true);
if (is_dir($path))
{
	if (!file_exists($path . '/.htaccess'))
		@file_put_contents($path . '/.htaccess', "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n");
	if (!file_exists($path . '/index.php'))
		@file_put_contents($path . '/index.php', "<?php\n\nheader('Location: ../index.php');\nexit;\n");
	if (!file_exists($path . '/web.config'))
		@file_put_contents($path . '/web.config', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n");
}
if (empty($modSettings['mg_path']))
	updateSettings(array('mg_path' => $path));

// Default permissions (only on first install).
if (empty($modSettings['mg_perms_installed']))
{
	$rows = array();
	foreach (array(-1, 0, 2) as $g)
		foreach (array('mg_view', 'mg_download') as $p)
			$rows[] = array($g, $p, 1);
	foreach (array(0, 2) as $g)
		foreach (array('mg_upload', 'mg_create_album', 'mg_comment', 'mg_rate', 'mg_manage_own', 'mg_autoapprove', 'mg_tag_members') as $p)
			$rows[] = array($g, $p, 1);
	$rows[] = array(2, 'mg_moderate', 1);

	$smcFunc['db_insert']('ignore',
		'{db_prefix}permissions',
		array('id_group' => 'int', 'permission' => 'string-30', 'add_deny' => 'int'),
		$rows,
		array('id_group', 'permission')
	);
	updateSettings(array('mg_perms_installed' => 1));
}

// Default alert preferences (member 0 holds the defaults). 1 = alert.
$prefs = array();
foreach (array('mg_comment', 'mg_upload', 'mg_tag', 'mg_mention', 'mg_approved', 'mg_report') as $p)
	$prefs[] = array(0, $p, 1);
$smcFunc['db_insert']('ignore',
	'{db_prefix}user_alerts_prefs',
	array('id_member' => 'int', 'alert_pref' => 'string-32', 'alert_value' => 'int'),
	$prefs,
	array('id_member', 'alert_pref')
);

// A first site album so the gallery isn't empty.
$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}mg_albums', array());
list ($albums) = $smcFunc['db_fetch_row']($request);
$smcFunc['db_free_result']($request);
if (empty($albums))
	$smcFunc['db_insert']('insert',
		'{db_prefix}mg_albums',
		array('title' => 'string-255', 'description' => 'string', 'privacy' => 'int', 'upload_mode' => 'int', 'allow_comments' => 'int', 'created' => 'int', 'updated' => 'int'),
		array('Community photos', 'Share your photos and videos with the community.', 0, 1, 1, time(), time()),
		array('id_album')
	);

cache_put_data('mg_albums', null, 0);

if (SMF == 'SSI')
	echo 'Skull Gallery database changes are complete.';
