<?php
/**
 * Rounded Avatars for SMF 2.1
 * The live preview on the settings page.
 *
 * @package RoundedAvatars
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC (see license.txt)
 *
 * @version 1.0.1
 */

/**
 * The live preview, with a slider and a few ready-made shapes.
 * rounded_avatars.js does the moving parts.
 */
function template_callback_rounded_avatars_preview()
{
	global $context, $settings, $txt;

	$sample = $settings['default_images_url'] . '/rounded_avatars_sample.svg';
	$size = $context['rounded_avatars']['post_size'];

	$presets = array(
		'none' => array('px', 0),
		'soft' => array('px', 6),
		'round' => array('percent', 25),
		'circle' => array('percent', 50),
	);

	echo '
					</dl>
					<fieldset id="rounded_avatars_preview" class="ra_preview" data-max-px="', $context['rounded_avatars']['max']['px'], '" data-max-percent="', $context['rounded_avatars']['max']['percent'], '" data-post-size="', $size, '" hidden>
						<legend>', $txt['rounded_avatars_preview'], '</legend>
						<div class="ra_controls">
							<label for="ra_slider">', $txt['rounded_avatars_slider'], '</label>
							<input type="range" id="ra_slider" min="0" max="100" step="1">
							<output id="ra_value" for="ra_slider"></output>
							<span class="ra_presets">';

	foreach ($presets as $name => $preset)
		echo '
								<button type="button" class="button" data-unit="', $preset[0], '" data-size="', $preset[1], '" aria-pressed="false">', $txt['rounded_avatars_preset_' . $name], '</button>';

	echo '
							</span>
						</div>
						<div class="ra_samples">
							<figure>
								<img src="', $sample, '" alt="" width="', $size, '" height="', $size, '">
								<figcaption>', $txt['rounded_avatars_sample_post'], '</figcaption>
							</figure>
							<figure>
								<img src="', $sample, '" alt="" width="36" height="36">
								<figcaption>', $txt['rounded_avatars_sample_list'], '</figcaption>
							</figure>
							<figure>
								<img src="', $sample, '" alt="" width="18" height="18">
								<figcaption>', $txt['rounded_avatars_sample_menu'], '</figcaption>
							</figure>
							<figure>
								<img id="ra_wide" src="', $sample, '" alt="" width="', round($size * 1.5), '" height="', $size, '">
								<figcaption>', $txt['rounded_avatars_sample_wide'], '</figcaption>
							</figure>';

	// The admin's own avatar, if they have one.
	if (!empty($context['user']['avatar']['href']) && substr($context['user']['avatar']['href'], -12) != '/default.png')
		echo '
							<figure>
								<img src="', $context['user']['avatar']['href'], '" alt="" class="ra_own">
								<figcaption>', $txt['rounded_avatars_sample_own'], '</figcaption>
							</figure>';

	echo '
						</div>
						<p id="ra_off" class="smalltext" hidden>', $txt['rounded_avatars_preview_off'], '</p>
					</fieldset>
					<noscript><p class="smalltext">', $txt['rounded_avatars_preview_noscript'], '</p></noscript>
					<dl class="settings">';
}

?>