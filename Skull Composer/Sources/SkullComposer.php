<?php
/**
 * Skull Composer - a modern composer for SMF 2.1
 *
 * Replaces SCEditor with a source-mode composer (live preview, markdown
 * shortcuts, slash commands, paste-to-upload, docked replies, multi-quote,
 * edit history). Posts are always stored as plain BBCode.
 *
 * @package SkullComposer
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.5
 */

if (!defined('SMF'))
	die('No direct access...');

if (!defined('SKC_VERSION'))
	define('SKC_VERSION', '1.1.5');

/**
 * Default value of every setting. install.php writes these; skc_opt() falls back to them.
 *
 * @return array
 */
function skc_defaults()
{
	return array(
		'skc_enabled' => 1,
		'skc_scope_topics' => 1,
		'skc_scope_quickedit' => 1,
		'skc_scope_pm' => 1,
		'skc_scope_tp' => 1,
		'skc_scope_other' => 0,
		'skc_boards_off' => '',
		'skc_allow_classic' => 1,
		'skc_preview' => 'tab',
		'skc_preview_button' => 'buttons',
		'skc_modern_layout' => 1,
		'skc_smiley_row' => 1,
		'skc_sceditor_update' => 1,
		'skc_markdown' => 1,
		'skc_slash' => 1,
		'skc_mentions' => 1,
		'skc_emoji' => 1,
		'skc_paste_upload' => 1,
		'skc_autosave' => 1,
		'skc_autosave_days' => 7,
		'skc_dock' => 1,
		'skc_selquote' => 1,
		'skc_multiquote' => 1,
		'skc_newreplies' => 1,
		'skc_newreplies_interval' => 30,
		'skc_history' => 1,
		'skc_history_view' => 'authors',
		'skc_history_restore' => 1,
		'skc_history_max' => 50,
		'skc_history_days' => 0,
	);
}

/**
 * Read a setting, falling back to its default.
 *
 * @param string $key
 * @return mixed
 */
function skc_opt($key)
{
	global $modSettings;

	if (isset($modSettings[$key]))
		return $modSettings[$key];

	$defaults = skc_defaults();
	return isset($defaults[$key]) ? $defaults[$key] : null;
}

/**
 * Current action as a plain string.
 *
 * @return string
 */
function skc_action()
{
	return isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
}

/**
 * Which rollout phase the current page belongs to.
 *
 * topics = new topics, replies, quick reply (phase 1)
 * pm     = personal messages (phase 2; quick edit is handled client-side)
 * tp     = TinyPortal's BBC articles, blocks and downloads (own switch)
 * other  = signatures, calendar, newsletters and anything else (phase 3)
 *
 * @return string
 */
function skc_page_scope()
{
	global $topic;

	$action = skc_action();

	if ($action === 'post' || $action === 'post2')
		return 'topics';
	if ($action === '' && !empty($topic))
		return 'topics';
	if ($action === 'pm')
		return 'pm';
	if (in_array($action, array('tportal', 'tpadmin', 'tpmod'), true) && skc_has_tp())
		return 'tp';

	return 'other';
}

/**
 * Is TinyPortal installed?
 *
 * @return bool
 */
function skc_has_tp()
{
	global $sourcedir;

	return defined('TPVERSION') || file_exists($sourcedir . '/TPortal.php');
}

/**
 * Where TinyPortal's image uploader lives, if this member may use it.
 *
 * @return string
 */
function skc_tp_upload_url()
{
	global $scripturl, $user_info;

	if (!empty($user_info['is_guest']) || !allowedTo(array('tp_articles', 'tp_editownarticle', 'tp_submitbbc', 'tp_submithtml')))
		return '';

	return $scripturl . '?action=tportal;sa=uploadimage';
}

/**
 * What is being edited on pages outside topics (which article, block, download,
 * profile, event...), so browser autosaves of different items stay apart.
 *
 * @param string $scope
 * @return string
 */
