<?php
/**
 * Tierhilfe – Seite nicht gefunden.
 *
 * Aufgabe: freundlicher Hinweis, Suche und Link zur Startseite.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();
?>
<div class="th-rahmen th-breit">
	<div class="th-spalte th-leer">
		<h1 class="th-titel"><?php esc_html_e( 'Page not found', 'tierhilfe' ); ?></h1>
		<p><?php esc_html_e( 'This page does not exist (any more). Maybe the search helps.', 'tierhilfe' ); ?></p>
		<?php get_search_form(); ?>
		<p><a class="th-knopf" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Go to the home page', 'tierhilfe' ); ?></a></p>
	</div>
</div>
<?php
get_footer();
