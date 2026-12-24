<?php
/**
 * Spiders Pro - admin templates
 *
 * @package SpidersPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

/** The line on other mods' pages. */
function template_spiderspro_pointer_above()
{
	global $context;
	echo '
	<div class="infobox spiderspro_pointer">', $context['spiderspro_pointer'], '</div>';
}
function template_spiderspro_pointer_below()
{
}

/** What just happened, and whether SMF is tracking spiders at all. */
function spiderspro_top()
{
	global $context, $txt, $scripturl;

	if ($context['spiderspro_done'])
		echo '
	<div class="', $context['spiderspro_done'][1] ? 'infobox' : 'errorbox', '">', $context['spiderspro_done'][0], '</div>';
	if ($context['spiderspro_off'])
		echo '
	<div class="noticebox">', sprintf($txt['spiderspro_off'], $scripturl . '?action=admin;area=sengines;sa=settings'), '</div>';
}

function spiderspro_session()
{
	global $context;
	return '<input type="hidden" name="' . $context['session_var'] . '" value="' . $context['session_id'] . '">';
}

function template_spiderspro_overview()
{
	global $context, $txt, $modSettings;

	$s = $context['spiderspro'];
	spiderspro_top();

	echo '
	<div class="spiderspro_cards">
		<div class="windowbg"><span>', $txt['spiderspro_card_new'], '</span><strong>', comma_format($s['waiting']), '</strong><small>', $txt['spiderspro_card_new_sub'], '</small></div>
		<div class="windowbg"><span>', $txt['spiderspro_card_visits'], '</span><strong>', comma_format($s['visits']), '</strong><small>', $txt['spiderspro_card_visits_sub'], '</small></div>
		<div class="windowbg"><span>', $txt['spiderspro_card_active'], '</span><strong>', comma_format($s['active']), '</strong><small>', sprintf($txt['spiderspro_card_active_sub'], comma_format($s['spiders'])), '</small></div>
	</div>';

	if ($s['visits'])
	{
		echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['spiderspro_by_type'], '</h3></div>
	<div class="windowbg spiderspro_bars">';
		$most = max($s['types']);
		foreach ($s['types'] as $type => $n)
			echo '
		<a href="', $context['spiderspro_url'], ';sa=spiders;type=', $type, '">', $txt['spiderspro_type_' . $type], '</a>
		<div class="spiderspro_', $type, '"><i style="width:', max(0.5, round($n / $most * 100, 1)), '%"></i></div>
		<span>', comma_format($n), '</span>';
		echo '
	</div>';
	}

	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['spiderspro_new'], '</h3></div>';
	if (!$s['new'])
		echo '
	<div class="windowbg">', $txt[empty($modSettings['spiderspro_catch']) ? 'spiderspro_new_off' : 'spiderspro_new_none'], '</div>';
	else
	{
		echo '
	<div class="information">', $txt['spiderspro_new_help'], '</div>';
		foreach ($s['new'] as $row)
		{
			echo '
	<form action="', $context['spiderspro_url'], ';sa=overview" method="post" accept-charset="', $context['character_set'], '" class="windowbg spiderspro_new">
		<div class="spiderspro_agent"><code>', spiderspro_e($row['user_agent']), '</code></div>
		<div class="spiderspro_count"><strong>', comma_format($row['hits']), '</strong> ', strtolower($txt['spiderspro_visits']), '<small>', $txt['spiderspro_last'], ': ', timeformat($row['last_seen']), '</small><small>', sprintf($txt['spiderspro_first'], timeformat($row['first_seen'])), '</small></div>
		<div class="spiderspro_fields">
			<label>', $txt['spiderspro_name'], ' <input type="text" name="name" maxlength="100" value="', spiderspro_e($row['name']), '"></label>
			<label>', $txt['spiderspro_match'], ' <input type="text" name="match" maxlength="255" value="', spiderspro_e($row['name']), '"></label>
			<label>', $txt['spiderspro_category'], ' <select name="type">';
			foreach (spiderspro_types() as $type)
				echo '<option value="', $type, '"', $type === $row['type'] ? ' selected' : '', '>', $txt['spiderspro_type_' . $type], '</option>';
			echo '</select></label>
			<span>
				<input type="submit" name="add" value="', $txt['spiderspro_add'], '" class="button">
				<input type="submit" name="ignore" value="', $txt['spiderspro_ignore'], '" class="button">
			</span>
		</div>
		<input type="hidden" name="token" value="', spiderspro_e($row['token']), '">', spiderspro_session(), '
	</form>';
		}
		if ($s['more'])
			echo '
	<div class="windowbg">', sprintf($txt['spiderspro_new_more'], comma_format($s['more'])), '</div>';
	}

	if ($s['ignored'])
	{
		echo '
	<details class="windowbg spiderspro_ignored">
		<summary>', sprintf($txt['spiderspro_ignored_list'], comma_format(count($s['ignored']))), '</summary>';
		foreach ($s['ignored'] as $row)
			echo '
		<form action="', $context['spiderspro_url'], ';sa=overview" method="post" accept-charset="', $context['character_set'], '">
			<span><strong>', spiderspro_e($row['name']), '</strong> <code>', spiderspro_e($row['user_agent']), '</code></span>
			<input type="submit" name="unignore" value="', $txt['spiderspro_unignore'], '" class="button">
			<input type="hidden" name="token" value="', spiderspro_e($row['token']), '">', spiderspro_session(), '
		</form>';
		echo '
	</details>';
	}
}

