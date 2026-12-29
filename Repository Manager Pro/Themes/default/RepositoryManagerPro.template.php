<?php
/**
 * Repository Manager Pro 1.1.1 - templates.
 *
 * @package RepositoryManagerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

/** Text for a page. MySQL forums keep emoji as &#128512; codes. */
function rmp_e($s)
{
	$s = preg_replace_callback('~&#(\d{4,7});~', function ($m)
	{
		return html_entity_decode($m[0], ENT_QUOTES, 'UTF-8');
	}, (string) $s);
	return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function rmp_t($key)
{
	global $txt;
	return isset($txt[$key]) ? $txt[$key] : rmp_e($key);
}
function rmp_link($sa, $extra = '')
{
	global $scripturl;
	return $scripturl . '?' . rmp_base($sa) . $extra;
}
function rmp_messages()
{
	global $context;
	foreach ($context['rmp_errors'] as $error)
		echo '
	<div class="errorbox">', $error, '</div>';
	if ($context['rmp_notice'] !== '')
		echo '
	<div class="infobox">', $context['rmp_notice'], '</div>';
	if (!$context['rmp_ready'])
		echo '
	<div class="errorbox">', rmp_t('rmp_extensions'), '</div>';
}
function rmp_bar($title, $right = '')
{
	echo '
	<div class="cat_bar"><h3 class="catbg">', $right !== '' ? '<span class="floatright">' . $right . '</span>' : '', $title, '</h3></div>';
}
function rmp_form($sa, $op, array $fields = array(), $class = '')
{
	global $context;
	echo '<form method="post" accept-charset="UTF-8" action="', rmp_link($sa), '"', $class !== '' ? ' class="' . $class . '"' : '', '>',
		'<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">',
		'<input type="hidden" name="', $context['rmp-admin_token_var'], '" value="', $context['rmp-admin_token'], '">';
	foreach (array('rmp_op' => $op) + $fields as $key => $value)
		echo '<input type="hidden" name="', $key, '" value="', rmp_e($value), '">';
}
/**
 * A form that is only a button. $busy: it contacts the repository, so it can
 * take a moment.
 */
function rmp_action($sa, $op, $label, array $fields = array(), $class = 'button', $busy = false, $sure = '')
{
	global $context;
	rmp_form($sa, $op, $fields, 'rmp_inline');
	echo '<button type="submit" class="', $class, '"', $busy ? ' data-rmp-busy="' . rmp_t('rmp_busy') . '"' : '', $busy && !$context['rmp_ready'] ? ' disabled' : '', $sure !== '' ? ' data-rmp-sure="' . rmp_t($sure) . '"' : '', '>', rmp_t($label), '</button></form>';
}
function rmp_source_label($s, $link = false)
{
	$s = is_string($s) ? RMP_Store::unpack($s) : $s;
	if (!isset($s['provider'], $s['owner'], $s['repo'], $s['path'], $s['ref']))
		return '';
	$text = rmp_t('rmp_provider_' . $s['provider']) . ' &middot; ' . rmp_e($s['owner'] . '/' . $s['repo'] . ($s['path'] !== '' ? '/' . $s['path'] : '')) . ($s['ref'] !== '' ? ' <span class="rmp_ref">' . rmp_e(strlen($s['ref']) === 40 ? substr($s['ref'], 0, 10) : $s['ref']) . '</span>' : '');
	return $link ? '<a href="' . rmp_e(RMP_Source::url($s)) . '" target="_blank" rel="noopener">' . $text . '</a>' : $text;
}
/** A file at the commit that is being looked at, on GitHub or Codeberg. */
function rmp_file(array $m, $path, $line = 0)
{
	return '<a href="' . rmp_e(RMP_Source::fileUrl($m['source'], $m['pin']['commit'], $path, $line)) . '" target="_blank" rel="noopener">' . rmp_e($path) . ($line ? ':' . (int) $line : '') . '</a>';
}
function rmp_kind($type)
{
	return '<span class="rmp_kind rmp_kind_' . ($type === 'theme' ? 'theme' : 'mod') . '">' . rmp_t($type === 'theme' ? 'rmp_theme' : 'rmp_mod') . '</span>';
}
function rmp_state($state, $label)
{
	return '<span class="rmp_state rmp_state_' . $state . '">' . $label . '</span>';
}
function rmp_url_fields($label = false)
{
	global $txt;
	if ($label)
		echo '
				<dt><label for="rmp_label">', rmp_t('rmp_name'), '</label><br><span class="smalltext">', rmp_t('rmp_name_hint'), '</span></dt>
				<dd><input type="text" name="label" id="rmp_label" maxlength="100" value="', rmp_e(rmp_input('label')), '"></dd>';
	echo '
				<dt><label for="rmp_ref">', rmp_t('rmp_ref_label'), '</label><br><span class="smalltext">', rmp_t('rmp_ref_hint'), '</span></dt>
				<dd><input type="text" name="ref" id="rmp_ref" maxlength="250" value="', rmp_e(rmp_input('ref')), '"></dd>
				<dt><label for="rmp_dir">', rmp_t('rmp_directory_label'), '</label><br><span class="smalltext">', rmp_t('rmp_directory_hint'), '</span></dt>
				<dd><input type="text" name="directory" id="rmp_dir" maxlength="500" value="', rmp_e(rmp_input('directory')), '"></dd>';
}

function template_rmp_nothing()
{
	rmp_messages();
}

function template_rmp_install()
{
	global $context;
	rmp_messages();
	rmp_bar(rmp_t('rmp_tab_install'));
	echo '
	<div class="windowbg rmp_box">';
	rmp_form('install', 'inspect');
	echo '
		<label for="rmp_url" class="rmp_big">', rmp_t('rmp_paste'), '</label>
		<div class="rmp_paste"><input type="url" name="url" id="rmp_url" required maxlength="2048" autofocus placeholder="https://github.com/boredskull/Mods/tree/main/API%20%26%20Webhooks" value="', rmp_e(rmp_input('url')), '">
			<button type="submit" class="button active" data-rmp-busy="', rmp_t('rmp_busy'), '"', $context['rmp_ready'] ? '' : ' disabled', '>', rmp_t('rmp_inspect'), '</button></div>
		<p class="smalltext">', rmp_t('rmp_paste_hint'), '</p>
		<label class="rmp_check"><input type="checkbox" name="follow" value="1" checked> ', rmp_t('rmp_follow_hint'), '</label>
		<details', rmp_input('ref') . rmp_input('directory') !== '' ? ' open' : '', '><summary>', rmp_t('rmp_more_options'), '</summary><dl class="settings">';
	rmp_url_fields();
	echo '
			</dl></details>
		</form>
	</div>
	<div class="information">', rmp_t('rmp_security_notice'), '</div>';
}

function template_rmp_preview()
{
	global $context;
	rmp_messages();
	if (empty($context['rmp_review']))
	{
		echo '
	<div class="information">', rmp_t('rmp_no_review'), ' <a href="', rmp_link('install'), '">', rmp_t('rmp_tab_install'), '</a></div>';
		return;
	}
	$m = $context['rmp_review'];
	$can = $context['rmp_can'];
	$theme = $m['type'] === 'theme';
	if (!empty($m['loose']))
		echo '
		<div class="noticebox">', rmp_t('rmp_loose_commit'), '</div>';
	if ($context['rmp_home'])
		echo '
		<div class="noticebox">', sprintf(rmp_t('rmp_other_home'), rmp_source_label($context['rmp_home'], true)), '</div>';
	rmp_bar(rmp_e($m['name']) . ' ' . rmp_e($m['version']));
	echo '
	<div class="windowbg rmp_box">
		<div class="rmp_head">', rmp_kind($m['type']), ' ',
			$context['rmp_fits'] ? rmp_state('current', rmp_t('rmp_fits')) : rmp_state('error', sprintf(rmp_t('rmp_fits_not'), SMF_VERSION)), ' ',
			$context['rmp_have'] !== '' ? rmp_state($can === 'update' || $can === 'reinstall' ? 'update' : 'missing', sprintf(rmp_t('rmp_you_have'), rmp_e($context['rmp_have']))) : '', '
		</div>
		<dl class="rmp_facts">
			<dt>', rmp_t('rmp_author'), '</dt><dd>', $m['author'] !== '' ? rmp_e($m['author']) : '&ndash;', '</dd>
			<dt>', rmp_t('rmp_source'), '</dt><dd>', rmp_source_label($m['source'], true), '</dd>
			<dt>', rmp_t('rmp_commit'), '</dt><dd><code>', substr($m['pin']['commit'], 0, 10), '</code>', $m['pin']['date'] ? ' &middot; ' . timeformat($m['pin']['date']) : '', '</dd>
			<dt>', rmp_t('rmp_made_for'), '</dt><dd>', rmp_e(implode(', ', array_filter($m['compat'])) ?: '–'), '</dd>
			<dt>', rmp_t('rmp_package_id'), '</dt><dd>', rmp_e($m['id']), '</dd>
			<dt>', rmp_t('rmp_files'), '</dt><dd>', sprintf(rmp_t('rmp_files_size'), comma_format(count($m['files'])), comma_format($m['size'] / 1024)), '</dd>
		</dl>';
	if ($m['log'])
	{
		echo '
		<h4>', rmp_t('rmp_latest_changes'), '</h4><ul class="rmp_log">';
		foreach ($m['log'] as $c)
			echo '<li><span>', rmp_e($c[1]), '</span> <span class="smalltext">', timeformat($c[2], false), '</span></li>';
		echo '</ul>';
	}
	echo '
		<details><summary>', sprintf(rmp_t('rmp_file_list'), comma_format(count($m['files']))), '</summary><ul class="rmp_files">';
	foreach ($m['files'] as $path => $f)
		echo '<li>', rmp_file($m, (string) $path), '</li>';
	echo '</ul></details>
	</div>';

	rmp_bar(rmp_t('rmp_scan_title'));
	echo '
		<div class="windowbg rmp_box" id="rmp_scan">';
	if (!isset($m['scan']))
	{
		echo '<p>', rmp_t('rmp_scan_what'), '</p>';
		rmp_action('preview', 'scan', 'rmp_scan', array('commit' => $m['pin']['commit']), 'button', true);
	}
	elseif (!$m['scan'])
		echo '<p>', rmp_state('current', rmp_t('rmp_scan_none')), '</p><p class="smalltext">', rmp_t('rmp_scan_limits'), '</p>';
	else
	{
		$kinds = array();
		foreach ($m['scan'] as $f)
			$kinds[$f[2]][] = $f;
		foreach ($kinds as $kind => $list)
		{
			echo '<details', $kind !== 'net' ? ' open' : '', '><summary>', rmp_t('rmp_scan_' . $kind), ' (', count($list), ')</summary><ul class="rmp_files">';
			foreach ($list as $f)
				echo '<li>', rmp_file($m, $f[0], $f[1]), ' <code>', rmp_e($f[3]), '</code></li>';
			echo '</ul></details>';
		}
		echo '<p class="smalltext">', rmp_t('rmp_scan_limits'), '</p>';
	}
	echo '</div>';

	$plan = $context['rmp_plan'];
	if ($plan)
	{
		rmp_bar(rmp_t('rmp_what_changes'));
		echo '
	<div class="windowbg rmp_box"><p>', sprintf(rmp_t('rmp_plan'), '<strong>' . rmp_e(basename($plan['theme']['dir'])) . '</strong>', count($plan['changed']), count($plan['new']), count($plan['removed'])), '</p>';
		$lists = array_filter(array('rmp_plan_changed' => $plan['changed'], 'rmp_plan_new' => $plan['new'], 'rmp_plan_removed' => $plan['removed']));
		if ($lists)
		{
			echo '<details><summary>', rmp_t('rmp_plan_files'), '</summary>';
			foreach ($lists as $key => $list)
				echo '<h4>', rmp_t($key), '</h4><ul class="rmp_files"><li>', implode('</li><li>', array_map('rmp_e', $list)), '</li></ul>';
			echo '</details>';
		}
		if ($plan['yours'])
			echo '<div class="noticebox">', rmp_t('rmp_plan_yours'), '<ul class="rmp_files"><li>', implode('</li><li>', array_map('rmp_e', $plan['yours'])), '</li></ul></div>';
		elseif (!$plan['known'])
			echo '<div class="noticebox">', rmp_t('rmp_plan_unknown'), '</div>';
		echo '<p class="smalltext">', rmp_t('rmp_plan_backup'), '</p></div>';
	}
	rmp_bar(rmp_t('rmp_ready_title'));
	echo '
	<div class="windowbg rmp_box">';
	if (!$theme && $can !== 'install')
		echo '<p>', rmp_t('rmp_mod_' . $can), '</p>';
	elseif (!$theme)
		echo '<p>', rmp_t('rmp_mod_next'), '</p>';
	if ($theme && !$context['rmp_fits'])
		echo '<p>', rmp_t('rmp_theme_incompatible'), '</p></div>';
	else
	{
		rmp_form('preview', 'install', array('commit' => $m['pin']['commit']));
		if ($theme && $plan)
			echo '
		<label class="rmp_check"><input type="radio" name="mode" value="update" checked> ', rmp_t('rmp_mode_update'), '</label>
		<label class="rmp_check"><input type="radio" name="mode" value="new"> ', rmp_t('rmp_mode_new'), '</label>';
		echo '
		<label class="rmp_check"><input type="checkbox" name="confirm_trust" value="1" required> ', rmp_t('rmp_confirm_trust'), '</label>
		<div class="rmp_buttons"><a class="button" href="', rmp_link('install'), '">', rmp_t('rmp_back'), '</a>
			<button type="submit" class="button active" data-rmp-busy="', rmp_t('rmp_busy_install'), '"', $context['rmp_ready'] ? '' : ' disabled', '>', rmp_t($theme ? ($plan ? 'rmp_go_theme' : 'rmp_install_theme') : 'rmp_go_mod'), '</button></div></form>
	</div>';
	}
}

/** After a theme was installed or updated. */
function template_rmp_done()
{
	global $context, $scripturl;
	rmp_messages();
	if (!$context['rmp_theme'])
		return;
	$id = $context['rmp_theme'];
	$sc = $context['session_var'] . '=' . $context['session_id'];
	rmp_bar(rmp_t('rmp_whats_next'));
	echo '
	<div class="windowbg rmp_box rmp_buttons rmp_left">
		<a class="button active" href="', $scripturl, '?theme=', $id, '" target="_blank" rel="noopener">', rmp_t('rmp_theme_look'), '</a>
		<a class="button" href="', $scripturl, '?action=admin;area=theme;sa=list;th=', $id, ';', $sc, '">', rmp_t('rmp_theme_settings'), '</a>
		<a class="button" href="', $scripturl, '?action=admin;area=theme;sa=admin;', $sc, '">', rmp_t('rmp_theme_default'), '</a>
		<a class="button" href="', rmp_link('repositories'), '">', rmp_t('rmp_tab_repositories'), '</a>
	</div>
	<div class="information">', rmp_t('rmp_theme_look_hint'), '</div>';
}

function template_rmp_repositories()
{
	global $context;
	rmp_messages();
	rmp_bar(rmp_t('rmp_tab_repositories'));
	if (!$context['rmp_repos'])
		echo '
	<div class="windowbg rmp_box">', rmp_t('rmp_no_repositories'), '</div>';
	foreach ($context['rmp_repos'] as $row)
	{
		$id = array('id' => $row['id_repo']);
		echo '
	<div class="windowbg rmp_repo">
		<div><a href="', rmp_link('repositories', ';repo=' . (int) $row['id_repo']), '"><strong>', rmp_e($row['repo_name']), '</strong></a> ', $row['trusted'] ? rmp_state('current', rmp_t('rmp_trusted')) : '', '
			<div class="smalltext">', rmp_source_label($row['source_json'], true), '<br>', (int) $row['cached_at'] ? sprintf(rmp_t('rmp_read_at'), (int) $row['packages'], timeformat((int) $row['cached_at'])) : rmp_t('rmp_not_read'), '</div></div>
		<div class="rmp_buttons">';
		// Opening a page never contacts anybody, so an old list is read again
		// with a button.
		if (RMP_Store::stale($row['cached_at']) && $context['rmp_ready'])
			rmp_action('repositories', 'load_repo', 'rmp_open', $id, 'button active', true);
		else
			echo '<a class="button active" href="', rmp_link('repositories', ';repo=' . (int) $row['id_repo']), '">', rmp_t('rmp_open'), '</a>';
		rmp_action('repositories', 'trust_repo', $row['trusted'] ? 'rmp_untrust' : 'rmp_trust', $id + array('on' => $row['trusted'] ? 0 : 1));
		rmp_action('repositories', 'remove_repo', 'rmp_remove', $id, 'button', false, 'rmp_remove_sure');
		echo '</div>
	</div>';
	}
	rmp_bar(rmp_t('rmp_add_repo'));
	echo '
	<div class="windowbg rmp_box">';
	rmp_form('repositories', 'save_repo');
	echo '
		<div class="rmp_paste"><input type="url" name="url" required maxlength="2048" aria-label="', rmp_t('rmp_url_label'), '" placeholder="https://github.com/boredskull/Themes" value="', rmp_e(rmp_input('url')), '">
			<button type="submit" class="button active" data-rmp-busy="', rmp_t('rmp_busy'), '"', $context['rmp_ready'] ? '' : ' disabled', '>', rmp_t('rmp_save_repo'), '</button></div>
		<label class="rmp_check"><input type="checkbox" name="trusted" value="1"> ', rmp_t('rmp_trust_hint'), '</label>
		<details><summary>', rmp_t('rmp_more_options'), '</summary><dl class="settings">';
	rmp_url_fields(true);
	echo '
		</dl></details></form>
	</div>';
}

/** The packages in one repository. */
function template_rmp_catalogue()
{
	global $context;
	rmp_messages();
	$repo = $context['rmp_repo'];
	$id = array('id' => $repo['id_repo']);
	if (RMP_Source::borrowed((string) (RMP_Store::unpack($repo['source_json'])['ref'] ?? '')))
		echo '
	<div class="noticebox">', rmp_t('rmp_loose_commit'), '</div>';
	rmp_bar(rmp_e($repo['repo_name']));
	echo '
	<div class="windowbg rmp_repo"><div class="smalltext">', rmp_source_label($repo['source_json'], true), '<br>', (int) $repo['cached_at'] ? sprintf(rmp_t('rmp_read_at'), count($context['rmp_catalogue']), timeformat((int) $repo['cached_at'])) : rmp_t('rmp_not_read'), '</div>
		<div class="rmp_buttons"><a class="button" href="', rmp_link('repositories'), '">', rmp_t('rmp_all_repos'), '</a>';
	if ($context['rmp_unfollowed'])
		rmp_action('repositories', 'follow_repo', 'rmp_follow_all', $id);
	rmp_action('repositories', 'load_repo', 'rmp_refresh', $id + array('fresh' => 1), 'button active', true);
	echo '</div></div>';
	if (!$context['rmp_catalogue'])
	{
		echo '
	<div class="windowbg rmp_box">', rmp_t((int) $repo['cached_at'] ? 'rmp_no_packages' : 'rmp_not_read'), '</div>';
		return;
	}
	echo '
	<div class="rmp_filter" hidden><input type="search" id="rmp_filter" placeholder="', rmp_t('rmp_search'), '" aria-label="', rmp_t('rmp_search'), '">
		<select id="rmp_show" aria-label="', rmp_t('rmp_show'), '"><option value="">', rmp_t('rmp_show_all'), '</option><option value="mod">', rmp_t('rmp_show_mod'), '</option><option value="theme">', rmp_t('rmp_show_theme'), '</option><option value="have">', rmp_t('rmp_show_have'), '</option><option value="update">', rmp_t('rmp_show_update'), '</option></select></div>
	<table class="table_grid rmp_table"><thead><tr class="title_bar"><th>', rmp_t('rmp_name'), '</th><th>', rmp_t('rmp_version'), '</th><th>', rmp_t('rmp_here'), '</th><th></th></tr></thead><tbody id="rmp_list">';
	foreach ($context['rmp_catalogue'] as $item)
	{
		$update = $item['can'] === 'update' || $item['can'] === 'reinstall';
		echo '
		<tr class="windowbg" data-tags="', $item['type'], $item['have'] !== '' ? ' have' : '', $update ? ' update' : '', '">
			<td><strong>', rmp_e($item['name']), '</strong> ', rmp_kind($item['type']), $item['path'] !== '' && $item['path'] !== $item['name'] ? '<div class="smalltext">' . rmp_e($item['path']) . '</div>' : '', '</td>
			<td>', rmp_e($item['version']), '</td>
			<td>', $item['id'] === '' ? rmp_state('error', rmp_t('rmp_broken')) : ($item['have'] === '' ? ($item['fits'] ? '<span class="rmp_none">' . rmp_t('rmp_not_here') . '</span>' : rmp_state('error', rmp_t('rmp_other_smf')))
				: ($update ? rmp_state('update', sprintf(rmp_t('rmp_you_have'), rmp_e($item['have']))) : rmp_state('current', rmp_e($item['have'])))), '</td>
			<td class="righttext">';
		if ($item['id'] !== '')
			rmp_action('repositories', 'inspect_item', $update ? 'rmp_update' : ($item['have'] !== '' ? 'rmp_look' : 'rmp_install'), $id + array('path' => $item['path'], 'kind' => $item['type']), 'button' . ($update ? ' active' : ''), true);
		echo '</td>
		</tr>';
	}
	echo '
	</tbody></table>
	<p class="rmp_empty" id="rmp_empty" hidden>', rmp_t('rmp_no_results'), '</p>';
}

