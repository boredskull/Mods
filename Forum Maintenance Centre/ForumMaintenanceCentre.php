<?php
// Forum Maintenance Centre for SMF 2.1, by BoredSkull (https://boredskull.net). ISC licence.
// Only loaded in the administration centre and on the credits page.
if (!defined('SMF'))
	die('No direct access');

define('FMC_VERSION', '1.2.0');

function fmc_admin_areas(&$areas)
{
	global $txt;
	loadLanguage('ForumMaintenanceCentre');
	$areas['maintenance']['areas']['maintain']['subsections']['fmc'] = array($txt['fmc_tab'], 'admin_forum');
}

function fmc_maintenance(&$actions)
{
	$actions['fmc'] = array('function' => 'fmc_page', 'template' => 'fmc');
}

function fmc_credits()
{
	global $context, $txt;
	loadLanguage('ForumMaintenanceCentre');
	$context['credits_modifications'][] = sprintf($txt['fmc_credits'], FMC_VERSION, $txt['by']);
}

/** The checks that make sense on this forum. */
function fmc_checks()
{
	global $scripturl, $modSettings;
	$checks = array('attachments', 'attach_tags', 'links', 'quotes', 'images', 'bbc');
	// Pictures over http only matter on an https forum, and not when SMF's image proxy already serves them.
	if (stripos($scripturl, 'https://') !== 0 || !empty($GLOBALS['image_proxy_enabled']))
		unset($checks[4]);
	return array_values($checks);
}

