<?php
/**
 * Board Downloads 1.5.1 for SMF 2.1.x.
 * Settings, permissions and credits.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
    die('No direct access');

require_once(__DIR__ . '/BoardDownloads-Pages.php');

class BoredBoardDownloads_Admin extends BoredBoardDownloads_Pages
{
    /**
     * Show companion controls only when their source modification is present
     * and enabled. Do not include absent/disabled integrations in the form.
     * Checking both the registered setting and the installed source file avoids
     * misleading options after a partial uninstall or a disabled mod.
     */
    public static function availableIntegrations()
    {
        global $modSettings, $sourcedir;
        $checks = array(
            'tags' => array('tp_enabled', 'TopicTags.php'),
            'digest' => array('cd_enabled', 'CommunityDigest.php'),
            'insights' => array('ci_enabled', 'CommunityInsights.php'),
            'activity' => array('as_enabled', 'ActivityStream.php'),
            'knowledge' => array('kb_enabled', 'KnowledgeBase.php'),
            'events' => array('em_enabled', 'EventManager.php'),
        );
        $available = array();
        foreach ($checks as $key => $check)
            if (!empty($modSettings[$check[0]]) && is_file($sourcedir . '/' . $check[1]))
                $available[$key] = true;
        return $available;
    }

    public static function hooksPermissions(&$permissionGroups, &$permissionList, &$leftPermissionGroups, &$hiddenPermissions, &$relabelPermissions)
    {
        loadLanguage('BoardDownloads');
        if (!isset($permissionGroups['membergroup']) || !is_array($permissionGroups['membergroup']))
            $permissionGroups['membergroup'] = array();
        if (!in_array('boarddownloads', $permissionGroups['membergroup'], true))
            $permissionGroups['membergroup'][] = 'boarddownloads';
        $permissionList['membergroup']['bd_view'] = array(false, 'boarddownloads', 'boarddownloads');
        $permissionList['membergroup']['bd_submit'] = array(false, 'boarddownloads', 'boarddownloads');
    }

    public static function hooksIllegalGuestPermissions()
    {
        global $context;
        if (!in_array('bd_submit', $context['non_guest_permissions'], true))
            $context['non_guest_permissions'][] = 'bd_submit';
    }

    /** integrate_post_ban_permissions: a ban from posting, or a mute, covers this mod too. */
    public static function hooksPostBanPermissions(&$denied_permissions)
    {
        $denied_permissions = array_merge($denied_permissions, array('bd_submit'));
    }

    public static function hooksCredits()
    {
        global $context, $txt;
        loadLanguage('BoardDownloads');
        $context['copyrights']['mods'][] = sprintf($txt['bd_credits'], $txt['by'] ?? 'by');
    }

    public static function hooksModifications(&$subActions)
    {
        $subActions['boarddownloads'] = 'bored_bd_modsettings';
    }

    public static function boardList()
    {
        return self::rows(self::query('
            SELECT b.id_board, b.name, b.child_level, b.redirect
            FROM {db_prefix}boards AS b
            ORDER BY b.board_order, b.id_board'));
    }

    public static function settings()
    {
        global $context, $txt;
        loadLanguage('BoardDownloads');
        require_once(__DIR__ . '/BoardDownloadsTraditional.php');
        isAllowedTo('admin_forum');
        $integrations = self::traditional() ? array() : self::availableIntegrations();
        if ($_SERVER['REQUEST_METHOD'] === 'POST')
        {
            checkSession('post');
            $known = array();
            foreach (self::boardList() as $board)
                if (empty($board['redirect']))
                    $known[(int) $board['id_board']] = true;
            $selected = array();
            foreach (self::ids(isset($_POST['boards']) && is_array($_POST['boards']) ? $_POST['boards'] : array(), 200) as $id)
                if (isset($known[$id]))
                    $selected[] = $id;
            $extensions = self::extensions(isset($_POST['extensions']) && is_string($_POST['extensions']) ? $_POST['extensions'] : '');
            if (!$extensions)
                fatal_lang_error('bd_extensions_required', false);
            $updates = array(
                'bd_mode' => isset($_POST['mode']) && $_POST['mode'] === 'traditional' ? 'traditional' : 'board',
                'bd_storage' => isset($_POST['storage']) && is_string($_POST['storage']) ? substr(trim($_POST['storage']), 0, 1000) : self::setting('storage', ''),
                'bd_max_mb' => max(1, min(2048, (int) (isset($_POST['max_mb']) ? $_POST['max_mb'] : 100))),
                'bd_enabled' => empty($_POST['enabled']) ? 0 : 1,
                'bd_show_menu' => empty($_POST['show_menu']) ? 0 : 1,
                'bd_boards' => implode(',', $selected),
                'bd_extensions' => implode(',', $extensions),
                'bd_page_size' => max(5, min(50, (int) (isset($_POST['page_size']) ? $_POST['page_size'] : 15))),
            );
            // Leave stored options untouched when the companion mod is absent.
            foreach ($integrations as $name => $present)
                $updates['bd_' . $name] = empty($_POST[$name]) ? 0 : 1;
            // Reject an unsafe path without discarding unrelated settings. A new
            // switch to Traditional mode requires valid retained or new storage.
            $invalidStorage = ($updates['bd_mode'] === 'traditional' || $updates['bd_storage'] !== '')
                && !BoredBDTraditional::storage(false, $updates['bd_storage']);
            if ($invalidStorage)
            {
                $updates['bd_storage'] = self::setting('storage', '');
                if ($updates['bd_mode'] === 'traditional' && !self::traditional()
                    && !BoredBDTraditional::storage(false, $updates['bd_storage']))
                    $updates['bd_mode'] = 'board';
                $_SESSION['bd_storage_rejected'] = true;
            }
            else
                unset($_SESSION['bd_storage_rejected']);
            updateSettings($updates);
            redirectexit('action=admin;area=modsettings;sa=boarddownloads');
        }
        self::startPage('bd_settings', $txt['bd_settings']);
        loadTemplate('BoardDownloadsAdmin');
        $context['bd_storage_rejected'] = !empty($_SESSION['bd_storage_rejected']);
        unset($_SESSION['bd_storage_rejected']);
        $context['bd_storage_warning'] = (self::traditional() || self::setting('storage', '') !== '') && !BoredBDTraditional::storage(false);
        $context['bd_configured_boards'] = self::ids(self::setting('boards'));
        $context['bd_all_boards'] = self::boardList();
        $context['bd_integrations_available'] = $integrations;
        $context['bd_settings'] = array(
            'mode' => self::traditional() ? 'traditional' : 'board',
            'storage' => self::setting('storage', ''),
            'max_mb' => (int) self::setting('max_mb', 100),
            'enabled' => (bool) self::setting('enabled', 1),
            'show_menu' => (bool) self::setting('show_menu', 1),
            'tags' => (bool) self::setting('tags', 1),
            'digest' => (bool) self::setting('digest', 1),
            'insights' => (bool) self::setting('insights', 1),
            'activity' => (bool) self::setting('activity', 1),
            'knowledge' => (bool) self::setting('knowledge', 1),
            'events' => (bool) self::setting('events', 1),
            'extensions' => implode(',', self::extensions()),
            'page_size' => (int) self::setting('page_size', 15),
        );
    }
}

// SMF 2.1 Modification Settings dispatch expects a named function.
function bored_bd_modsettings() { BoredBoardDownloads_Admin::settings(); }
