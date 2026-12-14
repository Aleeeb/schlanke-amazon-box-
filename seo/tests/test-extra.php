<?php
// Offline-Test der zusätzlichen SEO-Prüfungen: php seo/tests/test-extra.php
define( 'ABSPATH', __DIR__ . '/' );
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function home_url( $p = '/' ) { return 'https://www.beispiel.test' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
require dirname( __DIR__ ) . '/1ab-seo/inc/pruefung.php';
$fehler = 0;
function pruefe( $name, $ok ) { global $fehler; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $name . "\n"; if ( ! $ok ) { $fehler++; } }
function hat( $p, $teil, $farbe = null ) { foreach ( $p as $x ) { if ( false !== strpos( $x['text'], $teil ) && ( null === $farbe || $x['farbe'] === $farbe ) ) { return true; } } return false; }
$satz = 'Das ist ein neutraler Satz über Futter und Verstecke im Garten. ';
$lang = str_repeat( $satz, 40 );
$text = ab_seo_pr_text( $lang );
$w    = 400;

pruefe( 'Titelbreite: kurzer Titel unter 580', ab_seo_pr_titelbreite( 'Ratten vertreiben ohne Gift' ) < 580 );
pruefe( 'Titelbreite: langer Titel über 580', ab_seo_pr_titelbreite( str_repeat( 'Ratten vertreiben ohne Gift und Stress ', 3 ) ) > 580 );
$p = ab_seo_pr_extra( str_repeat( 'Ratten vertreiben ohne Gift und Stress ', 3 ), $lang, '', array(), $w, $text );
pruefe( 'Zu breiter Titel gelb', hat( $p, 'Pixel breit', 'gelb' ) );
pruefe( 'Kein Bild bei langem Text gelb', hat( $p, 'Kein Bild', 'gelb' ) );

$html = '<img src="a.jpg" alt="Ratte im Garten"><img src="b.jpg" alt=""><img src="c.jpg" alt="IMG_1234.jpg"><p>x</p>';
$p = ab_seo_pr_extra( 'Titel', $html, 'Ratte im Garten', array( 'Ratte im Garten' ), 50, 'x' );
pruefe( 'Fehlender Alt-Text gemeldet', hat( $p, 'keinen Alt-Text' ) );
pruefe( 'Dateiname als Alt-Text gemeldet', hat( $p, 'nur ein Dateiname' ) );
pruefe( 'Keyword im Alt-Text grün', hat( $p, 'in 1 Alt-Text', 'gruen' ) );
$p = ab_seo_pr_extra( 'Titel', '<img src="a.jpg" alt="Futter im Napf">', 'Ratte im Garten', array( 'Ratte im Garten' ), 50, 'x' );
pruefe( 'Alt-Text ohne Keyword gelb', hat( $p, 'Kein Alt-Text nennt', 'gelb' ) );

$p = ab_seo_pr_extra( 'Titel', '<p>x</p>', 'wie kann man Ratten im Garten dauerhaft vertreiben', array( 'x' ), 50, 'x' );
pruefe( 'Langes Keyword gemeldet', hat( $p, 'Wörter. Besser höchstens 4' ) );

$p = ab_seo_pr_extra( 'Titel', '<p>x</p>', 'Garten', array( 'Garten' ), $w, $text );
pruefe( 'Gleichmäßig verteilt grün', hat( $p, 'über den ganzen Text verteilt', 'gruen' ) );
$text2 = 'Ratten vertreiben beginnt mit Ordnung. ' . str_repeat( 'Das ist ein neutraler Satz über Futter und Zäune. ', 40 );
$p = ab_seo_pr_extra( 'Titel', '<p>x</p>', 'Ratten vertreiben', array( 'Ratten vertreiben' ), 330, $text2 );
pruefe( 'Nur am Anfang: Verteilung gelb', hat( $p, 'fehlt im mittleren Drittel und im letzten', 'gelb' ) || hat( $p, 'Keyword fehlt', 'gelb' ) );

$html = '<p><a href="/artikel/ratten-vertreiben/">Ratten vertreiben</a> und <a href="https://anderswo.test/">Ratten vertreiben</a></p>';
$p = ab_seo_pr_extra( 'Titel', $html, 'Ratten vertreiben', array( 'Ratten vertreiben' ), 50, 'x' );
pruefe( 'Linktext mit Keyword auf andere Seite gelb', hat( $p, '1 Link(s) mit dem Keyword', 'gelb' ) );

echo $fehler ? "\n$fehler Fehler\n" : "\nAlles in Ordnung\n";
exit( $fehler ? 1 : 0 );
