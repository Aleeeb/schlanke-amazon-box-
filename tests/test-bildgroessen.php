<?php
// Offline-Test 1AB Speed Zusatzbreiten ohne WordPress: php tests/test-bildgroessen.php   (kleine Stubs für die benötigten WP-Funktionen)
// Mit Argument „a3“ läuft der Teil „a3 Lazy Load ist aktiv“ (eigener Prozess, weil die a3-Erkennung zwischengespeichert wird).
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
const DAY_IN_SECONDS = 86400; const HOUR_IN_SECONDS = 3600;

$GLOBALS['opt'] = array(); $GLOBALS['tr'] = array(); $GLOBALS['hooks'] = array(); $GLOBALS['removed'] = array();
$GLOBALS['up'] = sys_get_temp_dir() . '/abspeed-test-' . getmypid();
function add_action( $h, $f, $p = 10, $a = 1 ) { $GLOBALS['hooks'][ $h ][] = array( $f, $p ); return true; }
function add_filter( $h, $f, $p = 10, $a = 1 ) { return add_action( $h, $f, $p, $a ); }
function remove_action( $h, $f, $p = 10 ) { $GLOBALS['removed'][] = array( $h, $f, $p ); return true; }
function has_action( $h, $f ) { return $h === 'wp_head' && $f === 'wp_custom_css_cb' ? 101 : false; }
function register_activation_hook( ...$a ) {}
function plugin_basename( $f ) { return '1ab-speed/1ab-speed.php'; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opt'] ) ? $GLOBALS['opt'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opt'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['tr'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['tr'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['tr'][ $k ] ); return true; }
function is_admin() { return false; } function is_feed() { return false; } function is_embed() { return false; } function wp_doing_ajax() { return false; } function wp_is_json_request() { return false; }
function is_customize_preview() { return false; }
function wp_upload_dir( $a = null, $b = true ) { return array( 'basedir' => $GLOBALS['up'], 'baseurl' => 'https://x.test/wp-content/uploads', 'error' => false ); }
function wp_mkdir_p( $d ) { return is_dir( $d ) || @mkdir( $d, 0777, true ); }
function set_url_scheme( $u ) { return $u; }
function home_url( $p = '' ) { return 'https://x.test' . $p; }
function admin_url( $p = '' ) { return 'https://x.test/wp-admin/' . $p; }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); } function esc_url( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); } function esc_html( $t ) { return htmlspecialchars( (string) $t ); }
function size_format( $b ) { return round( $b / 1024, 1 ) . ' KB'; }
function current_user_can( $c ) { return true; }
function sanitize_text_field( $t ) { return trim( strip_tags( (string) $t ) ); } function sanitize_textarea_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function wp_get_custom_css() { return $GLOBALS['custom_css'] ?? ''; }
function is_wp_error( $x ) { return false; }
function wp_remote_get( $u, $a = array() ) { $GLOBALS['http_urls'][] = $u; return $GLOBALS['http_res'] ?? array( 'code' => 404, 'ct' => 'text/html', 'body' => '' ); }
if ( ! function_exists( 'trailingslashit' ) ) { function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; } }
if ( ! function_exists( 'wp_rand' ) ) { function wp_rand( $a = 0, $b = 0 ) { return mt_rand( $a, $b ); } }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; } function wp_remote_retrieve_header( $r, $h ) { return $r['ct']; } function wp_remote_retrieve_body( $r ) { return $r['body']; }
class FakeDep { public $handle; public $src; public $deps = array(); public $ver = false; public $extra = array();
	function __construct( $h, $src, $deps = array() ) { $this->handle = $h; $this->src = $src; $this->deps = $deps; } }
class FakeStyles { public $registered = array(); public $queue = array(); public $done = array();
	function add( $h, $src, $deps = array() ) { $this->registered[ $h ] = new FakeDep( $h, $src, $deps ); }
	function inline( $h, $css ) { $this->registered[ $h ]->extra['after'][] = $css; } }
