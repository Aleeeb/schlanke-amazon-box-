<?php
// Offline-Test Kannibalisierung: php seo/tests/test-kannibal.php
define( 'ABSPATH', __DIR__ . '/' );
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
require dirname( __DIR__ ) . '/1ab-seo/inc/pruefung.php';
require dirname( __DIR__ ) . '/1ab-seo/inc/kannibalisierung.php';
$f = 0;
function pruefe( $n, $ok ) { global $f; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $n . "\n"; if ( ! $ok ) { $f++; } }
function e( $kw, $syn = array(), $titel = 'x' ) { return array( 'id' => 1, 'titel' => $titel, 'seo_t' => '', 'kw' => $kw, 'syn' => $syn, 'formen' => array_merge( array( $kw ), $syn ), 'edit' => '' ); }
$v = ab_seo_kb_vergleich( e( 'Ratten im Garten' ), e( 'Ratte Garten' ) );
pruefe( 'Gleiches Keyword (Endungen, Füllwörter) rot', $v && 'rot' === $v['farbe'] );
$v = ab_seo_kb_vergleich( e( 'Ratten im Garten' ), e( 'Mäuse im Haus' ) );
pruefe( 'Verschiedene Themen keine Warnung', null === $v );
$v = ab_seo_kb_vergleich( e( 'Rattenfalle' ), e( 'Ratten im Garten' ) );
pruefe( 'Rattenfalle gegen Ratten im Garten keine Warnung', null === $v );
$v = ab_seo_kb_vergleich( e( 'Ratten vertreiben', array( 'Rattenabwehr' ) ), e( 'Rattenabwehr' ) );
pruefe( 'Synonym ist Haupt-Keyword des anderen: gelb', $v && 'gelb' === $v['farbe'] );
$v = ab_seo_kb_vergleich( e( 'Ratten vertreiben' ), e( 'Mäuse', array(), 'Ratten vertreiben ohne Gift' ) );
pruefe( 'Titel enthält Keyword: gelb', $v && 'gelb' === $v['farbe'] );
echo $f ? "\n$f Fehler\n" : "\nAlles in Ordnung\n";
exit( $f ? 1 : 0 );
