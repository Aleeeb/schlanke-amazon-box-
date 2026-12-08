<?php
/**
 * Plugin Name: 1AB SEO & Social
 * Description: Schlanker Ersatz für Yoast: SEO-Titel und Beschreibung, Open Graph, Schema.org, Sitemap, hreflang, GEO (llms.txt), Social-Profile, Autorenbox, Kommentarfeld, Widgets (Affiliate-Hinweis, Naturschutz-Boxen) und Ersteinrichtung (Logo, Menüs, Seitenleiste, Fußzeile), Weiterleitungen, SEO-Ampel und GEO-Check, Editor-Prüfung mit Keywords und Synonymen, Lesbarkeit, GEO je Artikel, interne Links, Kannibalisierungsschutz, Weiterleitung bei Adressänderung, noindex und IndexNow.
 * Version: 0.9.1
 * Author: Alexander Böckmann
 * License: GPL-2.0-or-later
 * Text Domain: 1ab-seo
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AB_SEO_VERSION', '0.9.1' );
define( 'AB_SEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'AB_SEO_URL', plugin_dir_url( __FILE__ ) );

require_once AB_SEO_DIR . 'inc/profil.php';
require_once AB_SEO_DIR . 'inc/widgets.php';
require_once AB_SEO_DIR . 'inc/autor.php';
require_once AB_SEO_DIR . 'inc/frontend.php';
require_once AB_SEO_DIR . 'inc/einrichtung.php';
foreach ( array( 'seo', 'schema', 'sitemap', 'seitenleiste', 'weiterleitungen', 'robots', 'ampel', 'pruefung', 'links', 'kannibalisierung', 'editor', 'indexierung' ) as $ab_seo_teil ) {
	if ( file_exists( AB_SEO_DIR . 'inc/' . $ab_seo_teil . '.php' ) ) {
		require_once AB_SEO_DIR . 'inc/' . $ab_seo_teil . '.php';
	}
}

register_activation_hook( __FILE__, 'ab_seo_aktivierung' );
