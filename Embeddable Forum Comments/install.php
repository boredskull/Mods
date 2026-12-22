<?php
if (!defined('SMF')) die('No direct access');
// Everything runs inside a function, because the installer shares its variables with SMF.
(function () {
global $smcFunc,$modSettings;
db_extend('packages');
$is_new=!isset($modSettings['bsec_strip_tracking']) && !isset($modSettings['bsec_domains']);
// Portable SMF schema API (1.1.0). Existing 1.0.x tables are kept as they are.
$smcFunc['db_create_table']('{db_prefix}bsec_pages', array(
 array('name'=>'id_page','type'=>'int','unsigned'=>true,'auto'=>true),
 array('name'=>'page_url','type'=>'varchar','size'=>1800,'not_null'=>true,'default'=>''),
 array('name'=>'url_sha256','type'=>'char','size'=>64,'not_null'=>true,'default'=>''),
 array('name'=>'page_title','type'=>'varchar','size'=>1000,'not_null'=>true,'default'=>''),
 array('name'=>'id_topic','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'id_board','type'=>'smallint','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'created_at','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
), array(
 array('type'=>'primary','columns'=>array('id_page')),
 array('type'=>'unique','name'=>'url_sha256','columns'=>array('url_sha256')),
 array('type'=>'unique','name'=>'topic','columns'=>array('id_topic')),
), array('engine'=>'InnoDB'), 'ignore');
$smcFunc['db_create_table']('{db_prefix}bsec_claims', array(
 array('name'=>'url_sha256','type'=>'char','size'=>64,'not_null'=>true,'default'=>''),
 array('name'=>'claimed_at','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
), array(array('type'=>'primary','columns'=>array('url_sha256'))), array('engine'=>'InnoDB'), 'ignore');

// Pages that asked for comments but have no topic yet (1.2.0).
$smcFunc['db_create_table']('{db_prefix}bsec_queue', array(
 array('name'=>'url_sha256','type'=>'char','size'=>64,'not_null'=>true,'default'=>''),
 array('name'=>'page_url','type'=>'varchar','size'=>1800,'not_null'=>true,'default'=>''),
 array('name'=>'queued_at','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'status','type'=>'tinyint','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'note','type'=>'varchar','size'=>40,'not_null'=>true,'default'=>''),
), array(array('type'=>'primary','columns'=>array('url_sha256')), array('type'=>'index','name'=>'queued_at','columns'=>array('queued_at'))), array('engine'=>'InnoDB'), 'ignore');
if (!$is_new) {
 // Emoji are stored as codes on MySQL, so titles need more room than the limit on the form.
 $smcFunc['db_change_column']('{db_prefix}bsec_pages','page_title',array('name'=>'page_title','type'=>'varchar','size'=>1000,'not_null'=>true,'default'=>''));
 // Pages whose topic was deleted could never have a new one.
 $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsec_pages WHERE id_topic NOT IN (SELECT id_topic FROM {db_prefix}topics)',array());
 $smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsec_claims WHERE url_sha256 NOT IN (SELECT url_sha256 FROM {db_prefix}bsec_pages) AND claimed_at < {int:old}',array('old'=>time()-900));
}

$defaults=array('bsec_auto'=>0,'bsec_avatars'=>1,'bsec_domains'=>'','bsec_publish_enabled'=>0,'bsec_publish_board'=>0,'bsec_publish_member'=>0,'bsec_strip_tracking'=>1);
$updates=array(); foreach($defaults as $key=>$value) if(!isset($modSettings[$key])) $updates[$key]=$value;
if ($updates) updateSettings($updates);

// Version 1.0.1 kept the signing secret readable. Encrypt it, then really delete it. The mod's own files
// aren't used for this, because during an upgrade the old version of them is still in memory.
$q=$smcFunc['db_query']('', 'SELECT value FROM {db_prefix}settings WHERE variable={string:key}',array('key'=>'bsec_publish_secret'));
$plain=$smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
if ($plain) {
 if ($plain['value']!=='' && empty($modSettings['bsec_publish_secret_encrypted'])) {
  $iv=random_bytes(12); $tag='';
  $cipher=function_exists('openssl_encrypt') ? openssl_encrypt($plain['value'],'aes-256-gcm',hash('sha256','bsec-publisher-v1|'.get_auth_secret(),true),OPENSSL_RAW_DATA,$iv,$tag,'bsec-publisher') : false;
  updateSettings($cipher===false ? array('bsec_publish_enabled'=>0) : array('bsec_publish_secret_encrypted'=>'g1:'.base64_encode($iv.$tag.$cipher)));
 }
 $smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable={string:key}',array('key'=>'bsec_publish_secret'));
 unset($modSettings['bsec_publish_secret']);
 updateSettings(array('settings_updated'=>time()));
}
})();
