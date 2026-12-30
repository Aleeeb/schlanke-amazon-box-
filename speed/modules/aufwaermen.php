<?php
/* 1AB Speed – Modul Cache aufwärmen.
   1) Knopf im Reiter „Aufwärmen“: ruft Startseite, Kategorie-/Schlagwortseiten und alle veröffentlichten Seiten/Beiträge nacheinander ab (sanft: 2 Adressen pro Schritt,
      Pause dazwischen), damit Cloudflare/Varnish nach dem Leeren wieder gefüllt ist. Läuft über den Browser des Admins.
   2) Automatik (ab 0.10.0, standardmäßig AUS): Hintergrundjob über WP-Cron. Merkt sich je Adresse, wann der Cache-Eintrag entstanden ist
      (aus der Kopfzeile „Age“ bzw. HIT/MISS von Varnish/Cloudflare) und ruft die Seite erst kurz vor dem Ablauf wieder ab, nicht im Minutentakt.
      Läuft im Zeitfenster (Standard nachts), mit Pause zwischen den Abrufen, Lastgrenze und Höchstzahl je Lauf. Nach dem Veröffentlichen
      einer Seite wird nur diese Seite (und die Startseite) neu aufgewärmt. Stichprobe erkennt, wenn der Cache komplett geleert wurde.
      Erkennt der Job gar keinen Seiten-Cache (kein Age, kein HIT/MISS), hält er sich selbst an, damit er nicht nutzlos Last erzeugt. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ABWARM_STEP', 2 );     // Adressen pro Schritt (Knopf)
define( 'ABWARM_MAX', 5000 );   // Obergrenze
define( 'ABWARM_CHECK', 5 );    // Seiten je Kontrolle (Automatik)
define( 'ABWARM_EVERY', 900 );  // spätestens nach so vielen Sekunden wieder kontrollieren

/** Alle Adressen: Startseite, Kategorie- und Schlagwortseiten, veröffentlichte öffentliche Inhalte (ohne Anhänge).
    Archivseiten: nur die erste Seite und nur Begriffe mit Beiträgen. */
function abwarm_urls() {
	$urls = array( home_url( '/' ) );
	if ( function_exists( 'get_terms' ) ) {
		foreach ( array( 'category', 'post_tag' ) as $tax ) {
			$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => true ) );
			if ( ! is_array( $terms ) ) { continue; } // WP_Error
			foreach ( $terms as $t ) {
				$l = get_term_link( $t );
				if ( is_string( $l ) && $l !== '' ) { $urls[] = $l; }
			}
		}
	}
	$types = get_post_types( array( 'public' => true ), 'names' );
	unset( $types['attachment'] );
	$ids = get_posts( array( 'post_type' => array_values( $types ), 'post_status' => 'publish', 'posts_per_page' => ABWARM_MAX, 'fields' => 'ids', 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true, 'suppress_filters' => true ) );
	foreach ( $ids as $id ) {
		$l = get_permalink( $id );
		if ( $l ) { $urls[] = $l; }
	}
	return array_slice( array_values( array_unique( $urls ) ), 0, ABWARM_MAX );
}

/** Cache-Zustand aus den Antwort-Kopfzeilen lesen (reine Funktion). Gibt array( state: hit|miss|none|unknown, age: Sekunden oder -1 ) */
function abwarm_cache_info( $h ) {
	$l = array();
	foreach ( (array) $h as $k => $v ) { $l[ strtolower( (string) $k ) ] = is_array( $v ) ? end( $v ) : $v; }
	$age = ( isset( $l['age'] ) && is_numeric( $l['age'] ) ) ? max( 0, (int) $l['age'] ) : -1;
	$st  = 'unknown';
	foreach ( array( 'x-varnish-cache', 'cf-cache-status', 'x-cache', 'x-cache-status', 'x-litespeed-cache', 'x-proxy-cache' ) as $k ) {
		if ( ! isset( $l[ $k ] ) || $l[ $k ] === '' ) { continue; }
		$v = strtoupper( (string) $l[ $k ] );
		if ( strpos( $v, 'HIT' ) !== false ) { $st = 'hit'; }
		elseif ( preg_match( '/MISS|EXPIRED|REVALIDATING|UPDATING|STALE/', $v ) ) { $st = 'miss'; }
		elseif ( preg_match( '/DYNAMIC|BYPASS|PASS|NONE/', $v ) ) { $st = 'none'; }
		if ( $st !== 'unknown' ) { break; }
	}
	if ( $st === 'unknown' && $age >= 0 ) { $st = $age > 0 ? 'hit' : 'miss'; }
	return array( 'state' => $st, 'age' => $age );
}

/** Eine Adresse abrufen. Gibt array( ok, code, ms, state, age ) */
function abwarm_fetch( $url ) {
	$t0 = microtime( true );
	$r  = wp_remote_get( $url, array( 'timeout' => 25, 'redirection' => 3, 'user-agent' => '1AB-Speed-Aufwaermen', 'limit_response_size' => 1048576 ) );
	$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
	if ( is_wp_error( $r ) ) { return array( 'ok' => false, 'code' => 0, 'ms' => $ms, 'state' => 'unknown', 'age' => -1 ); }
	$c  = (int) wp_remote_retrieve_response_code( $r );
	$h  = array();
	foreach ( wp_remote_retrieve_headers( $r ) as $k => $v ) { $h[ $k ] = $v; }
	$i  = abwarm_cache_info( $h );
	return array( 'ok' => $c >= 200 && $c < 400, 'code' => $c, 'ms' => $ms, 'state' => $i['state'], 'age' => $i['age'] );
}

