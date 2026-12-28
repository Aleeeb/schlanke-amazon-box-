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
		'begriffe_lesen'  => array(
			'titel'    => 'Kategorien und Schlagwörter lesen',
			'text'     => 'Listet Kategorien oder Schlagwörter mit Anzahl.',
			'felder'   => array(
				'art'   => array(
					'type' => 'string',
					'enum' => array( 'category', 'post_tag' ),
				),
				'seite' => $seite,
			),
			'pflicht'  => array( 'art' ),
			'schreibt' => false,
			'tu'       => 'ab_anb_w_begriffe',
		),
		'kommentare_lesen' => array(
			'titel'    => 'Kommentare lesen',
			'text'     => 'Listet freigegebene Kommentare (ohne E-Mail und IP), neueste zuerst, je 50.',
			'felder'   => array(
				'beitrag' => $id,
				'seite'   => $seite,
			),
			'pflicht'  => array(),
			'schreibt' => false,
			'tu'       => 'ab_anb_w_kommentare',
		),
		'medien_hochladen' => array(
			'titel'    => 'Bild hochladen',
			'text'     => 'Lädt ein Bild (JPEG, PNG, GIF, WebP, bis 10 MB) hoch. Es ist NICHT öffentlich, bis ein Mensch es freigibt oder den Beitrag damit veröffentlicht; die Antwort enthält das HTML für den Entwurf. Entweder „url“ (https, nur static.inaturalist.org, inaturalist-open-data.s3.amazonaws.com, upload.wikimedia.org oder die eigene Seite) oder „daten“ (Base64, höchstens ca. 650 KB). „alt“ und „quelle“ (Urheber, Lizenz, Adresse) sind Pflicht. Videos werden nicht hochgeladen, sondern als iFrame eingebunden.',
			'felder'   => array(
				'url'       => array(
					'type'      => 'string',
					'maxLength' => 500,
				),
				'daten'     => array(
					'type'      => 'string',
					'maxLength' => 900000,
				),
				'dateiname' => array(
					'type'      => 'string',
					'maxLength' => 100,
				),
				'titel'     => $titel,
				'alt'       => array(
					'type'      => 'string',
					'maxLength' => 200,
				),
				'quelle'    => array(
					'type'      => 'string',
					'maxLength' => 500,
				),
			),
			'pflicht'  => array( 'alt', 'quelle' ),
			'schreibt' => true,
			'tu'       => 'ab_anb_w_hochladen',
		),
		'seo_lesen'       => array(
			'titel'    => 'SEO-Felder lesen',
			'text'     => 'Liest die 1AB-SEO-Felder eines Inhalts (Titel, Beschreibung, Keyword, Synonyme, noindex, canonical, Eckpfeiler).',
			'felder'   => array( 'id' => $id ),
			'pflicht'  => array( 'id' ),
			'schreibt' => false,
			'tu'       => 'ab_anb_w_seo',
		),
		'weiterleitungen_lesen' => array(
			'titel'    => 'Weiterleitungen lesen',
			'text'     => 'Liest die Weiterleitungsliste von 1AB SEO.',
			'felder'   => array(),
			'pflicht'  => array(),
			'schreibt' => false,
			'tu'       => 'ab_anb_w_weiterleitungen',
		),
		'widgets_lesen'   => array(
			'titel'    => 'Widgets lesen',
			'text'     => 'Seitenleisten und Fußbereiche mit ihren Widgets (Art, Titel, Text/HTML).',
			'felder'   => array(),
			'pflicht'  => array(),
			'schreibt' => false,
			'tu'       => 'ab_anb_w_widgets',
		),
		'zusatz_css_lesen' => array(
			'titel'    => 'Zusätzliches CSS lesen',
			'text'     => 'Liest das Zusatz-CSS aus dem Customizer.',
			'felder'   => array(),
			'pflicht'  => array(),
			'schreibt' => false,
			'tu'       => 'ab_anb_w_css',
		),
		'entwurf_anlegen' => array(
			'titel'    => 'Entwurf anlegen',
			'text'     => 'Legt einen neuen Entwurf an. Mit „kopie_von“ wird der Text eines veröffentlichten Inhalts übernommen, um dort Änderungen vorzuschlagen. Veröffentlichen kann nur ein Mensch. Videos: nur als iFrame mit src https://www.youtube-nocookie.com/embed/ID oder https://player.vimeo.com/video/ID, andere iFrames werden abgelehnt. Erlaubt sind außerdem picture/source, figure, Klassen, data-Attribute und sichere style-Angaben; style-Tags und script-Tags werden entfernt (Zusatz-CSS und Skripte gehören ins Theme).',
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

/** Darf dieser Inhalt gelesen werden? Mit „Alles verwalten“ auch fremde Entwürfe und Geplantes. */
function ab_anb_lesbar( $p ) {
	if ( ! $p instanceof WP_Post || ! in_array( $p->post_type, array( 'page', 'post' ), true ) ) {
		return false;
	}
	if ( ab_anb_jetzt( 'verwalten' ) ) {
		return in_array( $p->post_status, array( 'publish', 'draft', 'pending', 'future' ), true ) && '' === $p->post_password;
	}
	return ( 'publish' === $p->post_status && '' === $p->post_password ) || ab_anb_eigener_entwurf( $p );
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
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
	);
	if ( isset( $a['status'] ) && 'entwurf' === $a['status'] ) {
		$q['post_status'] = 'draft';
		if ( ab_anb_jetzt( 'verwalten' ) ) {
			$q['post_status'] = array( 'draft', 'pending', 'future' );
		} else {
			$q['author'] = get_current_user_id();
		}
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
			'status'    => $p->post_status,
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
			'id'        => (int) $m->term_id,
			'name'      => $m->name,
			'ort'       => isset( $orte[ $m->term_id ] ) ? $orte[ $m->term_id ] : '',
			'eintraege' => $e,
		);
	}
	return array( 'menues' => $l );
}

