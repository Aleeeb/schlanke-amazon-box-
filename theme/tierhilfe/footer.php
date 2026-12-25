<?php
/**
 * Tierhilfe – Fuß jeder Seite.
 *
 * Aufgabe: schließt <main>, zeigt 1–4 Widget-Spalten (footer-1 bis footer-4), das Footer-Menü
 * und die Copyright-Zeile mit automatischem Jahr. Kein Theme-Hinweis.
 * Ersatz ohne Widgets: Seitenname und Untertitel.
 * Video im Fuß (Option „hero_video_fuss“): js/th-video.js legt das Video erst an, wenn der Fuß näherkommt.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$tierhilfe_spalten = (int) tierhilfe_wert( 'fuss_spalten' );
$tierhilfe_aktiv   = false;
for ( $tierhilfe_i = 1; $tierhilfe_i <= $tierhilfe_spalten; $tierhilfe_i++ ) {
	if ( is_active_sidebar( 'footer-' . $tierhilfe_i ) ) {
		$tierhilfe_aktiv = true;
	}
}
?>
</main>
<?php $tierhilfe_fuss_video = tierhilfe_fuss_video(); ?>
<footer class="th-fuss<?php echo $tierhilfe_fuss_video ? ' th-fuss--video' : ''; ?>"<?php echo $tierhilfe_fuss_video ? ' data-th-fuss-video' . tierhilfe_fuss_video_daten() : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teil für Teil escapt. ?>>
	<?php tierhilfe_welle( 'th-welle--fuss' ); ?>
	<div class="th-breit">
		<?php if ( is_active_sidebar( 'footer-karte' ) ) : ?>
			<div class="th-fuss__karte"><?php dynamic_sidebar( 'footer-karte' ); ?></div>
		<?php endif; ?>
		<?php if ( $tierhilfe_aktiv ) : ?>
			<div class="th-fuss__spalten th-fuss__spalten--<?php echo esc_attr( (string) $tierhilfe_spalten ); ?>">
				<?php for ( $tierhilfe_i = 1; $tierhilfe_i <= $tierhilfe_spalten; $tierhilfe_i++ ) : ?>
					<div class="th-fuss__spalte">
						<?php
						if ( is_active_sidebar( 'footer-' . $tierhilfe_i ) ) {
							dynamic_sidebar( 'footer-' . $tierhilfe_i );
						}
						?>
					</div>
				<?php endfor; ?>
			</div>
		<?php else : ?>
			<div class="th-fuss__ersatz">
				<p class="th-fuss__name"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
				<p><?php echo esc_html( get_bloginfo( 'description' ) ); ?></p>
			</div>
		<?php endif; ?>
		<?php $tierhilfe_wunsch = trim( (string) tierhilfe_wert( 'fuss_wunsch' ) ); ?>
		<div class="th-fuss__leiste">
			<?php
			if ( has_nav_menu( 'footer' ) ) {
				wp_nav_menu(
					array(
						'theme_location'       => 'footer',
						'container'            => 'nav',
						'container_class'      => 'th-fuss__nav',
						'container_aria_label' => __( 'Footer menu', 'tierhilfe' ),
						'menu_class'           => 'th-fuss__menue',
						'depth'                => 1,
						'fallback_cb'          => false,
					)
				);
			}
			?>
			<?php if ( '' !== $tierhilfe_wunsch ) : ?>
				<?php $tierhilfe_zeilen = array_map( 'trim', explode( '|', $tierhilfe_wunsch, 2 ) ); ?>
				<p class="th-fuss__wunsch"><?php echo esc_html( $tierhilfe_zeilen[0] ); ?><?php if ( ! empty( $tierhilfe_zeilen[1] ) ) : ?> <strong><?php echo esc_html( $tierhilfe_zeilen[1] ); ?></strong><?php endif; ?></p>
			<?php endif; ?>
			<p class="th-fuss__copyright"><?php tierhilfe_copyright(); ?></p>
		</div>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
