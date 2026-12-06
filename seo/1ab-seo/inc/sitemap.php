<?php
/**
 * Sitemap, llms.txt (GEO), robots-Hinweise und Aufräumen bei Autoren.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Die Sitemap von WordPress bleibt; wir nehmen die Benutzer heraus (sie würden Anmeldenamen verraten)
 * und tragen das Änderungsdatum ein.
 */
add_filter(
	'wp_sitemaps_add_provider',
	function ( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	},
	10,
	2
);
add_filter(
	'wp_sitemaps_posts_entry',
	function ( $eintrag, $post ) {
		if ( $post instanceof WP_Post ) {
			$eintrag['lastmod'] = get_post_modified_time( 'c', true, $post );
		}
		return $eintrag;
	},
	10,
	2
);

/**
 * Autorenseiten gibt es nicht: Weiterleitung auf „Über mich“ oder die Startseite.
 * Die Benutzerliste der REST-Schnittstelle ist für Besucher nicht sichtbar.
 */
add_action(
	'template_redirect',
	function () {
		if ( ! is_author() ) {
			return;
		}
		$p     = ab_seo_profil();
		$seite = get_page_by_path( $p['autor_seite'] );
		wp_safe_redirect( $seite ? get_permalink( $seite ) : home_url( '/' ), 301 );
		exit;
	}
);
add_filter(
	'rest_endpoints',
	function ( $endpunkte ) {
		if ( ! is_user_logged_in() ) {
			foreach ( array( '/wp/v2/users', '/wp/v2/users/(?P<id>[\d]+)' ) as $weg ) {
				unset( $endpunkte[ $weg ] );
			}
		}
		return $endpunkte;
	}
);

/**
 * Text der llms.txt: kurze Beschreibung und alle Seiten nach Kategorie, damit KI-Assistenten die Inhalte finden.
 *
 * @return string
 */
function ab_seo_llms_text() {
	$p      = ab_seo_profil();
	$schluessel = 'ab_seo_llms_' . $p['sprache'];
	$alt    = get_transient( $schluessel );
	if ( is_string( $alt ) && '' !== $alt ) {
		return $alt;
	}
	$seiten = get_posts(
		array(
			'post_type'      => array( 'page', 'post' ),
			'post_status'    => 'publish',
			'posts_per_page' => 600,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		)
	);
	$gruppen = array();
	$start   = array();
	foreach ( $seiten as $s ) {
		$zeile = '- [' . wp_strip_all_tags( get_the_title( $s ) ) . '](' . get_permalink( $s ) . '): ' . ab_seo_beschreibung( $s );
		$kat   = get_the_category( $s->ID );
		if ( $kat && 'uncategorized' !== $kat[0]->slug ) {
			$gruppen[ $kat[0]->name ][] = $zeile;
		} else {
			$start[] = $zeile;
		}
	}
	ksort( $gruppen );
	$t  = '# ' . $p['name'] . "\n\n";
	$t .= '> ' . $p['beschreibung'] . "\n\n";
	$t .= ( 'de' === $p['sprache'] ? 'Sprache: Deutsch. ' : 'Language: English. ' );
	$t .= ( 'de' === $p['sprache'] ? 'Alle Artikel nennen ihre Quellen am Ende. Autor: ' : 'Every article lists its sources at the end. Author: ' ) . $p['autor'] . ".\n";
	if ( ! empty( $p['schwester'] ) ) {
		$t .= ( 'de' === $p['sprache'] ? 'Englische Fassung: ' : 'German version: ' ) . $p['schwester'] . "\n";
	}
	$t .= "\n";
	foreach ( $gruppen as $name => $zeilen ) {
		$t .= '## ' . $name . "\n\n" . implode( "\n", $zeilen ) . "\n\n";
	}
	if ( $start ) {
		$t .= '## ' . ( 'de' === $p['sprache'] ? 'Weitere Seiten' : 'More pages' ) . "\n\n" . implode( "\n", $start ) . "\n";
	}
	set_transient( $schluessel, $t, 12 * HOUR_IN_SECONDS );
	return $t;
}
add_action(
	'save_post',
	function () {
		delete_transient( 'ab_seo_llms_de' );
		delete_transient( 'ab_seo_llms_en' );
	}
);

/**
 * /llms.txt ausliefern (ohne Umschreiberegeln, funktioniert sofort).
 */
add_action(
	'wp',
	function () {
		$pfad = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		if ( '/llms.txt' !== $pfad || ab_seo_fremdes_seo() ) {
			return;
		}
		$text = ab_seo_llms_text();
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'X-Robots-Tag: noindex' );
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput -- reiner Text.
		exit;
	},
	1
);


/**
 * robots.txt: WordPress liefert eine eigene (mit Sitemap-Zeile), solange keine echte Datei im Hauptordner liegt.
 * Eine echte Datei (zum Beispiel vom Hoster oder Altsystem) hat Vorrang und verdeckt sie; wir können sie sichern (umbenennen).
 */
function ab_seo_robots_dateien() {
	$orte = array( ABSPATH );
	if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) ) {
		$orte[] = wp_unslash( $_SERVER['DOCUMENT_ROOT'] ); // phpcs:ignore WordPress.Security
	}
	$orte[] = dirname( untrailingslashit( ABSPATH ) );
	$gefunden = array();
	foreach ( $orte as $o ) {
		$d = trailingslashit( $o ) . 'robots.txt';
		if ( @file_exists( $d ) && ! in_array( $d, $gefunden, true ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$gefunden[] = $d;
		}
	}
	return $gefunden;
}

/**
 * Benennt echte robots.txt-Dateien um, damit die von WordPress ausgelieferte gilt. Die alte Datei bleibt als Sicherung erhalten.
 *
 * @return string Meldung.
 */
function ab_seo_robots_sichern() {
	$dateien = ab_seo_robots_dateien();
	if ( ! $dateien ) {
		return 'Keine echte robots.txt gefunden (gesucht in ' . ABSPATH . ' und im Dokumentenstamm). Sie liegt woanders; bitte beim Hoster nachsehen.';
	}
	$meldung = array();
	foreach ( $dateien as $datei ) {
		$ziel = dirname( $datei ) . '/robots-alt-' . gmdate( 'Ymd-His' ) . '.txt.bak';
		if ( ! is_writable( dirname( $datei ) ) || ! @rename( $datei, $ziel ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$meldung[] = $datei . ': nicht umbenennbar (keine Schreibrechte). Bitte beim Hoster im Dateimanager löschen oder umbenennen.';
		} else {
			$meldung[] = $datei . ' wurde als ' . basename( $ziel ) . ' gesichert.';
		}
	}
	return implode( ' ', $meldung );
}

add_filter(
	'robots_txt',
	function ( $text, $oeffentlich ) {
		if ( ! $oeffentlich ) {
			return $text;
		}
		if ( false === stripos( $text, 'Sitemap:' ) ) {
			$text = rtrim( $text ) . "\n\nSitemap: " . home_url( '/wp-sitemap.xml' ) . "\n";
		}
		return $text;
	},
	99,
	2
);