function wp_styles() { return $GLOBALS['ws']; }
function wp_img_tag_add_auto_sizes( $i ) { return preg_match( '/\ssizes="auto/i', $i ) ? $i : preg_replace( '/(\ssizes=")/i', '${1}auto, ', $i, 1 ); }
function wp_scripts() { return $GLOBALS['wsc']; }


if ( ! function_exists( 'is_user_logged_in' ) ) { function is_user_logged_in() { return ! empty( $GLOBALS['logged_in'] ); } }
if ( ! function_exists( 'wp_dequeue_style' ) ) { function wp_dequeue_style( $h ) { $GLOBALS['ws']->queue = array_values( array_diff( $GLOBALS['ws']->queue, array( $h ) ) ); } }
if ( ! function_exists( 'is_ssl' ) ) { function is_ssl() { return true; } }
function wp_generate_password( $n = 12, $s = true ) { return str_repeat( 'a', $n ); }
define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/abwc-' . getmypid() );
function add_image_size( $n, $w, $h, $c ) { $GLOBALS['sizes_reg'][ $n ] = array( $w, $h, $c ); }
function wp_raise_memory_limit( $c ) { return true; }
function get_current_user_id() { return 1; }
function wp_next_scheduled( $h ) { return false; } function wp_schedule_event( ...$a ) {} function wp_clear_scheduled_hook( $h ) {}
function get_attached_file( $id ) { return $GLOBALS['att'][ $id ]['file']; }
function wp_get_attachment_metadata( $id ) { return $GLOBALS['att'][ $id ]['meta'] ?? false; }
function wp_update_attachment_metadata( $id, $m ) { $GLOBALS['att'][ $id ]['meta'] = $m; return true; }
class FakeEd { private $f; function __construct( $f ) { $this->f = $f; }
	function multi_resize( $sizes ) { $out = array(); $im = imagecreatefromjpeg( $this->f ); $w0 = imagesx( $im ); $h0 = imagesy( $im );
		foreach ( $sizes as $n => $s ) { $w = $s['width']; $h = (int) round( $h0 * $w / $w0 ); $d = imagecreatetruecolor( $w, $h ); imagecopyresampled( $d, $im, 0, 0, 0, 0, $w, $h, $w0, $h0 );
			$fn = preg_replace( '/\.jpg$/', "-{$w}x{$h}.jpg", $this->f ); imagejpeg( $d, $fn, 80 ); $out[ $n ] = array( 'file' => basename( $fn ), 'width' => $w, 'height' => $h, 'mime-type' => 'image/jpeg', 'path' => $fn ); }
		return $out; } }
function wp_get_image_editor( $f ) { return new FakeEd( $f ); }
require dirname( __DIR__ ) . '/speed/1ab-speed.php';

$fail = 0;
function ok( $c, $m ) { global $fail; echo ( $c ? 'OK   ' : 'FEHLER ' ) . $m . "\n"; if ( ! $c ) { $fail++; } }
function opts( $a ) { $GLOBALS['opt']['abspeed_options'] = array_merge( abspeed_defaults(), $a ); }
function mkimg( $id, $w, $h, $sizes = array() ) {
	$f = $GLOBALS['up'] . "/img$id.jpg"; @mkdir( $GLOBALS['up'], 0777, true );
	$im = imagecreatetruecolor( $w, $h ); imagefilledrectangle( $im, 0, 0, $w / 2, $h, 0xff0000 ); imagejpeg( $im, $f, 80 );
	$GLOBALS['att'][ $id ] = array( 'file' => $f, 'meta' => array( 'width' => $w, 'height' => $h, 'file' => "img$id.jpg", 'sizes' => $sizes ) );
}

