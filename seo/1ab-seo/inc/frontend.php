<?php
/**
 * Frontend: Stylesheet, Autorenbox, Artikelkarten (Weiterführende Artikel), Kommentarfeld.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ist das ein Artikel (Beitrag oder Unterseite von „artikel“)?
 *
 * @return bool
 */
function ab_seo_ist_artikel() {
	if ( ! is_singular( array( 'post', 'page' ) ) ) {
		return false;
	}
	$p = get_post();
	if ( ! $p ) {
		return false;
	}
	if ( 'post' === $p->post_type ) {
		return true;
	}
	// Seite mit mindestens einer Kategorie (außer Startseite/Beitragsseite) zählt als Artikel (ab 0.20.1).
	if ( (int) get_option( 'page_on_front' ) !== (int) $p->ID && (int) get_option( 'page_for_posts' ) !== (int) $p->ID ) {
		$kat = get_the_terms( $p->ID, 'category' );
		if ( is_array( $kat ) && $kat ) {
			return true;
		}
	}
	if ( ! $p->post_parent ) {
		return false;
	}
	$eltern = get_post( $p->post_parent );
	return $eltern && in_array( $eltern->post_name, array( 'artikel', 'articles' ), true );
}

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_enqueue_style( 'ab-seo', AB_SEO_URL . 'assets/css/1ab-seo.css', array(), AB_SEO_VERSION );
		// Kommentarformular vor die Kommentarliste (ab 0.18.1); das Theme „Tierhilfe“ regelt das selbst.
		if ( is_singular() && 'tierhilfe' !== get_template() ) {
			wp_add_inline_style( 'ab-seo', '#comments{display:flex;flex-direction:column}#comments>#respond{order:-1;margin-top:0;margin-bottom:34px}' );
		}
	}
);

/**
 * Kurztext einer Karte: SEO-Beschreibung, sonst Auszug, sonst erster Absatz,
 * und erst ganz zuletzt das alte Feld rh_description.
 *
 * @param int $id Seiten-ID.
 * @return string
 */
function ab_seo_karte_kurztext( $id ) {
	// post_excerpt direkt lesen: get_the_excerpt() würde ohne Auszug den Inhalt durch the_content schicken und damit Karten im Ziel-Artikel neu bauen (Endlosschleife bei gegenseitigen Karten).
	$quellen = array(
		(string) get_post_meta( $id, '_ab_seo_beschr', true ),
		(string) get_post_field( 'post_excerpt', $id ),
	);
	$inhalt = get_post_field( 'post_content', $id );
	if ( $inhalt && preg_match( '~<p[^>]*>(.*?)</p>~s', (string) $inhalt, $m ) ) {
		$quellen[] = $m[1];
	}
	$quellen[] = (string) get_post_meta( $id, 'rh_description', true );
	foreach ( $quellen as $quelle ) {
		$text = trim( wp_strip_all_tags( $quelle ) );
		if ( '' !== $text ) {
			return wp_trim_words( $text, 22, '…' );
		}
	}
	return '';
}

/**
 * Karte für einen Artikel: Bild, Titel, Kurztext.
 *
 * @param int $id Seiten-ID.
 * @return string
 */
function ab_seo_karte( $id ) {
	$bild = get_the_post_thumbnail( $id, 'medium', array( 'loading' => 'lazy', 'decoding' => 'async', 'class' => 'ab-karte__bild' ) );
	$kurz = ab_seo_karte_kurztext( $id );
	$mehr = ab_seo_tx( array( 'de' => 'Weiterlesen', 'en' => 'Read more', 'es' => 'Seguir leyendo', 'fr' => 'Lire la suite' ) );
	return '<a class="ab-karte" href="' . esc_url( get_permalink( $id ) ) . '">'
		. ( $bild ? '<span class="ab-karte__medium">' . $bild . '</span>' : '' )
		. '<span class="ab-karte__text"><strong class="ab-karte__titel">' . esc_html( get_the_title( $id ) ) . '</strong>'
		. ( $kurz ? '<span class="ab-karte__kurz">' . esc_html( $kurz ) . '</span>' : '' )
		. '<span class="ab-karte__mehr">' . esc_html( $mehr ) . ' →</span></span></a>';
}

/**
 * Fest im Text stehende Karten werden beim Anzeigen frisch aus dem Ziel-Artikel
 * gebaut, damit Titel, Bild und Kurztext nicht veralten.
 *
 * @param string $inhalt Inhalt.
 * @return string
 */
