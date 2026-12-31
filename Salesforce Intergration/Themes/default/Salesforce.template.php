<?php
/**
 * Salesforce Integration: the pages members see.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * A message, and a way back to signing in.
 */
function template_bssf_message()
{
	global $context, $scripturl, $txt;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $context['page_title'], '</h3>
	</div>
	<div class="windowbg">
		<p>', $context['bssf_message'], '</p>
		<a class="button floatnone" href="', $scripturl, '?action=login">', $txt['login'], '</a>
	</div>';
}

/**
 * Making a new account.
 */
function template_bssf_join()
{
	global $context, $scripturl, $txt;

	if ($context['bssf_errors'])
		echo '
	<div class="errorbox" role="alert">', implode('<br>', $context['bssf_errors']), '</div>';

	echo '
	<form action="', $scripturl, '?action=login;bssf=join" method="post">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bssf_join'], '</h3>
		</div>
		<div class="windowbg">
			<p>', $txt['bssf_join_help'], '</p>
			<dl class="settings">
				<dt><label for="bssf_name">', $txt['username'], '</label></dt>
				<dd><input type="text" id="bssf_name" name="bssf_name" maxlength="25" value="', $context['bssf_name'], '" required></dd>
				<dt>', $txt['email'], '</dt>
				<dd>', $context['bssf_email'], '</dd>
			</dl>';

	foreach ($context['bssf_agree'] as $name => $label)
		echo '
			<p><label><input type="checkbox" name="', $name, '" value="1" required> ', $label, '</label></p>';

	echo '
			<input type="submit" value="', $txt['bssf_join'], '" class="button">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="hidden" name="', $context['bssf-join_token_var'], '" value="', $context['bssf-join_token'], '">
		</div>
	</form>';
}

/**
 * A member's choices, in their profile.
 */
function template_bssf_profile()
{
	global $context, $txt;

	$hidden = '
			<input type="hidden" name="' . $context['session_var'] . '" value="' . $context['session_id'] . '">
			<input type="hidden" name="' . $context['bssf-profile_token_var'] . '" value="' . $context['bssf-profile_token'] . '">';

	if (isset($_GET['saved']))
		echo '
	<div class="infobox" role="status">', $txt['bssf_did_save'], '</div>';

	$shared = $context['bssf_details'];
	foreach (array('posts', 'forms', 'tickets', 'orders') as $what)
		if ($context['bssf_shares_' . $what])
			$shared[] = $txt['bssf_shares_' . $what];

	echo '
	<form action="', $context['bssf_post_url'], '" method="post">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bssf_sharing'], '</h3>
		</div>
		<div class="windowbg">
			<p>', $txt['bssf_sharing_help'], '</p>', $shared ? '
			<ul class="bbc_list">
				<li>' . implode('</li>
				<li>', $shared) . '</li>
			</ul>' : '', '
			<p><strong>', $txt[$context['bssf_shares'] ? 'bssf_sharing_on' : 'bssf_sharing_off'], '</strong></p>
			<button type="submit" name="bssf_choice" value="', $context['bssf_shares'] ? 'no' : 'yes', '" class="button floatnone">', $txt[$context['bssf_shares'] ? 'bssf_sharing_stop' : 'bssf_sharing_start'], '</button>', $hidden, '
		</div>
	</form>';

	if ($context['bssf_sso'])
		echo '
	<form action="', $context['bssf_sso_linked'] ? $context['bssf_post_url'] : $context['bssf_link_url'], '" method="post">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bssf_sso_title'], '</h3>
		</div>
		<div class="windowbg">
			<p>', $txt[$context['bssf_sso_linked'] ? 'bssf_sso_is_linked' : 'bssf_sso_not_linked'], '</p>
			<button type="submit" name="bssf_choice" value="unlink" class="button floatnone">', $txt[$context['bssf_sso_linked'] ? 'bssf_sso_unlink' : 'bssf_sso_link'], '</button>', $hidden, '
		</div>
	</form>';
}