function ab_anb_w_begriffe( array $a ) {
	$t = get_terms(
		array(
			'taxonomy'   => $a['art'],
			'hide_empty' => false,
			'number'     => 50,
			'offset'     => ( ( isset( $a['seite'] ) ? $a['seite'] : 1 ) - 1 ) * 50,
		)
	);
	if ( is_wp_error( $t ) ) {
		return new WP_Error( 'fehlt', 'Nicht lesbar.' );
	}
	$l = array();
	foreach ( $t as $b ) {
		$l[] = array(
			'id'     => (int) $b->term_id,
			'name'   => $b->name,
			'slug'   => $b->slug,
			'anzahl' => (int) $b->count,
			'unter'  => (int) $b->parent,
		);
	}
	return array( 'ergebnisse' => $l );
}

function ab_anb_w_kommentare( array $a ) {
	$q = array(
		'status'  => 'approve',
		'number'  => 50,
		'offset'  => ( ( isset( $a['seite'] ) ? $a['seite'] : 1 ) - 1 ) * 50,
		'orderby' => 'comment_date_gmt',
		'order'   => 'DESC',
	);
	if ( isset( $a['beitrag'] ) ) {
		$q['post_id'] = $a['beitrag'];
	}
	$l = array();
	foreach ( get_comments( $q ) as $c ) {
		if ( ! ab_anb_lesbar( get_post( (int) $c->comment_post_ID ) ) ) {
			continue;
		}
		$l[] = array(
			'id'      => (int) $c->comment_ID,
			'beitrag' => (int) $c->comment_post_ID,
			'autor'   => $c->comment_author,
			'zeit'    => $c->comment_date_gmt . ' UTC',
			'text'    => mb_substr( $c->comment_content, 0, 2000 ),
		);
	}
	return array( 'ergebnisse' => $l );
}

function ab_anb_w_seo( array $a ) {
	$p = get_post( $a['id'] );
	if ( ! ab_anb_lesbar( $p ) ) {
		return new WP_Error( 'fehlt', 'Nicht gefunden oder nicht freigegeben.' );
	}
	$r = array( 'id' => $p->ID );
	foreach ( array( 'titel', 'beschr', 'keyword', 'synonyme', 'zusatz', 'noindex', 'canonical', 'eckpfeiler' ) as $k ) {
		$r[ $k ] = (string) get_post_meta( $p->ID, '_ab_seo_' . $k, true );
	}
	return $r;
}

