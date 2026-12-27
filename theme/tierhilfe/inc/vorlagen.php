<?php
/**
 * Tierhilfe – Bausteine für die Vorlagen (Template-Tags) und Menü-Helfer.
 *
 * Aufgabe: kleine Ausgabe-Funktionen, die mehrere Vorlagen brauchen:
 * Symbole (SVG), Logo, Menü mit Untermenü-Knöpfen, Ersatzmenü, Beitrags-Infos, Copyright-Zeile.
 * Jede Funktion gibt nur geprüfte bzw. escapte Inhalte aus.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kleine Symbole als SVG (keine Icon-Schrift).
 *
 * @param string $name suche | menue | runter | pfeil | pause | abspielen.
 */
function tierhilfe_symbol( $name ) {
	$pfade = array(
		'suche'     => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
		'menue'     => '<path d="M4 7h16M4 12h16M4 17h16"/>',
		'runter'    => '<path d="m6 9 6 6 6-6"/>',
		'pfeil'     => '<path d="M5 12h14m-5-5 5 5-5 5"/>',
		'pause'     => '<path d="M9 6v12M15 6v12"/>',
		'abspielen' => '<path d="M8 5.5v13l10-6.5z"/>',
	);
	if ( ! isset( $pfade[ $name ] ) ) {
		return;
	}
	$svg = '<svg class="th-symbol th-symbol--' . $name . '" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $pfade[ $name ] . '</svg>';
	echo wp_kses( $svg, tierhilfe_svg_erlaubt() );
}

/**
 * Erlaubte SVG-Teile für wp_kses.
 *
 * @return array<string,array<string,bool>>
 */
function tierhilfe_svg_erlaubt() {
	$attribute = array(
		'class'               => true,
		'viewbox'             => true,
		'width'               => true,
		'height'              => true,
		'aria-hidden'         => true,
		'focusable'           => true,
		'fill'                => true,
		'stroke'              => true,
		'stroke-width'        => true,
		'stroke-linecap'      => true,
		'stroke-linejoin'     => true,
		'preserveaspectratio' => true,
		'd'                   => true,
		'cx'                  => true,
		'cy'                  => true,
		'r'                   => true,
	);
	return array(
		'svg'    => $attribute,
		'path'   => $attribute,
		'circle' => $attribute,
	);
}

/**
 * Welle als organischer Trenner (Hero unten, Footer oben).
 *
 * @param string $klasse Zusätzliche Klasse.
 */
function tierhilfe_welle( $klasse ) {
	$svg = '<svg class="th-welle ' . sanitize_html_class( $klasse ) . '" viewBox="0 0 1440 48" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M0 26C180 6 360 6 540 22s360 26 540 10 270-24 360-18V48H0z"/></svg>';
	echo wp_kses( $svg, tierhilfe_svg_erlaubt() );
}

/**
 * Logo (Bild) oder Seitenname als Text. Nie eine Überschrift: das H1 gehört dem Inhalt.
 */
function tierhilfe_logo() {
	if ( has_custom_logo() ) {
		the_custom_logo();
		return;
	}
	printf(
		'<a class="th-marke__name" href="%1$s" rel="home">%2$s</a>',
		esc_url( home_url( '/' ) ),
		esc_html( get_bloginfo( 'name' ) )
	);
}

/**
 * Hauptmenü mit Ersatz, wenn noch kein Menü zugewiesen ist.
 */
function tierhilfe_hauptmenue() {
	wp_nav_menu(
		array(
			'theme_location' => 'primary',
			'container'      => false,
			'menu_class'     => 'th-menue',
			'menu_id'        => 'th-menue',
			'depth'          => 3,
			'fallback_cb'    => 'tierhilfe_menue_ersatz',
		)
	);
}

/**
 * Ersatzmenü: Startseite und die ersten Seiten. So ist die Seite nie ohne Navigation.
 */
function tierhilfe_menue_ersatz() {
	$seiten = get_pages(
		array(
			'parent'      => 0,
			'number'      => 6,
			'sort_column' => 'menu_order,post_title',
		)
	);
	echo '<ul id="th-menue" class="th-menue">';
	echo '<li class="menu-item"><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Home', 'tierhilfe' ) . '</a></li>';
	foreach ( (array) $seiten as $seite ) {
		echo '<li class="menu-item"><a href="' . esc_url( get_permalink( $seite ) ) . '">' . esc_html( get_the_title( $seite ) ) . '</a></li>';
	}
	echo '</ul>';
}

/**
 * Fügt im Hauptmenü hinter Einträgen mit Untermenü einen Knopf zum Aufklappen ein (Touch und Tastatur).
 * Ohne JavaScript ist der Knopf ausgeblendet; dann öffnen Zeigen und Tab-Fokus das Untermenü.
 *
 * @param string   $ausgabe HTML des Eintrags.
 * @param WP_Post  $eintrag Menüeintrag.
 * @param int      $tiefe   Ebene.
 * @param stdClass $args    Menü-Argumente.
 * @return string
 */
