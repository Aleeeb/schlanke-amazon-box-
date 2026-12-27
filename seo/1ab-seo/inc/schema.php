<?php
/**
 * Schema.org als zusammenhängender Graph (JSON-LD): WebSite, Organization, Person,
 * WebPage, Article, BreadcrumbList, FAQPage.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fragen und Antworten aus dem FAQ-Abschnitt eines Artikels (Überschrift 2 „FAQ“, Fragen als Überschrift 3).
 *
 * @param string $html Inhalt.
 * @return array Liste aus array( frage, antwort ).
 */
function ab_seo_faq_aus_html( $html ) {
	$out = array();
	if ( preg_match( '~<div class="sh-faq">(.*?)</div>~is', (string) $html, $kasten ) && ( ! function_exists( 'ab_seo_snippet_aktiv' ) || ! ab_seo_snippet_aktiv( 'sh-faq' ) ) ) {
		$abschnitt = $kasten; // Kasten „sh-faq“ (Schneckenhilfe), ab 0.22.0. Solange das alte Snippet läuft, gibt es das Schema dort.
	} elseif ( ! preg_match( '~<h2[^>]*id="(?:faq|haeufige-fragen|frequently-asked-questions)"[^>]*>.*?</h2>(.*?)(?=<h2|\z)~is', (string) $html, $abschnitt ) ) {
		return $out;
	}
	if ( ! preg_match_all( '~<h3[^>]*>(.*?)</h3>(.*?)(?=<h3|\z)~is', $abschnitt[1], $paare, PREG_SET_ORDER ) ) {
		return $out;
	}
	foreach ( $paare as $p ) {
		$frage   = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $p[1] ), ENT_QUOTES, 'UTF-8' ) ) );
		$antwort = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( preg_replace( '~</(p|li)>~i', '$0 ', $p[2] ) ), ENT_QUOTES, 'UTF-8' ) ) );
		$antwort = preg_replace( '/\s*\[S\d+\]/', '', $antwort );
		$antwort = trim( preg_replace( '/\s+/u', ' ', $antwort ) );
		if ( '' !== $frage && mb_strlen( $antwort ) > 20 ) {
			$out[] = array( $frage, mb_strlen( $antwort ) > 1200 ? mb_substr( $antwort, 0, 1199 ) . '…' : $antwort );
		}
	}
	return $out;
}

/**
 * Adressen aus dem Quellenabschnitt.
 *
 * @param string $html Inhalt.
 * @return array Adressen (höchstens 25).
 */
function ab_seo_quellen_aus_html( $html ) {
	if ( ! preg_match( '~<h2[^>]*id="(?:quellen|sources|references)"[^>]*>.*?</h2>(.*?)(?=<h2|\z)~is', (string) $html, $abschnitt ) ) {
		return array();
	}
	preg_match_all( '~https?://[^\s<>"\')\]]+~i', $abschnitt[1], $u );
	$out = array();
	foreach ( $u[0] as $adresse ) {
		$adresse = rtrim( html_entity_decode( $adresse, ENT_QUOTES, 'UTF-8' ), '.,;' );
		$out[ $adresse ] = $adresse;
	}
	return array_slice( array_values( $out ), 0, 25 );
}

/**
 * Graph für die aktuelle Seite.
 *
 * @return array
 */
