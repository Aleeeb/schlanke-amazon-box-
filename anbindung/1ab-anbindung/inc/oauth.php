<?php
/**
 * Anmeldung: OAuth 2.1, nur „Authorization Code“ mit PKCE S256, nur für Claude.
 *
 * Bewusst keine offene Client-Registrierung (DCR): Zugelassen sind nur Client-Kennungen auf claude.ai / claude.com
 * (Client ID Metadata Document) und die auf der Einstellungsseite angezeigte eigene Kennung.
 * Die Kennungs-Adresse wird nicht abgerufen (kein SSRF), denn die Rücksprung-Adresse ist fest vorgegeben.
 * Schutz bietet damit: fester Rücksprung + PKCE + Zustimmung durch einen angemeldeten Administrator.
 *
 * @package AB_ANB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AB_ANB_RUECKSPRUNG  = 'https://claude.ai/api/mcp/auth_callback';
const AB_ANB_CODE_SEK     = 120;
const AB_ANB_ZUGRIFF_SEK  = 3600;
const AB_ANB_ERNEUERN_SEK = 30 * 86400;
const AB_ANB_ENDE_SEK     = 90 * 86400;

/** Aussteller. */
function ab_anb_issuer() {
	return untrailingslashit( home_url() );
}

/** Metadaten der geschützten Ressource (RFC 9728). */
function ab_anb_meta_ressource() {
	return array(
		'resource'                 => ab_anb_mcp_url(),
		'authorization_servers'    => array( ab_anb_issuer() ),
		'scopes_supported'         => array( 'lesen', 'entwurf' ),
		'bearer_methods_supported' => array( 'header' ),
		'resource_name'            => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
	);
}

/** Metadaten des Anmelde-Servers (RFC 8414). */
function ab_anb_meta_server() {
	return array(
		'issuer'                                         => ab_anb_issuer(),
		'authorization_endpoint'                         => admin_url( 'admin-post.php' ),
		'token_endpoint'                                 => rest_url( '1ab-anbindung/v1/token' ),
		'response_types_supported'                       => array( 'code' ),
		'response_modes_supported'                       => array( 'query' ),
		'grant_types_supported'                          => array( 'authorization_code', 'refresh_token' ),
		'code_challenge_methods_supported'               => array( 'S256' ),
		'token_endpoint_auth_methods_supported'          => array( 'none' ),
		'client_id_metadata_document_supported'          => true,
		'authorization_response_iss_parameter_supported' => true,
		'scopes_supported'                               => array( 'lesen', 'entwurf' ),
	);
}

/** /.well-known/… beantworten, bevor WordPress nach einer Seite sucht. */
add_action(
	'init',
	static function () {
		$pfad = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore
		if ( 0 !== strpos( $pfad, '/.well-known/oauth-' ) || ! ab_anb_an() || ! ab_anb_sicher() ) {
			return;
		}
		$mcp = (string) wp_parse_url( ab_anb_mcp_url(), PHP_URL_PATH );
		if ( in_array( $pfad, array( '/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource' . $mcp ), true ) ) {
			$d = ab_anb_meta_ressource();
		} elseif ( '/.well-known/oauth-authorization-server' === $pfad ) {
			$d = ab_anb_meta_server();
		} else {
			return;
		}
		nocache_headers();
		header( 'Cache-Control: no-store' );
		header( 'Access-Control-Allow-Origin: *' );
		wp_send_json( $d, 200, JSON_UNESCAPED_SLASHES );
	},
	0
);

/** Ist die Client-Kennung zugelassen? */
function ab_anb_client_ok( $id ) {
	if ( ! is_string( $id ) || '' === $id || strlen( $id ) > 190 ) {
		return false;
	}
	$eigen = (string) get_option( 'ab_anb_client', '' );
	if ( '' !== $eigen && hash_equals( $eigen, $id ) ) {
		return true;
	}
	// Streng: genau diese Hosts, ein Pfad, keine Zugangsdaten, kein Port, keine Abfrage, kein Fragment, keine „..“.
	return 1 === preg_match( '~^https://(?:claude\.ai|claude\.com)/[A-Za-z0-9._/-]+$~D', $id ) && false === strpos( $id, '..' );
}

