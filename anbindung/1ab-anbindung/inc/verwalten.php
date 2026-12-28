<?php
/**
 * Werkzeuge für Verbindungen mit „Alles verwalten“: schreiben und veröffentlichen.
 * Welche Verbindung das darf, entscheidet allein ein Administrator auf der Einstellungsseite oder beim Verbinden.
 *
 * @package AB_ANB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AB_ANB_SEO = array( 'titel', 'beschr', 'keyword', 'synonyme', 'zusatz', 'noindex', 'canonical', 'eckpfeiler' );

/* ------------------------------------------------- Wer darf verwalten */

/** Die Verbindung, für die gerade ein Werkzeug läuft. */
function ab_anb_jetzt( $was, $setzen = null ) {
	static $j = array( 'familie' => '', 'verwalten' => false );
	if ( null !== $setzen ) {
		$j[ $was ] = $setzen;
	}
	return $j[ $was ];
}

/** Freigaben stehen getrennt von den Schlüsseln: Erneuern und Updates lassen Verbindungen unberührt. */
function ab_anb_freigaben() {
	$l = get_option( 'ab_anb_verwalten', array() );
	return is_array( $l ) ? $l : array();
}

function ab_anb_verwaltet( $familie ) {
	return isset( ab_anb_freigaben()[ $familie ] );
}

function ab_anb_freigeben( $familie, $ja ) {
	$l = ab_anb_freigaben();
	if ( $ja ) {
		$l[ $familie ] = array( 'wer' => get_current_user_id(), 'zeit' => time() );
	} else {
		unset( $l[ $familie ] );
	}
	update_option( 'ab_anb_verwalten', $l, false );
}

/* ------------------------------------------------- Werkzeugliste */

