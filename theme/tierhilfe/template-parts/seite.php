<?php
/**
 * Tierhilfe – Inhalt einer Seite (für page.php und die Vorlagen „Volle Breite“ und „Video-Kopf“).
 *
 * Aufgabe: Titel (H1; nicht bei „Video-Kopf“, dort steht er im Hero), Inhalt, Seiten-Links, Kommentare.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
while ( have_posts() ) :
	the_post();
	?>
	<article id="post-<?php the_ID(); ?>" <?php post_class( 'th-artikel' ); ?>>
		<?php if ( empty( $args['ohne_titel'] ) ) : ?>
			<header class="th-artikel__kopf">
				<?php the_title( '<h1 class="th-titel">', '</h1>' ); ?>
			</header>
		<?php endif; ?>
		<div class="th-inhalt entry-content">
			<?php
			the_content();
			wp_link_pages(
				array(
					'before' => '<nav class="th-seitenlinks" aria-label="' . esc_attr__( 'Pages', 'tierhilfe' ) . '">',
					'after'  => '</nav>',
				)
			);
			?>
		</div>
		<?php
		if ( comments_open() || get_comments_number() ) {
			comments_template();
		}
		?>
	</article>
	<?php
endwhile;
