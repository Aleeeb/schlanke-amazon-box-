<?php
/**
 * 1AB Speed – Modul „Inline-CSS auslagern“
 *
 * Großes CSS, das Theme und Customizer bei jeder Seite in den Kopf schreiben
 * (z. B. generate-style-inline, neve-style-inline, global-styles, „Zusätzliches CSS“),
 * wird in eine Datei unter uploads/1ab-speed-css/ geschrieben und per <link> geladen.
 *
 * - Der Dateiname enthält eine Prüfsumme des Inhalts: Ändert sich das CSS, entsteht eine neue Datei
 *   (der Browser-Cache erneuert sich dadurch von selbst).
 * - Der <link> steht genau an der Stelle, an der vorher der <style>-Block stand. Er blockiert das Zeichnen
 *   genauso wie vorher der <style>-Block; darum gibt es kein Aufflackern und kein kritisches CSS ist nötig.
 * - Rückfall: Kann die Datei nicht geschrieben werden, enthält das CSS relative Adressen oder wechselt es
 *   von Seite zu Seite zu stark, bleibt es einfach inline wie bisher.
 * - Standardmäßig aus (Einstellung „css_file“).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const ABSPEED_CSS_MIN       = 2048;  // kleinere Blöcke bleiben inline (eine eigene Anfrage lohnt nicht)
const ABSPEED_CSS_VARIANTS  = 12;    // mehr verschiedene Fassungen je Block (innerhalb von 30 Tagen) => Block bleibt inline
const ABSPEED_CSS_KEEP_DAYS = 30;    // Dateien, die so lange nicht mehr benutzt wurden, werden gelöscht

/* Handles, die nie ausgelagert werden (wechseln pro Seite oder sind winzig) */
function abspeed_css_skip_list() {
	$skip = array( 'core-block-supports', 'core-block-supports-duotone', 'wp-block-library-theme', 'admin-bar', 'dashicons' );
	$own  = preg_split( '/[\s,]+/', trim( (string) abspeed_opt( 'css_skip' ) ) );
	return array_values( array_filter( array_merge( $skip, (array) $own ) ) );
}

function abspeed_css_on() {
	if ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) { return false; }
	if ( ! abspeed_opt( 'css_file' ) ) { return false; }
	if ( is_admin() || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) { return false; }
	if ( function_exists( 'amp_is_request' ) && amp_is_request() ) { return false; } // AMP verlangt inline-CSS
	if ( get_option( 'abspeed_css_broken' ) ) { return false; } // Selbsttest im Backend ist fehlgeschlagen
	if ( get_transient( 'abspeed_css_fail' ) ) { return false; } // Schreiben ist kürzlich gescheitert: 1 Std. Pause
	return true;
}

function abspeed_css_dir() {
	$u = wp_upload_dir( null, false );
	if ( ! empty( $u['error'] ) || empty( $u['basedir'] ) || empty( $u['baseurl'] ) ) { return false; }
	$url = function_exists( 'set_url_scheme' ) ? set_url_scheme( $u['baseurl'] ) : $u['baseurl'];
	return array( 'dir' => $u['basedir'] . '/1ab-speed-css', 'url' => $url . '/1ab-speed-css' );
}

/** Darf diese Adresse aus einer Datei in uploads genauso aufgelöst werden wie vorher inline? */
function abspeed_css_url_ok( $u, $file_url ) {
	$u = trim( $u );
	if ( $u === '' || $u[0] === '#' ) { return true; }
	if ( preg_match( '#^(data:|https?://|//)#i', $u ) ) { return true; }
	if ( $u[0] === '/' ) { // /wp-content/... : nur gleich, wenn Datei und Seite denselben Host haben
		$fh = strtolower( (string) parse_url( $file_url, PHP_URL_HOST ) );
		$hh = strtolower( (string) parse_url( home_url( '/' ), PHP_URL_HOST ) );
		return $fh !== '' && $fh === $hh;
	}
	return false; // relativ (bilder/x.png, ../x.png): würde aus der Datei woanders hinzeigen
}

