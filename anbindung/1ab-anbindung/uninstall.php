<?php
/**
 * Beim Löschen des Plugins: Tabellen, Einstellungen und Rolle entfernen.
 * Das Konto bleibt ohne Rolle (und damit ohne Rechte) bestehen, damit seine Entwürfe nicht verloren gehen.
 *
 * @package AB_ANB
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
global $wpdb;
$ab_anb_user = get_userdata( (int) get_option( 'ab_anb_konto', 0 ) );
if ( $ab_anb_user ) {
	$ab_anb_user->remove_role( 'ab_claude' );
}
remove_role( 'ab_claude' );
foreach ( array( 'ab_anb_zugang', 'ab_anb_protokoll', 'ab_anb_bild', 'ab_anb_aenderung' ) as $ab_anb_t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}$ab_anb_t" ); // phpcs:ignore
}
foreach ( array( 'ab_anb_an', 'ab_anb_konto', 'ab_anb_client', 'ab_anb_offen', 'ab_anb_schema', 'ab_anb_verwalten' ) as $ab_anb_o ) {
	delete_option( $ab_anb_o );
}
