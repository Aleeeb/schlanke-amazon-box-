<?php
// Offline-Test Yoast-Umzug: php seo/tests/test-umzug.php
define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_CONTENT_DIR', sys_get_temp_dir() );
class WP_Post { public $ID; public $post_title; public $post_excerpt = ''; public $post_content = ''; public $post_parent = 0; public $post_type = 'post'; public $post_author = 1; public $post_name = ''; public function __construct( $a ) { foreach ( $a as $k => $v ) { $this->$k = $v; } } }
class WP_Term { public $term_id; public $name; public $description = ''; public $taxonomy = 'category'; public function __construct( $a ) { foreach ( $a as $k => $v ) { $this->$k = $v; } } }
$GLOBALS['opt'] = array();
$GLOBALS['pm']  = array();
$GLOBALS['tm']  = array();
$GLOBALS['um']  = array();
$GLOBALS['posts'] = array();
$GLOBALS['terms'] = array();
function add_action( ...$a ) {} function add_filter( ...$a ) {}
function apply_filters( $n, $v ) { return $v; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opt'] ) ? $GLOBALS['opt'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opt'][ $k ] ); }
function get_post_meta( $i, $k, $s = false ) { return $GLOBALS['pm'][ $i ][ $k ] ?? ''; }
function update_post_meta( $i, $k, $v ) { $GLOBALS['pm'][ $i ][ $k ] = $v; }
function delete_post_meta( $i, $k ) { unset( $GLOBALS['pm'][ $i ][ $k ] ); }
function get_term_meta( $i, $k, $s = false ) { return $GLOBALS['tm'][ $i ][ $k ] ?? ''; }
function update_term_meta( $i, $k, $v ) { $GLOBALS['tm'][ $i ][ $k ] = $v; }
function delete_term_meta( $i, $k ) { unset( $GLOBALS['tm'][ $i ][ $k ] ); }
function get_user_meta( $i, $k, $s = false ) { return $GLOBALS['um'][ $i ][ $k ] ?? ''; }
function get_users( $a ) { return array( (object) array( 'ID' => 1, 'display_name' => 'Alexander' ) ); }
function get_post( $i ) { return $GLOBALS['posts'][ $i ] ?? null; }
function get_term( $i, $t = '' ) { return $GLOBALS['terms'][ $i ] ?? null; }
function is_wp_error( $x ) { return false; }
function get_the_title( $p ) { $p = is_object( $p ) ? $p : get_post( $p ); return $p ? $p->post_title : ''; }
function get_the_category( $i ) { return array( $GLOBALS['terms'][10] ); }
function get_bloginfo( $k ) { return 'name' === $k ? 'Ayuda Babosas' : 'Ayuda sin veneno'; }
function wp_date( $f, $t = null ) { return date( $f, $t ?? 1765238400 ); }
function get_the_date( $f, $p ) { return '01.01.2026'; }
function get_the_modified_date( $f, $p ) { return '02.01.2026'; }
function get_the_author_meta( $f, $u ) { return 'Alexander'; }
function get_post_type_object( $t ) { return (object) array( 'labels' => (object) array( 'singular_name' => 'Entrada' ) ); }
function wp_trim_words( $t, $n, $m ) { return implode( ' ', array_slice( explode( ' ', $t ), 0, $n ) ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function strip_shortcodes( $s ) { return $s; }
function esc_url_raw( $u ) { return trim( $u ); }
function absint( $v ) { return abs( (int) $v ); }
function attachment_url_to_postid( $u ) { return 'https://x.test/bild.jpg' === $u ? 77 : 0; }
function wp_get_attachment_url( $i ) { return 'https://x.test/b' . $i . '.jpg'; }
function get_taxonomy( $t ) { return (object) array( 'labels' => (object) array( 'singular_name' => 'Kategorie' ) ); }
function get_edit_term_link( $i, $t ) { return '#'; }
function get_taxonomies( $a, $o ) { return array( 'category', 'post_tag' ); }
function get_post_types( $a, $o ) { return array( 'post', 'page', 'attachment' ); }
function get_permalink( $p ) { return 'https://x.test/' . $p->post_name . '/'; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_stylesheet_directory() { return sys_get_temp_dir() . '/abseo-theme'; }
function get_template_directory() { return sys_get_temp_dir() . '/abseo-theme'; }
function delete_transient( $k ) {}
class FakeDB { public $postmeta = 'pm'; public $posts = 'p'; public function prepare( $q, $a ) { return $q; } public function get_results( $q ) { $out = array(); foreach ( $GLOBALS['pm'] as $id => $m ) { foreach ( $m as $k => $v ) { if ( 0 === strpos( $k, '_yoast' ) && ( false === strpos( $q, "= '_yoast_wpseo_redirect'" ) || '_yoast_wpseo_redirect' === $k ) ) { $out[] = (object) array( 'post_id' => $id, 'meta_key' => $k, 'meta_value' => $v ); } } } return $out; } }
$GLOBALS['wpdb'] = new FakeDB();
require dirname( __DIR__ ) . '/1ab-seo/inc/weiterleitungen.php';
require dirname( __DIR__ ) . '/1ab-seo/inc/umzug.php';

@mkdir( sys_get_temp_dir() . '/abseo-theme' );
file_put_contents( sys_get_temp_dir() . '/abseo-theme/header.php', '<?php if ( function_exists( "yoast_breadcrumb" ) ) yoast_breadcrumb( "<p>", "</p>" ); ?>' );

// Testdaten.
$GLOBALS['terms'][10] = new WP_Term( array( 'term_id' => 10, 'name' => 'Remedios' ) );
$GLOBALS['terms'][11] = new WP_Term( array( 'term_id' => 11, 'name' => 'Cerveza', 'description' => 'Trampas de cerveza' ) );
$GLOBALS['posts'][1] = new WP_Post( array( 'ID' => 1, 'post_title' => 'Trampa de cerveza', 'post_name' => 'trampa', 'post_excerpt' => 'Así funciona.' ) );
$GLOBALS['posts'][2] = new WP_Post( array( 'ID' => 2, 'post_title' => 'Ceniza', 'post_name' => 'ceniza' ) );
$GLOBALS['posts'][3] = new WP_Post( array( 'ID' => 3, 'post_title' => 'Vieja', 'post_name' => 'vieja' ) );
$GLOBALS['pm'][1] = array(
	'_yoast_wpseo_title' => '%%title%% %%page%% %%sep%% %%sitename%%',
	'_yoast_wpseo_metadesc' => 'Todo sobre %%title%%: %%excerpt%%',
	'_yoast_wpseo_focuskw' => 'trampa de cerveza',
	'_yoast_wpseo_keywordsynonyms' => '["cerveza babosas, trampa babosas","otra syn"]',
	'_yoast_wpseo_focuskeywords' => '[{"keyword":"babosas cerveza","score":50}]',
	'_yoast_wpseo_meta-robots-noindex' => '2',
	'_yoast_wpseo_meta-robots-adv' => 'noarchive,none',
	'_yoast_wpseo_opengraph-image' => 'https://x.test/bild.jpg',
	'_yoast_wpseo_primary_category' => '11',
	'_yoast_wpseo_is_cornerstone' => '1',
);
$GLOBALS['pm'][2] = array(
	'_yoast_wpseo_title' => 'Ceniza contra babosas %%sep%% %%primary_category%%',
	'_yoast_wpseo_meta-robots-noindex' => '1',
	'_yoast_wpseo_canonical' => 'https://x.test/otra/',
	'_yoast_wpseo_opengraph-image-id' => '0',
	'_yoast_wpseo_twitter-image-id' => '0',
	'_ab_seo_titel' => 'Mi propio título',
);
$GLOBALS['pm'][3] = array( '_yoast_wpseo_redirect' => 'https://x.test/nueva/' );
$GLOBALS['opt']['wpseo_titles'] = array(
	'separator' => 'sc-dash', 'website_name' => 'Ayuda-Babosas', 'title-home-wpseo' => '%%sitename%% %%sep%% %%sitedesc%%',
	'metadesc-home-wpseo' => 'Ayuda contra babosas sin veneno.', 'company_or_person' => 'company', 'company_name' => 'Ayuda-Babosas', 'company_logo_id' => 5,
	'disable-author' => true, 'noindex-tax-post_tag' => true, 'disable-attachment' => true, 'title-post' => '%%title%% %%sep%% %%sitename%%', 'breadcrumbs-enable' => true,
);
$GLOBALS['opt']['wpseo'] = array( 'googleverify' => 'abc123', 'enable_xml_sitemap' => true );
$GLOBALS['opt']['wpseo_social'] = array( 'facebook_site' => 'https://facebook.com/ayuda', 'twitter_site' => 'ayuda', 'other_social_urls' => array( 'https://www.pinterest.es/ayuda/' ), 'og_default_image_id' => 9 );
$GLOBALS['opt']['wpseo_taxonomy_meta'] = array( 'category' => array( 11 => array( 'wpseo_title' => '%%term_title%% %%sep%% %%sitename%%', 'wpseo_desc' => 'Sobre %%term_title%%', 'wpseo_noindex' => 'noindex' ) ) );
$GLOBALS['opt']['wpseo-premium-redirects-base'] = array( array( 'origin' => 'alt-seite', 'url' => 'neue-seite', 'type' => 301, 'format' => 'plain' ), array( 'origin' => '^/foo/(.*)', 'url' => '/bar/$1', 'type' => 301, 'format' => 'regex' ) );
$GLOBALS['opt']['ab_seo_social'] = "YouTube|https://youtube.com/x";
$GLOBALS['um'][1] = array( 'wpseo_metadesc' => 'Autor', 'instagram' => 'https://instagram.com/a' );

$fehler = 0;
function pruefe( $n, $ok ) { global $fehler; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $n . "\n"; if ( ! $ok ) $fehler++; }

pruefe( 'Platzhalter: Titel', ab_seo_umzug_vars( '%%title%% %%page%% %%sep%% %%sitename%%', get_post( 1 ) ) === 'Trampa de cerveza - Ayuda Babosas' );
pruefe( 'Platzhalter: Hauptkategorie', ab_seo_umzug_vars( '%%title%% %%sep%% %%primary_category%%', get_post( 1 ) ) === 'Trampa de cerveza - Cerveza' );
pruefe( 'Platzhalter: leere Teile ohne doppelte Trenner', ab_seo_umzug_vars( '%%title%% %%sep%% %%unbekannt%% %%sep%% %%sitename%%', get_post( 2 ) ) === 'Ceniza - Ayuda Babosas' );

$b = ab_seo_umzug_bestand();
$p1 = $b['beitraege'][1];
pruefe( 'Beitrag 1: Titel wie automatisch = gleich', 'gleich' === $p1['titel']['status'] );
pruefe( 'Beitrag 1: Beschreibung aufgelöst', 'Todo sobre Trampa de cerveza: Así funciona.' === $p1['beschr']['neu'] && 'neu' === $p1['beschr']['status'] );
pruefe( 'Beitrag 1: Synonyme erste Gruppe', 'cerveza babosas, trampa babosas' === $p1['synonyme']['neu'] );
pruefe( 'Beitrag 1: weitere Keywords mit Synonym', 'babosas cerveza: otra syn' === $p1['zusatz']['neu'] );
pruefe( 'Beitrag 1: noindex=2 nicht übernommen', ! isset( $p1['noindex'] ) );
pruefe( 'Beitrag 1: Robots nur gültige Werte', 'noarchive' === $p1['robots']['neu'] );
pruefe( 'Beitrag 1: Bild aus Adresse', '77' === $p1['og_bild']['neu'] );
pruefe( 'Beitrag 1: Hauptkategorie, Eckpfeiler', '11' === $p1['haupt']['neu'] && '1' === $p1['eckpfeiler']['neu'] );
$p2 = $b['beitraege'][2];
pruefe( 'Beitrag 2: eigener 1AB-Titel = belegt', 'belegt' === $p2['titel']['status'] );
pruefe( 'Beitrag 2: noindex, canonical', '1' === $p2['noindex']['neu'] && 'https://x.test/otra/' === $p2['canonical']['neu'] );
pruefe( 'Bild-ID 0 wird ignoriert', ! isset( $p2['og_bild'] ) && ! isset( $p2['tw_bild'] ) );
pruefe( 'Term: Titel aufgelöst, noindex', 'Cerveza - Ayuda Babosas' === $b['terme'][11]['felder']['titel']['neu'] && '1' === $b['terme'][11]['felder']['noindex']['neu'] );
$w = array(); foreach ( $b['website'] as $e ) { $w[ $e['label'] ] = $e; }
pruefe( 'Website: Startseitentitel aufgelöst', 'Ayuda Babosas - Ayuda sin veneno' === $w['Titel der Startseite']['wert'] );
pruefe( 'Website: Bestätigungscode', array( 'google' => 'abc123' ) === $w['Bestätigungscodes (Search Console usw.)']['wert'] );
pruefe( 'Website: Social ergänzt, alte bleiben', false !== strpos( $w['Social-Profile (3)']['wert'], 'YouTube|' ) && false !== strpos( $w['Social-Profile (3)']['wert'], 'X|https://x.com/ayuda' ) );
pruefe( 'Website: Archive', array( 'autor' => 'aus', 'tax-post_tag' => 'noindex', 'typ-attachment' => 'noindex' ) === array_intersect_key( $w['Archive und Inhaltstypen']['wert'], array( 'autor' => 1, 'tax-post_tag' => 1, 'typ-attachment' => 1 ) ) || array( 'autor' => 'aus', 'tax-post_tag' => 'noindex' ) === $w['Archive und Inhaltstypen']['wert'] );
pruefe( 'Website: Standardbild', '9' === $w['Standardbild zum Teilen']['wert'] );
pruefe( 'Weiterleitungen: Premium mit Schrägstrich, Regex aussortiert, je Beitrag', '/neue-seite' === $b['weiter']['neu']['/alt-seite/'] && 1 === count( $b['weiter']['regex'] ) && 'https://x.test/nueva/' === $b['weiter']['neu']['/vieja/'] );
pruefe( 'Autoren erkannt', 1 === count( $b['autoren'] ) );
pruefe( 'Brotkrumen im Theme gefunden', 1 === count( $b['krumen'] ) );

$a = ab_seo_umzug_ausfuehren( false );
pruefe( 'Übernahme: Beschreibung geschrieben', 'Todo sobre Trampa de cerveza: Así funciona.' === get_post_meta( 1, '_ab_seo_beschr' ) );
pruefe( 'Übernahme: automatischer Titel nicht eingefroren', '' === get_post_meta( 1, '_ab_seo_titel' ) );
pruefe( 'Übernahme: belegter Titel bleibt', 'Mi propio título' === get_post_meta( 2, '_ab_seo_titel' ) );
pruefe( 'Übernahme: Term-Titel', 'Cerveza - Ayuda Babosas' === get_term_meta( 11, '_ab_seo_titel' ) );
pruefe( 'Übernahme: Optionen', 'Ayuda-Babosas' === get_option( 'ab_seo_name' ) && '0' === get_option( 'wp_attachment_pages_enabled' ) );
pruefe( 'Übernahme: Weiterleitungen angehängt', false !== strpos( get_option( 'ab_seo_weiterleitungen' ), '/alt-seite/ → /neue-seite' ) && 2 === count( ab_seo_wl_liste() ) );
pruefe( 'Yoast-Daten unverändert', '%%title%% %%page%% %%sep%% %%sitename%%' === get_post_meta( 1, '_yoast_wpseo_title' ) );
$b2 = ab_seo_umzug_bestand();
pruefe( 'Zweiter Lauf: nichts mehr neu', 0 === array_sum( array_column( $b2['zaehler'], 'neu' ) ) );
$a2 = ab_seo_umzug_ausfuehren( true );
pruefe( 'Überschreiben: belegter Titel ersetzt', 'Ceniza contra babosas - Remedios' === get_post_meta( 2, '_ab_seo_titel' ) );
ab_seo_umzug_zurueck();
pruefe( 'Rückgängig: Titel wieder eigener', 'Mi propio título' === get_post_meta( 2, '_ab_seo_titel' ) );
echo "\nZählung erster Lauf: " . json_encode( $a ) . "\n";
array_map( 'unlink', glob( sys_get_temp_dir() . '/abseo-theme/*' ) ); rmdir( sys_get_temp_dir() . '/abseo-theme' );
exit( $fehler ? 1 : 0 );
