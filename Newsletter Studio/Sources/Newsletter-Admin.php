<?php

/**
 * Newsletter Studio for SMF 2.1 - administration
 *
 * @package NewsletterStudio
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

class NewsletterAdmin
{
	protected static $base = '';

	public static function main()
	{
		global $context, $txt, $scripturl;

		loadLanguage('Newsletter');
		loadTemplate('Newsletter');
		loadCSSFile('newsletter.css', array('minimize' => true), 'smf_newsletter');
		loadJavaScriptFile('newsletter.js', array('minimize' => true, 'defer' => true), 'smf_newsletter');

		self::$base = $scripturl . '?action=admin;area=newsletterstudio';
		$context['nl_base'] = self::$base;

		$subActions = array(
			'dashboard' => array('dashboard', null),
			'campaigns' => array('campaigns', 'send'),
			'edit' => array('edit', 'send'),
			'preview' => array('preview', 'send'),
			'estimate' => array('estimate', 'send'),
			'ai' => array('ai', 'send'),
			'campaign' => array('campaignAction', 'send'),
			'report' => array('report', 'send'),
			'automations' => array('automations', 'send'),
			'automation' => array('automation', 'send'),
			'subscribers' => array('subscribers', 'subs'),
			'subscriber' => array('subscriber', 'subs'),
			'import' => array('import', 'subs'),
			'export' => array('export', 'subs'),
			'lists' => array('lists', 'subs'),
			'forms' => array('forms', 'subs'),
			'form' => array('form', 'subs'),
			'templates' => array('templates', 'send'),
			'template' => array('template', 'send'),
			'suppression' => array('suppression', 'subs'),
			'settings' => array('settings', 'admin'),
			'integrations' => array('integrations', 'admin'),
		);

		$sa = isset($_REQUEST['sa'], $subActions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'dashboard';
		$need = $subActions[$sa][1];
		if ($need === 'send' && !Newsletter::canSend())
			isAllowedTo('newsletter_send');
		elseif ($need === 'subs' && !Newsletter::canManageSubscribers())
			isAllowedTo('newsletter_subscribers');
		elseif ($need === 'admin')
			isAllowedTo('admin_forum');

		$tabFor = array('edit' => 'campaigns', 'report' => 'campaigns', 'campaign' => 'campaigns', 'preview' => 'campaigns', 'automation' => 'automations', 'subscriber' => 'subscribers', 'import' => 'subscribers', 'export' => 'subscribers', 'form' => 'forms', 'template' => 'templates');
		$context[$context['admin_menu_name']]['current_subsection'] = isset($tabFor[$sa]) ? $tabFor[$sa] : $sa;

		$context['page_title'] = $txt['nl_admin_title'];
		$context[$context['admin_menu_name']]['tab_data'] = array(
			'title' => $txt['nl_admin_title'],
			'description' => $txt['nl_admin_desc'],
			'tabs' => array(
				'dashboard' => array(), 'campaigns' => array(), 'automations' => array(), 'subscribers' => array(), 'lists' => array(),
				'forms' => array(), 'templates' => array(), 'suppression' => array(), 'settings' => array(), 'integrations' => array(),
			),
		);

		if (!empty($_SESSION['nl_flash']))
		{
			$context['nl_flash'] = $_SESSION['nl_flash'];
			unset($_SESSION['nl_flash']);
		}

		call_user_func(array(__CLASS__, $subActions[$sa][0]));
	}

	protected static function flash($key, $args = array(), $type = 'info')
	{
		global $txt;
		$_SESSION['nl_flash'] = array('type' => $type, 'text' => vsprintf(isset($txt[$key]) ? $txt[$key] : $key, (array) $args));
	}

	protected static function go($params)
	{
		redirectexit('action=admin;area=newsletterstudio;' . $params);
	}

	protected static function json($data)
	{
		while (ob_get_level() > 0)
			@ob_end_clean();
		header('Content-Type: application/json; charset=UTF-8');
		header('Cache-Control: no-store');
		echo json_encode($data);
		exit;
	}

	protected static function intOrBlank($key)
	{
		return isset($_POST[$key]) && trim($_POST[$key]) !== '' ? max(0, (int) $_POST[$key]) : '';
	}

	protected static function postInts($key)
	{
		return isset($_POST[$key]) && is_array($_POST[$key]) ? array_values(array_unique(array_filter(array_map('intval', $_POST[$key]), function ($v) { return $v !== 0; }))) : array();
	}

	protected static function str($key, $max = 255)
	{
		global $smcFunc;
		$v = isset($_POST[$key]) ? trim(preg_replace('~[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]~u', '', (string) $_POST[$key])) : '';
		return $smcFunc['substr']($v, 0, $max);
	}

	/* ------------------------------------------------------------------
	 * Dashboard
	 * ---------------------------------------------------------------- */

	public static function dashboard()
	{
		global $context, $smcFunc, $txt;

		$q = function ($sql, $params = array()) use ($smcFunc) {
			$request = $smcFunc['db_query']('', $sql, $params);
			$row = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			return (int) $row[0];
		};

		$since = time() - 30 * 86400;
		$context['nl_stats'] = array(
			'active' => $q('SELECT COUNT(*) FROM {db_prefix}nl_subscribers WHERE status = {int:s}', array('s' => Newsletter::SUB_ACTIVE)),
			'pending' => $q('SELECT COUNT(*) FROM {db_prefix}nl_subscribers WHERE status = {int:s}', array('s' => Newsletter::SUB_PENDING)),
			'new30' => $q('SELECT COUNT(*) FROM {db_prefix}nl_subscribers WHERE created >= {int:t} AND source != {string:m}', array('t' => $since, 'm' => 'member')),
			'unsub30' => $q('SELECT COUNT(*) FROM {db_prefix}nl_events WHERE type = {int:u} AND time >= {int:t}', array('u' => Newsletter::EV_UNSUB, 't' => $since)),
			'queued' => $q('SELECT COUNT(*) FROM {db_prefix}nl_queue WHERE status IN ({array_int:w})', array('w' => array(Newsletter::Q_PENDING, Newsletter::Q_HELD))),
			'sent30' => $q('SELECT COUNT(*) FROM {db_prefix}nl_queue WHERE status = {int:s} AND sent_time >= {int:t}', array('s' => Newsletter::Q_SENT, 't' => $since)),
		);

		// Average engagement across the last five finished campaigns.
		$request = $smcFunc['db_query']('', '
			SELECT num_sent, num_opens, num_clicks
			FROM {db_prefix}nl_campaigns
			WHERE kind = {int:k} AND status = {int:sent} AND num_sent > {int:zero}
			ORDER BY finished DESC
			LIMIT 5',
			array('k' => Newsletter::KIND_CAMPAIGN, 'sent' => Newsletter::C_SENT, 'zero' => 0)
		);
		$sent = $opens = $clicks = 0;
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$sent += $row['num_sent'];
			$opens += $row['num_opens'];
			$clicks += $row['num_clicks'];
		}
		$smcFunc['db_free_result']($request);
		$context['nl_stats']['open_rate'] = $sent ? round($opens / $sent * 100, 1) : null;
		$context['nl_stats']['click_rate'] = $sent ? round($clicks / $sent * 100, 1) : null;

		// Growth, day by day.
		$days = array();
		for ($i = 29; $i >= 0; $i--)
			$days[gmdate('Y-m-d', time() - $i * 86400)] = array('in' => 0, 'out' => 0);
		$request = $smcFunc['db_query']('', 'SELECT created FROM {db_prefix}nl_subscribers WHERE created >= {int:t} AND source != {string:m} AND status IN ({array_int:st})', array('t' => $since, 'm' => 'member', 'st' => array(Newsletter::SUB_ACTIVE, Newsletter::SUB_UNSUBSCRIBED)));
		while ($row = $smcFunc['db_fetch_row']($request))
			if (isset($days[$d = gmdate('Y-m-d', (int) $row[0])]))
				$days[$d]['in']++;
		$smcFunc['db_free_result']($request);
		$request = $smcFunc['db_query']('', 'SELECT time FROM {db_prefix}nl_events WHERE type = {int:u} AND time >= {int:t}', array('u' => Newsletter::EV_UNSUB, 't' => $since));
		while ($row = $smcFunc['db_fetch_row']($request))
			if (isset($days[$d = gmdate('Y-m-d', (int) $row[0])]))
				$days[$d]['out']++;
		$smcFunc['db_free_result']($request);
		$context['nl_growth'] = $days;

		$context['nl_recent'] = self::campaignRows('c.kind = {int:k}', array('k' => Newsletter::KIND_CAMPAIGN), 6);

		// Health checks.
		$context['nl_health'] = array();
		if (!Newsletter::enabled())
			$context['nl_health'][] = array('error', $txt['nl_health_disabled']);
		$request = $smcFunc['db_query']('', 'SELECT disabled, next_time FROM {db_prefix}scheduled_tasks WHERE task = {string:t}', array('t' => 'newsletter_studio'));
		$task = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);
		if (!$task || !empty($task['disabled']))
			$context['nl_health'][] = array('error', $txt['nl_health_task_off']);
		$last = (int) Newsletter::setting('nl_last_run', 0);
		if ($context['nl_stats']['queued'] > 0 && $last < time() - 1800)
			$context['nl_health'][] = array('warn', sprintf($txt['nl_health_task_stale'], $last ? timeformat($last) : $txt['nl_never']));
		if (trim((string) Newsletter::setting('nl_postal_address', '')) === '')
			$context['nl_health'][] = array('warn', $txt['nl_health_no_address']);
		if (empty($GLOBALS['webmaster_email']))
			$context['nl_health'][] = array('error', $txt['nl_health_no_from']);
		$context['nl_last_run'] = $last;

		$context['sub_template'] = 'nl_admin_dashboard';
	}

	/* ------------------------------------------------------------------
	 * Campaigns
	 * ---------------------------------------------------------------- */

	protected static function campaignRows($where, array $params, $limit, $start = 0)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT c.*, COALESCE(mem.real_name, {string:empty}) AS author
			FROM {db_prefix}nl_campaigns AS c
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = c.id_member)
			WHERE ' . $where . '
			ORDER BY CASE WHEN c.status = {int:draft} THEN 0 WHEN c.status IN ({array_int:live}) THEN 1 ELSE 2 END, COALESCE(NULLIF(c.finished, 0), NULLIF(c.scheduled, 0), c.updated) DESC, c.id_campaign DESC
			LIMIT {int:start}, {int:limit}',
			$params + array('empty' => '', 'draft' => Newsletter::C_DRAFT, 'live' => array(Newsletter::C_SCHEDULED, Newsletter::C_SENDING, Newsletter::C_PAUSED), 'start' => $start, 'limit' => $limit)
		);
		$rows = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$author = $row['author'];
			$row = NewsletterSender::castCampaign($row);
			$row['author'] = $author;
			unset($row['body'], $row['final_html']);
			$rows[] = $row;
		}
		$smcFunc['db_free_result']($request);

		return $rows;
	}

	public static function campaigns()
	{
		global $context, $smcFunc, $scripturl;

		$filter = isset($_GET['status']) && in_array($_GET['status'], array('draft', 'scheduled', 'sending', 'sent')) ? $_GET['status'] : '';
		$map = array('draft' => array(Newsletter::C_DRAFT), 'scheduled' => array(Newsletter::C_SCHEDULED), 'sending' => array(Newsletter::C_SENDING, Newsletter::C_PAUSED), 'sent' => array(Newsletter::C_SENT, Newsletter::C_CANCELLED));
		$where = 'c.kind = {int:k}' . ($filter !== '' ? ' AND c.status IN ({array_int:st})' : '');
		$params = array('k' => Newsletter::KIND_CAMPAIGN, 'st' => $filter !== '' ? $map[$filter] : array(0));

		$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}nl_campaigns AS c WHERE ' . $where, $params);
		list ($total) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
		$context['page_index'] = constructPageIndex(self::$base . ';sa=campaigns' . ($filter ? ';status=' . $filter : ''), $start, (int) $total, 20);
		$context['nl_campaigns'] = self::campaignRows($where, $params, 20, $start);
		$context['nl_filter'] = $filter;
		$context['sub_template'] = 'nl_admin_campaigns';
	}

	public static function blankCampaign($kind = Newsletter::KIND_CAMPAIGN, $id_automation = 0)
	{
		return array(
			'id_campaign' => 0, 'kind' => $kind, 'id_automation' => $id_automation, 'delay_hours' => 0, 'name' => '',
			'subject' => '', 'subject_b' => '', 'preheader' => '', 'body' => '', 'body_format' => 'bbc', 'body_html' => '', 'final_html' => '',
			'template' => Newsletter::setting('nl_default_template', 'classic'), 'audience' => NewsletterSender::defaultAudience(),
			'status' => Newsletter::C_DRAFT, 'scheduled' => 0, 'started' => 0, 'finished' => 0,
			'track_opens' => (int) Newsletter::setting('nl_track_opens', 1), 'track_clicks' => (int) Newsletter::setting('nl_track_clicks', 1),
			'is_public' => $kind === Newsletter::KIND_CAMPAIGN ? 1 : 0, 'ab_percent' => 0, 'ab_hours' => 4, 'ab_metric' => 'opens', 'ab_winner' => 0,
			'from_name' => '', 'reply_to' => '', 'num_total' => 0, 'num_sent' => 0,
		);
	}

	public static function editable(array $c)
	{
		return $c['kind'] === Newsletter::KIND_AUTOMATION || in_array($c['status'], array(Newsletter::C_DRAFT, Newsletter::C_SCHEDULED));
	}

	public static function edit()
	{
		global $context, $txt, $sourcedir, $smcFunc, $modSettings, $language;

		$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
		if ($id > 0)
		{
			$c = NewsletterSender::campaign($id);
			if (!$c)
				fatal_lang_error('nl_err_not_found', false);
		}
		else
		{
			$auto = isset($_REQUEST['automation']) ? (int) $_REQUEST['automation'] : 0;
			if ($auto > 0 && !isset(NewsletterSender::automations(null, false)[$auto]))
				fatal_lang_error('nl_err_not_found', false);
			$c = self::blankCampaign($auto > 0 ? Newsletter::KIND_AUTOMATION : Newsletter::KIND_CAMPAIGN, $auto);
			if ($auto > 0)
			{
				$steps = NewsletterSender::automationSteps($auto);
				$c['delay_hours'] = empty($steps) ? 0 : end($steps)['delay_hours'] + 72;
			}
		}

		if (!empty($_POST['nl_save']) || !empty($_POST['nl_action']))
			self::save($c);

		if (!self::editable($c))
			self::go('sa=report;id=' . $c['id_campaign']);

		// Editor
		require_once($sourcedir . '/Subs-Editor.php');
		require_once($sourcedir . '/Subs-Post.php');
		$context['nl_html_mode'] = $c['body_format'] === 'html';
		if (!$context['nl_html_mode'])
		{
			$value = un_preparsecode($c['body']);
			create_control_richedit(array(
				'id' => 'nl_body',
				'value' => $value,
				'height' => '380px',
				'width' => '100%',
				'labels' => array('post_button' => $txt['nl_save_draft']),
				'preview_type' => 0,
				'required' => false,
			));
		}
		$context['nl_editor_id'] = 'nl_body';
		$context['nl_can_html'] = allowedTo('admin_forum');

		$context['nl_campaign'] = $c;
		$context['nl_lists'] = Newsletter::lists();
		$context['nl_groups'] = self::groups();
		$context['nl_languages'] = self::languages();
		$context['nl_templates'] = self::templateChoices();
		$context['nl_clubs'] = NewsletterIntegrations::clubs();
		$context['nl_trust'] = NewsletterIntegrations::trustLevels();
		$context['nl_ai'] = NewsletterIntegrations::aiAvailable();
		$context['nl_blocks'] = NewsletterSender::blockList();
		$context['nl_merge'] = NewsletterSender::$mergeTags;
		$context['nl_checks'] = $c['id_campaign'] > 0 ? self::checks($c) : array();
		$context['nl_estimate'] = $c['kind'] === Newsletter::KIND_CAMPAIGN && $c['id_campaign'] > 0 ? NewsletterSender::estimate($c['audience']) : null;
		if ($c['kind'] === Newsletter::KIND_CAMPAIGN && $c['audience']['resend_of'] > 0)
		{
			$orig = NewsletterSender::campaign($c['audience']['resend_of']);
			$context['nl_resend_name'] = $orig ? $orig['name'] : '#' . $c['audience']['resend_of'];
		}
		$context['nl_test_email'] = isset($_SESSION['nl_test_email']) ? $_SESSION['nl_test_email'] : $GLOBALS['user_info']['email'];
		$context['nl_automation'] = $c['kind'] === Newsletter::KIND_AUTOMATION ? NewsletterSender::automations(null, false)[$c['id_automation']] : null;

		$context['page_title'] = $c['id_campaign'] ? $txt['nl_edit_campaign'] : $txt['nl_new_campaign'];
		$context['sub_template'] = 'nl_admin_edit';
	}

	public static function groups()
	{
		global $smcFunc, $txt;

		$groups = array(0 => $txt['nl_regular_members']);
		$request = $smcFunc['db_query']('', '
			SELECT id_group, group_name, min_posts
			FROM {db_prefix}membergroups
			WHERE id_group != {int:mod}
			ORDER BY min_posts, CASE WHEN id_group < {int:newbie} THEN id_group ELSE 4 END, group_name',
			array('mod' => 3, 'newbie' => 4)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$groups[(int) $row['id_group']] = $row['group_name'] . ((int) $row['min_posts'] >= 0 ? ' *' : '');
		$smcFunc['db_free_result']($request);

		return $groups;
	}

	public static function languages()
	{
		$out = array();
		if (function_exists('getLanguages'))
			foreach (getLanguages() as $k => $l)
				$out[$k] = isset($l['name']) ? $l['name'] : $k;
		return $out;
	}

	public static function templateChoices()
	{
		global $smcFunc;

		$out = NewsletterSender::builtinTemplates();
		$request = $smcFunc['db_query']('', 'SELECT id_template, name FROM {db_prefix}nl_templates ORDER BY name', array());
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$out['custom:' . $row['id_template']] = $row['name'];
		$smcFunc['db_free_result']($request);

		return $out;
	}

	protected static function audienceFromPost()
	{
		$a = NewsletterSender::defaultAudience();
		$a['lists'] = self::postInts('aud_lists');
		$a['members'] = !empty($_POST['aud_members']) ? 1 : 0;
		$a['groups'] = isset($_POST['aud_groups']) && is_array($_POST['aud_groups']) ? array_values(array_unique(array_map('intval', $_POST['aud_groups']))) : array();
		foreach (array('min_posts', 'max_posts', 'registered_days', 'active_days', 'inactive_days', 'trust_min') as $k)
			$a[$k] = self::intOrBlank('aud_' . $k);
		$a['language'] = isset($_POST['aud_language']) ? (string) $_POST['aud_language'] : '';
		$a['clubs'] = self::postInts('aud_clubs');
		$a['respect_announce'] = !empty($_POST['aud_respect_announce']) ? 1 : 0;
		$a['skip_unengaged'] = !empty($_POST['aud_skip_unengaged']) ? 1 : 0;
		$resend = isset($_POST['aud_resend_of']) ? (int) $_POST['aud_resend_of'] : 0;
		if ($resend > 0)
		{
			$orig = NewsletterSender::campaign($resend);
			if ($orig && $orig['kind'] === Newsletter::KIND_CAMPAIGN && in_array($orig['status'], array(Newsletter::C_SENT, Newsletter::C_CANCELLED)))
				$a['resend_of'] = $resend;
		}
		return NewsletterSender::decodeAudience(json_encode($a));
	}

	/**
	 * Save from the editor, then do whatever button was pressed.
	 */
	protected static function save(array $c)
	{
		global $smcFunc, $sourcedir, $user_info, $txt;

		checkSession();
		require_once($sourcedir . '/Subs-Post.php');

		if (!self::editable($c))
			self::go('sa=report;id=' . $c['id_campaign']);

		$format = isset($_POST['body_format']) && $_POST['body_format'] === 'html' && allowedTo('admin_forum') ? 'html' : 'bbc';
		// A non-admin may not edit an HTML-mode newsletter's raw code.
		if ($c['body_format'] === 'html' && !allowedTo('admin_forum'))
			$format = 'html';

		// Switching format converts what is in the editor right now, so unsaved edits survive.
		$switching = $format !== $c['body_format'];
		if ($format === 'html')
		{
			if (!allowedTo('admin_forum'))
				$body = $c['body'];
			elseif ($switching)
			{
				$bbc = self::postedBbc();
				$body = $bbc !== '' ? self::bbcToEmail($bbc) : $c['body_html'];
			}
			else
				$body = isset($_POST['nl_body_html']) ? (string) $_POST['nl_body_html'] : '';
			$bodyHtml = $body;
		}
		else
		{
			if ($switching)
			{
				require_once($sourcedir . '/Subs-Editor.php');
				$source = isset($_POST['nl_body_html']) ? (string) $_POST['nl_body_html'] : (string) $c['body'];
				$body = $smcFunc['htmlspecialchars'](un_htmlspecialchars(html_to_bbc($source)), ENT_QUOTES);
				preparsecode($body);
			}
			else
				$body = self::postedBbc();
			$bodyHtml = self::bbcToEmail($body);
		}

		$fields = array(
			'name' => self::str('name', 120),
			'subject' => self::str('subject', 200),
			'subject_b' => !empty($_POST['ab_enabled']) ? self::str('subject_b', 200) : '',
			'preheader' => self::str('preheader', 200),
			'body' => $body,
			'body_format' => $format,
			'body_html' => $bodyHtml,
			'template' => isset($_POST['template'], self::templateChoices()[$_POST['template']]) ? $_POST['template'] : 'classic',
			'track_opens' => !empty($_POST['track_opens']) ? 1 : 0,
			'track_clicks' => !empty($_POST['track_clicks']) ? 1 : 0,
			'from_name' => self::str('from_name', 80),
			'reply_to' => Newsletter::normEmail(self::str('reply_to')) ?: '',
			'updated' => time(),
		);

		if ($c['kind'] === Newsletter::KIND_CAMPAIGN)
		{
			$fields['audience'] = json_encode(self::audienceFromPost());
			$fields['is_public'] = !empty($_POST['is_public']) ? 1 : 0;
			$fields['ab_percent'] = $fields['subject_b'] !== '' ? max(5, min(50, (int) (isset($_POST['ab_percent']) ? $_POST['ab_percent'] : 20))) : 0;
			$fields['ab_hours'] = max(1, min(72, (int) (isset($_POST['ab_hours']) ? $_POST['ab_hours'] : 4)));
			$fields['ab_metric'] = isset($_POST['ab_metric']) && $_POST['ab_metric'] === 'clicks' ? 'clicks' : 'opens';
		}
		else
			$fields['delay_hours'] = max(0, min(24 * 365, (int) round((float) (isset($_POST['delay_value']) ? $_POST['delay_value'] : 0) * (isset($_POST['delay_unit']) && $_POST['delay_unit'] === 'days' ? 24 : 1))));

		if ($fields['subject'] === '')
			$fields['subject'] = $txt['nl_untitled'];
		if ($fields['name'] === '')
			$fields['name'] = $smcFunc['substr']($fields['subject'], 0, 120);

		$types = array();
		foreach ($fields as $k => $v)
			$types[$k] = is_int($v) ? 'int' : 'string';

		if ($c['id_campaign'] > 0)
		{
			$set = array();
			foreach ($fields as $k => $v)
				$set[] = $k . ' = {' . $types[$k] . ':' . $k . '}';
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET ' . implode(', ', $set) . ' WHERE id_campaign = {int:id_campaign}', $fields + array('id_campaign' => $c['id_campaign']));
			$id = $c['id_campaign'];
		}
		else
		{
			$fields += array('kind' => $c['kind'], 'id_automation' => $c['id_automation'], 'status' => $c['kind'] === Newsletter::KIND_AUTOMATION ? Newsletter::C_PAUSED : Newsletter::C_DRAFT, 'created' => time(), 'id_member' => (int) $user_info['id'], 'final_html' => '', 'audience' => json_encode(NewsletterSender::defaultAudience()));
			foreach (array('kind', 'id_automation', 'status', 'created', 'id_member') as $k)
				$types[$k] = 'int';
			$types['final_html'] = 'string';
			$types['audience'] = 'string';
			$cols = array();
			foreach ($types as $k => $t)
				$cols[$k] = $t;
			$id = (int) $smcFunc['db_insert']('insert', '{db_prefix}nl_campaigns', $cols, array_values($fields), array('id_campaign'), 1);
		}

		$c = NewsletterSender::campaign($id);

		// Automation steps go live with their automation.
		if ($c['kind'] === Newsletter::KIND_AUTOMATION)
		{
			$auto = NewsletterSender::automations(null, false)[$c['id_automation']];
			NewsletterSender::render($c);
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET status = {int:s} WHERE id_campaign = {int:id}', array('s' => $auto['enabled'] ? Newsletter::C_SENDING : Newsletter::C_PAUSED, 'id' => $id));
		}

		$action = isset($_POST['nl_action']) ? (string) $_POST['nl_action'] : 'save';

		if ($action === 'test')
		{
			$email = self::str('test_email');
			$_SESSION['nl_test_email'] = $email;
			$sent = 0;
			foreach (array_slice(array_filter(array_map('trim', explode(',', $email))), 0, 5) as $one)
				$sent += NewsletterSender::sendTest($c, $one) ? 1 : 0;
			self::flash($sent ? 'nl_flash_test_sent' : 'nl_flash_test_failed', array(Newsletter::esc($email)), $sent ? 'info' : 'error');
			self::go('sa=edit;id=' . $id);
		}

		if ($c['kind'] === Newsletter::KIND_CAMPAIGN && ($action === 'send' || $action === 'schedule'))
		{
			$errors = array_filter(self::checks($c), function ($x) { return $x[0] === 'error'; });
			if (!empty($errors))
			{
				self::flash('nl_flash_fix_errors', array(), 'error');
				self::go('sa=edit;id=' . $id);
			}

			if ($action === 'schedule')
			{
				$when = self::parseLocalTime(isset($_POST['schedule_at']) ? $_POST['schedule_at'] : '');
				if ($when === false || $when < time() + 60)
				{
					self::flash('nl_flash_bad_time', array(), 'error');
					self::go('sa=edit;id=' . $id);
				}
				$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET status = {int:s}, scheduled = {int:t} WHERE id_campaign = {int:id}', array('s' => Newsletter::C_SCHEDULED, 't' => $when, 'id' => $id));
				self::flash('nl_flash_scheduled', array(timeformat($when)));
				self::go('sa=campaigns');
			}

			$total = NewsletterSender::start($id);
			if ($total === false)
				self::go('sa=report;id=' . $id);
			NewsletterSender::sendBatch(null, $id);
			NewsletterSender::finishCampaigns();
			self::flash('nl_flash_sending', array(comma_format($total)));
			self::go('sa=report;id=' . $id);
		}

		if ($action === 'unschedule' && $c['status'] === Newsletter::C_SCHEDULED)
		{
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET status = {int:s}, scheduled = {int:zero} WHERE id_campaign = {int:id}', array('s' => Newsletter::C_DRAFT, 'zero' => 0, 'id' => $id));
			self::flash('nl_flash_unscheduled');
		}
		else
			self::flash('nl_flash_saved');

		self::go('sa=edit;id=' . $id . ($action === 'preview' ? '#nl_preview' : ''));
	}

	/**
	 * The BBC editor's content, ready to store (as SMF stores posts).
	 */
	protected static function postedBbc()
	{
		global $smcFunc, $sourcedir;

		$body = isset($_POST['nl_body']) ? (string) $_POST['nl_body'] : '';
		if (!empty($_REQUEST['nl_body_mode']))
		{
			require_once($sourcedir . '/Subs-Editor.php');
			$body = un_htmlspecialchars(html_to_bbc($body));
		}
		$body = $smcFunc['htmlspecialchars']($body, ENT_QUOTES);
		preparsecode($body);
		return $body;
	}

	/**
	 * "2026-12-01T09:30" in the admin's own time zone.
	 */
	protected static function parseLocalTime($value)
	{
		global $user_info, $modSettings;

		if (!preg_match('~^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$~', (string) $value))
			return false;
		$tz = !empty($user_info['timezone']) ? $user_info['timezone'] : (!empty($modSettings['default_timezone']) ? $modSettings['default_timezone'] : 'UTC');
		try
		{
			$d = new DateTime($value, new DateTimeZone($tz));
		}
		catch (Exception $e)
		{
			return false;
		}
		return $d->getTimestamp();
	}

	/**
	 * SMF's HTML is styled by the forum's CSS; give the bits that matter in
	 * an inbox some inline style.
	 */
	public static function bbcToEmail($body)
	{
		$html = parse_bbc($body, true, '', array());
		$html = preg_replace('~<img\s(?![^>]*style=)~i', '<img style="max-width:100%;height:auto;border:0;" ', $html);
		$html = str_replace(array('<blockquote class="bbc_standard_quote">', '<blockquote class="bbc_alternate_quote">'), '<blockquote style="border-left:4px solid #dfe5ec;margin:12px 0;padding:6px 14px;color:#555;">', $html);
		$html = preg_replace('~<hr\s*/?>~i', '<hr style="border:0;border-top:1px solid #e3e8ee;margin:20px 0;">', $html);
		return $html;
	}

	/**
	 * Pre-flight checks shown beside the editor and enforced before sending.
	 *
	 * @return array list of array(level ok|warn|error, message)
	 */
	public static function checks(array $c)
	{
		global $txt, $smcFunc;

		$out = array();
		$add = function ($level, $key) use (&$out, $txt) {
			$args = array_slice(func_get_args(), 2);
			$out[] = array($level, vsprintf($txt[$key], $args));
		};

		if (trim($c['subject']) === '' || $c['subject'] === $txt['nl_untitled'])
			$add('error', 'nl_chk_no_subject');
		elseif ($smcFunc['strlen']($c['subject']) > 70)
			$add('warn', 'nl_chk_long_subject', $smcFunc['strlen']($c['subject']));
		else
			$add('ok', 'nl_chk_subject_ok');

		if (preg_match('~(!!|\$\$|\bfree\b|100%|act now|click here|winner)~i', $c['subject'] . ' ' . $c['subject_b']) || ($smcFunc['strlen']($c['subject']) > 8 && strtoupper($c['subject']) === $c['subject'] && preg_match('~[A-Z]~', $c['subject'])))
			$add('warn', 'nl_chk_spammy');

		if (trim($c['preheader']) === '')
			$add('warn', 'nl_chk_no_preheader');

		$plain = trim(strip_tags(preg_replace('~\{block:[a-z0-9_:]+\}~', 'x', $c['body_html'])));
		if ($plain === '' && strpos($c['body_html'], '<img') === false)
			$add('error', 'nl_chk_no_body');

		// Unknown tags and blocks.
		preg_match_all('~\{([a-z_]+)\}~', $c['subject'] . ' ' . $c['body_html'], $m);
		$unknown = array_diff(array_unique($m[1]), NewsletterSender::$mergeTags);
		if (!empty($unknown))
			$add('warn', 'nl_chk_unknown_tags', Newsletter::esc('{' . implode('}, {', $unknown) . '}'));
		preg_match_all('~\{block:([a-z0-9_]+)(?::\d+)?\}~', $c['body_html'], $m);
		$unknownBlocks = array_diff(array_unique($m[1]), NewsletterSender::blockList());
		if (!empty($unknownBlocks))
			$add('warn', 'nl_chk_unknown_blocks', Newsletter::esc(implode(', ', $unknownBlocks)));

		$html = NewsletterSender::render($c, false);
		$kb = round(strlen($html) / 1024);
		if ($kb > 100)
			$add('warn', 'nl_chk_too_big', $kb);
		if (preg_match('~<img[^>]+src="http://~i', $html))
			$add('warn', 'nl_chk_http_images');
		if (preg_match_all('~<a\s~i', $html) > 40)
			$add('warn', 'nl_chk_many_links');
		if (preg_match('~<img(?![^>]*\balt=)[^>]*>~i', $c['body_html']))
			$add('warn', 'nl_chk_no_alt');

		if ($c['subject_b'] !== '' && empty($c[$c['ab_metric'] === 'clicks' ? 'track_clicks' : 'track_opens']))
			$add('error', 'nl_chk_ab_tracking');

		if ($c['subject_b'] !== '' && $c['subject_b'] === $c['subject'])
			$add('warn', 'nl_chk_ab_same');

		if ($c['kind'] === Newsletter::KIND_CAMPAIGN && $c['audience']['resend_of'] > 0)
		{
			$orig = NewsletterSender::campaign($c['audience']['resend_of']);
			if ($orig && empty($orig['track_opens']))
				$add('warn', 'nl_chk_resend_no_opens');
			if ($orig && $orig['finished'] > time() - 86400)
				$add('warn', 'nl_chk_resend_soon');
		}

		if ($c['kind'] === Newsletter::KIND_CAMPAIGN)
		{
			$n = NewsletterSender::estimate($c['audience']);
			if ($n === 0)
				$add('error', 'nl_chk_no_audience');
			else
				$add('ok', 'nl_chk_audience', comma_format($n));
			if ($c['subject_b'] !== '' && $n < 100)
				$add('warn', 'nl_chk_ab_small');
		}

		if (trim((string) Newsletter::setting('nl_postal_address', '')) === '')
			$add('warn', 'nl_chk_no_address');

		return $out;
	}

	public static function preview()
	{
		global $user_info;

		$c = NewsletterSender::campaign(isset($_GET['id']) ? (int) $_GET['id'] : 0);
		if (!$c)
			fatal_lang_error('nl_err_not_found', false);

		$variant = isset($_GET['v']) && $_GET['v'] == 2 ? 2 : 1;
		$c['subject_used'] = NewsletterSender::subjectFor($c, $variant);
		$html = NewsletterSender::render($c, false);
		$sub = array('id_subscriber' => 0, 'email' => $user_info['email'], 'name' => $user_info['name']);

		while (ob_get_level() > 0)
			@ob_end_clean();
		header('Content-Type: text/html; charset=UTF-8');
		header('Content-Security-Policy: ' . NewsletterPublic::CSP);
		header('X-Frame-Options: SAMEORIGIN');
		echo NewsletterSender::personalise($html, $sub, $c);
		exit;
	}

	public static function estimate()
	{
		if (checkSession('post', '', false) !== '')
			self::json(array('ok' => false));
		self::json(array('ok' => true, 'count' => NewsletterSender::estimate(self::audienceFromPost())));
	}

	public static function ai()
	{
		global $txt;

		if (checkSession('post', '', false) !== '')
			self::json(array('ok' => false, 'error' => $txt['nl_err_session']));

		$task = isset($_POST['task']) ? (string) $_POST['task'] : '';
		$r = NewsletterIntegrations::aiSuggest($task, self::str('subject', 200), isset($_POST['body']) ? (string) $_POST['body'] : '', isset($_POST['brief']) ? (string) $_POST['brief'] : '');
		if (!is_array($r))
			self::json(array('ok' => false, 'error' => isset($txt[$r]) ? $txt[$r] : $r));
		self::json(array('ok' => true, 'items' => $r));
	}

	/**
	 * Pause, resume, cancel, push a batch, decide A/B now, duplicate, delete.
	 */
	public static function campaignAction()
	{
		global $smcFunc, $user_info, $txt;

		checkSession('request');
		$c = NewsletterSender::campaign(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0);
		if (!$c)
			fatal_lang_error('nl_err_not_found', false);
		$do = isset($_REQUEST['do']) ? (string) $_REQUEST['do'] : '';
		$id = $c['id_campaign'];

		switch ($do)
		{
			case 'pause':
				if ($c['status'] === Newsletter::C_SENDING && $c['kind'] === Newsletter::KIND_CAMPAIGN)
					$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET status = {int:s} WHERE id_campaign = {int:id}', array('s' => Newsletter::C_PAUSED, 'id' => $id));
				self::flash('nl_flash_paused');
				self::go('sa=report;id=' . $id);

			case 'resume':
				if ($c['status'] === Newsletter::C_PAUSED && $c['kind'] === Newsletter::KIND_CAMPAIGN)
					$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET status = {int:s} WHERE id_campaign = {int:id}', array('s' => Newsletter::C_SENDING, 'id' => $id));
				self::flash('nl_flash_resumed');
				self::go('sa=report;id=' . $id);

			case 'cancel':
				if (in_array($c['status'], array(Newsletter::C_SENDING, Newsletter::C_PAUSED, Newsletter::C_SCHEDULED)) && $c['kind'] === Newsletter::KIND_CAMPAIGN)
				{
					$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_queue SET status = {int:sk} WHERE id_campaign = {int:id} AND status IN ({array_int:w})', array('sk' => Newsletter::Q_SKIPPED, 'id' => $id, 'w' => array(Newsletter::Q_PENDING, Newsletter::Q_HELD)));
					$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET status = {int:s}, finished = {int:now} WHERE id_campaign = {int:id}', array('s' => $c['status'] === Newsletter::C_SCHEDULED ? Newsletter::C_DRAFT : Newsletter::C_CANCELLED, 'now' => $c['status'] === Newsletter::C_SCHEDULED ? 0 : time(), 'id' => $id));
				}
				self::flash('nl_flash_cancelled');
				self::go($c['status'] === Newsletter::C_SCHEDULED ? 'sa=edit;id=' . $id : 'sa=report;id=' . $id);

			case 'batch':
				$n = NewsletterSender::sendBatch(null, $c['kind'] === Newsletter::KIND_CAMPAIGN ? $id : 0);
				NewsletterSender::finishCampaigns();
				self::flash($n > 0 ? 'nl_flash_batch' : 'nl_flash_batch_none', array(comma_format($n)));
				self::go('sa=report;id=' . $id);

			case 'decide':
				NewsletterSender::decideTests($id);
				self::flash('nl_flash_decided');
				self::go('sa=report;id=' . $id);

			case 'duplicate':
				$copy = self::blankCampaign($c['kind'], $c['id_automation']);
				foreach (array('subject', 'subject_b', 'preheader', 'body', 'body_format', 'body_html', 'template', 'track_opens', 'track_clicks', 'is_public', 'ab_percent', 'ab_hours', 'ab_metric', 'from_name', 'reply_to', 'delay_hours') as $k)
					$copy[$k] = $c[$k];
				$copy['name'] = $smcFunc['substr'](sprintf($txt['nl_copy_of'], $c['name']), 0, 120);
				$values = array(
					'kind' => $copy['kind'], 'id_automation' => $copy['id_automation'], 'delay_hours' => $copy['delay_hours'], 'name' => $copy['name'],
					'subject' => $copy['subject'], 'subject_b' => $copy['subject_b'], 'preheader' => $copy['preheader'], 'body' => $copy['body'],
					'body_format' => $copy['body_format'], 'body_html' => $copy['body_html'], 'final_html' => '', 'template' => $copy['template'],
					'audience' => json_encode($c['audience']), 'status' => $c['kind'] === Newsletter::KIND_AUTOMATION ? Newsletter::C_PAUSED : Newsletter::C_DRAFT,
					'track_opens' => $copy['track_opens'], 'track_clicks' => $copy['track_clicks'], 'is_public' => $copy['is_public'],
					'ab_percent' => $copy['ab_percent'], 'ab_hours' => $copy['ab_hours'], 'ab_metric' => $copy['ab_metric'],
					'from_name' => $copy['from_name'], 'reply_to' => $copy['reply_to'], 'created' => time(), 'updated' => time(), 'id_member' => (int) $user_info['id'],
				);
				$cols = array();
				foreach ($values as $k => $v)
					$cols[$k] = is_int($v) ? 'int' : 'string';
				$new = (int) $smcFunc['db_insert']('insert', '{db_prefix}nl_campaigns', $cols, array_values($values), array('id_campaign'), 1);
				self::flash('nl_flash_duplicated');
				self::go('sa=edit;id=' . $new);

			case 'resend':
				if ($c['kind'] !== Newsletter::KIND_CAMPAIGN || !in_array($c['status'], array(Newsletter::C_SENT, Newsletter::C_CANCELLED)))
					self::go('sa=report;id=' . $id);
				$audience = NewsletterSender::defaultAudience();
				$audience['resend_of'] = $id;
				$values = array(
					'kind' => Newsletter::KIND_CAMPAIGN, 'id_automation' => 0, 'delay_hours' => 0, 'name' => $smcFunc['substr'](sprintf($txt['nl_resend_name'], $c['name']), 0, 120),
					'subject' => $c['ab_winner'] === 2 ? $c['subject_b'] : $c['subject'], 'subject_b' => '', 'preheader' => $c['preheader'], 'body' => $c['body'],
					'body_format' => $c['body_format'], 'body_html' => $c['body_html'], 'final_html' => '', 'template' => $c['template'],
					'audience' => json_encode($audience), 'status' => Newsletter::C_DRAFT,
					'track_opens' => 1, 'track_clicks' => $c['track_clicks'], 'is_public' => 0,
					'ab_percent' => 0, 'ab_hours' => 4, 'ab_metric' => 'opens',
					'from_name' => $c['from_name'], 'reply_to' => $c['reply_to'], 'created' => time(), 'updated' => time(), 'id_member' => (int) $user_info['id'],
				);
				$cols = array();
				foreach ($values as $k => $v)
					$cols[$k] = is_int($v) ? 'int' : 'string';
				$new = (int) $smcFunc['db_insert']('insert', '{db_prefix}nl_campaigns', $cols, array_values($values), array('id_campaign'), 1);
				self::flash('nl_flash_resend');
				self::go('sa=edit;id=' . $new);

			case 'delete':
				if ($c['status'] === Newsletter::C_SENDING && $c['kind'] === Newsletter::KIND_CAMPAIGN)
					self::go('sa=report;id=' . $id);
				foreach (array('nl_queue', 'nl_events', 'nl_links') as $t)
					$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $t . ' WHERE id_campaign = {int:id}', array('id' => $id));
				$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_campaigns WHERE id_campaign = {int:id}', array('id' => $id));
				self::flash('nl_flash_deleted');
				self::go($c['kind'] === Newsletter::KIND_AUTOMATION ? 'sa=automation;id=' . $c['id_automation'] : 'sa=campaigns');
		}

		self::go('sa=campaigns');
	}

	/* ------------------------------------------------------------------
	 * Reports
	 * ---------------------------------------------------------------- */

	public static function report()
	{
		global $context, $smcFunc, $txt;

		$c = NewsletterSender::campaign(isset($_GET['id']) ? (int) $_GET['id'] : 0);
		if (!$c)
			fatal_lang_error('nl_err_not_found', false);
		$id = $c['id_campaign'];

		if (isset($_GET['export']))
			self::exportReport($c);

		$request = $smcFunc['db_query']('', '
			SELECT status, COUNT(*) AS n
			FROM {db_prefix}nl_queue
			WHERE id_campaign = {int:id}
			GROUP BY status',
			array('id' => $id)
		);
		$byStatus = array_fill_keys(array(0, 1, 2, 3, 7, 9), 0);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$byStatus[(int) $row['status']] = (int) $row['n'];
		$smcFunc['db_free_result']($request);

		$sent = max(0, $c['num_sent']);
		$context['nl_kpi'] = array(
			'total' => $c['num_total'],
			'sent' => $sent,
			'waiting' => $byStatus[0] + $byStatus[7] + $byStatus[9],
			'failed' => $byStatus[2],
			'skipped' => $byStatus[3],
			'opens' => $c['num_opens'],
			'open_rate' => $sent ? round($c['num_opens'] / $sent * 100, 1) : 0,
			'clicks' => $c['num_clicks'],
			'click_rate' => $sent ? round($c['num_clicks'] / $sent * 100, 1) : 0,
			'cto' => $c['num_opens'] ? round($c['num_clicks'] / $c['num_opens'] * 100, 1) : 0,
			'unsubs' => $c['num_unsubs'],
			'unsub_rate' => $sent ? round($c['num_unsubs'] / $sent * 100, 2) : 0,
			'bounces' => $c['num_bounces'],
			'progress' => $c['num_total'] ? min(100, round(($byStatus[1] + $byStatus[2] + $byStatus[3]) / $c['num_total'] * 100)) : 0,
		);

		$context['nl_ab'] = $c['subject_b'] !== '' && $c['ab_percent'] > 0 ? NewsletterSender::abResults($id) : null;

		// Why people left.
		$context['nl_reasons'] = array();
		if ($c['num_unsubs'] > 0)
		{
			$request = $smcFunc['db_query']('', '
				SELECT detail, COUNT(*) AS n
				FROM {db_prefix}nl_events
				WHERE id_campaign = {int:id}
					AND type = {int:unsub}
				GROUP BY detail',
				array('id' => $id, 'unsub' => Newsletter::EV_UNSUB)
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$context['nl_reasons'][in_array($row['detail'], Newsletter::$unsubReasons, true) ? $row['detail'] : 'none'] = (int) $row['n'];
			$smcFunc['db_free_result']($request);
			arsort($context['nl_reasons']);
		}

		// Who could get a resend.
		$context['nl_can_resend'] = $c['kind'] === Newsletter::KIND_CAMPAIGN && in_array($c['status'], array(Newsletter::C_SENT, Newsletter::C_CANCELLED)) && $c['track_opens'];
		$context['nl_resend_count'] = $context['nl_can_resend'] ? NewsletterSender::estimate(array('resend_of' => $id) + NewsletterSender::defaultAudience()) : 0;

		$context['nl_links'] = array();
		$request = $smcFunc['db_query']('', '
			SELECT l.id_link, l.url, l.clicks, (SELECT COUNT(DISTINCT e.id_subscriber) FROM {db_prefix}nl_events AS e WHERE e.id_link = l.id_link AND e.type = {int:click}) AS people
			FROM {db_prefix}nl_links AS l
			WHERE l.id_campaign = {int:id}
			ORDER BY l.clicks DESC, l.id_link
			LIMIT 25',
			array('id' => $id, 'click' => Newsletter::EV_CLICK)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['nl_links'][] = $row;
		$smcFunc['db_free_result']($request);

		// First 48 hours, by hour.
		$base = $c['started'] ?: $c['created'];
		$hours = array_fill(0, 48, array('o' => 0, 'c' => 0));
		$request = $smcFunc['db_query']('', '
			SELECT type, time
			FROM {db_prefix}nl_events
			WHERE id_campaign = {int:id}
				AND type IN ({array_int:types})
				AND time >= {int:from}
				AND time < {int:to}',
			array('id' => $id, 'types' => array(Newsletter::EV_OPEN, Newsletter::EV_CLICK), 'from' => $base, 'to' => $base + 48 * 3600)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$h = (int) floor(((int) $row['time'] - $base) / 3600);
			$hours[$h][(int) $row['type'] === Newsletter::EV_OPEN ? 'o' : 'c']++;
		}
		$smcFunc['db_free_result']($request);
		$context['nl_hours'] = $hours;

		$context['nl_activity'] = array();
		$request = $smcFunc['db_query']('', '
			SELECT e.type, e.time, e.id_link, s.email, s.id_subscriber, l.url
			FROM {db_prefix}nl_events AS e
				LEFT JOIN {db_prefix}nl_subscribers AS s ON (s.id_subscriber = e.id_subscriber)
				LEFT JOIN {db_prefix}nl_links AS l ON (l.id_link = e.id_link)
			WHERE e.id_campaign = {int:id}
			ORDER BY e.id_event DESC
			LIMIT 30',
			array('id' => $id)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['nl_activity'][] = $row;
		$smcFunc['db_free_result']($request);

		$context['nl_campaign'] = $c;
		$context['nl_automation'] = $c['kind'] === Newsletter::KIND_AUTOMATION ? (NewsletterSender::automations(null, false)[$c['id_automation']] ?? null) : null;
		$context['page_title'] = $txt['nl_report'] . ': ' . $c['name'];
		$context['sub_template'] = 'nl_admin_report';
	}

	protected static function csvOut($filename, array $header, $rows)
	{
		while (ob_get_level() > 0)
			@ob_end_clean();
		header('Content-Type: text/csv; charset=UTF-8');
		header('Content-Disposition: attachment; filename="' . preg_replace('~[^a-z0-9_.\-]~i', '_', $filename) . '"');
		header('Cache-Control: no-store');
		$out = fopen('php://output', 'w');
		fwrite($out, "\xEF\xBB\xBF");
		fputcsv($out, $header);
		foreach ($rows as $r)
			fputcsv($out, array_map(function ($v) {
				// Stop spreadsheet apps treating a value as a formula.
				$v = (string) $v;
				return $v !== '' && strpos('=+-@', $v[0]) !== false ? "'" . $v : $v;
			}, $r));
		fclose($out);
		exit;
	}

	protected static function exportReport(array $c)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT s.email, s.name, q.status, q.variant, q.sent_time, q.opened, q.clicked
			FROM {db_prefix}nl_queue AS q
				INNER JOIN {db_prefix}nl_subscribers AS s ON (s.id_subscriber = q.id_subscriber)
			WHERE q.id_campaign = {int:id}
			ORDER BY q.sent_time, s.email',
			array('id' => $c['id_campaign'])
		);
		$names = array(0 => 'queued', 1 => 'sent', 2 => 'failed', 3 => 'skipped', 7 => 'sending', 9 => 'waiting');
		$f = function ($t) { return $t ? gmdate('Y-m-d H:i:s', (int) $t) : ''; };
		$rows = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = array($row['email'], $row['name'], isset($names[$row['status']]) ? $names[$row['status']] : $row['status'], $row['variant'] ? array(1 => 'A', 2 => 'B', 3 => 'A (winner)', 4 => 'B (winner)')[(int) $row['variant']] : '', $f($row['sent_time']), $f($row['opened']), $f($row['clicked']));
		$smcFunc['db_free_result']($request);

		self::csvOut('newsletter-' . $c['id_campaign'] . '-recipients.csv', array('email', 'name', 'status', 'variant', 'sent_utc', 'opened_utc', 'clicked_utc'), $rows);
	}

	/* ------------------------------------------------------------------
	 * Automations
	 * ---------------------------------------------------------------- */

	public static function automations()
	{
		global $context, $smcFunc;

		$autos = NewsletterSender::automations(null, false);
		foreach ($autos as $id => $a)
		{
			$request = $smcFunc['db_query']('', '
				SELECT
					(SELECT COUNT(*) FROM {db_prefix}nl_auto_enrolled WHERE id_automation = {int:a}),
					(SELECT COUNT(*) FROM {db_prefix}nl_campaigns WHERE kind = {int:k} AND id_automation = {int:a}),
					(SELECT COALESCE(SUM(num_sent), 0) FROM {db_prefix}nl_campaigns WHERE kind = {int:k} AND id_automation = {int:a}),
					(SELECT COALESCE(SUM(num_opens), 0) FROM {db_prefix}nl_campaigns WHERE kind = {int:k} AND id_automation = {int:a})',
				array('a' => $id, 'k' => Newsletter::KIND_AUTOMATION)
			);
			list ($enrolled, $steps, $sent, $opens) = array_map('intval', $smcFunc['db_fetch_row']($request));
			$smcFunc['db_free_result']($request);
			$autos[$id] += array('enrolled' => $enrolled, 'steps' => $steps, 'sent' => $sent, 'opens' => $opens);
		}

		$context['nl_automations'] = $autos;
		$context['nl_lists'] = Newsletter::lists();
		$context['sub_template'] = 'nl_admin_automations';
	}

	public static function automation()
	{
		global $context, $smcFunc, $txt;

		$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
		$all = NewsletterSender::automations(null, false);
		$auto = $id > 0 && isset($all[$id]) ? $all[$id] : array('id_automation' => 0, 'name' => '', 'trigger_type' => 'subscribed', 'trigger_value' => 30, 'id_list' => 0, 'enabled' => 0, 'created' => 0);
		if ($id > 0 && !isset($all[$id]))
			fatal_lang_error('nl_err_not_found', false);

		$do = isset($_REQUEST['do']) ? (string) $_REQUEST['do'] : '';

		if ($do === 'save' || $do === 'toggle' || $do === 'delete')
		{
			checkSession('request');

			if ($do === 'delete' && $id > 0)
			{
				foreach (NewsletterSender::automationSteps($id) as $step)
					foreach (array('nl_queue', 'nl_events', 'nl_links', 'nl_campaigns') as $t)
						$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $t . ' WHERE id_campaign = {int:c}', array('c' => $step['id_campaign']));
				$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_auto_enrolled WHERE id_automation = {int:a}', array('a' => $id));
				$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_automations WHERE id_automation = {int:a}', array('a' => $id));
				self::flash('nl_flash_deleted');
				self::go('sa=automations');
			}

			if ($do === 'toggle' && $id > 0)
				$enabled = $auto['enabled'] ? 0 : 1;
			else
			{
				$trigger = isset($_POST['trigger_type']) && in_array($_POST['trigger_type'], array('subscribed', 'registered', 'inactive')) ? $_POST['trigger_type'] : 'subscribed';
				$fields = array(
					'name' => self::str('name', 120) ?: $txt['nl_untitled'],
					'trigger_type' => $trigger,
					'trigger_value' => max(7, min(3650, (int) (isset($_POST['trigger_value']) ? $_POST['trigger_value'] : 30))),
					'id_list' => isset($_POST['id_list']) ? max(0, (int) $_POST['id_list']) : 0,
				);
				$enabled = !empty($_POST['enabled']) ? 1 : 0;

				if ($id > 0)
					$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_automations SET name = {string:name}, trigger_type = {string:trigger_type}, trigger_value = {int:trigger_value}, id_list = {int:id_list} WHERE id_automation = {int:id}', $fields + array('id' => $id));
				else
					$id = (int) $smcFunc['db_insert']('insert', '{db_prefix}nl_automations',
						array('name' => 'string-120', 'trigger_type' => 'string-20', 'trigger_value' => 'int', 'id_list' => 'int', 'enabled' => 'int', 'created' => 'int'),
						array($fields['name'], $fields['trigger_type'], $fields['trigger_value'], $fields['id_list'], 0, time()),
						array('id_automation'),
						1
					);
			}

			self::setAutomationEnabled($id, $enabled);
			self::flash('nl_flash_saved');
			self::go($do === 'toggle' ? 'sa=automations' : 'sa=automation;id=' . $id);
		}

		$context['nl_auto'] = $auto;
		$context['nl_steps'] = $id > 0 ? NewsletterSender::automationSteps($id) : array();
		$context['nl_lists'] = Newsletter::lists();
		if ($id > 0)
		{
			$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}nl_auto_enrolled WHERE id_automation = {int:a}', array('a' => $id));
			list ($context['nl_auto_enrolled']) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
		}
		$context['sub_template'] = 'nl_admin_automation';
	}

	protected static function setAutomationEnabled($id, $enabled)
	{
		global $smcFunc;

		$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_automations SET enabled = {int:e} WHERE id_automation = {int:id}', array('e' => $enabled ? 1 : 0, 'id' => (int) $id));
		foreach (NewsletterSender::automationSteps($id) as $step)
		{
			if ($enabled)
				NewsletterSender::render($step);
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET status = {int:s} WHERE id_campaign = {int:c}', array('s' => $enabled ? Newsletter::C_SENDING : Newsletter::C_PAUSED, 'c' => $step['id_campaign']));
		}
	}

	/* ------------------------------------------------------------------
	 * Subscribers
	 * ---------------------------------------------------------------- */

	public static function subscribers()
	{
		global $context, $smcFunc, $txt;

		if (isset($_POST['bulk']))
			self::bulk();
		if (isset($_POST['add_subscriber']))
			self::addSubscriber();

		$where = array('1 = 1');
		$params = array();
		$q = isset($_REQUEST['q']) ? trim((string) $_REQUEST['q']) : '';
		if ($q !== '')
		{
			$where[] = '(s.email LIKE {string:q} OR s.name LIKE {string:q})';
			$params['q'] = '%' . strtr($q, array('%' => '\\%', '_' => '\\_')) . '%';
		}
		$status = isset($_REQUEST['status']) && $_REQUEST['status'] !== '' ? (int) $_REQUEST['status'] : -1;
		if ($status >= 0)
		{
			$where[] = 's.status = {int:st}';
			$params['st'] = $status;
		}
		$list = isset($_REQUEST['list']) ? (int) $_REQUEST['list'] : 0;
		if ($list > 0)
		{
			$where[] = 'EXISTS (SELECT 1 FROM {db_prefix}nl_list_subs AS ls WHERE ls.id_subscriber = s.id_subscriber AND ls.id_list = {int:list})';
			$params['list'] = $list;
		}
		$source = isset($_REQUEST['source']) ? preg_replace('~[^a-z]~', '', $_REQUEST['source']) : '';
		if ($source !== '')
		{
			$where[] = 's.source = {string:src}';
			$params['src'] = $source;
		}
		if (!empty($_REQUEST['unengaged']))
		{
			$where[] = 's.since_engaged >= {int:ue}';
			$params['ue'] = max(1, (int) Newsletter::setting('nl_unengaged_after', 10));
		}

		$w = implode(' AND ', $where);
		$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}nl_subscribers AS s WHERE ' . $w, $params);
		list ($total) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$qs = ($q !== '' ? ';q=' . urlencode($q) : '') . ($status >= 0 ? ';status=' . $status : '') . ($list ? ';list=' . $list : '') . ($source !== '' ? ';source=' . $source : '') . (!empty($_REQUEST['unengaged']) ? ';unengaged=1' : '');
		$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
		$context['page_index'] = constructPageIndex(self::$base . ';sa=subscribers' . $qs, $start, (int) $total, 50);

		$request = $smcFunc['db_query']('', '
			SELECT s.*, mem.real_name AS member_name
			FROM {db_prefix}nl_subscribers AS s
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = s.id_member)
			WHERE ' . $w . '
			ORDER BY s.id_subscriber DESC
			LIMIT {int:start}, 50',
			$params + array('start' => $start)
		);
		$context['nl_subscribers'] = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['nl_subscribers'][] = $row;
		$smcFunc['db_free_result']($request);

		$context['nl_total'] = (int) $total;
		$context['nl_filters'] = array('q' => $q, 'status' => $status, 'list' => $list, 'source' => $source, 'unengaged' => !empty($_REQUEST['unengaged']), 'qs' => $qs);
		$context['nl_lists'] = Newsletter::lists();
		$context['sub_template'] = 'nl_admin_subscribers';
	}

	protected static function addSubscriber()
	{
		checkSession();
		$confirmed = !empty($_POST['confirmed']);
		$r = Newsletter::subscribe(self::str('email'), self::str('name', 80), self::postInts('lists'), array(
			'source' => 'admin',
			'confirmed' => $confirmed,
			'double_optin' => true,
			'consent' => $confirmed ? self::str('consent_note', 500) : '',
		));
		$keys = array('invalid' => 'nl_flash_add_invalid', 'suppressed' => 'nl_flash_add_suppressed', 'blocked' => 'nl_flash_add_suppressed', 'already' => 'nl_flash_add_already', 'pending' => 'nl_flash_add_pending', 'subscribed' => 'nl_flash_add_done');
		self::flash($keys[$r['status']], array(), in_array($r['status'], array('invalid', 'suppressed', 'blocked')) ? 'error' : 'info');
		self::go('sa=subscribers');
	}

	protected static function bulk()
	{
		global $smcFunc;

		checkSession();
		$ids = self::postInts('ids');
		$do = isset($_POST['bulk']) ? (string) $_POST['bulk'] : '';
		$list = isset($_POST['bulk_list']) ? (int) $_POST['bulk_list'] : 0;
		if (empty($ids))
			self::go('sa=subscribers');

		$n = 0;
		foreach ($ids as $sid)
		{
			$sub = Newsletter::subscriber($sid);
			if (!$sub)
				continue;
			switch ($do)
			{
				case 'unsubscribe':
					Newsletter::unsubscribe($sid);
					break;
				case 'activate':
					if (in_array($sub['status'], array(Newsletter::SUB_PENDING, Newsletter::SUB_UNSUBSCRIBED)) && Newsletter::isSuppressed($sub['email']) === false)
						$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET status = {int:a}, confirmed = {int:t} WHERE id_subscriber = {int:id}', array('a' => Newsletter::SUB_ACTIVE, 't' => time(), 'id' => $sid));
					break;
				case 'confirm':
					if ($sub['status'] === Newsletter::SUB_PENDING)
						Newsletter::sendConfirmation($sid);
					break;
				case 'add_list':
					if ($list > 0)
						$smcFunc['db_insert']('ignore', '{db_prefix}nl_list_subs', array('id_list' => 'int', 'id_subscriber' => 'int', 'added' => 'int'), array($list, $sid, time()), array('id_list', 'id_subscriber'));
					break;
				case 'remove_list':
					if ($list > 0)
						Newsletter::unsubscribe($sid, 0, array($list));
					break;
				case 'suppress':
					Newsletter::suppress($sub['email'], 'manual');
					break;
				case 'delete':
					foreach (array('nl_list_subs', 'nl_queue', 'nl_events', 'nl_auto_enrolled') as $t)
						$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $t . ' WHERE id_subscriber = {int:id}', array('id' => $sid));
					$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_subscribers WHERE id_subscriber = {int:id}', array('id' => $sid));
					break;
				case 'erase':
					Newsletter::erase($sid);
					break;
				default:
					continue 2;
			}
			$n++;
		}

		self::flash('nl_flash_bulk', array(comma_format($n)));
		self::go('sa=subscribers');
	}

	public static function subscriber()
	{
		global $context, $smcFunc, $txt;

		$sub = Newsletter::subscriber(isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0);
		if (!$sub)
			fatal_lang_error('nl_err_not_found', false);

		if (isset($_POST['save_subscriber']))
		{
			checkSession();
			$want = self::postInts('lists');
			$mine = Newsletter::subscriberLists($sub['id_subscriber']);
			if ($drop = array_diff($mine, $want))
				Newsletter::unsubscribe($sub['id_subscriber'], 0, $drop);
			foreach (array_diff($want, $mine) as $l)
				$smcFunc['db_insert']('ignore', '{db_prefix}nl_list_subs', array('id_list' => 'int', 'id_subscriber' => 'int', 'added' => 'int'), array($l, $sub['id_subscriber'], time()), array('id_list', 'id_subscriber'));

			$status = isset($_POST['status']) ? (int) $_POST['status'] : $sub['status'];
			if ($status !== $sub['status'] && in_array($status, array(0, 1, 2, 3, 4)))
			{
				if ($status === Newsletter::SUB_UNSUBSCRIBED)
					Newsletter::unsubscribe($sub['id_subscriber']);
				else
					$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET status = {int:s} WHERE id_subscriber = {int:id}', array('s' => $status, 'id' => $sub['id_subscriber']));
				if ($status === Newsletter::SUB_ACTIVE)
					Newsletter::unsuppress(Newsletter::emailHash($sub['email']));
			}
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET name = {string:n} WHERE id_subscriber = {int:id}', array('n' => self::str('name', 80), 'id' => $sub['id_subscriber']));
			self::flash('nl_flash_saved');
			self::go('sa=subscriber;id=' . $sub['id_subscriber']);
		}

		$context['nl_sub'] = $sub;
		$context['nl_sub_lists'] = Newsletter::subscriberLists($sub['id_subscriber']);
		$context['nl_lists'] = Newsletter::lists();
		$context['nl_sub_suppressed'] = Newsletter::isSuppressed($sub['email']);

		$context['nl_history'] = array();
		$request = $smcFunc['db_query']('', '
			SELECT c.id_campaign, c.name, c.subject, c.subject_b, c.kind, q.status, q.variant, q.sent_time, q.opened, q.clicked, q.due
			FROM {db_prefix}nl_queue AS q
				INNER JOIN {db_prefix}nl_campaigns AS c ON (c.id_campaign = q.id_campaign)
			WHERE q.id_subscriber = {int:s}
			ORDER BY CASE WHEN q.sent_time = 0 THEN q.due ELSE q.sent_time END DESC
			LIMIT 50',
			array('s' => $sub['id_subscriber'])
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['nl_history'][] = $row;
		$smcFunc['db_free_result']($request);

		$context['sub_template'] = 'nl_admin_subscriber';
	}

	public static function import()
	{
		global $context, $smcFunc, $txt;

		if (isset($_POST['do_import']))
		{
			checkSession();
			@set_time_limit(300);

			$text = isset($_POST['paste']) ? (string) $_POST['paste'] : '';
			if (!empty($_FILES['csv']['tmp_name']) && is_uploaded_file($_FILES['csv']['tmp_name']) && $_FILES['csv']['size'] < 20 * 1048576)
				$text .= "\n" . file_get_contents($_FILES['csv']['tmp_name']);

			$rows = self::parseImport($text);
			$lists = self::postInts('lists');
			$mode = isset($_POST['mode']) && $_POST['mode'] === 'confirm' ? 'confirm' : 'consented';
			$note = self::str('consent_note', 300);
			if ($mode === 'consented' && $note === '')
			{
				self::flash('nl_flash_import_note', array(), 'error');
				self::go('sa=import');
			}

			$counts = array('subscribed' => 0, 'pending' => 0, 'already' => 0, 'suppressed' => 0, 'blocked' => 0, 'invalid' => 0);
			foreach (array_slice($rows, 0, 50000) as $r)
			{
				$res = Newsletter::subscribe($r[0], $r[1], $lists, array(
					'source' => 'import',
					'confirmed' => $mode === 'consented',
					'double_optin' => true,
					'consent' => $mode === 'consented' ? sprintf($txt['nl_consent_import'], $note) : '',
					'ip' => '',
					// Existing contacts don't get the welcome series unless asked for.
					'automations' => !empty($_POST['run_automations']),
				));
				$counts[$res['status']]++;
			}
			$counts['invalid'] += max(0, count($rows) - 50000);

			self::flash('nl_flash_imported', array(comma_format($counts['subscribed']), comma_format($counts['pending']), comma_format($counts['already']), comma_format($counts['suppressed'] + $counts['blocked']), comma_format($counts['invalid'])));
			self::go('sa=subscribers');
		}

		$context['nl_lists'] = Newsletter::lists();
		$context['sub_template'] = 'nl_admin_import';
	}

	/**
	 * Accepts CSV/TSV with or without a header, or one address per line,
	 * or "Name <email>".
	 *
	 * @return array list of array(email, name)
	 */
	public static function parseImport($text)
	{
		$text = str_replace(array("\r\n", "\r"), "\n", (string) $text);
		$text = preg_replace('~^\xEF\xBB\xBF~', '', $text);
		$lines = array_values(array_filter(array_map('trim', explode("\n", $text)), 'strlen'));
		if (empty($lines))
			return array();

		$first = $lines[0];
		$delim = substr_count($first, "\t") > 0 ? "\t" : (substr_count($first, ';') > substr_count($first, ',') ? ';' : ',');
		$emailCol = null;
		$nameCols = array();

		$head = array_map(function ($h) { return strtolower(trim($h, " \"'")); }, str_getcsv($first, $delim));
		if (Newsletter::normEmail(isset($head[0]) ? $head[0] : '') === false && !preg_match('~@~', $first))
		{
			foreach ($head as $i => $h)
			{
				if ($emailCol === null && in_array($h, array('email', 'e-mail', 'email address', 'email_address', 'mail')))
					$emailCol = $i;
				elseif (in_array($h, array('name', 'full name', 'fullname', 'real_name', 'display name', 'first name', 'firstname', 'first_name', 'last name', 'lastname', 'last_name', 'surname')))
					$nameCols[] = $i;
			}
			array_shift($lines);
		}

		$out = array();
		$seen = array();
		foreach ($lines as $line)
		{
			if (preg_match('~^(.*?)<([^>]+)>\s*$~', $line, $m))
			{
				$email = $m[2];
				$name = trim($m[1], " \t\"',;");
			}
			else
			{
				$cells = array_map('trim', str_getcsv($line, $delim));
				if ($emailCol !== null)
					$email = isset($cells[$emailCol]) ? $cells[$emailCol] : '';
				else
				{
					$email = '';
					foreach ($cells as $i => $cell)
						if (strpos($cell, '@') !== false)
						{
							$email = $cell;
							unset($cells[$i]);
							break;
						}
				}
				$parts = array();
				if (!empty($nameCols))
					foreach ($nameCols as $i)
						$parts[] = isset($cells[$i]) ? $cells[$i] : '';
				elseif ($emailCol === null)
					$parts = array_slice(array_values($cells), 0, 1);
				$name = trim(implode(' ', array_filter($parts, 'strlen')));
			}

			$norm = Newsletter::normEmail($email);
			$key = $norm !== false ? $norm : '!' . count($out);
			if (isset($seen[$key]))
				continue;
			$seen[$key] = true;
			$out[] = array($norm !== false ? $norm : $email, $name);
		}

		return $out;
	}

	public static function export()
	{
		global $smcFunc;

		checkSession('get');

		$where = array('1 = 1');
		$params = array();
		if (isset($_REQUEST['status']) && $_REQUEST['status'] !== '' && (int) $_REQUEST['status'] >= 0)
		{
			$where[] = 's.status = {int:st}';
			$params['st'] = (int) $_REQUEST['status'];
		}
		if (!empty($_REQUEST['list']))
		{
			$where[] = 'EXISTS (SELECT 1 FROM {db_prefix}nl_list_subs AS ls WHERE ls.id_subscriber = s.id_subscriber AND ls.id_list = {int:list})';
			$params['list'] = (int) $_REQUEST['list'];
		}

		$lists = Newsletter::lists();
		$names = array(0 => 'pending', 1 => 'active', 2 => 'unsubscribed', 3 => 'bounced', 4 => 'complained');
		$request = $smcFunc['db_query']('', '
			SELECT s.id_subscriber, s.email, s.name, s.status, s.source, s.created, s.confirmed, s.consent_text, s.last_open, s.last_click, s.id_member
			FROM {db_prefix}nl_subscribers AS s
			WHERE ' . implode(' AND ', $where) . '
			ORDER BY s.id_subscriber',
			$params
		);
		$f = function ($t) { return $t ? gmdate('Y-m-d H:i:s', (int) $t) : ''; };
		$rows = array();
		$ids = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$rows[(int) $row['id_subscriber']] = array($row['email'], $row['name'], isset($names[$row['status']]) ? $names[$row['status']] : $row['status'], $row['source'], (int) $row['id_member'] ?: '', $f($row['created']), $f($row['confirmed']), $f($row['last_open']), $f($row['last_click']), $row['consent_text'], '');
			$ids[] = (int) $row['id_subscriber'];
		}
		$smcFunc['db_free_result']($request);

		foreach (array_chunk($ids, 1000) as $chunk)
		{
			$request = $smcFunc['db_query']('', 'SELECT id_subscriber, id_list FROM {db_prefix}nl_list_subs WHERE id_subscriber IN ({array_int:ids})', array('ids' => $chunk));
			while ($row = $smcFunc['db_fetch_row']($request))
				if (isset($lists[(int) $row[1]]))
					$rows[(int) $row[0]][10] .= ($rows[(int) $row[0]][10] !== '' ? '; ' : '') . $lists[(int) $row[1]]['name'];
			$smcFunc['db_free_result']($request);
		}

		self::csvOut('newsletter-subscribers-' . gmdate('Ymd') . '.csv', array('email', 'name', 'status', 'source', 'member_id', 'created_utc', 'confirmed_utc', 'last_open_utc', 'last_click_utc', 'consent', 'lists'), $rows);
	}

	/* ------------------------------------------------------------------
	 * Lists
	 * ---------------------------------------------------------------- */

	public static function lists()
	{
		global $context, $smcFunc, $txt;

		if (isset($_POST['save_list']))
		{
			checkSession();
			$id = isset($_POST['id_list']) ? (int) $_POST['id_list'] : 0;
			$name = self::str('name', 100);
			if ($name === '')
				$name = $txt['nl_untitled'];
			$desc = self::str('description', 255);
			$public = !empty($_POST['is_public']) ? 1 : 0;
			$double = !empty($_POST['double_optin']) ? 1 : 0;

			if ($id > 0)
				$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_lists SET name = {string:n}, description = {string:d}, is_public = {int:p}, double_optin = {int:o} WHERE id_list = {int:id}', array('n' => $name, 'd' => $desc, 'p' => $public, 'o' => $double, 'id' => $id));
			else
				$smcFunc['db_insert']('insert', '{db_prefix}nl_lists', array('name' => 'string-100', 'description' => 'string-255', 'is_public' => 'int', 'double_optin' => 'int', 'created' => 'int'), array($name, $desc, $public, $double, time()), array('id_list'));

			self::flash('nl_flash_saved');
			self::go('sa=lists');
		}

		if (isset($_GET['delete']))
		{
			checkSession('get');
			$id = (int) $_GET['delete'];
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_list_subs WHERE id_list = {int:id}', array('id' => $id));
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_lists WHERE id_list = {int:id}', array('id' => $id));
			self::flash('nl_flash_deleted');
			self::go('sa=lists');
		}

		$context['nl_lists'] = Newsletter::lists(true);
		$context['nl_edit_list'] = isset($_GET['edit'], $context['nl_lists'][(int) $_GET['edit']]) ? $context['nl_lists'][(int) $_GET['edit']] : null;
		$context['sub_template'] = 'nl_admin_lists';
	}

	/* ------------------------------------------------------------------
	 * Sign-up forms
	 * ---------------------------------------------------------------- */

	public static function forms()
	{
		global $context, $smcFunc;

		$context['nl_forms'] = array();
		$request = $smcFunc['db_query']('', 'SELECT id_form FROM {db_prefix}nl_forms ORDER BY id_form', array());
		$ids = array();
		while ($row = $smcFunc['db_fetch_row']($request))
			$ids[] = (int) $row[0];
		$smcFunc['db_free_result']($request);
		foreach ($ids as $id)
			$context['nl_forms'][$id] = NewsletterPublic::loadForm($id);

		$context['nl_lists'] = Newsletter::lists();
		$context['sub_template'] = 'nl_admin_forms';
	}

	public static function form()
	{
		global $context, $smcFunc, $txt;

		$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
		$form = $id > 0 ? NewsletterPublic::loadForm($id) : array(
			'id_form' => 0, 'name' => '', 'title' => $txt['nl_form_title_default'], 'intro' => '', 'lists' => array(), 'ask_name' => 1, 'let_choose' => 0,
			'consent_text' => $txt['nl_form_consent_default'], 'button' => $txt['nl_form_button_default'], 'success' => '', 'redirect_url' => '',
			'double_optin' => -1, 'enabled' => 1, 'signups' => 0, 'created' => 0,
		);
		if ($id > 0 && !$form)
			fatal_lang_error('nl_err_not_found', false);

		if (isset($_REQUEST['delete']) && $id > 0)
		{
			checkSession('get');
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_forms WHERE id_form = {int:id}', array('id' => $id));
			self::flash('nl_flash_deleted');
			self::go('sa=forms');
		}

		if (isset($_POST['save_form']))
		{
			checkSession();
			$redirect = self::str('redirect_url', 255);
			$values = array(
				'name' => self::str('name', 100) ?: $txt['nl_untitled'],
				'title' => self::str('title', 150),
				'intro' => self::str('intro', 1000),
				'lists' => implode(',', array_intersect(self::postInts('lists'), array_keys(Newsletter::lists()))),
				'ask_name' => !empty($_POST['ask_name']) ? 1 : 0,
				'let_choose' => !empty($_POST['let_choose']) ? 1 : 0,
				'consent_text' => self::str('consent_text', 500),
				'button' => self::str('button', 60),
				'success' => self::str('success', 500),
				'redirect_url' => preg_match('~^https?://~i', $redirect) ? $redirect : '',
				'double_optin' => isset($_POST['double_optin']) && in_array((int) $_POST['double_optin'], array(-1, 0, 1)) ? (int) $_POST['double_optin'] : -1,
				'enabled' => !empty($_POST['enabled']) ? 1 : 0,
			);

			if ($id > 0)
			{
				$set = array();
				foreach ($values as $k => $v)
					$set[] = $k . ' = {' . (is_int($v) ? 'int' : 'string') . ':' . $k . '}';
				$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_forms SET ' . implode(', ', $set) . ' WHERE id_form = {int:id}', $values + array('id' => $id));
			}
			else
			{
				$values['signups'] = 0;
				$values['created'] = time();
				$cols = array();
				foreach ($values as $k => $v)
					$cols[$k] = is_int($v) ? 'int' : 'string';
				$id = (int) $smcFunc['db_insert']('insert', '{db_prefix}nl_forms', $cols, array_values($values), array('id_form'), 1);
			}

			self::flash(empty($values['lists']) ? 'nl_flash_form_nolists' : 'nl_flash_saved', array(), empty($values['lists']) ? 'error' : 'info');
			self::go('sa=form;id=' . $id);
		}

		$context['nl_form'] = $form;
		$context['nl_lists'] = Newsletter::lists();
		$context['sub_template'] = 'nl_admin_form';
	}

	/* ------------------------------------------------------------------
	 * Templates
	 * ---------------------------------------------------------------- */

	public static function templates()
	{
		global $context, $smcFunc;

		$context['nl_builtin'] = NewsletterSender::builtinTemplates();
		$context['nl_custom'] = array();
		$request = $smcFunc['db_query']('', 'SELECT id_template, name, created FROM {db_prefix}nl_templates ORDER BY name', array());
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['nl_custom'][] = $row;
		$smcFunc['db_free_result']($request);

		$context['sub_template'] = 'nl_admin_templates';
	}

	public static function template()
	{
		global $context, $smcFunc, $txt, $user_info;

		$key = isset($_REQUEST['key']) ? (string) $_REQUEST['key'] : '';
		$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;

		// Preview any template with sample content.
		if (isset($_GET['preview']))
		{
			$c = self::blankCampaign();
			$c['subject'] = $txt['nl_sample_subject'];
			$c['preheader'] = $txt['nl_sample_preheader'];
			$c['body_html'] = $txt['nl_sample_body'];
			$c['template'] = $id > 0 ? 'custom:' . $id : (isset(NewsletterSender::builtinTemplates()[$key]) ? $key : 'classic');
			$c['track_opens'] = $c['track_clicks'] = 0;
			while (ob_get_level() > 0)
				@ob_end_clean();
			header('Content-Type: text/html; charset=UTF-8');
			header('Content-Security-Policy: ' . NewsletterPublic::CSP);
			echo NewsletterSender::personalise(NewsletterSender::render($c, false), array('id_subscriber' => 0, 'email' => $user_info['email'], 'name' => $user_info['name']), $c);
			exit;
		}

		if (!allowedTo('admin_forum'))
			isAllowedTo('admin_forum');

		$tpl = array('id_template' => 0, 'name' => '', 'html' => NewsletterSender::templateHtml(isset(NewsletterSender::builtinTemplates()[$key]) ? $key : 'classic'));
		if ($id > 0)
		{
			$request = $smcFunc['db_query']('', 'SELECT id_template, name, html FROM {db_prefix}nl_templates WHERE id_template = {int:id}', array('id' => $id));
			$tpl = $smcFunc['db_fetch_assoc']($request) ?: null;
			$smcFunc['db_free_result']($request);
			if (!$tpl)
				fatal_lang_error('nl_err_not_found', false);
		}

		if (isset($_REQUEST['delete']) && $id > 0)
		{
			checkSession('get');
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_templates WHERE id_template = {int:id}', array('id' => $id));
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET template = {string:c} WHERE template = {string:t}', array('c' => 'classic', 't' => 'custom:' . $id));
			self::flash('nl_flash_deleted');
			self::go('sa=templates');
		}

		if (isset($_POST['save_template']))
		{
			checkSession();
			$html = isset($_POST['html']) ? (string) $_POST['html'] : '';
			$name = self::str('name', 100) ?: $txt['nl_untitled'];
			if (strpos($html, '{content}') === false)
			{
				self::flash('nl_flash_tpl_nocontent', array(), 'error');
				$context['nl_tpl'] = array('id_template' => $id, 'name' => $name, 'html' => $html);
				$context['sub_template'] = 'nl_admin_template';
				$context['nl_flash'] = $_SESSION['nl_flash'];
				unset($_SESSION['nl_flash']);
				return;
			}
			if ($id > 0)
				$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_templates SET name = {string:n}, html = {string:h} WHERE id_template = {int:id}', array('n' => $name, 'h' => $html, 'id' => $id));
			else
				$id = (int) $smcFunc['db_insert']('insert', '{db_prefix}nl_templates', array('name' => 'string-100', 'html' => 'string', 'created' => 'int'), array($name, $html, time()), array('id_template'), 1);
			self::flash('nl_flash_saved');
			self::go('sa=template;id=' . $id);
		}

		$context['nl_tpl'] = $tpl;
		$context['sub_template'] = 'nl_admin_template';
	}

	/* ------------------------------------------------------------------
	 * Suppression list
	 * ---------------------------------------------------------------- */

	public static function suppression()
	{
		global $context, $smcFunc;

		if (isset($_POST['add_suppress']))
		{
			checkSession();
			$reason = isset($_POST['reason']) && in_array($_POST['reason'], array('manual', 'bounce', 'complaint')) ? $_POST['reason'] : 'manual';
			$n = 0;
			foreach (preg_split('~[\s,;]+~', isset($_POST['emails']) ? (string) $_POST['emails'] : '') as $e)
				if (($e = Newsletter::normEmail($e)) !== false)
				{
					if ($reason === 'bounce')
						Newsletter::bounce($e, 'hard');
					else
						Newsletter::suppress($e, $reason);
					$n++;
				}
			self::flash('nl_flash_suppressed', array(comma_format($n)));
			self::go('sa=suppression');
		}

		if (isset($_GET['remove']))
		{
			checkSession('get');
			Newsletter::unsuppress(preg_replace('~[^0-9a-f]~', '', $_GET['remove']));
			self::flash('nl_flash_unsuppressed');
			self::go('sa=suppression');
		}

		$q = isset($_REQUEST['q']) ? trim((string) $_REQUEST['q']) : '';
		$params = $q !== '' ? array('q' => '%' . strtr(strtolower($q), array('%' => '\\%', '_' => '\\_')) . '%') : array();
		$where = $q !== '' ? 'WHERE email LIKE {string:q}' : '';

		$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}nl_suppress ' . $where, $params);
		list ($total) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
		$context['page_index'] = constructPageIndex(self::$base . ';sa=suppression' . ($q !== '' ? ';q=' . urlencode($q) : ''), $start, (int) $total, 50);

		$request = $smcFunc['db_query']('', 'SELECT email_hash, email, reason, added FROM {db_prefix}nl_suppress ' . $where . ' ORDER BY added DESC LIMIT {int:start}, 50', $params + array('start' => $start));
		$context['nl_suppress'] = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['nl_suppress'][] = $row;
		$smcFunc['db_free_result']($request);

		$context['nl_q'] = $q;
		$context['nl_total'] = (int) $total;
		$context['nl_webhook'] = Newsletter::setting('nl_bounce_key', '') !== '' ? Newsletter::endpoint('sa=bounce&key=' . Newsletter::setting('nl_bounce_key', '')) : '';
		$context['sub_template'] = 'nl_admin_suppression';
	}

	/* ------------------------------------------------------------------
	 * Settings and integrations
	 * ---------------------------------------------------------------- */

	public static function settingsVars()
	{
		global $txt, $smcFunc;

		loadLanguage('Newsletter');

		$forms = array(0 => $txt['nl_none']);
		$request = $smcFunc['db_query']('', 'SELECT id_form, name FROM {db_prefix}nl_forms ORDER BY name', array('db_error_skip' => true));
		if ($request !== false)
		{
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$forms[(int) $row['id_form']] = $row['name'];
			$smcFunc['db_free_result']($request);
		}

		return array(
			array('check', 'nl_enabled'),
			array('title', 'nl_set_sender'),
			array('text', 'nl_from_name', 40),
			array('text', 'nl_reply_to', 40),
			array('large_text', 'nl_postal_address', 3),
			array('text', 'nl_logo_url', 60),
			array('color', 'nl_accent'),
			array('select', 'nl_default_template', NewsletterSender::builtinTemplates()),
			array('text', 'nl_name_fallback', 20),
			array('title', 'nl_set_delivery'),
			array('int', 'nl_batch_size', 'min' => 1, 'max' => 2000, 'postinput' => $txt['nl_per_run']),
			array('int', 'nl_hourly_cap', 'min' => 0, 'postinput' => $txt['nl_zero_unlimited']),
			array('int', 'nl_daily_cap', 'min' => 0, 'postinput' => $txt['nl_zero_unlimited']),
			array('check', 'nl_use_queue'),
			array('check', 'nl_notify_finished'),
			array('title', 'nl_set_subs'),
			array('check', 'nl_double_optin'),
			array('int', 'nl_signup_rate', 'min' => 0, 'postinput' => $txt['nl_per_hour_ip']),
			array('check', 'nl_allow_embed'),
			array('check', 'nl_allow_tokenless'),
			array('int', 'nl_soft_bounce_limit', 'min' => 1, 'max' => 20),
			array('int', 'nl_unengaged_after', 'min' => 1, 'max' => 200),
			array('check', 'nl_announce_missing_default'),
			array('check', 'nl_unsub_survey'),
			array('title', 'nl_set_privacy'),
			array('check', 'nl_track_opens'),
			array('check', 'nl_track_clicks'),
			array('select', 'nl_store_ip', array(0 => $txt['nl_ip_none'], 1 => $txt['nl_ip_anon'], 2 => $txt['nl_ip_full'])),
			array('int', 'nl_ignore_open_secs', 'min' => 0, 'max' => 600, 'postinput' => $txt['nl_seconds']),
			array('int', 'nl_retention_days', 'min' => 0, 'postinput' => $txt['nl_zero_forever']),
			array('title', 'nl_set_display'),
			array('check', 'nl_archive_enabled'),
			array('check', 'nl_archive_guests'),
			array('check', 'nl_menu_button'),
			array('select', 'nl_archive_form', $forms),
			array('check', 'nl_profile_area'),
			array('check', 'nl_boardindex_box'),
			array('select', 'nl_boardindex_form', $forms),
			array('select', 'nl_boardindex_who', array('guests' => $txt['nl_who_guests'], 'unsubscribed' => $txt['nl_who_unsubscribed'])),
		);
	}

	public static function settings()
	{
		global $context, $txt, $sourcedir, $scripturl;

		require_once($sourcedir . '/ManageServer.php');
		$config_vars = self::settingsVars();

		if (isset($_GET['newkey']))
		{
			checkSession('get');
			updateSettings(array('nl_bounce_key' => bin2hex(random_bytes(20))));
			self::flash('nl_flash_newkey');
			self::go('sa=settings');
		}

		if (isset($_GET['save']))
		{
			checkSession();
			if (isset($_POST['nl_accent']) && !preg_match('~^#[0-9a-fA-F]{6}$~', $_POST['nl_accent']))
				$_POST['nl_accent'] = '#2f6f9f';
			if (isset($_POST['nl_reply_to']) && $_POST['nl_reply_to'] !== '' && Newsletter::normEmail($_POST['nl_reply_to']) === false)
				$_POST['nl_reply_to'] = '';
			if (isset($_POST['nl_logo_url']) && $_POST['nl_logo_url'] !== '' && !preg_match('~^https?://~i', $_POST['nl_logo_url']))
				$_POST['nl_logo_url'] = '';
			saveDBSettings($config_vars);
			self::flash('nl_flash_saved');
			self::go('sa=settings');
		}

		if (Newsletter::setting('nl_bounce_key', '') === '')
			updateSettings(array('nl_bounce_key' => bin2hex(random_bytes(20))));

		$context['post_url'] = self::$base . ';sa=settings;save';
		$context['settings_title'] = $txt['nl_tab_settings'];
		$context['settings_message'] = sprintf($txt['nl_settings_help'], Newsletter::esc(Newsletter::endpoint('sa=bounce&key=' . Newsletter::setting('nl_bounce_key', ''))), self::$base . ';sa=settings;newkey;' . $context['session_var'] . '=' . $context['session_id']);
		prepareDBSettingContext($config_vars);
		$context['sub_template'] = 'show_settings';
	}

	public static function integrations()
	{
		global $context;

		if (isset($_POST['save_integrations']))
		{
			checkSession();
			$save = array();
			foreach (array_keys(NewsletterIntegrations::$map) as $k)
				$save['nl_int_' . $k] = !empty($_POST['int'][$k]) ? 1 : 0;
			updateSettings($save);
			self::flash('nl_flash_saved');
			self::go('sa=integrations');
		}

		$context['nl_integrations'] = NewsletterIntegrations::statusList();
		$context['sub_template'] = 'nl_admin_integrations';
	}
}