function ab_seo_karten_auffrischen( $inhalt ) {
	if ( ! is_singular() || ! in_the_loop() || ! is_main_query() || false === strpos( $inhalt, 'ab-karte' ) ) {
		return $inhalt;
	}
	static $tief = false;   // Rekursionssperre: Karten nur im Hauptartikel neu bauen, nie während ein anderer Inhalt gefiltert wird.
	if ( $tief ) {
		return $inhalt;
	}
	$tief = true;
	try {
		return preg_replace_callback(
			'~<a class="ab-karte"[^>]*href="([^"]+)"[^>]*>.*?</a>~s',
			function ( $m ) {
				$id = url_to_postid( 0 === strpos( $m[1], 'http' ) ? $m[1] : home_url( $m[1] ) );
				return $id ? ab_seo_karte( $id ) : $m[0];
			},
			$inhalt
		);
	} finally {
		$tief = false;
	}
}
add_filter( 'the_content', 'ab_seo_karten_auffrischen', 19 );

/**
 * Wandelt die Liste unter „Weiterführende Artikel“ in Karten um.
 *
 * @param string $inhalt Inhalt.
 * @return string
 */
function ab_seo_verlinkung_karten( $inhalt ) {
	if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
		return $inhalt;
	}
	return preg_replace_callback(
		'~(<h2[^>]*id="(?:weiterfuehrende-artikel|further-reading|related-articles)"[^>]*>.*?</h2>\s*)<ul>(.*?)</ul>~s',
		function ( $m ) {
			preg_match_all( '~<a href="([^"]+)"[^>]*>(.*?)</a>~s', $m[2], $treffer, PREG_SET_ORDER );
			$karten = '';
			foreach ( $treffer as $t ) {
				$id = url_to_postid( home_url( $t[1] ) );
				if ( $id ) {
					$karten .= ab_seo_karte( $id );
				} else {
					$karten .= '<a class="ab-karte ab-karte--schlicht" href="' . esc_url( $t[1] ) . '"><span class="ab-karte__text"><strong class="ab-karte__titel">' . wp_kses_post( $t[2] ) . '</strong></span></a>';
				}
			}
			return $karten ? $m[1] . '<div class="ab-karten">' . $karten . '</div>' : $m[0];
		},
		$inhalt
	);
}
add_filter( 'the_content', 'ab_seo_verlinkung_karten', 20 );

/**
 * Autorenbox am Ende jedes Artikels.
 *
 * @param string $inhalt Inhalt.
 * @return string
 */
function ab_seo_autorenbox( $inhalt ) {
	if ( ! ab_seo_ist_artikel() || ! in_the_loop() || ! is_main_query() ) {
		return $inhalt;
	}
	$a     = ab_seo_autor_daten( (int) get_post_field( 'post_author', get_the_ID() ) );
	$bild  = '';
	$klasse = 'ab-autor__bild';
	if ( $a['bild_id'] ) {
		$bild   = wp_get_attachment_image( $a['bild_id'], ab_seo_autor_bildgroesse( $a['bild_id'] ), false, array( 'class' => 'ab-autor__bild ab-autor__bild--foto', 'loading' => 'lazy', 'alt' => $a['name'], 'sizes' => '120px' ) );
		$klasse = 'ab-autor__bild ab-autor__bild--foto';
	} else {
		$logo = (int) get_theme_mod( 'custom_logo' );
		$bild = $logo ? wp_get_attachment_image( $logo, 'thumbnail', false, array( 'class' => $klasse, 'loading' => 'lazy' ) ) : '';
	}
	$mehr  = ab_seo_tx( array( 'de' => 'Mehr über mich', 'en' => 'More about me', 'es' => 'Más sobre mí', 'fr' => 'En savoir plus sur moi' ) );
	$alle     = ab_seo_tx( array( 'de' => 'Alle Artikel', 'en' => 'All articles', 'es' => 'Todos los artículos', 'fr' => 'Tous les articles' ) );
	$alle_url = ab_seo_alle_artikel_url();
	$titel = ab_seo_tx( array( 'de' => 'Über den Autor', 'en' => 'About the author', 'es' => 'Sobre el autor', 'fr' => 'À propos de l’auteur' ) );
	$box   = '<aside class="ab-autor" aria-label="' . esc_attr( $titel ) . '"><div class="ab-autor__medium">' . $bild . '</div><div class="ab-autor__text"><p class="ab-autor__kopf">' . esc_html( $titel ) . '</p><p class="ab-autor__name">' . esc_html( $a['name'] ) . '</p>' . wpautop( esc_html( $a['text'] ) )
		. ( $a['link'] ? '<p><a class="ab-btn ab-btn--sekundaer" href="' . esc_url( $a['link'] ) . '">' . esc_html( $mehr ) . '</a>' . ( $alle_url ? ' <a class="ab-btn ab-btn--sekundaer" href="' . esc_url( $alle_url ) . '">' . esc_html( $alle ) . '</a>' : '' ) . '</p>' : ( $alle_url ? '<p><a class="ab-btn ab-btn--sekundaer" href="' . esc_url( $alle_url ) . '">' . esc_html( $alle ) . '</a></p>' : '' ) ) . '</div></aside>';
	return $inhalt . $box;
}
add_filter( 'the_content', 'ab_seo_autorenbox', 30 );

