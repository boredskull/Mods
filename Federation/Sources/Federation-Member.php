<?php
/** Federation 1.1.0: a member's federated identity page. Copyright (c) 2026 BoredSkull. ISC licence. */
if (!defined('SMF')) die('No direct access');
require_once(__DIR__ . '/Federation-Lib.php');

function federation_member_page($memID)
{
    global $user_info, $modSettings, $smcFunc, $context, $txt, $scripturl, $sourcedir;
    if (empty($user_info['id']) || $memID !== (int) $user_info['id'] || empty($modSettings['federation_enabled']) || empty($modSettings['federation_allow_members']))
        fatal_lang_error('no_access', false);
    loadLanguage('Federation'); loadTemplate('Federation');
    loadCSSFile('federation.css', array('default_theme' => true, 'minimize' => false, 'seed' => FEDERATION_VERSION), 'federation_css');
    $context['federation_member_error']=''; $context['federation_member_message']='';
    if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['federation_action'])) {
        checkSession('post'); validateToken('federation_member');
        require_once($sourcedir . '/Federation-Protocol.php');
        try {
            $action = (string) $_POST['federation_action'];
            if ($action==='enable') {
                federation_enable_actor('member',$memID); $context['federation_member_message']=$txt['federation_ui_federated_identity_enabled'];
            } elseif ($action==='disable') {
                $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_actors SET enabled = {int:off} WHERE actor_type = {string:kind} AND id_local = {int:id}',
                    array('off'=>0,'kind'=>'member','id'=>$memID));
                $context['federation_member_message']=$txt['federation_ui_federated_identity_disabled'];
            } elseif ($action==='follow') {
                $local=federation_actor_row('member',$memID);
                if (!$local) throw new RuntimeException($txt['federation_ui_enable_your_federated_identity_first']);
                $target=trim(isset($_POST['remote_url'])?(string)$_POST['remote_url']:'');
                federation_follow_remote($local,$target); $context['federation_member_message']=$txt['federation_ui_follow_request_queued'];
            } elseif ($action==='remove_follower') {
                $local=federation_actor_row('member',$memID);
                $target=isset($_POST['remote_url']) && is_string($_POST['remote_url']) ? $_POST['remote_url'] : '';
                if (!$local || !$target) throw new RuntimeException($txt['federation_ui_invalid_follower']);
                $smcFunc['db_query']('', 'DELETE FROM {db_prefix}federation_followers WHERE id_actor = {int:id} AND remote_actor = {string:actor}', array('id'=>(int)$local['id_actor'],'actor'=>$target));
                $smcFunc['db_query']('', 'UPDATE {db_prefix}federation_inbox SET status = {string:rejected} WHERE id_actor = {int:id} AND remote_actor = {string:actor} AND activity_type = {string:type} AND status = {string:pending}', array('id'=>(int)$local['id_actor'],'actor'=>$target,'type'=>'Follow','rejected'=>'rejected','pending'=>'pending'));
                $context['federation_member_message']=$txt['federation_ui_follower_removed'];
            } elseif ($action==='unfollow') {
                $local=federation_actor_row('member',$memID);
                $target=isset($_POST['remote_url'])?(string)$_POST['remote_url']:'';
                if ($local) federation_unfollow_remote($local,$target);
                $context['federation_member_message']=$txt['federation_ui_unfollow_queued'];
            } else throw new RuntimeException($txt['federation_ui_unknown_operation']);
        } catch(Exception $e) { $context['federation_member_error']=$e->getMessage(); }
    }
    $context['federation_member_actor']=federation_actor_row('member',$memID);
    $context['federation_member_follows']=array();
    $context['federation_member_followers']=array();
    if ($context['federation_member_actor']) {
        $q=$smcFunc['db_query']('', 'SELECT remote_actor, status FROM {db_prefix}federation_following WHERE id_actor = {int:id} LIMIT 100',
            array('id'=>(int)$context['federation_member_actor']['id_actor']));
        while ($r=$smcFunc['db_fetch_assoc']($q)) $context['federation_member_follows'][]=$r;
        $smcFunc['db_free_result']($q);
        $q=$smcFunc['db_query']('', 'SELECT remote_actor FROM {db_prefix}federation_followers WHERE id_actor = {int:id} AND status = {string:active} ORDER BY id_follower LIMIT 500', array('id'=>(int)$context['federation_member_actor']['id_actor'],'active'=>'active'));
        while ($r=$smcFunc['db_fetch_assoc']($q)) $context['federation_member_followers'][]=$r;
        $smcFunc['db_free_result']($q);
    }
    $context['federation_profile_post']=$scripturl.'?action=profile;area=federation;u='.$memID;
    $context['page_title']=$txt['federation_profile'];
    createToken('federation_member');
    $context['sub_template']='federation_profile';
}
