<?php
/**
 * Artikelkarten (ab-karte__bild): größere Bildfassung mitgeben, sonst ist das Bild am Handy unscharf.
 * Die Karten stehen teils fest im Artikeltext mit der 300 px breiten Datei, deshalb wird das fertige HTML ergänzt.
 *
 * @package Tierhilfe
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ergänzt ein Karten-Bild um die 768 px breite Fassung, wenn es sie im Uploads-Ordner gibt.
 *
 * @param array $m Treffer, [0] ist das img-Tag.
 * @return string
 */
function tierhilfe_karten_bild( $m ) {
	$tag = $m[0];
	if ( function_exists( 'tierhilfe_bild_leiter' ) && false === stripos( $tag, ' srcset=' ) ) {
		$leiter = tierhilfe_bild_leiter( $tag, '(max-width: 700px) 92vw, 360px' );
		if ( '' !== $leiter ) {
			return $leiter;
		}
	}
	if ( false !== stripos( $tag, ' srcset=' ) || ! preg_match( '~\ssrc="([^"]+)-300x\d+\.(webp|jpe?g|png)"~i', $tag, $q ) ) {
		return $tag;
	}
	$ablage = wp_get_upload_dir();
	$basis  = preg_replace( '~^https?:~', '', $ablage['baseurl'] );
	$adresse = preg_replace( '~^https?:~', '', $q[1] );
	if ( 0 !== strpos( $adresse, $basis . '/' ) || false !== strpos( $adresse, '..' ) ) {
		return $tag;
	}
	$datei  = $ablage['basedir'] . substr( $adresse, strlen( $basis ) );
	$gross  = glob( $datei . '-768x*.' . $q[2] );
	if ( ! $gross || ! preg_match( '~-768x\d+\.' . $q[2] . '$~i', $gross[0], $g ) ) {
		return $tag;
	}
	$klein = trim( substr( $q[0], strlen( ' src="' ) ), '"' );
	$neu   = $q[1] . $g[0];
	return str_replace(
		$q[0],
		' src="' . esc_url( $neu ) . '" srcset="' . esc_url( $klein ) . ' 300w, ' . esc_url( $neu ) . ' 768w" sizes="(max-width: 700px) 92vw, 360px"',
		$tag
	);
}

add_filter(
	'the_content',
	function ( $html ) {
		if ( false === strpos( $html, 'ab-karte__bild' ) ) {
			return $html;
		}
		return preg_replace_callback( '~<img\b[^>]*\bab-karte__bild\b[^>]*>~i', 'tierhilfe_karten_bild', $html );
	},
	25
);
