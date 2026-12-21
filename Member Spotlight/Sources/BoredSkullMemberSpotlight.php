<?php
/** BoredSkull Member Spotlight 1.2.0 | ISC licence
 * Its page's address. Everything else loads when it's used. */
if (!defined('SMF')) die('No direct access');

function BSMS_actions(&$actions) { $actions['spotlight'] = array('BoredSkullMemberSpotlight-Pages.php', 'BSMS_public'); }
