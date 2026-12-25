<?php
/**
 * 1AB Speed – Reiter „Bilder“: Einstellungen, Fortschritt der Umwandlung, Knöpfe, größte Bilder, Originale verkleinern (mit Sicherung)
 *
 * Nichts hier läuft von allein: Verkleinern und Löschen passieren nur auf Klick, mit Bestätigung und Sicherheits-Prüfung (Nonce, Rechte).
 * Verkleinern sichert das Original vorher in uploads/1ab-speed-originals/ und kann mit einem Klick zurückgenommen werden.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ---------- Meldungen ---------- */
function abspeed_img_notice_set( $ok, $msg ) {
	set_transient( 'abspeed_img_notice_' . get_current_user_id(), array( 'ok' => $ok, 'msg' => $msg ), 120 );
}
function abspeed_img_back( $ok, $msg ) {
	abspeed_img_notice_set( $ok, $msg );
	wp_safe_redirect( admin_url( 'admin.php?page=abspeed&tab=images' ) );
	exit;
}

/* ---------- Einstellungen speichern (nur Bild-Schlüssel; alles andere bleibt) ---------- */
add_action( 'admin_post_abspeed_img_save', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Keine Berechtigung.' ); }
	check_admin_referer( 'abspeed_img_save' );
	$p   = isset( $_POST['abspeed_img'] ) && is_array( $_POST['abspeed_img'] ) ? wp_unslash( $_POST['abspeed_img'] ) : array();
	$old = get_option( 'abspeed_options', array() );
	if ( ! is_array( $old ) ) { $old = array(); }
	$in = array();
	foreach ( array( 'webp', 'webp_old', 'avif', 'picture', 'png_webp', 'srcset_old', 'extra_sizes' ) as $k ) { $in[ $k ] = empty( $p[ $k ] ) ? 0 : 1; }
	foreach ( array( 'max_px', 'img_q', 'avif_q', 'shrink_px' ) as $k ) { if ( isset( $p[ $k ] ) ) { $in[ $k ] = (int) $p[ $k ]; } }
	if ( isset( $p['extra_widths'] ) ) { $in['extra_widths'] = (string) $p['extra_widths']; }
	$new = array_merge( $old, abspeed_img_sanitize( $in, $old ) );
	/* Ohne <picture> gibt es keine AVIF-Auslieferung */
	if ( empty( $new['picture'] ) && ! empty( $new['avif'] ) ) { $new['avif'] = 0; }
	update_option( 'abspeed_options', $new );
	delete_transient( 'abspeed_report' );
	delete_transient( 'abspeed_webp_ok' );
	delete_transient( 'abspeed_avif_ok' );
	delete_transient( 'abspeed_img_top' );
	$msg = 'Gespeichert.';
	if ( ! empty( $new['webp_old'] ) && empty( $old['webp_old'] ) ) {
		$t = abspeed_webp_selftest();
		$msg .= ' Auslieferungs-Test WebP: ' . $t;
	}
	if ( ! empty( $new['avif'] ) && empty( $old['avif'] ) ) {
		$t = abspeed_avif_selftest();
		$msg .= ' Auslieferungs-Test AVIF: ' . $t;
		if ( ! abspeed_avif_supported() ) { $msg .= ' Hinweis: Dieser Server kann kein AVIF schreiben; es wird nichts erzeugt.'; }
	}
	abspeed_img_back( true, $msg );
} );

