<?php
// Offline-Test der WordPress-Anbindung von 1AB Spamschutz mit Attrappen für WordPress und die Datenbank: php tests/test-spamschutz-wp.php
// Geprüft wird der Ablauf (Hooks, Modi, Protokoll, Lernen aus Klicks und von Akismet). Echte SQL-Abfragen werden hier NICHT ausgeführt.
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'ABSPAM_VER', '0.3.0' ); define( 'ABSPAM_FILE', dirname( __DIR__ ) . '/spamschutz/1ab-spamschutz.php' );
const DAY_IN_SECONDS = 86400; const HOUR_IN_SECONDS = 3600; const ARRAY_N = 'N'; const ARRAY_A = 'A'; const OBJECT_K = 'K';

$GLOBALS['opt'] = array(); $GLOBALS['cmeta'] = array(); $GLOBALS['hooks'] = array(); $GLOBALS['user'] = ''; $GLOBALS['admin'] = false; $GLOBALS['deleted'] = array();
function add_action( $h, $f, $p = 10, $a = 1 ) { $GLOBALS['hooks'][ $h ][] = array( $f, $p ); return true; }
function add_filter( $h, $f, $p = 10, $a = 1 ) { return add_action( $h, $f, $p, $a ); }
function register_activation_hook( ...$a ) {} function register_deactivation_hook( ...$a ) {}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opt'] ) ? $GLOBALS['opt'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; return true; }
function get_comment_meta( $id, $k, $s = true ) { return isset( $GLOBALS['cmeta'][ $id ][ $k ] ) ? $GLOBALS['cmeta'][ $id ][ $k ] : ''; }
function update_comment_meta( $id, $k, $v ) { $GLOBALS['cmeta'][ $id ][ $k ] = $v; return true; }
function is_user_logged_in() { return $GLOBALS['user'] !== ''; }
function current_user_can( $c ) { return $GLOBALS['user'] === 'mod' || ( $GLOBALS['user'] === 'admin' && true ); }
function is_admin() { return $GLOBALS['admin']; } function wp_doing_cron() { return false; }
function wp_unslash( $v ) { return $v; }
function home_url( $p = '' ) { return 'https://schneckenhilfe.de' . $p; }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function wp_delete_comment( $id, $force = false ) { $GLOBALS['deleted'][] = (int) $id; return true; }
function is_wp_error( $x ) { return $x instanceof WP_Error; } class WP_Error {}
function get_comment( $id ) { return isset( $GLOBALS['comments'][ $id ] ) ? $GLOBALS['comments'][ $id ] : null; }

class FakeDB {
	public $prefix = 'wp_'; public $comments = 'wp_comments'; public $commentmeta = 'wp_commentmeta';
	public $q = array(); public $inserts = array(); public $updates = array(); public $canned = array();
	function prepare( $sql, ...$args ) {
		if ( count( $args ) === 1 && is_array( $args[0] ) ) { $args = $args[0]; }
		$i = 0; return preg_replace_callback( '/%[sd]/', function ( $m ) use ( &$i, $args ) { $v = $args[ $i++ ]; return $m[0] === '%d' ? (int) $v : "'" . addslashes( (string) $v ) . "'"; }, $sql );
	}
	function query( $sql ) { $this->q[] = $sql; return 1; }
	function insert( $t, $d, $f = null ) { $this->inserts[] = array( $t, $d ); return 1; }
	function update( $t, $d, $w, $f = null ) { $this->updates[] = array( $t, $d, $w ); return 1; }
	private function canned( $sql, $d ) { $this->q[] = $sql; foreach ( $this->canned as $re => $v ) { if ( preg_match( $re, $sql ) ) { return is_callable( $v ) ? $v( $sql ) : $v; } } return $d; }
	function get_row( $sql, $o = null ) { return $this->canned( $sql, null ); }
	function get_var( $sql ) { return $this->canned( $sql, 0 ); }
	function get_results( $sql, $o = null ) { return $this->canned( $sql, array() ); }
	function get_col( $sql ) { return $this->canned( $sql, array() ); }
}
$GLOBALS['wpdb'] = new FakeDB();

require dirname( __DIR__ ) . '/spamschutz/inc/core.php';
require dirname( __DIR__ ) . '/spamschutz/inc/wp.php';