function template_rmp_updates()
{
	global $context;
	rmp_messages();
	rmp_bar(sprintf(rmp_t($context['rmp_update_count'] === 1 ? 'rmp_updates_one' : 'rmp_updates_count'), $context['rmp_update_count']));
	if (!$context['rmp_tracked'])
	{
		echo '
	<div class="windowbg rmp_box">', rmp_t('rmp_no_tracking'), '</div>';
		return;
	}
	echo '
	<div class="windowbg rmp_repo"><div class="smalltext">', rmp_t('rmp_updates_notice'), '</div><div class="rmp_buttons">';
	rmp_action('updates', 'check_updates', 'rmp_check_updates', array(), 'button active', true);
	echo '</div></div>
	<table class="table_grid rmp_table"><thead><tr class="title_bar"><th>', rmp_t('rmp_name'), '</th><th>', rmp_t('rmp_here'), '</th><th>', rmp_t('rmp_latest'), '</th><th>', rmp_t('rmp_last_check'), '</th><th></th></tr></thead><tbody>';
	foreach ($context['rmp_tracked'] as $row)
	{
		$key = array('key' => $row['track_key']);
		echo '
		<tr class="windowbg">
			<td><strong>', rmp_e($row['package_name']), '</strong> ', rmp_kind($row['kind']), '<div class="smalltext">', rmp_source_label($row['source_json'], true), '</div></td>
			<td>', $row['installed'] !== '' ? rmp_e($row['installed']) : '<span class="rmp_none">' . rmp_t('rmp_not_here') . '</span>', '</td>
			<td>', rmp_state($row['state'], $row['state'] === 'update' || $row['state'] === 'missing' ? rmp_e($row['latest_version']) : sprintf(rmp_t('rmp_status_' . $row['state']), rmp_e($row['latest_version']))), '</td>
			<td class="smalltext">', timeformat((int) $row['checked_at']), '</td>
			<td class="righttext">';
		rmp_action('updates', 'inspect_update', $row['state'] === 'update' ? 'rmp_update' : ($row['state'] === 'missing' ? 'rmp_install' : 'rmp_look'), $key, 'button' . ($row['state'] === 'update' ? ' active' : ''), true);
		rmp_action('updates', 'check_one', 'rmp_check', $key, 'button', true);
		if ($row['state'] === 'update' || $row['state'] === 'skipped')
			rmp_action('updates', 'skip', $row['state'] === 'update' ? 'rmp_skip' : 'rmp_unskip', $key + array('on' => $row['state'] === 'update' ? 1 : 0));
		rmp_action('updates', 'untrack', 'rmp_untrack', $key);
		echo '</td>
		</tr>';
	}
	echo '
	</tbody></table>';
}

