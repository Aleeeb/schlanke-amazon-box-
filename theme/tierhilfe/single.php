<?php
/**
 * Tierhilfe – einzelner Beitrag.
 *
 * Aufgabe: Titelbild (abschaltbar) und Titel (das eine H1) mit Datum/Kategorien (abschaltbar), Reihenfolge im Customizer,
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
			<?php tierhilfe_artikel_kopf( true ); ?>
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
