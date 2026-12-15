<?php
/**
 * Tierhilfe – Bildlupe für Hochkantbilder im Text (figure.rh-hoch mit a.rh-zoom). Gestaltung und Skript liegen in lupe/
 * und werden nur auf Seiten mit solchen Bildern verkleinert direkt in die Seite geschrieben: keine zusätzliche Anfrage.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Braucht diese Seite die Lupe? Nicht, solange noch das frühere Plugin „1AB Bildlupe“ läuft.
 */
function tierhilfe_lupe_noetig() {
	static $noetig = null;
	if ( null === $noetig ) {
		$beitrag = is_singular() ? get_post() : null;
		$noetig  = $beitrag && false !== strpos( $beitrag->post_content, 'rh-hoch' ) && tierhilfe_wert( 'bildlupe' )
			&& false === strpos( implode( ' ', (array) get_option( 'active_plugins', array() ) ), 'bildlupe' );
	}
	return $noetig;
}

/**
 * Inhalt einer verkleinerten Datei aus lupe/ ohne den Kopfkommentar.
 *
 * @param string $datei Dateiname.
 * @return string
 */
function tierhilfe_lupe_datei( $datei ) {
	$pfad   = get_template_directory() . '/lupe/' . $datei;
	$inhalt = is_readable( $pfad ) ? (string) file_get_contents( $pfad ) : '';
	return trim( (string) preg_replace( '#^/\*!.*?\*/#s', '', $inhalt ) );
}

/**
 * Gestaltung in den Kopf, damit die Bilder von Anfang an richtig stehen.
 */
function tierhilfe_lupe_css() {
	if ( ! tierhilfe_lupe_noetig() ) {
		return;
	}
	$css = str_replace( 'LEITURL', rawurlencode( tierhilfe_wert( 'farbe_leit' ) ), tierhilfe_lupe_datei( 'th-lupe.min.css' ) );
	// Eigener Griff: bleibt außerhalb der gemeinsamen Datei, damit diese auf allen Seiten dieselbe ist.
	wp_register_style( 'th-lupe', false, array(), tierhilfe_version() );
	wp_enqueue_style( 'th-lupe' );
	wp_add_inline_style( 'th-lupe', $css );
}
add_action( 'wp_enqueue_scripts', 'tierhilfe_lupe_css', 30 );

/**
 * Skript ans Ende der Seite.
 */
function tierhilfe_lupe_js() {
	if ( ! tierhilfe_lupe_noetig() ) {
		return;
	}
	$texte = wp_json_encode( array( __( 'Large image', 'tierhilfe' ), __( 'Close', 'tierhilfe' ) ) );
	wp_print_inline_script_tag( 'window.thLupe=' . $texte . ';' . tierhilfe_lupe_datei( 'th-lupe.min.js' ), array( 'id' => 'th-lupe' ) );
}
add_action( 'wp_footer', 'tierhilfe_lupe_js', 30 );
