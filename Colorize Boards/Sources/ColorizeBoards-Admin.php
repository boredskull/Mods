<?php

/**
 * Colorize Boards for SMF 2.1
 *
 * The edit forms, saving, and building the stylesheet. Only loaded when one of
 * those is needed. Lets admins give board names, board descriptions, category
 * names and category descriptions their own colour (plus optional bold /
 * italic).
 * Everything is done through integration hooks - no core files are edited.
 *
 * Storage: one JSON blob in $modSettings['colorize_boards_data']
 *   {"b": {"<id_board>": {"n": "#ff0000", "d": "#00aa00", "b": 1, "i": 0}},
 *    "c": {"<id_cat>":   {"n": "#0000ff", "d": "",        "b": 0, "i": 1}}}
 *
 * @package Colorize Boards
 * @version 1.2.1
 * @license ISC - Bryan "BoredSkull" Deakin
 */

if (!defined('SMF'))
	die('No direct access...');

/* ------------------------------------------------------------------------
 * Data helpers
 * --------------------------------------------------------------------- */

/**
 * Returns (and optionally replaces) the stored colour data for this request.
 *
 * @param array|null $new If given, replaces the cached copy.
 * @return array
 */
function colorize_boards_data($new = null)
{
	global $modSettings;
	static $data = null;

	if ($new !== null)
		$data = $new;

	if ($data === null)
	{
		$data = !empty($modSettings['colorize_boards_data']) ? json_decode($modSettings['colorize_boards_data'], true) : array();

		if (!is_array($data))
			$data = array();
	}

	// Settings are held in a JSON blob. Validate them again when reading so
	// damaged or imported settings cannot produce arbitrary inline CSS.
	foreach (array('b', 'c') as $type)
	{
		if (!isset($data[$type]) || !is_array($data[$type]))
			$data[$type] = array();

		foreach ($data[$type] as $id => $settings)
		{
			if (!ctype_digit((string) $id) || (int) $id <= 0 || !is_array($settings))
			{
				unset($data[$type][$id]);
				continue;
			}

			$data[$type][$id] = array_merge(array(
				'n' => colorize_boards_clean_color(isset($settings['n']) ? $settings['n'] : ''),
				'd' => colorize_boards_clean_color(isset($settings['d']) ? $settings['d'] : ''),
				'b' => !empty($settings['b']) ? 1 : 0,
				'i' => !empty($settings['i']) ? 1 : 0,
			), cb110_extras($settings), array('themes' => cb110_themes($settings)));
		}
	}

	return $data;
}

/**
 * Saves the settings for one board ('b') or category ('c').
 * Blank entries are removed so the blob stays small.
 *
 * @param string $type 'b' or 'c'
 * @param int $id
 * @param array|null $settings null to delete
 */
function colorize_boards_store($type, $id, $settings = null)
{
	$data = colorize_boards_data();
	$id = (int) $id;

	if ($settings === null || cb110_empty($settings))
		unset($data[$type][$id]);
	else
		$data[$type][$id] = $settings;

	colorize_boards_save($data);
}

/**
 * Saves everything. The stylesheet is made the next time a page needs it.
 */
function colorize_boards_save($data)
{
	colorize_boards_data($data);
	updateSettings(array('colorize_boards_data' => empty($data['b']) && empty($data['c']) ? '' : json_encode($data)));
}

/**
 * Only allow safe colour values: #rgb, #rrggbb, or a plain CSS colour name.
 *
 * @param mixed $value
 * @return string Clean colour or '' if invalid/blank.
 */
function colorize_boards_clean_color($value)
{
	// A malformed POST may contain an array, which must not be converted
	// into the literal CSS colour name "array".
	if (!is_string($value) && !is_numeric($value))
		return '';

	$value = strtolower(trim((string) $value));

	if ($value === '')
		return '';

	if (preg_match('~^#?([0-9a-f]{3}|[0-9a-f]{6})$~', $value, $m))
		return '#' . $m[1];

	if (preg_match('~^[a-z]{3,20}$~', $value))
		return $value;

	return '';
}

/**
 * Reads the posted form fields for a board/category.
 *
 * @return array
 */
