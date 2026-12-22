<?php
/**
 * Skull Store 1.2.0 - storefront templates. Styling lives in css/skullstore.css.
 *
 * @package Skull Store
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

/* ----- template helpers ----- */

function skst_t($key)
{
	global $txt;
	return skst_h($txt['skst_' . $key] ?? $key);
}
function skst_money($n, $currency)
{
	return skst_h($currency) . '&nbsp;' . number_format($n / 100, 2);
}
function skst_url($page, $args = array())
{
	global $scripturl;
	return skst_h($scripturl . '?' . http_build_query(array('action' => 'skullstore', 'sa' => $page) + $args, '', ';'));
}
function skst_link($page, $label, $args = array(), $class = 'button')
{
	echo '<a class="', $class, '" href="', skst_url($page, $args), '">', skst_t($label), '</a> ';
}
function skst_form($page, $id = 0, $upload = false, $class = '')
{
	global $context;
	echo '<form method="post" accept-charset="UTF-8" action="', skst_url($page, $id ? array('id' => $id) : array()), '"', $upload ? ' enctype="multipart/form-data"' : '', $class !== '' ? ' class="' . $class . '"' : '', '>',
		'<input type="hidden" name="', skst_h($context['session_var']), '" value="', skst_h($context['session_id']), '">';
}
function skst_hidden($key, $value)
{
	echo '<input type="hidden" name="', skst_h($key), '" value="', skst_h($value), '">';
}
function skst_submit($label, $class = 'button')
{
	echo '<button type="submit" class="', $class, '">', skst_t($label), '</button>';
}
function skst_stars($avg, $n = null)
{
	$full = (int) round($avg);
	$out = '<span class="skst_stars" title="' . number_format($avg, 1) . ' / 5">' . str_repeat('&#9733;', $full) . '<span class="skst_stars_off">' . str_repeat('&#9733;', 5 - $full) . '</span></span>';
	if ($n !== null)
		$out .= ' <span class="smalltext">(' . (int) $n . ')</span>';
	return $out;
}
function skst_nav()
{
	global $context, $user_info;
	echo '<div class="cat_bar"><h3 class="catbg">', skst_h(skst_shop_name()), '</h3></div><nav class="skst_nav">';
	skst_link('catalog', 'catalog');
	if ($context['skst_buy'])
		echo '<a class="button" href="', skst_url('cart'), '">', skst_t('cart'), $context['skst_cart_count'] ? ' <span class="amt">' . (int) $context['skst_cart_count'] . '</span>' : '', '</a> ';
	if (!$user_info['is_guest'])
	{
		skst_link('saved', 'saved');
		skst_link('orders', 'orders');
	}
	if ($context['skst_manage'])
	{
		skst_link('manage', 'manage');
		skst_link('queue', 'queue');
	}
	echo '</nav>';
}
function skst_pager($page)
{
	global $context;
	$args = array();
	foreach (array('q', 'category', 'low', 'state', 'sort', 'find') as $key)
		if (isset($_GET[$key]))
			$args[$key] = skst_get($key);
	$start = $context['skst_start'];
	echo '<div class="skst_pager">';
	if ($start)
		skst_link($page, 'prev', $args + array('start' => max(0, $start - 30)));
	if (count($context['skst_rows']) > 30)
		skst_link($page, 'next', $args + array('start' => $start + 30));
	echo '</div>';
}
function skst_inventory($p)
{
	if (!$p['active'])
		return '<span class="skst_badge skst_badge_off">' . skst_t('archived') . '</span>';
	if ((int) $p['stock'] === 0)
		return '<span class="skst_badge skst_badge_out">' . skst_t('sold_out') . '</span>';
	return (int) $p['stock'] < 0 ? '<span class="skst_badge skst_badge_ok">' . skst_t('available') . '</span>' : '<span class="skst_badge">' . sprintf(skst_t('units'), (int) $p['stock']) . '</span>';
}
function skst_price_label($p)
{
	if (!isset($p['min_price']))
		return skst_money($p['price'], $p['currency']);
	return ((int) $p['min_price'] !== (int) $p['max_price'] ? skst_t('from') . ' ' : '') . skst_money($p['min_price'], $p['currency']) . skst_was($p, (int) $p['max_price']);
}
/** The old price, crossed out, while it is higher than anything the buyer could pay now. */
function skst_was($p, $highest)
{
	return (int) ($p['was_price'] ?? 0) > $highest ? ' <s class="skst_was"><span class="skst_sr">' . skst_t('was') . ' </span>' . skst_money($p['was_price'], $p['currency']) . '</s>' : '';
}
function skst_small_url($image)
{
	return skst_url('image', array('size' => 's', 'id' => $image));
}
function skst_totals($o, $currency)
{
	global $modSettings;
	$label = skst_h($modSettings['skst_tax_label'] ?? 'VAT');
	echo '<dl class="skst_totals"><dt>', skst_t('subtotal'), '</dt><dd>', skst_money($o['subtotal'], $currency), '</dd>';
	if ((int) $o['discount'])
		echo '<dt>', skst_t('discount'), '</dt><dd>&minus;', skst_money($o['discount'], $currency), '</dd>';
	if ((int) $o['shipping'] || (isset($o['delivery']) && $o['delivery'] === 'ship'))
		echo '<dt>', skst_t('shipping'), '</dt><dd>', skst_money($o['shipping'], $currency), '</dd>';
	if ((int) $o['tax'])
		echo '<dt>', $label, (int) $o['tax_inclusive'] ? ' ' . skst_t('included') : '', '</dt><dd>', skst_money($o['tax'], $currency), '</dd>';
	echo '<dt class="skst_total">', skst_t('total'), '</dt><dd class="skst_total">', skst_money($o['total'], $currency), '</dd>';
	if (!empty($o['refunded']))
		echo '<dt>', skst_t('refunded'), '</dt><dd>&minus;', skst_money($o['refunded'], $currency), '</dd>';
	echo '</dl>';
}

/* ----- catalogue ----- */

