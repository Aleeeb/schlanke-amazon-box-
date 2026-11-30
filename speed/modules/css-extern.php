<?php
/* 1AB Speed – Modul „Inline-CSS auslagern“
   Große <style>-Blöcke im Seitenkopf (Customizer „Zusätzliches CSS“, Theme-Styles wie generate-style-inline-css / neve-style-inline-css)
   werden in eine Datei in uploads/1ab-speed-css/ geschrieben und per <link> geladen. Der Browser speichert die Datei, sodass sie nicht
   mit jeder Seite neu übertragen wird.
   - Standardmäßig aus (Einstellung „css_extern“).
   - Dateiname enthält eine Prüfsumme des Inhalts: Ändert sich das CSS, entsteht automatisch eine neue Datei (Cache erneuert sich selbst).
   - Jeder Block wird an genau seiner Stelle ersetzt: Reihenfolge (und damit das Aussehen) bleibt gleich.
   - Rückfall: Geht irgendetwas schief (Ordner nicht beschreibbar, relativer Pfad im CSS, Puffer durcheinander), bleibt das CSS inline.
   - Kleine Blöcke (< 1 KB) und alle nicht ausgewählten Blöcke bleiben inline (z. B. kritisches CSS für den ersten Bildschirm). */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ABSPEED_CSS_DIR', '1ab-speed-css' );
define( 'ABSPEED_CSS_MIN', 1024 );      // kleinere Blöcke lohnen keine eigene Datei
define( 'ABSPEED_CSS_AUTO_MIN', 4096 ); // „andere große Blöcke“: erst ab dieser Größe
define( 'ABSPEED_CSS_MAX_FILES', 300 ); // Schutz, falls ein Block je Seite anders ist

function abspeed_css_default_ids() { return 'wp-custom-css generate-style-inline-css neve-style-inline-css global-styles-inline-css'; }

/** Modul für diesen Aufruf aktiv? */
function abspeed_css_on() {
	if ( ! function_exists( 'abspeed_active' ) || ! abspeed_active() ) { return false; }
	if ( ! abspeed_opt( 'css_extern' ) ) { return false; }
	if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) { return false; } // Customizer braucht <style id="wp-custom-css"> für die Live-Vorschau
	if ( get_option( 'abspeed_css_blocked' ) ) { return false; } // Test-Datei war nicht erreichbar
	return true;
}

/* Kopf einfangen: von ganz früh bis ganz spät in wp_head */
add_action( 'wp_head', 'abspeed_css_head_start', -99999 );
add_action( 'wp_head', 'abspeed_css_head_end', PHP_INT_MAX );
function abspeed_css_head_start() {
	if ( ! abspeed_css_on() ) { return; }
	if ( ob_start() ) { $GLOBALS['abspeed_css_ob'] = ob_get_level(); }
}
function abspeed_css_head_end() {
	if ( empty( $GLOBALS['abspeed_css_ob'] ) ) { return; }
	$lvl = $GLOBALS['abspeed_css_ob'];
	$GLOBALS['abspeed_css_ob'] = 0;
	/* Hat ein anderes Plugin dazwischen einen Puffer geöffnet/geschlossen: nichts anfassen. PHP gibt unseren Puffer am Ende unverändert aus. */
	if ( ob_get_level() !== $lvl ) { return; }
	$html = ob_get_clean();
	if ( ! is_string( $html ) ) { return; }
	try { $out = abspeed_css_process( $html ); } catch ( \Throwable $e ) { $out = $html; }
	echo is_string( $out ) && $out !== '' ? $out : $html; // phpcs:ignore
}

/** IDs, die ausgelagert werden sollen */
function abspeed_css_ids() {
	$s = (string) abspeed_opt( 'css_ids' );
	$ids = preg_split( '/[\s,]+/', trim( $s ) );
	return array_values( array_filter( $ids, 'strlen' ) );
}

