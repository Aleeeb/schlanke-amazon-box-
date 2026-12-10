<?php
// Offline-Test der SEO-Ampel: php seo/tests/test-ampel.php
define( 'ABSPATH', __DIR__ . '/' );
const DAY_IN_SECONDS = 86400;
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function home_url( $p = '/' ) { return 'https://www.beispiel.test' . $p; }
if ( ! function_exists( 'ab_seo_trenner' ) ) { function ab_seo_trenner() { return '–'; } }
function get_option( $k, $d = false ) { return $k === 'blog_public' ? 1 : ( $k === 'permalink_structure' ? '/%postname%/' : $d ); }
function get_post_meta( $i, $k, $s = false ) { return $GLOBALS['meta'][$i][$k] ?? ''; }
function get_the_title( $p ) { return $p->post_title; }
function get_permalink( $p ) { return 'https://www.beispiel.test/' . $p->post_name . '/'; }
function get_edit_post_link( $i, $c ) { return 'https://www.beispiel.test/wp-admin/post.php?post=' . $i; }
function get_posts( $a ) { return $GLOBALS['posts']; }
function ab_seo_robots_dateien() { return array(); }
function ab_seo_profil() { return array( 'name' => 'Testhilfe' ); }
function ab_seo_autor_daten( $u ) { return array( 'name' => 'A', 'text' => 'T', 'link' => 'https://x/', 'bild' => '', 'bild_id' => 0 ); }
function is_wp_error( $x ) { return false; }
function wp_remote_get( $u, $a ) { return array( 'u' => $u ); }
function wp_remote_retrieve_response_code( $r ) { return $GLOBALS['web'][ $r['u'] ][0] ?? 404; }
function wp_remote_retrieve_body( $r ) { return $GLOBALS['web'][ $r['u'] ][1] ?? ''; }
function wp_remote_retrieve_header( $r, $h ) { return ''; }
require dirname( __DIR__ ) . '/1ab-seo/inc/schema.php';
require dirname( __DIR__ ) . '/1ab-seo/inc/ampel.php';

$fehler = 0;
function pruefe( $name, $ok ) { global $fehler; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $name . "\n"; if ( ! $ok ) { $fehler++; } }

pruefe( 'Farbe gruen', ab_seo_ampel_farbe( 0.95 ) === 'gruen' );
pruefe( 'Farbe gelb', ab_seo_ampel_farbe( 0.7 ) === 'gelb' );
pruefe( 'Farbe rot', ab_seo_ampel_farbe( 0.2 ) === 'rot' );

$html = '<p>Kurz gesagt: Ratten meidet man mit sauberem Garten und dicht verschlossenen Zugängen, ohne Gift und ohne Gewalt.</p><h2>Was hilft gegen Ratten?</h2><p>Text <a href="/anderer/">x</a> <a href="https://fremd.de/">y</a></p><img src="a.jpg" alt="Ratte"><img src="b.jpg"><img src="c.jpg" alt=""><h2 id="faq">FAQ</h2><h3>Ist das legal?</h3><p>Ja, Vorbeugen ist immer erlaubt und sinnvoll für alle.</p><h2 id="quellen">Quellen</h2><p>https://nabu.de/x</p>';
$a = ab_seo_ampel_inhalt_analysieren( $html );
pruefe( 'Bilder gesamt 3, ohne Alt 2', $a['bilder'] === 3 && $a['bilder_ohne'] === 2 );
pruefe( 'Kurz gesagt erkannt', $a['kurz_gesagt'] );
pruefe( 'Frage-Überschrift', $a['fragen'] === 2 );
pruefe( 'FAQ 1', $a['faq'] === 1 );
pruefe( 'Quellen 1', $a['quellen'] === 1 );
pruefe( 'Erster Absatz erkannt', strlen( $a['erster'] ) > 80 );
pruefe( 'Keine H1', $a['h1'] === 0 );

pruefe( 'intern relativ', ab_seo_ampel_intern( '/anderer/', 'beispiel.test' ) === '/anderer' );
pruefe( 'intern www', ab_seo_ampel_intern( 'https://www.beispiel.test/x/?a=1', 'beispiel.test' ) === '/x' );
pruefe( 'extern leer', ab_seo_ampel_intern( 'https://fremd.de/', 'beispiel.test' ) === '' );
pruefe( 'Anker leer', ab_seo_ampel_intern( '#top', 'beispiel.test' ) === '' );

$r = ab_seo_ampel_robots_pruefen( "User-agent: *\nCrawl-delay: 10\nDisallow: /wp-admin/\n\nUser-agent: GPTBot\nDisallow: /\n" );
pruefe( 'robots: GPTBot gesperrt', $r['ki_gesperrt'] === array( 'GPTBot' ) );
pruefe( 'robots: keine Sitemap', ! $r['sitemap'] );
pruefe( 'robots: Crawl-delay 10', 10 === $r['crawl_delay'] );
pruefe( 'robots: nicht alles gesperrt', ! $r['alles_gesperrt'] );
$r = ab_seo_ampel_robots_pruefen( "User-agent: *\nDisallow: /\nSitemap: https://x/s.xml" );
pruefe( 'robots: alles gesperrt + Sitemap', $r['alles_gesperrt'] && $r['sitemap'] );

