<?php
/**
 * Skull Classifieds - templates (Curve2 markup: cat_bar, windowbg, roundframe, buttonlist, settings, table_grid).
 *
 * Text that comes from the database (titles, towns, descriptions, names) is stored
 * htmlspecialchars'd like SMF subjects and is echoed as-is. Everything else is escaped here.
 *
 * @package Skull Classifieds
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');

function skc_t($key)
{
	global $txt;
	return isset($txt['skc_' . $key]) ? $txt['skc_' . $key] : skc_escape($key);
}

function skc_url($args = array())
{
	global $scripturl;
	$query = '';
	foreach (array('action' => 'classifieds') + $args as $key => $value)
		$query .= ($query === '' ? '?' : ';') . $key . ($value === true ? '' : '=' . rawurlencode((string) $value));
	return skc_escape($scripturl . $query);
}

function skc_photo_url($photo_id, $thumb = false)
{
	return skc_url(array('sa' => 'photo', 'id' => (int) $photo_id) + ($thumb ? array('thumb' => 1) : array()));
}

function skc_state($row)
{
	if ((int) $row['expires'] <= time() && in_array($row['status'], array('open', 'reserved'), true))
		return $row['kind'] === 'auction' && (int) $row['bidder'] ? 'won' : ($row['status'] === 'reserved' ? 'reserved' : 'expired');
	return $row['status'];
}

function skc_price($row)
{
	if ($row['kind'] === 'giveaway')
		return skc_t('free');
	if ($row['kind'] === 'swap')
		return skc_t('swap');
	if ($row['kind'] === 'wanted')
		return (int) $row['price'] > 0 ? skc_t('budget') . ' ' . skc_money($row['price'], $row['currency']) : skc_t('open_budget');
	return skc_money($row['price'], $row['currency']);
}

function skc_badge($key, $class = '')
{
	return '<span class="skc_badge skc_' . skc_escape($class !== '' ? $class : $key) . '">' . skc_t($key) . '</span>';
}

function skc_token()
{
	global $context;
	echo '<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">';
}

/** A one-button POST form for a listing action. */
function skc_action_form($row, $action, $input = '', $buyer = 0, $style = '')
{
	echo '
		<form method="post" class="skc_inline" action="', skc_url(array('sa' => $action, 'id' => $row['id'])), '" accept-charset="UTF-8">';
	skc_token();
	echo '
			<input type="hidden" name="revision" value="', (int) $row['revision'], '">';

	if ($buyer)
		echo '
			<input type="hidden" name="buyer" value="', (int) $buyer, '">';

	if ($input === 'offer_amount')
		echo '
			<label>', skc_t('offer_amount'), ' (', skc_escape($row['currency']), ') <input required type="number" name="offer_amount" min="0.01" max="9999999.99" step="0.01" size="8"></label>';
	elseif ($input === 'bid')
	{
		$min = (int) $row['bidder'] ? (int) $row['price'] + skc_bid_step() : max(1, (int) $row['price']);
		echo '
			<label>', skc_t('your_bid'), ' (', skc_escape($row['currency']), ') <input required type="number" name="bid" min="', number_format($min / 100, 2, '.', ''), '" value="', number_format($min / 100, 2, '.', ''), '" max="9999999.99" step="0.01" size="8"></label>';
	}
	elseif ($input === 'reason')
		echo '
			<label>', skc_t('reason'), ' <input required maxlength="240" name="reason" size="30"></label>';

	echo '
			<input type="submit" class="button', $style !== '' ? ' ' . $style : '', '" value="', skc_t('do_' . $action), '">
		</form>';
}