function colorize_boards_from_post($type = 'b', $id = 0)
{
	$base = array(
		'n' => colorize_boards_clean_color(isset($_POST['colorize_name_color']) ? $_POST['colorize_name_color'] : ''),
		'd' => colorize_boards_clean_color(isset($_POST['colorize_desc_color']) ? $_POST['colorize_desc_color'] : ''),
		'b' => !empty($_POST['colorize_bold']) ? 1 : 0,
		'i' => !empty($_POST['colorize_italic']) ? 1 : 0,
	);
	$data = colorize_boards_data();
	$old = isset($data[$type][(int) $id]) ? $data[$type][(int) $id] : array();

	return cb110_post($base, $old);
}

/* ------------------------------------------------------------------------
 * The stylesheet
 * --------------------------------------------------------------------- */

/**
 * Builds the CSS declarations for a name.
 */
function colorize_boards_name_css($s)
{
	$css = '';

	if (!empty($s['n']))
		$css .= 'color:' . $s['n'] . '!important;';
	if (!empty($s['b']))
		$css .= 'font-weight:bold!important;';
	if (!empty($s['i']))
		$css .= 'font-style:italic!important;';

	return $css;
}

/**
 * Builds the stylesheet for the current theme.
 *
 * Board links are matched by their URL, so the colours show up everywhere SMF
 * links to a board: board index, child boards, linktree, Recent Posts, Stats,
 * Unread, search results, etc. Boards that share a style share a rule.
 *
 * @return string
 */
function colorize_boards_css()
{
	$data = colorize_boards_data();
	$names = $descs = $cat_names = $cat_descs = $boxes = $inherit = $board_boxes = array();

	foreach ($data['b'] as $id => $s)
	{
		$s = cb110_effective($s);

		// Ends-with match so board=1.0 never hits board=11.0 or the
		// unread/markread/sort links; .nav_page excludes pagination. The
		// linktree wraps names in a span. The second one is for queryless
		// URLs.
		$selectors = array();
		foreach (array('?board=' . $id . '.0', '/board,' . $id . '.0.html') as $url)
		{
			$selectors[] = 'a[href$="' . $url . '"]:not(.nav_page)';
			$selectors[] = 'a[href$="' . $url . '"]:not(.nav_page) span';
		}
		$selectors[] = '.colorize_name_' . $id;

		$names[colorize_boards_name_css($s)][] = implode(',', $selectors);
		$descs[$s['d'] === '' ? '' : 'color:' . $s['d'] . '!important;'][] = '#board_' . $id . ' .board_description,.colorize_desc_' . $id;
		$board_boxes[cb110_box_css($s)][] = '#board_' . $id;
	}

	foreach ($data['c'] as $id => $s)
	{
		$s = cb110_effective($s);

		$cat_names[colorize_boards_name_css($s)][] = '#category_' . $id . ' .catbg,#category_' . $id . ' .catbg a,a[href$="#c' . $id . '"],a[href$="#c' . $id . '"] span';
		$cat_descs[$s['d'] === '' ? '' : 'color:' . $s['d'] . '!important;'][] = '#category_' . $id . ' .desc';

		// SMF puts the ID on the heading bar itself; some themes put it around
		// the bar.
		$boxes[cb110_box_css($s)][] = '#category_' . $id . '.cat_bar,#category_' . $id . ' .cat_bar';

		// Written so that it counts for less than a board's own style.
		if (!empty($s['inherit']))
			$inherit[cb110_box_css($s)][] = '[id="category_' . $id . '_boards"] [id^="board_"]:not(.children)';
	}

	$css = '';
	foreach (array($names, $descs, $cat_names, $cat_descs, $boxes, $inherit, $board_boxes) as $rules)
		foreach ($rules as $declarations => $selectors)
			if ($declarations !== '')
				$css .= implode(',', $selectors) . '{' . $declarations . "}\n";

	return $css;
}

/**
 * Background and accent border. This is 'background' because themes, the
 * default one included, often have a gradient there that would cover up a
 * plain background-color.
 */
function cb110_box_css($s)
{
	return (empty($s['bg']) ? '' : 'background:' . $s['bg'] . '!important;')
		. (empty($s['edge']) ? '' : 'border-inline-start:4px solid ' . $s['edge'] . '!important;');
}

