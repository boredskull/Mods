<?php
if (!defined('SMF')) die('No direct access');
$txt['bsba_title']='Ban Appeals';
$txt['bsba_mail_subject']='Verify your ban appeal';
$txt['bsba_mail_body']='An appeal was requested for your account on %1$s.

Verify your email and submit your appeal within one hour:
%2$s

If you did not request this, ignore this email.';
$txt['bsba_disabled']='Ban appeals are not available.';
$txt['bsba_submitted']='Your appeal has been submitted to the moderation team.';
$txt['bsba_verify_failed']='Verification failed or this appeal was already submitted.';
$txt['bsba_verify_valid']='Email link valid. Confirm below to submit your appeal.';
$txt['bsba_verify_invalid']='This verification link is invalid, expired, or has already been used.';
$txt['bsba_request_failed']='Unable to process request. Please try again later.';
$txt['bsba_invalid_request']='Enter your account name, registered email and an appeal of 30 to 6,000 characters.';
$txt['bsba_request_received']='If the details match an eligible banned account, a verification link will be emailed. Check your inbox; delivery may take a few minutes.';
$txt['bsba_csrf_error']='Security check failed. Reload the form.';
$txt['bsba_heading']='Appeal a forum ban';
$txt['bsba_intro1']='You may submit';
$txt['bsba_intro2']='one appeal per qualifying account ban';
$txt['bsba_intro3']='Email verification is required. Submitting an appeal does not remove or suspend your ban.';
$txt['bsba_confirm']='Confirm and submit appeal';
$txt['bsba_website']='Website';
$txt['bsba_account']='Account name';
$txt['bsba_email']='Registered email address';
$txt['bsba_reason']='Why should we reconsider the ban?';
$txt['bsba_request_button']='Request email verification';
$txt['bsba_length_error']='Appeal must contain between 30 and 6,000 characters.';
$txt['bsba_email_changed']='Account email changed.';
$txt['bsba_inactive_ban']='Original ban is no longer active.';
$txt['bsba_consumed']='Verification already consumed.';
$txt['bsba_appeal_save_failed']='Appeal could not be saved.';
$txt['bsba_audit_failed']='Audit log could not be recorded.';
$txt['bsba_not_found']='Appeal not found.';
$txt['bsba_note_failed']='Review note could not be saved.';
$txt['bsba_decision_unknown']='Unknown decision.';
$txt['bsba_closed']='This appeal is no longer open.';
$txt['bsba_ban_missing']='Original ban not found.';
$txt['bsba_shared_ban']='Shared or non-member-specific ban. Review it manually in SMF Ban Manager.';
$txt['bsba_shorten_disabled']='Shortening disabled.';
$txt['bsba_hours_invalid']='Choose 1–8760 hours.';
$txt['bsba_expiry_earlier']='The new expiry must be earlier than the current expiry.';
$txt['bsba_review_updated']='Review updated.';
$txt['bsba_decision_saved']='Decision saved.';
$txt['bsba_indefinite']='Indefinite';
$txt['bsba_safe_help']='Lift and shorten are permitted only for exclusive member-ID ban groups. Shared or IP/email bans must be handled in SMF Ban Manager.';
$txt['bsba_shorten_hours']='Shorten to (hours from now):';
$txt['bsba_internal_note']='Internal decision note';
$txt['bsba_private_notes']='Private review notes';
$txt['bsba_public_url']='Public appeal URL:';
$txt['bsba_save_review']='Save review update';
$txt['bsba_none']='No appeals found.';
$txt['bsba_action_log']='Appeal action log';
$txt['bsba_add_note']='Add private note';
$txt['bsba_decision_note']='Decision note:';
$txt['bsba_assigned']='Assigned to:';
$txt['bsba_shorten']='Shorten ban';
$txt['bsba_ban_notes']='Ban notes:';
$txt['bsba_unassigned']='Unassigned';
$txt['bsba_assign']='Assign to';
$txt['bsba_appeal_number']='Appeal #';
$txt['bsba_lift']='Lift ban';
$txt['bsba_ban_reason']='Reason:';
$txt['bsba_expiry']='Expiry:';
$txt['bsba_appeal']='Appeal:';
$txt['bsba_member']='Member ';
$txt['bsba_ban']='Ban:';
$txt['bsba_deny']='Deny';
$txt['bsba_enabled']='Enable public ban appeals';
$txt['bsba_allow_shortening']='Permit shortening safe member-only ban groups';

