<?php
/**
 * Tierhilfe – Kommentare.
 *
 * Aufgabe: Anzahl, Liste (verschachtelt, mit Antworten), Seitenzahlen, Formular.
 * Akismet und andere Plugins hängen sich wie gewohnt an das Formular.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( post_password_required() ) {
	return;
}
?>
<section id="comments" class="th-kommentare">
	<?php if ( have_comments() ) : ?>
		<h2 class="th-kommentare__titel">
			<?php
			$tierhilfe_zahl = (int) get_comments_number();
			/* translators: %s: number of comments */
			printf( esc_html( _n( '%s comment', '%s comments', $tierhilfe_zahl, 'tierhilfe' ) ), esc_html( number_format_i18n( $tierhilfe_zahl ) ) );
			?>
		</h2>
		<ol class="th-kommentarliste comment-list">
			<?php
			wp_list_comments(
				array(
					'style'       => 'ol',
					'short_ping'  => true,
					'avatar_size' => 48,
				)
			);
			?>
		</ol>
		<?php
		the_comments_pagination(
			array(
				'prev_text' => esc_html__( 'Older comments', 'tierhilfe' ),
				'next_text' => esc_html__( 'Newer comments', 'tierhilfe' ),
			)
		);
		?>
	<?php endif; ?>
	<?php if ( ! comments_open() && get_comments_number() ) : ?>
		<p class="th-kommentare__zu"><?php esc_html_e( 'Comments are closed.', 'tierhilfe' ); ?></p>
	<?php endif; ?>
	<?php
	comment_form(
		array(
			'class_submit'       => 'th-knopf submit',
			'title_reply_before' => '<h2 id="reply-title" class="comment-reply-title">',
			'title_reply_after'  => '</h2>',
		)
	);
	?>
</section>
