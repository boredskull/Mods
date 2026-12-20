<?php
/**
 * BoredSkull Accessibility Assistant 1.4.0 for SMF 2.1.x
 * The small part that loads on every page. The checker, profile page and settings load when they're needed.
 * Copyright (c) 2026 BoredSkull; ISC License.
 * Heuristic authoring assistance, not an accessibility certification.
 */
if (!defined('SMF'))
    die('No direct access');

class BoredAccessibilityAssistant
{
    const VERSION = '1.4.0';
    const MAX_INPUT = 200000;

    public static function enabled()
    {
        global $modSettings;
        return !isset($modSettings['baa_enabled']) || !empty($modSettings['baa_enabled']);
    }

    public static function setting($key, $default = 1)
    {
        global $modSettings;
        return isset($modSettings[$key]) ? (int) $modSettings[$key] : $default;
    }

    public static function hookActions(&$actions)
    {
        $actions['accessibility'] = array('AccessibilityAssistant-Core.php', 'baa_dispatch');
    }

    /** Member-specific options belong in SMF's own profile navigation. */
    public static function hookProfileAreas(&$profile_areas)
    {
        global $txt, $user_info;
        if (!self::enabled() || empty($user_info['id']))
            return;
        self::loadLabels();
        $profile_areas['edit_profile']['areas']['accessibilityassistant'] = array(
            'label' => $txt['baa_title'],
            'file' => 'AccessibilityAssistant-Core.php',
            'function' => 'baa_profile',
            'icon' => 'features',
            'permission' => array(
                'own' => array('is_not_guest'),
                'any' => array(),
            ),
        );
    }

    public static function hookAdmin(&$areas)
    {
        global $txt;
        self::loadLabels();
        $areas['config']['areas']['accessibilityassistant'] = array(
            'label' => $txt['baa_title'],
            'file' => 'AccessibilityAssistant-Core.php',
            'function' => 'baa_admin',
            'icon' => 'features',
            'permission' => array('admin_forum'),
        );
    }

    /**
     * The words needed on every page have a small language file of their own.
     * A translation without one uses its full file.
     */
    public static function loadLabels()
    {
        global $txt, $user_info, $settings;
        if (isset($txt['baa_skip_label']))
            return;
        $language = isset($user_info['language']) ? $user_info['language'] : 'english';
        $file = $settings['default_theme_dir'] . '/languages/AccessibilityAssistant%s.' . $language . '.php';
        loadLanguage($language !== 'english' && !is_file(sprintf($file, 'Menu')) && is_file(sprintf($file, '')) ? 'AccessibilityAssistant' : 'AccessibilityAssistantMenu');
    }

    public static function hookLoadTheme()
    {
        global $context, $txt, $scripturl, $topic;
        if (!self::enabled() || !empty($_REQUEST['xml']))
            return;
        loadCSSFile('accessibility_assistant.css', array('minimize' => true, 'seed' => self::VERSION), 'baa_styles');
        loadJavaScriptFile('accessibility_assistant.js', array('defer' => true, 'minimize' => true, 'seed' => self::VERSION), 'baa_script');
        // Only what this page uses.
        $data = array();
        $reading = !empty($topic) && empty($_REQUEST['action']) && self::setting('baa_reading', 1);
        if ($reading || self::setting('baa_skip', 1) || self::setting('baa_quick', 1))
            self::loadLabels();
        if (self::setting('baa_skip', 1))
            $data['skipLabel'] = $txt['baa_skip_label'];
        if (self::setting('baa_quick', 1))
            $data += array(
                'quickTitle' => $txt['baa_quick_title'],
                'quickOptions' => array($txt['baa_large'], $txt['baa_underlines'], $txt['baa_spacing'], $txt['baa_motion'], $txt['baa_focus']),
                'actionUrl' => $scripturl . '?action=accessibility',
            );
        if ($reading)
            $data['readingTitle'] = $txt['baa_reading_title'];
        // The reader's own choices go on before the page is drawn, so it doesn't change in front of them.
        self::head('window.boredAccessibility=' . self::json($data) . ';(function(c){try{var p=JSON.parse(localStorage.getItem("boredAccessibilityPrefs.v1"))||{};for(var k in p)p[k]===true&&c.add("baa-pref-"+k)}catch(e){}})(document.documentElement.classList);');
    }

    /** The checker on the posting page. Posting itself is never changed or blocked. */
    public static function hookPostEnd()
    {
        if (self::enabled() && self::setting('baa_composer', 1))
            self::loadTools(true);
    }

    public static function head($script)
    {
        global $context;
        $context['html_headers'] = (isset($context['html_headers']) ? $context['html_headers'] : '') . '<script>' . $script . '</script>';
    }

    /** JSON_HEX flags prevent translations from becoming markup. */
    public static function json($data)
    {
        return json_encode($data ? $data : new stdClass(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Other mods can still call everything on this class, such as audit() and hexContrast(). */
    public static function __callStatic($name, $arguments)
    {
        require_once(__DIR__ . '/AccessibilityAssistant-Core.php');
        if (!method_exists('BoredAccessibilityAssistant_Core', $name) || !is_callable(array('BoredAccessibilityAssistant_Core', $name)))
            throw new BadMethodCallException('BoredAccessibilityAssistant::' . $name);
        return call_user_func_array(array('BoredAccessibilityAssistant_Core', $name), $arguments);
    }
}
