<?php

/**
 * Skull Gallery for SMF 2.1 - administration
 *
 * Admin > Configuration > Skull Gallery: settings, processing, watermark,
 * limits and quotas, the approval queue, reports, integrations,
 * maintenance and importers.
 *
 * @package SkullGallery
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

class SkullGalleryAdmin
{
	public static function main()
	{
		global $context, $txt, $sourcedir;

		isAllowedTo('admin_forum');

		require_once($sourcedir . '/SkullGallery.php');
		require_once($sourcedir . '/ManageServer.php');
		SkullGallery::loadAssets();

		$subActions = array(
			'settings' => 'settings',
			'processing' => 'processing',
			'watermark' => 'watermark',
			'limits' => 'limits',
			'queue' => 'queue',
			'reports' => 'reports',
			'integrations' => 'integrations',
			'maintenance' => 'maintenance',
			'import' => 'import',
		);
		$sa = isset($_REQUEST['sa']) && isset($subActions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'settings';

		$context['page_title'] = $txt['mg_admin_title'];
		$context[$context['admin_menu_name']]['tab_data'] = array(
			'title' => $txt['mg_admin_title'],
			'description' => $txt['mg_admin_desc'],
			'tabs' => array(
				'settings' => array(), 'processing' => array(), 'watermark' => array(), 'limits' => array(), 'queue' => array(),
				'reports' => array(), 'integrations' => array(), 'maintenance' => array(), 'import' => array(),
			),
		);
		$context['mg_admin_url'] = $GLOBALS['scripturl'] . '?action=admin;area=skullgallery';

		call_user_func(array(__CLASS__, $subActions[$sa]));
	}

	protected static function runSettings(array $config_vars, $sa, $title)
	{
		global $context, $scripturl;

		if (isset($_GET['save']))
		{
			checkSession();
			saveDBSettings($config_vars);
			SkullGallery::flushAlbums();
			$_SESSION['mg_admin_saved'] = true;
			redirectexit('action=admin;area=skullgallery;sa=' . $sa);
		}

		if (!empty($_SESSION['mg_admin_saved']))
		{
			$context['saved_successful'] = true;
			unset($_SESSION['mg_admin_saved']);
		}

		$context['post_url'] = $scripturl . '?action=admin;area=skullgallery;sa=' . $sa . ';save';
		$context['settings_title'] = $title;
		$context['sub_template'] = 'show_settings';
		prepareDBSettingContext($config_vars);
	}

	/* ------------------------------------------------------------------
	 * Settings pages
	 * ---------------------------------------------------------------- */

	public static function settings($return_config = false)
	{
		global $txt;

		$config_vars = array(
			array('check', 'mg_enabled'),
			array('title', 'mg_section_display'),
			array('select', 'mg_layout', array('justified' => $txt['mg_layout_justified'], 'grid' => $txt['mg_layout_grid'], 'masonry' => $txt['mg_layout_masonry'])),
			array('int', 'mg_per_page', 'min' => 6, 'max' => 200),
			array('int', 'mg_comments_per_page', 'min' => 5, 'max' => 100),
			array('int', 'mg_slideshow_interval', 'min' => 2, 'max' => 60, 'postinput' => $txt['mg_seconds']),
			array('check', 'mg_nsfw_blur'),
			array('check', 'mg_track_unviewed'),
			array('int', 'mg_rating_min_votes', 'min' => 1, 'max' => 100),
			array('check', 'mg_rate_own'),
			array('title', 'mg_section_albums'),
			array('check', 'mg_user_albums'),
			array('int', 'mg_user_album_max', 'min' => 1, 'max' => 1000),
			array('int', 'mg_album_depth', 'min' => 1, 'max' => 20),
			array('text', 'mg_autopost_subject', 'subtext' => $txt['mg_autopost_subject_sub']),
			array('title', 'mg_section_comments'),
			array('check', 'mg_comment_approval'),
			array('int', 'mg_comment_edit_minutes', 'min' => 0, 'max' => 100000, 'subtext' => $txt['mg_zero_unlimited']),
			array('title', 'mg_section_sharing'),
			array('check', 'mg_allow_embeds'),
			array('check', 'mg_rss'),
			array('check', 'mg_api', 'subtext' => sprintf($txt['mg_api_sub'], SkullGallery::url('sa=api;q=recent'))),
			array('check', 'mg_og_tags'),
			array('title', 'mg_section_files'),
			array('text', 'mg_path', 'size' => 60, 'subtext' => $txt['mg_path_sub']),
			array('check', 'mg_hotlink'),
			array('select', 'mg_xsendfile', array('' => $txt['mg_xsendfile_off'], 'apache' => 'X-Sendfile (Apache mod_xsendfile)', 'nginx:/mg_internal' => 'X-Accel-Redirect (nginx, location /mg_internal)')),
		);

		if ($return_config)
			return $config_vars;

		self::runSettings($config_vars, 'settings', $txt['mg_tab_settings']);
	}

	public static function processing($return_config = false)
	{
		global $txt;

		$formats = array('jpg' => 'JPEG');
		if (function_exists('imagewebp'))
			$formats['webp'] = 'WebP';
		if (function_exists('imageavif'))
			$formats['avif'] = 'AVIF';

		$config_vars = array(
			array('title', 'mg_section_types'),
			array('text', 'mg_image_ext', 'size' => 50),
			array('text', 'mg_video_ext', 'size' => 50),
			array('text', 'mg_audio_ext', 'size' => 50),
			array('int', 'mg_max_filesize', 'postinput' => 'KB', 'subtext' => sprintf($txt['mg_php_limit'], SkullGallery::formatBytes(self::phpLimit()))),
			array('int', 'mg_max_video_size', 'postinput' => 'KB'),
			array('int', 'mg_files_per_batch', 'min' => 1, 'max' => 500),
			array('title', 'mg_section_images'),
			array('int', 'mg_max_pixels', 'postinput' => $txt['mg_megapixels'], 'subtext' => $txt['mg_max_pixels_sub']),
			array('check', 'mg_resize_original'),
			array('int', 'mg_max_width', 'postinput' => 'px'),
			array('int', 'mg_max_height', 'postinput' => 'px'),
			array('int', 'mg_thumb_size', 'min' => 100, 'max' => 1200, 'postinput' => 'px'),
			array('int', 'mg_medium_size', 'min' => 400, 'max' => 4000, 'postinput' => 'px'),
			array('int', 'mg_quality', 'min' => 40, 'max' => 100, 'postinput' => '%'),
			array('select', 'mg_variant_format', $formats, 'subtext' => $txt['mg_variant_format_sub']),
			array('title', 'mg_section_privacy'),
			array('check', 'mg_keep_exif'),
			array('check', 'mg_strip_gps', 'subtext' => $txt['mg_strip_gps_sub']),
			array('check', 'mg_show_gps'),
			array('title', 'mg_section_dups'),
			array('select', 'mg_dup_check', array(0 => $txt['mg_dup_off'], 1 => $txt['mg_dup_warn'], 2 => $txt['mg_dup_block'])),
			array('int', 'mg_dup_distance', 'min' => 0, 'max' => 20, 'subtext' => $txt['mg_dup_distance_sub']),
		);

		if ($return_config)
			return $config_vars;

		self::runSettings($config_vars, 'processing', $txt['mg_tab_processing']);
	}

	protected static function phpLimit()
	{
		require_once(__DIR__ . '/SkullGallery-Manage.php');
		return SkullGalleryManage::phpUploadLimit();
	}

	public static function watermark($return_config = false)
	{
		global $txt, $context;

		$config_vars = array(
			array('select', 'mg_watermark', array(0 => $txt['mg_wm_none'], 1 => $txt['mg_wm_text'], 2 => $txt['mg_wm_image'])),
			array('text', 'mg_watermark_text', 'size' => 40, 'subtext' => $txt['mg_watermark_text_sub']),
			array('text', 'mg_watermark_image', 'size' => 60, 'subtext' => $txt['mg_watermark_image_sub']),
			array('text', 'mg_watermark_font', 'size' => 60, 'subtext' => $txt['mg_watermark_font_sub']),
			array('select', 'mg_watermark_pos', array(
				'tl' => $txt['mg_pos_tl'], 'tc' => $txt['mg_pos_tc'], 'tr' => $txt['mg_pos_tr'],
				'cl' => $txt['mg_pos_cl'], 'cc' => $txt['mg_pos_cc'], 'cr' => $txt['mg_pos_cr'],
				'bl' => $txt['mg_pos_bl'], 'bc' => $txt['mg_pos_bc'], 'br' => $txt['mg_pos_br'], 'tile' => $txt['mg_pos_tile'],
			)),
			array('int', 'mg_watermark_opacity', 'min' => 5, 'max' => 100, 'postinput' => '%'),
			array('int', 'mg_watermark_size', 'min' => 1, 'max' => 15),
			array('int', 'mg_watermark_min', 'postinput' => 'px', 'subtext' => $txt['mg_watermark_min_sub']),
		);

		if ($return_config)
			return $config_vars;

		if (isset($_GET['preview']))
			self::watermarkPreview();

		self::runSettings($config_vars, 'watermark', $txt['mg_tab_watermark']);
		$context['settings_insert_below'] = '<div class="windowbg"><p>' . $txt['mg_wm_preview_desc'] . '</p><img src="' . $context['mg_admin_url'] . ';sa=watermark;preview;' . $context['session_var'] . '=' . $context['session_id'] . ';t=' . time() . '" alt="" style="max-width:100%;border-radius:6px"><p class="smalltext">' . $txt['mg_wm_rebuild_note'] . '</p></div>';
	}

	protected static function watermarkPreview()
	{
		checkSession('get');
		require_once(__DIR__ . '/SkullGallery-Image.php');

		$img = imagecreatetruecolor(900, 560);
		for ($y = 0; $y < 560; $y++)
		{
			$c = imagecolorallocate($img, 40 + (int) ($y / 6), 70 + (int) ($y / 8), 110 + (int) ($y / 5));
			imageline($img, 0, $y, 900, $y, $c);
		}
		imagefilledellipse($img, 650, 180, 220, 220, imagecolorallocate($img, 250, 210, 120));
		imagefilledpolygon($img, array(0, 560, 300, 260, 520, 560), imagecolorallocate($img, 30, 50, 60));
		imagefilledpolygon($img, array(300, 560, 640, 300, 900, 560), imagecolorallocate($img, 50, 80, 80));

		SkullGalleryImage::watermark($img);

		while (ob_get_level() > 0 && @ob_end_clean());
		header('Content-Type: image/jpeg');
		header('Cache-Control: no-store');
		imagejpeg($img, null, 85);
		imagedestroy($img);
		exit;
	}

	/* ------------------------------------------------------------------
	 * Limits and quotas
	 * ---------------------------------------------------------------- */

	public static function limits()
	{
		global $context, $txt, $smcFunc;

		require_once(__DIR__ . '/SkullGallery-Integrations.php');

		$groups = array(0 => $txt['mg_regular_members']);
		$request = $smcFunc['db_query']('', '
			SELECT id_group, group_name, min_posts FROM {db_prefix}membergroups
			WHERE id_group NOT IN ({array_int:skip})
			ORDER BY min_posts, group_name',
			array('skip' => array(1, 3))
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$groups[(int) $row['id_group']] = $row['group_name'] . ($row['min_posts'] >= 0 ? ' (' . $txt['mg_post_group'] . ')' : '');
		$smcFunc['db_free_result']($request);

		if (isset($_POST['save']))
		{
			checkSession();

			$quota = array();
			if (isset($_POST['quota']) && is_array($_POST['quota']))
				foreach ($_POST['quota'] as $g => $mb)
					if (isset($groups[(int) $g]) && trim((string) $mb) !== '')
						$quota[(int) $g] = max(0, (int) $mb);

			$tl = array();
			if (isset($_POST['tl']) && is_array($_POST['tl']))
				foreach ($_POST['tl'] as $level => $n)
				{
					$n = trim((string) $n);
					if ($n === '')
						continue;
					$tl[] = (int) $level . '=' . ($n === '*' ? '*' : max(0, (int) $n));
				}

			updateSettings(array(
				'mg_quota_groups' => json_encode($quota),
				'mg_daily_limit' => max(0, (int) $_POST['daily']),
				'mg_tl_daily' => implode(',', $tl),
				'mg_tl_approve_below' => max(0, (int) (isset($_POST['tl_approve']) ? $_POST['tl_approve'] : 0)),
				'mg_club_upload' => isset($_POST['club_upload']) && $_POST['club_upload'] === 'leaders' ? 'leaders' : 'members',
			));

			$_SESSION['mg_admin_saved'] = true;
			redirectexit('action=admin;area=skullgallery;sa=limits');
		}

		$levels = array();
		if (SkullGalleryIntegrations::installed('trust') && method_exists('TrustLevels', 'levels'))
			foreach ((array) TrustLevels::levels() as $n => $l)
				$levels[(int) $n] = isset($l['name']) ? $l['name'] : sprintf($txt['mg_trust_level_n'], $n);

		$quota = json_decode((string) SkullGallery::setting('mg_quota_groups', ''), true);
		$context['mg_limits'] = array(
			'groups' => $groups,
			'quota' => is_array($quota) ? $quota : array(),
			'daily' => (int) SkullGallery::setting('mg_daily_limit', 0),
			'trust_installed' => SkullGalleryIntegrations::installed('trust'),
			'levels' => $levels,
			'tl' => SkullGalleryIntegrations::parseLevelMap(SkullGallery::setting('mg_tl_daily', '')),
			'tl_approve' => (int) SkullGallery::setting('mg_tl_approve_below', 0),
			'clubs_installed' => SkullGalleryIntegrations::installed('clubs'),
			'club_upload' => SkullGallery::setting('mg_club_upload', 'members'),
			'saved' => !empty($_SESSION['mg_admin_saved']),
		);
		unset($_SESSION['mg_admin_saved']);

		$context['sub_template'] = 'mg_admin_limits';
	}

	/* ------------------------------------------------------------------
	 * Approval queue and reports
	 * ---------------------------------------------------------------- */

	public static function queue()
	{
		global $context, $smcFunc, $txt, $scripturl;

		require_once(__DIR__ . '/SkullGallery-Manage.php');

		if (isset($_POST['do']))
		{
			checkSession();
			$media = isset($_POST['media']) && is_array($_POST['media']) ? array_map('intval', $_POST['media']) : array();
			$comments = isset($_POST['comments']) && is_array($_POST['comments']) ? array_map('intval', $_POST['comments']) : array();

			if ($_POST['do'] === 'approve')
			{
				foreach ($media as $id)
				{
					$m = SkullGallery::loadMedia($id, false);
					if ($m && !$m['approved'])
					{
						$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET approved = {int:yes} WHERE id_media = {int:id}', array('yes' => 1, 'id' => $id));
						SkullGallery::recountAlbum($m['id_album']);
						SkullGalleryManage::afterApprove($m);
					}
				}
				if (!empty($comments))
				{
					$affected = array();
					$request = $smcFunc['db_query']('', 'SELECT DISTINCT id_media FROM {db_prefix}mg_comments WHERE id_comment IN ({array_int:c})', array('c' => $comments));
					while ($row = $smcFunc['db_fetch_row']($request))
						$affected[] = (int) $row[0];
					$smcFunc['db_free_result']($request);
					$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_comments SET approved = {int:yes} WHERE id_comment IN ({array_int:c})', array('yes' => 1, 'c' => $comments));
					foreach ($affected as $a)
						SkullGalleryManage::recountComments($a);
				}
			}
			elseif ($_POST['do'] === 'delete')
			{
				SkullGalleryManage::deleteMedia($media);
				if (!empty($comments))
				{
					$affected = array();
					$request = $smcFunc['db_query']('', 'SELECT DISTINCT id_media FROM {db_prefix}mg_comments WHERE id_comment IN ({array_int:c})', array('c' => $comments));
					while ($row = $smcFunc['db_fetch_row']($request))
						$affected[] = (int) $row[0];
					$smcFunc['db_free_result']($request);
					$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_comments WHERE id_comment IN ({array_int:c})', array('c' => $comments));
					foreach ($affected as $a)
						SkullGalleryManage::recountComments($a);
				}
			}
			redirectexit('action=admin;area=skullgallery;sa=queue');
		}

		$context['mg_queue_media'] = array();
		$params = array('no' => 0);
		$g = SkullGallery::gridSelect($params);
		$request = $smcFunc['db_query']('', '
			SELECT ' . $g['select'] . '
			FROM {db_prefix}mg_media AS m' . $g['join'] . '
			WHERE m.approved = {int:no}
			ORDER BY m.created
			LIMIT 200',
			$params
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['mg_queue_media'][] = SkullGallery::prepareMedia($row);
		$smcFunc['db_free_result']($request);

		$context['mg_queue_comments'] = array();
		$request = $smcFunc['db_query']('', '
			SELECT c.id_comment, c.id_media, c.body, c.created, c.id_member, COALESCE(mem.real_name, c.poster_name) AS name, m.title
			FROM {db_prefix}mg_comments AS c
				INNER JOIN {db_prefix}mg_media AS m ON (m.id_media = c.id_media)
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = c.id_member)
			WHERE c.approved = {int:no}
			ORDER BY c.created
			LIMIT 200',
			array('no' => 0)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['mg_queue_comments'][] = array(
				'id' => (int) $row['id_comment'],
				'body' => parse_bbc($row['body']),
				'time' => timeformat($row['created']),
				'member' => $row['id_member'] > 0 ? '<a href="' . $scripturl . '?action=profile;u=' . (int) $row['id_member'] . '">' . $row['name'] . '</a>' : $row['name'],
				'media' => '<a href="' . SkullGallery::url('sa=view;id=' . (int) $row['id_media']) . '">' . ($row['title'] !== '' ? SkullGallery::esc($row['title']) : $txt['mg_untitled']) . '</a>',
			);
		$smcFunc['db_free_result']($request);

		$context['sub_template'] = 'mg_admin_queue';
	}

	public static function reports()
	{
		global $context, $smcFunc, $scripturl, $txt;

		if (isset($_REQUEST['close']))
		{
			checkSession('request');
			$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_reports SET closed = {int:yes}, closed_by = {int:me} WHERE id_report = {int:id}',
				array('yes' => 1, 'me' => SkullGallery::me(), 'id' => (int) $_REQUEST['close']));
			redirectexit('action=admin;area=skullgallery;sa=reports' . (!empty($_REQUEST['closed']) ? ';closed' : ''));
		}

		$closed = !empty($_REQUEST['closed']) ? 1 : 0;
		$context['mg_reports'] = array();
		$request = $smcFunc['db_query']('', '
			SELECT r.id_report, r.type, r.id_item, r.reason, r.created, r.closed, r.id_member, COALESCE(mem.real_name, {string:empty}) AS reporter,
				COALESCE(c.id_media, r.id_item) AS id_media, c.body
			FROM {db_prefix}mg_reports AS r
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = r.id_member)
				LEFT JOIN {db_prefix}mg_comments AS c ON (r.type = {string:comment} AND c.id_comment = r.id_item)
			WHERE r.closed = {int:closed}
			ORDER BY r.created DESC
			LIMIT 200',
			array('closed' => $closed, 'comment' => 'comment', 'empty' => '')
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$mediaId = (int) $row['id_media'];
			$context['mg_reports'][] = array(
				'id' => (int) $row['id_report'],
				'type' => $row['type'],
				'reason' => $row['reason'],
				'time' => timeformat($row['created']),
				'reporter' => $row['id_member'] > 0 ? '<a href="' . $scripturl . '?action=profile;u=' . (int) $row['id_member'] . '">' . $row['reporter'] . '</a>' : '',
				'href' => SkullGallery::url('sa=view;id=' . $mediaId) . ($row['type'] === 'comment' ? '#c' . (int) $row['id_item'] : ''),
				'thumb' => SkullGallery::fileUrl($mediaId, 't'),
				'excerpt' => $row['type'] === 'comment' && $row['body'] !== null ? shorten_subject(strip_tags(parse_bbc($row['body'], false)), 160) : '',
				'close' => $context['mg_admin_url'] . ';sa=reports;close=' . (int) $row['id_report'] . ($closed ? ';closed=1' : '') . ';' . $context['session_var'] . '=' . $context['session_id'],
				'closed' => !empty($row['closed']),
			);
		}
		$smcFunc['db_free_result']($request);

		$context['mg_reports_closed'] = $closed;
		$context['sub_template'] = 'mg_admin_reports';
	}

	/* ------------------------------------------------------------------
	 * Integrations
	 * ---------------------------------------------------------------- */

	public static function integrations()
	{
		global $context, $txt;

		require_once(__DIR__ . '/SkullGallery-Integrations.php');

		if (isset($_POST['save']))
		{
			checkSession();
			$new = array();
			foreach (array_keys(SkullGalleryIntegrations::$map) as $key)
				$new['mg_int_' . $key] = !empty($_POST['int'][$key]) ? 1 : 0;
			$new['mg_ai_screen_posts'] = max(0, (int) $_POST['ai_screen_posts']);
			$new['mg_ai_hourly'] = max(0, (int) $_POST['ai_hourly']);
			updateSettings($new);
			SkullGallery::flushAlbums();
			$_SESSION['mg_admin_saved'] = true;
			redirectexit('action=admin;area=skullgallery;sa=integrations');
		}

		$context['mg_integrations'] = SkullGalleryIntegrations::statusList();
		$context['mg_ai_screen_posts'] = (int) SkullGallery::setting('mg_ai_screen_posts', 0);
		$context['mg_ai_hourly'] = (int) SkullGallery::setting('mg_ai_hourly', 20);
		$context['mg_saved'] = !empty($_SESSION['mg_admin_saved']);
		unset($_SESSION['mg_admin_saved']);
		$context['sub_template'] = 'mg_admin_integrations';
	}

	/* ------------------------------------------------------------------
	 * Maintenance
	 * ---------------------------------------------------------------- */

	public static function maintenance()
	{
		global $context, $smcFunc, $txt;

		require_once(__DIR__ . '/SkullGallery-Image.php');
		require_once(__DIR__ . '/SkullGallery-Manage.php');

		$do = isset($_REQUEST['do']) ? (string) $_REQUEST['do'] : '';
		$context['mg_maint_result'] = isset($_SESSION['mg_maint_result']) ? $_SESSION['mg_maint_result'] : '';
		unset($_SESSION['mg_maint_result']);

		if ($do === 'recount')
		{
			checkSession('request');
			self::recountAll();
			$_SESSION['mg_maint_result'] = $txt['mg_maint_recount_done'];
			redirectexit('action=admin;area=skullgallery;sa=maintenance');
		}

		if ($do === 'rebuild' || $do === 'hashes')
		{
			checkSession('request');
			@set_time_limit(300);

			$start = isset($_REQUEST['start']) ? (int) $_REQUEST['start'] : 0;
			$step = 15;
			$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}mg_media WHERE type = {string:image}', array('image' => 'image'));
			list ($total) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);

			$request = $smcFunc['db_query']('', '
				SELECT id_media FROM {db_prefix}mg_media
				WHERE type = {string:image} AND id_media > {int:start}
				ORDER BY id_media
				LIMIT {int:step}',
				array('image' => 'image', 'start' => $start, 'step' => $step)
			);
			$ids = array();
			while ($row = $smcFunc['db_fetch_row']($request))
				$ids[] = (int) $row[0];
			$smcFunc['db_free_result']($request);

			$failed = isset($_SESSION['mg_rebuild_failed']) && $start > 0 ? (int) $_SESSION['mg_rebuild_failed'] : 0;
			foreach ($ids as $id)
			{
				$m = SkullGallery::loadMedia($id, false);
				if ($do === 'hashes')
				{
					$orig = SkullGalleryImage::path($m, 'o');
					if (is_file($orig))
					{
						$img = SkullGalleryImage::load($orig, $m['ext']);
						$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET sha1 = {string:s}, phash = {string:p} WHERE id_media = {int:id}',
							array('s' => sha1_file($orig), 'p' => $img ? SkullGalleryImage::dhash($img) : '', 'id' => $id));
						if ($img)
							imagedestroy($img);
					}
					continue;
				}
				$r = SkullGalleryImage::rebuild($m);
				if ($r)
					$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET variant_ext = {string:v}, width = {int:w}, height = {int:h}, phash = {string:p}, updated = {int:now} WHERE id_media = {int:id}',
						array('v' => $r['variant_ext'], 'w' => $r['width'], 'h' => $r['height'], 'p' => $r['phash'], 'now' => time(), 'id' => $id));
				else
					$failed++;
			}
			$_SESSION['mg_rebuild_failed'] = $failed;

			if (count($ids) === $step)
			{
				$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}mg_media WHERE type = {string:image} AND id_media <= {int:last}', array('image' => 'image', 'last' => end($ids)));
				list ($done) = $smcFunc['db_fetch_row']($request);
				$smcFunc['db_free_result']($request);

				$context['continue_get_data'] = '?action=admin;area=skullgallery;sa=maintenance;do=' . $do . ';start=' . end($ids) . ';' . $context['session_var'] . '=' . $context['session_id'];
				$context['continue_percent'] = $total > 0 ? min(99, round(100 * $done / $total)) : 99;
				$context['continue_countdown'] = 1;
				$context['page_title'] = $txt['mg_tab_maintenance'];
				$context['sub_template'] = 'not_done';
				return;
			}

			unset($_SESSION['mg_rebuild_failed']);
			$_SESSION['mg_maint_result'] = $do === 'hashes' ? $txt['mg_maint_hashes_done'] : sprintf($txt['mg_maint_rebuild_done'], $failed);
			redirectexit('action=admin;area=skullgallery;sa=maintenance');
		}

		if ($do === 'orphans')
		{
			checkSession('request');
			$_SESSION['mg_maint_result'] = self::checkFiles(!empty($_REQUEST['fix']));
			redirectexit('action=admin;area=skullgallery;sa=maintenance');
		}

		// Overview numbers.
		$request = $smcFunc['db_query']('', '
			SELECT type, COUNT(*) AS n, COALESCE(SUM(filesize), 0) AS bytes
			FROM {db_prefix}mg_media
			GROUP BY type',
			array()
		);
		$context['mg_maint_types'] = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['mg_maint_types'][$row['type']] = array('n' => (int) $row['n'], 'bytes' => SkullGallery::formatBytes($row['bytes']));
		$smcFunc['db_free_result']($request);

		$path = SkullGallery::storagePath();
		$context['mg_maint_path'] = array(
			'path' => $path,
			'exists' => is_dir($path),
			'writable' => is_dir($path) && is_writable($path),
			'protected' => is_file($path . '/.htaccess'),
			'free' => is_dir($path) && function_exists('disk_free_space') ? SkullGallery::formatBytes(@disk_free_space($path)) : '',
		);
		$context['mg_maint_gd'] = array(
			'gd' => function_exists('gd_info'),
			'webp' => function_exists('imagewebp'),
			'avif' => function_exists('imageavif'),
			'exif' => function_exists('exif_read_data'),
			'finfo' => function_exists('finfo_open'),
			'ttf' => function_exists('imagettftext'),
		);
		$context['mg_maint_url'] = $context['mg_admin_url'] . ';sa=maintenance;' . $context['session_var'] . '=' . $context['session_id'];
		$context['sub_template'] = 'mg_admin_maintenance';
	}

	public static function recountAll()
	{
		global $smcFunc;

		require_once(__DIR__ . '/SkullGallery-Manage.php');

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}mg_media
			SET num_comments = (SELECT COUNT(*) FROM {db_prefix}mg_comments AS c WHERE c.id_media = {db_prefix}mg_media.id_media AND c.approved = {int:yes}),
				num_favorites = (SELECT COUNT(*) FROM {db_prefix}mg_favorites AS f WHERE f.id_media = {db_prefix}mg_media.id_media),
				num_likes = (SELECT COUNT(*) FROM {db_prefix}user_likes AS l WHERE l.content_type = {string:lt} AND l.content_id = {db_prefix}mg_media.id_media),
				rating_count = (SELECT COUNT(*) FROM {db_prefix}mg_ratings AS r WHERE r.id_media = {db_prefix}mg_media.id_media),
				rating_sum = (SELECT COALESCE(SUM(r.rating), 0) FROM {db_prefix}mg_ratings AS r WHERE r.id_media = {db_prefix}mg_media.id_media)',
			array('yes' => 1, 'lt' => SkullGallery::LIKE_TYPE)
		);
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}mg_media
			SET rating_avg = CASE WHEN rating_count > 0 THEN ROUND(rating_sum * 100 / rating_count) ELSE 0 END',
			array()
		);

		foreach (SkullGallery::albums() as $a)
			SkullGallery::recountAlbum($a['id_album']);

		$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_tags SET num = (SELECT COUNT(*) FROM {db_prefix}mg_media_tags AS mt WHERE mt.id_tag = {db_prefix}mg_tags.id_tag)', array());
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_tags WHERE num = {int:zero}', array('zero' => 0));

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}mg_collections
			SET num_items = (SELECT COUNT(*) FROM {db_prefix}mg_collection_items AS ci WHERE ci.id_collection = {db_prefix}mg_collections.id_collection)',
			array()
		);

		// Albums whose parent no longer exists move to the top.
		$ids = array_keys(SkullGallery::albums());
		if (!empty($ids))
			$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_albums SET id_parent = {int:zero} WHERE id_parent > {int:zero} AND id_parent NOT IN ({array_int:ids})', array('zero' => 0, 'ids' => $ids));

		SkullGallery::flushAlbums();
		cache_put_data('mg_totals', null, 0);
	}

	/**
	 * Report (and optionally remove) files without a database row, and rows whose original is missing.
	 */
	protected static function checkFiles($fix)
	{
		global $smcFunc, $txt;

		$known = array();
		$missing = 0;
		$request = $smcFunc['db_query']('', 'SELECT id_media, type, file, ext, variant_ext FROM {db_prefix}mg_media', array());
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$known[$row['file']] = true;
			if ($row['type'] !== 'embed' && !is_file(SkullGalleryImage::path($row, 'o')))
				$missing++;
		}
		$smcFunc['db_free_result']($request);

		$orphans = 0;
		$bytes = 0;
		$path = SkullGallery::storagePath();
		foreach ((array) glob($path . '/*', GLOB_ONLYDIR) as $dir)
			foreach ((array) glob($dir . '/*') as $f)
			{
				if (!preg_match('~/([a-f0-9]{32})(?:_[tmp])?\.[a-z0-9]+$~', $f, $m))
					continue;
				if (!isset($known[$m[1]]))
				{
					$orphans++;
					$bytes += (int) @filesize($f);
					if ($fix)
						@unlink($f);
				}
			}

		return sprintf($fix ? $txt['mg_maint_orphans_removed'] : $txt['mg_maint_orphans_found'], $orphans, SkullGallery::formatBytes($bytes), $missing);
	}

	/* ------------------------------------------------------------------
	 * Import
	 * ---------------------------------------------------------------- */

	public static function import()
	{
		global $context, $txt;

		require_once(__DIR__ . '/SkullGallery-Import.php');
		require_once(__DIR__ . '/SkullGallery-Browse.php');

		$do = isset($_REQUEST['do']) ? (string) $_REQUEST['do'] : '';

		if ($do === 'smfgallery')
		{
			checkSession('request');
			SkullGalleryImport::smfGalleryStep();
			return;
		}
		if ($do === 'attachmentpreview' || $do === 'attachments')
		{
			checkSession('post');
			if ($do === 'attachmentpreview')
				SkullGalleryImport::attachmentPreview();
			else
				SkullGalleryImport::attachmentStep();
			return;
		}
		if ($do === 'folder')
		{
			checkSession('request');
			SkullGalleryImport::folderStep();
			return;
		}

		$context['mg_import'] = array(
			'boards' => SkullGalleryImport::attachmentBoards(),
			'smfgallery' => SkullGalleryImport::detectSmfGallery(),
			'albums' => SkullGalleryBrowse::albumOptions(true),
			'result' => isset($_SESSION['mg_import_result']) ? $_SESSION['mg_import_result'] : '',
			'boarddir' => $GLOBALS['boarddir'],
		);
		unset($_SESSION['mg_import_result']);
		$context['sub_template'] = 'mg_admin_import';
	}
}
