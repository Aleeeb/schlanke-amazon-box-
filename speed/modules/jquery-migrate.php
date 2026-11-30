<?php
/**
 * 1AB Speed – jQuery Migrate nur bei Bedarf (Option „jq_migrate“, standardmäßig aus)
 *
 * WordPress hängt jquery-migrate (ca. 13 KB) an jedes jQuery. Nur sehr alte Skripte brauchen es.
 * Ist die Option an, lädt das Frontend jQuery ohne Migrate. Migrate kommt trotzdem, wenn
 * - ein Skript es selbst als Abhängigkeit angibt (das macht WordPress von allein), oder
 * - ein Skript-Handle in „Skripte, die jQuery Migrate brauchen“ eingetragen ist.
 * Im Backend und auf der Login-Seite bleibt alles wie bisher.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function abspeed_jqm_on() {
	if ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) { return false; }
	if ( is_admin() || ( isset( $GLOBALS['pagenow'] ) && $GLOBALS['pagenow'] === 'wp-login.php' ) ) { return false; }
	if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) { return false; }
	return (bool) abspeed_opt( 'jq_migrate' );
}

add_action( 'wp_default_scripts', 'abspeed_jqm_defaults', 99 );
function abspeed_jqm_defaults( $scripts ) {
	if ( ! abspeed_jqm_on() || ! is_object( $scripts ) || empty( $scripts->registered['jquery'] ) ) { return; }
	$scripts->registered['jquery']->deps = array_values( array_diff( (array) $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) ) );
}

/* Eingetragene Skripte bekommen Migrate als Abhängigkeit (wird dann vor ihnen geladen) */
add_action( 'wp_enqueue_scripts', 'abspeed_jqm_need', 9999 );
function abspeed_jqm_need() {
	if ( ! abspeed_jqm_on() || ! function_exists( 'wp_scripts' ) ) { return; }
	$ws = wp_scripts();
	abspeed_jqm_defaults( $ws ); // falls die Skriptliste schon vor 1AB Speed angelegt wurde
	foreach ( preg_split( '/[\s,]+/', trim( (string) abspeed_opt( 'jq_need' ) ) ) as $h ) {
		if ( $h !== '' && isset( $ws->registered[ $h ] ) && ! in_array( 'jquery-migrate', (array) $ws->registered[ $h ]->deps, true ) ) {
			$ws->registered[ $h ]->deps[] = 'jquery-migrate';
		}
	}
}
