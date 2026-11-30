</main>
<footer class="site-footer">
	<svg class="footer__wave" viewBox="0 0 1440 60" preserveAspectRatio="none" aria-hidden="true"><path d="M0 30C240 0 480 60 720 30s480-30 720 0V0H0z"/></svg>
	<div class="wrap">
	<div class="footer-grid">
		<div>
			<p class="footer-brand"><?php bloginfo( 'name' ); ?></p>
			<p><?php bloginfo( 'description' ); ?></p>
			<ul class="badges"><?php foreach ( explode( '|', tierhilfe_t( 'chips' ) ) as $b ) { echo '<li>' . esc_html( $b ) . '</li>'; } ?></ul>
		</div>
		<nav aria-label="<?php echo esc_attr( tierhilfe_t( 'cats' ) ); ?>"><h2><?php echo esc_html( tierhilfe_t( 'cats' ) ); ?></h2>
			<ul class="menu"><?php foreach ( tierhilfe_kategorien( 8 ) as $c ) { echo '<li><a href="' . esc_url( get_category_link( $c ) ) . '">' . esc_html( $c->name ) . '</a></li>'; } ?></ul>
		</nav>
		<nav aria-label="<?php echo esc_attr( tierhilfe_t( 'recent' ) ); ?>"><h2><?php echo esc_html( tierhilfe_t( 'recent' ) ); ?></h2>
			<ul class="menu"><?php foreach ( tierhilfe_neueste( 5 ) as $id ) { echo '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></li>'; } ?></ul>
		</nav>
		<div>
			<h2><?php echo esc_html( tierhilfe_t( 'footer_support' ) ); ?></h2>
			<p><?php echo esc_html( tierhilfe_t( 'footer_note' ) ); ?></p>
			<?php $a = tierhilfe_opt( 'amazon_url', '' ); if ( $a ) { echo '<a class="footer-btn" href="' . esc_url( $a ) . '" target="_blank" rel="noopener nofollow sponsored">' . esc_html( tierhilfe_t( 'amazon' ) ) . '</a>'; } ?>
			<?php if ( is_active_sidebar( 'footer-spalte' ) ) { dynamic_sidebar( 'footer-spalte' ); } ?>
			<h2 style="margin-top:1.2rem"><?php echo esc_html( tierhilfe_t( 'footer_links' ) ); ?></h2>
			<?php wp_nav_menu( array( 'theme_location' => 'footer', 'container' => false, 'menu_class' => 'menu', 'fallback_cb' => false, 'depth' => 1 ) ); ?>
		</div>
	</div>
	<p class="footer-small">&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?> &middot; <a href="#top"><?php echo esc_html( tierhilfe_t( 'top' ) ); ?> &uarr;</a></p>
</div></footer>
<script>(function(){var d=document.querySelector(".nav-toggle details");if(d&&matchMedia("(min-width:701px)").matches)d.open=true})()</script>
<?php wp_footer(); ?>
</body>
</html>
