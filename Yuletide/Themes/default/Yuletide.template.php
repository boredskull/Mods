<?php
/**
 * Yuletide - templates
 *
 * @package Yuletide
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.3
 */

/* ---------------- Banner layer ---------------- */

function template_yuletide_above()
{
	global $context, $txt;

	if (empty($context['yuletide_banner']))
		return;

	$b = $context['yuletide_banner'];

	echo '
	<div class="yt_banner', $b['christmas'] ? ' yt_banner_xmas' : '', '" id="yt_banner"', $b['dismiss'] ? ' data-yt-dismiss="1"' : '', '>
		<span class="yt_banner_tree" aria-hidden="true"></span>
		<div class="yt_banner_text">', $b['text'], '</div>';

	if ($b['countdown'])
		echo '
		<div class="yt_countdown yt_countdown_inline" data-yt-countdown="inline">', $b['countdown_text'], '</div>';

	echo '
	</div>';
}

function template_yuletide_below()
{
}

/* ---------------- Closed ---------------- */

function template_yuletide_closed()
{
	global $txt;

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['yuletide_title'], '</h3>
	</div>
	<div class="windowbg yt_closed">
		<span class="yt_big_tree" aria-hidden="true"></span>
		<p>', $txt['yuletide_closed'], '</p>
	</div>';
}

function template_yuletide_preview_notice()
{
	global $context, $txt;

	if (!empty($context['yuletide_preview_mode']))
		echo '
	<div class="noticebox">', $txt['yuletide_admin_preview_notice'], '</div>';
}

/* ---------------- Hub ---------------- */

function template_yuletide_hub()
{
	global $context, $txt, $scripturl;

	$hub = $context['yuletide_hub'];

	template_yuletide_preview_notice();

	echo '
	<div class="yt_hero">
		<div class="yt_hero_inner">
			<span class="yt_big_tree" aria-hidden="true"></span>
			<h2 class="yt_hero_title">', $context['page_title'], '</h2>
			<div class="yt_countdown yt_countdown_big" data-yt-countdown="big">',
				$hub['is_xmas'] ? $txt['yuletide_cd_xmas'] : sprintf($hub['days'] === 1 ? $txt['yuletide_cd_fallback_one'] : $txt['yuletide_cd_fallback'], $hub['days']), '
			</div>
		</div>
	</div>
	<div class="yt_cards">';

	// Advent calendar card.
	if ($hub['advent'])
	{
		$state = $hub['advent_state'];
		echo '
		<div class="windowbg yt_card yt_card_advent">
			<div class="yt_card_icon" aria-hidden="true"></div>
			<h3>', $txt['yuletide_advent'], '</h3>';

		if ($state['today'] > 0 && $state['is_december'])
			echo '
			<p>', sprintf($txt['yuletide_hub_advent_today'], $state['today']), '</p>
			<p class="yt_muted">', $hub['advent_today_opened'] ? $txt['yuletide_hub_advent_done'] : $txt['yuletide_hub_advent_waiting'], '</p>';
		elseif ($state['today'] > 0)
			echo '
			<p>', $txt['yuletide_hub_advent_all'], '</p>';
		else
			echo '
			<p>', $txt['yuletide_hub_advent_soon'], '</p>';

		if (!$context['user']['is_guest'] && $state['today'] > 0)
			echo '
			<progress class="yt_progress" max="', $state['days'], '" value="', $hub['advent_opened'], '"></progress>
			<p class="yt_muted">', sprintf($txt['yuletide_advent_progress'], $hub['advent_opened'], $state['days']), '</p>';

		echo '
			<a class="button" href="', $scripturl, '?action=yuletide;sa=advent">', $txt['yuletide_hub_advent_go'], '</a>
		</div>';
	}

	// Secret Santa card.
	if ($hub['santa'])
	{
		echo '
		<div class="windowbg yt_card yt_card_santa">
			<div class="yt_card_icon" aria-hidden="true"></div>
			<h3>', $txt['yuletide_santa'], '</h3>
			<p>', $txt['yuletide_santa_status_' . $hub['santa_status']], '</p>
			<p class="yt_muted">', sprintf($txt['yuletide_santa_count'], (int) $hub['santa_count']), '</p>';

		if (!$context['user']['is_guest'])
			echo '
			<p class="yt_muted">', $hub['santa_joined'] ? $txt['yuletide_santa_you_in'] : $txt['yuletide_santa_you_out'], '</p>
			<a class="button" href="', $scripturl, '?action=yuletide;sa=santa">', $txt['yuletide_hub_santa_go'], '</a>';

		echo '
		</div>';
	}

	// Present hunt card.
	if ($hub['hunt'])
	{
		echo '
		<div class="windowbg yt_card yt_card_hunt">
			<div class="yt_card_icon" aria-hidden="true"></div>
			<h3>', $txt['yuletide_hunt'], '</h3>
			<p>', $txt['yuletide_hunt_intro'], '</p>';

		if ($hub['my_found'] !== null)
			echo '
			<p class="yt_muted">', sprintf($txt['yuletide_hunt_mine'], $hub['my_found']), '</p>';

		template_yuletide_leaderboard($hub['leaders'], true);

		echo '
			<a class="button" href="', $scripturl, '?action=yuletide;sa=hunt">', $txt['yuletide_hunt_full'], '</a>
		</div>';
	}

	echo '
	</div>';
}