function ab_anb_w_weiterleitungen() {
	return array( 'liste' => mb_substr( (string) get_option( 'ab_seo_weiterleitungen', '' ), 0, AB_ANB_STUECK ) );
}

function ab_anb_w_widgets() {
	$ausgabe = array();
	foreach ( (array) get_option( 'sidebars_widgets', array() ) as $bereich => $ids ) {
		if ( ! is_array( $ids ) || 'wp_inactive_widgets' === $bereich || 'array_version' === $bereich ) {
			continue;
		}
		$liste = array();
		foreach ( $ids as $wid ) {
			if ( ! is_string( $wid ) || ! preg_match( '~^(.+)-(\d+)$~D', $wid, $m ) ) {
				continue;
			}
			$opt = (array) get_option( 'widget_' . $m[1], array() );
			$w   = isset( $opt[ (int) $m[2] ] ) && is_array( $opt[ (int) $m[2] ] ) ? $opt[ (int) $m[2] ] : array();
			$e   = array( 'id' => $wid );
			foreach ( array( 'title', 'text', 'content' ) as $k ) {
				if ( isset( $w[ $k ] ) && is_string( $w[ $k ] ) ) {
					$e[ $k ] = mb_substr( $w[ $k ], 0, 5000 );
				}
			}
			$liste[] = $e;
		}
		$ausgabe[ $bereich ] = $liste;
	}
	return array( 'bereiche' => $ausgabe );
}

const AB_ANB_BILD_BYTES  = 10485760;
const AB_ANB_UPLOADS_STD = 20;

