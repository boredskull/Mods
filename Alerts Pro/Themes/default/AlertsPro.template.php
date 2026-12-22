<?php
/**
 * Alerts Pro templates
 *
 * @package AlertsPro
 * @author BoredSkull https://boredskull.net
 * @license ISC
 * @version 1.2.0
 */
// SPDX-License-Identifier: ISC
if (!defined('SMF')) die('No direct access...');

/** Every icon once (24px grid). Rows only point at them, which keeps long lists small. */
function alertspro_icon_paths()
{
	return array(
		'bell' => '<path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
		'inbox' => '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1 3h6l1-3h5"/>',
		'dot' => '<circle cx="12" cy="12" r="4"/>',
		'circle' => '<circle cx="12" cy="12" r="7"/>',
		'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
		'checks' => '<path d="M2 12.5l4.5 4.5L16 7.5"/><path d="M12 16l1 1 9.5-9.5"/>',
		'bookmark' => '<path d="M6.5 3.5h11v17l-5.5-4-5.5 4z"/>',
		'flag' => '<path d="M5 21V4h11l-2 4 2 4H5"/>',
		'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
		'x' => '<path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/>',
		'trash' => '<path d="M4 7h16M9 7V4.5h6V7M6.5 7l1 13.5h9l1-13.5"/>',
		'sliders' => '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
		'open' => '<path d="M14 4h6v6M20 4l-8.5 8.5M18 14v6H4V6h6"/>',
		'more' => '<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>',
		'mute' => '<path d="M8.5 5.2A6 6 0 0 1 18 11v5M6 11v5l-2 2h13M10 20a2 2 0 0 0 4 0M3 3l18 18"/>',
		'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/>',
		'history' => '<path d="M4 12a8 8 0 1 0 2.4-5.7L4 8.5"/><path d="M4 4v4.5h4.5M12 8v4l3 2"/>',
		'mentions' => '<circle cx="12" cy="12" r="3.5"/><path d="M15.5 8.5v4.5a2.5 2.5 0 0 0 5 0V12a8.5 8.5 0 1 0-3.4 6.8"/>',
		'reactions' => '<path d="M12 20s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7a4.3 4.3 0 0 1 7.5 2.8C19.5 15.4 12 20 12 20z"/>',
		'replies' => '<path d="M4 5h16v11H9.5L4 20z"/>',
		'forum' => '<path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v4h4M9 12h6M9 16h6"/>',
		'events' => '<rect x="4" y="5" width="16" height="15.5" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',
		'members' => '<circle cx="12" cy="8" r="3.8"/><path d="M4.5 20.5a7.5 7.5 0 0 1 15 0"/>',
		'other' => '<path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
		'keyboard' => '<rect x="2.5" y="6" width="19" height="12" rx="2"/><path d="M6 10h.01M10 10h.01M14 10h.01M18 10h.01M7 14h10"/>',
	);
}

function alertspro_icons()
{
	$out = '<svg class="ap-icons" width="0" height="0" aria-hidden="true">';
	foreach (alertspro_icon_paths() as $name => $path)
		$out .= '<symbol id="ap-i-' . $name . '" viewBox="0 0 24 24">' . $path . '</symbol>';
	return $out . '</svg>';
}

function alertspro_icon($name)
{
	static $aliases = array('all' => 'inbox', 'unread' => 'dot', 'saved' => 'bookmark', 'priority' => 'flag', 'snoozed' => 'clock', 'muted' => 'mute');
	return '<svg class="ap-ico" aria-hidden="true"><use href="#ap-i-' . ($aliases[$name] ?? $name) . '"/></svg>';
}

function alertspro_btn($op, $icon, $label, $extra = '')
{
	return '<button type="button" class="ap-act" data-ap-op="' . alertspro_e($op) . '" title="' . alertspro_e($label) . '" aria-label="' . alertspro_e($label) . '"' . $extra . '>' . alertspro_icon($icon) . '</button>';
}

