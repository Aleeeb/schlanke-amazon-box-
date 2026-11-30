<aside class="seitenleiste">
	<section class="widget widget-suche"><?php get_search_form(); ?></section>
	<?php dynamic_sidebar( 'seitenleiste' ); ?>
	<?php tierhilfe_dank_karte(); ?>
	<?php if ( ! is_active_sidebar( 'seitenleiste' ) ) : ?>
	<section class="widget"><h2 class="widget-title"><?php echo esc_html( tierhilfe_t( 'cats' ) ); ?></h2><p class="chips">
		<?php foreach ( tierhilfe_kategorien( 10 ) as $c ) { echo '<a href="' . esc_url( get_category_link( $c ) ) . '">' . esc_html( $c->name ) . '</a>'; } ?>
	</p></section>
	<section class="widget"><h2 class="widget-title"><?php echo esc_html( tierhilfe_t( 'recent' ) ); ?></h2><ol class="top-liste">
		<?php foreach ( tierhilfe_neueste( 5 ) as $id ) { echo '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></li>'; } ?>
	</ol></section>
	<?php endif; ?>
	<?php tierhilfe_tipp_des_tages(); ?>
	<?php if ( is_active_sidebar( 'seitenleiste-a' ) ) : ?><div class="slot-a"><?php dynamic_sidebar( 'seitenleiste-a' ); ?></div><?php endif; ?>
	<?php if ( is_active_sidebar( 'seitenleiste-b' ) ) : ?><div class="slot-b"><?php dynamic_sidebar( 'seitenleiste-b' ); ?></div><?php endif; ?>
	<?php if ( is_active_sidebar( 'seitenleiste-fest' ) ) : ?><div class="sticky"><?php dynamic_sidebar( 'seitenleiste-fest' ); ?></div><?php endif; ?>
</aside>
