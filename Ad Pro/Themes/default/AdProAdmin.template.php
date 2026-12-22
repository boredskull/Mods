<?php
/**
 * AdPro 1.2.0 - admin templates. Settings use SMF's show_settings.
 *
 * @package AdPro
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

function adp_aform($extra = '', $upload = false, $class = '', $attrs = '')
{
	global $context;
	adp_form(adp_h($context['adp_admin_url'] . $extra), $upload, $class, $attrs);
}
function adp_aurl($sa, $extra = '')
{
	global $scripturl;
	return adp_h($scripturl . '?action=admin;area=adpro;sa=' . $sa . $extra);
}
/** Filter tabs with counts. $states: key => label key. */
function adp_filter_tabs($sa, $states, $current, $counts = array(), $hot = array())
{
	$all = array_sum($counts);
	echo '<nav class="adp_tabs"><a href="', adp_aurl($sa), '"', $current === '' ? ' aria-current="page"' : '', '>', adp_t('all'), $counts ? ' <span class="adp_count">' . $all . '</span>' : '', '</a>';
	foreach ($states as $s => $label)
	{
		$n = (int) ($counts[$s] ?? 0);
		echo '<a href="', adp_aurl($sa, ';state=' . $s), '"', $current === $s ? ' aria-current="page"' : '', '>', adp_t($label),
			$n ? ' <span class="adp_count' . (in_array($s, $hot, true) ? ' adp_count_hot' : '') . '">' . $n . '</span>' : '', '</a>';
	}
	echo '</nav>';
}
/** A one-button form posting do=$do for an id. */
function adp_quick_action($id, $do, $class = 'button', $extra = array(), $field = 'id')
{
	adp_aform();
	adp_hidden($field, $id);
	adp_hidden('do', $do);
	foreach ($extra as $k => $v)
		adp_hidden($k, $v);
	adp_button($do, $class);
	echo '</form>';
}
function adp_admin_head($title, $actions = '')
{
	echo '<div class="cat_bar"><h3 class="catbg">', $title, '</h3></div>', $actions !== '' ? '<div class="adp_toolbar">' . $actions . '</div>' : '';
}

/* ----- overview ----- */

function template_adp_admin_overview()
{
	global $context;
	$n = $context['adp_counts'];
	$m = $context['adp_money'];
	adp_admin_head(adp_t('admin_overview'));
	if ($context['adp_checks'])
	{
		echo '<div class="adp_notice adp_notice_warn"><strong>', adp_t('checks_title'), '</strong><ul class="adp_checklist">';
		foreach ($context['adp_checks'] as $c)
			echo '<li>', adp_t($c), '</li>';
		echo '</ul></div>';
	}
	$imp = array_sum(array_column($context['adp_series'], 'impressions'));
	$clk = array_sum(array_column($context['adp_series'], 'clicks'));
	echo '<div class="adp_tiles">
		<a class="adp_tile', !empty($n['pending_review']) ? ' adp_tile_hot' : '', '" href="', adp_aurl('campaigns', ';state=pending_review'), '"><strong>', (int) ($n['pending_review'] ?? 0), '</strong><span>', adp_t('awaiting_review'), '</span></a>
		<a class="adp_tile', $context['adp_pending_orders'] ? ' adp_tile_hot' : '', '" href="', adp_aurl('orders', ';state=pending'), '"><strong>', $context['adp_pending_orders'], '</strong><span>', adp_t('unpaid_orders'), '</span></a>
		<a class="adp_tile" href="', adp_aurl('campaigns', ';state=active'), '"><strong>', (int) ($n['active'] ?? 0), '</strong><span>', adp_t('live_campaigns'), '</span></a>
		<a class="adp_tile" href="', adp_aurl('reports'), '"><strong>', adp_money((int) $m['gross'] - (int) $m['refunded']), '</strong><span>', adp_t('revenue_30'), '</span></a>
		<div class="adp_tile"><strong>', number_format($imp), '</strong><span>', adp_t('impressions_30'), '</span></div>
		<div class="adp_tile"><strong>', adp_ctr($imp, $clk), '</strong><span>', adp_t('ctr_30'), '</span></div>';
	if ($context['adp_waiting_total'])
		echo '<a class="adp_tile" href="', adp_aurl('packages'), '"><strong>', $context['adp_waiting_total'], '</strong><span>', adp_t('on_waitlists'), '</span></a>';
	if ($context['adp_share_waiting'])
		echo '<a class="adp_tile adp_tile_hot" href="', adp_aurl('share'), '"><strong>', $context['adp_share_waiting'], '</strong><span>', adp_t('share_to_review'), '</span></a>';
	echo '</div><div class="windowbg adp_card"><h3>', adp_t('last_30_days'), '</h3>';
	adp_chart($context['adp_series']);
	echo '</div><div class="adp_cols_even">';

	echo '<div class="windowbg adp_card"><div class="adp_card_head"><h3>', adp_t('review_queue'), '</h3><a href="', adp_aurl('campaigns', ';state=pending_review'), '">', adp_t('see_all'), '</a></div>';
	if (!$context['adp_review'])
		echo '<p class="adp_muted">', adp_t('review_empty'), '</p>';
	else
	{
		echo '<ul class="adp_list">';
		foreach ($context['adp_review'] as $c)
		{
			echo '<li><span><a href="', adp_aurl('campaigns', ';edit=' . (int) $c['id']), '"><strong>', adp_h($c['name']), '</strong></a><span class="adp_sub adp_small adp_muted">',
				adp_n($c['member_name'] !== '' ? $c['member_name'] : adp_t('house')), ' &middot; ', adp_h($c['place_name']), ' &middot; ', adp_t('type_' . $c['type']), '</span></span><span class="adp_actions">';
			adp_form(adp_aurl('campaigns'));
			adp_hidden('id', $c['id']);
			adp_hidden('do', 'approve');
			adp_hidden('seen_rev', $c['revision']);
			adp_button('approve', 'button active');
			echo '</form><a class="button" href="', adp_aurl('campaigns', ';edit=' . (int) $c['id']), '">', adp_t('open'), '</a></span></li>';
		}
		echo '</ul>';
	}
	echo '</div>';

	echo '<div class="windowbg adp_card"><div class="adp_card_head"><h3>', adp_t('recent_orders'), '</h3><a href="', adp_aurl('orders'), '">', adp_t('see_all'), '</a></div>';
	if (!$context['adp_recent_orders'])
		echo '<p class="adp_muted">', adp_t('none_yet'), '</p>';
	else
	{
		echo '<ul class="adp_list">';
		foreach ($context['adp_recent_orders'] as $o)
			echo '<li><span><a href="', adp_url('order', array('id' => $o['id'])), '">#', (int) $o['id'], '</a> ', adp_n($o['buyer_name'] !== '' ? $o['buyer_name'] : adp_t('house')), '<span class="adp_sub adp_small adp_muted">', adp_h((string) $o['campaign_name']), ' &middot; ', timeformat((int) $o['created'], false), '</span></span>
				<span>', $o['pay_method'] === 'comp' ? adp_t('comp_short') : adp_money($o['amount'], $o['currency']), ' ', adp_state($o['state'], 'ostate_'), '</span></li>';
		echo '</ul>';
	}
	echo '</div>';

	echo '<div class="windowbg adp_card"><h3>', adp_t('top_campaigns'), '</h3>';
	if (!$context['adp_top'])
		echo '<p class="adp_muted">', adp_t('none_yet'), '</p>';
	else
	{
		echo '<ul class="adp_list">';
		foreach ($context['adp_top'] as $r)
			echo '<li><a href="', adp_aurl('campaigns', ';edit=' . (int) $r['campaign_id']), '">', adp_h($r['name']), '</a><span class="adp_small">', number_format((int) $r['impressions']), ' ', adp_t('impressions'), ' &middot; ', adp_ctr($r['impressions'], $r['clicks']), ' CTR</span></li>';
		echo '</ul>';
	}
	echo '</div>';

	echo '<div class="windowbg adp_card"><h3>', adp_t('ending_soon'), '</h3>';
	if (!$context['adp_ending'])
		echo '<p class="adp_muted">', adp_t('none_yet'), '</p>';
	else
	{
		echo '<ul class="adp_list">';
		foreach ($context['adp_ending'] as $c)
			echo '<li><span><a href="', adp_aurl('campaigns', ';edit=' . (int) $c['id']), '">', adp_h($c['name']), '</a><span class="adp_sub adp_small adp_muted">', adp_n($c['member_name']), '</span></span><span class="adp_small">', adp_progress($c), '</span></li>';
		echo '</ul>';
	}
	echo '</div></div>';
}

