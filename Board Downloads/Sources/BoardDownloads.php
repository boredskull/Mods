<?php
/**
 * Board Downloads 1.4.0 for SMF 2.1.x.
 * The small part that loads on every page. The rest loads when it's needed.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
    die('No direct access');

class BoredBoardDownloads
{
    const VERSION = '1.4.0';

    public static function setting($name, $default = '')
    {
        global $modSettings;
        return isset($modSettings['bd_' . $name]) ? $modSettings['bd_' . $name] : $default;
    }

    /** Native SMF general permission, configurable per membergroup, including guests. */
    public static function canView()
    {
        return allowedTo('admin_forum') || allowedTo('bd_view');
    }

    public static function traditional()
    {
        return self::setting('mode', 'board') === 'traditional';
    }

    public static function hooksActions(&$actions)
    {
        $actions['boarddownloads'] = array('BoardDownloads-Pages.php', 'BoredBoardDownloads_Pages::dispatch');
    }

    /**
     * The menu and admin labels have a small language file of their own. A translation
     * without one uses its full file.
     */
    public static function loadLabels()
    {
        global $txt, $user_info, $settings;
        if (isset($txt['bd_admin_title']))
            return;
        $language = isset($user_info['language']) ? $user_info['language'] : 'english';
        $file = $settings['default_theme_dir'] . '/languages/BoardDownloads%s.' . $language . '.php';
        loadLanguage($language !== 'english' && !is_file(sprintf($file, 'Menu')) && is_file(sprintf($file, '')) ? 'BoardDownloads' : 'BoardDownloadsMenu');
    }

    public static function hooksMenu(&$buttons)
    {
        global $scripturl, $txt;
        if (!self::setting('enabled', 1) || !self::setting('show_menu', 1) || !self::canView())
            return;
        self::loadLabels();
        $new = array('boarddownloads' => array(
            'title' => $txt['bd_title'],
            'href' => $scripturl . '?action=boarddownloads',
            'show' => true,
        ));
        $keys = array_keys($buttons);
        $index = array_search('search', $keys, true);
        $buttons = $index === false ? $buttons + $new :
            array_slice($buttons, 0, $index + 1, true) + $new + array_slice($buttons, $index + 1, null, true);
    }

    public static function hooksAdmin(&$areas)
    {
        global $txt;
        self::loadLabels();
        $areas['config']['areas']['modsettings']['subsections']['boarddownloads'] = array($txt['bd_admin_title']);
    }

    /** An attachment was added, approved or removed. */
    public static function attachmentsChanged()
    {
        global $smcFunc;
        $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bd_cache WHERE expires > {int:zero}', array('zero' => 0));
    }

    public static function postCreated($msgOptions)
    {
        if (!empty($msgOptions['attachments']))
            self::attachmentsChanged();
    }

    /** Other mods can still call everything on this class, such as catalogueInfo(). */
    public static function __callStatic($name, $arguments)
    {
        require_once(__DIR__ . '/BoardDownloads-Integrations.php');
        if (!method_exists('BoredBoardDownloads_Integrations', $name) || !is_callable(array('BoredBoardDownloads_Integrations', $name)))
            throw new BadMethodCallException('BoredBoardDownloads::' . $name);
        return call_user_func_array(array('BoredBoardDownloads_Integrations', $name), $arguments);
    }
}
