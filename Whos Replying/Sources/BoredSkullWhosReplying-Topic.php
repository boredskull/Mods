<?php
/** Who's Replying: what topic and reply pages need. ISC licence. */
if (!defined('SMF')) die('No direct access...');

function BSWR_topic_start() {
    global $context, $options, $user_info;
    $file = '$sourcedir/BoredSkullWhosReplying-Topic.php';
    $presence = BSWR_is_member() && BSWR_presence_on();
    // Members can switch live topics off for themselves in Look and Layout. Search engines never need them.
    $live = BSWR_live_allowed() && ($options['bswr_live_pref'] ?? '') !== 'off' && empty($user_info['possibly_robot']);
    if ($live && isset($_GET['bswr']) && is_string($_GET['bswr'])) {
        // Only some posts are wanted, for a page that is already open.
        $_SERVER['REQUEST_URL'] = preg_replace('~;bswr=[^;#&]*~', '', $_SERVER['REQUEST_URL']);
        add_integration_function('integrate_display_message_list', 'BSWR_some_posts', false, $file);
        add_integration_function('integrate_prepare_display_context', 'BSWR_some_posts_number', false, $file);
        add_integration_function('integrate_theme_context', 'BSWR_some_posts_page', false, $file);
        return;
    }
    if (!$presence && !$live) return;
    $context['bswr_live'] = $live;
    if ($live) add_integration_function('integrate_display_message_list', 'BSWR_page_posts', false, $file);
    add_integration_function('integrate_theme_context', 'BSWR_theme_context', false, $file);
}

/** Note how each post on the page looks now, so the page doesn't have to ask straight after loading. */
function BSWR_page_posts(&$messages) {
    global $context, $topic, $sourcedir;
    require_once($sourcedir . '/BoredSkullWhosReplying-Live.php');
    $context['bswr_posts'] = BSWR_post_state((int)$topic, array_map('intval', $messages));
}

/** Keep just the posts asked for: "12,15" for those two, "n15" for everything after 15. */
function BSWR_some_posts(&$messages) {
    global $context, $options;
    $want = $_GET['bswr'];
    $after = $want !== '' && $want[0] === 'n' ? (int)substr($want, 1) : -1;
    $ids = $after < 0 ? array_map('intval', explode(',', $want)) : array();
    $page = array_map('intval', $messages);
    if (empty($options['view_newest_first'])) sort($page); else rsort($page);
    $context['bswr_order'] = array_flip($page);
    $messages = array_values(array_filter($page, function ($id) use ($after, $ids) { return $after < 0 ? in_array($id, $ids, true) : $id > $after; }));
}
/** SMF numbers the posts it is given from the top of the page. Put the real numbers back. */
function BSWR_some_posts_number(&$output, &$message) {
    global $context, $options, $topic, $scripturl;
    if (!isset($context['bswr_order'][(int)$output['id']])) return;
    $place = $context['bswr_order'][(int)$output['id']];
    $wrong = $output['counter'];
    $output['counter'] = empty($options['view_newest_first']) ? $context['start'] + $place : $context['total_visible_posts'] - $context['start'] - $place;
    $output['first_new'] = false;
    if (isset($output['quickbuttons']['more']['report']['href']))
        $output['quickbuttons']['more']['report']['href'] = str_replace(';topic=' . $topic . '.' . $wrong . ';', ';topic=' . $topic . '.' . $output['counter'] . ';', $output['quickbuttons']['more']['report']['href']);
}
/** The posts on their own, drawn by the theme's own template. */
function BSWR_some_posts_page() {
    global $context;
    header('X-Robots-Tag: noindex, nofollow');
    // A theme that draws topics its own way sends the whole page, which works as well.
    if (!function_exists('template_single_post')) return;
    $context['template_layers'] = array();
    $context['sub_template'] = 'bswr_posts';
}
function template_bswr_posts() {
    global $context;
    $context['ignoredMsgs'] = $context['removableMessageIDs'] = array();
    echo '<div id="bswr_posts">';
    while ($message = $context['get_message']()) template_single_post($message);
    echo '</div>';
}

