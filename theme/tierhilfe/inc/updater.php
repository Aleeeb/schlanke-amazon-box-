<?php
/**
 * Tierhilfe – Updates über das GitHub-Repo (wie bei den 1AB-Plugins), mit SHA-256-Prüfung.
 *
 * Aufgabe:
 * - Liest update-tierhilfe.json aus dem Repo: { "version": "…", "zip": "https://github.com/Aleeeb/schlanke-amazon-box-/raw/…", "sha256": "…" }
 *   und meldet WordPress eine neuere Version. Danach läuft alles über die normale WordPress-Aktualisierung
 *   (Dashboard > Aktualisierungen bzw. Design > Themes, auf Wunsch auch automatisch).
 * - Prüft das heruntergeladene ZIP vor dem Einspielen gegen die SHA-256-Summe. Fehlt die Summe oder stimmt sie
 *   nicht, wird nichts installiert.
 *
 * Sicherheit und Tempo:
 * - Diese Datei wird nur im Backend, im WordPress-Hintergrundlauf (Cron) und mit WP-CLI geladen (functions.php),
 *   im Frontend also nie.
 * - Eine Anfrage an GitHub gibt es nur im Backend für angemeldete Leute mit dem Recht „update_themes“,
 *   höchstens alle 12 Stunden (oder bei „Erneut prüfen“). Der Hintergrundlauf nutzt nur das gemerkte Ergebnis.
 * - Das ZIP muss aus diesem Repo stammen; die Adresse der JSON-Datei steht fest im Code.
 *
 * Adresse ändern (z. B. nach dem Zusammenführen in main): define( 'TIERHILFE_UPDATE_JSON', 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/main/update-tierhilfe.json' );
 * in wp-config.php. Updates ganz abschalten: define( 'TIERHILFE_UPDATE_AUS', true );
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Das Repo, aus dem Updates kommen dürfen. */
const TIERHILFE_UPDATE_REPO = 'https://github.com/Aleeeb/schlanke-amazon-box-/';

/**
 * Adresse der update-tierhilfe.json (Standard: main, seit 1.0.0-beta.196).
 *
 * @return string
 */
