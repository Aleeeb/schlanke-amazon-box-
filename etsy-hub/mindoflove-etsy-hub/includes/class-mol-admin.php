<?php

defined( 'ABSPATH' ) || exit;

final class MOL_Admin {

	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	public function add_menu() {
		add_menu_page(
			__( 'MindOfLove', 'mindoflove-etsy-hub' ),
			__( 'MindOfLove', 'mindoflove-etsy-hub' ),
			'manage_options',
			'mindoflove-etsy-hub',
			array( $this, 'render_page' ),
			'dashicons-art',
			58
		);
	}

	public function register_settings() {
		register_setting(
			'mindoflove_etsy_hub',
			'mindoflove_etsy_shop_url',
			array( 'sanitize_callback' => 'esc_url_raw' )
		);
	}

	public function render_page() {
		$items       = MOL_Catalog::get_items();
		$credentials = MOL_Etsy_OAuth::get_credentials();
		$notice      = isset( $_GET['mol_etsy_notice'] ) ? sanitize_key( wp_unslash( $_GET['mol_etsy_notice'] ) ) : '';
		$write_access = MOL_Etsy_OAuth::has_write_access();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'MindOfLove Etsy Hub', 'mindoflove-etsy-hub' ); ?></h1>
			<p><?php esc_html_e( 'Öffentlicher Katalog und sichere Basis für die Etsy-Anbindung.', 'mindoflove-etsy-hub' ); ?></p>
			<?php $this->render_notice( $notice ); ?>

