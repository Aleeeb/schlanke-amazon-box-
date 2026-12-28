<?php
/**
 * 1AB Speed – Modul Speicher-Verbund.
 * Webseiten, die sich den Speicherplatz eines Hosting-Tarifs teilen, melden sich gegenseitig,
 * wie viel Platz sie belegen. Keine zentrale Stelle: jede Seite fragt jede andere.
 * Beitritt über einen Verbund-Code (Adresse einer Mitgliedsseite + gemeinsamer Schlüssel).
 * Jede Anfrage und Antwort ist mit dem Schlüssel unterschrieben (HMAC-SHA256).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ABSV_OPT', 'abspeed_verbund' );
define( 'ABSV_PREFIX', '1ABV1.' );
define( 'ABSV_MAX', 100 ); // Höchstzahl Seiten
define( 'ABSV_ALT', 3 * 86400 ); // ab diesem Alter gilt eine Meldung als veraltet

/* ================= Daten ================= */
function absv_get() {
	$d = get_option( ABSV_OPT, array() );
	$d = is_array( $d ) ? $d : array();
	return $d + array( 'key' => '', 'members' => array(), 'gone' => array(), 'rest' => array( 'bytes' => 0, 't' => 0 ), 'quota' => array( 'gb' => 0, 't' => 0 ), 'err' => array(), 'sync' => 0 );
}
function absv_save( $d ) { update_option( ABSV_OPT, $d, false ); }
function absv_active() { $d = absv_get(); return $d['key'] !== ''; }
function absv_self() { return untrailingslashit( home_url() ); }
function absv_url_ok( $u ) { return is_string( $u ) && strlen( $u ) < 200 && preg_match( '#^https://[a-z0-9.-]+(:\d+)?(/[A-Za-z0-9._~/-]*)?$#i', $u ); }
function absv_bytes( $e ) { return (int) $e['files'] + (int) $e['db']; }

/* ================= Messen ================= */
/* Ganze Installation (auch Zwischenspeicher, WordPress-Kern, Sicherungen) plus Datenbank. */
function absv_measure( $seconds = 45 ) {
	@set_time_limit( $seconds + 30 );
	$end = microtime( true ) + $seconds;
	$root = rtrim( ABSPATH, '/\\' );
	$bkdir = function_exists( 'abbk_root' ) ? abbk_root() : false;
	$roots = array( $root );
	/* wp-content kann außerhalb von ABSPATH liegen */
	if ( strpos( wp_normalize_path( WP_CONTENT_DIR ) . '/', wp_normalize_path( $root ) . '/' ) !== 0 ) { $roots[] = WP_CONTENT_DIR; }
	$sum = 0; $bk = 0; $partial = false;
	$bkn = $bkdir ? wp_normalize_path( $bkdir ) . '/' : '';
	foreach ( $roots as $r ) {
		if ( ! is_dir( $r ) ) { continue; }
		try {
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $r, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD );
			foreach ( $it as $f ) {
				if ( ! $f->isLink() && $f->isFile() ) {
					$z = (int) $f->getSize();
					$sum += $z;
					if ( $bkn !== '' && strpos( wp_normalize_path( $f->getPathname() ), $bkn ) === 0 ) { $bk += $z; }
				}
				if ( microtime( true ) > $end ) { $partial = true; break 2; }
			}
		} catch ( Exception $e ) { $partial = true; }
	}
	$db = 0;
	global $wpdb;
	if ( isset( $wpdb ) && method_exists( $wpdb, 'get_results' ) ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ), ARRAY_A );
		foreach ( (array) $rows as $row ) { $db += (int) ( isset( $row['Data_length'] ) ? $row['Data_length'] : 0 ) + (int) ( isset( $row['Index_length'] ) ? $row['Index_length'] : 0 ); }
	}
	return array( 'name' => (string) preg_replace( '/^www\./', '', (string) parse_url( home_url(), PHP_URL_HOST ) ), 'files' => $sum, 'db' => $db, 'bk' => $bk, 'partial' => $partial, 't' => time() );
}
function absv_update_self( $max_age = 43200 ) {
	$d = absv_get();
	$me = absv_self();
	if ( isset( $d['members'][ $me ] ) && time() - $d['members'][ $me ]['t'] < $max_age ) { return; }
	$m = absv_measure();
	$d = absv_get();
	$d['members'][ $me ] = $m;
	unset( $d['gone'][ $me ] );
	absv_save( $d );
}

