<?php
/**
 * Ersatz für die Klasse WPSEO_Options von Yoast, nur geladen, wenn Yoast nicht aktiv ist.
 * Liest die von Yoast gespeicherten Optionen, damit Themes (z. B. Neve) ohne Yoast nicht abstürzen.
 *
 * @package 1AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable Squiz.Commenting, Generic.Files.OneObjectStructurePerFile
/**
 * Schlanker Ersatz: nur Lesen.
 */
class WPSEO_Options {
	/**
	 * Wert einer Yoast-Einstellung.
	 *
	 * @param string $key     Schlüssel.
	 * @param mixed  $default Standard.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		foreach ( array( 'wpseo_titles', 'wpseo', 'wpseo_social' ) as $name ) {
			$o = get_option( $name );
			if ( is_array( $o ) && array_key_exists( $key, $o ) ) {
				return $o[ $key ];
			}
		}
		return $default;
	}

	/**
	 * Alle Werte einer Yoast-Optionsgruppe.
	 *
	 * @param array $names Namen.
	 * @return array
	 */
	public static function get_options( $names = array() ) {
		$out = array();
		foreach ( (array) $names as $name ) {
			$o = get_option( $name );
			if ( is_array( $o ) ) {
				$out = array_merge( $out, $o );
			}
		}
		return $out;
	}

	/**
	 * Schreiben ist im Ersatz bewusst abgeschaltet.
	 *
	 * @return bool
	 */
	public static function set() {
		return false;
	}
}