function template_rmp_backups()
{
	global $context, $txt;
	rmp_messages();
	if (!$context['rmp_backups'])
	{
		rmp_bar(rmp_t('rmp_tab_backups'));
		echo '
		<div class="windowbg rmp_box">', rmp_t('rmp_no_backups'), '</div>';
		return;
	}
	echo '
		<table class="table_grid rmp_table"><thead><tr class="title_bar"><th>', rmp_t('rmp_theme'), '</th><th>', rmp_t('rmp_version'), '</th><th>', rmp_t('rmp_here'), '</th><th>', rmp_t('rmp_made'), '</th><th></th></tr></thead><tbody>';
	foreach ($context['rmp_backups'] as $file => $b)
	{
		echo '
			<tr class="windowbg">
				<td><strong>', rmp_e($b['name']), '</strong><div class="smalltext">', rmp_e($file), ' &middot; ', comma_format($b['size'] / 1024), ' ', $txt['kilobyte'], '</div></td>
				<td>', rmp_e($b['version']), '</td>
				<td>', $b['theme'] ? rmp_e($b['theme']['version']) : '<span class="rmp_none">' . rmp_t('rmp_not_here') . '</span>', '</td>
				<td class="smalltext">', timeformat($b['time']), '</td>
				<td class="righttext">';
		if ($b['theme'])
			rmp_action('backups', 'restore', 'rmp_restore', array('file' => $file), 'button active', false, 'rmp_restore_sure');
		rmp_action('backups', 'delete_backup', 'rmp_delete', array('file' => $file), 'button', false, 'rmp_delete_sure');
		echo '</td>
			</tr>';
	}
	echo '
		</tbody></table>';
}