/** Ein Schritt ab Position $offset (Knopf im Browser). $fetch austauschbar (Test). Gibt array( total, next, done, fails, last ) */
function abwarm_step( $offset, $fetch = 'abwarm_fetch' ) {
	$list = get_transient( 'abwarm_list' );
	if ( ! is_array( $list ) || $offset === 0 ) { $list = abwarm_urls(); set_transient( 'abwarm_list', $list, HOUR_IN_SECONDS ); }
	$total = count( $list );
	$fails = array();
	$last  = '';
	$n     = 0;
	$st    = null;
	for ( $i = $offset; $i < $total && $n < ABWARM_STEP; $i++, $n++ ) {
		$p    = call_user_func( $fetch, $list[ $i ] );
		$last = $list[ $i ];
		if ( ! $p['ok'] ) { $fails[] = $list[ $i ] . ' (' . ( $p['code'] ? 'HTTP ' . $p['code'] : 'keine Antwort' ) . ')'; }
		if ( isset( $p['state'] ) && function_exists( 'abwarm_apply' ) ) { if ( $st === null ) { $st = abwarm_state(); } abwarm_apply( $st, $list[ $i ], $p, time() ); }
	}
	if ( $st !== null ) { update_option( 'abwarm_state', $st, false ); }
	$next = $offset + $n;
	if ( $next >= $total ) { update_option( 'abwarm_last', time(), false ); delete_transient( 'abwarm_list' ); }
	return array( 'total' => $total, 'next' => $next, 'done' => $next >= $total, 'fails' => $fails, 'last' => $last );
}

add_action( 'wp_ajax_abwarm_step', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'abwarm', 'n', false ) ) { wp_send_json_error( 'Nicht erlaubt', 403 ); }
	if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 120 ); }
	wp_send_json_success( abwarm_step( max( 0, (int) ( $_POST['offset'] ?? 0 ) ) ) );
} );

/* =====================  Automatik (0.10.0)  ===================== */

function abwarm_defaults() {
	return array(
		'on'      => 0,     // Automatik an
		'ttl_h'   => 720,   // so lange (Stunden) hält der Cache eine Seite (Raidboxes/Cloudflare-Einstellung, z. B. 720 = 30 Tage)
		'lead_h'  => 24,    // so viele Stunden VOR dem Ablauf wird die Seite erneuert
		'from'    => 1,     // Zeitfenster (Ortszeit) von … Uhr
		'to'      => 6,     // … bis Uhr (gleich = ganztägig)
		'pause'   => 3,     // Sekunden Pause zwischen zwei Abrufen
		'max_run' => 25,    // höchstens so viele Seiten je Lauf
		'load'    => 2.0,   // nicht laufen, wenn die Serverlast (1 Min.) höher ist (0 = nicht prüfen)
		'skip'    => '',    // Adressen, die diesen Text enthalten, nie aufwärmen
	);
}
function abwarm_cfg() {
	$o = get_option( 'abwarm_cfg', array() );
	$c = array_merge( abwarm_defaults(), is_array( $o ) ? $o : array() );
	$c['on']      = empty( $c['on'] ) ? 0 : 1;
	$c['ttl_h']   = max( 1, min( 24 * 90, (int) $c['ttl_h'] ) );
	$c['lead_h']  = max( 0, min( (int) $c['lead_h'], $c['ttl_h'] - 1 ) );
	$c['from']    = max( 0, min( 23, (int) $c['from'] ) );
	$c['to']      = max( 0, min( 23, (int) $c['to'] ) );
	$c['pause']   = max( 0, min( 30, (int) $c['pause'] ) );
	$c['max_run'] = max( 1, min( 200, (int) $c['max_run'] ) );
	$c['load']    = max( 0, min( 64, (float) $c['load'] ) );
	$c['skip']    = (string) $c['skip'];
	return $c;
}
function abwarm_state() { $s = get_option( 'abwarm_state', array() ); return is_array( $s ) ? $s : array(); }
function abwarm_hour( $ts ) { return function_exists( 'wp_date' ) ? (int) wp_date( 'G', $ts ) : (int) gmdate( 'G', $ts + (int) ( (float) get_option( 'gmt_offset', 0 ) * 3600 ) ); }