/** Kann dieser CSS-Block gefahrlos in eine Datei? */
function abspeed_css_movable( $css, $file_url ) {
	if ( ! is_string( $css ) || strlen( $css ) < ABSPEED_CSS_MIN ) { return false; }
	if ( stripos( $css, '</style' ) !== false || stripos( $css, '<script' ) !== false ) { return false; }
	if ( preg_match_all( '/url\(\s*([\'"]?)(.*?)\1\s*\)/is', $css, $m ) ) {
		foreach ( $m[2] as $x ) { if ( ! abspeed_css_url_ok( $x, $file_url ) ) { return false; } }
	}
	if ( preg_match_all( '/@import\s+([\'"])([^\'"]+)\1/i', $css, $m ) ) {
		foreach ( $m[2] as $x ) { if ( ! abspeed_css_url_ok( $x, $file_url ) ) { return false; } }
	}
	return true;
}

/**
 * CSS als Datei ablegen. Gibt die Adresse zurück oder false (dann bleibt das CSS inline).
 * $key: kurzer Name (Buchstaben, Ziffern, -), z. B. „generate-style“.
 */
function abspeed_css_store( $key, $css ) {
	$d = abspeed_css_dir();
	if ( ! $d ) { return false; }
	$key  = preg_replace( '/[^a-z0-9-]/', '', strtolower( str_replace( '_', '-', $key ) ) );
	$key  = $key === '' ? 'css' : substr( $key, 0, 60 );
	$name = $key . '-' . substr( md5( $css ), 0, 12 ) . '.css';
	$file = $d['dir'] . '/' . $name;
	$url  = $d['url'] . '/' . $name;
	if ( ! abspeed_css_movable( $css, $url ) ) { return false; }
	if ( is_file( $file ) && filesize( $file ) === strlen( $css ) ) {
		// „zuletzt benutzt“ höchstens einmal am Tag vermerken (fürs Aufräumen)
		if ( filemtime( $file ) < time() - DAY_IN_SECONDS ) { @touch( $file ); }
		return $url;
	}
	// Zu viele Fassungen desselben Blocks? Dann wechselt er pro Seite – lieber inline lassen.
	$recent = 0;
	foreach ( (array) glob( $d['dir'] . '/' . $key . '-*.css' ) as $f ) {
		if ( preg_match( '/^' . preg_quote( $key, '/' ) . '-[a-f0-9]{12}\.css$/', basename( $f ) ) && @filemtime( $f ) > time() - ABSPEED_CSS_KEEP_DAYS * DAY_IN_SECONDS ) { $recent++; }
	}
	if ( $recent >= ABSPEED_CSS_VARIANTS ) { abspeed_css_note( $key, 'zu viele Fassungen – bleibt inline' ); return false; }
	if ( ! wp_mkdir_p( $d['dir'] ) ) { abspeed_css_failed( 'Ordner nicht anlegbar' ); return false; }
	if ( ! is_file( $d['dir'] . '/index.html' ) ) { @file_put_contents( $d['dir'] . '/index.html', '' ); }
	$tmp = $file . '.' . getmypid() . '-' . mt_rand( 1000, 9999 ) . '.tmp';
	$n   = @file_put_contents( $tmp, $css, LOCK_EX );
	if ( $n !== strlen( $css ) || md5_file( $tmp ) !== md5( $css ) ) { @unlink( $tmp ); abspeed_css_failed( 'Datei nicht schreibbar' ); return false; }
	@chmod( $tmp, 0644 );
	if ( ! @rename( $tmp, $file ) ) { @unlink( $tmp ); abspeed_css_failed( 'Datei nicht umbenennbar' ); return false; }
	abspeed_css_note( $key, size_format( strlen( $css ) ) . ' → ' . $name );
	abspeed_css_cleanup( $d['dir'] );
	return $url;
}

function abspeed_css_failed( $why ) {
	set_transient( 'abspeed_css_fail', $why, HOUR_IN_SECONDS );
	update_option( 'abspeed_css_log', array_merge( (array) get_option( 'abspeed_css_log', array() ), array( '_fehler' => date( 'Y-m-d H:i' ) . ' ' . $why ) ), false );
}
function abspeed_css_note( $key, $txt ) {
	$l = (array) get_option( 'abspeed_css_log', array() );
	$l[ $key ] = date( 'Y-m-d H:i' ) . ' ' . $txt;
	update_option( 'abspeed_css_log', $l, false );
}

/** Dateien löschen, die 30 Tage nicht benutzt wurden (zwischengespeicherte alte Seiten brauchen sie bis dahin noch). */
function abspeed_css_cleanup( $dir ) {
	foreach ( (array) glob( $dir . '/*.css' ) as $f ) {
		if ( @filemtime( $f ) < time() - ABSPEED_CSS_KEEP_DAYS * DAY_IN_SECONDS ) { @unlink( $f ); }
	}
	foreach ( (array) glob( $dir . '/*.tmp' ) as $f ) {
		if ( @filemtime( $f ) < time() - HOUR_IN_SECONDS ) { @unlink( $f ); }
	}
}

