<?php
/**
 * BoredSkull Scheduled Topics 1.1.0: hooks. This file loads on every page, so keep it small.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 * Hooks only; no SMF core/theme source edits.
 */
if (!defined('SMF')) exit;
define('BST_VERSION', '1.1.0');

function BST_actions(&$actions) { $actions['bstschedule'] = array('ScheduledTopicsQueue.php','BST_dispatch'); }
function BST_credits()
{
 global $context,$txt;
 loadLanguage('ScheduledTopicsMenu', '', false);
 $context['credits_modifications'][] = sprintf($txt['bst_credits'], BST_VERSION);
}
function BST_admin_areas(&$areas)
{
 global $txt;
 loadLanguage('ScheduledTopicsMenu', '', false);
 if (isset($areas['config']['areas']['modsettings']))
  $areas['config']['areas']['modsettings']['subsections']['bst'] = array($txt['bst']);
}
function BST_admin_tabs(&$subActions)
{
 global $context, $sourcedir, $txt;
 loadLanguage('ScheduledTopicsMenu', '', false);
 if (isset($_REQUEST['sa']) && $_REQUEST['sa'] === 'bst') require_once($sourcedir . '/ScheduledTopicsQueue.php');
 $subActions['bst'] = 'BST_admin';
 $context[$context['admin_menu_name']]['tab_data']['tabs']['bst'] = array('description'=>$txt['bst_description']);
}
function BST_authorized()
{
 global $user_info,$modSettings;
 return !empty($user_info['id']) && empty($user_info['is_guest']) && !empty($modSettings['bst_enabled']) && (allowedTo('admin_forum') || !empty($modSettings['bst_members'])) && !BST_restricted_request();
}
/** Do not grant member scheduling to muted, moderated or banned sessions. */
function BST_restricted_request()
{
 global $user_info,$modSettings;
 if (!empty($_SESSION['ban']['cannot_post']) || !empty($_SESSION['ban']['cannot_access']) || !empty($_SESSION['ban']['cannot_login'])) return true;
 $warning=(int)($user_info['warning']??0);
 return (!empty($modSettings['warning_mute']) && $warning >= (int)$modSettings['warning_mute']) || (!empty($modSettings['warning_moderate']) && $warning >= (int)$modSettings['warning_moderate']);
}
/** Older character sets can't store emoji, so SMF saves them as codes. Turn those back into emoji after reading. */
function BST_decode($text)
{
 return preg_replace_callback('~&#(\d{5,7});~', function($m) {return $m[1]>=0x10000 && $m[1]<=0x10FFFF ? mb_chr((int)$m[1], 'UTF-8') : $m[0];}, (string)$text);
}
function BST_post_end()
{
 global $context,$scripturl,$board,$topic,$txt;
 if (empty($board) || !empty($topic) || !empty($context['current_topic']) || !empty($context['make_event']) || !empty($context['make_poll']) || !empty($context['editing']) || !empty($_REQUEST['msg']) || isset($_REQUEST['xml']) || !BST_authorized() || !allowedTo('post_new')) return;
 loadLanguage('ScheduledTopicsMenu', '', false);
 $link = htmlspecialchars($scripturl . '?action=bstschedule;sa=compose;board=' . (int)$board, ENT_QUOTES, 'UTF-8');
 $label = htmlspecialchars($txt['bst_schedule_instead'], ENT_QUOTES, 'UTF-8');
 $context['posting_fields']['bst_schedule'] = array(
  'label'=>array('html'=>'<span>'.htmlspecialchars($txt['bst_title'], ENT_QUOTES, 'UTF-8').'</span>'),
  'input'=>array('type'=>'text','html'=>'<a class="button" href="'.$link.'">'.$label.'</a> <span class="smalltext">'.htmlspecialchars($txt['bst_schedule_help'], ENT_QUOTES, 'UTF-8').'</span>')
 );
}
