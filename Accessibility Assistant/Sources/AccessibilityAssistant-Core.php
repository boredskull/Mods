<?php
/**
 * BoredSkull Accessibility Assistant 1.5.0 for SMF 2.1.x
 * The checker, the profile page and the settings.
 * Copyright (c) 2026 BoredSkull; ISC License.
 * Heuristic authoring assistance, not an accessibility certification.
 */
if (!defined('SMF'))
    die('No direct access');

require_once(__DIR__ . '/AccessibilityAssistant.php');

class BoredAccessibilityAssistant_Core extends BoredAccessibilityAssistant
{
    public static function escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Compatibility for installations that still have the old menu hook registered. */
    public static function hookMenu(&$buttons)
    {
        // Intentionally no top-level navigation button.
    }

    /** The script, styles and words for the checker on the posting page, or for the preferences page. */
    public static function loadTools($composer)
    {
        global $txt;
        loadLanguage('AccessibilityAssistant');
        loadCSSFile('accessibility_tools.css', array('minimize' => false, 'seed' => self::VERSION), 'baa_tools_css');
        loadJavaScriptFile('accessibility_tools.js', array('defer' => true, 'minimize' => false, 'seed' => self::VERSION), 'baa_tools');
        self::head('window.boredAccessibility=Object.assign(window.boredAccessibility||{},' . self::json($composer ? array(
            'composerLabel' => $txt['baa_composer_label'],
            'liveEnabled' => (bool) self::setting('baa_live', 1),
            'liveLabel' => $txt['baa_live_label'],
            'altHelp' => $txt['baa_alt_help'],
            'label' => $txt['baa_check_button'],
            'noFindings' => $txt['baa_no_findings'],
            'resultTitle' => $txt['baa_results'],
            'composerHelp' => $txt['baa_composer_help'],
            'on' => $txt['baa_on'],
            'found' => $txt['baa_found'],
            'show' => $txt['baa_show'],
            'fix' => $txt['baa_fix'],
            'describe' => $txt['baa_describe'],
            'relabel' => $txt['baa_relabel'],
            'fixed' => $txt['baa_fixed'],
            'moved' => $txt['baa_moved'],
            'inputLimit' => self::MAX_INPUT,
            'checks' => self::messages(),
        ) : array(
            'settingsSaved' => $txt[self::setting('baa_sync', 1) ? 'baa_saved' : 'baa_saved_local'],
            'settingsBlocked' => $txt['baa_storage_blocked'],
            'invalidColours' => $txt['baa_contrast_invalid'],
            'contrastOutput' => $txt['baa_contrast_output'],
            'contrastNormalPass' => $txt['baa_contrast_normal_pass'],
            'contrastNormalFail' => $txt['baa_contrast_normal_fail'],
            'contrastLargePass' => $txt['baa_contrast_large_pass'],
            'contrastLargeFail' => $txt['baa_contrast_large_fail'],
            'contrastCaution' => $txt['baa_contrast_caution'],
            'contrastAAAPass' => $txt['baa_contrast_aaa_pass'],
            'contrastAAAFail' => $txt['baa_contrast_aaa_fail'],
        )) . ');');
    }

    /** Only show personal options while viewing your own profile. */
    public static function profile()
    {
        global $user_info, $context;
        if (empty($user_info['id']) || empty($context['user']['is_owner']) || (int) $context['id_member'] !== (int) $user_info['id'])
            fatal_lang_error('no_access', false);
        self::dispatch(true);
    }

