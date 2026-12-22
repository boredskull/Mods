<?php
// BoredSkull Sign-in & Passkeys 1.1.0 - English. ISC licence.

$txt['bssl_title'] = 'Sign-in & Passkeys';
$txt['bssl_desc'] = 'Let members sign in with Google, Microsoft, Discord, GitHub, Facebook, X, TikTok, Twitch, LinkedIn, GitLab, a Mastodon/fediverse account or your own OpenID Connect server, link those to their existing forum account, and sign in with passkeys instead of a password.';
$txt['bssl_signin_title'] = 'Sign in';
$txt['bssl_profile_title'] = 'Sign-in methods';
$txt['bssl_credits'] = 'Sign-in &amp; Passkeys %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';

// Tabs
$txt['bssl_tab_providers'] = 'Providers';
$txt['bssl_tab_settings'] = 'Settings';
$txt['bssl_tab_accounts'] = 'Linked accounts';
$txt['bssl_tab_log'] = 'Log';

// Provider setup notes
$txt['bssl_setup_google'] = 'Google Cloud Console > APIs & Services > Credentials > Create OAuth client ID (Web application). Add the address below as an authorised redirect URI.';
$txt['bssl_setup_microsoft'] = 'Microsoft Entra > App registrations > New registration. Choose "Accounts in any organisational directory and personal Microsoft accounts", add the address below as a Web redirect URI, then create a client secret.';
$txt['bssl_setup_discord'] = 'Discord Developer Portal > New Application > OAuth2. Add the address below as a redirect and copy the client ID and secret.';
$txt['bssl_setup_github'] = 'GitHub > Settings > Developer settings > OAuth Apps > New OAuth App. Use the address below as the authorisation callback URL.';
$txt['bssl_setup_facebook'] = 'Meta for Developers > Create App > Facebook Login. Add the address below to Valid OAuth Redirect URIs. Facebook may require app review before the public can use it.';
$txt['bssl_setup_x'] = 'X Developer Portal > your app > User authentication settings. Choose OAuth 2.0, type "Web App" (confidential client), and add the address below as the callback URI. X does not share email addresses, so new members type theirs in.';
$txt['bssl_setup_tiktok'] = 'TikTok for Developers > Manage apps > Connect an app > add the Login Kit product and the user.info.basic scope. Add the address below as the Redirect URI (TikTok does not accept query strings, so this is a plain address). TikTok does not share email addresses, so new members type theirs in. A sandbox app only lets the test users you add sign in; for the public you need to submit the app for review with a demo video.';
$txt['bssl_setup_mastodon'] = 'Works with Mastodon and compatible fediverse servers (such as GoToSocial and Akkoma). No setup needed: the forum registers itself with each server the first time someone signs in from it. Fediverse servers do not share email addresses.';
$txt['bssl_setup_twitch'] = 'Twitch Developer Console > Register Your Application. Choose the category "Website Integration" and a confidential client, add the address below as the OAuth Redirect URL, then create a client secret.';
$txt['bssl_setup_linkedin'] = 'LinkedIn Developers > Create app > Products > request "Sign In with LinkedIn using OpenID Connect". Then, under Auth, add the address below as an authorised redirect URL. LinkedIn asks for a company page to create an app.';
$txt['bssl_setup_gitlab'] = 'GitLab > your user settings > Applications > Add new application. Keep "Confidential" ticked, choose the scopes openid, profile and email, and add the address below as the redirect URI.';
$txt['bssl_setup_oidc'] = 'Any other service that supports OpenID Connect, such as Keycloak, Authentik, Auth0, Okta or your own GitLab. Create a confidential client there with the address below as its redirect URI. If the service says an email address is confirmed, the forum believes it, so only use one you trust.';
$txt['bssl_provider_enabled'] = 'Enabled';
$txt['bssl_callback'] = 'Redirect / callback address';
$txt['bssl_callback_help'] = 'Copy this exactly into the provider\'s settings.';
$txt['bssl_client_id'] = 'Client ID';
$txt['bssl_client_key'] = 'Client key';
$txt['bssl_callback_clean_help'] = 'Copy this exactly into the provider\'s settings. The address is a small file (bssl-callback.php) in your forum folder, because some providers refuse longer ones.';
$txt['bssl_client_secret'] = 'Client secret';
$txt['bssl_secret_set'] = 'A secret is saved. Leave empty to keep it.';
$txt['bssl_secret_unset'] = 'Not set yet.';
$txt['bssl_clear_secret'] = 'Clear';
$txt['bssl_setup_page'] = 'Set up at';
$txt['bssl_provider_incomplete'] = 'Switched on, but its buttons won\'t show until the ID and secret are filled in.';
$txt['bssl_provider_on'] = 'On';
$txt['bssl_test'] = 'Test sign-in';
$txt['bssl_test_help'] = 'Save first. You sign in at the provider and come straight back here. Nothing is linked.';
$txt['bssl_test_ok'] = '%1$s works. It sent: name "%2$s", email %3$s.';
$txt['bssl_test_email'] = '%1$s (confirmed)';
$txt['bssl_test_email_not'] = '%1$s (not confirmed)';
$txt['bssl_test_no_email'] = 'none';
$txt['bssl_test_fail'] = '%1$s did not work. The Log tab shows what it said.';
$txt['bssl_oidc_name'] = 'Name on the button';
$txt['bssl_oidc_name_eg'] = 'e.g. Company account';
$txt['bssl_oidc_issuer'] = 'Issuer address';
$txt['bssl_oidc_issuer_help'] = 'The rest is looked up from it when you save. Changing it means members have to link again.';
$txt['bssl_fedi_allow'] = 'Allowed servers';
$txt['bssl_fedi_allow_help'] = 'One per line, e.g. mastodon.social. Leave empty to allow any server.';
$txt['bssl_fedi_known'] = 'Servers this forum is registered with';
$txt['bssl_fedi_known_help'] = 'Forget a server to register again next time.';
$txt['bssl_forget'] = 'Forget';

