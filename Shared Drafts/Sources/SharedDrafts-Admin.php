<?php
/** Shared Drafts 1.2.0 settings page. ISC licence. */
if (!defined('SMF')) die('No direct access');
require_once(__DIR__.'/SharedDrafts.php');

function BSD_admin_page()
{
 global $context, $modSettings, $scripturl, $smcFunc;
 BSD_language(); isAllowedTo('admin_forum');
 $groups = array();
 // Administrators always have access, and board moderators only exist inside a board.
 $r = $smcFunc['db_query']('', 'SELECT id_group,group_name,min_posts FROM {db_prefix}membergroups WHERE id_group NOT IN (1,3) ORDER BY min_posts,group_name');
 while ($row = $smcFunc['db_fetch_assoc']($r)) $groups[(int)$row['id_group']] = $row;
 $smcFunc['db_free_result']($r);
 if (isset($_POST['bsd_save']))
 {
  checkSession('post');
  $chosen = array_map('intval', (array)($_POST['bsd_groups'] ?? array()));
  $save = array('bsd_groups' => implode(',', array_intersect(array_keys($groups), $chosen)), 'bsd_keep_days' => min(3650, max(0, (int)($_POST['bsd_keep_days'] ?? 0))));
  foreach (array('bsd_enabled', 'bsd_use_editor', 'bsd_menu_button', 'bsd_alerts') as $key) $save[$key] = empty($_POST[$key]) ? 0 : 1;
  updateSettings($save);
  $_SESSION['adm-save'] = true;
  redirectexit('action=admin;area=modsettings;sa=bsd');
 }
 if (!empty($context['admin_menu_name'])) $context[$context['admin_menu_name']]['tab_data']['tabs']['bsd'] = array('label' => BSD_text('title'), 'description' => BSD_text('admin_desc'));
 $context['bsd_saved'] = !empty($_SESSION['adm-save']); unset($_SESSION['adm-save']);
 $context['bsd_groups'] = $groups;
 $context['bsd_chosen'] = BSD_groups();
 $context['page_title'] = BSD_text('title');
 loadTemplate('SharedDrafts'); $context['sub_template'] = 'bsd_admin';
}
