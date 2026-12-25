<?php
/**
 * 1AB Speed – Bilder: Höchstgröße, srcset für alte Bilder, WebP, AVIF, <picture>-Rückfall, PNG verlustfrei, Bilder-Check (alles standardmäßig aus)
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
 * - avif:       (Neu 0.9) Zusätzlich „datei.jpg.avif“ für JPEG-Fotos; wird nur zusammen mit <picture> ausgeliefert.
 * - picture:    (Neu 0.9) Auslieferung per <picture>: das <img> bleibt unverändert, davor stehen <source>-Zeilen mit AVIF/WebP.
 *               Browser ohne AVIF/WebP nehmen das <img>. Ohne diesen Schalter werden nur Adressen auf .webp umgestellt.
 * - png_webp:   (Neu 0.9) PNG-Grafiken als verlustfreies WebP (Schrift bleibt scharf), nur wenn mind. 10 % kleiner.
 * Die Bild-Einstellungen und Knöpfe stehen im Reiter „Bilder“ (modules/bilder-admin.php).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ABSPEED_WEBP_MIN_FREE', 1024 * 1024 * 1024 ); // mindestens 1 GB frei lassen
define( 'ABSPEED_WEBP_MAX_PIXELS', 30000000 );           // größere Bilder (> 30 Megapixel) nicht anfassen (Speicher)

/* ---------- Höchstgröße neuer Uploads ---------- */
add_filter( 'big_image_size_threshold', function ( $t ) {
	$px = (int) abspeed_opt( 'max_px' );
	return $px > 0 ? $px : $t;
}, 20 );


/* ---------- Bildformate: kann der Server sie schreiben? (1 Tag gemerkt, mit echter Probe) ---------- */
/** $fmt = 'webp' | 'avif'. Es wird wirklich ein winziges Bild kodiert, nicht nur nach Erweiterungen gefragt. */
function abspeed_fmt_supported( $fmt ) {
	$fmt = $fmt === 'avif' ? 'avif' : 'webp';
	$key = 'abspeed_' . $fmt . '_ok';
	$c   = get_transient( $key );
	if ( $c === 'yes' || $c === 'no' ) { return $c === 'yes'; }
	$ok = false;
	$dir = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
	$src = rtrim( $dir, '/\\' ) . '/abspeed-probe-' . wp_generate_password( 8, false ) . '.png';
	$dst = $src . '.' . $fmt;
	if ( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' ) ) {
		$im = @imagecreatetruecolor( 16, 16 );
		if ( $im ) { @imagepng( $im, $src ); if ( function_exists( 'imagedestroy' ) && PHP_VERSION_ID < 80000 ) { @imagedestroy( $im ); } }
	}
	if ( is_file( $src ) ) {
		$ok = abspeed_encode( $src, $dst, $fmt, 70, false ) && is_file( $dst ) && abspeed_fmt_valid( $dst, $fmt );
	}
	@unlink( $src ); @unlink( $dst );
	set_transient( $key, $ok ? 'yes' : 'no', DAY_IN_SECONDS );
	return $ok;
}
function abspeed_webp_supported() { return abspeed_fmt_supported( 'webp' ); }
function abspeed_avif_supported() { return abspeed_fmt_supported( 'avif' ); }

/** Ist die Datei wirklich ein WebP/AVIF? (Kopfbytes prüfen, damit nie eine kaputte Datei ausgeliefert wird) */
function abspeed_fmt_valid( $file, $fmt ) {
	$fh = @fopen( $file, 'rb' );
	if ( ! $fh ) { return false; }
	$h = (string) fread( $fh, 16 );
	fclose( $fh );
	if ( strlen( $h ) < 12 ) { return false; }
	if ( $fmt === 'webp' ) { return substr( $h, 0, 4 ) === 'RIFF' && substr( $h, 8, 4 ) === 'WEBP'; }
	return substr( $h, 4, 4 ) === 'ftyp' && ( substr( $h, 8, 4 ) === 'avif' || substr( $h, 8, 4 ) === 'avis' || substr( $h, 8, 4 ) === 'mif1' );
}

