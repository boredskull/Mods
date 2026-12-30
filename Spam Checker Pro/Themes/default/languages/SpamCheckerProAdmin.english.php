<?php
/**
 * Spam Checker Pro 1.1.1 - English: admin area and permissions.
 *
 * @package SpamCheckerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

$txt['scp_tab_services'] = 'Services';
$txt['scp_tab_settings'] = 'Settings';
$txt['scp_tab_scan'] = 'Scan members';
$txt['scp_desc_services'] = 'Choose who to ask. Their answers are added up to one score between 0 and 100%.';
$txt['scp_desc_settings'] = 'Decide what happens at which score.';
$txt['scp_desc_scan'] = 'Look for spammers among the members you already have.';

$txt['scp_sends'] = 'Sends:';
$txt['scp_about_own'] = 'Looks for things staff marked as spam before, throwaway email addresses, many sign-ups from one IP address, scripts that fill in the sign-up form, links in first posts, and words you don\'t want.';
$txt['scp_sends_own'] = 'nothing. This stays on your forum.';
$txt['scp_about_sfs'] = 'A free list of known forum spammers. <a href="https://www.stopforumspam.com/" target="_blank" rel="noopener">stopforumspam.com</a>. Checking needs no key.';
$txt['scp_sends_sfs'] = 'IP address, email address and name.';
$txt['scp_about_cleantalk'] = 'A paid service that judges sign-ups and posts. <a href="https://cleantalk.org/" target="_blank" rel="noopener">cleantalk.org</a>';
$txt['scp_sends_cleantalk'] = 'IP address, email address, name, browser details, and the text of posts and profiles.';
$txt['scp_about_akismet'] = 'Judges posts and sign-ups. Free for personal sites, paid for others. <a href="https://akismet.com/" target="_blank" rel="noopener">akismet.com</a>';
$txt['scp_sends_akismet'] = 'IP address, email address, name, browser details, and the text of posts and profiles.';
$txt['scp_about_abuseipdb'] = 'Reports about bad IP addresses. The free plan covers 1,000 checks a day. <a href="https://www.abuseipdb.com/" target="_blank" rel="noopener">abuseipdb.com</a>';
$txt['scp_sends_abuseipdb'] = 'IP address.';
$txt['scp_about_honeypot'] = 'Knows IP addresses that spam or collect email addresses. Free, IPv4 only. <a href="https://www.projecthoneypot.org/" target="_blank" rel="noopener">projecthoneypot.org</a>';
$txt['scp_sends_honeypot'] = 'IP address.';
$txt['scp_about_ai'] = 'Lets the AI Assistant mod read a post when the others aren\'t sure. Uses the AI, rules and daily limit you set there, and may cost money.';
$txt['scp_sends_ai'] = 'the text of posts and profiles, to the AI you chose.';
$txt['scp_ai_off'] = 'AI Assistant is switched off, so it isn\'t asked.';
$txt['scp_results'] = 'Last 30 days: asked %1$s times, found %2$s suspicious. Staff allowed %3$s of those.';

$txt['scp_weight'] = 'Counts for';
$txt['scp_key'] = 'Key';
$txt['scp_key_sfs'] = 'Key (only for reporting)';
$txt['scp_key_saved'] = 'Saved';
$txt['scp_key_forget'] = 'Forget the key';
$txt['scp_needs_key'] = 'This service needs a key before it does anything.';
$txt['scp_no_key'] = 'no key';
$txt['scp_error_key'] = 'a key for this service is 12 lower-case letters';
$txt['scp_error_dns'] = 'the server got no useful answer to a DNS lookup';
$txt['scp_error_timeout'] = 'no answer in time';
$txt['scp_error_curl'] = 'the server has no cURL extension for PHP';
$txt['scp_test'] = 'Save and test';
$txt['scp_test_ok'] = '%s works.';
$txt['scp_test_bad'] = '%1$s doesn\'t work yet: %2$s';
$txt['scp_problem'] = 'Last problem: %s.';
$txt['scp_paused'] = 'It isn\'t asked again for %s minutes.';
$txt['scp_openssl'] = 'A key couldn\'t be stored safely, so it wasn\'t saved. The server needs PHP\'s OpenSSL extension.';
$txt['scp_hash_email'] = 'Send Stop Forum Spam a fingerprint of the email address instead of the address. More private, but it misses addresses that are only known by their domain';
$txt['scp_report'] = 'Tell the services what staff decided';
$txt['scp_report_sub'] = 'Helps them to get better. Spam is reported to Stop Forum Spam with the name, email address, IP address and the start of the post, if you filled in a key. Akismet and CleanTalk also hear about mistakes.';
$txt['scp_privacy'] = 'These services learn something about your visitors, so say so in your privacy policy. You could use this. It names the services you have switched on:';
$txt['scp_privacy_text'] = 'To keep spam out, we check sign-ups, and the first posts, private messages and profile details of new members. For that we may send your IP address, email address, username and the text of your posts and profile to %s. The text of private messages isn\'t sent.';
$txt['scp_privacy_text_ip'] = 'To keep spam out, we check sign-ups, and the first posts, private messages and profile details of new members. For that we may send your IP address, email address and username to %s.';
$txt['scp_privacy_none'] = 'To keep spam out, we check sign-ups, and the first posts, private messages and profile details of new members. These checks happen on our own server.';
$txt['scp_privacy_ai'] = 'an AI service';

$txt['scp_postmod_off'] = 'Post moderation is off in SMF, so suspicious posts can\'t be hidden. They are only listed for your staff. <a href="%s">Turn it on</a>';
$txt['scp_enabled'] = 'Turn on Spam Checker Pro';
$txt['scp_signups'] = 'Sign-ups';
$txt['scp_check_signups'] = 'Check sign-ups';
$txt['scp_signup_hold'] = 'Hold for approval from';
$txt['scp_signup_hold_sub'] = '0 means never.';
$txt['scp_signup_block'] = 'Refuse from';
$txt['scp_signup_block_sub'] = '0 means never. Refused people can\'t sign up at all, so keep this high.';
$txt['scp_posts'] = 'Posts';
$txt['scp_check_posts'] = 'Check posts by guests and new members';
$txt['scp_check_posts_sub'] = 'Also when they edit a post later.';
$txt['scp_also'] = 'Covers %s too.';
$txt['scp_also_blog'] = 'comments in Blogs Pro';
$txt['scp_also_ad'] = 'ads in Skull Classifieds';
$txt['scp_check_pms'] = 'Check private messages by new members';
$txt['scp_check_pms_sub'] = 'The text is only checked on your forum and never sent to a service. A message can\'t wait, so it\'s refused from the score where a post would be held.';
$txt['scp_check_profiles'] = 'Check signatures and websites of new members';
$txt['scp_check_profiles_sub'] = 'Refused from the same score.';
$txt['scp_trap'] = 'Set a trap for scripts';
$txt['scp_trap_sub'] = 'Adds a box to the sign-up form that people can\'t see. Whoever fills it in gets a high score.';
$txt['scp_first_posts'] = 'Stop checking a member after this many posts';
$txt['scp_first_posts_sub'] = 'Moderators are never checked.';
$txt['scp_trust_level'] = 'Or from this trust level';
$txt['scp_trust_level_sub'] = 'From the Trust Levels mod. 0 means the level doesn\'t matter.';
$txt['scp_post_hold'] = 'Hold for approval from';
$txt['scp_post_hold_sub'] = '0 means never.';
$txt['scp_post_block'] = 'Refuse from';
$txt['scp_post_block_sub'] = '0 means never.';
$txt['scp_words'] = 'Words you don\'t want';
$txt['scp_words_sub'] = 'One word or phrase on each line. They raise the score of what a new member writes.';
$txt['scp_domains'] = 'More throwaway email domains';
$txt['scp_domains_sub'] = 'One on each line, such as example.com. The best known ones are built in.';
$txt['scp_more'] = 'Log and permissions';
$txt['scp_days'] = 'Keep the log for this many days';
$txt['scp_days_sub'] = 'It holds email and IP addresses. Things staff marked as spam are kept for at least 180 days, to recognise them.';

$txt['scp_resting'] = 'it failed a few times, so it rests for up to ten minutes';
$txt['scp_scan_desc'] = 'Compares accounts with Stop Forum Spam and with what staff marked as spam. Nothing is deleted: suspicious accounts go to the Waiting page. Keep this page open while it works.';
$txt['scp_scan_posts'] = 'Members with at most this many posts:';
$txt['scp_scan_start'] = 'Start';
$txt['scp_scan_more'] = 'Carry on';
$txt['scp_scan_stop'] = 'Stop';
$txt['scp_scan_busy'] = 'Checked %1$s of %2$s members. Suspicious: %3$s.';
$txt['scp_scan_done'] = 'Finished. Checked %1$s of %2$s members. Suspicious: %3$s.';
$txt['scp_scan_queue'] = 'See what is waiting';
$txt['scp_scan_sfs'] = 'Stop Forum Spam is switched off, so a scan only finds what staff marked as spam before. You can switch it on under Services.';
$txt['scp_scan_error'] = 'Stop Forum Spam didn\'t answer (%s), so the scan stopped here. Try again in a moment to carry on.';

$txt['permissiongroup_scp'] = 'Spam Checker Pro';
$txt['permissionname_scp_manage'] = 'Handle spam';
$txt['permissionhelp_scp_manage'] = 'See everything that was checked, with email and IP addresses, and allow or delete what is held. The group also needs access to the Moderation Center. Deleting accounts also needs the permission to delete any account.';
$txt['permissionname_scp_exempt'] = 'Post without spam checks';
$txt['permissionhelp_scp_exempt'] = 'Posts by these members are never checked.';
$txt['scp_manage'] = $txt['permissionname_scp_manage'];
$txt['scp_exempt'] = $txt['permissionname_scp_exempt'];
