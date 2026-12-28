<?php
/**
 * Tierhilfe – Test ohne WordPress (nur PHP-CLI, mit kleinen Ersatzfunktionen) für zwei Dinge aus 1.0.0-beta.3:
 *  1. Die Erkennung der neuen Bausteine hinweis, endblock, endblock-tiere, endblock-tiere2 (inc/bausteine.php).
 *  2. Den Hinweis auf „Zusätzliches CSS“ des vorigen Themes (inc/vorheriges-css.php): merken, Hinweis, Übernehmen, Ausblenden.
 *
 * Aufruf im Repo:  php theme/pruefung/test-bausteine-und-altes-css.php
 * Ende mit Code 1, wenn etwas nicht stimmt. Nicht Teil des Theme-ZIPs.
 *
 * @package Tierhilfe
 */

// phpcs:disable -- Werkzeug für die Kommandozeile, keine Theme-Datei.
define( 'ABSPATH', __DIR__ );
$theme = dirname( __DIR__ ) . '/tierhilfe';

// ---- Ersatz für WordPress -------------------------------------------------------------------------------------------
$GLOBALS['t'] = array(
	'inhalt'   => '',
	'widgets'  => array(),   // Bereich => Liste von Widget-IDs.
	'optionen' => array(),   // Option => Wert.
	'css'      => array(),   // Theme-Ordner => Zusätzliches CSS.
	'kann'     => true,
	'update'   => null,      // zuletzt geschriebenes CSS.
);
function tierhilfe_fuss_video() { return false; }
function tierhilfe_mix_aktiv() { return false; }
function tierhilfe_mix_top() { return array(); }
class WP_Theme {
	private $ordner;
	public function __construct( $ordner ) { $this->ordner = $ordner; }
	public function get_stylesheet() { return $this->ordner; }
}
class Redirect_Ausnahme extends Exception {}
function is_singular() { return true; }
function get_queried_object() { $p = new WP_Post(); $p->post_content = $GLOBALS['t']['inhalt']; return $p; }
class WP_Post { public $post_content = ''; }
function get_queried_object_id() { return 1; }
function has_post_thumbnail( $id = 0 ) { return true; }
function is_front_page() { return false; }
function is_paged() { return false; }
function is_page_template() { return false; }
function tierhilfe_seitenleiste_position() { return 'rechts'; }
function tierhilfe_wert( $k ) { return false; }
function comments_open() { return false; }
function get_comments_number() { return 0; }
function is_active_widget( $a = false, $b = false, $id = '' ) { return ! empty( $GLOBALS['t']['aktiv'][ $id ] ); }
function is_singular_post() { return true; }
function wp_get_sidebars_widgets() { return $GLOBALS['t']['widgets']; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['t']['optionen'] ) ? $GLOBALS['t']['optionen'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['t']['optionen'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['t']['optionen'][ $k ] ); return true; }
function add_action() {}
function add_filter() {}
function apply_filters( $n, $v ) { return $v; }
function wp_styles() { return new stdClass(); }
function get_stylesheet() { return 'tierhilfe'; }
function wp_get_custom_css( $ordner = '' ) { $o = $ordner ? $ordner : 'tierhilfe'; return isset( $GLOBALS['t']['css'][ $o ] ) ? $GLOBALS['t']['css'][ $o ] : ''; }
function wp_strip_all_tags( $s ) { return trim( strip_tags( $s ) ); }
function current_user_can() { return $GLOBALS['t']['kann']; }
function check_admin_referer() { return true; }
function wp_update_custom_css_post( $css, $args = array() ) { $GLOBALS['t']['update'] = $css; $GLOBALS['t']['css'][ $args['stylesheet'] ] = $css; return true; }
function is_wp_error() { return false; }
function admin_url( $p = '' ) { return 'https://beispiel.test/wp-admin/' . $p; }
function wp_safe_redirect( $u ) { throw new Redirect_Ausnahme( $u ); }
function wp_get_referer() { return 'https://beispiel.test/wp-admin/themes.php'; }
function wp_nonce_url( $u ) { return $u . '&_wpnonce=x'; }
function esc_html( $s ) { return htmlspecialchars( $s ); }
function esc_url( $s ) { return $s; }
function esc_html_e( $s ) { echo htmlspecialchars( $s ); }
function esc_html__( $s ) { return htmlspecialchars( $s ); }
function __( $s ) { return $s; }
function number_format_i18n( $n, $d = 0 ) { return number_format( $n, $d, ',', '.' ); }
function wp_die( $m ) { throw new Exception( 'wp_die: ' . $m ); }
function get_template_directory() { return $GLOBALS['theme']; }

