<?php
/**
 * Tierhilfe – Startdatei des Themes.
 *
 * Aufgabe: lädt nur die Teile aus inc/. Jede Datei dort hat genau eine Aufgabe:
 *   werte.php            Design-Werte, Farbpakete, Optionen, Prüffunktionen (die eine Quelle)
 *   einrichtung.php      Theme-Funktionen, Menüs, Widget-Bereiche, Körper-Klassen
 *   laden.php            CSS/JS einbinden, CSS-Variablen, Unnötiges abschalten
 *   zusatz-css.php       „Zusätzliches CSS“ als gecachte Datei
 *   vorlagen.php         kleine Ausgabe-Funktionen für die Vorlagen
 *   muster.php           Block-Muster Hinweis-Box und Dank-Karte
 *   customizer.php       Customizer, Live-Vorschau, Export/Import (nur im Customizer aktiv)
 *
 * Übersicht aller Werte, Klassen und Vorlagen: DESIGN.md.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tierhilfe_teile = array( 'werte', 'einrichtung', 'laden', 'zusatz-css', 'vorlagen', 'muster', 'customizer' );
foreach ( $tierhilfe_teile as $tierhilfe_teil ) {
	require_once get_template_directory() . '/inc/' . $tierhilfe_teil . '.php';
}
unset( $tierhilfe_teile, $tierhilfe_teil );