function template_yuletide_leaderboard($leaders, $compact = false)
{
	global $txt;

	if (empty($leaders))
	{
		echo '
			<p class="yt_muted">', $txt['yuletide_hunt_none'], '</p>';
		return;
	}

	echo '
			<ol class="yt_leaders', $compact ? ' yt_leaders_compact' : '', '">';
	foreach ($leaders as $leader)
		echo '
				<li class="yt_rank_', min($leader['rank'], 4), '"><span class="yt_rank">', $leader['rank'], '</span> <span class="yt_leader_name">', $leader['link'], '</span> <span class="yt_leader_found">', $leader['found'], '</span></li>';
	echo '
			</ol>';
}

/* ---------------- Advent calendar ---------------- */

function template_yuletide_advent()
{
	global $context, $txt;

	$a = $context['yuletide_advent'];

	template_yuletide_preview_notice();

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['yuletide_advent'], '</h3>
	</div>
	<div class="information yt_advent_info">';

	if ($a['state']['today'] === 0)
		echo $txt['yuletide_advent_not_yet'];
	elseif ($a['state']['is_december'] && $a['state']['today'] < $a['state']['days'])
		echo sprintf($txt['yuletide_advent_intro'], $a['state']['today']);
	else
		echo $txt['yuletide_advent_all_open'];

	if (!$a['is_guest'] && $a['state']['today'] > 0)
		echo ' ', sprintf($txt['yuletide_advent_progress'], $a['opened'], $a['state']['days']);
	elseif ($a['is_guest'])
		echo ' ', $txt['yuletide_advent_guest'];

	if ($a['is_admin'])
		echo '<br><span class="yt_muted">', $txt['yuletide_advent_admin_hint'], '</span>';

	echo '
	</div>
	<div class="yt_advent" data-yt-advent="1">';

	foreach ($a['doors'] as $door)
	{
		$classes = 'yt_door yt_door_' . $door['status'] . ($door['today'] ? ' yt_door_today' : '') . ($door['big'] ? ' yt_door_big' : '') . ' yt_door_c' . ($door['day'] % 6);

		if ($door['status'] === 'locked')
		{
			if ($door['preview_href'] !== '')
				echo '
		<a class="', $classes, '" href="', $door['preview_href'], '" title="', $txt['yuletide_door_preview'], '">';
			else
				echo '
		<div class="', $classes, '" title="', $txt['yuletide_door_locked_title'], '">';
		}
		else
			echo '
		<a class="', $classes, '" href="', $door['href'], '" data-yt-door="', $door['day'], '">';

		echo '
			<span class="yt_door_back">', $door['title'] !== '' ? '<span class="yt_door_title">' . $door['title'] . '</span>' : '', '</span>
			<span class="yt_door_front"><span class="yt_door_num">', $door['day'], '</span></span>';

		if ($door['status'] === 'locked' && $door['preview_href'] === '')
			echo '
		</div>';
		else
			echo '
		</a>';
	}

	echo '
	</div>';
}

