<?php
/**
 * Tierhilfe – Feinheiten im Seitentext.
 *
 * Aufgabe: Knopf zur Übersichtsseite im Unterstützen-Kasten der Startseite; Querformat-Fotos für 16:9 kennzeichnen.
 * Die gespeicherten Seiten und Beiträge werden nicht verändert.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Knopf am Ende des ersten fh-/al-/mh-join-Abschnitts.
 *
 * @param string $inhalt Seitentext.
 * @return string
 */
function tierhilfe_join_knopf( $inhalt ) {
	if ( is_admin() || ! is_front_page() || ! preg_match( '/class="(?:fh|al|mh)-join\b/', $inhalt, $fund, PREG_OFFSET_CAPTURE ) ) {
		return $inhalt;
	}
	$url  = (string) tierhilfe_wert( 'start_join_url' );
	$text = trim( (string) tierhilfe_wert( 'start_join_text' ) );
	$ende = strpos( $inhalt, '</section>', $fund[0][1] );
	if ( '' === $url || '' === $text || false === $ende ) {
		return $inhalt;
	}
	$zu = strrpos( substr( $inhalt, 0, $ende ), '</div>' );
	if ( false === $zu || $zu < $fund[0][1] ) {
		$zu = $ende;
	}
	$knopf = '<p class="th-join__mehr"><a class="th-knopf" href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a></p>';
	return substr( $inhalt, 0, $zu ) . $knopf . substr( $inhalt, $zu );
}
add_filter( 'the_content', 'tierhilfe_join_knopf', 30 );

/**
 * Querformat-Fotos im Text bekommen die Klasse th-quer (Darstellung in css/bilder.css).
 *
 * @param string $inhalt Beitragstext.
 * @return string
 */
function tierhilfe_bilder_quer( $inhalt ) {
	if ( is_admin() || is_feed() || ! is_singular() || is_front_page() || false === strpos( $inhalt, '<img' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $inhalt;
	}
	$bilder = new WP_HTML_Tag_Processor( $inhalt );
	while ( $bilder->next_tag( 'img' ) ) {
		$breite = (int) $bilder->get_attribute( 'width' );
		$hoehe  = (int) $bilder->get_attribute( 'height' );
		$quelle = (string) $bilder->get_attribute( 'src' );
		$klasse = (string) $bilder->get_attribute( 'class' );
		if ( $breite < 500 || $hoehe < 1 || $breite / $hoehe < 1.2 || $breite / $hoehe > 2 ) {
			continue;
		}
		if ( ! preg_match( '/\.(?:jpe?g|webp)(?:\?|$)/i', $quelle ) || preg_match( '/\b(?:alignleft|alignright|sab-|ab-|rh-)/', $klasse ) ) {
			continue;
		}
		$bilder->add_class( 'th-quer' );
		if ( $bilder->get_attribute( 'srcset' ) ) {
			$bilder->set_attribute( 'sizes', '(max-width: 760px) 100vw, 720px' );
		}
	}
	return $bilder->get_updated_html();
}
add_filter( 'the_content', 'tierhilfe_bilder_quer', 31 );
