<?php
/**
 * Tierhilfe – Nachtmodus: eigene Farben der Seite und eigenes Logo. Die Gestaltung liegt in css/nacht.css
 * (Teil der gebündelten Datei, also ohne zusätzliche Anfrage).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eigene Nachtfarben als CSS-Variablen, nur wenn im Customizer gesetzt.
 */
function tierhilfe_nacht_farben() {
	if ( ! tierhilfe_wert( 'nachtmodus' ) ) {
		return;
	}
	// Fuß etwas dunkler als am Tag.
	$css = '--th-nacht-fuss:color-mix(in srgb,' . tierhilfe_wert( 'farbe_fuss' ) . ' 62%,#000);';
	foreach ( array( 'link', 'knopf' ) as $teil ) {
		$farbe = tierhilfe_wert( 'nacht_' . $teil );
		if ( $farbe ) {
			$css .= '--th-nacht-' . $teil . ':' . $farbe . ';';
		}
	}
	wp_add_inline_style( 'tierhilfe', ':root{' . $css . '}' );
}
add_action( 'wp_enqueue_scripts', 'tierhilfe_nacht_farben', 25 );

/**
 * Logo für den Nachtmodus als <picture>: Der Browser lädt nur eines der beiden Bilder.
 *
 * @param string $html Ausgabe von get_custom_logo().
 * @return string
 */
function tierhilfe_nacht_logo( $html ) {
	$bild = tierhilfe_wert( 'nachtmodus' ) ? tierhilfe_wert( 'nacht_logo' ) : 0;
	$url  = $bild ? wp_get_attachment_image_url( $bild, 'full' ) : '';
	if ( ! $url ) {
		return $html;
	}
	$quelle = '<source media="(prefers-color-scheme: dark)" srcset="' . esc_url( $url ) . '">';
	return (string) preg_replace_callback(
		'/<img\b[^>]*>/',
		function ( $treffer ) use ( $quelle ) {
			return '<picture>' . $quelle . $treffer[0] . '</picture>';
		},
		$html,
		1
	);
}
add_filter( 'get_custom_logo', 'tierhilfe_nacht_logo' );