require $theme . '/inc/bausteine.php';
require $theme . '/inc/vorheriges-css.php';

// Fälle für die Bausteinerkennung. Jeder läuft in einem eigenen PHP-Prozess, weil tierhilfe_baustein_text() je Anfrage
// zwischenspeichert (so wie WordPress je Seitenaufruf).
$faelle = array(
	'text'    => array( '<p>Nur Text.</p>', array() ),
	'tiere'   => array( '<div class="sm-world"><div class="sm-crawl" aria-hidden="true"></div><div class="sm-full sm-light"></div></div>', array() ),
	'streifen' => array( '<div class="sm-world"><div class="sm-strip"></div></div>', array() ),
	'hinweis' => array( '<p>Text</p>', array( 'sidebar-1' => '<div class="uh-box"><h3 class="uh-title">x</h3></div>' ) ),
	'footer'  => array( '<p>Text</p>', array( 'footer-1' => '<ul class="sh-pop"><li>x</li></ul>' ) ),
	'favoriten' => array( '<p>Text</p>', array(), 'tierhilfe_favoriten' ),
	'aehnlich' => array( '<p class="uh-boxen">Text</p><span class="xsm-world">y</span>', array() ),
);
if ( isset( $argv[1] ) && 0 === strpos( $argv[1], '--fall=' ) ) {
	$fall                      = $faelle[ substr( $argv[1], 7 ) ];
	$GLOBALS['t']['inhalt']    = $fall[0];
	if ( isset( $fall[2] ) ) {
		$GLOBALS['t']['aktiv'][ $fall[2] ] = true;
	}
	foreach ( $fall[1] as $bereich => $html ) {
		$GLOBALS['t']['widgets'][ $bereich ]               = array( 'custom_html-2' );
		$GLOBALS['t']['optionen']['widget_custom_html'][2] = array( 'content' => $html );
	}
	echo wp_json_encode_ersatz( array_keys( array_filter( tierhilfe_bausteine() ) ) );
	exit( 0 );
}
function wp_json_encode_ersatz( $v ) { return json_encode( $v ); }

$fehler = 0;
$zeile  = function ( $ok, $text ) use ( &$fehler ) {
	echo ( $ok ? '  ok    ' : '  FEHLER ' ) . $text . "\n";
	if ( ! $ok ) {
		++$fehler;
	}
};

// ---- 1. Baustein-Erkennung ------------------------------------------------------------------------------------------
echo "Bausteine: Erkennung\n";
$an = function ( $name ) {
	$aus = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --fall=' . escapeshellarg( $name ) . ' 2>&1' );
	$g   = json_decode( (string) $aus, true );
	return is_array( $g ) ? $g : array( 'FEHLER: ' . $aus );
};
$neue = array( 'hinweis', 'endblock', 'endblock-tiere', 'endblock-tiere2' );
$g    = $an( 'text' );
$zeile( ! array_intersect( $neue, $g ), 'Seite ohne Endblock und Hinweis lädt keinen der vier neuen Bausteine' );
$g = $an( 'tiere' );
$zeile( in_array( 'endblock', $g, true ) && in_array( 'endblock-tiere', $g, true ) && in_array( 'endblock-tiere2', $g, true ), 'Endblock mit Tieren: endblock, endblock-tiere, endblock-tiere2' );
$zeile( ! in_array( 'hinweis', $g, true ), 'Endblock braucht den Baustein hinweis nicht' );
$g = $an( 'streifen' );
$zeile( in_array( 'endblock', $g, true ) && ! in_array( 'endblock-tiere', $g, true ) && ! in_array( 'endblock-tiere2', $g, true ), 'Endblock ohne sm-crawl: nur endblock, keine Tier-Dateien' );
$g = $an( 'hinweis' );
$zeile( in_array( 'hinweis', $g, true ) && ! in_array( 'endblock', $g, true ), 'uh-box im Seitenleisten-Widget: hinweis (und kein Endblock)' );
$g = $an( 'footer' );
$zeile( in_array( 'hinweis', $g, true ), 'sh-pop im Footer-Widget: hinweis' );
$g = $an( 'aehnlich' );
$zeile( ! array_intersect( $neue, $g ), 'ähnliche Wörter (uh-boxen, xsm-world) lösen nichts aus' );
$namen = array_keys( tierhilfe_bausteine() );
$zeile( array_search( 'endblock', $namen, true ) > array_search( 'sm', $namen, true ), 'Reihenfolge: endblock steht nach sm (gleiche Rangfolge wie im alten Zusätzlichen CSS)' );
foreach ( $neue as $b ) {
	$zeile( is_readable( $theme . '/css/' . $b . '.css' ), "css/$b.css ist vorhanden" );
}

