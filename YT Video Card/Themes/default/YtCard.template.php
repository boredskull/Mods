<?php
/**
 * Copyright 2026 Bryan "BoredSkull" Deakin
 * SPDX-License-Identifier: ISC
 * Licensed under the ISC License; see license.txt for the full terms.
 */

/**
 * YouTube Video Card - member profile preferences for SMF 2.1.x.
 */
function template_ytcard_preferences()
{
	global $context, $txt;
	$prefs = $context['ytcard_preferences'];
	echo '
	<div class="cat_bar"><h3 class="catbg">', htmlspecialchars($txt['ytcard_profile_title'], ENT_QUOTES, 'UTF-8'), '</h3></div>
	<p class="information">', htmlspecialchars($txt['ytcard_profile_intro'], ENT_QUOTES, 'UTF-8'), '</p>';
	if (!empty($context['ytcard_saved']))
		echo '<div class="infobox">', htmlspecialchars($txt['ytcard_pref_saved'], ENT_QUOTES, 'UTF-8'), '</div>';
	echo '<form method="post" action="', htmlspecialchars($context['ytcard_profile_action'], ENT_QUOTES, 'UTF-8'), '">
	<div class="roundframe"><dl class="settings">';
	foreach (array('description', 'comments', 'avatars', 'stats') as $key)
		echo '<dt><label for="ytcard_', $key, '">',
			htmlspecialchars($txt['ytcard_pref_' . $key], ENT_QUOTES, 'UTF-8'),
			'</label></dt><dd><input type="checkbox" id="ytcard_', $key, '" name="ytcard_', $key,
			'" value="1"', !empty($prefs[$key]) ? ' checked' : '', '></dd>';
	echo '<dt><label for="ytcard_limit">', htmlspecialchars($txt['ytcard_pref_limit'], ENT_QUOTES, 'UTF-8'), '</label></dt>
	<dd><input type="number" id="ytcard_limit" name="ytcard_limit" min="1" max="',
		(int) $context['ytcard_comment_maximum'], '" value="', min((int) $prefs['limit'], (int) $context['ytcard_comment_maximum']),
		'"> <span class="smalltext">',
		sprintf(htmlspecialchars($txt['ytcard_pref_admin_limit'], ENT_QUOTES, 'UTF-8'), (int) $context['ytcard_comment_maximum']),
		'</span></dd></dl>
	<input type="hidden" name="', htmlspecialchars($context['session_var'], ENT_QUOTES, 'UTF-8'), '" value="',
		htmlspecialchars($context['session_id'], ENT_QUOTES, 'UTF-8'), '">
	<input type="hidden" name="', htmlspecialchars($context['ytcard_preferences_token_var'], ENT_QUOTES, 'UTF-8'), '" value="',
		htmlspecialchars($context['ytcard_preferences_token'], ENT_QUOTES, 'UTF-8'), '">
	<button class="button" type="submit" name="ytcard_save_preferences" value="1">', htmlspecialchars($txt['save'], ENT_QUOTES, 'UTF-8'), '</button>
	</div></form>';
}
