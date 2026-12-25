<?php
/**
 * Template Name: Video header (large header with image or video)
 * Template Post Type: page, post
 *
 * Tierhilfe – Seitenvorlage „Video-Kopf“.
 *
 * Aufgabe: dieselbe Hero-Fläche wie auf der Startseite für jede Seite oder jeden Beitrag.
 * Titel = Titel der Seite, Text = Textauszug (falls eingetragen), Standbild = Beitragsbild
 * (sonst das Hero-Bild aus dem Customizer). Das Video kommt aus dem Customizer
 * (Startseite, Hero und Video). Darunter der Inhalt in voller Breite ohne Seitenleiste.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();
while ( have_posts() ) :
	the_post();
	$tierhilfe_eigenes_bild = (int) get_post_thumbnail_id();
	tierhilfe_hero(
		array(
			'titel'      => get_the_title(),
			'text'       => has_excerpt() ? get_the_excerpt() : '',
			'bild'       => $tierhilfe_eigenes_bild ? $tierhilfe_eigenes_bild : (int) tierhilfe_wert( 'hero_bild' ),
			'handy_bild' => $tierhilfe_eigenes_bild ? 0 : (int) tierhilfe_wert( 'hero_bild_handy' ),
			'knoepfe'    => false,
		)
	);
endwhile;
rewind_posts();
?>
<div class="th-rahmen th-breit">
	<div class="th-spalte">
		<?php get_template_part( 'template-parts/seite', null, array( 'ohne_titel' => true ) ); ?>
		<?php tierhilfe_autorenbox(); ?>
	</div>
</div>
<?php
get_footer();