/* Breitenliste säubern */
ok( abspeed_widths_clean( '1920, 640;480 480 99999 abc 100' ) === '480,640,1920', 'Breiten: sortiert, ohne Doppelte, ohne Werte außerhalb 200–4096' );
ok( abspeed_widths_clean( '' ) === ABSPEED_WIDTHS_DEFAULT, 'Breiten: leer → Standard' );
ok( count( explode( ',', abspeed_widths_clean( implode( ',', range( 300, 1500, 50 ) ) ) ) ) === 12, 'Breiten: höchstens 12' );

/* Aus: nichts passiert */
opts( array( 'extra_sizes' => 0 ) );
ok( ! abspeed_extra_on() && abspeed_sizes_batch() === 'aus', 'Aus: Batch startet nicht' );
ok( apply_filters_test( 'max_srcset_image_width', 2048 ) === 2048, 'Aus: srcset-Grenze bleibt 2048' );
function apply_filters_test( $h, $v ) { foreach ( $GLOBALS['hooks'][ $h ] ?? array() as $x ) { $v = call_user_func( $x[0], $v ); } return $v; }

/* An: Größen anmelden, srcset-Grenze */
opts( array( 'extra_sizes' => 1, 'extra_widths' => '480,640,960,1440,1600,1920,2560' ) );
foreach ( $GLOBALS['hooks']['init'] as $x ) { if ( $x[1] === 5 ) { call_user_func( $x[0] ); } }
ok( isset( $GLOBALS['sizes_reg']['abspeed-w2560'] ) && count( $GLOBALS['sizes_reg'] ) === 7, 'An: 7 Größen bei WordPress angemeldet' );
ok( $GLOBALS['sizes_reg']['abspeed-w640'] === array( 640, 9999, false ), 'Größe nur nach Breite, ohne Beschnitt' );
ok( apply_filters_test( 'max_srcset_image_width', 2048 ) === 2560, 'srcset-Grenze auf 2560 angehoben' );

/* Bild 2000 px breit: nur Breiten darunter, nie 2560 */
mkimg( 1, 2000, 1000, array( 'medium' => array( 'file' => 'x.jpg', 'width' => 300, 'height' => 150 ) ) );
$n = abspeed_make_sizes( 1 );
$m = $GLOBALS['att'][1]['meta']['sizes'];
ok( $n === 6 && isset( $m['abspeed-w1920'] ) && ! isset( $m['abspeed-w2560'] ), '2000 px: 6 neue Fassungen (480…1920), keine 2560' );
ok( $m['abspeed-w960']['height'] === 480 && is_file( $GLOBALS['up'] . '/img1-960x480.jpg' ), 'Höhe folgt dem Bild, Datei liegt da' );
ok( abspeed_make_sizes( 1 ) === 0, 'Zweiter Lauf: nichts mehr zu tun' );

/* Kleines Bild 700 px: nur 480 und 640 */
mkimg( 2, 700, 400 );
ok( abspeed_make_sizes( 2 ) === 2, '700 px: nur 480 und 640' );
/* Bild genau 1920 px: 1920 wird nicht erzeugt (nicht größer als Original) */
mkimg( 3, 1920, 1080 );
abspeed_make_sizes( 3 );
ok( ! isset( $GLOBALS['att'][3]['meta']['sizes']['abspeed-w1920'] ) && isset( $GLOBALS['att'][3]['meta']['sizes']['abspeed-w1600'] ), 'Original = Breite: keine Kopie in gleicher Größe' );
/* gleiche Breite schon unter anderem Namen vorhanden (Datei existiert) */
mkimg( 4, 1000, 500 ); copy( $GLOBALS['up'] . '/img4.jpg', $GLOBALS['up'] . '/vorhanden.jpg' );
$GLOBALS['att'][4]['meta']['sizes']['custom'] = array( 'file' => 'vorhanden.jpg', 'width' => 640, 'height' => 320 );
abspeed_make_sizes( 4 );
ok( ! isset( $GLOBALS['att'][4]['meta']['sizes']['abspeed-w640'] ) && isset( $GLOBALS['att'][4]['meta']['sizes']['abspeed-w480'] ), 'Gleiche Breite unter anderem Namen: nicht doppelt' );
/* Eintrag ohne Datei wird neu erzeugt */
mkimg( 5, 1000, 500, array( 'abspeed-w640' => array( 'file' => 'weg.jpg', 'width' => 640, 'height' => 320 ) ) );
abspeed_make_sizes( 5 );
ok( is_file( $GLOBALS['up'] . '/img5-640x320.jpg' ), 'Eintrag ohne Datei: wird neu erzeugt' );
/* kaputtes Bild */
$GLOBALS['att'][6] = array( 'file' => '/nicht/da.jpg', 'meta' => array( 'width' => 2000, 'height' => 1000 ) );
ok( abspeed_make_sizes( 6 ) === 0, 'Datei fehlt: kein Fehler, nichts getan' );

