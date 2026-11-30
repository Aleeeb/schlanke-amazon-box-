<?php
add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'generate-style', get_stylesheet_uri(), array(), '1.0' );
	$css = '.site-header{background:#234;color:#fff;padding:10px}.site-main{max-width:900px;margin:0 auto;padding:20px}.widget{border:1px solid #ccc;padding:10px;margin:10px}.hero-bg{height:200px;background-size:cover}.footer-bg{height:150px;background-size:cover;background-image:url(' . get_template_directory_uri() . '/img/hero.jpg)}';
	wp_add_inline_style( 'generate-style', $css . str_repeat( '.gp-unused-rule{color:#123456}', 120 ) );
	wp_enqueue_script( 'jquery' );
	wp_enqueue_style( 'vgw-metis-sidebar', get_template_directory_uri() . '/vgw-metis-sidebar.css', array(), '1' ); // nachgebaut wie VG-Wort METIS
	wp_add_inline_script( 'jquery', 'window.jqOk = typeof jQuery === "function";' );
} );
/* Sparkling-artig: rohes <style> ohne ID im Kopf */
add_action( 'wp_head', function () { echo '<style type="text/css">' . str_repeat( '.sparkling-like{margin:1px}', 200 ) . '</style>' . "\n"; } );
add_action( 'widgets_init', function () { register_sidebar( array( 'id' => 'side', 'name' => 'Seite' ) ); } );
