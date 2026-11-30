<?php
/**
 * Tierhilfe – Hero der Theme-Startseite.
 *
 * Aufgabe: großes Titelbild (oder Farbverlauf in der Leitfarbe), H1, Text, bis zu 2 Knöpfe, Wellenkante.
 * Video: Erst steht das Standbild (schnell, gutes LCP). js/th-start.js lädt das Video nach dem Seitenaufbau,
 * nur ab der eingestellten Bildschirmbreite, nie bei Datensparmodus oder „Bewegung reduzieren“, mit Pause-Knopf.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$tierhilfe_bild     = (int) tierhilfe_wert( 'hero_bild' );
$tierhilfe_video    = tierhilfe_wert( 'hero_video_an' ) ? (int) tierhilfe_wert( 'hero_video' ) : 0;
$tierhilfe_vurl     = $tierhilfe_video ? wp_get_attachment_url( $tierhilfe_video ) : '';
$tierhilfe_vtyp     = $tierhilfe_video ? get_post_mime_type( $tierhilfe_video ) : '';
$tierhilfe_hat_bild = $tierhilfe_bild && wp_attachment_is_image( $tierhilfe_bild );
$tierhilfe_klassen  = 'th-hero' . ( $tierhilfe_hat_bild || $tierhilfe_vurl ? ' th-hero--bild' : '' );
$tierhilfe_knoepfe  = array(
	array( tierhilfe_text( 'hero_knopf1_text' ), tierhilfe_wert( 'hero_knopf1_url' ), 'th-knopf th-knopf--akzent' ),
	array( tierhilfe_text( 'hero_knopf2_text' ), tierhilfe_wert( 'hero_knopf2_url' ), 'th-knopf th-knopf--hell' ),
);
?>
<section class="<?php echo esc_attr( $tierhilfe_klassen ); ?>"
	<?php if ( $tierhilfe_vurl && in_array( $tierhilfe_vtyp, array( 'video/mp4', 'video/webm' ), true ) ) : ?>
		data-th-video="<?php echo esc_url( $tierhilfe_vurl ); ?>"
		data-th-video-typ="<?php echo esc_attr( $tierhilfe_vtyp ); ?>"
		data-th-video-ab="<?php echo esc_attr( (string) (int) tierhilfe_wert( 'hero_video_ab' ) ); ?>"
		data-th-pause="<?php esc_attr_e( 'Pause video', 'tierhilfe' ); ?>"
		data-th-abspielen="<?php esc_attr_e( 'Play video', 'tierhilfe' ); ?>"
	<?php endif; ?>
>
	<?php
	if ( $tierhilfe_hat_bild ) {
		echo wp_get_attachment_image(
			$tierhilfe_bild,
			'full',
			false,
			array(
				'class'         => 'th-hero__bild',
				'alt'           => '',
				'loading'       => 'eager',
				'fetchpriority' => 'high',
				'sizes'         => '100vw',
				'decoding'      => 'async',
			)
		);
	}
	?>
	<div class="th-hero__innen th-breit">
		<h1 class="th-hero__titel"><?php echo esc_html( tierhilfe_text( 'hero_titel', get_bloginfo( 'name' ) ) ); ?></h1>
		<?php $tierhilfe_hero_text = tierhilfe_text( 'hero_text', get_bloginfo( 'description' ) ); ?>
		<?php if ( '' !== $tierhilfe_hero_text ) : ?>
			<p class="th-hero__text"><?php echo esc_html( $tierhilfe_hero_text ); ?></p>
		<?php endif; ?>
		<div class="th-hero__knoepfe">
			<?php foreach ( $tierhilfe_knoepfe as $tierhilfe_knopf ) : ?>
				<?php if ( '' !== $tierhilfe_knopf[0] && '' !== $tierhilfe_knopf[1] ) : ?>
					<a class="<?php echo esc_attr( $tierhilfe_knopf[2] ); ?>" href="<?php echo esc_url( $tierhilfe_knopf[1] ); ?>"><?php echo esc_html( $tierhilfe_knopf[0] ); ?></a>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
	</div>
	<?php tierhilfe_welle( 'th-welle--hero' ); ?>
</section>
