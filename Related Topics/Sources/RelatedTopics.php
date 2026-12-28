<?php

/**
 * Related Topics for SMF 2.1
 *
 * Shows a row of topics similar to the one being viewed at the bottom
 * (or top) of the topic page. Hook-only: no core files are edited.
 *
 * Finding topics with a similar subject means looking through every topic on
 * the forum, so the answer is kept in a table and only worked out again now
 * and then. Who can see what is still checked on every view.
 *
 * @package RelatedTopics
 * @version 1.1.1
 * @license ISC Bryan "Bored Skull" Deakin
 */

if (!defined('SMF'))
	die('No direct access...');

if (!defined('RTOPICS_VERSION'))
	define('RTOPICS_VERSION', '1.1.1');

/**
 * Default values for every setting. Also used by install.php.
 *
 * @return array
 */
function rtopics_defaults()
{
	return array(
		// General
		'rtopics_enabled' => 1,
		'rtopics_guests' => 1,
		'rtopics_last_page_only' => 0,
		// Matching
		'rtopics_count' => 3,
		'rtopics_scope' => 'any',
		'rtopics_fallback' => 'board',
		'rtopics_min_word' => 3,
		'rtopics_min_matches' => 1,
		'rtopics_stopwords' => '',
		'rtopics_exclude_boards' => '',
		'rtopics_refresh' => 7,
		// Appearance
		'rtopics_title' => '',
		'rtopics_position' => 'bottom',
		'rtopics_style' => 'cards',
		'rtopics_scheme' => 'light',
		'rtopics_columns' => 3,
		'rtopics_ratio' => 'wide',
		'rtopics_hover' => 'lift',
		'rtopics_mobile' => 'scroll',
		'rtopics_accent' => '#3a70c0',
		'rtopics_animate' => 1,
		// Card content
		'rtopics_show_image' => 1,
		'rtopics_show_board' => 1,
		'rtopics_show_excerpt' => 1,
		'rtopics_excerpt_length' => 110,
		'rtopics_title_length' => 70,
		'rtopics_show_meta' => 1,
		'rtopics_new_window' => 0,
	);
}

/**
 * Read a setting, falling back to its default.
 *
 * @param string $key Setting name without the rtopics_ prefix.
 * @return mixed
 */
function rtopics_opt($key)
{
	global $modSettings;
	static $defaults = null;

	if ($defaults === null)
		$defaults = rtopics_defaults();

	$full = 'rtopics_' . $key;

	if (isset($modSettings[$full]))
		return $modSettings[$full];

	return isset($defaults[$full]) ? $defaults[$full] : null;
}

/**
 * Clamp a number into a range.
 */
function rtopics_clamp($value, $min, $max)
{
	return max($min, min($max, (int) $value));
}

/**
 * Escape text for HTML, including attribute values. SMF may store some fields
 * as HTML entities already, so normalise them before encoding once.
 */
