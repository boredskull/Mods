<?php
/**
 * Auto Timezone - templates
 *
 * @package AutoTimezone
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0
 */

/**
 * Profile > Modify Profile > Auto Timezone
 */
function template_atz_profile()
{
	global $context, $txt, $scripturl;

	$atz = $context['atz'];

	if ($atz['saved_ok'])
		echo '
	<div class="infobox">', $txt['atz_saved'], '</div>';

	echo '
	<form action="', $atz['url'], '" method="post" accept-charset="', $context['character_set'], '" id="atz_form">
		<div class="cat_bar">
			<h3 class="catbg profile_hd">', $txt['atz_title'], '</h3>
		</div>
		<p class="information">', $atz['is_owner'] ? $txt['atz_profile_desc'] : sprintf($txt['atz_profile_desc_other'], $atz['name']), '</p>
		<div class="windowbg atz_panel">
			<div class="atz_cards">
				<div class="atz_card', $atz['active'] ? '' : ' atz_card_live', '">
					<span class="atz_card_label">', $txt['atz_saved_zone'], '</span>
					<strong class="atz_zone">', atz_h($atz['saved']), '</strong>
					<span class="atz_clock" data-atz-clock="', atz_h($atz['saved']), '">', atz_local_time($atz['saved']), '</span>
					<a href="', $atz['theme_url'], '" class="atz_small">', $txt['atz_change_saved'], '</a>
				</div>';

	if ($atz['is_owner'])
		echo '
				<div class="atz_card', $atz['active'] ? ' atz_card_live' : '', '">
					<span class="atz_card_label">', $txt['atz_detected_zone'], '</span>
					<strong class="atz_zone" id="atz_detected_name">', $atz['detected'] !== '' ? atz_h($atz['detected']) : $txt['atz_detecting'], '</strong>
					<span class="atz_clock" id="atz_detected_clock"', $atz['detected'] !== '' ? ' data-atz-clock="' . atz_h($atz['detected']) . '"' : '', '>', $atz['detected'] !== '' ? atz_local_time($atz['detected']) : '&nbsp;', '</span>
					<span class="atz_small">', $txt['atz_detected_note'], '</span>
				</div>';

	echo '
			</div>
			<p class="atz_inuse">
				<span class="main_icons ', $atz['active'] ? 'valid' : 'time_online', '"></span> ', sprintf($atz['active'] ? $txt['atz_status_on'] : $txt['atz_status_off'], '<strong>' . atz_h($atz['in_use']) . '</strong>'), '
			</p>
			<fieldset class="atz_modes">
				<legend>', $txt['atz_mode'], '</legend>
				<label><input type="radio" name="atz_mode" value="on"', $atz['choice'] === 'on' ? ' checked' : '', '> <strong>', $txt['atz_mode_on'], '</strong><br><span class="smalltext">', $txt['atz_mode_on_desc'], '</span></label>
				<label><input type="radio" name="atz_mode" value="off"', $atz['choice'] === 'off' ? ' checked' : '', '> <strong>', $txt['atz_mode_off'], '</strong><br><span class="smalltext">', $txt['atz_mode_off_desc'], '</span></label>
				<label><input type="radio" name="atz_mode" value="default"', $atz['choice'] === 'default' ? ' checked' : '', '> <strong>', $txt['atz_mode_default'], '</strong><br><span class="smalltext">', sprintf($txt['atz_mode_default_desc'], $atz['default_on'] ? $txt['atz_mode_on'] : $txt['atz_mode_off']), '</span></label>
			</fieldset>';

	if ($atz['can_copy'])
		echo '
			<label class="atz_copy" id="atz_copy_row"', $atz['differs'] ? '' : ' hidden', '>
				<input type="checkbox" name="atz_copy" value="1"> ', $txt['atz_copy'], '
			</label>';

	echo '
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="hidden" name="', $context['atz_profile_' . $atz['member'] . '_token_var'], '" value="', $context['atz_profile_' . $atz['member'] . '_token'], '">
			<div class="flow_auto">
				<input type="submit" name="atz_save" value="', $txt['save'], '" class="button floatright">
			</div>
		</div>
	</form>';
}

/**
 * Mismatch notice, shown under the header.
 */
function template_atz_notice_above()
{
	global $context, $txt, $scripturl;

	$n = $context['atz_notice'];
	$sc = $context['session_var'] . '=' . $context['session_id'];

	echo '
	<div class="atz_notice noticebox" role="status">
		<div class="atz_notice_text">
			<strong>', $txt['atz_notice_title'], '</strong>
			', sprintf($txt['atz_notice_body'], '<strong>' . atz_h($n['detected']) . '</strong> (' . $n['detected_time'] . ')', '<strong>' . atz_h($n['profile']) . '</strong> (' . $n['profile_time'] . ')'), '
		</div>
		<div class="atz_notice_buttons">
			<a href="', $scripturl, '?action=autotimezone;sa=enable;', $sc, '" class="button active">', $txt['atz_notice_enable'], '</a>
			<a href="', $scripturl, '?action=autotimezone;sa=save;', $sc, '" class="button">', $txt['atz_notice_save'], '</a>
			<a href="', $scripturl, '?action=autotimezone;sa=dismiss;', $sc, '" class="button">', $txt['atz_notice_dismiss'], '</a>
		</div>
	</div>';
}

function template_atz_notice_below()
{
}

/**
 * Escape a zone name for output.
 */
function atz_h($s)
{
	global $smcFunc;

	return $smcFunc['htmlspecialchars']((string) $s, ENT_QUOTES);
}
