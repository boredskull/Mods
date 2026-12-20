<?php
/**
 * Topic Tags & Prefixes - SMF 2.1.x
 * Settings, and prefix and tag management.
 * (c) 2026 BoredSkull. ISC License.
 * @version 1.1.0
 */
if (!defined('SMF'))
    die('No direct access');

require_once(dirname(__FILE__) . '/TopicTags-Pages.php');

class BoredTopicTags_Admin extends BoredTopicTags_Pages
{
    public static function admin()
    {
        global $context, $smcFunc, $txt;
        isAllowedTo('admin_forum');
        self::boot();
        self::attachAssets();
        loadTemplate('TopicTagsAdmin');
        $context['page_title'] = $txt['tp_admin'];
        $sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) ? $_REQUEST['sa'] : 'settings';
        if (isset($_POST['tp_save_settings']))
        {
            checkSession('post');
            updateSettings(array(
                'tp_enabled' => isset($_POST['enabled']) ? 1 : 0,
                'tp_tags_enabled' => isset($_POST['tags_enabled']) ? 1 : 0,
                'tp_prefixes_enabled' => isset($_POST['prefixes_enabled']) ? 1 : 0,
                'tp_follow_enabled' => isset($_POST['follow_enabled']) ? 1 : 0,
                'tp_member_tags' => isset($_POST['member_tags']) ? 1 : 0,
                'tp_max_tags' => max(1, min(12, (int) (isset($_POST['max_tags']) ? $_POST['max_tags'] : 5))),
            ));
            redirectexit('action=admin;area=topiclabels;saved');
        }
        if (isset($_POST['tp_save_prefix']))
        {
            checkSession('post');
            $name = self::cleanName(isset($_POST['name']) ? $_POST['name'] : '', 40);
            $color = isset($_POST['color']) ? trim((string) $_POST['color']) : '#3779ad';
            if (!preg_match('~^#[0-9a-fA-F]{6}$~', $color)) $color = '#3779ad';
            if ($name === '') fatal_lang_error('no_access', false);
            $boardInput = isset($_POST['boards']) && is_scalar($_POST['boards']) ? $_POST['boards'] : '';
            $boards = array_values(array_unique(array_filter(array_map('intval', explode(',', $boardInput)))));
            $parts = array();
            foreach ($boards as $b)
            {
                if (strlen(implode(',', array_merge($parts, array($b)))) > 255 || count($parts) >= 50) break;
                $parts[] = $b;
            }
            $ids = implode(',', $parts);
            $order = max(0, min(10000, (int) (isset($_POST['sort_order']) ? $_POST['sort_order'] : 0)));
            $enabled = isset($_POST['prefix_enabled']) ? 1 : 0;
            $id = isset($_POST['id_prefix']) ? (int) $_POST['id_prefix'] : 0;
            if ($id)
                $smcFunc['db_query']('', 'UPDATE {db_prefix}tp_prefixes SET name = {string:name}, color = {string:color}, board_ids = {string:boards}, sort_order = {int:sort}, enabled = {int:enabled} WHERE id_prefix = {int:id}',
                    array('name' => $name, 'color' => $color, 'boards' => $ids, 'sort' => $order, 'enabled' => $enabled, 'id' => $id));
            else
                $smcFunc['db_insert']('insert', '{db_prefix}tp_prefixes', array('name' => 'string-40', 'color' => 'string-7', 'board_ids' => 'string-255', 'sort_order' => 'int', 'enabled' => 'int'), array($name, $color, $ids, $order, $enabled), array('id_prefix'));
            self::clearCache();
            redirectexit('action=admin;area=topiclabels;sa=prefixes');
        }
        if (isset($_POST['tp_delete_prefix']))
        {
            checkSession('post');
            $id = max(0, (int) $_POST['id_prefix']);
            $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_topic_prefix WHERE id_prefix = {int:id}', array('id' => $id));
            $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_prefixes WHERE id_prefix = {int:id}', array('id' => $id));
            self::clearCache();
            redirectexit('action=admin;area=topiclabels;sa=prefixes');
        }
        if (isset($_POST['tp_tag_action']))
        {
            checkSession('post');
            $id = max(0, (int) $_POST['id_tag']);
            $action = (string) $_POST['tp_tag_action'];
            if ($action === 'delete')
            {
                $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_topic_tags WHERE id_tag = {int:id}', array('id' => $id));
                $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_follows WHERE id_tag = {int:id}', array('id' => $id));
                $smcFunc['db_query']('', 'DELETE FROM {db_prefix}tp_tags WHERE id_tag = {int:id}', array('id' => $id));
            }
            elseif ($action === 'rename')
            {
                // A comma would split it in two on the label editor.
                $name = self::cleanName(str_replace(',', ' ', isset($_POST['name']) && is_string($_POST['name']) ? $_POST['name'] : ''), 30);
                if ($name !== '')
                    $smcFunc['db_query']('', 'UPDATE {db_prefix}tp_tags SET name = {string:name} WHERE id_tag = {int:id}', array('name' => $name, 'id' => $id));
            }
            elseif ($action === 'disable' || $action === 'enable')
                $smcFunc['db_query']('', 'UPDATE {db_prefix}tp_tags SET enabled = {int:on} WHERE id_tag = {int:id}', array('on' => $action === 'enable' ? 1 : 0, 'id' => $id));
            self::clearCache();
            redirectexit('action=admin;area=topiclabels;sa=tags');
        }
        if ($sa === 'prefixes')
        {
            $edit = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
            $all = self::allPrefixes();
            $context['tp'] = array('mode' => 'admin_prefixes', 'prefixes' => $all, 'edit' => isset($all[$edit]) ? $all[$edit] : null);
            $context['sub_template'] = 'tp_admin_prefixes';
        }
        elseif ($sa === 'tags')
        {
            $r = $smcFunc['db_query']('', 'SELECT id_tag, name, slug, enabled FROM {db_prefix}tp_tags ORDER BY name LIMIT 300', array());
            $tags = array();
            while ($tag = $smcFunc['db_fetch_assoc']($r)) $tags[] = $tag;
            $smcFunc['db_free_result']($r);
            $context['tp'] = array('mode' => 'admin_tags', 'tags' => $tags);
            $context['sub_template'] = 'tp_admin_tags';
        }
        else
        {
            $context['tp'] = array('mode' => 'admin_settings');
            $context['sub_template'] = 'tp_admin_settings';
        }
    }
}

function tp_admin() { BoredTopicTags_Admin::admin(); }