/** Zufälliger Schlüssel, 256 Bit. Gespeichert wird nur die Prüfsumme. */
function ab_anb_schluessel() {
	return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore
}

function ab_anb_hash( $s ) {
	return hash( 'sha256', (string) $s );
}

/** Zeile anlegen und den Klartext-Schlüssel zurückgeben. Bei Fehler false. */
function ab_anb_ausstellen( $art, array $z ) {
	global $wpdb;
	$dauer = array(
		'code'     => AB_ANB_CODE_SEK,
		'zugriff'  => AB_ANB_ZUGRIFF_SEK,
		'erneuern' => AB_ANB_ERNEUERN_SEK,
	);
	$s  = ab_anb_schluessel();
	$ok = $wpdb->insert(
		ab_anb_t( 'zugang' ),
		array(
			'hash'      => ab_anb_hash( $s ),
			'art'       => $art,
			'familie'   => $z['familie'],
			'admin_id'  => (int) $z['admin_id'],
			'client'    => $z['client'],
			'umfang'    => $z['umfang'],
			'challenge' => 'code' === $art ? $z['challenge'] : '',
			'ablauf'    => min( time() + $dauer[ $art ], (int) $z['ende'] ),
			'ende'      => (int) $z['ende'],
			'erstellt'  => time(),
		)
	);
	return $ok ? $s : false;
}

/** Zeile zu einem Schlüssel. */
function ab_anb_zeile( $s, $art ) {
	global $wpdb;
	if ( ! is_string( $s ) || 1 !== preg_match( '~^[A-Za-z0-9_-]{43}$~D', $s ) ) {
		return null;
	}
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ab_anb_t( 'zugang' ) . ' WHERE hash = %s AND art = %s', ab_anb_hash( $s ), $art ), ARRAY_A ); // phpcs:ignore
}

/** Eine Verbindung samt allen Schlüsseln löschen. */
function ab_anb_familie_loeschen( $familie ) {
	global $wpdb;
	$wpdb->delete( ab_anb_t( 'zugang' ), array( 'familie' => $familie ) );
}

/** Genau einmal einlösen (atomar in der Datenbank, auch bei gleichzeitigen Anfragen). */
function ab_anb_einloesen( $hash ) {
	global $wpdb;
	return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . ab_anb_t( 'zugang' ) . ' SET benutzt = %d WHERE hash = %s AND benutzt = 0', time(), $hash ) ); // phpcs:ignore
}

/* ---------------------------------------------------------------- Zustimmung */

/** Anfrage prüfen. Rückgabe: array mit Werten oder WP_Error. */
function ab_anb_anfrage( array $q ) {
	foreach ( array( 'client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' ) as $k ) {
		$w[ $k ] = isset( $q[ $k ] ) && is_string( $q[ $k ] ) ? $q[ $k ] : '';
	}
	if ( ! ab_anb_client_ok( $w['client_id'] ) ) {
		return new WP_Error( 'client', 'Unbekannte Anwendung. Zugelassen ist nur Claude.' );
	}
	if ( AB_ANB_RUECKSPRUNG !== $w['redirect_uri'] ) {
		return new WP_Error( 'ruecksprung', 'Die Rücksprung-Adresse ist nicht zugelassen.' );
	}
	if ( 'code' !== $w['response_type'] ) {
		return new WP_Error( 'unsupported_response_type', 'Nicht unterstützte Anfrage.' );
	}
	if ( 'S256' !== $w['code_challenge_method'] || 1 !== preg_match( '~^[A-Za-z0-9_-]{43}$~D', $w['code_challenge'] ) ) {
		return new WP_Error( 'invalid_request', 'PKCE (S256) fehlt.' );
	}
	if ( untrailingslashit( $w['resource'] ) !== untrailingslashit( ab_anb_mcp_url() ) ) {
		return new WP_Error( 'invalid_target', 'Die Anfrage gehört zu einer anderen Adresse.' );
	}
	if ( strlen( $w['state'] ) > 2000 ) {
		return new WP_Error( 'invalid_request', 'Anfrage zu lang.' );
	}
	return $w;
}