function template_yuletide_door()
{
	global $context, $txt, $scripturl;

	$d = $context['yuletide_door'];

	if ($d['preview'])
		echo '
	<div class="noticebox">', $txt['yuletide_door_preview_notice'], '</div>';

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', sprintf($txt['yuletide_door_n'], $d['day']), ' &ndash; ', $d['title'], '</h3>
	</div>
	<div class="windowbg yt_door_page">
		<div class="yt_door_num_big" aria-hidden="true">', $d['day'], '</div>
		<div class="yt_door_body">', $d['body'], '</div>
	</div>
	<div class="pagesection">
		<a class="button" href="', $scripturl, '?action=yuletide;sa=advent">', $txt['yuletide_back_to_calendar'], '</a>
	</div>';
}

/* ---------------- Secret Santa ---------------- */

function template_yuletide_santa()
{
	global $context, $txt, $scripturl;

	$s = $context['yuletide_santa'];
	$form = function ($do, $label, $class = '', $confirm = '') use ($context, $scripturl)
	{
		echo '
			<form action="', $scripturl, '?action=yuletide;sa=santa" method="post" class="yt_inline_form"', $confirm !== '' ? ' onsubmit="return confirm(\'' . addslashes($confirm) . '\');"' : '', '>
				<input type="hidden" name="yt_do" value="', $do, '">
				<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
				<button type="submit" class="button', $class !== '' ? ' ' . $class : '', '">', $label, '</button>
			</form>';
	};

	template_yuletide_preview_notice();

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['yuletide_santa'], '</h3>
	</div>
	<div class="information">
		', $txt['yuletide_santa_intro'];

	$facts = array();
	if ($s['budget'] !== '')
		$facts[] = '<strong>' . $txt['yuletide_santa_budget'] . ':</strong> ' . $s['budget'];
	if ($s['signup_by'] !== '')
		$facts[] = '<strong>' . $txt['yuletide_santa_signup_by'] . ':</strong> ' . $s['signup_by'];
	if ($s['send_by'] !== '')
		$facts[] = '<strong>' . $txt['yuletide_santa_send_by'] . ':</strong> ' . $s['send_by'];
	if (!empty($facts))
		echo '
		<ul class="yt_facts"><li>', implode('</li><li>', $facts), '</li></ul>';

	echo '
		<p class="yt_muted">', sprintf($txt['yuletide_santa_count'], (int) $s['count']), '</p>
	</div>';

	// Sign-ups.
	if ($s['status'] === 'closed')
	{
		echo '
	<div class="windowbg yt_santa_box">
		<p>', $txt['yuletide_santa_status_closed'], '</p>';
		if ($s['joined'])
			echo '
		<p class="yt_muted">', $txt['yuletide_santa_you_in'], '</p>';
		echo '
	</div>';
	}
	elseif ($s['status'] === 'signup')
	{
		echo '
	<div class="windowbg yt_santa_box">';

		if (!$s['can_join'])
			echo '
		<p>', $txt['yuletide_santa_no_perm'], '</p>';
		else
		{
			echo '
		<h4>', $s['joined'] ? $txt['yuletide_santa_you_in'] : $txt['yuletide_santa_join_title'], '</h4>
		<form action="', $scripturl, '?action=yuletide;sa=santa" method="post">
			<label for="yt_wishlist"><strong>', $txt['yuletide_santa_wishlist'], '</strong></label>
			<p class="yt_muted">', $txt['yuletide_santa_wishlist_desc'], '</p>
			<textarea id="yt_wishlist" name="wishlist" rows="5" maxlength="1500" class="yt_textarea">', $s['wishlist_raw'], '</textarea>
			<input type="hidden" name="yt_do" value="join">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<div class="yt_buttons">
				<button type="submit" class="button active">', $s['joined'] ? $txt['yuletide_santa_update'] : $txt['yuletide_santa_join'], '</button>
			</div>
		</form>';

			if ($s['joined'])
				$form('leave', $txt['yuletide_santa_leave'], '', $txt['yuletide_santa_leave_confirm']);
		}

		echo '
	</div>';
	}
	else
	{
		// Names have been drawn.
		if ($s['giving'] !== null)
		{
			$g = $s['giving'];
			echo '
	<div class="windowbg yt_santa_box yt_santa_giving">
		<h4 class="yt_santa_reveal">', sprintf($txt['yuletide_santa_you_buy_for'], $g['link']), '</h4>
		<div class="yt_wish">
			<strong>', $txt['yuletide_santa_their_wishlist'], '</strong>
			<div class="yt_wish_text">', $g['wishlist'] !== '' ? $g['wishlist'] : '<em>' . $txt['yuletide_santa_no_wishlist'] . '</em>', '</div>
		</div>
		<p class="yt_muted">', $txt['yuletide_santa_pm_hint'], ' <a href="', $g['pm'], '">', $txt['yuletide_santa_pm_them'], '</a></p>
		<div class="yt_status_row">
			<span class="yt_pill', $g['sent'] ? ' yt_pill_done' : '', '">', $g['sent'] ? $txt['yuletide_santa_sent_yes'] : $txt['yuletide_santa_sent_no'], '</span>
			<span class="yt_pill', $g['received'] ? ' yt_pill_done' : '', '">', $g['received'] ? $txt['yuletide_santa_received_yes'] : $txt['yuletide_santa_received_no'], '</span>
		</div>';

			if (!$g['sent'])
				$form('sent', $txt['yuletide_santa_mark_sent'], 'active');

			if ($g['reply'] !== '')
				echo '
		<div class="yt_note yt_note_reply">
			<strong>', $txt['yuletide_santa_reply_from_giftee'], '</strong>
			<div>', $g['reply'], '</div>
		</div>';

			echo '
		<form action="', $scripturl, '?action=yuletide;sa=santa" method="post" class="yt_note_form">
			<label for="yt_santa_note"><strong>', $txt['yuletide_santa_note_label'], '</strong></label>
			<p class="yt_muted">', $txt['yuletide_santa_note_desc'], '</p>
			<textarea id="yt_santa_note" name="note" rows="3" maxlength="1000" class="yt_textarea">', $g['my_note_raw'], '</textarea>
			<input type="hidden" name="yt_do" value="santa_note">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<div class="yt_buttons"><button type="submit" class="button">', $txt['yuletide_santa_note_save'], '</button></div>
		</form>
	</div>';
		}
		elseif (!$s['joined'])
			echo '
	<div class="windowbg yt_santa_box">
		<p>', $txt['yuletide_santa_drawn_not_in'], '</p>
	</div>';

		if ($s['getting'] !== null)
		{
			$r = $s['getting'];
			echo '
	<div class="windowbg yt_santa_box yt_santa_getting">
		<h4>', $txt['yuletide_santa_your_present'], '</h4>
		<div class="yt_status_row">
			<span class="yt_pill', $r['sent'] ? ' yt_pill_done' : '', '">', $r['sent'] ? $txt['yuletide_santa_on_way'] : $txt['yuletide_santa_not_yet'], '</span>
			<span class="yt_pill', $r['received'] ? ' yt_pill_done' : '', '">', $r['received'] ? $txt['yuletide_santa_received_yes'] : $txt['yuletide_santa_received_no'], '</span>
		</div>';

			if (!$r['received'])
				$form('received', $txt['yuletide_santa_mark_received'], 'active');

			if ($r['note'] !== '')
				echo '
		<div class="yt_note">
			<strong>', $txt['yuletide_santa_note_from_santa'], '</strong>
			<div>', $r['note'], '</div>
		</div>';

			echo '
		<form action="', $scripturl, '?action=yuletide;sa=santa" method="post" class="yt_note_form">
			<label for="yt_giftee_note"><strong>', $txt['yuletide_santa_reply_label'], '</strong></label>
			<p class="yt_muted">', $txt['yuletide_santa_reply_desc'], '</p>
			<textarea id="yt_giftee_note" name="note" rows="3" maxlength="1000" class="yt_textarea">', $r['my_reply_raw'], '</textarea>
			<input type="hidden" name="yt_do" value="giftee_note">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<div class="yt_buttons"><button type="submit" class="button">', $txt['yuletide_santa_note_save'], '</button></div>
		</form>
	</div>';
		}
	}
}

