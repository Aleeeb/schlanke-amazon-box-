<?php
/**
 * Tierhilfe – Startdatei des Themes.
 *
 * Aufgabe: lädt nur die Teile aus inc/. Jede Datei dort hat genau eine Aufgabe:
 *   werte.php            Design-Werte, Farbpakete, Optionen, Prüffunktionen (die eine Quelle)
 *   einrichtung.php      Theme-Funktionen, Menüs, Widget-Bereiche, Körper-Klassen
 *   laden.php            CSS/JS einbinden, CSS-Variablen, Unnötiges abschalten
 *   bausteine.php        Baustein-CSS aus css/ nur laden, wenn der Baustein vorkommt
 *   schriften.php        Schriften vom eigenen Server: nur die gewählte, mit Preload
 *   hero.php             Hero mit Bild/Video (Startseite und Seitenvorlage „Video-Kopf“)
 *   petition.php         Unterschriftenliste: Shortcodes, Widget, Verwaltung (Werkzeuge > Unterschriften)
 *   zusatz-css.php       „Zusätzliches CSS“ als gecachte Datei
 *   vorlagen.php         kleine Ausgabe-Funktionen für die Vorlagen
 *   muster.php           Block-Muster Hinweis-Box und Dank-Karte
 *   customizer.php       Customizer, Live-Vorschau, Export/Import (nur im Customizer aktiv)
 *   updater.php          Updates über GitHub mit SHA-256-Prüfung (nur im Backend und im Hintergrundlauf geladen)
 *
 * Übersicht aller Werte, Klassen und Vorlagen: DESIGN.md.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tierhilfe_teile = array( 'werte', 'einrichtung', 'laden', 'bausteine', 'schriften', 'hero', 'zusatz-css', 'vorlagen', 'muster', 'widget-favoriten', 'petition', 'seitenleiste-mix', 'leiste-wachsen', 'kopf-schmal', 'nacht', 'lupe', 'galerie-stimmen', 'buendeln', 'bildgroessen', 'cloudflare', 'karten-bild', 'inhaltsverzeichnis', 'einbettung', 'startseite', 'customizer' );
if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	$tierhilfe_teile[] = 'updater';
	$tierhilfe_teile[] = 'vorheriges-css';
}
foreach ( $tierhilfe_teile as $tierhilfe_teil ) {
	require_once get_template_directory() . '/inc/' . $tierhilfe_teil . '.php';
}
unset( $tierhilfe_teile, $tierhilfe_teil );