/**
 * Schlusskarte („Hat Dir dieser Artikel weitergeholfen?“) nach der Autorenbox, vor den Kommentaren.
 * Texte aus dem Profil (Gruppe „Schlusskarte“); leere Frage = keine Karte. Nach dem Vorbild der Karte auf federhilfe.de.
 *
 * @param string $inhalt Inhalt.
 * @return string
 */
function ab_seo_schlusskarte( $inhalt ) {
	if ( ! ab_seo_ist_artikel() || ! in_the_loop() || ! is_main_query() ) {
		return $inhalt;
	}
	// Steht schon eine handgebaute Karte im Text (wie auf Federhilfe), keine zweite.
	if ( false !== strpos( $inhalt, 'sh-danke' ) || false !== strpos( $inhalt, 'ab-dank' ) ) {
		return $inhalt;
	}
	$p = ab_seo_profil();
	$frage = isset( $p['dank_frage'] ) ? trim( (string) $p['dank_frage'] ) : '';
	if ( '' === $frage ) {
		return $inhalt;
	}
	$feld = function ( $k ) use ( $p ) {
		return isset( $p[ $k ] ) ? trim( (string) $p[ $k ] ) : '';
	};
	$de   = ab_seo_ist_deutsch();
	$html = '<section class="ab-dank" aria-label="' . esc_attr( ab_seo_tx( array( 'de' => 'Zum Schluss', 'en' => 'Finally', 'es' => 'Para terminar', 'fr' => 'Pour finir' ) ) ) . '">';
	$konsum = $feld( 'dank_konsum' );
	if ( '' !== $konsum ) {
		$teile = explode( ':', $konsum, 2 );
		$zeile = 2 === count( $teile ) ? '<strong>' . esc_html( $teile[0] ) . ':</strong>' . esc_html( $teile[1] ) : esc_html( $konsum );
		$html .= '<p class="ab-dank__konsum"><span class="ab-dank__blatt" aria-hidden="true">🌿</span><span>' . $zeile . '</span></p>';
	}
	$html .= '<div class="ab-dank__kern"><p class="ab-dank__frage">' . esc_html( $frage ) . '</p>';
	if ( '' !== $feld( 'dank_text' ) ) {
		$html .= '<p>' . esc_html( $feld( 'dank_text' ) ) . '</p>';
	}
	if ( '' !== $feld( 'dank_knopf' ) && comments_open() ) {
		$html .= '<p class="ab-dank__knoepfe"><a class="ab-dank__knopf" href="#respond">' . esc_html( $feld( 'dank_knopf' ) ) . '</a></p>';
	}
	$html .= '</div>';
	$teilen  = $feld( 'dank_teilen' );
	$schluss = $feld( 'dank_schluss' );
	if ( '' !== $teilen || '' !== $schluss ) {
		$html .= '<div class="ab-dank__dank">';
		if ( '' !== $teilen ) {
			$url   = get_permalink();
			$titel = wp_strip_all_tags( get_the_title() );
			$bild  = get_the_post_thumbnail_url( null, 'large' );
			$ziele = array(
				'WhatsApp'  => 'https://wa.me/?text=' . rawurlencode( $titel . ' ' . $url ),
				'Facebook'  => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $url ),
				'Pinterest' => 'https://www.pinterest.com/pin/create/button/?url=' . rawurlencode( $url ) . ( $bild ? '&media=' . rawurlencode( $bild ) : '' ) . '&description=' . rawurlencode( $titel ),
				'E-Mail'    => 'mailto:?subject=' . rawurlencode( $titel ) . '&body=' . rawurlencode( $url ),
			);
			$html .= '<p class="ab-dank__gross">' . esc_html( $teilen ) . '</p><p class="ab-dank__knoepfe">';
			foreach ( $ziele as $name => $ziel ) {
				$extern = 0 !== strpos( $ziel, 'mailto:' );
				$html  .= '<a class="ab-dank__knopf ab-dank__knopf--leicht" href="' . esc_url( $ziel, array( 'https', 'mailto' ) ) . '"' . ( $extern ? ' target="_blank" rel="noopener nofollow"' : '' ) . '>' . esc_html( $name ) . '</a>';
			}
			$html .= '</p>';
		}
		if ( '' !== $schluss ) {
			$html .= '<p class="ab-dank__schluss">' . esc_html( $schluss ) . '</p>';
		}
		$html .= '</div>';
	}
	$html .= '</section>';
	return $inhalt . $html;
}
add_filter( 'the_content', 'ab_seo_schlusskarte', 31 );