const MB_IN_BYTES = 1048576;
class Redirect extends Exception {}
function add_menu_page( ...$a ) {} function plugin_basename( $f ) { return '1ab-spamschutz/1ab-spamschutz.php'; }
function esc_url( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); } function esc_html( $t ) { return htmlspecialchars( (string) $t ); } function esc_textarea( $t ) { return htmlspecialchars( (string) $t ); }
function admin_url( $p = '' ) { return 'https://schneckenhilfe.de/wp-admin/' . $p; }
function add_query_arg( $a, $u ) { return $u . ( strpos( $u, '?' ) === false ? '?' : '&' ) . http_build_query( $a ); }
function checked( $a, $b = true, $e = true ) { return $a == $b ? ' checked="checked"' : ''; } function selected( $a, $b = true, $e = true ) { return $a == $b ? ' selected="selected"' : ''; }
function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $e = true ) { return '<input type="hidden" name="' . $n . '" value="n">'; }
function wp_create_nonce( $a = -1 ) { return 'n'; } function check_admin_referer( $a ) { return true; }
function wp_date( $f, $t = null ) { return gmdate( $f, $t ); } function wp_trim_words( $t, $n = 55 ) { return implode( ' ', array_slice( explode( ' ', $t ), 0, $n ) ); } function wp_strip_all_tags( $t ) { return strip_tags( $t ); }
function sanitize_textarea_field( $t ) { return trim( strip_tags( (string) $t ) ); } function sanitize_text_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function esc_url_raw( $u ) { return (string) $u; } function wp_nonce_url( $u, $a ) { return $u . '&_wpnonce=n'; } function get_locale() { return 'de_DE'; } function clean_comment_cache( $id ) {}
function wp_set_comment_status( $id, $s ) { $GLOBALS['setstatus'][] = array( $id, $s ); return true; } function wp_add_dashboard_widget( ...$a ) { $GLOBALS['widget'] = $a; }
function wp_safe_redirect( $u ) { throw new Redirect( $u ); } function wp_die( $m = '' ) { throw new Exception( 'wp_die: ' . $m ); }
function get_transient( $k ) { return isset( $GLOBALS['tr'][ $k ] ) ? $GLOBALS['tr'][ $k ] : false; } function set_transient( $k, $v, $t = 0 ) { $GLOBALS['tr'][ $k ] = $v; return true; } function delete_transient( $k ) { unset( $GLOBALS['tr'][ $k ] ); return true; }
require dirname( __DIR__ ) . '/spamschutz/inc/admin.php';

$fail = 0;
function ok( $c, $m ) { global $fail; echo ( $c ? 'OK   ' : 'FEHLER ' ) . $m . "\n"; if ( ! $c ) { $fail++; } }
function set_mode( $m ) { $o = abspam_defaults(); $o['mode'] = $m; update_option( 'abspam_options', $o ); }
function token( $e = 42000, $k = 35, $p = 9 ) { return '2.' . $e . '.' . $k . '.' . $p . '.' . ABSPAM_Signals::token_checksum( $e, $k, $p, abspam_salt() ); }
function request( $post = array() ) {
	$_POST = array_merge( array( 'abspam_j' => token() ), $post );
	$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Chrome/126'; $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'de-DE'; $_SERVER['HTTP_REFERER'] = 'https://schneckenhilfe.de/beitrag/'; $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
}
function cd( $content, $extra = array() ) { return array_merge( array( 'comment_author' => 'Marion', 'comment_author_email' => 'marion@example.de', 'comment_author_url' => '', 'comment_content' => $content, 'comment_type' => 'comment', 'comment_post_ID' => 12, 'comment_agent' => 'Mozilla/5.0 Chrome/126', 'comment_author_IP' => '203.0.113.7' ), $extra ); }
/** Wie WordPress: Filter aufrufen, Kommentar „einfügen“, Aktion aufrufen. */
function submit( $data, $approved = 1, $id = 100, $akismet = null ) {
	$GLOBALS['wpdb']->inserts = array();
	$res = abspam_pre_approved( $approved, $data );
	if ( $akismet !== null ) { update_comment_meta( $id, 'akismet_result', $akismet ); }
	abspam_comment_post( $id, $res, $data );
	return $res;
}

/* ---------- Formularfelder ---------- */
set_mode( 'observe' );
ob_start(); abspam_form_fields(); $html = ob_get_clean();
ok( strpos( $html, 'name="' . abspam_hp_name() . '"' ) !== false && strpos( $html, 'name="abspam_j"' ) !== false, 'Formular enthält Honigtopf-Feld und Browser-Angabe' );
ok( strpos( $html, 'tabindex="-1"' ) !== false && strpos( $html, 'aria-hidden="true"' ) !== false, 'Honigtopf ist für Tastatur und Screenreader versteckt' );
ok( strpos( $html, '"2."+e+"."+k+"."+p+"."' ) !== false && strpos( $html, 'p*17' ) !== false && strpos( $html, 'pointermove' ) !== false && strpos( $html, 'once:true' ) !== false, 'Skript Version 2 meldet Verhalten (Zeiger, Berührung, Scrollen, Taste, Klick) einmalig' );
ok( strpos( $html, '%65521' ) !== false && strpos( $html, '+' . abspam_salt() . ')' ) !== false, 'Skript enthält die Prüfzahl-Formel mit dem Salz dieser Seite' );
ob_start(); abspam_form_fields(); ok( ob_get_clean() === '', 'Felder werden nur einmal ausgegeben' );
if ( getenv( 'ABSPAM_DUMP_FORM' ) ) { file_put_contents( getenv( 'ABSPAM_DUMP_FORM' ), json_encode( array( 'html' => $html, 'salt' => abspam_salt() ) ) ); }

/* ---------- Beobachten: greift nicht ein, protokolliert ---------- */
request();
$r = submit( cd( 'Danke für den Tipp mit den Bierfallen, hat gut funktioniert.' ) );
$row = $GLOBALS['wpdb']->inserts[0][1];
ok( $r === 1, 'Beobachten: unauffälliger Kommentar bleibt wie von WordPress entschieden' );
ok( $row['modus'] === 'observe' && $row['decision'] === 'ham' && $row['fin'] === 'approved' && $row['akismet'] === null && $row['comment_id'] === 100 && $row['post_id'] === 12, 'Protokollzeile stimmt (Modus, Urteil, Stand, kein Akismet)' );
ok( strlen( $row['ip_hash'] ) === 16 && $row['ip_hash'] !== '203.0.113.7' && strlen( $row['email_hash'] ) === 16, 'IP und E-Mail stehen nur als 16-stelliges Kürzel im Protokoll' );
ok( strpos( get_comment_meta( 100, 'abspam' ), '|ham|' ) !== false, 'Kommentar bekommt Punkte als Metadaten (für die Spalte)' );
request( array( abspam_hp_name() => 'http://spam.example' ) );
$r = submit( cd( 'Great post http://a.xyz/1 http://b.xyz/2' ), 1, 101 );
ok( $r === 1 && $GLOBALS['wpdb']->inserts[0][1]['decision'] === 'spam', 'Beobachten: Spam wird als „Spam“ protokolliert, aber nicht aussortiert' );

