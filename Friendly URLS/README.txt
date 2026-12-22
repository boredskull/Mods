Friendly URLs 1.3.0 | SMF 2.1.x | BoredSkull
ISC licence. SMF integration uses hooks only, no core file edits.
On Apache and LiteSpeed the package keeps a marked rewrite block in the forum
.htaccess up to date. Nginx rules are printed for you to copy.

What it does
Clean, readable addresses for your forum, with the ID kept in the path so
renamed topics never break:

  /boards/2/support/                    board
  /topics/15/installing-mods/20/        topic, page 2
  /topics/15/installing-mods/msg42/     a single post
  /members/7/alice-smith/               profile
  /pages/recent/                        recent posts (also unread, replies,
                                        members, stats, online, search,
                                        calendar, help, login, register,
                                        terms)
  /extensions/downloads/                actions registered by other mods

Old Pretty URLs addresses keep working: they are redirected permanently
(301) to the new address, after SMF has checked the visitor may see the page.

What's new in 1.3.0
- Names used in links: call the folders what you like, such as /foren/ and
  /themen/. Names used before keep working and redirect.
- Not found: a list of addresses that led nowhere, with where the visitor
  came from. Type a topic or board number to send one somewhere.
- "Redirect standard links" also moves SMF's own old search engine friendly
  addresses, such as index.php/topic,12.0.html.
- The settings page has tabs: Settings, Import, Old addresses, Not found.
- Fixed: with friendly page links on, the Log in popup showed an error.
- Fixed: choosing a language on a friendly address did nothing.
- Fixed: link checkers and other HEAD requests weren't redirected.
- Fixed: link previews (og:url) were given the standard address.
- Fixed: some "new posts" links on the board index stayed as they were.
- Fixed: real files in a folder of yours called boards, topics, members,
  pages or extensions were taken over by the rewrite rules.
- Lighter: a forum page needs 0 or 1 extra queries instead of 1 to 3, and
  the code for reading addresses is only loaded for friendly addresses.
- For other mods: BsfUrls::link(), url() and slug() work as before. The code
  behind them is in FriendlyURLsLinks.php and FriendlyURLsRoutes.php.

What was new in 1.2
- Pretty URLs import fixes: board and topic paths containing ' ! ( ) * $ ~
  are now imported (1.1.0 rejected them, so for example
  /dave's-corner/what's-new-(2026)/ went to the 404 page). Pretty URLs
  stores apostrophes as \x12; these are converted.
- Pretty URLs importer, step 3: old profile addresses (/profile/username/),
  old action addresses (/recent/, /unread/, /mlist/ ... read from Pretty
  URLs' own list) and numeric board addresses (/12/ and /12/old-topic/,
  which Pretty URLs used for boards without a path of their own).
- Pretty URLs importer, step 4: one click switches Pretty URLs output off and
  removes its block from .htaccess (a backup is kept in .htaccess.bsf-backup,
  which the web server will not serve). Nothing else in the file is touched.
- Warning when Pretty URLs was publishing under a different root address.
- Export old addresses: downloads every board, topic and action mapping in
  the manual mapping format, so it can be kept or pasted back in later.
- Manual mappings accept "action, old-path" lines.
- Friendly profile links (/members/ID/name/), using the display name, never
  the login name. Only converted for viewers allowed to view profiles.
- Friendly page links for core pages (/pages/recent/ and others).
- Post permalinks (index.php?msg=123) become /topics/ID/title/msg123/#msg123.
- "Redirect standard links": plain index.php?topic=, ?board=, ?msg=,
  ?action=profile;u= and page action visits move permanently (301) to the
  friendly address, so search engines index one address per page. Links
  with extra options (all, prev_next, area= ...) are left alone.
- Friendly links in RSS and Atom feeds, with the same visibility checks.
- "Words to leave out of links" (stop words such as a, the, and).
- Apostrophes now join words: "What's new" becomes whats-new (was what-s-new).
  Old forms redirect to the new ones.
