<?php

defined( 'ABSPATH' ) || exit;

/**
 * Weitere eigene Etsy-Shops, nur lesend.
 *
 * Liest ausschliesslich oeffentliche Daten (findShops, findAllActiveListingsByShop,
 * getListingsByListingIds). Etsy verlangt dafuer nur den App-Schluessel, keine eigene
 * OAuth-Verbindung; ist eine vorhanden, wird sie mitgeschickt. MindOfLove laeuft unveraendert ueber MOL_Etsy_Client.
 */
final class MOL_Shops {
	const NAMES_OPTION = 'mindoflove_etsy_extra_shops';
	const DATA_PREFIX  = 'mindoflove_etsy_shop_';
	const LOCK         = 'mindoflove_etsy_shops_lock';
	const DEFAULT_NAMES = 'YouArtNow';

	public function register() {
		add_action( 'admin_post_mol_etsy_sync_shops', array( $this, 'sync_from_admin' ) );
		add_action( MOL_Etsy_Client::CRON_HOOK, array( __CLASS__, 'sync_all' ), 20 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	public function register_settings() {
		register_setting( 'mindoflove_etsy_shops', self::NAMES_OPTION, array( 'sanitize_callback' => array( __CLASS__, 'sanitize_names' ) ) );
	}

	/** Etsy-Shopnamen bestehen nur aus Buchstaben und Ziffern; MindOfLove gehoert nicht in diese Liste. */
	public static function sanitize_names( $value ) {
		$names = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $value ) as $name ) {
			$name = substr( preg_replace( '/[^A-Za-z0-9]/', '', $name ), 0, 40 );
			if ( '' !== $name && 0 !== strcasecmp( $name, 'MindOfLove' ) && ! isset( $names[ strtolower( $name ) ] ) ) { $names[ strtolower( $name ) ] = $name; }
		}
		return implode( "\n", array_slice( $names, 0, 5 ) );
	}

	/** @return array Kuerzel => Shopname */
	public static function names() {
		$names = array();
		foreach ( explode( "\n", self::sanitize_names( get_option( self::NAMES_OPTION, self::DEFAULT_NAMES ) ) ) as $name ) {
			if ( '' !== $name ) { $names[ strtolower( $name ) ] = $name; }
		}
		return $names;
	}

	public static function data( $slug ) {
		$data = get_option( self::DATA_PREFIX . $slug, array() );
		return array_merge( array( 'shop_id' => 0, 'items' => array(), 'total' => 0, 'time' => 0, 'error' => '', 'error_time' => 0 ), is_array( $data ) ? $data : array() );
	}

