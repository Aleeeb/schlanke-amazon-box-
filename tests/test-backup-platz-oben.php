<?php
// Offline-Test Backup-Modul (ohne WordPress, mit Stubs; ohne Datenbankteil)
error_reporting( E_ALL );
define( 'ABSPATH', '/x/' ); define( 'ARRAY_A', 2 );
$T = $argv[1];
define( 'WP_CONTENT_DIR', "$T/site/wp-content" );
define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
define( 'ARRAY_N', 1 );
class WP_Error { public $c, $m; function __construct( $c, $m ) { $this->c = $c; $this->m = $m; } function get_error_message() { return $this->m; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
$GLOBALS['opts'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0777, true ); }
function wp_generate_password( $n = 12, $s = true ) { return substr( str_shuffle( 'abcdefghijklmnopqrstuvwxyz0123456789' ), 0, $n ); }
function wp_json_encode( $a ) { return json_encode( $a ); }
function sanitize_text_field( $s ) { return $s; }
function get_theme_root() { return WP_CONTENT_DIR . '/themes'; }
function wp_get_upload_dir() { return array( 'basedir' => WP_CONTENT_DIR . '/uploads' ); }
$GLOBALS['hooks']=array(); $GLOBALS['sched']=array(); $GLOBALS['menus']=array();
function add_action( $h, $cb ) { $GLOBALS['hooks'][ $h ][] = $cb; }
function add_menu_page( ...$a ) { $GLOBALS['menus'][] = $a; }
function add_submenu_page( ...$a ) { $GLOBALS['menus'][] = $a; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $k ) ); }
function wp_next_scheduled( $h ) { return isset( $GLOBALS['sched'][ $h ] ); }
function wp_schedule_event( $t, $r, $h ) { $GLOBALS['sched'][ $h ] = 1; }
function wp_clear_scheduled_hook( $h ) { unset( $GLOBALS['sched'][ $h ] ); }
function wp_schedule_single_event( $t, $h, $args = array() ) { $GLOBALS['single'][] = array( $h, $args ); }
function home_url() { return 'https://aide.test'; }
function site_url() { return 'https://aide.test'; }
function untrailingslashit( $s ) { return rtrim( $s, '/\\' ); }
function get_bloginfo() { return '6.8'; }
function is_serialized( $d ) { return false; }
class FakeDB { public $base_prefix = 'wp_'; public $dbh = null; function get_col() { return array(); } function prepare( $q ) { return $q; } function esc_like( $s ) { return $s; } function query() { return 0; } }
$wpdb = new FakeDB;
define( 'ABBK_BLOAT_MIN', 1000 );
require __DIR__ . '/../speed/modules/backup.php';
update_option( 'abbk_zeus', 0 ); update_option( 'abbk_week', 1 );

function ok( $c, $m ) { echo ( $c ? "OK   " : "FAIL " ) . $m . "\n"; if ( ! $c ) { $GLOBALS['fail'] = 1; } }

function w( $rel, $c ) { $f = WP_CONTENT_DIR . '/' . $rel; wp_mkdir_p( dirname( $f ) ); file_put_contents( $f, $c ); }
function bk( $label, $age_days ) { $id = abbk_backup_start( array( 'uploads' ), $label, false ); if ( is_wp_error( $id ) ) { return $id; } for ( $i = 0; $i < 30; $i++ ) { $r = abbk_backup_step( $id ); if ( is_wp_error( $r ) ) { return $r; } if ( $r['done'] ) { break; } }
 $m = abbk_jload( abbk_set_dir( $id ) . '/manifest.json' ); $m['created'] -= (int) ( $age_days * 86400 ); abbk_jsave( abbk_set_dir( $id ) . '/manifest.json', $m ); return $id; }