function ab_anb_werkzeuge_verwalten() {
	$id    = array( 'type' => 'integer', 'minimum' => 1 );
	$kurz  = array( 'type' => 'string', 'maxLength' => 300 );
	$lang  = array( 'type' => 'string', 'maxLength' => 500000 );
	$zahl  = array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 100000 );
	$liste = array( 'type' => 'array', 'items' => array( 'type' => 'string', 'maxLength' => 200 ), 'maxItems' => 30 );
	$w     = static function ( $titel, $text, array $felder, array $pflicht, $tu, $schreibt = true ) {
		return compact( 'titel', 'text', 'felder', 'pflicht', 'schreibt', 'tu' ) + array( 'verwalten' => true );
	};
	return array(
		'inhalt_speichern'        => $w(
			'Seite oder Beitrag speichern und veröffentlichen',
			'Ändert eine Seite oder einen Beitrag oder legt neu an (ohne „id“). „status“ veroeffentlicht, entwurf oder geplant (mit „datum“, Ortszeit JJJJ-MM-TT HH:MM). Beim Ändern ist „stand“ aus inhalt_lesen Pflicht; ohne „status“ bleibt der Status. Kleine Änderungen mit „suchen“ (genau einmal) und „ersetzen“. Vorhandenes HTML bleibt, neue Skripte, Formulare oder fremde iFrames werden abgelehnt. Änderungen sind sofort öffentlich und lassen sich mit rueckgaengig zurücknehmen.',
			array( 'id' => $id, 'stand' => $kurz, 'typ' => array( 'type' => 'string', 'enum' => array( 'page', 'post' ) ), 'titel' => $kurz, 'inhalt' => $lang, 'suchen' => $lang, 'ersetzen' => $lang, 'auszug' => array( 'type' => 'string', 'maxLength' => 2000 ), 'status' => array( 'type' => 'string', 'enum' => array( 'veroeffentlicht', 'entwurf', 'geplant' ) ), 'datum' => $kurz, 'slug' => $kurz, 'titelbild' => $zahl, 'kategorien' => $liste, 'schlagwoerter' => $liste ),
			array(),
			'ab_anb_w_inhalt_speichern'
		),
		'seo_speichern'           => $w( 'SEO-Felder speichern', 'Setzt die 1AB-SEO-Felder eines Inhalts. Nur genannte Felder ändern sich, leerer Text entfernt ein Feld.', array( 'id' => $id ) + array_fill_keys( AB_ANB_SEO, array( 'type' => 'string', 'maxLength' => 1000 ) ), array( 'id' ), 'ab_anb_w_seo_speichern' ),
		'medium_aendern'          => $w( 'Bildangaben ändern', 'Ändert Titel, Alternativtext oder Beschriftung eines Bildes.', array( 'id' => $id, 'titel' => $kurz, 'alt' => $kurz, 'beschriftung' => array( 'type' => 'string', 'maxLength' => 1000 ) ), array( 'id' ), 'ab_anb_w_medium' ),
		'menue_eintrag'           => $w( 'Menüeintrag ändern', 'aktion neu (menue, titel und seite_id oder adresse), aendern (id) oder entfernen (id; wird ausgeblendet, nicht gelöscht). Kennungen aus menues_lesen.', array( 'aktion' => array( 'type' => 'string', 'enum' => array( 'neu', 'aendern', 'entfernen' ) ), 'menue' => $id, 'id' => $id, 'titel' => $kurz, 'adresse' => $kurz, 'seite_id' => $id, 'unter' => $zahl, 'position' => $zahl, 'klassen' => $kurz ), array( 'aktion' ), 'ab_anb_w_menue' ),
		'widget_speichern'        => $w( 'Widget ändern', 'aktion aendern (id, z. B. custom_html-3), neu (art custom_html, text oder block, und bereich) oder entfernen (kommt zu den inaktiven). Kennungen aus widgets_lesen.', array( 'aktion' => array( 'type' => 'string', 'enum' => array( 'neu', 'aendern', 'entfernen' ) ), 'id' => $kurz, 'art' => array( 'type' => 'string', 'enum' => array( 'custom_html', 'text', 'block' ) ), 'bereich' => $kurz, 'position' => $zahl, 'titel' => $kurz, 'text' => $lang ), array( 'aktion' ), 'ab_anb_w_widget' ),
		'css_speichern'           => $w( 'Zusätzliches CSS speichern', 'Ersetzt das Zusatz-CSS („css“) oder ändert eine Stelle („suchen“ genau einmal, „ersetzen“). „anhaengen“ fügt am Ende an. Fremde Adressen und @import sind gesperrt.', array( 'css' => $lang, 'suchen' => $lang, 'ersetzen' => $lang, 'anhaengen' => $lang ), array(), 'ab_anb_w_css_speichern' ),
		'weiterleitungen_speichern' => $w( 'Weiterleitungen speichern', 'Fügt Weiterleitungen für 1AB SEO hinzu („neu“: je Zeile „/alt → /neu“) oder entfernt die Zeilen mit diesen alten Pfaden („entfernen“). Ziele nur auf der eigenen Seite.', array( 'neu' => array( 'type' => 'string', 'maxLength' => 5000 ), 'entfernen' => $liste ), array(), 'ab_anb_w_weiterleitungen_speichern' ),
		'einstellungen_lesen'     => $w( 'Einstellungen lesen', 'Ohne „name“: Liste der freigegebenen Einstellungen von Theme und 1AB-Plugins. Mit „name“ (und „feld“): Wert als JSON.', array( 'name' => $kurz, 'feld' => $kurz, 'ab' => $zahl ), array(), 'ab_anb_w_einstellungen', false ),
		'einstellung_speichern'   => $w( 'Einstellung speichern', 'Ändert eine freigegebene Einstellung. „wert_json“ ist der neue Wert als JSON, mit „feld“ nur dieses Feld. Vorher mit einstellungen_lesen den Aufbau ansehen. Schlüssel, Passwörter, Mailadressen und Partner-Kennungen sind gesperrt.', array( 'name' => $kurz, 'feld' => $kurz, 'wert_json' => $lang ), array( 'name', 'wert_json' ), 'ab_anb_w_einstellung_speichern' ),
		'statistik_lesen'         => $w( 'Statistik lesen', 'Zusammengefasste Zahlen aus 1AB Statistik (Menschen): Aufrufe und Besucher je Tag, Seiten, Herkunft, Geräte, Länder, Klickziele. Auf der Zentrale für alle Websites, mit „seite“ (Domain) für eine.', array( 'tage' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 366 ), 'seite' => $kurz ), array(), 'ab_anb_w_statistik', false ),
		'aenderungen_lesen'       => $w( 'Änderungen ansehen', 'Die letzten 50 Änderungen mit Nummer, Art und Ziel.', array(), array(), 'ab_anb_w_aenderungen', false ),
		'rueckgaengig'            => $w( 'Änderung zurücknehmen', 'Nimmt eine Änderung (Nummer) zurück, wenn dort seitdem nichts anderes geändert wurde.', array( 'aenderung' => $id ), array( 'aenderung' ), 'ab_anb_w_rueckgaengig' ),
		'pakete_lesen'            => $w( 'Eigene Pakete ansehen', 'Installierte und verfügbare Versionen der 1AB-Plugins und des Themes.', array(), array(), 'ab_anb_w_pakete', false ),
		'paket_aktualisieren'     => $w( 'Eigenes Paket aktualisieren', 'Spielt die neuere Version aus dem eigenen Repository ein (mit Prüfsumme). Nur auf ausdrücklichen Wunsch; nicht mit rueckgaengig rücknehmbar.', array( 'paket' => array( 'type' => 'string', 'enum' => array( 'affiliate', 'speed', 'spamschutz', 'seo', 'statistik', 'theme' ) ) ), array( 'paket' ), 'ab_anb_w_paket_aktualisieren' ),
		'etsy_angebote_lesen'     => $w( 'Etsy-Angebote lesen', 'Angebote aus dem Etsy Hub. Ohne „id“: Liste mit Titeln. Mit „id“: aktueller Titel, Beschreibung und Tags direkt von Etsy.', array( 'id' => $id, 'seite' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100 ) ), array(), 'ab_anb_w_etsy_lesen', false ),
		'etsy_angebot_speichern'  => $w( 'Etsy-Angebot ändern', 'Ändert Titel (bis 140 Zeichen), Beschreibung oder Tags (bis 13, je 20 Zeichen) eines Angebots. Sofort öffentlich bei Etsy.', array( 'id' => $id, 'titel' => array( 'type' => 'string', 'maxLength' => 140 ), 'beschreibung' => array( 'type' => 'string', 'maxLength' => 20000 ), 'tags' => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'maxLength' => 20 ), 'maxItems' => 13 ) ), array( 'id' ), 'ab_anb_w_etsy_speichern' ),
	);
}