function skc_draft_item($scope)
{
	if ($scope !== 'tp' && $scope !== 'other')
		return '';

	$out = array();
	foreach (array('area', 'sa', 'dl', 'article', 'id', 'u', 'eventid') as $key)
		if (isset($_GET[$key]) && is_scalar($_GET[$key]) && $_GET[$key] !== '')
			$out[] = $key . '=' . substr(preg_replace('~[^A-Za-z0-9_.-]~', '', (string) $_GET[$key]), 0, 40);

	// TinyPortal opens the same new-article form as addarticle_bbc or addarticle_html.
	return preg_replace('~sa=addarticle_\w+~', 'sa=addarticle', implode(',', $out));
}

/**
 * Is the composer switched on for this scope (and board)?
 *
 * @param string $scope
 * @return bool
 */
function skc_scope_enabled($scope)
{
	global $board, $context;

	if (empty(skc_opt('skc_enabled')) || !empty($context['skc_disable']))
		return false;

	$map = array('topics' => 'skc_scope_topics', 'pm' => 'skc_scope_pm', 'tp' => 'skc_scope_tp', 'other' => 'skc_scope_other');
	if (!isset($map[$scope]) || empty(skc_opt($map[$scope])))
		return false;

	if (!empty($board) && skc_board_off($board))
		return false;

	return true;
}

/**
 * Is the classic editor forced in this board?
 *
 * @param int $id_board
 * @return bool
 */
function skc_board_off($id_board)
{
	$off = array_filter(array_map('intval', explode(',', (string) skc_opt('skc_boards_off'))));
	return in_array((int) $id_board, $off, true);
}

/**
 * Has this member chosen the classic editor?
 *
 * @return bool
 */
function skc_user_classic()
{
	global $options, $user_info;

	return empty($user_info['is_guest']) && !empty(skc_opt('skc_allow_classic')) && !empty($options['skc_classic']);
}

/**
 * Hook: integrate_sceditor_options
 *
 * Runs inside create_control_richedit() for every editor. When the composer is
 * enabled for this page we tag the editor's options; the options are passed as
 * JSON to sceditor.create(), where skull-composer.js intercepts the call.
 *
 * @param array $sce_options
 */
function skc_sceditor_options(&$sce_options)
{
	global $context;

	// Every editor that stays SCEditor (classic editor, boards and phases
	// left out) gets the newest SCEditor this package ships.
	skc_update_sceditor();

	$scope = skc_page_scope();
	if (!skc_scope_enabled($scope))
		return;

	$editor_id = '';
	if (!empty($context['controls']['richedit']) && is_array($context['controls']['richedit']))
	{
		$keys = array_keys($context['controls']['richedit']);
		$editor_id = (string) end($keys);
	}

	$toolbar = isset($sce_options['toolbar']) && is_string($sce_options['toolbar']) ? $sce_options['toolbar'] : '';
	$colors = isset($sce_options['colors']) && is_string($sce_options['colors']) ? $sce_options['colors'] : '';

	$sce_options['skComposer'] = array(
		'mode' => $scope === 'topics' ? 'full' : $scope,
		'editor' => $editor_id,
		'toolbar' => skc_toolbar($toolbar),
	);

	skc_load_assets($scope, $toolbar, $colors);
}

/** SCEditor version bundled in Themes/default/scripts/skc-sceditor/. */
if (!defined('SKC_SCEDITOR_VERSION'))
	define('SKC_SCEDITOR_VERSION', '3.2.3');

/**
 * Version of the SCEditor build that SMF itself ships, read from the banner
 * at the top of jquery.sceditor.bbcode.min.js ("SCEditor v3.0.0 | ...").
 *
 * @return string Version, or '' if it can't be read.
 */
function skc_core_sceditor_version()
{
	global $settings;
	static $version = null;

	if ($version !== null)
		return $version;

	$version = '';
	$file = $settings['default_theme_dir'] . '/scripts/jquery.sceditor.bbcode.min.js';
	if (is_readable($file) && ($fp = @fopen($file, 'rb')))
	{
		$head = (string) fread($fp, 256);
		fclose($fp);
		if (preg_match('~SCEditor v(\d+\.\d+(?:\.\d+)?)~', $head, $m))
			$version = $m[1];
	}

	return $version;
}

