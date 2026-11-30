<?php
// Richtet die Test-Seite ein: Theme, Plugin, Beitrag, Zusätzliches CSS. Aufruf: php setup.php <wp-pfad> [optionen-json] [weiteres-plugin]
$_SERVER['HTTP_HOST'] = '127.0.0.1:8899'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
switch_theme( 'gp-test' );
$act = array( '1ab-speed/1ab-speed.php' );
if ( ! empty( $argv[3] ) ) { $act[] = $argv[3]; }
update_option( 'active_plugins', $act );
$u = get_template_directory_uri() . '/img/hero.jpg';
$content = '<p>Einleitung</p>'
	. '<p><img src="' . $u . '" width="1200" height="500" alt="Hauptbild"></p>'
	. '<p><iframe width="560" height="315" src="https://www.youtube.com/embed/abcdefghijk" title="Testvideo"></iframe></p>'
	. str_repeat( '<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit. Viel Text, damit die Seite lang wird.</p>', 40 )
	. '<p><img src="' . $u . '" width="600" height="250" alt="zweites"></p>'
	. '<div class="hero-bg" style="background-image:url(' . $u . ')">Hintergrund</div>'
	. '<p><iframe src="https://www.openstreetmap.org/export/embed.html" width="400" height="300"></iframe></p>'
	. '<video autoplay muted loop playsinline width="320" height="180"><source src="/wp-content/themes/gp-test/img/none.mp4" type="video/mp4"></video>'
	. "\n\n" . file_get_contents( __DIR__ . '/js-snippet.html' ) . "\n\n"
	. '<p><img class="no-lazy" src="' . $u . '" width="100" height="40" alt="ausgeschlossen"></p>';
$content = "<!-- wp:html -->\n" . $content . "\n<!-- /wp:html -->";
kses_remove_filters();
$id = wp_insert_post( wp_slash( array( 'post_title' => 'Testbeitrag', 'post_content' => $content, 'post_status' => 'publish', 'post_name' => 'testbeitrag', 'ID' => (int) get_option( 'abspeed_test_post' ) ) ) );
update_option( 'abspeed_test_post', $id );
wp_update_custom_css_post( str_repeat( '.custom-rule{color:#c00}', 140 ) . '.logo-bg{background:url(/wp-content/themes/gp-test/img/logo.png)}' );
update_option( 'widget_text', array( 2 => array( 'title' => 'Widget', 'text' => '<img src="' . $u . '" width="300" height="125" alt="widget">' ), '_multiwidget' => 1 ) );
update_option( 'sidebars_widgets', array( 'side' => array( 'text-2' ), 'array_version' => 3 ) );
if ( ! function_exists( 'abspeed_defaults' ) ) { require_once WP_PLUGIN_DIR . '/1ab-speed/1ab-speed.php'; }
$o = ! empty( $argv[2] ) ? json_decode( $argv[2], true ) : array();
update_option( 'abspeed_options', array_merge( abspeed_defaults(), (array) $o ) );
update_option( 'permalink_structure', '/%postname%/' );
flush_rewrite_rules();
echo 'Beitrag ' . $id . ' ' . get_permalink( $id ) . "\n";
