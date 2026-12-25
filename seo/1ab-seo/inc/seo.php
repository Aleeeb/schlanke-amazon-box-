<?php
/**
 * SEO: Titel, Beschreibung, Open Graph, Twitter-Karte, Robots-Hinweise, Feld im Editor.
 * Wird übersprungen, wenn Yoast oder Rank Math aktiv sind.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Läuft ein anderes SEO-Plugin? Dann geben wir nichts aus.
 *
 * @return bool
 */
function ab_seo_fremdes_seo() {
	if ( function_exists( 'ab_seo_vorschau' ) && ab_seo_vorschau() ) {
		return false; // Vorschau ohne Yoast (nur im Browser des Admins, siehe 1ab-seo.php).
	}
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'SEOPRESS_VERSION' );
}

/**
 * Text kürzen, am Wortende, mit Auslassungszeichen.
 *
 * @param string $text   Text.
 * @param int    $laenge Höchstlänge.
 * @return string
 */
function ab_seo_kuerzen( $text, $laenge = 155 ) {
	$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ) );
	if ( mb_strlen( $text ) <= $laenge ) {
		return $text;
	}
	$kurz = mb_substr( $text, 0, $laenge - 1 );
	$pos  = mb_strrpos( $kurz, ' ' );
	if ( false !== $pos && $pos > $laenge * 0.6 ) {
		$kurz = mb_substr( $kurz, 0, $pos );
	}
	return rtrim( $kurz, " ,;:.–-" ) . '…';
}

/**
 * Erster brauchbarer Absatz eines Inhalts (ohne „Kurz gesagt“-Kopf, ohne Fettdruck-Überschriften).
 *
 * @param string $html Inhalt.
 * @return string
 */
function ab_seo_erster_absatz( $html ) {
	if ( ! preg_match_all( '~<p[^>]*>(.*?)</p>~is', (string) $html, $treffer ) ) {
		return '';
	}
	foreach ( $treffer[1] as $p ) {
		$t = trim( html_entity_decode( wp_strip_all_tags( $p ), ENT_QUOTES, 'UTF-8' ) );
		if ( mb_strlen( $t ) < 60 || preg_match( '/^(Kurz gesagt|In short|Quellen|Sources)/iu', $t ) ) {
			continue;
		}
		return $t;
	}
	return '';
}

/**
 * Meta-Beschreibung für die aktuelle Seite.
 *
 * @param WP_Post|null $post Beitrag oder Seite.
 * @return string
 */
function ab_seo_beschreibung( $post = null ) {
	$p = ab_seo_profil();
	if ( is_front_page() || is_home() ) {
		return $p['beschreibung'];
	}
	if ( $post instanceof WP_Post ) {
		$hand = trim( (string) get_post_meta( $post->ID, '_ab_seo_beschr', true ) );
		if ( '' !== $hand ) {
			return ab_seo_kuerzen( $hand, 170 );
		}
		if ( '' !== trim( (string) $post->post_excerpt ) ) {
			return ab_seo_kuerzen( $post->post_excerpt, 170 );
		}
		$auto = ab_seo_erster_absatz( $post->post_content );
		if ( '' !== $auto ) {
			return ab_seo_kuerzen( $auto, 170 );
		}
	}
	if ( is_category() || is_tag() || is_tax() ) {
		$eigen = trim( (string) get_term_meta( get_queried_object_id(), '_ab_seo_beschr', true ) );
		if ( '' !== $eigen ) {
			return ab_seo_kuerzen( $eigen, 170 );
		}
		$t = term_description();
		if ( '' !== trim( wp_strip_all_tags( $t ) ) ) {
			return ab_seo_kuerzen( $t, 170 );
		}
		// Ohne eigene Beschreibung: eigener Satz je Kategorie statt der (doppelten) Startseiten-Beschreibung (ab 0.14.2).
		$name = single_term_title( '', false );
		return sprintf(
			ab_seo_tx(
				array(
					'de' => 'Alle Artikel zum Thema „%1$s“ auf %2$s.',
					'en' => 'All articles about “%1$s” on %2$s.',
					'es' => 'Todos los artículos sobre «%1$s» en %2$s.',
					'fr' => 'Tous les articles sur le thème « %1$s » sur %2$s.',
				)
			),
			$name,
			$p['name']
		);
	}
	return $p['beschreibung'];
}