/** Header and section tabs used on every page. */
function skc_nav()
{
	global $context, $user_info;

	$scope = isset($context['skc_scope']) ? $context['skc_scope'] : '';
	$tabs = array('' => array('browse', array()));
	if (!$user_info['is_guest'])
	{
		$tabs['mine'] = array('mine', array('scope' => 'mine'));
		$tabs['watch'] = array('watchlist', array('scope' => 'watch'));
		$tabs['offers'] = array('offers', array('scope' => 'offers'));
		$tabs['bids'] = array('bids', array('scope' => 'bids'));
		if (!empty($context['skc_stripe']))
		{
			$tabs['orders'] = array('orders', array('scope' => 'orders'));
			if ($context['skc_post'])
				$tabs['payouts'] = array('payouts', array('sa' => 'payouts'));
		}
	}
	if ($context['skc_mod'])
		$tabs['queue'] = array('queue', array('scope' => 'queue'));

	echo '
	<div class="cat_bar">
		<h3 class="catbg"><span class="main_icons skc_menu"></span> ', skc_t('name'), '</h3>
	</div>
	<div class="pagesection skc_tabs">
		<div class="buttonlist floatleft">';

	foreach ($tabs as $key => $tab)
	{
		$extra = $key === 'queue' && !empty($context['skc_queue_count']) ? ' <span class="amt">' . (int) $context['skc_queue_count'] . '</span>' : '';
		echo '
			<a class="button', $scope === $key ? ' active' : '', '" href="', skc_url($tab[1]), '">', skc_t($tab[0]), $extra, '</a>';
	}

	echo '
		</div>';

	if ($context['skc_post'])
		echo '
		<div class="buttonlist floatright">
			<a class="button active" href="', skc_url(array('sa' => 'new')), '">', skc_t('new_ad'), '</a>
		</div>';

	echo '
	</div>';
}

/* ---------------------------------------------------------------------
 * Browse
 * ------------------------------------------------------------------- */

function template_skc_index()
{
	global $context, $scripturl;

	skc_nav();
	$f = $context['skc_filters'];

	echo '
	<form class="roundframe skc_filters" action="', $scripturl, '" method="get" accept-charset="UTF-8">
		<input type="hidden" name="action" value="classifieds">';
	if ($context['skc_scope'] !== '')
		echo '
		<input type="hidden" name="scope" value="', skc_escape($context['skc_scope']), '">';

	echo '
		<label>', skc_t('q'), '<br><input type="search" name="q" value="', isset($f['q']) ? $f['q'] : '', '"></label>
		<label>', skc_t('category'), '<br><select name="cat"><option value="">', skc_t('all'), '</option>';
	foreach ($context['skc_categories'] as $id => $name)
		echo '<option value="', $id, '"', isset($f['cat']) && $f['cat'] === $id ? ' selected' : '', '>', $name, '</option>';
	echo '</select></label>
		<label>', skc_t('kind'), '<br><select name="kind"><option value="">', skc_t('all'), '</option>';
	foreach ($context['skc_kinds'] as $kind)
		echo '<option value="', $kind, '"', isset($f['kind']) && $f['kind'] === $kind ? ' selected' : '', '>', skc_t($kind), '</option>';
	echo '</select></label>
		<label>', skc_t('delivery'), '<br><select name="delivery"><option value="">', skc_t('all'), '</option>';
	foreach (array('collection', 'shipping') as $method)
		echo '<option value="', $method, '"', isset($f['delivery']) && $f['delivery'] === $method ? ' selected' : '', '>', skc_t($method), '</option>';
	echo '</select></label>
		<label>', skc_t('town'), '<br><input name="town" value="', isset($f['town']) ? $f['town'] : '', '" size="14"></label>
		<input type="submit" class="button" value="', skc_t('filter'), '">
	</form>';

	if (!$context['skc_rows'])
	{
		echo '
	<div class="information">', skc_t('none'), '</div>';
		return;
	}

	echo '
	<div class="pagesection"><div class="pagelinks floatleft">', $context['page_index'], '</div></div>
	<div class="skc_grid">';

	foreach ($context['skc_rows'] as $row)
	{
		$featured = (int) $row['featured_until'] > time();
		$state = skc_state($row);
		echo '
		<div class="windowbg skc_card', $featured ? ' skc_is_featured' : '', '">
			<a class="skc_thumb" href="', skc_url(array('sa' => 'view', 'id' => $row['id'])), '">';
		if ($row['cover'])
			echo '<img src="', skc_photo_url($row['cover'], true), '" alt="" loading="lazy">';
		else
			echo '<span class="main_icons skc_nophoto"></span>';
		echo '</a>
			<div class="skc_badges">', skc_badge($row['kind']), $featured ? skc_badge('featured') : '', $state !== 'open' ? skc_badge($state) : '', '</div>
			<h4><a href="', skc_url(array('sa' => 'view', 'id' => $row['id'])), '">', $row['title'], '</a></h4>
			<div class="skc_price">', skc_price($row), '</div>
			<div class="smalltext">', isset($context['skc_categories'][$row['id_cat']]) ? $context['skc_categories'][$row['id_cat']] : '', $row['town'] !== '' ? ' &middot; ' . $row['town'] : '', '</div>';

		if (isset($row['baseline']) && $row['kind'] === 'sale' && $row['currency'] === $row['baseline_currency'] && (int) $row['price'] < (int) $row['baseline'])
			echo '
			<div class="smalltext skc_drop">', skc_t('down'), ' ', skc_money((int) $row['baseline'] - (int) $row['price'], $row['currency']), '</div>';

		echo '
		</div>';
	}

	echo '
	</div>
	<div class="pagesection"><div class="pagelinks floatleft">', $context['page_index'], '</div></div>';
}

