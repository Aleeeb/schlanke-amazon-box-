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
	$deutsch  = 0 === strpos( get_locale(), 'de' );
	$aktuell  = is_singular() ? get_queried_object_id() : 0;
	$eintraege = array();
	// Fest gewählte Übersichtsartikel (Customizer), sonst die meistkommentierten.
	$auswahl = array_filter( array_map( 'trim', explode( ',', (string) get_theme_mod( 'th_beliebt_auswahl', '' ) ) ) );
	foreach ( $auswahl as $wahl ) {
		if ( ctype_digit( $wahl ) ) {
			if ( (int) $wahl !== $aktuell && 'publish' === get_post_status( (int) $wahl ) ) {
				$eintraege[] = array( get_permalink( (int) $wahl ), get_the_title( (int) $wahl ), (int) $wahl );
			}
			continue;
		}
		$kategorie = get_category_by_slug( $wahl );
		if ( $kategorie ) {
			// Ein Kategorie-Bild, das nicht schon oben in der Liste steht.
			$schon = array_map( 'get_post_thumbnail_id', array_column( $eintraege, 2 ) );
			$bild  = array();
			foreach ( get_posts( array( 'numberposts' => 8, 'category' => $kategorie->term_id, 'meta_key' => '_thumbnail_id', 'fields' => 'ids' ) ) as $kandidat ) {
				if ( ! in_array( get_post_thumbnail_id( $kandidat ), $schon, true ) ) {
					$bild = array( $kandidat );
					break;
				}
			}
			$name        = $deutsch ? $kategorie->name . ' im Überblick' : $kategorie->name;
			$eintraege[] = array( get_category_link( $kategorie ), $name, $bild ? $bild[0] : 0 );
		}
	}
	if ( ! $eintraege ) {
		$liste = get_posts(
			array(
				'numberposts'  => 5,
				'orderby'      => 'comment_count',
				'post__not_in' => array( $aktuell ),
				'meta_key'     => '_thumbnail_id',
			)
		);
		foreach ( $liste as $beitrag ) {
			$eintraege[] = array( get_permalink( $beitrag ), get_the_title( $beitrag ), $beitrag->ID );
		}
	}
	if ( ! $eintraege ) {
		return;
	}
	$titel = $deutsch ? 'Beliebte Artikel' : __( 'Popular posts', 'tierhilfe' );
	echo '<div class="th-beliebt"><h2>' . esc_html( $titel ) . '</h2><ul>';
	foreach ( array_slice( $eintraege, 0, 5 ) as $eintrag ) {
		echo '<li><a href="' . esc_url( $eintrag[0] ) . '">' . ( $eintrag[2] ? get_the_post_thumbnail( $eintrag[2], 'thumbnail', array( 'alt' => '', 'loading' => 'lazy' ) ) : '' ) . '<span>' . esc_html( $eintrag[1] ) . '</span></a></li>';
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

add_action(
	'customize_register',
	function ( $anpassen ) {
		$anpassen->add_setting( 'th_beliebt_auswahl', array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ) );
		$anpassen->add_control(
			'th_beliebt_auswahl',
			array(
				'label'       => 'Beliebte Artikel (Seitenleiste)',
				'description' => 'Bis zu 5 Beitrags-Nummern oder Kategorie-Kürzel, mit Komma getrennt.',
				'section'     => 'title_tagline',
				'type'        => 'text',
			)
		);
	},
	20
);

/*
 * GeneratePress-"Elements" vom Typ Hook über dem Kommentarformular weiter anzeigen
 * (Hinweis zum Datenschutz). Nur HTML, kein PHP aus der Datenbank.
 */
add_action(
	'comment_form_top',
	function () {
		if ( 'generatepress' === get_template() ) {
			return;
		}
		$elemente = get_posts(
			array(
				'post_type'        => 'gp_elements',
				'post_status'      => 'publish',
				'numberposts'      => 3,
				'meta_key'         => '_generate_hook',
				'meta_value'       => 'comment_form_top',
				'suppress_filters' => false,
			)
		);
		foreach ( $elemente as $element ) {
			$inhalt = (string) get_post_meta( $element->ID, '_generate_element_content', true );
			if ( '' === trim( $inhalt ) ) {
				$inhalt = $element->post_content;
			}
			echo '<div class="th-element">' . wp_kses_post( do_shortcode( $inhalt ) ) . '</div>';
		}
	}
);