/**
 * Bild für Teilen und Schema: Beitragsbild, sonst Standardbild aus den Einstellungen, sonst Logo.
 *
 * @param WP_Post|null $post Beitrag.
 * @return array|null url, breite, hoehe
 */
function ab_seo_bild( $post = null ) {
	$ids = array();
	if ( $post instanceof WP_Post && has_post_thumbnail( $post ) ) {
		$ids[] = (int) get_post_thumbnail_id( $post );
	}
	$ids[] = (int) get_option( 'ab_seo_og_bild', 0 );
	$ids[] = (int) get_theme_mod( 'custom_logo' );
	foreach ( $ids as $id ) {
		if ( $id < 1 ) {
			continue;
		}
		$b = wp_get_attachment_image_src( $id, 'large' );
		if ( $b && ! empty( $b[0] ) ) {
			return array(
				'url'    => $b[0],
				'breite' => (int) $b[1],
				'hoehe'  => (int) $b[2],
			);
		}
	}
	return null;
}

/**
 * Handgesetzter Titel, falls vorhanden.
 */
add_filter(
	'pre_get_document_title',
	function ( $titel ) {
		if ( ab_seo_fremdes_seo() ) {
			return $titel;
		}
		if ( is_front_page() && '' !== trim( (string) get_option( 'ab_seo_start_titel', '' ) ) ) {
			return trim( (string) get_option( 'ab_seo_start_titel' ) );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$hand = trim( (string) get_term_meta( get_queried_object_id(), '_ab_seo_titel', true ) );
			return '' !== $hand ? $hand : $titel;
		}
		if ( ! is_singular() ) {
			return $titel;
		}
		$hand = trim( (string) get_post_meta( get_queried_object_id(), '_ab_seo_titel', true ) );
		return '' !== $hand ? $hand : $titel;
	},
	20
);

/**
 * Robots: großzügige Vorschau erlauben, Suchergebnisse und 404 nicht aufnehmen.
 */
add_filter(
	'wp_robots',
	function ( $r ) {
		if ( ab_seo_fremdes_seo() ) {
			return $r;
		}
		$r['max-snippet']       = '-1';
		$r['max-video-preview'] = '-1';
		if ( is_search() || is_404() ) {
			$r['noindex'] = true;
			$r['follow']  = true;
		}
		return $r;
	},
	20
);

/**
 * Beschreibung, Open Graph und Twitter-Karte im Kopf.
 */
