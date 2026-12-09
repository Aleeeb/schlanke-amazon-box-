<?php
// Offline-Test Übersetzungen: php seo/tests/test-sprachen.php
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['locale'] = 'es_ES';
function get_locale() { return $GLOBALS['locale']; }
function add_filter( ...$a ) {} function apply_filters( $n, $v ) { return $v; }
require dirname( __DIR__ ) . '/1ab-seo/inc/profil.php';
$fehler = 0;
function pruefe( $n, $ok ) { global $fehler; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $n . "\n"; if ( ! $ok ) $fehler++; }
$t = array( 'de' => 'Weiterlesen', 'en' => 'Read more', 'es' => 'Seguir leyendo', 'fr' => 'Lire la suite' );
pruefe( 'Spanisch', 'Seguir leyendo' === ab_seo_tx( $t ) );
$GLOBALS['locale'] = 'fr_FR';
pruefe( 'Französisch', 'Lire la suite' === ab_seo_tx( $t ) );
$GLOBALS['locale'] = 'it_IT';
pruefe( 'Unbekannt → Englisch', 'Read more' === ab_seo_tx( $t ) );
// Alle ab_seo_tx-Aufrufe im Plugin haben de, en, es und fr.
$fehlt = array();
foreach ( glob( dirname( __DIR__ ) . '/1ab-seo/inc/*.php' ) as $f ) {
	preg_match_all( '/ab_seo_tx\(\s*array\((.*?)\)\s*\)/s', file_get_contents( $f ), $m );
	foreach ( $m[1] as $a ) {
		foreach ( array( 'de', 'en', 'es', 'fr' ) as $sp ) {
			if ( false === strpos( $a, "'" . $sp . "' =>" ) && false === strpos( $a, 'ist_rattenhilfe' ) ) {
				$fehlt[] = basename( $f ) . ': ' . $sp . ' in ' . substr( trim( $a ), 0, 40 );
			}
		}
	}
}
// Der Rattenhilfe-Platzhalter hat absichtlich nur de/en.
$fehlt = array_filter( $fehlt, function ( $x ) { return false === strpos( $x, 'Wie lebe' ); } );
pruefe( 'Alle Texte in 4 Sprachen' . ( $fehlt ? ': ' . implode( '; ', $fehlt ) : '' ), ! $fehlt );
exit( $fehler ? 1 : 0 );
