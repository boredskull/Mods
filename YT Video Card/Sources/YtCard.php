<?php
/**
 * Copyright 2026 Bryan "BoredSkull" Deakin
 * SPDX-License-Identifier: ISC
 * Licensed under the ISC License; see license.txt for the full terms.
 */

/**
 * YouTube Video Card for SMF 2.1
 *
 * Upgrades the existing [youtube] BBCode tag. The editor's YouTube button
 * keeps working as it does now; this mod changes what the tag displays: the
 * video, followed by its title, description and (optionally) comments.
 *
 * This file only holds what is needed to show a post. Everything that talks to
 * YouTube, and the settings pages, lives in YtCard-Data.php and is loaded on
 * demand. Pages without a video get no script, stylesheet, query or markup.
 */

if (!defined('SMF'))
	exit;

define('YTCARD_VERSION', '1.2.1');

/**
 * integrate_pre_parsebbc: notice the videos in a post.
 *
 * This runs before SMF looks in its cache of parsed posts, so videos in cached
 * posts are noticed as well. For any other post it is a single text search.
 */
function ytcard_pre_parsebbc(&$message, &$smileys = true, &$cache_id = '', &$parse_tags = array())
{
	global $modSettings, $context;

	if (stripos($message, '[youtube]') === false || empty($modSettings['ytcard_enabled']))
		return;

	if (!empty($modSettings['disabledBBC']) && in_array('youtube', explode(',', strtolower($modSettings['disabledBBC'])), true))
		return;

	if (preg_match_all('~\[youtube\](.+?)\[/youtube\]~is', $message, $matches))
		foreach ($matches[1] as $raw)
			if (($video = ytcard_read_tag($raw)) !== false)
				$context['ytcard_videos'][$video['id']] = true;

	if (!empty($context['ytcard_videos']))
		ytcard_need_script();
}

/**
 * integrate_sceditor_options: previews and quick replies can add a video to a
 * page that didn't have one, so pages with an editor get the script too.
 */
function ytcard_editor(&$options)
{
	global $modSettings;

	if (!empty($modSettings['ytcard_enabled']))
		ytcard_need_script();
}

/**
 * Ask for ytcard_output() to be called at the end of this page only.
 */
function ytcard_need_script()
{
	static $done = false;

	if (!$done)
		add_integration_function('integrate_pre_javascript_output', 'ytcard_output', false);
	$done = true;
}

/**
 * integrate_pre_javascript_output, added only to pages that need it.
 *
 * By the footer every post has been shown, so the details of all their videos
 * can be read with one query and sent along with the page. Without this each
 * video would cost a separate request to the forum.
 */
