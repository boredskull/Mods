<?php
/**
 * Bot Insights - admin templates
 *
 * @package BotInsights
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.4.1
 */

/**
 * Escape for HTML.
 *
 * @param mixed $value
 * @return string
 */
function bi_e($value)
{
	return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Format a whole number.
 *
 * @param int|float $n
 * @return string
 */
function bi_n($n)
{
	return comma_format((int) $n);
}

/**
 * YYYYMMDD to a short readable date.
 *
 * @param int $day
 * @param string $format
 * @return string
 */
function bi_day($day, $format = 'j M')
{
	$d = (string) $day;
	$ts = gmmktime(0, 0, 0, (int) substr($d, 4, 2), (int) substr($d, 6, 2), (int) substr($d, 0, 4));
	return gmdate($format, $ts);
}

/**
 * Coloured category label.
 *
 * @param string $type
 * @return string
 */
function bi_badge($type)
{
	global $txt;

	return '<span class="bi-badge bi-t-' . bi_e($type) . '">' . bi_e($txt['bi_type_' . $type]) . '</span>';
}

/**
 * Period and category filter bar.
 *
 * @param string $sa
 * @param bool $with_type
 */
function bi_filter_bar($sa, $with_type = true)
{
	global $context, $txt;

	$base = $context['bi_url'] . ';sa=' . $sa;
	$keep = ($context['bi_type'] !== '' ? ';type=' . $context['bi_type'] : '') . ($context['bi_bot'] !== '' ? ';bot=' . urlencode($context['bi_bot']) : '');

	echo '
	<div class="bi-filters">
		<div class="bi-seg" role="group" aria-label="', bi_e($txt['bi_period_label']), '">';
	foreach ($context['bi_periods'] as $days)
		echo '
			<a href="', bi_e($base . ';days=' . $days . $keep), '"', $context['bi_days'] === $days ? ' class="is-active" aria-current="true"' : '', '>', bi_e($txt['bi_days_' . $days]), '</a>';
	echo '
		</div>';

	if ($with_type)
	{
		echo '
		<div class="bi-seg bi-seg--types" role="group" aria-label="', bi_e($txt['bi_category']), '">
			<a href="', bi_e($base . ';days=' . $context['bi_days']), '"', $context['bi_type'] === '' && $context['bi_bot'] === '' ? ' class="is-active"' : '', '>', bi_e($txt['bi_all']), '</a>';
		foreach (bi_types() as $type)
			echo '
			<a href="', bi_e($base . ';days=' . $context['bi_days'] . ';type=' . $type), '"', $context['bi_type'] === $type ? ' class="is-active"' : '', '><i class="bi-dot bi-t-', $type, '"></i>', bi_e($txt['bi_type_' . $type]), '</a>';
		echo '
		</div>';
	}

	if ($context['bi_bot'] !== '')
		echo '
		<span class="bi-chip">', bi_e($context['bi_bot']), ' <a href="', bi_e($base . ';days=' . $context['bi_days']), '" aria-label="', bi_e($txt['bi_clear_filter']), '">&times;</a></span>';

	echo '
	</div>';
}

/** Shown where addresses matter, when SMF takes Cloudflare for the visitor. */
function bi_proxy_warning($state)
{
	global $context, $scripturl, $txt;

	if ($state === 'bad')
		echo '
	<div class="errorbox bi-proxy"><strong>', bi_e($txt['bi_cf_proxy_title']), '</strong>
		<p>', bi_e($txt['bi_cf_proxy_help']), '</p>
		<p><a href="', bi_e($scripturl . '?action=admin;area=serversettings;sa=security;' . $context['session_var'] . '=' . $context['session_id']), '">', bi_e($txt['bi_cf_proxy_where']), '</a></p>
		<input type="text" readonly class="bi-mono" value="', bi_e(implode(',', BI_CF_RANGES)), '" onclick="this.select();" aria-label="', bi_e($txt['bi_cf_proxy_ranges']), '">
	</div>';
}

/**
 * Overview.
 */
function template_bi_overview()
{
	global $context, $txt;

	$o = $context['bi_overview'];
	$t = $o['totals'];

	if ($o['done'] !== '')
		echo '
	<div class="infobox">', $txt[$o['done']], '</div>';

	bi_proxy_warning($o['proxy']);
	bi_filter_bar('overview');

	if ($o['spikes'])
	{
		echo '
	<div class="noticebox bi-spikes"><strong>', $txt['bi_spikes'], '</strong>
		<ul>';
		foreach ($o['spikes'] as $spike)
			echo '
			<li>', sprintf($txt[$spike['average'] >= 1 ? 'bi_spike' : 'bi_spike_new'], '<a href="' . bi_e($context['bi_url'] . ';sa=overview;days=30;bot=' . urlencode($spike['bot'])) . '">' . bi_e($spike['bot']) . '</a>',
				bi_n($spike['hits']), $txt[$spike['day'] === (int) gmdate('Ymd') ? 'bi_today' : 'bi_yesterday'], bi_n(round($spike['average'])), $spike['average'] >= 1 ? round($spike['hits'] / $spike['average'], 1) : ''), '</li>';
		echo '
		</ul>
	</div>';
	}

	if ($o['advice'])
	{
		echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bi_advice'], '</h3></div>
	<div class="windowbg bi-panel">
		<ul class="bi-advice">';
		foreach ($o['advice'] as $key => $item)
			echo '
			<li', $item['urgent'] ? ' class="is-urgent"' : '', '>
				<span>', $item['text'], '</span>
				<form method="post" action="', bi_e($context['bi_url'] . ';sa=overview'), '">
					<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
					<input type="hidden" name="bi_do" value="', bi_e($key), '">
					<button type="submit" class="button">', $txt['bi_adv_do_' . $item['do']], '</button>
					<button type="submit" class="button" name="bi_no" value="1">', $txt['bi_adv_no'], '</button>
				</form>
			</li>';
		echo '
		</ul>
		<p class="smalltext bi-muted">', $txt['bi_advice_help'], '</p>
	</div>';
	}

	echo '
	<div class="bi-cards">
		<div class="bi-card windowbg">
			<span class="bi-card-label">', bi_e($txt['bi_total']), '</span>
			<strong class="bi-card-value">', bi_n($t['hits']), '</strong>';
	if ($o['change'] !== null)
		echo '
			<span class="bi-delta ', $o['change'] >= 0 ? 'is-up' : 'is-down', '">', $o['change'] >= 0 ? '&#9650; ' : '&#9660; ', abs($o['change']), '% ', bi_e($txt['bi_vs_prev']), '</span>';
	echo '
		</div>
		<div class="bi-card windowbg">
			<span class="bi-card-label">', bi_e($txt['bi_ai']), '</span>
			<strong class="bi-card-value">', bi_n($o['ai']), '</strong>
			<span class="bi-card-sub">', sprintf($txt['bi_share_of_all'], $o['ai_share']), '</span>
		</div>
		<div class="bi-card windowbg">
			<span class="bi-card-label">', bi_e($txt['bi_verified_card']), '</span>
			<strong class="bi-card-value">', $o['verified_share'] === null ? '&ndash;' : $o['verified_share'] . '%', '</strong>
			<span class="bi-card-sub">', $o['verified_share'] === null ? bi_e($txt['bi_verify_off_hint']) : sprintf($txt['bi_failed_n'], bi_n($t['failed'])), '</span>
		</div>
		<div class="bi-card windowbg">
			<span class="bi-card-label">', bi_e($txt['bi_enforced']), '</span>
			<strong class="bi-card-value">', bi_n($t['blocked'] + $t['limited']), '</strong>
			<span class="bi-card-sub">', sprintf($txt['bi_enforced_sub'], bi_n($t['blocked']), bi_n($t['limited'])), '</span>
		</div>
		<div class="bi-card windowbg">
			<span class="bi-card-label">', bi_e($txt['bi_crawlers']), '</span>
			<strong class="bi-card-value">', bi_n($o['crawlers']), '</strong>
			<span class="bi-card-sub">', $o['top'] !== '' ? sprintf($txt['bi_top_is'], bi_e($o['top'])) : '&nbsp;', '</span>
		</div>
	</div>';

	if ($t['hits'] == 0)
	{
		echo '
	<div class="bi-empty windowbg">', bi_e($txt['bi_empty']), '</div>';
		return;
	}

	// Daily chart, stacked by category.
	echo '
	<div class="cat_bar"><h3 class="catbg">', bi_e($txt['bi_daily']), '</h3></div>
	<div class="windowbg bi-panel">
		<div class="bi-chart" role="img" aria-label="', bi_e($txt['bi_daily']), '">';
	$days = count($o['daily']);
	$i = 0;
	foreach ($o['daily'] as $day => $types)
	{
		$sum = array_sum($types);
		$title = bi_day($day, 'D j M Y') . ': ' . bi_n($sum);
		foreach ($types as $type => $n)
			if ($n > 0)
				$title .= "\n" . $txt['bi_type_' . $type] . ': ' . bi_n($n);
		echo '
			<div class="bi-col" title="', bi_e($title), '"><div class="bi-stack" style="height:', round($sum / $o['max_day'] * 100, 2), '%">';
		foreach (array_reverse($types, true) as $type => $n)
			if ($n > 0)
				echo '<span class="bi-t-', $type, '" style="flex-grow:', $n, '"></span>';
		echo '</div>';
		if ($days <= 31 ? ($i % max(1, (int) ceil($days / 10)) === 0) : ($i % (int) ceil($days / 8) === 0))
			echo '<em>', bi_e(bi_day($day)), '</em>';
		echo '</div>';
		$i++;
	}
	echo '
		</div>
		<div class="bi-legend">';
	foreach ($o['types'] as $type => $n)
		if ($n > 0)
			echo '
			<span><i class="bi-dot bi-t-', $type, '"></i>', bi_e($txt['bi_type_' . $type]), ' <b>', bi_n($n), '</b> <small>', round($n / max(1, $t['hits']) * 100, 1), '%</small></span>';
	echo '
		</div>
	</div>';

	if ($o['results'])
	{
		$res = $o['results'];
		echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bi_results'], '</h3></div>
	<div class="windowbg bi-panel">
		<div class="bi-bar" role="img" aria-label="', bi_e($txt['bi_results']), '">';
		foreach ($res['sum'] as $k => $n)
			if ($n > 0)
				echo '<span class="bi-r-', $k, '" style="flex-grow:', $n, '" title="', bi_e($txt['bi_res_' . $k] . ': ' . bi_n($n)), '"></span>';
		echo '</div>
		<div class="bi-legend">';
		foreach ($res['sum'] as $k => $n)
			echo '
			<span><i class="bi-dot bi-r-', $k, '"></i>', $txt['bi_res_' . $k], ' <b>', bi_n($n), '</b> <small>', round($n / $res['total'] * 100, 1), '%</small></span>';
		echo '
		</div>
		<p class="bi-worth"><strong>', $res['useful'], '%</strong> ', sprintf($txt['bi_useful'], bi_n($res['wasted'])), '</p>
	</div>';
	}

	// Crawler table.
	echo '
	<div class="cat_bar bi-bar-with-action">
		<h3 class="catbg">', bi_e($txt['bi_by_crawler']), '</h3>
		<a class="button" href="', bi_e($context['bi_url'] . ';sa=overview;export;days=' . $context['bi_days'] . ($context['bi_type'] !== '' ? ';type=' . $context['bi_type'] : '') . ($context['bi_bot'] !== '' ? ';bot=' . urlencode($context['bi_bot']) : '') . ';' . $context['session_var'] . '=' . $context['session_id']), '">', bi_e($txt['bi_export']), '</a>
	</div>
	<table class="table_grid bi-table bi-by-crawler">
		<thead>
			<tr class="title_bar">
				<th scope="col">', bi_e($txt['bi_bot']), '</th>
				<th scope="col">', bi_e($txt['bi_category']), '</th>
				<th scope="col" class="bi-num">', bi_e($txt['bi_hits']), '</th>
				<th scope="col" class="bi-share-col">', bi_e($txt['bi_share']), '</th>
				<th scope="col" class="bi-num">', bi_e($txt['bi_verified']), '</th>
				<th scope="col" class="bi-num">', bi_e($txt['bi_blocked_col']), '</th>
				<th scope="col" class="bi-num">', bi_e($txt['bi_last_seen']), '</th>
			</tr>
		</thead>
		<tbody>';
	foreach ($o['rows'] as $row)
	{
		$share = round($row['hits'] / max(1, $t['hits']) * 100, 1);
		$checked = (int) $row['verified'] + (int) $row['failed'];
		echo '
			<tr class="windowbg">
				<td><a href="', bi_e($context['bi_url'] . ';sa=overview;days=' . $context['bi_days'] . ';bot=' . urlencode($row['bot'])), '"><strong>', bi_e($row['bot']), '</strong></a>', $row['ignores'] ? '<div class="bi-sub bi-warn">' . $txt['bi_ignores'] . '</div>' : '', '</td>
				<td>', bi_badge($row['type']), '</td>
				<td class="bi-num">', bi_n($row['hits']), '</td>
				<td class="bi-share-col"><div class="bi-meter"><span class="bi-t-', bi_e($row['type']), '" style="width:', $share, '%"></span></div><small>', $share, '%</small></td>
				<td class="bi-num">';
		if ($checked > 0)
			echo bi_n($row['verified']), (int) $row['failed'] > 0 ? ' <span class="bi-warn" title="' . bi_e($txt['bi_failed_title']) . '">/ ' . bi_n($row['failed']) . ' ' . bi_e($txt['bi_failed_short']) . '</span>' : '';
		else
			echo '<span class="bi-muted">&ndash;</span>';
		echo '</td>
				<td class="bi-num">', (int) $row['blocked'] + (int) $row['limited'] > 0 ? bi_n($row['blocked']) . ' / ' . bi_n($row['limited']) : '<span class="bi-muted">&ndash;</span>', '</td>
				<td class="bi-num">', bi_e(bi_day($row['last_day'])), '</td>
			</tr>';
	}
	echo '
		</tbody>
	</table>
	<p class="bi-note smalltext">', bi_e($txt['bi_warning']), '</p>';
}

