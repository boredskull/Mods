<?php
/**
 * Salesforce Integration: the words on its own pages.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */

$txt['bssf_overview_desc'] = 'Where the connection between your forum and Salesforce stands.';
$txt['bssf_settings_desc'] = 'Choose how your forum works with Salesforce.';
$txt['bssf_connection_desc'] = 'Connect your forum to a Salesforce org.';
$txt['bssf_members_desc'] = 'Send your members to Salesforce, and see how it went.';
$txt['bssf_mapping_desc'] = 'Choose which forum details go in which Salesforce fields.';
$txt['bssf_forms_desc'] = 'Turn forms filled in with Topic Forms into Salesforce leads.';
$txt['bssf_people_desc'] = 'Show Salesforce details on profiles, and give out membergroups by account.';
$txt['bssf_queue_desc'] = 'What is waiting to be sent, and what could not be.';
$txt['bssf_log_desc'] = 'What has happened, for the last 30 days.';

// Status
$txt['bssf_status'] = 'Status';
$txt['bssf_status_unsupported'] = 'Not available on this server';
$txt['bssf_status_unsupported_help'] = 'Something the integration needs is missing. The Overview page shows what.';
$txt['bssf_status_off'] = 'Switched off';
$txt['bssf_status_off_help'] = 'Your server is ready. You can switch the integration on in the settings.';
$txt['bssf_status_waiting'] = 'On, but not connected';
$txt['bssf_status_waiting_help'] = 'It needs a full admin to connect it to Salesforce.';
$txt['bssf_status_ready'] = 'Connected';
$txt['bssf_status_ready_help'] = 'The connection works.';
$txt['bssf_status_paused'] = 'Paused';
$txt['bssf_status_paused_help'] = 'A limit on Salesforce calls was reached. It starts again by itself, and the log says why it stopped.';

// Dashboard
$txt['bssf_dashboard'] = 'At a glance';
$txt['bssf_tile_members'] = 'Members linked';
$txt['bssf_of'] = 'of %s';
$txt['bssf_tile_cases'] = 'Cases';
$txt['bssf_open'] = '%s open topics';
$txt['bssf_tile_leads'] = 'Leads';
$txt['bssf_tile_orders'] = 'Orders';
$txt['bssf_tile_comments'] = 'Replies shared';
$txt['bssf_tile_queue'] = 'Waiting';
$txt['bssf_gave_up'] = '%s failed';
$txt['bssf_tile_calls'] = 'Calls today';
$txt['bssf_org_used'] = '%1$s of %2$s used by the org';
$txt['bssf_last_run'] = 'Last run: %s';
$txt['bssf_never_run'] = 'The scheduled task hasn\'t run yet.';
$txt['bssf_problem_task'] = 'The Salesforce Integration task is switched off in Scheduled Tasks, so nothing is being sent.';
$txt['bssf_problem_late'] = 'The scheduled task hasn\'t run for over two hours. Quiet forums may need a real cron job.';
$txt['bssf_problem_failed'] = 'Some items could not be sent. The Queue page shows why.';
$txt['bssf_problem_emails'] = 'Membergroups are given out by Salesforce account, but this forum doesn\'t check every email address. See the Profiles and groups page.';

// What the server needs
$txt['bssf_server'] = 'Server check';
$txt['bssf_need_curl'] = 'cURL';
$txt['bssf_need_curl_help'] = 'The PHP extension used to contact Salesforce.';
$txt['bssf_need_openssl'] = 'OpenSSL with AES-256-GCM';
$txt['bssf_need_openssl_help'] = 'The PHP extension used to encrypt the connection details.';
$txt['bssf_need_https'] = 'Secure forum address';
$txt['bssf_need_https_help'] = 'The forum\'s address has to start with https://.';
$txt['bssf_met'] = 'Ready';
$txt['bssf_missing'] = 'Missing';
$txt['bssf_version'] = 'Version %s';

// Settings
$txt['bssf_enabled'] = 'Switch on Salesforce Integration';

