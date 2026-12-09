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
	$sprachen = array( 'de' => array( 'Deutsch', 'German' ), 'en' => array( 'Englisch', 'English' ), 'es' => array( 'Spanisch', 'Spanish' ), 'fr' => array( 'Französisch', 'French' ), 'it' => array( 'Italienisch', 'Italian' ) );
	$de_l     = 'de' === $p['sprache'];
	$sp_name  = function ( $k ) use ( $sprachen, $de_l ) {
		return isset( $sprachen[ $k ] ) ? $sprachen[ $k ][ $de_l ? 0 : 1 ] : $k;
	};
	$t .= ( $de_l ? 'Sprache: ' : 'Language: ' ) . $sp_name( $p['sprache'] ) . '. ';
	$t .= ( $de_l ? 'Alle Artikel nennen ihre Quellen am Ende.' : 'Every article lists its sources at the end.' ) . ( '' !== (string) $p['autor'] ? ( $de_l ? ' Autor: ' : ' Author: ' ) . $p['autor'] . '.' : '' ) . "\n";
	if ( ! empty( $p['schwester'] ) ) {
		$t .= ( $de_l ? 'Fassung auf ' : 'Version in ' ) . $sp_name( ! empty( $p['schwester_sprache'] ) ? $p['schwester_sprache'] : ( $de_l ? 'en' : 'de' ) ) . ': ' . $p['schwester'] . "\n";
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