/**
 * Content.
 */
function template_bi_content()
{
	global $context, $txt, $scripturl;

	$c = $context['bi_content'];
	bi_filter_bar('content');

	if ($c['total'] > 0)
		echo '
	<p class="bi-note">', sprintf($txt['bi_content_split'], bi_n($c['total'] - $c['other']), bi_n($c['other'])), '</p>';

	echo '
	<div class="bi-grid2">
		<div>
			<div class="cat_bar"><h3 class="catbg">', bi_e($txt['bi_top_topics']), '</h3></div>
			<table class="table_grid bi-table">
				<thead><tr class="title_bar"><th scope="col">', bi_e($txt['bi_topic']), '</th><th scope="col" class="bi-num">', bi_e($txt['bi_hits']), '</th><th scope="col" class="bi-num">', bi_e($txt['bi_ai_short']), '</th></tr></thead>
				<tbody>';
	if (empty($c['topics']))
		echo '
					<tr class="windowbg"><td colspan="3" class="bi-muted">', bi_e($txt['bi_empty']), '</td></tr>';
	foreach ($c['topics'] as $id => $row)
		echo '
					<tr class="windowbg">
						<td>
							<a href="', bi_e($scripturl . '?topic=' . $id . '.0'), '"><strong>', $row['subject'] !== '' ? $row['subject'] : bi_e(sprintf($txt['bi_topic_n'], $id)), '</strong></a>
							<div class="bi-sub">', $row['board_name'] !== '' ? $row['board_name'] . ' &middot; ' : '', sprintf($txt['bi_crawlers_n'], (int) $row['crawlers']), '</div>
							<div class="bi-meter bi-meter--thin"><span style="width:', round($row['hits'] / $c['max_topic'] * 100, 1), '%"></span></div>
						</td>
						<td class="bi-num">', bi_n($row['hits']), '</td>
						<td class="bi-num">', (int) $row['ai_hits'] > 0 ? bi_n($row['ai_hits']) : '<span class="bi-muted">&ndash;</span>', '</td>
					</tr>';
	echo '
				</tbody>
			</table>
		</div>
		<div>
			<div class="cat_bar"><h3 class="catbg">', bi_e($txt['bi_top_boards']), '</h3></div>
			<table class="table_grid bi-table">
				<thead><tr class="title_bar"><th scope="col">', bi_e($txt['bi_board']), '</th><th scope="col" class="bi-num">', bi_e($txt['bi_hits']), '</th><th scope="col" class="bi-num">', bi_e($txt['bi_ai_short']), '</th></tr></thead>
				<tbody>';
	if (empty($c['boards']))
		echo '
					<tr class="windowbg"><td colspan="3" class="bi-muted">', bi_e($txt['bi_empty']), '</td></tr>';
	foreach ($c['boards'] as $id => $row)
		echo '
					<tr class="windowbg">
						<td>
							<a href="', bi_e($scripturl . '?board=' . $id . '.0'), '"><strong>', $row['name'] !== '' ? $row['name'] : bi_e(sprintf($txt['bi_board_n'], $id)), '</strong></a>
							<div class="bi-meter bi-meter--thin"><span style="width:', round($row['hits'] / $c['max_board'] * 100, 1), '%"></span></div>
						</td>
						<td class="bi-num">', bi_n($row['hits']), '</td>
						<td class="bi-num">', (int) $row['ai_hits'] > 0 ? bi_n($row['ai_hits']) : '<span class="bi-muted">&ndash;</span>', '</td>
					</tr>';
	echo '
				</tbody>
			</table>
		</div>
	</div>';
}