    public static function messages()
    {
        // The default text supports standalone tests; SMF translations override it.
        global $txt;
        $rules = array(
            'image_alt' => array('title' => 'Image description to review', 'detail' => 'Provide meaningful alternative text for informative images. If truly decorative, use an empty alternative where the editor supports it.', 'wcag' => 'WCAG 2.2 1.1.1'),
            'image_generic' => array('title' => 'Image description may be vague', 'detail' => 'Avoid using image, picture or filename alone as an alternative description.', 'wcag' => 'WCAG 2.2 1.1.1'),
            'image_quotes' => array('title' => 'Remove the quotes around the image description', 'detail' => 'SMF reads the quotes out as part of the description. Write [img alt=A description]URL[/img], without quotes.', 'wcag' => 'WCAG 2.2 1.1.1'),
            'link_generic' => array('title' => 'Link purpose may be unclear', 'detail' => 'Use descriptive link text that makes sense with its surrounding context.', 'wcag' => 'WCAG 2.2 2.4.4'),
            'color_contrast' => array('title' => 'Text colour contrast should be checked', 'detail' => 'This colour is hard to read on the background shown. Normal text generally needs 4.5:1 for AA. Members using another theme may see a different background.', 'wcag' => 'WCAG 2.2 1.4.3'),
            'text_size' => array('title' => 'Very small text needs review', 'detail' => 'Avoid reducing the legibility of text; test resizing and zoom.', 'wcag' => 'WCAG 2.2 1.4.4'),
            'media_captions' => array('title' => 'Media alternatives need review', 'detail' => 'Check captions, transcripts and audio description as appropriate for the media type.', 'wcag' => 'WCAG 2.2 1.2.1–1.2.5'),
            'table_structure' => array('title' => 'Table structure needs review', 'detail' => 'Use tables for tabular data, and ensure header relationships are available to assistive technology.', 'wcag' => 'WCAG 2.2 1.3.1'),
            'attachment_alt' => array('title' => 'Attached image needs a description', 'detail' => 'Without one, the file name is read out instead. Add it as [attach id=1 alt=A description]. If the attachment is a document, check that it is accessible too.', 'wcag' => 'WCAG 2.2 1.1.1'),
            'motion' => array('title' => 'Movement or flashing needs review', 'detail' => 'Avoid flashing content and provide pause/stop controls for moving information.', 'wcag' => 'WCAG 2.2 2.2.2 / 2.3.1'),
            'input_truncated' => array('title' => 'Only part of the content was checked', 'detail' => 'The checker has a size limit. Content beyond the limit has NOT been reviewed. Check shorter sections separately.', 'wcag' => 'Review scope'),
        );
        foreach ($rules as $id => &$item)
            foreach (array('title', 'detail', 'wcag') as $part)
                if (isset($txt['baa_rule_' . $id . '_' . $part]))
                    $item[$part] = $txt['baa_rule_' . $id . '_' . $part];
        unset($item);
        return $rules;
    }

