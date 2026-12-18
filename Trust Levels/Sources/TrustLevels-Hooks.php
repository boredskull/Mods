<?php

/**
 * Trust Levels: what every page and topic needs.
 *
 * The rest is in TrustLevels.php, loaded when there's something for it to do.
 *
 * @package TrustLevels
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

// Other mods check for, and use, the main class without loading it themselves.
spl_autoload_register(function ($class)
{
	if ($class === 'TrustLevels')
		require_once(__DIR__ . '/TrustLevels.php');
});

class TrustLevels_Hooks
{
	const VERSION = '1.2.0';
	const MAX_LEVELS = 10;

	public static $req_keys = array('days', 'posts', 'topics', 'likes', 'read', 'online');
	public static $limit_keys = array('links', 'images', 'topics_day', 'replies_day');

	/** Not in the members table, so each is a query of its own. Cheapest first. */
	public static $count_keys = array('topics', 'read', 'likes', 'last_warning');

	protected static $levels = null;
	protected static $own = null;

	public static function levels()
	{
		global $modSettings;

		if (self::$levels !== null)
			return self::$levels;

		$levels = !empty($modSettings['tl_levels']) ? json_decode($modSettings['tl_levels'], true) : null;
		if (!is_array($levels) || count($levels) < 2)
			$levels = TrustLevels::defaultLevels();

		return self::$levels = array_values(array_map(array(__CLASS__, 'normaliseLevel'), array_slice($levels, 0, self::MAX_LEVELS)));
	}

	public static function resetCache()
	{
		self::$levels = null;
		self::$own = null;
	}

	public static function top()
	{
		return count(self::levels()) - 1;
	}

	protected static function limitValue($value)
	{
		return $value === '' || $value === null ? -1 : max(-1, (int) $value);
	}

	public static function normaliseLevel($l)
	{
		$l = is_array($l) ? $l : array();
		$req = isset($l['req']) && is_array($l['req']) ? $l['req'] : array();
		$lim = isset($l['limits']) && is_array($l['limits']) ? $l['limits'] : array();

		$out = array(
			'name' => isset($l['name']) && trim((string) $l['name']) !== '' ? mb_substr(trim((string) $l['name']), 0, 40) : 'Level',
			'description' => isset($l['description']) ? mb_substr((string) $l['description'], 0, 255) : '',
			'color' => isset($l['color']) && preg_match('~^#[0-9a-f]{6}$~i', $l['color']) ? strtolower($l['color']) : '#7a7a7a',
			'group' => isset($l['group']) ? max(0, (int) $l['group']) : 0,
			'manual' => !empty($l['manual']),
			'req' => array(),
			'limits' => array(),
			'pm_subject' => isset($l['pm_subject']) ? mb_substr((string) $l['pm_subject'], 0, 100) : '',
			'pm_body' => isset($l['pm_body']) ? mb_substr((string) $l['pm_body'], 0, 5000) : '',
		);

		foreach (self::$req_keys as $key)
			$out['req'][$key] = isset($req[$key]) ? max(0, (int) $req[$key]) : 0;
		$out['req']['max_warning'] = isset($req['max_warning']) && $req['max_warning'] !== '' ? max(-1, min(100, (int) $req['max_warning'])) : -1;

		foreach (self::$limit_keys as $key)
			$out['limits'][$key] = self::limitValue(isset($lim[$key]) ? $lim[$key] : -1);
		$out['limits']['sig_links'] = !empty($lim['sig_links']);

		return $out;
	}

	/**
	 * integrate_load_theme: an hourly check of the current member's level,
	 * so promotions happen while they browse.
	 */
	public static function loadTheme()
	{
		global $modSettings, $user_info;

		if (empty($modSettings['tl_enabled']))
			return;

		if (!empty($user_info['is_guest']) || empty($user_info['id']) || (isset($_REQUEST['action']) && in_array($_REQUEST['action'], array('logout', 'keepalive', 'dlattach', '.xml', 'xmlhttp'), true)))
			return;

		if (empty($_SESSION['tl_checked']) || $_SESSION['tl_checked'] < time() - 3600)
		{
			$_SESSION['tl_checked'] = time();
			TrustLevels::recalc(array($user_info['id']));
		}
	}

	/**
	 * Are badges turned on?
	 */
	protected static function showBadges()
	{
		global $modSettings;

		return !empty($modSettings['tl_enabled']) && !empty($modSettings['tl_badge']) && $modSettings['tl_badge'] !== 'off';
	}

	/**
	 * Only for the pages that use them. They're separate from SMF's combined styles, which
	 * would otherwise be different on these pages and have to be downloaded again.
	 *
	 * @param bool $full Profile and admin styles as well as the badge
	 */
	public static function loadStyles($full = false)
	{
		loadCSSFile('trustlevels-badge.css', array('minimize' => false, 'seed' => self::VERSION), 'smf_trustlevels_badge');
		if ($full)
			loadCSSFile('trustlevels.css', array('minimize' => false, 'seed' => self::VERSION), 'smf_trustlevels');
	}

	/**
	 * integrate_load_member_data: get posters' levels along with the rest of their
	 * details, rather than in a query of their own.
	 */
	public static function loadMemberData(&$select_columns, &$select_tables, &$set)
	{
		global $topic, $cache_enable;

		if ($set !== 'normal' || !self::showBadges())
			return;

		$in_topic = !empty($topic) && (empty($_REQUEST['action']) || $_REQUEST['action'] === 'display');

		// If SMF caches these details, a topic could be given what another page loaded.
		if (!$in_topic && (empty($cache_enable) || $cache_enable < 3))
			return;

		$select_columns .= ', tl_tm.level AS tl_level';
		$select_tables .= '
				LEFT JOIN {db_prefix}trust_members AS tl_tm ON (tl_tm.id_member = mem.id_member)';

		if ($in_topic)
			self::loadStyles();
	}

	public static function badge($level, $small = false)
	{
		$levels = self::levels();
		if (!isset($levels[$level]))
			return '';

		$l = $levels[$level];

		return '<span class="tl-badge tl-level-' . (int) $level . ($small ? ' tl-badge-small' : '') . '" style="--tl-color:' . $l['color'] . '" title="' . htmlspecialchars($l['description'] !== '' ? $l['description'] : $l['name'], ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($l['name'], ENT_QUOTES, 'UTF-8') . '</span>';
	}

	/**
	 * integrate_prepare_display_context: add the badge to the poster info.
	 */
	public static function prepareDisplay(&$output, &$message, $counter = 0)
	{
		global $modSettings, $txt, $user_profile;

		if (!self::showBadges())
			return;

		$id = isset($output['member']['id']) ? (int) $output['member']['id'] : 0;
		if ($id <= 0)
			return;

		$level = isset($user_profile[$id]['tl_level']) ? (int) $user_profile[$id]['tl_level'] : 0;
		$min = isset($modSettings['tl_badge_min']) ? (int) $modSettings['tl_badge_min'] : 1;
		if ($level < $min || $level > self::top())
			return;

		$placement = in_array($modSettings['tl_badge'], array('below_avatar', 'icons', 'standard', 'above_member', 'after_member'), true) ? $modSettings['tl_badge'] : 'below_avatar';

		// The only placement that shows the title.
		if ($placement === 'standard' && !isset($txt['tl_level']))
			loadLanguage('TrustLevels');

		if (!isset($output['custom_fields']) || !is_array($output['custom_fields']))
			$output['custom_fields'] = array();

		$output['custom_fields'][$placement][] = array(
			'title' => isset($txt['tl_level']) ? $txt['tl_level'] : 'Trust level',
			'col_name' => 'trust_level',
			'value' => self::badge($level, true),
			'raw' => $level,
			'placement' => $placement,
		);
	}
}
