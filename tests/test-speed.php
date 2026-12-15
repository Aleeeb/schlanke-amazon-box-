<?php
// Offline-Test 1AB Speed ohne WordPress: php tests/test-speed.php   (kleine Stubs für die benötigten WP-Funktionen)
// Mit Argument „a3“ läuft der Teil „a3 Lazy Load ist aktiv“ (eigener Prozess, weil die a3-Erkennung zwischengespeichert wird).
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
const DAY_IN_SECONDS = 86400; const HOUR_IN_SECONDS = 3600;
$A3 = isset( $argv[1] ) && $argv[1] === 'a3';
if ( $A3 ) { define( 'A3_LAZY_VERSION', '2.7' ); }
$REST = isset( $argv[1] ) && $argv[1] === 'rest';
if ( $REST ) { define( 'REST_REQUEST', true ); }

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
require dirname( __DIR__ ) . '/speed/1ab-speed.php';

$fail = 0;
function ok( $c, $m ) { global $fail; echo ( $c ? 'OK   ' : 'FEHLER ' ) . $m . "\n"; if ( ! $c ) { $fail++; } }
function opts( $a ) { $GLOBALS['opt']['abspeed_options'] = array_merge( abspeed_defaults(), $a ); }
function reset_page() { $GLOBALS['abspeed_img_count'] = 0; $GLOBALS['abspeed_bg_count'] = 0; $GLOBALS['abspeed_bg'] = false; $GLOBALS['abspeed_css_links'] = array(); }
function rrmdir( $d ) { foreach ( (array) glob( $d . '/*' ) as $f ) { is_dir( $f ) ? rrmdir( $f ) : unlink( $f ); } @rmdir( $d ); }
function big( $tag, $n = 3000 ) { return '.' . $tag . '{color:red}' . str_repeat( '/*x*/', (int) ( $n / 5 ) ); }

if ( $REST ) {
	/* ---------- REST-API: Inhalte gehen an Apps/andere Seiten, nichts umbauen ---------- */
	opts( array( 'bg' => 1 ) ); reset_page();
	$in = '<p><img src="https://x.test/a.jpg"><iframe src="https://www.youtube.com/embed/abcdefghijk"></iframe><div style="background-image:url(/b.jpg)"></div></p>';
	ok( abspeed_content( $in ) === $in && abspeed_bg_content( $in ) === $in, 'REST-API: Inhalt bleibt unverändert (keine Klickvorschau ohne unser CSS/JS)' );
	echo $fail ? "$fail FEHLER\n" : "Alles bestanden\n";
	exit( $fail ? 1 : 0 );
}

if ( $A3 ) {
	/* ---------- a3 Lazy Load ist aktiv: nichts doppelt verzögern ---------- */
	opts( array( 'bg' => 1 ) );
	ok( abspeed_a3_active(), 'a3: wird erkannt' );
	reset_page();
	$h = abspeed_content( '<p><img src="https://x.test/a.jpg"><img src="https://x.test/b.jpg"></p>' );
	ok( substr_count( $h, 'loading="lazy"' ) === 0, 'a3: 1AB Speed setzt bei Bildern kein loading=lazy' );
	ok( strpos( $h, 'fetchpriority="high"' ) !== false, 'a3: Hauptbild bekommt trotzdem hohe Priorität' );
	$h = abspeed_content( '<iframe src="https://karte.test/x"></iframe>' );
	ok( strpos( $h, 'data-abs-src' ) === false && strpos( $h, 'about:blank' ) === false, 'a3: fremdes Iframe wird nicht umgebaut (a3 macht es)' );
	$h = abspeed_content( '<iframe class="lazy-hidden" data-src="https://www.youtube.com/embed/abcdefghijk" src="data:x"></iframe>' );
	ok( strpos( $h, 'abspeed-fc' ) === false, 'a3: schon von a3 umgebautes YouTube-Iframe bleibt unberührt' );
	$h = abspeed_content( '<iframe src="https://www.youtube.com/embed/abcdefghijk"></iframe>' );
	ok( strpos( $h, 'abspeed-fc' ) !== false, 'a3: YouTube-Klickvorschau arbeitet weiter' );
	ok( abspeed_bg_content( '<div style="background-image:url(a.jpg)"></div><img src="b.jpg"><div style="background:url(c.jpg)"></div>' ) === '<div style="background-image:url(a.jpg)"></div><img src="b.jpg"><div style="background:url(c.jpg)"></div>', 'a3: Hintergründe unverändert' );
	ok( abspeed_avatar( '<img src="g.jpg">' ) === '<img src="g.jpg">', 'a3: Avatare unverändert' );
	ob_start(); abspeed_page_start(); $lvl = ob_get_level(); ob_end_clean();
	ob_start(); abspeed_bg_head(); $hd = ob_get_clean();
	ok( $hd === '', 'a3: kein Kopf-Skript für Hintergründe' );
	ob_start(); abspeed_a3_notice(); $n = ob_get_clean();
	ok( strpos( $n, 'a3 Lazy Load kann jetzt deaktiviert werden' ) !== false, 'a3: Hinweis im Backend' );
	echo $fail ? "$fail FEHLER\n" : "Alles bestanden\n";
	exit( $fail ? 1 : 0 );
}

ok( ! abspeed_a3_active(), 'ohne a3: nicht erkannt' );
ob_start(); abspeed_a3_notice(); ok( ob_get_clean() === '', 'ohne a3: kein Hinweis' );

/* ---------- Grundeinstellungen ---------- */
opts( array() );
ok( abspeed_opt( 'css_file' ) === 0 && abspeed_opt( 'jq_migrate' ) === 0 && abspeed_opt( 'bg' ) === 0, 'Standard: CSS-Auslagern, jQuery Migrate und Hintergründe aus' );
$s = abspeed_sanitize( array( 'css_file' => '1', 'exclude_urls' => "/kontakt/\n/shop/", 'jq_need' => 'alt-skript' ) );
ok( $s['css_file'] === 1 && $s['bg'] === 0 && $s['jq_need'] === 'alt-skript', 'Speichern: neue Schalter und Felder' );

