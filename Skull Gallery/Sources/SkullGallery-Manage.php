<?php

/**
 * Skull Gallery for SMF 2.1 - actions that change things
 *
 * Uploading (bulk, AJAX), embeds, editing, moving, deleting, albums,
 * comments, ratings, favourites, area tags, reports, follows, collections,
 * approval, featuring, rotating and AI suggestions.
 *
 * @package SkullGallery
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

class SkullGalleryManage
{
	/* ------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------- */

	protected static function requireMedia($id, $mustEdit = false)
	{
		$media = SkullGallery::loadMedia((int) $id);
		if (empty($media))
			SkullGallery::fail('mg_err_no_media', 404);
		if ($mustEdit && !SkullGallery::canEditMedia($media))
			SkullGallery::fail('mg_err_permission');
		return $media;
	}

	protected static function post($key, $default = '')
	{
		return isset($_POST[$key]) ? $_POST[$key] : $default;
	}

	protected static function cleanText($value, $max)
	{
		global $smcFunc;

		$value = $smcFunc['htmlspecialchars'](trim((string) $value), ENT_QUOTES);
		$value = preg_replace('~[\x00-\x08\x0B\x0C\x0E-\x1F]~', '', $value);
		return $smcFunc['substr']($value, 0, $max);
	}

	protected static function cleanBbc($value, $max = 20000)
	{
		global $sourcedir, $smcFunc;

		require_once($sourcedir . '/Subs-Post.php');
		$value = $smcFunc['htmlspecialchars'](trim((string) $value), ENT_QUOTES);
		$value = $smcFunc['substr']($value, 0, $max);
		preparsecode($value);
		return $value;
	}

	public static function titleFromFilename($name)
	{
		global $smcFunc;

		$base = pathinfo((string) $name, PATHINFO_FILENAME);
		// Camera names like IMG_1234 / DSC01234 aren't titles.
		if (preg_match('~^(img|dsc|dscn|dcim|pxl|mvimg|vid|mov|photo|image|screenshot)?[\s_-]*\d[\d\s_-]*$~i', $base))
			return '';
		$base = trim(preg_replace('~[_\s]+~u', ' ', str_replace(array('-', '.'), ' ', $base)));
		return $smcFunc['substr']($smcFunc['htmlspecialchars']($base, ENT_QUOTES), 0, 120);
	}

	protected static function done($redirect, array $json = array())
	{
		if (SkullGallery::isAjax())
			SkullGallery::json(array('ok' => true) + $json);
		redirectexit($redirect);
	}

	/* ------------------------------------------------------------------
	 * Upload
	 * ---------------------------------------------------------------- */

	public static function upload()
	{
		global $context, $txt;

		isAllowedTo('mg_upload');
		is_not_guest();

		require_once(__DIR__ . '/SkullGallery-Integrations.php');
		require_once(__DIR__ . '/SkullGallery-Image.php');
		require_once(__DIR__ . '/SkullGallery-Browse.php');

		$targets = SkullGalleryBrowse::albumOptions(false, true);
		$context['mg_targets'] = $targets;
		$context['mg_selected'] = isset($_REQUEST['album']) && isset($targets[(int) $_REQUEST['album']]) ? (int) $_REQUEST['album'] : (empty($targets) ? 0 : (int) key($targets));
		$context['mg_accept'] = SkullGalleryImage::acceptList();
		$context['mg_ext_list'] = str_replace('.', '', $context['mg_accept']);
		$context['mg_batch'] = bin2hex(random_bytes(8));
		$context['mg_allow_embeds'] = (bool) SkullGallery::setting('mg_allow_embeds', 1);
		$context['mg_ai'] = SkullGalleryIntegrations::aiAvailable();
		$context['mg_can_create_album'] = SkullGalleryBrowse::canCreateAlbum();

		$quota = SkullGallery::quota();
		$usage = SkullGallery::usage(SkullGallery::me());
		$limit = SkullGallery::dailyLimit();
		$context['mg_limits'] = array(
			'quota' => $quota ? SkullGallery::formatBytes($quota) : '',
			'usage' => SkullGallery::formatBytes($usage),
			'left' => $quota ? max(0, $quota - $usage) : 0,
			'daily' => $limit,
			'today' => $limit !== null ? SkullGallery::uploadsToday(SkullGallery::me()) : 0,
			'max_image' => SkullGallery::formatBytes((int) SkullGallery::setting('mg_max_filesize', 20480) * 1024),
			'max_video' => SkullGallery::formatBytes((int) SkullGallery::setting('mg_max_video_size', 204800) * 1024),
			'php_max' => SkullGallery::formatBytes(self::phpUploadLimit()),
			'needs_approval' => !allowedTo('mg_autoapprove') || SkullGalleryIntegrations::trustNeedsApproval(),
		);
		$context['mg_blocked'] = $limit === 0;

		$context['linktree'][] = array('url' => SkullGallery::url('sa=upload'), 'name' => $txt['mg_upload']);
		$context['page_title'] = $txt['mg_upload'];
		$context['sub_template'] = 'mg_upload';
	}

	public static function phpUploadLimit()
	{
		$parse = function ($v) {
			$v = trim((string) $v);
			if ($v === '' || $v === '-1')
				return PHP_INT_MAX;
			$n = (int) $v;
			$u = strtolower(substr($v, -1));
			return $u === 'g' ? $n * 1073741824 : ($u === 'm' ? $n * 1048576 : ($u === 'k' ? $n * 1024 : $n));
		};
		return min($parse(ini_get('upload_max_filesize')), $parse(ini_get('post_max_size')));
	}

	/**
	 * One file per request (the browser uploads files in parallel).
	 */
	public static function upload2()
	{
		global $smcFunc, $user_info, $txt;

		$_REQUEST['xml'] = 1;
		if (empty($_POST) && empty($_FILES) && isset($_SERVER['CONTENT_LENGTH']) && (int) $_SERVER['CONTENT_LENGTH'] > 0)
			SkullGallery::jsonError('mg_err_too_big', 413);

		if (checkSession('post', '', false) !== '')
			SkullGallery::jsonError('mg_err_session', 403);
		if ($user_info['is_guest'] || !allowedTo('mg_upload'))
			SkullGallery::jsonError('mg_err_permission', 403);

		require_once(__DIR__ . '/SkullGallery-Image.php');
		require_once(__DIR__ . '/SkullGallery-Integrations.php');

		$album = SkullGallery::album((int) self::post('album', 0));
		if (empty($album) || !SkullGallery::canUpload($album))
			SkullGallery::jsonError('mg_err_album_upload', 403);

		$limit = SkullGallery::dailyLimit();
		if ($limit !== null && SkullGallery::uploadsToday(SkullGallery::me()) >= $limit)
			SkullGallery::jsonError($limit === 0 ? 'mg_err_trust_blocked' : 'mg_err_daily_limit', 429);

		if (empty($_FILES['file']) || !is_array($_FILES['file']) || is_array($_FILES['file']['name']))
			SkullGallery::jsonError('mg_err_upload');
		$f = $_FILES['file'];
		if ($f['error'] !== UPLOAD_ERR_OK)
			SkullGallery::jsonError(in_array($f['error'], array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true) ? 'mg_err_too_big' : 'mg_err_upload');
		if (!is_uploaded_file($f['tmp_name']))
			SkullGallery::jsonError('mg_err_upload');

		$quota = SkullGallery::quota();
		if ($quota > 0 && SkullGallery::usage(SkullGallery::me()) + (int) $f['size'] > $quota)
			SkullGallery::jsonError('mg_err_quota', 413);

		$poster = '';
		if (!empty($_FILES['poster']) && $_FILES['poster']['error'] === UPLOAD_ERR_OK && is_uploaded_file($_FILES['poster']['tmp_name']) && $_FILES['poster']['size'] < 8 * 1048576)
			$poster = $_FILES['poster']['tmp_name'];

		$data = SkullGalleryImage::ingest($f['tmp_name'], $f['name'], array(
			'move' => true,
			'poster' => $poster,
			'width' => self::post('width', 0),
			'height' => self::post('height', 0),
			'duration' => self::post('duration', 0),
		));
		if (!is_array($data))
			SkullGallery::jsonError($data);

		// Duplicates.
		$dupMode = (int) SkullGallery::setting('mg_dup_check', 1);
		$dups = $dupMode > 0 ? SkullGalleryImage::findDuplicates($data['sha1'], $data['phash']) : array();
		$visibleDups = array();
		foreach ($dups as $d)
			if (($dm = SkullGallery::loadMedia($d)) && $dm['approved'])
				$visibleDups[] = $d;
		if ($dupMode === 2 && !empty($dups) && !SkullGallery::isStaff())
		{
			SkullGalleryImage::deleteFiles($data);
			SkullGallery::json(array('ok' => false, 'error' => $txt['mg_err_duplicate'], 'duplicate' => !empty($visibleDups) ? SkullGallery::url('sa=view;id=' . $visibleDups[0]) : ''));
		}

		$title = self::cleanText(self::post('title'), 255);
		if ($title === '')
			$title = self::titleFromFilename($f['name']);

		$id = self::insertMedia($album, $data, array(
			'title' => $title,
			'description' => self::cleanBbc(self::post('description')),
			'alt_text' => self::cleanText(self::post('alt'), 255),
			'original_name' => self::cleanText(basename($f['name']), 255),
			'nsfw' => !empty($_POST['nsfw']) ? 1 : 0,
			'batch' => preg_match('~^[a-f0-9]{16}$~', (string) self::post('batch')) ? self::post('batch') : '',
		));

		$tags = SkullGallery::parseTags(self::post('tags'));
		if (!empty($tags))
			SkullGallery::setTags($id, $tags);

		$media = SkullGallery::loadMedia($id, false);

		SkullGallery::json(array(
			'ok' => true,
			'id' => $id,
			'href' => SkullGallery::url('sa=view;id=' . $id),
			'thumb' => SkullGallery::fileUrl($id, 't', $media['updated']),
			'approved' => !empty($media['approved']),
			'duplicate' => !empty($visibleDups) ? SkullGallery::url('sa=view;id=' . $visibleDups[0]) : '',
		));
	}

	/**
	 * Is a new upload to this album approved straight away?
	 */
	public static function autoApproved(array $album)
	{
		require_once(__DIR__ . '/SkullGallery-Integrations.php');

		if (SkullGallery::canManageAlbum($album))
			return true;
		if (!allowedTo('mg_autoapprove') || !empty($album['approve_uploads']))
			return false;
		return !SkullGalleryIntegrations::trustNeedsApproval();
	}

	public static function insertMedia(array $album, array $data, array $fields, $memberId = null, $posterName = null, $created = null)
	{
		global $smcFunc, $user_info;

		$approved = isset($fields['approved']) ? (int) $fields['approved'] : (self::autoApproved($album) ? 1 : 0);
		$now = $created ?: time();

		$cols = array(
			'id_album' => 'int', 'id_member' => 'int', 'poster_name' => 'string-80', 'type' => 'string-10', 'title' => 'string-255',
			'description' => 'string', 'alt_text' => 'string-255', 'file' => 'string-80', 'ext' => 'string-8', 'variant_ext' => 'string-5',
			'original_name' => 'string-255', 'mime' => 'string-80', 'filesize' => 'int', 'width' => 'int', 'height' => 'int',
			'duration' => 'int', 'has_poster' => 'int', 'animated' => 'int', 'embed_provider' => 'string-20', 'embed_id' => 'string-64',
			'sha1' => 'string-40', 'phash' => 'string-16', 'exif' => 'string', 'taken' => 'int', 'approved' => 'int', 'nsfw' => 'int',
			'allow_download' => 'int', 'batch' => 'string-32', 'created' => 'int', 'updated' => 'int',
		);
		$values = array(
			$album['id_album'],
			$memberId === null ? SkullGallery::me() : (int) $memberId,
			$posterName === null ? $user_info['name'] : $posterName,
			$data['type'],
			isset($fields['title']) ? $fields['title'] : '',
			isset($fields['description']) ? $fields['description'] : '',
			isset($fields['alt_text']) ? $fields['alt_text'] : '',
			$data['file'],
			$data['ext'],
			$data['variant_ext'],
			isset($fields['original_name']) ? $fields['original_name'] : '',
			$data['mime'],
			(int) $data['filesize'],
			(int) $data['width'],
			(int) $data['height'],
			(int) $data['duration'],
			(int) $data['has_poster'],
			(int) $data['animated'],
			isset($data['embed_provider']) ? $data['embed_provider'] : '',
			isset($data['embed_id']) ? $data['embed_id'] : '',
			$data['sha1'],
			$data['phash'],
			$data['exif'],
			(int) $data['taken'],
			$approved,
			isset($fields['nsfw']) ? (int) $fields['nsfw'] : 0,
			isset($fields['allow_download']) ? (int) $fields['allow_download'] : 1,
			isset($fields['batch']) ? $fields['batch'] : '',
			$now,
			$now,
		);

		$id = (int) $smcFunc['db_insert']('insert', '{db_prefix}mg_media', $cols, $values, array('id_media'), 1);

		if ($approved)
			SkullGallery::recountAlbum($album['id_album']);
		cache_put_data('mg_totals', null, 0);

		return $id;
	}

	/**
	 * Called once the browser has sent every file in a batch: alerts
	 * followers once, auto-posts a topic and tells other mods.
	 */
	public static function finishBatch()
	{
		global $smcFunc;

		$_REQUEST['xml'] = 1;
		if (checkSession('post', '', false) !== '')
			SkullGallery::jsonError('mg_err_session', 403);
		is_not_guest();

		$batch = (string) self::post('batch');
		if (!preg_match('~^[a-f0-9]{16}$~', $batch))
			SkullGallery::jsonError('mg_err_upload');

		$rows = array();
		$request = $smcFunc['db_query']('', '
			SELECT id_media, id_album, approved, title
			FROM {db_prefix}mg_media
			WHERE batch = {string:b}
				AND id_member = {int:me}
			ORDER BY id_media',
			array('b' => $batch, 'me' => SkullGallery::me())
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = $row;
		$smcFunc['db_free_result']($request);

		if (empty($rows))
			SkullGallery::json(array('ok' => true, 'redirect' => SkullGallery::url()));

		// Clear the batch marker so it can't be re-run.
		$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET batch = {string:empty} WHERE batch = {string:b} AND id_member = {int:me}',
			array('empty' => '', 'b' => $batch, 'me' => SkullGallery::me()));

		$approved = array();
		$albumId = (int) $rows[0]['id_album'];
		foreach ($rows as $r)
			if (!empty($r['approved']))
				$approved[] = (int) $r['id_media'];

		if (!empty($approved))
			self::published($approved);
		else
			self::alertStaffPending((int) $rows[0]['id_media']);

		SkullGallery::json(array(
			'ok' => true,
			'redirect' => count($rows) === 1 ? SkullGallery::url('sa=view;id=' . (int) $rows[0]['id_media']) : SkullGallery::url('sa=album;id=' . $albumId),
			'pending' => count($rows) - count($approved),
		));
	}

	/**
	 * Media just became public: followers, auto-topic, hooks.
	 *
	 * @param int[] $ids media in one album by one member
	 */
	public static function published(array $ids)
	{
		global $smcFunc;

		if (empty($ids))
			return;

		$first = SkullGallery::loadMedia($ids[0], false);
		if (empty($first))
			return;
		$album = SkullGallery::album($first['id_album']);
		if (empty($album))
			return;

		self::notifyFollowers($first, $album, count($ids));
		self::autoPost($ids, $album, $first);

		call_integration_hook('integrate_mg_media_added', array($ids, $album));
	}

	protected static function notifyFollowers(array $media, array $album, $count)
	{
		global $smcFunc, $txt;

		// Only alert followers about albums every member can see; anything
		// more restrictive depends on who's looking.
		if (!in_array($album['id_album'], SkullGallery::publicAlbumIds(true), true))
			return;

		$targets = array();
		$request = $smcFunc['db_query']('', '
			SELECT DISTINCT id_member
			FROM {db_prefix}mg_follows
			WHERE (type = {int:album} AND id_target IN ({array_int:albums}))
				OR (type = {int:member} AND id_target = {int:poster})',
			array('album' => SkullGallery::FOLLOW_ALBUM, 'albums' => array_column(SkullGallery::chain($album['id_album']), 'id_album'), 'member' => SkullGallery::FOLLOW_MEMBER, 'poster' => (int) $media['id_member'])
		);
		while ($row = $smcFunc['db_fetch_row']($request))
			$targets[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		if (!empty($targets))
			SkullGallery::alert($targets, 'upload', $media, array('count' => (int) $count, 'album_link' => '<a href="' . SkullGallery::url('sa=album;id=' . $album['id_album']) . '">' . SkullGallery::esc($album['title']) . '</a>'));
	}

	protected static function alertStaffPending($mediaId)
	{
		global $sourcedir;

		$media = SkullGallery::loadMedia($mediaId, false);
		if (empty($media))
			return;

		require_once($sourcedir . '/Subs-Members.php');
		$staff = membersAllowedTo('mg_moderate');
		$album = SkullGallery::album($media['id_album']);
		if ($album && $album['id_club'] > 0)
		{
			require_once(__DIR__ . '/SkullGallery-Integrations.php');
			if (method_exists('Clubs', 'leaders'))
				$staff = array_merge($staff, (array) Clubs::leaders($album['id_club']));
		}
		elseif ($album && $album['id_owner'] > 0)
			$staff[] = $album['id_owner'];

		SkullGallery::alert($staff, 'pending', $media, array(), 'report');
	}

	protected static function autoPost(array $ids, array $album, array $first)
	{
		global $sourcedir, $smcFunc, $txt, $user_info, $modSettings;

		if (empty($album['id_board']) || !in_array($album['id_album'], SkullGallery::publicAlbumIds(), true))
			return;

		$board = (int) $album['id_board'];
		if (!allowedTo('post_new', $board) && !allowedTo('post_unapproved_topics', $board))
			return;

		require_once($sourcedir . '/Subs-Post.php');
		loadLanguage('SkullGallery');

		$subjectTpl = (string) SkullGallery::setting('mg_autopost_subject', '');
		if ($subjectTpl === '')
			$subjectTpl = $txt['mg_autopost_subject_default'];
		$title = $first['title'] !== '' ? $first['title'] : $txt['mg_untitled'];
		$subject = strtr($subjectTpl, array('{title}' => $title, '{album}' => $album['title'], '{count}' => count($ids), '{member}' => $user_info['name']));
		$subject = $smcFunc['substr']($subject, 0, 100);

		$body = '';
		foreach (array_slice($ids, 0, 20) as $i)
			$body .= '[media=' . (count($ids) === 1 ? 'large' : 'medium') . ']' . (int) $i . "[/media]\n";
		if (count($ids) > 20)
			$body .= sprintf($txt['mg_autopost_more'], count($ids) - 20) . "\n";
		if ($first['description'] !== '' && count($ids) === 1)
			$body .= "\n" . $first['description'] . "\n";
		$body .= "\n[url=" . SkullGallery::url('sa=album;id=' . $album['id_album']) . ']' . sprintf($txt['mg_autopost_album'], $album['title']) . '[/url]';

		// With post moderation on, members who can only post unapproved topics wait for approval.
		$approved = empty($modSettings['postmod_active']) || allowedTo('post_new', $board);

		$msgOptions = array('subject' => $subject, 'body' => $body, 'icon' => 'xx', 'smileys_enabled' => true, 'approved' => $approved ? 1 : 0);
		$topicOptions = array('id' => 0, 'board' => $board, 'mark_as_read' => true);
		$posterOptions = array('id' => SkullGallery::me(), 'name' => $user_info['name'], 'email' => $user_info['email'], 'update_post_count' => true);

		if (createPost($msgOptions, $topicOptions, $posterOptions) && !empty($topicOptions['id']))
			$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET id_topic = {int:t} WHERE id_media IN ({array_int:ids})', array('t' => (int) $topicOptions['id'], 'ids' => $ids));
	}

	public static function embed()
	{
		global $smcFunc, $txt;

		checkSession();
		isAllowedTo('mg_upload');
		is_not_guest();

		require_once(__DIR__ . '/SkullGallery-Image.php');

		if (!SkullGallery::setting('mg_allow_embeds', 1))
			SkullGallery::fail('mg_err_disabled');

		$album = SkullGallery::album((int) self::post('album', 0));
		if (empty($album) || !SkullGallery::canUpload($album))
			SkullGallery::fail('mg_err_album_upload');

		$limit = SkullGallery::dailyLimit();
		if ($limit !== null && SkullGallery::uploadsToday(SkullGallery::me()) >= $limit)
			SkullGallery::fail($limit === 0 ? 'mg_err_trust_blocked' : 'mg_err_daily_limit', 429);

		$parsed = SkullGalleryImage::parseEmbed(self::post('url'));
		if ($parsed === null)
			SkullGallery::fail('mg_err_embed_url', 400);

		$data = SkullGalleryImage::ingestEmbed($parsed['provider'], $parsed['id']);
		if (!is_array($data))
			SkullGallery::fail($data, 400);

		if ((int) SkullGallery::setting('mg_dup_check', 1) === 2 && !SkullGallery::isStaff() && SkullGalleryImage::findDuplicates($data['sha1'], ''))
		{
			SkullGalleryImage::deleteFiles($data);
			SkullGallery::fail('mg_err_duplicate', 409);
		}

		$title = self::cleanText(self::post('title'), 255);
		if ($title === '' && $data['title'] !== '')
			$title = self::cleanText($data['title'], 255);

		$id = self::insertMedia($album, $data, array(
			'title' => $title,
			'description' => self::cleanBbc(self::post('description')),
			'nsfw' => !empty($_POST['nsfw']) ? 1 : 0,
		));

		$tags = SkullGallery::parseTags(self::post('tags'));
		if (!empty($tags))
			SkullGallery::setTags($id, $tags);

		$media = SkullGallery::loadMedia($id, false);
		if ($media['approved'])
			self::published(array($id));
		else
			self::alertStaffPending($id);

		redirectexit('action=media;sa=view;id=' . $id);
	}

	/* ------------------------------------------------------------------
	 * Edit, move, delete
	 * ---------------------------------------------------------------- */

	public static function edit()
	{
		global $context, $txt, $smcFunc, $sourcedir;

		require_once(__DIR__ . '/SkullGallery-Browse.php');
		require_once(__DIR__ . '/SkullGallery-Integrations.php');

		$media = self::requireMedia(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0, true);
		$album = SkullGallery::album($media['id_album']);

		if (isset($_POST['save']))
		{
			checkSession();

			$fields = array(
				'title' => self::cleanText(self::post('title'), 255),
				'description' => self::cleanBbc(self::post('description')),
				'alt_text' => self::cleanText(self::post('alt'), 255),
				'nsfw' => !empty($_POST['nsfw']) ? 1 : 0,
				'allow_download' => !empty($_POST['allow_download']) ? 1 : 0,
			);

			$newAlbum = (int) self::post('album', $media['id_album']);
			if ($newAlbum !== $media['id_album'])
			{
				$target = SkullGallery::album($newAlbum);
				if (empty($target) || !SkullGallery::canUpload($target))
					fatal_lang_error('mg_err_album_upload', false);
				$fields['id_album'] = $newAlbum;
			}

			$set = array();
			$params = array('id' => $media['id_media'], 'now' => time());
			foreach ($fields as $k => $v)
			{
				$set[] = $k . ' = {' . (is_int($v) ? 'int' : 'string') . ':f_' . $k . '}';
				$params['f_' . $k] = $v;
			}
			$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET ' . implode(', ', $set) . ', updated = {int:now} WHERE id_media = {int:id}', $params);

			SkullGallery::setTags($media['id_media'], SkullGallery::parseTags(self::post('tags')));

			if (isset($fields['id_album']))
			{
				SkullGallery::recountAlbum($media['id_album']);
				SkullGallery::recountAlbum($fields['id_album']);
			}

			redirectexit('action=media;sa=view;id=' . $media['id_media']);
		}

		require_once($sourcedir . '/Subs-Post.php');
		$context['mg_edit'] = array(
			'id' => $media['id_media'],
			'title' => $media['title'],
			'description' => un_preparsecode($media['description']),
			'alt' => $media['alt_text'],
			'tags' => SkullGallery::esc(implode(', ', SkullGallery::mediaTags($media['id_media']))),
			'nsfw' => $media['nsfw'],
			'allow_download' => $media['allow_download'],
			'album' => $media['id_album'],
			'type' => $media['type'],
			'thumb' => SkullGallery::fileUrl($media['id_media'], 't', $media['updated']),
			'filename' => $media['original_name'],
		);
		$targets = SkullGalleryBrowse::albumOptions(false, true);
		if (!isset($targets[$media['id_album']]))
			$targets = array($media['id_album'] => SkullGallery::esc($album['title'])) + $targets;
		$context['mg_targets'] = $targets;
		$context['mg_ai'] = SkullGalleryIntegrations::aiAvailable();

		SkullGalleryBrowse::albumLinktree($album);
		$context['linktree'][] = array('url' => SkullGallery::url('sa=view;id=' . $media['id_media']), 'name' => $media['title'] !== '' ? $media['title'] : $txt['mg_untitled']);
		$context['page_title'] = $txt['mg_edit_media'];
		$context['sub_template'] = 'mg_edit';
	}

	public static function delete()
	{
		checkSession('request');
		$media = self::requireMedia(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0, true);

		self::deleteMedia(array($media['id_media']));
		self::done('action=media;sa=album;id=' . $media['id_album']);
	}

	/**
	 * Remove media, their files and everything attached to them.
	 *
	 * @param int[] $ids
	 */
	public static function deleteMedia(array $ids)
	{
		global $smcFunc;

		require_once(__DIR__ . '/SkullGallery-Image.php');

		$ids = array_values(array_filter(array_map('intval', $ids)));
		if (empty($ids))
			return;

		$albums = array();
		$request = $smcFunc['db_query']('', 'SELECT id_media, id_album, file, ext, variant_ext FROM {db_prefix}mg_media WHERE id_media IN ({array_int:ids})', array('ids' => $ids));
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			SkullGalleryImage::deleteFiles($row);
			$albums[(int) $row['id_album']] = true;
		}
		$smcFunc['db_free_result']($request);

		$tags = array();
		$request = $smcFunc['db_query']('', 'SELECT DISTINCT id_tag FROM {db_prefix}mg_media_tags WHERE id_media IN ({array_int:ids})', array('ids' => $ids));
		while ($row = $smcFunc['db_fetch_row']($request))
			$tags[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		$collections = array();
		$request = $smcFunc['db_query']('', 'SELECT DISTINCT id_collection FROM {db_prefix}mg_collection_items WHERE id_media IN ({array_int:ids})', array('ids' => $ids));
		while ($row = $smcFunc['db_fetch_row']($request))
			$collections[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		$comments = array();
		$request = $smcFunc['db_query']('', 'SELECT id_comment FROM {db_prefix}mg_comments WHERE id_media IN ({array_int:ids})', array('ids' => $ids));
		while ($row = $smcFunc['db_fetch_row']($request))
			$comments[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		foreach (array('mg_media_tags', 'mg_notes', 'mg_comments', 'mg_ratings', 'mg_favorites', 'mg_collection_items', 'mg_seen', 'mg_media') as $t)
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $t . ' WHERE id_media IN ({array_int:ids})', array('ids' => $ids));

		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_reports WHERE type = {string:t} AND id_item IN ({array_int:ids})', array('t' => 'media', 'ids' => $ids));
		if (!empty($comments))
		{
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_reports WHERE type = {string:t} AND id_item IN ({array_int:ids})', array('t' => 'comment', 'ids' => $comments));
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mentions WHERE content_type = {string:t} AND content_id IN ({array_int:ids})', array('t' => 'mgc', 'ids' => $comments, 'db_error_skip' => true));
		}
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_likes WHERE content_type = {string:t} AND content_id IN ({array_int:ids})', array('t' => SkullGallery::LIKE_TYPE, 'ids' => $ids));
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts WHERE content_type IN ({array_string:t}) AND content_id IN ({array_int:ids})', array('t' => array('mg_media', SkullGallery::LIKE_TYPE), 'ids' => $ids));

		SkullGallery::recountTags($tags);
		self::recountCollections($collections);
		foreach (array_keys($albums) as $a)
			SkullGallery::recountAlbum($a);
		cache_put_data('mg_totals', null, 0);

		call_integration_hook('integrate_mg_media_deleted', array($ids));
	}

	public static function recountCollections(array $ids)
	{
		global $smcFunc;

		if (empty($ids))
			return;
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}mg_collections
			SET num_items = (SELECT COUNT(*) FROM {db_prefix}mg_collection_items AS ci WHERE ci.id_collection = {db_prefix}mg_collections.id_collection)
			WHERE id_collection IN ({array_int:ids})',
			array('ids' => array_map('intval', $ids))
		);
	}

	public static function batch()
	{
		global $smcFunc;

		checkSession();

		$ids = isset($_POST['items']) && is_array($_POST['items']) ? array_slice(array_map('intval', $_POST['items']), 0, 500) : array();
		$do = (string) self::post('do');
		$return = (int) self::post('return_album', 0);

		$allowed = array();
		foreach ($ids as $id)
		{
			$m = SkullGallery::loadMedia($id);
			if ($m && SkullGallery::canEditMedia($m))
				$allowed[$id] = $m;
		}
		if (empty($allowed))
			redirectexit($return ? 'action=media;sa=album;id=' . $return : 'action=media');

		$touched = array();
		switch ($do)
		{
			case 'delete':
				self::deleteMedia(array_keys($allowed));
				break;

			case 'move':
				$target = SkullGallery::album((int) self::post('target', 0));
				if (empty($target) || !SkullGallery::canUpload($target))
					fatal_lang_error('mg_err_album_upload', false);
				$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET id_album = {int:a} WHERE id_media IN ({array_int:ids})', array('a' => $target['id_album'], 'ids' => array_keys($allowed)));
				foreach ($allowed as $m)
					$touched[$m['id_album']] = true;
				$touched[$target['id_album']] = true;
				break;

			case 'approve':
				$ok = array();
				foreach ($allowed as $id => $m)
					if (!$m['approved'] && SkullGallery::canManageAlbum(SkullGallery::album($m['id_album'])))
						$ok[] = $id;
				if (!empty($ok))
				{
					$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET approved = {int:yes} WHERE id_media IN ({array_int:ids})', array('yes' => 1, 'ids' => $ok));
					foreach ($ok as $id)
					{
						$touched[$allowed[$id]['id_album']] = true;
						self::afterApprove($allowed[$id]);
					}
				}
				break;

			case 'nsfw':
			case 'sfw':
				$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET nsfw = {int:v} WHERE id_media IN ({array_int:ids})', array('v' => $do === 'nsfw' ? 1 : 0, 'ids' => array_keys($allowed)));
				break;
		}

		foreach (array_keys($touched) as $a)
			SkullGallery::recountAlbum($a);

		redirectexit($return ? 'action=media;sa=album;id=' . $return : 'action=media');
	}

	public static function rotate()
	{
		global $smcFunc;

		checkSession('request');
		require_once(__DIR__ . '/SkullGallery-Image.php');

		$media = self::requireMedia(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0, true);
		$deg = isset($_REQUEST['deg']) ? (int) $_REQUEST['deg'] : 90;
		if (!in_array($deg, array(90, -90, 180), true) || $media['type'] !== 'image' || $media['animated'])
			SkullGallery::fail('mg_err_rotate', 400);

		$r = SkullGalleryImage::rebuild($media, $deg);
		if (!$r)
			SkullGallery::fail('mg_err_process', 500);

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}mg_media
			SET width = {int:w}, height = {int:h}, variant_ext = {string:v}, phash = {string:p}, filesize = {int:s}, updated = {int:now}
			WHERE id_media = {int:id}',
			array('w' => $r['width'], 'h' => $r['height'], 'v' => $r['variant_ext'], 'p' => $r['phash'], 's' => $r['filesize'], 'now' => time(), 'id' => $media['id_media'])
		);

		self::done('action=media;sa=view;id=' . $media['id_media']);
	}

	public static function setCover()
	{
		global $smcFunc;

		checkSession('request');
		$media = self::requireMedia(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0);
		$album = SkullGallery::album($media['id_album']);
		if (!SkullGallery::canManageAlbum($album))
			SkullGallery::fail('mg_err_permission');

		$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_albums SET cover = {int:c} WHERE id_album = {int:a}', array('c' => $media['id_media'], 'a' => $album['id_album']));
		SkullGallery::flushAlbums();

		self::done('action=media;sa=view;id=' . $media['id_media']);
	}

	/* ------------------------------------------------------------------
	 * Approval and featuring
	 * ---------------------------------------------------------------- */

	public static function approve()
	{
		global $smcFunc;

		checkSession('request');

		if (isset($_REQUEST['comment']))
		{
			$c = self::loadComment((int) $_REQUEST['comment']);
			if (empty($c))
				SkullGallery::fail('mg_err_no_comment', 404);
			$media = self::requireMedia($c['id_media']);
			if (!SkullGallery::canManageAlbum(SkullGallery::album($media['id_album'])))
				SkullGallery::fail('mg_err_permission');

			$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_comments SET approved = {int:yes} WHERE id_comment = {int:id}', array('yes' => 1, 'id' => $c['id_comment']));
			self::recountComments($media['id_media']);
			self::afterComment($media, $c['id_comment'], $c['id_member'], $c['body']);
			self::done('action=media;sa=view;id=' . $media['id_media'] . '#c' . $c['id_comment']);
		}

		$media = self::requireMedia(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0);
		if (!SkullGallery::canManageAlbum(SkullGallery::album($media['id_album'])))
			SkullGallery::fail('mg_err_permission');

		if (!$media['approved'])
		{
			$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET approved = {int:yes} WHERE id_media = {int:id}', array('yes' => 1, 'id' => $media['id_media']));
			SkullGallery::recountAlbum($media['id_album']);
			self::afterApprove($media);
		}

		self::done('action=media;sa=view;id=' . $media['id_media']);
	}

	public static function afterApprove(array $media)
	{
		if ($media['id_member'] > 0)
			SkullGallery::alert(array($media['id_member']), 'approved', $media);

		self::published(array($media['id_media']));
		cache_put_data('mg_totals', null, 0);
	}

	public static function feature()
	{
		global $smcFunc;

		checkSession('request');
		if (!SkullGallery::isStaff())
			SkullGallery::fail('mg_err_permission');

		$media = self::requireMedia(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0);
		$value = $media['featured'] ? 0 : time();
		$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET featured = {int:f} WHERE id_media = {int:id}', array('f' => $value, 'id' => $media['id_media']));

		self::done('action=media;sa=view;id=' . $media['id_media'], array('featured' => (bool) $value));
	}

	/* ------------------------------------------------------------------
	 * Albums
	 * ---------------------------------------------------------------- */

	public static function albumEdit()
	{
		global $context, $txt, $smcFunc, $sourcedir;

		is_not_guest();
		require_once(__DIR__ . '/SkullGallery-Browse.php');
		require_once(__DIR__ . '/SkullGallery-Integrations.php');
		require_once($sourcedir . '/Subs-Post.php');

		$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
		$album = $id > 0 ? SkullGallery::album($id) : null;
		if ($id > 0 && (empty($album) || !SkullGallery::canManageAlbum($album)))
			SkullGallery::fail('mg_err_permission');

		$isStaff = SkullGallery::isStaff();
		$parentId = $album ? $album['id_parent'] : (isset($_REQUEST['parent']) ? (int) $_REQUEST['parent'] : 0);
		$clubs = SkullGalleryIntegrations::clubsForMember(true);
		$requestedClub = $album ? $album['id_club'] : (isset($_REQUEST['club']) ? (int) $_REQUEST['club'] : 0);

		// What kind of album is this? Site (staff), member (own) or club (leaders).
		if ($album)
			$kind = $album['id_club'] > 0 ? 'club' : ($album['id_owner'] > 0 ? 'member' : 'site');
		elseif ($parentId > 0)
		{
			$parent = SkullGallery::album($parentId);
			if (empty($parent) || !SkullGallery::canManageAlbum($parent))
				SkullGallery::fail('mg_err_permission');
			$kind = $parent['id_club'] > 0 ? 'club' : ($parent['id_owner'] > 0 ? 'member' : 'site');
			$requestedClub = $parent['id_club'];
		}
		elseif ($requestedClub > 0)
			$kind = 'club';
		else
			$kind = isset($_REQUEST['site']) && $isStaff ? 'site' : 'member';

		if (!$album)
		{
			if ($kind === 'site' && !$isStaff)
				SkullGallery::fail('mg_err_permission');
			if ($kind === 'member' && !SkullGalleryBrowse::canCreateAlbum())
				SkullGallery::fail('mg_err_permission');
			if ($kind === 'club' && $parentId === 0 && (!isset($clubs[$requestedClub]) || !allowedTo('mg_create_album')))
				SkullGallery::fail('mg_err_permission');
			if ($kind === 'member' && !$isStaff)
			{
				$owned = 0;
				foreach (SkullGallery::albums() as $a)
					if ($a['id_owner'] === SkullGallery::me() && $a['id_club'] === 0)
						$owned++;
				if ($owned >= (int) SkullGallery::setting('mg_user_album_max', 20))
					SkullGallery::fail('mg_err_album_max');
			}
		}

		$errors = array();
		if (isset($_POST['save']))
		{
			checkSession();

			$title = self::cleanText(self::post('title'), 255);
			if ($title === '')
				$errors[] = 'mg_err_album_title';

			$privacy = (int) self::post('privacy', 0);
			if (!in_array($privacy, array(0, 1, 2, 3, 4, 5), true) || $kind === 'club')
				$privacy = 0;
			if ($privacy === SkullGallery::PRIV_BUDDIES && $kind !== 'member')
				$privacy = SkullGallery::PRIV_MEMBERS;

			$groups = isset($_POST['groups']) && is_array($_POST['groups']) ? array_values(array_unique(array_map('intval', $_POST['groups']))) : array();
			if ($privacy === SkullGallery::PRIV_GROUPS && empty($groups))
				$errors[] = 'mg_err_album_groups';

			$password = $album ? $album['password'] : '';
			$newPass = (string) self::post('password');
			if ($privacy === SkullGallery::PRIV_PASSWORD)
			{
				if ($newPass !== '')
					$password = password_hash($newPass, PASSWORD_DEFAULT);
				elseif ($password === '')
					$errors[] = 'mg_err_album_password';
			}
			else
				$password = '';

			$newParent = (int) self::post('parent', $parentId);
			if ($newParent > 0)
			{
				$p = SkullGallery::album($newParent);
				$bad = empty($p) || !SkullGallery::canManageAlbum($p)
					|| ($album && ($newParent === $album['id_album'] || in_array($newParent, SkullGallery::descendants($album['id_album']), true)))
					|| ($p && $kind === 'member' && $p['id_owner'] !== ($album ? $album['id_owner'] : SkullGallery::me()))
					|| ($p && $kind === 'club' && $p['id_club'] !== $requestedClub)
					|| ($p && $kind === 'site' && ($p['id_owner'] > 0 || $p['id_club'] > 0))
					|| ($p && count(SkullGallery::chain($p['id_album'])) >= (int) SkullGallery::setting('mg_album_depth', 5));
				if ($bad)
					$errors[] = 'mg_err_album_parent';
			}

			$sort = in_array(self::post('sort_media'), array('new', 'old', 'title', 'views', 'rating', 'taken'), true) ? self::post('sort_media') : 'new';

			$board = $isStaff ? (int) self::post('id_board', 0) : ($album ? $album['id_board'] : 0);

			if (empty($errors))
			{
				$values = array(
					'title' => $title,
					'description' => self::cleanBbc(self::post('description'), 10000),
					'privacy' => $privacy,
					'member_groups' => implode(',', $groups),
					'password' => $password,
					'id_parent' => $newParent,
					'allow_comments' => !empty($_POST['allow_comments']) ? 1 : 0,
					'approve_uploads' => !empty($_POST['approve_uploads']) ? 1 : 0,
					'sort_media' => $sort,
					'id_board' => $board,
					'upload_mode' => $kind === 'site' && $isStaff ? (!empty($_POST['upload_mode']) ? 1 : 0) : ($album ? $album['upload_mode'] : 0),
					'sort_order' => $isStaff ? max(0, (int) self::post('sort_order', 0)) : ($album ? $album['sort_order'] : 0),
					'updated' => time(),
				);

				if ($album)
				{
					$set = array();
					$params = array('id' => $album['id_album']);
					foreach ($values as $k => $v)
					{
						$set[] = $k . ' = {' . (is_int($v) ? 'int' : 'string') . ':v_' . $k . '}';
						$params['v_' . $k] = $v;
					}
					$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_albums SET ' . implode(', ', $set) . ' WHERE id_album = {int:id}', $params);
					$newId = $album['id_album'];
				}
				else
				{
					$values['id_owner'] = $kind === 'site' ? 0 : SkullGallery::me();
					$values['id_club'] = $kind === 'club' ? $requestedClub : 0;
					$values['created'] = time();
					$cols = array();
					foreach ($values as $k => $v)
						$cols[$k] = is_int($v) ? 'int' : 'string';
					$newId = (int) $smcFunc['db_insert']('insert', '{db_prefix}mg_albums', $cols, array_values($values), array('id_album'), 1);
				}

				// Unlock for the owner straight away.
				if ($privacy === SkullGallery::PRIV_PASSWORD)
					$_SESSION['mg_unlocked'][$newId] = hash('sha256', $password);

				SkullGallery::flushAlbums();
				redirectexit('action=media;sa=album;id=' . $newId);
			}
		}

		// Form.
		$parentOptions = array(0 => $txt['mg_no_parent']);
		foreach (SkullGalleryBrowse::albumOptions(true) as $aid => $label)
		{
			$a = SkullGallery::album($aid);
			if ($album && ($aid === $album['id_album'] || in_array($aid, SkullGallery::descendants($album['id_album']), true)))
				continue;
			if ($kind === 'member' && $a['id_owner'] !== ($album ? $album['id_owner'] : SkullGallery::me()))
				continue;
			if ($kind === 'club' && $a['id_club'] !== $requestedClub)
				continue;
			if ($kind === 'site' && ($a['id_owner'] > 0 || $a['id_club'] > 0))
				continue;
			$parentOptions[$aid] = $label;
		}

		$groups = array(-1 => $txt['mg_guests'], 0 => $txt['mg_regular_members']);
		$request = $smcFunc['db_query']('', '
			SELECT id_group, group_name FROM {db_prefix}membergroups
			WHERE id_group != {int:admin} AND min_posts = {int:neg}
			ORDER BY group_name',
			array('admin' => 1, 'neg' => -1)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$groups[(int) $row['id_group']] = $row['group_name'];
		$smcFunc['db_free_result']($request);

		$boards = array(0 => $txt['mg_no_autopost']);
		if ($isStaff)
		{
			$request = $smcFunc['db_query']('', '
				SELECT b.id_board, b.name, b.child_level FROM {db_prefix}boards AS b
					LEFT JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
				WHERE {query_see_board}
				ORDER BY c.cat_order, b.board_order',
				array()
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$boards[(int) $row['id_board']] = str_repeat('&nbsp;&nbsp;', (int) $row['child_level']) . $row['name'];
			$smcFunc['db_free_result']($request);
		}

		$context['mg_album_form'] = array(
			'id' => $album ? $album['id_album'] : 0,
			'kind' => $kind,
			'club' => $requestedClub,
			'club_name' => $requestedClub > 0 ? SkullGalleryIntegrations::clubName($requestedClub) : '',
			'title' => isset($_POST['title']) ? SkullGallery::esc($_POST['title']) : ($album ? $album['title'] : ''),
			'description' => isset($_POST['description']) ? SkullGallery::esc($_POST['description']) : ($album ? un_preparsecode(SkullGallery::albumDescription($album['id_album'])) : ''),
			'privacy' => isset($_POST['privacy']) ? (int) $_POST['privacy'] : ($album ? $album['privacy'] : ($kind === 'member' ? 1 : 0)),
			'groups' => $album ? $album['groups'] : array(),
			'has_password' => $album && $album['password'] !== '',
			'parent' => $parentId,
			'allow_comments' => $album ? $album['allow_comments'] : 1,
			'approve_uploads' => $album ? $album['approve_uploads'] : 0,
			'upload_mode' => $album ? $album['upload_mode'] : 1,
			'sort_media' => $album ? $album['sort_media'] : 'new',
			'sort_order' => $album ? $album['sort_order'] : 0,
			'id_board' => $album ? $album['id_board'] : 0,
			'errors' => array_map(function ($e) use ($txt) { return $txt[$e]; }, $errors),
		);
		$context['mg_parent_options'] = $parentOptions;
		$context['mg_group_options'] = $groups;
		$context['mg_board_options'] = $boards;
		$context['mg_is_staff'] = $isStaff;
		$context['mg_delete_targets'] = $album ? array_diff_key(SkullGalleryBrowse::albumOptions(true), array_flip(array_merge(array($album['id_album']), SkullGallery::descendants($album['id_album'])))) : array();

		if ($album)
			SkullGalleryBrowse::albumLinktree($album);
		$context['page_title'] = $album ? $txt['mg_edit_album'] : $txt['mg_new_album'];
		$context['linktree'][] = array('url' => SkullGallery::url('sa=albumedit' . ($album ? ';id=' . $album['id_album'] : '')), 'name' => $context['page_title']);
		$context['sub_template'] = 'mg_album_form';
	}

	public static function albumDelete()
	{
		global $smcFunc;

		checkSession();

		$album = SkullGallery::album((int) self::post('id', 0));
		if (empty($album) || !SkullGallery::canManageAlbum($album))
			SkullGallery::fail('mg_err_permission');

		$mode = self::post('mode') === 'move' ? 'move' : 'delete';
		$target = $mode === 'move' ? SkullGallery::album((int) self::post('target', 0)) : null;
		if ($mode === 'move' && (empty($target) || !SkullGallery::canManageAlbum($target) || $target['id_album'] === $album['id_album'] || in_array($target['id_album'], SkullGallery::descendants($album['id_album']), true)))
			fatal_lang_error('mg_err_album_parent', false);

		self::removeAlbum($album, $target);

		redirectexit($album['id_parent'] > 0 ? 'action=media;sa=album;id=' . $album['id_parent'] : ($album['id_owner'] > 0 && $album['id_club'] === 0 ? 'action=media;sa=member;u=' . $album['id_owner'] : 'action=media'));
	}

	/**
	 * Delete an album: its media go to $target (or are deleted) and its
	 * sub-albums move up a level.
	 */
	public static function removeAlbum(array $album, $target = null)
	{
		global $smcFunc;

		$ids = array();
		$request = $smcFunc['db_query']('', 'SELECT id_media FROM {db_prefix}mg_media WHERE id_album = {int:a}', array('a' => $album['id_album']));
		while ($row = $smcFunc['db_fetch_row']($request))
			$ids[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		if (!empty($ids))
		{
			if ($target)
				$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET id_album = {int:t} WHERE id_album = {int:a}', array('t' => $target['id_album'], 'a' => $album['id_album']));
			else
				foreach (array_chunk($ids, 200) as $chunk)
					self::deleteMedia($chunk);
		}

		$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_albums SET id_parent = {int:p} WHERE id_parent = {int:a}', array('p' => $album['id_parent'], 'a' => $album['id_album']));
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_albums WHERE id_album = {int:a}', array('a' => $album['id_album']));
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_follows WHERE type = {int:t} AND id_target = {int:a}', array('t' => SkullGallery::FOLLOW_ALBUM, 'a' => $album['id_album']));

		SkullGallery::flushAlbums();
		if ($target)
			SkullGallery::recountAlbum($target['id_album']);
		cache_put_data('mg_totals', null, 0);
	}

	/* ------------------------------------------------------------------
	 * Comments
	 * ---------------------------------------------------------------- */

	protected static function loadComment($id)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}mg_comments WHERE id_comment = {int:id}', array('id' => (int) $id));
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		if (empty($row))
			return null;
		foreach (array('id_comment', 'id_media', 'id_member', 'approved', 'created', 'modified') as $k)
			$row[$k] = (int) $row[$k];
		return $row;
	}

	public static function recountComments($id_media)
	{
		global $smcFunc;

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}mg_media
			SET num_comments = (SELECT COUNT(*) FROM {db_prefix}mg_comments AS c WHERE c.id_media = {int:id} AND c.approved = {int:yes})
			WHERE id_media = {int:id}',
			array('id' => (int) $id_media, 'yes' => 1)
		);
	}

	public static function comment()
	{
		global $smcFunc, $user_info, $sourcedir, $modSettings, $txt;

		checkSession();
		isAllowedTo('mg_comment');
		is_not_guest();

		require_once(__DIR__ . '/SkullGallery-Integrations.php');
		require_once($sourcedir . '/Subs-Post.php');

		$media = self::requireMedia((int) self::post('id', 0));
		$album = SkullGallery::album($media['id_album']);
		if (!$media['approved'] || !$album['allow_comments'])
			SkullGallery::fail('mg_err_comments_closed');

		require_once($sourcedir . '/Security.php');
		if (function_exists('spamProtection'))
			spamProtection('post');

		$raw = trim((string) self::post('body'));
		if ($smcFunc['htmltrim']($raw) === '')
			fatal_lang_error('mg_err_comment_empty', false);

		$body = self::cleanBbc($raw, 10000);

		// Mentions through SMF's own system (so mention add-ons apply).
		$mentioned = array();
		if (!empty($modSettings['enable_mentions']) && file_exists($sourcedir . '/Mentions.php'))
		{
			require_once($sourcedir . '/Mentions.php');
			if (class_exists('Mentions') && method_exists('Mentions', 'getMentionedMembers'))
			{
				$mentioned = Mentions::getMentionedMembers($body);
				if (!empty($mentioned))
					$body = Mentions::getBody($body, $mentioned);
			}
		}

		$approved = 1;
		if (SkullGallery::setting('mg_comment_approval', 0) && !allowedTo('mg_autoapprove') && !SkullGallery::canManageAlbum($album))
			$approved = 0;
		if ($approved && SkullGalleryIntegrations::aiHoldComment(strip_tags(parse_bbc($body, false)), $media['title']))
			$approved = 0;

		$id = (int) $smcFunc['db_insert']('insert', '{db_prefix}mg_comments',
			array('id_media' => 'int', 'id_member' => 'int', 'poster_name' => 'string-80', 'body' => 'string', 'approved' => 'int', 'created' => 'int', 'ip' => 'string-45'),
			array($media['id_media'], SkullGallery::me(), $user_info['name'], $body, $approved, time(), $user_info['ip']),
			array('id_comment'), 1
		);

		if (!empty($mentioned) && class_exists('Mentions'))
			Mentions::insertMentions('mgc', $id, $mentioned, SkullGallery::me());

		if ($approved)
		{
			self::recountComments($media['id_media']);
			self::afterComment($media, $id, SkullGallery::me(), $body, array_keys($mentioned));
		}
		else
		{
			$_SESSION['mg_notice'] = 'mg_comment_pending';
			self::alertStaffPending($media['id_media']);
		}

		call_integration_hook('integrate_mg_comment_added', array($id, $media, $approved));

		redirectexit('action=media;sa=view;id=' . $media['id_media'] . '#c' . $id);
	}

	protected static function afterComment(array $media, $commentId, $author, $body, array $mentioned = array())
	{
		$extra = array('comment_link' => SkullGallery::url('sa=view;id=' . $media['id_media']) . '#c' . (int) $commentId);

		if ($media['id_member'] > 0 && $media['id_member'] !== (int) $author)
			SkullGallery::alert(array($media['id_member']), 'comment', $media, $extra);

		// Mention alerts only where every member can see the album.
		if (!empty($mentioned) && in_array($media['id_album'], SkullGallery::publicAlbumIds(true), true))
			SkullGallery::alert(array_diff($mentioned, array($media['id_member'])), 'mention', $media, $extra);
	}

	public static function commentEdit()
	{
		global $context, $txt, $smcFunc, $sourcedir;

		require_once($sourcedir . '/Subs-Post.php');

		$c = self::loadComment(isset($_REQUEST['comment']) ? (int) $_REQUEST['comment'] : 0);
		if (empty($c))
			SkullGallery::fail('mg_err_no_comment', 404);
		$media = self::requireMedia($c['id_media']);
		$album = SkullGallery::album($media['id_album']);

		$own = SkullGallery::me() > 0 && $c['id_member'] === SkullGallery::me() && !SkullGallery::postingBanned();
		$minutes = (int) SkullGallery::setting('mg_comment_edit_minutes', 0);
		if (!SkullGallery::canManageAlbum($album) && !($own && ($minutes === 0 || time() - $c['created'] < $minutes * 60)))
			SkullGallery::fail('mg_err_permission');

		if (isset($_POST['save']))
		{
			checkSession();
			$raw = trim((string) self::post('body'));
			if ($smcFunc['htmltrim']($raw) === '')
				fatal_lang_error('mg_err_comment_empty', false);
			$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_comments SET body = {string:b}, modified = {int:now} WHERE id_comment = {int:id}',
				array('b' => self::cleanBbc($raw, 10000), 'now' => time(), 'id' => $c['id_comment']));
			redirectexit('action=media;sa=view;id=' . $media['id_media'] . '#c' . $c['id_comment']);
		}

		$context['mg_comment_edit'] = array('id' => $c['id_comment'], 'body' => un_preparsecode($c['body']), 'media' => $media['id_media'], 'title' => $media['title']);
		$context['page_title'] = $txt['mg_edit_comment'];
		$context['sub_template'] = 'mg_comment_edit';
	}

	public static function commentDelete()
	{
		global $smcFunc;

		checkSession('request');

		$c = self::loadComment(isset($_REQUEST['comment']) ? (int) $_REQUEST['comment'] : 0);
		if (empty($c))
			SkullGallery::fail('mg_err_no_comment', 404);
		$media = self::requireMedia($c['id_media']);

		$own = SkullGallery::me() > 0 && $c['id_member'] === SkullGallery::me() && allowedTo('mg_manage_own');
		if (!$own && !SkullGallery::canEditMedia($media))
			SkullGallery::fail('mg_err_permission');

		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_comments WHERE id_comment = {int:id}', array('id' => $c['id_comment']));
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_reports WHERE type = {string:t} AND id_item = {int:id}', array('t' => 'comment', 'id' => $c['id_comment']));
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mentions WHERE content_type = {string:t} AND content_id = {int:id}', array('t' => 'mgc', 'id' => $c['id_comment'], 'db_error_skip' => true));
		self::recountComments($media['id_media']);

		self::done('action=media;sa=view;id=' . $media['id_media'] . '#comments');
	}

	/* ------------------------------------------------------------------
	 * Ratings, favourites, follows
	 * ---------------------------------------------------------------- */

	public static function rate()
	{
		global $smcFunc;

		$_REQUEST['xml'] = 1;
		checkSession();
		isAllowedTo('mg_rate');
		is_not_guest();

		$media = self::requireMedia((int) self::post('id', 0));
		if (!$media['approved'] || ($media['id_member'] === SkullGallery::me() && !SkullGallery::setting('mg_rate_own', 0)))
			SkullGallery::jsonError('mg_err_rate_own');

		$rating = max(0, min(5, (int) self::post('rating', 0)));
		if ($rating === 0)
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_ratings WHERE id_media = {int:id} AND id_member = {int:me}', array('id' => $media['id_media'], 'me' => SkullGallery::me()));
		else
			$smcFunc['db_insert']('replace', '{db_prefix}mg_ratings',
				array('id_media' => 'int', 'id_member' => 'int', 'rating' => 'int', 'created' => 'int'),
				array($media['id_media'], SkullGallery::me(), $rating, time()), array('id_media', 'id_member'));

		$r = self::recountRating($media['id_media']);
		SkullGallery::json(array('ok' => true, 'average' => $r['avg'], 'count' => $r['count'], 'mine' => $rating));
	}

	public static function recountRating($id)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT COUNT(*), COALESCE(SUM(rating), 0) FROM {db_prefix}mg_ratings WHERE id_media = {int:id}', array('id' => (int) $id));
		list ($n, $sum) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$avg = $n > 0 ? (int) round($sum / $n * 100) : 0;
		$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET rating_sum = {int:s}, rating_count = {int:n}, rating_avg = {int:a} WHERE id_media = {int:id}',
			array('s' => (int) $sum, 'n' => (int) $n, 'a' => $avg, 'id' => (int) $id));

		return array('avg' => round($avg / 100, 1), 'count' => (int) $n);
	}

	public static function favorite()
	{
		global $smcFunc;

		$_REQUEST['xml'] = 1;
		checkSession();
		is_not_guest();

		$media = self::requireMedia((int) self::post('id', 0));

		$request = $smcFunc['db_query']('', 'SELECT 1 FROM {db_prefix}mg_favorites WHERE id_media = {int:id} AND id_member = {int:me}', array('id' => $media['id_media'], 'me' => SkullGallery::me()));
		$has = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);

		if ($has)
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_favorites WHERE id_media = {int:id} AND id_member = {int:me}', array('id' => $media['id_media'], 'me' => SkullGallery::me()));
		else
			$smcFunc['db_insert']('ignore', '{db_prefix}mg_favorites', array('id_media' => 'int', 'id_member' => 'int', 'created' => 'int'), array($media['id_media'], SkullGallery::me(), time()), array('id_media', 'id_member'));

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}mg_media
			SET num_favorites = (SELECT COUNT(*) FROM {db_prefix}mg_favorites AS f WHERE f.id_media = {int:id})
			WHERE id_media = {int:id}',
			array('id' => $media['id_media'])
		);
		$m = SkullGallery::loadMedia($media['id_media'], false);

		SkullGallery::json(array('ok' => true, 'favorite' => !$has, 'count' => $m['num_favorites']));
	}

	public static function follow()
	{
		global $smcFunc;

		$_REQUEST['xml'] = 1;
		checkSession();
		is_not_guest();

		$type = self::post('type') === 'member' ? SkullGallery::FOLLOW_MEMBER : SkullGallery::FOLLOW_ALBUM;
		$target = (int) self::post('target', 0);

		if ($type === SkullGallery::FOLLOW_ALBUM)
		{
			$album = SkullGallery::album($target);
			if (empty($album) || SkullGallery::canSeeAlbum($album) !== true)
				SkullGallery::jsonError('mg_err_no_album', 404);
		}
		elseif ($target <= 0 || $target === SkullGallery::me())
			SkullGallery::jsonError('mg_err_no_member', 404);

		$request = $smcFunc['db_query']('', 'SELECT 1 FROM {db_prefix}mg_follows WHERE id_member = {int:me} AND type = {int:type} AND id_target = {int:t}',
			array('me' => SkullGallery::me(), 'type' => $type, 't' => $target));
		$has = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);

		if ($has)
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_follows WHERE id_member = {int:me} AND type = {int:type} AND id_target = {int:t}',
				array('me' => SkullGallery::me(), 'type' => $type, 't' => $target));
		else
			$smcFunc['db_insert']('ignore', '{db_prefix}mg_follows', array('id_member' => 'int', 'type' => 'int', 'id_target' => 'int', 'created' => 'int'),
				array(SkullGallery::me(), $type, $target, time()), array('id_member', 'type', 'id_target'));

		SkullGallery::json(array('ok' => true, 'following' => !$has));
	}

	/* ------------------------------------------------------------------
	 * Area tags (notes)
	 * ---------------------------------------------------------------- */

	public static function note()
	{
		global $smcFunc, $txt;

		$_REQUEST['xml'] = 1;
		checkSession();
		is_not_guest();

		$media = self::requireMedia((int) self::post('id', 0));
		$canEdit = SkullGallery::canEditMedia($media);
		if ($media['type'] !== 'image' || !$media['approved'] || (!$canEdit && !allowedTo('mg_tag_members')))
			SkullGallery::jsonError('mg_err_permission', 403);

		$box = array();
		foreach (array('x', 'y', 'w', 'h') as $k)
			$box[$k] = max(0, min(1000, (int) round((float) self::post($k, 0) * 10)));
		if ($box['w'] < 10 || $box['h'] < 10)
			SkullGallery::jsonError('mg_err_note_small');
		$box['w'] = min($box['w'], 1000 - $box['x']);
		$box['h'] = min($box['h'], 1000 - $box['y']);

		$name = trim((string) self::post('name'));
		if ($name === '')
			SkullGallery::jsonError('mg_err_note_name');

		$memberId = 0;
		$label = '';
		$request = $smcFunc['db_query']('', '
			SELECT id_member, real_name FROM {db_prefix}members
			WHERE real_name = {string:n} OR member_name = {string:n}
			LIMIT 1',
			array('n' => $smcFunc['htmlspecialchars']($name))
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		if ($row)
		{
			if (!allowedTo('mg_tag_members') && !$canEdit)
				SkullGallery::jsonError('mg_err_permission', 403);
			$memberId = (int) $row['id_member'];

			// Members who've ignored the tagger can't be tagged by them.
			$request = $smcFunc['db_query']('', 'SELECT pm_ignore_list FROM {db_prefix}members WHERE id_member = {int:m}', array('m' => $memberId));
			list ($ignore) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			if ($ignore !== '' && ($ignore === '*' || in_array(SkullGallery::me(), array_map('intval', explode(',', $ignore)), true)))
				SkullGallery::jsonError('mg_err_note_ignored', 403);

			$request = $smcFunc['db_query']('', 'SELECT 1 FROM {db_prefix}mg_notes WHERE id_media = {int:id} AND id_member = {int:m}', array('id' => $media['id_media'], 'm' => $memberId));
			$dup = $smcFunc['db_num_rows']($request) > 0;
			$smcFunc['db_free_result']($request);
			if ($dup)
				SkullGallery::jsonError('mg_err_note_dup');
		}
		elseif ($canEdit)
			$label = self::cleanText($name, 100);
		else
			SkullGallery::jsonError('mg_err_no_member', 404);

		$id = (int) $smcFunc['db_insert']('insert', '{db_prefix}mg_notes',
			array('id_media' => 'int', 'id_member' => 'int', 'label' => 'string-100', 'x' => 'int', 'y' => 'int', 'w' => 'int', 'h' => 'int', 'added_by' => 'int', 'created' => 'int'),
			array($media['id_media'], $memberId, $label, $box['x'], $box['y'], $box['w'], $box['h'], SkullGallery::me(), time()),
			array('id_note'), 1
		);

		if ($memberId > 0)
			SkullGallery::alert(array($memberId), 'tag', $media);

		SkullGallery::json(array(
			'ok' => true,
			'note' => array('id' => $id, 'label' => $row ? $row['real_name'] : $label, 'href' => $memberId ? $GLOBALS['scripturl'] . '?action=profile;u=' . $memberId : '',
				'x' => $box['x'] / 10, 'y' => $box['y'] / 10, 'w' => $box['w'] / 10, 'h' => $box['h'] / 10, 'can_remove' => true),
		));
	}

	public static function noteDelete()
	{
		global $smcFunc;

		$_REQUEST['xml'] = 1;
		checkSession();
		is_not_guest();

		$request = $smcFunc['db_query']('', 'SELECT id_note, id_media, id_member, added_by FROM {db_prefix}mg_notes WHERE id_note = {int:id}', array('id' => (int) self::post('note', 0)));
		$note = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);
		if (empty($note))
			SkullGallery::jsonError('mg_err_no_media', 404);

		$media = self::requireMedia((int) $note['id_media']);
		$me = SkullGallery::me();
		if (!SkullGallery::canEditMedia($media) && (int) $note['id_member'] !== $me && (int) $note['added_by'] !== $me)
			SkullGallery::jsonError('mg_err_permission', 403);

		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_notes WHERE id_note = {int:id}', array('id' => (int) $note['id_note']));
		SkullGallery::json(array('ok' => true));
	}

	/* ------------------------------------------------------------------
	 * Reports
	 * ---------------------------------------------------------------- */

	public static function report()
	{
		global $context, $txt, $smcFunc, $sourcedir;

		is_not_guest();

		$type = isset($_REQUEST['comment']) ? 'comment' : 'media';
		if ($type === 'comment')
		{
			$c = self::loadComment((int) $_REQUEST['comment']);
			if (empty($c))
				SkullGallery::fail('mg_err_no_comment', 404);
			$media = self::requireMedia($c['id_media']);
			$item = $c['id_comment'];
		}
		else
		{
			$media = self::requireMedia(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0);
			$item = $media['id_media'];
		}

		if (isset($_POST['reason']))
		{
			checkSession();
			$reason = self::cleanText($_POST['reason'], 255);
			if ($reason === '')
				fatal_lang_error('mg_err_report_reason', false);

			// One open report per member per item.
			$request = $smcFunc['db_query']('', 'SELECT 1 FROM {db_prefix}mg_reports WHERE type = {string:t} AND id_item = {int:i} AND id_member = {int:me} AND closed = {int:no}',
				array('t' => $type, 'i' => $item, 'me' => SkullGallery::me(), 'no' => 0));
			$dup = $smcFunc['db_num_rows']($request) > 0;
			$smcFunc['db_free_result']($request);

			if (!$dup)
			{
				$smcFunc['db_insert']('insert', '{db_prefix}mg_reports',
					array('type' => 'string-10', 'id_item' => 'int', 'id_member' => 'int', 'reason' => 'string-255', 'created' => 'int'),
					array($type, $item, SkullGallery::me(), $reason, time()), array('id_report'));

				require_once($sourcedir . '/Subs-Members.php');
				SkullGallery::alert(membersAllowedTo('mg_moderate'), 'report', $media, array('reason' => $reason));
			}

			$_SESSION['mg_notice'] = 'mg_report_sent';
			redirectexit('action=media;sa=view;id=' . $media['id_media']);
		}

		$context['mg_report'] = array('type' => $type, 'item' => $item, 'media' => $media['id_media'], 'title' => $media['title'] !== '' ? $media['title'] : $txt['mg_untitled']);
		$context['page_title'] = $txt['mg_report'];
		$context['sub_template'] = 'mg_report';
	}

	/* ------------------------------------------------------------------
	 * Collections
	 * ---------------------------------------------------------------- */

	public static function collectionEdit()
	{
		global $context, $txt, $smcFunc, $sourcedir;

		is_not_guest();
		require_once(__DIR__ . '/SkullGallery-Browse.php');
		require_once($sourcedir . '/Subs-Post.php');

		$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
		$c = $id > 0 ? SkullGalleryBrowse::loadCollection($id) : null;
		if ($id > 0 && (empty($c) || ((int) $c['id_member'] !== SkullGallery::me() && !SkullGallery::isStaff())))
			SkullGallery::fail('mg_err_permission');
		if (SkullGallery::postingBanned())
			SkullGallery::fail('mg_err_permission');

		if (isset($_POST['save']))
		{
			checkSession();
			$title = self::cleanText(self::post('title'), 255);
			if ($title === '')
				fatal_lang_error('mg_err_collection_title', false);
			$privacy = max(0, min(2, (int) self::post('privacy', 0)));
			$desc = self::cleanBbc(self::post('description'), 5000);

			if ($c)
			{
				$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_collections SET title = {string:t}, description = {string:d}, privacy = {int:p}, updated = {int:now} WHERE id_collection = {int:id}',
					array('t' => $title, 'd' => $desc, 'p' => $privacy, 'now' => time(), 'id' => (int) $c['id_collection']));
				$id = (int) $c['id_collection'];
			}
			else
				$id = (int) $smcFunc['db_insert']('insert', '{db_prefix}mg_collections',
					array('id_member' => 'int', 'title' => 'string-255', 'description' => 'string', 'privacy' => 'int', 'created' => 'int', 'updated' => 'int'),
					array(SkullGallery::me(), $title, $desc, $privacy, time(), time()), array('id_collection'), 1);

			redirectexit('action=media;sa=collection;id=' . $id);
		}

		$context['mg_collection_form'] = array(
			'id' => $c ? (int) $c['id_collection'] : 0,
			'title' => $c ? $c['title'] : '',
			'description' => $c ? un_preparsecode($c['description']) : '',
			'privacy' => $c ? (int) $c['privacy'] : 0,
		);
		$context['linktree'][] = array('url' => SkullGallery::url('sa=collections'), 'name' => $txt['mg_collections']);
		$context['page_title'] = $c ? $txt['mg_edit_collection'] : $txt['mg_new_collection'];
		$context['sub_template'] = 'mg_collection_form';
	}

	public static function collectionAdd()
	{
		global $smcFunc;

		$_REQUEST['xml'] = 1;
		checkSession();
		is_not_guest();

		$media = self::requireMedia((int) self::post('id', 0));
		$cid = (int) self::post('collection', 0);
		$newTitle = self::cleanText(self::post('new_title'), 255);

		if ($cid === 0 && $newTitle !== '')
			$cid = (int) $smcFunc['db_insert']('insert', '{db_prefix}mg_collections',
				array('id_member' => 'int', 'title' => 'string-255', 'description' => 'string', 'privacy' => 'int', 'created' => 'int', 'updated' => 'int'),
				array(SkullGallery::me(), $newTitle, '', 0, time(), time()), array('id_collection'), 1);

		$request = $smcFunc['db_query']('', 'SELECT id_member, title FROM {db_prefix}mg_collections WHERE id_collection = {int:c}', array('c' => $cid));
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);
		if (empty($row) || (int) $row['id_member'] !== SkullGallery::me())
			SkullGallery::jsonError('mg_err_no_collection', 404);

		$request = $smcFunc['db_query']('', 'SELECT 1 FROM {db_prefix}mg_collection_items WHERE id_collection = {int:c} AND id_media = {int:m}', array('c' => $cid, 'm' => $media['id_media']));
		$has = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);

		if ($has)
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_collection_items WHERE id_collection = {int:c} AND id_media = {int:m}', array('c' => $cid, 'm' => $media['id_media']));
		else
			$smcFunc['db_insert']('ignore', '{db_prefix}mg_collection_items', array('id_collection' => 'int', 'id_media' => 'int', 'added' => 'int'), array($cid, $media['id_media'], time()), array('id_collection', 'id_media'));

		self::recountCollections(array($cid));
		$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_collections SET updated = {int:now} WHERE id_collection = {int:c}', array('now' => time(), 'c' => $cid));

		SkullGallery::json(array('ok' => true, 'collection' => $cid, 'title' => $row['title'], 'added' => !$has));
	}

	public static function collectionDelete()
	{
		global $smcFunc;

		checkSession('request');
		is_not_guest();
		require_once(__DIR__ . '/SkullGallery-Browse.php');

		$c = SkullGalleryBrowse::loadCollection(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0);
		if (empty($c) || ((int) $c['id_member'] !== SkullGallery::me() && !SkullGallery::isStaff()))
			SkullGallery::fail('mg_err_permission');

		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_collection_items WHERE id_collection = {int:c}', array('c' => (int) $c['id_collection']));
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mg_collections WHERE id_collection = {int:c}', array('c' => (int) $c['id_collection']));

		redirectexit('action=media;sa=collections');
	}

	/* ------------------------------------------------------------------
	 * AI suggestions
	 * ---------------------------------------------------------------- */

	public static function aiSuggest()
	{
		global $txt;

		$_REQUEST['xml'] = 1;
		checkSession();
		is_not_guest();
		require_once(__DIR__ . '/SkullGallery-Integrations.php');

		$info = array(
			'filename' => (string) self::post('filename'),
			'title' => (string) self::post('title'),
			'description' => (string) self::post('description'),
			'tags' => (string) self::post('tags'),
			'type' => (string) self::post('type', 'image'),
		);

		$id = (int) self::post('id', 0);
		if ($id > 0)
		{
			$media = self::requireMedia($id, true);
			$exif = $media['exif'] !== '' ? json_decode($media['exif'], true) : array();
			$info['filename'] = $media['original_name'];
			$info['type'] = $media['type'];
			$info['camera'] = is_array($exif) ? trim((isset($exif['make']) ? $exif['make'] . ' ' : '') . (isset($exif['model']) ? $exif['model'] : '')) : '';
			$info['taken'] = $media['taken'] ? gmdate('j F Y', $media['taken']) : '';
			$album = SkullGallery::album($media['id_album']);
		}
		else
		{
			isAllowedTo('mg_upload');
			$album = SkullGallery::album((int) self::post('album', 0));
		}
		if (!empty($album) && SkullGallery::canSeeAlbum($album) === true)
			$info['album'] = un_htmlspecialchars($album['title']);

		$r = SkullGalleryIntegrations::aiSuggest($info);
		if (!is_array($r))
			SkullGallery::jsonError($r, 400);

		SkullGallery::json(array('ok' => true) + $r);
	}
}