/* ---------------- Present hunt ---------------- */

function template_yuletide_hunt()
{
	global $context, $txt;

	$h = $context['yuletide_hunt'];

	template_yuletide_preview_notice();

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['yuletide_hunt'], '</h3>
	</div>
	<div class="information">
		', $txt['yuletide_hunt_intro'], ' ', sprintf($txt['yuletide_hunt_cap_note'], $h['cap']);

	if ($h['mine'] !== null)
		echo '<br><strong>', sprintf($txt['yuletide_hunt_mine'], $h['mine']), '</strong>';
	if (!$h['can_play'])
		echo '<br><span class="yt_muted">', $txt['yuletide_hunt_no_perm'], '</span>';

	echo '
	</div>
	<div class="windowbg yt_hunt_board">';

	template_yuletide_leaderboard($h['leaders']);

	echo '
	</div>';
}

/* ---------------- Admin ---------------- */

/**
 * Settings page: the "Pages without Christmas" checkboxes. Called from inside
 * SMF's settings <dl>.
 */
function template_callback_yuletide_exempt()
{
	global $context, $txt;

	if (empty($context['yuletide_exempt']))
		return;

	$e = $context['yuletide_exempt'];

	$group = function ($title, $items, $note = '') use ($e)
	{
		echo '
					<fieldset class="yt_exempt_group">
						<legend>', $title, '</legend>';

		if ($note !== '')
			echo '
						<p class="smalltext yt_muted">', $note, '</p>';

		if (!empty($items))
		{
			echo '
						<ul class="yt_exempt_list">';
			foreach ($items as $key => $label)
			{
				$id = 'yt_exempt_' . preg_replace('~[^A-Za-z0-9_]~', '_', $key);
				$show_code = $key[0] !== '_';
				echo '
							<li>
								<label for="', $id, '">
									<input type="checkbox" id="', $id, '" name="yt_exempt[]" value="', $key, '"', isset($e['ticked'][$key]) ? ' checked' : '', '>
									', $label === $key ? '<code>' . $key . '</code>' : $label . ($show_code ? ' <span class="smalltext yt_muted">(' . $key . ')</span>' : ''), '
								</label>
							</li>';
			}
			echo '
						</ul>';
		}

		echo '
					</fieldset>';
	};

	echo '
				<dt>
					<strong>', $txt['yuletide_exempt_pages'], '</strong><br>
					<span class="smalltext">', $txt['yuletide_exempt_pages_note'], '</span>
				</dt>
				<dd class="yt_exempt">';

	$group($txt['yuletide_exempt_mods'], $e['mods'], empty($e['mods']) ? $txt['yuletide_exempt_mods_none'] : $txt['yuletide_exempt_mods_note']);

	if (!empty($e['missing']))
		$group($txt['yuletide_exempt_missing'], $e['missing'], $txt['yuletide_exempt_missing_note']);

	$group($txt['yuletide_exempt_forum'], $e['forum']);

	echo '
				</dd>';
}

