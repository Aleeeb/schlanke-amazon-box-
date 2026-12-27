<?php
/**
 * Auto-Update über GitHub (ab 0.4.0): liest anbindung/update.json auf main, zeigt das Update in der Plugin-Liste
 * und prüft das ZIP vor dem Einspielen mit der SHA-256-Summe. Die Schalter „Automatische Updates“ der Plugin-Liste wirken damit.
 * Wird nur im Backend und im Cron geladen, nie bei Besuchern.
 *
 * @package AB_ANB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AB_ANB_UPDATE_JSON', 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/main/anbindung/update.json' );

/**
 * Liest die Update-JSON (6 Stunden zwischengespeichert, bei Fehlern 1 Stunde).
 *
 * @param bool $frisch Zwischenspeicher übergehen.
 * @return array|null Felder version, zip, sha256.
 */
function ab_anb_update_json( $frisch = false ) {
	$t = $frisch ? false : get_transient( 'ab_anb_update_json' );
	if ( is_array( $t ) ) {
		return empty( $t['version'] ) ? null : $t;
	}
	$r = wp_remote_get( AB_ANB_UPDATE_JSON, array( 'timeout' => 8 ) );
	$j = ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) ? json_decode( wp_remote_retrieve_body( $r ), true ) : null;
	if ( is_array( $j ) && ! empty( $j['version'] ) && ! empty( $j['zip'] ) && 0 === strpos( (string) $j['zip'], 'https://github.com/Aleeeb/' ) ) {
		set_transient( 'ab_anb_update_json', $j, 6 * HOUR_IN_SECONDS );
		return $j;
	}
	set_transient( 'ab_anb_update_json', array(), HOUR_IN_SECONDS );
	return null;
}

add_filter(
	'pre_set_site_transient_update_plugins',
	function ( $t ) {
		if ( ! is_object( $t ) ) {
			return $t;
		}
		$key = plugin_basename( AB_ANB_DIR . '1ab-anbindung.php' );
		$j   = ab_anb_update_json();
		$o   = (object) array(
			'id'          => 'ab-anbindung/' . $key,
			'slug'        => dirname( $key ),
			'plugin'      => $key,
			'new_version' => $j ? $j['version'] : AB_ANB_VERSION,
			'url'         => 'https://github.com/Aleeeb/schlanke-amazon-box-/tree/main/anbindung',
			'package'     => $j ? $j['zip'] : '',
		);
		if ( $j && version_compare( $j['version'], AB_ANB_VERSION, '>' ) ) {
			$t->response[ $key ] = $o;
			unset( $t->no_update[ $key ] );
		} else {
			$t->no_update[ $key ] = $o; // damit der Schalter „Automatische Updates“ erscheint.
			unset( $t->response[ $key ] );
		}
		return $t;
	}
);

add_filter(
	'upgrader_pre_download',
	function ( $r, $paket, $upgrader = null, $extra = array() ) {
		$j       = ab_anb_update_json();
		$unseres = ! empty( $extra['plugin'] ) && plugin_basename( AB_ANB_DIR . '1ab-anbindung.php' ) === $extra['plugin'];
		if ( ! $j || empty( $j['sha256'] ) || (string) $paket !== (string) $j['zip'] ) {
			// Ohne Prüfsumme wird nichts aus dem Netz installiert. Ein selbst hochgeladenes ZIP bleibt möglich.
			if ( $unseres && preg_match( '~^https?://~i', (string) $paket ) ) {
				return new WP_Error( 'ab_anb_summe', 'Keine Prüfsumme zu diesem Update. Es wurde nichts installiert.' );
			}
			return $r;
		}
		$datei = download_url( $paket );
		if ( is_wp_error( $datei ) ) {
			return $datei;
		}
		if ( ! hash_equals( strtolower( $j['sha256'] ), strtolower( (string) hash_file( 'sha256', $datei ) ) ) ) {
			wp_delete_file( $datei );
			return new WP_Error( 'ab_anb_summe', 'Die Prüfsumme des Updates stimmt nicht. Es wurde nichts installiert.' );
		}
		return $datei;
	},
	5,
	4
);

add_filter(
	'plugin_action_links_' . plugin_basename( AB_ANB_DIR . '1ab-anbindung.php' ),
	function ( $l ) {
		if ( current_user_can( 'update_plugins' ) && isset( $_GET['ab_anb_update_jetzt'] ) && check_admin_referer( 'ab_anb_update_jetzt' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			delete_transient( 'ab_anb_update_json' );
			ab_anb_update_json( true );
			delete_site_transient( 'update_plugins' );
		}
		array_unshift( $l, '<a href="' . esc_url( wp_nonce_url( admin_url( 'plugins.php?ab_anb_update_jetzt=1' ), 'ab_anb_update_jetzt' ) ) . '">Nach Updates suchen</a>' );
		return $l;
	}
);

/**
 * Das ZIP enthält den Ordner „1ab-anbindung“, auf den Seiten heißt der Plugin-Ordner aber teils anders (zum Beispiel „1ab-anbindung-xyz“).
 * Damit kein zweiter Ordner entsteht, wird der entpackte Ordner vor dem Einspielen passend umbenannt.
 */
add_filter(
	'upgrader_source_selection',
	function ( $quelle, $remote, $upgrader, $extra = array() ) {
		$key = plugin_basename( AB_ANB_DIR . '1ab-anbindung.php' );
		if ( empty( $extra['plugin'] ) || $extra['plugin'] !== $key || is_wp_error( $quelle ) ) {
			return $quelle;
		}
		$ziel = trailingslashit( dirname( untrailingslashit( $quelle ) ) ) . dirname( $key ) . '/';
		if ( untrailingslashit( $ziel ) === untrailingslashit( $quelle ) ) {
			return $quelle;
		}
		global $wp_filesystem;
		if ( $wp_filesystem && $wp_filesystem->move( untrailingslashit( $quelle ), untrailingslashit( $ziel ), true ) ) {
			return $ziel;
		}
		return $quelle;
	},
	10,
	4
);
