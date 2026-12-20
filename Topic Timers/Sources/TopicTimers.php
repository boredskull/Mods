<?php
/**
 * BoredSkull Topic Timers 1.1.0 - ISC licence.
 * The small part that loads with a topic. Timers' own page and settings are in TopicTimers-Manage.php,
 * and what happens when a timer is due is in TopicTimers-Run.php.
 */
if (!defined('SMF')) die('No direct access');

function BTT_actions(&$actions) { $actions['topictimers']=array('TopicTimers-Manage.php','BTT_dispatch'); }
/** SMF already knows what this member may do in the topic's board, so the button needs no queries. */
function BTT_buttons(&$buttons)
{
 global $context,$scripturl,$modSettings,$txt,$user_info;
 if (empty($modSettings['btt_enabled']) || empty($context['current_topic']) || empty($context['current_board']) || !empty($user_info['is_guest'])) return;
 if (!allowedTo('lock_any') && !allowedTo('move_any') && !allowedTo('make_sticky')) return;
 loadLanguage('TopicTimers','',false);
 $txt['btt_button']=$txt['btt_button'] ?? 'Topic timer';
 $buttons['btt']=array('text'=>'btt_button','url'=>$scripturl.'?action=topictimers;topic='.(int)$context['current_topic'],'show'=>true);
}