/* ---------- Lazy Load im Inhalt ---------- */
opts( array() ); reset_page();
$h = abspeed_content( '<img src="https://x.test/1.jpg"><img src="https://x.test/2.jpg"><img data-no-lazy="1" src="https://x.test/3.jpg"><img class="no-lazy" src="https://x.test/4.jpg">' );
ok( substr_count( $h, 'loading="lazy"' ) === 1 && strpos( $h, 'fetchpriority="high"' ) !== false, 'Inhalt: erstes Bild sofort, zweites lazy, data-no-lazy und Klasse no-lazy ausgenommen' );
opts( array( 'exclude_src' => 'logo.png' ) ); reset_page();
$h = abspeed_content( '<img src="x.jpg"><img src="https://x.test/up/logo.png">' );
ok( strpos( $h, 'loading' ) === false, 'Inhalt: Ausschluss nach Dateiname' );
opts( array( 'exclude_urls' => "/kontakt/" ) ); reset_page();
$_SERVER['REQUEST_URI'] = '/kontakt/?a=1';
ok( abspeed_content( '<img src="a.jpg"><img src="b.jpg">' ) === '<img src="a.jpg"><img src="b.jpg">', 'Ausgeschlossene Seite: nichts verändert' );
$_SERVER['REQUEST_URI'] = '/beitrag/';
ok( abspeed_content( '<img src="a.jpg"><img src="b.jpg">' ) !== '<img src="a.jpg"><img src="b.jpg">', 'Andere Seite: Lazy Load arbeitet' );
opts( array() ); reset_page();
$h = abspeed_content( '<iframe src="https://karte.test/x"></iframe>' );
ok( strpos( $h, 'data-abs-src="https://karte.test/x"' ) !== false && strpos( $h, '<noscript>' ) !== false, 'Iframe: wird verzögert, mit noscript-Rückfall' );
$h = abspeed_content( '<iframe data-lazy-src="https://karte.test/x" src="about:blank"></iframe>' );
ok( $h === '<iframe data-lazy-src="https://karte.test/x" src="about:blank"></iframe>', 'Iframe: von anderem Lazy Load umgebaut => nicht doppelt' );
$h = abspeed_content( '<video src="v.mp4" controls></video>' );
ok( strpos( $h, 'preload="none"' ) !== false, 'Video: preload=none' );
ok( strpos( abspeed_avatar( '<img src="g.jpg" class="avatar">' ), 'loading="lazy"' ) !== false, 'Avatar: lazy' );
ok( abspeed_avatar( '<img src="g.jpg" loading="eager">' ) === '<img src="g.jpg" loading="eager">', 'Avatar: vorhandenes loading bleibt' );

/* ---------- Hintergrundbilder ---------- */
opts( array() ); reset_page();
ok( abspeed_bg_content( '<div style="background-image:url(a.jpg)"></div>' ) === '<div style="background-image:url(a.jpg)"></div>', 'Hintergrund: standardmäßig aus' );
opts( array( 'bg' => 1 ) ); reset_page();
$h = abspeed_bg_content( '<section style="background-image:url(hero.jpg)">x</section><div class="box" style="background: #fff url(\'b.jpg\') no-repeat">y</div><div style="color:red">z</div><span style="background:url(c.jpg)" data-no-lazy>q</span>' );
ok( strpos( $h, '<section style="background-image:url(hero.jpg)">' ) !== false, 'Hintergrund: erstes (Titelbild) lädt sofort' );
ok( strpos( $h, 'class="abspeed-bg box"' ) !== false, 'Hintergrund: zweites bekommt Klasse abspeed-bg (vorhandene Klasse bleibt)' );
ok( strpos( $h, '<div style="color:red">' ) !== false && strpos( $h, '<span style="background:url(c.jpg)" data-no-lazy>' ) !== false, 'Hintergrund: ohne Bild bzw. ausgeschlossen unverändert' );
ob_start(); abspeed_bg_head(); abspeed_bg_footer(); $o = ob_get_clean();
ok( strpos( $o, '.abs-js .abspeed-bg{background-image:none!important}' ) !== false && strpos( $o, 'IntersectionObserver' ) !== false, 'Hintergrund: Kopf-Regel und Beobachter-Skript' );
reset_page(); $GLOBALS['abspeed_img_count'] = 1;
ok( strpos( abspeed_bg_content( '<div style="background-image:url(a.jpg)"></div>' ), 'class="abspeed-bg"' ) !== false, 'Hintergrund: nach einem Bild wird auch das erste verzögert' );

/* ---------- Ganze Seite ---------- */
opts( array() ); ok( abspeed_page_pass( '<html><body><main><img src="q.jpg"></main></body></html>' . str_repeat( ' ', 200 ) ) === '<html><body><main><img src="q.jpg"></main></body></html>' . str_repeat( ' ', 200 ), 'Ganze Seite: standardmäßig aus' ); opts( array( 'page' => 1 ) ); reset_page();
$page = '<!doctype html><html><head><script>var s="<img src=a.jpg>";</script></head><body><header><img src="logo.png"></header>'
	. '<main id="main"><img src="haupt.jpg" fetchpriority="high"><img src="w.jpg"><img src="z.jpg" loading="eager"><iframe src="https://k.test/"></iframe>'
	. '<noscript><img src="n.jpg"></noscript><img class="lazyload" data-src="l.jpg"></main><aside><img src="crp.jpg"></aside></body></html>';