// Settings
$txt['bssl_set_enabled'] = 'Turn on Sign-in & Passkeys';
$txt['bssl_set_signup'] = 'Allow new accounts through social sign-in';
$txt['bssl_set_signup_help'] = 'Off: social accounts can only be linked to existing forum accounts. On: uses your normal registration rules (agreement, activation, approval). Not available while registration is disabled.';
$txt['bssl_set_approval'] = 'Accounts created through social sign-in always need admin approval';
$txt['bssl_set_lock_email'] = 'New accounts must use the email confirmed by the provider';
$txt['bssl_set_lock_email_help'] = 'On (recommended): when Google, Discord, GitHub, LinkedIn or GitLab confirms the member\'s email, the sign-up form uses it and it can\'t be changed. Providers that don\'t confirm an email (Microsoft, Facebook, X, TikTok, Twitch, Mastodon) still ask for one, with normal activation. Off: members can type a different address, which then goes through normal email activation.';
$txt['bssl_set_passkeys'] = 'Allow passkeys';
$txt['bssl_set_passkeys_help'] = 'Members add passkeys in their profile and sign in with fingerprint, face or device PIN. Members with two-factor authentication are still asked for their code.';
$txt['bssl_set_autofill'] = 'Offer passkeys in the username box';
$txt['bssl_set_autofill_help'] = 'Browsers that support it list the member\'s passkeys when they click the username box on the login form, so one tap signs them in.';
$txt['bssl_set_notify'] = 'Email members when a sign-in method is added or removed';
$txt['bssl_set_notify_help'] = 'Sends a short security email when an account is linked or unlinked, or a passkey is added or removed, so a takeover attempt doesn\'t go unnoticed.';
$txt['bssl_set_max_passkeys'] = 'Passkeys per member';
$txt['bssl_set_rp'] = 'Passkey domain (advanced)';
$txt['bssl_set_rp_help'] = 'Leave empty to use the forum\'s own host name. Only set a parent domain if you know you need it. Changing it stops existing passkeys working.';
$txt['bssl_need_https'] = 'Your forum address doesn\'t start with https://. Passkeys and most providers only work over HTTPS.';
$txt['bssl_save'] = 'Save';
$txt['bssl_saved'] = 'Saved.';

