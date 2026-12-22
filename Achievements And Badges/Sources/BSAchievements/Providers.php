<?php
/**
 * Achievements and Badges - BoredSkull ecosystem providers.
 *
 * Each provider is detected by its mod's own database tables, so nothing in the
 * other mods needs changing. Every trigger has a "sync" query that reads the
 * member's current value straight from that mod's tables. Syncs run:
 *  - instantly, from the hooks those mods already fire (reactions, gallery, wiki,
 *    classifieds, store);
 *  - hourly, for members active in the last hour (all other mods);
 *  - for everyone, from the retroactive scan.
 *
 * @package Achievements and Badges
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

/**
 * Provider definitions.
 *
 * tables: all must exist for the provider to be active.
 * triggers: key => array(type, sql). The SQL must return id_member and value, and take
 *   {array_int:members} (plus any params given in 'params').
 * badges: default badges added when the provider is first detected.
 *
 * @return array
 */
if (!function_exists('bsa_provider_definitions'))
{
/**
 * Provider definitions: see ProviderData.php.
 *
 * @return array
 */
function bsa_provider_definitions()
{
	return include(__DIR__ . '/ProviderData.php');
}
}