/* ---------------------------------------------------------------------
 * Post / edit
 * ------------------------------------------------------------------- */

function template_skc_form()
{
	global $context;

	skc_nav();
	$r = $context['skc_item'];
	$edit = !empty($r);

	echo '
	<form id="skc_listing_form" method="post" enctype="multipart/form-data" accept-charset="UTF-8" action="', skc_url(array('sa' => 'save', 'id' => $edit ? $r['id'] : 0)), '">
		<div class="title_bar"><h4 class="titlebg">', skc_t($edit ? 'edit' : 'new_ad'), '</h4></div>
		<div class="roundframe">';
	skc_token();
	echo '
			<input type="hidden" name="revision" value="', $edit ? (int) $r['revision'] : 0, '">
			<dl class="settings">
				<dt><label for="skc_title"><strong>', skc_t('title'), '</strong></label></dt>
				<dd><input id="skc_title" name="title" maxlength="100" size="50" required value="', $edit ? $r['title'] : '', '"></dd>

				<dt><label for="skc_kind"><strong>', skc_t('kind'), '</strong></label></dt>
				<dd><select id="skc_kind" name="kind">';
	foreach ($context['skc_kinds'] as $kind)
		echo '<option value="', $kind, '"', $edit && $r['kind'] === $kind ? ' selected' : '', '>', skc_t($kind), '</option>';
	echo '</select></dd>

				<dt><label for="skc_cat"><strong>', skc_t('category'), '</strong></label></dt>
				<dd><select id="skc_cat" name="cat">';
	foreach ($context['skc_categories'] as $id => $name)
		echo '<option value="', $id, '"', $edit && (int) $r['id_cat'] === $id ? ' selected' : '', '>', $name, '</option>';
	echo '</select></dd>

				<dt><label for="skc_price"><strong>', skc_t('price'), '</strong></label><br><span class="smalltext">', skc_t('price_sub'), '</span></dt>
				<dd>
					<input id="skc_price" type="number" name="price" min="0" max="9999999.99" step="0.01" size="10" value="', $edit && (int) $r['price'] > 0 ? number_format((int) $r['price'] / 100, 2, '.', '') : '', '">
					<select name="currency" aria-label="', skc_t('currency'), '">';
	foreach (skc_currencies() as $currency)
		echo '<option value="', $currency, '"', ($edit ? $r['currency'] : 'GBP') === $currency ? ' selected' : '', '>', $currency, '</option>';
	echo '</select>
				</dd>

				<dt><label for="skc_cond"><strong>', skc_t('condition_name'), '</strong></label></dt>
				<dd><select id="skc_cond" name="condition_name">';
	foreach ($context['skc_conditions'] as $condition)
		echo '<option value="', $condition, '"', ($edit ? $r['condition_name'] : 'used') === $condition ? ' selected' : '', '>', skc_t($condition), '</option>';
	echo '</select></dd>

				<dt><label for="skc_delivery"><strong>', skc_t('delivery'), '</strong></label></dt>
				<dd><select id="skc_delivery" name="delivery">';
	foreach ($context['skc_delivery'] as $method)
		echo '<option value="', $method, '"', $edit && $r['delivery'] === $method ? ' selected' : '', '>', skc_t($method), '</option>';
	echo '</select></dd>

				<dt><label for="skc_town"><strong>', skc_t('town'), '</strong></label></dt>
				<dd><input id="skc_town" name="town" maxlength="80" size="30" value="', $edit ? $r['town'] : '', '"></dd>';

	if (!$edit)
	{
		echo '
				<dt><label for="skc_days"><strong>', skc_t('days'), '</strong></label><br><span class="smalltext">', skc_t('days_sub'), '</span></dt>
				<dd><select id="skc_days" name="days">';
		foreach (array(3, 7, 14, 30) as $days)
			echo '<option value="', $days, '"', $days === 14 ? ' selected' : '', '>', $days, '</option>';
		echo '</select></dd>';
	}

	echo '
			</dl>
			<hr>
			<p><strong>', skc_t('description'), '</strong></p>';
	template_control_richedit($context['post_box_name']);

	echo '
			<hr>
			<p><strong>', skc_t('photos'), '</strong><br><span class="smalltext">', sprintf(skc_t('photos_sub'), (int) $context['skc_max_photos'], (int) $context['skc_photo_mb']), '</span></p>';

	if ($context['skc_photos'])
	{
		echo '
			<div class="skc_photo_edit">';
		foreach ($context['skc_photos'] as $i => $photo)
			echo '
				<div class="windowbg">
					<img src="', skc_photo_url($photo['id'], true), '" alt="">
					<label><input type="radio" name="cover" value="', (int) $photo['id'], '"', $i === 0 ? ' checked' : '', '> ', skc_t('cover'), '</label>
					<label><input type="checkbox" name="remove_photo[]" value="', (int) $photo['id'], '"> ', skc_t('remove_photo'), '</label>
				</div>';
		echo '
			</div>';
	}

	echo '
			<input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp">
			<hr>
			<input type="submit" class="button" value="', skc_t('save'), '">
		</div>
	</form>';
}