function template_skst_catalog()
{
	skst_listing(false);
}
function template_skst_manage()
{
	skst_listing(true);
}
function skst_listing($manage)
{
	global $context, $scripturl;
	skst_nav();
	$page = $manage ? 'manage' : 'catalog';
	if ($manage)
	{
		echo '<div class="skst_toolbar">';
		skst_link('edit', 'new');
		skst_link('manage', 'low_queue', array('low' => 1));
		echo '<a class="button" href="', skst_h($scripturl . '?action=admin;area=skullstore'), '">', skst_t('admin_link'), '</a></div>';
	}
	echo '<form class="skst_filter roundframe" method="get" action="', skst_h($scripturl), '">';
	skst_hidden('action', 'skullstore');
	skst_hidden('sa', $page);
	if ($manage && isset($_GET['low']))
		skst_hidden('low', 1);
	echo '<label>', skst_t('search'), ' <input type="search" name="q" value="', skst_h(skst_get('q')), '"></label>
		<label>', skst_t('category'), ' <select name="category"><option value="0">', skst_t('all'), '</option>';
	foreach ($context['skst_categories'] as $c)
		echo '<option value="', (int) $c['id'], '"', (int) $c['id'] === $context['skst_category'] ? ' selected' : '', '>', skst_h($c['name']), '</option>';
	echo '</select></label> <label>', skst_t('sort'), ' <select name="sort">';
	foreach (array('new', 'price_asc', 'price_desc', 'name', 'rating') as $s)
		echo '<option value="', $s, '"', $context['skst_sort'] === $s ? ' selected' : '', '>', skst_t('sort_' . $s), '</option>';
	echo '</select></label> ';
	skst_submit('filter');
	echo '</form>';
	if (!empty($context['skst_category_row']['description']))
		echo '<div class="information">', skst_rich($context['skst_category_row']['description']), '</div>';
	if (!empty($context['skst_featured']))
	{
		echo '<h3 class="skst_heading">', skst_t('featured'), '</h3><div class="skst_grid skst_grid_featured">';
		foreach ($context['skst_featured'] as $p)
			skst_card($p, false);
		echo '</div>';
	}
	if (!$context['skst_rows'])
		echo '<p class="information">', skst_t('empty_products'), '</p>';
	echo '<div class="skst_grid">';
	foreach (array_slice($context['skst_rows'], 0, 30) as $p)
		skst_card($p, $manage);
	echo '</div>';
	skst_pager($page);
}
function skst_card($p, $manage)
{
	echo '<article class="skst_card windowbg">';
	if ($p['image_id'])
		echo '<a class="skst_card_img" href="', skst_url('product', array('id' => $p['id'])), '"><img loading="lazy" alt="" src="', skst_small_url($p['image_id']), '"></a>';
	echo '<h4><a href="', skst_url('product', array('id' => $p['id'])), '">', skst_h($p['title']), '</a></h4>
		<p class="skst_meta">', skst_t($p['kind']), (int) $p['reviews'] ? ' &middot; ' . skst_stars((float) $p['rating'], (int) $p['reviews']) : '', '</p>
		<p><span class="skst_price">', skst_price_label($p), '</span> ', skst_inventory($p), $p['featured'] && $manage ? ' <span class="skst_badge">' . skst_t('featured') . '</span>' : '', '</p>';
	if ($manage)
	{
		echo '<p>';
		skst_link('edit', 'edit', array('id' => $p['id']));
		echo '</p>';
	}
	echo '</article>';
}

