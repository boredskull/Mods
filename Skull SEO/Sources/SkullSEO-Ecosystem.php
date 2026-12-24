<?php
/**
 * Skull SEO - pages from Knowledge Base, Board Downloads and Questions & Answers in the sitemap
 *
 * @package SkullSEO
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

// Scheduled tasks and other background jobs don't load this first.
require_once(__DIR__ . '/SkullSEO.php');

/** Is a mod installed? Its action is registered for as long as it is. */
function skseo_has_mod($callback)
{
	global $modSettings;
	return strpos($modSettings['integrate_actions'] ?? '', $callback) !== false;
}

/** The mods this knows, and whether each is here: setting => installed */
function skseo_ecosystem_mods()
{
	return array('skseo_eco_kb' => skseo_has_mod('BoredKnowledgeBase::'), 'skseo_eco_downloads' => skseo_has_mod('BoredBoardDownloads::'), 'skseo_eco_qa' => skseo_has_mod('QA::'));
}

/**
 * Hook: integrate_skseo_sitemap. Each mod decides who can see its pages; these ask what a guest could see,
 * whoever is asking for the sitemap. Private boards never count, nor do the ones left out in the settings.
 */
function skseo_ecosystem(&$urls)
{
	$boards = array_keys(skseo_public_boards());
	foreach (array_filter(skseo_ecosystem_mods()) as $key => $yes)
		if (!empty(skseo_opt($key)))
			$urls = array_merge($urls, $key === 'skseo_eco_kb' ? skseo_eco_kb($boards) : ($key === 'skseo_eco_downloads' ? skseo_eco_downloads($boards) : skseo_eco_qa($boards)));
}

/** A mod's front page, by the name Friendly URLs gives it, if it does. */
function skseo_eco_front($action)
{
	global $scripturl;
	if (class_exists('BsfUrls', false))
	{
		try { $url = BsfUrls::actionUrl($action); }
		catch (\Throwable $e) { $url = null; }
		if ($url)
			return $url;
	}
	return $scripturl . '?action=' . $action;
}

function skseo_eco_rows($sql, $vars)
{
	global $smcFunc;
	$request = $smcFunc['db_query']('', $sql, $vars);
	$rows = $smcFunc['db_fetch_all']($request);
	$smcFunc['db_free_result']($request);
	return $rows;
}

/** Its front page and the pages under it. */
function skseo_eco_list($action, $link, $rows)
{
	global $scripturl;
	if (!$rows)
		return array();
	$urls = array(array('url' => skseo_eco_front($action), 'changed' => (int) max(array_column($rows, 'changed'))));
	foreach ($rows as $row)
		$urls[] = array('url' => $scripturl . '?action=' . $action . ';' . $link . (int) $row['id'], 'changed' => (int) $row['changed']);
	return $urls;
}

/** Published articles in categories that are on. One made from a topic only counts while guests can read that topic. */
function skseo_eco_kb($boards)
{
	global $modSettings;
	if (empty($modSettings['kb_enabled'] ?? 1))
		return array();
	return skseo_eco_list('knowledgebase', 'sa=article;id=', skseo_eco_rows('
		SELECT a.id_article AS id, a.updated AS changed
		FROM {db_prefix}kb_articles AS a
			INNER JOIN {db_prefix}kb_categories AS c ON (c.id_category = a.id_category AND c.enabled = 1)
			INNER JOIN {db_prefix}kb_revisions AS r ON (r.id_revision = a.current_revision AND r.id_article = a.id_article)
			LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = a.source_topic AND t.approved = 1)
			LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = a.source_msg AND m.id_topic = t.id_topic AND m.approved = 1)
		WHERE a.status = {string:published} AND (a.source_topic = 0 OR (m.id_msg IS NOT NULL AND t.id_board IN ({array_int:boards})))
		ORDER BY a.id_article
		LIMIT 20000',
		array('published' => 'published', 'boards' => $boards ?: array(0))));
}