function ab_seo_schema_graph() {
	$p    = ab_seo_profil();
	$home = home_url( '/' );
	$org  = $home . '#organization';
	$site = $home . '#website';

	$logo_id  = (int) get_option( 'ab_seo_logo', 0 ) ? (int) get_option( 'ab_seo_logo' ) : (int) get_theme_mod( 'custom_logo' );
	$logo     = $logo_id ? wp_get_attachment_image_src( $logo_id, 'full' ) : null;
	$sameas   = array();
	foreach ( ab_seo_social_links() as $l ) {
		$sameas[] = $l['url'];
	}
	if ( ! empty( $p['schwester'] ) ) {
		$sameas[] = $p['schwester'];
	}

	$graph   = array();
	$orgnode = array(
		'@type' => 'Organization',
		'@id'   => $org,
		'name'  => '' !== trim( (string) get_option( 'ab_seo_org_name', '' ) ) ? (string) get_option( 'ab_seo_org_name' ) : $p['name'],
		'url'   => $home,
	);
	if ( $logo ) {
		$orgnode['logo'] = array(
			'@type'      => 'ImageObject',
			'@id'        => $home . '#logo',
			'url'        => $logo[0],
			'contentUrl' => $logo[0],
			'width'      => (int) $logo[1],
			'height'     => (int) $logo[2],
			'caption'    => $p['name'],
		);
		$orgnode['image'] = array( '@id' => $home . '#logo' );
	}
	if ( $sameas ) {
		$orgnode['sameAs'] = array_values( array_unique( $sameas ) );
	}
	$graph[] = $orgnode;

	$alt_name = trim( (string) get_option( 'ab_seo_name_alt', '' ) );
	$graph[]  = array_filter(
		array(
		'@type'           => 'WebSite',
		'@id'             => $site,
		'url'             => $home,
		'name'            => $p['name'],
		'description'     => $p['beschreibung'],
		'inLanguage'      => $p['locale'] ? str_replace( '_', '-', $p['locale'] ) : $p['sprache'],
		'publisher'       => array( '@id' => $org ),
		'potentialAction' => array(
			'@type'       => 'SearchAction',
			'target'      => array(
				'@type'       => 'EntryPoint',
				'urlTemplate' => $home . '?s={search_term_string}',
			),
			'query-input' => 'required name=search_term_string',
		),
		'alternateName'   => $alt_name,
		)
	);

	if ( ! is_singular() ) {
		if ( is_front_page() ) {
			$graph[] = array(
				'@type'      => 'WebPage',
				'@id'        => $home . '#webpage',
				'url'        => $home,
				'name'       => wp_get_document_title(),
				'description' => $p['beschreibung'],
				'isPartOf'   => array( '@id' => $site ),
				'about'      => array( '@id' => $org ),
				'inLanguage' => str_replace( '_', '-', $p['locale'] ),
			);
		}
		return $graph;
	}

	$post    = get_queried_object();
	$url     = get_permalink( $post );
	$artikel = ab_seo_ist_artikel();
	$besch   = ab_seo_beschreibung( $post );
	$bild    = ab_seo_bild( $post );
	$lang    = str_replace( '_', '-', $p['locale'] );
	$titel   = trim( (string) get_post_meta( $post->ID, '_ab_seo_titel', true ) );
	$name    = '' !== $titel ? $titel : get_the_title( $post );
	$seiten_typ = 'WebPage';
	if ( $p['autor_seite'] && $post->post_name === $p['autor_seite'] ) {
		$seiten_typ = 'AboutPage';
	} elseif ( in_array( $post->post_name, array( 'kontakt', 'contact' ), true ) ) {
		$seiten_typ = 'ContactPage';
	}

	$web = array(
		'@type'         => $seiten_typ,
		'@id'           => $url . '#webpage',
		'url'           => $url,
		'name'          => $name,
		'description'   => $besch,
		'isPartOf'      => array( '@id' => $site ),
		'datePublished' => get_post_time( 'c', true, $post ),
		'dateModified'  => get_post_modified_time( 'c', true, $post ),
		'inLanguage'    => $lang,
	);
	if ( $bild ) {
		$web['primaryImageOfPage'] = array( '@id' => $url . '#primaryimage' );
	}

	// Krümelpfad: Start > übergeordnete Seite (zum Beispiel „Alle Artikel“) > diese Seite.
	$krumen = array(
		array( $p['menue_start'], $home ),
	);
	if ( $post->post_parent ) {
		$eltern  = get_post( $post->post_parent );
		$krumen[] = array( get_the_title( $eltern ), get_permalink( $eltern ) );
	}
	$krumen[]        = array( get_the_title( $post ), $url );
	$liste           = array();
	foreach ( $krumen as $i => $k ) {
		$liste[] = array(
			'@type'    => 'ListItem',
			'position' => $i + 1,
			'name'     => wp_strip_all_tags( $k[0] ),
			'item'     => $k[1],
		);
	}
	if ( ! is_front_page() ) {
		$web['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
	}
	$graph[] = $web;
	if ( ! is_front_page() ) {
		$graph[] = array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $url . '#breadcrumb',
			'itemListElement' => $liste,
		);
	}
	if ( $bild ) {
		$graph[] = array(
			'@type'      => 'ImageObject',
			'@id'        => $url . '#primaryimage',
			'url'        => $bild['url'],
			'contentUrl' => $bild['url'],
			'width'      => $bild['breite'],
			'height'     => $bild['hoehe'],
		);
	}

	// Autor als Person.
	$autor_id = (int) $post->post_author;
	$person   = ab_seo_autor_daten( $autor_id );
	$person_id = $home . '#autor-' . $autor_id;
	$pnode    = array(
		'@type'       => 'Person',
		'@id'         => $person_id,
		'name'        => $person['name'],
		'description' => ab_seo_kuerzen( $person['text'], 300 ),
		'worksFor'    => array( '@id' => $org ),
	);
	if ( $person['link'] ) {
		$pnode['url'] = $person['link'];
	}
	if ( $person['bild'] ) {
		$pnode['image'] = array(
			'@type' => 'ImageObject',
			'url'   => $person['bild'],
		);
	}
	$graph[] = $pnode;

	if ( $artikel ) {
		$html = (string) $post->post_content;
		$art  = array(
			'@type'            => 'Article',
			'@id'              => $url . '#article',
			'headline'         => mb_substr( wp_strip_all_tags( get_the_title( $post ) ), 0, 110 ),
			'description'      => $besch,
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
			'isPartOf'         => array( '@id' => $url . '#webpage' ),
			'author'           => array( '@id' => $person_id ),
			'publisher'        => array( '@id' => $org ),
			'datePublished'    => get_post_time( 'c', true, $post ),
			'dateModified'     => get_post_modified_time( 'c', true, $post ),
			'inLanguage'       => $lang,
			'wordCount'        => str_word_count( wp_strip_all_tags( $html ) ),
		);
		if ( $bild ) {
			$art['image'] = array( '@id' => $url . '#primaryimage' );
		}
		$kat = get_the_category( $post->ID );
		if ( $kat && 'uncategorized' !== $kat[0]->slug ) {
			$art['articleSection'] = $kat[0]->name;
		}
		$quellen = ab_seo_quellen_aus_html( $html );
		if ( $quellen ) {
			$art['citation'] = array();
			foreach ( $quellen as $q ) {
				$art['citation'][] = array(
					'@type' => 'CreativeWork',
					'url'   => $q,
				);
			}
		}
		$graph[] = $art;

		$faq = ab_seo_faq_aus_html( $html );
		if ( count( $faq ) >= 2 ) {
			$fragen = array();
			foreach ( $faq as $f ) {
				$fragen[] = array(
					'@type'          => 'Question',
					'name'           => $f[0],
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $f[1],
					),
				);
			}
			$graph[] = array(
				'@type'      => 'FAQPage',
				'@id'        => $url . '#faq',
				'url'        => $url,
				'isPartOf'   => array( '@id' => $url . '#webpage' ),
				'mainEntity' => $fragen,
				'inLanguage' => $lang,
			);
		}
	}
	return $graph;
}

add_action(
	'wp_head',
	function () {
		if ( ab_seo_fremdes_seo() || is_404() || is_search() ) {
			return;
		}
		if ( ! is_singular() && ! is_front_page() ) {
			return;
		}
		$graph = ab_seo_schema_graph();
		$json  = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
		);
		if ( $json ) {
			echo '<script type="application/ld+json" class="ab-seo-schema">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON mit HEX_TAG.
		}
	},
	20
);
