<?php
/**
 * Plugin Name: MindOfLove Etsy Hub
 * Description: Displays a curated MindOfLove catalogue on hilftachtsam.de and prepares a private Etsy management area.
 * Version: 0.3.2
 * Author: Alexander Böckmann
 * Text Domain: mindoflove-etsy-hub
 */

defined( 'ABSPATH' ) || exit;

define( 'MINDOFLOVE_ETSY_HUB_VERSION', '0.3.2' );
define( 'MINDOFLOVE_ETSY_HUB_FILE', __FILE__ );
define( 'MINDOFLOVE_ETSY_HUB_DIR', plugin_dir_path( __FILE__ ) );
define( 'MINDOFLOVE_ETSY_HUB_URL', plugin_dir_url( __FILE__ ) );

require_once MINDOFLOVE_ETSY_HUB_DIR . 'includes/class-mol-catalog.php';
require_once MINDOFLOVE_ETSY_HUB_DIR . 'includes/class-mol-admin.php';
require_once MINDOFLOVE_ETSY_HUB_DIR . 'includes/class-mol-etsy-oauth.php';
require_once MINDOFLOVE_ETSY_HUB_DIR . 'includes/class-mol-etsy-client.php';
require_once MINDOFLOVE_ETSY_HUB_DIR . 'includes/class-mol-editor.php';
require_once MINDOFLOVE_ETSY_HUB_DIR . 'includes/class-mol-shops.php';

final class MindOfLove_Etsy_Hub {

	public function boot() {
		add_action( 'init', array( $this, 'register_assets' ) );
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'admin_notices', array( $this, 'show_connection_notice' ) );

		( new MOL_Catalog() )->register();
		( new MOL_Etsy_OAuth() )->register();
		( new MOL_Etsy_Client() )->register();
		( new MOL_Admin() )->register();
		( new MOL_Editor() )->register();
		( new MOL_Shops() )->register();
	}

	public function register_assets() {
		wp_register_style(
			'mindoflove-etsy-hub',
			MINDOFLOVE_ETSY_HUB_URL . 'assets/catalog.css',
			array(),
			MINDOFLOVE_ETSY_HUB_VERSION
		);
	}

	public function register_shortcode() {
		add_shortcode( 'mindoflove_catalog', array( 'MOL_Catalog', 'render_shortcode' ) );
	}

	public function show_connection_notice() {
		// Zuerst die Seite pruefen: Sonst wuerde das Token auf jeder Admin-Seite gelesen.
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( $screen->id, 'mindoflove' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) || MOL_Etsy_OAuth::is_connected() ) {
			return;
		}

		echo '<div class="notice notice-info"><p>';
		echo esc_html__( 'Der Etsy-Zugang ist noch nicht verbunden. Der Katalog bleibt bis zur sicheren OAuth-Einrichtung im Vorschau-Modus.', 'mindoflove-etsy-hub' );
		echo '</p></div>';
	}
}

function mindoflove_etsy_hub() {
	static $plugin = null;
	if ( null === $plugin ) {
		$plugin = new MindOfLove_Etsy_Hub();
	}
	return $plugin;
}

mindoflove_etsy_hub()->boot();

register_deactivation_hook( __FILE__, array( 'MOL_Etsy_Client', 'unschedule' ) );
