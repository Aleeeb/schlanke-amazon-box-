<?php
/**
 * Kaputte interne Links (ab 0.18.0): prüft per Knopfdruck alle Links im Text auf die eigene Seite.
 * Erst ohne Netz (WordPress kennt die Adresse als Beitrag, Weiterleitungsliste, Upload-Datei), nur für den Rest
 * eine kurze Kopfabfrage (HEAD) an die eigene Seite, höchstens 120 pro Lauf. Externe Links werden nicht geprüft.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Alle href-Adressen aus HTML.
 *
 * @param string $html Inhalt.
 * @return string[]
 */
function ab_seo_lp_hrefs( $html ) {
	if ( ! preg_match_all( '~<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']~i', (string) $html, $m ) ) {
		return array();
	}
	return array_values( array_unique( array_map( 'html_entity_decode', $m[1] ) ) );
}

/**
 * Soll der interne Pfad überhaupt geprüft werden?
 *
 * @param string $pfad Pfad mit Schrägstrich am Anfang ('' = kein interner Link).
 * @return bool
 */
function ab_seo_lp_pruefbar( $pfad ) {
	if ( '' === $pfad ) {
		return false;
	}
	return ! preg_match( '~^/(wp-admin|wp-json|wp-login|wp-content/(?!uploads/)|wp-includes|feed|xmlrpc)~i', $pfad );
}

/**
 * Prüft alle veröffentlichten Seiten und Beiträge.
 *
 * @return array zeit, posts, links, offen, befunde (Liste: post, titel, edit, href, art, ziel)
 */
function ab_seo_lp_lauf() {
	@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	$host   = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	$wl     = function_exists( 'ab_seo_wl_liste' ) ? ab_seo_wl_liste() : array();
	$up     = wp_upload_dir();
	$ps     = get_posts(
		array(
			'post_type'      => array( 'page', 'post' ),
			'post_status'    => 'publish',
			'posts_per_page' => 2000,
			'no_found_rows'  => true,
		)
	);
	$status = array(); // vollständiger Pfad mit Anfrage → array( art, ziel ).
	$warte  = array();
	$treffer = array();
	$links  = 0;
	foreach ( $ps as $s ) {
		foreach ( ab_seo_lp_hrefs( $s->post_content ) as $href ) {
			$pfad = ab_seo_ampel_intern( $href, $host );
			if ( ! ab_seo_lp_pruefbar( $pfad ) ) {
				continue;
			}
			++$links;
			$q   = (string) wp_parse_url( $href, PHP_URL_QUERY );
			$key = $pfad . ( '' !== $q ? '?' . $q : '' );
			if ( ! isset( $status[ $key ] ) ) {
				$status[ $key ] = ab_seo_lp_vorpruefung( $pfad, $q, $wl, $up );
				if ( null === $status[ $key ] ) {
					$warte[ $key ] = true;
				}
			}
			$treffer[] = array( $s, $href, $key );
		}
	}
	$offen = 0;
	$n     = 0;
	foreach ( array_keys( $warte ) as $key ) {
		if ( $n >= 120 ) {
			$status[ $key ] = array( 'art' => 'offen', 'ziel' => '' );
			++$offen;
			continue;
		}
		++$n;
		$r = wp_remote_head( home_url( $key ), array( 'timeout' => 6, 'redirection' => 0 ) );
		if ( is_wp_error( $r ) ) {
			$status[ $key ] = array( 'art' => 'offen', 'ziel' => '' );
			++$offen;
			continue;
		}
		$c = (int) wp_remote_retrieve_response_code( $r );
		if ( 404 === $c || 410 === $c ) {
			$status[ $key ] = array( 'art' => 'fehlt', 'ziel' => '' );
		} elseif ( $c >= 300 && $c < 400 ) {
			$status[ $key ] = array( 'art' => 'weiter', 'ziel' => (string) wp_remote_retrieve_header( $r, 'location' ) );
		} elseif ( 200 === $c ) {
			$status[ $key ] = array( 'art' => 'ok', 'ziel' => '' );
		} else {
			$status[ $key ] = array( 'art' => 'offen', 'ziel' => '' );
			++$offen;
		}
	}
	$befunde = array();
	foreach ( $treffer as $t ) {
		$st = $status[ $t[2] ];
		if ( in_array( $st['art'], array( 'ok', 'offen' ), true ) ) {
			continue;
		}
		$befunde[] = array(
			'post'  => $t[0]->ID,
			'titel' => wp_strip_all_tags( get_the_title( $t[0] ) ),
			'edit'  => get_edit_post_link( $t[0]->ID, 'raw' ),
			'href'  => $t[1],
			'art'   => $st['art'],
			'ziel'  => $st['ziel'],
		);
	}
	usort(
		$befunde,
		function ( $a, $b ) {
			$rang = array( 'fehlt' => 0, 'unveroeffentlicht' => 1, 'weiter' => 2 );
			return ( $rang[ $a['art'] ] ?? 3 ) <=> ( $rang[ $b['art'] ] ?? 3 );
		}
	);
	$aus = array(
		'zeit'    => time(),
		'posts'   => count( $ps ),
		'links'   => $links,
		'offen'   => $offen,
		'befunde' => array_slice( $befunde, 0, 300 ),
		'gesamt'  => count( $befunde ),
	);
	update_option( 'ab_seo_lp', $aus, false );
	return $aus;
}

