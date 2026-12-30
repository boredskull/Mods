<?php

/**
 * Spam Checker Pro: Admin > Configuration > Spam Checker Pro.
 *
 * @package SpamCheckerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.1
 */

if (!defined('SMF'))
	die('No direct access...');

class SpamCheckerAdmin
{
	public static function main()
	{
		global $context, $txt, $sourcedir, $scripturl;

		isAllowedTo('admin_forum');
		SpamCheckerPro::core();
		loadLanguage('SpamCheckerProAdmin');
		require_once($sourcedir . '/ManageServer.php');
		require_once($sourcedir . '/Class-SpamCheckerPro-Services.php');
		loadTemplate('SpamCheckerPro');
		loadCSSFile('spamcheckerpro.css', array('minimize' => true, 'default_theme' => true, 'seed' => SpamCheckerPro::VERSION), 'smf_spamcheckerpro');

		$sa = isset($_REQUEST['sa']) && in_array($_REQUEST['sa'], array('services', 'settings', 'scan'), true) ? $_REQUEST['sa'] : 'services';
		$context['page_title'] = $txt['scp_title'];
		$context['sub_action'] = $sa;
		$context['scp_url'] = $scripturl . '?action=admin;area=spamchecker;sa=' . $sa;
		$context[$context['admin_menu_name']]['tab_data'] = array(
			'title' => $txt['scp_title'], 'description' => $txt['scp_desc_services'],
			'tabs' => array('services' => array('description' => $txt['scp_desc_services']), 'settings' => array('description' => $txt['scp_desc_settings']), 'scan' => array('description' => $txt['scp_desc_scan'])),
		);
		self::$sa();
	}

	private static function services()
	{
		global $context, $txt, $modSettings;

		if (isset($_POST['save']) || (isset($_POST['test']) && is_array($_POST['test'])))
		{
			checkSession();
			validateToken('scp-services');

			$new = array();
			$problem = '';
			foreach (SpamCheckerCore::$services as $id)
			{
				$old = SpamCheckerCore::service($id);
				// Not on the page, so nothing was said about it. The choice is
				// still there when that mod comes back.
				if ($id === 'ai' && !SpamCheckerCore::installed('ai'))
				{
					$new[$id] = array('on' => $old['on'] ? 1 : 0) + $old;
					continue;
				}
				$key = isset($_POST['key'][$id]) && is_string($_POST['key'][$id]) ? trim(un_htmlspecialchars($_POST['key'][$id])) : '';
				$stored = !empty($_POST['forget'][$id]) ? '' : $old['key'];
				if ($key !== '')
				{
					$locked = strlen($key) <= 255 ? SpamCheckerServices::lock($key) : '';
					if ($locked === '')
						$problem = 'openssl';
					else
						$stored = $locked;
				}
				$new[$id] = array('on' => empty($_POST['on'][$id]) ? 0 : 1, 'weight' => isset($_POST['weight'][$id]) ? max(0, min(100, (int) $_POST['weight'][$id])) : 100, 'key' => $stored);
			}
			updateSettings(array('scp_services' => json_encode($new), 'scp_report' => empty($_POST['report']) ? '0' : '1', 'scp_hash_email' => empty($_POST['hash_email']) ? '0' : '1', 'scp_problems' => '{}'));
			$_SESSION['scp_saved'] = array($problem, '', '');

			if (isset($_POST['test']))
			{
				$id = (string) key($_POST['test']);
				if (in_array($id, array('sfs', 'cleantalk', 'akismet', 'abuseipdb', 'honeypot'), true))
					$_SESSION['scp_saved'] = array($problem, $id, !in_array($id, SpamCheckerServices::$keyed, true) || SpamCheckerCore::service($id)['key'] !== '' ? SpamCheckerServices::test($id) : $txt['scp_no_key']);
			}
			redirectexit('action=admin;area=spamchecker;sa=services');
		}

		$context['scp_saved'] = isset($_SESSION['scp_saved']) ? $_SESSION['scp_saved'] : null;
		unset($_SESSION['scp_saved']);
		$context['scp_services'] = array();
		$problems = SpamCheckerServices::problems();
		$results = self::results();
		foreach (SpamCheckerCore::$services as $id)
		{
			if ($id === 'ai' && !SpamCheckerCore::installed('ai'))
				continue;
			$s = SpamCheckerCore::service($id);
			$context['scp_services'][$id] = array(
				'on' => $s['on'], 'weight' => $s['weight'], 'has_key' => $s['key'] !== '', 'keyed' => in_array($id, SpamCheckerServices::$keyed, true) || $id === 'sfs',
				'needs_key' => in_array($id, SpamCheckerServices::$keyed, true) && $s['key'] === '',
				'testable' => !in_array($id, array('own', 'ai'), true),
				'off' => $id === 'ai' && empty($modSettings['aiassist_enabled']),
				'results' => isset($results[$id]) ? $results[$id] : null,
				'problem' => $s['on'] && isset($problems[$id]) ? $GLOBALS['smcFunc']['htmlspecialchars'](SpamCheckerCore::problem((string) $problems[$id][2]), ENT_QUOTES) : '',
				'paused' => isset($problems[$id][1]) && $problems[$id][1] > time() ? (int) ceil(($problems[$id][1] - time()) / 60) : 0,
			);
		}
		// A text for the privacy policy that only names what's in use.
		$out = $text = array();
		foreach (array_diff(SpamCheckerCore::$services, array('own')) as $id)
			if (SpamCheckerServices::ready($id))
			{
				$out[] = $id === 'ai' ? $txt['scp_privacy_ai'] : $txt['scp_service_' . $id];
				if (in_array($id, array('cleantalk', 'akismet', 'ai'), true))
					$text[] = $id;
			}
		$context['scp_privacy'] = !$out ? $txt['scp_privacy_none'] : sprintf($txt[$text ? 'scp_privacy_text' : 'scp_privacy_text_ip'], sentence_list($out));
		$context['scp_report'] = !empty($modSettings['scp_report']);
		$context['scp_hash'] = (bool) SpamCheckerCore::setting('hash_email', 0);
		createToken('scp-services');
		$context['sub_template'] = 'scp_services';
	}