function tierhilfe_update_quelle() {
	if ( defined( 'TIERHILFE_UPDATE_JSON' ) && 0 === strpos( (string) TIERHILFE_UPDATE_JSON, 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/' ) ) {
		return (string) TIERHILFE_UPDATE_JSON;
	}
	return 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/main/update-tierhilfe.json';
}

/**
 * Daten aus update-tierhilfe.json (gemerkt für 1 Stunde). Fragt GitHub nur im Backend, im Hintergrundlauf und per WP-CLI.
 *
 * @return array<string,string> version, zip, sha256 – oder leer.
 */
function tierhilfe_update_daten() {
	$daten = get_site_transient( 'tierhilfe_update' );
	$neu   = isset( $_GET['force-check'] ) && current_user_can( 'update_themes' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Lesen: WordPress-Knopf „Erneut prüfen“.
	if ( is_array( $daten ) && ! $neu ) {
		return $daten;
	}
	$hintergrund = wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
	if ( ! $hintergrund && ( ! is_admin() || wp_doing_ajax() || ! current_user_can( 'update_themes' ) ) ) {
		return is_array( $daten ) ? $daten : array(); // Frontend und Besucher: nie nach außen fragen.
	}
	$antwort = wp_safe_remote_get( add_query_arg( 't', time(), tierhilfe_update_quelle() ), array( 'timeout' => 8 ) );
	$roh     = ( ! is_wp_error( $antwort ) && 200 === (int) wp_remote_retrieve_response_code( $antwort ) ) ? json_decode( (string) wp_remote_retrieve_body( $antwort ), true ) : null;
	$daten   = array();
	if ( is_array( $roh ) ) {
		$version = isset( $roh['version'] ) ? (string) $roh['version'] : '';
		$zip     = isset( $roh['zip'] ) ? (string) $roh['zip'] : '';
		$summe   = isset( $roh['sha256'] ) ? strtolower( (string) $roh['sha256'] ) : '';
		if ( preg_match( '/^[0-9][0-9a-z.\-]{0,30}$/i', $version ) && 0 === strpos( $zip, TIERHILFE_UPDATE_REPO ) && preg_match( '/^[a-f0-9]{64}$/', $summe ) ) {
			$daten = array(
				'version' => $version,
				'zip'     => esc_url_raw( $zip ),
				'sha256'  => $summe,
			);
		}
	}
	set_site_transient( 'tierhilfe_update', $daten, HOUR_IN_SECONDS );
	return $daten;
}

/**
 * Meldet WordPress die Version aus dem Repo (auch ohne neue Version, damit „Automatische Updates“ wählbar ist).
 *
 * @param mixed $stand Inhalt des Zwischenspeichers „update_themes“.
 * @return mixed
 */
function tierhilfe_update_melden( $stand ) {
	if ( ! is_object( $stand ) || defined( 'TIERHILFE_UPDATE_AUS' ) ) {
		return $stand;
	}
	$daten = tierhilfe_update_daten();
	if ( empty( $daten['version'] ) ) {
		return $stand;
	}
	$ordner      = get_template();
	$eintrag     = array(
		'theme'        => $ordner,
		'new_version'  => $daten['version'],
		'url'          => TIERHILFE_UPDATE_REPO . 'tree/main/theme',
		'package'      => $daten['zip'],
		'requires'     => '6.5',
		'requires_php' => '7.4',
	);
	$installiert = (string) wp_get_theme( $ordner )->get( 'Version' );
	foreach ( array( 'response', 'no_update' ) as $feld ) {
		if ( ! isset( $stand->$feld ) || ! is_array( $stand->$feld ) ) {
			$stand->$feld = array();
		}
		unset( $stand->{$feld}[ $ordner ] );
	}
	if ( version_compare( $daten['version'], $installiert, '>' ) ) {
		$stand->response[ $ordner ] = $eintrag;
	} else {
		$stand->no_update[ $ordner ] = $eintrag;
	}
	return $stand;
}
add_filter( 'site_transient_update_themes', 'tierhilfe_update_melden' );

/**
 * Lädt das Theme-ZIP selbst herunter und prüft die SHA-256-Summe, bevor WordPress es auspackt.
 *
 * @param mixed  $antwort Bisheriges Ergebnis (false = WordPress lädt selbst).
 * @param string $paket   Adresse des ZIPs.
 * @return mixed Pfad der geprüften Datei, WP_Error oder unverändert.
 */
function tierhilfe_update_pruefen( $antwort, $paket ) {
	$daten = get_site_transient( 'tierhilfe_update' );
	if ( false !== $antwort || ! is_string( $paket ) || 0 !== strpos( $paket, TIERHILFE_UPDATE_REPO ) || false === strpos( $paket, '/theme/tierhilfe-' ) ) {
		return $antwort; // Nicht unser Paket.
	}
	if ( ! is_array( $daten ) || empty( $daten['zip'] ) || $paket !== $daten['zip'] ) {
		// Ohne passende Prüfsumme nichts installieren; der nächste Lauf versucht es erneut.
		return new WP_Error( 'tierhilfe_summe', __( 'The checksum of the theme update does not match. Nothing was installed.', 'tierhilfe' ) );
	}
	if ( ! function_exists( 'download_url' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	$datei = download_url( $paket, 300 );
	if ( is_wp_error( $datei ) ) {
		return $datei;
	}
	if ( empty( $daten['sha256'] ) || ! hash_equals( (string) $daten['sha256'], (string) hash_file( 'sha256', $datei ) ) ) {
		wp_delete_file( $datei );
		return new WP_Error( 'tierhilfe_summe', __( 'The checksum of the theme update does not match. Nothing was installed.', 'tierhilfe' ) );
	}
	return $datei;
}
add_filter( 'upgrader_pre_download', 'tierhilfe_update_pruefen', 10, 2 );

/**
 * Das Theme installiert neue Versionen selbst (WordPress-Hintergrundlauf, zweimal am Tag).
 * Nur abschalten: define( 'TIERHILFE_AUTO_AUS', true ); in wp-config.php.
 *
 * @param mixed  $auto    Bisherige Entscheidung.
 * @param object $angebot Angebotenes Theme-Update.
 * @return mixed
 */
function tierhilfe_update_selbst( $auto, $angebot ) {
	if ( defined( 'TIERHILFE_UPDATE_AUS' ) || defined( 'TIERHILFE_AUTO_AUS' ) || ! isset( $angebot->theme ) || get_template() !== $angebot->theme ) {
		return $auto;
	}
	return true;
}
add_filter( 'auto_update_theme', 'tierhilfe_update_selbst', 20, 2 );

/**
 * Keine Mail nach gelungenen automatischen Theme-Updates; Fehlermeldungen bleiben.
 *
 * @param bool  $senden     Bisherige Entscheidung.
 * @param array $ergebnisse Ergebnisse des Laufs.
 * @return bool
 */
function tierhilfe_update_mail( $senden, $ergebnisse = array() ) {
	foreach ( (array) $ergebnisse as $e ) {
		if ( ! is_object( $e ) || true !== $e->result ) {
			return $senden;
		}
	}
	return false;
}
add_filter( 'auto_theme_update_send_email', 'tierhilfe_update_mail', 10, 2 );