/** Liegt die Stunde im Zeitfenster? (von = bis: immer) */
function abwarm_in_window( $cfg, $hour ) {
	$f = (int) $cfg['from']; $t = (int) $cfg['to'];
	if ( $f === $t ) { return true; }
	return $f < $t ? ( $hour >= $f && $hour < $t ) : ( $hour >= $f || $hour < $t );
}
/** Frühester Zeitpunkt ab $ts, der im Zeitfenster liegt */
function abwarm_next_window( $cfg, $ts ) {
	if ( abwarm_in_window( $cfg, abwarm_hour( $ts ) ) ) { return $ts; }
	for ( $i = 1; $i <= 100; $i++ ) {
		$t = $ts + $i * 900;
		if ( abwarm_in_window( $cfg, abwarm_hour( $t ) ) ) { return $t; }
	}
	return $ts + 3600;
}
function abwarm_skip( $url, $cfg ) {
	foreach ( preg_split( '/[\s,]+/', (string) $cfg['skip'] ) as $x ) { if ( $x !== '' && strpos( $url, $x ) !== false ) { return true; } }
	return false;
}
/** Seit wann ist der Eintrag im Cache? Treffer mit Age: jetzt − Age. Sonst (neu gefüllt oder unbekannt): jetzt. */
function abwarm_fill_time( $state, $age, $now ) { return ( $state === 'hit' && $age >= 0 ) ? $now - $age : $now; }
/** Ab wann soll die Adresse erneuert werden? 0 = sofort.
    Nach einem Abruf ist nie sofort wieder Schluss mit Warten: Liefert der Cache eine Seite, die älter ist als eingestellt
    (er hält sie also länger), oder schlug der Abruf fehl, gibt es den nächsten Versuch erst nach dem Abstand, höchstens 4 Std. */
function abwarm_due_at( $e, $cfg ) {
	if ( empty( $e ) || ! empty( $e['u'] ) ) { return 0; }
	$step  = ( $cfg['ttl_h'] - $cfg['lead_h'] ) * 3600;
	$w     = isset( $e['w'] ) ? (int) $e['w'] : 0;
	$retry = $w + min( $step, 4 * 3600 );
	if ( $w && isset( $e['c'] ) && ( $e['c'] < 200 || $e['c'] >= 400 ) ) { return $retry; }
	if ( empty( $e['f'] ) ) { return 0; }
	$at = (int) $e['f'] + $step;
	return ( $w && $at <= $w ) ? $retry : $at;
}
/** Ergebnis eines Abrufs im Zustand vermerken (Zustand ist ein Array, wird verändert) */
function abwarm_apply( &$st, $url, $p, $now ) {
	$e = isset( $st[ $url ] ) && is_array( $st[ $url ] ) ? $st[ $url ] : array();
	$e['w'] = $now; $e['c'] = (int) $p['code']; $e['ms'] = (int) $p['ms']; $e['s'] = isset( $p['state'] ) ? $p['state'] : 'unknown'; $e['a'] = isset( $p['age'] ) ? (int) $p['age'] : -1;
	if ( ! empty( $p['ok'] ) ) { $e['f'] = abwarm_fill_time( $e['s'], $e['a'], $now ); $e['u'] = 0; }
	$st[ $url ] = $e;
}
/** Wann soll der Job das nächste Mal aufwachen? */
function abwarm_next_wake( $st, $urls, $cfg, $now, $backlog = false ) {
	$min = null; $urgent = false;
	foreach ( $urls as $u ) {
		$e = isset( $st[ $u ] ) && is_array( $st[ $u ] ) ? $st[ $u ] : array();
		if ( isset( $e['s'] ) && $e['s'] === 'none' ) { continue; }
		if ( ! empty( $e['u'] ) ) { $urgent = true; }
		$at = abwarm_due_at( $e, $cfg );
		if ( $min === null || $at < $min ) { $min = $at; }
	}
	if ( $urgent ) { return $now + 60; }
	$t = $min === null ? $now + 86400 : max( $now + ( $backlog ? 300 : 60 ), (int) $min );
	$t = min( $t, $now + ABWARM_EVERY ); // spätestens nach 15 Min. wieder kontrollieren (Cache geleert? neue Seiten?)
	return abwarm_next_window( $cfg, $t );
}
function abwarm_schedule( $ts ) {
	if ( function_exists( 'wp_clear_scheduled_hook' ) ) { wp_clear_scheduled_hook( 'abwarm_cron' ); }
	if ( function_exists( 'wp_schedule_single_event' ) ) { wp_schedule_single_event( $ts, 'abwarm_cron' ); }
}

/**
 * Ein Lauf. $opt (alles für Tests austauschbar): now, fetch, sleep (Mikrosekunden), urls, load (Serverlast), force (Zeitfenster/Last ignorieren),
 * budget (Sekunden), schedule (false = nichts einplanen).
 * Gibt array( done, hit, miss, none, fail, purged, note, stop )
 */
