# BoredSkull Sign-in & Passkeys v1.1.0

SMF 2.1.x, PHP 7.0+ with cURL and OpenSSL, HTTPS forum, MySQL/MariaDB or PostgreSQL. ISC licence.

Social sign-in with **Google, Microsoft, Discord, GitHub, Facebook, X, TikTok, Twitch, LinkedIn, GitLab and Mastodon/fediverse** servers, plus **any OpenID Connect server of your own** (Keycloak, Authentik, Auth0, Okta and others), **linking** those accounts to existing forum accounts, optional **sign-up** through a social account, and passwordless **passkeys**.

Administration > Configuration > Modification Settings > Sign-in & Passkeys. Everything is **off** after install: add provider keys, switch it on under Settings, then press **Test sign-in** on each provider.

## For members
- **Profile > Sign-in methods**: link or unlink accounts (one per provider), add or remove passkeys.
- **Sign-in**: "Continue with …" and "Sign in with a passkey" buttons appear under the normal login form (page and popup), and on `?action=sociallogin`.
- **Not linked yet?** Signing in with an unlinked social account offers:
  - *I already have an account*: sign in the way you normally do (password, passkey or another linked account), then confirm the link. If the provider has confirmed the email address and an account here already uses it, the page says so.
  - *I'm new here* (if allowed): create an account.
- Accounts are **never** linked automatically by matching email addresses (that would let anyone who controls an email at a provider take over a forum account).

## Sign-up through social accounts
- Off by default. When on, it follows the forum's own registration rules: disabled registration stays disabled; email activation and admin approval apply; the registration agreement must be accepted if the forum asks for it; profile fields shown on the forum's registration form are shown and checked here too; the COPPA age box is shown if set.
- If the provider confirms the email (Google, Discord, GitHub, LinkedIn, GitLab, or your own server) and the member keeps it, email activation is skipped. Admin approval still applies.
- Optional "always need admin approval" for social sign-ups.
- When the forum asks new members to accept the privacy policy, the sign-up form asks too. Acceptance of the agreement and policy is recorded exactly as SMF's own form records it.
- New accounts get a random password. They cannot unlink their last sign-in method until they add a passkey, link another account, or set a password with "Forgot password".