/* ---------- Einstellungen (roh, ohne Testmodus-Filter – für Cron und Verwaltung) ---------- */
function abspeed_raw( $k ) {
	$o = get_option( 'abspeed_options', array() );
	$d = abspeed_defaults();
	if ( is_array( $o ) && array_key_exists( $k, $o ) ) { return $o[ $k ]; }
	return array_key_exists( $k, $d ) ? $d[ $k ] : 0;
}
/** Welche Formate sollen im Hintergrund erzeugt werden? */
function abspeed_targets() {
	$t = array();
	if ( abspeed_raw( 'webp_old' ) ) { $t[] = 'webp'; }
	if ( abspeed_raw( 'avif' ) && abspeed_raw( 'picture' ) ) { $t[] = 'avif'; } // AVIF nur mit <picture>-Rückfall (nicht jeder Browser kann es)
	return $t;
}
function abspeed_img_keys() {
	return array( 'webp', 'webp_old', 'avif', 'picture', 'png_webp', 'srcset_old', 'extra_sizes', 'extra_widths', 'max_px', 'img_q', 'avif_q', 'shrink_px' );
}
/** Bild-Einstellungen aus $in (oder, wenn nicht enthalten, aus $old) säubern. */
function abspeed_img_sanitize( $in, $old ) {
	$d   = abspeed_defaults();
	$out = array();
	foreach ( array( 'webp', 'webp_old', 'avif', 'picture', 'png_webp', 'srcset_old', 'extra_sizes' ) as $k ) {
		if ( is_array( $in ) && array_key_exists( $k, $in ) ) { $out[ $k ] = empty( $in[ $k ] ) ? 0 : 1; }
		elseif ( is_array( $old ) && array_key_exists( $k, $old ) ) { $out[ $k ] = $old[ $k ]; }
		else { $out[ $k ] = $d[ $k ]; }
	}
	if ( is_array( $in ) && array_key_exists( 'extra_widths', $in ) ) { $out['extra_widths'] = function_exists( 'abspeed_widths_clean' ) ? abspeed_widths_clean( $in['extra_widths'] ) : sanitize_text_field( $in['extra_widths'] ); }
	elseif ( is_array( $old ) && array_key_exists( 'extra_widths', $old ) ) { $out['extra_widths'] = $old['extra_widths']; }
	else { $out['extra_widths'] = $d['extra_widths']; }
	$num = array( 'max_px' => array( 0, 800, 8000 ), 'img_q' => array( 82, 40, 100 ), 'avif_q' => array( 55, 20, 90 ), 'shrink_px' => array( 1920, 800, 6000 ) );
	foreach ( $num as $k => $r ) {
		if ( is_array( $in ) && array_key_exists( $k, $in ) ) {
			$v = (int) $in[ $k ];
			$out[ $k ] = ( $k === 'max_px' && $v <= 0 ) ? 0 : max( $r[1], min( $r[2], $v > 0 ? $v : $r[0] ) );
		} elseif ( is_array( $old ) && array_key_exists( $k, $old ) ) { $out[ $k ] = $old[ $k ]; }
		else { $out[ $k ] = $r[0]; }
	}
	return $out;
}
function abspeed_quality( $fmt ) {
	$k = $fmt === 'avif' ? 'avif_q' : 'img_q';
	$v = (int) abspeed_raw( $k );
	return $v > 0 ? $v : ( $fmt === 'avif' ? 55 : 82 );
}

/* ---------- Neue Uploads: Zwischengrößen als WebP (über den WordPress-Filter) ---------- */
add_filter( 'image_editor_output_format', 'abspeed_webp_output_format', 20 );
function abspeed_webp_output_format( $formats ) {
	if ( ! abspeed_opt( 'webp' ) || ! is_array( $formats ) || ! abspeed_webp_supported() ) { return $formats; }
	if ( empty( $formats['image/jpeg'] ) ) { $formats['image/jpeg'] = 'image/webp'; } // nur JPEG (Fotos); PNG-Grafiken mit Schrift bleiben PNG
	return $formats;
}
add_filter( 'wp_editor_set_quality', function ( $q, $mime ) {
	if ( $mime === 'image/webp' && abspeed_raw( 'webp' ) ) { return abspeed_quality( 'webp' ); }
	return $q;
}, 20, 2 );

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


/* ---------- Kodieren: eigener Encoder (Imagick, sonst GD) – unabhängig von der WordPress-Version ---------- */
/**
 * $src (JPEG/PNG) → $dest im Format $fmt ('webp'|'avif').
 * $lossless: nur für WebP (PNG-Grafiken bleiben Pixel für Pixel gleich, auch Schrift).
 * Handyfotos werden nach EXIF gedreht, das Farbprofil bleibt erhalten. Gibt true/false zurück.
 */