/* ---------------------------------------------------------------------
 * Listing
 * ------------------------------------------------------------------- */

function template_skc_view()
{
	global $context, $user_info, $scripturl;

	skc_nav();
	$r = $context['skc_item'];
	$state = skc_state($r);
	$me = (int) $user_info['id'];
	$guest = $user_info['is_guest'];
	$owner = !$guest && $me === (int) $r['owner'];
	$now = time();
	$active = (int) $r['expires'] > $now;
	$featured = (int) $r['featured_until'] > $now;
	$pm = !$guest && allowedTo('pm_send');

	// Notices for the people involved.
	if ($state === 'pending')
		echo '<div class="noticebox">', skc_t('notice_pending'), '</div>';
	if ($state === 'hidden')
		echo '<div class="errorbox">', skc_t('notice_hidden'), '</div>';
	if ($state === 'won' && $me === (int) $r['bidder'])
		echo '<div class="infobox">', skc_t('you_won'), '</div>';
	if ($r['kind'] === 'auction' && $active && (int) $r['bidder'] && $me !== (int) $r['bidder'] && !$owner && !$guest)
		foreach ($context['skc_bids'] as $bid)
			if ((int) $bid['bidder'] === $me)
			{
				echo '<div class="noticebox">', skc_t('outbid_notice'), '</div>';
				break;
			}
	if (!empty($context['skc_order']) && $context['skc_order']['status'] === 'paid')
		echo '<div class="infobox">', sprintf(skc_t('notice_paid'), skc_money($context['skc_order']['amount'], $context['skc_order']['currency']), timeformat($context['skc_order']['paid_time'])), '</div>';

	echo '
	<div class="skc_layout">
		<div class="skc_main">';

	// Gallery.
	if ($context['skc_photos'])
	{
		$cover = $context['skc_photos'][0];
		echo '
			<div class="windowbg skc_gallery">
				<a href="', skc_photo_url($cover['id']), '" target="_blank" rel="noopener"><img class="skc_cover" src="', skc_photo_url($cover['id']), '" alt="', $r['title'], '"></a>';
		if (count($context['skc_photos']) > 1)
		{
			echo '
				<div class="skc_thumbs">';
			foreach ($context['skc_photos'] as $photo)
				echo '<a href="', skc_photo_url($photo['id']), '" target="_blank" rel="noopener"><img src="', skc_photo_url($photo['id'], true), '" alt="" loading="lazy"></a>';
			echo '
				</div>';
		}
		echo '
			</div>';
	}

	echo '
			<div class="title_bar"><h4 class="titlebg">', skc_t('description'), '</h4></div>
			<div class="windowbg">
				<div class="inner">', $r['description_html'], '</div>
				<dl class="skc_facts">
					<dt>', skc_t('category'), '</dt><dd>', isset($context['skc_categories'][$r['id_cat']]) ? $context['skc_categories'][$r['id_cat']] : '&mdash;', '</dd>
					<dt>', skc_t('condition_name'), '</dt><dd>', skc_t($r['condition_name']), '</dd>
					<dt>', skc_t('delivery'), '</dt><dd>', skc_t($r['delivery']), '</dd>
					<dt>', skc_t('town'), '</dt><dd>', $r['town'] !== '' ? $r['town'] : '&mdash;', '</dd>
				</dl>
			</div>';

	// Bid history.
	if ($r['kind'] === 'auction')
	{
		echo '
			<div class="title_bar"><h4 class="titlebg">', skc_t('bid_history'), ' (', (int) $context['skc_bid_count'], ')</h4></div>';
		if (!$context['skc_bids'])
			echo '
			<div class="windowbg">', skc_t('no_bids'), '</div>';
		else
		{
			echo '
			<table class="table_grid">
				<thead><tr class="title_bar"><th scope="col" class="lefttext">', skc_t('bidder'), '</th><th scope="col" class="lefttext">', skc_t('amount'), '</th><th scope="col" class="lefttext">', skc_t('when'), '</th></tr></thead>
				<tbody>';
			foreach ($context['skc_bids'] as $bid)
				echo '
					<tr class="windowbg"><td>', (int) $bid['bidder'] === $me ? skc_t('you') : $bid['real_name'], '</td><td>', skc_money($bid['amount'], $r['currency']), '</td><td>', timeformat($bid['bid_time']), '</td></tr>';
			echo '
				</tbody>
			</table>';
		}
	}

	// Seller's view of private offers.
	if ($owner && $context['skc_offers'])
	{
		echo '
			<div class="title_bar"><h4 class="titlebg">', skc_t('offers_received'), '</h4></div>';
		foreach ($context['skc_offers'] as $offer)
		{
			echo '
			<div class="windowbg skc_offer">
				<div><strong>', $offer['real_name'], '</strong> &middot; ', skc_money($offer['amount'], $r['currency']), ' &middot; <span class="smalltext">', skc_t('await_' . $offer['turn']), '</span></div>';
			if ($offer['turn'] === 'seller')
			{
				skc_action_form($r, 'accept', '', $offer['buyer']);
				skc_action_form($r, 'counter', 'offer_amount', $offer['buyer']);
				skc_action_form($r, 'decline', '', $offer['buyer']);
			}
			echo '
			</div>';
		}
	}

	echo '
		</div>
		<div class="skc_side">
			<div class="windowbg skc_buybox">
				<div class="skc_badges">', skc_badge($r['kind']), $featured ? skc_badge('featured') : '', skc_badge($state), $context['skc_seller_card'] ? skc_badge('card_ok', 'card') : '', '</div>
				<h2 class="skc_title">', $r['title'], '</h2>
				<div class="skc_bigprice">', skc_price($r), '</div>';

	if ($r['kind'] === 'auction')
		echo '
				<p class="smalltext">', sprintf(skc_t('bid_summary'), (int) $context['skc_bid_count']), '</p>';

	echo '
				<p class="smalltext">', skc_t($active ? 'ends' : 'ended'), ': <strong>', timeformat($r['expires']), '</strong></p>';

	if ($r['kind'] === 'auction' && $r['soft_close'])
		echo '
				<p class="smalltext">', skc_t('soft_terms'), ' (', (int) $r['extensions'], '/3)</p>';

	if ($r['reserved_for'] && ($owner || $me === (int) $r['reserved_for']))
		echo '
				<p><strong>', skc_t('agreed'), ':</strong> ', skc_money($r['deal_price'], $r['currency']), ((int) $r['reserved_until'] > $now && $state === 'reserved' ? '<br><span class="smalltext">' . sprintf(skc_t('hold_until'), timeformat($r['reserved_until'])) . '</span>' : ''), '</p>';

	echo '
				<div class="skc_actions">';

	// Buyer actions.
	if ($context['skc_payable'])
		skc_action_form($r, 'pay', '', 0, 'active');

	if (!$owner && $context['skc_post'] && $state === 'open')
	{
		if ($r['kind'] === 'auction' && $me !== (int) $r['bidder'])
			skc_action_form($r, 'bid', 'bid', 0, 'active');

		if ($r['kind'] === 'sale')
		{
			skc_action_form($r, 'buy', '', 0, 'active');
			if (!$context['skc_offers'])
				skc_action_form($r, 'offer', 'offer_amount');
			foreach ($context['skc_offers'] as $offer)
			{
				echo '
					<div class="skc_offer_mine"><span class="smalltext">', skc_t('private_offer'), ': ', skc_money($offer['amount'], $r['currency']), ' &middot; ', skc_t('await_' . $offer['turn']), '</span></div>';
				if ($offer['turn'] === 'buyer')
				{
					skc_action_form($r, 'accept');
					skc_action_form($r, 'counter', 'offer_amount');
					skc_action_form($r, 'decline');
				}
				skc_action_form($r, 'withdraw');
			}
		}
	}

	if ($pm && !$owner && $r['seller_since'] > 0)
		echo '
					<a class="button" href="', skc_escape($scripturl . '?action=pm;sa=send;u=' . (int) $r['owner']), '">', skc_t('contact'), '</a>';

	if ($pm && $owner && $state === 'won')
		echo '
					<a class="button" href="', skc_escape($scripturl . '?action=pm;sa=send;u=' . (int) $r['bidder']), '">', skc_t('winner'), '</a>';

	if ($pm && $owner && $r['reserved_for'])
		echo '
					<a class="button" href="', skc_escape($scripturl . '?action=pm;sa=send;u=' . (int) $r['reserved_for']), '">', skc_t('message_buyer'), '</a>';

	if (!$guest)
		skc_action_form($r, $context['skc_watched'] ? 'unwatch' : 'watch');

	echo '
				</div>';

	if ($context['skc_payable'] || ($context['skc_seller_card'] && $r['kind'] === 'sale' && $state === 'open'))
		echo '
				<p class="smalltext">', skc_t('pay_note'), '</p>';

	echo '
			</div>';

	// Seller tools.
	if ($owner || $context['skc_mod'])
	{
		echo '
			<div class="title_bar"><h4 class="titlebg">', skc_t($owner ? 'seller_tools' : 'mod_tools'), '</h4></div>
			<div class="windowbg skc_actions">';

		if (!(int) $r['bidder'] && $active && in_array($state, array('open', 'pending'), true) && $context['skc_post'])
			echo '
				<a class="button" href="', skc_url(array('sa' => 'edit', 'id' => $r['id'])), '">', skc_t('edit'), '</a>';

		foreach (array_keys(skc_allowed_actions($r, $owner)) as $action)
			skc_action_form($r, $action);

		if ($owner && !$context['skc_can_bump'] && $context['skc_next_bump'] > $now && $state === 'open')
			echo '
				<p class="smalltext">', sprintf(skc_t('bump_wait'), timeformat($context['skc_next_bump'])), '</p>';

		if ($owner && $context['skc_feature_price'] > 0 && $state === 'open' && $active)
		{
			skc_action_form($r, 'feature_buy');
			echo '
				<p class="smalltext">', sprintf(skc_t('feature_price_note'), skc_money($context['skc_feature_price'], skc_setting('skc_feature_currency', 'GBP')), (int) skc_setting('skc_feature_days', 7)), '</p>';
		}

		if ($context['skc_mod'] && $r['report'] !== '')
			echo '
				<div class="errorbox"><strong>', skc_t('reason'), ':</strong> ', $r['report'], '</div>';

		echo '
			</div>';
	}

	// Seller card.
	echo '
			<div class="windowbg skc_seller">
				<strong>', skc_t('seller'), '</strong>
				<p>', $r['seller_since'] > 0
					? '<a href="' . skc_escape($scripturl . '?action=profile;u=' . (int) $r['owner']) . '">' . $r['seller'] . '</a><br><span class="smalltext">' . skc_t('member_since') . ' ' . timeformat($r['seller_since'], '%B %Y') . '</span>'
					: $r['seller'], '</p>
			</div>';

	if (!$owner && !$guest && $r['report'] === '' && in_array($r['status'], skc_public_states(), true))
	{
		echo '
			<details class="skc_report"><summary class="smalltext">', skc_t('do_report'), '</summary>';
		skc_action_form($r, 'report', 'reason');
		echo '
			</details>';
	}

	echo '
		</div>
	</div>';
}

