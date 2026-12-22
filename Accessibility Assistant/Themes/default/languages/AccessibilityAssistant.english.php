<?php
/** English strings for Accessibility Assistant. ISC. */
if (!defined('SMF')) die('No direct access');
$txt['baa_title'] = 'Accessibility Assistant';
$txt['baa_intro'] = 'Check your post for common accessibility concerns and adjust your reading preferences.';
$txt['baa_disclaimer'] = 'These checks are advisory only. No automated tool can certify WCAG compliance or replace testing with people and assistive technology.';
$txt['baa_checker_title'] = 'Post accessibility checker';
$txt['baa_checker_help'] = 'Paste BBCode from a post to get suggestions. The content is processed for this request only and is not saved by the modification.';
$txt['baa_content_label'] = 'BBCode to check';
$txt['baa_check_button'] = 'Check accessibility';
$txt['baa_results'] = 'Review suggestions';
$txt['baa_no_findings'] = 'No issues were detected by these limited checks. This does not mean the content is accessible or WCAG compliant.';
$txt['baa_prefs_title'] = 'Reading preferences';
$txt['baa_prefs_explain'] = 'These optional adjustments change how the forum looks for you, and nobody else.';
$txt['baa_reading_prefs'] = 'Display options';
$txt['baa_spacing'] = 'More line and paragraph spacing';
$txt['baa_underlines'] = 'Underline text links';
$txt['baa_motion'] = 'Reduce animation and transitions';
$txt['baa_focus'] = 'Stronger keyboard focus indicators';
$txt['baa_local_only'] = 'Members\' preferences are saved with their account, unless they turn that off. Guests\' preferences, and the position of the options button, stay in this browser. They do not replace browser or operating-system settings.';
$txt['baa_saved'] = 'Preferences applied and saved.';
$txt['baa_saved_local'] = 'Preferences applied in this browser.';
$txt['baa_guide_title'] = 'Accessible content checklist';
$txt['baa_admin'] = 'Accessibility Assistant settings';
$txt['baa_enabled_label'] = 'Enable Accessibility Assistant';
$txt['baa_composer_setting'] = 'Show a checker button on the posting page';
$txt['baa_skip_setting'] = 'Add a skip-to-content link where a reliable target exists';
$txt['baa_save'] = 'Save settings';

$txt['baa_contrast_title'] = 'Colour contrast calculator';
$txt['baa_contrast_help'] = 'Enter the actual text and background colours as hex values (#RRGGBB). Ratios are numerical estimates; gradients, images, transparency and text size still need review.';
$txt['baa_foreground'] = 'Text colour';
$txt['baa_background'] = 'Background colour';
$txt['baa_contrast_check'] = 'Calculate contrast';

// Localized instructions for the browser-based assistant.
$txt['baa_storage_blocked'] = 'Preferences were applied, but this browser blocked local storage.';
$txt['baa_skip_label'] = 'Skip to main content';
$txt['baa_composer_label'] = 'Accessibility posting assistant';
$txt['baa_composer_help'] = 'Suggestions only. Posting is never blocked.';
$txt['baa_contrast_invalid'] = 'Enter two valid hex colours, for example #333333 and #ffffff.';
$txt['baa_contrast_output'] = '{ratio}:1 contrast ratio. WCAG 2.2 AA: {normal}, {large}. AAA normal text: {aaa}. {note}';
$txt['baa_contrast_normal_pass'] = 'normal text threshold met';
$txt['baa_contrast_normal_fail'] = 'below normal-text threshold';
$txt['baa_contrast_large_pass'] = 'large text threshold met';
$txt['baa_contrast_large_fail'] = 'below large-text threshold';
$txt['baa_contrast_aaa_pass'] = 'threshold met';
$txt['baa_contrast_aaa_fail'] = 'below threshold';
$txt['baa_contrast_caution'] = 'Actual page styling and exceptions still need manual verification.';
$txt['baa_guide_images'] = 'Images: Describe the information conveyed. Use empty alternatives only for truly decorative images.';
$txt['baa_guide_links'] = 'Links: Make link text understandable in context. Avoid repeated vague labels.';
$txt['baa_guide_colour'] = 'Colour: Do not communicate meaning with colour alone. Check actual colour contrast.';
$txt['baa_guide_media'] = 'Media: Supply captions, transcripts and audio descriptions where needed.';
$txt['baa_guide_structure'] = 'Structure: Use clear headings and meaningful lists; mark data tables appropriately.';
$txt['baa_guide_interaction'] = 'Interaction: Make everything operable with a keyboard, show focus, and avoid keyboard traps.';
$txt['baa_guide_motion'] = 'Motion: Support reduced motion and avoid flashing or automatically moving content.';
$txt['baa_guide_testing'] = 'Testing: Check zoom, mobile reflow and real assistive technologies on the final theme.';
$txt['baa_reference_standards'] = 'Reference standards:';