/* ---------- Beobachten: Lob-Spam wird trotzdem zurückgehalten ---------- */
$lob = 'Toller Beitrag! Ich fand die Tipps sehr hilfreich. Ich werde eure Empfehlungen auf jeden Fall ausprobieren. Danke!';
request();
ok( submit( cd( $lob, array( 'comment_author' => 'Win' ) ), 1, 120 ) === 0 && $GLOBALS['wpdb']->inserts[0][1]['fin'] === 'hold', 'Beobachten: Lob-Spam wartet auf Freigabe' );
request();
ok( submit( cd( $lob ), 1, 121 ) === 1, 'Beobachten: gleicher Text mit normalem Namen bleibt freigegeben' );
$o = abspam_defaults(); $o['lob_hold'] = 0; update_option( 'abspam_options', $o ); request();
ok( submit( cd( $lob . ' Gern.', array( 'comment_author' => 'Win' ) ), 1, 122 ) === 1, 'Schalter aus: Beobachten greift nicht ein' );
set_mode( 'observe' );

/* ---------- Aktiv ---------- */
set_mode( 'active' );
request( array( abspam_hp_name() => 'x' ) );
ok( submit( cd( 'Hallo' ), 1, 102 ) === 'spam', 'Aktiv: Spam geht in den Spamordner' );
ok( $GLOBALS['wpdb']->inserts[0][1]['fin'] === 'spam', 'Aktiv: Protokoll hält „Spam“ als Stand fest' );
request( array( 'abspam_j' => '' ) );
ok( submit( cd( 'Ein ganz normaler Kommentar' ), 1, 103 ) === 0, 'Aktiv: Verdächtiges wird auf „wartet auf Freigabe“ gesetzt' );
request( array( 'abspam_j' => '' ) );
ok( submit( cd( 'Ein ganz normaler Kommentar' ), 0, 104 ) === 0, 'Aktiv: bereits wartende Kommentare bleiben wartend' );
request();
ok( submit( cd( 'Danke für den Tipp mit den Bierfallen.' ), 1, 105 ) === 1, 'Aktiv: unauffälliger Kommentar wird nicht verändert' );
request( array( abspam_hp_name() => 'x' ) );
ok( submit( cd( 'Hallo' ), 'spam', 106 ) === 'spam', 'Aktiv: von Akismet als Spam Markiertes bleibt Spam' );
ok( abspam_pre_approved( 'trash', cd( 'Hallo' ) ) === 'trash', 'Aktiv: Papierkorb bleibt Papierkorb' );
request( array( abspam_hp_name() => 'x' ) ); $GLOBALS['user'] = 'mod';
ok( submit( cd( 'Antwort vom Moderator' ), 1, 107 ) === 1, 'Moderator-Antworten werden nie aussortiert' );
$GLOBALS['user'] = '';
set_mode( 'off' ); request( array( abspam_hp_name() => 'x' ) ); unset( $GLOBALS['abspam_last'] );
ok( abspam_pre_approved( 1, cd( 'Hallo' ) ) === 1 && empty( $GLOBALS['abspam_last'] ), 'Aus: nichts wird geprüft' );
ob_start(); abspam_form_fields(); $x = ob_get_clean();

/* ---------- Von Akismet lernen ---------- */
set_mode( 'observe' ); $GLOBALS['opt']['abspam_ns'] = 0; $GLOBALS['opt']['abspam_nh'] = 0;
request();
submit( cd( 'Cheap viagra online casino bonus click here' ), 'spam', 200, 'true' );
$row = $GLOBALS['wpdb']->inserts[0][1];
ok( $row['akismet'] === 1, 'Urteil „Spam“ von Akismet wird im Protokoll festgehalten' );
ok( get_comment_meta( 200, 'abspam_trained' ) === 'spam' && (int) get_option( 'abspam_ns' ) === 1, 'Filter lernt Akismets Spam-Urteil (1 Spam gelernt)' );
submit( cd( 'Danke für den schönen Beitrag zu den Schnecken im Garten' ), 1, 201, 'false' );
ok( $GLOBALS['wpdb']->inserts[0][1]['akismet'] === 0 && get_comment_meta( 201, 'abspam_trained' ) === '' && (int) get_option( 'abspam_nh' ) === 0, 'Akismets „kein Spam“ wird nicht blind gelernt (erst nach deiner Freigabe)' );
$o = abspam_defaults(); $o['mode'] = 'observe'; $o['learn_akismet'] = 0; update_option( 'abspam_options', $o );
submit( cd( 'Cheap viagra casino' ), 'spam', 202, 'true' );
ok( get_comment_meta( 202, 'abspam_trained' ) === '', 'Ohne „Von Akismet lernen“ wird nichts gelernt' );
set_mode( 'observe' );