- Address checker understands profiles, pages and old action paths.
- Public helper for other mods: BsfUrls::link($kind, $id, $title, $start)
  returns the friendly URL when that kind is published, otherwise the
  standard SMF URL ($kind = board, topic or member).
- Apache rules no longer take over real files or folders (!-d as well as
  !-f), and old paths with special characters are escaped correctly.
- Nginx rules for old paths are wrapped in "if (!-e $request_filename)".
- Fixed: upgrading over 1.1.0 could stop with "Undefined constant" while the
  old version was still loaded. Package scripts no longer depend on it.

Setup
Install the ZIP with SMF Package Manager. Publishing defaults to off.
Go to Admin > Configuration > Modification Settings > Friendly URLs.
Tick the publishing options you want and click Save. Use Test route next to
each option to check the server rule, and Preview to open a live example.
Clearing an option restores native SMF links; friendly addresses that are
already out there keep working.

Moving from Pretty URLs
1. Keep Pretty URLs' data in place (it can stay installed for now).
2. Import from Pretty URLs > Step 1: import board paths.
3. Step 2: import topic paths (batched, safe to re-run).
4. Step 3: tick profile, action and numeric addresses if your forum used them.
5. Step 4: Switch Pretty URLs off. Then uninstall Pretty URLs.
6. Use "Check where an old address goes" to try a few old links, and
   "Export old addresses" to keep a copy of the mapping.
The redirect table is independent of Pretty URLs, so old links keep working
after it is removed.

Apache / LiteSpeed with mod_rewrite
The package writes the rules automatically. For a host-managed setup, copy the
rules shown under "Server rewrite setup" and place them before existing
catch-all rules. For a forum in /forum/ the file goes in /forum/.

Nginx
The admin page prints the exact lines for your forum prefix. Add them to the
forum's server block before other forum rewrites and reload Nginx. Example
for a forum in /forum/:

if (!-e $request_filename) {
	rewrite "^/forum/(?:boards|topics|members|pages|extensions)/" /forum/index.php?bsf_route=1 last;
	rewrite "^/forum/general-talk(?:/.*)?$" /forum/index.php?bsf_route=1 last;
}

Privacy and permissions
Titles in links come only from what the visitor can already see: boards the
visitor has access to, approved topics and posts, censored subjects, and
display names only for viewers allowed to view profiles. Old addresses for
hidden boards or topics show SMF's normal error page and reveal nothing.

Extension authors
Register a callback for integrate_bsf_url_routes, receiving the route map by
reference. Add a unique lower-case path mapped to your existing read-only SMF
action, e.g. $routes['downloads'] = 'downloads'. Plain action=downloads links
become /extensions/downloads/ when extension publishing is on. The action
still enforces its own permissions. To print friendly links yourself, call
BsfUrls::link() when class_exists('BsfUrls').

Rollback
Switch off publishing to return to native links. Uninstall removes the
managed rewrite block and keeps surrounding directives. Without "Remove all
data", imported addresses and settings are kept for reinstallation.

Changelog
1.3.0 Own names in links, list of addresses not found, tabs, redirects for
      index.php/topic,12.0.html, six fixes, fewer queries (see above).
1.2.1 Renamed Friendly URLs (was Friendly URLs Pro). Nothing else has changed,
      and your settings and imported addresses are kept.
1.2.0 Pretty URLs import of special characters,
      profiles, actions and numeric boards; retire Pretty URLs; export;
      friendly profiles, pages, post permalinks and feeds; redirect standard
      links; stop words; better apostrophes; upgrade fix; rule escaping.
1.1.0 Pretty URLs topic importer, manual mappings, legacy 301 redirects with
      stats and URL checker, permission-aware title lookup, slug options,
      themed 404, credits, optional data removal on uninstall.
1.0.3 Private test build.
