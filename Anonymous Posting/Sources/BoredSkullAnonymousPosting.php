<?php
/**
 * BoredSkull Anonymous Posting for SMF 2.1.x: the address of the reveal page, and permissions guests can never have
 * @version 1.1.0
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');
if (!defined('BSAP_VERSION')) define('BSAP_VERSION', '1.1.0');

function BSAP_actions(&$actions) { $actions['bsapreveal']=array('BoredSkullAnonymousPosting-Admin.php','BSAP_reveal'); }
function BSAP_illegal_guest_permissions() {
    global $context;
    $context['non_guest_permissions'] = array_merge($context['non_guest_permissions'] ?? array(), array('bsap_use','bsap_reveal'));
}
