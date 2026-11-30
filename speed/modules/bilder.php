<?php
/**
 * 1AB Speed – Bilder: Höchstgröße, srcset für alte Bilder, WebP, Bilder-Check (alles standardmäßig aus)
 *
 * - max_px:     Höchstgröße neuer Uploads (WordPress verkleinert größere Originale beim Hochladen; Standard 2560 px).
 * - srcset_old: Bilder in alten Beiträgen, die ohne srcset direkt mit einer Mediathek-Adresse eingefügt sind, bekommen
 *               srcset/sizes. Dann lädt das Handy eine kleine Fassung statt des großen Originals.
 * - webp:       Neue Uploads: WordPress erzeugt die Zwischengrößen als WebP (Original bleibt JPEG). Nur wenn der Server WebP kann.
 *               Gilt auch für die Umwandlung im Browser ab WordPress 7.1 (derselbe Filter).
 * - webp_old:   Vorhandene JPEG/PNG-Dateien werden im Hintergrund (in kleinen Portionen per WP-Cron) zusätzlich als
 *               „datei.jpg.webp“ abgelegt und im HTML ausgeliefert – nur wo die WebP-Datei wirklich existiert und kleiner ist.
 *               Das Original bleibt unverändert. Pausiert bei wenig Speicherplatz und während einer Sicherung.
 *               Beim Löschen eines Bildes aus der Mediathek werden die WebP-Dateien mit gelöscht.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ABSPEED_WEBP_MIN_FREE', 1024 * 1024 * 1024 ); // mindestens 1 GB frei lassen
define( 'ABSPEED_WEBP_MAX_PIXELS', 30000000 );           // größere Bilder (> 30 Megapixel) nicht anfassen (Speicher)

/* ---------- Höchstgröße neuer Uploads ---------- */
add_filter( 'big_image_size_threshold', function ( $t ) {
	$px = (int) abspeed_opt( 'max_px' );
	return $px > 0 ? $px : $t;
}, 20 );

/* ---------- Kann der Server WebP schreiben? (1 Tag gemerkt) ---------- */
function abspeed_webp_supported() {
	$c = get_transient( 'abspeed_webp_ok' );
	if ( $c === 'yes' || $c === 'no' ) { return $c === 'yes'; }
	if ( ! function_exists( 'wp_image_editor_supports' ) ) { require_once ABSPATH . WPINC . '/media.php'; }
	$ok = function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	set_transient( 'abspeed_webp_ok', $ok ? 'yes' : 'no', DAY_IN_SECONDS );
	return $ok;
}

/* ---------- Neue Uploads: Zwischengrößen als WebP ---------- */
add_filter( 'image_editor_output_format', 'abspeed_webp_output_format', 20 );
function abspeed_webp_output_format( $formats ) {
	if ( ! abspeed_opt( 'webp' ) || ! is_array( $formats ) || ! abspeed_webp_supported() ) { return $formats; }
	if ( empty( $formats['image/jpeg'] ) ) { $formats['image/jpeg'] = 'image/webp'; } // nur JPEG (Fotos); PNG-Grafiken mit Schrift bleiben PNG
	return $formats;
}