/* ================= Zusammenführen ================= */
function absv_clean_entry( $e ) {
	if ( ! is_array( $e ) || ! isset( $e['t'], $e['files'], $e['db'] ) ) { return null; }
	return array(
		'name' => substr( sanitize_text_field( isset( $e['name'] ) ? (string) $e['name'] : '' ), 0, 80 ),
		'files' => max( 0, (int) $e['files'] ), 'db' => max( 0, (int) $e['db'] ), 'bk' => max( 0, isset( $e['bk'] ) ? (int) $e['bk'] : 0 ),
		'partial' => ! empty( $e['partial'] ), 't' => min( max( 0, (int) $e['t'] ), time() + 600 ),
	);
}
/* Fremden Stand übernehmen: je Eintrag gewinnt der neuere. Den eigenen Eintrag schreibt nur die Seite selbst. */
function absv_merge( $in ) {
	$d = absv_get();
	$me = absv_self();
	foreach ( (array) ( isset( $in['gone'] ) ? $in['gone'] : array() ) as $u => $t ) {
		if ( $u === $me || ! absv_url_ok( $u ) ) { continue; }
		$t = min( (int) $t, time() + 600 );
		if ( ! isset( $d['gone'][ $u ] ) || $t > $d['gone'][ $u ] ) { $d['gone'][ $u ] = $t; }
	}
	foreach ( (array) ( isset( $in['members'] ) ? $in['members'] : array() ) as $u => $e ) {
		$e = absv_clean_entry( $e );
		if ( ! $e || $u === $me || ! absv_url_ok( $u ) ) { continue; }
		if ( isset( $d['members'][ $u ] ) && $d['members'][ $u ]['t'] >= $e['t'] ) { continue; }
		if ( ! isset( $d['members'][ $u ] ) && count( $d['members'] ) >= ABSV_MAX ) { continue; }
		$d['members'][ $u ] = $e;
	}
	foreach ( $d['gone'] as $u => $t ) {
		if ( isset( $d['members'][ $u ] ) && $d['members'][ $u ]['t'] <= $t ) { unset( $d['members'][ $u ], $d['err'][ $u ] ); }
	}
	foreach ( array( 'rest' => 'bytes', 'quota' => 'gb' ) as $k => $f ) {
		if ( isset( $in[ $k ]['t'], $in[ $k ][ $f ] ) && (int) $in[ $k ]['t'] > $d[ $k ]['t'] ) {
			$d[ $k ] = array( $f => max( 0, $k === 'rest' ? (int) $in[ $k ][ $f ] : min( 100000, (float) $in[ $k ][ $f ] ) ), 't' => min( (int) $in[ $k ]['t'], time() + 600 ) );
		}
	}
	absv_save( $d );
	absv_apply_quota();
}
function absv_share( $d ) { return array( 'from' => absv_self(), 'members' => $d['members'], 'gone' => $d['gone'], 'rest' => $d['rest'], 'quota' => $d['quota'] ); }

/* Gemeinsame Tarifgröße auch für die Sicherung übernehmen */
function absv_apply_quota() {
	$d = absv_get();
	if ( $d['key'] === '' || $d['quota']['gb'] <= 0 ) { return; }
	if ( (float) get_option( 'abbk_quota_gb', 0 ) !== (float) $d['quota']['gb'] ) {
		$GLOBALS['absv_applying'] = true;
		update_option( 'abbk_quota_gb', (float) $d['quota']['gb'], false );
		$GLOBALS['absv_applying'] = false;
	}
}
/* Trägt jemand die Tarifgröße im Reiter Sicherung ein, gilt sie für alle */
function absv_quota_changed( $gb ) {
	if ( ! empty( $GLOBALS['absv_applying'] ) || ! absv_active() || (float) $gb <= 0 ) { return; }
	$d = absv_get();
	$d['quota'] = array( 'gb' => (float) $gb, 't' => time() );
	absv_save( $d );
}
add_action( 'update_option_abbk_quota_gb', function ( $old, $new ) { absv_quota_changed( $new ); }, 10, 2 );
add_action( 'add_option_abbk_quota_gb', function ( $name, $value ) { absv_quota_changed( $value ); }, 10, 2 );

