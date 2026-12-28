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
 * - Bis zu vier MP4-Videos: pro Besuch wird zufällig eines gewählt (möglichst nicht das vom letzten Besuch),
 *   nur dieses lädt. Das Standbild bleibt das von Video 1; das gewählte Video blendet sanft darüber.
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
 * Weitere MP4-Videos für den Zufallswechsel (Customizer: Video 2 bis 4). Pro Besuch wählt js/th-video.js
 * genau eines aus der Liste „Video 1 + weitere“ und lädt nur dieses.
 *
 * @return string[] URLs, ohne Video 1.
 */
function tierhilfe_hero_weitere_videos() {
	if ( ! tierhilfe_wert( 'hero_video_an' ) ) {
		return array();
	}
	$urls = array();
	foreach ( array( 'hero_video_2', 'hero_video_3', 'hero_video_4' ) as $schluessel ) {
		$id  = (int) tierhilfe_wert( $schluessel );
		$url = $id && 'video/mp4' === get_post_mime_type( $id ) ? wp_get_attachment_url( $id ) : '';
		if ( $url ) {
			$urls[] = $url;
		}
	}
	return $urls;
}

/**
 * Kleine Beschriftung im Video (z. B. „Rötelmaus“): der Titel der Videodatei aus der Mediathek, je Video-Adresse.
 * Ohne Titel keine Beschriftung. js/th-video.js blendet sie unten links ein.
 *
 * @return string Fertiges Attribut data-th-namen (escaped) oder leer.
 */
function tierhilfe_hero_namen() {
	$namen = array();
	foreach ( array( 'hero_video', 'hero_video_2', 'hero_video_3', 'hero_video_4', 'hero_video_fuss_a', 'hero_video_fuss_b' ) as $schluessel ) {
		$id    = (int) tierhilfe_wert( $schluessel );
		$url   = $id && 'video/mp4' === get_post_mime_type( $id ) ? wp_get_attachment_url( $id ) : '';
		$titel = $id ? trim( wp_strip_all_tags( get_the_title( $id ) ) ) : '';
		// Dateinamen-artige Titel (z. B. „hero-roetelmaus-v2“) nicht anzeigen.
		if ( $url && '' !== $titel && ! preg_match( '/[-_]|\.mp4$|\d{3,}/i', $titel ) ) {
			$namen[ esc_url_raw( $url ) ] = $titel;
		}
	}
	return $namen ? ' data-th-namen="' . esc_attr( (string) wp_json_encode( $namen ) ) . '"' : '';
}

/**
 * Kleine Handy-Fassungen: liegt neben "name.mp4" eine Datei "name-handy.mp4", nimmt js/th-video.js sie bis 767 px.
 *
 * @return string Fertiges Attribut data-th-handy (escaped) oder leer.
 */
function tierhilfe_hero_handy() {
	$liste = array();
	foreach ( array( 'hero_video', 'hero_video_2', 'hero_video_3', 'hero_video_4', 'hero_video_fuss_a', 'hero_video_fuss_b' ) as $schluessel ) {
		$id    = (int) tierhilfe_wert( $schluessel );
		$datei = $id ? (string) get_attached_file( $id ) : '';
		$klein = preg_replace( '/(-\d+)?\.mp4$/i', '-handy.mp4', $datei );
		if ( $datei && $klein !== $datei && file_exists( $klein ) ) {
			$url = wp_get_attachment_url( $id );
			$liste[ esc_url_raw( $url ) ] = esc_url_raw( trailingslashit( dirname( $url ) ) . wp_basename( $klein ) );
		}
	}
	return $liste ? ' data-th-handy="' . esc_attr( (string) wp_json_encode( $liste ) ) . '"' : '';
}

/**
 * Soll der Fuß ein Video zeigen? Wenn die Option an ist und es mindestens zwei Videos gibt
 * (oben eins, unten ein anderes). Ohne Video-Kopf nur mit der Option „hero_video_fuss_ueberall“.
 *
 * @return bool
 */
function tierhilfe_fuss_video() {
	if ( ! tierhilfe_wert( 'hero_video_fuss' ) || ( ! tierhilfe_hat_hero() && ! tierhilfe_wert( 'hero_video_fuss_ueberall' ) ) ) {
		return false;
	}
	if ( tierhilfe_fuss_pool() ) {
		return true;
	}
	$videos = tierhilfe_hero_videos();
	return isset( $videos['mp4'] ) && (bool) tierhilfe_hero_weitere_videos();
}