/**
 * Saves a stylesheet, and clears out ones that are no longer used.
 *
 * @return bool Did it work?
 */
function colorize_boards_write($file, $css)
{
	global $settings;

	$dir = $settings['default_theme_dir'] . '/css/';
	if (!is_writable($dir))
		return false;

	// Written under another name first, so nobody can be sent half a file.
	$temp = $dir . $file . '.' . mt_rand() . '.tmp';
	if (file_put_contents($temp, $css) !== strlen($css) || !rename($temp, $dir . $file))
	{
		if (file_exists($temp))
			unlink($temp);

		return false;
	}
	chmod($dir . $file, 0644);

	// Keep recent ones for a day, for pages that are already open.
	$current = substr($file, strrpos($file, '_'));
	foreach ((array) glob($dir . 'colorize_boards_*') as $old)
		if (substr($old, -strlen($current)) !== $current && is_file($old) && is_writable($old) && filemtime($old) < time() - 86400)
			unlink($old);

	return true;
}

/* ------------------------------------------------------------------------
 * Admin: edit board / edit category forms
 * --------------------------------------------------------------------- */

/**
 * HTML for a text box + colour picker pair.
 */
function colorize_boards_color_input($name, $value)
{
	global $txt;

	$value = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

	// The picker needs a 6-digit hex value; expand #rgb, default to black.
	$picker = '#000000';
	if (preg_match('~^#([0-9a-f])([0-9a-f])([0-9a-f])$~', $value, $m))
		$picker = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
	elseif (preg_match('~^#[0-9a-f]{6}$~', $value))
		$picker = $value;

	// colorize_boards.js keeps the two in step.
	return '
		<input type="text" name="' . $name . '" id="' . $name . '" value="' . $value . '" size="10" maxlength="20" placeholder="#rrggbb" class="colorize_text">
		<input type="color" id="' . $name . '_picker" value="' . $picker . '" data-field="' . $name . '" class="colorize_picker" title="' . $txt['colorize_boards_pick'] . '">
		<a href="#" data-field="' . $name . '" class="colorize_clear smalltext">' . $txt['colorize_boards_clear'] . '</a>';
}

/**
 * Bold / italic checkboxes.
 */
function colorize_boards_style_input($s)
{
	global $txt;

	return '
		<label><input type="checkbox" name="colorize_bold" value="1"' . (!empty($s['b']) ? ' checked' : '') . '> ' . $txt['colorize_boards_bold'] . '</label>
		<label><input type="checkbox" name="colorize_italic" value="1"' . (!empty($s['i']) ? ' checked' : '') . '> ' . $txt['colorize_boards_italic'] . '</label>';
}

/**
 * Builds the form fields for one board or category.
 */
function colorize_boards_fields($type, $id, $name_label, $desc_label)
{
	global $txt;

	loadLanguage('ColorizeBoards');

	$data = colorize_boards_data();
	$s = isset($data[$type][(int) $id]) ? $data[$type][(int) $id] : array();
	$s += array('n' => '', 'd' => '', 'b' => 0, 'i' => 0);

	$hint = '<br><span class="smalltext">' . $txt['colorize_boards_color_hint'] . '</span>';

	return array(
		'colorize_name' => array(
			'dt' => '<strong>' . $name_label . '</strong>' . $hint,
			'dd' => colorize_boards_color_input('colorize_name_color', $s['n']),
		),
		'colorize_style' => array(
			'dt' => '<strong>' . $txt['colorize_boards_style'] . '</strong>',
			'dd' => colorize_boards_style_input($s),
		),
		'colorize_desc' => array(
			'dt' => '<strong>' . $desc_label . '</strong>' . $hint,
			'dd' => colorize_boards_color_input('colorize_desc_color', $s['d']),
		),
		'cb110_appearance' => array('dt' => '<strong>' . $txt['cb110_appearance'] . '</strong>', 'dd' => cb110_fields($s, $type)),
	);
}

/**
 * Hook: integrate_edit_board
 */
function colorize_boards_edit_board()
{
	global $context, $txt;

	loadLanguage('ColorizeBoards');

	if (!isset($context['custom_board_settings']) || !is_array($context['custom_board_settings']))
		$context['custom_board_settings'] = array();

	$context['custom_board_settings'] += colorize_boards_fields('b', $context['board']['id'], $txt['colorize_boards_board_name'], $txt['colorize_boards_board_desc']);
}

