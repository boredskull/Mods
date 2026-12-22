<?php
/**
 * Skull Store 1.2.0 - admin templates (categories, coupons, shipping, reports).
 * The settings page uses SMF's own show_settings template.
 *
 * @package Skull Store
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

function skst_a($key)
{
	global $txt;
	return skst_h($txt['skst_' . $key] ?? $key);
}
function skst_admin_form_open()
{
	global $context;
	echo '<form method="post" accept-charset="UTF-8" action="', skst_h($context['skst_admin_url']), '"><input type="hidden" name="', skst_h($context['session_var']), '" value="', skst_h($context['session_id']), '">';
}
function skst_admin_money($n)
{
	return number_format($n / 100, 2, '.', '');
}

function template_skst_admin_categories()
{
	global $context;
	echo '<div class="cat_bar"><h3 class="catbg">', skst_a('admin_categories'), '</h3></div>
		<table class="table_grid skst_table"><thead><tr class="title_bar"><th>', skst_a('cat_name'), '</th><th>', skst_a('cat_desc'), '</th><th>', skst_a('sort_order'), '</th><th>', skst_a('products'), '</th><th></th></tr></thead><tbody>';
	$rows = $context['skst_rows'];
	$rows[] = array('id' => 0, 'name' => '', 'description' => '', 'sort' => count($rows) + 1, 'products' => '');
	foreach ($rows as $c)
	{
		echo '<tr class="windowbg"><td colspan="5">';
		skst_admin_form_open();
		echo '<input type="hidden" name="id" value="', (int) $c['id'], '">
			<input name="name" maxlength="80" required value="', skst_h($c['name']), '" placeholder="', skst_a('cat_new'), '">
			<input name="description" maxlength="2000" size="50" value="', skst_h($c['description']), '">
			<input type="number" name="sort" value="', (int) $c['sort'], '" class="skst_small">
			<span class="smalltext">', $c['id'] ? (int) $c['products'] . ' ' . skst_a('products') : '', '</span>
			<button class="button" type="submit">', skst_a($c['id'] ? 'save' : 'add_category'), '</button>';
		if ($c['id'])
			echo ' <button class="button" type="submit" name="delete" value="1" onclick="return confirm(', skst_h(json_encode($GLOBALS['txt']['skst_cat_delete_confirm'])), ');">', skst_a('remove'), '</button>';
		echo '</form></td></tr>';
	}
	echo '</tbody></table>';
}

function template_skst_admin_coupons()
{
	global $context, $scripturl;
	$c = $context['skst_edit'];
	echo '<div class="cat_bar"><h3 class="catbg">', skst_a($c ? 'coupon_edit' : 'coupon_new'), '</h3></div><div class="windowbg">';
	skst_admin_form_open();
	echo '<input type="hidden" name="id" value="', (int) ($c['id'] ?? 0), '"><dl class="settings">
		<dt>', skst_a('coupon'), '</dt><dd><input name="code" maxlength="40" required pattern="[A-Za-z0-9_\-]{2,40}" value="', skst_h($c['code'] ?? ''), '"></dd>
		<dt>', skst_a('coupon_kind'), '</dt><dd><select name="kind"><option value="percent"', ($c['kind'] ?? '') === 'percent' ? ' selected' : '', '>', skst_a('coupon_percent'), '</option><option value="fixed"', ($c['kind'] ?? '') === 'fixed' ? ' selected' : '', '>', skst_a('coupon_fixed'), ' (', skst_h($context['skst_currency']), ')</option></select>
			<input name="value" required inputmode="decimal" size="8" value="', $c ? ($c['kind'] === 'fixed' ? skst_admin_money($c['value']) : (int) $c['value']) : '', '"></dd>
		<dt>', skst_a('min_spend'), '</dt><dd><input name="min_spend" inputmode="decimal" size="8" value="', $c && $c['min_spend'] ? skst_admin_money($c['min_spend']) : '', '"></dd>
		<dt>', skst_a('max_uses'), '<br><span class="smalltext">', skst_a('zero_unlimited'), '</span></dt><dd><input type="number" name="max_uses" min="0" value="', (int) ($c['max_uses'] ?? 0), '"></dd>
		<dt>', skst_a('per_member'), '<br><span class="smalltext">', skst_a('zero_unlimited'), '</span></dt><dd><input type="number" name="per_member" min="0" value="', (int) ($c['per_member'] ?? 0), '"></dd>
		<dt>', skst_a('starts'), ' / ', skst_a('expires'), ' (UTC)</dt><dd><input type="date" name="starts" value="', !empty($c['starts']) ? gmdate('Y-m-d', (int) $c['starts']) : '', '"> &ndash; <input type="date" name="expires" value="', !empty($c['expires']) ? gmdate('Y-m-d', (int) $c['expires']) : '', '"></dd>
		<dt>', skst_a('coupon_products'), '<br><span class="smalltext">', skst_a('coupon_products_sub'), '</span></dt><dd><input name="products" size="30" value="', skst_h($c['products'] ?? ''), '"></dd>
		<dt>', skst_a('coupon_categories'), '<br><span class="smalltext">', skst_a('coupon_categories_sub'), '</span></dt><dd>';
	$chosen = skst_csv_ints($c['categories'] ?? '');
	foreach ($context['skst_categories'] as $cat)
		echo '<label><input type="checkbox" name="categories[]" value="', (int) $cat['id'], '"', in_array((int) $cat['id'], $chosen, true) ? ' checked' : '', '> ', skst_h($cat['name']), '</label> ';
	echo '</dd><dt>', skst_a('active'), '</dt><dd><input type="checkbox" name="active"', !$c || $c['active'] ? ' checked' : '', '></dd></dl>
		<button class="button" type="submit">', skst_a('save'), '</button>';
	if ($c)
		echo ' <a class="button" href="', skst_h($scripturl . '?action=admin;area=skullstore;sa=coupons'), '">', skst_a('coupon_new'), '</a>';
	echo '</form></div>
		<table class="table_grid skst_table"><thead><tr class="title_bar"><th>', skst_a('coupon'), '</th><th>', skst_a('coupon_value'), '</th><th>', skst_a('uses'), '</th><th>', skst_a('expires'), '</th><th>', skst_a('active'), '</th><th></th></tr></thead><tbody>';
	foreach ($context['skst_rows'] as $r)
	{
		echo '<tr class="windowbg"><td><code>', skst_h($r['code']), '</code></td><td>', $r['kind'] === 'fixed' ? skst_h($context['skst_currency']) . ' ' . skst_admin_money($r['value']) : (int) $r['value'] . '%', '</td>
			<td>', (int) $r['uses'], $r['max_uses'] ? ' / ' . (int) $r['max_uses'] : '', '</td><td>', $r['expires'] ? gmdate('Y-m-d', (int) $r['expires']) : '&ndash;', '</td><td>', $r['active'] ? '&#10003;' : '', '</td>
			<td><a class="button" href="', skst_h($scripturl . '?action=admin;area=skullstore;sa=coupons;edit=' . (int) $r['id']), '">', skst_a('edit_short'), '</a>';
		if ($r['active'])
		{
			skst_admin_form_open();
			echo '<input type="hidden" name="id" value="', (int) $r['id'], '"><button class="button" type="submit" name="delete" value="1">', skst_a('deactivate'), '</button></form>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
}

function template_skst_admin_shipping()
{
	global $context;
	echo '<div class="cat_bar"><h3 class="catbg">', skst_a('admin_shipping'), '</h3></div><div class="information">', skst_a('shipping_help'), '</div>';
	skst_admin_form_open();
	echo '<table class="table_grid skst_table"><thead><tr class="title_bar"><th>', skst_a('zone'), '</th><th>', skst_a('zone_base'), '</th><th>', skst_a('zone_per_kg'), '</th><th>', skst_a('zone_free_over'), '</th><th>', skst_a('sort_order'), '</th><th>', skst_a('active'), '</th><th>', skst_a('remove'), '</th></tr></thead><tbody>';
	$rows = $context['skst_rows'];
	$rows[] = array('id' => 'new1', 'name' => '', 'base' => 0, 'per_kg' => 0, 'free_over' => 0, 'sort' => count($rows) + 1, 'active' => 1);
	foreach ($rows as $z)
	{
		$n = 'zone[' . skst_h($z['id']) . ']';
		echo '<tr class="windowbg"><td><input name="', $n, '[name]" maxlength="80" value="', skst_h($z['name']), '"', is_numeric($z['id']) ? ' required' : ' placeholder="' . skst_a('zone_new') . '"', '></td>
			<td><input name="', $n, '[base]" inputmode="decimal" size="7" value="', skst_admin_money($z['base']), '"></td>
			<td><input name="', $n, '[per_kg]" inputmode="decimal" size="7" value="', skst_admin_money($z['per_kg']), '"></td>
			<td><input name="', $n, '[free_over]" inputmode="decimal" size="7" value="', skst_admin_money($z['free_over']), '"></td>
			<td><input type="number" name="', $n, '[sort]" value="', (int) $z['sort'], '" class="skst_small"></td>
			<td><input type="checkbox" name="', $n, '[active]"', $z['active'] ? ' checked' : '', '></td>
			<td>', is_numeric($z['id']) ? '<input type="checkbox" name="' . $n . '[delete]">' : '', '</td></tr>';
	}
	echo '</tbody></table><p class="smalltext">', sprintf(skst_a('amounts_in'), skst_h($context['skst_currency'])), '</p><button class="button" type="submit">', skst_a('save'), '</button></form>';
}

function template_skst_admin_reports()
{
	global $context, $scripturl;
	echo '<div class="cat_bar"><h3 class="catbg">', skst_a('admin_reports'), '</h3></div>
		<form method="get" action="', skst_h($scripturl), '" class="windowbg skst_filter"><input type="hidden" name="action" value="admin"><input type="hidden" name="area" value="skullstore"><input type="hidden" name="sa" value="reports">
		<label>', skst_a('from'), ' <input type="date" name="from" value="', skst_h($context['skst_from']), '"></label> <label>', skst_a('to'), ' <input type="date" name="to" value="', skst_h($context['skst_to']), '"></label>
		<button class="button" type="submit">', skst_a('filter'), '</button>
		<button class="button" type="submit" name="export" value="orders">', skst_a('export_orders'), '</button>
		<button class="button" type="submit" name="export" value="lines">', skst_a('export_lines'), '</button></form>';
	if (!$context['skst_summary'])
		echo '<p class="information">', skst_a('no_sales'), '</p>';
	foreach ($context['skst_summary'] as $cur => $s)
	{
		echo '<div class="title_bar"><h4 class="titlebg">', skst_h($cur), '</h4></div><div class="skst_stats windowbg">';
		foreach (array('orders', 'gross', 'discount', 'shipping', 'tax', 'refunded', 'net') as $k)
			echo '<div class="skst_stat"><span class="skst_stat_value">', $k === 'orders' ? (int) $s[$k] : skst_admin_money($s[$k]), '</span><span class="skst_stat_label">', skst_a('stat_' . $k), '</span></div>';
		echo '</div><table class="table_grid skst_table"><thead><tr class="title_bar"><th>', skst_a('month'), '</th><th>', skst_a('stat_net'), '</th></tr></thead><tbody>';
		foreach ($context['skst_months'][$cur] as $m => $v)
			echo '<tr class="windowbg"><td>', skst_h($m), '</td><td class="skst_num">', skst_admin_money($v), '</td></tr>';
		echo '</tbody></table>';
	}
	if ($context['skst_top'])
	{
		echo '<div class="title_bar"><h4 class="titlebg">', skst_a('top_products'), '</h4></div><table class="table_grid skst_table"><thead><tr class="title_bar"><th>', skst_a('item'), '</th><th>', skst_a('qty'), '</th><th>', skst_a('revenue'), '</th></tr></thead><tbody>';
		foreach ($context['skst_top'] as $t)
			echo '<tr class="windowbg"><td><a href="', skst_h($scripturl . '?action=skullstore;sa=product;id=' . (int) $t['product_id']), '">', skst_h($t['title']), '</a></td><td>', (int) $t['qty'], '</td><td class="skst_num">', skst_h($t['currency']), ' ', skst_admin_money((int) $t['revenue']), '</td></tr>';
		echo '</tbody></table>';
	}
	if ($context['skst_low'])
	{
		echo '<div class="title_bar"><h4 class="titlebg">', skst_a('low_queue'), '</h4></div><ul class="windowbg">';
		foreach ($context['skst_low'] as $p)
			echo '<li><a href="', skst_h($scripturl . '?action=skullstore;sa=edit;id=' . (int) $p['id']), '">', skst_h($p['title']), '</a> &ndash; ', $p['options'] ? skst_h(implode(', ', $p['options'])) : (int) $p['stock'], '</li>';
		echo '</ul>';
	}
}
