<?php
if (!defined('SMF'))
	die('No direct access.');

function template_menupro()
{
	global $context, $txt, $scripturl;
	$base = $context['mp_base'];
	$menu = $context['mp_menu'];
	echo '<div class="cat_bar"><h3 class="catbg">', $txt['mp_name'], '</h3></div><div class="windowbg mp">';
	if ($context['mp_broken'])
		echo '<div class="errorbox">', $txt['mp_broken'], '</div>';
	echo '<form method="post" action="', $base, '" class="mp-bar">';
	template_mp_hidden();
	echo '<strong class="mp-grow">', $txt[$context['mp_changed'] ? 'mp_pending' : 'mp_synced'], '</strong>',
		'<a class="button" href="', $base, ';mp_preview=', $context['mp_previewing'] ? '0' : '1', ';', $context['mp_session'], '">', $txt[$context['mp_previewing'] ? 'mp_preview_stop' : 'mp_preview_start'], '</a>';
	if ($context['mp_changed'])
		echo '<button class="button you_sure" type="submit" name="do" value="discard">', $txt['mp_discard'], '</button><button class="button active" type="submit" name="do" value="publish">', $txt['mp_publish'], '</button>';
	echo '</form>';
	if ($context['mp_previewing'])
		echo '<p class="noticebox">', $txt['mp_preview_on'], '</p>';
	if (!empty($context['mp_rules']['admin']['hidden']) || isset($context['mp_rules']['admin']['audience']))
		echo '<p class="noticebox">', sprintf($txt['mp_admin_hidden'], $scripturl . '?action=admin'), '</p>';
	echo '</div>';

	echo '<form method="post" action="', $base, '" id="mp-form" class="mp">';
	template_mp_hidden();
	echo '<div class="title_bar"><h3 class="titlebg">', $txt['mp_draft'], '</h3></div><div class="windowbg"><div class="mp-bar"><span class="mp-grow smalltext">', $txt['mp_tree_help'], '</span><a class="button active" href="', $base, ';add">', $txt['mp_add'], '</a></div>',
		'<ol class="mp-tree">';
	template_mp_rows($menu, '', 1);
	echo '</ol><fieldset class="mp-bar mp-bulk"><legend>', $txt['mp_selection_actions'], '</legend>',
		'<button class="button" type="submit" name="do" value="hide">', $txt['mp_hide'], '</button><button class="button" type="submit" name="do" value="show">', $txt['mp_show'], '</button>',
		'<label for="mp-target">', $txt['mp_move_selected'], '</label> <select id="mp-target" name="target">';
	foreach (template_mp_choices($menu, MenuProMenu::DEPTH) as $id => $label)
		echo '<option value="', $id, '">', $label, '</option>';
	echo '</select>';
	foreach (array('before', 'after', 'inside') as $where)
		echo '<button class="button" type="submit" name="do" value="', $where, '">', $txt['mp_move_' . $where], '</button>';
	if (isset($context['mp_draft']['_layout']) || isset($context['mp_draft']['_moves']))
		echo '<button class="button you_sure mp-end" type="submit" name="do" value="original">', $txt['mp_original'], '</button>';
	echo '</fieldset></div></form>';

	echo '<div class="title_bar"><h3 class="titlebg">', $txt['mp_backups'], '</h3></div><div class="windowbg mp"><p class="smalltext">', $txt['mp_tools_help'], '</p><div class="mp-bar">',
		'<a class="button" href="', $base, ';mp_export;', $context['mp_session'], '">', $txt['mp_export'], '</a><form method="post" action="', $base, '" enctype="multipart/form-data" class="mp-bar mp-end">';
	template_mp_hidden();
	echo '<label>', $txt['mp_import_label'], ' <input type="file" name="mp_file" accept=".json,application/json" required></label><button class="button" type="submit" name="do" value="import">', $txt['mp_import'], '</button></form></div>';
	if ($context['mp_history'])
	{
		echo '<form method="post" action="', $base, '">';
		template_mp_hidden();
		echo '<h4>', $txt['mp_history'], '</h4><ul class="mp-history">';
		foreach ($context['mp_history'] as $i => $row)
			echo '<li class="mp-bar"><span class="mp-grow">', $row['published_at'] ? timeformat((int) $row['published_at']) . ($row['real_name'] !== null ? ', ' . $row['real_name'] : '') : $txt['mp_history_old'], $i === 0 ? ' <em>(' . $txt['mp_history_now'] . ')</em>' : '',
				'</span><button class="button" type="submit" name="do" value="restore ', (int) $row['id_history'], '">', $txt['mp_restore'], '</button></li>';
		echo '</ul></form>';
	}
	echo '</div>';
}

