<?php
/** Package Manager Enhancements: remove the remembered archive details from SMF's cache folder. */
if (!defined('SMF')) die('No direct access');
global $cachedir;
if (!empty($cachedir) && is_file($cachedir . '/bspm_packages.php')) @unlink($cachedir . '/bspm_packages.php');