/* ---------------------------------------------------------------------
 * Orders and payouts
 * ------------------------------------------------------------------- */

function template_skc_orders()
{
	global $context, $user_info;

	skc_nav();
	echo '
	<div class="title_bar"><h4 class="titlebg">', skc_t('orders'), '</h4></div>';

	if (!$context['skc_orders'])
	{
		echo '<div class="information">', skc_t('no_orders'), '</div>';
		return;
	}

	echo '
	<table class="table_grid">
		<thead>
			<tr class="title_bar">
				<th scope="col" class="lefttext">', skc_t('listing'), '</th>
				<th scope="col" class="lefttext">', skc_t('role'), '</th>
				<th scope="col" class="lefttext">', skc_t('amount'), '</th>
				<th scope="col" class="lefttext">', skc_t('fee'), '</th>
				<th scope="col" class="lefttext">', skc_t('status'), '</th>
				<th scope="col" class="lefttext">', skc_t('when'), '</th>
			</tr>
		</thead>
		<tbody>';

	foreach ($context['skc_orders'] as $order)
	{
		$buyer = (int) $order['buyer'] === (int) $user_info['id'];
		echo '
			<tr class="windowbg">
				<td><a href="', skc_url(array('sa' => 'view', 'id' => $order['listing'])), '">', $order['title'] !== null ? $order['title'] : '#' . (int) $order['listing'], '</a>', $order['type'] === 'feature' ? ' <span class="smalltext">(' . skc_t('featured') . ')</span>' : '', '</td>
				<td>', $order['type'] === 'feature' ? skc_t('role_feature') : ($buyer ? sprintf(skc_t('role_buyer'), $order['seller_name']) : sprintf(skc_t('role_seller'), $order['buyer_name'])), '</td>
				<td>', skc_money($order['amount'], $order['currency']), '</td>
				<td>', $buyer || $order['type'] === 'feature' ? '&mdash;' : skc_money($order['fee'], $order['currency']), '</td>
				<td>', skc_badge('order_' . $order['status']), '</td>
				<td>', timeformat($order['paid_time'] ? $order['paid_time'] : $order['created']), '</td>
			</tr>';
	}

	echo '
		</tbody>
	</table>';
}