$o = abspeed_page_pass( $page );
ok( strpos( $o, '<header><img src="logo.png">' ) !== false, 'Seite: Logo im Kopfbereich bleibt sofort' );
ok( strpos( $o, 'var s="<img src=a.jpg>"' ) !== false && strpos( $o, '<noscript><img src="n.jpg"></noscript>' ) !== false, 'Seite: Skripte und noscript unberührt' );
ok( strpos( $o, '<img loading="lazy" decoding="async" src="w.jpg">' ) !== false && strpos( $o, '<img loading="lazy" decoding="async" src="crp.jpg">' ) !== false, 'Seite: Bilder in Inhalt und Seitenleiste lazy' );
ok( strpos( $o, '<img src="haupt.jpg" fetchpriority="high">' ) !== false && strpos( $o, '<img src="z.jpg" loading="eager">' ) !== false, 'Seite: Hauptbild und loading=eager bleiben' );
ok( strpos( $o, '<iframe loading="lazy" src="https://k.test/">' ) !== false, 'Seite: Iframe natives lazy' );
ok( strpos( $o, '<img class="lazyload" data-src="l.jpg">' ) !== false, 'Seite: fremdes Lazy Load nicht doppelt' );
$o = abspeed_page_pass( '<html><body><img src="a.jpg"><img src="b.jpg"></body></html>' . str_repeat( ' ', 200 ) );
ok( strpos( $o, '<img src="a.jpg"><img loading="lazy" decoding="async" src="b.jpg">' ) !== false, 'Seite ohne <main>: erstes Bild sofort, Rest lazy' );
ok( abspeed_page_pass( '{"a":"<img src=x>"}' ) === '{"a":"<img src=x>"}', 'Seite: kein HTML => unverändert' );
opts( array( 'bg' => 1, 'page' => 1 ) ); reset_page(); $GLOBALS['abspeed_img_count'] = 1;
$o = abspeed_page_pass( '<html><body><main><div class="k" style="background-image:url(k.jpg)">x</div></main></body></html>' . str_repeat( ' ', 200 ) );
ok( strpos( $o, 'class="abspeed-bg k"' ) !== false, 'Seite: Hintergrund außerhalb des Beitrags' );

/* ---------- Inline-CSS als Datei ---------- */
rrmdir( $GLOBALS['up'] ); @mkdir( $GLOBALS['up'], 0777, true );
function styles() {
	$ws = new FakeStyles();
	$ws->add( 'generate-style', 'https://x.test/gp/style.min.css' );
	$ws->inline( 'generate-style', big( 'gp' ) );
	$ws->add( 'global-styles', false );
	$ws->inline( 'global-styles', big( 'gs' ) );
	$ws->add( 'klein', 'https://x.test/k.css' ); $ws->inline( 'klein', '.k{color:red}' );
	$ws->add( 'relativ', 'https://x.test/r.css' ); $ws->inline( 'relativ', big( 'r' ) . '.x{background:url(img/a.png)}' );
	$ws->add( 'nicht-da', 'https://x.test/n.css' ); $ws->inline( 'nicht-da', big( 'n' ) );
	$ws->add( 'core-block-supports', false ); $ws->inline( 'core-block-supports', big( 'cbs' ) );
	$ws->add( 'neve-style', 'https://x.test/neve.css', array( 'generate-style' ) ); $ws->inline( 'neve-style', big( 'nv' ) . '.a{background:url(/wp-content/x.png)} .b{background:url("data:image/png;base64,AA")} .c{background:url(https://cdn.test/y.png)}' );
	$ws->queue = array( 'neve-style', 'global-styles', 'klein', 'relativ', 'core-block-supports' );
	return $ws;
}
opts( array() ); $GLOBALS['ws'] = styles();
abspeed_css_move();
ok( ! empty( $GLOBALS['ws']->registered['generate-style']->extra['after'] ), 'CSS: standardmäßig aus => bleibt inline' );

