<?php
/** Accessibility Assistant interface. SMF 2.1.x. ISC. */
if (!defined('SMF'))
    die('No direct access');

function template_baa_home()
{
    global $context, $txt, $scripturl;
    $e = array('BoredAccessibilityAssistant_Core', 'escape');
    echo '
    <div class="cat_bar"><h3 class="catbg">', $txt['baa_title'], '</h3></div>
    <div class="windowbg baa-page">
      <p>', $txt['baa_intro'], '</p>
      <p class="smalltext">', $txt['baa_disclaimer'], '</p>
      <div class="baa-grid"><section class="baa-section" aria-labelledby="baa-review-title">
       <h3 id="baa-review-title">', $txt['baa_checker_title'], '</h3>
       <p>', $txt['baa_checker_help'], '</p>
       <form action="', $e($context['baa_check_action']), '" method="post" class="baa-check-form">
        <label for="baa_content">', $txt['baa_content_label'], '</label>
        <textarea id="baa_content" name="baa_content" rows="10" maxlength="200000" style="width:100%;box-sizing:border-box;">', $e($context['baa_content']), '</textarea>
        <input type="hidden" name="', $e($context['session_var']), '" value="', $e($context['session_id']), '">
        <input type="hidden" name="', $e($context['baa_check_token_var']), '" value="', $e($context['baa_check_token']), '">
        <input type="hidden" name="baa_backgrounds" id="baa-backgrounds" value="">
        <button class="button" type="submit">', $txt['baa_check_button'], '</button>
       </form>';
    if (!empty($context['baa_posted']))
    {
        echo '<section class="baa-results" aria-labelledby="baa-results-title" aria-live="polite"><h4 id="baa-results-title">', $txt['baa_results'], '</h4>';
        if (empty($context['baa_result']))
            echo '<p>', $txt['baa_no_findings'], '</p>';
        else
        {
            echo '<ul>';
            foreach ($context['baa_result'] as $item)
            {
                // Results have already been normalized and length-bounded by audit().
                echo '<li><strong>', $e($item['title']), '</strong>';
                if (!empty($item['reference']))
                    echo ' <span class="smalltext">(', $e($item['reference']), ')</span>';
                echo '<p>', $e($item['detail']), '</p>';
                if (!empty($item['example']))
                    echo '<p class="smalltext">', $e($item['example']), '</p>';
                echo '</li>';
            }
            echo '</ul>';
        }
        echo '</section>';
    }
    echo '</section><section class="baa-section" aria-labelledby="baa-prefs-title">
       <h3 id="baa-prefs-title">', $txt['baa_prefs_title'], '</h3>
       <p>', $txt['baa_prefs_explain'], '</p>
       <form id="baa-preferences" autocomplete="off">
        <fieldset><legend>', $txt['baa_reading_prefs'], '</legend>
         <label class="baa-field">', $txt['baa_colours'], '<select data-baa-pref="colours">';
    foreach (BoredAccessibilityAssistant::COLOURS as $colour)
        echo '<option value="', $colour, '">', $txt['baa_colours_' . $colour], '</option>';
    echo '</select></label>
         <label class="baa-field">', $txt['baa_size'], ' <output>100%</output><input type="range" min="100" max="200" step="5" value="100" data-baa-pref="textSize"></label>';
    foreach (array(
        'spacedText' => 'baa_spacing',
        'underlineLinks' => 'baa_underlines',
        'reduceMotion' => 'baa_motion',
        'focusVisible' => 'baa_focus',
        'lineHeight' => 'baa_line_height',
        'wideSpacing' => 'baa_wide_spacing',
        'narrowReading' => 'baa_narrow',
        'letterSpacing' => 'baa_letters',
        'readableFont' => 'baa_readable',
        'serifText' => 'baa_serif',
        'stopImages' => 'baa_still',
        'listen' => BoredAccessibilityAssistant::setting('baa_listen', 1) ? 'baa_listen_option' : '',
        '_sync' => BoredAccessibilityAssistant::setting('baa_sync', 1) && !empty($context['user']['is_logged']) ? 'baa_sync_label' : '',
    ) as $field => $key)
    {
        if ($key !== '')
            echo '<label class="baa-checkbox"><input type="checkbox" data-baa-pref="', $e($field), '"> <span>', $txt[$key], '</span></label>';
    }
    echo '</fieldset><label for="baa-presets">', $txt['baa_preset_label'], '</label>
       <select id="baa-presets"><option value="custom">', $txt['baa_preset_default'], '</option><option value="reading">', $txt['baa_preset_reading'], '</option><option value="visibility">', $txt['baa_preset_focus'], '</option><option value="motion">', $txt['baa_preset_motion'], '</option></select>
       <p class="smalltext">', $txt['baa_local_only'], '</p>
         <button type="button" id="baa-reset-prefs" class="button">', $txt['baa_reset'], '</button>
         <p id="baa-settings-feedback" role="status" aria-live="polite"></p>
       </form>
       <section aria-labelledby="baa-contrast-title">
        <h4 id="baa-contrast-title">', $txt['baa_contrast_title'], '</h4>
        <p>', $txt['baa_contrast_help'], '</p>
        <div class="baa-contrast-row">
         <label for="baa-fg">', $txt['baa_foreground'], '</label><input type="text" id="baa-fg" value="#333333" maxlength="7" spellcheck="false" autocomplete="off" inputmode="text">
         <label for="baa-bg">', $txt['baa_background'], '</label><input type="text" id="baa-bg" value="#ffffff" maxlength="7" spellcheck="false" autocomplete="off" inputmode="text">
        </div>
        <button type="button" id="baa-contrast-button" class="button">', $txt['baa_contrast_check'], '</button>
        <p id="baa-contrast-result" role="status" aria-live="polite"></p><div id="baa-contrast-preview" class="baa-contrast-preview" aria-label="', $txt['baa_preview'], '">', $txt['baa_preview'], '</div>
       </section>
      </section></div>
      <section class="baa-section" aria-labelledby="baa-guidance-title">
       <h3 id="baa-guidance-title">', $txt['baa_guide_title'], '</h3>
       <ul class="baa-guidance">
        <li>', $txt['baa_guide_images'], '</li>
        <li>', $txt['baa_guide_links'], '</li>
        <li>', $txt['baa_guide_colour'], '</li>
        <li>', $txt['baa_guide_media'], '</li>
        <li>', $txt['baa_guide_structure'], '</li>
        <li>', $txt['baa_guide_interaction'], '</li>
        <li>', $txt['baa_guide_motion'], '</li>
        <li>', $txt['baa_guide_testing'], '</li>
       </ul>
       <p class="smalltext">', $txt['baa_reference_standards'], ' <a href="https://www.w3.org/TR/WCAG22/">WCAG 2.2</a>, <a href="https://www.w3.org/TR/ATAG20/">ATAG 2.0</a>, <a href="https://www.w3.org/TR/wai-aria-1.2/">WAI-ARIA 1.2</a>.</p>
      </section>
    </div>';
}

