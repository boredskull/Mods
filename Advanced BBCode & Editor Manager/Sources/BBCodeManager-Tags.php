<?php

/**
 * Advanced BBCode & Editor Manager: custom BBCodes in posts.
 *
 * All that's needed to show a page. The editor, profiles and permissions are in
 * BBCodeManager.php, and the admin panel is in BBCodeManager-Admin.php.
 *
 * @package BBCodeManager
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

class BBM_Tags
{
	const VERSION = '1.2.0';
	const MAX_PARAMS = 6;

	public static $modes = array('parsed', 'unparsed', 'closed');
	public static $param_types = array('text', 'number', 'color', 'url', 'choice');
	public static $contexts = array('post', 'pm', 'signature');

	protected static $config = null;
	protected static $codes = null;
	protected static $profile = false;

	/**
	 * Tags, profiles, rules and tooltips, as one array.
	 *
	 * @param bool $fresh Straight from the tables, for the admin pages.
	 */
	public static function config($fresh = false)
	{
		global $smcFunc, $modSettings;

		if (!$fresh && self::$config !== null)
			return self::$config;

		$tips = !empty($modSettings['bbm_tooltips']) ? json_decode($modSettings['bbm_tooltips'], true) : array();
		$tips = is_array($tips) ? $tips : array();

		// Nearly every page shows some BBCode, if only in the news. Keeping a copy with SMF's
		// own settings means none of them have to ask the database for it.
		if (!$fresh && !empty($modSettings['bbm_config']) && is_array($saved = json_decode($modSettings['bbm_config'], true)) && isset($saved['tags'], $saved['profiles'], $saved['rules']))
			return self::$config = array('tooltips' => $tips) + $saved;

		$config = array('tags' => array(), 'profiles' => array(), 'rules' => array(), 'tooltips' => $tips);

		$request = $smcFunc['db_query']('', '
			SELECT id_tag, tag, title, description, mode, block_level, params, template,
				button, icon, tooltip, shortcut, enabled, sort_order
			FROM {db_prefix}bbm_tags
			ORDER BY sort_order, tag',
			array()
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$config['tags'][(int) $row['id_tag']] = self::normaliseTag($row);
		$smcFunc['db_free_result']($request);

		$request = $smcFunc['db_query']('', '
			SELECT id_profile, name, toolbar, allowed, is_default
			FROM {db_prefix}bbm_profiles
			ORDER BY name',
			array()
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$config['profiles'][(int) $row['id_profile']] = self::normaliseProfile($row);
		$smcFunc['db_free_result']($request);

		$request = $smcFunc['db_query']('', '
			SELECT id_rule, id_profile, contexts, boards, id_groups, priority
			FROM {db_prefix}bbm_rules
			ORDER BY priority DESC, id_rule',
			array()
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$config['rules'][(int) $row['id_rule']] = array(
				'id_rule' => (int) $row['id_rule'],
				'id_profile' => (int) $row['id_profile'],
				'contexts' => self::csvList($row['contexts'], false),
				'boards' => self::csvList($row['boards']),
				'groups' => self::csvList($row['id_groups']),
				'priority' => (int) $row['priority'],
			);
		$smcFunc['db_free_result']($request);

		if (!$fresh)
			self::store($config);

		return self::$config = $config;
	}

	/**
	 * Save the copy that every page uses.
	 */
	protected static function store(array $config)
	{
		global $modSettings;

		unset($config['tooltips']);
		$json = json_encode($config);

		// Does anything use this mod's own styles?
		$styles = 0;
		foreach ($config['tags'] as $tag)
			if ($tag['enabled'] && strpos(json_encode($tag), 'bbm-') !== false)
				$styles = 1;

		// MySQL can't hold more than this in a setting. Nobody should get near it, but if
		// they do, the tables are used instead.
		if ($json === false || strlen($json) > 65000)
			$json = '-';

		if (!isset($modSettings['bbm_config'], $modSettings['bbm_styles']) || $modSettings['bbm_config'] !== $json || (int) $modSettings['bbm_styles'] !== $styles)
			updateSettings(array('bbm_config' => $json, 'bbm_styles' => $styles));
	}

	/**
	 * Something changed, so make the copy again.
	 */
	public static function clearCache()
	{
		self::$config = null;
		self::$codes = null;
		self::$profile = false;
		self::store(self::config(true));
	}

	public static function normaliseTag(array $row)
	{
		$params = is_array($row['params']) ? $row['params'] : json_decode((string) $row['params'], true);

		return array(
			'id_tag' => isset($row['id_tag']) ? (int) $row['id_tag'] : 0,
			'tag' => (string) $row['tag'],
			'title' => (string) $row['title'],
			'description' => (string) $row['description'],
			'mode' => in_array($row['mode'], self::$modes, true) ? $row['mode'] : 'parsed',
			'block_level' => !empty($row['block_level']),
			'params' => is_array($params) ? array_values($params) : array(),
			'template' => (string) $row['template'],
			'button' => !empty($row['button']),
			'icon' => (string) $row['icon'],
			'tooltip' => (string) $row['tooltip'],
			'shortcut' => (string) $row['shortcut'],
			'enabled' => !empty($row['enabled']),
			'sort_order' => isset($row['sort_order']) ? (int) $row['sort_order'] : 0,
		);
	}

	public static function normaliseProfile(array $row)
	{
		$toolbar = is_array($row['toolbar']) ? $row['toolbar'] : json_decode((string) $row['toolbar'], true);
		$allowed = is_array($row['allowed']) ? $row['allowed'] : json_decode((string) $row['allowed'], true);

		return array(
			'id_profile' => isset($row['id_profile']) ? (int) $row['id_profile'] : 0,
			'name' => (string) $row['name'],
			'toolbar' => is_array($toolbar) ? $toolbar : array(),
			// null means every tag is allowed
			'allowed' => is_array($allowed) ? array_values($allowed) : null,
			'is_default' => !empty($row['is_default']),
		);
	}

	public static function csvList($value, $ints = true)
	{
		$out = array();
		foreach (explode(',', (string) $value) as $item)
		{
			$item = trim($item);
			if ($item === '')
				continue;
			$out[] = $ints ? (int) $item : $item;
		}

		return array_values(array_unique($out));
	}

	/**
	 * integrate_bbc_codes
	 */
	public static function bbcCodes(&$codes, &$no_autolink_tags)
	{
		global $modSettings;

		if (empty($modSettings['bbm_enabled']))
			return;

		// SMF can ask several times on one page.
		if (self::$codes === null)
		{
			self::$codes = array();
			foreach (self::config()['tags'] as $tag)
				if ($tag['enabled'])
					foreach (self::buildCodes($tag) as $code)
						self::$codes[] = $code;
		}

		foreach (self::$codes as $code)
			$codes[] = $code;
	}

	/**
	 * Turn one tag definition into SMF code entries. A tag with
	 * options gets an "=" version, and a plain version too unless
	 * an option is required.
	 */
	public static function buildCodes(array $t)
	{
		list ($before, $after) = self::splitTemplate($t);

		$base = array('tag' => $t['tag'], 'bbm_id' => (int) $t['id_tag']);
		if ($t['block_level'])
		{
			$base['block_level'] = true;
			$base['trim'] = 'both';
		}

		$defaults = self::defaults($t);
		$has_params = !empty($t['params']);
		$required = false;
		foreach ($t['params'] as $p)
			if (!empty($p['required']))
				$required = true;

		$codes = array();

		if ($t['mode'] === 'closed')
		{
			$codes[] = $base + array('type' => 'closed', 'content' => self::fill($before, $defaults));
			return $codes;
		}

		if ($t['mode'] === 'unparsed')
		{
			if ($has_params)
				$codes[] = $base + array(
					'type' => 'unparsed_equals_content',
					'quoted' => 'optional',
					'content' => '$1',
					'validate' => function (&$tag, &$data, $disabled, $params = array()) use ($t, $before, $after)
					{
						$values = BBM_Tags::values($t, $data[1]);
						$data = array(BBM_Tags::fill($before, $values) . $data[0] . BBM_Tags::fill($after, $values), '');
					},
				);

			if (!$has_params || !$required)
				$codes[] = $base + array(
					'type' => 'unparsed_content',
					'content' => '$1',
					'validate' => function (&$tag, &$data, $disabled, $params = array()) use ($before, $after, $defaults)
					{
						$data = BBM_Tags::fill($before, $defaults) . $data . BBM_Tags::fill($after, $defaults);
					},
				);

			return $codes;
		}

		if ($has_params)
			$codes[] = $base + array(
				'type' => 'parsed_equals',
				'quoted' => 'optional',
				'before' => '',
				'after' => '',
				'validate' => function (&$tag, &$data, $disabled, $params = array()) use ($t, $before, $after)
				{
					$values = BBM_Tags::values($t, $data);
					$tag['before'] = BBM_Tags::fill($before, $values);
					$tag['after'] = BBM_Tags::fill($after, $values);
					$data = '';
				},
			);

		if (!$has_params || !$required)
			$codes[] = $base + array(
				'before' => self::fill($before, $defaults),
				'after' => self::fill($after, $defaults),
			);

		return $codes;
	}

	public static function splitTemplate(array $t)
	{
		if ($t['mode'] === 'closed')
			return array($t['template'], '');

		$parts = explode('{content}', $t['template'], 2);

		return array($parts[0], isset($parts[1]) ? $parts[1] : '');
	}

	public static function fill($html, array $values)
	{
		$map = array();
		foreach ($values as $name => $value)
		{
			// If an optional URL was omitted, omit any image whose entire
			// src attribute consists of its placeholder (no empty src request).
			if ($value === '')
				$html = preg_replace('~<img\b(?=[^>]*\bsrc\s*=\s*["\\\']\{' . preg_quote($name, '~') . '\}["\\\'])[^>]*\/?>~i', '', $html);
			$map['{' . $name . '}'] = $value;
		}

		return strtr($html, $map);
	}

	public static function defaults(array $t)
	{
		$values = array();
		foreach ($t['params'] as $p)
			$values[$p['name']] = self::cleanParam($p, isset($p['default']) ? (string) $p['default'] : '', true);

		return $values;
	}

	/**
	 * Get the parameter values from the raw (HTML-escaped) "=" part of a tag.
	 * Multiple options are separated with "|". Invalid or missing values
	 * fall back to the default.
	 */
	public static function values(array $t, $raw)
	{
		$raw = trim(self::unescape((string) $raw));
		if (strlen($raw) > 1 && $raw[0] === '"' && substr($raw, -1) === '"')
			$raw = substr($raw, 1, -1);

		$count = count($t['params']);
		$parts = $count > 1 ? explode('|', $raw, $count) : array($raw);

		$values = array();
		foreach ($t['params'] as $i => $p)
		{
			$in = isset($parts[$i]) ? trim($parts[$i]) : '';
			$out = $in === '' ? null : self::cleanParam($p, $in);
			$values[$p['name']] = $out !== null ? $out : self::cleanParam($p, isset($p['default']) ? (string) $p['default'] : '', true);
		}

		return $values;
	}

	/**
	 * Unicode-aware limits without requiring the optional mbstring extension.
	 * SMF's minimum PHP environment doesn't guarantee mb_* functions.
	 */
	public static function textLength($value)
	{
		$value = (string) $value;
		if (function_exists('mb_strlen'))
			return mb_strlen($value, 'UTF-8');
		if (preg_match_all('~.~us', $value, $matches) !== false)
			return count($matches[0]);
		return strlen($value);
	}

	public static function textSubstr($value, $start, $length)
	{
		$value = (string) $value;
		if (function_exists('mb_substr'))
			return mb_substr($value, $start, $length, 'UTF-8');
		if (preg_match_all('~.~us', $value, $matches) !== false)
			return implode('', array_slice($matches[0], $start, $length));
		return substr($value, $start, $length);
	}

	/**
	 * Validate one typed option and return HTML-escaped text or null.
	 */
	public static function cleanParam(array $p, $value, $is_default = false)
	{
		$value = trim((string) preg_replace('~[\x00-\x1F\x7F]~u', '', (string) $value));
		$out = null;

		switch (isset($p['type']) ? $p['type'] : 'text')
		{
			case 'number':
				if ($value !== '' && is_numeric($value))
				{
					$n = (float) $value;
					if (isset($p['min']) && $p['min'] !== '' && is_numeric($p['min']) && $n < (float) $p['min'])
						$n = (float) $p['min'];
					if (isset($p['max']) && $p['max'] !== '' && is_numeric($p['max']) && $n > (float) $p['max'])
						$n = (float) $p['max'];

					$out = floor($n) == $n ? (string) (int) $n : rtrim(rtrim(number_format($n, 4, '.', ''), '0'), '.');
				}
				break;

			case 'color':
				$v = strtolower($value);
				if (preg_match('~^#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$~', $v) || in_array($v, self::colorNames(), true))
					$out = $v;
				break;

			case 'url':
				if (preg_match('~^https?://[^\s<>"\'`]+$~i', $value) && strlen($value) <= 2000)
				{
					$host = parse_url($value, PHP_URL_HOST);
					if (!empty($host))
						$out = $value;
				}
				break;

			case 'choice':
				foreach (isset($p['choices']) ? (array) $p['choices'] : array() as $choice)
					if (strcasecmp((string) $choice, $value) === 0)
					{
						$out = (string) $choice;
						break;
					}
				break;

			default:
				$v = trim((string) preg_replace('~\s+~u', ' ', strip_tags($value)));
				$max = !empty($p['maxlen']) ? max(1, min(500, (int) $p['maxlen'])) : 100;
				if (BBM_Tags::textLength($v) > $max)
					$v = BBM_Tags::textSubstr($v, 0, $max);
				if ($v !== '')
					$out = $v;
		}

		if ($out === null)
			return $is_default ? '' : null;

		return self::esc($out);
	}

	/**
	 * Escape for HTML (attributes or text). Also stops values from being
	 * read as SMF replacement markers ($1) or placeholders.
	 */
	public static function esc($s)
	{
		return strtr(htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'), array(
			'$' => '&#36;', '{' => '&#123;', '}' => '&#125;', '[' => '&#91;', ']' => '&#93;',
		));
	}

	public static function unescape($s)
	{
		return function_exists('un_htmlspecialchars') ? un_htmlspecialchars($s) : htmlspecialchars_decode($s, ENT_QUOTES);
	}

	public static function colorNames()
	{
		return array(
			'black', 'white', 'red', 'green', 'blue', 'yellow', 'orange', 'purple', 'pink', 'brown',
			'gray', 'grey', 'silver', 'gold', 'navy', 'teal', 'maroon', 'olive', 'lime', 'aqua',
			'cyan', 'magenta', 'fuchsia', 'indigo', 'violet', 'crimson', 'coral', 'salmon', 'tomato',
			'orangered', 'darkorange', 'khaki', 'beige', 'ivory', 'lavender', 'plum', 'orchid', 'tan',
			'chocolate', 'sienna', 'peru', 'turquoise', 'skyblue', 'steelblue', 'royalblue', 'dodgerblue',
			'deepskyblue', 'lightblue', 'darkblue', 'slateblue', 'seagreen', 'forestgreen', 'darkgreen',
			'limegreen', 'lightgreen', 'olivedrab', 'darkred', 'firebrick', 'indianred', 'hotpink',
			'deeppink', 'darkviolet', 'rebeccapurple', 'slategray', 'darkgray', 'lightgray', 'dimgray',
			'whitesmoke', 'gainsboro', 'transparent', 'currentcolor',
		);
	}

	/** Safe theme-specific appearance rules. An absent scheme means no styling changes. */
	public static function appearanceRules()
	{
		global $modSettings, $settings;
		$data = !empty($modSettings['bbm_appearance']) ? json_decode($modSettings['bbm_appearance'], true) : array();
		if (!is_array($data)) return '';
		$id = isset($settings['theme_id']) ? (int) $settings['theme_id'] : 0;
		$scheme = isset($data[(string) $id]) ? $data[(string) $id] : (isset($data['0']) ? $data['0'] : array());
		if (!is_array($scheme) || empty($scheme['enabled'])) return '';
		$valid = array();
		foreach (array('text', 'background', 'border', 'title_text', 'title_background') as $key)
			if (isset($scheme[$key]) && is_string($scheme[$key]) && preg_match('/^#[0-9a-fA-F]{6}$/D', $scheme[$key]))
				$valid[$key] = $scheme[$key];
		$rules = array();
		foreach (array('text' => 'color', 'background' => 'background-color', 'border' => 'border-color') as $key => $css_property)
			if (isset($valid[$key])) $rules[] = $css_property . ':' . $valid[$key] . ' !important';
		$css = $rules ? '.bbm-alert,.bbm-box,.bbm-panel,.bbm-modnote,.bbm-announce,.bbm-card,.bbm-badge,.bbm-kbd{' . implode(';', $rules) . '}' : '';
		$titles = array();
		if (isset($valid['title_text'])) $titles[] = 'color:' . $valid['title_text'] . ' !important';
		if (isset($valid['title_background'])) $titles[] = 'background:' . $valid['title_background'] . ' !important';
		if ($titles) $css .= '.bbm-box-title,.bbm-announce-title{' . implode(';', $titles) . '}';
		return $css;
	}

	/**
	 * integrate_load_theme: styles for custom tags wherever posts appear.
	 */
	public static function loadTheme()
	{
		global $modSettings;

		if (empty($modSettings['bbm_enabled']))
			return;

		// Not needed if none of the tags in use have these designs.
		if (!isset($modSettings['bbm_styles']) || !empty($modSettings['bbm_styles']))
			loadCSSFile('bbcodemanager.css', array('minimize' => true, 'seed' => self::VERSION), 'smf_bbm');

		$appearance_css = self::appearanceRules();
		if ($appearance_css !== '') addInlineCss($appearance_css);

		if (!empty($modSettings['bbm_custom_css']))
			addInlineCss(str_replace('<', '', $modSettings['bbm_custom_css']));
	}
}