// Connection
$txt['bssf_domain'] = 'My Domain address';
$txt['bssf_domain_help'] = 'It ends in .my.salesforce.com. You can paste a link from Salesforce.';
$txt['bssf_client'] = 'Consumer key';
$txt['bssf_secret'] = 'Consumer secret';
$txt['bssf_secret_help'] = 'Stored encrypted.';
$txt['bssf_secret_kept'] = 'One is saved. Leave this empty to keep it.';
$txt['bssf_connect'] = 'Save and test';
$txt['bssf_disconnect'] = 'Disconnect';
$txt['bssf_disconnect_sure'] = 'Remove the consumer key and secret from the forum?';
$txt['bssf_connected_to'] = 'Connected to %s';
$txt['bssf_kind_of_live'] = 'This is a live org.';
$txt['bssf_kind_of_sandbox'] = 'This is a sandbox, so nothing here touches live records.';
$txt['bssf_kind_of_develop'] = 'This is a Developer Edition org.';
$txt['bssf_did_connect'] = 'Connected. Salesforce answered.';
$txt['bssf_did_disconnect'] = 'Disconnected.';
$txt['bssf_bad_domain'] = 'That isn\'t a My Domain address. It should end in .my.salesforce.com.';
$txt['bssf_bad_client'] = 'That doesn\'t look like a consumer key.';
$txt['bssf_bad_secret'] = 'Enter the consumer secret. A different address needs it again.';
$txt['bssf_test_failed'] = 'Saved, but the test failed: %s';
$txt['bssf_why_invalid_client_id'] = 'The consumer key is wrong, or it\'s for another org. A new app can take 10 minutes to start working.';
$txt['bssf_why_invalid_client'] = 'The consumer secret is wrong.';
$txt['bssf_why_invalid_grant'] = 'Check that the app has client credentials switched on, with a user to run as.';
$txt['bssf_why_network'] = 'The forum couldn\'t reach Salesforce. Check the address, and that your server allows outgoing connections.';
$txt['bssf_why_API_DISABLED_FOR_ORG'] = 'This Salesforce edition doesn\'t include API access, or the user the app runs as doesn\'t have it.';
$txt['bssf_why_no_details'] = 'The saved secret could not be read. Enter it again.';
$txt['bssf_steps'] = 'Setting up Salesforce';
$txt['bssf_steps_list'] = array(
	'In Salesforce, open Setup, then <strong>External Client App Manager</strong>, and make a new external client app.',
	'Switch on OAuth. Salesforce wants a callback URL: your forum\'s address will do.',
	'Add the scope <strong>Manage user data via APIs (api)</strong>.',
	'Switch on the <strong>client credentials flow</strong> and save.',
	'In the app\'s policies, switch on the client credentials flow there too, and choose the user it runs as. That user\'s permissions decide what the forum can see and change, so give it only what it needs.',
	'Copy the consumer key and secret here, with your My Domain address from Setup > My Domain.',
);

// Signing in with Salesforce
$txt['bssf_sso_title'] = 'Sign in with Salesforce';
$txt['bssf_sso_desc'] = 'Lets people sign in to the forum with a Salesforce user: your staff, or customers with an Experience Cloud login.';
$txt['bssf_sso'] = 'Show the button on the login page';
$txt['bssf_sso_join'] = 'Let new people make an account this way';
$txt['bssf_sso_join_help'] = 'They still accept your agreement, and your registration settings still apply.';
$txt['bssf_sso_site'] = 'Experience Cloud address';
$txt['bssf_sso_site_help'] = 'Only if your customers sign in there. It has to end in .my.site.com. Leave it empty to use your My Domain.';
$txt['bssf_callback'] = 'Callback URL';
$txt['bssf_callback_help'] = 'Add this to the app in Salesforce, along with the scopes openid, email and profile.';
$txt['bssf_bad_site'] = 'That isn\'t an Experience Cloud address. It should be on .my.site.com.';
$txt['bssf_sso_failed'] = 'Signing in with Salesforce didn\'t work. Please try again.';
$txt['bssf_sso_cancelled'] = 'Signing in was cancelled.';
$txt['bssf_sso_cookies'] = 'Your browser has to accept cookies to sign in.';
$txt['bssf_sso_taken'] = 'That Salesforce user is already linked to another member.';
$txt['bssf_sso_exists'] = 'There is already a forum account with that email address. Sign in to it with your password first, then link Salesforce in your profile.';
$txt['bssf_sso_closed'] = 'That Salesforce user isn\'t linked to a forum account. If you have one, sign in to it first, then link Salesforce in your profile.';
$txt['bssf_sso_unverified'] = 'Salesforce hasn\'t checked that user\'s email address, so an account can\'t be made with it.';
$txt['bssf_sso_inactive'] = 'That forum account isn\'t active.';
$txt['bssf_sso_is_linked'] = 'Your forum account is linked, so you can use the Sign in with Salesforce button.';
$txt['bssf_sso_not_linked'] = 'Link a Salesforce user to sign in with it from now on.';
$txt['bssf_sso_link'] = 'Link Salesforce';
$txt['bssf_sso_unlink'] = 'Unlink';
$txt['bssf_join'] = 'Create account';
$txt['bssf_join_help'] = 'Choose a username to finish. You can set a password later from the login page.';
$txt['bssf_join_agree'] = 'I accept the <a href="%s" target="_blank" rel="noopener">registration agreement</a>.';
$txt['bssf_join_policy'] = 'I accept the <a href="%s" target="_blank" rel="noopener">privacy policy</a>.';
$txt['bssf_join_age'] = 'I am at least %d years old.';
$txt['bssf_join_tick'] = 'Please tick every box to carry on.';
$txt['bssf_join_approval'] = 'Your account has been made. An admin has to approve it before you can sign in.';

