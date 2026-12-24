<?php
// Spiders Pro 1.1.0 - English. What each spider does is in SpidersProInfo.english.php.

$txt['spiderspro_credits'] = 'Spiders Pro %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';

$txt['spiderspro'] = 'Spiders Pro';
$txt['spiderspro_overview'] = 'Overview';
$txt['spiderspro_spiders'] = 'Spider List';
$txt['spiderspro_engines'] = 'Search Engines';
$txt['spiderspro_cleanup'] = 'Clean-up';
$txt['spiderspro_desc_overview'] = 'Bots that visited but aren\'t in your spider list yet, and what the ones you know have been up to.';
$txt['spiderspro_desc_spiders'] = 'Every spider by category: who runs it, what it does and how often it comes. Add or remove whole categories at once.';
$txt['spiderspro_desc_engines'] = 'Which search engines have found your forum, and whether anything is in their way.';
$txt['spiderspro_desc_cleanup'] = 'Spiders in your list that no longer exist, such as those of search engines that have closed.';
$txt['spiderspro_desc_settings'] = 'What Spiders Pro does for you.';

// Categories: in full, and on the labels
$txt['spiderspro_type_search'] = 'Search engines';
$txt['spiderspro_type_ai'] = 'AI crawlers and assistants';
$txt['spiderspro_type_seo'] = 'SEO and marketing';
$txt['spiderspro_type_social'] = 'Social and link previews';
$txt['spiderspro_type_feeds'] = 'Feed readers';
$txt['spiderspro_type_monitor'] = 'Uptime and speed';
$txt['spiderspro_type_archive'] = 'Archives';
$txt['spiderspro_type_validators'] = 'Validators';
$txt['spiderspro_type_scanners'] = 'Security scanners';
$txt['spiderspro_type_tools'] = 'Tools and scripts';
$txt['spiderspro_type_other'] = 'Other';
$txt['spiderspro_short_search'] = 'Search';
$txt['spiderspro_short_ai'] = 'AI';
$txt['spiderspro_short_seo'] = 'SEO';
$txt['spiderspro_short_social'] = 'Social';
$txt['spiderspro_short_feeds'] = 'Feeds';
$txt['spiderspro_short_monitor'] = 'Monitor';
$txt['spiderspro_short_archive'] = 'Archive';
$txt['spiderspro_short_validators'] = 'Validator';
$txt['spiderspro_short_scanners'] = 'Scanner';
$txt['spiderspro_short_tools'] = 'Tool';
$txt['spiderspro_short_other'] = 'Other';

// Overview
$txt['spiderspro_off'] = 'SMF\'s spider tracking is off, so spiders are shown as guests and their visits aren\'t counted. <a href="%s">Turn it on</a> by choosing a tracking level.';
$txt['spiderspro_card_new'] = 'New bots';
$txt['spiderspro_card_new_sub'] = 'waiting for a name';
$txt['spiderspro_card_visits'] = 'Spider visits';
$txt['spiderspro_card_visits_sub'] = 'in the last 30 days';
$txt['spiderspro_card_active'] = 'Active spiders';
$txt['spiderspro_card_active_sub'] = 'of %s in your list';
$txt['spiderspro_by_type'] = 'Visits by category, last 30 days';
$txt['spiderspro_new'] = 'New bots';
$txt['spiderspro_new_none'] = 'No new bots. Everything that looks like one is already in your list.';
$txt['spiderspro_new_off'] = 'Catching new bots is turned off in the settings.';
$txt['spiderspro_new_help'] = 'These guests look like bots but aren\'t in your list. <strong>Add</strong> shows them by name from now on. <strong>Ignore</strong> stops them being listed here. Anyone can put anything in a user agent, so take the names as a claim rather than a fact.';
$txt['spiderspro_new_more'] = 'And %s more with fewer visits.';
$txt['spiderspro_name'] = 'Name';
$txt['spiderspro_match'] = 'Recognise by';
$txt['spiderspro_category'] = 'Category';
$txt['spiderspro_visits'] = 'Visits';
$txt['spiderspro_last'] = 'Last visit';
$txt['spiderspro_first'] = 'First seen %s';
$txt['spiderspro_add'] = 'Add';
$txt['spiderspro_ignore'] = 'Ignore';
$txt['spiderspro_unignore'] = 'Stop ignoring';
$txt['spiderspro_ignored_list'] = 'Ignored bots (%s)';
$txt['spiderspro_added'] = '%1$s has been added to your spider list, under %2$s.';
$txt['spiderspro_ignored'] = '%s won\'t be listed here any more.';
$txt['spiderspro_unignored'] = '%s will be listed again.';
$txt['spiderspro_not_found'] = 'That bot isn\'t in the list any more.';
$txt['spiderspro_no_short'] = '%s is too short or too general to recognise a bot by. Use at least four characters.';
$txt['spiderspro_no_browser'] = '%s is also in the user agent of ordinary browsers or apps, so real people would be taken for spiders. Use something more specific.';
$txt['spiderspro_no_have'] = '%s is already in your spider list.';
$txt['spiderspro_no_match'] = '%s isn\'t in that bot\'s user agent, so it would never be recognised.';

