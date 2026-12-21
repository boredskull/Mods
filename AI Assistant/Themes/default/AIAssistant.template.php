<?php
/**
 * AI Assistant - admin templates
 *
 * @package AIAssistant
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.0
 */

function template_aiassist_providers()
{
	global $context, $txt;

	if ($context['aiassist_saved'])
		echo '
	<div class="infobox">', $txt['settings_saved'], '</div>';

	if (!$context['aiassist_curl'])
		echo '
	<div class="errorbox">', $txt['aiassist_no_curl'], '</div>';

	echo '
	<form action="', $context['post_url'], '" method="post" accept-charset="UTF-8" autocomplete="off">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['aiassist_general_title'], '</h3>
		</div>
		<div class="windowbg">
			<dl class="settings">
				<dt><label for="aiassist_enabled">', $txt['aiassist_enabled'], '</label></dt>
				<dd><input type="checkbox" name="aiassist_enabled" id="aiassist_enabled" value="1"', $context['aiassist_enabled'] ? ' checked' : '', '></dd>
				<dt>
					<label for="aiassist_default_provider">', $txt['aiassist_default_provider'], '</label><br>
					<span class="smalltext">', $txt['aiassist_default_provider_sub'], '</span>
				</dt>
				<dd>
					<select name="aiassist_default_provider" id="aiassist_default_provider">';

	foreach ($context['aiassist_providers'] as $p)
		echo '
						<option value="', $p['id'], '"', $context['aiassist_default_provider'] === $p['id'] ? ' selected' : '', '>', htmlspecialchars($p['label'], ENT_QUOTES, 'UTF-8'), $p['available'] ? '' : ' (' . $txt['aiassist_not_ready'] . ')', '</option>';

	echo '
					</select>
				</dd>
				<dt>
					<label for="aiassist_user_choice">', $txt['aiassist_user_choice'], '</label><br>
					<span class="smalltext">', $txt['aiassist_user_choice_sub'], '</span>
				</dt>
				<dd><input type="checkbox" name="aiassist_user_choice" id="aiassist_user_choice" value="1"', $context['aiassist_user_choice'] ? ' checked' : '', '></dd>
			</dl>
		</div>';

	foreach ($context['aiassist_providers'] as $p)
	{
		$id = $p['id'];
		echo '
		<details class="aiassist_provider_details" id="aiassist_provider_panel_', $id, '">
			<summary class="cat_bar aiassist_provider_summary" aria-controls="aiassist_provider_settings_', $id, '">
				<span class="catbg aiassist_provider_heading">
					<span class="aiassist_provider_chevron" aria-hidden="true"></span>
					', htmlspecialchars($p['label'], ENT_QUOTES, 'UTF-8'), '
					<span class="aiassist_badge ', $p['available'] ? 'aiassist_badge_on' : 'aiassist_badge_off', '">', $p['available'] ? $txt['aiassist_ready'] : $txt['aiassist_not_ready'], '</span>
				</span>
			</summary>
		<div class="windowbg aiassist_provider" id="aiassist_provider_settings_', $id, '" data-provider="', $id, '">
			<dl class="settings">
				<dt><label for="aiassist_', $id, '_enabled">', $txt['aiassist_provider_enabled'], '</label></dt>
				<dd><input type="checkbox" name="aiassist_', $id, '_enabled" id="aiassist_', $id, '_enabled" value="1"', $p['enabled'] ? ' checked' : '', '></dd>';

		if ($p['custom_base'])
			echo '
				<dt>
					<label for="aiassist_custom_label">', $txt['aiassist_custom_label'], '</label>
				</dt>
				<dd><input type="text" name="aiassist_custom_label" id="aiassist_custom_label" value="', $p['custom_label'], '" size="40" maxlength="60" placeholder="Ollama"></dd>
				<dt>
					<label for="aiassist_custom_base">', $txt['aiassist_custom_base'], '</label><br>
					<span class="smalltext">', $txt['aiassist_custom_base_sub'], '</span>
				</dt>
				<dd><input type="url" name="aiassist_custom_base" id="aiassist_custom_base" value="', $p['base'], '" size="50"></dd>';

		echo '
				<dt>
					<label for="aiassist_', $id, '_key">', $txt['aiassist_api_key'], '</label>', $p['key_required'] ? '' : ' <span class="smalltext">(' . $txt['aiassist_optional'] . ')</span>', '<br>
					<span class="smalltext">', $p['has_key'] ? sprintf($txt['aiassist_key_saved'], $p['key_hint']) : $txt['aiassist_key_none'];

		if (!empty($p['key_url']))
			echo ' &middot; <a href="', $p['key_url'], '" target="_blank" rel="noopener noreferrer">', $txt['aiassist_get_key'], '</a>';

		echo '</span>
				</dt>
				<dd>
					<input type="password" name="aiassist_', $id, '_key" id="aiassist_', $id, '_key" value="" size="50" autocomplete="new-password" placeholder="', $p['has_key'] ? $txt['aiassist_key_keep'] : '', '">';

		if ($p['has_key'])
			echo '
					<br><label><input type="checkbox" name="aiassist_', $id, '_key_clear" value="1"> ', $txt['aiassist_key_clear'], '</label>';

		echo '
				</dd>
				<dt>
					<label for="aiassist_', $id, '_model">', $txt['aiassist_model'], '</label><br>
					<span class="smalltext">', sprintf($txt['aiassist_model_sub'], $p['default_model']), '</span>
				</dt>
				<dd>
					<input type="text" name="aiassist_', $id, '_model" id="aiassist_', $id, '_model" value="', $p['model'], '" size="40" list="aiassist_', $id, '_models">
					<datalist id="aiassist_', $id, '_models"></datalist>
					<div class="aiassist_tools">
						<button type="button" class="button aiassist_fetch" data-provider="', $id, '">', $txt['aiassist_fetch_models'], '</button>
						<button type="button" class="button aiassist_test" data-provider="', $id, '">', $txt['aiassist_test'], '</button>
						<span class="aiassist_tool_result smalltext"></span>
					</div>
				</dd>
			</dl>
		</div>
		</details>';
	}

	echo '
		<div class="windowbg">
			<p class="smalltext">', $txt['aiassist_save_first'], '</p>
			<input type="submit" value="', $txt['save'], '" class="button">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		</div>
	</form>
	<script>
	(function () {
		var url = ', json_encode($context['aiassist_ajax_url']), ';
		var sVar = ', json_encode($context['session_var']), ', sId = ', json_encode($context['session_id']), ';
		var working = ', json_encode($txt['aiassist_working']), ';

		function call(sa, provider, done) {
			var fd = new FormData();
			fd.append(sVar, sId);
			fd.append("provider", provider);
			fetch(url + ";sa=" + sa, { method: "POST", body: fd, credentials: "same-origin" })
				.then(function (r) { return r.json(); })
				.then(done)
				.catch(function (e) { done({ ok: false, error: String(e) }); });
		}

		document.querySelectorAll(".aiassist_fetch, .aiassist_test").forEach(function (btn) {
			btn.addEventListener("click", function () {
				var id = btn.getAttribute("data-provider");
				var out = btn.parentNode.querySelector(".aiassist_tool_result");
				var isFetch = btn.classList.contains("aiassist_fetch");
				out.className = "aiassist_tool_result smalltext";
				out.textContent = working;
				btn.disabled = true;
				call(isFetch ? "models" : "test", id, function (res) {
					btn.disabled = false;
					if (!res.ok) {
						out.className = "aiassist_tool_result smalltext error";
						out.textContent = res.error;
						return;
					}
					if (isFetch) {
						var list = document.getElementById("aiassist_" + id + "_models");
						list.innerHTML = "";
						res.models.forEach(function (m) {
							var o = document.createElement("option");
							o.value = m;
							list.appendChild(o);
						});
						out.textContent = ', json_encode($txt['aiassist_models_found']), '.replace("%d", res.models.length);
					} else {
						out.className = "aiassist_tool_result smalltext success";
						out.textContent = res.text;
					}
				});
			});
		});
	})();
	</script>';
}