/** Zurück zu Claude. */
function ab_anb_zurueck( array $p, $state ) {
	$p['iss'] = ab_anb_issuer();
	if ( '' !== $state ) {
		$p['state'] = $state;
	}
	nocache_headers();
	header( 'Referrer-Policy: no-referrer' );
	wp_redirect( AB_ANB_RUECKSPRUNG . '?' . http_build_query( $p, '', '&', PHP_QUERY_RFC3986 ), 302, '1AB' ); // phpcs:ignore -- feste Adresse.
	exit;
}

/** Aufruf ohne „action“: kommt er von Claude? */
function ab_anb_anmelde_aufruf() {
	return isset( $_GET['client_id'], $_GET['response_type'] ) && 'GET' === $_SERVER['REQUEST_METHOD']; // phpcs:ignore
}

add_action(
	'admin_post_nopriv',
	static function () {
		if ( ! ab_anb_anmelde_aufruf() || ! ab_anb_an() || ! ab_anb_sicher() ) {
			return;
		}
		// Erst prüfen, dann zur Anmeldung: fremde Anfragen landen nicht einmal dort.
		$w = ab_anb_anfrage( wp_unslash( $_GET ) ); // phpcs:ignore
		if ( is_wp_error( $w ) ) {
			wp_die( esc_html( $w->get_error_message() ), '1AB Anbindung', array( 'response' => 400 ) );
		}
		nocache_headers();
		wp_safe_redirect( wp_login_url( admin_url( 'admin-post.php' ) . '?' . http_build_query( $w, '', '&', PHP_QUERY_RFC3986 ) ) );
		exit;
	}
);

add_action(
	'admin_post',
	static function () {
		if ( ! ab_anb_anmelde_aufruf() ) {
			return;
		}
		ab_anb_zustimmung_seite( wp_unslash( $_GET ) ); // phpcs:ignore
		exit;
	}
);

/** Grundprüfung für beide Schritte der Zustimmung. */
function ab_anb_zustimmung_pruefen( array $q ) {
	if ( ! ab_anb_an() || ! ab_anb_sicher() ) {
		wp_die( 'Die Anbindung ist auf dieser Website ausgeschaltet.', '1AB Anbindung', array( 'response' => 403 ) );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Nur ein Administrator kann Claude verbinden.', '1AB Anbindung', array( 'response' => 403 ) );
	}
	$w = ab_anb_anfrage( $q );
	if ( is_wp_error( $w ) ) {
		wp_die( esc_html( $w->get_error_message() ), '1AB Anbindung', array( 'response' => 400 ) );
	}
	return $w;
}

/** Die Prüfzahl gilt nur für genau diese Anfrage. */
function ab_anb_nonce_name( array $w ) {
	ksort( $w );
	return 'ab_anb_' . hash( 'sha256', (string) wp_json_encode( $w ) );
}