/** Give the page its settings and script, before SMF writes the header. */
function BSWR_theme_context() {
    global $context, $modSettings, $scripturl, $user_info, $txt, $topic, $options, $smcFunc;
    $editor = !empty($context['bswr_editor']);
    if (empty($topic) || !empty($context['bswr_script_added'])) return;
    $context['bswr_script_added'] = true;
    $presence = BSWR_is_member() && BSWR_presence_on();
    $live = !empty($context['bswr_live']);
    loadLanguage('BoredSkullWhosReplying');
    $config = array(
        'topic'=>(int)$topic, 'member'=>(int)$user_info['id'], 'url'=>$scripturl . '?action=bswr',
        'editorPage'=>$editor, 'presence'=>null, 'live'=>null,
        'csrfName'=>$context['session_var'], 'csrfToken'=>$context['session_id'],
    );
    if ($presence) $config['presence'] = array(
        'always'=>!empty($modSettings['bswr_allow_always']) ? (!empty($options['bswr_always']) ? 1 : 0) : -1,
        'profileUrl'=>!empty($modSettings['bswr_profile_links']) ? $scripturl . '?action=profile;u=' : '',
        'poll'=>min(60, max(10, (int)($modSettings['bswr_poll_seconds'] ?? 20))) * 1000,
        'ttl'=>min(180, max(60, (int)($modSettings['bswr_ttl_seconds'] ?? 75))) * 1000,
        'texts'=>array('replying'=>$txt['bswr_replying'], 'viewing'=>$txt['bswr_viewing'],
            'label'=>$txt['bswr_title'], 'optIn'=>$txt['bswr_optin'], 'optOut'=>$txt['bswr_optout'],
            'observe'=>$txt['bswr_observe'], 'stopObserve'=>$txt['bswr_stop_observe'],
            'none'=>$txt['bswr_none'], 'idle'=>$txt['bswr_idle'], 'unavailable'=>$txt['bswr_unavailable'],
            'always'=>$txt['bswr_always'], 'more'=>$txt['bswr_more']),
    );
    if ($live) {
        $newest_first = !empty($options['view_newest_first']);
        $page = $context['page_info'] ?? array('current_page'=>1, 'num_pages'=>1);
        $pref = $options['bswr_live_pref'] ?? '';
        $last = (int)($context['topic_last_message'] ?? 0);
        // Somebody's own post that is waiting for approval isn't news to them.
        if (BSWR_is_member() && !empty($context['topicinfo']['unapproved_posts'])) {
            $req = $smcFunc['db_query']('', 'SELECT MAX(id_msg) FROM {db_prefix}messages WHERE id_topic = {int:topic} AND id_member = {int:member}', array('topic'=>(int)$topic, 'member'=>(int)$user_info['id']));
            list($own) = $smcFunc['db_fetch_row']($req);
            $smcFunc['db_free_result']($req);
            $last = max($last, (int)$own);
        }
        $config['live'] = array(
            'last'=>$last,
            // New replies are added where they would appear: the last page, or the first when newest is shown first.
            'canInsert'=>$newest_first ? (int)$context['start'] === 0 : (int)$page['current_page'] >= (int)$page['num_pages'],
            'newestFirst'=>$newest_first,
            'mode'=>in_array($pref, array('bar', 'auto'), true) ? $pref : (($modSettings['bswr_live_mode'] ?? 'bar') === 'auto' ? 'auto' : 'bar'),
            'counts'=>!empty($modSettings['bswr_live_counts']),
            'poll'=>min(120, max(10, (int)($modSettings['bswr_live_poll'] ?? 20))) * 1000,
            'background'=>!empty($modSettings['bswr_live_background']),
            'sse'=>!empty($modSettings['bswr_sse']) ? $scripturl . '?action=bswr;sa=stream' : '',
            'topicUrl'=>$scripturl . '?topic=' . (int)$topic . '.',
            'posts'=>$context['bswr_posts'] ?? null,
            'locked'=>!empty($context['is_locked']) ? 1 : 0,
            // People who approve posts see the ones that are waiting, so those must stay on their page.
            'seesWaiting'=>empty($modSettings['postmod_active']) || allowedTo('approve_posts'),
            'skipIgnored'=>!empty($modSettings['enable_buddylist']) && !empty($options['posts_apply_ignore_list']) && !empty($user_info['ignoreusers']),
            'texts'=>array('one'=>$txt['bswr_live_one'], 'many'=>$txt['bswr_live_many'], 'show'=>$txt['bswr_live_show'],
                'elsewhere'=>$txt['bswr_live_elsewhere'], 'go'=>$txt['bswr_live_go'], 'more'=>$txt['bswr_live_more_page'],
                'loading'=>$txt['bswr_live_loading'], 'failed'=>$txt['bswr_live_failed'], 'retry'=>$txt['bswr_live_retry'],
                'locked'=>$txt['bswr_live_locked'], 'closed'=>$txt['bswr_live_closed']),
        );
    }
    loadCSSFile('bswr.css', array('default_theme'=>true, 'minimize'=>true), 'bswr_css');
    // Not deferred: SMF holds deferred inline code back until after bswr.js has run.
    addInlineJavaScript('window.BSWR_CONFIG=' . json_encode($config, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) . ';', false);
    loadJavaScriptFile('bswr.js', array('default_theme'=>true, 'defer'=>true, 'minimize'=>true), 'bswr_js');
}