function abspeed_encode( $src, $dest, $fmt, $quality, $lossless = false ) {
	$fmt = $fmt === 'avif' ? 'avif' : 'webp';
	if ( class_exists( 'Imagick' ) ) {
		try {
			if ( Imagick::queryFormats( strtoupper( $fmt ) ) ) {
				$im = new Imagick();
				$im->readImage( $src . '[0]' ); // nur das erste Einzelbild
				$o = (int) $im->getImageOrientation();
				$deg = array( 3 => 180, 6 => 90, 8 => 270 );
				if ( isset( $deg[ $o ] ) ) { $im->rotateImage( new ImagickPixel( 'none' ), $deg[ $o ] ); }
				$im->setImageOrientation( Imagick::ORIENTATION_TOPLEFT );
				$icc = '';
				try { $icc = (string) $im->getImageProfile( 'icc' ); } catch ( Throwable $e ) { $icc = ''; }
				$im->stripImage();
				if ( $icc !== '' ) { try { $im->profileImage( 'icc', $icc ); } catch ( Throwable $e ) { } }
				$im->setImageFormat( $fmt );
				/* verlustfrei heißt bei Imagick: Qualität 100 (bei weniger rechnet es „fast verlustfrei“ mit leichten Abweichungen) */
				$im->setImageCompressionQuality( ( $fmt === 'webp' && $lossless ) ? 100 : max( 1, min( 100, (int) $quality ) ) );
				if ( $fmt === 'webp' ) {
					$im->setOption( 'webp:lossless', $lossless ? 'true' : 'false' );
					$im->setOption( 'webp:method', '4' );
				} else {
					$im->setOption( 'heic:speed', '6' ); // schneller kodieren (Server-Last)
				}
				$ok = $im->writeImage( $dest );
				$im->clear();
				if ( $ok && is_file( $dest ) && filesize( $dest ) > 0 ) { return true; }
				@unlink( $dest );
			}
		} catch ( Throwable $e ) { @unlink( $dest ); }
	}
	/* GD */
	$mime = function_exists( 'getimagesize' ) ? (string) ( @getimagesize( $src )['mime'] ?? '' ) : '';
	if ( $mime === 'image/jpeg' && function_exists( 'imagecreatefromjpeg' ) ) { $im = @imagecreatefromjpeg( $src ); }
	elseif ( $mime === 'image/png' && function_exists( 'imagecreatefrompng' ) ) { $im = @imagecreatefrompng( $src ); }
	else { return false; }
	if ( ! $im ) { return false; }
	if ( function_exists( 'imagepalettetotruecolor' ) ) { @imagepalettetotruecolor( $im ); }
	if ( $mime === 'image/jpeg' && function_exists( 'exif_read_data' ) ) {
		$ex  = @exif_read_data( $src );
		$ang = array( 3 => 180, 6 => -90, 8 => 90 );
		if ( ! empty( $ex['Orientation'] ) && isset( $ang[ (int) $ex['Orientation'] ] ) ) {
			$rot = @imagerotate( $im, $ang[ (int) $ex['Orientation'] ], 0 );
			if ( $rot ) { $im = $rot; }
		}
	}
	@imagealphablending( $im, false );
	@imagesavealpha( $im, true );
	$ok = false;
	if ( $fmt === 'webp' && function_exists( 'imagewebp' ) ) {
		if ( $lossless ) {
			if ( ! defined( 'IMG_WEBP_LOSSLESS' ) ) { $im = null; return false; } // ohne verlustfrei lieber gar nicht
			$ok = @imagewebp( $im, $dest, IMG_WEBP_LOSSLESS );
		} else { $ok = @imagewebp( $im, $dest, max( 1, min( 100, (int) $quality ) ) ); }
	} elseif ( $fmt === 'avif' && function_exists( 'imageavif' ) ) {
		$ok = @imageavif( $im, $dest, max( 1, min( 100, (int) $quality ) ), 6 );
	}
	$im = null;
	if ( $ok && is_file( $dest ) && filesize( $dest ) > 0 ) { return true; }
	@unlink( $dest );
	return false;
}

/* ---------- Vorhandene Bilder: Umwandlung im Hintergrund (WebP, AVIF) ---------- */
add_filter( 'cron_schedules', function ( $s ) {
	$s['abspeed_5min'] = array( 'interval' => 300, 'display' => '1AB Speed alle 5 Minuten' );
	return $s;
} );
add_action( 'abspeed_webp_cron', 'abspeed_webp_batch' );
add_action( 'admin_init', function () {
	$on   = (bool) abspeed_targets();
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

/** Eine Datei in ein Format umwandeln. Gibt eingesparte Bytes zurück (0 = übersprungen, -1 = Fehler). */
function abspeed_convert_file( $src, $fmt ) {
	$ext = strtolower( pathinfo( $src, PATHINFO_EXTENSION ) );
	if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) || ! is_file( $src ) ) { return 0; }
	$png = $ext === 'png';
	if ( $png && ( $fmt !== 'webp' || ! abspeed_raw( 'png_webp' ) ) ) { return 0; } // PNG nur als verlustfreies WebP
	$dest = $src . '.' . $fmt;
	if ( is_file( $dest ) ) {
		if ( @filemtime( $dest ) >= (int) @filemtime( $src ) - 2 ) { return 0; }
		@unlink( $dest ); // Geschwister älter als das Original: wird bei der Auslieferung nie benutzt, also neu erzeugen
	}
	$size = @getimagesize( $src );
	$maxp = $fmt === 'avif' ? 12000000 : ABSPEED_WEBP_MAX_PIXELS;
	if ( ! $size || $size[0] * $size[1] > $maxp ) { return 0; }
	if ( function_exists( 'wp_raise_memory_limit' ) ) { wp_raise_memory_limit( 'image' ); }
	$tmp = $src . '.abspeed-tmp.' . $fmt;
	$ok  = abspeed_encode( $src, $tmp, $fmt, abspeed_quality( $fmt ), $png );
	if ( ! $ok || ! is_file( $tmp ) || ! abspeed_fmt_valid( $tmp, $fmt ) ) { @unlink( $tmp ); return -1; }
	$new = (int) filesize( $tmp );
	$old = (int) filesize( $src );
	/* PNG: erst ab 10 % kleiner lohnt es sich; sonst: nur wenn kleiner */
	if ( $new <= 0 || $new >= ( $png ? (int) ( $old * 0.9 ) : $old ) ) { @unlink( $tmp ); return 0; }
	if ( ! @rename( $tmp, $dest ) ) { @unlink( $tmp ); return -1; }
	return $old - $new;
}