function fmc_boards()
{
	global $smcFunc;
	$boards = array();
	$request = $smcFunc['db_query']('', '
		SELECT b.id_board, b.name, b.child_level, c.name AS cat_name
		FROM {db_prefix}boards AS b
			LEFT JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
		ORDER BY c.cat_order, b.board_order', array());
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$boards[(int) $row['id_board']] = $row;
	$smcFunc['db_free_result']($request);
	return $boards;
}

/** What to check, and how far along it is, from the form or from the page's own requests. */
function fmc_job()
{
	global $modSettings;
	$number = function ($key) { return isset($_POST[$key]) && is_scalar($_POST[$key]) ? max(0, (int) $_POST[$key]) : 0; };
	$asked = isset($_POST['checks']) ? $_POST['checks'] : array();
	$asked = is_array($asked) ? $asked : explode(',', (string) $asked);
	$job = array(
		'checks' => array_values(array_intersect(fmc_checks(), $asked)),
		'board' => $number('board'),
		'recycled' => $number('recycled') ? 1 : 0,
		'gentle' => $number('gentle') ? 1 : 0,
		'attach_at' => $number('attach_at'), 'attach_end' => $number('attach_end'),
		'post_at' => $number('post_at'), 'post_end' => $number('post_end'),
		'checked' => $number('checked'), 'found' => $number('found'),
	);
	if (!$job['checks'])
		return false;
	$job['skip'] = !$job['recycled'] && !empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']) && $job['board'] !== (int) $modSettings['recycle_board'] ? (int) $modSettings['recycle_board'] : 0;
	$job['posts'] = (bool) array_diff($job['checks'], array('attachments'));
	$job['files'] = in_array('attachments', $job['checks'], true);
	if (empty($_POST['going']))
	{
		// Stop at what exists now, so new posts don't make the scan longer.
		$job['attach_at'] = $job['post_at'] = $job['checked'] = $job['found'] = 0;
		$job['attach_end'] = $job['files'] ? fmc_highest('attachments', 'id_attach') : 0;
		$job['post_end'] = $job['posts'] ? fmc_highest('messages', 'id_msg') : 0;
	}
	return $job;
}
function fmc_highest($table, $column)
{
	global $smcFunc;
	$request = $smcFunc['db_query']('', 'SELECT MAX(' . $column . ') FROM {db_prefix}' . $table, array());
	list ($highest) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	return (int) $highest;
}

/**
 * Work for a second or two, then hand back what was found and where to carry on.
 * Going by time rather than by number of posts suits slow and fast servers alike.
 */
function fmc_run(&$job)
{
	@set_time_limit(60);
	$stop = microtime(true) + ($job['gentle'] ? 0.4 : 2);
	$issues = array();
	do
	{
		if ($job['attach_at'] < $job['attach_end'])
			$issues = array_merge($issues, fmc_scan_files($job));
		elseif ($job['post_at'] < $job['post_end'])
			$issues = array_merge($issues, fmc_scan_posts($job));
		$job['done'] = $job['attach_at'] >= $job['attach_end'] && $job['post_at'] >= $job['post_end'];
	}
	while (!$job['done'] && microtime(true) < $stop && count($issues) < 1000);
	$job['found'] += count($issues);
	$whole = $job['attach_end'] + $job['post_end'];
	$job['percent'] = $job['done'] || !$whole ? 100 : min(99, (int) floor(($job['attach_at'] + $job['post_at']) * 100 / $whole));
	return $issues;
}

function fmc_page()
{
	global $context, $txt, $modSettings, $user_info;

	isAllowedTo('admin_forum');
	loadLanguage('ForumMaintenanceCentre');

	$report = null;
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		$json = !empty($_POST['json']);
		if (checkSession('post', '', !$json) !== '')
			fmc_json(array('error' => $txt['fmc_failed']), 403);
		$job = fmc_job();
		if (!$job && $json)
			fmc_json(array('error' => $txt['fmc_invalid']), 400);
		if (!$job)
			fatal_lang_error('fmc_invalid', false);
		$issues = fmc_run($job);
		if ($job['done'])
			updateSettings(array('fmc_last' => json_encode(array('time' => time(), 'checked' => $job['checked'], 'found' => $job['found'], 'member' => (int) $user_info['id'], 'name' => $user_info['name'], 'board' => $job['board'], 'checks' => count($job['checks'])))));
		if ($json)
		{
			$out = array('issues' => $issues);
			foreach (array('attach_at', 'attach_end', 'post_at', 'post_end', 'checked', 'found', 'percent', 'done') as $key)
				$out[$key] = $job[$key];
			fmc_json($out, 200);
		}
		$report = array('job' => $job, 'issues' => $issues);
	}

	loadTemplate('ForumMaintenanceCentre');
	loadCSSFile('ForumMaintenanceCentre.css', array('default_theme' => true), 'fmc_css');
	loadJavaScriptFile('ForumMaintenanceCentre.js', array('default_theme' => true, 'defer' => true), 'fmc_js');
	if (!empty($context['admin_menu_name']))
		$context[$context['admin_menu_name']]['tab_data']['tabs']['fmc'] = array('description' => $txt['fmc_intro']);
	$context['fmc_report'] = $report;
	$context['fmc_boards'] = fmc_boards();
	$context['fmc_recycling'] = !empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']);
	$last = json_decode($modSettings['fmc_last'] ?? '', true);
	$context['fmc_last'] = is_array($last) ? $last : null;
}

function fmc_json($data, $status)
{
	while (ob_get_level() > 0)
		ob_end_clean();
	http_response_code($status);
	header('Content-Type: application/json; charset=UTF-8');
	header('Cache-Control: no-store, private');
	header('X-Content-Type-Options: nosniff');
	echo json_encode($data, defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : JSON_PARTIAL_OUTPUT_ON_ERROR);
	exit;
}

/** One finding. Names and subjects are stored as HTML; reports hold plain text. */
function fmc_issue($check, $row, $text, $label = null)
{
	$plain = function ($s) { return trim(html_entity_decode((string) $s, ENT_QUOTES, 'UTF-8')); };
	return array('check' => $check, 'msg' => (int) $row['id_msg'], 'topic' => (int) $row['id_topic'],
		'label' => $plain($label === null ? $row['subject'] : $label), 'who' => $plain($row['poster_name']), 'text' => $text);
}

/* Files */

