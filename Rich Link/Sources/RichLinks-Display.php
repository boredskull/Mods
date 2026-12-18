<?php

/**
 * Rich Link Previews: showing the cards in topics.
 *
 * All that a topic page needs. Finding links and fetching their details is in RichLinks.php.
 *
 * @package RichLinkPreviews
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	die('No direct access...');

class RichLinks_Display
{
	const VERSION = '1.1.0';

	/* ------------------------------------------------------------------
	 * Hooks
	 * ---------------------------------------------------------------- */

	/**
	 * integrate_display_message_list: load every preview for the page in one query.
	 */
	public static function displayMessageList(&$messages, &$posters)
	{
		global $modSettings, $context, $smcFunc;

		if (empty($modSettings['richlinks_enabled']) || empty($messages))
			return;

		$request = $smcFunc['db_query']('', '
			SELECT rl.id_msg, rl.position, rl.link_type, rl.ref_id, rl.url,
				c.title, c.description, c.image, c.site_name, c.status
			FROM {db_prefix}rich_links_msg AS rl
				LEFT JOIN {db_prefix}rich_links_cache AS c ON (c.url_hash = rl.url_hash AND rl.link_type = {string:web})
			WHERE rl.id_msg IN ({array_int:messages})
			ORDER BY rl.id_msg, rl.position',
			array(
				'messages' => array_map('intval', $messages),
				'web' => 'web',
			)
		);

		$rows = array();
		$topics = array();
		$boards = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$rows[] = $row;

			if ($row['link_type'] === 'topic')
				$topics[(int) $row['ref_id']] = (int) $row['ref_id'];
			elseif ($row['link_type'] === 'board')
				$boards[(int) $row['ref_id']] = (int) $row['ref_id'];
		}
		$smcFunc['db_free_result']($request);

		if (empty($rows))
			return;

		loadLanguage('RichLinks');

		$internal = self::loadInternal($topics, $boards);
		$show_images = !empty($modSettings['richlinks_images']);
		$max = self::maxPerPost();
		$context['richlinks_cards'] = array();

		foreach ($rows as $row)
		{
			$id_msg = (int) $row['id_msg'];
			if (isset($context['richlinks_cards'][$id_msg]) && count($context['richlinks_cards'][$id_msg]) >= $max)
				continue;

			$card = null;

			if ($row['link_type'] === 'web')
				$card = self::webCard($row, $show_images);
			elseif ($row['link_type'] === 'topic' && isset($internal['topics'][(int) $row['ref_id']]))
				$card = $internal['topics'][(int) $row['ref_id']];
			elseif ($row['link_type'] === 'board' && isset($internal['boards'][(int) $row['ref_id']]))
				$card = $internal['boards'][(int) $row['ref_id']];

			if ($card === null)
				continue;

			$card['href'] = $smcFunc['htmlspecialchars']($row['url'], ENT_QUOTES);
			$context['richlinks_cards'][$id_msg][] = $card;
		}

		if (!empty($context['richlinks_cards']))
		{
			loadTemplate('RichLinks');
			// Kept out of SMF's combined file. Only some topics have cards, and joining in would
			// make visitors download the whole forum stylesheet again for those.
			loadCSSFile('richlinks.css', array('minimize' => false, 'seed' => self::VERSION), 'smf_richlinks');
		}
	}

	/**
	 * integrate_prepare_display_context
	 */
	public static function prepareDisplayContext(&$output, &$message, $counter = 0)
	{
		global $context;

		if (empty($output['id']) || empty($context['richlinks_cards'][$output['id']]) || !function_exists('template_richlinks_block'))
			return;

		$output['body'] .= template_richlinks_block($context['richlinks_cards'][$output['id']]);
	}

	protected static function webCard(array $row, $show_images)
	{
		global $smcFunc;

		$domain = preg_replace('~^www\.~', '', self::lowerText((string) parse_url($row['url'], PHP_URL_HOST)));
		if (function_exists('idn_to_utf8') && strpos($domain, 'xn--') !== false)
			$domain = idn_to_utf8($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $domain;

		$has_metadata = !empty($row['status']) && !empty($row['title']);
		$image = '';
		if ($has_metadata && $show_images && !empty($row['image']))
			$image = function_exists('get_proxied_url') ? get_proxied_url($row['image']) : $row['image'];

		// The hyperlink itself can still be previewed when external sites
		// reject automated requests. Never use untrusted HTML in the card.
		$site = $has_metadata && !empty($row['site_name']) ? $row['site_name'] : $domain;
		$title = $has_metadata ? $row['title'] : $domain;
		$description = $has_metadata ? (string) $row['description'] : self::cleanText($row['url'], 200);

		return array(
			'internal' => false,
			'title' => $smcFunc['htmlspecialchars']($title, ENT_QUOTES),
			'description' => $smcFunc['htmlspecialchars']($description, ENT_QUOTES),
			'image' => $smcFunc['htmlspecialchars']($image, ENT_QUOTES),
			'site' => $smcFunc['htmlspecialchars']($site, ENT_QUOTES),
			'domain' => self::lowerText($site) === $domain ? '' : $smcFunc['htmlspecialchars']($domain, ENT_QUOTES),
			'meta' => '',
		);
	}

	/**
	 * Topic and board cards are built live, so they respect the viewer's
	 * board access and always show the current title.
	 */
	protected static function loadInternal(array $topics, array $boards)
	{
		global $smcFunc, $modSettings, $txt, $context;

		$out = array('topics' => array(), 'boards' => array());
		if (empty($modSettings['richlinks_internal']) || (empty($topics) && empty($boards)))
			return $out;

		$site = !empty($context['forum_name_html_safe']) ? $context['forum_name_html_safe'] : $smcFunc['htmlspecialchars']($context['forum_name'], ENT_QUOTES);

		if (!empty($topics))
		{
			$request = $smcFunc['db_query']('', '
				SELECT t.id_topic, t.num_replies, m.subject, m.body,
					COALESCE(mem.real_name, m.poster_name) AS poster_name, b.name AS board_name
				FROM {db_prefix}topics AS t
					INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
					INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
					LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
				WHERE t.id_topic IN ({array_int:topics})
					AND {query_see_board}' . (!empty($modSettings['postmod_active']) ? '
					AND t.approved = {int:approved}' : ''),
				array(
					'topics' => array_values($topics),
					'approved' => 1,
				)
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$out['topics'][(int) $row['id_topic']] = array(
					'internal' => true,
					'title' => self::escapeStored($row['subject']),
					'description' => self::snippet($row['body'], 220),
					'image' => '',
					'site' => $site,
					'domain' => '',
					'meta' => self::escapeStored($row['board_name'])
						. ' &middot; ' . sprintf($txt['richlinks_started_by'], self::escapeStored($row['poster_name']))
						. ' &middot; ' . sprintf($txt['richlinks_replies'], comma_format($row['num_replies'])),
				);
			$smcFunc['db_free_result']($request);
		}

		if (!empty($boards))
		{
			$request = $smcFunc['db_query']('', '
				SELECT b.id_board, b.name, b.description, b.num_topics, b.num_posts
				FROM {db_prefix}boards AS b
				WHERE b.id_board IN ({array_int:boards})
					AND {query_see_board}',
				array('boards' => array_values($boards))
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$out['boards'][(int) $row['id_board']] = array(
					'internal' => true,
					'title' => self::escapeStored($row['name']),
					'description' => self::snippet($row['description'], 220),
					'image' => '',
					'site' => $site,
					'domain' => '',
					'meta' => sprintf($txt['richlinks_board_stats'], comma_format($row['num_topics']), comma_format($row['num_posts'])),
				);
			$smcFunc['db_free_result']($request);
		}

		return $out;
	}

	/**
	 * Short plain-text extract of a stored (already HTML-escaped) body.
	 */
	protected static function snippet($body, $length)
	{
		$body = self::stripBlocks((string) $body, array('quote', 'code', 'php', 'html', 'spoiler', 'hide', 'img'));
		if ($body === null)
			return '';

		$body = preg_replace('~<br\s*/?>~i', ' ', $body);
		$body = preg_replace('~\[/?[a-z][^\]]*\]~i', '', $body);
		$body = trim((string) preg_replace('~\s+~u', ' ', strip_tags($body)));

		$body = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$body = self::cleanText($body, $length);
		return self::escapeStored($body);
	}

	/* ------------------------------------------------------------------
	 * Helpers, also used by RichLinks
	 * ---------------------------------------------------------------- */

	/**
	 * Remove BBCode blocks (and their contents), innermost first so
	 * nested quotes are handled.
	 *
	 * @return string|null Null on a PCRE failure.
	 */
	public static function stripBlocks($text, array $tags)
	{
		$tag_list = implode('|', array_map('preg_quote', $tags));
		$pattern = '~\[(' . $tag_list . ')(?=[\s=\]])[^\]]*\](?:(?!\[\1[\s=\]]).)*?\[/\1\]~is';

		for ($i = 0; $i < 50; $i++)
		{
			$new = preg_replace($pattern, ' ', $text);
			if ($new === null)
				return null;
			if ($new === $text)
				break;
			$text = $new;
		}

		return $text;
	}

	/**
	 * Plain text only: entities decoded, tags, control and bidi-override
	 * characters removed, whitespace collapsed, and shortened.
	 */
	public static function cleanText($text, $max)
	{
		$text = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = strip_tags($text);
		$text = (string) preg_replace('~[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]~u', '', $text);
		$text = trim((string) preg_replace('~\s+~u', ' ', $text));

		if (self::textLength($text) > $max)
			$text = rtrim(self::textSubstr($text, 0, $max - 1)) . '…';

		return $text;
	}

	/**
	 * Normalise both SMF's pre-escaped fields and raw database values into
	 * exactly one HTML-escaped output string.
	 */
	protected static function escapeStored($value)
	{
		$value = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	protected static function lowerText($text)
	{
		return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
	}

	protected static function textLength($text)
	{
		if (function_exists('mb_strlen'))
			return mb_strlen($text, 'UTF-8');
		if (function_exists('iconv_strlen'))
		{
			$length = @iconv_strlen($text, 'UTF-8');
			if ($length !== false)
				return $length;
		}
		return preg_match_all('/./us', $text, $matches) !== false ? count($matches[0]) : strlen($text);
	}

	protected static function textSubstr($text, $start, $length)
	{
		if (function_exists('mb_substr'))
			return mb_substr($text, $start, $length, 'UTF-8');
		if (function_exists('iconv_substr'))
		{
			$part = @iconv_substr($text, $start, $length, 'UTF-8');
			if ($part !== false)
				return $part;
		}
		return preg_match_all('/./us', $text, $matches) !== false ? implode('', array_slice($matches[0], $start, $length)) : substr($text, $start, $length);
	}

	public static function maxPerPost()
	{
		global $modSettings;

		return empty($modSettings['richlinks_max']) ? 3 : max(1, min(20, (int) $modSettings['richlinks_max']));
	}
}
