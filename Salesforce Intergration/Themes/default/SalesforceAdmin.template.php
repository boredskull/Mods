<?php
/**
 * Salesforce Integration: the admin pages.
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
 * A drop-down list.
 *
 * @param string $name Its name
 * @param array $options Names by value
 * @param string $chosen The one that's picked
 * @param string $blank What to call having none
 * @param string $label What it's for, for screen readers
 */
function template_bssf_select($name, $options, $chosen, $blank, $label)
{
	echo '<select name="', $name, '" aria-label="', $label, '">
							<option value="">', $blank, '</option>';
	foreach ($options as $value => $text)
		echo '
							<option value="', htmlspecialchars($value, ENT_QUOTES, 'UTF-8'), '"', (string) $value === (string) $chosen ? ' selected' : '', '>', $text, '</option>';
	echo '
						</select>';
}

/**
 * Salesforce fields for a drop-down list.
 *
 * @return array Labels by name
 */
function bssf_field_options()
{
	global $context;

	$options = array();
	foreach ($context['bssf_fields'] as $name => $field)
		$options[$name] = htmlspecialchars($field['label'] . ' (' . $name . ')', ENT_QUOTES, 'UTF-8') . ($field['required'] ? ' *' : '');

	return $options;
}

/**
 * Where the integration stands and what the server is missing.
 */
