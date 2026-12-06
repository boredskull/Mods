<?php
/**
 * Header And Footer Pro - admin templates
 *
 * @package HeaderFooterPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

function template_hfpro_list()
{
	global $context, $txt, $scripturl;

	$session = $context['session_var'] . '=' . $context['session_id'];

	if (!empty($context['hfpro_message']))
		echo '
	<div class="infobox">', $context['hfpro_message'], '</div>';

	// Page map: where each position sits and how many blocks are in it.
	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['hfpro_page_map'], '</h3>
	</div>
	<div class="windowbg hfpro_map_wrap">
		<div class="hfpro_map">
			<div class="hfpro_map_row hfpro_map_meta">&lt;head&gt; <a href="#hfpro_pos_head">', $txt['hfpro_pos_head'], ' (', count($context['hfpro_blocks']['head']), ')</a></div>
			<div class="hfpro_map_row hfpro_map_slot"><a href="#hfpro_pos_body_top">', $txt['hfpro_pos_body_top'], ' (', count($context['hfpro_blocks']['body_top']), ')</a></div>
			<div class="hfpro_map_row hfpro_map_fixed">', $txt['hfpro_map_header'], '</div>
			<div class="hfpro_map_row hfpro_map_slot"><a href="#hfpro_pos_before_content">', $txt['hfpro_pos_before_content'], ' (', count($context['hfpro_blocks']['before_content']), ')</a></div>
			<div class="hfpro_map_row hfpro_map_fixed hfpro_map_tall">', $txt['hfpro_map_content'], '</div>
			<div class="hfpro_map_row hfpro_map_slot"><a href="#hfpro_pos_after_content">', $txt['hfpro_pos_after_content'], ' (', count($context['hfpro_blocks']['after_content']), ')</a></div>
			<div class="hfpro_map_row hfpro_map_fixed">', $txt['hfpro_map_footer'], '</div>
			<div class="hfpro_map_row hfpro_map_slot"><a href="#hfpro_pos_body_bottom">', $txt['hfpro_pos_body_bottom'], ' (', count($context['hfpro_blocks']['body_bottom']), ')</a></div>
		</div>
		<p class="hfpro_map_actions">
			<a class="button" href="', $scripturl, '?action=admin;area=hfpro;sa=edit">', $txt['hfpro_add_block'], '</a>
		</p>
	</div>

	<form action="', $scripturl, '?action=admin;area=hfpro;sa=order" method="post" accept-charset="', $context['character_set'], '">';

	foreach ($context['hfpro_blocks'] as $pos => $blocks)
	{
		echo '
		<div class="cat_bar" id="hfpro_pos_', $pos, '">
			<h3 class="catbg">', $txt['hfpro_pos_' . $pos], ' <span class="hfpro_count">', count($blocks), '</span></h3>
		</div>
		<p class="information hfpro_pos_help">', $txt['hfpro_pos_' . $pos . '_desc'], '</p>';

		if (empty($blocks))
		{
			echo '
		<div class="windowbg hfpro_empty">', $txt['hfpro_no_blocks'], '</div>';
			continue;
		}

		echo '
		<table class="table_grid hfpro_table" data-hfpro-sortable>
			<thead>
				<tr class="title_bar">
					<th scope="col" class="hfpro_col_order">', $txt['hfpro_col_order'], '</th>
					<th scope="col">', $txt['hfpro_col_title'], '</th>
					<th scope="col">', $txt['hfpro_col_type'], '</th>
					<th scope="col">', $txt['hfpro_col_rules'], '</th>
					<th scope="col">', $txt['hfpro_col_status'], '</th>
					<th scope="col" class="hfpro_col_actions">', $txt['hfpro_col_actions'], '</th>
				</tr>
			</thead>
			<tbody>';

		foreach ($blocks as $b)
		{
			$base = $scripturl . '?action=admin;area=hfpro;id=' . $b['id_block'];

			echo '
				<tr class="windowbg" draggable="true">
					<td class="hfpro_col_order">
						<span class="hfpro_handle" title="', $txt['hfpro_drag'], '">&#8942;&#8942;</span>
						<input type="number" name="order[', $b['id_block'], ']" value="', (int) $b['sort_order'], '" class="hfpro_order_input">
					</td>
					<td><a href="', $base, ';sa=edit"><strong>', $b['title'], '</strong></a></td>
					<td><span class="hfpro_tag">', $txt['hfpro_type_' . $b['content_type']], '</span></td>
					<td>', empty($b['rules']) ? '<span class="hfpro_muted">' . $txt['hfpro_rule_everyone'] . '</span>' : implode(', ', $b['rules']);

			if ($b['start_text'] !== '' || $b['end_text'] !== '')
				echo '
						<br><span class="smalltext">', $b['start_text'] !== '' ? $txt['hfpro_from'] . ' ' . $b['start_text'] . ' ' : '', $b['end_text'] !== '' ? $txt['hfpro_until'] . ' ' . $b['end_text'] : '', '</span>';

			echo '
					</td>
					<td><span class="hfpro_status hfpro_status_', $b['status'], '">', $txt['hfpro_status_' . $b['status']], '</span></td>
					<td class="hfpro_col_actions">
						<a href="', $base, ';sa=edit">', $txt['modify'], '</a> |
						<a href="', $base, ';sa=toggle;', $session, '">', $b['enabled'] ? $txt['hfpro_disable'] : $txt['hfpro_enable'], '</a> |
						<a href="', $base, ';sa=duplicate;', $session, '">', $txt['hfpro_duplicate'], '</a> |
						<a href="', $base, ';sa=delete;', $session, '" onclick="return confirm(', JavaScriptEscape($txt['hfpro_confirm_delete']), ');">', $txt['delete'], '</a>
					</td>
				</tr>';
		}

		echo '
			</tbody>
		</table>';
	}

	echo '
		<div class="flow_auto hfpro_save_order">
			<input type="submit" value="', $txt['hfpro_save_order'], '" class="button">
		</div>
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
	</form>';
}

function template_hfpro_edit()
{
	global $context, $txt, $scripturl;

	$b = $context['hfpro_block'];
	$allow = array_flip(hfpro_csv_ints($b['groups_allow']));
	$deny = array_flip(hfpro_csv_ints($b['groups_deny']));
	$b_in = array_flip(hfpro_csv_ints($b['boards_include']));
	$b_out = array_flip(hfpro_csv_ints($b['boards_exclude']));
	$themes = array_flip(hfpro_csv_ints($b['themes']));
	$langs = array_flip(hfpro_csv_tokens($b['languages']));

	if (!empty($context['hfpro_errors']))
		echo '
	<div class="errorbox">
		<ul>
			<li>', implode('</li><li>', $context['hfpro_errors']), '</li>
		</ul>
	</div>';

	if (!empty($context['hfpro_preview']))
	{
		echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['hfpro_preview'], '</h3>
	</div>
	<div class="windowbg hfpro_preview">';

		if ($context['hfpro_preview']['code'])
			echo '
		<p class="smalltext">', $txt['hfpro_preview_code'], '</p>
		<pre class="hfpro_pre">', $context['hfpro_preview']['html'], '</pre>';
		else
		{
			if (!empty($context['hfpro_block_css']))
				echo '
		<style>', implode("\n", $context['hfpro_block_css']), '</style>';
			echo $context['hfpro_preview']['html'];
		}

		echo '
	</div>';
	}

	echo '
	<form action="', $scripturl, '?action=admin;area=hfpro;sa=edit', $b['id_block'] ? ';id=' . $b['id_block'] : '', '" method="post" accept-charset="', $context['character_set'], '" id="hfpro_form">
		<div class="cat_bar">
			<h3 class="catbg">', $context['page_title'], '</h3>
		</div>
		<div class="windowbg">
			<fieldset class="hfpro_fs">
				<legend>', $txt['hfpro_fs_content'], '</legend>
				<dl class="settings">
					<dt><label for="hfpro_title">', $txt['hfpro_title'], '</label><br><span class="smalltext">', $txt['hfpro_title_desc'], '</span></dt>
					<dd><input type="text" name="title" id="hfpro_title" value="', $b['title'], '" size="50" maxlength="200" required></dd>

					<dt><label for="hfpro_type">', $txt['hfpro_content_type'], '</label></dt>
					<dd>
						<select name="content_type" id="hfpro_type">';

	foreach (hfpro_content_types() as $t)
		echo '
							<option value="', $t, '"', $b['content_type'] === $t ? ' selected' : '', '>', $txt['hfpro_type_' . $t], '</option>';

	echo '
						</select>
					</dd>

					<dt><label for="hfpro_enabled">', $txt['hfpro_enabled_block'], '</label></dt>
					<dd><input type="checkbox" name="enabled" id="hfpro_enabled" value="1"', $b['enabled'] ? ' checked' : '', '></dd>
				</dl>

				<label for="hfpro_content" class="hfpro_label">', $txt['hfpro_content'], '</label>
				<textarea name="content" id="hfpro_content" rows="16" class="hfpro_code" spellcheck="false">', htmlspecialchars($b['content'], ENT_QUOTES, 'UTF-8'), '</textarea>

				<div class="hfpro_vars">
					<label class="hfpro_inline"><input type="checkbox" name="use_vars" value="1"', $b['use_vars'] ? ' checked' : '', '> ', $txt['hfpro_use_vars'], '</label>
					<div class="hfpro_chips">';

	foreach ($context['hfpro_vars'] as $var)
		echo '<button type="button" class="hfpro_chip" data-hfpro-insert="', $var, '">', $var, '</button>';

	echo '
					</div>
				</div>
			</fieldset>

			<fieldset class="hfpro_fs">
				<legend>', $txt['hfpro_fs_placement'], '</legend>
				<dl class="settings">
					<dt><label for="hfpro_position">', $txt['hfpro_position'], '</label></dt>
					<dd>
						<select name="position" id="hfpro_position">';

	foreach (hfpro_positions() as $p)
		echo '
							<option value="', $p, '"', $b['position'] === $p ? ' selected' : '', '>', $txt['hfpro_pos_' . $p], '</option>';

	echo '
						</select>
						<div class="smalltext" id="hfpro_position_help">', $txt['hfpro_pos_' . $b['position'] . '_desc'], '</div>
					</dd>

					<dt><label for="hfpro_sort">', $txt['hfpro_col_order'], '</label><br><span class="smalltext">', $txt['hfpro_order_desc'], '</span></dt>
					<dd><input type="number" name="sort_order" id="hfpro_sort" value="', (int) $b['sort_order'], '"></dd>
				</dl>
				<dl class="settings" data-hfpro-visual>
					<dt><label for="hfpro_class">', $txt['hfpro_css_class'], '</label><br><span class="smalltext">', $txt['hfpro_css_class_desc'], '</span></dt>
					<dd><input type="text" name="css_class" id="hfpro_class" value="', $b['css_class'], '" size="40"></dd>

					<dt><label for="hfpro_device">', $txt['hfpro_device'], '</label></dt>
					<dd>
						<select name="device" id="hfpro_device">';

	foreach (hfpro_devices() as $d)
		echo '
							<option value="', $d, '"', $b['device'] === $d ? ' selected' : '', '>', $txt['hfpro_device_' . $d], '</option>';

	echo '
						</select>
					</dd>

					<dt><label for="hfpro_dismiss">', $txt['hfpro_dismissible'], '</label><br><span class="smalltext">', $txt['hfpro_dismissible_desc'], '</span></dt>
					<dd><input type="checkbox" name="dismissible" id="hfpro_dismiss" value="1"', $b['dismissible'] ? ' checked' : '', '></dd>
				</dl>
			</fieldset>
';

	template_hfpro_style_panel();

	echo '

			<fieldset class="hfpro_fs">
				<legend>', $txt['hfpro_fs_audience'], '</legend>
				<p class="smalltext">', $txt['hfpro_groups_desc'], '</p>
				<div class="hfpro_two_col">
					<div>
						<strong>', $txt['hfpro_groups_allow'], '</strong>
						<ul class="hfpro_checklist">';

	foreach ($context['hfpro_groups'] as $id => $name)
		echo '
							<li><label><input type="checkbox" name="groups_allow[]" value="', $id, '"', isset($allow[$id]) ? ' checked' : '', '> ', $name, '</label></li>';

	echo '
						</ul>
					</div>
					<div>
						<strong>', $txt['hfpro_groups_deny'], '</strong>
						<ul class="hfpro_checklist">';

	foreach ($context['hfpro_groups'] as $id => $name)
		echo '
							<li><label><input type="checkbox" name="groups_deny[]" value="', $id, '"', isset($deny[$id]) ? ' checked' : '', '> ', $name, '</label></li>';

	echo '
						</ul>
					</div>
				</div>';

	if (count($context['hfpro_languages']) > 1)
	{
		echo '
				<strong>', $txt['hfpro_languages'], '</strong> <span class="smalltext">', $txt['hfpro_empty_all'], '</span>
				<ul class="hfpro_checklist hfpro_inline_list">';

		foreach ($context['hfpro_languages'] as $key => $name)
			echo '
					<li><label><input type="checkbox" name="languages[]" value="', $key, '"', isset($langs[$key]) ? ' checked' : '', '> ', $name, '</label></li>';

		echo '
				</ul>';
	}

	echo '
			</fieldset>

			<fieldset class="hfpro_fs">
				<legend>', $txt['hfpro_fs_where'], '</legend>
				<dl class="settings">
					<dt><label for="hfpro_pin">', $txt['hfpro_pages_include'], '</label><br><span class="smalltext">', $txt['hfpro_pages_desc'], '</span></dt>
					<dd><input type="text" name="pages_include" id="hfpro_pin" value="', str_replace(',', ', ', $b['pages_include']), '" size="50" placeholder="home, board, topic, profile:summary"></dd>

					<dt><label for="hfpro_pout">', $txt['hfpro_pages_exclude'], '</label></dt>
					<dd><input type="text" name="pages_exclude" id="hfpro_pout" value="', str_replace(',', ', ', $b['pages_exclude']), '" size="50" placeholder="login, signup, post"></dd>

					<dt><label for="hfpro_admin">', $txt['hfpro_show_admin'], '</label></dt>
					<dd><input type="checkbox" name="show_admin" id="hfpro_admin" value="1"', $b['show_admin'] ? ' checked' : '', '></dd>
				</dl>
				<p class="smalltext">', $txt['hfpro_boards_desc'], '</p>
				<div class="hfpro_two_col">
					<div>
						<label for="hfpro_bin"><strong>', $txt['hfpro_boards_include'], '</strong></label>
						<select name="boards_include[]" id="hfpro_bin" multiple size="10" class="hfpro_multi">';

	hfpro_template_board_options($b_in);

	echo '
						</select>
					</div>
					<div>
						<label for="hfpro_bout"><strong>', $txt['hfpro_boards_exclude'], '</strong></label>
						<select name="boards_exclude[]" id="hfpro_bout" multiple size="10" class="hfpro_multi">';

	hfpro_template_board_options($b_out);

	echo '
						</select>
					</div>
				</div>';

	if (count($context['hfpro_themes']) > 1)
	{
		echo '
				<strong>', $txt['hfpro_themes'], '</strong> <span class="smalltext">', $txt['hfpro_empty_all'], '</span>
				<ul class="hfpro_checklist hfpro_inline_list">';

		foreach ($context['hfpro_themes'] as $id => $name)
			echo '
					<li><label><input type="checkbox" name="themes[]" value="', $id, '"', isset($themes[$id]) ? ' checked' : '', '> ', $name, '</label></li>';

		echo '
				</ul>';
	}

	echo '
			</fieldset>

			<fieldset class="hfpro_fs">
				<legend>', $txt['hfpro_fs_schedule'], '</legend>
				<p class="smalltext">', $txt['hfpro_schedule_desc'], '</p>
				<dl class="settings">
					<dt><label for="hfpro_start">', $txt['hfpro_start'], '</label></dt>
					<dd><input type="datetime-local" name="start_time" id="hfpro_start" value="', $b['start_input'], '"></dd>
					<dt><label for="hfpro_end">', $txt['hfpro_end'], '</label></dt>
					<dd><input type="datetime-local" name="end_time" id="hfpro_end" value="', $b['end_input'], '"></dd>
				</dl>
			</fieldset>

			<div class="flow_auto hfpro_buttons">
				<input type="submit" name="save" value="', $txt['save'], '" class="button">
				<input type="submit" name="preview" value="', $txt['hfpro_preview'], '" class="button" formnovalidate>
				<a class="button" href="', $scripturl, '?action=admin;area=hfpro">', $txt['hfpro_cancel'], '</a>
			</div>
		</div>
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
	</form>
	<script>
		var hfpro_pos_help = ', json_encode(array_combine(hfpro_positions(), array_map(function ($p) use ($txt) { return $txt['hfpro_pos_' . $p . '_desc']; }, hfpro_positions()))), ';
	</script>';
}

function hfpro_template_board_options($selected)
{
	global $context;

	foreach ($context['hfpro_boards'] as $cat)
	{
		echo '
							<optgroup label="', $cat['name'], '">';

		foreach ($cat['boards'] as $id => $board)
			echo '
								<option value="', $id, '"', isset($selected[$id]) ? ' selected' : '', '>', str_repeat('&nbsp;&nbsp;', $board['level']), $board['name'], '</option>';

		echo '
							</optgroup>';
	}
}

function template_hfpro_transfer()
{
	global $context, $txt, $scripturl;

	if (!empty($context['hfpro_errors']))
		echo '
	<div class="errorbox">', implode('<br>', $context['hfpro_errors']), '</div>';

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['hfpro_export'], '</h3>
	</div>
	<div class="windowbg">
		<p>', $txt['hfpro_export_desc'], '</p>
		<a class="button" href="', $scripturl, '?action=admin;area=hfpro;sa=transfer;export;', $context['session_var'], '=', $context['session_id'], '">', $txt['hfpro_export_button'], '</a>
	</div>

	<form action="', $scripturl, '?action=admin;area=hfpro;sa=transfer" method="post" enctype="multipart/form-data" accept-charset="', $context['character_set'], '">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['hfpro_import'], '</h3>
		</div>
		<div class="windowbg">
			<p>', $txt['hfpro_import_desc'], '</p>
			<dl class="settings">
				<dt><label for="hfpro_ifile">', $txt['hfpro_import_file'], '</label></dt>
				<dd><input type="file" name="import_file" id="hfpro_ifile" accept=".json,application/json"></dd>
				<dt><label for="hfpro_ijson">', $txt['hfpro_import_paste'], '</label></dt>
				<dd><textarea name="import_json" id="hfpro_ijson" rows="6" class="hfpro_code"></textarea></dd>
				<dt><label for="hfpro_idis">', $txt['hfpro_import_disabled'], '</label></dt>
				<dd><input type="checkbox" name="import_disabled" id="hfpro_idis" value="1" checked></dd>
				<dt><label for="hfpro_ikeep">', $txt['hfpro_import_keep'], '</label><br><span class="smalltext">', $txt['hfpro_import_keep_desc'], '</span></dt>
				<dd><input type="checkbox" name="import_keep_targets" id="hfpro_ikeep" value="1" checked></dd>
			</dl>
			<input type="submit" name="import" value="', $txt['hfpro_import_button'], '" class="button">
		</div>
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
	</form>';
}

/**
 * The Style fieldset: design, colours, spacing, text, width, effects and custom CSS, with a live preview.
 */
