<?php
/**
 * Simple CRM Pro: picks the page to show, and what they share.
 *
 * @package SimpleCRMPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.1.0
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * The CRM. Every page starts here.
 */
function bscr_main()
{
	global $context, $modSettings, $scripturl, $sourcedir, $txt;

	loadLanguage('SimpleCRM+SimpleCRMMenu');
	isAllowedTo('bscr_view');
	require_once($sourcedir . '/SimpleCRM.php');
	require_once($sourcedir . '/SimpleCRM-Contacts.php');
	loadTemplate('SimpleCRM');
	loadCSSFile('simplecrm.css', array('default_theme' => true, 'minimize' => false, 'seed' => BSCR_VERSION), 'bscr');

	// The function, its file, and what's needed on top of seeing the CRM.
	$pages = array(
		'contacts' => array('bscr_page_contacts', 'Contacts', ''),
		'contact' => array('bscr_page_contact', 'Contacts', ''),
		'edit' => array('bscr_page_edit', 'Contacts', 'bscr_edit'),
	);
	$page = isset($_GET['sa']) && is_string($_GET['sa']) && isset($pages[$_GET['sa']]) ? $_GET['sa'] : 'contacts';
	if ($pages[$page][2] !== '')
		isAllowedTo($pages[$page][2]);

	$context['robot_no_index'] = true;
	$context['linktree'][] = array('url' => $scripturl . '?action=crm', 'name' => $txt['bscr_menu']);
	$context['template_layers'][] = 'bscr';
	$context['bscr_error'] = '';
	$context['bscr_did'] = isset($_SESSION['bscr_did']) ? ($txt['bscr_did_' . $_SESSION['bscr_did']] ?? '') : '';
	if (($_SESSION['bscr_did'] ?? '') === 'cannot')
	{
		$context['bscr_error'] = $context['bscr_did'];
		$context['bscr_did'] = '';
	}
	unset($_SESSION['bscr_did']);

	// Which tab each page belongs to.
	$tabs = array(
		'contacts' => array('contacts contact edit', $txt['bscr_contacts']),
	);
	$context['bscr_tabs'] = array();
	foreach ($tabs as $tab => $about)
		$context['bscr_tabs'][] = array(bscr_url($tab), $about[1], in_array($page, explode(' ', $about[0]), true));

	require_once($sourcedir . '/SimpleCRM-' . $pages[$page][1] . '.php');
	$pages[$page][0]();
	$context['linktree'][] = array('url' => bscr_url($page), 'name' => $context['page_title']);
}

/**
 * Goes to a page after something has been done.
 *
 * @param string $page The page
 * @param string $did Which of the bscr_did_ messages to show
 */
function bscr_done($page, $did)
{
	$_SESSION['bscr_did'] = $did;
	redirectexit('action=crm;sa=' . $page);
}

/**
 * Gets a form ready.
 *
 * @param string $page Where it goes
 * @param string $title Its title
 * @param array $inputs Each with a name and label, and maybe a type, value,
 * options, help, list or required
 * @param array $buttons Extra buttons: name, label and what to confirm
 */
function bscr_form($page, $title, $inputs, $buttons = array())
{
	global $context;

	$context['bscr_form'] = array('url' => bscr_url($page), 'title' => $title, 'inputs' => $inputs, 'buttons' => $buttons);
	$context['sub_template'] = 'bscr_form';
}

/**
 * Gets a table ready.
 *
 * @param array $heads The headings
 * @param array $rows The rows, as HTML
 * @param string $none What to say if it's empty
 * @param int $total How many rows there are in all, if it has pages
 * @param string $page The page it's on
 */
function bscr_list($heads, $rows, $none, $total = 0, $page = '')
{
	global $context;

	$start = bscr_start($total);
	$context['bscr_list'] = array(
		'heads' => $heads,
		'rows' => $rows,
		'none' => $none,
		'pages' => $total > 30 ? constructPageIndex(bscr_url($page) . ';start=%1$d', $start, $total, 30, true) : '',
	);
	$context['sub_template'] = 'bscr_list';
}

/**
 * Where a table's page starts.
 *
 * @param int $total How many rows there are
 * @return int
 */
function bscr_start($total)
{
	return intdiv(max(0, min((int) ($_REQUEST['start'] ?? 0), $total - 1)), 30) * 30;
}
