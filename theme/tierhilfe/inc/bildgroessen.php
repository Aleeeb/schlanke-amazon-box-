<?php
/**
 * Tierhilfe – Ehrliche Angabe zur Anzeigebreite von Bildern im Text, damit der Browser die passende Datei lädt.
 * Die Bilder selbst und ihre Qualität bleiben unverändert; Bildschirme mit hoher Auflösung bekommen weiter die große Fassung.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * sizes-Angaben im Beitragstext anpassen: Hochkantbilder stehen am Desktop 300 px breit, sonst füllt ein Bild
 * höchstens die Textspalte (Standard rund 620 px).
 *
 * @param string $inhalt Fertiger Beitragstext.
 * @return string
 */
function tierhilfe_bild_groessen( $inhalt ) {
	if ( is_admin() || false === strpos( $inhalt, 'sizes=' ) ) {
		return $inhalt;
	}
	// Breite und Volle Breite nicht anfassen.
	return (string) preg_replace_callback(
		'#<figure\b[^>]*class="([^"]*)"[^>]*>.*?</figure>#s',
		function ( $t ) {
			if ( preg_match( '/\balign(wide|full)\b|wp-block-gallery/', $t[1] ) ) {
				return $t[0];
			}
			$hoch = false !== strpos( $t[1], 'rh-hoch' );
			return (string) preg_replace_callback(
				'#sizes="(auto, )?\(max-width: (\d+)px\) 100vw, \d+px"#',
				function ( $s ) use ( $hoch ) {
					$breite = (int) $s[2];
					if ( $hoch ) {
						return 'sizes="' . $s[1] . '(min-width: 700px) 300px, 100vw"';
					}
					return $breite > 640 ? 'sizes="' . $s[1] . '(max-width: 680px) 100vw, 640px"' : $s[0];
				},
				$t[0]
			);
		},
		$inhalt
	);
}
add_filter( 'the_content', 'tierhilfe_bild_groessen', 20 );

/**
 * Zweite, kleinere Fassung eines Video-Vorschaubilds (768 px breit, hohe Qualität) für schmale Anzeigen.
 * Bildschirme mit hoher Auflösung laden weiter das große Original.
 *
 * @param string $url Adresse des Vorschaubilds.
 * @return string Fertige Attribute srcset und sizes oder leer.
 */
function tierhilfe_video_bildsatz( $url ) {
	$up    = wp_upload_dir( null, false );
	$basis = trailingslashit( $up['baseurl'] ) . 'rh-yt/';
	if ( 0 !== strpos( $url, $basis ) || ! preg_match( '/^[A-Za-z0-9_-]{11}(-[1-3])?\.jpg$/', substr( $url, strlen( $basis ) ) ) ) {
		return '';
	}
	$name  = substr( $url, strlen( $basis ), -4 );
	$ordner = trailingslashit( $up['basedir'] ) . 'rh-yt/';
	$gross = $ordner . $name . '.jpg';
	$klein = $ordner . $name . '.768.jpg';
	$masse = is_file( $gross ) ? wp_getimagesize( $gross ) : false;
	if ( ! $masse || $masse[0] <= 900 ) {
		return '';
	}
	// Direkt mit GD: unabhängig davon, ob ein Plugin die Ausgabe von WordPress auf ein anderes Format umstellt.
	if ( ! is_file( $klein ) ) {
		if ( ! function_exists( 'imagecreatefromjpeg' ) ) {
			return '';
		}
		$quelle = imagecreatefromjpeg( $gross );
		if ( ! $quelle ) {
			return '';
		}
		$hoehe = (int) round( 768 * $masse[1] / $masse[0] );
		$ziel  = imagecreatetruecolor( 768, $hoehe );
		imagecopyresampled( $ziel, $quelle, 0, 0, 0, 0, 768, $hoehe, $masse[0], $masse[1] );
		imageinterlace( $ziel, true );
		if ( ! imagejpeg( $ziel, $klein, 90 ) ) {
			return '';
		}
	}
	return ' srcset="' . esc_url( $basis . $name . '.768.jpg' ) . ' 768w, ' . esc_url( $url ) . ' ' . (int) $masse[0] . 'w" sizes="(max-width: 680px) 100vw, 640px"';
}

/**
 * Manche Beiträge enthalten die Video-Vorschau schon fertig gespeichert: Auch dort die kleinere Fassung anbieten.
 *
 * @param string $inhalt Fertiger Beitragstext.
 * @return string
 */
function tierhilfe_video_bildsatz_nachtragen( $inhalt ) {
	if ( is_admin() || false === strpos( $inhalt, 'rh-yt__vorschau' ) ) {
		return $inhalt;
	}
	return (string) preg_replace_callback(
		'#<img class="rh-yt__vorschau" src="([^"]+)"(?![^>]*\ssrcset=)#',
		function ( $t ) {
			return $t[0] . tierhilfe_video_bildsatz( $t[1] );
		},
		$inhalt
	);
}
add_filter( 'the_content', 'tierhilfe_video_bildsatz_nachtragen', 21 );