// Localizable issue descriptions and reference labels.
$baaRuleStrings = array(
    'image_alt' => array('Image description to review', 'Provide meaningful alternative text for informative images. If truly decorative, use an empty alternative where the editor supports it.', 'WCAG 2.2 1.1.1'),
    'image_generic' => array('Image description may be vague', 'Avoid using image, picture or filename alone as an alternative description.', 'WCAG 2.2 1.1.1'),
    'image_quotes' => array('Remove the quotes around the image description', 'SMF reads the quotes out as part of the description. Write [img alt=A description]URL[/img], without quotes.', 'WCAG 2.2 1.1.1'),
    'link_generic' => array('Link purpose may be unclear', 'Use descriptive link text that makes sense with its surrounding context.', 'WCAG 2.2 2.4.4'),
    'color_contrast' => array('Text colour contrast should be checked', 'This colour is hard to read on the background shown. Normal text generally needs 4.5:1 for AA. Members using another theme may see a different background.', 'WCAG 2.2 1.4.3'),
    'text_size' => array('Very small text needs review', 'Avoid reducing the legibility of text; test resizing and zoom.', 'WCAG 2.2 1.4.4'),
    'media_captions' => array('Media alternatives need review', 'Check captions, transcripts and audio description as appropriate for the media type.', 'WCAG 2.2 1.2.1–1.2.5'),
    'table_structure' => array('Table structure needs review', 'Use tables for tabular data, and ensure header relationships are available to assistive technology.', 'WCAG 2.2 1.3.1'),
    'attachment_alt' => array('Attached image needs a description', 'Without one, the file name is read out instead. Add it as [attach id=1 alt=A description]. If the attachment is a document, check that it is accessible too.', 'WCAG 2.2 1.1.1'),
    'motion' => array('Movement or flashing needs review', 'Avoid flashing content and provide pause/stop controls for moving information.', 'WCAG 2.2 2.2.2 / 2.3.1'),
    'input_truncated' => array('Only part of the content was checked', 'The checker has a size limit. Content beyond the limit has NOT been reviewed. Check shorter sections separately.', 'Review scope'),
);
foreach ($baaRuleStrings as $baaId => $baaParts)
{
    $txt['baa_rule_' . $baaId . '_title'] = $baaParts[0];
    $txt['baa_rule_' . $baaId . '_detail'] = $baaParts[1];
    $txt['baa_rule_' . $baaId . '_wcag'] = $baaParts[2];
}
unset($baaRuleStrings, $baaId, $baaParts);


