<?php
/**
 * Tierhilfe – dritter Knopf im Kopf als ABC-Test: a „Unterstützen“ (Herz), b „Teilen“, c „Größere Schrift“.
 * Die Variante wechselt täglich und wird erst im Browser gewählt (Seiten liegen im Cache). Gezählt wird im
 * Statistik-Plugin über das Ereignis „th-drei“. Zum Ansehen: ?th-drei=a, b oder c (zählt nicht).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Der Knopf. Ohne JavaScript bleibt er versteckt.
 */
function tierhilfe_dritter_knopf() {
	if ( ! apply_filters( 'tierhilfe_dritter_knopf', true ) ) {
		return;
	}
	// Artikel mit Seitenleiste: von dort holt das Herz die Partnerlinks, wenn die Seite selbst keine hat.
	$quellen = array();
	foreach ( get_posts( array( 'post_type' => array( 'post', 'page' ), 'numberposts' => 4, 'post__not_in' => array( (int) get_option( 'page_on_front' ) ), 'suppress_filters' => false ) ) as $p ) {
		$quellen[] = wp_make_link_relative( get_permalink( $p ) );
	}
	echo '<button type="button" class="th-drei-knopf" hidden aria-haspopup="dialog" aria-expanded="false" data-quellen="' . esc_attr( wp_json_encode( $quellen ) ) . '"></button>';
}

/**
 * Skript laden.
 */
function tierhilfe_dritter_knopf_dateien() {
	if ( ! apply_filters( 'tierhilfe_dritter_knopf', true ) ) {
		return;
	}
	wp_enqueue_script(
		'tierhilfe-drei',
		get_template_directory_uri() . '/js/th-drei.js',
		array(),
		tierhilfe_version(),
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}
add_action( 'wp_enqueue_scripts', 'tierhilfe_dritter_knopf_dateien', 32 );
