<?php
/**
 * BoredSkull Shared Drafts 1.2.0 - ISC licence.
 * Hooks and access checks only. SMF loads this file on every page, so the rest lives in
 * SharedDrafts-Workspace.php, SharedDrafts-Publish.php and SharedDrafts-Admin.php.
 */
if (!defined('SMF')) die('No direct access');
define('BSD_VERSION', '1.2.0');

function BSD_language() { loadLanguage('SharedDrafts'); }
function BSD_text($key) { global $txt; return $txt['bsd_'.$key] ?? $key; }
function BSD_actions(&$actions) { $actions['shareddrafts'] = array('SharedDrafts-Workspace.php', 'BSD_dispatch'); }
function BSD_enabled() { global $modSettings; return !empty($modSettings['bsd_enabled']); }
function BSD_groups() { global $modSettings; return array_filter(array_map('intval', explode(',', $modSettings['bsd_groups'] ?? ''))); }
function BSD_staff()
{
 global $user_info;
 if (empty($user_info['id']) || !BSD_enabled()) return false;
 return !empty($user_info['is_admin']) || (bool)array_intersect(array_map('intval', $user_info['groups']), BSD_groups());
}
/** Open drafts the member can see. Totals for each board are kept in a setting, which SMF has already loaded. */
function BSD_open_count()
{
 global $modSettings, $user_info, $smcFunc;
 $stored = $modSettings['bsd_open'] ?? '';
 if ($stored === '') return 0;
 $open = array();
 foreach (explode(',', $stored) as $pair) { $parts = explode(':', $pair); $open[(int)$parts[0]] = (int)($parts[1] ?? 0); }
 if (!empty($user_info['is_admin'])) return array_sum($open);
 // Which of those boards this member can see: looked up again when the totals change, or every five minutes.
 $seen = $_SESSION['bsd_open'] ?? null;
 if (!is_array($seen) || $seen[0] !== $stored || $seen[2] < time() - 300)
 {
  $count = 0;
  $r = $smcFunc['db_query']('', 'SELECT b.id_board FROM {db_prefix}boards AS b WHERE {query_see_board} AND b.id_board IN ({array_int:boards})', array('boards' => array_keys($open)));
  while ($row = $smcFunc['db_fetch_row']($r)) $count += $open[(int)$row[0]];
  $smcFunc['db_free_result']($r);
  $seen = $_SESSION['bsd_open'] = array($stored, $count, time());
 }
 return $seen[1];
}
/** Main menu button for staff, with a count of open drafts. */
function BSD_menu_buttons(&$buttons)
{
 global $scripturl, $modSettings;
 if (empty($modSettings['bsd_menu_button']) || !BSD_staff()) return;
 BSD_language();
 $button = array('title' => BSD_text('title'), 'href' => $scripturl.'?action=shareddrafts', 'show' => true, 'icon' => 'drafts', 'sub_buttons' => array());
 if ($count = BSD_open_count()) $button['amt'] = $count;
 // Before the member list, or at the end if there isn't one.
 $at = array_search('mlist', array_keys($buttons), true);
 if ($at === false) $at = count($buttons);
 $buttons = array_slice($buttons, 0, $at, true) + array('shareddrafts' => $button) + array_slice($buttons, $at, null, true);
}
function BSD_admin_areas(&$areas)
{
 BSD_language();
 if (isset($areas['config']['areas']['modsettings'])) $areas['config']['areas']['modsettings']['subsections']['bsd'] = array(BSD_text('title'));
}
function BSD_admin_tabs(&$subActions)
{
 // Tab data is rebuilt by SMF after this hook runs, so the description is set on the settings page.
 $subActions['bsd'] = 'BSD_admin';
}
function BSD_admin()
{
 global $sourcedir;
 require_once($sourcedir.'/SharedDrafts-Admin.php');
 BSD_admin_page();
}
function BSD_credits()
{
 global $context, $txt; BSD_language();
 $context['credits_modifications'][] = sprintf($txt['bsd_credits'], BSD_VERSION, $txt['by']);
}
/** Text for discussion and "ready" alerts. Checked again here, in case the reader has lost access since. */
function BSD_fetch_alerts(&$alerts)
{
 global $smcFunc, $scripturl;
 $ids = array();
 foreach ($alerts as $key => $alert) if ($alert['content_type'] === 'bsd') { $ids[(int)$alert['content_id']] = true; $alerts[$key]['visible'] = false; }
 if (!$ids || !BSD_staff()) return;
 BSD_language();
 $subjects = array();
 $r = $smcFunc['db_query']('', 'SELECT d.id_draft,d.subject FROM {db_prefix}bsd_drafts AS d INNER JOIN {db_prefix}boards AS b ON (b.id_board=d.id_board) WHERE {query_see_board} AND d.id_draft IN ({array_int:ids})', array('ids' => array_keys($ids)));
 while ($row = $smcFunc['db_fetch_assoc']($r)) $subjects[(int)$row['id_draft']] = $row['subject'];
 $smcFunc['db_free_result']($r);
 foreach ($alerts as $key => $alert)
 {
  if ($alert['content_type'] !== 'bsd' || !isset($subjects[(int)$alert['content_id']])) continue;
  $subject = $smcFunc['htmlspecialchars']($subjects[(int)$alert['content_id']], ENT_QUOTES);
  $alerts[$key]['visible'] = true;
  $alerts[$key]['text'] = sprintf(BSD_text($alert['content_action'] === 'ready' ? 'alert_ready' : 'alert_comment'), $alert['sender_name'], !empty($alert['show_links']) ? '<a href="'.$scripturl.'?action=shareddrafts;sa=view;id='.(int)$alert['content_id'].'">'.$subject.'</a>' : '<strong>'.$subject.'</strong>');
 }
}
/** Remove old records of published drafts, if the forum has asked for that. The topics are never touched. */
function BSD_daily()
{
 global $modSettings, $smcFunc;
 $days = (int)($modSettings['bsd_keep_days'] ?? 0);
 if ($days < 1) return;
 $ids = array();
 $r = $smcFunc['db_query']('', 'SELECT id_draft FROM {db_prefix}bsd_drafts WHERE status={string:published} AND updated_at<{int:cutoff} ORDER BY updated_at LIMIT 200', array('published' => 'published', 'cutoff' => time() - $days * 86400));
 while ($row = $smcFunc['db_fetch_row']($r)) $ids[] = (int)$row[0];
 $smcFunc['db_free_result']($r);
 if ($ids) foreach (array('bsd_revisions', 'bsd_comments', 'bsd_drafts') as $table)
  $smcFunc['db_query']('', 'DELETE FROM {db_prefix}'.$table.' WHERE id_draft IN ({array_int:ids})', array('ids' => $ids));
}