/**
 * Swap SMF's SCEditor for the bundled one when SMF's copy is older.
 *
 * SMF 2.1.8 and earlier ship SCEditor 3.0.0; this loads SCEditor 3.2.3 with
 * the matching jquery.sceditor.smf.js from SMF's own 2.1 branch, under the
 * same script IDs, so nothing else changes. Once SMF ships 3.2.3 or newer
 * itself, SMF's copy is used again. Core files are never touched.
 */
function skc_update_sceditor()
{
	global $context;
	static $done = false;

	if ($done)
		return;
	$done = true;

	if (empty(skc_opt('skc_sceditor_update')) || empty($context['javascript_files']['smf_sceditor_bbcode_js']))
		return;

	$core = skc_core_sceditor_version();
	if ($core !== '' && version_compare($core, SKC_SCEDITOR_VERSION, '>='))
		return;

	loadJavaScriptFile('skc-sceditor/jquery.sceditor.bbcode.min.js', array('default_theme' => true, 'seed' => 'sce' . SKC_SCEDITOR_VERSION), 'smf_sceditor_bbcode');
	loadJavaScriptFile('skc-sceditor/jquery.sceditor.smf.js', array('default_theme' => true, 'minimize' => true, 'seed' => 'sce' . SKC_SCEDITOR_VERSION), 'smf_sceditor_smf');
}

/**
 * Load the CSS, JS and page config once per request.
 *
 * @param string $scope
 * @param string $toolbar
 * @param string $colors
 */
function skc_load_assets($scope, $toolbar = '', $colors = '')
{
	global $smcFunc;
	static $done = false;

	if ($done)
		return;
	$done = true;

	loadLanguage('SkullComposer');
	loadCSSFile('skull-composer.css', array('minimize' => false, 'seed' => 'skc' . SKC_VERSION), 'skc_css');
	loadJavaScriptFile('skull-composer.js', array('minimize' => false, 'seed' => 'skc' . SKC_VERSION), 'skc_js');

	addJavaScriptVar('skcConfig', $smcFunc['json_encode'](skc_build_config($scope, $toolbar, $colors)), false);
	addJavaScriptVar('skcTxt', $smcFunc['json_encode'](skc_js_txt()), false);
}

/**
 * Turn SCEditor's toolbar string ("bold,italic|link||quote") into a button list.
 * Labels and custom icons come from $context['bbc_tags'], so buttons added by
 * other mods (and per-board profiles from the BBCode & Editor Manager) appear
 * exactly as they would in SCEditor. null marks a group separator.
 *
 * @param string $toolbar
 * @return array
 */
function skc_toolbar($toolbar)
{
	global $context;

	$meta = array();
	if (!empty($context['bbc_tags']) && is_array($context['bbc_tags']))
		foreach ($context['bbc_tags'] as $row)
			foreach ((array) $row as $button)
				if (is_array($button) && !empty($button['code']))
					$meta[$button['code']] = $button;

	$skip = array('source', 'maximize');
	$out = array();

	foreach (explode('||', $toolbar) as $row)
	{
		foreach (explode('|', $row) as $group)
		{
			$out[] = null;
			foreach (explode(',', $group) as $code)
			{
				$code = trim($code);
				if ($code === '' || in_array($code, $skip, true))
					continue;

				$button = array('code' => $code);
				if (isset($meta[$code]))
				{
					if (!empty($meta[$code]['description']))
						$button['desc'] = un_htmlspecialchars(strip_tags($meta[$code]['description']));
					if (!empty($meta[$code]['image']))
						$button['image'] = skc_button_image($meta[$code]['image']);
					if (isset($meta[$code]['before']) && is_string($meta[$code]['before']))
						$button['before'] = $meta[$code]['before'];
					if (isset($meta[$code]['after']) && is_string($meta[$code]['after']))
						$button['after'] = $meta[$code]['after'];
				}
				$out[] = $button;
			}
		}
	}

	// Drop leading, trailing and doubled separators.
	$clean = array();
	foreach ($out as $item)
	{
		if ($item === null && (empty($clean) || end($clean) === null))
			continue;
		$clean[] = $item;
	}
	if (!empty($clean) && end($clean) === null)
		array_pop($clean);

	return $clean;
}