function fmc_scan_files(&$job)
{
	global $smcFunc, $txt;
	$request = $smcFunc['db_query']('', '
		SELECT a.id_attach, a.id_folder, a.id_msg, a.filename, a.file_hash, a.size, m.id_msg AS found_msg, m.id_topic, m.id_board, m.poster_name
		FROM {db_prefix}attachments AS a
			LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = a.id_msg)
		WHERE a.id_attach > {int:at} AND a.id_attach <= {int:end}
			AND a.attachment_type = {int:normal} AND a.id_msg > {int:none}' . ($job['board'] ? '
			AND m.id_board = {int:board}' : '') . '
		ORDER BY a.id_attach
		LIMIT {int:limit}',
		array('at' => $job['attach_at'], 'end' => $job['attach_end'], 'normal' => 0, 'none' => 0, 'board' => $job['board'], 'limit' => 500));
	$issues = array();
	$rows = 0;
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$rows++;
		$job['attach_at'] = (int) $row['id_attach'];
		if ($job['skip'] && (int) $row['id_board'] === $job['skip'])
			continue;
		$job['checked']++;
		$text = empty($row['found_msg']) ? sprintf($txt['fmc_orphan'], $row['id_msg']) : fmc_file_problem($row);
		if (empty($row['found_msg']))
			$row['id_msg'] = 0;
		if ($text !== '')
			$issues[] = fmc_issue('attachments', $row, $text, $row['filename']);
	}
	$smcFunc['db_free_result']($request);
	if ($rows < 500)
		$job['attach_at'] = $job['attach_end'];
	return $issues;
}

function fmc_folder($id)
{
	global $modSettings, $smcFunc;
	static $folders = null, $usable = array();
	if ($folders === null)
	{
		$folders = $modSettings['attachmentUploadDir'] ?? '';
		if (is_string($folders) && $folders !== '' && ($folders[0] === '{' || $folders[0] === '['))
			$folders = json_decode($folders, true) ?: $folders;
	}
	$folder = is_array($folders) ? ($folders[$id] ?? '') : $folders;
	if (!isset($usable[$folder]))
		$usable[$folder] = $folder !== '' && is_dir($folder) && is_readable($folder) && (DIRECTORY_SEPARATOR !== '/' || is_executable($folder));
	return $usable[$folder] ? $folder : false;
}

function fmc_file_problem($row)
{
	global $txt;
	$folder = fmc_folder((int) $row['id_folder']);
	if ($folder === false)
		return sprintf($txt['fmc_folder'], $row['id_folder']);
	if (empty($row['file_hash']))
		return $txt['fmc_hash'];
	$file = $folder . '/' . (int) $row['id_attach'] . '_' . $row['file_hash'];
	if (!is_file($file . '.dat'))
		return is_file($file) ? $txt['fmc_no_dat'] : $txt['fmc_missing_file'];
	$size = (int) @filesize($file . '.dat');
	if ($size === 0)
		return $txt['fmc_empty_file'];
	if ((int) $row['size'] > 0 && $size !== (int) $row['size'])
		return sprintf($txt['fmc_size'], comma_format($size), comma_format($row['size']));
	return '';
}

/* Posts */

/** Which posts are worth reading for these checks. The database leaves the rest where they are. */
function fmc_worth_reading($checks)
{
	global $scripturl;
	$look = array();
	if (in_array('links', $checks, true))
		$look = array('%index.php%', '%' . strtolower(preg_replace('~^www\.~i', '', (string) parse_url($scripturl, PHP_URL_HOST))) . '%', '%[url=?%', '%[iurl=?%', '%[url]?%', '%[iurl]?%', '%url=&quot;?%');
	if (in_array('quotes', $checks, true))
		$look[] = '%[quote%link=%';
	if (in_array('attach_tags', $checks, true))
		$look[] = '%[attach%';
	if (in_array('images', $checks, true))
		$look[] = '%[img%http://%';
	if (in_array('bbc', $checks, true))
		$look[] = '%[/%';
	return $look;
}