function abwarm_run( $opt = array() ) {
	$cfg   = abwarm_cfg();
	$now   = isset( $opt['now'] ) ? (int) $opt['now'] : time();
	$fetch = isset( $opt['fetch'] ) ? $opt['fetch'] : 'abwarm_fetch';
	$sleep = isset( $opt['sleep'] ) ? $opt['sleep'] : 'usleep';
	$force = ! empty( $opt['force'] );
	$bud   = isset( $opt['budget'] ) ? (float) $opt['budget'] : 50.0;
	$res   = array( 'done' => 0, 'hit' => 0, 'miss' => 0, 'none' => 0, 'fail' => 0, 'purged' => 0, 'note' => '', 'stop' => 0 );
	$t0    = microtime( true );
	$urls  = isset( $opt['urls'] ) ? $opt['urls'] : abwarm_urls();
	$urls  = array_values( array_filter( $urls, function ( $u ) use ( $cfg ) { return ! abwarm_skip( $u, $cfg ); } ) );
	$st    = isset( $opt['state'] ) ? $opt['state'] : abwarm_state();
	foreach ( array_keys( $st ) as $k ) { if ( ! in_array( $k, $urls, true ) ) { unset( $st[ $k ] ); } } // gelöschte Seiten vergessen
	$home  = home_url( '/' );
	$in    = abwarm_in_window( $cfg, abwarm_hour( $now ) ) || $force;
	$load  = isset( $opt['load'] ) ? $opt['load'] : ( function_exists( 'sys_getloadavg' ) ? ( ( $l = sys_getloadavg() ) ? $l[0] : null ) : null );
	$busy  = ! $force && $cfg['load'] > 0 && $load !== null && $load > $cfg['load'];
	if ( $busy ) { $res['note'] = 'Server ausgelastet (Last ' . round( (float) $load, 2 ) . ' > ' . $cfg['load'] . '), später wieder'; }

	$todo = array();
	if ( ! $busy ) {
		/* 1. Kontrolle (alle 15 Min., im Zeitfenster): die Seiten ansehen, deren letzter Abruf am längsten her ist. Ist eine davon
		   nicht mehr im Cache, obwohl noch nichts fällig war, werden alle neu aufgewärmt. Der Abruf füllt die Seite selbst wieder. */
		if ( $in ) {
			$cand = array();
			foreach ( $urls as $u ) {
				$e = isset( $st[ $u ] ) && is_array( $st[ $u ] ) ? $st[ $u ] : array();
				if ( empty( $e['w'] ) || empty( $e['f'] ) || ! empty( $e['u'] ) || ( $e['s'] ?? '' ) === 'none' ) { continue; }
				if ( (int) $e['w'] > $now - 600 || abwarm_due_at( $e, $cfg ) <= $now ) { continue; }
				$cand[ $u ] = (int) $e['w'];
			}
			asort( $cand );
			$checked = 0;
			foreach ( array_slice( array_keys( $cand ), 0, ABWARM_CHECK ) as $u ) {
				if ( $checked ) { call_user_func( $sleep, $cfg['pause'] * 1000000 ); }
				$p = call_user_func( $fetch, $u );
				abwarm_apply( $st, $u, $p, $now );
				$checked++;
				if ( $p['ok'] && $p['state'] === 'miss' ) {
					foreach ( $st as $k => $e ) { if ( $k !== $u && is_array( $e ) && ( $e['s'] ?? '' ) !== 'none' ) { $st[ $k ]['f'] = 0; } }
					$res['purged'] = 1; $res['note'] = 'Kontrolle: eine Seite war nicht mehr im Cache, alle Seiten werden neu aufgewärmt';
					break;
				}
			}
			if ( $checked && ! isset( $opt['state'] ) ) { update_option( 'abwarm_check', array( 't' => $now, 'n' => $checked, 'leer' => $res['purged'] ), false ); }
		}
		/* 2. Fällige Seiten: dringende (nach dem Veröffentlichen) immer, die übrigen nur im Zeitfenster */
		foreach ( $urls as $u ) {
			$e = isset( $st[ $u ] ) && is_array( $st[ $u ] ) ? $st[ $u ] : array();
			if ( ( $e['s'] ?? '' ) === 'none' && ! $force ) { continue; }
			$urgent = ! empty( $e['u'] );
			if ( ! $urgent && ! $in ) { continue; }
			$at = abwarm_due_at( $e, $cfg );
			if ( $urgent || $at <= $now ) { $todo[] = array( 'u' => $u, 'p' => $urgent ? 0 : ( $u === $home ? 1 : 2 ), 'at' => $at ); }
		}
		usort( $todo, function ( $a, $b ) { return $a['p'] === $b['p'] ? $a['at'] <=> $b['at'] : $a['p'] <=> $b['p']; } );
		$backlog = count( $todo ) > $cfg['max_run'];
		$fails = 0; $first = true;
		foreach ( array_slice( $todo, 0, $cfg['max_run'] ) as $it ) {
			if ( microtime( true ) - $t0 > $bud ) { $backlog = true; break; }
			if ( ! $first ) { call_user_func( $sleep, $cfg['pause'] * 1000000 ); }
			$first = false;
			$p = call_user_func( $fetch, $it['u'] );
			abwarm_apply( $st, $it['u'], $p, $now );
			$res['done']++;
			if ( ! $p['ok'] ) { $res['fail']++; if ( ++$fails >= 3 ) { $res['note'] = 'Drei Fehler hintereinander, Lauf abgebrochen (später wieder)'; $backlog = true; break; } continue; }
			$fails = 0;
			if ( isset( $res[ $p['state'] ] ) ) { $res[ $p['state'] ]++; }
		}
		/* Kein Seiten-Cache erkennbar? Dann hält sich der Job selbst an (nutzlose Last vermeiden). */
		if ( $res['done'] >= 5 && $res['none'] >= $res['done'] - $res['fail'] && $res['none'] >= 5 ) {
			$res['stop'] = 1; $res['note'] = 'Kein Seiten-Cache erkannt (die Antworten zeigen kein HIT/MISS und kein Age). Aufwärmen bringt hier nichts, der Job hat sich angehalten.';
		}
	} else { $backlog = true; }
	if ( count( $st ) > ABWARM_MAX ) { $st = array_slice( $st, 0, ABWARM_MAX, true ); }
	if ( ! isset( $opt['state'] ) ) { update_option( 'abwarm_state', $st, false ); }
	else { $GLOBALS['abwarm_state_out'] = $st; }
	if ( $res['done'] || $res['note'] ) {
		$lg = get_option( 'abwarm_log', array() ); $lg = is_array( $lg ) ? $lg : array();
		array_unshift( $lg, array( 't' => $now, 'd' => $res['done'], 'h' => $res['hit'], 'm' => $res['miss'], 'x' => $res['none'], 'f' => $res['fail'], 'n' => $res['note'], 's' => (int) round( microtime( true ) - $t0 ) ) );
		update_option( 'abwarm_log', array_slice( $lg, 0, 30 ), false );
	}
	if ( $res['stop'] ) { update_option( 'abwarm_nocache', $now, false ); }
	if ( ! isset( $opt['schedule'] ) || $opt['schedule'] ) {
		if ( ! $res['stop'] && $cfg['on'] ) { abwarm_schedule( $busy ? $now + 900 : abwarm_next_wake( $st, $urls, $cfg, $now, ! empty( $backlog ) ) ); }
	}
	return $res;
}

