[size=14pt][b]Blogs Pro[/b][/size] 1.2.1 for SMF 2.1
by [url=https://boredskull.net]BoredSkull[/url] - ISC License

A full blogging system for SMF 2.1: proper member and staff blogs with their own pages, not just boards dressed up as blogs. 100% hook-based, so no core file edits. Needs PHP 7.3 or newer.

This mod was called Blogs up to 1.1.0. Install Blogs Pro over it: your blogs, entries, comments, followers and settings are kept, and links stay the same.

[b]Blogs[/b]
[list]
[li]Members with permission can start their own blog (title, description, categories)[/li]
[li]Staff can create extra blogs for any member, e.g. a news or dev blog[/li]
[li]Other writers: blog owners can invite up to 20 members to write in their blog, each looking after their own entries[/li]
[li]Staff can hand a blog to another member[/li]
[li]Optional staff approval for new blogs; lock, feature, recount or delete from the admin panel[/li]
[li]Blog directory sortable by recent activity, entries, followers, title or newest[/li]
[li]Featured blogs strip on the blogs home page[/li]
[/list]

[b]Entries[/b]
[list]
[li]Full SMF editor with BBCode and smileys[/li]
[li]Preview before saving[/li]
[li]Tags, monthly archive and a "Most read" list[/li]
[li]Drafts, scheduled publishing (in the writer's own time zone), pinned entries[/li]
[li]Per-blog categories, cover images (image-proxy aware), reading time and view counts[/li]
[li]Previous/next navigation, "You might also like" related entries, author card[/li]
[li]Search across all entries[/li]
[/list]

[b]Comments[/b]
[list]
[li]BBCode comments with edit/delete for authors[/li]
[li]Approval modes: never, always, or only for members under a post count[/li]
[li]Blog owners moderate comments on their own blog, with their own pending-comments queue; global comment queue for admins[/li]
[li]Comments can be closed per entry or per blog[/li]
[/list]

[b]Community[/b]
[list]
[li]"Following" page with the latest from every blog you follow[/li]
[li]Mention members with @name in entries and comments[/li]
[li]Follow blogs and get an alert (and optionally an email) when they publish, including scheduled entries[/li]
[li]Alerts and optional emails when someone comments on your entries, including comments waiting for your approval[/li]
[li]An alert when your blog or your comment is approved, or you are invited to write in a blog[/li]
[li]Emails go out in each member's own language, where you have a translation[/li]
[li]Likes on entries, using SMF's own Likes system[/li]
[li]RSS 2.0 feeds for all blogs and for each blog, with auto-discovery links[/li]
[li]"Blog" tab on member profiles, "Latest entries" block in the board index info center[/li]
[li]Who's Online support, main menu button with sub-menu, canonical URLs and og:image tags[/li]
[/list]

[b]Permissions[/b] (also editable inline on the settings page)
[list]
[li]View blogs (guests allowed)[/li]
[li]Own a blog[/li]
[li]Comment on blog entries[/li]
[li]Moderate all blogs[/li]
[/list]

[b]For other BS mods[/b]
Blogs Pro fires these hooks so the rest of the ecosystem (Activity Stream, Community Digest, Community Insights...) can plug in:
integrate_bsblogs_actions, integrate_bsblogs_entry_saved, integrate_bsblogs_entry_published, integrate_bsblogs_entries_deleted, integrate_bsblogs_comment_saved, integrate_bsblogs_comment_deleted, integrate_bsblogs_blog_created, integrate_bsblogs_blog_approved, integrate_bsblogs_blog_deleted

From 1.2.0 BSBlogs.php holds only the hooks. Include BSBlogs-Core.php if you call the data functions.

[b]Uninstalling[/b]
Tick "Remove all data associated with this modification" to drop the blog tables, settings, permissions and alerts. Leave it unticked to keep everything for a reinstall.

[b]Changelog[/b]
1.2.1
[list]
[li]Security: members who are banned from posting, or muted by the warning system, can no longer start blogs, write or edit entries (co-authors included), or comment[/li]
[/list]

1.2.0 - renamed from Blogs to Blogs Pro
[list]
[li]Security: a cover image address could carry styles that changed the page for every reader[/li]
[li]Security: an approved comment could be edited without being approved again[/li]
[li]Fixed: upgrading gave back default permissions that an admin had taken away[/li]
[li]Fixed: posting a comment, or opening a comment alert, went to the first page of comments[/li]
[li]Fixed: entries and comments were lost if the session timed out, and comments if anything else was wrong[/li]
[li]Fixed: an error in the editor's visual mode brought the entry back as HTML[/li]
[li]Fixed: the "You might also like" heading and the RSS button showed the wording of the admin settings, and the button had a question mark for an icon[/li]
[li]Fixed: the editor was squeezed by wide empty margins, and card texts stopped in the middle of a word[/li]
[li]Fixed: the "waiting for approval" message after commenting never showed[/li]
[li]Fixed: titles and names full of emoji or quotes were cut in the middle of a code[/li]
[li]Fixed: very long entries in Russian, Greek and similar gave a database error on MySQL[/li]
[li]Fixed: search was case-sensitive on PostgreSQL[/li]
[li]Fixed: a published entry moved to a later date stayed out of the blog's totals once it was back[/li]
[li]Fixed: alert emails used the sender's language instead of the reader's[/li]
[li]Fixed: entries staff wrote in somebody's blog appeared under the owner's name[/li]
[li]Fixed: the word censor missed blog names, descriptions, categories and emails[/li]
[li]Added: other writers, tags, preview, mentions, Following page, monthly archive, Most read, handing a blog over, and alerts for approved comments[/li]
[li]Faster: 7 KB of code on every page instead of 84 KB, no blog stylesheet on the board index, and lists no longer load and process every entry's full text[/li]
[/list]
1.1.0
[list]
[li]Fixed: entries written in the editor's WYSIWYG mode were saved as raw HTML (the converter was checked before it was loaded)[/li]
[li]Fixed: two simultaneous page loads could publish the same scheduled entry twice and alert followers twice[/li]
[li]Fixed: deleting entries or blogs, and "Remove all data", left members with phantom unread alert counts[/li]
[li]Fixed: credits line now shows the version and uses the standard credits list[/li]
[li]Added: email option for blog alerts, "waiting for approval" comment alerts, blog approval alert, SMF Likes on entries (setting, on by default), pending-comments queue for blog owners, direct upgrade from 1.0.0[/li]
[/list]
1.0.0 - First release.