/* ---------- Lernen aus deinen Klicks ---------- */
$c = (object) array( 'comment_ID' => 300, 'comment_author' => 'Hans', 'comment_author_email' => 'h@example.de', 'comment_author_url' => '', 'comment_content' => 'Sehr nützlich, danke für die Anleitung mit den Schneckenzäunen', 'comment_type' => 'comment' );
$GLOBALS['admin'] = true; $GLOBALS['user'] = 'mod'; $GLOBALS['opt']['abspam_ns'] = 5; $GLOBALS['opt']['abspam_nh'] = 5; unset( $_REQUEST['action'] );
abspam_transition( 'approved', 'unapproved', $c );
ok( get_comment_meta( 300, 'abspam_trained' ) === 'ham' && (int) get_option( 'abspam_nh' ) === 6, 'Freigeben lehrt „echt“' );
ok( end( $GLOBALS['wpdb']->updates )[1] === array( 'fin' => 'approved' ), 'Protokoll bekommt den neuen Stand „freigegeben“' );
abspam_transition( 'spam', 'approved', $c );
ok( get_comment_meta( 300, 'abspam_trained' ) === 'spam' && (int) get_option( 'abspam_ns' ) === 6 && (int) get_option( 'abspam_nh' ) === 5, 'Nachträglich „Spam“ klicken nimmt „echt“ zurück und lehrt „Spam“' );
abspam_transition( 'approved', 'spam', $c );
ok( get_comment_meta( 300, 'abspam_trained' ) === 'ham' && (int) get_option( 'abspam_ns' ) === 5 && (int) get_option( 'abspam_nh' ) === 6, '„Kein Spam“ klicken dreht es wieder um' );
abspam_transition( 'approved', 'unapproved', $c );
ok( (int) get_option( 'abspam_nh' ) === 6, 'Doppeltes Freigeben zählt nicht doppelt' );
abspam_transition( 'trash', 'unapproved', $c );
ok( get_comment_meta( 300, 'abspam_trained' ) === 'ham', 'Papierkorb ist kein Lernsignal' );
$c2 = clone $c; $c2->comment_ID = 301; $_REQUEST['action'] = 'akismet_recheck_queue';
abspam_transition( 'spam', 'unapproved', $c2 );
ok( get_comment_meta( 301, 'abspam_trained' ) === '', 'Akismets „Warteschlange neu prüfen“ lehrt nichts' );
unset( $_REQUEST['action'] ); $GLOBALS['admin'] = false;
abspam_transition( 'spam', 'unapproved', $c2 );
ok( get_comment_meta( 301, 'abspam_trained' ) === '', 'Statuswechsel außerhalb des Backends (z. B. durch Cron) lehrt nichts' );
$GLOBALS['admin'] = true; $GLOBALS['user'] = '';
abspam_transition( 'spam', 'unapproved', $c2 );
ok( get_comment_meta( 301, 'abspam_trained' ) === '', 'Ohne Moderationsrecht lehrt nichts' );
$c3 = clone $c; $c3->comment_ID = 302; $c3->comment_type = 'pingback'; $GLOBALS['user'] = 'mod';
abspam_transition( 'spam', 'unapproved', $c3 );
ok( get_comment_meta( 302, 'abspam_trained' ) === '', 'Pingbacks werden nicht gelernt' );

/* ---------- Besucher-Adresse ---------- */
ok( abspam_client_ip( array( 'comment_author_IP' => '203.0.113.7' ) ) === '203.0.113.7', 'IPv4 wird unverändert für den Hash genommen' );
$a = abspam_client_ip( array( 'comment_author_IP' => '2001:db8:1:2:aaaa:bbbb:cccc:dddd' ) ); $b = abspam_client_ip( array( 'comment_author_IP' => '2001:db8:1:2:1111:2222:3333:4444' ) );
ok( $a === $b, 'IPv6: gleiches /64-Netz ergibt dieselbe Kennung' );
$o = abspam_defaults(); $o['ip_header'] = 'HTTP_CF_CONNECTING_IP'; update_option( 'abspam_options', $o ); $_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.9';
ok( abspam_client_ip( array( 'comment_author_IP' => '10.0.0.1' ) ) === '198.51.100.9', 'Cloudflare-Kopfzeile wird nur auf Wunsch benutzt' );
$_SERVER['HTTP_CF_CONNECTING_IP'] = 'kein-ip'; ok( abspam_client_ip( array( 'comment_author_IP' => '10.0.0.1' ) ) === '10.0.0.1', 'Ungültige Kopfzeile wird ignoriert' );
set_mode( 'observe' );
ok( abspam_hash( 'a' ) === abspam_hash( 'a' ) && abspam_hash( 'a' ) !== abspam_hash( 'b' ) && abspam_hash( '' ) === '', 'Hash ist stabil, unterscheidet und lässt Leeres leer' );

/* ---------- Tägliche Pflege ---------- */
$GLOBALS['wpdb']->q = array(); $GLOBALS['wpdb']->canned = array( '/comment_approved = \'spam\'/' => array( 11, 12 ) ); $GLOBALS['deleted'] = array();
$o = abspam_defaults(); $o['delete_days'] = 15; update_option( 'abspam_options', $o );
abspam_daily();
ok( $GLOBALS['deleted'] === array( 11, 12 ), 'Alter Spam wird gelöscht' );
ok( count( array_filter( $GLOBALS['wpdb']->q, function ( $s ) { return strpos( $s, 'abspam_log' ) !== false && strpos( $s, 'DELETE' ) !== false; } ) ) === 1, 'Altes Protokoll wird gelöscht' );
$o['delete_days'] = 0; update_option( 'abspam_options', $o ); $GLOBALS['deleted'] = array(); abspam_daily();
ok( $GLOBALS['deleted'] === array(), 'Mit 0 Tagen wird nie gelöscht' );

