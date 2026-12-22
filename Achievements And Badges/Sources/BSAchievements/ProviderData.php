<?php
/**
 * Achievements and Badges - provider data (BoredSkull mods, SMF Arcade, SMF Quiz).
 *
 * Plain data, returned by include, so the installer can always read the copy in
 * the package being installed, even when an older copy is already loaded.
 *
 * tables: all must exist for the provider to be active.
 * triggers: key => array(sql[, params]). The SQL returns id_member and value and takes {array_int:members}.
 * badges: default badges added when the provider is first detected.
 *
 * @package Achievements and Badges
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

$year = (int) date('Y');

return array(
	'qa' => array(
		'label' => 'Q&A',
		'tables' => array('qa_members', 'qa_scores', 'qa_topics'),
		'triggers' => array(
			'qa.accepted' => array('sql' => '
				SELECT id_member, accepted AS value
				FROM {db_prefix}qa_members
				WHERE id_member IN ({array_int:members})'),
			'qa.best_answer_score' => array('sql' => '
				SELECT m.id_member, MAX(s.score) AS value
				FROM {db_prefix}qa_scores AS s
					INNER JOIN {db_prefix}messages AS m ON (m.id_msg = s.id_msg)
				WHERE m.id_member IN ({array_int:members})
				GROUP BY m.id_member'),
			'qa.questions' => array('sql' => '
				SELECT t.id_member_started AS id_member, COUNT(*) AS value
				FROM {db_prefix}qa_topics AS q
					INNER JOIN {db_prefix}topics AS t ON (t.id_topic = q.id_topic)
				WHERE t.id_member_started IN ({array_int:members})
				GROUP BY t.id_member_started'),
		),
		'badges' => array(
			array('slug' => 'qa_helpful', 'category' => 'community', 'trigger_key' => 'qa.accepted', 'glyph' => 'qa_helpful', 'tiers' => array(array(1, 10), array(10, 40), array(50, 120))),
			array('slug' => 'qa_expert', 'category' => 'community', 'trigger_key' => 'qa.best_answer_score', 'glyph' => 'qa_expert', 'tiers' => array(array(10, 15), array(25, 40), array(100, 120))),
			array('slug' => 'qa_curious', 'category' => 'community', 'trigger_key' => 'qa.questions', 'glyph' => 'qa_curious', 'tiers' => array(array(1, 5), array(10, 15), array(50, 40))),
		),
	),
	'trust' => array(
		'label' => 'Trust Levels',
		'tables' => array('trust_members'),
		'triggers' => array(
			'trust.level' => array('sql' => '
				SELECT id_member, level AS value
				FROM {db_prefix}trust_members
				WHERE id_member IN ({array_int:members})'),
		),
		'badges' => array(
			array('slug' => 'trust_trusted', 'category' => 'recognition', 'trigger_key' => 'trust.level', 'glyph' => 'trust_trusted', 'tiers' => array(array(2, 20), array(3, 60), array(4, 150))),
		),
	),
	'reactions' => array(
		'label' => 'Enhanced Reactions',
		'tables' => array('bs_reaction_items'),
		'triggers' => array(
			'reactions.received' => array('sql' => '
				SELECT m.id_member, COUNT(*) AS value
				FROM {db_prefix}bs_reaction_items AS r
					INNER JOIN {db_prefix}messages AS m ON (m.id_msg = r.content_id)
				WHERE r.content_type = {string:msg}
					AND m.id_member IN ({array_int:members})
					AND r.id_member != m.id_member
				GROUP BY m.id_member', 'params' => array('msg' => 'msg')),
			'reactions.laugh' => array('sql' => '
				SELECT m.id_member, COUNT(*) AS value
				FROM {db_prefix}bs_reaction_items AS r
					INNER JOIN {db_prefix}messages AS m ON (m.id_msg = r.content_id)
				WHERE r.content_type = {string:msg}
					AND r.reaction = {string:reaction}
					AND m.id_member IN ({array_int:members})
					AND r.id_member != m.id_member
				GROUP BY m.id_member', 'params' => array('msg' => 'msg', 'reaction' => 'laugh')),
			'reactions.helpful' => array('sql' => '
				SELECT m.id_member, COUNT(*) AS value
				FROM {db_prefix}bs_reaction_items AS r
					INNER JOIN {db_prefix}messages AS m ON (m.id_msg = r.content_id)
				WHERE r.content_type = {string:msg}
					AND r.reaction = {string:reaction}
					AND m.id_member IN ({array_int:members})
					AND r.id_member != m.id_member
				GROUP BY m.id_member', 'params' => array('msg' => 'msg', 'reaction' => 'helpful')),
		),
		'badges' => array(
			array('slug' => 'reactions_crowd', 'category' => 'reputation', 'trigger_key' => 'reactions.received', 'glyph' => 'reactions_crowd', 'tiers' => array(array(25, 10), array(250, 30), array(2500, 100))),
			array('slug' => 'reactions_funny', 'category' => 'reputation', 'trigger_key' => 'reactions.laugh', 'glyph' => 'reactions_funny', 'tiers' => array(array(10, 10), array(100, 30), array(500, 80))),
			array('slug' => 'reactions_helpful', 'category' => 'reputation', 'trigger_key' => 'reactions.helpful', 'glyph' => 'reactions_helpful', 'tiers' => array(array(10, 15), array(50, 40), array(250, 100))),
		),
	),
	'clubs' => array(
		'label' => 'Clubs',
		'tables' => array('clubs', 'club_members'),
		'triggers' => array(
			'clubs.founded' => array('sql' => '
				SELECT id_owner AS id_member, COUNT(*) AS value
				FROM {db_prefix}clubs
				WHERE id_owner IN ({array_int:members})
				GROUP BY id_owner'),
			'clubs.joined' => array('sql' => '
				SELECT id_member, COUNT(*) AS value
				FROM {db_prefix}club_members
				WHERE id_member IN ({array_int:members})
				GROUP BY id_member'),
			'clubs.biggest' => array('sql' => '
				SELECT id_owner AS id_member, MAX(num_members) AS value
				FROM {db_prefix}clubs
				WHERE id_owner IN ({array_int:members})
				GROUP BY id_owner'),
		),
		'badges' => array(
			array('slug' => 'clubs_founder', 'category' => 'community', 'trigger_key' => 'clubs.founded', 'glyph' => 'clubs_founder', 'tiers' => array(array(1, 20))),
			array('slug' => 'clubs_joiner', 'category' => 'community', 'trigger_key' => 'clubs.joined', 'glyph' => 'clubs_joiner', 'tiers' => array(array(1, 5), array(5, 15), array(15, 40))),
			array('slug' => 'clubs_builder', 'category' => 'community', 'trigger_key' => 'clubs.biggest', 'glyph' => 'clubs_builder', 'tiers' => array(array(10, 20), array(50, 60), array(250, 150))),
		),
	),
	'events' => array(
		'label' => 'Event Manager',
		'tables' => array('em_registrations', 'em_events'),
		'triggers' => array(
			'events.attended' => array('sql' => '
				SELECT id_member, COUNT(*) AS value
				FROM {db_prefix}em_registrations
				WHERE id_member IN ({array_int:members})
					AND checked_in = {int:yes}
				GROUP BY id_member', 'params' => array('yes' => 1)),
			'events.hosted' => array('sql' => '
				SELECT c.id_member, COUNT(*) AS value
				FROM {db_prefix}em_events AS e
					INNER JOIN {db_prefix}calendar AS c ON (c.id_event = e.id_event)
				WHERE c.id_member IN ({array_int:members})
					AND e.cancelled = {int:no}
				GROUP BY c.id_member', 'params' => array('no' => 0)),
		),
		'badges' => array(
			array('slug' => 'events_attendee', 'category' => 'community', 'trigger_key' => 'events.attended', 'glyph' => 'events_attendee', 'tiers' => array(array(1, 10), array(10, 40), array(25, 100))),
			array('slug' => 'events_host', 'category' => 'community', 'trigger_key' => 'events.hosted', 'glyph' => 'events_host', 'tiers' => array(array(1, 15), array(5, 40), array(25, 120))),
		),
	),
	'rankedpolls' => array(
		'label' => 'Ranked Polls',
		'tables' => array('rp_voters'),
		'triggers' => array(
			'rankedpolls.ballots' => array('sql' => '
				SELECT id_member, COUNT(*) AS value
				FROM {db_prefix}rp_voters
				WHERE id_member IN ({array_int:members})
				GROUP BY id_member'),
		),
		'badges' => array(
			array('slug' => 'rankedpolls_voter', 'category' => 'community', 'trigger_key' => 'rankedpolls.ballots', 'glyph' => 'rankedpolls_voter', 'tiers' => array(array(5, 5), array(25, 15), array(100, 40))),
		),
	),
	'profilewall' => array(
		'label' => 'Profile Wall',
		'tables' => array('pw_comments'),
		'triggers' => array(
			'wall.given' => array('sql' => '
				SELECT id_poster AS id_member, COUNT(*) AS value
				FROM {db_prefix}pw_comments
				WHERE id_poster IN ({array_int:members})
					AND id_poster != id_profile
					AND approved = {int:yes}
				GROUP BY id_poster', 'params' => array('yes' => 1)),
			'wall.received' => array('sql' => '
				SELECT id_profile AS id_member, COUNT(*) AS value
				FROM {db_prefix}pw_comments
				WHERE id_profile IN ({array_int:members})
					AND id_poster != id_profile
					AND approved = {int:yes}
				GROUP BY id_profile', 'params' => array('yes' => 1)),
		),
		'badges' => array(
			array('slug' => 'wall_writer', 'category' => 'community', 'trigger_key' => 'wall.given', 'glyph' => 'wall_writer', 'tiers' => array(array(10, 5), array(100, 15), array(500, 40))),
			array('slug' => 'wall_fame', 'category' => 'reputation', 'trigger_key' => 'wall.received', 'glyph' => 'wall_fame', 'tiers' => array(array(10, 10), array(100, 30), array(500, 80))),
		),
	),
	'mentions' => array(
		'label' => 'Mentions Expanded',
		'tables' => array('mentions_expanded_recipients'),
		'triggers' => array(
			'mentions.received' => array('sql' => '
				SELECT id_member, COUNT(*) AS value
				FROM {db_prefix}mentions_expanded_recipients
				WHERE id_member IN ({array_int:members})
				GROUP BY id_member'),
		),
		'badges' => array(
			array('slug' => 'mentions_talked', 'category' => 'reputation', 'trigger_key' => 'mentions.received', 'glyph' => 'mentions_talked', 'tiers' => array(array(10, 5), array(100, 20), array(500, 60))),
		),
	),
	'activitystream' => array(
		'label' => 'Activity Stream',
		'tables' => array('as_follows'),
		'triggers' => array(
			'stream.followers' => array('sql' => '
				SELECT id_followed AS id_member, COUNT(*) AS value
				FROM {db_prefix}as_follows
				WHERE id_followed IN ({array_int:members})
				GROUP BY id_followed'),
		),
		'badges' => array(
			array('slug' => 'stream_followed', 'category' => 'reputation', 'trigger_key' => 'stream.followers', 'glyph' => 'stream_followed', 'tiers' => array(array(10, 10), array(50, 40), array(250, 120))),
		),
	),
	'wiki' => array(
		'label' => 'Wiki Posts',
		'tables' => array('bswiki_revisions'),
		'triggers' => array(
			'wiki.edits' => array('sql' => '
				SELECT id_editor AS id_member, COUNT(*) AS value
				FROM {db_prefix}bswiki_revisions
				WHERE id_editor IN ({array_int:members})
					AND version > {int:first}
					AND hidden = {int:no}
				GROUP BY id_editor', 'params' => array('first' => 1, 'no' => 0)),
		),
		'badges' => array(
			array('slug' => 'wiki_editor', 'category' => 'posting', 'trigger_key' => 'wiki.edits', 'glyph' => 'wiki_editor', 'tiers' => array(array(5, 10), array(50, 30), array(250, 80))),
		),
	),
	'gallery' => array(
		'label' => 'Skull Gallery',
		'tables' => array('mg_media'),
		'triggers' => array(
			'gallery.uploads' => array('sql' => '
				SELECT id_member, COUNT(*) AS value
				FROM {db_prefix}mg_media
				WHERE id_member IN ({array_int:members})
					AND approved = {int:yes}
				GROUP BY id_member', 'params' => array('yes' => 1)),
			'gallery.featured' => array('sql' => '
				SELECT id_member, COUNT(*) AS value
				FROM {db_prefix}mg_media
				WHERE id_member IN ({array_int:members})
					AND approved = {int:yes}
					AND featured > {int:no}
				GROUP BY id_member', 'params' => array('yes' => 1, 'no' => 0)),
		),
		'badges' => array(
			array('slug' => 'gallery_photographer', 'category' => 'media', 'trigger_key' => 'gallery.uploads', 'glyph' => 'gallery_photographer', 'tiers' => array(array(10, 10), array(100, 30), array(500, 80))),
			array('slug' => 'gallery_featured', 'category' => 'media', 'trigger_key' => 'gallery.featured', 'glyph' => 'gallery_featured', 'tiers' => array(array(1, 20), array(5, 50), array(25, 120))),
		),
	),
	'downloads' => array(
		'label' => 'Board Downloads',
		'tables' => array('bd_entries'),
		'triggers' => array(
			'downloads.published' => array('sql' => '
				SELECT id_member, COUNT(*) AS value
				FROM {db_prefix}bd_entries
				WHERE id_member IN ({array_int:members})
					AND state = {string:published}
				GROUP BY id_member', 'params' => array('published' => 'published')),
			'downloads.best' => array('sql' => '
				SELECT id_member, MAX(downloads) AS value
				FROM {db_prefix}bd_entries
				WHERE id_member IN ({array_int:members})
					AND state = {string:published}
				GROUP BY id_member', 'params' => array('published' => 'published')),
		),
		'badges' => array(
			array('slug' => 'downloads_publisher', 'category' => 'media', 'trigger_key' => 'downloads.published', 'glyph' => 'downloads_publisher', 'tiers' => array(array(1, 15), array(5, 40), array(20, 100))),
			array('slug' => 'downloads_hit', 'category' => 'media', 'trigger_key' => 'downloads.best', 'glyph' => 'downloads_hit', 'tiers' => array(array(100, 15), array(1000, 50), array(10000, 150))),
		),
	),
	'classifieds' => array(
		'label' => 'Skull Classifieds',
		'tables' => array('skc_listings'),
		'triggers' => array(
			'classifieds.sold' => array('sql' => '
				SELECT owner AS id_member, COUNT(*) AS value
				FROM {db_prefix}skc_listings
				WHERE owner IN ({array_int:members})
					AND status = {string:sold}
				GROUP BY owner', 'params' => array('sold' => 'sold')),
		),
		'badges' => array(
			array('slug' => 'classifieds_trader', 'category' => 'marketplace', 'trigger_key' => 'classifieds.sold', 'glyph' => 'classifieds_trader', 'tiers' => array(array(1, 10), array(10, 30), array(50, 80))),
		),
	),
	'store' => array(
		'label' => 'Skull Store',
		'tables' => array('skst_orders'),
		'triggers' => array(
			'store.orders' => array('sql' => '
				SELECT buyer AS id_member, COUNT(*) AS value
				FROM {db_prefix}skst_orders
				WHERE buyer IN ({array_int:members})
					AND state IN ({array_string:states})
				GROUP BY buyer', 'params' => array('states' => array('paid', 'fulfilled', 'complete'))),
		),
		'badges' => array(
			array('slug' => 'store_patron', 'category' => 'marketplace', 'trigger_key' => 'store.orders', 'glyph' => 'store_patron', 'tiers' => array(array(1, 10), array(5, 30), array(20, 80))),
		),
	),
	'adpro' => array(
		'label' => 'AdPro',
		'tables' => array('adp_campaigns'),
		'triggers' => array(
			'adpro.campaigns' => array('sql' => '
				SELECT member AS id_member, COUNT(*) AS value
				FROM {db_prefix}adp_campaigns
				WHERE member IN ({array_int:members})
					AND approved_at > {int:zero}
				GROUP BY member', 'params' => array('zero' => 0)),
		),
		'badges' => array(
			array('slug' => 'adpro_advertiser', 'category' => 'marketplace', 'trigger_key' => 'adpro.campaigns', 'glyph' => 'adpro_advertiser', 'tiers' => array(array(1, 10), array(5, 30), array(20, 80))),
		),
	),
	'yuletide' => array(
		'label' => 'Yuletide',
		'tables' => array('yuletide_advent_open', 'yuletide_hunt', 'yuletide_santa_pairs'),
		'triggers' => array(
			'yuletide.advent' => array('sql' => '
				SELECT id_member, COUNT(*) AS value
				FROM {db_prefix}yuletide_advent_open
				WHERE id_member IN ({array_int:members})
					AND year = {int:year}
				GROUP BY id_member', 'params' => array('year' => $year)),
			'yuletide.presents' => array('sql' => '
				SELECT id_member, found AS value
				FROM {db_prefix}yuletide_hunt
				WHERE id_member IN ({array_int:members})'),
			'yuletide.santa' => array('sql' => '
				SELECT id_giver AS id_member, COUNT(*) AS value
				FROM {db_prefix}yuletide_santa_pairs
				WHERE id_giver IN ({array_int:members})
					AND sent > {int:zero}
				GROUP BY id_giver', 'params' => array('zero' => 0)),
		),
		'badges' => array(
			array('slug' => 'yuletide_advent', 'category' => 'seasonal', 'trigger_key' => 'yuletide.advent', 'glyph' => 'yuletide_advent', 'tiers' => array(array(6, 10), array(12, 30), array(24, 80))),
			array('slug' => 'yuletide_hunter', 'category' => 'seasonal', 'trigger_key' => 'yuletide.presents', 'glyph' => 'yuletide_hunter', 'tiers' => array(array(10, 10), array(50, 30), array(100, 80))),
			array('slug' => 'yuletide_santa', 'category' => 'seasonal', 'trigger_key' => 'yuletide.santa', 'glyph' => 'yuletide_santa', 'tiers' => array(array(1, 25))),
		),
	),
	'arcade' => array(
		'label' => 'SMF Arcade',
		'tables' => array('arcade_games', 'arcade_scores', 'arcade_rates'),
		'triggers' => array(
			'arcade.scores' => array('sql' => '
				SELECT id_member, COUNT(*) AS value
				FROM {db_prefix}arcade_scores
				WHERE id_member IN ({array_int:members})
				GROUP BY id_member'),
			'arcade.games' => array('sql' => '
				SELECT id_member, COUNT(DISTINCT id_game) AS value
				FROM {db_prefix}arcade_scores
				WHERE id_member IN ({array_int:members})
				GROUP BY id_member'),
			'arcade.champion' => array('sql' => '
				SELECT id_champion AS id_member, COUNT(*) AS value
				FROM {db_prefix}arcade_games
				WHERE id_champion IN ({array_int:members})
					AND enabled = {int:yes}
				GROUP BY id_champion', 'params' => array('yes' => 1)),
			'arcade.podium' => array('sql' => '
				SELECT id_member, COUNT(*) AS value
				FROM {db_prefix}arcade_scores
				WHERE id_member IN ({array_int:members})
					AND personal_best = {int:yes}
					AND position BETWEEN {int:first} AND {int:third}
				GROUP BY id_member', 'params' => array('yes' => 1, 'first' => 1, 'third' => 3)),
			'arcade.rated' => array('sql' => '
				SELECT id_member, COUNT(*) AS value
				FROM {db_prefix}arcade_rates
				WHERE id_member IN ({array_int:members})
				GROUP BY id_member'),
		),
		'badges' => array(
			array('slug' => 'arcade_gamer', 'category' => 'games', 'trigger_key' => 'arcade.scores', 'glyph' => 'arcade_gamer', 'tiers' => array(array(10, 5), array(100, 15), array(1000, 40))),
			array('slug' => 'arcade_explorer', 'category' => 'games', 'trigger_key' => 'arcade.games', 'glyph' => 'arcade_explorer', 'tiers' => array(array(5, 5), array(25, 15), array(100, 40))),
			array('slug' => 'arcade_champion', 'category' => 'games', 'trigger_key' => 'arcade.champion', 'glyph' => 'arcade_champion', 'tiers' => array(array(1, 20), array(5, 50), array(20, 120))),
			array('slug' => 'arcade_podium', 'category' => 'games', 'trigger_key' => 'arcade.podium', 'glyph' => 'arcade_podium', 'tiers' => array(array(3, 10), array(15, 30), array(50, 80))),
			array('slug' => 'arcade_critic', 'category' => 'games', 'trigger_key' => 'arcade.rated', 'glyph' => 'arcade_critic', 'tiers' => array(array(5, 5), array(25, 10), array(100, 25))),
		),
	),
	'quiz' => array(
		'label' => 'SMF Quiz',
		'tables' => array('quiz', 'quiz_result', 'quiz_league'),
		'triggers' => array(
			// Quizzes the mod auto-completed for abandoned sessions don't count.
			'quiz.taken' => array('sql' => '
				SELECT id_user AS id_member, COUNT(*) AS value
				FROM {db_prefix}quiz_result
				WHERE id_user IN ({array_int:members})
					AND auto_completed = {int:no}
				GROUP BY id_user', 'params' => array('no' => 0)),
			'quiz.perfect' => array('sql' => '
				SELECT id_user AS id_member, COUNT(DISTINCT id_quiz) AS value
				FROM {db_prefix}quiz_result
				WHERE id_user IN ({array_int:members})
					AND auto_completed = {int:no}
					AND questions > {int:no}
					AND correct >= questions
				GROUP BY id_user', 'params' => array('no' => 0)),
			'quiz.top' => array('sql' => '
				SELECT top_user_id AS id_member, COUNT(*) AS value
				FROM {db_prefix}quiz
				WHERE top_user_id IN ({array_int:members})
					AND enabled = {int:yes}
				GROUP BY top_user_id', 'params' => array('yes' => 1)),
			'quiz.created' => array('sql' => '
				SELECT creator_id AS id_member, COUNT(*) AS value
				FROM {db_prefix}quiz
				WHERE creator_id IN ({array_int:members})
					AND enabled = {int:yes}
					AND for_review = {int:no}
				GROUP BY creator_id', 'params' => array('yes' => 1, 'no' => 0)),
			'quiz.leagues' => array('sql' => '
				SELECT id_leader AS id_member, COUNT(*) AS value
				FROM {db_prefix}quiz_league
				WHERE id_leader IN ({array_int:members})
				GROUP BY id_leader'),
		),
		'badges' => array(
			array('slug' => 'quiz_taker', 'category' => 'games', 'trigger_key' => 'quiz.taken', 'glyph' => 'quiz_taker', 'tiers' => array(array(5, 5), array(25, 15), array(100, 40))),
			array('slug' => 'quiz_perfect', 'category' => 'games', 'trigger_key' => 'quiz.perfect', 'glyph' => 'quiz_perfect', 'tiers' => array(array(1, 10), array(10, 30), array(50, 80))),
			array('slug' => 'quiz_master', 'category' => 'games', 'trigger_key' => 'quiz.top', 'glyph' => 'quiz_master', 'tiers' => array(array(1, 20), array(5, 50), array(20, 120))),
			array('slug' => 'quiz_author', 'category' => 'games', 'trigger_key' => 'quiz.created', 'glyph' => 'quiz_author', 'tiers' => array(array(1, 15), array(5, 40), array(20, 100))),
			array('slug' => 'quiz_league', 'category' => 'games', 'trigger_key' => 'quiz.leagues', 'glyph' => 'quiz_league', 'tiers' => array(array(1, 50))),
		),
	),
);
