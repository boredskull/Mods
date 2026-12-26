<?php
/**
 * Codeberg Integration: the dashboard, and the links above boards and topics.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */

function bscb_e($text)
{
	return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function template_bscb_panel_above()
{
	global $scripturl, $txt;

	echo '
	<nav class="bscb_panel roundframe" aria-label="', $txt['bscb_repositories'], '">
		<strong>', $txt['bscb_repositories'], '</strong>';

	foreach (bscb_repos() as $repo)
		echo '
		<a href="', $scripturl, '?action=codeberg;repo=', rawurlencode($repo['name']), '">', bscb_e($repo['name']), '</a>';

	echo '
	</nav>';
}

function template_bscb_panel_below()
{
}

function template_bscb_page()
{
	global $context, $scripturl, $txt;

	$bscb = $context['bscb'];
	$repo = $bscb['repo'];

	if (count($bscb['repos']) > 1)
	{
		echo '
	<nav class="bscb_repos" aria-label="', $txt['bscb_repositories'], '">';

		foreach ($bscb['repos'] as $key => $other)
			echo '
		<a class="button', $key === $repo['key'] ? ' active" aria-current="page' : '', '" href="', $scripturl, '?action=codeberg;repo=', rawurlencode($other['name']), '">', bscb_e($other['name']), '</a>';

		echo '
	</nav>';
	}

	echo '
	<div class="cat_bar">
		<h3 class="catbg">
			<span class="floatright"><a href="', bscb_e($repo['url']), '" target="_blank" rel="noopener">', sprintf($txt['bscb_open_on'], bscb_e($repo['server'])), '</a></span>
			', bscb_e($repo['name']), '
		</h3>
	</div>
	<div id="bscb">';

	foreach ($bscb['resources'] as $resource)
	{
		$saved = $bscb['saved'][$resource] ?? array('data' => null, 'fetched' => 0, 'http' => 0);

		echo '
		<section class="windowbg bscb_', $resource, '">
			<h4>', $txt['bscb_' . $resource];
		if ($resource !== 'release' && $saved['data'])
			echo ' <span class="amt">', count($saved['data']), count($saved['data']) >= ($resource === 'issues' ? 30 : 15) ? '+' : '', '</span>';
		echo '</h4>';

		if ($saved['data'] === null)
			echo '
			<p>', $saved['http'] === 0 && $saved['fetched'] === 0 ? $txt['bscb_not_yet'] : $txt['bscb_not_available'], '</p>';
		elseif ($saved['data'] === array())
			echo '
			<p>', $txt['bscb_none_' . $resource], '</p>';
		elseif ($resource === 'release')
			template_bscb_release($repo, $saved['data']);
		else
			template_bscb_list($repo, $resource, $saved['data']);

		if ($saved['fetched'])
			echo '
			<p class="smalltext bscb_when">', sprintf($txt['bscb_checked'], timeformat($saved['fetched'])), '</p>';

		echo '
		</section>';
	}

	echo '
	</div>';
}

function template_bscb_release($repo, $release)
{
	global $context, $txt;

	echo '
			<p>
				<a class="bscb_title" href="', bscb_e(bscb_link($repo, 'release', $release['tag'])), '" target="_blank" rel="noopener">', bscb_e($release['title']), '</a>
				<span class="smalltext">', bscb_e($release['tag']), $release['time'] ? ', ' . timeformat($release['time']) : '', '</span>
			</p>';

	if ($release['assets'])
	{
		echo '
			<ul class="bscb_files">';

		foreach ($release['assets'] as $asset)
			echo '
				<li><a href="', bscb_e(bscb_link($repo, 'asset', $release['tag'], $asset['name'])), '" rel="noopener">', bscb_e($asset['name']), '</a>', $asset['size'] ? ' <span class="smalltext">' . ($asset['size'] < 1048576 ? comma_format(max(1, $asset['size'] / 1024), 0) . ' ' . $txt['bscb_kb'] : comma_format($asset['size'] / 1048576, 1) . ' ' . $txt['bscb_mb']) . '</span>' : '', '</li>';

		echo '
			</ul>';
	}
}

function template_bscb_list($repo, $resource, $items)
{
	global $txt;

	echo '
			<ul class="bscb_items">';

	foreach ($items as $item)
		echo '
				<li>
					<a href="', bscb_e(bscb_link($repo, $resource, $item['number'])), '" target="_blank" rel="noopener"><span class="bscb_number">#', $item['number'], '</span> ', bscb_e($item['title'] !== '' ? $item['title'] : $txt['bscb_untitled']), '</a>
					<span class="smalltext">', $item['by'] !== '' ? sprintf($txt['bscb_by'], bscb_e($item['by'])) . ', ' : '', $item['time'] ? timeformat($item['time']) : '', $item['comments'] ? ', ' . sprintf($txt[$item['comments'] === 1 ? 'bscb_comment' : 'bscb_comments'], $item['comments']) : '', '</span>
				</li>';

	echo '
			</ul>';
}
