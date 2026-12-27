<?php
/**
 * Kleine Aufgaben, die bis 0.21 einzelne Code-Snippets erledigt haben: Kategorien für Seiten, E-Mail-Adressen in Kommentarnamen,
 * Schalter für Dank-Karte und Kategorien auf der Einstellungsseite. Alles verträgt sich mit noch laufenden alten Snippets.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dürfen Seiten Kategorien haben? Ohne Einstellung entscheidet einmalig der Bestand:
 * Tragen veröffentlichte Seiten schon Kategorien, bleibt es dabei an. So wird nie eine Kategorieseite leer.
 *
 * @return bool
 */
function ab_seo_seiten_kategorien_an() {
	$o = get_option( 'ab_seo_seiten_kategorien', null );
	if ( null === $o || '' === $o ) {
		global $wpdb;
		$o = (int) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->posts} p JOIN {$wpdb->term_relationships} r ON r.object_id = p.ID JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id = r.term_taxonomy_id WHERE p.post_type = 'page' AND p.post_status = 'publish' AND t.taxonomy = 'category' AND t.term_id <> %d LIMIT 1", (int) get_option( 'default_category' ) ) ) ? '1' : '0'; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( 'ab_seo_seiten_kategorien', $o );
	}
	return '1' === (string) $o;
}

add_action(
	'init',
	static function () {
		if ( ab_seo_seiten_kategorien_an() ) {
			register_taxonomy_for_object_type( 'category', 'page' );
		}
	}
);

/** Kategorieseiten zeigen dann auch Seiten. */
add_action(
	'pre_get_posts',
	static function ( $q ) {
		if ( ! is_admin() && $q->is_main_query() && $q->is_category() && ! $q->get( 'post_type' ) && ab_seo_seiten_kategorien_an() ) {
			$q->set( 'post_type', array( 'post', 'page' ) );
		}
	}
);

/** Datenschutz: Hat jemand seine E-Mail-Adresse als Namen eingetragen, erscheint öffentlich nur der Teil vor dem @. */
add_filter(
	'get_comment_author',
	static function ( $name ) {
		return ! is_admin() && is_string( $name ) && is_email( trim( $name ) ) ? strstr( trim( $name ), '@', true ) : $name;
	},
	20
);

/**
 * Läuft noch ein Code-Snippet, das dieses Stück Text enthält? Ergebnis eine Stunde gemerkt.
 * Nur auf Seiten aufrufen, auf denen es darauf ankommt.
 *
 * @param string $text Suchtext.
 * @return bool
 */
function ab_seo_snippet_aktiv( $text ) {
	if ( ! defined( 'CODE_SNIPPETS_VERSION' ) && ! function_exists( 'code_snippets' ) ) {
		return false;
	}
	$k = 'ab_seo_sn_' . substr( md5( $text ), 0, 12 );
	$m = get_transient( $k );
	if ( false === $m ) {
		global $wpdb;
		$alt = $wpdb->suppress_errors( true );
		$m   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}snippets WHERE active = 1 AND code LIKE %s", '%' . $wpdb->esc_like( $text ) . '%' ) ) > 0 ? 'ja' : 'nein'; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $alt );
		set_transient( $k, $m, HOUR_IN_SECONDS );
	}
	return 'ja' === $m;
}

add_action(
	'admin_init',
	static function () {
		$ja = static function ( $w ) {
			return '1' === (string) $w ? '1' : '0';
		};
		register_setting( 'ab_seo', 'ab_seo_seiten_kategorien', array( 'sanitize_callback' => $ja ) );
		register_setting( 'ab_seo', 'ab_seo_dankkarte', array( 'sanitize_callback' => $ja ) );
	}
);

add_action(
	'ab_seo_einstellungen_felder',
	static function () {
		echo '<h2>Artikelende und Kategorien</h2>';
		foreach ( array(
			'ab_seo_dankkarte'         => array( 'Dank-Karte am Artikelende', function_exists( 'dk_karte_html' ) ? 'Zurzeit zeigt noch das alte Code-Snippet die Karte. Sobald es aus ist, übernimmt 1AB SEO.' : 'Ersetzt den alten Schlusstext beim Anzeigen, die Artikel bleiben unverändert.', '0' !== (string) get_option( 'ab_seo_dankkarte', '1' ) ),
			'ab_seo_seiten_kategorien' => array( 'Kategorien auch für Seiten', 'Kategorieseiten zeigen dann Beiträge und Seiten. Beim Ausschalten werden Kategorien von Seiten nicht gelöscht, nur nicht mehr angezeigt.', ab_seo_seiten_kategorien_an() ),
		) as $k => $f ) {
			echo '<p><input type="hidden" name="' . esc_attr( $k ) . '" value="0"><label><input type="checkbox" name="' . esc_attr( $k ) . '" value="1"' . checked( true, $f[2], false ) . '> ' . esc_html( $f[0] ) . '</label><br><span class="description">' . esc_html( $f[1] ) . '</span></p>';
		}
	}
);
