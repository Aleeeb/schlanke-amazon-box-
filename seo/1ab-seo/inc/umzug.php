<?php
/**
 * Umzug von Yoast (ab 0.10.0).
 *
 * Zeigt, was Yoast SEO auf der Seite gespeichert hat, und übernimmt es auf Knopfdruck in die Felder von 1AB SEO.
 * Liest nur aus der Datenbank (Beitrags-Metadaten, Term-Metadaten, Optionen), Yoast darf dabei noch aktiv sein.
 * Die Yoast-Daten selbst bleiben unverändert erhalten. Eine Übernahme lässt sich rückgängig machen.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hat Yoast auf dieser Seite Daten hinterlassen?
 *
 * @return bool
 */
function ab_seo_umzug_yoast_daten() {
	return false !== get_option( 'wpseo_titles', false ) || false !== get_option( 'wpseo', false );
}

/**
 * Yoast-Option lesen.
 *
 * @param string $option Name (wpseo, wpseo_titles, wpseo_social).
 * @param string $schl   Schlüssel.
 * @return mixed
 */
function ab_seo_umzug_opt( $option, $schl ) {
	$o = get_option( $option, array() );
	return ( is_array( $o ) && isset( $o[ $schl ] ) ) ? $o[ $schl ] : '';
}

/**
 * Trennzeichen, wie Yoast es anzeigt.
 *
 * @return string
 */
function ab_seo_umzug_trenner() {
	$karte = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-colon'  => ':',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-star'   => '*',
		'sc-smstar' => '⋆',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-lt'     => '<',
		'sc-gt'     => '>',
	);
	$s = (string) ab_seo_umzug_opt( 'wpseo_titles', 'separator' );
	return isset( $karte[ $s ] ) ? $karte[ $s ] : '-';
}

/**
 * Yoast-Platzhalter wie %%title%% auflösen.
 *
 * @param string            $text Text mit Platzhaltern.
 * @param WP_Post|WP_Term|null $obj Beitrag oder Term.
 * @return string
 */
function ab_seo_umzug_vars( $text, $obj = null ) {
	$text = (string) $text;
	if ( false === strpos( $text, '%%' ) ) {
		return trim( $text );
	}
	$sep  = ab_seo_umzug_trenner();
	$wert = array(
		'sep'          => $sep,
		'sitename'     => get_bloginfo( 'name' ),
		'sitedesc'     => get_bloginfo( 'description' ),
		'currentyear'  => wp_date( 'Y' ),
		'currentmonth' => wp_date( 'F' ),
		'currentday'   => wp_date( 'j' ),
		'currentdate'  => wp_date( get_option( 'date_format' ) ),
		'page'         => '',
		'pagenumber'   => '',
		'pagetotal'    => '',
	);
	if ( $obj instanceof WP_Post ) {
		$kat  = '';
		$haupt = (int) get_post_meta( $obj->ID, '_yoast_wpseo_primary_category', true );
		if ( $haupt && ( $t = get_term( $haupt ) ) && ! is_wp_error( $t ) ) {
			$kat = $t->name;
		} else {
			$ks = get_the_category( $obj->ID );
			$kat = $ks ? $ks[0]->name : '';
		}
		$auszug = '' !== trim( (string) $obj->post_excerpt ) ? $obj->post_excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $obj->post_content ) ), 30, '…' );
		$eltern = $obj->post_parent ? get_the_title( $obj->post_parent ) : '';
		$wert   = array_merge(
			$wert,
			array(
				'title'            => get_the_title( $obj ),
				'parent_title'     => $eltern,
				'excerpt'          => wp_strip_all_tags( $auszug ),
				'excerpt_only'     => wp_strip_all_tags( (string) $obj->post_excerpt ),
				'category'         => $kat,
				'primary_category' => $kat,
				'date'             => get_the_date( '', $obj ),
				'modified'         => get_the_modified_date( '', $obj ),
				'name'             => get_the_author_meta( 'display_name', $obj->post_author ),
				'focuskw'          => (string) get_post_meta( $obj->ID, '_yoast_wpseo_focuskw', true ),
				'pt_single'        => ( $pt = get_post_type_object( $obj->post_type ) ) ? $pt->labels->singular_name : '',
			)
		);
	} elseif ( $obj instanceof WP_Term ) {
		$wert = array_merge(
			$wert,
			array(
				'term_title'           => $obj->name,
				'category'             => $obj->name,
				'tag'                  => $obj->name,
				'term_description'     => wp_strip_all_tags( $obj->description ),
				'category_description' => wp_strip_all_tags( $obj->description ),
				'tag_description'      => wp_strip_all_tags( $obj->description ),
			)
		);
	}
	$text = preg_replace_callback(
		'/%%([a-z0-9_]+)%%/i',
		function ( $m ) use ( $wert ) {
			$k = strtolower( $m[1] );
			return isset( $wert[ $k ] ) ? (string) $wert[ $k ] : '';
		},
		$text
	);
	// Leere Platzhalter hinterlassen doppelte Trenner und Leerzeichen.
	$q    = preg_quote( $sep, '/' );
	$text = preg_replace( '/\s+/u', ' ', $text );
	$text = preg_replace( '/(\s*' . $q . '\s*){2,}/u', ' ' . $sep . ' ', $text );
	$text = preg_replace( '/^\s*' . $q . '\s*|\s*' . $q . '\s*$/u', '', $text );
	return trim( $text );
}

/**
 * Felder je Beitrag: Yoast-Schlüssel → 1AB-Schlüssel und Beschriftung.
 *
 * @return array
 */
function ab_seo_umzug_post_felder() {
	return array(
		'titel'     => array( '_yoast_wpseo_title', '_ab_seo_titel', 'SEO-Titel' ),
		'beschr'    => array( '_yoast_wpseo_metadesc', '_ab_seo_beschr', 'Meta-Beschreibung' ),
		'keyword'   => array( '_yoast_wpseo_focuskw', '_ab_seo_keyword', 'Fokus-Keyword' ),
		'synonyme'  => array( '_yoast_wpseo_keywordsynonyms', '_ab_seo_synonyme', 'Synonyme (Premium)' ),
		'zusatz'    => array( '_yoast_wpseo_focuskeywords', '_ab_seo_zusatz', 'Weitere Keywords (Premium)' ),
		'canonical' => array( '_yoast_wpseo_canonical', '_ab_seo_canonical', 'Canonical-Adresse' ),
		'noindex'   => array( '_yoast_wpseo_meta-robots-noindex', '_ab_seo_noindex', 'Nicht in Google (noindex)' ),
		'nofollow'  => array( '_yoast_wpseo_meta-robots-nofollow', '_ab_seo_nofollow', 'Links nicht folgen (nofollow)' ),
		'robots'    => array( '_yoast_wpseo_meta-robots-adv', '_ab_seo_robots', 'Erweiterte Robots (noarchive, nosnippet, noimageindex)' ),
		'og_titel'  => array( '_yoast_wpseo_opengraph-title', '_ab_seo_og_titel', 'Facebook-Titel' ),
		'og_beschr' => array( '_yoast_wpseo_opengraph-description', '_ab_seo_og_beschr', 'Facebook-Beschreibung' ),
		'og_bild'   => array( '_yoast_wpseo_opengraph-image-id', '_ab_seo_og_bild', 'Facebook-Bild' ),
		'tw_titel'  => array( '_yoast_wpseo_twitter-title', '_ab_seo_tw_titel', 'X/Twitter-Titel' ),
		'tw_beschr' => array( '_yoast_wpseo_twitter-description', '_ab_seo_tw_beschr', 'X/Twitter-Beschreibung' ),
		'tw_bild'   => array( '_yoast_wpseo_twitter-image-id', '_ab_seo_tw_bild', 'X/Twitter-Bild' ),
		'haupt'     => array( '_yoast_wpseo_primary_category', '_ab_seo_hauptkategorie', 'Hauptkategorie' ),
		'krume'     => array( '_yoast_wpseo_bctitle', '_ab_seo_krume', 'Titel in der Brotkrumen-Navigation' ),
		'eckpfeiler' => array( '_yoast_wpseo_is_cornerstone', '_ab_seo_eckpfeiler', 'Eckpfeiler-Inhalt' ),
		'schema_s'  => array( '_yoast_wpseo_schema_page_type', '_ab_seo_schema_seite', 'Schema: Seitentyp' ),
		'schema_a'  => array( '_yoast_wpseo_schema_article_type', '_ab_seo_schema_artikel', 'Schema: Artikeltyp' ),
		'weiter'    => array( '_yoast_wpseo_redirect', '', 'Weiterleitung dieser Seite (Premium)' ),
	);
}

