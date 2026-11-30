<?php
// Zusatz für 0.8-Tests: Mediathek-Bilder, Beitrag mit alten Bildern, Admin-Anmeldecookie. Aufruf: php setup08.php <wp-pfad> <befehl> [optionen-json]
// Befehle: medien | cookie | opts | webpbatch
$_SERVER['HTTP_HOST'] = '127.0.0.1:8899'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
$cmd = $argv[2];
if ( $cmd === 'medien' ) {
	// Zwei Fotos hochladen (ohne WebP-Option = alte JPEG-Zwischengrößen)
	$ids = array();
	foreach ( array( 'garten-a', 'garten-b' ) as $i => $n ) {
		$tmp = sys_get_temp_dir() . '/' . $n . '.jpg';
		$im = imagecreatetruecolor( 2400, 1600 );
		for ( $y = 0; $y < 1600; $y += 8 ) { imagefilledrectangle( $im, 0, $y, 2400, $y + 7, imagecolorallocate( $im, ( $y * 7 + $i * 90 ) % 255, ( $y * 3 ) % 255, 120 ) ); }
		for ( $k = 0; $k < 400; $k++ ) { imagefilledellipse( $im, mt_rand( 0, 2400 ), mt_rand( 0, 1600 ), 40, 40, imagecolorallocate( $im, mt_rand( 0, 255 ), mt_rand( 0, 255 ), mt_rand( 0, 255 ) ) ); }
		imagejpeg( $im, $tmp, 90 );
		$id = media_handle_sideload( array( 'name' => $n . '.jpg', 'tmp_name' => $tmp ), 0 );
		$ids[] = is_wp_error( $id ) ? $id->get_error_message() : $id;
	}
	update_option( 'abspeed_test_media', $ids );
	$a = wp_get_attachment_image_src( $ids[0], 'large' );
	$b = wp_get_attachment_url( $ids[1] );
	$post = get_post( (int) get_option( 'abspeed_test_post' ) );
	$c = $post->post_content;
	$c = str_replace( '<!-- /wp:html -->', '<p><img src="' . $a[0] . '" width="' . $a[1] . '" height="' . $a[2] . '" alt="alt-ohne-srcset"></p><p><img src="' . $b . '" alt="original-ohne-masse"></p>' . "\n<!-- /wp:html -->", $c );
	kses_remove_filters();
	wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $c ) ) );
	set_post_thumbnail( $post->ID, $ids[1] );
	echo json_encode( $ids ), "\n";
}
if ( $cmd === 'cookie' ) {
	$exp = time() + DAY_IN_SECONDS;
	echo LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie( 1, $exp, 'logged_in' ) . "\n";
}
if ( $cmd === 'opts' ) {
	$o = json_decode( $argv[3], true );
	update_option( 'abspeed_options', array_merge( abspeed_defaults(), (array) $o ) );
	echo "ok\n";
}
if ( $cmd === 'webpbatch' ) {
	delete_transient( 'abspeed_webp_lock' );
	echo abspeed_webp_batch( 60 ), ' ', json_encode( abspeed_webp_state() ), "\n";
}
if ( $cmd === 'upload-webp' ) {
	$tmp = sys_get_temp_dir() . '/neu-c.jpg';
	$im = imagecreatetruecolor( 3000, 2000 );
	for ( $k = 0; $k < 300; $k++ ) { imagefilledellipse( $im, mt_rand( 0, 3000 ), mt_rand( 0, 2000 ), 60, 60, imagecolorallocate( $im, mt_rand( 0, 255 ), mt_rand( 0, 255 ), mt_rand( 0, 255 ) ) ); }
	imagejpeg( $im, $tmp, 90 );
	$id = media_handle_sideload( array( 'name' => 'neu-c.jpg', 'tmp_name' => $tmp ), 0 );
	$m = wp_get_attachment_metadata( $id );
	echo 'Original ', $m['width'], 'x', $m['height'], ' ', basename( $m['file'] ), ' | Größen: ';
	foreach ( $m['sizes'] as $k => $s ) { echo $k, '=', $s['file'], ' (', $s['mime-type'], ') '; }
	echo "\n";
}