/* ---------- Knöpfe ---------- */
add_action( 'admin_post_abspeed_img_do', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Keine Berechtigung.' ); }
	check_admin_referer( 'abspeed_img_do' );
	$do = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
	$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	switch ( $do ) {
		case 'batch':
			$r = abspeed_webp_batch( 25 );
			abspeed_img_back( $r === 'ok', $r === 'ok' ? 'Eine Portion Bilder wurde umgewandelt.' : 'Nicht gestartet: ' . $r . ( $r === 'aus' ? ' (WebP für vorhandene Bilder oder AVIF ist nicht eingeschaltet).' : '.' ) );
		case 'sizes_batch':
			$r = abspeed_sizes_batch( 25 );
			abspeed_img_back( $r === 'ok', $r === 'ok' ? 'Eine Portion Bilder wurde um die Zusatzbreiten ergänzt.' : 'Nicht gestartet: ' . $r . ( $r === 'aus' ? ' (Zusatzbreiten sind nicht eingeschaltet).' : '.' ) );
		case 'sizes_rescan':
			abspeed_sizes_state( array( 'last' => 0, 'done' => 0, 'msg' => '', 'small' => array() ) );
			abspeed_img_back( true, 'Die Prüfung der Zusatzbreiten beginnt von vorn. Vorhandene Dateien werden übersprungen.' );
		case 'rescan':
			abspeed_webp_state( array( 'last' => 0, 'done' => 0, 'msg' => '' ) );
			abspeed_img_back( true, 'Die Prüfung beginnt von vorn. Vorhandene Dateien werden übersprungen.' );
		case 'dropall':
			$n = abspeed_drop_all_derived();
			abspeed_img_back( true, $n . ' WebP-/AVIF-Dateien gelöscht. Die Originale sind unberührt.' );
		case 'selftest':
			$a = abspeed_webp_selftest();
			$b = abspeed_avif_selftest();
			abspeed_img_back( $a === 'ok' && $b === 'ok', 'Auslieferung WebP: ' . $a . ' | AVIF: ' . $b );
		case 'shrink':
			$px = (int) abspeed_raw( 'shrink_px' );
			$r  = abspeed_shrink( $id, $px > 0 ? $px : 1920 );
			abspeed_img_back( $r[0], $r[1] );
		case 'restore':
			$r = abspeed_restore( $id );
			abspeed_img_back( $r[0], $r[1] );
	}
	abspeed_img_back( false, 'Unbekannte Aktion.' );
} );

/** Alle von uns erzeugten .webp/.avif neben JPEG/PNG löschen (nie etwas anderes) */
function abspeed_drop_all_derived() {
	$up = wp_upload_dir( null, false );
	if ( empty( $up['basedir'] ) || ! is_dir( $up['basedir'] ) ) { return 0; }
	$n = 0; $t0 = microtime( true );
	try {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $up['basedir'], FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( ! $f->isFile() ) { continue; }
			$p = $f->getPathname();
			if ( strpos( $p, '1ab-speed-originals' ) !== false || strpos( $p, '1ab-speed-css' ) !== false ) { continue; }
			if ( preg_match( '/\.(jpe?g|png)\.(webp|avif)$/i', $p ) && @unlink( $p ) ) { $n++; }
			if ( microtime( true ) - $t0 > 40 ) { break; }
		}
	} catch ( Throwable $e ) { }
	abspeed_webp_state( array( 'last' => 0, 'files' => 0, 'saved' => 0, 'avif_files' => 0, 'avif_saved' => 0, 'errors' => 0, 'done' => 0, 'msg' => '' ) );
	return $n;
}