function template_rmp_history()
{
	global $context, $scripturl;
	rmp_messages();
	if (!$context['rmp_history'])
	{
		rmp_bar(rmp_t('rmp_tab_history'));
		echo '
	<div class="windowbg rmp_box">', rmp_t('rmp_no_history'), '</div>';
		return;
	}
	echo '
	<table class="table_grid rmp_table"><thead><tr class="title_bar"><th>', rmp_t('rmp_date'), '</th><th>', rmp_t('rmp_name'), '</th><th>', rmp_t('rmp_result'), '</th><th>', rmp_t('rmp_by'), '</th><th>', rmp_t('rmp_commit'), '</th></tr></thead><tbody>';
	foreach ($context['rmp_history'] as $row)
	{
		$bad = strpos($row['result'], 'rmp_') === 0;
		echo '
		<tr class="windowbg">
			<td class="smalltext">', timeformat((int) $row['created_at']), '</td>
			<td><strong>', rmp_e($row['package_name']), '</strong><div class="smalltext">', rmp_source_label($row['source_json'], true), '</div></td>
			<td>', rmp_state($bad ? 'error' : 'current', rmp_t('rmp_action_' . $row['operation'])), $bad ? '<div class="smalltext">' . strtr(rmp_t($row['result']), array('%d' => '?', '%s' => '?')) . '</div>' : '', '</td>
			<td>', $row['real_name'] != '' ? '<a href="' . $scripturl . '?action=profile;u=' . (int) $row['id_member'] . '">' . $row['real_name'] . '</a>' : rmp_t('rmp_automatic'), '</td>
			<td><code>', rmp_e(substr($row['commit_sha'], 0, 10)), '</code></td>
		</tr>';
	}
	echo '
	</tbody></table>', $context['rmp_pages'] !== '' ? '<div class="pagesection"><div class="pagelinks">' . $context['rmp_pages'] . '</div></div>' : '';
}

