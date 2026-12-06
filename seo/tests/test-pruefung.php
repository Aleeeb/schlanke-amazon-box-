<?php
// Offline-Test der Editor-Prüfung und der automatischen Weiterleitung: php seo/tests/test-pruefung.php
define( 'ABSPATH', __DIR__ . '/' );
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function home_url( $p = '/' ) { return 'https://www.beispiel.test' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function rawurldecode_( $s ) { return $s; }
$GLOBALS['opt'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; }
require dirname( __DIR__ ) . '/1ab-seo/inc/pruefung.php';
require dirname( __DIR__ ) . '/1ab-seo/inc/weiterleitungen.php';
function ab_seo_fremdes_seo() { return false; }
require dirname( __DIR__ ) . '/1ab-seo/inc/indexierung.php';

$fehler = 0;
function pruefe( $name, $ok ) { global $fehler; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $name . "\n"; if ( ! $ok ) { $fehler++; } }

pruefe( 'Stamm Ratten', ab_seo_pr_regex( 'Ratte' ) !== '' && preg_match( ab_seo_pr_regex( 'Ratte' ), 'Viele Ratten im Garten' ) === 1 );
pruefe( 'Mehrwort-Keyword mit Endung', preg_match( ab_seo_pr_regex( 'Ratten im Garten' ), 'Gegen Ratten im Garten hilft Ordnung.' ) === 1 );
pruefe( 'Zählen mit Synonym', ab_seo_pr_zaehlen( 'Rattenbefall ist lästig. Ratten im Beet auch.', array( 'Rattenbefall', 'Ratten im Beet' ) ) === 2 );
pruefe( 'Slug mit Umlaut', ab_seo_pr_im_slug( 'maeuse-vertreiben', array( 'Mäuse vertreiben' ) ) );
pruefe( 'Slug ohne Keyword', ! ab_seo_pr_im_slug( 'anderes-thema', array( 'Mäuse vertreiben' ) ) );

$gut  = '<p>Ratten im Garten lassen sich ohne Gift fernhalten, wenn Futterquellen fehlen und Zugänge dicht sind. Das klappt in den meisten Fällen.</p><h2>Was hilft gegen Ratten im Garten?</h2><p>Zuerst räumt man Futter weg. Dann verschließt man Löcher. Außerdem hilft ein sauberer Kompost, denn Ratten suchen Nahrung. Deshalb lohnt sich Ordnung. <a href="/anderer/">Mehr</a> <a href="https://nabu.de/x">Quelle</a></p><ul><li>Futter weg</li></ul><img src="a.jpg" alt="Ratten im Garten">';
$er   = ab_seo_pruefung( array( 'titel' => 'Ratten im Garten: so bleiben sie draußen', 'beschr' => str_repeat( 'Ratten im Garten ', 7 ), 'slug' => 'ratten-im-garten', 'inhalt' => $gut, 'kw' => 'Ratten im Garten', 'ausgehend_intern' => 1, 'aktualisiert_tage' => 10 ) );
$farben = array_column( $er['punkte'], 'farbe', 'text' );
pruefe( 'Prüfung liefert Punkte', count( $er['punkte'] ) > 10 );
pruefe( 'Wertung 0–100', $er['wertung'] >= 0 && $er['wertung'] <= 100 );
$txt = implode( "\n", array_column( $er['punkte'], 'text' ) );
pruefe( 'Keyword im Titel erkannt', false !== strpos( $txt, 'Keyword steht im Titel' ) );
pruefe( 'Keyword in Adresse erkannt', false !== strpos( $txt, 'Keyword steht in der Adresse' ) );
pruefe( 'Frage-Überschrift erkannt (GEO)', false !== strpos( $txt, 'Zwischenüberschrift(en) als Frage' ) );
$leer = ab_seo_pruefung( array( 'titel' => 'Kurz', 'inhalt' => '<p>Zu kurz.</p>', 'kw' => 'Ratten', 'slug' => 'x' ) );
pruefe( 'Kurzer Text rot', in_array( 'rot', array_column( $leer['punkte'], 'farbe' ), true ) );
$doppelt = ab_seo_pruefung( array( 'titel' => 'Ratten im Garten: so bleiben sie draußen', 'inhalt' => $gut, 'kw' => 'Ratten', 'doppelt' => array( 'Anderer Artikel' ) ) );
pruefe( 'Doppeltes Keyword gemeldet', false !== strpos( implode( ' ', array_column( $doppelt['punkte'], 'text' ) ), 'Anderer Artikel' ) );
$ohne = ab_seo_pruefung( array( 'titel' => 'x', 'inhalt' => $gut ) );
pruefe( 'Ohne Keyword kein Absturz', false !== strpos( implode( ' ', array_column( $ohne['punkte'], 'text' ) ), 'Noch kein Haupt-Keyword' ) );
$zus = ab_seo_pruefung( array( 'titel' => 'x', 'inhalt' => $gut, 'zusatz' => array( 'Kompost: Komposthaufen' ) ) );
pruefe( 'Weiteres Keyword geprüft', false !== strpos( implode( ' ', array_column( $zus['punkte'], 'text' ) ), 'Weiteres Keyword „Kompost“' ) );

// Weiterleitung bei Adressänderung.
ab_seo_wl_hinzu( 'https://www.beispiel.test/alt/', 'https://www.beispiel.test/neu/' );
pruefe( 'Weiterleitung eingetragen', ab_seo_wl_liste() === array( '/alt/' => '/neu/' ) );
ab_seo_wl_hinzu( 'https://www.beispiel.test/neu/', 'https://www.beispiel.test/neuer/' );
pruefe( 'Keine Kette', ab_seo_wl_liste() === array( '/alt/' => '/neuer/', '/neu/' => '/neuer/' ) );
ab_seo_wl_hinzu( 'https://www.beispiel.test/neuer/', 'https://www.beispiel.test/alt/' );
pruefe( 'Zurückgeändert: keine Schleife', ! isset( ab_seo_wl_liste()['/alt/'] ) && ab_seo_wl_liste()['/neuer/'] === '/alt/' );

echo $fehler ? "\n$fehler Fehler\n" : "\nAlles in Ordnung\n";
exit( $fehler ? 1 : 0 );