/**
 * Resource use.
 */
function template_bi_load()
{
	global $context, $txt;

	$u = $context['bi_usage'];
	if (!$u['sample'])
		echo '
	<div class="noticebox">', $txt['bi_load_off'], ' <a href="', bi_e($context['bi_url'] . ';sa=settings#bi-sample'), '">', $txt['bi_load_on'], '</a></div>';
	bi_filter_bar('load');
	if (!$u['bot'])
	{
		echo '
	<div class="bi-empty windowbg">', $txt['bi_load_none'], '</div>';
		return;
	}
	echo '
	<div class="bi-grid2 bi-stacked">';
	foreach (array('page', 'bot') as $by)
	{
		echo '
		<div>
			<div class="cat_bar"><h3 class="catbg">', $txt['bi_load_by_' . $by], '</h3></div>
			<table class="table_grid bi-table bi-usage">
				<thead><tr class="title_bar">
					<th scope="col">', $txt[$by === 'bot' ? 'bi_bot' : 'bi_load_page'], '</th><th scope="col" class="bi-share-col">', $txt['bi_load_share'], '</th>
					<th scope="col" class="bi-num">', $txt['bi_load_time'], '</th><th scope="col" class="bi-num">', $txt['bi_load_slowest'], '</th>
					<th scope="col" class="bi-num">', $txt['bi_load_memory'], '</th><th scope="col" class="bi-num">', $txt['bi_load_samples'], '</th>
				</tr></thead>
				<tbody>';
		foreach ($u[$by] as $row)
			echo '
					<tr class="windowbg">
						<td><strong>', $by === 'bot' ? bi_e($row['name']) : ($txt['bi_page_' . $row['name']] ?? bi_e($row['name'])), '</strong></td>
						<td class="bi-share-col"><div class="bi-meter"><span', $by === 'bot' ? ' class="bi-t-' . bi_type($row['name']) . '"' : '', ' style="width:', $row['share'], '%"></span></div><small>', $row['share'], '%</small></td>
						<td class="bi-num">', bi_n(round($row['ms'])), ' ms</td>
						<td class="bi-num">', bi_n($row['ms_max']), ' ms</td>
						<td class="bi-num">', number_format($row['mb'], 1), ' MB</td>
						<td class="bi-num">', bi_n($row['samples']), '</td>
					</tr>';
		echo '
				</tbody>
			</table>
		</div>';
	}
	echo '
	</div>
	<p class="bi-note smalltext">', $txt['bi_load_note'], '</p>';
}

