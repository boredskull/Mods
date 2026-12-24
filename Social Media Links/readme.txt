[center]
[size=5][color=#2980b9][b]Social Media Links - 1.3.0[/b][/color][/size]

[size=3][i][color=#666666]Connect your community, one profile at a time.[/color][/i][/size]

[b]by [url="https://boredskull.net"][color=#2980b9]BoredSkull[/color][/url][/b]

[color=#27ae60][b]SMF 2.1.x Compatible[/b][/color] | [color=#27ae60][b]Hook-Based Integration[/b][/color] | [color=#27ae60][b]No Core Edits[/b][/color]
[/center]

[b]PHP compatibility:[/b] Requires PHP 7.0 or newer, subject to the SMF version in use. Syntax checked on PHP 8.4.

[hr]

[center][size=4][color=#2980b9][b]Give Your Community More Ways to Connect![/b][/color][/size][/center]

[b]Social Media Links[/b] allows forum members to share their favourite social media profiles, displaying them as a clean, organised row of icons directly [b]below their signature[/b] on every forum post.

No cluttered signatures, no complicated setup and no unnecessary modifications to SMF's core files.

Simply install, configure and let your members connect!

[center][color=#27ae60][b]22 Supported Profile Types | Flexible Permissions | Easy Profile Management[/b][/color][/center]

[hr]

[size=3][color=#2980b9][b]How Does It Work?[/b][/color][/size]

Once a member adds their social media profiles, the corresponding icons automatically appear below their signature.

[code]
Forum Post
────────────────────────
Member's Signature
────────────────────────
Social Media Icons
[/code]

Each icon links directly to the member's profile, allowing other community members to discover and follow them.

[b]No manual BBCode or signature editing is required![/b]

[hr]

[size=3][color=#2980b9][b]Supported Social Networks[/b][/color][/size]

Social Media Links supports [b]21 Supported Platforms + Personal Websites[/b], covering popular social networks, creative communities, developer platforms and more.

[b][color=#27ae60]Social Networks and Communities[/color][/b]
[list]
[li]Bluesky[/li]
[li]Mastodon (any instance)[/li]
[li]Pixelfed (any instance)[/li]
[li]Threads[/li]
[li]X (formerly Twitter)[/li]
[li]Facebook[/li]
[li]Instagram[/li]
[li]Reddit[/li]
[li]Discord[/li]
[li]Telegram[/li]
[/list]

[b][color=#27ae60]Video, Streaming and Music[/color][/b]
[list]
[li]YouTube[/li]
[li]TikTok[/li]
[li]Twitch[/li]
[li]Spotify[/li]
[li]SoundCloud[/li]
[/list]

[b][color=#27ae60]Professional, Developer and Gaming Platforms[/color][/b]
[list]
[li]LinkedIn[/li]
[li]GitHub[/li]
[li]GitLab[/li]
[li]Codeberg[/li]
[li]Steam[/li]
[/list]

[b][color=#27ae60]Creators and Personal Websites[/color][/b]
[list]
[li]Patreon[/li]
[li]Personal Website[/li]
[/list]

[color=#d35400][b]Administrator Control:[/b][/color] Each supported network can be individually enabled or disabled, allowing administrators to decide which platforms are available to their members.

[hr]

[size=3][color=#2980b9][b]Easy Profile Management[/b][/color][/size]

Members can add, update or remove their social media links directly from their forum profile.

[center][b][color=#27ae60]Profile > Modify Profile > Social Media Links[/color][/b][/center]

The modification makes adding links straightforward by supporting multiple input formats.

[b]Members can enter:[/b]
[list]
[li]A username, such as [i]name.bsky.social[/i][/li]
[li]A complete social media profile URL[/li]
[li]A Mastodon address using [i]@user@instance[/i][/li]
[/list]

Supported inputs are automatically processed into the appropriate profile links.

[color=#27ae60][b]Simple for members. Easy to manage for administrators.[/b][/color]

[hr]

[size=3][color=#2980b9][b]Link Validation and Security[/b][/color][/size]

Social Media Links includes link validation to help prevent misleading or disguised social media URLs.

For supported network profiles, links are checked against their respective network domains.

[b]Features include:[/b]
[list]
[li]Validation of supported social network URLs[/li]
[li]Support for usernames and complete profile links[/li]
[li]Compatibility with federated Mastodon and Pixelfed instances[/li]
[li]Checks against unrelated domains masquerading as social network links[/li]
[li]Permission-based control over link management and visibility[/li]
[/list]

[hr]

[size=3][color=#2980b9][b]Built-In Icons[/b][/color][/size]

The icons come from [b]Font Awesome Free[/b], plus [b]Simple Icons[/b] for Codeberg, but only the 22 this modification uses are included, as part of its own small stylesheet. There is no icon font to download and [b]nothing is loaded from a third party[/b]. The stylesheet is only loaded in topics where somebody has added links.

If another modification adds a network of its own, its icon may need the full Font Awesome. In that case only, it is loaded from the address in the settings, which is the [b]cdnjs CDN[/b] by default.

[color=#d35400][b]Privacy notice:[/b][/color] Loading Font Awesome from a third-party CDN exposes visitor IP addresses and request information to the CDN operator. To avoid this, use a self-hosted copy or leave the setting blank.

[b]Icon Licensing:[/b]
[list]
[li]Font Awesome Free icons: CC BY 4.0[/li]
[li]Simple Icons (Codeberg): CC0 1.0[/li]
[/list]

[hr]

[size=3][color=#2980b9][b]Advanced Permission Controls[/b][/color][/size]

Social Media Links integrates directly with SMF's existing permission system.

Administrators can decide who is allowed to add social media links, manage other members' links and view social media icons.

[b]Permission Settings:[/b]

[center][color=#27ae60][b]Admin > Permissions > General Permissions > Profile[/b][/color][/center]

[b]Available permissions:[/b]
[list]
[li][b]Add social media links below signature[/b] - Own profile / Any profile[/li]
[li][b]See social media icons on posts[/b][/li]
[/list]

[b][color=#27ae60]Default Permissions After Installation[/color][/b]
[list]
[li][b]Regular Members:[/b] Can add and edit their own social media links.[/li]
[li][b]Global Moderators:[/b] Can manage social media links on any member's profile.[/li]
[li][b]Everyone, including Guests:[/b] Can view social media icons on posts.[/li]
[/list]

[b][color=#27ae60]Post Count Based Permissions[/color][/b]

Want to make social media links a benefit for established members?

You can configure permissions based on post count groups, allowing only members who meet a certain posting threshold to display their links.

For example, you could allow members with [b]50 or more posts[/b] to add social media links.

To enable this functionality, navigate to:

[b]Admin > Permissions > Settings[/b]

Enable:

[i]Enable permissions for post count based groups[/i]

Then configure the desired permissions for your post count groups.

[color=#d35400][b]Important:[/b][/color] If a member loses permission to display their social media links, their icons are hidden automatically.

Their saved links are [b]not deleted[/b], meaning they can be displayed again if the member regains permission.

[hr]

[size=3][color=#2980b9][b]Administrator Configuration[/b][/color][/size]

All modification settings are conveniently located within the SMF administration panel.

[center][color=#27ae60][b]Admin > Configuration > Modification Settings > Social Media Links[/b][/color][/center]

From here, administrators can:
[list]
[li]Enable or disable individual social networks[/li]
[li]Choose where Font Awesome comes from, if another modification needs it[/li]
[li]Choose no separator, dotted, solid, dashed or double line above icons[/li]
[/list]

Permissions are managed separately through SMF's standard permission system.

[hr]

[size=3][color=#2980b9][b]Installation[/b][/color][/size]

Installing Social Media Links is straightforward and uses SMF's built-in Package Manager.

[list]
[li][b]Step 1:[/b] Download the Social Media Links installation package.[/li]
[li][b]Step 2:[/b] Navigate to Admin > Packages > Download Packages.[/li]
[li][b]Step 3:[/b] Upload the package.[/li]
[li][b]Step 4:[/b] Click Install Now.[/li]
[li][b]Step 5:[/b] Review the available settings and permissions.[/li]
[/list]

Once installed, members can begin adding their social media profiles immediately, provided they have the appropriate permissions.

[hr]

[center][size=4][color=#27ae60][b]No Core File Edits![/b][/color][/size]

[b]Hook-Based Integration for SMF 2.1.x[/b]
Member links are stored in the dedicated sociallinks_members table. Upgrades migrate saved links from the legacy members column before removing it. Back up your database before upgrading.
[/center]

Unlike modifications that directly alter SMF's source files, Social Media Links uses [b]SMF integration hooks[/b].

The icons are displayed using SMF's built-in [b]below signature[/b] output area in Display.template.php.

[b][color=#27ae60]Benefits include:[/color][/b]
[list]
[li]No SMF core file modifications[/li]
[li]No standard theme modifications required[/li]
[li]Integration through SMF's existing hook system[/li]
[li]Improved compatibility with SMF updates[/li]
[li]Reduced potential for conflicts with other modifications[/li]
[li]Simpler installation and uninstallation[/li]
[/list]

[center][color=#27ae60][b]Install the package, not a collection of manual code changes![/b][/color][/center]

[hr]

[size=3][color=#2980b9][b]Custom Theme Compatibility[/b][/color][/size]

Most themes retaining SMF's standard signature output functionality should work without modification.

However, some heavily customised themes may have removed the built-in below-signature area.

If your theme does not include this area, the social media icons may not appear.

[b][color=#d35400]Custom Themes Only:[/color][/b]

If the below-signature output area is missing, add the following code to your custom theme's [b]Display.template.php[/b], immediately after the signature output:

[code]
if (!empty($message['custom_fields']['below_signature']))
{
    echo '<div class="custom_fields_below_signature"><ul class="nolist">';
    foreach ($message['custom_fields']['below_signature'] as $custom)
        echo '<li class="custom ', $custom['col_name'], '">', $custom['value'], '</li>';
    echo '</ul></div>';
}
[/code]

[color=#27ae60][b]Note:[/b][/color] This additional step is only necessary if your custom theme has removed the relevant SMF output area.

Standard SMF themes do not require this modification.

[hr]

[size=3][color=#2980b9][b]Uninstallation[/b][/color][/size]

Social Media Links can be uninstalled through SMF's Package Manager.

During uninstallation, you will have the option to select:

[b]"Remove all data associated with this modification"[/b]

If selected, this removes:
[list]
[li]Stored member social media links[/li]
[li]Modification-specific permissions[/li]
[li]Modification settings[/li]
[/list]

[color=#d35400][b]Important:[/b][/color] Selecting this option permanently deletes the stored social media information.

If you plan to reinstall the modification and wish to retain your members' links, leave this option unchecked.

[hr]

[center]
[size=4][color=#2980b9][b]Bring Your Community Together[/b][/color][/size]

Whether your members are content creators, gamers, developers, musicians or simply enjoy connecting across different platforms, Social Media Links makes it easier for everyone to share their online presence.

[b]Lightweight. Customisable. Easy to Use.[/b]

[color=#27ae60][b]21 Supported Platforms + Personal Websites | Flexible Permissions | Easy Profile Management[/b][/color]

[size=3][b]Social Media Links - 1.3.0[/b][/size]

[i]Connect your community, one profile at a time.[/i]

[b]Developed by [url="https://boredskull.net"][color=#2980b9]BoredSkull[/color][/url][/b]

[color=#777777][size=2]Released under the ISC Licence[/size][/color]
[/center]
[hr]
[b]Changes in v1.3.0[/b]
[list]
[li]Added Codeberg. Members can enter a username or a full codeberg.org link.[/li]
[li]Its icon is built in like the others, so nothing extra is loaded.[/li]
[li]Existing links, settings and permissions are kept.[/li]
[/list]

[b]Changes in v1.2.0 (efficiency release)[/b]
[list]
[li]Icons are now built in. Font Awesome, which was nearly 300 KB, is no longer loaded.[/li]
[li]Visitors no longer contact a third-party CDN.[/li]
[li]Topics where nobody has added links load nothing except one quick check.[/li]
[li]Each member's icons are put together once per page instead of once per post.[/li]
[li]Brand colours moved from every icon into the stylesheet.[/li]
[li]Existing links, settings and permissions are kept.[/li]
[/list]

[b]Changes in v1.1.2[/b]
[list]
[li]Added the ISC licence declaration to the package installer and documented PHP compatibility.[/li]
[li]Removed unused repository and workflow files from the distribution package.[/li]
[li]Moved the Website label and social media accessibility label into the language system, including Finnish.[/li]
[li]Updated global variable declarations and wrapped long comments to meet SMF coding guidelines.[/li]
[li]Documented CDN privacy implications and the self-hosted Font Awesome option.[/li]
[li]Converted integration hooks to file-specific loading and removed the legacy pre-include hook.[/li]
[li]Moved member links into a dedicated database table, with migration of existing data and removal of the obsolete core column.[/li]
[li]Added batched link retrieval and cleanup when member accounts are deleted.[/li]
[li]Updated upgrade and uninstall routines to match the new storage and hook structure.[/li]
[/list]

[b]Changes in v1.1.1[/b]
[list]
[li]Standardised ISC licence headers across all PHP files.[/li]
[li]Completed the Finnish settings translation and included it in installation, upgrade and removal.[/li]
[/list]

[b]Changes in v1.1.0[/b]
[list]
[li]Platform labels and their corresponding fields now form compact, clearly associated rows.[/li]
[li]Subtle alternating row backgrounds and dividers make the list easier to follow.[/li]
[li]The entire row highlights on mouse hover and keyboard focus.[/li]
[li]Mobile layout stacks platform labels directly above their fields.[/li]
[li]Validation errors are linked to their inputs for assistive technology.[/li]
[li]Dedicated Social Media Links subsection under Configuration > Modification Settings instead of Miscellaneous.[/li]
[li]Choose None, Dotted, Solid, Dashed or Double as the separator above icons.[/li]
[li]New installs default to None; existing installs retain the old dashed line until changed.[/li]
[li]Existing links and permissions are preserved.[/li]
[/list]