/** Dringend aufwärmen (nach dem Veröffentlichen): Adressen als „sofort fällig“ vermerken und den Job bald anstoßen */
function abwarm_mark_urgent( $urls ) {
	$st = abwarm_state();
	foreach ( $urls as $u ) { $e = isset( $st[ $u ] ) && is_array( $st[ $u ] ) ? $st[ $u ] : array(); $e['u'] = 1; $e['f'] = 0; $st[ $u ] = $e; }
	update_option( 'abwarm_state', $st, false );
	abwarm_schedule( time() + 90 );
}

add_action( 'abwarm_cron', function () {
	if ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) { return; }
	$cfg = abwarm_cfg();
	if ( ! $cfg['on'] ) { return; }
	if ( function_exists( 'abspeed_busy' ) && abspeed_busy() ) { abwarm_schedule( time() + 900 ); return; }
	if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 120 ); }
	abwarm_run();
} );
/* Falls der Zeitplan fehlt (z. B. nach Umzug), bei einem Aufruf wieder anlegen */
add_action( 'init', function () {
	if ( wp_doing_ajax() || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ) { return; }
	$cfg = abwarm_cfg();
	if ( $cfg['on'] && ! get_option( 'abwarm_nocache' ) && ! wp_next_scheduled( 'abwarm_cron' ) ) { wp_schedule_single_event( time() + 120, 'abwarm_cron' ); }
} );
/* Seite veröffentlicht oder geändert: nur sie und die Startseite neu aufwärmen */
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( $new !== 'publish' || ! is_object( $post ) ) { return; }
	if ( ! abwarm_cfg()['on'] || get_option( 'abwarm_nocache' ) ) { return; }
	if ( ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post ) ) || ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post ) ) ) { return; }
	$pt = get_post_type_object( $post->post_type );
	if ( ! $pt || empty( $pt->public ) || $post->post_type === 'attachment' ) { return; }
	$l = get_permalink( $post );
	if ( $l && ! abwarm_skip( $l, abwarm_cfg() ) ) { abwarm_mark_urgent( array( $l, home_url( '/' ) ) ); }
}, 20, 3 );
/* Wer den Cache von außen leert (eigener Code, Cache-Plugin), kann das melden: do_action( 'abwarm_cache_purged' ) */
add_action( 'abwarm_cache_purged', function () {
	if ( ! abwarm_cfg()['on'] ) { return; }
	$st = abwarm_state();
	foreach ( $st as $k => $e ) { if ( is_array( $e ) ) { $st[ $k ]['f'] = 0; } }
	update_option( 'abwarm_state', $st, false );
	abwarm_schedule( abwarm_next_window( abwarm_cfg(), time() + 300 ) );
} );

/* Das Theme (Design > Cloudflare-Cache) hat den ganzen Cache geleert: gleich wieder aufwärmen.
   Jede weitere Leerung schiebt den Start neu um 5 Minuten hinaus, so läuft es erst nach der letzten. */
function abwarm_theme_purge( $stand ) {
	if ( is_array( $stand ) && ! empty( $stand['ok'] ) && empty( $stand['menge'] ) ) { do_action( 'abwarm_cache_purged' ); }
}
add_action( 'add_option_tierhilfe_cf_stand', function ( $name, $wert ) { abwarm_theme_purge( $wert ); }, 10, 2 );
add_action( 'update_option_tierhilfe_cf_stand', function ( $alt, $wert ) { abwarm_theme_purge( $wert ); }, 10, 2 );

