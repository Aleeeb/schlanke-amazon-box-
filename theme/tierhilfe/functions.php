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

/**
 * Kleine Liste am Ende der Seitenleiste: 5 Artikel mit Bild, meistkommentierte zuerst.
 */
function tierhilfe_beliebte_artikel() {
	$liste = new WP_Query(
		array(
			'posts_per_page'      => 5,
			'orderby'             => 'comment_count',
			'post__not_in'        => is_singular() ? array( get_queried_object_id() ) : array(),
			'meta_key'            => '_thumbnail_id',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		)
	);
	if ( ! $liste->have_posts() ) {
		return;
	}
	$titel = 0 === strpos( get_locale(), 'de' ) ? 'Beliebte Artikel' : __( 'Popular posts', 'tierhilfe' );
	echo '<div class="th-beliebt"><h2>' . esc_html( $titel ) . '</h2><ul>';
	foreach ( $liste->posts as $beitrag ) {
		echo '<li><a href="' . esc_url( get_permalink( $beitrag ) ) . '">' . get_the_post_thumbnail( $beitrag, 'thumbnail', array( 'alt' => '', 'loading' => 'lazy' ) ) . '<span>' . esc_html( get_the_title( $beitrag ) ) . '</span></a></li>';
	}
	echo '</ul></div>';
}

/**
 * Bild-Widgets in der Seitenleiste ohne Unterschrift bekommen den Titel des verlinkten Artikels.
 *
 * @param array<string,mixed> $werte Widget-Einstellungen.
 * @return array<string,mixed>
 */
function tierhilfe_bildwidget_titel( $werte ) {
	if ( is_admin() || empty( $werte['link_url'] ) || ! empty( $werte['caption'] ) || ! empty( $werte['title'] ) ) {
		return $werte;
	}
	$titel = '';
	$id    = url_to_postid( $werte['link_url'] );
	if ( $id ) {
		$titel = get_the_title( $id );
	} else {
		$kategorie = get_category_by_path( (string) wp_parse_url( $werte['link_url'], PHP_URL_PATH ), false );
		$titel     = $kategorie ? $kategorie->name : '';
	}
	if ( $titel ) {
		$werte['caption'] = '<a href="' . esc_url( $werte['link_url'] ) . '">' . esc_html( $titel ) . '</a>';
	}
	return $werte;
}
add_filter( 'widget_media_image_instance', 'tierhilfe_bildwidget_titel' );