/* ---------- srcset für alte Bilder ---------- */
/** Mediathek-ID zu einer Upload-Adresse (auch für Zwischengrößen „-300x200“ und „-scaled“). Ergebnisse werden gemerkt. */
function abspeed_attachment_id( $url ) {
	static $map = null, $dirty = false, $hooked = false;
	if ( null === $map ) { $map = get_option( 'abspeed_aid_map', array() ); if ( ! is_array( $map ) ) { $map = array(); } }
	$u = preg_replace( '/[?#].*$/', '', html_entity_decode( (string) $url ) );
	$u = preg_replace( '#^https?:#i', '', $u );
	$k = md5( $u );
	if ( isset( $map[ $k ] ) ) { return (int) $map[ $k ]; }
	$up = wp_upload_dir( null, false );
	$base = preg_replace( '#^https?:#i', '', (string) $up['baseurl'] );
	$id = 0;
	if ( $base !== '' && strpos( $u, $base . '/' ) === 0 && preg_match( '/\.(jpe?g|png|gif|webp)$/i', $u ) ) {
		$full = ( is_ssl() ? 'https:' : 'http:' ) . $u;
		$id = (int) attachment_url_to_postid( $full );
		if ( ! $id ) {
			$orig = preg_replace( '/-\d+x\d+(\.[a-z]+)$/i', '$1', $full );
			if ( $orig !== $full ) { $id = (int) attachment_url_to_postid( $orig ); }
			if ( ! $id ) { $id = (int) attachment_url_to_postid( preg_replace( '/(\.[a-z]+)$/i', '-scaled$1', $orig ) ); }
		}
	}
	if ( count( $map ) > 5000 ) { $map = array(); }
	$map[ $k ] = $id;
	$dirty = true;
	if ( ! $hooked ) {
		$hooked = true;
		add_action( 'shutdown', function () use ( &$map, &$dirty ) { if ( $dirty ) { update_option( 'abspeed_aid_map', $map, false ); } } );
	}
	return $id;
}
/** Ein <img>-Tag ohne srcset um srcset/sizes ergänzen (WordPress rechnet sie aus den Mediathek-Daten aus). */
function abspeed_srcset_old( $tag ) {
	if ( ! abspeed_opt( 'srcset_old' ) || stripos( $tag, ' srcset=' ) !== false || ! function_exists( 'wp_image_add_srcset_and_sizes' ) ) { return $tag; }
	if ( preg_match( '/\sclass=["\'][^"\']*\bwp-image-\d+/i', $tag ) ) { return $tag; } // macht WordPress selbst
	if ( ! preg_match( '/\ssrc=(["\'])(.*?)\1/is', $tag, $m ) ) { return $tag; }
	$id = abspeed_attachment_id( $m[2] );
	if ( ! $id ) { return $tag; }
	$meta = wp_get_attachment_metadata( $id );
	if ( ! is_array( $meta ) || empty( $meta['sizes'] ) ) { return $tag; }
	$new = wp_image_add_srcset_and_sizes( $tag, $meta, $id );
	return ( is_string( $new ) && $new !== '' ) ? $new : $tag;
}

/* ---------- Vorhandene Bilder als WebP: Umwandlung im Hintergrund ---------- */
add_filter( 'cron_schedules', function ( $s ) {
	$s['abspeed_5min'] = array( 'interval' => 300, 'display' => '1AB Speed alle 5 Minuten' );
	return $s;
} );
add_action( 'abspeed_webp_cron', 'abspeed_webp_batch' );
add_action( 'admin_init', function () {
	$o = get_option( 'abspeed_options', array() );
	$on = is_array( $o ) && ! empty( $o['webp_old'] );
	$next = wp_next_scheduled( 'abspeed_webp_cron' );
	if ( $on && ! $next ) { wp_schedule_event( time() + 120, 'abspeed_5min', 'abspeed_webp_cron' ); }
	if ( ! $on && $next ) { wp_clear_scheduled_hook( 'abspeed_webp_cron' ); }
} );

/** Alle Dateien (Original, „-scaled“, Zwischengrößen) einer Mediathek-Datei als absolute Pfade */
function abspeed_attachment_files( $id ) {
	$file = get_attached_file( $id );
	if ( ! $file ) { return array(); }
	$dir   = dirname( $file );
	$files = array( $file );
	$meta  = wp_get_attachment_metadata( $id );
	if ( is_array( $meta ) ) {
		if ( ! empty( $meta['original_image'] ) ) { $files[] = $dir . '/' . $meta['original_image']; }
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $s ) { if ( ! empty( $s['file'] ) ) { $files[] = $dir . '/' . $s['file']; } }
		}
	}
	return array_values( array_unique( $files ) );
}

