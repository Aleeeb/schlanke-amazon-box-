<?php

defined( 'ABSPATH' ) || exit;

/** Stores reviewable listing edits and sends only explicitly confirmed changes to Etsy. */
final class MOL_Editor {

	const DRAFT_OPTION = 'mindoflove_etsy_listing_drafts';

	public function register() {
		add_action( 'admin_menu', array( $this, 'add_submenu' ) );
		add_action( 'admin_post_mol_save_listing_draft', array( $this, 'save_draft' ) );
		add_action( 'admin_post_mol_apply_listing_draft', array( $this, 'apply_draft' ) );
		add_action( 'admin_post_mol_upload_listing_image', array( $this, 'upload_listing_image' ) );
		add_action( 'admin_post_mol_upload_listing_video', array( $this, 'upload_listing_video' ) );
	}

	public function add_submenu() {
		add_submenu_page(
			'mindoflove-etsy-hub',
			__( 'Produktentwürfe', 'mindoflove-etsy-hub' ),
			__( 'Produktentwürfe', 'mindoflove-etsy-hub' ),
			'manage_options',
			'mindoflove-product-drafts',
			array( $this, 'render_page' )
		);
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$items = MOL_Catalog::get_items();
		$drafts = $this->get_drafts();
		$selected_id = isset( $_GET['listing_id'] ) ? absint( $_GET['listing_id'] ) : 0;
		$selected = $this->find_item( $items, $selected_id );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'MindOfLove Produktentwürfe', 'mindoflove-etsy-hub' ); ?></h1>
			<p><?php esc_html_e( 'Hier bereitest du Textänderungen als Entwurf vor und lädst neue Bilder erst nach ausdrücklicher Bestätigung zu Etsy hoch.', 'mindoflove-etsy-hub' ); ?></p>
			<?php if ( isset( $_GET['mol_draft_saved'] ) ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Der Entwurf wurde gespeichert.', 'mindoflove-etsy-hub' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['mol_etsy_applied'] ) ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Der Entwurf wurde bei Etsy übernommen.', 'mindoflove-etsy-hub' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['mol_image_uploaded'] ) ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Das neue Bild wurde bei Etsy hochgeladen. Bitte den Katalog jetzt einmal synchronisieren.', 'mindoflove-etsy-hub' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['mol_video_uploaded'] ) ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Das neue Video wurde bei Etsy hochgeladen. Bitte den Katalog jetzt einmal synchronisieren.', 'mindoflove-etsy-hub' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['mol_etsy_error'] ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( get_transient( 'mol_etsy_apply_error_' . get_current_user_id() ) ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $selected ) : ?>
				<h2><?php esc_html_e( 'Produkt auswählen', 'mindoflove-etsy-hub' ); ?></h2>
				<?php if ( empty( $items ) ) : ?>
					<p><?php esc_html_e( 'Noch keine Produkte im lokalen Katalog. Bitte zuerst im MindOfLove-Bereich mit Etsy synchronisieren.', 'mindoflove-etsy-hub' ); ?></p>
				<?php else : ?>
					<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Produkt', 'mindoflove-etsy-hub' ); ?></th><th><?php esc_html_e( 'Entwurf', 'mindoflove-etsy-hub' ); ?></th><th></th></tr></thead><tbody>
					<?php foreach ( $items as $item ) : $id = absint( $item['listing_id'] ); ?>
						<tr><td><?php echo esc_html( $item['title'] ); ?></td><td><?php echo isset( $drafts[ $id ] ) ? esc_html__( 'gespeichert', 'mindoflove-etsy-hub' ) : esc_html__( '—', 'mindoflove-etsy-hub' ); ?></td><td><a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'mindoflove-product-drafts', 'listing_id' => $id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Entwurf anlegen / bearbeiten', 'mindoflove-etsy-hub' ); ?></a></td></tr>
					<?php endforeach; ?>
					</tbody></table>
				<?php endif; ?>
			<?php else : $id = absint( $selected['listing_id'] ); $draft = isset( $drafts[ $id ] ) ? $drafts[ $id ] : array(); ?>
				<p><a href="<?php echo esc_url( add_query_arg( 'page', 'mindoflove-product-drafts', admin_url( 'admin.php' ) ) ); ?>">&larr; <?php esc_html_e( 'Alle Produkte', 'mindoflove-etsy-hub' ); ?></a></p>
				<h2><?php echo esc_html( $selected['title'] ); ?></h2>
				<h2><?php esc_html_e( 'Beschreibung bei Etsy', 'mindoflove-etsy-hub' ); ?></h2>
				<?php if ( ! empty( $selected['description'] ) ) : ?><div class="notice notice-info inline" style="max-width:900px;"><p style="white-space:pre-wrap;"><?php echo esc_html( $selected['description'] ); ?></p></div><?php else : ?><p class="description"><?php esc_html_e( 'Für dieses Angebot wurde bei Etsy keine Beschreibung hinterlegt.', 'mindoflove-etsy-hub' ); ?></p><?php endif; ?>
				<?php if ( ! empty( $selected['attributes'] ) && is_array( $selected['attributes'] ) ) : ?><h2><?php esc_html_e( 'Produkteigenschaften bei Etsy', 'mindoflove-etsy-hub' ); ?></h2><table class="widefat striped" style="max-width:900px;"><tbody><?php foreach ( $selected['attributes'] as $attribute ) : if ( empty( $attribute['label'] ) || ! array_key_exists( 'value', $attribute ) ) { continue; } ?><tr><th scope="row" style="width:34%;"><?php echo esc_html( $attribute['label'] ); ?></th><td style="white-space:pre-wrap;"><?php echo esc_html( $attribute['value'] ); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
				<?php if ( ! empty( $selected['variation_images'] ) && is_array( $selected['variation_images'] ) ) : ?><h2><?php esc_html_e( 'Bildzuordnung für Varianten bei Etsy', 'mindoflove-etsy-hub' ); ?></h2><div style="display:flex;flex-wrap:wrap;gap:12px;max-width:900px;"><?php foreach ( $selected['variation_images'] as $mapping ) : if ( empty( $mapping['label'] ) || empty( $mapping['value'] ) || empty( $mapping['image_url'] ) ) { continue; } ?><figure style="margin:0;width:150px;"><a href="<?php echo esc_url( $mapping['image_url'] ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( $mapping['image_url'] ); ?>" alt="<?php echo esc_attr( $mapping['label'] . ': ' . $mapping['value'] ); ?>" style="display:block;width:150px;height:150px;object-fit:cover;border:1px solid #ccd0d4;border-radius:3px;" /></a><figcaption style="margin-top:4px;"><strong><?php echo esc_html( $mapping['label'] ); ?></strong><br /><?php echo esc_html( $mapping['value'] ); ?></figcaption></figure><?php endforeach; ?></div><?php endif; ?>
				<?php $gallery = $this->get_gallery( $selected ); $images = wp_list_pluck( $gallery, 'url' ); $videos = $this->get_videos( $selected ); $image_slots = max( 0, 20 - count( $images ) ); $video_slots = max( 0, 2 - count( $videos ) ); ?>
				<h2><?php esc_html_e( 'Bilder bei Etsy', 'mindoflove-etsy-hub' ); ?></h2>
				<p><strong><?php printf( esc_html__( '%1$d von 20 Plätzen belegt · %2$d frei', 'mindoflove-etsy-hub' ), count( $images ), $image_slots ); ?></strong></p>
				<?php if ( ! empty( $gallery ) ) : ?><div style="display:flex;flex-wrap:wrap;gap:10px;max-width:900px;"><?php foreach ( $gallery as $number => $image ) : ?><figure style="margin:0;width:140px;"><a href="<?php echo esc_url( $image['url'] ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( $image['url'] ); ?>" alt="<?php echo esc_attr( sprintf( __( 'Produktbild %d', 'mindoflove-etsy-hub' ), $image['rank'] ) ); ?>" style="display:block;width:140px;height:140px;object-fit:cover;border:1px solid #ccd0d4;border-radius:3px;" /></a><figcaption style="margin-top:4px;"><?php printf( esc_html__( 'Position %d', 'mindoflove-etsy-hub' ), $image['rank'] ); ?></figcaption></figure><?php endforeach; ?></div><p class="description"><?php esc_html_e( 'Klick auf ein Bild öffnet es groß in einem neuen Tab.', 'mindoflove-etsy-hub' ); ?></p><?php else : ?><p><?php esc_html_e( 'Noch keine Bilder im zuletzt synchronisierten Katalog.', 'mindoflove-etsy-hub' ); ?></p><?php endif; ?>
				<h2><?php esc_html_e( 'Neues Bild bei Etsy hochladen', 'mindoflove-etsy-hub' ); ?></h2>
				<p><?php esc_html_e( 'Das Bild wird zusätzlich hochgeladen. Du kannst eine Zielposition wählen: Etsy schiebt bestehende Bilder nach hinten, entfernt oder überschreibt aber keines.', 'mindoflove-etsy-hub' ); ?></p>
				<?php if ( $image_slots ) : ?><form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" enctype="multipart/form-data" onsubmit="return confirm('<?php echo esc_js( __( 'Dieses Bild jetzt bei Etsy hochladen und an der gewählten Position einfügen? Bestehende Bilder werden nur nach hinten verschoben, nicht entfernt.', 'mindoflove-etsy-hub' ) ); ?>');">
					<?php wp_nonce_field( 'mol_upload_listing_image_' . $id ); ?>
					<input type="hidden" name="action" value="mol_upload_listing_image" />
					<input type="hidden" name="listing_id" value="<?php echo esc_attr( $id ); ?>" />
					<input type="file" name="listing_image" accept="image/jpeg,image/png,image/gif,image/webp" required />
					<label for="mol_image_rank" style="margin-left:10px;"><?php esc_html_e( 'Position', 'mindoflove-etsy-hub' ); ?> <input id="mol_image_rank" type="number" name="image_rank" min="1" max="<?php echo esc_attr( min( 20, count( $images ) + 1 ) ); ?>" value="<?php echo esc_attr( count( $images ) + 1 ); ?>" /></label>
					<?php submit_button( __( 'Bild bei Etsy hochladen', 'mindoflove-etsy-hub' ), 'secondary', 'submit', false ); ?>
				</form><?php else : ?><p class="notice notice-warning inline"><strong><?php esc_html_e( 'Alle 20 Bildplätze sind belegt.', 'mindoflove-etsy-hub' ); ?></strong></p><?php endif; ?>
				<h2><?php esc_html_e( 'Videos bei Etsy', 'mindoflove-etsy-hub' ); ?></h2>
				<p><strong><?php printf( esc_html__( '%1$d von 2 Plätzen belegt · %2$d frei', 'mindoflove-etsy-hub' ), count( $videos ), $video_slots ); ?></strong></p>
				<?php if ( ! empty( $videos ) ) : ?><div style="display:flex;flex-wrap:wrap;gap:10px;max-width:900px;"><?php foreach ( $videos as $number => $video ) : ?><?php if ( ! empty( $video['video_url'] ) ) : ?><video controls preload="metadata" poster="<?php echo esc_url( $video['thumbnail_url'] ); ?>" style="width:260px;max-height:220px;border:1px solid #ccd0d4;border-radius:3px;"><source src="<?php echo esc_url( $video['video_url'] ); ?>" /></video><?php elseif ( ! empty( $video['thumbnail_url'] ) ) : ?><img src="<?php echo esc_url( $video['thumbnail_url'] ); ?>" alt="<?php echo esc_attr( sprintf( __( 'Produktvideo %d', 'mindoflove-etsy-hub' ), $number + 1 ) ); ?>" style="width:180px;height:140px;object-fit:cover;border:1px solid #ccd0d4;" /><?php endif; ?><?php endforeach; ?></div><?php endif; ?>
				<?php if ( $video_slots ) : ?><p><?php esc_html_e( 'Etsy akzeptiert Videos mit 3–15 Sekunden und maximal 100 MB; der Ton wird bei Etsy entfernt.', 'mindoflove-etsy-hub' ); ?></p><form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" enctype="multipart/form-data" onsubmit="return confirm('<?php echo esc_js( __( 'Dieses Video jetzt als zusätzliches Video bei Etsy hochladen? Vorhandene Videos bleiben erhalten.', 'mindoflove-etsy-hub' ) ); ?>');">
					<?php wp_nonce_field( 'mol_upload_listing_video_' . $id ); ?>
					<input type="hidden" name="action" value="mol_upload_listing_video" />
					<input type="hidden" name="listing_id" value="<?php echo esc_attr( $id ); ?>" />
					<input type="file" name="listing_video" accept="video/mp4,video/quicktime,video/x-flv,audio/aac,video/x-msvideo,video/3gpp,video/mpeg,.mp4,.mov,.flv,.aac,.avi,.3gp,.mpeg" required />
					<?php submit_button( __( 'Video bei Etsy hochladen', 'mindoflove-etsy-hub' ), 'secondary', 'submit', false ); ?>
				</form><?php else : ?><p class="notice notice-warning inline"><strong><?php esc_html_e( 'Beide Video-Plätze sind belegt.', 'mindoflove-etsy-hub' ); ?></strong></p><?php endif; ?>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<?php wp_nonce_field( 'mol_save_listing_draft_' . $id ); ?>
					<input type="hidden" name="action" value="mol_save_listing_draft" />
					<input type="hidden" name="listing_id" value="<?php echo esc_attr( $id ); ?>" />
					<table class="form-table" role="presentation">
						<tr><th><label for="mol_title"><?php esc_html_e( 'Titel', 'mindoflove-etsy-hub' ); ?></label></th><td><input class="large-text" id="mol_title" name="title" value="<?php echo esc_attr( isset( $draft['title'] ) ? $draft['title'] : $selected['title'] ); ?>" /></td></tr>
						<tr><th><label for="mol_description"><?php esc_html_e( 'Beschreibung', 'mindoflove-etsy-hub' ); ?></label></th><td><textarea class="large-text" rows="10" id="mol_description" name="description"><?php echo esc_textarea( isset( $draft['description'] ) ? $draft['description'] : ( isset( $selected['description'] ) ? $selected['description'] : '' ) ); ?></textarea></td></tr>
						<tr><th><label for="mol_tags"><?php esc_html_e( 'Tags', 'mindoflove-etsy-hub' ); ?></label></th><td><input class="large-text" id="mol_tags" name="tags" value="<?php echo esc_attr( isset( $draft['tags'] ) ? implode( ', ', $draft['tags'] ) : implode( ', ', isset( $selected['tags'] ) && is_array( $selected['tags'] ) ? $selected['tags'] : array() ) ); ?>" /><p class="description"><?php esc_html_e( 'Mit Kommas trennen.', 'mindoflove-etsy-hub' ); ?></p></td></tr>
					</table>
					<?php submit_button( __( 'Entwurf speichern und Vorschau aktualisieren', 'mindoflove-etsy-hub' ) ); ?>
				</form>
				<?php if ( ! empty( $draft ) ) : ?><h2><?php esc_html_e( 'Vorschau der Änderungen', 'mindoflove-etsy-hub' ); ?></h2><table class="widefat striped"><tbody><tr><th><?php esc_html_e( 'Titel', 'mindoflove-etsy-hub' ); ?></th><td><?php echo esc_html( $selected['title'] ); ?></td><td><?php echo esc_html( $draft['title'] ); ?></td></tr><tr><th><?php esc_html_e( 'Tags', 'mindoflove-etsy-hub' ); ?></th><td><?php echo esc_html( implode( ', ', isset( $selected['tags'] ) && is_array( $selected['tags'] ) ? $selected['tags'] : array() ) ); ?></td><td><?php echo esc_html( implode( ', ', $draft['tags'] ) ); ?></td></tr></tbody></table><form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" onsubmit="return confirm('<?php echo esc_js( __( 'Diesen Entwurf jetzt bei Etsy übernehmen? Titel, Beschreibung und Tags des Angebots werden öffentlich geändert.', 'mindoflove-etsy-hub' ) ); ?>');"><?php wp_nonce_field( 'mol_apply_listing_draft_' . $id ); ?><input type="hidden" name="action" value="mol_apply_listing_draft" /><input type="hidden" name="listing_id" value="<?php echo esc_attr( $id ); ?>" /><?php submit_button( __( 'Bei Etsy anwenden', 'mindoflove-etsy-hub' ), 'primary', 'submit', false ); ?></form><?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	public function save_draft() {
		$id = isset( $_POST['listing_id'] ) ? absint( $_POST['listing_id'] ) : 0;
		if ( ! current_user_can( 'manage_options' ) || ! $id ) { wp_die( esc_html__( 'Keine Berechtigung.', 'mindoflove-etsy-hub' ), 403 ); }
		check_admin_referer( 'mol_save_listing_draft_' . $id );
		$drafts = $this->get_drafts();
		$raw_tags = isset( $_POST['tags'] ) ? explode( ',', wp_unslash( $_POST['tags'] ) ) : array();
		$drafts[ $id ] = array(
			'title' => sanitize_text_field( wp_unslash( isset( $_POST['title'] ) ? $_POST['title'] : '' ) ),
			'description' => sanitize_textarea_field( wp_unslash( isset( $_POST['description'] ) ? $_POST['description'] : '' ) ),
			'tags' => array_values( array_filter( array_map( 'sanitize_text_field', $raw_tags ) ) ),
			'updated_at' => time(),
		);
		update_option( self::DRAFT_OPTION, $drafts, false );
		wp_safe_redirect( add_query_arg( array( 'page' => 'mindoflove-product-drafts', 'listing_id' => $id, 'mol_draft_saved' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function apply_draft() {
		$id = isset( $_POST['listing_id'] ) ? absint( $_POST['listing_id'] ) : 0;
		if ( ! current_user_can( 'manage_options' ) || ! $id ) { wp_die( esc_html__( 'Keine Berechtigung.', 'mindoflove-etsy-hub' ), 403 ); }
		check_admin_referer( 'mol_apply_listing_draft_' . $id );
		$drafts = $this->get_drafts();
		if ( empty( $drafts[ $id ] ) ) { $this->redirect( $id, 'mol_etsy_error', __( 'Für dieses Produkt gibt es keinen gespeicherten Entwurf.', 'mindoflove-etsy-hub' ) ); }
		$result = ( new MOL_Etsy_Client() )->apply_listing_draft( $id, $drafts[ $id ] );
		if ( is_wp_error( $result ) ) { $this->redirect( $id, 'mol_etsy_error', $result->get_error_message() ); }
		unset( $drafts[ $id ] );
		update_option( self::DRAFT_OPTION, $drafts, false );
		$this->redirect( $id, 'mol_etsy_applied' );
	}

	public function upload_listing_image() {
		$id = isset( $_POST['listing_id'] ) ? absint( $_POST['listing_id'] ) : 0;
		if ( ! current_user_can( 'manage_options' ) || ! $id ) { wp_die( esc_html__( 'Keine Berechtigung.', 'mindoflove-etsy-hub' ), 403 ); }
		check_admin_referer( 'mol_upload_listing_image_' . $id );
		if ( empty( $_FILES['listing_image'] ) || ! is_array( $_FILES['listing_image'] ) || UPLOAD_ERR_OK !== absint( $_FILES['listing_image']['error'] ) ) {
			$this->redirect( $id, 'mol_etsy_error', __( 'Bitte wähle ein gültiges Bild aus.', 'mindoflove-etsy-hub' ) );
		}

		$file = $_FILES['listing_image'];
		if ( empty( $file['tmp_name'] ) || empty( $file['name'] ) || absint( $file['size'] ) > 20 * MB_IN_BYTES ) {
			$this->redirect( $id, 'mol_etsy_error', __( 'Das Bild fehlt oder ist größer als 20 MB.', 'mindoflove-etsy-hub' ) );
		}

		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
		$allowed = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );
		if ( empty( $check['type'] ) || ! in_array( $check['type'], $allowed, true ) ) {
			$this->redirect( $id, 'mol_etsy_error', __( 'Erlaubt sind JPG, PNG, GIF und WebP.', 'mindoflove-etsy-hub' ) );
		}

		$file['type'] = $check['type'];
		$item = $this->find_item( MOL_Catalog::get_items(), $id );
		$current_image_count = $item ? count( $this->get_images( $item ) ) : 0;
		$rank = isset( $_POST['image_rank'] ) ? absint( $_POST['image_rank'] ) : $current_image_count + 1;
		if ( $rank < 1 || $rank > min( 20, $current_image_count + 1 ) ) {
			$this->redirect( $id, 'mol_etsy_error', __( 'Die gewünschte Bildposition ist ungültig. Bitte zuerst synchronisieren und erneut versuchen.', 'mindoflove-etsy-hub' ) );
		}
		$result = ( new MOL_Etsy_Client() )->upload_listing_image( $id, $file, $rank );
		if ( is_wp_error( $result ) ) { $this->redirect( $id, 'mol_etsy_error', $result->get_error_message() ); }
		$this->redirect( $id, 'mol_image_uploaded' );
	}

	public function upload_listing_video() {
		$id = isset( $_POST['listing_id'] ) ? absint( $_POST['listing_id'] ) : 0;
		if ( ! current_user_can( 'manage_options' ) || ! $id ) { wp_die( esc_html__( 'Keine Berechtigung.', 'mindoflove-etsy-hub' ), 403 ); }
		check_admin_referer( 'mol_upload_listing_video_' . $id );
		if ( empty( $_FILES['listing_video'] ) || ! is_array( $_FILES['listing_video'] ) || UPLOAD_ERR_OK !== absint( $_FILES['listing_video']['error'] ) ) {
			$this->redirect( $id, 'mol_etsy_error', __( 'Bitte wähle ein gültiges Video aus.', 'mindoflove-etsy-hub' ) );
		}
		$file = $_FILES['listing_video'];
		if ( empty( $file['tmp_name'] ) || empty( $file['name'] ) || absint( $file['size'] ) > 100 * MB_IN_BYTES ) {
			$this->redirect( $id, 'mol_etsy_error', __( 'Das Video fehlt oder ist größer als 100 MB.', 'mindoflove-etsy-hub' ) );
		}
		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
		$allowed = array( 'video/mp4', 'video/quicktime', 'video/x-flv', 'audio/aac', 'video/x-msvideo', 'video/3gpp', 'video/mpeg' );
		if ( empty( $check['type'] ) || ! in_array( $check['type'], $allowed, true ) ) {
			$this->redirect( $id, 'mol_etsy_error', __( 'Erlaubt sind MP4, MOV, FLV, AAC, AVI, 3GP und MPEG.', 'mindoflove-etsy-hub' ) );
		}
		$item = $this->find_item( MOL_Catalog::get_items(), $id );
		if ( $item && count( $this->get_videos( $item ) ) >= 2 ) {
			$this->redirect( $id, 'mol_etsy_error', __( 'Beide Video-Plätze sind bereits belegt. Bitte zuerst synchronisieren, falls sich das Angebot bei Etsy geändert hat.', 'mindoflove-etsy-hub' ) );
		}
		$file['type'] = $check['type'];
		$result = ( new MOL_Etsy_Client() )->upload_listing_video( $id, $file );
		if ( is_wp_error( $result ) ) { $this->redirect( $id, 'mol_etsy_error', $result->get_error_message() ); }
		$this->redirect( $id, 'mol_video_uploaded' );
	}

	private function redirect( $id, $notice, $error = '' ) { if ( $error ) { set_transient( 'mol_etsy_apply_error_' . get_current_user_id(), sanitize_text_field( $error ), 5 * MINUTE_IN_SECONDS ); } wp_safe_redirect( add_query_arg( array( 'page' => 'mindoflove-product-drafts', 'listing_id' => $id, $notice => '1' ), admin_url( 'admin.php' ) ) ); exit; }

	private function get_drafts() { $drafts = get_option( self::DRAFT_OPTION, array() ); return is_array( $drafts ) ? $drafts : array(); }
	private function get_images( $item ) {
		$images = ! empty( $item['images'] ) && is_array( $item['images'] ) ? array_values( array_filter( array_map( 'esc_url_raw', $item['images'] ) ) ) : array();
		if ( empty( $images ) && ! empty( $item['image'] ) ) { $images[] = esc_url_raw( $item['image'] ); }
		return $images;
	}
	private function get_gallery( $item ) {
		$gallery = array();
		if ( ! empty( $item['gallery'] ) && is_array( $item['gallery'] ) ) {
			foreach ( $item['gallery'] as $image ) {
				if ( ! is_array( $image ) || empty( $image['url'] ) ) { continue; }
				$gallery[] = array(
					'url' => esc_url_raw( $image['url'] ),
					'rank' => max( 1, absint( isset( $image['rank'] ) ? $image['rank'] : count( $gallery ) + 1 ) ),
				);
			}
		}
		if ( empty( $gallery ) ) {
			foreach ( $this->get_images( $item ) as $number => $url ) {
				$gallery[] = array( 'url' => $url, 'rank' => $number + 1 );
			}
		}
		usort( $gallery, static function( $left, $right ) { return $left['rank'] <=> $right['rank']; } );
		return $gallery;
	}
	private function get_videos( $item ) {
		$videos = ! empty( $item['videos'] ) && is_array( $item['videos'] ) ? $item['videos'] : array();
		return array_values( array_filter( $videos, 'is_array' ) );
	}
	private function find_item( $items, $id ) { foreach ( $items as $item ) { if ( $id === absint( $item['listing_id'] ) ) { return $item; } } return false; }
}