/**
 * Shortcode [ab_karten kategorie="praevention" anzahl="6"]: Artikelkarten.
 */
add_shortcode(
	'ab_karten',
	function ( $a ) {
		$a    = shortcode_atts( array( 'kategorie' => '', 'anzahl' => 6, 'ids' => '' ), $a, 'ab_karten' );
		$args = array( 'post_type' => 'page', 'posts_per_page' => max( 1, min( 24, (int) $a['anzahl'] ) ), 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids' );
		if ( $a['ids'] ) {
			$args['post__in'] = array_map( 'intval', explode( ',', $a['ids'] ) );
			$args['orderby']  = 'post__in';
		} else {
			$eltern = get_page_by_path( ab_seo_profil()['artikel_seite'] );
			if ( $eltern ) {
				$args['post_parent'] = $eltern->ID;
			}
			if ( $a['kategorie'] ) {
				$args['category_name'] = sanitize_title( $a['kategorie'] );
			}
		}
		$html = '';
		foreach ( get_posts( $args ) as $id ) {
			$html .= ab_seo_karte( $id );
		}
		return $html ? '<div class="ab-karten">' . $html . '</div>' : '';
	}
);

/**
 * Seite „Alle Artikel“: Adresse (Einstellung „artikel_seite“) oder leer, wenn es die Seite nicht gibt.
 *
 * @return string
 */
function ab_seo_alle_artikel_url() {
	$slug  = (string) ab_seo_profil()['artikel_seite'];
	$seite = '' !== $slug ? get_page_by_path( $slug ) : null;
	return ( $seite && 'publish' === $seite->post_status ) ? get_permalink( $seite ) : '';
}

/**
 * Shortcode [ab_alle_artikel]: alle Artikel (Beiträge und Seiten mit Kategorie oder unter der Artikel-Seite) nach Kategorie,
 * mit Vorschaubild (Lazy Load). Das Ergebnis wird 6 Stunden zwischengespeichert und bei jedem Speichern eines Artikels verworfen.
 */
add_shortcode(
	'ab_alle_artikel',
	function () {
		$key  = 'ab_seo_alle_artikel_' . get_locale();
		$html = get_transient( $key );
		if ( is_string( $html ) ) {
			return $html;
		}
		$eltern  = get_page_by_path( (string) ab_seo_profil()['artikel_seite'] );
		$ids     = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 1000, 'fields' => 'ids', 'no_found_rows' => true, 'orderby' => 'title', 'order' => 'ASC' ) );
		$seiten  = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 1000, 'fields' => 'ids', 'no_found_rows' => true, 'orderby' => 'title', 'order' => 'ASC' ) );
		foreach ( $seiten as $sid ) {
			if ( $eltern && (int) $sid === (int) $eltern->ID ) {
				continue;
			}
			if ( ( $eltern && (int) wp_get_post_parent_id( $sid ) === (int) $eltern->ID ) || ( is_object_in_taxonomy( 'page', 'category' ) && has_category( '', $sid ) ) ) {
				$ids[] = $sid;
			}
		}
		if ( ! $ids ) {
			return '';
		}
		update_post_thumbnail_cache( new WP_Query( array( 'post__in' => $ids, 'post_type' => array( 'post', 'page' ), 'posts_per_page' => count( $ids ), 'no_found_rows' => true ) ) );
		$gruppen = array();
		$namen   = array();
		foreach ( $ids as $id ) {
			$k = get_the_category( $id );
			$k = $k ? $k[0] : null;
			$g = $k ? (int) $k->term_id : 0;
			$namen[ $g ]       = $k ? $k->name : ab_seo_tx( array( 'de' => 'Weitere Artikel', 'en' => 'More articles', 'es' => 'Más artículos', 'fr' => 'Autres articles' ) );
			$gruppen[ $g ][]   = $id;
		}
		uasort( $namen, 'strcoll' );
		$nav  = '';
		$body = '';
		foreach ( $namen as $g => $name ) {
			$anker = 'abk-' . (int) $g;
			$nav  .= '<a href="#' . esc_attr( $anker ) . '">' . esc_html( $name ) . ' (' . count( $gruppen[ $g ] ) . ')</a> ';
			$karten = '';
			foreach ( $gruppen[ $g ] as $id ) {
				$karten .= ab_seo_karte( $id );
			}
			$body .= '<h2 id="' . esc_attr( $anker ) . '">' . esc_html( $name ) . '</h2><div class="ab-karten">' . $karten . '</div>';
		}
		$html = '<nav class="ab-alle-nav">' . $nav . '</nav>' . $body;
		set_transient( $key, $html, 6 * HOUR_IN_SECONDS );
		return $html;
	}
);
add_action(
	'save_post',
	function () {
		foreach ( array_unique( array( get_locale(), 'de_DE', 'en_US', 'es_ES', 'fr_FR', 'en_GB' ) ) as $l ) {
			delete_transient( 'ab_seo_alle_artikel_' . $l );
		}
	}
);

