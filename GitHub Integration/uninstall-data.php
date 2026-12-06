<?php
if (!defined('SMF')) die('SMF only');
global $smcFunc;
db_extend('packages');
foreach(array('bsgi_snapshots','bsgi_gate','bsgi_deliveries','bsgi_posts') as $table) $smcFunc['db_drop_table']('{db_prefix}'.$table);
updateSettings(array('bsgi_board'=>null,'bsgi_enabled'=>null,'bsgi_show_issues'=>null,'bsgi_show_prs'=>null,'bsgi_repos'=>null,'bsgi_secret'=>null,'bsgi_secret_encrypted'=>null,'bsgi_feed_seed_before'=>null));
