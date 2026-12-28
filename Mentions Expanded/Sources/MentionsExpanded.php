<?php
/**
 * Mentions Expanded
 *
 * Adds @everyone, @here and @groupname mentions on top of SMF 2.1's core
 * mentions.
 *
 * This file has what is needed to show a page. Sending mentions is in
 * MentionsExpanded-Post.php and the admin side is in
 * MentionsExpanded-Admin.php.
 *
 * @package MentionsExpanded
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.0
 */

if (!defined('SMF'))
	die('No direct access...');

/**
 * Is the mod (and SMF's own mentions feature) switched on?
 */
function mex_enabled()
{
	global $modSettings;

	return !empty($modSettings['mentions_expanded_enabled']) && !empty($modSettings['enable_mentions']);
}

/**
 * Groups the admin has made mentionable, as id => escaped group name. Asked
 * for at most once per page, even on forums without caching.
 */
function mex_mentionable_groups()
{
	global $modSettings, $smcFunc;
	static $groups = null;

	if ($groups !== null)
		return $groups;

	if (empty($modSettings['mentions_expanded_groups_enabled']) || empty($modSettings['mentions_expanded_groups']))
		return $groups = array();

	if (($groups = cache_get_data('mex_groups', 300)) !== null)
		return $groups;

	$ids = array_filter(array_map('intval', explode(',', $modSettings['mentions_expanded_groups'])));
	$groups = array();

	if (!empty($ids))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_group, group_name
			FROM {db_prefix}membergroups
			WHERE id_group IN ({array_int:groups})
				AND min_posts = {int:no_posts}
				AND id_group != {int:moderators}',
			array(
				'groups' => $ids,
				'no_posts' => -1,
				'moderators' => 3,
			)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			if (trim($row['group_name']) !== '')
				$groups[(int) $row['id_group']] = $row['group_name'];
		$smcFunc['db_free_result']($request);
	}

	// Longest names first so "@Senior Staff" wins over "@Senior".
	uasort($groups, function ($a, $b)
	{
		return strlen($b) - strlen($a);
	});

	cache_put_data('mex_groups', $groups, 300);

	return $groups;
}

/**
 * Regex matching @everyone, @here and the mentionable groups in posts.
 *
 * @return string Empty if there is nothing to highlight.
 */
function mex_highlight_pattern()
{
	global $modSettings;
	static $pattern = null;

	if ($pattern !== null)
		return $pattern;

	$tokens = array_values(mex_mentionable_groups());
	if (!empty($modSettings['mentions_expanded_everyone']))
		$tokens[] = 'everyone';
	if (!empty($modSettings['mentions_expanded_here']))
		$tokens[] = 'here';

	if (empty($tokens))
		return $pattern = '';

	usort($tokens, function ($a, $b)
	{
		return strlen($b) - strlen($a);
	});

	foreach ($tokens as $k => $token)
		$tokens[$k] = preg_quote($token, '~');

	return $pattern = '~(^|[\s(;,])@(' . implode('|', $tokens) . ')(?=$|[\s.,!?;:)<&\'"])~iu';
}

/**
 * integrate_post_parsebbc - highlight @everyone / @here / @group in posts.
 */
function mex_post_parsebbc(&$message, &$smileys, &$cache_id, &$parse_tags)
{
	global $modSettings;

	if (strpos($message, '@') === false || !mex_enabled() || empty($modSettings['mentions_expanded_highlight']) || !empty($parse_tags) || $smileys === 'print')
		return;

	$parts = preg_split('~(<[^>]*>)~', $message, -1, PREG_SPLIT_DELIM_CAPTURE);
	if ($parts === false)
		return;

	// Don't touch text inside code blocks or links.
	$skip = 0;
	$changed = false;
	foreach ($parts as $k => $part)
	{
		if ($part === '')
			continue;

		if ($part[0] === '<')
		{
			if (preg_match('~^<(/?)(code|pre|a)\b~i', $part, $m))
				$skip = max(0, $skip + ($m[1] === '/' ? -1 : 1));
			continue;
		}

		// Most @ signs are SMF's own mentions or email addresses. Only look
		// up the group names if this could really be one of ours.
		if ($skip > 0 || strpos($part, '@') === false || !preg_match('~(?:^|[\s(;,])@\S~', $part))
			continue;

		$pattern = mex_highlight_pattern();
		if ($pattern === '')
			return;

		$replaced = preg_replace($pattern, '$1<span class="mention_expanded">@$2</span>', $part, -1, $count);
		if ($replaced !== null && $count > 0)
		{
			$parts[$k] = $replaced;
			$changed = true;
		}
	}

	if ($changed)
		$message = implode('', $parts);
}

