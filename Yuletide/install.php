<?php
/**
 * Yuletide - database install
 *
 * @package Yuletide
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.3
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings;

db_extend('packages');

/* ---------------- Tables ---------------- */

$tables = array(
	'yuletide_advent' => array(
		'columns' => array(
			array('name' => 'day', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'title', 'type' => 'varchar', 'size' => 255, 'not_null' => true, 'default' => ''),
			array('name' => 'body', 'type' => 'text', 'not_null' => true),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('day')),
		),
	),
	'yuletide_advent_open' => array(
		'columns' => array(
			array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'year', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'day', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'opened', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'not_null' => true, 'default' => 0),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_member', 'year', 'day')),
			array('type' => 'index', 'columns' => array('year', 'day')),
		),
	),
	'yuletide_santa' => array(
		'columns' => array(
			array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'wishlist', 'type' => 'text', 'not_null' => true),
			array('name' => 'joined', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'not_null' => true, 'default' => 0),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_member')),
		),
	),
	'yuletide_santa_pairs' => array(
		'columns' => array(
			array('name' => 'id_giver', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'id_receiver', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'sent', 'type' => 'tinyint', 'size' => 1, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'received', 'type' => 'tinyint', 'size' => 1, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'santa_note', 'type' => 'text', 'not_null' => true),
			array('name' => 'giftee_note', 'type' => 'text', 'not_null' => true),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_giver')),
			array('type' => 'unique', 'columns' => array('id_receiver')),
		),
	),
	'yuletide_hunt' => array(
		'columns' => array(
			array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'found', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'day_key', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'day_count', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'not_null' => true, 'default' => 0),
			array('name' => 'last_found', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'not_null' => true, 'default' => 0),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_member')),
			array('type' => 'index', 'columns' => array('found')),
		),
	),
);

foreach ($tables as $name => $table)
	$smcFunc['db_create_table']('{db_prefix}' . $name, $table['columns'], $table['indexes'], array(), 'ignore');

/* ---------------- Settings (only ones not already set) ---------------- */

// A fresh install, rather than an upgrade over an earlier version?
$yuletide_fresh = !isset($modSettings['yuletide_mode']);

$defaults = array(
	'yuletide_mode' => 'auto',
	'yuletide_season_start' => '12-01',
	'yuletide_season_end' => '01-06',
	'yuletide_menu' => 1,
	'yuletide_banner' => 1,
	'yuletide_banner_where' => 'index',
	'yuletide_banner_text' => '[b]Merry Christmas from everyone at {forum_name}![/b] Pop into the Christmas hub for the Advent calendar, Secret Santa and the present hunt.',
	'yuletide_banner_xmas' => '[b]Merry Christmas![/b] Thank you for being part of {forum_name}. Have a wonderful day.',
	'yuletide_countdown' => 1,
	'yuletide_banner_dismiss' => 1,
	'yuletide_snow' => 1,
	'yuletide_snow_density' => 90,
	'yuletide_snow_style' => 'mixed',
	'yuletide_snow_wind' => 1,
	'yuletide_snow_layer' => 'front',
	'yuletide_lights' => 1,
	'yuletide_lights_style' => 'multi',
	'yuletide_sleigh' => 1,
	'yuletide_sleigh_interval' => 90,
	'yuletide_sleigh_team' => 4,
	'yuletide_hats' => 1,
	'yuletide_caps' => 1,
	'yuletide_toggle' => 1,
	'yuletide_profile_options' => 1,
	'yuletide_reduced_motion' => 1,
	'yuletide_advent' => 1,
	'yuletide_advent_25' => 1,
	'yuletide_santa' => 1,
	'yuletide_santa_status' => 'closed',
	'yuletide_santa_budget' => '',
	'yuletide_santa_signup_by' => '',
	'yuletide_santa_send_by' => '',
	'yuletide_hunt' => 1,
	'yuletide_hunt_chance' => 8,
	'yuletide_hunt_cap' => 10,
	'yuletide_exempt_mode' => 'all',
	'yuletide_exempt_actions' => '',
	'yuletide_exempt_extra' => '',
);

