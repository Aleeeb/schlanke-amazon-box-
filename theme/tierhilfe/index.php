<?php get_header(); ?>
<div class="wrap layout mit-seitenleiste">
	<div>
	<?php if ( is_archive() || is_search() ) : ?><h1><?php the_archive_title(); ?></h1><?php endif; ?>
	<div class="kacheln">
	<?php while ( have_posts() ) : the_post(); ?>
		<a class="kachel" href="<?php the_permalink(); ?>">
			<?php if ( has_post_thumbnail() ) { the_post_thumbnail( 'medium_large' ); } ?>
			<h2><?php the_title(); ?></h2>
			<span class="meta"><?php echo esc_html( wp_trim_words( get_the_excerpt(), 22 ) ); ?></span>
		</a>
	<?php endwhile; ?>
	</div>
	<?php the_posts_pagination(); ?>
	</div>
	<?php get_sidebar(); ?>
</div>
<?php get_footer();
