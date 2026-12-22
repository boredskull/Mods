<?php
/**
 * Reply by Email 1.2.0 for SMF 2.1.x: the hooks.
 * Mail itself is handled in BSReplyEmailMail.php and the pages are in BSReplyEmailPages.php; both load only when needed.
 *
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

if (!defined('BSRBE_VERSION'))
	define('BSRBE_VERSION', '1.2.0');

function BSRBE_lang()
{
	static $done = false;
	if (!$done)
	{
		loadLanguage('BSReplyEmail');
		$done = true;
	}
}

function BSRBE_mail()
{
	require_once(__DIR__ . '/BSReplyEmailMail.php');
}

function BSRBE_pages()
{
	require_once(__DIR__ . '/BSReplyEmailPages.php');
}

/** Emoji kept as codes (a database without utf8mb4) back to real ones. */
function BSRBE_emoji($text)
{
	return preg_replace_callback('~&#(\d{4,7});~', function ($m) { return html_entity_decode($m[0], ENT_QUOTES, 'UTF-8'); }, (string) $text);
}

/** integrate_outgoing_email. Always returns true; it never blocks mail. */
function BSRBE_outgoing_email(&$subject, &$message, &$headers, &$to_array)
{
	global $modSettings;
	// Only topic notifications, quotes and mentions carry one of these in their Message-ID.
	if (empty($modSettings['bsrbe_enabled']) || !is_string($headers) || !preg_match('/^Message-ID:\s*<[0-9a-f]{32}-(m|t|msg_quote_|msg_mention_|bsrbe)([0-9]{1,10})@/mi', $headers, $id))
		return true;
	// Our own notes to senders say what they are, so that no autoresponder answers them.
	if ($id[1] === 'bsrbe')
		$headers = rtrim($headers, "\r\n") . (strpos($headers, "\r\n") !== false ? "\r\n" : "\n") . 'Auto-Submitted: auto-replied' . (strpos($headers, "\r\n") !== false ? "\r\n" : "\n");
	elseif (!empty($modSettings['bsrbe_auto']))
	{
		BSRBE_mail();
		BSRBE_add_address($id[1], (int) $id[2], $message, $headers, $to_array);
	}
	return true;
}

function BSRBE_actions(&$actions)
{
	$actions['bsreplyemail'] = array('BSReplyEmailPages.php', 'BSRBE_action');
}

/** integrate_menu_buttons: reviewers who can't open the Moderation Center get a menu link to the queue. */
function BSRBE_menu_buttons(&$buttons)
{
	global $context, $txt, $scripturl, $modSettings;
	if (empty($modSettings['bsrbe_enabled']) || !empty($context['user']['is_guest']) || !empty($context['allow_moderation_center']) || allowedTo('admin_forum') || !allowedTo('bsrbe_review'))
		return;
	BSRBE_lang();
	$waiting = (int) ($modSettings['bsrbe_pending'] ?? 0);
	$button = array('bsreplyemail' => array('title' => $txt['bsrbe_mod_label'] . ($waiting ? ' (' . $waiting . ')' : ''), 'href' => $scripturl . '?action=bsreplyemail', 'show' => true,
		'icon' => 'mail', 'sub_buttons' => array()));
	$out = array();
	foreach ($buttons as $key => $b)
	{
		if ($key === 'mlist')
			$out += $button;
		$out[$key] = $b;
	}
	$buttons = $out + $button;
}

/** integrate_profile_areas */
function BSRBE_profile_areas(&$areas)
{
	global $txt, $modSettings;
	if (empty($modSettings['bsrbe_enabled']) || !isset($areas['edit_profile']))
		return;
	BSRBE_lang();
	$areas['edit_profile']['areas']['bsreplyemail'] = array('label' => $txt['bsrbe_name'], 'file' => 'BSReplyEmailPages.php', 'function' => 'BSRBE_profile',
		'icon' => 'mail', 'permission' => array('own' => array('is_not_guest'), 'any' => array('admin_forum')));
}

