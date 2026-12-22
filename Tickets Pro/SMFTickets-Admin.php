<?php
/** Tickets Pro: settings. ISC licence. */
if (!defined('SMF')) die('No direct access');

function bst_admin() {
    global $context, $modSettings, $smcFunc, $sourcedir;
    isAllowedTo('admin_forum');
    bst_lang();
    bst_core();
    require_once $sourcedir . '/SMFTickets-Pages.php';
    bst_setup('admin', bst_t('admin_title'));
    array_pop($context['linktree']);
    $context['bst_depts'] = bst_departments();
    $context['bst_groups'] = bst_rows('SELECT id_group, group_name FROM {db_prefix}membergroups WHERE id_group > 1 AND id_group <> 3 AND min_posts = -1 ORDER BY group_name');
    $context['bst_all_groups'] = array_merge(array(array('id_group'=>0,'group_name'=>bst_t('regular_members'))), bst_rows('SELECT id_group, group_name FROM {db_prefix}membergroups WHERE id_group > 1 AND id_group <> 3 ORDER BY min_posts, group_name'));
    $context['bst_dept_counts'] = array_column(bst_rows('SELECT department, COUNT(*) AS n FROM {db_prefix}bst_tickets GROUP BY department'), 'n', 'department');
    $context['bst_settings'] = array('autoclose'=>(int)($modSettings['bst_autoclose_days'] ?? 0), 'reopen'=>!empty($modSettings['bst_member_reopen']), 'max_open'=>(int)($modSettings['bst_max_open'] ?? 0));
    $context['bst_saved'] = !empty($_SESSION['bst_saved']);
    unset($_SESSION['bst_saved']);
    $context['bst_errors'] = array();
    $context['bst_new_dept'] = array('id'=>0,'name'=>'','description'=>'','staff_groups'=>'','open_groups'=>'','categories'=>'','fields'=>'','canned'=>'');
    $context['bst_open_form'] = null;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;

    $errors = array();
    bst_check_session($errors);
    if (isset($_POST['bst_settings'])) {
        $days = (int)($_POST['autoclose'] ?? 0);
        $max = (int)($_POST['max_open'] ?? 0);
        $context['bst_settings'] = array('autoclose'=>$days, 'reopen'=>!empty($_POST['reopen']), 'max_open'=>$max);
        if ($days < 0 || $days > 365) $errors[] = bst_t('error_autoclose');
        if ($max < 0 || $max > 1000) $errors[] = bst_t('error_max_setting');
        if ($errors) { $context['bst_errors'] = $errors; return; }
        updateSettings(array('bst_autoclose_days'=>$days, 'bst_member_reopen'=>empty($_POST['reopen']) ? 0 : 1, 'bst_max_open'=>$max));
        bst_admin_done();
    }

    $id = (int)($_POST['department'] ?? 0);
    if ($id && !isset($context['bst_depts'][$id])) bst_fail('department');
    if ($id && isset($_POST['delete'])) {
        // Only empty departments can be deleted, so no ticket is ever orphaned.
        if (!empty($context['bst_dept_counts'][$id])) $errors[] = bst_t('error_dept_not_empty');
        if ($errors) { $context['bst_errors'] = $errors; return; }
        bst_run('DELETE FROM {db_prefix}bst_departments WHERE id={int:id}', array('id'=>$id));
        bst_save_staff_map();
        bst_admin_done();
    }

    $pick = function ($key, $allowed) {
        $chosen = array_map('intval', array_filter((array)($_POST[$key] ?? array()), 'is_scalar'));
        return implode(',', array_values(array_intersect(array_map('intval', array_column($allowed, 'id_group')), $chosen)));
    };
    $args = array(
        'name'=>bst_line('name', bst_t('department_name'), 80, $errors, true, 255),
        'description'=>bst_line('description', bst_t('dept_description'), 200, $errors, false, 255),
        'staff_groups'=>$pick('groups', $context['bst_groups']),
        'open_groups'=>empty($_POST['limit_open']) ? '' : $pick('open_groups', $context['bst_all_groups']),
    );
    if (!empty($_POST['limit_open']) && $args['open_groups'] === '') $errors[] = bst_t('error_open_groups');
    foreach (array('categories','fields') as $key) {
        $text = isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
        $lines = bst_lines($text);
        $label = bst_t('label_' . $key);
        if (count($lines) > 20) $errors[] = sprintf(bst_t('error_list_size'), $label, 20);
        foreach ($lines as $line) if (mb_strlen($line, 'UTF-8') > 80 || mb_strlen(bst_stored($line), 'UTF-8') > 255) { $errors[] = sprintf(bst_t('error_label_size'), $label, 80); break; }
        $args[$key] = implode("\n", $lines);
    }
    $args['canned'] = isset($_POST['canned']) && is_string($_POST['canned']) ? trim(str_replace("\r\n", "\n", $_POST['canned'])) : '';
    if (mb_strlen($args['canned'], 'UTF-8') > 20000) $errors[] = sprintf(bst_t('error_too_long'), bst_t('canned_admin'), 20000);
    if ($errors) {
        // Give the form back as it was typed.
        $context['bst_errors'] = $errors;
        $context['bst_open_form'] = $id;
        if ($id) $context['bst_depts'][$id] = array_merge($context['bst_depts'][$id], $args);
        else $context['bst_new_dept'] = array_merge($context['bst_new_dept'], $args);
        return;
    }
    if ($id) {
        $set = array();
        foreach (array_keys($args) as $key) $set[] = $key . '={string:' . $key . '}';
        bst_run('UPDATE {db_prefix}bst_departments SET ' . implode(', ', $set) . ' WHERE id={int:id}', $args + array('id'=>$id));
    } else $smcFunc['db_insert']('insert','{db_prefix}bst_departments',array_fill_keys(array_keys($args + array('staff_list'=>'')),'string'),array_values($args + array('staff_list'=>'')),array('id'));
    bst_save_staff_map();
    bst_admin_done();
}
function bst_admin_done() {
    $_SESSION['bst_saved'] = true;
    redirectexit('action=admin;area=bstickets');
}
