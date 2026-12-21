<?php
/**
 * AI Assistant - admin panel
 *
 * @package AIAssistant
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.0
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/AIAssistant.php');

class AIAssistantAdmin
{
	public static function main()
	{
		global $context, $txt, $sourcedir;

		isAllowedTo('admin_forum');
		loadLanguage('AIAssistant');
		loadTemplate('AIAssistant');
		loadCSSFile('aiassistant.css', array('minimize' => true), 'smf_aiassist');
		require_once($sourcedir . '/ManageServer.php');

		$subActions = array(
			'providers' => 'providers',
			'tasks' => 'tasks',
			'limits' => 'limits',
			'moderation' => 'moderation',
			'log' => 'log',
			'ecosystem' => 'ecosystem',
			'privacy' => 'privacy',
		);

		$sa = isset($_REQUEST['sa'], $subActions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'providers';
		$context['sub_action'] = $sa;
		$context['page_title'] = $txt['aiassist_admin_title'];

		$context[$context['admin_menu_name']]['tab_data'] = array(
			'title' => $txt['aiassist_admin_title'],
			'description' => $txt['aiassist_admin_desc'],
			'tabs' => array(
				'providers' => array('description' => $txt['aiassist_providers_desc']),
				'tasks' => array('description' => $txt['aiassist_tasks_desc']),
				'limits' => array('description' => $txt['aiassist_limits_desc']),
				'moderation' => array('description' => $txt['aiassist_moderation_desc']),
				'log' => array('description' => $txt['aiassist_log_desc']),
				'ecosystem' => array('description' => $txt['aiassist_ecosystem_desc']),
				'privacy' => array('description' => $txt['aiassist_privacy_desc']),
			),
		);
		// Point the privacy settings at the full guide.
		$context[$context['admin_menu_name']]['tab_data']['tabs']['limits']['description'] .= ' ' . sprintf($txt['aiassist_limits_privacy_guide'], $GLOBALS['scripturl'] . '?action=admin;area=aiassistant;sa=privacy');

		call_user_func(array(__CLASS__, $subActions[$sa]));
	}

	/* Optional ecosystem adapters appear only when another mod registers a capability. */
	public static function ecosystem()
	{
		global $context;
		$context['aiassist_ecosystem_capabilities'] = AIAssistantEcosystem::capabilities();
		$context['sub_template'] = 'aiassist_ecosystem';
	}

	/* Privacy and transparency guide, read from the PRIVACY.md installed with the mod. */
	public static function privacy()
	{
		global $context, $txt, $sourcedir, $modSettings, $smcFunc;

		$file = $sourcedir . '/AIAssistant-PRIVACY.md';
		$context['aiassist_privacy_html'] = is_readable($file) ? self::markdown((string) file_get_contents($file)) : '';

		// The values an admin needs for the notice in the guide, as this forum is set up now.
		$policy = AIAssistant::privacyPolicyUrl();
		$days = (int) AIAssistant::setting('aiassist_log_days', 90);
		$excluded = AIAssistant::excludedBoards();
		$context['aiassist_privacy_facts'] = array(
			$txt['aiassist_fact_services'] => ($list = AIAssistant::availableProviders()) ? $smcFunc['htmlspecialchars'](implode(', ', $list)) : $txt['aiassist_fact_none'],
			$txt['aiassist_fact_autoscreen'] => AIAssistant::setting('aiassist_autoscreen', 0) ? $txt['aiassist_fact_on'] : $txt['aiassist_fact_off'],
			$txt['aiassist_fact_pm'] => AIAssistant::setting('aiassist_enable_pm', 0) ? $txt['aiassist_fact_on'] : $txt['aiassist_fact_off'],
			$txt['aiassist_fact_log'] => $days > 0 ? sprintf($txt['aiassist_fact_days'], $days) : $txt['aiassist_fact_forever'],
			$txt['aiassist_fact_excluded'] => count(array_filter($excluded)),
			$txt['aiassist_fact_note'] => AIAssistant::setting('aiassist_show_privacy', 1) ? ($policy !== '' ? sprintf($txt['aiassist_fact_note_link'], $policy) : sprintf($txt['aiassist_fact_note_nolink'], $GLOBALS['scripturl'] . '?action=admin;area=regcenter;sa=policy')) : $txt['aiassist_fact_off'],
		);
		$context['sub_template'] = 'aiassist_privacy';
	}

	/** Small Markdown renderer for the shipped guide: headings, paragraphs, lists, task lists, tables, quotes, bold, code and links. */
	public static function markdown($md)
	{
		$inline = function ($s) {
			$s = htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
			$s = preg_replace('~`([^`]+)`~', '<code>$1</code>', $s);
			$s = preg_replace('~\*\*(.+?)\*\*~', '<strong>$1</strong>', $s);
			$s = preg_replace('~\[([^\]]+)\]\((https?://[^\s)]+)\)~', '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>', $s);
			return preg_replace('~(?<!["=>])\b(https?://[^\s<]+[^\s<.,;:)])~', '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>', $s);
		};
		$lines = preg_split('~\R~', str_replace("\r", '', $md));
		$out = ''; $para = array(); $list = ''; $listTag = 'ul'; $quote = array(); $table = array(); $seenTitle = false;
		$closePara = function () use (&$out, &$para, $inline) {
			// Lines of one paragraph keep their breaks (the guide's "Applies to / Author" lines).
			if ($para) { $out .= '<p>' . implode('<br>', array_map($inline, $para)) . '</p>'; $para = array(); }
		};
		$flush = function () use (&$out, &$para, &$list, &$listTag, &$quote, &$table, $inline, $closePara) {
			$closePara();
			if ($list !== '') { $out .= $list . '</' . $listTag . '>'; $list = ''; }
			if ($quote) { $out .= '<blockquote class="aiassist_quote">' . self::markdown(implode("\n", $quote)) . '</blockquote>'; $quote = array(); }
			if ($table)
			{
				$html = '<table class="table_grid aiassist_privacy_table">';
				foreach ($table as $i => $row)
				{
					if ($i === 1) continue;
					$cells = array_map('trim', explode('|', trim($row, " |")));
					$tag = $i === 0 ? 'th' : 'td';
					$html .= '<tr class="' . ($i === 0 ? 'title_bar' : 'windowbg') . '">';
					foreach ($cells as $c) $html .= '<' . $tag . '>' . $inline($c) . '</' . $tag . '>';
					$html .= '</tr>';
				}
				$out .= $html . '</table>'; $table = array();
			}
		};
		foreach ($lines as $line)
		{
			if (preg_match('~^\s*>\s?(.*)$~', $line, $m)) { if (!$quote) $flush(); $quote[] = $m[1]; continue; }
			if ($quote) $flush();
			if (preg_match('~^\s*\|~', $line)) { if (!$table) $flush(); $table[] = $line; continue; }
			if ($table) $flush();
			if (trim($line) === '') { $flush(); continue; }
			if (preg_match('~^(#{1,4})\s+(.*)$~', $line, $m))
			{
				$flush();
				// The page heading already names the guide, so its own title is not repeated.
				if (strlen($m[1]) === 1 && !$seenTitle) { $seenTitle = true; continue; }
				$n = min(6, strlen($m[1]) + 1);
				$out .= '<h' . $n . '>' . $inline($m[2]) . '</h' . $n . '>';
				continue;
			}
			if (preg_match('~^\s*(?:([-*])|\d+[.)])\s+(?:\[( |x)\]\s+)?(.*)$~i', $line, $m))
			{
				$tag = $m[1] !== '' ? 'ul' : 'ol';
				$closePara();
				if ($list !== '' && $tag !== $listTag) { $out .= $list . '</' . $listTag . '>'; $list = ''; }
				if ($list === '') { $listTag = $tag; $list = '<' . $tag . ' class="aiassist_privacy_list">'; }
				$box = $m[2] === '' ? '' : '<input type="checkbox" disabled' . (strtolower($m[2]) === 'x' ? ' checked' : '') . '> ';
				$list .= '<li>' . $box . $inline($m[3]) . '</li>';
				continue;
			}
			if ($list !== '') { $out .= $list . '</' . $listTag . '>'; $list = ''; }
			$para[] = trim($line);
		}
		$flush();
		return $out;
	}

	/* ---------------------------------------------------------------- */

	public static function providers()
	{
		global $context, $txt, $scripturl, $modSettings, $smcFunc;

		$defs = AIAssistantProvider::definitions();

		if (isset($_GET['save']))
		{
			checkSession();

			$save = array(
				'aiassist_enabled' => !empty($_POST['aiassist_enabled']) ? 1 : 0,
				'aiassist_user_choice' => !empty($_POST['aiassist_user_choice']) ? 1 : 0,
				'aiassist_default_provider' => isset($_POST['aiassist_default_provider'], $defs[$_POST['aiassist_default_provider']]) ? $_POST['aiassist_default_provider'] : 'openai',
			);

			foreach ($defs as $id => $d)
			{
				$save['aiassist_' . $id . '_enabled'] = !empty($_POST['aiassist_' . $id . '_enabled']) ? 1 : 0;

				$model = isset($_POST['aiassist_' . $id . '_model']) && is_string($_POST['aiassist_' . $id . '_model']) ? trim($_POST['aiassist_' . $id . '_model']) : '';
				$save['aiassist_' . $id . '_model'] = preg_match('#^[A-Za-z0-9._:/@~+-]{1,100}$#', $model) ? $model : $d['model'];

				if (!empty($_POST['aiassist_' . $id . '_key_clear']))
					$save['aiassist_' . $id . '_key'] = '';
				elseif (isset($_POST['aiassist_' . $id . '_key']) && is_string($_POST['aiassist_' . $id . '_key']) && trim($_POST['aiassist_' . $id . '_key']) !== '')
				{
					try
					{
						$save['aiassist_' . $id . '_key'] = AIAssistant::encryptKey(preg_replace('~\s+~', '', $_POST['aiassist_' . $id . '_key']));
					}
					catch (Throwable $e)
					{
						fatal_lang_error('aiassist_err_encrypt', false);
					}
				}
			}

			$base = isset($_POST['aiassist_custom_base']) && is_string($_POST['aiassist_custom_base']) ? trim($_POST['aiassist_custom_base']) : '';
			$save['aiassist_custom_base'] = filter_var($base, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $base) ? rtrim($base, '/') : $defs['custom']['base'];
			$save['aiassist_custom_label'] = isset($_POST['aiassist_custom_label']) && is_string($_POST['aiassist_custom_label']) ? AIAssistant::cut(trim(strip_tags($_POST['aiassist_custom_label'])), 60) : '';

			updateSettings($save);
			redirectexit('action=admin;area=aiassistant;sa=providers;saved');
		}

		$context['aiassist_providers'] = array();
		foreach ($defs as $id => $d)
		{
			$cfg = AIAssistant::providerConfig($id);
			$context['aiassist_providers'][$id] = array(
				'id' => $id,
				'label' => $cfg['label'],
				'enabled' => !empty($modSettings['aiassist_' . $id . '_enabled']),
				'model' => $smcFunc['htmlspecialchars']($cfg['model']),
				'default_model' => $d['model'],
				'has_key' => $cfg['key'] !== '',
				'key_hint' => $cfg['key'] !== '' ? str_repeat('&bull;', 8) . $smcFunc['htmlspecialchars']($smcFunc['substr']($cfg['key'], -4)) : '',
				'key_required' => $d['key_required'],
				'key_url' => $d['key_url'],
				'custom_base' => !empty($d['custom_base']),
				'base' => $smcFunc['htmlspecialchars']($cfg['base']),
				'custom_label' => $smcFunc['htmlspecialchars'](AIAssistant::setting('aiassist_custom_label', '')),
				'available' => !empty($modSettings['aiassist_' . $id . '_enabled']) && (!$d['key_required'] || $cfg['key'] !== ''),
			);
		}

		$context['aiassist_enabled'] = !empty($modSettings['aiassist_enabled']);
		$context['aiassist_user_choice'] = !empty($modSettings['aiassist_user_choice']);
		$context['aiassist_default_provider'] = AIAssistant::setting('aiassist_default_provider', 'openai');
		$context['aiassist_curl'] = function_exists('curl_init');
		$context['aiassist_saved'] = isset($_GET['saved']);
		$context['post_url'] = $scripturl . '?action=admin;area=aiassistant;sa=providers;save';
		$context['aiassist_ajax_url'] = $scripturl . '?action=aiassistant';
		$context['sub_template'] = 'aiassist_providers';
	}

	/* ---------------------------------------------------------------- */

	public static function tasks($return_config = false)
	{
		global $context, $txt, $scripturl, $modSettings;

		$providerOptions = array('' => $txt['aiassist_provider_default']);
		foreach (AIAssistantProvider::definitions() as $id => $d)
			$providerOptions[$id] = $d['label'];

		$defaults = AIAssistant::defaultPrompts();

		$config_vars = array(
			array('title', 'aiassist_tasks_title'),
			array('large_text', 'aiassist_prompt_system', 5, 'subtext' => $txt['aiassist_prompt_system_sub']),
		);

		foreach (AIAssistant::$allTasks as $task)
		{
			// Fallback labels in case text_label is ignored.
			$txt['aiassist_section_' . $task] = $txt['aiassist_task_' . $task];
			$txt['aiassist_provider_' . $task] = $txt['aiassist_task_provider'];
			$txt['aiassist_prompt_' . $task] = $txt['aiassist_task_prompt'];

			$config_vars[] = array('title', 'aiassist_section_' . $task, 'text_label' => $txt['aiassist_task_' . $task]);
			$config_vars[] = array('check', 'aiassist_task_' . $task, 'text_label' => $txt['aiassist_enable_task']);
			$config_vars[] = array('select', 'aiassist_provider_' . $task, $providerOptions, 'text_label' => $txt['aiassist_task_provider']);
			$config_vars[] = array('large_text', 'aiassist_prompt_' . $task, $task === 'review' ? 10 : 3, 'text_label' => $txt['aiassist_task_prompt'], 'subtext' => isset($txt['aiassist_vars_' . $task]) ? $txt['aiassist_vars_' . $task] : $txt['aiassist_prompt_reset']);
		}

		if ($return_config)
			return $config_vars;

		if (isset($_GET['save']))
		{
			checkSession();

			// A blank prompt means "use the default" - store it blank so future default improvements apply.
			foreach ($defaults as $key => $default)
				if (isset($_POST['aiassist_prompt_' . $key]) && is_string($_POST['aiassist_prompt_' . $key]) && trim(str_replace("\r", '', $_POST['aiassist_prompt_' . $key])) === trim($default))
					$_POST['aiassist_prompt_' . $key] = '';

			saveDBSettings($config_vars);
			redirectexit('action=admin;area=aiassistant;sa=tasks');
		}

		// Show the default text in empty prompt boxes so admins can see and tweak it.
		foreach ($defaults as $key => $default)
			if (empty($modSettings['aiassist_prompt_' . $key]))
				$modSettings['aiassist_prompt_' . $key] = $default;
		foreach (AIAssistant::$allTasks as $task)
			if (!isset($modSettings['aiassist_task_' . $task]))
				$modSettings['aiassist_task_' . $task] = 1;

		$context['post_url'] = $scripturl . '?action=admin;area=aiassistant;sa=tasks;save';
		$context['settings_title'] = $txt['aiassist_tab_tasks'];
		$context['sub_template'] = 'show_settings';
		prepareDBSettingContext($config_vars);
	}

	/* ---------------------------------------------------------------- */

	public static function limits($return_config = false)
	{
		global $context, $txt, $scripturl;

		$config_vars = array(
			array('title', 'aiassist_limits_title'),
			array('int', 'aiassist_hourly_limit', 'subtext' => $txt['aiassist_zero_unlimited']),
			array('int', 'aiassist_daily_limit', 'subtext' => $txt['aiassist_zero_unlimited']),
			array('check', 'aiassist_admin_exempt'),
			'',
			array('int', 'aiassist_max_input', 'postinput' => $txt['aiassist_characters']),
			array('int', 'aiassist_max_tokens', 'subtext' => $txt['aiassist_max_tokens_sub']),
			array('float', 'aiassist_temperature', 'step' => 0.1, 'min' => 0, 'max' => 2, 'subtext' => $txt['aiassist_temperature_sub']),
			array('int', 'aiassist_timeout', 'postinput' => $txt['aiassist_seconds']),
			'',
			array('int', 'aiassist_context_posts'),
			array('int', 'aiassist_summary_posts'),
			array('int', 'aiassist_context_chars', 'postinput' => $txt['aiassist_characters']),
			array('int', 'aiassist_summary_min_posts'),
			array('text', 'aiassist_summary_language'),
			array('text', 'aiassist_translate_languages', 60, 'subtext' => $txt['aiassist_translate_languages_sub']),
			array('title', 'aiassist_privacy_title'),
			array('boards', 'aiassist_excluded_boards'),
			array('check', 'aiassist_enable_pm', 'subtext' => $txt['aiassist_enable_pm_sub']),
			array('check', 'aiassist_show_privacy', 'subtext' => $txt['aiassist_show_privacy_sub']),
			array('int', 'aiassist_log_days', 'subtext' => $txt['aiassist_zero_forever']),
		);

		if ($return_config)
			return $config_vars;

		if (isset($_GET['save']))
		{
			checkSession();
			saveDBSettings($config_vars);
			redirectexit('action=admin;area=aiassistant;sa=limits');
		}

		$context['post_url'] = $scripturl . '?action=admin;area=aiassistant;sa=limits;save';
		$context['settings_title'] = $txt['aiassist_tab_limits'];
		$context['sub_template'] = 'show_settings';
		prepareDBSettingContext($config_vars);
	}

	/* ---------------------------------------------------------------- */

	public static function moderation($return_config = false)
	{
		global $context, $txt, $scripturl, $modSettings;

		$providerOptions = array('' => $txt['aiassist_provider_default']);
		foreach (AIAssistantProvider::definitions() as $id => $d)
			$providerOptions[$id] = $d['label'];

		$config_vars = array(
			array('title', 'aiassist_rules_title'),
			array('large_text', 'aiassist_rules', 8, 'subtext' => $txt['aiassist_rules_sub']),
			array('title', 'aiassist_autoscreen_title'),
			array('check', 'aiassist_autoscreen', 'subtext' => empty($modSettings['postmod_active']) ? '<span class="error">' . $txt['aiassist_postmod_off'] . '</span>' : $txt['aiassist_autoscreen_sub']),
			array('int', 'aiassist_autoscreen_limit', 'min' => 0, 'max' => 10000, 'subtext' => $txt['aiassist_autoscreen_limit_sub']),
			array('int', 'aiassist_autoscreen_timeout', 'min' => 5, 'max' => 10, 'postinput' => $txt['aiassist_seconds']),
			array('int', 'aiassist_autoscreen_posts', 'subtext' => $txt['aiassist_autoscreen_posts_sub']),
			array('select', 'aiassist_autoscreen_level', array('violation' => $txt['aiassist_level_violation'], 'review' => $txt['aiassist_level_review'])),
			array('int', 'aiassist_autoscreen_confidence', 'min' => 0, 'max' => 100, 'postinput' => '%'),
			array('select', 'aiassist_autoscreen_provider', $providerOptions),
		);

		if ($return_config)
			return $config_vars;

		if (isset($_GET['save']))
		{
			checkSession();
			saveDBSettings($config_vars);
			redirectexit('action=admin;area=aiassistant;sa=moderation');
		}

		if (empty($modSettings['aiassist_rules']))
			$modSettings['aiassist_rules'] = $txt['aiassist_default_rules'];

		$context['post_url'] = $scripturl . '?action=admin;area=aiassistant;sa=moderation;save';
		$context['settings_title'] = $txt['aiassist_tab_moderation'];
		$context['sub_template'] = 'show_settings';
		prepareDBSettingContext($config_vars);
	}

	/* ---------------------------------------------------------------- */

	public static function log()
	{
		global $context, $txt, $scripturl, $sourcedir, $smcFunc;

		if (isset($_POST['aiassist_clear_log']))
		{
			checkSession();
			$smcFunc['db_query']('truncate_table', '
				TRUNCATE {db_prefix}ai_assistant_log',
				array()
			);
			redirectexit('action=admin;area=aiassistant;sa=log');
		}

		if (isset($_POST['aiassist_clear_summaries']))
		{
			checkSession();
			$smcFunc['db_query']('truncate_table', '
				TRUNCATE {db_prefix}ai_assistant_summaries',
				array()
			);
			redirectexit('action=admin;area=aiassistant;sa=log');
		}

		// 30-day usage per provider for the stats block.
		$request = $smcFunc['db_query']('', '
			SELECT provider, COUNT(*) AS requests, SUM(tokens_in) AS tin, SUM(tokens_out) AS tout,
				SUM(CASE WHEN status = {string:error} THEN 1 ELSE 0 END) AS errors,
				SUM(CASE WHEN status = {string:held} THEN 1 ELSE 0 END) AS held
			FROM {db_prefix}ai_assistant_log
			WHERE log_time > {int:since}
			GROUP BY provider
			ORDER BY requests DESC',
			array('since' => time() - 30 * 86400, 'error' => 'error', 'held' => 'held')
		);
		$context['aiassist_stats'] = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$cfg = AIAssistant::providerConfig($row['provider']);
			$context['aiassist_stats'][] = array(
				'provider' => $smcFunc['htmlspecialchars']($cfg === null ? $row['provider'] : $cfg['label']),
				'requests' => comma_format((int) $row['requests']),
				'tokens_in' => comma_format((int) $row['tin']),
				'tokens_out' => comma_format((int) $row['tout']),
				'errors' => comma_format((int) $row['errors']),
				'held' => comma_format((int) $row['held']),
			);
		}
		$smcFunc['db_free_result']($request);

		$filter = isset($_GET['status']) && in_array($_GET['status'], array('error', 'held', 'passed', 'ok', 'pending'), true) ? $_GET['status'] : '';

		require_once($sourcedir . '/Subs-List.php');

		$listOptions = array(
			'id' => 'aiassist_log',
			'title' => $txt['aiassist_log_title'],
			'items_per_page' => 30,
			'base_href' => $scripturl . '?action=admin;area=aiassistant;sa=log' . ($filter !== '' ? ';status=' . $filter : ''),
			'default_sort_col' => 'time',
			'no_items_label' => $txt['aiassist_log_empty'],
			'get_items' => array(
				'function' => array(__CLASS__, 'logItems'),
				'params' => array($filter),
			),
			'get_count' => array(
				'function' => array(__CLASS__, 'logCount'),
				'params' => array($filter),
			),
			'columns' => array(
				'time' => array(
					'header' => array('value' => $txt['aiassist_col_time']),
					'data' => array('function' => function ($row) { return timeformat($row['log_time']); }),
					'sort' => array('default' => 'l.id_log DESC', 'reverse' => 'l.id_log'),
				),
				'member' => array(
					'header' => array('value' => $txt['aiassist_col_member']),
					'data' => array('function' => function ($row) use ($scripturl, $txt) {
						return empty($row['id_member']) ? $txt['guest_title'] : (empty($row['real_name']) ? '#' . $row['id_member'] : '<a href="' . $scripturl . '?action=profile;u=' . $row['id_member'] . '">' . $row['real_name'] . '</a>');
					}),
					'sort' => array('default' => 'mem.real_name', 'reverse' => 'mem.real_name DESC'),
				),
				'task' => array(
					'header' => array('value' => $txt['aiassist_col_task']),
					'data' => array('function' => function ($row) use ($txt) {
						return isset($txt['aiassist_task_' . $row['task']]) ? $txt['aiassist_task_' . $row['task']] : $row['task'];
					}),
					'sort' => array('default' => 'l.task', 'reverse' => 'l.task DESC'),
				),
				'provider' => array(
					'header' => array('value' => $txt['aiassist_col_provider']),
					'data' => array('function' => function ($row) use ($smcFunc) {
						return $smcFunc['htmlspecialchars']($row['provider']) . '<br><span class="smalltext">' . $smcFunc['htmlspecialchars']($row['model']) . '</span>';
					}),
					'sort' => array('default' => 'l.provider', 'reverse' => 'l.provider DESC'),
				),
				'tokens' => array(
					'header' => array('value' => $txt['aiassist_col_tokens']),
					'data' => array('function' => function ($row) { return comma_format($row['tokens_in']) . ' / ' . comma_format($row['tokens_out']); }),
				),
				'status' => array(
					'header' => array('value' => $txt['aiassist_col_status']),
					'data' => array('function' => function ($row) use ($txt, $scripturl, $smcFunc) {
						$out = '<span class="aiassist_logstatus aiassist_logstatus_' . preg_replace('~[^a-z]~', '', $row['status']) . '">' . (isset($txt['aiassist_status_' . $row['status']]) ? $txt['aiassist_status_' . $row['status']] : $smcFunc['htmlspecialchars']($row['status'])) . '</span>';
						if (!empty($row['id_msg']))
							$out .= ' <a href="' . $scripturl . '?msg=' . $row['id_msg'] . '">#' . $row['id_msg'] . '</a>';
						elseif (!empty($row['id_topic']))
							$out .= ' <a href="' . $scripturl . '?topic=' . $row['id_topic'] . '.0">' . $txt['topic'] . '</a>';
						if ($row['note'] !== '')
							$out .= '<br><span class="smalltext">' . preg_replace('~&amp;(#(?:\d{1,7}|x[0-9a-fA-F]{1,6});)~', '&$1', $smcFunc['htmlspecialchars']($row['note'])) . '</span>';
						return $out;
					}),
					'sort' => array('default' => 'l.status', 'reverse' => 'l.status DESC'),
				),
			),
			'form' => array(
				'href' => $scripturl . '?action=admin;area=aiassistant;sa=log',
				'include_sort' => true,
				'include_start' => true,
				'hidden_fields' => array(
					$context['session_var'] => $context['session_id'],
				),
			),
			'additional_rows' => array(
				array(
					'position' => 'top_of_list',
					'value' => self::logFilterLinks($filter),
				),
				array(
					'position' => 'below_table_data',
					'value' => '<input type="submit" name="aiassist_clear_summaries" value="' . $txt['aiassist_clear_summaries'] . '" class="button you_sure" data-confirm="' . $txt['aiassist_confirm'] . '"> <input type="submit" name="aiassist_clear_log" value="' . $txt['aiassist_clear_log'] . '" class="button you_sure" data-confirm="' . $txt['aiassist_confirm'] . '">',
				),
			),
		);

		createList($listOptions);

		$context['sub_template'] = 'aiassist_log';
		$context['default_list'] = 'aiassist_log';
	}

	protected static function logFilterLinks($current)
	{
		global $scripturl, $txt;

		$links = array();
		foreach (array('' => $txt['aiassist_filter_all'], 'ok' => $txt['aiassist_status_ok'], 'error' => $txt['aiassist_status_error'], 'held' => $txt['aiassist_status_held'], 'passed' => $txt['aiassist_status_passed'], 'pending' => $txt['aiassist_status_pending']) as $key => $label)
			$links[] = $current === $key ? '<strong>' . $label . '</strong>' : '<a href="' . $scripturl . '?action=admin;area=aiassistant;sa=log' . ($key !== '' ? ';status=' . $key : '') . '">' . $label . '</a>';

		return $txt['aiassist_filter'] . ': ' . implode(' | ', $links);
	}

	public static function logItems($start, $items_per_page, $sort, $filter)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT l.*, mem.real_name
			FROM {db_prefix}ai_assistant_log AS l
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = l.id_member)' . ($filter !== '' ? '
			WHERE l.status = {string:filter}' : '') . '
			ORDER BY {raw:sort}
			LIMIT {int:start}, {int:limit}',
			array('filter' => $filter, 'sort' => $sort, 'start' => $start, 'limit' => $items_per_page)
		);
		$rows = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = $row;
		$smcFunc['db_free_result']($request);

		return $rows;
	}

	public static function logCount($filter)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*)
			FROM {db_prefix}ai_assistant_log' . ($filter !== '' ? '
			WHERE status = {string:filter}' : ''),
			array('filter' => $filter)
		);
		list ($count) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		return (int) $count;
	}
}