/* ------------------------------------------------- Inhalte */

function ab_anb_w_inhalt_speichern( array $a ) {
	$alt_p = null;
	if ( isset( $a['id'] ) ) {
		$alt_p = get_post( $a['id'] );
		if ( ! ab_anb_lesbar( $alt_p ) ) {
			return new WP_Error( 'fehlt', 'Nicht gefunden oder nicht änderbar.' );
		}
		if ( ! isset( $a['stand'] ) || ! hash_equals( ab_anb_stand( $alt_p ), $a['stand'] ) ) {
			return new WP_Error( 'stand', 'Bitte zuerst neu lesen: „stand“ fehlt oder der Inhalt wurde inzwischen geändert.' );
		}
		$alt = ab_anb_lies( 'beitrag', $alt_p->ID );
	} else {
		if ( ! isset( $a['typ'], $a['titel'] ) ) {
			return new WP_Error( 'felder', 'Für Neues sind „typ“ und „titel“ nötig.' );
		}
		$alt = array( 'titel' => '', 'inhalt' => '', 'auszug' => '', 'status' => 'draft', 'datum' => '', 'titelbild' => 0, 'kategorien' => array(), 'schlagwoerter' => array() );
	}
	$neu = $alt;
	if ( isset( $a['suchen'] ) || isset( $a['ersetzen'] ) ) {
		if ( isset( $a['inhalt'] ) || ! isset( $a['suchen'], $a['ersetzen'] ) || '' === $a['suchen'] ) {
			return new WP_Error( 'felder', '„suchen“ und „ersetzen“ gehören zusammen und schließen „inhalt“ aus.' );
		}
		if ( 1 !== substr_count( $alt['inhalt'], $a['suchen'] ) ) {
			return new WP_Error( 'suchen', 'Der gesuchte Text kommt nicht genau einmal vor.' );
		}
		$neu['inhalt'] = str_replace( $a['suchen'], $a['ersetzen'], $alt['inhalt'] );
	} elseif ( isset( $a['inhalt'] ) ) {
		$neu['inhalt'] = $a['inhalt'];
	}
	if ( isset( $a['titel'] ) ) {
		$neu['titel'] = wp_strip_all_tags( $a['titel'] );
	}
	if ( isset( $a['auszug'] ) ) {
		$neu['auszug'] = wp_kses_post( $a['auszug'] );
	}
	foreach ( array( ab_anb_html_pruefen( $neu['inhalt'], $alt['inhalt'] ), ab_anb_partner_pruefen( $neu['inhalt'] . ' ' . $neu['auszug'], $alt['inhalt'] . ' ' . $alt['auszug'] ) ) as $x ) {
		if ( is_wp_error( $x ) ) {
			return $x;
		}
	}
	if ( isset( $a['status'] ) ) {
		$neu['status'] = array( 'veroeffentlicht' => 'publish', 'entwurf' => 'draft', 'geplant' => 'future' )[ $a['status'] ];
		if ( 'publish' === $neu['status'] && 'publish' !== $alt['status'] ) {
			$neu['datum'] = current_time( 'mysql' );
		}
	}
	if ( isset( $a['datum'] ) || 'future' === $neu['status'] ) {
		$d = isset( $a['datum'] ) ? date_create_immutable_from_format( '!Y-m-d H:i', $a['datum'], wp_timezone() ) : false;
		if ( isset( $a['datum'] ) ? ! $d : 'future' !== $alt['status'] ) {
			return new WP_Error( 'datum', '„datum“ fehlt oder hat nicht die Form JJJJ-MM-TT HH:MM.' );
		}
		if ( $d ) {
			if ( 'future' === $neu['status'] && $d->getTimestamp() <= time() ) {
				return new WP_Error( 'datum', 'Zum Planen muss „datum“ in der Zukunft liegen.' );
			}
			$neu['datum'] = $d->format( 'Y-m-d H:i:s' );
		}
	}
	if ( isset( $a['titelbild'] ) ) {
		if ( $a['titelbild'] && ! wp_attachment_is_image( $a['titelbild'] ) ) {
			return new WP_Error( 'titelbild', 'Das Titelbild ist kein Bild aus der Mediathek.' );
		}
		$neu['titelbild'] = $a['titelbild'];
	}
	if ( isset( $a['kategorien'] ) ) {
		$neu['kategorien'] = array();
		foreach ( $a['kategorien'] as $name ) {
			$t = get_term_by( 'name', wp_strip_all_tags( $name ), 'category' );
			if ( ! $t ) {
				return new WP_Error( 'kategorie', 'Kategorie „' . $name . '“ gibt es nicht (siehe begriffe_lesen).' );
			}
			$neu['kategorien'][] = (int) $t->term_id;
		}
	}
	if ( isset( $a['schlagwoerter'] ) ) {
		$neu['schlagwoerter'] = array_map( 'wp_strip_all_tags', $a['schlagwoerter'] );
	}

	$neu_angelegt = ! $alt_p;
	if ( $neu_angelegt ) {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => $a['typ'],
					'post_status'    => 'draft',
					'post_author'    => get_current_user_id(),
					'post_title'     => $neu['titel'],
					'post_name'      => isset( $a['slug'] ) ? sanitize_title( $a['slug'] ) : '',
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'speichern', 'Anlegen fehlgeschlagen.' );
		}
		$r = ab_anb_schreib( 'beitrag', $id, $neu );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		// Rückgängig macht Neues zum Entwurf, gelöscht wird nichts.
		$r = array( 'geaendert' => true, 'aenderung' => ab_anb_merken( 'beitrag', $id, null, ab_anb_lies( 'beitrag', $id ) ) );
	} else {
		$id = $alt_p->ID;
		$r  = ab_anb_aendere( 'beitrag', $id, $neu );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
	}
	// Von hier stammende Bilder, die noch auf Freigabe warten, mit dem Text veröffentlichen.
	$p = get_post( $id );
	if ( in_array( $p->post_status, array( 'publish', 'future' ), true ) && false !== strpos( $p->post_content, 'action=ab_anb_bild' ) ) {
		ab_anb_bilder_einsetzen( $p );
	}
	clean_post_cache( $id );
	$p = get_post( $id );
	return $r + array(
		'id'      => $id,
		'status'  => $p->post_status,
		'stand'   => ab_anb_stand( $p ),
		'adresse' => get_permalink( $p ),
	);
}

