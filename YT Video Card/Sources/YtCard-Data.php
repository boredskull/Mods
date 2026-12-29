<?php
/**
 * Copyright 2026 Bryan "BoredSkull" Deakin
 * SPDX-License-Identifier: ISC
 * Licensed under the ISC License; see license.txt for the full terms.
 */

/**
 * YouTube Video Card for SMF 2.1 - the data endpoint, requests to YouTube, and
 * the settings pages. Only loaded when one of those is needed.
 */

if (!defined('SMF'))
	exit;

require_once(dirname(__FILE__) . '/YtCard.php');

/**
 * action=xmlhttp;sa=ytcard
 *
 * ;v=ID.SIGNATURE,ID.SIGNATURE... returns the details of up to ten videos.
 * ;c=ID.SIGNATURE returns the comments on one video.
 *
 * There is deliberately no session check. This only reads public information,
 * the signatures already limit it to videos posted on this forum, and SMF's
 * check refuses guests whose first page is a topic, such as those arriving from
 * a search engine.
 */
function YtCard_Action()
{
	global $modSettings;

	if (empty($modSettings['ytcard_enabled']))
		ytcard_send_json(array('ok' => false, 'error' => 'disabled'), 404);

	$prefs = ytcard_member_preferences();

	if (isset($_GET['c']))
	{
		$ids = ytcard_signed_ids($_GET['c'], 1);
		if (empty($ids) || empty(ytcard_setting('ytcard_show_comments', 0)) || empty($prefs['comments']))
			ytcard_send_json(array('ok' => false, 'error' => 'invalid'), 400);

		$data = ytcard_get_comments($ids[0]);
		$admin_limit = max(1, min(100, (int) ytcard_setting('ytcard_comment_count', 20)));
		$data['comments'] = array_slice($data['comments'], 0, min($admin_limit, max(1, (int) $prefs['limit'])));
		if (empty(ytcard_setting('ytcard_show_avatars', 1)) || empty($prefs['avatars']))
			foreach ($data['comments'] as $k => $comment)
				unset($data['comments'][$k]['avatar']);

		ytcard_send_json(array('ok' => true, 'status' => $data['status'], 'comments' => $data['comments']), 200, $data['status'] !== 'error');
	}

	$ids = ytcard_signed_ids(isset($_GET['v']) ? $_GET['v'] : '', 10);
	if (empty($ids))
		ytcard_send_json(array('ok' => false, 'error' => 'invalid'), 400);

	$videos = array();
	foreach (ytcard_get_videos($ids) as $id => $data)
		$videos[$id] = ytcard_for_member($data, $prefs);

	ytcard_send_json(array('ok' => true, 'videos' => (object) $videos));
}

/**
 * The signature proves an ID came out of a post rendered by this forum, so the
 * endpoint can't be used to spend the API quota on arbitrary videos.
 */
function ytcard_signed_ids($list, $max)
{
	$ids = array();
	foreach (is_string($list) ? array_slice(explode(',', $list), 0, $max) : array() as $item)
		if (preg_match('~^([A-Za-z0-9_-]{11})\.([a-f0-9]{20})$~D', $item, $m) && hash_equals(ytcard_sign($m[1]), $m[2]))
			$ids[$m[1]] = $m[1];

	return array_values($ids);
}

/**
 * Output JSON and stop.
 */
