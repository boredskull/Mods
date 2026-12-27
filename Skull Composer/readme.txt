[center][size=16pt][b]Skull Composer[/b][/size]
[i]A modern composer for SMF 2.1[/i]
Version 1.1.7 by [url=https://boredskull.net]BoredSkull[/url][/center]

[hr]

[size=12pt][b]What it does[/b][/size]
Skull Composer replaces SCEditor with a fast source-mode composer. There is no WYSIWYG mode, so there are no WYSIWYG/BBCode conversion bugs. Posts are always stored as plain BBCode, so every post still displays correctly if you disable or uninstall the mod.

[list]
[li][b]Live preview[/b] in a Preview tab (or side by side), rendered by SMF exactly as the post will look. The Preview button can sit next to Save draft and Post, in place of SMF's own.[/li]
[li][b]Theme first[/b]: the composer takes its border, background, font and colours from your theme, and the toolbar uses your theme's editor styling.[/li]
[li][b]Modern posting form[/b] (optional): a tidier layout for the subject, attachments, other options and buttons, changing only layout and spacing.[/li]
[li][b]Markdown shortcuts[/b] that become BBCode as you type: **bold**, *italic*, __underline__, ~~strike~~, `code`, # headings, > quotes, - and 1. lists, ``` code blocks, --- rules. Ctrl+Z undoes a conversion.[/li]
[li][b]Slash commands[/b]: type / at the start of a line for /quote, /code, /spoiler, /table, /list, /image, /link, /youtube, /poll, /emoji, /mention, /quotes and commands added by other mods.[/li]
[li][b]Paste or drop images[/b] to upload them through SMF's own attachment uploader; [nobbc][attach id=…][/nobbc] is inserted where the caret is.[/li]
[li][b]Docked reply box[/b] on topic pages that stays open while you scroll. Drag to resize; Esc to tuck it away.[/li]
[li][b]Select text to quote it[/b], and [b]multi-quote[/b] posts across pages, then insert them all at once.[/li]
[li][b]Browser autosave[/b] on every keystroke, alongside SMF's server drafts, with a restore prompt after a crash or an expired session.[/li]
[li][b]New replies while you write[/b]: a notice when someone posts in the topic, with quick quoting.[/li]
[li][b]@mention suggestions[/b], a smiley and emoji picker, and keyboard shortcuts (Ctrl+B/I/U/K, Ctrl+Enter to post, Ctrl+Shift+P for preview).[/li]
[li][b]Edit history[/b] with word-level diffs, and one-click restore for moderators.[/li]
[/list]

[size=12pt][b]Rolling it out[/b][/size]
Admin > Configuration > Skull Composer > Rollout:
[list]
[li]Phase 1: new topics, replies and quick reply (on by default)[/li]
[li]Phase 2: quick edit and personal messages (on by default)[/li]
[li]TinyPortal: BBC articles, BBC blocks and download descriptions (on by default, shown when TinyPortal is installed)[/li]
[li]Phase 3: signatures, calendar, newsletters and every other editor (off by default)[/li]
[li]Boards that keep the classic editor[/li]
[li]Let members switch back to the classic editor (their text comes with them)[/li]
[/list]

[size=12pt][b]Compatibility[/b][/size]
[list]
[li]The toolbar is built from SMF's own button list, so buttons added by other mods and per-board profiles from the BBCode & Editor Manager appear automatically. Buttons that register an SCEditor text-mode command keep working.[/li]
[li]Code that talks to the editor through sceditor.instance() or jQuery's data('sceditor') (drafts, preview, quick reply quoting, and so on) gets a compatible stand-in, so it keeps working.[/li]
[li]No core or theme files are edited; everything uses hooks.[/li]
[li]Ships SCEditor 3.2.3 (MIT, by Sam Clarke) with the matching jquery.sceditor.smf.js from SMF's 2.1 branch, used for the classic editor when your SMF's copy is older (admin option under Rollout).[/li]
[/list]

[size=12pt][b]For mod authors[/b][/size]
PHP hooks:
[list]
[li][tt]integrate_skc_commands(&$commands)[/tt]: add slash commands, for example array('name' => 'gallery', 'desc' => 'Insert from gallery', 'insert' => '[gallery]{input}[/gallery]', 'prompt' => 'Image ID')[/li]
[li][tt]integrate_skc_mentions(&$extras)[/tt]: extra @mention entries, for example array('name' => 'everyone', 'desc' => 'Notify all members')[/li]
[li][tt]integrate_skc_mention_search(&$members, $query)[/tt]: change @mention results[/li]
[li][tt]integrate_skc_config(&$config)[/tt]: change any composer setting for the current page[/li]
[li]Set [tt]$context['skc_disable'] = true[/tt] to keep SCEditor on a page.[/li]
[/list]
JavaScript: [tt]SkullComposer.registerCommand({...})[/tt], [tt]SkullComposer.registerAction(code, fn)[/tt], [tt]SkullComposer.insert(text)[/tt], [tt]SkullComposer.get(textarea)[/tt]. Textareas fire [tt]skc:ready[/tt] and [tt]skc:preview[/tt] events.

[size=12pt][b]Changelog[/b][/size]
[list]
[li]1.1.7: Ctrl+B, Ctrl+I, Ctrl+U, Ctrl+K and Ctrl+Shift+P now work when the keyboard is set to another language or script, such as Bulgarian, Russian, Greek, Arabic, Persian, Hebrew, Thai or Turkish. Keyboards with rearranged letters (AZERTY, Dvorak, Colemak...) still go by the letter you press.[/li]
[li]1.1.6: the YouTube button and /youtube now put the video ID between the tags instead of the whole address, for watch, youtu.be, Shorts, live and embed links, and say so when a link has no video in it. Better support for buttons added by other mods: ones that open their own small form now work, they are given the selected text, and buttons added late by another mod are no longer missed. Picking an @mention with Enter or Tab no longer repeats part of the name. Restoring an old version no longer adds errors to the error log. Upgrading keeps the side by side preview.[/li]
[li]1.1.5: popups opened from the toolbar and the smiley row (More smileys, emoji, links, colours, fonts and the rest) always open inside the post window, on the posting page and in the docked quick reply. They used to jump above the button, over the Subject box, when there wasn't much room below it on screen.[/li]
[li]1.1.4: TinyPortal support, with its own switch under Rollout: the composer runs on BBC articles, BBC blocks and download descriptions, and pasted or dropped images go to TinyPortal's own uploader. HTML articles keep TinyPortal's editor. Browser autosaves outside topics are now kept per item, so text from one article, block, signature or event is never offered in another.[/li]
[li]1.1.4: fixes from beta feedback. [nobbc][html][/nobbc] now shows in the preview as it does in the post (for members allowed to use it). Formatting buttons and smileys are switched off while the Preview tab is open, so they no longer add BBCode to text you can't see. Smaller toolbar icons so more fit on one row, and a labelled "More icons" button when they don't. The smiley row has a More button that shows only the smileys set to Popup, and the toolbar smiley button shows emoji only when the row is on. The posting hint is no longer shown twice. The message icon box matches the subject box, and the buttons under the editor are smaller (still finger-sized on phones). Clicking the button that opened a menu now closes it.[/li]
[li]1.1.3: fresh, rounder look: the composer is a soft rounded card with depth and a glowing focus ring; toolbar buttons sit in rounded pill groups; the smiley row is a rounded tray; rounder subject and icon fields; pill-shaped Save draft, Preview and Post buttons, with Post filled in your theme's highlight colour (the Reply button colour), on the posting page and the docked reply.[/li]
[li]1.1.2: cleaner look that sits in your theme like SMF's own editor: the toolbar sits on your theme's editor toolbar colour, consistent line icons (no more serif letters), an SMF-style row of your smileys under the toolbar, attachments joined to the bottom of the composer as its drop zone, a focus highlight, and a lighter status bar. Docked reply no longer leaves an empty band, uses the full width, and its "Open it" link no longer lands between the moderation buttons. Classic editor (and any editor the composer leaves alone) now runs SCEditor 3.2.3 on forums whose SMF ships an older copy; SMF 2.1.8 ships 3.0.0. No core files are changed, and SMF's own copy is used again once it is 3.2.3 or newer.[/li]
[li]1.1.1: modern toolbar (one row, extra buttons under More), icons no longer filled black by some themes, buttons no longer pick up the theme's old-style bevels, better padding, [nobbc][attach][/nobbc] previews for files not posted yet, cache-busting so browsers load the new script after an upgrade.[/li]
[li]1.1.0: styling inherited from the theme; Preview tab by default; Preview button option next to Save draft and Post; modern posting form; pasted images now insert [nobbc][attach id=…]name[/attach][/nobbc] so they show inline.[/li]
[li]1.0.0: first release.[/li]
[/list]

[size=12pt][b]Requirements[/b][/size]
SMF 2.1.x and a modern browser. Edit history starts recording from installation.

[size=12pt][b]Licence[/b][/size]
ISC. See license.txt.