/** The entries under one parent, each with its own buttons. Everything works without JavaScript; that adds dragging. */
function template_mp_rows($menu, $parent, $depth)
{
	global $context, $txt;
	$kids = $menu->kids[$parent] ?? array();
	foreach ($kids as $i => $id)
	{
		$id = (string) $id;
		$own = isset($context['mp_items'][$id]);
		$item = $own ? $context['mp_items'][$id] : ($context['mp_rules'][$id] ?? array());
		$hidden = $own ? !$item['enabled'] : !empty($item['hidden']);
		$node = $menu->nodes[$id];
		$tags = array();
		if ($hidden)
			$tags[] = $txt['mp_hidden'];
		if (($item['audience'] ?? 'all') !== 'all')
			$tags[] = $item['audience'] === 'groups' ? MenuProMenu::escape(implode(', ', array_intersect_key($context['mp_groups'], array_flip($item['groups'])))) : $txt['mp_' . $item['audience']];
		if (!empty($item['start']) || !empty($item['end']))
			$tags[] = $txt[!empty($item['end']) && $item['end'] <= gmdate('Y-m-d\TH:i') ? 'mp_over' : (!empty($item['start']) && $item['start'] > gmdate('Y-m-d\TH:i') ? 'mp_later' : 'mp_scheduled')];
		if ($own && $item['url'] === '')
			$tags[] = $txt['mp_heading'];
		if (!$own && !$hidden && !isset($context['mp_seen'][$id]))
			$tags[] = $txt['mp_not_you'];
		$changed = !$own && (isset($item['title']) || isset($item['icon']));
		$title = $changed && isset($item['title']) ? MenuProMenu::escape($item['title']) . ' <span class="smalltext">(' . $node['title'] . ')</span>' : $node['title'];
		$icon = $depth > 1 ? '' : (isset($item['icon']) ? MenuProMenu::icon($item['icon']) : ($own ? $node['icon'] : ''));
		$do = function ($op, $sign, $on = true) use ($id, $txt) {
			echo '<button type="submit" name="do" value="', $op, ' ', $id, '" title="', $txt['mp_do_' . $op], '" aria-label="', $txt['mp_do_' . $op], '"', $on ? '' : ' disabled', '>', $sign, '</button>';
		};
		$has = !empty($menu->kids[$id]);
		echo '<li><div class="mp-row', $hidden ? ' mp-off' : '', $own ? ' mp-own' : '', $context['mp_last'] === $id ? ' mp-last' : '', '" id="mp-', strtr($id, '/%', '__'), '" data-id="', $id, '" draggable="true">',
			'<input type="checkbox" name="source[]" value="', $id, '" aria-label="', strip_tags($node['title']), '">', '<span class="mp-grow">', $icon, '<strong>', $title, '</strong>';
		foreach ($tags as $tag)
			echo ' <span class="mp-tag">', $tag, '</span>';
		echo '</span><span class="mp-do">';
		$do('up', '↑', $i > 0);
		$do('down', '↓', $i < count($kids) - 1);
		$do('out', '←', $depth > 1);
		$do('in', '→', $i > 0 && $depth < MenuProMenu::DEPTH);
		echo '</span><span class="mp-do">';
		if ($depth < MenuProMenu::DEPTH)
			echo '<a href="', $context['mp_base'], ';add=', $id, '" title="', $txt['mp_do_add'], '" aria-label="', $txt['mp_do_add'], '">+</a>';
		echo '<a href="', $context['mp_base'], ';edit=', $id, '">', $txt['mp_do_edit'], '</a>';
		echo '<button type="submit" name="do" value="', $hidden ? 'show' : 'hide', ' ', $id, '">', $txt[$hidden ? 'mp_show' : 'mp_hide'], '</button></span></div>';
		if ($has)
		{
			// Admin alone has dozens of entries, so branches start closed unless something in them is yours.
			$open = $context['mp_last'] !== '' && $context['mp_last'] !== $id && $menu->within($context['mp_last'], $id);
			foreach ($context['mp_items'] as $key => $unused)
				$open = $open || ((string) $key !== $id && $menu->within($key, $id));
			echo '<details', $open ? ' open' : '', '><summary>', sprintf($txt['mp_entries'], count($menu->kids[$id])), '</summary><ol>';
			template_mp_rows($menu, $id, $depth + 1);
			echo '</ol></details>';
		}
		echo '</li>';
	}
}

