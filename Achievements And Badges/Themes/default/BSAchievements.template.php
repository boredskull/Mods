<?php
/**
 * Achievements and Badges - templates.
 *
 * @package Achievements and Badges
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

/**
 * Escape for HTML output without double-encoding language entities.
 */
function bsa_e($text)
{
	return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8', false);
}

/**
 * Profile > Achievements
 */
function template_bsa_profile()
{
	global $context, $txt;

	$b = $context['bsa'];
	$percent = $b['total'] > 0 ? (int) floor($b['earned'] / $b['total'] * 100) : 0;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">
			<span class="main_icons members"></span> ', $txt['bsa_profile_tab'], '
		</h3>
	</div>';

	if ($b['saved'])
		echo '
	<div class="infobox">', $txt['bsa_feature_saved'], '</div>';

	echo '
	<div class="windowbg bsa_summary">
		<div class="bsa_summary_text">
			<strong>', sprintf($txt['bsa_summary'], comma_format($b['earned']), comma_format($b['total'])), '</strong>',
			$b['points'] !== null ? '<span class="bsa_points">' . sprintf($txt['bsa_points_total'], $b['points']) . '</span>' : '', '
		</div>
		<div class="bsa_bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="', $percent, '"><span style="width: ', $percent, '%;"></span></div>
		<div class="bsa_summary_links">
			<a href="', $b['directory_url'], '">', $txt['bsa_view_directory'], '</a>', $b['award_url'] !== '' ? ' &middot; <a href="' . $b['award_url'] . '">' . $txt['bsa_award_this_member'] . '</a>' : '', '
		</div>
	</div>';

	if ($b['can_feature'])
		echo '
	<form action="', $b['form_url'], '" method="post" accept-charset="UTF-8" id="bsa_feature_form">
		<div class="noticebox bsa_feature_note">
			<strong>', $txt['bsa_feature_title'], '</strong><br>
			', sprintf($txt['bsa_feature_desc'], $b['cap']), '
			<span class="bsa_feature_warn" id="bsa_feature_warn" hidden>', sprintf($txt['bsa_feature_too_many'], $b['cap']), '</span>
		</div>';

	if ($b['earned'] === 0)
		echo '
	<div class="windowbg">', $b['is_own'] ? $txt['bsa_no_badges_own'] : $txt['bsa_no_badges'], '</div>';

	foreach ($b['categories'] as $cat)
	{
		echo '
	<div class="title_bar">
		<h4 class="titlebg">', bsa_e($cat['name']), '</h4>
	</div>
	<div class="bsa_grid">';

		foreach (array_merge($cat['earned'], $cat['locked']) as $badge)
			template_bsa_card($badge, $b['can_feature']);

		echo '
	</div>';
	}

	if ($b['can_feature'])
		echo '
		<div class="bsa_feature_bar">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="submit" name="bsa_feature_save" value="', $txt['bsa_feature_save'], '" class="button">
		</div>
	</form>
	<script>
		(function () {
			var form = document.getElementById("bsa_feature_form"), cap = ', (int) $b['cap'], ', warn = document.getElementById("bsa_feature_warn");
			if (!form)
				return;
			form.addEventListener("change", function (e) {
				if (e.target.name !== "bsa_featured[]")
					return;
				var ticked = form.querySelectorAll("input[name=\'bsa_featured[]\']:checked");
				if (ticked.length > cap)
					e.target.checked = false;
				warn.hidden = ticked.length <= cap;
			});
		})();
	</script>';
}

/**
 * One badge card.
 *
 * @param array $badge
 * @param bool $can_feature
 */
