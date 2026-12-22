Forum Maintenance Centre 1.2.0
By BoredSkull (https://boredskull.net) for SMF 2.1. ISC licence.

Finds what has broken in your posts over the years: dead links, missing files,
left-over BBCode and more. It only reads. Nothing in your forum is changed.

Where: Admin > Maintenance > Forum Maintenance > Maintenance Centre
Who: people with the "Administrate forum" permission

What it looks for
- Damaged attachments: missing, empty, the wrong size, or belonging to a post
  that is gone. Avatars and thumbnails are left out.
- Missing inline attachments: [attach] tags for files that have been deleted.
- Dead links to this forum: topics, posts, boards, members and attachments.
  Reads ?topic=1.0, index.php/topic,1.0.html and BoredSkull's Friendly URLs.
  If the post has moved to another topic, it says which one.
- Quotes of deleted posts.
- Pictures without https. Only offered on an https forum with SMF's image
  proxy switched off.
- Unknown BBCode: pairs of tags no active mod provides.
Tags and links inside code, php and nobbc are skipped. Links to other sites are
not checked, and no other site is ever contacted.

The report
- All the checks run in one go. Pause and carry on whenever you like.
- Kept in your browser until you clear it, so you can work through it, tick off
  what you've dealt with, filter it or download it as CSV.
- Posts in the recycling bin are left out unless you include them.
- Works without JavaScript too, a page at a time.

Upgrading: install over 1.0.0 or 1.1.0.
Uninstalling: removes everything except a note of when the last scan finished.
SMF's option to remove all data takes that too.

1.2.0
- Lighter: on a 20,000-post test forum the four old checks took 610 requests and
  sent 27 MB. All the checks now take 1 request and 3 KB. Posts that can't have
  a problem are no longer read out of the database.
- Fixed: links in SMF's index.php/topic,1.0.html style were never checked.
- Fixed: links without index.php, such as /forum/?topic=1, were never checked.
- Fixed: links with or without www, or with a standard port, were taken for
  another site.
- Fixed: one dead link could be counted twice, as a topic and as a post.
- New: checks for quotes, http pictures, empty and damaged files, files of deleted
  posts, and links to members and attachments. All checks at once, a report that
  stays, ticking off, filters, Edit post links, who posted it, the recycling bin,
  a gentle mode for busy forums, and a note of the last scan.
- Batch sizes are gone: each request works for about two seconds instead.

1.1.0
- Fixed: every attachment folder could be reported as unavailable.
- Added: post and board links, inline attachments, board filter, progress, CSV.