// Accounts & log
$txt['bssl_find_member'] = 'Member name or ID';
$txt['bssl_find'] = 'Find';
$txt['bssl_not_found'] = 'No member has that name or ID.';
$txt['bssl_no_methods'] = 'This member has no linked accounts or passkeys.';
$txt['bssl_recent_links'] = 'Recently linked';
$txt['bssl_member'] = 'Member';
$txt['bssl_provider'] = 'Account';
$txt['bssl_time'] = 'Time';
$txt['bssl_event'] = 'Event';
$txt['bssl_detail'] = 'Detail';
$txt['bssl_none_yet'] = 'Nothing yet.';
$txt['bssl_ev_login'] = 'Signed in';
$txt['bssl_ev_link'] = 'Linked an account';
$txt['bssl_ev_unlink'] = 'Unlinked an account';
$txt['bssl_ev_signup'] = 'Created an account';
$txt['bssl_ev_passkey_add'] = 'Added a passkey';
$txt['bssl_ev_passkey_remove'] = 'Removed a passkey';
$txt['bssl_ev_passkey_fail'] = 'Passkey sign-in failed';
$txt['bssl_ev_instance_add'] = 'Registered with a fediverse server';
$txt['bssl_ev_instance_fail'] = 'Could not register with a fediverse server';
$txt['bssl_ev_provider_fail'] = 'A provider refused';

// Chooser / flows
$txt['bssl_chooser_intro'] = 'Choose how to sign in.';
$txt['bssl_chooser_password'] = 'Or <a href="%1$s">sign in with your username and password</a>.';
$txt['bssl_fedi_label'] = 'Your fediverse server';
$txt['bssl_try_again'] = 'Back to sign in';
$txt['bssl_pending_intro'] = 'No forum account is linked to the %1$s account <strong>%2$s</strong> yet.';
$txt['bssl_pending_have'] = 'I already have a forum account';
$txt['bssl_pending_have_help'] = 'Sign in the way you normally do, and you\'ll be asked to link %1$s so you can use it next time.';
$txt['bssl_pending_email_used'] = 'A forum account already uses %1$s.';
$txt['bssl_pending_signin'] = 'Sign in to link';
$txt['bssl_pending_new'] = 'I\'m new here';
$txt['bssl_pending_new_help'] = 'Create a forum account using your %1$s account.';
$txt['bssl_pending_create'] = 'Create an account';
$txt['bssl_pending_expires'] = 'This choice is kept for 15 minutes.';
$txt['bssl_confirm_title'] = 'Link account';
$txt['bssl_confirm_text'] = 'Link the %1$s account <strong>%2$s</strong> to your forum account <strong>%3$s</strong>? You\'ll then be able to sign in with it.';
$txt['bssl_confirm_yes'] = 'Link it';
$txt['bssl_confirm_no'] = 'Not now';
$txt['bssl_signup_title'] = 'Create your account';
$txt['bssl_signup_intro'] = 'You\'re creating a forum account with %1$s. You can add a password later with "Forgot password".';
$txt['bssl_signup_username'] = 'Username';
$txt['bssl_signup_email'] = 'Email address';
$txt['bssl_signup_email_verified'] = 'Confirmed by your provider.';
$txt['bssl_signup_email_locked'] = 'Confirmed by %1$s. This is the address your account will use; you can change it later in your profile.';
$txt['bssl_signup_email_check'] = 'Used for notifications and account recovery.';
$txt['bssl_signup_agree'] = 'I agree to the <a href="%1$s" target="_blank" rel="noopener">registration agreement</a>.';
$txt['bssl_signup_policy'] = 'I agree to the <a href="%1$s" target="_blank" rel="noopener">privacy policy</a>.';
$txt['bssl_signup_age'] = 'I am at least %1$d years old.';
$txt['bssl_signup_submit'] = 'Create account';
$txt['bssl_signup_approval'] = 'Thanks! Your account has been created and is waiting for approval by an administrator.';
$txt['bssl_signup_activation'] = 'Thanks! Check your email for a link to activate your account.';

