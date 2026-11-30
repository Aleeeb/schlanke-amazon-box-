<?php
/**
 * Tierhilfe – Prüfskript für die harten Grenzen (läuft ohne WordPress, nur PHP-CLI).
 *
 * Aufruf im Repo:  php theme/pruefung/pruefe-theme.php
 * Prüft: CSS-Größe, JS-Größe, Inline-Variablen je Farbpaket, Kontraste aller Farbpakete (WCAG AA),
 * fremde Hosts und jQuery im Theme, Kopfkommentar jeder Datei, Vollständigkeit der Übersetzungen,
 * Gleichstand der Farbpakete in der Vorschau. Ende mit Code 1, wenn eine Grenze gerissen ist.
 * Nicht Teil des Theme-ZIPs.
 *
 * @package Tierhilfe
 */

// phpcs:disable -- Werkzeug für die Kommandozeile, keine Theme-Datei.
define( 'ABSPATH', __DIR__ );
$theme = dirname( __DIR__ ) . '/tierhilfe';

// Kleine Ersatzfunktionen für WordPress.
function __( $t ) { return $t; }
function sanitize_hex_color( $c ) { return preg_match( '/^#([a-f0-9]{3}){1,2}$/i', $c ) ? $c : null; }
function home_url() { return 'https://schneckenhilfe.de'; }
function wp_parse_url( $u, $k ) { return parse_url( $u, $k ); }
$GLOBALS['th_mods'] = array();
function get_theme_mod( $k, $d = false ) { return isset( $GLOBALS['th_mods'][ $k ] ) ? $GLOBALS['th_mods'][ $k ] : $d; }
function esc_url_raw( $u ) { return $u; }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_text_field( $v ) { return trim( strip_tags( $v ) ); }
function sanitize_textarea_field( $v ) { return trim( strip_tags( $v ) ); }
require $theme . '/inc/werte.php';

$fehler = 0;
$zeile  = function ( $ok, $text ) use ( &$fehler ) {
	if ( ! $ok ) { $fehler++; }
	echo ( $ok ? '  ok    ' : '  FEHLER ' ) . $text . "\n";
};

echo "Größen\n";
$css = filesize( $theme . '/style.css' );
$zeile( $css <= 30720, sprintf( 'style.css: %d Bytes (Grenze 30 720 = 30 KB)', $css ) );
$js = filesize( $theme . '/js/th-start.js' );
$zeile( $js <= 3072, sprintf( 'js/th-start.js (Frontend): %d Bytes (Grenze 3 072 = 3 KB)', $js ) );
$max_inline = 0;
foreach ( array_keys( tierhilfe_farbpakete() ) as $paket ) {
	$GLOBALS['th_mods'] = array( 'th_farbpaket' => $paket );
	$max_inline = max( $max_inline, strlen( tierhilfe_css_variablen() ) );
}
$zeile( $max_inline <= 2048, sprintf( 'Inline-CSS-Variablen: höchstens %d Bytes (Grenze 2 048)', $max_inline ) );
$zeile( count( tierhilfe_design_werte() ) >= 20 && count( tierhilfe_design_werte() ) <= 30, count( tierhilfe_design_werte() ) . ' Design-Werte (Ziel rund 25)' );

echo "Kontraste je Farbpaket (WCAG AA: Text 4,5 : 1)\n";
$lum = function ( $hex ) {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) { $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2]; }
	$k = array();
	foreach ( array( 0, 2, 4 ) as $i ) {
		$v   = hexdec( substr( $hex, $i, 2 ) ) / 255;
		$k[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
	}
	return 0.2126 * $k[0] + 0.7152 * $k[1] + 0.0722 * $k[2];
};
$mische = function ( $a, $b, $anteil ) { // Anteil von $a, wie color-mix(in srgb, a x%, b).
	$a = ltrim( $a, '#' ); $b = ltrim( $b, '#' ); $r = '#';
	foreach ( array( 0, 2, 4 ) as $i ) { $r .= sprintf( '%02x', round( hexdec( substr( $a, $i, 2 ) ) * $anteil + hexdec( substr( $b, $i, 2 ) ) * ( 1 - $anteil ) ) ); }
	return $r;
};
$kontrast = function ( $a, $b ) use ( $lum ) {
	$x = $lum( $a ); $y = $lum( $b );
	return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
};
$paare = array(
	array( 'farbe_text', 'farbe_hintergrund', 'Text auf Hintergrund' ),
	array( 'farbe_text', 'farbe_flaeche', 'Text auf Fläche' ),
	array( 'farbe_text', 'farbe_flaeche_2', 'Text auf Fläche 2' ),
	array( 'farbe_text_leise', 'farbe_hintergrund', 'Leiser Text auf Hintergrund' ),
	array( 'farbe_text_leise', 'farbe_flaeche', 'Leiser Text auf Fläche' ),
	array( 'farbe_leit', 'farbe_hintergrund', 'Links auf Hintergrund' ),
	array( 'farbe_leit', 'farbe_flaeche', 'Links auf Fläche' ),
	array( 'farbe_leit_text', 'farbe_leit', 'Knopftext auf Leitfarbe' ),
	array( 'farbe_akzent_text', 'farbe_akzent', 'Text auf Akzent (Etikett, Hero-Knopf)' ),
	array( 'farbe_fuss_text', 'farbe_fuss', 'Footer-Text' ),
);
$minimum = 99;
foreach ( tierhilfe_farbpakete() as $name => $paket ) {
	$w = $paket['werte'];
	$w['leit_hell']   = $mische( $w['farbe_leit'], $w['farbe_hintergrund'], 0.12 );
	$w['leit_dunkel'] = $mische( $w['farbe_leit'], '#000000', 0.78 );
	$liste = $paare;
	$liste[] = array( 'farbe_leit', 'leit_hell', 'Aktiver Menüpunkt' );
	$liste[] = array( 'farbe_leit_text', 'leit_dunkel', 'Knopftext beim Darüberfahren' );
	$liste[] = array( 'leit_dunkel', 'farbe_flaeche', 'Widget-Titel' );
	$teile = array(); $ok = true;
	foreach ( $liste as $p ) {
		$k = $kontrast( $w[ $p[0] ], $w[ $p[1] ] );
		$minimum = min( $minimum, $k );
		if ( $k < 4.5 ) { $ok = false; $teile[] = $p[2] . ' ' . number_format( $k, 2, ',', '' ); }
	}
	$schwaechster = min( array_map( function ( $p ) use ( $w, $kontrast ) { return $kontrast( $w[ $p[0] ], $w[ $p[1] ] ); }, $liste ) );
	$zeile( $ok, sprintf( '%-9s schwächstes Paar %s : 1%s', $name, number_format( $schwaechster, 2, ',', '' ), $ok ? '' : ' – ' . implode( '; ', $teile ) ) );
}
// Hero: weißer Text über Bild mit Abdunklung (schlimmster Fall: weißes Bild).
$d = tierhilfe_design_werte()['hero_abdunklung']['standard'] / 100;
$grau = sprintf( '#%1$02x%1$02x%1$02x', round( 255 * ( 1 - $d ) ) );
$k = $kontrast( '#ffffff', $grau );
$zeile( $k >= 4.5, sprintf( 'Hero: weiß auf hellstem Bild mit %d %% Abdunklung: %s : 1', $d * 100, number_format( $k, 2, ',', '' ) ) );