// Neu in 1.0.0-beta.5: Seitenleiste im Kartenlook, schöne Knöpfe, Widget „Lieblingsartikel“.
$g = $an( 'text' );
$zeile( in_array( 'seitenleiste', $g, true ), 'Seitenleiste an: Baustein seitenleiste wird geladen' );
$zeile( in_array( 'knoepfe', $g, true ), 'Seitenleiste an: Baustein knoepfe wird geladen' );
$zeile( ! in_array( 'favoriten', $g, true ), 'Ohne Widget „Lieblingsartikel“: kein Baustein favoriten' );
$g = $an( 'favoriten' );
$zeile( in_array( 'favoriten', $g, true ), 'Widget „Lieblingsartikel“ aktiv: Baustein favoriten' );
$namen = array_keys( tierhilfe_bausteine() );
$zeile( array_search( 'knoepfe', $namen, true ) > array_search( 'hinweis', $namen, true ) && array_search( 'knoepfe', $namen, true ) > array_search( 'sab', $namen, true ), 'Reihenfolge: knoepfe steht nach hinweis und sab (überschreibt deren Grundform)' );
$zeile( array_search( 'favoriten', $namen, true ) > array_search( 'seitenleiste', $namen, true ), 'Reihenfolge: favoriten steht nach seitenleiste (Pfeil und Abstände der Liste werden überschrieben)' );
foreach ( array( 'seitenleiste', 'knoepfe', 'favoriten' ) as $b ) {
	$pfad = $theme . '/css/' . $b . '.css';
	$zeile( is_readable( $pfad ) && filesize( $pfad ) <= 8192, "css/$b.css vorhanden und höchstens 8.192 Byte" );
}

// ---- 2. Zusätzliches CSS des vorigen Themes -------------------------------------------------------------------------
echo "Vorheriges Zusätzliches CSS\n";
$GLOBALS['t']['optionen'] = array();
$GLOBALS['t']['css']      = array( 'neve' => '.sm-world{margin:0}', 'tierhilfe' => '' );
tierhilfe_altes_css_merken( 'Neve', new WP_Theme( 'neve' ) );
$daten = tierhilfe_altes_css_daten();
$zeile( is_array( $daten ) && 'neve' === $daten['ordner'] && 'Neve' === $daten['name'] && 19 === $daten['bytes'], 'Wechsel von Neve mit CSS: Angaben gemerkt' );
ob_start();
tierhilfe_altes_css_hinweis();
$html = ob_get_clean();
$zeile( false !== strpos( $html, 'notice-warning' ) && false !== strpos( $html, 'Neve' ) && false !== strpos( $html, 'tierhilfe_altes_css_uebernehmen' ) && false !== strpos( $html, 'tierhilfe_altes_css_ausblenden' ), 'Hinweis zeigt Namen und beide Knöpfe' );
$GLOBALS['t']['kann'] = false;
ob_start();
tierhilfe_altes_css_hinweis();
$zeile( '' === ob_get_clean(), 'Ohne Recht „Themes bearbeiten“ kein Hinweis' );
$GLOBALS['t']['kann'] = true;

