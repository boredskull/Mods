<?php
// Codeberg Integration
$txt['bscb_title'] = 'Codeberg Integration';
$txt['bscb_desc'] = 'Show releases, issues and pull requests from Codeberg, or any Forgejo or Gitea server, and post updates to a board.';
$txt['bscb_repositories'] = 'Repositories';
$txt['bscb_credits'] = 'Codeberg Integration %s by <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';

// Dashboard
$txt['bscb_dashboard'] = 'Code repositories';
$txt['bscb_no_repo'] = 'That repository isn\'t listed on this forum.';
$txt['bscb_open_on'] = 'Open on %s';
$txt['bscb_release'] = 'Latest release';
$txt['bscb_issues'] = 'Open issues';
$txt['bscb_pulls'] = 'Open pull requests';
$txt['bscb_none_release'] = 'There are no releases yet.';
$txt['bscb_none_issues'] = 'There are no open issues.';
$txt['bscb_none_pulls'] = 'There are no open pull requests.';
$txt['bscb_not_yet'] = 'This hasn\'t been checked yet. Come back in a few minutes.';
$txt['bscb_not_available'] = 'This isn\'t available at the moment.';
$txt['bscb_checked'] = 'Last checked: %s';
$txt['bscb_by'] = 'by %s';
$txt['bscb_comment'] = '%d comment';
$txt['bscb_comments'] = '%d comments';
$txt['bscb_untitled'] = '(no title)';
$txt['bscb_kb'] = 'KB';
$txt['bscb_mb'] = 'MB';

// Posts
$txt['bscb_post_release'] = 'Release %s';
$txt['bscb_subject_issues'] = 'Issue #%1$d: %2$s';
$txt['bscb_subject_pulls'] = 'Pull request #%1$d: %2$s';
$txt['bscb_subject_push'] = 'Commits on %s';
$txt['bscb_post_issues_opened'] = 'Issue %s was opened';
$txt['bscb_post_issues_closed'] = 'Issue %s was closed';
$txt['bscb_post_issues_reopened'] = 'Issue %s was reopened';
$txt['bscb_post_pulls_opened'] = 'Pull request %s was opened';
$txt['bscb_post_pulls_closed'] = 'Pull request %s was closed';
$txt['bscb_post_pulls_merged'] = 'Pull request %s was merged';
$txt['bscb_post_pulls_reopened'] = 'Pull request %s was reopened';
$txt['bscb_post_by'] = 'by %s';
$txt['bscb_post_push'] = 'New commits: %1$d, on %2$s';
$txt['bscb_post_more'] = 'And %d more.';
$txt['bscb_view_release'] = 'View the release';
$txt['bscb_view_on'] = 'View on %s';

// Settings
$txt['bscb_saved'] = 'Settings saved.';
$txt['bscb_set_enabled'] = 'Switch on Codeberg Integration';
$txt['bscb_repos_help'] = 'One public repository on each line, up to %d. For Codeberg, owner/repository is enough. For any other Forgejo or Gitea server, paste the repository\'s full address.';
$txt['bscb_set_issues'] = 'Show open issues';
$txt['bscb_set_pulls'] = 'Show open pull requests';
$txt['bscb_set_panel'] = 'Show links to the repositories above boards and topics';
$txt['bscb_set_panel_help'] = 'Only on the board chosen below, if there is one.';
$txt['bscb_posting'] = 'Posting updates';
$txt['bscb_board'] = 'Post updates to this board';
$txt['bscb_board_help'] = 'New releases, issues and pull requests each get a topic. What happens to them later is added as a reply.';
$txt['bscb_board_none'] = 'Don\'t post updates';
$txt['bscb_set_import'] = 'Also post what\'s already there';
$txt['bscb_set_import_help'] = 'Posts the latest release and the open issues and pull requests of each repository the first time it\'s checked. Up to 46 topics for each.';
$txt['bscb_set_pushes'] = 'Post new commits';
$txt['bscb_set_pushes_help'] = 'Each branch gets one topic. Needs the webhook.';
$txt['bscb_webhook'] = 'Webhook';
$txt['bscb_webhook_help'] = 'Optional. Without it, the forum looks for news every few minutes. With it, updates arrive straight away, and the forum also hears about commits and about issues and pull requests being closed, merged or reopened. Add it in the repository under Settings &gt; Webhooks.';
$txt['bscb_hook_url'] = 'Target URL';
$txt['bscb_hook_type'] = 'Type';
$txt['bscb_hook_type_or'] = ', or Gitea on a Gitea server. Method POST, content type application/json.';
$txt['bscb_hook_events'] = 'Events';
$txt['bscb_hook_events_list'] = 'Push, Release, Issues: Modification, Pull requests: Modification. Any others are ignored.';
$txt['bscb_secret'] = 'Secret';
$txt['bscb_secret_new'] = 'Copy this into the webhook\'s Secret box, then save. It won\'t be shown again.';
$txt['bscb_secret_set'] = 'A secret is saved. Leave this empty to keep it, or enter a new one.';
$txt['bscb_secret_clear'] = 'Remove the secret and refuse all deliveries';
$txt['bscb_hook_last'] = 'Last delivery';
$txt['bscb_hook_never'] = 'None in the last week';
$txt['bscb_bad_repo'] = 'This isn\'t a repository address: %s. Use owner/repository for Codeberg, or a full https:// address for another server.';
$txt['bscb_too_many'] = 'You can list up to %d repositories.';
$txt['bscb_bad_board'] = 'Choose a board from the list.';
$txt['bscb_bad_secret'] = 'The secret must be between 16 and 200 characters long.';
$txt['bscb_no_openssl'] = 'The secret can\'t be stored safely because PHP\'s OpenSSL extension is missing. Ask your host to switch it on.';

// Checks
$txt['bscb_state'] = 'Last checks';
$txt['bscb_repository'] = 'Repository';
$txt['bscb_waiting'] = 'Waiting for the first check';
$txt['bscb_fail_http'] = 'The server answered with error %d';
$txt['bscb_fail_answer'] = 'The answer couldn\'t be read';
$txt['bscb_fail_connect'] = 'Couldn\'t connect to the server';
$txt['bscb_next_try'] = 'Next try: %s';
$txt['bscb_state_help'] = 'The scheduled task checks up to six things every ten minutes, oldest first. Error 404 means the repository is private or doesn\'t exist.';
$txt['bscb_check_now'] = 'Check now';
$txt['bscb_checked_now'] = 'Checked: %d. If more repositories are waiting, press the button again.';
$txt['bscb_nothing_due'] = 'Nothing is due to be checked yet.';
