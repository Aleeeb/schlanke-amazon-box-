<?php
// Test: gezieltes Leeren des Cloudflare-Caches. Aufruf: php test-cloudflare.php
define( 'ABSPATH', '/' );
$GLOBALS['gesendet'] = array(); $GLOBALS['haken'] = array();
function add_action( $h, $f ) { $GLOBALS['haken'][ $h ][] = $f; }
function get_option( $n, $d = false ) { return 'tierhilfe_cf' === $n ? array( 'zone' => 'abc', 'token' => 't' ) : ( 'page_for_posts' === $n ? 0 : $d ); }
function update_option() {}
function wp_remote_post( $u, $a ) { $GLOBALS['gesendet'][] = json_decode( $a['body'], true ); return array(); }
function wp_json_encode( $x ) { return json_encode( $x ); }
function wp_remote_retrieve_body() { return '{"success":true}'; }
function is_wp_error() { return false; }
function apply_filters( $h, $x ) { return $x; }
function get_permalink( $p ) { return 'https://x.test/' . ( is_object( $p ) ? $p->slug : $p ) . '/'; }
function home_url() { return 'https://x.test/'; }
function get_feed_link() { return 'https://x.test/feed/'; }
function get_author_posts_url() { return 'https://x.test/author/a/'; }
function get_post_type_archive_link() { return false; }
function get_object_taxonomies() { return array( 'category' ); }
function is_taxonomy_viewable() { return true; }
function is_post_type_viewable() { return true; }
function get_the_terms() { return array( 'k' ); }
function get_term_link( $t ) { return "https://x.test/category/$t/"; }
require dirname( __DIR__ ) . '/tierhilfe/inc/cloudflare.php';
$fehler = 0;
function pruefe( $ok, $was ) { global $fehler; if ( ! $ok ) { $fehler++; echo "FEHLT: $was\n"; } }
function lauf() { $GLOBALS['gesendet'] = array(); tierhilfe_cf_ausfuehren(); unset( $GLOBALS['tierhilfe_cf_alles'], $GLOBALS['tierhilfe_cf_adressen'] ); return $GLOBALS['gesendet']; }
$b = (object) array( 'slug' => 'artikel', 'post_type' => 'post', 'post_status' => 'publish', 'post_author' => 1 );
tierhilfe_cf_bei_beitrag( 'publish', 'publish', $b ); $g = lauf();
pruefe( 1 === count( $g ) && isset( $g[0]['files'] ) && in_array( 'https://x.test/artikel/', $g[0]['files'], true ) && in_array( 'https://x.test/category/k/', $g[0]['files'], true ) && 5 === count( $g[0]['files'] ), 'Artikel: nur betroffene Adressen' );
tierhilfe_cf_bei_beitrag( 'draft', 'draft', $b ); pruefe( array() === lauf(), 'Entwurf leert nichts' );
tierhilfe_cf_bei_kommentar( 'approved', 'hold', (object) array( 'comment_post_ID' => 7 ) ); $g = lauf();
pruefe( array( 'https://x.test/7/' ) === $g[0]['files'], 'Kommentar: nur seine Seite' );
tierhilfe_cf_bei_einstellung( 'widget_text' ); tierhilfe_cf_bei_beitrag( 'publish', 'publish', $b ); $g = lauf();
pruefe( ! empty( $g[0]['purge_everything'] ) && 1 === count( $g ), 'Widget: alles' );
tierhilfe_cf_bei_update( null, array( 'type' => 'translation' ) ); pruefe( array() === lauf(), 'Übersetzungen leeren nichts' );
tierhilfe_cf_vormerken( array_map( 'strval', range( 1, 65 ) ) ); $g = lauf(); pruefe( 3 === count( $g ), '30er-Pakete' );
echo $fehler ? "$fehler Fehler\n" : "Alles in Ordnung\n";
