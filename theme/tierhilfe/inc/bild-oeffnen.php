<?php
/**
 * Tierhilfe – Bilder im Text sind anklickbar und öffnen die große Datei (dort kann man am Handy und am Rechner vergrößern).
 * Hochkantbilder bekommen die Klasse th-hochbild: Am Handy stehen sie in voller Breite (css/bilder.css).
 * Nur Bilder aus der Mediathek (wp-image-…); Bilder, die schon verlinkt sind, bleiben unverändert.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ein Bild verlinken und bei Hochformat für das Handy vorbereiten.
 *
 * @param string $ganz Das img-Tag oder ein picture-Element.
 * @return string
 */
function tierhilfe_bild_verlinken( $ganz ) {
	if ( ! preg_match( '#<img\b[^>]*>#i', $ganz, $i ) || ! preg_match( '/\sclass="[^"]*\bwp-image-(\d+)\b[^"]*"/', $i[0], $k ) ) {
		return $ganz;
	}
	$img = $i[0];
	$b   = preg_match( '/\swidth="(\d+)"/', $img, $m ) ? (int) $m[1] : 0;
	$h   = preg_match( '/\sheight="(\d+)"/', $img, $m ) ? (int) $m[1] : 0;
	// Zeichen und kleine Grafiken nicht verlinken.
	if ( $b && $h && max( $b, $h ) < 200 ) {
		return $ganz;
	}
	$url = wp_get_attachment_image_url( (int) $k[1], 'full' );
	if ( ! $url ) {
		return $ganz;
	}
	if ( $h > $b && $b > 0 ) {
		$neu  = str_replace( $k[0], str_replace( 'class="', 'class="th-hochbild ', $k[0] ), $img );
		$satz = wp_get_attachment_image_srcset( (int) $k[1], 'full' );
		if ( $satz ) {
			$neu = (string) preg_replace( '/\s(srcset|sizes)="[^"]*"/', '', $neu );
			$neu = preg_replace( '/<img\b/', '<img srcset="' . esc_attr( $satz ) . '" sizes="(max-width: 700px) 92vw, ' . $b . 'px"', $neu, 1 );
		}
		$ganz = str_replace( $img, $neu, $ganz );
	}
	return '<a class="th-bild-link" href="' . esc_url( $url ) . '">' . $ganz . '</a>';
}

/**
 * Alle freien Bilder im Beitragstext. Vorhandene Links und Knöpfe werden übersprungen.
 *
 * @param string $inhalt Fertiger Beitragstext.
 * @return string
 */
function tierhilfe_bilder_anklickbar( $inhalt ) {
	if ( is_admin() || is_feed() || ! is_singular() || false === strpos( $inhalt, 'wp-image-' ) ) {
		return $inhalt;
	}
	$neu = preg_replace_callback(
		'#<(a|button|script|noscript|template)\b[^>]*>.*?</\1>|<picture\b[^>]*>.*?</picture>|<img\b[^>]*>#is',
		function ( $t ) {
			return empty( $t[1] ) ? tierhilfe_bild_verlinken( $t[0] ) : $t[0];
		},
		$inhalt
	);
	return null === $neu ? $inhalt : $neu;
}
add_filter( 'the_content', 'tierhilfe_bilder_anklickbar', 24 );