function template_skst_product()
{
	global $context, $scripturl, $txt;
	skst_nav();
	$p = $context['skst_product'];
	echo '<article class="skst_product roundframe"><div class="skst_product_cols"><div class="skst_gallery">';
	if ($context['skst_images'])
	{
		$first = $context['skst_images'][0];
		echo '<a href="', skst_url('image', array('id' => $first['id'])), '" target="_blank" rel="noopener" id="skst_main_link"><img class="skst_gallery_main" id="skst_main_img" alt="', skst_h($p['title']), '" src="', skst_url('image', array('id' => $first['id'])), '"></a>';
		if (count($context['skst_images']) > 1)
		{
			echo '<div class="skst_thumbs">';
			foreach ($context['skst_images'] as $n => $img)
				echo '<a href="', skst_url('image', array('id' => $img['id'])), '" class="skst_thumb', $n ? '' : ' skst_thumb_on', '"><img loading="lazy" alt="', skst_t('image'), ' ', $n + 1, '" src="', skst_small_url($img['id']), '"></a>';
			echo '</div>
			<script>
				document.querySelectorAll(".skst_thumb").forEach(function (a) {
					a.addEventListener("click", function (e) {
						e.preventDefault();
						document.getElementById("skst_main_img").src = a.href;
						document.getElementById("skst_main_link").href = a.href;
						document.querySelectorAll(".skst_thumb").forEach(function (b) { b.classList.toggle("skst_thumb_on", b === a); });
					});
				});
			</script>';
		}
	}
	echo '</div><div class="skst_buybox"><h2 class="skst_title">', skst_h($p['title']), '</h2><p class="skst_meta">';
	if ($context['skst_category_row'])
		echo '<a href="', skst_url('catalog', array('category' => $context['skst_category_row']['id'])), '">', skst_h($context['skst_category_row']['name']), '</a> &middot; ';
	echo skst_t($p['kind']);
	if (!empty($context['skst_rating']['n']))
		echo ' &middot; ', skst_stars($context['skst_rating']['avg'], $context['skst_rating']['n']);
	echo '</p>';
	$stockRow = $p;
	if ($context['skst_variants'])
	{
		$stockRow['stock'] = 0;
		foreach ($context['skst_variants'] as $v)
			$stockRow['stock'] = ((int) $stockRow['stock'] < 0 || (int) $v['stock'] < 0) ? -1 : (int) $stockRow['stock'] + (int) $v['stock'];
	}
	$lo = min($context['skst_prices']);
	$hi = max($context['skst_prices']);
	$base = ($lo === $hi ? '' : skst_t('from') . ' ') . skst_money($lo, $p['currency']);
	echo '<p><span class="skst_price skst_price_big" id="skst_price" data-base="', skst_h(html_entity_decode($base, ENT_QUOTES, 'UTF-8')), '">', $base, '</span> ', skst_was($p, $hi), ' ', skst_inventory($stockRow), '</p>';
	if ($p['kind'] === 'group' && $context['skst_group_name'] !== '')
		echo '<p class="information">', sprintf((int) $p['group_days'] ? skst_t('group_for_days') : skst_t('group_forever'), skst_person($context['skst_group_name']), (int) $p['group_days']), '</p>';
	if ($context['skst_can_buy_this'] && (int) $stockRow['stock'] !== 0)
	{
		skst_form('cartchange', $p['id'], false, 'skst_addform');
		skst_hidden('add', 1);
		if ($context['skst_variants'])
		{
			echo '<label>', skst_t('option'), ' <select name="variant" required><option value="">', skst_t('choose'), '</option>';
			foreach ($context['skst_variants'] as $v)
			{
				$price = (int) $v['price'] >= 0 ? (int) $v['price'] : (int) $p['price'];
				echo '<option value="', (int) $v['id'], '" data-price="', skst_h(html_entity_decode(skst_money($price, $p['currency']), ENT_QUOTES, 'UTF-8')), '"', (int) $v['stock'] === 0 ? ' disabled' : '', '>', skst_h($v['label']), ' &ndash; ', skst_money($price, $p['currency']), (int) $v['stock'] === 0 ? ' (' . skst_t('sold_out') . ')' : ((int) $v['stock'] > 0 ? ' &middot; ' . sprintf(skst_t('units'), (int) $v['stock']) : ''), '</option>';
			}
			echo '</select></label>
			<script>
				document.querySelector(".skst_addform select[name=variant]").addEventListener("change", function () {
					var o = this.options[this.selectedIndex], el = document.getElementById("skst_price");
					el.textContent = o.dataset.price || el.dataset.base;
				});
			</script> ';
		}
		if ($p['kind'] !== 'group')
			echo '<label>', skst_t('qty'), ' <input type="number" name="qty" min="1" max="99" value="1" required></label> ';
		else
			skst_hidden('qty', 1);
		skst_submit('add', 'button active');
		echo '</form>';
	}
	elseif ($context['skst_buy'] && $p['active'] && !$context['skst_can_buy_this'])
		echo '<p class="noticebox">', skst_t('not_allowed'), '</p>';
	elseif ($context['skst_guest_prompt'] && $p['active'])
		echo '<p class="information">', sprintf($GLOBALS['txt']['skst_guest_buy'], skst_h($scripturl . '?action=login'), skst_h($scripturl . '?action=signup')), '</p>';
	if (!$GLOBALS['user_info']['is_guest'] && $p['active'])
	{
		skst_form('bookmark', $p['id'], false, 'skst_inline');
		if ($context['skst_saved'])
		{
			skst_hidden('remove', 1);
			skst_submit('unsave');
		}
		else
			skst_submit('bookmark');
		echo '</form>';
	}
	if ($context['skst_manage'])
	{
		skst_link('edit', 'edit', array('id' => $p['id']));
		echo '<p class="smalltext">', skst_t('bbc_hint'), ' <code>[product]', (int) $p['id'], '[/product]</code></p>';
	}
	echo '</div></div>';
	if ($p['body'] !== '')
		echo '<div class="skst_body">', skst_rich($p['body']), '</div>';
	echo '</article>';

	if ($context['skst_reviews_on'])
	{
		echo '<section class="skst_reviews"><div class="title_bar"><h4 class="titlebg">', skst_t('reviews_title'), '</h4></div>';
		if (!$context['skst_reviews'])
			echo '<p class="windowbg">', skst_t('no_reviews'), '</p>';
		foreach ($context['skst_reviews'] as $r)
		{
			echo '<div class="windowbg skst_review">', skst_stars((int) $r['rating']), ' <strong><a href="', skst_h($scripturl . '?action=profile;u=' . (int) $r['member']), '">', skst_person($r['member_name']), '</a></strong>
				<span class="smalltext">', timeformat((int) $r['stamp']), ' &middot; ', skst_t('verified'), '</span>', !(int) $r['approved'] ? ' <span class="skst_badge skst_badge_off">' . skst_t('awaiting_approval') . '</span>' : '';
			if ($r['body'] !== '')
				echo '<p>', nl2br(skst_h($r['body'])), '</p>';
			if ($context['skst_manage'])
			{
				foreach ((int) $r['approved'] ? array('delete') : array('approve', 'delete') as $do)
				{
					skst_form('reviewmod', $p['id'], false, 'skst_inline');
					skst_hidden('review', $r['id']);
					skst_hidden('do', $do);
					skst_submit('review_' . $do, 'button');
					echo '</form>';
				}
			}
			echo '</div>';
		}
		if ($context['skst_can_review'])
		{
			$mine = $context['skst_my_review'];
			echo '<div class="roundframe">';
			skst_form('rate', $p['id']);
			echo '<h4>', $mine ? skst_t('edit_review') : skst_t('write_review'), '</h4><p><label>', skst_t('rating'), ' <select name="rating">';
			for ($i = 5; $i >= 1; $i--)
				echo '<option value="', $i, '"', (int) ($mine['rating'] ?? 5) === $i ? ' selected' : '', '>', str_repeat('&#9733;', $i), '</option>';
			echo '</select></label></p><p><textarea name="body" rows="4" maxlength="2000" class="skst_wide">', skst_h($mine['body'] ?? ''), '</textarea></p>';
			skst_submit('save_review');
			echo '</form></div>';
		}
		echo '</section>';
	}
}

/* ----- product editor ----- */