opts( array( 'css_file' => 1 ) ); $GLOBALS['ws'] = styles(); reset_page();
abspeed_css_move();
$ws = $GLOBALS['ws'];
ok( empty( $ws->registered['generate-style']->extra['after'] ), 'CSS: Theme-Inline (generate-style, Abhängigkeit) ausgelagert' );
$url = $GLOBALS['abspeed_css_links']['generate-style'] ?? '';
$file = $GLOBALS['up'] . '/1ab-speed-css/' . basename( $url );
ok( preg_match( '#^https://x\.test/wp-content/uploads/1ab-speed-css/generate-style-[a-f0-9]{12}\.css$#', $url ) && file_get_contents( $file ) === big( 'gp' ), 'CSS: Datei mit Prüfsumme im Namen, Inhalt identisch' );
$tag = abspeed_css_tag( "<link rel='stylesheet' id='generate-style-css' href='https://x.test/gp/style.min.css' media='all' />\n", 'generate-style' );
ok( strpos( $tag, "id='generate-style-css'" ) < strpos( $tag, "id='generate-style-inline-css' href='" . $url . "'" ), 'CSS: Link steht direkt hinter dem Stylesheet (gleiche Reihenfolge wie vorher)' );
ok( abspeed_css_tag( 'X', 'andere' ) === 'X', 'CSS: andere Stylesheets unverändert' );
ok( strpos( (string) $ws->registered['global-styles']->src, '/1ab-speed-css/global-styles-' ) !== false && empty( $ws->registered['global-styles']->extra['after'] ), 'CSS: Block ohne eigene Datei (global-styles) wird selbst zum Link' );
ok( ! empty( $ws->registered['neve-style']->extra['after'] ) === false, 'CSS: absolute, data: und /wp-content/-Adressen sind erlaubt' );
ok( ! empty( $ws->registered['klein']->extra['after'] ), 'CSS: kleiner Block bleibt inline' );
ok( ! empty( $ws->registered['relativ']->extra['after'] ), 'CSS: relative Bildadresse => bleibt inline (sicherer Rückfall)' );
ok( ! empty( $ws->registered['nicht-da']->extra['after'] ), 'CSS: nicht ausgegebene Styles werden nicht angefasst' );
ok( ! empty( $ws->registered['core-block-supports']->extra['after'] ), 'CSS: seitenabhängige Block-Styles bleiben inline' );
$n1 = count( glob( $GLOBALS['up'] . '/1ab-speed-css/*.css' ) );
$GLOBALS['ws'] = styles(); reset_page(); abspeed_css_move();
ok( count( glob( $GLOBALS['up'] . '/1ab-speed-css/*.css' ) ) === $n1, 'CSS: zweiter Aufruf nutzt vorhandene Datei' );
$ws = styles(); $ws->registered['generate-style']->extra['after'] = array( big( 'gp2' ) ); $GLOBALS['ws'] = $ws; reset_page(); abspeed_css_move();
$url2 = $GLOBALS['abspeed_css_links']['generate-style'];
ok( $url2 !== $url && is_file( $file ), 'CSS: geändertes CSS => neue Datei (Cache erneuert sich), alte bleibt für zwischengespeicherte Seiten' );
touch( $file, time() - 40 * DAY_IN_SECONDS );
abspeed_css_cleanup( $GLOBALS['up'] . '/1ab-speed-css' );
ok( ! is_file( $file ) && is_file( $GLOBALS['up'] . '/1ab-speed-css/' . basename( $url2 ) ), 'CSS: 30 Tage unbenutzte Datei wird gelöscht, aktuelle bleibt' );
opts( array( 'css_file' => 1, 'css_skip' => 'generate-style' ) ); $GLOBALS['ws'] = styles(); reset_page(); abspeed_css_move();
ok( ! empty( $GLOBALS['ws']->registered['generate-style']->extra['after'] ), 'CSS: Handle in „inline lassen“ bleibt inline' );
opts( array( 'css_file' => 1 ) );
// zu viele Fassungen
for ( $i = 0; $i < ABSPEED_CSS_VARIANTS; $i++ ) { abspeed_css_store( 'wechsel', big( 'v' . $i ) ); }
ok( abspeed_css_store( 'wechsel', big( 'v-neu' ) ) === false, 'CSS: Block mit zu vielen Fassungen bleibt inline' );
// Zusätzliches CSS
$GLOBALS['custom_css'] = big( 'custom' ); $GLOBALS['removed'] = array(); $GLOBALS['hooks']['wp_head'] = array();
abspeed_css_custom();
ok( $GLOBALS['removed'] && $GLOBALS['removed'][0][1] === 'wp_custom_css_cb' && $GLOBALS['removed'][0][2] === 101, 'Zusätzliches CSS: WordPress-Ausgabe entfernt' );
$cb = end( $GLOBALS['hooks']['wp_head'] ); ob_start(); call_user_func( $cb[0] ); $o = ob_get_clean();
ok( $cb[1] === 101 && strpos( $o, "<link rel='stylesheet' id='wp-custom-css' href='https://x.test/wp-content/uploads/1ab-speed-css/zusaetzliches-css-" ) === 0, 'Zusätzliches CSS: als Link an derselben Stelle' );
$GLOBALS['custom_css'] = '.a{}'; $GLOBALS['removed'] = array();
abspeed_css_custom();
ok( ! $GLOBALS['removed'], 'Zusätzliches CSS: kurz => bleibt inline' );
// Schreiben scheitert: uploads ist eine Datei statt ein Ordner
$keep = $GLOBALS['up']; $GLOBALS['up'] = $keep . '/blockiert'; file_put_contents( $GLOBALS['up'], 'x' );
$GLOBALS['ws'] = styles(); reset_page(); abspeed_css_move();
ok( ! empty( $GLOBALS['ws']->registered['generate-style']->extra['after'] ) && get_transient( 'abspeed_css_fail' ), 'CSS: Schreiben scheitert => bleibt inline, Pause wird gemerkt' );
ok( ! abspeed_css_on(), 'CSS: während der Pause aus' );
$GLOBALS['up'] = $keep; delete_transient( 'abspeed_css_fail' );
update_option( 'abspeed_css_broken', 'x' ); ok( ! abspeed_css_on(), 'CSS: fehlgeschlagener Selbsttest => aus' ); delete_option( 'abspeed_css_broken' );
ok( abspeed_css_url_ok( '/wp-content/a.png', 'https://cdn.test/up/x.css' ) === false, 'CSS: /pfad-Adresse bei anderem Host der Datei => inline' );
$GLOBALS['http_res'] = array( 'code' => 200, 'ct' => 'text/css', 'body' => 'body{}' );
ok( abspeed_css_selftest( true ) === 'ok' && abspeed_css_on(), 'CSS-Selbsttest: Datei abrufbar => an' );
$GLOBALS['http_res'] = array( 'code' => 403, 'ct' => 'text/html', 'body' => 'Forbidden' );
ok( abspeed_css_selftest( true ) !== 'ok' && ! abspeed_css_on(), 'CSS-Selbsttest: Datei gesperrt (403) => automatisch zurück auf inline' );
$GLOBALS['http_res'] = array( 'code' => 200, 'ct' => 'text/css; charset=utf-8', 'body' => 'body{}' );
ok( abspeed_css_selftest( true ) === 'ok' && abspeed_css_on(), 'CSS-Selbsttest: wieder erreichbar => wieder an' );
abspeed_css_reset();
ok( ! glob( $GLOBALS['up'] . '/1ab-speed-css/*.css' ), 'CSS: „neu erzeugen“ löscht die Dateien' );
rrmdir( $GLOBALS['up'] );