/* ================= Übertragung ================= */
function absv_sign( $key, $what ) { return hash_hmac( 'sha256', $what, $key ); }
function absv_endpoint( $url ) { return $url . '/?rest_route=/abspeed/v1/verbund'; }

/* Eine andere Seite ansprechen. Gibt deren Stand zurück oder WP_Error. */
function absv_call( $url, $key, $payload ) {
	$time = (string) time();
	$body = wp_json_encode( $payload );
	$r = wp_safe_remote_post( absv_endpoint( $url ), array(
		'timeout' => 15, 'redirection' => 0, 'body' => $body,
		'headers' => array( 'Content-Type' => 'application/json', 'X-Absv-Time' => $time, 'X-Absv-Sign' => absv_sign( $key, "req\n$time\n$body" ) ),
	) );
	if ( is_wp_error( $r ) ) { return new WP_Error( 'absv', 'nicht erreichbar (' . $r->get_error_message() . ')' ); }
	$code = (int) wp_remote_retrieve_response_code( $r );
	$j = json_decode( wp_remote_retrieve_body( $r ), true );
	if ( $code === 401 ) { return new WP_Error( 'absv', 'lehnt den Code ab (Verbund dort verlassen oder neu angelegt?)' ); }
	if ( $code === 404 ) { return new WP_Error( 'absv', 'kennt den Verbund noch nicht (dort 1AB Speed aktualisieren)' ); }
	if ( $code !== 200 || ! isset( $j['data'], $j['sig'] ) || ! is_string( $j['data'] ) ) { return new WP_Error( 'absv', 'antwortet nicht richtig (HTTP ' . $code . ', evtl. blockt Cloudflare oder ein Sicherheits-Plugin)' ); }
	if ( ! hash_equals( absv_sign( $key, "res\n$time\n" . $j['data'] ), (string) $j['sig'] ) ) { return new WP_Error( 'absv', 'Antwort mit falscher Unterschrift' ); }
	$in = json_decode( $j['data'], true );
	return is_array( $in ) ? $in : new WP_Error( 'absv', 'Antwort unlesbar' );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'abspeed/v1', '/verbund', array( 'methods' => 'POST', 'permission_callback' => 'absv_rest_check', 'callback' => 'absv_rest' ) );
} );
function absv_rest_check( $req ) {
	$d = absv_get();
	$time = (string) $req->get_header( 'x_absv_time' );
	$sig = (string) $req->get_header( 'x_absv_sign' );
	if ( $d['key'] === '' || abs( time() - (int) $time ) > 900 || ! hash_equals( absv_sign( $d['key'], "req\n$time\n" . $req->get_body() ), $sig ) ) {
		return new WP_Error( 'absv_auth', 'Nicht erlaubt.', array( 'status' => 401 ) );
	}
	return true;
}
function absv_rest( $req ) {
	$in = json_decode( $req->get_body(), true );
	if ( is_array( $in ) ) { absv_merge( $in ); }
	/* Eigene Messung nicht in der Anfrage (kann lange dauern), sondern kurz danach im Hintergrund */
	$d = absv_get();
	$me = absv_self();
	if ( ( ! isset( $d['members'][ $me ] ) || time() - $d['members'][ $me ]['t'] > 86400 ) && ! wp_next_scheduled( 'absv_sync' ) ) { wp_schedule_single_event( time() + 30, 'absv_sync' ); }
	$data = wp_json_encode( absv_share( $d ) );
	nocache_headers();
	return array( 'data' => $data, 'sig' => absv_sign( $d['key'], "res\n" . $req->get_header( 'x_absv_time' ) . "\n" . $data ) );
}

