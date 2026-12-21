<?php
/**
 * Header And Footer Pro
 *
 * Hook-only global content blocks for SMF 2.1: <head>, top of page,
 * above/below the content and bottom of page, with per-block targeting.
 *
 * @package HeaderFooterPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

if (!defined('HFPRO_VERSION'))
	define('HFPRO_VERSION', '1.2.0');

/**
 * Lists the positions a block can be placed in, in page order.
 */
function hfpro_positions()
{
	return array('head', 'body_top', 'before_content', 'after_content', 'body_bottom');
}

function hfpro_content_types()
{
	return array('html', 'bbc', 'text', 'css', 'js');
}

function hfpro_box_styles()
{
	// Our name => the theme's own class, so blocks always match the active theme.
	return array(
		'none' => '',
		'plain' => 'roundframe',
		'windowbg' => 'windowbg',
		'info' => 'infobox',
		'notice' => 'noticebox',
		'error' => 'errorbox',
		// Pro designs: built by hfpro.css and driven by the colour options.
		'card' => 'hfpro_v hfpro_v_card',
		'callout' => 'hfpro_v hfpro_v_callout',
		'banner' => 'hfpro_v hfpro_v_banner',
		'outline' => 'hfpro_v hfpro_v_outline',
		'gradient' => 'hfpro_v hfpro_v_gradient',
		'glass' => 'hfpro_v hfpro_v_glass',
		'ribbon' => 'hfpro_v hfpro_v_ribbon',
		'minimal' => 'hfpro_v hfpro_v_minimal',
	);
}

/**
 * Every style option: key => allowed values (array) or a type name.
 * The first value of each list is the default.
 */
function hfpro_style_options()
{
	return array(
		'bg' => 'color',
		'bg2' => 'color',
		'fg' => 'color',
		'accent' => 'color',
		'link' => 'color',
		'grad_dir' => array('right', 'down', 'diagonal', 'radial'),
		'bg_image' => 'url',
		'bg_size' => array('cover', 'contain', 'repeat'),
		'bg_pos' => array('center', 'top', 'bottom', 'left', 'right'),
		'overlay' => array('none', 'light', 'dark'),
		'border_w' => 'int:0:12',
		'border_style' => array('solid', 'dashed', 'dotted', 'double'),
		'radius' => 'int:0:40',
		'padding' => array('m', 'none', 's', 'l', 'xl'),
		'margin' => array('s', 'none', 'm', 'l'),
		'shadow' => array('none', 'soft', 'medium', 'strong', 'glow'),
		'align' => array('left', 'center', 'right'),
		'size' => array('m', 's', 'l', 'xl'),
		'font' => array('inherit', 'sans', 'serif', 'mono', 'rounded'),
		'bold' => 'bool',
		'width' => array('full', 'forum', 'narrow', 'custom'),
		'width_px' => 'int:200:2400',
		'place' => array('center', 'left', 'right'),
		'icon' => array('none', 'info', 'warning', 'megaphone', 'star', 'heart', 'gift', 'calendar', 'bell', 'check', 'bolt', 'wrench', 'chat', 'custom'),
		'icon_text' => 'short',
		'show_title' => 'bool',
		'mode' => array('normal', 'sticky', 'bar_top', 'bar_bottom', 'float_right', 'float_left'),
		'anim' => array('none', 'fade', 'slide', 'pop', 'pulse'),
		'custom_css' => 'css',
	);
}

/**
 * Cleans a style array (from the form, the database or an import).
 */
function hfpro_normalize_style($in)
{
	if (is_string($in))
		$in = json_decode($in, true);
	if (!is_array($in))
		$in = array();

	$out = array();
	foreach (hfpro_style_options() as $key => $rule)
	{
		$v = isset($in[$key]) && !is_array($in[$key]) ? trim((string) $in[$key]) : '';

		if (is_array($rule))
			$out[$key] = in_array($v, $rule, true) ? $v : $rule[0];
		elseif ($rule === 'color')
			$out[$key] = preg_match('~^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$~', $v) ? strtolower($v) : '';
		elseif ($rule === 'bool')
			$out[$key] = !empty($v) && $v !== 'false' ? 1 : 0;
		elseif (strpos($rule, 'int:') === 0)
		{
			list (, $min, $max) = explode(':', $rule);
			$out[$key] = $v === '' ? ($key === 'width_px' ? 960 : 0) : max((int) $min, min((int) $max, (int) $v));
		}
		elseif ($rule === 'url')
			$out[$key] = preg_match('~^(?:https?://|/)[^\s"\'()<>\\\\]+$~i', $v) ? $v : '';
		elseif ($rule === 'short')
			$out[$key] = mb_substr(strip_tags($v), 0, 8);
		elseif ($rule === 'css')
			$out[$key] = mb_substr(str_ireplace('</style', '', isset($in[$key]) && is_string($in[$key]) ? str_replace("\r\n", "\n", $in[$key]) : ''), 0, 20000);
	}

	return $out;
}

