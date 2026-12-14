<?php
/**
 * Indexierung: noindex je Seite, Canonical, Sitemap-Ausschluss, automatische Weiterleitung bei geänderter Adresse, IndexNow.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * noindex je Seite (Häkchen im Editor).
 */
add_filter(
	'wp_robots',
	function ( $r ) {
		if ( ab_seo_fremdes_seo() || ! is_singular() ) {
			return $r;
		}
		if ( '1' === (string) get_post_meta( get_queried_object_id(), '_ab_seo_noindex', true ) ) {
			$r['noindex'] = true;
			$r['follow']  = true;
			unset( $r['index'] );
		}
		return $r;
	},
	30
);

/**
 * Seiten mit noindex nicht in die Sitemap.
 */
add_filter(
	'wp_sitemaps_posts_query_args',
	function ( $args ) {
		$args['meta_query'] = isset( $args['meta_query'] ) ? $args['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery
		$args['meta_query'][] = array(
			'key'     => '_ab_seo_noindex',
			'compare' => 'NOT EXISTS',
		);
		// Seiten mit anderer Hauptadresse (Canonical) gehören nicht in die Sitemap (0.18.0).
		$args['meta_query'][] = array(
			'relation' => 'OR',
			array(
				'key'     => '_ab_seo_canonical',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => '_ab_seo_canonical',
				'value'   => '',
				'compare' => '=',
			),
		);
		return $args;
	}
);

/**
 * Eigene Hauptadresse (Canonical).
 */
add_filter(
	'get_canonical_url',
	function ( $url, $post ) {
		if ( ab_seo_fremdes_seo() || ! $post instanceof WP_Post ) {
			return $url;
		}
		$c = trim( (string) get_post_meta( $post->ID, '_ab_seo_canonical', true ) );
		return '' !== $c ? $c : $url;
	},
	10,
	2
);

/**
 * Alte Adresse merken, bevor ein veröffentlichter Beitrag gespeichert wird.
 */
add_action(
	'pre_post_update',
	function ( $id ) {
		$p = get_post( $id );
		if ( $p && 'publish' === $p->post_status && in_array( $p->post_type, array( 'post', 'page' ), true ) ) {
			$GLOBALS['ab_seo_alte_adresse'][ $id ] = get_permalink( $p );
		}
	}
);

/**
 * Änderte sich die Adresse eines veröffentlichten Beitrags, trägt das Plugin die Weiterleitung selbst ein.
 */
add_action(
	'post_updated',
	function ( $id, $nach ) {
		if ( empty( $GLOBALS['ab_seo_alte_adresse'][ $id ] ) || 'publish' !== $nach->post_status ) {
			return;
		}
		$alt = $GLOBALS['ab_seo_alte_adresse'][ $id ];
		$neu = get_permalink( $nach );
		if ( $neu && ab_seo_wl_pfad( $alt ) !== ab_seo_wl_pfad( $neu ) ) {
			ab_seo_wl_hinzu( $alt, $neu );
		}
	},
	10,
	2
);

/**
 * Weiterleitung zur Liste hinzufügen, ohne Ketten und Schleifen.
 *
 * @param string $alt Alte Adresse.
 * @param string $neu Neue Adresse.
 */
function ab_seo_wl_hinzu( $alt, $neu ) {
	$pa    = ab_seo_wl_pfad( $alt );
	$pn    = ab_seo_wl_pfad( $neu );
	$neu_p = wp_parse_url( $neu, PHP_URL_PATH );
	$neu_p = $neu_p ? $neu_p : '/';
	$zeilen = array();
	foreach ( preg_split( '/\R/', (string) get_option( 'ab_seo_weiterleitungen', '' ) ) as $z ) {
		$z = trim( $z );
		if ( '' === $z ) {
			continue;
		}
		if ( '#' !== $z[0] ) {
			$t = preg_split( '/\s*(?:→|=>|->|\s)\s*/u', $z, 2 );
			if ( 2 === count( $t ) ) {
				if ( ab_seo_wl_pfad( $t[0] ) === $pn ) {
					continue; // Zurückgeändert: alte Weiterleitung auf die jetzt gültige Adresse entfällt.
				}
				if ( ab_seo_wl_pfad( $t[1] ) === $pa ) {
					$z = ab_seo_wl_pfad( $t[0] ) . ' → ' . $neu_p; // Keine Ketten.
				}
			}
		}
		$zeilen[] = $z;
	}
	$schon = false;
	foreach ( $zeilen as $z ) {
		if ( 0 === strpos( $z, $pa . ' ' ) ) {
			$schon = true;
		}
	}
	if ( ! $schon ) {
		$zeilen[] = $pa . ' → ' . $neu_p;
	}
	update_option( 'ab_seo_weiterleitungen', implode( "\n", $zeilen ) );
}

/**
 * IndexNow: neue und geänderte Seiten sofort an Bing und andere Suchmaschinen melden (nur wenn eingeschaltet).
 */
add_action(
	'admin_init',
	function () {
		register_setting( 'ab_seo', 'ab_seo_indexnow', array( 'sanitize_callback' => 'absint' ) );
	}
);
add_action(
	'ab_seo_einstellungen_felder',
	function () {
		echo '<h2>IndexNow</h2><p><label><input type="checkbox" name="ab_seo_indexnow" value="1"' . checked( 1, (int) get_option( 'ab_seo_indexnow', 0 ), false ) . '> Neue und geänderte Artikel sofort an Bing und andere Suchmaschinen melden (Google nutzt IndexNow nicht). Gesendet wird nur die Adresse des Artikels.</label></p>';
	}
);

/**
 * Schlüssel für IndexNow (wird einmal erzeugt).
 *
 * @return string
 */
function ab_seo_indexnow_key() {
	$k = (string) get_option( 'ab_seo_indexnow_key', '' );
	if ( '' === $k ) {
		$k = wp_generate_password( 32, false, false );
		update_option( 'ab_seo_indexnow_key', $k, false );
	}
	return $k;
}

/**
 * Schlüsseldatei unter /<schlüssel>.txt ausliefern.
 */
add_action(
	'init',
	function () {
		if ( ! get_option( 'ab_seo_indexnow', 0 ) || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$pfad = trim( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$k    = ab_seo_indexnow_key();
		if ( $pfad === $k . '.txt' ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo esc_html( $k );
			exit;
		}
	}
);

add_action(
	'wp_after_insert_post',
	function ( $id, $post ) {
		if ( ! get_option( 'ab_seo_indexnow', 0 ) || 'publish' !== $post->post_status || ! in_array( $post->post_type, array( 'post', 'page' ), true ) || wp_is_post_revision( $id ) ) {
			return;
		}
		if ( '1' === (string) get_post_meta( $id, '_ab_seo_noindex', true ) || '' !== (string) $post->post_password ) {
			return;
		}
		$k = ab_seo_indexnow_key();
		wp_remote_post(
			'https://api.indexnow.org/indexnow',
			array(
				'timeout'  => 5,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'     => wp_json_encode(
					array(
						'host'        => wp_parse_url( home_url(), PHP_URL_HOST ),
						'key'         => $k,
						'keyLocation' => home_url( '/' . $k . '.txt' ),
						'urlList'     => array( get_permalink( $post ) ),
					)
				),
			)
		);
	},
	20,
	2
);