/* ---------- Öffentliche Prüfung (z. B. für Kontaktformulare) ---------- */
set_mode( 'observe' ); $GLOBALS['user'] = ''; $GLOBALS['canned'] = array();
$r = abspam_check( array( 'author' => 'Best SEO Services', 'email' => 'x@mailinator.com', 'content' => 'Buy cheap viagra http://a.xyz/1 http://b.xyz/2 http://c.xyz/3' ) );
ok( $r['decision'] === 'spam' && isset( $r['reasons'] ), 'abspam_check() liefert Urteil und Gründe für andere Formulare' );

/* ---------- Backend-Seite ---------- */
function page_html() { ob_start(); abspam_page(); return ob_get_clean(); }
set_mode( 'observe' ); $GLOBALS['user'] = 'admin'; $GLOBALS['admin'] = true; $_GET = array();
$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.9';
ok( strpos( page_html(), 'hinter Cloudflare' ) !== false, 'Backend warnt, wenn die Seite hinter Cloudflare läuft und die Besucher-Adresse nicht gesetzt ist' );
$o = abspam_defaults(); $o['ip_header'] = 'HTTP_CF_CONNECTING_IP'; update_option( 'abspam_options', $o );
ok( strpos( page_html(), 'hinter Cloudflare' ) === false, 'Warnung verschwindet, sobald „Cloudflare“ gewählt ist' );
unset( $_SERVER['HTTP_CF_CONNECTING_IP'] ); set_mode( 'observe' );
ok( strpos( $html, 'data-cfasync="false"' ) !== false, 'Formular-Skript ist vor Cloudflare Rocket Loader geschützt' );
$GLOBALS['user'] = 'admin'; $GLOBALS['admin'] = true; $GLOBALS['canned'] = array(); $GLOBALS['wpdb']->canned = array();
function page( $fn ) { ob_start(); $fn(); return ob_get_clean(); }
foreach ( array( 'uebersicht', 'vergleich', 'protokoll', 'training', 'einstellungen', 'datenschutz' ) as $t ) {
	$h = page( 'abspam_tab_' . $t );
	ok( strlen( $h ) > 100, "Reiter „{$t}“ wird ohne Fehler gezeichnet" );
}
ok( strpos( page( 'abspam_tab_datenschutz' ), 'Art. 6 Abs. 1 lit. f DSGVO' ) !== false && strpos( page( 'abspam_tab_datenschutz' ), 'keine Daten an externe Dienste' ) !== false, 'Datenschutz-Baustein ist da' );
$GLOBALS['wpdb']->canned = array(
	'/GROUP BY decision, akismet/' => array( array( 'decision' => 'spam', 'akismet' => '1', 'c' => '8' ), array( 'decision' => 'hold', 'akismet' => '1', 'c' => '1' ), array( 'decision' => 'ham', 'akismet' => '1', 'c' => '1' ), array( 'decision' => 'ham', 'akismet' => '0', 'c' => '30' ) ),
	'/SELECT COUNT\(\*\).*decision = \'spam\' AND fin = \'approved\'/s' => 2,
);
$h = page( 'abspam_tab_vergleich' );
ok( strpos( $h, '<strong>90 %</strong>' ) !== false && strpos( $h, '80 % direkt' ) !== false, 'Vergleich: 9 von 10 Akismet-Spam erkannt, davon 8 direkt' );
ok( preg_match( '~Falschalarme|echte, von dir freigegebene[^<]*<strong>2</strong>~u', $h ) === 1, 'Vergleich: Zahl der Falschalarme wird gezeigt' );
$GLOBALS['wpdb']->canned = array();
ok( strpos( page( 'abspam_tab_vergleich' ), 'Noch keine Vergleichsdaten' ) !== false, 'Vergleich ohne Daten zeigt Hinweis statt Fehler' );

// Einstellungen speichern (Eingaben werden bereinigt)
$_POST = array( 'mode' => 'hacker', 't_hold' => '40', 't_spam' => '20', 'min_seconds' => '999', 'rate_10' => '0', 'rate_60' => '15', 'bayes' => '1', 'scripts_ok' => 'Cyrillic, <b>x', 'ip_header' => 'HTTP_EVIL', 'delete_days' => '-3', 'log_days' => '1', 'words_extra' => "<i>casino</i>\nfoo", 'purge' => '1' );
$h = $GLOBALS['hooks']['admin_post_abspam_save'][0][0];
try { $h(); ok( false, 'Speichern leitet weiter' ); } catch ( Redirect $e ) { ok( strpos( $e->getMessage(), 'tab=einstellungen' ) !== false && strpos( $e->getMessage(), 'msg=saved' ) !== false, 'Speichern leitet auf die Einstellungen zurück' ); }
$o = abspam_options();
ok( $o['mode'] === 'observe' && $o['t_hold'] === 40 && $o['t_spam'] === 50 && $o['min_seconds'] === 30 && $o['rate_10'] === 1 && $o['ip_header'] === '' && $o['delete_days'] === 0 && $o['log_days'] === 7, 'Eingaben werden begrenzt (Modus, Schwellen, Zahlen, Kopfzeile)' );
ok( $o['scripts_ok'] === 'cyrillic,b' || $o['scripts_ok'] === 'cyrillic,bx' || preg_match( '/^[a-z,]*$/', $o['scripts_ok'] ) === 1, 'Erlaubte Schriften werden auf Buchstaben und Komma beschränkt' );
ok( $o['words_extra'] === "casino\nfoo" && $o['purge'] === 1 && $o['learn_akismet'] === 0, 'Textfelder ohne Tags; nicht angehakte Schalter werden 0' );
// ohne Recht: abgewiesen
$GLOBALS['user'] = 'nobody';
try { $h(); ok( false, 'Ohne Recht wird abgewiesen' ); } catch ( Exception $e ) { ok( strpos( $e->getMessage(), 'wp_die' ) === 0, 'Ohne Recht (manage_options) wird abgewiesen' ); }
$GLOBALS['user'] = 'admin';

