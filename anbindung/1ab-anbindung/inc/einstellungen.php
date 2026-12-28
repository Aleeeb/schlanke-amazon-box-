<?php
/**
 * Einstellungen der eigenen Plugins und des Themes sowie die Statistik.
 * Nur was hier steht, ist sichtbar. Schlüssel, Passwörter, Mailadressen und Geld-Kennungen bleiben geschützt.
 *
 * @package AB_ANB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Feldnamen, deren Werte nie gezeigt oder geändert werden. */
const AB_ANB_GEHEIM = '~pass|passwort|secret|geheim|token|api_?key|apikey|_key$|^key$|^k$|salt|client_|cert|mail|app_id|pro_code|zone|sites|hub_url~i';

/**
 * Name => array( Gruppe, schreibbar ). schreibbar: true, false oder Liste der änderbaren Felder.
 */
function ab_anb_einstellungen() {
	$e = array();
	$f = static function ( $gruppe, $schreibbar, array $namen ) use ( &$e ) {
		foreach ( $namen as $n ) {
			$e[ $n ] = array( $gruppe, $schreibbar );
		}
	};
	$f( 'WordPress', true, array( 'blogdescription' ) );
	$f( '1AB Affiliate Help', true, array( 'sab_kd', 'sab_karten_flach', 'sab_karten_kompakt', 'sab_btn_test', 'sab_btn_a', 'sab_btn_b', 'sab_produkte', 'sab_slots', 'sab_tausch', 'sab_tests', 'sab_bildtests', 'sab_ebay_karte', 'sab_karten_ebay_alle', 'sab_trenner_karten', 'sab_geo', 'sab_geo_angem', 'sab_hinweis_auto', 'sab_hinweis_text', 'sab_karten_css', 'sab_eigenbilder', 'sab_heimat_liste', 'sab_generische_linktexte', 'sab_weg_umbauen', 'sab_strikt', 'sab_amz_seiten', 'sab_amz_alt', 'sab_such_kand', 'sab_auch_gekauft', 'sab_auto_tausch', 'sab_auto_schwelle', 'sab_claude_empf', 'sab_provision', 'sab_kat_groesse', 'sab_manuell', 'sab_ersatz', 'sab_gruppen', 'sab_lern_schwelle', 'sab_hinweis_aus', 'sab_etikett', 'sab_werbung' ) );
	$f( '1AB Affiliate Help (Geld, nur lesen)', false, array( 'sab_tags', 'sab_tags_extra', 'sab_ebay_ids' ) );
	$f( '1AB SEO', true, array( 'ab_seo_social', 'ab_seo_og_bild', 'ab_seo_indexnow', 'ab_seo_ki_training', 'ab_seo_seiten_kategorien', 'ab_seo_dankkarte', 'ab_seo_dankkarte_texte', 'ab_seo_profil', 'ab_seo_archive', 'ab_seo_trenner', 'ab_seo_start_titel', 'ab_seo_org_name', 'ab_seo_logos', 'ab_seo_sb_widgets' ) );
	$f( '1AB SEO (nur lesen)', false, array( 'ab_seo_404', 'ab_seo_verifizierung' ) );
	$f( '1AB Speed & Care', true, array( 'abspeed_options', 'abwarm_cfg', 'abmon_on', 'abspeed_upd_mode' ) );
	$f( '1AB Speed & Care (nur lesen)', false, array( 'abbk_freq', 'abbk_max', 'abbk_rule', 'abbk_last_info', 'abwarm_last', 'abmon_state' ) );
	$f( '1AB Spamschutz', true, array( 'abspam_options' ) );
	$f( '1AB Statistik', array( 'def_days', 'live_show', 'live_span', 'hide_tabs' ), array( 'mini_statistik' ) );
	$f( 'Theme', true, array( 'theme_mods_' . get_stylesheet() ) );
	$f( 'Etsy Hub', true, array( 'mindoflove_etsy_extra_shops' ) );
	$f( 'Etsy Hub (nur lesen)', false, array( 'mindoflove_etsy_shop_url', 'mindoflove_etsy_last_sync' ) );
	return $e;
}

const AB_ANB_MASKE = '(geschützt)';

