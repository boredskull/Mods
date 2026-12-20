<?php
/**
 * Topic Tags & Prefixes - SMF 2.1.x
 * The admin menu entry and the line on the credits page.
 * (c) 2026 BoredSkull. ISC License.
 * @version 1.1.0
 */
if (!defined('SMF'))
    die('No direct access');

function tp_admin_areas(&$areas)
{
    global $txt;
    loadLanguage('TopicTags');
    $areas['config']['areas']['topiclabels'] = array(
        'label' => $txt['tp_title'],
        'file' => 'TopicTags-Admin.php',
        'function' => 'tp_admin',
        'icon' => 'features',
        'permission' => array('admin_forum'),
    );
}

function tp_credits()
{
    global $context, $txt;
    loadLanguage('TopicTags');
    $context['copyrights']['mods'][] = sprintf($txt['tp_credits'], $txt['tp_by']);
}