for ( $i = 1; $i <= 5; $i++ ) { w( "uploads/f$i.bin", str_repeat( 'x', 200000 ) ); }
// 0) Vorabprüfung für die Warnung vor dem Anlegen
update_option( 'abbk_quota_gb', 0.001 ); $pc = abbk_precheck( false ); ok( $pc['level'] === 'block', 'Vorabprüfung: block bei zu wenig Platz' );
update_option( 'abbk_quota_gb', 0.0012 ); $pc = abbk_precheck( false ); ok( in_array( $pc['level'], array( 'warn', 'block' ), true ), 'Vorabprüfung: warn/block bei knappem Platz (' . $pc['level'] . ')' );
update_option( 'abbk_quota_gb', 50 ); $pc = abbk_precheck( false ); ok( $pc['level'] === 'ok' && $pc['need'] > 0, 'Vorabprüfung: ok bei viel Platz, nötig ' . round( $pc['need'] / 1048576 ) . ' MB' );
update_option( 'abbk_quota_gb', 0 );
// 1) Platzprüfung mit Tarif-Limit
update_option( 'abbk_quota_gb', 0.001 ); // ca. 1 MB Limit, Seite hat 1 MB
$e = abbk_backup_start( array( 'uploads' ), 'x' );
ok( is_wp_error( $e ) && strpos( $e->get_error_message(), 'Nicht genug freier Speicher' ) === 0, 'Zu wenig Platz: Start verweigert mit verständlichem Text' );
echo '     ' . ( is_wp_error( $e ) ? substr( $e->get_error_message(), 0, 110 ) : '' ) . "...\n";
$d = abbk_disk_status(); ok( $d['light'] === 'rot' && $d['src'] === 'quota', 'Ampel rot bei knappem Limit' );
update_option( 'abbk_quota_gb', 5 );
$d = abbk_disk_status(); ok( $d['light'] === 'gruen', 'Ampel grün bei viel Platz (5 GB Limit)' );
update_option( 'abbk_quota_gb', 0 );
$d = abbk_disk_status(); ok( in_array( $d['light'], array( 'gruen', 'gelb', 'rot', 'grau' ), true ) && $d['src'] === 'disk', 'Ohne Limit: Datenträger-Werte (' . $d['light'] . ', frei ' . round( $d['free'] / 1048576 ) . ' MB)' );
// 2) Höchstzahl
update_option( 'abbk_max', 2 ); update_option( 'abbk_need_pc', 1 );
$ids = array(); foreach ( array( 4, 3, 2, 1, 0 ) as $a ) { $ids[] = bk( "alt$a", $a ); }
$live = array_keys( abbk_live_manifests() );
ok( count( $live ) === 5, 'Ohne Kopie auf dem Computer wird nichts gelöscht (5 vorhanden, Höchstzahl 2)' );
update_option( 'abbk_pc_ids', array( $ids[0], $ids[1], $ids[4] ) ); // älteste zwei + neueste auf Zeus
$g = abbk_enforce_cap(); abbk_gc(); $live = array_keys( abbk_live_manifests() );
ok( ! in_array( $ids[0], $live, true ) && ! in_array( $ids[1], $live, true ), 'Geprüft kopierte alte Sicherungen entfernt' );
ok( in_array( $ids[2], $live, true ) && in_array( $ids[3], $live, true ) && in_array( $ids[4], $live, true ), 'Nicht kopierte und neueste bleiben (3 > Höchstzahl 2, weil Kopie fehlt)' );
update_option( 'abbk_need_pc', 0 ); abbk_enforce_cap(); abbk_gc(); $live = array_keys( abbk_live_manifests() );
ok( count( $live ) === 2 && in_array( $ids[4], $live, true ), 'Ohne Kopie-Pflicht: auf Höchstzahl 2 gekürzt, neueste bleibt' );
update_option( 'abbk_max', 1 ); update_option( 'abbk_pc_ids', array() ); $before = count( abbk_live_manifests() ); abbk_enforce_cap(); $live = array_keys( abbk_live_manifests() );
ok( count( $live ) === 1 && $live[0] === $ids[4], 'Höchstzahl 1: nur die neueste bleibt' );
// 3) Wiederherstellbarkeit der neuesten nach allem
$rid = abbk_restore_start( $ids[4], array( 'uploads' ), '', '' ); $res = null; for ( $i = 0; $i < 30; $i++ ) { $res = abbk_restore_step( $rid ); if ( is_wp_error( $res ) || $res['done'] ) { break; } }
ok( ! is_wp_error( $res ) && $res['done'], 'Neueste Sicherung nach dem Kürzen noch vollständig wiederherstellbar' );
// 4) Auto-Prune im Abschluss nutzt Höchstzahl
update_option( 'abbk_max', 2 ); update_option( 'abbk_need_pc', 0 ); $x1 = bk( 'a', 0 ); $x2 = bk( 'b', 0 ); $x3 = bk( 'c', 0 );
ok( count( abbk_live_manifests() ) === 2, 'Nach jeder Sicherung wird auf die Höchstzahl gekürzt (' . count( abbk_live_manifests() ) . ')' );
// 5) Seitengröße + Serverplatz oben (0.9.2)
update_option( 'abbk_quota_gb', 2 ); abbk_site_size( true );
$d = abbk_disk_status();
ok( $d['site'] !== null && array_key_exists( 'sitedb', $d ) && $d['sitet'] > 0, 'Status liefert Dateigröße, Datenbankgröße und Messzeit' );
ok( $d['src'] === 'quota' && $d['total'] === 2 * 1073741824, 'Mit Eintrag: Gesamt = eingetragener Serverplatz' );
ok( $d['free'] === $d['total'] - $d['site'] - (int) $d['sitedb'] - $d['module'], 'frei = Gesamt - Dateien - Datenbank - Sicherungen' );
update_option( 'abbk_quota_gb', 0 ); $d2 = abbk_disk_status();
ok( $d2['src'] !== 'quota', 'Ohne Eintrag keine erfundene Quote' );
// 6) Server-Stand (0.9.3)
update_option( 'abbk_quota_gb', 0 );
ok( abbk_sstand_check() !== '', 'Server-Stand gesperrt ohne eingetragenen Serverplatz' );
update_option( 'abbk_quota_gb', max( 1, abbk_est_full() ) / 2 / 1073741824 );
ok( abbk_sstand_check() !== '', 'Server-Stand gesperrt bei zu wenig Platz' );
update_option( 'abbk_quota_gb', 50 );
ok( abbk_sstand_check() === '', 'Server-Stand erlaubt bei viel Platz' );
update_option( 'abbk_sstand', 1 ); update_option( 'abbk_max', 5 ); update_option( 'abbk_week', 1 ); update_option( 'abbk_zeus', 1 ); update_option( 'abbk_need_pc', 1 );
ok( ! abbk_zeus(), 'Server-Stand schaltet Zeus-Löschen ab' );
foreach ( array_keys( abbk_live_manifests() ) as $old ) { $m = abbk_jload( abbk_set_dir( $old ) . '/manifest.json' ); $m['pruned'] = true; abbk_jsave( abbk_set_dir( $old ) . '/manifest.json', $m ); }
$y1 = bk( 'ss1', 0 ); $y2 = bk( 'ss2', 0 ); $y3 = bk( 'ss3', 0 );
abbk_prune( true );
ok( count( abbk_live_manifests() ) === 1, 'Server-Stand: nur eine Sicherung bleibt (' . count( abbk_live_manifests() ) . ')' );
$rid = abbk_restore_start( $y3, array( 'uploads' ), '', '' ); $res = null; for ( $i = 0; $i < 30; $i++ ) { $res = abbk_restore_step( $rid ); if ( is_wp_error( $res ) || $res['done'] ) { break; } }
ok( ! is_wp_error( $res ) && $res['done'], 'Server-Stand: neueste Sicherung ist vollständig (Basisteile erhalten)' );
update_option( 'abbk_sstand', 0 );
// Anzeige der ausgeblendeten Daten: Grundpakete eines aufgeräumten Stands
update_option( 'abbk_zeus', 0 );
for ( $i = 1; $i <= 5; $i++ ) { w( "uploads/g$i.bin", str_repeat( 'z', 200000 ) ); }
foreach ( abbk_live_manifests() as $old => $m ) { $m['pruned'] = true; abbk_jsave( abbk_set_dir( $old ) . '/manifest.json', $m ); } // eindeutige Basis
bk( 'basis', 0 ); sleep( 1 );
w( 'uploads/neu.bin', str_repeat( 'y', 1000 ) );
$y4 = bk( 'inc', 0 );
foreach ( abbk_live_manifests() as $old => $m ) { if ( $old !== $y4 ) { $m['pruned'] = true; abbk_jsave( abbk_set_dir( $old ) . '/manifest.json', $m ); } }
$h = abbk_hidden(); $l = abbk_list_sets();
ok( count( $l ) === 1 && $l[0]['borrowed'] > 0 && $h['base'] === $l[0]['borrowed'] && $h['total'] === abbk_dir_size( abbk_root() ) && $h['rest'] >= 0, 'Ausgeblendete Grundpakete werden angezeigt (' . $h['base'] . ' Byte)' );
// Aufbewahrung: gestern, eine Woche, 30 Tage bei täglichen Sicherungen über 60 Tage
$now = 1800000000; $sets = array();
for ( $d = 0; $d < 60; $d++ ) {
	$now_d = $now + $d * 86400;
	$sets[ "d$d" ] = array( 'id' => "d$d", 'created' => $now_d, 'kind' => '', 'home' => 'https://aide.test', 'pinned' => false );
	$k = abbk_policy( array_values( $sets ), $now_d + 60, true, 'https://aide.test', true );
	$sets = array_intersect_key( $sets, array_flip( $k ) );
}
$ages = array_map( function ( $x ) use ( $now_d ) { return (int) round( ( $now_d - $x['created'] ) / 86400 ); }, array_values( $sets ) ); sort( $ages );
ok( count( $ages ) <= 7 && $ages[0] === 0 && $ages[1] === 1 && array_filter( $ages, function ( $a ) { return $a >= 7 && $a <= 13; } ) && max( $ages ) >= 28 && max( $ages ) < 35, 'Aufbewahrung: Alter in Tagen ' . implode( ',', $ages ) );
// Fremde Sicherungsordner
ok( abbk_foreign_dir( 'uploads', 'updraft' ) && abbk_foreign_dir( 'uploads', 'backwpup-ab12-backups' ) && abbk_foreign_dir( 'others', 'wpvividbackups' ) && abbk_foreign_dir( 'plugins', 'all-in-one-wp-migration/storage' ) && ! abbk_foreign_dir( 'plugins', 'backwpup' ) && ! abbk_foreign_dir( 'uploads', '2026' ), 'Fremde Sicherungsordner ausgeschlossen, Plugin-Code nicht' );
// Aufblähung: viele gelöschte Dateien im alten Paket
foreach ( abbk_live_manifests() as $old => $m ) { $m['pruned'] = true; abbk_jsave( abbk_set_dir( $old ) . '/manifest.json', $m ); }
array_map( 'unlink', glob( WP_CONTENT_DIR . '/uploads/*' ) );
for ( $i = 1; $i <= 6; $i++ ) { w( "uploads/h$i.jpg", random_bytes( 100000 ) ); }
$b0 = bk( 'voll', 0 ); sleep( 1 );
ok( ! abbk_bloated(), 'Unverändert: keine neue Vollsicherung' );
for ( $i = 1; $i <= 5; $i++ ) { unlink( WP_CONTENT_DIR . "/uploads/h$i.jpg" ); }
$b1 = bk( 'weniger', 0 ); sleep( 1 );
ok( abbk_bloated(), 'Viel Veraltetes im Grundpaket wird erkannt' );
$b2 = bk( 'neu', 0 ); $mm = abbk_jload( abbk_set_dir( $b2 ) . '/manifest.json' );
ok( $mm['mode'] === 'full' && ! abbk_bloated(), 'Danach automatisch neu voll gesichert (' . $mm['mode'] . ')' );
echo ! empty( $GLOBALS['fail'] ) ? "\nFEHLER\n" : "\nALLE TESTS OK\n";
