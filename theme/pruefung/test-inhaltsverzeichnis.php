<?php
/**
 * Tierhilfe – Test ohne WordPress für das Inhaltsverzeichnis (inc/inhaltsverzeichnis.php): Sprungmarken wie beim Plugin „Table of Contents
 * Plus“ (echte Überschriften von ayuda-babosas.com), Verschachtelung und Nummern, Einfügen vor der ersten Überschrift, [no_toc],
 * Mindestzahl, Plugin-Doppel, doppelte Überschriften.
 *
 * Aufruf im Repo:  php theme/pruefung/test-inhaltsverzeichnis.php
 * Ende mit Code 1, wenn etwas nicht stimmt. Nicht Teil des Theme-ZIPs.
 *
 * @package Tierhilfe
 */

// phpcs:disable -- Werkzeug für die Kommandozeile, keine Theme-Datei.
define( 'ABSPATH', __DIR__ );

$GLOBALS['t'] = array( 'werte' => array( 'toc_aktiv' => true, 'toc_seiten' => true, 'toc_min' => 4, 'toc_ebenen' => '3', 'toc_titel' => '' ), 'seite' => false, 'typ' => 'post' );
function tierhilfe_wert( $k ) { return $GLOBALS['t']['werte'][ $k ] ?? ''; }
function add_filter() {}
function add_action() {}
function add_shortcode() {}
function is_admin() { return false; }
function is_feed() { return false; }
function is_singular( $t = '' ) { return '' === $t || $GLOBALS['t']['typ'] === $t; }
function is_front_page() { return false; }
function is_home() { return false; }
function esc_attr__( $s ) { return $s; }
function is_main_query() { return true; }
function in_the_loop() { return true; }
function post_password_required() { return false; }
function is_page() { return 'page' === $GLOBALS['t']['typ']; }
function is_active_widget() { return false; }
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_list_pluck( $l, $k ) { return array_column( $l, $k ); }
function remove_accents( $s ) { return strtr( $s, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N' ) ); }
class WP_Widget { public function __construct() {} }
function register_widget() {}
require dirname( __DIR__ ) . '/tierhilfe/inc/inhaltsverzeichnis.php';

$fehler = 0;
$zeile  = function ( $ok, $text ) use ( &$fehler ) {
	echo ( $ok ? '  ok    ' : '  FEHLER ' ) . $text . "\n";
	if ( ! $ok ) {
		++$fehler;
	}
};

echo "Sprungmarken wie beim Plugin (echte Überschriften von ayuda-babosas.com)\n";
$paare = array(
	'¿Cómo puedes hacer una campana de jardín tú mismo?' => 'Como_puedes_hacer_una_campana_de_jardin_tu_mismo',
	'Desventajas de las campanas de jardín.'            => 'Desventajas_de_las_campanas_de_jardin',
	'La babosa común (Arion ater)'                      => 'La_babosa_comun_Arion_ater',
	'Cabello humano y lana | Prueba de campo'           => 'Cabello_humano_y_lana_Prueba_de_campo',
	'¿Puede la lana/cabello utilizarse contra las babosas y caracoles?' => 'Puede_la_lanacabello_utilizarse_contra_las_babosas_y_caracoles',
	'Fosfato de hierro (III)'                           => 'Fosfato_de_hierro_III',
	'Tijeras y palas: ¿Una muerte rápida y «humana»?'   => 'Tijeras_y_palas_Una_muerte_rapida_y_humana',
	'Prueba de valla de caracol nro. 1: borde de 90°'   => 'Prueba_de_valla_de_caracol_nro_1_borde_de_90',
	'Apoya a Ayuda-babosas'                             => 'Apoya_a_Ayuda-babosas',
	'Muerte de babosas y caracoles benéficos/nativos'   => 'Muerte_de_babosas_y_caracoles_beneficosnativos',
	'Vallas antibabosas &#8211; Efecto garantizado' => 'Vallas_antibabosas_8211_Efecto_garantizado',
	'Conclusión'                                        => 'Conclusion',
);
foreach ( $paare as $text => $soll ) {
	$b = array();
	$ist = tierhilfe_toc_sprungmarke( $text, $b );
	$zeile( $ist === $soll, $text . ' → ' . $ist . ( $ist === $soll ? '' : ' (erwartet ' . $soll . ')' ) );
}
$b = array();
$zeile( 'Sigue_leyendo' === tierhilfe_toc_sprungmarke( 'Sigue leyendo', $b ) && 'Sigue_leyendo_2' === tierhilfe_toc_sprungmarke( 'Sigue leyendo', $b ), 'Doppelte Überschrift bekommt _2' );

echo "Einfügen und Aufbau\n";
$text = '<p>Einleitung</p><h2>Erste <em>Frage</em>?</h2><p>a</p><h3>Unter A</h3><h3>Unter B</h3><h2 id="eigen">Zweite</h2><h4>Tief</h4><h2>Dritte</h2><p>Ende</p>';
$aus  = tierhilfe_toc_inhalt( $text );
$zeile( 1 === substr_count( $aus, 'id="th-toc"' ), 'Genau ein Verzeichnis' );
$zeile( strpos( $aus, 'id="th-toc"' ) > strpos( $aus, 'Einleitung' ) && strpos( $aus, 'id="th-toc"' ) < strpos( $aus, '<h2 id="Erste_Frage">' ), 'Vor der ersten Überschrift, nach der Einleitung' );
$zeile( false !== strpos( $aus, '<h2 id="Erste_Frage">' ) && false !== strpos( $aus, '<h2 id="eigen">' ), 'Sprungmarken an den Überschriften, vorhandene bleibt' );
$zeile( false !== strpos( $aus, '<span class="th-toc__nr">1</span> Erste Frage?' ) && false !== strpos( $aus, '<span class="th-toc__nr">1.2</span> Unter B' ) && false !== strpos( $aus, '<span class="th-toc__nr">3</span> Dritte' ), 'Nummern 1, 1.2, 3' );
$zeile( false === strpos( $aus, '>Tief<' ) || false === strpos( $aus, 'href="#Tief"' ), 'h4 nicht im Verzeichnis (Standard h2 bis h3)' );
$zeile( substr_count( $aus, '<ol' ) === substr_count( $aus, '</ol>' ) && substr_count( $aus, '<li>' ) === substr_count( $aus, '</li>' ), 'Listen sauber geschlossen' );
$zeile( false !== strpos( $aus, 'role="navigation"' ) && false !== strpos( $aus, 'data-nosnippet' ) && false !== strpos( $aus, '<details open>' ), 'Navigation, data-nosnippet, aufklappbar' );

echo "Bedingungen\n";
$wenig = '<h2>A</h2><p>x</p><h2>B</h2><h2>C</h2>';
$zeile( false === strpos( tierhilfe_toc_inhalt( $wenig ), 'th-toc' ) && false === strpos( tierhilfe_toc_inhalt( $wenig ), 'th-toc' ), 'Unter der Mindestzahl (4): kein Verzeichnis' );
$zeile( false === strpos( tierhilfe_toc_inhalt( $wenig ), '<!--th-toc-->' ), 'Kein Markierungsrest' );
tierhilfe_toc_aus( true );
$zeile( false === strpos( tierhilfe_toc_inhalt( $text ), 'th-toc' ), '[no_toc]: kein Verzeichnis' );
tierhilfe_toc_aus( false );
$mitplugin = '<div id="toc_container">x</div>' . $text;
$zeile( $mitplugin === tierhilfe_toc_inhalt( $mitplugin ), 'Läuft das Plugin, bleibt der Text unberührt' );
$GLOBALS['t']['werte']['toc_aktiv'] = false;
$zeile( $text === tierhilfe_toc_inhalt( $text ), 'Ausgeschaltet: Text unberührt' );
$GLOBALS['t']['werte']['toc_aktiv'] = true;
$GLOBALS['t']['werte']['toc_ebenen'] = '4';
$zeile( false !== strpos( tierhilfe_toc_inhalt( $text ), 'href="#Tief"' ), 'Ebenen bis h4: h4 kommt dazu' );
$GLOBALS['t']['werte']['toc_ebenen'] = '3';
$GLOBALS['t']['typ'] = 'page';
$zeile( false !== strpos( tierhilfe_toc_inhalt( $text ), 'id="th-toc"' ), 'Seite: Verzeichnis (Einstellung „auch auf Seiten“ an)' );
$GLOBALS['t']['werte']['toc_seiten'] = false;
$zeile( $text === tierhilfe_toc_inhalt( $text ), 'Seite: kein Verzeichnis, wenn „auch auf Seiten“ aus ist' );
$GLOBALS['t']['typ'] = 'post';
$e = tierhilfe_toc_eintraege();
tierhilfe_toc_inhalt( $text );
$e = tierhilfe_toc_eintraege();
$zeile( 5 === count( $e ) && 'Erste Frage?' === $e[0]['text'], 'Einträge für das Widget bleiben abrufbar (5 Stück: 3 × h2, 2 × h3)' );

echo $fehler ? "\n$fehler Fehler.\n" : "\nAlles in Ordnung.\n";
exit( $fehler ? 1 : 0 );
