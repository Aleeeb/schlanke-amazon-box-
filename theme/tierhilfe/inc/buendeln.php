<?php
/**
 * Tierhilfe – Eine CSS-Datei und eine Skript-Datei je Seite.
 *
 * Fasst die Gestaltung (Bausteine, Quellen, Zusätzliches CSS, Block-CSS, 1AB SEO) und die Skripte des Themes
 * zusammen. Die Dateien liegen in uploads/tierhilfe/; der Name hängt am Inhalt, jede Änderung ergibt eine neue Datei.
 * Kann etwas nicht gelesen oder geschrieben werden, bleiben die einzelnen Dateien, wie sie sind.
 * Abschalten: add_filter( 'tierhilfe_alles_buendeln', '__return_false' );
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Soll diese Seite gebündelt werden?
 */
function tierhilfe_buendeln_an() {
	return ! is_admin() && ! is_customize_preview() && apply_filters( 'tierhilfe_alles_buendeln', true );
}

/**
 * Lokaler Pfad zu einer Adresse aus wp-content oder wp-includes; leer, wenn sie nicht dorthin zeigt.
 *
 * @param string $src Adresse der Datei.
 * @return string
 */
function tierhilfe_buendel_pfad( $src ) {
	$teile = wp_parse_url( $src );
	if ( empty( $teile['path'] ) || ( ! empty( $teile['host'] ) && wp_parse_url( home_url(), PHP_URL_HOST ) !== $teile['host'] ) ) {
		return '';
	}
	$orte = array(
		(string) wp_parse_url( content_url( '/' ), PHP_URL_PATH )  => trailingslashit( WP_CONTENT_DIR ),
		(string) wp_parse_url( includes_url( '/' ), PHP_URL_PATH ) => trailingslashit( ABSPATH . WPINC ),
	);
	foreach ( $orte as $anfang => $ordner ) {
		if ( 0 === strpos( $teile['path'], $anfang ) && false === strpos( $teile['path'], '..' ) ) {
			$pfad = $ordner . substr( $teile['path'], strlen( $anfang ) );
			return ( preg_match( '/\.(css|js)$/', $pfad ) && is_readable( $pfad ) ) ? $pfad : '';
		}
	}
	return '';
}

/**
 * Relative url()-Angaben auf den Ordner der ursprünglichen Datei umschreiben.
 *
 * @param string $css CSS.
 * @param string $src Adresse der ursprünglichen Datei.
 * @return string
 */
function tierhilfe_buendel_urls( $css, $src ) {
	$basis = trailingslashit( dirname( (string) wp_parse_url( $src, PHP_URL_PATH ) ) );
	return (string) preg_replace( '#url\(\s*(["\']?+)(?![a-z]+:|/|\#|%23)#i', 'url($1' . $basis, $css );
}

/**
 * Schreibt eine zusammengefasste Datei (falls neu) und gibt ihre Adresse zurück.
 *
 * @param string $art    'css' oder 'js'.
 * @param string $inhalt Inhalt.
 * @return string Adresse oder leer.
 */
function tierhilfe_buendel_datei( $art, $inhalt ) {
	$uploads = wp_upload_dir( null, false );
	if ( ! empty( $uploads['error'] ) ) {
		return '';
	}
	$name = 'tierhilfe/' . ( 'css' === $art ? 'alles-' : 'skripte-' ) . substr( md5( $inhalt ), 0, 12 ) . '.' . $art;
	$pfad = trailingslashit( $uploads['basedir'] ) . $name;
	$url  = set_url_scheme( trailingslashit( $uploads['baseurl'] ) . $name );
	if ( is_file( $pfad ) ) {
		return $url;
	}
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	if ( 'direct' !== get_filesystem_method() || ! WP_Filesystem() || ! wp_mkdir_p( dirname( $pfad ) ) ) {
		return '';
	}
	global $wp_filesystem;
	$zwischen = $pfad . '.' . wp_generate_password( 8, false ) . '.tmp';
	if ( ! $wp_filesystem->put_contents( $zwischen, $inhalt, FS_CHMOD_FILE ) || ! $wp_filesystem->move( $zwischen, $pfad, true ) ) {
		$wp_filesystem->delete( $zwischen );
		return '';
	}
	update_option( 'tierhilfe_letztes_' . $art, $url, true );
	return $url;
}

/**
 * CSS zusammenfassen, kurz bevor WordPress die Stile in den Kopf schreibt.
 */
