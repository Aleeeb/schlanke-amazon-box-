<?php
/**
 * Tierhilfe – YouTube-Videos im Text: Vorschaufläche mit Abspielknopf, das Video lädt erst beim Klick.
 *
 * Aufgabe: Das Markup <div class="rh-yt" data-id="…" data-title="…"><a href="…">…</a></div> wird beim Ausgeben zur
 * Vorschaufläche mit Knopf. Erst der Klick lädt (js/th-youtube.js) das Video im datensparsamen Modus
 * (youtube-nocookie.com) als iFrame auf der Seite – die Leser bleiben auf der Seite, und vorher geht keine Anfrage
 * an YouTube. Ohne Skript bleibt der Link (neues Fenster). Das CSS steht in css/video.css (Baustein „video“).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Vorschaubild eines Videos vom EIGENEN Server (einmalig vom Server geholt, nie vom Browser der Besucher).
 * So geht vor dem Klick keine Anfrage der Besucher an YouTube/Google. Fehlt das Bild, bleibt die Farbfläche.
 *
 * @param string $id YouTube-Video-ID (11 Zeichen).
 * @return string Adresse des Bildes oder leer.
 */
function tierhilfe_video_vorschau( $id ) {
	$up   = wp_upload_dir();
	$dir  = trailingslashit( $up['basedir'] ) . 'rh-yt/';
	$file = $dir . $id . '.jpg';
	$url  = trailingslashit( $up['baseurl'] ) . 'rh-yt/' . $id . '.jpg';
	if ( is_file( $file ) && filesize( $file ) > 2000 ) {
		return $url;
	}
	if ( get_transient( 'th_yt_fehl_' . $id ) || ! wp_mkdir_p( $dir ) ) {
		return '';
	}
	foreach ( array( 'maxresdefault', 'hqdefault' ) as $name ) {
		$r = wp_remote_get( 'https://i.ytimg.com/vi/' . $id . '/' . $name . '.jpg', array( 'timeout' => 6 ) );
		if ( ! is_wp_error( $r ) && 200 === wp_remote_retrieve_response_code( $r ) && 'image/jpeg' === wp_remote_retrieve_header( $r, 'content-type' ) && strlen( wp_remote_retrieve_body( $r ) ) > 2000 ) {
			file_put_contents( $file, wp_remote_retrieve_body( $r ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return $url;
		}
	}
	set_transient( 'th_yt_fehl_' . $id, 1, DAY_IN_SECONDS );
	return '';
}

/**
 * Ersetzt die rh-yt-Platzhalter durch Vorschaufläche und Knopf.
 *
 * @param string $inhalt Inhalt des Beitrags oder der Seite.
 * @return string
 */
function tierhilfe_video_ersetzen( $inhalt ) {
	if ( false === strpos( $inhalt, 'rh-yt' ) ) {
		return $inhalt;
	}
	return preg_replace_callback(
		'#<div class="rh-yt" data-id="([A-Za-z0-9_-]{11})"(?: data-title="([^"]*)")?[^>]*>\s*(<a [^>]*>.*?</a>)\s*</div>#s',
		function ( $t ) {
			$titel = '' !== $t[2] ? wp_specialchars_decode( $t[2], ENT_QUOTES ) : 'YouTube';
			$link  = false === strpos( $t[3], 'target=' ) ? preg_replace( '#^<a #', '<a target="_blank" ', $t[3] ) : $t[3];
			$bild = tierhilfe_video_vorschau( $t[1] );
			return '<div class="rh-yt' . ( '' !== $bild ? ' rh-yt--bild' : '' ) . '" data-id="' . esc_attr( $t[1] ) . '" data-title="' . esc_attr( $titel ) . '">'
				. ( '' !== $bild ? '<img class="rh-yt__vorschau" src="' . esc_url( $bild ) . '" alt="" width="1280" height="720" loading="lazy" decoding="async">' : '' )
				/* translators: %s: video title */
				. '<button type="button" class="rh-yt__knopf" aria-label="' . esc_attr( sprintf( __( 'Play video: %s', 'tierhilfe' ), $titel ) ) . '">'
				. '<span class="rh-yt__play" aria-hidden="true"></span>'
				. '<span class="rh-yt__titel">' . esc_html( $titel ) . '</span>'
				. '<span class="rh-yt__hinweis">' . esc_html__( 'Plays here on the page. Data is sent to YouTube only after you click.', 'tierhilfe' ) . '</span>'
				. '</button><noscript>' . $link . '</noscript></div>';
		},
		$inhalt
	);
}
add_filter( 'the_content', 'tierhilfe_video_ersetzen', 20 );

/**
 * Skript nur dort laden, wo ein Video im Text steht.
 */
function tierhilfe_video_skript() {
	$bausteine = tierhilfe_bausteine();
	if ( empty( $bausteine['video'] ) ) {
		return;
	}
	wp_enqueue_script(
		'tierhilfe-video',
		get_template_directory_uri() . '/js/th-youtube.js',
		array(),
		tierhilfe_version(),
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}
add_action( 'wp_enqueue_scripts', 'tierhilfe_video_skript' );