// Limits and log
$txt['bssf_limits'] = 'Limits';
$txt['bssf_max_calls'] = 'Most calls a day';
$txt['bssf_max_calls_help'] = 'Every org has a daily allowance that everything shares. Use 0 for no limit.';
$txt['bssf_max_usage'] = 'Stop when the org has used';
$txt['bssf_max_usage_help'] = 'Leaves some of the allowance for everything else.';
$txt['bssf_log_calls'] = 'Log every call';
$txt['bssf_log_calls_help'] = 'For finding problems. Errors are always logged.';
$txt['bssf_calls_today'] = 'The forum has made %s calls today.';
$txt['bssf_calls_org'] = 'The whole org has used %1$s of its %2$s.';
$txt['bssf_log_errors'] = 'Show errors only';
$txt['bssf_log_all'] = 'Show everything';
$txt['bssf_log_clear'] = 'Empty the log';
$txt['bssf_did_clear'] = 'Cleared.';
$txt['bssf_none_log'] = 'Nothing has happened yet.';
$txt['bssf_col_when'] = 'When';
$txt['bssf_col_event'] = 'Event';
$txt['bssf_col_detail'] = 'Details';
$txt['bssf_event_connect'] = 'Connection';
$txt['bssf_event_signin'] = 'Forum sign-in';
$txt['bssf_event_call'] = 'Call';
$txt['bssf_event_error'] = 'Error';
$txt['bssf_event_pause'] = 'Paused';
$txt['bssf_event_created'] = 'Member created';
$txt['bssf_event_linked'] = 'Member linked';
$txt['bssf_event_case'] = 'Case created';
$txt['bssf_event_lead'] = 'Lead created';
$txt['bssf_event_status'] = 'Case status';
$txt['bssf_event_groups'] = 'Membergroups';
$txt['bssf_event_order'] = 'Order sent';
$txt['bssf_event_erased'] = 'Deleted from Salesforce';
$txt['bssf_event_sso'] = 'Sign in with Salesforce';

// Members
$txt['bssf_member_object'] = 'Send members as';
$txt['bssf_object_none'] = 'Don\'t send them';
$txt['bssf_object_contact'] = 'Contacts';
$txt['bssf_object_lead'] = 'Leads';
$txt['bssf_member_groups'] = 'Only these membergroups';
$txt['bssf_member_groups_help'] = 'Pick none to send everyone.';
$txt['bssf_overwrite'] = 'Change records that were already there';
$txt['bssf_overwrite_help'] = 'Off means people who were in Salesforce already are only linked. Records the forum made are always kept up to date.';
$txt['bssf_company'] = 'Company name for leads';
$txt['bssf_company_help'] = 'Every lead needs one. Empty uses the forum\'s name.';
$txt['bssf_choose_object'] = 'Choose whether members are sent as contacts or leads in the <a href="%s">settings</a> first.';
$txt['bssf_not_ready'] = 'This needs the integration to be switched on and connected.';
$txt['bssf_member_counts'] = '%1$s of %2$s members are linked';
$txt['bssf_send_one'] = 'Send one member:';
$txt['bssf_send'] = 'Send';
$txt['bssf_send_all'] = 'Queue everyone';
$txt['bssf_send_all_help'] = 'They go in the background. Members who are in Salesforce already are matched by email address.';
$txt['bssf_no_member'] = 'No member has that name.';
$txt['bssf_not_eligible'] = 'That member can\'t be sent. They may not be activated, may be banned, may not be in a chosen group, or may not have agreed to it.';
$txt['bssf_send_failed'] = 'Salesforce refused: %s';
$txt['bssf_did_send_one'] = 'Sent.';
$txt['bssf_did_send_all'] = 'Everyone who can be sent is in the queue.';
$txt['bssf_none_members'] = 'Nobody has been sent yet.';
$txt['bssf_col_member'] = 'Member';
$txt['bssf_col_record'] = 'Salesforce record';
$txt['bssf_col_how'] = 'How';
$txt['bssf_col_state'] = 'State';
$txt['bssf_how_made'] = 'Made by the forum';
$txt['bssf_how_found'] = 'Was there already';
$txt['bssf_state_0'] = 'Linked';
$txt['bssf_state_1'] = 'Refused';
$txt['bssf_state_2'] = 'Deleted in Salesforce';

