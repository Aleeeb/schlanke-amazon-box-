<?php
/**
 * Editor-Feld „1AB SEO“: SEO-Titel, Beschreibung, Adresse, Keywords mit Synonymen, Vorschau, Prüfung (SEO, Lesbarkeit, GEO),
 * Interne-Links-Hinweise, noindex und Canonical. Die Prüfung läuft beim Schreiben per Ajax mit (inc/pruefung.php).
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'add_meta_boxes',
	function () {
		if ( ab_seo_fremdes_seo() ) {
			return;
		}
		foreach ( array( 'page', 'post' ) as $typ ) {
			add_meta_box( 'ab_seo_feld', '1AB SEO: Suchmaschinen, Keywords, Prüfung', 'ab_seo_feld_zeigen', $typ, 'normal', 'high' );
		}
	}
);

/**
 * Keywords eines Beitrags.
 *
 * @param int $id Beitrag.
 * @return array kw, syn (Liste), zusatz (Zeilen)
 */
function ab_seo_keywords( $id ) {
	$syn = (string) get_post_meta( $id, '_ab_seo_synonyme', true );
	$zus = (string) get_post_meta( $id, '_ab_seo_zusatz', true );
	return array(
		'kw'     => trim( (string) get_post_meta( $id, '_ab_seo_keyword', true ) ),
		'syn'    => array_values( array_filter( array_map( 'trim', explode( ',', $syn ) ) ) ),
		'zusatz' => array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $zus ) ) ) ),
	);
}

/**
 * Inhalt des Felds.
 *
 * @param WP_Post $post Beitrag.
 */
function ab_seo_feld_zeigen( $post ) {
	wp_nonce_field( 'ab_seo_feld', 'ab_seo_feld_n' );
	$t   = (string) get_post_meta( $post->ID, '_ab_seo_titel', true );
	$b   = (string) get_post_meta( $post->ID, '_ab_seo_beschr', true );
	$k   = ab_seo_keywords( $post->ID );
	$nix = (string) get_post_meta( $post->ID, '_ab_seo_noindex', true );
	$can = (string) get_post_meta( $post->ID, '_ab_seo_canonical', true );
	$p   = ab_seo_profil();
	echo '<div id="ab-seo-box" data-id="' . (int) $post->ID . '" data-name="' . esc_attr( $p['name'] ) . '" data-basis="' . esc_attr( home_url( '/' ) ) . '">';
	echo '<div id="ab-seo-vorschau" style="border:1px solid #dcdcde;border-radius:6px;padding:10px 14px;margin-bottom:12px;background:#fff;max-width:640px"></div>';
	echo '<p><label for="ab_seo_titel"><strong>SEO-Titel</strong> <span id="ab-seo-tz" class="description"></span><br><span class="description">Leer = Seitentitel mit Seitenname.</span></label><input type="text" class="widefat" id="ab_seo_titel" name="ab_seo_titel" maxlength="90" value="' . esc_attr( $t ) . '"></p>';
	echo '<p><label for="ab_seo_beschr"><strong>Beschreibung für Suchergebnisse</strong> <span id="ab-seo-bz" class="description"></span><br><span class="description">Leer = Auszug, sonst erster Absatz. Gut sind 110 bis 160 Zeichen.</span></label><textarea class="widefat" rows="3" id="ab_seo_beschr" name="ab_seo_beschr" maxlength="300">' . esc_textarea( $b ) . '</textarea></p>';
	echo '<p><label for="ab_seo_slug"><strong>Adresse (Slug)</strong><br><span class="description">Bei einem veröffentlichten Artikel legt das Plugin beim Ändern selbst eine Weiterleitung von der alten Adresse an.</span></label><input type="text" class="widefat" id="ab_seo_slug" name="ab_seo_slug" value="' . esc_attr( $post->post_name ) . '"><input type="hidden" name="ab_seo_slug_alt" value="' . esc_attr( $post->post_name ) . '"></p>';
	echo '<hr><p><label for="ab_seo_keyword"><strong>Haupt-Keyword</strong></label><input type="text" class="widefat" id="ab_seo_keyword" name="ab_seo_keyword" value="' . esc_attr( $k['kw'] ) . '" placeholder="z. B. Ratten im Garten"></p>';
	echo '<p><label for="ab_seo_synonyme"><strong>Synonyme zum Haupt-Keyword</strong> (mit Komma getrennt)</label><input type="text" class="widefat" id="ab_seo_synonyme" name="ab_seo_synonyme" value="' . esc_attr( implode( ', ', $k['syn'] ) ) . '" placeholder="z. B. Ratten im Beet, Rattenbefall Garten"></p>';
	echo '<p><label for="ab_seo_zusatz"><strong>Weitere Keywords</strong> (eine Zeile je Keyword, Synonyme nach einem Doppelpunkt)</label><textarea class="widefat" rows="3" id="ab_seo_zusatz" name="ab_seo_zusatz" placeholder="Rattenfalle: Lebendfalle, Schlagfalle">' . esc_textarea( implode( "\n", $k['zusatz'] ) ) . '</textarea></p>';
	$eck = (string) get_post_meta( $post->ID, '_ab_seo_eckpfeiler', true );
	echo '<hr><p><label><input type="checkbox" name="ab_seo_eckpfeiler" value="1"' . checked( '1', $eck, false ) . '> <strong>Eckpfeiler-Artikel</strong> (wichtigster Artikel zu einem Thema; die SEO-Ampel prüft, ob genug andere Artikel auf ihn verlinken)</label></p>';
	echo '<p><label><input type="checkbox" name="ab_seo_noindex" value="1"' . checked( '1', $nix, false ) . '> <strong>Nicht in Google aufnehmen</strong> (noindex; die Seite verschwindet auch aus der Sitemap)</label></p>';
	echo '<p><label for="ab_seo_canonical"><strong>Hauptadresse (Canonical)</strong> <span class="description">Nur ausfüllen, wenn dieser Inhalt eigentlich unter einer anderen Adresse gehört. Leer = diese Seite.</span></label><input type="url" class="widefat" id="ab_seo_canonical" name="ab_seo_canonical" value="' . esc_attr( $can ) . '"></p>';
	echo '<hr><div id="ab-seo-ergebnis"><p class="description">Prüfung wird geladen …</p></div>';
	echo '<div id="ab-seo-links"></div></div>';
}

