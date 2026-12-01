<?php
if (!defined('SMF')) die('No direct access');
global $smcFunc,$modSettings;
$smcFunc['db_query']('', 'CREATE TABLE IF NOT EXISTS {db_prefix}bsms_history (id_history int unsigned NOT NULL AUTO_INCREMENT, period_key varchar(16) NOT NULL, id_member mediumint unsigned NOT NULL, selected_at int unsigned NOT NULL, method varchar(16) NOT NULL, PRIMARY KEY (id_history), UNIQUE KEY period_key (period_key), KEY member (id_member)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',array());
$smcFunc['db_query']('', 'CREATE TABLE IF NOT EXISTS {db_prefix}bsms_optouts (id_member mediumint unsigned NOT NULL, opted_at int unsigned NOT NULL, PRIMARY KEY (id_member)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',array());
$defaults=array('bsms_enabled'=>0,'bsms_show_index'=>1,'bsms_period'=>'weekly','bsms_mode'=>'manual','bsms_weekly_enabled'=>1,'bsms_monthly_enabled'=>1,'bsms_mode_weekly'=>'manual','bsms_mode_monthly'=>'manual');
$updates=array();foreach($defaults as $k=>$v) if(!isset($modSettings[$k]))$updates[$k]=$v;
if($updates) updateSettings($updates);

// Append-only selection audit; preserve existing current periods when upgrading.
$smcFunc['db_query']('', 'CREATE TABLE IF NOT EXISTS {db_prefix}bsms_selection_audit (id_audit int unsigned NOT NULL AUTO_INCREMENT, period_key varchar(16) NOT NULL, previous_member mediumint unsigned NOT NULL DEFAULT 0, id_member mediumint unsigned NOT NULL, selected_at int unsigned NOT NULL, method varchar(16) NOT NULL, PRIMARY KEY (id_audit), KEY member (id_member), KEY period (period_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4', array());
$smcFunc['db_query']('', 'INSERT INTO {db_prefix}bsms_selection_audit (period_key,previous_member,id_member,selected_at,method) SELECT h.period_key,0,h.id_member,h.selected_at,h.method FROM {db_prefix}bsms_history AS h WHERE NOT EXISTS (SELECT 1 FROM {db_prefix}bsms_selection_audit AS a WHERE a.period_key=h.period_key)',array());

// Optional public recognition message, keyed to the spotlight period.
$smcFunc['db_query']('', 'CREATE TABLE IF NOT EXISTS {db_prefix}bsms_reasons (period_key varchar(16) NOT NULL, reason varchar(500) NOT NULL, PRIMARY KEY (period_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',array());

// Trust Levels rewards are recorded once per member per award period.
$smcFunc['db_query']('', 'CREATE TABLE IF NOT EXISTS {db_prefix}bsms_trust_awards (period_key varchar(16) NOT NULL, id_member mediumint unsigned NOT NULL, awarded_at int unsigned NOT NULL, old_level tinyint unsigned NOT NULL, new_level tinyint unsigned NOT NULL, PRIMARY KEY (period_key,id_member)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',array());
