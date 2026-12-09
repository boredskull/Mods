<?php
/** BoredSkull Sign-in & Passkeys: uninstall. Linked accounts and passkeys are kept for a reinstall. */
if (!defined('SMF')) die('No direct access');
updateSettings(array('bssl_enabled' => 0));
