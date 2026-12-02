<?php
/**
 * Tierhilfe – einzelner Beitrag.
 *
 * Aufgabe: Titel (das eine H1), Datum und Kategorien (abschaltbar), Titelbild (abschaltbar),
 * Inhalt in der Lesespalte (1AB-Karten hängen sich hier selbst ein), Autorenbox,
 * Seiten-Links, Vor/Zurück, Kommentare. Seitenleiste nach Einstellung „Beiträge“.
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
	<?php
	while ( have_posts() ) :
		the_post();
		?>
		<article id="post-<?php the_ID(); ?>" <?php post_class( 'th-artikel' ); ?>>
			<header class="th-artikel__kopf">
				<?php the_title( '<h1 class="th-titel">', '</h1>' ); ?>
				<?php tierhilfe_beitrag_infos(); ?>
			</header>
			<?php if ( tierhilfe_wert( 'beitrag_titelbild' ) && has_post_thumbnail() ) : ?>
				<figure class="th-artikel__bild">
					<?php
					the_post_thumbnail(
						'large',
						array(
							'loading'       => 'eager',
							'fetchpriority' => 'high',
							'sizes'         => '(min-width: 1200px) 800px, 100vw',
						)
					);
					?>
				</figure>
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
			tierhilfe_autorenbox();
			the_post_navigation(
				array(
					'class'              => 'th-weiter',
					'prev_text'          => '<span class="th-weiter__hinweis">' . esc_html__( 'Previous post', 'tierhilfe' ) . '</span> <span class="th-weiter__titel">%title</span>',
					'next_text'          => '<span class="th-weiter__hinweis">' . esc_html__( 'Next post', 'tierhilfe' ) . '</span> <span class="th-weiter__titel">%title</span>',
					'screen_reader_text' => esc_html__( 'More posts', 'tierhilfe' ),
				)
			);
			if ( comments_open() || get_comments_number() ) {
				comments_template();
			}
			?>
		</article>
	<?php endwhile; ?>
</div>
<?php
tierhilfe_rahmen_zu();
get_footer();