/** Eine Portion umwandeln (höchstens ~$budget Sekunden). Fortschritt in Option abspeed_webp_state. */
function abspeed_webp_batch( $budget = 20 ) {
	global $wpdb;
	/* WP-Cron ruft ohne Wert auf und übergibt dabei '' – dann gilt das normale Zeitbudget. */
	$budget = ( is_numeric( $budget ) && $budget > 0 ) ? (float) $budget : 20;
	$targets = abspeed_targets();
	if ( ! $targets || ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) ) { return 'aus'; }
	if ( function_exists( 'abspeed_busy' ) && abspeed_busy() ) { return 'Sicherung läuft'; }
	$sup = array();
	foreach ( $targets as $f ) { if ( abspeed_fmt_supported( $f ) ) { $sup[] = $f; } }
	if ( ! $sup ) { abspeed_webp_state( array( 'msg' => 'Server kann ' . strtoupper( implode( '/', $targets ) ) . ' nicht schreiben.' ) ); return 'kein Format'; }
	$up   = wp_upload_dir( null, false );
	$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $up['basedir'] ) : false;
	if ( $free !== false && $free < ABSPEED_WEBP_MIN_FREE ) { abspeed_webp_state( array( 'msg' => 'Pause: weniger als 1 GB Speicher frei.' ) ); return 'wenig Platz'; }
	if ( get_transient( 'abspeed_webp_lock' ) ) { return 'läuft schon'; }
	set_transient( 'abspeed_webp_lock', 1, 120 );
	if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 90 ); }
	$st  = abspeed_webp_state();
	$sig = implode( ',', $sup ) . ( abspeed_raw( 'png_webp' ) ? '+png' : '' );
	if ( $st['sig'] !== $sig ) { $st['sig'] = $sig; $st['last'] = 0; $st['done'] = 0; $st['cur'] = 0; $st['sub'] = 0; } // anderes Format/PNG dazugeschaltet: von vorn prüfen (Vorhandenes wird übersprungen)
	$t0  = microtime( true );
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type IN ('image/jpeg','image/png') AND ID > %d ORDER BY ID ASC LIMIT 25", (int) $st['last'] ) );
	foreach ( $ids as $id ) {
		$step = 0;
		foreach ( abspeed_attachment_files( (int) $id ) as $f ) {
			foreach ( $sup as $fmt ) {
				/* Merker je Schritt: schon Versuchtes (auch „nicht kleiner“ oder abgebrochen) nicht erneut rechnen. */
				$step++;
				if ( (int) $st['cur'] === (int) $id && $step <= (int) $st['sub'] ) { continue; }
				$st['cur'] = (int) $id;
				$st['sub'] = $step;
				abspeed_webp_state( $st ); // vor der Umwandlung speichern: bricht der Server ab, geht es danach weiter
				$r = abspeed_convert_file( $f, $fmt );
				if ( $r > 0 ) {
					if ( $fmt === 'avif' ) { $st['avif_files']++; $st['avif_saved'] += $r; } else { $st['files']++; $st['saved'] += $r; }
				} elseif ( $r < 0 ) { $st['errors']++; }
				if ( microtime( true ) - $t0 > $budget ) { break 3; }
			}
		}
		$st['last'] = (int) $id; // Bild fertig
		$st['cur']  = 0;
		$st['sub']  = 0;
	}
	if ( ! $ids && microtime( true ) - $t0 <= $budget ) {
		/* Bilder außerhalb der Mediathek (Amazon-Karten, Video-Vorschaubilder): kein Anhang, also eigener Durchlauf über die Ordner.
		 * Schon Versuchtes ohne Ergebnis („nicht kleiner“, Fehler) wird gemerkt, bis sich die Datei ändert – sonst blockiert es den Rest. */
		$skip = get_option( 'abspeed_extra_skip', array() );
		if ( ! is_array( $skip ) ) { $skip = array(); }
		$n = count( $skip );
		foreach ( array( 'sab', 'yt-thumbs', 'rh-yt', '1ab-speed/yt' ) as $folder ) {
			foreach ( (array) glob( $up['basedir'] . '/' . $folder . '/*.{jpg,jpeg,png}', GLOB_BRACE ) as $f ) {
				foreach ( $sup as $fmt ) {
					$key = md5( $f . '.' . $fmt );
					$mt  = (int) @filemtime( $f );
					if ( isset( $skip[ $key ] ) && $skip[ $key ] === $mt ) { continue; }
					$r = abspeed_convert_file( $f, $fmt );
					if ( $r > 0 ) {
						if ( $fmt === 'avif' ) { $st['avif_files']++; $st['avif_saved'] += $r; } else { $st['files']++; $st['saved'] += $r; }
					} elseif ( ! is_file( $f . '.' . $fmt ) ) {
						$skip[ $key ] = $mt;
						if ( $r < 0 ) { $st['errors']++; }
					}
					if ( microtime( true ) - $t0 > $budget ) { break 3; }
				}
			}
		}
		if ( count( $skip ) > 5000 ) { $skip = array(); }
		if ( count( $skip ) !== $n ) { update_option( 'abspeed_extra_skip', $skip, false ); }
	}
	if ( ! $ids ) { $st['done'] = 1; $st['msg'] = 'Alle vorhandenen Bilder sind umgewandelt.'; } else { $st['done'] = 0; $st['msg'] = ''; }
	$st['ts'] = time();
	abspeed_webp_state( $st );
	delete_transient( 'abspeed_webp_lock' );
	return 'ok';
}
function abspeed_webp_state( $set = null ) {
	$st = get_option( 'abspeed_webp_state', array() );
	$st = array_merge( array( 'last' => 0, 'files' => 0, 'saved' => 0, 'avif_files' => 0, 'avif_saved' => 0, 'errors' => 0, 'done' => 0, 'ts' => 0, 'msg' => '', 'sig' => '', 'cur' => 0, 'sub' => 0 ), is_array( $st ) ? $st : array() );
	if ( is_array( $set ) ) { $st = array_merge( $st, $set ); update_option( 'abspeed_webp_state', $st, false ); }
	return $st;
}
/** Alle erzeugten Geschwister (.webp/.avif) einer Mediathek-Datei löschen */
function abspeed_drop_siblings( $id ) {
	$n = 0;
	foreach ( abspeed_attachment_files( (int) $id ) as $f ) {
		foreach ( array( 'webp', 'avif' ) as $x ) { if ( is_file( $f . '.' . $x ) && @unlink( $f . '.' . $x ) ) { $n++; } }
	}
	return $n;
}
/* Bild gelöscht: Geschwister mit löschen */
add_action( 'delete_attachment', function ( $id ) { abspeed_drop_siblings( (int) $id ); } );
/* Bild neu berechnet oder bearbeitet (gleiche Dateinamen werden überschrieben): alte Geschwister wären veraltet */
add_filter( 'wp_generate_attachment_metadata', function ( $meta, $id ) {
	abspeed_drop_siblings( (int) $id );
	return $meta;
}, 99, 2 );