/* Abgleich mit allen Seiten. $max_age: so alt darf die eigene Messung sein. */
function absv_sync( $max_age = 43200 ) {
	if ( ! absv_active() || ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) ) { return; }
	absv_update_self( $max_age );
	$d = absv_get();
	$me = absv_self();
	$done = array(); $err = array();
	$end = time() + 120;
	/* zweite Runde erreicht Seiten, die wir erst in der ersten kennengelernt haben */
	for ( $round = 0; $round < 2; $round++ ) {
		foreach ( array_keys( absv_get()['members'] ) as $u ) {
			if ( $u === $me || isset( $done[ $u ] ) || time() > $end ) { continue; }
			$done[ $u ] = true;
			$d = absv_get();
			$in = absv_call( $u, $d['key'], absv_share( $d ) );
			if ( is_wp_error( $in ) ) { $err[ $u ] = $in->get_error_message(); } else { absv_merge( $in ); }
		}
	}
	$d = absv_get();
	$d['err'] = $err;
	$d['sync'] = time();
	absv_save( $d );
}
add_action( 'absv_daily', function () { absv_sync( 43200 ); } );
add_action( 'absv_sync', function () { absv_sync( 43200 ); } );
add_action( 'init', function () {
	if ( absv_active() && ! wp_next_scheduled( 'absv_daily' ) ) { wp_schedule_event( time() + wp_rand( 300, 3600 ), 'daily', 'absv_daily' ); }
} );

/* ================= Gründen, beitreten, verlassen ================= */
function absv_code() {
	$d = absv_get();
	return ABSV_PREFIX . rtrim( strtr( base64_encode( wp_json_encode( array( 'u' => absv_self(), 'k' => $d['key'] ) ) ), '+/', '-_' ), '=' );
}
function absv_decode( $code ) {
	$code = preg_replace( '/\s+/', '', (string) $code );
	if ( strpos( $code, ABSV_PREFIX ) !== 0 ) { return null; }
	$j = json_decode( (string) base64_decode( strtr( substr( $code, strlen( ABSV_PREFIX ) ), '-_', '+/' ) ), true );
	return isset( $j['u'], $j['k'] ) && absv_url_ok( $j['u'] ) && preg_match( '/^[A-Za-z0-9]{32,64}$/', (string) $j['k'] ) ? $j : null;
}
/* Gibt Fehlertext oder '' */
function absv_create( $gb ) {
	if ( ! absv_url_ok( absv_self() ) ) { return 'Die Webseite muss über https erreichbar sein.'; }
	$d = absv_get();
	$d = array( 'key' => wp_generate_password( 48, false ), 'members' => array(), 'gone' => array(), 'err' => array(), 'sync' => 0, 'rest' => array( 'bytes' => 0, 't' => 0 ), 'quota' => array( 'gb' => max( 0, min( 100000, (float) $gb ) ), 't' => time() ) );
	absv_save( $d );
	absv_apply_quota();
	absv_update_self( 0 );
	return '';
}
function absv_join( $code ) {
	if ( ! absv_url_ok( absv_self() ) ) { return 'Die Webseite muss über https erreichbar sein.'; }
	$c = absv_decode( $code );
	if ( ! $c ) { return 'Das ist kein gültiger Verbund-Code. Bitte den ganzen Code kopieren.'; }
	if ( $c['u'] === absv_self() ) { return 'Dieser Code stammt von dieser Seite. Er gehört auf die anderen Seiten.'; }
	$mine = absv_measure();
	$me = absv_self();
	$in = absv_call( $c['u'], $c['k'], array( 'from' => $me, 'members' => array( $me => $mine ), 'gone' => array() ) );
	if ( is_wp_error( $in ) ) { return 'Beitritt fehlgeschlagen: ' . $c['u'] . ' ' . $in->get_error_message() . '.'; }
	absv_save( array( 'key' => $c['k'], 'members' => array( $me => $mine ), 'gone' => array(), 'err' => array(), 'sync' => 0, 'rest' => array( 'bytes' => 0, 't' => 0 ), 'quota' => array( 'gb' => 0, 't' => 0 ) ) );
	absv_merge( $in );
	absv_sync();
	return '';
}
/* Eine Seite (auch die eigene) aus dem Verbund nehmen und das den anderen sagen */
function absv_remove( $url ) {
	$d = absv_get();
	if ( $d['key'] === '' || ! isset( $d['members'][ $url ] ) ) { return; }
	$targets = array_keys( $d['members'] );
	$d['gone'][ $url ] = time();
	unset( $d['members'][ $url ], $d['err'][ $url ] );
	absv_save( $d );
	foreach ( $targets as $u ) { if ( $u !== absv_self() && $u !== $url ) { absv_call( $u, $d['key'], absv_share( $d ) ); } }
	if ( $url === absv_self() ) {
		delete_option( ABSV_OPT );
		wp_clear_scheduled_hook( 'absv_daily' );
		wp_clear_scheduled_hook( 'absv_sync' );
	}
}
/* Gesamtzahl aus dem Hoster-Panel: Was die Seiten nicht selbst sehen, gilt als „Sonstiges“. 0 = verwerfen. */
function absv_set_panel( $gb ) {
	$d = absv_get();
	$sum = 0;
	foreach ( $d['members'] as $e ) { $sum += absv_bytes( $e ); }
	$d['rest'] = array( 'bytes' => $gb > 0 ? max( 0, (int) ( $gb * 1073741824 ) - $sum ) : 0, 't' => time() );
	absv_save( $d );
}

