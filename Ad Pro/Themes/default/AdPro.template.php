<?php
/**
 * AdPro 1.1.1 - ad layers, advertiser pages and the printable invoice. Styling: css/adpro.css.
 *
 * @package AdPro
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

/* ----- layers that place ads on every page ----- */

/** Right after <body>, before the forum header. */
function template_adp_outer_above()
{
	echo adp_place_html('top_of_page');
}
/** After the footer. */
function template_adp_outer_below()
{
	echo adp_place_html('page_bottom');
}
/** Start of the content area: towers, below-menu and page-type places. */
function template_adp_inner_above()
{
	global $context;
	$left = adp_place_html('tower_left');
	$right = adp_place_html('tower_right');
	$context['adp_towers'] = $left !== '' || $right !== '';
	$context['adp_right'] = $right;
	if ($context['adp_towers'])
		echo '<div class="adp_towers"><aside class="adp_tower adp_tower_left">', $left, '</aside><div class="adp_tower_main">';
	echo adp_place_html('above_content');
	$kind = adp_page_kind();
	if ($kind === 'index')
		echo adp_place_html('board_index_top');
	elseif ($kind === 'board')
		echo adp_place_html('message_index_top');
	elseif ($kind === 'topic')
		echo adp_place_html('topic_top');
}
/** End of the content area. */
function template_adp_inner_below()
{
	global $context;
	if (adp_page_kind() === 'index')
		echo adp_place_html('board_index_bottom');
	echo adp_place_html('below_content');
	if (!empty($context['adp_towers']))
		echo '</div><aside class="adp_tower adp_tower_right">', $context['adp_right'], '</aside></div>';
}

/* =========================================================================
 * Helpers shared with the admin templates
 * ====================================================================== */

function adp_t($key)
{
	global $txt;
	return adp_h($txt['adp_' . $key] ?? $key);
}
function adp_url($sa, $args = array())
{
	global $scripturl;
	return adp_h($scripturl . '?' . http_build_query(array('action' => 'adpro', 'sa' => $sa) + $args, '', ';'));
}
function adp_money($n, $cur = null)
{
	global $modSettings;
	return adp_h($cur ?? ($modSettings['adp_currency'] ?? 'GBP')) . '&nbsp;' . number_format($n / 100, 2);
}
function adp_form($action, $upload = false, $class = '', $attrs = '')
{
	global $context;
	echo '<form method="post" accept-charset="UTF-8" action="', $action, '"', $upload ? ' enctype="multipart/form-data"' : '', $class !== '' ? ' class="' . $class . '"' : '', $attrs, '>',
		'<input type="hidden" name="', adp_h($context['session_var']), '" value="', adp_h($context['session_id']), '">';
}
function adp_hidden($k, $v)
{
	echo '<input type="hidden" name="', adp_h($k), '" value="', adp_h($v), '">';
}
function adp_button($label, $class = 'button', $name = '', $value = '', $extra = '')
{
	echo '<button type="submit" class="', $class, '"', $name !== '' ? ' name="' . adp_h($name) . '" value="' . adp_h($value) . '"' : '', $extra, '>', adp_t($label), '</button> ';
}
/** One labelled row of a form. $control is ready-made HTML. */
function adp_field($label, $control, $help = '', $for = '')
{
	echo '<div class="adp_field">', $for !== '' ? '<label for="' . adp_h($for) . '">' . $label . '</label>' : '<span class="adp_field_label">' . $label . '</span>',
		'<div class="adp_field_input">', $control, $help !== '' ? '<span class="adp_help">' . $help . '</span>' : '', '</div></div>';
}
function adp_section_start($title, $step = 0)
{
	echo '<fieldset class="adp_form_section"><legend>', $step ? '<span class="adp_step">' . (int) $step . '</span>' : '', $title, '</legend>';
}
function adp_section_end()
{
	echo '</fieldset>';
}
/** Advertiser tabs. */
function adp_nav($current = '')
{
	global $context, $user_info, $modSettings, $scripturl;
	echo '<div class="cat_bar"><h3 class="catbg">', adp_t('advertise'), '</h3></div><nav class="adp_tabs" aria-label="', adp_t('advertise'), '">';
	$tabs = array('packages' => array(adp_url('packages'), 'packages'));
	if (!$user_info['is_guest'])
		$tabs['campaigns'] = array(adp_url('campaigns'), 'my_campaigns');
	if (!$user_info['is_guest'] && !empty($modSettings['adp_share_enable']))
		$tabs['share'] = array(adp_url('share'), 'share');
	foreach ($tabs as $k => $tab)
		echo '<a href="', $tab[0], '"', $k === $current ? ' aria-current="page"' : '', '>', adp_t($tab[1]), '</a>';
	if (!empty($context['adp_manage']))
		echo '<a href="', adp_h($scripturl . '?action=admin;area=adpro'), '">', adp_t('admin_link'), ' &rsaquo;</a>';
	echo '</nav>';
}
function adp_billing_text($billing, $qty)
{
	global $txt;
	return sprintf($txt['adp_bill_' . $billing] ?? '%d', number_format((int) $qty));
}
function adp_state($state, $prefix = 'state_')
{
	return '<span class="adp_state adp_state_' . adp_h($state) . '">' . adp_t($prefix . $state) . '</span>';
}
function adp_ctr($imp, $clk)
{
	return (int) $imp ? number_format(100 * $clk / $imp, 2) . '%' : '&ndash;';
}
function adp_progress($c)
{
	if ($c['billing'] === 'impressions' && (int) $c['quota'])
		return number_format((int) $c['impressions']) . ' / ' . number_format((int) $c['quota']) . ' ' . adp_t('impressions');
	if ($c['billing'] === 'clicks' && (int) $c['quota'])
		return number_format((int) $c['clicks']) . ' / ' . number_format((int) $c['quota']) . ' ' . adp_t('clicks');
	if ((int) $c['ends'])
		return adp_t('until') . ' ' . timeformat((int) $c['ends'], false);
	if ($c['billing'] === 'days' && (int) $c['quota'])
		return sprintf($GLOBALS['txt']['adp_days_after_approval'], (int) $c['quota']);
	return adp_t('no_end');
}
/** Progress text with a bar for quota or date-based campaigns. */
function adp_progress_bar($c)
{
	$p = -1;
	if (in_array($c['billing'], array('impressions', 'clicks'), true) && (int) $c['quota'])
		$p = min(100, 100 * (int) $c[$c['billing']] / (int) $c['quota']);
	elseif ((int) $c['ends'] && (int) ($c['starts'] ?? 0) && (int) $c['ends'] > (int) $c['starts'])
		$p = max(0, min(100, 100 * (time() - (int) $c['starts']) / ((int) $c['ends'] - (int) $c['starts'])));
	$out = '<div class="adp_progress"><small>' . adp_progress($c) . '</small>';
	if ($p >= 0)
		$out .= '<div class="adp_progress_bar" role="presentation"><span style="--p:' . round($p, 1) . '"></span></div>';
	return $out . '</div>';
}
function adp_day($d)
{
	$d = (string) (int) $d;
	return substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2);
}
/** Stat tiles: array(array(value html, label key[, extra class])). */
function adp_tiles($tiles)
{
	echo '<div class="adp_tiles">';
	foreach ($tiles as $t)
		echo '<div class="adp_tile', !empty($t[2]) ? ' ' . $t[2] : '', '"><strong>', $t[0], '</strong><span>', adp_t($t[1]), '</span></div>';
	echo '</div>';
}
/**
 * A small SVG chart: impressions as bars, clicks as a line. $series: list of array(day, impressions, clicks).
 * No script needed; each bar has a tooltip.
 */