/**
 * Resolve a bbc_tags 'image' value to a URL.
 *
 * @param string $image
 * @return string
 */
function skc_button_image($image)
{
	global $settings;

	$image = (string) $image;
	if (preg_match('~^(?:https?:)?//|^/~i', $image))
		return $image;

	return $settings['default_images_url'] . '/bbc/' . $image . (strpos($image, '.') === false ? '.png' : '');
}

/**
 * Build the page-level configuration for skull-composer.js.
 *
 * @param string $scope
 * @param string $toolbar
 * @param string $colors
 * @return array
 */
function skc_build_config($scope, $toolbar, $colors)
{
	global $context, $modSettings, $scripturl, $user_info, $board, $topic, $smcFunc;

	$action = skc_action();
	$is_display = $action === '' && !empty($topic);
	$classic = skc_user_classic();
	$preview = (string) skc_opt('skc_preview');

	$config = array(
		'v' => SKC_VERSION,
		'scope' => $scope,
		'takeover' => !$classic,
		'classicPref' => $classic,
		'allowClassic' => !empty(skc_opt('skc_allow_classic')),
		'isGuest' => !empty($user_info['is_guest']),
		'url' => $scripturl . '?action=skcomposer',
		'sessVar' => $context['session_var'],
		'sessId' => $context['session_id'],
		'board' => (int) $board,
		'topic' => (int) $topic,
		'msg' => $action === 'post' && isset($_REQUEST['msg']) ? (int) $_REQUEST['msg'] : 0,
		'isDisplay' => $is_display,
		'lastMsg' => 0,
		'maxLength' => empty($modSettings['max_messageLength']) ? 0 : (int) $modSettings['max_messageLength'],
		'bbc' => !empty($modSettings['enableBBC']),
		'preview' => in_array($preview, array('side', 'tab', 'off'), true) ? $preview : 'tab',
		'previewButton' => skc_opt('skc_preview_button') === 'toolbar' ? 'toolbar' : 'buttons',
		'modernLayout' => !empty(skc_opt('skc_modern_layout')),
		'smileyRow' => !empty(skc_opt('skc_smiley_row')) && !empty(skc_opt('skc_emoji')),
		'markdown' => !empty(skc_opt('skc_markdown')) && !empty($modSettings['enableBBC']),
		'slash' => !empty(skc_opt('skc_slash')),
		'emoji' => !empty(skc_opt('skc_emoji')),
		'mentions' => $scope === 'topics' && !empty(skc_opt('skc_mentions')) && !empty($modSettings['enable_mentions']) && allowedTo('mention'),
		'pasteUpload' => $scope === 'topics' && !empty(skc_opt('skc_paste_upload')) && !empty($modSettings['attachmentEnable']),
		'tpUpload' => $scope === 'tp' && !empty(skc_opt('skc_paste_upload')) ? skc_tp_upload_url() : '',
		'item' => skc_draft_item($scope),
		'autosave' => !empty(skc_opt('skc_autosave')),
		'autosaveDays' => max(1, (int) skc_opt('skc_autosave_days')),
		'dock' => $is_display && !empty(skc_opt('skc_dock')),
		'selQuote' => $is_display && !empty(skc_opt('skc_selquote')),
		'multiQuote' => $scope === 'topics' && !empty($topic) && !empty(skc_opt('skc_multiquote')),
		'newReplies' => $scope === 'topics' && !empty($topic) && !empty(skc_opt('skc_newreplies')),
		'newRepliesInterval' => max(15, (int) skc_opt('skc_newreplies_interval')),
		'quickEdit' => $is_display && !$classic && !empty(skc_opt('skc_scope_quickedit')),
		'buttons' => skc_toolbar($toolbar),
		'colors' => array_values(array_filter(array_map('trim', explode(',', $colors)))),
		'smileys' => !empty(skc_opt('skc_emoji')) ? skc_smileys() : array(),
		'tags' => skc_available_tags(),
		'commands' => array(),
		'mentionExtras' => array(),
		'pollUrl' => '',
		'fullReplyUrl' => $is_display ? $scripturl . '?action=post;topic=' . (int) $topic . '.0' : '',
	);

	if (!empty($topic))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_last_msg
			FROM {db_prefix}topics
			WHERE id_topic = {int:topic}
			LIMIT 1',
			array('topic' => (int) $topic)
		);
		list ($last) = $smcFunc['db_fetch_row']($request) ?: array(0);
		$smcFunc['db_free_result']($request);
		$config['lastMsg'] = (int) $last;
	}

	if ($scope === 'topics' && $action === 'post' && empty($topic) && !empty($board) && !isset($_REQUEST['poll']) && allowedTo('poll_post'))
		$config['pollUrl'] = $scripturl . '?action=post;board=' . (int) $board . '.0;poll';

	// Let other mods add slash commands, @mention extras or change anything else.
	call_integration_hook('integrate_skc_commands', array(&$config['commands']));
	call_integration_hook('integrate_skc_mentions', array(&$config['mentionExtras']));
	call_integration_hook('integrate_skc_config', array(&$config));

	return $config;
}

