<?php
// SPDX-License-Identifier: ISC
if (!defined('SMF'))
	exit;
// 1.0.1 could publish without rewriting. Preserve only already-clean routes.
$settingsToSave = array();
foreach (array('board', 'topic', 'extension') as $kind)
{
	$key = $kind === 'extension' ? 'bsf_extensions' : 'bsf_' . $kind;
	$settingsToSave[$key] = !empty($modSettings[$key]) && !empty($modSettings['bsf_clean_' . $kind]) ? 1 : 0;
}
updateSettings($settingsToSave);
