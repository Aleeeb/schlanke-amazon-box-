<?php
// Wird nur beim Löschen des Plugins ausgeführt. Daten werden nur entfernt, wenn in den Einstellungen „Beim Löschen alles entfernen“ gewählt wurde.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
$o = get_option( 'abspam_options', array() );
if ( is_array( $o ) && ! empty( $o['purge'] ) ) {
	global $wpdb;
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'abspam_log' );
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'abspam_tokens' );
	foreach ( array( 'abspam_options', 'abspam_secret', 'abspam_dbv', 'abspam_ns', 'abspam_nh', 'abspam_update_json' ) as $k ) { delete_option( $k ); }
	$wpdb->query( "DELETE FROM {$wpdb->commentmeta} WHERE meta_key IN ('abspam','abspam_trained')" );
	wp_clear_scheduled_hook( 'abspam_daily' );
}