/* ---------- jQuery Migrate ---------- */
function scripts() { $s = new FakeStyles(); $s->add( 'jquery', false, array( 'jquery-core', 'jquery-migrate' ) ); $s->add( 'jquery-core', 'jq.js' ); $s->add( 'jquery-migrate', 'jqm.js' ); $s->add( 'alt-skript', 'alt.js', array( 'jquery' ) ); return $s; }
opts( array() ); $GLOBALS['wsc'] = scripts(); abspeed_jqm_need();
ok( in_array( 'jquery-migrate', $GLOBALS['wsc']->registered['jquery']->deps, true ), 'jQuery Migrate: standardmäßig unverändert' );
opts( array( 'jq_migrate' => 1, 'jq_need' => 'alt-skript' ) ); $GLOBALS['wsc'] = scripts(); abspeed_jqm_defaults( $GLOBALS['wsc'] );
ok( $GLOBALS['wsc']->registered['jquery']->deps === array( 'jquery-core' ), 'jQuery Migrate: an => jQuery ohne Migrate' );
abspeed_jqm_need();
ok( in_array( 'jquery-migrate', $GLOBALS['wsc']->registered['alt-skript']->deps, true ), 'jQuery Migrate: eingetragenes Skript bekommt Migrate' );

/* a3-Teil im eigenen Prozess */
/* Übernahmen aus speed-css-lazyload-alt */
opts( array( 'yt_thumb' => 1, 'yt_local' => 0 ) ); $h = abspeed_content( '<iframe src="https://www.youtube.com/embed/abcdefghijk"></iframe>' );
ok( substr_count( $h, ' style=' ) === 1 && strpos( $h, 'aspect-ratio:16/9;background-image:url(https://i.ytimg.com/vi/abcdefghijk/hqdefault.jpg)' ) !== false, 'YouTube-Vorschau: nur ein style-Attribut, Vorschaubild sichtbar' );
/* 0.9.6: Vorschaubild lokal */
$GLOBALS['tr'] = array(); $GLOBALS['abspeed_yt_fetches'] = 0; $GLOBALS['http_urls'] = array();
$jpg = "\xFF\xD8\xFF\xE0" . str_repeat( 'x', 5000 );
$GLOBALS['http_res'] = array( 'code' => 200, 'ct' => 'image/jpeg', 'body' => $jpg );
opts( array() ); $h = abspeed_content( '<iframe src="https://www.youtube.com/embed/lIT4qlc6rVU" width="560" height="315"></iframe>' );
ok( strpos( $h, 'background-image:url(https://x.test/wp-content/uploads/1ab-speed/yt/lIT4qlc6rVU.jpg)' ) !== false && substr_count( $h, ' style=' ) === 1, 'Lokales Vorschaubild: Standard an, Bild von der eigenen Seite' );
ok( is_file( $GLOBALS['up'] . '/1ab-speed/yt/lIT4qlc6rVU.jpg' ) && filesize( $GLOBALS['up'] . '/1ab-speed/yt/lIT4qlc6rVU.jpg' ) === strlen( $jpg ), 'Lokales Vorschaubild: Datei gespeichert' );
ok( strpos( $h, 'i.ytimg.com' ) === false, 'Lokales Vorschaubild: keine Google-Adresse im HTML' );
$GLOBALS['http_urls'] = array(); $GLOBALS['abspeed_yt_fetches'] = 0;
$h = abspeed_content( '<iframe src="https://www.youtube.com/embed/lIT4qlc6rVU"></iframe>' );
ok( count( $GLOBALS['http_urls'] ) === 0 && strpos( $h, '/1ab-speed/yt/lIT4qlc6rVU.jpg' ) !== false, 'Lokales Vorschaubild: zweiter Aufruf ohne neuen Download' );
$GLOBALS['http_res'] = array( 'code' => 404, 'ct' => 'text/html', 'body' => 'nope' ); $GLOBALS['http_urls'] = array(); $GLOBALS['abspeed_yt_fetches'] = 0;
$h = abspeed_content( '<iframe src="https://www.youtube.com/embed/zzzzzzzzzzz"></iframe>' );
ok( strpos( $h, 'background-image' ) === false && strpos( $h, 'abspeed-fc' ) !== false && ! empty( $GLOBALS['tr']['abspeed_ytf_zzzzzzzzzzz'] ), 'Lokales Vorschaubild: Fehler => Vorschau ohne Bild, Fehlschlag gemerkt' );
$n = count( $GLOBALS['http_urls'] ); $h = abspeed_content( '<iframe src="https://www.youtube.com/embed/zzzzzzzzzzz"></iframe>' );
ok( count( $GLOBALS['http_urls'] ) === $n, 'Lokales Vorschaubild: gemerkter Fehlschlag => kein neuer Download' );
opts( array( 'yt_thumb' => 1 ) ); $h = abspeed_content( '<iframe src="https://www.youtube.com/embed/zzzzzzzzzzz"></iframe>' );
ok( strpos( $h, 'https://i.ytimg.com/vi/zzzzzzzzzzz/hqdefault.jpg' ) !== false, 'Lokal nicht möglich + YouTube-Bild erlaubt => Rückfall auf YouTube' );
$GLOBALS['http_res'] = array( 'code' => 200, 'ct' => 'text/html', 'body' => '<html>' . str_repeat( 'x', 5000 ) ); $GLOBALS['abspeed_yt_fetches'] = 0;
opts( array() ); $h = abspeed_content( '<iframe src="https://www.youtube.com/embed/hhhhhhhhhhh"></iframe>' );
ok( strpos( $h, 'background-image' ) === false && ! is_file( $GLOBALS['up'] . '/1ab-speed/yt/hhhhhhhhhhh.jpg' ), 'Lokales Vorschaubild: keine Bilddatei (HTML) => nicht gespeichert' );
$GLOBALS['http_res'] = array( 'code' => 200, 'ct' => 'image/jpeg', 'body' => $jpg ); $GLOBALS['abspeed_yt_fetches'] = 0; $GLOBALS['http_urls'] = array();
$many = ''; for ( $i = 10; $i < 24; $i++ ) { $many .= '<iframe src="https://www.youtube.com/embed/aaaaaaaaa' . $i . '"></iframe>'; }
unset( $GLOBALS['abspeed_yt_t0'] ); $h = abspeed_content( $many );
ok( substr_count( $h, 'background-image' ) === 12, 'Lokales Vorschaubild: höchstens 12 Downloads pro Seitenaufruf (14 Videos => 12 mit Bild)' );
$GLOBALS['abspeed_yt_fetches'] = 0; $GLOBALS['abspeed_yt_t0'] = microtime( true ) - 10; $h = abspeed_content( '<iframe src="https://www.youtube.com/embed/bbbbbbbbbb1"></iframe>' );
ok( strpos( $h, 'background-image' ) === false, 'Lokales Vorschaubild: Zeitbudget 6 s überschritten => kein weiterer Download' );
opts( array( 'yt_local' => 0 ) ); $h = abspeed_content( '<iframe src="https://www.youtube.com/embed/lIT4qlc6rVU"></iframe>' );
ok( strpos( $h, 'background-image' ) === false, 'Lokales Vorschaubild aus und YouTube-Bild aus => schwarze Vorschau wie bisher' );
ok( abspeed_sanitize( array( 'yt_local' => '1' ) )['yt_local'] === 1 && abspeed_sanitize( array() )['yt_local'] === 0, 'Einstellung yt_local wird gespeichert' );
opts( array( 'youtube' => 0 ) ); $h = abspeed_content( '<iframe src="https://karte.test/x"></iframe><iframe src="https://www.youtube.com/embed/abcdefghijk"></iframe>' );
ok( strpos( $h, 'abspeed-fc' ) === false && substr_count( $h, 'loading="lazy"' ) >= 2, 'Klickvorschau aus: Iframes werden trotzdem verzögert' );
opts( array( 'bg' => 1 ) ); ob_start(); abspeed_bg_head(); $hd = ob_get_clean(); ob_start(); abspeed_bg_footer(); $ft = ob_get_clean();
ok( strpos( $hd, 'data-cfasync="false"' ) !== false && strpos( $hd, 'window.abspeedBg' ) !== false && strpos( $ft, 'window.abspeedBg=1' ) !== false, 'Hintergründe: Sicherheitsnetz ohne Fußskript, Rocket Loader ausgenommen' );
opts( array() );

