<?php
/**
 * Auto Timezone 1.1.0 - templates
 *
 * @package AutoTimezone
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

/** One clock card. */
function template_atz_card($zone, $label, $live, $id, $foot)
{
	global $txt;

	echo '
				<div class="atz_card', $live ? ' atz_card_live' : '', '">
					<span class="atz_card_label">', $label, '</span>
					<strong class="atz_zone"', $id ? ' id="atz_detected_name"' : '', '>', $zone !== '' ? atz_name($zone) : $txt['atz_detecting'], '</strong>
					<span class="atz_clock"', $id ? ' id="atz_detected_clock"' : '', $zone !== '' ? ' data-atz-clock="' . htmlspecialchars($zone, ENT_QUOTES) . '"' : '', '>', $zone !== '' ? timeformat(time(), false, $zone) : '&nbsp;', '</span>
					<span class="atz_small">', $foot, '</span>
				</div>';
}

/** Profile > Modify Profile > Auto Timezone */
function template_atz_profile()
{
	global $context, $txt;

	$atz = $context['atz'];
	if ($atz['done'])
		echo '
	<div class="infobox">', $txt['atz_saved'], '</div>';

	echo '
	<form action="', $atz['url'], '" method="post" accept-charset="', $context['character_set'], '" id="atz_form">
		<div class="cat_bar">
			<h3 class="catbg profile_hd">', $txt['atz_title'], '</h3>
		</div>
		<p class="information">', $atz['is_owner'] ? $txt['atz_profile_desc'] : sprintf($txt['atz_profile_desc_other'], $atz['name']), '</p>
		<div class="windowbg atz_panel">
			<div class="atz_cards">';
	template_atz_card($atz['saved'], $txt['atz_saved_zone'], !$atz['active'], false, '<a href="' . $atz['theme_url'] . '">' . $txt['atz_change_saved'] . '</a>');
	if ($atz['is_owner'])
		template_atz_card($atz['detected'], $txt['atz_detected_zone'], $atz['active'], true, $txt['atz_detected_note']);
	echo '
			</div>
			<p class="atz_inuse">
				<span class="main_icons ', $atz['active'] ? 'valid' : 'time_online', '"></span> ',
		$atz['active'] && !$atz['is_owner'] ? $txt['atz_status_on_other'] : sprintf($txt[$atz['active'] ? 'atz_status_on' : 'atz_status_off'], '<strong>' . atz_name($atz['active'] && $atz['detected'] !== '' ? $atz['detected'] : $atz['saved']) . '</strong>'), '
			</p>
			<fieldset class="atz_modes">
				<legend>', $txt['atz_mode'], '</legend>';
	foreach (array('on', 'off', 'default') as $mode)
		echo '
				<label><input type="radio" name="atz_mode" value="', $mode, '"', $atz['choice'] === $mode ? ' checked' : '', '> <span><strong>', $txt['atz_mode_' . $mode], '</strong><span class="smalltext">',
			$mode === 'default' ? sprintf($txt['atz_mode_default_desc'], $txt[$atz['default_on'] ? 'atz_mode_on' : 'atz_mode_off']) : $txt['atz_mode_' . $mode . '_desc'], '</span></span></label>';
	echo '
			</fieldset>';
	if ($atz['is_owner'])
		echo '
			<label class="atz_copy"', $atz['differs'] ? '' : ' hidden', '><input type="checkbox" name="atz_copy" value="1"> ', $txt['atz_copy'], '</label>';
	echo '
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<input type="hidden" name="', $context['atz_profile_' . $atz['member'] . '_token_var'], '" value="', $context['atz_profile_' . $atz['member'] . '_token'], '">
			<div class="flow_auto">
				<input type="submit" name="atz_save" value="', $txt['save'], '" class="button floatright">
			</div>
		</div>
	</form>';
}

/** "Your clock looks different", shown under the header. */
function template_atz_notice_above()
{
	global $context, $txt, $scripturl;

	$n = $context['atz_notice'];
	$url = function ($sa) use ($scripturl, $context)
	{
		return $scripturl . '?action=autotimezone;sa=' . $sa . ';' . $context['session_var'] . '=' . $context['session_id'];
	};
	$zone = function ($z)
	{
		return '<strong>' . atz_name($z) . '</strong> (' . timeformat(time(), false, $z) . ')';
	};
	echo '
	<div class="atz_notice noticebox" role="status" id="atz_notice">
		<div class="atz_notice_text">
			<strong>', $txt['atz_notice_title'], '</strong>
			', sprintf($txt['atz_notice_body'], $zone($n['detected']), $zone($n['profile'])), '
		</div>
		<div class="atz_notice_buttons">
			<a href="', $url('enable'), '" class="button active" title="', $txt['atz_notice_enable_tip'], '">', $txt['atz_notice_enable'], '</a>', $n['can_save'] ? '
			<a href="' . $url('save') . '" class="button" title="' . $txt['atz_notice_save_tip'] . '">' . $txt['atz_notice_save'] . '</a>' : '', '
			<a href="', $url('dismiss'), '" class="button" id="atz_dismiss" data-zone="', htmlspecialchars($n['detected'], ENT_QUOTES), '">', $txt['atz_notice_dismiss'], '</a>
		</div>
	</div>';
}

function template_atz_notice_below()
{
}
