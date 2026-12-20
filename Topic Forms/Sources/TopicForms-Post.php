<?php
/** BoredSkull Topic Forms 1.2.0 - ISC licence. SMF 2.1.x. Showing and checking the form on a new topic. */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/TopicForms-Shared.php');

/** Fingerprint the active definition; users must refresh if it changes mid-composition. */
function BSTF_version($form) {
    return hash('sha256', json_encode(array(
        (int) $form['id_board'], (int) $form['enabled'], (int) $form['form_only'],
        $form['fields'], (string) $form['prefix_key']
    ), JSON_UNESCAPED_UNICODE));
}
/** Add the form to the new-topic page. */
function BSTF_show() {
    global $board, $context, $txt;
    $form = BSTF_form((int) $board);
    if (!$form || empty($form['enabled']) || empty($form['fields'])) return;
    BSTF_lang();
    // Its own small file, so the theme's combined stylesheet stays the one already in the browser's cache.
    loadCSSFile('TopicForms.css', array('default_theme'=>true, 'minimize'=>false));
    // The rendered form belongs to this board. SMF 2.1's "Post in board" selector
    // would let the topic be submitted to a board with a different (or no) form.
    unset($context['posting_fields']['board']);
    $values = is_array($_POST['bstf'] ?? null) ? $_POST['bstf'] : array();
    $html = '<fieldset id="bstf_fields" class="roundframe"><legend><strong>'.htmlspecialchars($form['title'], ENT_QUOTES, 'UTF-8').'</strong></legend>';
    if ($form['description'] !== '') $html .= '<p class="bstf_intro">'.htmlspecialchars($form['description'], ENT_QUOTES, 'UTF-8').'</p>';
    $html .= '<input type="hidden" name="bstf_version" value="'.BSTF_version($form).'">';
    foreach ($form['fields'] as $f) {
        $key=$f['key']; $val=is_scalar($values[$key] ?? null) ? (string)$values[$key] : '';
        $a=' name="bstf['.htmlspecialchars($key,ENT_QUOTES,'UTF-8').']" id="bstf_'.htmlspecialchars($key,ENT_QUOTES,'UTF-8').'"';
        $req = $f['required'] ? ' required' : '';
        $html .= '<div class="bstf_field"><label for="bstf_'.htmlspecialchars($key, ENT_QUOTES, 'UTF-8').'"><strong>'.htmlspecialchars($f['label'], ENT_QUOTES, 'UTF-8').($f['required']?' *':'').'</strong></label> ';
        if ($f['type']==='textarea') $html.='<textarea'.$a.$req.' maxlength="4000" rows="4">'.htmlspecialchars($val, ENT_QUOTES, 'UTF-8').'</textarea>';
        elseif ($f['type']==='select') {
            $html.='<select'.$a.$req.'><option value="">'.htmlspecialchars($txt['bstf_select'], ENT_QUOTES, 'UTF-8').'</option>';
            foreach ($f['options'] as $op) $html.='<option value="'.htmlspecialchars($op, ENT_QUOTES, 'UTF-8').'"'.($op===$val?' selected':'').'>'.htmlspecialchars($op, ENT_QUOTES, 'UTF-8').'</option>';
            $html.='</select>';
        } elseif ($f['type']==='checkbox') $html.='<input type="checkbox" value="1"'.$a.($val==='1'?' checked':'').($f['required']?' required':'').'>';
        elseif ($f['type']==='number') $html.='<input type="number" step="any"'.$a.$req.' value="'.htmlspecialchars($val,ENT_QUOTES,'UTF-8').'">';
        else $html.='<input type="text"'.$a.$req.' maxlength="4000" value="'.htmlspecialchars($val,ENT_QUOTES,'UTF-8').'">';
        $html.='</div>';
    }
    $html.='</fieldset>';
    if (!empty($form['form_only']) && !isset($_REQUEST['xml'])) {
        loadTemplate('TopicForms');
        $context['sub_template'] = 'bstf_compose';
        $context['bstf_html'] = $html;
        // This page has no message editor, so it doesn't need the editor's files.
        add_integration_function('integrate_pre_css_output', 'BSTF_trim_css', false);
        add_integration_function('integrate_pre_javascript_output', 'BSTF_trim_js', false);
        unset($context['posting_fields']['icon']);
        return;
    }
    // Draft saves are allowed without complete answers server-side; stop the
    // browser's required-field validation from blocking the Save draft button.
    addInlineJavaScript('
    document.querySelectorAll(\'#postmodify [name="save_draft"]\').forEach(function (b) { b.formNoValidate = true; });', true);
    $context['posting_fields']['bstf'] = array(
        'label' => array('html' => '<strong>'.htmlspecialchars($form['title'],ENT_QUOTES,'UTF-8').'</strong>'),
        'input' => array('html' => $html),
    );
}
/** Form-only page: leave out the stylesheets of the message editor and its upload area. */
function BSTF_trim_css() {
    global $context;
    foreach (array('smf_jquery_sceditor', 'smf_jquery_sceditor_theme', 'smf_attachments', 'smf_bbm_editor') as $id)
        unset($context['css_files'][$id . '_css']);
}
/**
 * Form-only page: leave out the scripts for the message editor, its upload area,
 * drafts, quoting and mentions. Runs as SMF writes the page, after every mod.
 */
function BSTF_trim_js() {
    global $context;
    static $done = false;
    if ($done) return;
    $done = true;
    // Settings for Advanced BBCode & Editor Manager's toolbar.
    foreach ($context['javascript_inline']['standard'] ?? array() as $index => $script)
        if (strpos(ltrim($script), 'var bbmConfig = ') === 0) unset($context['javascript_inline']['standard'][$index]);
    // SMF's own start-up code for parts that aren't on this page.
    foreach ($context['javascript_inline']['defer'] ?? array() as $index => $script)
        if (preg_match('/^\s*(?:\$\(function\s*\(\)\s*\{\s*smf_fileUpload\s*\(|\$\.sceditor\.locale\[|\$\("#post_attachments_area #postAttachment"\)\.remove\(\);\s*$)/', $script))
            unset($context['javascript_inline']['defer'][$index]);
    foreach (array('smf_dropzone', 'smf_fileUpload', 'smf_drafts', 'smf_quotedText', 'smf_spellcheck', 'smf_bbm_editor') as $id)
        unset($context['javascript_files'][$id . '_js']);
    // Another mod may have added something of its own that needs the editor or mentions scripts.
    $editor = array('smf_editor_js', 'smf_sceditor_bbcode_js', 'smf_sceditor_smf_js', 'smf_caret_js', 'smf_atwho_js', 'smf_mentions_js');
    foreach (array_merge($context['javascript_inline']['defer'] ?? array(), $context['javascript_inline']['standard'] ?? array()) as $script)
        if (preg_match('/sceditor|atwho|caret\(/i', $script)) return;
    foreach ($context['javascript_files'] as $id => $file)
        if (!in_array($id, $editor, true) && preg_match('/editor|atwho/i', $id . ' ' . ($file['fileName'] ?? ''))) return;
    foreach ($editor as $id) unset($context['javascript_files'][$id]);
}
/** Put a stand-in message in place when the form supplies the whole topic. */
function BSTF_start() {
    global $board, $txt, $modSettings;
    if (isset($_REQUEST['preview']) || (!empty($modSettings['drafts_post_enabled']) && isset($_POST['save_draft']))) return;
    $form = BSTF_form((int) $board);
    if (!$form || empty($form['enabled']) || empty($form['fields'])) return;
    if (empty($form['form_only']) && (trim((string) ($_POST['message'] ?? '')) !== '' || !isset($_POST['bstf']))) return;
    // Temporary content is replaced with the generated, validated block at
    // integrate_post2_pre. Otherwise SMF rejects an empty editor before we can.
    $_POST['bstf_form_only'] = '1';
    BSTF_lang();
    $_POST['message'] = $txt['bstf_placeholder'];
}
/** Check the answers and build the topic from them. */
function BSTF_validate(&$errors) {
    global $board, $smcFunc, $modSettings, $txt;
    // SMF handles previews and draft saves; neither should require complete fields
    // nor insert a generated block into the editor source.
    if (isset($_REQUEST['preview'])) return;
    $form=BSTF_form((int)$board);
    if (!$form || empty($form['enabled']) || empty($form['fields'])) return;
    BSTF_lang();
    if (!isset($_POST['bstf_version']) || !is_string($_POST['bstf_version']) || !hash_equals(BSTF_version($form), $_POST['bstf_version'])) {
        $errors[] = !isset($_POST['bstf_version']) ? 'bstf_missing' : 'bstf_changed';
        if (!empty($_POST['bstf_form_only'])) $_POST['message'] = '';
        return;
    }
    $values = is_array($_POST['bstf'] ?? null) ? $_POST['bstf'] : array();
    $clean = array();
    foreach ($form['fields'] as $f) {
        $label = $smcFunc['htmlspecialchars']($f['label'], ENT_QUOTES);
        $v = $values[$f['key']] ?? '';
        if (!is_scalar($v)) { $errors[]=array('bstf_invalid',array($label)); continue; }
        $v=trim((string)$v);
        if ($f['type']==='checkbox') $v=$v==='1'?'1':'';
        if ($f['type']==='select' && $v!=='' && !in_array($v,$f['options'],true)) { $errors[]=array('bstf_invalid',array($label));continue; }
        if ($f['type']==='number' && $v!=='' && (!is_numeric($v) || strlen($v)>40)) { $errors[]=array('bstf_invalid',array($label));continue; }
        if ($smcFunc['strlen']($v)>4000) { $errors[]=array('bstf_invalid',array($label));continue; }
        if ($f['required'] && $v==='') { $errors[]=array('bstf_required',array($label));continue; }
        $clean[$f['key']]=$v;
    }
    if ($errors) {
        if (!empty($_POST['bstf_form_only'])) $_POST['message'] = '';
        return;
    }
    $pieces=array();
    foreach ($form['fields'] as $f) {
        $v=$clean[$f['key']] ?? '';
        if ($v==='') continue;
        if ($f['type']==='checkbox') $v=$txt['bstf_yes'];
        // The original POST body has already been HTML escaped and preparsed by SMF.
        // Prepare the new BBCode segment with the same transformation.
        $label=str_replace(array('[',']'),array('&#91;','&#93;'),$smcFunc['htmlspecialchars']($f['label'], ENT_QUOTES));
        $value=$smcFunc['htmlspecialchars']($v, ENT_QUOTES);
        $value=str_replace(array('[',']'),array('&#91;','&#93;'),$value);
        $pieces[]='[b]'.$label.'[/b]: '.$value;
    }
    $block=implode("\n",$pieces);
    if ($block==='') {
        if (!empty($form['form_only']) || !empty($_POST['bstf_form_only'])) { $errors[]='no_message'; $_POST['message']=''; }
        return;
    }
    // Stage the generated content and subject until every validation succeeds.
    preparsecode($block);
    $existing = (!empty($form['form_only']) || !empty($_POST['bstf_form_only'])) ? '' : (string) ($_POST['message'] ?? '');
    // The message is already prepared for storage, where a new line is a <br>.
    $combined = $block . ($existing !== '' ? '<br><br>' . $existing : '');
    $max = !empty($modSettings['max_messageLength']) ? (int)$modSettings['max_messageLength'] : 0;
    if (strlen($combined) > 65534 || ($max && $smcFunc['strlen']($combined) > $max)) {
        $errors[] = array('long_message', array($max ? min($max, 65534) : 65534));
        if (!empty($_POST['bstf_form_only'])) $_POST['message']='';
        return;
    }
    $subject = (string)($_POST['subject'] ?? '');
    $prefix = (string)($form['prefix_key'] ?? '');
    if ($prefix !== '' && isset($clean[$prefix]) && $clean[$prefix] !== '') {
        // Keep punctuation such as C++ or v2.1; drop only square brackets (they
        // would break the [Prefix] wrapper) and invisible control characters.
        $value = preg_replace('/[\[\]\p{C}]+/u', '', $clean[$prefix]);
        $value = preg_replace('/\s+/u', ' ', (string) $value);
        $value = trim(BSTF_cut((string)$value, 35));
        if ($value !== '') {
            $new = '['.$value.'] '.$subject;
            if ($smcFunc['strlen']($smcFunc['htmlspecialchars']($new)) > 100) {
                $errors[] = 'bstf_subject';
                if (!empty($_POST['bstf_form_only'])) $_POST['message']='';
                return;
            }
            $subject = $new;
        }
    }
    $_POST['message'] = $combined;
    $_POST['subject'] = $subject;
    // Integrations may inspect validated values. The fields themselves are not
    // mutable here, so required-field checks cannot be bypassed afterward.
    call_integration_hook('integrate_bstf_before_post', array($clean,$form,(int)$board));
}