function fmc_scan_posts(&$job)
{
	global $smcFunc;
	$look = fmc_worth_reading($job['checks']);
	$vars = array('at' => $job['post_at'], 'end' => $job['post_end'], 'board' => $job['board'], 'skip' => $job['skip'], 'limit' => 500, 'nothing' => '');
	$body = !empty($smcFunc['db_case_sensitive']) ? 'LOWER(m.body)' : 'm.body';
	$when = array();
	foreach ($look as $i => $like)
	{
		$when[] = $body . ' LIKE {string:look' . $i . '}';
		$vars['look' . $i] = $like;
	}
	$request = $smcFunc['db_query']('', '
		SELECT m.id_msg, m.id_topic, m.id_board, m.subject, m.poster_name, CASE WHEN ' . implode(' OR ', $when) . ' THEN m.body ELSE {string:nothing} END AS body
		FROM {db_prefix}messages AS m
		WHERE m.id_msg > {int:at} AND m.id_msg <= {int:end}' . ($job['board'] ? '
			AND m.id_board = {int:board}' : '') . '
		ORDER BY m.id_msg
		LIMIT {int:limit}', $vars);
	$posts = array();
	$rows = 0;
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$rows++;
		$job['post_at'] = (int) $row['id_msg'];
		if ($job['skip'] && (int) $row['id_board'] === $job['skip'])
			continue;
		$job['checked']++;
		if ($row['body'] !== '')
			$posts[] = $row;
	}
	$smcFunc['db_free_result']($request);
	if ($rows < 500)
		$job['post_at'] = $job['post_end'];
	return fmc_read_posts($posts, $job['checks']);
}

function fmc_read_posts($posts, $checks)
{
	global $txt;
	$checks = array_flip($checks);
	$known = isset($checks['bbc']) ? fmc_known_tags() : array();
	$refs = array();
	$need = array('topic' => array(), 'msg' => array(), 'board' => array(), 'member' => array(), 'attach' => array());
	$issues = array();
	foreach ($posts as $i => $post)
	{
		$text = fmc_strip_examples($post['body']);
		$found = array();
		if (isset($checks['links']))
			foreach (fmc_link_targets($text) as $ref)
				$found[] = array('links', $ref);
		if (isset($checks['quotes']))
			foreach (fmc_quote_targets($text) as $ref)
				$found[] = array('quotes', $ref);
		if (isset($checks['attach_tags']))
			foreach (fmc_attach_ids($text) as $id)
				$found[] = array('attach_tags', array('attach' => $id));
		foreach ($found as $item)
			foreach ($item[1] as $type => $id)
				$need[$type][$id] = true;
		$refs[$i] = $found;
	}
	$exists = array(
		'topic' => fmc_existing('topics', 'id_topic', $need['topic']),
		'msg' => fmc_existing('messages', 'id_msg', $need['msg'], 'id_topic'),
		'board' => fmc_existing('boards', 'id_board', $need['board']),
		'member' => fmc_existing('members', 'id_member', $need['member']),
		'attach' => fmc_existing('attachments', 'id_attach', $need['attach']),
	);
	foreach ($posts as $i => $post)
	{
		foreach ($refs[$i] as $item)
		{
			$problem = fmc_target_problem($item[0], $item[1], $exists);
			if ($problem !== '')
				$issues[] = fmc_issue($item[0], $post, $problem);
		}
		$text = isset($checks['images']) || isset($checks['bbc']) ? fmc_strip_examples($post['body']) : '';
		if (isset($checks['images']) && preg_match_all('~\[img[^\]]*\]\s*http://([^/\s\[\]]+)~i', $text, $m))
			foreach (array_count_values(array_map('strtolower', $m[1])) as $host => $times)
				$issues[] = fmc_issue('images', $post, sprintf($txt['fmc_http_image'], $times, $host));
		if (isset($checks['bbc']))
			foreach (fmc_unknown_tags($text, $known) as $tag)
				$issues[] = fmc_issue('bbc', $post, sprintf($txt['fmc_unknown'], $tag));
	}
	return $issues;
}

