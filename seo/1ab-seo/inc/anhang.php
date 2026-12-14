<?php
/**
 * Anhangsseiten (Bild-Einzelseiten) leiten dauerhaft auf den Beitrag oder die Datei weiter (ab 0.17.0).
 * Ersetzt die Yoast-Einstellung „Anhangsseiten weiterleiten“: ohne sie entstehen dünne Seiten ohne eigenen Inhalt.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ziel für einen Anhang: der veröffentlichte Beitrag, in dem er steht, sonst die Datei selbst.
 *
 * @param int $anhang_id Anhang.
 * @return string Adresse oder leer.
 */
function ab_seo_anhang_ziel( $anhang_id ) {
	$anhang = get_post( (int) $anhang_id );
	if ( ! $anhang ) {
		return '';
	}
	$eltern = (int) $anhang->post_parent;
	if ( $eltern && 'publish' === get_post_status( $eltern ) ) {
		return (string) get_permalink( $eltern );
	}
	return (string) wp_get_attachment_url( (int) $anhang_id );
}

add_action(
	'template_redirect',
	function () {
		if ( ab_seo_fremdes_seo() || ! is_attachment() ) {
			return;
		}
		$ziel = ab_seo_anhang_ziel( get_queried_object_id() );
		if ( '' !== $ziel ) {
			wp_redirect( $ziel, 301, '1AB SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect -- Ziel kommt von WordPress selbst (Beitrag oder Datei, kann auf einem CDN liegen).
			exit;
		}
	},
	1
);