/** Eine Datei umwandeln. Gibt eingesparte Bytes zurück (0 = übersprungen, -1 = Fehler). */
function abspeed_webp_convert_file( $src ) {
	if ( ! preg_match( '/\.(jpe?g|png)$/i', $src ) || ! is_file( $src ) || is_file( $src . '.webp' ) ) { return 0; }
	$size = @getimagesize( $src );
	if ( ! $size || $size[0] * $size[1] > ABSPEED_WEBP_MAX_PIXELS ) { return 0; }
	$ed = wp_get_image_editor( $src );
	if ( is_wp_error( $ed ) ) { return -1; }
	if ( method_exists( $ed, 'maybe_exif_rotate' ) ) { $ed->maybe_exif_rotate(); } // Handyfotos: WebP kennt keine EXIF-Drehung
	$tmp = $src . '.abspeed-tmp.webp';
	$res = $ed->save( $tmp, 'image/webp' );
	if ( is_wp_error( $res ) || empty( $res['path'] ) || ! is_file( $res['path'] ) ) { @unlink( $tmp ); return -1; }
	$new = (int) filesize( $res['path'] );
	$old = (int) filesize( $src );
	if ( $new <= 0 || $new >= $old ) { @unlink( $res['path'] ); return 0; } // größer als das Original: nicht verwenden
	if ( ! @rename( $res['path'], $src . '.webp' ) ) { @unlink( $res['path'] ); return -1; }
	return $old - $new;
}

/** Eine Portion umwandeln (höchstens ~20 Sekunden). Fortschritt in Option abspeed_webp_state. */
function abspeed_webp_batch( $budget = 20 ) {
	global $wpdb;
	$o = get_option( 'abspeed_options', array() );
	if ( ! is_array( $o ) || empty( $o['webp_old'] ) || ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) ) { return 'aus'; }
	if ( function_exists( 'abspeed_busy' ) && abspeed_busy() ) { return 'Sicherung läuft'; }
	if ( ! abspeed_webp_supported() ) { abspeed_webp_state( array( 'msg' => 'Server kann kein WebP schreiben.' ) ); return 'kein WebP'; }
	$up = wp_upload_dir( null, false );
	$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $up['basedir'] ) : false;
	if ( $free !== false && $free < ABSPEED_WEBP_MIN_FREE ) { abspeed_webp_state( array( 'msg' => 'Pause: weniger als 1 GB Speicher frei.' ) ); return 'wenig Platz'; }
	if ( get_transient( 'abspeed_webp_lock' ) ) { return 'läuft schon'; }
	set_transient( 'abspeed_webp_lock', 1, 120 );
	if ( ! function_exists( 'wp_get_image_editor' ) ) { require_once ABSPATH . WPINC . '/media.php'; }
	$st  = abspeed_webp_state();
	$t0  = microtime( true );
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type IN ('image/jpeg','image/png') AND ID > %d ORDER BY ID ASC LIMIT 25", (int) $st['last'] ) );
	foreach ( $ids as $id ) {
		foreach ( abspeed_attachment_files( (int) $id ) as $f ) {
			$r = abspeed_webp_convert_file( $f );
			if ( $r > 0 ) { $st['files']++; $st['saved'] += $r; } elseif ( $r < 0 ) { $st['errors']++; }
			if ( microtime( true ) - $t0 > $budget ) { break 2; }
		}
		$st['last'] = (int) $id; // Bild fertig
	}
	if ( ! $ids ) { $st['done'] = 1; $st['msg'] = 'Alle vorhandenen Bilder sind umgewandelt.'; } else { $st['done'] = 0; $st['msg'] = ''; }
	$st['ts'] = time();
	abspeed_webp_state( $st );
	delete_transient( 'abspeed_webp_lock' );
	return 'ok';
}
function abspeed_webp_state( $set = null ) {
	$st = get_option( 'abspeed_webp_state', array() );
	$st = array_merge( array( 'last' => 0, 'files' => 0, 'saved' => 0, 'errors' => 0, 'done' => 0, 'ts' => 0, 'msg' => '' ), is_array( $st ) ? $st : array() );
	if ( is_array( $set ) ) { $st = array_merge( $st, $set ); update_option( 'abspeed_webp_state', $st, false ); }
	return $st;
}
/* Bild gelöscht: WebP-Geschwister mit löschen */
add_action( 'delete_attachment', function ( $id ) {
	foreach ( abspeed_attachment_files( (int) $id ) as $f ) { if ( is_file( $f . '.webp' ) ) { @unlink( $f . '.webp' ); } }
} );