function BSRBE_admin_tab(&$sub_actions)
{
	global $context, $txt;
	BSRBE_lang();
	BSRBE_pages();
	$sub_actions['bsreplyemail'] = 'BSRBE_admin';
	if (isset($context['admin_menu_name']))
		$context[$context['admin_menu_name']]['tab_data']['tabs']['bsreplyemail'] = array('label' => $txt['bsrbe_name'], 'description' => $txt['bsrbe_about']);
}

function BSRBE_admin_areas(&$areas)
{
	global $txt;
	BSRBE_lang();
	if (isset($areas['config']['areas']['modsettings']))
		$areas['config']['areas']['modsettings']['subsections']['bsreplyemail'] = array($txt['bsrbe_name']);
}

function BSRBE_credits()
{
	global $context, $txt;
	BSRBE_lang();
	$context['credits_modifications'][] = sprintf($txt['bsrbe_credits'], BSRBE_VERSION);
}

/** integrate_load_permissions */
function BSRBE_permissions(&$permissionGroups, &$permissionList)
{
	BSRBE_lang();
	$permissionList['membergroup']['bsrbe_review'] = array(false, 'maintenance');
}

/** integrate_moderate_areas */
function BSRBE_moderate_areas(&$areas)
{
	global $txt, $modSettings;
	if (empty($modSettings['bsrbe_enabled']))
		return;
	BSRBE_lang();
	$waiting = (int) ($modSettings['bsrbe_pending'] ?? 0);
	$areas[isset($areas['posts']) ? 'posts' : 'main']['areas']['bsreplyemail'] = array('label' => $txt['bsrbe_mod_label'] . ($waiting ? ' (' . $waiting . ')' : ''),
		'file' => 'BSReplyEmailPages.php', 'function' => 'BSRBE_moderate', 'icon' => 'posts', 'permission' => array('admin_forum', 'bsrbe_review'));
}

/** integrate_fetch_alerts */
function BSRBE_fetch_alerts(&$alerts, &$formats)
{
	global $scripturl;
	foreach ($alerts as $id => $a)
		if (($a['content_type'] ?? '') === 'bsrbe')
		{
			BSRBE_lang();
			$msg = (int) ($a['extra']['msg'] ?? 0);
			// content_link has to be a bare address: SMF sends the member there when the alert is opened.
			$url = $scripturl . ($a['content_action'] === 'waiting' ? '?action=bsreplyemail' : '?topic=' . (int) $a['content_id'] . ($msg ? '.msg' . $msg . '#msg' . $msg : '.0'));
			$subject = htmlspecialchars(BSRBE_emoji($a['extra']['subject'] ?? ''), ENT_QUOTES, 'UTF-8');
			$alerts[$id]['extra']['content_link'] = $url;
			$alerts[$id]['extra']['topic_link'] = !empty($a['show_links']) ? '<a href="' . $url . '">' . $subject . '</a>' : '<strong>' . $subject . '</strong>';
			$reason = BSRBE_emoji($a['extra']['reason'] ?? '');
			$alerts[$id]['extra']['reason'] = $reason === '' ? '' : ': ' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8');
		}
}

/** integrate_bsar_triggers */
function BSRBE_bsar_triggers(&$types)
{
	global $txt;
	BSRBE_lang();
	if (!isset($types['bsrbe_published']))
		$types['bsrbe_published'] = $txt['bsrbe_bsar_published'];
}

/** integrate_daily_maintenance */
function BSRBE_daily()
{
	BSRBE_mail();
	BSRBE_tidy();
}

/** integrate_delete_members: a deleted account leaves no address and no email text behind. */
function BSRBE_delete_members($users)
{
	BSRBE_mail();
	BSRBE_forget(array_values(array_filter(array_map('intval', (array) $users))));
}
