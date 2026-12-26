<?php
/**
 * Tierhilfe – Listen: Blog, Archive (Kategorie, Schlagwort, Autor, Datum) und Suche.
 *
 * Aufgabe: Überschrift der Liste, Karten als Raster oder Liste (Customizer > Layout),
 * Seitenzahlen, Seitenleiste nach Einstellung „Archive und Suche“. Leere Liste: Hinweis und Suche.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();
tierhilfe_rahmen_auf();
?>
<div class="th-spalte">
	<header class="th-listenkopf">
		<?php if ( is_search() && '' === trim( get_search_query() ) ) : ?>
			<h1 class="th-titel"><?php echo esc_html__( 'All Posts' ); ?></h1>
		<?php elseif ( is_search() ) : ?>
			<h1 class="th-titel">
				<?php
				/* translators: %s: search term */
				printf( esc_html__( 'Search results for “%s”', 'tierhilfe' ), esc_html( get_search_query() ) );
				?>
			</h1>
		<?php elseif ( is_archive() ) : ?>
			<h1 class="th-titel"><?php echo wp_kses_post( get_the_archive_title() ); ?></h1>
			<?php the_archive_description( '<div class="th-listenkopf__text">', '</div>' ); ?>
		<?php elseif ( is_home() && ! is_front_page() ) : ?>
			<h1 class="th-titel"><?php echo esc_html( get_the_title( (int) get_option( 'page_for_posts' ) ) ); ?></h1>
		<?php else : ?>
			<h1 class="th-titel"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>
		<?php endif; ?>
	</header>

	<?php if ( have_posts() ) : ?>
		<div class="th-karten">
			<?php
			$tierhilfe_nr = 0;
			while ( have_posts() ) :
				the_post();
				get_template_part( 'template-parts/karte', null, array( 'nr' => $tierhilfe_nr++ ) );
			endwhile;
			?>
		</div>
		<?php tierhilfe_seitenzahlen(); ?>
	<?php else : ?>
		<div class="th-leer">
			<p><?php esc_html_e( 'Nothing found. Try another search term.', 'tierhilfe' ); ?></p>
			<?php get_search_form(); ?>
		</div>
	<?php endif; ?>
</div>
<?php
tierhilfe_rahmen_zu();
get_footer();