// Training aus vorhandenen Kommentaren: erste Runde liefert 2 Kommentare, zweite keine mehr
$GLOBALS['comments'][5] = (object) array( 'comment_ID' => 5, 'comment_author' => 'A', 'comment_author_email' => 'a@example.de', 'comment_author_url' => '', 'comment_content' => 'Cheap viagra casino bonus', 'comment_approved' => 'spam' );
$GLOBALS['comments'][6] = (object) array( 'comment_ID' => 6, 'comment_author' => 'B', 'comment_author_email' => 'b@example.de', 'comment_author_url' => '', 'comment_content' => 'Danke für den Tipp mit den Schnecken', 'comment_approved' => '1' );
$calls = 0; $GLOBALS['opt']['abspam_ns'] = 0; $GLOBALS['opt']['abspam_nh'] = 0; $GLOBALS['cmeta'] = array();
$GLOBALS['wpdb']->canned = array( '/c\.comment_ID FROM/' => function () use ( &$calls ) { return ++$calls === 1 ? array( 5, 6 ) : array(); } );
$h = $GLOBALS['hooks']['admin_post_abspam_train'][0][0];
try { $h(); ok( false, 'Training leitet weiter' ); } catch ( Redirect $e ) { ok( strpos( $e->getMessage(), 'msg=trained' ) !== false && strpos( $e->getMessage(), 'n=2' ) !== false, 'Training meldet 2 gelernte Kommentare' ); }
ok( get_comment_meta( 5, 'abspam_trained' ) === 'spam' && get_comment_meta( 6, 'abspam_trained' ) === 'ham' && (int) get_option( 'abspam_ns' ) === 1 && (int) get_option( 'abspam_nh' ) === 1, 'Spamordner zählt als „Spam“, Freigegebenes als „echt“' );

// Zurücksetzen
$GLOBALS['wpdb']->q = array(); $h = $GLOBALS['hooks']['admin_post_abspam_reset'][0][0];
try { $h(); } catch ( Redirect $e ) {}
ok( (int) get_option( 'abspam_ns' ) === 0 && (int) get_option( 'abspam_nh' ) === 0 && count( array_filter( $GLOBALS['wpdb']->q, function ( $q ) { return strpos( $q, 'TRUNCATE' ) !== false; } ) ) === 1, 'Zurücksetzen leert Merkmale und Zähler' );


/* ---------- 0.2.1: Website-Angabe, MX, Listen, Aussortiert, Widget ---------- */
$GLOBALS['user'] = ''; $GLOBALS['wpdb']->updates = array();
$uo = abspam_defaults(); $uo['url_mode'] = 'werbung'; update_option( 'abspam_options', $uo );
abspam_url_clean( 300, 1, cd( 'Schöner Beitrag', array( 'comment_author' => 'www.billig-shop.de', 'comment_author_url' => 'http://billig-shop.de' ) ) );
$u = $GLOBALS['wpdb']->updates;
ok( count( $u ) === 1 && $u[0][1] === array( 'comment_author_url' => '', 'comment_author' => 'Gast' ) && $u[0][2] === array( 'comment_ID' => 300 ), 'Website-Angabe „werbung“: Name = Webadresse -> Website entfernt, Name wird „Gast“' );
$GLOBALS['wpdb']->updates = array();
abspam_url_clean( 301, 1, cd( 'Schöner Beitrag', array( 'comment_author' => 'Billig Shop', 'comment_author_url' => 'https://www.billig-shop.de/x' ) ) );
$u = $GLOBALS['wpdb']->updates;
ok( count( $u ) === 1 && $u[0][1] === array( 'comment_author_url' => '', 'comment_author' => 'Gast' ) || ( count( $u ) === 1 && $u[0][1] === array( 'comment_author_url' => '' ) ), 'Website-Angabe „werbung“: Name wirbt für die Seite -> Website entfernt' );
$GLOBALS['wpdb']->updates = array();
abspam_url_clean( 302, 1, cd( 'Schöner Beitrag', array( 'comment_author' => 'Marion', 'comment_author_url' => 'https://www.garten-blog.de' ) ) );
ok( ! $GLOBALS['wpdb']->updates, 'Website-Angabe „werbung“: normaler Name mit eigener Seite bleibt unverändert' );
$uo['url_mode'] = 'alle'; update_option( 'abspam_options', $uo );
abspam_url_clean( 303, 1, cd( 'Schöner Beitrag', array( 'comment_author' => 'Marion', 'comment_author_url' => 'https://www.garten-blog.de' ) ) );
ok( count( $GLOBALS['wpdb']->updates ) === 1 && $GLOBALS['wpdb']->updates[0][1] === array( 'comment_author_url' => '' ), 'Website-Angabe „alle“: Website wird nie gespeichert, Name bleibt' );
$GLOBALS['wpdb']->updates = array(); $GLOBALS['user'] = 'mod';
abspam_url_clean( 304, 1, cd( 'Antwort', array( 'comment_author' => 'Redaktion', 'comment_author_url' => 'https://www.garten-blog.de' ) ) );
ok( ! $GLOBALS['wpdb']->updates, 'Moderatoren sind von der Website-Regel ausgenommen' );
$GLOBALS['user'] = '';
$fields = null; foreach ( $GLOBALS['hooks']['comment_form_default_fields'] as $hk ) { $fields = call_user_func( $hk[0], array( 'author' => 'a', 'email' => 'e', 'url' => 'u' ) ); }
ok( $fields === array( 'author' => 'a', 'email' => 'e' ), 'Website-Angabe „alle“: Feld „Website“ verschwindet aus dem Formular' );
$uo['url_mode'] = 'keep'; update_option( 'abspam_options', $uo );
foreach ( $GLOBALS['hooks']['comment_form_default_fields'] as $hk ) { $fields = call_user_func( $hk[0], array( 'author' => 'a', 'url' => 'u' ) ); }
$GLOBALS['wpdb']->updates = array(); abspam_url_clean( 305, 1, cd( 'x', array( 'comment_author' => 'www.x.de', 'comment_author_url' => 'http://x.de' ) ) );
ok( isset( $fields['url'] ) && ! $GLOBALS['wpdb']->updates, 'Website-Angabe „unverändert“ (Standard): nichts wird verändert' );

