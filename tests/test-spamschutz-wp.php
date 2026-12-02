<?php
// Offline-Test der WordPress-Anbindung von 1AB Spamschutz mit Attrappen für WordPress und die Datenbank: php tests/test-spamschutz-wp.php
// Geprüft wird der Ablauf (Hooks, Modi, Protokoll, Lernen aus Klicks und von Akismet). Echte SQL-Abfragen werden hier NICHT ausgeführt.
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'ABSPAM_VER', '0.1.2' ); define( 'ABSPAM_FILE', dirname( __DIR__ ) . '/spamschutz/1ab-spamschutz.php' );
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
function sanitize_textarea_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function wp_safe_redirect( $u ) { throw new Redirect( $u ); } function wp_die( $m = '' ) { throw new Exception( 'wp_die: ' . $m ); }
function get_transient( $k ) { return isset( $GLOBALS['tr'][ $k ] ) ? $GLOBALS['tr'][ $k ] : false; } function set_transient( $k, $v, $t = 0 ) { $GLOBALS['tr'][ $k ] = $v; return true; } function delete_transient( $k ) { unset( $GLOBALS['tr'][ $k ] ); return true; }
require dirname( __DIR__ ) . '/spamschutz/inc/admin.php';

$fail = 0;
function ok( $c, $m ) { global $fail; echo ( $c ? 'OK   ' : 'FEHLER ' ) . $m . "\n"; if ( ! $c ) { $fail++; } }
function set_mode( $m ) { $o = abspam_defaults(); $o['mode'] = $m; update_option( 'abspam_options', $o ); }
function token( $e = 42000, $k = 35, $p = 40 ) { return '1.' . $e . '.' . $k . '.' . $p . '.' . ABSPAM_Signals::token_checksum( $e, $k, $p, abspam_salt() ); }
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

echo $fail ? "$fail FEHLER\n" : "Alles bestanden\n";
exit( $fail ? 1 : 0 );
