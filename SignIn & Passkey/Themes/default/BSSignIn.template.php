<?php
/** BoredSkull Sign-in & Passkeys 1.1.0 templates. ISC licence. */
if (!defined('SMF')) die('No direct access');

function template_bssl_e($s)
{
	return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** A stored name. Emoji come back as codes from databases without utf8mb4. */
function template_bssl_label($s)
{
	return template_bssl_e(BSSL_label($s));
}

function template_bssl_session()
{
	global $context;
	return '<input type="hidden" name="' . template_bssl_e($context['session_var']) . '" value="' . template_bssl_e($context['session_id']) . '">';
}

/** Guest page listing every way to sign in. */
function template_bssl_chooser()
{
	global $context, $txt, $scripturl;
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bssl_signin_title'], '</h3></div>
	<div class="roundframe bssl_chooser">
		<p>', $txt['bssl_chooser_intro'], '</p>
		<div class="bssl_buttons">';
	foreach ($context['bssl_providers'] as $id => $p)
		if ($id !== 'mastodon')
			echo '
			<a class="button floatnone bssl_btn bssl_', $id, '" href="', $scripturl, '?action=sociallogin;sa=go;provider=', $id, '">', BSSL_icon($id), sprintf($txt['bssl_js_continue_with'], template_bssl_e($p['name'])), '</a>';
	if ($context['bssl_passkeys'])
		echo '
			<button type="button" class="button floatnone bssl_btn bssl_passkey" data-bssl-passkey-login>', BSSL_icon('passkey'), $txt['bssl_js_passkey'], '</button>';
	echo '
		</div>
		<p class="bssl_status" role="status" aria-live="polite"></p>';
	if (isset($context['bssl_providers']['mastodon']))
		echo '
		<form class="bssl_fedi" method="get" action="', $scripturl, '">
			<input type="hidden" name="action" value="sociallogin">
			<input type="hidden" name="sa" value="go">
			<input type="hidden" name="provider" value="mastodon">
			<label for="bssl_instance">', $txt['bssl_fedi_label'], '</label>
			<input type="text" id="bssl_instance" name="instance" placeholder="mastodon.social" required autocomplete="off" size="30">
			<button class="button floatnone">', $txt['bssl_js_fediverse'], '</button>
		</form>';
	echo '
		<p class="smalltext">', sprintf($txt['bssl_chooser_password'], $scripturl . '?action=login'), '</p>
	</div>';
}

function template_bssl_message()
{
	global $context, $txt;
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bssl_signin_title'], '</h3></div>
	<div class="roundframe">
		<div class="', !empty($context['bssl_message_error']) ? 'errorbox' : 'infobox', '">', template_bssl_e($context['bssl_message']), '</div>
		<p><a class="button floatnone" href="', $GLOBALS['scripturl'], '?action=sociallogin">', $txt['bssl_try_again'], '</a></p>
	</div>';
}

/** Identity not linked yet. */
function template_bssl_pending()
{
	global $context, $txt, $scripturl;
	$p = $context['bssl_pending'];
	$who = template_bssl_e(!empty($p['handle']) ? $p['handle'] : $p['name']);
	$prov = template_bssl_e(BSSL_provider_name($p['provider']));
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bssl_signin_title'], '</h3></div>
	<div class="roundframe">
		<p>', sprintf($txt['bssl_pending_intro'], $prov, $who), '</p>
		<div class="bssl_choices">
			<div class="windowbg">
				<h4>', $txt['bssl_pending_have'], '</h4>
				<p>', !empty($context['bssl_email_used']) ? '<strong>' . sprintf($txt['bssl_pending_email_used'], template_bssl_e($p['email'])) . '</strong> ' : '', sprintf($txt['bssl_pending_have_help'], $prov), '</p>
				<a class="button floatnone" href="', $scripturl, '?action=login">', $txt['bssl_pending_signin'], '</a>
			</div>';
	if ($context['bssl_signup_open'])
		echo '
			<div class="windowbg">
				<h4>', $txt['bssl_pending_new'], '</h4>
				<p>', sprintf($txt['bssl_pending_new_help'], $prov), '</p>
				<a class="button floatnone" href="', $scripturl, '?action=sociallogin;sa=signup">', $txt['bssl_pending_create'], '</a>
			</div>';
	echo '
		</div>
		<p class="smalltext">', $txt['bssl_pending_expires'], '</p>
	</div>';
}

function template_bssl_confirm()
{
	global $context, $txt, $scripturl;
	$p = $context['bssl_pending'];
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bssl_confirm_title'], '</h3></div>
	<div class="roundframe">
		<p>', sprintf($txt['bssl_confirm_text'], template_bssl_e(BSSL_provider_name($p['provider'])), template_bssl_e(!empty($p['handle']) ? $p['handle'] : $p['name']), template_bssl_e($GLOBALS['user_info']['name'])), '</p>
		<form method="post" action="', $scripturl, '?action=sociallogin;sa=confirm">
			<button class="button floatnone" name="link" value="1">', $txt['bssl_confirm_yes'], '</button>
			<button class="button floatnone" name="cancel" value="1">', $txt['bssl_confirm_no'], '</button>
			', template_bssl_session(), '
		</form>
	</div>';
}

function template_bssl_signup()
{
	global $context, $txt, $scripturl;
	$p = $context['bssl_pending'];
	$f = $context['bssl_form'];
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bssl_signup_title'], '</h3></div>
	<div class="roundframe">';
	if ($context['bssl_errors'])
	{
		echo '<div class="errorbox"><ul>';
		foreach ($context['bssl_errors'] as $err)
			echo '<li>', template_bssl_e(html_entity_decode(strip_tags($err), ENT_QUOTES | ENT_HTML5, 'UTF-8')), '</li>';
		echo '</ul></div>';
	}
	echo '
		<p>', sprintf($txt['bssl_signup_intro'], template_bssl_e(BSSL_provider_name($p['provider']))), '</p>
		<form method="post" action="', $scripturl, '?action=sociallogin;sa=signup">
			<dl class="register_form">
				<dt><label for="bssl_user"><strong>', $txt['bssl_signup_username'], '</strong></label></dt>
				<dd><input type="text" id="bssl_user" name="username" maxlength="25" size="30" required value="', template_bssl_e($f['username']), '"></dd>
				<dt><label for="bssl_email"><strong>', $txt['bssl_signup_email'], '</strong></label><br><span class="smalltext">', !empty($context['bssl_email_locked']) ? sprintf($txt['bssl_signup_email_locked'], template_bssl_e(BSSL_provider_name($p['provider']))) : ($p['verified'] ? $txt['bssl_signup_email_verified'] : $txt['bssl_signup_email_check']), '</span></dt>';
	if (!empty($context['bssl_email_locked']))
		echo '
				<dd><input type="email" id="bssl_email" maxlength="255" size="30" readonly disabled value="', template_bssl_e($p['email']), '"></dd>';
	else
		echo '
				<dd><input type="email" id="bssl_email" name="email" maxlength="255" size="30" required value="', template_bssl_e($f['email']), '"></dd>';
	// The profile fields the forum asks for on its own form.
	if (!empty($context['custom_fields']))
		foreach ($context['custom_fields'] as $field)
			echo '
				<dt><strong>', $field['name'], $field['show_reg'] > 1 ? ' *' : '', '</strong><br><span class="smalltext">', $field['desc'], '</span></dt>
				<dd>', $field['input_html'], '</dd>';
	echo '
			</dl>';
	if ($context['bssl_agreement'])
		echo '
			<p><label><input type="checkbox" name="agree" value="1"', !empty($_POST['agree']) ? ' checked' : '', '> ', sprintf($txt['bssl_signup_agree'], $scripturl . '?action=agreement'), '</label></p>';
	if ($context['bssl_policy'])
		echo '
			<p><label><input type="checkbox" name="policy" value="1"', !empty($_POST['policy']) ? ' checked' : '', '> ', sprintf($txt['bssl_signup_policy'], $scripturl . '?action=agreement'), '</label></p>';
	if ($context['bssl_coppa'])
		echo '
			<p><label><input type="checkbox" name="age" value="1"', !empty($_POST['age']) ? ' checked' : '', '> ', sprintf($txt['bssl_signup_age'], (int) $context['bssl_coppa']), '</label></p>';
	echo '
			<button class="button floatnone">', $txt['bssl_signup_submit'], '</button>
			', template_bssl_session(), '
		</form>
	</div>';
}

/** Profile: Sign-in methods. */
function template_bssl_profile()
{
	global $context, $txt, $scripturl;
	$m = $context['bssl_methods'];
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bssl_profile_title'], '</h3></div>
	<p class="information">', $txt['bssl_profile_intro'], '</p>';
	if ($context['bssl_linked'] !== '')
		echo '<div class="infobox">', sprintf($txt['bssl_linked_ok'], template_bssl_e($context['bssl_linked'])), '</div>';
	if (isset($_GET['done']))
		echo '<div class="infobox">', $txt['bssl_saved'], '</div>';
	if ($context['bssl_error'] !== '')
		echo '<div class="errorbox">', template_bssl_e($context['bssl_error']), '</div>';

	if ($context['bssl_social_only'])
		echo '<div class="noticebox">', sprintf($txt['bssl_no_password'], $scripturl . '?action=reminder'), '</div>';

	echo '
	<div class="title_bar"><h4 class="titlebg">', $txt['bssl_linked_accounts'], '</h4></div>
	<div class="windowbg">';
	if (!$m['links'])
		echo '<p>', $txt['bssl_no_links'], '</p>';
	else
	{
		echo '<table class="table_grid"><tbody>';
		foreach ($m['links'] as $l)
			echo '
			<tr class="windowbg">
				<td><strong>', BSSL_icon($l['provider']), ' ', template_bssl_e(BSSL_provider_name($l['provider'])), '</strong>', BSSL_provider_enabled($l['provider']) ? '' : ' <span class="smalltext">(' . $txt['bssl_method_off'] . ')</span>', '<br><span class="smalltext">', template_bssl_label($l['display_name']), '</span></td>
				<td class="smalltext">', $txt['bssl_linked_on'], ' ', timeformat((int) $l['linked_at']), '<br>', $txt['bssl_last_signin'], ' ', (int) $l['last_login'] ? timeformat((int) $l['last_login']) : $txt['bssl_never'], '</td>
				<td><form method="post" action="', template_bssl_e($context['bssl_url']), '"><button class="button floatnone" name="unlink" value="', (int) $l['id_link'], '">', $txt['bssl_unlink'], '</button>', template_bssl_session(), '</form></td>
			</tr>';
		echo '</tbody></table>';
	}
	$can = array_diff_key($context['bssl_providers'], $m['links']);
	if ($can)
	{
		echo '<p><strong>', $txt['bssl_link_more'], '</strong></p><div class="bssl_buttons">';
		foreach ($can as $id => $p)
		{
			echo '<form method="post" action="', $scripturl, '?action=sociallogin;sa=link" class="bssl_inline">';
			if ($id === 'mastodon')
				echo '<label for="bssl_li">', $txt['bssl_fedi_label'], '</label> <input type="text" id="bssl_li" name="instance" placeholder="mastodon.social" required size="22"> ';
			echo '<button class="button floatnone bssl_btn bssl_', $id, '" name="provider" value="', $id, '">', BSSL_icon($id), sprintf($txt['bssl_link_with'], template_bssl_e($p['name'])), '</button>', template_bssl_session(), '</form>';
		}
		echo '</div>';
	}
	echo '
	</div>';

	if ($context['bssl_passkeys'])
	{
		echo '
	<div class="title_bar"><h4 class="titlebg">', $txt['bssl_passkeys'], '</h4></div>
	<div class="windowbg">
		<p class="smalltext">', $txt['bssl_passkeys_intro'], '</p>';
		if ($m['passkeys'])
		{
			echo '<table class="table_grid"><tbody>';
			foreach ($m['passkeys'] as $k)
			{
				$where = BSWA_authenticator_name(isset($k['aaguid']) ? $k['aaguid'] : '');
				echo '
			<tr class="windowbg">
				<td><form method="post" action="', template_bssl_e($context['bssl_url']), '" class="bssl_inline"><input type="text" name="pk_name[', (int) $k['id_passkey'], ']" maxlength="60" size="22" value="', template_bssl_label($k['name']), '" aria-label="', $txt['bssl_passkey_name'], '"> <button class="button floatnone" name="rename_passkey" value="', (int) $k['id_passkey'], '">', $txt['bssl_rename'], '</button>', template_bssl_session(), '</form>', $where !== '' && $where !== $k['name'] ? '<span class="smalltext">' . template_bssl_e($where) . '</span>' : '', '</td>
				<td class="smalltext">', $txt['bssl_added_on'], ' ', timeformat((int) $k['created_at']), '<br>', $txt['bssl_last_signin'], ' ', (int) $k['last_used'] ? timeformat((int) $k['last_used']) : $txt['bssl_never'], '</td>
				<td><form method="post" action="', template_bssl_e($context['bssl_url']), '"><button class="button floatnone" name="remove_passkey" value="', (int) $k['id_passkey'], '">', $txt['bssl_remove'], '</button>', template_bssl_session(), '</form></td>
			</tr>';
			}
			echo '</tbody></table>';
		}
		else
			echo '<p>', $txt['bssl_no_passkeys'], '</p>';
		echo '
		<div class="bssl_add_passkey">
			<label for="bssl_pkname">', $txt['bssl_passkey_name'], '</label>
			<input type="text" id="bssl_pkname" maxlength="60" size="24" placeholder="', $txt['bssl_passkey_name_eg'], '">
			<button type="button" class="button floatnone" data-bssl-passkey-add data-name-input="bssl_pkname">', $txt['bssl_add_passkey'], '</button>
			<span class="bssl_status" role="status" aria-live="polite"></span>
		</div>
	</div>';
	}
}

/* ------------------------------------------------------------------------
 * Admin
 * --------------------------------------------------------------------- */

function template_bssl_admin()
{
	global $context, $txt;
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bssl_title'], '</h3></div>
	<div class="roundframe">
		<div class="buttonlist floatleft">';
	foreach ($context['bssl_tabs'] as $t)
		echo '<a class="button floatnone', $t === $context['bssl_tab'] ? ' active' : '', '" href="', template_bssl_e($context['bssl_url']), ';tab=', $t, '">', $txt['bssl_tab_' . $t], '</a>';
	echo '</div>
		<br class="clear">
	</div>';
	if ($context['bssl_error'] !== '')
		echo '<div class="errorbox">', template_bssl_e($context['bssl_error']), '</div>';
	elseif (isset($_GET['saved']))
		echo '<div class="infobox">', $txt['bssl_saved'], '</div>';
	call_user_func('template_bssl_admin_' . $context['bssl_tab']);
}

function template_bssl_admin_providers()
{
	global $context, $txt, $modSettings, $scripturl;
	$form = isset($context['bssl_form']) ? $context['bssl_form'] : null;
	$val = function ($id, $key) use ($form, $modSettings) {
		if ($form !== null)
			return isset($form['p'][$id][$key]) && is_string($form['p'][$id][$key]) ? $form['p'][$id][$key] : '';
		return isset($modSettings['bssl_' . $id . '_' . $key]) ? $modSettings['bssl_' . $id . '_' . $key] : '';
	};
	$top = function ($key, $setting) use ($form, $modSettings) {
		if ($form !== null)
			return isset($form[$key]) && is_string($form[$key]) ? $form[$key] : '';
		return isset($modSettings[$setting]) ? $modSettings[$setting] : '';
	};
	if (!empty($context['bssl_test']))
	{
		$i = $context['bssl_test']['identity'];
		$name = template_bssl_label(BSSL_provider_name($context['bssl_test']['provider']));
		if ($i)
			echo '<div class="infobox">', sprintf($txt['bssl_test_ok'], $name, template_bssl_e(!empty($i['handle']) ? $i['handle'] : $i['name']), $i['email'] === '' ? $txt['bssl_test_no_email'] : sprintf($i['verified'] ? $txt['bssl_test_email'] : $txt['bssl_test_email_not'], template_bssl_e($i['email']))), '</div>';
		else
			echo '<div class="errorbox">', sprintf($txt['bssl_test_fail'], $name), '</div>';
	}
	echo '
	<form method="post" action="', template_bssl_e($context['bssl_url']), ';tab=providers">
		', '<button class="bssl_first" name="save" value="1" tabindex="-1" aria-hidden="true" style="position: absolute; left: -9999px;">', $txt['bssl_save'], '</button>';
	foreach ($context['bssl_all_providers'] as $id => $p)
	{
		$on = $val($id, 'enabled');
		$works = BSSL_provider_enabled($id);
		echo '
		<details class="bssl_provider"', $on && !$works || !empty($context['bssl_test']) && $context['bssl_test']['provider'] === $id || $form !== null && $on ? ' open' : '', '>
		<summary>', BSSL_icon($id), template_bssl_label($p['name']), $works ? '<span class="bssl_on">' . $txt['bssl_provider_on'] . ' &#10003;</span>' : '', '</summary>
		<div class="windowbg">
			<p class="smalltext">', $txt['bssl_setup_' . $id], '</p>', $on && !$works && $form === null && !empty($modSettings['bssl_enabled']) ? '
			<div class="noticebox">' . $txt['bssl_provider_incomplete'] . '</div>' : '', '
			<dl class="settings">
				<dt><label for="bssl_on_', $id, '">', $txt['bssl_provider_enabled'], '</label></dt>
				<dd><input type="checkbox" id="bssl_on_', $id, '" name="p[', $id, '][enabled]" value="1"', $on ? ' checked' : '', '></dd>';
		if (empty($p['dynamic']))
		{
			$has_secret = !empty($modSettings['bssl_' . $id . '_secret']);
			if (!empty($p['custom']))
				echo '
				<dt><label for="bssl_oidc_name">', $txt['bssl_oidc_name'], '</label></dt>
				<dd><input type="text" id="bssl_oidc_name" name="oidc_name" size="30" maxlength="40" placeholder="', $txt['bssl_oidc_name_eg'], '" value="', template_bssl_label($top('oidc_name', 'bssl_oidc_name')), '"></dd>
				<dt><label for="bssl_oidc_issuer">', $txt['bssl_oidc_issuer'], '</label><br><span class="smalltext">', $txt['bssl_oidc_issuer_help'], '</span></dt>
				<dd><input type="url" id="bssl_oidc_issuer" name="oidc_issuer" size="50" placeholder="https://login.example.com" value="', template_bssl_e($top('oidc_issuer', 'bssl_oidc_issuer')), '"></dd>';
			echo '
				<dt>', $txt['bssl_callback'], '<br><span class="smalltext">', !empty($p['clean_callback']) ? $txt['bssl_callback_clean_help'] : $txt['bssl_callback_help'], '</span></dt>
				<dd><input type="text" readonly size="60" value="', template_bssl_e(BSSL_callback_url($id)), '" onfocus="this.select()" aria-label="', $txt['bssl_callback'], '"></dd>
				<dt><label for="bssl_id_', $id, '">', !empty($p['client_key']) ? $txt['bssl_client_key'] : $txt['bssl_client_id'], '</label></dt>
				<dd><input type="text" id="bssl_id_', $id, '" name="p[', $id, '][id]" size="50" maxlength="255" autocomplete="off" value="', template_bssl_e($val($id, 'id')), '"></dd>
				<dt><label for="bssl_sec_', $id, '">', $txt['bssl_client_secret'], '</label><br><span class="smalltext">', $has_secret ? $txt['bssl_secret_set'] : $txt['bssl_secret_unset'], '</span></dt>
				<dd><input type="password" id="bssl_sec_', $id, '" name="p[', $id, '][secret]" size="50" maxlength="255" autocomplete="new-password">', $has_secret ? ' <label><input type="checkbox" name="p[' . $id . '][clear]" value="1"> ' . $txt['bssl_clear_secret'] . '</label>' : '', '</dd>';
			if ($p['setup'] !== '')
				echo '
				<dt>', $txt['bssl_setup_page'], '</dt>
				<dd><a href="', template_bssl_e($p['setup']), '" target="_blank" rel="noopener">', template_bssl_e(parse_url($p['setup'], PHP_URL_HOST)), '</a></dd>';
			if ($works)
				echo '
				<dt>', $txt['bssl_test'], '<br><span class="smalltext">', $txt['bssl_test_help'], '</span></dt>
				<dd><a class="button floatnone" href="', $scripturl, '?action=sociallogin;sa=test;provider=', $id, ';', $context['session_var'], '=', $context['session_id'], '">', $txt['bssl_test'], '</a></dd>';
		}
		else
		{
			echo '
				<dt><label for="bssl_allow">', $txt['bssl_fedi_allow'], '</label><br><span class="smalltext">', $txt['bssl_fedi_allow_help'], '</span></dt>
				<dd><textarea id="bssl_allow" name="mastodon_allow" rows="4" cols="40">', template_bssl_e($top('mastodon_allow', 'bssl_mastodon_allow')), '</textarea></dd>
				<dt>', $txt['bssl_fedi_known'], '<br><span class="smalltext">', $txt['bssl_fedi_known_help'], '</span></dt>
				<dd>';
			if (!$context['bssl_instances'])
				echo $txt['bssl_none_yet'];
			foreach ($context['bssl_instances'] as $in)
				echo '<div>', template_bssl_e($in['domain']), ' <button class="button floatnone" name="forget_instance" value="', template_bssl_e($in['domain']), '">', $txt['bssl_forget'], '</button></div>';
			echo '</dd>';
		}
		echo '
			</dl>
		</div>
		</details>';
	}
	echo '
		<div class="windowbg"><button class="button floatnone" name="save" value="1">', $txt['bssl_save'], '</button></div>
		', template_bssl_session(), '
	</form>';
}

function template_bssl_admin_settings()
{
	global $context, $txt, $modSettings;
	$typed = isset($context['bssl_form']) ? $context['bssl_form'] : null;
	$v = function ($k, $d = 0) use ($modSettings, $typed) {
		if ($typed !== null)
			return isset($typed[substr($k, 5)]) && is_string($typed[substr($k, 5)]) ? $typed[substr($k, 5)] : '';
		return isset($modSettings[$k]) ? $modSettings[$k] : $d;
	};
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bssl_tab_settings'], '</h3></div>
	<div class="windowbg">', stripos($GLOBALS['boardurl'], 'https://') === 0 ? '' : '
		<div class="noticebox">' . $txt['bssl_need_https'] . '</div>', '
		<form method="post" action="', template_bssl_e($context['bssl_url']), ';tab=settings">
			<dl class="settings">
				<dt><label for="bssl_en">', $txt['bssl_set_enabled'], '</label></dt><dd><input type="checkbox" id="bssl_en" name="enabled" value="1"', $v('bssl_enabled') ? ' checked' : '', '></dd>
				<dt><label for="bssl_su">', $txt['bssl_set_signup'], '</label><br><span class="smalltext">', $txt['bssl_set_signup_help'], '</span></dt><dd><input type="checkbox" id="bssl_su" name="signup" value="1"', $v('bssl_signup') ? ' checked' : '', '></dd>
				<dt><label for="bssl_sa">', $txt['bssl_set_approval'], '</label></dt><dd><input type="checkbox" id="bssl_sa" name="signup_approval" value="1"', $v('bssl_signup_approval') ? ' checked' : '', '></dd>
				<dt><label for="bssl_le">', $txt['bssl_set_lock_email'], '</label><br><span class="smalltext">', $txt['bssl_set_lock_email_help'], '</span></dt><dd><input type="checkbox" id="bssl_le" name="lock_email" value="1"', $v('bssl_lock_email', 1) ? ' checked' : '', '></dd>
				<dt><label for="bssl_pk">', $txt['bssl_set_passkeys'], '</label><br><span class="smalltext">', $txt['bssl_set_passkeys_help'], '</span></dt><dd><input type="checkbox" id="bssl_pk" name="passkeys" value="1"', $v('bssl_passkeys') ? ' checked' : '', '></dd>
				<dt><label for="bssl_af">', $txt['bssl_set_autofill'], '</label><br><span class="smalltext">', $txt['bssl_set_autofill_help'], '</span></dt><dd><input type="checkbox" id="bssl_af" name="autofill" value="1"', $v('bssl_autofill') ? ' checked' : '', '></dd>
				<dt><label for="bssl_nt">', $txt['bssl_set_notify'], '</label><br><span class="smalltext">', $txt['bssl_set_notify_help'], '</span></dt><dd><input type="checkbox" id="bssl_nt" name="notify" value="1"', $v('bssl_notify') ? ' checked' : '', '></dd>
				<dt><label for="bssl_mx">', $txt['bssl_set_max_passkeys'], '</label></dt><dd><input type="number" id="bssl_mx" name="max_passkeys" min="1" max="50" value="', (int) $v('bssl_max_passkeys', 10), '"></dd>
				<dt><label for="bssl_rp">', $txt['bssl_set_rp'], '</label><br><span class="smalltext">', $txt['bssl_set_rp_help'], '</span></dt><dd><input type="text" id="bssl_rp" name="rp_id" size="30" value="', template_bssl_e($v('bssl_rp_id', '')), '" placeholder="', template_bssl_e(parse_url($GLOBALS['boardurl'], PHP_URL_HOST)), '"></dd>
			</dl>
			<button class="button floatnone" name="save" value="1">', $txt['bssl_save'], '</button>
			', template_bssl_session(), '
		</form>
	</div>';
}

function template_bssl_admin_accounts()
{
	global $context, $txt, $scripturl;
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bssl_tab_accounts'], '</h3></div>
	<div class="windowbg">
		<p>';
	$parts = array();
	foreach (BSSL_providers() as $id => $p)
		$parts[] = template_bssl_e($p['name']) . ': ' . (isset($context['bssl_counts'][$id]) ? (int) $context['bssl_counts'][$id] : 0);
	$parts[] = $txt['bssl_passkeys'] . ': ' . (int) $context['bssl_counts']['passkeys'];
	echo implode(' &middot; ', $parts), '</p>
		<form method="get" action="', $scripturl, '">
			<input type="hidden" name="action" value="admin"><input type="hidden" name="area" value="modsettings"><input type="hidden" name="sa" value="bssl"><input type="hidden" name="tab" value="accounts">
			<label for="bssl_find">', $txt['bssl_find_member'], '</label> <input type="text" id="bssl_find" name="u" size="24" value="', template_bssl_e($context['bssl_find']), '"> <button class="button floatnone">', $txt['bssl_find'], '</button>
		</form>';
	if (empty($context['bssl_member']) && $context['bssl_find'] !== '')
		echo '<p class="noticebox">', $txt['bssl_not_found'], '</p>';
	if (!empty($context['bssl_member']))
	{
		$mem = $context['bssl_member'];
		$m = $context['bssl_methods'];
		echo '<h4>', template_bssl_e(un_htmlspecialchars($mem['real_name'])), ' (#', (int) $mem['id_member'], ')</h4>';
		if (!$m['links'] && !$m['passkeys'])
			echo '<p>', $txt['bssl_no_methods'], '</p>';
		echo '<form method="post" action="', template_bssl_e($context['bssl_url']), ';tab=accounts"><ul>';
		foreach ($m['links'] as $l)
			echo '<li>', template_bssl_e(BSSL_provider_name($l['provider'])), ': ', template_bssl_label($l['display_name']), ' <button class="button floatnone" name="unlink" value="', (int) $l['id_link'], '">', $txt['bssl_unlink'], '</button></li>';
		foreach ($m['passkeys'] as $k)
			echo '<li>', $txt['bssl_passkey'], ': ', template_bssl_label($k['name']), ' <button class="button floatnone" name="remove_passkey" value="', (int) $k['id_passkey'], '">', $txt['bssl_remove'], '</button></li>';
		echo '</ul><input type="hidden" name="member" value="', (int) $mem['id_member'], '">', template_bssl_session(), '</form>';
	}
	echo '
	</div>
	<div class="cat_bar"><h3 class="catbg">', $txt['bssl_recent_links'], '</h3></div>
	<div class="windowbg">';
	if (!$context['bssl_recent'])
		echo '<p>', $txt['bssl_none_yet'], '</p>';
	else
	{
		echo '<table class="table_grid"><thead><tr class="title_bar"><th>', $txt['bssl_member'], '</th><th>', $txt['bssl_provider'], '</th><th>', $txt['bssl_linked_on'], '</th><th>', $txt['bssl_last_signin'], '</th></tr></thead><tbody>';
		foreach ($context['bssl_recent'] as $r)
			echo '<tr class="windowbg"><td><a href="', template_bssl_e($context['bssl_url']), ';tab=accounts;u=', (int) $r['id_member'], '">', template_bssl_e(un_htmlspecialchars((string) $r['real_name'])), '</a></td><td>', template_bssl_e(BSSL_provider_name($r['provider'])), ': ', template_bssl_label($r['display_name']), '</td><td>', timeformat((int) $r['linked_at']), '</td><td>', (int) $r['last_login'] ? timeformat((int) $r['last_login']) : $txt['bssl_never'], '</td></tr>';
		echo '</tbody></table>';
	}
	echo '
	</div>';
}

function template_bssl_admin_log()
{
	global $context, $txt;
	echo '
	<div class="cat_bar"><h3 class="catbg">', $txt['bssl_tab_log'], '</h3></div>
	<div class="windowbg">';
	if (!$context['bssl_log'])
		echo '<p>', $txt['bssl_none_yet'], '</p>';
	else
	{
		echo '<table class="table_grid"><thead><tr class="title_bar"><th>', $txt['bssl_time'], '</th><th>', $txt['bssl_member'], '</th><th>', $txt['bssl_event'], '</th><th>', $txt['bssl_detail'], '</th><th>IP</th></tr></thead><tbody>';
		foreach ($context['bssl_log'] as $l)
			echo '<tr class="windowbg"><td>', timeformat((int) $l['logged_at']), '</td><td>', (int) $l['id_member'] ? template_bssl_label(un_htmlspecialchars((string) $l['real_name'])) . ' #' . (int) $l['id_member'] : '', '</td><td>', isset($txt['bssl_ev_' . $l['event']]) ? $txt['bssl_ev_' . $l['event']] : template_bssl_e($l['event']), '</td><td>', template_bssl_label($l['detail']), '</td><td>', template_bssl_e($l['ip']), '</td></tr>';
		echo '</tbody></table>';
	}
	echo '
	</div>';
}
