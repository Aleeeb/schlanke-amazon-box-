<?php
/**
 * Artikelkarten (1AB SEO, Klasse ab-karte__bild): größere Bildfassung mitgeben, sonst ist das Bild am Handy unscharf.
 *
 * @package Tierhilfe
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'wp_get_attachment_image_attributes',
	function ( $attr, $anhang ) {
		if ( empty( $attr['class'] ) || false === strpos( $attr['class'], 'ab-karte__bild' ) ) {
			return $attr;
		}
		$gross = wp_get_attachment_image_src( $anhang->ID, 'medium_large' );
		if ( ! $gross || $gross[1] < 600 ) {
			return $attr;
		}
		$satz  = array();
		$klein = wp_get_attachment_image_src( $anhang->ID, 'medium' );
		if ( $klein && $klein[1] < $gross[1] ) {
			$satz[] = $klein[0] . ' ' . (int) $klein[1] . 'w';
		}
		$satz[]         = $gross[0] . ' ' . (int) $gross[1] . 'w';
		$attr['src']    = $gross[0];
		$attr['srcset'] = implode( ', ', $satz );
		$attr['sizes']  = '(max-width: 700px) 92vw, 360px';
		return $attr;
	},
	99,
	2
);