/**
 * Einen Yoast-Wert in den 1AB-Wert umrechnen. Leer = nichts zu übernehmen.
 *
 * @param string  $feld Feldname aus ab_seo_umzug_post_felder().
 * @param mixed   $roh  Yoast-Wert.
 * @param WP_Post $post Beitrag.
 * @return string
 */
function ab_seo_umzug_wert( $feld, $roh, $post ) {
	$roh = is_scalar( $roh ) ? trim( (string) $roh ) : '';
	if ( '' === $roh ) {
		return '';
	}
	switch ( $feld ) {
		case 'titel':
		case 'beschr':
		case 'og_titel':
		case 'og_beschr':
		case 'tw_titel':
		case 'tw_beschr':
		case 'krume':
			return ab_seo_umzug_vars( $roh, $post );
		case 'noindex':
			return '1' === $roh ? '1' : ''; // 2 = ausdrücklich indexieren, das ist ohnehin Standard.
		case 'nofollow':
			return '1' === $roh ? '1' : '';
		case 'robots':
			$teile = array_intersect( array_map( 'trim', explode( ',', $roh ) ), array( 'noarchive', 'nosnippet', 'noimageindex' ) );
			return implode( ',', $teile );
		case 'synonyme':
			$j = json_decode( $roh, true );
			return is_array( $j ) ? trim( (string) reset( $j ) ) : $roh;
		case 'zusatz':
			$j = json_decode( $roh, true );
			if ( ! is_array( $j ) ) {
				return '';
			}
			$syn   = json_decode( (string) get_post_meta( $post->ID, '_yoast_wpseo_keywordsynonyms', true ), true );
			$zeilen = array();
			foreach ( $j as $i => $k ) {
				$kw = is_array( $k ) && isset( $k['keyword'] ) ? trim( (string) $k['keyword'] ) : '';
				if ( '' === $kw ) {
					continue;
				}
				$s        = is_array( $syn ) && isset( $syn[ $i + 1 ] ) ? trim( (string) $syn[ $i + 1 ] ) : '';
				$zeilen[] = $kw . ( '' !== $s ? ': ' . $s : '' );
			}
			return implode( "\n", $zeilen );
		case 'og_bild':
		case 'tw_bild':
		case 'haupt':
			return absint( $roh ) ? (string) absint( $roh ) : '';
		case 'eckpfeiler':
			return '1' === $roh ? '1' : '';
		case 'canonical':
			return esc_url_raw( $roh );
		case 'weiter':
			return '';
	}
	return $roh;
}

/**
 * Bild-ID für ein Yoast-Bild, auch wenn nur die Adresse gespeichert ist.
 *
 * @param int    $id  Gespeicherte ID.
 * @param string $url Gespeicherte Adresse.
 * @return int
 */
function ab_seo_umzug_bild_id( $id, $url ) {
	$id = absint( $id );
	if ( ! $id && '' !== (string) $url ) {
		$id = (int) attachment_url_to_postid( (string) $url );
	}
	return $id;
}

/**
 * Der automatische Titel, den 1AB SEO ohne Eintrag zeigen würde.
 *
 * @param WP_Post $post Beitrag.
 * @return string
 */
function ab_seo_umzug_auto_titel( $post ) {
	// Nach der Übernahme gilt Yoasts Trennzeichen (Option ab_seo_trenner), sonst das Standard-Trennzeichen.
	$sep = function_exists( 'ab_seo_trenner' ) ? ab_seo_trenner() : ab_seo_umzug_trenner();
	return trim( wp_strip_all_tags( get_the_title( $post ) ) . ' ' . $sep . ' ' . get_bloginfo( 'name' ) );
}

/**
 * Bestandsaufnahme: alle Yoast-Daten mit dem, was 1AB SEO daraus machen würde.
 *
 * @return array
 */