/**
 * The smileys SMF loaded for the editor, flattened for the picker.
 *
 * @return array
 */
function skc_smileys()
{
	global $context, $modSettings, $user_info;

	$out = array();
	if (empty($context['smileys']) || !is_array($context['smileys']) || empty($modSettings['smileys_url']))
		return $out;

	$set = !empty($user_info['smiley_set']) ? $user_info['smiley_set'] : (!empty($modSettings['smiley_sets_default']) ? $modSettings['smiley_sets_default'] : 'fugue');
	$base = $modSettings['smileys_url'] . '/' . $set . '/';

	foreach (array('postform', 'popup') as $section)
	{
		if (empty($context['smileys'][$section]))
			continue;
		foreach ($context['smileys'][$section] as $row)
		{
			if (empty($row['smileys']))
				continue;
			foreach ($row['smileys'] as $smiley)
				$out[] = array(
					'c' => un_htmlspecialchars($smiley['code']),
					'u' => $base . $smiley['filename'],
					'd' => un_htmlspecialchars(isset($smiley['description']) ? $smiley['description'] : ''),
					'p' => $section === 'postform' ? 1 : 0,
				);
		}
	}

	return $out;
}

/**
 * Names of BBCode tags that are installed and enabled.
 *
 * @return array
 */
function skc_available_tags()
{
	global $modSettings;

	if (empty($modSettings['enableBBC']))
		return array();

	$tags = array();
	$codes = parse_bbc(false);
	if (is_array($codes))
		foreach ($codes as $code)
			if (!empty($code['tag']))
				$tags[$code['tag']] = true;

	if (!empty($modSettings['disabledBBC']))
		foreach (explode(',', strtolower($modSettings['disabledBBC'])) as $disabled)
			unset($tags[trim($disabled)]);

	return array_keys($tags);
}

/**
 * Language strings for the browser (every $txt key starting with skc_js_).
 *
 * @return array
 */
function skc_js_txt()
{
	global $txt;

	$out = array();
	foreach ($txt as $key => $value)
		if (strpos($key, 'skc_js_') === 0)
			$out[substr($key, 7)] = $value;

	return $out;
}

/**
 * Hook: integrate_actions
 *
 * @param array $actionArray
 */
function skc_actions(&$actionArray)
{
	$actionArray['skcomposer'] = array('SkullComposer.php', 'skc_main');
}

/**
 * action=skcomposer dispatcher.
 */