function template_skc_payouts()
{
	global $context;

	skc_nav();
	$s = $context['skc_seller'];

	echo '
	<div class="title_bar"><h4 class="titlebg">', skc_t('payouts'), '</h4></div>
	<div class="roundframe">';

	if (!$context['skc_stripe'])
	{
		echo '<p>', skc_t('stripe_off'), '</p></div>';
		return;
	}

	echo '
		<p>', skc_t('payouts_intro'), '</p>';
	if ($context['skc_fee_percent'] > 0)
		echo '
		<p class="smalltext">', sprintf(skc_t('payouts_fee'), rtrim(rtrim(number_format($context['skc_fee_percent'], 2), '0'), '.')), '</p>';

	echo '
		<dl class="settings">
			<dt><strong>', skc_t('payouts_status'), '</strong></dt>
			<dd>', !$s ? skc_badge('stripe_none', 'expired') : (!empty($s['charges_enabled']) ? skc_badge('stripe_ready', 'open') : skc_badge('stripe_incomplete', 'pending')), '</dd>';
	if ($s)
		echo '
			<dt><strong>', skc_t('payouts_payouts'), '</strong></dt>
			<dd>', !empty($s['payouts_enabled']) ? skc_t('yes') : skc_t('no'), '</dd>';
	echo '
		</dl>
		<div class="skc_actions">
			<form method="post" class="skc_inline" action="', skc_url(array('sa' => 'connect')), '">';
	skc_token();
	echo '
				<input type="submit" class="button active" value="', skc_t(!$s ? 'connect_start' : (!empty($s['charges_enabled']) ? 'connect_update' : 'connect_continue')), '">
			</form>';

	if ($s && !empty($s['details_submitted']))
	{
		echo '
			<form method="post" class="skc_inline" action="', skc_url(array('sa' => 'dashboard')), '">';
		skc_token();
		echo '
				<input type="submit" class="button" value="', skc_t('stripe_dashboard'), '">
			</form>';
	}

	echo '
		</div>
	</div>';
}