function ab_seo_umzug_bestand() {
	global $wpdb;
	$felder = ab_seo_umzug_post_felder();
	$keys   = array_column( $felder, 0 );
	$keys[] = '_yoast_wpseo_opengraph-image';
	$keys[] = '_yoast_wpseo_twitter-image';
	$ph     = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$zeilen = $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ($ph) AND p.post_status IN ('publish','future','draft','pending','private') AND p.post_type NOT IN ('revision','nav_menu_item')", $keys ) );
	$roh = array();
	foreach ( $zeilen as $z ) {
		$roh[ (int) $z->post_id ][ $z->meta_key ] = $z->meta_value;
	}

	$beitraege = array();
	$zaehler   = array();
	foreach ( $felder as $f => $def ) {
		$zaehler[ $f ] = array( 'yoast' => 0, 'neu' => 0, 'belegt' => 0, 'gleich' => 0 );
	}
	foreach ( $roh as $id => $m ) {
		$post = get_post( $id );
		if ( ! $post ) {
			continue;
		}
		$zeile = array();
		foreach ( $felder as $f => $def ) {
			$y = isset( $m[ $def[0] ] ) ? $m[ $def[0] ] : '';
			if ( 'og_bild' === $f ) {
				$y = (string) ab_seo_umzug_bild_id( $y, isset( $m['_yoast_wpseo_opengraph-image'] ) ? $m['_yoast_wpseo_opengraph-image'] : '' );
			} elseif ( 'tw_bild' === $f ) {
				$y = (string) ab_seo_umzug_bild_id( $y, isset( $m['_yoast_wpseo_twitter-image'] ) ? $m['_yoast_wpseo_twitter-image'] : '' );
			}
			if ( 'weiter' === $f ) {
				if ( '' !== trim( (string) $y ) ) {
					$zaehler[ $f ]['yoast']++;
					$zeile[ $f ] = array( 'yoast' => (string) $y, 'neu' => '', 'status' => 'weiter' );
				}
				continue;
			}
			$neu = ab_seo_umzug_wert( $f, $y, $post );
			if ( '' === $neu ) {
				continue;
			}
			$zaehler[ $f ]['yoast']++;
			$ist = (string) get_post_meta( $id, $def[1], true );
			if ( in_array( $f, array( 'og_bild', 'tw_bild' ), true ) && (int) $neu === (int) get_post_meta( $id, '_thumbnail_id', true ) ) {
				$status = 'gleich'; // Gleich wie das Beitragsbild, das 1AB SEO ohnehin nimmt.
			} elseif ( 'titel' === $f && $neu === ab_seo_umzug_auto_titel( $post ) ) {
				$status = 'gleich'; // Bringt nichts, der automatische Titel ist identisch.
			} elseif ( trim( $ist ) === $neu ) {
				$status = 'gleich';
			} elseif ( '' !== trim( $ist ) ) {
				$status = 'belegt';
			} else {
				$status = 'neu';
			}
			$zaehler[ $f ][ $status ]++;
			$zeile[ $f ] = array( 'yoast' => is_scalar( $y ) ? (string) $y : '', 'neu' => $neu, 'ist' => $ist, 'status' => $status );
		}
		if ( $zeile ) {
			$beitraege[ $id ] = $zeile;
		}
	}

	// Kategorien, Schlagwörter und andere Taxonomien.
	$terme   = array();
	$tm      = get_option( 'wpseo_taxonomy_meta', array() );
	$tkarte  = array(
		'wpseo_title'     => array( 'titel', 'SEO-Titel' ),
		'wpseo_desc'      => array( 'beschr', 'Meta-Beschreibung' ),
		'wpseo_canonical' => array( 'canonical', 'Canonical-Adresse' ),
		'wpseo_noindex'   => array( 'noindex', 'noindex' ),
		'wpseo_focuskw'   => array( 'keyword', 'Fokus-Keyword' ),
		'wpseo_opengraph-title' => array( 'og_titel', 'Facebook-Titel' ),
		'wpseo_opengraph-description' => array( 'og_beschr', 'Facebook-Beschreibung' ),
		'wpseo_bctitle'   => array( 'krume', 'Brotkrumen-Titel' ),
	);
	if ( is_array( $tm ) ) {
		foreach ( $tm as $tax => $liste ) {
			if ( ! is_array( $liste ) ) {
				continue;
			}
			foreach ( $liste as $tid => $werte ) {
				$term = get_term( (int) $tid, $tax );
				if ( ! $term || is_wp_error( $term ) || ! is_array( $werte ) ) {
					continue;
				}
				$z = array();
				foreach ( $tkarte as $yk => $d ) {
					$v = isset( $werte[ $yk ] ) ? trim( (string) $werte[ $yk ] ) : '';
					if ( '' === $v ) {
						continue;
					}
					if ( 'noindex' === $d[0] ) {
						if ( 'noindex' !== $v ) {
							continue;
						}
						$v = '1';
					} elseif ( in_array( $d[0], array( 'titel', 'beschr', 'og_titel', 'og_beschr', 'krume' ), true ) ) {
						$v = ab_seo_umzug_vars( $v, $term );
					}
					if ( '' === $v ) {
						continue;
					}
					$ist    = (string) get_term_meta( $term->term_id, '_ab_seo_' . $d[0], true );
					$z[ $d[0] ] = array(
						'label'  => $d[1],
						'neu'    => $v,
						'ist'    => $ist,
						'status' => $ist === $v ? 'gleich' : ( '' !== $ist ? 'belegt' : 'neu' ),
					);
				}
				if ( $z ) {
					$terms_name             = get_taxonomy( $tax );
					$terme[ $term->term_id ] = array(
						'name'   => $term->name,
						'tax'    => $terms_name ? $terms_name->labels->singular_name : $tax,
						'link'   => get_edit_term_link( $term->term_id, $tax ),
						'felder' => $z,
					);
				}
			}
		}
	}

	return array(
		'beitraege' => $beitraege,
		'zaehler'   => $zaehler,
		'terme'     => $terme,
		'website'   => ab_seo_umzug_website(),
		'weiter'    => ab_seo_umzug_weiterleitungen(),
		'autoren'   => ab_seo_umzug_autoren(),
		'krumen'    => ab_seo_umzug_krumen_im_theme(),
	);
}

/**
 * Einstellungen der ganzen Website (Optionen wpseo, wpseo_titles, wpseo_social).
 *
 * @return array Liste von Einträgen: label, yoast (Anzeige), ziel (Beschreibung), wert (zu speichern), option, status.
 */
