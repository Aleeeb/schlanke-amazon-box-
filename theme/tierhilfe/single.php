<?php get_header(); ?>
<?php while ( have_posts() ) : the_post(); ?>
<header class="artikel-kopf"><div class="wrap">
	<h1><?php the_title(); ?></h1>
	<p class="meta"><span><?php echo esc_html( get_the_date() ); ?></span><?php the_category( ' · ' ); ?></p>
</div></header>
<div class="wrap layout mit-seitenleiste">
	<article class="inhalt">
		<?php if ( has_post_thumbnail() ) { the_post_thumbnail( 'large', array( 'fetchpriority' => 'high', 'loading' => 'eager' ) ); } ?>
		<?php the_content(); ?>
		<nav class="weiter" aria-label="<?php echo esc_attr( tierhilfe_t( 'more' ) ); ?>">
			<?php previous_post_link( '%link', '<small>&larr;</small>%title' ); next_post_link( '%link', '<small>&rarr;</small>%title' ); ?>
		</nav>
		<?php if ( comments_open() || get_comments_number() ) { comments_template(); } ?>
	</article>
	<?php get_sidebar(); ?>
</div>
<?php endwhile; get_footer();