/* ---------- WebP ausliefern ---------- */
/** In einem HTML-Stück Upload-Adressen (.jpg/.png) durch .jpg.webp ersetzen, wo die Datei existiert. */
function abspeed_webp_html( $html ) {
	if ( ! abspeed_opt( 'webp_old' ) || ! is_string( $html ) || get_option( 'abspeed_webp_broken' ) ) { return $html; }
	$up = wp_upload_dir( null, false );
	if ( empty( $up['baseurl'] ) || empty( $up['basedir'] ) ) { return $html; }
	$base = preg_replace( '#^https?:#i', '', $up['baseurl'] );
	if ( strpos( $html, $base ) === false ) { return $html; }
	$q   = preg_quote( $base, '#' );
	$dir = $up['basedir'];
	$cb  = function ( $m ) use ( $dir, $base ) {
		$rel = rawurldecode( substr( $m[2], strlen( $base ) ) );
		if ( strpos( $rel, '..' ) !== false ) { return $m[0]; }
		return is_file( $dir . $rel . '.webp' ) ? $m[1] . $m[2] . '.webp' : $m[0];
	};
	/* nur in <img> und <source> (src, srcset, data-src …) – Links (<a href>) auf das Original bleiben */
	$r = preg_replace_callback( '#<(?:img|source)\b[^>]*>#i', function ( $t ) use ( $q, $cb ) {
		$x = preg_replace_callback( '#(?:https?:)?(' . $q . '/[^"\'\s,]+?\.(?:jpe?g|png))(?=[\s"\',])#i', function ( $m ) use ( $cb ) {
			return $cb( array( $m[0], '', $m[1] ) ) === $m[0] ? $m[0] : $m[0] . '.webp';
		}, $t[0] );
		return is_string( $x ) ? $x : $t[0];
	}, $html );
	return is_string( $r ) ? $r : $html;
}

/* Selbsttest beim Einschalten: wird eine .webp-Datei aus uploads mit dem richtigen Typ ausgeliefert? */
function abspeed_webp_selftest() {
	$up = wp_upload_dir( null, false );
	if ( empty( $up['basedir'] ) ) { return 'Uploads-Ordner nicht gefunden.'; }
	$dir = $up['basedir'] . '/1ab-speed-css';
	wp_mkdir_p( $dir );
	/* kleinstes gültiges WebP (1x1 Pixel) */
	$bin = base64_decode( 'UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA=' );
	@file_put_contents( $dir . '/probe.webp', $bin );
	$r = wp_remote_get( $up['baseurl'] . '/1ab-speed-css/probe.webp?t=' . time(), array( 'timeout' => 10 ) );
	if ( is_wp_error( $r ) ) { delete_option( 'abspeed_webp_broken' ); return 'ok (Server erreicht sich selbst nicht, kein Beweis für einen Fehler)'; }
	$code = (int) wp_remote_retrieve_response_code( $r );
	$ct   = (string) wp_remote_retrieve_header( $r, 'content-type' );
	if ( $code !== 200 || ( $ct !== '' && stripos( $ct, 'webp' ) === false ) ) {
		$msg = 'WebP-Datei nicht richtig ausgeliefert (Antwort ' . $code . ', Typ ' . ( $ct ? $ct : '–' ) . '). WebP wird nicht verwendet.';
		update_option( 'abspeed_webp_broken', $msg, false );
		return $msg;
	}
	delete_option( 'abspeed_webp_broken' );
	return 'ok';
}