/**
 * Monetisation.
 */
function template_bi_money()
{
	global $context, $txt;

	$m = $context['bi_money'];
	$cur = bi_e($m['currency']);
	bi_filter_bar('money', false);

	$types = array();
	foreach ($m['types'] as $type)
		$types[] = $txt['bi_type_' . $type];

	echo '
	<div class="bi-cards">
		<div class="bi-card windowbg bi-card--wide">
			<span class="bi-card-label">', bi_e($txt['bi_estimate']), '</span>
			<strong class="bi-card-value bi-card-value--xl">', $cur, number_format($m['total'], 2), '</strong>
			<span class="bi-card-sub">', sprintf($txt['bi_money_basis'], bi_e(implode(', ', $types)), $m['percent'], $cur . rtrim(rtrim(number_format($m['price'], 6), '0'), '.')), '</span>
		</div>
		<div class="bi-card windowbg">
			<span class="bi-card-label">', bi_e($txt['bi_per_month']), '</span>
			<strong class="bi-card-value">', $cur, number_format($m['monthly'], 2), '</strong>
			<span class="bi-card-sub">', bi_e($txt['bi_per_month_sub']), '</span>
		</div>
	</div>
	<div class="infobox">', bi_e($txt['bi_disclaimer']), ' <a href="', bi_e($context['bi_url'] . ';sa=settings#bi-money'), '">', bi_e($txt['bi_change_assumptions']), '</a></div>
	<table class="table_grid bi-table">
		<thead><tr class="title_bar"><th scope="col">', bi_e($txt['bi_bot']), '</th><th scope="col">', bi_e($txt['bi_category']), '</th><th scope="col" class="bi-num">', bi_e($txt['bi_hits']), '</th><th scope="col" class="bi-num">', bi_e($txt['bi_value']), '</th></tr></thead>
		<tbody>';
	if (empty($m['rows']))
		echo '
			<tr class="windowbg"><td colspan="4" class="bi-muted">', bi_e($txt['bi_empty']), '</td></tr>';
	foreach ($m['rows'] as $row)
		echo '
			<tr class="windowbg"><td><strong>', bi_e($row['bot']), '</strong></td><td>', bi_badge(bi_type($row['bot'])), '</td><td class="bi-num">', bi_n($row['hits']), '</td><td class="bi-num">', $cur, number_format($row['value'], 2), '</td></tr>';
	echo '
		</tbody>
	</table>';
}

/**
 * Robots.txt generator.
 */
