<?php

/**
 * Skull Gallery for SMF 2.1 - importers
 *
 *  - SMF Gallery Lite / Pro (SMFHacks): categories, member categories,
 *    pictures, keywords, comments, ratings and favourites. Files are copied,
 *    never moved, so the old gallery keeps working until you remove it.
 *    The importer remembers what it has done and can be run again safely.
 *  - A folder on the server, into any album.
 *
 * @package SkullGallery
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

class SkullGalleryImport
{
	const SOURCE = 'smfgallery';

	protected static $columns = array();

	/* ------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------- */

	protected static function tableExists($name)
	{
		global $smcFunc, $db_prefix;

		db_extend();
		$real = preg_replace('~^(?:`[^`]+`|[^.]+)\.~', '', $db_prefix) . $name;
		$tables = $smcFunc['db_list_tables'](false, $real);
		foreach ((array) $tables as $t)
			if (strcasecmp($t, $real) === 0)
				return true;
		return false;
	}

	/**
	 * Lower-case column name => real column name.
	 */
	protected static function columns($table)
	{
		global $smcFunc;

		if (isset(self::$columns[$table]))
			return self::$columns[$table];

		db_extend('packages');
		$out = array();
		foreach ((array) $smcFunc['db_list_columns']('{db_prefix}' . $table, false) as $c)
			$out[strtolower($c)] = $c;
		return self::$columns[$table] = $out;
	}

	protected static function val(array $row, array $names, $default = null)
	{
		$lower = array_change_key_case($row, CASE_LOWER);
		foreach ($names as $n)
			if (array_key_exists($n, $lower) && $lower[$n] !== null)
				return $lower[$n];
		return $default;
	}

	protected static function mapGet($type, $old, $source = self::SOURCE)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT new_id FROM {db_prefix}mg_import_map WHERE source = {string:s} AND type = {string:t} AND old_id = {int:o}',
			array('s' => $source, 't' => $type, 'o' => (int) $old));
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		return $row ? (int) $row[0] : 0;
	}

	protected static function mapPut($type, $old, $new, $source = self::SOURCE)
	{
		global $smcFunc;

		$smcFunc['db_insert']('replace', '{db_prefix}mg_import_map',
			array('source' => 'string-20', 'type' => 'string-10', 'old_id' => 'int', 'new_id' => 'int'),
			array($source, $type, (int) $old, (int) $new), array('source', 'type', 'old_id'));
	}

	protected static function oldPath()
	{
		global $modSettings, $boarddir;

		foreach (array('gallery_path', 'gallery_upload_path') as $k)
			if (!empty($modSettings[$k]) && is_dir($modSettings[$k]))
				return rtrim($modSettings[$k], '/\\') . '/';
		if (is_dir($boarddir . '/gallery'))
			return $boarddir . '/gallery/';
		return '';
	}

	protected static function continueLater($do, $percent, array $extra = array())
	{
		global $context, $txt;

		$context['continue_get_data'] = '?action=admin;area=skullgallery;sa=import;do=' . $do . ';' . $context['session_var'] . '=' . $context['session_id'];
		$context['continue_post_data'] = '';
		foreach ($extra as $k => $v)
			$context['continue_post_data'] .= '<input type="hidden" name="' . $k . '" value="' . SkullGallery::esc($v) . '">';
		$context['continue_percent'] = max(0, min(99, (int) $percent));
		$context['continue_countdown'] = 1;
		$context['page_title'] = $txt['mg_tab_import'];
		$context['sub_template'] = 'not_done';
	}

	/* ------------------------------------------------------------------
	 * SMF Gallery (SMFHacks)
	 * ---------------------------------------------------------------- */

	public static function detectSmfGallery()
	{
		global $smcFunc;

		if (!self::tableExists('gallery_pic'))
			return null;

		$counts = array();
		foreach (array('gallery_pic' => 'pics', 'gallery_cat' => 'cats', 'gallery_comment' => 'comments', 'gallery_usercat' => 'usercats') as $t => $k)
		{
			$counts[$k] = 0;
			if (!self::tableExists($t))
				continue;
			$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}' . $t, array());
			list ($counts[$k]) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
		}

		$path = self::oldPath();
		$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}mg_import_map WHERE source = {string:s} AND type = {string:t} AND new_id > {int:zero}', array('s' => self::SOURCE, 't' => 'pic', 'zero' => 0));
		list ($done) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		return $counts + array('path' => $path, 'path_ok' => $path !== '', 'imported' => (int) $done);
	}

	public static function smfGalleryStep()
	{
		global $smcFunc, $txt;

		@set_time_limit(300);
		$info = self::detectSmfGallery();
		if ($info === null)
			fatal_lang_error('mg_err_import_none', false);

		if (!$info['path_ok'])
			fatal_lang_error('mg_import_smfg_nopath', false);

		$step = isset($_REQUEST['step']) ? (string) $_REQUEST['step'] : 'albums';

		if ($step === 'albums')
		{
			self::importAlbums();
			$_REQUEST['step'] = 'media';
			self::continueLater('smfgallery;step=media;last=0', 5);
			return;
		}

		if ($step === 'media')
		{
			$last = isset($_REQUEST['last']) ? (int) $_REQUEST['last'] : 0;
			$next = self::importMedia($last, 20, $info['path']);
			if ($next !== null)
			{
				$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}gallery_pic WHERE ' . self::idCol('gallery_pic', 'id_picture') . ' <= {int:n}', array('n' => $next));
				list ($done) = $smcFunc['db_fetch_row']($request);
				$smcFunc['db_free_result']($request);
				self::continueLater('smfgallery;step=media;last=' . $next, 5 + 85 * $done / max(1, $info['pics']));
				return;
			}
			self::continueLater('smfgallery;step=comments;last=0', 90);
			return;
		}

		if ($step === 'comments')
		{
			$last = isset($_REQUEST['last']) ? (int) $_REQUEST['last'] : 0;
			$next = self::tableExists('gallery_comment') ? self::importComments($last, 500) : null;
			if ($next !== null)
			{
				self::continueLater('smfgallery;step=comments;last=' . $next, 92);
				return;
			}
			self::importExtras();

			require_once(__DIR__ . '/SkullGallery-Admin.php');
			SkullGalleryAdmin::recountAll();

			$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}mg_import_map WHERE source = {string:s} AND type = {string:t} AND new_id > {int:zero}', array('s' => self::SOURCE, 't' => 'pic', 'zero' => 0));
			list ($n) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);

			$failed = isset($_SESSION['mg_import_failed']) ? (int) $_SESSION['mg_import_failed'] : 0;
			unset($_SESSION['mg_import_failed']);
			$_SESSION['mg_import_result'] = sprintf($txt['mg_import_done'], (int) $n, $failed);
			redirectexit('action=admin;area=skullgallery;sa=import');
		}
	}

	protected static function idCol($table, $name)
	{
		$cols = self::columns($table);
		return isset($cols[$name]) ? $cols[$name] : $name;
	}

	protected static function importAlbums()
	{
		global $smcFunc, $txt;

		$_SESSION['mg_import_failed'] = 0;

		// Site categories.
		if (self::tableExists('gallery_cat'))
		{
			$rows = array();
			$request = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}gallery_cat', array());
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$rows[] = $row;
			$smcFunc['db_free_result']($request);

			foreach ($rows as $row)
			{
				$old = (int) self::val($row, array('id_cat'));
				if ($old <= 0 || self::mapGet('cat', $old))
					continue;
				$new = (int) $smcFunc['db_insert']('insert', '{db_prefix}mg_albums',
					array('title' => 'string-255', 'description' => 'string', 'privacy' => 'int', 'upload_mode' => 'int', 'allow_comments' => 'int', 'sort_order' => 'int', 'created' => 'int', 'updated' => 'int'),
					array(htmlspecialchars((string) self::val($row, array('title'), 'Album'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false), htmlspecialchars((string) self::val($row, array('description'), ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false), SkullGallery::PRIV_PRIVATE, SkullGallery::UP_STAFF, 1, (int) self::val($row, array('roworder'), 0), time(), time()),
					array('id_album'), 1);
				self::mapPut('cat', $old, $new);
			}
			foreach ($rows as $row)
			{
				$parent = (int) self::val($row, array('id_parent', 'parent'), 0);
				if ($parent > 0 && ($np = self::mapGet('cat', $parent)) && ($nc = self::mapGet('cat', (int) self::val($row, array('id_cat')))))
					$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_albums SET id_parent = {int:p} WHERE id_album = {int:a}', array('p' => $np, 'a' => $nc));
			}
		}

		// Member categories (Pro).
		if (self::tableExists('gallery_usercat'))
		{
			$rows = array();
			$request = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}gallery_usercat', array());
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$rows[] = $row;
			$smcFunc['db_free_result']($request);

			foreach ($rows as $row)
			{
				$old = (int) self::val($row, array('user_id_cat', 'id_usercat', 'id_cat'));
				if ($old <= 0 || self::mapGet('ucat', $old))
					continue;
				$new = (int) $smcFunc['db_insert']('insert', '{db_prefix}mg_albums',
					array('id_owner' => 'int', 'title' => 'string-255', 'description' => 'string', 'privacy' => 'int', 'allow_comments' => 'int', 'sort_order' => 'int', 'created' => 'int', 'updated' => 'int'),
					array((int) self::val($row, array('id_member'), 0), htmlspecialchars((string) self::val($row, array('title'), 'Album'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false), htmlspecialchars((string) self::val($row, array('description'), ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false), SkullGallery::PRIV_PRIVATE, 1, (int) self::val($row, array('roworder'), 0), time(), time()),
					array('id_album'), 1);
				self::mapPut('ucat', $old, $new);
			}
			foreach ($rows as $row)
			{
				$parent = (int) self::val($row, array('id_parent', 'parent'), 0);
				if ($parent > 0 && ($np = self::mapGet('ucat', $parent)) && ($nc = self::mapGet('ucat', (int) self::val($row, array('user_id_cat', 'id_usercat', 'id_cat')))))
					$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_albums SET id_parent = {int:p} WHERE id_album = {int:a}', array('p' => $np, 'a' => $nc));
			}
		}

		// Somewhere for uncategorised pictures.
		if (!self::mapGet('cat', 0))
		{
			loadLanguage('SkullGallery');
			$new = (int) $smcFunc['db_insert']('insert', '{db_prefix}mg_albums',
				array('title' => 'string-255', 'description' => 'string', 'privacy' => 'int', 'upload_mode' => 'int', 'allow_comments' => 'int', 'created' => 'int', 'updated' => 'int'),
				array($txt['mg_import_album'], '', SkullGallery::PRIV_PRIVATE, SkullGallery::UP_STAFF, 1, time(), time()), array('id_album'), 1);
			self::mapPut('cat', 0, $new);
		}

		SkullGallery::flushAlbums();
	}

	/**
	 * @return int|null last id processed, or null when finished
	 */
	protected static function importMedia($last, $limit, $path)
	{
		global $smcFunc;

		require_once(__DIR__ . '/SkullGallery-Image.php');
		require_once(__DIR__ . '/SkullGallery-Manage.php');

		$idCol = self::idCol('gallery_pic', 'id_picture');
		$rows = array();
		$request = $smcFunc['db_query']('', '
			SELECT * FROM {db_prefix}gallery_pic
			WHERE ' . $idCol . ' > {int:last}
			ORDER BY ' . $idCol . '
			LIMIT {int:limit}',
			array('last' => (int) $last, 'limit' => (int) $limit)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = $row;
		$smcFunc['db_free_result']($request);

		if (empty($rows))
			return null;

		$names = array();
		$members = array();
		foreach ($rows as $row)
			$members[] = (int) self::val($row, array('id_member'), 0);
		$members = array_filter(array_unique($members));
		if (!empty($members))
		{
			$request = $smcFunc['db_query']('', 'SELECT id_member, real_name FROM {db_prefix}members WHERE id_member IN ({array_int:m})', array('m' => $members));
			while ($r = $smcFunc['db_fetch_assoc']($request))
				$names[(int) $r['id_member']] = $r['real_name'];
			$smcFunc['db_free_result']($request);
		}

		$root = $path === '' ? false : realpath($path);
		$lastId = $last;
		foreach ($rows as $row)
		{
			$old = (int) self::val($row, array('id_picture'));
			$lastId = $old;
			if (self::mapGet('pic', $old))
				continue;

			$ucat = (int) self::val($row, array('user_id_cat'), 0);
			$albumId = $ucat > 0 ? self::mapGet('ucat', $ucat) : 0;
			if (!$albumId)
				$albumId = self::mapGet('cat', (int) self::val($row, array('id_cat'), 0));
			if (!$albumId)
				$albumId = self::mapGet('cat', 0);
			$album = SkullGallery::album($albumId);

			$filename = (string) self::val($row, array('filename'), '');
			$memberId = (int) self::val($row, array('id_member'), 0);
			$file = '';
			foreach (array($path . $filename, $path . $memberId . '/' . $filename, $path . 'user_' . $memberId . '/' . $filename) as $candidate)
				if ($root !== false && $filename !== '' && ($resolved = realpath($candidate)) !== false
					&& strpos($resolved, $root . DIRECTORY_SEPARATOR) === 0 && is_file($resolved))
				{
					$file = $resolved;
					break;
				}

			if ($file === '' || empty($album))
			{
				$_SESSION['mg_import_failed'] = (isset($_SESSION['mg_import_failed']) ? $_SESSION['mg_import_failed'] : 0) + 1;
				continue;
			}

			$data = SkullGalleryImage::ingest($file, $filename, array('move' => false));
			if (!is_array($data))
			{
				$_SESSION['mg_import_failed'] = (isset($_SESSION['mg_import_failed']) ? $_SESSION['mg_import_failed'] : 0) + 1;
				continue;
			}

			$created = (int) self::val($row, array('date'), time());
			$new = SkullGalleryManage::insertMedia($album, $data, array(
				'title' => htmlspecialchars((string) self::val($row, array('title'), ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false),
				'description' => htmlspecialchars((string) self::val($row, array('description'), ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false),
				'original_name' => SkullGallery::esc(basename($filename)),
				'approved' => (int) self::val($row, array('approved'), 1) ? 1 : 0,
				'nsfw' => (int) self::val($row, array('mature'), 0) ? 1 : 0,
				'allow_download' => 1,
			), $memberId, isset($names[$memberId]) ? $names[$memberId] : '', $created > 0 ? $created : time());

			$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET views = {int:v} WHERE id_media = {int:id}', array('v' => (int) self::val($row, array('views'), 0), 'id' => $new));

			$keywords = (string) self::val($row, array('keywords'), '');
			if ($keywords !== '')
				SkullGallery::setTags($new, SkullGallery::parseTags(str_replace(' ', ',', $keywords)));

			self::mapPut('pic', $old, $new);
		}

		return count($rows) < $limit ? null : $lastId;
	}

	protected static function importComments($last, $limit)
	{
		global $smcFunc;

		$idCol = self::idCol('gallery_comment', 'id_comment');
		$rows = array();
		$request = $smcFunc['db_query']('', '
			SELECT * FROM {db_prefix}gallery_comment
			WHERE ' . $idCol . ' > {int:last}
			ORDER BY ' . $idCol . '
			LIMIT {int:limit}',
			array('last' => (int) $last, 'limit' => (int) $limit)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = $row;
		$smcFunc['db_free_result']($request);

		if (empty($rows))
			return null;

		$lastId = $last;
		$insert = array();
		foreach ($rows as $row)
		{
			$old = (int) self::val($row, array('id_comment'));
			$lastId = $old;
			if (self::mapGet('comment', $old))
				continue;
			$media = self::mapGet('pic', (int) self::val($row, array('id_picture'), 0));
			if (!$media)
				continue;

			$id = (int) $smcFunc['db_insert']('insert', '{db_prefix}mg_comments',
				array('id_media' => 'int', 'id_member' => 'int', 'poster_name' => 'string-80', 'body' => 'string', 'approved' => 'int', 'created' => 'int'),
				array($media, (int) self::val($row, array('id_member'), 0), htmlspecialchars((string) self::val($row, array('poster_name', 'membername'), ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false), htmlspecialchars((string) self::val($row, array('comment', 'body'), ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false), (int) self::val($row, array('approved'), 1) ? 1 : 0, (int) self::val($row, array('date'), time())),
				array('id_comment'), 1);
			self::mapPut('comment', $old, $id);
		}

		return count($rows) < $limit ? null : $lastId;
	}

	protected static function importExtras()
	{
		global $smcFunc;

		foreach (array('gallery_rating' => 'mg_ratings', 'gallery_favorites' => 'mg_favorites') as $from => $to)
		{
			if (!self::tableExists($from))
				continue;

			$request = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}' . $from, array());
			$rows = array();
			while ($row = $smcFunc['db_fetch_assoc']($request))
			{
				$media = self::mapGet('pic', (int) self::val($row, array('id_picture'), 0));
				$member = (int) self::val($row, array('id_member'), 0);
				if (!$media || !$member)
					continue;
				if ($to === 'mg_ratings')
					$rows[] = array($media, $member, max(1, min(5, (int) self::val($row, array('value', 'rating'), 0))), time());
				else
					$rows[] = array($media, $member, time());
			}
			$smcFunc['db_free_result']($request);

			foreach (array_chunk($rows, 500) as $chunk)
				if ($to === 'mg_ratings')
					$smcFunc['db_insert']('ignore', '{db_prefix}mg_ratings', array('id_media' => 'int', 'id_member' => 'int', 'rating' => 'int', 'created' => 'int'), $chunk, array('id_media', 'id_member'));
				else
					$smcFunc['db_insert']('ignore', '{db_prefix}mg_favorites', array('id_media' => 'int', 'id_member' => 'int', 'created' => 'int'), $chunk, array('id_media', 'id_member'));
		}
	}

	/* ------------------------------------------------------------------
	 * Topic attachments
	 * ---------------------------------------------------------------- */

	public static function attachmentBoards()
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT b.id_board, b.name, c.name AS category
			FROM {db_prefix}boards AS b
				INNER JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
			WHERE b.redirect = {string:empty}
			ORDER BY c.cat_order, b.board_order', array('empty' => ''));
		$boards = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$boards[$row['id_board']] = $row['category'] . ' / ' . $row['name'];
		$smcFunc['db_free_result']($request);
		return $boards;
	}

	// Both preview and import use the same approved posts, topics and original files.
	protected static function attachmentSource($topic)
	{
		return ' FROM {db_prefix}attachments AS a
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = a.id_msg)
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic AND t.id_board = m.id_board)
			WHERE a.attachment_type = 0 AND a.approved = 1 AND m.approved = 1 AND t.approved = 1
				AND m.id_board = {int:board} AND LOWER(a.fileext) IN ({array_string:extensions})'
			. ($topic ? ' AND t.id_topic = {int:topic}' : '');
	}

	public static function attachmentPreview()
	{
		global $context, $smcFunc, $txt;

		require_once(__DIR__ . '/SkullGallery-Image.php');
		$board = (int) ($_POST['board'] ?? 0);
		$topicInput = trim((string) ($_POST['topic'] ?? ''));
		if ($topicInput !== '' && (!ctype_digit($topicInput) || (int) $topicInput < 1))
			fatal_lang_error('mg_attach_bad_topic', false);
		$topic = (int) $topicInput;
		$boards = self::attachmentBoards();
		$album = SkullGallery::album((int) ($_POST['album'] ?? 0));
		if (!isset($boards[$board]) || empty($album))
			fatal_lang_error('mg_attach_bad_scope', false);

		$params = array('board' => $board, 'topic' => $topic, 'extensions' => SkullGalleryImage::extList('mg_image_ext'));
		$total = $last = 0;
		if ($params['extensions'])
		{
			$request = $smcFunc['db_query']('', 'SELECT COUNT(*), MAX(a.id_attach)' . self::attachmentSource($topic), $params);
			list ($total, $last) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
		}
		$job = bin2hex(random_bytes(16));
		$_SESSION['mg_attach_job'] = array('job' => $job, 'params' => $params, 'album' => $album['id_album'],
			'last' => 0, 'until' => (int) $last, 'total' => (int) $total, 'added' => 0, 'duplicate' => 0, 'failed' => 0);
		$context['mg_attach_preview'] = array('board' => $boards[$board], 'topic' => $topic, 'album' => $album['title'],
			'total' => (int) $total, 'job' => $job);
		$context['sub_template'] = 'mg_attachment_preview';
	}

	public static function attachmentStep()
	{
		global $smcFunc, $txt, $context;

		require_once(__DIR__ . '/SkullGallery-Image.php');
		require_once(__DIR__ . '/SkullGallery-Manage.php');
		if (empty($_SESSION['mg_attach_job']) || ($_POST['job'] ?? '') !== $_SESSION['mg_attach_job']['job'])
			fatal_lang_error('mg_attach_expired', false);
		$state = &$_SESSION['mg_attach_job'];
		$album = SkullGallery::album($state['album']);
		if (empty($album))
			fatal_lang_error('mg_err_no_album', false);

		$params = $state['params'];
		$source = self::attachmentSource($params['topic']);
		$ids = array();
		if ($state['until'])
		{
			$request = $smcFunc['db_query']('', 'SELECT a.id_attach' . $source . '
				AND a.id_attach > {int:last} AND a.id_attach <= {int:until}
				ORDER BY a.id_attach LIMIT 10', $params + array('last' => $state['last'], 'until' => $state['until']));
			while ($row = $smcFunc['db_fetch_row']($request))
				$ids[] = (int) $row[0];
			$smcFunc['db_free_result']($request);
		}
		foreach ($ids as $id)
		{
			// Serialize overlapping board/topic imports on the original attachment.
			$smcFunc['db_transaction']('begin');
			$data = null;
			try
			{
				$request = $smcFunc['db_query']('', 'SELECT a.filename, a.file_hash, a.id_folder, m.id_member,
					m.poster_name, m.poster_time, m.subject' . $source . ' AND a.id_attach = {int:id} FOR UPDATE',
					$params + array('id' => $id));
				$row = $smcFunc['db_fetch_assoc']($request);
				$smcFunc['db_free_result']($request);
				$result = 'failed';
				if (self::mapGet('photo', $id, 'smfattachments'))
					$result = 'duplicate';
				elseif ($row)
				{
					$dirs = $GLOBALS['modSettings']['attachmentUploadDir'];
					$folder = is_array($dirs) ? ($dirs[$row['id_folder']] ?? '') : $dirs;
					if ($folder !== '' && preg_match('~^[a-f0-9]{40}$~iD', $row['file_hash']))
					{
						$path = getAttachmentFilename($row['filename'], $id, $row['id_folder'], false, $row['file_hash']);
						$data = SkullGalleryImage::ingest($path, $row['filename'], array('move' => false));
					}
					if (is_array($data) && $data['type'] === 'image')
					{
						$new = SkullGalleryManage::insertMedia($album, $data, array('title' => $row['subject'],
							'original_name' => SkullGallery::esc($row['filename']), 'approved' => 1),
							$row['id_member'], $row['poster_name'], $row['poster_time']);
						self::mapPut('photo', $id, $new, 'smfattachments');
						$result = 'added';
					}
					elseif (is_array($data))
						SkullGalleryImage::deleteFiles($data);
				}
				$smcFunc['db_transaction']('commit');
			}
			catch (Throwable $error)
			{
				$smcFunc['db_transaction']('rollback');
				if (is_array($data))
					SkullGalleryImage::deleteFiles($data);
				throw $error;
			}
			$state[$result]++;
			$state['last'] = $id;
		}
		if (count($ids) === 10 && $state['last'] < $state['until'])
		{
			$processed = $state['added'] + $state['duplicate'] + $state['failed'];
			self::continueLater('attachments', 100 * $processed / max(1, $state['total']),
				array('job' => $state['job'], $context['session_var'] => $context['session_id']));
			return;
		}
		$_SESSION['mg_import_result'] = sprintf($txt['mg_attach_done'], $state['added'], $state['duplicate'], $state['failed']);
		unset($_SESSION['mg_attach_job']);
		redirectexit('action=admin;area=skullgallery;sa=import');
	}

	/* Server folder */
	public static function folderStep()
	{
		global $txt, $user_info;

		require_once(__DIR__ . '/SkullGallery-Image.php');
		require_once(__DIR__ . '/SkullGallery-Manage.php');
		@set_time_limit(300);

		// First request: build the file list.
		if (isset($_POST['folder']))
		{
			$input = trim((string) $_POST['folder']);
			$dir = $input === '' ? false : realpath($input);
			$storage = realpath(SkullGallery::storagePath());
			if ($dir === false || !is_dir($dir) || !is_readable($dir) || ($storage && strpos($dir . DIRECTORY_SEPARATOR, $storage . DIRECTORY_SEPARATOR) === 0))
				fatal_lang_error('mg_err_import_folder', false);

			$album = SkullGallery::album((int) $_POST['album']);
			if (empty($album))
				fatal_lang_error('mg_err_no_album', false);

			$files = array();
			$it = !empty($_POST['recursive'])
				? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS))
				: new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS);
			foreach ($it as $f)
			{
				if ($f->isLink() || !$f->isFile() || ($storage && strpos($f->getPathname(), $storage . DIRECTORY_SEPARATOR) === 0)
					|| SkullGalleryImage::typeForExt($f->getExtension()) === '')
					continue;
				$files[] = $f->getPathname();
				if (count($files) >= 10000)
					break;
			}
			sort($files);

			$_SESSION['mg_folder_import'] = array('files' => $files, 'pos' => 0, 'album' => $album['id_album'], 'ok' => 0, 'failed' => 0);
		}

		if (empty($_SESSION['mg_folder_import']))
			redirectexit('action=admin;area=skullgallery;sa=import');

		$state = &$_SESSION['mg_folder_import'];
		$album = SkullGallery::album($state['album']);
		if (empty($album))
		{
			unset($_SESSION['mg_folder_import']);
			fatal_lang_error('mg_err_no_album', false);
		}
		$total = count($state['files']);

		for ($i = 0; $i < 20 && $state['pos'] < $total; $i++, $state['pos']++)
		{
			$path = $state['files'][$state['pos']];
			$data = SkullGalleryImage::ingest($path, basename($path), array('move' => false));
			if (!is_array($data))
			{
				$state['failed']++;
				continue;
			}
			SkullGalleryManage::insertMedia($album, $data, array(
				'title' => SkullGalleryManage::titleFromFilename(basename($path)),
				'original_name' => SkullGallery::esc(basename($path)),
				'approved' => 1,
			), SkullGallery::me(), $user_info['name'], @filemtime($path) ?: time());
			$state['ok']++;
		}

		if ($state['pos'] < $total)
		{
			self::continueLater('folder', 100 * $state['pos'] / max(1, $total));
			return;
		}

		SkullGallery::recountAlbum($album['id_album']);
		$_SESSION['mg_import_result'] = sprintf($txt['mg_import_folder_done'], $state['ok'], $state['failed']);
		unset($_SESSION['mg_folder_import']);
		redirectexit('action=admin;area=skullgallery;sa=import');
	}
}