/* ---------- Bilder-Check für die Auswertung ---------- */
/** Gibt Zeilen im Format von abspeed_check() zurück. $body = HTML der Startseite (oder ''). */
function abspeed_image_report( $body = '' ) {
	global $wpdb;
	$r = array();
	$webp = abspeed_webp_supported();
	$avif = function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/avif' ) );
	$r[] = abspeed_check( 'Server kann WebP / AVIF erzeugen', $webp ? 'ok' : 'warn', ( $webp ? 'WebP ja' : 'WebP nein' ) . ', ' . ( $avif ? 'AVIF ja' : 'AVIF nein' ), $webp ? ( abspeed_opt( 'webp' ) ? '' : 'Einstellung „Neue Uploads als WebP“ einschalten.' ) : 'Beim Hoster Imagick oder GD mit WebP-Unterstützung erfragen.' );
	$thr = (int) apply_filters( 'big_image_size_threshold', 2560, array( 0, 0 ), '', 0 );
	$r[] = abspeed_check( 'Höchstgröße neuer Uploads', $thr && $thr <= 2560 ? 'ok' : 'info', $thr ? $thr . ' px' : 'keine Begrenzung', $thr > 2000 ? 'Für Blogbilder reichen meist 1920 px (Einstellung „Höchstgröße neuer Uploads“).' : '' );
	/* Größte Bilder in der Mediathek (die neuesten 3000 Bilder) */
	$up  = wp_upload_dir( null, false );
	$rows = $wpdb->get_results( "SELECT p.ID, m.meta_value AS f FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_wp_attached_file' WHERE p.post_type='attachment' AND p.post_mime_type LIKE 'image/%' ORDER BY p.ID DESC LIMIT 3000" );
	$big = 0; $top = array(); $n = 0;
	foreach ( (array) $rows as $row ) {
		$path = $up['basedir'] . '/' . $row->f;
		$sz = is_file( $path ) ? (int) filesize( $path ) : 0;
		$n++;
		if ( $sz > 500 * 1024 ) { $big++; $top[ $row->f ] = $sz; }
	}
	arsort( $top );
	$list = array();
	foreach ( array_slice( $top, 0, 5, true ) as $f => $sz ) { $list[] = basename( $f ) . ' (' . size_format( $sz ) . ')'; }
	$r[] = abspeed_check( 'Mediathek: Bilddateien über 500 KB', $big === 0 ? 'ok' : ( $big < 20 ? 'info' : 'warn' ), $big . ' von ' . $n . ( $list ? ': ' . implode( ', ', $list ) : '' ), $big ? 'Große Originale werden nur geladen, wenn sie direkt eingebunden sind; „srcset für alte Bilder“ und WebP helfen.' : '' );
	$st = abspeed_webp_state();
	if ( abspeed_opt( 'webp_old' ) || $st['files'] ) {
		$tot = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type IN ('image/jpeg','image/png')" );
		$doneN = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type IN ('image/jpeg','image/png') AND ID <= %d", (int) $st['last'] ) );
		$broken = get_option( 'abspeed_webp_broken' );
		$r[] = abspeed_check( 'WebP für vorhandene Bilder', $broken ? 'bad' : ( $st['done'] ? 'ok' : 'info' ), $doneN . ' von ' . $tot . ' Bildern geprüft, ' . (int) $st['files'] . ' WebP-Dateien, ' . size_format( (int) $st['saved'] ) . ' kleiner' . ( $st['errors'] ? ', ' . (int) $st['errors'] . ' Fehler' : '' ), $broken ? $broken : (string) $st['msg'] );
	}
	if ( $body !== '' ) {
		$base = preg_replace( '#^https?:#i', '', (string) $up['baseurl'] );
		$nosrc = 0; $heavy = array();
		if ( preg_match_all( '#<img\b[^>]*>#i', $body, $im ) ) {
			foreach ( $im[0] as $t ) {
				if ( ! preg_match( '/\ssrc=(["\'])(.*?)\1/is', $t, $s ) ) { continue; }
				$u = preg_replace( '#^https?:#i', '', preg_replace( '/[?#].*$/', '', html_entity_decode( $s[2] ) ) );
				if ( $base === '' || strpos( $u, $base . '/' ) !== 0 ) { continue; }
				if ( stripos( $t, ' srcset=' ) === false ) { $nosrc++; }
				$p = $up['basedir'] . rawurldecode( substr( $u, strlen( $base ) ) );
				if ( strpos( $p, '..' ) === false && is_file( $p ) && filesize( $p ) > 200 * 1024 ) { $heavy[ basename( $p ) ] = (int) filesize( $p ); }
			}
		}
		$r[] = abspeed_check( 'Startseite: Mediathek-Bilder ohne srcset', $nosrc === 0 ? 'ok' : 'warn', (string) $nosrc, $nosrc ? 'Einstellung „srcset für alte Bilder“ einschalten (Handys laden dann kleinere Fassungen).' : '' );
		arsort( $heavy );
		$hl = array();
		foreach ( array_slice( $heavy, 0, 3, true ) as $f => $sz ) { $hl[] = $f . ' (' . size_format( $sz ) . ')'; }
		$r[] = abspeed_check( 'Startseite: Bilder über 200 KB', $heavy ? 'warn' : 'ok', $heavy ? implode( ', ', $hl ) : 'keine', $heavy ? 'Kleinere Fassung einbinden oder WebP einschalten.' : '' );
	}
	return $r;
}