/* ----- campaigns ----- */

function template_adp_admin_campaigns()
{
	global $context;
	adp_admin_head(adp_t('admin_campaigns'), '<a class="button active" href="' . adp_aurl('campaigns', ';new') . '">' . adp_t('new_comp') . '</a>
		<a class="button' . ($context['adp_comp_filter'] ? ' active' : '') . '" href="' . adp_aurl('campaigns', $context['adp_comp_filter'] ? '' : ';comp') . '">' . adp_t('comp_only') . '</a>');
	$states = array();
	foreach (array('pending_review', 'active', 'paused', 'unpaid', 'rejected', 'expired', 'cancelled') as $s)
		$states[$s] = 'state_' . $s;
	adp_filter_tabs('campaigns', $states, $context['adp_state'], $context['adp_counts'], array('pending_review'));
	if (!$context['adp_rows'])
	{
		echo '<div class="windowbg adp_empty">', adp_t('none_yet'), '</div>';
		return;
	}
	echo '<div class="adp_table_wrap"><table class="table_grid adp_table"><thead><tr class="title_bar"><th>', adp_t('campaign'), '</th><th>', adp_t('advertiser'), '</th><th>', adp_t('status'), '</th><th class="adp_right">', adp_t('impressions_h'), '</th><th class="adp_right">', adp_t('clicks_h'), '</th><th>', adp_t('runs'), '</th><th></th></tr></thead><tbody>';
	foreach ($context['adp_rows'] as $c)
	{
		echo '<tr class="windowbg"><td><a href="', adp_aurl('campaigns', ';edit=' . (int) $c['id']), '"><strong>', adp_h($c['name']), '</strong></a>',
			$c['comp'] ? ' <span class="adp_badge" title="' . adp_h($c['comp_reason']) . '">' . adp_t('comp_short') . '</span>' : '', $c['source'] !== '' ? ' <span class="adp_badge">' . adp_t('imported') . '</span>' : '',
			'<span class="adp_sub">#', (int) $c['id'], ' &middot; ', adp_h($c['place_name']), ' &middot; ', adp_t('type_' . $c['type']), '</span></td>
			<td>', $c['member'] ? adp_n($c['member_name']) : '<span class="adp_muted">' . adp_t('house') . '</span>', '</td><td>', adp_state($c['state']), $c['state'] === 'paused' && $c['staff_paused'] ? '<span class="adp_sub">' . adp_t('by_staff') . '</span>' : '', '</td>
			<td class="adp_right">', number_format((int) $c['impressions']), '</td><td class="adp_right">', number_format((int) $c['clicks']), '<span class="adp_sub">', adp_ctr($c['impressions'], $c['clicks']), '</span></td>
			<td>', adp_progress_bar($c), '</td><td class="adp_actions">';
		if ($c['state'] === 'pending_review')
			adp_quick_action($c['id'], 'approve', 'button active', array('seen_rev' => $c['revision']));
		echo '<a class="button" href="', adp_aurl('campaigns', ';edit=' . (int) $c['id']), '">', adp_t('open'), '</a></td></tr>';
	}
	echo '</tbody></table></div>';
}

function template_adp_admin_campaign()
{
	global $context;
	$c = $context['adp_campaign'];
	adp_admin_head($c ? adp_h($c['name']) . ' ' . adp_state($c['state']) : adp_t('new_comp'), '<a class="button" href="' . adp_aurl('campaigns') . '">&lsaquo; ' . adp_t('admin_campaigns') . '</a>');
	if (isset($_GET['saved']))
		echo '<div class="adp_notice adp_notice_good">', adp_t('saved'), '</div>';
	if ($c)
	{
		echo '<div class="windowbg adp_card"><div class="adp_card_head"><span class="adp_muted">', adp_t('advertiser'), ': <strong>', $c['member'] ? adp_n($c['member_name']) : adp_t('house'), '</strong> &middot; ',
			adp_h($context['adp_place']['name'] ?? ''), ' &middot; ', adp_t('type_' . $c['type']), $c['comp'] ? ' &middot; ' . adp_t('comp_short') . ': ' . adp_h($c['comp_reason']) : '', '</span><div class="adp_actions">';
		foreach (array('pending_review' => array('approve'), 'rejected' => array('approve'), 'active' => array('pause', 'end'), 'paused' => array('resume', 'end')) as $state => $dos)
			if ($c['state'] === $state)
				foreach ($dos as $do)
					adp_quick_action($c['id'], $do, $do === 'approve' ? 'button active' : 'button', array('back_edit' => 1, 'seen_rev' => $c['revision']));
		if (in_array($c['state'], array('pending_review', 'active', 'paused'), true))
		{
			echo '<details><summary class="button">', adp_t('reject'), '&hellip;</summary>';
			adp_aform('', false, 'windowbg');
			adp_hidden('id', $c['id']);
			adp_hidden('do', 'reject');
			adp_hidden('back_edit', 1);
			echo '<label>', adp_t('reject_reason'), '<br><input name="reason" maxlength="255" required class="adp_wide"></label>';
			adp_button('reject', 'button active');
			echo '</form></details>';
		}
		adp_quick_action($c['id'], 'copy');
		adp_aform();
		adp_hidden('id', $c['id']);
		adp_hidden('do', 'delete');
		echo '<button type="submit" class="button" onclick="return confirm(', adp_h(json_encode($GLOBALS['txt']['adp_delete_confirm'])), ');">', adp_t('delete'), '</button></form></div></div>';
		if ($c['reject_reason'] !== '')
			echo '<div class="adp_notice adp_notice_bad">', adp_h($c['reject_reason']), '</div>';
		adp_tiles(array(array(number_format((int) $c['impressions']), 'impressions_total'), array(number_format((int) $c['clicks']), 'clicks_total'), array(adp_ctr($c['impressions'], $c['clicks']), 'ctr')));
		echo adp_progress_bar($c), '</div>';
	}
	adp_aform('', true, '', ' data-adp-form');
	adp_hidden('do', 'save');
	adp_hidden('id', (int) ($c['id'] ?? 0));
	adp_hidden('revision', (int) ($c['revision'] ?? 0));
	echo '<div class="adp_cols"><div class="windowbg adp_card">';
	adp_section_start(adp_t('placement'));
	if (!$c)
	{
		$sel = '<select id="adp_place" name="place_id" data-adp-place>';
		foreach ($context['adp_places'] as $p)
			$sel .= '<option value="' . (int) $p['id'] . '" data-w="' . (int) $p['width'] . '" data-h="' . (int) $p['height'] . '" data-kind="' . adp_h($p['kind']) . '">' . adp_h($p['name']) . '</option>';
		adp_field(adp_t('place'), $sel . '</select>', adp_t('links_place_note'), 'adp_place');
	}
	else
		adp_field(adp_t('place'), '<strong>' . adp_h($context['adp_place']['name']) . '</strong>');
	$bill = '<span class="adp_inline_fields"><select name="billing">';
	foreach (adp_billings() as $b)
		$bill .= '<option value="' . $b . '"' . (($c['billing'] ?? 'flat') === $b ? ' selected' : '') . '>' . adp_t('billing_' . $b) . '</option>';
	$bill .= '</select><label>' . adp_t('quota') . ' <input type="number" name="quota" min="0" value="' . (int) ($c['quota'] ?? 0) . '" class="adp_num"></label></span>';
	adp_field(adp_t('billing'), $bill, adp_t('quota_help'));
	adp_field(adp_t('dates'), '<span class="adp_inline_fields"><label>' . adp_t('starts') . ' <input type="date" name="starts" value="' . (!empty($c['starts']) ? date('Y-m-d', (int) $c['starts']) : '') . '"></label>
		<label>' . adp_t('ends') . ' <input type="date" name="ends" value="' . (!empty($c['ends']) ? date('Y-m-d', (int) $c['ends']) : '') . '"></label></span>');
	adp_field(adp_t('owner'), '<input name="owner" maxlength="80" value="' . adp_h(html_entity_decode($c['member_name'] ?? '', ENT_QUOTES, 'UTF-8')) . '" placeholder="' . adp_t('owner_eg') . '">', adp_t('owner_help_admin'));
	adp_field(adp_t('comp_reason'), '<input name="comp_reason" maxlength="255" class="adp_wide" value="' . adp_h($c['comp_reason'] ?? '') . '" placeholder="' . adp_t('comp_reason_eg') . '"' . ($c ? '' : ' required') . '>', $c ? '' : adp_t('comp_help'));
	adp_section_end();
	$place = $context['adp_place'] ?: array('kind' => 'builtin', 'width' => 0, 'height' => 0);
	adp_creative_fields($c, $place, adp_types(), true, $context['adp_boards'], $context['adp_groups']);
	echo '<div class="adp_submit">';
	adp_button('save', 'button active');
	echo '</div></div><aside class="adp_sticky">';
	adp_preview_box($place);
	echo '</aside></div></form>';
	if ($c && array_sum(array_column($context['adp_stats'], 'impressions')))
	{
		echo '<div class="windowbg adp_card"><h3>', adp_t('last_30_days'), '</h3>';
		adp_chart($context['adp_stats']);
		echo '</div>';
	}
	if (!empty($context['adp_orders']))
	{
		echo '<h3>', adp_t('orders'), '</h3><div class="adp_table_wrap"><table class="table_grid adp_table"><thead><tr class="title_bar"><th>', adp_t('order'), '</th><th>', adp_t('date'), '</th><th>', adp_t('status'), '</th><th class="adp_right">', adp_t('amount'), '</th></tr></thead><tbody>';
		foreach ($context['adp_orders'] as $o)
			echo '<tr class="windowbg"><td><a href="', adp_url('order', array('id' => $o['id'])), '">#', (int) $o['id'], '</a> <span class="adp_sub">', adp_t('okind_' . $o['kind']), '</span></td><td>', timeformat((int) $o['created'], false), '</td><td>', adp_state($o['state'], 'ostate_'), '</td>
				<td class="adp_right">', $o['pay_method'] === 'comp' ? adp_t('comp_short') : adp_money($o['amount'], $o['currency']), '</td></tr>';
		echo '</tbody></table></div>';
	}
}

/* ----- orders ----- */

function template_adp_admin_orders()
{
	global $context;
	adp_admin_head(adp_t('admin_orders'));
	adp_filter_tabs('orders', array('pending' => 'ostate_pending', 'paid' => 'ostate_paid', 'cancelled' => 'ostate_cancelled', 'refunded' => 'ostate_refunded'), $context['adp_state'], $context['adp_counts'], array('pending'));
	if (!$context['adp_rows'])
	{
		echo '<div class="windowbg adp_empty">', adp_t('none_yet'), '</div>';
		return;
	}
	echo '<div class="adp_table_wrap"><table class="table_grid adp_table"><thead><tr class="title_bar"><th>', adp_t('order'), '</th><th>', adp_t('advertiser'), '</th><th>', adp_t('campaign'), '</th><th class="adp_right">', adp_t('amount'), '</th><th>', adp_t('status'), '</th><th class="adp_right">', adp_t('actions'), '</th></tr></thead><tbody>';
	foreach ($context['adp_rows'] as $o)
	{
		echo '<tr class="windowbg"><td><a href="', adp_url('order', array('id' => $o['id'])), '">#', (int) $o['id'], '</a><span class="adp_sub">', timeformat((int) $o['created'], false), '</span></td>
			<td>', adp_n($o['buyer_name'] !== '' ? $o['buyer_name'] : adp_t('house')), '</td>
			<td>', $o['campaign_id'] ? '<a href="' . adp_aurl('campaigns', ';edit=' . (int) $o['campaign_id']) . '">' . adp_h($o['campaign_name']) . '</a>' : '', '<span class="adp_sub">', adp_t('okind_' . $o['kind']), '</span></td>
			<td class="adp_right">', $o['pay_method'] === 'comp' ? '<span class="adp_badge" title="' . adp_h($o['note']) . '">' . adp_t('comp_short') . '</span>' : adp_money($o['amount'], $o['currency']),
			'<span class="adp_sub">', adp_t('pay_' . $o['pay_method']), (int) $o['discount'] ? ' &middot; ' . adp_t('discount') . ' ' . adp_money($o['discount'], $o['currency']) : '', '</span>',
			(int) $o['refunded'] ? '<span class="adp_sub">&minus;' . adp_money($o['refunded'], $o['currency']) . '</span>' : '', '</td><td>', adp_state($o['state'], 'ostate_'), '</td><td class="adp_actions">';
		$extra = array('state_filter' => $context['adp_state']);
		if ($o['state'] === 'pending')
		{
			if ($o['pay_method'] === 'manual')
			{
				adp_aform();
				adp_hidden('id', $o['id']);
				adp_hidden('do', 'paid');
				adp_hidden('state_filter', $context['adp_state']);
				adp_button('mark_paid', 'button active');
				echo '</form>';
			}
			if (in_array($o['pay_method'], array('stripe', 'paypal'), true) && $o['pay_started'])
				adp_quick_action($o['id'], 'sync', 'button', $extra + array('cancel' => 1));
			else
				adp_quick_action($o['id'], 'cancel', 'button', $extra);
			echo '<details><summary class="button">', adp_t('make_comp'), '&hellip;</summary>';
			adp_aform('', false, 'windowbg');
			adp_hidden('id', $o['id']);
			adp_hidden('do', 'comp');
			adp_hidden('state_filter', $context['adp_state']);
			echo '<label>', adp_t('comp_reason'), '<br><input name="reason" maxlength="200" required class="adp_wide" placeholder="', adp_t('comp_reason_eg'), '"></label>';
			adp_button('make_comp', 'button active');
			echo '</form></details>';
		}
		elseif (in_array($o['state'], array('paid', 'refunded'), true))
		{
			if ((int) $o['amount'] > 0)
				echo '<a class="button" href="', adp_url('invoice', array('id' => $o['id'])), '" target="_blank">', adp_t('invoice'), '</a>';
			if ($o['state'] === 'paid' && (int) $o['amount'] > (int) $o['refunded'])
			{
				echo '<details><summary class="button">', adp_t('refund'), '&hellip;</summary>';
				adp_aform('', false, 'windowbg');
				adp_hidden('id', $o['id']);
				adp_hidden('do', 'refund');
				adp_hidden('seen', $o['refunded']);
				adp_hidden('state_filter', $context['adp_state']);
				echo '<label>', adp_t('amount'), ' (', adp_h($o['currency']), ')<br><input name="amount" inputmode="decimal" value="', adp_decimal((int) $o['amount'] - (int) $o['refunded']), '"></label>
					<label>', adp_t('note'), '<br><input name="note" maxlength="255" class="adp_wide"></label><span class="adp_help">', adp_t('refund_help'), '</span>';
				adp_button('refund', 'button active');
				echo '</form></details>';
			}
		}
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';
}

/* ----- packages ----- */

function template_adp_admin_packages()
{
	global $context, $modSettings;
	$k = $context['adp_edit'];
	adp_admin_head(adp_t('admin_packages'));
	echo '<details class="adp_more windowbg"', $k || !$context['adp_rows'] ? ' open' : '', '><summary>', adp_t($k ? 'edit_package' : 'new_package'), $k ? ': ' . adp_h($k['name']) : '', '</summary>';
	adp_aform($k ? '' : '');
	adp_hidden('id', (int) ($k['id'] ?? 0));
	adp_field(adp_t('package_name'), '<input id="adp_pk_name" name="name" maxlength="80" required value="' . adp_h($k['name'] ?? '') . '" class="adp_wide">', '', 'adp_pk_name');
	adp_field(adp_t('description'), '<textarea name="description" rows="2" class="adp_wide">' . adp_h($k['description'] ?? '') . '</textarea>', adp_t('package_desc_help'));
	$sel = '<select name="place_id">';
	foreach ($context['adp_places'] as $p)
		$sel .= '<option value="' . (int) $p['id'] . '"' . ((int) ($k['place_id'] ?? 0) === (int) $p['id'] ? ' selected' : '') . '>' . adp_h($p['name']) . '</option>';
	adp_field(adp_t('place'), $sel . '</select>');
	$bill = '<span class="adp_inline_fields"><select name="billing">';
	foreach (adp_billings() as $b)
		$bill .= '<option value="' . $b . '"' . (($k['billing'] ?? '') === $b ? ' selected' : '') . '>' . adp_t('billing_' . $b) . '</option>';
	adp_field(adp_t('billing'), $bill . '</select><label>' . adp_t('quantity') . ' <input type="number" name="quantity" min="0" value="' . (int) ($k['quantity'] ?? 10000) . '" class="adp_num"></label></span>', adp_t('quantity_help'));
	adp_field(adp_t('price') . ' (' . adp_h($modSettings['adp_currency'] ?? 'GBP') . ')', '<input name="price" inputmode="decimal" required value="' . adp_decimal((int) ($k['price'] ?? 0)) . '" class="adp_num">');
	$types = explode(',', $k['types'] ?? 'banner,text');
	$box = '';
	foreach (array('banner', 'text', 'sponsored', 'links') as $t)
		$box .= '<label class="adp_check"><input type="checkbox" name="types[]" value="' . $t . '"' . (in_array($t, $types, true) ? ' checked' : '') . '> ' . adp_t('type_' . $t) . '</label>';
	adp_field(adp_t('ad_types'), $box, adp_t('types_help'));
	adp_field(adp_t('slots'), '<input type="number" name="slots" min="0" value="' . (int) ($k['slots'] ?? 0) . '" class="adp_num">', adp_t('slots_help'));
	adp_field(adp_t('options'), '<label class="adp_check"><input type="checkbox" name="approval"' . (!$k || $k['approval'] ? ' checked' : '') . '> ' . adp_t('approval') . '</label>
		<label class="adp_check"><input type="checkbox" name="active"' . (!$k || $k['active'] ? ' checked' : '') . '> ' . adp_t('active') . '</label>');
	adp_field(adp_t('sort_order'), '<input type="number" name="sort" value="' . (int) ($k['sort'] ?? 0) . '" class="adp_num">');
	echo '<div class="adp_submit">';
	adp_button('save', 'button active');
	if ($k)
		echo '<a class="button" href="', adp_aurl('packages'), '">', adp_t('cancel_edit'), '</a>';
	echo '</div></form></details>';
	if (!$context['adp_rows'])
		return;
	echo '<div class="adp_table_wrap"><table class="table_grid adp_table"><thead><tr class="title_bar"><th>', adp_t('package_name'), '</th><th class="adp_right">', adp_t('price'), '</th><th>', adp_t('billing'), '</th><th>', adp_t('slots_used'), '</th><th>', adp_t('status'), '</th><th></th></tr></thead><tbody>';
	foreach ($context['adp_rows'] as $r)
	{
		echo '<tr class="windowbg"><td><a href="', adp_aurl('packages', ';edit=' . (int) $r['id']), '"><strong>', adp_h($r['name']), '</strong></a><span class="adp_sub">', adp_h($r['place_name']), $r['approval'] ? ' &middot; ' . adp_t('reviewed') : '', '</span></td>
			<td class="adp_right">', adp_money($r['price']), '</td><td>', adp_billing_text($r['billing'], $r['quantity']), '</td>
			<td>', (int) $r['live'], (int) $r['slots'] ? ' / ' . (int) $r['slots'] : '', (int) $r['waiting'] ? '<span class="adp_sub">' . sprintf(adp_t('n_waiting'), (int) $r['waiting']) . '</span>' : '', '</td>
			<td>', $r['active'] ? adp_state('active') : '<span class="adp_state">' . adp_t('retired') . '</span>', '</td><td class="adp_actions"><a class="button" href="', adp_aurl('packages', ';edit=' . (int) $r['id']), '">', adp_t('edit'), '</a>';
		if ($r['active'])
		{
			adp_aform();
			adp_hidden('id', $r['id']);
			echo '<button class="button" type="submit" name="delete" value="1">', adp_t('retire'), '</button></form>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';
}

/* ----- coupons ----- */

function template_adp_admin_coupons()
{
	global $context, $modSettings;
	$cp = $context['adp_edit'];
	adp_admin_head(adp_t('admin_coupons'));
	echo '<details class="adp_more windowbg"', $cp || !$context['adp_rows'] ? ' open' : '', '><summary>', adp_t($cp ? 'edit_coupon' : 'new_coupon'), $cp ? ': ' . adp_h($cp['code']) : '', '</summary>';
	adp_aform();
	adp_hidden('id', (int) ($cp['id'] ?? 0));
	adp_field(adp_t('coupon_code'), '<input id="adp_cp_code" name="code" maxlength="40" required pattern="[A-Za-z0-9_-]{3,40}" style="text-transform:uppercase" value="' . adp_h($cp['code'] ?? '') . '">', adp_t('coupon_code_help'), 'adp_cp_code');
	$kind = $cp['kind'] ?? 'percent';
	$value = $cp ? ($kind === 'percent' ? (string) (int) $cp['value'] : adp_decimal((int) $cp['value'])) : '10';
	adp_field(adp_t('discount'), '<span class="adp_inline_fields"><input name="value" inputmode="decimal" required value="' . adp_h($value) . '" class="adp_num">
		<label class="adp_choice"><input type="radio" name="kind" value="percent"' . ($kind === 'percent' ? ' checked' : '') . '> %</label>
		<label class="adp_choice"><input type="radio" name="kind" value="fixed"' . ($kind === 'fixed' ? ' checked' : '') . '> ' . adp_h($modSettings['adp_currency'] ?? 'GBP') . '</label></span>');
	$chosen = adp_ints($cp['packages'] ?? '');
	$box = '';
	foreach ($context['adp_packages'] as $p)
		$box .= '<label class="adp_check"><input type="checkbox" name="packages[]" value="' . (int) $p['id'] . '"' . (in_array((int) $p['id'], $chosen, true) ? ' checked' : '') . '> ' . adp_h($p['name']) . '</label>';
	adp_field(adp_t('packages'), $box !== '' ? $box : '<span class="adp_muted">' . adp_t('no_packages') . '</span>', adp_t('coupon_packages_help'));
	adp_field(adp_t('max_uses'), '<input type="number" name="max_uses" min="0" value="' . (int) ($cp['max_uses'] ?? 0) . '" class="adp_num">', adp_t('max_uses_help'));
	adp_field(adp_t('expires'), '<input type="date" name="expires" value="' . (!empty($cp['expires']) ? date('Y-m-d', (int) $cp['expires']) : '') . '">', adp_t('expires_help'));
	adp_field(adp_t('note'), '<input name="note" maxlength="255" class="adp_wide" value="' . adp_h($cp['note'] ?? '') . '">', adp_t('coupon_note_help'));
	adp_field(adp_t('active'), '<input type="checkbox" name="active"' . (!$cp || $cp['active'] ? ' checked' : '') . '>');
	echo '<div class="adp_submit">';
	adp_button('save', 'button active');
	if ($cp)
		echo '<a class="button" href="', adp_aurl('coupons'), '">', adp_t('cancel_edit'), '</a>';
	echo '</div></form></details>';
	if (!$context['adp_rows'])
		return;
	echo '<div class="adp_table_wrap"><table class="table_grid adp_table"><thead><tr class="title_bar"><th>', adp_t('coupon_code'), '</th><th>', adp_t('discount'), '</th><th>', adp_t('uses'), '</th><th class="adp_right">', adp_t('discount_given'), '</th><th>', adp_t('expires'), '</th><th>', adp_t('status'), '</th><th></th></tr></thead><tbody>';
	foreach ($context['adp_rows'] as $r)
	{
		$expired = (int) $r['expires'] && (int) $r['expires'] < time();
		$used = (int) $r['max_uses'] && (int) $r['uses'] >= (int) $r['max_uses'];
		echo '<tr class="windowbg"><td><a href="', adp_aurl('coupons', ';edit=' . (int) $r['id']), '"><code>', adp_h($r['code']), '</code></a>', $r['note'] !== '' ? '<span class="adp_sub">' . adp_h($r['note']) . '</span>' : '', '</td>
			<td>', $r['kind'] === 'percent' ? (int) $r['value'] . '%' : adp_money($r['value']), $r['packages'] !== '' ? '<span class="adp_sub">' . adp_t('some_packages') . '</span>' : '', '</td>
			<td>', (int) $r['uses'], (int) $r['max_uses'] ? ' / ' . (int) $r['max_uses'] : '', '<span class="adp_sub">', sprintf(adp_t('n_paid'), (int) $r['paid_uses']), '</span></td>
			<td class="adp_right">', adp_money($r['given']), '</td><td>', (int) $r['expires'] ? timeformat((int) $r['expires'], false) : '&ndash;', '</td>
			<td>', !$r['active'] ? '<span class="adp_state">' . adp_t('off') . '</span>' : ($expired ? '<span class="adp_state">' . adp_t('coupon_expired') . '</span>' : ($used ? '<span class="adp_state">' . adp_t('used_up') . '</span>' : adp_state('active'))), '</td>
			<td class="adp_actions"><a class="button" href="', adp_aurl('coupons', ';edit=' . (int) $r['id']), '">', adp_t('edit'), '</a>';
		adp_aform();
		adp_hidden('id', $r['id']);
		echo '<button class="button" type="submit" name="toggle" value="1">', adp_t($r['active'] ? 'turn_off' : 'turn_on'), '</button></form></td></tr>';
	}
	echo '</tbody></table></div>';
}

/* ----- places ----- */

function template_adp_admin_places()
{
	global $context, $scripturl;
	adp_admin_head(adp_t('admin_places'));
	echo '<div class="adp_notice">', adp_t('places_help'), '</div>';
	adp_aform();
	echo '<div class="adp_table_wrap"><table class="table_grid adp_table"><thead><tr class="title_bar"><th>', adp_t('place'), '</th><th>', adp_t('size'), '</th><th>', adp_t('max_ads'), '</th><th>', adp_t('positions'), '</th><th>', adp_t('style'), '</th><th>', adp_t('sort_order'), '</th><th>', adp_t('active'), '</th></tr></thead><tbody>';
	$rows = $context['adp_rows'];
	$rows[] = array('id' => 'new1', 'slug' => '', 'name' => '', 'description' => '', 'kind' => 'custom', 'width' => 300, 'height' => 250, 'max_ads' => 1, 'positions' => '', 'style' => 'box', 'active' => 1, 'sort' => 99);
	foreach ($rows as $p)
	{
		$n = 'place[' . adp_h($p['id']) . ']';
		$isNew = !is_numeric($p['id']);
		echo '<tr class="windowbg"><td>', $isNew ? '<strong>' . adp_t('add_place') . '</strong><br><input name="' . $n . '[slug]" maxlength="40" placeholder="' . adp_t('new_slug') . '"><br>' : '',
			'<input name="', $n, '[name]" maxlength="80" class="adp_wide" value="', adp_h($p['name']), '"', $isNew ? ' placeholder="' . adp_t('new_place') . '"' : ' required', '>',
			!$isNew ? '<span class="adp_sub"><code>' . adp_h($p['slug']) . '</code></span>' : '';
		if ($p['kind'] === 'custom' && !$isNew)
			echo '<details class="adp_small"><summary>', adp_t('place_code'), '</summary><code>&lt;?php if (function_exists(\'adp_ssi\')) adp_ssi(\'', adp_h($p['slug']), '\'); ?&gt;</code><br><code>&lt;iframe src="', adp_h($scripturl . '?action=adpro;sa=embed;place=' . $p['slug']), '" width="', (int) $p['width'], '" height="', (int) $p['height'], '" style="border:0"&gt;&lt;/iframe&gt;</code></details>
				<label class="adp_check adp_small"><input type="checkbox" name="', $n, '[delete]"> ', adp_t('delete'), '</label>';
		echo '<input name="', $n, '[description]" maxlength="500" class="adp_wide" value="', adp_h($p['description']), '" placeholder="', adp_t('place_desc'), '"></td>';
		if ($p['kind'] === 'links')
			echo '<td colspan="4" class="adp_muted">', adp_t('links_place_note'), '<input type="hidden" name="', $n, '[max_ads]" value="1"></td>';
		else
			echo '<td class="adp_nowrap"><input type="number" name="', $n, '[width]" value="', (int) $p['width'], '" class="adp_num" aria-label="', adp_t('width'), '"> &times; <input type="number" name="', $n, '[height]" value="', (int) $p['height'], '" class="adp_num" aria-label="', adp_t('height'), '"></td>
				<td><input type="number" name="', $n, '[max_ads]" min="1" max="10" value="', (int) $p['max_ads'], '" class="adp_num"></td>
				<td>', in_array($p['slug'], array('after_post', 'between_categories'), true) ? '<input name="' . $n . '[positions]" maxlength="100" size="8" value="' . adp_h($p['positions']) . '">' : '<input type="hidden" name="' . $n . '[positions]" value=""><span class="adp_muted">&ndash;</span>', '</td>
				<td><select name="', $n, '[style]"><option value="box">', adp_t('style_box'), '</option><option value="post"', $p['style'] === 'post' ? ' selected' : '', '>', adp_t('style_post'), '</option></select></td>';
		echo '<td><input type="number" name="', $n, '[sort]" value="', (int) $p['sort'], '" class="adp_num"></td><td><input type="checkbox" name="', $n, '[active]"', $p['active'] ? ' checked' : '', '></td></tr>';
	}
	echo '</tbody></table></div><div class="adp_submit">';
	adp_button('save', 'button active');
	echo '<span class="adp_help">', adp_t('positions_help'), '</span></div></form>';
}

/* ----- reports ----- */

function template_adp_admin_reports()
{
	global $context, $scripturl, $modSettings;
	$m = $context['adp_money'];
	adp_admin_head(adp_t('admin_reports'));
	echo '<form method="get" action="', adp_h($scripturl), '" class="windowbg adp_card adp_toolbar"><input type="hidden" name="action" value="admin"><input type="hidden" name="area" value="adpro"><input type="hidden" name="sa" value="reports">
		<label>', adp_t('from'), ' <input type="date" name="from" value="', adp_h($context['adp_from']), '"></label> <label>', adp_t('to'), ' <input type="date" name="to" value="', adp_h($context['adp_to']), '"></label>
		<button class="button active" type="submit">', adp_t('show'), '</button><span class="adp_grow"></span><button class="button" type="submit" name="export" value="stats">', adp_t('export_stats'), '</button> <button class="button" type="submit" name="export" value="orders">', adp_t('export_orders'), '</button></form>';
	$imp = 0;
	$clk = 0;
	$series = array();
	foreach ($context['adp_by_day'] as $d)
	{
		$imp += (int) $d['impressions'];
		$clk += (int) $d['clicks'];
	}
	adp_tiles(array(array(number_format($imp), 'impressions_total'), array(number_format($clk), 'clicks_total'), array(adp_ctr($imp, $clk), 'ctr'), array((int) $m['n'], 'paid_orders'),
		array(adp_money((int) $m['gross'] - (int) $m['refunded']), 'net_revenue'), array(count($context['adp_comp']), 'comp_given')));
	if ($context['adp_by_day'])
	{
		echo '<div class="windowbg adp_card">';
		adp_chart($context['adp_by_day']);
		echo '</div>';
	}
	echo '<h3>', adp_t('by_campaign'), '</h3>';
	if (!$context['adp_by_campaign'])
		echo '<div class="windowbg adp_empty">', adp_t('none_yet'), '</div>';
	else
	{
		echo '<div class="adp_table_wrap"><table class="table_grid adp_table"><thead><tr class="title_bar"><th>', adp_t('campaign'), '</th><th>', adp_t('advertiser'), '</th><th>', adp_t('place'), '</th><th class="adp_right">', adp_t('impressions_h'), '</th><th class="adp_right">', adp_t('clicks_h'), '</th><th class="adp_right">CTR</th></tr></thead><tbody>';
		foreach ($context['adp_by_campaign'] as $r)
			echo '<tr class="windowbg"><td><a href="', adp_aurl('campaigns', ';edit=' . (int) $r['campaign_id']), '">', adp_h($r['name']), '</a>', $r['comp'] ? ' <span class="adp_badge">' . adp_t('comp_short') . '</span>' : '', '</td><td>', adp_n($r['member_name']), '</td><td>', adp_h($r['place_name']), '</td>
				<td class="adp_right">', number_format((int) $r['impressions']), '</td><td class="adp_right">', number_format((int) $r['clicks']), '</td><td class="adp_right">', adp_ctr($r['impressions'], $r['clicks']), '</td></tr>';
		echo '</tbody></table></div>';
	}
	echo '<div class="adp_cols_even">';
	if ($context['adp_comp'])
	{
		echo '<div class="windowbg adp_card"><h3>', adp_t('comp_given'), '</h3><ul class="adp_list">';
		foreach ($context['adp_comp'] as $o)
			echo '<li><span>#', (int) $o['id'], ' ', adp_h($o['name']), '<span class="adp_sub adp_small adp_muted">', adp_n($o['buyer_name']), ' &middot; ', adp_h($o['note']), '</span></span><span class="adp_small">', timeformat((int) $o['paid_at'], false), '</span></li>';
		echo '</ul></div>';
	}
	if (!empty($modSettings['adp_share_enable']) && $context['adp_share_rows'])
	{
		echo '<div class="windowbg adp_card"><h3>', adp_t('share'), '</h3><ul class="adp_list">';
		foreach ($context['adp_share_rows'] as $s)
			echo '<li><span>', adp_n($s['real_name']), '</span><span class="adp_small">', number_format((int) $s['impressions']), ' ', adp_t('impressions'), '</span></li>';
		echo '</ul></div>';
	}
	echo '</div>';
}

/* ----- revenue share ----- */

function template_adp_admin_share()
{
	global $context;
	adp_admin_head(adp_t('admin_share'));
	echo '<div class="adp_notice">', adp_t('share_admin_help'), '</div>';
	if (!$context['adp_rows'])
		echo '<div class="windowbg adp_empty">', adp_t('none_yet'), '</div>';
	foreach ($context['adp_rows'] as $s)
	{
		echo '<div class="windowbg adp_card"><div class="adp_card_head"><strong>', adp_n($s['real_name']), '</strong>', $s['approved'] ? adp_state('active') : adp_state('pending_review'), '</div><pre class="adp_code">', adp_h($s['html']), '</pre><div class="adp_actions" style="justify-content:flex-start">';
		foreach ($s['approved'] ? array('remove') : array('approve', 'remove') as $do)
			adp_quick_action($s['id'], $do, $do === 'approve' ? 'button active' : 'button');
		echo '</div></div>';
	}
}

/* ----- importers ----- */

function template_adp_admin_import()
{
	global $context, $txt;
	adp_admin_head(adp_t('admin_import'));
	if (!empty($context['adp_result']))
	{
		$r = $context['adp_result'];
		echo '<div class="adp_notice adp_notice_good">', sprintf(adp_t('import_done'), (int) $r['made'], (int) $r['skipped']);
		if (!empty($r['php']))
			echo '<br>', sprintf(adp_t('import_php'), (int) $r['php']);
		foreach ($r['notes'] ?? array() as $n)
			echo '<br>', adp_t('import_note_' . $n);
		echo '</div>';
	}
	echo '<div class="windowbg adp_card"><h3>', adp_t('import_admgmt'), '</h3>';
	if (!$context['adp_am_found'])
		echo '<p class="adp_muted">', adp_t('import_not_found'), '</p>';
	else
	{
		echo '<p>', adp_t('import_admgmt_help'), '</p><div class="adp_table_wrap"><table class="table_grid adp_table"><thead><tr class="title_bar"><th>#</th><th>', adp_t('campaign'), '</th><th>', adp_t('becomes'), '</th><th class="adp_right">', adp_t('impressions_h'), '</th></tr></thead><tbody>';
		foreach ($context['adp_am_preview'] as $ad)
		{
			$places = array();
			foreach ($ad['places'] as $slug => $pos)
				$places[] = adp_h($slug) . ($pos !== '' ? ' (' . adp_h($pos) . ')' : '');
			echo '<tr class="windowbg"><td>', (int) $ad['id'], '</td><td>', adp_h($ad['name']), $ad['php'] ? ' <span class="adp_badge adp_badge_warn">PHP</span>' : '', '</td><td>', $places ? implode(', ', $places) : '<em>' . adp_t('nowhere') . '</em>', '</td><td class="adp_right">', number_format($ad['hits']), '</td></tr>';
		}
		echo '</tbody></table></div>';
		adp_aform();
		adp_hidden('what', 'admgmt');
		echo '<p><label class="adp_check"><input type="checkbox" name="apply_settings" checked> ', adp_t('import_apply_settings'), '</label><br><label class="adp_check"><input type="checkbox" name="apply_groups" checked> ', adp_t('import_apply_groups'), '</label></p>';
		adp_button('import_now', 'button active');
		echo '</form><p class="adp_help">', adp_t('import_admgmt_after'), '</p>';
	}
	echo '</div><div class="windowbg adp_card"><h3>', adp_t('import_adseller'), '</h3><p>', adp_t('import_adseller_help'), '</p>';
	if (!$context['adp_as_tables'])
		echo '<p class="adp_muted">', adp_t('import_not_found'), '</p>';
	echo '<div class="adp_toolbar">';
	foreach ($context['adp_as_tables'] as $t)
		echo '<a class="button" href="', adp_aurl('import', ';table=' . urlencode($t)), '">', adp_t('preview'), ' ', adp_h($t), '</a>';
	echo '</div>';
	$pv = $context['adp_as_preview'];
	if ($pv)
	{
		echo '<h4>', adp_h($pv['table']), '</h4><p class="adp_help">', adp_t('columns'), ': ', adp_h(implode(', ', $pv['columns'])), '</p><p>', adp_t('mapping'), ': ';
		foreach ($pv['map'] as $f => $col)
			echo '<span class="adp_badge">', adp_h($f), ' &larr; ', adp_h($col), '</span> ';
		echo '</p>';
		if (!$pv['usable'])
			echo '<div class="adp_notice adp_notice_bad">', adp_t('import_unusable'), '</div>';
		else
		{
			echo '<div class="adp_table_wrap"><table class="table_grid adp_table"><thead><tr class="title_bar"><th>', adp_t('campaign'), '</th><th>', adp_t('ad_type'), '</th><th>URL</th><th class="adp_right">', adp_t('impressions_h'), ' / ', adp_t('clicks_h'), '</th><th>', adp_t('status'), '</th></tr></thead><tbody>';
			foreach ($pv['rows'] as $r)
				echo '<tr class="windowbg"><td>', adp_h($r['name']), '</td><td>', adp_t('type_' . $r['type']), '</td><td>', adp_h($r['url']), '</td><td class="adp_right">', (int) $r['impressions'], ' / ', (int) $r['clicks'], '</td><td>', adp_state($r['state']), '</td></tr>';
			echo '</tbody></table></div>';
			adp_aform();
			adp_hidden('what', 'adseller');
			adp_hidden('table', $pv['table']);
			$sel = '<select name="place_id">';
			foreach ($context['adp_places'] as $p)
				$sel .= '<option value="' . (int) $p['id'] . '">' . adp_h($p['name']) . '</option>';
			adp_field(adp_t('import_into'), $sel . '</select>');
			adp_button('import_now', 'button active');
			echo '</form>';
		}
	}
	echo '</div>';
}