/**
 * Inline SVG icons (stroke-based, coloured by the accent colour).
 */
function hfpro_icon_svg($name)
{
	$paths = array(
		'info' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-5M12 8h.01"/>',
		'warning' => '<path d="M12 3 2 21h20L12 3z"/><path d="M12 10v5M12 18h.01"/>',
		'megaphone' => '<path d="M3 10v4l12 5V5L3 10z"/><path d="M18 9a4 4 0 0 1 0 6"/><path d="M6 14v4a2 2 0 0 0 4 0v-2.5"/>',
		'star' => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3l-5.5 2.9 1-6.2L3 9.6l6.2-.9L12 3z"/>',
		'heart' => '<path d="M12 20s-7-4.4-9-9a5 5 0 0 1 9-3 5 5 0 0 1 9 3c-2 4.6-9 9-9 9z"/>',
		'gift' => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v9h14v-9M12 8v13"/><path d="M12 8C10 4 7 3.5 6.5 5.5S9 8 12 8zm0 0c2-4 5-4.5 5.5-2.5S15 8 12 8z"/>',
		'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
		'bell' => '<path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4l2-2z"/><path d="M10 21h4"/>',
		'check' => '<circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/>',
		'bolt' => '<path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"/>',
		'wrench' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.4-.6-.6-2.4 2.6-2.6z"/>',
		'chat' => '<path d="M4 5h16v11H9l-5 4V5z"/>',
	);

	if (!isset($paths[$name]))
		return '';

	return '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>';
}

/**
 * Classes and CSS custom properties for one block's style.
 */
function hfpro_style_attributes($s)
{
	$classes = array();
	$vars = array();

	foreach (array('padding' => 'pad', 'margin' => 'mar', 'shadow' => 'sh', 'align' => 'al', 'size' => 'sz', 'font' => 'ff', 'width' => 'w', 'place' => 'pl', 'mode' => 'mode', 'anim' => 'anim', 'overlay' => 'ov') as $key => $prefix)
		$classes[] = 'hfpro_' . $prefix . '_' . $s[$key];

	if (!empty($s['bold']))
		$classes[] = 'hfpro_bold';

	foreach (array('bg', 'bg2', 'fg', 'accent', 'link') as $c)
		if ($s[$c] !== '')
		{
			$vars[] = '--hfpro-' . $c . ':' . $s[$c];
			$classes[] = 'hfpro_has_' . $c;
		}

	$dirs = array('right' => 'linear-gradient(90deg', 'down' => 'linear-gradient(180deg', 'diagonal' => 'linear-gradient(135deg', 'radial' => 'radial-gradient(circle at top left');
	$vars[] = '--hfpro-grad:' . $dirs[$s['grad_dir']] . ',var(--hfpro-bg,#3471ac),var(--hfpro-bg2,var(--hfpro-accent,#7b4fc4)))';

	if ($s['bg_image'] !== '')
	{
		$classes[] = 'hfpro_has_img';
		$classes[] = 'hfpro_bgs_' . $s['bg_size'];
		$vars[] = '--hfpro-img:url(\'' . htmlspecialchars($s['bg_image'], ENT_QUOTES, 'UTF-8') . '\')';
		$vars[] = '--hfpro-img-pos:' . $s['bg_pos'];
	}

	if ($s['border_w'] > 0)
	{
		$classes[] = 'hfpro_has_border';
		$vars[] = '--hfpro-bw:' . $s['border_w'] . 'px';
		$vars[] = '--hfpro-bs:' . $s['border_style'];
	}

	if ($s['radius'] > 0)
	{
		$classes[] = 'hfpro_has_radius';
		$vars[] = '--hfpro-radius:' . $s['radius'] . 'px';
	}

	if ($s['width'] === 'custom')
		$vars[] = '--hfpro-maxw:' . $s['width_px'] . 'px';

	return array($classes, $vars);
}

function hfpro_devices()
{
	return array('all', 'desktop', 'mobile');
}