function tierhilfe_untermenue_knopf( $ausgabe, $eintrag, $tiefe, $args ) {
	if ( 0 !== (int) $tiefe || ! isset( $args->theme_location ) || 'primary' !== $args->theme_location ) {
		return $ausgabe;
	}
	if ( ! in_array( 'menu-item-has-children', (array) $eintrag->classes, true ) ) {
		return $ausgabe;
	}
	/* translators: %s: menu item title */
	$text = sprintf( __( 'Show submenu: %s', 'tierhilfe' ), wp_strip_all_tags( $eintrag->title ) );
	ob_start();
	tierhilfe_symbol( 'runter' );
	$symbol = ob_get_clean();
	return $ausgabe . '<button type="button" class="th-unter-knopf" aria-expanded="false" aria-label="' . esc_attr( $text ) . '">' . $symbol . '</button>';
}
add_filter( 'walker_nav_menu_start_el', 'tierhilfe_untermenue_knopf', 10, 4 );

/**
 * Datum und Kategorien eines Beitrags.
 */
function tierhilfe_beitrag_infos() {
	$teile = array();
	if ( tierhilfe_wert( 'beitrag_datum' ) ) {
		$teile[] = sprintf(
			'<time datetime="%1$s">%2$s</time>',
			esc_attr( get_the_date( DATE_W3C ) ),
			esc_html( get_the_date() )
		);
	}
	$kategorien = get_the_category_list( ', ' );
	if ( $kategorien && tierhilfe_wert( 'beitrag_kategorien' ) && 'post' === get_post_type() ) {
		$teile[] = '<span class="th-infos__kat">' . $kategorien . '</span>';
	}
	if ( ! $teile ) {
		return;
	}
	echo '<p class="th-infos">' . wp_kses_post( implode( '<span class="th-infos__trenner" aria-hidden="true">·</span>', $teile ) ) . '</p>';
}

/**
 * Zeitraum fürs Copyright: Jahr des ältesten veröffentlichten Beitrags oder der ältesten Seite bis heute (z. B. 2018–2026).
 *
 * @return string
 */