function ytcard_output(&$do_deferred)
{
	global $modSettings, $txt, $context, $scripturl, $settings;

	if (!$do_deferred)
		return;

	loadLanguage('YtCard');

	$strings = array();
	foreach (array('loading', 'watch_on_youtube', 'more_on_youtube', 'show_more', 'show_less', 'show_comments', 'comments', 'all_comments', 'no_comments', 'comments_disabled', 'comments_error', 'views', 'likes', 'replies') as $key)
		$strings[$key] = $txt['ytcard_' . $key];

	$prefs = ytcard_member_preferences();
	$comments = 'off';
	if (!empty($modSettings['ytcard_show_comments']) && !empty($prefs['comments']))
		$comments = !empty($modSettings['ytcard_comments_on_demand']) ? 'click' : 'auto';

	$config = array(
		'url' => $scripturl . '?action=xmlhttp;sa=ytcard',
		'comments' => $comments,
		'txt' => $strings,
		'videos' => empty($context['ytcard_videos']) ? new stdClass : (object) ytcard_cached_videos(array_keys($context['ytcard_videos']), $prefs),
	);

	$load = '
	function ytcard_load() {
		var script = document.createElement("script");
		script.src = ' . JavaScriptEscape($settings['default_theme_url'] . '/scripts/ytcard.js?' . YTCARD_VERSION) . ';
		document.head.appendChild(script);
	}';

	// Only here because of the editor? Then wait and see whether a video is ever previewed.
	if (empty($context['ytcard_videos']))
		$load .= '
	new MutationObserver(function (changes, observer) {
		if (document.querySelector(".ytcard")) {
			observer.disconnect();
			ytcard_load();
		}
	}).observe(document.body, {childList: true, subtree: true});';
	else
		$load .= '
	ytcard_load();';

	addInlineJavaScript('
	window.ytcard_cfg = ' . json_encode($config, ytcard_json_flags() | JSON_HEX_TAG) . ';' . $load, true);
}

/**
 * Details of these videos that are saved and still fresh. Never contacts YouTube.
 */
function ytcard_cached_videos($ids, $prefs)
{
	$videos = array();
	foreach (ytcard_cache_read($ids) as $id => $row)
		if ($row['fresh'])
			$videos[$id] = ytcard_for_member($row['data'], $prefs);

	return $videos;
}

/**
 * What a video (or "c:" and a video, for its comments) is saved under.
 *
 * Capitals matter in video IDs, but MySQL and MariaDB treat "abc" and "ABC" as
 * the same key. Three hex digits on the end say which letters are capitals.
 */
function ytcard_cache_key($key)
{
	$capitals = 0;
	foreach (str_split(substr((string) $key, -11)) as $character)
		$capitals = $capitals * 2 + ($character >= 'A' && $character <= 'Z' ? 1 : 0);

	return $key . sprintf('%03x', $capitals);
}

/**
 * Read rows from the cache table, each marked as fresh or not.
 */
function ytcard_cache_read($keys)
{
	global $smcFunc;

	$rows = array();
	if (empty($keys))
		return $rows;

	$ttl = max(1, min(720, (int) ytcard_setting('ytcard_cache_hours', 24))) * 3600;
	$saved_as = array();
	foreach ($keys as $key)
		$saved_as[ytcard_cache_key($key)] = (string) $key;

	$request = $smcFunc['db_query']('', '
		SELECT id_video, fetched, is_error, data
		FROM {db_prefix}ytcard_cache
		WHERE id_video IN ({array_string:keys})',
		array(
			'keys' => array_keys($saved_as),
		)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$data = json_decode($row['data'], true);
		if (!is_array($data) || !isset($saved_as[$row['id_video']]))
			continue;

		// Failed lookups are retried after ten minutes. Without an API key there is only
		// a title, with no numbers that go out of date, so that is kept for a week.
		if (!empty($row['is_error']))
			$max_age = 600;
		elseif (isset($data['has_api']) && !$data['has_api'])
			$max_age = max($ttl, 7 * 86400);
		else
			$max_age = $ttl;

		$rows[$saved_as[$row['id_video']]] = array(
			'fetched' => (int) $row['fetched'],
			'is_error' => !empty($row['is_error']),
			'max_age' => $max_age,
			'data' => $data,
			'fresh' => time() - (int) $row['fetched'] < $max_age,
		);
	}
	$smcFunc['db_free_result']($request);

	return $rows;
}

/**
 * Only send what the admin allows and this member wants to see.
 */
function ytcard_for_member($data, $prefs)
{
	$result = array('has_api' => !empty($data['has_api']), 'video' => null);

	if (!empty($data['video']) && is_array($data['video']))
	{
		$result['video'] = $data['video'];
		if (empty(ytcard_setting('ytcard_show_description', 1)) || empty($prefs['description']))
			unset($result['video']['description']);
		if (empty($prefs['stats']))
			unset($result['video']['views'], $result['video']['likes']);
	}

	return $result;
}

function ytcard_json_flags()
{
	$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

	return defined('JSON_INVALID_UTF8_SUBSTITUTE') ? $flags | JSON_INVALID_UTF8_SUBSTITUTE : $flags;
}

/**
 * integrate_credits: list the mod on the Credits page.
 */
function ytcard_credits()
{
	global $context, $txt;

	loadLanguage('YtCard');

	$context['credits_modifications'][] = sprintf($txt['ytcard_credits'], YTCARD_VERSION);
}

function ytcard_bbc_codes(&$codes, &$no_autolink_tags = array(), &$disabled = array())
{
	global $modSettings;

	if (empty($modSettings['ytcard_enabled']))
		return;

	$card = array(
		'tag' => 'youtube',
		'type' => 'unparsed_content',
		'content' => '$1',
		'validate' => 'ytcard_bbc_validate',
		'block_level' => true,
		'disabled_content' => '<a href="https://www.youtube.com/watch?v=$1" target="_blank" rel="noopener noreferrer">https://www.youtube.com/watch?v=$1</a>',
	);

	// Replace the existing definition in place, so the tag keeps its position
	// (and priority).
	foreach ($codes as $i => $code)
	{
		if (isset($code['tag']) && $code['tag'] === 'youtube')
		{
			// Keep whatever the forum already shows when the tag is switched
			// off in the BBC settings.
			if (isset($code['disabled_content']))
				$card['disabled_content'] = $code['disabled_content'];

			$codes[$i] = $card;
			return;
		}
	}

	$codes[] = $card;
}

/**
 * Validate callback for [youtube]: turns the tag content into the card
 * markup.
 */
function ytcard_bbc_validate(&$tag, &$data, $disabled, $params = null)
{
	$video = ytcard_read_tag((string) $data);

	// Not something we recognise: leave the content alone.
	if ($video === false)
		return;

	// With the tag switched off, SMF puts the ID into a plain link of its own.
	if (!empty($disabled['youtube']))
		$data = $video['id'];
	// A picture and a player are no use on paper, but the address is.
	elseif (isset($_REQUEST['action']) && $_REQUEST['action'] === 'printpage')
		$data = 'https://www.youtube.com/watch?v=' . $video['id'] . ($video['start'] > 0 ? '&amp;t=' . $video['start'] . 's' : '');
	else
		$data = ytcard_render_card($video['id'], $video['start']);
}

/**
 * The video in whatever was typed inside a [youtube] tag, or false.
 */
function ytcard_read_tag($raw)
{
	// If something already turned the link into an anchor, use its target.
	if (preg_match('~href="([^"]+)"~i', $raw, $m))
		$raw = $m[1];

	return ytcard_parse_video(html_entity_decode(strip_tags(str_replace(array('<br>', '<br />', '<br/>'), ' ', $raw)), ENT_QUOTES, 'UTF-8'));
}

/**
 * integrate_delete_members: remove the preferences of deleted members.
 */
function ytcard_delete_members($users)
{
	global $smcFunc;

	$users = array_filter(array_map('intval', (array) $users));
	if (!empty($users))
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}ytcard_memberprefs
			WHERE id_member IN ({array_int:users})',
			array(
				'users' => $users,
			)
		);
}

