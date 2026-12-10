<?php
/**
 * Erweiterte Angaben (ab 0.10.0), die vor allem aus dem Yoast-Umzug kommen:
 * nofollow und erweiterte Robots je Seite, SEO-Angaben bei Kategorien und Schlagwörtern,
 * Bestätigungscodes, Archiv-Einstellungen, Trennzeichen, Hauptkategorie in Adressen,
 * Weiterleitung der alten Yoast-Sitemap und Brotkrumen als Ersatz für yoast_breadcrumb().
 *
 * Alles greift nur, wenn kein fremdes SEO-Plugin aktiv ist.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trennzeichen im Seitentitel.
 */
add_filter(
	'document_title_separator',
	function ( $sep ) {
		return ab_seo_fremdes_seo() ? $sep : ab_seo_trenner();
	},
	999 // Spät, damit Theme oder andere Plugins das eigene Trennzeichen nicht überschreiben.
);

/**
 * Robots je Seite, Kategorie und Archiv.
 */
add_filter(
	'wp_robots',
	function ( $r ) {
		if ( ab_seo_fremdes_seo() ) {
			return $r;
		}
		$noindex = false;
		if ( is_singular() ) {
			$id = get_queried_object_id();
			if ( '1' === (string) get_post_meta( $id, '_ab_seo_nofollow', true ) ) {
				$r['nofollow'] = true;
				unset( $r['follow'] );
			}
			foreach ( array_filter( explode( ',', (string) get_post_meta( $id, '_ab_seo_robots', true ) ) ) as $w ) {
				$r[ trim( $w ) ] = true;
			}
			$arch = (array) get_option( 'ab_seo_archive', array() );
			if ( isset( $arch[ 'typ-' . get_post_type( $id ) ] ) ) {
				$noindex = true;
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			$arch = (array) get_option( 'ab_seo_archive', array() );
			if ( '1' === (string) get_term_meta( $term->term_id, '_ab_seo_noindex', true ) || isset( $arch[ 'tax-' . $term->taxonomy ] ) ) {
				$noindex = true;
			}
		} elseif ( is_author() || is_date() ) {
			$arch = (array) get_option( 'ab_seo_archive', array() );
			$k    = is_author() ? 'autor' : 'datum';
			if ( isset( $arch[ $k ] ) ) {
				$noindex = true;
			}
		}
		if ( $noindex ) {
			$r['noindex'] = true;
			$r['follow']  = empty( $r['nofollow'] );
			unset( $r['index'] );
		}
		return $r;
	},
	40
);

/**
 * Abgeschaltete Archive (Autor, Datum) auf die Startseite leiten, wie bei Yoast.
 */
add_action(
	'template_redirect',
	function () {
		if ( ab_seo_fremdes_seo() ) {
			return;
		}
		$arch = (array) get_option( 'ab_seo_archive', array() );
		if ( ( is_author() && isset( $arch['autor'] ) && 'aus' === $arch['autor'] ) || ( is_date() && isset( $arch['datum'] ) && 'aus' === $arch['datum'] ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}
);

/**
 * Sitemap: Seiten mit noindex-Inhaltstyp, Kategorien mit noindex und abgeschaltete Autoren weglassen.
 */
add_filter(
	'wp_sitemaps_add_provider',
	function ( $anbieter, $name ) {
		$arch = (array) get_option( 'ab_seo_archive', array() );
		if ( 'users' === $name && isset( $arch['autor'] ) ) {
			return false;
		}
		return $anbieter;
	},
	10,
	2
);
add_filter(
	'wp_sitemaps_taxonomies',
	function ( $tax ) {
		$arch = (array) get_option( 'ab_seo_archive', array() );
		foreach ( array_keys( $tax ) as $t ) {
			if ( isset( $arch[ 'tax-' . $t ] ) ) {
				unset( $tax[ $t ] );
			}
		}
		return $tax;
	}
);
add_filter(
	'wp_sitemaps_post_types',
	function ( $typen ) {
		$arch = (array) get_option( 'ab_seo_archive', array() );
		foreach ( array_keys( $typen ) as $t ) {
			if ( isset( $arch[ 'typ-' . $t ] ) ) {
				unset( $typen[ $t ] );
			}
		}
		return $typen;
	}
);
add_filter(
	'wp_sitemaps_taxonomies_query_args',
	function ( $args ) {
		$args['meta_query'] = isset( $args['meta_query'] ) ? $args['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery
		$args['meta_query'][] = array(
			'key'     => '_ab_seo_noindex',
			'compare' => 'NOT EXISTS',
		);
		return $args;
	}
);

/**
 * Canonical für Kategorien und Schlagwörter (WordPress gibt dort selbst keinen aus).
 */
add_action(
	'wp_head',
	function () {
		if ( ab_seo_fremdes_seo() ) {
			return;
		}
		// Startseite mit Beitragsliste: WordPress gibt dort selbst keine Canonical-Adresse aus (Yoast schon).
		if ( is_front_page() && is_home() ) {
			echo '<link rel="canonical" href="' . esc_url( is_paged() ? get_pagenum_link( (int) get_query_var( 'paged' ) ) : home_url( '/' ) ) . '" />' . "\n";
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$c = trim( (string) get_term_meta( get_queried_object_id(), '_ab_seo_canonical', true ) );
			if ( '' === $c ) {
				// Eigene Adresse der Kategorie (ab 0.14.2), bei Folgeseiten mit Seitenzahl.
				$c = is_paged() ? get_pagenum_link( (int) get_query_var( 'paged' ) ) : get_term_link( get_queried_object() );
				$c = is_wp_error( $c ) ? '' : $c;
			}
			if ( '' !== $c ) {
				echo '<link rel="canonical" href="' . esc_url( $c ) . '" />' . "\n";
			}
		}
		// Bestätigungscodes (Search Console, Bing usw.) nur auf der Startseite.
		if ( is_front_page() ) {
			$namen = array(
				'google'    => 'google-site-verification',
				'bing'      => 'msvalidate.01',
				'yandex'    => 'yandex-verification',
				'baidu'     => 'baidu-site-verification',
				'pinterest' => 'p:domain_verify',
			);
			foreach ( (array) get_option( 'ab_seo_verifizierung', array() ) as $k => $code ) {
				if ( isset( $namen[ $k ] ) && '' !== trim( (string) $code ) ) {
					echo '<meta name="' . esc_attr( $namen[ $k ] ) . '" content="' . esc_attr( trim( (string) $code ) ) . '" />' . "\n";
				}
			}
		}
	},
	4
);

/**
 * Hauptkategorie in Beitragsadressen mit %category% (wie Yoast), damit sich keine Adresse ändert.
 */
add_filter(
	'post_link_category',
	function ( $kat, $kats, $post ) {
		if ( ab_seo_fremdes_seo() || ! $post ) {
			return $kat;
		}
		$h = (int) get_post_meta( $post->ID, '_ab_seo_hauptkategorie', true );
		if ( $h ) {
			foreach ( (array) $kats as $k ) {
				if ( (int) $k->term_id === $h ) {
					return $k;
				}
			}
		}
		return $kat;
	},
	10,
	3
);

/**
 * Alte Yoast-Sitemaps auf die Sitemap von WordPress leiten.
 */
add_action(
	'template_redirect',
	function () {
		if ( ab_seo_fremdes_seo() || ! is_404() ) {
			return;
		}
		$pfad = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		if ( preg_match( '~/(sitemap_index|[a-z0-9_-]+-sitemap[0-9]*)\.xml$~i', $pfad ) ) {
			wp_safe_redirect( home_url( '/wp-sitemap.xml' ), 301 );
			exit;
		}
	},
	1
);

/**
 * Hauptkategorie eines Beitrags (eigene Angabe, sonst erste Kategorie).
 *
 * @param int $id Beitrag.
 * @return WP_Term|null
 */
function ab_seo_hauptkategorie( $id ) {
	$h = (int) get_post_meta( $id, '_ab_seo_hauptkategorie', true );
	if ( $h ) {
		$t = get_term( $h, 'category' );
		if ( $t && ! is_wp_error( $t ) ) {
			return $t;
		}
	}
	$k = get_the_category( $id );
	return $k ? $k[0] : null;
}

/**
 * Brotkrumen-Zeile als HTML (Start › Kategorie › Titel).
 *
 * @return string
 */
function ab_seo_brotkrumen_html() {
	if ( is_front_page() ) {
		return '';
	}
	$teile  = array( array( ab_seo_tx( array( 'de' => 'Start', 'en' => 'Home', 'es' => 'Inicio', 'fr' => 'Accueil' ) ), home_url( '/' ) ) );
	$krume  = function ( $id, $typ ) {
		$k = trim( (string) ( 'post' === $typ ? get_post_meta( $id, '_ab_seo_krume', true ) : get_term_meta( $id, '_ab_seo_krume', true ) ) );
		return $k;
	};
	if ( is_singular() ) {
		$post = get_queried_object();
		if ( 'post' === $post->post_type ) {
			$kat = ab_seo_hauptkategorie( $post->ID );
			if ( $kat ) {
				$name    = $krume( $kat->term_id, 'term' );
				$teile[] = array( '' !== $name ? $name : $kat->name, get_term_link( $kat ) );
			}
		}
		foreach ( array_reverse( get_post_ancestors( $post ) ) as $e ) {
			$name    = $krume( $e, 'post' );
			$teile[] = array( '' !== $name ? $name : get_the_title( $e ), get_permalink( $e ) );
		}
		$name    = $krume( $post->ID, 'post' );
		$teile[] = array( '' !== $name ? $name : get_the_title( $post ), '' );
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$t       = get_queried_object();
		$name    = $krume( $t->term_id, 'term' );
		$teile[] = array( '' !== $name ? $name : $t->name, '' );
	} elseif ( is_search() ) {
		$teile[] = array( ab_seo_tx( array( 'de' => 'Suche: ', 'en' => 'Search: ', 'es' => 'Búsqueda: ', 'fr' => 'Recherche : ' ) ) . get_search_query(), '' );
	} elseif ( is_404() ) {
		$teile[] = array( ab_seo_tx( array( 'de' => 'Nicht gefunden', 'en' => 'Not found', 'es' => 'No encontrado', 'fr' => 'Introuvable' ) ), '' );
	} else {
		$teile[] = array( wp_strip_all_tags( get_the_archive_title() ), '' );
	}
	$html = array();
	foreach ( $teile as $t ) {
		$html[] = '' !== $t[1] && ! is_wp_error( $t[1] ) ? '<a href="' . esc_url( $t[1] ) . '">' . esc_html( wp_strip_all_tags( $t[0] ) ) . '</a>' : '<span class="breadcrumb_last" aria-current="page">' . esc_html( wp_strip_all_tags( $t[0] ) ) . '</span>';
	}
	return '<span>' . implode( ' » ', $html ) . '</span>';
}

/**
 * Ersatz für yoast_breadcrumb(), falls das Theme die Funktion aufruft und Yoast nicht mehr aktiv ist.
 * Wird erst nach dem Laden aller Plugins angelegt, damit Yoast Vorrang hat.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( function_exists( 'yoast_breadcrumb' ) ) {
			return;
		}
		/**
		 * Brotkrumen wie bei Yoast.
		 *
		 * @param string $vor     HTML davor.
		 * @param string $nach    HTML danach.
		 * @param bool   $ausgabe Ausgeben (true) oder zurückgeben.
		 * @return string|void
		 */
		function yoast_breadcrumb( $vor = '', $nach = '', $ausgabe = true ) { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO
			$html = ab_seo_brotkrumen_html();
			$html = '' !== $html ? $vor . $html . $nach : '';
			if ( $ausgabe ) {
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- oben maskiert.
				return;
			}
			return $html;
		}
		/*
		 * Themes wie Neve fragen nach function_exists( 'yoast_breadcrumb' ) direkt
		 * WPSEO_Options::get( 'breadcrumbs-enable' ) ab, ohne zu prüfen, ob es die Klasse gibt.
		 * Ohne Yoast wäre das ein Fehler 500 auf allen Seiten mit Seitentitel. Der Ersatz liest
		 * die von Yoast gespeicherten Einstellungen (bleiben beim Deaktivieren erhalten).
		 */
		if ( ! class_exists( 'WPSEO_Options' ) ) {
			require_once __DIR__ . '/wpseo-options-ersatz.php';
		}
	},
	99
);