function ab_seo_umzug_website() {
	$e   = array();
	$add = function ( $label, $yoast, $ziel, $option = '', $wert = null ) use ( &$e ) {
		if ( '' === (string) $yoast && null === $wert ) {
			return;
		}
		$ist    = '' !== $option ? get_option( $option, '' ) : '';
		$status = '' === $option ? 'info' : ( (string) $ist === (string) $wert ? 'gleich' : ( '' !== (string) $ist && '0' !== (string) $ist ? 'belegt' : 'neu' ) );
		$e[]    = array(
			'label'  => $label,
			'yoast'  => (string) $yoast,
			'ziel'   => $ziel,
			'option' => $option,
			'wert'   => $wert,
			'status' => $status,
		);
	};

	// Name und Startseite.
	$name = (string) ab_seo_umzug_opt( 'wpseo_titles', 'website_name' );
	$add( 'Name der Website', $name, 'Name in Schema, Teilen-Vorschau und llms.txt', '' !== $name ? 'ab_seo_name' : '', '' !== $name ? $name : null );
	$alt = (string) ab_seo_umzug_opt( 'wpseo_titles', 'alternate_website_name' );
	$add( 'Alternativer Name', $alt, 'Schema (alternateName)', '' !== $alt ? 'ab_seo_name_alt' : '', '' !== $alt ? $alt : null );
	$start_t = ab_seo_umzug_vars( (string) ab_seo_umzug_opt( 'wpseo_titles', 'title-home-wpseo' ) );
	$start_b = ab_seo_umzug_vars( (string) ab_seo_umzug_opt( 'wpseo_titles', 'metadesc-home-wpseo' ) );
	if ( 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' ) ) {
		$fp = (int) get_option( 'page_on_front' );
		$t2 = trim( (string) get_post_meta( $fp, '_yoast_wpseo_title', true ) );
		$b2 = trim( (string) get_post_meta( $fp, '_yoast_wpseo_metadesc', true ) );
		$start_t = '' !== $t2 ? ab_seo_umzug_vars( $t2, get_post( $fp ) ) : $start_t;
		$start_b = '' !== $b2 ? ab_seo_umzug_vars( $b2, get_post( $fp ) ) : $start_b;
	}
	$add( 'Titel der Startseite', $start_t, 'Titel der Startseite', '' !== $start_t ? 'ab_seo_start_titel' : '', '' !== $start_t ? $start_t : null );
	$add( 'Beschreibung der Startseite', $start_b, 'Beschreibung der Startseite (Suche, Teilen, llms.txt)', '' !== $start_b ? 'ab_seo_beschreibung' : '', '' !== $start_b ? $start_b : null );
	$sep = ab_seo_umzug_trenner();
	$add( 'Trennzeichen im Titel', $sep, 'Trennzeichen zwischen Seitentitel und Name', 'ab_seo_trenner', $sep );

	// Organisation oder Person.
	$wer = (string) ab_seo_umzug_opt( 'wpseo_titles', 'company_or_person' );
	if ( 'company' === $wer && '' !== trim( (string) ab_seo_umzug_opt( 'wpseo_titles', 'company_name' ) ) ) {
		$add( 'Organisation', (string) ab_seo_umzug_opt( 'wpseo_titles', 'company_name' ), 'Schema: Organisation (Name)', 'ab_seo_org_name', (string) ab_seo_umzug_opt( 'wpseo_titles', 'company_name' ) );
	}
	if ( 'company' === $wer ) {
		$logo = absint( ab_seo_umzug_opt( 'wpseo_titles', 'company_logo_id' ) );
		if ( $logo ) {
			$add( 'Logo der Organisation', wp_get_attachment_url( $logo ), 'Schema-Logo (Bild ' . $logo . ')', 'ab_seo_logo', (string) $logo );
		}
	} elseif ( 'person' === $wer ) {
		$pid = absint( ab_seo_umzug_opt( 'wpseo_titles', 'company_or_person_user_id' ) );
		$add( 'Website gehört einer Person', $pid ? get_the_author_meta( 'display_name', $pid ) : 'ja', 'Nur Info: 1AB SEO nennt den Autor als Person im Schema' );
	}

	// Teilen.
	$og = ab_seo_umzug_bild_id( ab_seo_umzug_opt( 'wpseo_social', 'og_default_image_id' ), ab_seo_umzug_opt( 'wpseo_social', 'og_default_image' ) );
	if ( $og ) {
		$add( 'Standardbild zum Teilen', wp_get_attachment_url( $og ), 'Standardbild zum Teilen', 'ab_seo_og_bild', (string) $og );
	}
	$profile = array();
	foreach ( array( 'facebook_site', 'instagram_url', 'linkedin_url', 'myspace_url', 'pinterest_url', 'youtube_url', 'wikipedia_url', 'mastodon_url' ) as $k ) {
		$u = trim( (string) ab_seo_umzug_opt( 'wpseo_social', $k ) );
		if ( '' !== $u ) {
			$profile[] = ucfirst( str_replace( array( '_site', '_url' ), '', $k ) ) . '|' . $u;
		}
	}
	$tw = trim( (string) ab_seo_umzug_opt( 'wpseo_social', 'twitter_site' ) );
	if ( '' !== $tw ) {
		$profile[] = 'X|' . ( 0 === strpos( $tw, 'http' ) ? $tw : 'https://x.com/' . ltrim( $tw, '@' ) );
	}
	$weitere = ab_seo_umzug_opt( 'wpseo_social', 'other_social_urls' );
	if ( is_array( $weitere ) ) {
		foreach ( $weitere as $u ) {
			if ( '' !== trim( (string) $u ) ) {
				$h         = (string) wp_parse_url( $u, PHP_URL_HOST );
				$profile[] = ucfirst( preg_replace( '/^www\.|\..*$/', '', $h ) ) . '|' . trim( $u );
			}
		}
	}
	if ( $profile ) {
		$vorhanden = array_filter( array_map( 'trim', preg_split( '/\R/', (string) get_option( 'ab_seo_social', '' ) ) ) );
		$neu       = implode( "\n", array_values( array_unique( array_merge( $vorhanden, $profile ) ) ) );
		$e[]       = array(
			'label'  => 'Social-Profile (' . count( $profile ) . ')',
			'yoast'  => implode( ', ', $profile ),
			'ziel'   => 'Weitere Social-Profile (werden ergänzt, nichts wird gelöscht)',
			'option' => 'ab_seo_social',
			'wert'   => $neu,
			'status' => $neu === implode( "\n", $vorhanden ) ? 'gleich' : 'neu',
		);
	}

	// Bestätigungscodes für Google, Bing usw.
	$codes = array();
	foreach ( array( 'googleverify' => 'google', 'msverify' => 'bing', 'yandexverify' => 'yandex', 'baiduverify' => 'baidu', 'pinterestverify' => 'pinterest' ) as $yk => $ak ) {
		$v = trim( (string) ab_seo_umzug_opt( 'wpseo', $yk ) );
		if ( '' !== $v ) {
			$codes[ $ak ] = $v;
		}
	}
	if ( $codes ) {
		$ist = get_option( 'ab_seo_verifizierung', array() );
		$e[] = array(
			'label'  => 'Bestätigungscodes (Search Console usw.)',
			'yoast'  => implode( ', ', array_keys( $codes ) ),
			'ziel'   => 'Meta-Tags im Kopf der Startseite. Wichtig: sonst verliert die Search Console die Bestätigung.',
			'option' => 'ab_seo_verifizierung',
			'wert'   => $codes,
			'status' => $ist == $codes ? 'gleich' : 'neu', // phpcs:ignore Universal.Operators.StrictComparisons
		);
	}

	// Archive.
	$arch = array();
	if ( ab_seo_umzug_opt( 'wpseo_titles', 'disable-author' ) ) {
		$arch['autor'] = 'aus';
	} elseif ( ab_seo_umzug_opt( 'wpseo_titles', 'noindex-author-wpseo' ) ) {
		$arch['autor'] = 'noindex';
	}
	if ( ab_seo_umzug_opt( 'wpseo_titles', 'disable-date' ) ) {
		$arch['datum'] = 'aus';
	} elseif ( ab_seo_umzug_opt( 'wpseo_titles', 'noindex-archive-wpseo' ) ) {
		$arch['datum'] = 'noindex';
	}
	foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $tax ) {
		if ( ab_seo_umzug_opt( 'wpseo_titles', 'noindex-tax-' . $tax ) ) {
			$arch[ 'tax-' . $tax ] = 'noindex';
		}
	}
	foreach ( get_post_types( array( 'public' => true ), 'names' ) as $pt ) {
		if ( ab_seo_umzug_opt( 'wpseo_titles', 'noindex-' . $pt ) ) {
			$arch[ 'typ-' . $pt ] = 'noindex';
		}
	}
	if ( $arch ) {
		$text = array();
		foreach ( $arch as $k => $v ) {
			$text[] = $k . ': ' . $v;
		}
		$ist = get_option( 'ab_seo_archive', array() );
		$e[] = array(
			'label'  => 'Archive und Inhaltstypen',
			'yoast'  => implode( ', ', $text ),
			'ziel'   => 'Gleiche Einstellung in 1AB SEO (aus = Weiterleitung auf die Startseite, noindex = nicht in Google und nicht in der Sitemap)',
			'option' => 'ab_seo_archive',
			'wert'   => $arch,
			'status' => $ist == $arch ? 'gleich' : 'neu', // phpcs:ignore Universal.Operators.StrictComparisons
		);
	}
	if ( ab_seo_umzug_opt( 'wpseo_titles', 'disable-attachment' ) ) {
		$e[] = array(
			'label'  => 'Anhangsseiten weiterleiten',
			'yoast'  => 'an',
			'ziel'   => 'WordPress-Einstellung „Anhangsseiten aus“ (wp_attachment_pages_enabled = 0)',
			'option' => 'wp_attachment_pages_enabled',
			'wert'   => '0',
			'status' => '0' === (string) get_option( 'wp_attachment_pages_enabled', '1' ) ? 'gleich' : 'neu',
		);
	}

	// Nur zur Info: Titelvorlagen und Schalter, für die 1AB SEO eigene feste Regeln hat.
	$vorl = array();
	foreach ( array( 'post', 'page' ) as $pt ) {
		$t = (string) ab_seo_umzug_opt( 'wpseo_titles', 'title-' . $pt );
		if ( '' !== $t ) {
			$vorl[] = $pt . ': ' . $t;
		}
	}
	if ( $vorl ) {
		$add( 'Titelvorlagen', implode( ' · ', $vorl ), 'Nur Info: 1AB SEO baut Titel immer als „Seitentitel Trennzeichen Name“' );
	}
	if ( ab_seo_umzug_opt( 'wpseo', 'enable_xml_sitemap' ) ) {
		$add( 'XML-Sitemap', 'sitemap_index.xml', 'Nur Info: 1AB SEO nutzt die Sitemap von WordPress (wp-sitemap.xml). Die alte Adresse wird weitergeleitet. In der Search Console die neue Sitemap einreichen.' );
	}
	if ( ab_seo_umzug_opt( 'wpseo_titles', 'breadcrumbs-enable' ) ) {
		$add( 'Brotkrumen-Navigation', 'an', 'Nur Info: siehe Abschnitt Brotkrumen unten' );
	}
	if ( ab_seo_umzug_opt( 'wpseo', 'enable_llms_txt' ) ) {
		$add( 'llms.txt', 'an', 'Nur Info: 1AB SEO erzeugt eine eigene llms.txt' );
	}
	return $e;
}

