<?php
/**
 * Tierhilfe – Cloudflare-Zwischenspeicher automatisch leeren: gezielt nur die betroffenen Seiten, alles nur bei seitenweiten Änderungen.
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
 * Cache leeren.
 *
 * @param string[] $adressen Nur diese Adressen; leer = die ganze Zone.
 * @return bool Erfolg.
 */
function tierhilfe_cf_leeren( $adressen = array() ) {
	$w = tierhilfe_cf_werte();
	if ( '' === $w['zone'] || '' === $w['token'] ) {
		return false;
	}
	$adressen = array_values( array_unique( array_filter( (array) $adressen ) ) );
	// Sehr viele Adressen (Sammelbearbeitung): lieber einmal alles.
	$pakete = array( array( 'purge_everything' => true ) );
	if ( $adressen && count( $adressen ) <= 90 ) {
		$pakete = array();
		// Cloudflare nimmt je Aufruf höchstens 30 Adressen.
		foreach ( array_chunk( $adressen, 30 ) as $teil ) {
			$pakete[] = array( 'files' => $teil );
		}
	}
	$ok = true;
	foreach ( $pakete as $paket ) {
		$antwort = wp_remote_post(
			'https://api.cloudflare.com/client/v4/zones/' . rawurlencode( $w['zone'] ) . '/purge_cache',
			array(
				'timeout' => 5,
				'headers' => array(
					'Authorization' => 'Bearer ' . $w['token'],
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $paket ),
			)
		);
		$daten = is_wp_error( $antwort ) ? null : json_decode( wp_remote_retrieve_body( $antwort ), true );
		$ok    = ! empty( $daten['success'] ) && $ok;
	}
	update_option(
		'tierhilfe_cf_stand',
		array(
			'zeit'  => time(),
			'ok'    => $ok,
			'menge' => isset( $pakete[0]['files'] ) ? count( $adressen ) : 0,
		),
		false
	);
	return $ok;
}

/**
 * Merken, was am Ende dieses Aufrufs geleert werden soll (auch bei vielen Änderungen nur einmal).
 *
 * @param string[]|null $adressen Betroffene Adressen; null = alles.
 */
function tierhilfe_cf_vormerken( $adressen = null ) {
	static $angemeldet = false;
	if ( null === $adressen ) {
		$GLOBALS['tierhilfe_cf_alles'] = true;
	} elseif ( $adressen ) {
		$bisher                           = isset( $GLOBALS['tierhilfe_cf_adressen'] ) ? $GLOBALS['tierhilfe_cf_adressen'] : array();
		$GLOBALS['tierhilfe_cf_adressen'] = array_merge( $bisher, $adressen );
	} else {
		return;
	}
	if ( ! $angemeldet ) {
		$angemeldet = true;
		add_action( 'shutdown', 'tierhilfe_cf_ausfuehren' );
	}
}

/**
 * Am Ende des Aufrufs: alles oder nur die gesammelten Adressen leeren.
 */
function tierhilfe_cf_ausfuehren() {
	if ( ! empty( $GLOBALS['tierhilfe_cf_alles'] ) ) {
		tierhilfe_cf_leeren();
	} elseif ( ! empty( $GLOBALS['tierhilfe_cf_adressen'] ) ) {
		tierhilfe_cf_leeren( $GLOBALS['tierhilfe_cf_adressen'] );
	}
}

/**
 * Alle Adressen, auf denen ein Beitrag erscheint: er selbst, Startseite, Beitragsseite, Kategorien, Schlagwörter, Autor, Feed.
 *
 * @param WP_Post $beitrag Beitrag.
 * @return string[]
 */
function tierhilfe_cf_beitrag_adressen( $beitrag ) {
	$liste = array( get_permalink( $beitrag ), home_url( '/' ), get_feed_link() );
	if ( 'post' === $beitrag->post_type ) {
		$seite = (int) get_option( 'page_for_posts' );
		if ( $seite ) {
			$liste[] = get_permalink( $seite );
		}
		$liste[] = get_author_posts_url( (int) $beitrag->post_author );
	}
	$archiv = get_post_type_archive_link( $beitrag->post_type );
	if ( $archiv ) {
		$liste[] = $archiv;
	}
	foreach ( get_object_taxonomies( $beitrag->post_type ) as $tax ) {
		if ( ! is_taxonomy_viewable( $tax ) ) {
			continue;
		}
		$begriffe = get_the_terms( $beitrag, $tax );
		foreach ( is_array( $begriffe ) ? $begriffe : array() as $begriff ) {
			$link = get_term_link( $begriff );
			if ( is_string( $link ) ) {
				$liste[] = $link;
			}
		}
	}
	return (array) apply_filters( 'tierhilfe_cf_adressen', array_values( array_filter( $liste ) ), $beitrag );
}