/* ---------- Oberfläche ---------- */
function abwarm_ago( $ts ) {
	if ( ! $ts ) { return '–'; }
	$d = time() - (int) $ts;
	if ( $d < 90 ) { return 'gerade eben'; }
	if ( $d < 5400 ) { return 'vor ' . round( $d / 60 ) . ' Min.'; }
	if ( $d < 172800 ) { return 'vor ' . round( $d / 3600 ) . ' Std.'; }
	return 'vor ' . round( $d / 86400 ) . ' Tagen';
}
function abwarm_auto_box() {
	$cfg = abwarm_cfg();
	if ( ! empty( $_POST['abwarm_save'] ) && check_admin_referer( 'abwarm_save' ) ) {
		$n = array(
			'on'      => empty( $_POST['abw_on'] ) ? 0 : 1,
			'ttl_h'   => isset( $_POST['abw_ttl'] ) ? (int) $_POST['abw_ttl'] : 720,
			'lead_h'  => isset( $_POST['abw_lead'] ) ? (int) $_POST['abw_lead'] : 24,
			'from'    => isset( $_POST['abw_from'] ) ? (int) $_POST['abw_from'] : 1,
			'to'      => isset( $_POST['abw_to'] ) ? (int) $_POST['abw_to'] : 6,
			'pause'   => isset( $_POST['abw_pause'] ) ? (int) $_POST['abw_pause'] : 3,
			'max_run' => isset( $_POST['abw_max'] ) ? (int) $_POST['abw_max'] : 25,
			'load'    => isset( $_POST['abw_load'] ) ? (float) str_replace( ',', '.', (string) wp_unslash( $_POST['abw_load'] ) ) : 2.0,
			'skip'    => isset( $_POST['abw_skip'] ) ? sanitize_textarea_field( wp_unslash( $_POST['abw_skip'] ) ) : '',
		);
		update_option( 'abwarm_cfg', $n, false );
		delete_option( 'abwarm_nocache' );
		$cfg = abwarm_cfg();
		if ( $cfg['on'] ) { abwarm_schedule( time() + 60 ); } elseif ( function_exists( 'wp_clear_scheduled_hook' ) ) { wp_clear_scheduled_hook( 'abwarm_cron' ); }
		echo '<div class="notice notice-success"><p>Gespeichert.' . ( $cfg['on'] ? ' Der erste Lauf kommt in etwa einer Minute (innerhalb des Zeitfensters).' : ' Automatik ist aus.' ) . '</p></div>';
	}
	if ( ! empty( $_POST['abwarm_now'] ) && check_admin_referer( 'abwarm_save' ) ) {
		if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 120 ); }
		$r = abwarm_run( array( 'force' => true, 'schedule' => false ) );
		echo '<div class="notice notice-' . ( $r['fail'] ? 'warning' : 'success' ) . '"><p>Lauf beendet: ' . (int) $r['done'] . ' Seiten abgerufen (' . (int) $r['hit'] . ' schon im Cache, ' . (int) $r['miss'] . ' neu gefüllt, ' . (int) $r['none'] . ' ohne Cache, ' . (int) $r['fail'] . ' Fehler).' . ( $r['note'] !== '' ? ' ' . esc_html( $r['note'] ) : '' ) . '</p></div>';
		if ( $cfg['on'] && ! $r['stop'] ) { abwarm_schedule( abwarm_next_wake( abwarm_state(), abwarm_urls(), $cfg, time(), true ) ); }
	}
	if ( ! empty( $_POST['abwarm_reset'] ) && check_admin_referer( 'abwarm_save' ) ) {
		delete_option( 'abwarm_state' ); delete_option( 'abwarm_log' ); delete_option( 'abwarm_nocache' );
		echo '<div class="notice notice-success"><p>Zustand gelöscht. Beim nächsten Lauf werden alle Seiten neu erfasst.</p></div>';
	}
	$st  = abwarm_state();
	$nx  = function_exists( 'wp_next_scheduled' ) ? wp_next_scheduled( 'abwarm_cron' ) : false;
	$cnt = array( 'hit' => 0, 'miss' => 0, 'none' => 0, 'unknown' => 0 );
	foreach ( $st as $e ) { if ( is_array( $e ) ) { $k = isset( $e['s'] ) ? $e['s'] : 'unknown'; $cnt[ isset( $cnt[ $k ] ) ? $k : 'unknown' ]++; } }
	echo '<h2 style="margin-top:2em">Automatik <small style="font-weight:normal">(Hintergrund, standardmäßig aus)</small></h2>';
	echo '<p>Statt alle paar Minuten anzufragen, merkt sich der Job je Seite, <strong>wann der Cache-Eintrag entstanden ist</strong> (aus der Antwort-Kopfzeile „Age“ und HIT/MISS von Raidboxes/Varnish oder Cloudflare), und ruft die Seite erst <strong>kurz vor dem Ablauf</strong> wieder ab. Läuft nur im Zeitfenster, mit Pause zwischen den Abrufen, und nicht bei hoher Serverlast. Nach dem Veröffentlichen oder Ändern einer Seite wird nur diese (und die Startseite) sofort neu aufgewärmt. Zeigt die Antwort gar keinen Seiten-Cache, hält sich der Job selbst an.</p>';
	if ( get_option( 'abwarm_nocache' ) ) { echo '<div class="notice notice-warning inline"><p><strong>Angehalten:</strong> Es wurde kein Seiten-Cache erkannt (kein HIT/MISS, kein Age in der Antwort). Aufwärmen würde nur Last erzeugen. Nach „Speichern“ versucht der Job es wieder.</p></div>'; }
	echo '<form method="post">'; wp_nonce_field( 'abwarm_save' );
	echo '<p><label><input type="checkbox" name="abw_on" value="1" ' . checked( $cfg['on'], 1, false ) . '> Automatik einschalten</label></p>';
	echo '<table class="form-table" role="presentation" style="max-width:820px"><tbody>';
	echo '<tr><th>Cache-Laufzeit der Seite</th><td><input type="number" name="abw_ttl" min="1" max="2160" value="' . (int) $cfg['ttl_h'] . '" class="small-text"> Stunden <span class="description">so lange hält Raidboxes bzw. Cloudflare eine Seite (Raidboxes: Einstellungen → Cache → Laufzeit; 720 = 30 Tage, 24 = 1 Tag)</span></td></tr>';
	echo '<tr><th>Erneuern vor Ablauf</th><td><input type="number" name="abw_lead" min="0" max="2159" value="' . (int) $cfg['lead_h'] . '" class="small-text"> Stunden vorher</td></tr>';
	echo '<tr><th>Zeitfenster (Ortszeit)</th><td>von <input type="number" name="abw_from" min="0" max="23" value="' . (int) $cfg['from'] . '" class="small-text"> bis <input type="number" name="abw_to" min="0" max="23" value="' . (int) $cfg['to'] . '" class="small-text"> Uhr <span class="description">gleiche Zahlen = ganztägig; frisch veröffentlichte Seiten werden immer sofort aufgewärmt</span></td></tr>';
	echo '<tr><th>Pause zwischen Abrufen</th><td><input type="number" name="abw_pause" min="0" max="30" value="' . (int) $cfg['pause'] . '" class="small-text"> Sekunden</td></tr>';
	echo '<tr><th>Höchstens je Lauf</th><td><input type="number" name="abw_max" min="1" max="200" value="' . (int) $cfg['max_run'] . '" class="small-text"> Seiten</td></tr>';
	echo '<tr><th>Lastgrenze</th><td><input type="text" name="abw_load" value="' . esc_attr( (string) $cfg['load'] ) . '" class="small-text"> <span class="description">nicht laufen, wenn die Serverlast (1 Minute) höher ist; 0 = nicht prüfen</span></td></tr>';
	echo '<tr><th>Nie aufwärmen</th><td><textarea name="abw_skip" rows="3" cols="50" placeholder="Teil der Adresse, eine pro Zeile oder mit Komma">' . esc_textarea( $cfg['skip'] ) . '</textarea></td></tr>';
	echo '</tbody></table>';
	echo '<p><button class="button button-primary" name="abwarm_save" value="1">Speichern</button> <button class="button" name="abwarm_now" value="1" title="Ein Lauf sofort, ohne Zeitfenster und Lastgrenze, höchstens die eingestellte Zahl Seiten">Jetzt einen Lauf starten</button> <button class="button" name="abwarm_reset" value="1" onclick="return confirm(\'Gemerkten Zustand aller Seiten löschen?\')">Zustand zurücksetzen</button></p></form>';
	$ck = get_option( 'abwarm_check', array() );
	if ( is_array( $ck ) && ! empty( $ck['t'] ) ) { echo '<p>Letzte Kontrolle: <strong>' . esc_html( wp_date( 'd.m.Y H:i', (int) $ck['t'] ) ) . '</strong>, ' . (int) $ck['n'] . ' Seiten angesehen, ' . ( empty( $ck['leer'] ) ? 'alle im Cache' : 'eine war nicht mehr im Cache' ) . '.</p>'; }
	echo '<p>Nächster Lauf: <strong>' . ( $nx ? esc_html( wp_date( 'd.m.Y H:i', $nx ) ) : '–' ) . '</strong> · Gemerkte Seiten: ' . count( $st ) . ' (im Cache ' . (int) $cnt['hit'] . ', neu gefüllt ' . (int) $cnt['miss'] . ', ohne Cache ' . (int) $cnt['none'] . ', unbekannt ' . (int) $cnt['unknown'] . ')</p>';
	$lg = get_option( 'abwarm_log', array() );
	if ( is_array( $lg ) && $lg ) {
		echo '<table class="widefat striped" style="max-width:820px"><thead><tr><th>Lauf</th><th>Abgerufen</th><th>schon im Cache</th><th>neu gefüllt</th><th>ohne Cache</th><th>Fehler</th><th>Dauer</th><th>Hinweis</th></tr></thead><tbody>';
		foreach ( array_slice( $lg, 0, 10 ) as $r ) { echo '<tr><td>' . esc_html( wp_date( 'd.m. H:i', (int) $r['t'] ) ) . '</td><td>' . (int) $r['d'] . '</td><td>' . (int) $r['h'] . '</td><td>' . (int) $r['m'] . '</td><td>' . (int) $r['x'] . '</td><td>' . (int) $r['f'] . '</td><td>' . (int) $r['s'] . ' s</td><td>' . esc_html( (string) $r['n'] ) . '</td></tr>'; }
		echo '</tbody></table>';
	}
	if ( $st ) {
		uasort( $st, function ( $a, $b ) { return ( (int) ( $a['f'] ?? 0 ) ) <=> ( (int) ( $b['f'] ?? 0 ) ); } );
		echo '<details style="margin-top:1em"><summary>Alle gemerkten Seiten anzeigen (' . count( $st ) . ')</summary><table class="widefat striped" style="max-width:980px;margin-top:.5em"><thead><tr><th>Seite</th><th>Zuletzt abgerufen</th><th>Zustand</th><th>Alter lt. Server</th><th>Erneuern ab</th></tr></thead><tbody>';
		$n = 0; $home = home_url();
		foreach ( $st as $u => $e ) {
			if ( ++$n > 300 ) { break; }
			$at = abwarm_due_at( $e, $cfg );
			echo '<tr><td>' . esc_html( str_replace( $home, '', $u ) ?: '/' ) . '</td><td>' . esc_html( abwarm_ago( (int) ( $e['w'] ?? 0 ) ) ) . '</td><td>' . esc_html( array( 'hit' => 'im Cache', 'miss' => 'neu gefüllt', 'none' => 'kein Cache', 'unknown' => 'unbekannt' )[ $e['s'] ?? 'unknown' ] ?? '–' ) . ( ! empty( $e['c'] ) && $e['c'] >= 400 ? ' (HTTP ' . (int) $e['c'] . ')' : '' ) . '</td><td>' . ( isset( $e['a'] ) && $e['a'] >= 0 ? esc_html( round( $e['a'] / 3600, 1 ) . ' Std.' ) : '–' ) . '</td><td>' . ( ! empty( $e['u'] ) || ! $at ? 'sofort' : esc_html( wp_date( 'd.m.Y H:i', $at ) ) ) . '</td></tr>';
		}
		echo '</tbody></table></details>';
	}
}