// Version 1.3.0: all strings are localizable; no third-party services are required.
$txt['baa_quick_title'] = 'Accessibility options';
$txt['baa_reading_title'] = 'Focus reading mode';
$txt['baa_live_label'] = 'Check as you write (optional)';
$txt['baa_preset_label'] = 'Reading preset';
$txt['baa_alt_help'] = 'Image alternatives: use [img alt=A description]URL[/img], without quotes. Describe what matters in context, not simply "image".';
$txt['baa_live_setting'] = 'Enable optional live composer suggestions';
$txt['baa_quick_setting'] = 'Enable floating accessibility options button';
$txt['baa_reading_setting'] = 'Enable focus reading mode';
$txt['baa_diagnostics_setting'] = 'Show read-only administration diagnostics';
$txt['baa_diagnostics_title'] = 'Installation diagnostics';
$txt['baa_diagnostics_help'] = 'Configuration and environment details only. These results are not WCAG compliance tests. Theme testing and assistive-technology checks remain necessary.';
$txt['baa_preview'] = 'Sample text preview';
$txt['baa_line_height'] = 'Increased line height';
$txt['baa_wide_spacing'] = 'Extra paragraph spacing';
$txt['baa_narrow'] = 'Narrower reading width';
$txt['baa_serif'] = 'Serif text for main content';
$txt['baa_preset_default'] = 'Custom / default';
$txt['baa_preset_reading'] = 'Comfortable reading';
$txt['baa_preset_focus'] = 'High visibility';
$txt['baa_preset_motion'] = 'Reduced movement';
$txt['baa_admin_help'] = 'Manage the posting assistant, member reading options and integration features. All checks are advisory. No post is blocked.';

// Version 1.5.0
$txt['baa_move_title'] = 'Move the button: drag it, or pick a corner';
$txt['baa_move_top_left'] = 'Top left';
$txt['baa_move_top_right'] = 'Top right';
$txt['baa_move_bottom_left'] = 'Bottom left';
$txt['baa_move_bottom_right'] = 'Bottom right';
$txt['baa_colours'] = 'Colours';
$txt['baa_colours_theme'] = 'Theme colours';
$txt['baa_colours_dark'] = 'Dark';
$txt['baa_colours_contrast'] = 'High contrast, dark';
$txt['baa_colours_light'] = 'High contrast, light';
$txt['baa_size'] = 'Text size';
$txt['baa_letters'] = 'More space between letters and words';
$txt['baa_readable'] = 'Easier-to-read font';
$txt['baa_still'] = 'Stop animated images and scrolling text';
$txt['baa_play'] = 'Play animation';
$txt['baa_listen'] = 'Listen';
$txt['baa_stop'] = 'Stop';
$txt['baa_listen_option'] = 'Show a Listen button on posts';
$txt['baa_sync_label'] = 'Use these settings on all my devices';
$txt['baa_reset'] = 'Reset preferences';
$txt['baa_more'] = 'All options and post checker';
$txt['baa_on'] = 'on';
$txt['baa_found'] = 'Suggestions: {count}';
$txt['baa_show'] = 'Show in post';
$txt['baa_fix'] = 'Add to post';
$txt['baa_describe'] = 'Description';
$txt['baa_relabel'] = 'New link text';
$txt['baa_fixed'] = 'Your post has been updated.';
$txt['baa_moved'] = 'That part of the post has changed, so the suggestions have been updated.';
$txt['baa_settings_tab'] = 'Settings';
$txt['baa_listen_setting'] = 'Let members and guests add a Listen button to posts (reading aloud)';
$txt['baa_sync_setting'] = 'Save members\' preferences with their account';
$txt['baa_corner_setting'] = 'Where the options button starts';
$txt['baa_defaults_title'] = 'Forum defaults';
$txt['baa_defaults_help'] = 'What members and guests see until they choose for themselves. Anything they have already chosen stays as it is.';
$txt['baa_report_tab'] = 'Image report';
$txt['baa_report_help'] = 'Posts with images that have no description, by board. Quoted images and images inside code are left out, and so are attachments that are not placed in the post itself.';
$txt['baa_report_none'] = 'The posts have not been scanned yet.';
$txt['baa_report_time'] = 'Last scan: %s';
$txt['baa_report_scan'] = 'Scan posts now';
$txt['baa_report_clean'] = 'No images were found in the scanned posts.';
$txt['baa_report_board'] = 'Board';
$txt['baa_report_images'] = 'Images';
$txt['baa_report_missing'] = 'No description';
$txt['baa_report_described'] = 'Described';
$txt['baa_report_post'] = 'Post';
$txt['baa_report_poster'] = 'Posted by';
$txt['baa_report_edit'] = 'Edit post';
$txt['baa_report_done'] = 'Every image in this board has a description.';