/**
 * Weiterleitungen aus Yoast Premium (Option wpseo-premium-redirects-base) und je Beitrag.
 *
 * @return array zeilen (übernehmbar), regex (nicht übernehmbar), anzahl
 */
function ab_seo_umzug_weiterleitungen() {
	$zeilen = array();
	$regex  = array();
	foreach ( array( 'wpseo-premium-redirects-base', 'wpseo-premium-redirects-export-plain', 'wpseo-premium-redirects-export-regex' ) as $opt ) {
		$o = get_option( $opt, array() );
		if ( ! is_array( $o ) ) {
			continue;
		}
		foreach ( $o as $schl => $r ) {
			$von    = is_array( $r ) && isset( $r['origin'] ) ? $r['origin'] : ( is_string( $schl ) ? $schl : '' );
			$nach   = is_array( $r ) && isset( $r['url'] ) ? $r['url'] : '';
			$typ    = is_array( $r ) && isset( $r['type'] ) ? (int) $r['type'] : 301;
			$format = is_array( $r ) && isset( $r['format'] ) ? $r['format'] : ( false !== strpos( $opt, 'regex' ) ? 'regex' : 'plain' );
			if ( '' === trim( (string) $von ) ) {
				continue;
			}
			if ( 'regex' === $format || in_array( $typ, array( 410, 451 ), true ) || '' === trim( (string) $nach ) ) {
				$regex[] = $von . ' → ' . ( $nach ? $nach : $typ );
				continue;
			}
			$nach = trim( (string) $nach );
			if ( ! preg_match( '~^(https?:)?//~i', $nach ) && 0 !== strpos( $nach, '/' ) ) {
				$nach = '/' . $nach;
			}
			$zeilen[ ab_seo_wl_pfad( '/' . ltrim( $von, '/' ) ) ] = $nach;
		}
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_yoast_wpseo_redirect' AND meta_value <> ''" ) as $r ) {
		$p = get_post( (int) $r->post_id );
		if ( $p ) {
			$zeilen[ ab_seo_wl_pfad( get_permalink( $p ) ) ] = $r->meta_value;
		}
	}
	$liste = function_exists( 'ab_seo_wl_liste' ) ? ab_seo_wl_liste() : array();
	$neu   = array();
	foreach ( $zeilen as $von => $nach ) {
		if ( ! isset( $liste[ $von ] ) ) {
			$neu[ $von ] = $nach;
		}
	}
	return array(
		'alle'  => $zeilen,
		'neu'   => $neu,
		'regex' => $regex,
	);
}

/**
 * Yoast-Angaben bei den Autoren (Benutzerprofile).
 *
 * @return array
 */
function ab_seo_umzug_autoren() {
	$aus = array();
	foreach ( get_users( array( 'who' => 'authors', 'fields' => array( 'ID', 'display_name' ) ) ) as $u ) {
		$d = array();
		foreach ( array( 'wpseo_title' => 'SEO-Titel', 'wpseo_metadesc' => 'Beschreibung', 'wpseo_noindex_author' => 'noindex' ) as $k => $l ) {
			$v = trim( (string) get_user_meta( $u->ID, $k, true ) );
			if ( '' !== $v && 'off' !== $v ) {
				$d[] = $l . ': ' . $v;
			}
		}
		$s = array();
		foreach ( array( 'facebook', 'instagram', 'linkedin', 'myspace', 'pinterest', 'soundcloud', 'tumblr', 'twitter', 'youtube', 'wikipedia', 'mastodon' ) as $k ) {
			$v = trim( (string) get_user_meta( $u->ID, $k, true ) );
			if ( '' !== $v ) {
				$s[ $k ] = $v;
			}
		}
		if ( $d || $s ) {
			$aus[] = array(
				'id'     => (int) $u->ID,
				'name'   => $u->display_name,
				'angaben' => $d,
				'social' => $s,
			);
		}
	}
	return $aus;
}

/**
 * Ruft das Theme yoast_breadcrumb() auf? Dann würde die Navigation ohne Yoast verschwinden.
 *
 * @return string[] Dateien.
 */
function ab_seo_umzug_krumen_im_theme() {
	$treffer = array();
	foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $ordner ) {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $ordner, FilesystemIterator::SKIP_DOTS ) );
		$n  = 0;
		foreach ( $it as $datei ) {
			if ( ++$n > 2000 ) {
				break;
			}
			if ( 'php' !== strtolower( $datei->getExtension() ) ) {
				continue;
			}
			$inhalt = (string) @file_get_contents( $datei->getPathname() ); // phpcs:ignore
			if ( false !== strpos( $inhalt, 'yoast_breadcrumb' ) ) {
				$treffer[] = str_replace( WP_CONTENT_DIR, 'wp-content', $datei->getPathname() );
			}
		}
	}
	return $treffer;
}

/**
 * Übernahme ausführen.
 *
 * @param bool $ueberschreiben Vorhandene 1AB-Werte ersetzen.
 * @return array Zählung und Sicherung.
 */
