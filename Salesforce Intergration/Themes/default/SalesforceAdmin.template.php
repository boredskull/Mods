<?php
/**
 * Salesforce Integration: the admin pages.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.1.0
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * Where the integration stands and what the server is missing.
 */
function template_bssf_overview()
{
	global $context, $scripturl, $txt;

	$status = $context['bssf_status'];

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bssf_status'], '</h3>
	</div>
	<div class="windowbg" id="bssf_status">
		<p class="bssf_state">', $txt['bssf_status_' . $status], '</p>
		<p>', $txt['bssf_status_' . $status . '_help'], '</p>', $status === 'off' ? '
		<a class="button floatnone" href="' . $scripturl . '?action=admin;area=salesforce;sa=settings">' . $txt['settings'] . '</a>' : '', '
	</div>
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bssf_server'], '</h3>
	</div>
	<div class="windowbg">
		<dl class="settings" id="bssf_server">';

	foreach ($context['bssf_requirements'] as $name => $met)
		echo '
			<dt>
				<strong>', $txt['bssf_need_' . $name], '</strong>
				<br><span class="smalltext">', $txt['bssf_need_' . $name . '_help'], '</span>
			</dt>
			<dd class="', $met ? 'bssf_yes' : 'bssf_no', '">', $txt[$met ? 'bssf_met' : 'bssf_missing'], '</dd>';

	echo '
		</dl>
		<p class="smalltext">', sprintf($txt['bssf_version'], BSSF_VERSION), '</p>
	</div>';
}
