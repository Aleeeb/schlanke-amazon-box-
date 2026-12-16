<?php
/**
 * 1AB Speed – Zusatzbreiten für Bilder (0.11)
 *
 * Ziel: immer nah an der passenden Bildgröße ausliefern. Handy/schlechte Verbindung bekommt eine kleine Datei,
 * großer Bildschirm (auch 4K-Fernseher) eine große – nie über die Breite des Originals hinaus.
 *
 * - extra_sizes:  Neben den WordPress-Größen entstehen Fassungen in den Breiten aus „extra_widths“
 *                 (Standard 480, 640, 960, 1440, 1600, 1920, 2560). Neue Uploads bekommen sie automatisch,
 *                 vorhandene Bilder im Hintergrund (WP-Cron, kleine Portionen). Eine Breite gleich oder größer als das Original
 *                 wird nicht erzeugt (nie hochgerechnet).
 * - srcset:       WordPress nimmt die Fassungen von selbst ins srcset (nur die, die als Datei existieren – dafür sorgt
 *                 zusätzlich „srcset_fix“). Die WordPress-Grenze von 2048 px im srcset wird auf die größte Breite angehoben,
 *                 sonst käme das große Original nie in Frage.
 * - Direkt eingefügte Bilder ohne srcset (auch 300-px-Vorschaubilder) bekommen die ganze Leiter über „srcset_old“.
 * - WebP/AVIF: Die neuen Dateien werden von der Umwandlung in bilder.php mit abgeholt (deren Fortschritt wird zurückgesetzt,
 *                 sobald hier etwas Neues entsteht).
 * - Bericht:      Originale unter 1920 px Breite werden gezählt und aufgelistet (für größere Fassungen z. B. von Pixabay).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ABSPEED_WIDTHS_DEFAULT', '480,640,960,1440,1600,1920,2560' );
define( 'ABSPEED_SMALL_ORIG', 1920 ); // Originale schmaler als das gelten als „für große Bildschirme zu klein“

/** „480, 640 ; 960“ → sauberer Text „480,640,960“ (Zahlen 200–4096, höchstens 12, aufsteigend, ohne Doppelte). */
function abspeed_widths_clean( $s ) {
	$out = array();
	foreach ( preg_split( '/[^0-9]+/', (string) $s ) as $p ) {
		$n = (int) $p;
		if ( $n >= 200 && $n <= 4096 ) { $out[ $n ] = $n; }
	}
	ksort( $out );
	$out = array_slice( array_values( $out ), 0, 12 );
	return $out ? implode( ',', $out ) : ABSPEED_WIDTHS_DEFAULT;
}
/** Die eingestellten Breiten als Zahlenliste (roh, auch für Cron/Admin). */
function abspeed_extra_widths() {
	$s = (string) abspeed_raw( 'extra_widths' );
	return array_map( 'intval', explode( ',', abspeed_widths_clean( $s === '' ? ABSPEED_WIDTHS_DEFAULT : $s ) ) );
}
function abspeed_extra_on() { return (bool) abspeed_raw( 'extra_sizes' ) && ! ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ); }

/* ---------- Neue Uploads: Größen bei WordPress anmelden ---------- */
add_action( 'init', function () {
	if ( ! abspeed_extra_on() || ! function_exists( 'add_image_size' ) ) { return; }
	foreach ( abspeed_extra_widths() as $w ) { add_image_size( 'abspeed-w' . $w, $w, 9999, false ); } // nur Breite, Höhe folgt dem Bild, kein Beschnitt
}, 5 );

/* WordPress nimmt Fassungen über 2048 px sonst nicht ins srcset (auch das „-scaled“-Original nicht) */
add_filter( 'max_srcset_image_width', function ( $max ) {
	if ( ! abspeed_extra_on() ) { return $max; }
	return max( (int) $max, max( abspeed_extra_widths() ), 2560 );
}, 20 );

/* ---------- Vorhandene Bilder: fehlende Fassungen erzeugen ---------- */
/**
 * Erzeugt für eine Mediathek-Datei die fehlenden Breiten. Quelle ist die Datei, die WordPress anzeigt (bei sehr großen Fotos das „-scaled“).
 * Gibt die Zahl der neuen Dateien zurück (-1 bei Fehler).
 */
function abspeed_make_sizes( $id ) {
	$meta = wp_get_attachment_metadata( $id );
	$file = get_attached_file( $id );
	if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) || ! $file || ! is_file( $file ) ) { return 0; }
	$w = (int) $meta['width'];
	$h = (int) $meta['height'];
	if ( $w * $h > 40000000 ) { return 0; } // zu groß für den Speicher
	$dir  = dirname( $file );
	$have = array();
	if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
		foreach ( $meta['sizes'] as $name => $s ) {
			if ( ! empty( $s['file'] ) && ! empty( $s['width'] ) && is_file( $dir . '/' . $s['file'] ) ) { $have[ (int) $s['width'] ] = $name; }
		}
	}
	$want = array();
	foreach ( abspeed_extra_widths() as $px ) {
		if ( $px >= $w ) { continue; }          // nie über die Breite des Originals
		if ( isset( $have[ $px ] ) ) { continue; } // diese Breite gibt es schon (auch unter anderem Namen)
		$want[ 'abspeed-w' . $px ] = array( 'width' => $px, 'height' => 9999, 'crop' => false );
	}
	if ( ! $want ) { return 0; }
	if ( function_exists( 'wp_raise_memory_limit' ) ) { wp_raise_memory_limit( 'image' ); }
	$ed = wp_get_image_editor( $file );
	if ( is_wp_error( $ed ) ) { return -1; }
	$res = $ed->multi_resize( $want );
	if ( ! is_array( $res ) || ! $res ) { return -1; }
	$n = 0;
	foreach ( $res as $name => $data ) {
		if ( empty( $data['file'] ) || ! is_file( $dir . '/' . $data['file'] ) ) { continue; }
		unset( $data['path'] );
		$meta['sizes'][ $name ] = $data;
		$n++;
	}
	if ( $n ) { wp_update_attachment_metadata( $id, $meta ); }
	return $n;
}