function skc_main()
{
	global $sourcedir;

	loadLanguage('SkullComposer');

	$subactions = array(
		'preview' => array('SkullComposer-Ajax.php', 'skc_ajax_preview'),
		'quote' => array('SkullComposer-Ajax.php', 'skc_ajax_quote'),
		'newreplies' => array('SkullComposer-Ajax.php', 'skc_ajax_newreplies'),
		'members' => array('SkullComposer-Ajax.php', 'skc_ajax_members'),
		'prefer' => array('SkullComposer-Ajax.php', 'skc_ajax_prefer'),
		'history' => array('SkullComposer-History.php', 'skc_history_page'),
		'restore' => array('SkullComposer-History.php', 'skc_history_restore'),
	);

	$sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) ? $_REQUEST['sa'] : '';
	if (!isset($subactions[$sa]))
		fatal_lang_error('no_access', false);

	require_once($sourcedir . '/' . $subactions[$sa][0]);
	call_user_func($subactions[$sa][1]);
}

/**
 * Hook: integrate_admin_areas
 *
 * @param array $admin_areas
 */
function skc_admin_areas(&$admin_areas)
{
	global $txt;

	loadLanguage('SkullComposer');

	$admin_areas['config']['areas']['skcomposer'] = array(
		'label' => $txt['skc_admin_title'],
		'file' => 'SkullComposer-Admin.php',
		'function' => 'skc_admin',
		'icon' => 'posts',
		'permission' => array('admin_forum'),
		'subsections' => array(
			'general' => array($txt['skc_admin_rollout']),
			'features' => array($txt['skc_admin_features']),
			'history' => array($txt['skc_admin_history']),
		),
	);
}

/**
 * Hook: integrate_modify_post
 *
 * Saves the version being replaced before SMF writes the edit.
 *
 * @param array $messages_columns
 * @param array $update_parameters
 * @param array $msgOptions
 * @param array $topicOptions
 * @param array $posterOptions
 * @param array $messageInts
 */
function skc_modify_post(&$messages_columns, &$update_parameters, &$msgOptions, &$topicOptions, &$posterOptions, &$messageInts = array())
{
	global $smcFunc, $user_info;

	if (empty(skc_opt('skc_history')) || empty($msgOptions['id']) || !isset($msgOptions['body']))
		return;

	$request = $smcFunc['db_query']('', '
		SELECT id_topic, id_board, subject, body
		FROM {db_prefix}messages
		WHERE id_msg = {int:id_msg}
		LIMIT 1',
		array('id_msg' => (int) $msgOptions['id'])
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (empty($row))
		return;

	$new_subject = isset($msgOptions['subject']) ? $msgOptions['subject'] : $row['subject'];
	if ($row['body'] === $msgOptions['body'] && $row['subject'] === $new_subject)
		return;

	$editor_name = !empty($msgOptions['modify_name']) ? $msgOptions['modify_name'] : (isset($user_info['name']) ? $user_info['name'] : '');

	$smcFunc['db_insert']('insert',
		'{db_prefix}skc_history',
		array(
			'id_msg' => 'int', 'id_topic' => 'int', 'id_board' => 'int', 'id_editor' => 'int',
			'editor_name' => 'string-80', 'rev_time' => 'int', 'subject' => 'string-255', 'body' => 'string',
		),
		array(
			(int) $msgOptions['id'], (int) $row['id_topic'], (int) $row['id_board'], (int) $user_info['id'],
			$smcFunc['substr']($editor_name, 0, 80), time(), $row['subject'], $row['body'],
		),
		array('id_rev')
	);

	skc_history_trim((int) $msgOptions['id']);
}

/**
 * Keep at most skc_history_max revisions per message; now and then drop old ones.
 *
 * @param int $id_msg
 * @return int Rows deleted.
 */
function skc_history_trim($id_msg)
{
	global $smcFunc;

	$deleted = 0;
	$max = (int) skc_opt('skc_history_max');

	if ($max > 0)
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_rev
			FROM {db_prefix}skc_history
			WHERE id_msg = {int:id_msg}
			ORDER BY id_rev DESC
			LIMIT ' . $max . ', 1000',
			array('id_msg' => (int) $id_msg)
		);
		$old = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$old[] = (int) $row['id_rev'];
		$smcFunc['db_free_result']($request);

		if (!empty($old))
		{
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}skc_history
				WHERE id_rev IN ({array_int:old})',
				array('old' => $old)
			);
			$deleted += count($old);
		}
	}

	$days = (int) skc_opt('skc_history_days');
	if ($days > 0 && mt_rand(1, 50) === 1)
	{
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}skc_history
			WHERE rev_time < {int:cutoff}',
			array('cutoff' => time() - $days * 86400)
		);
		$deleted += (int) $smcFunc['db_affected_rows']();
	}

	return $deleted;
}

