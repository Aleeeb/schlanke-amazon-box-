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
		$t = term_description();
		if ( '' !== trim( wp_strip_all_tags( $t ) ) ) {
			return ab_seo_kuerzen( $t, 170 );
		}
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
		if ( ab_seo_fremdes_seo() || ! is_singular() ) {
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

		$m   = array();
		$m[] = array( 'name', 'description', $besch );
		$m[] = array( 'property', 'og:locale', $p['locale'] );
		$m[] = array( 'property', 'og:type', $typ );
		$m[] = array( 'property', 'og:title', $titel );
		$m[] = array( 'property', 'og:description', $besch );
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
		$m[] = array( 'name', 'twitter:card', $bild ? 'summary_large_image' : 'summary' );
		$m[] = array( 'name', 'twitter:title', $titel );
		$m[] = array( 'name', 'twitter:description', $besch );
		if ( $bild ) {
			$m[] = array( 'name', 'twitter:image', $bild['url'] );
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
			echo '<link rel="alternate" hreflang="' . esc_attr( 'de' === $p['sprache'] ? 'en' : 'de' ) . '" href="' . esc_url( $p['schwester'] ) . '" />' . "\n";
		}
	},
	5
);

/**
 * Feld „Suchmaschinen“ im Editor (Seiten und Beiträge).
 */
add_action(
	'add_meta_boxes',
	function () {
		if ( ab_seo_fremdes_seo() ) {
			return;
		}
		foreach ( array( 'page', 'post' ) as $typ ) {
			add_meta_box( 'ab_seo_feld', 'Suchmaschinen und Teilen (1AB SEO)', 'ab_seo_feld_zeigen', $typ, 'normal', 'low' );
		}
	}
);

/**
 * Inhalt des Felds.
 *
 * @param WP_Post $post Beitrag.
 */
function ab_seo_feld_zeigen( $post ) {
	wp_nonce_field( 'ab_seo_feld', 'ab_seo_feld_n' );
	$t = (string) get_post_meta( $post->ID, '_ab_seo_titel', true );
	$b = (string) get_post_meta( $post->ID, '_ab_seo_beschr', true );
	echo '<p><label for="ab_seo_titel"><strong>SEO-Titel</strong> (leer = Seitentitel mit Seitenname)</label><input type="text" class="widefat" id="ab_seo_titel" name="ab_seo_titel" maxlength="90" value="' . esc_attr( $t ) . '"></p>';
	echo '<p><label for="ab_seo_beschr"><strong>Beschreibung für Suchergebnisse</strong> (leer = Auszug, sonst erster Absatz; etwa 120 bis 160 Zeichen)</label><textarea class="widefat" rows="3" id="ab_seo_beschr" name="ab_seo_beschr" maxlength="300">' . esc_textarea( $b ) . '</textarea></p>';
	echo '<p class="description">Vorschau: ' . esc_html( ab_seo_beschreibung( $post ) ) . '</p>';
}

add_action(
	'save_post',
	function ( $id ) {
		if ( ! isset( $_POST['ab_seo_feld_n'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ab_seo_feld_n'] ) ), 'ab_seo_feld' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		foreach ( array(
			'ab_seo_titel' => '_ab_seo_titel',
			'ab_seo_beschr' => '_ab_seo_beschr',
		) as $feld => $schluessel ) {
			$wert = isset( $_POST[ $feld ] ) ? sanitize_text_field( wp_unslash( $_POST[ $feld ] ) ) : '';
			if ( '' === $wert ) {
				delete_post_meta( $id, $schluessel );
			} else {
				update_post_meta( $id, $schluessel, $wert );
			}
		}
	}
);