/** id => indented label, for the select boxes. */
function template_mp_choices($menu, $depth, $without = null, $parent = '', $level = 1)
{
	$list = array();
	foreach ($menu->kids[$parent] ?? array() as $id)
	{
		if ($without !== null && (string) $id === $without)
			continue;
		$list[$id] = str_repeat('&nbsp;&nbsp;&nbsp;', $level - 1) . $menu->nodes[$id]['title'];
		if ($level < $depth)
			$list += template_mp_choices($menu, $depth, $without, $id, $level + 1);
	}
	return $list;
}

function template_menupro_link()
{
	global $context, $txt;
	$item = $context['mp_item'];
	$id = $context['mp_edit'];
	$menu = $context['mp_menu'];
	$parent = $id !== '' && isset($menu->nodes[$id]) ? $menu->parentOf($id) : $item['parent'];
	template_mp_open($txt[$id !== '' ? 'mp_edit' : 'mp_add']);
	template_mp_text('title', $item['title'], ' maxlength="80" required');
	template_mp_titles($item['titles']);
	template_mp_text('url', $item['url'], ' maxlength="1500"');
	echo '<dt><label for="mp-parent">', $txt['mp_parent'], '</label></dt><dd><select id="mp-parent" name="parent"><option value="">', $txt['mp_top'], '</option>';
	$choices = template_mp_choices($menu, MenuProMenu::DEPTH - 1, $id === '' ? null : $id);
	// A parent whose mod is switched off for now.
	if ($parent !== '' && !isset($choices[$parent]))
		$choices[$parent] = $parent;
	foreach ($choices as $key => $label)
		echo '<option value="', $key, '"', (string) $key === $parent ? ' selected' : '', '>', $label, '</option>';
	echo '</select><br><span class="smalltext">', $txt['mp_hint_parent'], '</span></dd>';
	template_mp_icon($item['icon'], false);
	template_mp_audience($item);
	foreach (array('start', 'end') as $key)
		template_mp_text($key, $item[$key], '', 'datetime-local');
	foreach (array('enabled', 'newtab') as $key)
		echo '<dt><label for="mp-', $key, '">', $txt['mp_' . $key], '</label></dt><dd><input type="checkbox" id="mp-', $key, '" name="', $key, '"', $item[$key] ? ' checked' : '', '></dd>';
	echo '</dl><div class="mp-bar"><button class="button active" type="submit" name="do" value="save ', $id, '">', $txt['mp_save'], '</button>';
	if ($id !== '')
		echo '<button class="button" type="submit" name="do" value="saveas ', $id, '">', $txt['mp_saveas'], '</button>';
	echo '<a class="button" href="', $context['mp_base'], '">', $txt['mp_cancel'], '</a>';
	if ($id !== '')
		echo '<button class="button you_sure mp-end" type="submit" name="do" value="delete ', $id, '" formnovalidate>', $txt['mp_delete'], '</button>';
	echo '</div></form></div>';
}

