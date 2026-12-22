<?php
/**
 * Achievements and Badges - admin templates.
 *
 * @package Achievements and Badges
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

function bsa_ae($text)
{
	return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8', false);
}

/**
 * Badges list.
 */
function template_bsa_admin_badges()
{
	global $context, $txt, $scripturl;

	$url = $context['bsa_admin_url'] . ';sa=badges';
	$sess = $context['session_var'] . '=' . $context['session_id'];

	if ($context['bsa_msg'] !== '')
		echo '
	<div class="infobox">', $context['bsa_msg'], '</div>';

	if ($context['bsa_recheck'] !== '')
		echo '
	<div class="noticebox">', $txt['bsa_recheck_prompt'], '
		<a class="button floatright" href="', $context['bsa_admin_url'], ';sa=tools;do=recheck;trigger=', urlencode($context['bsa_recheck']), ';', $sess, '">', $txt['bsa_recheck_now'], '</a>
		<br class="clear">
	</div>';

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsa_admin_badges'], '</h3>
	</div>
	<div class="windowbg bsa_admin_toolbar">
		<form action="', $scripturl, '" method="get" class="floatleft">
			<input type="hidden" name="action" value="admin">
			<input type="hidden" name="area" value="bsa">
			<input type="hidden" name="sa" value="badges">
			<select name="cat" onchange="this.form.submit();">
				<option value="">', $txt['bsa_all_categories'], '</option>';
	foreach ($context['bsa_categories'] as $id => $name)
		echo '
				<option value="', $id, '"', $context['bsa_filter'] === $id ? ' selected' : '', '>', bsa_ae($name), '</option>';
	echo '
			</select>
		</form>
		<a class="button floatright" href="', $url, ';new">', $txt['bsa_new_badge'], '</a>
		<br class="clear">
	</div>
	<table class="table_grid bsa_admin_table">
		<thead>
			<tr class="title_bar">
				<th scope="col" class="bsa_col_icon"></th>
				<th scope="col">', $txt['bsa_col_badge'], '</th>
				<th scope="col">', $txt['bsa_col_category'], '</th>
				<th scope="col">', $txt['bsa_col_trigger'], '</th>
				<th scope="col">', $txt['bsa_col_tiers'], '</th>
				<th scope="col" class="centercol">', $txt['bsa_col_holders'], '</th>
				<th scope="col" class="centercol">', $txt['bsa_col_status'], '</th>
				<th scope="col" class="centercol">', $txt['bsa_col_actions'], '</th>
			</tr>
		</thead>
		<tbody>';

	if (empty($context['bsa_badges']))
		echo '
			<tr class="windowbg"><td colspan="8" class="centertext">', $txt['bsa_no_badges_admin'], '</td></tr>';

	foreach ($context['bsa_badges'] as $b)
	{
		$status = $b['status'] === 1 ? 'active' : ($b['status'] === 2 ? 'retired' : 'disabled');
		echo '
			<tr class="windowbg', $b['status'] !== 1 ? ' bsa_row_off' : '', '">
				<td><img src="', bsa_ae($b['icon']), '" width="28" height="28" alt=""></td>
				<td><a href="', $url, ';edit=', $b['id'], '"><strong>', bsa_ae($b['label']), '</strong></a>', $b['visibility'] !== 'public' ? ' <span class="bsa_tag">' . $txt['bsa_vis_' . $b['visibility']] . '</span>' : '', '</td>
				<td>', isset($context['bsa_categories'][$b['category']]) ? bsa_ae($context['bsa_categories'][$b['category']]) : $txt['bsa_cat_other'], '</td>
				<td>', bsa_ae($b['trigger']), $b['trigger_missing'] ? ' <span class="bsa_tag bsa_tag_warn">' . $txt['bsa_trigger_missing'] . '</span>' : '', '</td>
				<td>', implode(' / ', $b['tiers']), '</td>
				<td class="centercol">', $b['holders'], '</td>
				<td class="centercol"><span class="bsa_tag bsa_status_', $status, '">', $txt['bsa_status_' . $status], '</span></td>
				<td class="centercol bsa_actions">
					<a href="', $url, ';up=', $b['id'], ';', $sess, '" title="', $txt['bsa_move_up'], '">&#9650;</a>
					<a href="', $url, ';down=', $b['id'], ';', $sess, '" title="', $txt['bsa_move_down'], '">&#9660;</a>
					<a href="', $url, ';edit=', $b['id'], '">', $txt['modify'], '</a>
					<a href="', $url, ';duplicate=', $b['id'], ';', $sess, '">', $txt['bsa_duplicate'], '</a>
					<a href="', $url, ';toggle=', $b['id'], ';', $sess, '">', $b['status'] === 1 ? $txt['bsa_disable'] : $txt['bsa_enable'], '</a>
					<a href="', $url, ';delete=', $b['id'], ';', $sess, '" onclick="return confirm(', bsa_ae(json_encode($txt['bsa_delete_confirm'])), ');" class="bsa_danger">', $txt['delete'], '</a>
				</td>
			</tr>';
	}

	echo '
		</tbody>
	</table>';
}