function template_spiderspro_spiders()
{
	global $context, $txt, $scripturl;

	$s = $context['spiderspro'];
	spiderspro_top();

	echo '
	<form action="', $context['spiderspro_url'], ';sa=spiders" method="post" accept-charset="', $context['character_set'], '">
		<div class="cat_bar"><h3 class="catbg">', $txt['spiderspro_groups'], '</h3></div>
		<div class="information">', $txt['spiderspro_groups_help'], '</div>
		<div class="spiderspro_types">';
	foreach ($s['types'] as $type => $n)
	{
		if (!$n['total'] && !$n['shown'])
			continue;
		echo '
			<div class="windowbg spiderspro_', $type, $type === $s['type'] ? ' is_shown' : '', '">
				', $n['total'] ? '<input type="checkbox" name="types[]" value="' . $type . '" aria-label="' . $txt['spiderspro_type_' . $type] . '">' : '<i></i>', '
				<a href="', $context['spiderspro_url'], ';sa=spiders;type=', $type, '#spiderspro_list"><strong>', $txt['spiderspro_type_' . $type], '</strong>
				<small>', $n['total'] ? sprintf($txt['spiderspro_n_of'], $n['have'], $n['total']) : sprintf($txt['spiderspro_n_own'], $n['shown']), '</small>
				<small>', sprintf($txt['spiderspro_n_month'], comma_format($n['month'])), '</small></a>
			</div>';
	}
	echo '
		</div>
		<div class="windowbg spiderspro_actions">
			<input type="submit" name="add" value="', $txt['spiderspro_add_ticked'], '" class="button">
			<input type="submit" name="remove" value="', $txt['spiderspro_remove_ticked'], '" class="button you_sure" data-confirm="', $txt['spiderspro_remove_sure'], '">
			<label><input type="checkbox" name="with_visits" value="1"> ', $txt['spiderspro_with_visits'], '</label>
			', spiderspro_session(), '
		</div>
	</form>

	<div class="cat_bar" id="spiderspro_list"><h3 class="catbg">', $txt['spiderspro_type_' . $s['type']], '</h3></div>';
	if (!$s['rows'])
	{
		echo '
	<div class="windowbg">', $txt['spiderspro_empty'], '</div>';
		return;
	}
	echo '
	<table class="table_grid spiderspro_table">
		<thead><tr class="title_bar"><th class="lefttext">', $txt['spiderspro_spider'], '</th><th class="lefttext">', $txt['spiderspro_what'], '</th><th class="spiderspro_num">', $txt['spiderspro_30days'], '</th><th class="lefttext">', $txt['spiderspro_last'], '</th></tr></thead>
		<tbody>';
	foreach ($s['rows'] as $row)
	{
		echo '
			<tr class="windowbg">
				<td><strong>', spiderspro_e($row['name']), '</strong><code>', spiderspro_e($row['agent']), '</code></td>
				<td>', $row['info'] !== '' ? $row['info'] : $txt['spiderspro_no_info'], '<small>';
		if ($row['url'] !== '')
			echo '<a href="', spiderspro_e($row['url']), '" target="_blank" rel="noopener nofollow">', spiderspro_e($row['operator']), '</a> &middot; ';
		echo '<a href="', $scripturl, '?action=admin;area=sengines;sa=editspiders;sid=', $row['id'], '">', $txt['spiderspro_edit'], '</a>';
		if ($row['bi'] !== '')
			echo ' &middot; <a href="', $scripturl, '?action=admin;area=botinsights;sa=overview;bot=', urlencode($row['bi']), '">', $txt['spiderspro_in_bi'], '</a>';
		echo '</small></td>
				<td class="spiderspro_num">', $row['month'] ? comma_format($row['month']) : '<span class="spiderspro_quiet">0</span>', '</td>
				<td class="spiderspro_when">', $row['last'] ? timeformat($row['last']) : '<span class="spiderspro_quiet">' . $txt['spiderspro_never'] . '</span>', '</td>
			</tr>';
	}
	echo '
		</tbody>
	</table>';
}

