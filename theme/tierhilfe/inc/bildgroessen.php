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
