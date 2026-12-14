<?php
/**
 * Tierhilfe – Feinheiten im Seitentext.
 *
 * Aufgabe: Knopf zur Übersichtsseite im Unterstützen-Kasten der Startseite; Querformat-Fotos für 16:9 kennzeichnen.
 * Die gespeicherten Seiten und Beiträge werden nicht verändert.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Knopf am Ende des ersten fh-/al-/mh-join-Abschnitts.
 *
 * @param string $inhalt Seitentext.
 * @return string
 */
function tierhilfe_join_knopf( $inhalt ) {
	if ( is_admin() || ! is_front_page() || ! preg_match( '/class="(?:fh|al|mh)-join\b/', $inhalt, $fund, PREG_OFFSET_CAPTURE ) ) {
		return $inhalt;
	}
	$url  = (string) tierhilfe_wert( 'start_join_url' );
	$text = trim( (string) tierhilfe_wert( 'start_join_text' ) );
	$ende = strpos( $inhalt, '</section>', $fund[0][1] );
	if ( '' === $url || '' === $text || false === $ende ) {
		return $inhalt;
	}
	$zu = strrpos( substr( $inhalt, 0, $ende ), '</div>' );
	if ( false === $zu || $zu < $fund[0][1] ) {
		$zu = $ende;
	}
	$knopf = '<p class="th-join__mehr"><a class="th-knopf" href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a></p>';
	return substr( $inhalt, 0, $zu ) . $knopf . substr( $inhalt, $zu );
}
add_filter( 'the_content', 'tierhilfe_join_knopf', 30 );

/**
 * Querformat-Fotos im Text bekommen die Klasse th-quer (Darstellung in css/bilder.css).
 *
 * @param string $inhalt Beitragstext.
 * @return string
 */
function tierhilfe_bilder_quer( $inhalt ) {
	if ( is_admin() || is_feed() || ! is_singular() || is_front_page() || false === strpos( $inhalt, '<img' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $inhalt;
	}
	$bilder = new WP_HTML_Tag_Processor( $inhalt );
	while ( $bilder->next_tag( 'img' ) ) {
		$breite = (int) $bilder->get_attribute( 'width' );
		$hoehe  = (int) $bilder->get_attribute( 'height' );
		$quelle = (string) $bilder->get_attribute( 'src' );
		$klasse = (string) $bilder->get_attribute( 'class' );
		if ( $breite < 500 || $hoehe < 1 || $breite / $hoehe < 1.2 || $breite / $hoehe > 2 ) {
			continue;
		}
		if ( ! preg_match( '/\.(?:jpe?g|webp)(?:\?|$)/i', $quelle ) || preg_match( '/\b(?:alignleft|alignright|sab-|ab-|rh-)/', $klasse ) ) {
			continue;
		}
		$bilder->add_class( 'th-quer' );
		if ( $bilder->get_attribute( 'srcset' ) ) {
			$bilder->set_attribute( 'sizes', '(max-width: 760px) 100vw, 720px' );
		}
	}
	return $bilder->get_updated_html();
}
add_filter( 'the_content', 'tierhilfe_bilder_quer', 31 );

/**
 * Nur EIN Autorenkasten: Zeigt StarBox oder das Theme schon einen, entfällt der von 1AB SEO (er trug ohne Foto das Seitenlogo).
 *
 * @param string $inhalt Beitragstext.
 * @return string
 */
function tierhilfe_eine_autorenbox( $inhalt ) {
	if ( false === strpos( $inhalt, 'class="ab-autor"' ) ) {
		return $inhalt;
	}
	$theme = false === strpos( $inhalt, 'abh_box' ) && ! defined( 'ABH_VERSION' ) && ! class_exists( 'ABH_Classes_ObjController' )
		&& is_singular( 'post' ) && tierhilfe_wert( 'autorenbox' )
		&& '' !== trim( (string) get_the_author_meta( 'description', (int) get_post_field( 'post_author', get_the_ID() ) ) );
	if ( $theme || false !== strpos( $inhalt, 'abh_box' ) ) {
		$inhalt = (string) preg_replace( '#<aside class="ab-autor".*?</aside>#s', '', $inhalt );
	}
	return $inhalt;
}
add_filter( 'the_content', 'tierhilfe_eine_autorenbox', 9999 );

/**
 * Steht das Titelbild auch im Text? Dann wird es oben nicht noch einmal gezeigt.
 *
 * @return bool
 */
function tierhilfe_titelbild_im_text() {
	$datei = (string) get_attached_file( get_post_thumbnail_id() );
	$stamm = preg_replace( '/(-scaled)?\.\w+$/', '', wp_basename( $datei ) );
	if ( '' === $stamm ) {
		return false;
	}
	return (bool) preg_match( '#/' . preg_quote( $stamm, '#' ) . '(?:-scaled|-e\d+)?(?:-\d+x\d+)?\.(?:jpe?g|png|webp|gif)#i', (string) get_post_field( 'post_content', get_the_ID() ) );
}

/**
 * Seitenleiste: Bild-Kästen bekommen einen Knopf („Zum Artikel“ bzw. „Mithelfen“ bei Organisationen).
 *
 * @param array $params Widget-Rahmen.
 * @return array
 */
function tierhilfe_widget_knopf( $params ) {
	if ( is_admin() || empty( $params[0]['id'] ) || 'sidebar-1' !== $params[0]['id'] || ! preg_match( '/^(media_image|block)-(\d+)$/', $params[0]['widget_id'], $t ) ) {
		return $params;
	}
	$alle = get_option( 'widget_' . $t[1] );
	$w    = isset( $alle[ (int) $t[2] ] ) ? (array) $alle[ (int) $t[2] ] : array();
	$url  = '';
	$html = isset( $w['content'] ) ? (string) $w['content'] : '';
	if ( 'media_image' === $t[1] ) {
		$url = isset( $w['link_url'] ) ? (string) $w['link_url'] : '';
	} elseif ( false !== strpos( $html, '<img' ) && preg_match( '#<a\b[^>]*href="([^"]+)"#', $html, $a ) ) {
		$url = $a[1];
	}
	if ( '' === $url || preg_match( '#amazon\.|amzn\.|ebay\.|\.(?:jpe?g|png|webp)$|class="[^"]*(?:btn|knopf|sab-)#i', $url . ' ' . $html ) ) {
		return $params;
	}
	$host   = (string) wp_parse_url( $url, PHP_URL_HOST );
	$fremd  = '' !== $host && preg_replace( '/^www\./', '', $host ) !== preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$klasse = $fremd ? 'th-wknopf th-wknopf--mit' : 'th-wknopf';
	// Hat der Kasten schon einen Textlink zum Mitmachen, wird dieser zum Knopf; kein zweiter daneben.
	if ( $fremd && preg_match( '#<a\b[^>]*>(?!\s*<img)[^<]+</a>#', $html ) ) {
		$params[0]['before_widget'] = str_replace( 'class="', 'class="th-widget--textlink ', $params[0]['before_widget'] );
		return $params;
	}
	$knopf = '<p class="th-wknopf-p"><a class="' . $klasse . '" href="' . esc_url( $url ) . '">' . esc_html( $fremd ? __( 'Get involved', 'tierhilfe' ) : __( 'Read article', 'tierhilfe' ) ) . '</a></p>';
	$params[0]['after_widget'] = $knopf . $params[0]['after_widget'];
	return $params;
}
add_filter( 'dynamic_sidebar_params', 'tierhilfe_widget_knopf' );