/** One alert (or a visual group of related alerts). $mode is 'pop' or 'centre'. */
function template_alertspro_item($group, $mode, $snooze)
{
	global $txt, $scripturl;
	$e = 'alertspro_e';
	$a = $group['first'];
	$items = $group['items'];
	$ids = array_map('intval', array_keys($items));
	$m = $a['meta'];
	$unread = false;
	foreach ($items as $row)
		$unread = $unread || empty($row['is_read']);
	$cls = 'ap-item ap-cat-' . $a['category'] . ($unread ? ' ap-is-unread' : '') . (!empty($m['saved']) ? ' ap-is-saved' : '') . (!empty($m['priority']) ? ' ap-is-priority' : '');
	$href = $scripturl . '?action=profile;area=showalerts;alert=' . (int) $ids[0];

	echo '
	<div class="', $cls, '" data-ap-ids="', implode(',', $ids), '" data-ap-id="', $ids[0], '">';
	if ($mode === 'centre')
		echo '
		<label class="ap-check"><input type="checkbox" name="ids[]" value="', implode(',', $ids), '" aria-label="', $e($txt['alertspro_select_one']), '"></label>';

	echo '
		<a class="ap-item-link" href="', $e($href), '">
			<span class="ap-avatars', count($items) > 1 ? ' ap-stack' : '', '">';
	$n = 0;
	foreach ($items as $row)
	{
		if ($n++ >= 2)
			break;
		if ($row['avatar'] !== '')
			echo '<img class="ap-avatar" src="', $e($row['avatar']), '" alt="" loading="lazy" decoding="async">';
		elseif ($row['initial'] !== '')
			echo '<span class="ap-avatar ap-initial" style="--ap-h:', abs(crc32($row['sender_label'])) % 360, '">', $e($row['initial']), '</span>';
		else
			echo '<span class="ap-avatar ap-system">', alertspro_icon('bell'), '</span>';
	}
	echo '<span class="ap-badge" title="', $e($txt['alertspro_' . $a['category']]), '">', alertspro_icon($a['category']), '</span>
			</span>
			<span class="ap-body">
				<span class="ap-text">', $a['html'], '</span>
				<span class="ap-meta">
					<time datetime="', gmdate('c', (int) $a['alert_time']), '" title="', $e($a['when']), '">', $e($a['ago']), '</time>
					<span class="ap-chip">', $e($txt['alertspro_' . $a['category']]), '</span>';
	if (count($items) > 1)
		echo '<span class="ap-chip ap-chip-more">', $e(sprintf($txt['alertspro_more'], count($items) - 1)), '</span>';
	if (!empty($m['priority']))
		echo '<span class="ap-chip ap-chip-priority">', alertspro_icon('flag'), $e($txt['alertspro_priority']), '</span>';
	if (!empty($m['saved']))
		echo '<span class="ap-chip ap-chip-saved">', alertspro_icon('bookmark'), $e($txt['alertspro_saved']), '</span>';
	if (!empty($m['snooze_until']) && $m['snooze_until'] > time())
		echo '<span class="ap-chip">', alertspro_icon('clock'), $e(sprintf($txt['alertspro_until'], alertspro_plain(timeformat($m['snooze_until'])))), '</span>';
	echo '
				</span>
			</span>
			<span class="ap-dot" aria-hidden="true"></span>
		</a>
		<div class="ap-actions">',
			alertspro_btn('toggle-read', $unread ? 'check' : 'circle', $txt[$unread ? 'alertspro_op_read' : 'alertspro_op_unread'], ' data-ap-state="' . ($unread ? 'unread' : 'read') . '"'),
			alertspro_btn('toggle-save', 'bookmark', $txt[empty($m['saved']) ? 'alertspro_op_save' : 'alertspro_op_unsave'], ' data-ap-state="' . (empty($m['saved']) ? 'off' : 'on') . '"');

	$menu = array();
	if ($mode === 'centre')
		$menu[] = array(empty($m['priority']) ? 'priority' : 'unpriority', 'flag', $txt[empty($m['priority']) ? 'alertspro_op_priority' : 'alertspro_op_unpriority']);
	if ($snooze)
	{
		if (!empty($m['snooze_until']) && $m['snooze_until'] > time())
			$menu[] = array('unsnooze', 'clock', $txt['alertspro_op_unsnooze']);
		else
			foreach (array_keys(alertspro_snooze_ops()) as $op)
				$menu[] = array($op, 'clock', $txt['alertspro_op_' . $op]);
	}
	if (!empty($a['mutable']))
	{
		if (!empty($a['sender_id']) && $a['sender_label'] !== '')
			$menu[] = array('mute_member', 'mute', sprintf($txt['alertspro_op_mute_member_named'], $a['sender_label']));
		if (!empty($a['topic_id']))
			$menu[] = array('mute_topic', 'mute', $txt['alertspro_op_mute_topic']);
	}
	$menu[] = array('delete', 'trash', $txt['alertspro_op_delete']);

	echo '
			<details class="ap-menu">
				<summary class="ap-act" title="', $e($txt['alertspro_more_actions']), '" aria-label="', $e($txt['alertspro_more_actions']), '">', alertspro_icon('more'), '</summary>
				<div class="ap-menu-list" role="menu">';
	foreach ($menu as $item)
		echo '
					<button type="button" role="menuitem" class="ap-menu-item', $item[0] === 'delete' ? ' ap-danger' : '', '" data-ap-op="', $e($item[0]), '">', alertspro_icon($item[1]), '<span>', $e($item[2]), '</span></button>';
	echo '
				</div>
			</details>
		</div>
	</div>';
}

