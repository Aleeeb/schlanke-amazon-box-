<?php
get_header();
$titel = tierhilfe_opt( 'hero_titel', get_bloginfo( 'name' ) );
$titel = preg_replace( '/\*(.+?)\*/', '<em>$1</em>', esc_html( $titel ) );
$chips = explode( '|', tierhilfe_t( 'chips' ) );
$bild  = tierhilfe_opt( 'hero_bild', '' );
?>
<?php $stil = 'mutig' === tierhilfe_opt( 'hero_stil', 'mutig' ) ? ' hero--mutig' : ''; ?>
<section class="hero<?php echo esc_attr( $stil ); ?>">
	<?php if ( $bild ) : ?><img class="hero__bg" src="<?php echo esc_url( $bild ); ?>" alt="" width="1600" height="900" fetchpriority="high" decoding="async"><?php endif; ?>
	<div class="wrap">
		<p class="hero__kicker"><?php echo esc_html( tierhilfe_opt( 'hero_kicker', tierhilfe_t( 'kicker' ) ) ); ?></p>
		<h1><?php echo wp_kses( $titel, array( 'em' => array() ) ); ?></h1>
		<p><?php echo esc_html( tierhilfe_opt( 'hero_text', get_bloginfo( 'description' ) ) ); ?></p>
		<div class="hero__cta"><a class="button" href="<?php echo esc_url( tierhilfe_opt( 'hero_link', '#ratgeber' ) ); ?>"><?php echo esc_html( tierhilfe_opt( 'hero_knopf', tierhilfe_t( 'cta' ) ) ); ?></a></div>
		<ul class="hero__chips"><?php foreach ( $chips as $c ) { echo '<li>' . esc_html( $c ) . '</li>'; } ?></ul>
		<?php if ( $stil ) : ?><svg class="hero__art" viewBox="0 0 200 200" aria-hidden="true"><circle cx="100" cy="100" r="90" fill="rgba(255,255,255,.08)"/><path d="M40 150c0-60 40-100 110-105-6 70-42 108-100 108" fill="#22c58b"/><path d="M40 150l60-60" stroke="#0b3b2c" stroke-width="5" stroke-linecap="round"/><path d="M110 70c20 0 35 15 35 35s-15 35-35 35" fill="none" stroke="#ffd166" stroke-width="6" stroke-linecap="round"/></svg><?php endif; ?>
	</div>
	<svg class="hero__wave" viewBox="0 0 1440 60" preserveAspectRatio="none" aria-hidden="true"><path d="M0 30C240 70 480 0 720 25s480 40 720 5v30H0z"/></svg>
</section>
<div class="wrap layout mit-seitenleiste" id="ratgeber">
	<div>
		<div class="abschnitt" style="padding-top:0"><h2><?php echo esc_html( tierhilfe_t( 'latest' ) ); ?></h2></div>
		<div class="kacheln">
		<?php
		$q = new WP_Query( array( 'posts_per_page' => 6, 'ignore_sticky_posts' => true, 'no_found_rows' => true ) );
		$i = 0;
		while ( $q->have_posts() ) : $q->the_post(); ?>
			<a class="kachel" href="<?php the_permalink(); ?>">
				<?php if ( has_post_thumbnail() ) { the_post_thumbnail( 'medium_large', array( 'loading' => $i++ < 2 ? 'eager' : 'lazy' ) ); } ?>
				<h2><?php the_title(); ?></h2>
				<span class="mehr"><?php echo esc_html( tierhilfe_t( 'more' ) ); ?> &rarr;</span>
			</a>
		<?php endwhile; wp_reset_postdata(); ?>
		</div>
	</div>
	<?php get_sidebar(); ?>
</div>
<?php get_footer();
