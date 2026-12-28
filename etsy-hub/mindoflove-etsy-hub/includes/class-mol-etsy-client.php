<?php

defined( 'ABSPATH' ) || exit;

/** Reads the seller's active Etsy listings into the local WordPress cache. */
final class MOL_Etsy_Client {
	const CRON_HOOK  = 'mol_etsy_cron_sync';
	const LAST_ERROR = 'mindoflove_etsy_last_sync_error';
	const SYNC_LOCK  = 'mindoflove_etsy_sync_lock';

	public function register() {
		// v5 bleibt als Alias fuer noch offene Verwaltungsseiten erhalten.
		add_action( 'admin_post_mol_etsy_sync_catalog', array( $this, 'sync_catalog' ) );
		add_action( 'admin_post_mol_etsy_sync_catalog_v5', array( $this, 'sync_catalog' ) );
		add_action( self::CRON_HOOK, array( $this, 'cron_sync' ) );
		add_action( 'admin_init', array( $this, 'schedule' ) );
		add_filter( 'cron_schedules', array( $this, 'add_interval' ) );
	}

	public function add_interval( $schedules ) {
		$schedules['mol_etsy_4h'] = array( 'interval' => 4 * HOUR_IN_SECONDS, 'display' => 'Etsy-Abgleich alle 4 Stunden' );
		return $schedules;
	}