function fmc_target_problem($check, $ref, $exists)
{
	global $txt;
	if ($check === 'attach_tags')
		return isset($exists['attach'][$ref['attach']]) ? '' : sprintf($txt['fmc_dead_attach'], $ref['attach']);
	if ($check === 'quotes')
		return isset($exists['msg'][$ref['msg']]) ? '' : sprintf($txt['fmc_dead_quote'], $ref['msg']);
	if (isset($ref['topic']) && !isset($exists['topic'][$ref['topic']]))
		// The post may have moved to another topic, which makes this an easy one to put right.
		return isset($ref['msg'], $exists['msg'][$ref['msg']])
			? sprintf($txt['fmc_moved_topic'], $ref['topic'], $ref['msg'], $exists['msg'][$ref['msg']])
			: sprintf($txt['fmc_dead_topic'], $ref['topic']);
	if (isset($ref['msg']) && !isset($exists['msg'][$ref['msg']]))
		return sprintf($txt[isset($ref['topic']) ? 'fmc_dead_msg_in' : 'fmc_dead_msg'], $ref['msg'], $ref['topic'] ?? 0);
	foreach (array('board', 'member', 'attach') as $type)
		if (isset($ref[$type]) && !isset($exists[$type][$ref[$type]]))
			return sprintf($txt[$type === 'attach' ? 'fmc_dead_file' : 'fmc_dead_' . $type], $ref[$type]);
	return '';
}

/** Which of these IDs exist: ID => $value column. */
function fmc_existing($table, $column, $ids, $value = '')
{
	global $smcFunc;
	$found = array();
	foreach (array_chunk(array_keys($ids), 500) as $chunk)
	{
		$request = $smcFunc['db_query']('', '
			SELECT ' . $column . ($value !== '' ? ', ' . $value : '') . '
			FROM {db_prefix}' . $table . '
			WHERE ' . $column . ' IN ({array_int:ids})', array('ids' => $chunk));
		while ($row = $smcFunc['db_fetch_row']($request))
			$found[(int) $row[0]] = isset($row[1]) ? (int) $row[1] : true;
		$smcFunc['db_free_result']($request);
	}
	return $found;
}

/** Tags in code, php and nobbc are only being shown to people. */
function fmc_strip_examples($body)
{
	$clean = preg_replace('~\[(code|php|nobbc)(?:[= ][^\]]*)?\].*?(?:\[/\1\]|$)~is', ' ', $body);
	return $clean === null ? $body : $clean;
}

function fmc_known_tags()
{
	static $known = null;
	if ($known === null)
	{
		$codes = parse_bbc(false);
		if (!is_array($codes) || !$codes)
			fatal_lang_error('fmc_registry', false);
		$known = array();
		foreach ($codes as $code)
			$known[strtolower($code['tag'])] = true;
	}
	return $known;
}

function fmc_unknown_tags($body, $known)
{
	$body = strtolower($body);
	preg_match_all('~\[([a-z][a-z0-9_-]*)(?=[=\s\]])~', $body, $opens);
	preg_match_all('~\[/([a-z][a-z0-9_-]*)\]~', $body, $closes);
	return array_map('strval', array_keys(array_diff_key(array_intersect_key(array_flip($opens[1]), array_flip($closes[1])), $known)));
}

function fmc_quote_targets($body)
{
	$out = array();
	if (preg_match_all('~\[quote\b[^\]]*?\blink=(?:topic=[0-9]+\.)?msg=?([1-9][0-9]{0,9})~i', $body, $m))
		foreach (array_unique($m[1]) as $id)
			$out[] = array('msg' => (int) $id);
	return $out;
}

function fmc_attach_ids($body)
{
	$ids = array();
	if (preg_match_all('~\[attach\b[^\]]*?\bid=(?:&quot;|["\'])?([1-9][0-9]{0,9})~i', $body, $m))
		$ids = $m[1];
	if (preg_match_all('~\[attach(?:\s[^\]]*)?\]\s*([1-9][0-9]{0,9})\s*\[/attach\]~i', $body, $m))
		$ids = array_merge($ids, $m[1]);
	return array_values(array_unique(array_map('intval', $ids)));
}

/**
 * Where a post's links to this forum lead. Each is an array such as ('topic' => 12, 'msg' => 34).
 * Reads ?topic=12.0, SMF's own index.php/topic,12.0.html and BoredSkull's Friendly URLs.
 */
function fmc_link_targets($body)
{
	global $scripturl;
	static $home = null;
	if ($home === null)
	{
		$home = parse_url($scripturl) + array('host' => '', 'path' => '/index.php');
		$home['host'] = preg_replace('~^www\.~', '', strtolower($home['host']));
		$home['folder'] = substr($home['path'], 0, strrpos($home['path'], '/') + 1);
		$home['folders'] = array('topic' => array(), 'board' => array(), 'member' => array());
		if (class_exists('BsfUrls', false))
			foreach (BsfUrls::names() as $folder => $kind)
				$home['folders'][$kind][] = (string) $folder;
	}
	$body = html_entity_decode($body, ENT_QUOTES, 'UTF-8');
	preg_match_all('~(?:\[(?:i?url)=[\x22\x27]?([^\s\]\x22\x27]+)|\[(?:i?url)\]([^\s\[]+)|(?<![a-z0-9_/=\x22\x27])((?:https?:)?//[^\s<>\[\]\x22\x27]+))~i', $body, $matches, PREG_SET_ORDER);
	$out = array();
	foreach ($matches as $match)
	{
		$url = end($match);
		$parts = parse_url($url);
		if (!$parts || isset($parts['user']) || (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), array('http', 'https'), true)))
			continue;
		$path = isset($parts['path']) ? $parts['path'] : '';
		if (isset($parts['host']))
		{
			$port = isset($parts['port']) && !in_array($parts['port'], array(80, 443), true) ? $parts['port'] : 0;
			$own = isset($home['port']) && !in_array($home['port'], array(80, 443), true) ? $home['port'] : 0;
			if (preg_replace('~^www\.~', '', strtolower($parts['host'])) !== $home['host'] || $port !== $own)
				continue;
			$path = $path === '' ? '/' : $path;
		}
		elseif (substr($path, 0, 1) !== '/')
			$path = $home['folder'] . (substr($path, 0, 2) === './' ? substr($path, 2) : $path);
		if (strpos($path, $home['folder']) !== 0)
			continue;
		$ref = fmc_read_address(substr($path, strlen($home['folder'])), rtrim($parts['query'] ?? '', '.,!)'), $home);
		if ($ref)
			$out[implode(',', array_keys($ref)) . ':' . implode(',', $ref)] = $ref;
	}
	return array_values($out);
}