$seite = '<html lang="de"><head><title>Ratten fernhalten – Testhilfe</title><meta name="description" content="Wie man Ratten ohne Gift und ohne Gewalt aus dem Garten fernhält, mit Beispielen."><link rel="canonical" href="https://www.beispiel.test/a/" /><meta property="og:image" content="x"><script type="application/ld+json">{"@graph":[{"@type":"Article"},{"@type":"BreadcrumbList"},{"@type":["Person"]}]}</script></head><body><h1>T</h1></body></html>';
$h = ab_seo_ampel_html_pruefen( $seite, 'https://www.beispiel.test/a/' );
pruefe( 'HTML: Canonical ok', $h['canonical_ok'] );
pruefe( 'HTML: 1 H1, lang, og', 1 === $h['h1'] && $h['lang'] && $h['og_bild'] );
pruefe( 'HTML: Schema-Typen', in_array( 'Article', $h['typen'], true ) && in_array( 'Person', $h['typen'], true ) );
$h = ab_seo_ampel_html_pruefen( str_replace( '<head>', '<head><meta name="robots" content="noindex,follow">', $seite ), 'https://www.beispiel.test/anders/' );
pruefe( 'HTML: noindex + falscher Canonical', $h['noindex'] && ! $h['canonical_ok'] );

// Gesamtlauf mit Stub-Seiten.
$mk = function ( $id, $titel, $inhalt ) { return (object) array( 'ID' => $id, 'post_title' => $titel, 'post_name' => 'p' . $id, 'post_content' => $inhalt, 'post_excerpt' => '', 'post_type' => 'post', 'post_author' => 1, 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s' ), 'post_password' => '' ); };
$GLOBALS['posts'] = array( $mk( 1, 'Ratten im Garten dauerhaft fernhalten', $html ), $mk( 2, 'Kurz', '<p>zu kurz</p>' ) );
$GLOBALS['web']   = array(
	'https://www.beispiel.test/'            => array( 200, $seite ),
	'https://www.beispiel.test/p1/'         => array( 200, $seite ),
	'https://www.beispiel.test/p2/'         => array( 500, '' ),
	'https://www.beispiel.test/robots.txt'  => array( 200, "User-agent: *\nCrawl-delay: 10\n" ),
	'https://www.beispiel.test/wp-sitemap.xml' => array( 200, '<xml/>' ),
	'https://www.beispiel.test/llms.txt'    => array( 200, str_repeat( "- [a](b)\n", 30 ) ),
);
$g = ab_seo_ampel_pruefen();
pruefe( 'Lauf: Einträge vorhanden', count( $g['eintraege'] ) > 25 );
$nach = array();
foreach ( $g['eintraege'] as $x ) { $nach[ $x['titel'] ] = $x['farbe']; }
pruefe( 'Lauf: Seite 500 → rot', 'rot' === $nach['Seiten erreichbar (Stichprobe)'] );
pruefe( 'Lauf: robots gelb', 'gelb' === $nach['robots.txt'] );
pruefe( 'Lauf: llms grün', 'gruen' === $nach['llms.txt für KI-Assistenten'] );

// Meldungen: Grün darf nie den Problemtext tragen (0.6.1).
$text = array();
foreach ( $g['eintraege'] as $x ) { $text[ $x['titel'] ] = $x; }
pruefe( 'Text: Doppelte Titel grün, ohne "teilen sich"', 'gruen' === $text['Doppelte Titel']['farbe'] && false === strpos( $text['Doppelte Titel']['text'], 'teilen sich' ) && 0 === strpos( $text['Doppelte Titel']['text'], 'Alle 2 Seiten haben einen eigenen Titel' ) );
pruefe( 'Text: Aktualität grün, ohne "nicht geändert"', 'gruen' === $text['Aktualität (in 2 Jahren überarbeitet)']['farbe'] && false === strpos( $text['Aktualität (in 2 Jahren überarbeitet)']['text'], 'nicht geändert' ) );
pruefe( 'Text: grüne Einträge ohne Tipp', '' === $text['Doppelte Titel']['tipp'] );
pruefe( 'Text: Titellänge rot/gelb nennt Problem', false !== strpos( $text['Titellänge (30 bis 70 Zeichen)']['text'], 'von 2 Seiten haben einen zu kurzen' ) );
pruefe( 'Text: robots-Tipp nennt den Knopf', false !== strpos( $text['robots.txt']['tipp'], 'robots.txt anlegen' ) );
$w = ab_seo_ampel_wertung( $g['eintraege'] );
pruefe( 'Wertung 0–100', $w['punkte'] >= 0 && $w['punkte'] <= 100 && $w['gruen'] + $w['gelb'] + $w['rot'] === count( $g['eintraege'] ) );
echo "\n" . ( $fehler ? "$fehler Fehler\n" : "Alles in Ordnung\n" );
exit( $fehler ? 1 : 0 );