/* ---------- Originale verkleinern (mit Sicherung) ---------- */
/** JPEG/PNG verkleinern (längste Seite = $px), Farbprofil bleibt, Handyfotos werden gedreht. */
function abspeed_resize( $src, $dest, $px, $q = 85 ) {
	$sz = @getimagesize( $src );
	if ( ! $sz ) { return false; }
	$ratio = $px / max( $sz[0], $sz[1] );
	if ( $ratio >= 1 ) { return false; }
	if ( class_exists( 'Imagick' ) ) {
		try {
			$im = new Imagick();
			$im->readImage( $src . '[0]' );
			$o = (int) $im->getImageOrientation();
			$deg = array( 3 => 180, 6 => 90, 8 => 270 );
			if ( isset( $deg[ $o ] ) ) { $im->rotateImage( new ImagickPixel( 'none' ), $deg[ $o ] ); }
			$im->setImageOrientation( Imagick::ORIENTATION_TOPLEFT );
			$icc = '';
			try { $icc = (string) $im->getImageProfile( 'icc' ); } catch ( Throwable $e ) { $icc = ''; }
			$im->stripImage();
			if ( $icc !== '' ) { try { $im->profileImage( 'icc', $icc ); } catch ( Throwable $e ) { } }
			$w = (int) $im->getImageWidth(); $h = (int) $im->getImageHeight();
			$r = $px / max( $w, $h );
			$im->resizeImage( max( 1, (int) round( $w * $r ) ), max( 1, (int) round( $h * $r ) ), Imagick::FILTER_LANCZOS, 1 );
			$im->setImageCompressionQuality( $q );
			$ok = $im->writeImage( $dest );
			$im->clear();
			return $ok && is_file( $dest ) && filesize( $dest ) > 0;
		} catch ( Throwable $e ) { @unlink( $dest ); }
	}
	$mime = (string) $sz['mime'];
	$im = $mime === 'image/jpeg' ? @imagecreatefromjpeg( $src ) : ( $mime === 'image/png' ? @imagecreatefrompng( $src ) : false );
	if ( ! $im ) { return false; }
	if ( $mime === 'image/jpeg' && function_exists( 'exif_read_data' ) ) {
		$ex = @exif_read_data( $src ); $ang = array( 3 => 180, 6 => -90, 8 => 90 );
		if ( ! empty( $ex['Orientation'] ) && isset( $ang[ (int) $ex['Orientation'] ] ) ) { $rot = @imagerotate( $im, $ang[ (int) $ex['Orientation'] ], 0 ); if ( $rot ) { $im = $rot; } }
	}
	$w = imagesx( $im ); $h = imagesy( $im ); $r = $px / max( $w, $h );
	$n = @imagescale( $im, max( 1, (int) round( $w * $r ) ), max( 1, (int) round( $h * $r ) ), IMG_BICUBIC );
	if ( ! $n ) { return false; }
	if ( $mime === 'image/png' ) { @imagealphablending( $n, false ); @imagesavealpha( $n, true ); $ok = @imagepng( $n, $dest, 6 ); } else { $ok = @imagejpeg( $n, $dest, $q ); }
	return $ok && is_file( $dest ) && filesize( $dest ) > 0;
}
function abspeed_shrunk() { $s = get_option( 'abspeed_shrunk', array() ); return is_array( $s ) ? $s : array(); }
function abspeed_bak_path( $file ) {
	$up  = wp_upload_dir( null, false );
	$bd  = str_replace( '\\', '/', $up['basedir'] );
	$f   = str_replace( '\\', '/', $file );
	if ( strpos( $f, $bd . '/' ) !== 0 ) { return ''; }
	return $bd . '/1ab-speed-originals/' . substr( $f, strlen( $bd ) + 1 );
}
/** Metadaten neu berechnen und den Verweis auf das echte Original (original_image) behalten */
function abspeed_regen_meta( $id, $file ) {
	if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) { require_once ABSPATH . 'wp-admin/includes/image.php'; }
	$old = wp_get_attachment_metadata( $id );
	$new = wp_generate_attachment_metadata( $id, $file );
	if ( ! is_array( $new ) || ! $new ) { return false; }
	if ( is_array( $old ) && ! empty( $old['original_image'] ) && empty( $new['original_image'] ) ) { $new['original_image'] = $old['original_image']; }
	wp_update_attachment_metadata( $id, $new );
	return true;
}
/** Gibt array( ok, Meldung ) zurück */
function abspeed_shrink( $id, $px ) {
	$id = (int) $id;
	if ( $id <= 0 || get_post_type( $id ) !== 'attachment' ) { return array( false, 'Bild nicht gefunden.' ); }
	$file = get_attached_file( $id );
	if ( ! $file || ! is_file( $file ) ) { return array( false, 'Datei nicht gefunden.' ); }
	if ( ! preg_match( '/\.(jpe?g|png)$/i', $file ) ) { return array( false, 'Nur JPEG und PNG können verkleinert werden.' ); }
	$s = abspeed_shrunk();
	if ( isset( $s[ $id ] ) ) { return array( false, 'Dieses Bild wurde schon verkleinert (zuerst „Zurücknehmen“).' ); }
	$sz = @getimagesize( $file );
	if ( ! $sz ) { return array( false, 'Bild nicht lesbar.' ); }
	if ( max( $sz[0], $sz[1] ) <= $px ) { return array( false, 'Das Bild ist nicht größer als ' . $px . ' px.' ); }
	$bak = abspeed_bak_path( $file );
	if ( $bak === '' ) { return array( false, 'Datei liegt außerhalb des Uploads-Ordners.' ); }
	wp_mkdir_p( dirname( $bak ) );
	if ( ! is_file( $bak ) && ! @copy( $file, $bak ) ) { return array( false, 'Sicherung konnte nicht angelegt werden – nichts verändert.' ); }
	if ( filesize( $bak ) !== filesize( $file ) ) { return array( false, 'Sicherung ist unvollständig – nichts verändert.' ); }
	$base = wp_upload_dir( null, false );
	if ( ! is_file( $base['basedir'] . '/1ab-speed-originals/index.html' ) ) { @file_put_contents( $base['basedir'] . '/1ab-speed-originals/index.html', '' ); }
	if ( function_exists( 'wp_raise_memory_limit' ) ) { wp_raise_memory_limit( 'image' ); }
	$tmp = $file . '.abspeed-shrink.tmp';
	$ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
	$tmp .= '.' . $ext;
	if ( ! abspeed_resize( $file, $tmp, $px, 85 ) ) { @unlink( $tmp ); return array( false, 'Verkleinern ist fehlgeschlagen – nichts verändert.' ); }
	$from = (int) filesize( $file );
	$to   = (int) filesize( $tmp );
	if ( $to <= 0 || $to >= $from ) { @unlink( $tmp ); return array( false, 'Die verkleinerte Fassung wäre nicht kleiner – nichts verändert.' ); }
	if ( ! @rename( $tmp, $file ) ) { @unlink( $tmp ); return array( false, 'Datei konnte nicht ersetzt werden – nichts verändert.' ); }
	clearstatcache();
	abspeed_regen_meta( $id, $file );
	$s[ $id ] = array( 'px' => $px, 'from' => $from, 'to' => $to, 'ts' => time() );
	update_option( 'abspeed_shrunk', $s, false );
	delete_transient( 'abspeed_img_top' );
	return array( true, basename( $file ) . ': ' . size_format( $from ) . ' → ' . size_format( $to ) . ' (längste Seite jetzt ' . $px . ' px). Das Original liegt gesichert; „Zurücknehmen“ stellt es wieder her.' );
}
function abspeed_restore( $id ) {
	$id = (int) $id;
	$s  = abspeed_shrunk();
	$file = get_attached_file( $id );
	if ( ! isset( $s[ $id ] ) || ! $file ) { return array( false, 'Für dieses Bild gibt es nichts zurückzunehmen.' ); }
	$bak = abspeed_bak_path( $file );
	if ( $bak === '' || ! is_file( $bak ) ) { return array( false, 'Die Sicherung wurde nicht gefunden.' ); }
	if ( ! @copy( $bak, $file ) ) { return array( false, 'Wiederherstellen ist fehlgeschlagen.' ); }
	clearstatcache();
	abspeed_regen_meta( $id, $file );
	@unlink( $bak );
	unset( $s[ $id ] );
	update_option( 'abspeed_shrunk', $s, false );
	delete_transient( 'abspeed_img_top' );
	return array( true, basename( $file ) . ' ist wieder im ursprünglichen Zustand.' );
}