	public function sync_from_admin() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Du hast keine Berechtigung für diese Aktion.', 'mindoflove-etsy-hub' ), 403 ); }
		check_admin_referer( 'mol_etsy_sync_shops' );
		$ok = self::sync_all();
		wp_safe_redirect( add_query_arg( 'mol_etsy_notice', $ok ? 'shops_complete' : 'shops_failed', admin_url( 'admin.php?page=mindoflove-etsy-hub' ) ) );
		exit;
	}

	/** Jeder Shop fuer sich: Ein Fehler laesst seinen alten Katalog und alle anderen Shops unberuehrt. */
	public static function sync_all() {
		$names = self::names();
		if ( ! $names ) { return true; }
		$credentials = MOL_Etsy_OAuth::get_credentials();
		if ( empty( $credentials['keystring'] ) || empty( $credentials['shared_secret'] ) || get_transient( self::LOCK ) ) { return false; }
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );
		$all_ok = true;
		foreach ( $names as $slug => $name ) {
			$data   = self::data( $slug );
			$result = self::fetch( $name, absint( $data['shop_id'] ), $credentials );
			if ( is_wp_error( $result ) ) {
				$data['error'] = $result->get_error_message();
				$data['error_time'] = time();
				$all_ok = false;
			} else {
				$data = $result + array( 'time' => time(), 'error' => '', 'error_time' => 0 );
			}
			update_option( self::DATA_PREFIX . $slug, $data, false );
		}
		delete_transient( self::LOCK );
		return $all_ok;
	}

	private static function fetch( $name, $shop_id, $credentials ) {
		if ( ! $shop_id ) {
			$found = self::get( '/application/shops?limit=100&shop_name=' . rawurlencode( $name ), $credentials );
			if ( is_wp_error( $found ) ) { return $found; }
			foreach ( isset( $found['results'] ) && is_array( $found['results'] ) ? $found['results'] : array() as $shop ) {
				// findShops sucht unscharf: nur der genau gleiche Name zaehlt.
				if ( ! empty( $shop['shop_id'] ) && ! empty( $shop['shop_name'] ) && 0 === strcasecmp( $shop['shop_name'], $name ) ) { $shop_id = absint( $shop['shop_id'] ); break; }
			}
			if ( ! $shop_id ) { return new WP_Error( 'mol_shop_missing', sprintf( __( 'Etsy kennt keinen Shop mit dem Namen %s.', 'mindoflove-etsy-hub' ), $name ) ); }
		}

		$listings = array();
		$offset   = 0;
		$total    = 0;
		do {
			$page = self::get( '/application/shops/' . $shop_id . '/listings/active?limit=100&offset=' . $offset, $credentials );
			// Nur die ersten 100 sind besser als gar keine, falls Etsy das Weiterblaettern ablehnt.
			if ( is_wp_error( $page ) && $listings && false !== strpos( $page->get_error_message(), 'HTTP 400' ) ) { break; }
			if ( is_wp_error( $page ) ) { return $page; }
			if ( ! isset( $page['results'] ) || ! is_array( $page['results'] ) ) { return new WP_Error( 'mol_shop_data', __( 'Die Etsy-Antwort enthält keine Angebotsliste.', 'mindoflove-etsy-hub' ) ); }
			foreach ( $page['results'] as $listing ) {
				if ( ! empty( $listing['listing_id'] ) && ! empty( $listing['url'] ) ) { $listings[ absint( $listing['listing_id'] ) ] = $listing; }
			}
			$total = isset( $page['count'] ) ? absint( $page['count'] ) : $total;
			$offset += 100;
		} while ( 100 === count( $page['results'] ) && $offset < 2000 );
		// Lehnt Etsy das Blaettern ab, liefern andere Sortierungen weitere Angebote (je hoechstens 100).
		foreach ( array( 'sort_on=created&sort_order=asc', 'sort_on=price&sort_order=asc', 'sort_on=price&sort_order=desc' ) as $sort ) {
			if ( ! $listings || count( $listings ) >= $total ) { break; }
			$page = self::get( '/application/shops/' . $shop_id . '/listings/active?limit=100&offset=0&' . $sort, $credentials );
			if ( is_wp_error( $page ) || empty( $page['results'] ) || ! is_array( $page['results'] ) ) { break; }
			foreach ( $page['results'] as $listing ) {
				if ( ! empty( $listing['listing_id'] ) && ! empty( $listing['url'] ) ) { $listings += array( absint( $listing['listing_id'] ) => $listing ); }
			}
		}
		if ( ! $listings ) { return new WP_Error( 'mol_shop_empty', __( 'Etsy hat keine aktiven Angebote geliefert. Der bisherige Katalog bleibt unverändert.', 'mindoflove-etsy-hub' ) ); }

		// Die oeffentliche Liste enthaelt keine Bilder; die kommen gesammelt fuer je 100 Angebote.
		foreach ( array_chunk( array_keys( $listings ), 100 ) as $ids ) {
			$batch = self::get( '/application/listings/batch?includes=Images&listing_ids=' . implode( ',', $ids ), $credentials );
			if ( is_wp_error( $batch ) ) { return $batch; }
			foreach ( isset( $batch['results'] ) && is_array( $batch['results'] ) ? $batch['results'] : array() as $row ) {
				$id = isset( $row['listing_id'] ) ? absint( $row['listing_id'] ) : 0;
				if ( isset( $listings[ $id ] ) && ! empty( $row['images'] ) && is_array( $row['images'] ) ) { $listings[ $id ]['images'] = $row['images']; }
			}
		}

		$items = array();
		foreach ( $listings as $id => $listing ) {
			$images = isset( $listing['images'] ) ? array_filter( $listing['images'], 'is_array' ) : array();
			usort( $images, static function( $a, $b ) { return ( isset( $a['rank'] ) ? (int) $a['rank'] : 99 ) <=> ( isset( $b['rank'] ) ? (int) $b['rank'] : 99 ); } );
			$image = $images ? ( ! empty( $images[0]['url_570xN'] ) ? $images[0]['url_570xN'] : ( isset( $images[0]['url_fullxfull'] ) ? $images[0]['url_fullxfull'] : '' ) ) : '';
			if ( ! $image ) { continue; }
			$items[] = array(
				'listing_id' => $id,
				// Etsy liefert Titel mit HTML-Kuerzeln wie &#39; – sonst stuenden sie sichtbar auf der Karte.
				'title'      => sanitize_text_field( html_entity_decode( isset( $listing['title'] ) ? $listing['title'] : '', ENT_QUOTES, 'UTF-8' ) ),
				'url'        => esc_url_raw( $listing['url'] ),
				'image'      => esc_url_raw( $image ),
				'price'      => MOL_Etsy_Client::format_money( isset( $listing['price'] ) ? $listing['price'] : array() ),
			);
		}
		if ( ! $items ) { return new WP_Error( 'mol_shop_images', __( 'Etsy hat keine Produktbilder geliefert. Der bisherige Katalog bleibt unverändert.', 'mindoflove-etsy-hub' ) ); }
		return array( 'shop_id' => $shop_id, 'items' => $items, 'total' => max( $total, count( $listings ) ) );
	}

	private static function get( $path, $credentials ) {
		$headers = array( 'x-api-key' => $credentials['keystring'] . ':' . $credentials['shared_secret'] );
		// Ohne Anmeldung begrenzt Etsy das Blaettern in grossen Shops. Eine bestehende Verbindung wird deshalb
		// mitgeschickt (weiterhin nur GET auf oeffentliche Angebote).
		$token = MOL_Etsy_OAuth::get_token();
		if ( ! empty( $token['access_token'] ) ) { $headers['Authorization'] = 'Bearer ' . $token['access_token']; }
		$response = wp_remote_get( 'https://api.etsy.com/v3' . $path, array( 'timeout' => 20, 'headers' => $headers ) );
		if ( is_wp_error( $response ) ) { return new WP_Error( 'mol_etsy_network', sanitize_text_field( $response->get_error_message() ) ); }
		$status = absint( wp_remote_retrieve_response_code( $response ) );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status || ! is_array( $data ) ) {
			$reason = is_array( $data ) && ! empty( $data['error'] ) && is_string( $data['error'] ) ? ' ' . sanitize_text_field( $data['error'] ) : '';
			return new WP_Error( 'mol_etsy_request_failed', sprintf( __( 'Etsy-Daten konnten nicht gelesen werden (HTTP %d).', 'mindoflove-etsy-hub' ), $status ) . $reason );
		}
		return $data;
	}

	/** Ausgabe fuer [mindoflove_catalog shop="youartnow"]; gleiche Karten wie MindOfLove. */
	public static function render( $slug, $attributes ) {
		$names = self::names();
		if ( ! isset( $names[ $slug ] ) ) { return ''; }
		$data  = self::data( $slug );
		$items = array_slice( $data['items'], 0, max( 1, absint( $attributes['limit'] ) ) );
		$fresh = time() - absint( $data['time'] ) <= MOL_Catalog::MAX_PRICE_AGE;
		$prices = $fresh && '0' !== (string) $attributes['price'];
		wp_enqueue_style( 'mindoflove-etsy-hub' );
		ob_start();
		?>
		<section class="mol-catalog mol-catalog--<?php echo esc_attr( $slug ); ?>" aria-label="<?php echo esc_attr( $attributes['title'] ? $attributes['title'] : $names[ $slug ] ); ?>">
			<?php if ( $attributes['title'] || $attributes['text'] ) : ?>
			<header class="mol-catalog__header">
				<?php if ( $attributes['eyebrow'] ) : ?><p class="mol-catalog__eyebrow"><?php echo esc_html( $attributes['eyebrow'] ); ?></p><?php endif; ?>
				<?php if ( $attributes['title'] ) : ?><h2><?php echo esc_html( $attributes['title'] ); ?></h2><?php endif; ?>
				<?php if ( $attributes['text'] ) : ?><p><?php echo esc_html( $attributes['text'] ); ?></p><?php endif; ?>
			</header>
			<?php endif; ?>
			<?php if ( ! $items ) : ?>
				<p class="mol-catalog__empty"><?php esc_html_e( 'Die Werke findest Du direkt im Shop bei Etsy:', 'mindoflove-etsy-hub' ); ?> <a href="<?php echo esc_url( 'https://www.etsy.com/shop/' . $names[ $slug ] ); ?>" rel="noopener sponsored" target="_blank"><?php echo esc_html( $names[ $slug ] ); ?></a></p>
			<?php else : ?>
				<div class="mol-catalog__grid">
					<?php foreach ( $items as $item ) : ?>
					<article class="mol-card">
						<a class="mol-bildlink" href="<?php echo esc_url( $item['url'] ); ?>" rel="noopener sponsored" target="_blank" tabindex="-1" aria-hidden="true"><img class="mol-card__image" src="<?php echo esc_url( $item['image'] ); ?>" alt="" width="570" height="570" loading="lazy" decoding="async" /></a>
						<div class="mol-card__body">
							<p class="mol-card__title"><?php echo esc_html( $item['title'] ); ?></p>
							<?php if ( $prices && $item['price'] ) : ?><p class="mol-card__price"><?php echo esc_html( $item['price'] ); ?></p><?php endif; ?>
							<a class="mol-card__link" href="<?php echo esc_url( $item['url'] ); ?>" rel="noopener sponsored" target="_blank" aria-label="<?php echo esc_attr( sprintf( __( '%s bei Etsy ansehen', 'mindoflove-etsy-hub' ), $item['title'] ) ); ?>"><?php echo esc_html( $prices ? __( 'Bei Etsy ansehen', 'mindoflove-etsy-hub' ) : __( 'Preis bei Etsy ansehen', 'mindoflove-etsy-hub' ) ); ?></a>
						</div>
					</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
		return ob_get_clean();
	}

	public static function render_admin( $has_credentials ) {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<h2><?php esc_html_e( 'Weitere eigene Etsy-Shops (nur lesen)', 'mindoflove-etsy-hub' ); ?></h2>
		<p><?php esc_html_e( 'Zeigt öffentliche Angebote weiterer Shops. Dafür genügen die oben gespeicherten Zugangsdaten, eine eigene Verbindung ist nicht nötig. An diesen Shops wird nie etwas geändert.', 'mindoflove-etsy-hub' ); ?></p>
		<form action="options.php" method="post">
			<?php settings_fields( 'mindoflove_etsy_shops' ); ?>
			<p><label for="mol_extra_shops"><?php esc_html_e( 'Etsy-Shopnamen, einer je Zeile', 'mindoflove-etsy-hub' ); ?></label><br />
			<textarea id="mol_extra_shops" name="<?php echo esc_attr( self::NAMES_OPTION ); ?>" rows="3" class="regular-text"><?php echo esc_html( implode( "\n", self::names() ) ); ?></textarea></p>
			<?php submit_button( __( 'Shops speichern', 'mindoflove-etsy-hub' ), 'secondary', 'submit', false ); ?>
		</form>
		<ul>
		<?php foreach ( self::names() as $slug => $name ) : $data = self::data( $slug ); ?>
			<li><strong><?php echo esc_html( $name ); ?></strong>: <?php printf( esc_html__( '%1$d von %3$d Angebote, Stand %2$s', 'mindoflove-etsy-hub' ), count( $data['items'] ), $data['time'] ? esc_html( wp_date( $format, absint( $data['time'] ) ) ) : '–', absint( $data['total'] ) ); ?> · <code>[mindoflove_catalog shop="<?php echo esc_html( $slug ); ?>" limit="60"]</code>
			<?php if ( $data['error'] ) : ?><br /><?php printf( esc_html__( 'Letzter Abgleich fehlgeschlagen (%1$s): %2$s', 'mindoflove-etsy-hub' ), esc_html( wp_date( $format, absint( $data['error_time'] ) ) ), esc_html( $data['error'] ) ); ?><?php endif; ?></li>
		<?php endforeach; ?>
		</ul>
		<?php if ( $has_credentials ) : ?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<?php wp_nonce_field( 'mol_etsy_sync_shops' ); ?>
			<input type="hidden" name="action" value="mol_etsy_sync_shops" />
			<?php submit_button( __( 'Weitere Shops jetzt abgleichen (nur lesen)', 'mindoflove-etsy-hub' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php endif;
	}
}
