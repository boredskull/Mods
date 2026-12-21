<?php
/** BoredSkull Moderation Toolkit templates. ISC licence. */
if (!defined('SMF')) die('No direct access');

function BSMT_styles() {
    echo '<style>
.bsmt{--bsmt-border:rgba(120,130,140,.28);--bsmt-muted:#63717c;display:grid;gap:18px;margin:14px 0 24px}
.bsmt *{box-sizing:border-box}.bsmt .bsmt-hero{padding:20px 22px;background:var(--windowbg,#f5f7fa);border:1px solid var(--bsmt-border);border-radius:9px}
.bsmt h2{margin:0 0 7px;font-size:1.45em}.bsmt h3{margin:0;font-size:1.14em}.bsmt h4{margin:0 0 9px}.bsmt p{margin:7px 0;line-height:1.55}.bsmt .bsmt-subtle{color:var(--bsmt-muted);font-size:.95em}
.bsmt .bsmt-metrics{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.bsmt .bsmt-metric{padding:16px;border:1px solid var(--bsmt-border);border-radius:8px;background:var(--windowbg,#fff)}
.bsmt .bsmt-metric strong{display:block;font-size:1.8em;line-height:1.3}.bsmt .bsmt-metric span{color:var(--bsmt-muted)}
.bsmt .bsmt-grid{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(280px,1fr);gap:18px;align-items:start}.bsmt .bsmt-stack{display:grid;gap:18px;min-width:0}
.bsmt .bsmt-panel{min-width:0;border:1px solid var(--bsmt-border);border-radius:9px;overflow:hidden;background:var(--windowbg,#fff)}
.bsmt .bsmt-panel-head{padding:15px 18px;border-bottom:1px solid var(--bsmt-border);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.bsmt .bsmt-panel-body{padding:17px 18px}.bsmt .bsmt-empty{padding:25px 12px;text-align:center;border:1px dashed var(--bsmt-border);border-radius:8px}.bsmt .bsmt-empty strong{display:block;margin-bottom:5px}
.bsmt .bsmt-form{display:grid;gap:13px}.bsmt .bsmt-field{display:grid;gap:5px;min-width:0}.bsmt label{font-weight:600}.bsmt input[type=text],.bsmt input[type=number],.bsmt textarea,.bsmt select{max-width:100%;width:100%;padding:9px;min-height:38px;border:1px solid var(--bsmt-border);border-radius:5px;background:var(--inputbg,#fff);color:inherit}
.bsmt textarea{min-height:105px;resize:vertical}.bsmt .bsmt-two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.bsmt .bsmt-check{display:flex;align-items:flex-start;gap:9px;font-weight:600}.bsmt .bsmt-check input{margin-top:4px}
.bsmt .bsmt-actions{display:flex;flex-wrap:wrap;align-items:center;gap:9px;margin-top:9px}.bsmt .bsmt-actions .button{margin:0}.bsmt .bsmt-item{padding:14px 0;border-top:1px solid var(--bsmt-border)}.bsmt .bsmt-item:first-child{border-top:0;padding-top:0}.bsmt .bsmt-item-title{font-weight:700;overflow-wrap:anywhere}.bsmt .bsmt-tag{display:inline-block;padding:3px 8px;border-radius:20px;background:rgba(110,130,150,.14);font-size:.85em}
.bsmt .bsmt-log{margin:0;padding:0;list-style:none}.bsmt .bsmt-log li{padding:10px 0;border-bottom:1px solid var(--bsmt-border);overflow-wrap:anywhere}.bsmt .bsmt-log li:last-child{border:0}.bsmt .bsmt-template{padding:13px 0;border-top:1px solid var(--bsmt-border)}.bsmt .bsmt-template:first-child{border-top:0}.bsmt details summary{cursor:pointer;font-weight:600}.bsmt pre{white-space:pre-wrap;overflow-wrap:anywhere}.bsmt .bsmt-help{color:var(--bsmt-muted);font-size:.91em}
@media(max-width:760px){.bsmt .bsmt-grid,.bsmt .bsmt-two{grid-template-columns:1fr}.bsmt .bsmt-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.bsmt .bsmt-panel-body{padding:13px}.bsmt .bsmt-hero{padding:15px}}
</style>';
}
function BSMT_session_field() {
    global $context;
    echo '<input type="hidden" name="',BSMT_e($context['session_var']),'" value="',BSMT_e($context['session_id']),'">';
}
function BSMT_panel_open($heading, $aside='') {
    echo '<section class="bsmt-panel"><div class="bsmt-panel-head"><h3>',BSMT_e($heading),'</h3>',$aside,'</div><div class="bsmt-panel-body">';
}
function BSMT_panel_close() { echo '</div></section>'; }
function template_bsmt_main() {
    global $context, $scripturl;
    BSMT_styles();
    echo '<div class="bsmt">';
    if (!empty($context['bsmt_post'])) {
        $p=$context['bsmt_post'];
        echo '<header class="bsmt-hero"><h2>'.BSMT_e(BSMT_text('bsmt_ui_eb072480a164')).'</h2><p class="bsmt-subtle">'.BSMT_e(BSMT_text('bsmt_ui_7ff90992ece0')).'</p><p><a href="',BSMT_e($scripturl.'?topic='.(int)$p['id_topic'].'.msg'.(int)$p['id_msg'].'#msg'.$p['id_msg']),'">'.BSMT_e(BSMT_text('bsmt_ui_bbe6515e3665')).' ',BSMT_e(un_htmlspecialchars($p['subject'])),'</a></p></header>';
        // Convert the current post once; every revision is compared against it.
        $current=BSMT_editor_body($p['body']); $current_html=BSMT_e($current); $can_restore=!empty($context['bsmt_can_restore']);
        BSMT_panel_open(BSMT_text('bsmt_ui_7be725823568')); echo '<pre>',$current_html,'</pre>'; BSMT_panel_close();
        BSMT_panel_open(BSMT_text('bsmt_ui_ccaee64da69e'));
        if (empty($context['bsmt_revisions'])) echo '<div class="bsmt-empty"><strong>'.BSMT_e(BSMT_text('bsmt_ui_4206407c6213')).'</strong><span class="bsmt-subtle">'.BSMT_e(BSMT_text('bsmt_ui_08927c183b43')).'</span></div>';
        foreach ($context['bsmt_revisions'] as $rev) {
            $previous=BSMT_editor_body($rev['body']);
            echo '<div class="bsmt-item"><strong>'.BSMT_e(BSMT_text('bsmt_ui_f3d0f3dd4b15')).'',(int)$rev['id_revision'],'</strong><p class="bsmt-subtle">',timeformat((int)$rev['created_at']),' · ',BSMT_e(un_htmlspecialchars($rev['summary'])),'</p><details><summary>'.BSMT_e(BSMT_text('bsmt_ui_adbe54c7ad59')).'</summary>',BSMT_diff_html($previous,$current),'<div class="bsmt-two"><div><h4>'.BSMT_e(BSMT_text('bsmt_ui_50f94286ba30')).'</h4><pre>',BSMT_e($previous),'</pre></div><div><h4>'.BSMT_e(BSMT_text('bsmt_ui_4fc0e2bc8073')).'</h4><pre>',$current_html,'</pre></div></div></details>';
            if ($can_restore) {
                echo '<form class="bsmt-actions" method="post" action="',BSMT_e(BSMT_url(';sa=restore;topic='.(int)$p['id_topic'].'.0;msg='.(int)$p['id_msg'])),'"><input type="hidden" name="rev" value="',(int)$rev['id_revision'],'">'; BSMT_session_field(); echo '<button class="button" type="submit" onclick="return confirm('.BSMT_e(json_encode(BSMT_text('bsmt_ui_531b8cf9f5cf'), JSON_HEX_APOS | JSON_HEX_QUOT)).')">'.BSMT_e(BSMT_text('bsmt_ui_7d5288e26bcd')).'</button></form>';
            }
            echo '</div>';
        }
        BSMT_panel_close(); echo '</div>'; return;
    }
    $reports=count($context['bsmt_reports']); $notes=count($context['bsmt_notes']); $logs=count($context['bsmt_log']);
    echo '<header class="bsmt-hero"><h2>'.BSMT_e(BSMT_text('bsmt_ui_389c4dffb4ad')).'</h2><p>'.BSMT_e(BSMT_text('bsmt_ui_dcaf06f835fc')).'</p><p class="bsmt-subtle">'.BSMT_e(BSMT_text('bsmt_ui_f05c69a41ab8')).'</p><div class="bsmt-actions"><a class="button" href="',BSMT_e($scripturl.'?action=moderate'),'">'.BSMT_e(BSMT_text('bsmt_ui_1ab80a6eda0c')).'</a><a class="button" href="',BSMT_e($scripturl.'?action=moderate;area=reportedposts'),'">'.BSMT_e(BSMT_text('bsmt_ui_20ab89fd3357')).'</a></div></header>';
    echo '<div class="bsmt-metrics"><div class="bsmt-metric"><strong>',$reports,'</strong><span>'.BSMT_e(BSMT_text('bsmt_ui_3b1bb4d5411e')).'</span></div><div class="bsmt-metric"><strong>',$notes,'</strong><span>'.BSMT_e(BSMT_text('bsmt_ui_e6940acec437')).'</span></div><div class="bsmt-metric"><strong>',$logs,'</strong><span>'.BSMT_e(BSMT_text('bsmt_ui_a21511efb139')).'</span></div></div>';
    echo '<div class="bsmt-grid"><div class="bsmt-stack">';
    BSMT_panel_open(BSMT_text('bsmt_ui_87e9017b0435'),'<span class="bsmt-tag">'.BSMT_e(sprintf(BSMT_text('bsmt_open_count'),$reports)).'</span>');
    if (!$reports) echo '<div class="bsmt-empty"><strong>'.BSMT_e(BSMT_text('bsmt_ui_570c0f867e7d')).'</strong><p class="bsmt-subtle">'.BSMT_e(BSMT_text('bsmt_ui_c2dd5466ecaa')).'</p></div>';
    foreach ($context['bsmt_reports'] as $r) {
        echo '<article class="bsmt-item"><div class="bsmt-item-title">'.BSMT_e(BSMT_text('bsmt_ui_462e0b975362')).'',(int)$r['id_report'],' · ',BSMT_e(un_htmlspecialchars($r['subject'])),'</div><p class="bsmt-subtle">',BSMT_e(sprintf(BSMT_text('bsmt_report_count'),(int)$r['num_reports'])),' · ',sprintf(BSMT_e(BSMT_text('bsmt_updated')),timeformat((int)$r['time_updated'])),'</p><p><a href="',BSMT_e($scripturl.'?action=moderate;area=reportedposts;sa=details;rid='.(int)$r['id_report']),'">'.BSMT_e(BSMT_text('bsmt_ui_9b5edad95b9d')).'</a></p>';
        if (!empty($context['bsmt_ai_available']) && !empty($r['id_msg']) && BSMT_ai_can_review((int) $r['id_board'])) {
            $msgid = (int) $r['id_msg'];
            echo '<div class="bsmt-ai-review"><button class="button bsmt-ai-button" type="button" data-bsmt-msg="',$msgid,'">'.BSMT_e(BSMT_text('bsmt_ui_0778dd991aee')).'</button><div class="bsmt-ai-result" role="status" aria-live="polite"></div><p class="bsmt-help">'.BSMT_e(BSMT_text('bsmt_ui_dbd21ec54a81')).'</p></div>';
        }
        echo '<div class="bsmt-two"><form class="bsmt-form" method="post" action="',BSMT_e(BSMT_url(';sa=assign')),'"><input type="hidden" name="report" value="',(int)$r['id_report'],'"><div class="bsmt-field"><label for="bsmt-assign-',(int)$r['id_report'],'">'.BSMT_e(BSMT_text('bsmt_ui_65067a4a21b4')).'</label><input id="bsmt-assign-',(int)$r['id_report'],'" type="text" name="assignee_name" maxlength="255" autocomplete="off" placeholder="',BSMT_e(BSMT_text('bsmt_assign_placeholder')),'" value="',BSMT_e(un_htmlspecialchars((string)$r['assignee_login'])),'"><span class="bsmt-help">'.BSMT_e(BSMT_text('bsmt_ui_51f19ee0e590')).' ',BSMT_e(un_htmlspecialchars((string)$r['assignee_name'])),''.BSMT_e(BSMT_text('bsmt_ui_750597ce69d8')).'</span></div>'; BSMT_session_field(); echo '<div><button class="button" type="submit">'.BSMT_e(BSMT_text('bsmt_ui_decaec6a5e3b')).'</button></div></form>';
        echo '<form class="bsmt-form" method="post" action="',BSMT_e(BSMT_url(';sa=note')),'"><input type="hidden" name="report" value="',(int)$r['id_report'],'"><div class="bsmt-field"><label for="bsmt-note-',(int)$r['id_report'],'">'.BSMT_e(BSMT_text('bsmt_ui_ffa899df21c3')).'</label><textarea id="bsmt-note-',(int)$r['id_report'],'" name="note" maxlength="2000" required placeholder="'.BSMT_e(BSMT_text('bsmt_ui_51ddd657e5a0')).'"></textarea></div>'; BSMT_session_field(); echo '<div><button class="button" type="submit">'.BSMT_e(BSMT_text('bsmt_ui_757092db3c4b')).'</button></div></form></div></article>';
    }
    BSMT_panel_close();
    if (!empty($context['bsmt_ai_available'])) {
        BSMT_panel_open(BSMT_text('bsmt_ui_b5521d638de8'));
        echo '<p class="bsmt-help">'.BSMT_e(BSMT_text('bsmt_ui_96b37328ca54')).'</p>';
        if (BSMT_is_admin()) echo '<p><a href="',BSMT_e($scripturl.'?action=admin;area=aiassistant;sa=moderation'),'">'.BSMT_e(BSMT_text('bsmt_ui_a2e12f4b62fc')).'</a></p>';
        BSMT_panel_close();
    }
    BSMT_panel_open(BSMT_text('bsmt_ui_c40ccc4174d6'));
    if (!$notes) echo '<div class="bsmt-empty"><strong>'.BSMT_e(BSMT_text('bsmt_ui_535b7a68d5a9')).'</strong><p class="bsmt-subtle">'.BSMT_e(BSMT_text('bsmt_ui_9f2931ca91ab')).'</p></div>';
    else {echo '<ul class="bsmt-log">'; foreach ($context['bsmt_notes'] as $n) echo '<li><strong>'.BSMT_e(BSMT_text('bsmt_ui_462e0b975362')).'',(int)$n['id_report'],'</strong><div class="bsmt-subtle">',timeformat((int)$n['created_at']),'</div>',BSMT_e($n['note']),'</li>';echo '</ul>';}
    BSMT_panel_close(); echo '</div><div class="bsmt-stack">';
    if (BSMT_is_admin() || allowedTo('moderate_forum')) {
        BSMT_panel_open(BSMT_text('bsmt_ui_73c69e67db38'));
        echo '<p class="bsmt-subtle">'.BSMT_e(BSMT_text('bsmt_ui_e9455a9c0e2e')).'</p>';
        if (empty($context['bsmt_templates'])) echo '<div class="bsmt-empty"><strong>'.BSMT_e(BSMT_text('bsmt_ui_2a0bf9aa71c3')).'</strong><p class="bsmt-subtle">'.BSMT_e(BSMT_text('bsmt_ui_ecc2e054b7b1')).'</p></div>';
        else {
            echo '<form class="bsmt-form" method="post" action="',BSMT_e(BSMT_url(';sa=send_reply')),'"><div class="bsmt-field"><label for="bsmt-recipient">'.BSMT_e(BSMT_text('bsmt_ui_a6f7977a4193')).'</label><input id="bsmt-recipient" type="text" maxlength="255" name="member_name" placeholder="'.BSMT_e(BSMT_text('bsmt_ui_6408a79498d6')).'" autocomplete="off" required><span class="bsmt-help">'.BSMT_e(BSMT_text('bsmt_ui_68da3b910085')).'</span></div><div class="bsmt-field"><label for="bsmt-selected-template">'.BSMT_e(BSMT_text('bsmt_ui_a212955a6315')).'</label><select id="bsmt-selected-template" name="template">';
            foreach ($context['bsmt_templates'] as $t) echo '<option value="',(int)$t['id_template'],'">',BSMT_e($t['title']),'</option>';
            echo '</select></div>'; BSMT_session_field(); echo '<button class="button" type="submit" onclick="return confirm('.BSMT_e(json_encode(BSMT_text('bsmt_ui_ee2d9ed7c28b'), JSON_HEX_APOS | JSON_HEX_QUOT)).')">'.BSMT_e(BSMT_text('bsmt_ui_52895cf24837')).'</button></form>';
        }
        BSMT_panel_close();
    }
    if (BSMT_is_admin() || allowedTo('moderate_forum')) {
        BSMT_panel_open(BSMT_text('bsmt_ui_cef723e94c45'));
        if (!$logs) echo '<div class="bsmt-empty"><strong>'.BSMT_e(BSMT_text('bsmt_ui_6a52f1d4b635')).'</strong><p class="bsmt-subtle">'.BSMT_e(BSMT_text('bsmt_ui_5365316df680')).'</p></div>';
        else {echo '<ul class="bsmt-log">'; foreach ($context['bsmt_log'] as $l) echo '<li><strong>',BSMT_e(str_replace('_',' ',ucfirst($l['kind']))),'</strong><div class="bsmt-subtle">',timeformat((int)$l['created_at']),' · #',(int)$l['id_object'],'</div>',BSMT_e($l['details']),'</li>'; echo '</ul>';}
        BSMT_panel_close();
    }
    if (!empty($context['bsmt_ai_available'])) {
        $cfg = array('url' => $scripturl . '?action=aiassistant', 'sessionVar' => $context['session_var'], 'sessionId' => $context['session_id'], 'labels'=>array('request'=>BSMT_text('bsmt_ui_f6d1cb5941f0'),'unavailable'=>BSMT_text('bsmt_ui_82bc727b828d'),'assessment'=>BSMT_text('bsmt_ui_9978b858f957'),'confidence'=>BSMT_text('bsmt_ui_a560f546da09'),'categories'=>BSMT_text('bsmt_ui_f0ab9527d41f'),'failed'=>BSMT_text('bsmt_ui_9faaba1a5bde')));
        echo '<script>window.bsmtAIConfig=',json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),';</script>';
        echo '<script>(function(){"use strict";document.addEventListener("click",function(ev){var btn=ev.target.closest("button.bsmt-ai-button");if(!btn)return;var out=btn.parentNode.querySelector(".bsmt-ai-result"),c=window.bsmtAIConfig;if(!out||!c)return;btn.disabled=true;out.textContent=c.labels.request;var data=new FormData();data.append(c.sessionVar,c.sessionId);data.append("msg",btn.getAttribute("data-bsmt-msg"));fetch(c.url+";sa=review",{method:"POST",body:data,credentials:"same-origin",headers:{"X-Requested-With":"XMLHttpRequest"}}).then(function(r){return r.json()}).then(function(res){out.textContent="";if(!res.ok){out.textContent=res.error||c.labels.unavailable;return;}var strong=document.createElement("strong");strong.textContent=c.labels.assessment+String(res.verdict||"review");out.appendChild(strong);var detail=document.createElement("p");detail.textContent=c.labels.confidence+Number(res.confidence||0)+"%. "+String(res.reason||"");out.appendChild(detail);if(Array.isArray(res.categories)&&res.categories.length){var cats=document.createElement("p");cats.textContent=c.labels.categories+res.categories.join(", ");out.appendChild(cats);}}).catch(function(){out.textContent=c.labels.failed}).finally(function(){btn.disabled=false});});})();</script>';
    }
    echo '</div></div></div>';
}
function template_bsmt_admin() {
    global $context, $modSettings, $scripturl;
    BSMT_styles();
    $url=BSMT_e($scripturl.'?action=admin;area=modsettings;sa=bsmt');
    echo '<div class="bsmt"><header class="bsmt-hero"><h2>'.BSMT_e(BSMT_text('bsmt_ui_d6dd3cbb52a8')).'</h2><p>'.BSMT_e(BSMT_text('bsmt_ui_c9b63557b2ae')).'</p><div class="bsmt-actions"><a class="button" href="',BSMT_e(BSMT_url()),'">'.BSMT_e(BSMT_text('bsmt_ui_09341daa200d')).'</a></div></header>';
    echo '<div class="bsmt-grid"><div class="bsmt-stack">';
    BSMT_panel_open(BSMT_text('bsmt_ui_7e7cd9e8ed9d'));
    echo '<form class="bsmt-form" method="post" action="',$url,'"><div><h4>'.BSMT_e(BSMT_text('bsmt_ui_eb072480a164')).'</h4><label class="bsmt-check"><input type="checkbox" name="history" value="1"',!empty($modSettings['bsmt_history'])?' checked':'','> '.BSMT_e(BSMT_text('bsmt_ui_75e649c11e77')).'</label><p class="bsmt-help">'.BSMT_e(BSMT_text('bsmt_ui_81f626f7adda')).'</p></div><div class="bsmt-field"><label for="bsmt-visibility">'.BSMT_e(BSMT_text('bsmt_ui_5560a99c0ffd')).'</label><select id="bsmt-visibility" name="visibility">';
    foreach (array('moderators'=>BSMT_text('bsmt_ui_230b788ef998'),'author'=>BSMT_text('bsmt_ui_519114409313'),'everyone'=>BSMT_text('bsmt_ui_259172c87497')) as $k=>$v) echo '<option value="',$k,'"',((isset($modSettings['bsmt_history_visibility'])?$modSettings['bsmt_history_visibility']:'moderators')===$k?' selected':''),'>',$v,'</option>';
    echo '</select></div><div class="bsmt-field"><label for="bsmt-days">'.BSMT_e(BSMT_text('bsmt_ui_bddc1394e219')).'</label><input id="bsmt-days" type="number" min="1" max="3650" name="history_days" value="',(int)($modSettings['bsmt_history_days'] ?? 90),'" required></div><div><h4>'.BSMT_e(BSMT_text('bsmt_ui_561fff0de24d')).'</h4><label class="bsmt-check"><input type="checkbox" name="warning_ban" value="1"',!empty($modSettings['bsmt_warning_ban_enabled'])?' checked':'','> '.BSMT_e(BSMT_text('bsmt_ui_4d9431396fe1')).'</label><p class="bsmt-help">'.BSMT_e(BSMT_text('bsmt_ui_6b7b81134a41')).'</p></div><div class="bsmt-two"><div class="bsmt-field"><label for="bsmt-threshold">'.BSMT_e(BSMT_text('bsmt_ui_c729e709d1e3')).'</label><input id="bsmt-threshold" type="number" name="threshold" min="1" max="100" value="',(int)(isset($modSettings['bsmt_warning_threshold'])?$modSettings['bsmt_warning_threshold']:60),'" required></div><div class="bsmt-field"><label for="bsmt-hours">'.BSMT_e(BSMT_text('bsmt_ui_983362c39d2a')).'</label><input id="bsmt-hours" type="number" name="hours" min="1" max="720" value="',(int)(isset($modSettings['bsmt_warning_hours'])?$modSettings['bsmt_warning_hours']:24),'" required></div></div>';
    echo '<p class="bsmt-help">',BSMT_e(BSMT_text('bsmt_warning_scope')),'</p>'; BSMT_session_field();echo '<div class="bsmt-actions"><button class="button" type="submit" name="save_settings" value="1">'.BSMT_e(BSMT_text('bsmt_ui_b49ef194f7b0')).'</button></div></form>';
    echo '<form method="post" action="',$url,'">'; BSMT_session_field(); echo '<button class="button" type="submit" name="purge_history" value="1" onclick="return confirm('.BSMT_e(json_encode(BSMT_text('bsmt_ui_bbc2ea1768e7'), JSON_HEX_APOS | JSON_HEX_QUOT)).')">'.BSMT_e(BSMT_text('bsmt_ui_93f10a9d01ee')).'</button></form>';
    BSMT_panel_close();
    BSMT_panel_open(BSMT_text('bsmt_ui_4ec3e35a007b'),'<span class="bsmt-tag">'.BSMT_e(sprintf(BSMT_text('bsmt_active_count'),count($context['bsmt_templates']))).'</span>');
    echo '<p class="bsmt-help">'.BSMT_e(BSMT_text('bsmt_ui_e1010aebe25e')).'</p>';
    if (empty($context['bsmt_templates'])) echo '<div class="bsmt-empty"><strong>'.BSMT_e(BSMT_text('bsmt_ui_c31fe2ea9eca')).'</strong><p>'.BSMT_e(BSMT_text('bsmt_ui_41715487de67')).'</p></div>';
    foreach ($context['bsmt_templates'] as $t) {
        echo '<div class="bsmt-template"><details><summary>',BSMT_e($t['title']),'</summary><form class="bsmt-form" method="post" action="',$url,'"><input type="hidden" name="template_id" value="',(int)$t['id_template'],'"><div class="bsmt-field"><label for="bsmt-title-',(int)$t['id_template'],'">'.BSMT_e(BSMT_text('bsmt_ui_768e0c1c6957')).'</label><input id="bsmt-title-',(int)$t['id_template'],'" type="text" name="title" maxlength="100" value="',BSMT_e($t['title']),'" required></div><div class="bsmt-field"><label for="bsmt-body-',(int)$t['id_template'],'">'.BSMT_e(BSMT_text('bsmt_ui_68f4145fee7d')).'</label><textarea id="bsmt-body-',(int)$t['id_template'],'" name="body" maxlength="5000" rows="7" required>',BSMT_e($t['body']),'</textarea></div>';BSMT_session_field(); echo '<div class="bsmt-actions"><button class="button" type="submit" name="edit_template" value="1">'.BSMT_e(BSMT_text('bsmt_ui_179359b39edb')).'</button></div></form><form class="bsmt-actions" method="post" action="',$url,'">';BSMT_session_field();echo '<button class="button" type="submit" name="delete_template" value="',(int)$t['id_template'],'" onclick="return confirm('.BSMT_e(json_encode(BSMT_text('bsmt_ui_868b4f340642'), JSON_HEX_APOS | JSON_HEX_QUOT)).')">'.BSMT_e(BSMT_text('bsmt_ui_ffeae157d8fc')).'</button></form></details></div>';
    }
    BSMT_panel_close();echo '</div><div class="bsmt-stack">';
    BSMT_panel_open(BSMT_text('bsmt_ui_737b8e8eb648'));
    echo '<p class="bsmt-subtle">'.BSMT_e(BSMT_text('bsmt_ui_1d553263a7d9')).'</p><form class="bsmt-form" method="post" action="',$url,'"><div class="bsmt-field"><label for="bsmt-new-title">'.BSMT_e(BSMT_text('bsmt_ui_7861604605fb')).'</label><input id="bsmt-new-title" type="text" name="title" maxlength="100" placeholder="'.BSMT_e(BSMT_text('bsmt_ui_0035034cacb7')).'" required></div><div class="bsmt-field"><label for="bsmt-new-body">'.BSMT_e(BSMT_text('bsmt_ui_f742544a66e7')).'</label><textarea id="bsmt-new-body" name="body" maxlength="5000" rows="9" placeholder="'.BSMT_e(BSMT_text('bsmt_ui_08e840dbddb8')).'" required></textarea></div>'; BSMT_session_field();echo '<button class="button" type="submit" name="add_template" value="1">'.BSMT_e(BSMT_text('bsmt_ui_b612a23ebeed')).'</button></form>';
    BSMT_panel_close();
    BSMT_panel_open(BSMT_text('bsmt_ui_0bd1c75bbb60'));
    echo '<p><strong>'.BSMT_e(BSMT_text('bsmt_ui_1b5ae4fbbb4c')).'</strong> '.BSMT_e(BSMT_text('bsmt_ui_ad10ca717aaf')).'</p><p><strong>'.BSMT_e(BSMT_text('bsmt_ui_b8bafd3e1b8b')).'</strong> '.BSMT_e(BSMT_text('bsmt_ui_e4683d19b0ac')).'</p><p><strong>'.BSMT_e(BSMT_text('bsmt_ui_835fe32e11d0')).'</strong> '.BSMT_e(BSMT_text('bsmt_ui_3f0fdcf818cc')).'</p>';
    BSMT_panel_close();echo '</div></div></div>';
}

/** Native SMF Moderation Center homepage block. */
function template_bsmt_toolkit_block() {
    global $scripturl, $txt;
    $heading = isset($txt['bsmt_title']) ? $txt['bsmt_title'] : 'Moderation Toolkit';
    echo '<div class="cat_bar"><h3 class="catbg"><a href="', htmlspecialchars($scripturl . '?action=moderate;area=bsmt', ENT_QUOTES, 'UTF-8'), '">', htmlspecialchars($heading, ENT_QUOTES, 'UTF-8'), '</a></h3></div>';
    echo '<div class="windowbg" style="padding: 1em">';
    echo '<p>'.BSMT_e(BSMT_text('bsmt_ui_5e80da914aed')).'</p>';
    echo '<p><a class="button" href="', htmlspecialchars($scripturl . '?action=moderate;area=bsmt', ENT_QUOTES, 'UTF-8'), '">'.BSMT_e(BSMT_text('bsmt_ui_246ef15aa1e0')).'</a></p>';
    echo '</div>';
}