/**
 * Hook: integrate_remove_message
 * History of permanently deleted posts goes with them (recycled posts keep it).
 *
 * @param int $message
 * @param array $row
 * @param bool $recycle
 */
function skc_remove_message($message, $row = array(), $recycle = false)
{
	global $smcFunc;

	if ($recycle)
		return;

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}skc_history
		WHERE id_msg = {int:id_msg}',
		array('id_msg' => (int) $message)
	);
}

/**
 * Can the current user see the edit history of a post?
 *
 * @param int $id_member Author of the post.
 * @param int|null $id_board Board, or null for the current one.
 * @return bool
 */
function skc_can_view_history($id_member, $id_board = null)
{
	global $user_info;

	if (empty(skc_opt('skc_history')))
		return false;

	$is_mod = $id_board === null ? (allowedTo('moderate_board') || allowedTo('modify_any')) : (allowedTo('moderate_board', $id_board) || allowedTo('modify_any', $id_board));
	if ($is_mod)
		return true;

	$mode = (string) skc_opt('skc_history_view');
	if ($mode === 'all')
		return true;
	if ($mode === 'authors')
		return empty($user_info['is_guest']) && (int) $id_member === (int) $user_info['id'];

	return false;
}

/**
 * Hook: integrate_prepare_display_context
 * Adds "Edit history" to the quick buttons of edited posts.
 *
 * @param array $output
 * @param array $message
 * @param int $counter
 */
function skc_display_context(&$output, &$message, $counter = 0)
{
	global $txt, $scripturl;
	static $loaded = false;

	if (empty(skc_opt('skc_history')) || empty($output['modified']['name']) || !isset($output['quickbuttons']) || !is_array($output['quickbuttons']))
		return;

	$author = isset($output['member']['id']) ? (int) $output['member']['id'] : 0;
	if (!skc_can_view_history($author))
		return;

	if (!$loaded)
	{
		loadLanguage('SkullComposer');
		$loaded = true;
	}

	$button = array(
		'label' => $txt['skc_history_btn'],
		'href' => $scripturl . '?action=skcomposer;sa=history;msg=' . (int) $output['id'],
		'icon' => 'history',
		'show' => true,
	);

	if (isset($output['quickbuttons']['more']) && is_array($output['quickbuttons']['more']))
		$output['quickbuttons']['more']['skc_history'] = $button;
	else
		$output['quickbuttons']['skc_history'] = $button;
}

/**
 * Hook: integrate_credits
 */
function skc_credits()
{
	global $context, $txt;

	loadLanguage('SkullComposer');
	$context['credits_modifications'][] = sprintf($txt['skc_credits'], SKC_VERSION);
}

/**
 * Send a JSON response and stop.
 *
 * @param array $data
 * @param int $status
 */
function skc_json($data, $status = 200)
{
	global $smcFunc;

	if ($status !== 200 && !headers_sent())
		http_response_code($status);

	$json = $smcFunc['json_encode']($data);

	if (function_exists('smf_serverResponse'))
		smf_serverResponse($json, 'Content-Type: application/json; charset=UTF-8');

	while (ob_get_level() > 0)
		@ob_end_clean();
	if (!headers_sent())
	{
		header('Content-Type: application/json; charset=UTF-8');
		header('X-Content-Type-Options: nosniff');
		header('Cache-Control: no-store');
	}
	echo $json;
	obExit(false);
}