/**
 * integrate_load_theme: works out which blocks this visitor sees on this page
 * and wires them in through template layers and the page head.
 */
function hfpro_load_theme()
{
	global $context, $modSettings;
	static $ran = false;

	if ($ran)
		return;
	$ran = true;

	if (empty($modSettings['hfpro_enabled']))
		return;

	if (SMF === 'SSI' || SMF === 'BACKGROUND' || isset($_REQUEST['xml']) || isset($_REQUEST['api']))
		return;

	$action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';

	$skip = array('dlattach', 'jsoption', 'keepalive', 'verificationcode', 'viewsmfile', 'suggest',
		'xmlhttp', 'quotefast', 'printpage', 'helpadmin', '.xml', 'jsmodify', 'uploadAttach', 'loadeditorlocale');
	if (!empty($modSettings['hfpro_skip_actions']))
		$skip = array_merge($skip, hfpro_csv_tokens($modSettings['hfpro_skip_actions']));

	if ($action !== '' && in_array($action, $skip, true))
		return;

	$blocks = hfpro_get_blocks();
	if (empty($blocks))
		return;

	$pages = hfpro_current_pages($action);
	$now = time();
	$render = array();
	$dismiss_keys = array();
	$need_assets = false;

	foreach ($blocks as $block)
	{
		if (!hfpro_block_visible($block, $pages, $now))
			continue;

		$html = hfpro_render_block($block);
		if ($html === '')
			continue;

		$pos = $block['position'];
		if (!isset($render[$pos]))
			$render[$pos] = '';
		$render[$pos] .= $html;

		if ($pos !== 'head' && !in_array($block['content_type'], array('css', 'js'), true))
		{
			$need_assets = true;
			if (!empty($block['dismissible']))
				$dismiss_keys[] = hfpro_dismiss_key($block);
		}
	}

	if (empty($render))
		return;

	if (!isset($context['html_headers']))
		$context['html_headers'] = '';

	if ($need_assets)
	{
		loadLanguage('HeaderFooterPro');
		loadCSSFile('hfpro.css', array('minimize' => true), 'smf_hfpro');
		loadJavaScriptFile('hfpro.js', array('defer' => true, 'minimize' => true), 'smf_hfpro');
	}

	// Hide already-dismissed blocks before first paint, so they never flash.
	if (!empty($dismiss_keys))
	{
		$css = array();
		foreach ($dismiss_keys as $key)
			$css[] = 'html.hfpro-hide-' . $key . ' [data-hfpro-key="' . $key . '"]';

		$context['html_headers'] .= '
	<style>' . implode(',', $css) . '{display:none!important}</style>
	<script>(function(){try{var d=document.documentElement,k=' . json_encode($dismiss_keys) . ';for(var i=0;i<k.length;i++){if(window.localStorage.getItem("hfpro_"+k[i]))d.className+=" hfpro-hide-"+k[i];}}catch(e){}})();</script>';
	}

	if ($need_assets && !empty($modSettings['hfpro_forum_width']) && (int) $modSettings['hfpro_forum_width'] !== 1200)
		$context['html_headers'] .= '
	<style>:root{--hfpro-forum-w:' . max(400, (int) $modSettings['hfpro_forum_width']) . 'px}</style>';

	if (!empty($context['hfpro_block_css']))
		$context['html_headers'] .= '
	<style>' . "\n" . implode("\n", $context['hfpro_block_css']) . "\n" . '</style>';

	if (isset($render['head']))
		$context['html_headers'] .= "\n" . $render['head'];

	// Layers: [html, hfpro_outer, body, hfpro_inner] gives us top/bottom of <body> and above/below the content.
	if (!empty($context['template_layers']) && is_array($context['template_layers']))
	{
		if (isset($render['body_top']) || isset($render['body_bottom']))
		{
			$idx = array_search('html', $context['template_layers'], true);
			if ($idx !== false)
				array_splice($context['template_layers'], $idx + 1, 0, array('hfpro_outer'));
		}

		if (isset($render['before_content']) || isset($render['after_content']))
		{
			$idx = array_search('body', $context['template_layers'], true);
			if ($idx !== false)
				array_splice($context['template_layers'], $idx + 1, 0, array('hfpro_inner'));
		}
	}

	$context['hfpro_render'] = $render;
	loadTemplate('HeaderFooterPro');
}

/**
 * Echoes the rendered blocks for one position (called from the layer templates).
 */
