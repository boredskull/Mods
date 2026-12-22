<?php
/**
 * Achievements and Badges - default categories and badges.
 *
 * Single source of truth for the badges that ship with the mod. Used by the
 * installer now, and by the "restore defaults" tool in a later version.
 *
 * @package Achievements and Badges
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

/**
 * Default badge categories, keyed by slug.
 *
 * @return array slug => sort order
 */
if (!function_exists('bsa_default_categories'))
{
function bsa_default_categories()
{
	return array(
		'getting_started' => 1,
		'posting' => 2,
		'reputation' => 3,
		'loyalty' => 4,
		'community' => 5,
		'profile' => 6,
		'media' => 7,
		'marketplace' => 8,
		'seasonal' => 9,
		'recognition' => 10,
	);
}
}

/**
 * Default badges.
 *
 * condition_type: counter | streak | distinct | oneoff | membership | manual
 * tiers: list of array(threshold, points). One tier = a single (non-tiered) badge.
 * glyph: icon base name in Themes/default/images/bs_achievements/ (files are <glyph>_<level>.svg)
 *
 * @return array
 */
if (!function_exists('bsa_default_badges'))
{
function bsa_default_badges()
{
	return array(
		array('slug' => 'first_post', 'category' => 'getting_started', 'condition_type' => 'counter', 'trigger_key' => 'core.posts', 'glyph' => 'first_post', 'tiers' => array(array(1, 5))),
		array('slug' => 'conversation_starter', 'category' => 'posting', 'condition_type' => 'counter', 'trigger_key' => 'core.topics', 'glyph' => 'conversation_starter', 'tiers' => array(array(1, 5), array(25, 15), array(100, 40))),
		array('slug' => 'contributor', 'category' => 'posting', 'condition_type' => 'counter', 'trigger_key' => 'core.posts', 'glyph' => 'contributor', 'tiers' => array(array(50, 10), array(500, 30), array(5000, 100))),
		array('slug' => 'night_owl', 'category' => 'posting', 'condition_type' => 'counter', 'trigger_key' => 'core.night_posts', 'glyph' => 'night_owl', 'tiers' => array(array(25, 15))),
		array('slug' => 'popular_topic', 'category' => 'posting', 'condition_type' => 'counter', 'trigger_key' => 'core.topic_replies_max', 'glyph' => 'popular_topic', 'tiers' => array(array(25, 10), array(100, 30), array(500, 80))),
		array('slug' => 'well_read', 'category' => 'posting', 'condition_type' => 'counter', 'trigger_key' => 'core.topic_views_max', 'glyph' => 'well_read', 'tiers' => array(array(1000, 10), array(10000, 30), array(100000, 80))),
		array('slug' => 'liked', 'category' => 'reputation', 'condition_type' => 'counter', 'trigger_key' => 'core.likes_received', 'glyph' => 'liked', 'tiers' => array(array(10, 10), array(100, 30), array(1000, 100))),
		array('slug' => 'generous', 'category' => 'reputation', 'condition_type' => 'counter', 'trigger_key' => 'core.likes_given', 'glyph' => 'generous', 'tiers' => array(array(25, 5), array(250, 15), array(2500, 40))),
		array('slug' => 'anniversary', 'category' => 'loyalty', 'condition_type' => 'counter', 'trigger_key' => 'core.years', 'glyph' => 'anniversary', 'tiers' => array(array(1, 10), array(5, 40), array(10, 100))),
		array('slug' => 'regular', 'category' => 'loyalty', 'condition_type' => 'counter', 'trigger_key' => 'core.visit_days', 'glyph' => 'regular', 'tiers' => array(array(30, 10), array(180, 30), array(365, 60))),
		array('slug' => 'streak', 'category' => 'loyalty', 'condition_type' => 'streak', 'trigger_key' => 'core.post_streak', 'glyph' => 'streak', 'tiers' => array(array(7, 10), array(30, 40), array(100, 120))),
		array('slug' => 'founding_member', 'category' => 'loyalty', 'condition_type' => 'oneoff', 'trigger_key' => 'core.founding', 'glyph' => 'founding_member', 'tiers' => array(array(1, 50))),
		array('slug' => 'autobiographer', 'category' => 'profile', 'condition_type' => 'oneoff', 'trigger_key' => 'core.profile_complete', 'glyph' => 'autobiographer', 'tiers' => array(array(1, 5))),
		array('slug' => 'pollster', 'category' => 'community', 'condition_type' => 'counter', 'trigger_key' => 'core.polls_created', 'glyph' => 'pollster', 'tiers' => array(array(1, 5), array(10, 15), array(50, 40))),
		array('slug' => 'voter', 'category' => 'community', 'condition_type' => 'distinct', 'trigger_key' => 'core.poll_votes', 'glyph' => 'voter', 'tiers' => array(array(10, 5), array(100, 15), array(500, 40))),
		array('slug' => 'explorer', 'category' => 'community', 'condition_type' => 'distinct', 'trigger_key' => 'core.boards_posted', 'glyph' => 'explorer', 'tiers' => array(array(5, 5), array(15, 15), array(30, 40))),
		array('slug' => 'welcomer', 'category' => 'community', 'condition_type' => 'distinct', 'trigger_key' => 'core.welcomes', 'glyph' => 'welcomer', 'tiers' => array(array(5, 10), array(25, 30), array(100, 80))),
		array('slug' => 'revived', 'category' => 'community', 'condition_type' => 'oneoff', 'trigger_key' => 'core.revived', 'glyph' => 'revived', 'tiers' => array(array(1, 15))),
		array('slug' => 'staff', 'category' => 'recognition', 'condition_type' => 'membership', 'trigger_key' => 'core.staff', 'glyph' => 'staff', 'revocable' => 1, 'tiers' => array(array(1, 0))),
		array('slug' => 'community_award', 'category' => 'recognition', 'condition_type' => 'manual', 'trigger_key' => '', 'glyph' => 'community_award', 'tiers' => array(array(1, 25))),
	);
}
}
