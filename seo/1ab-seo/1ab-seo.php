<?php
/**
 * Plugin Name: 1AB SEO & Social
 * Description: Schlanker Ersatz für Yoast: SEO-Titel und Beschreibung, Open Graph, Schema.org, Sitemap, hreflang, GEO (llms.txt), Social-Profile, Autorenbox, Schlusskarte, Kommentarfeld, Widgets (Affiliate-Hinweis, Naturschutz-Boxen) und Ersteinrichtung (Logo, Menüs, Seitenleiste, Fußzeile), Weiterleitungen, SEO-Ampel und GEO-Check, Editor-Prüfung mit Keywords und Synonymen, Lesbarkeit, GEO je Artikel, interne Links, Kannibalisierungsschutz, Weiterleitung bei Adressänderung, noindex und IndexNow, Eckpfeiler-Artikel, Anhangsseiten-Weiterleitung und Prüfung der Weiterleitungen auf Ketten und Schleifen, 404-Monitor und Prüfung kaputter interner Links.
 * Version: 0.22.6
 * Author: Alexander Böckmann
 * License: GPL-2.0-or-later
 * Text Domain: 1ab-seo
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AB_SEO_VERSION', '0.22.6' );
define( 'AB_SEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'AB_SEO_URL', plugin_dir_url( __FILE__ ) );

require_once AB_SEO_DIR . 'inc/updater.php';
require_once AB_SEO_DIR . 'inc/recherche.php';

/**
 * Läuft noch ein anderes SEO-Plugin (Yoast, Rank Math, SEOPress)? Dann startet 1AB SEO nur im Umzugsmodus:
 * kein Eingriff in Seiten, Menüs, Widgets oder Kommentare, nur der Reiter „Umzug von Yoast“ (ab 0.10.0).
 * Hier wird die Liste der aktiven Plugins gelesen, weil die anderen Plugins zu diesem Zeitpunkt noch nicht geladen sind.
 *
 * @return bool
 */