function template_spiderspro_engines()
{
	global $context, $txt, $scripturl;

	$s = $context['spiderspro'];
	spiderspro_top();
	if ($s['seo'] && !$s['robots'])
		echo '
	<div class="noticebox">', $txt['spiderspro_eng_no_robots'], '</div>';

	foreach ($s['rows'] as $type => $rows)
	{
		echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['spiderspro_eng_' . $type], '</h3></div>
	<table class="table_grid spiderspro_table">
		<thead><tr class="title_bar"><th class="lefttext">', $txt['spiderspro_eng_engine'], '</th><th class="spiderspro_num">', $txt['spiderspro_30days'], '</th><th class="lefttext">', $txt['spiderspro_last'], '</th>', $s['seo'] || $s['bi'] ? '<th class="lefttext">' . $txt['spiderspro_eng_state'] . '</th>' : '', $s['seo'] ? '<th class="lefttext">' . $txt['spiderspro_eng_told'] . '</th>' : '', '</tr></thead>
		<tbody>';
		foreach ($rows as $row)
		{
			echo '
			<tr class="windowbg">
				<td><strong>', $row['name'], '</strong><code>', $row['token'], '</code></td>
				<td class="spiderspro_num">', $row['bot'] !== '' ? '<a href="' . $scripturl . '?action=admin;area=botinsights;sa=overview;bot=' . urlencode($row['bot']) . '">' . comma_format($row['hits']) . '</a>' : comma_format($row['hits']),
				$row['verified'] ? '<small>' . sprintf($txt['spiderspro_eng_verified'], comma_format($row['verified'])) . '</small>' : '', '</td>
				<td class="spiderspro_when">', $row['last'] ? timeformat($row['last']) : ($row['day'] ? timeformat(gmmktime(12, 0, 0, (int) substr($row['day'], 4, 2), (int) substr($row['day'], 6, 2), (int) substr($row['day'], 0, 4)), '%d %b %Y') : '<span class="spiderspro_quiet">' . $txt['spiderspro_eng_not_yet'] . '</span>'), '</td>';
			if ($s['seo'] || $s['bi'])
				echo '
				<td>', $row['blocked'] ? '<span class="spiderspro_shut">' . $txt['spiderspro_eng_blocked'] . '</span>' : ($row['robots'] === false ? '<span class="spiderspro_shut">' . $txt['spiderspro_eng_robots'] . '</span>' : '<span class="spiderspro_open">' . $txt['spiderspro_eng_open'] . '</span>'), '</td>';
			if ($s['seo'])
				echo '
				<td>', $row['told'] ? $txt['spiderspro_eng_indexnow'] : '<span class="spiderspro_quiet">' . ($s['sitemap'] ? $txt['spiderspro_eng_sitemap'] : '&ndash;') . '</span>', '</td>';
			echo '
			</tr>';
		}
		echo '
		</tbody>
	</table>';
	}

	echo '
	<div class="windowbg">';
	if ($s['seo'] || $s['bi'])
		echo $txt['spiderspro_eng_help'], ' ', $s['seo'] ? '<a href="' . $scripturl . '?action=admin;area=skullseo;sa=checks">' . $txt['spiderspro_eng_more_seo'] . '</a>' : '', $s['seo'] && $s['bi'] ? ' &middot; ' : '', $s['bi'] ? '<a href="' . $scripturl . '?action=admin;area=botinsights">' . $txt['spiderspro_eng_more_bi'] . '</a>' : '';
	if (!$s['seo'])
		echo ' ', $txt['spiderspro_eng_get_seo'];
	if (!$s['bi'])
		echo ' ', $txt['spiderspro_eng_get_bi'];
	echo '</div>';
}