function template_bi_robots()
{
	global $context, $txt, $scripturl;

	$r = $context['bi_robots'];
	$bots = bi_bots();

	$state = $r['place']['state'];
	echo '
	<div class="', $state === 'ok' ? 'infobox' : ($state === 'misplaced' ? 'errorbox' : 'noticebox'), '">', sprintf($txt['bi_place_' . $state], '<a href="' . bi_e($r['place']['url']) . '" target="_blank" rel="noopener">' . bi_e($r['place']['url']) . '</a>',
		'<code>' . bi_e($r['place']['forum']) . '</code>', '<code>' . bi_e($r['place']['root']) . '</code>'), '</div>';

	echo '
	<form class="bi-robots" method="get" action="', bi_e($scripturl), '">
		<input type="hidden" name="action" value="admin">
		<input type="hidden" name="area" value="botinsights">
		<input type="hidden" name="sa" value="robots">
		<input type="hidden" name="gen" value="1">
		<div class="bi-grid2">
			<div class="windowbg bi-panel">
				<h4 class="bi-h">', bi_e($txt['bi_robots_which']), '</h4>
				<div class="bi-quick">
					<button type="button" class="button" data-bi-pick="training,ai_search">', bi_e($txt['bi_pick_ai']), '</button>
					<button type="button" class="button" data-bi-pick="seo">', bi_e($txt['bi_pick_seo']), '</button>
					<button type="button" class="button" data-bi-pick="">', bi_e($txt['bi_pick_none']), '</button>
				</div>';
	foreach (bi_types() as $type)
	{
		$first = true;
		foreach ($bots as $name => $info)
		{
			if ($info[0] !== $type || $name === 'unknown')
				continue;
			if ($first)
				echo '
				<fieldset class="bi-fieldset"><legend>', bi_badge($type), '</legend>';
			$first = false;
			echo '
					<label class="bi-check"><input type="checkbox" name="bots[]" value="', bi_e($name), '" data-type="', $type, '"', in_array($name, $r['chosen'], true) ? ' checked' : '', '> ', bi_e($name), '</label>';
		}
		if (!$first)
			echo '
				</fieldset>';
	}
	echo '
				<fieldset class="bi-fieldset"><legend>', bi_e($txt['bi_robots_tokens']), '</legend>';
	foreach (array('Google-Extended', 'Applebot-Extended') as $token)
		echo '
					<label class="bi-check"><input type="checkbox" name="tok[', $token, ']" value="1"', in_array($token, $r['tokens'], true) ? ' checked' : '', '> ', $token, '</label>';
	echo '
					<p class="smalltext bi-muted">', bi_e($txt['bi_robots_tokens_help']), '</p>
				</fieldset>
			</div>
			<div class="windowbg bi-panel">
				<h4 class="bi-h">', bi_e($txt['bi_robots_rules']), '</h4>
				<label class="bi-check"><input type="radio" name="mode" value="all"', $r['mode'] === 'all' ? ' checked' : '', '> ', bi_e($txt['bi_robots_all']), '</label>
				<label class="bi-check"><input type="radio" name="mode" value="paths"', $r['mode'] === 'paths' ? ' checked' : '', '> ', bi_e($txt['bi_robots_paths']), '</label>
				<textarea name="paths" rows="3" class="bi-mono" placeholder="', bi_e($r['folder']), '/index.php?action=&#10;', bi_e($r['folder']), '/index.php?action=printpage">', bi_e($r['paths']), '</textarea>
				<label class="bi-field">', bi_e($txt['bi_robots_delay']), ' <input type="number" name="delay" min="0" max="60" value="', (int) $r['delay'], '"></label>
				<p><button type="submit" class="button">', bi_e($txt['bi_robots_generate']), '</button></p>
				<h4 class="bi-h">', bi_e($txt['bi_robots_output']), '</h4>';
	if ($r['text'] === '')
		echo '
				<p class="bi-muted">', bi_e($txt['bi_robots_none']), '</p>';
	else
		echo '
				<textarea id="bi_robots_out" readonly rows="12" class="bi-mono">', bi_e($r['text']), '</textarea>
				<p class="bi-actions">
					<button type="button" class="button" id="bi_copy">', bi_e($txt['bi_copy']), '</button>
					<a class="button" href="', bi_e($scripturl . '?' . $r['query'] . '&download=1'), '">', bi_e($txt['bi_download']), '</a>
				</p>';
	echo '
				<p class="smalltext bi-muted">', bi_e($txt['bi_robots_help']), '</p>
			</div>
		</div>
	</form>
	<script>
	(function () {
		document.querySelectorAll("[data-bi-pick]").forEach(function (b) {
			b.addEventListener("click", function () {
				var want = b.getAttribute("data-bi-pick").split(",").filter(Boolean);
				document.querySelectorAll(".bi-robots input[name=\'bots[]\']").forEach(function (c) { c.checked = want.indexOf(c.getAttribute("data-type")) >= 0; });
			});
		});
		var copy = document.getElementById("bi_copy"), out = document.getElementById("bi_robots_out");
		if (copy && out) copy.addEventListener("click", function () {
			out.select();
			(navigator.clipboard ? navigator.clipboard.writeText(out.value) : Promise.reject()).catch(function () { document.execCommand("copy"); });
			copy.textContent = ', JavaScriptEscape($txt['bi_copied']), ';
		});
	})();
	</script>';
}

/**
 * Cloudflare.
 */
