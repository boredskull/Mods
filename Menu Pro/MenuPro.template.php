<?php
if (!defined('SMF'))
	die('No direct access.');

function template_menupro()
{
	global $context, $txt;
	if (!empty($context['mp_settings_template']) && (empty($context['settings_save_dont_show']) || !empty($context['config_vars'])))
		loadSubTemplate($context['mp_settings_template']);
	$item = $context['mp_item'];
	$base = MenuPro::escape($context['mp_base']);
	echo '<div class="cat_bar"><h3 class="catbg">', $txt['mp_name'], '</h3></div>
	<div class="windowbg"><p>', $txt['mp_intro'], '</p><p><strong>',
		$txt[$context['mp_changed'] ? 'mp_pending' : 'mp_synced'], '</strong></p>';
	echo '<form method="post" action="', $base, '">';
	template_mp_hidden();
	if ($context['mp_changed'])
	{
		template_mp_button('publish');
		template_mp_button('discard');
	}
	if ($context['mp_previous'])
		template_mp_button('restore');
	echo '</form>';
	// Preview, export and import all act on the draft; nothing reaches visitors until Publish.
	echo '<div class="mp-tools"><a class="button" href="', $base, ';mp_preview=', $context['mp_previewing'] ? '0' : '1', ';', MenuPro::escape($context['mp_session']), '">',
		$txt[$context['mp_previewing'] ? 'mp_preview_stop' : 'mp_preview_start'], '</a>',
		' <a class="button" href="', $base, ';mp_export;', MenuPro::escape($context['mp_session']), '">', $txt['mp_export'], '</a>',
		'<form method="post" action="', $base, '" enctype="multipart/form-data" class="mp-import">';
	template_mp_hidden();
	echo '<label>', $txt['mp_import_label'], ' <input type="file" name="mp_file" accept=".json,application/json" required></label>';
	template_mp_button('import');
	echo '</form></div>';
	if ($context['mp_previewing'])
		echo '<p class="mp-note">', $txt['mp_preview_on'], '</p>';
	echo '<p class="mp-note"><small>', $txt['mp_tools_help'], '</small></p></div>';
	$parents = array('' => $txt['mp_top']);
	$anchors = array('' => $txt['mp_append']);
	foreach (MenuPro::NATIVE as $key)
		$anchors[$key] = $parents[$key] = $txt['mp_native_' . $key];
	// Include other mods' buttons when present and keep saved placements editable if a mod is disabled.
	foreach ($context['mp_items'] as $id => $row)
	{
		$parents[$id] = $row['title'];
		if (MenuPro::externalKey($row['parent']))
			$parents[$row['parent']] = substr($row['parent'], 9);
		if (MenuPro::externalKey($row['before']))
			$anchors[$row['before']] = substr($row['before'], 9);
	}
	$existing = isset($context['mp_catalogue']) ? $context['mp_catalogue'] : MenuProLayout::catalogue(isset($context['menu_buttons']) ? $context['menu_buttons'] : array());
	foreach (MenuPro::NATIVE as $key)
		if (!isset($existing[$key]))
			$existing[$key] = $txt['mp_native_' . $key];
	$_SESSION['mp_existing_paths'] = array_fill_keys(array_keys($existing), true);
	foreach ($existing as $key => $label)
	{
		$position = in_array($key, MenuPro::NATIVE, true) ? $key : 'external:' . $key;
		if (substr_count($key, '/') < 2)
			$parents[$position] = $label;
		if (strpos($key, '/') === false)
			$anchors[$position] = $label;
	}
	template_mp_existing($existing, $base);
	echo '<div class="title_bar"><h3 class="titlebg">', $txt['mp_draft'], '</h3></div><div class="windowbg">';
	if (!$context['mp_items'])
		echo '<p>', $txt['mp_empty'], '</p>';
	else
	{
		echo '<div style="overflow-x:auto"><table class="table_grid"><thead><tr>';
		foreach (array('title','parent','rank','audience','status') as $field)
			echo '<th scope="col">', $txt['mp_' . $field], '</th>';
		echo '</tr></thead><tbody>';
		foreach ($context['mp_items'] as $id => $row)
		{
			$audience = $txt['mp_' . $row['audience']];
			if ($row['audience'] === 'groups')
				$audience .= ' (' . implode(', ', array_intersect_key($context['mp_groups'], array_flip($row['groups']))) . ')';
			echo '<tr><td><a href="', $base, ';edit=', MenuPro::escape(rawurlencode($id)), '#mp-editor">', MenuPro::escape($row['title']), '</a></td><td>',
				MenuPro::escape(isset($parents[$row['parent']]) ? $parents[$row['parent']] : $row['parent']), '</td><td>', $row['rank'], '</td><td>', MenuPro::escape($audience),
				'</td><td>', $txt[$row['enabled'] ? 'mp_enabled' : 'mp_disabled'], '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
	echo '</div>';
	echo '<div class="title_bar" id="mp-editor"><h3 class="titlebg">',
		$txt[$context['mp_edit'] ? 'mp_edit' : 'mp_add'], '</h3></div><div class="windowbg"><form method="post" action="', $base, '">';
	template_mp_hidden();
	echo '<dl class="settings">';
	foreach (array('title' => 'text','url' => 'text','rank' => 'number','start' => 'datetime-local','end' => 'datetime-local') as $key => $type)
	{
		echo '<dt><label for="mp-', $key, '">', $txt['mp_' . $key], '</label></dt><dd><input id="mp-', $key,
			'" type="', $type, '" name="', $key, '" value="', MenuPro::escape($item[$key]), '"',
			$key === 'rank' ? ' min="0" max="9999" required' : '', in_array($key, array('title','url')) ? ' required' : '', '>',
			isset($txt['mp_hint_' . $key]) ? '<br><small>' . $txt['mp_hint_' . $key] . '</small>' : '', '</dd>';
	}
	$parents = array_diff_key($parents, $context['mp_descendants']);
	template_mp_select('parent', $parents);
	template_mp_select('before', $anchors);
	$audiences = array();
	foreach (array('all','guests','members','groups') as $key)
		$audiences[$key] = $txt['mp_' . $key];
	template_mp_select('audience', $audiences);
	template_mp_select('groups', $context['mp_groups'], true);
	$icons = array();
	foreach (MenuPro::ICONS as $key)
		$icons[$key] = $txt['mp_icon_' . $key];
	template_mp_select('icon', $icons);
	foreach (array('enabled','newtab') as $key)
		echo '<dt><label for="mp-', $key, '">', $txt['mp_' . $key], '</label></dt><dd><input type="checkbox" id="mp-',
			$key, '" name="', $key, '"', $item[$key] ? ' checked' : '', '></dd>';
	echo '</dl>';
	template_mp_button('save');
	if ($context['mp_edit'])
		template_mp_button('saveas');
	echo '</form>';
	if ($context['mp_edit'])
	{
		echo '<form method="post" action="', $base, '">';
		template_mp_hidden();
		template_mp_button('delete');
		echo ' <a href="', $base, '#mp-editor">', $txt['mp_add'], '</a></form>';
	}
	echo '</div>';
}

function template_mp_select($key, $choices, $multiple = false)
{
	global $context, $txt;
	$value = $context['mp_item'][$key];
	echo '<dt><label for="mp-', $key, '">', $txt['mp_' . $key], '</label></dt><dd><select id="mp-', $key,
		'" name="', $key, $multiple ? '[]" multiple size="' . min(8, max(4, count($choices))) . '"' : '"', '>';
	foreach ($choices as $id => $label)
		echo '<option value="', MenuPro::escape($id), '"',
			($multiple ? in_array($id, $value, true) : $id === $value) ? ' selected' : '', '>', MenuPro::escape($label), '</option>';
	echo '</select></dd>';
}

function template_mp_hidden()
{
	global $context;
	foreach (array($context['session_var'] => $context['session_id'], $context['mp-edit_token_var'] => $context['mp-edit_token'],
		'mp_write' => '1', 'revision' => $context['mp_revision'], 'item_id' => $context['mp_edit']) as $key => $value)
		echo '<input type="hidden" name="', MenuPro::escape($key), '" value="', MenuPro::escape($value), '">';
}

function template_mp_button($operation)
{
	global $txt;
	echo ' <button class="button" type="submit" name="operation" value="', $operation, '">', $txt['mp_' . $operation], '</button> ';
}

function template_mp_existing($existing, $base)
{
	global $context, $txt;
	$rules = $context['mp_rules'];
	$editable = $existing;
	foreach ($rules as $source => $rule)
	{
		if (empty($rule['state']) || $rule['state'] !== 'deleted')
		{
			if (!isset($editable[$source]))
				$editable[$source] = $source;
			continue;
		}
		unset($editable[$source]);
	}
	echo '<div class="title_bar"><h3 class="titlebg">', $txt['mp_existing'], '</h3></div><div class="windowbg"><p>',
		$txt['mp_bulk_help'], '</p><form class="mp-workspace" method="post" action="', $base, '">';
	template_mp_hidden();
	echo '<div><fieldset><legend>', $txt['mp_tabs'], '</legend><div class="mp-options">';
	foreach ($editable as $id => $label)
		if (strpos($id, '/') === false)
			template_mp_checkbox($id, $label, isset($rules[$id]['state']) ? $txt['mp_' . $rules[$id]['state']] : '');
	echo '</div></fieldset>';
	$submenus = array_filter(array_keys($editable), function ($path) { return strpos($path, '/') !== false; });
	if ($submenus)
	{
		echo '<details class="mp-details"><summary>', $txt['mp_submenu_items'], '</summary><div class="mp-options">';
		foreach ($submenus as $id)
			template_mp_checkbox($id, $editable[$id], isset($rules[$id]['state']) ? $txt['mp_' . $rules[$id]['state']] : '');
		echo '</div></details>';
	}
	echo '</div><div class="mp-controls"><fieldset><legend>', $txt['mp_selection_actions'], '</legend><div class="mp-buttons">';
	template_mp_button('hide');
	template_mp_button('show');
	template_mp_button('remove');
	echo '</div></fieldset><fieldset><legend>', $txt['mp_move_selected'], '</legend>';
	template_mp_path_select('placement', array('before' => $txt['mp_move_before'], 'after' => $txt['mp_move_after'], 'inside' => $txt['mp_move_inside']));
	template_mp_path_select('target', $editable);
	template_mp_button('move');
	echo '</fieldset></div></form>';
	if ($rules)
	{
		echo '<details class="mp-details"><summary>', $txt['mp_overrides'], '</summary><form method="post" action="', $base, '">';
		template_mp_hidden();
		echo '<div class="mp-options">';
		foreach ($rules as $source => $rule)
		{
			$status = array();
			if (!empty($rule['state']))
				$status[] = $txt['mp_' . $rule['state']];
			if (isset($rule['move']))
				$status[] = $txt['mp_move_' . $rule['move']] . ' ' . (isset($existing[$rule['target']]) ? $existing[$rule['target']] : $rule['target']);
			template_mp_checkbox($source, isset($existing[$source]) ? $existing[$source] : $source, implode(' · ', $status));
		}
		echo '</div>';
		template_mp_button('reset');
		echo '</form></details>';
	}
	echo '</div>';
}

function template_mp_checkbox($id, $label, $status)
{
	echo '<label class="mp-choice"><input type="checkbox" name="source[]" value="', MenuPro::escape($id), '"><span>',
		MenuPro::escape($label), $status !== '' ? '<small>' . MenuPro::escape($status) . '</small>' : '', '</span></label>';
}

function template_mp_path_select($key, $choices)
{
	global $txt;
	echo ' <label>', $txt['mp_' . $key], ' <select name="', $key, '" required>';
	foreach ($choices as $id => $label)
		echo '<option value="', MenuPro::escape($id), '">', MenuPro::escape($label), '</option>';
	echo '</select></label> ';
}