/**
 * integrate_XMLhttpMain_subActions: the data endpoint used by the cards. SMF
 * doesn't count these requests as page views or show them in Who's Online.
 */
function ytcard_xml_actions(&$subActions)
{
	$subActions['ytcard'] = '$sourcedir/YtCard-Data.php|YtCard_Action';
}

/**
 * integrate_admin_areas: a tab under Modification Settings.
 */
function ytcard_admin_areas(&$admin_areas)
{
	global $txt;

	loadLanguage('YtCard');

	$admin_areas['config']['areas']['modsettings']['subsections']['ytcard'] = array($txt['ytcard_title']);
}

/**
 * Show member customisation under Modify Profile only when enabled by an
 * admin.
 */
function ytcard_profile_areas(&$profile_areas)
{
	global $modSettings, $txt;

	if (empty($modSettings['ytcard_enabled']) || empty($modSettings['ytcard_member_customise']))
		return;

	loadLanguage('YtCard');
	$profile_areas['edit_profile']['areas']['ytcardprefs'] = array(
		'label' => $txt['ytcard_profile_title'],
		'file' => 'YtCard-Data.php',
		'function' => 'ytcard_profile',
		'icon' => 'features',
		'permission' => array('own' => array('is_not_guest'), 'any' => array()),
	);
}

