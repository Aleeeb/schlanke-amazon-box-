<?php
/**
 * 1AB Speed – Testmodus und Vergleichsansicht
 *
 * Testmodus (Einstellung „testmode“): Die Funktionen aus abspeed_testable() (alles Neue und alles, was Aussehen oder
 * Verhalten ändern kann) wirken nur für angemeldete Admins. Besucher sehen die Seite wie vorher.
 * So kann man neue Schalter auf der echten Seite prüfen, bevor sie für alle gelten.
 *
 * Vergleichsansicht für Admins (Adresse anhängen):
 *   ?abspeed=off   Seite ganz ohne 1AB Speed
 *   ?abspeed=test  Seite mit allen eingeschalteten Funktionen (auch wenn der Testmodus aus ist; nützlich, weil
 *                  Cloudflare angemeldeten Admins sonst manchmal die zwischengespeicherte Besucherfassung zeigt)
 * Solche Ansichten werden nie zwischengespeichert (no-store, DONOTCACHEPAGE), damit Besucher sie nicht bekommen.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** '' = Backend/unklar (keine Änderung), 'off' = ohne 1AB Speed, 'tester' = alles an, 'visitor' = Besucher */
function abspeed_view_mode() {
	static $memo = null;
	if ( isset( $GLOBALS['abspeed_view_mode_force'] ) ) { return $GLOBALS['abspeed_view_mode_force']; } // nur für Tests
	if ( null !== $memo ) { return $memo; }
	if ( is_admin() ) { return ''; } // Einstellungsseite zeigt die gespeicherten Werte
	$ready = function_exists( 'did_action' ) && did_action( 'init' ) && function_exists( 'is_user_logged_in' );
	if ( ! $ready ) { return 'visitor'; } // sehr früh: vorsichtig wie bei Besuchern (wird später neu bestimmt)
	$admin = is_user_logged_in() && current_user_can( 'manage_options' );
	$q     = isset( $_GET['abspeed'] ) ? strtolower( (string) $_GET['abspeed'] ) : ''; // phpcs:ignore
	if ( $admin && $q === 'off' ) { $memo = 'off'; }
	elseif ( $admin && ( $q === 'test' || abspeed_testmode_on() ) ) { $memo = 'tester'; }
	else { $memo = 'visitor'; }
	return $memo;
}
function abspeed_testmode_on() {
	$o = get_option( 'abspeed_options', array() );
	return is_array( $o ) && ! empty( $o['testmode'] );
}
/* Test- und Vergleichsansichten nie zwischenspeichern */
add_action( 'template_redirect', 'abspeed_view_nocache', 0 );
function abspeed_view_nocache() {
	$m = abspeed_view_mode();
	$q = isset( $_GET['abspeed'] ) ? (string) $_GET['abspeed'] : ''; // phpcs:ignore
	if ( $m === 'off' || ( $m === 'tester' && ( abspeed_testmode_on() || $q !== '' ) ) ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'X-1AB-Speed: ' . ( $m === 'off' ? 'aus' : 'test' ) );
		}
	}
}

/* Leiste oben (nur Admins im Frontend): nur im Testmodus oder in der Vergleichsansicht (?abspeed=…) */
add_action( 'admin_bar_menu', 'abspeed_view_adminbar', 90 );
function abspeed_view_adminbar( $bar ) {
	if ( is_admin() || ! current_user_can( 'manage_options' ) || ! is_object( $bar ) ) { return; }
	$m     = abspeed_view_mode();
	// Die Leiste ist voll: Eintrag nur, solange er vor etwas warnt (Testmodus oder Vergleichsansicht).
	if ( ! abspeed_testmode_on() && ! isset( $_GET['abspeed'] ) ) { return; } // phpcs:ignore
	$title = $m === 'off' ? '1AB Speed &amp; Care: AUS (Vergleich)' : ( abspeed_testmode_on() ? '1AB Speed &amp; Care: Testmodus' : '1AB Speed &amp; Care' );
	// Nur ein Symbol, damit die Leiste nicht umbricht; der Text steht im Tooltip und für Screenreader.
	$color = ( $m === 'off' || abspeed_testmode_on() );
	$icon  = '<span class="ab-icon dashicons dashicons-performance" aria-hidden="true" style="margin-right:0;top:2px;' . ( $color ? 'color:#f0b849' : '' ) . '"></span><span class="screen-reader-text">' . esc_html( $title ) . '</span>';
	$bar->add_node( array( 'id' => 'abspeed', 'title' => $icon, 'href' => admin_url( 'admin.php?page=abspeed' ), 'meta' => array( 'title' => wp_specialchars_decode( $title ) ) ) );
	$here = remove_query_arg( 'abspeed' );
	$bar->add_node( array( 'parent' => 'abspeed', 'id' => 'abspeed-off', 'title' => 'Diese Seite ohne 1AB Speed &amp; Care ansehen', 'href' => add_query_arg( 'abspeed', 'off', $here ) ) );
	$bar->add_node( array( 'parent' => 'abspeed', 'id' => 'abspeed-test', 'title' => 'Diese Seite mit allen Funktionen ansehen (Test)', 'href' => add_query_arg( 'abspeed', 'test', $here ) ) );
	$bar->add_node( array( 'parent' => 'abspeed', 'id' => 'abspeed-norm', 'title' => 'Normale Ansicht', 'href' => $here ) );
}