/**
 * Kommentarfeld freundlicher gestalten.
 */
add_filter(
	'comment_form_defaults',
	function ( $d ) {
		$de = ab_seo_ist_deutsch();
		$d['title_reply']          = ab_seo_tx( array( 'de' => 'Deine Erfahrung oder Frage', 'en' => 'Your experience or question', 'es' => 'Tu experiencia o tu pregunta', 'fr' => 'Votre expérience ou votre question' ) );
		$d['title_reply_to']       = ab_seo_tx( array( 'de' => 'Antworten an %s', 'en' => 'Reply to %s', 'es' => 'Responder a %s', 'fr' => 'Répondre à %s' ) );
		$d['label_submit']         = ab_seo_tx( array( 'de' => 'Kommentar senden', 'en' => 'Send comment', 'es' => 'Enviar comentario', 'fr' => 'Envoyer le commentaire' ) );
		$d['comment_notes_before'] = '<p class="ab-kommentar-hinweis">' . esc_html( ab_seo_tx( array(
			'de' => 'Schön, dass du mitdenkst. Bitte bleib freundlich und sachlich – Tipps zu Gift und Gewalt veröffentliche ich nicht. Nur der Kommentar ist Pflicht, alles andere ist freiwillig.',
			'en' => 'Thanks for joining in. Please stay kind and factual – tips involving poison or violence will not be published. Only the comment is required, everything else is optional.',
			'es' => 'Gracias por participar. Por favor, sé amable y objetivo: no publico consejos con veneno ni violencia. Solo el comentario es obligatorio, todo lo demás es voluntario.',
			'fr' => 'Merci de participer. Restez aimable et factuel, s’il vous plaît : je ne publie pas de conseils avec du poison ou de la violence. Seul le commentaire est obligatoire, tout le reste est facultatif.',
		) ) ) . '</p>';
		$d['class_submit']         = 'submit ab-btn ab-btn--primaer';
		$ph = ab_seo_profil_ist_rattenhilfe()
			? ab_seo_tx( array( 'de' => 'Was beschäftigt dich? Wie leben deine Tiere oder Nachbarn mit Ratten und Mäusen?', 'en' => 'What is on your mind? How do you live with rats and mice?' ) )
			: ab_seo_tx( array( 'de' => 'Was beschäftigt dich? Erzähl gern von deinen Erfahrungen.', 'en' => 'What is on your mind? Feel free to share your experience.', 'es' => '¿Qué te preocupa? Cuéntanos tu experiencia.', 'fr' => 'Qu’est-ce qui vous préoccupe ? Racontez-nous votre expérience.' ) );
		$d['comment_field']        = '<p class="comment-form-comment"><label for="comment">' . esc_html( ab_seo_tx( array( 'de' => 'Dein Kommentar', 'en' => 'Your comment', 'es' => 'Tu comentario', 'fr' => 'Votre commentaire' ) ) ) . '</label><textarea id="comment" name="comment" cols="45" rows="6" maxlength="65525" required placeholder="' . esc_attr( $ph ) . '"></textarea></p>';
		return $d;
	}
);
/**
 * Name, E-Mail und Webseite sind freiwillig; nur der Kommentar ist Pflicht (ab 0.9.1).
 * Das Häkchen für Cookies entfällt: ohne Häkchen setzt WordPress keine Kommentar-Cookies.
 */
add_filter( 'pre_option_require_name_email', '__return_zero' );

/**
 * Adresse der Datenschutzerklärung (WordPress-Einstellung, sonst Seite „datenschutz“ / „privacy“).
 *
 * @return string
 */