// Field mapping
$txt['bssf_map_help'] = 'Fields with a * have to be filled in. Clear a line to remove it.';
$txt['bssf_map_field'] = 'Salesforce field';
$txt['bssf_map_source'] = 'Comes from';
$txt['bssf_map_text'] = 'Text, for a fixed value';
$txt['bssf_blank'] = '(none)';
$txt['bssf_map_reset'] = 'Go back to the usual fields';
$txt['bssf_map_missing'] = 'Salesforce needs these too: %s';
$txt['bssf_no_fields'] = 'Couldn\'t read the fields from Salesforce: %s';
$txt['bssf_did_save'] = 'Saved.';
$txt['bssf_did_reset'] = 'Back to the usual fields.';
$txt['bssf_from_text'] = 'Fixed text';
$txt['bssf_from_real_name'] = 'Display name';
$txt['bssf_from_first_name'] = 'First word of the display name';
$txt['bssf_from_last_name'] = 'Rest of the display name';
$txt['bssf_from_member_name'] = 'Username';
$txt['bssf_from_email'] = 'Email address';
$txt['bssf_from_website'] = 'Website';
$txt['bssf_from_birthdate'] = 'Date of birth';
$txt['bssf_from_id'] = 'Member number';
$txt['bssf_from_profile'] = 'Link to their profile';
$txt['bssf_from_about'] = 'Forum name and profile link';
$txt['bssf_from_posts'] = 'Post count';
$txt['bssf_from_registered'] = 'Date registered';
$txt['bssf_from_last_login'] = 'Last visit';
$txt['bssf_from_group'] = 'Membergroup';
$txt['bssf_from_field'] = 'Profile field: %s';
$txt['bssf_from_clubs'] = 'Clubs they\'re in';

// Queue
$txt['bssf_queue_counts'] = '%1$s waiting, %2$s failed';
$txt['bssf_queue_help'] = 'A scheduled task sends them every five minutes. Anything that fails is tried again for about a day, unless Salesforce says it never will work.';
$txt['bssf_run'] = 'Send now';
$txt['bssf_retry'] = 'Try the failed ones again';
$txt['bssf_clear_failed'] = 'Remove the failed ones';
$txt['bssf_did_run'] = 'Done. Anything still listed has to wait or was refused.';
$txt['bssf_did_busy'] = 'The scheduled task is sending them now. Try again in a minute.';
$txt['bssf_did_retry'] = 'They will be tried again.';
$txt['bssf_none_queue'] = 'Nothing is waiting.';
$txt['bssf_col_item'] = 'Item';
$txt['bssf_col_added'] = 'Added';
$txt['bssf_col_tries'] = 'Tries';
$txt['bssf_waiting'] = 'Waiting';
$txt['bssf_failed'] = 'Failed';
$txt['bssf_kind_member'] = 'Member %d';
$txt['bssf_kind_case'] = 'Topic %d';
$txt['bssf_kind_reply'] = 'Reply %d';
$txt['bssf_kind_lead'] = 'Form in topic %d';
$txt['bssf_kind_ticket'] = 'Ticket %d';
$txt['bssf_kind_order'] = 'Order %d';
$txt['bssf_kind_erase'] = 'Delete the record of member %d';