/**
 * Vor dem Ändern oder Löschen eines öffentlichen Beitrags: die bisherigen Adressen merken (alte Adresse, alte Kategorien).
 *
 * @param int $id Beitrag.
 */
function tierhilfe_cf_vor_aenderung( $id ) {
	$beitrag = get_post( $id );
	if ( $beitrag && 'publish' === $beitrag->post_status && is_post_type_viewable( $beitrag->post_type ) ) {
		tierhilfe_cf_vormerken( tierhilfe_cf_beitrag_adressen( $beitrag ) );
	}
}
add_action( 'pre_post_update', 'tierhilfe_cf_vor_aenderung', 10, 1 );
add_action( 'before_delete_post', 'tierhilfe_cf_vor_aenderung', 10, 1 );

/**
 * Nur öffentlich Sichtbares zählt: Entwürfe und automatische Speicherungen leeren nichts.
 *
 * @param string  $neu     Neuer Status.
 * @param string  $alt     Alter Status.
 * @param WP_Post $beitrag Beitrag.
 */
function tierhilfe_cf_bei_beitrag( $neu, $alt, $beitrag ) {
	if ( 'publish' === $neu && is_post_type_viewable( $beitrag->post_type ) ) {
		tierhilfe_cf_vormerken( tierhilfe_cf_beitrag_adressen( $beitrag ) );
	}
}
add_action( 'transition_post_status', 'tierhilfe_cf_bei_beitrag', 10, 3 );

/**
 * Freigegebene oder zurückgezogene Kommentare: nur die Seite, unter der sie stehen.
 *
 * @param string     $neu       Neuer Status.
 * @param string     $alt       Alter Status.
 * @param WP_Comment $kommentar Kommentar.
 */
function tierhilfe_cf_bei_kommentar( $neu, $alt, $kommentar ) {
	if ( 'approved' === $neu || 'approved' === $alt ) {
		tierhilfe_cf_vormerken( array_filter( array( get_permalink( (int) $kommentar->comment_post_ID ) ) ) );
	}
}
add_action( 'transition_comment_status', 'tierhilfe_cf_bei_kommentar', 10, 3 );

/**
 * Neuer Kommentar, der sofort erscheint.
 *
 * @param int        $id     Kommentar.
 * @param int|string $status Freigabe.
 */
function tierhilfe_cf_bei_neuem_kommentar( $id, $status ) {
	$kommentar = 1 === (int) $status ? get_comment( $id ) : null;
	if ( $kommentar ) {
		tierhilfe_cf_vormerken( array_filter( array( get_permalink( (int) $kommentar->comment_post_ID ) ) ) );
	}
}
add_action( 'comment_post', 'tierhilfe_cf_bei_neuem_kommentar', 10, 2 );

/**
 * Widgets sind Einstellungen (sidebars_widgets, widget_…) und stehen auf vielen Seiten: alles leeren.
 *
 * @param string $name Name der geänderten Einstellung.
 */
function tierhilfe_cf_bei_einstellung( $name ) {
	if ( 'sidebars_widgets' === $name || 0 === strpos( $name, 'widget_' ) ) {
		tierhilfe_cf_vormerken();
	}
}
add_action( 'updated_option', 'tierhilfe_cf_bei_einstellung' );

/**
 * Updates: alles leeren, außer es kamen nur Übersetzungen.
 *
 * @param object $updater Updater.
 * @param array  $info    Was aktualisiert wurde.
 */
function tierhilfe_cf_bei_update( $updater, $info ) {
	if ( ! isset( $info['type'] ) || 'translation' !== $info['type'] ) {
		tierhilfe_cf_vormerken();
	}
}
add_action( 'upgrader_process_complete', 'tierhilfe_cf_bei_update', 10, 2 );

foreach ( array( 'customize_save_after', 'wp_update_nav_menu', 'switch_theme', 'activated_plugin', 'deactivated_plugin' ) as $tierhilfe_cf_anlass ) {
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
	echo '<p>' . esc_html__( 'After a change to a page, only the affected pages are removed from the Cloudflare cache. Menu, widget, design and plugin changes empty everything.', 'tierhilfe' ) . '</p>';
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
