<?php
/**
 * Invites and Referrals - English.
 *
 * @package Invites and Referrals
 * @license ISC
 */

// Permissions.
$txt['permissiongroup_bsiv'] = 'Invites and Referrals';
$txt['permissionname_bsiv_link'] = 'Have a referral link';
$txt['permissionhelp_bsiv_link'] = 'Get a personal link that gives them credit for people who join.';
$txt['permissionname_bsiv_invite'] = 'Make invites';
$txt['permissionhelp_bsiv_invite'] = 'Make limited invites. When the forum is invite-only, these let people in.';
$txt['permissionname_bsiv_top'] = 'See the top referrers';
$txt['permissionhelp_bsiv_top'] = 'See the leaderboard, and the number of referrals on profiles.';
$txt['permissionname_bsiv_manage'] = 'Manage invites and referrals';
$txt['permissionhelp_bsiv_manage'] = 'See who invited whom, approve or reject referrals, make staff codes and cancel any invite.';
$txt['cannot_bsiv_link'] = 'You\'re not allowed to have a referral link.';
$txt['cannot_bsiv_invite'] = 'You\'re not allowed to make invites.';
$txt['cannot_bsiv_top'] = 'You\'re not allowed to see the top referrers.';
$txt['cannot_bsiv_manage'] = 'You\'re not allowed to manage invites.';

// Admin settings.
$txt['bsiv_enabled'] = 'Turn on invites and referrals';
$txt['bsiv_menu'] = 'Show Invites in the main menu';
$txt['bsiv_t_signup'] = 'Signing up';
$txt['bsiv_only'] = 'Invite-only: nobody can sign up without an invite';
$txt['bsiv_only_help'] = 'People need an invite or a staff code. Members\' own links still earn credit, but don\'t let anyone in. Accounts made in the admin panel don\'t need one.';
$txt['bsiv_field'] = 'Always show the invite box on the sign-up form';
$txt['bsiv_field_help'] = 'When off, it only shows to people who arrive through a link. Invite-only forums always show it.';
$txt['bsiv_names'] = 'Let people type a member\'s name instead of a code';
$txt['bsiv_names_help'] = 'Not used when the forum is invite-only.';
$txt['bsiv_skip_approval'] = 'Invited people don\'t need approval';
$txt['bsiv_skip_approval_help'] = 'Only matters when the forum approves new members. It covers invites and staff codes, but not members\' own links.';
$txt['bsiv_cookie_days'] = 'Remember who sent a visitor for';
$txt['bsiv_cookie_days_help'] = 'Uses a cookie. 0 means only until they close the browser.';
$txt['bsiv_days'] = 'days';
$txt['bsiv_t_invites'] = 'Members\' invites';
$txt['bsiv_per_month'] = 'Invites each member can make in 30 days';
$txt['bsiv_zero'] = '0 means no limit.';
$txt['bsiv_max_uses'] = 'Most people one invite can let in';
$txt['bsiv_expire'] = 'Longest an invite can last';
$txt['bsiv_expire_help'] = '0 lets members choose, including invites that never run out.';
$txt['bsiv_limits_link'] = 'Set different limits for each group';
$txt['bsiv_remind'] = 'Remind members before an unused invite runs out';
$txt['bsiv_remind_help'] = 'They get one alert. 0 turns this off.';
$txt['bsiv_email'] = 'Members can send invites by email';
$txt['bsiv_email_help'] = 'The message is fixed, works for that address only, and nobody is emailed twice in 30 days.';
$txt['bsiv_t_counting'] = 'When a referral counts';
$txt['bsiv_count_posts'] = 'Posts the new member needs';
$txt['bsiv_count_days'] = 'Time since they joined';
$txt['bsiv_hold_ip'] = 'Hold referrals that share an IP address';
$txt['bsiv_hold_ip_help'] = 'If a new member has the same address as whoever invited them, or as someone else they invited, staff decide whether it counts. They can still join.';
$txt['bsiv_t_permissions'] = 'Permissions';
$txt['bsiv_reg_off'] = 'Sign-ups are switched off in the forum\'s registration settings, so invites can\'t let anyone in.';

