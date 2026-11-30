<?php get_header(); ?>
<div class="wrap layout mit-seitenleiste">
<?php while ( have_posts() ) : the_post(); ?>
	<article class="inhalt">
		<h1><?php the_title(); ?></h1>
		<?php if ( is_single() ) : ?><p class="meta"><?php echo esc_html( get_the_date() ); ?></p><?php endif; ?>
		<?php the_content(); ?>
		<?php if ( comments_open() || get_comments_number() ) { comments_template(); } ?>
	</article>
<?php endwhile; ?>
	<?php get_sidebar(); ?>
</div>
<?php get_footer();
