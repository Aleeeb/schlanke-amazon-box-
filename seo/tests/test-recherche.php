<?php
// Offline-Test des Recherche-Imports: php seo/tests/test-recherche.php
define( 'ABSPATH', __DIR__ . '/' );
function add_action( ...$a ) {}
function sanitize_text_field( $s ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_slash( $v ) { return $v; }
function home_url() { return 'https://www.beispiel.test'; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_post( $i ) { return 7 === $i ? (object) array( 'ID' => 7, 'post_type' => 'post', 'post_name' => 'ratten' ) : null; }
function get_post_meta( $i, $k ) { return $GLOBALS['m'][ $i ][ $k ] ?? ''; }
function update_post_meta( $i, $k, $v ) { $GLOBALS['m'][ $i ][ $k ] = $v; }
function update_option( $k, $v ) { $GLOBALS['o'][ $k ] = $v; }
require dirname( __DIR__ ) . '/1ab-seo/inc/recherche.php';
$f = 0;
function p( $n, $ok ) { global $f; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $n . "\n"; $f += $ok ? 0 : 1; }
$GLOBALS['m'][7]['_ab_seo_keyword'] = 'alt';
$a = array( 'id' => 7, 'slug' => 'ratten', 'keywords' => array( array( 'wort' => 'neu', 'haupt' => true, 'volumen' => 10 ), array( 'wort' => '<b>zwei</b>' ) ), 'faq' => array( array( 'frage' => 'F?', 'antwort' => '<script>x</script>A' ) ) );
$e = ab_seo_re_importieren( array( 'seite' => 'andere.test', 'artikel' => array( $a ) ), true );
p( 'fremde Seite abgelehnt', 0 === $e['ok'] && 'alt' === $GLOBALS['m'][7]['_ab_seo_keyword'] );
$e = ab_seo_re_importieren( array( 'seite' => 'beispiel.test', 'artikel' => array( array( 'id' => 7, 'slug' => 'falsch' ) ) ), true );
p( 'falscher Slug abgelehnt', 0 === $e['ok'] && 1 === count( $e['fehler'] ) );
$e = ab_seo_re_importieren( array( 'seite' => 'beispiel.test', 'artikel' => array( $a ) ), false );
p( 'ohne Haken bleiben Keywords', 1 === $e['ok'] && 'alt' === $GLOBALS['m'][7]['_ab_seo_keyword'] );
$e = ab_seo_re_importieren( array( 'seite' => 'beispiel.test', 'artikel' => array( $a ) ), true );
p( 'Keywords übernommen', 'neu' === $GLOBALS['m'][7]['_ab_seo_keyword'] && 'zwei' === $GLOBALS['m'][7]['_ab_seo_zusatz'] );
p( 'Sicherung angelegt', 'alt' === reset( $GLOBALS['o'] )[7]['kw'] );
p( 'HTML entfernt', false === strpos( $GLOBALS['m'][7]['_ab_seo_recherche']['faq'][0]['antwort'], '<' ) );
exit( $f ? 1 : 0 );