/* ================= Werte für die Platzrechnung der Sicherung ================= */
/* Bytes, die zusätzlich zu den $counted bereits gerechneten Bytes dieser Seite belegt sind.
   $with_backups = false: eigene Sicherungen nicht mitzählen (Prüfung für den Server-Stand, der sie ersetzt). */
function absv_extra( $counted, $with_backups = true ) {
	$d = absv_get();
	if ( $d['key'] === '' ) { return 0; }
	$me = absv_self();
	$x = (int) $d['rest']['bytes'];
	foreach ( $d['members'] as $u => $e ) {
		if ( $u !== $me ) { $x += absv_bytes( $e ); continue; }
		$own = absv_bytes( $e ) - ( $with_backups ? 0 : (int) $e['bk'] );
		$x += max( 0, $own - (int) $counted ); // z. B. WordPress-Kern und Zwischenspeicher
	}
	return $x;
}

/* ================= Seite ================= */
add_action( 'admin_menu', function () {
	add_submenu_page( 'abspeed', 'Speicher aller Seiten', 'Speicher (alle Seiten)', 'manage_options', 'abspeed-speicher', 'absv_page' );
}, 21 );

function absv_gb( $b ) {
	return $b >= 1073741824 || $b <= 0 ? number_format_i18n( $b / 1073741824, 1 ) . ' GB' : number_format_i18n( max( 1, $b / 1048576 ) ) . ' MB';
}
function absv_num( $v ) { return (float) str_replace( ',', '.', trim( (string) $v ) ); }