function template_bsa_card($badge, $can_feature)
{
	global $txt;

	$classes = array('bsa_card', $badge['held'] ? 'bsa_held' : 'bsa_locked');
	if ($badge['rarity'] !== '')
		$classes[] = 'bsa_rarity_' . $badge['rarity'];

	echo '
		<div class="', implode(' ', $classes), '">
			<img class="bsa_card_icon" src="', bsa_e($badge['icon']), '" width="48" height="48" alt="">
			<div class="bsa_card_body">
				<div class="bsa_card_head">
					<strong class="bsa_card_name">', !empty($badge['href']) ? '<a href="' . $badge['href'] . '">' . bsa_e($badge['label']) . '</a>' : bsa_e($badge['label']), '</strong>';

	if ($badge['rarity'] !== '')
		echo '
					<span class="bsa_chip bsa_chip_', $badge['rarity'], '" title="', sprintf($txt['bsa_held_by'], $badge['rarity_pct']), '">', $txt['bsa_rarity_' . $badge['rarity']], '</span>';

	echo '
				</div>
				<p class="bsa_card_desc">', bsa_e($badge['description']), '</p>';

	if (!empty($badge['tiers']))
	{
		echo '
				<ul class="bsa_tiers">';
		foreach ($badge['tiers'] as $i => $tier)
			echo '
					<li class="bsa_tier_', $i + 1, $tier['reached'] ? ' bsa_reached' : '', '">', bsa_e($tier['name']), ' ', $tier['threshold'], '</li>';
		echo '
				</ul>';
	}

	if ($badge['progress'] !== null)
		echo '
				<div class="bsa_progress">
					<div class="bsa_bar"><span style="width: ', $badge['progress']['percent'], '%;"></span></div>
					<span class="bsa_progress_text">', sprintf($txt['bsa_progress'], $badge['progress']['current'], $badge['progress']['target']), '</span>
				</div>';
	elseif ($badge['held'] && $badge['tier_count'] > 1 && $badge['level'] >= $badge['max_level'])
		echo '
				<div class="bsa_maxed">', $txt['bsa_max_tier'], '</div>';

	if ($badge['held'])
	{
		echo '
				<div class="bsa_card_foot">
					<span class="bsa_card_date">', sprintf($txt['bsa_earned_on'], $badge['awarded_at']), '</span>';

		if ($can_feature)
			echo '
					<label class="bsa_feature"><input type="checkbox" name="bsa_featured[]" value="', $badge['id'], '"', $badge['featured'] ? ' checked' : '', '> ', $txt['bsa_featured'], '</label>';

		echo '
				</div>';
	}

	echo '
			</div>
		</div>';
}

/**
 * Tabs for the directory pages.
 */
function template_bsa_tabs()
{
	global $context;

	if (count($context['bsa_tabs']) < 2)
		return;

	echo '
	<div class="buttonlist bsa_tabs">';
	foreach ($context['bsa_tabs'] as $key => $tab)
		echo '
		<a href="', $tab['url'], '" class="button', $context['bsa_tab'] === $key ? ' active' : '', '">', $tab['label'], '</a>';
	echo '
	</div>';
}

/**
 * ?action=badges: every badge by category.
 */
