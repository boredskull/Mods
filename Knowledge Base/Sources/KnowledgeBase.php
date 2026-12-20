<?php
/**
 * Knowledge Base 1.1.0 - standalone SMF 2.1.x knowledge articles.
 * The small part that loads on every page. The rest loads when it's needed.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
    die('No direct access');

class BoredKnowledgeBase
{
    const VERSION = '1.1.0';
    const PAGE_SIZE = 20;

    public static function setting($name, $default = 0)
    {
        global $modSettings;
        return isset($modSettings['kb_' . $name]) ? $modSettings['kb_' . $name] : $default;
    }

    public static function active()
    {
        return (bool) self::setting('enabled', 1);
    }

    public static function canSubmit()
    {
        global $user_info;
        return !$user_info['is_guest'] && (allowedTo('kb_submit') || allowedTo('admin_forum'));
    }

    public static function actions(&$actions)
    {
        $actions['knowledgebase'] = array('KnowledgeBase-Pages.php', 'KB_Pages::dispatch');
    }

    /**
     * The words needed outside the Knowledge Base have a small language file of their own.
     * A translation without one uses its full file.
     */
    public static function loadLabels()
    {
        global $txt, $user_info, $settings;
        if (isset($txt['kb_promote']))
            return;
        $language = isset($user_info['language']) ? $user_info['language'] : 'english';
        $file = $settings['default_theme_dir'] . '/languages/KnowledgeBase%s.' . $language . '.php';
        loadLanguage($language !== 'english' && !is_file(sprintf($file, 'Menu')) && is_file(sprintf($file, '')) ? 'KnowledgeBase' : 'KnowledgeBaseMenu');
    }

    public static function menuButtons(&$buttons)
    {
        global $scripturl, $txt;
        if (!self::active() || !self::setting('show_menu', 1))
            return;
        self::loadLabels();
        $button = array('knowledgebase' => array(
            'title' => $txt['kb_title'], 'href' => $scripturl . '?action=knowledgebase',
            'show' => true, 'icon' => 'help',
        ));
        $keys = array_keys($buttons);
        $pos = array_search('search', $keys, true);
        $buttons = $pos === false ? $buttons + $button :
            array_slice($buttons, 0, $pos + 1, true) + $button + array_slice($buttons, $pos + 1, null, true);
    }

    public static function adminAreas(&$areas)
    {
        global $txt, $scripturl;
        self::loadLabels();

        // SMF 2.1: register as a subsection of Modification Settings,
        // not a separate Configuration area.
        if (!isset($areas['config']['areas']['modsettings']['subsections']))
            return;

        $areas['config']['areas']['modsettings']['subsections']['knowledgebase'] = array(
            $txt['kb_title'],
            'admin_forum',
            'url' => $scripturl . '?action=knowledgebase;sa=manage',
        );

        // Remove the old standalone entry if another copy registered it.
        unset($areas['config']['areas']['knowledgebase']);
    }

    /** Optional integration with the *actual* BoredSkull Questions & Answers 1.2.0 hooks. */
    public static function prepareDisplayContext(&$output, &$message, $counter)
    {
        global $scripturl, $txt;
        // This runs for every post, so begin with what rules most of them out.
        if (!class_exists('QA', false) || empty(QA::$current) || empty(QA::$current['id_answer']) || !self::active()
            || !self::setting('qa_integration', 1) || !self::canSubmit() || !QA::enabled())
            return;
        $q = QA::$current;
        $id = isset($output['id']) ? (int) $output['id'] : 0;
        if ($id < 1 || (int) $q['id_answer'] !== $id || empty($output['approved']))
            return;
        $topic = isset(QA::$topic_row['id_topic']) ? (int) QA::$topic_row['id_topic'] : 0;
        if (!$topic || !self::publicSource($topic, $id))
            return;
        self::loadLabels();
        $output['body'] .= '<div class="kb-promote" style="margin:1rem 0;border-inline-start:3px solid #4779a0;padding:.5rem .75rem;background:rgba(60,120,190,.07)"><a href="' . htmlspecialchars($scripturl . '?action=knowledgebase;sa=new;qa_topic=' . $topic) . '">' . $txt['kb_promote'] . '</a></div>';
    }

    /** Other mods can still call everything on this class, such as loadArticle() and canView(). */
    public static function __callStatic($name, $arguments)
    {
        require_once(__DIR__ . '/KnowledgeBase-Core.php');
        if (!method_exists('BoredKnowledgeBase_Core', $name) || !is_callable(array('BoredKnowledgeBase_Core', $name)))
            throw new BadMethodCallException('BoredKnowledgeBase::' . $name);
        return call_user_func_array(array('BoredKnowledgeBase_Core', $name), $arguments);
    }
}