/**
 * Eigene Fuß-Videos (MP4), unabhängig von den Videos im Kopf.
 *
 * @return string[]
 */
function tierhilfe_fuss_pool() {
	$urls = array();
	foreach ( array( 'hero_video_fuss_a', 'hero_video_fuss_b' ) as $schluessel ) {
		$id  = (int) tierhilfe_wert( $schluessel );
		$url = $id && 'video/mp4' === get_post_mime_type( $id ) ? wp_get_attachment_url( $id ) : '';
		if ( $url ) {
			$urls[] = $url;
		}
	}
	return $urls;
}

/**
 * data-Attribute für den Fuß auf Seiten ohne Video-Kopf (sonst liest js/th-video.js sie am Kopf).
 *
 * @return string Fertig escapt.
 */
function tierhilfe_fuss_video_daten() {
	$pool  = array_map( 'esc_url', tierhilfe_fuss_pool() );
	$eigen = $pool ? ' data-th-fuss-videos="' . esc_attr( implode( ' ', $pool ) ) . '"' : '';
	if ( tierhilfe_hat_hero() ) {
		return $eigen;
	}
	$videos = tierhilfe_hero_videos();
	$alle   = $pool ? $pool : array_map( 'esc_url', array_merge( array( $videos['mp4'] ), tierhilfe_hero_weitere_videos() ) );
	$daten  = $eigen . ' data-th-videos="' . esc_attr( implode( ' ', $alle ) ) . '"';
	$daten .= tierhilfe_wert( 'hero_video_fest' ) ? ' data-th-fest="1"' : '';
	$daten .= tierhilfe_wert( 'hero_video_fuss_einmal' ) ? ' data-th-fuss-einmal="1"' : '';
	$daten .= tierhilfe_wert( 'hero_video_fuss_dauer' ) ? ' data-th-fuss-dauer="1"' : '';
	$daten .= ' data-th-video-ab="' . esc_attr( tierhilfe_wert( 'hero_video_handy' ) ? '0' : (string) (int) tierhilfe_wert( 'hero_video_ab' ) ) . '"';
	$daten .= ' data-th-pause="' . esc_attr__( 'Pause video', 'tierhilfe' ) . '" data-th-abspielen="' . esc_attr__( 'Play video', 'tierhilfe' ) . '"';
	$daten .= tierhilfe_hero_namen() . tierhilfe_hero_handy();
	return $daten;
}

/**
 * Video-Skript nur laden, wenn auf dieser Seite ein Video im Kopf oder im Fuß steht.
 */
function tierhilfe_hero_skript() {
	if ( ! tierhilfe_fuss_video() && ( ! tierhilfe_hat_hero() || ! tierhilfe_hero_videos() ) ) {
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
		$weitere = tierhilfe_hero_weitere_videos();
		if ( $weitere && isset( $videos['mp4'] ) ) {
			$daten .= ' data-th-videos="' . esc_attr( implode( ' ', array_map( 'esc_url', array_merge( array( $videos['mp4'] ), $weitere ) ) ) ) . '"';
		}
		$daten .= tierhilfe_wert( 'hero_video_fest' ) ? ' data-th-fest="1"' : '';
		$daten .= tierhilfe_wert( 'hero_video_fuss_einmal' ) ? ' data-th-fuss-einmal="1"' : '';
	$daten .= tierhilfe_wert( 'hero_video_fuss_dauer' ) ? ' data-th-fuss-dauer="1"' : '';
		$daten .= ' data-th-video-ab="' . esc_attr( tierhilfe_wert( 'hero_video_handy' ) ? '0' : (string) (int) tierhilfe_wert( 'hero_video_ab' ) ) . '"';
		$daten .= ' data-th-pause="' . esc_attr__( 'Pause video', 'tierhilfe' ) . '" data-th-abspielen="' . esc_attr__( 'Play video', 'tierhilfe' ) . '"';
		$daten .= tierhilfe_hero_namen() . tierhilfe_hero_handy();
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
	if ( is_front_page() ) {
		echo '<span class="th-lichtwelle" aria-hidden="true"></span><span class="th-lichtwelle th-lichtwelle--echo" aria-hidden="true"></span>';
	}
	echo '</section>';
}