function ytcard_send_json($data, $status = 200, $cacheable = false)
{
	while (ob_get_level() > 0)
	{
		$buffer = ob_get_status();
		if (empty($buffer['flags']) || !($buffer['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE))
			break;

		if (!ob_end_clean())
			break;
	}

	if ($status != 200)
		http_response_code($status);

	header('Content-Type: application/json; charset=UTF-8');
	header('X-Content-Type-Options: nosniff');
	header($cacheable ? 'Cache-Control: private, max-age=300' : 'Cache-Control: no-store');

	echo json_encode($data, ytcard_json_flags());

	obExit(false);
}

/**
 * Details of several videos: from the cache where possible, and the rest from
 * YouTube in as few requests as possible.
 */
function ytcard_get_videos($ids)
{
	$rows = ytcard_cache_read($ids);
	$result = array();
	$wanted = array();

	foreach ($ids as $id)
	{
		// Anything we have is better than nothing, even if it turns out to be out of date.
		if (isset($rows[$id]))
			$result[$id] = $rows[$id]['data'];
		if (!isset($rows[$id]) || !$rows[$id]['fresh'])
			$wanted[] = $id;
	}

	$wanted = ytcard_claim($wanted, $rows);
	if (empty($wanted))
		return $result;

	$save = array();
	$started = time();
	$key = ytcard_api_key();
	$found = null;

	// One request, and one unit of quota, covers them all.
	if ($key !== '')
	{
		$json = ytcard_api('videos', array(
			'part' => 'snippet,statistics',
			'fields' => 'items(id,snippet(title,channelId,channelTitle,publishedAt,description),statistics)',
			'id' => implode(',', $wanted),
			'key' => $key,
		), $status, $reason);

		if ($status == 200 && is_array($json))
		{
			$found = array();
			foreach (isset($json['items']) && is_array($json['items']) ? $json['items'] : array() as $item)
				$found[(string) ytcard_arr($item, array('id'))] = ytcard_build_video($item);
		}
	}

	foreach ($wanted as $id)
	{
		$data = array('has_api' => $key !== '', 'video' => null);
		$is_error = false;

		if ($found !== null)
			$data['video'] = isset($found[$id]) ? $found[$id] : null;
		// YouTube didn't answer, but there is a good older copy: use that and look again in ten minutes.
		elseif ($key !== '' && isset($rows[$id]) && !$rows[$id]['is_error'])
		{
			ytcard_postpone($id, 600, $rows[$id]['max_age']);
			continue;
		}
		// Title only. These are one request each, so don't keep the visitor waiting on a long list.
		elseif (time() - $started < 8)
		{
			$data['video'] = ytcard_oembed($id, $is_error);
			$is_error = $is_error || $key !== '';

			if ($is_error && empty($data['video']) && isset($rows[$id]) && !$rows[$id]['is_error'])
			{
				ytcard_postpone($id, 600, $rows[$id]['max_age']);
				continue;
			}
		}
		else
			continue;

		$result[$id] = $data;
		$save[$id] = array($data, $is_error);
	}

	ytcard_cache_write($save);

	return $result;
}

/**
 * The oEmbed endpoint needs no key and still gives us a title.
 */
function ytcard_oembed($id, &$is_error)
{
	$body = ytcard_http_get('https://www.youtube.com/oembed?' . http_build_query(array(
		'format' => 'json',
		'url' => 'https://www.youtube.com/watch?v=' . $id,
	), '', '&'), $status);
	$oembed = is_string($body) ? json_decode($body, true) : null;

	// Private, deleted and non-embeddable videos are a definite answer, not a failure to get one.
	$is_error = $status != 200 && !in_array($status, array(400, 401, 403, 404));
	if ($status != 200 || !is_array($oembed))
		return null;

	return array(
		'title' => ytcard_clean(ytcard_arr($oembed, array('title')), 300),
		'channel' => ytcard_clean(ytcard_arr($oembed, array('author_name')), 200),
		'channel_url' => ytcard_youtube_url(ytcard_arr($oembed, array('author_url'))),
	);
}

/**
 * Comments on one video. They are saved separately from its details, so they
 * are only ever fetched for videos where somebody looks at them.
 */
function ytcard_get_comments($id)
{
	$cache_key = 'c:' . $id;
	$rows = ytcard_cache_read(array($cache_key));
	if (isset($rows[$cache_key]) && $rows[$cache_key]['fresh'])
		return $rows[$cache_key]['data'];

	$old = isset($rows[$cache_key]) ? $rows[$cache_key]['data'] : array('status' => 'error', 'comments' => array());
	$key = ytcard_api_key();
	if ($key === '' || !ytcard_claim(array($cache_key), $rows))
		return $old;

	$data = ytcard_fetch_comments($id, $key);
	if ($data['status'] === 'error' && $old['status'] !== 'error')
	{
		ytcard_postpone($cache_key, 600, $rows[$cache_key]['max_age']);
		return $old;
	}

	ytcard_cache_write(array($cache_key => array($data, $data['status'] === 'error')));

	return $data;
}

/**
 * Which of these may we ask YouTube for right now?
 *
 * There is a brake of 40 fresh lookups a minute for the whole forum. Out of date
 * rows are also marked as being dealt with, so when a busy topic expires one
 * visitor refreshes it while the others carry on using the old copy.
 */
function ytcard_claim($keys, $rows)
{
	global $smcFunc;

	if (empty($keys))
		return array();

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}ytcard_cache
		WHERE fetched > {int:since}',
		array(
			'since' => time() - 60,
		)
	);
	list ($recent) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	// Out of date rows are claimed in one go: whoever gets there first takes them all. Rows
	// that are kept for different lengths of time are grouped separately.
	$claimed = array();
	$groups = array();
	foreach (array_slice($keys, 0, max(0, 40 - $recent)) as $key)
	{
		if (isset($rows[$key]))
			$groups[$rows[$key]['max_age']][$key] = $rows[$key]['fetched'];
		else
			$claimed[] = $key;
	}
	foreach ($groups as $max_age => $group)
		if (ytcard_postpone(array_keys($group), 60, $max_age, max($group)) === count($group))
			$claimed = array_merge($claimed, array_map('strval', array_keys($group)));

	return $claimed;
}

/**
 * Treat saved rows, which are kept for $max_age, as fresh for a little longer.
 * Optionally only those still this old. Returns how many were changed.
 */
function ytcard_postpone($keys, $seconds, $max_age, $fetched = null)
{
	global $smcFunc;

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}ytcard_cache
		SET fetched = {int:new}
		WHERE id_video IN ({array_string:keys})' . ($fetched === null ? '' : '
			AND fetched <= {int:old}'),
		array(
			'keys' => array_map('ytcard_cache_key', (array) $keys),
			'new' => time() - $max_age + $seconds,
			'old' => (int) $fetched,
		)
	);

	return (int) $smcFunc['db_affected_rows']();
}

