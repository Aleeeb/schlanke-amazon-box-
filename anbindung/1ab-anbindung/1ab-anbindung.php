<?php
/**
 * Plugin Name: 1AB Anbindung
 * Description: Verbindet diese Website sicher mit Claude und ChatGPT (MCP mit OAuth-Anmeldung). Sie dürfen Inhalte lesen und eigene Entwürfe anlegen; mit „Alles verwalten“ auch veröffentlichen und Einstellungen ändern, mit Änderungsprotokoll und Rückgängig. Nichts wird gelöscht. Nach dem Aktivieren ausgeschaltet. Lädt für Besucher nichts.
 * Version: 0.5.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Alexander Böckmann
 * License: GPL-2.0-or-later
 * Text Domain: 1ab-anbindung
 *
 * @package AB_ANB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AB_ANB_VERSION', '0.5.0' );
define( 'AB_ANB_DIR', plugin_dir_path( __FILE__ ) );
define( 'AB_ANB_ROLLE', 'ab_claude' );

/**
 * Das Konto „Claude“ ist nur für diese Schnittstelle da: keine Anmeldung mit Passwort,
 * kein Anwendungspasswort, kein Zurücksetzen. Die Filter laufen nur bei einer Anmeldung, nicht bei Besuchern.
 */
add_filter(
	'wp_authenticate_user',
	static function ( $user ) {
		if ( $user instanceof WP_User && in_array( AB_ANB_ROLLE, (array) $user->roles, true ) ) {
			return new WP_Error( 'ab_anb_gesperrt', 'Dieses Konto kann sich nicht anmelden.' );
		}
		return $user;
	},
	99
);
add_filter(
	'wp_is_application_passwords_available_for_user',
	static function ( $ja, $user ) {
		return $user instanceof WP_User && in_array( AB_ANB_ROLLE, (array) $user->roles, true ) ? false : $ja;
	},
	99,
	2
);
add_filter(
	'allow_password_reset',
	static function ( $ja, $id ) {
		$user = get_userdata( $id );
		return $user && in_array( AB_ANB_ROLLE, (array) $user->roles, true ) ? false : $ja;
	},
	99,
	2
);

/**
 * Weiche: Der Rest wird nur im Backend und bei Aufrufen der Schnittstelle geladen.
 * Ein normaler Seitenaufruf endet hier, ohne Datenbankabfrage, CSS oder JavaScript.
 */
$ab_anb_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore WordPress.Security
if ( is_admin() || false !== strpos( $ab_anb_uri, '1ab-anbindung/' ) || false !== strpos( $ab_anb_uri, '1ab-anbindung%2F' ) || 0 === strpos( $ab_anb_uri, '/.well-known/oauth-' ) ) {
	require_once AB_ANB_DIR . 'inc/kern.php';
	require_once AB_ANB_DIR . 'inc/oauth.php';
	require_once AB_ANB_DIR . 'inc/bilder.php';
	require_once AB_ANB_DIR . 'inc/werkzeuge.php';
	require_once AB_ANB_DIR . 'inc/pruefen.php';
	require_once AB_ANB_DIR . 'inc/journal.php';
	require_once AB_ANB_DIR . 'inc/verwalten.php';
	require_once AB_ANB_DIR . 'inc/einstellungen.php';
	require_once AB_ANB_DIR . 'inc/pakete.php';
	require_once AB_ANB_DIR . 'inc/mcp.php';
	// Nach einem Update die Tabellen anpassen, bevor etwas sie benutzt. Verbindungen bleiben erhalten.
	add_action( 'init', 'ab_anb_schema_pruefen', -10 );
	if ( is_admin() ) {
		require_once AB_ANB_DIR . 'inc/admin.php';
	}
}
unset( $ab_anb_uri );

// Veröffentlicht ein Mensch einen Text mit wartenden Bildern, werden sie freigegeben. Läuft nur beim Speichern.
add_action(
	'transition_post_status',
	static function ( $neu, $alt, $post ) {
		// Freigeben kann nur, wer selbst Dateien hochladen darf. „future“: geplante Beiträge, dort ist beim Erscheinen niemand angemeldet.
		if ( ( 'publish' !== $neu && 'future' !== $neu ) || false === strpos( $post->post_content, 'action=ab_anb_bild' ) || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		require_once AB_ANB_DIR . 'inc/kern.php';
		require_once AB_ANB_DIR . 'inc/bilder.php';
		ab_anb_schema_pruefen();
		ab_anb_bilder_einsetzen( $post );
	},
	10,
	3
);

// Auto-Update: nur im Backend und im Cron (dort läuft die automatische Aktualisierung), nie bei Besuchern.
if ( is_admin() || wp_doing_cron() ) {
	require_once AB_ANB_DIR . 'inc/updater.php';
}

register_activation_hook(
	__FILE__,
	static function () {
		require_once AB_ANB_DIR . 'inc/kern.php';
		ab_anb_tabellen();
		// Immer ausgeschaltet starten, auch nach erneutem Aktivieren.
		update_option( 'ab_anb_an', '0', false );
	}
);
register_deactivation_hook(
	__FILE__,
	static function () {
		require_once AB_ANB_DIR . 'inc/kern.php';
		ab_anb_sperren();
	}
);
