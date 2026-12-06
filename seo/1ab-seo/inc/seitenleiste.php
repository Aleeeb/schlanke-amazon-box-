<?php
/**
 * Seitenleiste: Themenlisten (Menü-Widgets) und Produkt-Widgets mit Rotation.
 * Wird nur auf Knopfdruck eingerichtet und verändert nur die Seitenleiste (sidebar-1), nicht die Fußzeile.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Themenlisten für rattenhilfe.net (Seiten-IDs, Kategorie für „Alle Artikel“).
 *
 * @return array
 */
function ab_seo_sb_themen() {
	return array(
		array( 'Soforthilfe im Haus', 'praevention', array( 1015, 1016, 1069, 1049, 1018, 1017, 1041, 1043 ) ),
		array( 'Methoden im Vergleich', 'methoden', array( 1007, 1044, 1040, 1092, 1075, 1030 ) ),
		array( 'Arten erkennen', 'arten', array( 1028, 1095, 1034, 1027, 1013, 1094, 1078, 1020, 1079 ) ),
		array( 'Natürliche Helfer', 'natuerliche-feinde', array( 1062, 1010, 1080, 1093, 1025, 1050 ) ),
		array( 'Mythen geprüft', 'mythen', array( 1024, 1037, 1056, 1057, 1068, 1081, 1008, 1009 ) ),
		array( 'Verhalten verstehen', 'lebensweise', array( 1019, 1086, 1087, 1084, 1098, 1099 ) ),
		array( 'Gesundheit ohne Panik', 'randthemen', array( 1026, 1048, 1073, 1066, 1070, 1089 ) ),
	);
}

/**
 * Seitenleiste einrichten.
 *
 * @return string Meldung.
 */
function ab_seo_seitenleiste_setzen() {
	$sb    = get_option( 'sidebars_widgets', array() );
	$alt   = (array) get_option( 'ab_seo_sb_widgets', array() );
	$nav   = (array) get_option( 'widget_nav_menu', array() );
	$html  = (array) get_option( 'widget_custom_html', array() );
	$such  = (array) get_option( 'widget_search', array() );
	$neu   = array();
	$haupt = (array) ( $sb['sidebar-1'] ?? array() );

	// Früher von uns angelegte Widgets entfernen.
	foreach ( $alt as $wid ) {
		if ( preg_match( '/^(nav_menu|custom_html)-(\d+)$/', $wid, $m ) ) {
			if ( 'nav_menu' === $m[1] ) {
				unset( $nav[ (int) $m[2] ] );
			} else {
				unset( $html[ (int) $m[2] ] );
			}
		}
	}
	$haupt = array_values( array_diff( $haupt, $alt ) );
	$gemerkt = array();

	$frei = function ( $liste, $ab ) {
		$n = $ab;
		while ( isset( $liste[ $n ] ) ) {
			++$n;
		}
		return $n;
	};

	// Suche behalten oder anlegen.
	$suche = '';
	foreach ( $haupt as $w ) {
		if ( 0 === strpos( $w, 'search-' ) ) {
			$suche = $w;
			break;
		}
	}
	if ( '' === $suche ) {
		$n          = $frei( $such, 2 );
		$such[ $n ] = array( 'title' => '' );
		$suche      = 'search-' . $n;
	}
	update_option( 'widget_search', $such + array( '_multiwidget' => 1 ) );

	$reihe = array( $suche );
	$ids   = array();
	foreach ( ab_seo_sb_themen() as $t ) {
		$punkte = array();
		foreach ( $t[2] as $id ) {
			if ( get_post( $id ) && 'publish' === get_post_status( $id ) ) {
				$punkte[] = array( 'type' => 'post_type', 'object' => 'page', 'id' => $id, 'title' => get_the_title( $id ) );
			}
		}
		$kat = get_category_by_slug( $t[1] );
		if ( $kat ) {
			$punkte[] = array( 'type' => 'taxonomy', 'object' => 'category', 'id' => $kat->term_id, 'title' => 'Alle Artikel dazu →' );
		}
		if ( count( $punkte ) < 2 ) {
			continue;
		}
		$menue = ab_seo_menue_bauen( 'Seitenleiste: ' . $t[0], $punkte );
		if ( ! $menue ) {
			continue;
		}
		$n         = $frei( $nav, 3 );
		$nav[ $n ] = array( 'title' => $t[0], 'nav_menu' => $menue );
		$ids[ $t[1] ] = 'nav_menu-' . $n;
		$gemerkt[] = 'nav_menu-' . $n;
	}

	// Produkt-Widgets (Rotation, A/B/C…-Test). Leer, solange keine Produkte eingetragen sind.
	$prod = array();
	foreach ( array( 'Buchtipp' => '[amz_widget typ="rotation" marke="Buchtipp"]', 'Zum Weiterlesen' => '[amz_widget typ="rotation" marke="Zum Weiterlesen"]' ) as $titel => $code ) {
		$n          = $frei( $html, 3 );
		$html[ $n ] = array( 'title' => '', 'content' => $code );
		$prod[]     = 'custom_html-' . $n;
		$gemerkt[]  = 'custom_html-' . $n;
	}

	$reste = array();
	foreach ( $haupt as $w ) {
		if ( 0 === strpos( $w, 'ab_' ) ) {
			$reste[] = $w; // Hinweis zu Affiliate-Links und Naturschutz-Organisationen.
		}
	}
	$reihe = array_merge(
		$reihe,
		array_filter( array( $ids['praevention'] ?? '', $ids['methoden'] ?? '' ) ),
		array( $prod[0] ),
		array_filter( array( $ids['arten'] ?? '', $ids['natuerliche-feinde'] ?? '', $ids['mythen'] ?? '', $ids['lebensweise'] ?? '', $ids['randthemen'] ?? '' ) ),
		array( $prod[1] ),
		$reste
	);

	update_option( 'widget_nav_menu', $nav + array( '_multiwidget' => 1 ) );
	update_option( 'widget_custom_html', $html + array( '_multiwidget' => 1 ) );
	$sb['sidebar-1'] = $reihe;
	update_option( 'sidebars_widgets', $sb );
	update_option( 'ab_seo_sb_widgets', $gemerkt );
	return 'Seitenleiste eingerichtet: ' . count( $ids ) . ' Themenlisten, 2 Produkt-Widgets (Rotation).';
}
