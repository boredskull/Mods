<?php
/**
 * BoredSkull Accessibility Assistant 1.5.0 for SMF 2.1.x
 * The small part that loads on every page. The checker, profile page and settings load when they're needed.
 * Copyright (c) 2026 BoredSkull; ISC License.
 * Heuristic authoring assistance, not an accessibility certification.
 */
if (!defined('SMF'))
    die('No direct access');

class BoredAccessibilityAssistant
{
    const VERSION = '1.5.0';
    const MAX_INPUT = 200000;
    const COLOURS = array('theme', 'dark', 'contrast', 'light');
    const SWITCHES = array('underlineLinks', 'spacedText', 'lineHeight', 'wideSpacing', 'letterSpacing', 'readableFont', 'serifText', 'narrowReading', 'reduceMotion', 'stopImages', 'focusVisible', 'listen');

    /**
     * Runs in the page's head, before anything is drawn. It reads the saved choices, prefers the account's copy
     * unless this browser has newer ones still to send, and puts them on.
     */
    const EARLY = <<<'JS'
(function (b, r) {
var K = "boredAccessibilityPrefs.v1", a = b.account, s;
try { s = JSON.parse(localStorage.getItem(K)); } catch (e) {}
if (!s || typeof s != "object" || Array.isArray(s)) s = {};
if (s.largeText === true && !("textSize" in s)) s.textSize = 115;
delete s.largeText;
if (a) {
if (s._who && s._who !== a.id) s = {};
if (s._sync !== false) {
if (a.prefs && !(s._unsent && s._who === a.id)) { var p = s.buttonPosition; s = a.prefs; if (p) s.buttonPosition = p; }
else if (Object.keys(s).some(function (k) { return k != "buttonPosition" && k.charAt(0) != "_"; })) s._unsent = true;
}
s._who = a.id;
try { localStorage.setItem(K, JSON.stringify(s)); } catch (e) {}
}
b.state = s;
b.apply = function (e) {
var c = r.className.replace(/(^|\s)baa-(pref|colours|size)\S*/g, ""), k;
for (k in e) if (e[k] === true) c += " baa-pref-" + k;
if (e.textSize > 100) { c += " baa-size"; r.style.setProperty("--baa-size", Math.min(200, e.textSize) / 100); }
if (/^(dark|contrast|light)$/.test(e.colours)) c += " baa-colours baa-colours-" + e.colours;
r.className = c.trim();
};
b.apply(Object.assign({}, b.defaults, s));
}(window.boredAccessibility, document.documentElement));
JS;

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
            'subsections' => array('settings' => array($txt['baa_settings_tab']), 'report' => array($txt['baa_report_tab'])),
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
        global $txt, $scripturl, $topic, $settings, $options, $user_info;
        if (!self::enabled() || !empty($_REQUEST['xml']))
            return;
        loadCSSFile('accessibility_assistant.css', array('minimize' => true, 'seed' => self::VERSION), 'baa_styles');
        loadJavaScriptFile('accessibility_assistant.js', array('defer' => true, 'minimize' => true, 'seed' => self::VERSION), 'baa_script');
        // Only what this page uses.
        $data = array('defaults' => self::defaults(), 'readerUrl' => $settings['default_theme_url'] . '/scripts/accessibility_reader.js?' . self::VERSION, 'actionUrl' => $scripturl . '?action=accessibility');
        self::loadLabels();
        if (self::setting('baa_skip', 1))
            $data['skipLabel'] = $txt['baa_skip_label'];
        if (self::setting('baa_quick', 1))
        {
            $corners = array(array(0, 0), array(1, 0), array(0, 1), array(1, 1));
            $corner = self::setting('baa_corner', 2);
            $data += array('quickTitle' => $txt['baa_quick_title'], 'corner' => $corners[isset($corners[$corner]) ? $corner : 2]);
        }
        $data['words'] = array(
            'colours' => $txt['baa_colours'],
            'colourNames' => array($txt['baa_colours_theme'], $txt['baa_colours_dark'], $txt['baa_colours_contrast'], $txt['baa_colours_light']),
            'size' => $txt['baa_size'],
            'options' => array($txt['baa_underlines'], $txt['baa_spacing'], $txt['baa_letters'], $txt['baa_readable'], $txt['baa_motion'], $txt['baa_still'], $txt['baa_focus']),
            'play' => $txt['baa_play'],
            'sync' => $txt['baa_sync_label'],
            'move' => array($txt['baa_move_title'], $txt['baa_move_top_left'], $txt['baa_move_top_right'], $txt['baa_move_bottom_left'], $txt['baa_move_bottom_right']),
            'reset' => $txt['baa_reset'],
            'page' => $txt['baa_more'],
        );
        if (self::setting('baa_listen', 1))
            $data['words'] += array('listen' => $txt['baa_listen'], 'stop' => $txt['baa_stop'], 'listenOption' => $txt['baa_listen_option']);
        if (!empty($topic) && empty($_REQUEST['action']) && self::setting('baa_reading', 1))
            $data['readingTitle'] = $txt['baa_reading_title'];
        // What the member saved on another device. SMF has already loaded it with their other options.
        if (!empty($user_info['id']) && self::setting('baa_sync', 1))
            $data['account'] = array('id' => (int) $user_info['id'], 'prefs' => isset($options['baa_prefs']) ? (object) self::cleanPrefs(json_decode($options['baa_prefs'], true)) : null);
        // The reader's own choices go on before the page is drawn, so it doesn't change in front of them.
        self::head('window.boredAccessibility=' . self::json($data) . ';' . self::EARLY);
    }

    /** What the admin has chosen for anyone who hasn't chosen for themselves. */
    public static function defaults()
    {
        global $modSettings;
        return (object) self::cleanPrefs(isset($modSettings['baa_defaults']) ? json_decode($modSettings['baa_defaults'], true) : array());
    }

    /** Only known preferences, with sensible values, are ever kept or sent out. */
    public static function cleanPrefs($prefs)
    {
        $clean = array();
        if (!is_array($prefs))
            return $clean;
        foreach (array_merge(self::SWITCHES, array('liveComposer')) as $name)
            if (isset($prefs[$name]) && is_bool($prefs[$name]))
                $clean[$name] = $prefs[$name];
        if (isset($prefs['textSize']) && (is_int($prefs['textSize']) || is_float($prefs['textSize'])))
            $clean['textSize'] = max(100, min(200, (int) $prefs['textSize']));
        if (isset($prefs['colours']) && in_array($prefs['colours'], self::COLOURS, true))
            $clean['colours'] = $prefs['colours'];
        return $clean;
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
