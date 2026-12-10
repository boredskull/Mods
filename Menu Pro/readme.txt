[b]MenuPro 1.2.1 by BoredSkull — SMF 2.1.x[/b]

Upload the ZIP through Admin > Package Manager > Download Packages, then install it. Open Admin > Configuration > Modification Settings > General. Only forum administrators with the admin_forum permission can manage menus.

[b]Build your first menu[/b]
Create a top-level link named Community with ?action=recent as its destination. Save to draft. Add another link named Calendar with ?action=calendar, selecting Community as its parent. Publish the draft and check the menu as a visitor. You can nest links up to three levels, including a native parent. Each label links to its own destination. When editing a link, Save as new link copies it into a fresh draft link and leaves the original unchanged.

[b]Placement and visibility[/b]
Use display order to sort siblings. For a top-level link, choose a native button or a visible button provided by another mod to insert it before. If that button is absent the link appears at the end. A child of an absent or hidden parent stays hidden. New-tab behaviour and icon rendering depend on the theme. Choose No icon for a text-only tab. Destinations can be a forum link (?action=recent), a path on this site (/gallery/) or a full http(s) address. Audience rules control navigation only. Set access permissions separately at the destination.

Dates use UTC. Start is inclusive and end is exclusive. Both are optional. Select a membergroup audience for links intended for one or more primary, additional or post-count groups. A disabled link and its descendants stay hidden when published.

[b]Publishing and recovery[/b]
Save builds a draft. Publish replaces the whole live menu in one operation. Reset draft discards unpublished changes. After publishing, copy the previous publication to the draft to review it and publish again to roll back. One previous publication is retained. Concurrent saves are checked by revision. Each configuration can hold up to 60,000 bytes of JSON.

[b]Preview, export and import[/b]
Preview draft on the forum shows you the draft menu on every page, with a "Draft preview — exit" tab first so you can get back. Only you see it; visitors keep the published menu. Export draft downloads the draft (links and changes to existing items) as a JSON file. Import into draft replaces the draft with an export, checking every link exactly as the editor does; nothing goes live until you publish.

[b]Uninstall[/b]
Uninstall through Package Manager. Leave database removal unchecked to keep the menus for reinstallation. Selecting database removal deletes the draft, published menu and previous publication.

[b]Existing menu items[/b]
In General Mod Settings, tick one or more checkboxes under Main menu tabs, or expand Submenu items. MenuPro lists buttons registered by SMF and add-ons, including buttons registered later in the menu-buttons hook. Hide keeps its placement for a later Show. Delete from menu removes the entry from navigation and from the normal item selector. Restore original item and position clears its MenuPro changes. SMF and other packages still own the underlying feature and its permissions.

Choose Before, After or Inside and a destination to move a button with its children. Use the Parent button field in the link editor to add a child to an existing button or submenu. MenuPro uses the buttons that SMF has already made available to each visitor. If the destination of a move is unavailable for that visitor, the source keeps its original position. The theme supports up to three levels.

All these changes go into the draft. Publish to apply them. If you remove Admin from the menu, open index.php?action=admin;area=modsettings;sa=general directly. Package Manager can upgrade any version from 1.0.0 to 1.2.0 (including the 1.2.0 beta) in place, retaining drafts, live menus and rollback history.

[b]New in 1.2.0[/b]
[list]
[li]The published menu is cached between publications, so visitors no longer cost a database query on every page.[/li]
[li]When a visitor opens a forum link from MenuPro (for example ?action=recent) and SMF has no tab of its own for that page, the tab holding the link is highlighted.[/li]
[li]Save as new link, more top-level icons and a No icon option.[/li]
[li]The parent list no longer offers a link's own children, which would form a loop.[/li]
[li]Menus saved by older versions are completed with default values, which stops PHP notices on every page.[/li]
[li]ISC licence and a credits-page entry.[/li]
[/list]

[b]New in 1.2.1[/b]
[list]
[li]Preview the draft on the forum before publishing (only you see it).[/li]
[li]Export the draft as JSON and import it into a draft, for backups or moving a menu to another forum.[/li]
[li]Links can point to a path on your own site, such as /gallery/.[/li]
[li]Fixed: a forum link with an #anchor now highlights its tab.[/li]
[li]The membergroup list only appears when "Selected membergroups" is chosen.[/li]
[li]Package: direct upgrade from the 1.2.0 beta, the licence shows at install, and the credits line follows the usual BoredSkull format.[/li]
[/list]