function template_skst_edit()
{
	global $context, $modSettings;
	skst_nav();
	$p = $context['skst_product'];
	$cur = skst_h($p['currency'] ?? $modSettings['skst_currency'] ?? 'GBP');
	$kind = $p['kind'] ?? '';
	echo '<div class="roundframe skst_editor"><h2>', skst_t($p ? 'edit' : 'new'), '</h2>';
	skst_form('save', $p['id'] ?? 0, true);
	skst_hidden('revision', $p['revision'] ?? 0);
	echo '<fieldset><legend>', skst_t('section_basics'), '</legend>
		<p><label>', skst_t('title'), ' <input name="title" maxlength="120" value="', skst_h($p['title'] ?? ''), '" required class="skst_wide"></label></p>
		<p><label>', skst_t('category'), ' <select name="category_id"><option value="0">', skst_t('none'), '</option>';
	foreach ($context['skst_categories'] as $c)
		echo '<option value="', (int) $c['id'], '"', (int) ($p['category_id'] ?? 0) === (int) $c['id'] ? ' selected' : '', '>', skst_h($c['name']), '</option>';
	echo '</select></label></p>
		<p><label>', skst_t('body'), !empty($modSettings['skst_bbc']) ? ' <span class="smalltext">(' . skst_t('bbc_allowed') . ')</span>' : '', '<br><textarea name="body" rows="7" maxlength="20000" class="skst_wide">', skst_h($p['body'] ?? ''), '</textarea></label></p>';
	if ($p)
		echo '<p>', skst_t('kind'), ': <strong>', skst_t($kind), '</strong></p>';
	else
		echo '<p><label>', skst_t('kind'), ' <select name="kind" id="skst_kind"><option value="physical">', skst_t('physical'), '</option><option value="digital">', skst_t('digital'), '</option><option value="group">', skst_t('group'), '</option></select></label>
			<span class="smalltext">', skst_t('kind_fixed'), '</span></p>';
	echo '<p><label>', skst_t('price'), ' (', $cur, ') <input required name="price" inputmode="decimal" pattern="[0-9]{1,6}(\.[0-9]{1,2})?" value="', number_format(($p['price'] ?? 0) / 100, 2, '.', ''), '"></label>
		<label>', skst_t('was_price'), ' (', $cur, ') <input name="was_price" inputmode="decimal" size="8" value="', !empty($p['was_price']) ? number_format($p['was_price'] / 100, 2, '.', '') : '', '"></label>
		<label>', skst_t('inventory'), ' <input required type="number" name="stock" min="-1" max="999999" value="', (int) ($p['stock'] ?? -1), '"></label></p>
		<p><label>', skst_t('product_tax_rate'), ' <input name="tax_rate" inputmode="decimal" size="6" value="', isset($p['tax_rate']) && (int) $p['tax_rate'] >= 0 ? rtrim(rtrim(number_format($p['tax_rate'] / 100, 2, '.', ''), '0'), '.') : '', '"> %</label></p>
		<p><label><input type="checkbox" name="active"', !$p || $p['active'] ? ' checked' : '', '> ', skst_t('active'), '</label>
		<label><input type="checkbox" name="featured"', !empty($p['featured']) ? ' checked' : '', '> ', skst_t('featured'), '</label></p></fieldset>';

	if (!$p || $kind === 'physical')
		echo '<fieldset class="skst_kind_physical"><legend>', skst_t('section_shipping'), '</legend>
			<p><label>', skst_t('weight'), ' <input type="number" name="weight" min="0" max="9999999" value="', (int) ($p['weight'] ?? 0), '"> g</label>
			<label>', skst_t('ship_extra'), ' (', $cur, ') <input name="ship_extra" inputmode="decimal" value="', number_format(($p['ship_extra'] ?? 0) / 100, 2, '.', ''), '"></label></p></fieldset>';

	if (!$p || $kind === 'digital')
	{
		echo '<fieldset class="skst_kind_digital"><legend>', skst_t('section_download'), '</legend>';
		if (!empty($context['skst_asset']))
			echo '<p>', skst_t('current_file'), ': <strong>', skst_h($context['skst_asset']['name']), '</strong> (', round($context['skst_asset']['size'] / 1048576, 2), ' MB, ', skst_t('version'), ' ', (int) $context['skst_asset']['version'], ')</p>';
		echo '<p><label>', sprintf(skst_t('asset'), (int) ($modSettings['skst_max_upload'] ?? 50)), ' <input type="file" name="asset"></label></p>
			<p><label><input type="checkbox" name="file_updates"', !empty($p['file_updates']) ? ' checked' : '', '> ', skst_t('file_updates'), '</label></p>
			<p><label><input type="checkbox" name="licensing"', !empty($p['licensing']) ? ' checked' : '', '> ', skst_t('licensing'), '</label></p>
			<p><label>', skst_t('download_cap'), ' <input type="number" name="download_cap" min="0" max="999" value="', (int) ($p['download_cap'] ?? 0), '"></label></p></fieldset>';
	}

	if (!$p || $kind === 'group')
	{
		echo '<fieldset class="skst_kind_group"><legend>', skst_t('section_group'), '</legend><p><label>', skst_t('group_id'), ' <select name="group_id"><option value="0">', skst_t('choose'), '</option>';
		foreach ($context['skst_groups'] as $g)
			echo '<option value="', (int) $g['id_group'], '"', (int) ($p['group_id'] ?? 0) === (int) $g['id_group'] ? ' selected' : '', '>', skst_person($g['group_name']), '</option>';
		echo '</select></label> <label>', skst_t('group_days'), ' <input type="number" name="group_days" min="0" max="9999" value="', (int) ($p['group_days'] ?? 30), '"></label></p>
			<p class="smalltext">', skst_t('group_help'), '</p></fieldset>';
	}

	echo '<fieldset><legend>', skst_t('section_images'), '</legend>';
	foreach ($context['skst_images'] as $img)
		echo '<label class="skst_thumb_edit"><img alt="" src="', skst_small_url($img['id']), '"><br><input type="checkbox" name="remove_image[]" value="', (int) $img['id'], '"> ', skst_t('remove'), '</label>';
	echo '<p><label>', skst_t('photo'), ' <input type="file" name="images[]" multiple accept="image/png,image/jpeg,image/gif,image/webp"></label></p></fieldset>';

	if (!$p || $kind !== 'group')
	{
		echo '<fieldset class="skst_kind_variants"><legend>', skst_t('section_variants'), '</legend><p class="smalltext">', skst_t('variants_help'), '</p>
			<table class="table_grid skst_table"><thead><tr class="title_bar"><th>', skst_t('variant_label'), '</th><th>', skst_t('price'), ' (', $cur, ')</th><th>', skst_t('inventory'), '</th><th>', skst_t('sort_order'), '</th><th>', skst_t('active'), '</th><th>', skst_t('remove'), '</th></tr></thead><tbody>';
		$rows = $context['skst_variants'];
		for ($i = 1; $i <= 3; $i++)
			$rows[] = array('id' => 'new' . $i, 'label' => '', 'price' => -1, 'stock' => -1, 'sort' => 0, 'active' => 1);
		foreach ($rows as $v)
		{
			$n = 'variant[' . skst_h($v['id']) . ']';
			echo '<tr class="windowbg"><td><input name="', $n, '[label]" maxlength="80" value="', skst_h($v['label']), '"></td>
				<td><input name="', $n, '[price]" inputmode="decimal" size="8" value="', (int) $v['price'] >= 0 ? number_format($v['price'] / 100, 2, '.', '') : '', '" placeholder="', skst_t('inherit'), '"></td>
				<td><input type="number" name="', $n, '[stock]" min="-1" max="999999" value="', (int) $v['stock'], '"></td>
				<td><input type="number" name="', $n, '[sort]" value="', (int) $v['sort'], '" size="3"></td>
				<td><input type="checkbox" name="', $n, '[active]"', (int) $v['active'] ? ' checked' : '', '></td>
				<td>', is_int($v['id']) || ctype_digit((string) $v['id']) ? '<input type="checkbox" name="' . $n . '[delete]">' : '', '</td></tr>';
		}
		echo '</tbody></table></fieldset>';
	}

	echo '<fieldset><legend>', skst_t('section_access'), '</legend><p class="smalltext">', skst_t('allowed_help'), '</p><p class="skst_checks">';
	$allowed = skst_csv_ints($p['allowed_groups'] ?? '');
	foreach ($context['skst_all_groups'] as $g)
		echo '<label><input type="checkbox" name="allowed_groups[]" value="', (int) $g['id_group'], '"', in_array((int) $g['id_group'], $allowed, true) ? ' checked' : '', '> ', skst_h((int) $g['id_group'] === 0 ? $GLOBALS['txt']['skst_regular_members'] : skst_plain($g['group_name'])), '</label> ';
	echo '</p></fieldset>';
	skst_submit('save', 'button active');
	echo '</form>';
	if (!empty($context['skst_can_remove']))
	{
		skst_form('remove', $p['id']);
		echo '<button type="submit" class="button you_sure" data-confirm="', skst_t('remove_product_confirm'), '">', skst_t('remove_product'), '</button> <span class="smalltext">', skst_t('remove_product_help'), '</span></form>';
	}
	echo '</div>';
	if (!$p)
		echo '
	<script>
		(function () {
			var kind = document.getElementById("skst_kind");
			function show() {
				var k = kind.value;
				document.querySelector(".skst_kind_physical").hidden = k !== "physical";
				document.querySelector(".skst_kind_digital").hidden = k !== "digital";
				document.querySelector(".skst_kind_group").hidden = k !== "group";
				document.querySelector(".skst_kind_variants").hidden = k === "group";
			}
			kind.addEventListener("change", show);
			show();
		})();
	</script>';
}

