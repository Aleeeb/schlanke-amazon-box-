<?php
/**
 * Tierhilfe – Dateien laden und Unnötiges abschalten.
 *
 * Aufgabe:
 * - style.css (Kern-CSS) und js/th-start.js (defer, ohne jQuery) einbinden; Bausteine: inc/bausteine.php.
 * - Die Design-Werte als CSS-Variablen ausgeben, dazu @font-face nur der gewählten Schrift
 *   (einziges Inline-CSS des Themes, < 2 KB; Schriften: inc/schriften.php).
 * - Emoji-Skript, oEmbed-Skript, jquery-migrate und Generator-Hinweis im Frontend abschalten.
 * - Block-CSS nur für genutzte Blöcke, als Dateien statt inline.
 * - Die großen Inline-Stile von WordPress (global-styles, auto-sizes) durch kleine Regeln in style.css ersetzen.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Version des Themes (für Cache-Schlüssel der Dateien).
 *
 * @return string
 */
function tierhilfe_version() {
	static $version = null;
	if ( null === $version ) {
		$version = (string) wp_get_theme( get_template() )->get( 'Version' );
	}
	return $version;
}

/**
 * CSS und JavaScript im Frontend.
 */
function tierhilfe_dateien() {
	wp_enqueue_style( 'tierhilfe', get_template_directory_uri() . '/style.css', array(), tierhilfe_version() );
	wp_add_inline_style( 'tierhilfe', tierhilfe_css_variablen() . tierhilfe_schrift_css() );

	wp_enqueue_script(
		'tierhilfe',
		get_template_directory_uri() . '/js/th-start.js',
		array(),
		tierhilfe_version(),
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);

	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
}
add_action( 'wp_enqueue_scripts', 'tierhilfe_dateien' );

/**
 * Setzt die Klasse th-js, bevor die Seite gezeichnet wird. So klappt das Handy-Menü
 * ohne Springen zu; ohne JavaScript bleibt es offen und benutzbar.
 */
function tierhilfe_js_klasse() {
	wp_print_inline_script_tag( 'document.documentElement.classList.add("th-js");' );
}
add_action( 'wp_head', 'tierhilfe_js_klasse', 1 );

/**
 * Große Inline-Stile von WordPress abmelden: „global-styles“ (Voreinstellungen des Block-Editors)
 * und die Stile der Block-Varianten. Ersatz steht in style.css (Abschnitt 8 „Block-Grundlagen“) und – nur wenn
 * Inhalte Farbklassen oder Voreinstellungen nutzen – in css/farbklassen.css (WordPress, GeneratePress, Neve).
 * „core-block-supports“ bleibt: Das ist Layout-CSS, das einzelne Blöcke im Inhalt selbst mitbringen.
 * Zurück zum WordPress-Verhalten: add_filter( 'tierhilfe_wp_global_styles', '__return_true' );
 */
function tierhilfe_wp_stile_abmelden() {
	if ( apply_filters( 'tierhilfe_wp_global_styles', false ) ) {
		return;
	}
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
	remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
}
add_action( 'wp', 'tierhilfe_wp_stile_abmelden' );

/**
 * Stile der Block-Varianten (z. B. „Umriss“-Knopf) nicht inline ausgeben; style.css gestaltet sie.
 */
function tierhilfe_varianten_stile_abmelden() {
	if ( ! apply_filters( 'tierhilfe_wp_global_styles', false ) ) {
		wp_dequeue_style( 'block-style-variation-styles' );
	}
}
add_action( 'wp_print_styles', 'tierhilfe_varianten_stile_abmelden' );
add_action( 'wp_print_footer_scripts', 'tierhilfe_varianten_stile_abmelden', 1 );

/**
 * Unnötige WordPress-Ausgaben im Frontend abschalten.
 */
function tierhilfe_aufraeumen() {
	// Emoji: Browser können Emojis selbst.
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
	add_filter( 'emoji_svg_url', '__return_false' );
	// oEmbed-Skript für fremde Seiten, die uns einbetten.
	remove_action( 'wp_head', 'wp_oembed_add_host_js' );
	// Versionsnummer nicht verraten.
	remove_action( 'wp_head', 'wp_generator' );
	// Inline-Regel für Bilder mit sizes=auto: steht in style.css.
	remove_action( 'wp_head', 'wp_enqueue_img_auto_sizes_contain_css_fix', 0 );
	remove_action( 'wp_head', 'wp_print_auto_sizes_contain_css_fix', 1 );
}
add_action( 'init', 'tierhilfe_aufraeumen' );

/**
 * Block-CSS nur für Blöcke, die auf der Seite vorkommen.
 */
add_filter( 'should_load_separate_core_block_assets', '__return_true' );

/**
 * Block-CSS als gecachte Dateien statt inline in jede Seite.
 *
 * @return int
 */
function tierhilfe_kein_inline_block_css() {
	return 0;
}
add_filter( 'styles_inline_size_limit', 'tierhilfe_kein_inline_block_css' );

/**
 * Das oEmbed-Skript nie laden.
 */
function tierhilfe_kein_embed_skript() {
	wp_deregister_script( 'wp-embed' );
}
add_action( 'wp_footer', 'tierhilfe_kein_embed_skript', 1 );

/**
 * Ohne jquery-migrate im Frontend. jQuery selbst bleibt für Plugins, die es anfordern, verfügbar.
 *
 * @param WP_Scripts $skripte Registrierte Skripte.
 */
function tierhilfe_ohne_jquery_migrate( $skripte ) {
	if ( is_admin() || ! isset( $skripte->registered['jquery'] ) ) {
		return;
	}
	$jquery       = $skripte->registered['jquery'];
	$jquery->deps = array_values( array_diff( (array) $jquery->deps, array( 'jquery-migrate' ) ) );
}
add_action( 'wp_default_scripts', 'tierhilfe_ohne_jquery_migrate' );

/**
 * Kleiner „Nach oben“-Link (unten rechts, a href="#top": springt auch ohne Skript nach oben). Er bleibt unsichtbar,
 * bis js/th-oben.js ihn beim Hochscrollen einblendet. Abschaltbar im Customizer (Layout).
 */
function tierhilfe_nach_oben_knopf() {
	if ( ! tierhilfe_wert( 'nach_oben' ) || is_customize_preview() ) {
		return;
	}
	wp_enqueue_script(
		'tierhilfe-oben',
		get_template_directory_uri() . '/js/th-oben.js',
		array(),
		tierhilfe_version(),
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
	echo '<a class="th-oben" href="#top" aria-label="' . esc_attr__( 'Back to top', 'tierhilfe' ) . '"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M5 15l7-7 7 7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></a>';
}
add_action( 'wp_footer', 'tierhilfe_nach_oben_knopf', 5 );


/**
 * Rücksprung von der Quellenliste an die Textstelle (js/th-quellen.js): Pfeil „↑“ hinter jedem Quelleneintrag.
 * Nur auf Einzelseiten mit Quellenmarken im Text (a.ab-fn__link).
 */
function tierhilfe_quellen_ruecksprung() {
	if ( ! is_singular() || is_customize_preview() ) {
		return;
	}
	wp_enqueue_style( 'tierhilfe-quellen', get_template_directory_uri() . '/css/quellen.css', array(), tierhilfe_version() );
	wp_enqueue_script(
		'tierhilfe-quellen',
		get_template_directory_uri() . '/js/th-quellen.js',
		array(),
		tierhilfe_version(),
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}
add_action( 'wp_enqueue_scripts', 'tierhilfe_quellen_ruecksprung' );
