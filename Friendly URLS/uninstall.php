<?php
// SPDX-License-Identifier: ISC
if (!defined('SMF'))
	exit;
if (!function_exists('bsfSyncRewrite'))
	require_once(__DIR__ . '/FriendlyURLsRewrite.php');
$ruleState = bsfSyncRewrite(true);
if ($ruleState !== 'ok')
{
	loadLanguage('FriendlyURLs');
	fatal_lang_error('bsf_state_' . $ruleState, false);
}
updateSettings(array('bsf_clean_board' => 0, 'bsf_clean_topic' => 0, 'bsf_clean_extension' => 0, 'bsf_board' => 0, 'bsf_topic' => 0, 'bsf_members' => 0, 'bsf_pages' => 0, 'bsf_extensions' => 0, 'bsf_force' => 0, 'bsf_legacy_count' => 0));
unset($_SESSION['bsf_checked'], $_SESSION['bsf_nonce']);