			<form action="options.php" method="post">
				<?php settings_fields( 'mindoflove_etsy_hub' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mindoflove_etsy_shop_url"><?php esc_html_e( 'MindOfLove-Shop-URL', 'mindoflove-etsy-hub' ); ?></label></th>
						<td><input class="regular-text" type="url" id="mindoflove_etsy_shop_url" name="mindoflove_etsy_shop_url" value="<?php echo esc_attr( get_option( 'mindoflove_etsy_shop_url', '' ) ); ?>" placeholder="https://www.etsy.com/shop/MindOfLove" /></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Katalogstatus', 'mindoflove-etsy-hub' ); ?></h2>
			<p><?php printf( esc_html__( '%d Produkte im lokalen Katalog-Cache.', 'mindoflove-etsy-hub' ), count( $items ) ); ?></p>

			<h2><?php esc_html_e( 'Etsy-Verbindung', 'mindoflove-etsy-hub' ); ?></h2>
			<p><?php esc_html_e( 'Die Verbindung kann Angebote, Bilder und Shop-Einstellungen lesen und – erst nach ausdrücklicher Bestätigung einer einzelnen Änderung – bei Etsy aktualisieren.', 'mindoflove-etsy-hub' ); ?></p>
			<p><strong><?php echo MOL_Etsy_OAuth::is_connected() ? ( $write_access ? esc_html__( 'Verbunden – Schreibrechte bestätigt.', 'mindoflove-etsy-hub' ) : esc_html__( 'Verbunden – bitte Schreibrechte bei Etsy erneut bestätigen.', 'mindoflove-etsy-hub' ) ) : esc_html__( 'Noch nicht verbunden.', 'mindoflove-etsy-hub' ); ?></strong></p>
			<p><code><?php echo esc_html( MOL_Etsy_OAuth::callback_url() ); ?></code></p>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<?php wp_nonce_field( 'mol_etsy_save_credentials' ); ?>
				<input type="hidden" name="action" value="mol_etsy_save_credentials" />
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="etsy_keystring"><?php esc_html_e( 'Etsy-Keystring', 'mindoflove-etsy-hub' ); ?></label></th>
						<td><input class="regular-text" type="password" id="etsy_keystring" name="etsy_keystring" autocomplete="off" placeholder="<?php echo ! empty( $credentials['keystring'] ) ? esc_attr__( 'gespeichert', 'mindoflove-etsy-hub' ) : ''; ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="etsy_shared_secret"><?php esc_html_e( 'Etsy Shared Secret', 'mindoflove-etsy-hub' ); ?></label></th>
						<td><input class="regular-text" type="password" id="etsy_shared_secret" name="etsy_shared_secret" autocomplete="new-password" placeholder="<?php echo ! empty( $credentials['shared_secret'] ) ? esc_attr__( 'gespeichert', 'mindoflove-etsy-hub' ) : ''; ?>" /></td>
					</tr>
				</table>
				<?php submit_button( __( 'Zugangsdaten sicher speichern', 'mindoflove-etsy-hub' ), 'secondary' ); ?>
			</form>

			<?php if ( ! empty( $credentials['keystring'] ) && ! empty( $credentials['shared_secret'] ) && ( ! MOL_Etsy_OAuth::is_connected() || ! $write_access ) ) : ?>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<?php wp_nonce_field( 'mol_etsy_connect' ); ?>
					<input type="hidden" name="action" value="mol_etsy_connect" />
					<?php submit_button( __( 'Bei Etsy verbinden und Schreibrechte bestätigen', 'mindoflove-etsy-hub' ), 'primary', 'submit', false ); ?>
				</form>
			<?php endif; ?>

			<?php if ( MOL_Etsy_OAuth::is_connected() ) : ?>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<?php wp_nonce_field( 'mol_etsy_sync_catalog' ); ?>
					<input type="hidden" name="action" value="mol_etsy_sync_catalog" />
					<?php submit_button( __( 'Aktive Etsy-Angebote synchronisieren (nur lesen)', 'mindoflove-etsy-hub' ), 'secondary', 'submit', false ); ?>
				</form>
				<?php $last_sync = absint( get_option( 'mindoflove_etsy_last_sync', 0 ) ); ?>
				<?php if ( $last_sync ) : ?><p><?php printf( esc_html__( 'Letzte Synchronisierung: %s', 'mindoflove-etsy-hub' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last_sync ) ) ); ?></p><?php endif; ?>
				<?php $next_sync = wp_next_scheduled( MOL_Etsy_Client::CRON_HOOK ); ?>
				<?php if ( $next_sync ) : ?><p><?php printf( esc_html__( 'Nächster automatischer Abgleich: %s', 'mindoflove-etsy-hub' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_sync ) ) ); ?></p><?php endif; ?>
				<?php $last_error = get_option( MOL_Etsy_Client::LAST_ERROR, array() ); ?>
				<?php if ( ! empty( $last_error['message'] ) ) : ?><div class="notice notice-error inline"><p><?php printf( esc_html__( 'Letzter Abgleich fehlgeschlagen (%1$s): %2$s', 'mindoflove-etsy-hub' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), absint( $last_error['time'] ) ) ), esc_html( $last_error['message'] ) ); ?></p></div><?php endif; ?>
				<?php if ( $last_sync ) : ?><p><?php printf( esc_html__( 'Dabei wurden %d Galeriebilder in den lokalen Katalog übernommen.', 'mindoflove-etsy-hub' ), absint( get_option( 'mindoflove_etsy_last_sync_image_count', 0 ) ) ); ?></p><?php endif; ?>
			<?php endif; ?>

			<?php MOL_Shops::render_admin( ! empty( $credentials['keystring'] ) && ! empty( $credentials['shared_secret'] ) ); ?>

			<h2><?php esc_html_e( 'Nächste Ausbaustufe', 'mindoflove-etsy-hub' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'OAuth-Zugang sicher auf dem Server verbinden.', 'mindoflove-etsy-hub' ); ?></li>
				<li><?php esc_html_e( 'Aktive Etsy-Angebote lesend synchronisieren.', 'mindoflove-etsy-hub' ); ?></li>
				<li><?php esc_html_e( 'Varianten, Preise und Bildreihenfolge als überprüfbare Vorschläge anzeigen.', 'mindoflove-etsy-hub' ); ?></li>
			</ol>
			<p><code>[mindoflove_catalog]</code></p>
		</div>
		<?php
	}

	private function render_notice( $notice ) {
		$messages = array(
			'credentials_saved'   => array( 'success', __( 'Die Etsy-Zugangsdaten wurden verschlüsselt auf dem Server gespeichert.', 'mindoflove-etsy-hub' ) ),
			'credentials_missing' => array( 'error', __( 'Keystring und Shared Secret werden beide benötigt.', 'mindoflove-etsy-hub' ) ),
			'connected'           => array( 'success', __( 'Etsy ist jetzt verbunden (Lesen und bestätigte Einzeländerungen).', 'mindoflove-etsy-hub' ) ),
			'oauth_failed'        => array( 'error', __( 'Die Etsy-Verbindung konnte nicht bestätigt werden. Bitte Callback-Adresse und Zugangsdaten prüfen.', 'mindoflove-etsy-hub' ) ),
			'no_openssl'          => array( 'error', __( 'Dem Server fehlt OpenSSL. Ohne Verschlüsselung werden keine Zugangsdaten gespeichert.', 'mindoflove-etsy-hub' ) ),
			'sync_complete'       => array( 'success', __( 'Die aktiven Etsy-Angebote wurden lesend in den lokalen Katalog übernommen.', 'mindoflove-etsy-hub' ) ),
			'shops_complete'      => array( 'success', __( 'Die weiteren Shops wurden lesend abgeglichen.', 'mindoflove-etsy-hub' ) ),
			'shops_failed'        => array( 'error', __( 'Mindestens ein weiterer Shop konnte nicht abgeglichen werden. Der Grund steht unten beim Shop.', 'mindoflove-etsy-hub' ) ),
			'sync_not_connected'  => array( 'error', __( 'Bitte zuerst die rein lesende Etsy-Verbindung herstellen.', 'mindoflove-etsy-hub' ) ),
			'sync_failed'         => array( 'error', __( 'Der Etsy-Katalog konnte nicht abgerufen werden. Zugangsdaten und Verbindung bitte prüfen.', 'mindoflove-etsy-hub' ) ),
		);

		if ( isset( $messages[ $notice ] ) ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $messages[ $notice ][0] ), esc_html( $messages[ $notice ][1] ) );
			if ( 'sync_failed' === $notice ) {
				$detail = get_transient( 'mol_etsy_sync_error_' . get_current_user_id() );
				if ( $detail ) { printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $detail ) ); }
			}
		}
	}
}