/**
 * Save any number of rows in one query. Each is array(data, is_error).
 */
function ytcard_cache_write($save)
{
	global $smcFunc;

	$rows = array();
	// Saved as plain ASCII, as many forums' databases can't hold emoji.
	foreach ($save as $key => $item)
		if (($json = json_encode($item[0], ytcard_json_flags() & ~JSON_UNESCAPED_UNICODE)) !== false)
			$rows[] = array(ytcard_cache_key($key), time(), $item[1] ? 1 : 0, $json);

	if (empty($rows))
		return;

	$smcFunc['db_insert']('replace',
		'{db_prefix}ytcard_cache',
		array('id_video' => 'string-16', 'fetched' => 'int', 'is_error' => 'int', 'data' => 'string'),
		$rows,
		array('id_video')
	);

	// Housekeeping: drop anything that hasn't been refreshed for a month.
	if (mt_rand(1, 50) === 1)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}ytcard_cache
			WHERE fetched < {int:old}',
			array(
				'old' => time() - 30 * 86400,
			)
		);
}

function ytcard_fetch_comments($id, $key)
{
	$data = array('status' => 'error', 'comments' => array());
	$count = max(1, min(100, (int) ytcard_setting('ytcard_comment_count', 20)));
	$order = ytcard_setting('ytcard_comment_order', 'relevance') === 'time' ? 'time' : 'relevance';

	$json = ytcard_api('commentThreads', array(
		'part' => 'snippet',
		'fields' => 'items/snippet(totalReplyCount,topLevelComment/snippet(textDisplay,authorDisplayName,authorChannelUrl,authorProfileImageUrl,likeCount,publishedAt))',
		'videoId' => $id,
		'maxResults' => $count,
		'order' => $order,
		'textFormat' => 'plainText',
		'key' => $key,
	), $status, $reason, array('commentsDisabled'));

	if ($status == 200 && is_array($json))
	{
		$items = isset($json['items']) && is_array($json['items']) ? $json['items'] : array();

		foreach ($items as $item)
		{
			$text = ytcard_clean(ytcard_arr($item, array('snippet', 'topLevelComment', 'snippet', 'textDisplay')), 1500);
			if ($text === '')
				continue;

			$data['comments'][] = array(
				'author' => ytcard_clean(ytcard_arr($item, array('snippet', 'topLevelComment', 'snippet', 'authorDisplayName')), 100),
				'author_url' => ytcard_youtube_url(ytcard_arr($item, array('snippet', 'topLevelComment', 'snippet', 'authorChannelUrl'))),
				'avatar' => ytcard_image_url(ytcard_arr($item, array('snippet', 'topLevelComment', 'snippet', 'authorProfileImageUrl'))),
				'text' => $text,
				'likes' => (int) ytcard_arr($item, array('snippet', 'topLevelComment', 'snippet', 'likeCount'), 0),
				'published' => ytcard_clean(ytcard_arr($item, array('snippet', 'topLevelComment', 'snippet', 'publishedAt')), 40),
				'replies' => (int) ytcard_arr($item, array('snippet', 'totalReplyCount'), 0),
			);
		}

		$data['status'] = empty($data['comments']) ? 'none' : 'ok';
	}
	elseif ($reason === 'commentsDisabled')
		$data['status'] = 'disabled';

	return $data;
}