## Passkeys
- Members add passkeys from their profile and sign in with fingerprint, face or device PIN (user verification is required).
- Discoverable credentials: no username needed. ES256 and RS256 keys (every major platform and password manager).
- **Passkey autofill:** in browsers that support it, the member's passkeys are offered in the username box of the login form (page and popup), so one tap signs them in. Can be switched off.
- Members can rename passkeys. Well-known passkey providers (Google Password Manager, iCloud Keychain, Windows Hello, 1Password, Bitwarden and others) are recognised and used as the default name.
- Checks: challenge (single use, 10 minutes; several tabs can be open at once), origin (the forum address, and any in SMF's `forum_alias_urls`), site ID, user presence and verification, signature, and signature counter (rejects a counter that goes backwards).
- Sign-in finishes through SMF's own login, so bans, maintenance mode and **two-factor authentication** still apply (members with 2FA are asked for their code).
- The passkey domain defaults to the forum's host name. Changing it later stops existing passkeys working.

## Providers
Each provider page in admin shows the exact **callback address** to copy into the provider's developer console, plus a link to that console.

| Provider | Notes |
|---|---|
| Google | OpenID Connect, PKCE. Email verified. |
| Microsoft | Personal and work/school accounts (common tenant), PKCE. |
| Discord | `identify email`. Email verified flag used. |
| GitHub | Uses the primary verified email. |
| Facebook | May need Meta app review before public use. Email treated as unverified. |
| X | OAuth 2.0 with PKCE, confidential client. No email: new members type theirs in. |
| TikTok | Login Kit v2. Needs app review for public use. No email. |
| Twitch | Email treated as unverified, because Twitch doesn't say whether it is. |
| LinkedIn | OpenID Connect. Email verified flag used. |
| GitLab | gitlab.com, OpenID Connect with PKCE. Email verified flag used. |
| Your own | Any OpenID Connect server: give it a name and the issuer address, and the rest is looked up. PKCE. Email verified flag used, so only add a server you trust. |
| Mastodon / fediverse | No setup: the forum registers itself with each server on first use. Optional allow-list. No email. |

Security details: state bound to the session (10 minutes), PKCE where supported, no redirects followed, fediverse server addresses checked and pinned to public IPs (private, shared/CGNAT, documentation and multicast ranges refused), provider access tokens never stored. Each IP address can try at most 5 new fediverse servers an hour, working or not, answers over 256 KB are cut off, and servers nobody linked an account from are forgotten after 30 days.

## Security emails
When an account is linked or unlinked, or a passkey is added or removed, the member gets a short email naming it and the IP address, in their own language where a translation is installed. On by default (Settings).

## Finding out why a provider fails
**Test sign-in** on a provider's page signs you in there and shows what came back, without linking anything. When a provider refuses, for you or a visitor, the **Log** tab shows the step and what the provider said.

## API & Webhooks
With BoredSkull API & Webhooks installed, webhooks can listen for `signin.linked`, `signin.passkey_added` and `signin.signed_up`. They carry the member ID and the provider, never a name, email or key.

## Files
`BSSignIn.php` is all an ordinary page loads. `BSSignInCore.php` (signing in, linking, signing up, passkeys), `BSWebAuthn.php` and `BSSignInAdmin.php` load when needed. Guests get about 1 KB of script on ordinary pages; the buttons, styles and icons are fetched when somebody opens the login box.

## Hooks used
`integrate_actions`, `integrate_load_theme`, `integrate_profile_areas`, `integrate_admin_areas`, `integrate_modify_modifications`, `integrate_delete_members` (removes links and passkeys), `integrate_reset_pass` (a social-only member who sets a password can then unlink freely), `integrate_daily_maintenance`, `integrate_credits`, `integrate_simple_actions`, `integrate_pre_log_stats`, `integrate_bsapi_modules`.

## Notes
- The login buttons are added by script under forms with the IDs `frmLogin` and `registration` (SMF default templates). Heavily customised themes may need those IDs.
- Works with guest access switched off: guests can still reach the sign-in pages (only those), just as they can reach SMF's own login page.
- During maintenance mode SMF only lets admins in, and only with their password.
- Icons are Simple Icons (CC0) and four squares for Microsoft, in `bssignin.css`. Providers have brand guidelines if you want to use their official buttons.

## Upgrading
From 1.0.0, 1.0.1 or 1.0.2: upload this package and press Upgrade. Linked accounts, passkeys and settings are kept, and existing provider addresses don't change.

## Uninstall
Switches the mod off and keeps linked accounts and passkeys for a reinstall, unless you tick "Remove all data associated with this modification".

## Changelog
### 1.1.0
- **New:** Twitch, LinkedIn and GitLab, and any OpenID Connect server of your own.
- **New:** Test sign-in on every provider, and what a provider said when it refuses in the log.
- **New:** when the provider has confirmed the email address and an account here already uses it, the visitor is told so and asked to sign in and link.
- **New:** the sign-up form suggests a free username, and shows the profile fields your own registration form asks for.
- **New:** emails when a sign-in method is removed too, and in the member's language.
- **New:** events for API & Webhooks.
- **New:** members who signed up without a password are told how to set one.
- **New:** warnings for a provider without its ID or secret, and for a forum address without HTTPS.
- **Changed:** the passkey button comes first and the others line up in columns. Messages appear next to the button instead of in a browser alert.
- **Lighter:** ordinary pages load 6 KB of PHP instead of 77 KB. For guests, the script in the page went from 9.6 KB to 0.9 KB, and the style sheet and script file wait until the login box is opened.
- **Fixed:** in the login box, passkeys were only offered in the username box the first time it was opened.
- **Fixed:** a passkey failed when the login page was also open in another tab.
- **Fixed:** signing in with a passkey or another linked account to link a new one forgot the new one.
- **Fixed:** the limit of 5 new fediverse servers an hour didn't count servers that failed, so a visitor could make the forum send any number of requests.
- **Fixed:** a fediverse server's answer was read whole, however big it was.
- **Fixed:** when a fediverse server forgot the forum, or the forum moved to a new address, that server never worked again.
- **Fixed:** mistyped lines in "allowed servers" were dropped without a word. If none were left, every server was allowed.
- **Fixed:** pressing Enter on the providers page pressed "Forget" on the first fediverse server.
- **Fixed:** the agreement had to be ticked even on forums that don't use one.
- **Fixed:** signing up skipped required profile fields.
- **Fixed:** a member with no password could unlink their last working method when the other one was switched off by the admin.
- **Fixed:** an admin couldn't remove a member's last sign-in method, such as a stolen account.
- **Fixed:** a passkey counter that fell back to zero was accepted.
- **Fixed:** damaged passkey data could cause PHP warnings.
- **Fixed:** emoji in names showed as codes on databases without utf8mb4.
- **Fixed:** sign-in failed when a provider sent a very long code.
- **Fixed:** passkeys were refused at a second address of the forum (`forum_alias_urls`).
- **Fixed:** finding a member who doesn't exist showed nothing, and names were case-sensitive on PostgreSQL.
- **Fixed:** a deprecation notice on PHP 8.5.

### 1.0.2
- **New:** TikTok sign-in (Login Kit v2, `user.info.basic`). TikTok does not share an email address, so new members type theirs in. Sandbox apps only admit the test users you add; the public needs TikTok's app review.
- **Fixed:** Microsoft and TikTok reject return addresses with a query string. They now use a plain address, `yoursite/bssl-callback.php` (installed in the forum folder), which hands the answer to the forum. The admin page shows the exact address to register. **Existing Microsoft setups: add the new address in Entra, then keep or remove the old one.** Other providers are unchanged.
- **New:** brand icons on every sign-in, sign-up and link button (login page and popup, registration form, profile, chooser), plus a key icon on the passkey button. Icons are inline SVG: Simple Icons (CC0) and four squares for Microsoft.

### 1.0.1
- **Fixed:** on the "I'm new here" sign-up form, the email confirmed by the provider could be changed to a different address, so the new account was created with an unconfirmed email. The confirmed email is now fixed on the form and enforced on the server (anything the form sends is ignored).
- **New setting:** "New accounts must use the email confirmed by the provider" (on by default). Turn it off to let members type a different address, which then goes through normal email activation (the 1.0.0 behaviour).
- Providers that don't confirm an email (Microsoft, Facebook, X, Mastodon) still ask for one, with normal activation.

### 1.0.0
- First release.