function template_baa_admin()
{
    global $context, $txt;
    $e = array('BoredAccessibilityAssistant_Core', 'escape');
    echo '<div class="cat_bar"><h3 class="catbg">', $txt['baa_admin'], '</h3></div><div class="windowbg baa-page">
      <form action="', $e($context['baa_admin_action']), '" method="post"><fieldset><legend>', $txt['baa_admin'], '</legend>';
    foreach (array(
        'baa_enabled' => 'baa_enabled_label',
        'baa_composer' => 'baa_composer_setting',
        'baa_skip' => 'baa_skip_setting',
        'baa_live' => 'baa_live_setting',
        'baa_quick' => 'baa_quick_setting',
        'baa_reading' => 'baa_reading_setting',
        'baa_listen' => 'baa_listen_setting',
        'baa_sync' => 'baa_sync_setting',
        'baa_diagnostics' => 'baa_diagnostics_setting',
    ) as $name => $key)
    {
        echo '<label class="baa-checkbox"><input type="checkbox" name="', $name, '" value="1"', BoredAccessibilityAssistant::setting($name, 1) ? ' checked' : '', '> ', $txt[$key], '</label>';
    }
    echo '<label class="baa-field">', $txt['baa_corner_setting'], '<select name="baa_corner">';
    foreach (array('top_left', 'top_right', 'bottom_left', 'bottom_right') as $value => $corner)
        echo '<option value="', $value, '"', BoredAccessibilityAssistant::setting('baa_corner', 2) === $value ? ' selected' : '', '>', $txt['baa_move_' . $corner], '</option>';
    $defaults = $context['baa_defaults'];
    echo '</select></label></fieldset>
      <fieldset><legend>', $txt['baa_defaults_title'], '</legend>
      <p>', $txt['baa_defaults_help'], '</p>
      <label class="baa-field">', $txt['baa_colours'], '<select name="baa_default[colours]">';
    foreach (BoredAccessibilityAssistant::COLOURS as $colour)
        echo '<option value="', $colour, '"', isset($defaults['colours']) && $defaults['colours'] === $colour ? ' selected' : '', '>', $txt['baa_colours_' . $colour], '</option>';
    echo '</select></label>
      <label class="baa-field">', $txt['baa_size'], '<select name="baa_default[textSize]">';
    for ($size = 100; $size <= 200; $size += 10)
        echo '<option value="', $size, '"', (isset($defaults['textSize']) ? $defaults['textSize'] : 100) === $size ? ' selected' : '', '>', $size, '%</option>';
    echo '</select></label>';
    foreach (array(
        'underlineLinks' => 'baa_underlines',
        'spacedText' => 'baa_spacing',
        'lineHeight' => 'baa_line_height',
        'wideSpacing' => 'baa_wide_spacing',
        'letterSpacing' => 'baa_letters',
        'readableFont' => 'baa_readable',
        'serifText' => 'baa_serif',
        'narrowReading' => 'baa_narrow',
        'reduceMotion' => 'baa_motion',
        'stopImages' => 'baa_still',
        'focusVisible' => 'baa_focus',
        'listen' => 'baa_listen_option',
    ) as $name => $key)
        echo '<label class="baa-checkbox"><input type="checkbox" name="baa_default[', $name, ']" value="1"', !empty($defaults[$name]) ? ' checked' : '', '> ', $txt[$key], '</label>';
    echo '</fieldset>';
    if (BoredAccessibilityAssistant::setting('baa_diagnostics', 1))
    {
        echo '<section class="baa-section" aria-labelledby="baa-diag-title"><h4 id="baa-diag-title">', $txt['baa_diagnostics_title'], '</h4><p>', $txt['baa_diagnostics_help'], '</p><dl class="baa-diagnostics">';
        foreach ($context['baa_diagnostics'] as $key => $value)
            echo '<dt>', $e(str_replace('_', ' ', $key)), '</dt><dd>', $e((string) $value), '</dd>';
        echo '</dl></section>';
    }
    echo '
      <input type="hidden" name="', $e($context['session_var']), '" value="', $e($context['session_id']), '">
      <input type="hidden" name="', $e($context['baa_admin_token_var']), '" value="', $e($context['baa_admin_token']), '">
      <button class="button" type="submit">', $txt['baa_save'], '</button>
      </form><p class="smalltext">', $txt['baa_disclaimer'], '</p></div>';
}