// Spider list
$txt['spiderspro_groups'] = 'Categories';
$txt['spiderspro_groups_help'] = 'Tick categories to add what\'s missing or remove them. Spiders that came with SMF, and ones you added yourself, are left alone.';
$txt['spiderspro_n_of'] = '%1$s of %2$s in your list';
$txt['spiderspro_n_own'] = '%s in your list';
$txt['spiderspro_n_month'] = '%s visits in 30 days';
$txt['spiderspro_add_ticked'] = 'Add missing';
$txt['spiderspro_remove_ticked'] = 'Remove';
$txt['spiderspro_remove_sure'] = 'Remove the spiders in the ticked categories?';
$txt['spiderspro_with_visits'] = 'Also remove spiders that have visited, with their statistics';
$txt['spiderspro_none_ticked'] = 'Nothing was ticked, so nothing has changed.';
$txt['spiderspro_added_n'] = 'Spiders added: %s.';
$txt['spiderspro_removed_n'] = 'Spiders removed: %s.';
$txt['spiderspro_kept_n'] = 'Kept because they have visited: %s.';
$txt['spiderspro_spider'] = 'Spider';
$txt['spiderspro_what'] = 'What it does';
$txt['spiderspro_30days'] = '30 days';
$txt['spiderspro_never'] = 'Never';
$txt['spiderspro_no_info'] = 'Added by you or another mod.';
$txt['spiderspro_empty'] = 'There are no spiders in this category.';
$txt['spiderspro_edit'] = 'Edit';
$txt['spiderspro_in_bi'] = 'Bot Insights';

// Search engines
$txt['spiderspro_eng_search'] = 'Search engines';
$txt['spiderspro_eng_ai'] = 'AI search and answers';
$txt['spiderspro_eng_engine'] = 'Engine';
$txt['spiderspro_eng_state'] = 'Way in';
$txt['spiderspro_eng_open'] = 'Open';
$txt['spiderspro_eng_robots'] = 'Kept out by robots.txt';
$txt['spiderspro_eng_blocked'] = 'Blocked in Bot Insights';
$txt['spiderspro_eng_told'] = 'Told of new posts';
$txt['spiderspro_eng_indexnow'] = 'Yes, by IndexNow';
$txt['spiderspro_eng_sitemap'] = 'Through the sitemap';
$txt['spiderspro_eng_verified'] = '%s verified';
$txt['spiderspro_eng_not_yet'] = 'Not in 30 days';
$txt['spiderspro_eng_help'] = 'Engines you keep out on purpose are fine as they are. This page only shows what happens.';
$txt['spiderspro_eng_get_seo'] = 'With <strong>Skull SEO</strong> 1.2.0 or newer, this page also shows who robots.txt keeps out and who is told about new posts.';
$txt['spiderspro_eng_get_bi'] = 'With <strong>Bot Insights</strong> 1.3.0 or newer, it also shows verified visits and who is blocked.';
$txt['spiderspro_eng_no_robots'] = 'Your robots.txt couldn\'t be read from here, so it isn\'t taken into account.';
$txt['spiderspro_eng_more_seo'] = 'Skull SEO checks';
$txt['spiderspro_eng_more_bi'] = 'Bot Insights';

// Clean-up
$txt['spiderspro_gone_list'] = 'Spiders that no longer exist';
$txt['spiderspro_gone_none'] = 'All clear. None of the spiders in your list are known to have gone.';
$txt['spiderspro_gone_why'] = 'Why it\'s listed';
$txt['spiderspro_gone_hits'] = 'All visits';
$txt['spiderspro_gone_help'] = 'Removing a spider also removes its statistics, so the ones that have visited aren\'t ticked. A recent visit under one of these names is most likely somebody pretending.';
$txt['spiderspro_gone_remove'] = 'Remove ticked spiders';
$txt['spiderspro_gone_sure'] = 'Remove the ticked spiders and their statistics?';

// Settings
$txt['spiderspro_saved'] = 'Your settings have been saved.';
$txt['spiderspro_catch'] = 'Catch new bots';
$txt['spiderspro_catch_help'] = 'Notes down guests that look like bots but aren\'t in your list. Only the name, one example of the user agent and the number of visits are kept, never an IP address.';
$txt['spiderspro_keep'] = 'Forget new bots that haven\'t been back for';
$txt['spiderspro_days'] = 'days';
$txt['spiderspro_labels'] = 'Show category labels';
$txt['spiderspro_labels_help'] = 'A small label such as "AI" or "SEO" next to spiders in Who\'s Online and on the front page. Who can see spiders there is up to <a href="%s">SMF\'s own setting</a>.';
$txt['spiderspro_labels_guests'] = 'SMF doesn\'t log guests as online at the moment, so spiders don\'t appear in either place. To see them, turn off "%1$s" in <a href="%2$s">Features and Options</a>.';
$txt['spiderspro_labels_hidden'] = 'SMF is set not to show spiders at the moment, so there is nothing to label.';
$txt['spiderspro_share'] = 'Share names with Bot Insights';
$txt['spiderspro_share_help'] = 'Bot Insights then counts these spiders by name instead of as "unknown", and you can block or limit each one there. Skull SEO\'s crawler report picks up the extra search engines too.';
$txt['spiderspro_share_none'] = 'Bot Insights 1.3.0 or newer isn\'t installed, so this does nothing for now.';
$txt['spiderspro_share_strict'] = 'Bot Insights blocks or limits "unknown" crawlers. A name would let them past that, so none are shared for now.';
$txt['spiderspro_save'] = 'Save';

// On the pages of Bot Insights and Skull SEO
$txt['spiderspro_pointer_bi'] = '<strong>Spiders Pro:</strong> bots waiting for a name: %1$s. <a href="%2$s">Name them</a> and they\'re counted separately here from then on.';
$txt['spiderspro_pointer_seo'] = '<strong>Spiders Pro:</strong> bots waiting for a name: %1$s. <a href="%2$s">Add any search engines</a> among them and they\'re included in this report from then on.';
