<?php
// Offline-Test Weiterleitungsketten und Anhangsseiten (0.17.0): php seo/tests/test-ketten-anhang.php
define( 'ABSPATH', sys_get_temp_dir() . '/' );
function add_action( ...$a ) {} function add_filter( ...$a ) {}
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
$GLOBALS['posts'] = array(
	10 => (object) array( 'ID' => 10, 'post_parent' => 5, 'status' => 'publish' ),
	11 => (object) array( 'ID' => 11, 'post_parent' => 6, 'status' => 'draft' ),
	12 => (object) array( 'ID' => 12, 'post_parent' => 0, 'status' => 'inherit' ),
	5  => (object) array( 'ID' => 5, 'post_parent' => 0, 'status' => 'publish' ),
	6  => (object) array( 'ID' => 6, 'post_parent' => 0, 'status' => 'draft' ),
);
function get_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
function get_post_status( $id ) { return $GLOBALS['posts'][ $id ]->status ?? false; }
function get_permalink( $id ) { return 'https://t.test/artikel-' . $id . '/'; }
function wp_get_attachment_url( $id ) { return 'https://t.test/uploads/bild-' . $id . '.jpg'; }
require dirname( __DIR__ ) . '/1ab-seo/inc/weiterleitungen.php';
require dirname( __DIR__ ) . '/1ab-seo/inc/anhang.php';
$fehler = 0;
function pruefe( $n, $ok ) { global $fehler; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $n . "\n"; if ( ! $ok ) $fehler++; }

$gut = array( '/a/' => '/b/', '/c/' => '/d/' );
pruefe( 'Keine Funde bei sauberer Liste', array() === ab_seo_wl_pruefen( $gut ) );
$kette = array( '/a/' => '/b/', '/b/' => '/c/', '/c/' => '/d/' );
$f = ab_seo_wl_pruefen( $kette );
$arten = array_column( $f, 'art' );
pruefe( 'Kette erkannt (a und b)', 2 === count( $f ) && array( 'kette', 'kette' ) === $arten );
pruefe( 'Endziel der Kette', '/d/' === $f[0]['endziel'] );
pruefe( 'Endziel folgt der Kette', '/d/' === ab_seo_wl_endziel( $kette, '/a/' ) );
pruefe( 'Endziel einfach', '/b/' === ab_seo_wl_endziel( $gut, '/a/' ) );
pruefe( 'Endziel unbekannt', null === ab_seo_wl_endziel( $gut, '/x/' ) );
$kreis = array( '/a/' => '/b/', '/b/' => '/a/' );
$f = ab_seo_wl_pruefen( $kreis );
pruefe( 'Schleife erkannt', 2 === count( $f ) && 'schleife' === $f[0]['art'] );
pruefe( 'Schleife wird nicht ausgeführt', null === ab_seo_wl_endziel( $kreis, '/a/' ) );
$selbst = array( '/a/' => '/a/' );
pruefe( 'Selbst-Weiterleitung', 'selbst' === ab_seo_wl_pruefen( $selbst )[0]['art'] && null === ab_seo_wl_endziel( $selbst, '/a/' ) );
$gross = array( '/A/' => 'https://t.test/B/', '/b/' => '/c/' );
$gross = array( ab_seo_wl_pfad( '/A/' ) => 'https://t.test/B/', ab_seo_wl_pfad( '/b/' ) => '/c/' );
pruefe( 'Volle Adresse als Ziel wird als Pfad verglichen', '/c/' === ab_seo_wl_endziel( $gross, '/a/' ) );

pruefe( 'Anhang im veröffentlichten Beitrag: Beitrag', 'https://t.test/artikel-5/' === ab_seo_anhang_ziel( 10 ) );
pruefe( 'Anhang im Entwurf: Datei', 'https://t.test/uploads/bild-11.jpg' === ab_seo_anhang_ziel( 11 ) );
pruefe( 'Anhang ohne Beitrag: Datei', 'https://t.test/uploads/bild-12.jpg' === ab_seo_anhang_ziel( 12 ) );
pruefe( 'Unbekannter Anhang: leer', '' === ab_seo_anhang_ziel( 99 ) );
exit( $fehler ? 1 : 0 );