/* ----- cart, review ----- */

function template_skst_cart()
{
	global $context;
	skst_nav();
	$q = $context['skst_quote'];
	$f = $context['skst_form'];
	if (!$q['items'])
	{
		echo '<p class="information">', skst_t('empty_cart'), '</p>';
		return;
	}
	echo '<table class="table_grid skst_table"><thead><tr class="title_bar"><th>', skst_t('item'), '</th><th>', skst_t('price'), '</th><th>', skst_t('cart_qty'), '</th><th>', skst_t('line_total'), '</th></tr></thead><tbody>';
	foreach ($q['items'] as $it)
	{
		$p = $it['product'];
		echo '<tr class="windowbg"><td><a href="', skst_url('product', array('id' => $p['id'])), '">', skst_h($p['title']), '</a>', $it['variant'] ? ' &ndash; ' . skst_h($it['variant']['label']) : '', '<br>', skst_inventory(array('active' => $p['active'], 'stock' => $it['stock'])), '</td>
			<td>', skst_money($it['unit'], $p['currency']), '</td><td>';
		skst_form('cartchange', $p['id'], false, 'skst_inline');
		skst_hidden('variant', (int) ($it['variant']['id'] ?? 0));
		if ($p['kind'] === 'group')
			echo '<select name="qty"><option value="1">1</option><option value="0">', skst_t('remove'), '</option></select> ';
		else
			echo '<input required type="number" name="qty" min="0" max="99" value="', (int) $it['qty'], '"> ';
		skst_submit('update');
		echo '</form></td><td>', skst_money($it['amount'], $p['currency']), '</td></tr>';
	}
	echo '</tbody></table>';
	if (!empty($context['skst_form_error']) && $context['skst_form_error'] !== $q['problem'])
		echo '<p class="errorbox" role="alert">', skst_t($context['skst_form_error']), '</p>';
	if ($q['problem'])
	{
		echo '<p class="errorbox">', skst_t($q['problem']), '</p>';
		return;
	}
	echo '<div class="roundframe skst_checkout"><h3>', skst_t('subtotal'), ' ', skst_money($q['subtotal'], $q['currency']), '</h3>';
	skst_form('review');
	if ($q['physical'])
	{
		echo '<p><label>', skst_t('delivery'), ' <select name="delivery" id="skst_delivery">';
		if ($q['zones'])
			echo '<option value="ship"', $f['delivery'] === 'ship' ? ' selected' : '', '>', skst_t('ship'), '</option>';
		if ($q['pickup'])
			echo '<option value="collect"', $f['delivery'] === 'collect' ? ' selected' : '', '>', skst_t('collect'), '</option>';
		echo '</select></label>';
		if ($q['zones'])
		{
			echo ' <label class="skst_ship_only">', skst_t('zone'), ' <select name="zone">';
			foreach ($q['zones'] as $z)
			{
				$bits = array(skst_money($z['base'], $q['currency']));
				if ((int) $z['per_kg'])
					$bits[] = '+ ' . skst_money($z['per_kg'], $q['currency']) . '/kg';
				if ((int) $z['free_over'])
					$bits[] = sprintf(skst_t('free_over'), skst_money($z['free_over'], $q['currency']));
				echo '<option value="', (int) $z['id'], '"', (int) $z['id'] === (int) $f['zone'] ? ' selected' : '', '>', skst_h($z['name']), ' (', implode(', ', $bits), ')</option>';
			}
			echo '</select></label>';
		}
		echo '</p>';
		if ($q['zones'])
			echo '<p class="skst_ship_only"><label>', skst_t('destination'), '<br><textarea name="destination" rows="4" maxlength="1000" class="skst_wide" autocomplete="shipping street-address">', skst_h($f['address']), '</textarea></label></p>
			<script>
				(function () {
					var d = document.getElementById("skst_delivery");
					function show() { document.querySelectorAll(".skst_ship_only").forEach(function (e) { e.hidden = d.value !== "ship"; }); }
					d.addEventListener("change", show);
					show();
				})();
			</script>';
	}
	echo '<p><label>', skst_t('buyer_note'), '<br><textarea name="note" rows="2" maxlength="500" class="skst_wide" placeholder="', skst_t('buyer_note_hint'), '">', skst_h($f['note']), '</textarea></label></p>
		<p><label>', skst_t('coupon'), ' <input name="coupon" maxlength="40" autocomplete="off" value="', skst_h($f['code']), '"></label></p>
		<p><label>', skst_t('method'), ' <select name="method">';
	foreach ($context['skst_methods'] as $m)
		echo '<option value="', $m, '"', $f['method'] === $m ? ' selected' : '', '>', skst_t($m), '</option>';
	echo '</select></label></p>';
	skst_submit('review', 'button active');
	echo '</form></div>';
}