function hfpro_output($position)
{
	global $context;

	if (!empty($context['hfpro_render'][$position]))
		echo '
	<div class="hfpro_zone hfpro_zone_', $position, '">', $context['hfpro_render'][$position], '</div>';
}

/**
 * Enabled blocks, from cache when possible.
 */
function hfpro_get_blocks()
{
	global $smcFunc, $modSettings;

	$ttl = isset($modSettings['hfpro_cache_ttl']) ? max(0, (int) $modSettings['hfpro_cache_ttl']) : 300;

	if ($ttl > 0 && ($blocks = cache_get_data('hfpro_blocks', $ttl)) !== null)
		return $blocks;

	$blocks = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_block, title, content, content_type, position, sort_order, box_style, css_class,
			dismissible, device, groups_allow, groups_deny, pages_include, pages_exclude,
			boards_include, boards_exclude, themes, languages, start_time, end_time,
			use_vars, show_admin, updated, style
		FROM {db_prefix}hfpro_blocks
		WHERE enabled = {int:enabled}
			AND (end_time = {int:zero} OR end_time > {int:now})
		ORDER BY sort_order, id_block',
		array(
			'enabled' => 1,
			'zero' => 0,
			'now' => time(),
		)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$blocks[] = hfpro_prepare_block($row);
	$smcFunc['db_free_result']($request);

	if ($ttl > 0)
		cache_put_data('hfpro_blocks', $blocks, $ttl);

	return $blocks;
}

/**
 * Parses a block's targeting lists and style once, so the cached copy is ready to use
 * and page views do not re-parse them for every block.
 */
function hfpro_prepare_block($row)
{
	$row['_rules'] = array(
		'pages_include' => hfpro_csv_tokens($row['pages_include']),
		'pages_exclude' => hfpro_csv_tokens($row['pages_exclude']),
		'groups_allow' => hfpro_csv_ints($row['groups_allow']),
		'groups_deny' => hfpro_csv_ints($row['groups_deny']),
		'boards_include' => hfpro_csv_ints($row['boards_include']),
		'boards_exclude' => hfpro_csv_ints($row['boards_exclude']),
		'themes' => hfpro_csv_ints($row['themes']),
		'languages' => hfpro_csv_tokens($row['languages']),
	);
	$row['_style'] = hfpro_normalize_style(isset($row['style']) ? $row['style'] : '');

	return $row;
}

/**
 * A block's parsed targeting lists (blocks cached by 1.1.0 have none yet).
 */
function hfpro_block_rules($block)
{
	return isset($block['_rules']) ? $block['_rules'] : hfpro_prepare_block($block)['_rules'];
}

function hfpro_flush_cache()
{
	cache_put_data('hfpro_blocks', null);
}

/**
 * Page tokens for the current request, e.g. home, board, topic, profile, profile:summary, admin:hfpro.
 */
function hfpro_current_pages($action)
{
	global $board, $topic;

	$pages = array();

	if ($action === '')
	{
		if (!empty($topic))
			$pages[] = 'topic';
		elseif (!empty($board))
			$pages[] = 'board';
		else
			$pages[] = 'home';
	}
	else
	{
		$pages[] = $action;
		foreach (array('area', 'sa') as $key)
			if (isset($_REQUEST[$key]) && is_string($_REQUEST[$key]) && $_REQUEST[$key] !== '')
				$pages[] = $action . ':' . $_REQUEST[$key];
	}

	return $pages;
}

/**
 * Checks schedule, page, group, board, theme and language rules for one block.
 */
function hfpro_block_visible($block, $pages, $now)
{
	global $user_info, $board, $settings;

	if (!empty($block['start_time']) && $now < $block['start_time'])
		return false;
	if (!empty($block['end_time']) && $now >= $block['end_time'])
		return false;

	if (in_array('admin', $pages, true) && empty($block['show_admin']))
		return false;

	$r = hfpro_block_rules($block);

	$include = $r['pages_include'];
	if (!empty($include) && !array_intersect($include, $pages))
		return false;

	$exclude = $r['pages_exclude'];
	if (!empty($exclude) && array_intersect($exclude, $pages))
		return false;

	$groups = array_map('intval', !empty($user_info['groups']) ? $user_info['groups'] : array(-1));

	$allow = $r['groups_allow'];
	if (!empty($allow) && !array_intersect($allow, $groups))
		return false;

	$deny = $r['groups_deny'];
	if (!empty($deny) && array_intersect($deny, $groups))
		return false;

	$current_board = !empty($board) ? (int) $board : 0;

	$boards_in = $r['boards_include'];
	if (!empty($boards_in) && !in_array($current_board, $boards_in, true))
		return false;

	$boards_out = $r['boards_exclude'];
	if (!empty($boards_out) && in_array($current_board, $boards_out, true))
		return false;

	$themes = $r['themes'];
	if (!empty($themes) && !in_array((int) $settings['theme_id'], $themes, true))
		return false;

	$langs = $r['languages'];
	if (!empty($langs) && !in_array($user_info['language'], $langs, true))
		return false;

	return true;
}