/**
 * Calls the YouTube Data API. Failures are written to the SMF error log
 * (never with the key).
 *
 * @return array|null Decoded response, or null.
 */
function ytcard_api($endpoint, $params, &$status, &$reason, $quiet_reasons = array())
{
	$status = 0;
	$reason = '';

	$body = ytcard_http_get('https://www.googleapis.com/youtube/v3/' . $endpoint . '?' . http_build_query($params, '', '&'), $status);
	$json = is_string($body) ? json_decode($body, true) : null;

	if ($status != 200 || !is_array($json))
	{
		$reason = preg_replace('~[^A-Za-z]~', '', (string) ytcard_arr($json, array('error', 'errors', 0, 'reason'), ''));

		if (!in_array($reason, $quiet_reasons, true))
		{
			global $txt;
			loadLanguage('YtCard');
			log_error(sprintf($txt['ytcard_api_error'], $endpoint, (int) $status, $reason), 'general');
		}
	}

	return is_array($json) ? $json : null;
}

function ytcard_build_video($item)
{
	$channel_id = (string) ytcard_arr($item, array('snippet', 'channelId'));

	return array(
		'title' => ytcard_clean(ytcard_arr($item, array('snippet', 'title')), 300),
		'channel' => ytcard_clean(ytcard_arr($item, array('snippet', 'channelTitle')), 200),
		'channel_url' => preg_match('~^[A-Za-z0-9_-]{10,40}$~', $channel_id) ? 'https://www.youtube.com/channel/' . $channel_id : '',
		'published' => ytcard_clean(ytcard_arr($item, array('snippet', 'publishedAt')), 40),
		'description' => ytcard_clean(ytcard_arr($item, array('snippet', 'description')), 5000),
		'views' => ytcard_count(ytcard_arr($item, array('statistics', 'viewCount'), null)),
		'likes' => ytcard_count(ytcard_arr($item, array('statistics', 'likeCount'), null)),
		'comment_count' => ytcard_count(ytcard_arr($item, array('statistics', 'commentCount'), null)),
	);
}

/**
 * Safe nested array read.
 */
function ytcard_arr($array, $path, $default = '')
{
	foreach ((array) $path as $key)
	{
		if (!is_array($array) || !isset($array[$key]))
			return $default;

		$array = $array[$key];
	}

	return $array;
}

function ytcard_count($value)
{
	return is_numeric($value) ? (int) $value : null;
}

/**
 * Plain text only: no control characters, bounded length.
 */
function ytcard_clean($string, $max_length)
{
	global $smcFunc;

	$string = is_string($string) ? $string : '';
	$string = preg_replace('~[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]~', '', str_replace("\r\n", "\n", $string));

	if ($smcFunc['strlen']($string) > $max_length)
		$string = $smcFunc['substr']($string, 0, $max_length) . "\xE2\x80\xA6";

	return $string;
}

/**
 * Only links to YouTube channels are passed on.
 */
function ytcard_youtube_url($url)
{
	return is_string($url) && preg_match('~^https://(?:www\.)?youtube\.com/[A-Za-z0-9@_./%-]*$~', $url) ? $url : '';
}

/**
 * Only profile pictures hosted by Google are passed on.
 */
