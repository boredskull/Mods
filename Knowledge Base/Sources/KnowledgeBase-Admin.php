<?php
/**
 * Knowledge Base 1.1.1 - standalone SMF 2.1.x knowledge articles.
 * Permissions and credits.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
    die('No direct access');

class BoredKnowledgeBase_Admin
{
    public static function permissions(&$groups, &$list, &$left = array(), &$hidden = array(), &$relabel = array())
    {
        loadLanguage('KnowledgeBase');
        foreach (array('kb_submit', 'kb_edit_own', 'kb_edit_any', 'kb_review') as $perm)
            $list['membergroup'][$perm] = array(false, 'general', 'view_basic_info');
    }

    public static function illegalGuestPermissions()
    {
        global $context;
        foreach (array('kb_submit', 'kb_edit_own', 'kb_edit_any', 'kb_review') as $perm)
            $context['non_guest_permissions'][] = $perm;
    }

    /** integrate_post_ban_permissions: a ban from posting, or a mute, covers this mod too. */
    public static function postBanPermissions(&$denied_permissions)
    {
        $denied_permissions = array_merge($denied_permissions, array('kb_submit', 'kb_edit_own', 'kb_edit_any', 'kb_review'));
    }

    public static function credits()
    {
        global $context, $txt;
        loadLanguage('KnowledgeBase');
        $context['copyrights']['mods'][] = sprintf($txt['kb_credits'], BoredKnowledgeBase::VERSION);
    }
}
