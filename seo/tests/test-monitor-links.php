<?php
// Offline-Test 404-Monitor, Link-Prüfung, KI-Training-Schalter, Aktualisiert-Datum (0.18.0): php seo/tests/test-monitor-links.php
$tmp = sys_get_temp_dir() . '/abseo-ml-' . getmypid() . '/'; @mkdir( $tmp );
define( 'ABSPATH', $tmp ); define( 'AB_SEO_VERSION', '0.18.0' );
$_SERVER['DOCUMENT_ROOT'] = rtrim( $tmp, '/' );
$GLOBALS['opt'] = array( 'blog_public' => 1 );
function add_action( ...$a ) {} function add_filter( ...$a ) {}
function home_url( $p = '/' ) { return 'https://rattenhilfe.test' . $p; }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; }
function delete_transient( $k ) {}
function wp_unslash( $s ) { return $s; }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
require dirname( __DIR__ ) . '/1ab-seo/inc/robots.php';
require dirname( __DIR__ ) . '/1ab-seo/inc/ampel.php';
require dirname( __DIR__ ) . '/1ab-seo/inc/monitor404.php';
require dirname( __DIR__ ) . '/1ab-seo/inc/linkpruefung.php';
$fehler = 0;
function pruefe( $n, $ok ) { global $fehler; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $n . "\n"; if ( ! $ok ) $fehler++; }

// 404-Monitor
pruefe( 'Ignoriert: wp-login', ab_seo_404_ignorieren( '/wp-login.php' ) );
pruefe( 'Ignoriert: Bild', ab_seo_404_ignorieren( '/bild.jpg' ) );
pruefe( 'Ignoriert: .env', ab_seo_404_ignorieren( '/.env' ) );
pruefe( 'Ignoriert: Pfad mit ..', ab_seo_404_ignorieren( '/a/../b/' ) );
pruefe( 'Nicht ignoriert: alter Artikel', ! ab_seo_404_ignorieren( '/ratten-im-garten/' ) );
$l = ab_seo_404_eintragen( array(), '/alt/', 'google.com', 100 );
$l = ab_seo_404_eintragen( $l, '/alt/', '', 200 );
pruefe( 'Zähler 2, Zeit, Herkunft bleibt', 2 === $l['/alt/']['n'] && 200 === $l['/alt/']['zuletzt'] && 'google.com' === $l['/alt/']['von'] && 100 === $l['/alt/']['erst'] );
$l = array();
for ( $i = 0; $i < AB_SEO_404_MAX + 20; $i++ ) { $l = ab_seo_404_eintragen( $l, '/x' . $i . '/', '', $i ); }
pruefe( 'Obergrenze der Liste', AB_SEO_404_MAX === count( $l ) && isset( $l[ '/x' . ( AB_SEO_404_MAX + 19 ) . '/' ] ) && ! isset( $l['/x0/'] ) );
$namen = array( 'ratten-im-garten', 'ratten-vertreiben', 'katzen-und-ratten', 'impressum' );
pruefe( 'Vorschlag: Tippfehler', 'ratten-im-garten' === ab_seo_404_vorschlag( '/ratten-im-gartn/', $namen ) );
pruefe( 'Vorschlag: Teilstück', 'ratten-vertreiben' === ab_seo_404_vorschlag( '/2020/ratten-vertreiben.html', $namen ) );
pruefe( 'Vorschlag: nichts Ähnliches', '' === ab_seo_404_vorschlag( '/voellig-anders-xyz/', $namen ) );
pruefe( 'Vorschlag: leerer Pfad', '' === ab_seo_404_vorschlag( '/', $namen ) );

// Link-Prüfung
$h = ab_seo_lp_hrefs( '<p><a href="/a/">1</a> <a class="x" href=\'https://rattenhilfe.test/b/?x=1&amp;y=2\'>2</a> <a href="/a/">3</a></p>' );
pruefe( 'Links gefunden, doppelte einmal, &amp; aufgelöst', 2 === count( $h ) && 'https://rattenhilfe.test/b/?x=1&y=2' === $h[1] );
pruefe( 'Prüfbar: normaler Artikel', ab_seo_lp_pruefbar( '/artikel' ) );
pruefe( 'Prüfbar: Upload', ab_seo_lp_pruefbar( '/wp-content/uploads/2026/bild.jpg' ) );
pruefe( 'Nicht prüfbar: wp-admin, Feed, Theme-Datei, extern', ! ab_seo_lp_pruefbar( '/wp-admin/x' ) && ! ab_seo_lp_pruefbar( '/feed' ) && ! ab_seo_lp_pruefbar( '/wp-content/themes/a.css' ) && ! ab_seo_lp_pruefbar( '' ) );
pruefe( 'Intern: fremder Host leer', '' === ab_seo_ampel_intern( 'https://amazon.de/x', 'rattenhilfe.test' ) );

// KI-Training sperren
$an = ab_seo_robots_inhalt();
pruefe( 'Standard: GPTBot erlaubt, keine Sperrzeile', false !== strpos( $an, "User-agent: GPTBot\nUser-agent:" ) && false === strpos( $an, 'Disallow: /' . "\n\n" ) );
$GLOBALS['opt']['ab_seo_ki_training'] = '1';
$zu = ab_seo_robots_inhalt();
pruefe( 'Training gesperrt: GPTBot hat Disallow /', (bool) preg_match( '~User-agent: GPTBot\n(?:User-agent: [^\n]+\n)*Disallow: /\n~', $zu ) );
pruefe( 'Training gesperrt: Suche bleibt erlaubt', (bool) preg_match( '~User-agent: OAI-SearchBot\n(?:User-agent: [^\n]+\n)*Allow: /\n~', $zu ) && (bool) preg_match( '~User-agent: PerplexityBot\n(?:User-agent: [^\n]+\n)*Allow: /\n~', $zu ) );
$ri = ab_seo_ampel_robots_pruefen( $zu );
pruefe( 'Ampel-Prüfung erkennt gesperrte Training-Bots', in_array( 'GPTBot', $ri['ki_gesperrt'], true ) && ! in_array( 'OAI-SearchBot', $ri['ki_gesperrt'], true ) && ! in_array( 'PerplexityBot', $ri['ki_gesperrt'], true ) );
pruefe( 'Seiten-Gruppe * nicht gesperrt', ! $ri['alles_gesperrt'] );

// Aktualisiert-Datum
pruefe( 'Datum: Text Aktualisiert', ab_seo_ampel_datum_sichtbar( '<html><head><title>x</title></head><body><p>Aktualisiert am 3. Mai 2026</p></body></html>' ) );
pruefe( 'Datum: time.updated', ab_seo_ampel_datum_sichtbar( '<body><time class="entry-date updated" datetime="2026-05-03">3.5.</time></body>' ) );
pruefe( 'Datum: nur im Schema und Head = nein', ! ab_seo_ampel_datum_sichtbar( '<head><script type="application/ld+json">{"dateModified":"x","text":"updated"}</script></head><body><p>Hallo</p></body>' ) );
array_map( 'unlink', glob( $tmp . '*' ) ); rmdir( $tmp );
exit( $fehler ? 1 : 0 );
