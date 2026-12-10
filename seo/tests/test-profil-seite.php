<?php
// Offline-Test einstellbares Profil (0.11.0): php seo/tests/test-profil-seite.php [host] [locale]
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['host']   = $argv[1] ?? 'ayuda-babosas.com';
$GLOBALS['locale'] = $argv[2] ?? 'es_ES';
$GLOBALS['opt']    = array();
function add_filter( ...$a ) {}
function apply_filters( $n, $v ) { return $v; }
function get_locale() { return $GLOBALS['locale']; }
function home_url( $p = '/' ) { return 'https://' . $GLOBALS['host'] . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; }
function delete_option( $k ) { unset( $GLOBALS['opt'][ $k ] ); }
function delete_transient( $k ) {}
function get_bloginfo( $k ) { return 'name' === $k ? 'Ayuda-Babosas.com' : 'Proteger las plantas sin veneno'; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function get_users( $a ) { return array( (object) array( 'display_name' => 'Alexander Böckmann' ) ); }
function sanitize_key( $s ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $s ) ); }
function esc_url_raw( $u ) { return trim( $u ); }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( $s ) ); }
function wp_unslash( $s ) { return $s; }
require dirname( __DIR__ ) . '/1ab-seo/inc/profil.php';
require dirname( __DIR__ ) . '/1ab-seo/inc/profil-seite.php';
$fehler = 0;
function pruefe( $n, $ok ) { global $fehler; echo ( $ok ? 'OK   ' : 'FEHLER ' ) . $n . "\n"; if ( ! $ok ) { $fehler++; } }

$p = ab_seo_profil_vorlage();
pruefe( 'Ayuda: neutrale Vorlage, Name aus WordPress', 'Ayuda-Babosas.com' === $p['name'] && 'es' === $p['sprache'] );
pruefe( 'Ayuda: nichts von Rattenhilfe', false === strpos( json_encode( $p ), 'atten' ) && false === strpos( json_encode( $p ), 'Rathelp' ) );
pruefe( 'Ayuda: spanische Knöpfe', 'Donar' === $p['spenden'] && 'Inicio' === $p['menue_start'] );
pruefe( 'Ayuda: keine Organisationen, keine Partner-ID', array() === $p['orgs'] && '' === $p['affiliate_tag'] );

// Formular speichern.
$_POST['ab_profil'] = array(
	'autor_text'    => 'Alexander ayuda a proteger las plantas sin veneno.',
	'affiliate_tag' => 'ayudababosas-21',
	'orgs'          => "seo | SEO/BirdLife | Aves y naturaleza | https://seo.org/socio | https://seo.org/dona | 123\nmala | \n | sin clave",
	'fuss_werte'    => "Sin veneno\n\nCon respeto",
	'schwester'     => 'https://slughelp.com/',
	'schwester_sprache' => 'EN!',
	'name'          => '',
);
$GLOBALS['opt']['ab_seo_ebay_text'] = 'alt';
ab_seo_profil_speichern_formular();
$o = get_option( 'ab_seo_profil' );
pruefe( 'Leere Felder werden nicht gespeichert', ! isset( $o['name'] ) );
pruefe( 'Organisation gelesen, ungültige Zeilen weg', array( 'seo' ) === array_keys( $o['orgs'] ) && '123' === $o['orgs']['seo'][4] );
pruefe( 'Werte als Liste ohne Leerzeilen', array( 'Sin veneno', 'Con respeto' ) === $o['fuss_werte'] );
pruefe( 'Sprachkürzel bereinigt', 'en' === $o['schwester_sprache'] );
pruefe( 'Alte Einzeloption entfernt', false === get_option( 'ab_seo_ebay_text' ) );
pruefe( 'Profil fertig markiert', (bool) get_option( 'ab_seo_profil_fertig' ) );
pruefe( 'Orgs als Text zurück', 0 === strpos( ab_seo_profil_orgs_text( $o['orgs'] ), 'seo | SEO/BirdLife | Aves' ) );
$p2 = ab_seo_profil();
pruefe( 'Profil: Einträge gelten, Amazon Spanien', 'https://www.amazon.es/?tag=ayudababosas-21' === $p2['amazon_url'] && 0 === strpos( $p2['autor_text'], 'Alexander ayuda' ) && 'Ayuda-Babosas.com' === $p2['name'] );
pruefe( 'Trennzeichen Standard |', '|' === ab_seo_trenner() );
$GLOBALS['opt']['ab_seo_trenner'] = '-';
pruefe( 'Trennzeichen aus Yoast-Umzug', '-' === ab_seo_trenner() );
$GLOBALS['opt']['ab_seo_profil']['trenner'] = '|';
pruefe( 'Trennzeichen aus dem Profil hat Vorrang', '|' === ab_seo_trenner() );
echo "\n" . ( $fehler ? "$fehler Fehler\n" : "Alles in Ordnung\n" );
exit( $fehler ? 1 : 0 );