function ab_anb_zustimmung_seite( array $q ) {
	$w = ab_anb_zustimmung_pruefen( $q );
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Frame-Options: DENY' );
	header( 'Referrer-Policy: no-referrer' );
	header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self' https://claude.ai; frame-ancestors 'none'; base-uri 'none'" );
	$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	?>
<!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Claude verbinden</title>
<style>:root{color-scheme:light dark}body{font:17px/1.55 system-ui,sans-serif;max-width:34rem;margin:8vh auto;padding:0 1rem}fieldset{border:1px solid #8886;border-radius:10px;padding:1rem;margin:1rem 0}label{display:block;margin:.4rem 0}button{font:inherit;padding:.65rem 1.2rem;border-radius:8px;border:1px solid #8888;cursor:pointer;margin:.3rem .4rem 0 0}.ja{background:#1f5c36;color:#fff;border-color:#1f5c36}small{opacity:.8}</style></head><body>
<h1>Claude mit „<?php echo esc_html( $name ); ?>“ verbinden?</h1>
<p>Die Anfrage kommt von <strong>Claude</strong>. Nach Deiner Zustimmung geht es zurück zu <strong>claude.ai</strong>.</p>
<p>Bestätige nur, wenn Du die Verbindung <strong>gerade eben selbst</strong> in Claude gestartet hast.</p>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php
	foreach ( $w as $k => $v ) {
		echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
	}
	wp_nonce_field( ab_anb_nonce_name( $w ), 'ab_anb_nonce', false );
	?>
	<input type="hidden" name="action" value="ab_anb_zustimmen">
	<fieldset><legend>Was darf Claude?</legend>
	<label><input type="radio" name="umfang" value="lesen" checked> Nur lesen</label>
	<label><input type="radio" name="umfang" value="lesen entwurf"> Lesen und eigene Entwürfe anlegen</label>
	<p><small>Veröffentlichen, Löschen, Plugins, Benutzer und Einstellungen sind nicht möglich.</small></p></fieldset>
	<p><small>Angemeldet als <?php echo esc_html( wp_get_current_user()->user_login ); ?>. Die Verbindung endet spätestens nach 90 Tagen und lässt sich jederzeit unter Einstellungen &gt; 1AB Anbindung sperren.</small></p>
	<button class="ja" name="antwort" value="ja">Verbinden</button><button name="antwort" value="nein">Abbrechen</button>
</form></body></html>
	<?php
}

add_action(
	'admin_post_ab_anb_zustimmen',
	static function () {
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) { // phpcs:ignore
			wp_die( 'Ungültiger Aufruf.', '', array( 'response' => 405 ) );
		}
		$q = wp_unslash( $_POST ); // phpcs:ignore
		$w = ab_anb_zustimmung_pruefen( $q );
		$n = isset( $q['ab_anb_nonce'] ) && is_string( $q['ab_anb_nonce'] ) ? $q['ab_anb_nonce'] : '';
		if ( ! wp_verify_nonce( $n, ab_anb_nonce_name( $w ) ) ) {
			wp_die( 'Die Seite ist abgelaufen. Bitte die Verbindung in Claude neu starten.', '1AB Anbindung', array( 'response' => 403 ) );
		}
		if ( ! isset( $q['antwort'] ) || 'ja' !== $q['antwort'] ) {
			ab_anb_zurueck( array( 'error' => 'access_denied' ), $w['state'] );
		}
		$code = ab_anb_ausstellen(
			'code',
			array(
				'familie'   => bin2hex( random_bytes( 16 ) ),
				'admin_id'  => get_current_user_id(),
				'client'    => $w['client_id'],
				'umfang'    => isset( $q['umfang'] ) && 'lesen entwurf' === $q['umfang'] ? 'lesen entwurf' : 'lesen',
				'challenge' => $w['code_challenge'],
				'ende'      => time() + AB_ANB_ENDE_SEK,
			)
		);
		if ( ! $code ) {
			ab_anb_zurueck( array( 'error' => 'server_error' ), $w['state'] );
		}
		ab_anb_log( 'Verbindung erlaubt', wp_get_current_user()->user_login );
		ab_anb_zurueck( array( 'code' => $code ), $w['state'] );
	}
);

/* ---------------------------------------------------------------- Schlüssel */

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'1ab-anbindung/v1',
			'/token',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true', // Prüfung über Code/Schlüssel und PKCE im Aufruf.
				'callback'            => 'ab_anb_token',
				'show_in_index'       => false,
			)
		);
	}
);

function ab_anb_token_antwort( $d, $status = 200 ) {
	$r = new WP_REST_Response( $d, $status );
	$r->header( 'Cache-Control', 'no-store' );
	$r->header( 'Pragma', 'no-cache' );
	return $r;
}

function ab_anb_token_fehler( $code, $status = 400 ) {
	return ab_anb_token_antwort( array( 'error' => $code ), $status );
}

