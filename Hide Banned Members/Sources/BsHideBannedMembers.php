<?php
/**
 * BoredSkull Hide Banned Members 1.1.0
 * Who is hidden, and the public member list.
 * SMF 2.1.x; ISC license.
 */
if (!defined('SMF'))
    die('No direct access...');

/**
 * Existing installations default to enabled, even before settings are saved.
 * A disabled toggle takes effect immediately without changing SMF ban records.
 */
function bshbm_enabled($key = 'bshbm_enabled')
{
    global $modSettings;
    return !array_key_exists($key, $modSettings) || !empty($modSettings[$key]);
}

/**
 * SMF marks banned accounts itself, in members.is_activated. These are the others: members
 * with a ban that only stops them logging in, or that SMF hasn't marked yet. There are
 * usually few or none, so they're kept in a setting and nothing has to be looked up.
 *
 * An IP, hostname or email match is deliberately NOT treated as an account ban.
 *
 * SMF changes banLastUpdated with every ban. The list is also made again when one of its
 * bans starts or ends, and at least every hour.
 *
 * @return int[]
 */
function bshbm_extra_ids()
{
    global $smcFunc, $modSettings;
    static $ids = null;
    if ($ids !== null)
        return $ids;

    $now = time();
    $updated = isset($modSettings['banLastUpdated']) ? (int) $modSettings['banLastUpdated'] : 0;
    $saved = !empty($modSettings['bshbm_extra']) ? json_decode($modSettings['bshbm_extra'], true) : null;
    if (isset($saved['ids'], $saved['until'], $saved['updated']) && is_array($saved['ids']) && $saved['updated'] === $updated && $saved['until'] > $now)
        return $ids = $saved['ids'];

    $found = array();
    $until = $now + 3600;
    // Permanent bans have no expiry time, or 0.
    $request = $smcFunc['db_query']('', '
        SELECT bi.id_member, bg.ban_time, bg.expire_time
        FROM {db_prefix}ban_items AS bi
            INNER JOIN {db_prefix}ban_groups AS bg ON (bg.id_ban_group = bi.id_ban_group)
            INNER JOIN {db_prefix}members AS mem ON (mem.id_member = bi.id_member)
        WHERE bi.id_member > {int:zero}
            AND (bg.expire_time IS NULL OR bg.expire_time = {int:zero} OR bg.expire_time > {int:now})
            AND ((bg.cannot_access = {int:yes} AND mem.is_activated < {int:banned_status}) OR (bg.cannot_access = {int:zero} AND bg.cannot_login = {int:yes}))',
        array('zero' => 0, 'now' => $now, 'yes' => 1, 'banned_status' => 10)
    );
    while ($row = $smcFunc['db_fetch_assoc']($request))
    {
        if ($row['ban_time'] > $now)
        {
            $until = min($until, (int) $row['ban_time']);
            continue;
        }
        $found[(int) $row['id_member']] = true;
        if (!empty($row['expire_time']))
            $until = min($until, (int) $row['expire_time']);
    }
    $smcFunc['db_free_result']($request);
    $ids = array_keys($found);

    // Settings are loaded on every page, so a very long list doesn't belong there.
    if (count($ids) <= 500)
        updateSettings(array('bshbm_extra' => json_encode(array('updated' => $updated, 'until' => $until, 'ids' => $ids))));
    return $ids;
}

/** Other mods can add to the list or take from it, and then all of it is needed. */
function bshbm_has_other_lists()
{
    global $modSettings;
    return !empty($modSettings['integrate_bshbm_banned_ids']);
}

/**
 * Fetch account-specific, active access/login bans.
 * An IP, hostname or email match is deliberately NOT treated as an account ban.
 * Expired or future-dated rules are excluded. This is everyone there is, so only use it
 * when that's needed. bshbm_should_hide() and bshbm_filter_member_ids() do less work.
 *
 * @return array<int,bool> Member IDs as a membership set.
 */
