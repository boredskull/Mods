<?php
/** BoredSkull Topic Forms 1.2.0 - ISC licence. SMF 2.1.x. The Topic Forms page in Modification Settings. */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/TopicForms-Shared.php');

/** Single-line admin text: control characters become spaces. Output is always escaped, so no tag stripping. */
function BSTF_line($value) {
    $value = preg_replace('/[\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', (string) $value);
    return trim(is_string($value) ? $value : '');
}
function BSTF_admin(&$subActions) {
    // ModifyModSettings() builds tab_data after this hook, so the tab
    // description is set in BSTF_admin_page() instead.
    $subActions['bstf'] = 'BSTF_admin_page';
}
function BSTF_clean_fields($raw, &$rowKeys = null, &$noChoices = false) {
    $fields = array(); $keys = array(); $rowKeys = array();
    if (!is_array($raw)) return $fields;
    foreach (array_slice($raw, 0, 20, true) as $rowIndex => $row) {
        if (!is_array($row)) continue;
        $label = BSTF_line($row['label'] ?? '');
        if ($label === '') continue;
        $label = BSTF_cut($label, 100);
        $type = (string) ($row['type'] ?? 'text');
        if (!in_array($type, array('text','textarea','select','number','checkbox'), true)) $type = 'text';
        $key = strtolower(preg_replace('/[^a-z0-9_]+/i', '_', trim((string) ($row['key'] ?? ''))));
        if ($key === '') $key = 'field_' . bin2hex(random_bytes(8));
        $key = substr($key, 0, 40);
        // Allocate a unique key even when pre-existing names end in numeric suffixes.
        $base = $key; $suffix = 2;
        while (isset($keys[$key])) {
            $tail = '_' . $suffix++;
            $key = substr($base, 0, 40 - strlen($tail)) . $tail;
        }
        $keys[$key] = true;
        $options = array();
        if ($type === 'select') {
            foreach (preg_split('/\r?\n|\|/', (string) ($row['options'] ?? '')) as $value) {
                $value = BSTF_line($value);
                if ($value !== '') $options[] = BSTF_cut($value, 90);
            }
            $options = array_slice(array_values(array_unique($options)), 0, 30);
            if (!$options) { $noChoices = true; continue; }
        }
        $rowKeys[(string)$rowIndex] = $key;
        $fields[] = array('key'=>$key,'label'=>$label,'type'=>$type,'required'=>!empty($row['required']),'options'=>$options);
    }
    return $fields;
}
/** Remember which boards have a live form, so posting elsewhere needs no query. */
function BSTF_remember_boards() {
    global $smcFunc;
    $r = $smcFunc['db_query']('', 'SELECT id_board FROM {db_prefix}bstf_forms WHERE enabled={int:on} ORDER BY id_board', array('on'=>1));
    $live = array();
    while ($row = $smcFunc['db_fetch_assoc']($r)) $live[] = (int) $row['id_board'];
    $smcFunc['db_free_result']($r);
    updateSettings(array('bstf_boards' => $live ? implode(',', $live) : 'none'));
}
function BSTF_admin_page() {
    global $context, $smcFunc, $scripturl, $txt;
    isAllowedTo('admin_forum'); BSTF_lang();
    if (!empty($context['admin_menu_name']))
        $context[$context['admin_menu_name']]['tab_data']['tabs']['bstf'] = array('description' => $txt['bstf_admin_desc']);
    $r = $smcFunc['db_query']('', 'SELECT b.id_board, b.name, f.id_board AS assigned FROM {db_prefix}boards AS b LEFT JOIN {db_prefix}bstf_forms AS f ON (f.id_board=b.id_board) WHERE redirect={string:empty} ORDER BY board_order', array('empty'=>''));
    $boards = array();
    $available = array();
    while ($row=$smcFunc['db_fetch_assoc']($r)) {
        $boards[(int)$row['id_board']]=$row['name'];
        if ($row['assigned'] === null) $available[(int)$row['id_board']]=$row['name'];
    }
    $smcFunc['db_free_result']($r);
    $board = (int) ($_POST['bstf_board'] ?? $_GET['bstf_board'] ?? $_GET['board'] ?? key($boards));
    if ($board && !isset($boards[$board])) fatal_lang_error('bstf_invalid_board', false);
    $form = BSTF_form($board);
    $revision = hash('sha256', json_encode($form));
    if (isset($_POST['bstf_action'])) {
        checkSession('post');
        if (!isset($boards[$board])) fatal_lang_error('bstf_invalid_board', false);
        if (($_POST['revision'] ?? '') !== $revision) fatal_lang_error('bstf_stale_admin', false);
        $action = $_POST['bstf_action'];
        if ($action === 'move') {
            $target = (int) ($_POST['target'] ?? 0);
            if (!$form || !isset($available[$target]) || $target === $board) fatal_lang_error('bstf_invalid_move', false);
            // A single primary-key update transfers ownership, including disabled forms.
            $smcFunc['db_query']('', 'UPDATE {db_prefix}bstf_forms SET id_board={int:target} WHERE id_board={int:board}',
                array('target'=>$target, 'board'=>$board));
            BSTF_remember_boards();
            redirectexit('action=admin;area=modsettings;sa=bstf;bstf_board='.$target.';done=move');
        }
        $fields = BSTF_clean_fields($_POST['bstf_fields'] ?? array(), $rowKeys, $noChoices);
        if ($noChoices) fatal_lang_error('bstf_need_choices', false);
        $selected = $_POST['bstf_prefix_row'] ?? '';
        $prefix = is_string($selected) && $selected !== '' ? ($rowKeys[$selected] ?? '') : '';
        $prefixKeys = array();
        foreach ($fields as $f) if ($f['type']==='select') $prefixKeys[]=$f['key'];
        if (!in_array($prefix, $prefixKeys, true)) $prefix = '';
        $title = BSTF_cut(BSTF_line($_POST['bstf_title'] ?? ''),120);
        if ($title === '') $title = $txt['bstf_default_title'];
        $description = (string) ($_POST['bstf_description'] ?? '');
        $description = preg_replace('/\r\n?/', "\n", $description);
        $description = BSTF_cut(trim((string) preg_replace('/[^\P{Cc}\n\t]+/u', '', $description)),4000);
        $only = (int) !empty($_POST['bstf_only']);
        $enabled = (int) !empty($_POST['bstf_enabled']);
        if (($enabled || $action === 'layout') && !$fields) fatal_lang_error('bstf_need_fields', false);
        if ($action === 'layout') {
            $name = BSTF_cut(BSTF_line($_POST['layout_name'] ?? ''), 100);
            if ($name === '') fatal_lang_error('bstf_need_name', false);
            $definition = array('title'=>$title, 'description'=>$description, 'fields'=>$fields, 'form_only'=>$only, 'prefix_key'=>$prefix);
            $smcFunc['db_insert']('replace','{db_prefix}bstf_layouts',
                array('layout_key'=>'string-64','name'=>'string-100','definition'=>'string'),
                array(hash('sha256',$name), $name, json_encode($definition, JSON_UNESCAPED_UNICODE)), array('layout_key'));
            redirectexit('action=admin;area=modsettings;sa=bstf;bstf_board='.$board.';layout='.hash('sha256',$name).';done=layout;active='.$enabled);
        }
        if ($action !== 'save') fatal_lang_error('bstf_invalid_board', false);
        $smcFunc['db_insert']('replace','{db_prefix}bstf_forms',
            array('id_board'=>'int','title'=>'string-120','description'=>'string-4000','fields_json'=>'string','enabled'=>'int','prefix_key'=>'string-40','form_only'=>'int'),
            array($board,$title,$description,json_encode($fields, JSON_UNESCAPED_UNICODE),$enabled,$prefix,$only),array('id_board'));
        BSTF_remember_boards();
        redirectexit('action=admin;area=modsettings;sa=bstf;bstf_board='.$board.';done=save');
    }
    $context['bstf_available'] = $available;
    $context['bstf_assigned'] = (bool) $form;
    $context['bstf_revision'] = $revision;
    $context['bstf_layouts'] = array();
    $r = $smcFunc['db_query']('', 'SELECT layout_key, name FROM {db_prefix}bstf_layouts ORDER BY name', array());
    while ($row = $smcFunc['db_fetch_assoc']($r)) $context['bstf_layouts'][$row['layout_key']] = BSTF_emoji($row['name']);
    $smcFunc['db_free_result']($r);
    $layout = (string) ($_GET['layout'] ?? '');
    if (isset($context['bstf_layouts'][$layout])) {
        $r = $smcFunc['db_query']('', 'SELECT definition FROM {db_prefix}bstf_layouts WHERE layout_key={string:key}', array('key'=>$layout));
        $row = $smcFunc['db_fetch_assoc']($r);
        $smcFunc['db_free_result']($r);
        if ($row) {
            $enabled = $form['enabled'] ?? 0;
            $form = json_decode(BSTF_emoji($row['definition']), true);
            $form['enabled'] = isset($_GET['active']) ? (int) !empty($_GET['active']) : $enabled;
            $context['bstf_loaded'] = $context['bstf_layouts'][$layout];
        }
    }
    $context['bstf_boards'] = $boards;
    $context['bstf_board'] = $board;
    $context['bstf_form'] = $form;
    $context['bstf_post_url'] = $scripturl.'?action=admin;area=modsettings;sa=bstf';
    $context['page_title'] = $txt['bstf'];
    loadCSSFile('TopicForms-Admin.css', array('default_theme'=>true, 'minimize'=>false));
    loadJavaScriptFile('TopicForms.js', array('default_theme'=>true, 'defer'=>true, 'minimize'=>false));
    loadTemplate('TopicFormsAdmin'); $context['sub_template'] = 'bstf_admin';
}