function template_bi_cloud()
{
	global $context, $txt;

	$c = $context['bi_cloud'];
	$action = bi_e($context['bi_url'] . ';sa=cloud');
	$session = '<input type="hidden" name="' . bi_e($context['session_var']) . '" value="' . bi_e($context['session_id']) . '">';
	$csrf = '<input type="hidden" name="' . bi_e($context['bi-cloud_token_var']) . '" value="' . bi_e($context['bi-cloud_token']) . '">';

	if ($c['notice'] !== '' && isset($txt[$c['notice']]))
		echo '
	<div class="', in_array($c['notice'], array('bi_cf_verified', 'bi_cf_removed'), true) ? 'infobox' : 'errorbox', '">', bi_e($txt[$c['notice']]), '</div>';
	bi_proxy_warning($c['proxy']);

	echo '
	<div class="cat_bar"><h3 class="catbg">', bi_e($txt['bi_cf_configuration']), '</h3></div>
	<div class="windowbg bi-panel">
		<ul class="bi-checklist">
			<li class="', $c['has_token'] ? 'is-ok' : 'is-bad', '">', bi_e($txt['bi_cloud_chk_token']), ' &mdash; ', bi_e($txt['bi_cf_source_' . $c['source']]), '</li>
			<li class="', $c['has_zone'] ? 'is-ok' : 'is-bad', '">', bi_e($txt['bi_cloud_chk_zone']), '</li>
			<li class="', $c['has_curl'] ? 'is-ok' : 'is-bad', '">', bi_e($txt['bi_cloud_chk_curl']), '</li>
			<li class="', $c['proxy'] === 'none' ? 'is-info' : ($c['proxy'] === 'ok' ? 'is-ok' : 'is-bad'), '">', bi_e($txt['bi_cf_proxy_' . $c['proxy']]), '</li>
		</ul>
		<p class="smalltext bi-muted">', bi_e($txt['bi_cloud_help']), '</p>';

	if (!$c['https'])
		echo '<p class="error">', bi_e($txt['bi_cf_err_https']), '</p>';

	echo '
		<form method="post" action="', $action, '" autocomplete="off">
			<div class="bi-cf-fields">
				<label for="bi_cf_zone">', bi_e($txt['bi_zone']), '</label>
				<input id="bi_cf_zone" type="text" name="bi_cf_zone" maxlength="32" size="34" class="bi-mono" value="', bi_e($c['zone']), '" autocomplete="off" spellcheck="false">
				<p class="smalltext bi-muted">', bi_e($txt['bi_zone_help']), '</p>';

	if ($c['source'] === 'environment')
		echo '
				<div class="infobox">', bi_e($txt['bi_cf_environment_help']), '</div>';
	elseif (!$c['storage'])
		echo '
				<div class="errorbox">', bi_e($txt['bi_cf_err_storage']), '</div>';
	else
		echo '
				<label for="bi_cf_token">', bi_e($txt['bi_cf_token']), '</label>
				<input id="bi_cf_token" type="password" name="bi_cf_token" maxlength="512" size="44" class="bi-mono" autocomplete="new-password" spellcheck="false"', $c['https'] ? '' : ' disabled', '>
				<p class="smalltext bi-muted">', bi_e($txt['bi_cf_token_help']), '</p>';

	echo '
			</div>
			', $session, $csrf, '
			<div class="bi-savebar">
				<button class="button bi-primary" name="bi_cf_save" value="1"', $c['https'] && ($c['has_token'] || $c['storage']) ? '' : ' disabled', '>', bi_e($txt['bi_cf_save_verify']), '</button>';

	if ($c['has_saved'])
		echo '
				<button class="button" name="bi_cf_remove" value="1" formnovalidate', $c['https'] ? '' : ' disabled', ' onclick="return confirm(', JavaScriptEscape($txt['bi_cf_remove_confirm']), ');">', bi_e($txt['bi_cf_remove']), '</button>';

	echo '
			</div>
		</form>
	</div>
	<div class="cat_bar"><h3 class="catbg">', bi_e($txt['bi_cf_analytics']), '</h3></div>
	<div class="windowbg bi-panel">
		<form method="post" action="', $action, '">
			', $session, $csrf, '
			<label class="bi-field">', bi_e($txt['bi_cf_day']), ' <select name="bi_day">
				<option value="yesterday"', $c['day'] === 'yesterday' ? ' selected' : '', '>', bi_e($txt['bi_cf_day_yesterday']), '</option>
				<option value="today"', $c['day'] === 'today' ? ' selected' : '', '>', bi_e($txt['bi_cf_day_today']), '</option>
			</select></label>
			<button class="button" name="bi_fetch" value="1">', bi_e($txt['bi_fetch']), '</button>
			<label class="bi-check bi-inline"><input type="checkbox" name="bi_refresh" value="1"> ', bi_e($txt['bi_cloud_refresh']), '</label>
		</form>
	</div>';
	if (!$c['fetched'])
		return;

	if ($c['result'] === null)
	{
		echo '
	<div class="errorbox">', bi_e($txt[$c['error'] !== '' ? $c['error'] : 'bi_cloud_error']), '</div>';
		return;
	}

	if ($c['crawlers'] === null)
		echo '
	<div class="noticebox">', bi_e($txt['bi_cf_crawlers_failed'] . ' ' . $txt[$c['crawlers_error'] !== '' ? $c['crawlers_error'] : 'bi_cloud_error']), '</div>';
	else
	{
		$total = $c['crawlers']['total'];
		echo '
	<div class="cat_bar"><h3 class="catbg">', bi_e($txt['bi_cf_crawlers'] . ' (' . $txt['bi_cf_day_' . $c['day']] . ')'), '</h3></div>
	<p class="bi-note">', sprintf($txt['bi_cf_crawlers_sum'], bi_n($total['cloud']), bi_n($total['here'])), '</p>
	<table class="table_grid bi-table bi-cf-crawlers">
		<thead><tr class="title_bar"><th scope="col">', bi_e($txt['bi_bot']), '</th><th scope="col">', bi_e($txt['bi_category']), '</th><th scope="col" class="bi-num">', bi_e($txt['bi_cf_at']), '</th><th scope="col" class="bi-num">', bi_e($txt['bi_cf_refused']), '</th><th scope="col" class="bi-num">', bi_e($txt['bi_cf_sent']), '</th><th scope="col" class="bi-num">', bi_e($txt['bi_cf_here']), '</th></tr></thead>
		<tbody>';
		if (!$c['crawlers']['rows'])
			echo '
			<tr class="windowbg"><td colspan="6" class="bi-muted">', bi_e($txt['bi_empty']), '</td></tr>';
		foreach ($c['crawlers']['rows'] as $row)
			echo '
			<tr class="windowbg"><td><strong>', bi_e($row['bot']), '</strong>', $row['around'] ? '<div class="bi-sub bi-warn">' . bi_e($txt['bi_cf_around']) . '</div>' : '', '</td><td>', bi_badge($row['type']), '</td>
				<td class="bi-num">', bi_n($row['count']), '</td><td class="bi-num">', $row['refused'] ? bi_n($row['refused']) : '<span class="bi-muted">&ndash;</span>', '</td>
				<td class="bi-num">', $row['bytes'] >= 1073741824 ? number_format($row['bytes'] / 1073741824, 1) . ' GB' : number_format($row['bytes'] / 1048576, 1) . ' MB', '</td><td class="bi-num">', bi_n($row['here']), '</td></tr>';
		echo '
		</tbody>
	</table>
	<p class="bi-note smalltext">', bi_e($txt['bi_cf_crawlers_note']), '</p>';
	}

	echo '
	<div class="cat_bar"><h3 class="catbg">', bi_e($txt['bi_cf_hosts']), '</h3></div>';
	$max = 1;
	foreach ($c['result'] as $row)
		$max = max($max, $row['count']);

	echo '
	<table class="table_grid bi-table">
		<thead><tr class="title_bar"><th scope="col">', bi_e($txt['bi_host']), '</th><th scope="col" class="bi-share-col"></th><th scope="col" class="bi-num">', bi_e($txt['bi_requests_24h']), '</th></tr></thead>
		<tbody>';
	foreach ($c['result'] as $row)
		echo '
			<tr class="windowbg"><td>', bi_e($row['host']), '</td><td class="bi-share-col"><div class="bi-meter"><span style="width:', round($row['count'] / $max * 100, 1), '%"></span></div></td><td class="bi-num">', bi_n($row['count']), '</td></tr>';
	echo '
		</tbody>
	</table>';
}

/** One box for each kind of limit. What applies to an empty one is shown in grey. */
function bi_limit_boxes($bot, $mine, $everyone = array())
{
	global $txt;

	$out = '';
	foreach (bi_kinds() as $kind)
	{
		$else = $everyone[$kind] ?? ($kind === 'browse' ? 0 : '');
		$out .= '<label><small>' . $txt['bi_kind_' . $kind] . '</small><input type="number" class="bi-limit" min="0" max="10000" name="bi_limits[' . bi_e($bot) . '][' . $kind . ']" value="' . (isset($mine[$kind]) ? (int) $mine[$kind] : '')
			. '" placeholder="' . ($else === '' ? '' : ($else > 0 ? (int) $else : '&infin;')) . '" aria-label="' . bi_e(sprintf($txt['bi_limit_x'], $bot === '*' ? $txt['bi_everyone'] : $bot) . ': ' . $txt['bi_kind_' . $kind]) . '"></label>';
	}
	return $out;
}