/** Handles, die auf dieser Seite wirklich ausgegeben werden (Warteschlange + Abhängigkeiten, noch nicht gedruckt). */
function abspeed_css_needed( $ws ) {
	$need  = array();
	$stack = (array) $ws->queue;
	while ( $stack ) {
		$h = array_pop( $stack );
		if ( isset( $need[ $h ] ) || ! isset( $ws->registered[ $h ] ) ) { continue; }
		$need[ $h ] = 1;
		foreach ( (array) $ws->registered[ $h ]->deps as $dd ) { $stack[] = $dd; }
	}
	foreach ( (array) $ws->done as $h ) { unset( $need[ $h ] ); }
	return $need;
}

/* Theme-/Plugin-Inline-CSS (wp_add_inline_style) kurz vor der Ausgabe der Styles im Kopf umstellen */
$GLOBALS['abspeed_css_links'] = array();
add_action( 'wp_print_styles', 'abspeed_css_move', 9999 );
function abspeed_css_move() {
	if ( ! abspeed_css_on() || ! function_exists( 'wp_styles' ) ) { return; }
	$ws   = wp_styles();
	$skip = abspeed_css_skip_list();
	foreach ( array_keys( abspeed_css_needed( $ws ) ) as $h ) {
		if ( in_array( $h, $skip, true ) ) { continue; }
		$dep   = $ws->registered[ $h ];
		$after = isset( $dep->extra['after'] ) ? $dep->extra['after'] : array();
		if ( empty( $after ) || ! is_array( $after ) ) { continue; }
		if ( ! empty( $dep->extra['conditional'] ) || ! empty( $dep->extra['path'] ) ) { continue; } // IE-Kommentare / von WP selbst eingebettete Dateien
		$css = implode( "\n", $after );
		$url = abspeed_css_store( $h, $css );
		if ( ! $url ) { continue; }
		$ws->registered[ $h ]->extra['after'] = array();
		if ( $dep->src ) {
			$GLOBALS['abspeed_css_links'][ $h ] = $url; // Link direkt hinter das Stylesheet hängen (Reihenfolge bleibt gleich)
		} else {
			$ws->registered[ $h ]->src = $url; // Handle ohne eigene Datei (z. B. global-styles): wird selbst zum Link
			$ws->registered[ $h ]->ver = null;
		}
	}
}
add_filter( 'style_loader_tag', 'abspeed_css_tag', 10, 2 );
function abspeed_css_tag( $tag, $handle ) {
	if ( empty( $GLOBALS['abspeed_css_links'][ $handle ] ) ) { return $tag; }
	return $tag . "<link rel='stylesheet' id='" . esc_attr( $handle ) . "-inline-css' href='" . esc_url( $GLOBALS['abspeed_css_links'][ $handle ] ) . "' media='all' />\n";
}

/* Customizer „Zusätzliches CSS“ (WordPress gibt es als <style id="wp-custom-css"> bei wp_head 101 aus) */
add_action( 'wp_head', 'abspeed_css_custom', 100 );
function abspeed_css_custom() {
	if ( ! abspeed_css_on() || ! function_exists( 'wp_get_custom_css' ) ) { return; }
	$prio = has_action( 'wp_head', 'wp_custom_css_cb' );
	if ( false === $prio || $prio < 100 ) { return; } // Theme hat es verschoben: lieber nicht anfassen
	$css = strip_tags( wp_get_custom_css() );
	$url = abspeed_css_store( 'zusaetzliches-css', $css );
	if ( ! $url ) { return; }
	remove_action( 'wp_head', 'wp_custom_css_cb', $prio );
	add_action( 'wp_head', function () use ( $url ) {
		echo "<link rel='stylesheet' id='wp-custom-css' href='" . esc_url( $url ) . "' media='all' />\n";
	}, $prio );
}

