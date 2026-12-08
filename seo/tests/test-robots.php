<?php
// Offline-Test robots.txt: php seo/tests/test-robots.php
$tmp = sys_get_temp_dir() . '/abseo-' . getmypid() . '/'; @mkdir( $tmp );
define( 'ABSPATH', $tmp ); define( 'AB_SEO_VERSION', '0.9.1' );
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
require dirname( __DIR__ ) . '/1ab-seo/inc/robots.php';
require dirname( __DIR__ ) . '/1ab-seo/inc/ampel.php';
$fehler = 0;
function pruefe( $n, $ok ) { global $fehler; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $n . "\n"; if ( ! $ok ) $fehler++; }
pruefe( 'Stand keine', ab_seo_robots_stand() === 'keine' );
file_put_contents( $tmp . 'robots.txt', "User-agent: *\nCrawl-delay: 10\nDisallow: /wp-includes/\n" );
pruefe( 'Stand fremd', ab_seo_robots_stand() === 'fremd' );
$m = ab_seo_robots_schreiben();
pruefe( 'Sicherung angelegt', count( glob( $tmp . 'robots-alt-*.txt.bak' ) ) === 1 && strpos( $m, 'gesichert' ) !== false );
pruefe( 'Stand aktuell', ab_seo_robots_stand() === 'aktuell' );
$r = ab_seo_ampel_robots_pruefen( file_get_contents( $tmp . 'robots.txt' ) );
pruefe( 'Ampel: Sitemap da', $r['sitemap'] );
pruefe( 'Ampel: nichts gesperrt', ! $r['alles_gesperrt'] && ! $r['ki_gesperrt'] && ! $r['css_js'] && 0 === $r['crawl_delay'] );
$alt = ab_seo_ampel_robots_pruefen( "User-agent: *\nCrawl-delay: 10\nDisallow: /wp-includes/\n" );
pruefe( 'Ampel: DreamHost-Datei erkannt', $alt['css_js'] && 10 === $alt['crawl_delay'] && ! $alt['sitemap'] );
file_put_contents( $tmp . 'robots.txt', AB_SEO_ROBOTS_MARKE . "\nalt\n" );
pruefe( 'Stand veraltet', ab_seo_robots_stand() === 'veraltet' );
ab_seo_robots_schreiben();
pruefe( 'Veraltet ohne neue Sicherung', count( glob( $tmp . 'robots-alt-*.txt.bak' ) ) === 1 && ab_seo_robots_stand() === 'aktuell' );
$GLOBALS['opt']['blog_public'] = 0;
pruefe( 'Gesperrte Seite: nichts schreiben', strpos( ab_seo_robots_schreiben(), 'Lesen' ) !== false );
echo "\n" . ab_seo_robots_inhalt();
array_map( 'unlink', glob( $tmp . '*' ) ); rmdir( $tmp );
exit( $fehler ? 1 : 0 );