$GLOBALS['t']['css']['tierhilfe'] = '.a{color:red}';
$zeile( null === tierhilfe_altes_css_daten() && null === get_option( 'tierhilfe_altes_css', null ), 'Hat Tierhilfe schon eigenes CSS: kein Hinweis, Merkzettel gelöscht' );

$GLOBALS['t']['css']['tierhilfe'] = '';
tierhilfe_altes_css_merken( 'Neve', new WP_Theme( 'neve' ) );
try {
	tierhilfe_altes_css_uebernehmen();
	$zeile( false, 'Übernehmen leitet weiter' );
} catch ( Redirect_Ausnahme $e ) {
	$zeile( false !== strpos( $e->getMessage(), 'customize.php' ) && false !== strpos( $e->getMessage(), 'custom_css' ), 'Übernehmen: weiter zum Zusätzlichen CSS im Customizer' );
}
$neu = $GLOBALS['t']['update'];
$zeile( is_string( $neu ) && false !== strpos( $neu, '.sm-world{margin:0}' ) && 0 === strpos( $neu, '/* Copied from theme Neve */' ), 'Übernehmen: altes CSS mit Kopfkommentar in Tierhilfe gespeichert' );
$zeile( null === get_option( 'tierhilfe_altes_css', null ), 'Übernehmen: Merkzettel danach gelöscht' );
$zeile( '.sm-world{margin:0}' === $GLOBALS['t']['css']['neve'], 'Das CSS des alten Themes bleibt unberührt' );

$GLOBALS['t']['css']['tierhilfe'] = '.eigen{top:0}';
tierhilfe_altes_css_merken( 'Neve', new WP_Theme( 'neve' ) );
$zeile( is_array( get_option( 'tierhilfe_altes_css', null ) ), 'Merkzettel auch dann angelegt, wenn Tierhilfe schon CSS hat (die Prüfung folgt beim Anzeigen)' );
$GLOBALS['t']['css']['tierhilfe'] = '';
tierhilfe_altes_css_merken( 'Neve', new WP_Theme( 'neve' ) );
$GLOBALS['t']['css']['tierhilfe'] = '.eigen{top:0}';
$GLOBALS['t']['optionen']['tierhilfe_altes_css'] = array( 'ordner' => 'neve', 'name' => 'Neve*/', 'bytes' => 19 );
$GLOBALS['t']['css']['tierhilfe'] = '';
try {
	tierhilfe_altes_css_uebernehmen();
} catch ( Redirect_Ausnahme $e ) {
	$zeile( false === strpos( explode( "\n", (string) $GLOBALS['t']['update'] )[0], '*/ */' ) && 1 === substr_count( explode( "\n", (string) $GLOBALS['t']['update'] )[0], '*/' ), 'Name mit „*/“ kann den Kommentar nicht aufbrechen' );
}

$GLOBALS['t']['css']['tierhilfe'] = '';
tierhilfe_altes_css_merken( 'Neve', new WP_Theme( 'neve' ) );
try {
	tierhilfe_altes_css_ausblenden();
} catch ( Redirect_Ausnahme $e ) {
	$zeile( null === get_option( 'tierhilfe_altes_css', null ) && false !== strpos( $e->getMessage(), 'themes.php' ), 'Ausblenden: Merkzettel gelöscht, zurück zur vorigen Seite' );
}

$GLOBALS['t']['css']['neve'] = '';
tierhilfe_altes_css_merken( 'Neve', new WP_Theme( 'neve' ) );
$zeile( null === get_option( 'tierhilfe_altes_css', null ), 'Altes Theme ohne Zusätzliches CSS: nichts gemerkt' );
tierhilfe_altes_css_merken( 'Neve', null );
$zeile( true, 'Ohne Theme-Objekt (ältere WordPress-Versionen) kein Fehler' );

echo $fehler ? "\n$fehler Fehler.\n" : "\nAlles in Ordnung.\n";
exit( $fehler ? 1 : 0 );