/* ---------------------------------------------------------------------
 * Admin: categories
 * ------------------------------------------------------------------- */

function template_skc_admin_categories()
{
	global $context;

	echo '
	<form method="post" action="', skc_escape($context['post_url']), '" accept-charset="UTF-8">
		<div class="cat_bar"><h3 class="catbg">', skc_t('admin_categories'), '</h3></div>
		<div class="information">', skc_t('admin_categories_desc'), '</div>
		<table class="table_grid">
			<thead>
				<tr class="title_bar">
					<th scope="col" class="lefttext">', skc_t('category'), '</th>
					<th scope="col">', skc_t('order'), '</th>
					<th scope="col">', skc_t('listings'), '</th>
					<th scope="col">', skc_t('delete'), '</th>
				</tr>
			</thead>
			<tbody>';

	foreach ($context['skc_admin_cats'] as $cat)
		echo '
				<tr class="windowbg">
					<td><input name="cat_name[', (int) $cat['id_cat'], ']" value="', $cat['name'], '" maxlength="80" size="40" aria-label="', skc_t('category'), '"></td>
					<td class="centertext"><input type="number" name="cat_sort[', (int) $cat['id_cat'], ']" value="', (int) $cat['sort'], '" size="4" aria-label="', skc_t('order'), '"></td>
					<td class="centertext">', (int) $cat['listings'], '</td>
					<td class="centertext">', (int) $cat['listings'] ? '&mdash;' : '<input type="checkbox" name="cat_delete[]" value="' . (int) $cat['id_cat'] . '" aria-label="' . skc_t('delete') . '">', '</td>
				</tr>';

	echo '
				<tr class="windowbg">
					<td><input name="cat_new" maxlength="80" size="40" placeholder="', skc_t('new_category'), '" aria-label="', skc_t('new_category'), '"></td>
					<td class="centertext"><input type="number" name="cat_new_sort" value="0" size="4" aria-label="', skc_t('order'), '"></td>
					<td></td><td></td>
				</tr>
			</tbody>
		</table>
		<div class="righttext padding">';
	skc_token();
	echo '
			<input type="submit" class="button" value="', skc_t('save'), '">
		</div>
	</form>';
}
