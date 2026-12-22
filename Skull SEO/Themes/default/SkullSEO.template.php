<?php
/**
 * Skull SEO - admin templates
 *
 * @package SkullSEO
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

/**
 * @param mixed $v
 * @return string
 */
function skseo_e($v)
{
	return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/**
 * Overview.
 */
function template_skseo_overview()
{
	global $context, $txt;

	$o = $context['skseo_overview'];
	$grade = $o['score'] >= 85 ? 'good' : ($o['score'] >= 60 ? 'fair' : 'poor');

	echo '
	<div class="skseo-cards">
		<div class="skseo-card windowbg skseo-score skseo-score--', $grade, '">
			<span class="skseo-label">', skseo_e($txt['skseo_score']), '</span>
			<strong class="skseo-value">', $o['score'], '<small>/100</small></strong>
			<span class="skseo-sub">', skseo_e($txt['skseo_score_' . $grade]), '</span>
		</div>
		<div class="skseo-card windowbg">
			<span class="skseo-label">', skseo_e($txt['skseo_in_sitemap']), '</span>
			<strong class="skseo-value">', comma_format($o['topics']), '</strong>
			<span class="skseo-sub">', sprintf($txt['skseo_in_sitemap_sub'], $o['boards'], $o['files']), '</span>
		</div>
		<div class="skseo-card windowbg">
			<span class="skseo-label">', skseo_e($txt['skseo_indexnow_card']), '</span>
			<strong class="skseo-value">', comma_format($o['queued']), '</strong>
			<span class="skseo-sub">';
	if ($o['last'])
		echo sprintf($txt['skseo_last_sent'], timeformat($o['last']['t']), (int) $o['last']['s'] ?: '&ndash;');
	else
		echo skseo_e($txt['skseo_none_sent']);
	echo '</span>
		</div>';

	if ($o['activity'] !== null)
	{
		$a = $o['activity'];
		$change = $a['prev'] > 0 ? round(($a['this'] - $a['prev']) / $a['prev'] * 100) : null;
		echo '
		<div class="skseo-card windowbg">
			<span class="skseo-label">', skseo_e($txt['skseo_crawl_7d']), '</span>
			<strong class="skseo-value">', comma_format($a['this']), '</strong>
			<span class="skseo-sub">', $change === null ? '&nbsp;' : '<span class="skseo-delta ' . ($change >= 0 ? 'is-up' : 'is-down') . '">' . ($change >= 0 ? '&#9650; ' : '&#9660; ') . abs($change) . '%</span> ' . skseo_e($txt['skseo_vs_prev_week']), '</span>
		</div>';
	}
	echo '
	</div>

	<div class="skseo-grid">
		<div>
			<div class="cat_bar"><h3 class="catbg">', skseo_e($txt['skseo_health']), '</h3></div>
			<ul class="skseo-checks windowbg">';
	foreach ($o['checks'] as $check)
		echo '
				<li class="is-', $check['status'], '">
					<span class="skseo-icon" aria-hidden="true"></span>
					<span><strong>', $check['text'], '</strong>', $check['help'] !== '' ? '<small>' . $check['help'] . '</small>' : '', '</span>
				</li>';
	echo '
			</ul>
		</div>
		<div>
			<div class="cat_bar"><h3 class="catbg">', skseo_e($txt['skseo_sitemap_box']), '</h3></div>
			<div class="windowbg skseo-panel">
				<p><a href="', skseo_e($o['sitemap_url']), '" target="_blank" rel="noopener"><code>', skseo_e($o['sitemap_url']), '</code></a></p>
				<p class="smalltext">', skseo_e($txt['skseo_robots_add']), '</p>
				<div class="skseo-copyrow">
					<input type="text" readonly value="', skseo_e($o['robots_snippet']), '" id="skseo_snippet" class="skseo-mono">
					<button type="button" class="button" onclick="var i=document.getElementById(\'skseo_snippet\');i.select();(navigator.clipboard?navigator.clipboard.writeText(i.value):Promise.reject()).catch(function(){document.execCommand(\'copy\');});this.textContent=', skseo_e(JavaScriptEscape($txt['skseo_copied'])), ';">', skseo_e($txt['skseo_copy']), '</button>
				</div>
				<p class="smalltext skseo-muted">', skseo_e($txt['skseo_submit_consoles']), '</p>
			</div>';

	if ($o['activity'] !== null)
	{
		$a = $o['activity'];
		echo '
			<div class="cat_bar"><h3 class="catbg">', skseo_e($txt['skseo_crawl_14d']), '</h3></div>
			<div class="windowbg skseo-panel">
				<div class="skseo-spark" role="img" aria-label="', skseo_e($txt['skseo_crawl_14d']), '">';
		foreach ($a['days'] as $day => $n)
		{
			$d = (string) $day;
			echo '<span style="height:', max(2, round($n / $a['max'] * 100, 1)), '%" title="', skseo_e(substr($d, 6, 2) . '/' . substr($d, 4, 2) . ': ' . comma_format($n)), '"></span>';
		}
		echo '
				</div>';
		if (!empty($a['by_bot']))
		{
			echo '
				<ul class="skseo-botlist">';
			foreach ($a['by_bot'] as $bot => $n)
				echo '<li><span>', skseo_e($bot), '</span><b>', comma_format($n), '</b></li>';
			echo '
				</ul>';
		}
		if ($a['checked'] > 0)
			echo '
				<p class="smalltext skseo-muted">', sprintf($txt['skseo_dns_share'], round($a['verified'] / $a['checked'] * 100)), '</p>';
		echo '
			</div>';
	}
	else
		echo '
			<div class="infobox">', skseo_e($txt['skseo_get_bi']), '</div>';

	echo '
		</div>
	</div>';
}

/**
 * IndexNow tab.
 */
function template_skseo_indexnow()
{
	global $context, $txt;

	$n = $context['skseo_indexnow'];
	$form = function ($action, $label, $class = 'button') use ($context) {
		return '<form method="post" action="' . skseo_e($context['skseo_url'] . ';sa=indexnow') . '" class="skseo-inline"><input type="hidden" name="' . $context['session_var'] . '" value="' . $context['session_id'] . '"><button class="' . $class . '" name="skseo_do" value="' . $action . '">' . skseo_e($label) . '</button></form>';
	};

	if ($n['message'] !== '')
		echo '
	<div class="', strpos($n['message'], 'fail') !== false ? 'errorbox' : 'infobox', '">', skseo_e($txt[$n['message']]), '</div>';

	if (!$n['enabled'])
		echo '
	<div class="noticebox">', skseo_e($txt['skseo_indexnow_disabled']), '</div>';

	echo '
	<div class="skseo-grid">
		<div>
			<div class="cat_bar"><h3 class="catbg">', skseo_e($txt['skseo_key']), '</h3></div>
			<div class="windowbg skseo-panel">
				<dl class="skseo-dl">
					<dt>', skseo_e($txt['skseo_key']), '</dt><dd><code>', skseo_e($n['key']), '</code></dd>
					<dt>', skseo_e($txt['skseo_key_file']), '</dt><dd>', $n['file_ok'] ? '<span class="skseo-ok">' . skseo_e($txt['skseo_present']) . '</span> <a href="' . skseo_e($n['file_url']) . '" target="_blank" rel="noopener">' . skseo_e($txt['skseo_open']) . '</a>' : '<span class="skseo-warn">' . skseo_e($txt['skseo_missing']) . '</span>', '</dd>
					<dt>', skseo_e($txt['skseo_key_location']), '</dt><dd><code class="skseo-break">', skseo_e($n['location']), '</code></dd>
				</dl>
				<p class="smalltext skseo-muted">', skseo_e($txt['skseo_key_help']), '</p>
				<div class="skseo-actions">', $n['file_ok'] ? '' : $form('keyfile', $txt['skseo_create_keyfile']), $form('test', $txt['skseo_test']), $form('regenerate', $txt['skseo_regenerate']), '</div>
			</div>
		</div>
		<div>
			<div class="cat_bar"><h3 class="catbg">', sprintf($txt['skseo_queue_title'], comma_format($n['queued'])), '</h3></div>
			<div class="windowbg skseo-panel">
				<p class="smalltext">', skseo_e($txt['skseo_queue_help']), '</p>';
	if (empty($n['queue']))
		echo '
				<p class="skseo-muted">', skseo_e($txt['skseo_queue_empty']), '</p>';
	else
	{
		echo '
				<ul class="skseo-queue">';
		foreach ($n['queue'] as $row)
			echo '<li><a href="', skseo_e($row['url']), '" target="_blank" rel="noopener">', skseo_e($row['title']), '</a> <small class="skseo-muted">', timeformat($row['added']), '</small></li>';
		echo '
				</ul>';
	}
	echo '
				<div class="skseo-actions">', $form('flush', $txt['skseo_flush']), '</div>
			</div>
		</div>
	</div>

	<div class="cat_bar"><h3 class="catbg">', skseo_e($txt['skseo_log']), '</h3></div>
	<table class="table_grid skseo-table">
		<thead><tr class="title_bar"><th scope="col">', skseo_e($txt['skseo_when']), '</th><th scope="col">', skseo_e($txt['skseo_urls']), '</th><th scope="col">', skseo_e($txt['skseo_result']), '</th></tr></thead>
		<tbody>';
	if (empty($n['log']))
		echo '
			<tr class="windowbg"><td colspan="3" class="skseo-muted">', skseo_e($txt['skseo_none_sent']), '</td></tr>';
	foreach ($n['log'] as $row)
	{
		$status = (int) $row['s'];
		$key = 'skseo_status_' . $status;
		echo '
			<tr class="windowbg">
				<td>', timeformat($row['t']), '</td>
				<td>', comma_format($row['n']), '</td>
				<td><span class="', $status === 200 || $status === 202 ? 'skseo-ok' : 'skseo-warn', '">', $status ?: '&ndash;', '</span> ', skseo_e(isset($txt[$key]) ? $txt[$key] : $row['m']), '</td>
			</tr>';
	}
	echo '
		</tbody>
	</table>';
}

/**
 * Settings callback: boards left out of the sitemap.
 */
function template_callback_skseo_boards()
{
	global $context, $txt;

	echo '
		<dt>
			<strong>', $txt['skseo_boards_off'], '</strong><br>
			<span class="smalltext">', $txt['skseo_boards_off_sub'], '</span>
		</dt>
		<dd>
			<div class="skseo-boardlist">';
	foreach ($context['skseo_board_list'] as $category)
	{
		echo '
				<fieldset><legend>', $category['name'], '</legend>';
		foreach ($category['boards'] as $board)
			echo '
					<label style="margin-', $context['right_to_left'] ? 'right' : 'left', ': ', ((int) $board['child_level'] * 1.5), 'em;"><input type="checkbox" name="skseo_boards_off[]" value="', (int) $board['id'], '"', in_array((int) $board['id'], $context['skseo_boards_off'], true) ? ' checked' : '', '> ', $board['name'], '</label><br>';
		echo '
				</fieldset>';
	}
	echo '
			</div>
		</dd>';
}

/**
 * Preview tab.
 */
function template_skseo_preview()
{
	global $context, $txt, $scripturl;

	$v = $context['skseo_preview'];
	$f = $v['found'];
	echo '
	<form class="windowbg skseo-find" method="get" action="', $scripturl, '">
		<input type="hidden" name="action" value="admin"><input type="hidden" name="area" value="skullseo"><input type="hidden" name="sa" value="preview">
		<label for="skseo_topic">', $txt['skseo_pv_ask'], '</label>
		<input type="text" id="skseo_topic" name="topic_id" value="', skseo_e($v['asked'] !== '' ? $v['asked'] : ($f ? $f['id'] : '')), '" size="50">
		<button type="submit" class="button">', $txt['skseo_pv_show'], '</button>
	</form>';
	if (!$f)
	{
		echo '
	<div class="noticebox">', $txt['skseo_pv_nothing'], '</div>';
		return;
	}
	echo '
	<div class="skseo-grid">
		<div>
			<div class="cat_bar"><h3 class="catbg">', $txt['skseo_pv_search'], '</h3></div>
			<div class="windowbg skseo-panel">
				<div class="skseo-result">
					<div class="skseo-site"><span class="skseo-dot" aria-hidden="true">', skseo_e(mb_strtoupper(mb_substr($f['forum'], 0, 1, 'UTF-8'), 'UTF-8')), '</span><span><b>', skseo_e($f['forum']), '</b><br>', skseo_e($f['host']), ' &rsaquo; ', skseo_e($f['board']), '</span></div>
					<a href="', skseo_e($f['url']), '" target="_blank" rel="noopener">', skseo_e($f['title']), '</a>
					<p><span>', $f['replies'] ? sprintf($txt['skseo_pv_replies'], comma_format($f['replies'])) . ' &middot; ' : '', timeformat($f['date'], '%d %b %Y'), $f['description'] !== '' ? ' &mdash; ' : '', '</span>', skseo_e($f['description']), '</p>
				</div>
			</div>
			<div class="cat_bar"><h3 class="catbg">', $txt['skseo_pv_share'], '</h3></div>
			<div class="windowbg skseo-panel">
				<div class="skseo-share">', $f['image'] !== '' ? '<img src="' . skseo_e($f['image']) . '" alt="">' : '<div class="skseo-noimage">' . $txt['skseo_pv_no_image'] . '</div>', '
					<div><small>', skseo_e($f['host']), '</small><strong>', skseo_e($f['title']), '</strong><span>', skseo_e($f['description']), '</span></div>
				</div>
			</div>
		</div>
		<div>
			<div class="cat_bar"><h3 class="catbg">', $txt['skseo_health'], '</h3></div>
			<ul class="skseo-checks windowbg">';
	foreach ($f['notes'] as $note)
		echo '
				<li class="is-', $note[0], '"><span class="skseo-icon" aria-hidden="true"></span><span>', $note[1], '</span></li>';
	echo '
			</ul>
			<div class="windowbg skseo-panel"><p class="smalltext">', $txt['skseo_pv_address'], '</p><code class="skseo-break">', skseo_e($f['url']), '</code>
				<p class="smalltext skseo-muted">', $txt['skseo_pv_note'], '</p></div>
		</div>
	</div>';
}