/**
 * Hook: integrate_edit_category
 */
function colorize_boards_edit_category()
{
	global $context, $txt;

	loadLanguage('ColorizeBoards');

	if (!isset($context['custom_category_settings']) || !is_array($context['custom_category_settings']))
		$context['custom_category_settings'] = array();

	$id = isset($context['category']['id']) ? $context['category']['id'] : 0;

	$context['custom_category_settings'] += colorize_boards_fields('c', $id, $txt['colorize_boards_cat_name'], $txt['colorize_boards_cat_desc']);
}

/**
 * Hook: integrate_credits
 */
function colorize_credits()
{
	global $context, $txt;

	loadLanguage('ColorizeBoards');

	$context['credits_modifications'][] = sprintf($txt['colorize_credits'], '1.2.1');
}

/* ------------------------------------------------------------------------
 * Admin: saving
 * --------------------------------------------------------------------- */

/**
 * Hook: integrate_modify_board
 * Runs for both new boards (createBoard() calls modifyBoard()) and edits.
 * Only acts on a genuine submit of the edit-board form (session + token are
 * already verified by EditBoard2() before we get here).
 */
function colorize_boards_modify_board($id, $boardOptions, &$boardUpdates, &$boardUpdateParameters)
{
	static $done = false;

	if ($done || !isset($_POST['colorize_name_color'], $_REQUEST['action'], $_REQUEST['sa']) || $_REQUEST['action'] !== 'admin' || $_REQUEST['sa'] !== 'board2')
		return;

	// Editing: make sure it's the board that was submitted.
	if ((int) $id <= 0 || (!isset($_POST['add']) && (!isset($_POST['boardid']) || (int) $id !== (int) $_POST['boardid'])))
		return;

	$done = true;
	$new = colorize_boards_from_post('b', $id);
	colorize_boards_store('b', $id, $new);
	cb110_bulk($id, $new);
}

/**
 * Hook: integrate_modify_category
 * createCategory() also calls modifyCategory(), so new categories are covered.
 */
function colorize_boards_modify_category($cat_id, &$catUpdates, &$catParameters)
{
	static $done = false;

	if ($done || !isset($_POST['colorize_name_color'], $_REQUEST['action'], $_REQUEST['sa']) || $_REQUEST['action'] !== 'admin' || $_REQUEST['sa'] !== 'cat2')
		return;

	if ((int) $cat_id <= 0 || (!isset($_POST['add']) && (!isset($_POST['cat']) || (int) $cat_id !== (int) $_POST['cat'])))
		return;

	$done = true;
	colorize_boards_store('c', $cat_id, colorize_boards_from_post('c', $cat_id));
}

/**
 * Hook: integrate_delete_board - tidy up.
 */
function colorize_boards_delete_board($boards_to_remove, &$moveChildrenTo)
{
	global $boards;

	$data = colorize_boards_data();
	$changed = false;

	// SMF invokes this hook BEFORE recursively expanding deleted boards.
	// Include every descendant only when SMF is deleting children, not
	// when it is moving them into another board.
	if ($moveChildrenTo === null)
	{
		$children_to_remove = array();
		foreach ((array) $boards_to_remove as $id)
			if (isset($boards[(int) $id]['tree']))
				recursiveBoards($children_to_remove, $boards[(int) $id]['tree']);

		$boards_to_remove = array_unique(array_merge((array) $boards_to_remove, $children_to_remove));
	}

	foreach ((array) $boards_to_remove as $id)
		if (isset($data['b'][(int) $id]))
		{
			unset($data['b'][(int) $id]);
			$changed = true;
		}

	if ($changed)
	{
		colorize_boards_save($data);
	}
}

/**
 * Hook: integrate_delete_category - tidy up.
 */
function colorize_boards_delete_category($categories, &$moveBoardsTo)
{
	// SMF rejects moving boards into a category that is itself being
	// deleted. Do not remove saved colours for that rejected operation.
	if ($moveBoardsTo !== null && in_array((int) $moveBoardsTo, array_map('intval', (array) $categories), true))
		return;

	$data = colorize_boards_data();
	$changed = false;

	foreach ((array) $categories as $id)
		if (isset($data['c'][(int) $id]))
		{
			unset($data['c'][(int) $id]);
			$changed = true;
		}

	if ($changed)
	{
		colorize_boards_save($data);
	}
}

