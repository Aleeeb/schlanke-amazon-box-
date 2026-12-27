<?php
/**
 * Plugin Name: 1AB Bildausschnitt
 * Description: Waehlt je Foto den 16:9-Ausschnitt im Artikeltext (geprueft am 27.12.2026), auch fuer die Beitragsbilder in den Uebersichtskacheln. Fotos mit Schrift, Grafiken und Produktbilder werden ganz gezeigt. Deaktivieren stellt den alten Zustand her; Bilder und Artikel bleiben unveraendert.
 * Version: 1.1.0
 * Author: Alexander (1AB)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ab1_ausschnitt_liste() {
	static $liste = null;
	if ( null === $liste ) {
		$liste = json_decode( (string) file_get_contents( __DIR__ . '/ausschnitte.json' ), true );
		$liste = is_array( $liste ) ? $liste : array();
	}
	return $liste;
}

// Laeuft nach dem Theme (Prioritaet 31), das Querformat-Fotos mit der Klasse th-quer versieht.
function ab1_ausschnitt_filter( $inhalt ) {
	if ( is_admin() || is_feed() || false === strpos( $inhalt, 'th-quer' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $inhalt;
	}
	$liste = ab1_ausschnitt_liste();
	$html  = new WP_HTML_Tag_Processor( $inhalt );
	while ( $html->next_tag( 'img' ) ) {
		$klasse = ' ' . (string) $html->get_attribute( 'class' ) . ' ';
		if ( false === strpos( $klasse, ' th-quer ' ) ) {
			continue;
		}
		$pfad = (string) wp_parse_url( (string) $html->get_attribute( 'src' ), PHP_URL_PATH );
		$name = strtolower( rawurldecode( basename( $pfad ) ) );
		$name = (string) preg_replace( array( '/\.(?:avif|webp)$/', '/\.(?:jpe?g|webp)$/', '/-\d+x\d+$/' ), '', $name );
		if ( ! isset( $liste[ $name ] ) ) {
			continue;
		}
		$wert = (string) $liste[ $name ];
		$stil = rtrim( (string) $html->get_attribute( 'style' ), '; ' );
		$stil = '' === $stil ? '' : $stil . ';';
		if ( 'g' === $wert || 'w' === $wert ) {
			$html->add_class( 'th-ganz' );
			$stil .= 'object-fit:contain!important';
			if ( 'w' === $wert ) {
				$stil .= ';background:#fff';
			}
		} else {
			$stil .= 'object-position:50% ' . (int) $wert . '%';
		}
		$html->set_attribute( 'style', $stil );
	}
	return $html->get_updated_html();
}
add_filter( 'the_content', 'ab1_ausschnitt_filter', 32 );

// Kacheln (Groesse medium_large) schneiden auf 3:2: Schrift, Logo und Plakate ganz zeigen, Koepfe nach oben ruecken.
function ab1_ausschnitt_kachel( $html, $post_id, $bild_id, $groesse ) {
	static $liste = null;
	if ( is_admin() || 'medium_large' !== $groesse || '' === $html || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $html;
	}
	if ( null === $liste ) {
		$liste = json_decode( (string) file_get_contents( __DIR__ . '/kacheln.json' ), true );
		$liste = is_array( $liste ) ? $liste : array();
	}
	$bild = new WP_HTML_Tag_Processor( $html );
	if ( ! $bild->next_tag( 'img' ) ) {
		return $html;
	}
	$name = strtolower( rawurldecode( basename( (string) wp_parse_url( (string) $bild->get_attribute( 'src' ), PHP_URL_PATH ) ) ) );
	$name = (string) preg_replace( array( '/\.(?:avif|webp)(?=\.\w+$)/', '/\.(?:jpe?g|webp|png|avif)$/', '/-\d+x\d+$/' ), '', $name );
	if ( ! isset( $liste[ $name ] ) ) {
		return $html;
	}
	$wert = (string) $liste[ $name ];
	$bild->set_attribute( 'style', 'g' === $wert ? 'object-fit:contain' : 'object-position:50% ' . (int) $wert . '%' );
	return $bild->get_updated_html();
}
add_filter( 'post_thumbnail_html', 'ab1_ausschnitt_kachel', 20, 4 );