<?php
/** BoredSkull API & Webhooks 1.1.0 templates. ISC licence. */
if (!defined('SMF')) die('No direct access');

function template_bsapi_e($s)
{
	return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function template_bsapi_name($s)
{
	return template_bsapi_e(un_htmlspecialchars((string) $s));
}

/** The name of a key or webhook. Emoji come back as codes from databases without utf8mb4. */
function template_bsapi_label($s)
{
	return template_bsapi_e(preg_replace_callback('~&#(\d{5,7});~', function ($m) { return html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }, (string) $s));
}

/** What was typed in a form that couldn't be saved, or the usual value. */
function template_bsapi_typed($button, $field, $default = '')
{
	global $context;
	return isset($context['bsapi_form'][$button]) ? (isset($context['bsapi_form'][$field]) ? $context['bsapi_form'][$field] : (is_array($default) ? array() : '')) : $default;
}

function template_bsapi_token()
{
	global $context;
	return '<input type="hidden" name="' . template_bsapi_e($context['session_var']) . '" value="' . template_bsapi_e($context['session_id']) . '">';
}

function template_bsapi_new_token()
{
	global $context, $txt;
	if (empty($context['bsapi_new_token']))
		return;
	echo '
	<div class="infobox">
		<strong>', $txt['bsapi_token_once'], '</strong><br>
		<input type="text" readonly size="70" value="', template_bsapi_e($context['bsapi_new_token']), '" onfocus="this.select()" aria-label="', $txt['bsapi_token_label'], '">
	</div>';
}

function template_bsapi_messages()
{
	global $context, $txt;
	if (!empty($context['bsapi_error']))
		echo '<div class="errorbox">', template_bsapi_e($context['bsapi_error']), '</div>';
	if (isset($_GET['saved']) && empty($context['bsapi_error']))
		echo '<div class="infobox">', $txt['bsapi_saved'], '</div>';
}

function template_bsapi_css()
{
	static $done = false;
	if ($done)
		return;
	$done = true;
	echo '
	<style>
		.bsapi_actions { white-space: normal; }
		.bsapi_actions .button { float: none; display: inline-block; margin: 2px 1px; }
		.bsapi_said { overflow-wrap: anywhere; opacity: .75; }
		.bsapi_actions label { display: inline-block; margin: 2px 4px; }
	</style>';
}

function template_bsapi_admin()
{
	global $context, $txt;
	template_bsapi_css();
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_title'], '</h3></div>
	<div class="roundframe">
		<div class="buttonlist floatleft">';
	foreach ($context['bsapi_tabs'] as $t)
		echo '<a class="button floatnone', $t === $context['bsapi_tab'] ? ' active' : '', '" href="', template_bsapi_e($context['bsapi_url']), ';tab=', $t, '">', $txt['bsapi_tab_' . $t], '</a>';
	echo '</div>
		<br class="clear">
	</div>';
	template_bsapi_messages();
	call_user_func('template_bsapi_tab_' . $context['bsapi_tab']);
}

function template_bsapi_tab_overview()
{
	global $context, $txt, $modSettings;
	$s = $context['bsapi_stats'];
	$c = $context['bsapi_counts'];
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_tab_overview'], '</h3></div>
	<div class="windowbg">';
	if (empty($modSettings['bsapi_enabled']))
		echo '<div class="noticebox">', $txt['bsapi_off_notice'], '</div>';
	echo '
		<dl class="settings">
			<dt>', $txt['bsapi_base_url'], '</dt><dd><code>', template_bsapi_e($context['bsapi_base']), 'v1</code></dd>
			<dt>', $txt['bsapi_requests_24h'], '</dt><dd>', sprintf($txt['bsapi_requests_line'], (int) $s['total'], (int) $s['ok'], (int) $s['client'], (int) $s['limited'], (int) $s['server']), '</dd>
			<dt>', $txt['bsapi_active_keys'], '</dt><dd>', (int) $c['keys'], '</dd>
			<dt>', $txt['bsapi_active_hooks'], '</dt><dd>', (int) $c['hooks'], ' &middot; ', sprintf($txt['bsapi_queue_line'], (int) $c['pending'], (int) $c['failed']), '</dd>
			<dt>', $txt['bsapi_bridge_federation'], '</dt><dd>', $context['bsapi_federation'] ? $txt['bsapi_connected'] : $txt['bsapi_not_connected'], '</dd>
			<dt>', $txt['bsapi_bridge_automation'], '</dt><dd>', $context['bsapi_automation'] ? $txt['bsapi_connected'] : $txt['bsapi_not_installed'], '</dd>
			<dt>', $txt['bsapi_modules_registered'], '</dt><dd>', $context['bsapi_modules'] ? implode(', ', array_map(function ($m) { return template_bsapi_e($m['name']); }, $context['bsapi_modules'])) : $txt['bsapi_none'], '</dd>
			<dt>', $txt['bsapi_openapi'], '<br><span class="smalltext">', $txt['bsapi_openapi_help'], '</span></dt><dd><a href="', template_bsapi_e($context['bsapi_base']), 'v1/openapi.json" target="_blank" rel="noopener"><code>', template_bsapi_e($context['bsapi_base']), 'v1/openapi.json</code></a></dd>
		</dl>
	</div>
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_quick_start'], '</h3></div>
	<div class="windowbg">
		<p class="smalltext">', $txt['bsapi_quick_start_help'], '</p>
		<pre class="bbc_code" style="white-space: pre-wrap;">curl -H "Authorization: Bearer bsk_…" "', template_bsapi_e($context['bsapi_base']), 'v1/me"

curl -X POST -H "Authorization: Bearer bsk_…" -H "Content-Type: application/json" \
     -H "Idempotency-Key: 7f3c2a" \
     -d \'{"subject":"Hello","body":"Posted with the [b]API[/b]"}\' \
     "', template_bsapi_e($context['bsapi_base']), 'v1/boards/1/topics"</pre>
	</div>
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_top_routes'], '</h3></div>
	<div class="windowbg">';
	if (!$context['bsapi_top'])
		echo '<p>', $txt['bsapi_none_yet'], '</p>';
	else
	{
		echo '<table class="table_grid"><thead><tr class="title_bar"><th>', $txt['bsapi_route'], '</th><th>', $txt['bsapi_requests'], '</th></tr></thead><tbody>';
		foreach ($context['bsapi_top'] as $row)
			echo '<tr class="windowbg"><td><code>', template_bsapi_e($row['method'] . ' /' . $row['route']), '</code></td><td>', (int) $row['total'], '</td></tr>';
		echo '</tbody></table>';
	}
	echo '
	</div>';
}

function template_bsapi_scope_boxes($scopes, $selected = array())
{
	global $txt;
	$by = array();
	foreach ($scopes as $id => $s)
		$by[$s['module']][$id] = $s;
	foreach ($by as $mod => $list)
	{
		echo '<fieldset><legend>', $mod === 'core' ? $txt['bsapi_core'] : template_bsapi_e($mod), '</legend>';
		foreach ($list as $id => $s)
			echo '<label><input type="checkbox" name="scopes[]" value="', template_bsapi_e($id), '"', in_array($id, $selected, true) ? ' checked' : '', '> <code>', template_bsapi_e($id), '</code> ', template_bsapi_e($s['label']), !$s['member'] ? ' <em class="smalltext">(' . $txt['bsapi_app_only'] . ')</em>' : '', '</label><br>';
		echo '</fieldset>';
	}
}

function template_bsapi_key_rows($keys, $url, $admin)
{
	global $txt;
	if (!$keys)
	{
		echo '<p>', $txt['bsapi_no_keys'], '</p>';
		return;
	}
	echo '
		<table class="table_grid">
			<thead><tr class="title_bar"><th>', $txt['bsapi_key_name'], '</th>', $admin ? '<th>' . $txt['bsapi_owner'] . '</th>' : '', '<th>', $txt['bsapi_scopes'], '</th><th>', $txt['bsapi_last_used'], '</th><th>', $txt['bsapi_expires'], '</th><th></th></tr></thead>
			<tbody>';
	foreach ($keys as $k)
	{
		$dead = (int) $k['revoked'] || ((int) $k['expires_at'] && (int) $k['expires_at'] < time());
		echo '
				<tr class="windowbg', $dead ? ' bsapi_dead" style="opacity: .6' : '', '">
					<td><strong>', template_bsapi_label($k['name']), '</strong><br><code class="smalltext">', template_bsapi_e($k['token_prefix']), '…</code>', $admin ? ' <span class="smalltext">' . ($k['kind'] === 'app' ? $txt['bsapi_kind_app'] : $txt['bsapi_kind_member']) . '</span>' : '', '</td>',
					$admin ? '<td>' . template_bsapi_name(isset($k['real_name']) ? $k['real_name'] : '#' . (int) $k['id_member']) . '</td>' : '', '
					<td class="smalltext">', template_bsapi_e(implode(', ', $k['scope_list'])), '</td>
					<td class="smalltext">', (int) $k['last_used'] ? timeformat((int) $k['last_used']) . ($admin && !empty($k['last_ip']) ? '<br>' . template_bsapi_e($k['last_ip']) : '') : $txt['bsapi_never'], '</td>
					<td class="smalltext">', (int) $k['revoked'] ? $txt['bsapi_revoked'] : ((int) $k['expires_at'] ? timeformat((int) $k['expires_at']) : $txt['bsapi_never']), '</td>
					<td class="bsapi_actions"><form method="post" action="', template_bsapi_e($url), '">';
		if (!(int) $k['revoked'] && $admin)
			echo '<a class="button floatnone" href="', template_bsapi_e($url), ';edit=', (int) $k['id_key'], '">', $txt['bsapi_edit'], '</a> <button class="button floatnone" name="revoke" value="', (int) $k['id_key'], '">', $txt['bsapi_revoke'], '</button>
							<label class="smalltext"><input type="checkbox" name="confirm" value="1"> ', $txt['bsapi_confirm'], '</label> <button class="button floatnone" name="regenerate" value="', (int) $k['id_key'], '" title="', $txt['bsapi_regenerate_help'], '">', $txt['bsapi_regenerate'], '</button>';
		elseif (!(int) $k['revoked'])
			echo '<button class="button floatnone" name="revoke" value="', (int) $k['id_key'], '">', $txt['bsapi_revoke'], '</button>';
		elseif ($admin)
			echo '<label class="smalltext"><input type="checkbox" name="confirm" value="1"> ', $txt['bsapi_confirm'], '</label> <button class="button floatnone" name="delete" value="', (int) $k['id_key'], '">', $txt['bsapi_delete'], '</button>';
		echo template_bsapi_token(), '</form></td>
				</tr>';
	}
	echo '
			</tbody>
		</table>';
}

function template_bsapi_tab_keys()
{
	global $context, $txt;
	$url = $context['bsapi_url'] . ';tab=keys';
	template_bsapi_new_token();
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_tab_keys'], '</h3></div>
	<div class="windowbg">';
	if (!empty($context['bsapi_member_keys_off']) && in_array('member', array_column($context['bsapi_keys'], 'kind'), true))
		echo '<div class="noticebox">', $txt['bsapi_member_keys_off'], '</div>';
	template_bsapi_key_rows($context['bsapi_keys'], $url, true);
	echo '
	</div>';
	if (!empty($context['bsapi_key_edit']))
	{
		$k = $context['bsapi_key_edit'];
		$typed = template_bsapi_typed('update', 'name', null) !== null;
		$k['name'] = template_bsapi_typed('update', 'name', $k['name']);
		$k['ip_allow'] = template_bsapi_typed('update', 'ip_allow', $k['ip_allow']);
		$k['rate_limit'] = template_bsapi_typed('update', 'rate', $k['rate_limit']);
		$k['scope_list'] = (array) template_bsapi_typed('update', 'scopes', $k['scope_list']);
		$expires = $typed ? template_bsapi_typed('update', 'expires') : ((int) $k['expires_at'] ? gmdate('Y-m-d', (int) $k['expires_at']) : '');
		echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_edit_key'], ': ', template_bsapi_label($k['name']), '</h3></div>
	<div class="windowbg">
		<form method="post" action="', template_bsapi_e($url), '">
			<dl class="settings">
				<dt><label for="bsapi_ename">', $txt['bsapi_key_name'], '</label></dt><dd><input type="text" id="bsapi_ename" name="name" maxlength="80" size="40" required value="', template_bsapi_label($k['name']), '"></dd>
				<dt>', $txt['bsapi_owner'], '</dt><dd>', template_bsapi_name(isset($k['real_name']) ? $k['real_name'] : '#' . (int) $k['id_member']), ' <span class="smalltext">(', $k['kind'] === 'app' ? $txt['bsapi_kind_app'] : $txt['bsapi_kind_member'], ')</span></dd>
				<dt><label for="bsapi_eexp">', $txt['bsapi_expires'], '</label><br><span class="smalltext">', $txt['bsapi_expires_date_help'], '</span></dt><dd><input type="date" id="bsapi_eexp" name="expires" value="', template_bsapi_e($expires), '"></dd>
				<dt><label for="bsapi_eip">', $txt['bsapi_ip_allow'], '</label><br><span class="smalltext">', $txt['bsapi_ip_help'], '</span></dt><dd><input type="text" id="bsapi_eip" name="ip_allow" maxlength="255" size="40" value="', template_bsapi_e($k['ip_allow']), '"></dd>
				<dt><label for="bsapi_erate">', $txt['bsapi_rate_key'], '</label></dt><dd><input type="number" id="bsapi_erate" name="rate" min="0" max="10000" value="', (int) $k['rate_limit'], '"> <span class="smalltext">', $txt['bsapi_zero_default'], '</span></dd>
				<dt>', $txt['bsapi_scopes'], '</dt><dd>';
		template_bsapi_scope_boxes($k['kind'] === 'app' ? $context['bsapi_scopes'] : array_filter($context['bsapi_scopes'], function ($s) { return $s['member']; }), $k['scope_list']);
		echo '</dd>
			</dl>
			<button class="button floatnone" name="update" value="', (int) $k['id_key'], '">', $txt['bsapi_save'], '</button>
			', template_bsapi_token(), '
		</form>
	</div>';
	}
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_create_app_key'], '</h3></div>
	<div class="windowbg">
		<p class="smalltext">', $txt['bsapi_app_key_help'], '</p>
		<form method="post" action="', template_bsapi_e($url), '">
			<dl class="settings">
				<dt><label for="bsapi_kname">', $txt['bsapi_key_name'], '</label></dt><dd><input type="text" id="bsapi_kname" name="name" maxlength="80" size="40" required value="', template_bsapi_e(template_bsapi_typed('create', 'name')), '"></dd>
				<dt><label for="bsapi_owner">', $txt['bsapi_owner_id'], '</label><br><span class="smalltext">', $txt['bsapi_owner_help'], '</span></dt><dd><input type="text" id="bsapi_owner" name="owner" size="40" required value="', template_bsapi_e(template_bsapi_typed('create', 'owner', (int) $context['bsapi_owner_default'])), '"></dd>
				<dt><label for="bsapi_days">', $txt['bsapi_expires_days'], '</label></dt><dd><input type="number" id="bsapi_days" name="days" min="0" max="3650" value="', (int) template_bsapi_typed('create', 'days', 365), '"> <span class="smalltext">', $txt['bsapi_zero_never'], '</span></dd>
				<dt><label for="bsapi_ip">', $txt['bsapi_ip_allow'], '</label><br><span class="smalltext">', $txt['bsapi_ip_help'], '</span></dt><dd><input type="text" id="bsapi_ip" name="ip_allow" maxlength="255" size="40" placeholder="203.0.113.10, 198.51.100.0/24" value="', template_bsapi_e(template_bsapi_typed('create', 'ip_allow')), '"></dd>
				<dt><label for="bsapi_rate">', $txt['bsapi_rate_key'], '</label></dt><dd><input type="number" id="bsapi_rate" name="rate" min="0" max="10000" value="', (int) template_bsapi_typed('create', 'rate', 0), '"> <span class="smalltext">', $txt['bsapi_zero_default'], '</span></dd>
				<dt>', $txt['bsapi_scopes'], '</dt><dd>';
	template_bsapi_scope_boxes($context['bsapi_scopes'], (array) template_bsapi_typed('create', 'scopes', array('read')));
	echo '</dd>
			</dl>
			<button class="button floatnone" name="create" value="1">', $txt['bsapi_create_key'], '</button>
			', template_bsapi_token(), '
		</form>
	</div>';
}

function template_bsapi_tab_webhooks()
{
	global $context, $txt;
	$url = $context['bsapi_url'] . ';tab=webhooks';
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_tab_webhooks'], '</h3></div>
	<div class="windowbg">
		<p class="smalltext">', $txt['bsapi_hooks_help'], '</p>
		<p><a class="button floatnone" href="', template_bsapi_e($url), ';edit=0">', $txt['bsapi_add_hook'], '</a></p>';
	if ($context['bsapi_hooks'])
	{
		echo '
		<table class="table_grid">
			<thead><tr class="title_bar"><th>', $txt['bsapi_hook_name'], '</th><th>', $txt['bsapi_events'], '</th><th>', $txt['bsapi_last_delivery'], '</th><th>', $txt['bsapi_enabled'], '</th><th></th></tr></thead>
			<tbody>';
		foreach ($context['bsapi_hooks'] as $h)
		{
			$id = (int) $h['id_hook'];
			echo '
				<tr class="windowbg">
					<td><strong>', template_bsapi_label($h['name']), '</strong><br><span class="smalltext">', template_bsapi_e(parse_url($h['url'], PHP_URL_HOST)), ' &middot; ', $txt['bsapi_format_' . $h['format']], '</span></td>
					<td class="smalltext">', template_bsapi_e(implode(', ', $h['event_list'])), '</td>
					<td class="smalltext">', (int) $h['last_sent'] ? timeformat((int) $h['last_sent']) . ' &middot; HTTP ' . (int) $h['last_status'] : $txt['bsapi_never'], (int) $h['fail_count'] ? '<br>' . sprintf($txt['bsapi_fail_count'], (int) $h['fail_count']) : '', '</td>
					<td>', (int) $h['enabled'] ? $txt['bsapi_yes'] : $txt['bsapi_no'], '</td>
					<td class="bsapi_actions"><form method="post" action="', template_bsapi_e($url), '">
						<a class="button floatnone" href="', template_bsapi_e($url), ';edit=', $id, '">', $txt['bsapi_edit'], '</a>
						<a class="button floatnone" href="', template_bsapi_e($url), ';log=', $id, '">', $txt['bsapi_log'], '</a>
						<button class="button floatnone" name="ping" value="', $id, '">', $txt['bsapi_ping'], '</button>
						<button class="button floatnone" name="toggle" value="', $id, '">', (int) $h['enabled'] ? $txt['bsapi_disable'] : $txt['bsapi_enable'], '</button>
						<label class="smalltext"><input type="checkbox" name="confirm" value="1"> ', $txt['bsapi_confirm'], '</label>
						<button class="button floatnone" name="delete" value="', $id, '">', $txt['bsapi_delete'], '</button>
						', template_bsapi_token(), '
					</form></td>
				</tr>';
		}
		echo '
			</tbody>
		</table>';
	}
	echo '
	</div>';

	if ($context['bsapi_edit'] !== null)
	{
		$h = $context['bsapi_edit'];
		$boards = array_filter(array_map('intval', explode(',', (string) $h['boards'])));
		echo '
	<div class="cat_bar"><h3 class="catbg">', (int) $h['id_hook'] ? $txt['bsapi_edit_hook'] : $txt['bsapi_add_hook'], '</h3></div>
	<div class="windowbg">
		<form method="post" action="', template_bsapi_e($url), '">
			<dl class="settings">
				<dt><label for="bsapi_hname">', $txt['bsapi_hook_name'], '</label></dt><dd><input type="text" id="bsapi_hname" name="name" maxlength="80" size="40" required value="', template_bsapi_label($h['name']), '"></dd>
				<dt><label for="bsapi_hurl">', $txt['bsapi_hook_url'], '</label><br><span class="smalltext">', $txt['bsapi_url_help'], '</span></dt><dd><input type="url" id="bsapi_hurl" name="url" maxlength="255" size="60" required placeholder="https://" value="', template_bsapi_e($h['url']), '"></dd>
				<dt><label for="bsapi_hformat">', $txt['bsapi_format'], '</label></dt><dd><select id="bsapi_hformat" name="format">';
		foreach (array('json', 'discord', 'slack') as $f)
			echo '<option value="', $f, '"', $h['format'] === $f ? ' selected' : '', '>', $txt['bsapi_format_' . $f], '</option>';
		echo '</select></dd>';
		if ((int) $h['id_hook'])
			echo '
				<dt>', $txt['bsapi_secret'], '<br><span class="smalltext">', $txt['bsapi_secret_help'], '</span></dt><dd><input type="text" readonly size="54" value="', template_bsapi_e($h['secret']), '" onfocus="this.select()" aria-label="', $txt['bsapi_secret'], '"><br><label><input type="checkbox" name="rotate" value="1"> ', $txt['bsapi_rotate'], '</label></dd>';
		echo '
				<dt>', $txt['bsapi_events'], '<br><span class="smalltext">', $txt['bsapi_events_help'], '</span></dt><dd>';
		foreach ($context['bsapi_events'] as $mod => $list)
		{
			$label = $mod === 'core' ? $txt['bsapi_core'] : (isset($txt['bsapi_mod_' . $mod]) ? $txt['bsapi_mod_' . $mod] : (isset($context['bsapi_mod_names'][$mod]) ? $context['bsapi_mod_names'][$mod] : $mod));
			echo '<fieldset><legend>', template_bsapi_e($label), '</legend>';
			foreach ($list as $ev => $evlabel)
				echo '<label><input type="checkbox" name="events[]" value="', template_bsapi_e($ev), '"', in_array($ev, $h['event_list'], true) ? ' checked' : '', '> <code>', template_bsapi_e($ev), '</code> ', template_bsapi_e($evlabel), '</label><br>';
			echo '</fieldset>';
		}
		echo '</dd>
				<dt><label for="bsapi_hboards">', $txt['bsapi_boards'], '</label><br><span class="smalltext">', $txt['bsapi_boards_help'], '</span></dt><dd><select id="bsapi_hboards" name="boards[]" multiple size="6">';
		foreach ($context['bsapi_boards'] as $bid => $bname)
			echo '<option value="', $bid, '"', in_array($bid, $boards, true) ? ' selected' : '', '>', template_bsapi_name($bname), '</option>';
		echo '</select></dd>
				<dt>', $txt['bsapi_private'], '<br><span class="smalltext">', $txt['bsapi_private_help'], '</span></dt><dd><label><input type="checkbox" name="include_private" value="1"', (int) $h['include_private'] ? ' checked' : '', '> ', $txt['bsapi_private_label'], '</label></dd>
			</dl>
			<button class="button floatnone" name="save" value="1">', $txt['bsapi_save'], '</button>
			<input type="hidden" name="hook" value="', (int) $h['id_hook'], '">
			', template_bsapi_token(), '
		</form>
	</div>';
	}

	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_deliveries'], $context['bsapi_log_hook'] && isset($context['bsapi_hooks'][$context['bsapi_log_hook']]) ? ': ' . template_bsapi_label($context['bsapi_hooks'][$context['bsapi_log_hook']]['name']) : '', '</h3></div>
	<div class="windowbg">
		<p class="smalltext">', $txt['bsapi_retry_help'], '</p>';
	if (!$context['bsapi_deliveries'])
		echo '<p>', $txt['bsapi_none_yet'], '</p>';
	else
	{
		echo '
		<table class="table_grid">
			<thead><tr class="title_bar"><th>#</th><th>', $txt['bsapi_hook_name'], '</th><th>', $txt['bsapi_event'], '</th><th>', $txt['bsapi_status'], '</th><th>', $txt['bsapi_attempts'], '</th><th>', $txt['bsapi_time'], '</th><th></th></tr></thead>
			<tbody>';
		foreach ($context['bsapi_deliveries'] as $d)
		{
			$hn = isset($context['bsapi_hooks'][(int) $d['id_hook']]) ? $context['bsapi_hooks'][(int) $d['id_hook']]['name'] : '#' . (int) $d['id_hook'];
			echo '
				<tr class="windowbg">
					<td>', (int) $d['id_delivery'], '</td>
					<td>', template_bsapi_label($hn), '</td>
					<td><code>', template_bsapi_e($d['event']), '</code><details class="smalltext"><summary>', $txt['bsapi_payload'], '</summary><pre style="white-space: pre-wrap; max-width: 40em; max-height: 16em; overflow: auto;">', template_bsapi_e(mb_substr(json_encode(json_decode((string) $d['payload'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 0, 6000)), '</pre></details></td>
					<td>', isset($txt['bsapi_st_' . $d['status']]) ? $txt['bsapi_st_' . $d['status']] : template_bsapi_e($d['status']), (int) $d['response_code'] ? ' (HTTP ' . (int) $d['response_code'] . ')' : '', $d['status'] === 'pending' && (int) $d['next_try'] > time() ? '<br><span class="smalltext">' . $txt['bsapi_next_try'] . ' ' . timeformat((int) $d['next_try']) . '</span>' : '', (string) $d['response'] !== '' ? '<br><span class="smalltext bsapi_said">' . template_bsapi_label($d['response']) . '</span>' : '', '</td>
					<td>', (int) $d['attempts'], '</td>
					<td class="smalltext">', timeformat((int) $d['created_at']), '</td>
					<td>';
			if (in_array($d['status'], array('sent', 'failed'), true))
				echo '<form method="post" action="', template_bsapi_e($url), $context['bsapi_log_hook'] ? ';log=' . (int) $context['bsapi_log_hook'] : '', '"><button class="button floatnone" name="redeliver" value="', (int) $d['id_delivery'], '">', $txt['bsapi_redeliver'], '</button>', template_bsapi_token(), '</form>';
			echo '</td>
				</tr>';
		}
		echo '
			</tbody>
		</table>';
	}
	echo '
	</div>';
}

function template_bsapi_tab_log()
{
	global $context, $txt;
	$url = $context['bsapi_url'] . ';tab=log';
	$f = $context['bsapi_log_filter'];
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_tab_log'], '</h3></div>
	<div class="windowbg">
		<p class="smalltext">', $txt['bsapi_log_help'], '</p>
		<form method="get" action="', template_bsapi_e(strtok($context['bsapi_url'], '?')), '">
			<input type="hidden" name="action" value="admin"><input type="hidden" name="area" value="modsettings"><input type="hidden" name="sa" value="bsapi"><input type="hidden" name="tab" value="log">
			<label>', $txt['bsapi_log_key'], ' <select name="key"><option value="-1">', $txt['bsapi_all'], '</option><option value="0"', $f['key'] === 0 ? ' selected' : '', '>', $txt['bsapi_no_key'], '</option>';
	foreach ($context['bsapi_log_keys'] as $id => $name)
		echo '<option value="', $id, '"', $f['key'] === $id ? ' selected' : '', '>', template_bsapi_label($name), '</option>';
	echo '</select></label>
			<label>', $txt['bsapi_status'], ' <select name="status"><option value="">', $txt['bsapi_all'], '</option>';
	foreach (array('ok', 'client', 'limited', 'server') as $st)
		echo '<option value="', $st, '"', $f['status'] === $st ? ' selected' : '', '>', $txt['bsapi_log_st_' . $st], '</option>';
	echo '</select></label>
			<button class="button floatnone">', $txt['bsapi_filter'], '</button>
		</form>';
	if (!$context['bsapi_log'])
		echo '<p>', $txt['bsapi_none_yet'], '</p>';
	else
	{
		echo '
		<table class="table_grid">
			<thead><tr class="title_bar"><th>', $txt['bsapi_when'], '</th><th>', $txt['bsapi_route'], '</th><th>', $txt['bsapi_status'], '</th><th>', $txt['bsapi_log_key'], '</th><th>IP</th></tr></thead>
			<tbody>';
		foreach ($context['bsapi_log'] as $l)
		{
			$st = (int) $l['status'];
			$colour = $st < 400 ? '#16a34a' : ($st === 429 ? '#d97706' : ($st < 500 ? '#dc2626' : '#7c3aed'));
			echo '
				<tr class="windowbg">
					<td class="smalltext">', timeformat((int) $l['logged_at']), '</td>
					<td><code>', template_bsapi_e($l['method'] . ' /' . $l['route']), '</code></td>
					<td><strong style="color: ', $colour, ';">', $st, '</strong></td>
					<td class="smalltext">', (int) $l['id_key'] ? template_bsapi_label($l['key_name'] !== null ? $l['key_name'] : '#' . (int) $l['id_key']) : $txt['bsapi_no_key'], '</td>
					<td class="smalltext">', template_bsapi_e($l['ip']), '</td>
				</tr>';
		}
		echo '
			</tbody>
		</table>';
	}
	echo '
	</div>';
}

function template_bsapi_tab_modules()
{
	global $context, $txt;
	$url = $context['bsapi_url'] . ';tab=modules';
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_bridges'], '</h3></div>
	<div class="windowbg">
		<dl class="settings">
			<dt>', $txt['bsapi_bridge_federation'], '<br><span class="smalltext">', $txt['bsapi_federation_help'], '</span></dt><dd>', $context['bsapi_federation'] ? $txt['bsapi_connected'] : $txt['bsapi_not_connected'], '</dd>
			<dt>', $txt['bsapi_bridge_automation'], '<br><span class="smalltext">', $txt['bsapi_automation_help'], '</span></dt><dd>', $context['bsapi_automation'] ? $txt['bsapi_connected'] : $txt['bsapi_not_installed'], '</dd>
		</dl>
	</div>
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_tab_modules'], '</h3></div>
	<div class="windowbg">
		<p class="smalltext">', $txt['bsapi_modules_help'], '</p>
		<form method="post" action="', template_bsapi_e($url), '">
		<table class="table_grid">
			<thead><tr class="title_bar"><th>', $txt['bsapi_module'], '</th><th>', $txt['bsapi_scopes'], '</th><th>', $txt['bsapi_routes'], '</th><th>', $txt['bsapi_events'], '</th><th>', $txt['bsapi_enabled'], '</th></tr></thead>
			<tbody>
				<tr class="windowbg"><td><strong>', $txt['bsapi_core'], '</strong> ', BSAPI_VERSION, '</td><td class="smalltext">', template_bsapi_e(implode(', ', array_keys(BSAPI_core_scopes()))), '</td><td>', count($context['bsapi_core_routes']), '</td><td class="smalltext">', template_bsapi_e(implode(', ', BSAPI_core_events())), '</td><td>', $txt['bsapi_always'], '</td></tr>';
	$off = array_filter(explode(',', isset($GLOBALS['modSettings']['bsapi_disabled_modules']) ? $GLOBALS['modSettings']['bsapi_disabled_modules'] : ''));
	foreach ($context['bsapi_modules'] as $id => $m)
		echo '
				<tr class="windowbg"><td><strong>', template_bsapi_e($m['name']), '</strong> ', template_bsapi_e($m['version']), '<br><code class="smalltext">', template_bsapi_e($id), '</code></td><td class="smalltext">', template_bsapi_e(implode(', ', array_keys($m['scopes']))), '</td><td>', count($m['routes']), '</td><td class="smalltext">', template_bsapi_e(implode(', ', array_keys($m['events']))), '</td><td><label><input type="checkbox" name="mod[', template_bsapi_e($id), ']" value="1"', in_array($id, $off, true) ? '' : ' checked', '> ', $txt['bsapi_enabled'], '</label></td></tr>';
	echo '
			</tbody>
		</table>';
	if (!$context['bsapi_modules'])
		echo '<p>', $txt['bsapi_no_modules'], '</p>';
	else
		echo '<button class="button floatnone" name="save" value="1">', $txt['bsapi_save'], '</button>';
	echo template_bsapi_token(), '
		</form>
	</div>
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_reserved_events'], '</h3></div>
	<div class="windowbg">
		<p class="smalltext">', $txt['bsapi_reserved_help'], '</p>
		<ul>';
	foreach ($context['bsapi_eco_events'] as $mod => $list)
		echo '<li><strong>', template_bsapi_e(isset($txt['bsapi_mod_' . $mod]) ? $txt['bsapi_mod_' . $mod] : $mod), ':</strong> <code>', template_bsapi_e(implode(', ', $list)), '</code></li>';
	echo '</ul>
	</div>';
}

function template_bsapi_tab_settings()
{
	global $context, $txt, $modSettings;
	$v = function ($k, $d = '') use ($modSettings) { return isset($modSettings[$k]) ? $modSettings[$k] : $d; };
	$groups = array_filter(array_map('intval', explode(',', $v('bsapi_member_groups'))));
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_tab_settings'], '</h3></div>
	<div class="windowbg">
		<form method="post" action="', template_bsapi_e($context['bsapi_url']), ';tab=settings">
			<dl class="settings">
				<dt><label for="bsapi_en">', $txt['bsapi_set_enabled'], '</label></dt><dd><input type="checkbox" id="bsapi_en" name="enabled" value="1"', $v('bsapi_enabled') ? ' checked' : '', '></dd>
				<dt><label for="bsapi_wh">', $txt['bsapi_set_webhooks'], '</label></dt><dd><input type="checkbox" id="bsapi_wh" name="webhooks" value="1"', $v('bsapi_webhooks') ? ' checked' : '', '></dd>
				<dt><label for="bsapi_pr">', $txt['bsapi_set_public'], '</label><br><span class="smalltext">', $txt['bsapi_set_public_help'], '</span></dt><dd><input type="checkbox" id="bsapi_pr" name="public_read" value="1"', $v('bsapi_public_read') ? ' checked' : '', '></dd>
				<dt><label for="bsapi_rd">', $txt['bsapi_set_rate_default'], '</label></dt><dd><input type="number" id="bsapi_rd" name="rate_default" min="1" max="10000" value="', (int) $v('bsapi_rate_default', 60), '"></dd>
				<dt><label for="bsapi_rp">', $txt['bsapi_set_rate_public'], '</label></dt><dd><input type="number" id="bsapi_rp" name="rate_public" min="1" max="10000" value="', (int) $v('bsapi_rate_public', 30), '"></dd>
				<dt><label for="bsapi_mk">', $txt['bsapi_set_member_keys'], '</label></dt><dd><input type="checkbox" id="bsapi_mk" name="member_keys" value="1"', $v('bsapi_member_keys') ? ' checked' : '', '></dd>
				<dt><label for="bsapi_mg">', $txt['bsapi_set_member_groups'], '</label><br><span class="smalltext">', $txt['bsapi_set_member_groups_help'], '</span></dt><dd><select id="bsapi_mg" name="member_groups[]" multiple size="6">';
	foreach ($context['bsapi_groups'] as $id => $name)
		echo '<option value="', $id, '"', in_array($id, $groups, true) ? ' selected' : '', '>', template_bsapi_name($name), '</option>';
	echo '</select></dd>
				<dt><label for="bsapi_mx">', $txt['bsapi_set_max_keys'], '</label></dt><dd><input type="number" id="bsapi_mx" name="max_keys" min="1" max="50" value="', (int) $v('bsapi_max_keys', 5), '"></dd>
				<dt><label for="bsapi_cors">', $txt['bsapi_set_cors'], '</label><br><span class="smalltext">', $txt['bsapi_set_cors_help'], '</span></dt><dd><textarea id="bsapi_cors" name="cors" rows="3" cols="50" placeholder="https://app.example.com">', template_bsapi_e($v('bsapi_cors')), '</textarea></dd>
				<dt><label for="bsapi_pb">', $txt['bsapi_set_pretty'], '</label><br><span class="smalltext">', $txt['bsapi_set_pretty_help'], '</span></dt><dd><input type="url" id="bsapi_pb" name="pretty_base" size="50" placeholder="https://example.com/api" value="', template_bsapi_e($v('bsapi_pretty_base')), '"></dd>
			</dl>
			<button class="button floatnone" name="save" value="1">', $txt['bsapi_save'], '</button>
			', template_bsapi_token(), '
		</form>
	</div>';
}

function template_bsapi_profile()
{
	global $context, $txt;
	template_bsapi_css();
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_profile_title'], '</h3></div>
	<p class="information">', $txt['bsapi_profile_help'], '<br><code>', template_bsapi_e($context['bsapi_base']), 'v1</code></p>';
	template_bsapi_messages();
	template_bsapi_new_token();
	echo '
	<div class="windowbg">';
	template_bsapi_key_rows($context['bsapi_keys'], $context['bsapi_url'], false);
	echo '
	</div>
	<div class="cat_bar"><h3 class="catbg">', $txt['bsapi_create_key'], '</h3></div>
	<div class="windowbg">
		<form method="post" action="', template_bsapi_e($context['bsapi_url']), '">
			<dl class="settings">
				<dt><label for="bsapi_pname">', $txt['bsapi_key_name'], '</label><br><span class="smalltext">', $txt['bsapi_key_name_help'], '</span></dt><dd><input type="text" id="bsapi_pname" name="name" maxlength="80" size="40" required value="', template_bsapi_e(template_bsapi_typed('create', 'name')), '"></dd>
				<dt><label for="bsapi_pdays">', $txt['bsapi_expires'], '</label></dt><dd><select id="bsapi_pdays" name="days">';
	foreach (array(30, 90, 365, 0) as $d)
		echo '<option value="', $d, '"', $d === (int) template_bsapi_typed('create', 'days', 90) ? ' selected' : '', '>', $d ? sprintf($txt['bsapi_days_n'], $d) : $txt['bsapi_never'], '</option>';
	echo '</select></dd>
				<dt>', $txt['bsapi_scopes'], '</dt><dd>';
	template_bsapi_scope_boxes($context['bsapi_scopes'], (array) template_bsapi_typed('create', 'scopes', array('read')));
	echo '</dd>
			</dl>
			<button class="button floatnone" name="create" value="1">', $txt['bsapi_create_key'], '</button>
			', template_bsapi_token(), '
		</form>
	</div>';
}
