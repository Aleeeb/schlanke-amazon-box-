<?php if ( post_password_required() ) { return; } ?>
<section id="comments">
<?php if ( have_comments() ) : ?>
	<h2><?php echo esc_html( tierhilfe_t( 'comments' ) ); ?></h2>
	<ol><?php wp_list_comments( array( 'style' => 'ol' ) ); ?></ol>
<?php endif; comment_form(); ?>
</section>