/**
 * Turns one block into HTML ready for output.
 */
function hfpro_render_block($block)
{
	global $smcFunc, $txt;

	$type = in_array($block['content_type'], hfpro_content_types(), true) ? $block['content_type'] : 'html';
	$content = str_replace("\r\n", "\n", (string) $block['content']);

	if (!empty($block['use_vars']))
		$content = hfpro_replace_vars($content, $type);

	switch ($type)
	{
		case 'bbc':
			$out = parse_bbc($content, true, empty($block['use_vars']) && !empty($block['id_block']) ? 'hfpro' . $block['id_block'] . '_' . $block['updated'] : '');
			break;

		case 'text':
			$out = nl2br($smcFunc['htmlspecialchars']($content), false);
			break;

		case 'css':
			$out = '<style>' . "\n" . $content . "\n" . '</style>';
			break;

		case 'js':
			$out = '<script>' . "\n" . $content . "\n" . '</script>';
			break;

		default:
			$out = $content;
	}

	// Head content and raw CSS/JS are output as-is.
	if ($block['position'] === 'head' || $type === 'css' || $type === 'js')
		return trim($out) === '' ? '' : $out . "\n";

	if (trim($out) === '')
		return '';

	global $context;

	$styles = hfpro_box_styles();
	$style = isset($block['_style']) ? $block['_style'] : hfpro_normalize_style(isset($block['style']) ? $block['style'] : '');
	$classes = array('hfpro_block', 'hfpro_type_' . $type);

	if (!empty($styles[$block['box_style']]))
		$classes[] = $styles[$block['box_style']];

	list ($style_classes, $style_vars) = hfpro_style_attributes($style);
	$classes = array_merge($classes, $style_classes);

	if (in_array($block['device'], array('desktop', 'mobile'), true))
		$classes[] = 'hfpro_only_' . $block['device'];

	$custom = trim(preg_replace('~[^A-Za-z0-9_\- ]~', '', (string) $block['css_class']));
	if ($custom !== '')
		$classes[] = $custom;

	$dom_id = 'hfpro_block_' . (int) $block['id_block'];
	$attrs = ' id="' . $dom_id . '" style="' . implode(';', $style_vars) . '"';
	$close = '';

	// Per-block CSS: "&" stands for this block.
	if (trim($style['custom_css']) !== '')
	{
		if (!isset($context['hfpro_block_css']))
			$context['hfpro_block_css'] = array();
		$context['hfpro_block_css'][$dom_id] = str_replace('&', '#' . $dom_id, $style['custom_css']);
	}

	// Heading and icon.
	$heading = '';
	if (!empty($style['show_title']) && $block['title'] !== '')
		$heading = '<div class="hfpro_heading">' . $block['title'] . '</div>';

	$icon = '';
	if ($style['icon'] === 'custom' && $style['icon_text'] !== '')
		$icon = '<span class="hfpro_icon hfpro_icon_text" aria-hidden="true">' . $smcFunc['htmlspecialchars']($style['icon_text']) . '</span>';
	elseif ($style['icon'] !== 'none' && $style['icon'] !== 'custom')
		$icon = '<span class="hfpro_icon">' . hfpro_icon_svg($style['icon']) . '</span>';

	if ($icon !== '')
		$classes[] = 'hfpro_with_icon';

	$out = $icon . '<div class="hfpro_body">' . $heading . '<div class="hfpro_content">' . $out . '</div></div>';

	if (!empty($block['dismissible']))
	{
		$classes[] = 'hfpro_dismissible';
		$attrs .= ' data-hfpro-key="' . hfpro_dismiss_key($block) . '"';
		$label = isset($txt['hfpro_dismiss']) ? $txt['hfpro_dismiss'] : 'Dismiss';
		$close = '<button type="button" class="hfpro_close" aria-label="' . $label . '" title="' . $label . '">&times;</button>';
	}

	return '
		<div' . $attrs . ' class="' . implode(' ', $classes) . '"><div class="hfpro_inner">' . $out . '</div>' . $close . '</div>';
}