/** Geschützte Felder und Mailadressen ausblenden. */
function ab_anb_ohne_geheimes( $w ) {
	if ( is_object( $w ) ) {
		$w = (array) $w;
	}
	if ( is_string( $w ) ) {
		return preg_replace( '~[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}~i', AB_ANB_MASKE, $w );
	}
	if ( ! is_array( $w ) ) {
		return $w;
	}
	$r = array();
	foreach ( $w as $k => $v ) {
		$r[ $k ] = is_string( $k ) && preg_match( AB_ANB_GEHEIM, $k ) ? AB_ANB_MASKE : ab_anb_ohne_geheimes( $v );
	}
	return $r;
}

/** Felder, die zu WordPress selbst gehören und beim Theme nicht änderbar sind. */
const AB_ANB_THEME_FEST = array( '0', 'nav_menu_locations', 'sidebars_widgets', 'custom_css_post_id' );

/** Neuen Wert gegen den alten prüfen: gleiche Art, kein neues Skript, kein fremdes Ziel. @return mixed|WP_Error */
function ab_anb_wert_pruefen( $neu, $alt, $tiefe = 0 ) {
	if ( $tiefe > 6 ) {
		return new WP_Error( 'wert', 'Zu tief verschachtelt.' );
	}
	if ( is_array( $alt ) && ! is_array( $neu ) || is_object( $alt ) ) {
		return new WP_Error( 'wert', 'Die Art passt nicht zum bisherigen Wert (Liste erwartet).' );
	}
	if ( is_array( $neu ) ) {
		if ( null !== $alt && ! is_array( $alt ) ) {
			return new WP_Error( 'wert', 'Die Art passt nicht zum bisherigen Wert.' );
		}
		$r = array();
		foreach ( $neu as $k => $v ) {
			$vorher = is_array( $alt ) && array_key_exists( $k, $alt ) ? $alt[ $k ] : null;
			if ( is_string( $k ) && preg_match( AB_ANB_GEHEIM, $k ) ) {
				continue; // Geschützte Felder kommen unten aus dem alten Stand zurück.
			}
			$x = ab_anb_wert_pruefen( $v, $vorher, $tiefe + 1 );
			if ( is_wp_error( $x ) ) {
				return $x;
			}
			$r[ $k ] = $x;
		}
		foreach ( (array) $alt as $k => $v ) {
			if ( is_string( $k ) && preg_match( AB_ANB_GEHEIM, $k ) ) {
				$r[ $k ] = $v;
			}
		}
		return $r;
	}
	if ( null !== $neu && ! is_scalar( $neu ) ) {
		return new WP_Error( 'wert', 'Ungültiger Wert.' );
	}
	// An die bisherige Art angleichen (viele Plugins speichern Zahlen und Schalter als Text).
	if ( is_bool( $alt ) ) {
		return (bool) $neu;
	}
	if ( is_int( $alt ) && is_numeric( $neu ) ) {
		return (int) $neu;
	}
	if ( is_float( $alt ) && is_numeric( $neu ) ) {
		return (float) $neu;
	}
	if ( is_string( $alt ) && ! is_string( $neu ) ) {
		return is_bool( $neu ) ? ( $neu ? '1' : '0' ) : (string) $neu;
	}
	if ( ( is_int( $alt ) || is_float( $alt ) ) ) {
		return new WP_Error( 'wert', 'Hier wird eine Zahl erwartet.' );
	}
	if ( is_string( $neu ) ) {
		$a = is_string( $alt ) ? $alt : '';
		foreach ( array( ab_anb_html_pruefen( $neu, $a ), ab_anb_css_pruefen_wenn_neu( $neu, $a ), ab_anb_ziele_pruefen( $neu, $a ), ab_anb_partner_pruefen( $neu, $a ) ) as $x ) {
			if ( is_wp_error( $x ) ) {
				return $x;
			}
		}
	}
	return $neu;
}

/** Manche Einstellungen enthalten CSS; diese wenigen Muster sind nirgends erwünscht. */
function ab_anb_css_pruefen_wenn_neu( $neu, $alt ) {
	foreach ( array( '@import', 'javascript:', 'expression(' ) as $v ) {
		if ( substr_count( strtolower( $neu ), $v ) > substr_count( strtolower( $alt ), $v ) ) {
			return new WP_Error( 'wert', '„' . $v . '“ ist nicht erlaubt.' );
		}
	}
	return true;
}

