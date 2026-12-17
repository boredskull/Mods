YouTube Video Card 1.2.0 for SMF 2.1.x
======================================

License: ISC License (see license.txt).
Copyright 2026 Bryan "BoredSkull" Deakin.
Requirements: SMF 2.1.x; PHP 7.0 or newer. Tested on PHP 8.3 with MariaDB and
PostgreSQL.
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
Direct upgrades from 1.0.1, 1.1.0 and 1.1.1 are included. Existing settings and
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
its title through YouTube oEmbed. With a key, one API unit covers all the
videos on a page. Comments cost one unit per video, and by default are only
fetched when somebody asks to see them. Results are saved for 24 hours on new
installations; upgrades keep their existing setting. Google's usual daily quota
is 10,000 units.

Efficiency
----------
- Pages without a video load no script, stylesheet or data from this mod. Pages
  with an editor carry a small amount of text so that previews work.
- Video details are sent with the page, using one database query.
- Only load the YouTube player when someone presses play (on by default).
- Only fetch comments when someone asks to see them (on by default).
Both options are in the mod settings if you prefer the previous behaviour.

Privacy and moderation
----------------------
- Metadata and comments are fetched by the forum server from YouTube.
  The API key stays on the server and is not sent to visitors' browsers.
- The video picture loads directly from i.ytimg.com, and the player from
  youtube-nocookie.com. By default the player only loads after a visitor
  presses play. Optional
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

Changes in 1.2.0 (efficiency release)
-------------------------------------
- Videos show a picture until someone presses play, so YouTube's player no
  longer loads for everyone reading the topic. Can be turned off.
- Video details arrive with the page instead of one forum request per video.
- Videos on a page are looked up together, using one API unit instead of one
  each, and expired details are refreshed by one visitor rather than several.
- Comments are fetched when someone presses Show comments. Can be turned off.
- Nothing is loaded on pages that don't need it, and the files stay out of SMF's
  combined files so the forum's main stylesheet isn't downloaded again.
- Saving the settings no longer empties the cache unless it has to.
- The requests that remain no longer count as page views or change what Who's
  Online shows.
- Fixed: guests whose first page was a topic, for example from a search engine,
  didn't get any video details.

Changes in 1.1.1
----------------
- Added package readme/license references and ISC headers to all PHP files.
- Removed hardcoded interface fallbacks and error-suppression operators.
- Updated PHP HTTP response handling and coding style.
- Documented external requests and moderation limitations.
- Disabled comments by default for new installs; existing settings retained.
- Included CSS in both upgrade paths and completed Finnish language strings.
