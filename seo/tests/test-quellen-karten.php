<?php
// Offline-Test Quellen-Adressen und Kartentexte (0.13.3): php seo/tests/test-quellen-karten.php
define( 'ABSPATH', __DIR__ . '/' );
define( 'AB_SEO_URL', 'https://rattenhilfe.net/wp-content/plugins/1ab-seo/' );
define( 'AB_SEO_VERSION', '0.13.3' );
$GLOBALS['meta']    = array();
$GLOBALS['excerpt'] = '';
$GLOBALS['inhalt']  = '';
function add_filter( ...$a ) {}
function add_action( ...$a ) {}
function add_shortcode( ...$a ) {}
function apply_filters( $n, $v ) { return $v; }
function get_locale() { return 'de_DE'; }
function home_url( $p = '/' ) { return 'https://rattenhilfe.net' . $p; }
function wp_enqueue_style( ...$a ) {}
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s, $p = null ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_kses_post( $s ) { return $s; }
function is_singular( $t = null ) { return true; }
function in_the_loop() { return true; }
function is_main_query() { return true; }
function get_permalink( $id = 0 ) { return 'https://rattenhilfe.net/artikel/ziel/'; }
function get_the_title( $id = 0 ) { return 'Zielartikel'; }
function get_the_post_thumbnail( ...$a ) { return ''; }
function get_the_excerpt( $id = 0 ) { return $GLOBALS['excerpt']; }
function get_post_field( $f, $id ) { return $GLOBALS['inhalt']; }
function get_post_meta( $id, $k, $single = true ) { return $GLOBALS['meta'][ $k ] ?? ''; }
function url_to_postid( $u ) { return false !== strpos( $u, '/artikel/ziel/' ) ? 42 : 0; }
function wp_trim_words( $t, $n = 55, $m = '…' ) {
	$w = preg_split( '/\s+/', trim( (string) $t ) );
	return count( $w ) > $n ? implode( ' ', array_slice( $w, 0, $n ) ) . $m : implode( ' ', $w );
}
function ab_seo_tx( $a ) { return $a['de']; }

require dirname( __DIR__ ) . '/1ab-seo/inc/frontend.php';

$fehler = 0;
function pruefe( $name, $ok ) {
	global $fehler;
	if ( $ok ) { echo "  ok   $name\n"; } else { ++$fehler; echo "  FEHL $name\n"; }
}

echo "Adressen verlinken\n";
$nackt = ab_seo_adressen_verlinken( 'Mehr unter https://example.org/a hier.' );
pruefe( 'nackte Adresse wird verlinkt', false !== strpos( $nackt, '<a href="https://example.org/a"' ) );
pruefe( 'genau ein Link entsteht', 1 === substr_count( $nackt, '<a ' ) );

$schon = 'Titel <a href="https://example.org/b">https://example.org/b</a>';
pruefe( 'vorhandener Link bleibt unverändert', ab_seo_adressen_verlinken( $schon ) === $schon );

$attribut = '<img src="https://example.org/bild.webp" alt="Test">';
pruefe( 'Adresse in einem Tag bleibt unangetastet', ab_seo_adressen_verlinken( $attribut ) === $attribut );

$g = ab_seo_adressen_verlinken( 'Siehe <a href="https://example.org/c">Quelle</a> und https://example.org/d dazu.' );
pruefe( 'nackte Adresse neben bestehendem Link wird verlinkt', false !== strpos( $g, '>https://example.org/d</a>' ) );
pruefe( 'bestehender Linktext bleibt erhalten', false !== strpos( $g, '>Quelle</a>' ) );
pruefe( 'kein sichtbarer Link-Code', false === strpos( $g, '&quot;_blank&quot;' ) );

pruefe( 'Satzpunkt bleibt außerhalb des Links', false !== strpos( ab_seo_adressen_verlinken( 'Siehe https://example.org/e.' ), '</a>.' ) );
pruefe( 'Text ohne Adresse bleibt gleich', 'Nur Text.' === ab_seo_adressen_verlinken( 'Nur Text.' ) );

echo "\nKartentext\n";
$GLOBALS['meta']    = array( '_ab_seo_beschr' => 'SEO-Beschreibung', 'rh_description' => 'Altes Feld' );
$GLOBALS['excerpt'] = 'Auszug';
pruefe( 'SEO-Beschreibung hat Vorrang', 'SEO-Beschreibung' === ab_seo_karte_kurztext( 42 ) );

$GLOBALS['meta'] = array( 'rh_description' => 'Altes Feld' );
pruefe( 'ohne SEO-Beschreibung kommt der Auszug', 'Auszug' === ab_seo_karte_kurztext( 42 ) );

$GLOBALS['excerpt'] = '';
$GLOBALS['inhalt']  = '<p>Erster Absatz des Artikels.</p><p>Zweiter.</p>';
pruefe( 'ohne Auszug kommt der erste Absatz', 'Erster Absatz des Artikels.' === ab_seo_karte_kurztext( 42 ) );

$GLOBALS['inhalt'] = '';
pruefe( 'rh_description nur als Notnagel', 'Altes Feld' === ab_seo_karte_kurztext( 42 ) );

$GLOBALS['meta'] = array();
pruefe( 'ohne alles bleibt der Kurztext leer', '' === ab_seo_karte_kurztext( 42 ) );

echo "\nKarten auffrischen\n";
$GLOBALS['meta'] = array( '_ab_seo_beschr' => 'Frischer Text' );
$alt = '<div class="ab-karten"><a class="ab-karte" href="/artikel/ziel/"><span class="ab-karte__text"><strong class="ab-karte__titel">Alter Titel</strong><span class="ab-karte__kurz">Alter Kurztext</span></span></a></div>';
$neu = ab_seo_karten_auffrischen( $alt );
pruefe( 'alter Kurztext verschwindet', false === strpos( $neu, 'Alter Kurztext' ) );
pruefe( 'frischer Kurztext erscheint', false !== strpos( $neu, 'Frischer Text' ) );
pruefe( 'frischer Titel erscheint', false !== strpos( $neu, 'Zielartikel' ) );
pruefe( 'Inhalt ohne Karten bleibt unverändert', '<p>Nichts.</p>' === ab_seo_karten_auffrischen( '<p>Nichts.</p>' ) );

$fremd = '<a class="ab-karte" href="/artikel/unbekannt/"><span>X</span></a>';
pruefe( 'unbekanntes Ziel bleibt stehen', $fremd === ab_seo_karten_auffrischen( $fremd ) );

echo "\nQuellen-Marken\n";
$h2 = ab_seo_fussnoten( '<p>T [S1]</p><h2 id="quellen">Q</h2><p id="quelle-s1">[S1] <strong>X</strong>, mehr in [S2].</p><p id="quelle-s2">[S2] <strong>Y</strong></p>' );
pruefe( 'Format quelle-sN: [S1] wird [1]', false !== strpos( $h2, '<p id="quelle-s1">[1] <strong>X</strong>' ) );
pruefe( 'Verweis [S2] in der Quellenliste wird Sprunglink', false !== strpos( $h2, '<a href="#quelle-s2" class="ab-fn__link">[2]</a>' ) );
pruefe( 'kein [S…] mehr sichtbar', ! preg_match( '~\[S\d+\]~', $h2 ) );

echo $fehler ? "\n$fehler Prüfung(en) fehlgeschlagen\n" : "\nAlle Prüfungen bestanden\n";
exit( $fehler ? 1 : 0 );
