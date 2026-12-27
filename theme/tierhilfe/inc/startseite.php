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
		// beta.176: Das 16:9-Feld schneidet nur noch Fotos, die schon fast 16:9 sind. Alle anderen bleiben ganz (Ausnahme: Infografiken).
		$merkmal = $quelle . ' ' . $bilder->get_attribute( 'alt' ) . ' ' . $bilder->get_attribute( 'title' );
		$grafik  = preg_match( '/infogra|schaubild|diagram/i', $merkmal ) || false !== strpos( $klasse, 'th-ganz' );
		if ( ! $grafik && ( $breite / $hoehe < 1.68 || $breite / $hoehe > 1.88 ) ) {
			continue;
		}
		$bilder->add_class( 'th-quer' );
		// Infografiken stehen vollstaendig im 16:9-Feld, nichts wird abgeschnitten.
		if ( $grafik ) {
			$bilder->add_class( 'th-ganz' );
		}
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
 * Zeigt der Autorenkasten von 1AB SEO das Seitenlogo als Foto, wird daraus das Autorenfoto des Themes (oder gar keins).
 *
 * @param string $inhalt Beitragstext.
 * @return string
 */
function tierhilfe_autor_ohne_logo( $inhalt ) {
	$logo = (int) get_theme_mod( 'custom_logo' );
	if ( ! $logo || false === strpos( $inhalt, 'ab-autor__bild' ) ) {
		return $inhalt;
	}
	$stamm = preg_replace( '/(-scaled)?\.\w+$/', '', wp_basename( (string) get_attached_file( $logo ) ) );
	if ( '' === $stamm ) {
		return $inhalt;
	}
	return (string) preg_replace_callback(
		'#<img\b[^>]*\bab-autor__bild\b[^>]*>#',
		function ( $fund ) use ( $stamm ) {
			if ( ! preg_match( '#\ssrc="[^"]*/' . preg_quote( $stamm, '#' ) . '(?:-scaled)?(?:-\d+x\d+)?\.#', $fund[0] ) ) {
				return $fund[0];
			}
			$foto = (int) tierhilfe_wert( 'autorenbox_foto' );
			return $foto ? wp_get_attachment_image( $foto, 'medium', false, array( 'class' => 'ab-autor__bild' ) ) : '';
		},
		$inhalt
	);
}
add_filter( 'the_content', 'tierhilfe_autor_ohne_logo', 10000 );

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

/**
 * Ende eines div-Blocks (Position hinter dem passenden </div>).
 *
 * @param string $html  Inhalt.
 * @param int    $start Position des öffnenden div.
 * @return int 0, wenn der Block nicht sauber schließt.
 */
function tierhilfe_div_ende( $html, $start ) {
	$tiefe = 0;
	$ab    = $start;
	while ( preg_match( '#<(/?)div\b[^>]*>#i', $html, $t, PREG_OFFSET_CAPTURE, $ab ) ) {
		$tiefe += '' === $t[1][0] ? 1 : -1;
		$ab     = $t[0][1] + strlen( $t[0][0] );
		if ( 0 === $tiefe ) {
			return $ab;
		}
	}
	return 0;
}

/**
 * Dieselbe Produktbox nicht zweimal: Kommt jedes Produkt einer Box weiter oben schon vor, entfällt die Box.
 * Boxen in einem A/B-Test bleiben unangetastet.
 *
 * @param string $inhalt Beitragstext.
 * @return string
 */
function tierhilfe_produkt_einmal( $inhalt ) {
	if ( substr_count( $inhalt, 'sab-karten' ) < 2 || ! apply_filters( 'tierhilfe_produkt_einmal', true ) ) {
		return $inhalt;
	}
	$tests = array();
	preg_match_all( '#<div\b[^>]*class="sab-ab[ "]#', $inhalt, $ab, PREG_OFFSET_CAPTURE );
	foreach ( $ab[0] as $t ) {
		$tests[] = array( $t[1], tierhilfe_div_ende( $inhalt, $t[1] ) );
	}
	preg_match_all( '#<div\b[^>]*class="sab-karten[ "]#', $inhalt, $boxen, PREG_OFFSET_CAPTURE );
	$gesehen = array();
	$weg     = array();
	foreach ( $boxen[0] as $box ) {
		$von = $box[1];
		foreach ( $tests as $test ) {
			if ( $von >= $test[0] && $von < $test[1] ) {
				continue 2;
			}
		}
		$bis = tierhilfe_div_ende( $inhalt, $von );
		if ( ! $bis || ! preg_match_all( '/data-sab-asin="([^"]+)"/', substr( $inhalt, $von, $bis - $von ), $asin ) ) {
			continue;
		}
		if ( ! array_diff( $asin[1], $gesehen ) ) {
			$weg[] = array( $von, $bis - $von );
		}
		$gesehen = array_merge( $gesehen, $asin[1] );
	}
	foreach ( array_reverse( $weg ) as $w ) {
		$inhalt = substr_replace( $inhalt, '', $w[0], $w[1] );
	}
	return $inhalt;
}
add_filter( 'the_content', 'tierhilfe_produkt_einmal', 9999 );

/**
 * Kacheln: Titelbilder mit Schrift, Plakate und Grafiken ganz zeigen (Liste in inc/kacheln.json).
 */
function tierhilfe_kachel_ausschnitt( $html, $post_id, $bild_id, $groesse ) {
	static $liste = null;
	if ( is_admin() || 'medium_large' !== $groesse || '' === $html || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $html;
	}
	if ( null === $liste ) {
		$liste = json_decode( (string) file_get_contents( __DIR__ . '/kacheln.json' ), true );
		$liste = is_array( $liste ) ? $liste : array();
	}
	$bild = new WP_HTML_Tag_Processor( $html );
	if ( ! $bild->next_tag( 'img' ) ) {
		return $html;
	}
	$name = strtolower( rawurldecode( basename( (string) wp_parse_url( (string) $bild->get_attribute( 'src' ), PHP_URL_PATH ) ) ) );
	$name = (string) preg_replace( array( '/\.(?:avif|webp)(?=\.\w+$)/', '/\.(?:jpe?g|webp|png|avif)$/', '/-\d+x\d+$/' ), '', $name );
	if ( ! isset( $liste[ $name ] ) ) {
		return $html;
	}
	$wert = (string) $liste[ $name ];
	$bild->set_attribute( 'style', 'g' === $wert ? 'object-fit:contain' : 'object-position:50% ' . (int) $wert . '%' );
	return $bild->get_updated_html();
}
add_filter( 'post_thumbnail_html', 'tierhilfe_kachel_ausschnitt', 20, 4 );