/**
 * The key changes whenever a block is edited, so an edited notice shows again.
 */
function hfpro_dismiss_key($block)
{
	return (int) $block['id_block'] . '_' . (int) $block['updated'];
}

/**
 * Replaces {placeholders} with live values, escaped for the block's content type.
 */
function hfpro_replace_vars($content, $type)
{
	global $user_info, $scripturl, $boardurl, $settings, $board_info, $mbname, $modSettings, $txt, $board, $topic;

	if (strpos($content, '{') === false)
		return $content;

	// SMF already stores names entity-encoded, so these are safe for HTML/BBC as they are.
	$vars = array(
		'{username}' => !empty($user_info['is_guest']) ? (isset($txt['guest_title']) ? $txt['guest_title'] : 'Guest') : $user_info['name'],
		'{user_id}' => (string) (int) $user_info['id'],
		'{forum_name}' => $mbname,
		'{scripturl}' => $scripturl,
		'{boardurl}' => $boardurl,
		'{theme_url}' => $settings['theme_url'],
		'{images_url}' => $settings['images_url'],
		'{default_theme_url}' => $settings['default_theme_url'],
		'{language}' => $user_info['language'],
		'{year}' => date('Y'),
		'{datetime}' => timeformat(time(), false),
		'{board_id}' => (string) (!empty($board) ? (int) $board : 0),
		'{board_name}' => !empty($board_info['name']) ? $board_info['name'] : '',
		'{topic_id}' => (string) (!empty($topic) ? (int) $topic : 0),
		'{total_members}' => comma_format(isset($modSettings['totalMembers']) ? $modSettings['totalMembers'] : 0),
		'{total_posts}' => comma_format(isset($modSettings['totalMessages']) ? $modSettings['totalMessages'] : 0),
		'{total_topics}' => comma_format(isset($modSettings['totalTopics']) ? $modSettings['totalTopics'] : 0),
		'{latest_member}' => isset($modSettings['latestRealName']) ? $modSettings['latestRealName'] : '',
	);

	if (in_array($type, array('text', 'js', 'css'), true))
	{
		foreach ($vars as $k => $v)
		{
			$v = un_htmlspecialchars((string) $v);
			if ($type === 'js')
				$v = addcslashes($v, "\\'\"\n\r<>/`");
			elseif ($type === 'css')
				$v = preg_replace('~[^A-Za-z0-9 _.,:/\-#%@]~u', '', $v);
			$vars[$k] = $v;
		}
	}

	return strtr($content, $vars);
}

function hfpro_csv_ints($value)
{
	if (is_array($value))
		$value = implode(',', $value);

	$out = array();
	foreach (explode(',', (string) $value) as $v)
	{
		$v = trim($v);
		if ($v !== '' && preg_match('~^-?\d+$~', $v))
			$out[] = (int) $v;
	}

	return array_values(array_unique($out));
}

function hfpro_csv_tokens($value)
{
	if (is_array($value))
		$value = implode(',', $value);

	$out = array();
	foreach (preg_split('~[\s,]+~', (string) $value) as $v)
	{
		$v = preg_replace('~[^A-Za-z0-9_.:\-]~', '', $v);
		if ($v !== '')
			$out[] = $v;
	}

	return array_values(array_unique($out));
}

/**
 * integrate_admin_areas
 */
function hfpro_admin_areas(&$admin_areas)
{
	global $txt;

	loadLanguage('HeaderFooterPro');

	$admin_areas['config']['areas']['hfpro'] = array(
		'label' => $txt['hfpro_admin_title'],
		'file' => 'HeaderFooterPro-Admin.php',
		'function' => 'hfpro_admin',
		'icon' => 'current_theme',
		'permission' => array('admin_forum'),
		'subsections' => array(
			'list' => array($txt['hfpro_tab_blocks']),
			'edit' => array($txt['hfpro_tab_add']),
			'settings' => array($txt['hfpro_tab_settings']),
			'transfer' => array($txt['hfpro_tab_transfer']),
		),
	);
}

/**
 * integrate_credits
 */
function hfpro_credits()
{
	global $context, $txt;

	loadLanguage('HeaderFooterPro');
	$context['credits_modifications'][] = sprintf($txt['hfpro_credits'], HFPRO_VERSION);
}