/* sizes="auto": beim Hauptbild entfernen (sonst 100vw), bei verzögerten Bildern über WordPress ergänzen */
opts( array() ); reset_page();
$h = abspeed_content( '<img loading="lazy" src="https://x.test/a.jpg" srcset="https://x.test/a-300.jpg 300w, https://x.test/a.jpg 1200w" sizes="auto, (max-width: 1200px) 100vw, 1200px"><img src="https://x.test/b.jpg" srcset="https://x.test/b-300.jpg 300w" sizes="(max-width: 300px) 100vw, 300px">' );
ok( strpos( $h, 'sizes="(max-width: 1200px) 100vw, 1200px"' ) !== false && strpos( $h, 'fetchpriority="high"' ) !== false, 'Hauptbild: „auto“ aus sizes entfernt (sonst lädt der Browser die volle Breite)' );
ok( strpos( $h, 'sizes="auto, (max-width: 300px) 100vw, 300px"' ) !== false, 'Verzögertes Bild: sizes="auto, …" ergänzt (passende Bildgröße)' );

/* Inhalt von <script> wird nie angefasst (sonst JavaScript-Fehler durch eingefügte Anführungszeichen) */
opts( array( 'bg' => 1 ) ); reset_page();
$js = '<script>var t = "<img src=\\"x.jpg\\"><div style=\\"background:url(y.jpg)\\"></div>";</script>';
$h  = abspeed_bg_content( abspeed_content( '<img src="https://x.test/a.jpg">' . $js . '<img src="https://x.test/b.jpg"><div style="background-image:url(/c.jpg)"></div>' ) );
ok( strpos( $h, $js ) !== false && strpos( $h, 'loading="lazy"' ) !== false && strpos( $h, 'abspeed-bg' ) !== false, 'Inhalt von <script> bleibt unverändert, Bilder/Hintergründe davor und danach werden bearbeitet' );
opts( array() ); reset_page();
$out2 = array(); exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' rest', $out2, $rc2 );
echo implode( "\n", $out2 ) . "\n";
ok( $rc2 === 0, 'REST-Teil bestanden' );


