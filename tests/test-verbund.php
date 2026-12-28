<?php
// Offline-Test Speicher-Verbund: mehrere Seiten in einem Prozess, je eigene Optionen. Aufruf: php tests/test-verbund.php
error_reporting( E_ALL );
define( 'ABSPATH', sys_get_temp_dir() . '/absv-test-' . getmypid() . '/' );
define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' ); define( 'ARRAY_A', 2 );
@mkdir( WP_CONTENT_DIR, 0777, true ); file_put_contents( WP_CONTENT_DIR . '/a.bin', str_repeat( 'x', 1000000 ) );
$GLOBALS['site'] = 'a'; $GLOBALS['sites'] = array();
class WP_Error { private $m; function __construct( $c, $m ) { $this->m = $m; } function get_error_message() { return $this->m; } }
class Req { function __construct( private $b, private $h ) {} function get_body() { return $this->b; } function get_header( $k ) { return $this->h[ $k ] ?? ''; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function add_action( ...$a ) {}
function get_option( $k, $d = false ) { return $GLOBALS['sites'][ $GLOBALS['site'] ][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['sites'][ $GLOBALS['site'] ][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['sites'][ $GLOBALS['site'] ][ $k ] ); }
function home_url() { return 'https://' . $GLOBALS['site'] . '.test'; }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function wp_normalize_path( $p ) { return str_replace( '\\', '/', $p ); }
function sanitize_text_field( $s ) { return strip_tags( $s ); }
function wp_generate_password( $n, $s = true ) { return substr( bin2hex( random_bytes( $n ) ), 0, $n ); }
function wp_json_encode( $a ) { return json_encode( $a ); }
function wp_next_scheduled( $h ) { return true; }
function wp_clear_scheduled_hook( $h ) {}
function nocache_headers() {}
function wp_safe_remote_post( $url, $args ) {
	$from = $GLOBALS['site']; $to = preg_replace( '#^https://(\w+)\.test.*#', '$1', $url );
	if ( ! empty( $GLOBALS['down'][ $to ] ) ) { return new WP_Error( 'net', 'Zeitüberschreitung' ); }
	$GLOBALS['site'] = $to;
	$req = new Req( $args['body'], array( 'x_absv_time' => $args['headers']['X-Absv-Time'], 'x_absv_sign' => $args['headers']['X-Absv-Sign'] ) );
	$ok = absv_rest_check( $req );
	$res = is_wp_error( $ok ) ? array( 'code' => 401, 'body' => '' ) : array( 'code' => 200, 'body' => json_encode( absv_rest( $req ) ) );
	$GLOBALS['site'] = $from;
	return $res;
}
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
require __DIR__ . '/../speed/modules/verbund.php';

function ok( $c, $m ) { echo ( $c ? 'OK   ' : 'FAIL ' ) . $m . "\n"; if ( ! $c ) { $GLOBALS['fail'] = 1; } }
function on( $s ) { $GLOBALS['site'] = $s; }
function n() { return count( absv_get()['members'] ); }

on( 'a' ); ok( absv_create( 25 ) === '', 'Verbund angelegt' ); $code = absv_code();
on( 'b' ); ok( absv_join( 'Unsinn' ) !== '', 'Unsinniger Code wird abgelehnt' ); ok( absv_join( $code ) === '' && n() === 2, 'b beigetreten' );
on( 'c' ); ok( absv_join( $code ) === '' && n() === 3, 'c beigetreten, kennt alle' );
on( 'a' ); ok( n() === 3, 'a kennt alle' );
on( 'b' ); absv_sync(); ok( n() === 3 && ! absv_get()['err'], 'b kennt nach Abgleich alle' );
ok( (float) get_option( 'abbk_quota_gb' ) === 25.0, 'Tarifgröße übernommen' );
ok( absv_extra( 1000000 ) === 2000000, 'Platzrechnung zählt die zwei anderen Seiten' );
$r = new Req( '{}', array( 'x_absv_time' => (string) time(), 'x_absv_sign' => 'falsch' ) ); ok( is_wp_error( absv_rest_check( $r ) ), 'Falsche Unterschrift abgelehnt' );
absv_set_panel( 1 ); absv_sync(); on( 'a' ); ok( absv_get()['rest']['bytes'] === 1073741824 - 3000000, 'Sonstiges aus Panelwert kommt überall an' );
$GLOBALS['down']['c'] = true; absv_sync(); ok( isset( absv_get()['err']['https://c.test'] ) && n() === 3, 'Nicht erreichbare Seite bleibt mit Hinweis in der Liste' ); $GLOBALS['down'] = array();
on( 'c' ); absv_remove( absv_self() ); ok( ! absv_active(), 'c hat verlassen' );
on( 'b' ); absv_sync(); ok( n() === 2, 'b führt c nicht mehr' );
sleep( 1 ); on( 'c' ); ok( absv_join( $code ) === '' && n() === 3, 'c wieder beigetreten' );
on( 'a' ); ok( n() === 3, 'a führt c wieder' );

foreach ( array( 'wp-admin/x.php' => 'core', 'wp-config.php' => 'core', 'wp-content/uploads/2026/a.jpg' => 'uploads', 'wp-content/cache/a/b.html' => 'cache', 'wp-content/updraft/x.zip' => 'fremd', 'wp-content/uploads/backwpup-1/x.zip' => 'fremd', 'wp-content/plugins/p/p.php' => 'plugins', 'wp-content/themes/t/s.css' => 'themes', 'staging/x.bin' => 'rest', 'wp-content/debug.log' => 'rest' ) as $rel => $g ) { ok( absv_group( $rel ) === $g, "Gruppe $rel = $g" ); }
on( 'a' ); $m = absv_get()['members']['https://b.test']; ok( array_sum( $m['parts'] ) === $m['files'] + $m['db'], 'Aufschlüsselung ergibt die Gesamtzahl und kommt bei anderen an' );
unlink( WP_CONTENT_DIR . '/a.bin' ); rmdir( WP_CONTENT_DIR ); rmdir( ABSPATH );
exit( empty( $GLOBALS['fail'] ) ? 0 : 1 );