function ytcard_image_url($url)
{
	return is_string($url) && preg_match('~^https://[a-z0-9.-]+\.(?:ggpht|googleusercontent)\.com/[^\s"\'<>]*$~i', $url) ? $url : '';
}

/**
 * The API key, reduced to the characters Google uses.
 */
function ytcard_api_key()
{
	return preg_replace('~[^A-Za-z0-9_-]~', '', (string) ytcard_setting('ytcard_api_key', ''));
}

/**
 * Minimal HTTPS GET to a fixed Google host. Uses cURL when present, otherwise
 * fopen.
 *
 * @param string $url
 * @param int $status HTTP status, or 0 if there was no response.
 * @return string|bool The body, or false.
 */
function ytcard_http_get($url, &$status = 0)
{
	global $boardurl;

	$status = 0;
	$agent = 'SMF-YouTubeVideoCard/' . YTCARD_VERSION;

	if (function_exists('curl_init'))
	{
		$ch = curl_init($url);
		if ($ch === false)
			return false;

		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 4,
			CURLOPT_TIMEOUT => 8,
			CURLOPT_FOLLOWLOCATION => false,
			// Accept compressed replies.
			CURLOPT_ENCODING => '',
			CURLOPT_USERAGENT => $agent,
			// Lets keys that are restricted by website address work too.
			CURLOPT_REFERER => $boardurl . '/',
			CURLOPT_HTTPHEADER => array('Accept: application/json'),
		));

		if (defined('CURLOPT_PROTOCOLS_STR'))
			curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'HTTPS');
		elseif (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS'))
			curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);

		$body = curl_exec($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		unset($ch);

		return is_string($body) ? $body : false;
	}

	if (ini_get('allow_url_fopen') && in_array('https', stream_get_wrappers(), true))
	{
		$context = stream_context_create(array(
			'http' => array(
				'method' => 'GET',
				'timeout' => 8,
				'ignore_errors' => true,
				'follow_location' => 0,
				'header' => "Accept: application/json\r\nUser-Agent: " . $agent . "\r\nReferer: " . $boardurl . "/\r\n",
			),
		));

		// Handle transport warnings locally: the URL can contain an API key.
		// Return failure to the caller, which logs a sanitised API error.
		$failed = false;
		set_error_handler(function () use (&$failed)
		{
			$failed = true;
			return true;
		}, E_WARNING);

		$stream = false;
		try
		{
			if (function_exists('http_clear_last_response_headers'))
				http_clear_last_response_headers();

			$stream = fopen($url, 'rb', false, $context);
			if ($stream === false || $failed)
				return false;

			$metadata = stream_get_meta_data($stream);
			$headers = function_exists('http_get_last_response_headers')
				? http_get_last_response_headers() : null;
			if (empty($headers))
				$headers = isset($metadata['wrapper_data']) ? $metadata['wrapper_data'] : array();

			$status = ytcard_http_status($headers);

			$body = stream_get_contents($stream);
			$metadata = stream_get_meta_data($stream);

			return !$failed && empty($metadata['timed_out']) && is_string($body) ? $body : false;
		}
		finally
		{
			if (is_resource($stream))
				fclose($stream);
			restore_error_handler();
		}
	}

	return false;
}

/**
 * Read the final HTTP status from response headers.
 */
function ytcard_http_status($headers)
{
	$status = 0;
	foreach ((array) $headers as $header)
		if (is_string($header) && preg_match('~^HTTP/\S+\s+(\d{3})~', $header, $m))
			$status = (int) $m[1];

	return $status;
}