/* ===================== 0.8 ===================== */
ok( strpos( file_get_contents( dirname( __DIR__ ) . '/speed/1ab-speed.php' ), ' * Version: ' . ABSPEED_VER . "\n" ) !== false, 'Version in Kopfzeile und Konstante gleich' );
$d = abspeed_defaults();
$neu = array( 'testmode', 'preload', 'spec', 'xmlrpc', 'embeds', 'head_clean', 'heartbeat', 'max_px', 'srcset_old', 'webp', 'webp_old', 'vgw_css' );
$alle0 = true; foreach ( $neu as $k ) { if ( ! array_key_exists( $k, $d ) || $d[ $k ] !== 0 ) { $alle0 = false; } }
ok( $alle0, '0.8: alle neuen Schalter standardmäßig aus' );
/* Testmodus */
opts( array( 'testmode' => 1, 'preload' => 1, 'xmlrpc' => 1, 'images' => 1 ) );
$GLOBALS['abspeed_view_mode_force'] = 'visitor';
ok( abspeed_opt( 'preload' ) === 0 && abspeed_opt( 'xmlrpc' ) === 1 && abspeed_opt( 'images' ) === 1, 'Testmodus: Besucher bekommen ⚗-Funktionen nicht, andere schon' );
$GLOBALS['abspeed_view_mode_force'] = 'tester';
ok( abspeed_opt( 'preload' ) === 1, 'Testmodus: Admin bekommt ⚗-Funktionen' );
$GLOBALS['abspeed_view_mode_force'] = 'off';
ok( abspeed_opt( 'images' ) === 0 && abspeed_opt( 'preload' ) === 0 && abspeed_opt( 'exclude' ) === 'no-lazy skip-lazy' && ! abspeed_active(), 'Vergleich ?abspeed=off: alle Schalter aus, Texte bleiben' );
$GLOBALS['abspeed_view_mode_force'] = '';
opts( array( 'testmode' => 0, 'preload' => 1 ) );
$GLOBALS['abspeed_view_mode_force'] = 'visitor';
ok( abspeed_opt( 'preload' ) === 1, 'Ohne Testmodus: Besucher bekommen eingeschaltete Funktionen' );
unset( $GLOBALS['abspeed_view_mode_force'] );
/* Vorladen */
opts( array( 'preload' => 1 ) );
$page = '<!doctype html><html><head><meta charset="utf-8"><link rel="stylesheet" href="a.css"></head><body><script>var x="<img fetchpriority=\"high\" src=\"js.jpg\">";</script><img src="https://x.test/logo.png"><img fetchpriority="high" src="https://x.test/h.jpg" srcset="https://x.test/h-300.jpg 300w, https://x.test/h.jpg 1200w" sizes="(max-width: 1200px) 100vw, 1200px"></body></html>';
$o = abspeed_preload_pass( $page );
ok( strpos( $o, '<meta charset="utf-8">' . "\n" . '<link rel="preload" as="image" href="https://x.test/h.jpg" imagesrcset="https://x.test/h-300.jpg 300w, https://x.test/h.jpg 1200w" imagesizes="(max-width: 1200px) 100vw, 1200px" fetchpriority="high">' ) !== false, 'Vorladen: Link mit genau src/srcset/sizes direkt nach meta charset (Bild in <script> ignoriert)' );
ok( abspeed_preload_pass( $o ) === $o, 'Vorladen: nie doppelt' );
$lz = str_replace( 'fetchpriority="high" src="https://x.test/h.jpg"', 'fetchpriority="high" loading="lazy" src="https://x.test/h.jpg"', $page );
ok( abspeed_preload_pass( $lz ) === $lz && abspeed_preload_pass( '<html><body><img fetchpriority="high" src="a.jpg"></body></html>' ) === '<html><body><img fetchpriority="high" src="a.jpg"></body></html>', 'Vorladen: nicht bei lazy-Bild und nicht ohne <head>' );
/* Links vorab laden */
opts( array( 'spec' => 1 ) );
$c = abspeed_spec_config( array( 'mode' => 'auto', 'eagerness' => 'auto' ) );
ok( $c['mode'] === 'prefetch' && $c['eagerness'] === 'moderate' && abspeed_spec_config( null ) === null, 'Links vorab: prefetch/moderate (kein prerender wegen Statistik), abgeschaltet bleibt abgeschaltet' );
opts( array() );
ok( abspeed_spec_config( array( 'mode' => 'auto', 'eagerness' => 'auto' ) ) === array( 'mode' => 'auto', 'eagerness' => 'auto' ), 'Links vorab: aus = WordPress-Standard' );
/* VG-Wort-CSS */
$GLOBALS['ws'] = (object) array( 'queue' => array( 'vgw', 'theme' ), 'registered' => array( 'vgw' => (object) array( 'src' => '/wp-content/plugins/vgw-metis/admin/css/vgw-metis-sidebar.css', 'deps' => array() ), 'theme' => (object) array( 'src' => '/t.css', 'deps' => array() ) ) );
opts( array( 'vgw_css' => 1 ) ); $GLOBALS['logged_in'] = true; abspeed_vgw_css();
ok( in_array( 'vgw', $GLOBALS['ws']->queue, true ), 'VG-Wort-CSS: für angemeldete Nutzer bleibt es' );
$GLOBALS['logged_in'] = false; abspeed_vgw_css();
ok( $GLOBALS['ws']->queue === array( 'theme' ), 'VG-Wort-CSS: für Besucher entfernt' );
$GLOBALS['ws']->queue = array( 'vgw', 'theme' ); $GLOBALS['ws']->registered['theme']->deps = array( 'vgw' ); abspeed_vgw_css();
ok( in_array( 'vgw', $GLOBALS['ws']->queue, true ), 'VG-Wort-CSS: bleibt, wenn ein anderes Stylesheet davon abhängt' );
opts( array() );
/* WebP ausliefern */
@mkdir( $GLOBALS['up'] . '/2026/11', 0777, true );
file_put_contents( $GLOBALS['up'] . '/2026/11/a-300x200.jpg', 'x' ); file_put_contents( $GLOBALS['up'] . '/2026/11/a-300x200.jpg.webp', 'x' ); file_put_contents( $GLOBALS['up'] . '/2026/11/a.jpg', 'x' );
opts( array( 'webp_old' => 1 ) ); delete_option( 'abspeed_webp_broken' );
$h = '<a href="https://x.test/wp-content/uploads/2026/11/a-300x200.jpg"><img src="https://x.test/wp-content/uploads/2026/11/a-300x200.jpg" srcset="https://x.test/wp-content/uploads/2026/11/a-300x200.jpg 300w, https://x.test/wp-content/uploads/2026/11/a.jpg 1200w"></a>';
$w = abspeed_webp_html( $h );
ok( strpos( $w, 'src="https://x.test/wp-content/uploads/2026/11/a-300x200.jpg.webp"' ) !== false && strpos( $w, 'a-300x200.jpg.webp 300w' ) !== false && strpos( $w, 'a.jpg 1200w' ) !== false, 'WebP: nur Dateien mit vorhandenem .webp werden ersetzt' );
ok( strpos( $w, '<a href="https://x.test/wp-content/uploads/2026/11/a-300x200.jpg">' ) !== false, 'WebP: Links auf das Original bleiben' );
update_option( 'abspeed_webp_broken', 'kaputt' );
ok( abspeed_webp_html( $h ) === $h, 'WebP: Selbsttest fehlgeschlagen → keine Änderung' );
delete_option( 'abspeed_webp_broken' ); opts( array() );
ok( abspeed_webp_html( $h ) === $h, 'WebP: ausgeschaltet → keine Änderung' );
/* Dateiname mit Doppelpunkt („Name..jpg“) ist erlaubt, echte Pfadteile „..“ bleiben gesperrt */
$ub = '//x.test/wp-content/uploads';
ok( abspeed_url_to_file( 'https://x.test/wp-content/uploads/2026/11/Name..jpg', $ub, '/up' ) === '/up/2026/11/Name..jpg', 'url_to_file: Name..jpg erlaubt' );
ok( abspeed_url_to_file( 'https://x.test/wp-content/uploads/../wp-config.jpg', $ub, '/up' ) === '', 'url_to_file: ../ gesperrt' );
ok( abspeed_url_to_file( 'https://x.test/wp-content/uploads/2026/%2e%2e/x.jpg', $ub, '/up' ) === '', 'url_to_file: %2e%2e gesperrt' );
ok( abspeed_url_to_file( 'https://x.test/wp-content/uploads/2026/..%5Cx.jpg', $ub, '/up' ) === '', 'url_to_file: ..%5C gesperrt' );
ok( abspeed_url_to_file( 'https://x.test/wp-content/uploads/2026/..x.jpg', $ub, '/up' ) !== '', 'url_to_file: ..x.jpg ist nur ein Dateiname' );
ok( abspeed_url_to_file( 'https://x.test/wp-content/uploads/2026/..\\..\\x.jpg', $ub, '/up' ) === '', 'url_to_file: ..\\ gesperrt' );
opts( array( 'webp_old' => 1 ) );
file_put_contents( $GLOBALS['up'] . '/2026/11/Name..jpg', 'x' ); file_put_contents( $GLOBALS['up'] . '/2026/11/Name..jpg.webp', 'x' );
ok( strpos( abspeed_webp_html( '<img src="https://x.test/wp-content/uploads/2026/11/Name..jpg" srcset="https://x.test/wp-content/uploads/2026/11/Name..jpg 300w, https://x.test/wp-content/uploads/2026/11/Name..jpg 600w">' ), 'Name..jpg.webp' ) !== false, 'WebP: Name..jpg bekommt WebP' );
opts( array() );
/* Einstellungen speichern */
$GLOBALS['abspeed_webp_tested'] = 1;
$s8 = abspeed_sanitize( array( 'testmode' => '1', 'max_px' => '50', 'webp' => 'on' ) );
ok( $s8['testmode'] === 1 && $s8['max_px'] === 800 && $s8['webp'] === 1 && $s8['preload'] === 0, 'Einstellungen 0.8: Schalter und Höchstgröße (mind. 800 px) sauber gespeichert' );
$s8 = abspeed_sanitize( array( 'max_px' => '' ) );
ok( $s8['max_px'] === 0, 'Höchstgröße leer = WordPress-Standard' );