/* ---------- Ausliefern: WebP-Adressen einsetzen oder <picture> mit AVIF/WebP ---------- */
/** Wird bei WebP- oder AVIF-Auslieferung gebraucht? */
function abspeed_img_active() {
	return abspeed_opt( 'webp_old' ) || ( abspeed_opt( 'picture' ) && abspeed_opt( 'avif' ) );
}
/** Gibt es zu dieser Datei ein (nicht veraltetes) Geschwister im Format $fmt? Ergebnis wird je Anfrage gemerkt. */
function abspeed_has_sibling( $file, $fmt ) {
	static $memo = array();
	$s = $file . '.' . $fmt;
	if ( isset( $memo[ $s ] ) ) { return $memo[ $s ]; }
	$ok = is_file( $s ) && @filemtime( $s ) >= (int) @filemtime( $file ) - 2; // nach einer Bildänderung nie das alte Geschwister
	return $memo[ $s ] = $ok;
}
/** Upload-Adresse (ohne Schema) → Dateipfad oder '' */
function abspeed_url_to_file( $u, $base, $dir ) {
	$u = preg_replace( '#^https?:#i', '', preg_replace( '/[?#].*$/', '', html_entity_decode( $u ) ) );
	/* Adressen ohne Domain („/wp-content/…“): Domain der Upload-Adresse ergänzen */
	if ( isset( $u[1] ) && $u[0] === '/' && $u[1] !== '/' && preg_match( '#^//[^/]+#', $base, $h ) ) { $u = $h[0] . $u; }
	if ( strpos( $u, $base . '/' ) !== 0 ) { return ''; }
	$rel = rawurldecode( substr( $u, strlen( $base ) ) );
	if ( ! preg_match( '/\.(jpe?g|png)$/i', $rel ) || strpos( $rel, "\0" ) !== false ) { return ''; }
	/* Nur echte Pfadteile „..“ (und „.“) sperren; Dateinamen wie „Name..jpg“ sind erlaubt */
	foreach ( preg_split( '#[\\\\/]+#', $rel ) as $seg ) { if ( $seg === '..' || $seg === '.' ) { return ''; } }
	return $dir . $rel;
}