/* ---------- Die größten Bilder (die neuesten 3000 Mediathek-Bilder, 10 Minuten gemerkt) ---------- */
function abspeed_img_top( $n = 15 ) {
	global $wpdb;
	$c = get_transient( 'abspeed_img_top' );
	if ( is_array( $c ) ) { return array_slice( $c, 0, $n ); }
	$up   = wp_upload_dir( null, false );
	$rows = $wpdb->get_results( "SELECT p.ID, m.meta_value AS f FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_wp_attached_file' WHERE p.post_type='attachment' AND p.post_mime_type IN ('image/jpeg','image/png') ORDER BY p.ID DESC LIMIT 3000" );
	$all  = array();
	foreach ( (array) $rows as $r ) {
		$p = $up['basedir'] . '/' . $r->f;
		if ( is_file( $p ) ) { $all[] = array( 'id' => (int) $r->ID, 'f' => $r->f, 'size' => (int) filesize( $p ) ); }
	}
	usort( $all, function ( $a, $b ) { return $b['size'] <=> $a['size']; } );
	$all = array_slice( $all, 0, 40 );
	set_transient( 'abspeed_img_top', $all, 600 );
	return array_slice( $all, 0, $n );
}

/* ---------- Seite ---------- */
function abspeed_img_btn( $do, $label, $id = 0, $confirm = '', $class = 'button' ) {
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"' . ( $confirm ? ' onsubmit="return confirm(\'' . esc_js( $confirm ) . '\');"' : '' ) . '>'
		. '<input type="hidden" name="action" value="abspeed_img_do"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">'
		. ( $id ? '<input type="hidden" name="id" value="' . (int) $id . '">' : '' )
		. wp_nonce_field( 'abspeed_img_do', '_wpnonce', true, false )
		. '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form> ';
}