function template_spiderspro_cleanup()
{
	global $context, $txt;

	$rows = $context['spiderspro']['rows'];
	spiderspro_top();
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['spiderspro_gone_list'], '</h3></div>';
	if (!$rows)
	{
		echo '
	<div class="windowbg">', $txt['spiderspro_gone_none'], '</div>';
		return;
	}
	echo '
	<div class="information">', $txt['spiderspro_gone_help'], '</div>
	<form action="', $context['spiderspro_url'], ';sa=cleanup" method="post" accept-charset="', $context['character_set'], '">
		<table class="table_grid spiderspro_table">
			<thead><tr class="title_bar"><th></th><th class="lefttext">', $txt['spiderspro_spider'], '</th><th class="lefttext">', $txt['spiderspro_gone_why'], '</th><th class="spiderspro_num">', $txt['spiderspro_gone_hits'], '</th><th class="lefttext">', $txt['spiderspro_last'], '</th></tr></thead>
			<tbody>';
	foreach ($rows as $row)
		echo '
				<tr class="windowbg">
					<td class="centercol"><input type="checkbox" name="ids[]" value="', $row['id'], '"', $row['hits'] ? '' : ' checked', ' aria-label="', spiderspro_e($row['name']), '"></td>
					<td><strong>', spiderspro_e($row['name']), '</strong><code>', spiderspro_e($row['agent']), '</code></td>
					<td>', $row['why'], '</td>
					<td class="spiderspro_num">', comma_format($row['hits']), '</td>
					<td class="spiderspro_when">', $row['last'] ? timeformat($row['last']) : '<span class="spiderspro_quiet">' . $txt['spiderspro_never'] . '</span>', '</td>
				</tr>';
	echo '
			</tbody>
		</table>
		<input type="submit" name="clean" value="', $txt['spiderspro_gone_remove'], '" class="button you_sure" data-confirm="', $txt['spiderspro_gone_sure'], '">
		', spiderspro_session(), '
	</form>';
}

function template_spiderspro_settings()
{
	global $context, $txt, $modSettings, $scripturl;

	$s = $context['spiderspro'];
	spiderspro_top();
	$box = function ($key, $help) use ($txt, $modSettings)
	{
		echo '
			<label class="spiderspro_set"><input type="checkbox" name="', $key, '" value="1"', empty($modSettings[$key]) ? '' : ' checked', '><span><strong>', $txt[$key], '</strong><small>', $help, '</small></span></label>';
	};
	echo '
	<form action="', $context['spiderspro_url'], ';sa=settings" method="post" accept-charset="', $context['character_set'], '">
		<div class="cat_bar"><h3 class="catbg">', $txt['settings'], '</h3></div>
		<div class="windowbg">';
	$box('spiderspro_catch', $txt['spiderspro_catch_help']);
	echo '
			<label class="spiderspro_set spiderspro_keep">', $txt['spiderspro_keep'], ' <input type="number" name="spiderspro_keep" min="7" max="365" value="', (int) ($modSettings['spiderspro_keep'] ?? 60), '"> ', $txt['spiderspro_days'], '</label>';
	$box('spiderspro_labels', sprintf($txt['spiderspro_labels_help'], $scripturl . '?action=admin;area=sengines;sa=settings')
		. (!empty($modSettings['no_guest_logging']) ? '<em>' . sprintf($txt['spiderspro_labels_guests'], $txt['no_guest_logging'], $scripturl . '?action=admin;area=featuresettings;sa=basic') . '</em>' : (empty($modSettings['show_spider_online']) ? '<em>' . $txt['spiderspro_labels_hidden'] . '</em>' : '')));
	$box('spiderspro_share', $txt['spiderspro_share_help'] . (!$s['bi'] ? '<em>' . $txt['spiderspro_share_none'] . '</em>' : ($s['strict'] ? '<em>' . $txt['spiderspro_share_strict'] . '</em>' : '')));
	echo '
			<input type="submit" name="save" value="', $txt['spiderspro_save'], '" class="button">
			', spiderspro_session(), '
		</div>
	</form>';
}