function abspeed_img_html( $html ) {
	if ( ! is_string( $html ) ) { return $html; }
	$wo  = abspeed_opt( 'webp_old' ) && ! get_option( 'abspeed_webp_broken' );
	$pic = (bool) abspeed_opt( 'picture' );
	$av  = $pic && abspeed_opt( 'avif' ) && ! get_option( 'abspeed_avif_broken' );
	if ( ! $wo && ! $av ) { return $html; }
	$up = wp_upload_dir( null, false );
	if ( empty( $up['baseurl'] ) || empty( $up['basedir'] ) ) { return $html; }
	$base = preg_replace( '#^https?:#i', '', $up['baseurl'] );
	if ( strpos( $html, $base ) === false && strpos( $html, (string) parse_url( $base, PHP_URL_PATH ) . '/' ) === false ) { return $html; }
	$dir = $up['basedir'];
	if ( ! $pic ) { return abspeed_img_swap( $html, $base, $dir ); }
	return abspeed_img_picture( $html, $base, $dir, $av, $wo );
}

/**
 * 0.12: Was WebP Express über die Server-Umleitung miterfasste, hier ohne Umleitung:
 * (a) Bilder in <template> (A/B-Varianten der Karten) bekommen .webp-Adressen,
 * (b) background-image:url(…jpg/png) in style-Attributen (nur Tags, nicht <style>/<script>) wird auf .webp umgestellt.
 * Immer nur dort, wo die .webp-Datei wirklich existiert (nicht veraltet, kleiner). Fehler: Seite bleibt unverändert.
 */
function abspeed_img_extra( $html ) {
	if ( ! is_string( $html ) || ! abspeed_opt( 'webp_old' ) || get_option( 'abspeed_webp_broken' ) ) { return $html; }
	$up = wp_upload_dir( null, false );
	if ( empty( $up['baseurl'] ) || empty( $up['basedir'] ) ) { return $html; }
	$base = preg_replace( '#^https?:#i', '', $up['baseurl'] );
	if ( strpos( $html, $base ) === false ) { return $html; }
	$dir = $up['basedir'];
	$q   = preg_quote( $base, '#' );
	if ( stripos( $html, '<template' ) !== false ) {
		$r = preg_replace_callback( '#(<template\b[^>]*>)(.*?)(</template\s*>)#is', function ( $m ) use ( $base, $dir ) {
			$in = abspeed_img_swap( $m[2], $base, $dir );
			return $m[1] . ( is_string( $in ) ? $in : $m[2] ) . $m[3];
		}, $html );
		if ( is_string( $r ) ) { $html = $r; }
	}
	if ( stripos( $html, 'url(' ) !== false ) {
		/* script/style/template/textarea unberührt lassen (Geschütztes wird vorher entnommen) */
		$html = abspeed_protected( $html, function ( $h ) use ( $q, $base, $dir ) {
			$r = preg_replace_callback( '#\sstyle\s*=\s*(["\'])(.*?)\1#is', function ( $a ) use ( $q, $base, $dir ) {
				$st = preg_replace_callback( '#url\(\s*(["\']?)((?:https?:)?' . $q . '/[^"\')\s]+?\.(?:jpe?g|png))\1\s*\)#i', function ( $m ) use ( $base, $dir ) {
					$f = abspeed_url_to_file( $m[2], $base, $dir );
					return ( $f !== '' && abspeed_has_sibling( $f, 'webp' ) ) ? 'url(' . $m[1] . $m[2] . '.webp' . $m[1] . ')' : $m[0];
				}, $a[2] );
				return is_string( $st ) ? ' style=' . $a[1] . $st . $a[1] : $a[0];
			}, $h );
			return is_string( $r ) ? $r : $h;
		} );
	}
	return $html;
}
/** Alias für ältere Aufrufer */
function abspeed_webp_html( $html ) { return abspeed_img_html( $html ); }

/** Ohne <picture>: Adressen in <img>/<source> (src, srcset …) durch .webp ersetzen, wo die Datei existiert. Links (<a href>) bleiben. */
function abspeed_img_swap( $html, $base, $dir ) {
	$q = preg_quote( $base, '#' );
	$r = preg_replace_callback( '#<(?:img|source)\b[^>]*>#i', function ( $t ) use ( $q, $base, $dir ) {
		$x = preg_replace_callback( '#(?:https?:)?(' . $q . '/[^"\'\s,]+?\.(?:jpe?g|png))(?=[\s"\',])#i', function ( $m ) use ( $base, $dir ) {
			$f = abspeed_url_to_file( $m[1], $base, $dir );
			return ( $f !== '' && abspeed_has_sibling( $f, 'webp' ) ) ? $m[0] . '.webp' : $m[0];
		}, $t[0] );
		return is_string( $x ) ? $x : $t[0];
	}, $html );
	return is_string( $r ) ? $r : $html;
}

