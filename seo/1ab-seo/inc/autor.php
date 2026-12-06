<?php
/**
 * Autor: Daten aus dem Benutzerprofil (Name, Biografie, Foto) für Autorenbox und Schema.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Daten eines Autors.
 *
 * @param int $uid Benutzer-ID.
 * @return array name, text, link, bild (Adresse), bild_id
 */
function ab_seo_autor_daten( $uid ) {
	$p     = ab_seo_profil();
	$uid   = (int) $uid;
	$name  = $uid ? (string) get_the_author_meta( 'display_name', $uid ) : '';
	$text  = $uid ? trim( (string) get_the_author_meta( 'description', $uid ) ) : '';
	$foto  = $uid ? (int) get_user_meta( $uid, 'ab_seo_foto', true ) : 0;
	$seite = get_page_by_path( $p['autor_seite'] );
	$bild  = '';
	if ( $foto ) {
		$src = wp_get_attachment_image_src( $foto, 'medium' );
		$bild = $src ? $src[0] : '';
		if ( ! $bild ) {
			$foto = 0;
		}
	}
	return array(
		'name'    => '' !== $name ? $name : $p['autor'],
		'text'    => '' !== $text ? $text : $p['autor_text'],
		'link'    => $seite ? get_permalink( $seite ) : '',
		'bild'    => $bild,
		'bild_id' => $foto,
	);
}

/**
 * Felder im Benutzerprofil.
 *
 * @param WP_User $user Benutzer.
 */
function ab_seo_profil_felder( $user ) {
	if ( ! current_user_can( 'edit_user', $user->ID ) ) {
		return;
	}
	$foto = (int) get_user_meta( $user->ID, 'ab_seo_foto', true );
	echo '<h2>Autorenbox (1AB SEO)</h2><table class="form-table" role="presentation"><tr><th><label for="ab_seo_foto">Autorenfoto (Nummer aus der Mediathek)</label></th><td>';
	echo '<input type="number" min="0" class="regular-text" name="ab_seo_foto" id="ab_seo_foto" value="' . esc_attr( $foto ? (string) $foto : '' ) . '">';
	echo '<p class="description">Die Nummer des Bildes steht in der Mediathek in der Adresszeile (post=…). Der Text der Autorenbox ist das Feld „Biografische Angaben“ oben. Beides erscheint am Ende jedes Artikels und im Schema.</p>';
	if ( $foto ) {
		echo wp_get_attachment_image( $foto, array( 80, 80 ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- WordPress-Funktion.
	}
	echo '</td></tr></table>';
}
add_action( 'show_user_profile', 'ab_seo_profil_felder' );
add_action( 'edit_user_profile', 'ab_seo_profil_felder' );

/**
 * Felder speichern.
 *
 * @param int $uid Benutzer-ID.
 */
function ab_seo_profil_speichern( $uid ) {
	if ( ! current_user_can( 'edit_user', $uid ) || ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'update-user_' . $uid ) ) {
		return;
	}
	$id = isset( $_POST['ab_seo_foto'] ) ? absint( wp_unslash( $_POST['ab_seo_foto'] ) ) : 0;
	if ( $id && 'attachment' !== get_post_type( $id ) ) {
		$id = 0;
	}
	if ( $id ) {
		update_user_meta( $uid, 'ab_seo_foto', $id );
	} else {
		delete_user_meta( $uid, 'ab_seo_foto' );
	}
}
add_action( 'personal_options_update', 'ab_seo_profil_speichern' );
add_action( 'edit_user_profile_update', 'ab_seo_profil_speichern' );