function template_hfpro_style_panel()
{
	global $context, $txt;

	$b = $context['hfpro_block'];
	$s = $context['hfpro_style'];
	$box = hfpro_box_styles();
	$theme_boxes = array('none', 'plain', 'windowbg', 'info', 'notice', 'error');

	echo '
			<fieldset class="hfpro_fs" id="hfpro_style_fs" data-hfpro-visual>
				<legend>', $txt['hfpro_fs_style'], '</legend>
				<div class="hfpro_presets">
					<span class="hfpro_presets_label">', $txt['hfpro_presets'], '</span>';

	foreach (array('announce', 'note', 'promo', 'warning', 'success', 'event', 'bottom_bar', 'corner', 'glass', 'reset') as $p)
		echo '
					<button type="button" class="hfpro_preset hfpro_preset_', $p, '" data-hfpro-preset="', $p, '">', $txt['hfpro_preset_' . $p], '</button>';

	echo '
				</div>
				<div class="hfpro_style_grid">
					<div class="hfpro_style_controls">
						<details open>
							<summary>', $txt['hfpro_sec_design'], '</summary>
							<div class="hfpro_fields">
								<label>', $txt['hfpro_box_style'], '
									<select name="box_style" id="hfpro_box" data-hfpro-field="box_style">
										<optgroup label="', $txt['hfpro_box_group_pro'], '">';

	foreach ($box as $key => $class)
		if (!in_array($key, $theme_boxes, true))
			echo '
											<option value="', $key, '"', $b['box_style'] === $key ? ' selected' : '', '>', $txt['hfpro_box_' . $key], '</option>';

	echo '
										</optgroup>
										<optgroup label="', $txt['hfpro_box_group_theme'], '">';

	foreach ($theme_boxes as $key)
		echo '
											<option value="', $key, '"', $b['box_style'] === $key ? ' selected' : '', '>', $txt['hfpro_box_' . $key], '</option>';

	echo '
										</optgroup>
									</select>
								</label>';

	hfpro_tpl_style_select('icon', $s);

	echo '
								<label>', $txt['hfpro_s_icon_text'], '
									<input type="text" name="style[icon_text]" value="', htmlspecialchars($s['icon_text'], ENT_QUOTES, 'UTF-8'), '" maxlength="8" size="6" data-hfpro-field="icon_text" placeholder="&#9733;">
								</label>';

	hfpro_tpl_style_select('mode', $s);
	hfpro_tpl_style_select('anim', $s);

	echo '
								<label class="hfpro_check"><input type="checkbox" name="style[show_title]" value="1"', $s['show_title'] ? ' checked' : '', ' data-hfpro-field="show_title"> ', $txt['hfpro_s_show_title'], '</label>
							</div>
						</details>

						<details open>
							<summary>', $txt['hfpro_sec_colours'], '</summary>
							<p class="smalltext">', $txt['hfpro_colours_desc'], '</p>
							<div class="hfpro_fields">';

	foreach (array('bg', 'bg2', 'fg', 'accent', 'link') as $c)
		echo '
								<label>', $txt['hfpro_s_' . $c], '
									<span class="hfpro_colour">
										<input type="color" value="', $s[$c] !== '' ? substr($s[$c], 0, 7) : '#3471ac', '" data-hfpro-picker="', $c, '" aria-label="', $txt['hfpro_s_' . $c], '">
										<input type="text" name="style[', $c, ']" value="', $s[$c], '" size="9" maxlength="9" placeholder="', $txt['hfpro_theme_default'], '" data-hfpro-field="', $c, '">
										<button type="button" class="hfpro_clear" data-hfpro-clear="', $c, '" title="', $txt['hfpro_use_theme'], '">&times;</button>
									</span>
								</label>';

	hfpro_tpl_style_select('grad_dir', $s);

	echo '
								<label class="hfpro_wide">', $txt['hfpro_s_bg_image'], '
									<input type="url" name="style[bg_image]" value="', htmlspecialchars($s['bg_image'], ENT_QUOTES, 'UTF-8'), '" placeholder="https://" data-hfpro-field="bg_image">
								</label>';

	hfpro_tpl_style_select('bg_size', $s);
	hfpro_tpl_style_select('bg_pos', $s);
	hfpro_tpl_style_select('overlay', $s);

	echo '
							</div>
						</details>

						<details>
							<summary>', $txt['hfpro_sec_box'], '</summary>
							<div class="hfpro_fields">
								<label>', $txt['hfpro_s_border_w'], '
									<input type="number" name="style[border_w]" value="', $s['border_w'], '" min="0" max="12" data-hfpro-field="border_w"> px
								</label>';

	hfpro_tpl_style_select('border_style', $s);

	echo '
								<label>', $txt['hfpro_s_radius'], '
									<input type="range" name="style[radius]" value="', $s['radius'], '" min="0" max="40" data-hfpro-field="radius">
									<output data-hfpro-out="radius">', $s['radius'], 'px</output>
								</label>';

	hfpro_tpl_style_select('padding', $s);
	hfpro_tpl_style_select('margin', $s);
	hfpro_tpl_style_select('shadow', $s);

	echo '
							</div>
						</details>

						<details>
							<summary>', $txt['hfpro_sec_text'], '</summary>
							<div class="hfpro_fields">';

	hfpro_tpl_style_select('align', $s);
	hfpro_tpl_style_select('size', $s);
	hfpro_tpl_style_select('font', $s);

	echo '
								<label class="hfpro_check"><input type="checkbox" name="style[bold]" value="1"', $s['bold'] ? ' checked' : '', ' data-hfpro-field="bold"> ', $txt['hfpro_s_bold'], '</label>
							</div>
						</details>

						<details>
							<summary>', $txt['hfpro_sec_width'], '</summary>
							<div class="hfpro_fields">';

	hfpro_tpl_style_select('width', $s);

	echo '
								<label>', $txt['hfpro_s_width_px'], '
									<input type="number" name="style[width_px]" value="', $s['width_px'], '" min="200" max="2400" step="10" data-hfpro-field="width_px"> px
								</label>';

	hfpro_tpl_style_select('place', $s);

	echo '
							</div>
						</details>

						<details', trim($s['custom_css']) !== '' ? ' open' : '', '>
							<summary>', $txt['hfpro_sec_css'], '</summary>
							<p class="smalltext">', $txt['hfpro_custom_css_desc'], '</p>
							<textarea name="style[custom_css]" rows="6" class="hfpro_code" spellcheck="false" data-hfpro-field="custom_css" placeholder="&amp; a { text-decoration: underline; }">', htmlspecialchars($s['custom_css'], ENT_QUOTES, 'UTF-8'), '</textarea>
						</details>
					</div>

					<div class="hfpro_live_wrap">
						<div class="hfpro_live_head">
							<strong>', $txt['hfpro_live_preview'], '</strong>
							<span class="hfpro_live_bg">
								<button type="button" data-hfpro-stage="theme" class="active">', $txt['hfpro_stage_theme'], '</button>
								<button type="button" data-hfpro-stage="light">', $txt['hfpro_stage_light'], '</button>
								<button type="button" data-hfpro-stage="dark">', $txt['hfpro_stage_dark'], '</button>
							</span>
						</div>
						<div class="hfpro_live_stage" id="hfpro_live_stage">
							<div id="hfpro_live_block" class="hfpro_block"><div class="hfpro_inner"></div></div>
						</div>
						<p class="smalltext hfpro_live_note">', $txt['hfpro_live_note'], '</p>
					</div>
				</div>
			</fieldset>';

	// Data the live preview needs to mirror the server-side rendering exactly.
	$icons = array();
	foreach ($context['hfpro_style_options']['icon'] as $i)
		$icons[$i] = hfpro_icon_svg($i);

	echo '
			<script>
				var hfpro_box_map = ', json_encode($box), ';
				var hfpro_icons = ', json_encode($icons), ';
				var hfpro_dismiss_label = ', JavaScriptEscape($txt['hfpro_dismiss']), ';
				var hfpro_bbc_note = ', JavaScriptEscape($txt['hfpro_live_bbc']), ';
			</script>';
}

function hfpro_tpl_style_select($key, $s)
{
	global $context, $txt;

	echo '
								<label>', $txt['hfpro_s_' . $key], '
									<select name="style[', $key, ']" data-hfpro-field="', $key, '">';

	foreach ($context['hfpro_style_options'][$key] as $v)
		echo '
										<option value="', $v, '"', $s[$key] === $v ? ' selected' : '', '>', $txt['hfpro_s_' . $key . '_' . $v], '</option>';

	echo '
									</select>
								</label>';
}
