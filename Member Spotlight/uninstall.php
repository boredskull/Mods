<?php
if (!defined('SMF')) die('No direct access');
// Preserve history and opt-out preferences during an upgrade or reinstall. Only what can be worked out again goes.
updateSettings(array('bsms_chosen'=>null,'bsms_clear'=>null));