function adp_chart($series)
{
	if (!$series)
		return;
	$w = 720;
	$h = 150;
	$pad = 24;
	$n = count($series);
	$maxI = 1;
	$maxC = 1;
	foreach ($series as $s)
	{
		$maxI = max($maxI, (int) $s['impressions']);
		$maxC = max($maxC, (int) $s['clicks']);
	}
	$bw = ($w - 2 * $pad) / $n;
	$plotH = $h - 2 * $pad;
	echo '<svg class="adp_chart" viewBox="0 0 ', $w, ' ', $h, '" role="img" aria-label="', adp_t('chart_label'), '">',
		'<line class="adp_chart_axis" x1="', $pad, '" y1="', $h - $pad, '" x2="', $w - $pad, '" y2="', $h - $pad, '"/>';
	$points = array();
	foreach ($series as $i => $s)
	{
		$bh = $plotH * (int) $s['impressions'] / $maxI;
		$x = $pad + $i * $bw;
		echo '<rect class="adp_chart_bar" x="', round($x + $bw * .12, 1), '" y="', round($h - $pad - $bh, 1), '" width="', round($bw * .76, 1), '" height="', round($bh, 1), '">',
			'<title>', adp_day($s['day']), ': ', number_format((int) $s['impressions']), ' ', adp_t('impressions'), ', ', number_format((int) $s['clicks']), ' ', adp_t('clicks'), '</title></rect>';
		$points[] = round($x + $bw / 2, 1) . ',' . round($h - $pad - $plotH * (int) $s['clicks'] / $maxC, 1);
	}
	if ($maxC > 1 || array_sum(array_column($series, 'clicks')))
		echo '<polyline class="adp_chart_line" points="', implode(' ', $points), '"/>';
	echo '<text x="', $pad, '" y="', $h - 8, '">', adp_day($series[0]['day']), '</text>',
		'<text x="', $w - $pad, '" y="', $h - 8, '" text-anchor="end">', adp_day($series[$n - 1]['day']), '</text>',
		'<text x="', $pad, '" y="14">', number_format($maxI), ' ', adp_t('impressions'), '</text>',
		'<text x="', $w - $pad, '" y="14" text-anchor="end">', number_format($maxC), ' ', adp_t('clicks'), '</text></svg>',
		'<div class="adp_legend"><span><i></i>', adp_t('impressions'), '</span><span><i class="adp_legend_line"></i>', adp_t('clicks'), '</span></div>';
}
/** Payment method choices (radio buttons). */
function adp_method_choices($name = 'method')
{
	$methods = array('manual' => 'pay_manual');
	if (adp_stripe_enabled())
		$methods = array('stripe' => 'pay_stripe') + $methods;
	if (adp_paypal_enabled())
		$methods = $methods + array('paypal' => 'pay_paypal');
	$out = '<div class="adp_choices">';
	$first = true;
	foreach ($methods as $m => $label)
	{
		$out .= '<label class="adp_choice"><input type="radio" name="' . adp_h($name) . '" value="' . $m . '"' . ($first ? ' checked' : '') . '> ' . adp_t($label) . '</label>';
		$first = false;
	}
	return $out . '</div>';
}

/**
 * Creative and targeting fields, shared by buying, editing and the admin form.
 * $full adds HTML code and every targeting rule. $step numbers the sections (0 = no numbers).
 */
