# BoredSkull Sign-in & Passkeys v1.0.2

SMF 2.1.x, PHP 7.0+ with cURL and OpenSSL, HTTPS forum, MySQL/MariaDB or PostgreSQL. ISC licence.

Social sign-in with **Google, Microsoft, Discord, GitHub, Facebook, X, TikTok and Mastodon/fediverse** servers, **linking** those accounts to existing forum accounts, optional **sign-up** through a social account, and passwordless **passkeys**.

Administration > Configuration > Modification Settings > Sign-in & Passkeys. Everything is **off** after install: add provider keys, then switch it on under Settings.

## For members
- **Profile > Sign-in methods**: link or unlink accounts (one per provider), add or remove passkeys.
- **Sign-in**: "Continue with …" and "Sign in with a passkey" buttons appear under the normal login form (page and popup), and on `?action=sociallogin`.
- **Not linked yet?** Signing in with an unlinked social account offers:
  - *I already have an account*: sign in with your password once, then confirm the link.
  - *I'm new here* (if allowed): create an account.
- Accounts are **never** linked automatically by matching email addresses (that would let anyone who controls an email at a provider take over a forum account).

## Sign-up through social accounts
- Off by default. When on, it follows the forum's own registration rules: disabled registration stays disabled; email activation and admin approval apply; the registration agreement must be accepted; the COPPA age box is shown if set.
- If the provider confirms the email (Google, Discord, GitHub) and the member keeps it, email activation is skipped. Admin approval still applies.
- Optional "always need admin approval" for social sign-ups.
- When the forum asks new members to accept the privacy policy, the sign-up form asks too. Acceptance of the agreement and policy is recorded exactly as SMF's own form records it.
- New accounts get a random password. They cannot unlink their last sign-in method until they add a passkey, link another account, or set a password with "Forgot password".

## Passkeys
- Members add passkeys from their profile and sign in with fingerprint, face or device PIN (user verification is required).
- Discoverable credentials: no username needed. ES256 and RS256 keys (every major platform and password manager).
- **Passkey autofill:** in browsers that support it, the member's passkeys are offered in the username box of the login form (page and popup), so one tap signs them in. Can be switched off.
- Members can rename passkeys. Well-known passkey providers (Google Password Manager, iCloud Keychain, Windows Hello, 1Password, Bitwarden and others) are recognised and used as the default name.
- Checks: challenge (single use, 10 minutes), origin, site ID, user presence and verification, signature, and signature counter (rejects a counter that goes backwards).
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
| Mastodon / fediverse | No setup: the forum registers itself with each server on first use. Optional allow-list. No email. |

Security details: state bound to the session (10 minutes), PKCE where supported, no redirects followed, fediverse server addresses checked and pinned to public IPs (private, shared/CGNAT, documentation and multicast ranges refused), provider access tokens never stored. Each IP address can introduce at most 5 new fediverse servers an hour, and servers nobody linked an account from are forgotten after 30 days.

## Security emails
When an account is linked or a passkey is added, the member gets a short email naming what was added and the IP address, with a link to remove it. On by default (Settings).

## Hooks used
`integrate_actions`, `integrate_load_theme`, `integrate_profile_areas`, `integrate_admin_areas`, `integrate_modify_modifications`, `integrate_delete_members` (removes links and passkeys), `integrate_reset_pass` (a social-only member who sets a password can then unlink freely), `integrate_daily_maintenance`, `integrate_credits`.

## Notes
- The login buttons are added by script under forms with the IDs `frmLogin` and `registration` (SMF default templates). Heavily customised themes may need those IDs.
- Works with guest access switched off: guests can still reach the sign-in pages (only those), just as they can reach SMF's own login page.
- During maintenance mode SMF only lets admins in, and only with their password.
- Provider logos are not included. Each provider has brand guidelines if you want to add official buttons.

## Upgrading from 1.0.0 (or the test build)
Uninstall the older version (leave "Remove all data" unticked), then install this package. Linked accounts and passkeys are kept.

## Uninstall
Switches the mod off and keeps linked accounts and passkeys for a reinstall, unless you tick "Remove all data associated with this modification".

## Changelog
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
