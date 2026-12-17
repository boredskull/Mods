<?php
/**
 * Copyright 2026 Bryan "BoredSkull" Deakin
 * SPDX-License-Identifier: ISC
 * Licensed under the ISC License; see license.txt for the full terms.
 */

// Version: 2.1; YtCard

// Admin
$txt['ytcard_title'] = 'YouTube-videokortti';
$txt['ytcard_settings_desc'] = 'Päivittää nykyisen <strong>[youtube]</strong>-tagin. Muokkaimen YouTube-painike toimii kuten ennenkin; viesteissä näytetään nyt video sekä sen otsikko, kuvaus ja suosituimmat kommentit. Kuvaus ja kommentit haetaan YouTube Data API -rajapinnasta, joten niitä varten tarvitaan API-avain. Ilman avainta näytetään vain video ja sen otsikko. Jos ennen asennusta julkaistut viestit näyttävät edelleen samalta kuin ennen, tyhjennä välimuisti palvelimen asetuksista.';
$txt['ytcard_enabled'] = 'Ota YouTube-videokortit käyttöön';
$txt['ytcard_api_key'] = 'YouTube Data API v3 -avain';
$txt['ytcard_api_key_sub'] = 'Luo avain Google Cloud Consolessa (ota käyttöön &quot;YouTube Data API v3&quot;). Rajoita avaimen käyttö tähän rajapintaan sekä tämän palvelimen IP-osoitteeseen tai tämän keskustelualueen verkko-osoitteeseen.';
$txt['ytcard_click_to_play'] = 'Lataa YouTube-soitin vasta, kun joku painaa toistopainiketta';
$txt['ytcard_click_to_play_sub'] = 'Suositellaan. Videosta näytetään ensin kuva. Aiheet latautuvat paljon nopeammin, eikä YouTuben soitin käynnisty niille, jotka eivät katso videota.';
$txt['ytcard_show_description'] = 'Näytä videon kuvaus';
$txt['ytcard_show_comments'] = 'Näytä kommentit';
$txt['ytcard_show_comments_sub'] = 'Keskustelualueen valvojat eivät voi valvoa YouTuben ulkoisia kommentteja. Oletuksena pois käytöstä uusissa asennuksissa.';
$txt['ytcard_comments_on_demand'] = 'Hae kommentit vasta, kun joku haluaa nähdä ne';
$txt['ytcard_comments_on_demand_sub'] = 'Suositellaan. Lisää Näytä kommentit -painikkeen ja kuluttaa paljon vähemmän YouTube API -kiintiötä.';
$txt['ytcard_api_error'] = 'YouTube-videokortti: %s-pyyntö epäonnistui (HTTP %d; syy: %s).';
$txt['ytcard_credits'] = 'YouTube-videokortti %s <a href="https://boredskull.net">BoredSkull</a> &copy; 2026';
$txt['ytcard_show_avatars'] = 'Näytä kommentoijien profiilikuvat';
$txt['ytcard_show_avatars_sub'] = 'Lataa pienet kuvat Googlen palvelimilta kävijän selaimeen.';
$txt['ytcard_comment_count'] = 'Näytettävien kommenttien määrä';
$txt['ytcard_comment_count_sub'] = '1–100.';
$txt['ytcard_comment_order'] = 'Kommenttien järjestys';
$txt['ytcard_order_relevance'] = 'Suosituimmat ensin';
$txt['ytcard_order_time'] = 'Uusimmat ensin';
$txt['ytcard_cache_hours'] = 'Videotietojen välimuistin kesto';
$txt['ytcard_hours'] = 'tuntia';
$txt['ytcard_cache_hours_sub'] = 'API-avaimen vaihtaminen tyhjentää välimuistin. Pidempi välimuistin kesto kuluttaa vähemmän päivittäistä YouTube API -kiintiötä.';

// Cards
$txt['ytcard_loading'] = 'Ladataan videon tietoja…';
$txt['ytcard_watch_on_youtube'] = 'Katso YouTubessa';
$txt['ytcard_play'] = 'Toista video';
$txt['ytcard_more_on_youtube'] = 'Katso kuvaus ja kommentit YouTubessa';
$txt['ytcard_show_more'] = 'Näytä lisää';
$txt['ytcard_show_less'] = 'Näytä vähemmän';
$txt['ytcard_show_comments'] = 'Näytä kommentit';
$txt['ytcard_comments'] = 'Kommentit';
$txt['ytcard_all_comments'] = 'Katso kaikki kommentit YouTubessa';
$txt['ytcard_no_comments'] = 'Ei vielä kommentteja.';
$txt['ytcard_comments_disabled'] = 'Tämän videon kommentointi on poistettu käytöstä.';
$txt['ytcard_comments_error'] = 'Kommentteja ei voitu ladata juuri nyt.';
$txt['ytcard_views'] = 'Näyttökertoja: %s';
$txt['ytcard_likes'] = 'Tykkäyksiä: %s';
$txt['ytcard_replies'] = 'Vastauksia: %s';

$txt['ytcard_member_customise'] = 'Salli jäsenten mukauttaa YouTube-videokortteja';
$txt['ytcard_member_customise_desc'] = 'Lisää asetukset profiiliin. Ylläpitäjän rajoitukset ovat aina voimassa.';
$txt['ytcard_profile_title'] = 'YouTube-videokortti';
$txt['ytcard_profile_intro'] = 'Valitse, mitä YouTube-videoiden yhteydessä näytetään. Ylläpitäjän rajoitukset ovat aina voimassa.';
$txt['ytcard_pref_description'] = 'Näytä videoiden kuvaukset';
$txt['ytcard_pref_comments'] = 'Näytä kommentit';
$txt['ytcard_pref_avatars'] = 'Näytä kommentoijien profiilikuvat';
$txt['ytcard_pref_stats'] = 'Näytä katselu- ja tykkäysmäärät';
$txt['ytcard_pref_limit'] = 'Kommenttien enimmäismäärä videota kohti';
$txt['ytcard_pref_saved'] = 'YouTube-videokortin asetuksesi on tallennettu.';
$txt['ytcard_pref_admin_limit'] = 'Ylläpitäjän enimmäismäärä: %d kommenttia videota kohti.';
