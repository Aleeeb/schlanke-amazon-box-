<?php
/**
 * Plugin Name: 1AB SEO & Social
 * Description: Schlanker Ersatz für Yoast: SEO-Titel und Beschreibung, Open Graph, Schema.org, Sitemap, hreflang, GEO (llms.txt), Social-Profile, Autorenbox, Schlusskarte, Kommentarfeld, Widgets (Affiliate-Hinweis, Naturschutz-Boxen) und Ersteinrichtung (Logo, Menüs, Seitenleiste, Fußzeile), Weiterleitungen, SEO-Ampel und GEO-Check, Editor-Prüfung mit Keywords und Synonymen, Lesbarkeit, GEO je Artikel, interne Links, Kannibalisierungsschutz, Weiterleitung bei Adressänderung, noindex und IndexNow.
 * Version: 0.12.0
 * Author: Alexander Böckmann
 * License: GPL-2.0-or-later
 * Text Domain: 1ab-seo
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AB_SEO_VERSION', '0.12.0' );
define( 'AB_SEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'AB_SEO_URL', plugin_dir_url( __FILE__ ) );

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

require_once AB_SEO_DIR . 'inc/profil.php';
require_once AB_SEO_DIR . 'inc/profil-seite.php';
if ( ab_seo_nur_umzug() ) {
	require_once AB_SEO_DIR . 'inc/seo.php';
	require_once AB_SEO_DIR . 'inc/weiterleitungen.php';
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
	require_once AB_SEO_DIR . 'inc/einrichtung.php';
	foreach ( array( 'seo', 'schema', 'sitemap', 'seitenleiste', 'weiterleitungen', 'robots', 'erweitert', 'umzug', 'ampel', 'pruefung', 'links', 'kannibalisierung', 'editor', 'indexierung' ) as $ab_seo_teil ) {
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