function template_rmp_settings()
{
	global $context, $txt;
	rmp_messages();
	$s = $context['rmp_settings'];
	rmp_bar(rmp_t('rmp_tab_settings'));
	echo '
	<div class="windowbg rmp_box">';
	rmp_form('settings', 'settings');
	echo '
		<dl class="settings">';
	$row = function ($name, $input)
	{
		echo '
			<dt><label for="rmp_', $name, '">', rmp_t('rmp_set_' . $name), '</label>', rmp_t('rmp_set_' . $name . '_hint') !== '' ? '<br><span class="smalltext">' . rmp_t('rmp_set_' . $name . '_hint') . '</span>' : '', '</dt><dd>', $input, '</dd>';
	};
	foreach (array('github', 'codeberg', 'themes', 'trusted_only', 'notify', 'alert') as $name)
		$row($name, '<input type="checkbox" name="' . $name . '" id="rmp_' . $name . '" value="1"' . (!empty($s[$name]) ? ' checked' : '') . '>');
	$select = '<select name="frequency" id="rmp_frequency">';
	foreach (array('daily', 'weekly', 'manual') as $f)
		$select .= '<option value="' . $f . '"' . ($s['frequency'] === $f ? ' selected' : '') . '>' . rmp_t('rmp_' . $f) . '</option>';
	$row('frequency', $select . '</select>');
	$row('size', '<input type="number" min="1" max="50" name="size" id="rmp_size" value="' . (int) $s['size'] . '"> ' . $txt['megabyte']);
	$row('cache_hours', '<input type="number" min="1" max="168" name="cache_hours" id="rmp_cache_hours" value="' . (int) $s['cache_hours'] . '"> ' . rmp_t('rmp_hours'));
	echo '
			<dt>', rmp_t('rmp_token'), '<br><span class="smalltext">', rmp_t('rmp_token_hint'), '</span></dt><dd>', defined('RMP_GITHUB_TOKEN') && RMP_GITHUB_TOKEN !== '' ? rmp_state('current', rmp_t('rmp_token_on')) : '<span class="rmp_none">' . rmp_t('rmp_token_off') . '</span>';
	$q = $_SESSION['rmp_quota'] ?? array();
	if (isset($q['remaining'], $q['limit'], $q['reset']) && $q['reset'] > time())
		echo '<div class="smalltext">', sprintf(rmp_t('rmp_quota'), comma_format($q['remaining']), comma_format($q['limit']), timeformat($q['reset'])), '</div>';
	echo '</dd>
		</dl>
		<div class="rmp_buttons"><button type="submit" class="button active">', rmp_t('rmp_save_settings'), '</button></div></form>
	</div>';
}
