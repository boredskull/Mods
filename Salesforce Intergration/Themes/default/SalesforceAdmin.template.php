<?php
/**
 * Salesforce Integration: the admin pages.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.4.0
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * The top of a page: what just happened, or what went wrong.
 */
function template_bssf_notice()
{
	global $context;

	if (!empty($context['bssf_error']))
		echo '
	<div class="errorbox" role="alert">', $context['bssf_error'], '</div>';
	elseif (!empty($context['bssf_did']))
		echo '
	<div class="infobox" role="status">', $context['bssf_did'], '</div>';
}

/**
 * What every form needs to be accepted.
 */
function template_bssf_hidden()
{
	global $context;

	echo '
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="hidden" name="', $context['bssf-admin_token_var'], '" value="', $context['bssf-admin_token'], '">';
}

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
		<a class="button floatnone" href="' . $scripturl . '?action=admin;area=salesforce;sa=settings">' . $txt['settings'] . '</a>' : '', $status === 'waiting' && allowedTo('admin_forum') ? '
		<a class="button floatnone" href="' . $scripturl . '?action=admin;area=salesforce;sa=connection">' . $txt['bssf_connection'] . '</a>' : '', '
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

/**
 * Connecting to an org.
 */
function template_bssf_connection()
{
	global $context, $txt;

	template_bssf_notice();

	echo '
	<form action="', $context['bssf_url'], 'connection" method="post" class="bssf_form" autocomplete="off">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bssf_connection'], '</h3>
		</div>
		<div class="windowbg">', $context['bssf_connected'] ? '
			<p class="bssf_state">' . sprintf($txt['bssf_connected_to'], $context['bssf_org']) . '</p>
			<p>' . $txt['bssf_kind_of_' . $context['bssf_kind']] . '</p>
			<hr>' : '', '
			<dl class="settings">
				<dt>
					<label for="bssf_domain">', $txt['bssf_domain'], '</label>
					<br><span class="smalltext">', $txt['bssf_domain_help'], '</span>
				</dt>
				<dd><input type="text" id="bssf_domain" name="bssf_domain" size="45" value="', $context['bssf_domain'], '" placeholder="mycompany.my.salesforce.com"></dd>
				<dt><label for="bssf_client">', $txt['bssf_client'], '</label></dt>
				<dd><input type="text" id="bssf_client" name="bssf_client" size="45" value="', $context['bssf_client'], '"></dd>
				<dt>
					<label for="bssf_secret">', $txt['bssf_secret'], '</label>
					<br><span class="smalltext">', $txt[$context['bssf_has_secret'] ? 'bssf_secret_kept' : 'bssf_secret_help'], '</span>
				</dt>
				<dd><input type="password" id="bssf_secret" name="bssf_secret" size="45" autocomplete="new-password"></dd>
			</dl>', $context['bssf_has_secret'] ? '
			<input type="submit" name="disconnect" value="' . $txt['bssf_disconnect'] . '" class="button you_sure" data-confirm="' . $txt['bssf_disconnect_sure'] . '" formnovalidate>' : '', '
			<input type="submit" name="connect" value="', $txt['bssf_connect'], '" class="button">';

	template_bssf_hidden();

	echo '
		</div>
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bssf_steps'], '</h3>
		</div>
		<div class="windowbg">
			<ol class="bssf_steps">
				<li>', implode('</li>
				<li>', $txt['bssf_steps_list']), '</li>
			</ol>
		</div>
	</form>';
}

/**
 * Members, and what became of them.
 */
function template_bssf_members()
{
	global $context, $txt;

	template_bssf_notice();

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bssf_members'], '</h3>
	</div>
	<div class="windowbg">';

	if ($context['bssf_object'] === '')
		echo '
		<p>', sprintf($txt['bssf_choose_object'], $context['bssf_url'] . 'settings'), '</p>';
	else
	{
		echo '
		<p class="bssf_state">', sprintf($txt['bssf_member_counts'], comma_format($context['bssf_counts']['linked']), comma_format($context['bssf_counts']['total'])), '</p>', $context['bssf_ready'] ? '' : '
		<p>' . $txt['bssf_not_ready'] . '</p>';

		if ($context['bssf_ready'])
		{
			echo '
		<form action="', $context['bssf_url'], 'members" method="post" class="bssf_form">
			<p>
				<label for="bssf_member">', $txt['bssf_send_one'], '</label>
				<input type="text" id="bssf_member" name="member" size="25">
				<input type="submit" name="send_one" value="', $txt['bssf_send'], '" class="button floatnone">
			</p>
			<p>
				<input type="submit" name="send_more" value="', $txt['bssf_send_more'], '" class="button floatnone">
				<span class="smalltext">', $txt['bssf_send_more_help'], '</span>
			</p>';
			template_bssf_hidden();
			echo '
		</form>';
		}
	}

	echo '
	</div>';
	template_show_list('bssf_list');
}

/**
 * What has happened.
 */
function template_bssf_log()
{
	global $context, $txt;

	template_bssf_notice();

	echo '
	<form action="', $context['bssf_url'], 'log" method="post" class="bssf_form">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bssf_log'], '</h3>
		</div>
		<div class="windowbg">
			<p>', sprintf($txt['bssf_calls_today'], comma_format($context['bssf_calls'])), $context['bssf_usage'] ? ' ' . sprintf($txt['bssf_calls_org'], comma_format($context['bssf_usage'][0]), comma_format($context['bssf_usage'][1])) : '', '</p>
			<p>
				<a class="button floatnone" href="', $context['bssf_url'], 'log', $context['bssf_only_errors'] ? '">' . $txt['bssf_log_all'] : ';errors">' . $txt['bssf_log_errors'], '</a>
				<input type="submit" name="clear" value="', $txt['bssf_log_clear'], '" class="button floatnone you_sure">
			</p>';

	template_bssf_hidden();

	echo '
		</div>
	</form>';
	template_show_list('bssf_list');
}