function fmc_read_address($path, $query, $home)
{
	$script = basename($home['path']);
	$id = '([1-9][0-9]{0,9})';
	// index.php/topic,12.msg34.html
	if (strpos($path, $script . '/') === 0)
		$query = preg_replace('~\.html?/?$~i', '', strtr(substr($path, strlen($script) + 1), ',/', '=;')) . ($query !== '' ? ';' . $query : '');
	elseif ($path !== '' && $path !== $script)
	{
		foreach ($home['folders'] as $kind => $names)
			foreach (in_array($kind, array('topic', 'board', 'member'), true) ? $names : array() as $name)
				if (preg_match('~^' . preg_quote($name, '~') . '/' . $id . '(?:/[^/]*)?(?:/msg' . $id . ')?(?:/|$)~u', rawurldecode($path), $m))
					return array($kind => (int) $m[1]) + ($kind === 'topic' && !empty($m[2]) ? array('msg' => (int) $m[2]) : array());
		return array();
	}
	$end = '(?=$|[;&#.,])';
	if (preg_match('~(?:^|[;&])action=dlattach(?:[;&]|$)~i', $query))
		return preg_match('~(?:^|[;&])attach=' . $id . $end . '~i', $query, $m) ? array('attach' => (int) $m[1]) : array();
	if (preg_match('~(?:^|[;&])action=profile(?:[;&]|$)~i', $query))
		return preg_match('~(?:^|[;&])u=' . $id . $end . '~i', $query, $m) ? array('member' => (int) $m[1]) : array();
	// Other pages take topics and boards too, such as a reply form. The topic still has to be there.
	if (preg_match('~(?:^|[;&])topic=' . $id . '(?:\.msg' . $id . ')?' . $end . '~i', $query, $m))
		return array('topic' => (int) $m[1]) + (!empty($m[2]) ? array('msg' => (int) $m[2]) : array());
	if (preg_match('~(?:^|[;&])msg=' . $id . $end . '~i', $query, $m))
		return array('msg' => (int) $m[1]);
	if (preg_match('~(?:^|[;&])board=' . $id . $end . '~i', $query, $m))
		return array('board' => (int) $m[1]);
	return array();
}
