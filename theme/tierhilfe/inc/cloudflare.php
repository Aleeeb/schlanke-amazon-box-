<?php
/**
 * Tierhilfe – Cloudflare-Zwischenspeicher automatisch leeren, wenn sich an der Website etwas ändert.
 *
 * Einstellungen unter Design > Cloudflare-Cache: Zonen-ID und ein API-Token, der nur „Cache Purge“ für diese Zone darf.
 * Ohne beides passiert nichts. Der Token steht in der Datenbank dieser Website und wird nie angezeigt oder exportiert.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gespeicherte Einstellungen.
 *
 * @return array{zone:string,token:string}
 */
function tierhilfe_cf_werte() {
	$w = get_option( 'tierhilfe_cf', array() );
	return array(
		'zone'  => isset( $w['zone'] ) ? (string) $w['zone'] : '',
		'token' => isset( $w['token'] ) ? (string) $w['token'] : '',
	);
}

/**
 * Cache der ganzen Zone leeren.
 *
 * @return bool Erfolg.
 */
function tierhilfe_cf_leeren() {
	$w = tierhilfe_cf_werte();
	if ( '' === $w['zone'] || '' === $w['token'] ) {
		return false;
	}
	$antwort = wp_remote_post(
		'https://api.cloudflare.com/client/v4/zones/' . rawurlencode( $w['zone'] ) . '/purge_cache',
		array(
			'timeout' => 5,
			'headers' => array(
				'Authorization' => 'Bearer ' . $w['token'],
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( array( 'purge_everything' => true ) ),
		)
	);
	$daten = is_wp_error( $antwort ) ? null : json_decode( wp_remote_retrieve_body( $antwort ), true );
	$ok    = ! empty( $daten['success'] );
	update_option(
		'tierhilfe_cf_stand',
		array(
			'zeit' => time(),
			'ok'   => $ok,
		),
		false
	);
	return $ok;
}

/**
 * Merken, dass am Ende dieses Aufrufs geleert werden soll (auch bei vielen Änderungen nur einmal).
 */
function tierhilfe_cf_vormerken() {
	static $vorgemerkt = false;
	if ( ! $vorgemerkt ) {
		$vorgemerkt = true;
		add_action( 'shutdown', 'tierhilfe_cf_leeren' );
	}
}

/**
 * Nur öffentlich Sichtbares zählt: Entwürfe und automatische Speicherungen leeren nichts.
 *
 * @param string  $neu     Neuer Status.
 * @param string  $alt     Alter Status.
 * @param WP_Post $beitrag Beitrag.
 */
function tierhilfe_cf_bei_beitrag( $neu, $alt, $beitrag ) {
	if ( ( 'publish' === $neu || 'publish' === $alt ) && is_post_type_viewable( $beitrag->post_type ) ) {
		tierhilfe_cf_vormerken();
	}
}
add_action( 'transition_post_status', 'tierhilfe_cf_bei_beitrag', 10, 3 );

/**
 * Freigegebene oder zurückgezogene Kommentare.
 *
 * @param string     $neu Neuer Status.
 * @param string     $alt Alter Status.
 */
function tierhilfe_cf_bei_kommentar( $neu, $alt ) {
	if ( 'approved' === $neu || 'approved' === $alt ) {
		tierhilfe_cf_vormerken();
	}
}
add_action( 'transition_comment_status', 'tierhilfe_cf_bei_kommentar', 10, 2 );

/**
 * Neuer Kommentar, der sofort erscheint.
 *
 * @param int        $id     Kommentar.
 * @param int|string $status Freigabe.
 */
function tierhilfe_cf_bei_neuem_kommentar( $id, $status ) {
	if ( 1 === (int) $status ) {
		tierhilfe_cf_vormerken();
	}
}
add_action( 'comment_post', 'tierhilfe_cf_bei_neuem_kommentar', 10, 2 );

/**
 * Widgets sind Einstellungen (sidebars_widgets, widget_…).
 *
 * @param string $name Name der geänderten Einstellung.
 */
function tierhilfe_cf_bei_einstellung( $name ) {
	if ( 'sidebars_widgets' === $name || 0 === strpos( $name, 'widget_' ) ) {
		tierhilfe_cf_vormerken();
	}
}
add_action( 'updated_option', 'tierhilfe_cf_bei_einstellung' );

foreach ( array( 'deleted_post', 'customize_save_after', 'wp_update_nav_menu', 'switch_theme', 'upgrader_process_complete', 'activated_plugin', 'deactivated_plugin' ) as $tierhilfe_cf_anlass ) {
	add_action( $tierhilfe_cf_anlass, 'tierhilfe_cf_vormerken', 10, 0 );
}
unset( $tierhilfe_cf_anlass );

/**
 * Einstellungsseite anmelden.
 */
function tierhilfe_cf_menue() {
	add_theme_page( __( 'Cloudflare cache', 'tierhilfe' ), __( 'Cloudflare cache', 'tierhilfe' ), 'manage_options', 'tierhilfe-cloudflare', 'tierhilfe_cf_seite' );
}
add_action( 'admin_menu', 'tierhilfe_cf_menue' );

/**
 * Speichern und/oder leeren.
 */
function tierhilfe_cf_speichern() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'tierhilfe' ) );
	}
	check_admin_referer( 'tierhilfe_cf' );
	$w    = tierhilfe_cf_werte();
	$zone = isset( $_POST['zone'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_POST['zone'] ) ) ) : '';
	$neu  = isset( $_POST['token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['token'] ) ) ) : '';
	update_option(
		'tierhilfe_cf',
		array(
			'zone'  => $zone,
			// Leeres Feld = gespeicherten Token behalten.
			'token' => '' !== $neu ? $neu : $w['token'],
		),
		false
	);
	tierhilfe_cf_leeren();
	wp_safe_redirect( admin_url( 'themes.php?page=tierhilfe-cloudflare' ) );
	exit;
}
add_action( 'admin_post_tierhilfe_cf', 'tierhilfe_cf_speichern' );

/**
 * Die Einstellungsseite.
 */
function tierhilfe_cf_seite() {
	$w     = tierhilfe_cf_werte();
	$stand = get_option( 'tierhilfe_cf_stand' );
	echo '<div class="wrap"><h1>' . esc_html__( 'Cloudflare cache', 'tierhilfe' ) . '</h1>';
	echo '<p>' . esc_html__( 'Empties the Cloudflare cache automatically after every change to the website.', 'tierhilfe' ) . '</p>';
	if ( is_array( $stand ) ) {
		echo '<p><strong>' . esc_html( $stand['ok'] ? __( 'Last emptying succeeded:', 'tierhilfe' ) : __( 'Last emptying failed:', 'tierhilfe' ) ) . '</strong> ' . esc_html( wp_date( 'd.m.Y H:i', (int) $stand['zeit'] ) ) . '</p>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tierhilfe_cf">';
	wp_nonce_field( 'tierhilfe_cf' );
	echo '<table class="form-table"><tr><th><label for="th-cf-zone">' . esc_html__( 'Zone ID', 'tierhilfe' ) . '</label></th><td><input class="regular-text" id="th-cf-zone" name="zone" value="' . esc_attr( $w['zone'] ) . '"></td></tr>';
	echo '<tr><th><label for="th-cf-token">' . esc_html__( 'API token (cache purge only)', 'tierhilfe' ) . '</label></th><td><input class="regular-text" id="th-cf-token" type="password" name="token" autocomplete="new-password" placeholder="' . esc_attr( '' !== $w['token'] ? __( 'stored', 'tierhilfe' ) : '' ) . '"></td></tr></table>';
	submit_button( __( 'Save and empty now', 'tierhilfe' ) );
	echo '</form></div>';
}