/** An entry that belongs to SMF or a mod: what it is called, how it looks and who sees it. */
function template_menupro_existing()
{
	global $context, $txt;
	$rule = $context['mp_item'];
	$id = $context['mp_edit'];
	$name = isset($context['mp_menu']->nodes[$id]) ? $context['mp_menu']->nodes[$id]['title'] : $id;
	template_mp_open(sprintf($txt['mp_edit_existing'], $name), $txt['mp_existing_help']);
	template_mp_text('title', $rule['title'] ?? '', ' maxlength="80" placeholder="' . strip_tags($name) . '"', 'text', 'mp_hint_rename');
	template_mp_titles($rule['titles'] ?? array());
	template_mp_icon($rule['icon'] ?? '', true);
	template_mp_audience($rule + array('audience' => 'all', 'groups' => array()), 'mp_hint_audience');
	echo '</dl><div class="mp-bar"><button class="button active" type="submit" name="do" value="change ', $id, '">', $txt['mp_save'], '</button><a class="button" href="', $context['mp_base'], '">', $txt['mp_cancel'], '</a>',
		'<button class="button mp-end" type="submit" name="do" value="reset ', $id, '">', $txt['mp_reset'], '</button></div></form></div>';
}

function template_mp_open($title, $about = '')
{
	global $context;
	echo '<div class="cat_bar"><h3 class="catbg">', $title, '</h3></div><div class="windowbg mp">', $about !== '' ? '<p>' . $about . '</p>' : '', '<form method="post" action="', $context['mp_base'], '">';
	template_mp_hidden();
	echo '<dl class="settings">';
}

function template_mp_text($key, $value, $more = '', $type = 'text', $hint = null)
{
	global $txt;
	$hint = $hint === null ? 'mp_hint_' . $key : $hint;
	echo '<dt><label for="mp-', $key, '">', $txt['mp_' . $key], '</label></dt><dd><input id="mp-', $key, '" type="', $type, '" name="', $key, '" value="', MenuProMenu::escape($value), '"', $more, '>',
		isset($txt[$hint]) ? '<br><span class="smalltext">' . sprintf($txt[$hint], getUserTimezone()) . '</span>' : '', '</dd>';
}

function template_mp_titles($titles)
{
	global $context, $txt;
	foreach ($context['mp_languages'] as $key => $name)
		echo '<dt><label for="mp-title-', $key, '">', sprintf($txt['mp_title_in'], $name), '</label></dt><dd><input type="text" id="mp-title-', $key, '" name="titles[', $key, ']" maxlength="80" value="', MenuProMenu::escape($titles[$key] ?? ''), '"></dd>';
}

function template_mp_icon($icon, $optional)
{
	global $txt;
	$emoji = strpos($icon, 'e:') === 0 ? substr($icon, 2) : '';
	echo '<dt><label for="mp-icon">', $txt['mp_icon'], '</label></dt><dd><span id="mp-icon-now"></span> <select id="mp-icon" name="icon">';
	if ($optional)
		echo '<option value="">', $txt['mp_icon_keep'], '</option>';
	foreach (MENUPRO_ICONS as $key)
		echo '<option value="', $key, '"', $icon === $key || ($key === 'regcenter' && $icon === 'signup') ? ' selected' : '', '>', $txt['mp_icon_' . $key], '</option>';
	echo '</select> <label>', $txt['mp_icon_emoji'], ' <input type="text" name="emoji" size="4" maxlength="12" value="', MenuProMenu::escape($emoji), '"></label></dd>';
}

function template_mp_audience($item, $hint = '')
{
	global $context, $txt;
	echo '<dt><label for="mp-audience">', $txt['mp_audience'], '</label></dt><dd><select id="mp-audience" name="audience">';
	foreach (array('all', 'guests', 'members', 'groups') as $key)
		echo '<option value="', $key, '"', $item['audience'] === $key ? ' selected' : '', '>', $txt['mp_' . $key], '</option>';
	echo '</select>', $hint !== '' ? '<br><span class="smalltext">' . $txt[$hint] . '</span>' : '', '</dd><dt>', $txt['mp_groups'], '</dt><dd id="mp-groups" class="mp-groups">';
	foreach ($context['mp_groups'] as $id => $name)
		echo '<label><input type="checkbox" name="groups[]" value="', $id, '"', in_array($id, $item['groups'], true) ? ' checked' : '', '> ', MenuProMenu::escape($name), '</label>';
	echo '</dd>';
}

function template_mp_hidden()
{
	global $context;
	foreach (array($context['session_var'] => $context['session_id'], $context['mp-edit_token_var'] => $context['mp-edit_token'], 'mp_write' => '1', 'revision' => $context['mp_revision']) as $key => $value)
		echo '<input type="hidden" name="', $key, '" value="', $value, '">';
}