/** Erlaubte Quellen für „url“. */
function ab_anb_bild_hosts() {
	return array( 'static.inaturalist.org', 'inaturalist-open-data.s3.amazonaws.com', 'upload.wikimedia.org', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
}

function ab_anb_w_hochladen( array $a ) {
	global $wpdb;
	if ( isset( $a['url'] ) === isset( $a['daten'] ) ) {
		return new WP_Error( 'quelle', 'Entweder „url“ oder „daten“ angeben.' );
	}
	$pt = ab_anb_t( 'protokoll' );
	$n  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $pt WHERE was = %s AND zeit > %d", 'medien_hochladen', time() - 3600 ) ); // phpcs:ignore
	if ( $n >= AB_ANB_UPLOADS_STD ) {
		return new WP_Error( 'limit', 'Zu viele Uploads in dieser Stunde.' );
	}
	if ( isset( $a['url'] ) ) {
		$p = wp_parse_url( $a['url'] );
		if ( ! $p || empty( $p['scheme'] ) || 'https' !== $p['scheme'] || empty( $p['host'] ) || isset( $p['user'] ) || isset( $p['port'] ) || ! in_array( strtolower( $p['host'] ), ab_anb_bild_hosts(), true ) ) {
			return new WP_Error( 'host', 'Nur https-Adressen von static.inaturalist.org, inaturalist-open-data.s3.amazonaws.com, upload.wikimedia.org und der eigenen Seite sind erlaubt.' );
		}
		$r = wp_safe_remote_get(
			$a['url'],
			array(
				'timeout'             => 15,
				'redirection'         => 0,
				'limit_response_size' => AB_ANB_BILD_BYTES + 1,
			)
		);
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return new WP_Error( 'abruf', 'Der Abruf des Bildes ist fehlgeschlagen.' );
		}
		$roh = wp_remote_retrieve_body( $r );
	} else {
		$roh = base64_decode( $a['daten'], true ); // phpcs:ignore
		if ( false === $roh ) {
			return new WP_Error( 'daten', 'Ungültige Base64-Daten.' );
		}
	}
	if ( '' === $roh || strlen( $roh ) > AB_ANB_BILD_BYTES ) {
		return new WP_Error( 'groesse', 'Das Bild ist leer oder größer als 10 MB.' );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php'; // wp_tempnam ist bei REST-Aufrufen sonst nicht geladen.
	$tmp = wp_tempnam( 'abanb' );
	if ( ! $tmp || false === file_put_contents( $tmp, $roh ) ) { // phpcs:ignore
		return new WP_Error( 'temp', 'Zwischenspeichern fehlgeschlagen.' );
	}
	unset( $roh );
	$gi    = @getimagesize( $tmp ); // phpcs:ignore
	$typen = array(
		IMAGETYPE_JPEG => 'jpg',
		IMAGETYPE_PNG  => 'png',
		IMAGETYPE_GIF  => 'gif',
		IMAGETYPE_WEBP => 'webp',
	);
	if ( ! $gi || ! isset( $typen[ $gi[2] ] ) || $gi[0] > 6000 || $gi[1] > 6000 || $gi[0] * $gi[1] > 25000000 ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'bild', 'Nur JPEG, PNG, GIF oder WebP bis 6000 px und 25 Megapixel.' );
	}
	$wartend = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . ab_anb_t( 'bild' ) . ' WHERE medium = 0' ); // phpcs:ignore
	if ( $wartend >= AB_ANB_WARTEND_MAX ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'voll', 'Zu viele Bilder warten auf Freigabe. Bitte zuerst in WordPress freigeben oder verwerfen.' );
	}
	$basis      = isset( $a['dateiname'] ) ? sanitize_file_name( pathinfo( $a['dateiname'], PATHINFO_FILENAME ) ) : '';
	$basis      = '' !== $basis ? mb_substr( $basis, 0, 100 ) : 'bild';
	$quelle     = wp_strip_all_tags( $a['quelle'] );
	$alt        = wp_strip_all_tags( $a['alt'] );
	$schluessel = bin2hex( random_bytes( 16 ) );
	$ok         = $wpdb->insert(
		ab_anb_t( 'bild' ),
		array(
			'schluessel' => $schluessel,
			'daten'      => base64_encode( (string) file_get_contents( $tmp ) ), // phpcs:ignore
			'name'       => $basis . '.' . $typen[ $gi[2] ],
			'titel'      => isset( $a['titel'] ) ? wp_strip_all_tags( $a['titel'] ) : $basis,
			'alt'        => $alt,
			'quelle'     => $quelle,
			'zeit'       => time(),
		)
	);
	wp_delete_file( $tmp );
	if ( ! $ok ) {
		return new WP_Error( 'speichern', 'Speichern fehlgeschlagen.' );
	}
	$url = ab_anb_bild_adresse( $schluessel );
	if ( ab_anb_jetzt( 'verwalten' ) ) {
		$medium = ab_anb_bild_freigeben( $schluessel );
		if ( ! $medium ) {
			return new WP_Error( 'speichern', 'Das Bild ließ sich nicht in die Mediathek legen.' );
		}
		$url = wp_get_attachment_url( $medium );
		return array(
			'id'      => $medium,
			'adresse' => $url,
			'breite'  => (int) $gi[0],
			'hoehe'   => (int) $gi[1],
			'html'    => '<figure class="wp-block-image"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . $medium . '"/><figcaption>' . esc_html( $quelle ) . '</figcaption></figure>',
		);
	}
	return array(
		'wartet_auf_freigabe' => true,
		'adresse'             => $url,
		'breite'              => (int) $gi[0],
		'hoehe'               => (int) $gi[1],
		'html'                => '<figure class="wp-block-image"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-wartet-' . $schluessel . '"/><figcaption>' . esc_html( $quelle ) . '</figcaption></figure>',
		'hinweis'             => 'Noch nicht öffentlich. „html“ unverändert in einen Entwurf setzen. Das Bild wird öffentlich, sobald ein Mensch es freigibt oder den Beitrag veröffentlicht.',
	);
}

/** Erlaubte iFrame-Adressen (beide werden von 1AB Speed erst nach Klick geladen). */
function ab_anb_iframe_ok( $src ) {
	return 1 === preg_match( '~^https://www\.youtube-nocookie\.com/embed/[A-Za-z0-9_-]{6,15}(?:\?[A-Za-z0-9_=&%.-]{0,100})?$~D', $src )
		|| 1 === preg_match( '~^https://player\.vimeo\.com/video/\d{5,12}(?:\?[A-Za-z0-9_=&%.-]{0,100})?$~D', $src );
}

