<?php
/**
 * Weiterleitungen (301) für zusammengelegte oder umbenannte Seiten.
 *
 * Liste unter Einstellungen → 1AB SEO & Social, eine Zeile je Weiterleitung:
 *   /artikel/alte-adresse/ → /artikel/neue-adresse/
 * Statt „→“ gehen auch Leerzeichen oder „=>“. Ziele nur auf der eigenen Seite.
 * Läuft nur, wenn WordPress sonst „nicht gefunden“ (404) melden würde: normale Seitenaufrufe kosten nichts.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pfad vereinheitlichen: nur der Pfad, klein, mit Schrägstrich am Ende.
 *
 * @param string $pfad Pfad oder Adresse.
 * @return string
 */
function ab_seo_wl_pfad( $pfad ) {
	$pfad = (string) wp_parse_url( trim( (string) $pfad ), PHP_URL_PATH );
	$pfad = '/' . trim( strtolower( rawurldecode( $pfad ) ), '/' );
	return '/' === $pfad ? '/' : $pfad . '/';
}

/**
 * Gespeicherte Liste als Zuordnung alter Pfad → Ziel.
 *
 * @return array<string,string>
 */
function ab_seo_wl_liste() {
	$liste = array();
	foreach ( preg_split( '/\R/', (string) get_option( 'ab_seo_weiterleitungen', '' ) ) as $zeile ) {
		$zeile = trim( $zeile );
		if ( '' === $zeile || '#' === $zeile[0] ) {
			continue;
		}
		$teile = preg_split( '/\s*(?:→|=>|->|\s)\s*/u', $zeile, 2 );
		if ( 2 !== count( $teile ) || '' === $teile[1] ) {
			continue;
		}
		$liste[ ab_seo_wl_pfad( $teile[0] ) ] = trim( $teile[1] );
	}
	return $liste;
}

/**
 * Liste beim Speichern bereinigen (eine Weiterleitung je Zeile, Ziel nur auf der eigenen Seite).
 *
 * @param string $text Eingabe.
 * @return string
 */
function ab_seo_wl_bereinigen( $text ) {
	$aus  = array();
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	foreach ( preg_split( '/\R/', sanitize_textarea_field( (string) $text ) ) as $zeile ) {
		$zeile = trim( $zeile );
		if ( '' === $zeile ) {
			continue;
		}
		if ( '#' === $zeile[0] ) {
			$aus[] = $zeile;
			continue;
		}
		$teile = preg_split( '/\s*(?:→|=>|->|\s)\s*/u', $zeile, 2 );
		if ( 2 !== count( $teile ) ) {
			continue;
		}
		$ziel_host = wp_parse_url( $teile[1], PHP_URL_HOST );
		if ( $ziel_host && $ziel_host !== $host ) {
			continue; // Nur Ziele auf der eigenen Seite.
		}
		$aus[] = ab_seo_wl_pfad( $teile[0] ) . ' → ' . trim( $teile[1] );
	}
	return implode( "\n", $aus );
}

add_action(
	'admin_init',
	function () {
		register_setting( 'ab_seo', 'ab_seo_weiterleitungen', array( 'sanitize_callback' => 'ab_seo_wl_bereinigen' ) );
	}
);

/**
 * Weiterleiten, bevor WordPress „nicht gefunden“ ausgibt.
 */
add_action(
	'template_redirect',
	function () {
		if ( ! is_404() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$liste = ab_seo_wl_liste();
		if ( ! $liste ) {
			return;
		}
		$pfad = ab_seo_wl_pfad( wp_unslash( $_SERVER['REQUEST_URI'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- nur der Pfad wird verglichen.
		if ( ! isset( $liste[ $pfad ] ) ) {
			return;
		}
		$ziel = $liste[ $pfad ];
		$ziel = 0 === strpos( $ziel, '/' ) ? home_url( $ziel ) : $ziel;
		$frage = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_QUERY ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' !== $frage && false === strpos( $ziel, '?' ) ) {
			$ziel .= '?' . $frage;
		}
		wp_safe_redirect( $ziel, 301, '1AB SEO' );
		exit;
	},
	1
);

/**
 * Feld auf der Einstellungsseite.
 */
add_action(
	'ab_seo_einstellungen_felder',
	function () {
		echo '<h2>Weiterleitungen</h2><p>Für zusammengelegte oder umbenannte Seiten. Eine Zeile je Weiterleitung: <code>/artikel/alte-adresse/ → /artikel/neue-adresse/</code>. Greift nur, wenn die alte Adresse sonst „nicht gefunden“ wäre (dauerhaft, 301). Zeilen mit # sind Notizen.</p>';
		echo '<textarea name="ab_seo_weiterleitungen" rows="10" class="large-text code">' . esc_textarea( (string) get_option( 'ab_seo_weiterleitungen', '' ) ) . '</textarea>';
		$n = count( ab_seo_wl_liste() );
		echo '<p class="description">' . esc_html( $n . ( 1 === $n ? ' Weiterleitung aktiv.' : ' Weiterleitungen aktiv.' ) ) . '</p>';
	}
);