function template_bssf_overview()
{
	global $context, $scripturl, $txt;

	$status = $context['bssf_status'];

	foreach ($context['bssf_problems'] as $problem)
		echo '
	<div class="noticebox">', $txt['bssf_problem_' . $problem], '</div>';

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
		<h3 class="catbg">', $txt['bssf_dashboard'], '</h3>
	</div>
	<div class="windowbg">
		<ul id="bssf_tiles">';

	$counts = $context['bssf_counts'];
	$tiles = array(
		'members' => array(comma_format($counts['member']), sprintf($txt['bssf_of'], comma_format($context['bssf_total'])), 'members'),
		'cases' => array(comma_format($counts['case'] + $counts['ticket']), sprintf($txt['bssf_open'], comma_format($counts['case'] - $counts['closed'])), ''),
		'leads' => array(comma_format($counts['lead']), '', ''),
		'orders' => array(comma_format($counts['order']), '', ''),
		'comments' => array(comma_format($counts['comments']), '', ''),
		'queue' => array(comma_format($context['bssf_queue']['waiting']), sprintf($txt['bssf_gave_up'], comma_format($context['bssf_queue']['failed'])), 'queue'),
		'calls' => array(comma_format($context['bssf_calls']), $context['bssf_usage'] ? sprintf($txt['bssf_org_used'], comma_format($context['bssf_usage'][0]), comma_format($context['bssf_usage'][1])) : '', 'log'),
	);
	foreach ($tiles as $name => $tile)
		if ($tile[0] !== '0' || in_array($name, array('members', 'cases', 'queue', 'calls'), true))
			echo '
			<li>
				<strong>', $tile[0], '</strong>
				', $tile[2] === '' ? $txt['bssf_tile_' . $name] : '<a href="' . $context['bssf_url'] . $tile[2] . '">' . $txt['bssf_tile_' . $name] . '</a>', '
				<span class="smalltext">', $tile[1], '</span>
			</li>';

	echo '
		</ul>
		<p class="smalltext">', $context['bssf_last_run'] ? sprintf($txt['bssf_last_run'], timeformat($context['bssf_last_run'])) : $txt['bssf_never_run'], '</p>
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
			<h3 class="catbg">', $txt['bssf_sso_title'], '</h3>
		</div>
		<div class="windowbg">
			<p>', $txt['bssf_sso_desc'], '</p>
			<dl class="settings">
				<dt><label for="bssf_sso">', $txt['bssf_sso'], '</label></dt>
				<dd><input type="checkbox" id="bssf_sso" name="bssf_sso" value="1"', $context['bssf_sso'] ? ' checked' : '', '></dd>
				<dt>
					<label for="bssf_sso_join">', $txt['bssf_sso_join'], '</label>
					<br><span class="smalltext">', $txt['bssf_sso_join_help'], '</span>
				</dt>
				<dd><input type="checkbox" id="bssf_sso_join" name="bssf_sso_join" value="1"', $context['bssf_sso_join'] ? ' checked' : '', '></dd>
				<dt>
					<label for="bssf_sso_site">', $txt['bssf_sso_site'], '</label>
					<br><span class="smalltext">', $txt['bssf_sso_site_help'], '</span>
				</dt>
				<dd><input type="text" id="bssf_sso_site" name="bssf_sso_site" size="45" value="', $context['bssf_sso_site'], '" placeholder="mycompany.my.site.com/customers"></dd>
				<dt>
					<label for="bssf_callback">', $txt['bssf_callback'], '</label>
					<br><span class="smalltext">', $txt['bssf_callback_help'], '</span>
				</dt>
				<dd><input type="text" id="bssf_callback" size="45" value="', $context['bssf_callback'], '" readonly onclick="this.select();"></dd>
			</dl>
			<input type="submit" name="save_sso" value="', $txt['save'], '" class="button">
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
				<input type="submit" name="send_all" value="', $txt['bssf_send_all'], '" class="button floatnone">
				<span class="smalltext">', $txt['bssf_send_all_help'], '</span>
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
 * Which details go in which fields.
 */
function template_bssf_mapping()
{
	global $context, $txt;

	template_bssf_notice();

	echo '
	<form action="', $context['bssf_url'], 'mapping" method="post" class="bssf_form">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bssf_mapping'], $context['bssf_object'] === '' ? '' : ': ' . $txt['bssf_object_' . strtolower($context['bssf_object'])], '</h3>
		</div>
		<div class="windowbg">';

	if (!$context['bssf_fields'])
		echo '
			<p>', $context['bssf_object'] === '' ? sprintf($txt['bssf_choose_object'], $context['bssf_url'] . 'settings') : $txt['bssf_not_ready'], '</p>';
	else
	{
		echo '
			<p>', $txt['bssf_map_help'], '</p>
			<table class="table_grid bssf_map">
				<thead>
					<tr class="title_bar">
						<th class="lefttext">', $txt['bssf_map_field'], '</th>
						<th class="lefttext">', $txt['bssf_map_source'], '</th>
						<th class="lefttext">', $txt['bssf_map_text'], '</th>
					</tr>
				</thead>
				<tbody>';

		// A few empty lines to add more with.
		$options = bssf_field_options();
		$sources = array('text' => $txt['bssf_from_text']) + array_map(function ($name)
		{
			return htmlspecialchars($name, ENT_QUOTES, 'UTF-8', false);
		}, $context['bssf_sources']);
		$lines = array_pad($context['bssf_lines'], count($context['bssf_lines']) + 5, array('field' => '', 'source' => '', 'text' => ''));
		foreach ($lines as $number => $line)
		{
			echo '
					<tr class="windowbg">
						<td>';
			template_bssf_select('field[' . $number . ']', $options, $line['field'], $txt['bssf_blank'], $txt['bssf_map_field']);
			echo '</td>
						<td>';
			template_bssf_select('source[' . $number . ']', $sources, $line['source'], $txt['bssf_blank'], $txt['bssf_map_source']);
			echo '</td>
						<td><input type="text" name="text[', $number, ']" size="25" maxlength="255" value="', htmlspecialchars($line['text'], ENT_QUOTES, 'UTF-8'), '" aria-label="', $txt['bssf_map_text'], '"></td>
					</tr>';
		}

		echo '
				</tbody>
			</table>
			<input type="submit" name="reset" value="', $txt['bssf_map_reset'], '" class="button">
			<input type="submit" name="save" value="', $txt['save'], '" class="button">';
		template_bssf_hidden();
	}

	echo '
		</div>
	</form>';
}

/**
 * What's waiting to be sent.
 */
function template_bssf_queue()
{
	global $context, $txt;

	template_bssf_notice();

	echo '
	<form action="', $context['bssf_url'], 'queue" method="post" class="bssf_form">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bssf_queue'], '</h3>
		</div>
		<div class="windowbg">
			<p class="bssf_state">', sprintf($txt['bssf_queue_counts'], comma_format($context['bssf_queue']['waiting']), comma_format($context['bssf_queue']['failed'])), '</p>
			<p>', $txt['bssf_queue_help'], '</p>
			<p>', $context['bssf_ready'] && $context['bssf_queue']['waiting'] ? '
				<input type="submit" name="run" value="' . $txt['bssf_run'] . '" class="button floatnone">' : '', $context['bssf_queue']['failed'] ? '
				<input type="submit" name="retry" value="' . $txt['bssf_retry'] . '" class="button floatnone">
				<input type="submit" name="clear" value="' . $txt['bssf_clear_failed'] . '" class="button floatnone you_sure">' : '', '
			</p>';

	template_bssf_hidden();

	echo '
		</div>
	</form>';
	template_show_list('bssf_list');
}

/**
 * Which forms make leads.
 */
function template_bssf_forms()
{
	global $context, $txt;

	template_bssf_notice();

	echo '
	<form action="', $context['bssf_url'], 'forms" method="post" class="bssf_form">';

	if (!$context['bssf_fields'])
		echo '
		<div class="windowbg">', $context['bssf_forms'] ? $txt['bssf_not_ready'] : $txt['bssf_no_forms'], '</div>';
	else
	{
		$options = bssf_field_options();
		foreach ($context['bssf_forms'] as $board => $form)
		{
			echo '
		<div class="cat_bar">
			<h3 class="catbg">', $form['name'], '</h3>
		</div>
		<div class="windowbg">
			<label><input type="checkbox" name="on[', $board, ']" value="1"', isset($context['bssf_chosen'][$board]) ? ' checked' : '', '> ', $txt['bssf_form_on'], '</label>
			<dl class="settings">';
			foreach ($form['fields'] as $key => $label)
			{
				$label = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
				echo '
				<dt>', $label, '</dt>
				<dd>';
				template_bssf_select('to[' . $board . '][' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . ']', $options, $context['bssf_chosen'][$board][$key]['field'] ?? '', $txt['bssf_form_description'], $label);
				echo '</dd>';
			}
			echo '
			</dl>
		</div>';
		}
		echo '
		<input type="submit" name="save" value="', $txt['save'], '" class="button">';
		template_bssf_hidden();
	}

	echo '
	</form>';
}

/**
 * What comes back for members.
 */
function template_bssf_people()
{
	global $context, $txt;

	template_bssf_notice();

	echo '
	<form action="', $context['bssf_url'], 'people" method="post" class="bssf_form">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bssf_details'], '</h3>
		</div>
		<div class="windowbg">
			<p>', $txt['bssf_details_help'], '</p>';

	if ($context['bssf_fields'])
	{
		echo '
			<ol class="bssf_picks">';
		$options = bssf_field_options();
		foreach (array_pad($context['bssf_shown'], count($context['bssf_shown']) + 4, '') as $field)
		{
			echo '
				<li>';
			template_bssf_select('show[]', $options, $field, $txt['bssf_blank'], $txt['bssf_map_field']);
			echo '</li>';
		}
		echo '
			</ol>
			<input type="submit" name="save_details" value="', $txt['save'], '" class="button">';
	}
	else
		echo '
			<p>', $context['bssf_object'] === '' ? sprintf($txt['bssf_choose_object'], $context['bssf_url'] . 'settings') : $txt['bssf_not_ready'], '</p>';

	echo '
		</div>
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bssf_groups'], '</h3>
		</div>
		<div class="windowbg">', $context['bssf_unchecked'] ? '
			<div class="noticebox">' . $txt['bssf_unchecked'] . '</div>' : '', '
			<p>', $txt['bssf_groups_help'], '</p>
			<p>
				<label for="group_field">', $txt['bssf_group_field'], '</label>
				<input type="text" id="group_field" name="group_field" size="25" value="', htmlspecialchars($context['bssf_group_field'], ENT_QUOTES, 'UTF-8'), '">
			</p>
			<ol class="bssf_picks">';
	foreach (array_pad($context['bssf_rules'], count($context['bssf_rules']) + 3, array('value' => '', 'group' => 0)) as $number => $rule)
	{
		echo '
				<li>
					<input type="text" name="value[', $number, ']" size="25" maxlength="100" value="', htmlspecialchars($rule['value'], ENT_QUOTES, 'UTF-8'), '" aria-label="', $txt['bssf_group_value'], '">
					&rarr; ';
		template_bssf_select('group[' . $number . ']', $context['bssf_groups'], $rule['group'], $txt['bssf_blank'], $txt['bssf_groups']);
		echo '
				</li>';
	}
	echo '
			</ol>
			<input type="submit" name="save_groups" value="', $txt['save'], '" class="button">';
	template_bssf_hidden();
	echo '
		</div>
	</form>';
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