function abspeed_sizes_state( $set = null ) {
	$st = get_option( 'abspeed_sizes_state', array() );
	$st = array_merge( array( 'last' => 0, 'imgs' => 0, 'files' => 0, 'errors' => 0, 'done' => 0, 'ts' => 0, 'msg' => '', 'sig' => '', 'small' => array() ), is_array( $st ) ? $st : array() );
	if ( is_array( $set ) ) { $st = array_merge( $st, $set ); update_option( 'abspeed_sizes_state', $st, false ); }
	return $st;
}

/** Eine Portion Bilder bearbeiten (höchstens ~$budget Sekunden). */
function abspeed_sizes_batch( $budget = 20 ) {
	global $wpdb;
	if ( ! abspeed_extra_on() ) { return 'aus'; }
	if ( function_exists( 'abspeed_busy' ) && abspeed_busy() ) { return 'Sicherung läuft'; }
	$up   = wp_upload_dir( null, false );
	$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $up['basedir'] ) : false;
	if ( $free !== false && $free < ABSPEED_WEBP_MIN_FREE ) { abspeed_sizes_state( array( 'msg' => 'Pause: weniger als 1 GB Speicher frei.' ) ); return 'wenig Platz'; }
	if ( get_transient( 'abspeed_sizes_lock' ) ) { return 'läuft schon'; }
	set_transient( 'abspeed_sizes_lock', 1, 120 );
	if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 90 ); }
	$st  = abspeed_sizes_state();
	$sig = implode( ',', abspeed_extra_widths() );
	if ( $st['sig'] !== $sig ) { $st['sig'] = $sig; $st['last'] = 0; $st['done'] = 0; $st['small'] = array(); } // andere Breiten: von vorn (Vorhandenes wird übersprungen)
	$t0  = microtime( true );
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type IN ('image/jpeg','image/png','image/webp') AND ID > %d ORDER BY ID ASC LIMIT 20", (int) $st['last'] ) );
	$low = 0;
	foreach ( $ids as $id ) {
		$id = (int) $id;
		$r  = abspeed_make_sizes( $id );
		if ( $r > 0 ) { $st['files'] += $r; $st['imgs']++; $low = $low ? min( $low, $id ) : $id; } elseif ( $r < 0 ) { $st['errors']++; }
		$meta = wp_get_attachment_metadata( $id );
		if ( is_array( $meta ) && ! empty( $meta['width'] ) && (int) $meta['width'] < ABSPEED_SMALL_ORIG && count( $st['small'] ) < 300 ) { $st['small'][ $id ] = (int) $meta['width']; }
		$st['last'] = $id;
		if ( microtime( true ) - $t0 > $budget ) { break; }
	}
	$st['done'] = $ids ? 0 : 1;
	$st['msg']  = $ids ? '' : 'Alle vorhandenen Bilder haben die eingestellten Breiten.';
	$st['ts']   = time();
	abspeed_sizes_state( $st );
	/* Neue Dateien: die WebP/AVIF-Umwandlung ab dem frühesten betroffenen Bild noch einmal laufen lassen */
	if ( $low && function_exists( 'abspeed_webp_state' ) ) {
		$ws = abspeed_webp_state();
		if ( (int) $ws['last'] >= $low ) { abspeed_webp_state( array( 'last' => $low - 1, 'done' => 0 ) ); }
	}
	delete_transient( 'abspeed_sizes_lock' );
	return 'ok';
}
add_action( 'abspeed_sizes_cron', 'abspeed_sizes_batch' );
add_action( 'admin_init', function () {
	$on   = abspeed_extra_on();
	$next = wp_next_scheduled( 'abspeed_sizes_cron' );
	if ( $on && ! $next ) { wp_schedule_event( time() + 150, 'abspeed_5min', 'abspeed_sizes_cron' ); }
	if ( ! $on && $next ) { wp_clear_scheduled_hook( 'abspeed_sizes_cron' ); }
} );

/* Bild neu berechnet („Thumbnails neu erzeugen“): Fortschritt zurücksetzen, damit die Fassungen wieder ergänzt werden */
add_filter( 'wp_generate_attachment_metadata', function ( $meta, $id ) {
	if ( abspeed_extra_on() ) {
		$st = abspeed_sizes_state();
		if ( (int) $st['last'] >= (int) $id ) { abspeed_sizes_state( array( 'last' => (int) $id - 1, 'done' => 0 ) ); }
	}
	return $meta;
}, 100, 2 );
