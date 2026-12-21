[size=4][b]Header And Footer Pro[/b] 1.2.0[/size]
By [url=https://boredskull.net]BoredSkull[/url] - for SMF 2.1.x - ISC licence

Add global content blocks to every page of your forum - without editing a single forum file. Everything runs through SMF 2.1 integration hooks and template layers, so it survives upgrades and works with any theme.

[b]Five positions[/b]
[list]
[li]Page head - meta tags, site verification, analytics, stylesheets, scripts[/li]
[li]Top of page - above the forum header[/li]
[li]Above content - below the linktree[/li]
[li]Below content - above the footer[/li]
[li]Bottom of page - below the footer, before </body>[/li]
[/list]

[b]Features[/b]
[list]
[li]Unlimited blocks, each with its own title, position and order (drag and drop)[/li]
[li]Content as HTML, BBCode, plain text, CSS or JavaScript[/li]
[li]8 Pro designs (card, callout, banner, outline, gradient, frosted glass, ribbon, minimal) plus your theme's own boxes[/li]
[li]Colours for background, gradient, text, accent and links; background images with overlay[/li]
[li]Border width/style, corner rounding, spacing, shadows and glow[/li]
[li]Text alignment, size, font and weight; full, forum, narrow or custom width[/li]
[li]14 built-in icons or any emoji, and the title as an optional heading[/li]
[li]Display modes: sticky, fixed top/bottom bars, floating corner popups[/li]
[li]Entrance effects (fade, slide, pop, pulse) that respect reduced-motion settings[/li]
[li]Per-block custom CSS, one-click style presets and a live preview[/li]
[li]Show to / hide from membergroups, guests included[/li]
[li]Only on / never on pages: home, board, topic, any action, or action:area / action:sa[/li]
[li]Only in / never in boards, plus per-theme and per-language targeting[/li]
[li]Desktop-only or mobile-only blocks[/li]
[li]Scheduling with start and end times[/li]
[li]Dismissible notices that stay closed until you edit them, with no flash on load[/li]
[li]Variables: {username}, {forum_name}, {total_members}, {board_name}, {year} and more[/li]
[li]Live preview, duplicate, enable/disable in one click[/li]
[li]Import and export as JSON[/li]
[li]Cached through SMF's cache API[/li]
[/list]

[b]Changes in 1.2.0[/b]
[list]
[li]Switching a block off and on again no longer brings back notices that members had dismissed. Only editing a block does, as intended.[/li]
[li]Each block's targeting lists and style are now parsed once when the block list is cached, instead of on every page view.[/li]
[li]Drag-and-drop reordering saves in one query instead of one per block.[/li]
[li]Credits now appear with the other modifications. Direct upgrade from 1.0.0 to 1.1.0.[/li]
[/list]

After installing, go to [b]Admin > Configuration > Header And Footer Pro[/b]. A disabled example block is included to show how targeting works.

Uninstalling leaves your blocks in place unless you tick "Remove all data associated with this modification".