/**
 * Hook: integrate_modify_board_settings
 * Adds an on/off switch to Admin > Boards > Settings.
 */
function colorize_boards_board_settings(&$config_vars)
{
	loadLanguage('ColorizeBoards');

	$config_vars[] = '';
	$config_vars[] = array('check', 'colorize_boards_enable');
}

/* ------------------------------------------------------------------------
 * Backgrounds, accent borders, presets and theme overrides
 * --------------------------------------------------------------------- */

/**
 * Only allow hexadecimal colours, always returned with 6 digits.
 *
 * @param mixed $value
 * @return string Clean colour or '' if invalid/blank.
 */
function cb110_hex($value)
{
	if (!is_string($value))
		return '';

	$value = strtolower(trim($value));

	if (preg_match('/^#([0-9a-f]{3})$/', $value, $m))
		return '#' . str_repeat($m[1][0], 2) . str_repeat($m[1][1], 2) . str_repeat($m[1][2], 2);

	return preg_match('/^#[0-9a-f]{6}$/', $value) ? $value : '';
}

/**
 * The background, accent border and category options out of some settings.
 *
 * @return array
 */
function cb110_extras($s)
{
	if (!is_array($s))
		$s = array();

	return array(
		'bg' => cb110_hex(isset($s['bg']) ? $s['bg'] : ''),
		'edge' => cb110_hex(isset($s['edge']) ? $s['edge'] : ''),
		'inherit' => !empty($s['inherit']) ? 1 : 0,
	);
}

/**
 * The settings that are just for one theme, as theme ID => settings.
 *
 * @return array
 */
function cb110_themes($s)
{
	$themes = array();

	if (empty($s['themes']) || !is_array($s['themes']))
		return $themes;

	foreach ($s['themes'] as $id => $theme)
	{
		if (!ctype_digit((string) $id) || (int) $id < 1 || (int) $id > 100000 || !is_array($theme))
			continue;

		$themes[(int) $id] = array_merge(array(
			'n' => colorize_boards_clean_color(isset($theme['n']) ? $theme['n'] : ''),
			'd' => colorize_boards_clean_color(isset($theme['d']) ? $theme['d'] : ''),
			'b' => !empty($theme['b']) ? 1 : 0,
			'i' => !empty($theme['i']) ? 1 : 0,
		), cb110_extras($theme));
	}

	return $themes;
}

/**
 * Is there nothing in these settings worth saving?
 *
 * @return bool
 */
function cb110_empty($s)
{
	foreach (array('n', 'd', 'b', 'i', 'bg', 'edge', 'inherit') as $key)
		if (!empty($s[$key]))
			return false;

	return empty($s['themes']);
}

/**
 * The settings to use in the current theme.
 *
 * @return array
 */
function cb110_effective($s)
{
	global $settings;

	$id = isset($settings['theme_id']) ? (int) $settings['theme_id'] : 0;

	if ($id > 0 && !empty($s['themes'][$id]))
		$s = array_merge($s, $s['themes'][$id]);

	return $s;
}

/**
 * Adds the posted background, accent border and category options.
 *
 * @param array $base The rest of the posted settings
 * @param array $old What is saved now
 * @return array
 */
function cb110_post($base, $old)
{
	$extras = cb110_extras(array(
		'bg' => isset($_POST['cb110_bg']) ? $_POST['cb110_bg'] : '',
		'edge' => isset($_POST['cb110_edge']) ? $_POST['cb110_edge'] : '',
		'inherit' => !empty($_POST['cb110_inherit']) ? 1 : 0,
	));
	$theme = isset($_POST['cb110_theme']) && is_scalar($_POST['cb110_theme']) ? max(0, min(100000, (int) $_POST['cb110_theme'])) : 0;

	// Just for one theme? Then everything else stays as it was.
	if ($theme > 0)
	{
		$value = array_merge($base, $extras);
		$base = $old;

		if (!isset($base['themes']) || !is_array($base['themes']))
			$base['themes'] = array();

		$base['themes'][$theme] = $value;

		return $base;
	}

	$base = array_merge($base, $extras);
	$base['themes'] = !empty($old['themes']) && is_array($old['themes']) ? $old['themes'] : array();

	return $base;
}

