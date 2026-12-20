<?php
/**
 * Topic Tags & Prefixes - SMF 2.1.x
 * The small part that loads on every page. The rest loads when it's needed.
 * (c) 2026 BoredSkull. ISC License.
 * @version 1.1.0
 */
if (!defined('SMF'))
    die('No direct access');

class BoredTopicTags
{
    const VERSION = '1.1.0';

    public static function hookActions(&$actions)
    {
        $actions['topiclabels'] = array('TopicTags-Pages.php', 'tp_dispatch');
    }

    public static function setting($name, $fallback = 1)
    {
        global $modSettings;
        return isset($modSettings[$name]) ? $modSettings[$name] : $fallback;
    }

    /** Tags, prefixes or both are on. */
    public static function active()
    {
        return self::setting('tp_enabled', 1) && (self::setting('tp_tags_enabled', 1) || self::setting('tp_prefixes_enabled', 1));
    }

    /** The fields on the form for a new topic. */
    public static function hookPostForm()
    {
        global $user_info;
        // Labels of a topic that exists are changed on their own page, which doesn't risk
        // them when the post doesn't go through. Guests can't have labels saved.
        if (empty($_REQUEST['topic']) && !$user_info['is_guest'] && self::active())
            self::postForm();
    }

    /** Other mods can still call everything on this class, such as BoredTopicTags::topicLabels(). */
    public static function __callStatic($name, $arguments)
    {
        require_once(dirname(__FILE__) . '/TopicTags-Pages.php');
        if (!method_exists('BoredTopicTags_Pages', $name) || !is_callable(array('BoredTopicTags_Pages', $name)))
            throw new BadMethodCallException('BoredTopicTags::' . $name);
        return call_user_func_array(array('BoredTopicTags_Pages', $name), $arguments);
    }
}