/** Kopf-HTML bearbeiten: passende <style>-Blöcke durch <link> ersetzen */
function abspeed_css_process( $html ) {
	if ( stripos( $html, '<style' ) === false ) { return $html; }
	$ids  = abspeed_css_ids();
	$auto = (bool) abspeed_opt( 'css_auto' );
	$GLOBALS['abspeed_css_stat'] = array( 'out' => 0, 'kept' => 0 );
	$r = preg_replace_callback( '#<style\b([^>]*)>(.*?)</style>#is', function ( $m ) use ( $ids, $auto ) {
		$attr = $m[1];
		$css  = $m[2];
		$id   = preg_match( '/\sid=(["\'])([^"\']*)\1/i', $attr, $im ) ? $im[2] : '';
		if ( preg_match( '/\stype=(["\'])([^"\']*)\1/i', $attr, $tm ) && strtolower( trim( $tm[2] ) ) !== 'text/css' ) { return $m[0]; }
		if ( preg_match( '/\s(nonce|data-[a-z0-9-]+|amp-[a-z-]+|amp-custom)\b/i', $attr ) ) { return $m[0]; } // Sonderfälle (CSP, AMP, Skript-Bezug) inline lassen
		$want = $id !== '' && in_array( $id, $ids, true );
		if ( ! $want && $auto && strlen( $css ) >= ABSPEED_CSS_AUTO_MIN && stripos( $id, 'critical' ) === false ) { $want = true; }
		if ( ! $want ) { return $m[0]; }
		$css = trim( $css );
		if ( strlen( $css ) < ABSPEED_CSS_MIN ) { return $m[0]; }
		$fixed = abspeed_css_fix_urls( $css );
		if ( false === $fixed ) { $GLOBALS['abspeed_css_stat']['kept']++; return $m[0]; }
		$url = abspeed_css_file( $id !== '' ? $id : 'inline', $fixed );
		if ( false === $url ) { $GLOBALS['abspeed_css_stat']['kept']++; return $m[0]; }
		$media = preg_match( '/\smedia=(["\'])([^"\']*)\1/i', $attr, $mm ) ? $mm[2] : 'all';
		$GLOBALS['abspeed_css_stat']['out']++;
		return '<link rel="stylesheet"' . ( $id !== '' ? ' id="' . esc_attr( $id ) . '"' : '' ) . ' href="' . esc_url( $url ) . '" media="' . esc_attr( $media !== '' ? $media : 'all' ) . '" />';
	}, $html );
	return is_string( $r ) ? $r : $html;
}

