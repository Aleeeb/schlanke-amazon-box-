<?php
/** Updates über GitHub (wie bei 1AB Speed): Update-Datei mit Version, ZIP-Adresse und sha256; installiert wird nur, wenn die Summe stimmt. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function abspam_update_json( $force = false ) {
	$m = $force ? false : get_transient( 'abspam_update_json' );
	if ( $m === false ) {
		$r = wp_remote_get( ABSPAM_JSON . '?t=' . time(), array( 'timeout' => 8 ) );
		$m = ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) ? json_decode( (string) wp_remote_retrieve_body( $r ), true ) : array();
		if ( ! is_array( $m ) ) { $m = array(); }
		set_transient( 'abspam_update_json', $m, $m ? 3600 : 300 );
	}
	return $m;
}

add_filter( 'pre_set_site_transient_update_plugins', 'abspam_update_filter' );
function abspam_update_filter( $t ) {
	if ( ! is_object( $t ) || empty( $t->checked ) ) { return $t; }
	if ( isset( $_GET['force-check'] ) ) { delete_transient( 'abspam_update_json' ); }
	$m   = abspam_update_json();
	$v   = isset( $m['version'] ) ? (string) $m['version'] : '';
	$zip = isset( $m['zip'] ) ? (string) $m['zip'] : '';
	if ( $v === '' || strpos( $zip, ABSPAM_REPO ) !== 0 ) { return $t; }
	$key = plugin_basename( ABSPAM_FILE );
	$e   = (object) array( 'id' => 'github.com/Aleeeb/schlanke-amazon-box-/1ab-spamschutz', 'slug' => dirname( $key ), 'plugin' => $key, 'new_version' => $v, 'package' => $zip, 'url' => ABSPAM_REPO );
	if ( ! isset( $t->response ) || ! is_array( $t->response ) ) { $t->response = array(); }
	if ( ! isset( $t->no_update ) || ! is_array( $t->no_update ) ) { $t->no_update = array(); }
	if ( version_compare( $v, ABSPAM_VER, '<=' ) ) { $t->no_update[ $key ] = $e; unset( $t->response[ $key ] ); } else { $t->response[ $key ] = $e; }
	return $t;
}

/* Prüfsumme kontrollieren (vor der Kontrolle von 1AB Affiliate Help, die sonst jedes ZIP aus diesem Repo gegen ihre eigene Summe prüft) */
add_filter( 'upgrader_pre_download', 'abspam_pre_download', 5, 3 );
function abspam_pre_download( $reply, $package ) {
	if ( false !== $reply || ! is_string( $package ) || strpos( $package, ABSPAM_REPO ) !== 0 || ! preg_match( '#/1ab-spamschutz[^/]*\.zip$#', $package ) ) { return $reply; }
	if ( ! function_exists( 'download_url' ) ) { require_once ABSPATH . 'wp-admin/includes/file.php'; }
	$m = abspam_update_json( true );
	$h = strtolower( isset( $m['sha256'] ) ? (string) $m['sha256'] : '' );
	if ( ! preg_match( '/^[a-f0-9]{64}$/', $h ) ) { return new WP_Error( 'abspam_summe', 'Keine Prüfsumme in der Update-Datei. Es wurde nichts installiert.' ); }
	$zip = ( isset( $m['zip'] ) && strpos( (string) $m['zip'], ABSPAM_REPO ) === 0 ) ? (string) $m['zip'] : $package;
	$url = strpos( $zip, ABSPAM_REPO . 'raw/' ) === 0 ? 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/' . substr( $zip, strlen( ABSPAM_REPO . 'raw/' ) ) : $zip;
	for ( $try = 1; $try <= 2; $try++ ) {
		$file = download_url( $url . ( strpos( $url, '?' ) === false ? '?' : '&' ) . 't=' . time() . wp_rand( 100, 999 ), 300 );
		if ( ! is_wp_error( $file ) ) {
			if ( hash_equals( $h, (string) hash_file( 'sha256', $file ) ) ) { return $file; }
			@unlink( $file );
		}
		if ( $try === 1 ) { sleep( 3 ); }
	}
	return new WP_Error( 'abspam_summe', 'Das Update konnte nicht geprüft werden (Prüfsumme stimmt nicht oder Download fehlgeschlagen). GitHub hält alte Dateien bis zu 5 Minuten im Zwischenspeicher. Es wurde nichts installiert; bitte in ein paar Minuten erneut versuchen.' );
}