function abwarm_render() {
	$last = (int) get_option( 'abwarm_last', 0 );
	echo '<h2>Cache aufwärmen</h2>';
	echo '<p>Nach dem Leeren des Caches (z. B. bei Cloudflare) sind die ersten Aufrufe langsam. Der Knopf ruft die Startseite, die Kategorie- und Schlagwortseiten und alle veröffentlichten Seiten und Beiträge nacheinander ab, damit sie wieder schnell ausgeliefert werden. Das geht sanft (zwei Seiten, dann eine kurze Pause). Dieses Fenster bitte offen lassen, bis „Fertig“ erscheint.</p>';
	echo '<p>Zuletzt komplett aufgewärmt: <strong>' . ( $last ? esc_html( wp_date( 'd.m.Y H:i', $last ) ) : 'noch nie' ) . '</strong></p>';
	echo '<p><button type="button" class="button button-primary" id="abw-go">Cache jetzt aufwärmen</button> <button type="button" class="button button-primary" id="abw-purgego" title="Leert erst den Seitenspeicher (Varnish) und ruft danach alle Seiten wieder ab">Cache leeren und alle Seiten aufwärmen</button> <button type="button" class="button" id="abw-stop" style="display:none">Anhalten</button></p>';
	echo '<div style="max-width:600px;background:#e5e5e5;border-radius:4px;height:18px;overflow:hidden"><div id="abw-bar" style="height:18px;width:0;background:#2271b1"></div></div>';
	echo '<p id="abw-msg" style="min-height:1.5em"></p><div id="abw-err" style="color:#b32d2e"></div>';
	$cfg = wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'n' => wp_create_nonce( 'abwarm' ) ) );
	echo '<script>(function(){var C=' . $cfg . ',go=document.getElementById("abw-go"),st=document.getElementById("abw-stop"),bar=document.getElementById("abw-bar"),msg=document.getElementById("abw-msg"),err=document.getElementById("abw-err"),stop=false,bad=0;