function template_skst_review()
{
	global $context, $modSettings;
	skst_nav();
	$q = $context['skst_quote'];
	$s = $context['skst_selection'];
	$pr = $context['skst_priced'];
	echo '<section class="roundframe skst_review_page"><h2>', skst_t('review'), '</h2><ul class="skst_lines">';
	foreach ($q['items'] as $i => $it)
		echo '<li>', (int) $it['qty'], ' &times; ', skst_h($it['product']['title']), $it['variant'] ? ' &ndash; ' . skst_h($it['variant']['label']) : '', ' &middot; ', skst_money($it['amount'], $q['currency']),
			$pr['lines'][$i]['discount'] ? ' <span class="smalltext">(&minus;' . skst_money($pr['lines'][$i]['discount'], $q['currency']) . ')</span>' : '', '</li>';
	echo '</ul><p>', skst_t($s['delivery']), $s['zone'] ? ' &middot; ' . skst_h($s['zone']['name']) : '', ' &middot; ', skst_t($pr['total'] ? $s['method'] : 'free'), $s['code'] !== '' ? ' &middot; ' . skst_t('coupon') . ' ' . skst_h($s['code']) : '', '</p>';
	if ($s['address'] !== '')
		echo '<p class="skst_address">', nl2br(skst_h($s['address'])), '</p>';
	if ($s['note'] !== '')
		echo '<p><strong>', skst_t('buyer_note'), ':</strong> ', nl2br(skst_h($s['note'])), '</p>';
	skst_totals($pr + array('subtotal' => $q['subtotal'], 'delivery' => $s['delivery']), $q['currency']);
	skst_form('checkout');
	skst_hidden('ticket', $_SESSION['skst_ticket']);
	if (trim((string) ($modSettings['skst_terms'] ?? '')) !== '')
		echo '<div class="skst_terms">', skst_rich($modSettings['skst_terms']), '</div><p><label><input type="checkbox" name="terms" value="1" required> ', skst_t('agree_terms'), '</label></p>';
	skst_submit('place', 'button active');
	echo ' <a class="button" href="', skst_url('cart'), '">', skst_t('back_to_cart'), '</a></form></section>';
}

/* ----- orders ----- */

function template_skst_orders()
{
	skst_orders_list('orders');
}
function template_skst_queue()
{
	skst_orders_list('queue');
}
function skst_orders_list($page)
{
	global $context, $scripturl;
	skst_nav();
	echo '<div class="roundframe"><div class="skst_toolbar">';
	skst_link($page, 'all_states', array(), $context['skst_state'] === '' ? 'button active' : 'button');
	foreach (array('pending', 'paid', 'fulfilled', 'cancelled', 'refunded') as $state)
		skst_link($page, $state, array('state' => $state), $context['skst_state'] === $state ? 'button active' : 'button');
	echo '</div>';
	if ($page === 'queue')
	{
		echo '<form method="get" action="', skst_h($scripturl), '" class="skst_filter">';
		skst_hidden('action', 'skullstore');
		skst_hidden('sa', 'queue');
		if ($context['skst_state'] !== '')
			skst_hidden('state', $context['skst_state']);
		echo '<label>', skst_t('find_order'), ' <input type="search" name="find" value="', skst_h(skst_get('find')), '"></label> ';
		skst_submit('filter');
		echo '</form>';
	}
	if (!$context['skst_rows'])
		echo '<p>', skst_t('empty_orders'), '</p>';
	else
	{
		echo '<table class="table_grid skst_table"><thead><tr class="title_bar"><th>', skst_t('order'), '</th>', $page === 'queue' ? '<th>' . skst_t('buyer') . '</th>' : '', '<th>', skst_t('state'), '</th><th>', skst_t('total'), '</th><th>', skst_t('date'), '</th></tr></thead><tbody>';
		foreach (array_slice($context['skst_rows'], 0, 30) as $o)
		{
			echo '<tr class="windowbg"><td><a href="', skst_url('order', array('id' => $o['id'])), '">#', (int) $o['id'], '</a></td>';
			if ($page === 'queue')
				echo '<td><a href="', skst_h($scripturl . '?action=profile;u=' . (int) $o['buyer']), '">', skst_person($o['buyer_name']), '</a></td>';
			echo '<td><span class="skst_state skst_state_', skst_h($o['state']), '">', skst_t($o['state']), '</span> <span class="smalltext">', skst_t($o['pay_method']), '</span></td>
				<td>', skst_money($o['total'], $o['currency']), (int) $o['refunded'] ? ' <span class="smalltext">(&minus;' . skst_money($o['refunded'], $o['currency']) . ')</span>' : '', '</td><td>', timeformat((int) $o['stamp']), '</td></tr>';
		}
		echo '</tbody></table>';
	}
	skst_pager($page);
	echo '</div>';
}

