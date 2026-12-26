<?php
// Ablauf ohne WordPress und ohne Netz: php etsy-hub/tests/test-sync.php
error_reporting( E_ALL );
set_error_handler( function ( $n, $m, $f, $l ) { echo "WARNUNG $m $f:$l\n"; $GLOBALS['bad']++; } );
$bad = 0; $opt = array(); $tr = array(); $calls = array(); $mode = 'ok'; $N = 102; $user = 1;
define( 'ABSPATH', '/' ); foreach ( array( 'MINUTE' => 60, 'HOUR' => 3600 ) as $k => $v ) define( $k . '_IN_SECONDS', $v ); define( 'MB_IN_BYTES', 1048576 );
class WP_Error { public $m; function __construct( $c = '', $m = '' ) { $this->m = $m; } function get_error_message() { return $this->m; } function get_error_code() { return 'x'; } }
class Umleitung extends Exception {}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function __( $s ) { return $s; } function esc_html__( $s ) { return $s; } function esc_url_raw( $s ) { return $s; } function esc_url( $s ) { return $s; } function esc_html( $s ) { return htmlspecialchars( $s ); } function esc_attr( $s ) { return htmlspecialchars( $s ); }
function esc_html_e( $s ) { echo $s; } function esc_attr_e( $s ) { echo $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); } function sanitize_textarea_field( $s ) { return (string) $s; } function sanitize_key( $s ) { return strtolower( (string) $s ); }
function absint( $x ) { return abs( (int) $x ); } function add_action() {} function add_filter() {} function wp_unslash( $x ) { return $x; }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; } function update_option( $k, $v ) { $GLOBALS['opt'][ $k ] = $v; } function delete_option( $k ) { unset( $GLOBALS['opt'][ $k ] ); }
function add_option( $k, $v ) { if ( isset( $GLOBALS['opt'][ $k ] ) ) return false; $GLOBALS['opt'][ $k ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['tr'][ $k ] ?? false; } function set_transient( $k, $v ) { $GLOBALS['tr'][ $k ] = $v; } function delete_transient( $k ) { unset( $GLOBALS['tr'][ $k ] ); }
function wp_salt() { return 'test'; } function wp_json_encode( $x ) { return json_encode( $x ); } function number_format_i18n( $n, $d ) { return number_format( $n, $d, ',', '.' ); }
function wp_list_pluck( $a, $k ) { return array_column( $a, $k ); } function get_current_user_id() { return $GLOBALS['user']; } function home_url( $p ) { return $p; }
function wp_remote_retrieve_response_code( $r ) { return $r['c']; } function wp_remote_retrieve_body( $r ) { return json_encode( $r['b'] ); }
function wp_remote_post( $u, $a ) { return wp_remote_request( $u, $a + array( 'method' => 'POST' ) ); } function wp_remote_get( $u, $a ) { return wp_remote_request( $u, $a + array( 'method' => 'GET' ) ); }
function wp_remote_request( $u, $a ) {
	$p = substr( $u, strlen( 'https://api.etsy.com/v3' ) ); $GLOBALS['calls'][] = $a['method'] . ' ' . $p; $m = $GLOBALS['mode']; $N = $GLOBALS['N'];
	$ok = fn( $b ) => array( 'c' => 200, 'b' => $b );
	if ( str_contains( $p, 'oauth/token' ) ) return 'abgelehnt' === $m ? array( 'c' => 400, 'b' => array( 'error' => 'invalid_grant' ) ) : ( 'etsyweg' === $m ? array( 'c' => 503, 'b' => array() ) : $ok( array( 'access_token' => '7.neu', 'refresh_token' => 'r2', 'expires_in' => 3600 ) ) );
	if ( preg_match( '#/users/\d+/shops$#', $p ) ) return $ok( array( 'shop_id' => 5, 'shop_name' => 'MindOfLove' ) );
	if ( preg_match( '#/shops/5/listings\?.*offset=(\d+)#', $p, $x ) ) { $r = array(); for ( $i = $x[1] + 1; $i <= min( $N, $x[1] + 100 ); $i++ ) $r[] = array( 'listing_id' => $i, 'url' => "https://etsy/$i", 'title' => "Print $i" ); return $ok( array( 'results' => $r ) ); }
	if ( str_contains( $p, 'batch/inventory' ) ) return $ok( array( 'results' => array( array( 'listing_id' => 1, 'products' => array( array( 'property_values' => array( array( 'property_id' => 9, 'property_name' => 'Größe', 'values' => array( 'A4' ), 'value_ids' => array( 3 ) ) ) ) ) ) ) ) );
	if ( preg_match( '#/variation-images$#', $p ) ) return $ok( array( 'results' => array() ) );
	if ( preg_match( '#/images$#', $p ) ) return $ok( array( 'results' => array( array( 'listing_image_id' => 1, 'rank' => 1, 'url_570xN' => 'https://i/1.jpg' ) ) ) );
	if ( 'PATCH' === $a['method'] && preg_match( '#^/application/shops/5/listings/\d+$#', $p ) ) return $ok( array( 'listing_id' => 1 ) );
	if ( 'GET' === $a['method'] && preg_match( '#^/application/listings/(\d+)$#', $p ) ) return 'kaputt' === $m ? array( 'c' => 500, 'b' => array() ) : $ok( array( 'title' => 'Print', 'price' => array( 'amount' => 1059, 'divisor' => 100, 'currency_code' => 'EUR' ), 'tags' => array( 'a' ) ) );
	return array( 'c' => 404, 'b' => array( 'error' => 'Resource not found' ) );
}
$d = $argv[1] ?? dirname( __DIR__ ) . '/mindoflove-etsy-hub';
foreach ( array( 'catalog', 'etsy-oauth', 'etsy-client' ) as $c ) require "$d/includes/class-mol-$c.php";
function pruef( $t, $x ) { echo ( $x ? 'ok   ' : 'FEHLER ' ) . "$t\n"; if ( ! $x ) $GLOBALS['bad']++; }
$enc = new ReflectionMethod( 'MOL_Etsy_OAuth', 'encrypt_option' ); $enc->setAccessible( true );
$setze = function ( $alt ) use ( $enc ) { global $opt; $opt['mindoflove_etsy_credentials'] = $enc->invoke( null, array( 'keystring' => 'k', 'shared_secret' => 's' ) ); $opt['mindoflove_etsy_token'] = $enc->invoke( null, array( 'access_token' => '7.alt', 'refresh_token' => 'r', 'expires_in' => 3600, 'obtained_at' => time() - $alt, 'scope' => 'listings_r listings_w shops_r shops_w' ) ); };
$cl = new MOL_Etsy_Client();
$setze( 9999 ); $r = $cl->run_sync(); pruef( 'Abgleich mit Token-Erneuerung', true === $r ); pruef( 'Alle 102 Angebote (Blaettern)', 102 === count( MOL_Catalog::get_items() ) );
pruef( 'Schreibrecht bleibt nach Erneuerung', MOL_Etsy_OAuth::has_write_access() ); pruef( 'Preis', '10,59 EUR' === MOL_Catalog::get_items()[0]['price'] );
pruef( 'Preise frisch', MOL_Catalog::prices_are_fresh() ); $opt['mindoflove_etsy_last_sync'] = time() - 7 * 3600; pruef( 'Nach 7 Stunden kein Preis', ! MOL_Catalog::prices_are_fresh() );
$N = 2; $mode = 'kaputt'; $r = $cl->run_sync(); pruef( 'Fehler bricht ab, Katalog bleibt', is_wp_error( $r ) && 102 === count( MOL_Catalog::get_items() ) && ! empty( $opt['mindoflove_etsy_last_sync_error'] ) );
$mode = 'ok'; $calls = array(); $r = $cl->apply_listing_draft( 1, array( 'title' => 'Neu' ) ); pruef( 'Entwurf anwenden', ! is_wp_error( $r ) && 'PATCH /application/shops/5/listings/1' === end( $calls ) );
$mode = 'etsyweg'; $setze( 9999 ); pruef( 'Etsy-Stoerung: kein Token, aber weiter verbunden', ! MOL_Etsy_OAuth::get_token() && MOL_Etsy_OAuth::is_connected() );
$mode = 'abgelehnt'; MOL_Etsy_OAuth::get_token(); $calls = array(); pruef( 'Abgelehnt: nicht verbunden, keine weiteren Aufrufe', ! MOL_Etsy_OAuth::is_connected() && ! MOL_Etsy_OAuth::get_token() && ! $calls );
echo $bad ? "$bad Fehler\n" : "alle bestanden\n"; exit( $bad ? 1 : 0 );