function ab_seo_umzug_ausfuehren( $ueberschreiben ) {
	$b       = ab_seo_umzug_bestand();
	$felder  = ab_seo_umzug_post_felder();
	$sicher  = array( 'post' => array(), 'term' => array(), 'option' => array(), 'zeit' => time() );
	$anzahl  = array( 'beitraege' => 0, 'werte' => 0, 'terme' => 0, 'website' => 0, 'weiter' => 0 );
	foreach ( $b['beitraege'] as $id => $zeile ) {
		$geaendert = false;
		foreach ( $zeile as $f => $w ) {
			if ( 'weiter' === $f || 'gleich' === $w['status'] || ( 'belegt' === $w['status'] && ! $ueberschreiben ) ) {
				continue;
			}
			$schl = $felder[ $f ][1];
			$sicher['post'][ $id ][ $schl ] = $w['ist'];
			update_post_meta( $id, $schl, $w['neu'] );
			$anzahl['werte']++;
			$geaendert = true;
		}
		if ( $geaendert ) {
			$anzahl['beitraege']++;
		}
	}
	foreach ( $b['terme'] as $tid => $t ) {
		foreach ( $t['felder'] as $f => $w ) {
			if ( 'gleich' === $w['status'] || ( 'belegt' === $w['status'] && ! $ueberschreiben ) ) {
				continue;
			}
			$sicher['term'][ $tid ][ '_ab_seo_' . $f ] = $w['ist'];
			update_term_meta( $tid, '_ab_seo_' . $f, $w['neu'] );
			$anzahl['terme']++;
		}
	}
	foreach ( $b['website'] as $w ) {
		if ( '' === $w['option'] || 'gleich' === $w['status'] || ( 'belegt' === $w['status'] && ! $ueberschreiben ) ) {
			continue;
		}
		$sicher['option'][ $w['option'] ] = get_option( $w['option'], null );
		update_option( $w['option'], $w['wert'] );
		$anzahl['website']++;
	}
	if ( $b['weiter']['neu'] ) {
		$sicher['option']['ab_seo_weiterleitungen'] = get_option( 'ab_seo_weiterleitungen', null );
		$text = rtrim( (string) get_option( 'ab_seo_weiterleitungen', '' ) );
		$text .= ( '' !== $text ? "\n" : '' ) . '# Aus Yoast übernommen am ' . wp_date( 'd.m.Y' );
		foreach ( $b['weiter']['neu'] as $von => $nach ) {
			$text .= "\n" . $von . ' → ' . $nach;
			$anzahl['weiter']++;
		}
		update_option( 'ab_seo_weiterleitungen', $text );
	}
	update_option( 'ab_seo_umzug_sicherung', $sicher, false );
	update_option( 'ab_seo_umzug_stand', array( 'zeit' => time(), 'anzahl' => $anzahl ), false );
	delete_transient( 'ab_seo_ampel' );
	return $anzahl;
}

/**
 * Letzte Übernahme rückgängig machen.
 *
 * @return string Meldung.
 */
function ab_seo_umzug_zurueck() {
	$s = get_option( 'ab_seo_umzug_sicherung', array() );
	if ( empty( $s ) ) {
		return 'Es gibt keine Übernahme, die sich rückgängig machen ließe.';
	}
	foreach ( (array) $s['post'] as $id => $werte ) {
		foreach ( $werte as $k => $v ) {
			'' === (string) $v ? delete_post_meta( $id, $k ) : update_post_meta( $id, $k, $v );
		}
	}
	foreach ( (array) $s['term'] as $id => $werte ) {
		foreach ( $werte as $k => $v ) {
			'' === (string) $v ? delete_term_meta( $id, $k ) : update_term_meta( $id, $k, $v );
		}
	}
	foreach ( (array) $s['option'] as $k => $v ) {
		null === $v ? delete_option( $k ) : update_option( $k, $v );
	}
	delete_option( 'ab_seo_umzug_sicherung' );
	delete_option( 'ab_seo_umzug_stand' );
	return 'Die Übernahme vom ' . wp_date( 'd.m.Y H:i', (int) $s['zeit'] ) . ' wurde rückgängig gemacht. Die Yoast-Daten waren nie verändert.';
}

/**
 * Kurze Anzeige eines Werts.
 *
 * @param string $f Feld.
 * @param string $v Wert.
 * @return string HTML.
 */
function ab_seo_umzug_zeige( $f, $v ) {
	if ( in_array( $f, array( 'og_bild', 'tw_bild', 'logo' ), true ) && absint( $v ) ) {
		$u = wp_get_attachment_image_url( absint( $v ), 'thumbnail' );
		return $u ? '<img src="' . esc_url( $u ) . '" alt="" style="width:48px;height:48px;object-fit:cover;vertical-align:middle"> #' . absint( $v ) : 'Bild #' . absint( $v ) . ' (fehlt)';
	}
	if ( 'haupt' === $f && absint( $v ) ) {
		$t = get_term( absint( $v ) );
		return $t && ! is_wp_error( $t ) ? esc_html( $t->name ) : '#' . absint( $v );
	}
	if ( in_array( $f, array( 'noindex', 'nofollow', 'eckpfeiler' ), true ) ) {
		return '1' === (string) $v ? 'ja' : '';
	}
	return nl2br( esc_html( $v ) );
}

/**
 * Vorschau-Cookie setzen oder löschen. Muss vor jeder Ausgabe laufen, deshalb in admin_init.
 */