function ab_seo_datenschutz_url() {
	$url = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
	if ( '' === $url ) {
		foreach ( array( 'datenschutz', 'datenschutzerklaerung', 'privacy-policy', 'privacy' ) as $slug ) {
			$seite = get_page_by_path( $slug );
			if ( $seite && 'publish' === $seite->post_status ) {
				return get_permalink( $seite );
			}
		}
	}
	return $url;
}

add_filter(
	'comment_form_default_fields',
	function ( $f ) {
		$de = ab_seo_ist_deutsch();
		$k  = wp_get_current_commenter();
		$fw = ab_seo_tx( array( 'de' => 'freiwillig', 'en' => 'optional', 'es' => 'opcional', 'fr' => 'facultatif' ) );
		$f  = array(
			'author' => '<p class="comment-form-author"><label for="author">' . esc_html( ab_seo_tx( array( 'de' => 'Name', 'en' => 'Name', 'es' => 'Nombre', 'fr' => 'Nom' ) ) ) . ' <span class="ab-freiwillig">(' . $fw . ')</span></label><input id="author" name="author" type="text" value="' . esc_attr( $k['comment_author'] ) . '" size="30" maxlength="245" autocomplete="name"></p>',
			'email'  => '<p class="comment-form-email"><label for="email">' . esc_html( ab_seo_tx( array( 'de' => 'E-Mail', 'en' => 'Email', 'es' => 'Correo electrónico', 'fr' => 'E-mail' ) ) ) . ' <span class="ab-freiwillig">(' . $fw . esc_html( ab_seo_tx( array( 'de' => ', wird nicht veröffentlicht', 'en' => ', never published', 'es' => ', no se publica', 'fr' => ', jamais publié' ) ) ) . ')</span></label><input id="email" name="email" type="email" value="' . esc_attr( $k['comment_author_email'] ) . '" size="30" maxlength="100" autocomplete="email"></p>',
			'url'    => '<p class="comment-form-url"><label for="url">' . esc_html( ab_seo_tx( array( 'de' => 'Webseite', 'en' => 'Website', 'es' => 'Sitio web', 'fr' => 'Site web' ) ) ) . ' <span class="ab-freiwillig">(' . $fw . ')</span></label><input id="url" name="url" type="url" value="' . esc_attr( $k['comment_author_url'] ) . '" size="30" maxlength="200" autocomplete="url"></p>',
		);
		return $f;
	}
);

/**
 * Ist ein Plugin aktiv, dessen Ordner- oder Dateiname den Begriff enthält?
 *
 * @param string $teil Teil des Plugin-Pfads.
 * @return bool
 */
