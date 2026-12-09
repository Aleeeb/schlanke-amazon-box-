<?php
// Offline-Test Schlusskarte (0.12.0): php seo/tests/test-schlusskarte.php
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['host']   = 'rattenhilfe.net';
$GLOBALS['locale'] = 'de_DE';
$GLOBALS['opt']    = array();
$GLOBALS['offen']  = true;
function add_filter( ...$a ) {}
function add_action( ...$a ) {}
function add_shortcode( ...$a ) {}
function apply_filters( $n, $v ) { return $v; }
function get_locale() { return $GLOBALS['locale']; }
function home_url( $p = '/' ) { return 'https://' . $GLOBALS['host'] . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function get_bloginfo( $k ) { return 'Testseite'; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function get_users( $a ) { return array( (object) array( 'display_name' => 'A' ) ); }
function sanitize_key( $s ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $s ) ); }
function esc_url_raw( $u ) { return trim( $u ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s, $p = null ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function is_singular( $t = null ) { return true; }
function get_post( $id = null ) { return (object) array( 'post_type' => 'post', 'post_parent' => 0, 'post_name' => 'x' ); }
function in_the_loop() { return true; }
function is_main_query() { return true; }
function comments_open() { return $GLOBALS['offen']; }
function get_permalink() { return 'https://rattenhilfe.net/artikel/test/'; }
function get_the_title() { return 'Ratten & Mäuse'; }
function get_the_post_thumbnail_url( $a, $b ) { return 'https://rattenhilfe.net/bild.webp'; }
require dirname( __DIR__ ) . '/1ab-seo/inc/profil.php';
require dirname( __DIR__ ) . '/1ab-seo/inc/frontend.php';
$fehler = 0;
function pruefe( $n, $ok ) { global $fehler; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $n . "\n"; if ( ! $ok ) { $fehler++; } }

$h = ab_seo_schlusskarte( '<p>Text</p>' );
pruefe( 'Rattenhilfe: Karte da, nach dem Text', 0 === strpos( $h, '<p>Text</p><section class="ab-dank"' ) );
pruefe( 'Fett bis zum Doppelpunkt', false !== strpos( $h, '<strong>Achtsamer Konsum:</strong> Kaufe' ) );
pruefe( 'Frage und Kommentar-Knopf', false !== strpos( $h, 'Hat Dir dieser Artikel weitergeholfen?' ) && false !== strpos( $h, 'href="#respond"' ) );
pruefe( 'Kein „ich“/„wir“ im Text', ! preg_match( '/\b(ich|wir|mich|uns)\b/i', strip_tags( $h ) ) );
pruefe( 'Vier Teilen-Knöpfe', 4 === substr_count( $h, 'ab-dank__knopf--leicht' ) );
pruefe( 'Titel im Link kodiert', false !== strpos( $h, 'Ratten%20%26%20M%C3%A4use' ) );
pruefe( 'Pinterest mit Bild', false !== strpos( $h, 'media=https%3A%2F%2Frattenhilfe.net%2Fbild.webp' ) );
pruefe( 'Schlusssatz', false !== strpos( $h, 'Schön, dass es Dich gibt!' ) );
pruefe( 'Keine zweite Karte bei handgebauter', '<section class="sh-danke">x</section>' === ab_seo_schlusskarte( '<section class="sh-danke">x</section>' ) );
$GLOBALS['offen'] = false;
pruefe( 'Kommentare zu: kein Kommentar-Knopf', false === strpos( ab_seo_schlusskarte( '' ), '#respond' ) );
$GLOBALS['host'] = 'ayuda-babosas.com'; $GLOBALS['locale'] = 'es_ES';
// Profil ist statisch zwischengespeichert, darum hier die Vorlage direkt prüfen.
pruefe( 'Andere Seiten: Vorlage ohne Frage (keine Karte)', '' === ab_seo_profil_vorlage_neutral()['dank_frage'] );
pruefe( 'Englische Vorlage Rathelp', 'Did this article help you?' === ab_seo_profil_vorlage_rattenhilfe( false )['dank_frage'] );
echo $fehler ? "\n$fehler Fehler\n" : "\nAlles in Ordnung\n";
exit( $fehler ? 1 : 0 );