function ab_anb_w_seo_speichern( array $a ) {
	$p = get_post( $a['id'] );
	if ( ! ab_anb_lesbar( $p ) ) {
		return new WP_Error( 'fehlt', 'Nicht gefunden.' );
	}
	$neu = ab_anb_lies( 'seo', $p->ID );
	foreach ( AB_ANB_SEO as $f ) {
		if ( isset( $a[ $f ] ) ) {
			$neu[ $f ] = sanitize_text_field( $a[ $f ] );
		}
	}
	// Ein fremdes „canonical“ würde die Seite in der Suche an andere verschenken.
	if ( isset( $a['canonical'] ) && '' !== $neu['canonical'] ) {
		$h = wp_parse_url( $neu['canonical'], PHP_URL_HOST );
		if ( ! $h || ! ab_anb_host_in( $h, array_merge( AB_ANB_EIGENE, array( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) ) ) {
			return new WP_Error( 'canonical', '„canonical“ darf nur auf eigene Seiten zeigen.' );
		}
	}
	return ab_anb_aendere( 'seo', $p->ID, $neu );
}

function ab_anb_w_medium( array $a ) {
	if ( ! wp_attachment_is_image( $a['id'] ) ) {
		return new WP_Error( 'fehlt', 'Kein Bild aus der Mediathek.' );
	}
	$neu = ab_anb_lies( 'medium', $a['id'] );
	foreach ( array( 'titel', 'alt', 'beschriftung' ) as $f ) {
		if ( isset( $a[ $f ] ) ) {
			$neu[ $f ] = wp_strip_all_tags( $a[ $f ] );
		}
	}
	return ab_anb_aendere( 'medium', $a['id'], $neu );
}

/* ------------------------------------------------- Menüs, Widgets, CSS, Weiterleitungen */

function ab_anb_menue_schreiben( $menue, $eintrag, array $s ) {
	$r = wp_update_nav_menu_item(
		$menue,
		$eintrag,
		wp_slash(
			array(
				'menu-item-title'       => $s['titel'],
				'menu-item-description' => $s['beschreibung'],
				'menu-item-attr-title'  => $s['attr'],
				'menu-item-position'    => $s['position'],
				'menu-item-type'        => $s['typ'],
				'menu-item-object'      => $s['objekt'],
				'menu-item-object-id'   => $s['objekt_id'],
				'menu-item-parent-id'   => $s['unter'],
				'menu-item-url'         => $s['adresse'],
				'menu-item-target'      => $s['ziel'],
				'menu-item-classes'     => $s['klassen'],
				'menu-item-xfn'         => $s['xfn'],
				'menu-item-status'      => $s['status'],
			)
		)
	);
	return $r;
}

function ab_anb_w_menue( array $a ) {
	$neu_angelegt = 'neu' === $a['aktion'];
	if ( $neu_angelegt ) {
		if ( ! isset( $a['menue'] ) || ! wp_get_nav_menu_object( $a['menue'] ) || ( ! isset( $a['seite_id'] ) && ! isset( $a['adresse'], $a['titel'] ) ) ) {
			return new WP_Error( 'felder', 'Nötig sind „menue“ und „seite_id“ oder „adresse“ mit „titel“.' );
		}
		$s = array( 'menue' => $a['menue'], 'status' => 'publish', 'titel' => '', 'beschreibung' => '', 'attr' => '', 'position' => 0, 'typ' => 'custom', 'objekt' => 'custom', 'objekt_id' => 0, 'unter' => 0, 'adresse' => '', 'ziel' => '', 'klassen' => '', 'xfn' => '' );
	} else {
		$s = isset( $a['id'] ) ? ab_anb_lies( 'menue', $a['id'] ) : null;
		if ( ! $s || ! $s['menue'] ) {
			return new WP_Error( 'fehlt', 'Menüeintrag nicht gefunden.' );
		}
	}
	if ( 'entfernen' === $a['aktion'] ) {
		$s['status'] = 'draft';
	} else {
		if ( isset( $a['titel'] ) ) {
			$s['titel'] = wp_strip_all_tags( $a['titel'] );
		}
		if ( isset( $a['seite_id'] ) ) {
			$p = get_post( $a['seite_id'] );
			if ( ! ab_anb_lesbar( $p ) ) {
				return new WP_Error( 'fehlt', 'Zielseite nicht gefunden.' );
			}
			$s = array_merge( $s, array( 'typ' => 'post_type', 'objekt' => $p->post_type, 'objekt_id' => $p->ID, 'adresse' => '' ) );
		} elseif ( isset( $a['adresse'] ) ) {
			$url = esc_url_raw( $a['adresse'] );
			$x   = ab_anb_ziele_pruefen( $url, $s['adresse'] );
			if ( '' === $url || is_wp_error( $x ) ) {
				return is_wp_error( $x ) ? $x : new WP_Error( 'adresse', 'Ungültige Adresse.' );
			}
			$x = ab_anb_partner_pruefen( $url, $s['adresse'] );
			if ( is_wp_error( $x ) ) {
				return $x;
			}
			$s = array_merge( $s, array( 'typ' => 'custom', 'objekt' => 'custom', 'objekt_id' => 0, 'adresse' => $url ) );
		}
		foreach ( array( 'unter', 'position' ) as $f ) {
			if ( isset( $a[ $f ] ) ) {
				$s[ $f ] = $a[ $f ];
			}
		}
		if ( isset( $a['klassen'] ) ) {
			$s['klassen'] = implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', $a['klassen'], -1, PREG_SPLIT_NO_EMPTY ) ) );
		}
		$s['status'] = 'publish';
	}
	if ( ! $neu_angelegt ) {
		return ab_anb_aendere( 'menue', $a['id'], $s );
	}
	$id = ab_anb_menue_schreiben( $s['menue'], 0, $s );
	if ( is_wp_error( $id ) ) {
		return new WP_Error( 'speichern', 'Anlegen fehlgeschlagen.' );
	}
	return array( 'geaendert' => true, 'id' => (int) $id, 'aenderung' => ab_anb_merken( 'menue', $id, null, ab_anb_lies( 'menue', $id ) ) );
}

function ab_anb_w_widget( array $a ) {
	$alle = (array) get_option( 'sidebars_widgets', array() );
	$neu  = 'neu' === $a['aktion'];
	if ( isset( $a['bereich'] ) && ( 'array_version' === $a['bereich'] || ! isset( $alle[ $a['bereich'] ] ) && ! isset( $GLOBALS['wp_registered_sidebars'][ $a['bereich'] ] ) ) ) {
		return new WP_Error( 'bereich', 'Diesen Widget-Bereich gibt es nicht (siehe widgets_lesen).' );
	}
	if ( $neu ) {
		if ( ! isset( $a['art'], $a['bereich'] ) ) {
			return new WP_Error( 'felder', 'Nötig sind „art“ und „bereich“.' );
		}
		$o  = (array) get_option( 'widget_' . $a['art'], array() );
		$nr = max( array_merge( array( 1 ), array_filter( array_keys( $o ), 'is_int' ) ) ) + 1;
		$id = $a['art'] . '-' . $nr;
		$s  = array( 'instanz' => array(), 'bereich' => $a['bereich'], 'position' => isset( $alle[ $a['bereich'] ] ) ? count( $alle[ $a['bereich'] ] ) : 0 );
	} else {
		$id = isset( $a['id'] ) ? $a['id'] : '';
		$s  = ab_anb_lies( 'widget', $id );
		if ( ! $s ) {
			return new WP_Error( 'fehlt', 'Widget nicht gefunden.' );
		}
	}
	$art = preg_replace( '~-\d+$~', '', $id );
	$alt = $s['instanz'];
	if ( 'entfernen' === $a['aktion'] ) {
		$s['bereich'] = 'wp_inactive_widgets';
	} else {
		$feld = 'custom_html' === $art || 'block' === $art ? 'content' : 'text';
		if ( isset( $a['text'] ) ) {
			if ( ! in_array( $art, array( 'custom_html', 'text', 'block' ), true ) ) {
				return new WP_Error( 'art', 'Text lässt sich nur bei HTML-, Text- und Block-Widgets ändern.' );
			}
			$vorher = isset( $alt[ $feld ] ) ? $alt[ $feld ] : '';
			foreach ( array( ab_anb_html_pruefen( $a['text'], $vorher ), ab_anb_ziele_pruefen( $a['text'], $vorher ), ab_anb_partner_pruefen( $a['text'], $vorher ) ) as $x ) {
				if ( is_wp_error( $x ) ) {
					return $x;
				}
			}
			$s['instanz'][ $feld ] = $a['text'];
		}
		if ( isset( $a['titel'] ) ) {
			$s['instanz']['title'] = wp_strip_all_tags( $a['titel'] );
		}
		if ( isset( $a['bereich'] ) ) {
			$s['bereich'] = $a['bereich'];
		}
		if ( isset( $a['position'] ) ) {
			$s['position'] = $a['position'];
		}
	}
	if ( ! $neu ) {
		return ab_anb_aendere( 'widget', $id, $s );
	}
	$o = (array) get_option( 'widget_' . $art, array() );
	$o['_multiwidget'] = 1;
	update_option( 'widget_' . $art, $o );
	ab_anb_schreib( 'widget', $id, $s );
	return array( 'geaendert' => true, 'id' => $id, 'aenderung' => ab_anb_merken( 'widget', $id, null, ab_anb_lies( 'widget', $id ) ) );
}

function ab_anb_w_css_speichern( array $a ) {
	$alt  = ab_anb_lies( 'css', '' );
	$wege = (int) isset( $a['css'] ) + (int) ( isset( $a['suchen'] ) || isset( $a['ersetzen'] ) ) + (int) isset( $a['anhaengen'] );
	if ( 1 !== $wege ) {
		return new WP_Error( 'felder', 'Genau eines angeben: „css“, „suchen“ mit „ersetzen“ oder „anhaengen“.' );
	}
	if ( isset( $a['css'] ) ) {
		$neu = $a['css'];
	} elseif ( isset( $a['anhaengen'] ) ) {
		$neu = rtrim( $alt ) . "\n\n" . $a['anhaengen'];
	} else {
		if ( ! isset( $a['suchen'], $a['ersetzen'] ) || '' === $a['suchen'] || 1 !== substr_count( $alt, $a['suchen'] ) ) {
			return new WP_Error( 'suchen', 'Der gesuchte Text kommt nicht genau einmal vor.' );
		}
		$neu = str_replace( $a['suchen'], $a['ersetzen'], $alt );
	}
	$x = ab_anb_css_pruefen( $neu, $alt );
	return is_wp_error( $x ) ? $x : ab_anb_aendere( 'css', '', $neu );
}

function ab_anb_w_weiterleitungen_speichern( array $a ) {
	$zeilen = preg_split( '/\R/', (string) get_option( 'ab_seo_weiterleitungen', '' ), -1, PREG_SPLIT_NO_EMPTY );
	$pfad   = static function ( $z ) {
		$t = preg_split( '/\s*(?:→|=>|->|\s)\s*/u', trim( $z ), 2 );
		return array( '/' . trim( (string) wp_parse_url( $t[0], PHP_URL_PATH ), '/' ), isset( $t[1] ) ? trim( $t[1] ) : '' );
	};
	foreach ( isset( $a['entfernen'] ) ? $a['entfernen'] : array() as $weg ) {
		$w      = $pfad( $weg )[0];
		$zeilen = array_values( array_filter( $zeilen, static function ( $z ) use ( $pfad, $w ) { return '#' === trim( $z )[0] || $pfad( $z )[0] !== $w; } ) );
	}
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	foreach ( preg_split( '/\R/', isset( $a['neu'] ) ? $a['neu'] : '', -1, PREG_SPLIT_NO_EMPTY ) as $z ) {
		list( $von, $nach ) = $pfad( $z );
		$h = wp_parse_url( $nach, PHP_URL_HOST );
		if ( '' === $nach || '/' === $von || preg_match( '~[<>"\\\\]~', $z ) || ( $h ? $h !== $host : '/' !== $nach[0] ) ) {
			return new WP_Error( 'zeile', 'Ungültig: „' . $z . '“. Form „/alt → /neu“, Ziel nur auf dieser Seite, nicht die Startseite als Quelle.' );
		}
		$zeilen[] = $von . ' → ' . $nach;
	}
	return ab_anb_aendere( 'option', 'ab_seo_weiterleitungen', array( 'da' => true, 'wert' => implode( "\n", $zeilen ) ) );
}

/* ------------------------------------------------- Protokoll */

function ab_anb_w_aenderungen() {
	$l = array();
	foreach ( ab_anb_aenderungen() as $z ) {
		$l[] = array(
			'aenderung'      => (int) $z->id,
			'zeit'           => gmdate( 'Y-m-d H:i', (int) $z->zeit ) . ' UTC',
			'art'            => $z->art,
			'ziel'           => $z->ziel,
			'zurueckgenommen' => (bool) $z->zurueck,
		);
	}
	return array( 'aenderungen' => $l );
}

function ab_anb_w_rueckgaengig( array $a ) {
	$r = ab_anb_zuruecknehmen( $a['aenderung'] );
	return is_wp_error( $r ) ? $r : array( 'zurueckgenommen' => $a['aenderung'] );
}

/* ------------------------------------------------- Etsy (über das Plugin „MindOfLove Etsy Hub“) */

function ab_anb_etsy_bereit() {
	return class_exists( 'MOL_Etsy_Client' ) && method_exists( 'MOL_Etsy_Client', 'read_listing_texts' );
}

function ab_anb_etsy_stand( $listing ) {
	if ( ! ab_anb_etsy_bereit() ) {
		return new WP_Error( 'etsy', 'Dafür braucht diese Website den Etsy Hub ab 0.3.3.' );
	}
	return ( new MOL_Etsy_Client() )->read_listing_texts( $listing );
}

function ab_anb_etsy_schreiben( $listing, $w ) {
	if ( ! ab_anb_etsy_bereit() || ! is_array( $w ) ) {
		return new WP_Error( 'etsy', 'Dafür braucht diese Website den Etsy Hub ab 0.3.3.' );
	}
	$r = ( new MOL_Etsy_Client() )->apply_listing_draft( $listing, array( 'title' => $w['titel'], 'description' => $w['beschreibung'], 'tags' => $w['tags'] ) );
	return is_wp_error( $r ) ? new WP_Error( 'etsy', 'Etsy hat die Änderung nicht angenommen: ' . $r->get_error_message() ) : true;
}

function ab_anb_w_etsy_lesen( array $a ) {
	if ( isset( $a['id'] ) ) {
		$s = ab_anb_etsy_stand( $a['id'] );
		return is_wp_error( $s ) ? $s : array( 'id' => $a['id'] ) + $s;
	}
	if ( ! class_exists( 'MOL_Catalog' ) ) {
		return new WP_Error( 'etsy', 'Der Etsy Hub ist hier nicht aktiv.' );
	}
	$alle = array_values( (array) MOL_Catalog::get_items() );
	$l    = array();
	foreach ( array_slice( $alle, ( ( isset( $a['seite'] ) ? $a['seite'] : 1 ) - 1 ) * 100, 100 ) as $i ) {
		$l[] = array(
			'id'    => isset( $i['listing_id'] ) ? (int) $i['listing_id'] : 0,
			'titel' => isset( $i['title'] ) ? (string) $i['title'] : '',
		);
	}
	return array( 'gesamt' => count( $alle ), 'angebote' => $l );
}

function ab_anb_w_etsy_speichern( array $a ) {
	if ( ! isset( $a['titel'] ) && ! isset( $a['beschreibung'] ) && ! isset( $a['tags'] ) ) {
		return new WP_Error( 'felder', 'Nichts zu ändern.' );
	}
	$neu = ab_anb_etsy_stand( $a['id'] );
	if ( is_wp_error( $neu ) ) {
		return $neu;
	}
	if ( isset( $a['titel'] ) ) {
		$neu['titel'] = sanitize_text_field( $a['titel'] );
	}
	if ( isset( $a['beschreibung'] ) ) {
		$neu['beschreibung'] = sanitize_textarea_field( $a['beschreibung'] );
	}
	if ( isset( $a['tags'] ) ) {
		$neu['tags'] = array_values( array_filter( array_map( 'sanitize_text_field', $a['tags'] ) ) );
	}
	if ( '' === $neu['titel'] || '' === $neu['beschreibung'] || ( isset( $a['tags'] ) && ! $neu['tags'] ) ) {
		return new WP_Error( 'leer', 'Titel, Beschreibung und Tags dürfen nicht leer werden.' );
	}
	return ab_anb_aendere( 'etsy', $a['id'], $neu );
}