function abspeed_images_page() {
	global $wpdb;
	$n = get_transient( 'abspeed_img_notice_' . get_current_user_id() );
	if ( $n ) { delete_transient( 'abspeed_img_notice_' . get_current_user_id() ); echo '<div class="notice notice-' . ( $n['ok'] ? 'success' : 'warning' ) . ' is-dismissible"><p>' . esc_html( $n['msg'] ) . '</p></div>'; }
	$webp = abspeed_webp_supported();
	$avif = abspeed_avif_supported();
	$up   = wp_upload_dir( null, false );
	$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $up['basedir'] ) : false;
	$eng  = class_exists( 'Imagick' ) ? 'Imagick' : ( function_exists( 'imagecreatetruecolor' ) ? 'GD' : 'keiner' );

	echo '<h2>So steht es hier</h2><table class="widefat striped" style="max-width:820px"><tbody>';
	echo '<tr><td>Bildprogramm auf dem Server</td><td>' . esc_html( $eng ) . '</td></tr>';
	echo '<tr><td>WebP erzeugen</td><td>' . ( $webp ? '🟢 ja' : '🔴 nein – beim Hoster Imagick oder GD mit WebP erfragen' ) . '</td></tr>';
	echo '<tr><td>AVIF erzeugen</td><td>' . ( $avif ? '🟢 ja' : '⚪ nein – nicht schlimm, WebP genügt' ) . '</td></tr>';
	echo '<tr><td>Freier Speicher im Uploads-Ordner</td><td>' . ( $free !== false ? esc_html( size_format( $free ) ) . ( $free < ABSPEED_WEBP_MIN_FREE ? ' 🟠 unter 1 GB: die Umwandlung pausiert' : '' ) : 'unbekannt' ) . '</td></tr>';
	$b1 = get_option( 'abspeed_webp_broken' ); $b2 = get_option( 'abspeed_avif_broken' );
	if ( $b1 ) { echo '<tr><td>WebP-Auslieferung</td><td>🔴 ' . esc_html( $b1 ) . '</td></tr>'; }
	if ( $b2 ) { echo '<tr><td>AVIF-Auslieferung</td><td>🔴 ' . esc_html( $b2 ) . '</td></tr>'; }
	echo '</tbody></table>';

	/* Einstellungen */
	$box = function ( $k, $label, $hint = '' ) {
		return '<tr><th scope="row" style="width:55%"><label for="abi_' . esc_attr( $k ) . '">' . wp_kses( $label, array( 'strong' => array(), 'em' => array(), 'code' => array() ) ) . '</label>' . ( $hint ? '<p class="description" style="font-weight:normal">' . wp_kses( $hint, array( 'strong' => array(), 'em' => array(), 'code' => array() ) ) . '</p>' : '' ) . '</th><td><input type="checkbox" id="abi_' . esc_attr( $k ) . '" name="abspeed_img[' . esc_attr( $k ) . ']" value="1" ' . checked( 1, (int) abspeed_raw( $k ), false ) . '></td></tr>';
	};
	$num = function ( $k, $label, $hint, $min, $max, $ph = '' ) {
		$v = (int) abspeed_raw( $k );
		return '<tr><th scope="row"><label for="abi_' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label><p class="description" style="font-weight:normal">' . wp_kses( $hint, array( 'strong' => array(), 'code' => array() ) ) . '</p></th><td><input type="number" id="abi_' . esc_attr( $k ) . '" name="abspeed_img[' . esc_attr( $k ) . ']" min="' . (int) $min . '" max="' . (int) $max . '" style="width:90px" value="' . ( $v ? $v : '' ) . '" placeholder="' . esc_attr( $ph ) . '"></td></tr>';
	};
	echo '<h2>Einstellungen</h2>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="abspeed_img_save">' . wp_nonce_field( 'abspeed_img_save', '_wpnonce', true, false );
	echo '<table class="form-table" style="max-width:900px">';
	echo $box( 'webp', 'Neue Uploads: Zwischengrößen als <strong>WebP</strong> erzeugen', 'Nur JPEG-Fotos. Das Original bleibt JPEG. Gilt auch für die Umwandlung im Browser ab WordPress 7.1.' ); // phpcs:ignore
	echo $box( 'webp_old', '⚗ Vorhandene Bilder im Hintergrund als <strong>WebP</strong> ablegen und ausliefern', 'Läuft alle 5 Minuten in kleinen Portionen; pausiert bei wenig Speicher und während einer Sicherung. Originale bleiben, die WebP-Dateien liegen daneben (<code>bild.jpg.webp</code>).' ); // phpcs:ignore
	echo $box( 'png_webp', 'PNG-Grafiken als <strong>verlustfreies</strong> WebP (nur wenn mindestens 10 % kleiner)', 'Schrift und Linien bleiben Pixel für Pixel gleich. Gilt nur zusammen mit „Vorhandene Bilder als WebP“.' ); // phpcs:ignore
	echo $box( 'picture', '⚗ Auslieferung mit <strong>&lt;picture&gt;-Rückfall</strong>', 'Das <code>&lt;img&gt;</code> bleibt unverändert, davor stehen die schlankeren Fassungen. Browser ohne Unterstützung nehmen das Original. <strong>Vorsicht:</strong> Theme-CSS, das <code>figure &gt; img</code> o. ä. benutzt, greift dann nicht mehr; erst im Testmodus prüfen. Einzelne Bilder ausnehmen: Klasse <code>no-picture</code> oder Attribut <code>data-no-picture</code>.' ); // phpcs:ignore
	echo $box( 'avif', '<strong>AVIF</strong> zusätzlich erzeugen (nur JPEG-Fotos, nur mit &lt;picture&gt;)', 'Noch kleiner als WebP, braucht aber mehr Rechenzeit beim Umwandeln. Ohne den &lt;picture&gt;-Schalter oben wird AVIF nicht erzeugt.' ); // phpcs:ignore
	echo $num( 'img_q', 'Qualität WebP (40–100)', 'Standard 82. Niedriger = kleiner, aber unschärfer.', 40, 100, '82' ); // phpcs:ignore
	echo $num( 'avif_q', 'Qualität AVIF (20–90)', 'Standard 55 (AVIF wirkt bei gleicher Zahl besser als WebP).', 20, 90, '55' ); // phpcs:ignore
	echo $num( 'max_px', 'Höchstgröße neuer Uploads (Pixel, längste Seite)', 'Leer = WordPress-Standard 2560. Für Blogbilder reichen meist <strong>1920</strong>. Gilt nur für neue Uploads.', 800, 8000, '1920' ); // phpcs:ignore
	echo $box( 'srcset_old', '⚗ Alte Bilder ohne srcset bekommen srcset/sizes', 'Direkt eingefügte Mediathek-Adressen: Handys laden dann eine kleine Fassung statt des Originals.' ); // phpcs:ignore
	echo $box( 'extra_sizes', '<strong>Zusatzbreiten</strong>: für jedes Bild mehrere Fassungen (Handy bis 4K-Fernseher)', 'Neue Uploads bekommen sie sofort, vorhandene Bilder im Hintergrund (alle 5 Minuten eine Portion). Nie breiter als das Original. Braucht Speicherplatz: pro Bild bis zu 7 Dateien mehr (plus WebP/AVIF).' ); // phpcs:ignore
	echo '<tr><th scope="row"><label for="abi_extra_widths">Breiten der Zusatzfassungen (Pixel, mit Komma)</label><p class="description" style="font-weight:normal">Standard <code>' . esc_html( ABSPEED_WIDTHS_DEFAULT ) . '</code>. Erlaubt 200–4096, höchstens 12 Werte. Nach einer Änderung werden vorhandene Bilder erneut ergänzt.</p></th><td><input type="text" id="abi_extra_widths" name="abspeed_img[extra_widths]" value="' . esc_attr( implode( ',', abspeed_extra_widths() ) ) . '" class="regular-text"></td></tr>'; // phpcs:ignore
	echo $num( 'shrink_px', 'Ziel beim „Verkleinern“ der Originale (Pixel, längste Seite)', 'Gilt für die Knöpfe in der Tabelle unten.', 800, 6000, '1920' ); // phpcs:ignore
	echo '</table>';
	echo '<p>Die mit ⚗ markierten Schalter wirken im <strong>Testmodus</strong> (Reiter Einstellungen) nur für angemeldete Admins.</p>';
	submit_button( 'Speichern' );
	echo '</form>';

	/* Fortschritt */
	$st = abspeed_webp_state();
	$tg = abspeed_targets();
	echo '<h2>Umwandlung der vorhandenen Bilder</h2>';
	if ( ! $tg ) {
		echo '<p>Aus. Zum Starten oben „Vorhandene Bilder als WebP“ einschalten (und für AVIF zusätzlich „&lt;picture&gt;“ und „AVIF“).</p>';
	} else {
		$tot   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type IN ('image/jpeg','image/png')" );
		$doneN = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type IN ('image/jpeg','image/png') AND ID <= %d", (int) $st['last'] ) );
		$pct   = $tot ? min( 100, (int) round( $doneN * 100 / $tot ) ) : 100;
		echo '<div style="max-width:620px;background:#e5e5e5;border-radius:4px;height:16px;overflow:hidden"><div style="width:' . (int) $pct . '%;background:#2271b1;height:16px"></div></div>';
		echo '<p>' . (int) $doneN . ' von ' . (int) $tot . ' Bildern geprüft (' . (int) $pct . ' %). Formate: ' . esc_html( strtoupper( implode( ', ', $tg ) ) ) . '.'
			. ' WebP: ' . (int) $st['files'] . ' Dateien, ' . esc_html( size_format( (int) $st['saved'] ) ) . ' gespart.'
			. ( $st['avif_files'] ? ' AVIF: ' . (int) $st['avif_files'] . ' Dateien, ' . esc_html( size_format( (int) $st['avif_saved'] ) ) . ' gespart.' : '' )
			. ( $st['errors'] ? ' ' . (int) $st['errors'] . ' Fehler.' : '' )
			. ( $st['done'] ? ' <strong>Fertig.</strong>' : ' Läuft alle 5 Minuten weiter.' )
			. ( $st['msg'] ? ' ' . esc_html( $st['msg'] ) : '' ) . '</p>';
	}
	echo '<p>';
	echo abspeed_img_btn( 'batch', 'Jetzt eine Portion umwandeln' ); // phpcs:ignore
	echo abspeed_img_btn( 'rescan', 'Von vorn prüfen' ); // phpcs:ignore
	echo abspeed_img_btn( 'selftest', 'Auslieferung prüfen' ); // phpcs:ignore
	echo abspeed_img_btn( 'dropall', 'Alle WebP-/AVIF-Dateien löschen', 0, 'Alle von 1AB Speed &amp; Care erzeugten WebP- und AVIF-Dateien löschen? Die Originale bleiben unberührt.' ); // phpcs:ignore
	echo '</p>';

	/* Zusatzbreiten */
	echo '<h2>Zusatzbreiten der vorhandenen Bilder</h2>';
	if ( ! abspeed_extra_on() ) {
		echo '<p>Aus. Zum Starten oben „Zusatzbreiten“ einschalten.</p>';
	} else {
		$ss   = abspeed_sizes_state();
		$tot2 = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type IN ('image/jpeg','image/png','image/webp')" );
		$dn2  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type IN ('image/jpeg','image/png','image/webp') AND ID <= %d", (int) $ss['last'] ) );
		$pc2  = $tot2 ? min( 100, (int) round( $dn2 * 100 / $tot2 ) ) : 100;
		echo '<div style="max-width:620px;background:#e5e5e5;border-radius:4px;height:16px;overflow:hidden"><div style="width:' . (int) $pc2 . '%;background:#2271b1;height:16px"></div></div>';
		echo '<p>' . (int) $dn2 . ' von ' . (int) $tot2 . ' Bildern geprüft (' . (int) $pc2 . ' %). Breiten: ' . esc_html( implode( ', ', abspeed_extra_widths() ) ) . ' px. ' . (int) $ss['files'] . ' neue Dateien bei ' . (int) $ss['imgs'] . ' Bildern.'
			. ( $ss['errors'] ? ' ' . (int) $ss['errors'] . ' Fehler.' : '' )
			. ( $ss['done'] ? ' <strong>Fertig.</strong>' : ' Läuft alle 5 Minuten weiter.' )
			. ( $ss['msg'] ? ' ' . esc_html( $ss['msg'] ) : '' ) . '</p>';
		echo '<p>' . abspeed_img_btn( 'sizes_batch', 'Jetzt eine Portion ergänzen' ) . abspeed_img_btn( 'sizes_rescan', 'Von vorn prüfen' ) . '</p>'; // phpcs:ignore
		$small = is_array( $ss['small'] ) ? $ss['small'] : array();
		if ( $small ) {
			asort( $small );
			echo '<h3>Originale unter ' . (int) ABSPEED_SMALL_ORIG . ' px Breite (' . count( $small ) . ' bisher gefunden)</h3><p class="description">Diese Bilder sind für große Bildschirme zu klein: Eine größere Fassung (z. B. bei der Bildquelle) in der Mediathek ersetzen. Die kleinsten zuerst, höchstens 25 hier.</p>';
			echo '<table class="widefat striped" style="max-width:820px"><thead><tr><th>Datei</th><th>Breite</th></tr></thead><tbody>';
			foreach ( array_slice( $small, 0, 25, true ) as $sid => $sw ) {
				echo '<tr><td><a href="' . esc_url( get_edit_post_link( $sid ) ) . '">' . esc_html( basename( (string) get_attached_file( $sid ) ) ) . '</a></td><td>' . (int) $sw . ' px</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/* Bilder-Check */
	echo '<h2>Bilder-Check</h2>';
	$ic = array( 'ok' => '🟢', 'warn' => '🟠', 'bad' => '🔴', 'info' => '⚪' );
	echo '<table class="widefat striped"><thead><tr><th></th><th>Punkt</th><th>Wert</th><th>Verbesserungsvorschlag</th></tr></thead><tbody>';
	foreach ( abspeed_image_report( '' ) as $c ) {
		echo '<tr><td>' . $ic[ $c['status'] ] . '</td><td>' . esc_html( $c['label'] ) . '</td><td>' . esc_html( $c['value'] ) . '</td><td>' . esc_html( $c['tip'] ) . '</td></tr>';
	}
	echo '</tbody></table><p class="description">Die Startseiten-Werte (Bilder ohne srcset, Bilder über 200 KB) stehen im Reiter Auswertung.</p>';

	/* Größte Bilder */
	$px = (int) abspeed_raw( 'shrink_px' ); if ( $px <= 0 ) { $px = 1920; }
	$sh = abspeed_shrunk();
	echo '<h2>Die größten Bilder</h2>';
	echo '<p class="description">Aus den neuesten 3000 JPEG/PNG der Mediathek. „Verkleinern“ sichert das Original vorher und macht die Datei auf höchstens ' . (int) $px . ' px länger; alte Beiträge zeigen sie unverändert an, nur schlanker. Jederzeit mit „Zurücknehmen“ umkehrbar.</p>';
	echo '<table class="widefat striped"><thead><tr><th>Datei</th><th>Größe</th><th>Pixel</th><th></th></tr></thead><tbody>';
	foreach ( abspeed_img_top( 15 ) as $it ) {
		$meta = wp_get_attachment_metadata( $it['id'] );
		$dim  = is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] . ' × ' . (int) $meta['height'] : '–';
		$act  = '';
		if ( isset( $sh[ $it['id'] ] ) ) {
			$act = abspeed_img_btn( 'restore', 'Zurücknehmen', $it['id'] ); // phpcs:ignore
		} elseif ( is_array( $meta ) && ! empty( $meta['width'] ) && max( (int) $meta['width'], (int) $meta['height'] ) > $px ) {
			$act = abspeed_img_btn( 'shrink', 'Auf ' . $px . ' px verkleinern', $it['id'], 'Das Bild wird auf höchstens ' . $px . ' px verkleinert. Das Original wird vorher gesichert und lässt sich zurücknehmen. Fortfahren?' ); // phpcs:ignore
		} else { $act = '<span class="description">schon klein genug</span>'; }
		echo '<tr><td><a href="' . esc_url( get_edit_post_link( $it['id'] ) ) . '">' . esc_html( $it['f'] ) . '</a></td><td>' . esc_html( size_format( $it['size'] ) ) . '</td><td>' . esc_html( $dim ) . '</td><td>' . $act . '</td></tr>'; // phpcs:ignore
	}
	echo '</tbody></table>';
	if ( $sh ) { echo '<p class="description">' . count( $sh ) . ' Bild(er) verkleinert; die Sicherungen liegen in <code>uploads/1ab-speed-originals/</code>.</p>'; }
}
