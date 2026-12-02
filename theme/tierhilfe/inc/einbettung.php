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
			return '<div class="rh-yt" data-id="' . esc_attr( $t[1] ) . '" data-title="' . esc_attr( $titel ) . '">'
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
