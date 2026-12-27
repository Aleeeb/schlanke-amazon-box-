<?php
/**
 * Hochgeladene Bilder warten hier auf die Freigabe durch einen Menschen.
 *
 * Bis dahin liegen sie in der Datenbank, nicht im Upload-Ordner: Sie haben keine öffentliche Adresse.
 * Sehen kann sie nur, wer angemeldet ist und Dateien hochladen darf. Freigegeben wird mit dem Knopf auf der
 * Einstellungsseite oder dadurch, dass ein Mensch den Beitrag mit dem Bild veröffentlicht.
 *
 * @package AB_ANB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AB_ANB_WARTEND_MAX = 30;

/** Vorläufige Adresse eines wartenden Bildes. */
function ab_anb_bild_adresse( $schluessel ) {
	return admin_url( 'admin-post.php?action=ab_anb_bild&b=' . $schluessel );
}

function ab_anb_bild_zeile( $schluessel ) {
	global $wpdb;
	if ( ! is_string( $schluessel ) || 1 !== preg_match( '~^[a-f0-9]{32}$~D', $schluessel ) ) {
		return null;
	}
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ab_anb_t( 'bild' ) . ' WHERE schluessel = %s', $schluessel ), ARRAY_A ); // phpcs:ignore
}

/** Freigeben: in die Mediathek legen. Rückgabe: Medien-ID oder 0. */
function ab_anb_bild_freigeben( $schluessel ) {
	global $wpdb;
	$z = ab_anb_bild_zeile( $schluessel );
	if ( ! $z ) {
		return 0;
	}
	if ( (int) $z['medium'] > 0 ) {
		return (int) $z['medium'];
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( 'abanb' );
	if ( ! $tmp || false === file_put_contents( $tmp, base64_decode( $z['daten'] ) ) ) { // phpcs:ignore
		return 0;
	}
	$id = media_handle_sideload(
		array(
			'name'     => $z['name'],
			'tmp_name' => $tmp,
		),
		0,
		null,
		wp_slash(
			array(
				'post_title'   => $z['titel'],
				'post_excerpt' => $z['quelle'],
				'post_content' => $z['quelle'],
			)
		)
	);
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
		return 0;
	}
	update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $z['alt'] ) );
	// Die Zeile bleibt als Wegweiser (ohne Daten): alte vorläufige Adressen führen damit zum Bild.
	$wpdb->update(
		ab_anb_t( 'bild' ),
		array(
			'medium' => (int) $id,
			'daten'  => '',
		),
		array( 'schluessel' => $schluessel )
	);
	ab_anb_log( 'Bild freigegeben', wp_get_current_user()->user_login, (int) $id );
	return (int) $id;
}

/**
 * Schlüssel der sichtbar eingebundenen Bilder: nur <img src> ohne „hidden“ und „style“.
 * Adressen in Kommentaren, Links oder anderen Attributen geben nichts frei.
 */
function ab_anb_sichtbare_bilder( $text ) {
	$anfang = ab_anb_bild_adresse( '' );
	$l      = array();
	$p      = new WP_HTML_Tag_Processor( $text );
	while ( $p->next_tag( 'img' ) ) {
		$src = $p->get_attribute( 'src' );
		if ( ! is_string( $src ) || null !== $p->get_attribute( 'hidden' ) || null !== $p->get_attribute( 'style' ) ) {
			continue;
		}
		if ( 0 === strpos( $src, $anfang ) && 1 === preg_match( '~^[a-f0-9]{32}$~D', substr( $src, strlen( $anfang ) ) ) ) {
			$l[] = substr( $src, strlen( $anfang ) );
		}
	}
	return array_unique( $l );
}

/** Beim Veröffentlichen: sichtbare Bilder freigeben und ihre Adressen im Text ersetzen. */
function ab_anb_bilder_einsetzen( WP_Post $p ) {
	global $wpdb;
	$text = $p->post_content;
	foreach ( ab_anb_sichtbare_bilder( $text ) as $k ) {
		$id = ab_anb_bild_freigeben( $k );
		if ( $id ) {
			$muster = '~[^"\'\s<>()]*admin-post\.php\?action=ab_anb_bild(?:&amp;|&#038;|&#38;|&)b=' . $k . '~';
			$url    = esc_url_raw( wp_get_attachment_url( $id ) );
			$text   = str_replace( 'wp-image-wartet-' . $k, 'wp-image-' . $id, (string) preg_replace( $muster, $url, $text ) );
		}
	}
	if ( $text !== $p->post_content ) {
		$wpdb->update( $wpdb->posts, array( 'post_content' => $text ), array( 'ID' => $p->ID ) );
		clean_post_cache( $p->ID );
	}
}

/** Vorschau für Angemeldete; freigegebene Bilder leiten zur öffentlichen Adresse weiter. */
function ab_anb_bild_zeigen() {
	$z = ab_anb_bild_zeile( isset( $_GET['b'] ) ? wp_unslash( $_GET['b'] ) : '' ); // phpcs:ignore
	if ( $z && (int) $z['medium'] > 0 && wp_get_attachment_url( (int) $z['medium'] ) ) {
		wp_safe_redirect( wp_get_attachment_url( (int) $z['medium'] ) );
		exit;
	}
	if ( ! $z || '' === $z['daten'] || ! current_user_can( 'upload_files' ) ) {
		status_header( 404 );
		nocache_headers();
		exit;
	}
	$typ = array(
		'jpg'  => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
	);
	$end = pathinfo( $z['name'], PATHINFO_EXTENSION );
	header( 'Content-Type: ' . ( isset( $typ[ $end ] ) ? $typ[ $end ] : 'application/octet-stream' ) );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Cache-Control: private, no-store' );
	echo base64_decode( $z['daten'] ); // phpcs:ignore
	exit;
}
add_action( 'admin_post_ab_anb_bild', 'ab_anb_bild_zeigen' );
add_action( 'admin_post_nopriv_ab_anb_bild', 'ab_anb_bild_zeigen' );