add_action(
	'wp_head',
	function () {
		if ( ab_seo_fremdes_seo() || is_404() ) {
			return;
		}
		$p     = ab_seo_profil();
		$post  = is_singular() ? get_queried_object() : null;
		$titel = wp_get_document_title();
		$besch = ab_seo_beschreibung( $post );
		$url   = is_singular() ? get_permalink( $post ) : ( is_front_page() ? home_url( '/' ) : '' );
		$typ   = ( $post instanceof WP_Post && ab_seo_ist_artikel() ) ? 'article' : 'website';
		$bild  = ab_seo_bild( $post );
		// 0.10.0: eigene Angaben zum Teilen (z. B. aus dem Yoast-Umzug), je Beitrag oder Kategorie.
		$quelle = $post instanceof WP_Post ? array( 'post', $post->ID ) : ( ( is_category() || is_tag() || is_tax() ) ? array( 'term', get_queried_object_id() ) : null );
		$eigen  = function ( $k ) use ( $quelle ) {
			if ( ! $quelle ) {
				return '';
			}
			return trim( (string) ( 'post' === $quelle[0] ? get_post_meta( $quelle[1], '_ab_seo_' . $k, true ) : get_term_meta( $quelle[1], '_ab_seo_' . $k, true ) ) );
		};
		$og_t  = '' !== $eigen( 'og_titel' ) ? $eigen( 'og_titel' ) : $titel;
		$og_b  = '' !== $eigen( 'og_beschr' ) ? $eigen( 'og_beschr' ) : $besch;
		$tw_t  = '' !== $eigen( 'tw_titel' ) ? $eigen( 'tw_titel' ) : $og_t;
		$tw_b  = '' !== $eigen( 'tw_beschr' ) ? $eigen( 'tw_beschr' ) : $og_b;
		$bild_daten = function ( $id ) {
			$b = $id ? wp_get_attachment_image_src( (int) $id, 'large' ) : null;
			return ( $b && ! empty( $b[0] ) ) ? array( 'url' => $b[0], 'breite' => (int) $b[1], 'hoehe' => (int) $b[2] ) : null;
		};
		$og_bild = $bild_daten( absint( $eigen( 'og_bild' ) ) );
		$bild    = $og_bild ? $og_bild : $bild;
		$tw_bild = $bild_daten( absint( $eigen( 'tw_bild' ) ) );
		$tw_bild = $tw_bild ? $tw_bild : $bild;

		$m   = array();
		$m[] = array( 'name', 'description', $besch );
		$m[] = array( 'property', 'og:locale', $p['locale'] );
		$m[] = array( 'property', 'og:type', $typ );
		$m[] = array( 'property', 'og:title', $og_t );
		$m[] = array( 'property', 'og:description', $og_b );
		if ( '' !== $url ) {
			$m[] = array( 'property', 'og:url', $url );
		}
		$m[] = array( 'property', 'og:site_name', $p['name'] );
		if ( $bild ) {
			$m[] = array( 'property', 'og:image', $bild['url'] );
			if ( $bild['breite'] && $bild['hoehe'] ) {
				$m[] = array( 'property', 'og:image:width', (string) $bild['breite'] );
				$m[] = array( 'property', 'og:image:height', (string) $bild['hoehe'] );
			}
		}
		if ( 'article' === $typ ) {
			$m[] = array( 'property', 'article:published_time', get_post_time( 'c', true, $post ) );
			$m[] = array( 'property', 'article:modified_time', get_post_modified_time( 'c', true, $post ) );
		}
		// 0.21.0: wie Yoast – Facebook-Seite, X-Konto der Seite und des Autors, Änderungsdatum auch bei Seiten.
		if ( 'article' !== $typ && $post instanceof WP_Post ) {
			$m[] = array( 'property', 'article:modified_time', get_post_modified_time( 'c', true, $post ) );
		}
		foreach ( ab_seo_social_links() as $l ) {
			$u = is_array( $l ) ? ( isset( $l['url'] ) ? $l['url'] : ( isset( $l[1] ) ? $l[1] : '' ) ) : '';
			$n = is_array( $l ) ? strtolower( (string) ( isset( $l['name'] ) ? $l['name'] : ( isset( $l[0] ) ? $l[0] : '' ) ) ) : '';
			if ( 'facebook' === $n && $u ) {
				$m[] = array( 'property', 'article:publisher', $u );
			}
			if ( in_array( $n, array( 'x', 'twitter' ), true ) && $u && ! isset( $tw_site ) ) {
				$tw_site = '@' . ltrim( (string) wp_parse_url( $u, PHP_URL_PATH ), '/@' );
			}
		}
		if ( isset( $tw_site ) ) {
			$m[] = array( 'name', 'twitter:site', $tw_site );
		}
		if ( $post instanceof WP_Post && is_singular() ) {
			$tw_a = trim( (string) get_the_author_meta( 'twitter', $post->post_author ), '@ ' );
			if ( '' !== $tw_a ) {
				$m[] = array( 'name', 'twitter:creator', '@' . $tw_a );
			}
		}
		$m[] = array( 'name', 'twitter:card', $tw_bild ? 'summary_large_image' : 'summary' );
		$m[] = array( 'name', 'twitter:title', $tw_t );
		$m[] = array( 'name', 'twitter:description', $tw_b );
		if ( $tw_bild ) {
			$m[] = array( 'name', 'twitter:image', $tw_bild['url'] );
		}
		foreach ( $m as $z ) {
			if ( '' === (string) $z[2] ) {
				continue;
			}
			echo '<meta ' . esc_attr( $z[0] ) . '="' . esc_attr( $z[1] ) . '" content="' . esc_attr( $z[2] ) . '" />' . "\n";
		}
		// Sprachversion der Schwesterseite: nur für die Startseite, weil die Artikeladressen unterschiedlich heißen.
		if ( is_front_page() && ! empty( $p['schwester'] ) ) {
			echo '<link rel="alternate" hreflang="' . esc_attr( $p['sprache'] ) . '" href="' . esc_url( home_url( '/' ) ) . '" />' . "\n";
			echo '<link rel="alternate" hreflang="' . esc_attr( ! empty( $p['schwester_sprache'] ) ? $p['schwester_sprache'] : ( 'de' === $p['sprache'] ? 'en' : 'de' ) ) . '" href="' . esc_url( $p['schwester'] ) . '" />' . "\n";
		}
	},
	5
);

// Das Editor-Feld liegt seit 0.8.0 in inc/editor.php.