/**
 * integrate_load_theme - a little CSS for highlighted mentions.
 */
function mex_load_theme()
{
	global $modSettings;

	if (!mex_enabled() || empty($modSettings['mentions_expanded_highlight']) || !function_exists('addInlineCss'))
		return;

	// Shorter than the link to a separate file would be.
	addInlineCss('
	.mention_expanded{display:inline-block;padding:0 5px;border-radius:4px;font-weight:bold;background:rgba(250,166,26,.18);color:#b86e00}');
}

/**
 * integrate_fetch_alerts - our alerts read the same as SMF's own.
 *
 * They are stored under a name of their own, because when a post is edited SMF
 * deletes every "mention" alert that didn't come from one of its own mentions.
 */
function mex_fetch_alerts(&$alerts, &$formats)
{
	foreach ($alerts as $id => $alert)
		if ($alert['content_type'] === 'msg' && $alert['content_action'] === 'mex_mention')
		{
			$alerts[$id]['content_action'] = 'mention';
			$alerts[$id]['icon'] = set_alert_icon($alerts[$id]);
		}
}

/**
 * The mentions to suggest while typing.
 *
 * Only what this member may use in this board, so nobody is offered a mention
 * that would do nothing.
 *
 * @return array[] Each with the name and a short description, not escaped
 */
function mex_suggestions()
{
	global $modSettings, $txt;

	if (!mex_enabled())
		return array();

	loadLanguage('MentionsExpanded');

	$suggestions = array();
	foreach (array('everyone', 'here') as $target)
		if (!empty($modSettings['mentions_expanded_' . $target]) && allowedTo('mention_' . $target))
			$suggestions[] = array('name' => $target, 'desc' => $txt['mentions_expanded_suggest_' . $target]);

	if (allowedTo('mention_groups'))
		foreach (mex_mentionable_groups() as $name)
			$suggestions[] = array('name' => un_htmlspecialchars($name), 'desc' => $txt['mentions_expanded_suggest_group']);

	return $suggestions;
}

/**
 * integrate_post_end - adds our mentions to the suggestions in SMF's editor.
 */
function mex_load_suggestions()
{
	global $user_info;

	if ($user_info['is_guest'])
		return;

	$suggestions = mex_suggestions();
	if (empty($suggestions))
		return;

	$suggestions = json_encode($suggestions, JSON_HEX_TAG | JSON_HEX_AMP);
	if ($suggestions === false)
		return;

	// SMF loads the first three itself, but on topic pages not until after the
	// hook we use. Ours has to come last. Loading a file twice does no harm.
	loadJavaScriptFile('jquery.caret.min.js', array('defer' => true), 'smf_caret');
	loadJavaScriptFile('jquery.atwho.min.js', array('defer' => true), 'smf_atwho');
	if (allowedTo('mention'))
		loadJavaScriptFile('mentions.js', array('defer' => true, 'minimize' => true), 'smf_mentions');

	addJavaScriptVar('mex_suggestions', $suggestions);
	loadJavaScriptFile('mentions_expanded.js', array('defer' => true, 'minimize' => true), 'smf_mentions_expanded');
}

/**
 * integrate_display_buttons - the same for quick reply.
 */
function mex_display_buttons()
{
	global $context;

	if (!empty($context['can_reply']))
		mex_load_suggestions();
}

/**
 * integrate_skc_mentions - suggestions in Skull Composer's @mention list.
 */
function mex_skc_mentions(&$extras)
{
	$extras = array_merge((array) $extras, mex_suggestions());
}