function bshbm_banned_ids()
{
    global $smcFunc;
    static $cached = null;
    if ($cached !== null)
        return $cached;

    $cached = array_fill_keys(bshbm_extra_ids(), true);

    // SMF also records banned account state in members.is_activated.
    // 10 = banned/unactivated, 11 = banned/activated in SMF 2.1.
    $request = $smcFunc['db_query']('', '
        SELECT id_member FROM {db_prefix}members
        WHERE is_activated >= {int:banned_status}',
        array('banned_status' => 10));
    while ($row = $smcFunc['db_fetch_row']($request))
        $cached[(int) $row[0]] = true;
    $smcFunc['db_free_result']($request);

    // Other BoredSkull mods may add IDs for their own ban systems. Consumers
    // must still apply their own board and content visibility checks.
    call_integration_hook('integrate_bshbm_banned_ids', array(&$cached));
    $cached = array_filter($cached);
    return $cached;
}

/** Is this member hidden? */
function bshbm_should_hide($member_id)
{
    global $user_profile;
    if (!bshbm_enabled())
        return false;
    $member_id = (int) $member_id;
    // For members SMF has loaded, it has been worked out already.
    if (isset($user_profile[$member_id]['is_activated']) && !bshbm_has_other_lists())
        return $user_profile[$member_id]['is_activated'] >= 10 || in_array($member_id, bshbm_extra_ids(), true);
    $banned = bshbm_banned_ids();
    return isset($banned[$member_id]);
}

/** Return a filtered copy of member IDs for external discovery lists. */
function bshbm_filter_member_ids($ids)
{
    global $smcFunc;
    $ids = array_values((array) $ids);
    if (!$ids || !bshbm_enabled())
        return $ids;
    if (bshbm_has_other_lists())
        $banned = bshbm_banned_ids();
    else
    {
        // Only look at the members that were asked about.
        $banned = array_fill_keys(bshbm_extra_ids(), true);
        $request = $smcFunc['db_query']('', '
            SELECT id_member FROM {db_prefix}members
            WHERE id_member IN ({array_int:ids}) AND is_activated >= {int:banned_status}',
            array('ids' => array_unique(array_map('intval', $ids)), 'banned_status' => 10));
        while ($row = $smcFunc['db_fetch_row']($request))
            $banned[(int) $row[0]] = true;
        $smcFunc['db_free_result']($request);
    }
    return array_values(array_filter($ids, function ($id) use ($banned) {
        return !isset($banned[(int) $id]);
    }));
}

/**
 * integrate_memberlist_buttons, which is only called on the public member list. SMF leaves
 * the accounts it has marked as banned out of that list itself. If there are others, have
 * them taken out once the list is ready.
 */
function bshbm_memberlist()
{
    global $context;
    if (!bshbm_enabled() || !bshbm_enabled('bshbm_public'))
        return;
    if (!empty($context['listing_by']) && $context['listing_by'] === 'search' && !bshbm_enabled('bshbm_search'))
        return;
    if (bshbm_has_other_lists() || bshbm_extra_ids())
        add_integration_function('integrate_pre_css_output', 'bshbm_filter_memberlist', false);
}

/**
 * SMF has no filter hook in MLAll()/MLSearch() query itself. At the pre-CSS
 * stage Memberlist() has populated $context['members'], and rendering has not
 * started. This provides a no-theme-edit, server-side display filter.
 * Pagination is still calculated by SMF before the filter; see README.
 */
function bshbm_filter_memberlist()
{
    global $context;
    if (!empty($context['members']))
        $context['members'] = array_diff_key($context['members'], bshbm_has_other_lists() ? bshbm_banned_ids() : array_fill_keys(bshbm_extra_ids(), true));
}

/** Mark loaded member context so other mods can omit the same account. */
function bshbm_member_context(&$member, $member_id, $custom_fields = false)
{
    $member['bshbm_hidden'] = bshbm_should_hide($member_id);
}