function template_baa_report()
{
    global $context, $txt;
    $e = array('BoredAccessibilityAssistant_Core', 'escape');
    $report = $context['baa_report'];
    echo '<div class="cat_bar"><h3 class="catbg">', $txt['baa_report_tab'], '</h3></div><div class="windowbg baa-page">
      <form action="', $e($report['url']), ';scan" method="post">
       <p>', $report['time'] === '' ? $txt['baa_report_none'] : sprintf($txt['baa_report_time'], $report['time']), '</p>
       <input type="hidden" name="', $e($context['session_var']), '" value="', $e($context['session_id']), '">
       <input type="hidden" name="', $e($context['baa_scan_token_var']), '" value="', $e($context['baa_scan_token']), '">
       <button class="button" type="submit">', $txt['baa_report_scan'], '</button>
      </form>';
    if (!empty($report['boards']))
    {
        echo '<table class="table_grid baa-report"><thead><tr class="title_bar"><th scope="col">', $txt['baa_report_board'], '</th><th scope="col">', $txt['baa_report_images'], '</th><th scope="col">', $txt['baa_report_missing'], '</th><th scope="col">', $txt['baa_report_described'], '</th></tr></thead><tbody>';
        foreach ($report['boards'] as $board)
            echo '<tr class="windowbg"><th scope="row">', $board['todo'] > 0 ? '<a href="' . $e($board['href']) . '#baa-posts">' . $board['name'] . '</a>' : $board['name'], '</th><td>', comma_format($board['images']), '</td><td>', comma_format($board['missing']), '</td><td>', $board['described'], '%</td></tr>';
        echo '</tbody></table>';
    }
    elseif ($report['time'] !== '')
        echo '<p>', $txt['baa_report_clean'], '</p>';
    if ($report['board'] !== null)
    {
        echo '<h3 id="baa-posts">', $report['board']['name'], '</h3>';
        if (empty($report['posts']))
            echo '<p>', $txt['baa_report_done'], '</p>';
        else
        {
            echo '<table class="table_grid baa-report"><thead><tr class="title_bar"><th scope="col">', $txt['baa_report_post'], '</th><th scope="col">', $txt['baa_report_poster'], '</th><th scope="col">', $txt['baa_report_missing'], '</th><th scope="col">', $txt['baa_report_edit'], '</th></tr></thead><tbody>';
            foreach ($report['posts'] as $post)
                echo '<tr class="windowbg"><th scope="row"><a href="', $e($post['href']), '">', $post['subject'], '</a></th><td>', $post['poster'], '<br><span class="smalltext">', $post['time'], '</span></td><td>', $post['missing'], '</td><td><a href="', $e($post['edit']), '" aria-label="', $txt['baa_report_edit'], ': ', $post['subject'], '">', $txt['baa_report_edit'], '</a></td></tr>';
            echo '</tbody></table><div class="pagesection">', $context['page_index'], '</div>';
        }
    }
    echo '</div>';
}