/* Batch mit $wpdb-Stub */
class FakeDb { public $posts = 'posts'; function prepare( $q, $v ) { return $v; } function get_col( $last ) { return $last < 3 ? array( 1, 2, 3 ) : array(); } }
$GLOBALS['wpdb'] = new FakeDb();
mkimg( 1, 2000, 1000 ); mkimg( 2, 700, 400 ); mkimg( 3, 1920, 1080 );
$GLOBALS['opt']['abspeed_webp_state'] = array( 'last' => 3, 'done' => 1 );
ok( abspeed_sizes_batch( 20 ) === 'ok', 'Batch läuft' );
$ss = abspeed_sizes_state();
ok( $ss['last'] === 3 && $ss['imgs'] === 3 && $ss['files'] === 6 + 2 + 5, 'Batch: 3 Bilder, 13 neue Dateien (' . $ss['files'] . ')' );
ok( $ss['small'] === array( 2 => 700, 1 => 2000 ) || isset( $ss['small'][2] ) && ! isset( $ss['small'][1] ) && ! isset( $ss['small'][3] ), 'Bericht: nur Originale unter 1920 px gemerkt' );
$ws = abspeed_webp_state();
ok( $ws['last'] === 0 && $ws['done'] === 0, 'WebP/AVIF-Umwandlung wird ab dem ersten neuen Bild wiederholt' );
ok( abspeed_sizes_batch( 20 ) === 'ok' && abspeed_sizes_state()['done'] === 1, 'Zweiter Batch: fertig' );
/* Breiten geändert → von vorn */
opts( array( 'extra_sizes' => 1, 'extra_widths' => '800,1200' ) );
$GLOBALS['opt']['abspeed_sizes_state']['sig'] = 'alt';
abspeed_sizes_batch( 20 );
ok( abspeed_sizes_state()['sig'] === '800,1200', 'Neue Breiten: Prüfung beginnt von vorn' );

/* Einstellungen speichern */
$o = abspeed_img_sanitize( array( 'extra_sizes' => 1, 'extra_widths' => '1920 640 foo' ), array() );
ok( $o['extra_sizes'] === 1 && $o['extra_widths'] === '640,1920', 'Speichern: Breiten gesäubert' );
$o = abspeed_img_sanitize( array(), array( 'extra_widths' => '800,1200', 'extra_sizes' => 1 ) );
ok( $o['extra_widths'] === '800,1200' && $o['extra_sizes'] === 1, 'Speichern ohne Feld: alter Wert bleibt' );

function rrmdir( $d ) { foreach ( (array) glob( $d . '/*' ) as $f ) { is_dir( $f ) ? rrmdir( $f ) : unlink( $f ); } @rmdir( $d ); }
rrmdir( $GLOBALS['up'] ); rrmdir( WP_CONTENT_DIR );
echo $fail ? "$fail FEHLER\n" : "Alles bestanden\n";
exit( $fail ? 1 : 0 );