echo "Fremder Code\n";
$dateien = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $theme, FilesystemIterator::SKIP_DOTS ) );
$fremd = array(); $jquery = array(); $ohne_kopf = array();
foreach ( $dateien as $datei ) {
	$pfad = substr( $datei->getPathname(), strlen( $theme ) + 1 );
	$ext  = $datei->getExtension();
	if ( ! in_array( $ext, array( 'php', 'js', 'css' ), true ) ) { continue; }
	$text = file_get_contents( $datei->getPathname() );
	if ( preg_match_all( '#https?://[^\s\'")]+#', $text, $m ) ) {
		foreach ( $m[0] as $u ) {
			if ( ! preg_match( '#^https?://(www\.w3\.org/2000/svg|github\.com/Aleeeb|www\.gnu\.org/licenses)#', $u ) ) { $fremd[] = "$pfad: $u"; }
		}
	}
	if ( preg_match( '/jQuery\s*[(.]|\$\(\s*[\'"document]/', $text ) && 'js' === $ext ) { $jquery[] = $pfad; }
	$kopf = substr( $text, 0, 600 );
	if ( ! preg_match( '#^(<\?php\s*/\*\*|/\*)#', $kopf ) ) { $ohne_kopf[] = $pfad; }
}
$zeile( ! $fremd, 'keine fremden Hosts in PHP/JS/CSS' . ( $fremd ? ': ' . implode( ', ', $fremd ) : '' ) );
$zeile( ! $jquery, 'kein jQuery in den Skripten' . ( $jquery ? ': ' . implode( ', ', $jquery ) : '' ) );
$zeile( ! $ohne_kopf, 'jede Datei beginnt mit einem Kopfkommentar' . ( $ohne_kopf ? ': ' . implode( ', ', $ohne_kopf ) : '' ) );

echo "Übersetzungen\n";
$texte = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $theme, FilesystemIterator::SKIP_DOTS ) ) as $datei ) {
	if ( 'php' !== $datei->getExtension() || false !== strpos( $datei->getPathname(), '/languages/' ) ) { continue; }
	$text = file_get_contents( $datei->getPathname() );
	preg_match_all( "/\b(?:__|esc_html__|esc_attr__|esc_html_e|esc_attr_e|_e)\(\s*'((?:[^'\\\\]|\\\\.)*)'\s*,\s*'tierhilfe'/", $text, $m );
	foreach ( $m[1] as $t ) { $texte[ stripslashes( $t ) ] = true; }
	preg_match_all( "/_n\(\s*'([^']*)'/", $text, $m );
	foreach ( $m[1] as $t ) { $texte[ $t ] = true; }
}
foreach ( array( 'de_DE', 'es_ES', 'fr_FR' ) as $sprache ) {
	$datei   = include $theme . "/languages/$sprache.l10n.php";
	$fehlend = array_diff( array_keys( $texte ), array_keys( $datei['messages'] ) );
	$zeile( ! $fehlend, sprintf( '%s: %d von %d Texten übersetzt%s', $sprache, count( $texte ) - count( $fehlend ), count( $texte ), $fehlend ? ' – fehlt: ' . implode( ' | ', $fehlend ) : '' ) );
}

echo "Vorschau\n";
$vorschau = @file_get_contents( dirname( __DIR__ ) . '/vorschau/vorschau.js' );
$gleich   = true;
foreach ( tierhilfe_farbpakete() as $name => $paket ) {
	foreach ( $paket['werte'] as $schluessel => $farbe ) {
		if ( ! $vorschau || ! preg_match( '/' . $name . ':\s*\{[^}]*' . preg_quote( $schluessel, '/' ) . ':\s*\'' . preg_quote( $farbe, '/' ) . '\'/s', $vorschau ) ) { $gleich = false; }
	}
}
$zeile( $gleich, 'Farbpakete in vorschau/vorschau.js stimmen mit inc/werte.php überein' );

echo $fehler ? "\n$fehler Grenze(n) gerissen.\n" : "\nAlle Grenzen eingehalten.\n";
exit( $fehler ? 1 : 0 );