function absv_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$msg = ''; $bad = '';
	if ( isset( $_POST['absv_op'] ) ) {
		check_admin_referer( 'absv' );
		$op = sanitize_key( $_POST['absv_op'] );
		if ( $op === 'create' ) {
			$bad = absv_create( absv_num( wp_unslash( isset( $_POST['gb'] ) ? $_POST['gb'] : '' ) ) );
			if ( $bad === '' ) { $msg = 'Verbund angelegt. Kopiere jetzt den Code unten auf deine anderen Seiten.'; }
		} elseif ( $op === 'join' ) {
			$bad = absv_join( sanitize_text_field( wp_unslash( isset( $_POST['code'] ) ? $_POST['code'] : '' ) ) );
			if ( $bad === '' ) { $msg = 'Diese Seite gehört jetzt zum Verbund.'; }
		} elseif ( $op === 'sync' ) {
			absv_sync( 0 ); $msg = 'Abgeglichen.';
		} elseif ( $op === 'numbers' && absv_active() ) {
			$gb = absv_num( wp_unslash( isset( $_POST['gb'] ) ? $_POST['gb'] : '' ) );
			if ( $gb > 0 ) { update_option( 'abbk_quota_gb', min( 100000, $gb ), false ); absv_quota_changed( $gb ); }
			$panel = trim( (string) wp_unslash( isset( $_POST['panel'] ) ? $_POST['panel'] : '' ) );
			if ( $panel !== '' ) { absv_set_panel( absv_num( $panel ) ); }
			absv_sync(); $msg = 'Gespeichert.';
		} elseif ( $op === 'remove' ) {
			absv_remove( esc_url_raw( wp_unslash( isset( $_POST['url'] ) ? $_POST['url'] : '' ) ) ); $msg = 'Entfernt.';
		}
	}
	$d = absv_get();
	$nonce = wp_nonce_field( 'absv', '_wpnonce', true, false );
	echo '<div class="wrap" style="max-width:900px"><h1>Speicher aller Seiten</h1>';
	if ( $msg !== '' ) { echo '<div class="notice notice-success"><p>' . esc_html( $msg ) . '</p></div>'; }
	if ( $bad !== '' ) { echo '<div class="notice notice-error"><p>' . esc_html( $bad ) . '</p></div>'; }

	if ( $d['key'] === '' ) {
		echo '<p>Teilen sich mehrere Webseiten denselben Speicherplatz beim Hoster, sagen sie sich hier gegenseitig, wie viel sie belegen. Die Seiten gleichen sich einmal am Tag selbst ab. Seiten mit eigenem, getrenntem Speicher (z. B. einzeln gebucht bei einem anderen Hoster) gehören nicht dazu.</p>';
		echo '<div class="card"><h2>Weitere Seite: Code einfügen</h2><form method="post">' . $nonce . '<input type="hidden" name="absv_op" value="join"><p><textarea name="code" rows="3" style="width:100%" placeholder="' . esc_attr( ABSV_PREFIX ) . '…" required></textarea></p><p><button class="button button-primary">Beitreten</button></p></form></div>';
		echo '<div class="card"><h2>Erste Seite: Verbund anlegen</h2><form method="post">' . $nonce . '<input type="hidden" name="absv_op" value="create"><p>Speicher im Tarif (GB): <input type="text" name="gb" size="6" value="' . esc_attr( (float) get_option( 'abbk_quota_gb', 0 ) ?: 25 ) . '"></p><p><button class="button">Verbund anlegen</button></p></form></div></div>';
		return;
	}

	$me = absv_self();
	$quota = (int) ( $d['quota']['gb'] * 1073741824 );
	$sum = (int) $d['rest']['bytes'];
	foreach ( $d['members'] as $e ) { $sum += absv_bytes( $e ); }
	uasort( $d['members'], function ( $a, $b ) { return absv_bytes( $b ) <=> absv_bytes( $a ); } );
	$stale = false;
	foreach ( $d['members'] as $e ) { if ( time() - $e['t'] > ABSV_ALT || $e['partial'] ) { $stale = true; } }

	if ( $quota > 0 ) {
		$pc = (int) min( 100, round( $sum / $quota * 100 ) );
		$col = $pc > 90 ? '#d63638' : ( $pc > 75 ? '#dba617' : '#00a32a' );
		echo '<div style="background:#fff;border:1px solid #ccd0d4;border-left:4px solid ' . $col . ';padding:12px 16px;margin:12px 0"><div style="color:#50575e">Frei von ' . esc_html( absv_gb( $quota ) ) . ( $d['rest']['t'] && $d['rest']['bytes'] ? '' : ', höchstens' ) . '</div><div style="font-size:30px;font-weight:700;line-height:1.3">' . esc_html( absv_gb( max( 0, $quota - $sum ) ) ) . '</div><div style="height:12px;background:#e0e0e0;border-radius:6px;overflow:hidden"><div style="height:100%;width:' . $pc . '%;background:' . $col . '"></div></div><p style="margin:8px 0 0">Belegt ' . esc_html( absv_gb( $sum ) ) . ' (' . $pc . ' %) auf ' . count( $d['members'] ) . ' Seiten.</p></div>';
	}
	if ( $stale ) { echo '<div class="notice notice-warning inline"><p>Mindestens eine Zahl ist veraltet oder unvollständig, der freie Platz kann kleiner sein.</p></div>'; }

	echo '<table class="widefat striped"><thead><tr><th>Seite</th><th>Belegt</th><th>davon Sicherungen</th><th>Stand</th><th></th></tr></thead><tbody>';
	foreach ( $d['members'] as $u => $e ) {
		$note = isset( $d['err'][ $u ] ) ? '<br><span style="color:#b32d2e">' . esc_html( $d['err'][ $u ] ) . '</span>' : '';
		echo '<tr><td><strong>' . esc_html( $e['name'] ?: $u ) . '</strong>' . ( $u === $me ? ' (diese Seite)' : '' ) . $note . '</td><td>' . esc_html( absv_gb( absv_bytes( $e ) ) ) . ( $e['partial'] ? ' (mindestens)' : '' ) . '</td><td>' . esc_html( $e['bk'] ? absv_gb( $e['bk'] ) : '–' ) . '</td><td>' . esc_html( sprintf( 'vor %s', human_time_diff( $e['t'], time() ) ) ) . '</td><td>';
		if ( $u !== $me ) { echo '<form method="post" onsubmit="return confirm(\'Diese Seite aus der Liste nehmen?\')">' . $nonce . '<input type="hidden" name="absv_op" value="remove"><input type="hidden" name="url" value="' . esc_attr( $u ) . '"><button class="button-link">Entfernen</button></form>'; }
		echo '</td></tr>';
	}
	if ( $d['rest']['bytes'] ) { echo '<tr><td>Sonstiges beim Hoster (E-Mail, andere Ordner)</td><td>' . esc_html( absv_gb( $d['rest']['bytes'] ) ) . '</td><td></td><td>vor ' . esc_html( human_time_diff( $d['rest']['t'], time() ) ) . '</td><td></td></tr>'; }
	echo '</tbody></table>';

	echo '<form method="post" style="margin:12px 0">' . $nonce . '<input type="hidden" name="absv_op" value="sync"><button class="button">Jetzt abgleichen</button> <span class="description">Sonst automatisch einmal am Tag.' . ( $d['sync'] ? ' Zuletzt vor ' . esc_html( human_time_diff( $d['sync'], time() ) ) . '.' : '' ) . '</span></form>';
	echo '<div class="card" style="max-width:900px"><h2>Weitere Seite hinzufügen</h2><p>Diesen Code auf der anderen Seite unter „1AB Speed &amp; Care → Speicher (alle Seiten)“ einfügen. Er ist wie ein Passwort, gib ihn nicht weiter.</p><textarea readonly rows="3" style="width:100%" onclick="this.select()">' . esc_textarea( absv_code() ) . '</textarea></div>';
	echo '<div class="card" style="max-width:900px"><h2>Zahlen (gelten für alle Seiten)</h2><form method="post">' . $nonce . '<input type="hidden" name="absv_op" value="numbers"><p>Speicher im Tarif (GB): <input type="text" name="gb" size="6" value="' . esc_attr( (float) $d['quota']['gb'] ) . '"></p><p>Freiwillig, ab und zu: Belegt laut DreamHost (GB): <input type="text" name="panel" size="6" placeholder="z. B. 14,2"><br><span class="description">Steht im DreamHost-Panel unter „Servers &amp; Usage“. Was die Seiten nicht selbst sehen, erscheint dann als „Sonstiges“. 0 eingeben entfernt den Wert.</span></p><p><button class="button">Speichern</button></p></form></div>';
	echo '<form method="post" onsubmit="return confirm(\'Diese Seite aus dem Verbund nehmen?\')">' . $nonce . '<input type="hidden" name="absv_op" value="remove"><input type="hidden" name="url" value="' . esc_attr( $me ) . '"><button class="button-link" style="color:#b32d2e">Diese Seite aus dem Verbund nehmen</button></form></div>';
}