function ab_seo_plugin_aktiv( $teil ) {
	foreach ( (array) get_option( 'active_plugins', array() ) as $p ) {
		if ( false !== stripos( $p, $teil ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Datenschutz unter dem Absendeknopf, wie auf den Schwesterseiten:
 * eine Zeile „Datenschutz“ zum Aufklappen (ab 0.9.2); der Link zur Datenschutzerklärung steht nur noch im aufgeklappten Text (ab 0.18.1).
 * Der Text richtet sich nach dem, was auf der Seite wirklich läuft (Prüfung vor Freigabe, Spamschutz, Gravatar).
 */
add_filter(
	'comment_form_submit_field',
	function ( $feld ) {
		$url  = ab_seo_datenschutz_url();
		$satz = array();
		$satz[] = ab_seo_tx( array( 'de' => 'Du kannst deinen Kommentar ohne Name, E-Mail-Adresse und Webseite absenden – diese Angaben sind freiwillig.', 'en' => 'You can send your comment without name, email address and website – these details are optional.', 'es' => 'Puedes enviar tu comentario sin nombre, correo electrónico ni sitio web: estos datos son voluntarios.', 'fr' => 'Vous pouvez envoyer votre commentaire sans nom, adresse e-mail ni site web : ces informations sont facultatives.' ) );
		$satz[] = ab_seo_tx( array( 'de' => 'Gespeichert werden dein Kommentar, Zeitpunkt und IP-Adresse sowie das, was du freiwillig einträgst.', 'en' => 'We store your comment, the time and your IP address, plus anything you enter voluntarily.', 'es' => 'Se guardan tu comentario, la fecha y hora y tu dirección IP, además de lo que indiques voluntariamente.', 'fr' => 'Sont enregistrés votre commentaire, la date et l’heure, votre adresse IP ainsi que ce que vous indiquez volontairement.' ) );
		$satz[] = ab_seo_tx( array( 'de' => 'Kommentar, Name und Webseite sind öffentlich sichtbar, die E-Mail-Adresse nie.', 'en' => 'Comment, name and website are public, the email address never.', 'es' => 'El comentario, el nombre y el sitio web son públicos; el correo electrónico, nunca.', 'fr' => 'Le commentaire, le nom et le site web sont publics, l’adresse e-mail jamais.' ) );
		if ( get_option( 'comment_moderation' ) ) {
			$satz[] = ab_seo_tx( array( 'de' => 'Kommentare werden vor der Veröffentlichung geprüft.', 'en' => 'Comments are checked before they are published.', 'es' => 'Los comentarios se revisan antes de publicarse.', 'fr' => 'Les commentaires sont vérifiés avant d’être publiés.' ) );
		}
		if ( ab_seo_plugin_aktiv( 'akismet' ) ) {
			$satz[] = ab_seo_tx( array( 'de' => 'Zur Spam-Abwehr kann Akismet (Automattic) den Kommentar prüfen.', 'en' => 'Akismet (Automattic) may check the comment for spam.', 'es' => 'Para evitar el spam, Akismet (Automattic) puede revisar el comentario.', 'fr' => 'Pour lutter contre le spam, Akismet (Automattic) peut vérifier le commentaire.' ) );
		} elseif ( ab_seo_plugin_aktiv( 'spamschutz' ) ) {
			$satz[] = ab_seo_tx( array( 'de' => 'Der Spamschutz prüft jeden Kommentar auf dem eigenen Server, ohne externe Dienste.', 'en' => 'The spam filter checks every comment on our own server, without outside services.', 'es' => 'El filtro antispam revisa cada comentario en el propio servidor, sin servicios externos.', 'fr' => 'Le filtre anti-spam vérifie chaque commentaire sur notre propre serveur, sans service externe.' ) );
		}
		$satz[] = get_option( 'show_avatars' )
			? ab_seo_tx( array( 'de' => 'Wenn du eine E-Mail-Adresse angibst, wird daraus eine verschlüsselte Zeichenfolge an Gravatar geschickt, um ein Profilbild zu zeigen.', 'en' => 'If you enter an email address, a hashed string made from it is sent to Gravatar to show a profile picture.', 'es' => 'Si indicas un correo electrónico, se envía a Gravatar una cadena cifrada generada a partir de él para mostrar una foto de perfil.', 'fr' => 'Si vous indiquez une adresse e-mail, une chaîne chiffrée créée à partir de celle-ci est envoyée à Gravatar pour afficher une photo de profil.' ) )
			: ab_seo_tx( array( 'de' => 'Es werden keine Profilbilder von Gravatar geladen und keine Cookies gesetzt.', 'en' => 'No Gravatar pictures are loaded and no cookies are set.', 'es' => 'No se cargan fotos de perfil de Gravatar ni se instalan cookies.', 'fr' => 'Aucune photo de profil Gravatar n’est chargée et aucun cookie n’est déposé.' ) );
		$satz[] = ab_seo_tx( array( 'de' => 'Du kannst jederzeit verlangen, dass dein Kommentar gelöscht wird.', 'en' => 'You can ask for your comment to be deleted at any time.', 'es' => 'Puedes pedir en cualquier momento que se borre tu comentario.', 'fr' => 'Vous pouvez demander à tout moment la suppression de votre commentaire.' ) );
		$z_a  = ab_seo_tx( array( 'de' => 'Datenschutz', 'en' => 'Privacy', 'es' => 'Privacidad', 'fr' => 'Confidentialité' ) );
		$z_b  = ab_seo_tx( array( 'de' => 'Datenschutzerklärung', 'en' => 'Privacy policy', 'es' => 'Política de privacidad', 'fr' => 'Politique de confidentialité' ) );
		$mehr = ab_seo_tx( array( 'de' => 'Mehr dazu in der', 'en' => 'More in the', 'es' => 'Más información en la', 'fr' => 'Plus d’informations dans la' ) );
		$ende = $url ? ' ' . esc_html( $mehr ) . ' <a href="' . esc_url( $url ) . '">' . esc_html( $z_b ) . '</a>.' : '';
		return $feld . '<div class="ab-datenschutz"><details><summary><span>' . esc_html( $z_a ) . '</span></summary><p>' . esc_html( implode( ' ', $satz ) ) . $ende . '</p></details></div>';
	}
);

/**
 * Macht nackte Internetadressen anklickbar – aber nur dort, wo sie wirklich als
 * Text stehen. Adressen innerhalb von Tags (etwa in href="…") und innerhalb
 * bereits vorhandener Links bleiben unangetastet, sonst erscheint der Link-Code
 * sichtbar im Artikel.
 *
 * @param string $html Ausschnitt mit möglichen Adressen.
 * @return string
 */
function ab_seo_adressen_verlinken( $html ) {
	$teile = preg_split( '~(<a\b[^>]*>.*?</a>|<[^>]+>)~is', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	$raus  = '';
	foreach ( $teile as $i => $teil ) {
		if ( 1 === $i % 2 ) {
			$raus .= $teil;
			continue;
		}
		$raus .= preg_replace_callback(
			'~(https?://[^\s<]+?)([.,;)]*)(?=\s|$|\s–\s)~',
			function ( $u ) {
				return '<a href="' . esc_url( $u[1] ) . '" rel="noopener" target="_blank">' . esc_html( $u[1] ) . '</a>' . $u[2];
			},
			$teil
		);
	}
	return $raus;
}

/**
 * Quellenangaben wie in wissenschaftlichen Texten: [S1] im Text wird zu einer kleinen verlinkten Hochzahl,
 * die Quellenliste bekommt Nummern, Sprungmarken und anklickbare Adressen.
 *
 * @param string $inhalt Inhalt.
 * @return string
 */
function ab_seo_fussnoten( $inhalt ) {
	if ( ! is_singular() || ! in_the_loop() || ! is_main_query() || false === strpos( $inhalt, '[S' ) ) {
		return $inhalt;
	}
	$teile = preg_split( '~(?=<h2[^>]*id="(?:quellen|sources|references)")~', $inhalt, 2 );
	$text  = $teile[0];
	$liste = isset( $teile[1] ) ? $teile[1] : '';

	// Zusammenhängende Marken wie "[S1] [S9]" werden zu einer Hochzahl "1, 9".
	$text = preg_replace_callback(
		'~(?:\s*\[S\d+\])+~',
		function ( $m ) {
			preg_match_all( '~\[S(\d+)\]~', $m[0], $z );
			$links = array();
			foreach ( $z[1] as $n ) {
				$links[] = '<a href="#quelle-s' . (int) $n . '" class="ab-fn__link" aria-label="' . esc_attr( ab_seo_tx( array( 'de' => 'Quelle', 'en' => 'Source', 'es' => 'Fuente', 'fr' => 'Source' ) ) ) . ' ' . (int) $n . '">' . (int) $n . '</a>';
			}
			return '<sup class="ab-fn">' . implode( ', ', $links ) . '</sup>';
		},
		$text
	);

	$liste = preg_replace_callback(
		'~<p>\[S(\d+)\]:\s*(.*?)</p>~s',
		function ( $m ) {
			$n    = (int) $m[1];
			$txt  = ab_seo_adressen_verlinken( $m[2] );
			return '<p class="ab-quelle" id="quelle-s' . $n . '"><span class="ab-quelle__nr">' . $n . '</span><span class="ab-quelle__text">' . $txt . ' <a class="ab-quelle__zurueck" href="#top" aria-label="' . esc_attr( ab_seo_tx( array( 'de' => 'Zurück zum Text', 'en' => 'Back to the text', 'es' => 'Volver al texto', 'fr' => 'Retour au texte' ) ) ) . '" onclick="history.back();return false;">↩</a></span></p>';
		},
		$liste
	);
	// Quellen im Format <p id="quelle-sN">[SN] …: Marke als Nummer zeigen.
	$liste = preg_replace( '~(<p[^>]*id="quelle-s(\d+)"[^>]*>)\[S\2\]~', '$1[$2]', $liste );
	// Verweise innerhalb der Quellenliste ([S2]) als Sprung zur Quelle.
	$liste = preg_replace_callback(
		'~\[S(\d+)\]~',
		function ( $z ) {
			return '<a href="#quelle-s' . (int) $z[1] . '" class="ab-fn__link">[' . (int) $z[1] . ']</a>';
		},
		$liste
	);
	return $text . $liste;
}
add_filter( 'the_content', 'ab_seo_fussnoten', 15 );

/**
 * 0.21.1: Autorenfoto schärfer – Original nehmen, solange es höchstens 900 px breit ist, sonst 'large'.
 *
 * @param int $id Anhang-ID.
 * @return string Bildgröße.
 */
function ab_seo_autor_bildgroesse( $id ) {
	$m = wp_get_attachment_metadata( $id );
	return ( is_array( $m ) && ! empty( $m['width'] ) && (int) $m['width'] <= 900 ) ? 'full' : 'large';
}
