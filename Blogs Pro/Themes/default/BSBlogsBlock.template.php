<?php
/**
 * Blogs Pro for SMF 2.1 - board index block. On its own so the board index doesn't load every blog page.
 *
 * @package BoredSkull:Blogs
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

function template_ic_block_bsblogs()
{
	global $context, $txt, $scripturl;

	echo '
			<div class="sub_bar">
				<h4 class="subbg">
					<a href="', $scripturl, '?action=blogs"><span class="main_icons posts"></span> ', $txt['bsblogs_latest'], '</a>
				</h4>
			</div>
			<ul style="list-style:none;margin:0;padding:4px 8px 8px">';

	foreach ($context['bsblogs_ic_entries'] as $entry)
		echo '
				<li style="padding:3px 0">
					<a style="font-weight:bold;margin-right:6px" href="', $entry['href'], '">', $entry['subject'], '</a>
					<span class="smalltext">', $txt['bsblogs_in'], ' <a href="', $entry['blog']['href'], '">', $entry['blog']['title'], '</a> &middot; ', $entry['time'], '</span>
				</li>';

	echo '
			</ul>';
}