/**
 * Text bereinigen wie bei „Beitrag“, zusätzlich iFrames nur von den erlaubten Adressen.
 *
 * @param string $html   Eingabe.
 * @param bool   $streng true: fremde iFrames ergeben einen Fehler, false: sie werden entfernt (bei Kopien).
 * @return string|WP_Error
 */
function ab_anb_inhalt_pruefen( $html, $streng = true ) {
	$erlaubt           = wp_kses_allowed_html( 'post' );
	$erlaubt['iframe'] = array(
		'src'             => true,
		'width'           => true,
		'height'          => true,
		'title'           => true,
		'loading'         => true,
		'allowfullscreen' => true,
		'frameborder'     => true,
		'class'           => true,
		'referrerpolicy'  => true,
	);
	// Für Galerien und Bilder in mehreren Formaten: <picture> und <source> (nur Adressen und Maße, kein Skript).
	$erlaubt['picture'] = array(
		'class' => true,
		'id'    => true,
	);
	$erlaubt['source']  = array(
		'srcset' => true,
		'sizes'  => true,
		'media'  => true,
		'type'   => true,
		'width'  => true,
		'height' => true,
	);
	$sauber            = wp_kses( $html, $erlaubt, wp_allowed_protocols() );
	$fehler            = false;
	$sauber            = preg_replace_callback(
		'~<iframe\b[^>]*>(?:\s*</iframe>)?~i',
		static function ( $m ) use ( &$fehler ) {
			// Wie der Browser lesen, nicht per Suchmuster: „src“ kann auch in einem anderen Attribut stehen.
			$tag = new WP_HTML_Tag_Processor( $m[0] );
			$src = $tag->next_tag( 'iframe' ) ? $tag->get_attribute( 'src' ) : null;
			if ( is_string( $src ) && ab_anb_iframe_ok( $src ) ) {
				return $m[0];
			}
			$fehler = true;
			return '';
		},
		$sauber
	);
	if ( $fehler && $streng ) {
		return new WP_Error( 'iframe', 'iFrame nicht erlaubt. Erlaubt sind nur https://www.youtube-nocookie.com/embed/ID und https://player.vimeo.com/video/ID.' );
	}
	return $sauber;
}
function ab_anb_w_css() {
	return array( 'css' => mb_substr( (string) wp_get_custom_css(), 0, AB_ANB_STUECK ) );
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
	$gewollt = $inhalt;
	$inhalt  = ab_anb_inhalt_pruefen( $inhalt, ! isset( $a['kopie_von'] ) );
	if ( is_wp_error( $inhalt ) ) {
		return $inhalt;
	}
	kses_remove_filters(); // Der Text ist oben schon geprüft (iFrames nur von der Liste).
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'      => $a['typ'],
				'post_status'    => 'draft', // Fest. Es gibt kein Feld für den Status.
				'post_author'    => get_current_user_id(),
				'post_title'     => wp_strip_all_tags( $a['titel'] ),
				'post_content'   => $inhalt,
				'post_excerpt'   => wp_kses_post( $auszug ),
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			)
		),
		true
	);
	kses_init_filters();
	return is_wp_error( $id ) ? new WP_Error( 'speichern', 'Speichern fehlgeschlagen.' ) : ab_anb_gespeichert( $id, $gewollt );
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
	$gewollt = $inhalt;
	$inhalt  = ab_anb_inhalt_pruefen( $inhalt, true );
	if ( is_wp_error( $inhalt ) ) {
		return $inhalt;
	}
	kses_remove_filters(); // Der Text ist oben schon geprüft (iFrames nur von der Liste).
	$id = wp_update_post(
		wp_slash(
			array(
				'ID'           => $p->ID,
				'post_status'  => 'draft',
				'post_title'   => isset( $a['titel'] ) ? wp_strip_all_tags( $a['titel'] ) : $p->post_title,
				'post_content' => $inhalt,
				'post_excerpt' => isset( $a['auszug'] ) ? wp_kses_post( $a['auszug'] ) : $p->post_excerpt,
			)
		),
		true
	);
	kses_init_filters();
	return is_wp_error( $id ) ? new WP_Error( 'speichern', 'Speichern fehlgeschlagen.' ) : ab_anb_gespeichert( $id, $gewollt );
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