/* Selbsttest im Backend: Lässt sich die neueste Datei wirklich abrufen und kommt sie als CSS an? Sonst Rückfall auf inline. */
function abspeed_css_selftest( $force = false ) {
	$d = abspeed_css_dir();
	if ( ! $d ) { return 'Uploads-Ordner nicht gefunden.'; }
	$last = $force ? false : get_transient( 'abspeed_css_test' );
	if ( $last !== false ) { return $last; }
	$files = (array) glob( $d['dir'] . '/*.css' );
	if ( ! $files ) {
		// Probedatei schreiben, damit auch vor dem ersten Seitenaufruf geprüft werden kann
		wp_mkdir_p( $d['dir'] );
		@file_put_contents( $d['dir'] . '/probe.css', '/* 1AB Speed Probe */ body{}' );
		$files = array( $d['dir'] . '/probe.css' );
	}
	usort( $files, function ( $a, $b ) { return filemtime( $b ) - filemtime( $a ); } );
	$name = basename( $files[0] );
	$res  = wp_remote_get( $d['url'] . '/' . $name . '?t=' . time(), array( 'timeout' => 10 ) );
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	$ct   = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_header( $res, 'content-type' );
	$body = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
	if ( is_wp_error( $res ) ) {
		$msg = 'ok'; // Server kann sich selbst nicht erreichen (häufig, z. B. hinter Cloudflare): kein Beweis für einen Fehler
	} elseif ( $code !== 200 || ( $ct !== '' && stripos( $ct, 'css' ) === false ) || trim( $body ) === '' ) { // Inhalt nicht 1:1 vergleichen: Cloudflare darf verkleinern
		$msg = 'Datei ' . $name . ' nicht abrufbar (Antwort ' . $code . ', Typ ' . ( $ct ? $ct : '–' ) . '). CSS bleibt inline.';
		update_option( 'abspeed_css_broken', $msg, false );
	} else {
		$msg = 'ok';
		delete_option( 'abspeed_css_broken' );
	}
	set_transient( 'abspeed_css_test', $msg, DAY_IN_SECONDS );
	return $msg;
}

/** Alles neu erzeugen: Dateien löschen, Fehlerzustände zurücksetzen. */
function abspeed_css_reset() {
	$d = abspeed_css_dir();
	if ( $d ) { foreach ( (array) glob( $d['dir'] . '/*.{css,tmp}', GLOB_BRACE ) as $f ) { @unlink( $f ); } }
	delete_option( 'abspeed_css_broken' );
	delete_option( 'abspeed_css_log' );
	delete_transient( 'abspeed_css_fail' );
	delete_transient( 'abspeed_css_test' );
}

/* Kasten auf der Einstellungsseite */
function abspeed_css_admin_box() {
	if ( ! empty( $_POST['abspeed_css_reset'] ) && check_admin_referer( 'abspeed_css_reset' ) ) {
		abspeed_css_reset();
		echo '<div class="notice notice-success"><p>CSS-Dateien gelöscht. Sie entstehen beim nächsten Seitenaufruf neu. Bitte Seiten-Cache/Cloudflare leeren.</p></div>';
	}
	echo '<h2>Inline-CSS auslagern</h2>';
	if ( ! abspeed_opt( 'css_file' ) ) { echo '<p class="description">Aus. Zum Einschalten oben „CSS aus dem Seitenkopf in eine Datei auslagern“ anhaken.</p>'; return; }
	$t = abspeed_css_selftest( ! empty( $_POST['abspeed_css_reset'] ) );
	$broken = get_option( 'abspeed_css_broken' );
	echo '<p>Selbsttest: ' . ( $broken ? '<strong style="color:#b32d2e">' . esc_html( $broken ) . '</strong>' : '🟢 ' . esc_html( $t ) ) . '</p>';
	$fail = get_transient( 'abspeed_css_fail' );
	if ( $fail ) { echo '<p style="color:#b32d2e">Schreiben gescheitert (' . esc_html( $fail ) . '). CSS bleibt bis zu 1 Stunde inline, dann neuer Versuch.</p>'; }
	$log = (array) get_option( 'abspeed_css_log', array() );
	if ( $log ) {
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Block</th><th>Letzte Änderung</th></tr></thead><tbody>';
		foreach ( $log as $k => $v ) { echo '<tr><td>' . esc_html( $k ) . '</td><td>' . esc_html( $v ) . '</td></tr>'; }
		echo '</tbody></table>';
	} else {
		echo '<p class="description">Noch nichts ausgelagert. Die Dateien entstehen beim ersten Aufruf einer Seite.</p>';
	}
	echo '<form method="post" style="margin-top:8px">';
	wp_nonce_field( 'abspeed_css_reset' );
	echo '<button class="button" name="abspeed_css_reset" value="1">CSS-Dateien neu erzeugen</button> <span class="description">Danach Seiten-Cache/Cloudflare leeren.</span></form>';
}