// Profile
$txt['bssl_profile_intro'] = 'Sign in faster with an account you already use, or with a passkey on your phone or computer. Linking an account never shares your forum password.';
$txt['bssl_no_password'] = 'You have no password yet, so SMF can\'t let you change your email address or delete your account. You can <a href="%1$s">set one by email</a>.';
$txt['bssl_method_off'] = 'switched off here at the moment';
$txt['bssl_linked_accounts'] = 'Linked accounts';
$txt['bssl_no_links'] = 'No accounts linked yet.';
$txt['bssl_link_more'] = 'Link an account';
$txt['bssl_link_with'] = 'Link %1$s';
$txt['bssl_linked_ok'] = 'Your %1$s account is now linked.';
$txt['bssl_linked_on'] = 'Linked';
$txt['bssl_last_signin'] = 'Last sign-in';
$txt['bssl_never'] = 'Never';
$txt['bssl_unlink'] = 'Unlink';
$txt['bssl_passkeys'] = 'Passkeys';
$txt['bssl_passkey'] = 'Passkey';
$txt['bssl_passkeys_intro'] = 'A passkey signs you in with your fingerprint, face or device PIN. It is stored on your device or in your password manager and cannot be phished.';
$txt['bssl_no_passkeys'] = 'No passkeys yet.';
$txt['bssl_passkey_name'] = 'Name';
$txt['bssl_passkey_name_eg'] = 'e.g. My phone';
$txt['bssl_passkey_default_name'] = 'Passkey';
$txt['bssl_add_passkey'] = 'Add a passkey';
$txt['bssl_added_on'] = 'Added';
$txt['bssl_remove'] = 'Remove';
$txt['bssl_rename'] = 'Rename';

// Script
$txt['bssl_js_or'] = 'Or continue with';
$txt['bssl_js_continue_with'] = 'Continue with %1$s';
$txt['bssl_js_signup_with'] = 'Sign up with %1$s';
$txt['bssl_js_passkey'] = 'Sign in with a passkey';
$txt['bssl_js_fediverse'] = 'Mastodon / fediverse';
$txt['bssl_js_unsupported'] = 'This browser does not support passkeys.';
$txt['bssl_js_already'] = 'This device already has a passkey for your account.';
$txt['bssl_js_cancelled'] = 'Cancelled or not allowed.';
$txt['bssl_js_added'] = 'Passkey added.';
$txt['bssl_js_failed'] = 'That passkey could not be used. Please try again, or sign in another way.';