function template_aiassist_log()
{
	global $context, $txt;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['aiassist_stats_title'], '</h3>
	</div>
	<div class="windowbg">';

	if (empty($context['aiassist_stats']))
		echo '
		<p>', $txt['aiassist_log_empty'], '</p>';
	else
	{
		echo '
		<table class="table_grid aiassist_stats">
			<thead>
				<tr class="title_bar">
					<th>', $txt['aiassist_col_provider'], '</th>
					<th>', $txt['aiassist_stat_requests'], '</th>
					<th>', $txt['aiassist_stat_tokens_in'], '</th>
					<th>', $txt['aiassist_stat_tokens_out'], '</th>
					<th>', $txt['aiassist_status_error'], '</th>
					<th>', $txt['aiassist_status_held'], '</th>
				</tr>
			</thead>
			<tbody>';

		foreach ($context['aiassist_stats'] as $s)
			echo '
				<tr class="windowbg">
					<td>', $s['provider'], '</td>
					<td>', $s['requests'], '</td>
					<td>', $s['tokens_in'], '</td>
					<td>', $s['tokens_out'], '</td>
					<td>', $s['errors'], '</td>
					<td>', $s['held'], '</td>
				</tr>';

		echo '
			</tbody>
		</table>';
	}

	echo '
	</div>';

	template_show_list('aiassist_log');
}

/** Ecosystem status; integrations only appear after a companion mod registers itself. */
function template_aiassist_ecosystem()
{
    global $context, $txt, $smcFunc;
    echo '<div class="cat_bar"><h3 class="catbg">', $txt['aiassist_tab_ecosystem'], '</h3></div>';
    echo '<div class="windowbg"><p>', $txt['aiassist_ecosystem_info'], '</p>';
    if (empty($context['aiassist_ecosystem_capabilities']))
        echo '<p>', $txt['aiassist_ecosystem_none'], '</p>';
    else
    {
        echo '<ul>';
        foreach ($context['aiassist_ecosystem_capabilities'] as $capability)
            echo '<li>', $smcFunc['htmlspecialchars']($capability['label']), '</li>';
        echo '</ul>';
    }
    echo '</div>';
}

/** Privacy guide: this forum's current settings, then the full PRIVACY.md. */
function template_aiassist_privacy()
{
	global $context, $txt;

	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['aiassist_privacy_facts_title'], '</h3></div>
	<div class="windowbg">
		<p class="smalltext">', $txt['aiassist_privacy_facts_sub'], '</p>
		<dl class="settings aiassist_privacy_facts">';
	foreach ($context['aiassist_privacy_facts'] as $label => $value)
		echo '
			<dt>', $label, '</dt><dd>', $value, '</dd>';
	echo '
		</dl>
	</div>
	<div class="cat_bar"><h3 class="catbg">', $txt['aiassist_tab_privacy'], '</h3></div>
	<div class="windowbg aiassist_privacy_guide">', $context['aiassist_privacy_html'] !== '' ? $context['aiassist_privacy_html'] : '<p class="errorbox">' . $txt['aiassist_privacy_missing'] . '</p>', '
	</div>';
}
