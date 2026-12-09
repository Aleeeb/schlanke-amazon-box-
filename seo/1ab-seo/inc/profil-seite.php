<?php
/**
 * Reiter „Profil“ (ab 0.11.0): Name, Texte, Autor, Verbindungen, Unterstützung, Naturschutz, Fußzeile und Menüs je Seite.
 * Leere Felder nehmen die Vorlage (auf rattenhilfe.net/rathelp.net die bisherigen festen Werte, sonst neutrale Werte aus WordPress).
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Profil speichern.
 *
 * @return string Meldung.
 */
function ab_seo_profil_speichern_formular() {
	$def  = ab_seo_profil_felder_def();
	$neu  = array();
	$post = isset( $_POST['ab_profil'] ) && is_array( $_POST['ab_profil'] ) ? wp_unslash( $_POST['ab_profil'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification -- Nonce prüft der Aufrufer, Felder werden unten einzeln bereinigt.
	foreach ( $def as $k => $d ) {
		$roh = isset( $post[ $k ] ) ? (string) $post[ $k ] : '';
		switch ( $d[1] ) {
			case 'url':
				$wert = esc_url_raw( trim( $roh ) );
				break;
			case 'textarea':
				$wert = sanitize_textarea_field( $roh );
				break;
			case 'zeilen':
				$wert = array_values( array_filter( array_map( 'sanitize_text_field', preg_split( '/\R/', $roh ) ) ) );
				break;
			case 'orgs':
				$wert = ab_seo_profil_orgs_lesen( sanitize_textarea_field( $roh ) );
				break;
			default:
				$wert = sanitize_text_field( $roh );
		}
		if ( 'schwester_sprache' === $k ) {
			$wert = strtolower( substr( preg_replace( '/[^a-z]/i', '', $wert ), 0, 5 ) );
		}
		if ( is_array( $wert ) ? ! empty( $wert ) : '' !== $wert ) {
			$neu[ $k ] = $wert;
		}
	}
	update_option( 'ab_seo_profil', $neu );
	update_option( 'ab_seo_profil_fertig', time(), false );
	// Die älteren Einzelfelder sind jetzt im Profil enthalten.
	foreach ( array( 'ab_seo_amazon_text', 'ab_seo_ebay_text', 'ab_seo_ebay_url', 'ab_seo_affiliate_nach', 'ab_seo_amazon_tag' ) as $alt ) {
		delete_option( $alt );
	}
	delete_transient( 'ab_seo_llms_de' );
	delete_transient( 'ab_seo_llms_en' );
	delete_transient( 'ab_seo_ampel' );
	return 'Profil gespeichert (' . count( $neu ) . ' eigene Angaben, der Rest kommt aus der Vorlage).';
}

/**
 * Wert eines Felds für das Formular: eigener Eintrag, sonst ältere Einzeloption.
 *
 * @param string $k   Schlüssel.
 * @param array  $own Eigene Einträge.
 * @return mixed
 */
function ab_seo_profil_feldwert( $k, $own ) {
	if ( isset( $own[ $k ] ) ) {
		return $own[ $k ];
	}
	$alt = array(
		'amazon_text'    => 'ab_seo_amazon_text',
		'ebay_text'      => 'ab_seo_ebay_text',
		'ebay_url'       => 'ab_seo_ebay_url',
		'affiliate_nach' => 'ab_seo_affiliate_nach',
		'affiliate_tag'  => 'ab_seo_amazon_tag',
		'name'           => 'ab_seo_name',
		'beschreibung'   => 'ab_seo_beschreibung',
	);
	return isset( $alt[ $k ] ) ? (string) get_option( $alt[ $k ], '' ) : '';
}

/**
 * Der Reiter „Profil“.
 */
function ab_seo_profil_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$meldung = '';
	if ( isset( $_POST['ab_seo_profil_speichern'] ) && check_admin_referer( 'ab_seo_profil' ) ) {
		$meldung = ab_seo_profil_speichern_formular();
	}
	if ( isset( $_POST['ab_seo_profil_leeren'] ) && check_admin_referer( 'ab_seo_profil' ) ) {
		delete_option( 'ab_seo_profil' );
		$meldung = 'Alle eigenen Profil-Angaben entfernt. Es gilt wieder die Vorlage.';
	}
	$own     = (array) get_option( 'ab_seo_profil', array() );
	$vorlage = ab_seo_profil_vorlage();
	$def     = ab_seo_profil_felder_def();

	echo '<div class="wrap"><h1>1AB SEO &amp; Social</h1>';
	if ( function_exists( 'ab_seo_reiter' ) ) {
		ab_seo_reiter( 'profil' );
	} elseif ( function_exists( 'ab_seo_umzug_reiter' ) ) {
		ab_seo_umzug_reiter( 'profil' );
	}
	if ( $meldung ) {
		echo '<div class="notice notice-success"><p>' . esc_html( $meldung ) . '</p></div>';
	}
	echo '<p style="max-width:860px">Hier steht alles, was 1AB SEO über diese Website sagt: im Schema für Google, in der Teilen-Vorschau, in der llms.txt, in der Autorenbox, in den Kästen der Seitenleiste und in der Fußzeile. ';
	echo ab_seo_profil_ist_rattenhilfe() ? 'Leere Felder nehmen die festen Werte von Rattenhilfe/Rathelp (grau im Feld).' : 'Leere Felder nehmen neutrale Werte aus WordPress (grau im Feld); Persönliches bleibt leer, bis es hier steht.';
	echo ' Sprache der Seite: <strong>' . esc_html( ab_seo_sprache() ) . '</strong>.</p>';
	echo '<form method="post">';
	wp_nonce_field( 'ab_seo_profil' );
	$gruppe = '';
	foreach ( $def as $k => $d ) {
		if ( $d[2] !== $gruppe ) {
			echo ( '' !== $gruppe ? '</tbody></table>' : '' ) . '<h2>' . esc_html( $d[2] ) . '</h2><table class="form-table"><tbody>';
			$gruppe = $d[2];
		}
		$wert = ab_seo_profil_feldwert( $k, $own );
		$vor  = isset( $vorlage[ $k ] ) ? $vorlage[ $k ] : '';
		$name = 'ab_profil[' . $k . ']';
		echo '<tr><th><label for="ab-p-' . esc_attr( $k ) . '">' . esc_html( $d[0] ) . '</label></th><td>';
		if ( 'orgs' === $d[1] ) {
			echo '<textarea class="large-text code" rows="6" id="ab-p-' . esc_attr( $k ) . '" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( ab_seo_profil_orgs_text( $vor ) ) . '">' . esc_textarea( ab_seo_profil_orgs_text( $wert ) ) . '</textarea>';
		} elseif ( 'zeilen' === $d[1] ) {
			echo '<textarea class="large-text" rows="4" id="ab-p-' . esc_attr( $k ) . '" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( implode( "\n", (array) $vor ) ) . '">' . esc_textarea( implode( "\n", (array) $wert ) ) . '</textarea>';
		} elseif ( 'textarea' === $d[1] ) {
			echo '<textarea class="large-text" rows="3" id="ab-p-' . esc_attr( $k ) . '" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( (string) $vor ) . '">' . esc_textarea( (string) $wert ) . '</textarea>';
		} else {
			echo '<input type="' . ( 'url' === $d[1] ? 'url' : 'text' ) . '" class="large-text" id="ab-p-' . esc_attr( $k ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $wert ) . '" placeholder="' . esc_attr( (string) $vor ) . '">';
		}
		if ( '' !== $d[3] ) {
			echo '<p class="description">' . esc_html( $d[3] ) . '</p>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p><button class="button button-primary" name="ab_seo_profil_speichern" value="1">Profil speichern</button> ';
	if ( $own ) {
		echo '<button class="button" name="ab_seo_profil_leeren" value="1">Alle eigenen Angaben entfernen</button>';
	}
	echo '</p></form>';
	$p = ab_seo_profil();
	echo '<h2>So sieht es gerade aus</h2><table class="widefat striped" style="max-width:860px"><tbody>';
	foreach ( array( 'name', 'beschreibung', 'autor', 'schwester', 'affiliate_tag', 'amazon_url' ) as $k ) {
		echo '<tr><td style="width:220px">' . esc_html( $def[ $k ][0] ) . '</td><td>' . esc_html( (string) $p[ $k ] ) . '</td></tr>';
	}
	echo '<tr><td>' . esc_html( $def['orgs'][0] ) . '</td><td>' . esc_html( implode( ', ', array_map( function ( $o ) { return $o[0]; }, (array) $p['orgs'] ) ) ) . '</td></tr>'; // phpcs:ignore Generic.Functions.OpeningFunctionBraceKernighanRitchie
	echo '</tbody></table></div>';
}