$txt['bsba_transaction_failed']='Database transaction could not be completed.';
$txt['bsba_assignment_updated']='Assignment updated';
$txt['bsba_email_verified']='Email verified';
$txt['bsba_open_queue']='Open the staff appeal queue';
$txt['bsba_status_open']='Open';
$txt['bsba_status_denied']='Denied';
$txt['bsba_status_lifted']='Lifted';
$txt['bsba_status_shortened']='Shortened';
$txt['bsba_status_submitted']='Submitted';
$txt['bsba_status_review_note']='Review note';
$txt['bsba_status_deny']='Denied';
$txt['bsba_status_lift']='Lifted';
$txt['bsba_status_shorten']='Shortened';
$txt['bsba_system']='System';

// 1.1.0
$txt['bsba_credits']='Ban Appeals %s %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';
$txt['bsba_reappeal_days']='Allow a new appeal after (days)';
$txt['bsba_reappeal_days_desc']='After a denied, shortened or closed decision, the member may appeal the same ban again once this many days have passed. The earlier appeal is kept as a note in the same case. 0 = one appeal per ban.';
$txt['bsba_reason_help']='30 to 6,000 characters. Explain what happened and why the ban should be reconsidered.';
$txt['bsba_filter_all']='All';
$txt['bsba_status_closed']='Closed';
$txt['bsba_status_close']='Closed';
$txt['bsba_status_resubmitted']='Resubmitted';
$txt['bsba_close']='Close without changing the ban';
$txt['bsba_close_help']='Use Close when the ban was already removed or changed elsewhere, or no decision is needed.';
$txt['bsba_lift_confirm']='Lift this ban now?';
$txt['bsba_ban_removed']='This ban no longer exists. Deny or close the appeal.';
$txt['bsba_deleted_member']='Deleted member';
$txt['bsba_previous_appeal']='Previous appeal (%1$s, %2$s UTC):
%3$s

Decision note: %4$s';
$txt['bsba_decision_mail_subject']='Your ban appeal on %s';
$txt['bsba_decision_mail_body']='Hello %1$s,

Your ban appeal on %2$s has been reviewed.

%3$s';
$txt['bsba_decision_mail_reply']='Message from the moderation team:';
$txt['bsba_outcome_deny']='Outcome: the appeal was denied and the ban remains in place.';
$txt['bsba_outcome_lift']='Outcome: the ban has been lifted. You may need to log in again.';
$txt['bsba_outcome_shorten']='Outcome: the ban has been shortened and now ends on %s.';
$txt['bsba_outcome_close']='Outcome: the appeal was closed without changing the ban.';