function template_skst_order()
{
	global $context, $user_info, $modSettings, $scripturl;
	skst_nav();
	$o = $context['skst_order'];
	$id = (int) $o['id'];
	$owner = (int) $o['buyer'] === (int) $user_info['id'];
	$cur = $o['currency'];
	$live = in_array($o['state'], array('paid', 'fulfilled'), true);
	echo '<article class="roundframe skst_order"><h2>', skst_t('order'), ' #', $id, ' <span class="skst_state skst_state_', skst_h($o['state']), '">', skst_t($o['state']), '</span></h2>
		<p class="skst_meta">', timeformat((int) $o['stamp']), ' &middot; ', skst_t($o['pay_method']), ' &middot; ', skst_t($o['delivery']), $o['zone_name'] !== '' ? ' (' . skst_h($o['zone_name']) . ')' : '', '</p>';
	if ($context['skst_manage'])
		echo '<p>', skst_t('buyer'), ': <a href="', skst_h($scripturl . '?action=profile;u=' . (int) $o['buyer']), '">', skst_person($o['buyer_name'] !== '' ? $o['buyer_name'] : '#' . (int) $o['buyer']), '</a>',
			$o['email'] !== '' ? ' &middot; <a href="mailto:' . skst_h($o['email']) . '">' . skst_h($o['email']) . '</a>' : '', '</p>';
	echo '<div class="skst_toolbar">';
	skst_link('receipt', 'receipt', array('id' => $id));
	if ($context['skst_manage'] && $o['delivery'] !== 'digital')
		skst_link('slip', 'slip', array('id' => $id));
	echo '</div><table class="table_grid skst_table"><tbody>';
	foreach ($context['skst_lines'] as $l)
	{
		echo '<tr class="windowbg"><td>', (int) $l['qty'], ' &times; <a href="', skst_url('product', array('id' => $l['product_id'])), '">', skst_h($l['title']), '</a>', $l['variant_label'] !== '' ? ' &ndash; ' . skst_h($l['variant_label']) : '';
		if ($l['file_id'] && $live)
		{
			if ($owner && $l['license_key'] !== '')
				echo '<br>', skst_t('license_key'), ' <code>', skst_h($l['license_key']), '</code>';
			if ($l['download_cap'])
				echo '<br><span class="smalltext">', skst_t('remaining'), ' ', max(0, $l['download_cap'] - $l['downloads']), '</span> ';
			if ($owner && (!$l['download_cap'] || $l['downloads'] < $l['download_cap']))
			{
				skst_form('download', $id, false, 'skst_inline');
				skst_hidden('line', $l['id']);
				skst_submit('download');
				echo '</form>';
			}
			if ($context['skst_manage'] && $l['download_cap'] && $l['downloads'])
			{
				skst_form('reset', $id, false, 'skst_inline');
				skst_hidden('line', $l['id']);
				skst_submit('reset');
				echo '</form>';
			}
		}
		echo '</td><td class="skst_num">', skst_money($l['price'] * $l['qty'], $cur), (int) $l['discount'] ? '<br><span class="smalltext">&minus;' . skst_money($l['discount'], $cur) . '</span>' : '', '</td></tr>';
	}
	echo '</tbody></table>';
	foreach ($context['skst_grants'] as $g)
		echo '<p class="information">', sprintf(skst_t('grant_line'), skst_person($g['group_name'] ?? '#' . $g['group_id']), (int) $g['expires'] ? timeformat((int) $g['expires']) : skst_t('forever')), (int) $g['active'] ? '' : ' (' . skst_t('ended') . ')', '</p>';
	skst_totals($o, $cur);
	if ($o['promo'] !== '')
		echo '<p>', skst_t('coupon'), ' ', skst_h($o['promo']), '</p>';
	if ($o['destination'] !== '')
		echo '<p class="skst_address">', nl2br(skst_h($o['destination'])), '</p>';
	if ($o['tracking'] !== '')
		echo '<p>', skst_t('tracking'), ': ', skst_h($o['tracking']), '</p>';
	if ((string) $o['buyer_note'] !== '')
		echo '<p><strong>', skst_t('buyer_note'), ':</strong> ', nl2br(skst_h($o['buyer_note'])), '</p>';
	foreach ($context['skst_refunds'] as $r)
		echo '<p class="smalltext">', sprintf(skst_t('refund_line'), skst_money($r['amount'], $cur), timeformat((int) $r['stamp'])), $r['note'] !== '' ? ' &ndash; ' . skst_h($r['note']) : '', '</p>';

	if ($o['state'] === 'pending')
	{
		if ($o['pay_method'] === 'manual')
			echo '<p class="information">', nl2br(skst_h(($modSettings['skst_instructions'] ?? '') !== '' ? $modSettings['skst_instructions'] : $GLOBALS['txt']['skst_manual_wait'])), '</p>';
		if (in_array($o['pay_method'], array('stripe', 'paypal'), true))
		{
			if ($owner)
			{
				skst_form('pay', $id, false, 'skst_inline');
				skst_submit($o['pay_method'] === 'paypal' ? 'pay_paypal' : 'pay', 'button active');
				echo '</form>';
			}
			if ($o['stripe_session'] !== '' || $o['pay_ref'] !== '' || ($context['skst_manage'] && $o['pay_started']))
			{
				skst_form('verify', $id, false, 'skst_inline');
				if ($o['pay_method'] === 'stripe' && $o['stripe_session'] === '' && $context['skst_manage'])
					echo '<label>', skst_t('session_id'), ' <input name="session_id"></label> ';
				skst_submit('verify');
				echo '</form>';
			}
		}
		if ($owner)
		{
			skst_form('cancel', $id, false, 'skst_inline');
			echo '<button type="submit" class="button you_sure" data-confirm="', skst_t('cancel_mine_confirm'), '">', skst_t('cancel_mine'), '</button></form>';
		}
	}

	if ($context['skst_manage'])
	{
		echo '<div class="skst_staff"><h3>', skst_t('staff_actions'), '</h3>';
		if ((int) $o['terms_at'])
			echo '<p class="smalltext">', sprintf(skst_t('agreed_on'), timeformat((int) $o['terms_at'])), '</p>';
		$actions = array();
		if ($o['state'] === 'pending' && $o['pay_method'] === 'manual')
			$actions[] = 'paid';
		if ($o['state'] === 'pending' && (in_array($o['pay_method'], array('manual', 'free'), true) || !$o['pay_started']))
			$actions[] = 'cancelled';
		if ($o['state'] === 'paid')
			$actions[] = 'fulfilled';
		if ($live && !(int) $o['total'])
			$actions[] = 'cancelled';
		foreach ($actions as $state)
		{
			skst_form('transition', $id, false, 'skst_inline');
			skst_hidden('next', $state);
			if ($state === 'fulfilled')
				echo '<label>', skst_t('tracking'), ' <input name="tracking" maxlength="160"></label> ';
			skst_submit('mark_' . $state);
			echo '</form>';
		}
		if ($o['state'] === 'pending' && in_array($o['pay_method'], array('stripe', 'paypal'), true) && $o['pay_started'])
		{
			skst_form('forcecancel', $id, false, 'skst_inline');
			skst_submit('force_cancel');
			echo '</form><p class="smalltext">', skst_t('force_cancel_help'), '</p>';
		}
		if ($live && (int) $o['total'] > (int) $o['refunded'])
		{
			skst_form('refund', $id, false, 'skst_refund');
			skst_hidden('seen', (int) $o['refunded']);
			echo '<label>', skst_t('refund_amount'), ' (', skst_h($cur), ') <input name="amount" inputmode="decimal" value="', number_format(((int) $o['total'] - (int) $o['refunded']) / 100, 2, '.', ''), '"></label>
				<label>', skst_t('refund_note'), ' <input name="note" maxlength="255"></label> ';
			$restockable = array();
			foreach ($context['skst_lines'] as $l)
				if (!(int) $l['restocked'] && $l['kind'] !== 'digital')
					$restockable[] = $l;
			if ($restockable)
			{
				echo '<span class="skst_restock">', skst_t('restock'), ':';
				foreach ($restockable as $l)
					echo ' <label><input type="checkbox" name="restock[', (int) $l['id'], ']" value="1"> ', (int) $l['qty'], ' &times; ', skst_h($l['title']), $l['variant_label'] !== '' ? ' &ndash; ' . skst_h($l['variant_label']) : '', '</label>';
				echo '</span> ';
			}
			skst_submit('refund');
			echo '</form><p class="smalltext">', skst_t($o['pay_method'] === 'manual' ? 'refund_help_manual' : 'refund_help'), '</p>';
		}
		skst_form('staffnote', $id, false, 'skst_staffnote');
		echo '<label>', skst_t('staff_note'), ' <span class="smalltext">', skst_t('staff_note_hint'), '</span><br><textarea name="staff_note" rows="2" maxlength="2000" class="skst_wide">', skst_h((string) $o['staff_note']), '</textarea></label><br>';
		skst_submit('save');
		echo '</form></div>';
	}
	echo '</article>';
}

