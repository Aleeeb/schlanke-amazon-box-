<?php
/**
 * Tierhilfe – „Zusätzliches CSS“ als gecachte Datei.
 *
 * Aufgabe: Das CSS aus Customizer > Zusätzliches CSS steht bei WordPress inline in jeder Seite.
 * Diese Datei schreibt es beim Speichern nach wp-content/uploads/tierhilfe/zusatz-css-<Blog>.css
 * und bindet die Datei ein (Browser-Cache). In der Customizer-Vorschau bleibt es inline (Live-Vorschau).
 *
 * Fehlerfest: Kann die Datei nicht geschrieben werden oder passt sie nicht mehr zum gespeicherten CSS,
 * gibt WordPress das CSS wie gewohnt inline aus. Es geht nie CSS verloren.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pfad und Adresse der Datei.
 *
 * @return array{pfad:string,url:string}|null
 */
function tierhilfe_zusatz_css_ort() {
	$uploads = wp_upload_dir( null, false );
	if ( ! empty( $uploads['error'] ) ) {
		return null;
	}
	$name = 'zusatz-css-' . get_current_blog_id() . '.css';
	return array(
		'pfad' => trailingslashit( $uploads['basedir'] ) . 'tierhilfe/' . $name,
		'url'  => trailingslashit( $uploads['baseurl'] ) . 'tierhilfe/' . $name,
	);
}

/**
 * Schreibt die Datei neu (oder löscht sie, wenn kein zusätzliches CSS da ist).
 *
 * @param string|null $css Neues CSS; null = aus WordPress lesen.
 * @return bool Erfolg.
 */
function tierhilfe_zusatz_css_schreiben( $css = null ) {
	$css = is_string( $css ) ? $css : (string) wp_get_custom_css( get_stylesheet() );
	$ort = tierhilfe_zusatz_css_ort();
	update_option( 'tierhilfe_zusatz_css', '', false );
	if ( null === $ort ) {
		return false;
	}
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	if ( 'direct' !== get_filesystem_method() || ! WP_Filesystem() ) {
		return false;
	}
	global $wp_filesystem;
	if ( '' === trim( $css ) ) {
		if ( $wp_filesystem->exists( $ort['pfad'] ) ) {
			$wp_filesystem->delete( $ort['pfad'] );
		}
		return true;
	}
	if ( ! wp_mkdir_p( dirname( $ort['pfad'] ) ) ) {
		return false;
	}
	$kopf = "/* Tierhilfe: Zusätzliches CSS aus dem Customizer. Automatisch geschrieben, bitte im Customizer ändern. */\n";
	if ( ! $wp_filesystem->put_contents( $ort['pfad'], $kopf . wp_strip_all_tags( $css ), FS_CHMOD_FILE ) ) {
		return false;
	}
	update_option( 'tierhilfe_zusatz_css', md5( $css ), false );
	return true;
}

/**
 * Nach Customizer und Theme-Wechsel neu schreiben (Hooks übergeben Objekte, darum ohne Argument).
 */
function tierhilfe_zusatz_css_neu() {
	tierhilfe_zusatz_css_schreiben();
}
add_action( 'customize_save_after', 'tierhilfe_zusatz_css_neu' );
add_action( 'after_switch_theme', 'tierhilfe_zusatz_css_neu' );

/**
 * Beim Speichern des CSS-Beitrags direkt dessen Inhalt nehmen (die Zuordnung zum Theme entsteht erst danach).
 *
 * @param int     $id   Beitrags-ID.
 * @param WP_Post $post Beitrag vom Typ custom_css.
 */
function tierhilfe_zusatz_css_nach_speichern( $id, $post ) {
	if ( get_stylesheet() === $post->post_name ) {
		tierhilfe_zusatz_css_schreiben( (string) $post->post_content );
	}
}
add_action( 'save_post_custom_css', 'tierhilfe_zusatz_css_nach_speichern', 10, 2 );

/**
 * Im Backend nachziehen, falls das CSS anders als über den Customizer geändert wurde.
 */
function tierhilfe_zusatz_css_pruefen() {
	$css  = (string) wp_get_custom_css( get_stylesheet() );
	$soll = '' === trim( $css ) ? '' : md5( $css );
	if ( get_option( 'tierhilfe_zusatz_css', '' ) !== $soll ) {
		tierhilfe_zusatz_css_schreiben();
	}
}
add_action( 'admin_init', 'tierhilfe_zusatz_css_pruefen' );

/**
 * Frontend: Datei einbinden und die Inline-Ausgabe von WordPress abschalten – nur wenn die Datei aktuell ist.
 */
function tierhilfe_zusatz_css_laden() {
	if ( is_customize_preview() ) {
		return;
	}
	$css  = (string) wp_get_custom_css( get_stylesheet() );
	$hash = (string) get_option( 'tierhilfe_zusatz_css', '' );
	if ( '' === trim( $css ) || md5( $css ) !== $hash ) {
		return;
	}
	$ort = tierhilfe_zusatz_css_ort();
	if ( null === $ort || ! file_exists( $ort['pfad'] ) ) {
		return;
	}
	wp_enqueue_style( 'tierhilfe-zusatz', $ort['url'], array( 'tierhilfe' ), substr( $hash, 0, 10 ) );
	remove_action( 'wp_head', 'wp_custom_css_cb', 101 );
}
add_action( 'wp_enqueue_scripts', 'tierhilfe_zusatz_css_laden', 20 );