function ab_anb_w_einstellungen( array $a ) {
	$alle = ab_anb_einstellungen();
	if ( ! isset( $a['name'] ) ) {
		$l = array();
		foreach ( $alle as $n => $d ) {
			$s = ab_anb_lies( 'option', $n );
			if ( $s['da'] ) {
				$l[] = array(
					'name'     => $n,
					'gruppe'   => $d[0],
					'aendern'  => true === $d[1] ? 'ja' : ( $d[1] ? 'nur: ' . implode( ', ', $d[1] ) : 'nein' ),
					'zeichen'  => strlen( (string) wp_json_encode( $s['wert'] ) ),
				);
			}
		}
		return array( 'einstellungen' => $l );
	}
	$n = $a['name'];
	if ( ! isset( $alle[ $n ] ) ) {
		return new WP_Error( 'gesperrt', 'Diese Einstellung ist nicht freigegeben.' );
	}
	$s = ab_anb_lies( 'option', $n );
	$w = $s['da'] ? ab_anb_ohne_geheimes( $s['wert'] ) : null;
	if ( isset( $a['feld'] ) ) {
		$w = is_array( $w ) && array_key_exists( $a['feld'], $w ) ? $w[ $a['feld'] ] : null;
	}
	$json = (string) wp_json_encode( $w, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	$ab   = isset( $a['ab'] ) ? $a['ab'] : 0;
	return array(
		'name'      => $n,
		'vorhanden' => $s['da'],
		'wert_json' => mb_substr( $json, $ab, AB_ANB_STUECK ),
		'weiter_ab' => $ab + AB_ANB_STUECK < mb_strlen( $json ) ? $ab + AB_ANB_STUECK : null,
	);
}

function ab_anb_w_einstellung_speichern( array $a ) {
	$alle = ab_anb_einstellungen();
	$n    = $a['name'];
	if ( ! isset( $alle[ $n ] ) || false === $alle[ $n ][1] ) {
		return new WP_Error( 'gesperrt', 'Diese Einstellung darf nicht geändert werden.' );
	}
	$neu = json_decode( $a['wert_json'], true, 32 );
	if ( JSON_ERROR_NONE !== json_last_error() || null === $neu ) {
		return new WP_Error( 'json', '„wert_json“ ist kein gültiges JSON.' );
	}
	// Ausgeblendetes darf nicht als neuer Wert zurückgeschrieben werden (geschützte Felder bleiben ohnehin erhalten).
	$pruefe = (array) $neu;
	$maske  = false;
	array_walk_recursive(
		$pruefe,
		static function ( $v, $k ) use ( &$maske ) {
			if ( is_string( $v ) && false !== strpos( $v, AB_ANB_MASKE ) && ! ( is_string( $k ) && preg_match( AB_ANB_GEHEIM, $k ) ) ) {
				$maske = true;
			}
		}
	);
	if ( $maske || ( is_string( $neu ) && false !== strpos( $neu, AB_ANB_MASKE ) ) ) {
		return new WP_Error( 'maske', 'Der Wert enthält ausgeblendete Angaben (' . AB_ANB_MASKE . '). Diese Stelle kann nur ein Mensch ändern.' );
	}
	$s    = ab_anb_lies( 'option', $n );
	$alt  = $s['da'] ? $s['wert'] : null;
	$feld = isset( $a['feld'] ) ? $a['feld'] : null;
	$fest = 0 === strpos( $n, 'theme_mods_' ) ? AB_ANB_THEME_FEST : array();
	if ( null !== $feld ) {
		if ( preg_match( AB_ANB_GEHEIM, $feld ) || in_array( $feld, $fest, true ) || ( is_array( $alle[ $n ][1] ) && ! in_array( $feld, $alle[ $n ][1], true ) ) ) {
			return new WP_Error( 'gesperrt', 'Dieses Feld darf nicht geändert werden.' );
		}
		if ( null !== $alt && ! is_array( $alt ) ) {
			return new WP_Error( 'feld', 'Diese Einstellung hat keine Felder.' );
		}
		$geprueft = ab_anb_wert_pruefen( $neu, isset( $alt[ $feld ] ) ? $alt[ $feld ] : null );
		if ( is_wp_error( $geprueft ) ) {
			return $geprueft;
		}
		$ganz          = (array) $alt;
		$ganz[ $feld ] = $geprueft;
	} else {
		if ( is_array( $alle[ $n ][1] ) || $fest ) {
			return new WP_Error( 'feld', 'Hier bitte ein einzelnes „feld“ ändern.' );
		}
		$ganz = ab_anb_wert_pruefen( $neu, $alt );
		if ( is_wp_error( $ganz ) ) {
			return $ganz;
		}
	}
	return ab_anb_aendere(
		'option',
		$n,
		array(
			'da'   => true,
			'wert' => $ganz,
		)
	);
}

/** Zusammengefasste Zahlen aus 1AB Statistik. Keine Besucher-Kennungen, keine Einzelzeilen. */
function ab_anb_w_statistik( array $a ) {
	global $wpdb;
	if ( ! class_exists( 'Mini_Statistik' ) ) {
		return new WP_Error( 'fehlt', '1AB Statistik ist hier nicht aktiv.' );
	}
	$t      = $wpdb->prefix . 'mini_statistik';
	$o      = Mini_Statistik::opts();
	$tage   = isset( $a['tage'] ) ? $a['tage'] : 30;
	$von    = gmdate( 'Y-m-d', time() - ( $tage - 1 ) * DAY_IN_SECONDS );
	$mensch = is_callable( array( 'Mini_Statistik', 'human_where' ) ) ? Mini_Statistik::human_where() : " AND via<>'bot'";
	$wo     = $wpdb->prepare( 'day >= %s', $von );
	if ( isset( $a['seite'] ) ) {
		$wo .= $wpdb->prepare( ' AND site = %s', preg_replace( '/^www\./', '', strtolower( $a['seite'] ) ) );
	}
	$wo_v  = "$wo AND kind='view'$mensch";
	$liste = static function ( $sql ) use ( $wpdb ) {
		return $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore
	};
	$r = array(
		'zeitraum'    => array( 'von' => $von, 'tage' => $tage ),
		'speichert'   => Mini_Statistik::stores( $o ),
		'gesamt'      => $liste( "SELECT COUNT(*) AS aufrufe, COUNT(DISTINCT visitor) AS besucher FROM $t WHERE $wo_v" ),
		'je_tag'      => $liste( "SELECT day AS tag, COUNT(*) AS aufrufe, COUNT(DISTINCT visitor) AS besucher FROM $t WHERE $wo_v GROUP BY day ORDER BY day" ),
		'je_website'  => $liste( "SELECT site AS website, COUNT(*) AS aufrufe, COUNT(DISTINCT visitor) AS besucher FROM $t WHERE $wo_v GROUP BY site ORDER BY aufrufe DESC" ),
		'seiten'      => $liste( "SELECT site AS website, path AS pfad, COUNT(*) AS aufrufe FROM $t WHERE $wo_v GROUP BY site, path ORDER BY aufrufe DESC LIMIT 40" ),
		'herkunft'    => $liste( "SELECT ref AS von, COUNT(*) AS aufrufe FROM $t WHERE $wo_v AND ref <> '' GROUP BY ref ORDER BY aufrufe DESC LIMIT 20" ),
		'geraete'     => $liste( "SELECT device AS geraet, COUNT(*) AS aufrufe FROM $t WHERE $wo_v GROUP BY device ORDER BY aufrufe DESC" ),
		'laender'     => $liste( "SELECT cc AS land, COUNT(*) AS aufrufe FROM $t WHERE $wo_v AND cc <> '' GROUP BY cc ORDER BY aufrufe DESC LIMIT 20" ),
		'klickziele'  => $liste( "SELECT site AS website, target AS ziel, COUNT(*) AS klicks FROM $t WHERE $wo AND kind='click' GROUP BY site, target ORDER BY klicks DESC LIMIT 30" ),
	);
	if ( ! $r['speichert'] ) {
		$r['hinweis'] = 'Diese Seite speichert selbst keine Zahlen. Die Zahlen liegen bei der Zentrale' . ( ! empty( $o['hub_url'] ) ? ' (' . wp_parse_url( $o['hub_url'], PHP_URL_HOST ) . ')' : '' ) . '.';
	}
	return $r;
}