	public function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'mol_etsy_4h', self::CRON_HOOK );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/** Automatischer, rein lesender Abgleich. */
	public function cron_sync() {
		if ( MOL_Etsy_OAuth::is_connected() ) {
			$this->run_sync();
		}
	}

	public function sync_catalog() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Du hast keine Berechtigung für diese Aktion.', 'mindoflove-etsy-hub' ), 403 ); }
		check_admin_referer( 'mol_etsy_sync_catalog' );
		delete_transient( 'mol_etsy_sync_error_' . get_current_user_id() );
		$result = $this->run_sync();
		if ( is_wp_error( $result ) ) {
			set_transient( 'mol_etsy_sync_error_' . get_current_user_id(), $result->get_error_message(), 5 * MINUTE_IN_SECONDS );
			$this->redirect( 'sync_failed' );
		}
		$this->redirect( 'sync_complete' );
	}

	/** Gemeinsamer Ablauf fuer Knopf und Zeitplan; true oder WP_Error. */
	public function run_sync() {
		if ( get_transient( self::SYNC_LOCK ) ) {
			return new WP_Error( 'mol_sync_running', __( 'Es läuft bereits ein Abgleich. Bitte kurz warten.', 'mindoflove-etsy-hub' ) );
		}
		set_transient( self::SYNC_LOCK, 1, 10 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		try {
			$this->import_catalog();
			delete_option( self::LAST_ERROR );
			$result = true;
		} catch ( RuntimeException $e ) {
			update_option( self::LAST_ERROR, array( 'time' => time(), 'message' => $e->getMessage() ), false );
			$result = new WP_Error( 'mol_sync_failed', $e->getMessage() );
		}
		delete_transient( self::SYNC_LOCK );
		return $result;
	}

	private function import_catalog() {
		$credentials = MOL_Etsy_OAuth::get_credentials();
		$token = MOL_Etsy_OAuth::get_token();
		if ( empty( $credentials['keystring'] ) || empty( $credentials['shared_secret'] ) || empty( $token['access_token'] ) ) {
			$this->fail( __( 'Der Etsy-Zugang ist abgelaufen oder nicht verbunden. Bitte Etsy neu verbinden.', 'mindoflove-etsy-hub' ) );
		}
		$user_id = absint( strtok( $token['access_token'], '.' ) );
		if ( ! $user_id ) { $this->fail( 'Etsy-Benutzerkennung fehlt im Token.' ); }
		// getShopByOwnerUserId returns one Shop object, not a results array.
		$shop = $this->request( '/application/users/' . $user_id . '/shops', $credentials, $token, 'Shop' );
		if ( empty( $shop['shop_id'] ) ) { $this->fail( 'Die Etsy-Antwort enthält keinen Shop.' ); }
		if ( empty( $shop['shop_name'] ) || 0 !== strcasecmp( $shop['shop_name'], 'MindOfLove' ) ) {
			$this->fail( 'Der verbundene Etsy-Shop ist nicht MindOfLove. Bitte das richtige Etsy-Konto verbinden.' );
		}
		// Etsy liefert hoechstens 100 Angebote je Abruf: weiterblaettern, sonst fehlen Angebote.
		$listings = array( 'results' => array() );
		$offset = 0;
		do {
			$page = $this->request( '/application/shops/' . absint( $shop['shop_id'] ) . '/listings?state=active&includes=Images,Videos&limit=100&offset=' . $offset, $credentials, $token, 'Angebote' );
			if ( ! isset( $page['results'] ) || ! is_array( $page['results'] ) ) { $this->fail( 'Die Etsy-Antwort enthält keine Angebotsliste.' ); }
			$listings['results'] = array_merge( $listings['results'], $page['results'] );
			$offset += 100;
		} while ( 100 === count( $page['results'] ) && $offset < 5000 );
		$listing_ids = array_values( array_filter( array_map( 'absint', wp_list_pluck( $listings['results'], 'listing_id' ) ) ) );
		if ( ! $listing_ids ) { $this->fail( __( 'Etsy hat keine aktiven Angebote geliefert. Der bisherige Katalog bleibt unverändert.', 'mindoflove-etsy-hub' ) ); }
		$inventories_by_id = array();
		foreach ( array_chunk( $listing_ids, 100 ) as $chunk ) {
			$inventory_data = $this->get_listing_inventory_batch( $chunk, $credentials, $token );
			if ( is_wp_error( $inventory_data ) || ! isset( $inventory_data['results'] ) || ! is_array( $inventory_data['results'] ) ) {
				$this->fail( is_wp_error( $inventory_data ) ? $inventory_data->get_error_message() : __( 'Etsy hat keine Varianten- und Attributdaten geliefert. Der bisherige Katalog bleibt unverändert.', 'mindoflove-etsy-hub' ) );
			}
			foreach ( $inventory_data['results'] as $inventory_record ) {
				if ( empty( $inventory_record['listing_id'] ) ) { continue; }
				$inventories_by_id[ absint( $inventory_record['listing_id'] ) ] = isset( $inventory_record['inventory'] ) && is_array( $inventory_record['inventory'] ) ? $inventory_record['inventory'] : $inventory_record;
			}
		}
		$items = array();
		$image_count = 0;
		foreach ( $listings['results'] as $listing ) {
			if ( empty( $listing['listing_id'] ) || empty( $listing['url'] ) ) { continue; }
			$listing_id = absint( $listing['listing_id'] );
			usleep( 250000 ); // Drei Abrufe je Angebot: unter dem Etsy-Limit pro Sekunde bleiben.
			// getListing is Etsy's authoritative detail record. Its description and
			// attributes are not guaranteed in the compact/batch list responses.
			$detail = $this->get_listing_details( $listing_id, $credentials, $token );
			if ( is_wp_error( $detail ) ) {
				$this->fail( sprintf( __( 'Details für Angebot %d konnten nicht vollständig gelesen werden: %s', 'mindoflove-etsy-hub' ), $listing_id, $detail->get_error_message() ) );
			}
			$listing_data = array_merge( $listing, $detail );
			$attributes = $this->extract_listing_attributes( $listing_data );
			// Etsy's listing detail response does not consistently include
			// has_variations. The inventory response is authoritative, so always
			// derive customer-visible variant labels and values from it.
			$attributes = array_merge(
				$attributes,
				$this->extract_variation_attributes( isset( $inventories_by_id[ $listing_id ] ) ? $inventories_by_id[ $listing_id ] : array() )
			);
			// The listing-images endpoint is Etsy's canonical gallery response. Unlike
			// the shop listing payload, it contains every image, not only a preview.
			$image_response = $this->get_listing_images( $listing_id, $credentials, $token );
			if ( is_wp_error( $image_response ) ) {
				$this->fail( sprintf( __( 'Die vollständige Galerie für Angebot %d konnte nicht gelesen werden: %s', 'mindoflove-etsy-hub' ), $listing_id, $image_response->get_error_message() ) );
			}
			$listing_images = $image_response;
			$variation_image_response = $this->get_variation_images( $shop['shop_id'], $listing_id, $credentials, $token );
			if ( is_wp_error( $variation_image_response ) ) {
				$this->fail( sprintf( __( 'Die Bildzuordnungen für Angebot %d konnten nicht gelesen werden: %s', 'mindoflove-etsy-hub' ), $listing_id, $variation_image_response->get_error_message() ) );
			}
			$variation_images = $this->extract_variation_image_links(
				$variation_image_response,
				isset( $inventories_by_id[ $listing_id ] ) ? $inventories_by_id[ $listing_id ] : array(),
				$listing_images
			);
			$listing_videos = isset( $listing['videos'] ) && is_array( $listing['videos'] ) ? $listing['videos'] : array();
			$images = array();
			$gallery = array();
			if ( ! empty( $listing_images ) ) {
				foreach ( $listing_images as $listing_image ) {
					if ( ! is_array( $listing_image ) ) { continue; }
					$url = ! empty( $listing_image['url_570xN'] ) ? $listing_image['url_570xN'] : ( ! empty( $listing_image['url_fullxfull'] ) ? $listing_image['url_fullxfull'] : '' );
					if ( ! $url ) { continue; }
					$url = esc_url_raw( $url );
					$images[] = $url;
					$gallery[] = array(
						'image_id'  => absint( isset( $listing_image['listing_image_id'] ) ? $listing_image['listing_image_id'] : 0 ),
						'rank'      => absint( isset( $listing_image['rank'] ) ? $listing_image['rank'] : count( $gallery ) + 1 ),
						'url'       => $url,
						'alt_text'  => isset( $listing_image['alt_text'] ) ? sanitize_text_field( $listing_image['alt_text'] ) : '',
					);
				}
			}
			usort( $gallery, static function( $left, $right ) { return $left['rank'] <=> $right['rank']; } );
			$images = wp_list_pluck( $gallery, 'url' );
			$image_count += count( $images );
			$videos = array();
			if ( ! empty( $listing_videos ) ) {
				foreach ( $listing_videos as $listing_video ) {
					if ( ! is_array( $listing_video ) ) { continue; }
					$videos[] = array(
						'thumbnail_url' => ! empty( $listing_video['thumbnail_url'] ) ? esc_url_raw( $listing_video['thumbnail_url'] ) : '',
						'video_url'     => ! empty( $listing_video['video_url'] ) ? esc_url_raw( $listing_video['video_url'] ) : '',
						'video_state'   => ! empty( $listing_video['video_state'] ) ? sanitize_key( $listing_video['video_state'] ) : '',
					);
				}
			}
			$items[] = array(
				'listing_id'  => $listing_id,
				'title'       => isset( $listing_data['title'] ) ? sanitize_text_field( $listing_data['title'] ) : '',
				'url'         => esc_url_raw( isset( $listing_data['url'] ) ? $listing_data['url'] : $listing['url'] ),
				'image'       => ! empty( $images[0] ) ? $images[0] : '',
				'images'      => $images,
				'gallery'     => $gallery,
				'variation_images' => $variation_images,
				'videos'      => $videos,
				'price'       => self::format_money( isset( $listing_data['price'] ) ? $listing_data['price'] : array() ),
				'description' => isset( $listing_data['description'] ) ? sanitize_textarea_field( $listing_data['description'] ) : '',
				'tags'        => isset( $listing_data['tags'] ) && is_array( $listing_data['tags'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', $listing_data['tags'] ) ) ) : array(),
				'attributes'  => $attributes,
			);
		}
		// No cache write happens until every active listing has delivered its
		// complete detail record and its full gallery. This keeps an interrupted
		// import from ever replacing the existing catalogue.
		if ( count( $items ) !== count( $listing_ids ) ) {
			$this->fail( __( 'Nicht alle aktiven Angebote konnten vollständig gelesen werden. Der bisherige Katalog bleibt unverändert.', 'mindoflove-etsy-hub' ) );
		}
		foreach ( $items as $item ) {
			if ( ! array_key_exists( 'description', $item ) || ! array_key_exists( 'attributes', $item ) || empty( $item['images'] ) ) {
				$this->fail( __( 'Ein Angebot enthält keine vollständigen Detail- oder Galeriedaten. Der bisherige Katalog bleibt unverändert.', 'mindoflove-etsy-hub' ) );
			}
		}
		update_option( MOL_Catalog::OPTION_KEY, $items, false );
		update_option( 'mindoflove_etsy_last_sync', time(), false );
		update_option( 'mindoflove_etsy_last_sync_image_count', $image_count, false );
	}

	/** Reads the full authoritative Etsy record for one listing. */
	private function get_listing_details( $listing_id, $credentials, $token ) {
		return $this->request_data( '/application/listings/' . absint( $listing_id ), $credentials, $token, 'GET' );
	}

	/** Reads Etsy's concrete variation names and values in one request (limit: 100 listings). */
	private function get_listing_inventory_batch( $listing_ids, $credentials, $token ) {
		return $this->request_data( '/application/listings/batch/inventory?listing_ids=' . rawurlencode( implode( ',', array_map( 'absint', $listing_ids ) ) ), $credentials, $token, 'GET' );
	}

	/** Keep only customer-relevant, stable Etsy fields for the local catalogue. */
	private function extract_listing_attributes( $listing ) {
		$attributes = array();
		$labels = array(
			'listing_type'                 => __( 'Artikelart', 'mindoflove-etsy-hub' ),
			'quantity'                     => __( 'Verfügbare Stückzahl', 'mindoflove-etsy-hub' ),
			'who_made'                     => __( 'Hergestellt von', 'mindoflove-etsy-hub' ),
			'when_made'                    => __( 'Herstellungszeitraum', 'mindoflove-etsy-hub' ),
			'is_supply'                    => __( 'Material oder Zubehör', 'mindoflove-etsy-hub' ),
			'is_customizable'              => __( 'Anpassbar', 'mindoflove-etsy-hub' ),
			'is_personalizable'            => __( 'Personalisierbar', 'mindoflove-etsy-hub' ),
			'personalization_is_required'  => __( 'Personalisierung erforderlich', 'mindoflove-etsy-hub' ),
			'personalization_char_count_max' => __( 'Maximale Zeichen für Personalisierung', 'mindoflove-etsy-hub' ),
			'personalization_instructions' => __( 'Hinweise zur Personalisierung', 'mindoflove-etsy-hub' ),
			'processing_min'                => __( 'Bearbeitung ab', 'mindoflove-etsy-hub' ),
			'processing_max'                => __( 'Bearbeitung bis', 'mindoflove-etsy-hub' ),
			'language'                      => __( 'Sprache', 'mindoflove-etsy-hub' ),
			'item_weight'                   => __( 'Gewicht', 'mindoflove-etsy-hub' ),
			'item_weight_unit'              => __( 'Gewichtseinheit', 'mindoflove-etsy-hub' ),
			'item_length'                   => __( 'Länge', 'mindoflove-etsy-hub' ),
			'item_width'                    => __( 'Breite', 'mindoflove-etsy-hub' ),
			'item_height'                   => __( 'Höhe', 'mindoflove-etsy-hub' ),
			'item_dimensions_unit'          => __( 'Maßeinheit', 'mindoflove-etsy-hub' ),
			'has_variations'                => __( 'Varianten vorhanden', 'mindoflove-etsy-hub' ),
		);
		foreach ( $labels as $field => $label ) {
			if ( ! array_key_exists( $field, $listing ) || '' === $listing[ $field ] || null === $listing[ $field ] ) { continue; }
			$value = is_bool( $listing[ $field ] ) ? ( $listing[ $field ] ? __( 'Ja', 'mindoflove-etsy-hub' ) : __( 'Nein', 'mindoflove-etsy-hub' ) ) : sanitize_text_field( (string) $listing[ $field ] );
			$attributes[] = array( 'label' => $label, 'value' => $value );
		}
		if ( ! empty( $listing['materials'] ) && is_array( $listing['materials'] ) ) {
			$materials = array_values( array_filter( array_map( 'sanitize_text_field', $listing['materials'] ) ) );
			if ( $materials ) { $attributes[] = array( 'label' => __( 'Materialien', 'mindoflove-etsy-hub' ), 'value' => implode( ', ', $materials ) ); }
		}
		if ( ! empty( $listing['style'] ) && is_array( $listing['style'] ) ) {
			$style = array_values( array_filter( array_map( 'sanitize_text_field', $listing['style'] ) ) );
			if ( $style ) { $attributes[] = array( 'label' => __( 'Stil', 'mindoflove-etsy-hub' ), 'value' => implode( ', ', $style ) ); }
		}
		return $attributes;
	}

	private function extract_variation_attributes( $inventory ) {
		$values_by_name = array();
		if ( empty( $inventory['products'] ) || ! is_array( $inventory['products'] ) ) { return array(); }
		foreach ( $inventory['products'] as $product ) {
			if ( empty( $product['property_values'] ) || ! is_array( $product['property_values'] ) ) { continue; }
			foreach ( $product['property_values'] as $property ) {
				$name = ! empty( $property['property_name'] ) ? sanitize_text_field( $property['property_name'] ) : '';
				if ( ! $name || empty( $property['values'] ) || ! is_array( $property['values'] ) ) { continue; }
				if ( ! isset( $values_by_name[ $name ] ) ) { $values_by_name[ $name ] = array(); }
				foreach ( $property['values'] as $value ) {
					$value = sanitize_text_field( (string) $value );
					if ( '' !== $value ) { $values_by_name[ $name ][ $value ] = true; }
				}
			}
		}
		$attributes = array();
		foreach ( $values_by_name as $name => $values ) {
			$attributes[] = array( 'label' => sprintf( __( 'Variante: %s', 'mindoflove-etsy-hub' ), $name ), 'value' => implode( ', ', array_keys( $values ) ) );
		}
		return $attributes;
	}

	/** Current title, description and tags of one listing, read directly from Etsy. */
	public function read_listing_texts( $listing_id ) {
		$credentials = MOL_Etsy_OAuth::get_credentials();
		$token = MOL_Etsy_OAuth::get_token();
		if ( empty( $credentials['keystring'] ) || empty( $credentials['shared_secret'] ) || empty( $token['access_token'] ) ) {
			return new WP_Error( 'mol_not_connected', __( 'Der Etsy-Zugang ist nicht verbunden.', 'mindoflove-etsy-hub' ) );
		}
		$current = $this->get_listing_details( $listing_id, $credentials, $token );
		if ( is_wp_error( $current ) ) { return $current; }
		// Etsy liefert Texte mit HTML-Entitäten; beim Speichern muss Klartext zurückgehen.
		$plain = static function ( $text ) { return html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ); };
		return array(
			'titel'        => $plain( isset( $current['title'] ) ? $current['title'] : '' ),
			'beschreibung' => $plain( isset( $current['description'] ) ? $current['description'] : '' ),
			'tags'         => array_values( array_map( $plain, isset( $current['tags'] ) && is_array( $current['tags'] ) ? $current['tags'] : array() ) ),
		);
	}

	/** Applies one explicitly approved text draft to its Etsy listing. */
	public function apply_listing_draft( $listing_id, $draft ) {
		$credentials = MOL_Etsy_OAuth::get_credentials();
		$token = MOL_Etsy_OAuth::get_token();
		if ( empty( $credentials['keystring'] ) || empty( $credentials['shared_secret'] ) || empty( $token['access_token'] ) || ! MOL_Etsy_OAuth::has_write_access() ) {
			return new WP_Error( 'mol_no_write_access', __( 'Die Etsy-Schreibrechte sind nicht aktiv.', 'mindoflove-etsy-hub' ) );
		}
		$user_id = absint( strtok( $token['access_token'], '.' ) );
		if ( ! $user_id ) {
			return new WP_Error( 'mol_user_id_missing', __( 'Die Etsy-Benutzerkennung fehlt im Token.', 'mindoflove-etsy-hub' ) );
		}
		$shop = $this->request_data( '/application/users/' . $user_id . '/shops', $credentials, $token, 'GET' );
		if ( is_wp_error( $shop ) || empty( $shop['shop_id'] ) || empty( $shop['shop_name'] ) || 0 !== strcasecmp( $shop['shop_name'], 'MindOfLove' ) ) {
			return is_wp_error( $shop ) ? $shop : new WP_Error( 'mol_wrong_shop', __( 'Der verbundene Etsy-Shop ist nicht MindOfLove.', 'mindoflove-etsy-hub' ) );
		}
		$listing_path = '/application/shops/' . absint( $shop['shop_id'] ) . '/listings/' . absint( $listing_id );
		// Lesen geht nur ueber /listings/{id}; unter dem Shop-Pfad gibt es bei Etsy nur PATCH.
		$current = $this->get_listing_details( $listing_id, $credentials, $token );
		if ( is_wp_error( $current ) ) { return $current; }
		$draft_description = isset( $draft['description'] ) ? (string) $draft['description'] : '';
		$draft_tags = isset( $draft['tags'] ) && is_array( $draft['tags'] ) ? $draft['tags'] : array();
		$body = array(
			'title'       => ! empty( $draft['title'] ) ? $draft['title'] : ( isset( $current['title'] ) ? $current['title'] : '' ),
			'description' => '' !== $draft_description ? $draft_description : ( isset( $current['description'] ) ? $current['description'] : '' ),
			'tags'        => implode( ',', ! empty( $draft_tags ) ? $draft_tags : ( isset( $current['tags'] ) && is_array( $current['tags'] ) ? $current['tags'] : array() ) ),
		);
		return $this->request_data( $listing_path, $credentials, $token, 'PATCH', $body );
	}

	/** Uploads one new image to an Etsy listing. Existing Etsy images are never removed here. */
	public function upload_listing_image( $listing_id, $file, $rank = 0 ) {
		$credentials = MOL_Etsy_OAuth::get_credentials();
		$token = MOL_Etsy_OAuth::get_token();
		if ( empty( $credentials['keystring'] ) || empty( $credentials['shared_secret'] ) || empty( $token['access_token'] ) || ! MOL_Etsy_OAuth::has_write_access() ) {
			return new WP_Error( 'mol_no_write_access', __( 'Die Etsy-Schreibrechte sind nicht aktiv.', 'mindoflove-etsy-hub' ) );
		}

		$user_id = absint( strtok( $token['access_token'], '.' ) );
		if ( ! $user_id ) {
			return new WP_Error( 'mol_user_id_missing', __( 'Die Etsy-Benutzerkennung fehlt im Token.', 'mindoflove-etsy-hub' ) );
		}

		$shop = $this->request_data( '/application/users/' . $user_id . '/shops', $credentials, $token, 'GET' );
		if ( is_wp_error( $shop ) || empty( $shop['shop_id'] ) || empty( $shop['shop_name'] ) || 0 !== strcasecmp( $shop['shop_name'], 'MindOfLove' ) ) {
			return is_wp_error( $shop ) ? $shop : new WP_Error( 'mol_wrong_shop', __( 'Der verbundene Etsy-Shop ist nicht MindOfLove.', 'mindoflove-etsy-hub' ) );
		}

		$fields = array();
		$rank = absint( $rank );
		if ( $rank >= 1 && $rank <= 20 ) {
			// Etsy inserts an uploaded image at this gallery position. Existing images
			// are shifted; this request never removes or overwrites a listing image.
			$fields['rank'] = (string) $rank;
		}

		return $this->request_multipart(
			'/application/shops/' . absint( $shop['shop_id'] ) . '/listings/' . absint( $listing_id ) . '/images',
			$credentials,
			$token,
			$file,
			'image',
			$fields
		);
	}

	/** Retrieves every Etsy image using Etsy's dedicated gallery endpoint. */
	private function get_listing_images( $listing_id, $credentials, $token ) {
		$data = $this->request_data( '/application/listings/' . absint( $listing_id ) . '/images', $credentials, $token, 'GET' );
		if ( is_wp_error( $data ) ) { return $data; }
		if ( ! isset( $data['results'] ) || ! is_array( $data['results'] ) ) {
			return new WP_Error( 'mol_etsy_images_format', __( 'Etsy hat keine Bildliste für dieses Angebot zurückgegeben.', 'mindoflove-etsy-hub' ) );
		}
		return $data['results'];
	}

	/** Retrieves Etsy's read-only mapping from a variant value to a gallery image. */
	private function get_variation_images( $shop_id, $listing_id, $credentials, $token ) {
		$data = $this->request_data( '/application/shops/' . absint( $shop_id ) . '/listings/' . absint( $listing_id ) . '/variation-images', $credentials, $token, 'GET' );
		if ( is_wp_error( $data ) ) { return $data; }
		if ( ! isset( $data['results'] ) || ! is_array( $data['results'] ) ) {
			return new WP_Error( 'mol_etsy_variation_images_format', __( 'Etsy hat keine lesbare Bildzuordnung für dieses Angebot zurückgegeben.', 'mindoflove-etsy-hub' ) );
		}
		return $data['results'];
	}

	/** Converts Etsy's numeric variation-image assignments into editor-ready records. */
	private function extract_variation_image_links( $links, $inventory, $listing_images ) {
		$image_urls = array();
		foreach ( $listing_images as $image ) {
			if ( ! is_array( $image ) ) { continue; }
			$image_id = absint( isset( $image['listing_image_id'] ) ? $image['listing_image_id'] : ( isset( $image['image_id'] ) ? $image['image_id'] : 0 ) );
			$url = ! empty( $image['url_570xN'] ) ? $image['url_570xN'] : ( ! empty( $image['url_fullxfull'] ) ? $image['url_fullxfull'] : '' );
			if ( $image_id && $url ) { $image_urls[ $image_id ] = esc_url_raw( $url ); }
		}
		$properties = array();
		if ( ! empty( $inventory['products'] ) && is_array( $inventory['products'] ) ) {
			foreach ( $inventory['products'] as $product ) {
				if ( empty( $product['property_values'] ) || ! is_array( $product['property_values'] ) ) { continue; }
				foreach ( $product['property_values'] as $property ) {
					$property_id = absint( isset( $property['property_id'] ) ? $property['property_id'] : 0 );
					if ( ! $property_id ) { continue; }
					$properties[ $property_id ] = array(
						'name' => ! empty( $property['property_name'] ) ? sanitize_text_field( $property['property_name'] ) : __( 'Variante', 'mindoflove-etsy-hub' ),
						'values' => isset( $property['values'] ) && is_array( $property['values'] ) ? $property['values'] : array(),
						'value_ids' => isset( $property['value_ids'] ) && is_array( $property['value_ids'] ) ? $property['value_ids'] : array(),
					);
				}
			}
		}
		$mapped = array();
		foreach ( $links as $link ) {
			if ( ! is_array( $link ) ) { continue; }
			$property_id = absint( isset( $link['property_id'] ) ? $link['property_id'] : 0 );
			$value_id = absint( isset( $link['value_id'] ) ? $link['value_id'] : 0 );
			$image_id = absint( isset( $link['image_id'] ) ? $link['image_id'] : 0 );
			if ( ! $property_id || ! $value_id || empty( $image_urls[ $image_id ] ) ) { continue; }
			$property = isset( $properties[ $property_id ] ) ? $properties[ $property_id ] : array( 'name' => __( 'Variante', 'mindoflove-etsy-hub' ), 'values' => array(), 'value_ids' => array() );
			$index = array_search( $value_id, array_map( 'absint', $property['value_ids'] ), true );
			$value = isset( $link['value'] ) ? sanitize_text_field( $link['value'] ) : ( false !== $index && isset( $property['values'][ $index ] ) ? sanitize_text_field( $property['values'][ $index ] ) : '' );
			if ( '' === $value ) { continue; }
			$mapped[] = array( 'label' => $property['name'], 'value' => $value, 'image_url' => $image_urls[ $image_id ] );
		}
		return $mapped;
	}

	/** Uploads one new listing video without replacing any existing video. */
	public function upload_listing_video( $listing_id, $file ) {
		$credentials = MOL_Etsy_OAuth::get_credentials();
		$token = MOL_Etsy_OAuth::get_token();
		if ( empty( $credentials['keystring'] ) || empty( $credentials['shared_secret'] ) || empty( $token['access_token'] ) || ! MOL_Etsy_OAuth::has_write_access() ) {
			return new WP_Error( 'mol_no_write_access', __( 'Die Etsy-Schreibrechte sind nicht aktiv.', 'mindoflove-etsy-hub' ) );
		}
		$user_id = absint( strtok( $token['access_token'], '.' ) );
		if ( ! $user_id ) { return new WP_Error( 'mol_user_id_missing', __( 'Die Etsy-Benutzerkennung fehlt im Token.', 'mindoflove-etsy-hub' ) ); }
		$shop = $this->request_data( '/application/users/' . $user_id . '/shops', $credentials, $token, 'GET' );
		if ( is_wp_error( $shop ) || empty( $shop['shop_id'] ) || empty( $shop['shop_name'] ) || 0 !== strcasecmp( $shop['shop_name'], 'MindOfLove' ) ) {
			return is_wp_error( $shop ) ? $shop : new WP_Error( 'mol_wrong_shop', __( 'Der verbundene Etsy-Shop ist nicht MindOfLove.', 'mindoflove-etsy-hub' ) );
		}
		return $this->request_multipart(
			'/application/shops/' . absint( $shop['shop_id'] ) . '/listings/' . absint( $listing_id ) . '/videos?is_multi_video=true',
			$credentials, $token, $file, 'video', array( 'name' => sanitize_file_name( $file['name'] ) )
		);
	}

	private function request_data( $path, $credentials, $token, $method, $body = array() ) {
		// Match Etsy's media GET endpoint exactly: authentication headers only.
		// A form content type belongs only on write requests.
		$args = array(
			'timeout' => 25,
			'method'  => $method,
			'headers' => array(
				'x-api-key'     => $credentials['keystring'] . ':' . $credentials['shared_secret'],
				'Authorization' => 'Bearer ' . $token['access_token'],
			),
		);
		if ( 'PATCH' === $method ) {
			$args['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
			$args['body'] = $body;
		}
		$response = wp_remote_request( 'https://api.etsy.com/v3' . $path, $args );
		if ( is_wp_error( $response ) ) { return new WP_Error( 'mol_etsy_network', sanitize_text_field( $response->get_error_message() ) ); }
		$status = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status > 299 || ! is_array( $data ) ) {
			$text = 'GET' === $method ? __( 'Etsy-Daten konnten nicht gelesen werden (HTTP %d).', 'mindoflove-etsy-hub' ) : __( 'Etsy konnte die Änderung nicht übernehmen (HTTP %d).', 'mindoflove-etsy-hub' );
			$grund = is_array( $data ) && ! empty( $data['error'] ) && is_string( $data['error'] ) ? ' ' . sanitize_text_field( $data['error'] ) : '';
			return new WP_Error( 'mol_etsy_request_failed', sprintf( $text, absint( $status ) ) . $grund );
		}
		return $data;
	}

	private function request_multipart( $path, $credentials, $token, $file, $file_field = 'image', $fields = array() ) {
		// Die Datei liegt beim Senden mehrfach im Speicher; vorher pruefen statt abzustuerzen.
		wp_raise_memory_limit( 'admin' );
		$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		if ( $limit > 0 && memory_get_usage( true ) + 3 * filesize( $file['tmp_name'] ) > $limit ) {
			return new WP_Error( 'mol_media_memory', __( 'Die Datei ist für den Arbeitsspeicher des Servers zu groß. Bitte direkt bei Etsy hochladen.', 'mindoflove-etsy-hub' ) );
		}
		$contents = file_get_contents( $file['tmp_name'] );
		if ( false === $contents ) {
			return new WP_Error( 'mol_image_read_failed', __( 'Das Bild konnte nicht gelesen werden.', 'mindoflove-etsy-hub' ) );
		}

		$boundary = '----MindOfLove' . wp_generate_password( 20, false, false );
		$filename = sanitize_file_name( $file['name'] );
		$mime_type = isset( $file['type'] ) ? sanitize_text_field( $file['type'] ) : 'application/octet-stream';
		$body = '';
		foreach ( $fields as $field_name => $field_value ) {
			$body .= '--' . $boundary . "\r\n";
			$body .= 'Content-Disposition: form-data; name="' . sanitize_key( $field_name ) . '"' . "\r\n\r\n";
			$body .= sanitize_text_field( $field_value ) . "\r\n";
		}
		$body .= '--' . $boundary . "\r\n";
		$body .= 'Content-Disposition: form-data; name="' . sanitize_key( $file_field ) . '"; filename="' . $filename . '"' . "\r\n";
		$body .= 'Content-Type: ' . $mime_type . "\r\n\r\n";
		$body .= $contents . "\r\n";
		$body .= '--' . $boundary . "--\r\n";

		$response = wp_remote_post(
			'https://api.etsy.com/v3' . $path,
			array(
				'timeout' => 60,
				'headers' => array(
					'x-api-key' => $credentials['keystring'] . ':' . $credentials['shared_secret'],
					'Authorization' => 'Bearer ' . $token['access_token'],
					'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
				),
				'body' => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'mol_etsy_media_network', sanitize_text_field( $response->get_error_message() ) );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status > 299 || ! is_array( $data ) ) {
			return new WP_Error( 'mol_etsy_media_failed', sprintf( __( 'Etsy konnte die Datei nicht hochladen (HTTP %d).', 'mindoflove-etsy-hub' ), absint( $status ) ) );
		}

		return $data;
	}

	private function request( $path, $credentials, $token, $stage ) {
		$response = wp_remote_get( 'https://api.etsy.com/v3' . $path, array( 'timeout' => 25, 'headers' => array( 'x-api-key' => $credentials['keystring'] . ':' . $credentials['shared_secret'], 'Authorization' => 'Bearer ' . $token['access_token'] ) ) );
		if ( is_wp_error( $response ) ) { $this->fail( $stage . ': Netzwerkfehler (' . sanitize_text_field( $response->get_error_code() ) . ').' ); }
		$status = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			$this->fail( $stage . ': HTTP ' . absint( $status ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) { $this->fail( $stage . ': ungültige JSON-Antwort.' ); }
		return $data;
	}

	/** Bricht den Import ab; run_sync() faengt das auf, der alte Katalog bleibt stehen. */
	private function fail( $message ) {
		throw new RuntimeException( sanitize_text_field( $message ) );
	}

	public static function format_money( $money ) {
		if ( ! is_array( $money ) || ! isset( $money['amount'], $money['divisor'], $money['currency_code'] ) || ! absint( $money['divisor'] ) ) { return ''; }
		return number_format_i18n( (float) $money['amount'] / absint( $money['divisor'] ), 2 ) . ' ' . sanitize_text_field( $money['currency_code'] );
	}

	private function redirect( $notice ) {
		wp_safe_redirect( add_query_arg( 'mol_etsy_notice', rawurlencode( $notice ), admin_url( 'admin.php?page=mindoflove-etsy-hub' ) ) );
		exit;
	}
}
