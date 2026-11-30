<?php
/**
 * Template Name: Blank canvas (header and footer only)
 * Template Post Type: page
 *
 * Tierhilfe – nur Kopf, Inhalt und Fuß. Kein Seitentitel, keine Seitenleiste, keine Kommentare.
 * Für Startseiten mit eigenen Blöcken (fh-/mh-/al-Hero, Kacheln). Das H1 kommt dann aus den Blöcken.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();
while ( have_posts() ) :
	the_post();
	?>
	<div class="th-leinwand th-inhalt entry-content">
		<?php the_content(); ?>
	</div>
	<?php
endwhile;
get_footer();
