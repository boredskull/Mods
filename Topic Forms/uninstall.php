<?php
/** Forms and layouts stay unless SMF's own data-removal box is ticked; the remembered board list is rebuilt on install. */
if (!defined('SMF')) die('SMF only');
updateSettings(array('bstf_boards' => null));
