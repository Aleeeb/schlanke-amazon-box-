<?php
/**
 * Werkzeuge für Claude. Nur Lesen und eigene Entwürfe.
 * Gelesen wird: Veröffentlichtes ohne Passwortschutz und die eigenen Entwürfe des Kontos „Claude“.
 *
 * @package AB_ANB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AB_ANB_STUECK = 40000;

function ab_anb_werkzeuge() {
	$seite = array(
		'type'        => 'integer',
		'minimum'     => 1,
		'maximum'     => 1000,
		'description' => 'Seite der Ergebnisse, je 50',
	);
	$typ   = array(
		'type'        => 'string',
		'enum'        => array( 'page', 'post' ),
		'description' => 'page = Seite, post = Beitrag',
	);
	$id    = array(
		'type'    => 'integer',
		'minimum' => 1,
	);
	$suche = array(
		'type'      => 'string',
		'maxLength' => 200,
	);
	$titel = array(
		'type'      => 'string',
		'maxLength' => 300,
	);
	$html  = array(
		'type'        => 'string',
		'maxLength'   => 500000,
		'description' => 'HTML oder Block-Markup',
	);
	$ausz  = array(
		'type'      => 'string',
		'maxLength' => 2000,
	);
	return array(
		'zustand'         => array(
			'titel'    => 'Zustand der Website',
			'text'     => 'Versionen von WordPress, PHP, Theme und Plugins, Anzahl der Inhalte.',
			'felder'   => array(),
			'pflicht'  => array(),
			'schreibt' => false,
			'tu'       => 'ab_anb_w_zustand',
		),
		'inhalte_suchen'  => array(
			'titel'    => 'Inhalte suchen',
			'text'     => 'Listet veröffentlichte Seiten und Beiträge oder (status=entwurf) die eigenen Entwürfe.',
			'felder'   => array(
				'suche'  => $suche,
				'typ'    => $typ,
				'status' => array(
					'type' => 'string',
					'enum' => array( 'veroeffentlicht', 'entwurf' ),
				),
				'seite'  => $seite,
			),
			'pflicht'  => array(),
			'schreibt' => false,
			'tu'       => 'ab_anb_w_suchen',
		),
		'inhalt_lesen'    => array(
			'titel'    => 'Inhalt lesen',
			'text'     => 'Liest den Rohtext einer Seite oder eines Beitrags. Lange Texte kommen in Stücken, weiter mit „ab“.',
			'felder'   => array(
				'id' => $id,
				'ab' => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
			),
			'pflicht'  => array( 'id' ),
			'schreibt' => false,
			'tu'       => 'ab_anb_w_lesen',
		),
		'medien_suchen'   => array(
			'titel'    => 'Medien suchen',
			'text'     => 'Listet Bilder mit Adresse, Größe und Alternativtext.',
			'felder'   => array(
				'suche' => $suche,
				'seite' => $seite,
			),
			'pflicht'  => array(),
			'schreibt' => false,
			'tu'       => 'ab_anb_w_medien',
		),
		'menues_lesen'    => array(
			'titel'    => 'Menüs lesen',
			'text'     => 'Alle Menüs mit Einträgen.',
			'felder'   => array(),
			'pflicht'  => array(),
			'schreibt' => false,
			'tu'       => 'ab_anb_w_menues',
		),
		'entwurf_anlegen' => array(
			'titel'    => 'Entwurf anlegen',
			'text'     => 'Legt einen neuen Entwurf an. Mit „kopie_von“ wird der Text eines veröffentlichten Inhalts übernommen, um dort Änderungen vorzuschlagen. Veröffentlichen kann nur ein Mensch.',
			'felder'   => array(
				'typ'       => $typ,
				'titel'     => $titel,
				'inhalt'    => $html,
				'auszug'    => $ausz,
				'kopie_von' => $id,
			),
			'pflicht'  => array( 'typ', 'titel' ),
			'schreibt' => true,
			'tu'       => 'ab_anb_w_anlegen',
		),
		'entwurf_aendern' => array(
			'titel'    => 'Eigenen Entwurf ändern',
			'text'     => 'Ändert einen eigenen Entwurf. „stand“ ist der Wert aus inhalt_lesen. Für kleine Änderungen „suchen“ (muss genau einmal vorkommen) und „ersetzen“ statt „inhalt“ verwenden.',
			'felder'   => array(
				'id'       => $id,
				'stand'    => array(
					'type'      => 'string',
					'maxLength' => 40,
				),
				'titel'    => $titel,
				'inhalt'   => $html,
				'auszug'   => $ausz,
				'suchen'   => $html,
				'ersetzen' => $html,
			),
			'pflicht'  => array( 'id', 'stand' ),
			'schreibt' => true,
			'tu'       => 'ab_anb_w_aendern',
		),
	);
}

/** Darf dieser Inhalt gelesen werden? */
function ab_anb_lesbar( $p ) {
	return $p instanceof WP_Post && in_array( $p->post_type, array( 'page', 'post' ), true )
		&& ( ( 'publish' === $p->post_status && '' === $p->post_password ) || ab_anb_eigener_entwurf( $p ) );
}

