<?php
/**
 * Tierhilfe – Hero mit Bild oder Video.
 *
 * Aufgabe: den großen Kopf ausgeben (Theme-Startseite und Seitenvorlage „Video-Kopf“) und das kleine
 * Video-Skript js/th-video.js nur dort einbinden, wo wirklich ein Video läuft.
 *
 * Regeln für das Video (siehe auch js/th-video.js):
 * - Zuerst steht das Standbild (bzw. das Handy-Bild) da: schnell, gutes LCP, kein Springen.
 * - Das Video lädt erst, wenn die Seite fertig ist; nie bei Datensparmodus, langsamer Verbindung
 *   oder „Bewegung reduzieren“; am Handy nur, wenn „Auch am Handy abspielen“ an ist.
 * - Immer stumm, in Schleife, mit Pause-Knopf; hält an, wenn der Hero aus dem Bild scrollt.
 * - WebM (falls eingestellt) zuerst, MP4 als Rückfall.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Videoquellen aus dem Customizer: [ 'webm' => URL, 'mp4' => URL ] (leer, wenn aus oder nichts gewählt).
 *
 * @return array<string,string>
 */
function tierhilfe_hero_videos() {
	if ( ! tierhilfe_wert( 'hero_video_an' ) ) {
		return array();
	}
	$quellen = array();
	foreach ( array( 'hero_video_webm', 'hero_video' ) as $schluessel ) {
		$id  = (int) tierhilfe_wert( $schluessel );
		$typ = $id ? (string) get_post_mime_type( $id ) : '';
		$url = $id ? wp_get_attachment_url( $id ) : '';
		if ( $url && in_array( $typ, array( 'video/mp4', 'video/webm' ), true ) ) {
			$art = 'video/webm' === $typ ? 'webm' : 'mp4';
			if ( ! isset( $quellen[ $art ] ) ) {
				$quellen[ $art ] = $url;
			}
		}
	}
	// WebM zuerst: kleinere Dateien, wer es nicht kann, nimmt MP4.
	return array_merge( array_intersect_key( $quellen, array( 'webm' => 1 ) ), array_intersect_key( $quellen, array( 'mp4' => 1 ) ) );
}

/**
 * Video-Skript nur laden, wenn auf dieser Seite ein Hero mit Video steht.
 */
function tierhilfe_hero_skript() {
	if ( ! tierhilfe_hat_hero() || ! tierhilfe_hero_videos() ) {
		return;
	}
	wp_enqueue_script(
		'tierhilfe-video',
		get_template_directory_uri() . '/js/th-video.js',
		array(),
		tierhilfe_version(),
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}
add_action( 'wp_enqueue_scripts', 'tierhilfe_hero_skript' );

/**
 * Gibt den Hero aus.
 *
 * @param array<string,mixed> $args titel, text, bild (Anhang-ID), handy_bild (Anhang-ID), knoepfe (bool).
 */
function tierhilfe_hero( $args = array() ) {
	$args    = wp_parse_args(
		$args,
		array(
			'titel'      => tierhilfe_text( 'hero_titel', get_bloginfo( 'name' ) ),
			'text'       => tierhilfe_text( 'hero_text', get_bloginfo( 'description' ) ),
			'bild'       => (int) tierhilfe_wert( 'hero_bild' ),
			'handy_bild' => (int) tierhilfe_wert( 'hero_bild_handy' ),
			'knoepfe'    => true,
		)
	);
	$bild    = (int) $args['bild'] && wp_attachment_is_image( (int) $args['bild'] ) ? (int) $args['bild'] : 0;
	$handy   = (int) $args['handy_bild'] && wp_attachment_is_image( (int) $args['handy_bild'] ) ? (int) $args['handy_bild'] : 0;
	$videos  = tierhilfe_hero_videos();
	$klassen = 'th-hero th-hero--' . tierhilfe_wert( 'hero_ausrichtung' ) . ( $bild || $handy || $videos ? ' th-hero--bild' : '' );
	$knoepfe = array();
	if ( $args['knoepfe'] ) {
		$knoepfe = array(
			array( tierhilfe_text( 'hero_knopf1_text' ), tierhilfe_wert( 'hero_knopf1_url' ), 'th-knopf th-knopf--akzent' ),
			array( tierhilfe_text( 'hero_knopf2_text' ), tierhilfe_wert( 'hero_knopf2_url' ), 'th-knopf th-knopf--hell' ),
		);
		$knoepfe = array_filter(
			$knoepfe,
			function ( $knopf ) {
				return '' !== $knopf[0] && '' !== $knopf[1];
			}
		);
	}
	$daten = '';
	if ( $videos ) {
		$daten .= isset( $videos['webm'] ) ? ' data-th-webm="' . esc_url( $videos['webm'] ) . '"' : '';
		$daten .= isset( $videos['mp4'] ) ? ' data-th-video="' . esc_url( $videos['mp4'] ) . '"' : ' data-th-video=""';
		$daten .= ' data-th-video-ab="' . esc_attr( tierhilfe_wert( 'hero_video_handy' ) ? '0' : (string) (int) tierhilfe_wert( 'hero_video_ab' ) ) . '"';
		$daten .= ' data-th-pause="' . esc_attr__( 'Pause video', 'tierhilfe' ) . '" data-th-abspielen="' . esc_attr__( 'Play video', 'tierhilfe' ) . '"';
	}
	$bild_attr = array(
		'class'         => 'th-hero__bild',
		'alt'           => '',
		'loading'       => 'eager',
		'fetchpriority' => 'high',
		'sizes'         => '100vw',
		'decoding'      => 'async',
	);
	echo '<section class="' . esc_attr( $klassen ) . '"' . $daten . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $daten ist oben Teil für Teil escaped.
	if ( $handy ) {
		// Eigenes Bild für Handys: <picture> wählt es bis 767 px Breite, sonst das große Bild.
		$quelle = wp_get_attachment_image_srcset( $handy, 'full' );
		$quelle = $quelle ? $quelle : wp_get_attachment_image_url( $handy, 'full' );
		echo '<picture><source media="(max-width: 767px)" srcset="' . esc_attr( (string) $quelle ) . '" sizes="100vw">';
		echo wp_get_attachment_image( $bild ? $bild : $handy, 'full', false, $bild_attr );
		echo '</picture>';
	} elseif ( $bild ) {
		echo wp_get_attachment_image( $bild, 'full', false, $bild_attr );
	}
	?>
	<div class="th-hero__innen th-breit">
		<h1 class="th-hero__titel"><?php echo esc_html( (string) $args['titel'] ); ?></h1>
		<?php if ( '' !== trim( (string) $args['text'] ) ) : ?>
			<p class="th-hero__text"><?php echo esc_html( (string) $args['text'] ); ?></p>
		<?php endif; ?>
		<?php if ( $knoepfe ) : ?>
			<div class="th-hero__knoepfe">
				<?php foreach ( $knoepfe as $knopf ) : ?>
					<a class="<?php echo esc_attr( $knopf[2] ); ?>" href="<?php echo esc_url( $knopf[1] ); ?>"><?php echo esc_html( $knopf[0] ); ?></a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
	tierhilfe_welle( 'th-welle--hero' );
	echo '</section>';
}