// The sign-up form.
$txt['bsiv_f_code'] = 'Invite code';
$txt['bsiv_f_who'] = 'Who told you about us?';
$txt['bsiv_field_only'] = 'You need an invite to join.';
$txt['bsiv_field_code'] = 'Optional. Leave it empty if you don\'t have one.';
$txt['bsiv_field_name'] = 'Optional. A member\'s name or an invite code.';
$txt['bsiv_field_from'] = 'Invited by %s.';
$txt['bsiv_bad_unknown'] = 'That invite code isn\'t right, or has been cancelled.';
$txt['bsiv_bad_expired'] = 'That invite has run out. Ask for a new one.';
$txt['bsiv_bad_used'] = 'That invite has already been used.';
$txt['bsiv_bad_email'] = 'That invite is for a different email address.';
$txt['bsiv_bad_name'] = 'There\'s no member or invite with that name. Check it, or leave the box empty.';
$txt['bsiv_bad_needed'] = 'You need an invite to join this forum. Members\' own links don\'t count as one.';
$txt['bsiv_ready'] = 'Your account is ready, so you can log in now.';

// A member's page.
$txt['bsiv_off'] = 'Invites are switched off.';
$txt['bsiv_login'] = 'Please log in to see your invites.';
$txt['bsiv_member'] = 'Member';
$txt['bsiv_joined'] = 'Joined';
$txt['bsiv_posts'] = 'Posts';
$txt['bsiv_n_posts'] = 'Posts: %s';
$txt['bsiv_clicks'] = 'Clicks';
$txt['bsiv_counted'] = 'Counted';
$txt['bsiv_state'] = 'Status';
$txt['bsiv_status_0'] = 'Waiting';
$txt['bsiv_status_1'] = 'Counted';
$txt['bsiv_status_2'] = 'Rejected';
$txt['bsiv_status_3'] = 'Being checked by staff';
$txt['bsiv_not_active'] = 'account not active yet';
$txt['bsiv_rule_none'] = 'People count as soon as they join.';
$txt['bsiv_rule_posts'] = 'People count once they have posted. Posts needed: %d.';
$txt['bsiv_rule_days'] = 'People count once they\'ve been here for a while. Days needed: %d.';
$txt['bsiv_rule_both'] = 'People count once they\'ve posted and been here for a while. Posts needed: %1$d. Days needed: %2$d.';
$txt['bsiv_next_reward'] = 'Referrals to go until you join %2$s: %1$d.';
$txt['bsiv_your_link'] = 'Your link';
$txt['bsiv_link_help'] = 'Share this anywhere. You get the credit when someone joins through it.';
$txt['bsiv_link_help_only'] = 'You get the credit when someone arrives through this, but they\'ll still need an invite to join.';
$txt['bsiv_link_off'] = 'Staff have switched your link off.';
$txt['bsiv_page_help'] = 'Sharing a topic? Paste its address and your link is added:';
$txt['bsiv_page_link'] = 'Link to share';
$txt['bsiv_page_error'] = 'That isn\'t an address on this forum.';
$txt['bsiv_copy'] = 'Copy';
$txt['bsiv_copied'] = 'Copied';
$txt['bsiv_share'] = 'Share';
$txt['bsiv_your_invites'] = 'Your invites';
$txt['bsiv_invites_help'] = 'An invite works for a set number of people, then stops.';
$txt['bsiv_invites_help_only'] = 'This forum is invite-only, so people need one of these to join.';
$txt['bsiv_left'] = 'You can make %1$d more. The limit is %2$d in any 30 days, including cancelled ones.';
$txt['bsiv_none_left'] = 'You\'ve made all the invites you can for now.';
$txt['bsiv_note_who'] = 'Who it\'s for (only you and staff see this)';
$txt['bsiv_people_it_lets'] = 'People it lets in';
$txt['bsiv_works_for'] = 'Works for';
$txt['bsiv_zero_never'] = '0 means it never runs out.';
$txt['bsiv_make'] = 'Make an invite';
$txt['bsiv_send_to'] = 'Or email one to';
$txt['bsiv_send'] = 'Send';
$txt['bsiv_sent'] = 'Your invite is ready. It\'s emailed too, unless that person is already a member or was invited in the last 30 days.';
$txt['bsiv_bad_address'] = 'That doesn\'t look like an email address.';
$txt['bsiv_invite_link'] = 'Invite link';
$txt['bsiv_used_of'] = 'Used %1$d of %2$d';
$txt['bsiv_until'] = 'until %s';
$txt['bsiv_cancel'] = 'Cancel';
$txt['bsiv_cancel_sure'] = 'Cancel this invite? The link will stop working.';
$txt['bsiv_your_people'] = 'People you invited';
$txt['bsiv_no_people'] = 'Nobody yet. Share your link to get started.';
$txt['bsiv_invited_as'] = 'Invited as: %s';
$txt['bsiv_n_cancelled'] = 'Cancelled invites: %s';
$txt['bsiv_n_expired'] = 'Ran out without being used: %s';
$txt['bsiv_state_ok'] = 'Working';
$txt['bsiv_state_unknown'] = 'Cancelled';
$txt['bsiv_state_revoked'] = 'Cancelled';
$txt['bsiv_state_expired'] = 'Run out';
$txt['bsiv_state_used'] = 'Used up';