/* ===================== 0.10.2 srcset-Filter ===================== */
ok( abspeed_defaults()['srcset_fix'] === 1, '0.10.2: srcset_fix standardmäßig AN' );
$ud = $GLOBALS['up'] . '/2026/12'; wp_mkdir_p( $ud );
touch( $ud . '/foto-300x200.jpg' ); touch( $ud . '/foto-1024x683.jpg' ); // foto-1280x853..jpg fehlt
$bu = 'https://x.test/wp-content/uploads/2026/12/';
$src = array( 300 => array( 'url' => $bu . 'foto-300x200.jpg', 'descriptor' => 'w', 'value' => 300 ), 1024 => array( 'url' => $bu . 'foto-1024x683.jpg', 'descriptor' => 'w', 'value' => 1024 ), 1280 => array( 'url' => $bu . 'foto-1280x853..jpg', 'descriptor' => 'w', 'value' => 1280 ), 2000 => array( 'url' => 'https://cdn.fremd/x.jpg', 'descriptor' => 'w', 'value' => 2000 ) );
opts( array() );
$r = abspeed_srcset_fix( $src, array( 1280, 853 ), $bu . 'foto-1024x683.jpg', array(), 1 );
ok( array_keys( $r ) === array( 300, 1024, 2000 ), 'srcset-Filter: fehlende Datei raus, vorhandene und fremde Adressen bleiben' );
opts( array( 'srcset_fix' => 0 ) );
ok( count( abspeed_srcset_fix( $src ) ) === 4, 'srcset-Filter: abgeschaltet → unverändert' );
opts( array() );
$nur = array( 1280 => $src[1280] );
ok( abspeed_srcset_fix( $nur ) === $nur, 'srcset-Filter: nie ein leeres srcset' );
ok( abspeed_sanitize( array() )['srcset_fix'] === 0 && abspeed_sanitize( array( 'srcset_fix' => '1' ) )['srcset_fix'] === 1, 'srcset-Filter: Einstellung speicherbar' );

$out = array(); exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' a3', $out, $rc );
echo implode( "\n", $out ) . "\n";
ok( $rc === 0, 'a3-Teil bestanden' );

echo $fail ? "$fail FEHLER\n" : "Alles bestanden\n";
