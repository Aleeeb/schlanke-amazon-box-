<?php
/**
 * 404-Monitor (ab 0.18.0): merkt sich Adressen, die „nicht gefunden“ ergeben haben (nach den eingetragenen Weiterleitungen),
 * zeigt sie im Reiter „404-Monitor“ mit Vorschlag für ein Ziel und legt auf Knopfdruck eine Weiterleitung an.
 * Gespeichert wird nur Pfad, Zähler, Zeit und die Herkunfts-Domain (keine IP-Adressen, keine Personendaten).
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AB_SEO_404_MAX', 300 );

/**
 * Soll dieser Pfad ignoriert werden (Bots, Dateien, WordPress-Interna)?
 *
 * @param string $pfad Pfad mit Schrägstrich am Anfang.
 * @return bool
 */
function ab_seo_404_ignorieren( $pfad ) {
	$pfad = strtolower( (string) $pfad );
	if ( strlen( $pfad ) > 200 || false !== strpos( $pfad, '..' ) ) {
		return true;
	}
	if ( preg_match( '~^/(wp-|xmlrpc|\.well-known|cgi-bin|feed|comments/feed)~', $pfad ) || preg_match( '~/\.[a-z]~', $pfad ) ) {
		return true;
	}
	return (bool) preg_match( '~\.(php\d?|asp|aspx|jsp|env|git|sql|zip|gz|bak|ini|log|js|css|map|json|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|eot|txt)$~', $pfad );
}

/**
 * Ähnlichster Seitenname zu einem nicht gefundenen Pfad.
 *
 * @param string   $pfad  Nicht gefundener Pfad.
 * @param string[] $namen Seitennamen (Slugs) der veröffentlichten Seiten.
 * @return string Slug oder leer (nur ab 60 % Ähnlichkeit).
 */
function ab_seo_404_vorschlag( $pfad, $namen ) {
	$teile = array_values( array_filter( explode( '/', strtolower( (string) $pfad ) ) ) );
	$slug  = $teile ? end( $teile ) : '';
	$slug  = preg_replace( '~\.(html?|php)$~', '', $slug );
	if ( '' === $slug ) {
		return '';
	}
	$beste = '';
	$max   = 0;
	foreach ( $namen as $n ) {
		$n = strtolower( (string) $n );
		if ( '' === $n ) {
			continue;
		}
		similar_text( $slug, $n, $prozent );
		if ( false !== strpos( $n, $slug ) || false !== strpos( $slug, $n ) ) {
			$prozent = max( $prozent, 75 );
		}
		if ( $prozent > $max ) {
			$max   = $prozent;
			$beste = $n;
		}
	}
	return $max >= 60 ? $beste : '';
}

/**
 * Liste mit neuem Treffer fortschreiben (rein rechnerisch).
 *
 * @param array  $liste Bisherige Liste: pfad => n, erst, zuletzt, von.
 * @param string $pfad  Pfad.
 * @param string $von   Herkunfts-Domain oder leer.
 * @param int    $jetzt Zeit.
 * @return array
 */
function ab_seo_404_eintragen( $liste, $pfad, $von, $jetzt ) {
	if ( isset( $liste[ $pfad ] ) ) {
		++$liste[ $pfad ]['n'];
		$liste[ $pfad ]['zuletzt'] = $jetzt;
		if ( '' !== $von ) {
			$liste[ $pfad ]['von'] = $von;
		}
	} else {
		$liste[ $pfad ] = array( 'n' => 1, 'erst' => $jetzt, 'zuletzt' => $jetzt, 'von' => $von );
	}
	if ( count( $liste ) > AB_SEO_404_MAX ) {
		uasort(
			$liste,
			function ( $a, $b ) {
				return $b['zuletzt'] <=> $a['zuletzt'];
			}
		);
		$liste = array_slice( $liste, 0, AB_SEO_404_MAX, true );
	}
	return $liste;
}

