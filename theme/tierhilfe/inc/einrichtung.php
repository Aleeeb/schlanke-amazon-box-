<?php
/**
 * Tierhilfe – Grundeinrichtung.
 *
 * Aufgabe: Theme-Funktionen anmelden (Logo, Titelbild, HTML5 …), Menüpositionen,
 * Widget-Bereiche, Sprachdateien und Körper-Klassen (body_class).
 *
 * Kennungen sind bewusst so gewählt, dass WordPress beim Theme-Wechsel Menüs und Widgets
 * der alten Themes (GeneratePress, Neve, Sparkling) möglichst selbst zuordnet:
 * Menü „primary“, Seitenleiste „sidebar-1“, Footer „footer-1“ bis „footer-4“.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Theme-Funktionen und Menüs.
 */
function tierhilfe_einrichten() {
	load_theme_textdomain( 'tierhilfe', get_template_directory() . '/languages' );

	add_theme_support( 'title-tag' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' ) );
	add_theme_support(
		'custom-logo',
		array(
			'height'      => 120,
			'width'       => 400,
			'flex-width'  => true,
			'flex-height' => true,
		)
	);
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'align-wide' );
	add_theme_support( 'customize-selective-refresh-widgets' );
	add_theme_support( 'editor-styles' );
	if ( is_admin() ) {
		add_editor_style( array_merge( array( 'style.css' ), tierhilfe_alle_bausteine() ) );
	}

	register_nav_menus(
		array(
			'primary' => __( 'Main menu', 'tierhilfe' ),
			'footer'  => __( 'Footer menu', 'tierhilfe' ),
		)
	);
}
add_action( 'after_setup_theme', 'tierhilfe_einrichten' );

/**
 * Neue Seiten: Kommentare wie bei neuen Beiträgen.
 *
 * WordPress legt Seiten sonst immer mit geschlossenen Kommentaren an. Hier gilt für sie
 * die Einstellung unter „Einstellungen > Diskussion“. Vorhandene Seiten bleiben, wie sie sind.
 *
 * @param string $status       Vorgabe von WordPress.
 * @param string $post_type    Inhaltstyp.
 * @param string $comment_type Art: comment oder pingback.
 * @return string
 */
function tierhilfe_seiten_kommentare( $status, $post_type, $comment_type ) {
	if ( 'page' === $post_type && 'comment' === $comment_type ) {
		return get_option( 'default_comment_status' );
	}
	return $status;
}
add_filter( 'get_default_comment_status', 'tierhilfe_seiten_kommentare', 10, 3 );

/**
 * Inhaltsbreite für eingebettete Inhalte (Videos usw.).
 */
function tierhilfe_inhaltsbreite() {
	$GLOBALS['content_width'] = 760; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress-Konvention für Themes.
}
add_action( 'after_setup_theme', 'tierhilfe_inhaltsbreite', 0 );

/**
 * Widget-Bereiche.
 */
function tierhilfe_widget_bereiche() {
	$gemeinsam = array(
		'before_widget' => '<section id="%1$s" class="widget th-widget %2$s">',
		'after_widget'  => '</section>',
		'before_title'  => '<h2 class="widget-title th-widget__titel">',
		'after_title'   => '</h2>',
	);
	register_sidebar(
		array_merge(
			$gemeinsam,
			array(
				'name'        => __( 'Sidebar', 'tierhilfe' ),
				'id'          => 'sidebar-1',
				'description' => __( 'Right or left of the text. Position per page type in the Customizer.', 'tierhilfe' ),
			)
		)
	);
	register_sidebar(
		array_merge(
			$gemeinsam,
			array(
				'name'        => __( 'Sidebar, sticky', 'tierhilfe' ),
				'id'          => 'th-mitlaufend',
				'description' => __( 'Shown below the sidebar; stays visible while scrolling on large screens.', 'tierhilfe' ),
			)
		)
	);
	register_sidebar(
		array_merge(
			$gemeinsam,
			array(
				'name'        => __( 'Footer card (full width)', 'tierhilfe' ),
				'id'          => 'footer-karte',
				'description' => __( 'Shown above the footer columns.', 'tierhilfe' ),
			)
		)
	);
	for ( $i = 1; $i <= 4; $i++ ) {
		register_sidebar(
			array_merge(
				$gemeinsam,
				array(
					/* translators: %d: column number */
					'name'        => sprintf( __( 'Footer column %d', 'tierhilfe' ), $i ),
					'id'          => 'footer-' . $i,
					'description' => __( 'Number of visible columns: Customizer > Speed and Light > Footer.', 'tierhilfe' ),
				)
			)
		);
	}
}
add_action( 'widgets_init', 'tierhilfe_widget_bereiche' );

/**
 * Welche Seitenleisten-Position gilt hier? rechts | links | aus.
 *
 * @return string
 */
function tierhilfe_seitenleiste_position() {
	if ( ( is_front_page() && ! is_home() ) || 'theme' === tierhilfe_start_modus() ) {
		return 'aus';
	}
	if ( is_page_template( array( 'page-templates/volle-breite.php', 'page-templates/leinwand.php', 'page-templates/video-kopf.php' ) ) || is_404() ) {
		return 'aus';
	}
	if ( is_singular( 'post' ) || is_attachment() ) {
		$position = tierhilfe_wert( 'sl_beitrag' );
	} elseif ( is_singular() ) {
		$position = tierhilfe_wert( 'sl_seite' );
	} else {
		$position = tierhilfe_wert( 'sl_archiv' );
	}
	// Ohne Widgets zeigt die Seitenleiste einen Ersatz (Suche, Neueste), siehe sidebar.php.
	return $position;
}

/**
 * Körper-Klassen für Layout-Schalter. Alle Klassen tragen das Präfix th-.
 *
 * @param string[] $klassen Klassen.
 * @return string[]
 */
function tierhilfe_body_klassen( $klassen ) {
	$klassen[] = 'th-kopf-' . tierhilfe_wert( 'kopf_layout' );
	if ( tierhilfe_wert( 'kopf_mitlaufend' ) ) {
		$klassen[] = 'th-kopf-mitlaufend';
	}
	$klassen[] = 'th-sl-' . tierhilfe_seitenleiste_position();
	$klassen[] = 'th-sl-handy-' . tierhilfe_wert( 'sl_handy' );
	$klassen[] = 'th-archiv-' . tierhilfe_wert( 'archiv_stil' );
	if ( 'system' !== tierhilfe_wert( 'schrift_titel' ) ) {
		$klassen[] = 'th-titel-' . tierhilfe_wert( 'schrift_titel' );
	}
	return $klassen;
}
add_filter( 'body_class', 'tierhilfe_body_klassen' );

/**
 * Auszug: kurz und ohne „[…]“.
 *
 * @return int
 */
function tierhilfe_auszug_laenge() {
	return 26;
}
add_filter( 'excerpt_length', 'tierhilfe_auszug_laenge' );

/**
 * Auszug-Ende.
 *
 * @return string
 */
function tierhilfe_auszug_ende() {
	return ' …';
}
add_filter( 'excerpt_more', 'tierhilfe_auszug_ende' );

/**
 * Kurzcodes (z. B. [amz_widget …] aus 1AB Affiliate Help) in Text- und „Eigenes HTML“-Widgets ausführen.
 * Mehrfaches Ausführen schadet nicht: Nach dem ersten Durchlauf stehen keine Kurzcodes mehr im Text.
 */
add_filter( 'widget_custom_html_content', 'do_shortcode', 11 );
add_filter( 'widget_text', 'do_shortcode', 11 );