function template_alertspro_list($groups, $mode, $snooze, $empty_key)
{
	global $txt;
	if (!$groups)
	{
		echo '
	<div class="ap-empty">
		<div class="ap-empty-art">', alertspro_icon('checks'), '</div>
		<strong>', alertspro_e($txt[$empty_key . '_title']), '</strong>
		<span>', alertspro_e($txt[$empty_key]), '</span>
	</div>';
		return;
	}
	$bucket = '';
	foreach ($groups as $group)
	{
		if ($group['first']['bucket'] !== $bucket)
		{
			$bucket = $group['first']['bucket'];
			echo '
	<div class="ap-day">', alertspro_e($txt['alertspro_day_' . $bucket]), '</div>';
		}
		template_alertspro_item($group, $mode, $snooze);
	}
}

/* ------------------------------------------------------------------ *
 * Header dropdown
 * ------------------------------------------------------------------ */

function template_alertspro_popup()
{
	global $context, $txt, $scripturl;
	$e = 'alertspro_e';
	$d = $context['alertspro_popup'];
	$unread = $d['counts']['unread'];

	echo '
<div class="ap-pop" data-ap-filter="', $e($d['filter']), '" data-ap-labels="', $e(json_encode(alertspro_labels())), '">', alertspro_icons(), '
	<div class="ap-pop-head">
		<div class="ap-pop-title">', alertspro_icon('bell'), '<span>', $e($txt['alertspro_alerts']), '</span><span class="ap-count" data-ap-count="unread"', $unread ? '' : ' hidden', '>', $unread, '</span></div>
		<div class="ap-pop-tools">
			<button type="button" class="ap-tool" data-ap-op="readall" title="', $e($txt['alertspro_mark_all']), '" aria-label="', $e($txt['alertspro_mark_all']), '">', alertspro_icon('checks'), '</button>
			<a class="ap-tool" href="', $e($scripturl . '?action=alertspro#ap-preferences'), '" title="', $e($txt['alertspro_preferences']), '" aria-label="', $e($txt['alertspro_preferences']), '">', alertspro_icon('sliders'), '</a>
			<a class="ap-tool" href="', $e($scripturl . '?action=alertspro'), '" title="', $e($txt['alertspro_open_centre']), '" aria-label="', $e($txt['alertspro_open_centre']), '">', alertspro_icon('open'), '</a>
		</div>
	</div>
	<div class="ap-tabs" role="tablist">';
	foreach ($d['tabs'] as $tab)
		echo '
		<button type="button" role="tab" class="ap-tab" data-ap-tab="', $e($tab), '" aria-selected="', $tab === $d['filter'] ? 'true' : 'false', '">', $e($txt['alertspro_' . $tab]), $tab === 'unread' ? '<span class="ap-tab-count" data-ap-count="unread"' . ($unread ? '' : ' hidden') . '>' . $unread . '</span>' : '', '</button>';
	echo '
	</div>
	<div class="ap-pop-list" data-ap-list role="tabpanel" aria-live="polite">';
	template_alertspro_popup_list();
	echo '
	</div>
	<div class="ap-pop-foot">
		<a href="', $e($scripturl . '?action=alertspro'), '">', alertspro_icon('inbox'), $e($txt['alertspro_open_centre']), '</a>
		<a href="', $e($scripturl . '?action=profile;area=showalerts'), '">', alertspro_icon('history'), $e($txt['alertspro_native_short']), '</a>
	</div>
</div>';
}