/**
 * Create / edit a badge, with the icon builder.
 */
function template_bsa_admin_badge_edit()
{
	global $context, $txt;

	$e = $context['bsa_edit'];
	$b = $e['badge'];
	$is_manual = $b['condition_type'] === 'manual';
	$tier_count = $is_manual ? 1 : max(1, count($b['tiers']));
	$tier_names = array(1 => $txt['bsa_tier_1'], 2 => $txt['bsa_tier_2'], 3 => $txt['bsa_tier_3']);
	$default_palettes = array(1 => 'bronze', 2 => 'silver', 3 => 'gold');

	echo '
	<form action="', $context['bsa_admin_url'], ';sa=badges;edit=', (int) $b['id_badge'], '" method="post" accept-charset="UTF-8" enctype="multipart/form-data" id="bsa_badge_form">
		<div class="cat_bar">
			<h3 class="catbg">', $e['is_new'] ? $txt['bsa_new_badge'] : $txt['bsa_edit_badge'] . ': ' . bsa_ae($b['label']), '</h3>
		</div>';

	if (!empty($e['errors']))
		echo '
		<div class="errorbox"><ul><li>', implode('</li><li>', $e['errors']), '</li></ul></div>';

	echo '
		<div class="windowbg">
			<dl class="settings">
				<dt><label for="bsa_name"><strong>', $txt['bsa_f_name'], '</strong></label></dt>
				<dd><input type="text" name="name" id="bsa_name" value="', bsa_ae($b['label']), '" size="40" maxlength="100" required></dd>
				<dt><label for="bsa_desc"><strong>', $txt['bsa_f_description'], '</strong></label><br><span class="smalltext">', $txt['bsa_f_description_sub'], '</span></dt>
				<dd><input type="text" name="description" id="bsa_desc" value="', bsa_ae($b['description_text']), '" size="60" maxlength="255"></dd>
				<dt><label for="bsa_cat"><strong>', $txt['bsa_col_category'], '</strong></label></dt>
				<dd>
					<select name="id_category" id="bsa_cat">
						<option value="0">', $txt['bsa_cat_other'], '</option>';
	foreach ($e['categories'] as $id => $name)
		echo '
						<option value="', $id, '"', (int) $b['id_category'] === $id ? ' selected' : '', '>', bsa_ae($name), '</option>';
	echo '
					</select>
				</dd>
				<dt><strong>', $txt['bsa_f_how'], '</strong></dt>
				<dd>
					<label><input type="radio" name="condition" value="auto"', !$is_manual ? ' checked' : '', ' onchange="bsaCondition();"> ', $txt['bsa_f_auto'], '</label><br>
					<label><input type="radio" name="condition" value="manual"', $is_manual ? ' checked' : '', ' onchange="bsaCondition();"> ', $txt['bsa_f_manual'], '</label>
				</dd>
				<dt class="bsa_auto_only"><label for="bsa_trigger"><strong>', $txt['bsa_col_trigger'], '</strong></label><br><span class="smalltext">', $txt['bsa_f_trigger_sub'], '</span></dt>
				<dd class="bsa_auto_only">
					<select name="trigger_key" id="bsa_trigger">';
	foreach ($e['triggers'] as $group => $list)
	{
		echo '
						<optgroup label="', bsa_ae($group), '">';
		foreach ($list as $key => $label)
			echo '
							<option value="', bsa_ae($key), '"', $b['trigger_key'] === $key ? ' selected' : '', '>', bsa_ae($label), '</option>';
		echo '
						</optgroup>';
	}
	echo '
					</select>
				</dd>
				<dt><label for="bsa_vis"><strong>', $txt['bsa_f_visibility'], '</strong></label></dt>
				<dd>
					<select name="visibility" id="bsa_vis">';
	foreach (array('public', 'secret', 'staff') as $v)
		echo '
						<option value="', $v, '"', $b['visibility'] === $v ? ' selected' : '', '>', $txt['bsa_vis_' . $v . '_long'], '</option>';
	echo '
					</select>
				</dd>
				<dt><label for="bsa_status"><strong>', $txt['bsa_col_status'], '</strong></label></dt>
				<dd>
					<select name="status" id="bsa_status">
						<option value="1"', (int) $b['status'] === 1 ? ' selected' : '', '>', $txt['bsa_status_active'], '</option>
						<option value="2"', (int) $b['status'] === 2 ? ' selected' : '', '>', $txt['bsa_status_retired_long'], '</option>
						<option value="0"', (int) $b['status'] === 0 ? ' selected' : '', '>', $txt['bsa_status_disabled'], '</option>
					</select>
				</dd>
				<dt class="bsa_auto_only"><label for="bsa_revocable"><strong>', $txt['bsa_f_revocable'], '</strong></label><br><span class="smalltext">', $txt['bsa_f_revocable_sub'], '</span></dt>
				<dd class="bsa_auto_only"><input type="checkbox" name="revocable" id="bsa_revocable" value="1"', !empty($b['revocable']) ? ' checked' : '', '></dd>
				<dt><strong>', $txt['bsa_f_window'], '</strong><br><span class="smalltext">', $txt['bsa_f_window_sub'], '</span></dt>
				<dd>
					<input type="date" name="starts_at" value="', !empty($b['starts_at']) ? date('Y-m-d', (int) $b['starts_at']) : '', '"> &ndash;
					<input type="date" name="ends_at" value="', !empty($b['ends_at']) ? date('Y-m-d', (int) $b['ends_at']) : '', '">
				</dd>
				<dt><strong>', $txt['bsa_f_groups'], '</strong><br><span class="smalltext">', $txt['bsa_f_groups_sub'], '</span></dt>
				<dd class="bsa_group_list">';
	foreach ($e['groups'] as $id => $name)
		echo '
					<label><input type="checkbox" name="groups[]" value="', $id, '"', in_array($id, $b['groups']) ? ' checked' : '', '> ', bsa_ae($name), '</label>';
	echo '
				</dd>
			</dl>
		</div>

		<div class="cat_bar">
			<h3 class="catbg">', $txt['bsa_f_tiers'], '</h3>
		</div>
		<div class="windowbg">
			<p class="bsa_auto_only">
				<label>', $txt['bsa_f_tier_count'], '
					<select name="tier_count" id="bsa_tier_count" onchange="bsaTiers();">
						<option value="1"', $tier_count === 1 ? ' selected' : '', '>', $txt['bsa_f_tier_single'], '</option>
						<option value="2"', $tier_count === 2 ? ' selected' : '', '>', $txt['bsa_f_tier_two'], '</option>
						<option value="3"', $tier_count === 3 ? ' selected' : '', '>', $txt['bsa_f_tier_three'], '</option>
					</select>
				</label>
			</p>
			<div class="bsa_tier_grid">';

	for ($lvl = 1; $lvl <= 3; $lvl++)
	{
		$t = isset($b['tiers'][$lvl]) ? $b['tiers'][$lvl] : array('threshold' => $lvl === 1 ? 10 : ($lvl === 2 ? 100 : 1000), 'points' => $lvl * 10, 'icon' => '');
		$has_icon = $t['icon'] !== '';
		$current = $has_icon ? call_user_func($e['icon_url'], $t['icon']) : '';

		echo '
				<fieldset class="bsa_tier_box" data-level="', $lvl, '">
					<legend class="bsa_tier_name" data-single="', bsa_ae($txt['bsa_f_the_badge']), '" data-tier="', bsa_ae($tier_names[$lvl]), '">', $tier_names[$lvl], '</legend>
					<div class="bsa_tier_preview">
						<img id="bsa_prev_', $lvl, '" src="', bsa_ae($current), '" width="64" height="64" alt=""', $has_icon ? '' : ' hidden', '>
						<span id="bsa_svg_', $lvl, '" class="bsa_svg_preview"></span>
					</div>
					<label class="bsa_auto_only">', $txt['bsa_f_threshold'], ' <input type="number" min="1" name="threshold[', $lvl, ']" value="', (int) $t['threshold'], '" class="bsa_num"></label>
					<label>', $txt['bsa_f_points'], ' <input type="number" min="0" name="points[', $lvl, ']" value="', (int) $t['points'], '" class="bsa_num"></label>
					<label>', $txt['bsa_f_icon'], '
						<select name="icon_mode[', $lvl, ']" class="bsa_icon_mode" data-level="', $lvl, '">
							', $has_icon ? '<option value="keep" selected>' . $txt['bsa_icon_keep'] . '</option>' : '', '
							<option value="build"', $has_icon ? '' : ' selected', '>', $txt['bsa_icon_build'], '</option>
							<option value="upload">', $txt['bsa_icon_upload'], '</option>
							<option value="url">', $txt['bsa_icon_url'], '</option>
						</select>
					</label>
					<div class="bsa_icon_opt bsa_icon_build" data-level="', $lvl, '">
						<select name="glyph[', $lvl, ']" class="bsa_glyph" data-level="', $lvl, '">';
		foreach ($e['glyph_data'] as $g => $svg)
			echo '
							<option value="', $g, '"', $g === 'award' ? ' selected' : '', '>', $g, '</option>';
		echo '
						</select>
						<select name="palette[', $lvl, ']" class="bsa_palette" data-level="', $lvl, '" data-default="', $default_palettes[$lvl], '">';
		foreach ($e['palettes'] as $p => $colours)
			echo '
							<option value="', $p, '"', $p === $default_palettes[$lvl] ? ' selected' : '', '>', $txt['bsa_palette_' . $p], '</option>';
		echo '
						</select>
					</div>
					<div class="bsa_icon_opt bsa_icon_upload" data-level="', $lvl, '"><input type="file" name="icon_upload_', $lvl, '" accept="image/png,image/gif,image/jpeg,image/webp"><br><span class="smalltext">', $txt['bsa_icon_upload_sub'], '</span></div>
					<div class="bsa_icon_opt bsa_icon_url" data-level="', $lvl, '"><input type="url" name="icon_url[', $lvl, ']" value="', preg_match('~^https?://~', $t['icon']) ? bsa_ae($t['icon']) : '', '" placeholder="https://" size="30"></div>
				</fieldset>';
	}

	echo '
			</div>
			<p class="smalltext">', $txt['bsa_f_tiers_sub'], '</p>
		</div>
		<div class="windowbg righttext">
			<a href="', $context['bsa_admin_url'], ';sa=badges" class="button">', $txt['bsa_cancel'], '</a>
			<input type="submit" name="save_badge" value="', $txt['save'], '" class="button">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="hidden" name="', $context['admin-bsa-badge_token_var'], '" value="', $context['admin-bsa-badge_token'], '">
		</div>
	</form>
	<script>
		var bsaGlyphs = ', json_encode($e['glyph_data']), ';
		var bsaPalettes = ', json_encode($e['palettes']), ';
		var bsaShield = "M32 3 L56 11 V30 C56 45.5 45.5 55.5 32 61 C18.5 55.5 8 45.5 8 30 V11 Z";
		var bsaInner = "M32 8.5 L51 14.8 V30 C51 42.6 42.6 50.6 32 55.4 C21.4 50.6 13 42.6 13 30 V14.8 Z";
		function bsaQ(sel) { return Array.prototype.slice.call(document.querySelectorAll(sel)); }
		function bsaSvg(glyph, pal, id) {
			var p = bsaPalettes[pal] || bsaPalettes.blue, g = bsaGlyphs[glyph] || "";
			return \'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64"><defs><linearGradient id="bsap\' + id + \'" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="\' + p[0] + \'"/><stop offset="1" stop-color="\' + p[1] + \'"/></linearGradient></defs><path d="\' + bsaShield + \'" fill="url(#bsap\' + id + \')" stroke="\' + p[2] + \'" stroke-width="2.5" stroke-linejoin="round"/><path d="\' + bsaInner + \'" fill="none" stroke="#fff" stroke-opacity=".35" stroke-width="1.2"/><g transform="translate(19 16) scale(1.08)" fill="none" stroke="\' + p[3] + \'" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">\' + g + \'</g></svg>\';
		}
		function bsaPreview(lvl) {
			var mode = document.querySelector(\'.bsa_icon_mode[data-level="\' + lvl + \'"]\').value;
			bsaQ(\'.bsa_icon_opt[data-level="\' + lvl + \'"]\').forEach(function (el) { el.hidden = !el.classList.contains("bsa_icon_" + mode); });
			var img = document.getElementById("bsa_prev_" + lvl), box = document.getElementById("bsa_svg_" + lvl);
			if (mode === "build") {
				img.hidden = true;
				box.innerHTML = bsaSvg(document.querySelector(\'.bsa_glyph[data-level="\' + lvl + \'"]\').value, document.querySelector(\'.bsa_palette[data-level="\' + lvl + \'"]\').value, lvl);
			} else {
				box.innerHTML = "";
				img.hidden = mode !== "keep" || !img.getAttribute("src");
			}
		}
		function bsaManual() { var r = document.querySelector(\'input[name="condition"]:checked\'); return r && r.value === "manual"; }
		function bsaTiers() {
			var n = bsaManual() ? 1 : parseInt(document.getElementById("bsa_tier_count").value, 10);
			bsaQ(".bsa_tier_box").forEach(function (box) {
				var lvl = parseInt(box.getAttribute("data-level"), 10), legend = box.querySelector(".bsa_tier_name");
				box.hidden = lvl > n;
				bsaQ(\'.bsa_tier_box[data-level="\' + lvl + \'"] input, .bsa_tier_box[data-level="\' + lvl + \'"] select\').forEach(function (el) { el.disabled = lvl > n; });
				legend.textContent = n === 1 ? legend.getAttribute("data-single") : legend.getAttribute("data-tier");
				var pal = box.querySelector(".bsa_palette");
				if (n === 1 && lvl === 1 && pal.getAttribute("data-touched") !== "1") { pal.value = "blue"; bsaPreview(1); }
				if (n > 1 && lvl === 1 && pal.getAttribute("data-touched") !== "1") { pal.value = "bronze"; bsaPreview(1); }
			});
		}
		function bsaCondition() {
			var manual = bsaManual();
			bsaQ(".bsa_auto_only").forEach(function (el) { el.hidden = manual; });
			bsaTiers();
		}
		bsaQ(".bsa_icon_mode, .bsa_glyph, .bsa_palette").forEach(function (el) {
			el.addEventListener("change", function () {
				if (el.classList.contains("bsa_palette")) el.setAttribute("data-touched", "1");
				// Picking a glyph for one tier applies it to the others still on the builder.
				if (el.classList.contains("bsa_glyph"))
					bsaQ(".bsa_glyph").forEach(function (other) {
						var l = other.getAttribute("data-level");
						if (other !== el && document.querySelector(\'.bsa_icon_mode[data-level="\' + l + \'"]\').value === "build" && other.getAttribute("data-touched") !== "1") { other.value = el.value; bsaPreview(l); }
					});
				if (el.classList.contains("bsa_glyph")) el.setAttribute("data-touched", "1");
				bsaPreview(el.getAttribute("data-level"));
			});
		});
		[1, 2, 3].forEach(bsaPreview);
		bsaCondition();
	</script>';
}

/**
 * Categories.
 */
function template_bsa_admin_categories()
{
	global $context, $txt;

	if ($context['bsa_saved'])
		echo '
	<div class="infobox">', $txt['settings_saved'], '</div>';

	echo '
	<form action="', $context['bsa_admin_url'], ';sa=categories" method="post" accept-charset="UTF-8">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bsa_admin_categories'], '</h3>
		</div>
		<table class="table_grid">
			<thead>
				<tr class="title_bar">
					<th scope="col">', $txt['bsa_f_name'], '</th>
					<th scope="col" class="centercol">', $txt['bsa_f_order'], '</th>
					<th scope="col" class="centercol">', $txt['bsa_admin_badges'], '</th>
					<th scope="col" class="centercol">', $txt['delete'], '</th>
				</tr>
			</thead>
			<tbody>';
	foreach ($context['bsa_cats'] as $c)
		echo '
				<tr class="windowbg">
					<td><input type="text" name="cat_name[', (int) $c['id_category'], ']" value="', bsa_ae($c['name']), '" size="30" maxlength="100"></td>
					<td class="centercol"><input type="number" name="cat_order[', (int) $c['id_category'], ']" value="', (int) $c['sort_order'], '" class="bsa_num"></td>
					<td class="centercol">', (int) $c['badges'], '</td>
					<td class="centercol"><input type="checkbox" name="cat_delete[', (int) $c['id_category'], ']" value="1"></td>
				</tr>';
	echo '
				<tr class="windowbg">
					<td><input type="text" name="new_category" value="" size="30" maxlength="100" placeholder="', $txt['bsa_new_category'], '"></td>
					<td class="centercol"><input type="number" name="new_order" value="100" class="bsa_num"></td>
					<td colspan="2"></td>
				</tr>
			</tbody>
		</table>
		<div class="windowbg righttext">
			<span class="smalltext floatleft">', $txt['bsa_cat_delete_note'], '</span>
			<input type="submit" name="save_categories" value="', $txt['save'], '" class="button">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		</div>
	</form>';
}

/**
 * Award & revoke, and the audit log.
 */
function template_bsa_admin_awards()
{
	global $context, $txt;

	$a = $context['bsa_awards'];

	if ($context['bsa_result'] !== '')
		echo '
	<div class="infobox">', $context['bsa_result'], '</div>';

	echo '
	<form action="', $context['bsa_admin_url'], ';sa=awards" method="post" accept-charset="UTF-8">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['bsa_admin_awards'], '</h3>
		</div>
		<div class="windowbg">
			<dl class="settings">
				<dt><label for="bsa_members"><strong>', $txt['bsa_f_members'], '</strong></label><br><span class="smalltext">', $txt['bsa_f_members_sub'], '</span></dt>
				<dd><input type="text" name="members" id="bsa_members" value="', bsa_ae($a['prefill']), '" size="50"></dd>
				<dt><label for="bsa_group"><strong>', $txt['bsa_f_group'], '</strong></label><br><span class="smalltext">', $txt['bsa_f_group_sub'], '</span></dt>
				<dd>
					<select name="id_group" id="bsa_group">
						<option value="">-</option>';
	foreach ($a['groups'] as $id => $name)
		echo '
						<option value="', $id, '">', bsa_ae($name), '</option>';
	echo '
					</select>
				</dd>
				<dt><label for="bsa_badge"><strong>', $txt['bsa_col_badge'], '</strong></label></dt>
				<dd>
					<select name="id_badge" id="bsa_badge" required>';
	$open = null;
	foreach ($a['badges'] as $id => $b)
	{
		if ($open !== $b['manual'])
		{
			if ($open !== null)
				echo '
						</optgroup>';
			echo '
						<optgroup label="', $b['manual'] ? $txt['bsa_manual_badges'] : $txt['bsa_auto_badges'], '">';
			$open = $b['manual'];
		}
		echo '
							<option value="', $id, '" data-tiers="', $b['tiers'], '"', $a['prefill_badge'] === $id ? ' selected' : '', '>', bsa_ae($b['label']), '</option>';
	}
	if ($open !== null)
		echo '
						</optgroup>';
	echo '
					</select>
				</dd>
				<dt><label for="bsa_level"><strong>', $txt['bsa_f_level'], '</strong></label></dt>
				<dd>
					<select name="level" id="bsa_level">
						<option value="1">', $txt['bsa_tier_1'], ' / ', $txt['bsa_f_single'], '</option>
						<option value="2">', $txt['bsa_tier_2'], '</option>
						<option value="3">', $txt['bsa_tier_3'], '</option>
					</select>
				</dd>
				<dt><label for="bsa_reason"><strong>', $txt['bsa_f_reason'], '</strong></label></dt>
				<dd><input type="text" name="reason" id="bsa_reason" value="" size="50" maxlength="255"></dd>
			</dl>
			<div class="righttext">
				<input type="submit" name="do_revoke" value="', $txt['bsa_revoke'], '" class="button" onclick="return confirm(', bsa_ae(json_encode($txt['bsa_revoke_confirm'])), ');">
				<input type="submit" name="do_award" value="', $txt['bsa_award'], '" class="button">
			</div>
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="hidden" name="', $context['admin-bsa-award_token_var'], '" value="', $context['admin-bsa-award_token'], '">
		</div>
	</form>
	<script>
		(function () {
			var badge = document.getElementById("bsa_badge"), level = document.getElementById("bsa_level");
			function sync() {
				var n = parseInt(badge.options[badge.selectedIndex].getAttribute("data-tiers"), 10) || 1;
				Array.prototype.forEach.call(level.options, function (o) { o.disabled = parseInt(o.value, 10) > n; });
				if (parseInt(level.value, 10) > n) level.value = "1";
			}
			badge.addEventListener("change", sync);
			sync();
		})();
	</script>

	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsa_log_title'], '</h3>
	</div>
	<table class="table_grid">
		<thead>
			<tr class="title_bar">
				<th scope="col">', $txt['bsa_log_time'], '</th>
				<th scope="col">', $txt['bsa_log_member'], '</th>
				<th scope="col">', $txt['bsa_col_badge'], '</th>
				<th scope="col">', $txt['bsa_log_action'], '</th>
				<th scope="col">', $txt['bsa_log_by'], '</th>
				<th scope="col">', $txt['bsa_f_reason'], '</th>
			</tr>
		</thead>
		<tbody>';
	if (empty($a['log']))
		echo '
			<tr class="windowbg"><td colspan="6" class="centertext">', $txt['bsa_log_empty'], '</td></tr>';
	foreach ($a['log'] as $row)
		echo '
			<tr class="windowbg">
				<td class="smalltext">', $row['time'], '</td>
				<td>', $row['member'], '</td>
				<td>', bsa_ae($row['badge']), '</td>
				<td><span class="bsa_tag bsa_log_', bsa_ae($row['action_key']), '">', $row['action'], '</span></td>
				<td>', bsa_ae($row['by']), '</td>
				<td class="smalltext">', bsa_ae($row['reason']), '</td>
			</tr>';
	echo '
		</tbody>
	</table>
	<div class="pagesection">
		<div class="pagelinks">', $a['page_index'], '</div>
	</div>';
}

/**
 * Tools.
 */
function template_bsa_admin_tools()
{
	global $context, $txt;

	$t = $context['bsa_tools'];
	$url = $context['bsa_admin_url'] . ';sa=tools';
	$sess = '<input type="hidden" name="' . $context['session_var'] . '" value="' . $context['session_id'] . '">';

	if ($context['bsa_tool_msg'] !== '')
		echo '
	<div class="infobox">', $context['bsa_tool_msg'], '</div>';

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsa_admin_tools'], '</h3>
	</div>
	<div class="bsa_tool_grid">
		<div class="windowbg">
			<h4>', $txt['bsa_tool_retro'], '</h4>
			<p>', $txt['bsa_tool_retro_desc'], '</p>
			<a class="button" href="', $url, ';do=retro;start=0;', $context['session_var'], '=', $context['session_id'], '">', $txt['bsa_tool_run'], '</a>
		</div>
		<div class="windowbg">
			<h4>', $txt['bsa_tool_recheck'], '</h4>
			<p>', $txt['bsa_tool_recheck_desc'], '</p>
			<form action="', $url, '" method="get">
				<input type="hidden" name="action" value="admin"><input type="hidden" name="area" value="bsa"><input type="hidden" name="sa" value="tools"><input type="hidden" name="do" value="recheck">
				<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
				<select name="trigger">
					<option value="all">', $txt['bsa_all_triggers'], '</option>';
	foreach ($t['triggers'] as $key => $label)
		echo '
					<option value="', bsa_ae($key), '">', bsa_ae($label), '</option>';
	echo '
				</select>
				<input type="submit" value="', $txt['bsa_tool_run'], '" class="button">
			</form>
		</div>
		<div class="windowbg">
			<h4>', $txt['bsa_tool_member'], '</h4>
			<p>', $txt['bsa_tool_member_desc'], '</p>
			<form action="', $url, ';do=member" method="post" accept-charset="UTF-8">
				<input type="text" name="member" size="20" placeholder="', $txt['bsa_log_member'], '" required>
				<input type="submit" value="', $txt['bsa_tool_run'], '" class="button">', $sess, '
			</form>
		</div>
		<div class="windowbg">
			<h4>', $txt['bsa_tool_rarity'], '</h4>
			<p>', $txt['bsa_tool_rarity_desc'], '</p>
			<form action="', $url, ';do=rarity" method="post"><input type="submit" value="', $txt['bsa_tool_run'], '" class="button">', $sess, '</form>
		</div>
		<div class="windowbg">
			<h4>', $txt['bsa_tool_providers'], '</h4>
			<p>', $txt['bsa_tool_providers_desc'], '</p>
			<p class="smalltext"><strong>', $txt['bsa_detected'], '</strong> ', empty($t['providers']) ? $txt['bsa_none'] : bsa_ae(implode(', ', $t['providers'])), '</p>
			<form action="', $url, ';do=providers" method="post"><input type="submit" value="', $txt['bsa_tool_run'], '" class="button">', $sess, '</form>
		</div>
		<div class="windowbg">
			<h4>', $txt['bsa_tool_import_awards'], '</h4>
			<p>', $txt['bsa_tool_import_awards_desc'], '</p>';
	if ($t['member_awards'] === false)
		echo '
			<p class="smalltext">', $txt['bsa_import_not_found'], '</p>';
	else
		echo '
			<p class="smalltext">', sprintf($txt['bsa_import_found'], $t['member_awards']), '</p>
			<form action="', $url, ';do=import_awards" method="post"><input type="submit" value="', $txt['bsa_tool_import'], '" class="button">', $sess, '</form>';
	echo '
		</div>
		<div class="windowbg">
			<h4>', $txt['bsa_tool_export'], '</h4>
			<p>', $txt['bsa_tool_export_desc'], '</p>
			<form action="', $url, ';do=export" method="post" accept-charset="UTF-8">
				<select name="export_ids[]" multiple size="6" class="bsa_multi">';
	foreach ($t['badges'] as $id => $label)
		echo '
					<option value="', $id, '">', bsa_ae($label), '</option>';
	echo '
				</select><br>
				<span class="smalltext">', $txt['bsa_tool_export_sub'], '</span><br>
				<input type="submit" value="', $txt['bsa_tool_download'], '" class="button">', $sess, '
			</form>
		</div>
		<div class="windowbg">
			<h4>', $txt['bsa_tool_import_pack'], '</h4>
			<p>', $txt['bsa_tool_import_pack_desc'], '</p>
			<form action="', $url, ';do=import_pack" method="post" accept-charset="UTF-8" enctype="multipart/form-data">
				<input type="file" name="pack" accept=".json,application/json" required>
				<input type="submit" value="', $txt['bsa_tool_import'], '" class="button">', $sess, '
			</form>
		</div>
	</div>';
}

/**
 * A step of a batched job: progress bar, then continue automatically.
 */
function template_bsa_admin_step()
{
	global $context, $txt;

	$s = $context['bsa_step'];
	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $s['title'], '</h3>
	</div>
	<div class="windowbg">
		<p>', $txt['bsa_step_working'], '</p>
		<div class="bsa_bar bsa_bar_big"><span style="width: ', (int) $s['percent'], '%;"></span></div>
		<p class="centertext"><strong>', (int) $s['percent'], '%</strong></p>
		<p class="centertext"><a href="', $s['continue_url'], '" class="button" id="bsa_continue">', $txt['bsa_step_continue'], '</a></p>
	</div>
	<script>
		setTimeout(function () { window.location.href = document.getElementById("bsa_continue").href; }, 600);
	</script>';
}

/**
 * Triggers.
 */
function template_bsa_admin_triggers()
{
	global $context, $txt;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['bsa_admin_triggers'], '</h3>
	</div>
	<div class="information">', $txt['bsa_triggers_desc'], '</div>
	<table class="table_grid">
		<thead>
			<tr class="title_bar">
				<th scope="col">', $txt['bsa_col_trigger'], '</th>
				<th scope="col">', $txt['bsa_trigger_key'], '</th>
				<th scope="col">', $txt['bsa_trigger_provider'], '</th>
				<th scope="col">', $txt['bsa_trigger_type'], '</th>
				<th scope="col" class="centercol">', $txt['bsa_trigger_history'], '</th>
				<th scope="col" class="centercol">', $txt['bsa_admin_badges'], '</th>
			</tr>
		</thead>
		<tbody>';
	foreach ($context['bsa_triggers'] as $t)
		echo '
			<tr class="windowbg">
				<td>', bsa_ae($t['label']), '</td>
				<td><code>', bsa_ae($t['key']), '</code></td>
				<td>', bsa_ae($t['provider']), '</td>
				<td>', bsa_ae($t['type']), '</td>
				<td class="centercol">', $t['backfill'] ? '&#10003;' : '&ndash;', '</td>
				<td class="centercol">', $t['badges'], '</td>
			</tr>';
	echo '
		</tbody>
	</table>';

	if (!empty($context['bsa_missing_providers']))
		echo '
	<div class="windowbg smalltext">', $txt['bsa_providers_missing'], ' ', bsa_ae(implode(', ', $context['bsa_missing_providers'])), '</div>';
}
