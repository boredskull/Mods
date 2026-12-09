YouTube Video Card 1.1.1 for SMF 2.1.x
======================================

License: ISC License (see license.txt).
Copyright 2026 Bryan "BoredSkull" Deakin.
Requirements: SMF 2.1.x; PHP 7.0 or newer. Syntax and isolated behaviour
checks performed on PHP 8.4.24. PHP 8.5 compatibility changes are included;
PHP 7.0 and 8.5 have not been runtime-tested for this release.
For metadata requests, PHP needs cURL or HTTPS streams (allow_url_fopen).

What it does
------------
Upgrades the existing YouTube BBCode tag without changing the editor button.
Posts can display the video player, title, channel, date, views, likes,
collapsed description, and optional top-level YouTube comments.
Existing YouTube tags also use the new display. If old posts look unchanged,
empty the forum cache under Admin > Configuration > Server Settings > Cache.

Install
-------
Admin > Packages > Download Packages > Upload Package, then Install Now.
Direct upgrades from 1.0.1 and 1.1.0 are included. Existing settings and
member preferences are preserved.

Set up the API key
------------------
1. Go to https://console.cloud.google.com/ and create or select a project.
2. Enable YouTube Data API v3.
3. Create an API key (APIs & Services > Credentials).
4. Restrict the key to YouTube Data API v3 and, preferably, the server's
   outbound IP address. The mod also sends the forum Referer for web-address
   restrictions, where supported by Google.
5. Paste the key into Admin > Configuration > Modification Settings >
   YouTube Video Card.

Without a key the player remains available and the mod attempts to obtain
its title through YouTube oEmbed. With a key, a fresh metadata lookup uses
one API unit, plus another if comments are requested. Results are cached
for six hours by default. Google's usual daily quota is 10,000 units.

Privacy and moderation
----------------------
- Metadata and comments are fetched by the forum server from YouTube.
  The API key stays on the server and is not sent to visitors' browsers.
- The embedded player loads directly from youtube-nocookie.com. Optional
  commenter profile images load directly from Google's image servers.
  These third-party services may receive visitors' IP addresses, browser
  details and, for the player, the referring origin. Playback may involve
  further requests to Google/YouTube. Privacy-enhanced embedding does not
  eliminate third-party data collection. Administrators should disclose
  these external services in their forum privacy information and assess
  their consent requirements before enabling the mod.
- YouTube comments are external content, not SMF posts. Forum moderators
  cannot edit, approve or remove individual imported YouTube comments.
  Comments are disabled by default on new installations. Existing admin
  settings are retained on upgrade; admins can disable comments globally
  in the mod settings at any time.
- Comments are rendered as plain text; links in descriptions have nofollow
  and ugc attributes. Commenter images can be disabled in the mod settings.
- YouTube embeds need a Referer. A no-referrer policy can prevent playback.
- The uninstall data-removal script removes cache, preferences and settings.

Member preferences (introduced in 1.1.0)
----------------------------------------
Admins can enable Allow members to customise their video cards in
Modification Settings. Members can then visit Profile > Modify Profile >
YouTube Video Card to choose descriptions, comments, commenter images,
video statistics and a personal comment limit. Administrator restrictions
always take priority. Guests and members without saved preferences use
forum defaults. Preferences are stored separately from cached video data.

Changes in 1.1.1
----------------
- Added package readme/license references and ISC headers to all PHP files.
- Removed hardcoded interface fallbacks and error-suppression operators.
- Updated PHP HTTP response handling and coding style.
- Documented external requests and moderation limitations.
- Disabled comments by default for new installs; existing settings retained.
- Included CSS in both upgrade paths and completed Finnish language strings.