// 1.2.0
$txt['bsba_admin_desc']='Let banned members appeal, and choose how staff and members are told about it.';
$txt['bsba_actor']='By';
$txt['bsba_rate_limit']='Too many requests. Please try again in an hour.';
$txt['bsba_note_long']='Too long. The limit is 2,000 characters.';
$txt['bsba_assignee_group']='That person isn\'t active or can\'t manage bans.';
$txt['bsba_ban_link']='Link to the appeal form on SMF\'s ban messages';
$txt['bsba_ban_link_desc']='Banned members see the link under the ban message, at login and in the "banned from posting" notice.';
$txt['bsba_ban_link_text']='If this ban is on your account, you can appeal it';
$txt['bsba_keep_days']='Clear closed appeals after (days)';
$txt['bsba_keep_days_desc']='Removes the appeal text, messages and notes from cases closed this long ago. The outcome stays, so the limit on appeals still works. 0 = keep everything.';
$txt['bsba_notify_member']='Email members when their appeal arrives and when it is decided';
$txt['bsba_notify_member_desc']='Sent in the member\'s language to the account\'s current email address, with a private link to their appeal. Internal notes are never sent.';
$txt['bsba_notify_staff']='Email staff about new appeals and member replies';
$txt['bsba_notify_staff_desc']='Goes to active administrators (up to 50). Replies go to the assigned reviewer if there is one.';
$txt['bsba_replies_setting']='Saved replies';
$txt['bsba_replies_desc']='Ready-made messages to pick from when answering an appeal. Put the name on the first line and the message below it. Separate replies with a line containing only ---';
$txt['bsba_saved_replies']='Saved replies:';
$txt['bsba_saved_replies_pick']='Choose one to fill in the message';
$txt['bsba_back']='Back to the queue';
$txt['bsba_find']='Member name or appeal number';
$txt['bsba_find_button']='Find';
$txt['bsba_mine']='Assigned to me';
$txt['bsba_column_appeal']='Appeal';
$txt['bsba_column_ban']='Ban';
$txt['bsba_column_assigned']='Assigned to';
$txt['bsba_column_updated']='Updated';
$txt['bsba_ban_removed_short']='This ban no longer exists.';
$txt['bsba_cleared']='Text cleared';
$txt['bsba_waiting_member']='Waiting for the member';
$txt['bsba_waiting_replied']='Member replied';
$txt['bsba_other_appeals']='Other appeals by this member:';
$txt['bsba_to_member']='to the member';
$txt['bsba_from_member']='from the member';
$txt['bsba_respond']='Respond';
$txt['bsba_reply_to_member']='Message to the member';
$txt['bsba_reply_help']='Emailed with your decision, or on its own as a question.';
$txt['bsba_reply_help_off']='Decision emails are off, so members only see this on their appeal page. Questions are always emailed.';
$txt['bsba_send_message']='Ask the member';
$txt['bsba_send_message_help']='Emails the message and keeps the appeal open. The member can answer once.';
$txt['bsba_message_sent']='Message sent. The appeal stays open.';
$txt['bsba_message_empty']='Write a message first.';
$txt['bsba_message_no_member']='This account has no email address to write to.';
$txt['bsba_history']='History';
$txt['bsba_history_show']='Show the history of this appeal';
$txt['bsba_status_message']='Message to member';
$txt['bsba_status_member_reply']='Member replied';
$txt['bsba_case_heading']='Your ban appeal';
$txt['bsba_case_status']='Status:';
$txt['bsba_case_text']='What you wrote';
$txt['bsba_case_from_staff']='From the moderation team';
$txt['bsba_case_from_you']='From you';
$txt['bsba_case_reply']='Your answer';
$txt['bsba_case_reply_help']='Up to 2,000 characters. You can answer each message once.';
$txt['bsba_case_reply_button']='Send answer';
$txt['bsba_case_replied']='Your answer has been sent.';
$txt['bsba_case_invalid']='This link is invalid. If your account\'s email address has changed, older links stop working.';
$txt['bsba_case_follow']='Follow your appeal here. Keep this link private:';
$txt['bsba_reply_length']='Write an answer of up to 2,000 characters.';
$txt['bsba_reply_closed']='This appeal isn\'t waiting for an answer from you.';
$txt['bsba_mail_case_link']='See your appeal (keep this link private):';
$txt['bsba_mail_reply_link']='Answer here (keep this link private):';
$txt['bsba_receipt_mail_subject']='We have your ban appeal on %s';
$txt['bsba_receipt_mail_body']='Hello %1$s,

Your ban appeal on %2$s has reached the moderation team. Your ban stays in place while they look at it.';
$txt['bsba_question_mail_subject']='A question about your ban appeal on %s';
$txt['bsba_question_mail_body']='Hello %1$s,

The moderation team on %2$s has a question about your ban appeal:

%3$s';
$txt['bsba_staff_mail_subject']='New ban appeal on %s';
$txt['bsba_staff_mail_body']='A new ban appeal from %1$s has been verified and is waiting for review:
%2$s';
$txt['bsba_staff_reply_mail_subject']='Reply to a ban appeal on %s';
$txt['bsba_staff_reply_mail_body']='%1$s has answered your question about their ban appeal:
%2$s';
