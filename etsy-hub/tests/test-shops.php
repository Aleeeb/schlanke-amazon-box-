<?php
// Weitere Shops ohne WordPress und ohne Netz: php etsy-hub/tests/test-shops.php
ob_start(); $argv[1] = null;
register_shutdown_function( function () { if ( ! defined( 'FERTIG' ) ) echo "ABBRUCH\n"; } );
$src = file_get_contents( __DIR__ . '/test-sync.php' );
// Nachgestelltes WordPress und Laden der Klassen aus test-sync.php uebernehmen, dessen Pruefungen weglassen.
$src = substr( $src, 0, strpos( $src, '$cl = new MOL_Etsy_Client();' ) );
$src = str_replace( array( '__DIR__', 'function wp_remote_request(', '<?php' ), array( var_export( __DIR__, true ), 'function wp_remote_request_alt(', '' ), $src );
$src = str_replace( "'etsy-client' )", "'etsy-client', 'shops' )", $src );
function register_setting() {} function current_user_can() { return true; } function wp_enqueue_style() {} function get_query_var() { return ''; }
function shortcode_atts( $d, $a ) { return array_intersect_key( (array) $a, $d ) + $d; } function _n( $a ) { return $a; } function wp_date( $f, $t ) { return date( 'd.m.Y', $t ); }
function settings_fields() {} function submit_button() {} function admin_url( $p = '' ) { return $p; } function wp_nonce_field() {}
eval( $src );
$sm = 'ok'; $auth = 0; $M = 130;
function wp_remote_request( $u, $a ) {
	global $sm, $auth, $M, $calls;
	$p = substr( $u, strlen( 'https://api.etsy.com/v3' ) );
	if ( str_contains( $p, '/shops/5' ) || str_contains( $p, '/users/' ) || str_contains( $p, 'batch/inventory' ) || ( preg_match( '#^/application/listings/\d+#', $p ) ) ) return wp_remote_request_alt( $u, $a );
	$calls[] = $a['method'] . ' ' . $p; if ( isset( $a['headers']['Authorization'] ) ) $auth++;
	if ( 'k:s' !== ( $a['headers']['x-api-key'] ?? '' ) ) return array( 'c' => 401, 'b' => array( 'error' => 'key' ) );
	if ( 'weg' === $sm ) return array( 'c' => 503, 'b' => array() );
	$ok = fn( $b ) => array( 'c' => 200, 'b' => $b );
	if ( str_starts_with( $p, '/application/shops?' ) ) return $ok( array( 'results' => 'fremd' === $sm ? array( array( 'shop_id' => 1, 'shop_name' => 'YouArtNowStudio' ) ) : array( array( 'shop_id' => 1, 'shop_name' => 'YouArtNowStudio' ), array( 'shop_id' => 9, 'shop_name' => 'YouArtNow' ) ) ) );
	if ( preg_match( '#^/application/shops/9/listings/active\?limit=100&offset=(\d+)(&sort_on=created&sort_order=asc)?$#', $p, $x ) ) { $r = array(); if ( isset( $x[2] ) ) { for ( $i = $M; $i > max( 0, $M - 100 ); $i-- ) $r[] = array( 'listing_id' => $i, 'url' => "https://www.etsy.com/listing/$i", 'title' => 'x', 'price' => array( 'amount' => 25000, 'divisor' => 100, 'currency_code' => 'EUR' ) ); return $ok( array( 'count' => $M, 'results' => $r ) ); } if ( 'grenze' === $sm && $x[1] > 0 && ! isset( $a['headers']['Authorization'] ) ) return array( 'c' => 400, 'b' => array( 'error' => 'Offset exceeds the maximum allowed for anonymous requests' ) ); if ( 'leer' !== $sm ) for ( $i = $x[1] + 1; $i <= min( $M, $x[1] + 100 ); $i++ ) $r[] = array( 'listing_id' => $i, 'url' => "https://www.etsy.com/listing/$i", 'title' => 'It&#39;s <b>Zen</b> ' . $i, 'price' => array( 'amount' => 25000, 'divisor' => 100, 'currency_code' => 'EUR' ) ); return $ok( array( 'count' => count( $r ) ? $M : 0, 'results' => $r ) ); }
	if ( preg_match( '#^/application/listings/batch\?includes=Images&listing_ids=([\d,]+)$#', $p, $x ) ) { $ids = explode( ',', $x[1] ); if ( count( $ids ) > 100 ) return array( 'c' => 400, 'b' => array() ); return $ok( array( 'results' => array_map( fn( $i ) => array( 'listing_id' => (int) $i, 'images' => array( array( 'rank' => 2, 'url_570xN' => 'https://i/b.jpg' ), array( 'rank' => 1, 'url_570xN' => "https://i/$i.jpg" ) ) ), $ids ) ) ); }
	return array( 'c' => 404, 'b' => array( 'error' => 'Resource not found' ) );
}
ob_end_clean();
$opt['mindoflove_etsy_credentials'] = $enc->invoke( null, array( 'keystring' => 'k', 'shared_secret' => 's' ) ); // bewusst KEIN Token
pruef( 'Voreinstellung YouArtNow', array( 'youartnow' => 'YouArtNow' ) === MOL_Shops::names() );
pruef( 'Namen bereinigt, MindOfLove ausgeschlossen', "YouArtNow\nAbc1" === MOL_Shops::sanitize_names( "YouArtNow, mindoflove\nA<b>c1 youartnow" ) );
pruef( 'Abgleich ohne Etsy-Token', true === MOL_Shops::sync_all() && 0 === $auth );
$sm = 'grenze'; pruef( 'Etsy-Grenze ohne Anmeldung: Rest ueber andere Sortierung', true === MOL_Shops::sync_all() && 130 === count( MOL_Shops::data( 'youartnow' )['items'] ) );
$opt['mindoflove_etsy_token'] = $enc->invoke( null, array( 'access_token' => '7.alt', 'refresh_token' => 'r', 'expires_in' => 3600, 'obtained_at' => time(), 'scope' => 'listings_r' ) ); pruef( 'Mit Verbindung alle 130', true === MOL_Shops::sync_all() && 130 === count( MOL_Shops::data( 'youartnow' )['items'] ) && $auth > 0 ); $sm = 'ok';
$d = MOL_Shops::data( 'youartnow' );
pruef( 'Richtiger Shop, 130 Angebote', 9 === $d['shop_id'] && 130 === count( $d['items'] ) );
pruef( 'Erstes Bild nach Rang, Titel lesbar', 'https://i/1.jpg' === $d['items'][0]['image'] && "It's Zen 1" === $d['items'][0]['title'] && '250,00 EUR' === $d['items'][0]['price'] );
$h = MOL_Catalog::render_shortcode( array( 'shop' => 'youartnow', 'limit' => '60', 'title' => 'Bilder' ) );
pruef( 'Ausgabe 60 Karten mit Preis', 60 === substr_count( $h, '<article' ) && 60 === substr_count( $h, '250,00 EUR' ) && ! str_contains( $h, 'mol-category-pill' ) );
$h = MOL_Catalog::render_shortcode( array( 'shop' => 'youartnow', 'price' => '0' ) ); pruef( 'price=0: kein Preis, Knopftext angepasst', ! str_contains( $h, 'mol-card__price' ) && str_contains( $h, 'Preis bei Etsy ansehen' ) );
$opt['mindoflove_etsy_shop_youartnow']['time'] = time() - 7 * 3600; pruef( 'Nach 7 Stunden kein Preis', ! str_contains( MOL_Catalog::render_shortcode( array( 'shop' => 'youartnow' ) ), 'mol-card__price' ) );
foreach ( array( 'weg', 'leer' ) as $sm ) { $r = MOL_Shops::sync_all(); $d = MOL_Shops::data( 'youartnow' ); pruef( "Stoerung ($sm): alter Katalog bleibt, Fehler vermerkt", false === $r && 130 === count( $d['items'] ) && '' !== $d['error'] ); }
$sm = 'fremd'; unset( $opt['mindoflove_etsy_shop_youartnow'] ); pruef( 'Aehnlicher Name wird abgelehnt', false === MOL_Shops::sync_all() && ! MOL_Shops::data( 'youartnow' )['items'] );
pruef( 'Leerer Shop: Verweis auf Etsy', str_contains( MOL_Catalog::render_shortcode( array( 'shop' => 'youartnow' ) ), 'etsy.com/shop/YouArtNow' ) );
pruef( 'Unbekannter Shop: keine Ausgabe', '' === MOL_Catalog::render_shortcode( array( 'shop' => 'fremd' ) ) );
$opt['mindoflove_etsy_catalog'] = array( array( 'listing_id' => 1, 'title' => 'Print', 'url' => 'https://e/1', 'image' => 'https://i/m.jpg', 'price' => '1,00 EUR' ) );
$h = MOL_Catalog::render_shortcode( array() ); pruef( 'Ohne shop weiter MindOfLove', str_contains( $h, 'https://i/m.jpg' ) && str_contains( $h, 'mol-category-pill' ) );
ob_start(); MOL_Shops::render_admin( true ); $h = ob_get_clean(); pruef( 'Verwaltung zeigt Shop und Fehler', str_contains( $h, 'YouArtNow' ) && str_contains( $h, 'fehlgeschlagen' ) );
define( 'FERTIG', 1 ); echo $bad ? "$bad Fehler\n" : "alle bestanden\n"; exit( $bad ? 1 : 0 );