// MX-Prüfung (Ergebnis aus dem Zwischenspeicher, damit der Test ohne Netz läuft)
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
set_transient( 'abspam_mx_' . md5( 'keinmail.invalid' ), 'n' ); set_transient( 'abspam_mx_' . md5( 'gmail.com' ), 'y' );
ok( abspam_mx_ok( 'keinmail.invalid' ) === false && abspam_mx_ok( 'GMail.com.' ) === true && abspam_mx_ok( 'kaputt' ) === null, 'MX-Prüfung: gemerktes Ergebnis wird benutzt, ungültige Domain = nicht feststellbar' );
$mo = abspam_defaults(); $mo['mx_check'] = 1; update_option( 'abspam_options', $mo );
$in = abspam_in_from_cd( cd( 'x', array( 'comment_author_email' => 'a@keinmail.invalid' ) ) );
ok( array_key_exists( 'mx', $in ) && $in['mx'] === false, 'MX-Prüfung an: Domain ohne Mailserver wird gemeldet' );
$in = abspam_in_from_cd( cd( 'x', array( 'comment_author_email' => 'a@gmail.com' ) ) );
ok( ! array_key_exists( 'mx', $in ), 'MX-Prüfung an: Domain mit Mailserver gibt keine Punkte' );
$mo['mx_check'] = 0; update_option( 'abspam_options', $mo );
$in = abspam_in_from_cd( cd( 'x', array( 'comment_author_email' => 'a@keinmail.invalid' ) ) );
ok( ! array_key_exists( 'mx', $in ), 'MX-Prüfung aus (Standard): keine Abfrage, keine Punkte' );
ok( $in['ip'] === '203.0.113.7', 'Besucher-IP (Klartext) steht nur im Speicher für den Listenabgleich' );


// Listen speichern
$GLOBALS['user'] = 'admin';
$_POST = array( 'block_list' => "203.0.113.0/24 # Netz\n<b>spam@example.com</b>\n\n", 'allow_list' => "freund@example.de\n" );
$h = $GLOBALS['hooks']['admin_post_abspam_save_lists'][0][0];
try { $h(); ok( false, 'Listen speichern leitet weiter' ); } catch ( Redirect $e ) { ok( strpos( $e->getMessage(), 'tab=listen' ) !== false && strpos( $e->getMessage(), 'msg=saved' ) !== false, 'Listen speichern leitet auf den Reiter zurück' ); }
$o = abspam_options();
ok( $o['block_list'] === "203.0.113.0/24 # Netz\nspam@example.com" && $o['allow_list'] === 'freund@example.de', 'Listen: Tags und Leerzeilen entfernt, Notizen bleiben' );
$_POST = array( 'mode' => 'observe', 't_hold' => '30', 't_spam' => '60' ); $h = $GLOBALS['hooks']['admin_post_abspam_save'][0][0];
try { $h(); } catch ( Redirect $e ) {}
ok( abspam_options()['block_list'] === "203.0.113.0/24 # Netz\nspam@example.com", 'Einstellungen speichern lässt die Listen unberührt' );
$GLOBALS['user'] = 'nobody';
$_POST = array( 'block_list' => 'x.de' );
try { $GLOBALS['hooks']['admin_post_abspam_save_lists'][0][0](); ok( false, 'Listen ohne Recht' ); } catch ( Exception $e ) { ok( strpos( $e->getMessage(), 'wp_die' ) === 0 && strpos( abspam_options()['block_list'], 'x.de' ) === false, 'Listen: ohne Recht abgewiesen' ); }
$GLOBALS['user'] = 'admin';
$h = page( 'abspam_tab_listen' );
ok( strpos( $h, '203.0.113.0/24' ) !== false && strpos( $h, 'Erlaubnisliste' ) !== false && strpos( $h, 'freund@example.de' ) !== false, 'Reiter „Listen“ zeigt beide Listen' );