// Errors
$txt['bssl_err_off'] = 'Social sign-in and passkeys are not available.';
$txt['bssl_err_generic'] = 'Something went wrong. Please try again.';
$txt['bssl_err_curl'] = 'The server cannot make secure connections (cURL is missing). Please tell the administrator.';
$txt['bssl_err_provider'] = 'Could not reach the sign-in provider.';
$txt['bssl_err_provider_off'] = 'That sign-in option is not available.';
$txt['bssl_err_instance'] = 'Could not connect to that fediverse server.';
$txt['bssl_err_instance_name'] = 'Please enter a server name like mastodon.social.';
$txt['bssl_err_instance_blocked'] = 'Sign-in from that server is not allowed here.';
$txt['bssl_err_cookies'] = 'Your browser is blocking cookies from this forum. Allow them to sign in.';
$txt['bssl_err_state'] = 'That sign-in attempt expired or did not start here. Please try again.';
$txt['bssl_err_cancelled'] = 'Sign-in was cancelled.';
$txt['bssl_err_token'] = 'The provider did not confirm the sign-in. Please try again.';
$txt['bssl_err_profile'] = 'The provider did not send your account details.';
$txt['bssl_err_linked_other'] = 'That account is already linked to a different forum member.';
$txt['bssl_err_one_per_provider'] = 'You already have an account from this provider linked. Unlink it first.';
$txt['bssl_err_no_member'] = 'That forum account no longer exists.';
$txt['bssl_err_awaiting_approval'] = 'Your account is waiting for approval by an administrator.';
$txt['bssl_err_not_activated'] = 'Your account has not been activated yet. Check your email for the activation link.';
$txt['bssl_err_banned'] = 'This account cannot sign in.';
$txt['bssl_err_signup_closed'] = 'New accounts cannot be created this way.';
$txt['bssl_err_policy'] = 'Please agree to the privacy policy.';
$txt['bssl_err_agree'] = 'Please agree to the registration agreement.';
$txt['bssl_err_age'] = 'You must be at least %1$d to sign up this way.';
$txt['bssl_err_last_method'] = 'This is your only way to sign in. Add a passkey, link another account, or set a password with "Forgot password" first.';
$txt['bssl_err_allow'] = 'One of the allowed servers isn\'t a server name. Use one per line, like mastodon.social. Nothing was saved.';
$txt['bssl_err_issuer'] = 'The issuer address must start with https://. Nothing was saved.';
$txt['bssl_err_discovery'] = 'No OpenID Connect server answered at that issuer address. Nothing was saved.';
$txt['bssl_err_rp'] = 'The passkey domain must be the forum\'s host name or a parent domain of it.';
$txt['bssl_err_passkey'] = 'That passkey could not be verified.';
$txt['bssl_err_passkey_unknown'] = 'That passkey is not registered here. It may have been removed.';
$txt['bssl_err_passkey_expired'] = 'The passkey request expired. Please try again.';
$txt['bssl_err_passkey_add'] = 'The passkey could not be added';
$txt['bssl_err_passkey_dupe'] = 'That passkey is already registered on this forum.';
$txt['bssl_err_passkey_name'] = 'Please give the passkey a name.';
$txt['bssl_err_instance_flood'] = 'Too many new fediverse servers from your connection. Please try again in an hour.';
$txt['bssl_err_passkey_max'] = 'You have reached the maximum number of passkeys. Remove one first.';
$txt['bssl_err_guest'] = 'Please sign in first.';
$txt['bssl_err_session'] = 'Your session expired. Reload the page and try again.';

// Security email
$txt['bssl_mail_subject'] = 'New sign-in method added at %1$s';
$txt['bssl_mail_what_link'] = 'Your %1$s account (%2$s) was linked.';
$txt['bssl_mail_what_passkey'] = 'A passkey called "%1$s" was added.';
$txt['bssl_mail_subject_removed'] = 'Sign-in method removed at %1$s';
$txt['bssl_mail_what_link_removed'] = 'Your %1$s account (%2$s) was unlinked.';
$txt['bssl_mail_what_passkey_removed'] = 'The passkey called "%1$s" was removed.';
$txt['bssl_mail_body_removed'] = 'Hello %1$s,

A way to sign in was just removed from your forum account:

%2$s

IP address: %3$s

If this was you, there is nothing to do. If it wasn\'t, change your password and check your sign-in methods:
%4$s

%5$s';
$txt['bssl_mail_body'] = 'Hello %1$s,

A new way to sign in was just added to your forum account:

%2$s

IP address: %3$s

If this was you, there is nothing to do. If it wasn\'t, change your password and remove it straight away:
%4$s

%5$s';
