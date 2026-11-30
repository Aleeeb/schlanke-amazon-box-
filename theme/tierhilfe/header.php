<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?> id="top">
<?php wp_body_open(); ?>
<?php if ( is_singular( 'post' ) ) : ?><div class="lese-balken" aria-hidden="true"><span class="lese-fuell"></span><svg class="lese-schnecke" viewBox="0 0 32 20"><path d="M2 17h26c2 0 2-3 0-3h-3" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/><circle cx="15" cy="9" r="7" fill="currentColor"/><circle cx="15" cy="9" r="3.4" fill="none" stroke="#fff" stroke-width="1.4"/><path d="M27 14c0-4 1-6 3-8M30 6l1-3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" fill="none"/></svg></div><?php endif; ?>
<a class="skip" href="#inhalt"><?php echo esc_html( tierhilfe_t( 'skip' ) ); ?></a>
<header class="site-header"><div class="wrap">
	<?php if ( has_custom_logo() ) { the_custom_logo(); } else { ?>
		<a class="site-title" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php bloginfo( 'name' ); ?></a>
	<?php } ?>
	<nav class="nav-toggle" aria-label="<?php esc_attr_e( 'Hauptmenü', 'tierhilfe' ); ?>">
		<details><summary><?php echo esc_html( tierhilfe_t( 'menu' ) ); ?></summary>
		<?php wp_nav_menu( array( 'theme_location' => 'haupt', 'container' => false, 'menu_class' => 'menu', 'fallback_cb' => false, 'depth' => 1 ) ); ?>
		</details>
	</nav>
</div></header>
<main id="inhalt">
