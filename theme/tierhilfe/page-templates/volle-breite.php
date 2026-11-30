<?php
/**
 * Template Name: Volle Breite (ohne Seitenleiste)
 * Template Post Type: page, post
 *
 * Tierhilfe – Seite ohne Seitenleiste. Text bleibt in der Lesespalte, breite Blöcke nutzen die ganze Breite.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();
?>
<div class="th-rahmen th-breit">
	<div class="th-spalte">
		<?php get_template_part( 'template-parts/seite' ); ?>
	</div>
</div>
<?php
get_footer();