// Aussortiert
$GLOBALS['comments'][400] = (object) array( 'comment_ID' => 400, 'comment_author' => 'Bot', 'comment_author_email' => 'bot@example.org', 'comment_author_url' => '', 'comment_content' => 'Cheap pills <b>here</b>', 'comment_approved' => 'spam' );
$GLOBALS['comments'][401] = (object) array( 'comment_ID' => 401, 'comment_author' => 'Anna', 'comment_author_email' => 'anna@example.de', 'comment_author_url' => '', 'comment_content' => 'Danke für den Tipp', 'comment_approved' => '1' );
$GLOBALS['wpdb']->canned = array( '/SELECT COUNT\(\*\) FROM wp_abspam_log/' => 2, '/SELECT \* FROM wp_abspam_log/' => array(
	array( 'id' => 1, 'ts' => time(), 'comment_id' => '400', 'score' => '95', 'reasons' => '+100 Verstecktes Feld', 'akismet' => '1', 'fin' => 'spam', 'decision' => 'spam' ),
	array( 'id' => 2, 'ts' => time(), 'comment_id' => '401', 'score' => '62', 'reasons' => '+40 Zu viele Links', 'akismet' => '0', 'fin' => 'approved', 'decision' => 'spam' ),
	array( 'id' => 3, 'ts' => time(), 'comment_id' => '999', 'score' => '70', 'reasons' => 'x', 'akismet' => null, 'fin' => 'spam', 'decision' => 'spam' ) ) );
$h = page( 'abspam_tab_aussortiert' );
ok( strpos( $h, 'Cheap pills here' ) !== false && strpos( $h, 'Danke für den Tipp' ) !== false && strpos( $h, '(gelöscht)' ) !== false, 'Aussortiert: Texte, Autoren und gelöschte Kommentare werden gezeigt' );
ok( strpos( $h, 'action=abspam_mark&amp;to=approve&amp;c=400' ) !== false && strpos( $h, 'to=spam&amp;c=401' ) !== false && strpos( $h, 'to=spam&amp;c=400' ) === false && strpos( $h, 'to=approve&amp;c=401' ) === false, 'Aussortiert: Knöpfe passen zum aktuellen Stand (Spam -> freigeben, freigegeben -> Spam)' );
ok( strpos( $h, '<b>here</b>' ) === false, 'Aussortiert: Kommentartext wird nicht als HTML ausgegeben' );
$GLOBALS['wpdb']->canned = array();
ok( strpos( page( 'abspam_tab_aussortiert' ), 'Nichts in dieser Ansicht' ) !== false, 'Aussortiert ohne Daten zeigt Hinweis' );
// Freigeben aus der Ansicht
$GLOBALS['setstatus'] = array(); $_GET = array( 'c' => '400', 'to' => 'approve', 'back' => 'https://schneckenhilfe.de/wp-admin/admin.php?page=abspam' );
$GLOBALS['user'] = 'mod'; $h = $GLOBALS['hooks']['admin_post_abspam_mark'][0][0];
try { $h(); ok( false, 'Markieren leitet weiter' ); } catch ( Redirect $e ) { ok( $GLOBALS['setstatus'] === array( array( 400, 'approve' ) ) && strpos( $e->getMessage(), 'page=abspam' ) !== false, 'Markieren: Kommentar wird freigegeben und zurückgeleitet' ); }
$GLOBALS['user'] = 'nobody'; $GLOBALS['setstatus'] = array();
try { $h(); ok( false, 'Markieren ohne Recht' ); } catch ( Exception $e ) { ok( strpos( $e->getMessage(), 'wp_die' ) === 0 && ! $GLOBALS['setstatus'], 'Markieren ohne Recht wird abgewiesen' ); }
$GLOBALS['user'] = 'admin'; $_GET = array();

// Dashboard-Widget
$GLOBALS['wpdb']->canned = array( '/GROUP BY decision/' => array( 'ham' => (object) array( 'c' => '20' ), 'spam' => (object) array( 'c' => '5' ), 'hold' => (object) array( 'c' => '1' ) ), '/decision = \'spam\' AND fin = \'approved\'/' => 1 );
set_mode( 'observe' ); $GLOBALS['user'] = 'mod'; $GLOBALS['hooks']['wp_dashboard_setup'][0][0](); ok( isset( $GLOBALS['widget'] ) && $GLOBALS['widget'][0] === 'abspam_widget', 'Dashboard-Widget wird für Moderatoren angemeldet' );
$GLOBALS['user'] = 'admin'; ob_start(); abspam_widget(); $h = ob_get_clean();
ok( strpos( $h, '<strong>26</strong> geprüft' ) !== false && strpos( $h, '<strong>5</strong> Spam' ) !== false && strpos( $h, 'hätte(n) als Spam gegolten' ) !== false, 'Dashboard-Widget zeigt Zahlen und Warnung vor Falschalarm' );
$GLOBALS['wpdb']->canned = array();

echo $fail ? "$fail FEHLER\n" : "Alles bestanden\n";
exit( $fail ? 1 : 0 );
