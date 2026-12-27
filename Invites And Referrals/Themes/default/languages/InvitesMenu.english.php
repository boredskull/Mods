<?php
/**
 * Invites and Referrals - the words needed outside its own pages.
 *
 * @package Invites and Referrals
 * @license ISC
 */

$txt['bsiv_name'] = 'Invites and Referrals';
$txt['bsiv_invites'] = 'Invites';
$txt['bsiv_referrals'] = 'Referrals';
$txt['bsiv_leaderboard'] = 'Top referrers';
$txt['bsiv_manage'] = 'Manage invites';
$txt['bsiv_credits'] = 'Invites and Referrals %s by <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';
$txt['bsiv_who'] = 'Looking at the <a href="%s">invites</a>.';

// Alerts. {member_link}, {reward} and {total} are filled in by SMF.
$txt['alert_invites_joined'] = '{member_link} joined through your invite';
$txt['alert_invites_counted'] = '{member_link} now counts as one of your referrals';
$txt['alert_invites_reward'] = 'You\'ve reached {total} referrals and joined the group {reward}';
$txt['alert_invites_held'] = '{member_link} joined through an invite but shares an IP address, so the referral needs checking';
$txt['alert_invites_expiring'] = 'Your invite "{invite}" hasn\'t been used and runs out soon';
$txt['alert_group_bsiv'] = 'Invites and referrals';
$txt['alert_bsiv_joined'] = 'When someone joins through my invite';
$txt['alert_bsiv_counted'] = 'When a referral of mine counts';
$txt['alert_bsiv_expiring'] = 'When an invite of mine is about to run out';
$txt['alert_bsiv_held'] = 'When a referral needs checking by staff';

// The moderation log.
$txt['modlog_ac_bsiv_cancel'] = 'Cancelled the invite code &quot;{code}&quot;';
$txt['modlog_ac_bsiv_restore'] = 'Switched the invite code &quot;{code}&quot; back on';
$txt['modlog_ac_bsiv_cancel_all'] = 'Cancelled every invite made by &quot;{member}&quot;';
$txt['modlog_ac_bsiv_clear'] = 'Cleared old unused invites ({num})';
$txt['modlog_ac_bsiv_count'] = 'Counted &quot;{member}&quot; as a referral by &quot;{referrer}&quot;';
$txt['modlog_ac_bsiv_reject'] = 'Rejected &quot;{member}&quot; as a referral by &quot;{referrer}&quot;';
$txt['modlog_ac_bsiv_credit'] = 'Set who invited &quot;{member}&quot; to &quot;{referrer}&quot;';

// The daily task.
$txt['scheduled_task_bsiv_daily'] = 'Invites and Referrals upkeep';
$txt['scheduled_task_desc_bsiv_daily'] = 'Counts referrals whose waiting time is over, reminds members about invites that are running out, and clears old unused invites and email addresses.';

// Other BoredSkull mods.
$txt['bsiv_trigger'] = 'Referrals counted';
$txt['bsiv_auto_joined'] = 'Someone joined through an invite';
$txt['bsiv_auto_counted'] = 'A referral counted';
$txt['bsiv_api_scope'] = 'Read your referral link and total';