/**
 * Settings.
 */
function template_bi_settings()
{
	global $context, $txt, $modSettings;

	$s = $context['bi_settings'];
	$bots = bi_bots();

	if ($context['bi_saved'])
		echo '
	<div class="infobox">', bi_e($txt['bi_saved']), '</div>';
	bi_proxy_warning($s['proxy']);
	if ($context['bi_skipped'])
		echo '
	<div class="noticebox">', bi_e($txt['bi_skipped']), '<br><code>', implode('</code><br><code>', array_map('bi_e', $context['bi_skipped'])), '</code></div>';

	echo '
	<form method="post" action="', bi_e($context['bi_url'] . ';sa=settings'), '" class="bi-settings">
		<div class="bi-quick bi-sec-all" hidden>
			<button type="button" class="button" data-bi-all="1">', bi_e($txt['bi_expand_all']), '</button>
			<button type="button" class="button" data-bi-all="0">', bi_e($txt['bi_collapse_all']), '</button>
		</div>
		<details class="bi-sec" id="bi-sec-general" open>
		<summary><div class="cat_bar"><h3 class="catbg">', bi_e($txt['bi_general']), '</h3></div></summary>
		<div class="windowbg bi-panel">
			<label class="bi-toggle"><input type="checkbox" name="bi_disabled" value="1"', !empty($modSettings['bi_disabled']) ? ' checked' : '', '> <span><strong>', bi_e($txt['bi_disabled']), '</strong><small>', bi_e($txt['bi_disabled_sub']), '</small></span></label>
			<label class="bi-toggle"><input type="checkbox" name="bi_verify" value="1"', !empty($modSettings['bi_verify']) ? ' checked' : '', '> <span><strong>', bi_e($txt['bi_verify']), '</strong><small>', bi_e($txt['bi_verify_sub']), '</small></span></label>
			<label class="bi-toggle"><input type="checkbox" name="bi_block_spoofed" value="1"', !empty($modSettings['bi_block_spoofed']) ? ' checked' : '', '> <span><strong>', bi_e($txt['bi_block_spoofed']), '</strong><small>', bi_e($txt['bi_block_spoofed_sub']), '</small></span></label>
			<label class="bi-toggle"><input type="checkbox" name="bi_dns_later" value="1"', !empty($modSettings['bi_dns_later'] ?? 1) ? ' checked' : '', '> <span><strong>', $txt['bi_dns_later'], '</strong><small>', $txt['bi_dns_later_sub'], ' ', $txt[$s['later'] ? 'bi_dns_later_yes' : 'bi_dns_later_no'], '</small></span></label>
			<label class="bi-field">', $txt['bi_dns_max'], ' <input type="number" name="bi_dns_max" min="1" max="600" value="', (int) ($modSettings['bi_dns_max'] ?? 30), '"> ', $txt['bi_per_min'], '</label>
			<label class="bi-field">', $txt['bi_spike_at'], ' <input type="number" name="bi_spike" min="0" max="100" step="0.5" value="', (float) ($modSettings['bi_spike'] ?? 3), '"> ', $txt['bi_spike_unit'], '</label>
			<label class="bi-field" id="bi-sample">', $txt['bi_sample'], ' <input type="number" name="bi_sample" min="0" max="100" value="', (int) ($modSettings['bi_sample'] ?? 0), '"> ', $txt['bi_sample_unit'], '</label>
			<label class="bi-field">', bi_e($txt['bi_retention']), ' <input type="number" name="bi_retention" min="7" max="730" value="', (int) ($modSettings['bi_retention'] ?? 90), '"> ', bi_e($txt['bi_days_unit']), '</label>
			<label class="bi-field">', bi_e($txt['bi_keep_totals']), ' <input type="number" name="bi_keep_totals" min="7" max="1830" value="', (int) ($modSettings['bi_keep_totals'] ?? 730), '"> ', bi_e($txt['bi_days_unit']), '</label>
			<label class="bi-toggle"><input type="checkbox" name="bi_limit_together" value="1"', !empty($modSettings['bi_limit_together']) ? ' checked' : '', '> <span><strong>', bi_e($txt['bi_limit_together']), '</strong><small>', bi_e($txt['bi_limit_together_sub']), '</small></span></label>
		</div>
		</details>

		<details class="bi-sec" id="bi-sec-controls">
		<summary><div class="cat_bar"><h3 class="catbg">', bi_e($txt['bi_controls']), '</h3></div></summary>
		<div class="windowbg bi-panel bi-presets">
			<strong>', bi_e($txt['bi_quick_block']), '</strong>
			<div class="bi-quick">
				<button type="button" class="button" data-bi-block="training">', bi_e($txt['bi_type_training']), '</button>
				<button type="button" class="button" data-bi-block="training,ai_search,ai_user">', bi_e($txt['bi_all_ai']), '</button>
				<button type="button" class="button" data-bi-block="seo">', bi_e($txt['bi_pick_seo']), '</button>
				<button type="button" class="button" data-bi-block="">', bi_e($txt['bi_pick_none']), '</button>
			</div>
			<p class="smalltext bi-muted">', bi_e($txt['bi_quick_help']), '</p>
		</div>
		<table class="table_grid bi-table bi-controls">
			<thead>
				<tr class="title_bar">
					<th scope="col">', bi_e($txt['bi_bot']), '</th>
					<th scope="col">', bi_e($txt['bi_category']), '</th>
					<th scope="col" class="bi-num">', bi_e($txt['bi_days_30']), '</th>
					<th scope="col">', bi_e($txt['bi_dns']), '</th>
					<th scope="col" class="bi-center">', bi_e($txt['bi_block']), '</th>
					<th scope="col" class="bi-limits">', bi_e($txt['bi_limit']), ' <small>', $txt['bi_per_min'], '</small></th>
				</tr>
			</thead>
			<tbody>
				<tr class="windowbg bi-everyone">
					<td><strong>', $txt['bi_everyone'], '</strong><div class="bi-sub">', $txt['bi_everyone_sub'], '</div></td>
					<td></td><td></td><td></td><td></td>
					<td class="bi-limits">', bi_limit_boxes('*', $s['limits']['*'] ?? array()), '</td>
				</tr>';
	foreach (bi_types() as $type)
		foreach ($bots as $name => $info)
		{
			if ($info[0] !== $type)
				continue;
			echo '
				<tr class="windowbg">
					<td><strong>', bi_e($name), '</strong>', $name === 'unknown' ? '<div class="bi-sub">' . bi_e($txt['bi_unknown_sub']) . '</div>' : '', '</td>
					<td>', bi_badge($type), '</td>
					<td class="bi-num">', !empty($s['seen'][$name]) ? bi_n($s['seen'][$name]) : '<span class="bi-muted">&ndash;</span>', '</td>
					<td>', !empty($info[2]) ? '<span class="bi-ok">' . bi_e($txt['bi_dns_yes']) . '</span>' : '<span class="bi-muted">&ndash;</span>', '</td>
					<td class="bi-center"><input type="checkbox" name="bi_blocked[]" data-type="', $type, '" value="', bi_e($name), '"', in_array($name, $s['blocked'], true) ? ' checked' : '', ' aria-label="', bi_e(sprintf($txt['bi_block_x'], $name)), '"></td>
					<td class="bi-limits">', bi_limit_boxes($name, $s['limits'][$name] ?? array(), $type === 'search' ? array() : ($s['limits']['*'] ?? array())), '</td>
				</tr>';
		}
	echo '
			</tbody>
		</table>
		<p class="smalltext bi-muted bi-note">', bi_e($txt['bi_limit_help']), '</p>
		</details>

		<details class="bi-sec" id="bi-sec-custom">
		<summary><div class="cat_bar"><h3 class="catbg">', bi_e($txt['bi_custom']), '</h3></div></summary>
		<div class="windowbg bi-panel">
			<p class="smalltext">', bi_e($txt['bi_custom_help']), '</p>
			<textarea name="bi_custom" rows="4" class="bi-mono" placeholder="MyCrawler | MyCrawler/1.0 | other">', bi_e($s['custom']), '</textarea>
		</div>
		</details>

		<details class="bi-sec" id="bi-money">
		<summary><div class="cat_bar"><h3 class="catbg">', bi_e($txt['bi_money']), '</h3></div></summary>
		<div class="windowbg bi-panel bi-form-grid">
			<label class="bi-field">', bi_e($txt['bi_currency']), ' <input type="text" name="bi_currency" maxlength="4" size="4" value="', bi_e($modSettings['bi_currency'] ?? '£'), '"></label>
			<label class="bi-field">', bi_e($txt['bi_price']), ' <input type="number" name="bi_price" min="0" max="10" step="0.0001" value="', bi_e($modSettings['bi_price'] ?? '0.001'), '"></label>
			<label class="bi-field">', bi_e($txt['bi_percent']), ' <input type="number" name="bi_percent" min="0" max="100" step="0.1" value="', bi_e($modSettings['bi_percent'] ?? '0'), '"></label>
			<fieldset class="bi-fieldset"><legend>', bi_e($txt['bi_paid_types']), '</legend>';
	foreach (bi_types() as $type)
		echo '
				<label class="bi-check"><input type="checkbox" name="bi_paid_types[]" value="', $type, '"', in_array($type, $s['paid_types'], true) ? ' checked' : '', '> ', bi_badge($type), '</label>';
	echo '
			</fieldset>
		</div>
		</details>

		<details class="bi-sec" id="bi-sec-cloud">
		<summary><div class="cat_bar"><h3 class="catbg">', bi_e($txt['bi_cloud']), '</h3></div></summary>
		<div class="windowbg bi-panel">
			<p>', bi_e($txt['bi_cf_settings_link']), '</p>
			<a class="button" href="', bi_e($context['bi_url'] . ';sa=cloud'), '">', bi_e($txt['bi_cf_configuration']), '</a>
		</div>
		</details>

		<div class="bi-savebar">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<button type="submit" class="button bi-primary" name="bi_save" value="1">', bi_e($txt['bi_save']), '</button>
			<button type="submit" class="button" name="bi_reset" value="1" onclick="return confirm(', JavaScriptEscape($txt['bi_reset_confirm']), ');">', bi_e($txt['bi_reset']), '</button>
		</div>
	</form>
	<script>
	(function () {
		var form = document.querySelector(".bi-settings"), secs = [].slice.call(form.querySelectorAll(".bi-sec")), kept = {};
		try { kept = JSON.parse(localStorage.getItem("bi_sections")) || {}; } catch (e) {}
		secs.forEach(function (d) { if (d.id in kept) d.open = !!kept[d.id]; });
		// Links from other pages lead to a setting, so its section has to be open.
		function show() {
			var to = location.hash.length > 1 ? document.getElementById(location.hash.slice(1)) : null, d = to && to.closest(".bi-sec");
			if (d) { d.open = true; to.scrollIntoView(); }
		}
		show();
		window.addEventListener("hashchange", show);
		// A click opens or closes it after this has run.
		form.addEventListener("click", function (e) {
			var d = e.target.closest("summary"), all = e.target.closest("[data-bi-all]");
			if (all) secs.forEach(function (s) { s.open = all.getAttribute("data-bi-all") === "1"; });
			if (d || all) setTimeout(function () {
				var now = {};
				secs.forEach(function (s) { now[s.id] = s.open ? 1 : 0; });
				try { localStorage.setItem("bi_sections", JSON.stringify(now)); } catch (e) {}
			}, 0);
		});
		// The browser can\'t point at a wrong number in a closed section, and would just not save.
		form.addEventListener("invalid", function (e) { var d = e.target.closest(".bi-sec"); if (d) d.open = true; }, true);
		form.querySelector(".bi-sec-all").hidden = false;
	})();
	document.querySelectorAll("[data-bi-block]").forEach(function (b) {
		b.addEventListener("click", function () {
			var want = b.getAttribute("data-bi-block").split(",");
			document.querySelectorAll(".bi-controls input[data-type]").forEach(function (c) {
				if (want[0] === "") c.checked = false;
				else if (want.indexOf(c.getAttribute("data-type")) >= 0) c.checked = true;
			});
		});
	});
	</script>';
}