	/**
	 * Is a service worth keeping? What it said lately, and how often staff
	 * disagreed.
	 */
	private static function results()
	{
		global $smcFunc;

		$all = array();
		$request = $smcFunc['db_query']('', '
			SELECT found, status
			FROM {db_prefix}scp_log
			WHERE log_time > {int:since}
				AND kind NOT IN ({array_string:tools})
			ORDER BY id_log DESC
			LIMIT 2000',
			array('since' => time() - 30 * 86400, 'tools' => array('manual', 'scan', 'api'))
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			foreach (json_decode($row['found'], true) ?: array() as $id => $f)
			{
				if (!isset($f['risk']))
					continue;
				$all += array($id => array(0, 0, 0));
				$all[$id][0]++;
				if ($f['risk'] >= 50)
				{
					$all[$id][1]++;
					if ($row['status'] === 'approved')
						$all[$id][2]++;
				}
			}
		$smcFunc['db_free_result']($request);

		return $all;
	}

	private static function settings()
	{
		global $context, $txt, $modSettings, $scripturl;

		// Only mention mods that are here.
		$also = array_filter(array(SpamCheckerCore::installed('blog') ? $txt['scp_also_blog'] : '', SpamCheckerCore::installed('ad') ? $txt['scp_also_ad'] : ''));
		$vars = array(
			array('check', 'scp_enabled'),
			'',
			array('title', 'scp_signups'),
			array('check', 'scp_check_signups'),
			array('check', 'scp_trap', 'subtext' => $txt['scp_trap_sub']),
			array('int', 'scp_signup_hold', 'min' => 0, 'max' => 100, 'postinput' => '%', 'subtext' => $txt['scp_signup_hold_sub']),
			array('int', 'scp_signup_block', 'min' => 0, 'max' => 100, 'postinput' => '%', 'subtext' => $txt['scp_signup_block_sub']),
			array('title', 'scp_posts'),
			array('check', 'scp_check_posts', 'subtext' => $txt['scp_check_posts_sub'] . ($also ? ' ' . sprintf($txt['scp_also'], sentence_list($also)) : '')),
			array('check', 'scp_check_pms', 'subtext' => $txt['scp_check_pms_sub']),
			array('check', 'scp_check_profiles', 'subtext' => $txt['scp_check_profiles_sub']),
			array('int', 'scp_first_posts', 'min' => 1, 'max' => 1000, 'subtext' => $txt['scp_first_posts_sub']),
		);
		if (!empty($modSettings['tl_enabled']))
			$vars[] = array('int', 'scp_trust_level', 'min' => 0, 'max' => 20, 'subtext' => $txt['scp_trust_level_sub']);
		$vars = array_merge($vars, array(
			array('int', 'scp_post_hold', 'min' => 0, 'max' => 100, 'postinput' => '%', 'subtext' => $txt['scp_post_hold_sub']),
			array('int', 'scp_post_block', 'min' => 0, 'max' => 100, 'postinput' => '%', 'subtext' => $txt['scp_post_block_sub']),
			array('large_text', 'scp_words', 6, 'subtext' => $txt['scp_words_sub']),
			array('large_text', 'scp_domains', 4, 'subtext' => $txt['scp_domains_sub']),
			array('title', 'scp_more'),
			array('int', 'scp_days', 'min' => 1, 'max' => 365, 'subtext' => $txt['scp_days_sub']),
			'',
			array('permissions', 'scp_manage', 'exclude' => array(-1, 0)),
			array('permissions', 'scp_exempt', 'exclude' => array(-1)),
		));

		if (isset($_GET['save']))
		{
			checkSession();
			saveDBSettings($vars);
			$_SESSION['scp_saved'] = true;
			redirectexit('action=admin;area=spamchecker;sa=settings');
		}
		if (!empty($_SESSION['scp_saved']))
			$context['saved_successful'] = true;
		unset($_SESSION['scp_saved']);
		$context['post_url'] = $context['scp_url'] . ';save';
		$context['settings_title'] = $txt['scp_tab_settings'];
		if (empty($modSettings['postmod_active']))
			$context['settings_message'] = '<div class="noticebox">' . sprintf($txt['scp_postmod_off'], $scripturl . '?action=admin;area=permissions;sa=postmod') . '</div>';
		$context['sub_template'] = 'show_settings';
		prepareDBSettingContext($vars);
	}

	/**
	 * Looks at accounts you already have, a few at a time. Only Stop Forum
	 * Spam and our own checks: the others count or charge.
	 */
	private static function scan()
	{
		global $context, $smcFunc;

		$context['scp_scan'] = null;
		if (isset($_POST['scan']))
		{
			checkSession();
			validateToken('scp-scan');

			$posts = isset($_POST['posts']) ? max(0, min(1000, (int) $_POST['posts'])) : 0;
			$after = isset($_POST['after']) ? max(0, (int) $_POST['after']) : 0;
			$done = isset($_POST['done']) ? max(0, (int) $_POST['done']) : 0;
			$hits = isset($_POST['hits']) ? max(0, (int) $_POST['hits']) : 0;

			$where = '
				mem.posts <= {int:posts}
				AND mem.id_group NOT IN ({array_int:staff})
				AND mem.is_activated IN ({array_int:active})';
			$params = array('posts' => $posts, 'staff' => array(1, 2), 'active' => array(0, 1, 3), 'after' => $after, 'scan' => 'scan');
			$request = $smcFunc['db_query']('', '
				SELECT COUNT(*)
				FROM {db_prefix}members AS mem
				WHERE ' . $where,
				$params
			);
			list ($total) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);

			$rows = array();
			$request = $smcFunc['db_query']('', '
				SELECT mem.id_member, mem.real_name, mem.email_address, mem.member_ip
				FROM {db_prefix}members AS mem
				WHERE ' . $where . '
					AND mem.id_member > {int:after}
				ORDER BY mem.id_member
				LIMIT 10',
				$params
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$rows[] = $row;
			$smcFunc['db_free_result']($request);

			$end = microtime(true) + 15;
			$error = '';
			$seen = 0;
			foreach ($rows as $row)
			{
				$r = SpamCheckerCore::check(array(
					'kind' => 'scan', 'member' => (int) $row['id_member'], 'name' => $row['real_name'], 'email' => $row['email_address'], 'ip' => (string) inet_dtop($row['member_ip']),
				), array('own', 'sfs'));
				// Carrying on without an answer would call everybody clean.
				// After a few failures it isn't even asked, which is no answer
				// either.
				if (isset($r['found']['sfs']['error']) || (!isset($r['found']['sfs']) && !isset($r['found']['list']) && $r['name'] . $r['email'] . $r['ip'] !== '' && SpamCheckerServices::ready('sfs')))
				{
					$error = $smcFunc['htmlspecialchars'](isset($r['found']['sfs']['error']) ? SpamCheckerCore::problem((string) $r['found']['sfs']['error']) : $GLOBALS['txt']['scp_resting'], ENT_QUOTES);
					break;
				}
				$after = (int) $row['id_member'];
				$seen++;
				$done++;
				if ($r['action'] === 'flagged' && !SpamCheckerCore::count('l.kind = {string:scan} AND l.id_member = {int:member}', array('scan' => 'scan', 'member' => $after)))
				{
					SpamCheckerCore::update(SpamCheckerCore::log($r), array('status' => 'open'));
					$hits++;
				}
				if (microtime(true) > $end)
					break;
			}
			SpamCheckerCore::countOpen();
			$context['scp_scan'] = array(
				'posts' => $posts, 'after' => $after, 'done' => $done, 'hits' => $hits, 'total' => (int) $total, 'error' => $error,
				'more' => $error === '' && $rows && ($seen < count($rows) || count($rows) === 10),
			);
		}
		$context['scp_sfs'] = SpamCheckerServices::ready('sfs');
		createToken('scp-scan');
		$context['sub_template'] = 'scp_scan';
	}
}
