<?php
/**
 * Codeberg Integration: the settings page.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */

function template_bscb_admin()
{
	global $context, $scripturl, $txt;

	$values = $context['bscb_values'];
	$e = function ($text)
	{
		return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	};
	$hidden = '
			<input type="hidden" name="' . $context['session_var'] . '" value="' . $context['session_id'] . '">
			<input type="hidden" name="' . $context['bscb-admin_token_var'] . '" value="' . $context['bscb-admin_token'] . '">';
	$check = function ($name) use ($values, $txt)
	{
		echo '
				<dt>
					<label for="bscb_', $name, '">', $txt['bscb_set_' . $name], '</label>', isset($txt['bscb_set_' . $name . '_help']) ? '
					<br><span class="smalltext">' . $txt['bscb_set_' . $name . '_help'] . '</span>' : '', '
				</dt>
				<dd><input type="checkbox" id="bscb_', $name, '" name="bscb_', $name, '" value="1"', $values[$name] ? ' checked' : '', '></dd>';
	};

	if (isset($context['bscb_error']))
		echo '
	<div class="errorbox" role="alert">', $context['bscb_error'], '</div>';
	elseif (isset($_GET['saved']))
		echo '
	<div class="infobox" role="status">', $txt['bscb_saved'], '</div>';
	elseif (isset($_GET['checked']))
		echo '
	<div class="infobox" role="status">', (int) $_GET['checked'] ? sprintf($txt['bscb_checked_now'], (int) $_GET['checked']) : $txt['bscb_nothing_due'], '</div>';

	echo '
	<form action="', $context['post_url'], '" method="post" id="bscb_admin">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bscb_title'], '</h3>
		</div>
		<div class="windowbg">
			<dl class="settings">';

	$check('enabled');
	echo '
				<dt>
					<label for="bscb_repos">', $txt['bscb_repositories'], '</label>
					<br><span class="smalltext">', sprintf($txt['bscb_repos_help'], BSCB_MAX_REPOS), '</span>
				</dt>
				<dd><textarea id="bscb_repos" name="bscb_repos" rows="6" cols="50" spellcheck="false" placeholder="forgejo/forgejo&#10;https://git.example.org/owner/repository">', $e($values['repos']), '</textarea></dd>';
	$check('issues');
	$check('pulls');
	$check('panel');

	echo '
			</dl>
			<hr>
			<h4>', $txt['bscb_posting'], '</h4>
			<dl class="settings">
				<dt>
					<label for="bscb_board">', $txt['bscb_board'], '</label>
					<br><span class="smalltext">', $txt['bscb_board_help'], '</span>
				</dt>
				<dd>
					<select id="bscb_board" name="bscb_board">
						<option value="0">', $txt['bscb_board_none'], '</option>';

	// Board and category names are stored ready to show.
	$category = null;
	foreach ($context['bscb_boards'] as $id => $board)
	{
		if ($category !== $board['category'])
			echo $category === null ? '' : '
						</optgroup>', '
						<optgroup label="', strip_tags($category = $board['category']), '">';
		echo '
							<option value="', $id, '"', $values['board'] === $id ? ' selected' : '', '>', strip_tags($board['name']), '</option>';
	}

	echo $category === null ? '' : '
						</optgroup>', '
					</select>
				</dd>';
	$check('import');
	$check('pushes');

	echo '
			</dl>
			<hr>
			<h4>', $txt['bscb_webhook'], '</h4>
			<p>', $txt['bscb_webhook_help'], '</p>
			<dl class="settings">
				<dt>', $txt['bscb_hook_url'], '</dt>
				<dd><code>', $e($context['bscb_hook_url']), '</code></dd>
				<dt>', $txt['bscb_hook_type'], '</dt>
				<dd>Forgejo', $txt['bscb_hook_type_or'], '</dd>
				<dt>', $txt['bscb_hook_events'], '</dt>
				<dd>', $txt['bscb_hook_events_list'], '</dd>
				<dt>
					<label for="bscb_secret">', $txt['bscb_secret'], '</label>
					<br><span class="smalltext">', $txt[$context['bscb_has_secret'] ? 'bscb_secret_set' : 'bscb_secret_new'], '</span>
				</dt>
				<dd>
					<input type="text" id="bscb_secret" name="bscb_secret" value="', $context['bscb_new_secret'], '" size="44" maxlength="200" autocomplete="off" spellcheck="false">';
	if ($context['bscb_has_secret'])
		echo '
					<br><label><input type="checkbox" name="bscb_clear_secret" value="1"> ', $txt['bscb_secret_clear'], '</label>';
	echo '
				</dd>
				<dt>', $txt['bscb_hook_last'], '</dt>
				<dd>', $context['bscb_state']['hook'] ? timeformat($context['bscb_state']['hook']) : $txt['bscb_hook_never'], '</dd>
			</dl>
			<input type="submit" name="bscb_save" value="', $txt['save'], '" class="button">', $hidden, '
		</div>
	</form>';

	if (!$context['bscb_state']['checks'])
		return;

	echo '
	<form action="', $context['post_url'], '" method="post">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bscb_state'], '</h3>
		</div>
		<table class="table_grid">
			<thead>
				<tr class="title_bar">
					<th scope="col" class="lefttext">', $txt['bscb_repository'], '</th>';
	foreach (bscb_resources() as $resource)
		echo '
					<th scope="col" class="lefttext">', $txt['bscb_' . $resource], '</th>';
	echo '
				</tr>
			</thead>
			<tbody>';

	foreach (bscb_repos() as $key => $repo)
	{
		echo '
				<tr class="windowbg">
					<td><a href="', $scripturl, '?action=codeberg;repo=', rawurlencode($repo['name']), '">', $e($repo['name']), '</a></td>';

		foreach (bscb_resources() as $resource)
		{
			$state = $context['bscb_state']['checks'][$key][$resource] ?? array('fetched' => 0, 'http' => 0, 'fails' => 0, 'attempted' => 0);
			echo '
					<td>';
			if ($state['fails'])
				echo '<span class="error">', $state['http'] > 1 ? sprintf($txt['bscb_fail_http'], $state['http']) : $txt[$state['http'] === 1 ? 'bscb_fail_answer' : 'bscb_fail_connect'], '</span><br><span class="smalltext">', sprintf($txt['bscb_next_try'], timeformat($state['next_try'])), '</span>';
			else
				echo $state['fetched'] ? timeformat($state['fetched']) : $txt['bscb_waiting'];
			echo '</td>';
		}
		echo '
				</tr>';
	}

	echo '
			</tbody>
		</table>
		<p class="smalltext">', $txt['bscb_state_help'], '</p>
		<input type="submit" name="bscb_check" value="', $txt['bscb_check_now'], '" class="button">', $hidden, '
	</form>';
}
