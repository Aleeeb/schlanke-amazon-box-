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
 * Kachelbilder: zusätzlich zur 768 px breiten Datei eine Fassung mit 600 px (nur wenn sie mindestens 15 % kleiner ist) und, wenn vorhanden,
 * die 300 px breite anbieten. Bildschirme mit hoher Auflösung laden weiter 768 px.
 *
 * @param string $tag    Das img-Tag.
 * @param string $breite Angezeigte Breite am großen Bildschirm, z. B. "300px".
 * @return string
 */
function tierhilfe_kachel_bildsatz( $tag, $breite ) {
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
 * Ehrliche sizes-Angabe für Kachelbilder: Das Bild wird in der Kachel um rund 14 % vergrößert dargestellt (Zoom),
 * und "auto" misst nur die Kachel ohne Zoom. Darum feste Breite etwas über der Kachelbreite, damit auch ein Bildschirm
 * mit Faktor 1 (großer Monitor) die 600er Datei bekommt und nicht die 300er.
 *
 * @param string $tag    Das img-Tag.
 * @param string $breite Kachelbreite am großen Bildschirm, z. B. "300px".
 * @return string
 */
function tierhilfe_kachel_sizes( $tag, $breite ) {
	$neu = array(
		'300px' => '380px',
		'440px' => '560px',
		'360px' => '440px',
	);
	$b   = isset( $neu[ $breite ] ) ? $neu[ $breite ] : $breite;
	return (string) preg_replace( '#\ssizes="[^"]*"#', ' sizes="(max-width: 700px) 92vw, ' . $b . '"', $tag, 1 );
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
				return $t[1] . tierhilfe_kachel_sizes( tierhilfe_kachel_bildsatz( $t[2], $breite ), $breite );
			},
			$teil
		);
		$teile[ $i ] = preg_replace_callback(
			'#<img\b[^>]*\bab-karte__bild\b[^>]*>#',
			function ( $t ) {
				return tierhilfe_kachel_sizes( tierhilfe_kachel_bildsatz( $t[0], '360px' ), '360px' );
			},
			$teile[ $i ]
		);
	}
	return implode( '', $teile );
}
add_filter( 'the_content', 'tierhilfe_kacheln', 26 );

/**
 * WordPress setzt "auto, " später wieder vor die sizes-Angabe (Lazy Load). Bei Kachelbildern misst der Browser dann nur die
 * Kachel ohne Zoom und wählt zu kleine Dateien. Darum bei Kachelbildern "auto, " zum Schluss entfernen.
 *
 * @param string $inhalt Fertiger Beitragstext.
 * @return string
 */
function tierhilfe_kachel_ohne_auto( $inhalt ) {
	if ( is_admin() || false === strpos( $inhalt, 'sizes="auto, ' ) ) {
		return $inhalt;
	}
	return (string) preg_replace_callback(
		'#<figure class="rh-karte__bild[^"]*"[^>]*>.*?</figure>|<img\b[^>]*\bab-karte__bild\b[^>]*>#s',
		function ( $t ) {
			return str_replace( 'sizes="auto, ', 'sizes="', $t[0] );
		},
		$inhalt
	);
}
add_filter( 'the_content', 'tierhilfe_kachel_ohne_auto', 9999 );

/**
 * Footer-Widget "rhf-karten": Vorschaubilder stehen von Hand als 300-px-Datei im Widget und sind am Bildschirm mit hoher
 * Auflösung zu klein. Hier die 768-px-Fassung als zweite Datei anbieten (nur wenn sie existiert), Lazy Load bleibt.
 *
 * @param string $inhalt HTML des Custom-HTML-Widgets.
 * @return string
 */
function tierhilfe_footer_karten_bildsatz( $inhalt ) {
	if ( false === strpos( $inhalt, 'rhf-karten' ) ) {
		return $inhalt;
	}
	$up = wp_upload_dir( null, false );
	return (string) preg_replace_callback(
		'#<img\b(?![^>]*\ssrcset=)([^>]*?)\ssrc="((?:https?:)?[^"]*?/uploads/([^"]+?)-300x169\.webp)"([^>]*)>#i',
		function ( $t ) use ( $up ) {
			if ( false !== strpos( $t[3], '..' ) || ! is_file( trailingslashit( $up['basedir'] ) . $t[3] . '-768x432.webp' ) ) {
				return $t[0];
			}
			$gross = preg_replace( '#-300x169\.webp$#', '-768x432.webp', $t[2] );
			return '<img' . $t[1] . ' src="' . $t[2] . '" srcset="' . esc_url( $t[2] ) . ' 300w, ' . esc_url( $gross ) . ' 768w" sizes="(max-width: 700px) 92vw, 190px"' . $t[4] . '>';
		},
		$inhalt
	);
}
add_filter( 'widget_custom_html_content', 'tierhilfe_footer_karten_bildsatz', 20 );


/**
 * Fehlende Breite und Höhe an Bildern im Text nachtragen (beta.170): Bilder, die WordPress nicht als Anhang erkennt
 * (altes Format, ohne wp-image-Klasse), bekommen die Maße aus der Datei im Upload-Ordner. Das verhindert Springen der Seite (CLS).
 * Nur Dateien aus dem eigenen Upload-Ordner, Maße je Datei einmal gelesen und im Objekt-Cache gemerkt.
 *
 * @param string $inhalt Fertiger Beitragstext.
 * @return string
 */
function tierhilfe_bild_masse_nachtragen( $inhalt ) {
	if ( is_admin() || is_feed() || false === strpos( $inhalt, '<img' ) ) {
		return $inhalt;
	}
	$up    = wp_upload_dir( null, false );
	$basis = $up['baseurl'];
	return (string) preg_replace_callback(
		'#<img\b[^>]*>#i',
		function ( $t ) use ( $up, $basis ) {
			$tag = $t[0];
			if ( preg_match( '/\swidth=["\']?\d+/i', $tag ) && preg_match( '/\sheight=["\']?\d+/i', $tag ) ) {
				return $tag;
			}
			if ( ! preg_match( '/\ssrc=["\']([^"\']+)["\']/i', $tag, $q ) || 0 !== strpos( $q[1], $basis . '/' ) ) {
				return $tag;
			}
			$pfad = strtok( substr( $q[1], strlen( $basis ) ), '?' );
			if ( false === $pfad || false !== strpos( $pfad, '..' ) ) {
				return $tag;
			}
			$schluessel = 'th_masse_' . md5( $pfad );
			$masse      = wp_cache_get( $schluessel, 'tierhilfe' );
			if ( false === $masse ) {
				$datei  = $up['basedir'] . $pfad;
				$m      = is_file( $datei ) ? wp_getimagesize( $datei ) : false;
				$masse  = $m && $m[0] > 0 && $m[1] > 0 ? array( (int) $m[0], (int) $m[1] ) : array( 0, 0 );
				wp_cache_set( $schluessel, $masse, 'tierhilfe', DAY_IN_SECONDS );
			}
			if ( ! $masse[0] ) {
				return $tag;
			}
			// Vorhandene Teil-Angaben entfernen, dann beide sauber setzen.
			$tag = (string) preg_replace( '/\s(width|height)=["\']?\d*["\']?/i', '', $tag );
			return (string) preg_replace( '/<img\b/i', '<img width="' . $masse[0] . '" height="' . $masse[1] . '"', $tag, 1 );
		},
		$inhalt
	);
}
add_filter( 'the_content', 'tierhilfe_bild_masse_nachtragen', 22 );