function adp_creative_fields($c, $place, $types, $full, $boards, $groups = array(), $step = 0)
{
	global $modSettings;
	$isLinks = !empty($place) && ($place['kind'] ?? '') === 'links';
	$w = (int) ($place['width'] ?? 0);
	$h = (int) ($place['height'] ?? 0);
	adp_section_start(adp_t('creative'), $step);
	adp_field(adp_t('campaign_name'), '<input id="adp_name" name="name" maxlength="80" value="' . adp_h($c['name'] ?? '') . '" class="adp_wide">', adp_t('campaign_name_help'), 'adp_name');
	if (!$isLinks)
	{
		$choices = '<div class="adp_choices" data-adp-types>';
		$current = $c['type'] ?? '';
		$shown = array();
		foreach ($types as $t)
			if ($t !== 'links' && ($t !== 'html' || $full))
				$shown[] = $t;
		if (!in_array($current, $shown, true))
			$current = $shown[0] ?? '';
		foreach ($shown as $t)
			$choices .= '<label class="adp_choice"><input type="radio" name="type" value="' . adp_h($t) . '"' . ($current === $t ? ' checked' : '') . '> ' . adp_t('type_' . $t) . '</label>';
		adp_field(adp_t('ad_type'), $choices . '</div>');
	}
	else
		adp_hidden('type', 'links');
	adp_field(adp_t('ad_title'), '<input id="adp_title" name="title" maxlength="80" value="' . adp_h($c['title'] ?? '') . '" class="adp_wide">', '', 'adp_title');
	if (!$isLinks)
		echo '<div data-adp-show="text sponsored">', adp_field_html(adp_t('ad_body'), '<textarea id="adp_body" name="body" rows="3" maxlength="255" class="adp_wide">' . adp_h($c['body'] ?? '') . '</textarea>', adp_t('ad_body_help'), 'adp_body'), '</div>';
	adp_field(adp_t('ad_url'), '<input id="adp_url" type="url" name="url" maxlength="255" value="' . adp_h($c['url'] ?? '') . '" class="adp_wide" placeholder="https://">', $full ? adp_t('ad_url_help_staff') : '', 'adp_url');
	if ($isLinks || ($full && empty($place['id'])))
		echo '<div data-adp-show="links">', adp_field_html(adp_t('keywords'), '<input id="adp_keywords" name="keywords" maxlength="255" value="' . adp_h($c['keywords'] ?? '') . '" class="adp_wide">', adp_t('keywords_help'), 'adp_keywords'), '</div>';
	if (!$isLinks)
	{
		$img = '<input id="adp_image" type="file" name="image" accept="image/png,image/jpeg,image/gif,image/webp">';
		if (!empty($c['image_id']))
			$img .= '<br><img class="adp_preview_img" alt="" data-adp-current-image src="' . adp_url('img', array('f' => $c['image_id'])) . '">';
		$help = $w && $h ? sprintf(adp_t('image_help'), $w, $h, (int) ($modSettings['adp_max_image_kb'] ?? 500)) : sprintf(adp_t('image_help_any'), (int) ($modSettings['adp_max_image_kb'] ?? 500));
		echo '<div data-adp-show="banner sponsored">', adp_field_html(adp_t('image'), $img, $help . (!empty($c['image_id']) ? ' ' . adp_t('image_keep') : ''), 'adp_image'), '</div>';
	}
	if ($full && !$isLinks)
		echo '<div data-adp-show="html">', adp_field_html(adp_t('html_code'), '<textarea id="adp_html" name="html" rows="6" class="adp_wide adp_code">' . adp_h($c['html'] ?? '') . '</textarea>', adp_t('html_help'), 'adp_html'), '</div>';
	adp_section_end();

	adp_section_start(adp_t('targeting'), $step ? $step + 1 : 0);
	$dev = '<div class="adp_choices">';
	foreach (array('all', 'mobile', 'desktop') as $d)
		$dev .= '<label class="adp_choice"><input type="radio" name="device" value="' . $d . '"' . (($c['device'] ?? 'all') === $d ? ' checked' : '') . '> ' . adp_t('device_' . $d) . '</label>';
	adp_field(adp_t('device'), $dev . '</div>');
	adp_field(adp_t('countries'), '<input id="adp_countries" name="countries" size="30" value="' . adp_h($c['countries'] ?? '') . '" placeholder="GB, IE">', adp_t('countries_help'), 'adp_countries');
	if ($boards)
	{
		$chosen = adp_ints($c['target_boards'] ?? '');
		$sel = '<select id="adp_boards" name="target_boards[]" multiple size="6" class="adp_wide">';
		$cat = null;
		foreach ($boards as $b)
		{
			if ($b['cat'] !== $cat)
			{
				$sel .= ($cat !== null ? '</optgroup>' : '') . '<optgroup label="' . adp_h($b['cat']) . '">';
				$cat = $b['cat'];
			}
			$sel .= '<option value="' . (int) $b['id_board'] . '"' . (in_array((int) $b['id_board'], $chosen, true) ? ' selected' : '') . '>' . adp_h($b['name']) . '</option>';
		}
		adp_field(adp_t('boards'), $sel . ($cat !== null ? '</optgroup>' : '') . '</select>', adp_t('boards_help'), 'adp_boards');
	}
	if ($full)
	{
		echo '<details class="adp_more"', !empty($c['target_groups']) || !empty($c['exclude_groups']) || !empty($c['days_mask']) || (int) ($c['hour_from'] ?? -1) >= 0 || !empty($c['freq_cap']) || !empty($c['positions']) ? ' open' : '', '><summary>', adp_t('advanced_targeting'), '</summary>';
		foreach (array('target_groups', 'exclude_groups') as $field)
		{
			$chosen = adp_csv_groups($c[$field] ?? '');
			$box = '';
			foreach (array_merge(array(array('id_group' => -1, 'group_name' => adp_t('guests')), array('id_group' => 0, 'group_name' => adp_t('regular_members'))), $groups) as $g)
				$box .= '<label class="adp_check"><input type="checkbox" name="' . $field . '[]" value="' . (int) $g['id_group'] . '"' . (in_array((int) $g['id_group'], $chosen, true) ? ' checked' : '') . '> ' . adp_h($g['group_name']) . '</label>';
			adp_field(adp_t($field), $box, adp_t($field . '_help'));
		}
		$mask = (int) ($c['days_mask'] ?? 0);
		$days = '';
		for ($d = 1; $d <= 7; $d++)
			$days .= '<label class="adp_check"><input type="checkbox" name="days[]" value="' . $d . '"' . (!$mask || ($mask & (1 << ($d - 1))) ? ' checked' : '') . '> ' . adp_t('day_' . $d) . '</label>';
		adp_field(adp_t('days'), $days);
		adp_field(adp_t('hours'), '<span class="adp_inline_fields"><input type="number" name="hour_from" min="0" max="23" value="' . ((int) ($c['hour_from'] ?? -1) >= 0 ? (int) $c['hour_from'] : '') . '" class="adp_num" aria-label="' . adp_t('from') . '"> &ndash;
			<input type="number" name="hour_to" min="0" max="24" value="' . ((int) ($c['hour_to'] ?? -1) >= 0 ? (int) $c['hour_to'] : '') . '" class="adp_num" aria-label="' . adp_t('to') . '"></span>', adp_t('hours_help'));
		adp_field(adp_t('freq_cap'), '<input type="number" name="freq_cap" min="0" max="1000" value="' . (int) ($c['freq_cap'] ?? 0) . '" class="adp_num">', adp_t('freq_cap_help'));
		adp_field(adp_t('weight'), '<input type="number" name="weight" min="1" max="100" value="' . (int) ($c['weight'] ?? 10) . '" class="adp_num">', adp_t('weight_help'));
		adp_field(adp_t('positions'), '<input name="positions" maxlength="100" value="' . adp_h($c['positions'] ?? '') . '">', adp_t('positions_help'));
		echo '</details>';
	}
	adp_section_end();
}
/** adp_field() as a string. */
function adp_field_html($label, $control, $help = '', $for = '')
{
	ob_start();
	adp_field($label, $control, $help, $for);
	return ob_get_clean();
}
/** The live preview box. The script fills it from the form. */
function adp_preview_box($place)
{
	echo '<div class="adp_card windowbg"><h3>', adp_t('preview'), '</h3><div class="adp_preview_box" data-adp-preview data-w="', (int) ($place['width'] ?? 0), '" data-h="', (int) ($place['height'] ?? 0),
		'" data-style="', adp_h($place['style'] ?? 'box'), '"><div class="adp_preview_empty">', adp_t('preview_empty'), '</div></div><p class="adp_help">', adp_t('preview_help'), '</p></div>';
}

/* =========================================================================
 * Advertiser pages
 * ====================================================================== */

function template_adp_packages()
{
	global $context, $modSettings, $user_info;
	adp_nav('packages');
	if (!empty($modSettings['adp_intro']))
		echo '<div class="roundframe adp_intro">', nl2br(adp_h($modSettings['adp_intro'])), '</div>';
	if (!$context['adp_packages'])
	{
		echo '<div class="windowbg adp_empty">', adp_t('no_packages'), '</div>';
		return;
	}
	if ($user_info['is_guest'])
		echo '<div class="adp_notice">', adp_t('login_to_buy'), '</div>';
	// One section per ad place.
	$groups = array();
	foreach ($context['adp_packages'] as $k)
		$groups[(int) $k['place_id']][] = $k;
	foreach ($groups as $list)
	{
		$p = $list[0];
		echo '<section class="adp_place_group"><div class="adp_place_group_head"><h3>', adp_h($p['place_name']), '</h3>',
			(int) $p['width'] ? '<span class="adp_muted adp_small">' . (int) $p['width'] . '&times;' . (int) $p['height'] . ' px</span>' : '', '</div>';
		if ($p['place_desc'] !== '')
			echo '<p class="adp_muted adp_small">', adp_h($p['place_desc']), '</p>';
		echo '<div class="adp_grid">';
		foreach ($list as $k)
		{
			echo '<article class="windowbg adp_package"><h4>', adp_h($k['name']), '</h4>
				<div class="adp_price">', adp_money($k['price']), '</div><div class="adp_muted">', adp_billing_text($k['billing'], $k['quantity']), '</div>';
			if ($k['description'] !== '')
				echo '<p>', nl2br(adp_h($k['description'])), '</p>';
			echo '<div>';
			foreach (explode(',', $k['types']) as $t)
				echo '<span class="adp_badge">', adp_t('type_' . $t), '</span> ';
			if ($k['approval'])
				echo '<span class="adp_badge" title="', adp_t('approval_note'), '">', adp_t('reviewed'), '</span>';
			echo '</div><div class="adp_package_foot">';
			if ($k['sold_out'])
			{
				echo '<span class="adp_state adp_state_expired">', adp_t('sold_out'), '</span>';
				if ($context['adp_buy'] && $context['adp_waitlist_on'])
				{
					$in = in_array((int) $k['id'], $context['adp_waiting'], true);
					adp_form(adp_url('waitlist'));
					adp_hidden('package', $k['id']);
					adp_hidden('do', $in ? 'leave' : 'join');
					adp_button($in ? 'waitlist_leave' : 'waitlist_join');
					echo '</form>';
					if ($in)
						echo '<span class="adp_small adp_muted">', adp_t('waitlist_on'), '</span>';
				}
			}
			elseif ($context['adp_buy'])
				echo '<a class="button active" href="', adp_url('buy', array('package' => $k['id'])), '">', adp_t('choose_package'), '</a>';
			if ((int) $k['slots'] && !$k['sold_out'])
				echo '<span class="adp_small adp_muted">', adp_t('limited_slots'), '</span>';
			echo '</div></article>';
		}
		echo '</div></section>';
	}
}

function template_adp_buy()
{
	global $context;
	adp_nav('packages');
	$k = $context['adp_package'];
	$place = $context['adp_place'];
	echo '<div class="adp_page"><h2>', adp_h($k['name']), '</h2><p class="adp_muted">', adp_h($place['name']), ' &middot; ', adp_billing_text($k['billing'], $k['quantity']), '</p>';
	if ($context['adp_sold_out'])
	{
		echo '<div class="adp_notice adp_notice_warn">', adp_t('package_full'), '</div></div>';
		return;
	}
	if ($k['approval'])
		echo '<div class="adp_notice">', adp_t('approval_note'), '</div>';
	adp_form(adp_url('buy'), true, '', ' data-adp-form');
	adp_hidden('package', $k['id']);
	echo '<div class="adp_cols"><div class="windowbg adp_card">';
	adp_creative_fields(array(), $place, explode(',', $k['types']), $context['adp_manage'], $context['adp_boards'], array(), 1);
	adp_section_start(adp_t('checkout'), 3);
	adp_field(adp_t('start_date'), '<input id="adp_start" type="date" name="start" min="' . date('Y-m-d') . '">', adp_t('start_help'), 'adp_start');
	if ((int) $k['price'] > 0)
	{
		adp_field(adp_t('method'), adp_method_choices());
		if ($context['adp_coupons_on'])
			adp_field(adp_t('coupon'), '<input id="adp_coupon" name="coupon" maxlength="40" autocomplete="off" style="text-transform:uppercase">', adp_t('coupon_help'), 'adp_coupon');
	}
	else
		adp_hidden('method', 'manual');
	if ($context['adp_manage'])
	{
		echo '<div class="adp_comp"><label class="adp_check"><input type="checkbox" name="comp"> <strong>', adp_t('comp'), '</strong></label> <span class="adp_help">', adp_t('comp_help'), '</span>';
		adp_field(adp_t('comp_reason'), '<input name="comp_reason" maxlength="255" class="adp_wide" placeholder="' . adp_t('comp_reason_eg') . '">');
		adp_field(adp_t('owner'), '<input name="owner" maxlength="80" placeholder="' . adp_t('owner_eg') . '">', adp_t('owner_help'));
		echo '</div>';
	}
	adp_section_end();
	echo '<div class="adp_submit">';
	adp_button('place_order', 'button active');
	echo '<span class="adp_help">', adp_t('place_order_help'), '</span></div></div><aside class="adp_sticky"><div class="adp_card windowbg"><h3>', adp_t('your_order'), '</h3><table class="adp_summary">
		<tr><td>', adp_h($k['name']), '</td><td>', adp_money($k['price']), '</td></tr>
		<tr><td colspan="2" class="adp_muted adp_small">', adp_h($place['name']), (int) $place['width'] ? ' &middot; ' . (int) $place['width'] . '&times;' . (int) $place['height'] . ' px' : '', '<br>', adp_billing_text($k['billing'], $k['quantity']), '</td></tr>
		<tr class="adp_total"><td>', adp_t('total'), '</td><td>', adp_money($k['price']), '</td></tr></table>',
		$context['adp_coupons_on'] && (int) $k['price'] > 0 ? '<p class="adp_help">' . adp_t('coupon_after') . '</p>' : '', '</div>';
	adp_preview_box($place);
	echo '</aside></div></form></div>';
}

function template_adp_campaigns()
{
	global $context;
	adp_nav('campaigns');
	if (!$context['adp_rows'])
	{
		echo '<div class="windowbg adp_empty">', adp_t('no_campaigns'), ' <a href="', adp_url('packages'), '">', adp_t('see_packages'), '</a></div>';
		return;
	}
	$live = 0;
	$imp = 0;
	$clk = 0;
	foreach ($context['adp_rows'] as $c)
	{
		$live += (int) ($c['state'] === 'active');
		$imp += (int) $c['impressions'];
		$clk += (int) $c['clicks'];
	}
	adp_tiles(array(array($live, 'live_campaigns'), array(number_format($imp), 'impressions_total'), array(number_format($clk), 'clicks_total'), array(adp_ctr($imp, $clk), 'ctr')));
	echo '<div class="adp_table_wrap"><table class="table_grid adp_table"><thead><tr class="title_bar"><th>', adp_t('campaign'), '</th><th>', adp_t('status'), '</th><th class="adp_right">', adp_t('impressions_h'), '</th><th class="adp_right">', adp_t('clicks_h'), '</th><th class="adp_right">CTR</th><th>', adp_t('runs'), '</th></tr></thead><tbody>';
	foreach ($context['adp_rows'] as $c)
		echo '<tr class="windowbg"><td><a href="', adp_url('campaign', array('id' => $c['id'])), '"><strong>', adp_h($c['name']), '</strong></a>', $c['comp'] ? ' <span class="adp_badge">' . adp_t('comp_short') . '</span>' : '',
			'<span class="adp_sub">', adp_h($c['place_name']), ' &middot; ', adp_t('type_' . $c['type']), '</span></td>
			<td>', adp_state($c['state']), '</td><td class="adp_right">', number_format((int) $c['impressions']), '</td><td class="adp_right">', number_format((int) $c['clicks']), '</td>
			<td class="adp_right">', adp_ctr($c['impressions'], $c['clicks']), '</td><td>', adp_progress_bar($c), '</td></tr>';
	echo '</tbody></table></div>';
	if ($context['adp_weekly_on'])
	{
		adp_form(adp_url('prefs'), false, 'windowbg adp_card adp_toolbar');
		echo '<label class="adp_check"><input type="checkbox" name="weekly"', $context['adp_prefs']['weekly'] ? ' checked' : '', '> ', adp_t('weekly_pref'), '</label>';
		adp_button('save');
		echo '</form>';
	}
}

function template_adp_campaign()
{
	global $context;
	adp_nav('campaigns');
	$c = $context['adp_campaign'];
	$k = $context['adp_package'];
	echo '<div class="adp_page"><div class="adp_card_head"><div><h2>', adp_h($c['name']), ' ', adp_state($c['state']), '</h2>
		<span class="adp_muted">', adp_h($context['adp_place']['name'] ?? ''), ' &middot; ', adp_t('type_' . $c['type']), $c['comp'] ? ' &middot; <span class="adp_badge">' . adp_t('comp_short') . '</span>' : '', '</span></div>';
	echo '<div class="adp_toolbar">';
	if (in_array($c['state'], array('active', 'paused'), true))
	{
		adp_form(adp_url($c['state'] === 'active' ? 'pause' : 'resume', array('id' => $c['id'])));
		adp_button($c['state'] === 'active' ? 'pause' : 'resume');
		echo '</form>';
	}
	echo '</div></div>';
	if ($c['state'] === 'rejected' && $c['reject_reason'] !== '')
		echo '<div class="adp_notice adp_notice_bad">', adp_t('rejected_because'), ' ', adp_h($c['reject_reason']), '</div>';
	if ($c['state'] === 'pending_review')
		echo '<div class="adp_notice">', adp_t('waiting_review'), '</div>';
	if ($c['state'] === 'unpaid' && $context['adp_orders'])
		echo '<div class="adp_notice adp_notice_warn"><a href="', adp_url('order', array('id' => $context['adp_orders'][0]['id'])), '">', adp_t('finish_payment'), '</a></div>';
	adp_tiles(array(array(number_format((int) $c['impressions']), 'impressions_total'), array(number_format((int) $c['clicks']), 'clicks_total'), array(adp_ctr($c['impressions'], $c['clicks']), 'ctr')));
	echo '<div class="windowbg adp_card">', adp_progress_bar($c), '</div>';

	if ($context['adp_stats'])
	{
		$series = adp_day_series($context['adp_stats'], time() - 29 * 86400, time());
		echo '<div class="windowbg adp_card"><h3>', adp_t('last_30_days'), ' <a class="adp_csv adp_small" href="', adp_url('csv', array('id' => $c['id'])), '">', adp_t('csv'), '</a></h3>';
		adp_chart($series);
		echo '</div>';
	}

	if ($k && in_array($c['state'], array('active', 'paused', 'expired'), true))
	{
		echo '<div class="windowbg adp_card"><h3>', adp_t('renew'), '</h3><p>', adp_t('renew_for'), ' <strong>', adp_money($k['price']), '</strong> (', adp_billing_text($k['billing'], $k['quantity']), ')</p>';
		adp_form(adp_url('renew', array('id' => $c['id'])));
		if ((int) $k['price'] > 0)
		{
			adp_field(adp_t('method'), adp_method_choices());
			if ($context['adp_coupons_on'])
				adp_field(adp_t('coupon'), '<input name="coupon" maxlength="40" autocomplete="off" style="text-transform:uppercase">', adp_t('coupon_help'));
		}
		if ($context['adp_manage'])
			echo '<div class="adp_comp"><label class="adp_check"><input type="checkbox" name="comp"> ', adp_t('comp_short'), '</label> <input name="comp_reason" maxlength="255" size="40" placeholder="', adp_t('comp_reason'), '"></div>';
		adp_button('renew', 'button active');
		echo '</form></div>';
	}

	if (!in_array($c['state'], array('cancelled'), true))
	{
		echo '<details class="adp_more windowbg"><summary>', adp_t('edit_creative'), '</summary>';
		if ($k && $k['approval'] && !$context['adp_manage'])
			echo '<div class="adp_notice">', adp_t('edit_review_note'), '</div>';
		adp_form(adp_url('edit', array('id' => $c['id'])), true, '', ' data-adp-form');
		adp_hidden('revision', $c['revision']);
		echo '<div class="adp_cols"><div>';
		adp_creative_fields($c, $context['adp_place'], $k ? explode(',', $k['types']) : adp_types(), $context['adp_manage'], $context['adp_boards']);
		echo '<div class="adp_submit">';
		adp_button('save', 'button active');
		echo '</div></div><aside class="adp_sticky">';
		adp_preview_box($context['adp_place']);
		echo '</aside></div></form></details>';
	}

	if ($context['adp_orders'])
	{
		echo '<h3>', adp_t('orders'), '</h3><div class="adp_table_wrap"><table class="table_grid adp_table"><thead><tr class="title_bar"><th>', adp_t('order'), '</th><th>', adp_t('date'), '</th><th>', adp_t('status'), '</th><th class="adp_right">', adp_t('amount'), '</th><th></th></tr></thead><tbody>';
		foreach ($context['adp_orders'] as $o)
		{
			echo '<tr class="windowbg"><td><a href="', adp_url('order', array('id' => $o['id'])), '">#', (int) $o['id'], '</a> <span class="adp_sub">', adp_t('okind_' . $o['kind']), '</span></td><td>', timeformat((int) $o['created'], false), '</td>
				<td>', adp_state($o['state'], 'ostate_'), '</td><td class="adp_right">', $o['pay_method'] === 'comp' ? adp_t('comp_short') : adp_money($o['amount'], $o['currency']), '</td><td class="adp_right">';
			if (in_array($o['state'], array('paid', 'refunded'), true) && (int) $o['amount'] > 0)
				echo '<a href="', adp_url('invoice', array('id' => $o['id'])), '" target="_blank">', adp_t('invoice'), '</a>';
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
	echo '</div>';
}

function template_adp_order()
{
	global $context, $modSettings, $user_info, $scripturl;
	adp_nav('campaigns');
	$o = $context['adp_order'];
	$c = $context['adp_campaign'];
	$k = $context['adp_package'];
	$owner = (int) $o['member'] === (int) $user_info['id'];
	$list = (int) $o['list_price'] ?: ((int) $o['amount'] + (int) $o['discount']);
	echo '<div class="adp_page"><div class="adp_cols"><div>
		<div class="adp_card_head"><h2>', adp_t('order'), ' #', (int) $o['id'], ' ', adp_state($o['state'], 'ostate_'), '</h2></div>
		<p class="adp_muted">', $c ? '<a href="' . adp_url('campaign', array('id' => $c['id'])) . '">' . adp_h($c['name']) . '</a> &middot; ' : '', adp_t('okind_' . $o['kind']), ' &middot; ', timeformat((int) $o['created']), '</p>';

	if ($o['state'] === 'pending')
	{
		echo '<div class="windowbg adp_card">';
		if ($o['pay_method'] === 'manual')
			echo '<h3>', adp_t('how_to_pay'), '</h3><div class="adp_notice">', nl2br(adp_h(($modSettings['adp_instructions'] ?? '') !== '' ? $modSettings['adp_instructions'] : $GLOBALS['txt']['adp_manual_wait'])), '</div>';
		elseif ($owner)
		{
			echo '<h3>', adp_t('pay_now'), '</h3><p>', adp_t('pay_now_help'), '</p>';
			adp_form(adp_url('pay', array('id' => $o['id'])), false, 'adp_toolbar');
			adp_button($o['pay_method'] === 'paypal' ? 'pay_with_paypal' : 'pay_by_card', 'button active');
			echo '</form>';
		}
		if (in_array($o['pay_method'], array('stripe', 'paypal'), true) && ($o['stripe_session'] !== '' || $o['pay_ref'] !== ''))
		{
			adp_form(adp_url('verify', array('id' => $o['id'])), false, 'adp_toolbar');
			echo '<span class="adp_help">', adp_t('check_payment_help'), '</span>';
			adp_button('check_payment');
			echo '</form>';
		}
		echo '</div>';
	}
	elseif ($o['state'] === 'paid' && $c && $c['state'] === 'pending_review')
		echo '<div class="adp_notice">', adp_t('waiting_review'), '</div>';
	elseif ($o['state'] === 'paid' && $c && $c['state'] === 'active')
		echo '<div class="adp_notice adp_notice_good">', adp_t('order_live'), '</div>';

	$canInvoice = in_array($o['state'], array('paid', 'refunded'), true) && (int) $o['amount'] > 0;
	if ($canInvoice && ($owner || $context['adp_manage']))
	{
		echo '<div class="windowbg adp_card"><h3>', adp_t('invoice'), '</h3>';
		adp_form(adp_url('billing', array('id' => $o['id'])));
		adp_field(adp_t('bill_to'), '<textarea name="bill_to" rows="3" maxlength="500" class="adp_wide">' . adp_h($o['bill_to']) . '</textarea>', adp_t('bill_to_help'));
		echo '<div class="adp_submit">';
		adp_button('save');
		echo '<a class="button active" href="', adp_url('invoice', array('id' => $o['id'])), '" target="_blank">', adp_t('view_invoice'), '</a></div></form></div>';
	}
	if ($o['pay_method'] === 'comp' && $context['adp_manage'] && $o['note'] !== '')
		echo '<div class="adp_notice">', adp_t('comp'), ': ', adp_h($o['note']), '</div>';
	if ($context['adp_manage'])
		echo '<p><a class="button" href="', adp_h($scripturl . '?action=admin;area=adpro;sa=orders'), '">', adp_t('manage_orders'), '</a></p>';

	echo '</div><aside class="adp_sticky"><div class="windowbg adp_card"><h3>', adp_t('summary'), '</h3><table class="adp_summary">';
	if ($o['pay_method'] === 'comp')
		echo '<tr><td>', $k ? adp_h($k['name']) : adp_t('campaign'), '</td><td>', adp_t('comp'), '</td></tr>';
	else
	{
		echo '<tr><td>', $k ? adp_h($k['name']) : adp_t('campaign'), $k ? '<br><span class="adp_muted adp_small">' . adp_billing_text($k['billing'], $k['quantity']) . '</span>' : '', '</td><td>', adp_money($list, $o['currency']), '</td></tr>';
		if ((int) $o['discount'])
			echo '<tr class="adp_discount"><td>', adp_t('discount'), !empty($context['adp_coupon']['code']) ? ' (' . adp_h($context['adp_coupon']['code']) . ')' : '', '</td><td>&minus;', adp_money($o['discount'], $o['currency']), '</td></tr>';
		echo '<tr class="adp_total"><td>', adp_t('total'), '</td><td>', adp_money($o['amount'], $o['currency']), '</td></tr>';
		foreach ($context['adp_refunds'] as $r)
			echo '<tr><td class="adp_small">', adp_t('refunded'), ' ', timeformat((int) $r['stamp'], false), '</td><td>&minus;', adp_money($r['amount'], $o['currency']), '</td></tr>';
	}
	echo '<tr><td class="adp_small adp_muted">', adp_t('method'), '</td><td class="adp_small">', adp_t('pay_' . $o['pay_method']), '</td></tr></table></div></aside></div></div>';
}

function template_adp_share()
{
	global $context, $modSettings;
	adp_nav('share');
	$s = $context['adp_share'];
	echo '<div class="windowbg adp_card"><p>', sprintf(adp_t('share_intro'), (int) $modSettings['adp_share_percent']), '</p>';
	if ($s)
		echo '<div class="adp_notice', $s['approved'] ? ' adp_notice_good' : '', '">', $s['approved'] ? adp_t('share_live') . ' &middot; ' . number_format((int) $s['impressions']) . ' ' . adp_t('impressions') : adp_t('share_waiting'), '</div>';
	adp_form(adp_url('share'));
	echo '<p><textarea name="html" rows="8" class="adp_wide adp_code" aria-label="', adp_t('html_code'), '">', adp_h($s['html'] ?? ''), '</textarea></p><p class="adp_help">', adp_t('share_help'), '</p>';
	adp_button('save', 'button active');
	echo '</form></div>';
}

/** Printable invoice: a plain HTML page (no forum layout), so it prints and saves as PDF cleanly. */
function template_adp_invoice($o, $k, $c, $refunds)
{
	global $modSettings, $txt, $mbname, $context;
	$cur = $o['currency'];
	$list = (int) $o['list_price'] ?: ((int) $o['amount'] + (int) $o['discount']);
	$rate = (float) str_replace(',', '.', (string) ($modSettings['adp_invoice_tax_rate'] ?? ''));
	$seller = trim((string) ($modSettings['adp_invoice_name'] ?? '')) !== '' ? $modSettings['adp_invoice_name'] : un_htmlspecialchars($mbname);
	$m = function ($n) use ($cur) { return adp_h($cur) . '&nbsp;' . number_format($n / 100, 2); };
	echo '<!DOCTYPE html><html lang="', adp_h($txt['lang_dictionary'] ?? 'en'), '"><head><meta charset="UTF-8"><meta name="robots" content="noindex"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>', adp_t('invoice'), ' ', adp_h(adp_invoice_number($o)), '</title>
<style>
body{font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#222;background:#f4f4f4;margin:0;padding:2em 1em}
.sheet{max-width:46em;margin:0 auto;background:#fff;padding:3em;border-radius:6px;box-shadow:0 2px 12px rgba(0,0,0,.08)}
h1{font-size:1.9em;margin:0;letter-spacing:.02em}.top{display:flex;justify-content:space-between;gap:2em;flex-wrap:wrap;margin-bottom:2.2em}
.meta td{padding:.1em 0 .1em 1.2em}.meta td:first-child{padding-left:0;color:#666}.addr{white-space:pre-line}
.parties{display:flex;gap:3em;flex-wrap:wrap;margin-bottom:2em}.parties h2{font-size:.78em;text-transform:uppercase;letter-spacing:.08em;color:#777;margin:0 0 .3em}
table.lines{width:100%;border-collapse:collapse}table.lines th{text-align:left;font-size:.8em;text-transform:uppercase;letter-spacing:.06em;color:#666;border-bottom:2px solid #222;padding:.5em 0}
table.lines td{padding:.6em 0;border-bottom:1px solid #e3e3e3;vertical-align:top}.r{text-align:right}.total td{font-weight:bold;font-size:1.15em;border-bottom:2px solid #222}
.muted{color:#777;font-size:.9em}.status{display:inline-block;padding:.15em .7em;border-radius:1em;font-size:.8em;font-weight:bold;background:#e5f4e8;color:#24733a}
.status.refunded{background:#fbe5e3;color:#a1291c}.foot{margin-top:2.5em;color:#666;font-size:.9em;white-space:pre-line}.bar{max-width:46em;margin:0 auto 1em;display:flex;justify-content:flex-end;gap:.6em}
.bar button,.bar a{font:inherit;padding:.5em 1.1em;border-radius:5px;border:1px solid #bbb;background:#fff;color:#222;text-decoration:none;cursor:pointer}
@media print{body{background:#fff;padding:0}.sheet{box-shadow:none;padding:0;max-width:none}.bar{display:none}}
</style></head><body>
<div class="bar"><a href="', adp_url('order', array('id' => $o['id'])), '">', adp_t('back_to_order'), '</a><button type="button" onclick="window.print()">', adp_t('print'), '</button></div>
<div class="sheet"><div class="top"><div><h1>', adp_t('invoice'), '</h1><span class="status', $o['state'] === 'refunded' ? ' refunded' : '', '">', adp_t('ostate_' . $o['state']), '</span></div>
<table class="meta"><tr><td>', adp_t('invoice_no'), '</td><td><strong>', adp_h(adp_invoice_number($o)), '</strong></td></tr>
<tr><td>', adp_t('invoice_date'), '</td><td>', adp_h(date('j F Y', (int) $o['paid_at'] ?: (int) $o['created'])), '</td></tr>
<tr><td>', adp_t('order'), '</td><td>#', (int) $o['id'], '</td></tr></table></div>
<div class="parties"><div><h2>', adp_t('invoice_from'), '</h2><strong>', adp_h($seller), '</strong>',
	trim((string) ($modSettings['adp_invoice_address'] ?? '')) !== '' ? '<div class="addr">' . adp_h($modSettings['adp_invoice_address']) . '</div>' : '',
	trim((string) ($modSettings['adp_invoice_tax_id'] ?? '')) !== '' ? '<div>' . adp_t('tax_id') . ': ' . adp_h($modSettings['adp_invoice_tax_id']) . '</div>' : '', '</div>
<div><h2>', adp_t('invoice_to'), '</h2>', trim((string) $o['bill_to']) !== '' ? '<div class="addr">' . adp_h($o['bill_to']) . '</div>' : '<strong>' . adp_h($o['buyer_name']) . '</strong>',
	$o['email'] !== '' ? '<div class="muted">' . adp_h($o['email']) . '</div>' : '', '</div></div>
<table class="lines"><thead><tr><th>', adp_t('description'), '</th><th class="r">', adp_t('amount'), '</th></tr></thead><tbody>
<tr><td>', adp_t('advertising'), ': ', $k ? adp_h($k['name']) : '', $c ? ' &ndash; ' . adp_h($c['name']) : '', '<div class="muted">', $k ? adp_billing_text($k['billing'], $k['quantity']) . ' &middot; ' : '', adp_t('okind_' . $o['kind']), '</div></td><td class="r">', $m($list), '</td></tr>';
	if ((int) $o['discount'])
		echo '<tr><td>', adp_t('discount'), '</td><td class="r">&minus;', $m((int) $o['discount']), '</td></tr>';
	if ($rate > 0)
	{
		// Prices include tax: show the net amount and the tax inside the total.
		$net = (int) round((int) $o['amount'] / (1 + $rate / 100));
		echo '<tr><td class="muted">', adp_t('net'), '</td><td class="r muted">', $m($net), '</td></tr><tr><td class="muted">', sprintf(adp_t('tax_line'), rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.')), '</td><td class="r muted">', $m((int) $o['amount'] - $net), '</td></tr>';
	}
	echo '<tr class="total"><td>', adp_t('total_paid'), '</td><td class="r">', $m((int) $o['amount']), '</td></tr>';
	foreach ($refunds as $r)
		echo '<tr><td>', adp_t('refunded'), ' ', adp_h(date('j M Y', (int) $r['stamp'])), $r['note'] !== '' ? ' <span class="muted">(' . adp_h($r['note']) . ')</span>' : '', '</td><td class="r">&minus;', $m((int) $r['amount']), '</td></tr>';
	echo '</tbody></table><p class="muted">', adp_t('paid_by'), ' ', adp_t('pay_' . $o['pay_method']), $o['capture_ref'] !== '' ? ' &middot; ' . adp_t('reference') . ' ' . adp_h($o['capture_ref']) : '', '</p>';
	if (trim((string) ($modSettings['adp_invoice_footer'] ?? '')) !== '')
		echo '<div class="foot">', adp_h($modSettings['adp_invoice_footer']), '</div>';
	echo '</div></body></html>';
}
