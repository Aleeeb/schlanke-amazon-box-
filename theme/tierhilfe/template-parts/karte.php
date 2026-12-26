<?php
/**
 * Tierhilfe – eine Karte in Listen (Bild, Titel, Auszug).
 *
 * Aufgabe: Darstellung eines Beitrags in Archiven, Suche und auf der Theme-Startseite.
 * Die ganze Karte ist über den Titel-Link klickbar (Link-Fläche per CSS gestreckt, kein verschachtelter Link).
 * Argument $args['nr']: Position; die ersten zwei Bilder laden sofort, die übrigen verzögert.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$tierhilfe_nr = isset( $args['nr'] ) ? (int) $args['nr'] : 9;
?>
<article <?php post_class( 'th-karte' ); ?>>
	<?php if ( has_post_thumbnail() ) : ?>
		<div class="th-karte__bild">
			<?php
			the_post_thumbnail(
				'medium_large',
				array(
					'loading' => $tierhilfe_nr < 2 ? 'eager' : 'lazy',
					'sizes'   => '(min-width: 900px) 360px, 100vw',
					'alt'     => '',
				)
			);
			?>
		</div>
	<?php endif; ?>
	<div class="th-karte__text">
		<h2 class="th-karte__titel"><a class="th-karte__link" href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
		<p class="th-karte__auszug"><?php echo esc_html( wp_trim_words( get_the_excerpt(), 24, ' …' ) ); ?></p>
		<span class="th-karte__knopf" aria-hidden="true"><?php esc_html_e( 'Discover now', 'tierhilfe' ); ?></span>
	</div>
</article>
