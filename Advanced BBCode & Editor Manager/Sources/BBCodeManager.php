<?php

/**
 * Advanced BBCode & Editor Manager for SMF 2.1
 *
 * Builds the editor toolbar from the active profile, and enforces each
 * profile's allowed tags on the server. Showing custom BBCodes in posts is in
 * BBCodeManager-Tags.php, so that pages without an editor only load that.
 *
 * @package BBCodeManager
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.1
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/BBCodeManager-Tags.php');

class BBM extends BBM_Tags
{
	protected static $all_tags = null;

	/**
	 * The text inserted by a toolbar button.
	 */
	public static function insertion(array $t)
	{
		$open = '[' . $t['tag'];

		if (!empty($t['params']))
		{
			$values = array();
			$any = false;
			$required = false;
			foreach ($t['params'] as $p)
			{
				$d = isset($p['default']) ? (string) $p['default'] : '';
				$values[] = $d;
				$any = $any || $d !== '';
				$required = $required || !empty($p['required']);
			}

			if ($any || $required)
			{
				$value = rtrim(implode('|', $values), '|');
				$open .= '=' . (preg_match('~[\s\]]~', $value) ? '"' . $value . '"' : $value);
			}
		}

		$open .= ']';

		return array($open, $t['mode'] === 'closed' ? '' : '[/' . $t['tag'] . ']');
	}

	/* ------------------------------------------------------------------
	 * Profiles and enforcement
	 * ---------------------------------------------------------------- */

	public static function postingContext()
	{
		$action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';

		if ($action === 'pm')
			return 'pm';
		if ($action === 'profile')
			return 'signature';

		return 'post';
	}

	/**
	 * The profile for this user, board and context: the highest priority
	 * matching rule, otherwise the default profile, otherwise none (SMF's normal editor).
	 */
	public static function activeProfile()
	{
		global $user_info, $board;

		if (self::$profile !== false)
			return self::$profile;

		$config = self::config();

		// An admin trying a profile in their own editor.
		if (!empty($_SESSION['bbm_try_profile']) && !empty($user_info['is_admin']) && isset($config['profiles'][(int) $_SESSION['bbm_try_profile']]))
			return self::$profile = $config['profiles'][(int) $_SESSION['bbm_try_profile']];

		$where = self::postingContext();
		$groups = array_map('intval', isset($user_info['groups']) ? (array) $user_info['groups'] : array(-1));
		$id_board = empty($board) ? 0 : (int) $board;

		foreach ($config['rules'] as $rule)
		{
			if (!isset($config['profiles'][$rule['id_profile']]))
				continue;
			if (!empty($rule['contexts']) && !in_array($where, $rule['contexts'], true))
				continue;
			if (!empty($rule['boards']) && ($where !== 'post' || !in_array($id_board, $rule['boards'], true)))
				continue;
			if (!empty($rule['groups']) && !array_intersect($groups, $rule['groups']))
				continue;

			return self::$profile = $config['profiles'][$rule['id_profile']];
		}

		foreach ($config['profiles'] as $profile)
			if ($profile['is_default'])
				return self::$profile = $profile;

		return self::$profile = null;
	}

	/**
	 * @return array|null Allowed tag names, or null for no restriction.
	 */
	public static function allowedTags($profile)
	{
		global $modSettings, $user_info;

		if (empty($profile) || $profile['allowed'] === null)
			return null;

		if (!empty($modSettings['bbm_admin_bypass']) && !empty($user_info['is_admin']) && empty($_SESSION['bbm_try_profile']))
			return null;

		return array_map('strtolower', $profile['allowed']);
	}

	/**
	 * Every tag name known to SMF (core, other mods and ours).
	 */
	public static function allTagNames()
	{
		if (self::$all_tags !== null)
			return self::$all_tags;

		$names = array();
		$codes = parse_bbc(false);
		if (is_array($codes))
			foreach ($codes as $code)
				if (isset($code['tag']))
					$names[strtolower($code['tag'])] = true;

		// Our own tags always count, whatever order the hooks ran in.
		foreach (self::config()['tags'] as $t)
			$names[$t['tag']] = true;

		$names = array_keys($names);
		sort($names);

		return self::$all_tags = $names;
	}

	/**
	 * integrate_preparsecode: remove tags the active profile doesn't allow.
	 * This runs on the server for every post, PM, signature, quick edit and
	 * preview, so hiding a button is never the only protection.
	 */
	public static function preparse(&$message, $previewing = false)
	{
		global $modSettings;

		if (empty($modSettings['bbm_enabled']) || $message === '' || strpos($message, '[') === false)
			return;

		$allowed = self::allowedTags(self::activeProfile());
		if ($allowed === null)
			return;

		$blocked = array_values(array_diff(self::allTagNames(), $allowed));
		if (!empty($blocked))
			$message = self::stripTags($message, $blocked);
	}

	/**
	 * Remove the opening and closing markers of blocked tags but keep their
	 * content. Text inside [code], [php] and [nobbc] is left alone
	 * unless those tags are blocked too.
	 */
	public static function stripTags($message, array $blocked)
	{
		$blocked = array_map('strtolower', $blocked);
		$protect = array_values(array_diff(array('code', 'php', 'nobbc'), $blocked));
		$list = implode('|', array_map(function ($t)
		{
			return preg_quote($t, '~');
		}, $blocked));
		$strip = '~\[/?(?:' . $list . ')(?=[\s=\]/])[^\]]*\]~i';

		if (empty($protect))
			return (string) preg_replace($strip, '', $message);

		$parts = preg_split('~(\[(' . implode('|', $protect) . ')(?=[\s=\]])[^\]]*\].*?\[/\2\])~is', $message, -1, PREG_SPLIT_DELIM_CAPTURE);
		if ($parts === false)
			return (string) preg_replace($strip, '', $message);

		$out = '';
		foreach ($parts as $i => $part)
		{
			if ($i % 3 === 0)
				$out .= preg_replace($strip, '', $part);
			elseif ($i % 3 === 1)
				$out .= $part;
		}

		return $out;
	}

	/* ------------------------------------------------------------------
	 * Editor
	 * ---------------------------------------------------------------- */

	/**
	 * Map editor button codes to BBCode tags (SMF's own map takes priority).
	 */
	public static function coreTagMap()
	{
		return array(
			'bold' => 'b', 'italic' => 'i', 'underline' => 'u', 'strike' => 's',
			'superscript' => 'sup', 'subscript' => 'sub', 'pre' => 'pre', 'left' => 'left',
			'center' => 'center', 'right' => 'right', 'justify' => 'justify', 'font' => 'font',
			'size' => 'size', 'color' => 'color', 'floatleft' => 'float', 'floatright' => 'float',
			'youtube' => 'youtube', 'image' => 'img', 'link' => 'url', 'email' => 'email',
			'table' => 'table', 'code' => 'code', 'quote' => 'quote', 'bulletlist' => 'list',
			'orderedlist' => 'list', 'horizontalrule' => 'hr', 'ltr' => 'ltr', 'rtl' => 'rtl',
		);
	}

	/**
	 * Used by the admin toolbar builder before an editor has been opened.
	 */
	public static function fallbackButtons()
	{
		return array(
			'bold' => 'Bold', 'italic' => 'Italic', 'underline' => 'Underline', 'strike' => 'Strikethrough',
			'superscript' => 'Superscript', 'subscript' => 'Subscript', 'pre' => 'Preformatted',
			'left' => 'Align left', 'center' => 'Center', 'right' => 'Align right',
			'font' => 'Font', 'size' => 'Font size', 'color' => 'Font colour',
			'floatleft' => 'Float left', 'floatright' => 'Float right', 'youtube' => 'YouTube',
			'image' => 'Insert image', 'link' => 'Insert link', 'email' => 'Insert email',
			'code' => 'Code', 'quote' => 'Quote', 'bulletlist' => 'Bulleted list',
			'orderedlist' => 'Numbered list', 'horizontalrule' => 'Horizontal rule',
			'removeformat' => 'Remove formatting', 'source' => 'View source',
		);
	}

	public static function knownButtons()
	{
		global $modSettings;

		$known = !empty($modSettings['bbm_known_buttons']) ? json_decode($modSettings['bbm_known_buttons'], true) : null;

		return is_array($known) && !empty($known) ? $known : self::fallbackButtons();
	}

	/**
	 * integrate_bbc_buttons: rebuild the toolbar from the active profile.
	 */
	public static function bbcButtons(&$bbc_tags, &$editor_tag_map)
	{
		global $modSettings, $txt;

		if (empty($modSettings['bbm_enabled']))
			return;

		loadLanguage('BBCodeManager');
		$config = self::config();

		// Remember the buttons SMF and other mods provide, for the toolbar builder.
		$known = array();
		$seen = array();
		foreach ($bbc_tags as $row)
			foreach ($row as $button)
				if (!empty($button['code']) && strpos($button['code'], 'bbm_') !== 0)
				{
					$known[$button['code']] = $button;
					$seen[$button['code']] = isset($button['description']) && is_string($button['description']) ? $button['description'] : $button['code'];
				}
		self::rememberButtons($seen);

		$tag_map = (is_array($editor_tag_map) ? $editor_tag_map : array()) + self::coreTagMap();

		$custom = array();
		$assets = array('formats' => array(), 'shortcuts' => array(), 'icons' => array(), 'commands' => array());
		foreach ($config['tags'] as $t)
		{
			if (!$t['enabled'])
				continue;

			$assets['formats'][] = array(
				'tag' => $t['tag'],
				'block' => $t['block_level'],
				'closed' => $t['mode'] === 'closed',
				'label' => $t['title'],
			);

			// Skull Composer's / menu lists every custom BBCode, with or without a button.
			list ($open, $close) = self::insertion($t);
			$assets['commands'][] = array(
				'tag' => $t['tag'],
				'label' => $t['title'],
				'open' => $open,
				'close' => $close,
				'block' => $t['block_level'],
			);

			if (!$t['button'])
				continue;

			$code = 'bbm_' . $t['tag'];
			$custom[$code] = array(
				'code' => $code,
				'description' => $t['tooltip'] !== '' ? $t['tooltip'] : $t['title'],
				'before' => $open,
				'after' => $close,
			);
			$tag_map[$code] = $t['tag'];
			$editor_tag_map[$code] = $t['tag'];

			if ($t['shortcut'] !== '')
				$assets['shortcuts'][] = array('code' => $code, 'keys' => $t['shortcut']);
			$assets['icons'][$code] = $t['icon'] !== '' ? $t['icon'] : '';
		}

		$profile = self::activeProfile();
		$allowed = self::allowedTags($profile);

		$all = $known + $custom;
		foreach ($config['tooltips'] as $code => $tip)
			if (isset($all[$code]) && (string) $tip !== '')
				$all[$code]['description'] = $tip;

		$ok = function ($code) use ($allowed, $tag_map)
		{
			return $allowed === null || !isset($tag_map[$code]) || in_array(strtolower($tag_map[$code]), $allowed, true);
		};

		$rows = array();
		if (!empty($profile['toolbar']))
		{
			foreach ($profile['toolbar'] as $row)
			{
				$out = array();
				foreach ((array) $row as $item)
				{
					if ($item === '|')
						$out[] = array();
					elseif (isset($all[$item]) && $ok($item))
						$out[] = $all[$item];
				}

				if (($out = self::tidyRow($out)) !== array())
					$rows[] = $out;
			}
		}
		else
		{
			foreach ($bbc_tags as $row)
			{
				$out = array();
				foreach ($row as $button)
				{
					if (empty($button['code']))
						$out[] = array();
					elseif (isset($all[$button['code']]) && $ok($button['code']))
						$out[] = $all[$button['code']];
				}

				if (($out = self::tidyRow($out)) !== array())
					$rows[] = $out;
			}

			$extra = array();
			foreach ($custom as $code => $button)
				if ($ok($code))
					$extra[] = $all[$code];
			if (!empty($extra))
				$rows[] = $extra;
		}

		$bbc_tags = $rows;

		self::editorAssets($assets, $allowed);
	}

	/**
	 * Remove leading, trailing and doubled separators.
	 */
	protected static function tidyRow(array $row)
	{
		$out = array();
		foreach ($row as $item)
		{
			if (empty($item) && (empty($out) || empty(end($out))))
				continue;
			$out[] = $item;
		}

		while (!empty($out) && empty(end($out)))
			array_pop($out);

		return $out;
	}

	/**
	 * The button names for the admin's toolbar builder. Only admins use that, and the names are in
	 * each member's own language, so saving everybody's would mean constantly changing them.
	 */
	protected static function rememberButtons(array $seen)
	{
		global $modSettings, $user_info;

		if (empty($seen) || (empty($user_info['is_admin']) && !empty($modSettings['bbm_known_buttons'])))
			return;

		$json = json_encode($seen);
		if (!isset($modSettings['bbm_known_buttons']) || $modSettings['bbm_known_buttons'] !== $json)
			updateSettings(array('bbm_known_buttons' => $json));
	}

	protected static function editorAssets(array $assets, $allowed)
	{
		global $modSettings, $settings, $txt;

		// On their own rather than in SMF's combined files. Those would otherwise be different on
		// pages with an editor, and have to be downloaded all over again.
		loadCSSFile('bbcodemanager-editor.css', array('minimize' => false, 'seed' => self::VERSION), 'smf_bbm_editor');
		loadJavaScriptFile('bbcodemanager-editor.js', array('minimize' => false, 'defer' => true, 'seed' => self::VERSION), 'smf_bbm_editor');

		$css = '';
		foreach ($assets['icons'] as $code => $icon)
		{
			if ($icon !== '' && preg_match('~^[a-z0-9_.-]+$~i', $icon))
				$css .= '.sceditor-button-' . $code . ' div{background:url("' . $settings['default_theme_url'] . '/images/bbm/' . $icon . '") center/16px 16px no-repeat !important}';
			// Buttons without icons are given a visible two-letter label by
			// bbcodemanager-editor.js after SCEditor builds its toolbar.
		}
		if ($css !== '')
			addInlineCss($css);

		if ($allowed !== null)
			foreach (array('formats', 'commands') as $list)
				$assets[$list] = array_values(array_filter($assets[$list], function ($f) use ($allowed)
				{
					return in_array($f['tag'], $allowed, true);
				}));

		addInlineJavaScript('
	var bbmConfig = ' . json_encode(array(
			'formats' => !empty($modSettings['bbm_wysiwyg']) ? $assets['formats'] : array(),
			'shortcuts' => $assets['shortcuts'],
			'icons' => $assets['icons'],
			'iconUrl' => $settings['default_theme_url'] . '/images/bbm/',
			'commands' => $assets['commands'],
			'palette' => !empty($modSettings['bbm_palette']),
			'mobile' => !empty($modSettings['bbm_mobile_toolbar']),
			'txt' => array(
				'palette' => $txt['bbm_palette'],
				'search' => $txt['bbm_palette_search'],
				'none' => $txt['bbm_palette_none'],
				'hint' => $txt['bbm_palette_hint'],
			),
		), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';');
	}

	/* ------------------------------------------------------------------
	 * Other hooks
	 * ---------------------------------------------------------------- */

	public static function adminAreas(&$admin_areas)
	{
		global $txt;

		loadLanguage('BBCodeManager');

		$admin_areas['config']['areas']['bbcmanager'] = array(
			'label' => $txt['bbm_title'],
			'file' => 'BBCodeManager-Admin.php',
			'function' => 'BBM_Admin::main',
			'icon' => 'posts',
			'permission' => array('admin_forum'),
			'subsections' => array(
				'tags' => array($txt['bbm_tab_tags']),
				'library' => array($txt['bbm_tab_library']),
				'profiles' => array($txt['bbm_tab_profiles']),
				'rules' => array($txt['bbm_tab_rules']),
				'buttons' => array($txt['bbm_tab_buttons']),
				'transfer' => array($txt['bbm_tab_transfer']),
				'history' => array($txt['bbm_tab_history']),
				'diagnostics' => array($txt['bbm_tab_diagnostics']),
				'settings' => array($txt['bbm_tab_settings']),
				'appearance' => array($txt['bbm_tab_appearance']),
			),
		);
	}

	public static function credits()
	{
		global $context, $txt;

		loadLanguage('BBCodeManager');
		$context['copyrights']['mods'][] = sprintf($txt['bbm_credits'], self::VERSION);
	}
}