function template_bsa_directory()
{
	global $context, $txt;

	$d = $context['bsa_directory'];

	echo '
	<div class="cat_bar">
		<h3 class="catbg"><span class="main_icons members"></span> ', $txt['bsa_directory'], '</h3>
	</div>';

	template_bsa_tabs();

	echo '
	<div class="windowbg bsa_dir_intro">', $d['is_guest'] ? sprintf($txt['bsa_dir_intro_guest'], comma_format($d['total'])) : sprintf($txt['bsa_dir_intro'], comma_format($d['held']), comma_format($d['total'])), '</div>';

	foreach ($d['categories'] as $cat)
	{
		echo '
	<div class="title_bar">
		<h4 class="titlebg">', bsa_e($cat['name']), '</h4>
	</div>
	<div class="bsa_grid">';
		foreach ($cat['badges'] as $b)
		{
			echo '
		<div class="bsa_card ', $b['held'] ? 'bsa_held' : 'bsa_dir_card', $b['rarity'] !== '' ? ' bsa_rarity_' . $b['rarity'] : '', '">
			<a href="', $b['secret'] ? '#' : $b['href'], '"><img class="bsa_card_icon" src="', bsa_e($b['icon']), '" width="48" height="48" alt=""></a>
			<div class="bsa_card_body">
				<div class="bsa_card_head">
					<strong class="bsa_card_name">', $b['secret'] ? bsa_e($b['label']) : '<a href="' . $b['href'] . '">' . bsa_e($b['label']) . '</a>', '</strong>';
			if ($b['rarity'] !== '')
				echo '
					<span class="bsa_chip bsa_chip_', $b['rarity'], '" title="', sprintf($txt['bsa_held_by'], $b['rarity_pct']), '">', $txt['bsa_rarity_' . $b['rarity']], '</span>';
			echo '
				</div>
				<p class="bsa_card_desc">', bsa_e($b['description']), '</p>';
			if (!empty($b['tiers']))
			{
				echo '
				<ul class="bsa_tiers">';
				foreach ($b['tiers'] as $i => $t)
					echo '
					<li class="bsa_tier_', $i + 1, $t['reached'] ? ' bsa_reached' : '', '">', bsa_e($t['name']), ' ', $t['threshold'], '</li>';
				echo '
				</ul>';
			}
			echo '
				<div class="bsa_card_foot">
					<span class="bsa_card_date">', sprintf($txt['bsa_holders'], $b['holders']), '</span>', $b['held'] ? '<span class="bsa_you_have">' . ($b['level_name'] !== '' ? sprintf($txt['bsa_you_have_tier'], $b['level_name']) : $txt['bsa_you_have']) . '</span>' : '', '
				</div>
			</div>
		</div>';
		}
		echo '
	</div>';
	}
}

/**
 * ?action=badges;sa=view;id=N
 */
function template_bsa_badge()
{
	global $context, $txt;

	$b = $context['bsa_badge'];

	echo '
	<div class="cat_bar">
		<h3 class="catbg"><span class="main_icons members"></span> ', bsa_e($b['label']), '</h3>
	</div>';

	template_bsa_tabs();

	echo '
	<div class="windowbg bsa_badge_hero', $b['rarity'] !== '' ? ' bsa_rarity_' . $b['rarity'] : '', '">
		<img src="', bsa_e($b['icon']), '" width="96" height="96" alt="" class="bsa_hero_icon">
		<div class="bsa_hero_body">
			<h2 class="bsa_hero_title">', bsa_e($b['label']), '</h2>
			<p class="bsa_hero_desc">', bsa_e($b['description']), '</p>
			<p class="bsa_hero_meta">';
	if ($b['category'] !== '')
		echo '
				<span>', bsa_e($b['category']), '</span>';
	if ($b['rarity'] !== '')
		echo '
				<span class="bsa_chip bsa_chip_', $b['rarity'], '">', $txt['bsa_rarity_' . $b['rarity']], '</span>
				<span>', sprintf($txt['bsa_held_by'], $b['rarity_pct']), '</span>';
	echo '
				<span>', sprintf($txt['bsa_holders'], $b['holders']), '</span>';
	if ($b['manual'])
		echo '
				<span>', $txt['bsa_manual_note'], '</span>';
	if ($b['window']['starts'] !== '' || $b['window']['ends'] !== '')
		echo '
				<span>', sprintf($txt['bsa_window'], $b['window']['starts'] !== '' ? $b['window']['starts'] : '&hellip;', $b['window']['ends'] !== '' ? $b['window']['ends'] : '&hellip;'), '</span>';
	echo '
			</p>';

	if ($b['my_level'] > 0)
		echo '
			<p class="bsa_you_have">', $b['my_level_name'] !== '' ? sprintf($txt['bsa_you_have_tier'], $b['my_level_name']) : $txt['bsa_you_have'], '</p>';

	if ($b['progress'] !== null)
		echo '
			<div class="bsa_progress bsa_hero_progress">
				<div class="bsa_bar"><span style="width: ', $b['progress']['percent'], '%;"></span></div>
				<span class="bsa_progress_text">', sprintf($txt['bsa_progress'], $b['progress']['current'], $b['progress']['target']), '</span>
			</div>';

	echo '
		</div>
	</div>';

	if (count($b['tiers']) > 1 || $b['show_thresholds'])
	{
		echo '
	<div class="title_bar"><h4 class="titlebg">', $txt['bsa_tiers_title'], '</h4></div>
	<div class="bsa_tier_cards">';
		foreach ($b['tiers'] as $t)
			echo '
		<div class="windowbg bsa_tier_card', $t['reached'] ? ' bsa_reached' : '', '">
			<img src="', bsa_e($t['icon']), '" width="56" height="56" alt="">
			<strong>', bsa_e($t['name']), '</strong>', $b['show_thresholds'] ? '
			<span>' . sprintf($txt['bsa_tier_needs'], $t['threshold']) . '</span>' : '', '
			<span class="smalltext">', sprintf($txt['bsa_tier_points'], $t['points']), ' &middot; ', sprintf($txt['bsa_holders'], $t['holders']), '</span>
		</div>';
		echo '
	</div>';
	}

	echo '
	<div class="title_bar"><h4 class="titlebg">', $txt['bsa_recent_holders'], '</h4></div>
	<div class="windowbg">';
	if ($b['first'] !== null)
		echo '
		<p class="bsa_first">', sprintf($txt['bsa_first_earned'], '<a href="' . $b['first']['href'] . '">' . bsa_e($b['first']['name']) . '</a>', $b['first']['time']), '</p>';
	if (empty($b['recent']))
		echo '
		<p>', $txt['bsa_nobody_yet'], '</p>';
	else
	{
		echo '
		<ul class="bsa_holder_list">';
		foreach ($b['recent'] as $h)
			echo '
			<li>
				<a href="', $h['href'], '">', $h['avatar'] !== '' ? '<img src="' . bsa_e($h['avatar']) . '" alt="" class="bsa_holder_avatar" loading="lazy">' : '', '<span>', bsa_e($h['name']), '</span></a>
				<span class="smalltext">', $h['level'] !== '' ? bsa_e($h['level']) . ' &middot; ' : '', $h['time'], '</span>
			</li>';
		echo '
		</ul>';
	}
	echo '
	</div>';
}

