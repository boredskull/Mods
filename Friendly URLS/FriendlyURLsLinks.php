<?php
// SPDX-License-Identifier: ISC
if (!defined('SMF'))
	exit;

/** Writes friendly links: into pages, feeds and redirects. */
class BsfLinks
{
	private static $feed = false;
	private static $visibleTitles = array('board' => array(), 'topic' => array(), 'member' => array());
	// Titles looked up from the database for this request (permission checked).
	private static $resolved = array('board' => array(), 'topic' => array(), 'member' => array());
	// Titles found in $context.
	private static $harvest = null;
	// Message ID => topic ID, for ?msg= links.
	private static $msgTopic = array();

	/** The board and topic SMF has just loaded for this visitor. */
	public static function seen()
	{
		global $context, $board_info;
		if (!empty($context['current_board']) && isset($board_info['name']))
			self::$visibleTitles['board'][$context['current_board']] = $board_info['name'];
		if (!empty($context['current_topic']) && isset($context['subject']))
			self::$visibleTitles['topic'][$context['current_topic']] = $context['subject'];
	}

	public static function slug($title)
	{
		global $modSettings;
		$text = html_entity_decode(strip_tags((string) $title), ENT_QUOTES, 'UTF-8');
		if (!empty($modSettings['bsf_slug_ascii']))
			$text = self::ascii($text);
		$text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
		// Apostrophes join words: "What's new" becomes whats-new, not what-s-new.
		$text = (string) preg_replace("~(?<=[\\p{L}\\p{N}])['\u{2019}\u{2018}`\u{00B4}](?=[\\p{L}\\p{N}])~u", '', $text);
		$text = trim((string) preg_replace('~[^\p{L}\p{N}\p{M}]+~u', '-', $text), '-');
		$stop = self::stopWords();
		if ($stop && $text !== '')
		{
			$kept = array();
			foreach (explode('-', $text) as $word)
				if (!isset($stop[$word]))
					$kept[] = $word;
			// Never strip a title down to nothing.
			if ($kept)
				$text = implode('-', $kept);
		}
		$max = self::slugLength();
		preg_match('~^.{0,' . $max . '}~us', $text, $short);
		$slug = $short[0] ?? '';
		// Prefer to cut at a word boundary when the title was trimmed.
		if ($slug !== $text && ($cut = strrpos($slug, '-')) !== false && $cut >= strlen($slug) / 2)
			$slug = substr($slug, 0, $cut);
		$slug = rtrim($slug, '-');
		return rawurlencode($slug === '' ? '-' : $slug);
	}
	private static function stopWords()
	{
		global $modSettings;
		static $cache = array();
		$raw = (string) ($modSettings['bsf_stopwords'] ?? '');
		if (!isset($cache[$raw]))
		{
			$cache[$raw] = array();
			$lower = function_exists('mb_strtolower') ? mb_strtolower($raw, 'UTF-8') : strtolower($raw);
			foreach (preg_split('~[\s,;]+~u', $lower, -1, PREG_SPLIT_NO_EMPTY) as $word)
				$cache[$raw][$word] = true;
		}
		return $cache[$raw];
	}
	private static function slugLength()
	{
		global $modSettings;
		$len = (int) ($modSettings['bsf_slug_length'] ?? 72);
		return $len < 16 || $len > 72 ? 72 : $len;
	}
	private static function ascii($text)
	{
		static $tr = null;
		if ($tr === null)
			$tr = class_exists('Transliterator') ? (Transliterator::create('Any-Latin; Latin-ASCII') ?: false) : false;
		if ($tr && ($out = $tr->transliterate($text)) !== false)
			return $out;
		if (function_exists('iconv') && ($out = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text)) !== false)
			return $out;
		return $text;
	}
	public static function url($kind, $id, $title, $start = '0')
	{
		$tail = $kind !== 'member' && (string) $start !== '0' ? $start . '/' : '';
		return BsfUrls::prefix() . BsfUrls::name($kind) . '/' . (int) $id . '/' . self::slug($title) . '/' . $tail;
	}
	/**
	 * Public helper for other mods (sitemaps, newsletters, digests): returns the
	 * friendly URL when that kind is published, otherwise the standard SMF URL.
	 * $kind is board, topic or member. The caller must only pass titles the
	 * reader is allowed to see.
	 */
	public static function link($kind, $id, $title, $start = '0')
	{
		global $scripturl, $modSettings;
		if (!isset(BsfUrls::KINDS[$kind]))
			return '';
		if (!empty($modSettings[BsfUrls::SETTINGS[$kind]]) && ($kind === 'member' || BsfUrls::validStart($start)))
			return self::url($kind, $id, $title, $start);
		return $kind === 'member' ? $scripturl . '?action=profile;u=' . (int) $id : $scripturl . '?' . $kind . '=' . (int) $id . '.' . $start;
	}
	/** Where a page or extension action is published, or null. */
	public static function actionUrl($action)
	{
		global $modSettings;
		if (!empty($modSettings['bsf_pages']) && ($page = array_search($action, BsfUrls::PAGES, true)) !== false)
			return BsfUrls::prefix() . BsfUrls::name('page') . '/' . $page . '/';
		if (!empty($modSettings['bsf_extensions']) && ($path = array_search($action, BsfUrls::extensions(), true)) !== false)
			return BsfUrls::prefix() . BsfUrls::name('extension') . '/' . $path . '/';
		return null;
	}
	/** Titles this page already shows to this visitor. Boards and members are found wherever SMF put them. */
	private static function titles()
	{
		global $context, $user_profile;
		$titles = self::$visibleTitles;
		foreach (self::$resolved as $kind => $list)
			foreach ($list as $id => $title)
				if ($title !== false && !isset($titles[$kind][$id]))
					$titles[$kind][$id] = $title;
		if (self::$harvest === null)
		{
			self::$harvest = array('board' => array(), 'member' => array(), 'topic' => array());
			foreach ((array) $context as $value)
				if (is_array($value))
					self::harvest($value, 0);
			foreach ((array) $user_profile as $id => $profile)
				if (isset($profile['real_name']))
					self::$harvest['member'][$id] = $profile['real_name'];
			foreach ((array) ($context['topics'] ?? array()) as $topic)
				if (isset($topic['id'], $topic['first_post']['subject']))
					self::$harvest['topic'][$topic['id']] = $topic['first_post']['subject'];
			// Profile links stay as they are for visitors who can't open them.
			if (!allowedTo('profile_view'))
				self::$harvest['member'] = array();
		}
		foreach (self::$harvest as $kind => $list)
			$titles[$kind] += $list;
		return $titles;
	}

	/** Looks for arrays with a name, and the address of a board or member. */
	private static function harvest(array $list, $depth)
	{
		global $scripturl;
		$url = $list['href'] ?? $list['url'] ?? null;
		if (is_string($url) && isset($list['name']) && is_string($list['name']) && $list['name'] !== '' && strpos($url, $scripturl) === 0
			&& preg_match('~^\?(?:(board)=([1-9][0-9]*)\.0|action=profile;u=([1-9][0-9]*))$~D', substr($url, strlen($scripturl)), $m))
			self::$harvest[$m[1] === 'board' ? 'board' : 'member'][$m[1] === 'board' ? $m[2] : $m[3]] = $list['name'];
		if ($depth < 5)
			foreach ($list as $value)
				if (is_array($value))
					self::harvest($value, $depth + 1);
	}

	/**
	 * Look up titles for links SMF printed without a visible title on the page
	 * (last post columns, recent posts, info centre, links inside posts, post
	 * permalinks, profile links, feeds). Only boards the current member can see
	 * and approved topics and posts are used, and subjects are censored, so a
	 * slug never reveals more than SMF would show. Member names are only used
	 * for viewers allowed to see profiles.
	 */
	public static function resolve(array $wanted, $force = false)
	{
		global $smcFunc, $modSettings, $user_info;
		if ((!$force && empty($modSettings['bsf_resolve'])) || empty($smcFunc['db_query']) || empty($user_info['query_see_board']))
			return;
		$known = self::titles();

		// Post permalinks: find the topic first, then resolve that topic's title.
		$msgs = array();
		foreach (array_unique(array_map('intval', $wanted['msg'] ?? array())) as $id)
			if ($id > 0 && !array_key_exists($id, self::$msgTopic))
				$msgs[] = $id;
		$msgs = array_slice($msgs, 0, 500);
		if ($msgs && !empty($modSettings['bsf_topic']))
		{
			foreach ($msgs as $id)
				self::$msgTopic[$id] = null;
			$request = $smcFunc['db_query']('', '
				SELECT m.id_msg, m.id_topic, f.subject
				FROM {db_prefix}messages AS m
					INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
					INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
					INNER JOIN {db_prefix}messages AS f ON (f.id_msg = t.id_first_msg)
				WHERE m.id_msg IN ({array_int:ids})
					AND m.approved = {int:approved}
					AND t.approved = {int:approved}
					AND {query_see_board}',
				array('ids' => $msgs, 'approved' => 1)
			);
			while ($row = $smcFunc['db_fetch_row']($request))
			{
				self::$msgTopic[(int) $row[0]] = (int) $row[1];
				if (empty(self::$resolved['topic'][(int) $row[1]]))
				{
					censorText($row[2]);
					self::$resolved['topic'][(int) $row[1]] = $row[2];
				}
			}
			$smcFunc['db_free_result']($request);
		}

		foreach (array('topic', 'board', 'member') as $kind)
		{
			if ($kind === 'member' && (empty($modSettings['bsf_members']) || !function_exists('allowedTo') || !allowedTo('profile_view')))
				continue;
			$ids = array();
			foreach (array_unique(array_map('intval', $wanted[$kind] ?? array())) as $id)
				if ($id > 0 && !isset($known[$kind][$id]) && !array_key_exists($id, self::$resolved[$kind]))
					$ids[] = $id;
			$ids = array_slice($ids, 0, 500);
			if (!$ids)
				continue;
			foreach ($ids as $id)
				self::$resolved[$kind][$id] = false;
			if ($kind === 'topic')
				$request = $smcFunc['db_query']('', '
					SELECT t.id_topic, m.subject
					FROM {db_prefix}topics AS t
						INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
						INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
					WHERE t.id_topic IN ({array_int:ids})
						AND t.approved = {int:approved}
						AND {query_see_board}',
					array('ids' => $ids, 'approved' => 1)
				);
			elseif ($kind === 'board')
				$request = $smcFunc['db_query']('', '
					SELECT b.id_board, b.name
					FROM {db_prefix}boards AS b
					WHERE b.id_board IN ({array_int:ids})
						AND {query_see_board}',
					array('ids' => $ids)
				);
			else
				$request = $smcFunc['db_query']('', '
					SELECT id_member, real_name
					FROM {db_prefix}members
					WHERE id_member IN ({array_int:ids})
						AND is_activated = {int:active}',
					array('ids' => $ids, 'active' => 1)
				);
			while ($row = $smcFunc['db_fetch_row']($request))
			{
				$title = $row[1];
				if ($kind === 'topic' && function_exists('censorText'))
					censorText($title);
				self::$resolved[$kind][(int) $row[0]] = $title;
			}
			$smcFunc['db_free_result']($request);
		}
	}
	public static function format($url, $titles)
	{
		global $scripturl, $modSettings;
		if (strpos($url, $scripturl) !== 0)
			return $url;
		$tail = substr($url, strlen($scripturl));
		if (preg_match('~^\?action=([a-z][a-z0-9_]*)$~iD', $tail, $m))
			return self::actionUrl($m[1]) ?? $url;
		if (preg_match('~^\?action=profile;u=([1-9][0-9]{0,9})(#[A-Za-z0-9_-]+)?$~D', $tail, $m))
			return !empty($modSettings['bsf_members']) && isset($titles['member'][$m[1]]) ? self::url('member', $m[1], $titles['member'][$m[1]]) . ($m[2] ?? '') : $url;
		if (preg_match('~^\?msg=([1-9][0-9]{0,9})(#[A-Za-z0-9_-]+)?$~D', $tail, $m))
		{
			$topic = self::$msgTopic[(int) $m[1]] ?? null;
			if (empty($modSettings['bsf_topic']) || !$topic || !isset($titles['topic'][$topic]))
				return $url;
			return self::url('topic', $topic, $titles['topic'][$topic], 'msg' . $m[1]) . ($m[2] ?? '#msg' . $m[1]);
		}
		// SMF may have already formatted Location headers using its queryless option.
		if (preg_match('~^/(board|topic),([0-9]+\.[a-z0-9]+)\.html(#[a-zA-Z0-9_-]+)?$~D', $tail, $old))
			$tail = '?' . $old[1] . '=' . $old[2] . ($old[3] ?? '');
		if (!preg_match('~^\?(board|topic)=([1-9][0-9]{0,9})(?:\.(0|[1-9][0-9]*|new|msg(?:0|[1-9][0-9]*)|from[1-9][0-9]*))?((?:[;&](?:sort=[a-z_]+|desc|asc|all|boardseen|topicseen))*)(#[A-Za-z0-9_-]+)?$~D', $tail, $m))
			return $url;
		list(, $kind, $id) = $m;
		$start = $m[3] !== '' ? $m[3] : '0';
		if (empty($modSettings['bsf_' . $kind]) || ($kind === 'board' && !ctype_digit($start)) || !isset($titles[$kind][$id]))
			return $url;
		$options = ltrim(str_replace(';', '&', $m[4]), '&');
		$link = self::url($kind, $id, $titles[$kind][$id], $start);
		return $link . ($options === '' ? '' : '?' . $options) . ($m[5] ?? '');
	}
	/** IDs in the links on the page that could be made friendly. Links with extra options are left out, as format() leaves them alone. */
	private static function wantedIn($text)
	{
		global $scripturl;
		$wanted = array('board' => array(), 'topic' => array(), 'msg' => array(), 'member' => array());
		if (preg_match_all('~' . preg_quote($scripturl, '~') . '(?:\?(?:(?:(topic|board)=([1-9][0-9]{0,9})(?:\.[a-z0-9]+)?|(msg)=([1-9][0-9]{0,9}))(?=["\x27#<\s]|$|(?:;|&amp;|&)(?:sort=|desc|asc|all|boardseen|topicseen))|action=profile;u=([1-9][0-9]{0,9})(?=["\x27#<\s]|$))|/(board|topic),([1-9][0-9]{0,9}))~', $text, $found, PREG_SET_ORDER))
			foreach ($found as $hit)
			{
				if (!empty($hit[1]))
					$wanted[$hit[1]][$hit[2]] = $hit[2];
				elseif (!empty($hit[3]))
					$wanted['msg'][$hit[4]] = $hit[4];
				elseif (!empty($hit[5]))
					$wanted['member'][$hit[5]] = $hit[5];
				else
					$wanted[$hit[6]][$hit[7]] = $hit[7];
			}
		return $wanted;
	}

	public static function buffer($html)
	{
		global $context, $modSettings, $scripturl;
		if (strpos($html, $scripturl) === false)
			return $html;
		// The posts shown on a topic page belong to that topic, so there's no need to look those up.
		if (!empty($context['current_topic']) && empty($_REQUEST['action']) && preg_match_all('~\sid="msg([1-9][0-9]*)"~', $html, $posts))
			self::$msgTopic += array_fill_keys($posts[1], (int) $context['current_topic']);
		if (!empty($modSettings['bsf_resolve']))
			self::resolve(self::wantedIn($html));
		$titles = self::titles();
		// Comments, scripts and other tags are stepped over whole, so quoted text can't be mistaken for a link.
		$pattern = <<<'REGEX'
~(?:<!--.*?(?:-->|$)|<(script|style|textarea|title)\b(?:[^>"']++|"[^"]*"|'[^']*')*+>.*?(?:</\1\s*>|$)|<(?!(?:a|link|meta)\s)[a-z][\w:-]*(?:[^>"']++|"[^"]*"|'[^']*')*+>)(*SKIP)(*FAIL)|<(a|link|meta)\s(?:[^>"']++|"[^"]*"|'[^']*')*+>~is
REGEX;
		$result = preg_replace_callback($pattern, function ($match) use ($titles, $scripturl) {
			$tag = $match[0];
			// SMF opens these in a popup and adds to the address itself, so they have to stay as they are.
			if (strpos($tag, $scripturl) === false || strpos($tag, 'reqOverlayDiv') !== false)
				return $tag;
			$meta = strcasecmp($match[2], 'meta') === 0;
			if ($meta && strpos($tag, 'og:url') === false)
				return $tag;
			return preg_replace_callback('~(\s+)([^\s=/>]+)(?:\s*=\s*("[^"]*"|\x27[^\x27]*\x27|[^\s>]+))?~', function ($attr) use ($titles, $meta) {
				if (strcasecmp($attr[2], $meta ? 'content' : 'href') || empty($attr[3]) || !in_array($attr[3][0], array('"', "'"), true))
					return $attr[0];
				$old = html_entity_decode(substr($attr[3], 1, -1), ENT_QUOTES, 'UTF-8');
				$new = self::format($old, $titles);
				return $new === $old ? $attr[0] : $attr[1] . $attr[2] . '="' . htmlspecialchars($new, ENT_QUOTES, 'UTF-8') . '"';
			}, $tag);
		}, $html);
		return $result === null ? $html : $result;
	}

	/** integrate_xml_data: look up every title the feed will link to, in one pass. */
	public static function feedData(&$xml_data)
	{
		$text = array();
		array_walk_recursive($xml_data, function ($value) use (&$text) {
			if (is_string($value))
				$text[] = $value;
		});
		self::resolve(self::wantedIn(implode("\n", $text)), true);
		self::$feed = self::titles();
	}

	/** integrate_fix_url: called by SMF for every forum URL written into a feed. */
	public static function fixUrl(&$val)
	{
		if (self::$feed)
			$val = self::format($val, self::$feed);
	}

	public static function redirect(&$location)
	{
		global $modSettings, $scripturl;
		if (strpos($location, $scripturl) !== 0)
			return;
		if (!empty($modSettings['bsf_resolve']))
			self::resolve(self::wantedIn($location));
		$location = self::format($location, self::titles());
	}
}
