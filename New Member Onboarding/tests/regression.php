<?php
// Offline mocks; no live SMF database is used.
define('SMF',1);
$txt=[]; $modSettings=[]; $context=[]; $cache=[]; $records=[]; $queries=[]; $use_cache=true;
$users=[1=>['date_registered'=>10,'is_activated'=>1,'avatar'=>'','attached'=>0],2=>['date_registered'=>110,'is_activated'=>1,'avatar'=>'','attached'=>5],3=>['date_registered'=>120,'is_activated'=>1,'avatar'=>'','attached'=>0]];
$posts=[2=>true,3=>false]; $acks=[]; $schemas=[];
function loadLanguage($file) {global $txt; require __DIR__.'/../Themes/default/languages/NewMemberOnboarding.english.php';}
function cache_get_data($key,$ttl){global $cache,$use_cache;return $use_cache?($cache[$key]??null):null;}
function cache_put_data($key,$value,$ttl){global $cache,$use_cache;if($use_cache)$cache[$key]=$value;}
function call_integration_hook($hook,$params=[]){ }
function db_extend($type){if($type!=='packages')throw new Exception('wrong db extension');}
function updateSettings($values){global $modSettings;$modSettings=array_merge($modSettings,$values);}
function fatal_lang_error($key,$log){throw new RuntimeException($key);}
function allowedTo($permission,$boards){global $allowed,$moderated;return in_array($boards[0],($permission==='post_new'?$allowed:$moderated)??[]);}
function checkSession($type){global $session_checked;$session_checked=$type;}
$smcFunc=[
'htmlspecialchars'=>fn($s,$flags)=>htmlspecialchars($s,$flags,'UTF-8'),
'db_create_table'=>function($table,$cols,$idx,$params,$mode){global $schemas;$schemas[$table]=[$cols,$idx,$mode];return true;},
'db_query'=>function($id,$sql,$p=[]){global $queries,$users,$records,$posts,$acks,$board_visible,$revisions;$queries[]=$sql;$m=$p['member']??0;$r=$users[$m]??null;
 if(str_contains($sql,'completed_generation'))return (object)['rows'=>$r?[array_merge($r,['completed_generation'=>$records[$m]['complete']??null,'dismiss'=>null,'dismissed'=>isset($records[$m]['dismiss'])?$m:null])]:[]];
 if(str_contains($sql,'m.avatar')){if(!str_contains($sql,'a.id_msg = {int:zero}')||str_contains($sql,'attachment_type'))throw new Exception('avatar query wrong');return (object)['rows'=>$r?[$r]:[]];}
 if(str_contains($sql,'messages AS m')){if(!str_contains($sql,'t.approved = {int:approved}'))throw new Exception('topic approval missing');return (object)['rows'=>!empty($posts[$m])?[['id_msg'=>1]]:[]];}
 if(str_contains($sql,'FROM {db_prefix}bsno_rules_ack'))return (object)['rows'=>isset($revisions[$m][$p['revision']])?[[1]]:[]];
 if(str_contains($sql,'SELECT acknowledged'))return (object)['rows'=>isset($acks[$m]) && $acks[$m]>0 && $acks[$m]>=$p['updated']?[['acknowledged'=>$acks[$m]]]:[]];
 if(str_contains($sql,'SELECT id_topic'))return (object)['rows'=>[]];
 if(str_contains($sql,'SELECT b.id_board'))return (object)['rows'=>!empty($board_visible)?[['id_board'=>4]]:[]];
 throw new Exception('unexpected query '.$sql);},
'db_fetch_assoc'=>function($r){return array_shift($r->rows);},'db_num_rows'=>fn($r)=>count($r->rows),'db_free_result'=>fn($r)=>null,
'db_insert'=>function($mode,$table,$cols,$values,$keys){global $records,$acks,$revisions;if($table==='{db_prefix}bsno_rules_ack')$revisions[$values[0]][$values[1]]=true;elseif($table==='{db_prefix}bsno_state')$records[$values[0]][$values[1]]=$values[2];else $acks[$values[0]]=$values[1];},
];
require __DIR__.'/../Sources/NewMemberOnboarding.php';
$count=0;
function ok($cond,$label){global $count;if(!$cond)throw new Exception('FAILED: '.$label);$count++;echo "PASS $label\n";}
function next_request(){unset($GLOBALS['bsno_status'],$GLOBALS['bsno_progress']);}
require __DIR__.'/../install.php';
ok($modSettings['bsno_enabled']===0,'fresh disabled');
ok(count($schemas)===3 && $schemas['{db_prefix}bsno_state'][1][0]['columns']===['id_member','kind'],'portable table API and compound key');
$modSettings['bsno_enabled']=1;$modSettings['bsno_installed_at']=100;$modSettings['bsno_intro']=0;$modSettings['bsno_rules']=0;
require __DIR__.'/../install.php';ok($modSettings['bsno_enabled']===1 && $modSettings['bsno_installed_at']===100,'reinstall preserves settings');
ok(!BSNO_status(1)['show'] && count($queries)===1,'existing member excluded with one query');
$queries=[];ok(BSNO_status(2)['complete'] && isset($records[2]['complete']),'uploaded avatar and approved post complete persisted');
ok(count($queries)===3,'initial full progress calculation');
next_request();$queries=[];ok(BSNO_status(2)['complete'] && count($queries)===0,'cache hit zero queries');
$use_cache=false;next_request();ok(BSNO_status(2)['complete'] && count($queries)===1,'cache disabled one indexed status query');
ok(BSNO_status(2)['complete'] && count($queries)===1,'same request no repeated lookup');
$modSettings['bsno_rules']=1;$modSettings['bsno_rules_url']='?action=rules';$modSettings['bsno_rules_updated']=100;
next_request();ok(BSNO_status(2)['show'],'configuration change invalidates complete marker');
$acks[2]=100;BSNO_invalidate(2);ok(BSNO_status(2)['complete'],'valid acknowledgement completes');
$modSettings['bsno_rules_updated']=101;next_request();ok(BSNO_status(2)['show'],'rules reset invalidates acknowledgement and completion');
$user_info=['id'=>2];$_POST=['bsno_confirm_rules'=>'1','bsno_revision'=>BSNO_rules_revision()];
$old_revision=$_POST['bsno_revision'];
$modSettings['bsno_rules_revision']='changed-in-the-same-second';
try { BSNO_handle_ack(); throw new Exception('stale form accepted'); }
catch(RuntimeException $e){ok($e->getMessage()==='bsno_stale' && empty($revisions),'open form rejected after rules reset');}
unset($_POST['bsno_revision']);
try { BSNO_handle_ack(); throw new Exception('legacy form accepted'); }
catch(RuntimeException $e){ok($e->getMessage()==='bsno_stale','pre-upgrade form rejected');}
$_POST['bsno_revision']=BSNO_rules_revision();
BSNO_handle_ack();BSNO_handle_ack();ok(count($revisions[2])===1 && isset($revisions[2][BSNO_rules_revision()]) && $session_checked==='post','acknowledgement session check and revision-specific acknowledgement');
ok(BSNO_status(2)['complete'],'ack invalidates request cache');
BSNO_mark(3,'dismiss','');ok(BSNO_status(3)['dismissed']&&!BSNO_status(3)['show'],'dismiss persists');
$modSettings['bsno_generation']='changed';next_request();ok(BSNO_status(3)['dismissed'],'dismiss survives generation change');
unset($records[3]['dismiss']);BSNO_invalidate(3);ok(BSNO_status(3)['show'],'resume makes incomplete member eligible');
$context=['id_member'=>3];$user_info=['id'=>2];$areas=[];BSNO_profile_areas($areas);ok(empty($areas),'other member profile not exposed');
try{BSNO_profile_page();throw new Exception('privacy missing');}catch(RuntimeException $e){ok($e->getMessage()==='no_access','direct profile route denied');}
$user_info=['id'=>0];$areas=[];BSNO_profile_areas($areas);ok(empty($areas),'guest profile not exposed');
$user_info=['id'=>3];$scripturl='https://example.test/index.php';$context=['current_action'=>'onboarding','menu_buttons'=>['home'=>['active_button'=>true],'logout'=>[]]];BSNO_theme_context();ok(array_keys($context['menu_buttons'])===['home','bsno','logout'],'shortcut after Home');
ok($context['menu_buttons']['bsno']['active_button']&&!$context['menu_buttons']['home']['active_button'],'correct active button');
$user_info=['id'=>0];BSNO_theme_context();ok(!isset($context['menu_buttons']['bsno']),'cached legacy shortcut removed for guest');
$modSettings['bsno_intro_board']=4;$allowed=[5];$board_visible=true;ok(!BSNO_can_intro(),'posting permission required');$allowed=[4];$board_visible=false;ok(!BSNO_can_intro(),'board visibility required');$board_visible=true;ok(BSNO_can_intro(),'eligible introduction link');
$modSettings['bsno_intro']=1;$allowed=[];$moderated=[];$modSettings['postmod_active']=1;
BSNO_invalidate(3);ok(!BSNO_progress(3)['steps']['intro']['enabled'],'unavailable introduction excluded from total');
$moderated=[4];BSNO_invalidate(3);ok(BSNO_progress(3)['steps']['intro']['enabled'],'moderated topic submission qualifies');
$modSettings['recycle_enable']=1;$modSettings['recycle_board']=4;ok(!BSNO_can_intro(),'recycle board excluded');
$areas=['config'=>['areas'=>['modsettings'=>[]]]];BSNO_admin_areas($areas);ok(isset($areas['config']['areas']['modsettings']['subsections']['bsno']),'admin menu subsection');
BSNO_credits();ok(str_contains($context['credits_modifications'][0],'1.1.0'),'credits correct version');
require __DIR__.'/../Themes/default/NewMemberOnboarding.template.php';
$context['bsno_progress']=BSNO_progress(3);$context['bsno_member']=3;$context['session_var']='s';$context['session_id']='session';
ob_start();template_bsno_dashboard();$html=ob_get_clean();
ok(str_contains($html,'name="bsno_revision" value="'.BSNO_rules_revision().'"'),'rendered confirmation carries current revision');
$context['bsno_boards']=[4=>'Introductions'];ob_start();template_bsno_admin();$html=ob_get_clean();
ok(str_contains($html,'name="bsno_intro_board"') && str_contains($html,'integrate_bsno_acknowledged'),'admin settings render');
$modSettings=['bsno_enabled'=>1,'bsno_rules_url'=>'?action=help'];require __DIR__.'/../install.php';
ok($modSettings['bsno_include_existing']===1 && $modSettings['bsno_rules_url']==='?action=help','legacy upgrade retains original audience and URL');
$modSettings['bsno_rules_revision']='new';$modSettings['bsno_rules_updated']=10;$acks[3]=1000;
BSNO_invalidate(3);ok(!BSNO_progress(3)['done']['rules'],'legacy timestamps cannot satisfy a new revision');
foreach (['https://example.test/rules','http://example.test/','?action=rules','?topic=5.0'] as $u) ok(BSNO_valid_rules_url($u),'rules URL accepted: '.$u);
foreach (['javascript:alert(1)','JaVaScRiPt:alert(1)','data:text/html,x','//evil.test/','?','https:///nohost','https://example.test/a b',"https://example.test/\nx",'ftp://example.test/'] as $u) ok(!BSNO_valid_rules_url($u),'rules URL rejected: '.json_encode($u));
function isAllowedTo($p){}
function redirectexit($u=''){throw new RuntimeException('redirect');}
$before=$modSettings;$_POST=['bsno_save'=>'1','bsno_intro_board'=>'0','bsno_rules_url'=>'javascript:alert(document.cookie)'];
try{BSNO_admin();throw new Exception('unsafe URL saved');}catch(RuntimeException $e){ok($e->getMessage()==='bsno_invalid_url' && $modSettings===$before,'admin rejects unsafe rules URL without saving');}
$_POST['bsno_rules_url']='?action=rules';
try{BSNO_admin();}catch(RuntimeException $e){ok($e->getMessage()==='redirect' && $modSettings['bsno_rules_url']==='?action=rules','admin saves safe rules URL');}
BSNO_credits();ok(str_contains(end($context['credits_modifications']),'<a href="https://boredskull.net">BoredSkull</a> &copy; 2026'),'credits use house style');
echo "$count assertions passed\n";
