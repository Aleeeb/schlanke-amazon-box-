<?php
/**
 * Updates der eigenen Pakete anstoßen: nur die Version aus der Update-Datei im eigenen Repository, mit Prüfsumme,
 * nur neuer als installiert. Nichts Fremdes, keine Neuinstallation.
 *
 * @package AB_ANB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AB_ANB_REPO = 'https://github.com/Aleeeb/schlanke-amazon-box-/';
const AB_ANB_ROH  = 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/';

/** Schlüssel => array( Art, Hauptdatei bzw. Theme-Ordner, Update-Datei ). */
function ab_anb_pakete() {
	return array(
		'affiliate'  => array( 'plugin', '1ab-affiliate-help.php', AB_ANB_ROH . 'main/update-1ab-affiliate-help.json' ),
		'speed'      => array( 'plugin', '1ab-speed.php', AB_ANB_ROH . 'main/update-1ab-speed.json' ),
		'spamschutz' => array( 'plugin', '1ab-spamschutz.php', AB_ANB_ROH . 'main/update-1ab-spamschutz.json' ),
		'seo'        => array( 'plugin', '1ab-seo.php', AB_ANB_ROH . 'main/seo/update.json' ),
		'statistik'  => array( 'plugin', 'mini-statistik.php', AB_ANB_ROH . 'main/statistik/update.json' ),
		'theme'      => array( 'theme', 'tierhilfe', function_exists( 'tierhilfe_update_quelle' ) ? tierhilfe_update_quelle() : AB_ANB_ROH . 'theme-tierhilfe/update-tierhilfe.json' ),
	);
}

/** Installiert? array( 'ordner', 'version', 'datei' ) oder null. */
function ab_anb_paket_stand( array $d ) {
	if ( 'theme' === $d[0] ) {
		$t = wp_get_theme( $d[1] );
		return $t->exists() ? array( 'ordner' => $d[1], 'version' => (string) $t->get( 'Version' ), 'datei' => $d[1] ) : null;
	}
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	foreach ( get_plugins() as $datei => $p ) {
		if ( basename( $datei ) === $d[1] && '.' !== dirname( $datei ) ) {
			return array( 'ordner' => dirname( $datei ), 'version' => (string) $p['Version'], 'datei' => $datei );
		}
	}
	return null;
}

/** Update-Datei lesen und prüfen. */
function ab_anb_paket_quelle( $url ) {
	$r = wp_safe_remote_get( add_query_arg( 't', time(), $url ), array( 'timeout' => 8 ) );
	$j = ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ? json_decode( wp_remote_retrieve_body( $r ), true ) : null;
	if ( ! is_array( $j ) || empty( $j['version'] ) || empty( $j['zip'] ) || empty( $j['sha256'] ) || 0 !== strpos( (string) $j['zip'], AB_ANB_REPO ) || ! preg_match( '~^[a-f0-9]{64}$~iD', (string) $j['sha256'] ) ) {
		return null;
	}
	return $j;
}

function ab_anb_w_pakete() {
	$l = array();
	foreach ( ab_anb_pakete() as $k => $d ) {
		$s = ab_anb_paket_stand( $d );
		if ( $s ) {
			$q   = ab_anb_paket_quelle( $d[2] );
			$l[] = array(
				'paket'       => $k,
				'installiert' => $s['version'],
				'verfuegbar'  => $q ? $q['version'] : null,
				'neuer'       => $q && version_compare( $q['version'], $s['version'], '>' ),
			);
		}
	}
	return array( 'pakete' => $l );
}

function ab_anb_w_paket_aktualisieren( array $a ) {
	$d = ab_anb_pakete()[ $a['paket'] ];
	$s = ab_anb_paket_stand( $d );
	if ( ! $s ) {
		return new WP_Error( 'fehlt', 'Dieses Paket ist hier nicht installiert.' );
	}
	$q = ab_anb_paket_quelle( $d[2] );
	if ( ! $q || ! version_compare( $q['version'], $s['version'], '>' ) ) {
		return new WP_Error( 'aktuell', 'Es gibt keine neuere Version (installiert: ' . $s['version'] . ').' );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/theme.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	if ( 'direct' !== get_filesystem_method() ) {
		return new WP_Error( 'dateien', 'Diese Website erlaubt keine direkten Datei-Änderungen. Bitte in WordPress aktualisieren.' );
	}
	if ( ! wp_is_file_mod_allowed( 'ab_anb_update' ) ) {
		return new WP_Error( 'dateien', 'Datei-Änderungen sind auf dieser Website abgeschaltet.' );
	}
	$zip = download_url( $q['zip'] );
	if ( is_wp_error( $zip ) ) {
		return new WP_Error( 'laden', 'Das ZIP ließ sich nicht laden.' );
	}
	if ( ! hash_equals( strtolower( $q['sha256'] ), (string) hash_file( 'sha256', $zip ) ) ) {
		wp_delete_file( $zip );
		return new WP_Error( 'summe', 'Die Prüfsumme stimmt nicht. Es wurde nichts installiert.' );
	}
	// Auf den Seiten heißen die Ordner teils anders als im ZIP: passend benennen, damit keine zweite Kopie entsteht.
	$ordner = $s['ordner'];
	$um     = static function ( $quelle ) use ( $ordner ) {
		global $wp_filesystem;
		if ( is_wp_error( $quelle ) || basename( $quelle ) === $ordner ) {
			return $quelle;
		}
		$ziel = trailingslashit( dirname( untrailingslashit( $quelle ) ) ) . $ordner . '/';
		return $wp_filesystem->move( untrailingslashit( $quelle ), untrailingslashit( $ziel ), true ) ? $ziel : new WP_Error( 'ordner', 'Umbenennen fehlgeschlagen.' );
	};
	add_filter( 'upgrader_source_selection', $um, 20 );
	$skin = new Automatic_Upgrader_Skin();
	$u    = 'theme' === $d[0] ? new Theme_Upgrader( $skin ) : new Plugin_Upgrader( $skin );
	ob_start();
	$r = $u->install( $zip, array( 'overwrite_package' => true ) );
	ob_end_clean();
	remove_filter( 'upgrader_source_selection', $um, 20 );
	wp_delete_file( $zip );
	if ( true !== $r ) {
		return new WP_Error( 'update', 'Das Update ist fehlgeschlagen' . ( is_wp_error( $r ) ? ': ' . $r->get_error_message() : '.' ) );
	}
	wp_clean_plugins_cache( false );
	wp_clean_themes_cache( false );
	$neu = ab_anb_paket_stand( $d );
	return array(
		'paket'   => $a['paket'],
		'vorher'  => $s['version'],
		'nachher' => $neu ? $neu['version'] : null,
	);
}