function rtopics_escape($value)
{
	return htmlspecialchars(un_htmlspecialchars((string) $value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Board IDs excluded in the admin panel.
 *
 * @return int[]
 */
function rtopics_excluded_boards()
{
	$list = array_map('intval', explode(',', (string) rtopics_opt('exclude_boards')));

	return array_values(array_unique(array_filter($list)));
}

/**
 * Hook: integrate_display_message_list
 * Finds the related topics and adds the template layer.
 */
function rtopics_display(&$messages, &$posters)
{
	global $context, $topic, $board, $board_info, $user_info, $txt, $modSettings;

	if (empty($topic) || !rtopics_opt('enabled'))
		return;

	if (!empty($user_info['is_guest']) && !rtopics_opt('guests'))
		return;

	// Only on the last page of the topic?
	if (rtopics_opt('last_page_only') && isset($context['start'], $context['messages_per_page'], $context['total_visible_posts'])
		&& (int) $context['start'] + (int) $context['messages_per_page'] < (int) $context['total_visible_posts'])
		return;

	$excluded = rtopics_excluded_boards();
	if (in_array((int) $board, $excluded))
		return;

	// Nothing to suggest on a topic in the recycle bin.
	if (!empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']) && (int) $board === (int) $modSettings['recycle_board'])
		return;

	$items = rtopics_find(
		(int) $topic,
		(int) $board,
		isset($board_info['cat']['id']) ? (int) $board_info['cat']['id'] : 0,
		$excluded
	);

	if (empty($items))
		return;

	loadLanguage('RelatedTopics');
	loadTemplate('RelatedTopics');

	// Nearly every topic has some, so it may as well join SMF's combined file.
	// Not if only last pages have them, or each topic would need two versions
	// of the forum's styles.
	$combine = !rtopics_opt('last_page_only');
	loadCSSFile('related_topics.css', array('minimize' => $combine), 'smf_related_topics');

	// Things that depend on the viewer are done after the cache.
	foreach ($items as &$item)
	{
		$item['time'] = timeformat($item['timestamp']);
		$item['replies_formatted'] = comma_format($item['replies']);
		$item['views_formatted'] = comma_format($item['views']);
	}
	unset($item);

	$style = rtopics_opt('style');
	if (!in_array($style, array('cards', 'overlay', 'minimal', 'gradient')))
		$style = 'cards';

	$title = trim((string) rtopics_opt('title'));

	$context['related_topics'] = $items;
	$context['related_topics_opts'] = array(
		'title' => rtopics_escape($title !== '' ? $title : $txt['rtopics_default_title']),
		'position' => in_array(rtopics_opt('position'), array('bottom', 'before_reply', 'top')) ? rtopics_opt('position') : 'bottom',
		'style' => $style,
		'scheme' => rtopics_opt('scheme') == 'dark' ? 'dark' : 'light',
		'columns' => rtopics_clamp(rtopics_opt('columns'), 2, 4),
		'ratio' => in_array(rtopics_opt('ratio'), array('wide', 'classic', 'square')) ? rtopics_opt('ratio') : 'wide',
		'hover' => in_array(rtopics_opt('hover'), array('lift', 'glow', 'zoom', 'none')) ? rtopics_opt('hover') : 'lift',
		'mobile' => rtopics_opt('mobile') == 'stack' ? 'stack' : 'scroll',
		'accent' => rtopics_sanitize_color(rtopics_opt('accent')),
		'animate' => (bool) rtopics_opt('animate'),
		// Overlay always needs a media area. Minimal and gradient never use
		// one.
		'show_media' => $style == 'overlay' || ($style == 'cards' && rtopics_opt('show_image')),
		'show_board' => (bool) rtopics_opt('show_board'),
		'show_excerpt' => (bool) rtopics_opt('show_excerpt'),
		'show_meta' => (bool) rtopics_opt('show_meta'),
		'new_window' => (bool) rtopics_opt('new_window'),
	);

	// Only pictures and moving the block above quick reply need a script.
	if ($context['related_topics_opts']['show_media'] || $context['related_topics_opts']['position'] == 'before_reply')
		loadJavaScriptFile('related_topics.js', array('defer' => true, 'minimize' => $combine), 'smf_related_topics');

	$context['template_layers'][] = 'related_topics';
}

/**
 * Pull search keywords out of a subject.
 *
 * @param string $subject Subject as stored (HTML-escaped).
 * @return string[] Longest words first.
 */
function rtopics_keywords($subject)
{
	global $smcFunc, $txt, $language, $user_info;

	// Everybody shares the result, so use the forum's own language for the
	// words to ignore.
	$other = !empty($user_info['language']) && $user_info['language'] !== $language;
	loadLanguage('RelatedTopics', $language, false, $other);
	$stop_list = isset($txt['rtopics_stopwords_list']) ? $txt['rtopics_stopwords_list'] : '';
	if ($other)
		loadLanguage('RelatedTopics', '', false, true);

	$subject = $smcFunc['strtolower'](un_htmlspecialchars($subject));
	$subject = preg_replace('~^\s*re:\s*~u', '', $subject);
	$words = preg_split('~[^\p{L}\p{N}]+~u', $subject, -1, PREG_SPLIT_NO_EMPTY);
	if (!is_array($words))
		return array();

	$stop_list .= ',' . rtopics_opt('stopwords');
	$stop = array();
	foreach (explode(',', $stop_list) as $word)
	{
		$word = trim($smcFunc['strtolower']($word));
		if ($word !== '')
			$stop[$word] = true;
	}

	$min = rtopics_clamp(rtopics_opt('min_word'), 2, 10);
	$keywords = array();

	foreach ($words as $word)
	{
		$len = $smcFunc['strlen']($word);

		if ($len < $min || isset($stop[$word]))
			continue;

		// Short plain numbers ("1", "21") match far too much.
		if (ctype_digit($word) && $len < 4)
			continue;

		$keywords[$word] = $len;
	}

	arsort($keywords);

	return array_slice(array_keys($keywords), 0, 8);
}

/**
 * Conditions for topics that may be suggested at all, whoever is looking.
 *
 * @return array array(string[] SQL conditions, array parameters)
 */
function rtopics_conditions($id_topic, $id_board, $id_cat, $excluded)
{
	global $modSettings;

	$where = array(
		't.id_topic != {int:current_topic}',
		't.approved = {int:is_approved}',
		't.id_redirect_topic = {int:no_redirect}',
	);
	$params = array(
		'current_topic' => $id_topic,
		'current_board' => $id_board,
		'current_cat' => $id_cat,
		'is_approved' => 1,
		'no_redirect' => 0,
	);

	$scope = rtopics_opt('scope');
	if ($scope == 'board')
		$where[] = 't.id_board = {int:current_board}';
	elseif ($scope == 'category' && !empty($id_cat))
		$where[] = 'b.id_cat = {int:current_cat}';

	if (!empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']))
		$excluded[] = (int) $modSettings['recycle_board'];

	if (!empty($excluded))
	{
		$where[] = 't.id_board NOT IN ({array_int:excluded_boards})';
		$params['excluded_boards'] = $excluded;
	}

	return array($where, $params);
}

/**
 * Topics with a similar subject, best first, whether or not this member can
 * see them.
 *
 * Kept in a table. Worked out again when it gets old, or if the subject or the
 * matching settings change.
 *
 * @return int[] Topic IDs
 */
function rtopics_matches($id_topic, $id_board, $id_cat, $excluded)
{
	global $smcFunc, $modSettings, $language, $user_info;

	// SMF has already censored the subject for this member, so get the
	// original.
	$request = $smcFunc['db_query']('', '
		SELECT m.subject, rt.matches, rt.hash, rt.updated
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			LEFT JOIN {db_prefix}related_topics AS rt ON (rt.id_topic = t.id_topic)
		WHERE t.id_topic = {int:topic}',
		array('topic' => $id_topic)
	);
	$stored = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (empty($stored))
		return array();

	$subject = $stored['subject'];
	$options = array($subject, $id_board, $id_cat, $language, empty($modSettings['recycle_enable']) || empty($modSettings['recycle_board']) ? 0 : $modSettings['recycle_board']);
	foreach (array('scope', 'min_word', 'min_matches', 'stopwords', 'exclude_boards') as $option)
		$options[] = rtopics_opt($option);
	$hash = md5(implode('|', $options));

	if ($stored['hash'] === $hash)
	{
		// Search engines work through every topic. An old answer is fine for
		// them.
		$oldest = time() - rtopics_clamp(rtopics_opt('refresh'), 1, 90) * 86400;
		if ((int) $stored['updated'] > $oldest || !empty($user_info['possibly_robot']))
			return $stored['matches'] === '' ? array() : array_map('intval', explode(',', $stored['matches']));
	}

	$ids = rtopics_search($id_topic, $subject, $id_board, $id_cat, $excluded);

	$smcFunc['db_insert']('replace',
		'{db_prefix}related_topics',
		array('id_topic' => 'int', 'hash' => 'string-32', 'updated' => 'int', 'matches' => 'string'),
		array($id_topic, $hash, time(), implode(',', $ids)),
		array('id_topic')
	);

	return $ids;
}

/**
 * The slow part: look through every topic's subject and score the ones that
 * match.
 *
 * @return int[] Up to 60 topic IDs, best first
 */
function rtopics_search($id_topic, $subject, $id_board, $id_cat, $excluded)
{
	global $smcFunc;

	$keywords = rtopics_keywords($subject);
	if (empty($keywords))
		return array();

	list ($where, $params) = rtopics_conditions($id_topic, $id_board, $id_cat, $excluded);

	// PostgreSQL cares about capitals, and the keywords are in lower case.
	$column = !empty($smcFunc['db_case_sensitive']) ? 'LOWER(m.subject)' : 'm.subject';
	$likes = array();
	foreach ($keywords as $i => $kw)
	{
		$likes[] = $column . ' LIKE {string:kw_' . $i . '}';
		$params['kw_' . $i] = '%' . $kw . '%';
	}
	$params['pool'] = 500;

	$request = $smcFunc['db_query']('', '
		SELECT t.id_topic, t.id_board, t.num_replies, m.subject, m.poster_time
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
		WHERE ' . implode('
			AND ', $where) . '
			AND (' . implode(' OR ', $likes) . ')
		ORDER BY t.id_last_msg DESC
		LIMIT {int:pool}',
		$params
	);

	$need = min(rtopics_clamp(rtopics_opt('min_matches'), 1, 8), count($keywords));
	$now = time();
	$scores = array();

	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$candidate = $smcFunc['strtolower'](un_htmlspecialchars($row['subject']));
		$candidate_words = array_flip(preg_split('~[^\p{L}\p{N}]+~u', $candidate, -1, PREG_SPLIT_NO_EMPTY));

		$score = 0;
		$matched = 0;
		foreach ($keywords as $kw)
		{
			$len = $smcFunc['strlen']($kw);

			// A whole-word match counts for more than a partial one.
			if (isset($candidate_words[$kw]))
			{
				$score += 2 + $len / 4;
				$matched++;
			}
			elseif (strpos($candidate, $kw) !== false)
			{
				$score += 1 + $len / 6;
				$matched++;
			}
		}

		if ($matched < $need)
			continue;

		if ((int) $row['id_board'] == $id_board)
			$score += 0.75;

		// Small nudges for newer and busier topics.
		$age_days = max(0, ($now - (int) $row['poster_time']) / 86400);
		$score += max(0, 1 - $age_days / 365);
		$score += log10((int) $row['num_replies'] + 1) * 0.3;

		$scores[(int) $row['id_topic']] = $score;
	}
	$smcFunc['db_free_result']($request);

	uksort($scores, function ($a, $b) use ($scores)
	{
		return $scores[$a] == $scores[$b] ? $b - $a : ($scores[$a] < $scores[$b] ? 1 : -1);
	});

	// More than will be shown, as not everybody can see every board.
	return array_slice(array_keys($scores), 0, 60);
}

/**
 * Find and build the related topics for a topic.
 *
 * @return array Items ready for the template, minus viewer formatting.
 */
function rtopics_find($id_topic, $id_board, $id_cat, $excluded)
{
	global $smcFunc;

	$limit = rtopics_clamp(rtopics_opt('count'), 1, 12);
	list ($where, $params) = rtopics_conditions($id_topic, $id_board, $id_cat, $excluded);
	$where[] = '{query_see_board}';

	$select = '
			t.id_topic, t.id_board, t.id_first_msg, t.num_replies, t.num_views, b.name AS board_name
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)';

	// 1. Topics with a similar subject. Are they still there, and can this
	// member see them?
	$picked = array();
	$ids = rtopics_matches($id_topic, $id_board, $id_cat, $excluded);
	if (!empty($ids))
	{
		$request = $smcFunc['db_query']('', '
			SELECT' . $select . '
			WHERE t.id_topic IN ({array_int:matches})
				AND ' . implode('
				AND ', $where),
			array_merge($params, array('matches' => $ids))
		);
		$visible = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$visible[(int) $row['id_topic']] = $row;
		$smcFunc['db_free_result']($request);

		foreach ($ids as $id)
			if (isset($visible[$id]) && count($picked) < $limit)
				$picked[$id] = $visible[$id] + array('is_match' => true);
	}

	// 2. Not enough? Fill up with the latest topics.
	$fallback = rtopics_opt('fallback');
	if (count($picked) < $limit && in_array($fallback, array('board', 'recent')))
	{
		if ($fallback == 'board')
			$where[] = 't.id_board = {int:current_board}';

		if (!empty($picked))
		{
			$where[] = 't.id_topic NOT IN ({array_int:already})';
			$params['already'] = array_keys($picked);
		}
		$params['need'] = $limit - count($picked);

		$request = $smcFunc['db_query']('', '
			SELECT' . $select . '
			WHERE ' . implode('
				AND ', $where) . '
			ORDER BY t.id_last_msg DESC
			LIMIT {int:need}',
			$params
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$picked[(int) $row['id_topic']] = $row + array('is_match' => false);
		$smcFunc['db_free_result']($request);
	}

	return empty($picked) ? array() : rtopics_build_items($picked);
}

/**
 * Load first-post details and turn rows into template items. Always done for
 * the member who is looking, as censoring, pictures and what can be read all
 * depend on them.
 *
 * @param array $picked Rows keyed by topic ID, in display order.
 * @return array
 */
function rtopics_build_items($picked)
{
	global $smcFunc, $scripturl, $modSettings, $board;

	$msg_ids = array();
	foreach ($picked as $row)
		$msg_ids[] = (int) $row['id_first_msg'];

	$style = rtopics_opt('style');
	$want_excerpt = (bool) rtopics_opt('show_excerpt');

	// Overlay always has a picture area, Cards only when "Show pictures" is
	// on.
	$want_images = $style == 'overlay' || ($style == 'cards' && rtopics_opt('show_image'));

	// First post subjects and authors, and the text if it's going to be
	// used.
	$details = array();
	$request = $smcFunc['db_query']('', '
		SELECT m.id_msg, m.subject, m.poster_time, m.id_member, COALESCE(mem.real_name, m.poster_name) AS poster_name' . ($want_excerpt || $want_images ? ', m.body' : '') . '
		FROM {db_prefix}messages AS m
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
		WHERE m.id_msg IN ({array_int:msgs})',
		array('msgs' => $msg_ids)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$details[(int) $row['id_msg']] = $row + array('body' => '');
	$smcFunc['db_free_result']($request);

	// First image attachment of each first post.
	$attachments = array();
	if ($want_images && !empty($modSettings['attachmentEnable']))
	{
		$request = $smcFunc['db_query']('', '
			SELECT a.id_attach, a.id_msg, a.id_thumb
			FROM {db_prefix}attachments AS a
			WHERE a.id_msg IN ({array_int:msgs})
				AND a.attachment_type = {int:normal}
				AND a.width > {int:zero}
				AND a.approved = {int:is_approved}
			ORDER BY a.id_attach',
			array(
				'msgs' => $msg_ids,
				'normal' => 0,
				'zero' => 0,
				'is_approved' => 1,
			)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			if (!isset($attachments[(int) $row['id_msg']]))
				$attachments[(int) $row['id_msg']] = !empty($row['id_thumb']) ? (int) $row['id_thumb'] : (int) $row['id_attach'];
		}
		$smcFunc['db_free_result']($request);
	}

	// Where can they see attachments? We already know for this board.
	$allowed_here = !empty($attachments) && allowedTo('view_attachments');
	$allowed_boards = null;

	$title_len = rtopics_clamp(rtopics_opt('title_length'), 20, 200);
	$excerpt_len = rtopics_clamp(rtopics_opt('excerpt_length'), 30, 400);

	$items = array();
	foreach ($picked as $id_topic => $row)
	{
		if (!isset($details[(int) $row['id_first_msg']]))
			continue;
		$detail = $details[(int) $row['id_first_msg']];

		$subject = $detail['subject'];
		censorText($subject);

		$plain = un_htmlspecialchars($subject);
		$initial = $smcFunc['strtoupper']($smcFunc['substr'](preg_replace('~[^\p{L}\p{N}]+~u', '', $plain), 0, 1));

		// Picture for the card.
		$image = '';
		$is_video = false;
		if ($want_images)
		{
			$can_view = false;
			if (isset($attachments[(int) $row['id_first_msg']]))
			{
				if ((int) $row['id_board'] === (int) $board)
					$can_view = $allowed_here;
				else
				{
					if ($allowed_boards === null)
						$allowed_boards = boardsAllowedTo('view_attachments');
					$can_view = $allowed_boards === array(0) || in_array((int) $row['id_board'], $allowed_boards);
				}
			}

			if ($can_view)
				$image = $scripturl . '?action=dlattach;topic=' . $id_topic . '.0;attach=' . $attachments[(int) $row['id_first_msg']] . ';image';
			else
				list($image, $is_video) = rtopics_body_image($detail['body']);
		}

		$excerpt = $want_excerpt ? rtopics_excerpt($detail['body'], $excerpt_len) : '';

		$items[] = array(
			'id' => $id_topic,
			'href' => $scripturl . '?topic=' . $id_topic . '.0',
			'subject' => rtopics_escape(shorten_subject($plain, $title_len)),
			'subject_full' => rtopics_escape($plain),
			'excerpt' => $excerpt,
			'image' => $image,
			'is_video' => $is_video,
			'initial' => $initial !== '' ? $smcFunc['htmlspecialchars']($initial) : '#',
			'hue' => ((int) $row['id_board'] * 67 + 205) % 360,
			'board' => array(
				'id' => (int) $row['id_board'],
				'name' => rtopics_escape($row['board_name']),
			),
			'poster' => array(
				'id' => (int) $detail['id_member'],
				'name' => rtopics_escape($detail['poster_name']),
			),
			'timestamp' => (int) $detail['poster_time'],
			'replies' => (int) $row['num_replies'],
			'views' => (int) $row['num_views'],
			'is_match' => $row['is_match'],
		);
	}

	return $items;
}

/**
 * Find a picture in a post body: an [img] tag first, then a YouTube link.
 *
 * @param string $body
 * @return array (url, is_video)
 */
function rtopics_body_image($body)
{
	global $modSettings;

	if (preg_match('~\[img(?:\s[^\]]*)?\]\s*(https?://[^\s\[\]"<>]+?)\s*\[/img\]~i', $body, $match))
	{
		$url = un_htmlspecialchars($match[1]);

		if (!empty($modSettings['image_proxy_enabled']) && function_exists('get_proxied_url'))
			$url = get_proxied_url($url);

		return array($url, false);
	}

	if (preg_match('~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:\S*?&(?:amp;)?)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', $body, $match)
		|| preg_match('~\[youtube[^\]]*\]\s*([A-Za-z0-9_-]{11})\s*\[/youtube\]~i', $body, $match))
		return array('https://i.ytimg.com/vi/' . $match[1] . '/hqdefault.jpg', true);

	return array('', false);
}

/**
 * Plain-text preview of a post.
 *
 * @param string $body Raw BBC body.
 * @param int $length
 * @return string HTML-safe text.
 */
function rtopics_excerpt($body, $length)
{
	if ($body === '')
		return '';

	// Quotes, code and pictures don't make good previews.
	$body = preg_replace('~\[(quote|code|spoiler|hide|php|html|img|youtube|attach)(?:[\s=][^\]]*)?\].*?\[/\1\]~is', ' ', $body);
	$body = preg_replace('~\[attach[^\]]*\]~i', ' ', $body);

	censorText($body);

	$text = parse_bbc($body, false);
	$text = preg_replace('~<br\s*/?>|</(?:p|div|li|h\d)>~i', ' ', $text);
	$text = strip_tags($text);
	$text = trim(preg_replace('~\s+~u', ' ', $text));

	if ($text === '')
		return '';

	return rtopics_escape(shorten_subject(un_htmlspecialchars($text), $length));
}

/**
 * Only allow simple colour values in the accent setting.
 */
function rtopics_sanitize_color($color)
{
	$color = is_string($color) ? trim($color) : '';

	if (preg_match('~^#(?:[0-9a-f]{3}|[0-9a-f]{6})$~i', $color))
		return $color;

	return '#3a70c0';
}
