<?php
/**
 * Achievements and Badges - badge engine.
 *
 * Events update per-member counters; only the badges watching that trigger are
 * checked, and only when the counter changes. Nothing here runs on page views.
 *
 * @package Achievements and Badges
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

// Guarded: the installer loads this file from the package before SMF writes it to Sources.
if (!class_exists('BSA', false))
{
class BSA
{
	const VERSION = '1.0.4';
	const CACHE_MAP = 'bsa_trigger_map';
	const CACHE_TTL = 3600;

	/** @var array|null trigger_key => list of badges (cached) */
	private static $map = null;

	/** @var array id_member => list of awards made during this request (for grouped alerts) */
	private static $pending = array();

	/** @var array id_member => featured badges, preloaded for the topic display */
	public static $featured = array();

	/** @var string '' normal | 'retro' (retroactive scan/import: silent, flagged) | 'recheck' (silent) */
	public static $mode = '';

	/** @var array|null Trigger registry */
	private static $triggers = null;

	/** Colour palettes for shield icons: light, dark, rim, glyph */
	public static $palettes = array(
		'bronze' => array('#e3a46a', '#a0612a', '#6e3f17', '#ffffff'),
		'silver' => array('#f1f3f6', '#aab2bd', '#6b7480', '#2d3440'),
		'gold' => array('#ffe38a', '#d9a514', '#8a6500', '#4a3500'),
		'blue' => array('#7f9cff', '#3b5bd6', '#22389a', '#ffffff'),
		'green' => array('#7fd99a', '#2f9e55', '#1d6b38', '#ffffff'),
		'purple' => array('#c3a3ff', '#7a4fd6', '#4f2c99', '#ffffff'),
		'red' => array('#ff9a8f', '#d6443b', '#8f231c', '#ffffff'),
		'teal' => array('#7fe0d6', '#1f9e92', '#13665e', '#ffffff'),
		'pink' => array('#ffa8d4', '#d64f94', '#8f2c60', '#ffffff'),
		'black' => array('#6b7280', '#1f2329', '#000000', '#ffffff'),
	);

	/**
	 * Is the mod switched on?
	 */
	public static function enabled()
	{
		global $modSettings;

		return !empty($modSettings['bsa_enabled']);
	}

	/**
	 * Staff group IDs from the setting (JSON from the multiple select, or a plain list).
	 *
	 * @return int[]
	 */
	public static function staffGroups()
	{
		global $modSettings;

		$raw = isset($modSettings['bsa_staff_groups']) ? (string) $modSettings['bsa_staff_groups'] : '';
		if ($raw === '')
			return array();

		$decoded = json_decode($raw, true);
		$list = is_array($decoded) ? $decoded : explode(',', $raw);

		return array_values(array_filter(array_map('intval', $list)));
	}

	/**
	 * Today as a day number (days since the Unix epoch, UTC).
	 */
	public static function today()
	{
		return (int) floor(time() / 86400);
	}

	/**
	 * Raise an event against a member's counter and check the badges that watch it.
	 *
	 * @param string $trigger Namespaced trigger key, e.g. core.posts
	 * @param int $id_member
	 * @param string $mode inc (add $value), max (keep the larger), set (overwrite)
	 * @param int $value
	 * @param bool $silent No alert for awards made by this event
	 * @return int The counter value after the update
	 */
	public static function raise($trigger, $id_member, $mode = 'inc', $value = 1, $silent = false)
	{
		$id_member = (int) $id_member;
		if (empty($id_member) || !self::enabled() || !self::isWatched($trigger))
			return 0;

		$new = self::updateCounter($trigger, $id_member, $mode, (int) $value);
		self::evaluate($trigger, $id_member, $new, $silent);

		return $new;
	}

	/**
	 * Count something only once per member, e.g. each board posted in.
	 *
	 * @param string $trigger
	 * @param int $id_member
	 * @param string $item_key Anything that identifies the item, max 64 characters
	 * @param bool $silent
	 * @return bool True if the item was new and the counter went up
	 */
	public static function raiseDistinct($trigger, $id_member, $item_key, $silent = false)
	{
		$id_member = (int) $id_member;
		if (empty($id_member) || !self::enabled() || !self::isWatched($trigger))
			return false;

		if (!self::addDistinct($trigger, $id_member, $item_key))
			return false;

		self::raise($trigger, $id_member, 'inc', 1, $silent);

		return true;
	}

	/**
	 * Record a distinct item. Returns true if it was not already there.
	 * Also used directly for bookkeeping keys that are not badge triggers.
	 */
	public static function addDistinct($trigger, $id_member, $item_key)
	{
		global $smcFunc;

		$item_key = substr((string) $item_key, 0, 64);

		$smcFunc['db_insert']('ignore',
			'{db_prefix}bsa_distinct',
			array('id_member' => 'int', 'trigger_key' => 'string-64', 'item_key' => 'string-64', 'created' => 'int'),
			array((int) $id_member, $trigger, $item_key, time()),
			array('id_member', 'trigger_key', 'item_key')
		);

		return $smcFunc['db_affected_rows']() > 0;
	}

	/**
	 * Consecutive-day streaks. Same day: no change. Next day: +1. Gap: back to 1.
	 *
	 * @return int The current run
	 */
	public static function raiseStreak($trigger, $id_member, $silent = false)
	{
		global $smcFunc;

		$id_member = (int) $id_member;
		if (empty($id_member) || !self::enabled() || !self::isWatched($trigger))
			return 0;

		$today = self::today();
		$row = self::getCounterRow($trigger, $id_member);

		if ($row === null)
			$value = 1;
		elseif ((int) $row['last_day'] === $today)
			return (int) $row['value'];
		elseif ((int) $row['last_day'] === $today - 1)
			$value = (int) $row['value'] + 1;
		else
			$value = 1;

		self::writeCounter($trigger, $id_member, $value, $today);
		self::evaluate($trigger, $id_member, $value, $silent);

		return $value;
	}

	/**
	 * Count once per day, e.g. days visited. Returns the new total, or false if already counted today.
	 */
	public static function raiseDaily($trigger, $id_member, $silent = false)
	{
		$id_member = (int) $id_member;
		if (empty($id_member) || !self::enabled() || !self::isWatched($trigger))
			return false;

		$today = self::today();
		$row = self::getCounterRow($trigger, $id_member);

		if ($row !== null && (int) $row['last_day'] === $today)
			return false;

		$value = ($row === null ? 0 : (int) $row['value']) + 1;
		self::writeCounter($trigger, $id_member, $value, $today);
		self::evaluate($trigger, $id_member, $value, $silent);

		return $value;
	}

	/**
	 * Is any enabled badge watching this trigger?
	 */
	public static function isWatched($trigger)
	{
		$map = self::triggerMap();

		return !empty($map[$trigger]);
	}

	/**
	 * Trigger => badges map, from cache when possible.
	 */
	public static function triggerMap()
	{
		global $smcFunc;

		if (self::$map !== null)
			return self::$map;

		if ((self::$map = cache_get_data(self::CACHE_MAP, self::CACHE_TTL)) !== null)
			return self::$map;

		self::$map = array();

		$request = $smcFunc['db_query']('', '
			SELECT b.id_badge, b.slug, b.name, b.trigger_key, b.condition_type, b.revocable,
				b.starts_at, b.ends_at, b.restrict_groups, t.level, t.threshold, t.points
			FROM {db_prefix}bsa_badges AS b
				INNER JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = b.id_badge)
			WHERE b.status = {int:active}
				AND b.trigger_key != {string:empty}
			ORDER BY b.id_badge, t.level',
			array(
				'active' => 1,
				'empty' => '',
			)
		);
		$badges = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$id = (int) $row['id_badge'];
			if (!isset($badges[$id]))
				$badges[$id] = array(
					'id' => $id,
					'slug' => $row['slug'],
					'name' => $row['name'],
					'trigger' => $row['trigger_key'],
					'condition' => $row['condition_type'],
					'revocable' => !empty($row['revocable']),
					'starts_at' => (int) $row['starts_at'],
					'ends_at' => (int) $row['ends_at'],
					'groups' => $row['restrict_groups'] === '' ? array() : array_map('intval', explode(',', $row['restrict_groups'])),
					'tiers' => array(),
				);
			$badges[$id]['tiers'][(int) $row['level']] = array(
				'threshold' => (int) $row['threshold'],
				'points' => (int) $row['points'],
			);
		}
		$smcFunc['db_free_result']($request);

		foreach ($badges as $badge)
			self::$map[$badge['trigger']][$badge['id']] = $badge;

		cache_put_data(self::CACHE_MAP, self::$map, self::CACHE_TTL);

		return self::$map;
	}

	/**
	 * Forget cached badge data. Call after any badge or tier edit.
	 */
	public static function clearCache()
	{
		self::$map = null;
		cache_put_data(self::CACHE_MAP, null);
	}

	/**
	 * Check every badge on a trigger against a counter value, and award or revoke.
	 */
	public static function evaluate($trigger, $id_member, $value, $silent = false)
	{
		global $smcFunc;

		$map = self::triggerMap();
		if (empty($map[$trigger]))
			return;

		$now = time();
		$candidates = array();
		$member_groups = null;
		foreach ($map[$trigger] as $badge)
		{
			// Only some membergroups can earn this badge.
			if (!empty($badge['groups']))
			{
				if ($member_groups === null)
					$member_groups = self::memberGroups($id_member);
				if (count(array_intersect($badge['groups'], $member_groups)) === 0)
					continue;
			}

			// Seasonal or limited badges can only be earned inside their window.
			if ((!empty($badge['starts_at']) && $now < $badge['starts_at']) || (!empty($badge['ends_at']) && $now > $badge['ends_at']))
				continue;

			$level = 0;
			foreach ($badge['tiers'] as $lvl => $tier)
				if ($value >= $tier['threshold'])
					$level = $lvl;

			if ($level > 0 || $badge['revocable'])
				$candidates[$badge['id']] = array('badge' => $badge, 'level' => $level);
		}

		if (empty($candidates))
			return;

		// What does the member already hold?
		$held = array();
		$request = $smcFunc['db_query']('', '
			SELECT id_badge, level
			FROM {db_prefix}bsa_awards
			WHERE id_member = {int:member}
				AND id_badge IN ({array_int:badges})',
			array(
				'member' => $id_member,
				'badges' => array_keys($candidates),
			)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$held[(int) $row['id_badge']] = (int) $row['level'];
		$smcFunc['db_free_result']($request);

		foreach ($candidates as $id_badge => $c)
		{
			$current = isset($held[$id_badge]) ? $held[$id_badge] : 0;

			if ($c['level'] > $current)
				self::grant($id_member, $id_badge, $c['level'], 0, '', $silent || self::$mode !== '', self::$mode === 'retro');
			elseif ($c['level'] === 0 && $current > 0 && $c['badge']['revocable'])
				self::revoke($id_member, $id_badge, 0, '');
		}
	}

	/**
	 * Can this badge be handed out at this level? For awards made by people and by the API;
	 * automatic awards already come from the badge's own tiers.
	 *
	 * @return string '' if it can, or 'badge' (unknown), 'disabled' or 'level'
	 */
	public static function checkAward($id_badge, $level)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT b.status, t.id_tier
			FROM {db_prefix}bsa_badges AS b
				LEFT JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = b.id_badge AND t.level = {int:level})
			WHERE b.id_badge = {int:badge}',
			array('badge' => (int) $id_badge, 'level' => (int) $level)
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		if (empty($row))
			return 'badge';
		if ((int) $row['status'] === 0)
			return 'disabled';

		return empty($row['id_tier']) ? 'level' : '';
	}

	/**
	 * Award a badge, or raise it to a higher tier.
	 *
	 * @param int $id_member
	 * @param int $id_badge
	 * @param int $level
	 * @param int $by Member who awarded it, 0 = automatic
	 * @param string $reason
	 * @param bool $silent No alert
	 * @param bool $is_retro Awarded by the retroactive scan or an import
	 * @return bool
	 */
	public static function grant($id_member, $id_badge, $level = 1, $by = 0, $reason = '', $silent = false, $is_retro = false)
	{
		global $smcFunc;

		$id_member = (int) $id_member;
		$id_badge = (int) $id_badge;
		$level = max(1, (int) $level);

		$request = $smcFunc['db_query']('', '
			SELECT id_award, level
			FROM {db_prefix}bsa_awards
			WHERE id_member = {int:member}
				AND id_badge = {int:badge}',
			array(
				'member' => $id_member,
				'badge' => $id_badge,
			)
		);
		$existing = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		if (!empty($existing) && (int) $existing['level'] >= $level)
			return false;

		if (empty($existing))
		{
			$smcFunc['db_insert']('ignore',
				'{db_prefix}bsa_awards',
				array(
					'id_member' => 'int', 'id_badge' => 'int', 'level' => 'int', 'awarded_at' => 'int',
					'awarded_by' => 'int', 'reason' => 'string-255', 'featured_slot' => 'int', 'is_retro' => 'int',
				),
				array($id_member, $id_badge, $level, time(), (int) $by, $reason, 0, $is_retro ? 1 : 0),
				array('id_award')
			);
			// Lost a race with a simultaneous request: that one wins.
			if ($smcFunc['db_affected_rows']() == 0)
				return false;
		}
		else
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}bsa_awards
				SET level = {int:level}, awarded_at = {int:now}
				WHERE id_award = {int:award}
					AND level < {int:level}',
				array(
					'level' => $level,
					'now' => time(),
					'award' => (int) $existing['id_award'],
				)
			);

		self::log($id_member, $id_badge, empty($existing) ? 'award' : 'upgrade', $by, $reason, $level);
		self::forgetMember($id_member);

		if (!$silent && !$is_retro)
			self::$pending[$id_member][] = array('id_badge' => $id_badge, 'level' => $level);

		call_integration_hook('integrate_bs_achievement_awarded', array($id_member, $id_badge, $level, $by, $is_retro || self::$mode !== ''));

		return true;
	}

	/**
	 * Take a badge away.
	 */
	public static function revoke($id_member, $id_badge, $by = 0, $reason = '')
	{
		global $smcFunc;

		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}bsa_awards
			WHERE id_member = {int:member}
				AND id_badge = {int:badge}',
			array(
				'member' => (int) $id_member,
				'badge' => (int) $id_badge,
			)
		);

		if ($smcFunc['db_affected_rows']() == 0)
			return false;

		self::log($id_member, $id_badge, 'revoke', $by, $reason, 0);
		self::forgetMember($id_member);
		call_integration_hook('integrate_bs_achievement_revoked', array((int) $id_member, (int) $id_badge, (int) $by));

		return true;
	}

	/**
	 * Send one alert per member for everything awarded during this request.
	 * Hook handlers call this once at the end.
	 */
	public static function flush()
	{
		global $smcFunc, $sourcedir;

		if (empty(self::$pending))
			return;

		$pending = self::$pending;
		self::$pending = array();

		require_once($sourcedir . '/Subs-Notify.php');
		$prefs = getNotifyPrefs(array_keys($pending), 'bsa_badge', true);

		foreach ($pending as $id_member => $awards)
		{
			// Members who switched the alert off don't get one. No preference stored = on.
			if (isset($prefs[$id_member]['bsa_badge']) && !($prefs[$id_member]['bsa_badge'] & 0x01))
				continue;

			$first = $awards[0];
			$count = count($awards);
			$names = array();
			foreach ($awards as $a)
				$names[] = self::badgeLabel($a['id_badge'], $a['level']);

			$smcFunc['db_insert']('insert',
				'{db_prefix}user_alerts',
				array(
					'alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string',
					'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string',
				),
				array(
					time(), (int) $id_member, 0, '',
					'bsa', (int) $first['id_badge'], $count > 1 ? 'award_multi' : 'award', 0,
					$smcFunc['json_encode'](array(
						'badge_name' => $names[0],
						'badge_list' => implode(', ', $names),
						'count' => $count,
					)),
				),
				array('id_alert')
			);
			updateMemberData($id_member, array('alerts' => '+'));
		}
	}

	/**
	 * A badge's display name, with its tier for tiered badges. Uses the language
	 * file for default badges so they can be translated.
	 */
	public static function badgeLabel($id_badge, $level = 1)
	{
		global $smcFunc, $txt;
		static $cache = array();

		if (!isset($cache[$id_badge]))
		{
			$request = $smcFunc['db_query']('', '
				SELECT b.slug, b.name, COUNT(t.id_tier) AS tiers
				FROM {db_prefix}bsa_badges AS b
					LEFT JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = b.id_badge)
				WHERE b.id_badge = {int:badge}
				GROUP BY b.slug, b.name',
				array('badge' => (int) $id_badge)
			);
			$row = $smcFunc['db_fetch_assoc']($request);
			$smcFunc['db_free_result']($request);
			$cache[$id_badge] = $row ?: array('slug' => '', 'name' => '?', 'tiers' => 1);
		}

		$row = $cache[$id_badge];

		return self::label($row['slug'], $row['name'], $level, (int) $row['tiers']);
	}

	/**
	 * Build a label from parts: "Contributor (Silver)".
	 */
	public static function label($slug, $name, $level, $tier_count)
	{
		global $txt;

		$base = isset($txt['bsa_badge_' . $slug]) ? $txt['bsa_badge_' . $slug] : $name;
		if ($tier_count > 1 && isset($txt['bsa_tier_' . $level]))
			$base .= ' (' . $txt['bsa_tier_' . $level] . ')';

		return $base;
	}

	/**
	 * Description of a badge, from the language file for defaults.
	 */
	public static function description($slug, $description)
	{
		global $txt;

		return isset($txt['bsa_badge_' . $slug . '_desc']) ? $txt['bsa_badge_' . $slug . '_desc'] : $description;
	}

	/**
	 * Icon URL for a badge tier.
	 */
	public static function iconUrl($icon)
	{
		global $settings;

		if ($icon === '' || $icon === null)
			$icon = 'locked.svg';

		// Full URLs are allowed for custom icons.
		if (preg_match('~^https?://~i', $icon))
			return $icon;

		// Built and uploaded icons live outside the mod's folder, so they survive upgrades.
		if (strpos($icon, 'custom/') === 0)
			return $settings['default_images_url'] . '/bs_achievements_custom/' . substr($icon, 7);

		return $settings['default_images_url'] . '/bs_achievements/' . $icon;
	}

	/**
	 * Filesystem path for an icon stored as custom/<file>, creating the folder if needed.
	 *
	 * @return string|false
	 */
	public static function customPath($icon = '')
	{
		global $settings;

		$dir = $settings['default_theme_dir'] . '/images/bs_achievements_custom';
		if (!is_dir($dir))
		{
			if (!@mkdir($dir, 0755, true))
				return false;
			@file_put_contents($dir . '/index.php', "<?php\n\n// Try to handle it with the upper level index.php.\nif (file_exists(dirname(dirname(__FILE__)) . '/index.php'))\n\tinclude (dirname(dirname(__FILE__)) . '/index.php');\nelse\n\texit;\n");
		}

		return $icon === '' ? $dir : $dir . '/' . basename(substr($icon, 7));
	}

	/**
	 * Rarity label key from a percentage.
	 */
	public static function rarity($pct)
	{
		if ($pct === null || $pct < 0)
			return '';
		if ($pct < 2)
			return 'legendary';
		if ($pct < 10)
			return 'rare';
		if ($pct <= 25)
			return 'uncommon';

		return 'common';
	}

	/**
	 * Preload featured badges for a set of members (one query for a whole topic page).
	 * Members who have not chosen any get their highest, rarest badges automatically.
	 */
	public static function loadFeatured(array $members)
	{
		global $smcFunc, $modSettings;

		$members = array_unique(array_filter(array_map('intval', $members)));
		$members = array_diff($members, array_keys(self::$featured));
		if (empty($members))
			return;

		$cap = isset($modSettings['bsa_sidebar_cap']) ? (int) $modSettings['bsa_sidebar_cap'] : 3;
		$todo = array();
		foreach ($members as $id)
		{
			if (($cached = cache_get_data('bsa_feat_' . $id, 300)) !== null)
				self::$featured[$id] = $cached;
			else
			{
				self::$featured[$id] = array();
				$todo[] = $id;
			}
		}

		if (empty($todo) || $cap < 1)
			return;

		$request = $smcFunc['db_query']('', '
			SELECT a.id_member, a.level, a.featured_slot, b.id_badge, b.slug, b.name, b.rarity_bp, t.icon,
				(SELECT COUNT(*) FROM {db_prefix}bsa_tiers AS t2 WHERE t2.id_badge = b.id_badge) AS tier_count
			FROM {db_prefix}bsa_awards AS a
				INNER JOIN {db_prefix}bsa_badges AS b ON (b.id_badge = a.id_badge AND b.status = {int:active} AND b.visibility != {string:staff})
				LEFT JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = a.id_badge AND t.level = a.level)
			WHERE a.id_member IN ({array_int:members})
			ORDER BY a.id_member, CASE WHEN a.featured_slot > 0 THEN a.featured_slot ELSE 99 END, a.level DESC, b.holders',
			array(
				'members' => $todo,
				'active' => 1,
				'staff' => 'staff',
			)
		);
		$rows = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[(int) $row['id_member']][] = $row;
		$smcFunc['db_free_result']($request);

		foreach ($todo as $id)
		{
			$list = array();
			if (!empty($rows[$id]))
			{
				$chosen = array_filter($rows[$id], function ($r) { return (int) $r['featured_slot'] > 0; });
				$source = !empty($chosen) ? $chosen : $rows[$id];
				foreach (array_slice($source, 0, $cap) as $r)
					$list[] = array(
						'id' => (int) $r['id_badge'],
						'label' => self::label($r['slug'], $r['name'], (int) $r['level'], (int) $r['tier_count']),
						'icon' => self::iconUrl($r['icon']),
						'rarity' => (int) $r['rarity_bp'] < 0 ? null : $r['rarity_bp'] / 100,
					);
			}
			self::$featured[$id] = $list;
			cache_put_data('bsa_feat_' . $id, $list, 300);
		}
	}

	/**
	 * Drop a member's cached featured badges after a change.
	 */
	public static function forgetMember($id_member)
	{
		unset(self::$featured[(int) $id_member]);
		cache_put_data('bsa_feat_' . (int) $id_member, null);
	}

	/**
	 * A member's groups (primary, additional and post group).
	 *
	 * @return int[]
	 */
	public static function memberGroups($id_member)
	{
		global $smcFunc, $user_info;

		if ((int) $id_member === (int) $user_info['id'] && !empty($user_info['groups']))
			return array_map('intval', $user_info['groups']);

		$request = $smcFunc['db_query']('', '
			SELECT id_group, id_post_group, additional_groups
			FROM {db_prefix}members
			WHERE id_member = {int:member}',
			array('member' => (int) $id_member)
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		if (empty($row))
			return array();

		$groups = array((int) $row['id_group'], (int) $row['id_post_group']);
		if ($row['additional_groups'] !== '')
			$groups = array_merge($groups, array_map('intval', explode(',', $row['additional_groups'])));

		return array_unique($groups);
	}

	/**
	 * All registered triggers: core ones plus anything added by providers and other mods.
	 *
	 * Each entry: label, type (counter|streak|distinct|oneoff|membership), provider,
	 * backfill (callable for the retroactive scan, or null if history can't be rebuilt).
	 *
	 * @return array trigger_key => definition
	 */
	public static function triggers()
	{
		global $txt;

		if (self::$triggers !== null)
			return self::$triggers;

		$core = array(
			'core.posts' => array('type' => 'counter', 'backfill' => 'bsa_backfill_posts'),
			'core.topics' => array('type' => 'counter', 'backfill' => 'bsa_backfill_topics'),
			'core.night_posts' => array('type' => 'counter', 'backfill' => null),
			'core.topic_replies_max' => array('type' => 'counter', 'backfill' => 'bsa_backfill_topic_replies'),
			'core.topic_views_max' => array('type' => 'counter', 'backfill' => 'bsa_backfill_topic_views'),
			'core.likes_received' => array('type' => 'counter', 'backfill' => 'bsa_backfill_likes_received'),
			'core.likes_given' => array('type' => 'distinct', 'backfill' => 'bsa_backfill_likes_given'),
			'core.years' => array('type' => 'counter', 'backfill' => 'bsa_backfill_years'),
			'core.visit_days' => array('type' => 'counter', 'backfill' => null),
			'core.post_streak' => array('type' => 'streak', 'backfill' => null),
			'core.founding' => array('type' => 'oneoff', 'backfill' => 'bsa_backfill_founding'),
			'core.profile_complete' => array('type' => 'oneoff', 'backfill' => 'bsa_backfill_profile'),
			'core.polls_created' => array('type' => 'counter', 'backfill' => 'bsa_backfill_polls_created'),
			'core.poll_votes' => array('type' => 'distinct', 'backfill' => 'bsa_backfill_poll_votes'),
			'core.boards_posted' => array('type' => 'distinct', 'backfill' => 'bsa_backfill_boards'),
			'core.welcomes' => array('type' => 'distinct', 'backfill' => 'bsa_backfill_welcomes'),
			'core.revived' => array('type' => 'oneoff', 'backfill' => null),
			'core.staff' => array('type' => 'membership', 'backfill' => 'bsa_backfill_staff'),
		);

		$triggers = array();
		foreach ($core as $key => $def)
			$triggers[$key] = $def + array(
				'label' => isset($txt['bsa_trigger_' . str_replace('.', '_', $key)]) ? $txt['bsa_trigger_' . str_replace('.', '_', $key)] : $key,
				'provider' => 'core',
			);

		// BoredSkull mods installed on this forum.
		foreach (self::providers() as $name => $provider)
			foreach ($provider['triggers'] as $key => $def)
				$triggers[$key] = array(
					'label' => isset($txt['bsa_trigger_' . str_replace('.', '_', $key)]) ? $txt['bsa_trigger_' . str_replace('.', '_', $key)] : $key,
					'type' => 'counter',
					'backfill' => 'sync',
					'provider' => $provider['label'],
				);

		// Any other mod can register triggers too.
		call_integration_hook('integrate_bs_achievements_triggers', array(&$triggers));

		foreach ($triggers as $key => $def)
			$triggers[$key] += array('label' => $key, 'type' => 'counter', 'backfill' => null, 'provider' => 'other');

		return self::$triggers = $triggers;
	}

	/**
	 * Active ecosystem providers: those whose mod tables exist on this forum.
	 *
	 * @return array name => definition
	 */
	public static function providers()
	{
		static $providers = null;

		if ($providers !== null)
			return $providers;

		require_once(__DIR__ . '/Providers.php');
		$tables = self::tables();
		$providers = array();
		foreach (bsa_provider_definitions() as $name => $def)
		{
			foreach ($def['tables'] as $table)
				if (!isset($tables[$table]))
					continue 2;
			$providers[$name] = $def;
		}

		return $providers;
	}

	/**
	 * This forum's tables (without prefix), cached for an hour.
	 *
	 * @return array table => true
	 */
	public static function tables()
	{
		global $smcFunc, $db_prefix, $db_name;

		if (($tables = cache_get_data('bsa_tables', 3600)) !== null)
			return $tables;

		db_extend('packages');
		$prefix = preg_replace('~^`[^`]+`\.~', '', $db_prefix);
		$tables = array();
		foreach ((array) $smcFunc['db_list_tables'](false, $prefix . '%') as $table)
			$tables[substr($table, strlen($prefix))] = true;

		cache_put_data('bsa_tables', $tables, 3600);

		return $tables;
	}

	/**
	 * Sync provider triggers for some members from the other mods' own tables.
	 * Only counters that actually changed are written and evaluated.
	 *
	 * @param int[] $members
	 * @param string|null $only Limit to one provider
	 */
	public static function syncMembers(array $members, $only = null)
	{
		global $smcFunc;

		$members = array_values(array_unique(array_filter(array_map('intval', $members))));
		if (empty($members) || !self::enabled())
			return;

		$keys = array();
		foreach (self::providers() as $name => $def)
		{
			if ($only !== null && $only !== $name)
				continue;
			foreach ($def['triggers'] as $key => $t)
				if (self::isWatched($key))
					$keys[$key] = $t;
		}
		if (empty($keys))
			return;

		// What we already know.
		$current = array();
		$request = $smcFunc['db_query']('', '
			SELECT id_member, trigger_key, value
			FROM {db_prefix}bsa_counters
			WHERE id_member IN ({array_int:members})
				AND trigger_key IN ({array_string:keys})',
			array(
				'members' => $members,
				'keys' => array_keys($keys),
			)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$current[$row['trigger_key']][(int) $row['id_member']] = (int) $row['value'];
		$smcFunc['db_free_result']($request);

		foreach ($keys as $key => $t)
		{
			$values = self::runSync($t, $members);
			foreach ($members as $id)
			{
				$new = isset($values[$id]) ? $values[$id] : 0;
				$old = isset($current[$key][$id]) ? $current[$key][$id] : null;
				if ($old === $new || ($old === null && $new === 0))
					continue;

				self::setCounter($key, $id, $new);
				self::evaluate($key, $id, $new);
			}
		}
	}

	/**
	 * Run a provider trigger's sync query.
	 *
	 * @return array id_member => value
	 */
	private static function runSync(array $trigger, array $members)
	{
		global $smcFunc;

		$values = array();
		$request = $smcFunc['db_query']('', $trigger['sql'], array_merge(isset($trigger['params']) ? $trigger['params'] : array(), array(
			'members' => $members,
			'db_error_skip' => true,
		)));
		if ($request === false)
			return $values;

		while ($row = $smcFunc['db_fetch_assoc']($request))
			$values[(int) $row['id_member']] = max(0, (int) $row['value']);
		$smcFunc['db_free_result']($request);

		return $values;
	}

	/**
	 * Add the default badges for newly detected providers. Safe to call repeatedly.
	 *
	 * @return int Number of badges added
	 */
	public static function installProviderBadges()
	{
		global $smcFunc, $txt;

		$added = 0;
		foreach (self::providers() as $name => $def)
			foreach ($def['badges'] as $badge)
				if (self::insertBadge($badge + array('provider' => $name, 'condition_type' => 'counter')))
					$added++;

		if ($added > 0)
			self::clearCache();

		return $added;
	}

	/**
	 * Insert a badge definition (default or provider) if its slug isn't taken.
	 *
	 * @return bool True if inserted
	 */
	public static function insertBadge(array $badge)
	{
		global $smcFunc, $txt;

		$request = $smcFunc['db_query']('', '
			SELECT id_badge
			FROM {db_prefix}bsa_badges
			WHERE slug = {string:slug}',
			array('slug' => $badge['slug'])
		);
		$exists = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);
		if ($exists)
			return false;

		$id_category = self::categoryId(isset($badge['category']) ? $badge['category'] : 'other');

		$request = $smcFunc['db_query']('', '
			SELECT MAX(sort_order)
			FROM {db_prefix}bsa_badges',
			array()
		);
		list ($max) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$id_badge = $smcFunc['db_insert']('insert',
			'{db_prefix}bsa_badges',
			array(
				'id_category' => 'int', 'slug' => 'string-64', 'name' => 'string-100', 'description' => 'string-255',
				'condition_type' => 'string-16', 'trigger_key' => 'string-64', 'visibility' => 'string-16',
				'revocable' => 'int', 'status' => 'int', 'sort_order' => 'int', 'provider' => 'string-64',
			),
			array(
				$id_category,
				$badge['slug'],
				isset($txt['bsa_badge_' . $badge['slug']]) ? $txt['bsa_badge_' . $badge['slug']] : ucwords(str_replace('_', ' ', $badge['slug'])),
				isset($txt['bsa_badge_' . $badge['slug'] . '_desc']) ? $txt['bsa_badge_' . $badge['slug'] . '_desc'] : '',
				$badge['condition_type'],
				$badge['trigger_key'],
				isset($badge['visibility']) ? $badge['visibility'] : 'public',
				!empty($badge['revocable']) ? 1 : 0,
				1,
				(int) $max + 10,
				isset($badge['provider']) ? $badge['provider'] : 'core',
			),
			array('id_badge'),
			1
		);

		foreach ($badge['tiers'] as $i => $tier)
			$smcFunc['db_insert']('ignore',
				'{db_prefix}bsa_tiers',
				array('id_badge' => 'int', 'level' => 'int', 'threshold' => 'int', 'points' => 'int', 'icon' => 'string-255'),
				array((int) $id_badge, $i + 1, $tier[0], $tier[1], $badge['glyph'] . '_' . ($i + 1) . '.svg'),
				array('id_tier')
			);

		return true;
	}

	/**
	 * Category ID by slug, created if missing.
	 */
	public static function categoryId($slug)
	{
		global $smcFunc, $txt;

		$request = $smcFunc['db_query']('', '
			SELECT id_category
			FROM {db_prefix}bsa_categories
			WHERE slug = {string:slug}',
			array('slug' => $slug)
		);
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		if (!empty($row))
			return (int) $row[0];

		return (int) $smcFunc['db_insert']('insert',
			'{db_prefix}bsa_categories',
			array('slug' => 'string-64', 'name' => 'string-100', 'icon' => 'string-255', 'sort_order' => 'int'),
			array($slug, isset($txt['bsa_cat_' . $slug]) ? $txt['bsa_cat_' . $slug] : ucwords(str_replace('_', ' ', $slug)), '', 50),
			array('id_category'),
			1
		);
	}

	/**
	 * Re-check every member who has a counter for a trigger against the current badge
	 * requirements, e.g. after thresholds were lowered. Silent: no alerts.
	 *
	 * @return int Next start offset, or 0 when done
	 */
	public static function recheckTrigger($trigger, $start, $batch = 500)
	{
		global $smcFunc;

		self::clearCache();
		$request = $smcFunc['db_query']('', '
			SELECT id_member, value
			FROM {db_prefix}bsa_counters
			WHERE trigger_key = {string:trigger}
			ORDER BY id_member
			LIMIT {int:start}, {int:batch}',
			array(
				'trigger' => $trigger,
				'start' => (int) $start,
				'batch' => (int) $batch,
			)
		);
		$rows = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = $row;
		$smcFunc['db_free_result']($request);

		$old = self::$mode;
		self::$mode = 'recheck';
		foreach ($rows as $row)
			self::evaluate($trigger, (int) $row['id_member'], (int) $row['value']);
		self::$mode = $old;

		return count($rows) < $batch ? 0 : $start + $batch;
	}

	/**
	 * Set a counter to an exact value without evaluating (used by the retroactive scan).
	 */
	public static function setCounter($trigger, $id_member, $value)
	{
		self::writeCounter($trigger, (int) $id_member, (int) $value, self::today());
	}

	/**
	 * Build a shield icon from a glyph and palette, save it, and return its path
	 * relative to images/bs_achievements/ (e.g. custom/b_trophy_gold.svg).
	 *
	 * @return string|false
	 */
	public static function buildIcon($glyph, $palette)
	{
		global $settings;

		require_once(__DIR__ . '/Glyphs.php');
		$glyphs = bsa_glyphs();
		if (!isset($glyphs[$glyph]) || !isset(self::$palettes[$palette]))
			return false;

		$name = 'custom/b_' . preg_replace('~[^a-z0-9\-]~', '', $glyph) . '_' . $palette . '.svg';
		$path = self::customPath($name);
		if ($path === false)
			return false;

		if (file_exists($path))
			return $name;

		if (@file_put_contents($path, self::iconSvg($glyphs[$glyph], $palette, $glyph . $palette)) === false)
			return false;

		return $name;
	}

	/**
	 * The shield SVG markup.
	 */
	public static function iconSvg($glyph_markup, $palette, $id = 'g')
	{
		list ($light, $dark, $rim, $glyph_colour) = self::$palettes[$palette];
		$id = 'bsa' . preg_replace('~[^a-z0-9]~i', '', $id);
		$shield = 'M32 3 L56 11 V30 C56 45.5 45.5 55.5 32 61 C18.5 55.5 8 45.5 8 30 V11 Z';
		$inner = 'M32 8.5 L51 14.8 V30 C51 42.6 42.6 50.6 32 55.4 C21.4 50.6 13 42.6 13 30 V14.8 Z';

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64"><defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $light . '"/><stop offset="1" stop-color="' . $dark . '"/></linearGradient></defs><path d="' . $shield . '" fill="url(#' . $id . ')" stroke="' . $rim . '" stroke-width="2.5" stroke-linejoin="round"/><path d="' . $inner . '" fill="none" stroke="#ffffff" stroke-opacity=".35" stroke-width="1.2"/><g transform="translate(19 16) scale(1.08)" fill="none" stroke="' . $glyph_colour . '" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">' . $glyph_markup . '</g></svg>' . "\n";
	}

	/**
	 * Points per member: the sum of points for every tier they hold.
	 *
	 * @param int $limit
	 * @param int $since Only count awards and upgrades logged since this time (0 = all time)
	 * @return array list of array(id_member, points, badges)
	 */
	public static function leaderboard($limit = 50, $since = 0)
	{
		global $smcFunc;

		$rows = array();
		if (empty($since))
			$request = $smcFunc['db_query']('', '
				SELECT a.id_member, SUM(t.points) AS points, COUNT(DISTINCT a.id_badge) AS badges
				FROM {db_prefix}bsa_awards AS a
					INNER JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = a.id_badge AND t.level <= a.level)
					INNER JOIN {db_prefix}bsa_badges AS b ON (b.id_badge = a.id_badge AND b.status != {int:disabled})
					INNER JOIN {db_prefix}members AS mem ON (mem.id_member = a.id_member)
				GROUP BY a.id_member
				ORDER BY points DESC, badges DESC
				LIMIT {int:limit}',
				array(
					'disabled' => 0,
					'limit' => (int) $limit,
				)
			);
		else
			$request = $smcFunc['db_query']('', '
				SELECT l.id_member, SUM(t.points) AS points, COUNT(DISTINCT l.id_badge) AS badges
				FROM {db_prefix}bsa_log AS l
					INNER JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = l.id_badge AND t.level = l.level)
					INNER JOIN {db_prefix}members AS mem ON (mem.id_member = l.id_member)
				WHERE l.action IN ({array_string:actions})
					AND l.log_time >= {int:since}
				GROUP BY l.id_member
				ORDER BY points DESC, badges DESC
				LIMIT {int:limit}',
				array(
					'actions' => array('award', 'upgrade'),
					'since' => (int) $since,
					'limit' => (int) $limit,
				)
			);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = array('id_member' => (int) $row['id_member'], 'points' => (int) $row['points'], 'badges' => (int) $row['badges']);
		$smcFunc['db_free_result']($request);

		return $rows;
	}

	/**
	 * Read a counter row.
	 *
	 * @return array|null value, last_day
	 */
	private static function getCounterRow($trigger, $id_member)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT value, last_day
			FROM {db_prefix}bsa_counters
			WHERE id_member = {int:member}
				AND trigger_key = {string:trigger}',
			array(
				'member' => (int) $id_member,
				'trigger' => $trigger,
			)
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		return $row ?: null;
	}

	/**
	 * Write a counter row outright (used for streaks and daily counters).
	 */
	private static function writeCounter($trigger, $id_member, $value, $last_day)
	{
		global $smcFunc;

		$smcFunc['db_insert']('replace',
			'{db_prefix}bsa_counters',
			array('id_member' => 'int', 'trigger_key' => 'string-64', 'value' => 'int', 'last_day' => 'int', 'updated_at' => 'int'),
			array((int) $id_member, $trigger, (int) $value, (int) $last_day, time()),
			array('id_member', 'trigger_key')
		);
	}

	/**
	 * Atomic counter update that works on MySQL and PostgreSQL.
	 *
	 * @return int The new value
	 */
	private static function updateCounter($trigger, $id_member, $mode, $value)
	{
		global $smcFunc;

		$params = array(
			'member' => $id_member,
			'trigger' => $trigger,
			'value' => $value,
			'now' => time(),
		);

		if ($mode === 'set')
			$set = 'value = {int:value}';
		elseif ($mode === 'max')
			$set = 'value = CASE WHEN value < {int:value} THEN {int:value} ELSE value END';
		else
			$set = 'value = value + {int:value}';

		$update = '
			UPDATE {db_prefix}bsa_counters
			SET ' . $set . ', updated_at = {int:now}
			WHERE id_member = {int:member}
				AND trigger_key = {string:trigger}';

		$smcFunc['db_query']('', $update, $params);

		// No row yet: create it. If another request created it first, update that one instead.
		if ($smcFunc['db_affected_rows']() == 0)
		{
			$smcFunc['db_insert']('ignore',
				'{db_prefix}bsa_counters',
				array('id_member' => 'int', 'trigger_key' => 'string-64', 'value' => 'int', 'last_day' => 'int', 'updated_at' => 'int'),
				array($id_member, $trigger, $value, self::today(), time()),
				array('id_member', 'trigger_key')
			);

			if ($smcFunc['db_affected_rows']() == 0)
				$smcFunc['db_query']('', $update, $params);
		}

		$row = self::getCounterRow($trigger, $id_member);

		return $row === null ? 0 : (int) $row['value'];
	}

	/**
	 * Audit log.
	 */
	private static function log($id_member, $id_badge, $action, $by, $reason, $level)
	{
		global $smcFunc;

		$smcFunc['db_insert']('insert',
			'{db_prefix}bsa_log',
			array('id_member' => 'int', 'id_badge' => 'int', 'level' => 'int', 'action' => 'string-16', 'id_actor' => 'int', 'reason' => 'string-255', 'log_time' => 'int'),
			array((int) $id_member, (int) $id_badge, (int) $level, $action, (int) $by, (string) $reason, time()),
			array('id_log')
		);
	}
}
}