/** Mit <picture>: <img> bleibt unverändert, davor kommen <source>-Zeilen für AVIF und WebP. Ältere Browser nehmen das <img>. */
function abspeed_img_picture( $html, $base, $dir, $av, $wo ) {
	$keep = array();
	/* schon vorhandene <picture>-Blöcke und <noscript> nicht anfassen */
	$m = preg_replace_callback( '#<(picture|noscript)\b[^>]*>.*?</\1\s*>#is', function ( $x ) use ( &$keep ) { $keep[] = $x[0]; return "\x01ABSPIC" . ( count( $keep ) - 1 ) . "\x01"; }, $html );
	if ( ! is_string( $m ) ) { return $html; }
	$made = 0;
	$out = preg_replace_callback( '#<img\b[^>]*>#i', function ( $t ) use ( $base, $dir, $av, $wo, &$made ) {
		$tag = $t[0];
		/* „no-lazy“/„skip-lazy“ betrifft nur das verzögerte Laden; auch sofort geladene Hauptbilder bekommen die neuen Formate */
		if ( stripos( $tag, 'data-no-picture' ) !== false || preg_match( '/\sclass=["\'][^"\']*\bno-picture\b/i', $tag ) ) { return $tag; }
		if ( ! preg_match( '/\ssrc=(["\'])(.*?)\1/is', $tag, $s ) ) { return $tag; }
		/* Kandidaten: src + alle srcset-Einträge */
		$cands = array();
		$has_set = preg_match( '/\ssrcset=(["\'])(.*?)\1/is', $tag, $ss ) && trim( $ss[2] ) !== '';
		if ( $has_set ) {
			foreach ( explode( ',', html_entity_decode( $ss[2] ) ) as $part ) {
				$part = trim( $part );
				if ( $part === '' ) { continue; }
				$bits = preg_split( '/\s+/', $part, 2 );
				$cands[] = array( $bits[0], isset( $bits[1] ) ? $bits[1] : '' );
			}
		} else {
			$cands[] = array( html_entity_decode( $s[2] ), '' );
		}
		if ( ! $cands ) { return $tag; }
		$srcs = array();
		foreach ( array( 'avif' => $av, 'webp' => $wo ) as $fmt => $on ) {
			if ( ! $on ) { continue; }
			$list = array();
			foreach ( $cands as $c ) {
				$f = abspeed_url_to_file( $c[0], $base, $dir );
				if ( $f === '' || ! abspeed_has_sibling( $f, $fmt ) ) { $list = array(); break; } // lückenlos oder gar nicht (sonst läge die Auswahl der Größen falsch)
				$list[] = $c[0] . '.' . $fmt . ( $c[1] !== '' ? ' ' . $c[1] : '' );
			}
			if ( $list ) { $srcs[ $fmt ] = implode( ', ', $list ); }
		}
		if ( ! $srcs ) { return $tag; }
		$sizes = '';
		if ( $has_set && preg_match( '/\ssizes=(["\'])(.*?)\1/is', $tag, $sz ) ) {
			$sizes = trim( html_entity_decode( $sz[2] ) ); // „auto, …“ bleibt: Chrome wählt auch bei <source> nach der echten Breite im Layout, andere Browser nehmen den Rest der Liste (wie beim <img>)
		}
		$h = '<picture class="abspeed-pic">';
		foreach ( $srcs as $fmt => $set ) {
			$h .= '<source type="image/' . $fmt . '" srcset="' . esc_attr( $set ) . '"' . ( $sizes !== '' ? ' sizes="' . esc_attr( $sizes ) . '"' : '' ) . '>';
		}
		$made++;
		return $h . $tag . '</picture>';
	}, $m );
	if ( ! is_string( $out ) ) { return $html; }
	if ( $made && stripos( $out, '</head>' ) !== false ) {
		$out = preg_replace( '#</head>#i', '<style id="abspeed-pic-css">picture.abspeed-pic{display:contents}picture.abspeed-pic>source{display:none}</style></head>', $out, 1 );
	}
	if ( $keep ) {
		$r = preg_replace_callback( '/\x01ABSPIC(\d+)\x01/', function ( $x ) use ( $keep ) { return $keep[ (int) $x[1] ]; }, $out );
		$out = is_string( $r ) ? $r : $html;
	}
	return $out;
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
/** Selbsttest AVIF: gibt der Server .avif mit dem richtigen Typ aus? (Ohne richtigen Typ zeigen manche Browser nichts an.) */
function abspeed_avif_selftest() {
	$up = wp_upload_dir( null, false );
	if ( empty( $up['basedir'] ) ) { return 'Uploads-Ordner nicht gefunden.'; }
	$dir = $up['basedir'] . '/1ab-speed-css';
	wp_mkdir_p( $dir );
	@file_put_contents( $dir . '/probe.avif', "\0\0\0\x1c" . 'ftypavif' . "\0\0\0\0avifmif1miaf" );
	$r = wp_remote_get( $up['baseurl'] . '/1ab-speed-css/probe.avif?t=' . time(), array( 'timeout' => 10 ) );
	if ( is_wp_error( $r ) ) { delete_option( 'abspeed_avif_broken' ); return 'ok (Server erreicht sich selbst nicht, kein Beweis für einen Fehler)'; }
	$code = (int) wp_remote_retrieve_response_code( $r );
	$ct   = (string) wp_remote_retrieve_header( $r, 'content-type' );
	if ( $code !== 200 || ( $ct !== '' && stripos( $ct, 'avif' ) === false ) ) {
		$msg = 'AVIF-Datei nicht richtig ausgeliefert (Antwort ' . $code . ', Typ ' . ( $ct ? $ct : '–' ) . '). Beim Hoster den Typ image/avif für .avif eintragen lassen.';
		update_option( 'abspeed_avif_broken', $msg, false );
		return $msg;
	}
	delete_option( 'abspeed_avif_broken' );
	return 'ok';
}

/* ---------- Bilder-Check für die Auswertung ---------- */
/** Gibt Zeilen im Format von abspeed_check() zurück. $body = HTML der Startseite (oder ''). */
function abspeed_image_report( $body = '' ) {
	global $wpdb;
	$r = array();
	$webp = abspeed_webp_supported();
	$avif = abspeed_avif_supported();
	$r[] = abspeed_check( 'Server kann WebP / AVIF erzeugen', $webp ? 'ok' : 'warn', ( $webp ? 'WebP ja' : 'WebP nein' ) . ', ' . ( $avif ? 'AVIF ja' : 'AVIF nein' ), $webp ? ( abspeed_opt( 'webp' ) ? '' : 'Einstellung „Neue Uploads als WebP“ einschalten (Reiter Bilder).' ) : 'Beim Hoster Imagick oder GD mit WebP-Unterstützung erfragen.' );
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
	if ( abspeed_raw( 'webp_old' ) || abspeed_raw( 'avif' ) || $st['files'] || $st['avif_files'] ) {
		$tot = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type IN ('image/jpeg','image/png')" );
		$doneN = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type IN ('image/jpeg','image/png') AND ID <= %d", (int) $st['last'] ) );
		$broken = get_option( 'abspeed_webp_broken' );
		$r[] = abspeed_check( 'WebP für vorhandene Bilder', ( $broken || get_option( 'abspeed_avif_broken' ) ) ? 'bad' : ( $st['done'] ? 'ok' : 'info' ), $doneN . ' von ' . $tot . ' Bildern geprüft, ' . (int) $st['files'] . ' WebP-Dateien (' . size_format( (int) $st['saved'] ) . ' gespart)' . ( $st['avif_files'] ? ', ' . (int) $st['avif_files'] . ' AVIF-Dateien (' . size_format( (int) $st['avif_saved'] ) . ' gespart)' : '' ) . ( $st['errors'] ? ', ' . (int) $st['errors'] . ' Fehler' : '' ), $broken ? $broken : ( get_option( 'abspeed_avif_broken' ) ? (string) get_option( 'abspeed_avif_broken' ) : (string) $st['msg'] ) );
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

/* ---------- srcset: Größen ohne Datei entfernen (0.10.2) ---------- */
/* Ursache: Originale mit doppeltem Punkt im Dateinamen („name..jpg“) o. ä. – die Mediathek kennt Größen, deren Datei auf dem Server fehlt.
   Retina/Handy wählt dann die größte (fehlende) Größe → Bild fehlt. Hier fliegen aus dem srcset alle Einträge, deren Datei nicht existiert.
   Billig: nur Upload-Adressen, ein is_file pro Eintrag, Ergebnis je Datei pro Aufruf gemerkt. Schalter „srcset_fix“ (Standard AN). */
add_filter( 'wp_calculate_image_srcset', 'abspeed_srcset_fix', 99, 5 );
function abspeed_srcset_fix( $sources, $size_array = array(), $image_src = '', $image_meta = array(), $attachment_id = 0 ) {
	static $seen = array(), $up = null;
	if ( ! is_array( $sources ) || count( $sources ) < 1 || ! abspeed_opt( 'srcset_fix' ) ) { return $sources; }
	if ( null === $up ) {
		$u = wp_upload_dir( null, false );
		$up = array( 'dir' => rtrim( (string) ( $u['basedir'] ?? '' ), '/\\' ), 'url' => preg_replace( '#^https?:#i', '', rtrim( (string) ( $u['baseurl'] ?? '' ), '/' ) ) );
	}
	if ( $up['dir'] === '' || $up['url'] === '' ) { return $sources; }
	$out = array();
	foreach ( $sources as $w => $src ) {
		$url = isset( $src['url'] ) ? preg_replace( '#^https?:#i', '', (string) $src['url'] ) : '';
		if ( $url === '' || strpos( $url, $up['url'] . '/' ) !== 0 ) { $out[ $w ] = $src; continue; } // fremde Adresse: nie anfassen
		$rel = rawurldecode( preg_replace( '/[?#].*$/', '', substr( $url, strlen( $up['url'] ) + 1 ) ) );
		if ( strpos( $rel, '..' . '/' ) !== false ) { $out[ $w ] = $src; continue; }
		$path = $up['dir'] . '/' . $rel;
		if ( ! isset( $seen[ $path ] ) ) { $seen[ $path ] = is_file( $path ); }
		if ( $seen[ $path ] ) { $out[ $w ] = $src; }
	}
	return $out ? $out : $sources; // nie ein leeres srcset zurückgeben
}