function tierhilfe_jahre() {
	$heute = wp_date( 'Y' );
	$seit  = get_transient( 'tierhilfe_seit' );
	if ( false === $seit ) {
		$alt  = get_posts(
			array(
				'post_type'        => array( 'post', 'page' ),
				'posts_per_page'   => 1,
				'orderby'          => 'date',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		$seit = $alt ? substr( $alt[0]->post_date, 0, 4 ) : $heute;
		set_transient( 'tierhilfe_seit', $seit, DAY_IN_SECONDS );
	}
	return (int) $seit > 0 && (int) $seit < (int) $heute ? $seit . '–' . $heute : $heute;
}

/**
 * Copyright-Zeile mit Jahr und Seitenname.
 */
function tierhilfe_copyright() {
	$text = str_replace(
		array( '{jahr}', '{name}' ),
		array( tierhilfe_jahre(), get_bloginfo( 'name' ) ),
		(string) tierhilfe_wert( 'fuss_copyright' )
	);
	echo esc_html( $text );
}

/**
 * Seitenzahlen unter Listen.
 */
function tierhilfe_seitenzahlen() {
	the_posts_pagination(
		array(
			'mid_size'           => 1,
			'prev_text'          => esc_html__( 'Previous', 'tierhilfe' ),
			'next_text'          => esc_html__( 'Next', 'tierhilfe' ),
			'class'              => 'th-seitenzahlen',
			'screen_reader_text' => esc_html__( 'Pages', 'tierhilfe' ),
		)
	);
}

/**
 * Startet den Seitenrahmen mit oder ohne Seitenleiste.
 */
function tierhilfe_rahmen_auf() {
	echo '<div class="th-rahmen th-breit">';
}

/**
 * Schließt den Seitenrahmen und hängt die Seitenleiste an (wenn eingeschaltet).
 */
function tierhilfe_rahmen_zu() {
	if ( 'aus' !== tierhilfe_seitenleiste_position() ) {
		get_sidebar();
	}
	echo '</div>';
}

/**
 * Ziel der Links in der Autorenbox: die Seite mit allen Artikeln (Slug artikel, articles oder articulos),
 * weil manche Seiten die Autoren-Archive zur Startseite umleiten. Ohne solche Seite: das Autoren-Archiv.
 *
 * @param int $id Autor.
 * @return string
 */
function tierhilfe_autor_ziel( $id ) {
	$ziel = get_author_posts_url( $id );
	foreach ( array( 'artikel', 'alle-artikel', 'articles', 'all-articles', 'articulos' ) as $slug ) {
		$seite = get_page_by_path( $slug );
		if ( $seite && 'publish' === $seite->post_status ) {
			$ziel = get_permalink( $seite );
			break;
		}
	}
	return (string) apply_filters( 'tierhilfe_autor_ziel', $ziel, $id );
}

/**
 * Autorenbox unter dem Beitrag: Foto (Customizer, sonst Benutzerprofil, sonst Anfangsbuchstabe – nie von Gravatar), Name, Kurztext aus dem Profil, Link auf alle Beiträge. Ersetzt StarBox.
 * Erscheint nur bei Beiträgen, wenn der Autor einen Profiltext hat. Läuft StarBox noch, bleibt das Theme still.
 */
function tierhilfe_autorenbox() {
	if ( ! tierhilfe_wert( 'autorenbox' ) || ! ( is_singular( 'post' ) || ( is_front_page() && is_singular( 'page' ) ) ) || class_exists( 'ABH_Classes_ObjController' ) || defined( 'ABH_VERSION' ) ) {
		return;
	}
	$id   = (int) get_post_field( 'post_author', get_the_ID() );
	$text = trim( (string) get_the_author_meta( 'description', $id ) );
	if ( ! $id || '' === $text || ! apply_filters( 'tierhilfe_autorenbox_aktiv', true, $id ) ) {
		return;
	}
	$name = get_the_author_meta( 'display_name', $id );
	$link = tierhilfe_autor_ziel( $id );
	$foto = (int) tierhilfe_wert( 'autorenbox_foto' );
	if ( ! $foto ) {
		$foto = (int) get_user_meta( $id, 'ab_seo_foto', true ); // Foto aus dem Benutzerprofil (Feld von 1AB SEO), wenn im Customizer keins gewählt ist.
	}
	echo '<aside class="th-autor" aria-label="' . esc_attr__( 'About the author', 'tierhilfe' ) . '">';
	if ( $foto && wp_attachment_is_image( $foto ) ) {
		echo wp_get_attachment_image(
			$foto,
			'medium',
			false,
			array(
				'class'    => 'th-autor__bild',
				'alt'      => '',
				'width'    => 88,
				'height'   => 88,
				'sizes'    => '176px', // doppelte Anzeigegröße: scharf auch auf großen Bildschirmen
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		);
	} else {
		echo '<span class="th-autor__bild th-autor__bild--buchstabe" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) . '</span>';
	}
	echo '<div class="th-autor__text">';
	echo '<p class="th-autor__label">' . esc_html__( 'About the author', 'tierhilfe' ) . '</p>';
	echo '<p class="th-autor__name"><a href="' . esc_url( $link ) . '" rel="author">' . esc_html( $name ) . '</a></p>';
	echo '<div class="th-autor__bio">' . wp_kses_post( wpautop( $text ) ) . '</div>';
	/* translators: %s: author name */
	echo '<a class="th-autor__mehr" href="' . esc_url( $link ) . '">' . esc_html( sprintf( __( 'All posts by %s', 'tierhilfe' ), $name ) ) . ' <span aria-hidden="true">→</span></a>';
	echo '</div></aside>';
}

/**
 * Kopf eines Beitrags oder einer Seite: Titelbild und Titel (bei Beiträgen mit Datum/Kategorien). Standard: Bild oben,
 * darunter der Titel; umschaltbar im Customizer (Layout).
 *
 * @param bool $beitrag true bei einem Beitrag, false bei einer Seite.
 */
function tierhilfe_artikel_kopf( $beitrag ) {
	$bild = '';
	if ( tierhilfe_wert( $beitrag ? 'beitrag_titelbild' : 'seite_titelbild' ) && has_post_thumbnail() && ! tierhilfe_titelbild_im_text() ) {
		$bild = '<figure class="th-artikel__bild' . ( tierhilfe_wert( 'titel_unter_bild' ) ? ' th-artikel__bild--oben' : '' ) . '">'
			. get_the_post_thumbnail(
				null,
				'large',
				array(
					'loading'       => 'eager',
					'fetchpriority' => 'high',
					'sizes'         => is_front_page() ? '(max-width: 991px) 100vw, 1100px' : '(max-width: 680px) 100vw, 760px',
				)
			)
			. '</figure>';
	}
	ob_start();
	the_title( '<h1 class="th-titel">', '</h1>' );
	if ( $beitrag ) {
		tierhilfe_beitrag_infos();
	}
	$kopf = '<header class="th-artikel__kopf">' . ob_get_clean() . '</header>';
	echo tierhilfe_wert( 'titel_unter_bild' ) ? $bild . $kopf : $kopf . $bild; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile stammen aus WordPress-Funktionen.
}
