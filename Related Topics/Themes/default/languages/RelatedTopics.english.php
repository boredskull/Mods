<?php
/**
 * Related Topics - English language strings
 *
 * @package RelatedTopics
 * @license ISC Bryan "Bored Skull" Deakin
 */

global $txt;

// Front end
$txt['rtopics_default_title'] = 'You might also like';
$txt['rtopics_by'] = 'by';
$txt['rtopics_replies'] = 'Replies';
$txt['rtopics_views'] = 'Views';

// Common words that are ignored when matching subjects. Translators: replace
// with your language.
$txt['rtopics_stopwords_list'] = 'the,and,for,are,but,not,you,your,all,any,can,had,her,was,one,our,out,has,have,him,his,how,its,may,new,now,old,see,two,who,did,get,got,let,say,she,too,use,with,this,that,from,they,will,what,when,where,which,would,there,their,about,into,than,then,them,been,just,like,some,more,very,also,only,does,doing,here,help,need,needed,please,question,problem,issue,anyone,someone,thanks,thank,using,best,good,why';

// Admin
$txt['rtopics_admin_title'] = 'Related Topics';
$txt['rtopics_credits'] = 'Related Topics %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';

$txt['rtopics_section_general'] = 'General';
$txt['rtopics_enabled'] = 'Show related topics';
$txt['rtopics_guests'] = 'Show to guests';
$txt['rtopics_last_page_only'] = 'Only show on the last page of a topic';

$txt['rtopics_section_matching'] = 'Matching';
$txt['rtopics_count'] = 'Number of suggestions';
$txt['rtopics_count_sub'] = 'Use the same number as the columns for a single row (default 3).';
$txt['rtopics_scope'] = 'Look for related topics in';
$txt['rtopics_scope_any'] = 'All boards the member can see';
$txt['rtopics_scope_category'] = 'The same category';
$txt['rtopics_scope_board'] = 'The same board';
$txt['rtopics_fallback'] = 'When there are not enough matches';
$txt['rtopics_fallback_sub'] = 'Fills the empty spaces so the row is always complete.';
$txt['rtopics_fallback_board'] = 'Fill with the latest topics from the same board';
$txt['rtopics_fallback_recent'] = 'Fill with the latest topics anywhere';
$txt['rtopics_fallback_none'] = 'Leave them empty';
$txt['rtopics_min_word'] = 'Shortest word to match';
$txt['rtopics_min_word_sub'] = 'Words in the subject shorter than this are ignored.';
$txt['rtopics_min_matches'] = 'Words that must match';
$txt['rtopics_min_matches_sub'] = 'How many subject words a topic needs in common to count as related. Higher is stricter.';
$txt['rtopics_stopwords'] = 'Extra words to ignore';
$txt['rtopics_stopwords_sub'] = 'Comma separated, e.g. forum,smf,mod';
$txt['rtopics_exclude_boards'] = 'Excluded boards';
$txt['rtopics_exclude_boards_sub'] = 'Comma separated board IDs. Topics in these boards are never suggested and show no suggestions.';
$txt['rtopics_refresh'] = 'Look for new matches every';
$txt['rtopics_refresh_sub'] = 'Looking through every subject is slow on a big forum, so each topic remembers its matches. Changing a subject or these settings looks again straight away.';
$txt['rtopics_days'] = 'days';

$txt['rtopics_section_appearance'] = 'Appearance';
$txt['rtopics_title'] = 'Heading';
$txt['rtopics_title_sub'] = 'Leave empty for "You might also like".';
$txt['rtopics_position'] = 'Position';
$txt['rtopics_position_bottom'] = 'Bottom of the topic';
$txt['rtopics_position_before_reply'] = 'After the posts, above quick reply';
$txt['rtopics_position_top'] = 'Top of the topic';
$txt['rtopics_style'] = 'Card style';
$txt['rtopics_style_cards'] = 'Cards - picture on top, text below';
$txt['rtopics_style_overlay'] = 'Overlay - text over a full picture';
$txt['rtopics_style_gradient'] = 'Gradient - colourful tiles, no pictures';
$txt['rtopics_style_minimal'] = 'Minimal - plain text with an accent bar';
$txt['rtopics_scheme'] = 'Card colours';
$txt['rtopics_scheme_sub'] = 'Pick Dark if your theme has a dark background.';
$txt['rtopics_scheme_light'] = 'Light';
$txt['rtopics_scheme_dark'] = 'Dark';
$txt['rtopics_columns'] = 'Columns';
$txt['rtopics_ratio'] = 'Picture shape';
$txt['rtopics_ratio_wide'] = 'Wide (16:9)';
$txt['rtopics_ratio_classic'] = 'Classic (4:3)';
$txt['rtopics_ratio_square'] = 'Square (1:1)';
$txt['rtopics_hover'] = 'Hover effect';
$txt['rtopics_hover_lift'] = 'Lift';
$txt['rtopics_hover_glow'] = 'Glow';
$txt['rtopics_hover_zoom'] = 'Zoom picture';
$txt['rtopics_hover_none'] = 'None';
$txt['rtopics_mobile'] = 'On phones';
$txt['rtopics_mobile_scroll'] = 'Swipe sideways';
$txt['rtopics_mobile_stack'] = 'Stack in one column';
$txt['rtopics_accent'] = 'Accent colour';
$txt['rtopics_accent_sub'] = 'Hex colour, e.g. #3a70c0';
$txt['rtopics_animate'] = 'Fade the cards in';

$txt['rtopics_section_content'] = 'Card content';
$txt['rtopics_show_image'] = 'Show pictures';
$txt['rtopics_show_image_sub'] = 'Uses the first image attachment, [img] or YouTube video in the first post. Topics without one get a coloured tile with their first letter.';
$txt['rtopics_show_board'] = 'Show the board name';
$txt['rtopics_show_excerpt'] = 'Show a preview of the first post';
$txt['rtopics_excerpt_length'] = 'Preview length';
$txt['rtopics_title_length'] = 'Subject length';
$txt['rtopics_characters'] = 'characters';
$txt['rtopics_show_meta'] = 'Show author, date, replies and views';
$txt['rtopics_new_window'] = 'Open suggestions in a new tab';
