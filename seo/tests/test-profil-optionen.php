<?php
// Offline-Test: Optionen überschreiben die Standardwerte des Profils. php seo/tests/test-profil-optionen.php
$GLOBALS['opt'] = array( 'ab_seo_amazon_text' => 'Mein Text', 'ab_seo_amazon_tag' => 'xyz-21', 'ab_seo_affiliate_nach' => 'Mein Satz' );
function add_filter( ...$a ) {}
function apply_filters( $n, $v ) { return $v; }
function get_locale() { return 'de_DE'; }
function home_url( $p = '/' ) { return 'https://rattenhilfe.net' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__ ) . '/1ab-seo/inc/profil.php';
$p  = ab_seo_profil();
$ok = 'Mein Text' === $p['amazon_text'] && 'xyz-21' === $p['affiliate_tag'] && 'https://www.amazon.de/?tag=xyz-21' === $p['amazon_url'] && 'Mein Satz' === $p['affiliate_nach'] && 'eBay-Link zur Unterstützung' === $p['ebay_text'];
echo ( $ok ? "OK   Optionen überschreiben Standard\n\nAlles in Ordnung\n" : "FEHLER Optionen\n" );
exit( $ok ? 0 : 1 );
