<?php
// Offline-Test der Keyword-Ampel: php seo/tests/test-keyword-ampel.php
define( 'ABSPATH', __DIR__ . '/' );
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function home_url( $p = '/' ) { return 'https://www.beispiel.test' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
require dirname( __DIR__ ) . '/1ab-seo/inc/pruefung.php';

$fehler = 0;
function pruefe( $name, $ok ) { global $fehler; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $name . "\n"; if ( ! $ok ) { $fehler++; } }
function farbe( $r, $name ) { foreach ( $r as $x ) { if ( $x['name'] === $name ) { return $x['farbe']; } } return null; }

$html = '<p>Ratten im Garten lassen sich ohne Gift fernhalten, wenn Futterquellen fehlen und Zugänge dicht sind.</p><h2>Ratten im Garten: was tun?</h2><p>Räume Futter weg. Ein Kompost mit Deckel hilft. Der Kompost ist oft die Futterquelle.</p><h2>Wann melden?</h2><p>Mehr dazu später.</p><p>Wühlmaus oder Ratte erkennt man an der Form der Löcher im Rasen und an der Größe der Haufen daneben.</p>';
$r = ab_seo_pr_kw_ampel( 'Ratten im Garten: so bleiben sie draußen', 'Beschreibung', $html, 'Ratten im Garten', array(), array( 'Kompost', 'Wann melden', 'Rattenfalle', 'Wühlmaus' ) );
pruefe( 'Haupt-Keyword grün (Titel, Überschrift, Text)', farbe( $r, 'Ratten im Garten' ) === 'gruen' );
pruefe( 'Weiteres Keyword in Überschrift grün', farbe( $r, 'Wann melden' ) === 'gruen' );
pruefe( 'Weiteres Keyword zweimal im Text grün', farbe( $r, 'Kompost' ) === 'gruen' );
pruefe( 'Weiteres Keyword nur einmal gelb', farbe( $r, 'Wühlmaus' ) === 'gelb' );
pruefe( 'Fehlendes weiteres Keyword rot', farbe( $r, 'Rattenfalle' ) === 'rot' );
$r2 = ab_seo_pr_kw_ampel( 'Anderer Titel', '', $html, 'Ratten im Garten', array(), array() );
pruefe( 'Haupt-Keyword nicht im Titel gelb', farbe( $r2, 'Ratten im Garten' ) === 'gelb' );
$r3 = ab_seo_pr_kw_ampel( 'Ratten im Garten', '', '<p>Ganz anderes Thema ohne das Wort.</p>', 'Ratten im Garten', array(), array() );
pruefe( 'Haupt-Keyword fehlt im Text rot', farbe( $r3, 'Ratten im Garten' ) === 'rot' );
pruefe( 'Ohne Keyword leer', ab_seo_pr_kw_ampel( 't', '', $html, '', array(), array() ) === array() );
$r4 = ab_seo_pr_kw_ampel( 'Mäuse im Garten', '', '<p>Mäusefalle ist ein Wort für Mäuse im Garten und Mäuse im Haus, die man fangen kann.</p>', 'Mäuse im Garten', array( 'Maus im Garten' ), array( 'Mäusefalle: Lebendfalle' ) );
pruefe( 'Synonym nach Doppelpunkt zählt', farbe( $r4, 'Mäusefalle' ) === 'gelb' );

echo $fehler ? "\n$fehler Fehler\n" : "\nAlles in Ordnung\n";
exit( $fehler ? 1 : 0 );