function ab_anb_eigener_entwurf( $p ) {
	return $p instanceof WP_Post && in_array( $p->post_type, array( 'page', 'post' ), true )
		&& 'draft' === $p->post_status && (int) $p->post_author === get_current_user_id() && get_current_user_id() > 0;
}

/** Prüfwert, damit Änderungen anderer nicht überschrieben werden. */
function ab_anb_stand( WP_Post $p ) {
	return substr( hash( 'sha256', $p->post_modified_gmt . '|' . $p->post_title . '|' . $p->post_excerpt . '|' . $p->post_content ), 0, 24 );
}

function ab_anb_w_zustand() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$aktiv   = (array) get_option( 'active_plugins', array() );
	$plugins = array();
	foreach ( get_plugins() as $datei => $d ) {
		$plugins[] = array(
			'name'    => $d['Name'],
			'version' => $d['Version'],
			'aktiv'   => in_array( $datei, $aktiv, true ),
		);
	}
	$th = wp_get_theme();
	return array(
		'adresse'   => home_url(),
		'name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		'sprache'   => get_bloginfo( 'language' ),
		'wordpress' => get_bloginfo( 'version' ),
		'php'       => PHP_VERSION,
		'theme'     => $th->get( 'Name' ) . ' ' . $th->get( 'Version' ),
		'plugins'   => $plugins,
		'seiten'    => (int) wp_count_posts( 'page' )->publish,
		'beitraege' => (int) wp_count_posts( 'post' )->publish,
	);
}

function ab_anb_w_suchen( array $a ) {
	$q = array(
		'post_type'           => isset( $a['typ'] ) ? $a['typ'] : array( 'page', 'post' ),
		'posts_per_page'      => 50,
		'paged'               => isset( $a['seite'] ) ? $a['seite'] : 1,
		'orderby'             => 'modified',
		'order'               => 'DESC',
		'ignore_sticky_posts' => true,
		'post_status'         => 'publish',
		'has_password'        => false,
	);
	if ( isset( $a['status'] ) && 'entwurf' === $a['status'] ) {
		$q['post_status'] = 'draft';
		$q['author']      = get_current_user_id();
	}
	if ( isset( $a['suche'] ) && '' !== trim( $a['suche'] ) ) {
		$q['s'] = $a['suche'];
	}
	$w = new WP_Query( $q );
	$l = array();
	foreach ( $w->posts as $p ) {
		if ( ! ab_anb_lesbar( $p ) ) {
			continue; // Zweite Prüfung, falls ein anderes Plugin die Abfrage verändert.
		}
		$l[] = array(
			'id'        => $p->ID,
			'typ'       => $p->post_type,
			'titel'     => $p->post_title,
			'adresse'   => get_permalink( $p ),
			'geaendert' => $p->post_modified_gmt . ' UTC',
			'zeichen'   => mb_strlen( $p->post_content ),
		);
	}
	return array(
		'gesamt'    => (int) $w->found_posts,
		'ergebnisse' => $l,
	);
}