function template_yuletide_admin_advent()
{
	global $context, $txt;

	if ($context['yuletide_saved'])
		echo '
	<div class="infobox">', $txt['settings_saved'], '</div>';

	echo '
	<form action="', $context['post_url'], '" method="post" accept-charset="', $context['character_set'], '">
		<div class="cat_bar">
			<h3 class="catbg">', $txt['yuletide_admin_advent'], '</h3>
		</div>
		<div class="information">', sprintf($txt['yuletide_admin_advent_info'], $context['yuletide_admin_year']), '</div>';

	foreach ($context['yuletide_admin_doors'] as $day => $door)
		echo '
		<div class="windowbg yt_admin_door">
			<div class="yt_admin_door_num">', $day, '</div>
			<div class="yt_admin_door_fields">
				<label for="yt_title_', $day, '"><strong>', $txt['yuletide_admin_door_title'], '</strong></label>
				<input type="text" id="yt_title_', $day, '" name="yt_title[', $day, ']" value="', $door['title'], '" maxlength="120" class="yt_full">
				<label for="yt_body_', $day, '"><strong>', $txt['yuletide_admin_door_body'], '</strong></label>
				<textarea id="yt_body_', $day, '" name="yt_body[', $day, ']" rows="4" class="yt_full">', $door['body'], '</textarea>
				<span class="yt_muted">', $day === 25 ? $txt['yuletide_admin_door_25'] . ' &middot; ' : '', sprintf($txt['yuletide_admin_door_opens'], $door['opens']), '</span>
			</div>
		</div>';

	echo '
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
		<div class="righttext yt_sticky_save">
			<input type="submit" value="', $txt['save'], '" class="button">
		</div>
	</form>';
}