function ab_seo_nur_umzug() {
	static $ja = null;
	if ( null === $ja ) {
		$ja = false;
		$aktiv = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$aktiv = array_merge( $aktiv, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		foreach ( $aktiv as $p ) {
			if ( preg_match( '~^(wordpress-seo|wordpress-seo-premium|seo-by-rank-math|wp-seopress)/~', (string) $p ) ) {
				$ja = true;
				break;
			}
		}
	}
	return $ja;
}

/**
 * Vorschau ohne Yoast (ab 0.13.0): Im Umzugsmodus kann der Admin im Reiter „Umzug von Yoast“ eine Vorschau einschalten.
 * Sie gilt nur für den Browser mit dem passenden Cookie (zufälliger Schlüssel), nur im Frontend, und wird nie zwischengespeichert.
 *
 * @return bool
 */
function ab_seo_vorschau() {
	static $ja = null;
	if ( null === $ja ) {
		$schluessel = (string) get_option( 'ab_seo_vorschau_schluessel', '' );
		$cookie     = isset( $_COOKIE['ab_seo_vorschau'] ) ? (string) wp_unslash( $_COOKIE['ab_seo_vorschau'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$ja         = ab_seo_nur_umzug() && strlen( $schluessel ) >= 32 && hash_equals( $schluessel, $cookie ) && ! is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	}
	return $ja;
}

require_once AB_SEO_DIR . 'inc/profil.php';
require_once AB_SEO_DIR . 'inc/profil-seite.php';
if ( ab_seo_vorschau() ) {
	// Nicht zwischenspeichern und Yoasts Kopf-Ausgabe abschalten, damit nur 1AB SEO zu sehen ist.
	add_action( 'send_headers', 'nocache_headers' );
	add_filter( 'wpseo_frontend_presenters', '__return_empty_array', 99 );
	add_filter( 'wpseo_json_ld_output', '__return_false', 99 );
	// Yoasts Titel-Filter entfernen (Klassen mit Yoast/WPSEO im Namen), damit der Titel von 1AB SEO zu sehen ist.
	add_action(
		'wp',
		function () {
			global $wp_filter;
			foreach ( array( 'pre_get_document_title', 'document_title_parts', 'wp_title', 'document_title_separator' ) as $hook ) {
				if ( empty( $wp_filter[ $hook ] ) ) {
					continue;
				}
				foreach ( $wp_filter[ $hook ]->callbacks as $prio => $liste ) {
					foreach ( $liste as $cb ) {
						$f = $cb['function'];
						$klasse = is_array( $f ) && is_object( $f[0] ) ? get_class( $f[0] ) : ( is_array( $f ) && is_string( $f[0] ) ? $f[0] : '' );
						if ( '' !== $klasse && preg_match( '/yoast|wpseo/i', $klasse ) ) {
							remove_filter( $hook, $f, $prio );
						}
					}
				}
			}
			// Yoast nimmt den <title> von WordPress heraus und gibt ihn selbst aus; in der Vorschau wieder einsetzen.
			if ( current_theme_supports( 'title-tag' ) && false === has_action( 'wp_head', '_wp_render_title_tag' ) ) {
				add_action( 'wp_head', '_wp_render_title_tag', 1 );
			}
			// Ebenso die Canonical-Adresse von WordPress.
			if ( false === has_action( 'wp_head', 'rel_canonical' ) ) {
				add_action( 'wp_head', 'rel_canonical' );
			}
		},
		99
	);
	add_action(
		'wp_footer',
		function () {
			echo '<div style="position:fixed;left:12px;bottom:12px;z-index:99999;background:#1d6b4a;color:#fff;padding:8px 12px;border-radius:8px;font:14px/1.3 sans-serif;box-shadow:0 2px 8px rgba(0,0,0,.25)">Vorschau 1AB SEO ohne Yoast – nur für dich sichtbar</div>';
		}
	);
}
if ( ab_seo_nur_umzug() && ! ab_seo_vorschau() ) {
	require_once AB_SEO_DIR . 'inc/seo.php';
	require_once AB_SEO_DIR . 'inc/weiterleitungen.php';
	require_once AB_SEO_DIR . 'inc/robots.php';
	require_once AB_SEO_DIR . 'inc/umzug.php';
	add_action(
		'admin_menu',
		function () {
			add_menu_page(
				'1AB SEO & Social',
				'1AB SEO',
				'manage_options',
				'ab-seo',
				function () {
					$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
					'profil' === $tab ? ab_seo_profil_seite() : ab_seo_umzug_seite();
				},
				'dashicons-search',
				'58.7'
			);
		}
	);
	add_action(
		'admin_notices',
		function () {
			$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $s && 'plugins' === $s->id && current_user_can( 'manage_options' ) ) {
				echo '<div class="notice notice-info"><p>1AB SEO läuft im Umzugsmodus, solange ein anderes SEO-Plugin aktiv ist. Es ändert nichts an der Seite. <a href="' . esc_url( admin_url( 'admin.php?page=ab-seo' ) ) . '">Zum Umzug von Yoast</a></p></div>';
			}
		}
	);
} else {
	require_once AB_SEO_DIR . 'inc/widgets.php';
	require_once AB_SEO_DIR . 'inc/autor.php';
	require_once AB_SEO_DIR . 'inc/frontend.php';
	require_once AB_SEO_DIR . 'inc/knopftest.php';
	require_once AB_SEO_DIR . 'inc/uebernahme.php';
	require_once AB_SEO_DIR . 'inc/dankkarte.php';
	require_once AB_SEO_DIR . 'inc/einrichtung.php';
	foreach ( array( 'seo', 'schema', 'sitemap', 'seitenleiste', 'weiterleitungen', 'robots', 'erweitert', 'umzug', 'ampel', 'pruefung', 'links', 'kannibalisierung', 'editor', 'keyword-uebersicht', 'indexierung', 'anhang', 'monitor404', 'linkpruefung' ) as $ab_seo_teil ) {
		if ( file_exists( AB_SEO_DIR . 'inc/' . $ab_seo_teil . '.php' ) ) {
			require_once AB_SEO_DIR . 'inc/' . $ab_seo_teil . '.php';
		}
	}
}

register_activation_hook(
	__FILE__,
	function () {
		// Im Umzugsmodus (anderes SEO-Plugin aktiv) keine Ersteinrichtung: Menüs und Widgets bleiben, wie sie sind.
		if ( ab_seo_nur_umzug() || get_option( 'wpseo_titles' ) ) {
			update_option( 'ab_seo_eingerichtet', 'umzug' );
			return;
		}
		if ( function_exists( 'ab_seo_aktivierung' ) ) {
			ab_seo_aktivierung();
		}
	}
);