function tierhilfe_css_buendeln() {
	static $fertig = false;
	if ( $fertig || ! tierhilfe_buendeln_an() ) {
		return;
	}
	$fertig = true;
	$stile  = wp_styles();
	$liste  = clone $stile;
	$liste->to_do = array();
	$liste->all_deps( $stile->queue );

	$namen = array();
	foreach ( $liste->to_do as $name ) {
		if ( in_array( $name, $stile->done, true ) ) {
			continue;
		}
		if ( preg_match( '/^(tierhilfe($|-)|wp-block-|classic-theme-styles$|ab-seo$)/', $name ) ) {
			$namen[] = $name;
		}
	}
	if ( count( $namen ) < 2 || ! in_array( 'tierhilfe', $namen, true ) ) {
		return;
	}
	$inhalt = '/* Tierhilfe ' . tierhilfe_version() . ": zusammengefasst (inc/buendeln.php). */\n";
	$teile  = array();
	foreach ( $namen as $name ) {
		$d = $stile->registered[ $name ];
		if ( ( $d->args && 'all' !== $d->args ) || ! empty( $d->extra['conditional'] ) || ( is_rtl() && ! empty( $d->extra['rtl'] ) ) ) {
			return;
		}
		$css = '';
		if ( $d->src ) {
			$src  = preg_match( '#^(https?:)?//#', $d->src ) ? $d->src : $stile->base_url . $d->src;
			$pfad = tierhilfe_buendel_pfad( $src );
			$css = $pfad ? (string) file_get_contents( $pfad ) : '';
			if ( '' === $css || false !== stripos( $css, '@import' ) ) {
				return;
			}
			$css = tierhilfe_buendel_urls( preg_replace( '/@charset[^;]+;/i', '', $css ), $src );
		}
		if ( ! empty( $d->extra['after'] ) ) {
			$css .= "\n" . implode( "\n", $d->extra['after'] );
		}
		$inhalt .= $css . "\n";
		$teile[] = $name;
	}
	$url = tierhilfe_buendel_datei( 'css', $inhalt );
	if ( ! $url ) {
		return;
	}
	foreach ( $teile as $name ) {
		if ( 'tierhilfe' !== $name ) {
			$stile->done[] = $name;
		}
	}
	$haupt      = $stile->registered['tierhilfe'];
	$haupt->src = $url;
	$haupt->ver = null;
	$haupt->deps = array();
	unset( $haupt->extra['after'] );
}
add_action( 'wp_print_styles', 'tierhilfe_css_buendeln', 999 );

/**
 * Skripte des Themes (und comment-reply) zu einer Datei zusammenfassen.
 */
function tierhilfe_js_buendeln() {
	if ( ! tierhilfe_buendeln_an() ) {
		return;
	}
	$skripte = wp_scripts();
	$namen   = array();
	foreach ( $skripte->queue as $name ) {
		if ( ! in_array( $name, $skripte->done, true ) && preg_match( '/^(tierhilfe($|-)|comment-reply$)/', $name )
			&& ! empty( $skripte->registered[ $name ]->src ) && empty( $skripte->registered[ $name ]->deps ) ) {
			$namen[] = $name;
		}
	}
	if ( count( $namen ) < 2 ) {
		return;
	}
	$inhalt = '/* Tierhilfe ' . tierhilfe_version() . ": zusammengefasst (inc/buendeln.php). */\n";
	foreach ( $namen as $name ) {
		$d    = $skripte->registered[ $name ];
		$src  = preg_match( '#^(https?:)?//#', $d->src ) ? $d->src : $skripte->base_url . $d->src;
		$pfad = tierhilfe_buendel_pfad( $src );
		$js = $pfad ? (string) file_get_contents( $pfad ) : '';
		if ( '' === $js ) {
			return;
		}
		$davor  = ! empty( $d->extra['before'] ) ? implode( ";\n", array_filter( $d->extra['before'] ) ) : '';
		$danach = ! empty( $d->extra['after'] ) ? implode( ";\n", array_filter( $d->extra['after'] ) ) : '';
		$daten  = isset( $d->extra['data'] ) ? $d->extra['data'] : '';
		// Jeder Teil für sich abgesichert: Ein Fehler hält die übrigen nicht auf.
		$inhalt .= $daten . "\n;try{\n" . $davor . "\n;" . $js . "\n;" . $danach . "\n}catch(e){console.error(e)}\n";
	}
	$url = tierhilfe_buendel_datei( 'js', $inhalt );
	if ( ! $url ) {
		return;
	}
	foreach ( $namen as $name ) {
		$skripte->done[] = $name;
	}
	wp_enqueue_script(
		'tierhilfe-alles',
		$url,
		array(),
		null,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}
add_action( 'wp_footer', 'tierhilfe_js_buendeln', 15 );

/**
 * Fehlt eine zusammengefasste Datei (zwischengespeicherte Seite), auf die zuletzt geschriebene umleiten.
 */
function tierhilfe_buendel_ersatz() {
	$pfad = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
	if ( ! preg_match( '#/tierhilfe/(?:alles|skripte)-[0-9a-f]{12}\.(css|js)$#', $pfad, $t ) ) {
		return;
	}
	$url = (string) get_option( 'tierhilfe_letztes_' . $t[1], '' );
	if ( $url && false === strpos( $url, $pfad ) ) {
		header( 'Cache-Control: max-age=300' );
		wp_safe_redirect( $url, 302 );
		exit;
	}
}
add_action( 'template_redirect', 'tierhilfe_buendel_ersatz', -1 );

/**
 * Bei vielen Seiten bleiben die zuletzt geschriebenen Dateien liegen: Nach einem Update höchstens 40 je Art.
 */
function tierhilfe_buendel_aufraeumen() {
	if ( get_option( 'tierhilfe_buendel_version' ) === tierhilfe_version() ) {
		return;
	}
	update_option( 'tierhilfe_buendel_version', tierhilfe_version(), false );
	$uploads = wp_upload_dir( null, false );
	if ( ! empty( $uploads['error'] ) ) {
		return;
	}
	foreach ( array( 'alles-*.css', 'skripte-*.js' ) as $muster ) {
		$alle = (array) glob( trailingslashit( $uploads['basedir'] ) . 'tierhilfe/' . $muster );
		usort(
			$alle,
			function ( $x, $y ) {
				return (int) filemtime( $y ) - (int) filemtime( $x );
			}
		);
		foreach ( array_slice( $alle, 40 ) as $alt ) {
			wp_delete_file( $alt );
		}
	}
}
add_action( 'admin_init', 'tierhilfe_buendel_aufraeumen' );