$new = array();
foreach ($defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$new[$key] = $value;
if (!empty($new))
	updateSettings($new);

/* ---------------- Permissions: regular members can play ---------------- */

// Only on a fresh install, so an upgrade doesn't undo changes the admin has made.
if ($yuletide_fresh)
	$smcFunc['db_insert']('ignore',
		'{db_prefix}permissions',
		array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'),
		array(
			array(0, 'yuletide_santa', 1),
			array(0, 'yuletide_hunt', 1),
		),
		array('id_group', 'permission')
	);

/* ---------------- Starter Advent calendar ---------------- */

$request = $smcFunc['db_query']('', '
	SELECT COUNT(*)
	FROM {db_prefix}yuletide_advent',
	array()
);
list ($have_doors) = $smcFunc['db_fetch_row']($request);
$smcFunc['db_free_result']($request);

if (empty($have_doors))
{
	$doors = array(
		1 => array('Welcome to the calendar!', "A new door opens every day until Christmas.\n\nCome back tomorrow for the next one - and keep an eye out for presents hidden around the forum!"),
		2 => array('Where it all began', "[b]Did you know?[/b]\nAdvent calendars started in 19th-century Germany, where families counted down the days by chalking lines on a door or lighting a candle each day."),
		3 => array('Elf on the mic', "What do you call an elf who sings?\n\n[gift]A wrapper.[/gift]"),
		4 => array('Printed with care', "[b]Did you know?[/b]\nThe first printed Advent calendars appeared in Germany in the early 1900s. Gerhard Lang is usually credited with producing the first commercial one."),
		5 => array('A little off the top', "Why did the Christmas tree go to the barber?\n\n[gift]It needed a trim.[/gift]"),
		6 => array('A royal tree', "[b]Did you know?[/b]\nChristmas trees took off in Britain after an 1848 illustration showed Queen Victoria and Prince Albert's family gathered around one."),
		7 => array('Breakfast of champions', "What do snowmen have for breakfast?\n\n[gift]Frosted flakes.[/gift]"),
		8 => array('Bang!', "[b]Did you know?[/b]\nChristmas crackers were invented in the 1840s by London sweet-maker Tom Smith, inspired by French bonbons wrapped in twists of paper."),
		9 => array('Every parent\'s favourite carol', "What is every parent's favourite Christmas carol?\n\n[gift]Silent Night.[/gift]"),
		10 => array('All that glitters', "[b]Did you know?[/b]\nThe first tinsel was made in Germany in the 1600s from thin strands of real silver."),
		11 => array('Keeping records', "How does Santa keep track of every fireplace he visits?\n\n[gift]He keeps a log.[/gift]"),
		12 => array('A star is born', "[b]Did you know?[/b]\nRudolph the Red-Nosed Reindeer was created in 1939 by Robert L. May for a booklet given away by the Montgomery Ward department store."),
		13 => array('A chilling bite', "What do you get if you cross a snowman with a vampire?\n\n[gift]Frostbite.[/gift]"),
		14 => array('Season\'s greetings', "[b]Did you know?[/b]\nThe first Christmas card was commissioned by Sir Henry Cole in London in 1843."),
		15 => array('Careful choices', "Why was the snowman looking through the bag of carrots?\n\n[gift]He was picking his nose.[/gift]"),
		16 => array('Antlers at Christmas', "[b]Did you know?[/b]\nBoth male and female reindeer grow antlers, but males usually shed theirs in early winter - so the reindeer pulling the sleigh are probably female!"),
		17 => array('Private care', "Why do you never see Santa in hospital?\n\n[gift]He has private elf care.[/gift]"),
		18 => array('Mince pies', "[b]Did you know?[/b]\nMince pies once really were made with minced meat. The sweet, fruity filling most of us know today developed over hundreds of years."),
		19 => array('Beach holiday', "What do you call a cat on the beach at Christmas?\n\n[gift]Sandy Claws.[/gift]"),
		20 => array('A gift from Norway', "[b]Did you know?[/b]\nEvery year since 1947, Norway has given London the Christmas tree that stands in Trafalgar Square, as thanks for Britain's support during the Second World War."),
		21 => array('Shortest day', "Today is around the winter solstice in the northern hemisphere - the shortest day of the year. From here on, the days start getting longer!"),
		22 => array('Christmas in space', "[b]Did you know?[/b]\nIn 1965 the Gemini 6 astronauts played Jingle Bells on a harmonica and bells - one of the first songs ever played in space."),
		23 => array('The best ingredient', "What's the best thing to put into a Christmas cake?\n\n[gift]Your teeth.[/gift]"),
		24 => array('Christmas Eve!', "It's Christmas Eve!\n\nLeave out a mince pie for Santa and a carrot for the reindeer, get some sleep, and see what's waiting in the morning."),
		25 => array('Merry Christmas!', "[b]Merry Christmas![/b]\n\nThank you for being part of our community this year. Have a wonderful day, wherever you are and whoever you're with."),
	);

	$rows = array();
	foreach ($doors as $day => $door)
		$rows[] = array(
			$day,
			$smcFunc['htmlspecialchars']($door[0], ENT_QUOTES),
			str_replace("\n", '<br>', $smcFunc['htmlspecialchars']($door[1], ENT_QUOTES)),
		);

	$smcFunc['db_insert']('ignore',
		'{db_prefix}yuletide_advent',
		array('day' => 'int', 'title' => 'string', 'body' => 'string'),
		$rows,
		array('day')
	);
}

if (SMF == 'SSI')
	echo 'Yuletide database changes are complete!';
