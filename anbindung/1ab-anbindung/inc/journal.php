<?php
/**
 * Änderungsprotokoll mit Rückgängig. Jede Änderung merkt sich den Stand davor.
 * Zurückgenommen wird nur, wenn seitdem niemand sonst etwas geändert hat. Gelöscht wird dabei nichts:
 * Neu Angelegtes wird zum Entwurf oder kommt zu den inaktiven Widgets.
 *
 * @package AB_ANB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Aktuellen Stand lesen. $art: beitrag, seo, medium, menue, widget, option, css, etsy. */
function ab_anb_lies( $art, $ziel ) {
	switch ( $art ) {
		case 'beitrag':
			clean_post_cache( (int) $ziel );
			$p = get_post( (int) $ziel );
			if ( ! $p ) {
				return null;
			}
			$k = wp_get_object_terms( $p->ID, 'category', array( 'fields' => 'ids' ) );
			$s = wp_get_object_terms( $p->ID, 'post_tag', array( 'fields' => 'names' ) );
			return array(
				'titel'        => $p->post_title,
				'inhalt'       => $p->post_content,
				'auszug'       => $p->post_excerpt,
				'status'       => $p->post_status,
				'datum'        => $p->post_date,
				'titelbild'    => (int) get_post_thumbnail_id( $p->ID ),
				'kategorien'   => is_wp_error( $k ) ? array() : array_map( 'intval', $k ),
				'schlagwoerter' => is_wp_error( $s ) ? array() : array_values( $s ),
			);
		case 'seo':
			$r = array();
			foreach ( AB_ANB_SEO as $f ) {
				$r[ $f ] = (string) get_post_meta( (int) $ziel, '_ab_seo_' . $f, true );
			}
			return $r;
		case 'medium':
			$p = get_post( (int) $ziel );
			return $p ? array(
				'titel'        => $p->post_title,
				'beschriftung' => $p->post_excerpt,
				'alt'          => (string) get_post_meta( $p->ID, '_wp_attachment_image_alt', true ),
			) : null;
		case 'menue':
			clean_post_cache( (int) $ziel );
			$p = get_post( (int) $ziel );
			if ( ! $p || 'nav_menu_item' !== $p->post_type ) {
				return null;
			}
			$m = wp_get_object_terms( $p->ID, 'nav_menu', array( 'fields' => 'ids' ) );
			$i = wp_setup_nav_menu_item( $p );
			return array(
				'menue'        => is_wp_error( $m ) || ! $m ? 0 : (int) $m[0],
				'status'       => $p->post_status,
				'titel'        => $p->post_title,
				'beschreibung' => $p->post_content,
				'attr'         => $p->post_excerpt,
				'position'     => (int) $p->menu_order,
				'typ'          => (string) $i->type,
				'objekt'       => (string) $i->object,
				'objekt_id'    => (int) $i->object_id,
				'unter'        => (int) $i->menu_item_parent,
				'adresse'      => 'custom' === $i->type ? (string) $i->url : '',
				'ziel'         => (string) $i->target,
				'klassen'      => implode( ' ', (array) $i->classes ),
				'xfn'          => (string) $i->xfn,
			);
		case 'widget':
			if ( ! preg_match( '~^(.+)-(\d+)$~D', (string) $ziel, $m ) ) {
				return null;
			}
			wp_cache_delete( 'alloptions', 'options' );
			$o = (array) get_option( 'widget_' . $m[1], array() );
			if ( ! isset( $o[ (int) $m[2] ] ) ) {
				return null;
			}
			$bereich  = '';
			$position = 0;
			foreach ( (array) get_option( 'sidebars_widgets', array() ) as $b => $ids ) {
				$p = is_array( $ids ) ? array_search( $ziel, $ids, true ) : false;
				if ( false !== $p ) {
					$bereich  = $b;
					$position = (int) $p;
					break;
				}
			}
			return array(
				'instanz'  => $o[ (int) $m[2] ],
				'bereich'  => $bereich,
				'position' => $position,
			);
		case 'option':
			wp_cache_delete( $ziel, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			$leer = new stdClass();
			$w    = get_option( $ziel, $leer );
			return $w === $leer ? array( 'da' => false ) : array(
				'da'   => true,
				'wert' => $w,
			);
		case 'css':
			return (string) wp_get_custom_css();
		case 'etsy':
			return ab_anb_etsy_stand( (int) $ziel );
	}
	return null;
}

/** Stand schreiben. $wert null = neu Angelegtes wieder wegnehmen. @return true|WP_Error */
function ab_anb_schreib( $art, $ziel, $wert ) {
	switch ( $art ) {
		case 'beitrag':
			$d = array( 'ID' => (int) $ziel );
			if ( null === $wert ) {
				$d['post_status'] = 'draft';
			} else {
				$d += array(
					'post_title'   => $wert['titel'],
					'post_content' => $wert['inhalt'],
					'post_excerpt' => $wert['auszug'],
					'post_status'  => $wert['status'],
				);
				if ( '' !== $wert['datum'] && 'draft' !== $wert['status'] ) {
					$d['post_date']     = $wert['datum'];
					$d['post_date_gmt'] = get_gmt_from_date( $wert['datum'] );
					$d['edit_date']     = true;
				}
			}
			kses_remove_filters(); // Vorher mit ab_anb_html_pruefen geprüft (oder früherer Stand beim Rückgängigmachen).
			$r = wp_update_post( wp_slash( $d ), true );
			kses_init();
			if ( is_wp_error( $r ) ) {
				return new WP_Error( 'speichern', 'Speichern fehlgeschlagen: ' . $r->get_error_message() );
			}
			if ( null !== $wert ) {
				if ( $wert['titelbild'] ) {
					set_post_thumbnail( (int) $ziel, $wert['titelbild'] );
				} else {
					delete_post_thumbnail( (int) $ziel );
				}
				if ( 'post' === get_post_type( (int) $ziel ) ) {
					wp_set_post_categories( (int) $ziel, $wert['kategorien'] );
					wp_set_post_tags( (int) $ziel, wp_slash( $wert['schlagwoerter'] ) );
				}
			}
			return true;
		case 'seo':
			foreach ( AB_ANB_SEO as $f ) {
				if ( '' === $wert[ $f ] ) {
					delete_post_meta( (int) $ziel, '_ab_seo_' . $f );
				} else {
					update_post_meta( (int) $ziel, '_ab_seo_' . $f, wp_slash( $wert[ $f ] ) );
				}
			}
			clean_post_cache( (int) $ziel );
			return true;
		case 'medium':
			kses_remove_filters();
			$r = wp_update_post(
				wp_slash(
					array(
						'ID'           => (int) $ziel,
						'post_title'   => $wert['titel'],
						'post_excerpt' => $wert['beschriftung'],
					)
				),
				true
			);
			kses_init();
			update_post_meta( (int) $ziel, '_wp_attachment_image_alt', wp_slash( $wert['alt'] ) );
			return is_wp_error( $r ) ? new WP_Error( 'speichern', 'Speichern fehlgeschlagen.' ) : true;
		case 'menue':
			if ( null === $wert ) {
				$r = wp_update_post( array( 'ID' => (int) $ziel, 'post_status' => 'draft' ), true );
				return is_wp_error( $r ) ? $r : true;
			}
			$r = ab_anb_menue_schreiben( $wert['menue'], (int) $ziel, $wert );
			return is_wp_error( $r ) ? $r : true;
		case 'widget':
			preg_match( '~^(.+)-(\d+)$~D', (string) $ziel, $m );
			$o = (array) get_option( 'widget_' . $m[1], array() );
			if ( null !== $wert ) {
				$o[ (int) $m[2] ] = $wert['instanz'];
				update_option( 'widget_' . $m[1], $o );
			}
			$bereich = null === $wert ? 'wp_inactive_widgets' : ( '' !== $wert['bereich'] ? $wert['bereich'] : 'wp_inactive_widgets' );
			$alle    = (array) get_option( 'sidebars_widgets', array() );
			foreach ( $alle as $b => $ids ) {
				if ( is_array( $ids ) ) {
					$alle[ $b ] = array_values( array_diff( $ids, array( $ziel ) ) );
				}
			}
			$liste = isset( $alle[ $bereich ] ) && is_array( $alle[ $bereich ] ) ? $alle[ $bereich ] : array();
			array_splice( $liste, null === $wert ? count( $liste ) : $wert['position'], 0, array( $ziel ) );
			$alle[ $bereich ] = $liste;
			update_option( 'sidebars_widgets', $alle );
			return true;
		case 'option':
			if ( empty( $wert['da'] ) ) {
				delete_option( $ziel );
			} else {
				update_option( $ziel, $wert['wert'] );
			}
			return true;
		case 'css':
			kses_remove_filters();
			$r = wp_update_custom_css_post( (string) $wert );
			kses_init();
			return is_wp_error( $r ) ? new WP_Error( 'speichern', 'CSS konnte nicht gespeichert werden.' ) : true;
		case 'etsy':
			return ab_anb_etsy_schreiben( (int) $ziel, $wert );
	}
	return new WP_Error( 'art', 'Unbekannte Art.' );
}

function ab_anb_pruefwert( $stand ) {
	return hash( 'sha256', (string) wp_json_encode( $stand ) );
}

/** Eine Änderung vermerken. Rückgabe: Nummer. */
function ab_anb_merken( $art, $ziel, $vorher, $nachher ) {
	global $wpdb;
	$wpdb->insert(
		ab_anb_t( 'aenderung' ),
		array(
			'zeit'    => time(),
			'familie' => ab_anb_jetzt( 'familie' ),
			'art'     => $art,
			'ziel'    => (string) $ziel,
			'vorher'  => base64_encode( serialize( $vorher ) ), // phpcs:ignore -- eigene Werte, unverändert zurücklesbar.
			'nachher' => ab_anb_pruefwert( $nachher ),
		)
	);
	return (int) $wpdb->insert_id;
}

/**
 * Ändern und vermerken. Ohne gespeicherten Vorher-Stand wird nichts geändert.
 *
 * @return array|WP_Error
 */
function ab_anb_aendere( $art, $ziel, $neu ) {
	global $wpdb;
	$vorher = ab_anb_lies( $art, $ziel );
	if ( is_wp_error( $vorher ) ) {
		return $vorher;
	}
	$nr = ab_anb_merken( $art, $ziel, $vorher, $neu );
	if ( ! $nr ) {
		return new WP_Error( 'protokoll', 'Das Änderungsprotokoll ist nicht beschreibbar. Es wurde nichts geändert.' );
	}
	$r   = ab_anb_schreib( $art, $ziel, $neu );
	$ist = ab_anb_lies( $art, $ziel );
	if ( is_wp_error( $ist ) ) {
		$ist = $neu;
	}
	if ( ab_anb_pruefwert( $ist ) === ab_anb_pruefwert( $vorher ) ) {
		$wpdb->delete( ab_anb_t( 'aenderung' ), array( 'id' => $nr ) );
		return is_wp_error( $r ) ? $r : array( 'geaendert' => false );
	}
	$wpdb->update( ab_anb_t( 'aenderung' ), array( 'nachher' => ab_anb_pruefwert( $ist ) ), array( 'id' => $nr ) );
	return is_wp_error( $r ) ? $r : array(
		'geaendert' => true,
		'aenderung' => $nr,
	);
}

/** @return true|WP_Error */
function ab_anb_zuruecknehmen( $nr ) {
	global $wpdb;
	$z = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ab_anb_t( 'aenderung' ) . ' WHERE id = %d', $nr ), ARRAY_A ); // phpcs:ignore
	if ( ! $z || (int) $z['zurueck'] ) {
		return new WP_Error( 'fehlt', 'Diese Änderung gibt es nicht oder sie ist schon zurückgenommen.' );
	}
	$ist = ab_anb_lies( $z['art'], $z['ziel'] );
	if ( is_wp_error( $ist ) ) {
		return $ist;
	}
	if ( ! hash_equals( $z['nachher'], ab_anb_pruefwert( $ist ) ) ) {
		return new WP_Error( 'inzwischen', 'Seitdem wurde dort noch etwas geändert. Zuerst die neueren Änderungen zurücknehmen oder von Hand prüfen.' );
	}
	$vorher = unserialize( (string) base64_decode( $z['vorher'] ), array( 'allowed_classes' => array( 'stdClass' ) ) ); // phpcs:ignore
	$r      = ab_anb_schreib( $z['art'], $z['ziel'], $vorher );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$wpdb->update( ab_anb_t( 'aenderung' ), array( 'zurueck' => 1 ), array( 'id' => $nr ) );
	return true;
}

/** Die letzten Änderungen. */
function ab_anb_aenderungen( $anzahl = 50 ) {
	global $wpdb;
	$l = $wpdb->get_results( $wpdb->prepare( 'SELECT id, zeit, art, ziel, zurueck FROM ' . ab_anb_t( 'aenderung' ) . ' ORDER BY id DESC LIMIT %d', $anzahl ) ); // phpcs:ignore
	return $l ? $l : array();
}