/**
 * integrate_modify_modifications: register the settings handler.
 */
function ytcard_modify_modifications(&$subActions)
{
	$subActions['ytcard'] = '$sourcedir/YtCard-Data.php|ytcard_settings';
}

/**
 * Defaults reproduce the original card for existing users and guests.
 * Settings are only read when member customisation is enabled.
 */
function ytcard_member_preferences()
{
	global $modSettings, $smcFunc, $user_info;
	static $memo = null;
	if ($memo !== null)
		return $memo;
	$memo = array('description' => 1, 'comments' => 1, 'avatars' => 1, 'stats' => 1, 'limit' => 100);
	if (empty($modSettings['ytcard_member_customise']) || empty($user_info['id']))
		return $memo;
	$request = $smcFunc['db_query']('', '
		SELECT preferences
		FROM {db_prefix}ytcard_memberprefs
		WHERE id_member = {int:member}
		LIMIT 1',
		array('member' => (int) $user_info['id']));
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);
	$stored = $row ? json_decode($row['preferences'], true) : array();
	if (!is_array($stored))
		return $memo;
	foreach (array('description', 'comments', 'avatars', 'stats') as $key)
		if (isset($stored[$key]))
			$memo[$key] = !empty($stored[$key]) ? 1 : 0;
	if (isset($stored['limit']))
		$memo['limit'] = max(1, min(100, (int) $stored['limit']));
	return $memo;
}

/**
 * Returns a setting, or a default when it hasn't been saved yet.
 */
function ytcard_setting($name, $default = '')
{
	global $modSettings;

	return isset($modSettings[$name]) ? $modSettings[$name] : $default;
}

/**
 * Per-forum secret used to sign video IDs. Created on install, or lazily if
 * missing.
 */
function ytcard_secret()
{
	global $modSettings;

	if (empty($modSettings['ytcard_secret']))
	{
		$secret = bin2hex(function_exists('random_bytes') ? random_bytes(16) : md5(uniqid(mt_rand(), true), true));
		updateSettings(array('ytcard_secret' => $secret));
		$modSettings['ytcard_secret'] = $secret;
	}

	return $modSettings['ytcard_secret'];
}

function ytcard_sign($id)
{
	return substr(hash_hmac('sha256', $id, ytcard_secret()), 0, 20);
}

/**
 * Pulls the video ID (and an optional start time) out of what was inside the
 * [youtube] tag.
 *
 * Accepts what the editor button produces (the bare 11 character ID) as well
 * as full links: watch?v=, youtu.be/, /embed/, /shorts/, /live/ on
 * youtube.com, m.youtube.com, music.youtube.com and youtube-nocookie.com.
 *
 * @return array|bool array('id' => string, 'start' => int), or false
 */