/** The handler verifies ownership, even for direct profile links. */
function ytcard_profile($memID)
{
	global $context, $user_info, $modSettings, $smcFunc, $txt, $scripturl;
	if (empty($modSettings['ytcard_enabled']) || empty($modSettings['ytcard_member_customise'])
		|| empty($user_info['id']) || (int) $memID !== (int) $user_info['id'])
		fatal_lang_error('no_access', false);
	loadLanguage('YtCard');
	loadTemplate('YtCard');
	$prefs = ytcard_member_preferences();
	$maximum = max(1, min(100, (int) ytcard_setting('ytcard_comment_count', 20)));
	if (isset($_POST['ytcard_save_preferences']))
	{
		checkSession('post');
		validateToken('ytcard_preferences');
		foreach (array('description', 'comments', 'avatars', 'stats') as $key)
			$prefs[$key] = !empty($_POST['ytcard_' . $key]) ? 1 : 0;
		$limit = isset($_POST['ytcard_limit']) ? (int) $_POST['ytcard_limit'] : $maximum;
		// Someone who wants as many as they can have should also get more if the maximum goes up.
		$prefs['limit'] = $limit >= $maximum ? 100 : max(1, $limit);
		$smcFunc['db_insert']('replace', '{db_prefix}ytcard_memberprefs',
			array('id_member' => 'int', 'preferences' => 'string'),
			array((int) $memID, json_encode($prefs)),
			array('id_member'));
		redirectexit('action=profile;area=ytcardprefs;u=' . (int) $memID . ';saved');
	}
	createToken('ytcard_preferences');
	$context['ytcard_preferences'] = $prefs;
	$context['ytcard_comment_maximum'] = $maximum;
	$context['ytcard_saved'] = isset($_GET['saved']);
	$context['page_title'] = $txt['ytcard_profile_title'];
	$context['sub_template'] = 'ytcard_preferences';
	$context['ytcard_profile_action'] = $scripturl . '?action=profile;area=ytcardprefs;u=' . (int) $memID;
}

/**
 * The settings page.
 */
function ytcard_settings($return_config = false)
{
	global $txt, $scripturl, $context, $smcFunc;

	loadLanguage('YtCard');

	$config_vars = array(
		array('desc', 'ytcard_settings_desc'),
		array('check', 'ytcard_enabled'),
		array('text', 'ytcard_api_key', 'size' => 45, 'subtext' => $txt['ytcard_api_key_sub']),
		'',
		array('check', 'ytcard_click_to_play', 'subtext' => $txt['ytcard_click_to_play_sub']),
		array('check', 'ytcard_show_description'),
		array('check', 'ytcard_member_customise', 'subtext' => $txt['ytcard_member_customise_desc']),
		array('check', 'ytcard_show_comments', 'subtext' => $txt['ytcard_show_comments_sub']),
		array('check', 'ytcard_comments_on_demand', 'subtext' => $txt['ytcard_comments_on_demand_sub']),
		array('check', 'ytcard_show_avatars', 'subtext' => $txt['ytcard_show_avatars_sub']),
		array('int', 'ytcard_comment_count', 'min' => 1, 'max' => 100, 'subtext' => $txt['ytcard_comment_count_sub']),
		array('select', 'ytcard_comment_order', array(
			'relevance' => $txt['ytcard_order_relevance'],
			'time' => $txt['ytcard_order_time'],
		)),
		array('int', 'ytcard_cache_hours', 'min' => 1, 'max' => 720, 'postinput' => $txt['ytcard_hours'], 'subtext' => $txt['ytcard_cache_hours_sub']),
	);

	if ($return_config)
		return $config_vars;

	$context['post_url'] = $scripturl . '?action=admin;area=modsettings;save;sa=ytcard';
	$context['settings_title'] = $txt['ytcard_title'];
	$context['page_title'] = $txt['ytcard_title'];

	if (isset($_GET['save']))
	{
		checkSession();

		if (isset($_POST['ytcard_api_key']))
			$_POST['ytcard_api_key'] = preg_replace('~[^A-Za-z0-9_-]~', '', (string) $_POST['ytcard_api_key']);

		$before = array(ytcard_setting('ytcard_api_key'), (int) ytcard_setting('ytcard_comment_count', 20), ytcard_setting('ytcard_comment_order', 'relevance'));
		saveDBSettings($config_vars);

		// Only throw away what these changes make wrong. Fetching it all again costs API quota.
		if ($before[0] !== ytcard_setting('ytcard_api_key'))
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}ytcard_cache',
				array()
			);
		elseif ($before[1] !== (int) ytcard_setting('ytcard_comment_count', 20) || $before[2] !== ytcard_setting('ytcard_comment_order', 'relevance'))
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}ytcard_cache
				WHERE id_video LIKE {string:comments}',
				array(
					'comments' => 'c:%',
				)
			);

		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=modsettings;sa=ytcard');
	}

	prepareDBSettingContext($config_vars);
}