function step(o){if(stop){msg.textContent="Angehalten bei "+o+".";go.disabled=false;st.style.display="none";return;}
var f=new FormData();f.append("action","abwarm_step");f.append("n",C.n);f.append("offset",o);
fetch(C.ajax,{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json();}).then(function(j){if(!j.success){throw new Error(j.data||"Fehler");}var d=j.data;
bar.style.width=Math.round(d.next*100/Math.max(1,d.total))+"%";msg.textContent=d.next+" von "+d.total+" Seiten";
d.fails.forEach(function(x){bad++;var p=document.createElement("div");p.textContent="Nicht erreichbar: "+x;err.appendChild(p);});
if(d.done){msg.textContent="Fertig: "+d.total+" Seiten abgerufen"+(bad?", "+bad+" mit Fehler":"")+".";go.disabled=false;st.style.display="none";return;}
setTimeout(function(){step(d.next);},400);}).catch(function(e){msg.textContent="Abgebrochen: "+e.message+" (bei "+o+").";go.disabled=false;st.style.display="none";});}
var pg=document.getElementById("abw-purgego");
pg.onclick=function(){var a=document.querySelector("#wpadminbar a[href*=vhp_flush_do]");if(!a){if(!confirm("Hier gibt es keinen Varnish-Knopf (z. B. Cloudflare). Nur aufwärmen?")){return;}go.onclick();return;}
pg.disabled=true;go.disabled=true;msg.textContent="Cache wird geleert …";
fetch(a.href,{credentials:"same-origin"}).then(function(r){if(!r.ok){throw new Error("Status "+r.status);}msg.textContent="Cache geleert, Aufwärmen startet …";pg.disabled=false;go.disabled=false;setTimeout(function(){go.onclick();},1500);}).catch(function(e){pg.disabled=false;go.disabled=false;msg.textContent="Leeren fehlgeschlagen: "+e.message+" (nichts aufgewärmt).";});};
go.onclick=function(){stop=false;bad=0;err.innerHTML="";go.disabled=true;st.style.display="";msg.textContent="Starte …";step(0);};
st.onclick=function(){stop=true;};})();</script>';
	abwarm_auto_box();
}