function ytcard_parse_video($raw)
{
	$raw = trim($raw);

	if ($raw === '')
		return false;

	if (preg_match('~^[A-Za-z0-9_-]{11}$~D', $raw))
		return array('id' => $raw, 'start' => 0);

	if (!preg_match('~^(?:https?:)?//~i', $raw))
		$raw = 'https://' . $raw;

	$parts = parse_url($raw);
	if (!is_array($parts) || empty($parts['host']))
		return false;

	$host = preg_replace('~^(?:www|m|music)\.~', '', strtolower($parts['host']));
	$path = isset($parts['path']) ? trim($parts['path'], '/') : '';
	$segments = $path === '' ? array() : explode('/', $path);

	$query = array();
	if (!empty($parts['query']))
		parse_str($parts['query'], $query);

	$id = '';

	if ($host === 'youtu.be')
		$id = isset($segments[0]) ? $segments[0] : '';
	elseif ($host === 'youtube.com' || $host === 'youtube-nocookie.com')
	{
		if (isset($segments[0]) && $segments[0] === 'watch')
			$id = isset($query['v']) && is_string($query['v']) ? $query['v'] : '';
		elseif (isset($segments[0], $segments[1]) && in_array($segments[0], array('embed', 'shorts', 'live', 'v'), true))
			$id = $segments[1];
	}

	if (!preg_match('~^[A-Za-z0-9_-]{11}$~D', $id))
		return false;

	$start = 0;
	if (isset($query['t']) && is_string($query['t']))
		$start = ytcard_parse_time($query['t']);
	elseif (isset($query['start']) && is_string($query['start']))
		$start = ytcard_parse_time($query['start']);
	elseif (!empty($parts['fragment']) && preg_match('~(?:^|&)t=([^&]+)~', $parts['fragment'], $m))
		$start = ytcard_parse_time($m[1]);

	return array('id' => $id, 'start' => $start);
}

/**
 * "90", "90s" or "1h2m3s" to seconds.
 */
function ytcard_parse_time($value)
{
	$value = trim($value);

	if ($value === '')
		return 0;

	if (ctype_digit($value))
		return min((int) $value, 86399);

	if (preg_match('~^(?:(\d{1,2})h)?(?:(\d{1,3})m)?(?:(\d{1,5})s?)?$~i', $value, $m))
	{
		$seconds = (isset($m[1]) ? (int) $m[1] * 3600 : 0) + (isset($m[2]) ? (int) $m[2] * 60 : 0) + (isset($m[3]) ? (int) $m[3] : 0);

		return min($seconds, 86399);
	}

	return 0;
}

/**
 * Card markup. It is one line so SMF does not insert line breaks.
 *
 * By default this is a picture of the video. The player itself is a large
 * download from YouTube, so it only arrives when someone presses play. Without
 * JavaScript, both the picture and the link open the video on YouTube.
 *
 * The stylesheet comes with the card, so it is only fetched (once) by people
 * who see a video, and also works in previews.
 */
function ytcard_render_card($id, $start)
{
	global $txt, $smcFunc, $settings, $modSettings;

	loadLanguage('YtCard');
	$label = $smcFunc['htmlspecialchars']($txt['ytcard_watch_on_youtube']);

	$watch = 'https://www.youtube.com/watch?v=' . $id . ($start > 0 ? '&amp;t=' . $start . 's' : '');
	$embed = 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0' . ($start > 0 ? '&amp;start=' . $start : '');

	if (!empty($modSettings['ytcard_click_to_play']))
		$player = '<a class="ytcard_play" href="' . $watch . '" data-embed="' . $embed . '" target="_blank" rel="noopener noreferrer nofollow" aria-label="' . $smcFunc['htmlspecialchars']($txt['ytcard_play']) . '"><img src="https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg" alt="" width="480" height="360" loading="lazy" decoding="async" referrerpolicy="no-referrer"></a>';
	else
		$player = '<iframe src="' . $embed . '" title="' . $label . '" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe>';

	return '<div class="ytcard" data-ytcard="' . $id . '" data-sig="' . ytcard_sign($id) . '">'
		. '<link rel="stylesheet" href="' . $settings['default_theme_url'] . '/css/ytcard.css?' . YTCARD_VERSION . '">'
		. '<div class="ytcard_player">' . $player . '</div>'
		. '<div class="ytcard_body"><a class="ytcard_fallback bbc_link" href="' . $watch . '" target="_blank" rel="noopener noreferrer nofollow">' . $label . '</a></div>'
		. '</div>';
}