/**
 * The form fields for the presets, background, accent border and preview.
 *
 * @param array $s The current settings
 * @param string $type 'b' or 'c'
 * @return string
 */
function cb110_fields($s, $type)
{
	global $txt;

	$bg = htmlspecialchars(isset($s['bg']) ? $s['bg'] : '', ENT_QUOTES, 'UTF-8');
	$edge = htmlspecialchars(isset($s['edge']) ? $s['edge'] : '', ENT_QUOTES, 'UTF-8');

	addJavaScriptVar('colorize_boards_txt', json_encode(array(
		'name' => $txt['cb110_contrast_name'],
		'desc' => $txt['cb110_contrast_desc'],
		'pass' => $txt['cb110_contrast_pass'],
		'fail' => $txt['cb110_contrast_fail'],
		'none' => $txt['cb110_contrast_none'],
	), JSON_HEX_TAG | JSON_HEX_AMP));
	loadJavaScriptFile('colorize_boards.js', array('defer' => true, 'minimize' => false), 'smf_colorize_boards');

	// The colours themselves are in colorize_boards.js.
	$presets = '';
	foreach (array('ocean', 'forest', 'sunset', 'midnight', 'pastel') as $preset)
		$presets .= '
				<option value="' . $preset . '">' . $txt['cb110_preset_' . $preset] . '</option>';

	$html = '
		<div class="cb110_ui">
			<label>' . $txt['cb110_preset'] . ' <select id="cb110_preset">
				<option value="">' . $txt['cb110_custom'] . '</option>' . $presets . '
			</select></label>
			<label>' . $txt['cb110_bg'] . ' <input id="cb110_bg" name="cb110_bg" size="9" maxlength="7" placeholder="#rrggbb" value="' . $bg . '"></label>
			<label>' . $txt['cb110_edge'] . ' <input id="cb110_edge" name="cb110_edge" size="9" maxlength="7" placeholder="#rrggbb" value="' . $edge . '"></label>';

	if ($type === 'c')
		$html .= '
			<label><input type="checkbox" name="cb110_inherit" value="1"' . (!empty($s['inherit']) ? ' checked' : '') . '> ' . $txt['cb110_inherit'] . '</label>';

	$html .= '
			<label>' . $txt['cb110_theme'] . ' <input type="number" name="cb110_theme" min="0" max="100000" value="0" style="width:6em"></label>';

	if ($type === 'b')
		$html .= '
			<label><input type="checkbox" name="cb110_bulk" value="1"> ' . $txt['cb110_bulk'] . '</label>';

	$html .= '
			<button type="button" id="cb110_reset">' . $txt['cb110_reset'] . '</button>
			<div id="cb110_preview" style="margin:12px 0;padding:12px;border:1px solid #888">
				<strong id="cb110_name">' . $txt['cb110_example'] . '</strong>
				<p id="cb110_desc">' . $txt['cb110_example_desc'] . '</p>
			</div>
			<p id="cb110_contrast" role="status" aria-live="polite"></p>
		</div>';

	return $html;
}

/**
 * Copies a board's settings to every other board in its category.
 *
 * @param int $id The board to copy from
 * @param array $s Its settings
 */
function cb110_bulk($id, $s)
{
	global $smcFunc;

	$id = (int) $id;

	if (empty($_POST['cb110_bulk']) || $id <= 0)
		return;

	$request = $smcFunc['db_query']('', '
		SELECT id_cat
		FROM {db_prefix}boards
		WHERE id_board = {int:board}',
		array(
			'board' => $id,
		)
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (empty($row))
		return;

	$data = colorize_boards_data();

	$request = $smcFunc['db_query']('', '
		SELECT id_board
		FROM {db_prefix}boards
		WHERE id_cat = {int:category}
			AND id_board != {int:board}',
		array(
			'category' => (int) $row['id_cat'],
			'board' => $id,
		)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$data['b'][(int) $row['id_board']] = $s;
	$smcFunc['db_free_result']($request);

	colorize_boards_save($data);
}