/**
 * Mediathek-ID zu einer Upload-Adresse (auch Fassungen wie "-300x200" und "-scaled"). Ergebnis wird je Anfrage gemerkt.
 *
 * @param string $url Adresse einer Bilddatei in uploads.
 * @return int 0, wenn keine passende Datei in der Mediathek.
 */
function tierhilfe_mediathek_id( $url ) {
	static $merk = array();
	if ( isset( $merk[ $url ] ) ) {
		return $merk[ $url ];
	}
	$id   = (int) attachment_url_to_postid( $url );
	$ohne = (string) preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $url );
	if ( ! $id && $ohne !== $url ) {
		$id = (int) attachment_url_to_postid( $ohne );
	}
	if ( ! $id ) {
		$id = (int) attachment_url_to_postid( (string) preg_replace( '/(\.[a-z0-9]+)$/i', '-scaled$1', $ohne ) );
	}
	$merk[ $url ] = $id;
	return $id;
}

/**
 * Bild-Tag mit der ganzen Leiter an vorhandenen Breiten aus der Mediathek versorgen (z. B. 300, 480 … 2560 px),
 * damit Handy eine kleine, großer Bildschirm und Fernseher eine große Datei bekommen. Nur wenn es mindestens drei Fassungen gibt.
 *
 * @param string $tag   Das img-Tag.
 * @param string $sizes Angezeigte Breite (sizes-Wert).
 * @return string Neues Tag oder leer, wenn nichts zu verbessern ist.
 */
function tierhilfe_bild_leiter( $tag, $sizes ) {
	if ( ! preg_match( '#\ssrc="([^"]+\.(?:webp|jpe?g|png))"#i', $tag, $q ) ) {
		return '';
	}
	$ablage = wp_get_upload_dir();
	$basis  = preg_replace( '#^https?:#', '', $ablage['baseurl'] ) . '/';
	$rest   = preg_replace( '#^https?:#', '', $q[1] );
	if ( '/' === substr( $rest, 0, 1 ) && '//' !== substr( $rest, 0, 2 ) ) {
		$basis = (string) wp_parse_url( $ablage['baseurl'], PHP_URL_PATH ) . '/';
	}
	if ( 0 !== strpos( $rest, $basis ) || false !== strpos( $rest, '..' ) ) {
		return '';
	}
	$id = tierhilfe_mediathek_id( $q[1] );
	if ( ! $id ) {
		return '';
	}
	$satz = wp_get_attachment_image_srcset( $id, 'full' );
	if ( ! $satz || substr_count( $satz, ' ' ) < 5 || substr_count( $satz, ',' ) < 2 ) {
		return '';
	}
	$tag = preg_replace( '#\ssrcset="[^"]*"#', '', $tag, 1 );
	$tag = preg_replace( '#\ssizes="[^"]*"#', '', $tag, 1 );
	return (string) preg_replace( '#^<img\b#', '<img srcset="' . esc_attr( $satz ) . '" sizes="' . esc_attr( $sizes ) . '"', $tag, 1 );
}

/**
 * Kachelbilder: zusätzlich zur 768 px breiten Datei eine Fassung mit 600 px (nur wenn sie mindestens 15 % kleiner ist) und, wenn vorhanden,
 * die 300 px breite anbieten. Bildschirme mit hoher Auflösung laden weiter 768 px.
 *
 * @param string $tag    Das img-Tag.
 * @param string $breite Angezeigte Breite am großen Bildschirm, z. B. "300px".
 * @return string
 */