/** Downloads, if guests are allowed to see them at all. */
function skseo_eco_downloads($boards)
{
	global $modSettings;
	if (empty($modSettings['bd_enabled'] ?? 1))
		return array();
	$allowed = skseo_eco_rows('
		SELECT add_deny
		FROM {db_prefix}permissions
		WHERE id_group = -1 AND permission = {string:view}', array('view' => 'bd_view'));
	if (!$allowed || empty($allowed[0]['add_deny']))
		return array();

	if (($modSettings['bd_mode'] ?? 'board') === 'traditional')
	{
		$categories = array();
		foreach (skseo_eco_rows('SELECT id_category, groups_allowed FROM {db_prefix}bd_categories', array()) as $row)
			if ($row['groups_allowed'] === '*' || in_array('-1', array_map('trim', explode(',', $row['groups_allowed'])), true))
				$categories[] = (int) $row['id_category'];
		return !$categories ? array() : skseo_eco_list('boarddownloads', 'sa=entry;id=', skseo_eco_rows('
			SELECT d.id_entry AS id, d.updated AS changed
			FROM {db_prefix}bd_entries AS d
			WHERE d.id_category IN ({array_int:categories}) AND d.state = {string:published} AND d.publish_at <= {int:now}
				AND EXISTS (SELECT 1 FROM {db_prefix}bd_releases AS r WHERE r.id_entry = d.id_entry AND r.approved = 1)
			ORDER BY d.id_entry
			LIMIT 20000',
			array('categories' => $categories, 'published' => 'published', 'now' => time())));
	}

	$boards = array_values(array_intersect($boards, array_map('intval', explode(',', $modSettings['bd_boards'] ?? ''))));
	$types = array_values(array_filter(array_map('trim', explode(',', strtolower($modSettings['bd_extensions'] ?? 'zip')))));
	if (!$boards || !$types)
		return array();
	// Where somebody picked which files to show, only those count: with none of them left there is no page.
	$rows = array();
	foreach (skseo_eco_rows('
		SELECT f.id_attach, t.id_topic AS id, ml.poster_time AS changed, s.selected_ids
		FROM {db_prefix}attachments AS f
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = f.id_msg AND m.approved = 1)
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic AND t.approved = 1)
			INNER JOIN {db_prefix}messages AS ml ON (ml.id_msg = t.id_last_msg)
			LEFT JOIN {db_prefix}bd_topic_files AS s ON (s.id_topic = t.id_topic)
		WHERE t.id_board IN ({array_int:boards}) AND f.attachment_type = 0 AND f.approved = 1 AND f.fileext IN ({array_string:types})
		ORDER BY t.id_topic
		LIMIT 50000',
		array('boards' => $boards, 'types' => $types)) as $row)
		if ($row['selected_ids'] === null || preg_match('~(?<!\d)' . (int) $row['id_attach'] . '(?!\d)~', $row['selected_ids']))
			$rows[(int) $row['id']] = $row;
	return skseo_eco_list('boarddownloads', 'sa=topic;id=', array_values($rows));
}

/** Questions are topics, so they are in the sitemap already. This adds the page that lists them. */
function skseo_eco_qa($boards)
{
	global $modSettings;
	$with = array_keys(json_decode($modSettings['qa_boards'] ?? '{}', true) ?: array());
	if (empty($modSettings['qa_enabled'] ?? 1) || !($with = array_values(array_intersect($boards, array_map('intval', $with)))))
		return array();
	$rows = skseo_eco_rows('
		SELECT MAX(m.poster_time) AS changed
		FROM {db_prefix}boards AS b
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = b.id_last_msg)
		WHERE b.id_board IN ({array_int:boards})', array('boards' => $with));
	return array(array('url' => skseo_eco_front('questions'), 'changed' => (int) ($rows[0]['changed'] ?? 0)));
}
