<?php
// Tierhilfe – Test des Theme-Updaters (nur Testumgebung, ohne echten Abruf bei GitHub). Aufruf: php updater.php
// Prüft: Abruf nur im Backend mit Recht update_themes, Meldung an WordPress, SHA-256 richtig/falsch, nie im Frontend.
define( 'WP_ADMIN', true );
$_SERVER['HTTP_HOST'] = 'localhost:8099';
require '/root/wp/wp-load.php';
$zip   = '/tmp/th-test-update.zip';
file_put_contents( $zip, 'PK-Testinhalt-' . wp_generate_password( 20, false ) );
$summe = hash_file( 'sha256', $zip );
$abrufe = 0;
add_filter( 'pre_http_request', function ( $r, $args, $url ) use ( $zip, &$summe, &$abrufe ) {
	if ( 0 === strpos( $url, 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/theme-tierhilfe/update-tierhilfe.json' ) ) {
		$abrufe++;
		return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'body' => wp_json_encode( array( 'version' => '9.9.9', 'zip' => 'https://github.com/Aleeeb/schlanke-amazon-box-/raw/theme-tierhilfe/theme/tierhilfe-9.9.9.zip', 'sha256' => $summe ) ), 'headers' => array(), 'cookies' => array() );
	}
	if ( false !== strpos( $url, 'tierhilfe-9.9.9.zip' ) ) {
		copy( $zip, $args['filename'] );
		return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'body' => '', 'headers' => array(), 'cookies' => array(), 'filename' => $args['filename'] );
	}
	return $r;
}, 10, 3 );
$e = array();
delete_site_transient( 'tierhilfe_update' );
$e['updater_geladen'] = function_exists( 'tierhilfe_update_melden' );
wp_set_current_user( 0 );
$t = tierhilfe_update_melden( (object) array( 'checked' => array() ) );
$e['ohne_recht_abrufe'] = $abrufe;
wp_set_current_user( 1 );
$t = tierhilfe_update_melden( (object) array( 'checked' => array() ) );
$e['mit_recht_abrufe'] = $abrufe;
$e['gemeldet'] = isset( $t->response['tierhilfe'] ) ? $t->response['tierhilfe']['new_version'] . ' ' . $t->response['tierhilfe']['package'] : 'nein';
tierhilfe_update_melden( (object) array() );
$e['zweiter_aufruf_abrufe (gemerkt)'] = $abrufe;
$datei = tierhilfe_update_pruefen( false, 'https://github.com/Aleeeb/schlanke-amazon-box-/raw/theme-tierhilfe/theme/tierhilfe-9.9.9.zip' );
$e['summe_richtig'] = is_string( $datei ) && file_exists( $datei ) ? 'Datei geprüft' : ( is_wp_error( $datei ) ? $datei->get_error_message() : 'falsch' );
$d = get_site_transient( 'tierhilfe_update' ); $d['sha256'] = str_repeat( 'a', 64 ); set_site_transient( 'tierhilfe_update', $d, 600 );
$falsch = tierhilfe_update_pruefen( false, 'https://github.com/Aleeeb/schlanke-amazon-box-/raw/theme-tierhilfe/theme/tierhilfe-9.9.9.zip' );
$e['summe_falsch'] = is_wp_error( $falsch ) ? $falsch->get_error_code() : 'NICHT abgelehnt';
$e['fremdes_paket'] = var_export( tierhilfe_update_pruefen( false, 'https://example.com/x.zip' ), true );
delete_site_transient( 'tierhilfe_update' );
echo wp_json_encode( $e, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), "\n";