/**
 * Felder speichern.
 *
 * @param int $id Beitrag.
 */
function ab_seo_feld_speichern( $id ) {
		if ( ! isset( $_POST['ab_seo_feld_n'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ab_seo_feld_n'] ) ), 'ab_seo_feld' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		$felder = array(
			'ab_seo_titel'    => '_ab_seo_titel',
			'ab_seo_beschr'   => '_ab_seo_beschr',
			'ab_seo_keyword'  => '_ab_seo_keyword',
			'ab_seo_synonyme' => '_ab_seo_synonyme',
		);
		foreach ( $felder as $feld => $schluessel ) {
			$wert = isset( $_POST[ $feld ] ) ? sanitize_text_field( wp_unslash( $_POST[ $feld ] ) ) : '';
			if ( '' === $wert ) {
				delete_post_meta( $id, $schluessel );
			} else {
				update_post_meta( $id, $schluessel, $wert );
			}
		}
		$zus = isset( $_POST['ab_seo_zusatz'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ab_seo_zusatz'] ) ) : '';
		if ( '' === trim( $zus ) ) {
			delete_post_meta( $id, '_ab_seo_zusatz' );
		} else {
			update_post_meta( $id, '_ab_seo_zusatz', $zus );
		}
		if ( ! empty( $_POST['ab_seo_eckpfeiler'] ) ) {
			update_post_meta( $id, '_ab_seo_eckpfeiler', '1' );
		} else {
			delete_post_meta( $id, '_ab_seo_eckpfeiler' );
		}
		if ( ! empty( $_POST['ab_seo_noindex'] ) ) {
			update_post_meta( $id, '_ab_seo_noindex', '1' );
		} else {
			delete_post_meta( $id, '_ab_seo_noindex' );
		}
		$can = isset( $_POST['ab_seo_canonical'] ) ? esc_url_raw( wp_unslash( $_POST['ab_seo_canonical'] ) ) : '';
		if ( '' === $can ) {
			delete_post_meta( $id, '_ab_seo_canonical' );
		} else {
			update_post_meta( $id, '_ab_seo_canonical', $can );
		}
		// Adresse (Slug) ändern; die Weiterleitung legt inc/indexierung.php an.
		// Nur ändern, wenn das Feld in dieser Box wirklich bearbeitet wurde (sonst überschreibt es eine Änderung in der WordPress-Seitenleiste).
		$alt = isset( $_POST['ab_seo_slug_alt'] ) ? sanitize_title( wp_unslash( $_POST['ab_seo_slug_alt'] ) ) : null;
		if ( isset( $_POST['ab_seo_slug'] ) && null !== $alt && sanitize_title( wp_unslash( $_POST['ab_seo_slug'] ) ) !== $alt ) {
			$slug = sanitize_title( wp_unslash( $_POST['ab_seo_slug'] ) );
			$post = get_post( $id );
			if ( $post && '' !== $slug && $slug !== $post->post_name && ! wp_is_post_revision( $id ) ) {
				remove_action( 'save_post', 'ab_seo_feld_speichern' );
				wp_update_post( array( 'ID' => $id, 'post_name' => $slug ) );
				add_action( 'save_post', 'ab_seo_feld_speichern' );
			}
		}
}
add_action( 'save_post', 'ab_seo_feld_speichern' );

/**
 * Wörter und Pfad für die Vorschau.
 */
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ab_seo_fremdes_seo() ) {
			return;
		}
		wp_register_script( 'ab-seo-editor', '', array(), AB_SEO_VERSION, true );
		wp_enqueue_script( 'ab-seo-editor' );
		wp_localize_script(
			'ab-seo-editor',
			'AB_SEO_ED',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'ab_seo_pruefen' ),
			)
		);
		wp_add_inline_script( 'ab-seo-editor', ab_seo_editor_js() );
	}
);