function template_alertspro_popup_list()
{
	global $context;
	$d = $context['alertspro_popup'];
	template_alertspro_list($d['groups'], 'pop', $d['snooze'], in_array($d['filter'], array('all', 'unread'), true) ? 'alertspro_empty_all' : 'alertspro_empty_filter');
}

/* ------------------------------------------------------------------ *
 * Alert centre
 * ------------------------------------------------------------------ */

function template_alertspro_main()
{
	global $context, $txt, $scripturl;
	$a = $context['alertspro'];
	$p = $a['prefs'];
	$e = 'alertspro_e';
	$url = $a['url'];
	$hidden = '<input type="hidden" name="' . $e($context['session_var']) . '" value="' . $e($context['session_id']) . '">';
	$time = function ($m) {
		return (int) $m < 0 ? '' : sprintf('%02d:%02d', floor($m / 60), $m % 60);
	};
	$qs = $a['q'] !== '' ? ';q=' . rawurlencode($a['q']) : '';
	$sections = array(
		'alertspro_section_inbox' => array('all', 'unread', 'priority', 'saved', 'snoozed'),
		'alertspro_section_types' => array('mentions', 'replies', 'reactions', 'forum', 'events', 'members', 'other'),
		'alertspro_section_filtered' => array('muted'),
	);

	echo '
<div id="alertspro" class="ap-centre" data-ap-desktop="', empty($p['desktop']) ? 0 : 1, '" data-ap-labels="', $e(json_encode(alertspro_labels())), '">', alertspro_icons(), '
	<div class="cat_bar"><h3 class="catbg">', $e($txt['alertspro_title']), '</h3></div>
	<div class="ap-shell">
		<nav class="ap-side windowbg" aria-label="', $e($txt['alertspro_views']), '">';
	foreach ($sections as $label => $list)
	{
		echo '
			<div class="ap-side-label">', $e($txt[$label]), '</div>';
		foreach ($list as $f)
		{
			$count = isset($a['counts'][$f]) ? (int) $a['counts'][$f] : 0;
			echo '
			<a class="ap-nav ap-cat-', $e($f), $f === $a['filter'] ? ' ap-on' : '', '" href="', $e($url . ';filter=' . $f . $qs), '"', $f === $a['filter'] ? ' aria-current="page"' : '', '>', alertspro_icon($f), '<span>', $e($txt['alertspro_' . $f]), '</span>', $count ? '<em' . ($f === 'unread' ? ' data-ap-count="unread"' : '') . '>' . $count . '</em>' : '', '</a>';
		}
	}
	echo '
			<div class="ap-side-label">', $e($txt['alertspro_section_native']), '</div>
			<a class="ap-nav" href="', $e($scripturl . '?action=profile;area=showalerts'), '">', alertspro_icon('history'), '<span>', $e($txt['alertspro_native']), '</span></a>
			<a class="ap-nav" href="', $e($scripturl . '?action=profile;area=notification;sa=alerts'), '">', alertspro_icon('sliders'), '<span>', $e($txt['alertspro_native_prefs']), '</span></a>
		</nav>
		<div class="ap-main windowbg">
			<div class="ap-head">
				<h4>', alertspro_icon($a['filter']), $e($txt['alertspro_' . $a['filter']]), '</h4>
				<form class="ap-search" action="', $e($scripturl), '" method="get" role="search">
					<input type="hidden" name="action" value="alertspro"><input type="hidden" name="filter" value="', $e($a['filter']), '">
					', alertspro_icon('search'), '
					<input id="ap-q" type="search" name="q" maxlength="200" value="', $e($a['q']), '" placeholder="', $e($txt['alertspro_search_placeholder']), '" aria-label="', $e($txt['alertspro_search']), '">
				</form>
				<form action="', $e($a['back']), '" method="post" class="ap-readall">', $hidden, '<input type="hidden" name="op" value="readall"><button type="submit" class="button">', alertspro_icon('checks'), $e($txt['alertspro_mark_all']), '</button></form>
				<form action="', $e($a['back']), '" method="post" class="ap-readall" data-ap-confirm="tidy">', $hidden, '<input type="hidden" name="op" value="tidy"><button type="submit" class="button">', alertspro_icon('trash'), $e($txt['alertspro_tidy']), '</button></form>
			</div>
			<form action="', $e($a['back']), '" method="post" id="ap-bulk">', $hidden, '
				<div class="ap-bulk">
					<label class="ap-check"><input type="checkbox" id="ap-select" aria-label="', $e($txt['alertspro_select']), '"></label>
					<span class="ap-bulk-count" id="ap-selcount">', $e($txt['alertspro_select']), '</span>
					<select name="op" id="ap-op" aria-label="', $e($txt['alertspro_action']), '">';
	$ops = array('read', 'unread', 'save', 'unsave', 'priority', 'unpriority');
	if ($a['snooze'])
		$ops = array_merge($ops, array_keys(alertspro_snooze_ops()), array('unsnooze'));
	$ops = array_merge($ops, array('mute_member', 'mute_topic', 'delete'));
	foreach ($ops as $op)
		echo '<option value="', $e($op), '">', $e($txt['alertspro_op_' . $op]), '</option>';
	echo '</select>
					<button class="button" type="submit">', $e($txt['alertspro_apply']), '</button>
				</div>
				<div class="ap-list" data-ap-list>';
	template_alertspro_list($a['groups'], 'centre', $a['snooze'], in_array($a['filter'], array('all', 'unread'), true) && $a['q'] === '' && !$a['page'] ? 'alertspro_empty_all' : 'alertspro_empty_filter');
	echo '
				</div>
			</form>
			<div class="ap-pager">';
	$base = $url . ';filter=' . $a['filter'] . $qs . ';page=';
	echo $a['page'] > 0 ? '<a class="button" href="' . $e($base . ($a['page'] - 1)) . '">' . $e($txt['alertspro_previous']) . '</a>' : '<span></span>';
	echo '<span class="ap-pager-n">', $e(sprintf($txt['alertspro_page'], $a['page'] + 1)), '</span>';
	echo $a['more'] ? '<a class="button" href="' . $e($base . ($a['page'] + 1)) . '">' . $e($txt['alertspro_next']) . '</a>' : '<span></span>';
	echo '
			</div>
			<p class="ap-keys">', alertspro_icon('keyboard'), $e($txt['alertspro_shortcuts']), '</p>
		</div>
	</div>

	<details class="ap-prefs windowbg" id="ap-preferences">
		<summary>', alertspro_icon('sliders'), $e($txt['alertspro_preferences']), '</summary>
		<form action="', $e($a['back']), '" method="post">', $hidden, '<input type="hidden" name="op" value="preferences">
			<div class="ap-pref-grid">
				<fieldset>
					<legend>', $e($txt['alertspro_pref_display']), '</legend>
					<label class="ap-switch"><input type="checkbox" name="group_alerts" value="1"', empty($p['group_alerts']) ? '' : ' checked', '><span></span>', $e($txt['alertspro_pref_group_alerts']), '</label>
					<label class="ap-switch"><input type="checkbox" name="start_tab" value="1"', empty($p['start_tab']) ? '' : ' checked', '><span></span>', $e($txt['alertspro_pref_start_tab']), '</label>
				</fieldset>
				<fieldset>
					<legend>', $e($txt['alertspro_pref_notify']), '</legend>
					<label class="ap-switch"><input type="checkbox" name="sound" value="1"', empty($p['sound']) ? '' : ' checked', '><span></span>', $e($txt['alertspro_pref_sound']), '</label>
					<label class="ap-switch"><input type="checkbox" name="desktop" value="1"', empty($p['desktop']) ? '' : ' checked', '><span></span>', $e($txt['alertspro_pref_desktop']), '</label>
					<button type="button" id="ap-desktop" class="button">', $e($txt['alertspro_desktop_request']), '</button>
				</fieldset>
				<fieldset>
					<legend>', $e($txt['alertspro_pref_quiet']), '</legend>
					<label class="ap-field"><span>', $e($txt['alertspro_dnd']), (int) $p['dnd_until'] > time() ? ' <em>' . $e(sprintf($txt['alertspro_dnd_active'], alertspro_plain(timeformat((int) $p['dnd_until'])))) . '</em>' : '', '</span><select name="dnd">';
	foreach (array(-1, 0, 60, 480, 1440) as $v)
		echo '<option value="', $v, '">', $e($txt['alertspro_dnd_' . ($v === -1 ? 'keep' : $v)]), '</option>';
	echo '</select></label>
					<div class="ap-two">
						<label class="ap-field"><span>', $e($txt['alertspro_quiet_start']), '</span><input type="time" name="quiet_start" value="', $e($time($p['quiet_start'])), '"></label>
						<label class="ap-field"><span>', $e($txt['alertspro_quiet_end']), '</span><input type="time" name="quiet_end" value="', $e($time($p['quiet_end'])), '"></label>
					</div>
				</fieldset>
				<fieldset class="ap-wide">
					<legend>', $e($txt['alertspro_pref_muted']), '</legend>';
	foreach (array('members' => 'muted_members', 'topics' => 'muted_topics') as $kind => $key)
	{
		echo '
					<div class="ap-field"><span>', $e($txt['alertspro_' . $key]), '</span><div class="ap-chips" data-ap-chips="', $kind, '">';
		if (!$a['muted'][$kind])
			echo '<span class="ap-chips-none">', $e($txt['alertspro_none']), '</span>';
		foreach ($a['muted'][$kind] as $id => $name)
			echo '<span class="ap-mchip">', $e($name), '<button type="button" data-ap-op="unmute_', $kind === 'members' ? 'member' : 'topic', '" data-ap-target="', (int) $id, '" title="', $e($txt['alertspro_unmute']), '" aria-label="', $e($txt['alertspro_unmute'] . ': ' . $name), '">', alertspro_icon('x'), '</button></span>';
		echo '</div></div>';
	}
	echo '
					<details class="ap-adv"><summary>', $e($txt['alertspro_edit_ids']), '</summary>
						<label class="ap-field"><span>', $e($txt['alertspro_muted_members_ids']), '</span><input type="text" name="muted_members" value="', $e($p['muted_members']), '" maxlength="2200" inputmode="numeric"></label>
						<label class="ap-field"><span>', $e($txt['alertspro_muted_topics_ids']), '</span><input type="text" name="muted_topics" value="', $e($p['muted_topics']), '" maxlength="2200" inputmode="numeric"></label>
					</details>
				</fieldset>
			</div>
			<p class="smalltext ap-scope">', $e($txt['alertspro_scope']), '</p>
			<div class="ap-pref-save"><button type="submit" class="button">', $e($txt['alertspro_save_prefs']), '</button></div>
		</form>
	</details>
</div>';
}