function ab_anb_w_lesen( array $a ) {
	$p = get_post( $a['id'] );
	if ( ! ab_anb_lesbar( $p ) ) {
		return new WP_Error( 'fehlt', 'Nicht gefunden oder nicht freigegeben.' );
	}
	$ab  = isset( $a['ab'] ) ? $a['ab'] : 0;
	$len = mb_strlen( $p->post_content );
	return array(
		'id'         => $p->ID,
		'typ'        => $p->post_type,
		'status'     => $p->post_status,
		'titel'      => $p->post_title,
		'auszug'     => $p->post_excerpt,
		'adresse'    => get_permalink( $p ),
		'geaendert'  => $p->post_modified_gmt . ' UTC',
		'stand'      => ab_anb_stand( $p ),
		'titelbild'  => (int) get_post_thumbnail_id( $p ),
		'zeichen'    => $len,
		'ab'         => $ab,
		'weiter_ab'  => $ab + AB_ANB_STUECK < $len ? $ab + AB_ANB_STUECK : null,
		'inhalt'     => mb_substr( $p->post_content, $ab, AB_ANB_STUECK ),
	);
}

function ab_anb_w_medien( array $a ) {
	$q = array(
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'post_mime_type' => 'image',
		'posts_per_page' => 50,
		'paged'          => isset( $a['seite'] ) ? $a['seite'] : 1,
	);
	if ( isset( $a['suche'] ) && '' !== trim( $a['suche'] ) ) {
		$q['s'] = $a['suche'];
	}
	$w = new WP_Query( $q );
	$l = array();
	foreach ( $w->posts as $p ) {
		// Bilder, die an einem nicht freigegebenen Inhalt hängen, bleiben außen vor.
		if ( 'attachment' !== $p->post_type || ( $p->post_parent && get_post( $p->post_parent ) && ! ab_anb_lesbar( get_post( $p->post_parent ) ) ) ) {
			continue;
		}
		$m   = wp_get_attachment_metadata( $p->ID );
		$l[] = array(
			'id'      => $p->ID,
			'titel'   => $p->post_title,
			'adresse' => wp_get_attachment_url( $p->ID ),
			'alt'     => (string) get_post_meta( $p->ID, '_wp_attachment_image_alt', true ),
			'breite'  => isset( $m['width'] ) ? (int) $m['width'] : 0,
			'hoehe'   => isset( $m['height'] ) ? (int) $m['height'] : 0,
		);
	}
	return array(
		'gesamt'     => (int) $w->found_posts,
		'ergebnisse' => $l,
	);
}

function ab_anb_w_menues() {
	$orte = array_flip( array_filter( (array) get_nav_menu_locations() ) );
	$l    = array();
	foreach ( wp_get_nav_menus() as $m ) {
		$e = array();
		foreach ( (array) wp_get_nav_menu_items( $m->term_id ) as $i ) {
			if ( ! is_object( $i ) || 'publish' !== $i->post_status ) {
				continue;
			}
			$e[] = array(
				'id'      => (int) $i->ID,
				'unter'   => (int) $i->menu_item_parent,
				'titel'   => $i->title,
				'adresse' => $i->url,
			);
		}
		$l[] = array(
			'name'      => $m->name,
			'ort'       => isset( $orte[ $m->term_id ] ) ? $orte[ $m->term_id ] : '',
			'eintraege' => $e,
		);
	}
	return array( 'menues' => $l );
}