function template_yuletide_admin_santa()
{
	global $context, $txt;

	$s = $context['yuletide_admin_santa'];
	$button = function ($do, $label, $confirm = '', $extra = '') use ($context)
	{
		echo '
			<form action="', $context['post_url'], '" method="post" class="yt_inline_form"', $confirm !== '' ? ' onsubmit="return confirm(\'' . addslashes($confirm) . '\');"' : '', '>
				<input type="hidden" name="yt_do" value="', $do, '">', $extra, '
				<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
				<button type="submit" class="button">', $label, '</button>
			</form>';
	};

	if ($context['yuletide_notice'] !== '')
		echo '
	<div class="errorbox">', $context['yuletide_notice'], '</div>';

	if (!$s['enabled'])
		echo '
	<div class="noticebox">', $txt['yuletide_admin_santa_disabled'], '</div>';

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['yuletide_admin_santa'], '</h3>
	</div>
	<div class="windowbg">
		<p><strong>', $txt['yuletide_admin_santa_status'], ':</strong> ', $txt['yuletide_santa_state_' . $s['status']], ' &middot; ', sprintf($txt['yuletide_santa_count'], count($s['people'])), '</p>
		<div class="yt_buttons">';

	if ($s['status'] === 'closed')
		$button('open', $txt['yuletide_admin_santa_open']);
	if ($s['status'] === 'signup')
		$button('close', $txt['yuletide_admin_santa_close']);
	if ($s['status'] !== 'drawn')
		$button('draw', $txt['yuletide_admin_santa_draw'], $txt['yuletide_admin_santa_draw_confirm']);
	$button('reset', $txt['yuletide_admin_santa_reset'], $txt['yuletide_admin_santa_reset_confirm']);

	echo '
		</div>
		<p class="yt_muted">', $txt['yuletide_admin_santa_help'], '</p>
	</div>
	<table class="table_grid yt_admin_table">
		<thead>
			<tr class="title_bar">
				<th>', $txt['yuletide_admin_santa_member'], '</th>
				<th>', $txt['yuletide_santa_wishlist'], '</th>
				<th>', $txt['yuletide_admin_santa_buys_for'], '</th>
				<th>', $txt['yuletide_admin_santa_progress'], '</th>
				<th></th>
			</tr>
		</thead>
		<tbody>';

	if (empty($s['people']))
		echo '
			<tr class="windowbg"><td colspan="5" class="centertext">', $txt['yuletide_admin_santa_empty'], '</td></tr>';

	foreach ($s['people'] as $p)
	{
		echo '
			<tr class="windowbg">
				<td>', $p['name'], '<br><span class="smalltext">', $p['joined'], '</span></td>
				<td class="yt_admin_wish">', $p['wishlist'] !== '' ? $p['wishlist'] : '&ndash;', '</td>
				<td>', $p['receiver'] !== '' ? $p['receiver'] : '&ndash;', '</td>
				<td>', $p['receiver'] !== '' ? ($p['sent'] ? '<span class="yt_pill yt_pill_done">' . $txt['yuletide_santa_sent_short'] . '</span> ' : '<span class="yt_pill">' . $txt['yuletide_santa_not_sent_short'] . '</span> ') . ($p['received'] ? '<span class="yt_pill yt_pill_done">' . $txt['yuletide_santa_received_short'] . '</span>' : '') : '&ndash;', '</td>
				<td>';
		if ($s['status'] !== 'drawn')
			$button('remove', $txt['remove'], $txt['yuletide_admin_santa_remove_confirm'], '<input type="hidden" name="member" value="' . $p['id'] . '">');
		echo '
				</td>
			</tr>';
	}

	echo '
		</tbody>
	</table>';
}

function template_yuletide_admin_hunt()
{
	global $context, $txt;

	$h = $context['yuletide_admin_hunt'];

	echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['yuletide_admin_hunt'], '</h3>
	</div>
	<div class="windowbg">
		<p>', sprintf($txt['yuletide_admin_hunt_stats'], $h['players'], $h['total']), '</p>
		<form action="', $context['post_url'], '" method="post" onsubmit="return confirm(\'', addslashes($txt['yuletide_admin_hunt_reset_confirm']), '\');">
			<input type="hidden" name="yt_do" value="reset">
			<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
			<button type="submit" class="button">', $txt['yuletide_admin_hunt_reset'], '</button>
		</form>
	</div>
	<div class="windowbg yt_hunt_board">';

	template_yuletide_leaderboard($h['leaders']);

	echo '
	</div>';
}