/**
 * Das Skript: liest Titel, Text und Felder, fragt alle 1,2 Sekunden nach Änderungen die Prüfung ab.
 *
 * @return string
 */
function ab_seo_editor_js() {
	return <<<'JS'
(function(){
	var box=document.getElementById('ab-seo-box');if(!box){return;}
	var timer=null,laeuft=false,nochmal=false;
	function v(id){var e=document.getElementById(id);return e?e.value:'';}
	function postTitel(){
		try{var s=wp.data.select('core/editor');if(s&&s.getEditedPostAttribute){return s.getEditedPostAttribute('title')||'';}}catch(e){}
		return v('title');
	}
	function inhalt(){
		try{var s=wp.data.select('core/editor');if(s&&s.getEditedPostContent){return s.getEditedPostContent();}}catch(e){}
		try{if(window.tinymce&&tinymce.get('content')&&!tinymce.get('content').isHidden()){return tinymce.get('content').getContent();}}catch(e){}
		return v('content');
	}
	function auszug(){
		try{var s=wp.data.select('core/editor');if(s&&s.getEditedPostAttribute){return s.getEditedPostAttribute('excerpt')||'';}}catch(e){}
		return v('excerpt');
	}
	function los(){
		if(laeuft){nochmal=true;return;}
		laeuft=true;
		var d=new FormData();
		d.append('action','ab_seo_pruefen');d.append('_ajax_nonce',AB_SEO_ED.nonce);
		d.append('id',box.getAttribute('data-id'));
		d.append('post_titel',postTitel());d.append('inhalt',inhalt());d.append('auszug',auszug());
		['ab_seo_titel','ab_seo_beschr','ab_seo_slug','ab_seo_keyword','ab_seo_synonyme','ab_seo_zusatz'].forEach(function(n){d.append(n,v(n));});
		fetch(AB_SEO_ED.ajax,{method:'POST',credentials:'same-origin',body:d}).then(function(r){return r.json();}).then(function(j){
			laeuft=false;
			if(j&&j.success){
				document.getElementById('ab-seo-vorschau').innerHTML=j.data.vorschau;
				document.getElementById('ab-seo-ergebnis').innerHTML=j.data.ergebnis;
				document.getElementById('ab-seo-links').innerHTML=j.data.links;
				document.getElementById('ab-seo-tz').textContent=j.data.tz;
				document.getElementById('ab-seo-bz').textContent=j.data.bz;
			}
			if(nochmal){nochmal=false;plan();}
		}).catch(function(){laeuft=false;});
	}
	function plan(){clearTimeout(timer);timer=setTimeout(los,1200);}
	['ab_seo_titel','ab_seo_beschr','ab_seo_slug','ab_seo_keyword','ab_seo_synonyme','ab_seo_zusatz','title','content'].forEach(function(n){
		var e=document.getElementById(n);if(e){e.addEventListener('input',plan);}
	});
	try{
		if(window.wp&&wp.data&&wp.data.subscribe){
			var letzter='',lslug=null;
			wp.data.subscribe(function(){
				var s=wp.data.select('core/editor');if(!s||!s.getEditedPostContent){return;}
				var sl=s.getEditedPostAttribute?s.getEditedPostAttribute('slug'):null;
				if(sl&&sl!==lslug){
					if(lslug!==null){var f=document.getElementById('ab_seo_slug'),a=document.querySelector('input[name=ab_seo_slug_alt]');if(f){f.value=sl;}if(a){a.value=sl;}plan();}
					lslug=sl;
				}
				var jetzt=postTitel()+'|'+s.getEditedPostContent().length;
				if(jetzt!==letzter){letzter=jetzt;plan();}
			});
		}
	}catch(e){}
	setTimeout(los,600);
})();
JS;
}