// Cases
$txt['bssf_cases'] = 'Cases';
$txt['bssf_case_boards'] = 'Boards whose new topics become cases';
$txt['bssf_case_replies'] = 'Replies to add as case comments';
$txt['bssf_replies_none'] = 'None';
$txt['bssf_replies_chosen'] = 'Ones that staff pick';
$txt['bssf_replies_all'] = 'All of them';
$txt['bssf_case_origin'] = 'Case origin';
$txt['bssf_case_origin_help'] = 'Empty uses Web.';

// Leads from forms
$txt['bssf_leads'] = 'Leads from forms';
$txt['bssf_lead_source'] = 'Lead source';
$txt['bssf_lead_source_help'] = 'Empty uses Web. Choose the forms on the Lead forms page.';
$txt['bssf_no_forms'] = 'Topic Forms has no forms switched on.';
$txt['bssf_form_on'] = 'Make a lead when this form is filled in';
$txt['bssf_form_description'] = '(description only)';

// Updates from Salesforce
$txt['bssf_post_comments'] = 'Post case comments as replies';
$txt['bssf_post_comments_help'] = 'Only comments marked Public in Salesforce.';
$txt['bssf_post_status'] = 'Post a reply when the status changes';
$txt['bssf_lock_closed'] = 'Lock the topic when the case closes';
$txt['bssf_lock_closed_help'] = 'It is unlocked if the case is opened again.';
$txt['bssf_poster'] = 'Post them as';
$txt['bssf_poster_help'] = 'A member\'s username, or any name to post as a guest. Empty uses Support.';
$txt['bssf_poster_default'] = 'Support';
$txt['bssf_case_minutes'] = 'Check cases every';
$txt['bssf_minutes'] = 'minutes';
$txt['bssf_status_reply'] = 'This case is now: %s';
$txt['bssf_details'] = 'Details on profiles';
$txt['bssf_details_help'] = 'Pick what to show on the profiles of linked members. Who can see it is up to the "See Salesforce details" permission. The forum keeps a copy, updated about once an hour.';
$txt['bssf_groups'] = 'Membergroups by account';
$txt['bssf_groups_help'] = 'Gives linked contacts a membergroup because of their Salesforce account, and takes it back when it no longer applies. It only takes back groups that it gave. Groups with admin or moderating permissions aren\'t offered.';
$txt['bssf_group_field'] = 'Account field:';
$txt['bssf_group_value'] = 'Value';
$txt['bssf_bad_field'] = 'That isn\'t a field\'s API name.';
$txt['bssf_unchecked'] = '<strong>Your forum doesn\'t check every email address.</strong> Members are matched by email, so someone could register with a customer\'s address and get their group. Use email activation for new members, and make members confirm a changed address.';

// Privacy
$txt['bssf_privacy'] = 'Privacy';
$txt['bssf_consent'] = 'Only share members who have agreed';
$txt['bssf_consent_help'] = 'Members choose in their profile. Off shares everyone who hasn\'t said no there.';
$txt['bssf_erase'] = 'Delete records from Salesforce';
$txt['bssf_erase_help'] = 'When a member says no or their account is deleted, delete the contact or lead the forum made. Records that were there already are only unlinked. Cases and orders stay.';
$txt['bssf_profile'] = 'Salesforce';
$txt['bssf_sharing'] = 'Sharing with Salesforce';
$txt['bssf_sharing_help'] = 'This forum uses Salesforce to keep track of its members and answer questions. This is what can be shared about you:';
$txt['bssf_shares_posts'] = 'Topics you start in support boards, and replies to them';
$txt['bssf_shares_forms'] = 'Forms you fill in when you start a topic';
$txt['bssf_shares_tickets'] = 'Support tickets you open';
$txt['bssf_shares_orders'] = 'Orders you pay for in the store';
$txt['bssf_sharing_on'] = 'Your details can be shared.';
$txt['bssf_sharing_off'] = 'Your details aren\'t shared.';
$txt['bssf_sharing_stop'] = 'Stop sharing';
$txt['bssf_sharing_start'] = 'Allow sharing';

// Other BoredSkull mods
$txt['bssf_other_mods'] = 'Other mods';
$txt['bssf_tickets'] = 'Make cases from Tickets Pro tickets';
$txt['bssf_tickets_help'] = 'New tickets only. Replies and staff notes are not sent.';
$txt['bssf_orders'] = 'Make opportunities from Skull Store orders';
$txt['bssf_orders_help'] = 'When an order is paid for.';
$txt['bssf_order_stage'] = 'Opportunity stage';
$txt['bssf_order_stage_help'] = 'Empty uses Closed Won.';
