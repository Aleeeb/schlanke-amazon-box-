<?php
// Offline-Test der Affiliate-Einstellungen im Profil: php seo/tests/test-profil.php
define( 'ABSPATH', __DIR__ . '/' );
function add_filter( ...$a ) {}
function apply_filters( $n, $v ) { return $v; }
function get_locale() { return 'de_DE'; }
function home_url( $p = '/' ) { return 'https://rattenhilfe.net' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
require dirname( __DIR__ ) . '/1ab-seo/inc/profil.php';
$fehler = 0;
function pruefe( $n, $ok ) { global $fehler; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $n . "\n"; if ( ! $ok ) { $fehler++; } }
$p = ab_seo_profil();
pruefe( 'Standard Amazon-Text', 'Amazon-Link zur Unterstützung' === $p['amazon_text'] );
pruefe( 'Standard eBay-Text', 'eBay-Link zur Unterstützung' === $p['ebay_text'] );
pruefe( 'Standard Partner-ID', 'rattenhilfe-21' === $p['affiliate_tag'] && 'https://www.amazon.de/?tag=rattenhilfe-21' === $p['amazon_url'] );
pruefe( 'Standard Satz', 'Nur, wenn Du ohnehin bestellst, und für Dich kostet es nichts extra' === $p['affiliate_nach'] );
echo "\n" . ( $fehler ? "$fehler Fehler\n" : "Alles in Ordnung\n" );
exit( $fehler ? 1 : 0 );