function tierhilfe_kachel_bildsatz( $tag, $breite ) {
	$leiter = tierhilfe_bild_leiter( $tag, '(max-width: 700px) 92vw, ' . $breite );
	if ( '' !== $leiter ) {
		return $leiter;
	}
	if ( false !== strpos( $tag, ' 600w' ) || ! preg_match( '#\ssrc="([^"]+?)(-768x(\d+))?\.(webp|jpe?g)"#i', $tag, $q ) ) {
		return $tag;
	}
	$hat_satz = false !== stripos( $tag, ' srcset=' );
	// Mit vorhandenem srcset zeigt src oft auf die 768er-Datei; ohne 768er-Datei bleibt das Tag, wie es ist.
	if ( '' === $q[2] ) {
		return $tag;
	}
	$up    = wp_upload_dir( null, false );
	$basis = preg_replace( '#^https?:#', '', $up['baseurl'] ) . '/';
	$rest  = preg_replace( '#^https?:#', '', $q[1] );
	// Im Text stehen Adressen auch ohne Domain (/wp-content/uploads/…).
	if ( '/' === substr( $rest, 0, 1 ) && '//' !== substr( $rest, 0, 2 ) ) {
		$basis = (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ) . '/';
	}
	if ( 0 !== strpos( $rest, $basis ) || false !== strpos( $rest, '..' ) ) {
		return $tag;
	}
	$stamm = trailingslashit( $up['basedir'] ) . substr( $rest, strlen( $basis ) );
	$typ   = 'webp' === strtolower( $q[4] ) ? 'webp' : 'jpeg';
	$gross = $stamm . $q[2] . '.' . $q[4];
	$klein = $stamm . $q[2] . '.k600.' . $q[4];
	$lesen = 'imagecreatefrom' . $typ;
	$schreiben = 'image' . $typ;
	if ( ! is_file( $klein ) ) {
		if ( ! is_file( $gross ) || ! function_exists( $lesen ) || ! function_exists( $schreiben ) ) {
			return $tag;
		}
		$quelle = $lesen( $gross );
		if ( ! $quelle || ! imageistruecolor( $quelle ) ) {
			return $tag;
		}
		$hoehe = (int) round( 600 * imagesy( $quelle ) / imagesx( $quelle ) );
		$ziel  = imagecreatetruecolor( 600, $hoehe );
		imagealphablending( $ziel, false );
		imagesavealpha( $ziel, true );
		imagecopyresampled( $ziel, $quelle, 0, 0, 0, 0, 600, $hoehe, imagesx( $quelle ), imagesy( $quelle ) );
		if ( 'jpeg' === $typ ) {
			imageinterlace( $ziel, true );
		}
		if ( ! $schreiben( $ziel, $klein, 82 ) ) {
			return $tag;
		}
	}
	// Nur anbieten, wenn die Datei wirklich spart (sonst bringt sie dem Leser nichts).
	if ( ! is_file( $gross ) || filesize( $klein ) > 0.85 * filesize( $gross ) ) {
		$mittel = '';
	} else {
		$mittel = esc_url( $q[1] . $q[2] . '.k600.' . $q[4] ) . ' 600w, ';
	}
	if ( $hat_satz ) {
		return (string) preg_replace( '#(\ssrcset="[^"]*?)([^\s,"]+ 768w)#', '${1}' . $mittel . '${2}', $tag, 1 );
	}
	$satz  = $mittel . esc_url( $q[1] . $q[2] . '.' . $q[4] ) . ' 768w';
	$dreih = (int) round( 300 * (int) $q[3] / 768 );
	foreach ( array( $dreih, $dreih - 1, $dreih + 1 ) as $h ) {
		if ( is_file( $stamm . '-300x' . $h . '.' . $q[4] ) ) {
			$satz = esc_url( $q[1] . '-300x' . $h . '.' . $q[4] ) . ' 300w, ' . $satz;
			break;
		}
	}
	return str_replace( $q[0], $q[0] . ' srcset="' . $satz . '" sizes="(max-width: 700px) 92vw, ' . $breite . '"', $tag );
}

/**
 * Kachelbilder im Text (rh-karte und ab-karte).
 *
 * @param string $inhalt Fertiger Beitragstext.
 * @return string
 */
function tierhilfe_kacheln( $inhalt ) {
	if ( is_admin() || ( false === strpos( $inhalt, 'rh-karte__bild' ) && false === strpos( $inhalt, 'ab-karte__bild' ) ) ) {
		return $inhalt;
	}
	// rh-zwei: breitere Kacheln zu zweit; rh-raster: schmale Kacheln.
	$teile = preg_split( '#(<div class="rh-(?:zwei|raster)\b[^"]*"[^>]*>)#', $inhalt, -1, PREG_SPLIT_DELIM_CAPTURE );
	$breite = '300px';
	foreach ( $teile as $i => $teil ) {
		if ( 1 === $i % 2 ) {
			$breite = false !== strpos( $teil, 'rh-zwei' ) ? '440px' : '300px';
			continue;
		}
		$teile[ $i ] = preg_replace_callback(
			'#(<figure class="rh-karte__bild[^"]*"[^>]*>\s*(?:<a\b[^>]*>\s*)?)(<img\b[^>]*>)#',
			function ( $t ) use ( $breite ) {
				return $t[1] . tierhilfe_kachel_bildsatz( $t[2], $breite );
			},
			$teil
		);
		$teile[ $i ] = preg_replace_callback(
			'#<img\b[^>]*\bab-karte__bild\b[^>]*>#',
			function ( $t ) {
				return tierhilfe_kachel_bildsatz( $t[0], '360px' );
			},
			$teile[ $i ]
		);
	}
	return implode( '', $teile );
}
add_filter( 'the_content', 'tierhilfe_kacheln', 26 );