/** Token-Endpunkt. Liest nur den Formular-Teil der Anfrage, nie die Adresse. */
function ab_anb_token( WP_REST_Request $req ) {
	if ( ! ab_anb_an() || ! ab_anb_sicher() ) {
		return ab_anb_token_fehler( 'temporarily_unavailable', 503 );
	}
	$b = $req->get_body_params();
	foreach ( array( 'grant_type', 'code', 'refresh_token', 'client_id', 'redirect_uri', 'code_verifier', 'resource' ) as $k ) {
		$p[ $k ] = isset( $b[ $k ] ) && is_string( $b[ $k ] ) ? $b[ $k ] : '';
	}
	if ( '' !== $p['resource'] && untrailingslashit( $p['resource'] ) !== untrailingslashit( ab_anb_mcp_url() ) ) {
		return ab_anb_token_fehler( 'invalid_target' );
	}
	if ( 'authorization_code' === $p['grant_type'] ) {
		$z = ab_anb_zeile( $p['code'], 'code' );
	} elseif ( 'refresh_token' === $p['grant_type'] ) {
		$z = ab_anb_zeile( $p['refresh_token'], 'erneuern' );
	} else {
		return ab_anb_token_fehler( 'unsupported_grant_type' );
	}
	if ( ! $z || ! hash_equals( $z['client'], $p['client_id'] ) ) {
		return ab_anb_token_fehler( 'invalid_grant' );
	}
	if ( (int) $z['benutzt'] > 0 ) {
		// Zweimal eingelöst heißt: möglicherweise gestohlen. Ganze Verbindung löschen.
		// Ausnahme: doppelte Erneuerung binnen 30 Sekunden (Netzfehler), dann nur ablehnen.
		if ( 'code' === $z['art'] || time() - (int) $z['benutzt'] > 30 ) {
			ab_anb_familie_loeschen( $z['familie'] );
			ab_anb_log( 'Verbindung gesperrt', 'Schlüssel wurde doppelt verwendet', 0, false, $z['familie'] );
		}
		return ab_anb_token_fehler( 'invalid_grant' );
	}
	if ( (int) $z['ablauf'] < time() || (int) $z['ende'] < time() || ! user_can( (int) $z['admin_id'], 'manage_options' ) || ! ab_anb_konto() ) {
		return ab_anb_token_fehler( 'invalid_grant' );
	}
	if ( 'code' === $z['art'] ) {
		$v = $p['code_verifier'];
		if ( AB_ANB_RUECKSPRUNG !== $p['redirect_uri'] || 1 !== preg_match( '~^[A-Za-z0-9._\~-]{43,128}$~D', $v )
			|| ! hash_equals( $z['challenge'], rtrim( strtr( base64_encode( hash( 'sha256', $v, true ) ), '+/', '-_' ), '=' ) ) ) { // phpcs:ignore
			// Falscher Prüfwert: Code verbrauchen, kein zweiter Versuch.
			ab_anb_einloesen( $z['hash'] );
			return ab_anb_token_fehler( 'invalid_grant' );
		}
	}
	if ( ! ab_anb_einloesen( $z['hash'] ) ) {
		return ab_anb_token_fehler( 'invalid_grant' );
	}
	$zugriff  = ab_anb_ausstellen( 'zugriff', $z );
	$erneuern = ab_anb_ausstellen( 'erneuern', $z );
	// Wurde zwischendurch gesperrt, dürfen die neuen Schlüssel nicht überleben.
	wp_cache_delete( 'ab_anb_an', 'options' );
	if ( ! $zugriff || ! $erneuern || ! ab_anb_an() || ! ab_anb_zeile( 'code' === $z['art'] ? $p['code'] : $p['refresh_token'], $z['art'] ) ) {
		ab_anb_familie_loeschen( $z['familie'] );
		return ab_anb_token_fehler( 'invalid_grant' );
	}
	ab_anb_aufraeumen();
	return ab_anb_token_antwort(
		array(
			'access_token'  => $zugriff,
			'token_type'    => 'Bearer',
			'expires_in'    => max( 1, min( AB_ANB_ZUGRIFF_SEK, (int) $z['ende'] - time() ) ),
			'refresh_token' => $erneuern,
			'scope'         => $z['umfang'],
		)
	);
}

/** Schlüssel aus dem Kopf der Anfrage prüfen. Rückgabe: Zeile oder null. */
function ab_anb_ausweis() {
	$h = '';
	foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $k ) {
		if ( ! empty( $_SERVER[ $k ] ) && is_string( $_SERVER[ $k ] ) ) {
			$h = wp_unslash( $_SERVER[ $k ] ); // phpcs:ignore
			break;
		}
	}
	if ( 1 !== preg_match( '~^Bearer ([A-Za-z0-9_-]{43})$~iD', trim( $h ), $m ) ) {
		return null;
	}
	$z = ab_anb_zeile( $m[1], 'zugriff' );
	if ( ! $z || (int) $z['ablauf'] < time() || (int) $z['ende'] < time() || ! user_can( (int) $z['admin_id'], 'manage_options' ) ) {
		return null;
	}
	return $z;
}