/**
 * Ajax: Prüfung und Vorschau für den aktuellen Stand im Editor.
 */
add_action(
	'wp_ajax_ab_seo_pruefen',
	function () {
		check_ajax_referer( 'ab_seo_pruefen' );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ( $id && ! current_user_can( 'edit_post', $id ) ) || ( ! $id && ! current_user_can( 'edit_posts' ) ) ) {
			wp_send_json_error( 'Keine Berechtigung', 403 );
		}
		$g = function ( $k ) {
			return isset( $_POST[ $k ] ) ? wp_unslash( $_POST[ $k ] ) : ''; // phpcs:ignore WordPress.Security -- wird einzeln bereinigt.
		};
		$p        = ab_seo_profil();
		$post     = $id ? get_post( $id ) : null;
		$ptitel   = wp_strip_all_tags( (string) $g( 'post_titel' ) );
		$inhalt   = wp_kses_post( (string) $g( 'inhalt' ) );
		$titel_h  = sanitize_text_field( (string) $g( 'ab_seo_titel' ) );
		$beschr_h = sanitize_text_field( (string) $g( 'ab_seo_beschr' ) );
		$auszug   = sanitize_text_field( (string) $g( 'auszug' ) );
		$slug     = sanitize_title( (string) $g( 'ab_seo_slug' ) );
		if ( '' === $slug && $post ) {
			$slug = $post->post_name;
		}
		if ( '' === $slug ) {
			$slug = sanitize_title( $ptitel );
		}
		$kw       = sanitize_text_field( (string) $g( 'ab_seo_keyword' ) );
		$syn      = array_values( array_filter( array_map( 'trim', explode( ',', sanitize_text_field( (string) $g( 'ab_seo_synonyme' ) ) ) ) ) );
		$zusatz   = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', sanitize_textarea_field( (string) $g( 'ab_seo_zusatz' ) ) ) ) ) );
		$auto_t   = $ptitel . ' ' . ab_seo_trenner() . ' ' . $p['name'];
		$text     = ab_seo_pr_text( $inhalt );
		$auto_b   = '' !== trim( $auszug ) ? $auszug : ab_seo_erster_absatz( $inhalt );
		$besch    = '' !== $beschr_h ? $beschr_h : ab_seo_kuerzen( $auto_b, 170 );
		$titel    = '' !== $titel_h ? $titel_h : $auto_t;

		// Andere Artikel mit demselben Haupt-Keyword.
		$doppelt = array();
		if ( '' !== $kw ) {
			$q = get_posts(
				array(
					'post_type'      => array( 'page', 'post' ),
					'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
					'posts_per_page' => 5,
					'post__not_in'   => $id ? array( $id ) : array(),
					'meta_key'       => '_ab_seo_keyword', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'     => $kw, // phpcs:ignore WordPress.DB.SlowDBQuery
					'no_found_rows'  => true,
				)
			);
			foreach ( $q as $x ) {
				$doppelt[] = wp_strip_all_tags( get_the_title( $x ) );
			}
		}
		$ausg = 0;
		$host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		if ( preg_match_all( '~<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']~i', $inhalt, $m ) ) {
			foreach ( $m[1] as $h ) {
				if ( '' !== ab_seo_ampel_intern( $h, $host ) ) {
					++$ausg;
				}
			}
		}
		$tage = null;
		if ( $post && 'auto-draft' !== $post->post_status ) {
			$tage = (int) floor( ( time() - strtotime( $post->post_modified_gmt . ' UTC' ) ) / DAY_IN_SECONDS );
		}
		$er = ab_seo_pruefung(
			array(
				'titel'             => $titel_h,
				'titel_auto'        => $auto_t,
				'beschr'            => $besch,
				'slug'              => $slug,
				'inhalt'            => $inhalt,
				'kw'                => $kw,
				'syn'               => $syn,
				'zusatz'            => $zusatz,
				'ausgehend_intern'  => $ausg,
				'aktualisiert_tage' => $tage,
				'autor'             => true,
				'doppelt'           => $doppelt,
			)
		);
		// Kannibalisierung: Warnlampe, sobald das Keyword gesetzt ist.
		$kb    = ab_seo_kb_fuer( $id, $kw, $syn, $zusatz );
		$kb_rot = false;
		foreach ( $kb as $x ) {
			$er['punkte'][] = ab_seo_pr_punkt( 'kannibal', $x['farbe'], $x['text'] );
			if ( 'rot' === $x['farbe'] ) {
				$kb_rot = true;
			}
		}
		if ( '' !== $kw && ! $kb ) {
			$er['punkte'][] = ab_seo_pr_punkt( 'kannibal', 'gruen', 'Kein anderer Artikel zielt auf dieses Keyword.' );
		}
		$farben = array( 'gruen' => '#1a7f37', 'gelb' => '#b7791f', 'rot' => '#c0392b' );
		$namen  = array( 'seo' => 'SEO', 'lesen' => 'Lesbarkeit', 'links' => 'Links', 'kannibal' => 'Kannibalisierung', 'geo' => 'GEO (KI-Suche)' );
		$html   = $kb_rot ? '<div style="border-left:4px solid #c0392b;background:#fcf0ef;padding:8px 12px;margin-bottom:10px"><strong>Warnung Kannibalisierung:</strong> Ein anderer Artikel hat dasselbe Haupt-Keyword. Siehe Abschnitt „Kannibalisierung“ unten.</div>' : '';
		$html  .= '<p><strong>Gesamtwertung: ' . (int) $er['wertung'] . ' von 100</strong> <span class="description">(' . (int) $er['zahl']['gruen'] . ' grün, ' . (int) $er['zahl']['gelb'] . ' gelb, ' . (int) $er['zahl']['rot'] . ' rot. Eine Schreibhilfe, Google bewertet das nicht.)</span></p>';
		$html  .= '<details open style="margin-bottom:8px"><summary style="cursor:pointer;font-weight:600">Keyword-Ampel</summary><div style="margin-top:6px">' . ab_seo_ku_tabelle( ab_seo_pr_kw_ampel( $titel, $besch, $inhalt, $kw, $syn, $zusatz ) ) . '</div></details>';
		foreach ( $namen as $g_k => $g_n ) {
			$z = array_filter(
				$er['punkte'],
				function ( $x ) use ( $g_k ) {
					return $x['gruppe'] === $g_k;
				}
			);
			if ( ! $z ) {
				continue;
			}
			$html .= '<details open style="margin-bottom:8px"><summary style="cursor:pointer;font-weight:600">' . esc_html( $g_n ) . '</summary><ul style="margin:6px 0 0 4px;list-style:none">';
			foreach ( $z as $x ) {
				$html .= '<li style="margin:3px 0"><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:' . esc_attr( $farben[ $x['farbe'] ] ) . ';margin-right:6px"></span>' . esc_html( $x['text'] ) . '</li>';
			}
			$html .= '</ul></details>';
		}
		// Vorschau: Google und Teilen.
		$url_anz = preg_replace( '~^https?://~', '', home_url( '/' ) ) . $slug . '/';
		$vor     = '<div style="font:12px Arial,sans-serif;color:#202124;margin-bottom:2px">' . esc_html( $url_anz ) . '</div>';
		$vor    .= '<div style="font:18px Arial,sans-serif;color:#1a0dab;line-height:1.3">' . esc_html( mb_substr( $titel, 0, 60 ) . ( mb_strlen( $titel ) > 60 ? ' …' : '' ) ) . '</div>';
		$vor    .= '<div style="font:13px Arial,sans-serif;color:#4d5156;line-height:1.5">' . esc_html( mb_substr( $besch, 0, 160 ) . ( mb_strlen( $besch ) > 160 ? ' …' : '' ) ) . '</div>';
		$vor    .= '<div style="font:11px Arial,sans-serif;color:#787c82;margin-top:6px">Teilen (Facebook/WhatsApp): ' . esc_html( mb_substr( $titel, 0, 70 ) ) . ' · ' . esc_html( $p['name'] ) . '</div>';

		// Links.
		$links = '';
		if ( $id ) {
			$d = ab_seo_links_daten();
			$links .= '<hr><h3 style="margin:8px 0">Interne Links</h3>';
			if ( isset( $d[ $id ] ) ) {
				$ein  = $d[ $id ]['ein'];
				$links .= '<p>Eingehend: <strong>' . count( $ein ) . '</strong>, ausgehend: <strong>' . count( $d[ $id ]['aus'] ) . '</strong>. ' . ( 0 === count( $ein ) ? '<span style="color:#c0392b"><strong>Verwaist:</strong> kein anderer Artikel verlinkt hierher.</span>' : '' ) . '</p>';
				if ( $ein ) {
					$links .= '<ul style="list-style:disc;margin-left:20px">';
					foreach ( array_slice( $ein, 0, 6 ) as $q ) {
						$links .= '<li><a href="' . esc_url( $d[ $q ]['edit'] ) . '">' . esc_html( $d[ $q ]['titel'] ) . '</a></li>';
					}
					$links .= '</ul>';
				}
			} else {
				$links .= '<p class="description">Wird gezählt, sobald der Artikel veröffentlicht ist.</p>';
			}
			$suche = '' !== $kw ? $kw : $ptitel;
			if ( '' !== trim( $suche ) ) {
				$vorschl = get_posts(
					array(
						'post_type'      => array( 'page', 'post' ),
						'post_status'    => 'publish',
						's'              => $suche,
						'post__not_in'   => array_merge( array( $id ), isset( $d[ $id ] ) ? $d[ $id ]['ein'] : array() ),
						'posts_per_page' => 6,
						'no_found_rows'  => true,
					)
				);
				if ( $vorschl ) {
					$links .= '<p><strong>Diese Artikel erwähnen das Thema und könnten hierher verlinken:</strong></p><ul style="list-style:disc;margin-left:20px">';
					foreach ( $vorschl as $x ) {
						$links .= '<li><a href="' . esc_url( get_edit_post_link( $x->ID, 'raw' ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $x ) ) ) . '</a></li>';
					}
					$links .= '</ul><p class="description">Nur setzen, wenn das Thema wirklich dasselbe ist (keine Themen vermischen).</p>';
				}
				// Umgekehrt: Artikel, die dieser Artikel verlinken könnte (Titel enthält das Keyword der anderen).
				$bereits = isset( $d[ $id ] ) ? $d[ $id ]['aus'] : array();
				$kand    = array();
				$alle    = get_posts(
					array(
						'post_type'      => array( 'page', 'post' ),
						'post_status'    => 'publish',
						'post__not_in'   => array_merge( array( $id ), $bereits ),
						'meta_key'       => '_ab_seo_keyword', // phpcs:ignore WordPress.DB.SlowDBQuery
						'posts_per_page' => 300,
						'no_found_rows'  => true,
					)
				);
				foreach ( $alle as $x ) {
					$xk = trim( (string) get_post_meta( $x->ID, '_ab_seo_keyword', true ) );
					if ( '' !== $xk && ab_seo_pr_zaehlen( $text, array( $xk ) ) > 0 ) {
						$kand[] = $x;
					}
				}
				if ( $kand ) {
					$links .= '<p><strong>Dieser Text nennt das Keyword dieser Artikel, ohne sie zu verlinken:</strong></p><ul style="list-style:disc;margin-left:20px">';
					foreach ( array_slice( $kand, 0, 6 ) as $x ) {
						$links .= '<li>' . esc_html( wp_strip_all_tags( get_the_title( $x ) ) ) . ' <span class="description">(' . esc_html( get_post_meta( $x->ID, '_ab_seo_keyword', true ) ) . ')</span></li>';
					}
					$links .= '</ul>';
				}
			}
		}
		wp_send_json_success(
			array(
				'vorschau' => $vor,
				'ergebnis' => $html,
				'links'    => $links,
				'tz'       => mb_strlen( $titel ) . ' Zeichen',
				'bz'       => mb_strlen( $besch ) . ' Zeichen',
			)
		);
	}
);