/** Adressen im CSS für den neuen Ort anpassen. Seitenrelative Adressen (url(bild.png), url(#id)) gingen kaputt → false = inline lassen. */
function abspeed_css_fix_urls( $css ) {
	$home = wp_parse_url( home_url( '/' ) );
	$base = ( isset( $home['scheme'] ) ? $home['scheme'] : 'https' ) . '://' . ( isset( $home['host'] ) ? $home['host'] : '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
	$bad  = false;
	$fix  = function ( $u ) use ( $base, &$bad ) {
		$t = trim( $u );
		if ( $t === '' ) { return $u; }
		if ( preg_match( '#^(data:|https?:|//)#i', $t ) ) { return $u; }
		if ( $t[0] === '/' ) { return $base . $t; }   // /wp-content/… → https://domain/wp-content/…
		$bad = true; return $u;                       // relativ oder #id
	};
	$out = preg_replace_callback( '#url\(\s*(["\']?)([^"\')]*)\1\s*\)#i', function ( $m ) use ( $fix ) {
		return 'url(' . $m[1] . $fix( $m[2] ) . $m[1] . ')';
	}, $css );
	if ( ! is_string( $out ) ) { return false; }
	$out = preg_replace_callback( '#@import\s+(["\'])([^"\']*)\1#i', function ( $m ) use ( $fix ) {
		return '@import ' . $m[1] . $fix( $m[2] ) . $m[1];
	}, $out );
	if ( ! is_string( $out ) || $bad ) { return false; }
	return $out;
}

/** Ordner (Pfad und Adresse) */
function abspeed_css_dir() {
	$up = wp_upload_dir( null, false );
	if ( ! empty( $up['error'] ) || empty( $up['basedir'] ) || empty( $up['baseurl'] ) ) { return false; }
	$url = function_exists( 'set_url_scheme' ) ? set_url_scheme( $up['baseurl'] ) : $up['baseurl'];
	return array( 'path' => rtrim( $up['basedir'], '/\\' ) . '/' . ABSPEED_CSS_DIR, 'url' => rtrim( $url, '/' ) . '/' . ABSPEED_CSS_DIR );
}

/** Datei für dieses CSS sicherstellen. Gibt Adresse oder false (dann bleibt das CSS inline). */
function abspeed_css_file( $id, $css ) {
	static $memo = array();
	$slug = strtolower( preg_replace( '/[^a-z0-9-]+/i', '-', $id ) );
	$slug = trim( substr( $slug, 0, 40 ), '-' );
	if ( $slug === '' ) { $slug = 'inline'; }
	$name = $slug . '-' . substr( md5( $css ), 0, 12 ) . '.css';
	if ( isset( $memo[ $name ] ) ) { return $memo[ $name ]; }
	$d = abspeed_css_dir();
	if ( ! $d ) { return $memo[ $name ] = false; }
	$file = $d['path'] . '/' . $name;
	$len  = strlen( $css );
	if ( is_file( $file ) && filesize( $file ) === $len ) {
		/* Benutzte Dateien höchstens einmal pro Woche „anfassen“, damit das Aufräumen sie nicht löscht */
		$mt = @filemtime( $file );
		if ( $mt && $mt < time() - 7 * DAY_IN_SECONDS ) { @touch( $file ); }
		return $memo[ $name ] = $d['url'] . '/' . $name;
	}
	if ( get_transient( 'abspeed_css_fail' ) ) { return $memo[ $name ] = false; } // letzter Schreibversuch gescheitert: eine Stunde Ruhe
	$ok = abspeed_css_write( $d['path'], $name, $css );
	if ( true !== $ok ) {
		set_transient( 'abspeed_css_fail', 1, HOUR_IN_SECONDS );
		update_option( 'abspeed_css_err', array( 'ts' => time(), 'msg' => (string) $ok ), false );
		return $memo[ $name ] = false;
	}
	return $memo[ $name ] = $d['url'] . '/' . $name;
}

/** Schreiben: erst in eine Zwischendatei, dann umbenennen (nie halbe Dateien). Gibt true oder Fehlertext. */
function abspeed_css_write( $dir, $name, $css ) {
	if ( ! is_dir( $dir ) ) {
		if ( function_exists( 'wp_mkdir_p' ) ) { wp_mkdir_p( $dir ); } else { @mkdir( $dir, 0755, true ); }
		if ( ! is_dir( $dir ) ) { return 'Ordner ' . ABSPEED_CSS_DIR . ' in uploads lässt sich nicht anlegen'; }
		@file_put_contents( $dir . '/index.php', "<?php\n// Stille.\n" );
	}
	if ( ! is_writable( $dir ) ) { return 'Ordner ' . ABSPEED_CSS_DIR . ' ist nicht beschreibbar'; }
	$n = glob( $dir . '/*.css' );
	if ( is_array( $n ) && count( $n ) >= ABSPEED_CSS_MAX_FILES ) { return 'Zu viele CSS-Dateien (' . count( $n ) . '). Vermutlich ist ein ausgewählter Block auf jeder Seite anders. Bitte die Block-Liste prüfen.'; }
	$tmp = $dir . '/.' . $name . '.' . getmypid() . mt_rand( 1000, 9999 ) . '.tmp';
	$len = strlen( $css );
	if ( @file_put_contents( $tmp, $css, LOCK_EX ) !== $len ) { @unlink( $tmp ); return 'Datei ließ sich nicht schreiben (Speicherplatz?)'; }
	@chmod( $tmp, 0644 );
	if ( ! @rename( $tmp, $dir . '/' . $name ) ) { @unlink( $tmp ); if ( ! is_file( $dir . '/' . $name ) ) { return 'Datei ließ sich nicht umbenennen'; } }
	clearstatcache( true, $dir . '/' . $name );
	return ( is_file( $dir . '/' . $name ) && filesize( $dir . '/' . $name ) === $len ) ? true : 'Datei nach dem Schreiben unvollständig';
}

/* Aufräumen: einmal täglich Dateien entfernen, die seit 30 Tagen nicht mehr benutzt wurden (benutzte werden wöchentlich aufgefrischt).
   30 Tage, damit Seiten-Caches (Cloudflare, Hoster) mit alten Verweisen nie ins Leere zeigen. */
add_action( 'abspeed_css_cleanup', 'abspeed_css_cleanup' );
add_action( 'admin_init', function () {
	if ( abspeed_opt( 'css_extern' ) && function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( 'abspeed_css_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'abspeed_css_cleanup' );
	}
} );
function abspeed_css_cleanup( $now = null ) {
	$d = abspeed_css_dir();
	if ( ! $d || ! is_dir( $d['path'] ) ) { return 0; }
	$now = $now ? (int) $now : time();
	$del = 0;
	foreach ( (array) glob( $d['path'] . '/*.css' ) as $f ) {
		$mt = @filemtime( $f );
		if ( $mt && $mt < $now - 30 * DAY_IN_SECONDS && @unlink( $f ) ) { $del++; }
	}
	foreach ( (array) glob( $d['path'] . '/.*.tmp' ) as $f ) {
		$mt = @filemtime( $f );
		if ( $mt && $mt < $now - DAY_IN_SECONDS ) { @unlink( $f ); }
	}
	return $del;
}

/** Selbsttest beim Einschalten: Test-Datei schreiben und über die echte Adresse abrufen.
    Nur eine klare Ablehnung (z. B. 403/404) sperrt das Modul; Verbindungsprobleme des Servers mit sich selbst nicht. */
function abspeed_css_selftest() {
	delete_transient( 'abspeed_css_fail' );
	$d = abspeed_css_dir();
	if ( ! $d ) { update_option( 'abspeed_css_blocked', 'uploads-Ordner unbekannt', false ); return false; }
	$css  = '/* 1AB Speed Test ' . ABSPEED_VER . " */\nhtml{}\n";
	$name = 'test-' . substr( md5( $css ), 0, 12 ) . '.css';
	$ok   = abspeed_css_write( $d['path'], $name, $css );
	if ( true !== $ok ) { update_option( 'abspeed_css_blocked', $ok, false ); return false; }
	$r = wp_remote_get( $d['url'] . '/' . $name . '?t=' . time(), array( 'timeout' => 8, 'redirection' => 2, 'sslverify' => false ) );
	if ( is_wp_error( $r ) ) { delete_option( 'abspeed_css_blocked' ); update_option( 'abspeed_css_err', array( 'ts' => time(), 'msg' => 'Selbsttest: Server erreicht sich selbst nicht (' . $r->get_error_message() . '). Bitte eine Seite im Browser prüfen.' ), false ); return true; }
	$code = (int) wp_remote_retrieve_response_code( $r );
	$body = (string) wp_remote_retrieve_body( $r );
	if ( $code !== 200 || strpos( $body, '1AB Speed Test' ) === false ) {
		update_option( 'abspeed_css_blocked', 'Test-Datei nicht abrufbar (HTTP ' . $code . '). CSS bleibt inline.', false );
		return false;
	}
	delete_option( 'abspeed_css_blocked' );
	delete_option( 'abspeed_css_err' );
	return true;
}

/** Kurzer Stand für die Einstellungsseite */
function abspeed_css_status_html() {
	$d = abspeed_css_dir();
	$n = 0; $sz = 0;
	if ( $d && is_dir( $d['path'] ) ) { foreach ( (array) glob( $d['path'] . '/*.css' ) as $f ) { if ( strpos( basename( $f ), 'test-' ) !== 0 ) { $n++; $sz += (int) @filesize( $f ); } } }
	$o = '<p class="description">Ausgelagerte Dateien: ' . (int) $n . ( $n ? ' (' . esc_html( size_format( $sz ) ) . ')' : '' ) . ' im Ordner <code>uploads/' . ABSPEED_CSS_DIR . '</code>.';
	$b = get_option( 'abspeed_css_blocked' );
	if ( $b ) { $o .= ' <strong style="color:#b32d2e">Gesperrt: ' . esc_html( $b ) . '</strong> (Speichern mit Haken prüft erneut.)'; }
	$e = (array) get_option( 'abspeed_css_err', array() );
	if ( ! empty( $e['msg'] ) ) { $o .= ' <span style="color:#b32d2e">Letzte Meldung: ' . esc_html( $e['msg'] ) . '</span>'; }
	return $o . '</p>';
}