add_action(
	'admin_init',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ( ! isset( $_POST['ab_seo_vorschau_an'] ) && ! isset( $_POST['ab_seo_vorschau_aus'] ) ) ) {
			return;
		}
		check_admin_referer( 'ab_seo_umzug' );
		$pfad = COOKIEPATH ? COOKIEPATH : '/';
		if ( isset( $_POST['ab_seo_vorschau_an'] ) ) {
			$k = (string) get_option( 'ab_seo_vorschau_schluessel', '' );
			if ( strlen( $k ) < 32 ) {
				$k = wp_generate_password( 40, false, false );
				update_option( 'ab_seo_vorschau_schluessel', $k, false );
			}
			setcookie( 'ab_seo_vorschau', $k, array( 'expires' => time() + 4 * HOUR_IN_SECONDS, 'path' => $pfad, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
			$an = 'an';
		} else {
			setcookie( 'ab_seo_vorschau', '', array( 'expires' => time() - 3600, 'path' => $pfad, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
			delete_option( 'ab_seo_vorschau_schluessel' );
			$an = 'aus';
		}
		wp_safe_redirect( admin_url( 'admin.php?page=ab-seo&tab=umzug&ab_vorschau=' . $an ) );
		exit;
	}
);

/**
 * Reiter-Leiste im Umzugsmodus (Umzug und Profil).
 *
 * @param string $aktiv Aktiver Reiter.
 */
function ab_seo_umzug_reiter( $aktiv ) {
	echo '<h2 class="nav-tab-wrapper" style="margin-bottom:12px">';
	foreach ( array( 'umzug' => 'Umzug von Yoast', 'profil' => 'Profil' ) as $k => $t ) {
		echo '<a class="nav-tab' . ( $k === $aktiv ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=ab-seo&tab=' . $k ) ) . '">' . esc_html( $t ) . '</a>';
	}
	echo '</h2>';
}

/**
 * Der Reiter „Umzug von Yoast“.
 */
function ab_seo_umzug_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$meldung = '';
	if ( isset( $_POST['ab_seo_umzug'] ) && check_admin_referer( 'ab_seo_umzug' ) ) {
		$a       = ab_seo_umzug_ausfuehren( ! empty( $_POST['ab_seo_umzug_ueber'] ) );
		$meldung = sprintf( 'Übernommen: %d Werte in %d Beiträgen und Seiten, %d Werte bei Kategorien und Schlagwörtern, %d Website-Einstellungen, %d Weiterleitungen. Die Yoast-Daten bleiben unverändert erhalten.', $a['werte'], $a['beitraege'], $a['terme'], $a['website'], $a['weiter'] );
	}
	if ( isset( $_POST['ab_seo_umzug_zurueck'] ) && check_admin_referer( 'ab_seo_umzug' ) ) {
		$meldung = ab_seo_umzug_zurueck();
	}
	if ( isset( $_GET['ab_vorschau'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$meldung = 'an' === $_GET['ab_vorschau'] ? 'Vorschau eingeschaltet (4 Stunden, nur in diesem Browser). Besucher sehen weiter die Seite mit Yoast.' : 'Vorschau beendet.'; // phpcs:ignore WordPress.Security.NonceVerification
	}
	echo '<div class="wrap"><h1>1AB SEO &amp; Social</h1>';
	if ( function_exists( 'ab_seo_reiter' ) ) {
		ab_seo_reiter( 'umzug' );
	} else {
		ab_seo_umzug_reiter( 'umzug' );
	}
	if ( $meldung ) {
		echo '<div class="notice notice-success"><p>' . esc_html( $meldung ) . '</p></div>';
	}
	if ( ! ab_seo_umzug_yoast_daten() ) {
		echo '<p>Auf dieser Seite gibt es keine Daten von Yoast SEO. Ein Umzug ist nicht nötig.</p></div>';
		return;
	}
	$yoast_an = defined( 'WPSEO_VERSION' );
	echo '<p style="max-width:860px">Hier steht alles, was Yoast SEO auf dieser Seite gespeichert hat, und was 1AB SEO daraus macht. Die Übernahme schreibt nur in die Felder von 1AB SEO. <strong>Die Yoast-Daten bleiben unverändert</strong>, und die Übernahme lässt sich rückgängig machen.</p>';
	echo '<p>Yoast ist gerade <strong>' . ( $yoast_an ? 'aktiv' : 'nicht aktiv' ) . '</strong>. ' . ( $yoast_an ? 'Solange Yoast aktiv ist, gibt 1AB SEO auf der Seite nichts aus (keine doppelten Angaben). Reihenfolge: übernehmen, prüfen, dann Yoast deaktivieren.' : 'Nach dem Deaktivieren von Yoast gibt 1AB SEO die übernommenen Werte aus.' ) . '</p>';

	$b = ab_seo_umzug_bestand();
	$f = ab_seo_umzug_post_felder();
	$farbe = array( 'neu' => '#00a32a', 'belegt' => '#dba617', 'gleich' => '#8c8f94', 'info' => '#2271b1', 'weiter' => '#2271b1' );
	$wort  = array( 'neu' => 'wird übernommen', 'belegt' => '1AB hat schon einen anderen Wert', 'gleich' => 'schon gleich / bringt nichts', 'info' => 'nur Info', 'weiter' => 'siehe Weiterleitungen' );
	$punkt = function ( $s ) use ( $farbe, $wort ) {
		return '<span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:' . esc_attr( $farbe[ $s ] ) . ';margin-right:6px"></span>' . esc_html( $wort[ $s ] );
	};

	// 1. Website.
	echo '<h2>1. Einstellungen der Website</h2>';
	if ( $b['website'] ) {
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Yoast</th><th>Wert bei Yoast</th><th>Ziel in 1AB SEO</th><th>Stand</th></tr></thead><tbody>';
		foreach ( $b['website'] as $w ) {
			$anz = in_array( $w['option'], array( 'ab_seo_og_bild', 'ab_seo_logo' ), true ) ? ab_seo_umzug_zeige( 'og_bild', (string) $w['wert'] ) : esc_html( mb_strimwidth( $w['yoast'], 0, 200, '…' ) );
			echo '<tr><td><strong>' . esc_html( $w['label'] ) . '</strong></td><td>' . $anz . '</td><td>' . esc_html( $w['ziel'] ) . '</td><td>' . $punkt( $w['status'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table>';
	} else {
		echo '<p>Keine Website-Einstellungen gefunden.</p>';
	}

	// 2. Beiträge und Seiten.
	echo '<h2>2. Beiträge und Seiten (' . count( $b['beitraege'] ) . ' mit Yoast-Angaben)</h2>';
	echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Angabe</th><th>bei Yoast</th><th style="color:#00a32a">wird übernommen</th><th style="color:#dba617">1AB hat anderen Wert</th><th style="color:#8c8f94">gleich / bringt nichts</th></tr></thead><tbody>';
	foreach ( $f as $k => $def ) {
		$z = $b['zaehler'][ $k ];
		if ( ! $z['yoast'] ) {
			continue;
		}
		echo '<tr><td>' . esc_html( $def[2] ) . '</td><td>' . (int) $z['yoast'] . '</td><td>' . ( 'weiter' === $k ? '→ Abschnitt 4' : (int) $z['neu'] ) . '</td><td>' . (int) $z['belegt'] . '</td><td>' . (int) $z['gleich'] . '</td></tr>';
	}
	echo '</tbody></table>';
	if ( $b['beitraege'] ) {
		echo '<details style="margin:10px 0 0"><summary style="cursor:pointer"><strong>Alle Seiten einzeln ansehen</strong></summary>';
		echo '<table class="widefat striped" style="max-width:1300px;margin-top:8px"><thead><tr><th>Seite</th><th>Angabe</th><th>Yoast (roh)</th><th>Neu in 1AB</th><th>Stand</th></tr></thead><tbody>';
		foreach ( $b['beitraege'] as $id => $zeile ) {
			$erst = true;
			foreach ( $zeile as $k => $w ) {
				$titel = $erst ? '<a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>' : '';
				$erst  = false;
				echo '<tr><td>' . $titel . '</td><td>' . esc_html( $f[ $k ][2] ) . '</td><td style="color:#646970">' . esc_html( mb_strimwidth( (string) $w['yoast'], 0, 140, '…' ) ) . '</td><td>' . ab_seo_umzug_zeige( $k, $w['neu'] ) . ( 'belegt' === $w['status'] ? '<br><span class="description">jetzt: ' . esc_html( mb_strimwidth( (string) $w['ist'], 0, 120, '…' ) ) . '</span>' : '' ) . '</td><td>' . $punkt( $w['status'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}
		echo '</tbody></table></details>';
	}

	// 3. Kategorien und Schlagwörter.
	echo '<h2>3. Kategorien und Schlagwörter (' . count( $b['terme'] ) . ')</h2>';
	if ( $b['terme'] ) {
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Name</th><th>Angabe</th><th>Neu in 1AB</th><th>Stand</th></tr></thead><tbody>';
		foreach ( $b['terme'] as $t ) {
			$erst = true;
			foreach ( $t['felder'] as $k => $w ) {
				echo '<tr><td>' . ( $erst ? '<a href="' . esc_url( (string) $t['link'] ) . '">' . esc_html( $t['name'] ) . '</a> <span class="description">(' . esc_html( $t['tax'] ) . ')</span>' : '' ) . '</td><td>' . esc_html( $w['label'] ) . '</td><td>' . ab_seo_umzug_zeige( $k, $w['neu'] ) . '</td><td>' . $punkt( $w['status'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
				$erst = false;
			}
		}
		echo '</tbody></table>';
	} else {
		echo '<p>Bei Kategorien und Schlagwörtern hat Yoast nichts gespeichert.</p>';
	}

	// 4. Weiterleitungen.
	echo '<h2>4. Weiterleitungen (Yoast Premium)</h2>';
	if ( $b['weiter']['alle'] || $b['weiter']['regex'] ) {
		echo '<p>' . count( $b['weiter']['alle'] ) . ' Weiterleitungen gefunden, davon ' . count( $b['weiter']['neu'] ) . ' neu für 1AB SEO.</p>';
		if ( $b['weiter']['neu'] ) {
			echo '<details><summary style="cursor:pointer">Ansehen</summary><pre style="white-space:pre-wrap">';
			foreach ( $b['weiter']['neu'] as $von => $nach ) {
				echo esc_html( $von . ' → ' . $nach ) . "\n";
			}
			echo '</pre></details>';
		}
		if ( $b['weiter']['regex'] ) {
			echo '<p><strong>Nicht übernehmbar</strong> (Muster, 410 „gelöscht“ oder ohne Ziel), bitte von Hand prüfen:</p><pre style="white-space:pre-wrap">' . esc_html( implode( "\n", $b['weiter']['regex'] ) ) . '</pre>';
		}
	} else {
		echo '<p>Keine Yoast-Weiterleitungen gespeichert.</p>';
	}

	// 5. Autoren.
	echo '<h2>5. Autoren</h2>';
	if ( $b['autoren'] ) {
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Autor</th><th>Angaben</th><th>Social-Profile</th><th>Stand</th></tr></thead><tbody>';
		foreach ( $b['autoren'] as $a ) {
			echo '<tr><td><a href="' . esc_url( get_edit_user_link( $a['id'] ) ) . '">' . esc_html( $a['name'] ) . '</a></td><td>' . esc_html( implode( ' · ', $a['angaben'] ) ) . '</td><td>' . esc_html( implode( ', ', array_keys( $a['social'] ) ) ) . '</td><td>' . $punkt( 'info' ) . ' bleibt im Profil gespeichert</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table><p class="description">Die Social-Profile der Autoren liegen in den Benutzerprofilen und bleiben dort. 1AB SEO nutzt sie für das Personen-Schema.</p>';
	} else {
		echo '<p>Keine Yoast-Angaben bei den Autoren.</p>';
	}

	// 6. Brotkrumen im Theme.
	echo '<h2>6. Brotkrumen-Navigation im Theme</h2>';
	if ( $b['krumen'] ) {
		echo '<p>Das Theme ruft <code>yoast_breadcrumb()</code> auf in: <code>' . esc_html( implode( '</code>, <code>', $b['krumen'] ) ) . '</code>. 1AB SEO springt nach dem Deaktivieren von Yoast mit einer eigenen Brotkrumen-Zeile ein (gleiche Funktion, nutzt Hauptkategorie und Brotkrumen-Titel). Es geht also nichts verloren.</p>';
	} else {
		echo '<p>Das Theme nutzt keine Yoast-Brotkrumen. Nichts zu tun.</p>';
	}

	// Knöpfe.
	echo '<hr><form method="post">';
	wp_nonce_field( 'ab_seo_umzug' );
	echo '<p><label><input type="checkbox" name="ab_seo_umzug_ueber" value="1"> Auch dort übernehmen, wo 1AB SEO schon einen <em>anderen</em> Wert hat (gelb). Ohne Häkchen bleiben die 1AB-Werte unberührt.</label></p>';
	echo '<p><button class="button button-primary button-hero" name="ab_seo_umzug" value="1">Alles Grüne von Yoast übernehmen</button></p>';
	$stand = get_option( 'ab_seo_umzug_stand' );
	if ( $stand ) {
		echo '<p>Letzte Übernahme: ' . esc_html( wp_date( 'd.m.Y H:i', (int) $stand['zeit'] ) ) . '. <button class="button" name="ab_seo_umzug_zurueck" value="1">Letzte Übernahme rückgängig machen</button></p>';
	}
	echo '</form>';
	if ( ! ab_seo_profil_ist_rattenhilfe() && ! get_option( 'ab_seo_profil_fertig' ) ) {
		echo '<div class="notice notice-warning inline" style="max-width:860px"><p><strong>Vor dem Abschalten von Yoast:</strong> Im Reiter <a href="' . esc_url( admin_url( 'admin.php?page=ab-seo&tab=profil' ) ) . '">Profil</a> Autor, Unterstützung, Naturschutz und Fußzeile für diese Seite eintragen und speichern. Übernehmen kann man schon jetzt, das ändert an der Seite nichts.</p></div>';
	}
	if ( function_exists( 'ab_seo_robots_hinweis' ) ) {
		echo '<h2>robots.txt</h2>';
		ab_seo_robots_hinweis();
		if ( 'aktuell' === ab_seo_robots_stand() ) {
			echo '<p>Die robots.txt im Hauptordner stammt von 1AB SEO und ist aktuell.</p>';
		}
	}
	if ( defined( 'WPSEO_VERSION' ) ) {
		echo '<h2>Vorschau ohne Yoast</h2><p style="max-width:860px">Zeigt die Seite so, wie sie mit 1AB SEO statt Yoast aussehen würde: Titel, Beschreibungen, Schema, Autorenbox, Schlusskarte, Kommentarformular. <strong>Nur in diesem Browser</strong>, für 4 Stunden; Besucher sehen weiter Yoast. Unten links steht dann ein grünes Schild.</p><form method="post">';
		wp_nonce_field( 'ab_seo_umzug' );
		echo '<button class="button" name="ab_seo_vorschau_an" value="1">Vorschau einschalten</button> <button class="button" name="ab_seo_vorschau_aus" value="1">Vorschau beenden</button> <a class="button" href="' . esc_url( home_url( '/' ) ) . '" target="_blank">Startseite öffnen</a></form>';
	}
	echo '<h2>Danach</h2><ol style="max-width:860px"><li>Yoast unter Plugins deaktivieren (nicht löschen, dann bleiben die Daten als Sicherung).</li><li>Unter „SEO-Ampel und GEO-Check“ neu prüfen.</li><li>In der Google Search Console die Sitemap <code>' . esc_html( home_url( '/wp-sitemap.xml' ) ) . '</code> einreichen.</li></ol>';
	echo '</div>';
}