add_action(
	'template_redirect',
	function () {
		if ( ab_seo_fremdes_seo() || ! is_404() || ! isset( $_SERVER['REQUEST_URI'] ) || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		$pfad = ab_seo_wl_pfad( wp_unslash( $_SERVER['REQUEST_URI'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- nur der Pfad wird gespeichert.
		if ( ab_seo_404_ignorieren( $pfad ) ) {
			return;
		}
		$von = '';
		if ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$h   = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), PHP_URL_HOST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$von = substr( preg_replace( '/^www\./', '', strtolower( $h ) ), 0, 80 );
		}
		$liste = ab_seo_404_eintragen( (array) get_option( 'ab_seo_404', array() ), $pfad, $von, time() );
		update_option( 'ab_seo_404', $liste, false );
	},
	99
);

/**
 * Anzahl der Adressen mit mindestens 3 Aufrufen in den letzten 30 Tagen (für die Ampel).
 *
 * @return array pfad => Daten
 */
function ab_seo_404_auffaellig() {
	$aus = array();
	foreach ( (array) get_option( 'ab_seo_404', array() ) as $pfad => $d ) {
		if ( $d['n'] >= 3 && $d['zuletzt'] > time() - 30 * DAY_IN_SECONDS ) {
			$aus[ $pfad ] = $d;
		}
	}
	return $aus;
}

/**
 * Reiter „404-Monitor“.
 */
function ab_seo_404_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$liste = (array) get_option( 'ab_seo_404', array() );
	$msg   = '';
	if ( isset( $_POST['ab_seo_404_aktion'] ) && check_admin_referer( 'ab_seo_404', '_wpnonce_404' ) ) {
		$aktion = sanitize_key( wp_unslash( $_POST['ab_seo_404_aktion'] ) );
		$pfad   = isset( $_POST['pfad'] ) ? ab_seo_wl_pfad( sanitize_text_field( wp_unslash( $_POST['pfad'] ) ) ) : '';
		if ( 'leeren' === $aktion ) {
			$liste = array();
			$msg   = 'Liste geleert.';
		} elseif ( 'ignorieren' === $aktion && isset( $liste[ $pfad ] ) ) {
			unset( $liste[ $pfad ] );
			$msg = 'Entfernt.';
		} elseif ( 'anlegen' === $aktion && isset( $liste[ $pfad ] ) ) {
			$ziel = isset( $_POST['ziel'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['ziel'] ) ) ) : '';
			$zh   = wp_parse_url( $ziel, PHP_URL_HOST );
			if ( '' === $ziel || ( $zh && $zh !== wp_parse_url( home_url(), PHP_URL_HOST ) ) || ( ! $zh && 0 !== strpos( $ziel, '/' ) ) ) {
				$msg = 'Ziel fehlt oder liegt nicht auf dieser Seite (mit / am Anfang eintragen).';
			} elseif ( ab_seo_wl_pfad( $ziel ) === $pfad ) {
				$msg = 'Ziel und alte Adresse sind gleich.';
			} else {
				ab_seo_wl_hinzu( $pfad, $ziel );
				unset( $liste[ $pfad ] );
				$msg = 'Weiterleitung angelegt: ' . $pfad . ' → ' . $ziel;
			}
		}
		update_option( 'ab_seo_404', $liste, false );
	}
	global $wpdb;
	$namen = array();
	$ids   = array();
	foreach ( (array) $wpdb->get_results( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('post','page')" ) as $z ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$namen[]               = $z->post_name;
		$ids[ $z->post_name ] = (int) $z->ID;
	}
	uasort(
		$liste,
		function ( $a, $b ) {
			return $b['n'] <=> $a['n'];
		}
	);
	echo '<div class="wrap"><h1>1AB SEO &amp; Social</h1>';
	ab_seo_reiter( '404' );
	if ( '' !== $msg ) {
		echo '<div class="notice notice-info inline"><p>' . esc_html( $msg ) . '</p></div>';
	}
	echo '<p>Hier stehen Adressen, die Besucher oder Suchmaschinen aufgerufen haben und die „nicht gefunden“ (404) ergaben, nachdem die Weiterleitungsliste schon geprüft wurde. Gespeichert werden nur Adresse, Zähler, Zeit und die Herkunfts-Domain. Dateien, WordPress-Interna und typische Bot-Aufrufe werden nicht gezählt. Ziel eintragen und „Weiterleitung anlegen“ drücken; der Vorschlag kommt aus dem ähnlichsten Seitennamen.</p>';
	if ( ! $liste ) {
		echo '<p><strong>Keine 404-Adressen gemerkt.</strong></p></div>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th>Adresse</th><th style="width:70px">Aufrufe</th><th style="width:130px">Zuletzt</th><th style="width:140px">Von</th><th style="width:48%">Weiterleiten auf</th></tr></thead><tbody>';
	foreach ( array_slice( $liste, 0, 100, true ) as $pfad => $d ) {
		$v    = ab_seo_404_vorschlag( $pfad, $namen );
		$vorl = '';
		if ( '' !== $v && isset( $ids[ $v ] ) ) {
			$vorl = (string) wp_parse_url( get_permalink( $ids[ $v ] ), PHP_URL_PATH );
		}
		echo '<tr><td><code>' . esc_html( $pfad ) . '</code></td><td>' . (int) $d['n'] . '</td><td>' . esc_html( wp_date( 'd.m.Y H:i', (int) $d['zuletzt'] ) ) . '</td><td>' . esc_html( $d['von'] ) . '</td><td><form method="post" style="display:flex;gap:6px;flex-wrap:wrap">';
		wp_nonce_field( 'ab_seo_404', '_wpnonce_404' );
		echo '<input type="hidden" name="pfad" value="' . esc_attr( $pfad ) . '"><input type="text" name="ziel" class="regular-text" style="flex:1;min-width:180px" value="' . esc_attr( $vorl ) . '" placeholder="/ziel-artikel/">';
		echo '<button class="button button-primary" name="ab_seo_404_aktion" value="anlegen">Weiterleitung anlegen</button><button class="button" name="ab_seo_404_aktion" value="ignorieren">Ignorieren</button></form></td></tr>';
	}
	echo '</tbody></table>';
	echo '<form method="post" style="margin-top:12px">';
	wp_nonce_field( 'ab_seo_404', '_wpnonce_404' );
	echo '<button class="button" name="ab_seo_404_aktion" value="leeren">Liste leeren</button></form></div>';
}
