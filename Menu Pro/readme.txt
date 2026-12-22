[b]MenuPro 1.3.0 by BoredSkull, for SMF 2.1[/b]

Arrange your forum's menu by dragging it into shape. Add links of your own, rename or hide what is there, and publish when you are happy with it.

After installing, go to Admin > Configuration > Modification Settings > MenuPro. You need the "Administrate forum" permission.

[b]Arranging[/b]
[list]
[li]Drag an entry before or after another one, or drop it on the middle of one to put it inside. The arrow buttons do the same on a phone or with a keyboard. Menus have three levels.[/li]
[li]Tick several entries to hide, show or move them together.[/li]
[li]Entries from SMF and other mods can be renamed, given another icon, limited to some members, or hidden. That never gives anybody access to something they didn't have.[/li]
[li]Visitors who don't have part of your menu get the rest in the same order.[/li]
[/list]

[b]Your own links[/b]
[list]
[li]A destination is a full https:// address, a forum link such as ?action=recent or ?board=6.0, or a path on your site such as /gallery/. Without one, the link is a heading that opens the first link inside it.[/li]
[li]Choose who sees it: everyone, guests, members, or the membergroups you pick.[/li]
[li]Show it from or until a date, in your own time zone.[/li]
[li]If your forum has more than one language, give each its own label.[/li]
[/list]

[b]Draft, preview and publish[/b]
Everything you change goes into a draft. Preview it on the forum (only you see it), then publish. The last ten published menus are kept, and any of them can be copied back to the draft. You can also download the draft, and upload it here or on another forum.

If you hide Admin, you can still open index.php?action=admin;area=modsettings;sa=menupro yourself.

[b]Upgrading and uninstalling[/b]
Install over any version from 1.0.0. Drafts, the published menu and the previous publication are kept. Uninstalling keeps your menus unless you tick the box to remove all data.

[b]For developers[/b]
MenuPro.php runs on every page. MenuProMenu.php is loaded only when a menu has been published, and the rest only for the editor. Buttons are found through SMF's integrate_menu_buttons hook, so mods need nothing special.

[b]New in 1.3.0[/b]
[list]
[li]The menu editor: your whole menu in one list, with dragging, arrows and a button for everything.[/li]
[li]Rename SMF's and other mods' entries, change their icons and choose who sees them.[/li]
[li]Headings, emoji icons, more icons, labels per language, and dates in your own time zone.[/li]
[li]The last ten published menus, with who published them and when.[/li]
[li]A tab of its own instead of a place at the bottom of the General settings.[/li]
[/list]

[b]Lighter in 1.3.0[/b]
[list]
[li]The published menu no longer costs a query. On forums without a cache it used to be one on every page.[/li]
[li]3 KB of code on every page until you publish a menu, and 15 KB after that. It was always 16 KB.[/li]
[/list]

[b]Fixed in 1.3.0[/b]
[list]
[li]Emoji in a label showed as codes such as &amp;#127922; on databases without utf8mb4. Labels saved like that are repaired.[/li]
[li]Moving an entry that you had put others next to could change the place of those others.[/li]
[li]New links with the same display order came out in a random order. Upgraded menus keep the order they have now.[/li]
[li]A link with this forum's full address didn't light up its tab.[/li]
[li]Links you had just added weren't offered in the list of entries to move until you published them.[/li]
[li]A draft that couldn't be read blocked the General settings page.[/li]
[/list]