    /** Accept only bounded, plain-text findings from third-party integration hooks. */
    public static function normalizeFindings($items)
    {
        $out = array();
        $builtin = self::messages();
        if (!is_array($items)) return array();
        foreach ($items as $key => $item)
        {
            if (!is_array($item)) continue;
            $id = isset($item['id']) && is_string($item['id']) ? $item['id'] : (is_string($key) ? $key : '');
            if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $id) || isset($out[$id])) continue;
            $def = isset($builtin[$id]) ? $builtin[$id] : null;
            $title = $def ? $def['title'] : (isset($item['title']) && is_string($item['title']) ? trim($item['title']) : '');
            $detail = $def ? $def['detail'] : (isset($item['detail']) && is_string($item['detail']) ? trim($item['detail']) : '');
            $reference = $def ? $def['wcag'] : (isset($item['reference']) && is_string($item['reference']) ? trim($item['reference']) : '');
            if ($title === '' || $detail === '') continue;
            $example = isset($item['example']) && is_string($item['example']) ? $item['example'] : '';
            $out[$id] = array(
                'id' => $id,
                'title' => substr($title, 0, 160),
                'detail' => substr($detail, 0, 1200),
                'reference' => substr($reference, 0, 160),
                'example' => substr($example, 0, 240),
            );
            if (count($out) >= 50) break;
        }
        return array_values($out);
    }

    /** The colours SMF's editor and members commonly use by name. */
    public static function hexColour($colour)
    {
        static $names = array('black' => '000000', 'white' => 'ffffff', 'red' => 'ff0000', 'yellow' => 'ffff00', 'pink' => 'ffc0cb', 'green' => '008000', 'orange' => 'ffa500', 'purple' => '800080', 'blue' => '0000ff', 'beige' => 'f5f5dc', 'brown' => 'a52a2a', 'teal' => '008080', 'navy' => '000080', 'maroon' => '800000', 'limegreen' => '32cd32', 'lime' => '00ff00', 'gray' => '808080', 'grey' => '808080', 'silver' => 'c0c0c0', 'gold' => 'ffd700', 'cyan' => '00ffff', 'aqua' => '00ffff', 'magenta' => 'ff00ff', 'fuchsia' => 'ff00ff', 'olive' => '808000', 'violet' => 'ee82ee', 'indigo' => '4b0082', 'crimson' => 'dc143c', 'lightblue' => 'add8e6', 'darkblue' => '00008b', 'darkgreen' => '006400', 'darkred' => '8b0000', 'lightgreen' => '90ee90', 'lightgray' => 'd3d3d3', 'lightgrey' => 'd3d3d3');
        $colour = strtolower(trim($colour));
        if (isset($names[$colour]))
            return '#' . $names[$colour];
        if (preg_match('~^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$~', $colour, $part))
            return sprintf('#%02x%02x%02x', min(255, $part[1]), min(255, $part[2]), min(255, $part[3]));
        return $colour;
    }

    public static function hexContrast($hex, $background = '#ffffff')
    {
        $toRGB = static function ($input) {
            $input = strtolower(ltrim($input, '#'));
            if (strlen($input) === 3)
                $input = $input[0] . $input[0] . $input[1] . $input[1] . $input[2] . $input[2];
            if (!preg_match('/^[0-9a-f]{6}$/', $input))
                return null;
            $out = array();
            foreach (array(0, 2, 4) as $start)
            {
                $channel = hexdec(substr($input, $start, 2)) / 255;
                $out[] = $channel <= 0.04045 ? $channel / 12.92 : pow(($channel + 0.055) / 1.055, 2.4);
            }
            return $out[0] * 0.2126 + $out[1] * 0.7152 + $out[2] * 0.0722;
        };
        $front = $toRGB($hex);
        $back = $toRGB($background);
        return $front === null || $back === null ? null : (max($front, $back) + 0.05) / (min($front, $back) + 0.05);
    }

    /** $backgrounds are the colours posts are shown on. The checker's page sends the active theme's own. */
    public static function audit($input, $backgrounds = array())
    {
        global $txt;
        $input = (string) $input;
        $wasTruncated = strlen($input) > self::MAX_INPUT;
        if ($wasTruncated)
            $input = substr($input, 0, self::MAX_INPUT);
        $found = array();
        $put = static function ($id, $example = '') use (&$found) {
            if (!isset($found[$id]))
                $found[$id] = array('id' => $id, 'example' => (string) $example);
        };
        if ($wasTruncated) $put('input_truncated');

        // One forward-only pass: malformed/unclosed BBCode cannot trigger quadratic retries.
        $offset = 0;
        $urlStack = array();
        while (preg_match('~\[(/?)(img|url)(?=[\]\s=])([^\]]{0,4096})\]~i', $input, $tag, PREG_OFFSET_CAPTURE, $offset))
        {
            $at = $tag[0][1];
            $offset = $at + strlen($tag[0][0]);
            $type = strtolower($tag[2][0]);
            $closing = $tag[1][0] === '/';
            if ($type === 'img' && !$closing)
            {
                // SMF takes everything up to the next parameter as the description, quotes included.
                $alt = preg_match('~\salt=(.*?)(?=\s(?:alt|title|width|height)=|$)~is', $tag[3][0], $value) ? trim($value[1]) : '';
                if ($alt === '')
                    $put('image_alt');
                elseif (preg_match('~^("|\')(.*)\1$~s', $alt, $value))
                {
                    $put('image_quotes');
                    $alt = trim($value[2]);
                }
                if (preg_match('~^(?:image|picture|photo|screenshot|file|img[0-9_.-]*)$~i', $alt))
                    $put('image_generic');
            }
            elseif ($type === 'url')
            {
                if (!$closing)
                {
                    // SMF does not support meaningful recursive links. Bound pathological nesting.
                    if (count($urlStack) < 64) $urlStack[] = $offset;
                }
                elseif (!empty($urlStack))
                {
                    $start = array_pop($urlStack);
                    $length = $at - $start;
                    if ($length >= 0 && $length <= 512)
                    {
                        // Remove formatting BBCode from the *bounded* caption, not HTML tags.
                        $caption = preg_replace('~\[[^\]]{0,256}\]~', '', substr($input, $start, $length));
                        if (preg_match('~^\s*(?:here|click here|read more|link|more|this)\s*$~i', $caption))
                            $put('link_generic');
                    }
                }
            }
        }
        $backgrounds = array_slice(array_filter((array) $backgrounds, static function ($colour) {
            return is_string($colour) && preg_match('~^#[0-9a-f]{6}$~iD', $colour);
        }), 0, 4);
        if (empty($backgrounds))
            $backgrounds = array('#ffffff');
        if (preg_match_all('~\[color\s*=\s*(#[0-9a-f]{3}|#[0-9a-f]{6}|[a-z]{1,20}|rgb\([\d\s,]{5,20}\))\]~i', $input, $colors))
            foreach (array_unique($colors[1]) as $color)
                foreach ($backgrounds as $background)
                {
                    $contrast = self::hexContrast(self::hexColour($color), $background);
                    if ($contrast !== null && $contrast < 4.5)
                        $put('color_contrast', $color . ' ' . (isset($txt['baa_on']) ? $txt['baa_on'] : 'on') . ' ' . $background . ' ≈ ' . round($contrast, 2) . ':1');
                }
        if (preg_match('~\[size\s*=\s*(?:xx-small|x-small|(?:[1-8](?:\.[0-9]+)?)\s*(?:pt|px))\]~i', $input))
            $put('text_size');
        if (preg_match('~\[(?:youtube|video|audio|flash)(?=[=\s\]])~i', $input))
            $put('media_captions');
        if (preg_match('~\[table(?:[=\s\]])~i', $input))
            $put('table_structure');
        if (preg_match('~\[attach(?:img)?(?=[=\s\]])(?![^\]]*\s(?:alt=\s*[^\s\]]|display=link))~i', $input))
            $put('attachment_alt');
        if (preg_match('~\[(?:move|marquee|flash)(?:[=\s\]])~i', $input))
            $put('motion');

        if (function_exists('call_integration_hook'))
        {
            // Hook may append ['id','title','detail','reference','example'] findings.
            // The output is schema-validated, length-limited, then HTML-escaped by renderer.
            call_integration_hook('integrate_baa_audit', array(&$found, $input));
        }
        return self::normalizeFindings($found);
    }

    public static function dispatch($inProfile = false)
    {
        global $context, $txt, $scripturl;
        if (!self::enabled())
            fatal_lang_error('no_access', false);
        if (!$inProfile && isset($_GET['sa']) && $_GET['sa'] === 'save')
            self::save();
        loadLanguage('AccessibilityAssistant');
        loadTemplate('AccessibilityAssistant');
        self::loadTools(false);
        $context['page_title'] = $txt['baa_title'];
        $context['sub_template'] = 'baa_home';
        $context['baa_result'] = null;
        $context['baa_content'] = '';
        $context['baa_posted'] = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST')
        {
            checkSession('post');
            validateToken('baa_check', 'post');
            $content = isset($_POST['baa_content']) && is_string($_POST['baa_content']) ? $_POST['baa_content'] : '';
            $context['baa_content'] = substr($content, 0, self::MAX_INPUT);
            // Audit the uncut string so the user is told when the limit is reached.
            $context['baa_result'] = self::audit($content, isset($_POST['baa_backgrounds']) && is_string($_POST['baa_backgrounds']) ? explode(',', substr($_POST['baa_backgrounds'], 0, 100)) : array());
            $context['baa_posted'] = true;
        }
        createToken('baa_check', 'post');
        $context['baa_check_action'] = $inProfile ? $scripturl . '?action=profile;area=accessibilityassistant;u=' . (int) $GLOBALS['user_info']['id'] : $scripturl . '?action=accessibility';
    }

    /** Keep a member's preferences with their other options, where SMF loads them on every page anyway. */
    public static function save()
    {
        global $smcFunc, $user_info, $settings;
        $saved = false;
        $prefs = isset($_POST['baa_prefs']) && is_string($_POST['baa_prefs']) && strlen($_POST['baa_prefs']) < 2000 ? json_decode($_POST['baa_prefs'], true) : null;
        if (!empty($user_info['id']) && self::setting('baa_sync', 1) && is_array($prefs) && checkSession('post', '', false) === '')
        {
            $smcFunc['db_insert']('replace',
                '{db_prefix}themes',
                array('id_theme' => 'int', 'id_member' => 'int', 'variable' => 'string-255', 'value' => 'string-65534'),
                array(1, $user_info['id'], 'baa_prefs', json_encode((object) self::cleanPrefs($prefs))),
                array('id_theme', 'id_member', 'variable')
            );
            foreach (array_unique(array(1, (int) $settings['theme_id'])) as $theme)
                cache_put_data('theme_settings-' . $theme . ':' . $user_info['id'], null, 60);
            $saved = true;
        }
        while (ob_get_level() > 0)
            ob_end_clean();
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        die(json_encode(array('saved' => $saved)));
    }

    public static function admin()
    {
        global $context, $txt, $scripturl;
        isAllowedTo('admin_forum');
        loadLanguage('AccessibilityAssistant');
        $context[$context['admin_menu_name']]['tab_data'] = array(
            'title' => $txt['baa_title'],
            'description' => $txt['baa_admin_help'],
            'tabs' => array('settings' => array(), 'report' => array('description' => $txt['baa_report_help'])),
        );
        if (isset($_REQUEST['sa']) && $_REQUEST['sa'] === 'report')
        {
            require_once(__DIR__ . '/AccessibilityAssistant-Report.php');
            BoredAccessibilityAssistant_Report::main();
            return;
        }
        loadTemplate('AccessibilityAssistant');
        // The settings page needs its styles while the assistant is turned off, too.
        loadCSSFile('accessibility_assistant.css', array('minimize' => true, 'seed' => self::VERSION), 'baa_styles');
        loadCSSFile('accessibility_tools.css', array('minimize' => false, 'seed' => self::VERSION), 'baa_tools_css');
        if ($_SERVER['REQUEST_METHOD'] === 'POST')
        {
            checkSession('post');
            validateToken('baa_admin', 'post');
            $settings = array();
            foreach (array('baa_enabled', 'baa_composer', 'baa_skip', 'baa_live', 'baa_quick', 'baa_reading', 'baa_listen', 'baa_sync', 'baa_diagnostics') as $name)
                $settings[$name] = !empty($_POST[$name]) ? 1 : 0;
            $settings['baa_corner'] = isset($_POST['baa_corner']) ? max(0, min(3, (int) $_POST['baa_corner'])) : 2;
            // Only what differs from an untouched theme needs keeping.
            $defaults = array();
            foreach (self::SWITCHES as $name)
                if (!empty($_POST['baa_default'][$name]))
                    $defaults[$name] = true;
            if (!empty($defaults['readableFont']))
                unset($defaults['serifText']);
            if (isset($_POST['baa_default']['textSize']) && (int) $_POST['baa_default']['textSize'] > 100)
                $defaults['textSize'] = (int) $_POST['baa_default']['textSize'];
            if (isset($_POST['baa_default']['colours']) && $_POST['baa_default']['colours'] !== 'theme')
                $defaults['colours'] = $_POST['baa_default']['colours'];
            $settings['baa_defaults'] = json_encode((object) self::cleanPrefs($defaults));
            updateSettings($settings);
            // Ensure any settings cache used during this request reflects the save.
            global $modSettings;
            $modSettings = array_merge($modSettings, $settings);
            redirectexit('action=admin;area=accessibilityassistant;sa=settings');
        }
        // Safe, read-only diagnostic summary: no forum posts or member data retained.
        $context['baa_diagnostics'] = array(
            'php' => PHP_VERSION,
            'smf' => defined('SMF_VERSION') ? SMF_VERSION : (isset($GLOBALS['forum_version']) ? $GLOBALS['forum_version'] : 'Unknown'),
            'mod' => self::VERSION,
            'composer' => self::setting('baa_composer', 1),
            'live' => self::setting('baa_live', 1),
            'quick' => self::setting('baa_quick', 1),
            'reading' => self::setting('baa_reading', 1),
            'extension' => function_exists('call_integration_hook') ? 'Available' : 'Unavailable',
        );
        // External mods may add bounded informational diagnostics.
        if (function_exists('call_integration_hook'))
            call_integration_hook('integrate_baa_diagnostics', array(&$context['baa_diagnostics']));
        $context['baa_diagnostics'] = array_slice(array_filter($context['baa_diagnostics'], static function ($value) {
            return is_scalar($value) && strlen((string) $value) < 240;
        }), 0, 30, true);
        $context['baa_defaults'] = (array) self::defaults();
        createToken('baa_admin', 'post');
        $context['page_title'] = $txt['baa_title'] . ' – ' . $txt['baa_admin'];
        $context['sub_template'] = 'baa_admin';
        $context['baa_admin_action'] = $scripturl . '?action=admin;area=accessibilityassistant;sa=settings';
    }
}

function baa_dispatch()
{
    BoredAccessibilityAssistant_Core::dispatch();
}

function baa_admin()
{
    BoredAccessibilityAssistant_Core::admin();
}

function baa_profile()
{
    BoredAccessibilityAssistant_Core::profile();
}