/**
 * Prüfung ohne Netz.
 *
 * @param string $pfad Pfad.
 * @param string $q    Anfrage-Teil.
 * @param array  $wl   Weiterleitungsliste.
 * @param array  $up   wp_upload_dir().
 * @return array|null array( art, ziel ) oder null = braucht Kopfabfrage.
 */
function ab_seo_lp_vorpruefung( $pfad, $q, $wl, $up ) {
	if ( '/' === $pfad || '/' === $pfad . '/' ) {
		return array( 'art' => 'ok', 'ziel' => '' );
	}
	if ( 0 === strpos( $pfad, '/wp-content/uploads/' ) ) {
		$datei = rtrim( $up['basedir'], '/' ) . substr( $pfad, strlen( '/wp-content/uploads' ) );
		return array( 'art' => file_exists( $datei ) ? 'ok' : 'fehlt', 'ziel' => '' );
	}
	$id = url_to_postid( home_url( $pfad . ( '' !== $q ? '?' . $q : '' ) ) );
	if ( $id ) {
		return array( 'art' => 'publish' === get_post_status( $id ) || 'inherit' === get_post_status( $id ) ? 'ok' : 'unveroeffentlicht', 'ziel' => '' );
	}
	$w = ab_seo_wl_pfad( $pfad );
	if ( isset( $wl[ $w ] ) ) {
		return array( 'art' => 'weiter', 'ziel' => $wl[ $w ] );
	}
	return null;
}

/**
 * Beschriftung einer Art.
 *
 * @param string $art Art.
 * @return string
 */
function ab_seo_lp_art_text( $art ) {
	$t = array(
		'fehlt'             => 'Seite nicht gefunden (404)',
		'unveroeffentlicht' => 'Ziel ist kein veröffentlichter Beitrag',
		'weiter'            => 'wird weitergeleitet',
	);
	return $t[ $art ] ?? $art;
}

/**
 * Reiter „Kaputte Links“.
 */
function ab_seo_lp_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['ab_seo_lp_lauf'] ) && check_admin_referer( 'ab_seo_lp', '_wpnonce_lp' ) ) {
		ab_seo_lp_lauf();
	}
	$d = get_option( 'ab_seo_lp', array() );
	echo '<div class="wrap"><h1>1AB SEO &amp; Social</h1>';
	ab_seo_reiter( 'defekt' );
	echo '<p>Prüft alle Links in Seiten und Beiträgen, die auf diese Seite zeigen: Gibt es das Ziel noch, ist es veröffentlicht, läuft es über eine Weiterleitung? Externe Links werden nicht geprüft. Die Prüfung läuft nur auf Knopfdruck und kann bei vielen Beiträgen eine halbe Minute dauern.</p>';
	echo '<form method="post">';
	wp_nonce_field( 'ab_seo_lp', '_wpnonce_lp' );
	echo '<button class="button button-primary" name="ab_seo_lp_lauf" value="1">Jetzt prüfen</button></form>';
	if ( empty( $d['zeit'] ) ) {
		echo '<p>Noch nicht geprüft.</p></div>';
		return;
	}
	echo '<p>Letzte Prüfung: ' . esc_html( wp_date( 'd.m.Y H:i', (int) $d['zeit'] ) ) . ' · ' . (int) $d['posts'] . ' Seiten, ' . (int) $d['links'] . ' interne Links, <strong>' . (int) $d['gesamt'] . ' Befunde</strong>' . ( $d['offen'] ? ', ' . (int) $d['offen'] . ' nicht prüfbar (Zeitüberschreitung oder Limit)' : '' ) . '.</p>';
	if ( ! $d['befunde'] ) {
		echo '<p>Alle geprüften Links sind in Ordnung.</p></div>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th>Artikel</th><th>Link</th><th style="width:240px">Befund</th></tr></thead><tbody>';
	foreach ( $d['befunde'] as $b ) {
		echo '<tr><td><a href="' . esc_url( $b['edit'] ) . '">' . esc_html( $b['titel'] ) . '</a></td><td><code>' . esc_html( $b['href'] ) . '</code></td><td>' . esc_html( ab_seo_lp_art_text( $b['art'] ) ) . ( '' !== $b['ziel'] ? ' → <code>' . esc_html( $b['ziel'] ) . '</code>' : '' ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
}