// The email. Sent as plain text.
$txt['bsiv_mail_subject'] = '%1$s has invited you to %2$s';
$txt['bsiv_mail_body'] = "Hello,\n\n%1\$s is a member of %2\$s and has invited you to join.\n\nUse this link to sign up with this email address:\n%3\$s\n\nIf you're asked for an invite code, it's %4\$s. %5\$s\n\nIf you don't want to join, you can ignore this email.";
$txt['bsiv_mail_until'] = 'It works until %s.';

// The leaderboard and profiles.
$txt['bsiv_period_all'] = 'All time';
$txt['bsiv_period_year'] = 'Last 365 days';
$txt['bsiv_period_month'] = 'Last 30 days';
$txt['bsiv_top_none'] = 'No referrals have counted in this time.';
$txt['bsiv_profile_total'] = 'Referrals counted: %s';
$txt['bsiv_invited_by'] = 'Invited by:';
$txt['bsiv_nobody'] = 'Nobody';

// Staff pages.
$txt['bsiv_tab_people'] = 'Referrals';
$txt['bsiv_tab_codes'] = 'Codes';
$txt['bsiv_tab_rewards'] = 'Rewards';
$txt['bsiv_tab_limits'] = 'Limits';
$txt['bsiv_s_signups'] = 'sign-ups in 30 days';
$txt['bsiv_s_joined'] = 'of them invited';
$txt['bsiv_s_counted'] = 'of those counted';
$txt['bsiv_s_held'] = 'to check';
$txt['bsiv_show'] = 'Show';
$txt['bsiv_show_all'] = 'Everyone';
$txt['bsiv_show_held'] = 'To check';
$txt['bsiv_show_waiting'] = 'Waiting';
$txt['bsiv_show_counted'] = 'Counted';
$txt['bsiv_show_rejected'] = 'Rejected';
$txt['bsiv_name_search'] = 'Name';
$txt['bsiv_none_here'] = 'Nobody to show here.';
$txt['bsiv_credit_member'] = 'Credit';
$txt['bsiv_credit_by'] = 'to';
$txt['bsiv_credit_save'] = 'Set who invited them';
$txt['bsiv_bad_member'] = 'One of those members wasn\'t found.';
$txt['bsiv_bad_loop'] = 'That member is already further up the same chain of invites, so they can\'t be the one who was invited.';
$txt['bsiv_invited_by_short'] = 'Invited by';
$txt['bsiv_no_credit'] = 'Nobody to credit';
$txt['bsiv_same_ip'] = 'Shares an IP address';
$txt['bsiv_do_count'] = 'Count it';
$txt['bsiv_do_reject'] = 'Reject';
$txt['bsiv_do_reject_sure'] = 'Reject this referral? The member keeps their account, and any reward already given stays.';
$txt['bsiv_code'] = 'Code';
$txt['bsiv_type'] = 'Type';
$txt['bsiv_kind_1'] = 'Own link';
$txt['bsiv_kind_2'] = 'Invite';
$txt['bsiv_kind_3'] = 'Staff code';
$txt['bsiv_owner'] = 'Made by';
$txt['bsiv_note'] = 'Note';
$txt['bsiv_note_help'] = 'Only staff see it.';
$txt['bsiv_uses'] = 'Used';
$txt['bsiv_uses_allowed'] = 'Uses allowed';
$txt['bsiv_no_limit'] = 'No limit';
$txt['bsiv_expires'] = 'Runs out';
$txt['bsiv_joins_group'] = 'joins %s';
$txt['bsiv_restore'] = 'Switch back on';
$txt['bsiv_cancel_all'] = 'Cancel all theirs';
$txt['bsiv_cancel_all_sure'] = 'Cancel this member\'s link and every invite they\'ve made?';
$txt['bsiv_no_codes'] = 'There are no codes yet.';
$txt['bsiv_new_codes'] = 'New staff codes';
$txt['bsiv_csv'] = 'Download as CSV';
$txt['bsiv_clear'] = 'Clear unused cancelled and expired invites (%s)';
$txt['bsiv_clear_sure'] = 'Clear every invite that was cancelled or ran out without being used? Members get back any they made in the last 30 days, and the same people could be emailed again.';
$txt['bsiv_cleared'] = 'Old invites cleared.';
$txt['bsiv_batch'] = 'Your new links. You can copy them all from here:';
$txt['bsiv_newcodes_help'] = 'Staff codes let people in without giving anyone the credit. They\'re handy for events, adverts or beta testers.';
$txt['bsiv_amount'] = 'How many codes';
$txt['bsiv_own_code'] = 'Or choose the code yourself';
$txt['bsiv_own_code_help'] = 'Letters, numbers and dashes. Easy codes are easy to guess.';
$txt['bsiv_bad_short'] = 'A code needs at least 4 characters.';
$txt['bsiv_bad_taken'] = 'That code is already in use.';
$txt['bsiv_each_uses'] = 'People each code lets in';
$txt['bsiv_group'] = 'Group to join';
$txt['bsiv_no_group'] = 'None';
$txt['bsiv_make_codes'] = 'Make the codes';
$txt['bsiv_rewards'] = 'Rewards';
$txt['bsiv_rewards_help'] = 'Members join a group when enough of their referrals have counted. Use 0 to remove a reward. Changes apply the next time someone\'s referral counts, and nobody is taken out of a group.';
$txt['bsiv_reward_at'] = 'referrals to join';
$txt['bsiv_never'] = 'Never';
$txt['bsiv_saved'] = 'Rewards saved.';

// Limits.
$txt['bsiv_regular'] = 'Regular members';
$txt['bsiv_limits_help'] = 'How many invites each group can make in 30 days. Leave a group empty to use the usual limit, or use 0 for no limit. Someone in several groups gets the most generous one. Anyone who can manage invites has no limit.';
$txt['bsiv_limits_usual'] = 'The usual limit is %d.';
$txt['bsiv_limits_none'] = 'There is no usual limit at the moment.';
$txt['bsiv_limits_blank'] = 'usual';
$txt['bsiv_limits_saved'] = 'Limits saved.';
