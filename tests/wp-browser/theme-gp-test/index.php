<!doctype html><html <?php language_attributes(); ?>><head><meta charset="utf-8"><?php wp_head(); ?></head><body <?php body_class(); ?>>
<header class="site-header"><img src="<?php echo get_template_directory_uri(); ?>/img/logo.png" width="200" height="60" alt="Logo"></header>
<main id="main" class="site-main">
<?php while ( have_posts() ) : the_post(); ?><article><h1><?php the_title(); ?></h1><?php the_post_thumbnail(); ?><?php the_content(); ?></article><?php endwhile; ?>
<div class="related"><img src="<?php echo get_template_directory_uri(); ?>/img/hero.jpg" width="300" height="125" alt="aehnlich"></div>
<?php if ( is_active_sidebar( 'side' ) ) { dynamic_sidebar( 'side' ); } ?>
<?php comments_template(); ?>
<div class="footer-bg"></div>
</main><?php wp_footer(); ?></body></html>