/* ----- printable receipt and packing slip (no forum layout) ----- */

function skst_print_head($title)
{
	global $settings, $context;
	echo '<!DOCTYPE html><html lang="', skst_h($context['locale'] ?? 'en'), '"><head><meta charset="UTF-8"><meta name="robots" content="noindex"><title>', skst_h($title), '</title>
		<link rel="stylesheet" href="', skst_h($settings['default_theme_url']), '/css/skullstore.css"></head><body class="skst_print"><main class="skst_paper">
		<p class="skst_noprint"><button type="button" onclick="window.print()">', skst_t('print'), '</button></p>';
}
function template_skst_receipt()
{
	global $context, $modSettings, $mbname;
	$o = $context['skst_order'];
	$cur = $o['currency'];
	skst_print_head($context['page_title']);
	echo '<header><h1>', skst_h(un_htmlspecialchars($mbname)), '</h1>';
	if (!empty($modSettings['skst_shop_address']))
		echo '<p>', nl2br(skst_h($modSettings['skst_shop_address'])), '</p>';
	if (!empty($modSettings['skst_tax_number']))
		echo '<p>', skst_h($modSettings['skst_tax_label'] ?? 'VAT'), ' ', skst_t('number'), ': ', skst_h($modSettings['skst_tax_number']), '</p>';
	echo '</header><h2>', skst_t((int) $o['tax'] && !empty($modSettings['skst_tax_number']) ? 'invoice' : 'receipt'), ' #', (int) $o['id'], '</h2>
		<p>', skst_t('date'), ': ', timeformat((int) $o['stamp'], false), (int) $o['paid_at'] ? ' &middot; ' . skst_t('paid_on') . ' ' . timeformat((int) $o['paid_at'], false) : '', '<br>',
		skst_t('state'), ': ', skst_t($o['state']), ' &middot; ', skst_t($o['pay_method']), '</p>
		<p><strong>', skst_person($o['buyer_name']), '</strong>', $o['destination'] !== '' ? '<br>' . nl2br(skst_h($o['destination'])) : '', '</p>', (string) $o['buyer_note'] !== '' ? '<p><strong>' . skst_t('buyer_note') . ':</strong> ' . nl2br(skst_h($o['buyer_note'])) . '</p>' : '', '
		<table class="skst_print_table"><thead><tr><th>', skst_t('item'), '</th><th>', skst_t('qty'), '</th><th>', skst_t('price'), '</th>', (int) $o['tax'] ? '<th>' . skst_h($modSettings['skst_tax_label'] ?? 'VAT') . '</th>' : '', '<th>', skst_t('line_total'), '</th></tr></thead><tbody>';
	foreach ($context['skst_lines'] as $l)
		echo '<tr><td>', skst_h($l['title']), $l['variant_label'] !== '' ? ' &ndash; ' . skst_h($l['variant_label']) : '', '</td><td>', (int) $l['qty'], '</td><td>', skst_money($l['price'], $cur), '</td>',
			(int) $o['tax'] ? '<td>' . skst_money($l['tax'], $cur) . '</td>' : '', '<td>', skst_money($l['price'] * $l['qty'] - $l['discount'], $cur), '</td></tr>';
	echo '</tbody></table>';
	skst_totals($o, $cur);
	echo '</main></body></html>';
}
function template_skst_slip()
{
	global $context, $mbname;
	$o = $context['skst_order'];
	skst_print_head($context['page_title']);
	echo '<h1>', skst_t('slip'), ' #', (int) $o['id'], '</h1><p>', skst_h(un_htmlspecialchars($mbname)), ' &middot; ', timeformat((int) $o['stamp'], false), '</p>
		<h2>', skst_t('ship_to'), '</h2><p class="skst_address"><strong>', skst_person($o['buyer_name']), '</strong><br>', nl2br(skst_h($o['destination'] !== '' ? $o['destination'] : $GLOBALS['txt']['skst_collect'])), '</p>
		<table class="skst_print_table"><thead><tr><th>', skst_t('item'), '</th><th>', skst_t('qty'), '</th><th>', skst_t('weight'), '</th><th>&#10003;</th></tr></thead><tbody>';
	foreach ($context['skst_lines'] as $l)
		if ($l['kind'] === 'physical')
			echo '<tr><td>', skst_h($l['title']), $l['variant_label'] !== '' ? ' &ndash; ' . skst_h($l['variant_label']) : '', '</td><td>', (int) $l['qty'], '</td><td>', (int) $l['weight'] * (int) $l['qty'], ' g</td><td>&#9744;</td></tr>';
	echo '</tbody></table>';
	if ((string) $o['buyer_note'] !== '')
		echo '<p><strong>', skst_t('buyer_note'), ':</strong> ', nl2br(skst_h($o['buyer_note'])), '</p>';
	echo '</main></body></html>';
}

/* ----- wishlist ----- */

function template_skst_saved()
{
	global $context;
	skst_nav();
	if (!$context['skst_rows'])
		echo '<p class="information">', skst_t('empty_saved'), '</p>';
	echo '<div class="skst_grid">';
	foreach (array_slice($context['skst_rows'], 0, 30) as $p)
	{
		echo '<article class="skst_card windowbg">', $p['image_id'] ? '<a class="skst_card_img" href="' . skst_url('product', array('id' => $p['id'])) . '"><img loading="lazy" alt="" src="' . skst_small_url($p['image_id']) . '"></a>' : '', '<h4><a href="', skst_url('product', array('id' => $p['id'])), '">', skst_h($p['title']), '</a></h4><p><span class="skst_price">', skst_price_label($p), '</span> ', skst_inventory($p), '</p>';
		if ((int) $p['min_price'] < (int) $p['baseline'])
			echo '<p class="skst_good">', skst_t('price_drop'), ' ', skst_money($p['baseline'] - $p['min_price'], $p['currency']), '</p>';
		if ($p['was_empty'] && (int) $p['stock'] !== 0)
			echo '<p class="skst_good">', skst_t('restocked'), '</p>';
		skst_form('bookmark', $p['id'], false, 'skst_inline');
		skst_hidden('remove', 1);
		skst_submit('unsave');
		echo '</form></article>';
	}
	echo '</div>';
	skst_pager('saved');
}