/**
 * ?action=badges;sa=leaders
 */
function template_bsa_leaders()
{
	global $context, $txt;

	$l = $context['bsa_leaders'];

	echo '
	<div class="cat_bar">
		<h3 class="catbg"><span class="main_icons stats"></span> ', $txt['bsa_leaderboard'], '</h3>
	</div>';

	template_bsa_tabs();

	echo '
	<div class="windowbg bsa_period">
		<a href="', $l['all_url'], '" class="button', $l['period'] === 'all' ? ' active' : '', '">', $txt['bsa_all_time'], '</a>
		<a href="', $l['month_url'], '" class="button', $l['period'] === 'month' ? ' active' : '', '">', $txt['bsa_this_month'], '</a>
	</div>
	<table class="table_grid bsa_leader_table">
		<thead>
			<tr class="title_bar">
				<th scope="col" class="centercol">#</th>
				<th scope="col">', $txt['bsa_log_member'], '</th>
				<th scope="col" class="centercol">', $txt['bsa_points_col'], '</th>
				<th scope="col" class="centercol">', $txt['bsa_badges'], '</th>
			</tr>
		</thead>
		<tbody>';
	if (empty($l['rows']))
		echo '
			<tr class="windowbg"><td colspan="4" class="centertext">', $txt['bsa_nobody_yet'], '</td></tr>';
	foreach ($l['rows'] as $r)
		echo '
			<tr class="windowbg bsa_rank_', $r['rank'] <= 3 ? $r['rank'] : 'n', '">
				<td class="centercol bsa_rank">', $r['rank'], '</td>
				<td><a href="', $r['href'], '" class="bsa_leader_name">', $r['avatar'] !== '' ? '<img src="' . bsa_e($r['avatar']) . '" alt="" class="bsa_holder_avatar" loading="lazy">' : '', bsa_e($r['name']), '</a></td>
				<td class="centercol"><strong>', $r['points'], '</strong></td>
				<td class="centercol">', $r['badges'], '</td>
			</tr>';
	echo '
		</tbody>
	</table>';
}