function ab_anb_w_anlegen( array $a ) {
	$inhalt = isset( $a['inhalt'] ) ? $a['inhalt'] : '';
	$auszug = isset( $a['auszug'] ) ? $a['auszug'] : '';
	if ( isset( $a['kopie_von'] ) ) {
		if ( '' !== $inhalt ) {
			return new WP_Error( 'beides', 'Entweder „inhalt“ oder „kopie_von“ angeben.' );
		}
		$v = get_post( $a['kopie_von'] );
		if ( ! ab_anb_lesbar( $v ) ) {
			return new WP_Error( 'fehlt', 'Vorlage nicht gefunden oder nicht freigegeben.' );
		}
		$inhalt = $v->post_content;
		$auszug = '' !== $auszug ? $auszug : $v->post_excerpt;
	}
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'      => $a['typ'],
				'post_status'    => 'draft', // Fest. Es gibt kein Feld für den Status.
				'post_author'    => get_current_user_id(),
				'post_title'     => $a['titel'],
				'post_content'   => $inhalt,
				'post_excerpt'   => $auszug,
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			)
		),
		true
	);
	return is_wp_error( $id ) ? new WP_Error( 'speichern', 'Speichern fehlgeschlagen.' ) : ab_anb_gespeichert( $id, $inhalt );
}

function ab_anb_w_aendern( array $a ) {
	$p = get_post( $a['id'] );
	if ( ! ab_anb_eigener_entwurf( $p ) || ! current_user_can( 'edit_post', $p->ID ) ) {
		return new WP_Error( 'recht', 'Nur eigene Entwürfe können geändert werden.' );
	}
	if ( ! hash_equals( ab_anb_stand( $p ), $a['stand'] ) ) {
		return new WP_Error( 'stand', 'Der Entwurf wurde inzwischen geändert. Bitte neu lesen.' );
	}
	$inhalt = $p->post_content;
	if ( isset( $a['suchen'] ) || isset( $a['ersetzen'] ) ) {
		if ( isset( $a['inhalt'] ) || ! isset( $a['suchen'], $a['ersetzen'] ) || '' === $a['suchen'] ) {
			return new WP_Error( 'felder', '„suchen“ und „ersetzen“ gehören zusammen und schließen „inhalt“ aus.' );
		}
		if ( 1 !== substr_count( $inhalt, $a['suchen'] ) ) {
			return new WP_Error( 'suchen', 'Der gesuchte Text kommt nicht genau einmal vor.' );
		}
		$inhalt = str_replace( $a['suchen'], $a['ersetzen'], $inhalt );
	} elseif ( isset( $a['inhalt'] ) ) {
		$inhalt = $a['inhalt'];
	}
	$id = wp_update_post(
		wp_slash(
			array(
				'ID'           => $p->ID,
				'post_status'  => 'draft',
				'post_title'   => isset( $a['titel'] ) ? $a['titel'] : $p->post_title,
				'post_content' => $inhalt,
				'post_excerpt' => isset( $a['auszug'] ) ? $a['auszug'] : $p->post_excerpt,
			)
		),
		true
	);
	return is_wp_error( $id ) ? new WP_Error( 'speichern', 'Speichern fehlgeschlagen.' ) : ab_anb_gespeichert( $id, $inhalt );
}

/** Antwort nach dem Speichern, mit Hinweis, falls WordPress unsicheres HTML entfernt hat. */
function ab_anb_gespeichert( $id, $gewollt ) {
	clean_post_cache( $id );
	$p = get_post( $id );
	$r = array(
		'id'         => $p->ID,
		'status'     => $p->post_status,
		'stand'      => ab_anb_stand( $p ),
		'bearbeiten' => admin_url( 'post.php?post=' . $p->ID . '&action=edit' ),
	);
	if ( $p->post_content !== $gewollt ) {
		$r['hinweis'] = 'WordPress hat den Text beim Speichern verändert (z. B. Skripte, Stile oder Rahmen entfernt). Vor dem Übernehmen vergleichen.';
	}
	return $r;
}
