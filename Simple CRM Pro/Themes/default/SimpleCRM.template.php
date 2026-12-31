<?php
/**
 * Simple CRM Pro: every page.
 *
 * @package SimpleCRMPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.1.0
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * The top of every CRM page.
 */
function template_bscr_above()
{
	global $context, $txt;

	echo '
	<div id="bscr">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bscr_title'], '</h3>
		</div>
		<nav class="bscr_tabs" aria-label="', $txt['bscr_title'], '">';

	foreach ($context['bscr_tabs'] as $tab)
		echo '
			<a href="', $tab[0], '"', $tab[2] ? ' class="active" aria-current="page"' : '', '>', $tab[1], '</a>';

	echo '
		</nav>';

	template_bscr_notice();
}

/**
 * The bottom of every CRM page.
 */
function template_bscr_below()
{
	echo '
	</div>';
}

/**
 * What just happened, or what went wrong.
 */
function template_bscr_notice()
{
	global $context;

	if ($context['bscr_error'] !== '')
		echo '
		<div class="errorbox" role="alert">', $context['bscr_error'], '</div>';
	elseif ($context['bscr_did'] !== '')
		echo '
		<div class="infobox" role="status">', $context['bscr_did'], '</div>';
}

/**
 * What every form needs to be accepted.
 */
function template_bscr_hidden()
{
	global $context;

	echo '
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">';
}

/**
 * A page's title and buttons.
 */
function template_bscr_heading()
{
	global $context;

	echo '
		<div class="bscr_heading">
			<h2>', $context['page_title'], '</h2>';

	if (!empty($context['bscr_buttons']))
	{
		echo '
			<div>';
		foreach ($context['bscr_buttons'] as $button)
			echo '
				<a class="button" href="', $button[0], '">', $button[1], '</a>';
		echo '
			</div>';
	}

	echo '
		</div>', empty($context['bscr_about']) ? '' : '
		<p class="information">' . $context['bscr_about'] . '</p>';
}

/**
 * One input of a form.
 *
 * @param array $input The input
 */
function template_bscr_input($input)
{
	$type = $input['type'] ?? 'text';
	$about = ' id="bscr_' . $input['name'] . '" name="' . $input['name'] . '"' . (empty($input['required']) ? '' : ' required');

	if ($type === 'select')
	{
		echo '<select', $about, '>';
		foreach ($input['options'] as $value => $text)
			echo '
					<option value="', $value, '"', (string) $value === (string) $input['value'] ? ' selected' : '', '>', $text, '</option>';
		echo '
				</select>';
	}
	elseif ($type === 'textarea')
		echo '<textarea', $about, ' rows="7">', $input['value'], '</textarea>';
	elseif ($type === 'check')
		echo '<input type="checkbox"', $about, ' value="1"', $input['value'] ? ' checked' : '', '>';
	else
	{
		echo '<input type="', $type, '"', $about, $type === 'file' ? ' accept=".csv,text/csv"' : ' value="' . $input['value'] . '"', $type === 'number' ? ' step="any"' : '', isset($input['list']) ? ' list="bscr_list_' . $input['name'] . '"' : '', '>';
		if (isset($input['list']))
		{
			echo '
				<datalist id="bscr_list_', $input['name'], '">';
			foreach ($input['list'] as $value)
				echo '
					<option value="', $value, '">';
			echo '
				</datalist>';
		}
	}
}

/**
 * A form.
 */
function template_bscr_form()
{
	global $context, $txt;

	$form = $context['bscr_form'];
	$context['page_title'] = $form['title'];
	template_bscr_heading();

	echo '
		<form action="', $form['url'], '" method="post" class="windowbg" enctype="multipart/form-data">
			<dl class="settings">';

	foreach ($form['inputs'] as $input)
	{
		echo '
				<dt>
					<label for="bscr_', $input['name'], '">', $input['label'], '</label>', empty($input['help']) ? '' : '
					<br><span class="smalltext">' . $input['help'] . '</span>', '
				</dt>
				<dd>';
		template_bscr_input($input);
		echo '</dd>';
	}

	echo '
			</dl>
			<div class="bscr_actions">
				<input type="submit" name="save" value="', $form['submit'] ?? $txt['save'], '" class="button">';
	foreach ($form['buttons'] as $button)
		echo '
				<input type="submit" name="', $button[0], '" value="', $button[1], '" class="button', $button[2] === '' ? '' : ' you_sure" data-confirm="' . $button[2], '" formnovalidate>';
	echo '
			</div>';
	template_bscr_hidden();
	echo '
		</form>';
}

/**
 * A table, with a filter above it if there is one.
 */
function template_bscr_list()
{
	global $context, $scripturl, $txt;

	template_bscr_heading();

	if (!empty($context['bscr_filters']))
	{
		echo '
		<form action="', $scripturl, '" method="get" class="windowbg bscr_filter">
			<input type="hidden" name="action" value="crm">
			<input type="hidden" name="sa" value="', isset($_GET['sa']) && $_GET['sa'] === 'companies' ? 'companies' : 'contacts', '">';
		foreach ($context['bscr_filters'] as $input)
		{
			echo '
			<label for="bscr_', $input['name'], '"><span>', $input['label'], '</span>
				';
			template_bscr_input($input);
			echo '
			</label>';
		}
		echo '
			<input type="submit" value="', $txt['bscr_find'], '" class="button">
		</form>';
	}

	if (!empty($context['bscr_facts']))
		template_bscr_facts();

	$list = $context['bscr_list'];
	template_bscr_table($list['heads'], $list['rows'], $list['none']);
	if ($list['pages'] !== '')
		echo '
		<div class="pagesection">
			<div class="pagelinks">', $list['pages'], '</div>
		</div>';
}

/**
 * A table on its own.
 *
 * @param array $heads The headings
 * @param array $rows The rows
 * @param string $none What to say if it's empty
 */
function template_bscr_table($heads, $rows, $none)
{
	if (!$rows)
	{
		echo '
		<div class="windowbg">', $none, '</div>';
		return;
	}

	echo '
		<table class="table_grid bscr_table">
			<thead>
				<tr class="title_bar">
					<th scope="col">', implode('</th>
					<th scope="col">', $heads), '</th>
				</tr>
			</thead>
			<tbody>';

	foreach ($rows as $row)
	{
		echo '
				<tr class="windowbg">';
		foreach ($row as $number => $cell)
			echo '
					<td data-label="', strip_tags($heads[$number] ?? ''), '">', $cell, '</td>';
		echo '
				</tr>';
	}

	echo '
			</tbody>
		</table>';
}

/**
 * Details in two columns.
 */
function template_bscr_facts()
{
	global $context;

	echo '
			<dl class="windowbg bscr_facts">';

	foreach ($context['bscr_facts'] as $label => $value)
		echo '
				<dt>', $label, '</dt>
				<dd>', $value, '</dd>';

	echo '
			</dl>';
}

/**
 * One contact.
 */
function template_bscr_contact()
{
	global $context, $txt;

	$id = $context['bscr_contact']['id_contact'];
	template_bscr_heading();
	template_bscr_facts();

	if (allowedTo('bscr_edit'))
	{
		echo '
		<form action="', bscr_url('contact;id=' . $id), '" method="post" class="bscr_actions">
			<a class="button" href="', bscr_url('edit;id=' . $id), '">', $txt['bscr_edit'], '</a>
			<input type="submit" name="delete" value="', $txt['delete'], '" class="button you_sure">';
		template_bscr_hidden();
		echo '
		</form>';
	}
}
